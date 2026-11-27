<script lang="ts" module>
    import SeloNovo from '../SeloNovo.svelte';
    import Selo from '../ui/Selo.svelte';
    import DetalheCards from './DetalheCards.svelte';
    import { Table, TableBodyRow } from 'flowbite-svelte';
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
        /** Formulário: `enquete` quando a modalidade de formulário é do tipo Enquete. */
        natureza?: string;
        /** Formulário: nome da modalidade de formulário (área do cabeçalho do modal gs-md). */
        informemodalidadetextonome?: string;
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
    import { rotuloLegenda } from '../legendas';

    let { config, resultado, historico = null, aoErro, aoChecklist = null, informacoes, acoes, conclusao, somente = null }: {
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
        /**
         * Só estas seções (modalidades que não são formulário): o modal no padrão
         * Moderno (`ModalFluxoModerno`) mostra cada grupo numa aba. Nulo = todas.
         */
        somente?: string[] | null;
    } = $props();

    /** A seção entra no corpo (todas, quando a tela não recortou). */
    const mostra = (chave: string): boolean => !somente || somente.includes(chave);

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
    // Presenças da lista no desenho do modal Registrar ciência: o mesmo filtro
    // "Mostrar somente os ausentes".
    let somenteAusentesLista = $state(false);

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
                ? ['ementas', 'conteudos', 'metodologias', 'discentes']
                : ['presencas']));
        } else if (modalidade !== 'publicacao') {
            lista.push('resultados');
        }
        return lista;
    });
    const numeroSecao = (chave: string): number => secoes.indexOf(chave) + 1;

    type Card = {
        rotulo: string; valor: string; nota?: string;
        href?: string; textoLink?: string; novo?: boolean; largo?: boolean;
    };

    /**
     * Informações do registro em cards (Analisar e Arquivo), por modalidade: o que
     * a `<dl>` mostrava, no desenho do modal Registrar ciência. Texto longo vai em
     * card largo; anexo e campo de upload viram o botão de abrir.
     */
    function cardsRegistro(atual: ResultadoModalFluxo): Card[] {
        const enviado = atual.enquete.timecreated ? dataHora(atual.enquete.timecreated) : SEM_DATA;
        const cards: Card[] = [];
        const modalidade = atual.enquete.modalidade;
        if (ehListaPura(atual)) {
            const lista = atual.lista?.lista;
            cards.push({
                rotulo: 'Encaminhada por',
                valor: lista?.encaminhadornome || atual.enquete.criadopor || SEM_DATA,
                nota: enviado,
            });
            if (lista) {
                cards.push(
                    { rotulo: 'Projeto pedagógico', valor: lista.projetonome || SEM_DATA },
                    { rotulo: 'Curso', valor: lista.cursonome || SEM_DATA },
                    { rotulo: 'Tempo limite', valor: `${lista.tempo_limite} minuto(s)` },
                    { rotulo: 'Acesso irregular (fora do prazo)', valor: lista.acessoirregular ? 'Sim' : 'Não' },
                    { rotulo: 'Presença de turma (sem subturma)', valor: lista.presencadeturma ? 'Sim' : 'Não' },
                    {
                        rotulo: 'Reprogramação',
                        valor: lista.reprogramacao ? `Sim — ${lista.unidadereprogramadanome || SEM_DATA}` : 'Não',
                    },
                    {
                        rotulo: 'Docente designado (assinatura)',
                        valor: lista.docenteausente ? 'Docente ausente' : (lista.docentenome || SEM_DATA),
                        nota: lista.assinatura?.data ? `Assinado em ${data(lista.assinatura.data)}` : undefined,
                    },
                );
                if (lista.assinatura?.parecer) {
                    cards.push({ rotulo: 'Parecer da assinatura', valor: lista.assinatura.parecer, largo: true });
                }
                cards.push({ rotulo: 'Observações', valor: lista.observacoes || SEM_DATA, largo: true });
            }
        } else if (modalidade === 'informe') {
            // Quem encaminhou o formulário (§11) e os campos dele, com quem preencheu.
            cards.push({ rotulo: 'Encaminhado por', valor: atual.enquete.criadopor || SEM_DATA, nota: enviado });
            if (atual.arquivo) {
                cards.push({ rotulo: 'Anexo', valor: '', href: atual.arquivo.url, textoLink: 'Abrir anexo' });
            }
            for (const campo of atual.informecampos ?? []) {
                const rotulo = campo.coluna ? `${campo.coluna} · ${campo.nome}` : campo.nome;
                const nota = campo.preenchidopor ? `Preenchido por ${campo.preenchidopor}` : undefined;
                const novo = ehNovo(campo, atual.vistoanterior);
                if (campo.tipo === 'arquivo') {
                    cards.push(campo.arquivo
                        ? { rotulo, valor: '', href: campo.arquivo.url, textoLink: `Abrir ${campo.arquivo.nome}`, nota, novo }
                        : { rotulo, valor: SEM_DATA, nota, novo });
                } else if (campo.tipo === 'data' && campo.valor) {
                    cards.push({
                        rotulo,
                        valor: `${campo.valor.slice(8, 10)}/${campo.valor.slice(5, 7)}/${campo.valor.slice(0, 4)}`,
                        nota, novo,
                    });
                } else {
                    cards.push({
                        rotulo,
                        valor: campo.valor ? `${campo.valor}${campo.sigla ? ` — ${campo.sigla}` : ''}` : SEM_DATA,
                        nota, novo,
                        largo: campo.tipo === 'texto' || campo.tipo === 'curricular',
                    });
                }
            }
        } else if (modalidade === 'publicacao') {
            cards.push(
                { rotulo: 'Encaminhado por', valor: atual.enquete.criadopor || SEM_DATA, nota: enviado },
                { rotulo: 'Conteúdo publicado', valor: atual.texto || SEM_DATA, largo: true },
            );
            for (const campo of atual.campos ?? []) {
                cards.push({ rotulo: campo.rotulo, valor: campo.valor || SEM_DATA });
            }
        } else if (modalidade === 'rotina') {
            cards.push(
                { rotulo: 'Encaminhado por', valor: atual.enquete.criadopor || SEM_DATA, nota: enviado },
                { rotulo: 'Curso acadêmico', valor: atual.rotina?.cursonome || SEM_DATA },
            );
        } else if (ehDiario(atual)) {
            const lista = atual.lista?.lista;
            cards.push({ rotulo: 'Encaminhado por', valor: atual.enquete.criadopor || SEM_DATA, nota: enviado });
            if (lista) {
                cards.push({ rotulo: 'Curso', valor: lista.cursonome || SEM_DATA });
                if (lista.assinatura) {
                    // O diário não tem etapa de docente designado: quem assina é o
                    // responsável pela 1.ª etapa (§11).
                    cards.push({
                        rotulo: 'Assinatura (1.ª etapa)',
                        valor: lista.assinatura.docentenome || SEM_DATA,
                        nota: lista.assinatura.data ? `Assinado em ${data(lista.assinatura.data)}` : undefined,
                    });
                    if (lista.assinatura.parecer) {
                        cards.push({ rotulo: 'Parecer da assinatura', valor: lista.assinatura.parecer, largo: true });
                    }
                }
                cards.push({ rotulo: 'Observações', valor: lista.observacoes || SEM_DATA, largo: true });
            }
        } else if (modalidade !== 'lista_presenca' && modalidade !== 'diario' && historico) {
            // Enquete: remetente e janela de resposta.
            cards.push(
                { rotulo: 'Encaminhado por', valor: atual.enquete.criadopor || SEM_DATA, nota: enviado },
                {
                    rotulo: 'Período',
                    valor: `${data(historico.enquete.datainicio)} a ${data(historico.enquete.datafim)}`,
                },
                { rotulo: 'Modo', valor: historico.enquete.anonima ? 'Anônima' : 'Identificada' },
                { rotulo: 'Resposta', valor: historico.enquete.respondida ? 'Respondida' : 'Não respondida' },
            );
        }
        if (historico) {
            cards.push({ rotulo: 'Situação', valor: rotuloSituacao(historico.enquete.situacao) });
        }
        return cards;
    }
