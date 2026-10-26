<script lang="ts">
    import { tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import AuditoriaLista from '../lib/AuditoriaLista.svelte';
    import MapaFluxo from '../lib/MapaFluxo.svelte';
    import { passosDoFluxo } from '../lib/fluxo';
    import type {
        Auditoria,
        DetalheCompetencia,
        DetalheEnquete,
        DetalheFuncao,
        DetalheEspecialidade,
        DetalheEstrutura,
        DetalheListaPresenca,
        DetalheProgramacao,
        DetalhePublicacao,
        DetalheRegistro,
        EntidadeCompetencia,
        EntidadeEnquete,
        EntidadeFuncao,
        EntidadeEspecialidade,
        EntidadeEstrutura,
        EntidadeInforme,
        EntidadeListaPresenca,
        EntidadeProgramacao,
        EntidadePublicacao,
        TipoCadastro,
    } from './types';
    import { SEM_DATA, dataCurta, dataHora as data } from '../lib/datas';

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
        funcao,
        programacao,
        publicacao,
        listapresenca,
        registro,
        aoFechar,
    }: {
        config: ConfigApp;
        tipo?: TipoCadastro;
        entidade?: EntidadeEstrutura;
        /** Tipo, modelo ou enquete: usa a ação enquete_detalhar e campos próprios. */
        enquete?: EntidadeEnquete;
        /** Tipo de informe: mesma tabela do tipo de enquete, com fila e descrição próprias. */
        informe?: EntidadeInforme;
        /** Quadro ou especialidade do fluxo de especialidades. */
        especialidade?: EntidadeEspecialidade;
        /** Tipo, competência ou perfil do fluxo de competências e perfis. */
        competencia?: EntidadeCompetencia;
        /** Função operacional ou contexto de emprego. */
        funcao?: EntidadeFuncao;
        /** Tipo de agenda, agenda, modelo de horário ou programação. */
        programacao?: EntidadeProgramacao;
        /** Tipo, modelo ou publicação do fluxo de publicações. */
        publicacao?: EntidadePublicacao;
        /** Tipo, motivo ou lista do fluxo de listas de presença. */
        listapresenca?: EntidadeListaPresenca;
        registro: Resumo;
        aoFechar: () => void;
    } = $props();

    let painel: HTMLElement | null = $state(null);
    let detalhe = $state<DetalheRegistro | DetalheEstrutura | DetalheEnquete | DetalheCompetencia
        | DetalheFuncao | DetalheProgramacao | DetalhePublicacao | DetalheListaPresenca | null>(null);
    let erro = $state('');
    let historico = $state<Auditoria[]>([]);
    let geracao = 0;

    // Separa os três formatos para o template não misturar campos de cada entidade.
    let estrutura = $derived(entidade ? (detalhe as DetalheEstrutura | null) : null);
    let itemEnquete = $derived(enquete || informe ? (detalhe as DetalheEnquete | null) : null);
    let itemEspecialidade = $derived(especialidade ? (detalhe as DetalheEspecialidade | null) : null);
    let itemCompetencia = $derived(competencia ? (detalhe as DetalheCompetencia | null) : null);
    let itemFuncao = $derived(funcao ? (detalhe as DetalheFuncao | null) : null);
    let itemProgramacao = $derived(programacao ? (detalhe as DetalheProgramacao | null) : null);
    let itemPublicacao = $derived(publicacao ? (detalhe as DetalhePublicacao | null) : null);
    let itemListaPresenca = $derived(listapresenca ? (detalhe as DetalheListaPresenca | null) : null);
    let grupo = $derived(entidade || enquete || informe || especialidade || competencia || funcao || programacao || publicacao || listapresenca
        ? null
        : (detalhe as DetalheRegistro | null));
    // Mapa do fluxo: só a enquete tem etapas; tipo e modelo mostram a fila de tarefas.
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
        const fun = funcao;
        const prog = programacao;
        const pub = publicacao;
        const lp = listapresenca;
        const minha = ++geracao;
        detalhe = null;
        historico = [];
        erro = '';
        void (async () => {
            // O tipo de informe mora na mesma tabela do tipo de enquete: o detalhe vem de enquete_detalhar.
            const acao = lp ? 'lista_presenca_detalhar'
                : pub ? 'publicacao_detalhar'
                : prog ? 'programacao_detalhar'
                : esp ? 'especialidade_detalhar'
                : comp ? 'competencia_detalhar'
                    : fun ? 'funcao_detalhar'
                        : (enq || inf) ? 'enquete_detalhar' : ent ? 'estrutura_detalhar' : 'detalhar';
            // Enquete, tipo e modelo moram em tabelas diferentes: enviar sempre 'tipo'
            // buscava o registro na tabela do tipo e o detalhe abria outro cadastro ou
            // respondia "Tipo ou modelo inexistente" para enquetes e modelos.
            // O informe encaminhado (IFME) usa a mesma `_enquete` da enquete.
            const entidadeEnqueteDetalhe = enq ?? (inf === 'informe' ? 'enquete' : 'tipo');
            const payload = lp ? { entidade: lp, id }
                : pub ? { entidade: pub, id }
                : prog ? { entidade: prog, id }
                : esp ? { entidade: esp, id }
                : comp ? { entidade: comp, id }
                    : fun ? { entidade: fun, id }
                        : enq || inf ? { entidade: entidadeEnqueteDetalhe, id }
                            : ent ? { entidade: ent, id } : { tipo: t, id };
            const entidadeAuditoria = entidadeDaTrilha({
                listapresenca: lp, publicacao: pub, programacao: prog, competencia: comp,
                funcao: fun, especialidade: esp, informe: inf, enquete: enq,
                entidade: ent, tipo: t,
            });
            const [resposta, respostaHistorico] = await Promise.all([
                operationApi<{ registro: DetalheRegistro | DetalheEstrutura | DetalheEnquete
                    | DetalheCompetencia | DetalheFuncao | DetalheProgramacao | DetalhePublicacao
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
     * A API grava o nome da tabela lógica (enquete_tipo, agenda_tipo,
     * publicacao_modelo...) porque 'tipo', 'modelo' e 'vinculo' existem em mais
     * de um cadastro e o histórico filtra por entidade e id. O mapa espelha
     * `auditoria::entidade()` (classes/local/auditoria.php): se um lado mudar,
     * o outro precisa mudar junto.
     */
    function entidadeDaTrilha(atual: {
        listapresenca: EntidadeListaPresenca | undefined;
        publicacao: EntidadePublicacao | undefined;
        programacao: EntidadeProgramacao | undefined;
        competencia: EntidadeCompetencia | undefined;
        funcao: EntidadeFuncao | undefined;
        especialidade: EntidadeEspecialidade | undefined;
        informe: EntidadeInforme | undefined;
        enquete: EntidadeEnquete | undefined;
        entidade: EntidadeEstrutura | undefined;
        tipo: TipoCadastro | undefined;
    }): string {
        const { listapresenca: lp, publicacao: pub, programacao: prog, competencia: comp,
            funcao: fun, especialidade: esp, informe: inf, enquete: enq, entidade: ent, tipo: t } = atual;
        if (lp) {
            return lp === 'lista' ? 'lista_presenca'
                : lp === 'motivo' ? 'lista_presenca_motivo' : 'lista_presenca_tipo';
        }
        if (pub) {
            return pub === 'publicacao' ? 'publicacao'
                : pub === 'modelo' ? 'publicacao_modelo' : 'publicacao_tipo';
        }
        if (prog) {
            return prog === 'modelo' ? 'horario_modelo' : prog === 'tipo' ? 'agenda_tipo' : prog;
        }
        if (comp) {
            return comp === 'tipo' ? 'competencia_tipo' : comp;
        }
        if (fun) return fun;
        if (esp) return esp;
        // O tipo de informe (TIFM) é da mesma tabela do tipo de enquete; o
        // informe encaminhado (IFME) grava a entidade 'informe'.
        if (inf) return inf === 'informe' ? 'informe' : 'informe_tipo';
        if (enq) return enq === 'enquete' ? 'enquete' : `enquete_${enq}`;
        if (ent) return ent === 'vinculo' ? 'estrutura_vinculo' : ent;
        return t ?? '';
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

<div class="sys-drawer-direita" role="dialog" aria-labelledby="gs-detalhe-titulo" tabindex="-1" bind:this={painel}>
    <div class="sys-drawer-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-detalhe-titulo">{registro.name || registro.usuario || 'Detalhes'}</h2>
        </div>
        <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={aoFechar}>Fechar</button>
    </div>

    <div class="sys-drawer-corpo gs-detalhe">
        {#if erro}
            <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
        {:else if !detalhe}
            <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
        {:else if estrutura}
            {#if estrutura.entidade === 'vinculo'}
                <dl>
                    <dt>Usuário</dt>
                    <dd>{estrutura.usuario || SEM_DATA}</dd>
                    <dt>E-mail</dt>
                    <dd>{estrutura.email || SEM_DATA}</dd>
                    <dt>Criado em</dt>
                    <dd>{data(estrutura.timecreated)}</dd>
                    <dt>Atualizado em</dt>
                    <dd>{data(estrutura.timemodified)}</dd>
                </dl>

                <h3 class="gs-detalhe-titulo">Cargos</h3>
                {#if (estrutura.cargos ?? []).length === 0}
                    <p class="gs-detalhe-vazio">Nenhum cargo.</p>
                {:else}
                    <ul class="gs-detalhe-membros" aria-label="Cargos do vínculo">
                        {#each estrutura.cargos ?? [] as cargo}
                            <li>{cargo}</li>
                        {/each}
                    </ul>
                {/if}

                <h3 class="gs-detalhe-titulo">Setores</h3>
                {#if (estrutura.setores ?? []).length === 0}
                    <p class="gs-detalhe-vazio">Nenhum setor.</p>
                {:else}
                    <ul class="gs-detalhe-membros" aria-label="Setores do vínculo">
                        {#each estrutura.setores ?? [] as setor}
                            <li>{setor}</li>
                        {/each}
                    </ul>
                {/if}
            {:else}
                <dl>
                    <dt>Código</dt>
                    <dd>{estrutura.code || SEM_DATA}</dd>
                    <dt>Sigla</dt>
                    <dd>{estrutura.sigla || SEM_DATA}</dd>
                    <dt>Descrição</dt>
                    <dd>{estrutura.description || SEM_DATA}</dd>
                    <dt>Criado em</dt>
                    <dd>{data(estrutura.timecreated)}</dd>
                    <dt>Atualizado em</dt>
                    <dd>{data(estrutura.timemodified)}</dd>
                </dl>
            {/if}
        {:else if itemEnquete}
            <dl>
                <dt>Código</dt>
                <dd>{itemEnquete.code || SEM_DATA}</dd>
                {#if itemEnquete.entidade !== 'tipo' || informe}
                    <dt>Descrição</dt>
                    <dd>{itemEnquete.description || SEM_DATA}</dd>
                {/if}
                {#if itemEnquete.entidade === 'enquete'}
                    <dt>Abertura</dt>
                    <dd>{data(itemEnquete.datainicio)}</dd>
                    <dt>Encerramento</dt>
                    <dd>{data(itemEnquete.datafim)}</dd>
                    <dt>Anônima</dt>
                    <dd>{itemEnquete.anonima ? 'Sim' : 'Não'}</dd>
                {/if}
                <dt>Criado em</dt>
                <dd>{data(itemEnquete.timecreated)}</dd>
                <dt>Atualizado em</dt>
                <dd>{data(itemEnquete.timemodified)}</dd>
            </dl>

            {#if itemEnquete.entidade === 'enquete'}
                <MapaFluxo id="gs-mapa-fluxo" passos={passosFluxo}
                    descricao="Da criação às etapas de análise e arquivamento, com o responsável de cada uma."
                    vazio="A enquete ainda não foi encaminhada: as etapas nascem das tarefas do tipo de enquete." />
            {/if}

            {#if itemEnquete.entidade === 'tipo'}
                <h3 class="gs-detalhe-titulo">Tarefas do fluxo</h3>
                {#if (itemEnquete.tarefas ?? []).length === 0}
                    <p class="gs-detalhe-vazio">Nenhuma tarefa definida.</p>
                {:else}
                    <ol class="gs-detalhe-membros"
                        aria-label={informe ? 'Tarefas do tipo de informe' : 'Tarefas do tipo de enquete'}>
                        {#each itemEnquete.tarefas ?? [] as tarefa (tarefa.id ?? tarefa.ordem)}
                            <li>
                                {tarefa.ordem ? `${tarefa.ordem}. ` : ''}{tarefa.tipo === 'analise' ? 'Análise' : 'Arquivamento'}
                                — {tarefa.usuario || `Usuário #${tarefa.userid}`}
                            </li>
                        {/each}
                    </ol>
                {/if}
            {/if}

            {#if itemEnquete.entidade === 'modelo'}
                <h3 class="gs-detalhe-titulo">Perguntas</h3>
                {#if (itemEnquete.perguntas ?? []).length === 0}
                    <p class="gs-detalhe-vazio">Nenhuma pergunta.</p>
                {:else}
                    <ol class="gs-detalhe-perguntas" aria-label="Perguntas do modelo">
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

            {#if itemEnquete.entidade === 'enquete'}
                <h3 class="gs-detalhe-titulo">Grupos</h3>
                {#if (itemEnquete.grupos ?? []).length === 0}
                    <p class="gs-detalhe-vazio">Nenhum grupo.</p>
                {:else}
                    <ul class="gs-detalhe-membros" aria-label="Grupos da enquete">
                        {#each itemEnquete.grupos ?? [] as nome}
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
        {:else if itemProgramacao}
            <dl>
                {#if itemProgramacao.entidade === 'programacao'}
                    <dt>Agenda</dt>
                    <dd>{itemProgramacao.agendanome || SEM_DATA}
                        <span class="sys-muted">{itemProgramacao.agendacode}</span></dd>
                    <dt>Modelo de horários</dt>
                    <dd>{itemProgramacao.modelonome || SEM_DATA}
                        <span class="sys-muted">{itemProgramacao.modelocode}</span></dd>
                    <dt>Dias programados</dt>
                    <dd>{(itemProgramacao.dias ?? []).length}</dd>
                {:else}
                    {#if itemProgramacao.entidade === 'agenda'}
                        <dt>Tipo de agenda</dt>
                        <dd>{itemProgramacao.tiponome || SEM_DATA}
                            <span class="sys-muted">{itemProgramacao.tipocode}</span></dd>
                    {/if}
                    <dt>Código</dt>
                    <dd>{itemProgramacao.code || SEM_DATA}</dd>
                    <dt>Descrição</dt>
                    <dd>{itemProgramacao.description || SEM_DATA}</dd>
                {/if}
                <dt>Criado em</dt>
                <dd>{data(itemProgramacao.timecreated)}</dd>
                <dt>Atualizado em</dt>
                <dd>{data(itemProgramacao.timemodified)}</dd>
            </dl>

            {#if itemProgramacao.entidade === 'modelo'}
                <h3 class="gs-detalhe-titulo">Eventos do modelo</h3>
                {#if (itemProgramacao.eventos ?? []).length === 0}
                    <p class="gs-detalhe-vazio">Nenhum evento no modelo.</p>
                {:else}
                    <ul class="gs-detalhe-membros" aria-label="Eventos do modelo de horário">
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
                                            <span class="gs-detalhe-meta">
                                                {(evento.unidades ?? []).length > 0
                                                    ? evento.unidades.join(', ')
                                                    : 'Sem unidade curricular'}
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
                    <dt>Modelo</dt>
                    <dd>{itemPublicacao.modelonome || SEM_DATA}
                        <span class="sys-muted">{itemPublicacao.modelocode ?? ''}</span></dd>
                {/if}
                {#if itemPublicacao.entidade === 'modelo'}
                    <dt>Tipo de publicação</dt>
                    <dd>{itemPublicacao.tiponome || SEM_DATA}</dd>
                {/if}
                {#if itemPublicacao.code}
                    <dt>Código</dt>
                    <dd>{itemPublicacao.code}</dd>
                {/if}
                <dt>Descrição</dt>
                <dd>{itemPublicacao.description || SEM_DATA}</dd>
                {#if itemPublicacao.entidade === 'publicacao'}
                    <dt>Situação</dt>
                    <dd>{itemPublicacao.arquivado ? 'Arquivada' : 'Em fluxo'}</dd>
                    {#if itemPublicacao.arquivadaem}
                        <dt>Arquivada em</dt>
                        <dd>{data(itemPublicacao.arquivadaem)}</dd>
                    {/if}
                {/if}
                {#if itemPublicacao.entidade === 'tipo' && itemPublicacao.publicacoes !== undefined}
                    <dt>Publicações encaminhadas</dt>
                    <dd>{itemPublicacao.publicacoes}</dd>
                {/if}
                <dt>Criado em</dt>
                <dd>{data(itemPublicacao.timecreated)}</dd>
                <dt>Atualizado em</dt>
                <dd>{data(itemPublicacao.timemodified)}</dd>
            </dl>

            {#if itemPublicacao.entidade === 'tipo'}
                <h3 class="gs-detalhe-titulo">Tarefas do fluxo</h3>
                {#if (itemPublicacao.tarefas ?? []).length === 0}
                    <p class="gs-detalhe-vazio">Nenhuma tarefa definida.</p>
                {:else}
                    <ol class="gs-detalhe-membros" aria-label="Tarefas do tipo de publicação">
                        {#each itemPublicacao.tarefas ?? [] as tarefa (tarefa.id ?? tarefa.ordem)}
                            <li>
                                {tarefa.ordem ? `${tarefa.ordem}. ` : ''}{tarefa.tipo === 'analise' ? 'Análise' : 'Arquivamento'}
                                — {tarefa.usuario || `Usuário #${tarefa.userid}`}
                            </li>
                        {/each}
                    </ol>
                {/if}
            {/if}

            {#if itemPublicacao.entidade === 'modelo'}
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
                    <ol class="gs-detalhe-perguntas" aria-label="Slots do modelo">
                        {#each itemPublicacao.slots ?? [] as slot (slot.token)}
                            <li>
                                <p class="gs-detalhe-pergunta">{`{{${slot.token}}}`}</p>
                                <p class="gs-detalhe-meta">
                                    Tipo: {slot.tipo === 'texto' ? 'Texto'
                                        : slot.tipo === 'usuarios' ? 'Lista de usuários'
                                        : slot.tipo === 'cargos' ? 'Lista de cargos'
                                        : slot.tipo === 'unidades' ? 'Lista de unidades curriculares' : 'Data'}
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
                    <ol class="gs-detalhe-perguntas" aria-label="Valores dos slots da publicação">
                        {#each itemPublicacao.campos ?? [] as campo (campo.indice)}
                            <li>
                                <p class="gs-detalhe-pergunta">{`{{${campo.rotulo}}}`}</p>
                                <p class="gs-detalhe-meta">
                                    Tipo: {campo.tipo === 'texto' ? 'Texto'
                                        : campo.tipo === 'usuarios' ? 'Lista de usuários'
                                        : campo.tipo === 'cargos' ? 'Lista de cargos'
                                        : campo.tipo === 'unidades' ? 'Lista de unidades curriculares' : 'Data'}
                                </p>
                                <p>{campo.valor || SEM_DATA}</p>
                            </li>
                        {/each}
                    </ol>
                {/if}
            {/if}
        {:else if itemListaPresenca}
            <dl>
                {#if listapresenca === 'tipo'}
                    <dt>Código</dt>
                    <dd>{itemListaPresenca.code}</dd>
                    <dt>Tempo limite</dt>
                    <dd>{itemListaPresenca.tempolimite} minuto(s)</dd>
                {:else if listapresenca === 'motivo'}
                    <dt>Sigla</dt>
                    <dd>{itemListaPresenca.sigla || SEM_DATA}</dd>
                    <dt>Código</dt>
                    <dd>{itemListaPresenca.code}</dd>
                {:else}
                    <dt>Código</dt>
                    <dd>{itemListaPresenca.code}</dd>
                    <dt>Tipo</dt>
                    <dd>{itemListaPresenca.tiponome || SEM_DATA} ({itemListaPresenca.tempolimite} min)</dd>
                    <dt>Projeto pedagógico</dt>
                    <dd>{itemListaPresenca.projetonome || SEM_DATA}</dd>
                    <dt>Curso</dt>
                    <dd>{itemListaPresenca.cursonome || SEM_DATA}</dd>
                    <dt>Estudantes</dt>
                    <dd>{itemListaPresenca.alunos?.length ?? 0}</dd>
                    <dt>Observações do docente</dt>
                    <dd>{itemListaPresenca.observacoes || SEM_DATA}</dd>
                {/if}
                <dt>Descrição</dt>
                <dd>{itemListaPresenca.description || SEM_DATA}</dd>
                <dt>Criado em</dt>
                <dd>{data(itemListaPresenca.timecreated)}</dd>
                {#if itemListaPresenca.timemodified}
                    <dt>Atualizado em</dt>
                    <dd>{data(itemListaPresenca.timemodified)}</dd>
                {/if}
            </dl>

            {#if listapresenca === 'tipo'}
                <h3 class="gs-detalhe-titulo">Tarefas do fluxo</h3>
                {#if (itemListaPresenca.tarefas ?? []).length === 0}
                    <p class="gs-detalhe-vazio">Nenhuma tarefa definida.</p>
                {:else}
                    <ol class="gs-detalhe-membros" aria-label="Tarefas do tipo de lista de presença">
                        {#each itemListaPresenca.tarefas ?? [] as tarefa (tarefa.id ?? tarefa.ordem)}
                            <li>
                                {tarefa.ordem ? `${tarefa.ordem}. ` : ''}{tarefa.tipo === 'analise' ? 'Análise' : 'Arquivamento'}
                                — {tarefa.usuario || `Usuário #${tarefa.userid}`}
                            </li>
                        {/each}
                    </ol>
                {/if}
            {/if}

            {#if listapresenca === 'lista'}
                <h3 class="gs-detalhe-titulo">Eventos</h3>
                {#if (itemListaPresenca.eventos ?? []).length === 0}
                    <p class="gs-detalhe-vazio">Nenhum evento vinculado.</p>
                {:else}
                    <ul class="gs-detalhe-membros" aria-label="Eventos da lista de presença">
                        {#each itemListaPresenca.eventos ?? [] as evento (evento.id)}
                            <li>{dataCurta(evento.data)} · {evento.starttime}–{evento.endtime} · {evento.nome}</li>
                        {/each}
                    </ul>
                {/if}

                <h3 class="gs-detalhe-titulo">Presenças</h3>
                {#if (itemListaPresenca.alunos ?? []).length === 0}
                    <p class="gs-detalhe-vazio">Nenhum estudante.</p>
                {:else}
                    <ul class="gs-detalhe-membros" aria-label="Presenças dos estudantes">
                        {#each itemListaPresenca.alunos ?? [] as aluno (aluno.id)}
                            <li>
                                {aluno.nome}
                                <span class="gs-detalhe-meta">
                                    {aluno.presenca === 'P' ? 'Presente' : 'Ausente'}
                                    {aluno.motivo ? ` · ${aluno.motivo}` : ''}
                                </span>
                            </li>
                        {/each}
                    </ul>
                {/if}
            {/if}
        {:else if itemFuncao}
            <dl>
                <dt>Código</dt>
                <dd>{itemFuncao.code || SEM_DATA}</dd>
                <dt>Sigla</dt>
                <dd>{itemFuncao.sigla || SEM_DATA}</dd>
                {#if itemFuncao.entidade === 'funcao'}
                    <dt>Especialidades</dt>
                    <dd>{(itemFuncao.especialidades ?? []).length > 0
                        ? (itemFuncao.especialidades ?? []).join(', ') : SEM_DATA}</dd>
                {:else}
                    <dt>Funções operacionais</dt>
                    <dd>{(itemFuncao.funcoes ?? []).length > 0
                        ? (itemFuncao.funcoes ?? []).join(', ') : SEM_DATA}</dd>
                    <dt>Competências</dt>
                    <dd>{(itemFuncao.competencias ?? []).length > 0
                        ? (itemFuncao.competencias ?? []).join(', ') : SEM_DATA}</dd>
                {/if}
                <dt>Descrição</dt>
                <dd>{itemFuncao.description || SEM_DATA}</dd>
                <dt>Criado em</dt>
                <dd>{data(itemFuncao.timecreated)}</dd>
                <dt>Atualizado em</dt>
                <dd>{data(itemFuncao.timemodified)}</dd>
            </dl>
        {:else if itemCompetencia}
            <dl>
                <dt>Código</dt>
                <dd>{itemCompetencia.code || SEM_DATA}</dd>
                {#if itemCompetencia.entidade === 'competencia' || itemCompetencia.entidade === 'perfil'}
                    <dt>Sigla</dt>
                    <dd>{itemCompetencia.sigla || SEM_DATA}</dd>
                {/if}
                {#if itemCompetencia.entidade === 'competencia'}
                    <dt>Tipo de competência</dt>
                    <dd>{itemCompetencia.tiponome || SEM_DATA}</dd>
                {/if}
                {#if itemCompetencia.entidade === 'funcao_cognitiva'}
                    <dt>Tipo de função</dt>
                    <dd>{itemCompetencia.tiponome || SEM_DATA}</dd>
                    <dt>Sigla</dt>
                    <dd>{itemCompetencia.sigla || SEM_DATA}</dd>
                {/if}
                {#if itemCompetencia.entidade === 'perfil'}
                    <dt>Competências</dt>
                    <dd>{(itemCompetencia.competencias ?? []).length > 0
                        ? (itemCompetencia.competencias ?? []).join(', ') : SEM_DATA}</dd>
                {/if}
                <dt>Descrição</dt>
                <dd>{itemCompetencia.description || SEM_DATA}</dd>
                <dt>Criado em</dt>
                <dd>{data(itemCompetencia.timecreated)}</dd>
                <dt>Atualizado em</dt>
                <dd>{data(itemCompetencia.timemodified)}</dd>
            </dl>
        {:else if itemEspecialidade}
            <dl>
                <dt>Código</dt>
                <dd>{itemEspecialidade.code || SEM_DATA}</dd>
                <dt>Descrição</dt>
                <dd>{itemEspecialidade.description || SEM_DATA}</dd>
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
            {/if}
        {:else if grupo}
            <dl>
                <dt>Código</dt>
                <dd>{grupo.code}</dd>
                <dt>Sigla</dt>
                <dd>{grupo.sigla || SEM_DATA}</dd>
                <dt>Descrição</dt>
                <dd>{grupo.description || SEM_DATA}</dd>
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

            <dl>
                {#if grupo.groupids}
                    <dt>Grupos</dt>
                    <dd>{grupo.groupids.length}</dd>
                {/if}
                {#if grupo.turmaids}
                    <dt>Turmas</dt>
                    <dd>{grupo.turmaids.length}</dd>
                {/if}
            </dl>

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
                                <span class="sys-badge sys-badge-ghost">{coorte.total}</span>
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
            <h3 class="gs-detalhe-titulo">Histórico</h3>
            <AuditoriaLista registros={historico} />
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
