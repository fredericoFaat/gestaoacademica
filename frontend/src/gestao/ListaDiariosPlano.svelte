<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    // Diários de plano de aprendizagem cadastrados: a lista embutida no fim do
    // formulário do serviço (§13), um diário por evento com os discentes
    // registrados nele. Detalhes abrem na própria linha; Exportar CSV (uma linha
    // por discente), exclusão em lote e Excluir confirmado (§8). Só a gestão.
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { avisarPlanoAlterado } from '../lib/planoAlterado';
    import type { ConfigApp } from '../lib/mount';
    import { SEM_DATA, dataDoCalendario, dataHora } from '../lib/datas';
    import { baixarCsv } from '../lib/csv';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import SelecaoCaixa from '../lib/SelecaoCaixa.svelte';
    import Paginacao from '../lib/Paginacao.svelte';
    import FiltroColuna from '../lib/FiltroColuna.svelte';
    import { casaFiltro } from '../lib/filtros';
    import { paginar, totalPaginas } from '../lib/paginar';

    interface Item {
        id: number;
        title: string;
        sigla?: string;
    }

    interface DiscenteDiario {
        userid: number;
        nome: string;
        observacao: string;
        fatos: Item[];
        metodologias: Item[];
        ementas: Item[];
        conteudos: Item[];
    }

    interface DiarioPlano {
        eventoid: number;
        data: number;
        datacalendario: string;
        starttime: string;
        endtime: string;
        evento: string;
        agenda: string;
        unidades: Item[];
        registradopor: string[];
        timemodified: number;
        discentes: DiscenteDiario[];
    }

    let {
        config,
        versao = 0,
        aoErro,
        aoSucesso,
    }: {
        config: ConfigApp;
        versao?: number;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
    } = $props();

    let diarios = $state<DiarioPlano[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<number[]>([]);
    let selecionados = $state<number[]>([]);
    let abertos = $state<number[]>([]);
    let filtro = $state({ data: '', evento: '', unidade: '', discentes: '', registradopor: '' });

    function quando(d: DiarioPlano): string {
        return `${dataDoCalendario(d.datacalendario, d.data)} · ${d.starttime}–${d.endtime}`;
    }

    function nomes(itens: Item[]): string {
        return itens.map((i) => (i.sigla ? `${i.sigla} — ${i.title}` : i.title)).join(', ');
    }

    function rotulo(d: DiarioPlano): string {
        return `${d.evento || 'Evento'} de ${quando(d)}`;
    }

    let filtrados = $derived(diarios.filter((d) =>
        casaFiltro(quando(d), filtro.data)
        && casaFiltro(`${d.evento} ${d.agenda}`, filtro.evento)
        && casaFiltro(nomes(d.unidades), filtro.unidade)
        && casaFiltro(`${d.discentes.length} ${d.discentes.map((a) => a.nome).join(' ')}`, filtro.discentes)
        && casaFiltro(d.registradopor.join(', '), filtro.registradopor)));
    // Cadastrados paginados de 5 em 5 (§6).
    let pagina = $state(1);
    let paginas = $derived(totalPaginas(filtrados));
    let paginaMostrada = $derived(Math.min(pagina, paginas));
    let visiveis = $derived(paginar(filtrados, pagina));
    let todosDaPagina = $derived(visiveis.length > 0 && visiveis.every((d) => selecionados.includes(d.eventoid)));

    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ diarios: DiarioPlano[] }>(config.apiUrl, config.sesskey, 'diario_listar');
        carregando = false;
        if (r.ok) {
            diarios = r.diarios;
            selecionados = selecionados.filter((id) => diarios.some((d) => d.eventoid === id));
        } else {
            aoErro(r.error);
        }
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });

    function alternarPagina(): void {
        const ids = visiveis.map((d) => d.eventoid);
        selecionados = todosDaPagina
            ? selecionados.filter((id) => !ids.includes(id))
            : [...new Set([...selecionados, ...ids])];
    }

    function alternarDetalhe(id: number): void {
        abertos = abertos.includes(id) ? abertos.filter((a) => a !== id) : [...abertos, id];
    }

    async function excluir(): Promise<void> {
        const alvo = paraExcluir;
        paraExcluir = [];
        if (!alvo.length) return;
        const r = await operationApi<{ total: number }>(config.apiUrl, config.sesskey, 'diario_excluir', { eventoids: alvo });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        selecionados = selecionados.filter((id) => !alvo.includes(id));
        // O selo "N no plano" da matriz e o Plano de aprendizagem relêem.
        avisarPlanoAlterado();
        aoSucesso(alvo.length === 1 ? 'Diário de plano de aprendizagem excluído.'
            : `${alvo.length} diários de plano de aprendizagem excluídos.`);
        await carregar();
    }

    /** CSV com uma linha por discente: a seleção, ou a lista filtrada sem marcação. */
    function exportar(): void {
        const base = selecionados.length ? filtrados.filter((d) => selecionados.includes(d.eventoid)) : filtrados;
        const linhas: string[][] = [[
            'Data', 'Início', 'Término', 'Evento', 'Agenda', 'Unidades didáticas', 'Discente', 'Observações',
            'Fatos observados', 'Metodologias', 'Ementas', 'Conteúdos curriculares', 'Registrado por', 'Atualizado em',
        ]];
        for (const d of base) {
            for (const a of d.discentes) {
                linhas.push([
                    dataDoCalendario(d.datacalendario, d.data), d.starttime, d.endtime, d.evento, d.agenda,
                    nomes(d.unidades), a.nome, a.observacao, nomes(a.fatos), nomes(a.metodologias),
                    nomes(a.ementas), nomes(a.conteudos), d.registradopor.join(', '), dataHora(d.timemodified),
                ]);
            }
        }
        baixarCsv('diarios_plano_aprendizagem.csv', linhas);
    }

    let textoExclusao = $derived.by(() => {
        if (paraExcluir.length === 1) {
            const d = diarios.find((x) => x.eventoid === paraExcluir[0]);
            return `Excluir o diário de plano de aprendizagem do evento "${d ? rotulo(d) : ''}"? O plano de ${d?.discentes.length ?? 0} discente(s) neste evento será apagado.`;
        }
        return `Excluir ${paraExcluir.length} diários de plano de aprendizagem? O plano dos discentes nesses eventos será apagado.`;
    });
