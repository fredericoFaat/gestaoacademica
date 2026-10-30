<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import CodigoConfirmacao from '../gestao/CodigoConfirmacao.svelte';
    import DialogoConfirmacao from '../gestao/DialogoConfirmacao.svelte';
    import MultiSelect from '../gestao/MultiSelect.svelte';
    import type { Competencia, Opcao } from '../gestao/types';
    import type {
        Ementa,
        EntidadeUnidade,
        RegistroUnidade,
        TipoConteudoAprendizagem,
        TipoUnidadeCurricular,
        UnidadeCurricular,
    } from './types';

    let {
        config,
        entidade,
        registro = null,
        aoSalvo,
        aoCancelar,
    }: {
        config: ConfigApp;
        entidade: EntidadeUnidade;
        /** Registro em edição; nulo cria um novo. */
        registro?: RegistroUnidade | null;
        aoSalvo: (mensagem: string) => void;
        aoCancelar?: () => void;
    } = $props();

    const PREFIXO: Record<EntidadeUnidade, string> = {
        tipo_uc: 'TUCR',
        unidade: 'UCLR',
        ementa: 'EMTA',
        tipo_conteudo: 'TCAP',
        elemento: 'ELCR',
    };
    const ROTULO: Record<EntidadeUnidade, string> = {
        tipo_uc: 'Tipo de unidade didática',
        unidade: 'Unidade didática',
        ementa: 'Ementa',
        tipo_conteudo: 'Tipo de conteúdo de aprendizagem',
        elemento: 'Conteúdo de aprendizagem',
    };

    let nome = $state('');
    let codigo = $state('');
    let descricao = $state('');
    let tipoid = $state(0);
    let unidadecurricularids = $state<number[]>([]);
    let ementaids = $state<number[]>([]);
    let competenciaids = $state<number[]>([]);
    let tipoconteudoids = $state<number[]>([]);
    // Te/Pr: a natureza do conteúdo de aprendizagem (ao menos uma marcada).
    let teoria = $state(false);
    let pratica = $state(false);
    let tipos = $state<TipoUnidadeCurricular[]>([]);
    let unidades = $state<UnidadeCurricular[]>([]);
    let ementas = $state<Ementa[]>([]);
    let competencias = $state<Competencia[]>([]);
    let tiposconteudo = $state<TipoConteudoAprendizagem[]>([]);
    let carregando = $state(true);
    let erro = $state('');
    let salvando = $state(false);
    let confirmar = $state(false);

    let editando = $derived(registro?.entidade === entidade);
    let ehUnidade = $derived(entidade === 'unidade');
    let ehEmenta = $derived(entidade === 'ementa');
    let ehElemento = $derived(entidade === 'elemento');
    // Tipo de unidade e tipo de conteúdo não têm campo Nome: o código é o rótulo.
    let semNome = $derived(entidade === 'tipo_uc' || entidade === 'tipo_conteudo');
    // Nome exibido nas confirmações: o registro sem nome é identificado pelo código.
    let rotuloRegistro = $derived(nome.trim() || codigo);
    let opcoesUnidades = $derived<Opcao[]>(
        unidades.map((unidade) => ({ id: unidade.id, nome: `${unidade.name} · ${unidade.code}` })),
    );
    let opcoesEmentas = $derived<Opcao[]>(
        ementas.map((ementa) => ({ id: ementa.id, nome: `${ementa.name} · ${ementa.code}` })),
    );
    let opcoesCompetencias = $derived<Opcao[]>(
        competencias.map((competencia) => ({ id: competencia.id, nome: `${competencia.name} · ${competencia.code}` })),
    );
    let opcoesTiposConteudo = $derived<Opcao[]>(
        tiposconteudo.map((tipo) => ({ id: tipo.id, nome: tipo.code || tipo.name })),
    );
    // Sem a base da etapa não há como cadastrar o próximo nível do currículo.
    let semBase = $derived(
        (ehUnidade && tipos.length === 0)
        || (ehEmenta && unidades.length === 0)
        || (ehElemento && (ementas.length === 0 || tiposconteudo.length === 0)),
    );

    /** Carrega o currículo e, no elemento, também as competências. */
    onMount(async () => {
        const lista = await operationApi<{
            tipos: TipoUnidadeCurricular[];
            unidades: UnidadeCurricular[];
            ementas: Ementa[];
            tiposconteudo: TipoConteudoAprendizagem[];
        }>(config.apiUrl, config.sesskey, 'unidade_listar');
        if (!lista.ok) {
            carregando = false;
            erro = lista.error;
            return;
        }
        tipos = lista.tipos;
        unidades = lista.unidades;
        ementas = lista.ementas;
        tiposconteudo = lista.tiposconteudo;

        if (entidade === 'elemento') {
            const listaCompetencias = await operationApi<{ competencias: Competencia[] }>(
                config.apiUrl, config.sesskey, 'competencia_listar',
            );
            if (!listaCompetencias.ok) {
                carregando = false;
                erro = listaCompetencias.error;
                return;
            }
            competencias = listaCompetencias.competencias;
        }
        carregando = false;

        if (registro && registro.entidade === entidade) {
            nome = registro.name;
            codigo = registro.code;
            descricao = registro.description;
            if (registro.entidade === 'unidade') {
                tipoid = registro.tipoid;
            }
            if (registro.entidade === 'ementa') {
                unidadecurricularids = [...registro.unidadecurricularids];
            }
            if (registro.entidade === 'elemento') {
                ementaids = [...registro.ementaids];
                competenciaids = [...registro.competenciaids];
                tipoconteudoids = [...registro.tipoconteudoids];
                teoria = registro.teoria;
                pratica = registro.pratica;
            }
            return;
        }
        await atualizarCodigo();
    });

    /** Evita que uma resposta atrasada sobrescreva o código do registro em edição. */
    let geracaoCodigo = 0;

    /** Código automático da etapa ativa (TUCR/UCLR/EMTA/TCAP/ELCR + 4 números). */
    async function atualizarCodigo(): Promise<void> {
        const minha = ++geracaoCodigo;
        const r = await operationApi<{ codigo: string }>(
            config.apiUrl, config.sesskey, 'unidade_proximo_codigo', { campo: entidade },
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
        if (!semNome && !nome.trim()) {
            erro = 'Preencha o nome.';
            return;
        }
        if (!codigo.trim()) {
            erro = 'Preencha o título.';
            return;
        }
        if (ehUnidade && !tipoid) {
            erro = 'Selecione o tipo da unidade didática.';
            return;
        }
        if (ehEmenta && unidadecurricularids.length === 0) {
            erro = 'Selecione ao menos uma unidade didática.';
            return;
        }
        if (ehElemento && ementaids.length === 0) {
            erro = 'Selecione ao menos uma ementa.';
            return;
        }
        if (ehElemento && tipoconteudoids.length === 0) {
            erro = 'Selecione ao menos um tipo de conteúdo de aprendizagem.';
            return;
        }
        if (ehElemento && !teoria && !pratica) {
            erro = 'Marque Te (teoria) e/ou Pr (prática) do conteúdo de aprendizagem.';
            return;
        }
        confirmar = true;
    }

    /** Grava a etapa depois do aceite; a API escolhe o nível do currículo. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const eraEdicao = editando;
        const dados: Record<string, unknown> = {
            // Nos tipos sem Nome o servidor grava o código como rótulo.
            name: semNome ? '' : nome.trim(),
            code: codigo.trim(),
            description: descricao,
        };
        if (ehUnidade) {
            dados.tipoid = tipoid;
        }
        if (ehEmenta) {
            dados.unidadecurricularids = unidadecurricularids;
        }
        if (ehElemento) {
            dados.ementaids = ementaids;
            dados.competenciaids = competenciaids;
            dados.tipoconteudoids = tipoconteudoids;
            dados.teoria = teoria;
            dados.pratica = pratica;
        }
        if (registro?.entidade === entidade) {
            dados.id = registro.id;
        }

        const r = await operationApi(config.apiUrl, config.sesskey, 'unidade_salvar', { ...dados, entidade });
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
            unidadecurricularids = [];
            ementaids = [];
            competenciaids = [];
            tipoconteudoids = [];
            teoria = false;
            pratica = false;
            await atualizarCodigo();
        }
    }

    /** Cancela a edição: limpa a etapa e volta ao cadastro novo. */
    function cancelar(): void {
        nome = '';
        codigo = '';
        descricao = '';
        tipoid = 0;
        unidadecurricularids = [];
        ementaids = [];
        competenciaids = [];
        tipoconteudoids = [];
        teoria = false;
        pratica = false;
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
            {#if ehUnidade}
                Nenhum tipo de unidade didática cadastrado. Cadastre um tipo na etapa
                <strong>Tipo de unidade didática</strong> para poder criar uma unidade.
            {:else if ehEmenta}
                Nenhuma unidade didática cadastrada. Cadastre uma unidade na etapa
                <strong>Unidade didática</strong> para poder criar uma ementa.
            {:else}
                Cadastre ao menos uma ementa e um tipo de conteúdo de aprendizagem
                para poder criar um conteúdo de aprendizagem.
            {/if}
        </p>
    {:else}
        <form class="gs-campos" onsubmit={pedirConfirmacao}>
            {#if ehUnidade}
                <label class="sys-label" for="ucr-tipo">Tipo de unidade didática</label>
                <select id="ucr-tipo" class="sys-select" required bind:value={tipoid}>
                    <option value={0}>Selecione o tipo…</option>
                    {#each tipos as tipo (tipo.id)}
                        <option value={tipo.id}>{tipo.code || tipo.name}</option>
                    {/each}
                </select>
            {/if}

            {#if ehEmenta}
                <MultiSelect rotulo="Unidades didáticas" opcoes={opcoesUnidades}
                    bind:selecionados={unidadecurricularids} textoVazio="Nenhuma unidade didática cadastrada." />
            {/if}

            {#if ehElemento}
                <MultiSelect rotulo="Ementas" opcoes={opcoesEmentas}
                    bind:selecionados={ementaids} textoVazio="Nenhuma ementa cadastrada." />
            {/if}

            {#if !semNome}
                <label class="sys-label" for="ucr-nome">Nome</label>
                <input id="ucr-nome" class="sys-input" type="text" required maxlength="255" bind:value={nome} />
            {/if}

            <label class="sys-label" for="ucr-descricao">Descrição</label>
            <textarea id="ucr-descricao" class="sys-textarea" rows="4" bind:value={descricao}></textarea>

            {#if ehElemento}
                <MultiSelect rotulo="Competências" opcoes={opcoesCompetencias}
                    bind:selecionados={competenciaids} textoVazio="Nenhuma competência cadastrada." />
                <MultiSelect rotulo="Tipos de conteúdo de aprendizagem" opcoes={opcoesTiposConteudo}
                    bind:selecionados={tipoconteudoids} textoVazio="Nenhum tipo de conteúdo cadastrado." />

                <fieldset class="gs-te-pr">
                    <legend class="sys-label">Natureza do conteúdo</legend>
                    <label class="gs-te-pr-opcao">
                        <input type="checkbox" class="sys-checkbox" bind:checked={teoria} />
                        Te (teoria)
                    </label>
                    <label class="gs-te-pr-opcao">
                        <input type="checkbox" class="sys-checkbox" bind:checked={pratica} />
                        Pr (prática)
                    </label>
                </fieldset>
                <p class="sys-muted">Marque Te e/ou Pr: ao menos uma natureza é obrigatória.</p>
            {/if}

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

<style>
    /* Te/Pr: duas caixas lado a lado, no mesmo padrão dos demais campos. */
    .gs-te-pr {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem 1.25rem;
        margin: 0;
        padding: 0;
        border: 0;
    }
    .gs-te-pr .sys-label {
        flex-basis: 100%;
        margin: 0;
    }
    .gs-te-pr-opcao {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        cursor: pointer;
    }
</style>

<DialogoConfirmacao
    aberto={confirmar}
    titulo={editando ? 'Salvar alterações' : `Salvar ${ROTULO[entidade].toLowerCase()}`}
    mensagem={editando
        ? `Confirmar as alterações em "${rotuloRegistro}"? A gravação será registrada no histórico de auditoria.`
        : `Confirmar o cadastro de ${ROTULO[entidade].toLowerCase()} "${rotuloRegistro}"? A gravação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
>
    {#snippet detalhe()}
        <CodigoConfirmacao id="ucr-codigo-confirmacao" bind:valor={codigo}
            ajuda={`Gerado automaticamente como ${PREFIXO[entidade]} + 4 números.`} />
    {/snippet}
</DialogoConfirmacao>

