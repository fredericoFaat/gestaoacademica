<script lang="ts">
    import { textoArquivado } from '../lib/arquivado';
    import Selo from '../lib/ui/Selo.svelte';
    import ReprogramacaoEvento from '../lib/ReprogramacaoEvento.svelte';
    import { tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import AuditoriaLista from '../lib/AuditoriaLista.svelte';
    import AcordeaoDetalhe from '../lib/detalhe/AcordeaoDetalhe.svelte';
    import ChecklistInforme from '../lib/ChecklistInforme.svelte';
    import { rotulosModalidades } from '../lib/modalidades';
    import MapaFluxo from '../lib/MapaFluxo.svelte';
    import { passosDoFluxo, rotuloTipoEtapa } from '../lib/fluxo';
    import type {
        Auditoria,
        DetalheCompetencia,
        DetalheEnquete,
        DetalheModalidadeInforme,
        DetalheEspecialidade,
        DetalheEstrutura,
        DetalheListaPresenca,
        DetalheProgramacao,
        DetalhePublicacao,
        DetalheRegistro,
        EntidadeCompetencia,
        EntidadeEnquete,
        EntidadeEspecialidade,
        EntidadeEstrutura,
        EntidadeInforme,
        EntidadeListaPresenca,
        EntidadeProgramacao,
        EntidadePublicacao,
        TipoCadastro,
        TipoFluxo,
    } from '../lib/types';
    import { dataDoCalendario, SEM_DATA, dataCurta, dataHora as data } from '../lib/datas';
    import { rotuloPerfis } from '../lib/publicacao';
    import { rotulosPerfis } from '../lib/perfis';
    import Alerta from '../lib/ui/Alerta.svelte';
    import { rotuloLegenda } from '../lib/legendas';

    // Somente leitura (§12): recebe o resumo, busca o detalhe e não repassa ações de edição/exclusão.
    type Resumo = { id: number; name?: string; usuario?: string };
    let {
        config,
        tipo,
        entidade,
        enquete,
        informe,
        especialidade,
        competencia,
        programacao,
        publicacao,
        listapresenca,
        registro,
        aoFechar,
    }: {
        config: ConfigApp;
        tipo?: TipoCadastro;
        entidade?: EntidadeEstrutura;
        /** Tipo, modalidade ou enquete: usa a ação enquete_detalhar e campos próprios. */
        enquete?: EntidadeEnquete;
        /** Modalidade de fluxo: mesma tabela do tipo de enquete, com fila e descrição próprias. */
        informe?: EntidadeInforme;
        /** Quadro ou especialidade do fluxo de especialidades. */
        especialidade?: EntidadeEspecialidade;
        /** Tipo, competência ou perfil do fluxo de competências e perfis. */
        competencia?: EntidadeCompetencia;
        /** Agenda, modalidade de horário ou programação. */
        programacao?: EntidadeProgramacao;
        /** Tipo, modalidade ou aviso do fluxo de avisos. */
        publicacao?: EntidadePublicacao;
        /** Tipo, motivo ou lista do fluxo de listas de presença. */
        listapresenca?: EntidadeListaPresenca;
        registro: Resumo;
        aoFechar: () => void;
    } = $props();

    let painel: HTMLElement | null = $state(null);
    let detalhe = $state<DetalheRegistro | DetalheEstrutura | DetalheEnquete | DetalheModalidadeInforme
        | DetalheCompetencia | DetalheProgramacao | DetalhePublicacao | DetalheListaPresenca | null>(null);
    let erro = $state('');
    let historico = $state<Auditoria[]>([]);
    let geracao = 0;

    // Separa os três formatos para o template não misturar campos de cada entidade.
    let estrutura = $derived(entidade ? (detalhe as DetalheEstrutura | null) : null);
    let itemEnquete = $derived(enquete || (informe && informe !== 'modalidade')
        ? (detalhe as DetalheEnquete | null) : null);
    // Modalidade de informe (MINF): tabela própria, com colunas, campos e perfis.
    let itemModalidadeInforme = $derived(informe === 'modalidade'
        ? (detalhe as DetalheModalidadeInforme | null) : null);
    // Modalidade de fluxo: mora na mesma tabela do tipo de enquete, mas o
    // detalhe dele é a fila de tarefas, não as perguntas da modalidade.
    let itemTipoFluxo = $derived(informe === 'tipo' ? (detalhe as TipoFluxo | null) : null);
    let itemEspecialidade = $derived(especialidade ? (detalhe as DetalheEspecialidade | null) : null);
    let itemCompetencia = $derived(competencia ? (detalhe as DetalheCompetencia | null) : null);
    let itemProgramacao = $derived(programacao ? (detalhe as DetalheProgramacao | null) : null);
    let itemPublicacao = $derived(publicacao ? (detalhe as DetalhePublicacao | null) : null);
    let itemListaPresenca = $derived(listapresenca ? (detalhe as DetalheListaPresenca | null) : null);
    let grupo = $derived(entidade || enquete || informe || especialidade || competencia || programacao || publicacao || listapresenca
        ? null
        : (detalhe as DetalheRegistro | null));
    // Mapa do fluxo: só a enquete tem etapas; tipo e modalidade mostram a fila de tarefas.
    let passosFluxo = $derived(itemEnquete ? passosDoFluxo(itemEnquete) : []);

    // Recarrega quando o registro muda (inclusive com o drawer já aberto).
    $effect(() => {
        const id = registro.id;
        const ent = entidade;
        const t = tipo;
        const enq = enquete;
        const inf = informe;
        const esp = especialidade;
        const comp = competencia;
        const prog = programacao;
        const pub = publicacao;
        const lp = listapresenca;
        const minha = ++geracao;
        detalhe = null;
        historico = [];
        erro = '';
        void (async () => {
            // A modalidade de fluxo mora na mesma tabela do tipo de enquete: o detalhe vem de enquete_detalhar.
            const acao = lp ? 'lista_presenca_detalhar'
                : pub ? 'publicacao_detalhar'
                : prog ? 'programacao_detalhar'
                : esp ? 'especialidade_detalhar'
                : comp ? 'competencia_detalhar'
                    : inf === 'modalidade' ? 'informe_modalidade_texto_detalhar'
                        : (enq || inf) ? 'enquete_detalhar' : ent ? 'estrutura_detalhar' : 'detalhar';
            // Enquete, tipo e modalidade moram em tabelas diferentes: enviar sempre 'tipo'
            // buscava o registro na tabela do tipo e o detalhe abria outro cadastro ou
            // respondia "Tipo ou modalidade inexistente" para enquetes e modalidades.
            // O informe encaminhado (Informe_) usa a mesma `_enquete` da enquete.
            const entidadeEnqueteDetalhe = enq ?? (inf === 'informe' ? 'enquete' : 'tipo');
            const payload = lp ? { entidade: lp, id }
                : pub ? { entidade: pub, id }
                : prog ? { entidade: prog, id }
                : esp ? { entidade: esp, id }
                : comp ? { entidade: comp, id }
                    : inf === 'modalidade' ? { id }
                        : enq || inf ? { entidade: entidadeEnqueteDetalhe, id }
                        : ent ? { entidade: ent, id } : { tipo: t, id };
            const entidadeAuditoria = entidadeDaTrilha({
                listapresenca: lp, publicacao: pub, programacao: prog, competencia: comp,
                especialidade: esp, informe: inf, enquete: enq, entidade: ent, tipo: t,
            });
            const [resposta, respostaHistorico] = await Promise.all([
                operationApi<{ registro: DetalheRegistro | DetalheEstrutura | DetalheEnquete
                    | DetalheCompetencia | DetalheProgramacao | DetalhePublicacao
                    | DetalheListaPresenca }>(
                    config.apiUrl, config.sesskey, acao, payload,
                ),
                entidadeAuditoria
                    ? operationApi<{ registros: Auditoria[] }>(
                        config.apiUrl, config.sesskey, 'auditoria_listar',
                        { entidade: entidadeAuditoria, itemid: id },
                    )
                    : Promise.resolve(null),
            ]);
            if (minha !== geracao) return;
            if (resposta.ok) {
                detalhe = resposta.registro;
            } else {
                erro = resposta.error;
            }
            if (respostaHistorico?.ok) historico = respostaHistorico.registros;
            await tick();
            painel?.focus();
        })();
    });

    /**
     * Entidade única da trilha de auditoria (§10) para o registro aberto.
     *
     * A API grava o nome da tabela lógica (enquete_tipo, horario_modalidade,
     * publicacao_modalidade...) porque 'tipo', 'modalidade' e 'vinculo' existem em mais
     * de um cadastro e o histórico filtra por entidade e id. O mapa espelha
     * `auditoria::entidade()` (classes/local/auditoria.php): se um lado mudar,
     * o outro precisa mudar junto.
     */
    function entidadeDaTrilha(atual: {
        listapresenca: EntidadeListaPresenca | undefined;
        publicacao: EntidadePublicacao | undefined;
        programacao: EntidadeProgramacao | undefined;
        competencia: EntidadeCompetencia | undefined;
        especialidade: EntidadeEspecialidade | undefined;
        informe: EntidadeInforme | undefined;
        enquete: EntidadeEnquete | undefined;
        entidade: EntidadeEstrutura | undefined;
        tipo: TipoCadastro | undefined;
    }): string {
        const { listapresenca: lp, publicacao: pub, programacao: prog, competencia: comp,
            especialidade: esp, informe: inf, enquete: enq, entidade: ent, tipo: t } = atual;
        // O tipo da lista é uma modalidade de fluxo: a trilha dele é `fluxo_tipo`,
        // como a do tipo da enquete e a dos informes (§10).
        if (lp) {
            return lp === 'lista' ? 'lista_presenca' : 'fluxo_tipo';
        }
        if (pub) {
            // O tipo de aviso saiu do fluxo: a modalidade escolhe uma modalidade de fluxo,
            // cuja trilha é 'fluxo_tipo' (§10).
            return pub === 'publicacao' ? 'publicacao' : 'publicacao_modalidade';
        }
        if (prog) {
            return prog === 'modalidade' ? 'horario_modalidade' : prog;
        }
        if (comp) return comp;
        if (esp) return esp;
        // A modalidade de fluxo é da mesma tabela do tipo de enquete; o
        // informe encaminhado (Informe_) grava a entidade 'informe'.
        if (inf) {
            return inf === 'informe' ? 'informe' : (inf === 'modalidade' ? 'informe_modalidade_texto' : 'fluxo_tipo');
        }
        // O tipo da enquete é a modalidade de fluxo (mesma tabela dos informes):
        // `enquete_tipo` ficou só nas linhas antigas da trilha.
        if (enq) {
            return enq === 'enquete' ? 'enquete' : (enq === 'modalidade' ? 'enquete_modalidade' : 'fluxo_tipo');
        }
        if (ent) return ent;
        return t ?? '';
    }

    /** Rótulo do tipo do campo da modalidade de informe, no detalhe somente leitura. */
    function rotuloTipoCampo(tipo: string | undefined): string {
        const rotulos: Record<string, string> = {
            texto: 'área de texto',
            input: 'texto',
            numero: 'número',
            arquivo: 'upload',
            data: 'data',
            legenda: 'legenda',
            curricular: 'unidades, ementas e conteúdos',
            rotulo: 'rótulo (texto de apoio)',
        };
        return rotulos[tipo ?? ''] ?? 'área de texto';
    }

    /**
     * Esc fecha o detalhe (camada acima do drawer). Se um <dialog> nativo estiver
     * aberto, ele é a camada de cima e cuida do próprio Esc.
     */
    function aoTeclar(evento: KeyboardEvent): void {
        if (evento.key !== 'Escape' || document.querySelector('dialog[open]')) return;
        aoFechar();
    }

</script>

<svelte:window onkeydown={aoTeclar} />

<div class="sys-painel-direita" role="dialog" aria-labelledby="gs-detalhe-titulo" tabindex="-1" bind:this={painel}>
    <div class="sys-painel-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-detalhe-titulo">{registro.name || registro.usuario || 'Detalhes'}</h2>
        </div>
        <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={aoFechar}>Fechar</button>
    </div>

    <div class="sys-painel-corpo gs-detalhe">
        {#if erro}
            <Alerta tom="erro" papel="alert">{erro}</Alerta>
        {:else if !detalhe}
            <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
        {:else if estrutura}
            <dl>
                <dt>Título</dt>
                <dd>{estrutura.title || SEM_DATA}</dd>
                {#if estrutura.entidade !== 'acao'}
                    <dt>Descrição</dt>
                    <dd>{estrutura.description || SEM_DATA}</dd>
                {/if}
                {#if estrutura.entidade === 'setor' || estrutura.entidade === 'contexto'}
                    <dt>Sigla</dt>
                    <dd>{estrutura.sigla || SEM_DATA}</dd>
                {/if}
                {#if estrutura.entidade === 'ocupacao'}
                    <dt>Certificações</dt>
                    <dd>{(estrutura.certificacoes ?? []).length > 0
                        ? (estrutura.certificacoes ?? []).join(', ') : SEM_DATA}</dd>
                    <dt>Perfis por competências</dt>
                    <dd>{(estrutura.perfis ?? []).length > 0
                        ? (estrutura.perfis ?? []).join(', ') : SEM_DATA}</dd>
                {/if}
                {#if estrutura.entidade === 'contexto'}
                    <dt>Ocupações</dt>
                    <dd>{(estrutura.ocupacoes ?? []).length > 0
                        ? (estrutura.ocupacoes ?? []).join(', ') : SEM_DATA}</dd>
                    <dt>Competências</dt>
                    <dd>{(estrutura.competencias ?? []).length > 0
                        ? (estrutura.competencias ?? []).join(', ') : SEM_DATA}</dd>
                {/if}
                {#if estrutura.entidade !== 'acao'}
                    <dt>Arquivado</dt>
                    <dd>{textoArquivado(estrutura.arquivado)}</dd>
                {/if}
                <dt>Criado em</dt>
                <dd>{data(estrutura.timecreated)}</dd>
                <dt>Atualizado em</dt>
                <dd>{data(estrutura.timemodified)}</dd>
            </dl>
        {:else if itemEnquete}
            <dl>
                <dt>Título</dt>
                <dd>{itemEnquete.title || SEM_DATA}</dd>
                {#if itemEnquete.entidade === 'modalidade'}
                    <dt>Perfis</dt>
                    <dd>{rotulosPerfis(itemEnquete.perfis)}</dd>
                    <dt>Check-list</dt>
                    <dd>{itemEnquete.checklistnome || SEM_DATA}</dd>
                    {@const meta = itemEnquete as { cursos?: string[]; unidades?: string[]; ementas?: string[]; conteudos?: string[] }}
                    <dt>Cursos</dt>
                    <dd>{(meta.cursos ?? []).join(', ') || SEM_DATA}</dd>
                    <dt>Unidades didáticas</dt>
                    <dd>{(meta.unidades ?? []).join(', ') || SEM_DATA}</dd>
                    <dt>Ementas</dt>
                    <dd>{(meta.ementas ?? []).join(', ') || SEM_DATA}</dd>
                    <dt>Conteúdos curriculares</dt>
                    <dd>{(meta.conteudos ?? []).join(', ') || SEM_DATA}</dd>
                {/if}
                
                {#if itemEnquete.entidade === 'enquete'}
                    <dt>Unidade didática</dt>
                    <dd>{itemEnquete.unidadenome || SEM_DATA}</dd>
                    <dt>Abertura</dt>
                    <dd>{data(itemEnquete.datainicio)}</dd>
                    <dt>Encerramento</dt>
                    <dd>{data(itemEnquete.datafim)}</dd>
                    <dt>Anônima</dt>
                    <dd>{itemEnquete.anonima ? 'Sim' : 'Não'}</dd>
                {/if}
                {#if itemEnquete.entidade !== 'enquete'}
                    <dt>Arquivado</dt>
                    <dd>{textoArquivado(itemEnquete.arquivado)}</dd>
                {/if}
                <dt>Criado em</dt>
                <dd>{data(itemEnquete.timecreated)}</dd>
                <dt>Atualizado em</dt>
                <dd>{data(itemEnquete.timemodified)}</dd>
            </dl>

            {#if itemEnquete.entidade === 'enquete'}
                <MapaFluxo id="gs-mapa-fluxo" acordeao formato="tabela" passos={passosFluxo}
                    descricao="Da criação às etapas de análise e arquivamento, com o responsável de cada uma."
                    vazio="A enquete ainda não foi encaminhada: as etapas nascem das tarefas do tipo de enquete." />
            {/if}

            {#if itemTipoFluxo}
                <h3 class="gs-detalhe-titulo">Modalidades</h3>
                <p>{rotulosModalidades(itemTipoFluxo.modalidades) || SEM_DATA}</p>

                <h3 class="gs-detalhe-titulo">Tarefas do fluxo</h3>
                {#if (itemTipoFluxo.tarefas ?? []).length === 0}
                    <p class="gs-detalhe-vazio">Nenhuma tarefa definida.</p>
                {:else}
                    <ol class="gs-detalhe-membros"
                        aria-label="Tarefas da modalidade de fluxo">
                        {#each itemTipoFluxo.tarefas ?? [] as tarefa (tarefa.id ?? tarefa.ordem)}
                            <li>
                                {tarefa.ordem ? `${tarefa.ordem}. ` : ''}{rotuloTipoEtapa(tarefa.tipo)}
                                — {tarefa.usuario || `Usuário #${tarefa.userid}`}
                            </li>
                        {/each}
                    </ol>
                {/if}
            {/if}

            {#if itemEnquete.entidade === 'modalidade'}
                <h3 class="gs-detalhe-titulo">Perguntas</h3>
                {#if (itemEnquete.perguntas ?? []).length === 0}
                    <p class="gs-detalhe-vazio">Nenhuma pergunta.</p>
                {:else}
                    <ol class="gs-detalhe-perguntas" aria-label="Perguntas da modalidade">
                        {#each itemEnquete.perguntas ?? [] as pergunta, indice}
                            <li>
                                <p class="gs-detalhe-pergunta">{pergunta.enunciado}</p>
                                <p class="gs-detalhe-meta">Tipo: {pergunta.tipo}</p>
                                {#if (pergunta.alternativas ?? []).length > 0}
                                    <ul class="gs-detalhe-membros" aria-label={`Alternativas da pergunta ${indice + 1}`}>
                                        {#each pergunta.alternativas as alternativa}
                                            <li>{alternativa}</li>
                                        {/each}
                                    </ul>
                                {/if}
                            </li>
                        {/each}
                    </ol>
                {/if}
            {/if}

            {#if informe === 'informe'}
                <!-- Informe: áreas de texto da modalidade (snapshot), somente leitura. -->
                {#if (itemEnquete.campos ?? []).length > 0}
                    <h3 class="gs-detalhe-titulo">Áreas de texto</h3>
                    <p class="gs-detalhe-meta">Modalidade: {itemEnquete.modalidadetextonome || SEM_DATA}</p>
                    <dl class="gs-detalhe-campos">
                        {#each itemEnquete.campos ?? [] as campo (campo.nome)}
                            <dt>{campo.nome}</dt>
                            <dd>{campo.valor || SEM_DATA}</dd>
                        {/each}
                    </dl>
                {/if}
                <!-- Reenvios durante a análise (§11): o informe reenviado e o que
                     foi endereçado a quem abriu o detalhe. -->
                {#if (itemEnquete.informacoes ?? 0) > 0}
                    <p class="gs-detalhe-meta">
                        Reenviado: {itemEnquete.informacoes}
                        {itemEnquete.informacoes === 1 ? 'informação acrescentada' : 'informações acrescentadas'}.
                    </p>
                {/if}
                {#if (itemEnquete.recebidas ?? 0) > 0}
                    <p class="gs-detalhe-meta">
                        Recebido por reenvio: {itemEnquete.recebidas}
                        {itemEnquete.recebidas === 1 ? 'informação endereçada a você' : 'informações endereçadas a você'}.
                    </p>
                {/if}
                <!-- Informe: check-list do snapshot, somente leitura no detalhe (§12). -->
                <AcordeaoDetalhe id="gs-detalhe-checklist-informe" titulo="Check-list" nivel={3}>
                    <p class="gs-detalhe-meta">Modalidade: {itemEnquete.modalidadenome || SEM_DATA}</p>
                    <ChecklistInforme {config} enqueteid={itemEnquete.id}
                        itens={itemEnquete.checklist ?? []} />
                </AcordeaoDetalhe>
            {/if}

            {#if itemEnquete.entidade === 'enquete'}
                <h3 class="gs-detalhe-titulo">Subturmas</h3>
                {#if (itemEnquete.subturmas ?? []).length === 0}
                    <p class="gs-detalhe-vazio">Nenhuma subturma.</p>
                {:else}
                    <ul class="gs-detalhe-membros" aria-label="Subturmas da enquete">
                        {#each itemEnquete.subturmas ?? [] as nome}
                            <li>{nome}</li>
                        {/each}
                    </ul>
                {/if}

                <h3 class="gs-detalhe-titulo">Usuários destinatários</h3>
                {#if (itemEnquete.usuarios ?? []).length === 0}
                    <p class="gs-detalhe-vazio">Nenhum usuário destinatário.</p>
                {:else}
                    <ul class="gs-detalhe-membros" aria-label="Usuários destinatários da enquete">
                        {#each itemEnquete.usuarios ?? [] as usuario (usuario.id)}
                            <li>{usuario.nome} <span class="sys-muted">{usuario.email}</span></li>
                        {/each}
                    </ul>
                {/if}
            {/if}
        {:else if itemModalidadeInforme}
            <dl>
                <dt>Título</dt>
                <dd>{itemModalidadeInforme.title || SEM_DATA}</dd>
                <dt>Modalidade de fluxo</dt>
                <dd>{itemModalidadeInforme.tiponome || SEM_DATA}</dd>
                <dt>Perfis</dt>
                <dd>{rotulosPerfis(itemModalidadeInforme.perfis)}</dd>
                <dt>Arquivado</dt>
                <dd>{textoArquivado(itemModalidadeInforme.arquivado)}</dd>
                <dt>Criado em</dt>
                <dd>{data(itemModalidadeInforme.timecreated)}</dd>
                <dt>Atualizado em</dt>
                <dd>{data(itemModalidadeInforme.timemodified)}</dd>
            </dl>

            <h3 class="gs-detalhe-titulo">Colunas e campos do formulário</h3>
            {#if (itemModalidadeInforme.colunas ?? []).length > 0}
                <ol class="gs-detalhe-perguntas" aria-label="Colunas e campos da modalidade de formulário">
                    {#each itemModalidadeInforme.colunas ?? [] as coluna (coluna.ordem)}
                        <li>
                            <p class="gs-detalhe-pergunta">{coluna.titulo}</p>
                            <ul class="gs-detalhe-membros" aria-label={`Campos de ${coluna.titulo}`}>
                                {#each coluna.campos as campo (campo.ordem)}
                                    <li>
                                        {campo.rotulo}
                                        <span class="gs-detalhe-meta">
                                            {rotuloTipoCampo(campo.tipo)} ·
                                            {campo.responsavel === 'acompanhante'
                                                ? 'usuário fora do fluxo' : 'quem encaminha'}
                                        </span>
                                    </li>
                                {/each}
                            </ul>
                        </li>
                    {/each}
                </ol>
            {:else if (itemModalidadeInforme.areas ?? []).length > 0}
                <ul class="gs-detalhe-membros" aria-label="Campos da modalidade de formulário">
                    {#each itemModalidadeInforme.areas as area (area.ordem)}
                        <li>{area.nome} <span class="gs-detalhe-meta">{rotuloTipoCampo(area.tipo)}</span></li>
                    {/each}
                </ul>
            {:else}
                <p class="gs-detalhe-vazio">Nenhum campo.</p>
            {/if}
            {#if (itemModalidadeInforme.perguntas ?? []).some((pergunta) => (pergunta.avaliados ?? []).length > 0)}
                <!-- Tipo Enquete: os usuários avaliados são metadado da pergunta. -->
                <h3 class="gs-detalhe-titulo">Avaliados por pergunta</h3>
                <ul class="gs-detalhe-membros" aria-label="Usuários avaliados por pergunta">
                    {#each (itemModalidadeInforme.perguntas ?? []).filter((pergunta) => (pergunta.avaliados ?? []).length > 0) as pergunta, indice (indice)}
                        <li>
                            {pergunta.enunciado}
                            <span class="gs-detalhe-meta">sobre {(pergunta.avaliados ?? []).map((avaliado) => avaliado.nome).join(', ')}</span>
                        </li>
                    {/each}
                </ul>
            {/if}
        {:else if itemProgramacao}
            <dl>
                {#if itemProgramacao.entidade === 'programacao'}
                    <dt>Agenda</dt>
                    <dd>{itemProgramacao.agendacode || itemProgramacao.agendanome || SEM_DATA}</dd>
                    <dt>Modalidade de horários</dt>
                    <dd>{itemProgramacao.modalidadecode || itemProgramacao.modalidadenome || SEM_DATA}</dd>
                    <dt>Dias programados</dt>
                    <dd>{(itemProgramacao.dias ?? []).length}</dd>
                {:else}
                    <dt>Título</dt>
                    <dd>{itemProgramacao.title || SEM_DATA}</dd>
                    {#if itemProgramacao.entidade === 'agenda'}
                        <dt>Curso</dt>
                        <dd>{itemProgramacao.cursonome || SEM_DATA}</dd>
                        <dt>Subturmas</dt>
                        <dd>{(itemProgramacao.subturmas ?? []).join(', ') || SEM_DATA}</dd>
                        <dt>Tempo limite da lista de presença</dt>
                        <dd>{itemProgramacao.tempolimite ? `${itemProgramacao.tempolimite} minuto(s)` : SEM_DATA}</dd>
                    {/if}
                {/if}
                {#if itemProgramacao.entidade !== 'programacao'}
                    <dt>Arquivado</dt>
                    <dd>{textoArquivado(itemProgramacao.arquivado)}</dd>
                {/if}
                <dt>Criado em</dt>
                <dd>{data(itemProgramacao.timecreated)}</dd>
                <dt>Atualizado em</dt>
                <dd>{data(itemProgramacao.timemodified)}</dd>
            </dl>

            {#if itemProgramacao.entidade === 'modalidade'}
                <h3 class="gs-detalhe-titulo">Eventos da modalidade</h3>
                {#if (itemProgramacao.eventos ?? []).length === 0}
                    <p class="gs-detalhe-vazio">Nenhum evento na modalidade.</p>
                {:else}
                    <ul class="gs-detalhe-membros" aria-label="Eventos da modalidade de horário">
                        {#each itemProgramacao.eventos ?? [] as evento (evento.id)}
                            <li>{evento.starttime}–{evento.endtime} · {evento.name}</li>
                        {/each}
                    </ul>
                {/if}
            {/if}

            {#if itemProgramacao.entidade === 'programacao'}
                <h3 class="gs-detalhe-titulo">Dias programados</h3>
                {#if (itemProgramacao.dias ?? []).length === 0}
                    <p class="gs-detalhe-vazio">Nenhum dia programado.</p>
                {:else}
                    {#each itemProgramacao.dias ?? [] as dia (dia.id)}
                        <div class="gs-detalhe-dia">
                            <h4 class="gs-detalhe-dia-titulo">{dia.dataformatada}</h4>
                            {#if dia.eventos.length === 0}
                                <p class="gs-detalhe-vazio">Nenhum evento neste dia.</p>
                            {:else}
                                <ul class="gs-detalhe-membros" aria-label={`Eventos de ${dia.dataformatada}`}>
                                    {#each dia.eventos as evento (evento.id)}
                                        <li>
                                            <strong>{evento.starttime}–{evento.endtime}</strong> · {evento.name}
                                            <ReprogramacaoEvento reprogramacoes={evento.reprogramacoes} />
                                            <span class="gs-detalhe-meta">
                                                {(evento.unidades ?? []).length > 0
                                                    ? evento.unidades.join(', ')
                                                    : 'Sem unidade didática'}
                                            </span>
                                        </li>
                                    {/each}
                                </ul>
                            {/if}
                        </div>
                    {/each}
                {/if}
            {/if}
        {:else if itemPublicacao}
            <dl>
                {#if itemPublicacao.entidade === 'publicacao'}
                    <dt>Modalidade</dt>
                    <dd>{itemPublicacao.modalidadenome || SEM_DATA}
                        <span class="sys-muted">{itemPublicacao.modalidadecode ?? ''}</span></dd>
                    <dt>Visível para</dt>
                    <dd>{rotuloPerfis(itemPublicacao.perfis)}</dd>
                {/if}
                {#if itemPublicacao.entidade === 'modalidade'}
                    <dt>Modalidade de fluxo</dt>
                    <dd>{itemPublicacao.tiponome || SEM_DATA}</dd>
                    <dt>Perfis</dt>
                    <dd>{rotulosPerfis(itemPublicacao.perfis)}</dd>
                {/if}
                {#if itemPublicacao.title}
                    <dt>Título</dt>
                    <dd>{itemPublicacao.title}</dd>
                {/if}
                {#if itemPublicacao.entidade === 'publicacao'}
                    <dt>Situação</dt>
                    <dd>{itemPublicacao.arquivado ? 'Arquivada' : 'Em fluxo'}</dd>
                    {#if itemPublicacao.arquivadaem}
                        <dt>Arquivada em</dt>
                        <dd>{data(itemPublicacao.arquivadaem)}</dd>
                    {/if}
                {/if}
                {#if itemPublicacao.entidade === 'modalidade'}
                    <dt>Arquivado</dt>
                    <dd>{textoArquivado(itemPublicacao.arquivado)}</dd>
                {/if}
                <dt>Criado em</dt>
                <dd>{data(itemPublicacao.timecreated)}</dd>
                <dt>Atualizado em</dt>
                <dd>{data(itemPublicacao.timemodified)}</dd>
            </dl>

            {#if itemPublicacao.entidade === 'modalidade'}
                <h3 class="gs-detalhe-titulo">Template</h3>
                {#if itemPublicacao.template}
                    <p class="gs-detalhe-template"><code>{itemPublicacao.template}</code></p>
                {:else}
                    <p class="gs-detalhe-vazio">Nenhum template.</p>
                {/if}

                <h3 class="gs-detalhe-titulo">Slots do template</h3>
                {#if (itemPublicacao.slots ?? []).length === 0}
                    <p class="gs-detalhe-vazio">Nenhum slot.</p>
                {:else}
                    <ol class="gs-detalhe-perguntas" aria-label="Slots da modalidade">
                        {#each itemPublicacao.slots ?? [] as slot (slot.token)}
                            <li>
                                <p class="gs-detalhe-pergunta">{`{{${slot.token}}}`}</p>
                                <p class="gs-detalhe-meta">
                                    Tipo: {slot.tipo === 'acoes' ? 'Lista de ações'
                                        : slot.tipo === 'usuarios' ? 'Lista de usuários'
                                        : slot.tipo === 'ocupacoes' ? 'Lista de ocupações'
                                        : slot.tipo === 'unidades' ? 'Lista de unidades didáticas' : 'Data'}
                                </p>
                            </li>
                        {/each}
                    </ol>
                {/if}
            {:else if itemPublicacao.entidade === 'publicacao'}
                <h3 class="gs-detalhe-titulo">Texto renderizado</h3>
                <p class="gs-detalhe-texto">{itemPublicacao.texto || SEM_DATA}</p>

                <h3 class="gs-detalhe-titulo">Valores dos slots</h3>
                {#if (itemPublicacao.campos ?? []).length === 0}
                    <p class="gs-detalhe-vazio">Nenhum valor.</p>
                {:else}
                    <ol class="gs-detalhe-perguntas" aria-label="Valores dos slots do aviso">
                        {#each itemPublicacao.campos ?? [] as campo (campo.indice)}
                            <li>
                                <p class="gs-detalhe-pergunta">{`{{${campo.rotulo}}}`}</p>
                                <p class="gs-detalhe-meta">
                                    Tipo: {campo.tipo === 'acoes' ? 'Lista de ações'
                                        : campo.tipo === 'usuarios' ? 'Lista de usuários'
                                        : campo.tipo === 'ocupacoes' ? 'Lista de ocupações'
                                        : campo.tipo === 'unidades' ? 'Lista de unidades didáticas' : 'Data'}
                                </p>
                                <p>{campo.valor || SEM_DATA}</p>
                            </li>
                        {/each}
                    </ol>
                {/if}

                <!-- Check-list do aviso: mesma modalidade do informe, somente leitura aqui (§11). -->
                <AcordeaoDetalhe id="gs-detalhe-checklist-aviso" titulo="Check-list" nivel={3}>
                    <p class="gs-detalhe-meta">Modalidade: {itemPublicacao.checklistmodalidadenome || SEM_DATA}</p>
                    <ChecklistInforme {config} enqueteid={itemPublicacao.id}
                        itens={itemPublicacao.checklist ?? []} />
                </AcordeaoDetalhe>
            {/if}
        {:else if itemListaPresenca}
            <dl>
                {#if listapresenca !== 'motivo'}
                    <dt>Título</dt>
                    <dd>{itemListaPresenca.name || itemListaPresenca.title}</dd>
                    <dt>Tipo</dt>
                    <dd>{itemListaPresenca.tiponome || SEM_DATA} ({itemListaPresenca.tempolimite} min)</dd>
                    <dt>Projeto pedagógico</dt>
                    <dd>{itemListaPresenca.projetonome || SEM_DATA}</dd>
                    <dt>Curso</dt>
                    <dd>{itemListaPresenca.cursonome || SEM_DATA}</dd>
                    <dt>Discentes</dt>
                    <dd>{itemListaPresenca.alunos?.length ?? 0}</dd>
                    <dt>Observações</dt>
                    <dd>{itemListaPresenca.observacoes || SEM_DATA}</dd>
                {/if}
                <dt>Criado em</dt>
                <dd>{data(itemListaPresenca.timecreated)}</dd>
                {#if itemListaPresenca.timemodified}
                    <dt>Atualizado em</dt>
                    <dd>{data(itemListaPresenca.timemodified)}</dd>
                {/if}
            </dl>

            {#if listapresenca === 'lista'}
                <h3 class="gs-detalhe-titulo">Eventos</h3>
                {#if (itemListaPresenca.eventos ?? []).length === 0}
                    <p class="gs-detalhe-vazio">Nenhum evento vinculado.</p>
                {:else}
                    <ul class="gs-detalhe-membros" aria-label="Eventos da lista de presença">
                        {#each itemListaPresenca.eventos ?? [] as evento (evento.id)}
                            <li>{dataDoCalendario(evento.datacalendario, evento.data)} · {evento.starttime}–{evento.endtime} · {evento.nome}</li>
                        {/each}
                    </ul>
                {/if}

                <h3 class="gs-detalhe-titulo">Presenças</h3>
                {#if (itemListaPresenca.alunos ?? []).length === 0}
                    <p class="gs-detalhe-vazio">Nenhum discente.</p>
                {:else}
                    <ul class="gs-detalhe-membros" aria-label="Presenças dos discentes">
                        {#each itemListaPresenca.alunos ?? [] as aluno (aluno.id)}
                            <li>
                                {aluno.nome}
                                <span class="gs-detalhe-meta">
                                    {aluno.presenca === 'P' ? 'Presente' : 'Ausente'}
                                    <!-- Só a sigla da legenda do motivo de ausência. -->
                                    {rotuloLegenda(aluno.motivosigla, aluno.motivo)
                                        ? ` · ${rotuloLegenda(aluno.motivosigla, aluno.motivo)}`
                                        : ''}
                                    {aluno.observacao ? ` — ${aluno.observacao}` : ''}
                                </span>
                            </li>
                        {/each}
                    </ul>
                {/if}
            {/if}
        {:else if itemCompetencia}
            <dl>
                <dt>Título</dt>
                <dd>{itemCompetencia.title || SEM_DATA}</dd>
                {#if itemCompetencia.entidade !== 'funcao_cognitiva'}
                    <dt>Descrição</dt>
                    <dd>{itemCompetencia.description || SEM_DATA}</dd>
                {/if}
                {#if itemCompetencia.entidade === 'funcao_cognitiva'}
                    <dt>Sigla</dt>
                    <dd>{itemCompetencia.sigla || SEM_DATA}</dd>
                {/if}
                {#if itemCompetencia.entidade === 'perfil'}
                    <dt>Competências</dt>
                    <dd>{(itemCompetencia.competencias ?? []).length > 0
                        ? (itemCompetencia.competencias ?? []).join(', ') : SEM_DATA}</dd>
                {/if}
                {#if itemCompetencia.entidade === 'competencia'}
                    <dt>Modalidades de competência</dt>
                    <dd>{(itemCompetencia.modalidades ?? []).length > 0
                        ? (itemCompetencia.modalidades ?? []).join(', ') : SEM_DATA}</dd>
                {/if}
                <dt>Arquivado</dt>
                <dd>{textoArquivado(itemCompetencia.arquivado)}</dd>
                <dt>Criado em</dt>
                <dd>{data(itemCompetencia.timecreated)}</dd>
                <dt>Atualizado em</dt>
                <dd>{data(itemCompetencia.timemodified)}</dd>
            </dl>
        {:else if itemEspecialidade}
            <dl>
                <dt>Título</dt>
                <dd>{itemEspecialidade.title || SEM_DATA}</dd>
                <dt>Sigla</dt>
                <dd>{itemEspecialidade.sigla || SEM_DATA}</dd>
                {#if itemEspecialidade.entidade !== 'certificacao'}
                    <dt>Descrição</dt>
                    <dd>{itemEspecialidade.description || SEM_DATA}</dd>
                {/if}
                <dt>Arquivado</dt>
                <dd>{textoArquivado(itemEspecialidade.arquivado)}</dd>
                <dt>Criado em</dt>
                <dd>{data(itemEspecialidade.timecreated)}</dd>
                <dt>Atualizado em</dt>
                <dd>{data(itemEspecialidade.timemodified)}</dd>
            </dl>

            {#if itemEspecialidade.entidade === 'especialidade'}
                <h3 class="gs-detalhe-titulo">Quadros</h3>
                {#if (itemEspecialidade.quadros ?? []).length === 0}
                    <p class="gs-detalhe-vazio">Nenhum quadro.</p>
                {:else}
                    <ul class="gs-detalhe-membros" aria-label="Quadros da especialidade">
                        {#each itemEspecialidade.quadros ?? [] as quadro}
                            <li>{quadro}</li>
                        {/each}
                    </ul>
                {/if}
                <h3 class="gs-detalhe-titulo">Ocupações</h3>
                {#if (itemEspecialidade.ocupacoes ?? []).length === 0}
                    <p class="gs-detalhe-vazio">Nenhuma ocupação.</p>
                {:else}
                    <ul class="gs-detalhe-membros" aria-label="Ocupações da especialidade">
                        {#each itemEspecialidade.ocupacoes ?? [] as ocupacao}
                            <li>{ocupacao}</li>
                        {/each}
                    </ul>
                {/if}
            {/if}
        {:else if grupo}
            <dl>
                <dt>Título</dt>
                <dd>{grupo.title}</dd>
                <dt>Descrição</dt>
                <dd>{grupo.description || SEM_DATA}</dd>
                <dt>Arquivado</dt>
                <dd>{textoArquivado(grupo.arquivado)}</dd>
            </dl>

            <h3 class="gs-detalhe-titulo">Usuários</h3>
            {#if (grupo.usuarios ?? []).length === 0}
                <p class="gs-detalhe-vazio">Nenhum usuário.</p>
            {:else}
                <ul class="gs-detalhe-membros" aria-label="Usuários do cadastro">
                    {#each grupo.usuarios ?? [] as u (u.id)}
                        <li>{u.nome} <span class="sys-muted">{u.email}</span></li>
                    {/each}
                </ul>
            {/if}

            <!-- Vínculos pelo Título: a subturma mostra as turmas e a turma mostra os
                 grupos pelo título do cadastro, nunca pelo id. -->
            {#if (grupo.grupos ?? []).length > 0}
                <h3 class="gs-detalhe-titulo">Grupos</h3>
                <ul class="gs-detalhe-membros" aria-label="Grupos do cadastro">
                    {#each grupo.grupos ?? [] as titulo}
                        <li>{titulo}</li>
                    {/each}
                </ul>
            {/if}
            {#if (grupo.turmas ?? []).length > 0}
                <h3 class="gs-detalhe-titulo">Turmas</h3>
                <ul class="gs-detalhe-membros" aria-label="Turmas da subturma">
                    {#each grupo.turmas ?? [] as titulo}
                        <li>{titulo}</li>
                    {/each}
                </ul>
            {/if}

            {#if tipo === 'grupo'}
                <h3 class="gs-detalhe-titulo">Coortes</h3>
                {#if (grupo.coortes ?? []).length === 0}
                    <p class="gs-detalhe-vazio">Nenhuma coorte.</p>
                {:else}
                    <ul class="gs-detalhe-membros" aria-label="Coortes do grupo">
                        {#each grupo.coortes ?? [] as coorte (coorte.id)}
                            <li class="gs-coorte">
                                <strong>{coorte.nome}</strong>
                                {#if coorte.idnumber}<span class="sys-muted"> ({coorte.idnumber})</span>{/if}
                                <Selo tom="neutro">{coorte.total}</Selo>
                                {#if coorte.usuarios.length === 0}
                                    <p class="gs-detalhe-vazio">Nenhum usuário</p>
                                {:else}
                                    <ul class="gs-detalhe-membros" aria-label={`Membros de ${coorte.nome}`}>
                                        {#each coorte.usuarios as u (u.id)}
                                            <li>{u.nome} <span class="sys-muted">{u.email}</span></li>
                                        {/each}
                                    </ul>
                                {/if}
                            </li>
                        {/each}
                    </ul>
                {/if}
            {/if}
        {/if}

        {#if historico.length > 0}
            <AcordeaoDetalhe id="gs-detalhe-auditoria-cadastro" titulo="Trilha de auditoria" nivel={3}>
                <AuditoriaLista registros={historico} />
            </AcordeaoDetalhe>
        {/if}
    </div>
</div>

<style>
    .gs-detalhe-perguntas {
        margin: 0;
        padding-left: 1.25rem;
        display: grid;
        gap: 0.75rem;
    }
    .gs-detalhe-pergunta {
        margin: 0;
        font-weight: 600;
    }
    .gs-detalhe-campos dd {
        margin: 0 0 0.6rem;
        white-space: pre-wrap;
    }
    .gs-detalhe-meta {
        margin: 0.15rem 0 0;
        font-size: 0.8125rem;
        color: var(--sys-muted);
    }
    .gs-detalhe-template,
    .gs-detalhe-texto {
        margin: 0 0 0.75rem;
        white-space: pre-wrap;
        overflow-wrap: anywhere;
    }
    .gs-detalhe-template code {
        display: inline-block;
        padding: 0.35rem 0.5rem;
        border-radius: var(--sys-raio);
        background: var(--sys-fundo-subtil);
    }
    .gs-detalhe-dia {
        margin-bottom: 0.85rem;
    }
    .gs-detalhe-dia-titulo {
        margin: 0.5rem 0 0.25rem;
        font-size: 0.9rem;
        font-weight: 600;
    }
</style>
