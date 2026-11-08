<script lang="ts">
    /**
     * Cruzamento agregado entre os eventos da programação e os diários.
     *
     * O vínculo é documental: indica que o evento foi associado a um diário, não
     * que a aula ocorreu ou que o diário foi concluído. A ressalva fica na tela.
     */
    export interface IntegracaoResumo {
        eventostotais: number;
        eventosvinculados: number;
        eventossemvinculo: number;
        diariosvinculados: number;
        percentualvinculado: number;
    }

    let {
        dados,
        escopo = 'programações selecionadas',
    }: {
        dados: IntegracaoResumo;
        escopo?: string;
    } = $props();

    const percentual = $derived(Math.max(0, Math.min(100, dados.percentualvinculado)));
</script>

<section class="gs-integracao-diario" aria-label="Integração entre programação e diário de instrução">
    <div class="gs-integracao-cabecalho">
        <div>
            <h3>Programação × Diário de instrução</h3>
            <p>Rastreabilidade dos eventos programados que possuem vínculo registrado em diário · {escopo}.</p>
        </div>
        <strong class="gs-integracao-percentual">{percentual.toLocaleString('pt-BR')}%</strong>
    </div>
    <div class="gs-integracao-barra" role="img" aria-label={`${percentual}% dos eventos programados possuem vínculo com diário`}>
        <span style={`width:${percentual}%`}></span>
    </div>
    <div class="gs-integracao-kpis">
        <div><strong>{dados.eventostotais}</strong><span>Eventos programados</span></div>
        <div><strong>{dados.eventosvinculados}</strong><span>Com vínculo em diário</span></div>
        <div><strong>{dados.eventossemvinculo}</strong><span>Sem vínculo localizado</span></div>
        <div><strong>{dados.diariosvinculados}</strong><span>Associações diário/programação</span></div>
    </div>
    {#if dados.eventossemvinculo > 0}
        <p class="gs-integracao-aviso">Há {dados.eventossemvinculo} evento(s) sem vínculo localizado com diário. Verifique se o registro é obrigatório para a atividade e se o diário correspondente foi cadastrado.</p>
    {:else if dados.eventostotais > 0}
        <p class="gs-integracao-ok">Todos os eventos deste recorte possuem ao menos um vínculo registrado em diário.</p>
    {:else}
        <p class="gs-alertas-vazio">Não há eventos programados no recorte para realizar o cruzamento.</p>
    {/if}
    <p class="gs-alertas-nota">Um vínculo indica que o evento foi associado a um diário; não comprova, isoladamente, que a instrução ocorreu ou que o diário foi concluído. A contagem de associações pode incluir o mesmo diário em programações distintas.</p>
</section>
