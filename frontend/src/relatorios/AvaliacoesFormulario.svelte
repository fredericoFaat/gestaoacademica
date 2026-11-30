<script lang="ts">
    /**
     * Avaliações por formulário do tipo Enquete (Perfil cognitivo).
     *
     * As perguntas de escala (Likert 5 e 1 a 10) relacionadas a uma característica
     * social, função cognitiva ou legenda viram a nota 0–100 do item; o servidor
     * (`avaliacoes_formulario::por_discente()`) consolida as médias de cada
     * instrumento (modalidade de formulário) pelo peso dele, com o intervalo de
     * 95%. O avaliado é quem respondeu (autoavaliação) ou, na pergunta com
     * avaliados (metadado da pergunta), cada usuário sobre quem ela é (avaliação por
     * pares) — as duas origens são instrumentos separados.
     */
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import Selo from '../lib/ui/Selo.svelte';
    import { SEM_DATA } from '../lib/datas';
    import CartaoPainel from './dashboard/CartaoPainel.svelte';
    import type { AvaliacoesFormulario, ItemAvaliadoFormulario } from './mapaFuncoes';

    let { avaliacoes }: { avaliacoes: AvaliacoesFormulario } = $props();

    const GRUPOS: { chave: 'caracteristicas' | 'funcoes' | 'legendas'; titulo: string }[] = [
        { chave: 'caracteristicas', titulo: 'Características sociais' },
        { chave: 'funcoes', titulo: 'Funções cognitivas' },
        { chave: 'legendas', titulo: 'Legendas' },
    ];

    let total = $derived(avaliacoes.caracteristicas.length + avaliacoes.funcoes.length + avaliacoes.legendas.length);

    function numero(valor: number | null | undefined): string {
        return valor === null || valor === undefined
            ? SEM_DATA
            : valor.toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
    }

    function rotulo(item: ItemAvaliadoFormulario): string {
        return item.sigla ? `${item.sigla} — ${item.title}` : item.title;
    }
</script>

<CartaoPainel titulo="Avaliações por formulário" id="gs-neuro-avaliacoes-formulario"
    texto="Perguntas de escala relacionadas a características, funções e legendas">
    {#if total === 0}
        <p class="sys-vazio">
            O discente ainda não respondeu nenhum formulário do tipo Enquete com perguntas relacionadas. Relacione as
            perguntas de escala em Gestão › Modalidade de formulário (tipo Enquete) › "Relacionar com".
        </p>
    {:else}
        <p class="sys-muted gs-avf-nota">
            {avaliacoes.formularios} formulário(s) respondido(s). Cada resposta vira uma nota de 0 a 100 (Likert: discordo
            totalmente = 0, concordo totalmente = 100; escala de 1 a 10 proporcional). A nota é a média de cada
            instrumento (modalidade de formulário), ponderada pelo peso dele, com o intervalo de 95%. Avaliado: quem
            respondeu (autoavaliação) ou, nas perguntas com avaliados, o discente sobre quem a pergunta é, respondida
            pelos colegas (pares); as duas origens entram como instrumentos separados.
        </p>
        {#each GRUPOS as grupo (grupo.chave)}
            {#if avaliacoes[grupo.chave].length}
                <h4 class="gs-avf-subtitulo">{grupo.titulo} ({avaliacoes[grupo.chave].length})</h4>
                <div class="gs-lista-tabela">
                    <Table striped={true} border={false} class="sys-tabela" aria-label={grupo.titulo}>
                        <thead>
                            <tr>
                                <th scope="col">Item</th>
                                <th scope="col">Nota (95%)</th>
                                <th scope="col" class="gs-num">Respostas</th>
                                <th scope="col">Instrumentos (peso · média)</th>
                            </tr>
                        </thead>
                        <tbody>
                            {#each avaliacoes[grupo.chave] as item (item.id)}
                                <TableBodyRow>
                                    <td>
                                        <strong>{rotulo(item)}</strong>
                                        {#if item.arquivado}
                                            <Selo tom="neutro" tamanho="sm">arquivada</Selo>
                                        {/if}
                                    </td>
                                    <td>
                                        <div class="gs-avf-nota-celula">
                                            <span class="gs-avf-barra" aria-hidden="true">
                                                <span class="gs-avf-intervalo" style:left={`${item.inferior}%`}
                                                    style:width={`${item.superior - item.inferior}%`}></span>
                                                <span class="gs-avf-ponto" style:left={`${item.valor}%`}></span>
                                            </span>
                                            <span>
                                                <strong>{numero(item.valor)}</strong>
                                                <span class="sys-muted">({numero(item.inferior)} a {numero(item.superior)})</span>
                                                {#if !item.suficiente}
                                                    <Selo tom="aviso" tamanho="sm">poucas respostas</Selo>
                                                {/if}
                                            </span>
                                        </div>
                                    </td>
                                    <td class="gs-num">{item.respostas}</td>
                                    <td class="gs-avf-instrumentos">
                                        {item.instrumentos.map((i) => `${i.title}${i.origem === 'pares' ? ' — pares' : ' — autoavaliação'} (${numero(i.peso)} · ${numero(i.media)})`).join('; ')}
                                    </td>
                                </TableBodyRow>
                            {/each}
                        </tbody>
                    </Table>
                </div>
            {/if}
        {/each}
        <p class="sys-muted gs-avf-nota">
            Menos de {avaliacoes.minrespostas} respostas no item: a nota é preliminar. Autoavaliação e avaliação por pares medem percepções;
            não substituem a observação do professor.
        </p>
    {/if}
</CartaoPainel>

<style>
    .gs-avf-nota {
        margin: 0 0 0.75rem;
        font-size: 0.85rem;
    }
    .gs-avf-subtitulo {
        margin: 0.75rem 0 0.4rem;
        font-size: 1rem;
        color: var(--sys-texto);
    }
    .gs-num {
        text-align: right;
        white-space: nowrap;
    }
    .gs-avf-nota-celula {
        display: grid;
        gap: 0.25rem;
        min-width: 11rem;
    }
    .gs-avf-barra {
        position: relative;
        display: block;
        height: 0.6rem;
        background: var(--sys-fundo-subtil);
        border: 1px solid var(--color-base-300);
    }
    .gs-avf-intervalo {
        position: absolute;
        top: 0;
        bottom: 0;
        background: var(--sys-acento);
        opacity: 0.55;
    }
    .gs-avf-ponto {
        position: absolute;
        top: -3px;
        width: 4px;
        height: calc(100% + 6px);
        margin-left: -2px;
        background: var(--sys-brand);
    }
    .gs-avf-instrumentos {
        font-size: 0.85rem;
    }
</style>
