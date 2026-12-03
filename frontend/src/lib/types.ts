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
    | 'contexto'
    | 'agenda' | 'horario_modalidade' | 'programacao'
    | 'publicacao_modalidade' | 'publicacao'
    | 'curriculo_modulo_tipo' | 'curriculo_periodo_tipo' | 'curriculo_campo'
    | 'curriculo' | 'curriculo_vinculo'
    | 'curriculo_prerequisito' | 'curriculo_avaliacao_tipo' | 'curriculo_avaliacao'
    | 'curso_tipo' | 'curso' | 'projeto' | 'curso_vinculo'
    | 'lista_presenca'
    // Legenda, importada no atalho da modalidade de fluxo, check-list e legenda.
    | 'legenda'
    // Diário de rotina: curso acadêmico e os registros.
    | 'rotina'
    // Modalidade de diário de rotina: modalidade de fluxo, check-list e perfis.
    | 'rotina_modalidade'
    // Modalidade de lista de presença: o mesmo cadastro da de rotina.
    | 'lista_modalidade'
    // Metodologia didática: cadastro único, com o passo a passo em HTML.
    | 'metodologia'
    // Modalidade de competência: cadastro de apoio das competências.
    | 'competencia_modalidade'
    // Configuração cognitiva: arquétipo de perfil com as funções cognitivas e os pesos.
    | 'configuracao_cognitiva'
    // Característica social: avaliada pelas perguntas de escala dos formulários do tipo Enquete.
    | 'caracteristica_social'
    // Perfil social: arquétipo com as características sociais e os pesos.
    | 'perfil_social'
    // Designação: a designação do docente por unidade didática, com a vigência.
    | 'docencia'
    // Livro de notas: uma linha por nota, no contexto do vínculo do curso.
    | 'livro_notas';

export interface Usuario {
    id: number;
    nome: string;
    /**
     * Só vem no detalhe da gestão: a busca de pessoas dos seletores não devolve
     * e-mail (GA-03).
     */
    email?: string;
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
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    name: string;
    title: string;
    /** Descrição opcional do cadastro. */
    description?: string;
    /** Sigla do cadastro, opcional e com até 8 caracteres. */
    sigla?: string;
    /** Relações do cadastro resolvidas pelo backend: usuários e o vínculo do tipo. */
    usuarios?: string[];
    coortes?: string[];
    grupos?: string[];
    turmas?: string[];
}

