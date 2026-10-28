export type TipoCadastro = 'grupo' | 'turma' | 'subturma';

/**
 * Entidades com arquivo de exemplo, exportação e upload em massa (uma por etapa
 * do drawer). As cinco de `tipo_uc` a `elemento` são as etapas de unidade
 * curricular e as de `curriculo` a `curso_vinculo`, as do currículo, dos cursos
 * e da lista de presença, na gestão curricular.
 */
export type EntidadeCsv =
    | TipoCadastro
    | 'tipo' | 'modelo' | 'enquete' | 'ocupacao' | 'setor' | 'acao' | 'vinculo'
    | 'tipo_uc' | 'unidade' | 'ementa' | 'tipo_conteudo' | 'elemento'
    | 'fluxo_tipo' | 'informe_modelo' | 'informe_modelo_texto' | 'informe'
    | 'quadro' | 'especialidade' | 'certificacao'
    | 'competencia_tipo' | 'competencia' | 'perfil'
    | 'funcao_cognitiva_tipo' | 'funcao_cognitiva'
    | 'perfil_ocupacional' | 'contexto'
    | 'agenda_tipo' | 'agenda' | 'horario_modelo' | 'programacao'
    | 'publicacao_modelo' | 'publicacao'
    | 'curriculo_modulo_tipo' | 'curriculo_periodo_tipo' | 'curriculo' | 'curriculo_vinculo'
    | 'curriculo_prerequisito' | 'curriculo_avaliacao_tipo' | 'curriculo_avaliacao'
    | 'curso_tipo' | 'curso' | 'projeto' | 'curso_vinculo'
    | 'lista_presenca_tipo' | 'lista_presenca_motivo' | 'lista_presenca'
    // Diário de instrução: a etapa Fato observado tem as legendas e a etapa Diário
    // tem o registro entregue ao fluxo.
    | 'legenda' | 'diario'
    // Metodologia didática: cadastro único, com o passo a passo em HTML.
    | 'metodologia';

/**
 * Curso do Moodle vinculado à unidade curricular (dropdown da neuroaprendizagem
 * e demais telas que escolhem o curso vinculado).
 */
export interface CursoMoodleNeuro {
    id: number;
    fullname: string;
    shortname: string;
}

/** Atividade escolhida (quiz ou lesson) com o nome resolvido pelo backend. */
export interface AtividadeNeuro {
    id: number;
    nome: string;
}

/**
 * Atividades para a neuroaprendizagem: a unidade curricular, o curso do Moodle
 * vinculado a ela e os quizzes/lessons escolhidos (§16).
 */
export interface RegistroNeuroAtividade {
    id: number;
    unidadecurricularid: number;
    unidadenome: string;
    unidadecodigo: string;
    courseid: number;
    cursonome: string;
    cursoshortname: string;
    quizids: number[];
    lessonids: number[];
    quizzes: AtividadeNeuro[];
    lessons: AtividadeNeuro[];
    timecreated: number;
    timemodified: number;
}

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

