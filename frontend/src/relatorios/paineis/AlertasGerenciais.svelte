<script lang="ts">
    /**
     * Alertas gerenciais e gargalos do relatório detalhado.
     *
     * As regras são calculadas na tela sobre os registros já carregados e
     * filtrados: o painel não grava nem altera nada. Os limiares (7 e 14 dias)
     * são os mesmos do restante do plugin.
     */
    export interface AlertaGerencial {
        id: string;
        titulo: string;
        descricao: string;
        severidade: 'critico' | 'atencao' | 'info';
        quantidade?: number;
        itens?: { nome: string; etapa: string; dias: number }[];
    }
    export interface GargaloGerencial {
        etapa: string;
        quantidade: number;
        idadeMediaDias: number;
        maisAntigoDias: number;
    }

    let {
        alertas = [],
        gargalos = [],
    }: {
        alertas?: AlertaGerencial[];
        gargalos?: GargaloGerencial[];
    } = $props();

    const severidadeTexto = (valor: AlertaGerencial['severidade']) =>
        valor === 'critico' ? 'Crítico' : valor === 'atencao' ? 'Atenção' : 'Informativo';
</script>

<section class="gs-alertas-gerenciais" aria-label="Alertas inteligentes e gargalos">
    <div class="gs-alertas-cabecalho">
        <div>
            <h3>Alertas e gargalos operacionais</h3>
            <p>Regras objetivas calculadas sobre os registros atualmente carregados e filtrados.</p>
        </div>
        <span class="gs-alertas-total">{alertas.length} alerta(s)</span>
    </div>

    {#if alertas.length}
        <div class="gs-alertas-lista">
            {#each alertas as alerta (alerta.id)}
                <article class={`gs-alerta gs-alerta-${alerta.severidade}`}>
                    <div class="gs-alerta-sinal" aria-hidden="true"></div>
                    <div class="gs-alerta-conteudo">
                        <div class="gs-alerta-titulo-linha">
                            <strong>{alerta.titulo}</strong>
                            <span>{severidadeTexto(alerta.severidade)}</span>
                        </div>
                        <p>{alerta.descricao}</p>
                        {#if alerta.itens?.length}
                            <ul class="gs-alerta-registros">
                                {#each alerta.itens as item, indice (`${alerta.id}-${indice}`)}
                                    <li><strong>{item.nome}</strong> · {item.etapa} · {item.dias} dias</li>
                                {/each}
                            </ul>
                        {/if}
                    </div>
                    {#if alerta.quantidade !== undefined}
                        <strong class="gs-alerta-quantidade">{alerta.quantidade}</strong>
                    {/if}
                </article>
            {/each}
        </div>
    {:else}
        <p class="gs-alertas-vazio">Nenhum alerta foi identificado pelas regras ativas neste recorte.</p>
    {/if}

    <div class="gs-gargalos-cabecalho">
        <h4>Etapas com maior concentração de pendências</h4>
        <span>Ordenadas pela quantidade de registros em aberto</span>
    </div>
    {#if gargalos.length}
        <div class="gs-gargalos-tabela" role="table" aria-label="Gargalos por etapa">
            <div class="gs-gargalos-linha gs-gargalos-th" role="row">
                <span role="columnheader">Etapa</span>
                <span role="columnheader">Pendências</span>
                <span role="columnheader">Idade média</span>
                <span role="columnheader">Mais antiga</span>
            </div>
            {#each gargalos as gargalo (gargalo.etapa)}
                <div class="gs-gargalos-linha" role="row">
                    <span role="cell" class="gs-gargalo-etapa">{gargalo.etapa}</span>
                    <span role="cell">{gargalo.quantidade}</span>
                    <span role="cell">{gargalo.idadeMediaDias} dias</span>
                    <span role="cell">{gargalo.maisAntigoDias} dias</span>
                </div>
            {/each}
        </div>
    {:else}
        <p class="gs-alertas-vazio">Não há etapas pendentes para calcular gargalos neste relatório.</p>
    {/if}
    <p class="gs-alertas-nota">Critérios: atenção a partir de 7 dias na etapa; crítico a partir de 14 dias. Os alertas indicam necessidade de verificação, não caracterizam automaticamente descumprimento de prazo.</p>
</section>
