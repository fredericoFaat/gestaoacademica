/**
 * Tipos do Cronograma de aprendizagem editável (AGENTS.md §16): o retorno de
 * `planos_aprendizagem::plano()` e dos catálogos de curso e unidade didática.
 */
import { chaveDoDia } from '../../lib/calendario';
import { SEM_DATA, dataDoCalendario, isoNoFusoSite } from '../../lib/datas';

export type Situacao = 'concluido' | 'nao_concluido' | 'em_andamento';

/** Rótulos da situação, na ordem do seletor. */
export const SITUACOES: { valor: Situacao; rotulo: string }[] = [
    { valor: 'nao_concluido', rotulo: 'Não concluído' },
    { valor: 'em_andamento', rotulo: 'Em andamento' },
    { valor: 'concluido', rotulo: 'Concluído' },
];

export function rotuloSituacao(valor: string): string {
    return SITUACOES.find((s) => s.valor === valor)?.rotulo ?? 'Não concluído';
}

export function tomSituacao(valor: string): 'sucesso' | 'aviso' | 'neutro' {
    return valor === 'concluido' ? 'sucesso' : valor === 'em_andamento' ? 'aviso' : 'neutro';
}

export interface CursoPlano {
    id: number;
    titulo: string;
    sigla: string;
    /** O usuário edita alguma unidade do curso (gestão ou docente designado). */
    editor: boolean;
    /** O usuário é discente de uma turma do curso. */
    discente: boolean;
}

export interface UnidadePlano {
    id: number;
    titulo: string;
    sigla: string;
    tipo: string;
    modulo: string;
    periodo: string;
    podeeditar: boolean;
}

/** Um evento do tópico com o que o plano escolheu para ele. */
/** Item com Título (e sigla) do cronograma de aprendizagem do discente no evento. */
export interface ItemPlanoDiscente {
    id: number;
    title: string;
    sigla?: string;
}

/** Cronograma de aprendizagem do discente no evento, gravado pelo Diário de aprendizagem. */
export interface PlanoDiscenteEvento {
    observacao: string;
    /** Ids das legendas de fatos observados (a edição pelo Plano). */
    fatolegendaids?: number[];
    fatos: ItemPlanoDiscente[];
    metodologias: ItemPlanoDiscente[];
    ementas: ItemPlanoDiscente[];
    conteudos: ItemPlanoDiscente[];
    registradopor: string;
    timemodified: number;
}

export interface EventoTopico {
    eventoid: number;
    metodologiaids: number[];
    ementaids: number[];
    conteudoids: number[];
    /** Avaliação da unidade vinculada ao evento no cronograma (0 = sem avaliação). */
    avaliacaoid?: number;
    /** Cronograma de aprendizagem do discente escolhido no evento (null sem registro ou sem discente). */
    discente?: PlanoDiscenteEvento | null;
    /** O discente escolhido está presente numa lista do evento (o registro pode nascer pelo plano). */
    presente?: boolean;
    /** Presença do discente no evento pela lista: 'P', 'A' ou '' (sem marcação). */
    presenca?: string;
    /** Quantos discentes têm o diário registrado no evento (só para quem edita). */
    registros?: number;
}

export interface Topico {
    courseid: number;
    curso: string;
    sectionid: number;
    numero: number;
    nome: string;
    eventos: EventoTopico[];
}

export interface EventoProgramacao {
    id: number;
    nome: string;
    data: number;
    /** Data do calendário (`aaaa-mm-dd`) no fuso do site: é ela que decide o dia. */
    datacalendario?: string;
    starttime: string;
    endtime: string;
    agenda: string;
    /** Unidades para as quais a lista de presença reprogramou o evento (saiu desta). */
    reprogramadopara?: string[];
    /** Unidades originais do evento reprogramado para esta unidade. */
    reprogramadode?: string[];
    /** Quantidade de listas de presença vinculadas ao evento. */
    listaspresenca?: number;
}

export interface Competencia {
    id: number;
    titulo: string;
    sigla: string;
}

export interface ConteudoPlano {
    id: number;
    /** Nível de complexidade: a posição do conteúdo na ementa, conforme o currículo (1 = primeiro). */
    nivel: number;
    titulo: string;
    descricao: string;
    teoria: boolean;
    pratica: boolean;
    situacao: Situacao;
    /** Algum evento de algum tópico já trabalha o conteúdo. */
    noplano: boolean;
    /** Quantos eventos distintos do plano (gravado) trabalham o conteúdo. */
    eventos: number;
    /**
     * Progresso do discente escolhido (null sem discente), pela mesma regra da
     * situação gravada: eventos que valem para ele e quantos têm o diário dele.
     */
    progresso?: { feitos: number; total: number } | null;
    competencias: Competencia[];
}

export interface EmentaPlano {
    id: number;
    /** Nível de complexidade: a posição da ementa na unidade, conforme o currículo (1 = primeira). */
    nivel: number;
    titulo: string;
    descricao: string;
    situacao: Situacao;
    noplano: boolean;
    /** Quantos eventos distintos do plano (gravado) trabalham a ementa. */
    eventos: number;
    conteudos: ConteudoPlano[];
}

