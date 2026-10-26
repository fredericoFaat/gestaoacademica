<script lang="ts">
    /**
     * Relatório da gestão acadêmica (somente leitura).
     *
     * A tela segue a experiência completa do divisaodeensino, adaptada ao modelo
     * de enquetes do gestaoacademica: filtro por situação, estatísticas, gráfico
     * por tipo de questão, respostas de texto, pareceres, exportação CSV,
     * impressão/PDF e trilha de auditoria. Arquivar e excluir continuam nas seções
     * próprias (Arquivo e Gestão de serviços).
     */
    import { tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { baixarCsv } from '../lib/csv';
    import { aprisionarFoco } from '../lib/foco';
    import IconeInforme from '../lib/IconeInforme.svelte';
    import IconePublicacao from '../lib/IconePublicacao.svelte';
    import MapaFluxo from '../lib/MapaFluxo.svelte';
    import { passosDoFluxo } from '../lib/fluxo';
    import ToastStack from '../gestaoservicos/ToastStack.svelte';
    import DialogoConfirmacao from '../gestaoservicos/DialogoConfirmacao.svelte';
    import { SEM_DATA, dataCurta, dataHora as data } from '../lib/datas';

    let { config }: { config: ConfigApp } = $props();

    type Secao = 'relatorios' | 'respostas';
    type Filtro = 'todas' | 'ativas' | 'arquivadas';
    /** Cada atalho do cartão abre o relatório de uma modalidade. */
    type Modo = 'enquete' | 'informe' | 'lista_presenca' | 'publicacao';

    interface ItemResposta {
        ordem: number;
        tipo: string;
        enunciado: string;
        resposta: string;
    }

    interface Resposta {
        id: number;
        enquete: { id: number; name: string; code: string };
        tipo: string;
        modelo: string;
        anonima: boolean;
        usuario: string;
        timecreated: number;
        itens: ItemResposta[];
    }

    interface Parecer {
        usuario: string;
        parecer: string;
        timemodified: number;
    }

    interface ResumoEnquete {
        id: number;
        name: string;
        code: string;
        anonima: boolean;
        tipo: string;
        modelo: string;
        datainicio: number;
        datafim: number;
        /** Data de criação: base dos KPIs e do volume mensal de respostas. */
        timecreated: number;
        /** Data do arquivamento (0 enquanto o fluxo não termina). */
        arquivadaem: number;
        arquivada: boolean;
        enviados: number;
        respondidos: number;
        pendentes: number;
        taxa: number;
        pareceres?: Parecer[];
        podeparecer: boolean;
    }

    interface Distribuicao {
        rotulo: string;
        total: number;
    }

    interface TextoResposta {
        resposta: string;
        respondente: string;
        timecreated: number;
    }

    interface PerguntaResultado {
        ordem: number;
        tipo: string;
        enunciado: string;
        alternativas: string[];
        total: number;
        distribuicao: Distribuicao[];
        textos: TextoResposta[];
        media: number | null;
    }

    interface Relatorio {
        enquete: {
            id: number;
            name: string;
            code: string;
            anonima: boolean;
            tipo: string;
            modelo: string;
            datainicio: number;
            datafim: number;
            timecreated: number;
            arquivadaem: number;
            arquivada: boolean;
        };
        estatisticas: { enviados: number; respondidos: number; pendentes: number; taxa: number };
        perguntas: PerguntaResultado[];
        pareceres: Parecer[];
    }

    /** Etapa do fluxo do informe, no mesmo formato usado pelo Mapa do fluxo. */
    interface EtapaInforme {
        id: number;
        ordem: number;
        tipo: 'analise' | 'arquivamento';
        userid: number;
        usuario: string;
        situacao: 'pendente' | 'concluida';
        timeconcluida: number;
    }

    /** Linha do relatório de informes: sem respostas, com a etapa atual do fluxo. */
    interface ResumoInforme {
        id: number;
        name: string;
        code: string;
        description: string;
        tipo: string;
        timecreated: number;
        arquivada: boolean;
        /** Data do arquivamento (0 enquanto o fluxo não termina). */
        arquivadaem: number;
        /** Início da etapa atual: quando o registro entrou na etapa que o detém. */
        etapaemt: number;
        /** Última conclusão registrada no fluxo (arquivamento, quando houver). */
        timeconcluido: number;
        etapaatual: EtapaInforme | null;
        etapastotal: number;
        etapasconcluidas: number;
        pareceres?: Parecer[];
        arquivo?: { nome: string; tamanho: number; url: string } | null;
    }

    /** Linha do relatório de listas de presença: eventos, estudantes e etapa atual. */
    interface ResumoLista {
        id: number;
        name: string;
        code: string;
        description: string;
        tipo: string;
        timecreated: number;
        arquivada: boolean;
        eventos: number;
        estudantes: number;
        etapaatual: EtapaInforme | null;
        pareceres?: Parecer[];
    }

    /** Linha do relatório de publicações: texto renderizado e situação. */
    interface ResumoPublicacao {
        id: number;
        name: string;
        code: string;
        description: string;
        tipo: string;
        texto: string;
        timecreated: number;
        arquivada: boolean;
        etapaatual: EtapaInforme | null;
        pareceres?: Parecer[];
    }

    /** Detalhe somente leitura da lista de presença ou da publicação. */
    interface RegistroRelatorio {
        enquete: {
            id: number;
            name: string;
            code: string;
            modalidade: 'lista_presenca' | 'publicacao';
            description: string;
            timecreated: number;
            arquivada: boolean;
            criadopor: string;
        };
        tipo: string;
        texto: string;
        campos: { indice: number; rotulo: string; valor: string }[];
        lista: {
            lista: {
                tempo_limite: number;
                projetonome: string;
                projetocode: string;
                cursonome: string;
                observacoes: string;
            } | null;
            eventos: { id: number; nome: string; data: number; starttime: string; endtime: string }[];
            alunos: { userid: number; nome: string; email: string; presenca: string; motivo: string }[];
        } | null;
        etapas: EtapaInforme[];
        etapaatual: EtapaInforme | null;
        pareceres: Parecer[];
    }

    /** Resultado consolidado de um informe no drawer da direita. */
    interface RelatorioInforme {
        id: number;
        name: string;
        code: string;
        description: string;
        tipo: string;
        arquivado: boolean;
        timecreated: number;
        arquivadaem?: number;
        criadopor?: string;
        etapas: EtapaInforme[];
        etapaatual: EtapaInforme | null;
        pareceres: Parecer[];
        arquivo?: { nome: string; tamanho: number; url: string } | null;
    }

    interface RegistroAuditoria {
        id: number;
        action: string;
        description: string;
        timecreated: number;
        hash: string;
        hashanterior: string;
        usuario: string;
    }

    const TIPOS: Record<string, string> = {
        curta: 'Resposta curta',
        longa: 'Resposta longa',
        alternativas5: '5 alternativas',
        numerica: 'Numérica',
        escala10: 'Escala de 1 a 10',
        likert5: 'Likert de 5 pontos',
    };

    let textoVazio = $derived(String(config.textoVazio ?? ''));

    let secaoAtiva = $state<Secao>('relatorios');
    let aberto = $state(false);
    let erro = $state('');

    /** Refresco automático enquanto o relatório estiver aberto e a aba visível. */
    const INTERVALO_ATUALIZACAO = 10000;
    let atualizandoAutomatico = false;

    let respostas = $state<Resposta[]>([]);
    let resumo = $state<ResumoEnquete[]>([]);
    let informes = $state<ResumoInforme[]>([]);
    let listas = $state<ResumoLista[]>([]);
    let publicacoes = $state<ResumoPublicacao[]>([]);
    let filtro = $state<Filtro>('todas');
    /** Tipo do registro dentro do modo ativo (enquete, informe, lista ou publicação). */
    let filtroTipo = $state('todos');
    /** Filtros próprios do relatório de informe: período, anexo, etapa e busca. */
    let filtroDataInicio = $state('');
    let filtroDataFim = $state('');
    let filtroAnexo = $state<'todos' | 'com' | 'sem'>('todos');
    let filtroEtapa = $state('todas');
    let buscaInforme = $state('');
    /** Filtros próprios do relatório de enquetes: janela, anônima, taxa e busca. */
    let filtroEnqueteInicio = $state('');
    let filtroEnqueteFim = $state('');
    let filtroAnonima = $state<'todas' | 'sim' | 'nao'>('todas');
    let filtroTaxaMin = $state(0);
    let buscaEnquete = $state('');
    /** Atalho que abriu o drawer: cada modalidade tem o seu relatório. */
    let modo = $state<Modo>('enquete');

    let enqueteAbertaId = $state<number | null>(null);
    let relatorio = $state<Relatorio | null>(null);
    let carregandoRelatorio = $state(false);
    let erroRelatorio = $state('');
    // Detalhe do informe: mesma coluna da direita, com os dados do informe_detalhar.
    let informeAbertoId = $state<number | null>(null);
    let relatorioInforme = $state<RelatorioInforme | null>(null);
    let carregandoInforme = $state(false);
    let erroInforme = $state('');
    // Lista de presença e publicação: detalhe pelo relatorio_registro.
    let registroAbertoId = $state<number | null>(null);
    let registro = $state<RegistroRelatorio | null>(null);
    let carregandoRegistro = $state(false);
    let erroRegistro = $state('');
    let auditoria = $state<RegistroAuditoria[]>([]);
    let carregandoAuditoria = $state(false);

    let textoParecer = $state('');
    let salvandoParecer = $state(false);
    let erroParecer = $state('');

    let detalheId = $state<number | null>(null);
    let painel = $state<HTMLElement>();
    let painelDetalhe = $state<HTMLElement>();
    let gatilho = $state<HTMLElement>();
    let detalheGatilho = $state<HTMLElement>();
    let toasts = $state<ReturnType<typeof ToastStack>>();
    /** Gravar o parecer pede confirmação antes da chamada à API (AGENTS.md §9). */
    let confirmandoParecer = $state(false);

    /** Situação e tipo aplicados à lista de cada modalidade. */
    function passaNosFiltros(item: { arquivada: boolean; tipo: string }): boolean {
        const situacao = filtro === 'todas' ? true : filtro === 'arquivadas' ? item.arquivada : !item.arquivada;
        return situacao && (filtroTipo === 'todos' || item.tipo === filtroTipo);
    }

    const DIA_SEGUNDOS = 86400;
    const MESES_CURTOS = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];

    /** Dias inteiros entre dois timestamps; 0 quando o intervalo não fecha. */
    function diasEntre(inicio: number, fim: number): number {
        if (!inicio || !fim || fim <= inicio) {
            return 0;
        }
        return Math.floor((fim - inicio) / DIA_SEGUNDOS);
    }

    /** Rótulo curto do tempo decorrido, no mesmo tom das listas do plugin. */
    function rotuloDias(dias: number): string {
        if (dias <= 0) {
            return 'Menos de 1 dia';
        }
        return dias === 1 ? '1 dia' : `${dias} dias`;
    }

    function media(valores: number[]): number | null {
        if (!valores.length) {
            return null;
        }
        return valores.reduce((soma, valor) => soma + valor, 0) / valores.length;
    }

    /** Início do dia (aaaa-mm-dd do input) no fuso do navegador. */
    function inicioDoDia(valor: string): number | null {
        const partes = valor.split('-').map(Number);
        if (partes.length !== 3 || partes.some((parte) => !Number.isFinite(parte))) {
            return null;
        }
        return Math.floor(new Date(partes[0], partes[1] - 1, partes[2], 0, 0, 0).getTime() / 1000);
    }

    /** Fim do dia do input, para o período incluir a data final. */
    function fimDoDia(valor: string): number | null {
        const inicio = inicioDoDia(valor);
        return inicio === null ? null : inicio + DIA_SEGUNDOS - 1;
    }

    /** Identificador da etapa atual, usado pelo filtro de etapa do informe. */
    function chaveEtapa(informe: ResumoInforme): string {
        return informe.etapaatual ? `etapa-${informe.etapaatual.ordem}-${informe.etapaatual.tipo}` : 'concluido';
    }

    /** Nome legível da etapa do fluxo. */
    function nomeEtapa(etapa: EtapaInforme | null): string {
        if (!etapa) {
            return 'Fluxo concluído';
        }
        return `Etapa ${etapa.ordem} · ${etapa.tipo === 'analise' ? 'Análise' : 'Arquivamento'}`;
    }

    /** Percentual de etapas concluídas no fluxo do informe. */
    function percentualConcluido(informe: ResumoInforme): number {
        if (!informe.etapastotal) {
            return 0;
        }
        return Math.min(100, Math.round((informe.etapasconcluidas / informe.etapastotal) * 100));
    }

    /** Filtros do relatório de informe: período, anexo, etapa atual e busca. */
    function passaFiltrosInforme(informe: ResumoInforme): boolean {
        if (!passaNosFiltros(informe)) {
            return false;
        }
        const inicio = inicioDoDia(filtroDataInicio);
        const fim = fimDoDia(filtroDataFim);
        if (inicio !== null && informe.timecreated < inicio) {
            return false;
        }
        if (fim !== null && informe.timecreated > fim) {
            return false;
        }
        if (filtroAnexo === 'com' && !informe.arquivo) {
            return false;
        }
        if (filtroAnexo === 'sem' && informe.arquivo) {
            return false;
        }
        if (filtroEtapa !== 'todas' && chaveEtapa(informe) !== filtroEtapa) {
            return false;
        }
        const termo = buscaInforme.trim().toLowerCase();
        if (termo) {
            const alvo = [informe.name, informe.code, informe.description, informe.tipo].join(' ').toLowerCase();
            if (!alvo.includes(termo)) {
                return false;
            }
        }
        return true;
    }

    /** Filtros do relatório de enquetes: janela, anônima, taxa mínima e busca. */
    function passaFiltrosEnquete(enquete: ResumoEnquete): boolean {
        if (!passaNosFiltros(enquete)) {
            return false;
        }
        // O período filtra pela janela da enquete (datainicio); enquete sem janela
        // não entra quando o filtro está preenchido.
        const inicio = inicioDoDia(filtroEnqueteInicio);
        const fim = fimDoDia(filtroEnqueteFim);
        if (inicio !== null && (!enquete.datainicio || enquete.datainicio < inicio)) {
            return false;
        }
        if (fim !== null && (!enquete.datainicio || enquete.datainicio > fim)) {
            return false;
        }
        if (filtroAnonima === 'sim' && !enquete.anonima) {
            return false;
        }
        if (filtroAnonima === 'nao' && enquete.anonima) {
            return false;
        }
        if (filtroTaxaMin > 0 && enquete.taxa < filtroTaxaMin) {
            return false;
        }
        const termo = buscaEnquete.trim().toLowerCase();
        if (termo) {
            const alvo = [enquete.name, enquete.code, enquete.modelo, enquete.tipo].join(' ').toLowerCase();
            if (!alvo.includes(termo)) {
                return false;
            }
        }
        return true;
    }

    let filtradasEnquetes = $derived(resumo.filter(passaFiltrosEnquete));
    let filtradasInformes = $derived(informes.filter(passaFiltrosInforme));
    let filtradasListas = $derived(listas.filter(passaNosFiltros));
    let filtradasPublicacoes = $derived(publicacoes.filter(passaNosFiltros));

    /** Tipos disponíveis no modo ativo, para o filtro de tipo. */
    let tiposDoModo = $derived.by(() => {
        const itens = modo === 'enquete' ? resumo
            : modo === 'informe' ? informes
                : modo === 'lista_presenca' ? listas
                    : publicacoes;
        return [...new Set(itens.map((item) => item.tipo).filter(Boolean))].sort();
    });
    /** Etapas presentes nos informes, para o filtro de etapa atual. */
    let etapasDosInformes = $derived.by(() => {
        const mapa = new Map<string, string>();
        for (const informe of informes) {
            const chave = chaveEtapa(informe);
            if (!mapa.has(chave)) {
                mapa.set(chave, nomeEtapa(informe.etapaatual));
            }
        }
        return [...mapa.entries()]
            .map(([valor, rotulo]) => ({ valor, rotulo }))
            .sort((a, b) => a.rotulo.localeCompare(b.rotulo, 'pt-BR'));
    });

    /** Paleta dos gráficos: só tokens do tema, sem hex solto no componente. */
    const PALETA_GRAFICO = [
        'var(--sys-brand)',
        'var(--sys-acento)',
        'color-mix(in oklab, var(--sys-brand) 62%, white)',
        'color-mix(in oklab, var(--sys-acento) 62%, var(--sys-brand))',
        'color-mix(in oklab, var(--sys-brand) 32%, white)',
        'color-mix(in oklab, var(--sys-acento) 32%, white)',
    ];

    interface FatiaGrafico {
        rotulo: string;
        total: number;
        cor: string;
    }

    /** Conic-gradient do donut montado a partir das fatias, sem biblioteca. */
    function gradiente(fatias: FatiaGrafico[]): string {
        const total = fatias.reduce((soma, fatia) => soma + fatia.total, 0);
        if (!total) {
            return 'color-mix(in oklab, var(--sys-dark) 12%, transparent)';
        }
        let acumulado = 0;
        const partes = fatias
            .filter((fatia) => fatia.total > 0)
            .map((fatia) => {
                const inicio = (acumulado / total) * 100;
                acumulado += fatia.total;
                const fim = (acumulado / total) * 100;
                return `${fatia.cor} ${inicio}% ${fim}%`;
            });
        return `conic-gradient(${partes.join(', ')})`;
    }

    /** Indicadores do relatório de informe, sempre sobre a lista filtrada. */
    let kpisInforme = $derived.by(() => {
        const lista = filtradasInformes;
        const arquivados = lista.filter((informe) => informe.arquivada);
        const tempos = lista
            .filter((informe) => informe.arquivada || informe.timeconcluido > 0)
            .map((informe) => diasEntre(informe.timecreated,
                informe.arquivada ? informe.arquivadaem : informe.timeconcluido));
        const mediatempo = media(tempos);
        return {
            total: lista.length,
            andamento: lista.length - arquivados.length,
            arquivados: arquivados.length,
            tempoMedio: mediatempo === null ? null : Math.round(mediatempo),
            progresso: lista.length
                ? Math.round(lista.reduce((soma, informe) => soma + percentualConcluido(informe), 0) / lista.length)
                : 0,
        };
    });

    let fatiasPorTipo = $derived.by((): FatiaGrafico[] => {
        const mapa = new Map<string, number>();
        for (const informe of filtradasInformes) {
            const rotulo = informe.tipo || 'Sem tipo';
            mapa.set(rotulo, (mapa.get(rotulo) ?? 0) + 1);
        }
        return [...mapa.entries()]
            .sort((a, b) => b[1] - a[1] || a[0].localeCompare(b[0], 'pt-BR'))
            .map(([rotulo, total], indice) => ({ rotulo, total, cor: PALETA_GRAFICO[indice % PALETA_GRAFICO.length] }));
    });

    let fatiasPorSituacao = $derived.by((): FatiaGrafico[] => {
        const arquivados = filtradasInformes.filter((informe) => informe.arquivada).length;
        return [
            { rotulo: 'Em andamento', total: filtradasInformes.length - arquivados, cor: PALETA_GRAFICO[0] },
            { rotulo: 'Arquivados', total: arquivados, cor: PALETA_GRAFICO[1] },
        ].filter((fatia) => fatia.total > 0);
    });

    /** Volume de informes recebidos nos seis últimos meses. */
    let volumeMensal = $derived.by(() => {
        const hoje = new Date();
        const meses: { rotulo: string; total: number }[] = [];
        for (let deslocamento = 5; deslocamento >= 0; deslocamento--) {
            const referencia = new Date(hoje.getFullYear(), hoje.getMonth() - deslocamento, 1);
            const inicio = Math.floor(referencia.getTime() / 1000);
            const seguinte = new Date(referencia.getFullYear(), referencia.getMonth() + 1, 1);
            const fim = Math.floor(seguinte.getTime() / 1000);
            meses.push({
                rotulo: MESES_CURTOS[referencia.getMonth()],
                total: filtradasInformes.filter((informe) => informe.timecreated >= inicio && informe.timecreated < fim).length,
            });
        }
        return meses;
    });
    let maiorVolume = $derived(Math.max(1, ...volumeMensal.map((mes) => mes.total)));

    /** Progresso médio do fluxo por tipo de informe. */
    let progressoPorTipo = $derived.by(() => {
        const mapa = new Map<string, { soma: number; total: number }>();
        for (const informe of filtradasInformes) {
            const chave = informe.tipo || 'Sem tipo';
            const atual = mapa.get(chave) ?? { soma: 0, total: 0 };
            mapa.set(chave, { soma: atual.soma + percentualConcluido(informe), total: atual.total + 1 });
        }
        return [...mapa.entries()]
            .map(([rotulo, dados]) => ({ rotulo, valor: Math.round(dados.soma / dados.total) }))
            .sort((a, b) => b.valor - a.valor || a.rotulo.localeCompare(b.rotulo, 'pt-BR'));
    });

    /** Indicadores do relatório de enquetes, sempre sobre a lista filtrada. */
    let kpisEnquete = $derived.by(() => {
        const lista = filtradasEnquetes;
        const arquivadas = lista.filter((enquete) => enquete.arquivada).length;
        const respondidos = lista.reduce((soma, enquete) => soma + enquete.respondidos, 0);
        const enviados = lista.reduce((soma, enquete) => soma + enquete.enviados, 0);
        return {
            total: lista.length,
            andamento: lista.length - arquivadas,
            arquivadas,
            // Taxa média: média simples das enquetes, como no KPI do informe.
            taxaMedia: lista.length
                ? Math.round(lista.reduce((soma, enquete) => soma + enquete.taxa, 0) / lista.length)
                : 0,
            // Taxa consolidada: todas as respostas sobre todos os encaminhamentos.
            taxaGeral: enviados ? Math.round((respondidos / enviados) * 100) : 0,
            respondidos,
            enviados,
        };
    });

    /** Taxa de resposta de cada enquete, da maior para a menor (até oito no gráfico). */
    let taxaPorEnquete = $derived.by(() => [...filtradasEnquetes]
        .sort((a, b) => b.taxa - a.taxa || a.name.localeCompare(b.name, 'pt-BR'))
        .slice(0, 8)
        .map((enquete) => ({ rotulo: enquete.name, valor: enquete.taxa })));

    let fatiasTipoEnquete = $derived.by((): FatiaGrafico[] => {
        const mapa = new Map<string, number>();
        for (const enquete of filtradasEnquetes) {
            const rotulo = enquete.tipo || 'Sem tipo';
            mapa.set(rotulo, (mapa.get(rotulo) ?? 0) + 1);
        }
        return [...mapa.entries()]
            .sort((a, b) => b[1] - a[1] || a[0].localeCompare(b[0], 'pt-BR'))
            .map(([rotulo, total], indice) => ({ rotulo, total, cor: PALETA_GRAFICO[indice % PALETA_GRAFICO.length] }));
    });

    let fatiasSituacaoEnquete = $derived.by((): FatiaGrafico[] => [
        { rotulo: 'Em andamento', total: kpisEnquete.andamento, cor: PALETA_GRAFICO[0] },
        { rotulo: 'Arquivadas', total: kpisEnquete.arquivadas, cor: PALETA_GRAFICO[1] },
    ].filter((fatia) => fatia.total > 0));

    /** Respostas recebidas nos seis últimos meses, nas enquetes do filtro. */
    let volumeRespostas = $derived.by(() => {
        const ids = new Set(filtradasEnquetes.map((enquete) => enquete.id));
        const hoje = new Date();
        const meses: { rotulo: string; total: number }[] = [];
        for (let deslocamento = 5; deslocamento >= 0; deslocamento--) {
            const referencia = new Date(hoje.getFullYear(), hoje.getMonth() - deslocamento, 1);
            const inicio = Math.floor(referencia.getTime() / 1000);
            const seguinte = new Date(referencia.getFullYear(), referencia.getMonth() + 1, 1);
            const fim = Math.floor(seguinte.getTime() / 1000);
            meses.push({
                rotulo: MESES_CURTOS[referencia.getMonth()],
                total: respostas.filter((resposta) => ids.has(resposta.enquete.id)
                    && resposta.timecreated >= inicio && resposta.timecreated < fim).length,
            });
        }
        return meses;
    });
    let maiorVolumeRespostas = $derived(Math.max(1, ...volumeRespostas.map((mes) => mes.total)));

    /** Filtros da enquete que mudam a mensagem de lista vazia. */
    let filtrosEnqueteAtivos = $derived(
        filtro !== 'todas' || filtroTipo !== 'todos' || filtroEnqueteInicio !== '' || filtroEnqueteFim !== ''
            || filtroAnonima !== 'todas' || filtroTaxaMin > 0 || buscaEnquete.trim() !== '',
    );

    let textoVazioEnquetes = $derived(
        filtrosEnqueteAtivos
            ? 'Nenhuma enquete com os filtros selecionados.'
            : filtro === 'arquivadas'
              ? 'Nenhuma enquete arquivada.'
              : filtro === 'ativas'
                ? 'Nenhuma enquete em andamento.'
                : 'Nenhuma enquete cadastrada.',
    );

    /** Faixa semafórica da taxa de resposta (verde ≥70%, amarelo 40–69%, vermelho <40%). */
    function classeTaxa(taxa: number): string {
        if (taxa >= 70) {
            return 'gs-taxa-alta';
        }
        return taxa >= 40 ? 'gs-taxa-media' : 'gs-taxa-baixa';
    }

    /** Faixas da distribuição de uma pergunta, para o donut do detalhe. */
    function fatiasDaPergunta(pergunta: PerguntaResultado): FatiaGrafico[] {
        return pergunta.distribuicao
            .filter((item) => item.total > 0)
            .map((item, indice) => ({
                rotulo: item.rotulo,
                total: item.total,
                cor: PALETA_GRAFICO[indice % PALETA_GRAFICO.length],
            }));
    }

    /** Métricas de tempo do fluxo do informe aberto no detalhe. */
    let metricasInforme = $derived.by(() => {
        const dados = relatorioInforme;
        if (!dados) {
            return null;
        }
        let anterior = dados.timecreated;
        const linhas = dados.etapas.map((etapa) => {
            const concluida = etapa.timeconcluida > 0;
            const fim = concluida ? etapa.timeconcluida : Math.floor(Date.now() / 1000);
            const dias = diasEntre(anterior, fim);
            anterior = fim;
            return { ordem: etapa.ordem, rotulo: nomeEtapa(etapa), usuario: etapa.usuario, dias, concluida };
        });
        const concluidas = linhas.filter((linha) => linha.concluida);
        const maisDemorada = concluidas.length
            ? concluidas.reduce((maior, linha) => (linha.dias > maior.dias ? linha : maior))
            : null;
        const mediatetapa = media(concluidas.map((linha) => linha.dias));
        const maiorDia = Math.max(1, ...linhas.map((linha) => linha.dias));
        const totaldias = diasEntre(dados.timecreated,
            dados.arquivadaem ? dados.arquivadaem : Math.floor(Date.now() / 1000));
        return {
            linhas,
            maiorDia,
            totaldias,
            maisDemorada,
            mediaEtapa: mediatetapa === null ? null : Math.round(mediatetapa),
            progresso: dados.etapas.length
                ? Math.round((concluidas.length / dados.etapas.length) * 100)
                : 0,
        };
    });

    /** Filtros do informe que mudam a mensagem de lista vazia. */
    let filtrosInformeAtivos = $derived(
        filtro !== 'todas' || filtroTipo !== 'todos' || filtroDataInicio !== '' || filtroDataFim !== ''
            || filtroAnexo !== 'todos' || filtroEtapa !== 'todas' || buscaInforme.trim() !== '',
    );

    let textoVazioInformes = $derived(
        filtrosInformeAtivos
            ? 'Nenhum informe com os filtros selecionados.'
            : filtro === 'arquivadas'
              ? 'Nenhum informe arquivado.'
              : filtro === 'ativas'
                ? 'Nenhum informe em andamento.'
                : 'Nenhum informe cadastrado.',
    );
    /** Cabeçalho do drawer: cada atalho abre a sua modalidade. */
    let tituloDoModo = $derived(modo === 'informe' ? 'Relatório de informe'
        : modo === 'lista_presenca' ? 'Relatório de lista de presença'
            : modo === 'publicacao' ? 'Relatório de publicação'
                : 'Relatório de enquetes');
    let descricaoDoModo = $derived(modo === 'informe'
        ? 'Informes existentes, fluxo e pareceres registrados.'
        : modo === 'lista_presenca'
            ? 'Listas de presença, eventos, estudantes e pareceres registrados.'
            : modo === 'publicacao'
                ? 'Publicações, texto renderizado, fluxo e pareceres registrados.'
                : 'Respostas consolidadas, gráficos e pareceres das enquetes.');
    let enqueteSelecionada = $derived(resumo.find((item) => item.id === enqueteAbertaId) ?? null);
    let detalhe = $derived(respostas.find((item) => item.id === detalheId) ?? null);
    let passosInforme = $derived(relatorioInforme
        ? passosDoFluxo({
            timecreated: relatorioInforme.timecreated,
            criadopor: relatorioInforme.criadopor,
            etapas: relatorioInforme.etapas,
            etapaatual: relatorioInforme.etapaatual,
        })
        : []);
    /** Mesmo mapa do fluxo para a lista de presença e a publicação. */
    let passosRegistro = $derived(registro
        ? passosDoFluxo({
            timecreated: registro.enquete.timecreated,
            criadopor: registro.enquete.criadopor,
            etapas: registro.etapas,
            etapaatual: registro.etapaatual,
        })
        : []);

    /** Rótulo legível do tipo de pergunta. */
    function rotuloTipo(tipo: string): string {
        return TIPOS[tipo] ?? tipo;
    }

    /** Largura da barra em relação à maior contagem do gráfico. */
    function largura(total: number, maximo: number): string {
        return `${maximo > 0 ? Math.round((total / maximo) * 100) : 0}%`;
    }

    /** Maior contagem da distribuição, para escalar as barras. */
    function maximo(pergunta: PerguntaResultado): number {
        return pergunta.distribuicao.reduce((maior, item) => Math.max(maior, item.total), 0);
    }

    /** Percentual de uma alternativa dentro das respostas da pergunta. */
    function percentual(total: number, respostasPergunta: number): string {
        return respostasPergunta ? `${Math.round((total / respostasPergunta) * 100)}%` : '0%';
    }

    /**
     * Carrega o resumo e a lista de respostas.
     *
     * @param silencioso atualização automática: não mostra erro nem recria arrays iguais
     */
    async function carregar(silencioso = false): Promise<void> {
        if (!silencioso) {
            erro = '';
        }
        try {
            const resposta = await operationApi<{
                respostas: Resposta[];
                enquetes: ResumoEnquete[];
                informes: ResumoInforme[];
                listas: ResumoLista[];
                publicacoes: ResumoPublicacao[];
            }>(
                config.apiUrl,
                config.sesskey,
                'relatorio_listar',
            );
            if (!resposta.ok) {
                if (!silencioso) {
                    erro = resposta.error;
                }
                return;
            }
            const novasRespostas = resposta.respostas ?? [];
            const novoResumo = resposta.enquetes ?? [];
            const novosInformes = resposta.informes ?? [];
            const novasListas = resposta.listas ?? [];
            const novasPublicacoes = resposta.publicacoes ?? [];
            // Só troca o estado quando algo mudou: evita re-render e perda de foco a cada ciclo.
            if (JSON.stringify(novasRespostas) !== JSON.stringify(respostas)) {
                respostas = novasRespostas;
            }
            if (JSON.stringify(novoResumo) !== JSON.stringify(resumo)) {
                resumo = novoResumo;
            }
            if (JSON.stringify(novosInformes) !== JSON.stringify(informes)) {
                informes = novosInformes;
            }
            if (JSON.stringify(novasListas) !== JSON.stringify(listas)) {
                listas = novasListas;
            }
            if (JSON.stringify(novasPublicacoes) !== JSON.stringify(publicacoes)) {
                publicacoes = novasPublicacoes;
            }
            if (enqueteAbertaId !== null && !novoResumo.some((item) => item.id === enqueteAbertaId)) {
                void fecharDetalhe();
                return;
            }
            if (informeAbertoId !== null && !novosInformes.some((item) => item.id === informeAbertoId)) {
                void fecharDetalhe();
                return;
            }
            if (registroAbertoId !== null && ![...novasListas, ...novasPublicacoes]
                .some((item) => item.id === registroAbertoId)) {
                void fecharDetalhe();
                return;
            }
            if (detalheId !== null && !novasRespostas.some((item) => item.id === detalheId)) {
                void fecharDetalhe();
            }
        } catch {
            if (!silencioso) {
                erro = 'Não foi possível carregar o relatório.';
            }
        }
    }

    /**
     * Atualiza sem interação: novas respostas e pareceres chegam pelo servidor.
     * Roda só com o relatório aberto, a aba visível e nenhuma gravação em curso.
     */
    async function atualizarAutomaticamente(): Promise<void> {
        const ativo = aberto || enqueteAbertaId !== null || informeAbertoId !== null
            || registroAbertoId !== null;
        if (!ativo || document.visibilityState !== 'visible') {
            return;
        }
        if (atualizandoAutomatico || salvandoParecer || confirmandoParecer) {
            return;
        }
        atualizandoAutomatico = true;
        try {
            await carregar(true);
            const enqueteid = enqueteAbertaId;
            if (enqueteid !== null) {
                await Promise.all([carregarResultado(enqueteid, true), carregarAuditoria(enqueteid, true)]);
            }
            const informeid = informeAbertoId;
            if (informeid !== null) {
                await Promise.all([
                    carregarInforme(informeid, true),
                    carregarAuditoria(informeid, true, 'informe'),
                ]);
            }
            const registroid = registroAbertoId;
            if (registroid !== null) {
                await Promise.all([
                    carregarRegistro(registroid, true),
                    carregarAuditoria(registroid, true,
                        modo === 'lista_presenca' ? 'lista_presenca' : 'publicacao'),
                ]);
            }
        } finally {
            atualizandoAutomatico = false;
        }
    }

    // Refresco reativo: enquanto o relatório ou um resultado estiver aberto, o
    // servidor é consultado periodicamente e ao voltar para a aba. O timer morre
    // com o componente/fechamento, para não consultar a API em segundo plano.
    $effect(() => {
        const ativo = aberto || enqueteAbertaId !== null || informeAbertoId !== null;
        if (!ativo) {
            return;
        }
        const temporizador = window.setInterval(() => void atualizarAutomaticamente(), INTERVALO_ATUALIZACAO);
        const aoVoltar = (): void => {
            if (document.visibilityState === 'visible') {
                void atualizarAutomaticamente();
            }
        };
        document.addEventListener('visibilitychange', aoVoltar);
        window.addEventListener('focus', aoVoltar);
        return () => {
            window.clearInterval(temporizador);
            document.removeEventListener('visibilitychange', aoVoltar);
            window.removeEventListener('focus', aoVoltar);
        };
    });

    /** Abre o drawer esquerdo no relatório escolhido e move o foco para o painel. */
    async function abrir(evento: MouseEvent, modoEscolhido: Modo): Promise<void> {
        gatilho = evento.currentTarget as HTMLElement;
        // Sempre reabre na primeira seção, como no drawer do Arquivo.
        modo = modoEscolhido;
        filtroTipo = 'todos';
        secaoAtiva = 'relatorios';
        aberto = true;
        void carregar();
        await tick();
        painel?.focus();
    }

    /** Fecha só o drawer esquerdo; o detalhe da direita é independente (§12). */
    async function fechar(): Promise<void> {
        aberto = false;
        secaoAtiva = 'relatorios';
        await tick();
        gatilho?.focus();
    }

    /**
     * Fecha só o detalhe (resposta ou resultados) e devolve o foco ao gatilho.
     * Se a lista já fechou, o botão de origem não existe mais: volta ao atalho.
     */
    async function fecharDetalhe(): Promise<void> {
        const alvo = detalheGatilho;
        detalheId = null;
        enqueteAbertaId = null;
        informeAbertoId = null;
        registroAbertoId = null;
        limparResultados();
        await tick();
        if (alvo?.isConnected) {
            alvo.focus();
        } else {
            gatilho?.focus();
        }
        detalheGatilho = undefined;
    }

    /**
     * Esc em camadas (§12/§17): o <dialog> de confirmação tem o próprio Esc;
     * depois fecha o detalhe e, por último, o drawer esquerdo. Com o drawer
     * aberto, o Tab fica preso nos controles do painel e do detalhe.
     */
    function aoTeclar(evento: KeyboardEvent): void {
        if (document.querySelector('dialog[open]')) {
            return;
        }
        if (aberto && evento.key === 'Tab') {
            aprisionarFoco(evento, [painel, document.querySelector<HTMLElement>('.sys-drawer-direita')], painel);
            return;
        }
        if (evento.key !== 'Escape') {
            return;
        }
        if (detalheId !== null || enqueteAbertaId !== null || informeAbertoId !== null
            || registroAbertoId !== null) {
            evento.preventDefault();
            void fecharDetalhe();
            return;
        }
        if (aberto) {
            evento.preventDefault();
            void fechar();
        }
    }

    /**
     * Carrega o resultado consolidado de uma enquete.
     *
     * @param enqueteid
     * @param silencioso atualização automática: sem estado de carregamento nem erro
     */
    async function carregarResultado(enqueteid: number, silencioso = false): Promise<void> {
        if (!silencioso) {
            carregandoRelatorio = true;
            erroRelatorio = '';
        }
        try {
            const resposta = await operationApi<{ relatorio: Relatorio }>(
                config.apiUrl,
                config.sesskey,
                'relatorio_detalhar',
                { enqueteid },
            );
            if (!resposta.ok) {
                if (!silencioso) {
                    erroRelatorio = resposta.error;
                }
                return;
            }
            if (enqueteAbertaId === enqueteid && JSON.stringify(resposta.relatorio) !== JSON.stringify(relatorio)) {
                relatorio = resposta.relatorio;
            }
        } catch {
            if (!silencioso) {
                erroRelatorio = 'Não foi possível carregar os resultados.';
            }
        } finally {
            if (!silencioso) {
                carregandoRelatorio = false;
            }
        }
    }

    /**
     * Carrega a trilha de auditoria do registro selecionado (enquete ou informe).
     *
     * @param itemid id da enquete ou do informe
     * @param silencioso atualização automática: sem estado de carregamento
     * @param entidade entidade gravada na auditoria
     */
    async function carregarAuditoria(itemid: number, silencioso = false, entidade = 'enquete'): Promise<void> {
        if (!silencioso) {
            carregandoAuditoria = true;
            auditoria = [];
        }
        try {
            const resposta = await operationApi<{ registros: RegistroAuditoria[] }>(
                config.apiUrl,
                config.sesskey,
                'auditoria_listar',
                { entidade, itemid },
            );
            // O detalhe aberto define a trilha ativa: informe, lista/publicação ou enquete.
            const ativo = entidade === 'informe' ? informeAbertoId === itemid
                : (entidade === 'lista_presenca' || entidade === 'publicacao')
                    ? registroAbertoId === itemid
                    : enqueteAbertaId === itemid;
            if (resposta.ok && ativo) {
                const novos = resposta.registros ?? [];
                if (JSON.stringify(novos) !== JSON.stringify(auditoria)) {
                    auditoria = novos;
                }
            }
        } finally {
            if (!silencioso) {
                carregandoAuditoria = false;
            }
        }
    }

    /** Limpa o conteúdo do detalhe de resultados. */
    function limparResultados(): void {
        relatorio = null;
        erroRelatorio = '';
        relatorioInforme = null;
        erroInforme = '';
        registro = null;
        erroRegistro = '';
        erroParecer = '';
        textoParecer = '';
        auditoria = [];
        confirmandoParecer = false;
    }

    /**
     * Abre os resultados da enquete no drawer da direita, por cima da lista —
     * o mesmo caminho do detalhe do Arquivo (AGENTS.md §12).
     */
    async function abrirResultados(enqueteid: number, evento: MouseEvent): Promise<void> {
        detalheGatilho = evento.currentTarget as HTMLElement;
        detalheId = null;
        enqueteAbertaId = enqueteid;
        limparResultados();
        await Promise.all([carregarResultado(enqueteid), carregarAuditoria(enqueteid)]);
        await tick();
        painelDetalhe?.focus();
    }

    /**
     * Carrega o resultado consolidado de um informe (somente leitura).
     *
     * @param informeid
     * @param silencioso atualização automática: sem estado de carregamento nem erro
     */
    async function carregarInforme(informeid: number, silencioso = false): Promise<void> {
        if (!silencioso) {
            carregandoInforme = true;
            erroInforme = '';
        }
        try {
            const resposta = await operationApi<{ informe: RelatorioInforme }>(
                config.apiUrl,
                config.sesskey,
                'informe_detalhar',
                { id: informeid },
            );
            if (!resposta.ok) {
                if (!silencioso) {
                    erroInforme = resposta.error;
                }
                return;
            }
            if (informeAbertoId === informeid && JSON.stringify(resposta.informe) !== JSON.stringify(relatorioInforme)) {
                relatorioInforme = resposta.informe;
            }
        } catch {
            if (!silencioso) {
                erroInforme = 'Não foi possível carregar o informe.';
            }
        } finally {
            if (!silencioso) {
                carregandoInforme = false;
            }
        }
    }

    /**
     * Carrega o detalhe de uma lista de presença ou de uma publicação.
     *
     * @param enqueteid
     * @param silencioso atualização automática: sem estado de carregamento nem erro
     */
    async function carregarRegistro(enqueteid: number, silencioso = false): Promise<void> {
        if (!silencioso) {
            carregandoRegistro = true;
            erroRegistro = '';
        }
        try {
            const resposta = await operationApi<{ registro: RegistroRelatorio }>(
                config.apiUrl,
                config.sesskey,
                'relatorio_registro',
                { enqueteid },
            );
            if (!resposta.ok) {
                if (!silencioso) {
                    erroRegistro = resposta.error;
                }
                return;
            }
            if (registroAbertoId === enqueteid && JSON.stringify(resposta.registro) !== JSON.stringify(registro)) {
                registro = resposta.registro;
            }
        } catch {
            if (!silencioso) {
                erroRegistro = 'Não foi possível carregar o registro.';
            }
        } finally {
            if (!silencioso) {
                carregandoRegistro = false;
            }
        }
    }

    /** Abre o detalhe da lista de presença ou da publicação no drawer da direita. */
    async function abrirRegistro(enqueteid: number, evento: MouseEvent): Promise<void> {
        detalheGatilho = evento.currentTarget as HTMLElement;
        detalheId = null;
        enqueteAbertaId = null;
        informeAbertoId = null;
        registroAbertoId = enqueteid;
        limparResultados();
        await Promise.all([
            carregarRegistro(enqueteid),
            carregarAuditoria(enqueteid, false,
                modo === 'lista_presenca' ? 'lista_presenca' : 'publicacao'),
        ]);
        await tick();
        painelDetalhe?.focus();
    }

    /** Abre o relatório do informe no drawer da direita, por cima da lista. */
    async function abrirInforme(informeid: number, evento: MouseEvent): Promise<void> {
        detalheGatilho = evento.currentTarget as HTMLElement;
        detalheId = null;
        enqueteAbertaId = null;
        informeAbertoId = informeid;
        limparResultados();
        await Promise.all([carregarInforme(informeid), carregarAuditoria(informeid, false, 'informe')]);
        await tick();
        painelDetalhe?.focus();
    }

    /** Exporta o resultado do informe aberto em CSV. */
    function exportarInformeCsv(): void {
        if (!relatorioInforme) {
            return;
        }
        const linhas: string[][] = [
            ['Informe', relatorioInforme.name],
            ['Código', relatorioInforme.code],
            ['Tipo', relatorioInforme.tipo],
            ['Descrição', relatorioInforme.description],
            ['Recebido em', data(relatorioInforme.timecreated)],
            ['Criado por', relatorioInforme.criadopor || SEM_DATA],
            ['Situação', relatorioInforme.arquivado ? 'Arquivado' : 'Em andamento'],
        ];
        if (relatorioInforme.arquivo) {
            linhas.push(['Anexo', relatorioInforme.arquivo.nome]);
        }
        linhas.push([]);

        if (relatorioInforme.pareceres.length) {
            linhas.push(['Pareceres']);
            for (const parecer of relatorioInforme.pareceres) {
                linhas.push([parecer.usuario, data(parecer.timemodified), parecer.parecer]);
            }
            linhas.push([]);
        }

        linhas.push(['Etapa', 'Tipo', 'Responsável', 'Situação']);
        for (const etapa of relatorioInforme.etapas) {
            linhas.push([
                String(etapa.ordem),
                etapa.tipo === 'analise' ? 'Análise' : 'Arquivamento',
                etapa.usuario,
                etapa.situacao === 'concluida' ? `Concluída em ${data(etapa.timeconcluida)}` : 'Pendente',
            ]);
        }

        baixarCsv(`relatorio-${relatorioInforme.code.toLowerCase()}.csv`, linhas);
    }

    /** Exporta o registro aberto (lista de presença ou publicação) em CSV. */
    function exportarRegistroCsv(): void {
        if (!registro) {
            return;
        }
        const linhas: string[][] = [
            ['Registro', registro.enquete.name],
            ['Código', registro.enquete.code],
            ['Tipo', registro.tipo],
            ['Criada em', data(registro.enquete.timecreated)],
            ['Criada por', registro.enquete.criadopor || SEM_DATA],
            ['Situação', registro.enquete.arquivada ? 'Arquivada' : 'Em andamento'],
        ];
        if (registro.enquete.description) {
            linhas.push(['Descrição', registro.enquete.description]);
        }
        if (registro.texto) {
            linhas.push(['Texto', registro.texto]);
        }
        for (const campo of registro.campos) {
            linhas.push([campo.rotulo, campo.valor]);
        }
        linhas.push([]);

        if (registro.lista) {
            linhas.push(['Eventos']);
            for (const evento of registro.lista.eventos) {
                linhas.push([evento.nome, dataCurta(evento.data), evento.starttime, evento.endtime]);
            }
            linhas.push([]);
            linhas.push(['Estudante', 'E-mail', 'Presença', 'Motivo']);
            for (const aluno of registro.lista.alunos) {
                linhas.push([aluno.nome, aluno.email, aluno.presenca === 'P' ? 'Presente' : 'Ausente', aluno.motivo]);
            }
            linhas.push([]);
        }

        if (registro.pareceres.length) {
            linhas.push(['Pareceres']);
            for (const parecer of registro.pareceres) {
                linhas.push([parecer.usuario, data(parecer.timemodified), parecer.parecer]);
            }
            linhas.push([]);
        }

        linhas.push(['Etapa', 'Tipo', 'Responsável', 'Situação']);
        for (const etapa of registro.etapas) {
            linhas.push([
                String(etapa.ordem),
                etapa.tipo === 'analise' ? 'Análise' : 'Arquivamento',
                etapa.usuario,
                etapa.situacao === 'concluida' ? `Concluída em ${data(etapa.timeconcluida)}` : 'Pendente',
            ]);
        }

        baixarCsv(`relatorio-${registro.enquete.code.toLowerCase()}.csv`, linhas);
    }

    /** Abre o detalhe de uma resposta no mesmo drawer da direita. */
    async function abrirDetalhe(id: number, evento: MouseEvent): Promise<void> {
        detalheGatilho = evento.currentTarget as HTMLElement;
        enqueteAbertaId = null;
        limparResultados();
        detalheId = id;
        await tick();
        painelDetalhe?.focus();
    }

    /** Pede confirmação antes de gravar o parecer (AGENTS.md §8/§9). */
    function pedirParecer(evento: SubmitEvent): void {
        evento.preventDefault();
        if (enqueteAbertaId === null || !textoParecer.trim()) {
            return;
        }
        confirmandoParecer = true;
    }

    /** Salva o parecer do analista sobre a enquete aberta. */
    async function salvarParecer(): Promise<void> {
        confirmandoParecer = false;
        if (enqueteAbertaId === null || !textoParecer.trim()) {
            return;
        }
        // Guarda o id: carregar() pode fechar os resultados se a enquete sair da lista.
        const enqueteid = enqueteAbertaId;
        salvandoParecer = true;
        erroParecer = '';
        try {
            const resposta = await operationApi(config.apiUrl, config.sesskey, 'parecer_salvar', {
                enqueteid,
                parecer: textoParecer.trim(),
            });
            if (!resposta.ok) {
                erroParecer = resposta.error;
                return;
            }
            textoParecer = '';
            await carregar();
            await carregarResultado(enqueteid);
            await carregarAuditoria(enqueteid);
            toasts?.mostrar('success', 'Parecer registrado.');
        } catch {
            erroParecer = 'Não foi possível salvar o parecer.';
        } finally {
            salvandoParecer = false;
        }
    }

    /** Exporta o resultado da enquete aberta em CSV. */
    function exportarCsv(): void {
        if (!relatorio) {
            return;
        }
        const linhas: string[][] = [
            ['Enquete', relatorio.enquete.name],
            ['Código', relatorio.enquete.code],
            ['Tipo', relatorio.enquete.tipo],
            ['Modelo', relatorio.enquete.modelo],
            ['Anônima', relatorio.enquete.anonima ? 'Sim' : 'Não'],
            ['Período', `${dataCurta(relatorio.enquete.datainicio)} a ${dataCurta(relatorio.enquete.datafim)}`],
            ['Encaminhados', String(relatorio.estatisticas.enviados)],
            ['Respondidos', String(relatorio.estatisticas.respondidos)],
            ['Pendentes', String(relatorio.estatisticas.pendentes)],
            ['Taxa de resposta', `${relatorio.estatisticas.taxa}%`],
            [],
        ];

        if (relatorio.pareceres.length) {
            linhas.push(['Pareceres']);
            for (const parecer of relatorio.pareceres) {
                linhas.push([parecer.usuario, data(parecer.timemodified), parecer.parecer]);
            }
            linhas.push([]);
        }

        linhas.push(['Pergunta', 'Tipo', 'Resposta', 'Respondente ou total']);
        for (const pergunta of relatorio.perguntas) {
            const titulo = `${pergunta.ordem}. ${pergunta.enunciado}`;
            if (pergunta.tipo === 'curta' || pergunta.tipo === 'longa') {
                if (!pergunta.textos.length) {
                    linhas.push([titulo, rotuloTipo(pergunta.tipo), 'Sem respostas', '0']);
                }
                for (const texto of pergunta.textos) {
                    linhas.push([titulo, rotuloTipo(pergunta.tipo), texto.resposta, texto.respondente]);
                }
                continue;
            }
            for (const item of pergunta.distribuicao) {
                linhas.push([titulo, rotuloTipo(pergunta.tipo), item.rotulo, String(item.total)]);
            }
            if (pergunta.media !== null) {
                linhas.push([titulo, rotuloTipo(pergunta.tipo), 'Média', String(pergunta.media)]);
            }
        }

        baixarCsv(`relatorio-${relatorio.enquete.code.toLowerCase()}.csv`, linhas);
    }

    /** Abre a caixa de impressão do navegador (Imprimir/PDF). */
    function imprimir(): void {
        window.print();
    }
