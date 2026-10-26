export type TipoCadastro = 'grupo' | 'turma' | 'subturma';

/**
 * Entidades com arquivo de exemplo, exportação e upload em massa (uma por etapa
 * do drawer). As quatro últimas são as etapas do currículo, na gestão curricular.
 */
export type EntidadeCsv =
    | TipoCadastro
    | 'tipo' | 'modelo' | 'enquete' | 'cargo' | 'setor' | 'vinculo'
    | 'tipo_uc' | 'unidade' | 'ementa' | 'tipo_conteudo' | 'elemento'
    | 'informe_tipo' | 'informe'
    | 'quadro' | 'especialidade'
    | 'competencia_tipo' | 'competencia' | 'perfil'
    | 'funcao_cognitiva_tipo' | 'funcao_cognitiva'
    | 'funcao' | 'contexto'
    | 'agenda_tipo' | 'agenda' | 'horario_modelo' | 'programacao'
    | 'publicacao_tipo' | 'publicacao_modelo' | 'publicacao';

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
    /** Sigla do cadastro, opcional e com até 8 caracteres. */
    sigla?: string;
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
    /** Sigla do setor/cargo, opcional e com até 8 caracteres. */
    sigla?: string;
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
    sigla?: string;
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

/** Etapas do fluxo de competências, perfis e funções cognitivas. */
export type EntidadeCompetencia =
    | 'tipo' | 'competencia' | 'perfil'
    | 'funcao_cognitiva_tipo' | 'funcao_cognitiva';

/** Tipo de competência (TCMP + 4 dígitos). */
export interface TipoCompetencia {
    id: number;
    entidade: 'tipo';
    name: string;
    code: string;
    description: string;
    timecreated: number;
    timemodified: number;
}

/** Competência (COMP + 4 dígitos), ligada a um único tipo. */
export interface Competencia {
    id: number;
    entidade: 'competencia';
    name: string;
    code: string;
    /** Sigla da competência (até 8 caracteres), opcional. */
    sigla: string;
    description: string;
    tipoid: number;
    tiponome: string;
    timecreated: number;
    timemodified: number;
}

/** Perfil (PEFL + 4 dígitos), com as competências escolhidas no multiselect. */
export interface Perfil {
    id: number;
    entidade: 'perfil';
    name: string;
    code: string;
    /** Sigla do perfil (até 8 caracteres), opcional. */
    sigla: string;
    description: string;
    competenciaids: number[];
    competencias: string[];
    timecreated: number;
    timemodified: number;
}

/** Tipo de função cognitiva (TFCG + 4 dígitos). */
export interface FuncaoCognitivaTipo {
    id: number;
    entidade: 'funcao_cognitiva_tipo';
    name: string;
    code: string;
    description: string;
    timecreated: number;
    timemodified: number;
}

/** Função cognitiva (FCOG + 4 dígitos), ligada a um único tipo de função. */
export interface FuncaoCognitiva {
    id: number;
    entidade: 'funcao_cognitiva';
    name: string;
    code: string;
    description: string;
    tipoid: number;
    tiponome: string;
    /** Sigla curta da função (até 8 caracteres), opcional. */
    sigla: string;
    timecreated: number;
    timemodified: number;
}

/** Registro de qualquer uma das etapas de competências, perfis e funções cognitivas. */
export type RegistroCompetencia =
    | TipoCompetencia | Competencia | Perfil
    | FuncaoCognitivaTipo | FuncaoCognitiva;

/** Resposta de competencia_detalhar para o drawer somente leitura. */
export interface DetalheCompetencia {
    id: number;
    entidade: EntidadeCompetencia;
    name: string;
    code: string;
    description?: string;
    tiponome?: string;
    /** Sigla da função cognitiva, quando a etapa tem o campo. */
    sigla?: string;
    competenciaids?: number[];
    competencias?: string[];
    timecreated?: number;
    timemodified?: number;
}

/** Etapas do fluxo de funções e contextos. */
export type EntidadeFuncao = 'funcao' | 'contexto';

