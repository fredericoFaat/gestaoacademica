/**
 * Tipos e helpers dos relatórios de fluxo da página de Relatório.
 *
 * O painel (`RelatoriosPainel.svelte`) é o hub das telas de relatório e trazia
 * ~300 linhas só de declarações de tipo no meio do script; elas saíram para cá
 * (nada muda em tempo de execução — os tipos são os mesmos e só o painel os
 * importa). Os tipos de **linha** de cada modalidade continuam em `tipos.ts`,
 * e os do detalhe do curso em `tipos.ts` também, porque os painéis os usam.
 */
import { dataHora as data } from '../lib/datas';
import type { ConteudoRotina, ItemChecklistInforme, Reprogramacao } from '../lib/types';
import type { EtapaInforme, Parecer } from './tipos';

export type Secao = 'relatorios' | 'neuro' | 'explorador' | 'geral'
    | 'docente';

export type Filtro = 'todas' | 'ativas' | 'arquivadas';

/** Cada atalho do cartão abre o relatório de uma modalidade. */
export type Modo = 'informe' | 'lista_presenca' | 'diario' | 'rotina' | 'publicacao' | 'programacao' | 'curso';

/** Item da sidebar do Relatório (`paineis/MenuRelatorios.svelte`). */
export type ItemSidebar = { rotulo: string; modo?: Modo; secao?: Secao; separador?: boolean };

/** Modalidades com tela de Análise e de Arquivo. */
export type Modalidade = 'enquete' | 'informe' | 'publicacao' | 'lista_presenca';

/** Seções internas do detalhe do curso acadêmico. */
export type SecaoCurso = 'resumo' | 'projeto' | 'curriculo' | 'unidades' | 'ementas' | 'avaliacoes'
    | 'perfil' | 'mapa';

export interface ItemResposta {
    ordem: number;
    tipo: string;
    enunciado: string;
    resposta: string;
    /** Peso do rótulo no Likert (5 = concordo totalmente). */
    peso?: number;
}

export interface Resposta {
    id: number;
    enquete: { id: number; name: string; title: string };
    tipo: string;
    modalidade: string;
    /** Perfis que podem selecionar a modalidade na escolha (vazio = todos). */
    modalidadeperfis?: string[];
    anonima: boolean;
    usuario: string;
    timecreated: number;
    itens: ItemResposta[];
}

export interface Distribuicao {
    rotulo: string;
    total: number;
    /** Peso do rótulo no Likert (5 = concordo totalmente, 1 = discordo totalmente). */
    peso?: number;
}

export interface TextoResposta {
    resposta: string;
    respondente: string;
    timecreated: number;
}

export interface PerguntaResultado {
    ordem: number;
    tipo: string;
    enunciado: string;
    alternativas: string[];
    total: number;
    distribuicao: Distribuicao[];
    textos: TextoResposta[];
    media: number | null;
}

export interface Relatorio {
    enquete: {
        id: number;
        name: string;
        title: string;
        anonima: boolean;
        tipo: string;
        modalidade: string;
        /** Perfis que podem selecionar a modalidade na escolha (vazio = todos). */
        modalidadeperfis?: string[];
        datainicio: number;
        datafim: number;
        timecreated: number;
        arquivadaem: number;
        arquivada: boolean;
        /** Quem encaminhou, no cabeçalho da impressão/PDF. */
        criadopor?: string;
        /** Subturmas de destino do encaminhamento. */
        subturmas?: string[];
    };
    estatisticas: { enviados: number; respondidos: number; pendentes: number; taxa: number };
    perguntas: PerguntaResultado[];
    /** Respostas individuais: o detalhe e a impressão mostram por respondente. */
    respostas?: {
        id: number;
        usuario: string;
        timecreated: number;
        itens: { ordem: number; tipo: string; enunciado: string; resposta: string }[];
    }[];
    pareceres: Parecer[];
    /** Quem arquivou, no card "Arquivada por" do detalhe de fluxo (§12). */
    arquivadapor?: string;
    /** Trilha de movimentações: o mesmo bloco da Análise, do Arquivo e da Caixa. */
    movimentos?: { id: number; origem: string | null; destino: string; timecreated: number }[];
}

/** Detalhe somente leitura da lista de presença ou do aviso. */
export interface RegistroRelatorio {
    enquete: {
        id: number;
        name: string;
        title: string;
        modalidade: 'lista_presenca' | 'publicacao' | 'rotina';
        timecreated: number;
        arquivada: boolean;
        /** Data do arquivamento e quem arquivou (card "Arquivada por", §12). */
        arquivadaem?: number;
        arquivadapor?: string;
        criadopor: string;
    };
    tipo: string;
    texto: string;
    campos: { indice: number; rotulo: string; valor: string }[];
    /** Diário de rotina: curso e registros (`relatorios::detalhar_registro()`). */
    rotina?: ConteudoRotina | null;
    lista: {
        lista: {
            tempo_limite: number;
            projetonome: string;
            projetocode: string;
            cursonome: string;
            observacoes: string;
            /** Quem informa os motivos de ausência (a primeira tarefa do fluxo). */
            responsavelnome?: string;
            /** Docente designado que assina a lista e quem a encaminhou primeiro. */
            docentenome?: string;
            docenteausente?: number;
            acessoirregular?: number;
            presencadeturma?: number;
            /** Reprogramação: presença registrada para outra unidade do currículo. */
            reprogramacao?: number;
            unidadereprogramadanome?: string;
            encaminhadornome?: string;
            /** Assinatura: parecer da etapa do docente e data da conclusão. */
            assinatura?: {
                docenteid: number;
                docentenome: string;
                docenteausente: number;
                acessoirregular: number;
                encaminhadorid: number;
                encaminhadornome: string;
                parecer: string;
                data: number;
            };
            /** Turmas e subturmas dos discentes (ficha de faltas impressa). */
            turmas?: string[];
            subturmas?: string[];
        } | null;
        eventos: {
            id: number;
            nome: string;
            data: number;
            starttime: string;
            endtime: string;
            /** Unidades didáticas do evento (ids), resolvidas em `unidades`. */
            unidadeids?: number[];
            /** Diário: reprogramações das listas de presença no evento. */
            reprogramacoes?: Reprogramacao[];
        }[];
        alunos: {
            userid: number; nome: string; email: string; presenca: string; motivo: string;
            /** Sigla da legenda marcada como motivo de ausência. */
            motivosigla: string;
            /** Observação do discente na lista. */
            observacao?: string;
        }[];
    } | null;
    etapas: EtapaInforme[];
    etapaatual: EtapaInforme | null;
    pareceres: Parecer[];
    /** Check-list do aviso (modalidade do informe), somente leitura aqui. */
    checklist?: ItemChecklistInforme[];
    /** Modalidade de aviso e perfis que veem o post no Avisos (vazio = todos). */
    modalidadeaviso?: string;
    /** Perfis que podem selecionar a modalidade de aviso na escolha (vazio = todos). */
    modalidadeperfis?: string[];
    perfis?: string[];
    /** Unidades didáticas dos eventos da lista, pelo nome (impressão/PDF). */
    unidades?: { id: number; nome: string }[];
}