export interface Avaliacao {
    id: number;
    title: string;
    sigla: string;
    avaliacaotipoid: number;
    ementaids: number[];
    quizids: number[];
    notas?: number;
}

export interface VinculoAvaliacoes {
    id: number;
    curriculoid: number;
    curriculo: string;
    unidadeid: number;
    unidade: string;
    unidadesigla: string;
    ementas: { id: number; title: string }[];
    quizzes: { id: number; name: string; courseid: number; cursonome: string }[];
    avaliacoes: Avaliacao[];
}

/** Conclusão de uma competência num escopo (curso inteiro ou esta unidade). */
export interface ConclusaoCompetencia {
    /** Conteúdos curriculares (distintos) que desenvolvem a competência. */
    conteudos: number;
    /** Concluídos pelo discente escolhido (null na média da turma). */
    concluidos: number | null;
    /** Percentual concluído (null sem conteúdo com a competência). */
    percentual: number | null;
}

export interface CompetenciaPerfil {
    id: number;
    titulo: string;
    sigla: string;
    descricao: string;
    curso: ConclusaoCompetencia;
    unidade: ConclusaoCompetencia;
}

/** Perfil por competências do curso acadêmico (vínculo do curso). */
export interface PerfilCompetencias {
    id: number;
    titulo: string;
    sigla: string;
    descricao: string;
    competencias: CompetenciaPerfil[];
}

export interface Plano {
    curso: { id: number; editor: boolean; discente: boolean };
    /** Perfis por competências do curso, com a conclusão de cada competência. */
    perfis?: PerfilCompetencias[];
    unidade: {
        id: number;
        titulo: string;
        sigla: string;
        tipo: string;
        /** Nome da modalidade da unidade didática (Disciplina, Projeto didático...). */
        modalidade?: string;
        /** Currículos do curso que trazem a unidade. */
        curriculoids?: number[];
        modulo: string;
        periodo: string;
        cargahoraria: number;
        situacao: Situacao;
    };
    discenteid: number;
    discentes: { id: number; nome: string }[];
    topicos: Topico[];
    /** Eventos reprogramados para esta unidade que nenhum tópico dela trabalha. */
    reprogramados?: EventoTopico[];
    eventos: EventoProgramacao[];
    metodologias: { id: number; titulo: string; sigla: string }[];
    ementas: EmentaPlano[];
    avaliacoes: { vinculos: VinculoAvaliacoes[]; tipos: { id: number; title: string }[] };
    podeeditar: boolean;
    /** Edição do cronograma (tópicos e avaliações): com o bloqueio ligado, só a gestão. */
    podeeditarcronograma?: boolean;
    /** A Edição do cronograma está bloqueada para o docente neste curso × unidade. */
    edicaobloqueada?: boolean;
    /** Legendas da modalidade Fatos observados (só para quem edita a unidade). */
    fatos?: { id: number; titulo: string; sigla: string }[];
    /** Eventos da programação que contêm cada avaliação do vínculo (avaliacaoid => lista de eventos). */
    avaliacaoeventos?: Record<number, {
        eventoid: number;
        nome: string;
        data: number;
        datacalendario?: string;
        starttime: string;
        endtime: string;
        agenda: string;
    }[]>;
}

/**
 * Chave do dia (meia-noite local) do dia de um evento da programação.
 *
 * O evento guarda o dia como timestamp do site; o calendário compara chaves de
 * meia-noite local, então a data passa pelo calendário do navegador antes de
 * virar chave (§6: fuso do site ≠ fuso do navegador).
 */
export function diaDoEvento(evento: { data: number; datacalendario?: string }): number {
    // A data do calendário vem no fuso do site; o timestamp, lido no fuso do
    // navegador, cairia no dia anterior (00:00 de Londres = 21:00 em Brasília).
    return chaveDoDia(evento.datacalendario || isoNoFusoSite(evento.data));
}

/** Rótulo do evento: data, horário, nome e agenda. */
export function rotuloEvento(evento: EventoProgramacao | undefined): string {
    if (!evento) {
        return 'Instrução que saiu da programação';
    }
    const data = evento.data ? dataDoCalendario(evento.datacalendario, evento.data) : SEM_DATA;
    return `${data} · ${evento.starttime}–${evento.endtime} · ${evento.nome}${evento.agenda ? ` (${evento.agenda})` : ''}`;
}

/** Nome com a sigla entre parênteses, quando houver. */
export function comSigla(titulo: string, sigla: string): string {
    return sigla ? `${titulo} (${sigla})` : titulo;
}

/**
 * "da <modalidade da unidade didática>" (Disciplina, Atividade complementar...), com
 * "do" nas modalidades masculinas (Estágio supervisionado, Projeto didático). Sem
 * modalidade: "da unidade didática". Usado nos títulos do Cronograma de aprendizagem.
 */
export function daModalidade(modalidade: string | undefined): string {
    const nome = (modalidade ?? '').trim();
    if (!nome) return 'da unidade didática';
    return `${/^(estágio|projeto)/i.test(nome) ? 'do' : 'da'} ${nome}`;
}
