<script lang="ts">
    // Detalhe do fluxo (§12): o MESMO drawer da direita para a Análise, o Arquivo,
    // a Caixa e o Relatório. É somente leitura — parecer, conclusão da etapa e
    // arquivamento continuam nas telas de origem, com os seus próprios botões.
    //
    // `embutido` monta só o conteúdo: o Relatório já tem o painel dele aberto e
    // coloca o detalhe dentro. Os demais abrem o drawer inteiro.
    import type { Snippet } from 'svelte';
    import ReprogramacaoEvento from '../ReprogramacaoEvento.svelte';
    import ChecklistInforme from '../ChecklistInforme.svelte';
    import type { ItemChecklistInforme, Reprogramacao } from '../types';
    import type { AuditoriaLinha } from '../auditoria';
    import BarChart from '../graficos/BarChart.svelte';
    import PieChart from '../graficos/PieChart.svelte';
    import type { Barra, Fatia } from '../graficos/types';
    import Selo from '../ui/Selo.svelte';
    import { SEM_DATA, dataCurta as data, dataHora } from '../datas';
    import { passosDoFluxo, type EtapaFluxo, type Situacao } from '../fluxo';
    import type { ConfigApp } from '../mount';
    import { linhaSecundaria } from '../registros';
    import AuditoriaLista from '../AuditoriaLista.svelte';
    import MapaFluxo from '../MapaFluxo.svelte';
    import AcordeaoDetalhe from './AcordeaoDetalhe.svelte';
    import DetalheCards from './DetalheCards.svelte';
    import PareceresFluxo from './PareceresFluxo.svelte';
    import RegistrosRotina from '../RegistrosRotina.svelte';
    import type { ConteudoRotina } from '../types';
    import { rotuloLegenda } from '../legendas';

    type Modalidade = 'enquete' | 'informe' | 'publicacao' | 'lista_presenca' | 'diario' | 'rotina';
    type Parecer = { usuario: string; parecer: string; timemodified: number };
    /** Estatística de uma pergunta: distribuição, textos e média (Relatório de enquetes). */
    type Pergunta = {
        ordem: number;
        tipo: string;
        enunciado: string;
        alternativas: string[];
        total: number;
        distribuicao: { rotulo: string; total: number; peso?: number }[];
        textos: { resposta: string; respondente: string; timecreated: number }[];
        media: number | null;
    };
    type Resposta = {
        id: number;
        usuario: string;
        timecreated: number;
        itens: { ordem: number; tipo: string; enunciado: string; resposta: string }[];
    };
    /** O que as quatro telas devolvem (`analise_resultado`, `arquivo_resultado`, `caixa_historico` e `relatorio_detalhar`). */
    type Resultado = {
        /** Formulário do tipo Enquete: as respostas de cada destinatário. */
        natureza?: string;
        /** Destinatários do formulário do tipo Enquete. */
        destinatarios?: number;
        enquete: {
            id: number;
            name: string;
            title: string;
            modalidade?: Modalidade | string;
            description?: string;
            datainicio?: number;
            datafim?: number;
            anonima?: boolean;
            respondida?: boolean;
            situacao?: Situacao;
            arquivadaem?: number;
            arquivadapor?: string;
            timecreated?: number;
            criadopor?: string;
            /** Registro "Fora do fluxo" (§11): origem + acompanhante. */
            semfluxo?: boolean;
            acompanhante?: string;
        };
        arquivadapor?: string;
        anonima?: boolean;
        respostas?: Resposta[];
        perguntas?: Pergunta[];
        arquivo?: { nome: string; tamanho: number; url: string } | null;
        checklist?: ItemChecklistInforme[];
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
            arquivo?: { nome: string; tamanho: number; url: string } | null;
        }[];
        /** Informe: quantas informações foram acrescentadas durante a análise. */
        informacoes?: number;
        /** Informe: quantos reenvios foram endereçados a quem está vendo o detalhe. */
        recebidas?: number;
        texto?: string;
        campos?: { indice: number; rotulo: string; tipo: string; valor: string }[];
        /** Diário de rotina: curso acadêmico e registros. */
        rotina?: ConteudoRotina | null;
        lista?: {
            lista: {
                tempo_limite: number;
                projetonome?: string;
                cursonome: string;
                observacoes: string;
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
                id: number;
                nome: string;
                presenca?: 'P' | 'A';
                motivo?: string;
                /** Sigla da legenda de motivo de ausência. */
                motivosigla?: string;
                observacao?: string;
                fatos?: string[];
                fatosiglas?: string[];
            }[];
        };
        pareceres?: Parecer[];
        etapas?: EtapaFluxo[];
        etapaatual?: EtapaFluxo | null;
    };
    type Historico = {
        enquete: {
            name: string;
            title?: string;
            datainicio?: number;
            datafim?: number;
            anonima?: boolean;
            situacao?: Situacao;
            respondida?: boolean;
        };
        movimentos: { id: number; origem: string | null; destino: string; timecreated: number }[];
    };

    let { config, resultado = null, historico = null, auditoria = null, carregando = false,
        carregandoAuditoria = false,
        situacao = '', tituloCustom = '', nomesvisiveis = true, mostrarPareceres = true,
        embutido = false, resumoNoTopo = false, acoes, topo, extras, rodape, aoFechar = () => {}, aoErro }: {
        config: ConfigApp;
        resultado?: Resultado | null;
        historico?: Historico | null;
        /** Trilha de auditoria (§10): `null` quando a tela não a carrega (sem `view`). */
        auditoria?: AuditoriaLinha[] | null;
        carregandoAuditoria?: boolean;
        carregando?: boolean;
        /** Rótulo da situação na tela que abriu o detalhe. */
        situacao?: string;
        /** Título do registro quando a tela tem um rótulo próprio (Caixa). */
        tituloCustom?: string;
        /** `false` na Caixa: quem só respondeu não vê os nomes das etapas (§11). */
        nomesvisiveis?: boolean;
        /** `false` na Caixa: a modalidade não expõe pareceres ao respondente. */
        mostrarPareceres?: boolean;
        /** Monta só o conteúdo, dentro do painel que a tela já tem aberto. */
        embutido?: boolean;
        /** Ações da tela no topo do conteúdo (CSV, impressão). */
        acoes?: Snippet;
        /** Bloco da tela logo depois das ações e antes dos cards de identificação. */
        topo?: Snippet;
        /**
         * O `topo` já traz a identificação, o conteúdo e os pareceres do registro
         * (Relatório de lista de presença): os cards, a seção da modalidade e os
         * pareceres não são repetidos.
         */
        resumoNoTopo?: boolean;
        /** Blocos próprios da tela antes do fluxo (KPIs do relatório). */
        extras?: Snippet;
        /** Bloco próprio da tela no fim (registrar parecer). */
        rodape?: Snippet;
        aoFechar?: () => void;
        aoErro?: (mensagem: string) => void;
    } = $props();

    let painel: HTMLElement | null = $state(null);
    // Foco entra no painel ao abrir; o retorno ao gatilho é da tela que o abriu (§17).
    $effect(() => {
        painel?.focus();
    });

    let modalidade = $derived<Modalidade>((resultado?.enquete.modalidade ?? 'enquete') as Modalidade);
    let ehDiario = $derived(modalidade === 'diario' || resultado?.lista?.lista?.diario === true);
    let ehLista = $derived(modalidade === 'lista_presenca');
    let ehRotina = $derived(modalidade === 'rotina');
    // O Relatório de enquetes (`relatorio_detalhar`) manda o **nome** da
    // modalidade de enquete, não o slug do fluxo: o que não é informe, aviso,
    // lista nem diário continua sendo enquete e mostra perguntas e respostas.
    let ehEnquete = $derived(!ehDiario && !ehLista && !ehRotina && modalidade !== 'informe'
        && modalidade !== 'publicacao');
    // Detalhes no drawer (Caixa, Análise e Arquivo) da lista de presença, do
    // formulário, do aviso e da enquete: os cards de identificação, o mapa do fluxo e
    // a trilha de auditoria.
    // O detalhe embutido do Relatório e os dos diários seguem completos.
    let somenteFluxo = $derived(!embutido && !ehDiario && !ehRotina
        && (ehLista || ehEnquete || modalidade === 'informe' || modalidade === 'publicacao'));
    let rotuloTipo = $derived(ehRotina ? 'Diário de rotina' : ehDiario ? 'Diário de instrução'
        : ehLista ? 'Lista de presença'
            : modalidade === 'informe' ? 'Formulário'
                : modalidade === 'publicacao' ? 'Aviso' : 'Enquete');
    let titulo = $derived(tituloCustom || historico?.enquete.name || resultado?.enquete.name || 'Detalhes');
    /** Título do registro como as telas o mostram (o mesmo do cabeçalho). */
    let tituloRegistro = $derived(resultado?.enquete.title || resultado?.enquete.name || '');
    /**
     * O card de Título só entra quando o cabeçalho não repete o mesmo valor.
     * No drawer da Caixa, da Análise e do Arquivo o h2 já é o título; no
     * Relatório embutido não há cabeçalho aqui, então o card continua.
     */
    let mostrarTituloCard = $derived(embutido || tituloRegistro !== titulo);
    let arquivadapor = $derived(resultado?.arquivadapor || resultado?.enquete.arquivadapor || '');
    let etapas = $derived(resultado?.etapas ?? []);
    let etapaatual = $derived(resultado?.etapaatual ?? null);
    let pareceres = $derived(resultado?.pareceres ?? []);
    let anonima = $derived(resultado?.anonima ?? resultado?.enquete.anonima ?? false);
    // Filtro da lista de presença no detalhe (Arquivo, Relatório e Caixa): P, A ou ambos.
    let filtroPresencaLista = $state<'todos' | 'P' | 'A'>('todos');

    /** Percentual inteiro de um item sobre o total da pergunta. */
    function percentual(total: number, base: number): number {
        return base > 0 ? Math.round((total / base) * 100) : 0;
    }

    /** No Likert o rótulo da escala leva o peso, como no Relatório de enquetes (§1). */
    function rotuloFatia(item: { rotulo: string; peso?: number }): string {
        return item.peso ? `${item.rotulo} (peso ${item.peso})` : item.rotulo;
    }

    function fatiasDaPergunta(pergunta: Pergunta): Fatia[] {
        return pergunta.distribuicao
            .filter((item) => item.total > 0)
            .map((item, indice) => ({
                id: indice,
                rotulo: rotuloFatia(item),
                total: item.total,
                detalhe: {
                    Total: item.total,
                    Percentual: percentual(item.total, pergunta.total),
                },
            }));
    }

    function barrasDaPergunta(pergunta: Pergunta): Barra[] {
        return pergunta.distribuicao.map((item, indice) => ({
            id: indice,
            rotulo: rotuloFatia(item),
            valor: item.total,
            detalhe: {
                Valor: item.rotulo,
                Total: item.total,
                Percentual: percentual(item.total, pergunta.total),
            },
        }));
    }

    /** Nome do tipo de pergunta, como no Relatório de enquetes. */
    function rotuloTipoPergunta(tipo: string): string {
        const rotulos: Record<string, string> = {
            curta: 'Resposta curta',
            longa: 'Resposta longa',
            alternativas5: 'Alternativas',
            numerica: 'Numérica',
            escala10: 'Escala 0–10',
            likert5: 'Escala Likert',
        };
        return rotulos[tipo] ?? tipo;
    }