</script>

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
            {#if resultado.natureza === 'enquete'}
                <!-- Formulário do tipo Enquete: no lugar dos campos, as respostas de
                     cada destinatário, uma por collapse, como na enquete. -->
                <section class="gs-fm-secao" aria-labelledby="gs-modal-respostas-titulo">
                    <h3 id="gs-modal-respostas-titulo" class="gs-fm-secao-titulo">
                        <span class="gs-fm-numero" aria-hidden="true">{base + 4}</span>
                        Respostas ({(resultado.respostas ?? []).length})
                    </h3>
                    {#if (resultado.respostas ?? []).length === 0}
                        <p class="sys-muted">Nenhum destinatário respondeu ainda.</p>
                    {:else}
                        {#each resultado.respostas ?? [] as resposta (resposta.id)}
                            <details class="gs-resposta">
                                <summary>
                                    <span class="gs-relatorio-meta">{resposta.usuario} · {dataHora(resposta.timecreated)}</span>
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
            {:else if gradeFormulario.length > 0}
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
        {#if temChecklist && mostra('checklist')}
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
        {#if !resultado.somenterespostas && mostra('pareceres')}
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

        {#if mostra('dados')}
        <section class="gs-fm-secao" aria-labelledby="gs-modal-dados-titulo">
            <h3 id="gs-modal-dados-titulo" class="gs-fm-secao-titulo">
                    <span class="gs-fm-numero" aria-hidden="true">{numeroSecao('dados')}</span> Informações do registro
                </h3>
            <!-- Informações do registro em cards (§12) em todas as modalidades, no
                 mesmo desenho do modal Registrar ciência. -->
            <DetalheCards cards={cardsRegistro(resultado)} />
        </section>
        {/if}

        {#if resultado.enquete.modalidade === 'rotina'}
            {#if mostra('registros')}
            <section class="gs-fm-secao" aria-labelledby="gs-resultado-titulo">
                <h3 id="gs-resultado-titulo" class="gs-fm-secao-titulo">
                    <span class="gs-fm-numero" aria-hidden="true">{numeroSecao('registros')}</span> Registros
                </h3>
                <RegistrosRotina registros={resultado.rotina?.registros ?? []} dias={resultado.rotina?.dias ?? []} />
            </section>
            {/if}
        {:else if resultado.enquete.modalidade === 'lista_presenca'
            || resultado.enquete.modalidade === 'diario'}
            <!-- O diário de instrução é a mesma família da lista: sem presença P/A,
                 o conteúdo é a observação e os fatos. -->
            {#if mostra('eventos')}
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
            {/if}
            {#if ehDiario(resultado)}
            {#if mostra('ementas')}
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
            {/if}
            {#if mostra('conteudos')}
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
            {/if}
            {#if mostra('metodologias')}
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
            {/if}
            <!-- Sem a seção "Fatos observados" (o catálogo de legendas do diário): os
                 fatos aparecem por discente, na tabela abaixo. -->
            {#if mostra('discentes')}
            <section class="gs-fm-secao" aria-label="Discentes">
                <h3 class="gs-fm-secao-titulo">
                    <span class="gs-fm-numero" aria-hidden="true">{numeroSecao('discentes')}</span>
                    Discentes ({(resultado.lista?.alunos ?? []).length})
                </h3>
                {#if (resultado.lista?.alunos ?? []).length === 0}
                    <p class="sys-muted">Nenhum discente.</p>
                {:else}
                    <!-- Discentes em tabela (§6, Table do kit com .sys-tabela): fatos
                         observados com a sigla e o título da legenda, e a observação. -->
                    <div class="gs-lista-tabela gs-presencas-tabela">
                        <Table striped={true} border={false} class="sys-tabela" aria-label="Discentes do diário">
                            <thead>
                                <tr>
                                    <th scope="col">Discente</th>
                                    <th scope="col">Fatos observados</th>
                                    <th scope="col">Observações</th>
                                </tr>
                            </thead>
                            <tbody>
                                {#each resultado.lista?.alunos ?? [] as aluno (aluno.id)}
                                    <TableBodyRow>
                                        <td>
                                            <strong>{aluno.nome}</strong>
                                            {#if aluno.email}<div class="sys-muted">{aluno.email}</div>{/if}
                                        </td>
                                        <td>
                                            {(aluno.fatos ?? []).length > 0
                                                ? aluno.fatos?.map((nome, indice) =>
                                                    rotuloLegenda(aluno.fatosiglas?.[indice], nome)).join(', ')
                                                : SEM_DATA}
                                        </td>
                                        <td class="gs-presenca-obs">{aluno.observacao || SEM_DATA}</td>
                                    </TableBodyRow>
                                {/each}
                            </tbody>
                        </Table>
                    </div>
                {/if}
            </section>
            {/if}
            {:else if mostra('presencas')}
                {@const alunosVisiveis = (resultado.lista?.alunos ?? []).filter(
                    (aluno) => !somenteAusentesLista || aluno.presenca === 'A',
                )}
                <!-- Mesmo desenho das presenças do modal Registrar ciência (Caixa): tabela
                     com o discente, a presença, o motivo da ausência e a observação. -->
                <section class="gs-fm-secao" aria-label="Presenças">
                    <h3 class="gs-fm-secao-titulo">
                        <span class="gs-fm-numero" aria-hidden="true">{numeroSecao('presencas')}</span>
                        Presenças ({(resultado.lista?.alunos ?? []).length})
                    </h3>
                    <label class="gs-filtro-ausentes">
                        <input type="checkbox" bind:checked={somenteAusentesLista} />
                        Mostrar somente os ausentes
                    </label>
                    {#if (resultado.lista?.alunos ?? []).length === 0}
                        <p class="sys-muted">Nenhum discente.</p>
                    {:else if alunosVisiveis.length === 0}
                        <p class="sys-muted">Nenhum discente ausente.</p>
                    {:else}
                        <!-- Presenças em tabela (§6, Table do kit com .sys-tabela): discente,
                             presença, motivo da ausência (sigla e título da legenda) e
                             observação. -->
                        <div class="gs-lista-tabela gs-presencas-tabela">
                            <Table striped={true} border={false} class="sys-tabela" aria-label="Presenças da lista">
                                <thead>
                                    <tr>
                                        <th scope="col">Discente</th>
                                        <th scope="col">Presença</th>
                                        <th scope="col">Motivo da ausência</th>
                                        <th scope="col">Observações</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {#each alunosVisiveis as aluno (aluno.id)}
                                        <TableBodyRow>
                                            <td>
                                                <strong>{aluno.nome}</strong>
                                                {#if aluno.email}<div class="sys-muted">{aluno.email}</div>{/if}
                                            </td>
                                            <td>
                                                <Selo tom={aluno.presenca === 'P' ? 'sucesso' : 'aviso'}>
                                                    {aluno.presenca === 'P' ? 'Presente' : 'Ausente'}
                                                </Selo>
                                            </td>
                                            <td>
                                                {aluno.presenca === 'A'
                                                    ? (rotuloLegenda(aluno.motivosigla, aluno.motivo) || 'Motivo não informado')
                                                    : SEM_DATA}
                                            </td>
                                            <td class="gs-presenca-obs">{aluno.observacao || SEM_DATA}</td>
                                        </TableBodyRow>
                                    {/each}
                                </tbody>
                            </Table>
                        </div>
                    {/if}
                </section>
            {/if}
        {:else if resultado.enquete.modalidade === 'publicacao'}
            <!-- Aviso: o texto e os dados já estão em "Informações do registro". -->
        {:else if mostra('resultados')}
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
    /* Presenças da lista no desenho do modal Registrar ciência (Caixa). */
    .gs-filtro-ausentes {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
    }
    /* Presenças em tabela: a observação quebra linha; a tabela rola na horizontal. */
    .gs-presencas-tabela :global(.gs-presenca-obs) {
        white-space: pre-wrap;
        min-width: 12rem;
    }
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