/** Função operacional (FOOP + 4 dígitos), com as especialidades escolhidas. */
export interface FuncaoOperacional {
    id: number;
    entidade: 'funcao';
    name: string;
    code: string;
    /** Sigla da função operacional (até 8 caracteres), opcional. */
    sigla: string;
    description: string;
    especialidadeids: number[];
    especialidades: string[];
    timecreated: number;
    timemodified: number;
}

/** Contexto de emprego (CXEP + 4 dígitos), com as funções e as competências escolhidas. */
export interface ContextoEmprego {
    id: number;
    entidade: 'contexto';
    name: string;
    code: string;
    /** Sigla do contexto de emprego (até 8 caracteres), opcional. */
    sigla: string;
    description: string;
    funcaoids: number[];
    funcoes: string[];
    competenciaids: number[];
    competencias: string[];
    timecreated: number;
    timemodified: number;
}

/** Registro de qualquer uma das etapas de funções e contextos. */
export type RegistroFuncao = FuncaoOperacional | ContextoEmprego;

/** Resposta de funcao_detalhar para o drawer somente leitura. */
export interface DetalheFuncao {
    id: number;
    entidade: EntidadeFuncao;
    name: string;
    code: string;
    sigla?: string;
    description?: string;
    especialidadeids?: number[];
    especialidades?: string[];
    funcaoids?: number[];
    funcoes?: string[];
    competenciaids?: number[];
    competencias?: string[];
    timecreated?: number;
    timemodified?: number;
}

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

/**
 * Tarefa em edição no formulário do tipo (informe, publicação ou lista de presença).
 * `userid` 0 significa responsável ainda não escolhido.
 */
export type TarefaFila = Pick<TarefaEnquete, 'tipo' | 'userid'>;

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

/**
 * Informe na lista de Cadastrados (Gestão de serviços › Novo informe).
 *
 * O tipo vem como nome (`tipo`) e id (`tipoid`): a edição precisa dos dois —
 * o nome para exibir, o id para o formulário saber o que está gravado.
 */
