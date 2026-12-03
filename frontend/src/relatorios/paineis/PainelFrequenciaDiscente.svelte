<script lang="ts" module>
    /** Frequência do discente em uma unidade didática do currículo do curso. */
    export interface FrequenciaUnidade {
        id: number;
        nome: string;
        listas: number;
        presencas: number;
        ausencias: number;
        percentual: number | null;
        horaspresentes: number;
        horasregistradas: number;
        cargahoraria: number;
        percentualcarga: number | null;
        /** `carga`: (carga − horas de ausência) ÷ carga; `listas`: sem carga, presenças ÷ listas. */
        base: 'carga' | 'listas';
        horasausentes: number;
        referencia: number;
        projeto: string;
        margem: number;
        situacao: 'abaixo' | 'alerta' | 'regular' | 'sem-regra' | 'sem-dados';
    }

    /** Linha de lista de presença do discente: o que o painel precisa dela. */
    export interface PresencaDiscente {
        presenca: string;
        motivo: string;
        motivosigla: string;
        /** Duração do encontro (hora-aula da frequência). */
        horas: number;
        /** Unidades didáticas dos eventos da lista. */
        unidadeids?: number[];
    }

    /** Regra de frequência de um projeto pedagógico do curso. */
    export interface RegraFrequencia {
        id: number;
        nome: string;
        frequencia: number;
    }
</script>

<script lang="ts">
    /**
     * Painel de frequência do discente: regra do projeto pedagógico, presença por
     * unidade didática em relação à carga horária ((carga − horas de ausência) ÷
     * carga, `listas_presenca::percentual_presenca()` no servidor), ausências por
     * motivo e a tabela por unidade com a situação frente à regra.
     *
     * Compartilhado pelo "Relatório por discente" das listas de presença e pelo
     * Relatório discente (§6: componente de 2+ telas não se copia).
     * Somente leitura; os dados vêm de `relatorios::presencas_do_discente()`.
     */
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { SEM_DATA } from '../../lib/datas';
    import Selo from '../../lib/ui/Selo.svelte';
    import BarChart from '../../lib/graficos/BarChart.svelte';
    import PieChart from '../../lib/graficos/PieChart.svelte';
    import type { Barra, Fatia } from '../../lib/graficos/types';

    let {
        nome,
        unidades,
        projetos,
        listas,
        idBase = 'gs-frequencia-discente',
    }: {
        /** Nome do discente (rótulos acessíveis dos gráficos). */
        nome: string;
        unidades: FrequenciaUnidade[];
        projetos: RegraFrequencia[];
        listas: PresencaDiscente[];
        /** Prefixo dos ids, para mais de um painel na mesma página. */
        idBase?: string;
    } = $props();

    // Painel de frequência por unidade didática: barras do percentual de presença
    // (cor pela situação frente à regra do projeto) e a tabela com as horas.
    const COR_SITUACAO: Record<FrequenciaUnidade['situacao'], string> = {
        abaixo: 'var(--color-error)',
        alerta: 'var(--color-warning)',
        regular: 'var(--color-success)',
        'sem-regra': 'var(--color-info)',
        'sem-dados': 'var(--color-base-300)',
    };
    const ROTULO_SITUACAO: Record<FrequenciaUnidade['situacao'], string> = {
        abaixo: 'Abaixo da regra',
        alerta: 'Próxima da regra',
        regular: 'Regular',
        'sem-regra': 'Sem regra',
        'sem-dados': 'Sem listas',
    };
    const TOM_SITUACAO: Record<FrequenciaUnidade['situacao'], 'erro' | 'aviso' | 'sucesso' | 'info' | 'neutro'> = {
        abaixo: 'erro',
        alerta: 'aviso',
        regular: 'sucesso',
        'sem-regra': 'info',
        'sem-dados': 'neutro',
    };
    let barrasUnidades = $derived<Barra[]>(unidades
        .filter((unidade) => unidade.percentual !== null)
        .map((unidade) => ({
            id: unidade.id,
            rotulo: unidade.nome,
            valor: unidade.percentual ?? 0,
            max: 100,
            cor: COR_SITUACAO[unidade.situacao],
        })));
    let totalHorasPresentes = $derived(unidades.reduce((soma, u) => soma + u.horaspresentes, 0));
    let totalCarga = $derived(unidades.reduce((soma, u) => soma + u.cargahoraria, 0));

    // Ausências por motivo: cada ausência (marcação efetiva) entra no motivo
    // escolhido — ou em "Sem motivo informado" —, com as horas do encontro. O
    // percentual é sobre o total de ausências; as horas, sobre o total de horas
    // de ausência. Conta sobre todas as listas do discente (não segue o filtro).
    interface MotivoAusencia {
        chave: string;
        rotulo: string;
        quantidade: number;
        horas: number;
        percentual: number;
        percentualhoras: number;
    }
    let ausenciasPorMotivo = $derived.by((): MotivoAusencia[] => {
        const ausentes = listas.filter((linha) => linha.presenca === 'A');
        const mapa = new Map<string, { rotulo: string; quantidade: number; horas: number }>();
        for (const linha of ausentes) {
            const chave = linha.motivo || linha.motivosigla || '';
            const rotulo = chave
                ? (linha.motivosigla && linha.motivo ? `${linha.motivosigla} · ${linha.motivo}` : chave)
                : 'Sem motivo informado';
            const atual = mapa.get(chave) ?? { rotulo, quantidade: 0, horas: 0 };
            atual.quantidade++;
            atual.horas += linha.horas ?? 0;
            mapa.set(chave, atual);
        }
        const total = ausentes.length;
        const totalHoras = ausentes.reduce((soma, linha) => soma + (linha.horas ?? 0), 0);
        return [...mapa.entries()]
            .map(([chave, item]) => ({
                chave,
                rotulo: item.rotulo,
                quantidade: item.quantidade,
                horas: item.horas,
                percentual: total ? Math.round((item.quantidade * 1000) / total) / 10 : 0,
                percentualhoras: totalHoras ? Math.round((item.horas * 1000) / totalHoras) / 10 : 0,
            }))
            .sort((a, b) => b.quantidade - a.quantidade || a.rotulo.localeCompare(b.rotulo));
    });
    let fatiasMotivos = $derived<Fatia[]>(ausenciasPorMotivo.map((item) => ({
        id: item.chave || 'sem-motivo',
        rotulo: item.rotulo,
        total: item.quantidade,
    })));
    let totalAusencias = $derived(ausenciasPorMotivo.reduce((soma, item) => soma + item.quantidade, 0));

    function horas(valor: number): string {
        return `${String(Math.round(valor * 100) / 100).replace('.', ',')} h`;
    }

    function percentual(valor: number | null): string {
        return valor === null ? SEM_DATA : `${String(valor).replace('.', ',')}%`;
    }
