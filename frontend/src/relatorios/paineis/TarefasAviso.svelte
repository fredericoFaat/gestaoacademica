<script lang="ts">
    /**
     * Relatório de avisos — Análise e Arquivo numa tabela só (§11).
     *
     * Junta, por registro, as listas de `analise_listar` e `arquivo_listar` da
     * modalidade `publicacao` (as mesmas dos apps de Análise e de Arquivo: com
     * `manage` vêm todos os avisos; sem ele, só os que têm etapa do usuário) e dá a
     * cada aviso uma situação, filtrável: **Em análise** (a análise do usuário ainda
     * está aberta), **Analisada**, **Pendente** (o arquivamento do usuário está
     * aberto) e **Arquivada**. Os botões da linha abrem os mesmos modais da Caixa
     * (`AnalisesEnquete`/`ArquivoEnquete` embutidos, só o modal).
     */
    import { onMount, tick } from 'svelte';
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { operationApi } from '../../lib/api';
    import type { ConfigApp } from '../../lib/mount';
    import Selo from '../../lib/ui/Selo.svelte';
    import Paginacao from '../../lib/Paginacao.svelte';
    import { paginar, totalPaginas } from '../../lib/paginar';
    import { SEM_DATA, dataHora } from '../../lib/datas';
    import AnalisesEnquete from '../../analises/AnalisesEnquete.svelte';
    import ArquivoEnquete from '../../arquivo/ArquivoEnquete.svelte';

    type Situacao = 'em_analise' | 'analisada' | 'pendente' | 'arquivada';
    type Etapa = { tipo: string; situacao: string; usuario?: string; ordem: number };
    type ItemAnalise = { enqueteid: number; title: string; enviado: boolean; etapas: Etapa[] };
    type ItemArquivo = { enqueteid: number; title: string; status: string; timemodified: number; etapas: Etapa[] };
    type Linha = {
        enqueteid: number;
        titulo: string;
        situacao: Situacao;
        etapaAtual: string;
        data: number;
        analise: boolean;
        arquivo: boolean;
    };

    let {
        config,
        aoAviso,
        aoAtualizar = null,
    }: {
        config: ConfigApp;
        aoAviso: (tipo: 'success' | 'error', texto: string) => void;
        /** Depois de concluir análise ou arquivamento: o relatório recarrega. */
        aoAtualizar?: (() => void | Promise<void>) | null;
    } = $props();

    const ROTULOS: Record<Situacao, string> = {
        em_analise: 'Em análise',
        analisada: 'Analisada',
        pendente: 'Pendente',
        arquivada: 'Arquivada',
    };
    const TOM: Record<Situacao, 'aviso' | 'sucesso' | 'info'> = {
        em_analise: 'aviso',
        analisada: 'info',
        pendente: 'aviso',
        arquivada: 'sucesso',
    };

    let linhas = $state<Linha[]>([]);
    let carregando = $state(true);
    let filtro = $state<Situacao | 'todas'>('todas');
    let pagina = $state(1);
    // Modal aberto pela linha: o app embutido é desmontado ao fechar.
    let analiseAlvo = $state(0);
    let arquivoAlvo = $state(0);
    let gatilho: HTMLElement | null = null;

    let filtradas = $derived(filtro === 'todas' ? linhas : linhas.filter((linha) => linha.situacao === filtro));
    let paginas = $derived(totalPaginas(filtradas));
    let visiveis = $derived(paginar(filtradas, pagina));

    function etapaAtual(etapas: Etapa[]): string {
        const atual = etapas.find((etapa) => etapa.situacao !== 'concluida');
        if (!atual) return 'Fluxo encerrado';
        const tipo = atual.tipo === 'arquivamento' ? 'Arquivamento' : 'Análise';
        return `${atual.ordem}. ${tipo}${atual.usuario ? ` — ${atual.usuario}` : ''}`;
    }

    async function carregar(): Promise<void> {
        carregando = true;
        const [an, ar] = await Promise.all([
            operationApi<{ enquetes: ItemAnalise[] }>(config.apiUrl, config.sesskey, 'analise_listar', { modalidade: 'publicacao' }),
            operationApi<{ enquetes: ItemArquivo[] }>(config.apiUrl, config.sesskey, 'arquivo_listar', { modalidade: 'publicacao' }),
        ]);
        carregando = false;
        if (!an.ok) aoAviso('error', an.error);
        if (!ar.ok) aoAviso('error', ar.error);
        const porId = new Map<number, Linha>();
        for (const item of an.ok ? an.enquetes : []) {
            porId.set(Number(item.enqueteid), {
                enqueteid: Number(item.enqueteid),
                titulo: item.title,
                situacao: item.enviado ? 'analisada' : 'em_analise',
                etapaAtual: etapaAtual(item.etapas ?? []),
                data: 0,
                analise: true,
                arquivo: false,
            });
        }
        for (const item of ar.ok ? ar.enquetes : []) {
            const id = Number(item.enqueteid);
            const linha = porId.get(id) ?? {
                enqueteid: id,
                titulo: item.title,
                situacao: 'pendente' as Situacao,
                etapaAtual: etapaAtual(item.etapas ?? []),
                data: 0,
                analise: false,
                arquivo: false,
            };
            linha.arquivo = true;
            linha.data = Number(item.timemodified ?? 0);
            // O arquivamento manda na situação: arquivada encerra o fluxo e a tarefa
            // de arquivamento aberta é a pendência do usuário.
            linha.situacao = item.status === 'arquivado' ? 'arquivada' : 'pendente';
            linha.etapaAtual = etapaAtual(item.etapas ?? []);
            porId.set(id, linha);
        }
        linhas = [...porId.values()].sort((a, b) => b.enqueteid - a.enqueteid);
        if (pagina > totalPaginas(filtradas)) pagina = 1;
    }

    function abrirAnalise(evento: MouseEvent, linha: Linha): void {
        gatilho = evento.currentTarget as HTMLElement;
        analiseAlvo = linha.enqueteid;
    }

    function abrirArquivo(evento: MouseEvent, linha: Linha): void {
        gatilho = evento.currentTarget as HTMLElement;
        arquivoAlvo = linha.enqueteid;
    }

    async function fechar(): Promise<void> {
        analiseAlvo = 0;
        arquivoAlvo = 0;
        await tick();
        gatilho?.focus();
    }

    async function atualizado(): Promise<void> {
        await carregar();
        await aoAtualizar?.();
    }

    onMount(carregar);
