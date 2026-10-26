<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import MultiSelect from './MultiSelect.svelte';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import type { Opcao, RegistroEstrutura, Usuario } from './types';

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

    // Vínculo: um usuário, com cargos e setores escolhidos (AGENTS.md §16).
    let usuarios = $state<Usuario[]>([]);
    let cargos = $state<Opcao[]>([]);
    let setores = $state<Opcao[]>([]);
    let usuarioId = $state(0);
    let cargoids = $state<number[]>([]);
    let setorids = $state<number[]>([]);
    let salvandoVinculo = $state(false);
    let erroVinculo = $state('');
    // Confirmações do Salvar (§8): o item e o vínculo só gravam depois do aceite.
    let confirmacaoVinculo = $state(false);
    let confirmacaoItem = $state(false);

    /**
     * Nomes dos cargos e setores que já vêm no registro em edição (§16). Eles
     * preenchem as etiquetas do MultiSelect antes de a API responder, para o
     * formulário de edição nunca exibir ids crus.
     */
    function nomesDoVinculo(ids: number[], nomes: string[]): Record<number, string> {
        if (ids.length !== nomes.length) return {};
        return Object.fromEntries(ids.map((id, indice) => [id, nomes[indice]]));
    }
    const nomesCargos = $derived(
        registro?.entidade === 'vinculo'
            ? nomesDoVinculo(registro.vinculo.cargoids, registro.vinculo.cargos)
            : {},
    );
    const nomesSetores = $derived(
        registro?.entidade === 'vinculo'
            ? nomesDoVinculo(registro.vinculo.setorids, registro.vinculo.setores)
            : {},
    );
    // O usuário do vínculo entra na lista com o nome que veio do backend, mesmo
    // antes de a busca de usuários terminar.
    const usuariosDoFormulario = $derived(
        registro?.entidade === 'vinculo' && !usuarios.some((u) => u.id === registro.vinculo.userid)
            ? [{ id: registro.vinculo.userid, nome: registro.vinculo.usuario }, ...usuarios]
            : usuarios,
    );

    /** Abre a confirmação do vínculo antes de gravar. */
    function pedirConfirmacaoVinculo(evento: SubmitEvent): void {
        evento.preventDefault();
        if (salvandoVinculo) return;
        confirmacaoVinculo = true;
    }

    /** Abre a confirmação do setor/cargo antes de gravar. */
    function pedirConfirmacaoItem(evento: SubmitEvent): void {
        evento.preventDefault();
        if (salvando) return;
        confirmacaoItem = true;
    }

    /** Carrega usuários e a estrutura existente, para os dropdowns do vínculo. */
    async function carregarVinculo(): Promise<void> {
        const [u, e] = await Promise.all([
            operationApi<{ usuarios: Usuario[] }>(config.apiUrl, config.sesskey, 'usuarios'),
            operationApi<{ setores: { id: number; name: string; code: string }[]; cargos: { id: number; name: string; code: string }[] }>(config.apiUrl, config.sesskey, 'estrutura_listar'),
        ]);
        if (u.ok) usuarios = u.usuarios;
        if (e.ok) {
            setores = e.setores.map((s) => ({ id: s.id, nome: s.name }));
            cargos = e.cargos.map((c) => ({ id: c.id, nome: c.name }));
        }
    }

    async function salvarVinculo(): Promise<void> {
        erroVinculo = '';
        salvandoVinculo = true;
        const dados: Record<string, unknown> = {
            userid: usuarioId,
            cargoids,
            setorids,
        };
        if (registro?.entidade === 'vinculo') {
            dados.id = registro.vinculo.id;
        }
        const r = await operationApi(config.apiUrl, config.sesskey, 'estrutura_vinculo', dados);
        salvandoVinculo = false;
        if (!r.ok) {
            erroVinculo = r.error;
            return;
        }
        aoSalvo('Vínculo salvo.');
        await carregarVinculo();
        usuarioId = 0;
        cargoids = [];
        setorids = [];
    }

    /** Cancelar volta ao cadastro novo sem manter os campos do registro editado. */
    function cancelar(): void {
        nome = '';
        codigo = '';
        sigla = '';
        descricao = '';
        erro = '';
        usuarioId = 0;
        cargoids = [];
        setorids = [];
        erroVinculo = '';
        if (passo !== 'vinculo') {
            void atualizarCodigo();
        }
        aoCancelar?.();
    }

    // Setor e cargo têm a mesma forma: nome, código e descrição (AGENTS.md §16).
    type Item = 'setor' | 'cargo';
    // Passo ativo: Setor, Cargo ou Vínculo. As etapas e a navegação ficam no App.
    export type Passo = 'setor' | 'cargo' | 'vinculo';
    let item = $derived<Item>(passo === 'cargo' ? 'cargo' : 'setor');
    const prefixo: Record<Item, string> = { setor: 'STOR', cargo: 'CRGO' };
    const rotulo: Record<Item, string> = { setor: 'Setor', cargo: 'Cargo' };

    let nome = $state('');
    let codigo = $state('');
    // Sigla opcional do setor/cargo, com até 8 caracteres.
    let sigla = $state('');
    let descricao = $state('');
    let erro = $state('');
    let salvando = $state(false);

    onMount(() => {
        void carregarVinculo();
    });

    // O mesmo efeito trata entrada/saída de edição e troca de passo. Sem o
    // 'passoAnterior', limpar o registro depois de salvar apagaria o formulário
    // antes de o usuário ver a confirmação.
    let passoAnterior = $state<Passo | null>(null);
    $effect(() => {
        const atual = passo;
        const r = registro;
        if (atual === 'vinculo') {
            if (r?.entidade === 'vinculo') {
                usuarioId = r.vinculo.userid;
                cargoids = [...r.vinculo.cargoids];
                setorids = [...r.vinculo.setorids];
                erroVinculo = '';
            } else if (passoAnterior !== 'vinculo') {
                usuarioId = 0;
                cargoids = [];
                setorids = [];
                erroVinculo = '';
            }
            passoAnterior = atual;
            return;
        }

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

    /** Código automático do item ativo, somente leitura na tela. */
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
        aoSalvo(`${rotulo[item]} salvo.`);
        await carregarVinculo();
        nome = '';
        sigla = '';
        descricao = '';
        void atualizarCodigo();
    }
</script>

<div class="gs-form">
    {#if passo !== 'vinculo'}
    <h3 class="gs-passo-titulo">{registro?.entidade === item ? `Editar: ${rotulo[item]}` : `Novo: ${rotulo[item]}`}</h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    <form class="gs-campos" onsubmit={pedirConfirmacaoItem}>
        <label class="sys-label" for="est-nome">Nome</label>
        <input id="est-nome" class="sys-input" type="text" required bind:value={nome} />

        <label class="sys-label" for="est-codigo">Código</label>
        <input id="est-codigo" class="sys-input" type="text" required readonly bind:value={codigo}
            placeholder={prefixo[item] + '0001'} />

        <label class="sys-label" for="est-sigla">Sigla</label>
        <input id="est-sigla" class="sys-input" type="text" maxlength="8"
            bind:value={sigla} placeholder="Até 8 caracteres" />

        <label class="sys-label" for="est-descricao">Descrição</label>
        <textarea id="est-descricao" class="sys-textarea" rows="3" bind:value={descricao}></textarea>

        <div class="gs-rodape">
            {#if registro?.entidade === item}
                <button type="button" class="sys-btn sys-btn-outline" onclick={cancelar}>Cancelar</button>
            {/if}
            <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando} aria-busy={salvando}>Salvar</button>
        </div>
    </form>
    {/if}

    {#if passo === 'vinculo'}
    <h3 class="gs-passo-titulo">{registro?.entidade === 'vinculo' ? 'Editar vínculo' : 'Novo vínculo'}</h3>

    {#if erroVinculo}
        <div class="sys-alert sys-alert-error" role="alert">{erroVinculo}</div>
    {/if}

    <form class="gs-campos" onsubmit={pedirConfirmacaoVinculo}>
        <label class="sys-label" for="est-usuario">Usuário</label>
        <select id="est-usuario" class="sys-select" required bind:value={usuarioId}
            disabled={registro?.entidade === 'vinculo'}>
            <option value={0} disabled>Escolha um usuário</option>
            {#each usuariosDoFormulario as u (u.id)}
                <option value={u.id}>{u.nome}</option>
            {/each}
        </select>

        <MultiSelect rotulo="Cargos" opcoes={cargos} nomes={nomesCargos} bind:selecionados={cargoids} textoVazio="Nenhum cargo cadastrado." />
        <MultiSelect rotulo="Setores" opcoes={setores} nomes={nomesSetores} bind:selecionados={setorids} textoVazio="Nenhum setor cadastrado." />

        <div class="gs-rodape">
            {#if registro?.entidade === 'vinculo'}
                <button type="button" class="sys-btn sys-btn-outline" onclick={cancelar}>Cancelar</button>
            {/if}
            <button type="submit" class="sys-btn sys-btn-primary" disabled={salvandoVinculo || usuarioId === 0} aria-busy={salvandoVinculo}>Salvar vínculo</button>
        </div>
    </form>
    {/if}

</div>

<DialogoConfirmacao
    aberto={confirmacaoItem}
    titulo={registro?.entidade === item ? 'Salvar alterações' : 'Salvar cadastro'}
    mensagem={registro?.entidade === item
        ? `Confirmar as alterações em "${nome}"? A gravação será registrada no histórico de auditoria.`
        : `Confirmar o cadastro de ${rotulo[item].toLowerCase()} "${nome}"? A gravação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={() => {
        confirmacaoItem = false;
        void salvar();
    }}
    aoCancelar={() => (confirmacaoItem = false)}
/>

<DialogoConfirmacao
    aberto={confirmacaoVinculo}
    titulo={registro?.entidade === 'vinculo' ? 'Salvar alterações' : 'Salvar vínculo'}
    mensagem="Confirmar a gravação deste vínculo? A ação será registrada no histórico de auditoria."
    textoConfirmar="Salvar"
    aoConfirmar={() => {
        confirmacaoVinculo = false;
        void salvarVinculo();
    }}
    aoCancelar={() => (confirmacaoVinculo = false)}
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
