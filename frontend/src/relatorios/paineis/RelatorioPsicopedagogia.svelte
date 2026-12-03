<script lang="ts">
    /**
     * Psicopedagogia do Relatório geral (§1).
     *
     * Mostra só os formulários e as enquetes **visíveis para o perfil
     * Psicopedagogo**: aqueles cuja modalidade de formulário marca o perfil em
     * "Perfis que podem selecionar a modalidade" (`modalidadeperfis`) ou, no
     * formulário com informações pessoais, os que gravaram o perfil entre os que
     * leem o conteúdo (`pessoalperfis`, snapshot do envio). A modalidade sem perfil
     * marcado (a antiga "todos os perfis") não entra: o recorte é do que foi
     * configurado para a psicopedagogia.
     *
     * Duas sub-abas: **Formulários** (lista com filtros, campos de cada registro e
     * Exportar CSV) e **Enquetes** (o mesmo Relatório de enquetes, só com as
     * enquetes do perfil). Somente leitura: nada é gravado.
     */
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { tick } from 'svelte';
    import { ClipboardListOutline, FileLinesOutline, LayersOutline } from 'flowbite-svelte-icons';
    import AvisoConteudoRestrito from '../../lib/AvisoConteudoRestrito.svelte';
    import { baixarCsv } from '../../lib/csv';
    import { SEM_DATA, dataCurta, dataHora } from '../../lib/datas';
    import Paginacao from '../../lib/Paginacao.svelte';
    import { paginaEfetiva, paginar, totalPaginas } from '../../lib/paginar';
    import Selo from '../../lib/ui/Selo.svelte';
    import type { ResumoInforme } from '../tipos';
    import RelatorioEnquetesFormulario from './RelatorioEnquetesFormulario.svelte';

    let { informes }: { informes: ResumoInforme[] } = $props();

    /** Chave do perfil (autorizacoes::PERFIL_PSICOPEDAGOGO). */
    const PERFIL = 'psicopedagogo';

    function visivelAoPerfil(informe: ResumoInforme): boolean {
        return (informe.modalidadeperfis ?? []).includes(PERFIL)
            || (!!informe.pessoal && (informe.pessoalperfis ?? []).includes(PERFIL));
    }

    let doPerfil = $derived(informes.filter(visivelAoPerfil));
    let formularios = $derived(doPerfil.filter((informe) => informe.natureza !== 'enquete'));
    let enquetes = $derived(doPerfil.filter((informe) => informe.natureza === 'enquete'));

    type Aba = 'formularios' | 'enquetes';
    let aba = $state<Aba>('formularios');
    let botoesAba = $state<HTMLButtonElement[]>([]);
    let abas = $derived<{ chave: Aba; rotulo: string }[]>([
        { chave: 'formularios', rotulo: `Formulários (${formularios.length})` },
        { chave: 'enquetes', rotulo: `Enquetes (${enquetes.length})` },
    ]);

    async function teclarAba(evento: KeyboardEvent, indice: number): Promise<void> {
        const total = abas.length;
        const proximo = evento.key === 'ArrowRight' ? (indice + 1) % total
            : evento.key === 'ArrowLeft' ? (indice - 1 + total) % total
                : evento.key === 'Home' ? 0
                    : evento.key === 'End' ? total - 1 : -1;
        if (proximo < 0) return;
        evento.preventDefault();
        aba = abas[proximo].chave;
        await tick();
        botoesAba[proximo]?.focus();
    }

    // ---- Formulários ----
    type Situacao = 'todas' | 'analise' | 'arquivo' | 'arquivadas';
    let filtroModalidade = $state('');
    let filtroSituacao = $state<Situacao>('todas');
    let busca = $state('');
    let pagina = $state(1);
    let selecionados = $state<number[]>([]);
    let abertoId = $state<number | null>(null);
    let painelDetalhe = $state<HTMLElement | null>(null);
    let gatilhoDetalhe: HTMLElement | null = null;

    let modalidades = $derived([...new Set(formularios.map((f) => f.modalidade || ''))]
        .filter(Boolean)
        .sort((a, b) => a.localeCompare(b, 'pt-BR')));

    function situacao(informe: ResumoInforme): { texto: string; tom: 'sucesso' | 'info' | 'aviso' | 'neutro' } {
        if (informe.arquivada) return { texto: 'Arquivado', tom: 'sucesso' };
        const etapa = informe.etapaatual;
        if (!etapa) return { texto: 'Sem etapa', tom: 'neutro' };
        if (etapa.tipo === 'arquivamento') return { texto: 'Para arquivo', tom: 'aviso' };
        return { texto: `Em análise (${informe.etapasconcluidas + 1} de ${informe.etapastotal})`, tom: 'info' };
    }

    function normalizar(texto: string): string {
        return texto.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    }

    let filtrados = $derived(formularios.filter((informe) => {
        if (filtroModalidade && (informe.modalidade || '') !== filtroModalidade) return false;
        const sit = situacao(informe).texto;
        if (filtroSituacao === 'analise' && !sit.startsWith('Em análise')) return false;
        if (filtroSituacao === 'arquivo' && sit !== 'Para arquivo') return false;
        if (filtroSituacao === 'arquivadas' && sit !== 'Arquivado') return false;
        const termo = normalizar(busca.trim());
        if (termo && !normalizar([informe.title, informe.modalidade ?? '', informe.tipo].join(' ')).includes(termo)) {
            return false;
        }
        return true;
    }));

    $effect(() => {
        void [filtroModalidade, filtroSituacao, busca];
        pagina = 1;
    });
    $effect(() => {
        if (abertoId !== null && !filtrados.some((f) => f.id === abertoId)) abertoId = null;
    });

    let algumFiltro = $derived(filtroModalidade !== '' || filtroSituacao !== 'todas' || busca.trim() !== '');
    let paginas = $derived(totalPaginas(filtrados));
    let paginaMostrada = $derived(paginaEfetiva(pagina, paginas));
    let visiveis = $derived(paginar(filtrados, paginaMostrada));
    let todosMarcados = $derived(visiveis.length > 0 && visiveis.every((f) => selecionados.includes(f.id)));
    let alvo = $derived(selecionados.length ? filtrados.filter((f) => selecionados.includes(f.id)) : filtrados);
    let aberto = $derived(abertoId === null ? null : filtrados.find((f) => f.id === abertoId) ?? null);

    let kpis = $derived({
        total: filtrados.length,
        analise: filtrados.filter((f) => situacao(f).texto.startsWith('Em análise')).length,
        arquivo: filtrados.filter((f) => situacao(f).texto === 'Para arquivo').length,
        arquivados: filtrados.filter((f) => f.arquivada).length,
    });

    function limparFiltros(): void {
        filtroModalidade = '';
        filtroSituacao = 'todas';
        busca = '';
    }

    function alternar(id: number): void {
        selecionados = selecionados.includes(id) ? selecionados.filter((x) => x !== id) : [...selecionados, id];
    }

    function selecionarPagina(): void {
        const ids = visiveis.map((f) => f.id);
        selecionados = todosMarcados
            ? selecionados.filter((id) => !ids.includes(id))
            : [...new Set([...selecionados, ...ids])];
    }

    type Campo = NonNullable<ResumoInforme['campos']>[number];

    function valorCampo(campo: Campo): string {
        if (campo.tipo === 'arquivo') return campo.arquivo?.nome ?? SEM_DATA;
        if (!campo.valor) return SEM_DATA;
        if (campo.tipo === 'data') return `${campo.valor.slice(8, 10)}/${campo.valor.slice(5, 7)}/${campo.valor.slice(0, 4)}`;
        return campo.sigla ? `${campo.valor} — ${campo.sigla}` : campo.valor;
    }

    /** Campos do formulário agrupados pela coluna da modalidade (o rótulo é só texto de apoio). */
    function colunas(informe: ResumoInforme): { titulo: string; campos: Campo[] }[] {
        const lista = informe.campos ?? [];
        const nomes = [...new Set(lista.map((c) => c.coluna ?? ''))];
        return nomes.map((nome, indice) => ({
            titulo: nome || (nomes.length > 1 ? `Coluna ${indice + 1}` : 'Campos do formulário'),
            campos: lista.filter((c) => (c.coluna ?? '') === nome),
        }));
    }

    /** CSV: uma linha por formulário e, abaixo, uma linha por campo preenchido. */
    function exportar(): void {
        const linhas: string[][] = [['Formulário', 'Modalidade de formulário', 'Modalidade de fluxo', 'Situação',
            'Informações pessoais', 'Criado em']];
        for (const informe of alvo) {
            linhas.push([informe.title, informe.modalidade ?? '', informe.tipo, situacao(informe).texto,
                informe.pessoal ? 'Sim' : 'Não', dataHora(informe.timecreated)]);
        }
        const campos = alvo.flatMap((informe) => (informe.campos ?? [])
            .filter((campo) => campo.tipo !== 'rotulo')
            .map((campo) => [informe.title, campo.coluna ?? '', campo.nome, valorCampo(campo)]));
        if (campos.length) {
            linhas.push([], ['Formulário', 'Coluna', 'Campo', 'Valor'], ...campos);
        }
        baixarCsv('relatorio-psicopedagogia-formularios.csv', linhas);
    }

    async function abrir(id: number, evento: MouseEvent): Promise<void> {
        gatilhoDetalhe = evento.currentTarget as HTMLElement;
        abertoId = id;
        await tick();
        painelDetalhe?.focus();
        painelDetalhe?.scrollIntoView({ block: 'start', behavior: 'smooth' });
    }

    async function fechar(): Promise<void> {
        abertoId = null;
        await tick();
        gatilhoDetalhe?.focus();
    }
