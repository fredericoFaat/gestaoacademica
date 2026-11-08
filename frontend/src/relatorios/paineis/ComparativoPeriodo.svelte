<script lang="ts">
    /**
     * Comparação executiva de períodos, compartilhada pelos sete relatórios
     * (docs/ESPECIFICACAO_DASHBOARDS_EXECUTIVOS.md).
     *
     * Os registros recebidos já respeitam os filtros não temporais do relatório
     * (situação, tipo, busca, etapa, modalidade); a janela temporal é escolhida
     * aqui, por isso o pai monta a base sem o filtro de período legado.
     *
     * O valor agregado é a soma do indicador (enquetes criadas, eventos,
     * horas...) e a quantidade de registros aparece separada. A variação não é
     * rotulada como melhoria ou piora: o significado depende do indicador.
     */
    import { SEM_DATA } from '../../lib/datas';

    type Registro = { timestamp: number; valor: number };

    let {
        registros = [],
        rotulo = 'registros',
    }: {
        registros: Registro[];
        rotulo?: string;
    } = $props();

    type ModoComparacao = 'automatico' | 'manual';
    let modoComparacao = $state<ModoComparacao>('automatico');

    const hoje = new Date();
    const iso = (data: Date): string => {
        const ano = data.getFullYear();
        const mes = String(data.getMonth() + 1).padStart(2, '0');
        const dia = String(data.getDate()).padStart(2, '0');
        return `${ano}-${mes}-${dia}`;
    };
    const deslocar = (data: Date, dias: number): Date => {
        const copia = new Date(data.getFullYear(), data.getMonth(), data.getDate());
        copia.setDate(copia.getDate() + dias);
        return copia;
    };

    let inicioAtual = $state(iso(deslocar(hoje, -29)));
    let fimAtual = $state(iso(hoje));
    let inicioAnterior = $state(iso(deslocar(hoje, -59)));
    let fimAnterior = $state(iso(deslocar(hoje, -30)));

    function inicioEpoch(valor: string): number | null {
        if (!valor) {
            return null;
        }
        const [ano, mes, dia] = valor.split('-').map(Number);
        return Math.floor(new Date(ano, mes - 1, dia, 0, 0, 0).getTime() / 1000);
    }

    function fimEpoch(valor: string): number | null {
        if (!valor) {
            return null;
        }
        const [ano, mes, dia] = valor.split('-').map(Number);
        return Math.floor(new Date(ano, mes - 1, dia, 23, 59, 59).getTime() / 1000);
    }

    const automatico = $derived({
        inicioAtual: inicioEpoch(iso(deslocar(hoje, -29))),
        fimAtual: fimEpoch(iso(hoje)),
        inicioAnterior: inicioEpoch(iso(deslocar(hoje, -59))),
        fimAnterior: fimEpoch(iso(deslocar(hoje, -30))),
    });

    let faixas = $derived(modoComparacao === 'automatico' ? automatico : {
        inicioAtual: inicioEpoch(inicioAtual),
        fimAtual: fimEpoch(fimAtual),
        inicioAnterior: inicioEpoch(inicioAnterior),
        fimAnterior: fimEpoch(fimAnterior),
    });

    function somar(inicio: number | null, fim: number | null): { quantidade: number; valor: number } {
        if (inicio === null || fim === null || fim < inicio) {
            return { quantidade: 0, valor: 0 };
        }
        const encontrados = registros.filter((item) => item.timestamp >= inicio && item.timestamp <= fim);
        return {
            quantidade: encontrados.length,
            valor: encontrados.reduce(
                (total, item) => total + (Number.isFinite(item.valor) ? item.valor : 0),
                0,
            ),
        };
    }

    let atual = $derived(somar(faixas.inicioAtual, faixas.fimAtual));
    let anterior = $derived(somar(faixas.inicioAnterior, faixas.fimAnterior));
    let variacao = $derived(anterior.valor === 0
        ? (atual.valor === 0 ? 0 : null)
        : ((atual.valor - anterior.valor) / anterior.valor) * 100);
    let periodoValido = $derived(
        faixas.inicioAtual !== null && faixas.fimAtual !== null
        && faixas.inicioAnterior !== null && faixas.fimAnterior !== null
        && faixas.fimAtual >= faixas.inicioAtual
        && faixas.fimAnterior >= faixas.inicioAnterior,
    );

    const numero = (valor: number): string =>
        new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 1 }).format(valor);
    const dataCurta = (valor: string): string => valor ? valor.split('-').reverse().join('/') : SEM_DATA;