</script>

<div aria-busy={carregando}>
    <div class="gs-diarios-barra">
        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" disabled={filtrados.length === 0}
            onclick={exportar}>Exportar CSV{selecionados.length ? ` (${selecionados.length})` : ''}</button>
        {#if selecionados.length}
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-sm"
                onclick={() => (paraExcluir = [...selecionados])}>Excluir selecionados ({selecionados.length})</button>
        {/if}
    </div>
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if diarios.length === 0}
        <p class="sys-vazio">Nenhum diário de plano de aprendizagem cadastrado.</p>
    {:else}
        <div class="gs-lista-tabela">
            <Table hoverable={true} striped={true} border={false}
                class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Diário de plano de aprendizagem">
                <thead>
                    <tr>
                        <th scope="col">
                            <input type="checkbox" checked={todosDaPagina} onchange={alternarPagina}
                                aria-label="Selecionar todos os diários da página" />
                        </th>
                        <th scope="col">Data e horário</th>
                        <th scope="col">Evento</th>
                        <th scope="col">Unidades didáticas</th>
                        <th scope="col">Discentes</th>
                        <th scope="col">Registrado por</th>
                        <th scope="col">Ações</th>
                    </tr>
                    <tr class="gs-filtros">
                        <th scope="col"><span class="sr-only">Filtros</span></th>
                        <FiltroColuna rotulo="Data e horário" bind:valor={filtro.data} />
                        <FiltroColuna rotulo="Evento" bind:valor={filtro.evento} />
                        <FiltroColuna rotulo="Unidades didáticas" bind:valor={filtro.unidade} />
                        <FiltroColuna rotulo="Discentes" bind:valor={filtro.discentes} />
                        <FiltroColuna rotulo="Registrado por" bind:valor={filtro.registradopor} />
                        <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    {#if visiveis.length === 0}
                        <tr>
                            <td colspan="7" class="sys-muted gs-filtro-vazio">
                                Nenhum diário de plano de aprendizagem encontrado com os filtros.
                            </td>
                        </tr>
                    {/if}
                    {#each visiveis as d (d.eventoid)}
                        <TableBodyRow>
                            <td><SelecaoCaixa id={d.eventoid} rotulo={rotulo(d)} bind:selecionados /></td>
                            <td>{quando(d)}</td>
                            <td>
                                {d.evento || SEM_DATA}
                                {#if d.agenda}<div class="sys-muted">{d.agenda}</div>{/if}
                            </td>
                            <td>{nomes(d.unidades) || SEM_DATA}</td>
                            <td>{d.discentes.length}</td>
                            <td>
                                {d.registradopor.join(', ') || SEM_DATA}
                                <div class="sys-muted">Atualizado em {dataHora(d.timemodified)}</div>
                            </td>
                            <td class="gs-acoes">
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    aria-expanded={abertos.includes(d.eventoid)}
                                    aria-controls={`gs-diario-plano-${d.eventoid}`}
                                    onclick={() => alternarDetalhe(d.eventoid)}>
                                    Detalhes<span class="sr-only"> {rotulo(d)}</span>
                                </button>
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                    onclick={() => (paraExcluir = [d.eventoid])}>
                                    Excluir<span class="sr-only"> {rotulo(d)}</span>
                                </button>
                            </td>
                        </TableBodyRow>
                        {#if abertos.includes(d.eventoid)}
                            <tr id={`gs-diario-plano-${d.eventoid}`}>
                                <td colspan="7" class="gs-diarios-detalhe">
                                    <Table border={false} class="sys-tabela"
                                        aria-label={`Discentes do diário: ${rotulo(d)}`}>
                                        <thead>
                                            <tr>
                                                <th scope="col">Discente</th>
                                                <th scope="col">Observações</th>
                                                <th scope="col">Fatos observados</th>
                                                <th scope="col">Metodologias</th>
                                                <th scope="col">Ementas</th>
                                                <th scope="col">Conteúdos curriculares</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {#each d.discentes as a (a.userid)}
                                                <TableBodyRow>
                                                    <td>{a.nome || SEM_DATA}</td>
                                                    <td>{a.observacao || SEM_DATA}</td>
                                                    <td>{nomes(a.fatos) || SEM_DATA}</td>
                                                    <td>{nomes(a.metodologias) || SEM_DATA}</td>
                                                    <td>{nomes(a.ementas) || SEM_DATA}</td>
                                                    <td>{nomes(a.conteudos) || SEM_DATA}</td>
                                                </TableBodyRow>
                                            {/each}
                                        </tbody>
                                    </Table>
                                </td>
                            </tr>
                        {/if}
                    {/each}
                </tbody>
            </Table>
        </div>
        <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="diários de plano de aprendizagem"
            aoMudar={(nova) => (pagina = nova)} />
    {/if}
</div>

<DialogoConfirmacao
    aberto={paraExcluir.length > 0}
    titulo="Excluir diário de plano de aprendizagem"
    mensagem={`${textoExclusao} A ação será registrada no histórico de auditoria e não pode ser desfeita.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = [])}
/>

<style>
    .gs-diarios-barra {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 0.6rem;
        margin-bottom: 0.6rem;
    }
    .gs-diarios-detalhe {
        background: var(--sys-fundo-subtil);
    }
</style>
