<script lang="ts">
    import { tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import MapaFluxo from '../lib/MapaFluxo.svelte';
    import { passosDoFluxo } from '../lib/fluxo';
    import type {
        Auditoria,
        DetalheEnquete,
        DetalheEspecialidade,
        DetalheEstrutura,
        DetalheRegistro,
        EntidadeEnquete,
        EntidadeEspecialidade,
        EntidadeEstrutura,
        EntidadeInforme,
        TipoCadastro,
    } from './types';

    // Somente leitura (§12): recebe o resumo, busca o detalhe e não repassa ações de edição/exclusão.
    type Resumo = { id: number; name?: string; usuario?: string };
    let {
        config,
        tipo,
        entidade,
        enquete,
        informe,
        especialidade,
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
        registro: Resumo;
        aoFechar: () => void;
    } = $props();

    let painel: HTMLElement | null = $state(null);
    let detalhe = $state<DetalheRegistro | DetalheEstrutura | DetalheEnquete | null>(null);
    let erro = $state('');
    let historico = $state<Auditoria[]>([]);
    let geracao = 0;

    /** Rótulos curtos das ações gravadas pela auditoria (§10). */
    const ROTULOS_ACAO: Record<string, string> = {
        salvar: 'Cadastro salvo',
        excluir: 'Cadastro excluído',
        importar: 'Importação',
        estrutura_salvar: 'Estrutura salva',
        estrutura_excluir: 'Estrutura excluída',
        estrutura_vinculo: 'Vínculo salvo',
        enquete_salvar: 'Enquete salva',
        enquete_excluir: 'Registro de enquete excluído',
        caixa_responder: 'Enquete respondida',
        informe_tipo_salvar: 'Tipo de informe salvo',
        informe_tipo_excluir: 'Tipo de informe excluído',
        informe_salvar: 'Informe encaminhado',
        especialidade_salvar: 'Quadro ou especialidade salvo',
        especialidade_excluir: 'Quadro ou especialidade excluído',
    };

    // Separa os três formatos para o template não misturar campos de cada entidade.
    let estrutura = $derived(entidade ? (detalhe as DetalheEstrutura | null) : null);
    let itemEnquete = $derived(enquete || informe ? (detalhe as DetalheEnquete | null) : null);
    let itemEspecialidade = $derived(especialidade ? (detalhe as DetalheEspecialidade | null) : null);
    let grupo = $derived(entidade || enquete || informe || especialidade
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
        const minha = ++geracao;
        detalhe = null;
        historico = [];
        erro = '';
        void (async () => {
            // O tipo de informe mora na mesma tabela do tipo de enquete: o detalhe vem de enquete_detalhar.
            const acao = esp ? 'especialidade_detalhar'
                : (enq || inf) ? 'enquete_detalhar' : ent ? 'estrutura_detalhar' : 'detalhar';
            const payload = esp ? { entidade: esp, id }
                : enq || inf ? { entidade: 'tipo', id }
                    : ent ? { entidade: ent, id } : { tipo: t, id };
            // A trilha usa a entidade da auditoria: grupo/turma/subturma, setor/cargo/vínculo,
            // tipo/modelo/enquete, informe_tipo ou quadro/especialidade.
            const entidadeAuditoria = esp ?? (inf ? 'informe_tipo' : (enq ?? ent ?? t ?? ''));
            const [resposta, respostaHistorico] = await Promise.all([
                operationApi<{ registro: DetalheRegistro | DetalheEstrutura | DetalheEnquete }>(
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
     * Esc fecha o detalhe (camada acima do drawer). Se um <dialog> nativo estiver
     * aberto, ele é a camada de cima e cuida do próprio Esc.
     */
    function aoTeclar(evento: KeyboardEvent): void {
        if (evento.key !== 'Escape' || document.querySelector('dialog[open]')) return;
        aoFechar();
    }

    function data(valor?: number): string {
        return valor ? new Date(valor * 1000).toLocaleString('pt-BR') : '—';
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
                    <dd>{estrutura.usuario || '—'}</dd>
                    <dt>E-mail</dt>
                    <dd>{estrutura.email || '—'}</dd>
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
                    <dd>{estrutura.code || '—'}</dd>
                    <dt>Descrição</dt>
                    <dd>{estrutura.description || '—'}</dd>
                    <dt>Criado em</dt>
                    <dd>{data(estrutura.timecreated)}</dd>
                    <dt>Atualizado em</dt>
                    <dd>{data(estrutura.timemodified)}</dd>
                </dl>
            {/if}
        {:else if itemEnquete}
            <dl>
                <dt>Código</dt>
                <dd>{itemEnquete.code || '—'}</dd>
                {#if itemEnquete.entidade !== 'tipo' || informe}
                    <dt>Descrição</dt>
                    <dd>{itemEnquete.description || '—'}</dd>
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
        {:else if itemEspecialidade}
            <dl>
                <dt>Código</dt>
                <dd>{itemEspecialidade.code || '—'}</dd>
                <dt>Descrição</dt>
                <dd>{itemEspecialidade.description || '—'}</dd>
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
                <dt>Descrição</dt>
                <dd>{grupo.description || '—'}</dd>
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
            <ul class="gs-auditoria" aria-label="Histórico de auditoria">
                {#each historico as linha (linha.id)}
                    <li class="gs-auditoria-item">
                        <div class="gs-auditoria-topo">
                            <strong>{ROTULOS_ACAO[linha.action] ?? linha.action}</strong>
                            <span class="sys-muted">{data(linha.timecreated)}</span>
                        </div>
                        <p class="gs-auditoria-desc">{linha.description || '—'}</p>
                        <p class="gs-auditoria-meta">{linha.usuario}</p>
                        <code class="gs-auditoria-hash" title={`SHA-256: ${linha.hash}`}>{linha.hash.slice(0, 16)}…</code>
                    </li>
                {/each}
            </ul>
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
    .gs-auditoria {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.5rem;
    }
    .gs-auditoria-item {
        border: 1px solid var(--color-base-300);
        border-radius: 0.5rem;
        padding: 0.6rem 0.75rem;
        display: grid;
        gap: 0.2rem;
    }
    .gs-auditoria-topo {
        display: flex;
        align-items: baseline;
        justify-content: space-between;
        gap: 0.75rem;
        flex-wrap: wrap;
    }
    .gs-auditoria-desc,
    .gs-auditoria-meta {
        margin: 0;
        font-size: 0.875rem;
    }
    .gs-auditoria-meta {
        color: var(--sys-muted);
    }
    .gs-auditoria-hash {
        font-size: 0.75rem;
        color: var(--sys-muted);
        word-break: break-all;
    }
</style>
