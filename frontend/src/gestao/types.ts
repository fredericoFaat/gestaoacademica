export type TipoCadastro = 'grupo' | 'turma' | 'subturma';

/**
 * Entidades com arquivo de exemplo, exportação e upload em massa (uma por etapa
 * do drawer). As quatro de `unidade` a `elemento` são as etapas de unidade
 * curricular e as de `curriculo` a `curso_vinculo`, as do currículo, dos cursos
 * e da lista de presença, na gestão curricular.
 */
export type EntidadeCsv =
    | TipoCadastro
    | 'tipo' | 'modalidade' | 'enquete' | 'ocupacao' | 'setor' | 'acao' | 'vinculo'
    | 'unidade' | 'ementa' | 'elemento'
    | 'fluxo_tipo' | 'informe_modalidade' | 'informe_modalidade_texto' | 'informe'
    | 'quadro' | 'especialidade' | 'certificacao'
    | 'competencia' | 'perfil' | 'funcao_cognitiva'
    | 'perfil_ocupacional' | 'contexto'
    | 'agenda' | 'horario_modalidade' | 'programacao'
    | 'publicacao_modalidade' | 'publicacao'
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
 * Curso do Moodle vinculado à unidade didática (dropdown da neuroaprendizagem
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
 * Atividades para a neuroaprendizagem: a unidade didática, o curso do Moodle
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
 * Entidades do fluxo de enquetes (etapas Modalidade e Enquete).
 *
 * A enquete não tem tipo próprio: a modalidade escolhe uma **modalidade de fluxo** e a
 * etapa Tipo de enquete foi removida.
 */
export type EntidadeEnquete = 'modalidade' | 'enquete';

/** Entidades do fluxo de informes (etapas Modalidade de fluxo e Informe). */
export type EntidadeInforme = 'tipo' | 'modalidade' | 'informe';

/** Item de uma modalidade de check-list do informe (cadastro reutilizável). */
export interface ItemChecklistModalidade {
    ordem: number;
    texto: string;
}

/** Item da check-list gravada no informe (snapshot da modalidade). */
export interface ItemChecklistInforme {
    ordem: number;
    texto: string;
    cumprido: boolean;
}

/** Etapa do cadastro de legendas: a legenda (Legenda_). */
export type EntidadeLegenda = 'legenda';

/** Legenda cadastrada: vira motivo de ausência e/ou fato observado. */
export interface RegistroLegenda {
    id: number;
    entidade: EntidadeLegenda;
    name: string;
    code: string;
    /** Sigla opcional, usada como rótulo curto no diário. */
    sigla: string;
    description: string;
    /** Marcações de uso: motivo de ausência e fato observado. */
    motivoausencia: boolean;
    fatoobservado: boolean;
    timecreated?: number;
    timemodified?: number;
}

/** Área de texto de uma modalidade de informe (nome do campo do formulário). */
/**
 * Tipo do campo do informe: `texto` é a textarea (várias linhas) e `input` a
 * linha única, como na escolha do tipo de pergunta da modalidade de enquete.
 */
export type TipoCampoInforme = 'texto' | 'input';

export interface AreaModalidadeInforme {
    ordem: number;
    nome: string;
    /** Ausente nas modalidades antigos: sem tipo, o campo é `texto`. */
    tipo?: TipoCampoInforme;
}

/**
 * Modalidade de informe (MINF + 4 dígitos): a modalidade de fluxo e os campos do
 * formulário (cada um como textarea ou input).
 */
export interface ModalidadeInforme {
    id: number;
    name: string;
    description: string;
    code: string;
    areas: AreaModalidadeInforme[];
    /** Modalidade de fluxo da modalidade: define a fila de tarefas do informe. */
    tipoid?: number;
    tiponome?: string;
    /** Fila herdada da modalidade de fluxo, com o responsável de cada tarefa. */
    tarefas?: TarefaEnquete[];
    timecreated?: number;
    timemodified?: number;
}

/** Campo da modalidade já preenchido no informe (snapshot gravado). */
export interface CampoInforme {
    ordem: number;
    nome: string;
    /** Tipo copiado da modalidade: define input ou textarea na tela do informe. */
    tipo?: TipoCampoInforme;
    valor: string;
}

/** Modalidade de check-list do informe (Modalidade_de_check-list_ + 4 dígitos). */
export interface ModalidadeChecklistInforme {
    id: number;
    entidade: 'modalidade';
    name: string;
    code: string;
    description: string;
    itens: ItemChecklistModalidade[];
    timecreated?: number;
    timemodified?: number;
}

/** Etapas do fluxo de competências, perfis e funções cognitivas. */
export type EntidadeCompetencia =
    | 'competencia' | 'perfil' | 'funcao_cognitiva';

/** Competência (Competência_ + 4 dígitos): o próprio código a identifica. */
export interface Competencia {
    id: number;
    entidade: 'competencia';
    name: string;
    code: string;
    /** Sigla da competência (até 8 caracteres), opcional. */
    sigla: string;
    description: string;
    timecreated: number;
    timemodified: number;
}

/** Perfil (Perfil_de_egresso_ + 4 dígitos), com as competências escolhidas no multiselect. */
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

/** Função cognitiva (Função_cognitiva__ + 4 dígitos): o próprio código a identifica. */
export interface FuncaoCognitiva {
    id: number;
    entidade: 'funcao_cognitiva';
    name: string;
    code: string;
    description: string;
    /** Sigla curta da função (até 8 caracteres), opcional. */
    sigla: string;
    timecreated: number;
    timemodified: number;
}

/** Registro de qualquer uma das etapas de competências, perfis e funções cognitivas. */
export type RegistroCompetencia = Competencia | Perfil | FuncaoCognitiva;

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

/** Perfil ocupacional (Perfil_ocupacional_ + 4 dígitos): a ocupação com as competências e as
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

/** Pergunta de uma modalidade de enquete, na ordem gravada pelo backend. */
export interface PerguntaModalidade {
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
 * Detalhe de modalidade ou enquete. Reúne os campos das duas entidades porque o
 * mesmo drawer e o mesmo formulário servem às duas etapas.
 */
export interface DetalheEnquete {
    id: number;
    entidade: EntidadeEnquete;
    name: string;
    code: string;
    description?: string;
    perguntas?: PerguntaModalidade[];
    /** Modalidade de fluxo da modalidade (define a fila da enquete) e o nome dele. */
    tipoid?: number;
    tiponome?: string;
    modalidadeid?: number;
    tipo?: string;
    modalidade?: string;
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
    /** Informe: modalidade escolhida e check-list do snapshot. */
    informemodalidadeid?: number;
    modalidadenome?: string;
    checklist?: ItemChecklistInforme[];
    /** Informe: modalidade de áreas de texto e o snapshot preenchido. */
    informemodalidadetextoid?: number;
    modalidadetextonome?: string;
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
    /** Modalidade de check-list escolhida no encaminhamento; 0 = informe sem check-list. */
    informemodalidadeid: number;
    modalidadenome: string;
    /** Modalidade de informe (áreas de texto) escolhido; 0 = informe sem áreas. */
    informemodalidadetextoid?: number;
    modalidadetextonome?: string;
    /** Snapshot das áreas com o valor preenchido. */
    campos?: CampoInforme[];
    /** Snapshot dos itens da modalidade, com o estado marcado em cada um. */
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

/** Entidades do fluxo de programação (etapas Agenda, Modalidade e Programação). */
export type EntidadeProgramacao = 'agenda' | 'modalidade' | 'programacao';

/** Agenda ("Agenda" + 4 dígitos), identificada pelo próprio código. */
export interface Agenda {
    id: number;
    entidade: 'agenda';
    name: string;
    code: string;
    description: string;
    /** Curso do Moodle da agenda (0 = sem curso). */
    courseid: number;
    cursonome: string;
    timecreated: number;
    timemodified: number;
}

/** Evento de uma modalidade de horário: nome e faixa de horário. */
export interface HorarioModalidadeEvento {
    id: number;
    name: string;
    starttime: string;
    endtime: string;
    sortorder?: number;
}

/** Modalidade de horário ("Modalidade de horário" + 4 dígitos), com os eventos do dia. */
export interface HorarioModalidade {
    id: number;
    entidade: 'modalidade';
    name: string;
    code: string;
    description: string;
    eventos: HorarioModalidadeEvento[];
    timecreated: number;
    timemodified: number;
}

/** Evento de um dia programado, com as unidades didáticas escolhidas. */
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

/** Programação de uma agenda com uma modalidade de horários. */
export interface Programacao {
    id: number;
    entidade: 'programacao';
    /** Nome derivado da agenda, usado nas listas e no detalhe. */
    name: string;
    agendaid: number;
    agendanome: string;
    agendacode: string;
    modalidadeid: number;
    modalidadenome: string;
    modalidadecode: string;
    totaldias: number;
    timecreated: number;
    timemodified: number;
}

/** Registro de qualquer uma das etapas do fluxo de programação. */
export type RegistroProgramacao = Agenda | HorarioModalidade | Programacao;

/** Resposta de programacao_detalhar para o drawer somente leitura. */
export interface DetalheProgramacao {
    id: number;
    entidade: EntidadeProgramacao;
    name: string;
    code?: string;
    description?: string;
    eventos?: HorarioModalidadeEvento[];
    /** Curso da agenda, no detalhe de agenda. */
    courseid?: number;
    cursonome?: string;
    tipoid?: number;
    tiponome?: string;
    tipocode?: string;
    agendaid?: number;
    agendanome?: string;
    agendacode?: string;
    modalidadeid?: number;
    modalidadenome?: string;
    modalidadecode?: string;
    totaldias?: number;
    dias?: ProgramacaoDia[];
    timecreated?: number;
    timemodified?: number;
}

/**
 * Etapas do fluxo de publicações: Modalidade e Publicação.
 *
 * A publicação não tem tipo próprio: a modalidade escolhe uma **modalidade de fluxo** (o
 * mesmo tipo dos informes) e é ele que define a fila de tarefas.
 */
export type EntidadePublicacao = 'modalidade' | 'publicacao';

/** Tipo de campo configurável na modalidade de publicação. */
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
 * Modalidade de fluxo ("Modalidade de fluxo " + 4 dígitos), com a fila de tarefas.
 *
 * É o tipo escolhido pela modalidade de publicação; a etapa dele não existe no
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

/** Modalidade de publicação (Modalidade_de_publicação_ + 4 dígitos), sempre ligado a uma modalidade de fluxo. */
export interface ModalidadePublicacao {
    id: number;
    entidade: 'modalidade';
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

/** Publicação encaminhada ao fluxo, com modalidade, tipo e etapa atual. */
export interface Publicacao {
    id: number;
    entidade: 'publicacao';
    code: string;
    name: string;
    description: string;
    modalidadeid: number;
    modalidadenome: string;
    modalidadecode?: string;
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
    /** Modalidade de check-list escolhida e o snapshot dos itens (§11). */
    informemodalidadeid?: number;
    checklistmodalidadenome?: string;
    checklist?: ItemChecklistInforme[];
}

/** Registro de qualquer uma das etapas do fluxo de publicações. */
export type RegistroPublicacao = ModalidadePublicacao | Publicacao;

/** Resposta de publicacao_detalhar para o drawer somente leitura. */
export interface DetalhePublicacao {
    id: number;
    entidade: EntidadePublicacao;
    name: string;
    code?: string;
    description?: string;
    tipoid?: number;
    tiponome?: string;
    modalidadeid?: number;
    modalidadenome?: string;
    modalidadecode?: string;
    /** Template e slots da modalidade. */
    template?: string;
    slots?: SlotPublicacao[];
    /** Texto renderizado e valores do post. */
    texto?: string;
    valores?: Record<string, unknown>;
    /** Slots formatados da publicação. */
    campos?: CampoPublicacao[];
    /** Modalidade de check-list escolhida e o snapshot dos itens (§11). */
    informemodalidadeid?: number;
    checklistmodalidadenome?: string;
    checklist?: ItemChecklistInforme[];
    arquivado?: boolean;
    arquivadaem?: number;
    timecreated?: number;
    timemodified?: number;
}

/**
 * Etapas do fluxo de listas de presença: motivo e lista.
 *
 * A lista de presença não tem tipo próprio: o tipo é uma **modalidade de fluxo**,
 * escolhido no formulário da lista, e a etapa Tipo saiu da tela.
 */
export type EntidadeListaPresenca = 'motivo' | 'lista';

/**
 * Modalidade de fluxo ("Modalidade de fluxo " + 4 dígitos), com a fila de tarefas.
 *
 * Usado pelos fluxos que não têm tipo próprio: a enquete (pela modalidade), a
 * publicação (pela modalidade) e a lista de presença (no próprio formulário).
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

/** Motivo de ausência (MTLP), criado a partir de uma legenda (Legenda_). */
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
    /** Unidades com publicação do usuário como docente em vigor (habilita a seleção). */
    unidadesdocente: number[];
    /** Nome das unidades didáticas do evento (o que a tela mostra). */
    unidades?: string[];
    courseids: number[];
    cursos?: string[];
    /** O evento tem unidade com publicação docente em vigor: só então é selecionável. */
    selecionavel?: boolean;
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
    name: string;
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
 * Etapas do fluxo do diário de instrução: os fatos observados (as legendas
 * marcadas como fato observado) e o diário montado.
 */
/** Metodologia didática (Metodologia_): cadastro simples com o passo a passo em HTML. */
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
    /** 0 = catálogo da etapa; > 0 = snapshot do diário. */
    listaid?: number;
    name: string;
    sigla: string;
    code: string;
    timecreated?: number;
    timemodified?: number;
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
    /** Eventos da programação escolhidos no calendário (a aula registrada). */
    eventos: ListaPresencaEvento[];
    alunos: DiarioAluno[];
    etapas?: EtapaEnquete[];
    etapaatual?: EtapaEnquete | null;
}

/** Alvo do detalhe somente leitura, elevado ao App para sobreviver ao fechamento do drawer esquerdo. */
export type DadosDetalhe = {
    tipo?: TipoCadastro;
    entidade?: EntidadeEstrutura;
    enquete?: EntidadeEnquete;
    /** Modalidade de fluxo: detalhe somente leitura da fila e do histórico. */
    informe?: EntidadeInforme;
    /** Quadro ou especialidade: detalhe somente leitura da descrição e dos quadros. */
    especialidade?: EntidadeEspecialidade;
    /** Tipo, competência ou perfil: detalhe somente leitura de competências e perfis. */
    competencia?: EntidadeCompetencia;
    /** Agenda, modalidade de horário ou programação. */
    programacao?: EntidadeProgramacao;
    /** Tipo, modalidade ou publicação do fluxo de publicações. */
    publicacao?: EntidadePublicacao;
    /** Tipo, motivo ou lista do fluxo de listas de presença. */
    listapresenca?: EntidadeListaPresenca;
    registro: { id: number; name?: string; usuario?: string };
};