</script>

<div class="gs-tarefas-aviso">
    <div class="gs-tarefas-filtros">
        <label class="sys-label" for="gs-tarefas-aviso-situacao">Situação</label>
        <select id="gs-tarefas-aviso-situacao" class="sys-selecao sys-selecao-sm" bind:value={filtro}
            onchange={() => (pagina = 1)}>
            <option value="todas">Todas</option>
            <option value="em_analise">Em análise</option>
            <option value="analisada">Analisadas</option>
            <option value="pendente">Pendentes</option>
            <option value="arquivada">Arquivadas</option>
        </select>
    </div>

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if filtradas.length === 0}
        <p class="sys-vazio">{linhas.length === 0
            ? 'Nenhum aviso com etapa de análise ou de arquivamento.'
            : 'Nenhum aviso nesta situação.'}</p>
    {:else}
        <div class="gs-tarefas-rolagem">
            <Table striped={true} class="sys-tabela" aria-label="Análise e arquivo dos avisos">
                <thead>
                    <tr>
                        <th scope="col">Título</th>
                        <th scope="col">Situação</th>
                        <th scope="col">Etapa atual</th>
                        <th scope="col">Arquivado em</th>
                        <th scope="col"><span class="sr-only">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    {#each visiveis as linha (linha.enqueteid)}
                        <TableBodyRow>
                            <td>{linha.titulo}</td>
                            <td><Selo tom={TOM[linha.situacao]} tamanho="sm">{ROTULOS[linha.situacao]}</Selo></td>
                            <td>{linha.etapaAtual}</td>
                            <td>{linha.situacao === 'arquivada' && linha.data ? dataHora(linha.data) : SEM_DATA}</td>
                            <td class="gs-tarefas-acoes">
                                {#if linha.analise}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={(evento) => abrirAnalise(evento, linha)}>
                                        {linha.situacao === 'em_analise' ? 'Analisar' : 'Ver análise'}<span class="sr-only"> {linha.titulo}</span>
                                    </button>
                                {/if}
                                {#if linha.arquivo}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={(evento) => abrirArquivo(evento, linha)}>
                                        {linha.situacao === 'pendente' ? 'Arquivar' : 'Ver arquivo'}<span class="sr-only"> {linha.titulo}</span>
                                    </button>
                                {/if}
                            </td>
                        </TableBodyRow>
                    {/each}
                </tbody>
            </Table>
        </div>
        <Paginacao {pagina} {paginas} rotulo="Avisos em análise e arquivo" aoMudar={(nova) => (pagina = nova)} />
    {/if}
</div>

{#if analiseAlvo}
    <AnalisesEnquete
        config={{ section: config.section, sesskey: config.sesskey, apiUrl: config.apiUrl,
            podeGerir: config.podeGerir }}
        embutido
        modoInicial="publicacao"
        registroInicial={analiseAlvo}
        aoAviso={aoAviso}
        aoFechar={fechar}
        aoAtualizar={atualizado} />
{/if}

{#if arquivoAlvo}
    <ArquivoEnquete
        config={{ section: config.section, sesskey: config.sesskey, apiUrl: config.apiUrl,
            podeGerir: config.podeGerir }}
        embutido
        modoInicial="publicacao"
        registroInicial={arquivoAlvo}
        aoAviso={aoAviso}
        aoFechar={fechar}
        aoAtualizar={atualizado} />
{/if}

<style>
    .gs-tarefas-aviso {
        display: grid;
        gap: 0.75rem;
    }
    .gs-tarefas-filtros {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem;
    }
    .gs-tarefas-filtros .sys-label {
        margin: 0;
    }
    .gs-tarefas-rolagem {
        overflow-x: auto;
    }
    .gs-tarefas-acoes {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 0.4rem;
    }
</style>
