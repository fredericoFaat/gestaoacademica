<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import AcordeaoDetalhe from './detalhe/AcordeaoDetalhe.svelte';
    import type { PassoFluxo, TomPasso } from './fluxo';
    import Selo from './ui/Selo.svelte';

    // Mapa do fluxo (AGENTS.md §12) do kit do gestaoacademica. A casca usa as
    // classes sys-*; o desenho (etapas
    // encadeadas, cartões, conectores e legenda) usa utilitários Tailwind.
    // O Boost define classes de utilidade com !important e os mesmos nomes
    // (border, mb-3, shadow-sm…): onde havia colisão, o mapa usa valor
    // explícito (border-[1px], rounded-[…], mb-[…]) para não herdar o tema.
    let {
        passos = [],
        id = 'gs-mapa-fluxo',
        descricao = 'Da criação às etapas de análise e arquivamento, com o responsável de cada uma.',
        rotuloAria = 'Etapas do fluxo da enquete',
        vazio = 'A enquete ainda não possui etapas.',
        formato = 'mapa',
        acordeao = false,
    }: {
        passos: PassoFluxo[];
        id?: string;
        descricao?: string;
        rotuloAria?: string;
        vazio?: string;
        /**
         * `tabela` desenha os mesmos passos numa tabela do kit (detalhe do
         * informe): uma linha por passo, sem cartões nem conectores.
         */
        formato?: 'mapa' | 'tabela';
        /** Desenha o mapa dentro do accordion dos detalhes (`AcordeaoDetalhe`, fechado). */
        acordeao?: boolean;
    } = $props();

    /** Tom do selo da situação na tabela; a origem não tem responsável. */
    function tomSelo(passo: PassoFluxo): 'info' | 'sucesso' | 'aviso' | 'neutro' {
        const tom = passo.responsaveis[0]?.tom;
        if (!tom) {
            return 'info';
        }
        return tom === 'concluida' ? 'sucesso' : tom === 'atual' ? 'info' : 'aviso';
    }

    const tomCartao: Record<TomPasso, string> = {
        atual: 'border-indigo-400 bg-indigo-50 ring-2 ring-indigo-200',
        concluida: 'border-green-200 bg-green-50',
        aguardando: 'border-amber-300 bg-amber-50',
    };
</script>