</script>

<svelte:window onkeydown={aoTeclar} />

<section class="gs-app">
    <div class="sys-card-atalho gs-atalhos">
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo" aria-haspopup="dialog"
            onclick={(evento) => abrir(evento, 'enquete')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <rect width="8" height="4" x="8" y="2" rx="1" ry="1" />
                <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />
                <path d="M12 11h4" /><path d="M12 16h4" />
                <path d="M8 11h.01" /><path d="M8 16h.01" />
            </svg>
            <span>Relatório de enquetes</span>
        </button>
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo" aria-haspopup="dialog"
            onclick={(evento) => abrir(evento, 'informe')}>
            <IconeInforme />
            <span>Relatório de informe</span>
        </button>
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo" aria-haspopup="dialog"
            onclick={(evento) => abrir(evento, 'publicacao')}>
            <IconePublicacao />
            <span>Relatório de publicação</span>
        </button>
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo" aria-haspopup="dialog"
            onclick={(evento) => abrir(evento, 'lista_presenca')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <rect width="8" height="4" x="8" y="2" rx="1" ry="1" />
                <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />
                <path d="m9 14 2 2 4-4" />
            </svg>
            <span>Relatório de lista de presença</span>
        </button>
    </div>
</section>

{#if aberto}
    <div class="sys-drawer-fundo" onclick={fechar} aria-hidden="true"></div>
    <div class="sys-drawer" role="dialog" aria-modal="true" aria-labelledby="gs-relatorio-titulo" tabindex="-1"
        bind:this={painel}>
        <div class="sys-drawer-cabecalho">
            <div class="sys-faixa-escura">
                <h2 id="gs-relatorio-titulo">{tituloDoModo}</h2>
                <p class="sys-muted">{descricaoDoModo}</p>
            </div>
            <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={fechar}>Fechar</button>
        </div>

        <div class="sys-drawer-corpo gs-drawer-corpo">
            <!-- A sidebar existe nos quatro modos: sem ela a grade do corpo cairia
                 na coluna de 56px (§12). Só o relatório de enquete tem "Respostas". -->
            <nav class="gs-menu" aria-label="Seções do relatório">
                <button type="button" class="sys-btn sys-btn-quadrado gs-menu-item"
                    class:gs-menu-ativo={secaoAtiva === 'relatorios'} aria-label="Relatório"
                    data-dica="Relatório" aria-current={secaoAtiva === 'relatorios' ? 'page' : undefined}
                    onclick={() => (secaoAtiva = 'relatorios')}>
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <path d="M3 3v16a2 2 0 0 0 2 2h16" />
                        <path d="M18 17V9" />
                        <path d="M13 17V5" />
                        <path d="M8 17v-3" />
                    </svg>
                </button>
                {#if modo === 'enquete'}
                    <button type="button" class="sys-btn sys-btn-quadrado gs-menu-item"
                        class:gs-menu-ativo={secaoAtiva === 'respostas'} aria-label="Respostas"
                        data-dica="Respostas" aria-current={secaoAtiva === 'respostas' ? 'page' : undefined}
                        onclick={() => (secaoAtiva = 'respostas')}>
                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                            <path d="M3 5h.01" /><path d="M3 12h.01" /><path d="M3 19h.01" />
                            <path d="M8 5h13" /><path d="M8 12h13" /><path d="M8 19h13" />
                        </svg>
                    </button>
                {/if}
            </nav>

            <div class="gs-conteudo gs-relatorio">
                {#if secaoAtiva === 'relatorios'}
                    <div class="gs-barra" class:gs-barra-ampla={modo === 'informe' || modo === 'enquete'}>
                        <label class="gs-filtro">
                            <span>Tipo</span>
                            <select class="sys-select sys-select-sm" bind:value={filtroTipo}>
                                <option value="todos">Todos os tipos</option>
                                {#each tiposDoModo as tipo (tipo)}
                                    <option value={tipo}>{tipo}</option>
                                {/each}
                            </select>
                        </label>
                        <label class="gs-filtro">
                            <span>Situação</span>
                            <select class="sys-select sys-select-sm" bind:value={filtro}>
                                <option value="todas">Todas</option>
                                <option value="ativas">Ativas</option>
                                <option value="arquivadas">Arquivadas</option>
                            </select>
                        </label>
                        {#if modo === 'enquete'}
                            <label class="gs-filtro">
                                <span>Período</span>
                                <span class="gs-barra-datas">
                                    <input type="date" class="sys-input sys-input-sm" aria-label="Iniciadas a partir de"
                                        bind:value={filtroEnqueteInicio} />
                                    <input type="date" class="sys-input sys-input-sm" aria-label="Iniciadas até"
                                        bind:value={filtroEnqueteFim} />
                                </span>
                            </label>
                            <label class="gs-filtro">
                                <span>Anônima</span>
                                <select class="sys-select sys-select-sm" bind:value={filtroAnonima}>
                                    <option value="todas">Todas</option>
                                    <option value="sim">Sim</option>
                                    <option value="nao">Não</option>
                                </select>
                            </label>
                            <label class="gs-filtro">
                                <span>Taxa mínima</span>
                                <select class="sys-select sys-select-sm" bind:value={filtroTaxaMin}>
                                    <option value={0}>Qualquer</option>
                                    <option value={25}>≥ 25%</option>
                                    <option value={50}>≥ 50%</option>
                                    <option value={75}>≥ 75%</option>
                                </select>
                            </label>
                            <label class="gs-filtro gs-filtro-busca">
                                <span>Buscar</span>
                                <input type="search" class="sys-input sys-input-sm"
                                    placeholder="Nome, código ou modelo" bind:value={buscaEnquete} />
                            </label>
                        {/if}
                        {#if modo === 'informe'}
                            <label class="gs-filtro">
                                <span>Período</span>
                                <span class="gs-barra-datas">
                                    <input type="date" class="sys-input sys-input-sm" aria-label="Recebidos a partir de"
                                        bind:value={filtroDataInicio} />
                                    <input type="date" class="sys-input sys-input-sm" aria-label="Recebidos até"
                                        bind:value={filtroDataFim} />
                                </span>
                            </label>
                            <label class="gs-filtro">
                                <span>Anexo</span>
                                <select class="sys-select sys-select-sm" bind:value={filtroAnexo}>
                                    <option value="todos">Todos</option>
                                    <option value="com">Com anexo</option>
                                    <option value="sem">Sem anexo</option>
                                </select>
                            </label>
                            <label class="gs-filtro">
                                <span>Etapa atual</span>
                                <select class="sys-select sys-select-sm" bind:value={filtroEtapa}>
                                    <option value="todas">Todas as etapas</option>
                                    {#each etapasDosInformes as etapa (etapa.valor)}
                                        <option value={etapa.valor}>{etapa.rotulo}</option>
                                    {/each}
                                </select>
                            </label>
                            <label class="gs-filtro gs-filtro-busca">
                                <span>Buscar</span>
                                <input type="search" class="sys-input sys-input-sm"
                                    placeholder="Nome, código ou descrição" bind:value={buscaInforme} />
                            </label>
                        {/if}
                    </div>

                    {#if erro}
                        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
                    {/if}

                    {#if modo === 'enquete'}
                        <section class="gs-kpis" aria-label="Indicadores das enquetes">
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Total de enquetes</p>
                                    <p class="gs-kpi-valor">{kpisEnquete.total}</p>
                                    <p class="sys-muted gs-kpi-nota">{kpisEnquete.andamento} em andamento</p>
                                </div>
                            </article>
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Em andamento</p>
                                    <p class="gs-kpi-valor">{kpisEnquete.andamento}</p>
                                    <p class="sys-muted gs-kpi-nota">Fora do arquivamento</p>
                                </div>
                            </article>
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Arquivadas</p>
                                    <p class="gs-kpi-valor">{kpisEnquete.arquivadas}</p>
                                    <p class="sys-muted gs-kpi-nota">Fluxo encerrado</p>
                                </div>
                            </article>
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Taxa média de resposta</p>
                                    <p class="gs-kpi-valor {classeTaxa(kpisEnquete.taxaMedia)}">
                                        {kpisEnquete.taxaMedia}%
                                    </p>
                                    <p class="sys-muted gs-kpi-nota">Consolidada: {kpisEnquete.taxaGeral}%</p>
                                </div>
                            </article>
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Respostas totais</p>
                                    <p class="gs-kpi-valor">{kpisEnquete.respondidos}</p>
                                    <p class="sys-muted gs-kpi-nota">de {kpisEnquete.enviados} encaminhamentos</p>
                                </div>
                            </article>
                        </section>

                        <div class="gs-graficos">
                            <section class="sys-card gs-grafico" aria-label="Taxa de resposta por enquete">
                                <div class="sys-card-body">
                                    <h3 class="gs-grafico-titulo">Taxa de resposta por enquete</h3>
                                    {#if taxaPorEnquete.length}
                                        <ul class="gs-barras">
                                            {#each taxaPorEnquete as enquete (enquete.rotulo)}
                                                <li>
                                                    <span class="gs-barra-rotulo">{enquete.rotulo}</span>
                                                    <span class="gs-barra-trilho" aria-hidden="true">
                                                        <span class="gs-barra-preenchida {classeTaxa(enquete.valor)}"
                                                            style:width={`${Math.min(100, enquete.valor)}%`}></span>
                                                    </span>
                                                    <span class="gs-barra-total {classeTaxa(enquete.valor)}">
                                                        {enquete.valor}%
                                                    </span>
                                                </li>
                                            {/each}
                                        </ul>
                                        <p class="sys-muted gs-grafico-nota">
                                            Até oito enquetes, da maior para a menor taxa.
                                        </p>
                                    {:else}
                                        <p class="sys-muted">Nenhuma enquete no filtro atual.</p>
                                    {/if}
                                </div>
                            </section>

                            <section class="sys-card gs-grafico" aria-label="Enquetes por tipo">
                                <div class="sys-card-body">
                                    <h3 class="gs-grafico-titulo">Enquetes por tipo</h3>
                                    {#if fatiasTipoEnquete.length}
                                        <div class="gs-donut-area">
                                            <div class="gs-donut" style:background={gradiente(fatiasTipoEnquete)}>
                                                <span class="gs-donut-centro">
                                                    <strong>{kpisEnquete.total}</strong>
                                                    <span class="sys-muted">enquetes</span>
                                                </span>
                                            </div>
                                            <ul class="gs-legenda">
                                                {#each fatiasTipoEnquete as fatia (fatia.rotulo)}
                                                    <li>
                                                        <span class="gs-legenda-cor" style:background={fatia.cor}
                                                            aria-hidden="true"></span>
                                                        <span class="gs-legenda-rotulo">{fatia.rotulo}</span>
                                                        <span class="gs-legenda-total">{fatia.total}</span>
                                                    </li>
                                                {/each}
                                            </ul>
                                        </div>
                                    {:else}
                                        <p class="sys-muted">Nenhuma enquete no filtro atual.</p>
                                    {/if}
                                </div>
                            </section>

                            <section class="sys-card gs-grafico" aria-label="Volume de respostas nos últimos seis meses">
                                <div class="sys-card-body">
                                    <h3 class="gs-grafico-titulo">Volume de respostas</h3>
                                    <ul class="gs-colunas">
                                        {#each volumeRespostas as mes (mes.rotulo)}
                                            <li>
                                                <span class="gs-coluna-trilho">
                                                    <span class="gs-coluna"
                                                        style:height={`${Math.round((mes.total / maiorVolumeRespostas) * 100)}%`}></span>
                                                </span>
                                                <span class="gs-coluna-total">{mes.total}</span>
                                                <span class="gs-coluna-rotulo">{mes.rotulo}</span>
                                            </li>
                                        {/each}
                                    </ul>
                                    <p class="sys-muted gs-grafico-nota">Últimos seis meses.</p>
                                </div>
                            </section>

                            <section class="sys-card gs-grafico" aria-label="Distribuição das enquetes por situação">
                                <div class="sys-card-body">
                                    <h3 class="gs-grafico-titulo">Andamento × arquivadas</h3>
                                    {#if fatiasSituacaoEnquete.length}
                                        <div class="gs-donut-area">
                                            <div class="gs-donut" style:background={gradiente(fatiasSituacaoEnquete)}>
                                                <span class="gs-donut-centro">
                                                    <strong>{kpisEnquete.total}</strong>
                                                    <span class="sys-muted">enquetes</span>
                                                </span>
                                            </div>
                                            <ul class="gs-legenda">
                                                {#each fatiasSituacaoEnquete as fatia (fatia.rotulo)}
                                                    <li>
                                                        <span class="gs-legenda-cor" style:background={fatia.cor}
                                                            aria-hidden="true"></span>
                                                        <span class="gs-legenda-rotulo">{fatia.rotulo}</span>
                                                        <span class="gs-legenda-total">{fatia.total}</span>
                                                    </li>
                                                {/each}
                                            </ul>
                                        </div>
                                    {:else}
                                        <p class="sys-muted">Nenhuma enquete no filtro atual.</p>
                                    {/if}
                                </div>
                            </section>
                        </div>
                    {/if}

                    {#if modo === 'informe'}
                        <section class="gs-kpis" aria-label="Indicadores dos informes">
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Total de informes</p>
                                    <p class="gs-kpi-valor">{kpisInforme.total}</p>
                                    <p class="sys-muted gs-kpi-nota">{kpisInforme.progresso}% do fluxo concluído</p>
                                </div>
                            </article>
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Em andamento</p>
                                    <p class="gs-kpi-valor">{kpisInforme.andamento}</p>
                                    <p class="sys-muted gs-kpi-nota">Aguardando análise ou arquivamento</p>
                                </div>
                            </article>
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Arquivados</p>
                                    <p class="gs-kpi-valor">{kpisInforme.arquivados}</p>
                                    <p class="sys-muted gs-kpi-nota">Fluxo encerrado</p>
                                </div>
                            </article>
                            <article class="sys-card">
                                <div class="sys-card-body">
                                    <p class="gs-kpi-rotulo">Tempo médio no fluxo</p>
                                    <p class="gs-kpi-valor">
                                        {kpisInforme.tempoMedio === null ? SEM_DATA : `${kpisInforme.tempoMedio} d`}
                                    </p>
                                    <p class="sys-muted gs-kpi-nota">Da criação à última conclusão</p>
                                </div>
                            </article>
                        </section>

                        <div class="gs-graficos">
                            <section class="sys-card gs-grafico" aria-label="Informes por tipo">
                                <div class="sys-card-body">
                                    <h3 class="gs-grafico-titulo">Por tipo</h3>
                                    {#if fatiasPorTipo.length}
                                        <div class="gs-donut-area">
                                            <div class="gs-donut" style:background={gradiente(fatiasPorTipo)}>
                                                <span class="gs-donut-centro">
                                                    <strong>{kpisInforme.total}</strong>
                                                    <span class="sys-muted">informes</span>
                                                </span>
                                            </div>
                                            <ul class="gs-legenda">
                                                {#each fatiasPorTipo as fatia (fatia.rotulo)}
                                                    <li>
                                                        <span class="gs-legenda-cor" style:background={fatia.cor}
                                                            aria-hidden="true"></span>
                                                        <span class="gs-legenda-rotulo">{fatia.rotulo}</span>
                                                        <span class="gs-legenda-total">{fatia.total}</span>
                                                    </li>
                                                {/each}
                                            </ul>
                                        </div>
                                    {:else}
                                        <p class="sys-muted">Nenhum informe para exibir.</p>
                                    {/if}
                                </div>
                            </section>

                            <section class="sys-card gs-grafico" aria-label="Informes por situação">
                                <div class="sys-card-body">
                                    <h3 class="gs-grafico-titulo">Situação</h3>
                                    {#if fatiasPorSituacao.length}
                                        <div class="gs-donut-area">
                                            <div class="gs-donut" style:background={gradiente(fatiasPorSituacao)}>
                                                <span class="gs-donut-centro">
                                                    <strong>{kpisInforme.andamento}</strong>
                                                    <span class="sys-muted">em andamento</span>
                                                </span>
                                            </div>
                                            <ul class="gs-legenda">
                                                {#each fatiasPorSituacao as fatia (fatia.rotulo)}
                                                    <li>
                                                        <span class="gs-legenda-cor" style:background={fatia.cor}
                                                            aria-hidden="true"></span>
                                                        <span class="gs-legenda-rotulo">{fatia.rotulo}</span>
                                                        <span class="gs-legenda-total">{fatia.total}</span>
                                                    </li>
                                                {/each}
                                            </ul>
                                        </div>
                                    {:else}
                                        <p class="sys-muted">Nenhum informe para exibir.</p>
                                    {/if}
                                </div>
                            </section>

                            <section class="sys-card gs-grafico" aria-label="Volume mensal de informes">
                                <div class="sys-card-body">
                                    <h3 class="gs-grafico-titulo">Volume mensal</h3>
                                    <ul class="gs-colunas">
                                        {#each volumeMensal as mes (mes.rotulo)}
                                            <li>
                                                <span class="gs-coluna-trilho">
                                                    <span class="gs-coluna"
                                                        style:height={`${Math.round((mes.total / maiorVolume) * 100)}%`}>
                                                    </span>
                                                </span>
                                                <span class="gs-coluna-total">{mes.total}</span>
                                                <span class="gs-coluna-rotulo">{mes.rotulo}</span>
                                            </li>
                                        {/each}
                                    </ul>
                                    <p class="sys-muted gs-grafico-nota">Últimos seis meses.</p>
                                </div>
                            </section>

                            <section class="sys-card gs-grafico" aria-label="Progresso médio do fluxo por tipo">
                                <div class="sys-card-body">
                                    <h3 class="gs-grafico-titulo">Progresso médio do fluxo</h3>
                                    {#if progressoPorTipo.length}
                                        <ul class="gs-barras">
                                            {#each progressoPorTipo as tipo (tipo.rotulo)}
                                                <li>
                                                    <span class="gs-barra-rotulo">{tipo.rotulo}</span>
                                                    <span class="gs-barra-trilho" aria-hidden="true">
                                                        <span class="gs-barra-preenchida"
                                                            style:width={`${tipo.valor}%`}></span>
                                                    </span>
                                                    <span class="gs-barra-total">{tipo.valor}%</span>
                                                </li>
                                            {/each}
                                        </ul>
                                    {:else}
                                        <p class="sys-muted">Nenhum informe para exibir.</p>
                                    {/if}
                                    <p class="sys-muted gs-grafico-nota">Etapas concluídas em média, por tipo.</p>
                                </div>
                            </section>
                        </div>
                    {/if}

                    {#if modo === 'enquete'}
                        {#if !filtradasEnquetes.length}
                            <p class="sys-vazio">{textoVazioEnquetes}</p>
                        {:else}
                            <div class="gs-relatorio-tabela">
                                <table class="sys-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Enquete</th>
                                            <th scope="col">Período</th>
                                            <th scope="col">Progresso</th>
                                            <th scope="col" class="gs-numero">Enviados</th>
                                            <th scope="col" class="gs-numero">Respondidos</th>
                                            <th scope="col" class="gs-numero">Pendentes</th>
                                            <th scope="col" class="gs-numero">Taxa</th>
                                            <th scope="col">Situação</th>
                                            <th scope="col"><span class="gs-oculto">Ações</span></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {#each filtradasEnquetes as enquete (enquete.id)}
                                            <tr class:gs-linha-ativa={enqueteAbertaId === enquete.id}>
                                                <td>
                                                    <strong>{enquete.name}</strong>
                                                    <div class="gs-relatorio-meta">
                                                        <span>{enquete.code}</span>
                                                        <span>{enquete.tipo}</span>
                                                        <span>{enquete.modelo}</span>
                                                        {#if enquete.anonima}<span>Anônima</span>{/if}
                                                    </div>
                                                </td>
                                                <td>
                                                    {#if enquete.datainicio || enquete.datafim}
                                                        {dataCurta(enquete.datainicio)} a {dataCurta(enquete.datafim)}
                                                    {:else}
                                                        <span class="sys-muted">Sem janela</span>
                                                    {/if}
                                                    <div class="gs-relatorio-meta">
                                                        <span>Criada em {dataCurta(enquete.timecreated)}</span>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div class="gs-progresso">
                                                        <div class="gs-progresso-topo">
                                                            <span>{enquete.respondidos} de {enquete.enviados}</span>
                                                            <span class={classeTaxa(enquete.taxa)}>{enquete.taxa}%</span>
                                                        </div>
                                                        <span class="gs-barra-trilho" aria-hidden="true">
                                                            <span class="gs-barra-preenchida {classeTaxa(enquete.taxa)}"
                                                                style:width={`${Math.min(100, enquete.taxa)}%`}></span>
                                                        </span>
                                                    </div>
                                                </td>
                                                <td class="gs-numero">{enquete.enviados}</td>
                                                <td class="gs-numero">{enquete.respondidos}</td>
                                                <td class="gs-numero">{enquete.pendentes}</td>
                                                <td class="gs-numero">
                                                    <span class={classeTaxa(enquete.taxa)}>{enquete.taxa}%</span>
                                                </td>
                                                <td>
                                                    <span class={enquete.arquivada
                                                        ? 'sys-badge sys-badge-success'
                                                        : 'sys-badge sys-badge-info'}>
                                                        {enquete.arquivada ? 'Arquivada' : 'Em andamento'}
                                                    </span>
                                                </td>
                                                <td>
                                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                                        aria-haspopup="dialog"
                                                        onclick={(evento) => abrirResultados(enquete.id, evento)}>
                                                        Detalhes<span class="gs-oculto"> {enquete.name}</span>
                                                    </button>
                                                </td>
                                            </tr>
                                        {/each}
                                    </tbody>
                                </table>
                            </div>
                        {/if}
                    {:else if modo === 'informe'}
                        {#if !filtradasInformes.length}
                            <p class="sys-vazio">{textoVazioInformes}</p>
                        {:else}
                            <div class="gs-relatorio-tabela">
                                <table class="sys-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Informe</th>
                                            <th scope="col">Recebido em</th>
                                            <th scope="col">Progresso do fluxo</th>
                                            <th scope="col">Tempo na etapa</th>
                                            <th scope="col">Situação</th>
                                            <th scope="col" class="gs-numero">Pareceres</th>
                                            <th scope="col" class="gs-numero">Anexo</th>
                                            <th scope="col"><span class="gs-oculto">Ações</span></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {#each filtradasInformes as informe (informe.id)}
                                            <tr class:gs-linha-ativa={informeAbertoId === informe.id}>
                                                <td>
                                                    <strong>{informe.name}</strong>
                                                    <div class="gs-relatorio-meta">
                                                        <span>{informe.code}</span>
                                                        <span>{informe.tipo}</span>
                                                    </div>
                                                    {#if informe.description}
                                                        <p class="gs-relatorio-meta">{informe.description}</p>
                                                    {/if}
                                                </td>
                                                <td>{data(informe.timecreated)}</td>
                                                <td>
                                                    <div class="gs-progresso">
                                                        <div class="gs-progresso-topo">
                                                            <span>{nomeEtapa(informe.etapaatual)}</span>
                                                            <span>{percentualConcluido(informe)}%</span>
                                                        </div>
                                                        <span class="gs-barra-trilho" aria-hidden="true">
                                                            <span class="gs-barra-preenchida"
                                                                style:width={`${percentualConcluido(informe)}%`}></span>
                                                        </span>
                                                        <span class="gs-relatorio-meta">
                                                            {informe.etapasconcluidas} de {informe.etapastotal} etapas concluídas
                                                            {#if informe.etapaatual}
                                                                · com {informe.etapaatual.usuario || `Usuário #${informe.etapaatual.userid}`}
                                                            {/if}
                                                        </span>
                                                    </div>
                                                </td>
                                                <td>
                                                    {#if informe.arquivada || informe.etapaatual === null}
                                                        <span class="sys-muted">{SEM_DATA}</span>
                                                    {:else}
                                                        {rotuloDias(diasEntre(informe.etapaemt, Math.floor(Date.now() / 1000)))}
                                                    {/if}
                                                </td>
                                                <td>
                                                    <span class={informe.arquivada
                                                        ? 'sys-badge sys-badge-success'
                                                        : 'sys-badge sys-badge-info'}>
                                                        {informe.arquivada ? 'Arquivado' : 'Em andamento'}
                                                    </span>
                                                </td>
                                                <td class="gs-numero">{(informe.pareceres ?? []).length}</td>
                                                <td class="gs-numero">
                                                    {#if informe.arquivo}
                                                        <span class="gs-anexo-selo" title={informe.arquivo.nome}>
                                                            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                                                <path d="m21.44 11.05-9.19 9.19a6 6 0 0 1-8.49-8.49l8.57-8.57A4 4 0 1 1 18 8.84l-8.59 8.57a2 2 0 0 1-2.83-2.83l8.49-8.48" />
                                                            </svg>
                                                            <span class="gs-oculto">Com anexo</span>
                                                        </span>
                                                    {:else}
                                                        <span class="sys-muted">{SEM_DATA}</span>
                                                    {/if}
                                                </td>
                                                <td>
                                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                                        aria-haspopup="dialog"
                                                        onclick={(evento) => abrirInforme(informe.id, evento)}>
                                                        Detalhes<span class="gs-oculto"> {informe.name}</span>
                                                    </button>
                                                </td>
                                            </tr>
                                        {/each}
                                    </tbody>
                                </table>
                            </div>
                        {/if}
                    {:else if modo === 'lista_presenca'}
                        {#if !filtradasListas.length}
                            <p class="sys-vazio">Nenhuma lista de presença com os filtros selecionados.</p>
                        {:else}
                            <div class="gs-relatorio-tabela">
                                <table class="sys-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Lista de presença</th>
                                            <th scope="col">Criada em</th>
                                            <th scope="col" class="gs-numero">Eventos</th>
                                            <th scope="col" class="gs-numero">Estudantes</th>
                                            <th scope="col">Etapa atual</th>
                                            <th scope="col">Situação</th>
                                            <th scope="col"><span class="gs-oculto">Ações</span></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {#each filtradasListas as lista (lista.id)}
                                            <tr class:gs-linha-ativa={registroAbertoId === lista.id}>
                                                <td>
                                                    <strong>{lista.name}</strong>
                                                    <div class="gs-relatorio-meta">
                                                        <span>{lista.code}</span>
                                                        <span>{lista.tipo}</span>
                                                    </div>
                                                    {#if lista.description}
                                                        <p class="gs-relatorio-meta">{lista.description}</p>
                                                    {/if}
                                                </td>
                                                <td>{data(lista.timecreated)}</td>
                                                <td class="gs-numero">{lista.eventos}</td>
                                                <td class="gs-numero">{lista.estudantes}</td>
                                                <td>
                                                    {#if lista.etapaatual}
                                                        <span class="sys-badge sys-badge-info">
                                                            Etapa {lista.etapaatual.ordem}
                                                        </span>
                                                        <div class="gs-relatorio-meta">
                                                            {lista.etapaatual.tipo === 'analise' ? 'Análise' : 'Arquivamento'}
                                                            com {lista.etapaatual.usuario || `Usuário #${lista.etapaatual.userid}`}
                                                        </div>
                                                    {:else}
                                                        <span class="sys-badge sys-badge-success">Fluxo concluído</span>
                                                    {/if}
                                                </td>
                                                <td>
                                                    <span class={lista.arquivada
                                                        ? 'sys-badge sys-badge-success'
                                                        : 'sys-badge sys-badge-info'}>
                                                        {lista.arquivada ? 'Arquivada' : 'Em andamento'}
                                                    </span>
                                                </td>
                                                <td>
                                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                                        aria-haspopup="dialog"
                                                        onclick={(evento) => abrirRegistro(lista.id, evento)}>
                                                        Detalhes<span class="gs-oculto"> {lista.name}</span>
                                                    </button>
                                                </td>
                                            </tr>
                                        {/each}
                                    </tbody>
                                </table>
                            </div>
                        {/if}
                    {:else}
                        {#if !filtradasPublicacoes.length}
                            <p class="sys-vazio">Nenhuma publicação com os filtros selecionados.</p>
                        {:else}
                            <div class="gs-relatorio-tabela">
                                <table class="sys-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Publicação</th>
                                            <th scope="col">Criada em</th>
                                            <th scope="col">Etapa atual</th>
                                            <th scope="col">Situação</th>
                                            <th scope="col" class="gs-numero">Pareceres</th>
                                            <th scope="col"><span class="gs-oculto">Ações</span></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {#each filtradasPublicacoes as publicacao (publicacao.id)}
                                            <tr class:gs-linha-ativa={registroAbertoId === publicacao.id}>
                                                <td>
                                                    <strong>{publicacao.tipo || publicacao.name}</strong>
                                                    <div class="gs-relatorio-meta">
                                                        <span>{publicacao.code}</span>
                                                        <span>{publicacao.name}</span>
                                                    </div>
                                                    {#if publicacao.texto}
                                                        <p class="gs-relatorio-meta gs-texto-corte">{publicacao.texto}</p>
                                                    {/if}
                                                </td>
                                                <td>{data(publicacao.timecreated)}</td>
                                                <td>
                                                    {#if publicacao.etapaatual}
                                                        <span class="sys-badge sys-badge-info">
                                                            Etapa {publicacao.etapaatual.ordem}
                                                        </span>
                                                        <div class="gs-relatorio-meta">
                                                            {publicacao.etapaatual.tipo === 'analise' ? 'Análise' : 'Arquivamento'}
                                                            com {publicacao.etapaatual.usuario || `Usuário #${publicacao.etapaatual.userid}`}
                                                        </div>
                                                    {:else}
                                                        <span class="sys-badge sys-badge-success">Fluxo concluído</span>
                                                    {/if}
                                                </td>
                                                <td>
                                                    <span class={publicacao.arquivada
                                                        ? 'sys-badge sys-badge-success'
                                                        : 'sys-badge sys-badge-info'}>
                                                        {publicacao.arquivada ? 'Arquivada' : 'Em andamento'}
                                                    </span>
                                                </td>
                                                <td class="gs-numero">{(publicacao.pareceres ?? []).length}</td>
                                                <td>
                                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                                        aria-haspopup="dialog"
                                                        onclick={(evento) => abrirRegistro(publicacao.id, evento)}>
                                                        Detalhes<span class="gs-oculto"> {publicacao.name}</span>
                                                    </button>
                                                </td>
                                            </tr>
                                        {/each}
                                    </tbody>
                                </table>
                            </div>
                        {/if}
                    {/if}
                {:else}
                    {#if erro}
                        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
                    {/if}

                    {#if !respostas.length}
                        <p class="sys-vazio">{textoVazio}</p>
                    {:else}
                        <div class="gs-relatorio-tabela">
                            <table class="sys-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Enquete</th>
                                        <th scope="col">Respondente</th>
                                        <th scope="col">Data</th>
                                        <th scope="col" class="gs-numero">Perguntas</th>
                                        <th scope="col"><span class="gs-oculto">Ações</span></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {#each respostas as resposta (resposta.id)}
                                        <tr>
                                            <td>
                                                <strong>{resposta.enquete.name}</strong>
                                                <div class="gs-relatorio-meta">
                                                    <span>{resposta.enquete.code}</span>
                                                    <span>{resposta.tipo}</span>
                                                    <span>{resposta.modelo}</span>
                                                </div>
                                            </td>
                                            <td>
                                                {#if resposta.anonima}
                                                    <span class="sys-muted">Anônima</span>
                                                {:else}
                                                    {resposta.usuario}
                                                {/if}
                                            </td>
                                            <td>{data(resposta.timecreated)}</td>
                                            <td class="gs-numero">{resposta.itens.length}</td>
                                            <td>
                                                <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                                    onclick={(evento) => abrirDetalhe(resposta.id, evento)}>
                                                    Detalhes
                                                </button>
                                            </td>
                                        </tr>
                                    {/each}
                                </tbody>
                            </table>
                        </div>
                    {/if}
                {/if}
            </div>
        </div>
    </div>
{/if}

{#if detalhe || enqueteAbertaId !== null || informeAbertoId !== null || registroAbertoId !== null}
        <div class="sys-drawer-direita" role="dialog"
            aria-labelledby={detalhe ? 'gs-relatorio-resposta-titulo' : 'gs-relatorio-detalhe-titulo'}
            tabindex="-1" bind:this={painelDetalhe}>
            <div class="sys-drawer-cabecalho">
                <div class="sys-faixa-escura">
                    {#if detalhe}
                        <h2 id="gs-relatorio-resposta-titulo">{detalhe.enquete.name}</h2>
                        <p class="sys-muted">
                            {detalhe.anonima ? 'Anônima' : detalhe.usuario} · {data(detalhe.timecreated)}
                        </p>
                    {:else if registroAbertoId !== null}
                        <h2 id="gs-relatorio-detalhe-titulo">{registro?.enquete.name ?? 'Registro'}</h2>
                        <p class="sys-muted">
                            {#if registro}
                                {registro.enquete.code} · {registro.enquete.modalidade === 'lista_presenca'
                                    ? 'Lista de presença'
                                    : 'Publicação'}
                                {#if registro.enquete.arquivada}· Arquivada{/if}
                            {:else}
                                Detalhes do registro.
                            {/if}
                        </p>
                    {:else if informeAbertoId !== null}
                        <h2 id="gs-relatorio-detalhe-titulo">{relatorioInforme?.name ?? 'Relatório do informe'}</h2>
                        <p class="sys-muted">
                            {#if relatorioInforme}
                                {relatorioInforme.code} · {relatorioInforme.tipo}
                                {#if relatorioInforme.arquivado}· Arquivado{/if}
                            {:else}
                                Detalhes do informe.
                            {/if}
                        </p>
                    {:else}
                        <h2 id="gs-relatorio-detalhe-titulo">{relatorio?.enquete.name ?? enqueteSelecionada?.name ?? 'Resultados'}</h2>
                        <p class="sys-muted">
                            {#if relatorio}
                                {relatorio.enquete.code} · {relatorio.enquete.tipo} · {relatorio.enquete.modelo}
                                {#if relatorio.enquete.anonima}· Anônima{/if}
                                {#if relatorio.enquete.arquivada}· Arquivada{/if}
                            {:else}
                                Resultados consolidados da enquete.
                            {/if}
                        </p>
                    {/if}
                </div>
                <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={fecharDetalhe}>
                    Fechar
                </button>
            </div>

            <div class="sys-drawer-corpo gs-relatorio">
                {#if detalhe}
                    <ol class="gs-detalhe-itens">
                        {#each detalhe.itens as item (item.ordem)}
                            <li>
                                <p class="gs-detalhe-pergunta">{item.ordem}. {item.enunciado}</p>
                                <p class="gs-detalhe-resposta">{item.resposta || SEM_DATA}</p>
                            </li>
                        {/each}
                    </ol>
                {:else if registroAbertoId !== null}
                    <section class="gs-resultados gs-relatorio-impressao" aria-live="polite">
                        {#if carregandoRegistro}
                            <p class="sys-muted" role="status" aria-busy="true">Carregando registro…</p>
                        {:else if erroRegistro}
                            <div class="sys-alert sys-alert-error" role="alert">{erroRegistro}</div>
                        {:else if registro}
                            <div class="gs-acoes gs-acoes-impressao">
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={exportarRegistroCsv}>
                                    Exportar CSV
                                </button>
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={imprimir}>
                                    Imprimir/PDF
                                </button>
                            </div>

                            <dl class="gs-informe-dados">
                                <div>
                                    <dt>Código</dt>
                                    <dd>{registro.enquete.code}</dd>
                                </div>
                                <div>
                                    <dt>Tipo</dt>
                                    <dd>{registro.tipo || SEM_DATA}</dd>
                                </div>
                                <div>
                                    <dt>Criada em</dt>
                                    <dd>{data(registro.enquete.timecreated)}</dd>
                                </div>
                                <div>
                                    <dt>Criada por</dt>
                                    <dd>{registro.enquete.criadopor || SEM_DATA}</dd>
                                </div>
                                <div>
                                    <dt>Situação</dt>
                                    <dd>{registro.enquete.arquivada ? 'Arquivada' : 'Em andamento'}</dd>
                                </div>
                            </dl>

                            {#if registro.enquete.description}
                                <section class="gs-bloco">
                                    <h4>Descrição</h4>
                                    <p class="gs-informe-descricao">{registro.enquete.description}</p>
                                </section>
                            {/if}

                            {#if registro.enquete.modalidade === 'publicacao'}
                                <section class="gs-bloco">
                                    <h4>Texto da publicação</h4>
                                    <p class="gs-publicacao-texto">{registro.texto || SEM_DATA}</p>
                                    {#if registro.campos.length}
                                        <dl class="gs-informe-dados">
                                            {#each registro.campos as campo (campo.indice)}
                                                <div>
                                                    <dt>{campo.rotulo}</dt>
                                                    <dd>{campo.valor || SEM_DATA}</dd>
                                                </div>
                                            {/each}
                                        </dl>
                                    {/if}
                                </section>
                            {:else if registro.lista}
                                <section class="gs-bloco">
                                    <h4>Dados da lista</h4>
                                    <dl class="gs-informe-dados">
                                        <div>
                                            <dt>Projeto pedagógico</dt>
                                            <dd>{registro.lista.lista?.projetonome || SEM_DATA}</dd>
                                        </div>
                                        <div>
                                            <dt>Curso</dt>
                                            <dd>{registro.lista.lista?.cursonome || SEM_DATA}</dd>
                                        </div>
                                        <div>
                                            <dt>Tempo limite</dt>
                                            <dd>{registro.lista.lista?.tempo_limite ?? 0} minuto(s)</dd>
                                        </div>
                                        <div>
                                            <dt>Observações</dt>
                                            <dd>{registro.lista.lista?.observacoes || SEM_DATA}</dd>
                                        </div>
                                    </dl>
                                </section>

                                <section class="gs-bloco">
                                    <h4>Eventos</h4>
                                    {#if registro.lista.eventos.length}
                                        <ul class="gs-lista-eventos">
                                            {#each registro.lista.eventos as evento (evento.id)}
                                                <li>
                                                    <strong>{evento.nome}</strong>
                                                    <span class="gs-relatorio-meta">
                                                        {dataCurta(evento.data)} · {evento.starttime}–{evento.endtime}
                                                    </span>
                                                </li>
                                            {/each}
                                        </ul>
                                    {:else}
                                        <p class="sys-muted">Nenhum evento registrado.</p>
                                    {/if}
                                </section>

                                <section class="gs-bloco">
                                    <h4>Estudantes</h4>
                                    {#if registro.lista.alunos.length}
                                        <div class="gs-relatorio-tabela">
                                            <table class="sys-table">
                                                <thead>
                                                    <tr>
                                                        <th scope="col">Estudante</th>
                                                        <th scope="col">E-mail</th>
                                                        <th scope="col">Presença</th>
                                                        <th scope="col">Motivo</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {#each registro.lista.alunos as aluno (aluno.userid)}
                                                        <tr>
                                                            <td>{aluno.nome}</td>
                                                            <td>{aluno.email || SEM_DATA}</td>
                                                            <td>
                                                                <span class={aluno.presenca === 'P'
                                                                    ? 'sys-badge sys-badge-success'
                                                                    : 'sys-badge sys-badge-warning'}>
                                                                    {aluno.presenca === 'P' ? 'Presente' : 'Ausente'}
                                                                </span>
                                                            </td>
                                                            <td>{aluno.motivo || SEM_DATA}</td>
                                                        </tr>
                                                    {/each}
                                                </tbody>
                                            </table>
                                        </div>
                                    {:else}
                                        <p class="sys-muted">Nenhum estudante registrado.</p>
                                    {/if}
                                </section>
                            {/if}

                            <MapaFluxo id="gs-relatorio-registro-mapa" passos={passosRegistro}
                                rotuloAria="Etapas do fluxo do registro"
                                descricao="Da criação às etapas de análise e arquivamento, com o responsável de cada uma."
                                vazio="O registro ainda não foi encaminhado." />

                            <section class="gs-bloco">
                                <h4>Pareceres</h4>
                                {#if registro.pareceres.length}
                                    {#each registro.pareceres as parecer, indice (indice)}
                                        <article class="gs-parecer">
                                            <p class="gs-parecer-texto">{parecer.parecer}</p>
                                            <p class="gs-relatorio-meta">
                                                <span>{parecer.usuario}</span>
                                                <span>{data(parecer.timemodified)}</span>
                                            </p>
                                        </article>
                                    {/each}
                                {:else}
                                    <p class="sys-muted">Nenhum parecer registrado.</p>
                                {/if}
                            </section>

                            <section class="gs-bloco">
                                <h4>Trilha de auditoria</h4>
                                {#if carregandoAuditoria}
                                    <p class="sys-muted">Carregando histórico…</p>
                                {:else if !auditoria.length}
                                    <p class="sys-muted">Nenhum registro de auditoria para este item.</p>
                                {:else}
                                    <ul class="gs-auditoria-lista">
                                        {#each auditoria as item (item.id)}
                                            <li>
                                                <span class="gs-auditoria-descricao">{item.description}</span>
                                                <span class="gs-relatorio-meta">
                                                    <span>{item.usuario}</span>
                                                    <span>{data(item.timecreated)}</span>
                                                </span>
                                                <code title={item.hash}>{item.hash.slice(0, 12)}…</code>
                                            </li>
                                        {/each}
                                    </ul>
                                    <p class="sys-muted">
                                        Cada registro é encadeado ao anterior por SHA-256.
                                    </p>
                                {/if}
                            </section>
                        {/if}
                    </section>
                {:else if informeAbertoId !== null}
                    <section class="gs-resultados gs-relatorio-impressao" aria-live="polite">
                        {#if carregandoInforme}
                            <p class="sys-muted" role="status" aria-busy="true">Carregando informe…</p>
                        {:else if erroInforme}
                            <div class="sys-alert sys-alert-error" role="alert">{erroInforme}</div>
                        {:else if relatorioInforme}
                            <div class="gs-acoes gs-acoes-impressao">
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={exportarInformeCsv}>
                                    Exportar CSV
                                </button>
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={imprimir}>
                                    Imprimir/PDF
                                </button>
                            </div>

                            <dl class="gs-informe-dados">
                                <div>
                                    <dt>Código</dt>
                                    <dd>{relatorioInforme.code}</dd>
                                </div>
                                <div>
                                    <dt>Tipo</dt>
                                    <dd>{relatorioInforme.tipo || SEM_DATA}</dd>
                                </div>
                                <div>
                                    <dt>Recebido em</dt>
                                    <dd>{data(relatorioInforme.timecreated)}</dd>
                                </div>
                                <div>
                                    <dt>Situação</dt>
                                    <dd>{relatorioInforme.arquivado ? 'Arquivado' : 'Em andamento'}</dd>
                                </div>
                            </dl>

                            <section class="gs-bloco">
                                <h4>Descrição</h4>
                                <p class="gs-informe-descricao">{relatorioInforme.description || SEM_DATA}</p>
                                {#if relatorioInforme.arquivo}
                                    <p>
                                        <a class="sys-btn sys-btn-outline sys-btn-sm" href={relatorioInforme.arquivo.url}>
                                            Abrir anexo ({relatorioInforme.arquivo.nome})
                                        </a>
                                    </p>
                                {:else}
                                    <p class="sys-muted">Informe sem anexo.</p>
                                {/if}
                            </section>

                            <MapaFluxo id="gs-relatorio-informe-mapa" passos={passosInforme}
                                rotuloAria="Etapas do fluxo do informe"
                                descricao="Da criação às etapas de análise e arquivamento, com o responsável de cada uma."
                                vazio="O informe ainda não foi encaminhado." />

                            {#if metricasInforme}
                                <section class="gs-bloco">
                                    <h4>Métricas do fluxo</h4>
                                    <dl class="gs-estatisticas">
                                        <div>
                                            <dt>{relatorioInforme.arquivado
                                                ? 'Tempo até o arquivamento'
                                                : 'Tempo em andamento'}</dt>
                                            <dd>{rotuloDias(metricasInforme.totaldias)}</dd>
                                        </div>
                                        <div>
                                            <dt>Tempo médio por etapa</dt>
                                            <dd>{metricasInforme.mediaEtapa === null
                                                ? SEM_DATA
                                                : rotuloDias(metricasInforme.mediaEtapa)}</dd>
                                        </div>
                                        <div>
                                            <dt>Etapa mais demorada</dt>
                                            <dd class="gs-metrica-texto">
                                                {#if metricasInforme.maisDemorada}
                                                    {metricasInforme.maisDemorada.rotulo}
                                                    · {rotuloDias(metricasInforme.maisDemorada.dias)}
                                                {:else}
                                                    {SEM_DATA}
                                                {/if}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt>Progresso</dt>
                                            <dd>{metricasInforme.progresso}%</dd>
                                        </div>
                                    </dl>
                                    <ul class="gs-barras">
                                        {#each metricasInforme.linhas as linha (linha.ordem)}
                                            <li>
                                                <span class="gs-barra-rotulo">{linha.rotulo}</span>
                                                <span class="gs-barra-trilho" aria-hidden="true">
                                                    <span class="gs-barra-preenchida"
                                                        style:width={`${Math.round((linha.dias / metricasInforme.maiorDia) * 100)}%`}>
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
                            {/if}

                            <section class="gs-bloco">
                                <h4>Pareceres</h4>
                                {#if relatorioInforme.pareceres.length}
                                    {#each relatorioInforme.pareceres as parecer, indice (indice)}
                                        <article class="gs-parecer">
                                            <p class="gs-parecer-texto">{parecer.parecer}</p>
                                            <p class="gs-relatorio-meta">
                                                <span>{parecer.usuario}</span>
                                                <span>{data(parecer.timemodified)}</span>
                                            </p>
                                        </article>
                                    {/each}
                                {:else}
                                    <p class="sys-muted">Nenhum parecer registrado.</p>
                                {/if}
                            </section>

                            <section class="gs-bloco">
                                <h4>Trilha de auditoria</h4>
                                {#if carregandoAuditoria}
                                    <p class="sys-muted">Carregando histórico…</p>
                                {:else if !auditoria.length}
                                    <p class="sys-muted">Nenhum registro de auditoria para este informe.</p>
                                {:else}
                                    <ul class="gs-auditoria-lista">
                                        {#each auditoria as registro (registro.id)}
                                            <li>
                                                <span class="gs-auditoria-descricao">{registro.description}</span>
                                                <span class="gs-relatorio-meta">
                                                    <span>{registro.usuario}</span>
                                                    <span>{data(registro.timecreated)}</span>
                                                </span>
                                                <code title={registro.hash}>{registro.hash.slice(0, 12)}…</code>
                                            </li>
                                        {/each}
                                    </ul>
                                    <p class="sys-muted">
                                        Cada registro é encadeado ao anterior por SHA-256.
                                    </p>
                                {/if}
                            </section>
                        {/if}
                    </section>
                {:else}
                    <section class="gs-resultados gs-relatorio-impressao" aria-live="polite">
                        {#if carregandoRelatorio}
                            <p class="sys-muted" role="status" aria-busy="true">Carregando resultados…</p>
                        {:else if erroRelatorio}
                            <div class="sys-alert sys-alert-error" role="alert">{erroRelatorio}</div>
                        {:else if relatorio}
                            <div class="gs-acoes gs-acoes-impressao">
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={exportarCsv}>
                                    Exportar CSV
                                </button>
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={imprimir}>
                                    Imprimir/PDF
                                </button>
                            </div>

                            <p class="sys-muted gs-detalhe-enquete">
                                Criada em {data(relatorio.enquete.timecreated)}
                                {#if relatorio.enquete.datainicio || relatorio.enquete.datafim}
                                    · Janela {dataCurta(relatorio.enquete.datainicio)} a
                                    {dataCurta(relatorio.enquete.datafim)}
                                {/if}
                                {#if relatorio.enquete.arquivadaem}
                                    · Arquivada em {data(relatorio.enquete.arquivadaem)}
                                {/if}
                            </p>

                            <section class="gs-kpis gs-kpis-enquete" aria-label="Indicadores da enquete">
                                <article class="sys-card">
                                    <div class="sys-card-body">
                                        <p class="gs-kpi-rotulo">Encaminhados</p>
                                        <p class="gs-kpi-valor">{relatorio.estatisticas.enviados}</p>
                                        <p class="sys-muted gs-kpi-nota">Destinatários dos grupos</p>
                                    </div>
                                </article>
                                <article class="sys-card">
                                    <div class="sys-card-body">
                                        <p class="gs-kpi-rotulo">Respondidos</p>
                                        <p class="gs-kpi-valor">{relatorio.estatisticas.respondidos}</p>
                                        <p class="sys-muted gs-kpi-nota">Respostas registradas</p>
                                    </div>
                                </article>
                                <article class="sys-card">
                                    <div class="sys-card-body">
                                        <p class="gs-kpi-rotulo">Pendentes</p>
                                        <p class="gs-kpi-valor">{relatorio.estatisticas.pendentes}</p>
                                        <p class="sys-muted gs-kpi-nota">Ainda não responderam</p>
                                    </div>
                                </article>
                                <article class="sys-card">
                                    <div class="sys-card-body">
                                        <p class="gs-kpi-rotulo">Taxa de resposta</p>
                                        <p class="gs-kpi-valor {classeTaxa(relatorio.estatisticas.taxa)}">
                                            {relatorio.estatisticas.taxa}%
                                        </p>
                                        <p class="sys-muted gs-kpi-nota">Respondidos ÷ encaminhados</p>
                                    </div>
                                </article>
                            </section>

                            <section class="gs-bloco">
                                <h4>Pareceres</h4>
                                {#if relatorio.pareceres.length}
                                    {#each relatorio.pareceres as parecer, indice (indice)}
                                        <article class="gs-parecer">
                                            <p class="gs-parecer-texto">{parecer.parecer}</p>
                                            <p class="gs-relatorio-meta">
                                                <span>{parecer.usuario}</span>
                                                <span>{data(parecer.timemodified)}</span>
                                            </p>
                                        </article>
                                    {/each}
                                {:else}
                                    <p class="sys-muted">Nenhum parecer registrado.</p>
                                {/if}

                                {#if enqueteSelecionada?.podeparecer}
                                    <form class="gs-parecer-form" onsubmit={pedirParecer}>
                                        <label class="gs-campo" for="gs-parecer-texto">
                                            <span>Seu parecer</span>
                                            <textarea id="gs-parecer-texto" class="sys-textarea" rows="4"
                                                bind:value={textoParecer}
                                                placeholder="Registre a análise da enquete."></textarea>
                                        </label>
                                        {#if erroParecer}
                                            <div class="sys-alert sys-alert-error" role="alert">{erroParecer}</div>
                                        {/if}
                                        <button type="submit" class="sys-btn sys-btn-primary sys-btn-sm"
                                            disabled={salvandoParecer || !textoParecer.trim()}>
                                            {salvandoParecer ? 'Salvando…' : 'Salvar parecer'}
                                        </button>
                                    </form>
                                {/if}
                            </section>

                            <section class="gs-bloco">
                                <h4>Respostas por pergunta</h4>
                                {#if !relatorio.perguntas.length}
                                    <p class="sys-muted">Esta enquete ainda não tem respostas.</p>
                                {:else}
                                    {#each relatorio.perguntas as pergunta (pergunta.ordem)}
                                        <article class="gs-pergunta">
                                            <header>
                                                <h5>{pergunta.ordem}. {pergunta.enunciado}</h5>
                                                <span class="sys-badge sys-badge-ghost">
                                                    {rotuloTipo(pergunta.tipo)}
                                                </span>
                                            </header>
                                            <p class="sys-muted">
                                                {pergunta.total}
                                                {pergunta.total === 1 ? 'resposta' : 'respostas'}
                                                {#if pergunta.media !== null}· média {pergunta.media}{/if}
                                            </p>

                                            {#if pergunta.tipo === 'curta' || pergunta.tipo === 'longa'}
                                                {#if pergunta.textos.length}
                                                    <ul class="gs-textos">
                                                        {#each pergunta.textos as texto, indice (indice)}
                                                            <li>
                                                                <p>{texto.resposta}</p>
                                                                <p class="gs-relatorio-meta">
                                                                    {#if texto.respondente}
                                                                        <span>{texto.respondente}</span>
                                                                    {/if}
                                                                    <span>{data(texto.timecreated)}</span>
                                                                </p>
                                                            </li>
                                                        {/each}
                                                    </ul>
                                                {:else}
                                                    <p class="sys-muted">Sem respostas para esta pergunta.</p>
                                                {/if}
                                            {:else if pergunta.tipo === 'alternativas5' || pergunta.tipo === 'likert5'}
                                                {#if fatiasDaPergunta(pergunta).length}
                                                    <div class="gs-donut-area gs-donut-pergunta">
                                                        <div class="gs-donut"
                                                            style:background={gradiente(fatiasDaPergunta(pergunta))}>
                                                            <span class="gs-donut-centro">
                                                                <strong>{pergunta.total}</strong>
                                                                <span class="sys-muted">respostas</span>
                                                            </span>
                                                        </div>
                                                        <ul class="gs-legenda">
                                                            {#each fatiasDaPergunta(pergunta) as fatia (fatia.rotulo)}
                                                                <li>
                                                                    <span class="gs-legenda-cor" style:background={fatia.cor}
                                                                        aria-hidden="true"></span>
                                                                    <span class="gs-legenda-rotulo">{fatia.rotulo}</span>
                                                                    <span class="gs-legenda-total">
                                                                        {fatia.total}
                                                                        ({percentual(fatia.total, pergunta.total)})
                                                                    </span>
                                                                </li>
                                                            {/each}
                                                        </ul>
                                                    </div>
                                                {:else}
                                                    <p class="sys-muted">Sem respostas para esta pergunta.</p>
                                                {/if}
                                            {:else}
                                                <ul class="gs-barras">
                                                    {#each pergunta.distribuicao as item, indice (indice)}
                                                        <li>
                                                            <span class="gs-barra-rotulo">{item.rotulo}</span>
                                                            <span class="gs-barra-trilho" aria-hidden="true">
                                                                <span class="gs-barra-preenchida"
                                                                    style:width={largura(item.total, maximo(pergunta))}>
                                                                </span>
                                                            </span>
                                                            <span class="gs-barra-total">
                                                                {item.total}
                                                                <span class="sys-muted">
                                                                    ({percentual(item.total, pergunta.total)})
                                                                </span>
                                                            </span>
                                                        </li>
                                                    {/each}
                                                </ul>
                                                <p class="sys-muted gs-grafico-nota">
                                                    Distribuição dos valores respondidos.
                                                </p>
                                            {/if}
                                        </article>
                                    {/each}
                                {/if}
                            </section>

                            <section class="gs-bloco">
                                <h4>Trilha de auditoria</h4>
                                {#if carregandoAuditoria}
                                    <p class="sys-muted">Carregando histórico…</p>
                                {:else if !auditoria.length}
                                    <p class="sys-muted">Nenhum registro de auditoria para esta enquete.</p>
                                {:else}
                                    <ul class="gs-auditoria-lista">
                                        {#each auditoria as registro (registro.id)}
                                            <li>
                                                <span class="gs-auditoria-descricao">{registro.description}</span>
                                                <span class="gs-relatorio-meta">
                                                    <span>{registro.usuario}</span>
                                                    <span>{data(registro.timecreated)}</span>
                                                </span>
                                                <code title={registro.hash}>{registro.hash.slice(0, 12)}…</code>
                                            </li>
                                        {/each}
                                    </ul>
                                    <p class="sys-muted">
                                        Cada registro é encadeado ao anterior por SHA-256.
                                    </p>
                                {/if}
                            </section>
                        {/if}
                    </section>
                {/if}
            </div>
        </div>
    {/if}

<DialogoConfirmacao
    aberto={confirmandoParecer}
    titulo="Salvar parecer"
    mensagem={`Confirmar o parecer de "${relatorio?.enquete.name ?? ''}"? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvarParecer}
    aoCancelar={() => (confirmandoParecer = false)}
/>

<ToastStack bind:this={toasts} />

<style>
    .gs-relatorio {
        display: flex;
        flex-direction: column;
        gap: 1rem;
    }

    .gs-barra {
        display: flex;
        align-items: flex-end;
        justify-content: space-between;
        gap: 0.75rem;
        flex-wrap: wrap;
    }

    .gs-filtro {
        display: flex;
        flex-direction: column;
        gap: 0.25rem;
        font-size: 0.8rem;
        color: var(--sys-muted);
    }

    /* Relatório de informe: a barra tem seis filtros e precisa alinhar à esquerda. */
    .gs-barra-ampla {
        justify-content: flex-start;
    }

    .gs-barra-datas {
        display: flex;
        gap: 0.35rem;
    }

    .gs-barra-datas .sys-input {
        width: 9.5rem;
    }

    .gs-filtro-busca {
        flex: 1 1 14rem;
        min-width: 12rem;
    }

    .gs-filtro-busca .sys-input {
        width: 100%;
    }

    .gs-kpis {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr));
        gap: 0.75rem;
    }

    .gs-kpis .sys-card-body {
        display: flex;
        flex-direction: column;
        gap: 0.15rem;
    }

    .gs-kpi-rotulo {
        margin: 0;
        font-size: 0.78rem;
        color: var(--sys-muted);
    }

    .gs-kpi-valor {
        margin: 0;
        font-size: 1.6rem;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
        color: var(--sys-texto);
        line-height: 1.1;
    }

    .gs-kpi-nota {
        margin: 0;
        font-size: 0.72rem;
    }

    .gs-graficos {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(15rem, 1fr));
        gap: 0.75rem;
    }

    .gs-grafico-titulo {
        margin: 0 0 0.6rem;
        font-size: 0.9rem;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-grafico-nota {
        margin: 0.5rem 0 0;
        font-size: 0.72rem;
    }

    .gs-donut-area {
        display: flex;
        align-items: center;
        gap: 0.9rem;
        flex-wrap: wrap;
    }

    .gs-donut {
        position: relative;
        flex: 0 0 auto;
        width: 6.5rem;
        height: 6.5rem;
        border-radius: 50%;
        display: grid;
        place-items: center;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    .gs-donut::after {
        content: '';
        position: absolute;
        inset: 22%;
        border-radius: 50%;
        background: var(--sys-superficie);
    }

    .gs-donut-centro {
        position: relative;
        z-index: 1;
        display: flex;
        flex-direction: column;
        align-items: center;
        line-height: 1.05;
        font-size: 0.68rem;
        text-align: center;
    }

    .gs-donut-centro strong {
        font-size: 1.1rem;
        color: var(--sys-texto);
    }

    .gs-legenda {
        list-style: none;
        margin: 0;
        padding: 0;
        flex: 1 1 7rem;
        min-width: 0;
        display: flex;
        flex-direction: column;
        gap: 0.25rem;
        font-size: 0.75rem;
    }

    .gs-legenda li {
        display: grid;
        grid-template-columns: 0.6rem minmax(0, 1fr) auto;
        gap: 0.4rem;
        align-items: center;
    }

    .gs-legenda-cor {
        width: 0.6rem;
        height: 0.6rem;
        border-radius: 0.15rem;
    }

    .gs-legenda-rotulo {
        overflow-wrap: anywhere;
    }

    .gs-legenda-total {
        font-variant-numeric: tabular-nums;
        color: var(--sys-muted);
    }

    .gs-colunas {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        grid-auto-flow: column;
        grid-auto-columns: 1fr;
        gap: 0.4rem;
        height: 7rem;
    }

    .gs-colunas li {
        display: grid;
        grid-template-rows: minmax(0, 1fr) auto auto;
        gap: 0.2rem;
        justify-items: center;
        font-size: 0.68rem;
        color: var(--sys-muted);
    }

    .gs-coluna-trilho {
        display: flex;
        align-items: flex-end;
        justify-self: stretch;
        height: 100%;
        border-radius: var(--sys-raio);
        background: color-mix(in oklab, var(--sys-dark) 6%, transparent);
    }

    .gs-coluna {
        display: block;
        width: 100%;
        min-height: 0.15rem;
        border-radius: var(--sys-raio);
        background: var(--sys-brand);
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    .gs-coluna-total {
        font-weight: 650;
        color: var(--sys-texto);
        font-variant-numeric: tabular-nums;
    }

    .gs-coluna-rotulo {
        text-transform: uppercase;
        letter-spacing: 0.02em;
        font-size: 0.62rem;
    }

    .gs-progresso {
        display: flex;
        flex-direction: column;
        gap: 0.2rem;
        min-width: 11rem;
    }

    .gs-progresso-topo {
        display: flex;
        justify-content: space-between;
        gap: 0.5rem;
        font-size: 0.72rem;
        font-weight: 600;
        color: var(--sys-texto);
    }

    /* Faixa semafórica da taxa de resposta: verde, amarelo e vermelho do tema. */
    .gs-taxa-alta {
        color: var(--color-success);
        font-weight: 650;
    }

    .gs-taxa-media {
        color: var(--color-warning);
        font-weight: 650;
    }

    .gs-taxa-baixa {
        color: var(--color-error);
        font-weight: 650;
    }

    /* A mesma faixa colore o preenchimento da barra de progresso. */
    .gs-barra-preenchida.gs-taxa-alta {
        background: var(--color-success);
    }

    .gs-barra-preenchida.gs-taxa-media {
        background: var(--color-warning);
    }

    .gs-barra-preenchida.gs-taxa-baixa {
        background: var(--color-error);
    }

    .gs-detalhe-enquete {
        margin: 0 0 0.75rem;
        font-size: 0.82rem;
    }

    /* Indicadores dentro do drawer: cards um pouco mais compactos. */
    .gs-kpis-enquete .gs-kpi-valor {
        font-size: 1.35rem;
    }

    .gs-donut-pergunta {
        margin-top: 0.5rem;
    }

    .gs-anexo-selo {
        display: inline-flex;
        color: var(--sys-brand);
    }

    .gs-anexo-selo svg {
        width: 1.05rem;
        height: 1.05rem;
        fill: none;
        stroke: currentColor;
        stroke-width: 2;
        stroke-linecap: round;
        stroke-linejoin: round;
    }

    .gs-estatisticas dd.gs-metrica-texto {
        font-size: 0.9rem;
        line-height: 1.3;
    }

    .gs-relatorio-tabela {
        overflow-x: auto;
    }

    .gs-relatorio-meta {
        display: flex;
        flex-wrap: wrap;
        gap: 0.25rem 0.6rem;
        margin: 0.15rem 0 0;
        color: var(--sys-muted);
        font-size: 0.78rem;
    }

    .gs-oculto {
        position: absolute;
        width: 1px;
        height: 1px;
        margin: -1px;
        padding: 0;
        overflow: hidden;
        clip: rect(0 0 0 0);
        white-space: nowrap;
        border: 0;
    }

    .gs-numero {
        text-align: right;
        white-space: nowrap;
    }

    .gs-linha-ativa {
        background: color-mix(in oklab, var(--sys-acento) 8%, transparent);
    }

    .gs-resultados {
        display: flex;
        flex-direction: column;
        gap: 1rem;
    }

    .gs-acoes-impressao {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 0.5rem;
    }

    .gs-estatisticas,
    .gs-informe-dados {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(8rem, 1fr));
        gap: 0.6rem;
        margin: 0;
    }
    .gs-informe-dados > div {
        padding: 0.65rem 0.75rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }
    .gs-informe-dados dt {
        color: var(--sys-muted);
        font-size: 0.75rem;
    }
    .gs-informe-dados dd {
        margin: 0.15rem 0 0;
        font-weight: 600;
        color: var(--sys-texto);
    }
    .gs-informe-descricao,
    .gs-publicacao-texto {
        margin: 0;
        white-space: pre-wrap;
    }
    .gs-publicacao-texto {
        padding: 0.65rem 0.75rem;
        border: 1px solid var(--color-base-300);
        border-left: 3px solid var(--sys-acento);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }
    .gs-lista-eventos {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.4rem;
    }
    .gs-lista-eventos > li {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        gap: 0.5rem;
        padding: 0.5rem 0.6rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }

    .gs-estatisticas > div {
        padding: 0.65rem 0.75rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }

    .gs-estatisticas dt {
        color: var(--sys-muted);
        font-size: 0.75rem;
    }

    .gs-estatisticas dd {
        margin: 0.15rem 0 0;
        font-size: 1.35rem;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-bloco {
        display: flex;
        flex-direction: column;
        gap: 0.6rem;
    }

    .gs-bloco h4 {
        margin: 0;
        font-size: 0.95rem;
        font-weight: 650;
    }

    .gs-parecer {
        padding: 0.65rem 0.75rem;
        border: 1px solid var(--color-base-300);
        border-left: 3px solid var(--sys-acento);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }

    .gs-parecer-texto {
        margin: 0 0 0.35rem;
        white-space: pre-wrap;
    }

    .gs-parecer-form {
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
    }

    .gs-campo {
        display: flex;
        flex-direction: column;
        gap: 0.3rem;
        font-size: 0.8rem;
        color: var(--sys-muted);
    }

    .gs-pergunta {
        padding: 0.75rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
    }

    .gs-pergunta header {
        display: flex;
        justify-content: space-between;
        gap: 0.5rem;
        align-items: flex-start;
    }

    .gs-pergunta h5 {
        margin: 0;
        font-size: 0.9rem;
        font-weight: 650;
    }

    .gs-pergunta p {
        margin: 0;
    }

    .gs-barras {
        list-style: none;
        margin: 0;
        padding: 0;
        display: flex;
        flex-direction: column;
        gap: 0.35rem;
    }

    .gs-barras li {
        display: grid;
        grid-template-columns: minmax(6rem, 12rem) minmax(0, 1fr) auto;
        gap: 0.5rem;
        align-items: center;
        font-size: 0.82rem;
    }

    .gs-barra-rotulo {
        overflow-wrap: anywhere;
    }

    .gs-barra-trilho {
        display: block;
        height: 0.7rem;
        border-radius: 999px;
        background: color-mix(in oklab, var(--sys-dark) 10%, transparent);
        overflow: hidden;
    }

    .gs-barra-preenchida {
        display: block;
        height: 100%;
        min-width: 0.15rem;
        border-radius: 999px;
        background: var(--sys-acento);
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    .gs-barra-total {
        white-space: nowrap;
        font-variant-numeric: tabular-nums;
    }

    .gs-textos {
        list-style: none;
        margin: 0;
        padding: 0;
        display: flex;
        flex-direction: column;
        gap: 0.45rem;
    }

    .gs-textos li {
        padding: 0.5rem 0.6rem;
        border-radius: var(--sys-raio);
        background: color-mix(in oklab, var(--sys-dark) 4%, transparent);
        font-size: 0.85rem;
    }

    .gs-textos p {
        margin: 0;
        white-space: pre-wrap;
    }

    .gs-auditoria-lista {
        list-style: none;
        margin: 0;
        padding: 0;
        display: flex;
        flex-direction: column;
        gap: 0.35rem;
        font-size: 0.82rem;
    }

    .gs-auditoria-lista li {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        gap: 0.25rem 0.5rem;
        padding-bottom: 0.35rem;
        border-bottom: 1px dashed var(--color-base-300);
    }

    .gs-auditoria-descricao {
        grid-column: 1;
    }

    .gs-auditoria-lista code {
        grid-column: 2;
        grid-row: 1 / span 2;
        align-self: center;
        font-size: 0.72rem;
        color: var(--sys-muted);
    }

    .gs-detalhe-itens {
        margin: 0;
        padding-left: 1.1rem;
        display: flex;
        flex-direction: column;
        gap: 0.6rem;
    }

    .gs-detalhe-pergunta {
        margin: 0;
        font-weight: 600;
        font-size: 0.85rem;
    }

    .gs-detalhe-resposta {
        margin: 0.15rem 0 0;
        white-space: pre-wrap;
        color: var(--sys-muted);
        font-size: 0.85rem;
    }

    @media print {
        :global(body *) {
            visibility: hidden;
        }

        .gs-relatorio-impressao,
        .gs-relatorio-impressao * {
            visibility: visible;
        }

        .gs-relatorio-impressao {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            padding: 0;
            border-top: 0;
        }

        .gs-acoes-impressao,
        .gs-parecer-form {
            display: none !important;
        }

        .sys-drawer,
        .sys-drawer-direita,
        .sys-drawer-corpo,
        .gs-drawer-corpo {
            position: static;
            display: block;
            width: auto;
            max-height: none;
            overflow: visible;
            padding: 0;
            box-shadow: none;
        }
    }
</style>
