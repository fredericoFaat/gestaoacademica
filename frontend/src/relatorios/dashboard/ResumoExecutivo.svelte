<script lang="ts">
    /**
     * Resumo executivo do Dashboard: as oito áreas em uma linha, os sinais de
     * atenção (pendências + alertas), os gargalos por etapa e o cruzamento
     * programação × diário.
     *
     * Os números de cada área só aparecem quando o perfil tem a chave de leitura
     * correspondente (`areasDisponiveis`); sem acesso o cartão mostra “—”, nunca
     * zero — a ausência de permissão não é ausência de registro.
     */
    import type { Alerta, AreaDashboard, Gargalo, IntegracaoProgramacaoDiario, Kpis } from './types';
    import { rotuloEtapa } from '../../lib/fluxo';
    import { rotuloModalidade } from '../../lib/modalidades';

    let {
        kpis,
        alertas,
        alertasFrequenciaTotal,
        alertasFrequenciaAbaixo = null,
        gargalos,
        pendenciasCriticas,
        pendenciasAtencao,
        integracao,
        areasDisponiveis,
        relatoriosUrl,
    }: {
        kpis: Kpis;
        alertas: Alerta[];
        alertasFrequenciaTotal: number | null;
        alertasFrequenciaAbaixo?: number | null;
        gargalos: Gargalo[];
        pendenciasCriticas: number;
        pendenciasAtencao: number;
        integracao: IntegracaoProgramacaoDiario | null;
        areasDisponiveis: Record<AreaDashboard, boolean>;
        relatoriosUrl: string;
    } = $props();

    const criticos = $derived(
        pendenciasCriticas
        + alertas.filter((item) => item.nivel === 'alto').reduce((soma, item) => soma + item.valor, 0)
    );
    const atencao = $derived(
        pendenciasAtencao
        + alertas.filter((item) => item.nivel === 'medio' && item.chave !== 'fluxo_parado')
            .reduce((soma, item) => soma + item.valor, 0)
        + (alertasFrequenciaTotal ?? 0)
    );
    const areas = $derived([
        { nome: 'Enquetes', valor: kpis.enquetesAtivas, nota: areasDisponiveis.enquetes ? 'ativas' : 'sem acesso', chave: 'enquetes', disponivel: areasDisponiveis.enquetes },
        { nome: 'Formulários', valor: kpis.informesAndamento, nota: areasDisponiveis.informes ? 'em tramitação' : 'sem acesso', chave: 'informes', disponivel: areasDisponiveis.informes },
        { nome: 'Avisos', valor: kpis.publicacoes, nota: areasDisponiveis.avisos ? 'no período' : 'sem acesso', chave: 'avisos', disponivel: areasDisponiveis.avisos },
        { nome: 'Listas de presença', valor: kpis.listas, nota: areasDisponiveis.listas ? 'no período' : 'sem acesso', chave: 'listas', disponivel: areasDisponiveis.listas },
        { nome: 'Diários de instrução', valor: kpis.diarios, nota: areasDisponiveis.diarios ? 'no período' : 'sem acesso', chave: 'diarios', disponivel: areasDisponiveis.diarios },
        { nome: 'Diários de rotina', valor: kpis.rotinas, nota: areasDisponiveis.rotinas ? 'no período' : 'sem acesso', chave: 'rotinas', disponivel: areasDisponiveis.rotinas },
        { nome: 'Programações', valor: kpis.programacoes, nota: areasDisponiveis.programacoes ? 'no período' : 'sem acesso', chave: 'programacoes', disponivel: areasDisponiveis.programacoes },
        { nome: 'Cursos', valor: kpis.cursosTotal, nota: areasDisponiveis.cursos ? `${kpis.cursosVinculados} com vínculo completo` : 'sem acesso', chave: 'cursos', disponivel: areasDisponiveis.cursos },
    ]);

    function descricaoAlerta(alerta: Alerta): string {
        switch (alerta.chave) {
            case 'enquete_taxa': return `${alerta.valor} enquete(s) com taxa de resposta baixa${alerta.referencia ? `; menor taxa: ${alerta.taxa ?? 0}% em “${alerta.referencia}”` : ''}.`;
            case 'fluxo_parado': return `${alerta.valor} fluxo(s) parado(s) há pelo menos 14 dias${alerta.referencia ? `; mais antigo: “${alerta.referencia}” (${alerta.dias ?? 0} dias)` : ''}.`;
            case 'lista_ausencias': return `${alerta.valor} lista(s) com ausências iguais ou superiores a 30%${alerta.referencia ? `; maior índice: ${alerta.percentual ?? 0}% em “${alerta.referencia}”` : ''}.`;
            case 'curso_vinculo': return `${alerta.valor} curso(s) com vínculos curriculares incompletos.`;
            case 'programacao_vazia': return `${alerta.valor} programação(ões) sem eventos no mês corrente.`;
        }
        return 'Regra gerencial acionada.';
    }