</script>

<section class="gs-comparativo-periodos" aria-label={`Comparação de períodos: ${rotulo}`}>
    <div class="gs-comparativo-cabecalho">
        <div>
            <h4>Comparação de períodos</h4>
            <p>
                Compare o volume de {rotulo}, mantendo os filtros de situação, tipo e
                demais critérios do relatório.
            </p>
        </div>
        <div class="gs-comparativo-modos" role="group" aria-label="Modo de comparação">
            <button type="button" class:ativo={modoComparacao === 'automatico'}
                aria-pressed={modoComparacao === 'automatico'}
                onclick={() => modoComparacao = 'automatico'}>Automática · 30 dias</button>
            <button type="button" class:ativo={modoComparacao === 'manual'}
                aria-pressed={modoComparacao === 'manual'}
                onclick={() => modoComparacao = 'manual'}>Personalizada</button>
        </div>
    </div>

    {#if modoComparacao === 'manual'}
        <div class="gs-comparativo-datas">
            <label>
                Período atual
                <span>
                    <input type="date" bind:value={inicioAtual} aria-label="Início do período atual" />
                    <input type="date" bind:value={fimAtual} aria-label="Fim do período atual" />
                </span>
            </label>
            <label>
                Período de comparação
                <span>
                    <input type="date" bind:value={inicioAnterior}
                        aria-label="Início do período de comparação" />
                    <input type="date" bind:value={fimAnterior}
                        aria-label="Fim do período de comparação" />
                </span>
            </label>
        </div>
    {/if}

    {#if !periodoValido}
        <p class="gs-comparativo-invalido" role="alert">
            Informe intervalos válidos: a data final deve ser igual ou posterior à inicial.
        </p>
    {:else}
        <div class="gs-comparativo-grade">
            <article class="gs-comparativo-item">
                <span>Período atual</span>
                <strong>{numero(atual.valor)}</strong>
                <small>
                    {numero(atual.quantidade)} registros ·
                    {modoComparacao === 'automatico'
                        ? 'últimos 30 dias'
                        : `${dataCurta(inicioAtual)} a ${dataCurta(fimAtual)}`}
                </small>
            </article>
            <article class="gs-comparativo-item">
                <span>Período comparado</span>
                <strong>{numero(anterior.valor)}</strong>
                <small>
                    {numero(anterior.quantidade)} registros ·
                    {modoComparacao === 'automatico'
                        ? '30 dias anteriores'
                        : `${dataCurta(inicioAnterior)} a ${dataCurta(fimAnterior)}`}
                </small>
            </article>
            <article class="gs-comparativo-item">
                <span>Variação do indicador</span>
                <strong class:positivo={variacao !== null && variacao > 0}
                    class:negativo={variacao !== null && variacao < 0}>
                    {variacao === null ? SEM_DATA : `${variacao > 0 ? '+' : ''}${numero(variacao)}%`}
                </strong>
                <small>
                    {variacao === null
                        ? 'Sem base anterior para calcular'
                        : variacao > 0
                            ? 'Aumento em relação ao período comparado'
                            : variacao < 0
                                ? 'Redução em relação ao período comparado'
                                : 'Sem variação'}
                </small>
            </article>
        </div>
        <p class="gs-comparativo-nota">
            O primeiro valor representa a soma do indicador selecionado; a quantidade
            de registros é exibida separadamente. Variação positiva não significa
            necessariamente melhora: interprete conforme a finalidade do indicador.
        </p>
    {/if}
</section>
