<script lang="ts" module>
    import SeloNovo from '../SeloNovo.svelte';
    import { ehNovo, type VistoAnterior } from '../novidades';
    import type { Situacao } from '../fluxo';
    import type { ConteudoRotina, ItemChecklistInforme, Reprogramacao } from '../types';

    type ItemResultado = { ordem: number; tipo: string; enunciado: string; resposta: string };
    type RespostaResultado = { id: number; anonima: boolean; usuario: string; timecreated: number; itens: ItemResultado[] };
    type Parecer = { usuario: string; parecer: string; timemodified: number };

    /**
     * Conteúdo comum de `analise_resultado` e `arquivo_resultado`: o que o modal
     * mostra do registro, em todas as modalidades.
     */
    export type ResultadoModalFluxo = {
        enquete: {
            id: number;
            name: string;
            title: string;
            modalidade?: 'enquete' | 'informe' | 'publicacao' | 'lista_presenca' | 'diario' | 'rotina';
            description?: string;
            anonima: boolean;
            situacao: Situacao;
            arquivadaem?: number;
            arquivadapor?: string;
            timecreated: number;
            criadopor: string;
        };
        anonima?: boolean;
        arquivo?: { nome: string; tamanho: number; url: string } | null;
        /** Informe: check-list do snapshot e a marcação do responsável pela etapa. */
        checklist?: ItemChecklistInforme[];
        podechecklist?: boolean;
        /** Informe: áreas de texto da modalidade com o valor preenchido. */
        informecampos?: {
            ordem: number;
            coluna?: string;
            nome: string;
            tipo?: string;
            valor: string;
            /** Sigla da legenda escolhida no campo do tipo `legenda`. */
            sigla?: string;
            /** Quem preencheu o campo (acompanhante ou quem encaminhou). */
            preenchidopor?: string;
            /** Quem preenche, pelo snapshot da modalidade. */
            responsavel?: 'encaminhador' | 'acompanhante';
            arquivo?: { nome: string; tamanho: number; url: string } | null;
            /** Selo "Nova": quando o campo mudou e, na informação acrescentada, o id dela. */
            alteradoem?: number;
            reenvioid?: number;
        }[];
        /** Formulário: o que o usuário já tinha visto antes de abrir (selo "Nova", §11). */
        vistoanterior?: VistoAnterior;
        /** Aviso: texto renderizado e slots preenchidos (não há respostas). */
        texto?: string;
        campos?: { indice: number; rotulo: string; tipo: string; valor: string }[];
        respostas?: RespostaResultado[];
        /** Lista de presença: eventos e presenças (não há respostas). */
        lista?: {
            lista: {
                tempo_limite: number;
                projetonome: string;
                projetocode?: string;
                cursonome: string;
                observacoes: string;
                /** Diário de instrução: a mesma modalidade da lista, sem presença. */
                diario?: boolean;
                fatos?: { id: number; legendaid: number; name: string; sigla: string; title: string }[];
                /** Lista de presença: quem informa os motivos de ausência. */
                responsavelid?: number;
                responsavelnome?: string;
                /** Docente designado que assina a lista e quem a encaminhou primeiro. */
                docentenome?: string;
                docenteausente?: number;
                acessoirregular?: number;
                presencadeturma?: number;
                /** Reprogramação: presença registrada para outra unidade do currículo. */
                reprogramacao?: number;
                unidadereprogramadanome?: string;
                /** Usuário que encaminhou a lista primeiro (0 quando ainda não houve). */
                encaminhadorid?: number;
                encaminhadornome?: string;
                assinatura?: {
                    docenteid: number;
                    docentenome: string;
                    parecer: string;
                    data: number;
                };
                /** Diário: ementas, conteúdos curriculares e metodologias escolhidos. */
                ementas?: { id: number; nome: string; codigo?: string }[];
                conteudos?: { id: number; nome: string; codigo?: string }[];
                metodologias?: { id: number; nome: string; sigla?: string }[];
            } | null;
            eventos: { id: number; data: number; nome: string; starttime: string; endtime: string;
                reprogramacoes?: Reprogramacao[] }[];
            alunos: {
                id: number; userid: number; nome: string; email: string; presenca: 'P' | 'A'; motivo: string;
                /** Sigla da legenda de motivo de ausência. */
                motivosigla?: string;
                /** Diário: observação do docente e fatos observados do discente. */
                observacao?: string;
                fatolegendaids?: number[];
                fatos?: string[];
                /** Siglas dos fatos, na mesma ordem dos nomes. */
                fatosiglas?: string[];
            }[];
        };
        /** Diário de rotina: curso acadêmico e registros (somente leitura). */
        rotina?: ConteudoRotina | null;
        pareceres: Parecer[];
        /** Leitura do respondente da enquete: só as respostas dele, sem pareceres. */
        somenterespostas?: boolean;
    };

    /** Janela e situação da enquete, de `caixa_historico`. */
    export type HistoricoModalFluxo = {
        enquete: { datainicio: number; datafim: number; anonima: boolean; situacao: Situacao; respondida: boolean };
    };