/** Subturma com os usuários do snapshot, usada nos destinatários da enquete. */
export interface SubturmaOpcao extends Opcao {
    userids: number[];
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

export type EntidadeEstrutura =
    | 'setor' | 'ocupacao' | 'acao' | 'perfil_ocupacional' | 'contexto';

/** Setor, ocupação ou ação da estrutura organizacional. */
export interface ItemEstrutura {
    id: number;
    name: string;
    code: string;
    /** Sigla do setor, ocupação ou ação, opcional e com até 8 caracteres. */
    sigla?: string;
    description: string;
    timecreated?: number;
    timemodified?: number;
}

/** Registro em edição na estrutura: o formulário recebe a entidade e o item completo. */
export type RegistroEstrutura = { entidade: EntidadeEstrutura; item: ItemEstrutura };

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
    ocupacaoids?: number[];
    setorids?: number[];
    ocupacoes?: string[];
    setores?: string[];
    /** Perfil ocupacional: a ocupação do perfil. */
    ocupacaoid?: number;
    ocupacaonome?: string;
    competencias?: string[];
    certificacoes?: string[];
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

/**
 * Entidades do fluxo de enquetes (etapas Modelo e Enquete).
 *
 * A enquete não tem tipo próprio: o modelo escolhe um **tipo de fluxo** e a
 * etapa Tipo de enquete foi removida.
 */
export type EntidadeEnquete = 'modelo' | 'enquete';

/** Entidades do fluxo de informes (etapas Tipo de fluxo e Informe). */
export type EntidadeInforme = 'tipo' | 'modelo' | 'informe';

/** Item de um modelo de check-list do informe (cadastro reutilizável). */
export interface ItemChecklistModelo {
    ordem: number;
    texto: string;
}

/** Item da check-list gravada no informe (snapshot do modelo). */
export interface ItemChecklistInforme {
    ordem: number;
    texto: string;
    cumprido: boolean;
}

/** Etapas do cadastro de legendas: o tipo de legenda (TLEQ) e a legenda (LEGD). */
export type EntidadeLegenda = 'tipo' | 'legenda';

/** Tipo de legenda ou legenda cadastrada. */
export interface RegistroLegenda {
    id: number;
    entidade: EntidadeLegenda;
    name: string;
    code: string;
    /** Sigla da legenda; o tipo de legenda não tem o campo. */
    sigla?: string;
    description: string;
    /** Legenda: tipo de legenda a que pertence. */
    tipoid?: number;
    tiponome?: string;
    timecreated?: number;
    timemodified?: number;
}

/** Área de texto de um modelo de informe (nome do campo do formulário). */
/**
 * Tipo do campo do informe: `texto` é a textarea (várias linhas) e `input` a
 * linha única, como na escolha do tipo de pergunta do modelo de enquete.
 */
export type TipoCampoInforme = 'texto' | 'input';

export interface AreaModeloInforme {
    ordem: number;
    nome: string;
    /** Ausente nos modelos antigos: sem tipo, o campo é `texto`. */
    tipo?: TipoCampoInforme;
}

/**
 * Modelo de informe (MINF + 4 dígitos): o tipo de fluxo e os campos do
 * formulário (cada um como textarea ou input).
 */
export interface ModeloInforme {
    id: number;
    name: string;
    description: string;
    code: string;
    areas: AreaModeloInforme[];
    /** Tipo de fluxo do modelo: define a fila de tarefas do informe. */
    tipoid?: number;
    tiponome?: string;
    timecreated?: number;
    timemodified?: number;
}

/** Campo do modelo já preenchido no informe (snapshot gravado). */
export interface CampoInforme {
    ordem: number;
    nome: string;
    /** Tipo copiado do modelo: define input ou textarea na tela do informe. */
    tipo?: TipoCampoInforme;
    valor: string;
}

/** Modelo de check-list do informe (MCLS + 4 dígitos). */
export interface ModeloChecklistInforme {
    id: number;
    entidade: 'modelo';
    name: string;
    code: string;
    description: string;
    itens: ItemChecklistModelo[];
    timecreated?: number;
    timemodified?: number;
}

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

/** Perfil ocupacional (POCU + 4 dígitos): a ocupação com as competências e as
 * certificações esperadas. */
export interface PerfilOcupacional {
    id: number;
    entidade: 'perfil_ocupacional';
    name: string;
    code: string;
    /** Sigla do perfil ocupacional (até 8 caracteres), opcional. */
    sigla: string;
    description: string;
    ocupacaoid: number;
    /** Nome da ocupação resolvido pelo backend. */
    ocupacaonome: string;
    competenciaids: number[];
    competencias: string[];
    certificacaoids: number[];
    certificacoes: string[];
    timecreated: number;
    timemodified: number;
}

/** Contexto ocupacional (CXEP + 4 dígitos), com as ocupações e as competências escolhidas. */
export interface ContextoEmprego {
    id: number;
    entidade: 'contexto';
    name: string;
    code: string;
    /** Sigla do contexto ocupacional (até 8 caracteres), opcional. */
    sigla: string;
    description: string;
    ocupacaoids: number[];
    ocupacoes: string[];
    competenciaids: number[];
    competencias: string[];
    timecreated: number;
    timemodified: number;
}

/** Registro em edição no fluxo de estrutura: o formulário recebe o que a lista traz. */
export type RegistroPerfilOcupacional = PerfilOcupacional;
export type RegistroContexto = ContextoEmprego;

/** Entidades do fluxo de especialidades (etapas Quadro e Especialidade). */
export type EntidadeEspecialidade = 'quadro' | 'especialidade' | 'certificacao';

/** Quadro de serviços acadêmicos: nome, código editável e descrição. */
export interface ItemQuadro {
    id: number;
    name: string;
    code: string;
    /** Sigla do quadro, opcional e com até 8 caracteres. */
    sigla?: string;
    description: string;
    timecreated?: number;
    timemodified?: number;
}

/** Especialidade ligada a um ou mais quadros, na forma devolvida pela API. */
export interface ItemEspecialidade extends ItemQuadro {
    quadroids: number[];
    quadros: string[];
}

/**
 * Certificação de serviços acadêmicos: nome, sigla, código e descrição.
 *
 * Os campos são os mesmos do quadro, por isso o mesmo formulário e a mesma
 * linha de lista servem às duas etapas.
 */
export type ItemCertificacao = ItemQuadro;

/** Registro em edição no fluxo de especialidades: o formulário recebe a entidade e o item completo. */
export type RegistroEspecialidade =
    | { entidade: 'quadro'; item: ItemQuadro }
    | { entidade: 'especialidade'; item: ItemEspecialidade }
    | { entidade: 'certificacao'; item: ItemCertificacao };

/** Resposta de especialidade_detalhar para o drawer somente leitura. */
export interface DetalheEspecialidade {
    id: number;
    entidade: EntidadeEspecialidade;
    name: string;
    code: string;
    sigla?: string;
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
    pagina?: number;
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
 * Detalhe de modelo ou enquete. Reúne os campos das duas entidades porque o
 * mesmo drawer e o mesmo formulário servem às duas etapas.
 */
export interface DetalheEnquete {
    id: number;
    entidade: EntidadeEnquete;
    name: string;
    code: string;
    description?: string;
    perguntas?: PerguntaModelo[];
    /** Tipo de fluxo do modelo (define a fila da enquete) e o nome dele. */
    tipoid?: number;
    tiponome?: string;
    modeloid?: number;
    tipo?: string;
    modelo?: string;
    groupids?: number[];
    grupos?: string[];
    /** Subturmas escolhidas no encaminhamento e os nomes delas. */
    subturmaids?: number[];
    subturmas?: string[];
    /** Lista final de destinatários (subturmas com remoções e adições). */
    userids?: number[];
    usuarios?: { id: number; nome: string; email: string }[];
    datainicio?: number;
    datafim?: number;
    anonima?: number;
    timecreated?: number;
    timemodified?: number;
    /** Informe: modelo escolhido e check-list do snapshot. */
    informemodeloid?: number;
    modelonome?: string;
    checklist?: ItemChecklistInforme[];
    /** Informe: modelo de áreas de texto e o snapshot preenchido. */
    informemodelotextoid?: number;
    modelotextonome?: string;
    campos?: CampoInforme[];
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
    /** Modelo de check-list escolhido no encaminhamento; 0 = informe sem check-list. */
    informemodeloid: number;
    modelonome: string;
    /** Modelo de informe (áreas de texto) escolhido; 0 = informe sem áreas. */
    informemodelotextoid?: number;
    modelotextonome?: string;
    /** Snapshot das áreas com o valor preenchido. */
    campos?: CampoInforme[];
    /** Snapshot dos itens do modelo, com o estado marcado em cada um. */
    checklist: ItemChecklistInforme[];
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

/**
 * Etapas do fluxo de publicações: Modelo e Publicação.
 *
 * A publicação não tem tipo próprio: o modelo escolhe um **tipo de fluxo** (o
 * mesmo tipo dos informes) e é ele que define a fila de tarefas.
 */
export type EntidadePublicacao = 'modelo' | 'publicacao';

/** Tipo de campo configurável no modelo de publicação. */
export type TipoCampoPublicacao = 'acoes' | 'usuarios' | 'ocupacoes' | 'unidades' | 'data';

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

/**
 * Tipo de fluxo (TIFM + 4 dígitos), com a fila de tarefas.
 *
 * É o tipo escolhido pelo modelo de publicação; a etapa dele não existe no
 * fluxo de publicações.
 */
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

/** Modelo de publicação (MPBL + 4 dígitos), sempre ligado a um tipo de fluxo. */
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
    /** Modelo de check-list escolhido e o snapshot dos itens (§11). */
    informemodeloid?: number;
    checklistmodelonome?: string;
    checklist?: ItemChecklistInforme[];
}

/** Registro de qualquer uma das etapas do fluxo de publicações. */
export type RegistroPublicacao = ModeloPublicacao | Publicacao;

/** Resposta de publicacao_detalhar para o drawer somente leitura. */
export interface DetalhePublicacao {
    id: number;
    entidade: EntidadePublicacao;
    name: string;
    code?: string;
    description?: string;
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
    /** Modelo de check-list escolhido e o snapshot dos itens (§11). */
    informemodeloid?: number;
    checklistmodelonome?: string;
    checklist?: ItemChecklistInforme[];
    arquivado?: boolean;
    arquivadaem?: number;
    timecreated?: number;
    timemodified?: number;
}

/**
 * Etapas do fluxo de listas de presença: motivo e lista.
 *
 * A lista de presença não tem tipo próprio: o tipo é um **tipo de fluxo**,
 * escolhido no formulário da lista, e a etapa Tipo saiu da tela.
 */
export type EntidadeListaPresenca = 'motivo' | 'lista';

/**
 * Tipo de fluxo (TIFM), com a fila de tarefas.
 *
 * Usado pelos fluxos que não têm tipo próprio: a enquete (pelo modelo), a
 * publicação (pelo modelo) e a lista de presença (no próprio formulário).
 */
export interface TipoFluxo {
    id: number;
    entidade: 'tipo';
    name: string;
    code: string;
    description?: string;
    /** Modalidades que o tipo atende (enquete, informe, publicacao, lista_presenca, diario). */
    modalidades?: string[];
    tarefas?: TarefaEnquete[];
    timecreated?: number;
    timemodified?: number;
}

/** Motivo de ausência (MTLP), criado a partir de uma legenda (LEGD). */
export interface MotivoListaPresenca {
    id: number;
    entidade: 'motivo';
    name: string;
    sigla: string;
    code: string;
    description: string;
    /** Legenda que originou o motivo; 0 = cadastro manual anterior a esta etapa. */
    legendaid?: number;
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

/**
 * Etapas do fluxo do diário de instrução: os fatos observados (as legendas do
 * tipo de legenda escolhido) e o diário montado.
 */
/** Metodologia didática (MTDD): cadastro simples com o passo a passo em HTML. */
export interface Metodologia {
    id: number;
    name: string;
    code: string;
    sigla: string;
    description: string;
    /** Passo a passo da metodologia, em HTML (mostrado com prévia na tela). */
    passos: string;
    timecreated?: number;
    timemodified?: number;
}

export type EntidadeDiario = 'fato' | 'diario';

/** Fato observado do diário, copiado da legenda escolhida. */
export interface DiarioFato {
    id: number;
    /** Legenda que originou o fato. */
    legendaid: number;
    tipolegendaid: number;
    name: string;
    sigla: string;
    code: string;
}

/** Estudante do diário, com a observação e os fatos observados dele. */
export interface DiarioAluno {
    userid: number;
    nome: string;
    email: string;
    observacao: string;
    /** Ids das legendas marcadas como fato observado do estudante. */
    fatolegendaids: number[];
}

/** Diário de instrução encaminhado, como sai em Cadastrados. */
export interface DiarioResumo {
    id: number;
    code: string;
    name: string;
    description: string;
    tipoid: number;
    tiponome: string;
    cursoid: number;
    cursonome: string;
    estudantes: number;
    arquivado: boolean;
    timecreated: number;
    etapaatual?: EtapaEnquete | null;
}

/** Diário completo para o detalhe somente leitura. */
export interface DetalheDiario extends DiarioResumo {
    arquivadaem: number;
    fatos: DiarioFato[];
    alunos: DiarioAluno[];
    etapas?: EtapaEnquete[];
    etapaatual?: EtapaEnquete | null;
}

/** Alvo do detalhe somente leitura, elevado ao App para sobreviver ao fechamento do drawer esquerdo. */
export type DadosDetalhe = {
    tipo?: TipoCadastro;
    entidade?: EntidadeEstrutura;
    enquete?: EntidadeEnquete;
    /** Tipo de fluxo: detalhe somente leitura da fila e do histórico. */
    informe?: EntidadeInforme;
    /** Quadro ou especialidade: detalhe somente leitura da descrição e dos quadros. */
    especialidade?: EntidadeEspecialidade;
    /** Tipo, competência ou perfil: detalhe somente leitura de competências e perfis. */
    competencia?: EntidadeCompetencia;
    /** Tipo de agenda, agenda, modelo de horário ou programação. */
    programacao?: EntidadeProgramacao;
    /** Tipo, modelo ou publicação do fluxo de publicações. */
    publicacao?: EntidadePublicacao;
    /** Tipo, motivo ou lista do fluxo de listas de presença. */
    listapresenca?: EntidadeListaPresenca;
    registro: { id: number; name?: string; usuario?: string };
};