</script>

<section class="exec-painel" aria-label="Resumo executivo da gestão acadêmica">
    <div class="exec-titulo-linha">
        <div>
            <h2>Visão executiva da gestão acadêmica</h2>
            <p>Consolidado das oito áreas, pendências operacionais e execução da instrução.</p>
        </div>
    </div>

    <div class="exec-sinais" aria-label="Indicadores de atenção">
        <article class="exec-sinal exec-sinal-critico">
            <span>Críticos</span>
            <strong>{criticos}</strong>
            <small>Fluxos ≥ 14 dias e alertas de nível alto</small>
        </article>
        <article class="exec-sinal exec-sinal-atencao">
            <span>Atenção</span>
            <strong>{atencao}</strong>
            <small>Fluxos de 7 a 13 dias, alertas médios e frequência</small>
        </article>
        <article class="exec-sinal">
            <span>Fluxos em aberto</span>
            <strong>{kpis.fluxosPendentes}</strong>
            <small>Formulários, avisos, listas e diários de instrução e de rotina</small>
        </article>
        <article class="exec-sinal">
            <span>Ocorrências de frequência</span>
            <strong>{alertasFrequenciaTotal === null ? '—' : alertasFrequenciaTotal}</strong>
            <small>{alertasFrequenciaTotal === null
                ? 'Indicador não autorizado para este perfil'
                : `${alertasFrequenciaAbaixo ?? 0} abaixo da regra · ${alertasFrequenciaTotal - (alertasFrequenciaAbaixo ?? 0)} próximas — presença pela carga horária`}</small>
        </article>
    </div>

    <div class="exec-secao-cabecalho">
        <h3>Situação das oito áreas</h3>
        <span>Os totais seguem o escopo indicado em cada cartão.</span>
    </div>
    <div class="exec-areas">
        {#each areas as area (area.chave)}
            <a class="exec-area" href={relatoriosUrl}>
                <span>{area.nome}</span>
                <strong>{area.disponivel ? area.valor : '—'}</strong>
                <small>{area.nota}</small>
            </a>
        {/each}
    </div>

    <div class="exec-duas-colunas">
        <section class="exec-bloco" aria-labelledby="exec-alertas-titulo">
            <div class="exec-secao-cabecalho">
                <h3 id="exec-alertas-titulo">Alertas gerenciais</h3>
                <span>{alertas.length} regra(s) acionada(s)</span>
            </div>
            {#if alertas.length}
                <ul class="exec-alertas">
                    {#each alertas as alerta (`${alerta.chave}-${alerta.referencia ?? ''}`)}
                        <li class={`exec-alerta exec-alerta-${alerta.nivel}`}>
                            <span class="exec-alerta-nivel">{alerta.nivel === 'alto' ? 'Crítico' : alerta.nivel === 'medio' ? 'Atenção' : 'Informativo'}</span>
                            <span>{descricaoAlerta(alerta)}</span>
                        </li>
                    {/each}
                </ul>
            {:else}
                <p class="exec-vazio">Nenhuma regra de alerta foi acionada neste momento.</p>
            {/if}
        </section>

        <section class="exec-bloco" aria-labelledby="exec-gargalos-titulo">
            <div class="exec-secao-cabecalho">
                <h3 id="exec-gargalos-titulo">Principais gargalos</h3>
                <span>Por etapa dos fluxos abertos</span>
            </div>
            {#if gargalos.length}
                <div class="exec-gargalos">
                    {#each gargalos.slice(0, 4) as gargalo (`${gargalo.modalidade}-${gargalo.ordem}-${gargalo.tipo}`)}
                        <div class="exec-gargalo">
                            <div><strong>{rotuloModalidade(gargalo.modalidade)} · {rotuloEtapa(gargalo.ordem, gargalo.tipo)}</strong><span>{gargalo.quantidade} pendência(s)</span></div>
                            <small>Idade média: {gargalo.idadeMediaDias} dias · Mais antiga: {gargalo.maisAntigoDias} dias</small>
                        </div>
                    {/each}
                </div>
            {:else}
                <p class="exec-vazio">Não há fluxos abertos para análise de gargalos.</p>
            {/if}
        </section>
    </div>

    <section class="exec-integracao" aria-labelledby="exec-integracao-titulo">
        <div class="exec-secao-cabecalho">
            <h3 id="exec-integracao-titulo">Execução da instrução · Programação × Diário</h3>
            <span>{integracao ? 'No período selecionado' : 'Indicador condicionado à permissão de programação e diário'}</span>
        </div>
        {#if integracao}
            <div class="exec-integracao-topo">
                <strong>{integracao.percentualvinculado.toLocaleString('pt-BR')}%</strong>
                <span>dos eventos programados possuem vínculo localizado em diário</span>
            </div>
            <div class="exec-progresso" role="img" aria-label={`${integracao.percentualvinculado}% dos eventos possuem vínculo com diário`}>
                <span style={`width:${Math.max(0, Math.min(100, integracao.percentualvinculado))}%`}></span>
            </div>
            <div class="exec-integracao-numeros">
                <div><strong>{integracao.eventostotais}</strong><span>Eventos programados</span></div>
                <div><strong>{integracao.eventosvinculados}</strong><span>Com vínculo em diário</span></div>
                <div><strong>{integracao.eventossemvinculo}</strong><span>Sem vínculo localizado</span></div>
                <div><strong>{integracao.diariosvinculados}</strong><span>Diários associados</span></div>
            </div>
            {#if integracao.eventossemvinculo > 0}
                <p class="exec-nota-atencao">{integracao.eventossemvinculo} evento(s) não possuem vínculo localizado. Verifique se o diário é obrigatório e se o registro correspondente foi realizado.</p>
            {:else if integracao.eventostotais > 0}
                <p class="exec-nota-ok">Todos os eventos do recorte possuem ao menos um vínculo registrado em diário.</p>
            {:else}
                <p class="exec-vazio">Não há eventos programados no período para realizar o cruzamento.</p>
            {/if}
            <p class="exec-nota">Vínculo em diário não comprova, isoladamente, que a aula foi ministrada ou que o diário foi concluído.</p>
        {:else}
            <p class="exec-vazio">O cruzamento não está disponível para este perfil ou não há autorização simultânea para consultar programação e diários.</p>
        {/if}
    </section>
</section>

<style>
    .exec-painel { display:flex; flex-direction:column; gap:1rem; }
    .exec-titulo-linha,.exec-secao-cabecalho { display:flex; align-items:center; justify-content:space-between; gap:.75rem; }
    .exec-titulo-linha h2 { margin:0; font-size:1.2rem; font-weight:750; }
    .exec-titulo-linha p,.exec-secao-cabecalho span { margin:.2rem 0 0; color:var(--sys-muted); font-size:.78rem; }
    .exec-secao-cabecalho { margin-bottom:.65rem; }
    .exec-secao-cabecalho h3 { margin:0; font-size:.94rem; font-weight:700; }
    .exec-sinais { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:.65rem; }
    .exec-sinal,.exec-area,.exec-bloco,.exec-integracao { border:1px solid var(--color-base-300); border-radius:var(--sys-raio-card); background:var(--color-base-100); padding:.85rem; }
    .exec-sinal { display:flex; flex-direction:column; gap:.15rem; }
    .exec-sinal span { font-size:.76rem; color:var(--sys-muted); }
    .exec-sinal strong { font-size:1.65rem; line-height:1.2; font-variant-numeric:tabular-nums; }
    .exec-sinal small,.exec-area small { color:var(--sys-muted); font-size:.7rem; }
    .exec-sinal-critico strong { color:var(--color-error); }
    .exec-sinal-atencao strong { color:var(--color-warning); }
    .exec-areas { display:grid; grid-template-columns:repeat(8,minmax(0,1fr)); gap:.55rem; }
    .exec-area { display:flex; flex-direction:column; gap:.2rem; text-decoration:none; color:inherit; min-width:0; }
    .exec-area:hover { border-color:var(--sys-brand); text-decoration:none; }
    .exec-area span { font-size:.72rem; color:var(--sys-muted); min-height:2em; }
    .exec-area strong { font-size:1.45rem; font-variant-numeric:tabular-nums; }
    .exec-duas-colunas { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:.75rem; }
    .exec-alertas,.exec-gargalos { display:flex; flex-direction:column; gap:.5rem; margin:0; padding:0; list-style:none; }
    .exec-alerta { display:grid; grid-template-columns:5.5rem 1fr; gap:.6rem; padding:.55rem; border-radius:.45rem; background:var(--color-base-200); font-size:.78rem; }
    .exec-alerta-nivel { font-weight:700; }
    .exec-alerta-alto .exec-alerta-nivel { color:var(--color-error); }
    .exec-alerta-medio .exec-alerta-nivel { color:var(--color-warning); }
    .exec-alerta-baixo .exec-alerta-nivel { color:var(--sys-muted); }
    .exec-gargalo { padding:.5rem 0; border-bottom:1px solid var(--color-base-300); }
    .exec-gargalo:last-child { border-bottom:0; }
    .exec-gargalo div { display:flex; justify-content:space-between; gap:.5rem; font-size:.8rem; }
    .exec-gargalo div span,.exec-gargalo small { color:var(--sys-muted); }
    .exec-gargalo small { font-size:.72rem; }
    .exec-integracao-topo { display:flex; align-items:baseline; gap:.6rem; flex-wrap:wrap; }
    .exec-integracao-topo strong { font-size:1.7rem; }
    .exec-integracao-topo span { color:var(--sys-muted); font-size:.8rem; }
    .exec-progresso { height:.65rem; border-radius:1rem; background:var(--color-base-200); overflow:hidden; margin:.5rem 0 .8rem; }
    .exec-progresso span { display:block; height:100%; background:var(--color-success); border-radius:inherit; }
    .exec-integracao-numeros { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:.6rem; }
    .exec-integracao-numeros div { display:flex; flex-direction:column; }
    .exec-integracao-numeros strong { font-size:1.2rem; font-variant-numeric:tabular-nums; }
    .exec-integracao-numeros span { color:var(--sys-muted); font-size:.72rem; }
    .exec-nota,.exec-nota-atencao,.exec-nota-ok,.exec-vazio { margin:.65rem 0 0; font-size:.76rem; color:var(--sys-muted); }
    .exec-nota-atencao { color:var(--color-warning); }
    .exec-nota-ok { color:var(--color-success); }
    @media(max-width:900px) { .exec-areas { grid-template-columns:repeat(4,minmax(0,1fr)); } }
    @media(max-width:640px) { .exec-sinais { grid-template-columns:repeat(2,minmax(0,1fr)); } .exec-duas-colunas { grid-template-columns:1fr; } .exec-integracao-numeros { grid-template-columns:repeat(2,minmax(0,1fr)); } .exec-areas { grid-template-columns:repeat(2,minmax(0,1fr)); } .exec-titulo-linha { align-items:flex-start; flex-direction:column; } }
</style>
