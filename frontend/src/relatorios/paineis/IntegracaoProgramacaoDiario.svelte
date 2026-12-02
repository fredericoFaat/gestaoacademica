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

<section class="gs-integracao-diario" aria-label="Integração entre programação e cronograma de aprendizagem">
    <div class="gs-integracao-cabecalho">
        <div>
            <h3>Programação × Cronograma de aprendizagem</h3>
            <p>Rastreabilidade dos eventos programados com cronograma de aprendizagem registrado · {escopo}.</p>
        </div>
        <strong class="gs-integracao-percentual">{percentual.toLocaleString('pt-BR')}%</strong>
    </div>
    <div class="gs-integracao-barra" role="img" aria-label={`${percentual}% dos eventos programados têm cronograma de aprendizagem registrado`}>
        <span style={`width:${percentual}%`}></span>
    </div>
    <div class="gs-integracao-kpis">
        <div><strong>{dados.eventostotais}</strong><span>Eventos programados</span></div>
        <div><strong>{dados.eventosvinculados}</strong><span>Com plano registrado</span></div>
        <div><strong>{dados.eventossemvinculo}</strong><span>Sem plano registrado</span></div>
        <div><strong>{dados.diariosvinculados}</strong><span>Discentes com plano</span></div>
    </div>
    {#if dados.eventossemvinculo > 0}
        <p class="gs-integracao-aviso">Há {dados.eventossemvinculo} evento(s) sem cronograma de aprendizagem registrado. Verifique se o registro é obrigatório para a atividade.</p>
    {:else if dados.eventostotais > 0}
        <p class="gs-integracao-ok">Todos os eventos deste recorte têm cronograma de aprendizagem registrado.</p>
    {:else}
        <p class="gs-alertas-vazio">Não há eventos programados no recorte para realizar o cruzamento.</p>
    {/if}
    <p class="gs-alertas-nota">O plano registrado no evento indica o que foi trabalhado com os discentes presentes; não comprova, isoladamente, que a instrução ocorreu.</p>
</section>
