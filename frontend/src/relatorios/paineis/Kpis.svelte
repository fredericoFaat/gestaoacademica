<script lang="ts">
    /**
     * Faixa de indicadores dos relatórios por modalidade (AGENTS.md §1).
     *
     * Os seis relatórios com faixa (`KpisEnquetes`, `KpisInformes`,
     * `KpisPublicacoes`, `KpisListas`, `KpisProgramacao` e `KpisCursos`)
     * repetiam a mesma `<section class="gs-kpis">` com um `Kpi` por indicador.
     * Aqui a faixa é uma só: a tela passa o rótulo acessível e a lista de
     * indicadores, cada um com rótulo, valor (texto ou número já formatado) e a
     * nota curta opcional.
     */
    import Kpi from './Kpi.svelte';

    let {
        rotulo,
        kpis,
    }: {
        /** Nome acessível da faixa ("Indicadores das enquetes"). */
        rotulo: string;
        kpis: {
            rotulo: string;
            valor: string | number;
            nota?: string;
            classeValor?: string;
        }[];
    } = $props();
</script>

<section class="gs-kpis" aria-label={rotulo}>
    {#each kpis as indicador (indicador.rotulo)}
        <Kpi rotulo={indicador.rotulo} nota={indicador.nota} classeValor={indicador.classeValor}>
            {indicador.valor}
        </Kpi>
    {/each}
</section>