/** Registro completo para edição, com os vínculos decodificados pelo backend. */
export interface DetalheRegistro extends Omit<Registro, 'usuarios' | 'coortes'> {
    userids?: number[];
    cohortids?: number[];
    groupids?: number[];
    turmaids?: number[];
    /** Títulos dos grupos e das turmas do vínculo (o id fica só no CSV). */
    grupos?: string[];
    turmas?: string[];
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
    | 'setor' | 'ocupacao' | 'acao' | 'contexto';

/** Setor, ocupação ou ação da estrutura organizacional. */
export interface ItemEstrutura {
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    name: string;
    title: string;
    /** Descrição opcional do setor ou da ocupação. */
    description?: string;
    /** Sigla do setor, ocupação ou ação, opcional e com até 8 caracteres. */
    sigla?: string;
    /** Ocupação: certificações e perfis por competências escolhidos. */
    certificacaoids?: number[];
    certificacoes?: string[];
    perfilids?: number[];
    perfis?: string[];
    timecreated?: number;
    timemodified?: number;
}

/** Registro em edição na estrutura: o formulário recebe a entidade e o item completo. */
export type RegistroEstrutura = { entidade: EntidadeEstrutura; item: ItemEstrutura };

/** Resposta de estrutura_detalhar para o drawer somente leitura. */
export interface DetalheEstrutura {
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    entidade: EntidadeEstrutura;
    name?: string;
    title?: string;
    sigla?: string;
    description?: string;
    usuario?: string;
    email?: string;
    ocupacaoids?: number[];
    setorids?: number[];
    ocupacoes?: string[];
    setores?: string[];
    competencias?: string[];
    certificacoes?: string[];
    /** Ocupação: certificações e perfis por competências dela. */
    certificacaoids?: number[];
    perfilids?: number[];
    perfis?: string[];
    timecreated?: number;
    timemodified?: number;
}

/** Linha da trilha de auditoria, encadeada por SHA-256 (§10). */
export interface Auditoria {
    id: number;
    action: string;
    /** Texto do registro da trilha (§10): a auditoria mantém a descrição. */
    description: string;
    entity: string;
    itemid: number;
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
/**
 * Marcação de um participante num item da check-list do informe: quem
 * encaminhou e cada analista do fluxo têm a própria (§11).
 */
export interface MarcaChecklist {
    userid: number;
    nome: string;
    /** "Encaminhou", "Analista" ou os dois. */
    papel: string;
    marcado: boolean;
    /** A marcação é do usuário da sessão (o único que ele pode alterar). */
    propria: boolean;
}

export interface ItemChecklistInforme {
    ordem: number;
    texto: string;
    /** Feito: no informe, todas as marcações conferidas; no aviso, a marcação única. */
    cumprido: boolean;
    /** Informe: uma marcação por participante. Vazio no aviso (marcação única). */
    marcas?: MarcaChecklist[];
    /** Quando a marcação do item mudou (0 = nunca), para o selo "Nova" (§11). */
    alteradoem?: number;
}

/** Etapa do cadastro de legendas: a legenda (Legenda_). */
export type EntidadeLegenda = 'legenda';

/** Legenda cadastrada: vira motivo de ausência e/ou fato observado. */
/** Modalidade de legenda (Modalidade_de_legenda_): agrupa as legendas. */
export interface CategoriaLegenda {
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    entidade?: 'legenda_categoria';
    name: string;
    title: string;
    codigo: string;
    description?: string;
    sigla: string;
    /** Categoria fixa: motivoausencia, fatoobservado, acpessoais, acprofissionais ou vazio. */
    tipo: string;
    /** Acontecimentos pessoais/profissionais: só em modalidade de formulário com informações pessoais. */
    restrita?: boolean;
    timecreated?: number;
    timemodified?: number;
}

export interface RegistroLegenda {
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    entidade: EntidadeLegenda;
    name: string;
    title: string;
    /** Descrição opcional do cadastro. */
    description?: string;
    /** Sigla opcional, usada como rótulo curto no diário. */
    sigla: string;
    /** Modalidade da legenda (obrigatória no cadastro novo). */
    categoriaid?: number;
    categoria?: string;
    categoriatipo?: string;
    /** Legenda de categoria restrita: fora do "todas as modalidades" do campo. */
    categoriarestrita?: boolean;
    /** Marcações de uso: motivo de ausência e fato observado. */
    /** Serviços que usam a legenda: lista_presenca, diario, informe, acompanhamento_discente e acompanhamento_docente. */
    servicos: string[];
    timecreated?: number;
    timemodified?: number;
}

/**
 * Tipo do campo do informe: `texto` é a textarea, `input` a linha de texto livre,
 * `numero` só aceita números, `arquivo` é o upload, `data` é a data e `legenda` é
 * a lista suspensa com as legendas marcadas para o serviço Informe.
 */
export type TipoCampoInforme = 'texto' | 'input' | 'numero' | 'arquivo' | 'data' | 'legenda' | 'curricular'
    // Só nascem das perguntas da modalidade do tipo Enquete (escolha e rótulo).
    | 'alternativas5' | 'escala10' | 'likert5' | 'rotulo';

/** Tipo da modalidade de formulário: grade de campos ou páginas de perguntas. */
export type NaturezaModalidadeInforme = 'formulario' | 'enquete';

/** Campo de uma coluna da modalidade de informe. */
export interface CampoModalidadeInforme {
    ordem: number;
    rotulo: string;
    tipo: TipoCampoInforme;
    /**
     * Quem preenche: quem encaminha o informe (padrão) ou o usuário que acompanha o
     * fluxo. Só vale com a modalidade de fluxo "Fora do fluxo".
     */
    responsavel?: 'encaminhador' | 'acompanhante';
    /** Categoria que o campo de legenda herda (0 = todas as categorias de informe). */
    categoriaid?: number;
    /** Campo de legenda: permite escolher várias legendas no Novo formulário. */
    multipla?: boolean;
    /** Alternativas do campo de escolha (perguntas da modalidade Enquete). */
    alternativas?: string[];
    /** Avaliados opcionais da pergunta (ids e nomes resolvidos). */
    avaliadoids?: number[];
    avaliados?: { id: number; nome: string }[];
}

/** Coluna da modalidade de informe, com os campos na ordem. */
export interface ColunaModalidadeInforme {
    ordem: number;
    titulo: string;
    /** Linha da grade (linha → colunas → campos); ausente nas modalidades antigas = 1. */
    linha?: number;
    campos: CampoModalidadeInforme[];
}

/** Área (campo) de uma modalidade de informe, na lista plana derivada das colunas. */
export interface AreaModalidadeInforme {
    ordem: number;
    nome: string;
    /** Ausente nas modalidades antigas: sem tipo, o campo é `texto`. */
    tipo?: TipoCampoInforme;
    /** Coluna do campo; vazia nas modalidades anteriores às colunas. */
    coluna?: string;
    /** Linha da coluna do campo; ausente nas modalidades anteriores às linhas = 1. */
    linha?: number;
    /** Quem preenche o campo (só com a modalidade de fluxo "Fora do fluxo"). */
    responsavel?: 'encaminhador' | 'acompanhante';
    /** Categoria que o campo de legenda herda (0 = todas as categorias de informe). */
    categoriaid?: number;
    /** Campo de legenda: permite escolher várias legendas no Novo formulário. */
    multipla?: boolean;
}

/**
 * Modalidade de informe (MINF + 4 dígitos): a modalidade de fluxo e os campos do
 * formulário (cada um como textarea ou input).
 */
export interface ModalidadeInforme {
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    name: string;
    title: string;
    /** Tipo: formulário (grade de campos) ou enquete (páginas e perguntas). */
    natureza?: NaturezaModalidadeInforme;
    /** Perguntas da modalidade do tipo Enquete (vazia no Formulário). */
    perguntas?: {
        pagina?: number;
        tipo: string;
        enunciado: string;
        alternativas?: string[];
        /** O que a pergunta de escala avalia (opcional). */
        relacao?: { tipo: TipoRelacaoPergunta; id: number } | null;
        /** Usuários avaliados na pergunta (metadado opcional). */
        avaliadoids?: number[];
        avaliados?: { id: number; nome: string }[];
        /** Metadados curriculares relacionados à pergunta (cursoids, unidadeids, ementaids, conteudoids). */
        curriculares?: Partial<Record<'cursoids' | 'unidadeids' | 'ementaids' | 'conteudoids' | 'competenciaids', number[]>>;
    }[];
    /** Peso da modalidade (tipo Enquete) como instrumento na consolidação das notas. */
    pesoinstrumento?: number;
    /** Colunas da tela; vazia nas modalidades antigas (vale a lista `areas`). */
    colunas?: ColunaModalidadeInforme[];
    areas: AreaModalidadeInforme[];
    /** Modalidade de fluxo da modalidade: define a fila de tarefas do informe. */
    tipoid?: number;
    tiponome?: string;
    /** Perfis que podem selecionar a modalidade na escolha; vazio = todos os perfis (§11). */
    perfis?: string[];
    /**
     * Informações pessoais (só "Fora do fluxo" e tipo Formulário): o conteúdo dos
     * formulários fica só com o acompanhante e os perfis da modalidade (§11).
     */
    pessoal?: boolean;
    /** Fila herdada da modalidade de fluxo, com o responsável de cada tarefa. */
    tarefas?: TarefaEnquete[];
    /** Modalidade de check-list herdada pelo formulário (0 = sem check-list). */
    informemodalidadeid?: number;
    checklistnome?: string;
    checklistitens?: { ordem: number; texto: string }[];
    timecreated?: number;
    timemodified?: number;
}

/**
 * Resposta de informe_modalidade_texto_detalhar: a modalidade de informe no
 * drawer somente leitura, com os perfis que a veem na escolha.
 */
export interface DetalheModalidadeInforme extends ModalidadeInforme {
    entidade: 'modalidade';
}

/** Campo da modalidade já preenchido no informe (snapshot gravado). */
export interface CampoInforme {
    ordem: number;
    /** Coluna do campo no snapshot, para agrupar as telas de leitura. */
    coluna?: string;
    /** Linha da coluna no snapshot (ausente nos informes anteriores às linhas = 1). */
    linha?: number;
    nome: string;
    /** Tipo copiado da modalidade: define o controle na tela do informe. */
    tipo?: TipoCampoInforme;
    /** Quem preenche o campo (snapshot da modalidade). */
    responsavel?: 'encaminhador' | 'acompanhante';
    /** Categoria herdada pelo campo de legenda (0 = todas as categorias de informe). */
    categoriaid?: number;
    /** Campo de legenda: permite escolher várias legendas no Novo formulário. */
    multipla?: boolean;
    /** Legenda de seleção múltipla: os títulos e as siglas escolhidos. */
    valores?: string[];
    siglas?: string[];
    /** Nome de quem preencheu o campo (quem encaminhou ou o acompanhante). */
    preenchidopor?: string;
    valor: string;
    /** Alternativas do campo de escolha (perguntas da modalidade Enquete). */
    alternativas?: string[];
    /** Ids escolhidos no campo `curricular` (o `valor` é o texto legível). */
    curricular?: { unidadeids: number[]; ementaids: number[]; conteudoids: number[] };
    /** Upload do campo (só no tipo `arquivo`, quando houver arquivo). */
    arquivo?: { nome: string; tamanho: number; url: string } | null;
    /** Quando o acompanhante mudou o campo (0 = nunca), para o selo "Nova" (§11). */
    alteradoem?: number;
    /** Informação acrescentada por reenvio: o id dela (os campos da modalidade não têm). */
    reenvioid?: number;
}

/** Modalidade de check-list do informe (Modalidade_de_check-list_ + 4 dígitos). */
export interface ModalidadeChecklistInforme {
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    entidade: 'modalidade';
    name: string;
    title: string;
    /** Descrição opcional do cadastro. */
    description?: string;
    itens: ItemChecklistModalidade[];
    timecreated?: number;
    timemodified?: number;
}

/** Etapas do fluxo de competências, perfis e funções cognitivas. */
export type EntidadeCompetencia =
    | 'competencia' | 'perfil' | 'funcao_cognitiva';

/** Competência (Competência_ + 4 dígitos): o próprio código a identifica. */
export interface Competencia {
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    entidade: 'competencia';
    name: string;
    title: string;
    /** Descrição opcional do cadastro. */
    description?: string;
    /** Sigla da competência (até 8 caracteres), opcional. */
    sigla: string;
    /** Modalidades de competência ligadas à competência (cadastro de apoio). */
    modalidadeids?: number[];
    modalidades?: string[];
    timecreated: number;
    timemodified: number;
}

/** Perfil (Perfil_de_egresso_ + 4 dígitos), com as competências escolhidas no multiselect. */
export interface Perfil {
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    entidade: 'perfil';
    name: string;
    title: string;
    /** Descrição opcional do cadastro. */
    description?: string;
    /** Sigla do perfil (até 8 caracteres), opcional. */
    sigla: string;
    competenciaids: number[];
    competencias: string[];
    timecreated: number;
    timemodified: number;
}

/** Função cognitiva (Função_cognitiva__ + 4 dígitos): o próprio código a identifica. */
export interface FuncaoCognitiva {
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    entidade: 'funcao_cognitiva';
    name: string;
    title: string;
    /** Descrição opcional do cadastro. */
    description?: string;
    /** Sigla curta da função (até 8 caracteres), opcional. */
    sigla: string;
    /** Metodologias didáticas indicadas para desenvolver a função (orientação pedagógica). */
    metodologiaids?: number[];
    metodologias?: string[];
    timecreated: number;
    timemodified: number;
}

/** Registro de qualquer uma das etapas de competências, perfis e funções cognitivas. */
export type RegistroCompetencia = Competencia | Perfil | FuncaoCognitiva;

/** Resposta de competencia_detalhar para o drawer somente leitura. */
export interface DetalheCompetencia {
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    entidade: EntidadeCompetencia;
    name: string;
    title: string;
    description?: string;
    tiponome?: string;
    /** Sigla da função cognitiva, quando a etapa tem o campo. */
    sigla?: string;
    competenciaids?: number[];
    competencias?: string[];
    /** Modalidades de competência da competência (títulos, resolvidos no detalhe). */
    modalidades?: string[];
    timecreated?: number;
    timemodified?: number;
}

/** Contexto ocupacional (Contexto_ocupacional_ + 4 dígitos), com as ocupações e as competências escolhidas. */
export interface ContextoEmprego {
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    entidade: 'contexto';
    name: string;
    title: string;
    /** Descrição opcional do contexto ocupacional. */
    description?: string;
    /** Sigla do contexto ocupacional (até 8 caracteres), opcional. */
    sigla: string;
    ocupacaoids: number[];
    ocupacoes: string[];
    competenciaids: number[];
    competencias: string[];
    timecreated: number;
    timemodified: number;
}

/** Registro em edição no fluxo de estrutura: o formulário recebe o que a lista traz. */
export type RegistroContexto = ContextoEmprego;

/** Entidades do fluxo de especialidades (etapas Quadro e Especialidade). */
export type EntidadeEspecialidade = 'quadro' | 'especialidade' | 'certificacao';

/** Quadro de serviços acadêmicos: nome, código editável e descrição. */
export interface ItemQuadro {
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    name: string;
    title: string;
    /** Descrição opcional do cadastro. */
    description?: string;
    /** Sigla do quadro, opcional e com até 8 caracteres. */
    sigla?: string;
    timecreated?: number;
    timemodified?: number;
}

/** Especialidade ligada a um ou mais quadros, na forma devolvida pela API. */
export interface ItemEspecialidade extends ItemQuadro {
    quadroids: number[];
    quadros: string[];
    /** Ocupações relacionadas (multisseleção opcional). */
    ocupacaoids?: number[];
    ocupacoes?: string[];
}

/**
 * Certificação de serviços acadêmicos: nome, sigla, código e descrição.
 *
 * Os campos são os mesmos do quadro, por isso o mesmo formulário e a mesma
 * linha de lista servem às duas etapas.
 */
export type ItemCertificacao = ItemQuadro & {
    /** Perfis por competências da certificação (multisseleção opcional). */
    perfilids?: number[];
    perfis?: string[];
};

/** Registro em edição no fluxo de especialidades: o formulário recebe a entidade e o item completo. */
export type RegistroEspecialidade =
    | { entidade: 'quadro'; item: ItemQuadro }
    | { entidade: 'especialidade'; item: ItemEspecialidade }
    | { entidade: 'certificacao'; item: ItemCertificacao };

/** Resposta de especialidade_detalhar para o drawer somente leitura. */
export interface DetalheEspecialidade {
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    entidade: EntidadeEspecialidade;
    name: string;
    title: string;
    sigla?: string;
    description?: string;
    quadroids?: number[];
    quadros?: string[];
    ocupacaoids?: number[];
    ocupacoes?: string[];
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
 * Tarefa em edição no formulário do tipo (informe, aviso ou lista de presença).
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
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    entidade: EntidadeEnquete;
    name: string;
    title: string;
    description?: string;
    perguntas?: PerguntaModalidade[];
    /** Modalidade de fluxo da modalidade (define a fila da enquete) e o nome dele. */
    tipoid?: number;
    tiponome?: string;
    /** Perfis que podem selecionar a modalidade na escolha; vazio = todos os perfis (§11). */
    perfis?: string[];
    /** Modalidade de enquete: Título da check-list herdada (`informemodalidadeid`). */
    checklistnome?: string;
    /** Unidade didática da enquete (opcional) e o Título dela. */
    unidadeid?: number;
    unidadenome?: string;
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
    /** Informe: quantas informações foram acrescentadas durante a análise. */
    informacoes?: number;
    /** Informe: quantos reenvios foram endereçados a quem abriu o detalhe. */
    recebidas?: number;
    /** Snapshot do fluxo da enquete, na ordem das etapas (mapa do fluxo). */
    etapas?: EtapaEnquete[];
    /** Etapa pendente de menor ordem: a que está com a vez. */
    etapaatual?: EtapaEnquete | null;
    /** Nome de quem criou a enquete (usermodified resolvido pelo backend). */
    criadopor?: string;
}

/**
 * Informe na lista de Cadastrados (Gestão de serviços › Informe).
 *
 * O tipo vem como nome (`tipo`) e id (`tipoid`): a edição precisa dos dois —
 * o nome para exibir, o id para o formulário saber o que está gravado.
 */
export interface InformeResumo {
    id: number;
    title: string;
    name: string;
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
    /** Siglas das legendas escolhidas nos campos do tipo legenda. */
    legendasiglas?: string[];
    /** Snapshot dos itens da modalidade, com o estado marcado em cada um. */
    checklist: ItemChecklistInforme[];
    /** Reenvios do informe durante a análise: total e o que chegou para o usuário. */
    informacoes?: number;
    recebidas?: number;
    arquivado: boolean;
    timecreated: number;
    etapaatual: { ordem: number; tipo: 'analise' | 'arquivamento'; usuario: string } | null;
    arquivo: { nome: string; tamanho: number; url: string } | null;
    /** Informe encaminhado "Fora do fluxo": sem etapas, com um acompanhante. */
    semfluxo?: boolean;
    acompanhanteid?: number;
    acompanhante?: string;
}

export interface DadosGrupo {
    name: string;
    title: string;
    userids: number[];
    cohortids: number[];
}

export interface DadosTurma {
    name: string;
    title: string;
    groupids: number[];
    userids: number[];
}

export interface DadosSubturma {
    name: string;
    title: string;
    turmaids: number[];
    userids: number[];
}

/** Entidades do fluxo de programação (etapas Agenda, Modalidade e Programação). */
export type EntidadeProgramacao = 'agenda' | 'modalidade' | 'programacao';

/** Agenda ("Agenda" + 4 dígitos), identificada pelo próprio código. */
export interface Agenda {
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    entidade: 'agenda';
    name: string;
    title: string;
    /** Descrição opcional do cadastro. */
    description?: string;
    /** Curso do Moodle da agenda — relação antiga, preservada (0 = sem curso). */
    courseid: number;
    /** Curso acadêmico cadastrado no plugin (0 = sem curso). */
    cursoid: number;
    /** Título do curso acadêmico da agenda, com a sigla quando houver. */
    cursonome: string;
    /** Modalidade de horário da agenda: a programação herda dela os tempos. */
    modalidadeid: number;
    modalidadenome: string;
    modalidadecode: string;
    /** Minutos, a partir do início do evento, para a lista de presença selecioná-lo. */
    tempolimite?: number;
    /** Subturmas herdadas do curso escolhidas para a agenda. */
    subturmaids?: number[];
    /** Títulos das subturmas escolhidas, resolvidos pelo servidor. */
    subturmas?: string[];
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
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    entidade: 'modalidade';
    name: string;
    title: string;
    eventos: HorarioModalidadeEvento[];
    timecreated: number;
    timemodified: number;
}

/** Evento de um dia programado, com as unidades didáticas e as subturmas. */
/**
 * Reprogramação registrada por uma lista de presença num evento da programação:
 * a unidade didática para a qual a presença foi lançada.
 */
export interface Reprogramacao {
    unidadeid: number;
    unidade: string;
    /** Lista de presença (id da enquete) que registrou a reprogramação. */
    listaid: number;
    lista: string;
}

export interface ProgramacaoEvento {
    id: number;
    name: string;
    starttime: string;
    endtime: string;
    unidadeids: number[];
    unidades: string[];
    /** Curso do Moodle do evento — relação antiga, preservada (0 = sem curso). */
    courseid?: number;
    /** Curso acadêmico do plugin, de onde vem o projeto herdado (0 = sem curso). */
    cursoid?: number;
    /** Projeto pedagógico herdado do curso (0 = sem projeto). */
    projetoid?: number;
    /** Subturmas herdadas do projeto mantidas no evento. */
    subturmaids?: number[];
    /** Nomes das subturmas mantidas, resolvidos pelo servidor. */
    subturmas?: string[];
    /** Docentes com designação na unidade didática, vinculados ao evento. */
    docenteids?: number[];
    /** Nomes dos docentes vinculados, resolvidos pelo servidor. */
    docentes?: string[];
    projetonome?: string;
    sortorder?: number;
    /** Reprogramações registradas por listas de presença no evento. */
    reprogramacoes?: Reprogramacao[];
}

/** Dia de uma programação, com os eventos replicados ou criados no dia. */
export interface ProgramacaoDia {
    id: number;
    data: number;
    /** Data do dia no fuso do site (`aaaa-mm-dd`), base da chave do calendário. */
    datacalendario?: string;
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
    /** Curso do Moodle do cadastro da agenda — relação antiga (0 = sem curso). */
    agendacourseid?: number;
    /** Curso acadêmico do plugin vinculado à agenda (0 = sem curso). */
    agendacursoid?: number;
    /** Título do curso acadêmico da agenda, para desambiguar agendas homônimas. */
    agendacurso?: string;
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
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    entidade: EntidadeProgramacao;
    name: string;
    title?: string;
    description?: string;
    eventos?: HorarioModalidadeEvento[];
    /** Curso do Moodle da agenda — relação antiga, no detalhe de agenda. */
    courseid?: number;
    /** Curso acadêmico do plugin vinculado à agenda, no detalhe de agenda. */
    cursoid?: number;
    cursonome?: string;
    /** Minutos, a partir do início do evento, para a lista de presença selecioná-lo. */
    tempolimite?: number;
    /** Subturmas herdadas do curso escolhidas para a agenda. */
    subturmaids?: number[];
    /** Títulos das subturmas escolhidas, resolvidos pelo servidor. */
    subturmas?: string[];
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
 * Etapas do fluxo de avisos: Modalidade e Aviso.
 *
 * O aviso não tem tipo próprio: a modalidade escolhe uma **modalidade de fluxo** (o
 * mesmo tipo dos informes) e é ele que define a fila de tarefas.
 */
export type EntidadePublicacao = 'modalidade' | 'publicacao';

/** Tipo de campo configurável na modalidade de aviso. */
export type TipoCampoPublicacao = 'acoes' | 'usuarios' | 'ocupacoes' | 'unidades' | 'data';

/** Slot tipado do template de aviso (token {{...}} e tipo). */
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
 * É o tipo escolhido pela modalidade de aviso; a etapa dele não existe no
 * fluxo de avisos.
 */
export interface TipoPublicacao {
    id: number;
    entidade: 'tipo';
    name: string;
    title: string;
    /** "Fora do fluxo" (§11), registro cru ("0"/"1"). */
    forafluxo?: boolean | string | number;
    tarefas?: TarefaEnquete[];
    timecreated?: number;
    timemodified?: number;
}

/** Modalidade de aviso (Modalidade_de_aviso_ + 4 dígitos), sempre ligado a uma modalidade de fluxo. */
export interface ModalidadePublicacao {
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    entidade: 'modalidade';
    name: string;
    title: string;
    tipoid: number;
    tiponome: string;
    /** Modalidade de check-list herdada pelo aviso (0 = sem check-list, §11). */
    informemodalidadeid?: number;
    checklistnome?: string;
    checklistitens?: { ordem: number; texto: string }[];
    template: string;
    slots: SlotPublicacao[];
    /** Perfis que podem selecionar a modalidade na escolha; vazio = todos os perfis (§11). */
    perfis?: string[];
    timecreated?: number;
    timemodified?: number;
}

/** Aviso encaminhado ao fluxo, com modalidade, tipo e etapa atual. */
export interface Publicacao {
    id: number;
    entidade: 'publicacao';
    title: string;
    name: string;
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
    /** Perfis que veem o aviso no Avisos da Caixa (vazio = todos). */
    perfis?: string[];
    /** Modalidade de check-list escolhida e o snapshot dos itens (§11). */
    informemodalidadeid?: number;
    checklistmodalidadenome?: string;
    checklist?: ItemChecklistInforme[];
}

/** Registro de qualquer uma das etapas do fluxo de avisos. */
export type RegistroPublicacao = ModalidadePublicacao | Publicacao;

/** Resposta de publicacao_detalhar para o drawer somente leitura. */
export interface DetalhePublicacao {
    id: number;
    entidade: EntidadePublicacao;
    name: string;
    title?: string;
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
    /** Slots formatados do aviso. */
    campos?: CampoPublicacao[];
    /** Perfis que veem o aviso no Avisos da Caixa (vazio = todos). */
    perfis?: string[];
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
 * aviso (pela modalidade) e a lista de presença (no próprio formulário).
 */
export interface TipoFluxo {
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    entidade: 'tipo';
    name: string;
    title: string;
    description?: string;
    /** Modalidades que o tipo atende (informe, publicacao, lista_presenca, rotina). */
    modalidades?: string[];
    /** "Fora do fluxo" (§11): o registro encaminhado pede quem acompanha o fluxo. Chega como 0/1. */
    forafluxo?: boolean | string | number;
    tarefas?: TarefaEnquete[];
    timecreated?: number;
    timemodified?: number;
}


/** Evento da programação exibido no calendário da lista. */
export interface ListaPresencaEventoMoodle {
    id: number;
    name: string;
    data: number;
    /** Data de calendário (`aaaa-mm-dd`) do dia da programação, no fuso do site. */
    datacalendario?: string;
    starttime: string;
    endtime: string;
    agendaid: number;
    agendanome: string;
    unidadeids: number[];
    /** Diário: unidades com designação em vigor e papel de docente (habilita a seleção). */
    unidadesdocente: number[];
    /** Diário: unidades com papel de docente no curso do Moodle, com ou sem designação (opção "Sem designação vigente"). */
    unidadespapel?: number[];
    /** Diário: motivo do bloqueio — sem designação vigente ou sem papel de docente ('' quando selecionável). */
    bloqueiodocencia?: '' | 'designacao' | 'papel';
    /** Lista de presença: o usuário é discente da subturma do evento (habilita a seleção). */
    souestudante?: boolean;
    /** Quantidade de listas de presença que já registram o evento. */
    listas?: number;
    /** Diário de aprendizagem: discentes com plano gravado no evento. */
    diarios?: number;
    /** Quem registrou o diário de aprendizagem do evento (um diário por evento). */
    diarioautores?: number[];
    /** Diário: o evento tem cronograma de aprendizagem montado (algum tópico do plano cita o evento). */
    planejado?: boolean;
    /** Por que o evento não está no plano: 'unidade' (a unidade não tem plano) ou
     * 'evento' (o plano da unidade não cita o evento); vazio quando está. */
    planomotivo?: '' | 'evento' | 'unidade';
    /** Reprogramações (unidade didática escolhida) já registradas no evento. */
    reprogramacoes?: Reprogramacao[];
    /** Nome das unidades didáticas do evento (o que a tela mostra). */
    unidades?: string[];
    courseids: number[];
    cursos?: string[];
    /** Projeto pedagógico herdado das unidades do evento (currículo → vínculo do curso). */
    projetos: { id: number; name: string; title: string }[];
    /** Subturmas herdadas pelo evento na programação (a lista herda delas os discentes). */
    subturmaids?: number[];
    subturmas?: string[];
    /** Minutos da agenda do evento para a lista selecioná-lo. */
    tempolimite?: number;
    /** Janela do tempo limite da agenda: false quando já passou. */
    dentro_do_prazo?: boolean;
    /** O evento tem unidade com designação em vigor: só então é selecionável. */
    selecionavel?: boolean;
}

/** Evento já gravado na lista de presença. */
export interface ListaPresencaEvento {
    id: number;
    eventoid: number;
    data: number;
    /** Data de calendário (`aaaa-mm-dd`) do evento, no fuso do site. */
    datacalendario?: string;
    nome: string;
    name?: string;
    starttime: string;
    endtime: string;
    unidadeids: number[];
    courseids: number[];
    /** Diário: reprogramações das listas de presença no mesmo evento da programação. */
    reprogramacoes?: Reprogramacao[];
    /** Agenda da programação do evento (o formulário de edição reabre nela). */
    agendaid?: number;
    agendanome?: string;
    /** Subturmas herdadas pelo evento (o que a tela lista como participação). */
    subturmaids?: number[];
}

/** Presença de um estudante na lista. */
export interface ListaPresencaAluno {
    id: number;
    userid: number;
    nome: string;
    email: string;
    presenca: 'P' | 'A';
    /** Legenda marcada como motivo de ausência escolhida. */
    motivolegendaid?: number;
    motivo: string;
    /** Sigla da legenda escolhida como motivo (relatórios e CSV). */
    motivosigla?: string;
    /** Observação opcional do discente, registrada na criação da lista. */
    observacao?: string;
}

/** Lista de presença encaminhada, como sai em Cadastrados. */
export interface ListaPresencaResumo {
    id: number;
    enqueteid: number;
    entidade: 'lista';
    name: string;
    title: string;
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
    /** Fila do tipo. */
    tarefas?: TarefaEnquete[];
    eventos: ListaPresencaEvento[];
    alunos: ListaPresencaAluno[];
    etapas?: EtapaEnquete[];
    etapaatual?: EtapaEnquete | null;
    /** Só no retorno de lista_presenca_obter: o usuário pode informar os motivos. */
    pode_motivos?: boolean;
    /** Só no retorno de lista_presenca_obter: docente pode registrar parecer. */
    pode_parecer?: boolean;
    /** Parecer já salvo pelo docente na etapa dele (reeditável antes de encaminhar). */
    parecer_atual?: { parecer: string; timemodified: number } | null;
    /** Acesso irregular declarado na criação (fora da janela de 20 minutos). */
    acessoirregular?: number;
    /** 1 = Presença de turma: a lista foi criada por quem não é da subturma do evento. */
    presencadeturma?: number;
    /** 1 = reprogramação: presença registrada para outra unidade didática do currículo. */
    reprogramacao?: number;
    unidadereprogramadaid?: number;
    unidadereprogramadanome?: string;
    /** Docente designado que assina a lista. */
    docenteid?: number;
    docentenome?: string;
    /** 1 = docente ausente: a lista foi direto para a primeira tarefa do fluxo. */
    docenteausente?: number;
    /** Usuário que primeiro encaminhou a lista. */
    encaminhadorid?: number;
    encaminhadornome?: string;
    /** Legendas marcadas como motivo de ausência (motivo atual das presenças). */
    legendas?: RegistroLegenda[];
    timemodified?: number;
}

/**
 * Designação (Designação_ + 4 números): o usuário docente, as unidades didáticas e
 * o período de vigência que habilita os eventos da lista de presença e do diário.
 */
export interface Docencia {
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    title: string;
    name: string;
    /** Descrição opcional do cadastro. */
    description?: string;
    userid: number;
    usuario: string;
    email: string;
    unidadeids: number[];
    unidades: string[];
    unidadesemvigor: number;
    /** Ocupações, setores e certificações do docente, escolhidos no multiselect. */
    ocupacaoids: number[];
    ocupacoes: string[];
    setorids: number[];
    setores: string[];
    certificacaoids: number[];
    certificacoes: string[];
    /** Perfis por competências do docente (multisseleção opcional). */
    perfilids?: number[];
    perfis?: string[];
    /** Vigência em timestamp (a de término vale até o fim do dia). */
    datainicio: number;
    datafim: number;
    /** As mesmas datas no formato do input type=date. */
    datainicioiso: string;
    datafimiso: string;
    timecreated?: number;
    timemodified?: number;
}

/** Metodologia didática (Metodologia_): cadastro simples com a imagem do passo a passo. */
export interface Metodologia {
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    name: string;
    title: string;
    /** Descrição opcional do cadastro. */
    description?: string;
    sigla: string;
    /** URL da imagem do passo a passo (vazia quando o registro ainda não tem). */
    imagemurl: string;
    /** Diz se a imagem do passo a passo está gravada. */
    temimagem: boolean;
    timecreated?: number;
    timemodified?: number;
}

/**
 * Característica social (Característica_social_): avaliada pelas perguntas de escala
 * (Likert 5 e 1 a 10) dos formulários do tipo Enquete.
 */
export interface CaracteristicaSocial {
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    name: string;
    title: string;
    sigla: string;
    description: string;
    /** Quantas perguntas de modalidades de formulário a avaliam. */
    perguntas?: number;
    timecreated?: number;
    timemodified?: number;
}

/** Característica social de um perfil social, com o peso e a parte no total. */
export interface CaracteristicaPerfilSocial {
    caracteristicaid: number;
    peso: number;
    /** Parte do peso no total do perfil (%), calculada pelo servidor. */
    percentual: number;
    title: string;
    sigla: string;
    arquivado: boolean;
}

/** Perfil social (Perfil_social_): arquétipo formado por características sociais com pesos. */
export interface PerfilSocial {
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    name: string;
    title: string;
    sigla: string;
    description: string;
    caracteristicas: CaracteristicaPerfilSocial[];
    timecreated?: number;
    timemodified?: number;
}

/** O que uma pergunta de escala avalia: característica social, função cognitiva ou legenda. */
export type TipoRelacaoPergunta = 'caracteristica' | 'funcao' | 'legenda';

/** Função cognitiva de uma configuração cognitiva, com o peso e a parte no total. */
export interface FuncaoConfiguracao {
    funcaoid: number;
    peso: number;
    /** Parte do peso no total da configuração (%), calculada pelo servidor. */
    percentual: number;
    title: string;
    sigla: string;
    arquivado: boolean;
}

/**
 * Configuração cognitiva (Configuração_cognitiva_): arquétipo de perfil formado
 * por um núcleo de funções cognitivas, cada uma com um peso (fase 2 do modelo de
 * perfis por função).
 */
export interface ConfiguracaoCognitiva {
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    name: string;
    title: string;
    sigla: string;
    description: string;
    funcoes: FuncaoConfiguracao[];
    timecreated?: number;
    timemodified?: number;
}

/**
 * Modalidade de competência (Modalidade_de_competência_): cadastro de apoio das
 * competências, com o Título (código editável), sigla e descrição opcionais.
 */
export interface CompetenciaModalidade {
    /** Registro arquivado (padrão: não); ler por `estaArquivado()`. */
    arquivado?: boolean | string | number;
    id: number;
    name: string;
    title: string;
    sigla: string;
    description: string;
    timecreated?: number;
    timemodified?: number;
}

/** O Diário de aprendizagem tem uma etapa só. */
export type EntidadeDiario = 'diario';

/** Metodologias, ementas e conteúdos de um discente no evento (Diário de aprendizagem). */
export interface SelecaoDiscenteDiario {
    metodologiaids: number[];
    ementaids: number[];
    conteudoids: number[];
}

/** Item com id e nome (turma, subturma ou unidade didática do registro de rotina). */
export interface ItemRotina {
    id: number;
    nome: string;
}

/** Registro do diário de rotina, como sai do servidor. */
export interface RegistroRotina {
    id?: number;
    data: number;
    /** Dia no formato aaaa-mm-dd (fuso do site), para o input da edição. */
    datacalendario: string;
    descricao: string;
    legendaid: number;
    legenda: string;
    legendasigla: string;
    /** Todas as legendas do registro (a primeira é `legendaid`/`legenda`). */
    legendaids?: number[];
    legendas?: { id: number; title: string; sigla: string }[];
    turmaid: number;
    turma: string;
    subturmaids: number[];
    subturmas: ItemRotina[];
    unidadeids: number[];
    unidades: ItemRotina[];
}

/**
 * Modalidade de diário de rotina (§11): a modalidade de fluxo, a check-list e os
 * perfis que o diário herda ao escolhê-la.
 */
/** Modalidade de diário de instrução: o mesmo contrato da de rotina. */
export type ModalidadeDiario = ModalidadeRotina;

export interface ModalidadeRotina {
    id: number;
    name: string;
    title: string;
    description: string;
    tipoid: number;
    tiponome: string;
    /** Fila da modalidade de fluxo herdada (prévia do fluxo no formulário do diário). */
    tarefas: { id?: number; ordem: number; tipo: 'analise' | 'arquivamento'; userid: number; usuario?: string }[];
    informemodalidadeid: number;
    checklistnome: string;
    checklistitens: { ordem: number; texto: string }[];
    perfis: string[];
    arquivado: boolean;
    timecreated: number;
    timemodified: number;
}

/** Conteúdo do diário de rotina nas telas de fluxo (Análise, Arquivo, Caixa e Relatório). */
export interface ConteudoRotina {
    cursonome: string;
    /** Dias marcados na matriz agenda × evento (`aaaa-mm-dd`). */
    dias?: string[];
    registros: RegistroRotina[];
}

/** Diário de rotina encaminhado, como sai em Cadastrados. */
export interface RotinaResumo {
    id: number;
    title: string;
    name: string;
    tipoid: number;
    tiponome: string;
    cursoid: number;
    cursonome: string;
    registros: number;
    arquivado: boolean;
    timecreated: number;
    etapaatual?: EtapaEnquete | null;
}

/** Diário de rotina completo (detalhe e edição). */
export interface DetalheRotina extends Omit<RotinaResumo, 'registros'> {
    arquivadaem: number;
    /** Modalidade de diário de rotina escolhida na criação (0 = diário antigo). */
    modalidadeid?: number;
    modalidadenome?: string;
    /** Dias marcados na matriz agenda × evento (`aaaa-mm-dd`). */
    dias?: string[];
    registros: RegistroRotina[];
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
    /** Tipo, modalidade ou aviso do fluxo de avisos. */
    publicacao?: EntidadePublicacao;
    /** Tipo, motivo ou lista do fluxo de listas de presença. */
    listapresenca?: EntidadeListaPresenca;
    registro: { id: number; name?: string; usuario?: string };
};
