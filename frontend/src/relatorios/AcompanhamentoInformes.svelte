<script lang="ts">
    /**
     * Acompanhamento: informes a que a pessoa escolhida se relaciona, com os
     * detalhes de cada registro — criador, acompanhante do fluxo, responsável por
     * etapa ou participante da troca de informações. Compartilhado pelo Relatório
     * discente e pelo docente: as duas seções têm a bottom navigation
     * com a mesma aba.
     */
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { dataHora, SEM_DATA } from '../lib/datas';
    import Alerta from '../lib/ui/Alerta.svelte';
    import Selo from '../lib/ui/Selo.svelte';
    import AvisoConteudoRestrito from '../lib/AvisoConteudoRestrito.svelte';
    import CartaoPainel from './dashboard/CartaoPainel.svelte';

    let {
        config,
        userid = 0,
        nomeUsuario = '',
        mostrarNota = true,
    }: {
        config: ConfigApp;
        userid?: number;
        nomeUsuario?: string;
        /** Texto de apoio "Formulários em que … aparece como …" (o Relatório discente o oculta). */
        mostrarNota?: boolean;
    } = $props();

    /** Campo do informe como o detalhe devolve (snapshot da modalidade + preenchimento). */
    interface CampoInforme {
        ordem: number;
        nome: string;
        tipo: string;
        valor: string;
        sigla?: string;
        arquivo?: { nome: string; url: string } | null;
        preenchidopor?: string;
    }

    interface EtapaInforme {
        id: number;
        ordem: number;
        tipo: string;
        usuario: string;
        situacao: string;
        timeconcluida: number;
    }

    interface ParecerInforme {
        usuario: string;
        parecer: string;
        timemodified: number;
    }

    interface InformeAcompanhamento {
        id: number;
        /** Formulário com informações pessoais que quem lê o relatório não vê (§11). */
        conteudorestrito?: boolean;
        title: string;
        tipo: string;
        modalidadetextonome: string;
        modalidadenome: string;
        campos: CampoInforme[];
        checklist: { ordem: number; texto: string; cumprido: boolean }[];
        arquivado: boolean;
        timecreated: number;
        arquivadaem: number;
        arquivadapor: string;
        criadopor: string;
        etapas: EtapaInforme[];
        pareceres: ParecerInforme[];
        arquivo: { nome: string; url: string; tamanho: number } | null;
        acompanhante?: string;
        relacoes: string[];
    }

    const SEM_MODALIDADE = '__sem__';

    let informes = $state<InformeAcompanhamento[]>([]);
    let carregando = $state(false);
    let erro = $state('');
    let alvoCarregado = $state(0);
    let modalidadeFiltro = $state('');

    let modalidadesDisponiveis = $derived(
        [...new Set(informes.map((item) => item.modalidadetextonome?.trim() ?? '').filter(Boolean))]
            .sort((a, b) => a.localeCompare(b, 'pt-BR')),
    );
    let temSemModalidade = $derived(
        informes.some((item) => !(item.modalidadetextonome?.trim() ?? '')),
    );
    let informesFiltrados = $derived(
        modalidadeFiltro === ''
            ? informes
            : modalidadeFiltro === SEM_MODALIDADE
                ? informes.filter((item) => !(item.modalidadetextonome?.trim() ?? ''))
                : informes.filter((item) => (item.modalidadetextonome?.trim() ?? '') === modalidadeFiltro),
    );

    // A carga acompanha a pessoa escolhida no seletor da seção.
    $effect(() => {
        if (userid <= 0) {
            informes = [];
            erro = '';
            alvoCarregado = 0;
            modalidadeFiltro = '';
            return;
        }
        if (alvoCarregado === userid) {
            return;
        }
        alvoCarregado = userid;
        modalidadeFiltro = '';
        void carregar(userid);
    });

    /** Informes do usuário: criador, acompanhante, etapa ou reenvio. */
    async function carregar(alvo: number): Promise<void> {
        carregando = true;
        erro = '';
        const resposta = await operationApi<{ informes: InformeAcompanhamento[] }>(
            config.apiUrl, config.sesskey, 'historico_informes', { userid: alvo });
        carregando = false;
        // Resposta atrasada de outra pessoa não pinta a aba atual.
        if (alvo !== userid) {
            return;
        }
        if (!resposta.ok) {
            informes = [];
            erro = resposta.error;
            return;
        }
        informes = resposta.informes ?? [];
    }

    /** Etapa pendente = etapa atual do fluxo do informe. */
    function etapaAtual(informe: InformeAcompanhamento): EtapaInforme | null {
        return informe.etapas.find((etapa) => etapa.situacao === 'pendente') ?? null;
    }

    function rotuloEtapa(tipo: string): string {
        return tipo === 'arquivamento' ? 'Arquivamento' : 'Análise';
    }