</script>

<script lang="ts">
    /**
     * Corpo do modal de Análise e de Arquivo (§11/§17): o mesmo desenho em todas
     * as modalidades — dados do registro no topo e, abaixo, cada bloco (check-list,
     * eventos, presenças, registros, respostas e pareceres) separado por um divisor,
     * com o título em `sys-cartao-titulo`. Quem monta o modal passa as ações da
     * etapa (`acoes`, no fim dos pareceres) e, na Análise do formulário, o bloco de
     * troca de informações (`informacoes`).
     */
    import type { Snippet } from 'svelte';
    import type { ConfigApp } from '../mount';
    import ReprogramacaoEvento from '../ReprogramacaoEvento.svelte';
    import RegistrosRotina from '../RegistrosRotina.svelte';
    import ChecklistInforme from '../ChecklistInforme.svelte';
    import { ClipboardCheckOutline, FileLinesOutline, MessagesOutline, RefreshOutline } from 'flowbite-svelte-icons';
    import { rotuloSituacao } from '../fluxo';
    import { SEM_DATA, dataCurta as data, dataHora } from '../datas';

    let { config, resultado, historico = null, aoErro, aoChecklist = null, informacoes, acoes, conclusao }: {
        config: ConfigApp;
        resultado: ResultadoModalFluxo;
        historico?: HistoricoModalFluxo | null;
        aoErro: (mensagem: string) => void;
        /** Marcação da check-list (só a Análise marca; o Arquivo é leitura). */
        aoChecklist?: ((itens: ItemChecklistInforme[]) => void) | null;
        informacoes?: Snippet;
        acoes?: Snippet;
        /** Ação final do modal (o Concluir análise), depois de todas as informações. */
        conclusao?: Snippet;
    } = $props();

    // Ordem única dos modais de Análise e de Arquivo, em todas as modalidades:
    // 1) check-list (quando o registro tem), 2) pareceres com as ações da etapa e
    // 3) as demais informações — dados do registro e o conteúdo da modalidade.
    // A check-list existe no formulário, no aviso e na enquete que a herdou.
    let temChecklist = $derived(resultado.enquete.modalidade === 'informe'
        || resultado.enquete.modalidade === 'publicacao'
        || (resultado.checklist ?? []).length > 0);

    type CampoModal = NonNullable<ResultadoModalFluxo['informecampos']>[number];

    /**
     * Formulário no desenho do modal de Novo formulário: os campos em cards, uma
     * coluna da modalidade por card. As informações acrescentadas por reenvio
     * ficam no bloco Reenvios quando a tela o passa (Análise); sem ele (Arquivo),
     * entram num card próprio para não sumirem do modal.
     */
    let gradeFormulario = $derived.by(() => {
        const lista = resultado.informecampos ?? [];
        const grupos: { chave: string; titulo: string; campos: CampoModal[]; acompanhante: boolean; reenvio: boolean }[] = [];
        const daModalidade = lista.filter((campo) => !campo.reenvioid);
        const colunas = [...new Set(daModalidade.map((campo) => campo.coluna ?? ''))];
        colunas.forEach((coluna, indice) => {
            const campos = daModalidade.filter((campo) => (campo.coluna ?? '') === coluna);
            grupos.push({
                chave: `c:${coluna}`,
                titulo: coluna || (colunas.length > 1 ? `Coluna ${indice + 1}` : 'Campos do formulário'),
                campos,
                acompanhante: campos.length > 0 && campos.every((campo) => campo.responsavel === 'acompanhante'),
                reenvio: false,
            });
        });
        const reenvios = lista.filter((campo) => !!campo.reenvioid);
        if (reenvios.length > 0 && !informacoes) {
            grupos.push({ chave: 'reenvios', titulo: 'Informações acrescentadas', campos: reenvios, acompanhante: false, reenvio: true });
        }
        return grupos;
    });

    // Filtro da lista de presença: presentes, ausentes ou ambos (§17).
    let filtroPresencaLista = $state<'todos' | 'P' | 'A'>('todos');

    // Lista de presença (não o diário legado gravado com a mesma modalidade).
    const ehListaPura = (atual: ResultadoModalFluxo): boolean =>
        atual.enquete.modalidade === 'lista_presenca' && atual.lista?.lista?.diario !== true;
    // Diário de instrução, inclusive o legado gravado com a modalidade da lista.
    const ehDiario = (atual: ResultadoModalFluxo): boolean =>
        atual.enquete.modalidade === 'diario' || atual.lista?.lista?.diario === true;

    /**
     * Seções numeradas das modalidades que não são formulário (o formulário
     * numera as dele no próprio ramo): a ordem única do modal e o conteúdo de
     * cada modalidade, para o número acompanhar as seções que existem.
     */
    let secoes = $derived.by((): string[] => {
        const lista: string[] = [];
        if (temChecklist) lista.push('checklist');
        // O respondente lê só as próprias respostas: sem a seção de pareceres.
        if (!resultado.somenterespostas) lista.push('pareceres');
        lista.push('dados');
        const modalidade = resultado.enquete.modalidade;
        if (modalidade === 'rotina') {
            lista.push('registros');
        } else if (modalidade === 'lista_presenca' || modalidade === 'diario') {
            lista.push('eventos');
            lista.push(...(ehDiario(resultado)
                ? ['ementas', 'conteudos', 'metodologias', 'fatos', 'discentes']
                : ['presencas']));
        } else if (modalidade !== 'publicacao') {
            lista.push('resultados');
        }
        return lista;
    });
    const numeroSecao = (chave: string): number => secoes.indexOf(chave) + 1;