</script>

<div class="gs-rp-barra">
    <p class="sys-muted gs-rp-nota">
        Formulários e enquetes cuja modalidade de formulário marca o perfil <strong>Psicopedagogo</strong> (ou que
        guardam informações pessoais lidas por ele).
    </p>
    <div class="gs-md-abas" role="tablist" aria-label="Seções da psicopedagogia">
        {#each abas as item, indice (item.chave)}
            <button type="button" role="tab" id={`gs-rp-aba-${item.chave}`}
                aria-controls={`gs-rp-painel-${item.chave}`}
                aria-selected={aba === item.chave}
                tabindex={aba === item.chave ? 0 : -1}
                class="gs-md-aba"
                bind:this={botoesAba[indice]}
                onclick={() => (aba = item.chave)}
                onkeydown={(evento) => teclarAba(evento, indice)}>
                {#if item.chave === 'formularios'}<FileLinesOutline />{:else}<ClipboardListOutline />{/if}
                <span>{item.rotulo}</span>
            </button>
        {/each}
    </div>
</div>

<div role="tabpanel" id={`gs-rp-painel-${aba}`} aria-labelledby={`gs-rp-aba-${aba}`}>
    {#if aba === 'enquetes'}
        <RelatorioEnquetesFormulario {enquetes} />
    {:else}
        <div class="gs-md-corpo gs-rp-corpo">
            <aside class="gs-md-lateral" aria-label="Filtros dos formulários">
                <h4 class="gs-md-secao">Filtros</h4>
                <div class="gs-md-campos gs-rp-filtros">
                    <div class="gs-rp-campo">
                        <label class="sys-label" for="gs-rp-modalidade">Modalidade de formulário</label>
                        <select id="gs-rp-modalidade" class="sys-selecao gs-rp-select" bind:value={filtroModalidade}>
                            <option value="">Todas as modalidades</option>
                            {#each modalidades as modalidade (modalidade)}
                                <option value={modalidade}>{modalidade}</option>
                            {/each}
                        </select>
                    </div>
                    <div class="gs-rp-campo">
                        <label class="sys-label" for="gs-rp-situacao">Situação</label>
                        <select id="gs-rp-situacao" class="sys-selecao gs-rp-select" bind:value={filtroSituacao}>
                            <option value="todas">Todas</option>
                            <option value="analise">Em análise</option>
                            <option value="arquivo">Para arquivo</option>
                            <option value="arquivadas">Arquivados</option>
                        </select>
                    </div>
                    <div class="gs-rp-campo">
                        <label class="sys-label" for="gs-rp-busca">Buscar</label>
                        <input id="gs-rp-busca" type="search" class="sys-campo gs-rp-select"
                            placeholder="Título ou modalidade" bind:value={busca} />
                    </div>
                    {#if algumFiltro}
                        <div>
                            <button type="button" class="gs-md-botao gs-md-botao-contorno gs-rp-btn" onclick={limparFiltros}>
                                Limpar filtros
                            </button>
                        </div>
                    {/if}
                </div>
            </aside>

            <section class="gs-md-conteudo" aria-labelledby="gs-rp-titulo">
                <h4 class="gs-md-secao" id="gs-rp-titulo">Formulários da psicopedagogia</h4>

                {#if formularios.length === 0}
                    <div class="gs-md-painel gs-rp-vazio">
                        <span class="gs-rp-vazio-icone" aria-hidden="true"><LayersOutline /></span>
                        <p class="gs-md-nota">
                            Nenhum formulário encaminhado com modalidade visível para o perfil Psicopedagogo (ou o seu
                            perfil não lê o relatório de formulários).
                        </p>
                    </div>
                {:else}
                    <dl class="gs-md-indicadores gs-rp-indicadores" aria-label="Indicadores dos formulários">
                        <div class="gs-md-indicador"><dt>Formulários</dt><dd>{kpis.total}</dd></div>
                        <div class="gs-md-indicador"><dt>Em análise</dt><dd>{kpis.analise}</dd></div>
                        <div class="gs-md-indicador"><dt>Para arquivo</dt><dd>{kpis.arquivo}</dd></div>
                        <div class="gs-md-indicador"><dt>Arquivados</dt><dd>{kpis.arquivados}</dd></div>
                    </dl>

                    <section class="gs-md-painel gs-rp-bloco" aria-labelledby="gs-rp-lista-titulo">
                        <div class="gs-rp-bloco-cabecalho">
                            <h5 id="gs-rp-lista-titulo" class="gs-rp-bloco-titulo">Formulários encaminhados</h5>
                            {#if filtrados.length}
                                <div class="gs-rp-acoes">
                                    <button type="button" class="gs-md-botao gs-md-botao-contorno gs-rp-btn"
                                        onclick={selecionarPagina}>
                                        {todosMarcados ? 'Limpar seleção' : `Selecionar todas (${visiveis.length})`}
                                    </button>
                                    <button type="button" class="gs-md-botao gs-md-botao-contorno gs-rp-btn" onclick={exportar}>
                                        Exportar CSV ({alvo.length})
                                    </button>
                                </div>
                            {/if}
                        </div>

                        {#if filtrados.length === 0}
                            <p class="gs-md-vazio">Nenhum formulário para os filtros escolhidos.</p>
                        {:else}
                            <div class="overflow-x-auto">
                                <Table hoverable={true} striped={false} border={false} class="sys-tabela"
                                    aria-label="Formulários da psicopedagogia">
                                    <thead>
                                        <tr>
                                            <th scope="col"><span class="sr-only">Selecionar</span></th>
                                            <th scope="col">Formulário / Modalidade</th>
                                            <th scope="col">Criado em</th>
                                            <th scope="col">Situação</th>
                                            <th scope="col"><span class="sr-only">Detalhes</span></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {#each visiveis as informe (informe.id)}
                                            {@const sit = situacao(informe)}
                                            <TableBodyRow class={abertoId === informe.id ? 'gs-linha-ativa' : ''}>
                                                <td>
                                                    <input type="checkbox" class="sys-caixa-selecao"
                                                        aria-label={`Selecionar ${informe.title}`}
                                                        checked={selecionados.includes(informe.id)}
                                                        onchange={() => alternar(informe.id)} />
                                                </td>
                                                <td>
                                                    <strong>{informe.title}</strong>
                                                    <span class="gs-rp-sub">
                                                        {informe.modalidade || SEM_DATA} · {informe.tipo || SEM_DATA}
                                                    </span>
                                                    {#if informe.pessoal}
                                                        <Selo tom="aviso" tamanho="sm">Informações pessoais</Selo>
                                                    {/if}
                                                </td>
                                                <td class="gs-rp-nowrap">{dataCurta(informe.timecreated)}</td>
                                                <td><Selo tom={sit.tom} tamanho="sm">{sit.texto}</Selo></td>
                                                <td>
                                                    <button type="button" class="gs-md-botao gs-md-botao-contorno gs-rp-btn"
                                                        onclick={(e) => void abrir(informe.id, e)}>
                                                        Detalhes<span class="sr-only"> {informe.title}</span>
                                                    </button>
                                                </td>
                                            </TableBodyRow>
                                        {/each}
                                    </tbody>
                                </Table>
                            </div>
                            <div class="gs-rp-rodape">
                                <span class="sys-muted">
                                    {filtrados.length} {filtrados.length === 1 ? 'formulário' : 'formulários'}
                                    {selecionados.length ? ` · ${selecionados.length} marcado(s)` : ''}
                                </span>
                                <Paginacao pagina={paginaMostrada} {paginas} rotulo="formulários"
                                    aoMudar={(nova) => (pagina = nova)} />
                            </div>
                        {/if}
                    </section>

                    {#if aberto}
                        <section class="gs-md-painel gs-rp-bloco gs-detalhe-pagina" aria-labelledby="gs-rp-detalhe-titulo"
                            tabindex="-1" bind:this={painelDetalhe}>
                            <div class="gs-rp-bloco-cabecalho">
                                <h5 id="gs-rp-detalhe-titulo" class="gs-rp-bloco-titulo">Detalhes · {aberto.title}</h5>
                                <button type="button" class="gs-md-botao gs-md-botao-contorno gs-rp-btn"
                                    onclick={() => void fechar()}>
                                    Fechar
                                </button>
                            </div>
                            <p class="sys-muted gs-rp-sem-margem">
                                {aberto.modalidade || SEM_DATA} · criado em {dataHora(aberto.timecreated)} ·
                                {situacao(aberto).texto}
                                {#if aberto.etapaatual} · etapa atual com {aberto.etapaatual.usuario}{/if}
                            </p>
                            {#if aberto.conteudorestrito}
                                <AvisoConteudoRestrito />
                            {:else if (aberto.campos ?? []).length === 0}
                                <p class="gs-md-vazio">O formulário não tem campos preenchidos.</p>
                            {:else}
                                {#each colunas(aberto) as coluna, indice (indice)}
                                    <h6 class="gs-rp-coluna">{coluna.titulo}</h6>
                                    <dl class="gs-rp-campos">
                                        {#each coluna.campos as campo (campo.ordem)}
                                            {#if campo.tipo === 'rotulo'}
                                                <dt class="sys-muted gs-rp-rotulo">{campo.nome}</dt>
                                                <dd></dd>
                                            {:else}
                                                <dt>{campo.nome}</dt>
                                                <dd>
                                                    {#if campo.tipo === 'arquivo' && campo.arquivo}
                                                        <a class="sys-botao sys-botao-contorno sys-botao-sm" href={campo.arquivo.url}>
                                                            Abrir {campo.arquivo.nome}
                                                        </a>
                                                    {:else}
                                                        {valorCampo(campo)}
                                                    {/if}
                                                </dd>
                                            {/if}
                                        {/each}
                                    </dl>
                                {/each}
                            {/if}
                        </section>
                    {/if}
                {/if}
            </section>
        </div>
    {/if}
</div>

<style>
    .gs-rp-barra {
        display: grid;
        gap: 0.5rem;
        padding: 0.75rem 1.25rem;
        border-bottom: 1px solid var(--color-base-300);
    }
    .gs-rp-nota,
    .gs-rp-sem-margem {
        margin: 0;
    }
    .gs-rp-corpo {
        grid-template-columns: 20rem minmax(0, 1fr);
    }
    .gs-rp-campo {
        display: grid;
        gap: 0.15rem;
        min-width: 0;
    }
    .gs-rp-select {
        width: 100%;
        min-width: 0;
        border-radius: 0;
        font-size: 0.84rem;
    }
    .gs-rp-btn {
        padding: 0.3rem 0.65rem;
        font-size: 0.8rem;
    }
    .gs-rp-indicadores {
        grid-template-columns: repeat(auto-fit, minmax(9rem, 1fr));
    }
    .gs-rp-bloco {
        display: grid;
        gap: 0.75rem;
        align-content: start;
        background: var(--sys-superficie);
    }
    .gs-rp-bloco-cabecalho {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-start;
        justify-content: space-between;
        gap: 0.5rem 0.75rem;
        padding-bottom: 0.5rem;
        border-bottom: 1px solid var(--color-base-200);
    }
    .gs-rp-bloco-titulo {
        margin: 0;
        font-size: 0.85rem;
        font-weight: 700;
        letter-spacing: 0.02em;
        text-transform: uppercase;
        color: var(--color-primary-800);
    }
    .gs-rp-acoes {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem;
    }
    .gs-rp-sub {
        display: block;
        font-size: 0.8rem;
        color: var(--sys-muted);
    }
    .gs-rp-nowrap {
        white-space: nowrap;
    }
    .gs-rp-rodape {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
    }
    .gs-rp-vazio {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 0.6rem;
        padding: 2.25rem 1rem;
        text-align: center;
        background: var(--sys-fundo-subtil);
    }
    .gs-rp-vazio-icone {
        display: grid;
        place-items: center;
        width: 2.75rem;
        height: 2.75rem;
        border: 1px solid var(--color-primary-200);
        background: var(--color-primary-50);
        color: var(--color-primary-700);
    }
    .gs-rp-vazio-icone :global(svg) {
        width: 1.4rem;
        height: 1.4rem;
    }
    .gs-rp-coluna {
        margin: 0.25rem 0 0;
        font-size: 0.8rem;
        font-weight: 700;
        text-transform: uppercase;
        color: var(--color-primary-700);
    }
    .gs-rp-campos {
        display: grid;
        grid-template-columns: minmax(10rem, 16rem) minmax(0, 1fr);
        gap: 0.35rem 0.75rem;
        margin: 0;
    }
    .gs-rp-campos dt {
        font-weight: 600;
    }
    .gs-rp-campos dd {
        margin: 0;
        white-space: pre-wrap;
        overflow-wrap: anywhere;
    }
    .gs-rp-campos dt.gs-rp-rotulo {
        grid-column: 1 / -1;
        font-weight: 400;
    }
    .gs-rp-campos dt.gs-rp-rotulo + dd {
        display: none;
    }
    @media (max-width: 900px) {
        .gs-rp-corpo {
            grid-template-columns: minmax(0, 1fr);
        }
        .gs-rp-campos {
            grid-template-columns: minmax(0, 1fr);
        }
    }
</style>
