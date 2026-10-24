/**
 * Modelo de tela do Mapa do fluxo (AGENTS.md §12).
 *
 * Cada seção monta os seus passos a partir dos próprios dados e entrega o
 * mesmo formato para o componente compartilhado, como o FlowMap do
 * divisaodeensino faz com SurveyStep.
 */

/** Situação de uma etapa no mapa: define o tom do cartão e da legenda. */
export type TomPasso = 'atual' | 'concluida' | 'aguardando';

/** Responsável por uma etapa do fluxo. */
export interface ResponsavelPasso {
    id: string;
    nome: string;
    tom: TomPasso;
}

/** Uma etapa do fluxo, já com os textos prontos para a tela. */
export interface PassoFluxo {
    id: string;
    /** Selo do topo do passo: Enviada, Concluída, Etapa atual ou Aguardando. */
    selo: string;
    /** Classes do selo (utilitários Tailwind). */
    seloClasse: string;
    /** Data de envio/conclusão já formatada; "—" quando ainda não houve. */
    data: string;
    /** Rótulo curto acima do título: Origem, Etapa 1, Etapa 2… */
    rotulo: string;
    /** Título do passo: criador, Análise, Arquivamento. */
    titulo: string;
    /** Destaca o passo como a etapa em andamento. */
    atual: boolean;
    /** Quem responde pela etapa (vazio no passo de origem). */
    responsaveis: ResponsavelPasso[];
    /** Texto do cartão neutro quando o passo não tem responsável. */
    vazio: string;
}

/**
 * Etapa como o backend devolve em `etapas` (formato de `tarefas::listar_etapas()`).
 *
 * O mapa usa apenas o que é público do fluxo: tipo, ordem, responsável,
 * situação e data. Parecer **não** faz parte deste contrato.
 */
export interface EtapaFluxo {
    id: number;
    ordem: number;
    tipo: string;
    userid: number;
    usuario: string;
    situacao: 'pendente' | 'concluida';
    timeconcluida: number;
}

/** Dados mínimos para desenhar o mapa, comuns ao detalhe e ao histórico da Caixa. */
export interface DadosFluxo {
    timecreated?: number;
    criadopor?: string;
    etapas?: EtapaFluxo[];
    etapaatual?: EtapaFluxo | null;
    /**
     * Quando `false`, o mapa não mostra nomes: é o histórico da Caixa visto
     * por quem só respondeu a enquete. O backend já remove os nomes do JSON.
     */
    nomesvisiveis?: boolean;
}

const ROTULO_TIPO: Record<string, string> = {
    analise: 'Análise',
    arquivamento: 'Arquivamento',
};

function dataHora(timestamp: number): string {
    return timestamp ? new Date(timestamp * 1000).toLocaleString('pt-BR') : '—';
}

/**
 * Monta os passos do Mapa do fluxo a partir das etapas da enquete.
 *
 * A origem é o cadastro da enquete (criador e data); cada etapa traz o
 * responsável, a situação e a data de conclusão. Tipo e modelo não têm fluxo
 * próprio — mostram a fila de tarefas.
 *
 * @param dados detalhe da enquete ou histórico da Caixa
 * @return passos prontos para o componente MapaFluxo
 */
export function passosDoFluxo(dados: DadosFluxo): PassoFluxo[] {
    const passos: PassoFluxo[] = [];
    const etapas = dados.etapas ?? [];
    const nomes = dados.nomesvisiveis ?? true;

    if (dados.timecreated) {
        // Sem etapas a enquete ainda não foi encaminhada: o passo é a criação, não o envio.
        passos.push({
            id: 'origem',
            selo: etapas.length ? 'Enviada' : 'Criada',
            seloClasse: 'bg-blue-100 text-blue-800',
            data: dataHora(dados.timecreated),
            rotulo: 'Origem',
            titulo: nomes ? dados.criadopor || 'Criador não identificado' : 'Origem interna',
            atual: false,
            responsaveis: [],
            vazio: etapas.length ? 'Encaminhada para o fluxo' : 'Ainda não encaminhada',
        });
    }

    for (const etapa of etapas) {
        const atual = dados.etapaatual?.id === etapa.id;
        const concluida = etapa.situacao === 'concluida';
        passos.push({
            id: `etapa-${etapa.id}`,
            selo: concluida ? 'Concluída' : atual ? 'Etapa atual' : 'Aguardando',
            seloClasse: concluida
                ? 'bg-green-100 text-green-800'
                : atual
                  ? 'bg-indigo-100 text-indigo-800'
                  : 'bg-amber-100 text-amber-800',
            data: concluida ? dataHora(etapa.timeconcluida) : '—',
            rotulo: `Etapa ${etapa.ordem}`,
            titulo: ROTULO_TIPO[etapa.tipo] ?? etapa.tipo,
            atual,
            responsaveis: [{
                id: `responsavel-${etapa.id}`,
                nome: nomes ? etapa.usuario || `Usuário #${etapa.userid}` : 'Responsável interno',
                tom: concluida ? 'concluida' : atual ? 'atual' : 'aguardando',
            }],
            vazio: concluida ? 'Etapa concluída' : 'Sem responsável definido',
        });
    }

    return passos;
}