<!-- O corpo (descrição, legenda e a tabela/mapa) é um snippet só: no accordion
     dos detalhes o título vai para o summary; fora dele, para a seção. -->
{#snippet corpo()}
    <div class="mb-[1rem]">
        <p class="mt-1 text-sm text-gray-500">{descricao}</p>
        {#if formato === 'mapa'}
        <ul class="mt-[0.75rem] flex flex-wrap gap-x-5 gap-y-2 text-xs text-gray-600"
            aria-label="Legenda do mapa do fluxo">
            <li class="flex items-center gap-2">
                <span class="h-3.5 w-3.5 rounded-[0.25rem] border-[1px] border-indigo-400 bg-indigo-50"
                    aria-hidden="true"></span>
                Etapa atual
            </li>
            <li class="flex items-center gap-2">
                <span class="h-3.5 w-3.5 rounded-[0.25rem] border-[1px] border-green-200 bg-green-50"
                    aria-hidden="true"></span>
                Concluída
            </li>
            <li class="flex items-center gap-2">
                <span class="h-3.5 w-3.5 rounded-[0.25rem] border-[1px] border-amber-300 bg-amber-50"
                    aria-hidden="true"></span>
                Aguardando
            </li>
        </ul>
        {/if}
    </div>

    {#if passos.length === 0}
        <p class="rounded-md border-[1px] border-dashed border-gray-300 bg-white p-6 text-center text-sm text-gray-500">{vazio}</p>
    {:else if formato === 'tabela'}
        <Table striped={true} border={false} class="sys-tabela" aria-label={rotuloAria}>
            <thead>
                <tr>
                    <th scope="col">#</th>
                    <th scope="col">Etapa</th>
                    <th scope="col">Tipo</th>
                    <th scope="col">Responsável</th>
                    <th scope="col">Situação</th>
                    <th scope="col">Data</th>
                </tr>
            </thead>
            <tbody>
                {#each passos as passo, indice (passo.id)}
                    <TableBodyRow aria-current={passo.atual ? 'step' : undefined}>
                        <td>{indice + 1}</td>
                        <td>{passo.rotulo}</td>
                        <td>{passo.responsaveis.length ? passo.titulo : passo.vazio}</td>
                        <td>{passo.responsaveis.length
                            ? passo.responsaveis.map((r) => r.nome).join(', ')
                            : passo.titulo}</td>
                        <td><Selo tom={tomSelo(passo)} tamanho="sm">{passo.selo}</Selo></td>
                        <td>{passo.data}</td>
                    </TableBodyRow>
                {/each}
            </tbody>
        </Table>
    {:else}
        <!-- Região rolável: o tabindex deixa o teclado percorrer o mapa na horizontal
             (padrão WAI-ARIA de scroll region); o aviso do svelte-check é esperado. -->
        <!-- svelte-ignore a11y_no_noninteractive_tabindex -->
        <div class="overflow-x-auto pb-[0.75rem] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-400"
            tabindex="0" role="region" aria-label={`${rotuloAria} — role para o lado para ver todas as etapas`}>
            <ol class="flex min-w-max items-start px-2 py-[0.75rem]" aria-label={rotuloAria}>
                {#each passos as passo, indice (passo.id)}
                    <li class="flex w-72 items-start">
                        <article class="w-full">
                            <div class="mb-[0.75rem] flex min-h-10 items-center justify-between gap-2 px-1">
                                <span class="rounded-full px-2.5 py-1 text-xs font-semibold {passo.seloClasse}">{passo.selo}</span>
                                <time class="text-right text-xs text-gray-500">{passo.data}</time>
                            </div>
                            <div class="relative px-1">
                                {#if indice > 0}
                                    <span class="absolute -left-1 top-5 h-0.5 w-4 bg-gray-300" aria-hidden="true"></span>
                                {/if}
                                <div class="relative z-10 flex min-h-11 items-center gap-3 rounded-[0.5rem] border-[1px] px-[0.75rem] py-2 shadow-[0_1px_2px_rgb(0_0_0/0.05)]
                                    {passo.atual ? 'border-indigo-400 bg-indigo-50 ring-2 ring-indigo-200' : 'border-blue-200 bg-white'}">
                                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-blue-100 text-xs font-bold text-blue-800">{indice + 1}</span>
                                    <div class="min-w-0 flex-1">
                                        <p class="text-[10px] font-semibold uppercase tracking-wide text-blue-700">{passo.rotulo}</p>
                                        <p class="break-words text-sm font-semibold text-gray-800">{passo.titulo}</p>
                                    </div>
                                </div>
                                {#if passo.responsaveis.length}
                                    <div class="ml-6 border-l-2 border-green-300 py-2 pl-[1rem]">
                                        <ul class="space-y-2">
                                            {#each passo.responsaveis as responsavel (responsavel.id)}
                                                <li class="relative">
                                                    <span class="absolute -left-[18px] top-1/2 w-4 border-t-2 border-green-300" aria-hidden="true"></span>
                                                    <div class="flex min-h-10 items-center gap-2 rounded-[0.5rem] border-[1px] px-[0.75rem] py-2 {tomCartao[responsavel.tom]}">
                                                        <span class="text-green-700" aria-hidden="true">●</span>
                                                        <span class="break-words text-sm font-medium text-gray-800">{responsavel.nome}</span>
                                                    </div>
                                                </li>
                                            {/each}
                                        </ul>
                                    </div>
                                {:else}
                                    <div class="ml-6 border-l-2 border-gray-300 py-2 pl-[1rem]">
                                        <div class="flex min-h-10 items-center gap-2 rounded-[0.5rem] border-[1px] border-gray-200 bg-gray-100 px-[0.75rem] py-2">
                                            <span class="text-gray-500" aria-hidden="true">✓</span>
                                            <span class="text-sm font-medium text-gray-700">{passo.vazio}</span>
                                        </div>
                                    </div>
                                {/if}
                            </div>
                        </article>
                        {#if indice < passos.length - 1}
                            <div class="flex w-8 shrink-0 justify-center pt-[4.45rem] text-xl font-light text-gray-400" aria-hidden="true">→</div>
                        {/if}
                    </li>
                {/each}
            </ol>
        </div>
    {/if}
{/snippet}

{#if acordeao}
    <AcordeaoDetalhe {id} titulo="Mapa do fluxo">
        {@render corpo()}
    </AcordeaoDetalhe>
{:else}
    <section class="sys-cartao sys-cartao-corpo mb-7" aria-labelledby={`${id}-titulo`}>
        <h3 id={`${id}-titulo`} class="sys-cartao-titulo">Mapa do fluxo</h3>
        {@render corpo()}
    </section>
{/if}
