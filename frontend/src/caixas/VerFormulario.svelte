<script lang="ts">
    /**
     * Formulário da Caixa num diálogo só — o **Ver formulário** (§11).
     *
     * Reúne o que antes eram dois botões e dois modais:
     * - os **campos do acompanhante do fluxo** (formulário "Fora do fluxo"), que só
     *   aparecem para quem preenche (`podePreencher`);
     * - a **check-list** do formulário, em tabela, com a marcação de cada participante;
     * - a **troca de informações** com o analista (`lib/InformacoesInforme.svelte`).
     *
     * No código do plugin o formulário ainda se chama *informe* (§11): ficam com o
     * nome antigo só o que é compartilhado com outras telas ou com o servidor — as
     * ações da API (`informe_*`), o uso `informe` das legendas, os tipos e os
     * componentes de `lib/` (`ChecklistInforme`, `InformacoesInforme`).
     *
     * Modal central no padrão único das caixas de diálogo (§6): cabeçalho na faixa
     * escura, corpo e rodapé. Esc e Fechar saem; a Caixa devolve o foco ao botão
     * que abriu (§17).
     */
    import { onMount, tick } from 'svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import ChecklistInforme from '../lib/ChecklistInforme.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import InformacoesInforme from '../lib/InformacoesInforme.svelte';
    import SeletorAnexo from '../gestao/SeletorAnexo.svelte';
    import SeletorCurricular, { valorCurricular } from '../lib/SeletorCurricular.svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { CampoInforme, ItemChecklistInforme, RegistroLegenda, TipoCampoInforme } from '../lib/types';
    import { SEM_DATA, dataHora } from '../lib/datas';
    import SeloNovo from '../lib/SeloNovo.svelte';
    import { ehNovo, type VistoAnterior } from '../lib/novidades';
    import IconeInforme from '../lib/IconeInforme.svelte';
    import { ClipboardCheckOutline, CloseOutline, FileLinesOutline, RefreshOutline } from 'flowbite-svelte-icons';

    /** Dados do registro para o topo do modal, de `caixa_historico` (§11). */
    type DadosRegistro = {
        enquete: {
            criadopor?: string;
            timecreated?: number;
            informemodalidadetextonome?: string;
            semfluxo?: boolean;
            acompanhante?: string;
        };
        etapaatual?: { ordem: number; tipo: string; usuario?: string } | null;
        arquivo?: { nome: string; url: string } | null;
        informecampos?: CampoInforme[];
        /** O que o usuário já tinha visto antes desta abertura (selo "Nova", §11). */
        vistoanterior?: VistoAnterior;
    };

    type Campo = {
        ordem: number;
        coluna?: string;
        nome: string;
        tipo: TipoCampoInforme;
        /** Categoria herdada pelo campo de legenda (0 = todas as categorias de formulário). */
        categoriaid?: number;
        valor: string;
        curricular?: { unidadeids: number[]; ementaids: number[]; conteudoids: number[] };
        arquivo?: { nome: string; tamanho: number; url: string } | null;
    };

    let {
        config,
        formularioid,
        nome,
        titulo = 'Ver formulário',
        podePreencher = false,
        aoFechar,
        aoReenviar,
        aoAtualizar,
        aoCamposSalvos,
        aoErro,
    }: {
        config: ConfigApp;
        formularioid: number;
        /** Título do formulário, mostrado no cabeçalho do diálogo. */
        nome: string;
        /** Título do diálogo: o mesmo rótulo do botão que o abriu (Verificar fora do fluxo). */
        titulo?: string;
        /** Mostra os campos que o acompanhante do fluxo preenche. */
        podePreencher?: boolean;
        aoFechar: () => void | Promise<void>;
        /** Chamado depois do reenvio das informações, para a Caixa recarregar. */
        aoReenviar: () => void | Promise<void>;
        /** Chamado depois de cada marcação de check-list gravada. */
        aoAtualizar?: () => void | Promise<void>;
        /** Chamado depois de gravar os campos do acompanhante. */
        aoCamposSalvos?: () => void | Promise<void>;
        aoErro?: (mensagem: string) => void;
    } = $props();

    let dialogo: HTMLDialogElement | undefined = $state();

    // Campos do acompanhante do fluxo (§11): só carregam quando ele preenche.
    let campos = $state<Campo[]>([]);
    // Opções do campo do tipo `legenda`: as legendas marcadas para o serviço Formulário (§16).
    let legendas = $state<RegistroLegenda[]>([]);
    // Rascunho de cada campo de upload (chave campo-N → draftitemid).
    let drafts = $state<Record<string, number>>({});
    let remover = $state<string[]>([]);
    let carregandoCampos = $state(false);
    let salvandoCampos = $state(false);
    let erroCampos = $state('');
    let confirmarCampos = $state(false);

    // Check-list do snapshot: o formulário pode ter sido encaminhado sem itens.
    let itens = $state<ItemChecklistInforme[]>([]);
    let podemarcar = $state(false);
    // Pareceres das análises, mostrados logo após a check-list (vêm com ela).
    let pareceres = $state<{ usuario: string; parecer: string; timemodified: number }[]>([]);
    let carregandoChecklist = $state(true);
    let erroChecklist = $state('');

    // Topo do modal no padrão da Análise: remetente, modalidade, etapa e campos.
    let dados = $state<DadosRegistro | null>(null);
    let erroDados = $state('');
    // Campos do formulário no fim do modal, por quem preenche: os de quem
    // encaminhou (somente leitura) e, abaixo, os do acompanhante (editáveis para
    // ele, somente leitura para os demais). As informações acrescentadas por
    // reenvio entram em `informecampos` sem `preenchidopor` e ficam de fora: elas
    // já aparecem no bloco Informações.
    let camposEncaminhador = $derived((dados?.informecampos ?? [])
        .filter((campo) => (campo.responsavel ?? 'encaminhador') === 'encaminhador' && !!campo.preenchidopor));
    let camposAcompanhanteLeitura = $derived((dados?.informecampos ?? [])
        .filter((campo) => campo.responsavel === 'acompanhante'));

    /**
     * Grade das colunas da modalidade, como no modal de Novo formulário: uma
     * coluna = um card, com os campos de quem encaminhou (somente leitura) e, em
     * seguida, os do acompanhante (editáveis para ele, somente leitura para os
     * demais). A ordem das colunas é a do snapshot.
     */
    let gradeCampos = $derived.by(() => {
        const acpLeitura = podePreencher ? [] : camposAcompanhanteLeitura;
        const acpEdicao = podePreencher ? campos : [];
        const chaves: string[] = [];
        for (const coluna of [
            ...camposEncaminhador.map((campo) => campo.coluna ?? ''),
            ...acpLeitura.map((campo) => campo.coluna ?? ''),
            ...acpEdicao.map((campo) => campo.coluna ?? ''),
        ]) {
            if (!chaves.includes(coluna)) chaves.push(coluna);
        }
        return chaves.map((coluna, indice) => {
            const encaminhador = camposEncaminhador.filter((campo) => (campo.coluna ?? '') === coluna);
            const leitura = acpLeitura.filter((campo) => (campo.coluna ?? '') === coluna);
            const edicao = acpEdicao.filter((campo) => (campo.coluna ?? '') === coluna);
            return {
                coluna,
                titulo: coluna || (chaves.length > 1 ? `Coluna ${indice + 1}` : 'Campos do formulário'),
                encaminhador,
                leitura,
                edicao,
                // A coluna só do acompanhante ganha o ícone de retorno, como no Novo.
                doAcompanhante: encaminhador.length === 0 && (leitura.length + edicao.length) > 0,
            };
        });
    });

    async function carregarDados(): Promise<void> {
        const r = await operationApi<DadosRegistro>(config.apiUrl, config.sesskey,
            'caixa_historico', { enqueteid: formularioid });
        if (!r.ok) {
            erroDados = r.error;
            return;
        }
        dados = r;
    }

    function rotuloEtapa(etapa: DadosRegistro['etapaatual']): string {
        if (!etapa) {
            return 'Fluxo encerrado';
        }
        const tipo = etapa.tipo === 'arquivamento' ? 'Arquivamento' : 'Análise';
        return `${etapa.ordem}. ${tipo}${etapa.usuario ? ` — ${etapa.usuario}` : ''}`;
    }

    /** Legendas da categoria herdada pelo campo (0 = todas as de formulário). */
    function legendasDoCampo(campo: Campo): RegistroLegenda[] {
        const categoriaid = Number(campo.categoriaid ?? 0);
        return categoriaid > 0
            ? legendas.filter((legenda) => Number(legenda.categoriaid ?? 0) === categoriaid)
            : legendas.filter((legenda) => !legenda.categoriarestrita);
    }

    async function carregarCampos(): Promise<void> {
        carregandoCampos = true;
        const [r, l] = await Promise.all([
            operationApi<{ campos: Campo[] }>(config.apiUrl, config.sesskey,
                'informe_campos_acompanhante', { id: formularioid }),
            operationApi<{ registros: RegistroLegenda[] }>(config.apiUrl, config.sesskey,
                'legenda_listar', { uso: 'informe' }),
        ]);
        carregandoCampos = false;
        if (l.ok) {
            legendas = l.registros;
        }
        if (!r.ok) {
            erroCampos = r.error;
            return;
        }
        // O campo curricular abre pelos ids do snapshot (o `valor` gravado é o texto legível).
        campos = r.campos.map((campo) => (campo.tipo === 'curricular' && campo.curricular
            ? { ...campo, valor: valorCurricular(campo.curricular.unidadeids, campo.curricular.ementaids, campo.curricular.conteudoids) }
            : campo));
        // `bind:draftitemid` não aceita `undefined` em prop com valor padrão.
        const mapa: Record<string, number> = {};
        for (const campo of campos) {
            if (campo.tipo === 'arquivo') {
                mapa[`campo-${campo.ordem}`] = 0;
            }
        }
        drafts = mapa;
        remover = [];
    }

    async function carregarChecklist(): Promise<void> {
        carregandoChecklist = true;
        const r = await operationApi<{ checklist: ItemChecklistInforme[]; podemarcar: boolean;
            pareceres?: { usuario: string; parecer: string; timemodified: number }[] }>(
            config.apiUrl, config.sesskey, 'checklist_obter', { id: formularioid });
        carregandoChecklist = false;
        if (!r.ok) {
            erroChecklist = r.error;
            return;
        }
        itens = r.checklist;
        podemarcar = r.podemarcar === true;
        pareceres = r.pareceres ?? [];
    }

    function arquivoAtual(campo: Campo): { nome: string; url: string } | null {
        return campo.arquivo ?? null;
    }

    function alternarRemocao(campo: Campo): void {
        const chave = `campo-${campo.ordem}`;
        remover = remover.includes(chave) ? remover.filter((item) => item !== chave) : [...remover, chave];
    }

    async function fechar(): Promise<void> {
        if (dialogo?.open) {
            dialogo.close();
        }
        await tick();
        await aoFechar();
    }

    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erroCampos = '';
        confirmarCampos = true;
    }

    async function salvarCampos(): Promise<void> {
        confirmarCampos = false;
        salvandoCampos = true;
        erroCampos = '';
        const r = await operationApi(config.apiUrl, config.sesskey,
            'informe_campos_acompanhante_salvar', {
                id: formularioid,
                campos: campos.map((campo) => ({
                    ordem: campo.ordem,
                    nome: campo.nome,
                    valor: campo.valor,
                })),
                arquivoscampos: Object.fromEntries(campos
                    .filter((campo) => campo.tipo === 'arquivo' && (drafts[`campo-${campo.ordem}`] ?? 0) > 0)
                    .map((campo) => [`campo-${campo.ordem}`, drafts[`campo-${campo.ordem}`]])),
                removerarquivoscampos: remover,
            });
        salvandoCampos = false;
        if (!r.ok) {
            erroCampos = r.error;
            return;
        }
        await aoCamposSalvos?.();
    }

    onMount(async () => {
        // O modal abre logo (top layer, à frente de tudo) e carrega por dentro, com
        // os "Carregando…" de cada bloco. Abrir só depois das leituras deixava o
        // <dialog> visível fora da top layer enquanto carregava (ver o CSS abaixo).
        await tick();
        dialogo?.showModal();
        await Promise.all([carregarDados(), podePreencher ? carregarCampos() : Promise.resolve(), carregarChecklist()]);
    });
