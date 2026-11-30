<script lang="ts">
    /**
     * Compatibilidade com as configurações cognitivas (Perfil cognitivo, fase 3).
     *
     * Para cada configuração (arquétipo de perfil cadastrado na Gestão), a média
     * das medidas das funções dela no mapa, ponderada pelos pesos, com o intervalo
     * de 95% — que já leva em conta as respostas compartilhadas entre funções. A
     * configuração "predominante" só aparece quando a primeira se separa da segunda
     * além do erro; senão a leitura é a combinação das que empatam. Todo o cálculo
     * é do servidor (`perfil_cognitivo::compatibilidade()`): a tela só desenha.
     */
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import Selo from '../lib/ui/Selo.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import BarChart from '../lib/graficos/BarChart.svelte';
    import type { Barra } from '../lib/graficos/types';
    import { SEM_DATA } from '../lib/datas';
    import CartaoPainel from './dashboard/CartaoPainel.svelte';
    import {
        ROTULOS_FAIXA, TONS_FAIXA,
        type Compatibilidade, type ConfiguracaoCompatibilidade,
    } from './mapaFuncoes';

    let { compatibilidade }: { compatibilidade: Compatibilidade } = $props();

    let validas = $derived(compatibilidade.configuracoes.filter((c) => c.valida));
    let predominantes = $derived(
        compatibilidade.predominante.ids
            .map((id) => compatibilidade.configuracoes.find((c) => c.id === id))
            .filter((c): c is ConfiguracaoCompatibilidade => c !== undefined),
    );

    function numero(valor: number | null | undefined, casas = 1): string {
        return valor === null || valor === undefined
            ? SEM_DATA
            : valor.toLocaleString('pt-BR', { minimumFractionDigits: casas, maximumFractionDigits: casas });
    }

    function sinal(valor: number | null): string {
        return valor === null ? SEM_DATA : `${valor > 0 ? '+' : ''}${numero(valor)}`;
    }

    function rotulo(c: { title: string; sigla: string }): string {
        return c.sigla ? `${c.sigla} — ${c.title}` : c.title;
    }

    function motivo(c: ConfiguracaoCompatibilidade): string {
        if (c.motivo === 'sem-medida') {
            return 'nenhuma função com medida';
        }
        return `só ${Math.round(c.cobertura * 100)}% do peso tem medida (mínimo ${Math.round(compatibilidade.coberturamin * 100)}%)`;
    }

    let barras = $derived<Barra[]>(validas.map((c) => ({
        id: c.id,
        rotulo: c.sigla || c.title,
        valor: c.medida ?? 0,
        max: 100,
        cor: c.predominante ? 'var(--sys-brand)' : 'var(--sys-acento)',
        detalhe: { Intervalo: `${numero(c.inferior)} a ${numero(c.superior)}`, 'Em relação ao geral': sinal(c.relativa) },
    })));
</script>