</script>

{#snippet dadosRegistro()}
    <!-- Código e tipo ficam só no cabeçalho; aqui vai o que é próprio de cada modalidade. -->
    <dl class="gs-relatorio-respostas">
        {#if resultado?.enquete.modalidade === 'informe'}
            <!-- Quem encaminhou o informe (§11): o analista vê o remetente no
                 próprio modal da análise, como na lista de presença. -->
            <dt>Encaminhado por</dt>
            <dd>
                {resultado.enquete.criadopor || SEM_DATA}
                <span class="sys-muted"> · {resultado.enquete.timecreated
                    ? dataHora(resultado.enquete.timecreated)
                    : SEM_DATA}</span>
            </dd>
            {#if resultado.arquivo}
                <dt>Anexo</dt>
                <dd><a class="sys-botao sys-botao-contorno sys-botao-sm" href={resultado.arquivo.url}>Abrir anexo</a></dd>
            {/if}
            {#each resultado.informecampos ?? [] as campo (campo.ordem)}
                <dt>{campo.coluna ? `${campo.coluna} · ${campo.nome}` : campo.nome}{#if campo.preenchidopor} <span class="sys-muted">· preenchido por {campo.preenchidopor}</span>{/if}{#if ehNovo(campo, resultado.vistoanterior)} <SeloNovo />{/if}</dt>
                <dd class="gs-campo-valor">
                    {#if campo.tipo === 'arquivo'}
                        {#if campo.arquivo}
                            <a class="sys-botao sys-botao-contorno sys-botao-sm" href={campo.arquivo.url}>
                                Abrir {campo.arquivo.nome}
                            </a>
                        {:else}
                            {SEM_DATA}
                        {/if}
                    {:else if campo.tipo === 'data' && campo.valor}
                        {campo.valor.slice(8, 10)}/{campo.valor.slice(5, 7)}/{campo.valor.slice(0, 4)}
                    {:else}
                        {campo.valor
                            ? `${campo.valor}${campo.sigla ? ` — ${campo.sigla}` : ''}`
                            : SEM_DATA}
                    {/if}
                </dd>
            {/each}
        {:else if resultado?.enquete.modalidade === 'publicacao'}
            <!-- Aviso no mesmo desenho do formulário: remetente, texto e slots
                 na lista do topo, e os blocos de ação separados abaixo. -->
            <dt>Encaminhado por</dt>
            <dd>
                {resultado.enquete.criadopor || SEM_DATA}
                <span class="sys-muted"> · {resultado.enquete.timecreated
                    ? dataHora(resultado.enquete.timecreated)
                    : SEM_DATA}</span>
            </dd>
            <dt>Conteúdo publicado</dt>
            <dd class="gs-campo-valor">{resultado.texto || SEM_DATA}</dd>
            {#each resultado.campos ?? [] as campo (campo.indice)}
                <dt>{campo.rotulo}</dt>
                <dd class="gs-campo-valor">{campo.valor || SEM_DATA}</dd>
            {/each}
        {:else if resultado && ehListaPura(resultado)}
            <!-- Lista de presença no desenho do formulário: remetente e dados
                 da lista no topo; eventos e presenças em blocos separados abaixo. -->
            {@const lista = resultado.lista?.lista}
            <dt>Encaminhada por</dt>
            <dd>
                {lista?.encaminhadornome || resultado.enquete.criadopor || SEM_DATA}
                <span class="sys-muted"> · {resultado.enquete.timecreated
                    ? dataHora(resultado.enquete.timecreated)
                    : SEM_DATA}</span>
            </dd>
            {#if lista}
                <dt>Projeto pedagógico</dt>
                <dd>{lista.projetonome || SEM_DATA}</dd>
                <dt>Curso</dt>
                <dd>{lista.cursonome || SEM_DATA}</dd>
                <dt>Tempo limite</dt>
                <dd>{lista.tempo_limite} minuto(s)</dd>
                <dt>Acesso irregular (fora do prazo)</dt>
                <dd>{lista.acessoirregular ? 'Sim' : 'Não'}</dd>
                <dt>Presença de turma (sem subturma)</dt>
                <dd>{lista.presencadeturma ? 'Sim' : 'Não'}</dd>
                <dt>Reprogramação</dt>
                <dd>{lista.reprogramacao
                    ? `Sim — ${lista.unidadereprogramadanome || SEM_DATA}`
                    : 'Não'}</dd>
                <dt>Docente designado (assinatura)</dt>
                <dd>{lista.docenteausente ? 'Docente ausente' : (lista.docentenome || SEM_DATA)}</dd>
                {#if lista.assinatura?.parecer}
                    <dt>Parecer da assinatura</dt>
                    <dd>{lista.assinatura.parecer}</dd>
                {/if}
                {#if lista.assinatura?.data}
                    <dt>Assinado em</dt>
                    <dd>{data(lista.assinatura.data)}</dd>
                {/if}
                <dt>Observações do docente</dt>
                <dd class="gs-campo-valor">{lista.observacoes || SEM_DATA}</dd>
            {/if}
        {:else if resultado?.enquete.modalidade === 'rotina'}
            <!-- Diário de rotina no desenho do formulário: remetente e curso
                 no topo; os registros em bloco separado abaixo. -->
            <dt>Encaminhado por</dt>
            <dd>
                {resultado.enquete.criadopor || SEM_DATA}
                <span class="sys-muted"> · {resultado.enquete.timecreated
                    ? dataHora(resultado.enquete.timecreated)
                    : SEM_DATA}</span>
            </dd>
            <dt>Curso acadêmico</dt>
            <dd>{resultado.rotina?.cursonome || SEM_DATA}</dd>
        {:else if resultado && ehDiario(resultado)}
            <!-- Diário de instrução no desenho do formulário: remetente e dados
                 no topo; eventos, ementas, conteúdos, metodologias, fatos e
                 discentes em blocos separados abaixo. -->
            {@const lista = resultado.lista?.lista}
            <dt>Encaminhado por</dt>
            <dd>
                {resultado.enquete.criadopor || SEM_DATA}
                <span class="sys-muted"> · {resultado.enquete.timecreated
                    ? dataHora(resultado.enquete.timecreated)
                    : SEM_DATA}</span>
            </dd>
            {#if lista}
                <dt>Curso</dt>
                <dd>{lista.cursonome || SEM_DATA}</dd>
                {#if lista.assinatura}
                    <!-- O diário não tem etapa de docente designado: quem
                         assina é o responsável pela 1.ª etapa (§11). -->
                    <dt>Assinatura (1.ª etapa)</dt>
                    <dd>{lista.assinatura.docentenome || SEM_DATA}</dd>
                    {#if lista.assinatura.parecer}
                        <dt>Parecer da assinatura</dt>
                        <dd>{lista.assinatura.parecer}</dd>
                    {/if}
                    {#if lista.assinatura.data}
                        <dt>Assinado em</dt>
                        <dd>{data(lista.assinatura.data)}</dd>
                    {/if}
                {/if}
                <dt>Observações do docente</dt>
                <dd class="gs-campo-valor">{lista.observacoes || SEM_DATA}</dd>
            {/if}
        {:else if resultado?.enquete.modalidade !== 'lista_presenca'
            && resultado?.enquete.modalidade !== 'diario' && historico}
            <!-- Enquete no desenho do formulário: remetente e janela no topo;
                 as respostas em bloco separado abaixo. -->
            <dt>Encaminhado por</dt>
            <dd>
                {resultado?.enquete.criadopor || SEM_DATA}
                <span class="sys-muted"> · {resultado?.enquete.timecreated
                    ? dataHora(resultado.enquete.timecreated)
                    : SEM_DATA}</span>
            </dd>
            <dt>Período</dt>
            <dd>{data(historico.enquete.datainicio)} a {data(historico.enquete.datafim)}</dd>
            <dt>Modo</dt>
            <dd>{historico.enquete.anonima ? 'Anônima' : 'Identificada'}</dd>
            <dt>Resposta</dt>
            <dd>{historico.enquete.respondida ? 'Respondida' : 'Não respondida'}</dd>
        {/if}
        {#if historico}
            <dt>Situação</dt>
            <dd>{rotuloSituacao(historico.enquete.situacao)}</dd>
        {/if}
    </dl>
{/snippet}

    {#if resultado}

        {#if resultado.enquete.modalidade === 'informe'}
            <!-- Formulário no desenho do modal de Novo formulário (gs-fm-*, tema):
                 seções numeradas na ordem única do modal — check-list, Reenvios (só
                 na Análise), pareceres com as ações e as demais informações —, a
                 check-list no quadro azul-claro e os campos em cards por coluna. -->
            {@const nReenvios = informacoes ? 2 : 0}
            {@const base = informacoes ? 1 : 0}
            <section class="gs-fm-secao" aria-labelledby="gs-analise-checklist-titulo">
                <h3 id="gs-analise-checklist-titulo" class="gs-fm-secao-titulo">
                    <span class="gs-fm-numero" aria-hidden="true">1</span> Check-list
                </h3>
                <div class="gs-fm-checklist">
                    <span class="gs-fm-checklist-icone" aria-hidden="true"><ClipboardCheckOutline /></span>
                    <div class="gs-fm-checklist-texto">
                        {#if (resultado.checklist ?? []).length === 0}
                            <p class="sys-muted">Este formulário foi encaminhado sem check-list.</p>
                        {:else}
                            <ChecklistInforme {config} enqueteid={resultado.enquete.id}
                                itens={resultado.checklist ?? []} podeMarcar={resultado.podechecklist ?? false}
                                vistoAnterior={resultado.vistoanterior} tabela
                                mostrarPapel={false}
                                aoErro={(mensagem) => aoErro(mensagem)}
                                aoAtualizar={(itens) => aoChecklist?.(itens)} />
                        {/if}
                    </div>
                </div>
            </section>
            {#if informacoes}
                <section class="gs-fm-secao" aria-labelledby="gs-analise-reenvios-titulo">
                    <h3 id="gs-analise-reenvios-titulo" class="gs-fm-secao-titulo">
                        <span class="gs-fm-numero" aria-hidden="true">{nReenvios}</span> Reenvios do formulário
                    </h3>
                    {@render informacoes()}
                </section>
            {/if}
            <section class="gs-fm-secao gs-parecer" aria-labelledby="gs-parecer-titulo">
                <h3 id="gs-parecer-titulo" class="gs-fm-secao-titulo">
                    <span class="gs-fm-numero" aria-hidden="true">{base + 2}</span> Pareceres
                </h3>
                {#if resultado.pareceres.length === 0}
                    <p class="sys-muted">Nenhum parecer registrado.</p>
                {:else}
                    {#each resultado.pareceres as parecer, indice (indice)}
                        <article class="gs-parecer-texto gs-fm-parecer">
                            <p class="gs-relatorio-meta">{parecer.usuario} · {dataHora(parecer.timemodified)}</p>
                            <p>{parecer.parecer}</p>
                        </article>
                    {/each}
                {/if}
                {@render acoes?.()}
            </section>
            <section class="gs-fm-secao" aria-labelledby="gs-modal-dados-titulo">
                <h3 id="gs-modal-dados-titulo" class="gs-fm-secao-titulo">
                    <span class="gs-fm-numero" aria-hidden="true">{base + 3}</span> Informações do formulário
                </h3>
                <dl class="gs-relatorio-respostas">
                    <dt>Encaminhado por</dt>
                    <dd>
                        {resultado.enquete.criadopor || SEM_DATA}
                        <span class="sys-muted"> · {resultado.enquete.timecreated
                            ? dataHora(resultado.enquete.timecreated)
                            : SEM_DATA}</span>
                    </dd>
                    {#if resultado.arquivo}
                        <dt>Anexo</dt>
                        <dd><a class="sys-botao sys-botao-contorno sys-botao-sm" href={resultado.arquivo.url}>Abrir anexo</a></dd>
                    {/if}
                    {#if historico}
                        <dt>Situação</dt>
                        <dd>{rotuloSituacao(historico.enquete.situacao)}</dd>
                    {/if}
                </dl>
            </section>
            {#if gradeFormulario.length > 0}
                <section class="gs-fm-secao" aria-labelledby="gs-modal-campos-titulo">
                    <h3 id="gs-modal-campos-titulo" class="gs-fm-secao-titulo">
                        <span class="gs-fm-numero" aria-hidden="true">{base + 4}</span> Campos do formulário
                    </h3>
                    <div class="gs-fm-colunas">
                        {#each gradeFormulario as grupo, indice (grupo.chave)}
                            <section class="gs-fm-coluna" aria-labelledby={`gs-modal-coluna-${indice}`}>
                                <h4 class="gs-fm-coluna-cabecalho" id={`gs-modal-coluna-${indice}`}>
                                    <span class="gs-fm-coluna-icone" aria-hidden="true">
                                        {#if grupo.reenvio}<MessagesOutline />{:else if grupo.acompanhante}<RefreshOutline />{:else}<FileLinesOutline />{/if}
                                    </span>
                                    {grupo.titulo}
                                </h4>
                                <div class="gs-fm-coluna-corpo">
                                    {#each grupo.campos as campo (campo.ordem)}
                                        <div class="gs-fm-leitura">
                                            <span class="sys-label">
                                                {campo.nome}{#if campo.preenchidopor}<span class="sys-muted"> · preenchido por {campo.preenchidopor}</span>{/if}{#if ehNovo(campo, resultado.vistoanterior)} <SeloNovo />{/if}
                                            </span>
                                            {#if campo.tipo === 'arquivo'}
                                                {#if campo.arquivo}
                                                    <a class="sys-botao sys-botao-contorno sys-botao-sm gs-fm-leitura-arquivo"
                                                        href={campo.arquivo.url}>Abrir {campo.arquivo.nome}</a>
                                                {:else}
                                                    <p class="gs-fm-leitura-valor sys-muted">Nenhum arquivo enviado.</p>
                                                {/if}
                                            {:else}
                                                <p class="gs-fm-leitura-valor gs-campo-valor">
                                                    {#if campo.tipo === 'data' && campo.valor}
                                                        {campo.valor.slice(8, 10)}/{campo.valor.slice(5, 7)}/{campo.valor.slice(0, 4)}
                                                    {:else}
                                                        {campo.valor
                                                            ? `${campo.valor}${campo.sigla ? ` — ${campo.sigla}` : ''}`
                                                            : SEM_DATA}
                                                    {/if}
                                                </p>
                                            {/if}
                                        </div>
                                    {/each}
                                </div>
                            </section>
                        {/each}
                    </div>
                </section>
            {/if}
        {:else}
        <!-- Demais modalidades no mesmo desenho do formulário (gs-fm-*): seções
             numeradas na ordem única do modal — check-list (quando há), pareceres
             com as ações, informações do registro e o conteúdo da modalidade. -->
        {#if temChecklist}
            <section class="gs-fm-secao" aria-labelledby="gs-analise-checklist-titulo">
                <h3 id="gs-analise-checklist-titulo" class="gs-fm-secao-titulo">
                    <span class="gs-fm-numero" aria-hidden="true">{numeroSecao('checklist')}</span> Check-list
                </h3>
                <div class="gs-fm-checklist">
                    <span class="gs-fm-checklist-icone" aria-hidden="true"><ClipboardCheckOutline /></span>
                    <div class="gs-fm-checklist-texto">
                        {#if (resultado.checklist ?? []).length === 0}
                            <p class="sys-muted">Este registro foi encaminhado sem check-list.</p>
                        {:else}
                            <ChecklistInforme {config} enqueteid={resultado.enquete.id}
                                itens={resultado.checklist ?? []} podeMarcar={resultado.podechecklist ?? false}
                                tabela={resultado.enquete.modalidade === 'publicacao'}
                                aoErro={(mensagem) => aoErro(mensagem)}
                                aoAtualizar={(itens) => aoChecklist?.(itens)} />
                        {/if}
                    </div>
                </div>
            </section>
        {/if}
        {#if !resultado.somenterespostas}
        <section class="gs-fm-secao gs-parecer" aria-labelledby="gs-parecer-titulo">
            <h3 id="gs-parecer-titulo" class="gs-fm-secao-titulo">
                    <span class="gs-fm-numero" aria-hidden="true">{numeroSecao('pareceres')}</span> Pareceres
                </h3>
            {#if resultado.pareceres.length === 0}
                <p class="sys-muted">Nenhum parecer registrado.</p>
            {:else}
                {#each resultado.pareceres as parecer, indice (indice)}
                    <article class="gs-parecer-texto gs-fm-parecer">
                        <p class="gs-relatorio-meta">{parecer.usuario} · {dataHora(parecer.timemodified)}</p>
                        <p>{parecer.parecer}</p>
                    </article>
                {/each}
            {/if}
            <!-- Ações da etapa (parecer, conclusão ou arquivamento): de quem monta o modal. -->
            {@render acoes?.()}
        </section>
        {/if}

        <section class="gs-fm-secao" aria-labelledby="gs-modal-dados-titulo">
            <h3 id="gs-modal-dados-titulo" class="gs-fm-secao-titulo">
                    <span class="gs-fm-numero" aria-hidden="true">{numeroSecao('dados')}</span> Informações do registro
                </h3>
            {@render dadosRegistro()}
        </section>

        {#if resultado.enquete.modalidade === 'rotina'}
            <section class="gs-fm-secao" aria-labelledby="gs-resultado-titulo">
                <h3 id="gs-resultado-titulo" class="gs-fm-secao-titulo">
                    <span class="gs-fm-numero" aria-hidden="true">{numeroSecao('registros')}</span> Registros
                </h3>
                <RegistrosRotina registros={resultado.rotina?.registros ?? []} dias={resultado.rotina?.dias ?? []} />
            </section>
        {:else if resultado.enquete.modalidade === 'lista_presenca'
            || resultado.enquete.modalidade === 'diario'}
            <!-- O diário de instrução é a mesma família da lista: sem presença P/A,
                 o conteúdo é a observação e os fatos. -->
            <section class="gs-fm-secao" aria-label="Eventos">
                <h3 class="gs-fm-secao-titulo">
                    <span class="gs-fm-numero" aria-hidden="true">{numeroSecao('eventos')}</span> Eventos
                </h3>
                {#if (resultado.lista?.eventos ?? []).length === 0}
                    <p class="sys-muted">Nenhum evento vinculado.</p>
                {:else}
                    <ul class="gs-lista-simples">
                        {#each resultado.lista?.eventos ?? [] as evento (evento.id)}
                            <li>{data(evento.data)} · {evento.starttime}–{evento.endtime} · {evento.nome}
                                <ReprogramacaoEvento reprogramacoes={evento.reprogramacoes} /></li>
                        {/each}
                    </ul>
                {/if}
            </section>
            {#if ehDiario(resultado)}
            <section class="gs-fm-secao" aria-label="Ementas">
                <h3 class="gs-fm-secao-titulo">
                    <span class="gs-fm-numero" aria-hidden="true">{numeroSecao('ementas')}</span> Ementas
                </h3>
                {#if (resultado.lista?.lista?.ementas ?? []).length === 0}
                    <p class="sys-muted">Nenhuma ementa registrada.</p>
                {:else}
                    <ul class="gs-lista-simples">
                        {#each resultado.lista?.lista?.ementas ?? [] as ementa (ementa.id)}
                            <li>{ementa.nome}</li>
                        {/each}
                    </ul>
                {/if}
            </section>
            <section class="gs-fm-secao" aria-label="Conteúdos curriculares">
                <h3 class="gs-fm-secao-titulo">
                    <span class="gs-fm-numero" aria-hidden="true">{numeroSecao('conteudos')}</span> Conteúdos curriculares
                </h3>
                {#if (resultado.lista?.lista?.conteudos ?? []).length === 0}
                    <p class="sys-muted">Nenhum conteúdo curricular registrado.</p>
                {:else}
                    <ul class="gs-lista-simples">
                        {#each resultado.lista?.lista?.conteudos ?? [] as conteudo (conteudo.id)}
                            <li>{conteudo.nome}</li>
                        {/each}
                    </ul>
                {/if}
            </section>
            <section class="gs-fm-secao" aria-label="Metodologias didáticas">
                <h3 class="gs-fm-secao-titulo">
                    <span class="gs-fm-numero" aria-hidden="true">{numeroSecao('metodologias')}</span> Metodologias didáticas
                </h3>
                {#if (resultado.lista?.lista?.metodologias ?? []).length === 0}
                    <p class="sys-muted">Nenhuma metodologia registrada.</p>
                {:else}
                    <ul class="gs-lista-simples">
                        {#each resultado.lista?.lista?.metodologias ?? [] as metodologia (metodologia.id)}
                            <li>{metodologia.nome}{metodologia.sigla ? ` (${metodologia.sigla})` : ''}</li>
                        {/each}
                    </ul>
                {/if}
            </section>
            <section class="gs-fm-secao" aria-label="Fatos observados">
                <h3 class="gs-fm-secao-titulo">
                    <span class="gs-fm-numero" aria-hidden="true">{numeroSecao('fatos')}</span> Fatos observados
                </h3>
                {#if (resultado.lista?.lista?.fatos ?? []).length === 0}
                    <p class="sys-muted">Nenhum fato observado registrado.</p>
                {:else}
                    <ul class="gs-lista-simples">
                        {#each resultado.lista?.lista?.fatos ?? [] as fato (fato.id)}
                            <li>{fato.sigla ? `${fato.sigla} · ` : ''}{fato.name}</li>
                        {/each}
                    </ul>
                {/if}
            </section>
            <section class="gs-fm-secao" aria-label="Discentes">
                <h3 class="gs-fm-secao-titulo">
                    <span class="gs-fm-numero" aria-hidden="true">{numeroSecao('discentes')}</span> Discentes
                </h3>
                {#if (resultado.lista?.alunos ?? []).length === 0}
                    <p class="sys-muted">Nenhum discente.</p>
                {:else}
                    <ul class="gs-lista-simples">
                        {#each resultado.lista?.alunos ?? [] as aluno (aluno.id)}
                            <li>
                                <strong>{aluno.nome}</strong>
                                {#if aluno.observacao}
                                    <span class="sys-muted"> — {aluno.observacao}</span>
                                {/if}
                                {#if (aluno.fatos ?? []).length > 0}
                                    <!-- A sigla da legenda acompanha o fato observado do estudante. -->
                                    <span class="sys-muted"> · Fatos: {aluno.fatos?.map((nome, indice) =>
                                        aluno.fatosiglas?.[indice]
                                            ? `${nome} (${aluno.fatosiglas?.[indice]})`
                                            : nome).join(', ')}</span>
                                {/if}
                            </li>
                        {/each}
                    </ul>
                {/if}
            </section>
            {:else}
                {@const alunosVisiveis = (resultado.lista?.alunos ?? []).filter(
                    (aluno) => filtroPresencaLista === 'todos' || aluno.presenca === filtroPresencaLista,
                )}
                <section class="gs-fm-secao" aria-label="Presenças">
                    <h3 class="gs-fm-secao-titulo">
                    <span class="gs-fm-numero" aria-hidden="true">{numeroSecao('presencas')}</span> Presenças
                </h3>
                    <label class="sys-label" for="gs-analise-filtro-presenca">Filtrar por presença</label>
                    <select id="gs-analise-filtro-presenca" class="sys-selecao sys-selecao-sm"
                        bind:value={filtroPresencaLista}>
                        <option value="todos">Presentes e ausentes</option>
                        <option value="P">Presentes (P)</option>
                        <option value="A">Ausentes (A)</option>
                    </select>
                    {#if (resultado.lista?.alunos ?? []).length === 0}
                        <p class="sys-muted">Nenhum discente.</p>
                    {:else if alunosVisiveis.length === 0}
                        <p class="sys-muted">Nenhum discente com a presença selecionada.</p>
                    {:else}
                        <ul class="gs-lista-simples">
                            {#each alunosVisiveis as aluno (aluno.id)}
                                <li>
                                    {aluno.nome} — {aluno.presenca === 'P' ? 'Presente' : 'Ausente'}
                                    <!-- Só a sigla da legenda do motivo de ausência. -->
                                    {aluno.motivosigla || aluno.motivo
                                        ? ` · ${aluno.motivosigla || aluno.motivo}`
                                        : ''}
                                    {#if aluno.observacao}
                                        <span class="sys-muted"> — {aluno.observacao}</span>
                                    {/if}
                                </li>
                            {/each}
                        </ul>
                    {/if}
                </section>
            {/if}
        {:else if resultado.enquete.modalidade === 'publicacao'}
            <!-- Aviso: o texto e os dados já estão em "Informações do registro". -->
        {:else}
            <section class="gs-fm-secao" aria-labelledby="gs-resultado-titulo">
                <h3 id="gs-resultado-titulo" class="gs-fm-secao-titulo">
                    <span class="gs-fm-numero" aria-hidden="true">{numeroSecao('resultados')}</span> {resultado.somenterespostas ? 'Suas respostas' : 'Resultados'}
                </h3>
                {#if resultado.anonima}
                    <!-- Anônima: as respostas aparecem, sem identificar quem respondeu (§10). -->
                    <p class="sys-muted">Enquete anônima: as respostas aparecem sem identificar o respondente.</p>
                {/if}
                {#if (resultado.respostas ?? []).length === 0}
                    <p class="sys-muted">Nenhuma resposta registrada.</p>
                {:else}
                    {#each resultado.respostas ?? [] as resposta (resposta.id)}
                        <!-- Cada resposta em um collapse: a lista fica compacta e o
                             analista abre só a que precisa ler. -->
                        <details class="gs-resposta">
                            <summary>
                                <span class="gs-relatorio-meta">
                                    {resultado.anonima ? 'Respondente anônimo' : resposta.usuario}
                                    · {dataHora(resposta.timecreated)}
                                </span>
                            </summary>
                            <dl class="gs-relatorio-respostas">
                                {#each resposta.itens as item (item.ordem)}
                                    <dt>{item.enunciado}</dt>
                                    <dd>{item.resposta || SEM_DATA}</dd>
                                {/each}
                            </dl>
                        </details>
                    {/each}
                {/if}
            </section>
        {/if}
        {/if}
        {#if conclusao}
            <!-- Conclusão da etapa no fim do modal: depois de ler tudo (§11). O
                 separador acima do botão vem com ele, no snippet de quem monta. -->
            {@render conclusao()}
        {/if}
    {/if}

<style>
    /* Áreas de texto: o conteúdo digitado mantém as quebras de linha. */
    .gs-campo-valor {
        white-space: pre-wrap;
    }
    .gs-lista-simples {
        list-style: none;
        margin: 0 0 0.6rem;
        padding: 0;
        display: grid;
        gap: 0.25rem;
    }
    /* Resposta da enquete em collapse: só o cabeçalho aparece até abrir. */
    .gs-resposta {
        border: 1px solid var(--color-base-300);
        border-radius: 0.5rem;
        padding: 0.5rem 0.75rem;
    }
    .gs-resposta summary {
        cursor: pointer;
        font-weight: 600;
    }
    .gs-resposta[open] summary {
        margin-bottom: 0.5rem;
    }
    .gs-relatorio-meta {
        margin: 0;
        font-size: 0.8125rem;
        color: var(--sys-muted);
    }
    .gs-parecer {
        display: grid;
        gap: 0.5rem;
        justify-items: start;
    }
    /* Formulário: valor somente leitura com o desenho de campo desabilitado. */
    .gs-fm-leitura {
        display: grid;
        gap: 0.25rem;
    }
    .gs-fm-leitura-valor {
        margin: 0;
        min-height: 2.5rem;
        padding: 0.5rem 0.75rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-fundo-subtil);
        overflow-wrap: anywhere;
    }
    .gs-fm-leitura-arquivo {
        justify-self: start;
    }
    .gs-fm-parecer {
        justify-self: stretch;
        padding: 0.5rem 0.75rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
    }
    .gs-fm-parecer p {
        margin: 0;
    }
    .gs-parecer-texto {
        white-space: pre-wrap;
        margin: 0;
    }
</style>