</script>

<CartaoPainel titulo="Acompanhamento" id="gs-historico-acompanhamento">
    {#if !userid}
        <p class="sys-vazio">Selecione uma pessoa para ver os formulários a que ela se relaciona.</p>
    {:else}
        {#if mostrarNota}
            <p class="sys-muted gs-historico-nota">
                Formulários em que {nomeUsuario || 'a pessoa escolhida'} aparece como criador, acompanhante do
                fluxo, responsável por uma etapa ou participante da troca de informações.
            </p>
        {/if}
        {#if erro}
            <Alerta tom="erro" papel="alert">{erro}</Alerta>
        {/if}
        {#if carregando}
            <p class="sys-muted" role="status" aria-busy="true">Carregando os formulários…</p>
        {:else if informes.length === 0}
            <p class="sys-vazio">Nenhum formulário relacionado a esta pessoa.</p>
        {:else}
            <div class="gs-acompanhamento-filtros">
                <label class="gs-filtro">
                    <span>Modalidade de formulário</span>
                    <select class="sys-selecao sys-selecao-sm" bind:value={modalidadeFiltro}
                        aria-label="Filtrar por modalidade de formulário">
                        <option value="">Todas as modalidades</option>
                        {#each modalidadesDisponiveis as modalidade (modalidade)}
                            <option value={modalidade}>{modalidade}</option>
                        {/each}
                        {#if temSemModalidade}
                            <option value={SEM_MODALIDADE}>Sem modalidade</option>
                        {/if}
                    </select>
                </label>
            </div>
            {#if informesFiltrados.length === 0}
                <p class="sys-vazio">Nenhum formulário desta modalidade relacionado a esta pessoa.</p>
            {:else}
                <p class="sys-muted gs-historico-nota">
                    {modalidadeFiltro
                        ? `${informesFiltrados.length} de ${informes.length}`
                        : informes.length} formulário(s) relacionado(s).
                </p>
                {#each informesFiltrados as informe (informe.id)}
                {@const pendente = etapaAtual(informe)}
                <details class="gs-historico-informe">
                    <summary>
                        <span class="gs-historico-nome">
                            {informe.title}
                            {#if informe.modalidadetextonome}
                                <span class="sys-muted">{informe.modalidadetextonome}</span>
                            {/if}
                        </span>
                        <span class="gs-historico-marcas">
                            <Selo tom={informe.arquivado ? 'sucesso' : 'info'} tamanho="sm">
                                {informe.arquivado ? 'Arquivado' : 'Em fluxo'}
                            </Selo>
                            {#each informe.relacoes as relacao (relacao)}
                                <Selo tom="aviso" tamanho="sm">{relacao}</Selo>
                            {/each}
                        </span>
                    </summary>

                    {#if informe.conteudorestrito}
                        <AvisoConteudoRestrito />
                    {/if}
                    <dl class="gs-historico-informe-campos">
                        <dt>Modalidade de fluxo</dt>
                        <dd>{informe.tipo || SEM_DATA}</dd>
                        <dt>Criado por</dt>
                        <dd>{informe.criadopor || SEM_DATA}</dd>
                        <dt>Criado em</dt>
                        <dd>{dataHora(informe.timecreated)}</dd>
                        <dt>Etapa atual</dt>
                        <dd>
                            {#if pendente}
                                {rotuloEtapa(pendente.tipo)} — {pendente.usuario || SEM_DATA}
                            {:else}
                                {informe.arquivado ? 'Fluxo encerrado' : SEM_DATA}
                            {/if}
                        </dd>
                        {#if informe.arquivado}
                            <dt>Arquivado em</dt>
                            <dd>
                                {dataHora(informe.arquivadaem)}
                                {informe.arquivadapor ? ` por ${informe.arquivadapor}` : ''}
                            </dd>
                        {/if}
                        {#if informe.acompanhante}
                            <dt>Acompanhado por</dt>
                            <dd>{informe.acompanhante}</dd>
                        {/if}
                    </dl>

                    {#if informe.campos.length}
                        <h4 class="gs-historico-informe-titulo">Campos do formulário</h4>
                        <dl class="gs-historico-informe-campos">
                            {#each informe.campos as campo (campo.ordem)}
                                <dt>{campo.nome}{campo.sigla ? ` (${campo.sigla})` : ''}</dt>
                                <dd>
                                    {#if campo.tipo === 'arquivo' && campo.arquivo}
                                        <a href={campo.arquivo.url}>{campo.arquivo.nome}</a>
                                    {:else}
                                        {campo.valor || SEM_DATA}
                                    {/if}
                                </dd>
                            {/each}
                        </dl>
                    {/if}

                    {#if informe.checklist.length}
                        <h4 class="gs-historico-informe-titulo">
                            Check-list ({informe.checklist.filter((item) => item.cumprido).length}
                            de {informe.checklist.length})
                        </h4>
                        <ul class="gs-historico-informe-lista">
                            {#each informe.checklist as item (item.ordem)}
                                <li class="gs-historico-cumprido-item"
                                    class:gs-historico-cumprido={item.cumprido}>{item.texto}</li>
                            {/each}
                        </ul>
                    {/if}

                    {#if informe.etapas.length}
                        <h4 class="gs-historico-informe-titulo">Fluxo</h4>
                        <div class="overflow-x-auto">
                            <Table hoverable={true} striped={true} border={false} class="sys-tabela">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Etapa</th>
                                        <th>Responsável</th>
                                        <th>Situação</th>
                                        <th>Concluída em</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {#each informe.etapas as etapa (etapa.id)}
                                        {@const atual = pendente?.id === etapa.id}
                                        <TableBodyRow>
                                            <td>{etapa.ordem}</td>
                                            <td>{rotuloEtapa(etapa.tipo)}</td>
                                            <td>{etapa.usuario || SEM_DATA}</td>
                                            <td>
                                                {etapa.situacao === 'concluida'
                                                    ? 'Concluída'
                                                    : atual ? 'Etapa atual' : 'Aguardando'}
                                            </td>
                                            <td>{etapa.timeconcluida > 0 ? dataHora(etapa.timeconcluida) : SEM_DATA}</td>
                                        </TableBodyRow>
                                    {/each}
                                </tbody>
                            </Table>
                        </div>
                    {/if}

                    {#if informe.pareceres.length}
                        <h4 class="gs-historico-informe-titulo">Pareceres</h4>
                        <ul class="gs-historico-informe-lista">
                            {#each informe.pareceres as parecer, indice (indice)}
                                <li>
                                    <strong>{parecer.usuario || SEM_DATA}</strong>
                                    <span class="sys-muted"> · {dataHora(parecer.timemodified)}</span>
                                    <div>{parecer.parecer}</div>
                                </li>
                            {/each}
                        </ul>
                    {/if}

                    {#if informe.arquivo}
                        <p class="gs-historico-informe-anexo">
                            <strong>Anexo:</strong>
                            <a href={informe.arquivo.url}>{informe.arquivo.nome}</a>
                        </p>
                    {/if}
                </details>
            {/each}
        {/if}
        {/if}
    {/if}
</CartaoPainel>

<style>
    .gs-acompanhamento-filtros {
        display: flex;
        flex-wrap: wrap;
        gap: 0.6rem;
        margin-bottom: 0.75rem;
    }

    /* Um informe por accordion, como os cursos e diários do histórico. */
    .gs-historico-informe {
        border-top: 1px solid var(--color-base-300);
        padding: 0.6rem 0;
    }

    .gs-historico-informe:first-of-type {
        border-top: 0;
    }

    .gs-historico-informe > summary {
        cursor: pointer;
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem 0.6rem;
        align-items: baseline;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-historico-informe > summary:focus-visible {
        outline: 2px solid var(--sys-acento);
        outline-offset: 2px;
    }

    .gs-historico-informe-titulo {
        margin: 0.7rem 0 0.35rem;
        font-size: 0.85rem;
    }

    .gs-historico-informe-campos {
        display: grid;
        grid-template-columns: minmax(8rem, 14rem) minmax(0, 1fr);
        gap: 0.3rem 0.75rem;
        margin: 0.5rem 0 0;
        font-size: 0.82rem;
    }

    .gs-historico-informe-campos dt {
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-historico-informe-campos dd {
        margin: 0;
    }

    .gs-historico-informe-lista {
        margin: 0.35rem 0;
        padding-left: 1.25rem;
        font-size: 0.82rem;
    }

    .gs-historico-cumprido {
        text-decoration: line-through;
        color: var(--sys-texto-muted);
    }

    .gs-historico-informe-anexo {
        margin: 0.6rem 0 0;
        font-size: 0.82rem;
    }
</style>
