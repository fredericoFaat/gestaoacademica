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

    // Filtro da lista de presença: presentes, ausentes ou ambos (§17).
    let filtroPresencaLista = $state<'todos' | 'P' | 'A'>('todos');

    // Lista de presença (não o diário legado gravado com a mesma modalidade).
    const ehListaPura = (atual: ResultadoModalFluxo): boolean =>
        atual.enquete.modalidade === 'lista_presenca' && atual.lista?.lista?.diario !== true;
    // Diário de instrução, inclusive o legado gravado com a modalidade da lista.
    const ehDiario = (atual: ResultadoModalFluxo): boolean =>
        atual.enquete.modalidade === 'diario' || atual.lista?.lista?.diario === true;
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
        {#snippet checklistDoFluxo(atual: ResultadoModalFluxo)}
            <!-- Check-list do informe e do aviso: quem marca é o responsável
                 pela etapa de análise atual (§11). -->
            <section aria-labelledby="gs-analise-checklist-titulo">
                <!-- No formulário, os títulos dos blocos seguem o de Reenvios
                     (sys-cartao-titulo), para os três terem o mesmo tamanho e fonte. -->
                <h4 id="gs-analise-checklist-titulo"
                    class="sys-cartao-titulo">Check-list</h4>
                <ChecklistInforme {config} enqueteid={atual.enquete.id}
                    itens={atual.checklist ?? []} podeMarcar={atual.podechecklist ?? false}
                    vistoAnterior={atual.enquete.modalidade === 'informe' ? atual.vistoanterior : null}
                    tabela={atual.enquete.modalidade === 'informe' || atual.enquete.modalidade === 'publicacao'}
                    aoErro={(mensagem) => aoErro(mensagem)}
                    aoAtualizar={(itens) => {
                        // O modal é a fonte da tela: a marcação vai para o resultado aberto.
                        aoChecklist?.(itens);
                    }} />
            </section>
        {/snippet}

        {#if temChecklist}
            {@render checklistDoFluxo(resultado)}
            <hr class="gs-analise-divisor" />
        {/if}
        {#if resultado.enquete.modalidade === 'informe' && informacoes}
            <!-- Formulário: os Reenvios (acréscimo de informações, §11) logo depois
                 da check-list e antes dos pareceres; só a Análise passa o bloco. -->
            {@render informacoes()}
            <hr class="gs-analise-divisor" />
        {/if}
        <!-- Pareceres com as ações da etapa (parecer, conclusão ou arquivamento) no
             fim do bloco. -->
        <section class="gs-parecer" aria-labelledby="gs-parecer-titulo">
            <h4 id="gs-parecer-titulo"
                class="sys-cartao-titulo">Pareceres</h4>
            {#if resultado.pareceres.length === 0}
                <p class="sys-muted">Nenhum parecer registrado.</p>
            {:else}
                {#each resultado.pareceres as parecer, indice (indice)}
                    <article class="gs-parecer-texto">
                        <p class="gs-relatorio-meta">{parecer.usuario} · {dataHora(parecer.timemodified)}</p>
                        <p>{parecer.parecer}</p>
                    </article>
                {/each}
            {/if}
            <!-- Ações da etapa (parecer, conclusão ou arquivamento): de quem monta o modal. -->
            {@render acoes?.()}
        </section>

        <!-- Demais informações: dados do registro e o conteúdo da modalidade. -->
        <hr class="gs-analise-divisor" />
        <section aria-labelledby="gs-modal-dados-titulo">
            <h4 id="gs-modal-dados-titulo" class="sys-cartao-titulo">Informações do registro</h4>
            {@render dadosRegistro()}
        </section>

        {#if resultado.enquete.modalidade === 'rotina'}
            <!-- Diário de rotina: o conteúdo são os registros (§11), num bloco
                 separado como os do formulário. -->
            <hr class="gs-analise-divisor" />
            <section aria-labelledby="gs-resultado-titulo">
                <h4 id="gs-resultado-titulo" class="sys-cartao-titulo">Registros</h4>
                <RegistrosRotina registros={resultado.rotina?.registros ?? []} />
            </section>
        {:else if resultado.enquete.modalidade === 'lista_presenca'
            || resultado.enquete.modalidade === 'diario'}
            {@const diario = resultado.enquete.modalidade === 'diario'
                || resultado.lista?.lista?.diario === true}
            <section aria-labelledby="gs-resultado-titulo">
                <!-- O diário de instrução é a mesma modalidade da lista: sem
                     presença P/A, o conteúdo é a observação e os fatos. -->
                <hr class="gs-analise-divisor" />
                <h4 id="gs-resultado-titulo" class="sys-cartao-titulo">Eventos</h4>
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
                {#if diario}
                    <!-- O diário registra ementas, conteúdos curriculares e
                         metodologias didáticas, além dos fatos observados. -->
                    <hr class="gs-analise-divisor" />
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
                    <hr class="gs-analise-divisor" />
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
                    <hr class="gs-analise-divisor" />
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
                    <hr class="gs-analise-divisor" />
                    <h4 class="sys-cartao-titulo">Fatos observados</h4>
                    {#if (resultado.lista?.lista?.fatos ?? []).length === 0}
                        <p class="sys-muted">Nenhum fato observado registrado.</p>
                    {:else}
                        <ul class="gs-lista-simples">
                            {#each resultado.lista?.lista?.fatos ?? [] as fato (fato.id)}
                                <li>{fato.sigla ? `${fato.sigla} · ` : ''}{fato.name}</li>
                            {/each}
                        </ul>
                    {/if}
                    <hr class="gs-analise-divisor" />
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
                                            aluno.fatosiglas?.[indice]
                                                ? `${nome} (${aluno.fatosiglas?.[indice]})`
                                                : nome).join(', ')}</span>
                                    {/if}
                                </li>
                            {/each}
                        </ul>
                    {/if}
                {:else}
                    {@const alunosVisiveis = (resultado.lista?.alunos ?? []).filter(
                        (aluno) => filtroPresencaLista === 'todos' || aluno.presenca === filtroPresencaLista,
                    )}
                    <hr class="gs-analise-divisor" />
                    <h4 class="sys-cartao-titulo">Presenças</h4>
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
                {/if}
            </section>
        {:else if resultado.enquete.modalidade === 'informe'}
            <!-- Formulário: a troca de informações (Reenvios) vem logo depois dos pareceres. -->
        {:else if resultado.enquete.modalidade === 'publicacao'}
            <!-- Aviso: o texto e os dados já estão em "Informações do registro". -->
        {:else}
        <hr class="gs-analise-divisor" />
        <section aria-labelledby="gs-resultado-titulo">
            <h4 id="gs-resultado-titulo" class="sys-cartao-titulo">Resultados</h4>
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

        {#if conclusao}
            <!-- Conclusão da etapa no fim do modal: depois de ler tudo (§11). O
                 separador acima do botão vem com ele, no snippet de quem monta. -->
            {@render conclusao()}
        {/if}
    {/if}

<style>
    /* Separador horizontal dos blocos do modal. */
    .gs-analise-divisor {
        width: 100%;
        margin: 0.25rem 0;
        border: 0;
        border-top: 1px solid var(--color-base-300);
        opacity: 1;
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
    .gs-parecer-texto {
        white-space: pre-wrap;
        margin: 0;
    }
</style>