</script>

{#snippet campoLeitura(campo: CampoInforme, prefixo: string)}
    <div class="gs-vf-campo">
        <label class="sys-label" for={`gs-vf-${prefixo}-${campo.ordem}`}>
            {campo.nome}{#if campo.preenchidopor}<span class="sys-muted"> · preenchido por {campo.preenchidopor}</span>{/if}{#if ehNovo(campo, dados?.vistoanterior)} <SeloNovo />{/if}
        </label>
        {#if campo.tipo === 'arquivo'}
            <p id={`gs-vf-${prefixo}-${campo.ordem}`} class="gs-vf-arquivo">
                {#if campo.arquivo}
                    <a class="sys-botao sys-botao-contorno sys-botao-sm" href={campo.arquivo.url}>Abrir {campo.arquivo.nome}</a>
                {:else}
                    <span class="sys-muted">Nenhum arquivo enviado.</span>
                {/if}
            </p>
        {:else if campo.tipo === 'texto' || campo.tipo === 'curricular'}
            <textarea id={`gs-vf-${prefixo}-${campo.ordem}`} class="sys-area-texto" rows="3" readonly
                value={campo.valor || ''} placeholder={SEM_DATA}></textarea>
        {:else}
            <input id={`gs-vf-${prefixo}-${campo.ordem}`} class="sys-campo"
                type={campo.tipo === 'data' ? 'date' : 'text'} readonly
                value={campo.valor || ''} placeholder={SEM_DATA} />
        {/if}
    </div>
{/snippet}

{#snippet campoEdicao(campo: Campo)}
    <div class="gs-vf-campo">
    {#if campo.tipo === 'arquivo'}
        <SeletorAnexo {config} rotulo={campo.nome}
            dica="PDF, DOC, DOCX, ODT, JPG ou PNG, até 10 MB."
            bind:draftitemid={drafts[`campo-${campo.ordem}`]}
            aoErro={(mensagem) => (erroCampos = mensagem)} aoEscolher={() => (erroCampos = '')} />
        {#if arquivoAtual(campo)}
            {@const atual = arquivoAtual(campo)!}
            <p class="gs-arquivo-ok">
                <span class="sys-etiqueta sys-etiqueta-sucesso">Anexado</span>
                <a href={atual.url}>{atual.nome}</a>
                <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm"
                    onclick={() => alternarRemocao(campo)}>
                    {remover.includes(`campo-${campo.ordem}`) ? 'Manter arquivo' : 'Remover'}
                </button>
            </p>
        {/if}
    {:else if campo.tipo === 'curricular'}
        <SeletorCurricular {config} rotulo={campo.nome} bind:valor={campo.valor} />
    {:else}
        <label class="sys-label" for={`gs-vf-campo-${campo.ordem}`}>{campo.nome}</label>
        {#if campo.tipo === 'texto'}
            <textarea id={`gs-vf-campo-${campo.ordem}`} class="sys-area-texto" rows="4"
                bind:value={campo.valor}></textarea>
        {:else if campo.tipo === 'numero'}
            <input id={`gs-vf-campo-${campo.ordem}`} class="sys-campo" type="number" step="any"
                bind:value={campo.valor} />
        {:else if campo.tipo === 'data'}
            <input id={`gs-vf-campo-${campo.ordem}`} class="sys-campo" type="date"
                bind:value={campo.valor} />
        {:else if campo.tipo === 'legenda'}
            {#if legendasDoCampo(campo).length === 0}
                <p class="sys-muted">Nenhuma legenda nesta modalidade de legenda.</p>
            {:else}
                <select id={`gs-vf-campo-${campo.ordem}`} class="sys-selecao" bind:value={campo.valor}>
                    <option value="" disabled>Selecione a legenda…</option>
                    {#if campo.valor && !legendasDoCampo(campo).some((legenda) => legenda.title === campo.valor)}
                        <option value={campo.valor}>{campo.valor}</option>
                    {/if}
                    {#each legendasDoCampo(campo) as legenda (legenda.id)}
                        <option value={legenda.title}>{legenda.title}{legenda.sigla ? ` — ${legenda.sigla}` : ''}</option>
                    {/each}
                </select>
            {/if}
        {:else}
            <input id={`gs-vf-campo-${campo.ordem}`} class="sys-campo" type="text" maxlength="255"
                bind:value={campo.valor} />
        {/if}
    {/if}
    </div>
{/snippet}

{#snippet gradeColunas()}
    <div class="gs-fm-colunas">
        {#each gradeCampos as grupo, indice (grupo.coluna)}
            <section class="gs-fm-coluna" aria-labelledby={`gs-vf-coluna-${indice}`}>
                <h4 class="gs-fm-coluna-cabecalho" id={`gs-vf-coluna-${indice}`}>
                    <span class="gs-fm-coluna-icone" aria-hidden="true">
                        {#if grupo.doAcompanhante}<RefreshOutline />{:else}<FileLinesOutline />{/if}
                    </span>
                    {grupo.titulo}
                </h4>
                <div class="gs-fm-coluna-corpo">
                    {#each grupo.encaminhador as campo (campo.ordem)}
                        {@render campoLeitura(campo, 'enc')}
                    {/each}
                    {#each grupo.leitura as campo (campo.ordem)}
                        <p class="sys-muted">Preenchido pelo usuário que acompanha o fluxo.</p>
                        {@render campoLeitura(campo, 'acp')}
                    {/each}
                    {#each grupo.edicao as campo (campo.ordem)}
                        {@render campoEdicao(campo)}
                    {/each}
                </div>
            </section>
        {/each}
    </div>
{/snippet}

<dialog bind:this={dialogo} class="sys-caixa-dialogo gs-ver-formulario" aria-labelledby="gs-ver-formulario-titulo"
    tabindex="-1"
    oncancel={(evento) => {
        evento.preventDefault();
        void fechar();
    }}>
    <div class="sys-painel-cabecalho">
        <div class="sys-faixa-escura">
            <!-- Cabeçalho do modal de Novo formulário: ícone e o Título do registro. -->
            <h2 id="gs-ver-formulario-titulo" class="gs-fm-titulo">
                <span class="gs-fm-icone" aria-hidden="true"><IconeInforme /></span>
                {nome}
            </h2>
            <p class="sys-muted gs-vf-subtitulo">{titulo} · Formulário</p>
        </div>
        <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm gs-fm-fechar"
            onclick={fechar}>Fechar <CloseOutline /></button>
    </div>
    <div class="sys-cartao-corpo sys-dialogo-corpo gs-relatorio gs-vf-corpo">
        <!-- Ordem do modal: 1) check-list, 2) pareceres, 3) a troca de informações
             (Reenvios do formulário), 4) informações do formulário e 5) os campos,
             uma coluna da modalidade por card (os de quem encaminhou em leitura e os
             do acompanhante editáveis para ele). Seções numeradas como no Novo. -->
        <section class="gs-fm-secao" aria-labelledby="gs-vf-checklist">
            <h3 id="gs-vf-checklist" class="gs-fm-secao-titulo">
                <span class="gs-fm-numero" aria-hidden="true">1</span> Check-list
            </h3>
            <div class="gs-fm-checklist">
                <span class="gs-fm-checklist-icone" aria-hidden="true"><ClipboardCheckOutline /></span>
                <div class="gs-fm-checklist-texto">
                    {#if carregandoChecklist}
                        <p class="sys-muted" role="status" aria-busy="true">Carregando a check-list…</p>
                    {:else if erroChecklist}
                        <Alerta tom="erro" papel="alert">{erroChecklist}</Alerta>
                    {:else if itens.length === 0}
                        <p class="sys-muted">Este formulário foi encaminhado sem check-list.</p>
                    {:else}
                        {#if !podemarcar}
                            <Alerta tom="info" papel="status">
                                A check-list deste formulário está só para consulta.
                            </Alerta>
                        {/if}
                        <ChecklistInforme {config} enqueteid={formularioid} {itens} podeMarcar={podemarcar} tabela
                            vistoAnterior={dados?.vistoanterior}
                            mostrarPapel={false}
                            aoErro={(mensagem) => (erroChecklist = mensagem)}
                            aoAtualizar={async (novos) => {
                                erroChecklist = '';
                                itens = novos;
                                await aoAtualizar?.();
                            }} />
                    {/if}
                </div>
            </div>
        </section>

        <section class="gs-fm-secao" aria-labelledby="gs-vf-pareceres">
            <h3 id="gs-vf-pareceres" class="gs-fm-secao-titulo">
                <span class="gs-fm-numero" aria-hidden="true">2</span> Pareceres
            </h3>
            {#if carregandoChecklist}
                <p class="sys-muted" role="status" aria-busy="true">Carregando os pareceres…</p>
            {:else if pareceres.length === 0}
                <p class="sys-muted">Nenhum parecer registrado.</p>
            {:else}
                {#each pareceres as parecer, indice (indice)}
                    <article class="gs-vf-parecer">
                        <p class="sys-muted">{parecer.usuario} · {dataHora(parecer.timemodified)}</p>
                        <p>{parecer.parecer}</p>
                    </article>
                {/each}
            {/if}
        </section>

        <!-- Reenvios do formulário (troca de informações). Só monta com os dados do
             registro: a leitura das informações marca o que foi visto, e o selo
             "Nova" precisa da marca anterior (`caixa_historico`). -->
        <section class="gs-fm-secao" aria-labelledby="gs-vf-reenvios">
            <h3 id="gs-vf-reenvios" class="gs-fm-secao-titulo">
                <span class="gs-fm-numero" aria-hidden="true">3</span> Reenvios do formulário
            </h3>
            {#if dados}
                <InformacoesInforme {config} informeid={formularioid} aoReenviar={aoReenviar} aoErro={aoErro ?? null}
                    vistoAnterior={dados.vistoanterior} mostrarTitulo={false} mostrarCabecalho={false} />
            {:else}
                <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
            {/if}
        </section>

        <section class="gs-fm-secao" aria-labelledby="gs-vf-dados">
            <h3 id="gs-vf-dados" class="gs-fm-secao-titulo">
                <span class="gs-fm-numero" aria-hidden="true">4</span> Informações do formulário
            </h3>
            {#if erroDados}
                <Alerta tom="erro" papel="alert">{erroDados}</Alerta>
            {:else if !dados}
                <p class="sys-muted" role="status" aria-busy="true">Carregando o formulário…</p>
            {:else}
                <dl class="gs-relatorio-respostas">
                    <dt>Encaminhado por</dt>
                    <dd>
                        {dados.enquete.criadopor || SEM_DATA}
                        <span class="sys-muted"> · {dados.enquete.timecreated ? dataHora(dados.enquete.timecreated) : SEM_DATA}</span>
                    </dd>
                    <dt>Modalidade de formulário</dt>
                    <dd>{dados.enquete.informemodalidadetextonome || SEM_DATA}</dd>
                    {#if dados.enquete.semfluxo}
                        <dt>Acompanhado por</dt>
                        <dd>{dados.enquete.acompanhante || SEM_DATA}</dd>
                    {/if}
                    <dt>Etapa atual</dt>
                    <dd>{rotuloEtapa(dados.etapaatual)}</dd>
                    {#if dados.arquivo}
                        <dt>Anexo</dt>
                        <dd><a class="sys-botao sys-botao-contorno sys-botao-sm" href={dados.arquivo.url}>Abrir anexo</a></dd>
                    {/if}
                </dl>
            {/if}
        </section>

        {#if gradeCampos.length > 0 || (podePreencher && carregandoCampos)}
            <section class="gs-fm-secao" aria-labelledby="gs-vf-campos">
                <h3 id="gs-vf-campos" class="gs-fm-secao-titulo">
                    <span class="gs-fm-numero" aria-hidden="true">5</span> Campos do formulário
                </h3>
                {#if podePreencher && carregandoCampos}
                    <p class="sys-muted" role="status" aria-busy="true">Carregando os campos…</p>
                {/if}
                {#if erroCampos}
                    <Alerta tom="erro" papel="alert">{erroCampos}</Alerta>
                {/if}
                {#if podePreencher}
                    <!-- O Salvar do rodapé é o submit deste form (atributo `form`). -->
                    <form id="gs-vf-form" onsubmit={pedirConfirmacao}>
                        {@render gradeColunas()}
                    </form>
                {:else}
                    {@render gradeColunas()}
                {/if}
            </section>
        {/if}

        {#if podePreencher}
            <div class="sys-dialogo-rodape gs-fm-rodape">
                <button type="submit" form="gs-vf-form" class="sys-botao sys-botao-primario"
                    disabled={salvandoCampos || carregandoCampos} aria-busy={salvandoCampos}>
                    Salvar campos
                </button>
            </div>
            <DialogoConfirmacao
                aberto={confirmarCampos}
                titulo="Salvar campos do formulário"
                mensagem={`Gravar os campos de responsabilidade do usuário fora do fluxo no formulário "${nome}"? A ação será registrada no histórico de auditoria.`}
                textoConfirmar="Salvar"
                aoConfirmar={salvarCampos}
                aoCancelar={() => (confirmarCampos = false)}
            />
        {/if}
    </div>
</dialog>

<style>
    /* Mesmo desenho do modal de análise (gs-modal-analise + gs-modal-analise-cheia):
       altura da tela, cabeçalho fixo e só o corpo rolando; a largura é 10% maior
       que a da análise (836px em vez de 760px), porque o Verificar leva a
       check-list em tabela e os campos dos dois lados. */
    /* `display: flex` só com o diálogo aberto: sem o `[open]` a regra do componente
       vencia o `.sys-caixa-dialogo:not([open]) { display: none }` do tema e o
       <dialog> fechado aparecia na página, fora da top layer — atrás do
       cabeçalho e dos drawers, até o showModal(). */
    .gs-ver-formulario {
        width: min(836px, calc(100vw - 2rem));
        height: calc(100vh - 3rem);
        overflow: hidden;
    }
    .gs-ver-formulario[open] {
        display: flex;
        flex-direction: column;
    }
    .gs-ver-formulario > .sys-cartao-corpo {
        box-sizing: border-box;
        width: 100%;
        flex: 1 1 auto;
        min-height: 0;
        overflow-y: auto;
    }
    .gs-vf-subtitulo {
        margin: 0.15rem 0 0;
    }
    /* Seções numeradas (.gs-fm-secao, do tema) com o mesmo respiro do Novo. */
    .gs-vf-corpo {
        gap: 1.25rem;
    }
    .gs-vf-parecer {
        display: grid;
        gap: 0.15rem;
        padding: 0.5rem 0.75rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
    }
    .gs-vf-parecer p {
        margin: 0;
        white-space: pre-wrap;
    }
    .gs-vf-campo {
        display: grid;
        gap: 0.35rem;
    }
    .gs-vf-arquivo {
        margin: 0;
    }
    /* Campos somente leitura: o fundo sutil mostra que não são editáveis. */
    .gs-vf-campo :is(input, textarea)[readonly] {
        background: var(--sys-fundo-subtil);
        cursor: default;
    }
</style>