/** Resultado consolidado de um informe no drawer da direita. */
export interface RelatorioInforme {
    id: number;
    name: string;
    title: string;
    tipo: string;
    /** Encaminhado "Fora do fluxo": sem etapas, com acompanhante (§11). */
    semfluxo?: boolean;
    acompanhante?: string;
    arquivado: boolean;
    timecreated: number;
    arquivadaem?: number;
    arquivadapor?: string;
    criadopor?: string;
    etapas: EtapaInforme[];
    etapaatual: EtapaInforme | null;
    pareceres: Parecer[];
    arquivo?: { nome: string; tamanho: number; url: string } | null;
    /** Modalidade escolhida e check-list do snapshot (somente leitura no relatório). */
    modalidadenome?: string;
    checklist?: ItemChecklistInforme[];
    /** Modalidade de informe e áreas de texto preenchidas. */
    modalidadetextonome?: string;
    /** Perfis que podem selecionar a modalidade de informe na escolha (vazio = todos). */
    modalidadeperfis?: string[];
    campos?: {
        ordem: number;
        nome: string;
        valor: string;
        /** Quem preencheu o campo (acompanhante ou quem encaminhou). */
        preenchidopor?: string;
    }[];
    /** Formulário do tipo Enquete: período, destinatários e respostas de cada um. */
    natureza?: 'formulario' | 'enquete';
    datainicio?: number;
    datafim?: number;
    destinatarios?: number;
    respostas?: {
        id: number;
        usuario: string;
        timecreated: number;
        /** `avaliados`: sobre quem a pergunta é (metadado da pergunta). */
        itens: { ordem: number; tipo: string; enunciado: string; resposta: string; peso?: number; avaliados?: string[] }[];
    }[];
}

/**
 * Respostas do formulário do tipo Enquete no CSV: uma linha por resposta (cada
 * pergunta de cada destinatário), para modalidades com perguntas diferentes
 * caberem no mesmo arquivo. No Likert sai o **peso** no lugar do texto da escala,
 * como no CSV do resultado de enquete (`enquetes::PESOS_LIKERT`).
 */
export function linhasRespostasFormulario(
    formulario: string,
    respostas: NonNullable<RelatorioInforme['respostas']>,
): string[][] {
    return respostas.flatMap((resposta) => resposta.itens.map((item) => [
        formulario,
        resposta.usuario,
        (item.avaliados ?? []).join(' | '),
        data(resposta.timecreated),
        String(item.ordem),
        item.enunciado,
        item.tipo === 'likert5' && item.peso ? String(item.peso) : item.resposta,
    ]));
}

export const CABECALHO_RESPOSTAS_FORMULARIO = ['Formulário', 'Respondente', 'Avaliado', 'Respondido em', 'Pergunta', 'Enunciado', 'Resposta'];

/** Evento de um dia da programação no detalhe (somente leitura). */
export interface EventoProgramacaoRelatorio {
    id: number;
    data: number;
    name: string;
    starttime: string;
    endtime: string;
    unidadeids: number[];
    unidades: string[];
    /** Reprogramações das listas de presença no evento. */
    reprogramacoes?: Reprogramacao[];
}

/** Detalhe da programação: dias com eventos, unidades e métricas. */
export interface DetalheProgramacaoRelatorio {
    id: number;
    agenda: { id: number; name: string; title: string };
    modalidade: { id: number; name: string; title: string };
    timecreated: number;
    timemodified: number;
    dias: { data: number; eventos: EventoProgramacaoRelatorio[] }[];
    unidades: { id: number; nome: string; eventos: number }[];
    metricas: {
        dias: number;
        eventos: number;
        unidades: number;
        cargahoras: number;
        mediaeventos: number;
    };
}

export interface RegistroAuditoria {
    id: number;
    action: string;
    /** Texto do registro da trilha (§10). */
    description: string;
    timecreated: number;
    hash: string;
    hashanterior: string;
    usuario: string;
}

export const TIPOS: Record<string, string> = {
    curta: 'Resposta curta',
    longa: 'Resposta longa',
    alternativas5: '5 alternativas',
    numerica: 'Numérica',
    escala10: 'Escala de 1 a 10',
    likert5: 'Likert de 5 pontos',
};