export interface InformeResumo {
    id: number;
    code: string;
    name: string;
    description: string;
    tipoid: number;
    tipo: string;
    arquivado: boolean;
    timecreated: number;
    etapaatual: { ordem: number; tipo: 'analise' | 'arquivamento'; usuario: string } | null;
    arquivo: { nome: string; tamanho: number; url: string } | null;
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

/** Entidades do fluxo de programação (etapas Tipo de agenda, Agenda, Modelo e Programação). */
export type EntidadeProgramacao = 'tipo' | 'agenda' | 'modelo' | 'programacao';

/** Tipo de agenda (TAGD + 4 dígitos). */
export interface TipoAgenda {
    id: number;
    entidade: 'tipo';
    name: string;
    code: string;
    description: string;
    timecreated: number;
    timemodified: number;
}

/** Agenda (AGDA + 4 dígitos), sempre ligada a um tipo de agenda. */
export interface Agenda {
    id: number;
    entidade: 'agenda';
    name: string;
    code: string;
    description: string;
    tipoid: number;
    tiponome: string;
    tipocode: string;
    timecreated: number;
    timemodified: number;
}

/** Evento de um modelo de horário: nome e faixa de horário. */
export interface HorarioModeloEvento {
    id: number;
    name: string;
    starttime: string;
    endtime: string;
    sortorder?: number;
}

/** Modelo de horário (MHRO + 4 dígitos), com os eventos do dia. */
export interface HorarioModelo {
    id: number;
    entidade: 'modelo';
    name: string;
    code: string;
    description: string;
    eventos: HorarioModeloEvento[];
    timecreated: number;
    timemodified: number;
}

/** Evento de um dia programado, com as unidades curriculares escolhidas. */
export interface ProgramacaoEvento {
    id: number;
    name: string;
    starttime: string;
    endtime: string;
    unidadeids: number[];
    unidades: string[];
    sortorder?: number;
}

/** Evento real do calendário do Moodle, exibido como referência na programação. */
export interface EventoMoodleProgramacao {
    id: number;
    name: string;
    description: string;
    timestart: number;
    duration: number;
    courseid: number;
    coursename: string;
    eventtype: string;
    groupid: number;
}

/** Dia de uma programação, com os eventos replicados ou criados no dia. */
export interface ProgramacaoDia {
    id: number;
    data: number;
    dataformatada: string;
    eventos: ProgramacaoEvento[];
}

/** Programação de uma agenda com um modelo de horários. */
export interface Programacao {
    id: number;
    entidade: 'programacao';
    /** Nome derivado da agenda, usado nas listas e no detalhe. */
    name: string;
    agendaid: number;
    agendanome: string;
    agendacode: string;
    modeloid: number;
    modelonome: string;
    modelocode: string;
    totaldias: number;
    timecreated: number;
    timemodified: number;
}

/** Registro de qualquer uma das etapas do fluxo de programação. */
export type RegistroProgramacao = TipoAgenda | Agenda | HorarioModelo | Programacao;

/** Resposta de programacao_detalhar para o drawer somente leitura. */
export interface DetalheProgramacao {
    id: number;
    entidade: EntidadeProgramacao;
    name: string;
    code?: string;
    description?: string;
    eventos?: HorarioModeloEvento[];
    tipoid?: number;
    tiponome?: string;
    tipocode?: string;
    agendaid?: number;
    agendanome?: string;
    agendacode?: string;
    modeloid?: number;
    modelonome?: string;
    modelocode?: string;
    totaldias?: number;
    dias?: ProgramacaoDia[];
    timecreated?: number;
    timemodified?: number;
}

/** Etapas do fluxo de publicações: Tipo, Modelo e Publicação. */
export type EntidadePublicacao = 'tipo' | 'modelo' | 'publicacao';

/** Tipo de campo configurável no modelo de publicação. */
export type TipoCampoPublicacao = 'texto' | 'usuarios' | 'cargos' | 'unidades' | 'data';

/** Slot tipado do template de publicação (token {{...}} e tipo). */
export interface SlotPublicacao {
    token: string;
    tipo: TipoCampoPublicacao;
}

/** Campo formatado de um post (detalhes e telas de análise/arquivo). */
export interface CampoPublicacao {
    indice: number;
    tipo: TipoCampoPublicacao;
    rotulo: string;
    /** Valor já formatado para exibição. */
    valor?: string;
}

/** Tipo de publicação (TPBL + 4 dígitos), com a fila de tarefas do fluxo. */
export interface TipoPublicacao {
    id: number;
    entidade: 'tipo';
    name: string;
    code: string;
    description: string;
    tarefas?: TarefaEnquete[];
    timecreated?: number;
    timemodified?: number;
}

/** Modelo de publicação (MPBL + 4 dígitos), sempre ligado a um tipo de publicação. */
export interface ModeloPublicacao {
    id: number;
    entidade: 'modelo';
    name: string;
    code: string;
    description: string;
    tipoid: number;
    tiponome: string;
    template: string;
    slots: SlotPublicacao[];
    timecreated?: number;
    timemodified?: number;
}

/** Publicação encaminhada ao fluxo, com modelo, tipo e etapa atual. */
export interface Publicacao {
    id: number;
    entidade: 'publicacao';
    code: string;
    name: string;
    description: string;
    modeloid: number;
    modelonome: string;
    modelocode?: string;
    tipoid?: number;
    tipo?: string;
    arquivado?: boolean;
    arquivadaem?: number;
    timecreated?: number;
    etapaatual?: EtapaEnquete | null;
    /** Texto já renderizado do post. */
    texto?: string;
    /** Valores normalizados por token. */
    valores?: Record<string, unknown>;
    campos?: CampoPublicacao[];
}

/** Registro de qualquer uma das etapas do fluxo de publicações. */
export type RegistroPublicacao = TipoPublicacao | ModeloPublicacao | Publicacao;

/** Resposta de publicacao_detalhar para o drawer somente leitura. */
export interface DetalhePublicacao {
    id: number;
    entidade: EntidadePublicacao;
    name: string;
    code?: string;
    description?: string;
    /** Fila de tarefas do tipo, na ordem do fluxo. */
    tarefas?: TarefaEnquete[];
    /** Quantas publicações já foram encaminhadas com este tipo. */
    publicacoes?: number;
    tipoid?: number;
    tiponome?: string;
    modeloid?: number;
    modelonome?: string;
    modelocode?: string;
    /** Template e slots do modelo. */
    template?: string;
    slots?: SlotPublicacao[];
    /** Texto renderizado e valores do post. */
    texto?: string;
    valores?: Record<string, unknown>;
    /** Slots formatados da publicação. */
    campos?: CampoPublicacao[];
    arquivado?: boolean;
    arquivadaem?: number;
    timecreated?: number;
    timemodified?: number;
}

/** Etapas do fluxo de listas de presença: tipo, motivo e lista. */
export type EntidadeListaPresenca = 'tipo' | 'motivo' | 'lista';

/** Tipo de lista de presença (TLPR), com tempo limite e fila de tarefas. */
export interface TipoListaPresenca {
    id: number;
    entidade: 'tipo';
    name: string;
    code: string;
    description: string;
    tempolimite: number;
    tarefas?: TarefaEnquete[];
    timecreated?: number;
    timemodified?: number;
}

/** Motivo de ausência (MTLP). */
export interface MotivoListaPresenca {
    id: number;
    entidade: 'motivo';
    name: string;
    sigla: string;
    code: string;
    description: string;
    timecreated?: number;
    timemodified?: number;
}

/** Evento da programação exibido no calendário da lista. */
export interface ListaPresencaEventoMoodle {
    id: number;
    name: string;
    data: number;
    starttime: string;
    endtime: string;
    agendaid: number;
    agendanome: string;
    unidadeids: number[];
    unidadesdocente: number[];
    /** Nome das unidades curriculares da docência em vigor (o que a tela mostra). */
    unidades?: string[];
    courseids: number[];
    cursos?: string[];
}

/** Evento já gravado na lista de presença. */
export interface ListaPresencaEvento {
    id: number;
    eventoid: number;
    data: number;
    nome: string;
    starttime: string;
    endtime: string;
    unidadeids: number[];
    courseids: number[];
}

/** Presença de um estudante na lista. */
export interface ListaPresencaAluno {
    id: number;
    userid: number;
    nome: string;
    email: string;
    presenca: 'P' | 'A';
    motivoid: number;
    motivo: string;
}

/** Lista de presença encaminhada, como sai em Cadastrados. */
export interface ListaPresencaResumo {
    id: number;
    enqueteid: number;
    entidade: 'lista';
    name: string;
    code: string;
    description: string;
    tipoid: number;
    tiponome?: string;
    projetoid: number;
    projetonome: string;
    cursoid: number;
    cursonome: string;
    estudantes: number;
    observacoes: string;
    arquivado: boolean;
    timecreated: number;
    etapaatual?: EtapaEnquete | null;
}

/** Lista completa para detalhe, Análise, Arquivo e Caixa. */
export interface DetalheListaPresenca extends ListaPresencaResumo {
    arquivadaem?: number;
    tempolimite: number;
    projetocode?: string;
    /** Campos exclusivos do motivo de ausência. */
    sigla?: string;
    /** Fila do tipo. */
    tarefas?: TarefaEnquete[];
    eventos: ListaPresencaEvento[];
    alunos: ListaPresencaAluno[];
    etapas?: EtapaEnquete[];
    etapaatual?: EtapaEnquete | null;
    /** Só no retorno de lista_presenca_obter: o usuário pode informar os motivos. */
    pode_motivos?: boolean;
    /** Motivos disponíveis, no retorno de lista_presenca_obter (sem exigir `view`). */
    motivos?: MotivoListaPresenca[];
    timemodified?: number;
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
    /** Tipo, competência ou perfil: detalhe somente leitura de competências e perfis. */
    competencia?: EntidadeCompetencia;
    /** Função operacional ou contexto de emprego. */
    funcao?: EntidadeFuncao;
    /** Tipo de agenda, agenda, modelo de horário ou programação. */
    programacao?: EntidadeProgramacao;
    /** Tipo, modelo ou publicação do fluxo de publicações. */
    publicacao?: EntidadePublicacao;
    /** Tipo, motivo ou lista do fluxo de listas de presença. */
    listapresenca?: EntidadeListaPresenca;
    registro: { id: number; name?: string; usuario?: string };
};
