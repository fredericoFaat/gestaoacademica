<script lang="ts">
    /**
     * Matrizes agenda × evento da semana (segunda a domingo) do dia da matriz,
     * um dia embaixo do outro — conteúdo da matriz da Programação.
     *
     * Lê uma `programacao_matriz` por dia e desenha pela `GradeSemana`
     * (compartilhada com a lista de presença). O card de qualquer dia vem de quem
     * monta (`card`, que abre o evento naquele dia), o nome do dia escolhe o dia
     * das ações da matriz e os dias podem ser marcados para a replicação da
     * modalidade. As setas trocam a semana movendo o campo Dia.
     */
    import type { Snippet } from 'svelte';
    import { untrack } from 'svelte';
    import { operationApi } from '../../lib/api';
    import { semanaDoDia } from '../../lib/calendario';
    import type { ConfigApp } from '../../lib/mount';
    import GradeSemana from './GradeSemana.svelte';
    import { filtrarLinhas, resumoDasLinhas, type ResumoEventos } from './matriz';
    import type { DiaGrade, EventoMatriz, LinhaMatriz, MatrizProgramacao } from './tipos';

    let {
        config,
        modalidadeid,
        agendaids,
        dia = $bindable(),
        versao = 0,
        card,
        marcados = $bindable([]),
        filtro = '',
        resumo = $bindable({ eventos: 0, avulsos: 0, unidades: 0 }),
        ferramentas,
        acoesDia,
    }: {
        config: ConfigApp;
        /** Modalidade de horário herdada pelas agendas (as colunas). */
        modalidadeid: number;
        /** Agendas selecionadas na Programação: as linhas. */
        agendaids: number[];
        /** Dia da matriz (`aaaa-mm-dd`): define a semana mostrada. */
        dia: string;
        /** Muda quando a programação é gravada: relê a semana. */
        versao?: number;
        /** Card do evento (linha, evento e a data do dia em `aaaa-mm-dd`). */
        card: Snippet<[LinhaMatriz, EventoMatriz, string]>;
        /**
         * Dias marcados (`aaaa-mm-dd`) para a replicação da modalidade: a
         * multiseleção vale entre semanas (o dia de outra semana continua marcado).
         */
        marcados?: string[];
        /** Texto do filtro da programação: recorta os eventos de cada dia. */
        filtro?: string;
        /** Totais da semana (já com o filtro), para os indicadores do painel. */
        resumo?: ResumoEventos;
        /** Controles à esquerda do período (o campo do filtro). */
        ferramentas?: Snippet;
        /** Ações no cabeçalho de cada dia (`aaaa-mm-dd`). */
        acoesDia?: Snippet<[string]>;
    } = $props();

    let semana = $derived(semanaDoDia(dia));
    // Chave da semana: trocar o dia dentro da mesma semana não relê os sete dias.
    let chaveSemana = $derived(semana.join(','));
    let matrizes = $state<(MatrizProgramacao | null)[]>([]);
    let datasLidas = $state<string[]>([]);
    let carregando = $state(false);
    let erro = $state('');
    let requisicao = 0;

    // Só as agendas selecionadas: o serviço recorta as linhas (`agendaids`).
    let dias = $derived<DiaGrade[]>(datasLidas.flatMap((data, indice) => {
        const matriz = matrizes[indice];
        return matriz ? [{
            data,
            slots: matriz.slots,
            linhas: filtrarLinhas((matriz.linhas ?? []).filter((linha) => agendaids.includes(linha.agendaid)), filtro),
        }] : [];
    }));

    $effect(() => {
        resumo = resumoDasLinhas(dias.flatMap((item) => item.linhas));
    });

    async function carregar(datas: string[], modalidade: number, ids: number[]): Promise<void> {
        const pedido = ++requisicao;
        erro = '';
        if (modalidade <= 0 || datas.length === 0 || ids.length === 0) {
            matrizes = [];
            datasLidas = [];
            carregando = false;
            return;
        }
        carregando = true;
        const respostas = await Promise.all(datas.map((data) =>
            operationApi<MatrizProgramacao>(config.apiUrl, config.sesskey, 'programacao_matriz',
                { modalidadeid: modalidade, data, agendaids: ids })));
        if (pedido !== requisicao) return;
        carregando = false;
        const falha = respostas.find((resposta) => !resposta.ok);
        if (falha && !falha.ok) {
            erro = falha.error;
        }
        matrizes = respostas.map((resposta) => (resposta.ok ? resposta : null));
        datasLidas = datas;
    }

    $effect(() => {
        // Semana, modalidade, agendas ou gravação nova: relê os sete dias.
        const datas = chaveSemana === '' ? [] : chaveSemana.split(',');
        const modalidade = modalidadeid;
        const ids = agendaids.join(',');
        versao;
        untrack(() => void carregar(datas, modalidade, ids === '' ? [] : ids.split(',').map(Number)));
    });
</script>

<GradeSemana bind:dia bind:marcados marcavel recolhidos {dias} {carregando} {erro} {card} {ferramentas} {acoesDia}
    aviso={modalidadeid <= 0 ? 'Defina a modalidade de horário das agendas para ver as matrizes da semana.' : ''} />
