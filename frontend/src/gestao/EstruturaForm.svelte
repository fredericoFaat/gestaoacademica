<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import type { RegistroEstrutura } from './types';

    // O passo fica no App (bindable) para a sidebar Cadastrados saber qual lista mostrar.
    let {
        config,
        aoSalvo,
        passo = $bindable('setor'),
        registro = null,
        aoCancelar = undefined,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        passo?: Passo;
        registro?: RegistroEstrutura | null;
        aoCancelar?: () => void;
    } = $props();

    // Setor, cargo e ação têm a mesma forma: nome, código, sigla e descrição
    // (AGENTS.md §16). O vínculo saiu da tela e deu lugar à ação.
    type Item = Passo;
    // Passo ativo: Setor, Cargo ou Ação. As etapas e a navegação ficam no App.
    export type Passo = 'setor' | 'cargo' | 'acao';

    let item = $derived<Item>(passo);
    const prefixo: Record<Item, string> = { setor: 'STOR', cargo: 'CRGO', acao: 'ACAO' };
    const rotulo: Record<Item, string> = { setor: 'Setor', cargo: 'Cargo', acao: 'Ação' };
    // Ação é feminino: a mensagem é escrita por item para não sair "Ação salvo".
    const mensagemSalvo: Record<Item, string> = {
        setor: 'Setor salvo.',
        cargo: 'Cargo salvo.',
        acao: 'Ação salva.',
    };

    let nome = $state('');
    let codigo = $state('');
    // Sigla opcional do setor, cargo ou ação, com até 8 caracteres.
    let sigla = $state('');
    let descricao = $state('');
    let erro = $state('');
    let salvando = $state(false);
    // Confirmação do Salvar (§8): o item só grava depois do aceite.
    let confirmacaoItem = $state(false);

    // A ação é o único item com código editável: nasce automático (ACAO + 4
    // números), mas o cadastro pode trocá-lo depois. Setor e cargo continuam
    // com o código automático somente leitura.
    let codigoEditavel = $derived(item === 'acao');

    /** Abre a confirmação do item antes de gravar. */
    function pedirConfirmacaoItem(evento: SubmitEvent): void {
        evento.preventDefault();
        if (salvando) return;
        erro = '';
        if (nome.trim() === '') {
            erro = 'Informe o nome.';
            return;
        }
        if (codigo.trim() === '') {
            erro = 'Informe o código.';
            return;
        }
        confirmacaoItem = true;
    }

    /** Cancelar volta ao cadastro novo sem manter os campos do registro editado. */
    function cancelar(): void {
        nome = '';
        codigo = '';
        sigla = '';
        descricao = '';
        erro = '';
        void atualizarCodigo();
        aoCancelar?.();
    }

    onMount(() => {
        void atualizarCodigo();
    });

    // O mesmo efeito trata entrada/saída de edição e troca de passo. Sem o
    // 'passoAnterior', limpar o registro depois de salvar apagaria o formulário
    // antes de o usuário ver a confirmação.
    let passoAnterior = $state<Passo | null>(null);
    $effect(() => {
        const atual = passo;
        const r = registro;
        if (r && r.entidade === atual) {
            nome = r.item.name;
            // O código do registro em edição não pode ser trocado pelo próximo da etapa.
            geracaoCodigo++;
            codigo = r.item.code;
            sigla = r.item.sigla ?? '';
            descricao = r.item.description ?? '';
            erro = '';
        } else if (passoAnterior !== atual) {
            nome = '';
            sigla = '';
            descricao = '';
            erro = '';
            void atualizarCodigo();
        }
        passoAnterior = atual;
    });

    /** Evita que uma resposta atrasada sobrescreva o código do registro em edição. */
    let geracaoCodigo = 0;

    /** Código automático do item ativo, gerado no servidor. */
    async function atualizarCodigo(): Promise<void> {
        const minha = ++geracaoCodigo;
        const r = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'estrutura_proximo_codigo', { entidade: item });
        if (minha !== geracaoCodigo) return;
        if (r.ok) {
            codigo = r.codigo;
        } else {
            codigo = '';
            erro = r.error;
        }
    }

    async function salvar(): Promise<void> {
        erro = '';
        salvando = true;
        const dados: Record<string, unknown> = {
            entidade: item,
            name: nome,
            code: codigo,
            sigla,
            description: descricao,
        };
        if (registro?.entidade === item) {
            dados.id = registro.item.id;
        }
        const r = await operationApi(config.apiUrl, config.sesskey, 'estrutura_salvar', dados);
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo(mensagemSalvo[item]);
        nome = '';
        sigla = '';
        descricao = '';
        void atualizarCodigo();
    }
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">{registro?.entidade === item ? `Editar: ${rotulo[item]}` : `Novo: ${rotulo[item]}`}</h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    <form class="gs-campos" onsubmit={pedirConfirmacaoItem}>
        <label class="sys-label" for="est-nome">Nome</label>
        <input id="est-nome" class="sys-input" type="text" required bind:value={nome} />

        <label class="sys-label" for="est-sigla">Sigla</label>
        <input id="est-sigla" class="sys-input" type="text" maxlength="8"
            bind:value={sigla} placeholder="Até 8 caracteres" />

        <label class="sys-label" for="est-codigo">Código</label>
        <input id="est-codigo" class="sys-input" type="text" required readonly={!codigoEditavel}
            aria-describedby="est-codigo-ajuda" bind:value={codigo}
            placeholder={prefixo[item] + '0001'} />
        <p id="est-codigo-ajuda" class="sys-muted">
            {#if codigoEditavel}
                Gerado automaticamente como ACAO + 4 números crescentes; pode ser editado.
            {:else}
                Gerado automaticamente como {prefixo[item]} + 4 números.
            {/if}
        </p>

        <label class="sys-label" for="est-descricao">Descrição</label>
        <textarea id="est-descricao" class="sys-textarea" rows="3" bind:value={descricao}></textarea>

        <div class="gs-rodape">
            {#if registro?.entidade === item}
                <button type="button" class="sys-btn sys-btn-outline" onclick={cancelar}>Cancelar</button>
            {/if}
            <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando} aria-busy={salvando}>Salvar</button>
        </div>
    </form>
</div>

<DialogoConfirmacao
    aberto={confirmacaoItem}
    titulo={registro?.entidade === item ? 'Salvar alterações' : 'Salvar cadastro'}
    mensagem={registro?.entidade === item
        ? `Confirmar as alterações em "${nome}"? A gravação será registrada no histórico de auditoria.`
        : `Confirmar o cadastro "${nome}"? A gravação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={() => {
        confirmacaoItem = false;
        void salvar();
    }}
    aoCancelar={() => (confirmacaoItem = false)}
/>

<style>
    .gs-form {
        display: grid;
        gap: 1rem;
    }
    .gs-campos {
        display: grid;
        gap: 0.6rem;
    }
    .gs-rodape {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 0.6rem;
    }
</style>
