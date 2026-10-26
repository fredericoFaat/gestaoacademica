<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../gestaoservicos/DialogoConfirmacao.svelte';
    import type { RegistroProjeto } from './types';

    let {
        config,
        registro = null,
        aoSalvo,
        aoCancelar,
    }: {
        config: ConfigApp;
        /** Registro em edição; nulo cria um novo. */
        registro?: RegistroProjeto | null;
        aoSalvo: (mensagem: string) => void;
        aoCancelar?: () => void;
    } = $props();

    const PREFIXO = 'PPCS';
    const ROTULO = 'Projeto pedagógico de curso';

    let nome = $state('');
    let codigo = $state('');
    let descricao = $state('');
    let carregando = $state(true);
    let erro = $state('');
    let salvando = $state(false);
    let confirmar = $state(false);

    let editando = $derived(registro !== null);

    onMount(async () => {
        if (registro) {
            nome = registro.name;
            codigo = registro.code;
            descricao = registro.description;
            carregando = false;
            return;
        }
        await atualizarCodigo();
        carregando = false;
    });

    /** Código automático do projeto (PPCS + 4 números crescentes). */
    async function atualizarCodigo(): Promise<void> {
        const r = await operationApi<{ codigo: string }>(
            config.apiUrl, config.sesskey, 'projeto_proximo_codigo',
        );
        if (r.ok) {
            codigo = r.codigo;
        } else {
            codigo = '';
            erro = r.error;
        }
    }

    /** Valida os campos e abre a confirmação de gravação/auditoria. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        if (salvando) return;
        erro = '';
        if (!nome.trim()) {
            erro = 'Preencha o nome.';
            return;
        }
        if (!codigo.trim()) {
            erro = 'Preencha o código.';
            return;
        }
        confirmar = true;
    }

    /** Grava a etapa depois do aceite; a API escolhe o código e valida os campos. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const eraEdicao = editando;
        const dados: Record<string, unknown> = {
            name: nome.trim(),
            code: codigo.trim(),
            description: descricao,
        };
        if (registro) {
            dados.id = registro.id;
        }
        const r = await operationApi(config.apiUrl, config.sesskey, 'projeto_salvar', dados);
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo(`${ROTULO} ${eraEdicao ? 'atualizado' : 'salvo'}.`);
        if (!eraEdicao) {
            nome = '';
            descricao = '';
            await atualizarCodigo();
        }
    }

    /** Cancela a edição: limpa a etapa e volta ao cadastro novo. */
    function cancelar(): void {
        nome = '';
        codigo = '';
        descricao = '';
        erro = '';
        void atualizarCodigo();
        aoCancelar?.();
    }
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">{editando ? `Editar: ${ROTULO}` : `Novo: ${ROTULO}`}</h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <form class="gs-campos" onsubmit={pedirConfirmacao}>
            <label class="sys-label" for="ppr-nome">Nome</label>
            <input id="ppr-nome" class="sys-input" type="text" required maxlength="255" bind:value={nome} />

            <label class="sys-label" for="ppr-codigo">Código</label>
            <input id="ppr-codigo" class="sys-input" type="text" required maxlength="32" readonly
                bind:value={codigo} placeholder={`${PREFIXO}0001`} />
            <p class="sys-muted">Gerado automaticamente como {PREFIXO} + 4 números.</p>

            <label class="sys-label" for="ppr-descricao">Descrição</label>
            <textarea id="ppr-descricao" class="sys-textarea" rows="4" bind:value={descricao}></textarea>

            <div class="gs-rodape">
                {#if editando}
                    <button type="button" class="sys-btn sys-btn-outline" onclick={cancelar}>Cancelar</button>
                {/if}
                <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando} aria-busy={salvando}>
                    Salvar
                </button>
            </div>
        </form>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo={editando ? 'Salvar alterações' : `Salvar ${ROTULO.toLowerCase()}`}
    mensagem={editando
        ? 'Confirmar as alterações? A gravação será registrada no histórico de auditoria.'
        : `Confirmar o cadastro de ${ROTULO.toLowerCase()}? A gravação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>

<style>
    .gs-form,
    .gs-campos {
        display: grid;
        gap: 0.6rem;
    }
    .gs-rodape {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 0.6rem;
        margin-top: 0.5rem;
    }
</style>
