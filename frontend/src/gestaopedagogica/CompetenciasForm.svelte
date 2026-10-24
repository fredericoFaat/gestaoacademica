<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../gestaoservicos/DialogoConfirmacao.svelte';
    import MultiSelect from '../gestaoservicos/MultiSelect.svelte';
    import type { Opcao } from '../gestaoservicos/types';
    import type { Competencia, EntidadeCompetencia, RegistroCompetencia, TipoCompetencia } from './types';

    let {
        config,
        entidade,
        registro = null,
        aoSalvo,
        aoCancelar,
    }: {
        config: ConfigApp;
        entidade: EntidadeCompetencia;
        /** Tipo, competência ou perfil em edição; nulo cria um novo. */
        registro?: RegistroCompetencia | null;
        aoSalvo: (mensagem: string) => void;
        aoCancelar?: () => void;
    } = $props();

    const PREFIXO: Record<EntidadeCompetencia, string> = {
        tipo: 'TCMP',
        competencia: 'COMP',
        perfil: 'PEFL',
    };
    const ROTULO: Record<EntidadeCompetencia, string> = {
        tipo: 'Tipo de competência',
        competencia: 'Competência',
        perfil: 'Perfil',
    };

    let nome = $state('');
    let codigo = $state('');
    let descricao = $state('');
    let tipoid = $state(0);
    let competenciaids = $state<number[]>([]);
    let tipos = $state<TipoCompetencia[]>([]);
    let competencias = $state<Competencia[]>([]);
    let carregando = $state(true);
    let erro = $state('');
    let salvando = $state(false);
    let confirmar = $state(false);

    let editando = $derived(registro?.entidade === entidade);
    let ehCompetencia = $derived(entidade === 'competencia');
    let ehPerfil = $derived(entidade === 'perfil');
    // O perfil escolhe competências no multiselect (id + nome já cadastrado).
    let opcoesCompetencias = $derived<Opcao[]>(
        competencias.map((competencia) => ({ id: competencia.id, nome: `${competencia.name} · ${competencia.code}` })),
    );
    // Sem a base da etapa não há como cadastrar: competência exige tipo, perfil exige competência.
    let semBase = $derived((ehCompetencia && tipos.length === 0) || (ehPerfil && competencias.length === 0));

    /** Carrega tipos e competências para os dropdowns e prepara o código do registro. */
    onMount(async () => {
        const lista = await operationApi<{ tipos: TipoCompetencia[]; competencias: Competencia[] }>(
            config.apiUrl, config.sesskey, 'competencia_listar',
        );
        carregando = false;
        if (!lista.ok) {
            erro = lista.error;
            return;
        }
        tipos = lista.tipos;
        competencias = lista.competencias;

        if (registro && registro.entidade === entidade) {
            nome = registro.name;
            codigo = registro.code;
            descricao = registro.description;
            if (registro.entidade === 'competencia') {
                tipoid = registro.tipoid;
            }
            if (registro.entidade === 'perfil') {
                competenciaids = [...registro.competenciaids];
            }
            return;
        }
        await atualizarCodigo();
    });

    /** Código automático da etapa ativa (TCMP/COMP/PEFL + 4 números), somente leitura. */
    async function atualizarCodigo(): Promise<void> {
        const r = ehPerfil
            ? await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'perfil_proximo_codigo')
            : await operationApi<{ codigo: string }>(
                config.apiUrl, config.sesskey, 'competencia_proximo_codigo', { campo: entidade },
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
        if (ehCompetencia && !tipoid) {
            erro = 'Selecione o tipo da competência.';
            return;
        }
        if (ehPerfil && competenciaids.length === 0) {
            erro = 'Selecione ao menos uma competência para o perfil.';
            return;
        }
        confirmar = true;
    }

    /** Grava a etapa depois do aceite; perfil tem ação própria na API. */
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
        if (ehCompetencia) {
            dados.tipoid = tipoid;
        }
        if (ehPerfil) {
            dados.competenciaids = competenciaids;
        }
        if (registro?.entidade === entidade) {
            dados.id = registro.id;
        }

        const acao = ehPerfil ? 'perfil_salvar' : 'competencia_salvar';
        const r = await operationApi(config.apiUrl, config.sesskey, acao, { ...dados, entidade });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo(`${ROTULO[entidade]} ${eraEdicao ? 'atualizado' : 'salvo'}.`);
        if (!eraEdicao) {
            nome = '';
            descricao = '';
            tipoid = 0;
            competenciaids = [];
            await atualizarCodigo();
        }
    }

    /** Cancela a edição: limpa a etapa e volta ao cadastro novo. */
    function cancelar(): void {
        nome = '';
        codigo = '';
        descricao = '';
        tipoid = 0;
        competenciaids = [];
        erro = '';
        void atualizarCodigo();
        aoCancelar?.();
    }
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">
        {editando ? `Editar: ${ROTULO[entidade]}` : `Novo: ${ROTULO[entidade]}`}
    </h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if semBase}
        <p class="sys-vazio">
            {#if ehPerfil}
                Nenhuma competência cadastrada. Cadastre uma competência na etapa
                <strong>Competência</strong> para poder criar um perfil.
            {:else}
                Nenhum tipo de competência cadastrado. Cadastre um tipo na etapa
                <strong>Tipo de competência</strong> para poder criar uma competência.
            {/if}
        </p>
    {:else}
        <form class="gs-campos" onsubmit={pedirConfirmacao}>
            <label class="sys-label" for="ped-nome">Nome</label>
            <input id="ped-nome" class="sys-input" type="text" required maxlength="255" bind:value={nome} />

            <label class="sys-label" for="ped-codigo">Código</label>
            <input id="ped-codigo" class="sys-input" type="text" required maxlength="32" readonly
                bind:value={codigo} placeholder={`${PREFIXO[entidade]}0001`} />
            <p class="sys-muted">Gerado automaticamente como {PREFIXO[entidade]} + 4 números.</p>

            {#if ehCompetencia}
                <label class="sys-label" for="ped-tipo">Tipo de competência</label>
                <select id="ped-tipo" class="sys-select" required bind:value={tipoid}>
                    <option value={0}>Selecione o tipo…</option>
                    {#each tipos as tipo (tipo.id)}
                        <option value={tipo.id}>{tipo.name} · {tipo.code}</option>
                    {/each}
                </select>
            {/if}

            {#if ehPerfil}
                <MultiSelect rotulo="Competências" opcoes={opcoesCompetencias}
                    bind:selecionados={competenciaids} textoVazio="Nenhuma competência cadastrada." />
            {/if}

            <label class="sys-label" for="ped-descricao">Descrição</label>
            <textarea id="ped-descricao" class="sys-textarea" rows="4" bind:value={descricao}></textarea>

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
    titulo={editando ? 'Salvar alterações' : `Salvar ${ROTULO[entidade].toLowerCase()}`}
    mensagem={editando
        ? `Confirmar as alterações em "${nome}"? A gravação será registrada no histórico de auditoria.`
        : `Confirmar o cadastro de ${ROTULO[entidade].toLowerCase()} "${nome}"? A gravação será registrada no histórico de auditoria.`}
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
