<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_gestaoacademica\local\servicos;

/**
 * Leitura, validação, importação e exportação de CSV dos cadastros (AGENTS.md §16).
 *
 * Cada etapa tem o seu próprio arquivo: grupos, turmas, subturmas, tipos, modalidades,
 * enquetes, ocupações, setores, vínculos, o currículo (tipos de unidade didática,
 * unidades, ementas e elementos), o currículo da gestão curricular (módulo,
 * período, currículo, vínculo, pré-requisito, avaliação), os cursos e projetos
 * pedagógicos e a lista de presença. Upload é por entidade: linhas de outra
 * entidade viram erro de prévia, nunca importação silenciosa.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class csv {
    /** Entidades aceitas no CSV, na ordem em que aparecem nas telas. */
    public const ENTIDADES = [
        'grupo', 'turma', 'subturma', 'modalidade', 'enquete', 'ocupacao', 'setor', 'acao', 'vinculo',
        'tipo_uc', 'unidade', 'ementa', 'elemento',
        'fluxo_tipo', 'informe_modalidade', 'informe_modalidade_texto', 'informe', 'quadro', 'especialidade',
        'certificacao', 'competencia',
        'perfil', 'funcao_cognitiva',
        // Estrutura organizacional: a ocupação (com certificações e perfis por
        // competências) e o contexto ocupacional (ocupações + competências).
        'contexto',
        'agenda', 'horario_modalidade', 'programacao',
        'publicacao_modalidade', 'publicacao',
        // Currículo da gestão curricular: as etapas do fluxo. O pré-requisito
        // não tem tabela própria (vive no JSON do vínculo), então a linha dele é
        // currículo + unidade vinculada + as unidades exigidas antes.
        'curriculo_modulo_tipo', 'curriculo_periodo_tipo', 'curriculo_campo', 'curriculo',
        'curriculo_vinculo', 'curriculo_prerequisito', 'curriculo_avaliacao_tipo', 'curriculo_avaliacao',
        // Cursos acadêmicos e projetos pedagógicos.
        'curso_tipo', 'curso', 'projeto', 'curso_vinculo',
        // Lista de presença: a lista entregue às caixas. O tipo é uma modalidade de
        // fluxo e o motivo de ausente é a legenda, então nenhum dos dois tem entidade.
        'lista_presenca',
        // Diário de instrução: o registro entregue ao fluxo, e a legenda (marcada
        // como fato observado no atalho da modalidade de fluxo, check-list, legenda
        // e ações).
        'legenda', 'diario',
        // Metodologia didática: cadastro único (nome, sigla, código, descrição e o
        // passo a passo em HTML).
        'metodologia',
        // Modalidade de competência: cadastro de apoio das competências.
        'competencia_modalidade',
        // Designação: a designação do docente por unidade didática, com a vigência.
        'docencia',
        // Atividades especializadas: o par unidade didática + curso do Moodle e as
        // atividades (quizzes e lessons) escolhidas nele.
        'neuro_atividade',
        // Livro de notas: uma linha por nota (contexto, discente, avaliação e nota),
        // o mesmo arquivo da lista de livros cadastrados e do upload em massa.
        'livro_notas',
    ];

    /** Cabeçalho de cada entidade (nomes normalizados: sem acento, espaço ou sublinhado). */
    private const CABECALHOS = [
        'grupo' => ['tipo', 'id', 'codigo', 'descricao', 'usuarios', 'coortes'],
        'turma' => ['tipo', 'id', 'codigo', 'descricao', 'usuarios', 'grupos'],
        'subturma' => ['tipo', 'id', 'codigo', 'descricao', 'usuarios', 'turmas'],
        // Enquete: a **modalidade** escolhe a modalidade de fluxo (`tipocodigo`) e a enquete
        // tem o tipo derivado dele — a etapa Tipo de enquete saiu e não há entidade.
        // Modalidade de enquete: a modalidade de fluxo e as perguntas. A unidade
        // didática não é da modalidade — ela é da enquete (`unidadecodigo`).
        'modalidade' => ['tipo', 'id', 'codigo', 'tipocodigo', 'perguntas'],
        'enquete' => ['tipo', 'id', 'modalidadecodigo', 'subturmas', 'usuarios', 'unidadecodigo', 'datainicio', 'datafim', 'anonima'],
        // Ocupação: além do código, as certificações e os perfis por competências dela
        // (campos do cadastro, como os quadros da especialidade).
        'ocupacao' => ['tipo', 'id', 'codigo', 'descricao', 'certificacoes', 'perfis'],
        // Setor, quadro e especialidade pedem a Sigla na tela: a coluna entra no
        // arquivo como as demais etapas que têm o campo.
        'setor' => ['tipo', 'id', 'codigo', 'descricao', 'sigla'],
        // Ação tem a sigla no CSV: é um campo do cadastro, como nos demais itens.
        'acao' => ['tipo', 'id', 'codigo', 'sigla'],
        'vinculo' => ['tipo', 'id', 'usuario', 'ocupacoes', 'setores'],
        // Currículo: o código das cinco etapas é automático e serve só de referência.
        // Tipos identificados pelo código: sem coluna `nome` no arquivo.
        'tipo_uc' => ['tipo', 'id', 'codigo'],
        // A unidade didática tem descrição e sigla opcionais (§6), exportadas e importadas.
        'unidade' => ['tipo', 'id', 'codigo', 'descricao', 'sigla', 'tipocodigo'],
        'ementa' => ['tipo', 'id', 'codigo', 'descricao', 'unidades'],
        // Conteúdo curricular: além das relações, leva a natureza da aula
        // (**Te** e/ou **Pr**), obrigatória como no formulário.
        // Conteúdo curricular: o Título é o rótulo e a descrição é opcional; o
        // arquivo traz as mesmas colunas da lista, com a natureza numa única
        // coluna Te/Pr.
        'elemento' => ['tipo', 'id', 'codigo', 'descricao', 'ementas', 'tepr', 'competencias', 'tiposconteudo'],
        // Informes: o informe não tem nome próprio; a descrição é obrigatória. O
        // modalidade de check-list é opcional e o snapshot dos itens vai em `checklist`.
        'fluxo_tipo' => ['tipo', 'id', 'codigo', 'modalidades', 'tarefas'],
        'informe_modalidade' => ['tipo', 'id', 'codigo', 'descricao', 'itens'],
        // Modalidade de informe (MINF): a modalidade de fluxo vem em `tipocodigo` e os campos
        // do formulário vão em `campos`, um JSON de lista com `nome` e `tipo`
        // (`texto` = textarea, `input` = linha única).
        'informe_modalidade_texto' => ['tipo', 'id', 'codigo', 'tipocodigo', 'campos'],
        'informe' => ['tipo', 'id', 'codigo', 'tipocodigo', 'modalidadecodigo', 'checklist'],
        // Especialidades, competências, funções e programação.
        'quadro' => ['tipo', 'id', 'codigo', 'descricao', 'sigla'],
        'especialidade' => ['tipo', 'id', 'codigo', 'descricao', 'sigla', 'quadros'],
        // Certificação leva a sigla, como a ação: é campo do cadastro.
        'certificacao' => ['tipo', 'id', 'codigo', 'descricao', 'sigla'],
        // A competência não tem mais tipo: o próprio código a identifica.
        'competencia' => ['tipo', 'id', 'codigo', 'descricao'],
        'perfil' => ['tipo', 'id', 'codigo', 'descricao', 'sigla', 'competencias'],
        // A função cognitiva também não tem mais tipo: o próprio código a identifica.
        'funcao_cognitiva' => ['tipo', 'id', 'codigo', 'descricao', 'sigla'],
        'contexto' => ['tipo', 'id', 'codigo', 'descricao', 'sigla', 'ocupacoes', 'competencias'],
        // Agenda e modalidade de horário são identificados pelo código: o arquivo não
        // tem coluna de nome (a gravação usa o código como rótulo).
        'agenda' => ['tipo', 'id', 'codigo', 'descricao'],
        'horario_modalidade' => ['tipo', 'id', 'codigo', 'eventos'],
        'programacao' => ['tipo', 'id', 'agendacodigo', 'modalidadecodigo', 'dias'],
        // Avisos: a modalidade escolhe a modalidade de fluxo e tem os campos; o aviso
        // tem os valores preenchidos na ordem dos campos da modalidade. Não há etapa de
        // tipo de aviso: o `tipocodigo` é o código de uma modalidade de fluxo (`fluxo_tipo`).
        'publicacao_modalidade' => ['tipo', 'id', 'codigo', 'tipocodigo', 'template', 'slots'],
        'publicacao' => ['tipo', 'id', 'modalidadecodigo', 'perfis', 'valores'],
        // Currículo: o código de cada etapa é automático (Módulo_/Período_/Currículo_/Modalidade_de_avaliação_/Avaliação_)
        // e serve só de referência; o vínculo e o pré-requisito apontam para os
        // códigos do currículo e da unidade didática. A avaliação lista as
        // unidades, as modalidades de avaliação e os quizzes.
        'curriculo_modulo_tipo' => ['tipo', 'id', 'codigo', 'descricao'],
        'curriculo_periodo_tipo' => ['tipo', 'id', 'codigo', 'descricao'],
        'curriculo_campo' => ['tipo', 'id', 'codigo', 'descricao'],
        'curriculo' => ['tipo', 'id', 'codigo', 'descricao', 'datainicio'],
        'curriculo_vinculo' => ['tipo', 'id', 'curriculocodigo', 'unidadecodigo', 'cargahoraria',
            'campo', 'modulocodigo', 'periodocodigo', 'cursos'],
        'curriculo_prerequisito' => ['tipo', 'id', 'curriculocodigo', 'unidadecodigo', 'prerequisitos'],
        'curriculo_avaliacao_tipo' => ['tipo', 'id', 'codigo', 'descricao'],
        'curriculo_avaliacao' => ['tipo', 'id', 'codigo', 'descricao', 'sigla', 'ementas', 'unidades',
            'tiposavaliacao', 'quizzes'],
        // Cursos e projetos pedagógicos: o tipo do curso é opcional (célula vazia
        // grava sem tipo) e o vínculo precisa das quatro referências e das listas.
        'curso_tipo' => ['tipo', 'id', 'codigo', 'descricao'],
        'curso' => ['tipo', 'id', 'codigo', 'descricao', 'sigla', 'tipocodigo', 'datainicio', 'datafim'],
        // O projeto pedagógico tem sigla opcional, como a certificação, e a regra
        // de frequência em instruções (percentual de referência, 0 = sem regra).
        'projeto' => ['tipo', 'id', 'codigo', 'descricao', 'sigla', 'frequencia', 'regranota'],
        'curso_vinculo' => ['tipo', 'id', 'cursocodigo', 'projetocodigo', 'curriculocodigo',
            'perfilcodigo', 'turmas', 'especialidades'],
        // Lista de presença: aponta os eventos da programação e a presença de cada
        // estudante. O `tipocodigo` é o código de uma **modalidade de fluxo**.
        // A lista não traz título no arquivo: o serviço gera Lista_de_presença_ + 4
        // números e o código da coluna é só referência.
        'lista_presenca' => ['tipo', 'id', 'codigo', 'tipocodigo', 'projetocodigo', 'responsavel',
            'acessoirregular', 'docenteausente', 'observacoes', 'eventos', 'presencas'],
        // Legenda: as duas marcações de uso definem onde ela aparece (motivo de
        // ausência na lista de presença e fato observado no diário).
        // A legenda não pede Nome: o código Legenda_ é o rótulo, com descrição
        // opcional e os campos da etapa.
        'legenda' => ['tipo', 'id', 'codigo', 'descricao', 'sigla', 'motivoausencia', 'fatoobservado'],
        // Diário de instrução: também não tem nome (o código Diário_de_instrução_ é o rótulo).
        // `eventos` é o JSON dos eventos da programação escolhidos no calendário e
        // `alunos` um JSON com `usuario`, `observacao` e `fatos` (códigos das
        // legendas marcadas no estudante), como as presenças da lista.
        'diario' => ['tipo', 'id', 'codigo', 'tipocodigo', 'curso',
            'eventos', 'ementas', 'conteudos', 'metodologias', 'alunos'],
        // Metodologia didática: a imagem do passo a passo é arquivo, não vai no CSV;
        // o código é editável no cadastro, então a coluna carrega o código do registro.
        'metodologia' => ['tipo', 'id', 'codigo', 'descricao', 'sigla'],
        // Modalidade de competência: o Título (editável) é o rótulo, com sigla e
        // descrição opcionais.
        'competencia_modalidade' => ['tipo', 'id', 'codigo', 'sigla', 'descricao'],
        // Atividade especializada: o par unidade + curso do Moodle e as atividades
        // do curso, pelos nomes que a tela mostra (a área é o rótulo do seletor).
        'neuro_atividade' => ['tipo', 'id', 'unidade', 'curso', 'area', 'quizzes', 'lessons'],
        // Designação: o docente entra pelo username, as unidades pelo Título e a
        // vigência em dd/mm/aaaa; a coluna do código é só referência.
        'docencia' => ['tipo', 'id', 'codigo', 'descricao', 'docente', 'unidades', 'unidadesemvigor',
            'ocupacoes', 'setores', 'certificacoes', 'datainicio', 'datafim'],
        // Livro de notas: a nota da unidade vai com `avaliacao` vazia; as demais
        // linhas apontam a avaliação da unidade. O `id` é só referência.
        'livro_notas' => ['tipo', 'id', 'curso', 'projeto', 'curriculo', 'unidade', 'discente',
            'avaliacao', 'nota'],
    ];

    /** Prefixo do código de exemplo por entidade com código próprio. */
    private const PREFIXO_CODIGO = [
        'grupo' => 'Grupo',
        'turma' => 'Turma',
        'subturma' => 'Subturma',
        // A modalidade de enquete é identificado pelo código, que já é o rótulo legível.
        'modalidade' => 'Modalidade_de_enquete_',
        'ocupacao' => 'Ocupação_',
        'setor' => 'Setor_',
        'acao' => 'Ação_',
        'tipo_uc' => 'Tipo_de_unidade_',
        'unidade' => 'Unidade_didática_',
        'ementa' => 'Ementa_',
        'elemento' => 'Conteúdo_curricular_',
        'fluxo_tipo' => 'Modalidade_de_fluxo_',
        'informe_modalidade' => 'Modalidade_de_check-list_',
        'informe_modalidade_texto' => 'MINF',
        'informe' => 'Informe_',
        'quadro' => 'Quadro_',
        'especialidade' => 'Especialidade_',
        'certificacao' => 'Certificação_',
        'competencia' => 'Competência_',
        'perfil' => 'Perfil_de_egresso_',
        'funcao_cognitiva' => 'Função_cognitiva__',
        'contexto' => 'Contexto_ocupacional_',
        'agenda' => 'Agenda_',
        'horario_modalidade' => 'Modalidade_de_horário_',
        'publicacao_modalidade' => 'Modalidade_de_aviso_',
        'curriculo_modulo_tipo' => 'Módulo_',
        'curriculo_periodo_tipo' => 'Período_',
        'curriculo_campo' => 'Campo_curricular_',
        'curriculo' => 'Currículo_',
        'curriculo_avaliacao_tipo' => 'Modalidade_de_avaliação_',
        'curriculo_avaliacao' => 'Avaliação_',
        'curso_tipo' => 'Modalidade_de_curso_',
        'curso' => 'Curso_',
        'projeto' => 'Projeto_',
        'lista_presenca' => listas_presenca::PREFIXO_LISTA,
        'legenda' => 'Legenda_',
        'diario' => diarios::PREFIXO,
        'metodologia' => 'Metodologia_',
        'competencia_modalidade' => competencia_modalidades::PREFIXO,
        'docencia' => docencias::PREFIXO,
    ];

    /** Entidades cujo código é gerado pelo sistema: a coluna é só referência. */
    private const CODIGO_AUTOMATICO = [
        'vinculo', 'enquete', 'tipo_uc', 'unidade', 'ementa', 'elemento',
        'fluxo_tipo', 'informe_modalidade', 'informe_modalidade_texto', 'quadro', 'especialidade',
        'certificacao', 'competencia',
        'perfil', 'funcao_cognitiva', 'contexto',
        'agenda', 'horario_modalidade', 'publicacao_modalidade', 'competencia_modalidade',
        'publicacao',
        // As etapas novas: quando a célula do código vem vazia, quem gera é o
        // serviço (prefixo + 4 dígitos), então a coluna é só referência.
        'curriculo_modulo_tipo', 'curriculo_periodo_tipo', 'curriculo_campo', 'curriculo',
        'curriculo_vinculo', 'curriculo_prerequisito', 'curriculo_avaliacao_tipo', 'curriculo_avaliacao',
        'curso_tipo', 'curso', 'projeto', 'curso_vinculo',
        'lista_presenca',
        // Legenda (Legenda_) e diário (Diário_de_instrução_): o código é gerado pelo serviço e a
        // coluna do arquivo é só referência.
        'legenda', 'diario',
        // Designação: o Título é editável na tela, mas o arquivo o traz como
        // referência — vazio, o serviço gera o próximo Designação_.
        'docencia',
    ];

    /**
     * Delimitador da exportação e da modalidade: ponto e vírgula é o padrão do Excel
     * em português do Brasil. A leitura aceita tanto ; quanto , (ver ler()).
     */
    private const DELIMITADOR_SAIDA = ';';

    /**
     * Analisa o CSV e devolve as linhas válidas e os erros, sem gravar nada.
     *
     * @param string $conteudo conteúdo do arquivo
     * @param string $entidade entidade esperada em todas as linhas
     * @return array ['validas' => array, 'erros' => array]
     */
    public static function analisar(string $conteudo, string $entidade): array {
        self::validar_entidade($entidade);
        $arquivo = self::ler($conteudo);
        $colunas = self::mapear_cabecalho($arquivo['cabecalho']);
        $esperado = self::CABECALHOS[$entidade];
        $faltando = array_diff($esperado, array_keys($colunas));
        $extras = array_diff(array_keys($colunas), $esperado);
        if ($faltando || $extras) {
            $problemas = [];
            if ($faltando) {
                $problemas[] = 'falta ' . implode(', ', $faltando);
            }
            if ($extras) {
                $problemas[] = 'coluna não prevista: ' . implode(', ', $extras);
            }
            return [
                'validas' => [],
                'erros' => [[
                    'linha' => 1,
                    'erro' => 'Cabeçalho inválido para ' . $entidade . ': ' . implode('; ', $problemas) . '.',
                ]],
            ];
        }

        $validas = [];
        $erros = [];
        foreach ($arquivo['linhas'] as $numero => $campos) {
            $linha = self::linha($campos, $colunas);
            // Nem toda etapa pede Nome, Descrição ou Sigla no formulário: a coluna
            // ausente do arquivo não pode virar aviso de chave indefinida.
            $linha += ['codigo' => '', 'nome' => '', 'descricao' => '', 'sigla' => ''];
            $preparada = self::preparar($linha, $entidade);
            if ($preparada['erros']) {
                foreach ($preparada['erros'] as $mensagem) {
                    $erros[] = ['linha' => $numero, 'erro' => $mensagem];
                }
                continue;
            }
            // O `id` é só referência na exportação: importar sempre cria (§16).
            unset($preparada['dados']['id']);
            // Guarda o número da linha para que erros posteriores (ex.: código duplicado) apontem o arquivo.
            $preparada['dados']['linha'] = $numero;
            $validas[] = $preparada['dados'];
        }
        return ['validas' => $validas, 'erros' => $erros];
    }

    /**
     * Primeiras linhas de dados do arquivo, como estão escritas, para a prévia na tela.
     *
     * @param string $conteudo
     * @param int $limite quantidade máxima de linhas
     * @return array ['colunas' => string[], 'linhas' => array]
     */
    public static function amostra(string $conteudo, int $limite = 5): array {
        $arquivo = self::ler($conteudo);
        // Cabeçalho como está no arquivo: a prévia mostra o que a pessoa enviou.
        $colunas = array_values(array_filter($arquivo['cabecalho'], 'strlen'));
        $linhas = array_slice(array_values($arquivo['linhas']), 0, $limite);
        return [
            'colunas' => $colunas,
            'linhas' => array_map(static fn(array $campos): array => array_pad($campos, count($colunas), ''), $linhas),
        ];
    }

    /**
     * Importa as linhas válidas da entidade. Devolve o total gravado.
     *
     * @param string $conteudo
     * @param string $entidade
     * @param int $userid
     * @return array ['importados' => int, 'erros' => array]
     */
    public static function importar(string $conteudo, string $entidade, int $userid): array {
        $analise = self::analisar($conteudo, $entidade);
        $importados = 0;
        $erros = $analise['erros'];
        foreach ($analise['validas'] as $linha) {
            try {
                // Código automático gerado na hora da gravação: gerar na prévia daria
                // o mesmo número para todas as linhas novas do arquivo.
                if (in_array($entidade, self::CODIGO_AUTOMATICO, true)
                        && trim((string) ($linha['title'] ?? '')) === '') {
                    $linha['title'] = self::codigo_automatico($entidade);
                }
                match ($entidade) {
                    'grupo', 'turma', 'subturma' => gestor::salvar($entidade, $linha, $userid),
                    'modalidade' => enquetes::salvar_modalidade($linha, $userid),
                    'enquete' => enquetes::salvar_enquete($linha, $userid),
                    'ocupacao' => estrutura::salvar_item(estrutura::TABELA_OCUPACAO, $linha, $userid),
                    'setor' => estrutura::salvar_item(estrutura::TABELA_SETOR, $linha, $userid),
                    'acao' => estrutura::salvar_item(estrutura::TABELA_ACAO, $linha, $userid),
                    'vinculo' => estrutura::salvar_vinculo($linha, $userid),
                    'tipo_uc' => unidades::salvar_tipo($linha, $userid),
                    'unidade' => unidades::salvar_unidade($linha, $userid),
                    'ementa' => unidades::salvar_ementa($linha, $userid),
                    'elemento' => unidades::salvar_elemento($linha, $userid),
                    'fluxo_tipo' => informes::salvar_tipo($linha, $userid),
                    'informe_modalidade' => informes::salvar_modalidade($linha, $userid),
                    'informe_modalidade_texto' => informes::salvar_modalidade_texto($linha, $userid),
                    'informe' => informes::salvar($linha, $userid),
                    'quadro' => especialidades::salvar_quadro($linha, $userid),
                    'especialidade' => especialidades::salvar_especialidade($linha, $userid),
                    'certificacao' => especialidades::salvar_certificacao($linha, $userid),
                    'competencia' => competencias::salvar_competencia($linha, $userid),
                    'perfil' => competencias::salvar_perfil($linha, $userid),
                    'funcao_cognitiva' => competencias::salvar_funcao_cognitiva($linha, $userid),
                    'contexto' => estrutura::salvar_contexto($linha, $userid),
                    'agenda' => programacao::salvar_agenda($linha, $userid),
                    'horario_modalidade' => programacao::salvar_modalidade($linha, $userid),
                    'programacao' => programacao::salvar_programacao($linha, $userid),
                    'publicacao_modalidade' => publicacoes::salvar_modalidade($linha, $userid),
                    'publicacao' => publicacoes::salvar($linha, $userid),
                    'curriculo_modulo_tipo' => curriculos::salvar_modulo($linha, $userid),
                    'curriculo_periodo_tipo' => curriculos::salvar_periodo($linha, $userid),
                    'curriculo_campo' => curriculos::salvar_campo_curricular($linha, $userid),
                    'curriculo' => curriculos::salvar_curriculo($linha, $userid),
                    'curriculo_vinculo' => self::importar_curriculo_vinculo($linha, $userid),
                    'curriculo_prerequisito' => curriculos::salvar_prerequisitos(
                        (int) $linha['vinculoid'], $linha['prerequisitoids'], $userid),
                    'curriculo_avaliacao_tipo' => curriculos::salvar_avaliacao_tipo($linha, $userid),
                    'curriculo_avaliacao' => curriculos::salvar_avaliacao($linha, $userid),
                    'curso_tipo' => cursos::salvar_tipo($linha, $userid),
                    'curso' => cursos::salvar_curso($linha, $userid),
                    'projeto' => projetos::salvar_projeto($linha, $userid),
                    'curso_vinculo' => cursos::salvar_vinculo($linha, $userid),
                    'lista_presenca' => listas_presenca::salvar_lista($linha, $userid),
                    'legenda' => legendas::salvar($linha, $userid),
                    'diario' => diarios::salvar($linha, $userid),
                    'metodologia' => metodologias::salvar($linha, $userid),
                    'competencia_modalidade' => competencia_modalidades::salvar($linha, $userid),
                    'docencia' => docencias::salvar($linha, $userid),
                    'neuro_atividade' => neuro_atividades::salvar($linha, $userid),
                    'livro_notas' => avaliacao_aprendizagem::salvar_linha_csv($linha, $userid),
                };
                $importados++;
            } catch (\moodle_exception $e) {
                // Sem número de linha na análise, o erro ainda precisa apontar a linha do arquivo.
                $erros[] = ['linha' => (int) ($linha['linha'] ?? 0), 'erro' => $e->getMessage()];
            }
        }
        return ['importados' => $importados, 'erros' => $erros];
    }

    /**
     * Monta um arquivo CSV (BOM e ponto e vírgula) a partir do cabeçalho e das linhas.
     *
     * É a serialização única das exportações do plugin: as entidades de
     * `ENTIDADES` passam por aqui em `exportar()`/`modalidade()` e as exportações que
     * não são de cadastro, como o Avisos de Caixas, usam o mesmo formato (§16).
     *
     * @param array $cabecalho nomes das colunas
     * @param array $linhas linhas já convertidas em texto
     * @return string CSV com BOM
     */
    public static function montar(array $cabecalho, array $linhas): string {
        $saida = fopen('php://memory', 'r+');
        fputcsv($saida, $cabecalho, self::DELIMITADOR_SAIDA);
        foreach ($linhas as $linha) {
            fputcsv($saida, $linha, self::DELIMITADOR_SAIDA);
        }
        rewind($saida);
        $conteudo = stream_get_contents($saida);
        fclose($saida);
        return "\xEF\xBB\xBF" . $conteudo;
    }

    /**
     * Exporta os cadastros de uma entidade no mesmo formato da importação (§16).
     *
     * Os vínculos saem por usuário, código ou nome e, quando o nome se repete,
     * no formato Nome#id, para que o arquivo exportado possa ser reimportado sem ambiguidade.
     *
     * @param string $entidade
     * @return string CSV com BOM
     */
    public static function exportar(string $entidade): string {
        self::validar_entidade($entidade);
        return self::montar(self::CABECALHOS[$entidade], self::linhas_exportacao($entidade));
    }

    /**
     * Gera a modalidade com o cabeçalho e uma linha de exemplo da entidade.
     *
     * @param string $entidade
     * @param int $userid usuário da sessão, usado no exemplo de fluxo e de vínculo
     * @return string
     */
    public static function modalidade(string $entidade, int $userid = 0): string {
        self::validar_entidade($entidade);
        return self::montar(self::CABECALHOS[$entidade], [self::linha_exemplo($entidade, $userid)]);
    }

    /**
     * Converte ids de vínculo de grupo, turma ou subturma nos tokens da importação.
     *
     * @param \stdClass $registro registro com os campos JSON de vínculo
     * @param string $tipo
     * @return array colunas usuarios, grupos, coortes e turmas
     */
    private static function vinculos_exportados(\stdClass $registro, string $tipo): array {
        global $DB;
        $decodificar = static fn(string $campo): array => comum::ids_array($registro->{$campo} ?? '');

        $usuarios = [];
        foreach ($decodificar('userids') as $uid) {
            $username = $DB->get_field('user', 'username', ['id' => $uid]);
            if ($username) {
                $usuarios[] = $username;
            }
        }

        $grupos = [];
        foreach ($decodificar('groupids') as $gid) {
            $grupos[] = self::token_registro('local_gestaoacademica_grupo', $gid);
        }
        $turmas = [];
        foreach ($decodificar('turmaids') as $tid) {
            $turmas[] = self::token_registro('local_gestaoacademica_turma', $tid);
        }
        $coortes = [];
        foreach ($decodificar('cohortids') as $cid) {
            $c = $DB->get_record('cohort', ['id' => $cid], 'id, idnumber', IGNORE_MISSING);
            if ($c && $c->idnumber !== '') {
                $coortes[] = $c->idnumber;
            } elseif ($c) {
                $coortes[] = (string) $cid;
            }
        }

        return [
            'usuarios' => implode('|', array_filter($usuarios, 'strlen')),
            'grupos' => implode('|', array_filter($grupos, 'strlen')),
            'coortes' => implode('|', array_filter($coortes, 'strlen')),
            'turmas' => implode('|', array_filter($turmas, 'strlen')),
        ];
    }

    /**
     * Linhas de exportação de cada entidade, na ordem do cabeçalho.
     *
     * @param string $entidade
     * @return array
     */
    private static function linhas_exportacao(string $entidade): array {
        global $DB;
        $linhas = [];
        // Livro de notas: uma linha por nota, com o contexto pela mesma cadeia da tela.
        if ($entidade === 'livro_notas') {
            return avaliacao_aprendizagem::linhas_csv();
        }
        // Atividades especializadas: a tela mostra unidade, curso, área e as
        // atividades pelo nome; o arquivo repete essas mesmas colunas.
        if ($entidade === 'neuro_atividade') {
            foreach (neuro_atividades::listar() as $registro) {
                $linhas[] = [
                    $entidade,
                    $registro['id'],
                    $registro['unidadenome'],
                    $registro['cursonome'],
                    $registro['areanome'],
                    implode('|', array_column($registro['quizzes'], 'nome')),
                    implode('|', array_column($registro['lessons'], 'nome')),
                ];
            }
            return $linhas;
        }
        if (in_array($entidade, ['grupo', 'turma', 'subturma'], true)) {
            foreach (gestor::listar($entidade) as $registro) {
                $vinculos = self::vinculos_exportados($registro, $entidade);
                $linhas[] = match ($entidade) {
                    'grupo' => [$entidade, $registro->id, $registro->title,
                        (string) ($registro->description ?? ''), $vinculos['usuarios'], $vinculos['coortes']],
                    'turma' => [$entidade, $registro->id, $registro->title,
                        (string) ($registro->description ?? ''), $vinculos['usuarios'], $vinculos['grupos']],
                    default => [$entidade, $registro->id, $registro->title,
                        (string) ($registro->description ?? ''), $vinculos['usuarios'], $vinculos['turmas']],
                };
            }
            return $linhas;
        }

        if ($entidade === 'modalidade') {
            foreach (enquetes::listar_modalidades() as $modalidade) {
                $linhas[] = [
                    $entidade,
                    $modalidade->id,
                    $modalidade->title,
                    self::codigo_registro(enquetes::TABELA_TIPO, (int) $modalidade->tipoid),
                    json_encode($modalidade->perguntas, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'enquete') {
            $modalidades = $DB->get_records_menu(enquetes::TABELA_MODALIDADE, null, '', 'id, title');
            foreach (enquetes::listar_enquetes() as $enquete) {
                $subturmas = [];
                foreach (comum::ids_array($enquete->subturmaids ?? '') as $sid) {
                    $subturmas[] = self::token_registro('local_gestaoacademica_subturma', $sid);
                }
                $usuarios = [];
                foreach (comum::ids_array($enquete->userids ?? '') as $uid) {
                    $username = $DB->get_field('user', 'username', ['id' => $uid]);
                    if ($username) {
                        $usuarios[] = $username;
                    }
                }
                $linhas[] = [
                    $entidade,
                    $enquete->id,
                    $modalidades[(int) $enquete->modalidadeid] ?? '',
                    implode('|', array_filter($subturmas, 'strlen')),
                    implode('|', array_filter($usuarios, 'strlen')),
                    // Unidade didática da enquete (opcional): vazia quando não escolhida.
                    (int) ($enquete->unidadeid ?? 0) > 0
                        ? self::token_registro(unidades::TABELA_UNIDADE, (int) $enquete->unidadeid)
                        : '',
                    date('d/m/Y', (int) $enquete->datainicio),
                    date('d/m/Y', (int) $enquete->datafim),
                    !empty($enquete->anonima) ? 'Sim' : 'Não',
                ];
            }
            return $linhas;
        }

        if ($entidade === 'tipo_uc') {
            foreach (unidades::listar_tipos() as $tipo) {
                $linhas[] = [$entidade, $tipo['id'], $tipo['title']];
            }
            return $linhas;
        }

        if ($entidade === 'unidade') {
            // A tabela de tipos guarda o código em `title` (a coluna `code` não existe):
            // com `id, code` a exportação da etapa quebrava no banco.
            $tipos = $DB->get_records_menu(unidades::TABELA_TIPO, null, '', 'id, title');
            foreach (unidades::listar_unidades() as $unidade) {
                $linhas[] = [
                    $entidade,
                    $unidade['id'],
                    $unidade['title'],
                    (string) ($unidade['description'] ?? ''),
                    (string) ($unidade['sigla'] ?? ''),
                    (string) ($tipos[(int) $unidade['tipoid']] ?? ''),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'ementa') {
            foreach (unidades::listar_ementas() as $ementa) {
                $unidades = array_map(
                    static fn(int $id): string => self::token_registro(unidades::TABELA_UNIDADE, $id),
                    $ementa['unidadecurricularids']
                );
                $linhas[] = [
                    $entidade,
                    $ementa['id'],
                    $ementa['title'],
                    (string) ($ementa['description'] ?? ''),
                    implode('|', array_filter($unidades, 'strlen')),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'elemento') {
            foreach (unidades::listar_elementos() as $elemento) {
                $ementas = array_map(
                    static fn(int $id): string => self::token_registro(unidades::TABELA_EMENTA, $id),
                    $elemento['ementaids']
                );
                $competencias = array_map(
                    static fn(int $id): string => self::token_registro(competencias::TABELA_COMPETENCIA, $id),
                    $elemento['competenciaids']
                );
                $tiposconteudo = array_map(
                    static fn(int $id): string => self::token_registro(unidades::TABELA_TIPO_CONTEUDO, $id),
                    $elemento['tipoconteudoids']
                );
                $linhas[] = [
                    $entidade,
                    $elemento['id'],
                    $elemento['title'],
                    (string) ($elemento['description'] ?? ''),
                    implode('|', array_filter($ementas, 'strlen')),
                    self::tepr(!empty($elemento['teoria']), !empty($elemento['pratica'])),
                    implode('|', array_filter($competencias, 'strlen')),
                    implode('|', array_filter($tiposconteudo, 'strlen')),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'fluxo_tipo') {
            // Todos os tipos, com as modalidades que cada um atende.
            foreach (enquetes::listar_tipos() as $tipo) {
                $tarefas = [];
                foreach ($tipo->tarefas as $tarefa) {
                    $username = $DB->get_field('user', 'username', ['id' => (int) $tarefa['userid']]);
                    $tarefas[] = $tarefa['tipo'] . ':' . $username;
                }
                $linhas[] = [$entidade, $tipo->id, $tipo->title,
                    implode('|', $tipo->modalidades), implode('|', $tarefas)];
            }
            return $linhas;
        }

        if ($entidade === 'informe_modalidade') {
            foreach (informes::listar_modalidades() as $modalidade) {
                $linhas[] = [
                    $entidade,
                    $modalidade['id'],
                    $modalidade['title'],
                    (string) ($modalidade['description'] ?? ''),
                    json_encode($modalidade['itens'], JSON_UNESCAPED_UNICODE),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'informe_modalidade_texto') {
            // O `tipocodigo` é o código da **modalidade de fluxo** da modalidade e `campos`
            // repete a lista do formulário, na ordem, com o tipo de cada campo.
            foreach (informes::listar_modalidades_texto() as $modalidade) {
                $linhas[] = [
                    $entidade,
                    $modalidade['id'],
                    $modalidade['title'],
                    self::codigo_registro(enquetes::TABELA_TIPO, (int) ($modalidade['tipoid'] ?? 0)),
                    json_encode(array_map(static fn(array $area): array => [
                        'nome' => $area['nome'],
                        'tipo' => $area['tipo'] ?? 'texto',
                    ], $modalidade['areas']), JSON_UNESCAPED_UNICODE),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'informe') {
            $tipos = $DB->get_records_menu(enquetes::TABELA_TIPO, null, '', 'id, title');
            $modalidades = [];
            foreach (informes::listar_modalidades() as $modalidade) {
                $modalidades[(int) $modalidade['id']] = (string) $modalidade['title'];
            }
            foreach (informes::listar() as $informe) {
                $linhas[] = [
                    $entidade,
                    $informe['id'],
                    $informe['title'],
                    (string) ($tipos[(int) $informe['tipoid']] ?? ''),
                    (string) ($modalidades[(int) $informe['informemodalidadeid']] ?? ''),
                    $informe['checklist'] ? json_encode($informe['checklist'], JSON_UNESCAPED_UNICODE) : '',
                ];
            }
            return $linhas;
        }

        if ($entidade === 'quadro') {
            foreach (especialidades::listar_quadros() as $quadro) {
                $linhas[] = [$entidade, $quadro['id'], $quadro['title'],
                    (string) ($quadro['description'] ?? ''), (string) ($quadro['sigla'] ?? '')];
            }
            return $linhas;
        }

        if ($entidade === 'certificacao') {
            foreach (especialidades::listar_certificacoes() as $certificacao) {
                $linhas[] = [$entidade, $certificacao['id'], $certificacao['title'],
                    (string) ($certificacao['description'] ?? ''), $certificacao['sigla']];
            }
            return $linhas;
        }

        if ($entidade === 'especialidade') {
            foreach (especialidades::listar_especialidades() as $especialidade) {
                $quadros = array_map(
                    static fn(int $id): string => self::token_registro(especialidades::TABELA_QUADRO, $id),
                    $especialidade['quadroids']
                );
                $linhas[] = [
                    $entidade,
                    $especialidade['id'],
                    $especialidade['title'],
                    (string) ($especialidade['description'] ?? ''),
                    (string) ($especialidade['sigla'] ?? ''),
                    implode('|', array_filter($quadros, 'strlen')),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'competencia') {
            foreach (competencias::listar_competencias() as $competencia) {
                $linhas[] = [$entidade, $competencia['id'], $competencia['title'],
                    (string) ($competencia['description'] ?? '')];
            }
            return $linhas;
        }

        if ($entidade === 'perfil') {
            foreach (competencias::listar_perfis() as $perfil) {
                $lista = array_map(
                    static fn(int $id): string => self::token_registro(competencias::TABELA_COMPETENCIA, $id),
                    $perfil['competenciaids']
                );
                $linhas[] = [
                    $entidade,
                    $perfil['id'],
                    $perfil['title'],
                    (string) ($perfil['description'] ?? ''),
                    (string) ($perfil['sigla'] ?? ''),
                    implode('|', array_filter($lista, 'strlen')),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'funcao_cognitiva') {
            foreach (competencias::listar_funcoes_cognitivas() as $funcao) {
                $linhas[] = [
                    $entidade,
                    $funcao['id'],
                    $funcao['title'],
                    (string) ($funcao['description'] ?? ''),
                    (string) ($funcao['sigla'] ?? ''),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'contexto') {
            foreach (estrutura::listar_contextos() as $contexto) {
                $lista = array_map(
                    static fn(int $id): string => self::token_registro(estrutura::TABELA_OCUPACAO, $id),
                    $contexto['ocupacaoids']
                );
                $listaCompetencias = array_map(
                    static fn(int $id): string => self::token_registro(competencias::TABELA_COMPETENCIA, $id),
                    $contexto['competenciaids']
                );
                $linhas[] = [
                    $entidade,
                    $contexto['id'],
                    $contexto['title'],
                    (string) ($contexto['description'] ?? ''),
                    (string) ($contexto['sigla'] ?? ''),
                    implode('|', array_filter($lista, 'strlen')),
                    implode('|', array_filter($listaCompetencias, 'strlen')),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'agenda') {
            foreach (programacao::listar()['agendas'] as $agenda) {
                $linhas[] = [$entidade, $agenda['id'], $agenda['title'],
                    (string) ($agenda['description'] ?? '')];
            }
            return $linhas;
        }

        if ($entidade === 'horario_modalidade') {
            foreach (programacao::listar()['modalidades'] as $modalidade) {
                $linhas[] = [
                    $entidade,
                    $modalidade['id'],
                    $modalidade['title'],
                    json_encode($modalidade['eventos'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'programacao') {
            foreach (programacao::listar()['programacoes'] as $item) {
                // A agenda nasce com uma programação vazia; só entra no CSV a
                // que já tem modalidade de horário e dias configurados.
                if ((int) $item['modalidadeid'] <= 0 || (int) $item['totaldias'] === 0) {
                    continue;
                }
                $detalhe = programacao::detalhar(programacao::PROGRAMACAO, (int) $item['id']);
                $dias = [];
                foreach ($detalhe['dias'] as $dia) {
                    $eventos = [];
                    foreach ($dia['eventos'] as $evento) {
                        $eventos[] = [
                            'name' => $evento['name'],
                            'starttime' => $evento['starttime'],
                            'endtime' => $evento['endtime'],
                            'unidadeids' => $evento['unidadeids'],
                        ];
                    }
                    $dias[] = ['data' => date('Y-m-d', (int) $dia['data']), 'eventos' => $eventos];
                }
                $linhas[] = [
                    $entidade,
                    $item['id'],
                    $item['agendacode'],
                    $item['modalidadecode'],
                    json_encode($dias, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'publicacao_modalidade') {
            $tipos = $DB->get_records_menu(enquetes::TABELA_TIPO, null, '', 'id, title');
            foreach (publicacoes::listar_modalidades() as $modalidade) {
                $linhas[] = [
                    $entidade,
                    $modalidade['id'],
                    $modalidade['title'],
                    (string) ($tipos[(int) $modalidade['tipoid']] ?? ''),
                    $modalidade['template'],
                    json_encode($modalidade['slots'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'publicacao') {
            foreach (publicacoes::listar() as $item) {
                $modalidade = publicacoes::detalhar_modalidade((int) $item['modalidadeid']);
                $valores = publicacoes::valores((int) $item['id']);
                $exportados = [];
                foreach ($modalidade['slots'] as $slot) {
                    $exportados[$slot['token']] = self::valor_publicacao_exportado(
                        $slot['tipo'], $valores[$slot['token']] ?? '');
                }
                $linhas[] = [
                    $entidade,
                    $item['id'],
                    $modalidade['title'],
                    // Perfis que veem o aviso no Avisos; vazio = todos os perfis.
                    implode('|', $item['perfis'] ?? []),
                    json_encode($exportados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'vinculo') {
            foreach (estrutura::listar_vinculos() as $vinculo) {
                $username = $DB->get_field('user', 'username', ['id' => (int) $vinculo['userid']]);
                $ocupacoes = array_map(
                    static fn(int $id): string => self::token_registro(estrutura::TABELA_OCUPACAO, $id),
                    $vinculo['ocupacaoids']
                );
                $setores = array_map(
                    static fn(int $id): string => self::token_registro(estrutura::TABELA_SETOR, $id),
                    $vinculo['setorids']
                );
                $linhas[] = [
                    $entidade,
                    $vinculo['id'],
                    (string) $username,
                    implode('|', array_filter($ocupacoes, 'strlen')),
                    implode('|', array_filter($setores, 'strlen')),
                ];
            }
            return $linhas;
        }

        if (in_array($entidade, ['curriculo_modulo_tipo', 'curriculo_periodo_tipo', 'curriculo_avaliacao_tipo'], true)) {
            $chave = match ($entidade) {
                'curriculo_modulo_tipo' => 'modulos',
                'curriculo_periodo_tipo' => 'periodos',
                default => 'avaliacaotipos',
            };
            foreach (curriculos::listar()[$chave] as $item) {
                $linhas[] = [$entidade, $item['id'], $item['title'],
                    (string) ($item['description'] ?? '')];
            }
            return $linhas;
        }

        if ($entidade === 'curriculo_campo') {
            foreach (curriculos::listar()['campos'] as $item) {
                $linhas[] = [$entidade, $item['id'], $item['title'],
                    (string) ($item['description'] ?? '')];
            }
            return $linhas;
        }

        if ($entidade === 'curriculo') {
            foreach (curriculos::listar()['curriculos'] as $item) {
                $linhas[] = [$entidade, $item['id'], $item['title'],
                    (string) ($item['description'] ?? ''),
                    (int) $item['datainicio'] > 0 ? date('d/m/Y', (int) $item['datainicio']) : ''];
            }
            return $linhas;
        }

        if ($entidade === 'curriculo_vinculo') {
            foreach (curriculos::listar()['vinculos'] as $vinculo) {
                $cursos = [];
                foreach ($vinculo['courseids'] as $courseid) {
                    $token = self::token_curso((int) $courseid);
                    if ($token !== '') {
                        $cursos[] = $token;
                    }
                }
                $linhas[] = [
                    $entidade,
                    $vinculo['id'],
                    self::codigo_registro(curriculos::TABELA_CURRICULO, (int) $vinculo['curriculoid']),
                    self::codigo_registro(unidades::TABELA_UNIDADE, (int) $vinculo['unidadecurricularid']),
                    (string) $vinculo['cargahoraria'],
                    (string) ($vinculo['camponome'] ?? ''),
                    self::codigo_registro(curriculos::TABELA_MODULO, (int) $vinculo['modulotipoid']),
                    self::codigo_registro(curriculos::TABELA_PERIODO, (int) $vinculo['periodotipoid']),
                    implode('|', $cursos),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'curriculo_prerequisito') {
            foreach (curriculos::listar()['vinculos'] as $vinculo) {
                $prerequisitos = array_map(
                    static fn(int $id): string => self::token_registro(unidades::TABELA_UNIDADE, $id),
                    $vinculo['prerequisitoids']
                );
                $prerequisitos = array_filter($prerequisitos, 'strlen');
                // Vínculo sem pré-requisito não gera linha: importar as mesmas
                // linhas de volta restaura exatamente o que foi exportado.
                if (!$prerequisitos) {
                    continue;
                }
                $linhas[] = [
                    $entidade,
                    $vinculo['id'],
                    self::codigo_registro(curriculos::TABELA_CURRICULO, (int) $vinculo['curriculoid']),
                    self::codigo_registro(unidades::TABELA_UNIDADE, (int) $vinculo['unidadecurricularid']),
                    implode('|', $prerequisitos),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'curriculo_avaliacao') {
            $temquiz = $DB->get_manager()->table_exists('quiz');
            foreach (curriculos::listar()['avaliacoes'] as $avaliacao) {
                $unidades = array_map(
                    static fn(int $id): string => self::token_registro(unidades::TABELA_UNIDADE, $id),
                    $avaliacao['unidadecurricularids']
                );
                $ementas = array_map(
                    static fn(int $id): string => self::token_registro(unidades::TABELA_EMENTA, $id),
                    $avaliacao['ementaids']
                );
                $tipos = array_map(
                    static fn(int $id): string => self::token_registro(curriculos::TABELA_AVALIACAO_TIPO, $id),
                    $avaliacao['avaliacaotipoids']
                );
                // Sem a tabela do quiz no site não há o que exportar na coluna.
                $quizzes = $temquiz ? array_map(
                    static fn(int $id): string => self::token_registro('quiz', $id),
                    $avaliacao['quizids']
                ) : [];
                $linhas[] = [
                    $entidade,
                    $avaliacao['id'],
                    $avaliacao['title'],
                    (string) ($avaliacao['description'] ?? ''),
                    $avaliacao['sigla'],
                    implode('|', array_filter($ementas, 'strlen')),
                    implode('|', array_filter($unidades, 'strlen')),
                    implode('|', array_filter($tipos, 'strlen')),
                    implode('|', array_filter($quizzes, 'strlen')),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'curso_tipo') {
            foreach (cursos::listar()['tipos'] as $item) {
                $linhas[] = [$entidade, $item['id'], $item['title'],
                    (string) ($item['description'] ?? '')];
            }
            return $linhas;
        }

        if ($entidade === 'curso') {
            foreach (cursos::listar()['cursos'] as $curso) {
                $linhas[] = [
                    $entidade,
                    $curso['id'],
                    $curso['title'],
                    (string) ($curso['description'] ?? ''),
                    $curso['sigla'],
                    self::codigo_registro(cursos::TABELA_TIPO, (int) $curso['tipoid']),
                    $curso['datainicio'] > 0 ? date('d/m/Y', (int) $curso['datainicio']) : '',
                    $curso['datafim'] > 0 ? date('d/m/Y', (int) $curso['datafim']) : '',
                ];
            }
            return $linhas;
        }

        if ($entidade === 'projeto') {
            foreach (projetos::listar()['projetos'] as $item) {
                // A regra é exportada com o código da modalidade, no mesmo
                // formato JSON da importação (o id fica só no `id` da linha).
                $regranota = [];
                foreach ($item['regranota'] as $linhaRegra) {
                    $regranota[] = [
                        'tipocodigo' => self::codigo_registro(curriculos::TABELA_AVALIACAO_TIPO,
                            (int) $linhaRegra['tipoid']),
                        'peso' => $linhaRegra['peso'],
                    ];
                }
                $linhas[] = [$entidade, $item['id'], $item['title'],
                    (string) ($item['description'] ?? ''), $item['sigla'], $item['frequencia'],
                    json_encode($regranota, JSON_UNESCAPED_UNICODE)];
            }
            return $linhas;
        }

        if ($entidade === 'curso_vinculo') {
            foreach (cursos::listar()['vinculos'] as $vinculo) {
                $turmas = array_map(
                    static fn(int $id): string => self::token_registro('local_gestaoacademica_turma', $id),
                    $vinculo['turmaids']
                );
                $especialidades = array_map(
                    static fn(int $id): string => self::token_registro(especialidades::TABELA_ESPECIALIDADE, $id),
                    $vinculo['especialidadeids']
                );
                $linhas[] = [
                    $entidade,
                    $vinculo['id'],
                    self::codigo_registro(cursos::TABELA_CURSO, (int) $vinculo['cursoid']),
                    self::codigo_registro(projetos::TABELA, (int) $vinculo['projetoid']),
                    self::codigo_registro(curriculos::TABELA_CURRICULO, (int) $vinculo['curriculoid']),
                    self::codigo_registro(competencias::TABELA_PERFIL, (int) $vinculo['perfilid']),
                    implode('|', array_filter($turmas, 'strlen')),
                    implode('|', array_filter($especialidades, 'strlen')),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'lista_presenca') {
            foreach (listas_presenca::listar_listas() as $resumo) {
                $enqueteid = (int) $resumo['enqueteid'];
                // Sem a linha satélite a lista não tem detalhe: fica fora do arquivo.
                if (!$DB->record_exists(listas_presenca::TABELA_LISTA, ['enqueteid' => $enqueteid])) {
                    continue;
                }
                $detalhe = listas_presenca::detalhar_lista($enqueteid);
                $eventos = [];
                foreach ($detalhe['eventos'] as $evento) {
                    $eventos[] = [
                        'data' => date('Y-m-d', (int) $evento['data']),
                        'starttime' => (string) $evento['starttime'],
                        'endtime' => (string) $evento['endtime'],
                        'name' => (string) $evento['nome'],
                    ];
                }
                $presencas = [];
                foreach ($detalhe['alunos'] as $aluno) {
                    $motivolegendaid = (int) ($aluno['motivolegendaid'] ?? 0);
                    $presencas[] = [
                        'usuario' => (string) $DB->get_field('user', 'username', ['id' => (int) $aluno['userid']]),
                        'presenca' => (string) $aluno['presenca'],
                        // Motivo de ausência: o código da legenda, o mesmo token que a
                        // importação aceita. Ausente sem motivo sai com a célula vazia.
                        'motivo' => $motivolegendaid > 0
                            ? self::codigo_registro('local_gestaoacademica_legenda', $motivolegendaid) : '',
                    ];
                }
                // A coluna `responsavel` é o **docente designado** que assina a lista;
                // o acesso irregular e o docente ausente voltam no arquivo para a
                // reimportação reproduzir a mesma lista.
                $docenteid = (int) ($detalhe['docenteid'] ?? 0);
                $linhas[] = [
                    $entidade,
                    $enqueteid,
                    $detalhe['title'],
                    self::codigo_registro(enquetes::TABELA_TIPO, (int) $detalhe['tipoid']),
                    (string) $detalhe['projetocode'],
                    $docenteid > 0 ? (string) $DB->get_field('user', 'username', ['id' => $docenteid]) : '',
                    !empty($detalhe['acessoirregular']) ? 'Sim' : 'Não',
                    !empty($detalhe['docenteausente']) ? 'Sim' : 'Não',
                    (string) $detalhe['observacoes'],
                    json_encode($eventos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    json_encode($presencas, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'legenda') {
            foreach (legendas::listar() as $legenda) {
                $linhas[] = [
                    $entidade,
                    $legenda['id'],
                    $legenda['title'],
                    (string) ($legenda['description'] ?? ''),
                    (string) ($legenda['sigla'] ?? ''),
                    !empty($legenda['motivoausencia']) ? 'Sim' : 'Não',
                    !empty($legenda['fatoobservado']) ? 'Sim' : 'Não',
                ];
            }
            return $linhas;
        }

        if ($entidade === 'diario') {
            foreach (diarios::listar() as $resumo) {
                $detalhe = diarios::detalhar((int) $resumo['id']);
                // Os fatos do diário são o snapshot das legendas: o código do fato
                // é o da legenda que o originou.
                $codigos = [];
                foreach ($detalhe['fatos'] as $fato) {
                    $codigos[(int) $fato['legendaid']] = (string) $fato['title'];
                }
                $alunos = [];
                foreach ($detalhe['alunos'] as $aluno) {
                    $marcados = [];
                    foreach ($aluno['fatolegendaids'] as $legendaid) {
                        if (isset($codigos[$legendaid])) {
                            $marcados[] = $codigos[$legendaid];
                        }
                    }
                    $alunos[] = [
                        'usuario' => (string) $DB->get_field('user', 'username',
                            ['id' => (int) $aluno['userid']]),
                        'observacao' => (string) $aluno['observacao'],
                        'fatos' => $marcados,
                    ];
                }
                $eventos = [];
                foreach ($detalhe['eventos'] as $evento) {
                    $eventos[] = [
                        'data' => date('Y-m-d', (int) $evento['data']),
                        'starttime' => (string) $evento['starttime'],
                        'endtime' => (string) $evento['endtime'],
                        'name' => (string) $evento['nome'],
                    ];
                }
                // Conteúdos curriculares do diário: o código do conteúdo é o título.
                $conteudos = [];
                foreach ($detalhe['conteudos'] ?? [] as $conteudo) {
                    $conteudos[] = (string) $conteudo['title'];
                }
                $metodologias = [];
                foreach ($detalhe['metodologias'] ?? [] as $metodologia) {
                    $metodologias[] = (string) $metodologia['title'];
                }
                $ementas = [];
                foreach ($detalhe['ementas'] ?? [] as $ementa) {
                    $ementas[] = (string) $ementa['title'];
                }
                $linhas[] = [
                    $entidade,
                    $resumo['id'],
                    (string) $detalhe['title'],
                    self::codigo_registro(enquetes::TABELA_TIPO, (int) $detalhe['tipoid']),
                    self::token_curso((int) $detalhe['cursoid']),
                    json_encode($eventos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    implode('|', $ementas),
                    implode('|', $conteudos),
                    implode('|', $metodologias),
                    json_encode($alunos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'metodologia') {
            foreach (metodologias::listar() as $metodologia) {
                $linhas[] = [
                    $entidade,
                    $metodologia['id'],
                    $metodologia['title'],
                    (string) ($metodologia['description'] ?? ''),
                    (string) ($metodologia['sigla'] ?? ''),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'competencia_modalidade') {
            foreach (competencia_modalidades::listar() as $modalidade) {
                $linhas[] = [
                    $entidade,
                    $modalidade['id'],
                    $modalidade['title'],
                    (string) ($modalidade['sigla'] ?? ''),
                    (string) ($modalidade['description'] ?? ''),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'docencia') {
            // O docente sai pelo username (o que a importação espera) e as
            // unidades pelo Título, com `Nome#id` quando o título se repete.
            foreach (docencias::listar() as $docencia) {
                $unidades = [];
                foreach ($docencia['unidadeids'] as $unidadeid) {
                    $unidades[] = self::token_registro('local_gestaoacademica_unidade_curricular', $unidadeid);
                }
                // Ocupações e setores da designação, como tokens (Título ou Título#id).
                $ocupacoes = array_map(
                    static fn(int $id): string => self::token_registro(estrutura::TABELA_OCUPACAO, $id),
                    comum::ids_array($docencia['ocupacaoids'] ?? '')
                );
                $setores = array_map(
                    static fn(int $id): string => self::token_registro(estrutura::TABELA_SETOR, $id),
                    comum::ids_array($docencia['setorids'] ?? '')
                );
                $certificacoes = array_map(
                    static fn(int $id): string => self::token_registro(especialidades::TABELA_CERTIFICACAO, $id),
                    comum::ids_array($docencia['certificacaoids'] ?? '')
                );
                $linhas[] = [
                    $entidade,
                    $docencia['id'],
                    $docencia['title'],
                    (string) ($docencia['description'] ?? ''),
                    (string) $DB->get_field('user', 'username', ['id' => (int) $docencia['userid']]),
                    implode('|', array_filter($unidades, 'strlen')),
                    (string) (int) ($docencia['unidadesemvigor'] ?? 0),
                    implode('|', array_filter($ocupacoes, 'strlen')),
                    implode('|', array_filter($setores, 'strlen')),
                    implode('|', array_filter($certificacoes, 'strlen')),
                    date('d/m/Y', (int) $docencia['datainicio']),
                    date('d/m/Y', (int) $docencia['datafim']),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'ocupacao') {
            // A ocupação leva as certificações e os perfis por competências dela como
            // tokens (código, nome ou `Nome#id`), os mesmos aceitos na importação.
            foreach (estrutura::listar_ocupacoes() as $ocupacao) {
                $certificacoes = array_map(
                    static fn(int $id): string => self::token_registro(especialidades::TABELA_CERTIFICACAO, $id),
                    $ocupacao['certificacaoids']
                );
                $perfis = array_map(
                    static fn(int $id): string => self::token_registro(competencias::TABELA_PERFIL, $id),
                    $ocupacao['perfilids']
                );
                $linhas[] = [
                    $entidade,
                    $ocupacao['id'],
                    $ocupacao['title'],
                    (string) ($ocupacao['description'] ?? ''),
                    implode('|', array_filter($certificacoes, 'strlen')),
                    implode('|', array_filter($perfis, 'strlen')),
                ];
            }
            return $linhas;
        }

        // Ação é identificada por código e sigla; o setor leva também a descrição.
        foreach (estrutura::listar($entidade === 'acao' ? estrutura::TABELA_ACAO : estrutura::TABELA_SETOR) as $item) {
            $linha = [$entidade, $item->id, $item->title];
            if ($entidade === 'setor') {
                $linha[] = (string) ($item->description ?? '');
            }
            $linha[] = (string) ($item->sigla ?? '');
            $linhas[] = $linha;
        }
        return $linhas;
    }

    /**
     * Valor de um slot do aviso no formato aceito pela importação.
     *
     * As listas saem na ordem das linhas e mantêm as repetições: a posição é o
     * pareamento (pessoa + ocupação + unidade), então deduplicar aqui perderia
     * linhas na reimportação (`comum::ids_lista()`).
     *
     * @param string $tipo tipo do slot (texto, usuarios, ocupacoes ou data)
     * @param mixed $valor valor normalizado gravado (ids, data ou texto)
     * @return string
     */
    private static function valor_publicacao_exportado(string $tipo, $valor): string {
        global $DB;
        if ($tipo === publicacoes::USUARIOS) {
            $usuarios = [];
            foreach (comum::ids_lista($valor) as $uid) {
                $username = $DB->get_field('user', 'username', ['id' => $uid]);
                if ($username) {
                    $usuarios[] = (string) $username;
                }
            }
            return implode('|', $usuarios);
        }
        if ($tipo === publicacoes::OCUPACOES) {
            $ocupacoes = array_map(
                static fn(int $id): string => self::token_registro(estrutura::TABELA_OCUPACAO, $id),
                comum::ids_lista($valor)
            );
            return implode('|', array_filter($ocupacoes, 'strlen'));
        }
        if ($tipo === publicacoes::ACOES) {
            return implode('|', publicacoes::rotulos_acoes($valor));
        }
        if ($tipo === publicacoes::UNIDADES) {
            $unidades = array_map(
                static fn(int $id): string => self::token_registro(unidades::TABELA_UNIDADE, $id),
                comum::ids_lista($valor)
            );
            return implode('|', array_filter($unidades, 'strlen'));
        }
        if ($tipo === publicacoes::DATA) {
            $texto = trim((string) $valor);
            if ($texto === '') {
                return '';
            }
            $data = \DateTime::createFromFormat('Y-m-d', $texto);
            return $data ? $data->format('d/m/Y') : $texto;
        }
        return (string) $valor;
    }

    /**
     * Valores de exemplo do aviso, um por slot do primeira modalidade cadastrada.
     *
     * @param int $userid usuário usado nos slots de lista
     * @return array token => valor
     */
    private static function valores_exemplo_publicacao(int $userid): array {
        global $DB;
        $slots = $DB->get_field_select(publicacoes::TABELA_MODALIDADE, 'slots', '1 = 1', [], IGNORE_MULTIPLE);
        $slots = json_decode((string) $slots, true);
        if (!is_array($slots) || !$slots) {
            return ['texto' => 'Texto de exemplo'];
        }
        $usuario = $userid > 0 ? (string) $DB->get_field('user', 'username', ['id' => $userid]) : '';
        $ocupacao = (string) $DB->get_field_select(estrutura::TABELA_OCUPACAO, 'title', '1 = 1', [], IGNORE_MULTIPLE);
        $unidade = (string) $DB->get_field_select(unidades::TABELA_UNIDADE, 'title', '1 = 1', [], IGNORE_MULTIPLE);
        $valores = [];
        foreach ($slots as $slot) {
            $token = (string) ($slot['token'] ?? 'texto');
            $tipo = (string) ($slot['tipo'] ?? publicacoes::TEXTO);
            $valores[$token] = match ($tipo) {
                publicacoes::USUARIOS => $usuario,
                publicacoes::OCUPACOES => $ocupacao,
                publicacoes::ACOES => publicacoes::ACOES_FIXAS[0],
                publicacoes::UNIDADES => $unidade,
                publicacoes::DATA => date('d/m/Y'),
                default => 'Texto de exemplo',
            };
        }
        return $valores;
    }

    /**
     * Linha de exemplo da modalidade, com valores que a importação aceita.
     *
     * @param string $entidade
     * @param int $userid
     * @return array
     */
    private static function linha_exemplo(string $entidade, int $userid): array {
        global $DB;
        $codigo = (self::PREFIXO_CODIGO[$entidade] ?? 'EXEM') . '9001';
        $eu = $userid > 0 ? (string) $DB->get_field('user', 'username', ['id' => $userid]) : '';
        $eu = $eu !== '' ? $eu : 'usuario';
        // Subturma por token (Nome#id quando o nome se repete): o exemplo precisa ser reimportável.
        $subturmaid = (int) $DB->get_field_select('local_gestaoacademica_subturma', 'id', '1 = 1', [], IGNORE_MULTIPLE);
        $subturmaToken = $subturmaid > 0
            ? self::token_registro('local_gestaoacademica_subturma', $subturmaid)
            : 'Subturma9001';

        // Grupo, turma e subturma: o exemplo traz as colunas atuais do cadastro —
        // usuários e a relação do tipo (coortes/grupos/turmas) — com um token que a
        // importação consegue resolver, para o arquivo baixado ser reimportável.
        $coorteExemplo = '';
        $coorteid = (int) $DB->get_field_select('cohort', 'id', '1 = 1', [], IGNORE_MULTIPLE);
        if ($coorteid > 0) {
            $coorte = $DB->get_record('cohort', ['id' => $coorteid], 'id, idnumber', IGNORE_MISSING);
            $coorteExemplo = $coorte && (string) $coorte->idnumber !== ''
                ? (string) $coorte->idnumber : (string) $coorteid;
        }

        return match ($entidade) {
            'grupo' => [$entidade, '0', $codigo, 'Grupo de exemplo', $eu, $coorteExemplo],
            'turma' => [$entidade, '0', $codigo, 'Turma de exemplo', $eu,
                self::token_ou_exemplo('local_gestaoacademica_grupo', 'Grupo9001')],
            'subturma' => [$entidade, '0', $codigo, 'Subturma de exemplo', $eu,
                self::token_ou_exemplo('local_gestaoacademica_turma', 'Turma9001')],
            'modalidade' => [
                $entidade,
                '0',
                $codigo,
                self::codigo_ou_exemplo_modalidade(enquetes::TABELA_TIPO, 'Modalidade de fluxo 9001', 'enquete'),
                json_encode([['tipo' => 'escala10', 'enunciado' => 'Como você avalia o atendimento?']], JSON_UNESCAPED_UNICODE),
            ],
            'enquete' => [
                $entidade,
                '0',
                (string) ($DB->get_field_select(enquetes::TABELA_MODALIDADE, 'title', '1 = 1', [], IGNORE_MULTIPLE) ?: 'Modalidade_de_enquete_9001'),
                $subturmaToken,
                $eu,
                // Unidade didática da enquete: opcional, então o exemplo mostra vazio.
                '',
                date('d/m/Y'),
                date('d/m/Y', time() + 30 * DAYSECS),
                'Não',
            ],
            'ocupacao' => [$entidade, '0', $codigo, 'Ocupação de exemplo',
                self::codigo_ou_exemplo(especialidades::TABELA_CERTIFICACAO, 'Certificação_9001'),
                self::codigo_ou_exemplo(competencias::TABELA_PERFIL, 'Perfil_de_egresso_9001')],
            'setor' => [$entidade, '0', $codigo, 'Setor de exemplo', 'SET'],
            'acao' => [$entidade, '0', $codigo, 'Ação_'],
            'publicacao_modalidade' => [
                $entidade,
                '0',
                $codigo,
                self::codigo_ou_exemplo_modalidade(enquetes::TABELA_TIPO, 'Modalidade de fluxo 9001', 'publicacao'),
                '{{usuarios}} foi designado para {{ocupacoes}}',
                json_encode([
                    ['token' => 'usuarios', 'tipo' => publicacoes::USUARIOS],
                    ['token' => 'ocupacoes', 'tipo' => publicacoes::OCUPACOES],
                ], JSON_UNESCAPED_UNICODE),
            ],
            'publicacao' => [
                $entidade,
                '0',
                (string) ($DB->get_field_select(publicacoes::TABELA_MODALIDADE, 'title',
                    '1 = 1', [], IGNORE_MULTIPLE) ?: 'Modalidade_de_aviso_9001'),
                'comum|docente',
                json_encode(self::valores_exemplo_publicacao($userid), JSON_UNESCAPED_UNICODE),
            ],
            'curriculo_modulo_tipo' => [$entidade, '0', $codigo, 'Módulo de exemplo'],
            'curriculo_periodo_tipo' => [$entidade, '0', $codigo, 'Período de exemplo'],
            'curriculo_campo' => [$entidade, '0', $codigo, 'Campo de exemplo'],
            'curriculo' => [$entidade, '0', $codigo, 'Currículo de exemplo', date('d/m/Y')],
            'curriculo_vinculo' => [
                $entidade,
                '0',
                self::codigo_ou_exemplo(curriculos::TABELA_CURRICULO, 'Currículo_9001'),
                self::token_ou_exemplo(unidades::TABELA_UNIDADE, 'Unidade_didática_9001'),
                '80',
                self::codigo_ou_exemplo(curriculos::TABELA_CAMPO, 'Campo_curricular_9001'),
                self::codigo_ou_exemplo(curriculos::TABELA_MODULO, 'Módulo_9001'),
                self::codigo_ou_exemplo(curriculos::TABELA_PERIODO, 'Período_9001'),
                '',
            ],
            'curriculo_prerequisito' => [
                $entidade,
                '0',
                self::codigo_ou_exemplo(curriculos::TABELA_CURRICULO, 'Currículo_9001'),
                self::token_ou_exemplo(unidades::TABELA_UNIDADE, 'Unidade_didática_9001'),
                self::token_outra_unidade(),
            ],
            'curriculo_avaliacao_tipo' => [$entidade, '0', $codigo, 'Modalidade de avaliação de exemplo'],
            'curriculo_avaliacao' => [
                $entidade,
                '0',
                $codigo,
                'Avaliação da aprendizagem de exemplo',
                'AVA',
                self::token_ou_exemplo(unidades::TABELA_EMENTA, 'Ementa_9001'),
                self::token_ou_exemplo(unidades::TABELA_UNIDADE, 'Unidade_didática_9001'),
                self::token_ou_exemplo(curriculos::TABELA_AVALIACAO_TIPO, 'Modalidade_de_avaliação_9001'),
                '',
            ],
            'curso_tipo' => [$entidade, '0', $codigo, 'Modalidade de curso de exemplo'],
            'curso' => [
                $entidade,
                '0',
                $codigo,
                'Curso de exemplo',
                'CURSO',
                self::codigo_ou_exemplo(cursos::TABELA_TIPO, 'Modalidade_de_curso_9001'),
                date('d/m/Y'),
                date('d/m/Y', strtotime('+1 year')),
            ],
            'projeto' => [$entidade, '0', $codigo, 'Projeto de exemplo', 'PPC', '75',
                '[{"tipocodigo": "Modalidade_de_avaliação_9001", "peso": 2}, '
                . '{"tipocodigo": "Modalidade_de_avaliação_9002", "peso": 3}]'],
            'curso_vinculo' => [
                $entidade,
                '0',
                self::codigo_ou_exemplo(cursos::TABELA_CURSO, 'Curso_9001'),
                self::codigo_ou_exemplo(projetos::TABELA, 'Projeto_9001'),
                self::codigo_ou_exemplo(curriculos::TABELA_CURRICULO, 'Currículo_9001'),
                self::codigo_ou_exemplo(competencias::TABELA_PERFIL, 'Perfil_de_egresso_9001'),
                self::token_ou_exemplo('local_gestaoacademica_turma', 'Turma9001'),
                self::token_ou_exemplo(especialidades::TABELA_ESPECIALIDADE, 'Especialidade_9001'),
            ],
            'legenda' => [
                $entidade,
                '0',
                $codigo,
                'Legenda de exemplo',
                'FAT',
                'Não',
                'Sim',
            ],
            'diario' => [
                $entidade,
                '0',
                'Diário_de_instrução_9001',
                self::codigo_ou_exemplo_modalidade(enquetes::TABELA_TIPO, 'Modalidade de fluxo 9001', 'diario'),
                (string) ($DB->get_field_select('course', 'fullname', 'id > 1', [], IGNORE_MULTIPLE)
                    ?: 'Curso exemplo'),
                json_encode(self::eventos_exemplo_lista(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                '',
                '',
                '',
                json_encode([['usuario' => $eu, 'observacao' => '', 'fatos' => []]],
                    JSON_UNESCAPED_UNICODE),
            ],
            'metodologia' => [
                $entidade,
                '0',
                $codigo,
                'Metodologia de exemplo',
                'MTD',
            ],
            'competencia_modalidade' => [
                $entidade,
                '0',
                $codigo,
                'MDC',
                'Competência comportamental',
            ],
            'docencia' => [
                $entidade,
                '0',
                $codigo,
                'Designação de exemplo',
                $eu,
                (string) ($DB->get_field_select('local_gestaoacademica_unidade_curricular', 'title',
                    '1 = 1', [], IGNORE_MULTIPLE) ?: 'Unidade_didática_9001'),
                '1',
                self::token_ou_exemplo(estrutura::TABELA_OCUPACAO, 'Ocupação9001'),
                self::token_ou_exemplo(estrutura::TABELA_SETOR, 'Setor9001'),
                self::token_ou_exemplo(especialidades::TABELA_CERTIFICACAO, 'Certificação9001'),
                date('d/m/Y'),
                date('d/m/Y', time() + 365 * DAYSECS),
            ],
            'lista_presenca' => [
                $entidade,
                '0',
                'Lista_de_presença_9001',
                self::codigo_ou_exemplo_modalidade(enquetes::TABELA_TIPO, 'Modalidade de fluxo 9001', 'lista_presenca'),
                self::codigo_ou_exemplo(projetos::TABELA, 'Projeto_9001'),
                $eu,
                'Não',
                'Não',
                '',
                json_encode(self::eventos_exemplo_lista(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                json_encode([['usuario' => $eu, 'presenca' => 'P', 'motivo' => '']], JSON_UNESCAPED_UNICODE),
            ],
            'vinculo' => [$entidade, '0', $eu, '', ''],
            'tipo_uc' => [$entidade, '0', $codigo],
            'unidade' => [
                $entidade,
                '0',
                $codigo,
                'Unidade de exemplo',
                // Sigla opcional, como no formulário.
                'UD',
                // Categoria fixa: o tipo é criado na importação, sem depender de cadastro prévio.
                unidades::TIPOS_UNIDADE[0],
            ],
            'ementa' => [
                $entidade,
                '0',
                $codigo,
                'Ementa de exemplo',
                self::token_ou_exemplo(unidades::TABELA_UNIDADE, 'Unidade_didática_9001'),
            ],
            'elemento' => [
                $entidade,
                '0',
                $codigo,
                'Conteúdo de exemplo',
                self::token_ou_exemplo(unidades::TABELA_EMENTA, 'Ementa_9001'),
                'Te/Pr',
                self::token_ou_exemplo(competencias::TABELA_COMPETENCIA, 'COMP9001'),
                self::token_ou_exemplo(unidades::TABELA_TIPO_CONTEUDO, 'Conceitual'),
            ],
            'fluxo_tipo' => [$entidade, '0', $codigo,
                implode('|', enquetes::MODALIDADES), 'analise:' . $eu . '|arquivamento:' . $eu],
            'informe_modalidade' => [
                $entidade,
                '0',
                $codigo,
                'Modalidade de check-list de exemplo',
                '[{"ordem": 1, "texto": "Documentação anexada"}]',
            ],
            'informe_modalidade_texto' => [
                $entidade,
                '0',
                $codigo,
                self::codigo_ou_exemplo_modalidade(enquetes::TABELA_TIPO, 'Modalidade de fluxo 9001', 'informe'),
                '[{"nome": "Relato", "tipo": "texto"}, {"nome": "Responsável", "tipo": "input"}]',
            ],
            'informe' => [
                $entidade,
                '0',
                'Informe_9001',
                self::codigo_ou_exemplo_modalidade(enquetes::TABELA_TIPO, 'Modalidade de fluxo 9001', 'informe'),
                '',
                '',
            ],
            'quadro' => [$entidade, '0', $codigo, 'Quadro de exemplo', 'QDR'],
            'certificacao' => [$entidade, '0', $codigo, 'Certificação de exemplo', 'Certificação_'],
            'especialidade' => [
                $entidade,
                '0',
                $codigo,
                'Especialidade de exemplo',
                'ESP',
                self::token_ou_exemplo(especialidades::TABELA_QUADRO, 'Quadro_9001'),
            ],
            'competencia' => [
                $entidade,
                '0',
                $codigo,
                'Competência de exemplo',
            ],
            'perfil' => [
                $entidade,
                '0',
                $codigo,
                'Perfil de exemplo',
                'PER',
                self::token_ou_exemplo(competencias::TABELA_COMPETENCIA, 'COMP9001'),
            ],
            'funcao_cognitiva' => [
                $entidade,
                '0',
                $codigo,
                'Função cognitiva de exemplo',
                'FCOG',
            ],
            'contexto' => [
                $entidade,
                '0',
                $codigo,
                'Contexto ocupacional de exemplo',
                'CTX',
                self::token_ou_exemplo(estrutura::TABELA_OCUPACAO, 'Ocupação_9001'),
                self::token_ou_exemplo(competencias::TABELA_COMPETENCIA, 'COMP9001'),
            ],
            'agenda' => [$entidade, '0', $codigo, 'Agenda de exemplo'],
            'horario_modalidade' => [
                $entidade,
                '0',
                $codigo,
                json_encode([
                    ['name' => 'Aula', 'starttime' => '08:00', 'endtime' => '10:00'],
                ], JSON_UNESCAPED_UNICODE),
            ],
            'programacao' => [
                $entidade,
                '0',
                (string) ($DB->get_field_select(programacao::TABELA_AGENDA, 'title',
                    '1 = 1', [], IGNORE_MULTIPLE) ?: 'Agenda_9001'),
                (string) ($DB->get_field_select(programacao::TABELA_MODALIDADE, 'title',
                    '1 = 1', [], IGNORE_MULTIPLE) ?: 'Modalidade_de_horário_9001'),
                json_encode([[
                    'data' => date('Y-m-d'),
                    'eventos' => [['name' => 'Aula', 'starttime' => '08:00', 'endtime' => '10:00',
                        'unidadeids' => []]],
                ]], JSON_UNESCAPED_UNICODE),
            ],
            'neuro_atividade' => [
                $entidade,
                '0',
                self::token_ou_exemplo('local_gestaoacademica_unidade_curricular', 'Unidade_didática_9001'),
                (string) ($DB->get_field_select('course', 'fullname', 'id > 1', [], IGNORE_MULTIPLE)
                    ?: 'Curso exemplo'),
                neuro_atividades::AREAS[neuro_atividades::AREA_PADRAO],
                '',
                '',
            ],
            'livro_notas' => array_merge([$entidade, '0'], avaliacao_aprendizagem::exemplo_csv()),
        };
    }

    /**
     * Valida a entidade do CSV. Entidade desconhecida não chega às telas nem ao banco.
     *
     * @param string $entidade
     * @return void
     */
    private static function validar_entidade(string $entidade): void {
        if (!in_array($entidade, self::ENTIDADES, true)) {
            throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica');
        }
    }

    /**
     * Resolve todos os vínculos de uma linha conforme o tipo. Usa uma busca por campo,
     * sem consulta por coorte. Devolve os ids e os tokens que não existem.
     *
     * @param array $linha
     * @param string $tipo
     * @return array ['vinculos' => array, 'nao_encontrados' => string[]]
     */
    public static function resolver_vinculos(array $linha, string $tipo): array {
        $mapa = match ($tipo) {
            'grupo' => [
                'userids' => ['usuarios', 'user', 'username'],
                'cohortids' => ['coortes', 'cohort', 'idnumber'],
            ],
            'turma' => [
                'userids' => ['usuarios', 'user', 'username'],
                'groupids' => ['grupos', 'local_gestaoacademica_grupo', 'title'],
            ],
            default => [
                'userids' => ['usuarios', 'user', 'username'],
                'turmaids' => ['turmas', 'local_gestaoacademica_turma', 'title'],
            ],
        };
        $vinculos = [];
        $naoEncontrados = [];
        foreach ($mapa as $destino => [$coluna, $tabela, $campo]) {
            $resultado = self::resolver_ids((string) ($linha[$coluna] ?? ''), $tabela, $campo);
            $vinculos[$destino] = $resultado['ids'];
            foreach ($resultado['nao_encontrados'] as $token) {
                $naoEncontrados[] = $coluna . ':' . $token;
            }
        }
        return ['vinculos' => $vinculos, 'nao_encontrados' => $naoEncontrados];
    }

    /**
     * Resolve uma lista de tokens separados por | em ids. Cada token é um id numérico
     * ou um nome. Token não encontrado vira erro, nunca é descartado em silêncio.
     *
     * @param string $valor tokens separados por |
     * @param string $tabela tabela ou 'user' / 'cohort'
     * @param string $campo campo de busca por nome
     * @param bool $deduplicar remove ids repetidos (falso só no aviso, onde a posição é a linha)
     * @return array ['ids' => int[], 'nao_encontrados' => string[]]
     */
    public static function resolver_ids(string $valor, string $tabela, string $campo, bool $deduplicar = true): array {
        global $DB;
        $ids = [];
        $naoEncontrados = [];
        foreach (array_filter(array_map('trim', explode('|', $valor)), 'strlen') as $token) {
            if (ctype_digit($token)) {
                // Id numérico: confirma que o registro existe.
                if ($DB->record_exists($tabela, ['id' => (int) $token])) {
                    $ids[] = (int) $token;
                } else {
                    $naoEncontrados[] = $token;
                }
                continue;
            }
            // Nome#id: o id desambigua nomes repetidos sem renomear o registro. O nome
            // precisa bater com o registro de id informado, senão é erro.
            if (preg_match('/^(.+)#(\d+)$/', $token, $partes)) {
                if ($DB->record_exists($tabela, ['id' => (int) $partes[2], $campo => $partes[1]])) {
                    $ids[] = (int) $partes[2];
                } else {
                    $naoEncontrados[] = $token;
                }
                continue;
            }
            // Nome: exige correspondência única. Zero ou mais de um registro vira erro,
            // para não vincular ao registro errado.
            $registros = $DB->get_records($tabela, [$campo => $token], '', 'id');
            if (count($registros) === 1) {
                $ids[] = (int) reset($registros)->id;
            } elseif (count($registros) > 1) {
                $naoEncontrados[] = $token . ' (ambíguo: ' . count($registros) . ' registros)';
            } else {
                $naoEncontrados[] = $token;
            }
        }
        // Aviso: as listas são pareadas por linha, então a repetição é
        // significativa e `$deduplicar` fica falso; nas demais entidades a lista
        // é um conjunto de escolhas do multiselect.
        return ['ids' => $deduplicar ? array_values(array_unique($ids)) : $ids,
            'nao_encontrados' => $naoEncontrados];
    }

    /**
     * Token de um registro existente ou o código de exemplo, quando a tabela está vazia.
     *
     * @param string $tabela
     * @param string $exemplo
     * @return string
     */
    private static function token_ou_exemplo(string $tabela, string $exemplo): string {
        global $DB;
        $id = (int) $DB->get_field_select($tabela, 'id', '1 = 1', [], IGNORE_MULTIPLE);
        return $id > 0 ? self::token_registro($tabela, $id) : $exemplo;
    }

    /**
     * Token de um registro: Nome#id quando o nome se repete, senão só o nome.
     *
     * @param string $tabela
     * @param int $id
     * @return string
     */
    private static function token_registro(string $tabela, int $id): string {
        global $DB;
        $registro = $DB->get_record($tabela, ['id' => $id], 'id, title', IGNORE_MISSING);
        if (!$registro) {
            return '';
        }
        $repetido = $DB->count_records($tabela, ['title' => $registro->title]) > 1;
        return $repetido ? $registro->title . '#' . $registro->id : $registro->title;
    }

    /**
     * Valida e converte uma linha para os dados que o serviço da entidade espera.
     *
     * @param array $linha linha já mapeada pelo cabeçalho
     * @param string $entidade
     * @return array ['dados' => array, 'erros' => string[]]
     */
    private static function preparar(array $linha, string $entidade): array {
        if ($linha['tipo'] !== $entidade) {
            return ['dados' => [], 'erros' => ['Tipo "' . $linha['tipo'] . '" não corresponde a "' . $entidade . '".']];
        }
        // Só exige Nome/Dispersão de quem tem a coluna no cabeçalho da entidade: o
        // Título (`codigo`) é o rótulo das etapas que deixaram de pedir Nome (§6). A
        // lista fixa de isenções esquecia entidades (enquete, modalidade, cadastros
        // de base) e recusava com “Informe o nome.” todo arquivo delas — inclusive o
        // do botão **Baixar arquivo de exemplo**. A regra agora sai do próprio
        // cabeçalho, que já é a fonte do arquivo.
        if (in_array('nome', self::CABECALHOS[$entidade], true) && $linha['nome'] === '') {
            return ['dados' => [], 'erros' => ['Informe o nome.']];
        }
        // Enquete tem código automático: a coluna é informativa e não é exigida na importação.
        // A metodologia didática também não exige: vazia, o serviço gera o próximo Metodologia_
        // (preenchida, o código digitado é o que fica — o campo é editável na tela).
        if ($entidade !== 'metodologia' && !in_array($entidade, self::CODIGO_AUTOMATICO, true)
                && !in_array($entidade, ['programacao', 'neuro_atividade', 'livro_notas'], true)
                && $linha['codigo'] === '') {
            return ['dados' => [], 'erros' => ['Informe o código.']];
        }

        return match ($entidade) {
            'grupo', 'turma', 'subturma' => self::preparar_cadastro($linha, $entidade),
            'modalidade' => self::preparar_modalidade($linha),
            'enquete' => self::preparar_enquete($linha),
            'setor' => ['dados' => [
                'title' => $linha['codigo'],
                'description' => (string) ($linha['descricao'] ?? ''),
                'sigla' => (string) ($linha['sigla'] ?? ''),
            ], 'erros' => []],
            'ocupacao' => self::preparar_ocupacao($linha),
            // A ação tem sigla própria no cadastro (o cabeçalho dela traz a coluna),
            // como a certificação. Sem esta rota a linha caía
            // no `default` (vínculo) e a prévia cobrava um usuário que a etapa não tem.
            'acao' => ['dados' => [
                'title' => $linha['codigo'],
                'sigla' => (string) ($linha['sigla'] ?? ''),
            ], 'erros' => []],
            'tipo_uc' => self::preparar_simples($linha, true),
            'unidade' => self::preparar_unidade($linha),
            'ementa' => self::preparar_ementa($linha),
            'elemento' => self::preparar_elemento($linha),
            'fluxo_tipo' => self::preparar_tipo($linha),
            'informe_modalidade' => self::preparar_simples_itens($linha),
            'informe_modalidade_texto' => self::preparar_modalidade_informe_texto($linha),
            'informe' => self::preparar_informe($linha),
            'quadro' => self::preparar_simples($linha),
            'certificacao' => self::preparar_certificacao($linha),
            'especialidade' => self::preparar_especialidade($linha),
            'competencia' => self::preparar_competencia($linha),
            'perfil' => self::preparar_perfil($linha),
            'funcao_cognitiva' => self::preparar_funcao_cognitiva($linha),
            'contexto' => self::preparar_contexto($linha),
            // Agenda não tem coluna de nome no arquivo, mas leva a descrição.
            'agenda' => self::preparar_agenda($linha),
            'horario_modalidade' => self::preparar_horario_modalidade($linha),
            'publicacao_modalidade' => self::preparar_publicacao_modalidade($linha),
            'publicacao' => self::preparar_publicacao($linha),
            'curriculo_modulo_tipo', 'curriculo_periodo_tipo', 'curriculo_campo',
                'curriculo_avaliacao_tipo', 'curso_tipo' => self::preparar_simples($linha, true),
            'projeto' => self::preparar_simples($linha),
            'curriculo' => self::preparar_curriculo($linha),
            'curriculo_vinculo' => self::preparar_curriculo_vinculo($linha),
            'curriculo_prerequisito' => self::preparar_curriculo_prerequisito($linha),
            'curriculo_avaliacao' => self::preparar_curriculo_avaliacao($linha),
            'curso' => self::preparar_curso($linha),
            'curso_vinculo' => self::preparar_curso_vinculo($linha),
            'lista_presenca' => self::preparar_lista_presenca($linha),
            'legenda' => self::preparar_legenda($linha),
            'diario' => self::preparar_diario($linha),
            'metodologia' => self::preparar_metodologia($linha),
            'competencia_modalidade' => self::preparar_competencia_modalidade($linha),
            'docencia' => self::preparar_docencia($linha),
            'neuro_atividade' => self::preparar_neuro_atividade($linha),
            'livro_notas' => self::preparar_livro_notas($linha),
            default => $entidade === 'programacao'
                ? self::preparar_programacao($linha)
                : self::preparar_vinculo($linha),
        };
    }

    /**
     * Grupo, turma e subturma: nome, código, descrição e vínculos resolvidos.
     *
     * @param array $linha
     * @param string $entidade
     * @return array
     */
    private static function preparar_cadastro(array $linha, string $entidade): array {
        $resolucao = self::resolver_vinculos($linha, $entidade);
        $erros = [];
        foreach ($resolucao['nao_encontrados'] as $token) {
            $erros[] = 'Vínculo não encontrado: ' . $token;
        }
        // A tela carrega os usuários do vínculo assim que ele é escolhido: a turma
        // traz os usuários dos grupos e a subturma os das turmas. O arquivo pode
        // deixar `usuarios` vazio (a coluna é o snapshot do multiselect), então a
        // importação aplica a mesma regra — sem isso a turma importada nasceria sem
        // usuários enquanto o mesmo cadastro feito na tela viria preenchido.
        if (in_array($entidade, ['turma', 'subturma'], true)
                && empty($resolucao['vinculos']['userids'])) {
            $resolucao['vinculos']['userids'] = $entidade === 'turma'
                ? gestor::usuarios_de_grupos($resolucao['vinculos']['groupids'] ?? [])
                : gestor::usuarios_de_turmas($resolucao['vinculos']['turmaids'] ?? []);
        }
        return ['dados' => [
            'title' => $linha['codigo'],
            'description' => (string) ($linha['descricao'] ?? ''),
        ] + $resolucao['vinculos'], 'erros' => $erros];
    }

    /**
     * Tipo de enquete: fluxo no formato analise:usuario|arquivamento:usuario.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_tipo(array $linha): array {
        $fila = self::tarefas_do_csv((string) $linha['tarefas']);
        $modalidades = self::modalidades_do_csv((string) $linha['modalidades']);
        return ['dados' => [
            'title' => $linha['codigo'],
            'modalidades' => $modalidades['modalidades'],
            'tarefas' => $fila['tarefas'],
        ], 'erros' => array_merge($fila['erros'], $modalidades['erros'])];
    }

    /**
     * Modalidades da modalidade de fluxo, separadas por `|` e escritas por nome ou código.
     *
     * A importação sempre cria o tipo: sem ao menos uma modalidade ela não
     * apareceria em dropdown nenhum, então a linha é recusada (§11).
     *
     * @param string $valor
     * @return array ['modalidades' => string[], 'erros' => string[]]
     */
    private static function modalidades_do_csv(string $valor): array {
        $mapa = [
            'enquete' => 'enquete',
            'informe' => 'informe',
            'publicacao' => 'publicacao',
            'aviso' => 'publicacao',
            'lista_presenca' => 'lista_presenca',
            'lista de presenca' => 'lista_presenca',
            'lista de presença' => 'lista_presenca',
            'diario' => 'diario',
            'diário' => 'diario',
            'diario de instrucao' => 'diario',
            'diário de instrução' => 'diario',
        ];
        $modalidades = [];
        $erros = [];
        foreach (array_filter(array_map('trim', explode('|', $valor)), 'strlen') as $token) {
            $codigo = $mapa[\core_text::strtolower($token)] ?? '';
            if ($codigo === '') {
                $erros[] = 'Modalidade inválida: ' . $token
                    . ' (use enquete, informe, publicacao, lista_presenca ou diario).';
                continue;
            }
            if (!in_array($codigo, $modalidades, true)) {
                $modalidades[] = $codigo;
            }
        }
        if (!$modalidades && !$erros) {
            $erros[] = 'Informe ao menos uma modalidade da modalidade de fluxo.';
        }
        return ['modalidades' => $modalidades, 'erros' => $erros];
    }

    /**
     * Fila de tarefas do tipo, no formato `analise:usuario|arquivamento:usuario`.
     *
     * A validação da ordem (1+ análises e exatamente 1 arquivamento no fim) não
     * fica aqui: é a de `tarefas::normalizar()`, a mesma do formulário.
     *
     * @param string $valor
     * @return array ['tarefas' => array, 'erros' => string[]]
     */
    private static function tarefas_do_csv(string $valor): array {
        $tarefas = [];
        $erros = [];
        foreach (array_filter(array_map('trim', explode('|', $valor)), 'strlen') as $token) {
            $partes = explode(':', $token, 2);
            if (count($partes) !== 2) {
                $erros[] = 'Tarefa inválida: ' . $token . ' (use analise:usuario ou arquivamento:usuario).';
                continue;
            }
            $papel = strtolower(trim($partes[0]));
            $userid = self::usuario_por_token(trim($partes[1]));
            if (!$userid) {
                $erros[] = 'Usuário não encontrado: ' . trim($partes[1]);
                continue;
            }
            $tarefas[] = ['tipo' => $papel, 'userid' => $userid];
        }
        if (!$erros) {
            try {
                $tarefas = tarefas::normalizar($tarefas);
            } catch (\moodle_exception $e) {
                $erros[] = $e->getMessage();
            }
        }
        return ['tarefas' => $tarefas, 'erros' => $erros];
    }

    /**
     * Modalidade: perguntas em JSON, como na exportação.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_modalidade(array $linha): array {
        // A modalidade carrega a modalidade de fluxo: é ela que define a fila da enquete.
        $tipoid = self::id_por_token_modalidade(enquetes::TABELA_TIPO,
            (string) $linha['tipocodigo'], informes::MODALIDADE);
        if (!$tipoid) {
            return ['dados' => [], 'erros' => [
                'Modalidade de fluxo não encontrado: ' . ($linha['tipocodigo'] ?: '(vazio)'),
            ]];
        }
        $perguntas = json_decode((string) $linha['perguntas'], true);
        if (!is_array($perguntas)) {
            return ['dados' => [], 'erros' => [
                'Perguntas inválidas: informe um JSON com tipo e enunciado, como '
                . '[{"tipo":"escala10","enunciado":"Pergunta"}].',
            ]];
        }
        try {
            $perguntas = enquetes::validar_perguntas($perguntas);
        } catch (\moodle_exception $e) {
            return ['dados' => [], 'erros' => [$e->getMessage()]];
        }
        return ['dados' => [
            'title' => $linha['codigo'],
            'tipoid' => $tipoid,
            'perguntas' => $perguntas,
        ], 'erros' => []];
    }

    /**
     * Modalidade de informe (MINF): modalidade de fluxo por código e campos em JSON.
     *
     * Cada campo do informe tem `nome` e `tipo` (`texto` para a textarea e `input`
     * para a linha única), como no formulário. O tipo ausente vira `texto`, o
     * mesmo padrão das modalidades cadastradas antes de o tipo existir.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_modalidade_informe_texto(array $linha): array {
        $erros = [];
        $tipoid = self::id_por_token_modalidade(enquetes::TABELA_TIPO,
            (string) $linha['tipocodigo'], informes::MODALIDADE);
        if (!$tipoid) {
            $erros[] = 'Modalidade de fluxo não encontrado: ' . ($linha['tipocodigo'] ?: '(vazio)');
        }
        $areas = [];
        $bruto = trim((string) $linha['campos']);
        if ($bruto === '') {
            $erros[] = 'Informe ao menos um campo do informe.';
        } else {
            $campos = json_decode($bruto, true);
            if (!is_array($campos)) {
                $erros[] = 'Campos inválidos: informe um JSON de lista com nome e tipo, como '
                    . '[{"nome":"Relato","tipo":"texto"}].';
            } else {
                foreach ($campos as $campo) {
                    $nome = trim((string) (is_array($campo) ? ($campo['nome'] ?? '') : $campo));
                    if ($nome === '') {
                        continue;
                    }
                    $tipo = \core_text::strtolower(trim((string) (is_array($campo) ? ($campo['tipo'] ?? '') : '')));
                    if ($tipo === '') {
                        $tipo = 'texto';
                    }
                    if (!in_array($tipo, informes::TIPOS_CAMPO, true)) {
                        $erros[] = 'Tipo de campo inválido em "' . $nome . '": use texto ou input.';
                        continue;
                    }
                    $areas[] = ['nome' => $nome, 'tipo' => $tipo];
                }
                if (!$areas && !$erros) {
                    $erros[] = 'Informe ao menos um campo do informe.';
                }
            }
        }
        return ['dados' => [
            'title' => $linha['codigo'],
            'tipoid' => $tipoid,
            'areas' => $areas,
        ], 'erros' => $erros];
    }

    /**
     * Enquete: tipo e modalidade por código, subturmas por nome/id, usuários extras
     * acrescentados, datas e anonimato.
     *
     * O código da enquete é gerado pelo sistema; a coluna existe só como referência.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_enquete(array $linha): array {
        $erros = [];
        // O tipo da enquete vem da modalidade (a etapa Tipo de enquete saiu da UI).
        $modalidadeid = self::id_por_codigo(enquetes::TABELA_MODALIDADE, $linha['modalidadecodigo']);
        if (!$modalidadeid) {
            $erros[] = 'Modalidade de enquete não encontrado: ' . ($linha['modalidadecodigo'] ?: '(vazio)');
        }
        $subturmas = self::resolver_ids((string) ($linha['subturmas'] ?? ''),
            'local_gestaoacademica_subturma', 'title');
        foreach ($subturmas['nao_encontrados'] as $token) {
            $erros[] = 'Subturma não encontrada: ' . $token;
        }
        if (!$subturmas['ids']) {
            $erros[] = 'Informe ao menos uma subturma.';
        }
        // Usuários da coluna `usuarios` são acrescentados à lista das subturmas.
        $usuarios = self::resolver_ids((string) ($linha['usuarios'] ?? ''), 'user', 'username');
        foreach ($usuarios['nao_encontrados'] as $token) {
            $erros[] = 'Usuário não encontrado: ' . $token;
        }
        // Unidade didática da enquete: opcional, por Título (ou `Título#id`).
        $unidade = self::resolver_ids((string) ($linha['unidadecodigo'] ?? ''), unidades::TABELA_UNIDADE, 'title');
        foreach ($unidade['nao_encontrados'] as $token) {
            $erros[] = 'Unidade didática não encontrada: ' . $token;
        }
        $inicio = self::timestamp_data($linha['datainicio']);
        $fim = self::timestamp_data($linha['datafim'], true);
        if ($inicio === null) {
            $erros[] = 'Data de abertura inválida (use dd/mm/aaaa).';
        }
        if ($fim === null) {
            $erros[] = 'Data de encerramento inválida (use dd/mm/aaaa).';
        }
        if ($inicio !== null && $fim !== null && $fim < $inicio) {
            $erros[] = 'A data de encerramento deve ser igual ou posterior à de abertura.';
        }
        return ['dados' => [
            'modalidadeid' => (int) $modalidadeid,
            'subturmaids' => $subturmas['ids'],
            'adicionados' => $usuarios['ids'],
            'removidos' => [],
            'unidadeid' => (int) ($unidade['ids'][0] ?? 0),
            'datainicio' => $linha['datainicio'],
            'datafim' => $linha['datafim'],
            'anonima' => in_array(strtolower($linha['anonima']), ['sim', '1', 'true', 's'], true) ? 1 : 0,
        ], 'erros' => $erros];
    }

    /**
     * Unidade didática: tipo pelo código (Tipo_de_unidade_0001) cadastrado antes.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_unidade(array $linha): array {
        $erros = [];
        $tipocodigo = trim((string) $linha['tipocodigo']);
        // O arquivo não tem coluna `nome`: o Título (código) é o rótulo (§6).
        $codigo = trim((string) ($linha['codigo'] ?? ''));
        // Sigla opcional da unidade, validada pelo serviço (até 8 caracteres).
        $sigla = trim((string) ($linha['sigla'] ?? ''));
        // As quatro categorias fixas criam o tipo na importação, como no formulário;
        // o código de um tipo já cadastrado continua aceito (é o que a exportação traz).
        if (in_array($tipocodigo, unidades::TIPOS_UNIDADE, true)) {
            return ['dados' => [
                'title' => $codigo,
                'name' => $codigo,
                'description' => (string) ($linha['descricao'] ?? ''),
                'tiponome' => $tipocodigo,
                'sigla' => $sigla,
            ], 'erros' => []];
        }
        $tipoid = self::id_por_codigo(unidades::TABELA_TIPO, $tipocodigo);
        if (!$tipoid) {
            $erros[] = 'Tipo de unidade didática não encontrado: ' . ($tipocodigo ?: '(vazio)');
        }
        return ['dados' => [
            'title' => $codigo,
            'name' => $codigo,
            'description' => (string) ($linha['descricao'] ?? ''),
            'tipoid' => (int) $tipoid,
            'sigla' => $sigla,
        ], 'erros' => $erros];
    }

    /**
     * Ementa: unidades didáticas por nome/id, como as listas do gestor.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_ementa(array $linha): array {
        $erros = [];
        $unidades = self::resolver_ids((string) $linha['unidades'], unidades::TABELA_UNIDADE, 'title');
        foreach ($unidades['nao_encontrados'] as $token) {
            $erros[] = 'Unidade didática não encontrada: ' . $token;
        }
        return ['dados' => [
            'description' => (string) ($linha['descricao'] ?? ''),
            'unidadecurricularids' => $unidades['ids'],
        ], 'erros' => $erros];
    }

    /**
     * Conteúdo curricular: ementas e competências por nome/id.
     *
     * @param array $linha
     * @return array
     */
    /**
     * Booleano do CSV: Sim/Não (também aceita 1/0, true/false e s/n).
     *
     * O campo vazio é falso: a natureza (Te/Pr) é opcional no conteúdo de
     * aprendizagem, então as duas células vazias gravam o conteúdo sem marcação.
     *
     * @param string $valor
     * @return int 1 ou 0
     */
    private static function sim_nao(string $valor): int {
        return in_array(trim(\core_text::strtolower($valor)), ['sim', '1', 'true', 's'], true) ? 1 : 0;
    }

    /**
     * Texto da coluna Te/Pr do conteúdo curricular, como a lista e o formulário
     * mostram: Te, Pr ou as duas.
     *
     * @param bool $teoria
     * @param bool $pratica
     * @return string
     */
    private static function tepr(bool $teoria, bool $pratica): string {
        if ($teoria && $pratica) {
            return 'Te/Pr';
        }
        if ($teoria) {
            return 'Te';
        }
        return $pratica ? 'Pr' : '';
    }

    /**
     * Natureza do conteúdo curricular lida da célula Te/Pr.
     *
     * Aceita Te, Pr e as duas marcações juntas ("Te/Pr", "Te - Pr", "Te e Pr").
     * A célula vazia grava o conteúdo sem natureza, como o campo opcional do
     * formulário.
     *
     * @param string $valor
     * @return array{teoria: int, pratica: int}
     */
    private static function natureza(string $valor): array {
        $texto = \core_text::strtolower(trim($valor));
        $texto = strtr($texto, [
            'á' => 'a', 'ã' => 'a', 'â' => 'a', 'à' => 'a',
            'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o',
            'ú' => 'u', 'ç' => 'c',
        ]);
        $partes = preg_split('/[^a-z]+/', $texto, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $natureza = ['teoria' => 0, 'pratica' => 0];
        foreach ($partes as $parte) {
            if (in_array($parte, ['te', 'teoria', 'teorica', 'teoricas', 'teorico', 'teoricos'], true)) {
                $natureza['teoria'] = 1;
            }
            if (in_array($parte, ['pr', 'pratica', 'praticas', 'pratico', 'praticos'], true)) {
                $natureza['pratica'] = 1;
            }
        }
        return $natureza;
    }

    private static function preparar_elemento(array $linha): array {
        $erros = [];
        $ementas = self::resolver_ids((string) $linha['ementas'], unidades::TABELA_EMENTA, 'title');
        foreach ($ementas['nao_encontrados'] as $token) {
            $erros[] = 'Ementa não encontrada: ' . $token;
        }
        if (!$ementas['ids']) {
            $erros[] = 'Informe ao menos uma ementa.';
        }
        $competencias = self::resolver_ids((string) $linha['competencias'], competencias::TABELA_COMPETENCIA, 'title');
        foreach ($competencias['nao_encontrados'] as $token) {
            $erros[] = 'Competência não encontrada: ' . $token;
        }
        // As competências são opcionais no conteúdo curricular (§16).
        $tiposconteudo = self::resolver_ids((string) $linha['tiposconteudo'], unidades::TABELA_TIPO_CONTEUDO, 'name');
        foreach ($tiposconteudo['nao_encontrados'] as $token) {
            $erros[] = 'Tipo de conteúdo curricular não encontrado: ' . $token;
        }
        // Tipo de conteúdo e natureza (Te/Pr) são opcionais, como no formulário: as
        // células podem vir vazias, e o que vier precisa existir/marcar. A natureza
        // vem numa coluna só, igual à lista.
        $natureza = self::natureza((string) ($linha['tepr'] ?? ''));
        return ['dados' => [
            'description' => (string) ($linha['descricao'] ?? ''),
            'ementaids' => $ementas['ids'],
            'competenciaids' => $competencias['ids'],
            'tipoconteudoids' => $tiposconteudo['ids'],
            'teoria' => $natureza['teoria'],
            'pratica' => $natureza['pratica'],
        ], 'erros' => $erros];
    }

    /**
     * Próximo código de uma entidade cujo código é gerado pelo sistema.
     *
     * As entidades do currículo e a enquete não aparecem aqui: os próprios
     * serviços geram o código e ignoram o valor recebido.
     *
     * @param string $entidade
     * @return string código, ou string vazia quando o serviço gera sozinho
     */
    private static function codigo_automatico(string $entidade): string {
        return match ($entidade) {
            'fluxo_tipo' => informes::proximo_codigo('tipo'),
            'informe_modalidade' => informes::proximo_codigo('modalidade'),
            'informe_modalidade_texto' => informes::proximo_codigo('modalidadetexto'),
            'quadro' => especialidades::proximo_codigo('quadro'),
            'especialidade' => especialidades::proximo_codigo('especialidade'),
            'certificacao' => especialidades::proximo_codigo('certificacao'),
            'competencia' => competencias::proximo_codigo(competencias::COMPETENCIA),
            'perfil' => competencias::proximo_codigo(competencias::PERFIL),
            'funcao_cognitiva' => competencias::proximo_codigo(competencias::FUNCAO_COGNITIVA),
            'contexto' => estrutura::proximo_codigo(estrutura::CONTEXTO),
            'agenda' => programacao::proximo_codigo(programacao::AGENDA),
            'horario_modalidade' => programacao::proximo_codigo(programacao::MODALIDADE),
            'publicacao_modalidade' => publicacoes::proximo_codigo(),
            'legenda' => legendas::proximo_codigo(),
            'diario' => diarios::proximo_codigo(),
            'docencia' => docencias::proximo_codigo(),
            default => '',
        };
    }

    /**
     * Cadastros de nome, código e descrição (quadro, agenda e modalidade de horário).
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_simples(array $linha, bool $semNome = false): array {
        $dados = [
            'title' => $linha['codigo'],
        ];
        // Cadastro identificado pelo código: a coluna `nome` não existe no
        // arquivo e a gravação usa o próprio código como rótulo.
        if (!$semNome) {
            $dados['name'] = $linha['nome'];
        }
        // Só as etapas com coluna `sigla` no cabeçalho levam o valor (§16).
        if (array_key_exists('sigla', $linha)) {
            $dados['sigla'] = (string) $linha['sigla'];
        }
        // Descrição só entra nas etapas que a têm no cabeçalho.
        if (array_key_exists('descricao', $linha)) {
            $dados['description'] = (string) $linha['descricao'];
        }
        // Regra de frequência do projeto pedagógico (0 = sem regra): só números,
        // de 0 a 100, como no formulário. O serviço revalida na gravação.
        $erros = [];
        if (array_key_exists('frequencia', $linha)) {
            $texto = trim((string) $linha['frequencia']);
            if ($texto !== '' && (!ctype_digit($texto) || (int) $texto > 100)) {
                $erros[] = 'Regra de frequência inválida: informe um número inteiro entre 0 e 100.';
            }
            $dados['frequencia'] = $texto;
        }
        // Regra da nota da unidade: modalidades de avaliação e pesos, em JSON.
        if (array_key_exists('regranota', $linha)) {
            $texto = trim((string) $linha['regranota']);
            $dados['regranota'] = [];
            if ($texto !== '') {
                $lista = json_decode($texto, true);
                if (!is_array($lista)) {
                    $erros[] = 'Regra da nota inválida: envie uma lista JSON de modalidade e peso.';
                } else {
                    foreach ($lista as $item) {
                        $tipoid = self::id_por_token(curriculos::TABELA_AVALIACAO_TIPO,
                            (string) ($item['tipocodigo'] ?? ''));
                        if ($tipoid <= 0) {
                            $erros[] = 'Modalidade de avaliação não encontrada: '
                                . ($item['tipocodigo'] ?? '(vazio)');
                            continue;
                        }
                        $dados['regranota'][] = [
                            'tipoid' => $tipoid,
                            'peso' => $item['peso'] ?? '',
                        ];
                    }
                }
            }
        }
        return ['dados' => $dados, 'erros' => $erros];
    }

    /**
     * Certificação: nome, código, sigla e descrição, como no formulário.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_certificacao(array $linha): array {
        return ['dados' => [
            'title' => $linha['codigo'],
            'description' => (string) ($linha['descricao'] ?? ''),
            'sigla' => (string) ($linha['sigla'] ?? ''),
        ], 'erros' => []];
    }

    /**
     * Agenda: o código é o rótulo e não há coluna de nome no arquivo.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_agenda(array $linha): array {
        return ['dados' => [
            'title' => $linha['codigo'],
            'description' => (string) ($linha['descricao'] ?? ''),
        ], 'erros' => []];
    }

    /**
     * Informe: tipo por código, código próprio e descrição obrigatória.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_informe(array $linha): array {
        $erros = [];
        $tipoid = self::id_por_codigo(enquetes::TABELA_TIPO, $linha['tipocodigo']);
        if ($tipoid <= 0) {
            $erros[] = 'Modalidade de fluxo não encontrado: ' . ($linha['tipocodigo'] ?: '(vazio)');
        }
        // A modalidade de check-list é opcional: sem código, o informe entra sem itens.
        $informemodalidadeid = 0;
        if (trim((string) $linha['modalidadecodigo']) !== '') {
            $informemodalidadeid = self::id_por_codigo(informes::TABELA_MODALIDADE, $linha['modalidadecodigo']);
            if ($informemodalidadeid <= 0) {
                $erros[] = 'Modalidade de check-list não encontrado: ' . $linha['modalidadecodigo'];
            }
        }
        // A coluna `checklist` é o snapshot exportado: o `cumprido` de cada item é
        // preservado na reimportação. Sem ela, os itens vêm da modalidade escolhida.
        $checklist = [];
        if (trim((string) $linha['checklist']) !== '') {
            $itens = json_decode((string) $linha['checklist'], true);
            if (!is_array($itens)) {
                $erros[] = 'Check-list inválida: informe um JSON de lista com os itens.';
            } else {
                $checklist = self::itens_checklist($itens);
            }
        }
        return ['dados' => [
            'title' => $linha['codigo'],
            'tipoid' => $tipoid,
            'informemodalidadeid' => $informemodalidadeid,
            'checklist' => $checklist,
        ], 'erros' => $erros];
    }

    /**
     * Modalidade de check-list: nome, código automático e a lista de itens.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_simples_itens(array $linha): array {
        $erros = [];
        $itens = json_decode((string) $linha['itens'], true);
        if (!is_array($itens)) {
            $erros[] = 'Itens inválidos: informe um JSON de lista com os itens da check-list.';
        }
        $lista = is_array($itens) ? self::itens_checklist($itens) : [];
        if (!$lista) {
            $erros[] = 'Cadastre ao menos um item na check-list.';
        }
        return ['dados' => [
            'title' => $linha['codigo'],
            'description' => (string) ($linha['descricao'] ?? ''),
            'itens' => $lista,
        ], 'erros' => $erros];
    }

    /**
     * Normaliza a lista de itens da check-list vinda do CSV.
     *
     * Aceita o texto solto e o objeto {texto, cumprido} da exportação.
     *
     * @param array $itens
     * @return array lista de {texto, cumprido}
     */
    private static function itens_checklist(array $itens): array {
        $saida = [];
        foreach ($itens as $item) {
            $texto = trim((string) (is_array($item) ? ($item['texto'] ?? '') : $item));
            if ($texto === '') {
                continue;
            }
            $saida[] = [
                'texto' => $texto,
                'cumprido' => is_array($item) && !empty($item['cumprido']),
            ];
        }
        return $saida;
    }

    /**
     * Modalidade de aviso: tipo por código, template e slots em JSON.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_publicacao_modalidade(array $linha): array {
        $erros = [];
        $tipoid = self::id_por_codigo(enquetes::TABELA_TIPO, $linha['tipocodigo']);
        if ($tipoid <= 0) {
            $erros[] = 'Modalidade de fluxo não encontrado: ' . ($linha['tipocodigo'] ?: '(vazio)');
        }
        $slots = json_decode((string) $linha['slots'], true);
        if (!is_array($slots)) {
            $erros[] = 'Slots inválidos: informe um JSON como '
                . '[{"token":"usuarios","tipo":"usuarios"}].';
            $slots = [];
        }
        try {
            $slots = publicacoes::validar_template((string) $linha['template'], $slots);
        } catch (\moodle_exception $e) {
            $erros[] = $e->getMessage();
        }
        return ['dados' => [
            'title' => $linha['codigo'],
            'tipoid' => $tipoid,
            'template' => $linha['template'],
            'slots' => $slots,
        ], 'erros' => $erros];
    }

    /**
     * Aviso: modalidade por código e valores por token do template.
     *
     * `valores` é um JSON de objeto (token => valor): texto livre, data em
     * dd/mm/aaaa, usuários por username e ocupações por nome, com as listas
     * separadas por `|`.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_publicacao(array $linha): array {
        $erros = [];
        $modalidadeid = self::id_por_codigo(publicacoes::TABELA_MODALIDADE, $linha['modalidadecodigo']);
        if ($modalidadeid <= 0) {
            return ['dados' => [], 'erros' => [
                'Modalidade de aviso não encontrado: ' . ($linha['modalidadecodigo'] ?: '(vazio)'),
            ]];
        }
        $modalidade = publicacoes::detalhar_modalidade($modalidadeid);
        $valores = json_decode((string) $linha['valores'], true);
        if (!is_array($valores)) {
            return ['dados' => [], 'erros' => [
                'Valores inválidos: informe um JSON de objeto com um valor por token da modalidade.',
            ]];
        }

        // Perfis que veem o aviso no Avisos: célula vazia (todos) ou valores
        // separados por `|`. Perfil desconhecido é erro de prévia, como as demais
        // referências por nome (§16).
        $perfis = [];
        $tokensPerfis = is_array($linha['perfis'] ?? null)
            ? $linha['perfis'] : explode('|', (string) ($linha['perfis'] ?? ''));
        foreach (array_filter(array_map('trim', array_map('strval', $tokensPerfis)), 'strlen') as $tokenPerfil) {
            $perfil = publicacoes::perfil_valido($tokenPerfil);
            if ($perfil === '') {
                $erros[] = 'Perfil de visibilidade desconhecido: ' . $tokenPerfil;
                continue;
            }
            $perfis[] = $perfil;
        }

        $preparados = [];
        foreach ($modalidade['slots'] as $slot) {
            $token = $slot['token'];
            $bruto = $valores[$token] ?? '';
            if ($slot['tipo'] === publicacoes::USUARIOS) {
                $ids = [];
                $tokens = is_array($bruto) ? $bruto : explode('|', (string) $bruto);
                foreach (array_filter(array_map('trim', array_map('strval', $tokens)), 'strlen') as $item) {
                    $uid = self::usuario_por_token($item);
                    if ($uid <= 0) {
                        $erros[] = 'Usuário não encontrado: ' . $item;
                        continue;
                    }
                    $ids[] = $uid;
                }
                $preparados[$token] = $ids;
            } else if ($slot['tipo'] === publicacoes::OCUPACOES) {
                $lista = is_array($bruto) ? implode('|', array_map('strval', $bruto)) : (string) $bruto;
                // Sem deduplicar: a posição de cada ocupação é a linha do aviso.
                $ocupacoes = self::resolver_ids($lista, estrutura::TABELA_OCUPACAO, 'title', false);
                foreach ($ocupacoes['nao_encontrados'] as $item) {
                    $erros[] = 'Ocupação não encontrada: ' . $item;
                }
                $preparados[$token] = $ocupacoes['ids'];
            } else if ($slot['tipo'] === publicacoes::UNIDADES) {
                $lista = is_array($bruto) ? implode('|', array_map('strval', $bruto)) : (string) $bruto;
                // Sem deduplicar: a posição de cada unidade é a linha do aviso.
                $unidades = self::resolver_ids($lista, unidades::TABELA_UNIDADE, 'title', false);
                foreach ($unidades['nao_encontrados'] as $item) {
                    $erros[] = 'Unidade didática não encontrada: ' . $item;
                }
                $preparados[$token] = $unidades['ids'];
            } else {
                $preparados[$token] = (string) $bruto;
            }
        }

        return ['dados' => ['modalidadeid' => $modalidadeid, 'perfis' => $perfis, 'valores' => $preparados],
            'erros' => $erros];
    }

    /**
     * Ocupação: as certificações e os perfis por competências dela, por nome, id ou
     * token Nome#id.
     *
     * As duas listas são opcionais na tela; token desconhecido é erro de prévia, como
     * nas demais relações (§16).
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_ocupacao(array $linha): array {
        $erros = [];
        $certificacoes = self::resolver_ids($linha['certificacoes'], especialidades::TABELA_CERTIFICACAO, 'title');
        foreach ($certificacoes['nao_encontrados'] as $token) {
            $erros[] = 'Certificação não encontrada: ' . $token;
        }
        $perfis = self::resolver_ids($linha['perfis'], competencias::TABELA_PERFIL, 'title');
        foreach ($perfis['nao_encontrados'] as $token) {
            $erros[] = 'Perfil por competências não encontrado: ' . $token;
        }
        return ['dados' => [
            'title' => $linha['codigo'],
            'description' => (string) ($linha['descricao'] ?? ''),
            'certificacaoids' => $certificacoes['ids'],
            'perfilids' => $perfis['ids'],
        ], 'erros' => $erros];
    }

    /**
     * Especialidade: quadros por nome, id ou token Nome#id.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_especialidade(array $linha): array {
        $quadros = self::resolver_ids($linha['quadros'], especialidades::TABELA_QUADRO, 'title');
        $erros = [];
        foreach ($quadros['nao_encontrados'] as $token) {
            $erros[] = 'Quadro não encontrado: ' . $token;
        }
        return ['dados' => [
            'title' => $linha['codigo'],
            'description' => (string) ($linha['descricao'] ?? ''),
            'sigla' => (string) ($linha['sigla'] ?? ''),
            'quadroids' => $quadros['ids'],
        ], 'erros' => $erros];
    }

    /**
     * Competência: sem tipo, o próprio código a identifica.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_competencia(array $linha): array {
        return ['dados' => [
            'title' => $linha['codigo'],
            'description' => (string) ($linha['descricao'] ?? ''),
        ], 'erros' => []];
    }

    /**
     * Perfil: competências por nome, id ou token Nome#id.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_perfil(array $linha): array {
        $competencias = self::resolver_ids($linha['competencias'], competencias::TABELA_COMPETENCIA, 'title');
        $erros = [];
        foreach ($competencias['nao_encontrados'] as $token) {
            $erros[] = 'Competência não encontrada: ' . $token;
        }
        return ['dados' => [
            'title' => $linha['codigo'],
            'description' => (string) ($linha['descricao'] ?? ''),
            'sigla' => (string) ($linha['sigla'] ?? ''),
            'competenciaids' => $competencias['ids'],
        ], 'erros' => $erros];
    }

    /**
     * Função cognitiva: sem tipo, o próprio código a identifica.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_funcao_cognitiva(array $linha): array {
        return ['dados' => [
            'title' => $linha['codigo'],
            'description' => (string) ($linha['descricao'] ?? ''),
        ], 'erros' => []];
    }

    /**
     * Contexto ocupacional: ocupações e competências por nome, id ou token Nome#id.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_contexto(array $linha): array {
        $ocupacoes = self::resolver_ids($linha['ocupacoes'], estrutura::TABELA_OCUPACAO, 'title');
        $competencias = self::resolver_ids($linha['competencias'], competencias::TABELA_COMPETENCIA, 'title');
        $erros = [];
        foreach ($ocupacoes['nao_encontrados'] as $token) {
            $erros[] = 'Ocupação não encontrada: ' . $token;
        }
        if (!$ocupacoes['ids'] && trim((string) $linha['ocupacoes']) === '') {
            $erros[] = 'Informe ao menos uma ocupação.';
        }
        foreach ($competencias['nao_encontrados'] as $token) {
            $erros[] = 'Competência não encontrada: ' . $token;
        }
        return ['dados' => [
            'title' => $linha['codigo'],
            'description' => (string) ($linha['descricao'] ?? ''),
            'ocupacaoids' => $ocupacoes['ids'],
            'competenciaids' => $competencias['ids'],
        ], 'erros' => $erros];
    }

    /**
     * Modalidade de horário: eventos em JSON com nome, início e término.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_horario_modalidade(array $linha): array {
        $eventos = json_decode((string) $linha['eventos'], true);
        if (!is_array($eventos)) {
            return ['dados' => [], 'erros' => ['Eventos inválidos: informe um JSON de lista.']];
        }
        // A modalidade de horário é identificado pelo código: sem coluna de nome.
        return ['dados' => [
            'title' => $linha['codigo'],
            'eventos' => $eventos,
        ], 'erros' => []];
    }

    /**
     * Programação: agenda e modalidade por código, dias e eventos em JSON.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_programacao(array $linha): array {
        $erros = [];
        $agendaid = self::id_por_codigo(programacao::TABELA_AGENDA, $linha['agendacodigo']);
        if ($agendaid <= 0) {
            $erros[] = 'Agenda não encontrada: ' . ($linha['agendacodigo'] ?: '(vazio)');
        }
        $modalidadeid = self::id_por_codigo(programacao::TABELA_MODALIDADE, $linha['modalidadecodigo']);
        if ($modalidadeid <= 0) {
            $erros[] = 'Modalidade de horário não encontrado: ' . ($linha['modalidadecodigo'] ?: '(vazio)');
        }
        $dias = json_decode((string) $linha['dias'], true);
        if (!is_array($dias)) {
            $erros[] = 'Dias inválidos: informe um JSON de lista com data e eventos.';
        }
        return ['dados' => [
            'agendaid' => $agendaid,
            'modalidadeid' => $modalidadeid,
            'dias' => is_array($dias) ? $dias : [],
        ], 'erros' => $erros];
    }

    /**
     * Vínculo: usuário por username (ou id), ocupações e setores por nome/id.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_vinculo(array $linha): array {
        $erros = [];
        $userid = self::usuario_por_token($linha['usuario']);
        if (!$userid) {
            $erros[] = 'Usuário não encontrado: ' . ($linha['usuario'] ?: '(vazio)');
        }
        $ocupacoes = self::resolver_ids($linha['ocupacoes'], estrutura::TABELA_OCUPACAO, 'title');
        foreach ($ocupacoes['nao_encontrados'] as $token) {
            $erros[] = 'Ocupação não encontrada: ' . $token;
        }
        $setores = self::resolver_ids($linha['setores'], estrutura::TABELA_SETOR, 'title');
        foreach ($setores['nao_encontrados'] as $token) {
            $erros[] = 'Setor não encontrado: ' . $token;
        }
        return ['dados' => [
            'userid' => (int) $userid,
            'ocupacaoids' => $ocupacoes['ids'],
            'setorids' => $setores['ids'],
        ], 'erros' => $erros];
    }

    /**
     * Currículo: nome, código automático e a data de início obrigatória.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_curriculo(array $linha): array {
        $erros = [];
        if (trim((string) $linha['datainicio']) === '') {
            $erros[] = 'Informe a data de início.';
        } else if (self::timestamp_data((string) $linha['datainicio']) === null) {
            $erros[] = 'Data de início inválida (use dd/mm/aaaa).';
        }
        return ['dados' => [
            'title' => $linha['codigo'],
            'description' => (string) ($linha['descricao'] ?? ''),
            'datainicio' => (string) $linha['datainicio'],
        ], 'erros' => $erros];
    }

    /**
     * Vínculo do currículo: uma linha por unidade didática vinculada.
     *
     * O currículo, a unidade, o módulo e o tipo de período entram por
     * código, nome ou `Nome#id`; os cursos do Moodle são opcionais.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_curriculo_vinculo(array $linha): array {
        $erros = [];
        $curriculoid = self::id_por_token(curriculos::TABELA_CURRICULO, (string) $linha['curriculocodigo']);
        if (!$curriculoid) {
            $erros[] = 'Currículo não encontrado: ' . ($linha['curriculocodigo'] ?: '(vazio)');
        }
        $unidadeid = self::id_por_token(unidades::TABELA_UNIDADE, (string) $linha['unidadecodigo']);
        if (!$unidadeid) {
            $erros[] = 'Unidade didática não encontrada: ' . ($linha['unidadecodigo'] ?: '(vazio)');
        }
        $cargahoraria = trim((string) $linha['cargahoraria']);
        if ($cargahoraria === '' || !ctype_digit($cargahoraria)) {
            $erros[] = 'Informe a carga horária, somente com números.';
        }
        $campoid = self::id_por_token(curriculos::TABELA_CAMPO, (string) ($linha['campo'] ?? ''));
        if (!$campoid) {
            $erros[] = 'Campo curricular não encontrado: ' . ($linha['campo'] ?: '(vazio)');
        }
        $modulotipoid = self::id_por_token(curriculos::TABELA_MODULO, (string) $linha['modulocodigo']);
        if (!$modulotipoid) {
            $erros[] = 'Módulo não encontrado: ' . ($linha['modulocodigo'] ?: '(vazio)');
        }
        $periodotipoid = self::id_por_token(curriculos::TABELA_PERIODO, (string) $linha['periodocodigo']);
        if (!$periodotipoid) {
            $erros[] = 'Período não encontrado: ' . ($linha['periodocodigo'] ?: '(vazio)');
        }
        $cursos = self::resolver_ids((string) $linha['cursos'], 'course', 'fullname');
        foreach ($cursos['nao_encontrados'] as $token) {
            $erros[] = 'Curso do Moodle não encontrado: ' . $token;
        }
        if ($erros) {
            return ['dados' => [], 'erros' => $erros];
        }
        return ['dados' => [
            'curriculoid' => $curriculoid,
            'novo' => [
                'id' => 0,
                'unidadecurricularid' => $unidadeid,
                'cargahoraria' => (int) $cargahoraria,
                'campoid' => $campoid,
                'modulotipoid' => $modulotipoid,
                'periodotipoid' => $periodotipoid,
                'courseids' => $cursos['ids'],
            ],
        ], 'erros' => []];
    }

    /**
     * Importa uma linha de vínculo do currículo.
     *
     * `salvar_vinculos()` reconcilia a lista **completa** do currículo: enviar só
     * a linha nova apagaria os vínculos que não estão no arquivo. Por isso as
     * linhas já gravadas entram junto, com os seus ids, e o import só acrescenta.
     *
     * @param array $linha dados já preparados
     * @param int $userid
     * @return int id do currículo
     */
    private static function importar_curriculo_vinculo(array $linha, int $userid): int {
        global $DB;
        $curriculoid = (int) $linha['curriculoid'];
        $linhas = [];
        foreach ($DB->get_records(curriculos::TABELA_VINCULO, ['curriculoid' => $curriculoid], 'id ASC') as $registro) {
            $linhas[] = [
                'id' => (int) $registro->id,
                'unidadecurricularid' => (int) $registro->unidadecurricularid,
                'cargahoraria' => (int) $registro->cargahoraria,
                'campoid' => (int) ($registro->campoid ?? 0),
                'modulotipoid' => (int) $registro->modulotipoid,
                'periodotipoid' => (int) $registro->periodotipoid,
                'courseids' => comum::ids_array($registro->courseids),
            ];
        }
        $linhas[] = $linha['novo'];
        curriculos::salvar_vinculos($curriculoid, $linhas, $userid);
        return $curriculoid;
    }

    /**
     * Pré-requisitos de uma unidade vinculada ao currículo.
     *
     * A linha identifica o vínculo pelo currículo e pela unidade didática e
     * substitui a lista de pré-requisitos dele, como a etapa do drawer.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_curriculo_prerequisito(array $linha): array {
        global $DB;
        $erros = [];
        $curriculoid = self::id_por_token(curriculos::TABELA_CURRICULO, (string) $linha['curriculocodigo']);
        if (!$curriculoid) {
            $erros[] = 'Currículo não encontrado: ' . ($linha['curriculocodigo'] ?: '(vazio)');
        }
        $unidadeid = self::id_por_token(unidades::TABELA_UNIDADE, (string) $linha['unidadecodigo']);
        if (!$unidadeid) {
            $erros[] = 'Unidade didática não encontrada: ' . ($linha['unidadecodigo'] ?: '(vazio)');
        }
        $prerequisitos = self::resolver_ids((string) $linha['prerequisitos'], unidades::TABELA_UNIDADE, 'title');
        foreach ($prerequisitos['nao_encontrados'] as $token) {
            $erros[] = 'Unidade didática não encontrada: ' . $token;
        }
        if (!$prerequisitos['ids']) {
            $erros[] = 'Informe ao menos uma unidade didática pré-requisito.';
        }
        if ($erros) {
            return ['dados' => [], 'erros' => $erros];
        }
        $vinculo = $DB->get_record(curriculos::TABELA_VINCULO,
            ['curriculoid' => $curriculoid, 'unidadecurricularid' => $unidadeid], 'id', IGNORE_MISSING);
        if (!$vinculo) {
            return ['dados' => [], 'erros' => [
                'A unidade didática não está vinculada a este currículo.',
            ]];
        }
        return ['dados' => [
            'vinculoid' => (int) $vinculo->id,
            'prerequisitoids' => $prerequisitos['ids'],
        ], 'erros' => []];
    }

    /**
     * Avaliação do currículo: ementas, unidades, modalidades de avaliação e
     * quizzes opcionais. A nota é por unidade didática e por ementa.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_curriculo_avaliacao(array $linha): array {
        global $DB;
        $erros = [];
        $unidades = self::resolver_ids((string) $linha['unidades'], unidades::TABELA_UNIDADE, 'title');
        foreach ($unidades['nao_encontrados'] as $token) {
            $erros[] = 'Unidade didática não encontrada: ' . $token;
        }
        if (!$unidades['ids']) {
            $erros[] = 'Informe ao menos uma unidade didática.';
        }
        // As ementas são opcionais, mas precisam citar uma das unidades escolhidas.
        $ementas = ['ids' => [], 'nao_encontrados' => []];
        if (trim((string) ($linha['ementas'] ?? '')) !== '') {
            $ementas = self::resolver_ids((string) $linha['ementas'], unidades::TABELA_EMENTA, 'title');
            foreach ($ementas['nao_encontrados'] as $token) {
                $erros[] = 'Ementa não encontrada: ' . $token;
            }
            if ($ementas['ids']) {
                $ementasUnidades = $DB->get_records_list(unidades::TABELA_EMENTA, 'id', $ementas['ids'], '',
                    'id, unidadecurricularids');
                foreach ($ementas['ids'] as $ementaid) {
                    $registro = $ementasUnidades[$ementaid] ?? null;
                    if (!$registro || !array_intersect($unidades['ids'],
                            comum::ids_array($registro->unidadecurricularids))) {
                        $erros[] = 'A ementa ' . $ementaid . ' não pertence às unidades didáticas da avaliação.';
                    }
                }
            }
        }
        $tipos = self::resolver_ids((string) $linha['tiposavaliacao'], curriculos::TABELA_AVALIACAO_TIPO, 'title');
        foreach ($tipos['nao_encontrados'] as $token) {
            $erros[] = 'Modalidade de avaliação não encontrada: ' . $token;
        }
        if (!$tipos['ids']) {
            $erros[] = 'Informe ao menos uma modalidade de avaliação.';
        }
        $quizzes = ['ids' => [], 'nao_encontrados' => []];
        if (trim((string) $linha['quizzes']) !== '') {
            if (!$DB->get_manager()->table_exists('quiz')) {
                $erros[] = 'Quiz não encontrado: ' . $linha['quizzes'];
            } else {
                $quizzes = self::resolver_ids((string) $linha['quizzes'], 'quiz', 'name');
                foreach ($quizzes['nao_encontrados'] as $token) {
                    $erros[] = 'Quiz não encontrado: ' . $token;
                }
            }
        }
        return ['dados' => [
            'title' => $linha['codigo'],
            'description' => (string) ($linha['descricao'] ?? ''),
            'sigla' => $linha['sigla'],
            'ementaids' => $ementas['ids'],
            'unidadecurricularids' => $unidades['ids'],
            'avaliacaotipoids' => $tipos['ids'],
            'quizids' => $quizzes['ids'],
        ], 'erros' => $erros];
    }

    /**
     * Curso acadêmico: o tipo de curso é opcional (célula vazia = sem tipo).
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_curso(array $linha): array {
        $erros = [];
        // As duas datas são opcionais; quando informadas, precisam ser válidas e
        // o término não pode ser anterior ao início (inclusivo no fim do dia).
        $datainicio = trim((string) ($linha['datainicio'] ?? ''));
        $datafim = trim((string) ($linha['datafim'] ?? ''));
        $inicio = self::timestamp_data($datainicio);
        $fim = self::timestamp_data($datafim, true);
        if ($inicio === null || $fim === null) {
            $erros[] = 'Data inválida: informe início e término em dd/mm/aaaa ou aaaa-mm-dd.';
        } else if ($inicio > 0 && $fim > 0 && $fim < $inicio) {
            $erros[] = 'A data de término do curso não pode ser anterior à data de início.';
        }
        $tipoid = 0;
        if (trim((string) $linha['tipocodigo']) !== '') {
            $tipoid = self::id_por_token(cursos::TABELA_TIPO, (string) $linha['tipocodigo']);
            if (!$tipoid) {
                $erros[] = 'Modalidade de curso não encontrado: ' . $linha['tipocodigo'];
            }
        }
        return ['dados' => [
            'title' => $linha['codigo'],
            'description' => (string) ($linha['descricao'] ?? ''),
            'sigla' => $linha['sigla'],
            'tipoid' => $tipoid,
            'datainicio' => $datainicio,
            'datafim' => $datafim,
        ], 'erros' => $erros];
    }

    /**
     * Vínculo do curso acadêmico: curso, projeto, currículo e perfil por código,
     * nome ou `Nome#id`, com turmas e especialidades nos multiselects.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_curso_vinculo(array $linha): array {
        $erros = [];
        $referencias = [
            'cursoid' => [cursos::TABELA_CURSO, 'Curso acadêmico', (string) $linha['cursocodigo']],
            'projetoid' => [projetos::TABELA, 'Projeto pedagógico', (string) $linha['projetocodigo']],
            'curriculoid' => [curriculos::TABELA_CURRICULO, 'Currículo', (string) $linha['curriculocodigo']],
            'perfilid' => [competencias::TABELA_PERFIL, 'Perfil por competências', (string) $linha['perfilcodigo']],
        ];
        $dados = [];
        foreach ($referencias as $campo => [$tabela, $rotulo, $token]) {
            $id = self::id_por_token($tabela, $token);
            if (!$id) {
                $erros[] = $rotulo . ' não encontrado: ' . ($token ?: '(vazio)');
                continue;
            }
            $dados[$campo] = $id;
        }
        $turmas = self::resolver_ids((string) $linha['turmas'], 'local_gestaoacademica_turma', 'title');
        foreach ($turmas['nao_encontrados'] as $token) {
            $erros[] = 'Turma não encontrada: ' . $token;
        }
        if (!$turmas['ids']) {
            $erros[] = 'Informe ao menos uma turma.';
        }
        $especialidades = self::resolver_ids((string) $linha['especialidades'],
            especialidades::TABELA_ESPECIALIDADE, 'name');
        foreach ($especialidades['nao_encontrados'] as $token) {
            $erros[] = 'Especialidade não encontrada: ' . $token;
        }
        if (!$especialidades['ids']) {
            $erros[] = 'Informe ao menos uma especialidade.';
        }
        if ($erros) {
            return ['dados' => [], 'erros' => $erros];
        }
        return ['dados' => $dados + [
            'turmaids' => $turmas['ids'],
            'especialidadeids' => $especialidades['ids'],
        ], 'erros' => []];
    }

    /**
     * Lista de presença: eventos da programação e presença de cada estudante.
     *
     * `eventos` é um JSON de lista com `data`, `name`, `starttime` e `endtime`
     * (o evento é localizado na programação por esses quatro campos) e
     * `presencas` um JSON com `usuario`, `presenca` (P ou A) e `motivo` (código da
     * legenda de ausência, opcional) por estudante. `responsavel` é o **docente
     * designado** que assina a lista, `acessoirregular` e `docenteausente` aceitam
     * Sim/Não. As regras do fluxo — designação em vigor, prazo do tempo limite e
     * todos os estudantes do projeto marcados — continuam sendo as do serviço.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_lista_presenca(array $linha): array {
        $erros = [];
        $tipoid = self::id_por_token_modalidade(enquetes::TABELA_TIPO,
            (string) $linha['tipocodigo'], informes::MODALIDADE);
        if (!$tipoid) {
            $erros[] = 'Modalidade de fluxo não encontrado: ' . ($linha['tipocodigo'] ?: '(vazio)');
        }
        $projetoid = self::id_por_token(projetos::TABELA, (string) $linha['projetocodigo']);
        if (!$projetoid) {
            $erros[] = 'Projeto pedagógico não encontrado: ' . ($linha['projetocodigo'] ?: '(vazio)');
        }
        // `responsavel` é o docente designado que assina a lista. Sem ele, a lista só
        // entra com `docenteausente = Sim` (vai direto para a primeira tarefa do fluxo).
        $docenteausente = self::sim_nao((string) ($linha['docenteausente'] ?? ''));
        $acessoirregular = self::sim_nao((string) ($linha['acessoirregular'] ?? ''));
        $docenteid = self::usuario_por_token((string) $linha['responsavel']);
        if (!$docenteid && $docenteausente === 0) {
            $erros[] = 'Docente designado não encontrado: ' . ($linha['responsavel'] ?: '(vazio)');
        }

        $eventos = json_decode((string) $linha['eventos'], true);
        if (!is_array($eventos) || !$eventos) {
            $erros[] = 'Eventos inválidos: informe um JSON de lista com data, name, starttime e endtime.';
            $eventos = [];
        }
        $eventoids = [];
        foreach ($eventos as $evento) {
            if (!is_array($evento)) {
                $erros[] = 'Evento inválido: cada item precisa de data, name, starttime e endtime.';
                continue;
            }
            $eventoid = self::id_evento_programacao($evento);
            if ($eventoid <= 0) {
                $erros[] = 'Evento não encontrado na programação: '
                    . trim((string) ($evento['data'] ?? '') . ' ' . (string) ($evento['name'] ?? ''));
                continue;
            }
            $eventoids[] = $eventoid;
        }

        $presencas = json_decode((string) $linha['presencas'], true);
        if (!is_array($presencas) || !$presencas) {
            $erros[] = 'Presenças inválidas: informe um JSON de lista com usuario e presenca (P ou A).';
            $presencas = [];
        }
        $alunos = [];
        foreach ($presencas as $presenca) {
            if (!is_array($presenca)) {
                $erros[] = 'Presença inválida: cada item precisa de usuario e presenca.';
                continue;
            }
            $username = trim((string) ($presenca['usuario'] ?? ''));
            $userid = self::usuario_por_token($username);
            if (!$userid) {
                $erros[] = 'Estudante não encontrado: ' . ($username ?: '(vazio)');
                continue;
            }
            $marcacao = strtoupper(trim((string) ($presenca['presenca'] ?? '')));
            if (!in_array($marcacao, [listas_presenca::PRESENTE, listas_presenca::AUSENTE], true)) {
                $erros[] = 'Presença inválida para ' . $username . ': use P ou A.';
                continue;
            }
            // Motivo de ausência: o código da legenda marcada como motivo. A célula
            // vazia mantém o ausente sem motivo, como o CSV anterior à coluna.
            $motivocodigo = trim((string) ($presenca['motivo'] ?? ''));
            $motivolegendaid = 0;
            if ($motivocodigo !== '') {
                $motivolegendaid = self::id_por_token('local_gestaoacademica_legenda', $motivocodigo);
                if (!$motivolegendaid) {
                    $erros[] = 'Motivo de ausência não encontrado: ' . $motivocodigo;
                    continue;
                }
            }
            $alunos[] = ['userid' => $userid, 'presenca' => $marcacao,
                'motivolegendaid' => $motivolegendaid];
        }

        if ($erros) {
            return ['dados' => [], 'erros' => $erros];
        }
        return ['dados' => [
            // O código enviado é só referência: a gravação gera o próximo Lista_de_presença_.
            'title' => $linha['codigo'],
            'tipoid' => $tipoid,
            'projetoid' => $projetoid,
            'docenteid' => (int) $docenteid,
            'docenteausente' => $docenteausente,
            'acessoirregular' => $acessoirregular,
            'observacoes' => (string) ($linha['observacoes'] ?? ''),
            'eventos' => $eventoids,
            'alunos' => $alunos,
        ], 'erros' => []];
    }

    /**
     * Legenda: as duas marcações de uso e a sigla opcional.
     *
     * A legenda é o cadastro que vira motivo de ausência e/ou fato observado; as
     * colunas `motivoausencia` e `fatoobservado` aceitam Sim/Não e a sigla é
     * opcional, de até 8 caracteres, como no formulário (§6).
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_legenda(array $linha): array {
        $erros = [];
        $sigla = trim((string) ($linha['sigla'] ?? ''));
        if ($sigla !== '' && \core_text::strlen($sigla) > 8) {
            $erros[] = 'A sigla deve ter no máximo 8 caracteres.';
        }
        $motivo = self::sim_nao((string) ($linha['motivoausencia'] ?? ''));
        $fato = self::sim_nao((string) ($linha['fatoobservado'] ?? ''));
        if (!$motivo && !$fato) {
            $erros[] = 'Marque ao menos um uso da legenda: motivo de ausência ou fato observado.';
        }
        if ($erros) {
            return ['dados' => [], 'erros' => $erros];
        }
        return ['dados' => [
            'entidade' => 'legenda',
            // O serviço grava o código como nome; a descrição é opcional (§6).
            'title' => $linha['codigo'],
            'description' => (string) ($linha['descricao'] ?? ''),
            'sigla' => $sigla,
            legendas::USO_MOTIVO => $motivo,
            legendas::USO_FATO => $fato,
        ], 'erros' => []];
    }

    /**
     * Diário de instrução: modalidade de fluxo, curso e estudantes.
     *
     * `alunos` é um JSON de lista com `usuario`, `observacao` e `fatos` — os
     * códigos das legendas marcadas no estudante (ou a lista separada por `|`).
     * Como no formulário, todos os estudantes do curso precisam estar no arquivo:
     * a falta de um deles é recusada pelo próprio serviço do diário.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_diario(array $linha): array {
        $erros = [];
        $tipoid = self::id_por_token_modalidade(enquetes::TABELA_TIPO,
            (string) $linha['tipocodigo'], 'diario');
        if (!$tipoid) {
            $erros[] = 'Modalidade de fluxo não encontrado: ' . ($linha['tipocodigo'] ?: '(vazio)');
        }
        $cursos = self::resolver_ids((string) $linha['curso'], 'course', 'fullname', false);
        foreach ($cursos['nao_encontrados'] as $token) {
            $erros[] = 'Curso não encontrado: ' . $token;
        }
        $cursoid = (int) ($cursos['ids'][0] ?? 0);
        if (!$cursoid && !$cursos['nao_encontrados']) {
            $erros[] = 'Informe o curso do Moodle.';
        }

        // Os fatos observados são as legendas marcadas como fato observado: o código
        // da legenda vale como código do fato.
        $porcodigo = [];
        $legendaids = [];
        foreach (legendas::listar(legendas::USO_FATO) as $legenda) {
            $porcodigo[(string) $legenda['title']] = (int) $legenda['id'];
            $legendaids[] = (int) $legenda['id'];
        }
        if (!$legendaids) {
            $erros[] = 'Nenhuma legenda marcada como fato observado.';
        }

        // Eventos da programação: localizados pelo dia, horário e nome, como na lista.
        $eventos = json_decode((string) $linha['eventos'], true);
        if (!is_array($eventos) || !$eventos) {
            $erros[] = 'Eventos inválidos: informe um JSON de lista com data, name, starttime e endtime.';
            $eventos = [];
        }
        $eventoids = [];
        foreach ($eventos as $evento) {
            if (!is_array($evento)) {
                $erros[] = 'Evento inválido: cada item precisa de data, name, starttime e endtime.';
                continue;
            }
            $eventoid = self::id_evento_programacao($evento);
            if ($eventoid <= 0) {
                $erros[] = 'Evento não encontrado na programação: '
                    . trim((string) ($evento['data'] ?? '') . ' ' . (string) ($evento['name'] ?? ''));
                continue;
            }
            $eventoids[] = $eventoid;
        }

        $lista = json_decode((string) $linha['alunos'], true);
        if (!is_array($lista) || !$lista) {
            $erros[] = 'Estudantes inválidos: informe um JSON de lista com usuario, observacao e fatos.';
            $lista = [];
        }
        $alunos = [];
        foreach ($lista as $aluno) {
            if (!is_array($aluno)) {
                $erros[] = 'Estudante inválido: cada item precisa de usuario, observacao e fatos.';
                continue;
            }
            $username = trim((string) ($aluno['usuario'] ?? ''));
            $userid = self::usuario_por_token($username);
            if (!$userid) {
                $erros[] = 'Estudante não encontrado: ' . ($username ?: '(vazio)');
                continue;
            }
            $fatos = $aluno['fatos'] ?? [];
            if (is_string($fatos)) {
                $fatos = array_filter(array_map('trim', explode('|', $fatos)), 'strlen');
            }
            $fatosids = [];
            foreach ((array) $fatos as $codigo) {
                $codigo = trim((string) $codigo);
                if ($codigo === '') {
                    continue;
                }
                if (!isset($porcodigo[$codigo])) {
                    $erros[] = 'Fato observado não encontrado nas legendas: ' . $codigo;
                    continue;
                }
                $fatosids[] = $porcodigo[$codigo];
            }
            $alunos[] = [
                'userid' => $userid,
                'observacao' => (string) ($aluno['observacao'] ?? ''),
                'fatolegendaids' => $fatosids,
            ];
        }

        // Ementas: obrigatórias, as das unidades didáticas dos eventos, por título
        // (ou `Título#id`), separadas por `|`.
        $ementaids = [];
        $porementa = [];
        $porementaid = [];
        foreach (diarios::ementas($eventoids) as $ementa) {
            $porementa[(string) $ementa['codigo']] = (int) $ementa['id'];
            $porementaid[(int) $ementa['id']] = (int) $ementa['id'];
        }
        $tokensEmenta = array_filter(
            array_map('trim', explode('|', (string) ($linha['ementas'] ?? ''))),
            'strlen'
        );
        foreach ($tokensEmenta as $token) {
            $ementaid = 0;
            if (preg_match('/#(\d+)$/', $token, $coincidencia)
                    && isset($porementaid[(int) $coincidencia[1]])) {
                $ementaid = (int) $coincidencia[1];
            } else if (isset($porementa[$token])) {
                $ementaid = $porementa[$token];
            }
            if (!$ementaid) {
                $erros[] = 'Ementa não encontrada nas unidades dos eventos: ' . $token;
                continue;
            }
            $ementaids[] = $ementaid;
        }
        if (!$ementaids) {
            $erros[] = 'Informe ao menos uma ementa das unidades didáticas dos eventos.';
        }

        // Conteúdos curriculares: os das ementas escolhidas, por título (ou
        // `Título#id`), separados por `|`.
        $conteudoids = [];
        $porcodigoconteudo = [];
        $poridconteudo = [];
        foreach (diarios::conteudos($eventoids, 0, $ementaids) as $conteudo) {
            $porcodigoconteudo[(string) $conteudo['codigo']] = (int) $conteudo['id'];
            $poridconteudo[(int) $conteudo['id']] = (int) $conteudo['id'];
        }
        $tokensConteudo = array_filter(
            array_map('trim', explode('|', (string) ($linha['conteudos'] ?? ''))),
            'strlen'
        );
        foreach ($tokensConteudo as $token) {
            $conteudoid = 0;
            if (preg_match('/#(\d+)$/', $token, $coincidencia)
                    && isset($poridconteudo[(int) $coincidencia[1]])) {
                $conteudoid = (int) $coincidencia[1];
            } else if (isset($porcodigoconteudo[$token])) {
                $conteudoid = $porcodigoconteudo[$token];
            }
            if (!$conteudoid) {
                $erros[] = 'Conteúdo curricular não encontrado nas unidades dos eventos: ' . $token;
                continue;
            }
            $conteudoids[] = $conteudoid;
        }

        // Metodologias didáticas do diário, pelo título (ou `Título#id`).
        $metodologiaids = [];
        $pormetodologia = [];
        $pormetodologiaid = [];
        foreach (metodologias::listar() as $metodologia) {
            $pormetodologia[(string) $metodologia['title']] = (int) $metodologia['id'];
            $pormetodologiaid[(int) $metodologia['id']] = (int) $metodologia['id'];
        }
        $tokensMetodologia = array_filter(
            array_map('trim', explode('|', (string) ($linha['metodologias'] ?? ''))),
            'strlen'
        );
        foreach ($tokensMetodologia as $token) {
            $metodologiaid = 0;
            if (preg_match('/#(\d+)$/', $token, $coincidencia)
                    && isset($pormetodologiaid[(int) $coincidencia[1]])) {
                $metodologiaid = (int) $coincidencia[1];
            } else if (isset($pormetodologia[$token])) {
                $metodologiaid = $pormetodologia[$token];
            }
            if (!$metodologiaid) {
                $erros[] = 'Metodologia didática não encontrada: ' . $token;
                continue;
            }
            $metodologiaids[] = $metodologiaid;
        }

        if ($erros) {
            return ['dados' => [], 'erros' => $erros];
        }
        return ['dados' => [
            // O código enviado é só referência: a gravação gera o próximo Diário_de_instrução_.
            'title' => $linha['codigo'],
            'tipoid' => $tipoid,
            'legendaids' => $legendaids,
            'cursoid' => $cursoid,
            'eventos' => $eventoids,
            'ementaids' => $ementaids,
            'conteudoids' => $conteudoids,
            'metodologiaids' => $metodologiaids,
            'alunos' => $alunos,
        ], 'erros' => []];
    }

    /**
     * Metodologia didática: nome, sigla, código (pode vir vazio), descrição e o
     * passo a passo em HTML, que são os campos do formulário da Gestão.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_metodologia(array $linha): array {
        return ['dados' => [
            'title' => (string) ($linha['codigo'] ?? ''),
            'description' => (string) ($linha['descricao'] ?? ''),
            'sigla' => (string) ($linha['sigla'] ?? ''),
        ], 'erros' => []];
    }

    /**
     * Modalidade de competência: código (Título) editável, sigla e descrição.
     *
     * A coluna do código é só referência: vazia, o serviço gera o próximo
     * `Modalidade_de_competência_`; preenchida, é o valor gravado.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_competencia_modalidade(array $linha): array {
        return ['dados' => [
            'title' => (string) ($linha['codigo'] ?? ''),
            'sigla' => (string) ($linha['sigla'] ?? ''),
            'description' => (string) ($linha['descricao'] ?? ''),
        ], 'erros' => []];
    }

    /**
     * Designação: docente pela username, unidades pelo Título e vigência em dd/mm/aaaa.
     *
     * As datas seguem como texto porque o serviço as converte com a mesma regra
     * do formulário (início à meia-noite, término no fim do dia).
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_docencia(array $linha): array {
        $erros = [];
        $docente = trim((string) ($linha['docente'] ?? ''));
        $userid = $docente === '' ? 0 : self::usuario_por_token($docente);
        if (!$userid) {
            $erros[] = 'Docente não encontrado: ' . ($docente !== '' ? $docente : '(vazio)');
        }
        $unidades = self::resolver_ids((string) ($linha['unidades'] ?? ''),
            'local_gestaoacademica_unidade_curricular', 'title');
        foreach ($unidades['nao_encontrados'] as $token) {
            $erros[] = 'Unidade didática não encontrada: ' . $token;
        }
        if (!$unidades['ids']) {
            $erros[] = 'Informe ao menos uma unidade didática.';
        }
        // Ocupações e setores são opcionais no cadastro: vazios, a designação
        // continua valendo só pela unidade didática.
        $ocupacoes = self::resolver_ids((string) ($linha['ocupacoes'] ?? ''), estrutura::TABELA_OCUPACAO, 'title');
        foreach ($ocupacoes['nao_encontrados'] as $token) {
            $erros[] = 'Ocupação não encontrada: ' . $token;
        }
        $setores = self::resolver_ids((string) ($linha['setores'] ?? ''), estrutura::TABELA_SETOR, 'title');
        foreach ($setores['nao_encontrados'] as $token) {
            $erros[] = 'Setor não encontrado: ' . $token;
        }
        // Certificações do docente: opcionais, como as ocupações e os setores.
        $certificacoes = self::resolver_ids((string) ($linha['certificacoes'] ?? ''),
            especialidades::TABELA_CERTIFICACAO, 'title');
        foreach ($certificacoes['nao_encontrados'] as $token) {
            $erros[] = 'Certificação não encontrada: ' . $token;
        }
        $inicio = trim((string) ($linha['datainicio'] ?? ''));
        $fim = trim((string) ($linha['datafim'] ?? ''));
        if (self::timestamp_data($inicio) === null || self::timestamp_data($fim) === null) {
            $erros[] = 'Informe as datas de início e de término (dd/mm/aaaa).';
        } else if (self::timestamp_data($fim) < self::timestamp_data($inicio)) {
            $erros[] = 'A data de término precisa ser depois da data de início.';
        }
        if ($erros) {
            return ['dados' => [], 'erros' => $erros];
        }
        return ['dados' => [
            'id' => 0,
            'title' => (string) ($linha['codigo'] ?? ''),
            'description' => (string) ($linha['descricao'] ?? ''),
            'userid' => $userid,
            'unidadeids' => $unidades['ids'],
            'ocupacaoids' => $ocupacoes['ids'],
            'setorids' => $setores['ids'],
            'certificacaoids' => $certificacoes['ids'],
            'datainicio' => $inicio,
            'datafim' => $fim,
        ], 'erros' => []];
    }

    /**
     * Id de um evento da programação pelo dia, horário e nome.
     *
     * Duas ocorrências iguais (duas agendas no mesmo dia e horário, com o mesmo
     * nome) são ambíguas e não são resolvidas: o erro aponta a linha.
     *
     * @param array $evento chaves data, name, starttime e endtime
     * @return int 0 quando não existe ou é ambíguo
     */
    private static function id_evento_programacao(array $evento): int {
        global $DB;
        $data = self::timestamp_data((string) ($evento['data'] ?? ''));
        $starttime = trim((string) ($evento['starttime'] ?? ''));
        $name = trim((string) ($evento['name'] ?? ''));
        if ($data === null || $starttime === '' || $name === '') {
            return 0;
        }
        $params = ['data' => $data, 'starttime' => $starttime, 'nomeev' => $name];
        $filtro = '';
        $endtime = trim((string) ($evento['endtime'] ?? ''));
        if ($endtime !== '') {
            $filtro = ' AND ev.endtime = :endtime';
            $params['endtime'] = $endtime;
        }
        $sql = "SELECT ev.id
                  FROM {" . programacao::TABELA_EVENTO . "} ev
                  JOIN {" . programacao::TABELA_DIA . "} d ON d.id = ev.diaid
                 WHERE d.data = :data AND ev.starttime = :starttime AND ev.name = :nomeev" . $filtro;
        $registros = $DB->get_records_sql($sql, $params, 0, 2);
        return count($registros) === 1 ? (int) reset($registros)->id : 0;
    }

    /**
     * Id de um registro por id, código ou nome (único).
     *
     * Os vínculos novos apontam para dois registros ao mesmo tempo (currículo e
     * unidade, curso e projeto...): aceitar o código (como na exportação), o nome
     * e o `Nome#id` deixa o arquivo escrito à mão funcionar sem consultar ids.
     *
     * @param string $tabela tabela com colunas id, code e name
     * @param string $token
     * @return int 0 quando não existe ou o nome é ambíguo
     */
    private static function id_por_token(string $tabela, string $token): int {
        global $DB;
        $token = trim($token);
        if ($token === '') {
            return 0;
        }
        if (ctype_digit($token)) {
            return $DB->record_exists($tabela, ['id' => (int) $token]) ? (int) $token : 0;
        }
        if (preg_match('/^(.+)#(\d+)$/', $token, $partes)) {
            return $DB->record_exists($tabela, ['id' => (int) $partes[2], 'title' => $partes[1]])
                ? (int) $partes[2] : 0;
        }
        $porcodigo = (int) $DB->get_field($tabela, 'id', ['title' => $token]);
        if ($porcodigo) {
            return $porcodigo;
        }
        $registros = $DB->get_records($tabela, ['title' => $token], '', 'id');
        return count($registros) === 1 ? (int) reset($registros)->id : 0;
    }

    /**
     * Id de um registro por id, código ou nome, restrito a uma modalidade.
     *
     * O tipo de lista de presença divide a tabela dos tipos com enquetes,
     * informes e avisos: sem o filtro, um código de outro fluxo seria aceito.
     *
     * @param string $tabela
     * @param string $token
     * @param string $modalidade
     * @return int
     */
    private static function id_por_token_modalidade(string $tabela, string $token, string $modalidade): int {
        $id = self::id_por_token($tabela, $token);
        if ($id <= 0 || $tabela !== enquetes::TABELA_TIPO) {
            return $id;
        }
        // A modalidade de fluxo atende várias modalidades: o token vale quando a lista dele
        // inclui o fluxo que está importando.
        return enquetes::tipo_atende($id, $modalidade) ? $id : 0;
    }

    /**
     * Código de um registro, ou string vazia quando ele não existe mais.
     *
     * @param string $tabela
     * @param int $id
     * @return string
     */
    private static function preparar_livro_notas(array $linha): array {
        $erros = [];
        $obrigatorios = [
            'curso' => 'Informe o curso.',
            'projeto' => 'Informe o projeto pedagógico.',
            'curriculo' => 'Informe o currículo.',
            'unidade' => 'Informe a unidade didática.',
            'discente' => 'Informe o discente.',
        ];
        foreach ($obrigatorios as $campo => $mensagem) {
            if (trim((string) ($linha[$campo] ?? '')) === '') {
                $erros[] = $mensagem;
            }
        }
        return ['dados' => [
            'curso' => trim((string) ($linha['curso'] ?? '')),
            'projeto' => trim((string) ($linha['projeto'] ?? '')),
            'curriculo' => trim((string) ($linha['curriculo'] ?? '')),
            'unidade' => trim((string) ($linha['unidade'] ?? '')),
            'discente' => trim((string) ($linha['discente'] ?? '')),
            'avaliacao' => trim((string) ($linha['avaliacao'] ?? '')),
            'nota' => (string) ($linha['nota'] ?? ''),
        ], 'erros' => $erros];
    }

    private static function preparar_neuro_atividade(array $linha): array {
        $erros = [];
        $unidade = self::resolver_ids((string) ($linha['unidade'] ?? ''),
            'local_gestaoacademica_unidade_curricular', 'title');
        foreach ($unidade['nao_encontrados'] as $token) {
            $erros[] = 'Unidade didática não encontrada: ' . $token;
        }
        $curso = self::resolver_ids((string) ($linha['curso'] ?? ''), 'course', 'fullname');
        foreach ($curso['nao_encontrados'] as $token) {
            $erros[] = 'Curso do Moodle não encontrado: ' . $token;
        }
        $unidadeid = (int) ($unidade['ids'][0] ?? 0);
        $courseid = (int) ($curso['ids'][0] ?? 0);
        if ($unidadeid <= 0 && !$erros) {
            $erros[] = 'Informe a unidade didática.';
        }
        if ($courseid <= 0 && !$erros) {
            $erros[] = 'Informe o curso do Moodle.';
        }
        // A área aceita a chave gravada ou o rótulo da tela; vazia cai na padrão.
        $area = self::area_neuro_atividade((string) ($linha['area'] ?? ''));
        if ($area === '') {
            $erros[] = 'Área inválida: use neuroaprendizagem, psicopedagogia ou coordenação pedagógica.';
        }
        // Quizzes e lessons só valem dentro do curso escolhido, como no serviço.
        $quizzes = self::resolver_atividades_neuro($courseid, (string) ($linha['quizzes'] ?? ''),
            $courseid > 0 ? neuro_atividades::quizzes($courseid) : []);
        $lessons = self::resolver_atividades_neuro($courseid, (string) ($linha['lessons'] ?? ''),
            $courseid > 0 ? neuro_atividades::lessons($courseid) : []);
        $erros = array_merge($erros, $quizzes['erros'], $lessons['erros']);
        return ['dados' => [
            'unidadecurricularid' => $unidadeid,
            'courseid' => $courseid,
            'area' => $area,
            'quizids' => $quizzes['ids'],
            'lessonids' => $lessons['ids'],
        ], 'erros' => $erros];
    }

    /**
     * Área da atividade especializada: chave gravada, rótulo da tela ou vazio.
     *
     * @param string $valor
     * @return string chave de `neuro_atividades::AREAS`, vazio quando desconhecido
     */
    private static function area_neuro_atividade(string $valor): string {
        $valor = \core_text::strtolower(trim($valor));
        if ($valor === '') {
            return neuro_atividades::AREA_PADRAO;
        }
        $mapa = [];
        foreach (neuro_atividades::AREAS as $chave => $rotulo) {
            $mapa[$chave] = $chave;
            $mapa[\core_text::strtolower($rotulo)] = $chave;
        }
        return $mapa[$valor] ?? '';
    }

    /**
     * Resolve quizzes ou lessons do curso escolhido: id numérico, nome ou Nome#id.
     *
     * Nome repetido no mesmo curso é ambíguo e recusa a linha (use o id);
     * atividade de outro curso também é recusada, como no serviço.
     *
     * @param int $courseid
     * @param string $valor tokens separados por |
     * @param array $validos id e name das atividades do curso
     * @return array ['ids' => int[], 'erros' => string[]]
     */
    private static function resolver_atividades_neuro(int $courseid, string $valor, array $validos): array {
        $ids = [];
        $erros = [];
        $porNome = [];
        foreach ($validos as $item) {
            $porNome[\core_text::strtolower(trim((string) $item['name']))][] = (int) $item['id'];
        }
        $permitidos = array_column($validos, 'id');
        foreach (array_filter(array_map('trim', explode('|', $valor)), 'strlen') as $token) {
            if (str_contains($token, '#')) {
                $token = trim(substr($token, strrpos($token, '#') + 1));
            }
            if (ctype_digit($token)) {
                if (in_array((int) $token, $permitidos, true)) {
                    $ids[] = (int) $token;
                } else {
                    $erros[] = 'Atividade fora do curso: ' . $token . '.';
                }
                continue;
            }
            $encontrados = $porNome[\core_text::strtolower($token)] ?? [];
            if (count($encontrados) === 1) {
                $ids[] = $encontrados[0];
            } else if (count($encontrados) > 1) {
                $erros[] = 'Atividade ambígua no curso: ' . $token . ' (use o id).';
            } else {
                $erros[] = 'Atividade não encontrada no curso: ' . $token . '.';
            }
        }
        return ['ids' => array_values(array_unique($ids)), 'erros' => $erros];
    }

    private static function codigo_registro(string $tabela, int $id): string {
        global $DB;
        return $id > 0 ? (string) $DB->get_field($tabela, 'title', ['id' => $id]) : '';
    }

    /**
     * Código do primeiro registro da tabela, ou o código de exemplo quando ela
     * está vazia: a linha de exemplo precisa ser reimportável.
     *
     * @param string $tabela
     * @param string $exemplo
     * @return string
     */
    private static function codigo_ou_exemplo(string $tabela, string $exemplo): string {
        global $DB;
        $codigo = (string) $DB->get_field_select($tabela, 'title', '1 = 1', [], IGNORE_MULTIPLE);
        return $codigo !== '' ? $codigo : $exemplo;
    }

    /**
     * Código do primeiro registro da modalidade, ou o código de exemplo.
     *
     * @param string $tabela
     * @param string $exemplo
     * @param string $modalidade
     * @return string
     */
    private static function codigo_ou_exemplo_modalidade(string $tabela, string $exemplo, string $modalidade): string {
        global $DB;
        if ($tabela === enquetes::TABELA_TIPO) {
            // Primeiro tipo que atende a modalidade: o exemplo precisa ser reimportável.
            $tipos = enquetes::listar_tipos($modalidade);
            return $tipos ? (string) reset($tipos)->title : $exemplo;
        }
        $codigo = (string) $DB->get_field_select($tabela, 'title', '1 = 1', [], IGNORE_MULTIPLE);
        return $codigo !== '' ? $codigo : $exemplo;
    }

    /**
     * Token de um curso do Moodle: nome completo e, quando se repete, Nome#id.
     *
     * A tabela do curso não tem coluna `name` (é `fullname`), então o token não
     * pode usar o `token_registro()` das demais tabelas.
     *
     * @param int $courseid
     * @return string
     */
    private static function token_curso(int $courseid): string {
        global $DB;
        $curso = $DB->get_record('course', ['id' => $courseid], 'id, fullname', IGNORE_MISSING);
        if (!$curso) {
            return '';
        }
        $repetido = $DB->count_records('course', ['fullname' => $curso->fullname]) > 1;
        return $repetido ? $curso->fullname . '#' . $curso->id : $curso->fullname;
    }

    /**
     * Unidade didática diferente da primeira, para o exemplo do pré-requisito.
     *
     * A própria unidade não pode ser pré-requisito de si e o serviço descarta o id
     * repetido: um exemplo que apontasse para a mesma unidade limparia os
     * pré-requisitos do vínculo em vez de acrescentar um.
     *
     * @return string token da segunda unidade, ou o código de exemplo
     */
    private static function token_outra_unidade(): string {
        global $DB;
        $unidades = $DB->get_records(unidades::TABELA_UNIDADE, null, 'id ASC', 'id', 0, 2);
        $segunda = array_values($unidades)[1] ?? null;
        return $segunda
            ? self::token_registro(unidades::TABELA_UNIDADE, (int) $segunda->id)
            : 'Unidade_didática_9002';
    }

    /**
     * Eventos de exemplo da lista de presença: um evento real da programação,
     * quando existe (a modalidade precisa de um evento que a importação resolva).
     *
     * @return array
     */
    private static function eventos_exemplo_lista(): array {
        global $DB;
        $sql = "SELECT ev.name, ev.starttime, ev.endtime, d.data
                  FROM {" . programacao::TABELA_EVENTO . "} ev
                  JOIN {" . programacao::TABELA_DIA . "} d ON d.id = ev.diaid
              ORDER BY d.data ASC, ev.starttime ASC, ev.id ASC";
        $registros = $DB->get_records_sql($sql, [], 0, 1);
        if (!$registros) {
            return [];
        }
        $evento = reset($registros);
        return [[
            'data' => date('Y-m-d', (int) $evento->data),
            'starttime' => (string) $evento->starttime,
            'endtime' => (string) $evento->endtime,
            'name' => (string) $evento->name,
        ]];
    }

    /**
     * Usuário por username ou id numérico. Username é único no Moodle.
     *
     * @param string $token
     * @return int 0 quando não existe
     */
    private static function usuario_por_token(string $token): int {
        global $DB;
        $token = trim($token);
        if ($token === '') {
            return 0;
        }
        $campo = ctype_digit($token) ? 'id' : 'username';
        return (int) $DB->get_field('user', 'id', [$campo => $token, 'deleted' => 0]);
    }

    /**
     * Id de tipo ou modalidade pelo código único.
     *
     * @param string $tabela
     * @param string $codigo
     * @return int 0 quando não existe
     */
    private static function id_por_codigo(string $tabela, string $codigo): int {
        global $DB;
        $codigo = trim($codigo);
        return $codigo === '' ? 0 : (int) $DB->get_field($tabela, 'id', ['title' => $codigo]);
    }

    /**
     * Converte dd/mm/aaaa ou aaaa-mm-dd em timestamp. O encerramento vai até o fim do dia.
     *
     * @param string $data
     * @param bool $fimdodia
     * @return int|null null quando a data é inválida
     */
    private static function timestamp_data(string $data, bool $fimdodia = false): ?int {
        $texto = trim($data);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $texto, $m)) {
            [$ano, $mes, $dia] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $texto, $m)) {
            [$ano, $mes, $dia] = [(int) $m[3], (int) $m[2], (int) $m[1]];
        } else {
            return null;
        }
        if (!checkdate($mes, $dia, $ano)) {
            return null;
        }
        return $fimdodia
            ? make_timestamp($ano, $mes, $dia, 23, 59, 59)
            : make_timestamp($ano, $mes, $dia, 0, 0, 0);
    }

    /**
     * Lê o cabeçalho e as linhas (ignora linhas vazias). Chaves das linhas = número no arquivo.
     *
     * @param string $conteudo
     * @return array ['cabecalho' => array, 'linhas' => array]
     */
    private static function ler(string $conteudo): array {
        $conteudo = preg_replace('/^\xEF\xBB\xBF/', '', $conteudo);
        $delimitador = self::detectar_delimitador($conteudo);
        $cabecalho = [];
        $linhas = [];
        $numero = 0;
        $handle = fopen('php://memory', 'r+');
        fwrite($handle, $conteudo);
        rewind($handle);
        while (($campos = fgetcsv($handle, 0, $delimitador)) !== false) {
            $numero++;
            if ($campos === [null]) {
                continue;
            }
            if ($numero === 1) {
                $cabecalho = array_map(static fn($campo): string => trim((string) $campo), $campos);
                continue;
            }
            $limpos = array_map(static fn($campo): string => trim((string) $campo), $campos);
            if (implode('', $limpos) === '') {
                continue;
            }
            $linhas[$numero] = $limpos;
        }
        fclose($handle);
        return ['cabecalho' => $cabecalho, 'linhas' => $linhas];
    }

    /**
     * Mapeia o cabeçalho do arquivo por nome normalizado, em qualquer ordem.
     *
     * @param array $cabecalho
     * @return array nome normalizado => índice
     */
    private static function mapear_cabecalho(array $cabecalho): array {
        $mapa = [];
        foreach ($cabecalho as $indice => $coluna) {
            $nome = self::normalizar_coluna($coluna);
            if ($nome !== '' && !array_key_exists($nome, $mapa)) {
                $mapa[$nome] = $indice;
            }
        }
        return $mapa;
    }

    /**
     * Nome de coluna sem acento, espaço, sublinhado ou hífen, em minúsculas.
     *
     * @param string $coluna
     * @return string
     */
    private static function normalizar_coluna(string $coluna): string {
        $coluna = \core_text::strtolower(trim($coluna));
        $coluna = strtr($coluna, [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c',
        ]);
        return preg_replace('/[^a-z0-9]/', '', $coluna) ?? '';
    }

    /**
     * Converte uma linha bruta em um array pelo cabeçalho do arquivo, com todas as
     * colunas conhecidas preenchidas (mesmo as ausentes no arquivo).
     *
     * @param array $campos
     * @param array $mapa nome normalizado => índice
     * @return array
     */
    private static function linha(array $campos, array $mapa): array {
        $dados = [];
        foreach (array_unique(array_merge(...array_values(self::CABECALHOS))) as $coluna) {
            $dados[$coluna] = isset($mapa[$coluna]) ? trim((string) ($campos[$mapa[$coluna]] ?? '')) : '';
        }
        $dados['tipo'] = strtolower($dados['tipo']);
        return $dados;
    }

    /**
     * Descobre o delimitador pelo cabeçalho: ponto e vírgula (Excel pt-BR) ou
     * vírgula (formato anterior). Delimitadores dentro de aspas não contam.
     *
     * @param string $conteudo arquivo sem BOM
     * @return string ',' ou ';'
     */
    private static function detectar_delimitador(string $conteudo): string {
        $linhas = preg_split('/\r\n|\n|\r/', $conteudo);
        $cabecalho = $linhas[0] ?? '';
        $virgulas = 0;
        $pontoEVirgulas = 0;
        $entreAspas = false;
        $total = strlen($cabecalho);
        for ($i = 0; $i < $total; $i++) {
            $caractere = $cabecalho[$i];
            if ($caractere === '"') {
                $entreAspas = !$entreAspas;
                continue;
            }
            if ($entreAspas) {
                continue;
            }
            if ($caractere === ',') {
                $virgulas++;
            } elseif ($caractere === ';') {
                $pontoEVirgulas++;
            }
        }
        return $pontoEVirgulas > $virgulas ? ';' : ',';
    }
}
