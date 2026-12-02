<script lang="ts">
    /**
     * Métricas do fluxo de um registro no Relatório (AGENTS.md §1).
     *
     * O `RelatoriosPainel` montava este bloco duas vezes, quase igual: no
     * detalhe do formulário (`extrasInforme`) e no detalhe da lista de
     * presença/aviso/diário de rotina (`extrasRegistro`). Os indicadores mudam
     * por modalidade, mas a lista de barras (tempo por etapa) é a mesma — fica
     * aqui, e o pai passa os indicadores já formatados.
     */
    import { rotuloDias } from '../comum';

    let {
        indicadores,
        linhas,
        maiorDia,
    }: {
        indicadores: { rotulo: string; valor: string; texto?: boolean }[];
        linhas: { ordem: number; rotulo: string; dias: number; concluida: boolean }[];
        /** Maior tempo de etapa, para a barra relativa. */
        maiorDia: number;
    } = $props();
</script>

<section class="gs-bloco">
    <h4>Métricas do fluxo</h4>
    <dl class="gs-estatisticas">
        {#each indicadores as indicador (indicador.rotulo)}
            <div>
                <dt>{indicador.rotulo}</dt>
                <dd class:gs-metrica-texto={indicador.texto}>{indicador.valor}</dd>
            </div>
        {/each}
    </dl>
    <ul class="gs-barras">
        {#each linhas as linha (linha.ordem)}
            <li>
                <span class="gs-barra-rotulo">{linha.rotulo}</span>
                <span class="gs-barra-trilho" aria-hidden="true">
                    <span class="gs-barra-preenchida"
                        style:width={`${Math.round((linha.dias / maiorDia) * 100)}%`}>
                    </span>
                </span>
                <span class="gs-barra-total">
                    {rotuloDias(linha.dias)}
                    {#if !linha.concluida}
                        <span class="sys-muted">em curso</span>
                    {/if}
                </span>
            </li>
        {/each}
    </ul>
</section>
