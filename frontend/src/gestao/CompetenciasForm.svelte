<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import ListaCompetencias from './ListaCompetencias.svelte';
    import MultiSelect from './MultiSelect.svelte';
    import SeletorUnico from './SeletorUnico.svelte';
    import type {
        Competencia,
        EntidadeCompetencia,
        FuncaoCognitivaTipo,
        Opcao,
        RegistroCompetencia,
        TipoCompetencia,
    } from './types';

    let {
        config,
        entidade,
        registro = null,
        aoSalvo,
        aoCancelar,
        aoErro,
        aoEditar,
        aoDetalhar,
    }: {
        config: ConfigApp;
        entidade: EntidadeCompetencia;
        /** Tipo, competência ou perfil em edição; nulo cria um novo. */
        registro?: RegistroCompetencia | null;
        aoSalvo: (mensagem: string) => void;
        aoCancelar?: () => void;
        /** Erro, edição e detalhe da lista embutida da etapa. */
        aoErro: (mensagem: string) => void;
        aoEditar: (registro: RegistroCompetencia) => void;
        aoDetalhar: (registro: RegistroCompetencia, gatilho: HTMLElement) => void;
    } = $props();

    // Títulos da lista embutida, um por etapa.
    const TITULO_LISTA: Record<EntidadeCompetencia, string> = {
        tipo: 'Tipos de competência cadastrados',
        competencia: 'Competências cadastradas',
        perfil: 'Perfis cadastrados',
        funcao_cognitiva_tipo: 'Tipos de função cadastrados',
        funcao_cognitiva: 'Funções cognitivas cadastradas',
    };

    // Recarrega a lista embutida depois de salvar ou excluir um registro.
    let versaoListas = $state(0);

    const PREFIXO: Record<EntidadeCompetencia, string> = {
        tipo: 'TCMP',
        competencia: 'COMP',
        perfil: 'PEFL',
        funcao_cognitiva_tipo: 'TFCG',
        funcao_cognitiva: 'FCOG',
    };
    const ROTULO: Record<EntidadeCompetencia, string> = {
        tipo: 'Tipo de competência',
        competencia: 'Competência',
        perfil: 'Perfil',
        funcao_cognitiva_tipo: 'Tipo de função',
        funcao_cognitiva: 'Função cognitiva',
    };

    let nome = $state('');
    let codigo = $state('');
    let descricao = $state('');
    // Sigla da função cognitiva (opcional, até 8 caracteres).
    let sigla = $state('');
    let tipoid = $state(0);
    let competenciaids = $state<number[]>([]);
    let tipos = $state<TipoCompetencia[]>([]);
    let funcaotipos = $state<FuncaoCognitivaTipo[]>([]);
    let competencias = $state<Competencia[]>([]);
    let carregando = $state(true);
    let erro = $state('');
    let salvando = $state(false);
    let confirmar = $state(false);

    let editando = $derived(registro?.entidade === entidade);
    let ehCompetencia = $derived(entidade === 'competencia');
    let ehPerfil = $derived(entidade === 'perfil');
    let ehFuncao = $derived(entidade === 'funcao_cognitiva');
    // O perfil escolhe competências no multiselect (id + nome já cadastrado).
    let opcoesCompetencias = $derived<Opcao[]>(
        competencias.map((competencia) => ({ id: competencia.id, nome: `${competencia.name} · ${competencia.code}` })),
    );
    // A função cognitiva escolhe um único tipo no seletor de consulta.
    let opcoesFuncaoTipos = $derived<Opcao[]>(
        funcaotipos.map((tipo) => ({ id: tipo.id, nome: `${tipo.name} · ${tipo.code}` })),
    );
    // Sem a base da etapa não há como cadastrar: a competência exige tipo, o perfil
    // exige competência e a função cognitiva exige tipo de função.
    let semBase = $derived(
        (ehCompetencia && tipos.length === 0)
        || (ehPerfil && competencias.length === 0)
        || (ehFuncao && funcaotipos.length === 0),
    );

    /** Carrega tipos e competências para os dropdowns e prepara o código do registro. */
    onMount(async () => {
        const lista = await operationApi<{
            tipos: TipoCompetencia[];
            competencias: Competencia[];
            funcaotipos: FuncaoCognitivaTipo[];
        }>(config.apiUrl, config.sesskey, 'competencia_listar');
        carregando = false;
        if (!lista.ok) {
            erro = lista.error;
            return;
        }
        tipos = lista.tipos;
        competencias = lista.competencias;
        funcaotipos = lista.funcaotipos;

        if (registro && registro.entidade === entidade) {
            nome = registro.name;
            codigo = registro.code;
            descricao = registro.description;
            if (registro.entidade === 'competencia' || registro.entidade === 'funcao_cognitiva') {
                tipoid = registro.tipoid;
            }
            if (registro.entidade === 'competencia'
                || registro.entidade === 'perfil'
                || registro.entidade === 'funcao_cognitiva') {
                sigla = registro.sigla;
            }
            if (registro.entidade === 'perfil') {
                competenciaids = [...registro.competenciaids];
            }
            return;
        }
        await atualizarCodigo();
    });

    /** Evita que uma resposta atrasada sobrescreva o código do registro em edição. */
    let geracaoCodigo = 0;

    /** Código automático da etapa ativa (TCMP/COMP/PEFL/TFCG/FCOG + 4 números), somente leitura. */
    async function atualizarCodigo(): Promise<void> {
        const minha = ++geracaoCodigo;
        const r = ehPerfil
            ? await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'perfil_proximo_codigo')
            : await operationApi<{ codigo: string }>(
                config.apiUrl, config.sesskey, 'competencia_proximo_codigo', { campo: entidade },
            );
        if (minha !== geracaoCodigo) return;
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
        if (ehFuncao && !tipoid) {
            erro = 'Selecione o tipo da função.';
            return;
        }
        if ((ehCompetencia || ehPerfil || ehFuncao) && sigla.trim().length > 8) {
            erro = 'A sigla deve ter no máximo 8 caracteres.';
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
        if (ehCompetencia || ehFuncao) {
            dados.tipoid = tipoid;
        }
        if (ehCompetencia || ehPerfil || ehFuncao) {
            dados.sigla = sigla.trim();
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
        versaoListas++;
        if (!eraEdicao) {
            nome = '';
            descricao = '';
            sigla = '';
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
        sigla = '';
        tipoid = 0;
        competenciaids = [];
        erro = '';
        void atualizarCodigo();
        aoCancelar?.();
    }

    /** Exclusão na lista embutida: recarrega os cadastros e avisa pelo toast. */
    function excluiu(mensagem: string): void {
        versaoListas++;
        aoSalvo(mensagem);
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
            {:else if ehFuncao}
                Nenhum tipo de função cadastrado. Cadastre um tipo na etapa
                <strong>Tipo de função</strong> para poder criar uma função cognitiva.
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

            {#if ehFuncao}
                <SeletorUnico rotulo="Tipo de função" opcoes={opcoesFuncaoTipos}
                    bind:selecionado={tipoid} textoVazio="Nenhum tipo de função cadastrado." />
            {/if}

            {#if ehPerfil}
                <MultiSelect rotulo="Competências" opcoes={opcoesCompetencias}
                    bind:selecionados={competenciaids} textoVazio="Nenhuma competência cadastrada." />
            {/if}

            {#if ehCompetencia || ehPerfil || ehFuncao}
                <label class="sys-label" for="ped-sigla">Sigla</label>
                <input id="ped-sigla" class="sys-input" type="text" maxlength="8"
                    bind:value={sigla} placeholder="Até 8 caracteres" />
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

        <!-- Cadastrados da etapa: a tabela da antiga seção Cadastrados fica no fim
             do próprio formulário, com exportação, edição, detalhe e exclusão. -->
        <section class="gs-cadastrados-embutidos" aria-label={TITULO_LISTA[entidade]}>
            <hr class="gs-divisor" />
            <h4 class="gs-passo-subtitulo">{TITULO_LISTA[entidade]}</h4>
            <ListaCompetencias {config} {entidade} versao={versaoListas} {aoEditar} {aoErro}
                aoSucesso={excluiu} {aoDetalhar} />
        </section>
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