<CartaoPainel titulo="Compatibilidade com as configurações cognitivas" id="gs-neuro-compatibilidade"
    texto="Arquétipos cadastrados na Gestão">
    {#if compatibilidade.configuracoes.length === 0}
        <p class="sys-vazio">
            Nenhuma configuração cognitiva ativa. Cadastre os arquétipos em Gestão › Cadastros › Configuração cognitiva.
        </p>
    {:else}
        {#if compatibilidade.predominante.tipo === 'unica' && predominantes[0]}
            <Alerta tom="info" papel="status">
                Configuração predominante: <strong>{rotulo(predominantes[0])}</strong> — separa-se da seguinte além da
                margem de erro (z = {numero(compatibilidade.predominante.z, 2)}).
            </Alerta>
        {:else if compatibilidade.predominante.tipo === 'combinada'}
            <Alerta tom="info" papel="status">
                Configuração combinada: <strong>{predominantes.map((c) => c.sigla || c.title).join(' / ')}</strong> —
                as pontuações empatam dentro da margem de erro; nenhuma predomina sozinha.
            </Alerta>
        {:else}
            <p class="sys-muted gs-compat-nota" role="status">
                {compatibilidade.predominante.motivo === 'uma-configuracao'
                    ? 'Só uma configuração tem pontuação: sem outra para comparar, não há predominante.'
                    : 'Nenhuma configuração tem medida suficiente para a compatibilidade.'}
            </p>
        {/if}

        <p class="sys-muted gs-compat-nota">
            A pontuação é a média das medidas das funções da configuração no mapa (0–100), ponderada pelos pesos.
            {#if compatibilidade.geral}
                Habilidade geral do discente: <strong>{numero(compatibilidade.geral.medida)}</strong> — um discente forte
                pontua alto em todas; “em relação ao geral” mostra se o arquétipo fica acima ou abaixo dele.
            {/if}
        </p>

        {#if barras.length > 0}
            <figure class="gs-compat-grafico">
                <BarChart {barras} ariaLabel="Pontuação de compatibilidade de cada configuração cognitiva (0 a 100)" />
            </figure>
        {/if}

        <div class="gs-lista-tabela">
            <Table striped={true} border={false} class="sys-tabela" aria-label="Compatibilidade por configuração cognitiva">
                <thead>
                    <tr>
                        <th scope="col">Configuração</th>
                        <th scope="col" class="gs-num">Pontuação (95%)</th>
                        <th scope="col" class="gs-num">Em relação ao geral</th>
                        <th scope="col" class="gs-num">Cobertura</th>
                        <th scope="col">Funções</th>
                    </tr>
                </thead>
                <tbody>
                    {#each compatibilidade.configuracoes as c (c.id)}
                        <TableBodyRow>
                            <td>
                                <strong>{rotulo(c)}</strong>
                                {#if c.predominante}
                                    <Selo tom="info" tamanho="sm">
                                        {compatibilidade.predominante.tipo === 'unica' ? 'predominante' : 'combinada'}
                                    </Selo>
                                {/if}
                            </td>
                            <td class="gs-num">
                                {#if c.valida}
                                    <strong>{numero(c.medida)}</strong>
                                    <span class="sys-muted">({numero(c.inferior)} a {numero(c.superior)})</span>
                                {:else}
                                    <span class="sys-muted">dados insuficientes</span>
                                {/if}
                            </td>
                            <td class="gs-num">{c.valida ? sinal(c.relativa) : SEM_DATA}</td>
                            <td class="gs-num">{Math.round(c.cobertura * 100)}%</td>
                            <td>
                                <details class="gs-compat-funcoes">
                                    <summary>
                                        {c.funcoesmedidas} de {c.funcoes.length} com medida
                                        <span class="sr-only"> em {c.title}</span>
                                    </summary>
                                    {#if !c.valida}
                                        <p class="sys-muted">Sem pontuação: {motivo(c)}.</p>
                                    {/if}
                                    <ul>
                                        {#each c.funcoes as f (f.funcaoid)}
                                            <li>
                                                <span>{f.sigla || f.title}</span>
                                                <span class="sys-muted">parte {numero(f.parte)}%</span>
                                                {#if f.medida !== null && f.faixa}
                                                    <strong>{numero(f.medida)}</strong>
                                                    <Selo tom={TONS_FAIXA[f.faixa]} tamanho="sm">{ROTULOS_FAIXA[f.faixa]}</Selo>
                                                {:else}
                                                    <span class="sys-muted">
                                                        {f.respostas > 0
                                                            ? `poucas respostas (${f.respostas} de ${compatibilidade.minrespostas})`
                                                            : 'sem questão classificada'}
                                                    </span>
                                                {/if}
                                            </li>
                                        {/each}
                                    </ul>
                                </details>
                            </td>
                        </TableBodyRow>
                    {/each}
                </tbody>
            </Table>
        </div>
    {/if}

    <details class="gs-compat-metodo">
        <summary>Como a compatibilidade é calculada</summary>
        <ol>
            <li>
                <strong>Pontuação:</strong> a média das medidas das funções da configuração no mapa (escala 0–100 da
                TRI), ponderada pelos pesos. Só entram as funções com ao menos {compatibilidade.minrespostas} respostas.
            </li>
            <li>
                <strong>Cobertura:</strong> a parte do peso da configuração que tem medida. Abaixo de
                {Math.round(compatibilidade.coberturamin * 100)}%, ou com menos de duas funções medidas, não há
                pontuação.
            </li>
            <li>
                <strong>Margem de erro:</strong> um item classificado em várias funções conta em todas, então as medidas
                não são independentes. O intervalo de 95% usa a covariância entre elas pelas respostas em comum.
            </li>
            <li>
                <strong>Predominante:</strong> a primeira só predomina quando a diferença para a segunda passa de
                {numero(compatibilidade.z, 2)} erros-padrão. Senão, a leitura é a combinação das configurações que
                empatam com a primeira.
            </li>
        </ol>
        <p class="sys-muted">
            Os arquétipos são hipotéticos e a compatibilidade é leitura para investigação pedagógica: nenhum perfil é
            atribuído ao discente. A interpretação é do professor, no Parecer cognitivo.
        </p>
    </details>
</CartaoPainel>

<style>
    .gs-compat-nota {
        margin: 0.5rem 0 0.75rem;
        font-size: 0.85rem;
    }
    .gs-compat-grafico {
        margin: 0 0 1rem;
    }
    .gs-num {
        text-align: right;
        white-space: nowrap;
    }
    .gs-compat-funcoes summary {
        cursor: pointer;
        color: var(--sys-brand);
        font-size: 0.85rem;
    }
    .gs-compat-funcoes summary:focus-visible,
    .gs-compat-metodo summary:focus-visible {
        outline: 2px solid var(--sys-acento);
        outline-offset: 2px;
    }
    .gs-compat-funcoes ul {
        display: grid;
        gap: 0.25rem;
        margin: 0.4rem 0 0;
        padding: 0;
        list-style: none;
        font-size: 0.85rem;
    }
    .gs-compat-funcoes li {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem;
        align-items: center;
    }
    .gs-compat-metodo {
        margin-top: 1rem;
        font-size: 0.85rem;
    }
    .gs-compat-metodo summary {
        cursor: pointer;
        font-weight: 600;
        color: var(--sys-brand);
    }
</style>
