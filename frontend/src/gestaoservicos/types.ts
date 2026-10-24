export type TipoCadastro = 'grupo' | 'turma' | 'subturma';

/** Entidades com arquivo de exemplo, exportação e upload em massa (uma por etapa do drawer). */
export type EntidadeCsv = TipoCadastro | 'tipo' | 'modelo' | 'enquete' | 'cargo' | 'setor' | 'vinculo';

export interface Usuario {
    id: number;
    nome: string;
    email: string;
}

export interface Coorte {
    id: number;
    nome: string;
    idnumber: string;
}

export interface Opcao {
    id: number;
    nome: string;
}

export interface Registro {
    id: number;
    name: string;
    code: string;
    description: string;
}

/** Registro completo para edição, com os vínculos decodificados pelo backend. */
export interface DetalheRegistro extends Registro {
    userids?: number[];
    cohortids?: number[];
    groupids?: number[];
    turmaids?: number[];
    coortes?: DetalheCoorte[];
    usuarios?: { id: number; nome: string; email: string }[];
}

/** Coorte do grupo no detalhe, com membros vindos de uma consulta única no backend. */
export interface DetalheCoorte {
    id: number;
    nome: string;
    idnumber: string;
    total: number;
    usuarios: { id: number; nome: string; email: string }[];
}

export type EntidadeEstrutura = 'setor' | 'cargo' | 'vinculo';

/** Setor/cargo da estrutura organizacional. */
export interface ItemEstrutura {
    id: number;
    name: string;
    code: string;
    description: string;
    timecreated?: number;
    timemodified?: number;
}

/** Vínculo usuário-cargo-setor, com ids e nomes resolvidos pelo backend. */
export interface VinculoEstrutura {
    id: number;
    userid: number;
    usuario: string;
    email?: string;
    cargoids: number[];
    setorids: number[];
    cargos: string[];
    setores: string[];
    timecreated?: number;
    timemodified?: number;
}

/** Registro em edição na estrutura: o formulário recebe a entidade e o item completo. */
export type RegistroEstrutura =
    | { entidade: 'setor' | 'cargo'; item: ItemEstrutura }
    | { entidade: 'vinculo'; vinculo: VinculoEstrutura };

/** Resposta de estrutura_detalhar para o drawer somente leitura. */
export interface DetalheEstrutura {
    id: number;
    entidade: EntidadeEstrutura;
    name?: string;
    code?: string;
    description?: string;
    usuario?: string;
    email?: string;
    cargoids?: number[];
    setorids?: number[];
    cargos?: string[];
    setores?: string[];
    timecreated?: number;
    timemodified?: number;
}

/** Linha da trilha de auditoria, encadeada por SHA-256 (§10). */
export interface Auditoria {
    id: number;
    action: string;
    entity: string;
    itemid: number;
    description: string;
    timecreated: number;
    hash: string;
    hashanterior: string;
    usuario: string;
}

/** Entidades do fluxo de enquetes (etapas Tipo, Modelo e Enquete). */
export type EntidadeEnquete = 'tipo' | 'modelo' | 'enquete';

/** Entidades do fluxo de informes (etapas Tipo de informe e Informe). */
export type EntidadeInforme = 'tipo' | 'informe';

/** Entidades do fluxo de especialidades (etapas Quadro e Especialidade). */
export type EntidadeEspecialidade = 'quadro' | 'especialidade';

/** Quadro de serviços acadêmicos: nome, código editável e descrição. */
export interface ItemQuadro {
    id: number;
    name: string;
    code: string;
    description: string;
    timecreated?: number;
    timemodified?: number;
}

/** Especialidade ligada a um ou mais quadros, na forma devolvida pela API. */
export interface ItemEspecialidade extends ItemQuadro {
    quadroids: number[];
    quadros: string[];
}

/** Registro em edição no fluxo de especialidades: o formulário recebe a entidade e o item completo. */
export type RegistroEspecialidade =
    | { entidade: 'quadro'; item: ItemQuadro }
    | { entidade: 'especialidade'; item: ItemEspecialidade };

/** Resposta de especialidade_detalhar para o drawer somente leitura. */
export interface DetalheEspecialidade {
    id: number;
    entidade: EntidadeEspecialidade;
    name: string;
    code: string;
    description?: string;
    quadroids?: number[];
    quadros?: string[];
    timecreated?: number;
    timemodified?: number;
}

/** Pergunta de um modelo de enquete, na ordem gravada pelo backend. */
export interface PerguntaModelo {
    ordem?: number;
    tipo: string;
    enunciado: string;
    alternativas: string[];
}

/** Tarefa do fluxo de um tipo de enquete: análise (em ordem) ou arquivamento (por último). */
export interface TarefaEnquete {
    id?: number;
    ordem?: number;
    tipo: 'analise' | 'arquivamento';
    userid: number;
    usuario?: string;
}

/** Etapa do fluxo de uma enquete (snapshot das tarefas do tipo). */
export interface EtapaEnquete {
    id: number;
    ordem: number;
    tipo: 'analise' | 'arquivamento';
    userid: number;
    usuario: string;
    situacao: 'pendente' | 'concluida';
    timeconcluida: number;
}

/**
 * Detalhe de tipo, modelo ou enquete. Reúne os campos das três entidades porque
 * o mesmo drawer e o mesmo formulário servem às três etapas.
 */
export interface DetalheEnquete {
    id: number;
    entidade: EntidadeEnquete;
    name: string;
    code: string;
    description?: string;
    /** Fila de tarefas do tipo, na ordem do fluxo. */
    tarefas?: TarefaEnquete[];
    /** Quantas enquetes já foram encaminhadas com este tipo. */
    enquetes?: number;
    perguntas?: PerguntaModelo[];
    tipoid?: number;
    modeloid?: number;
    tipo?: string;
    modelo?: string;
    groupids?: number[];
    grupos?: string[];
    /** Destinatários da enquete (usuários dos grupos), com nome e e-mail. */
    usuarios?: { id: number; nome: string; email: string }[];
    datainicio?: number;
    datafim?: number;
    anonima?: number;
    timecreated?: number;
    timemodified?: number;
    /** Snapshot do fluxo da enquete, na ordem das etapas (mapa do fluxo). */
    etapas?: EtapaEnquete[];
    /** Etapa pendente de menor ordem: a que está com a vez. */
    etapaatual?: EtapaEnquete | null;
    /** Nome de quem criou a enquete (usermodified resolvido pelo backend). */
    criadopor?: string;
}

export interface DadosGrupo {
    name: string;
    code: string;
    description: string;
    userids: number[];
    cohortids: number[];
}

export interface DadosTurma {
    name: string;
    code: string;
    description: string;
    groupids: number[];
    userids: number[];
}

export interface DadosSubturma {
    name: string;
    code: string;
    description: string;
    turmaids: number[];
    userids: number[];
}

/** Alvo do detalhe somente leitura, elevado ao App para sobreviver ao fechamento do drawer esquerdo. */
export type DadosDetalhe = {
    tipo?: TipoCadastro;
    entidade?: EntidadeEstrutura;
    enquete?: EntidadeEnquete;
    /** Tipo de informe: detalhe somente leitura da fila e do histórico. */
    informe?: EntidadeInforme;
    /** Quadro ou especialidade: detalhe somente leitura da descrição e dos quadros. */
    especialidade?: EntidadeEspecialidade;
    registro: { id: number; name?: string; usuario?: string };
};