</script>

{#snippet conteudo()}
    {@render acoes?.()}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if resultado}
        {@render topo?.()}
        <!-- Identificação no padrão único de todos os detalhes (§12). O criador, a
             data de envio, a etapa atual e os participantes ficam só no mapa do
             fluxo logo abaixo: a lista de usuários e a de participantes repetiam
             cada um desses campos. -->
        {#if !resumoNoTopo}
        <DetalheCards cards={[
            ...(mostrarTituloCard
                ? [{ rotulo: 'Título', valor: tituloRegistro }]
                : []),
            // Remetente num card, com a data do envio na nota. Na Caixa
            // (`nomesvisiveis` falso) quem só respondeu não vê o nome.
            ...(nomesvisiveis
                ? [{
                    rotulo: 'Encaminhado por',
                    valor: resultado.enquete.criadopor || SEM_DATA,
                    nota: resultado.enquete.timecreated ? dataHora(resultado.enquete.timecreated) : SEM_DATA,
                }]
                : []),
            { rotulo: 'Tipo', valor: rotuloTipo },
            { rotulo: 'Situação', valor: situacao || SEM_DATA },
            ...(resultado.enquete.arquivadaem
                ? [{
                    rotulo: 'Arquivada por',
                    valor: arquivadapor || SEM_DATA,
                    nota: dataHora(resultado.enquete.arquivadaem),
                }]
                : []),
        ]} />
        {/if}

        <!-- No drawer da lista, do formulário, do aviso e da enquete ficam só os cards,
             o mapa do fluxo e a trilha: os dados da modalidade saem (`somenteFluxo`). -->
        {#if !somenteFluxo}
        {@render extras?.()}

        <!-- Dados do registro: o que a modalidade acrescenta antes do fluxo. Cada
             bloco abaixo tem o divisor acima, no desenho do modal (§12). -->
        {#if resultado.enquete.semfluxo}
            <!-- Fora do fluxo (§11, marcação da modalidade de fluxo): quem
                 encaminhou é a origem e o acompanhante recebe o registro na caixa
                 de saída; a fila de análise segue normal. Vale para as cinco
                 modalidades. -->
            <hr class="gs-detalhe-divisor" />
            <section aria-labelledby="gs-detalhe-forafluxo-titulo">
                <h4 id="gs-detalhe-forafluxo-titulo" class="sys-cartao-titulo">Acompanhamento</h4>
                <dl class="gs-relatorio-respostas">
                    <dt>Encaminhamento</dt>
                    <dd>Fora do fluxo (acompanhamento transferido)</dd>
                    <dt>Origem</dt>
                    <dd>{resultado.enquete.criadopor || SEM_DATA}</dd>
                    <dt>Acompanhado por</dt>
                    <dd>{resultado.enquete.acompanhante || SEM_DATA}</dd>
                </dl>
            </section>
        {/if}
        {#if modalidade === 'informe'}
            <!-- Formulário: sem título de bloco nem "Sem anexo" — o bloco só aparece
                 com anexo, reenvio ou campos preenchidos. -->
            {#if resultado.arquivo || (resultado.informacoes ?? 0) > 0 || (resultado.recebidas ?? 0) > 0
                || (resultado.informecampos ?? []).length > 0}
            <hr class="gs-detalhe-divisor" />
            <section aria-label="Campos do formulário">
                {#if resultado.arquivo}
                    <p>
                        <a class="sys-botao sys-botao-contorno sys-botao-sm" href={resultado.arquivo.url}>
                            Abrir {resultado.arquivo.nome}
                        </a>
                    </p>
                {/if}
                {#if (resultado.informacoes ?? 0) > 0}
                    <p class="sys-muted">
                        Reenviado: {resultado.informacoes}
                        {resultado.informacoes === 1 ? 'informação acrescentada' : 'informações acrescentadas'}.
                    </p>
                {/if}
                {#if (resultado.recebidas ?? 0) > 0}
                    <p class="sys-muted">
                        Recebido por reenvio: {resultado.recebidas}
                        {resultado.recebidas === 1 ? 'informação endereçada a você' : 'informações endereçadas a você'}.
                    </p>
                {/if}
                {#if (resultado.informecampos ?? []).length > 0}
                    <!-- As colunas da modalidade com os valores preenchidos: o upload
                         vira link para o pluginfile e a data sai em dd/mm/aaaa. -->
                    {#each [...new Set((resultado.informecampos ?? []).map((campo) => campo.coluna ?? ''))] as coluna (coluna)}
                        {#if coluna}
                            <h5>{coluna}</h5>
                        {/if}
                        <dl class="gs-relatorio-respostas">
                            {#each (resultado.informecampos ?? []).filter((campo) => (campo.coluna ?? '') === coluna) as campo (campo.ordem)}
                                <dt>{campo.nome}{#if campo.preenchidopor} <span class="sys-muted">· preenchido por {campo.preenchidopor}</span>{/if}</dt>
                                <dd>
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
                        </dl>
                    {/each}
                {/if}
            </section>
            {/if}
        {:else if modalidade === 'publicacao'}
            <!-- Aviso: o bloco só aparece com texto ou slot preenchido; sem
                 conteúdo não há título nem mensagem de vazio. -->
            {#if resultado.texto || (resultado.campos ?? []).length > 0}
                <hr class="gs-detalhe-divisor" />
                <section aria-labelledby="gs-detalhe-conteudo-titulo">
                    <h4 id="gs-detalhe-conteudo-titulo" class="sys-cartao-titulo">Conteúdo publicado</h4>
                    {#if resultado.texto}
                        <p class="gs-relatorio-texto">{resultado.texto}</p>
                    {/if}
                    {#if (resultado.campos ?? []).length > 0}
                        <dl class="gs-relatorio-respostas">
                            {#each resultado.campos ?? [] as campo (campo.indice)}
                                <dt>{campo.rotulo}</dt>
                                <dd>{campo.valor || SEM_DATA}</dd>
                            {/each}
                        </dl>
                    {/if}
                </section>
            {/if}
        {:else if resumoNoTopo}
            <!-- Identificação, eventos e presenças já estão no bloco do topo. -->
        {:else if ehRotina}
            <!-- Diário de rotina: curso acadêmico e os registros (§11). -->
            <hr class="gs-detalhe-divisor" />
            <section aria-labelledby="gs-detalhe-rotina-titulo">
                <h4 id="gs-detalhe-rotina-titulo" class="sys-cartao-titulo">Diário de rotina</h4>
                <dl class="gs-relatorio-respostas">
                    <dt>Curso acadêmico</dt>
                    <dd>{resultado.rotina?.cursonome || SEM_DATA}</dd>
                </dl>
                <RegistrosRotina registros={resultado.rotina?.registros ?? []} dias={resultado.rotina?.dias ?? []} />
            </section>
        {:else if ehLista || ehDiario}
            <hr class="gs-detalhe-divisor" />
            <section aria-labelledby="gs-detalhe-lista-titulo">
                <!-- Diário de instrução: mesma modalidade da lista, com fatos
                     observados e a observação de cada estudante. -->
                <h4 id="gs-detalhe-lista-titulo" class="sys-cartao-titulo">{rotuloTipo}</h4>
                {#if resultado.lista?.lista}
                    <dl class="gs-relatorio-respostas">
                        {#if !ehDiario}
                            <dt>Projeto pedagógico</dt>
                            <dd>{resultado.lista.lista.projetonome || SEM_DATA}</dd>
                        {/if}
                        <dt>Curso</dt>
                        <dd>{resultado.lista.lista.cursonome || SEM_DATA}</dd>
                        {#if !ehDiario}
                            <dt>Tempo limite</dt>
                            <dd>{resultado.lista.lista.tempo_limite} minuto(s)</dd>
                            <dt>Acesso irregular (fora do prazo)</dt>
                            <dd>{resultado.lista.lista.acessoirregular ? 'Sim' : 'Não'}</dd>
                            <dt>Presença de turma (sem subturma)</dt>
                            <dd>{resultado.lista.lista.presencadeturma ? 'Sim' : 'Não'}</dd>
                            <dt>Reprogramação</dt>
                            <dd>{resultado.lista.lista.reprogramacao
                                ? `Sim — ${resultado.lista.lista.unidadereprogramadanome || SEM_DATA}`
                                : 'Não'}</dd>
                            <!-- O parecer e a data da assinatura já estão em Pareceres e na
                                 etapa do docente no Mapa do fluxo: só aparecem aqui quando a
                                 tela não mostra os pareceres (Caixa). -->
                            <dt>Docente designado (assinatura)</dt>
                            <dd>{resultado.lista.lista.docenteausente
                                ? 'Docente ausente'
                                : (resultado.lista.lista.docentenome || SEM_DATA)}</dd>
                            {#if !mostrarPareceres && resultado.lista.lista.assinatura?.parecer}
                                <dt>Parecer da assinatura</dt>
                                <dd>{resultado.lista.lista.assinatura.parecer}</dd>
                            {/if}
                            {#if !mostrarPareceres && resultado.lista.lista.assinatura?.data}
                                <dt>Assinado em</dt>
                                <dd>{data(resultado.lista.lista.assinatura.data)}</dd>
                            {/if}
                        {/if}
                        <dt>Observações</dt>
                        <dd>{resultado.lista.lista.observacoes || SEM_DATA}</dd>
                        {#if ehDiario && resultado.lista.lista.assinatura}
                            <!-- O diário não tem etapa de docente designado: quem assina é
                                 o responsável pela 1.ª etapa do fluxo (§11). -->
                            <dt>Assinatura (1.ª etapa)</dt>
                            <dd>{resultado.lista.lista.assinatura.docentenome || SEM_DATA}</dd>
                            {#if resultado.lista.lista.assinatura.parecer}
                                <dt>Parecer da assinatura</dt>
                                <dd>{resultado.lista.lista.assinatura.parecer}</dd>
                            {/if}
                            {#if resultado.lista.lista.assinatura.data}
                                <dt>Assinado em</dt>
                                <dd>{data(resultado.lista.lista.assinatura.data)}</dd>
                            {/if}
                        {/if}
                    </dl>
                {/if}
                <hr class="gs-detalhe-divisor" />
                <h4 class="sys-cartao-titulo">Eventos</h4>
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
                {#if ehDiario}
                    <!-- O diário registra ementas, conteúdos curriculares e
                         metodologias didáticas, além dos fatos observados. -->
                    <hr class="gs-detalhe-divisor" />
                    <h4 class="sys-cartao-titulo">Ementas</h4>
                    {#if (resultado.lista?.lista?.ementas ?? []).length === 0}
                        <p class="sys-muted">Nenhuma ementa registrada.</p>
                    {:else}
                        <ul class="gs-lista-simples">
                            {#each resultado.lista?.lista?.ementas ?? [] as ementa (ementa.id)}
                                <li>{ementa.nome}</li>
                            {/each}
                        </ul>
                    {/if}
                    <hr class="gs-detalhe-divisor" />
                    <h4 class="sys-cartao-titulo">Conteúdos curriculares</h4>
                    {#if (resultado.lista?.lista?.conteudos ?? []).length === 0}
                        <p class="sys-muted">Nenhum conteúdo curricular registrado.</p>
                    {:else}
                        <ul class="gs-lista-simples">
                            {#each resultado.lista?.lista?.conteudos ?? [] as conteudo (conteudo.id)}
                                <li>{conteudo.nome}</li>
                            {/each}
                        </ul>
                    {/if}
                    <hr class="gs-detalhe-divisor" />
                    <h4 class="sys-cartao-titulo">Metodologias didáticas</h4>
                    {#if (resultado.lista?.lista?.metodologias ?? []).length === 0}
                        <p class="sys-muted">Nenhuma metodologia registrada.</p>
                    {:else}
                        <ul class="gs-lista-simples">
                            {#each resultado.lista?.lista?.metodologias ?? [] as metodologia (metodologia.id)}
                                <li>{metodologia.nome}{metodologia.sigla ? ` (${metodologia.sigla})` : ''}</li>
                            {/each}
                        </ul>
                    {/if}
                    <hr class="gs-detalhe-divisor" />
                    <h4 class="sys-cartao-titulo">Fatos observados</h4>
                    {#if (resultado.lista?.lista?.fatos ?? []).length === 0}
                        <p class="sys-muted">Nenhum fato observado registrado.</p>
                    {:else}
                        <ul class="gs-lista-simples">
                            {#each resultado.lista?.lista?.fatos ?? [] as fato (fato.id)}
                                <li>{rotuloLegenda(fato.sigla, fato.name)}</li>
                            {/each}
                        </ul>
                    {/if}
                    <hr class="gs-detalhe-divisor" />
                    <h4 class="sys-cartao-titulo">Discentes</h4>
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
                                            rotuloLegenda(aluno.fatosiglas?.[indice], nome)).join(', ')}</span>
                                    {/if}
                                </li>
                            {/each}
                        </ul>
                    {/if}
                {:else}
                    {@const alunosVisiveis = (resultado.lista?.alunos ?? []).filter(
                        (aluno) => filtroPresencaLista === 'todos' || aluno.presenca === filtroPresencaLista,
                    )}
                    <hr class="gs-detalhe-divisor" />
                    <h4 class="sys-cartao-titulo">Presenças</h4>
                    <label class="sys-label" for="gs-detalhe-filtro-presenca">Filtrar por presença</label>
                    <select id="gs-detalhe-filtro-presenca" class="sys-selecao sys-selecao-sm"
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
                                    {rotuloLegenda(aluno.motivosigla, aluno.motivo)
                                        ? ` · ${rotuloLegenda(aluno.motivosigla, aluno.motivo)}`
                                        : ''}
                                    {#if aluno.observacao}
                                        <span class="sys-muted"> — {aluno.observacao}</span>
                                    {/if}
                                </li>
                            {/each}
                        </ul>
                    {/if}
                {/if}
            </section>
        {:else}
            <!-- Enquete: sem o bloco de período, modo e resposta no detalhe. -->
        {/if}
        {/if}

        <!-- Mapa do fluxo, check-list e trilha de auditoria: cada um no seu
             accordion (AcordeaoDetalhe, fechado), em todos os detalhes. -->
        <hr class="gs-detalhe-divisor" />
        <MapaFluxo id="gs-detalhe-mapa" acordeao
            formato="tabela"
            passos={passosDoFluxo({
                timecreated: resultado.enquete.timecreated ?? 0,
                criadopor: resultado.enquete.criadopor ?? '',
                etapas,
                etapaatual,
                nomesvisiveis,
            })}
            descricao="Da criação às etapas de análise e arquivamento, com o responsável de cada uma."
            vazio="A enquete ainda não foi encaminhada: as etapas nascem das tarefas do tipo de enquete." />

        <!-- Conteúdo da modalidade que o fluxo carrega junto do registro. -->
        {#if !somenteFluxo && (modalidade === 'informe' || modalidade === 'publicacao')}
            <hr class="gs-detalhe-divisor" />
            <AcordeaoDetalhe id="gs-detalhe-checklist" titulo="Check-list">
                <!-- A check-list fecha na análise: aqui ela é somente leitura (§11). -->
                <ChecklistInforme {config} enqueteid={resultado.enquete.id}
                    itens={resultado.checklist ?? []} podeMarcar={false}
                    aoErro={(mensagem) => aoErro?.(mensagem)}
                    aoAtualizar={() => {}} />
            </AcordeaoDetalhe>
        {/if}

        {#if !somenteFluxo && ehEnquete && (resultado.perguntas?.length ?? 0) > 0}
            <hr class="gs-detalhe-divisor" />
            <section aria-labelledby="gs-detalhe-perguntas-titulo">
                <h4 id="gs-detalhe-perguntas-titulo" class="sys-cartao-titulo">Respostas por pergunta</h4>
                {#each resultado.perguntas ?? [] as pergunta, indice (pergunta.ordem)}
                    <!-- Cada pergunta é um accordion: o gráfico abre só quando o analista quer.
                         Os rótulos ficam fora da lista, então a numeração é a posição. -->
                    <details class="gs-resposta">
                        <summary>
                            <span>{indice + 1}. {pergunta.enunciado}</span>
                            <span class="gs-relatorio-meta">
                                <Selo tom="neutro" tamanho="sm">{rotuloTipoPergunta(pergunta.tipo)}</Selo>
                                {pergunta.total}
                                {pergunta.total === 1 ? 'resposta' : 'respostas'}
                                {#if pergunta.media !== null}· média {pergunta.media}{/if}
                            </span>
                        </summary>
                        {#if pergunta.tipo === 'curta' || pergunta.tipo === 'longa'}
                            {#if pergunta.textos.length > 0}
                                <ul class="gs-lista-simples">
                                    {#each pergunta.textos as texto, indice (indice)}
                                        <li>
                                            <p>{texto.resposta}</p>
                                            <p class="gs-relatorio-meta">
                                                {texto.respondente ? `${texto.respondente} · ` : ''}{dataHora(texto.timecreated)}
                                            </p>
                                        </li>
                                    {/each}
                                </ul>
                            {:else}
                                <p class="sys-muted">Sem respostas para esta pergunta.</p>
                            {/if}
                        {:else if pergunta.tipo === 'alternativas5' || pergunta.tipo === 'likert5'}
                            <PieChart fatias={fatiasDaPergunta(pergunta)}
                                centroTitulo={String(pergunta.total)} centroSubtitulo="respostas"
                                ariaLabel={`Distribuição: ${pergunta.enunciado}`} />
                        {:else}
                            <BarChart barras={barrasDaPergunta(pergunta)}
                                ariaLabel={`Distribuição dos valores: ${pergunta.enunciado}`} />
                        {/if}
                        {#if pergunta.distribuicao.length > 0}
                            <dl class="gs-relatorio-respostas">
                                {#each pergunta.distribuicao as item (item.rotulo)}
                                    <dt>{rotuloFatia(item)}</dt>
                                    <dd>{item.total} ({percentual(item.total, pergunta.total)}%)</dd>
                                {/each}
                            </dl>
                        {/if}
                    </details>
                {/each}
            </section>
        {/if}

        {#if !somenteFluxo && (ehEnquete || resultado.natureza === 'enquete') && resultado.respostas}
            <hr class="gs-detalhe-divisor" />
            <section aria-labelledby="gs-detalhe-respostas-titulo">
                <h4 id="gs-detalhe-respostas-titulo" class="sys-cartao-titulo">
                    Respostas{#if resultado.natureza === 'enquete'} ({resultado.respostas.length} de {resultado.destinatarios ?? 0} destinatários){/if}
                </h4>
                {#if anonima}
                    <!-- Anônima: as respostas aparecem, sem identificar quem respondeu (§10). -->
                    <p class="sys-muted">Enquete anônima: as respostas aparecem sem identificar o respondente.</p>
                {/if}
                {#if resultado.respostas.length === 0}
                    <p class="sys-muted">Nenhuma resposta registrada.</p>
                {:else}
                    {#each resultado.respostas as resposta (resposta.id)}
                        <details class="gs-resposta">
                            <summary>
                                <span class="gs-relatorio-meta">
                                    {anonima ? 'Respondente anônimo' : resposta.usuario}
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

        <!-- Com `resumoNoTopo` os pareceres já estão no bloco do topo (Relatório de
             lista de presença): o bloco não se repete aqui. -->
        {#if mostrarPareceres && !resumoNoTopo && !somenteFluxo}
            <hr class="gs-detalhe-divisor" />
            <PareceresFluxo id="gs-detalhe-pareceres" {pareceres} />
        {/if}

        <!-- Sem histórico de movimentações em nenhuma modalidade: o fluxo já está
             no mapa/tabela do fluxo acima, e a trilha de auditoria fica abaixo. -->

        {#if auditoria !== null}
            <hr class="gs-detalhe-divisor" />
            <AcordeaoDetalhe id="gs-detalhe-auditoria" titulo="Trilha de auditoria">
                {#if carregandoAuditoria}
                    <p class="sys-muted" role="status" aria-busy="true">Carregando histórico…</p>
                {:else if auditoria.length === 0}
                    <p class="sys-muted">Nenhum registro de auditoria para este item.</p>
                {:else}
                    <AuditoriaLista registros={auditoria} />
                {/if}
                <p class="sys-muted">Cada registro é encadeado ao anterior por SHA-256.</p>
            </AcordeaoDetalhe>
        {/if}

        {@render rodape?.()}
    {/if}
{/snippet}

{#if embutido}
    {@render conteudo()}
{:else}
    <div class="sys-painel-direita" role="dialog" aria-labelledby="gs-detalhe-titulo" tabindex="-1"
        bind:this={painel}>
        <div class="sys-painel-cabecalho">
            <div class="sys-faixa-escura">
                <h2 id="gs-detalhe-titulo">{titulo}</h2>
                <p class="sys-muted">{linhaSecundaria(titulo, resultado?.enquete.title ?? '', rotuloTipo)}</p>
            </div>
            <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={aoFechar}>Fechar</button>
        </div>
        <div class="sys-painel-corpo gs-detalhe gs-relatorio">
            {@render conteudo()}
        </div>
    </div>
{/if}

<style>
    /* Separador dos blocos: o mesmo do modal de Análise e de Arquivo. */
    .gs-detalhe-divisor {
        width: 100%;
        margin: 0.25rem 0;
        border: 0;
        border-top: 1px solid var(--color-base-300);
        opacity: 1;
    }
    .gs-lista-simples {
        list-style: none;
        margin: 0 0 0.6rem;
        padding: 0;
        display: grid;
        gap: 0.25rem;
    }
    .gs-relatorio-texto {
        margin: 0;
        padding: 0.6rem 0.75rem;
        background: var(--sys-fundo-subtil);
        border-left: 3px solid var(--sys-acento);
        border-radius: var(--sys-raio);
        white-space: pre-wrap;
    }
    /* Accordion das perguntas e das respostas: cabeçalho com o enunciado e os números. */
    .gs-resposta {
        margin: 0 0 0.6rem;
        padding: 0.5rem 0.65rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
    }
    .gs-resposta summary {
        cursor: pointer;
        display: grid;
        gap: 0.15rem;
    }
    .gs-resposta[open] summary {
        margin-bottom: 0.5rem;
    }
</style>