</script>

<!-- Painel de frequência por unidade didática (regra do projeto pedagógico). -->
<section class="gs-rel-discente-painel" aria-labelledby={`${idBase}-titulo`}>
    <h4 id={`${idBase}-titulo`} class="gs-passo-subtitulo">Frequência por unidade didática</h4>
    <p class="gs-rel-discente-regra">
        <strong>Regra de frequência do projeto pedagógico:</strong>
        {#if projetos.length === 0}
            {SEM_DATA}
        {:else}
            {projetos.map((projeto) => `${projeto.nome}: ${projeto.frequencia > 0
                ? `mínimo de ${projeto.frequencia}%` : 'sem regra'}`).join(' · ')}
        {/if}
        <span class="sys-muted">
            · "Próxima da regra" vai até {unidades[0]?.margem ?? 5} pontos acima da referência.
        </span>
    </p>
    <p class="gs-rel-discente-regra">
        <strong>Como a presença é calculada:</strong>
        (carga horária − horas de ausência) ÷ carga horária da unidade didática; cada lista vale a
        duração do encontro.
    </p>
    <p class="gs-rel-discente-regra">
        <strong>Total de presenças / total de carga horária:</strong>
        {horas(totalHorasPresentes)} / {horas(totalCarga)}
        ({percentual(totalCarga > 0 ? Math.round((totalHorasPresentes * 1000) / totalCarga) / 10 : null)})
    </p>
    {#if barrasUnidades.length > 0}
        <BarChart barras={barrasUnidades} sufixo="%"
            ariaLabel={`Percentual de presença por unidade didática de ${nome}`} />
    {/if}
    <!-- Ausências por motivo: percentual de cada motivo sobre as ausências. -->
    <h5 class="gs-rel-discente-subtitulo">Ausências por motivo</h5>
    {#if totalAusencias === 0}
        <p class="sys-muted">Nenhuma ausência registrada para o discente no curso.</p>
    {:else}
        <div class="gs-rel-discente-motivos">
            <PieChart fatias={fatiasMotivos} centroTitulo={String(totalAusencias)}
                centroSubtitulo="ausência(s)"
                ariaLabel={`Ausências por motivo de ${nome}`} />
            <div class="gs-rel-discente-tabela">
                <Table striped={true} border={false} class="sys-tabela" aria-label="Ausências por motivo">
                    <thead>
                        <tr>
                            <th scope="col">Motivo da ausência</th>
                            <th scope="col">Ausências</th>
                            <th scope="col">% das ausências</th>
                            <th scope="col">Horas</th>
                            <th scope="col">% das horas de ausência</th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each ausenciasPorMotivo as item (item.chave)}
                            <TableBodyRow>
                                <th scope="row">{item.rotulo}</th>
                                <td>{item.quantidade}</td>
                                <td>{percentual(item.percentual)}</td>
                                <td>{horas(item.horas)}</td>
                                <td>{percentual(item.percentualhoras)}</td>
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            </div>
        </div>
    {/if}

    <h5 class="gs-rel-discente-subtitulo">Frequência por unidade didática</h5>
    {#if unidades.length === 0}
        <p class="sys-vazio">O currículo do curso não tem unidades didáticas vinculadas.</p>
    {:else}
        <div class="gs-rel-discente-tabela">
            <Table striped={true} border={false} class="sys-tabela"
                aria-label="Frequência por unidade didática">
                <thead>
                    <tr>
                        <th scope="col">Unidade didática</th>
                        <th scope="col">Listas</th>
                        <th scope="col">Presenças</th>
                        <th scope="col">Ausências</th>
                        <th scope="col">Presença (% da carga horária)</th>
                        <th scope="col">Horas de ausência / carga horária</th>
                        <th scope="col">Horas presentes / carga horária</th>
                        <th scope="col">Regra do projeto</th>
                        <th scope="col">Situação</th>
                    </tr>
                </thead>
                <tbody>
                    {#each unidades as unidade (unidade.id)}
                        <TableBodyRow>
                            <th scope="row">{unidade.nome}</th>
                            <td>{unidade.listas}</td>
                            <td>{unidade.presencas}</td>
                            <td>{unidade.ausencias}</td>
                            <td>
                                {percentual(unidade.percentual)}
                                {#if unidade.base === 'listas' && unidade.percentual !== null}
                                    <span class="sys-muted">(sem carga horária: por listas)</span>
                                {/if}
                            </td>
                            <td>
                                {horas(unidade.horasausentes)} / {unidade.cargahoraria > 0
                                    ? horas(unidade.cargahoraria) : SEM_DATA}
                            </td>
                            <td>
                                {horas(unidade.horaspresentes)} / {unidade.cargahoraria > 0
                                    ? horas(unidade.cargahoraria) : SEM_DATA}
                                ({percentual(unidade.percentualcarga)})
                            </td>
                            <td>{unidade.referencia > 0 ? `${unidade.referencia}%` : 'Sem regra'}</td>
                            <td>
                                <Selo tom={TOM_SITUACAO[unidade.situacao]} tamanho="sm">
                                    {ROTULO_SITUACAO[unidade.situacao]}
                                </Selo>
                            </td>
                        </TableBodyRow>
                    {/each}
                </tbody>
            </Table>
        </div>
    {/if}
</section>

<style>
    .gs-rel-discente-painel {
        display: grid;
        gap: 0.6rem;
        padding: 0.85rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio-card);
        background: var(--sys-fundo-subtil);
    }
    .gs-rel-discente-regra {
        margin: 0;
    }
    .gs-rel-discente-subtitulo {
        margin: 0.4rem 0 0;
        font-size: 0.95rem;
        font-weight: 650;
    }
    .gs-rel-discente-motivos {
        display: grid;
        grid-template-columns: minmax(14rem, 18rem) minmax(0, 1fr);
        gap: 0.75rem;
        align-items: start;
    }
    @media (max-width: 760px) {
        .gs-rel-discente-motivos {
            grid-template-columns: 1fr;
        }
    }
</style>
