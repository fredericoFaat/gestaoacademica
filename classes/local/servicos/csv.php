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
 * Cada etapa tem o seu próprio arquivo: grupos, turmas, subturmas, tipos, modelos,
 * enquetes, ocupações, setores, vínculos, o currículo (tipos de unidade curricular,
 * unidades, ementas e elementos), o currículo da gestão curricular (módulo,
 * período, currículo, vínculo, pré-requisito, avaliação), os cursos e projetos
 * pedagógicos e a lista de presença. Upload é por entidade: linhas de outra
 * entidade viram erro de prévia, nunca importação silenciosa.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class csv {
    /** Entidades aceitas no CSV, na ordem em que aparecem nas telas. */
    public const ENTIDADES = [
        'grupo', 'turma', 'subturma', 'modelo', 'enquete', 'ocupacao', 'setor', 'acao', 'vinculo',
        'tipo_uc', 'unidade', 'ementa', 'tipo_conteudo', 'elemento',
        'fluxo_tipo', 'informe_modelo', 'informe_modelo_texto', 'informe', 'quadro', 'especialidade',
        'certificacao', 'competencia_tipo', 'competencia',
        'perfil', 'funcao_cognitiva_tipo', 'funcao_cognitiva',
        // Estrutura organizacional: a ocupação, o perfil ocupacional (ocupação +
        // competências + certificações) e o contexto ocupacional (ocupações +
        // competências).
        'perfil_ocupacional', 'contexto',
        'agenda_tipo', 'agenda', 'horario_modelo', 'programacao',
        'publicacao_modelo', 'publicacao',
        // Currículo da gestão curricular: as sete etapas do fluxo. O pré-requisito
        // não tem tabela própria (vive no JSON do vínculo), então a linha dele é
        // currículo + unidade vinculada + as unidades exigidas antes.
        'curriculo_modulo_tipo', 'curriculo_periodo_tipo', 'curriculo', 'curriculo_vinculo',
        'curriculo_prerequisito', 'curriculo_avaliacao_tipo', 'curriculo_avaliacao',
        // Cursos acadêmicos e projetos pedagógicos.
        'curso_tipo', 'curso', 'projeto', 'curso_vinculo',
        // Lista de presença: motivo de ausência e a lista entregue às caixas. O tipo
        // saiu da UI (é um tipo de fluxo) e não tem entidade própria.
        'lista_presenca_motivo', 'lista_presenca',
        // Diário de instrução: a etapa **Fato observado** tem as legendas do tipo
        // escolhido (é delas que saem os fatos observados) e a etapa **Diário de
        // instrução** tem o registro entregue ao fluxo.
        'legenda', 'diario',
        // Metodologia didática: cadastro único (nome, sigla, código, descrição e o
        // passo a passo em HTML).
        'metodologia',
    ];

    /** Cabeçalho de cada entidade (nomes normalizados: sem acento, espaço ou sublinhado). */
    private const CABECALHOS = [
        'grupo' => ['tipo', 'nome', 'codigo', 'descricao', 'usuarios', 'coortes'],
        'turma' => ['tipo', 'nome', 'codigo', 'descricao', 'usuarios', 'grupos'],
        'subturma' => ['tipo', 'nome', 'codigo', 'descricao', 'usuarios', 'turmas'],
        // Enquete: o **modelo** escolhe o tipo de fluxo (`tipocodigo`) e a enquete
        // tem o tipo derivado dele — a etapa Tipo de enquete saiu e não há entidade.
        'modelo' => ['tipo', 'nome', 'codigo', 'descricao', 'tipocodigo', 'perguntas'],
        'enquete' => ['tipo', 'nome', 'codigo', 'modelocodigo', 'subturmas', 'usuarios', 'datainicio', 'datafim', 'anonima'],
        'ocupacao' => ['tipo', 'nome', 'codigo', 'descricao'],
        'setor' => ['tipo', 'nome', 'codigo', 'descricao'],
        // Ação tem a sigla no CSV: é um campo do cadastro, como nos demais itens.
        'acao' => ['tipo', 'nome', 'codigo', 'sigla', 'descricao'],
        'vinculo' => ['tipo', 'usuario', 'ocupacoes', 'setores'],
        // Currículo: o código das cinco etapas é automático e serve só de referência.
        'tipo_uc' => ['tipo', 'nome', 'codigo', 'descricao'],
        'unidade' => ['tipo', 'nome', 'codigo', 'descricao', 'tipocodigo'],
        'ementa' => ['tipo', 'nome', 'codigo', 'descricao', 'unidades'],
        'tipo_conteudo' => ['tipo', 'nome', 'codigo', 'descricao'],
        // Conteúdo de aprendizagem: além das relações, leva a natureza da aula
        // (**Te** e/ou **Pr**), obrigatória como no formulário.
        'elemento' => ['tipo', 'nome', 'codigo', 'descricao', 'teoria', 'pratica', 'ementas',
            'competencias', 'tiposconteudo'],
        // Informes: o informe não tem nome próprio; a descrição é obrigatória. O
        // modelo de check-list é opcional e o snapshot dos itens vai em `checklist`.
        'fluxo_tipo' => ['tipo', 'nome', 'codigo', 'descricao', 'modalidades', 'tarefas'],
        'informe_modelo' => ['tipo', 'nome', 'codigo', 'descricao', 'itens'],
        // Modelo de informe (MINF): o tipo de fluxo vem em `tipocodigo` e os campos
        // do formulário vão em `campos`, um JSON de lista com `nome` e `tipo`
        // (`texto` = textarea, `input` = linha única).
        'informe_modelo_texto' => ['tipo', 'nome', 'codigo', 'descricao', 'tipocodigo', 'campos'],
        'informe' => ['tipo', 'codigo', 'tipocodigo', 'modelocodigo', 'descricao', 'checklist'],
        // Especialidades, competências, funções e programação.
        'quadro' => ['tipo', 'nome', 'codigo', 'descricao'],
        'especialidade' => ['tipo', 'nome', 'codigo', 'descricao', 'quadros'],
        // Certificação leva a sigla, como a ação: é campo do cadastro.
        'certificacao' => ['tipo', 'nome', 'codigo', 'sigla', 'descricao'],
        'competencia_tipo' => ['tipo', 'nome', 'codigo', 'descricao'],
        'competencia' => ['tipo', 'nome', 'codigo', 'descricao', 'tipocodigo'],
        'perfil' => ['tipo', 'nome', 'codigo', 'descricao', 'competencias'],
        'funcao_cognitiva_tipo' => ['tipo', 'nome', 'codigo', 'descricao'],
        'funcao_cognitiva' => ['tipo', 'nome', 'codigo', 'descricao', 'tipocodigo'],
        'perfil_ocupacional' => ['tipo', 'nome', 'codigo', 'descricao', 'ocupacao', 'competencias',
            'certificacoes'],
        'contexto' => ['tipo', 'nome', 'codigo', 'descricao', 'ocupacoes', 'competencias'],
        'agenda_tipo' => ['tipo', 'nome', 'codigo', 'descricao'],
        'agenda' => ['tipo', 'nome', 'codigo', 'descricao', 'tipocodigo'],
        'horario_modelo' => ['tipo', 'nome', 'codigo', 'descricao', 'eventos'],
        'programacao' => ['tipo', 'agendacodigo', 'modelocodigo', 'dias'],
        // Publicações: o modelo escolhe o tipo de fluxo e tem os campos; a publicação
        // tem os valores preenchidos na ordem dos campos do modelo. Não há etapa de
        // tipo de publicação: o `tipocodigo` é o código de um tipo de fluxo (`fluxo_tipo`).
        'publicacao_modelo' => ['tipo', 'nome', 'codigo', 'descricao', 'tipocodigo', 'template', 'slots'],
        'publicacao' => ['tipo', 'modelocodigo', 'valores'],
        // Currículo: o código de cada etapa é automático (TMOD/TPER/CCLO/TAVA/AAPR)
        // e serve só de referência; o vínculo e o pré-requisito apontam para os
        // códigos do currículo e da unidade curricular. A avaliação lista as
        // unidades, os tipos de avaliação e os quizzes.
        'curriculo_modulo_tipo' => ['tipo', 'nome', 'codigo', 'descricao'],
        'curriculo_periodo_tipo' => ['tipo', 'nome', 'codigo', 'descricao'],
        'curriculo' => ['tipo', 'nome', 'codigo', 'descricao', 'datainicio'],
        'curriculo_vinculo' => ['tipo', 'curriculocodigo', 'unidadecodigo', 'cargahoraria',
            'modulocodigo', 'periodocodigo', 'cursos'],
        'curriculo_prerequisito' => ['tipo', 'curriculocodigo', 'unidadecodigo', 'prerequisitos'],
        'curriculo_avaliacao_tipo' => ['tipo', 'nome', 'codigo', 'descricao'],
        'curriculo_avaliacao' => ['tipo', 'nome', 'codigo', 'descricao', 'unidades',
            'tiposavaliacao', 'quizzes'],
        // Cursos e projetos pedagógicos: o tipo do curso é opcional (célula vazia
        // grava sem tipo) e o vínculo precisa das quatro referências e das listas.
        'curso_tipo' => ['tipo', 'nome', 'codigo', 'descricao'],
        'curso' => ['tipo', 'nome', 'codigo', 'descricao', 'tipocodigo'],
        'projeto' => ['tipo', 'nome', 'codigo', 'descricao'],
        'curso_vinculo' => ['tipo', 'cursocodigo', 'projetocodigo', 'curriculocodigo',
            'perfilcodigo', 'turmas', 'especialidades'],
        // Lista de presença: o motivo de ausência e a lista, que aponta os eventos
        // da programação e a presença de cada estudante. O `tipocodigo` da lista é
        // o código de um **tipo de fluxo**.
        'lista_presenca_motivo' => ['tipo', 'nome', 'codigo', 'sigla', 'descricao'],
        // A lista não tem campo Nome: o código (gerado na gravação) é o rótulo.
        'lista_presenca' => ['tipo', 'codigo', 'tipocodigo', 'projetocodigo', 'responsavel',
            'observacoes', 'eventos', 'presencas'],
        // Fato observado: a legenda do tipo de legenda, que vira fato no diário.
        'legenda' => ['tipo', 'nome', 'codigo', 'sigla', 'descricao', 'tipocodigo'],
        // Diário de instrução: também não tem nome (o código DINT é o rótulo).
        // `alunos` é um JSON com `usuario`, `observacao` e `fatos` (códigos das
        // legendas marcadas no estudante), como as presenças da lista.
        'diario' => ['tipo', 'codigo', 'tipocodigo', 'tipolegendacodigo', 'curso', 'descricao',
            'alunos'],
        // Metodologia didática: o código é editável no cadastro, então a coluna
        // carrega o código do registro; vazia, o serviço gera o próximo MTDD.
        'metodologia' => ['tipo', 'nome', 'codigo', 'sigla', 'descricao', 'passos'],
    ];

    /** Prefixo do código de exemplo por entidade com código próprio. */
    private const PREFIXO_CODIGO = [
        'grupo' => 'GRPO',
        'turma' => 'TRMA',
        'subturma' => 'STMA',
        'modelo' => 'TMEQ',
        'ocupacao' => 'OCUP',
        'setor' => 'STOR',
        'acao' => 'ACAO',
        'tipo_uc' => 'TUCR',
        'unidade' => 'UCLR',
        'ementa' => 'EMTA',
        'tipo_conteudo' => 'TCAP',
        'elemento' => 'ELCR',
        'fluxo_tipo' => 'TIFM',
        'informe_modelo' => 'MCLS',
        'informe_modelo_texto' => 'MINF',
        'informe' => 'IFME',
        'quadro' => 'QADR',
        'especialidade' => 'ESPC',
        'certificacao' => 'CETF',
        'competencia_tipo' => 'TCMP',
        'competencia' => 'COMP',
        'perfil' => 'PEFL',
        'funcao_cognitiva_tipo' => 'TFCG',
        'funcao_cognitiva' => 'FCOG',
        'perfil_ocupacional' => 'POCU',
        'contexto' => 'CXEP',
        'agenda_tipo' => 'TAGD',
        'agenda' => 'AGDA',
        'horario_modelo' => 'MHRO',
        'publicacao_modelo' => 'MPBL',
        'curriculo_modulo_tipo' => 'TMOD',
        'curriculo_periodo_tipo' => 'TPER',
        'curriculo' => 'CCLO',
        'curriculo_avaliacao_tipo' => 'TAVA',
        'curriculo_avaliacao' => 'AAPR',
        'curso_tipo' => 'TCSO',
        'curso' => 'CRSO',
        'projeto' => 'PPCS',
        'lista_presenca_motivo' => 'MTLP',
        'lista_presenca' => 'LTPR',
        'legenda' => 'LEGD',
        'diario' => 'DINT',
        'metodologia' => 'MTDD',
    ];

    /** Entidades cujo código é gerado pelo sistema: a coluna é só referência. */
    private const CODIGO_AUTOMATICO = [
        'vinculo', 'enquete', 'tipo_uc', 'unidade', 'ementa', 'tipo_conteudo', 'elemento',
        'fluxo_tipo', 'informe_modelo', 'informe_modelo_texto', 'quadro', 'especialidade',
        'certificacao', 'competencia_tipo', 'competencia',
        'perfil', 'funcao_cognitiva_tipo', 'funcao_cognitiva', 'perfil_ocupacional', 'contexto',
        'agenda_tipo', 'agenda', 'horario_modelo', 'publicacao_modelo',
        'publicacao',
        // As etapas novas: quando a célula do código vem vazia, quem gera é o
        // serviço (prefixo + 4 dígitos), então a coluna é só referência.
        'curriculo_modulo_tipo', 'curriculo_periodo_tipo', 'curriculo', 'curriculo_vinculo',
        'curriculo_prerequisito', 'curriculo_avaliacao_tipo', 'curriculo_avaliacao',
        'curso_tipo', 'curso', 'projeto', 'curso_vinculo',
        'lista_presenca_motivo', 'lista_presenca',
        // Legenda (LEGD) e diário (DINT): o código é gerado pelo serviço e a
        // coluna do arquivo é só referência.
        'legenda', 'diario',
    ];

    /**
     * Delimitador da exportação e do modelo: ponto e vírgula é o padrão do Excel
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
            $preparada = self::preparar($linha, $entidade);
            if ($preparada['erros']) {
                foreach ($preparada['erros'] as $mensagem) {
                    $erros[] = ['linha' => $numero, 'erro' => $mensagem];
                }
                continue;
            }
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
                        && trim((string) ($linha['code'] ?? '')) === '') {
                    $linha['code'] = self::codigo_automatico($entidade);
                }
                match ($entidade) {
                    'grupo', 'turma', 'subturma' => gestor::salvar($entidade, $linha, $userid),
                    'modelo' => enquetes::salvar_modelo($linha, $userid),
                    'enquete' => enquetes::salvar_enquete($linha, $userid),
                    'ocupacao' => estrutura::salvar_item(estrutura::TABELA_OCUPACAO, $linha, $userid),
                    'setor' => estrutura::salvar_item(estrutura::TABELA_SETOR, $linha, $userid),
                    'acao' => estrutura::salvar_item(estrutura::TABELA_ACAO, $linha, $userid),
                    'vinculo' => estrutura::salvar_vinculo($linha, $userid),
                    'tipo_uc' => unidades::salvar_tipo($linha, $userid),
                    'unidade' => unidades::salvar_unidade($linha, $userid),
                    'ementa' => unidades::salvar_ementa($linha, $userid),
                    'tipo_conteudo' => unidades::salvar_tipo_conteudo($linha, $userid),
                    'elemento' => unidades::salvar_elemento($linha, $userid),
                    'fluxo_tipo' => informes::salvar_tipo($linha, $userid),
                    'informe_modelo' => informes::salvar_modelo($linha, $userid),
                    'informe_modelo_texto' => informes::salvar_modelo_texto($linha, $userid),
                    'informe' => informes::salvar($linha, $userid),
                    'quadro' => especialidades::salvar_quadro($linha, $userid),
                    'especialidade' => especialidades::salvar_especialidade($linha, $userid),
                    'certificacao' => especialidades::salvar_certificacao($linha, $userid),
                    'competencia_tipo' => competencias::salvar_tipo($linha, $userid),
                    'competencia' => competencias::salvar_competencia($linha, $userid),
                    'perfil' => competencias::salvar_perfil($linha, $userid),
                    'funcao_cognitiva_tipo' => competencias::salvar_funcao_tipo($linha, $userid),
                    'funcao_cognitiva' => competencias::salvar_funcao_cognitiva($linha, $userid),
                    'perfil_ocupacional' => estrutura::salvar_perfil_ocupacional($linha, $userid),
                    'contexto' => estrutura::salvar_contexto($linha, $userid),
                    'agenda_tipo' => programacao::salvar_tipo($linha, $userid),
                    'agenda' => programacao::salvar_agenda($linha, $userid),
                    'horario_modelo' => programacao::salvar_modelo($linha, $userid),
                    'programacao' => programacao::salvar_programacao($linha, $userid),
                    'publicacao_modelo' => publicacoes::salvar_modelo($linha, $userid),
                    'publicacao' => publicacoes::salvar($linha, $userid),
                    'curriculo_modulo_tipo' => curriculos::salvar_modulo($linha, $userid),
                    'curriculo_periodo_tipo' => curriculos::salvar_periodo($linha, $userid),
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
                    'lista_presenca_motivo' => listas_presenca::salvar_motivo($linha, $userid),
                    'lista_presenca' => listas_presenca::salvar_lista($linha, $userid),
                    'legenda' => legendas::salvar($linha, $userid),
                    'diario' => diarios::salvar($linha, $userid),
                    'metodologia' => metodologias::salvar($linha, $userid),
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
     * `ENTIDADES` passam por aqui em `exportar()`/`modelo()` e as exportações que
     * não são de cadastro, como o Boletim de Caixas, usam o mesmo formato (§16).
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
     * Gera o modelo com o cabeçalho e uma linha de exemplo da entidade.
     *
     * @param string $entidade
     * @param int $userid usuário da sessão, usado no exemplo de fluxo e de vínculo
     * @return string
     */
    public static function modelo(string $entidade, int $userid = 0): string {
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
        $decodificar = static fn(string $campo): array => array_map('intval', json_decode((string) ($registro->{$campo} ?? ''), true) ?: []);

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
        if (in_array($entidade, ['grupo', 'turma', 'subturma'], true)) {
            foreach (gestor::listar($entidade) as $registro) {
                $vinculos = self::vinculos_exportados($registro, $entidade);
                $linhas[] = match ($entidade) {
                    'grupo' => [$entidade, $registro->name, $registro->code, $registro->description,
                        $vinculos['usuarios'], $vinculos['coortes']],
                    'turma' => [$entidade, $registro->name, $registro->code, $registro->description,
                        $vinculos['usuarios'], $vinculos['grupos']],
                    default => [$entidade, $registro->name, $registro->code, $registro->description,
                        $vinculos['usuarios'], $vinculos['turmas']],
                };
            }
            return $linhas;
        }

        if ($entidade === 'modelo') {
            foreach (enquetes::listar_modelos() as $modelo) {
                $linhas[] = [
                    $entidade,
                    $modelo->name,
                    $modelo->code,
                    $modelo->description,
                    self::codigo_registro(enquetes::TABELA_TIPO, (int) $modelo->tipoid),
                    json_encode($modelo->perguntas, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'enquete') {
            $modelos = $DB->get_records_menu(enquetes::TABELA_MODELO, null, '', 'id, code');
            foreach (enquetes::listar_enquetes() as $enquete) {
                $subturmas = [];
                foreach (json_decode((string) ($enquete->subturmaids ?? ''), true) ?: [] as $sid) {
                    $subturmas[] = self::token_registro('local_gestaoacademica_subturma', (int) $sid);
                }
                $usuarios = [];
                foreach (json_decode((string) ($enquete->userids ?? ''), true) ?: [] as $uid) {
                    $username = $DB->get_field('user', 'username', ['id' => (int) $uid]);
                    if ($username) {
                        $usuarios[] = $username;
                    }
                }
                $linhas[] = [
                    $entidade,
                    $enquete->name,
                    $enquete->code,
                    $modelos[(int) $enquete->modeloid] ?? '',
                    implode('|', array_filter($subturmas, 'strlen')),
                    implode('|', array_filter($usuarios, 'strlen')),
                    date('d/m/Y', (int) $enquete->datainicio),
                    date('d/m/Y', (int) $enquete->datafim),
                    !empty($enquete->anonima) ? 'Sim' : 'Não',
                ];
            }
            return $linhas;
        }

        if ($entidade === 'tipo_uc') {
            foreach (unidades::listar_tipos() as $tipo) {
                $linhas[] = [$entidade, $tipo['name'], $tipo['code'], $tipo['description']];
            }
            return $linhas;
        }

        if ($entidade === 'unidade') {
            $tipos = $DB->get_records_menu(unidades::TABELA_TIPO, null, '', 'id, code');
            foreach (unidades::listar_unidades() as $unidade) {
                $linhas[] = [
                    $entidade,
                    $unidade['name'],
                    $unidade['code'],
                    $unidade['description'],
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
                    $ementa['name'],
                    $ementa['code'],
                    $ementa['description'],
                    implode('|', array_filter($unidades, 'strlen')),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'tipo_conteudo') {
            foreach (unidades::listar_tipos_conteudo() as $tipo) {
                $linhas[] = [$entidade, $tipo['name'], $tipo['code'], $tipo['description']];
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
                    $elemento['name'],
                    $elemento['code'],
                    $elemento['description'],
                    !empty($elemento['teoria']) ? 'Sim' : 'Não',
                    !empty($elemento['pratica']) ? 'Sim' : 'Não',
                    implode('|', array_filter($ementas, 'strlen')),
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
                $linhas[] = [$entidade, $tipo->name, $tipo->code, (string) $tipo->description,
                    implode('|', $tipo->modalidades), implode('|', $tarefas)];
            }
            return $linhas;
        }

        if ($entidade === 'informe_modelo') {
            foreach (informes::listar_modelos() as $modelo) {
                $linhas[] = [
                    $entidade,
                    $modelo['name'],
                    $modelo['code'],
                    $modelo['description'],
                    json_encode($modelo['itens'], JSON_UNESCAPED_UNICODE),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'informe_modelo_texto') {
            // O `tipocodigo` é o código do **tipo de fluxo** do modelo e `campos`
            // repete a lista do formulário, na ordem, com o tipo de cada campo.
            foreach (informes::listar_modelos_texto() as $modelo) {
                $linhas[] = [
                    $entidade,
                    $modelo['name'],
                    $modelo['code'],
                    $modelo['description'],
                    self::codigo_registro(enquetes::TABELA_TIPO, (int) ($modelo['tipoid'] ?? 0)),
                    json_encode(array_map(static fn(array $area): array => [
                        'nome' => $area['nome'],
                        'tipo' => $area['tipo'] ?? 'texto',
                    ], $modelo['areas']), JSON_UNESCAPED_UNICODE),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'informe') {
            $tipos = $DB->get_records_menu(enquetes::TABELA_TIPO, null, '', 'id, code');
            $modelos = [];
            foreach (informes::listar_modelos() as $modelo) {
                $modelos[(int) $modelo['id']] = (string) $modelo['code'];
            }
            foreach (informes::listar() as $informe) {
                $linhas[] = [
                    $entidade,
                    $informe['code'],
                    (string) ($tipos[(int) $informe['tipoid']] ?? ''),
                    (string) ($modelos[(int) $informe['informemodeloid']] ?? ''),
                    $informe['description'],
                    $informe['checklist'] ? json_encode($informe['checklist'], JSON_UNESCAPED_UNICODE) : '',
                ];
            }
            return $linhas;
        }

        if ($entidade === 'quadro') {
            foreach (especialidades::listar_quadros() as $quadro) {
                $linhas[] = [$entidade, $quadro['name'], $quadro['code'], $quadro['description']];
            }
            return $linhas;
        }

        if ($entidade === 'certificacao') {
            foreach (especialidades::listar_certificacoes() as $certificacao) {
                $linhas[] = [$entidade, $certificacao['name'], $certificacao['code'],
                    $certificacao['sigla'], $certificacao['description']];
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
                    $especialidade['name'],
                    $especialidade['code'],
                    $especialidade['description'],
                    implode('|', array_filter($quadros, 'strlen')),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'competencia_tipo') {
            foreach (competencias::listar_tipos() as $tipo) {
                $linhas[] = [$entidade, $tipo['name'], $tipo['code'], $tipo['description']];
            }
            return $linhas;
        }

        if ($entidade === 'competencia') {
            $tipos = $DB->get_records_menu(competencias::TABELA_TIPO, null, '', 'id, code');
            foreach (competencias::listar_competencias() as $competencia) {
                $linhas[] = [
                    $entidade,
                    $competencia['name'],
                    $competencia['code'],
                    $competencia['description'],
                    (string) ($tipos[(int) $competencia['tipoid']] ?? ''),
                ];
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
                    $perfil['name'],
                    $perfil['code'],
                    $perfil['description'],
                    implode('|', array_filter($lista, 'strlen')),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'funcao_cognitiva_tipo') {
            foreach (competencias::listar_funcao_tipos() as $tipo) {
                $linhas[] = [$entidade, $tipo['name'], $tipo['code'], $tipo['description']];
            }
            return $linhas;
        }

        if ($entidade === 'funcao_cognitiva') {
            $tipos = $DB->get_records_menu(competencias::TABELA_FUNCAO_TIPO, null, '', 'id, code');
            foreach (competencias::listar_funcoes_cognitivas() as $funcao) {
                $linhas[] = [
                    $entidade,
                    $funcao['name'],
                    $funcao['code'],
                    $funcao['description'],
                    (string) ($tipos[(int) $funcao['tipoid']] ?? ''),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'perfil_ocupacional') {
            foreach (estrutura::listar_perfis_ocupacionais() as $perfil) {
                $listaCompetencias = array_map(
                    static fn(int $id): string => self::token_registro(competencias::TABELA_COMPETENCIA, $id),
                    $perfil['competenciaids']
                );
                $listaCertificacoes = array_map(
                    static fn(int $id): string => self::token_registro(especialidades::TABELA_CERTIFICACAO, $id),
                    $perfil['certificacaoids']
                );
                $linhas[] = [
                    $entidade,
                    $perfil['name'],
                    $perfil['code'],
                    $perfil['description'],
                    self::token_registro(estrutura::TABELA_OCUPACAO, (int) $perfil['ocupacaoid']),
                    implode('|', array_filter($listaCompetencias, 'strlen')),
                    implode('|', array_filter($listaCertificacoes, 'strlen')),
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
                    $contexto['name'],
                    $contexto['code'],
                    $contexto['description'],
                    implode('|', array_filter($lista, 'strlen')),
                    implode('|', array_filter($listaCompetencias, 'strlen')),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'agenda_tipo') {
            foreach (programacao::listar()['tipos'] as $tipo) {
                $linhas[] = [$entidade, $tipo['name'], $tipo['code'], $tipo['description']];
            }
            return $linhas;
        }

        if ($entidade === 'agenda') {
            foreach (programacao::listar()['agendas'] as $agenda) {
                $linhas[] = [$entidade, $agenda['name'], $agenda['code'], $agenda['description'],
                    $agenda['tipocode']];
            }
            return $linhas;
        }

        if ($entidade === 'horario_modelo') {
            foreach (programacao::listar()['modelos'] as $modelo) {
                $linhas[] = [
                    $entidade,
                    $modelo['name'],
                    $modelo['code'],
                    $modelo['description'],
                    json_encode($modelo['eventos'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'programacao') {
            foreach (programacao::listar()['programacoes'] as $item) {
                // A agenda nasce com uma programação vazia; só entra no CSV a
                // que já tem modelo de horário e dias configurados.
                if ((int) $item['modeloid'] <= 0 || (int) $item['totaldias'] === 0) {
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
                    $item['agendacode'],
                    $item['modelocode'],
                    json_encode($dias, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'publicacao_modelo') {
            $tipos = $DB->get_records_menu(enquetes::TABELA_TIPO, null, '', 'id, code');
            foreach (publicacoes::listar_modelos() as $modelo) {
                $linhas[] = [
                    $entidade,
                    $modelo['name'],
                    $modelo['code'],
                    $modelo['description'],
                    (string) ($tipos[(int) $modelo['tipoid']] ?? ''),
                    $modelo['template'],
                    json_encode($modelo['slots'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'publicacao') {
            foreach (publicacoes::listar() as $item) {
                $modelo = publicacoes::detalhar_modelo((int) $item['modeloid']);
                $valores = publicacoes::valores((int) $item['id']);
                $exportados = [];
                foreach ($modelo['slots'] as $slot) {
                    $exportados[$slot['token']] = self::valor_publicacao_exportado(
                        $slot['tipo'], $valores[$slot['token']] ?? '');
                }
                $linhas[] = [
                    $entidade,
                    $modelo['code'],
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
                $linhas[] = [$entidade, $item['name'], $item['code'], $item['description']];
            }
            return $linhas;
        }

        if ($entidade === 'curriculo') {
            foreach (curriculos::listar()['curriculos'] as $item) {
                $linhas[] = [$entidade, $item['name'], $item['code'], $item['description'],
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
                    self::codigo_registro(curriculos::TABELA_CURRICULO, (int) $vinculo['curriculoid']),
                    self::codigo_registro(unidades::TABELA_UNIDADE, (int) $vinculo['unidadecurricularid']),
                    (string) $vinculo['cargahoraria'],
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
                    $avaliacao['name'],
                    $avaliacao['code'],
                    $avaliacao['description'],
                    implode('|', array_filter($unidades, 'strlen')),
                    implode('|', array_filter($tipos, 'strlen')),
                    implode('|', array_filter($quizzes, 'strlen')),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'curso_tipo') {
            foreach (cursos::listar()['tipos'] as $item) {
                $linhas[] = [$entidade, $item['name'], $item['code'], $item['description']];
            }
            return $linhas;
        }

        if ($entidade === 'curso') {
            foreach (cursos::listar()['cursos'] as $curso) {
                $linhas[] = [
                    $entidade,
                    $curso['name'],
                    $curso['code'],
                    $curso['description'],
                    self::codigo_registro(cursos::TABELA_TIPO, (int) $curso['tipoid']),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'projeto') {
            foreach (projetos::listar()['projetos'] as $item) {
                $linhas[] = [$entidade, $item['name'], $item['code'], $item['description']];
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

        if ($entidade === 'lista_presenca_motivo') {
            foreach (listas_presenca::listar_motivos() as $motivo) {
                $linhas[] = [$entidade, $motivo['name'], $motivo['code'], $motivo['sigla'], $motivo['description']];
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
                    $presencas[] = [
                        'usuario' => (string) $DB->get_field('user', 'username', ['id' => (int) $aluno['userid']]),
                        'presenca' => (string) $aluno['presenca'],
                    ];
                }
                // O responsável é o estudante da primeira tarefa do fluxo.
                $primeira = $DB->get_record(tarefas::TABELA_ETAPA,
                    ['enqueteid' => $enqueteid, 'ordem' => 1], 'userid', IGNORE_MISSING);
                $linhas[] = [
                    $entidade,
                    $detalhe['code'],
                    self::codigo_registro(enquetes::TABELA_TIPO, (int) $detalhe['tipoid']),
                    (string) $detalhe['projetocode'],
                    $primeira ? (string) $DB->get_field('user', 'username', ['id' => (int) $primeira->userid]) : '',
                    (string) $detalhe['observacoes'],
                    json_encode($eventos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    json_encode($presencas, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'legenda') {
            foreach (legendas::listar('legenda') as $legenda) {
                $linhas[] = [
                    $entidade,
                    $legenda['name'],
                    $legenda['code'],
                    (string) ($legenda['sigla'] ?? ''),
                    $legenda['description'],
                    self::codigo_registro(legendas::TABELA_TIPO, (int) $legenda['tipoid']),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'diario') {
            foreach (diarios::listar() as $resumo) {
                $detalhe = diarios::detalhar((int) $resumo['id']);
                // Os fatos do diário são o snapshot das legendas do tipo: o código
                // do fato é o da legenda que o originou.
                $codigos = [];
                $tipolegendaid = 0;
                foreach ($detalhe['fatos'] as $fato) {
                    $tipolegendaid = $tipolegendaid ?: (int) $fato['tipolegendaid'];
                    $codigos[(int) $fato['legendaid']] = (string) $fato['code'];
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
                $linhas[] = [
                    $entidade,
                    (string) $detalhe['code'],
                    self::codigo_registro(enquetes::TABELA_TIPO, (int) $detalhe['tipoid']),
                    self::codigo_registro(legendas::TABELA_TIPO, $tipolegendaid),
                    self::token_curso((int) $detalhe['cursoid']),
                    (string) $detalhe['description'],
                    json_encode($alunos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'metodologia') {
            foreach (metodologias::listar() as $metodologia) {
                $linhas[] = [
                    $entidade,
                    $metodologia['name'],
                    $metodologia['code'],
                    (string) ($metodologia['sigla'] ?? ''),
                    $metodologia['description'],
                    (string) ($metodologia['passos'] ?? ''),
                ];
            }
            return $linhas;
        }

        // Setor e ocupação têm a mesma forma: nome, código e descrição. A ação leva
        // também a sigla, que é campo do cadastro dela.
        $tabelasEstrutura = [
            'ocupacao' => estrutura::TABELA_OCUPACAO,
            'acao' => estrutura::TABELA_ACAO,
        ];
        $tabela = $tabelasEstrutura[$entidade] ?? estrutura::TABELA_SETOR;
        foreach (estrutura::listar($tabela) as $item) {
            $linhas[] = $entidade === 'acao'
                ? [$entidade, $item->name, $item->code, (string) ($item->sigla ?? ''), $item->description]
                : [$entidade, $item->name, $item->code, $item->description];
        }
        return $linhas;
    }

    /**
     * Valor de um slot da publicação no formato aceito pela importação.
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
     * Valores de exemplo da publicação, um por slot do primeiro modelo cadastrado.
     *
     * @param int $userid usuário usado nos slots de lista
     * @return array token => valor
     */
    private static function valores_exemplo_publicacao(int $userid): array {
        global $DB;
        $slots = $DB->get_field_select(publicacoes::TABELA_MODELO, 'slots', '1 = 1', [], IGNORE_MULTIPLE);
        $slots = json_decode((string) $slots, true);
        if (!is_array($slots) || !$slots) {
            return ['texto' => 'Texto de exemplo'];
        }
        $usuario = $userid > 0 ? (string) $DB->get_field('user', 'username', ['id' => $userid]) : '';
        $ocupacao = (string) $DB->get_field_select(estrutura::TABELA_OCUPACAO, 'name', '1 = 1', [], IGNORE_MULTIPLE);
        $unidade = (string) $DB->get_field_select(unidades::TABELA_UNIDADE, 'name', '1 = 1', [], IGNORE_MULTIPLE);
        $valores = [];
        foreach ($slots as $slot) {
            $token = (string) ($slot['token'] ?? 'texto');
            $tipo = (string) ($slot['tipo'] ?? publicacoes::TEXTO);
            $valores[$token] = match ($tipo) {
                publicacoes::USUARIOS => $usuario,
                publicacoes::OCUPACOES => $ocupacao,
                publicacoes::UNIDADES => $unidade,
                publicacoes::DATA => date('d/m/Y'),
                default => 'Texto de exemplo',
            };
        }
        return $valores;
    }

    /**
     * Linha de exemplo do modelo, com valores que a importação aceita.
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
            : 'STMA9001';

        return match ($entidade) {
            'grupo' => [$entidade, 'Grupo exemplo', $codigo, 'Descrição de exemplo', $eu, ''],
            'turma' => [$entidade, 'Turma exemplo', $codigo, 'Descrição de exemplo', $eu, ''],
            'subturma' => [$entidade, 'Subturma exemplo', $codigo, 'Descrição de exemplo', $eu, ''],
            'modelo' => [
                $entidade,
                'Modelo de enquete exemplo',
                $codigo,
                'Descrição de exemplo',
                self::codigo_ou_exemplo_modalidade(enquetes::TABELA_TIPO, 'TIFM9001', 'enquete'),
                json_encode([['tipo' => 'escala10', 'enunciado' => 'Como você avalia o atendimento?']], JSON_UNESCAPED_UNICODE),
            ],
            'enquete' => [
                $entidade,
                'Enquete exemplo',
                'ENQU9001',
                (string) ($DB->get_field_select(enquetes::TABELA_MODELO, 'code', '1 = 1', [], IGNORE_MULTIPLE) ?: 'TMEQ9001'),
                $subturmaToken,
                $eu,
                date('d/m/Y'),
                date('d/m/Y', time() + 30 * DAYSECS),
                'Não',
            ],
            'ocupacao' => [$entidade, 'Ocupação exemplo', $codigo, 'Descrição de exemplo'],
            'setor' => [$entidade, 'Setor exemplo', $codigo, 'Descrição de exemplo'],
            'acao' => [$entidade, 'Ação exemplo', $codigo, 'ACAO', 'Descrição de exemplo'],
            'publicacao_modelo' => [
                $entidade,
                'Modelo de publicação exemplo',
                $codigo,
                'Descrição de exemplo',
                self::codigo_ou_exemplo_modalidade(enquetes::TABELA_TIPO, 'TIFM9001', 'publicacao'),
                '{{usuarios}} foi designado para {{ocupacoes}}',
                json_encode([
                    ['token' => 'usuarios', 'tipo' => publicacoes::USUARIOS],
                    ['token' => 'ocupacoes', 'tipo' => publicacoes::OCUPACOES],
                ], JSON_UNESCAPED_UNICODE),
            ],
            'publicacao' => [
                $entidade,
                (string) ($DB->get_field_select(publicacoes::TABELA_MODELO, 'code',
                    '1 = 1', [], IGNORE_MULTIPLE) ?: 'MPBL9001'),
                json_encode(self::valores_exemplo_publicacao($userid), JSON_UNESCAPED_UNICODE),
            ],
            'curriculo_modulo_tipo' => [$entidade, 'Tipo de módulo exemplo', $codigo, 'Descrição de exemplo'],
            'curriculo_periodo_tipo' => [$entidade, 'Tipo de período exemplo', $codigo, 'Descrição de exemplo'],
            'curriculo' => [$entidade, 'Currículo exemplo', $codigo, 'Descrição de exemplo', date('d/m/Y')],
            'curriculo_vinculo' => [
                $entidade,
                self::codigo_ou_exemplo(curriculos::TABELA_CURRICULO, 'CCLO9001'),
                self::token_ou_exemplo(unidades::TABELA_UNIDADE, 'UCLR9001'),
                '80',
                self::codigo_ou_exemplo(curriculos::TABELA_MODULO, 'TMOD9001'),
                self::codigo_ou_exemplo(curriculos::TABELA_PERIODO, 'TPER9001'),
                '',
            ],
            'curriculo_prerequisito' => [
                $entidade,
                self::codigo_ou_exemplo(curriculos::TABELA_CURRICULO, 'CCLO9001'),
                self::token_ou_exemplo(unidades::TABELA_UNIDADE, 'UCLR9001'),
                self::token_outra_unidade(),
            ],
            'curriculo_avaliacao_tipo' => [$entidade, 'Tipo de avaliação exemplo', $codigo, 'Descrição de exemplo'],
            'curriculo_avaliacao' => [
                $entidade,
                'Avaliação exemplo',
                $codigo,
                'Descrição de exemplo',
                self::token_ou_exemplo(unidades::TABELA_UNIDADE, 'UCLR9001'),
                self::token_ou_exemplo(curriculos::TABELA_AVALIACAO_TIPO, 'TAVA9001'),
                '',
            ],
            'curso_tipo' => [$entidade, 'Tipo de curso acadêmico exemplo', $codigo, 'Descrição de exemplo'],
            'curso' => [
                $entidade,
                'Curso acadêmico exemplo',
                $codigo,
                'Descrição de exemplo',
                self::codigo_ou_exemplo(cursos::TABELA_TIPO, 'TCSO9001'),
            ],
            'projeto' => [$entidade, 'Projeto pedagógico exemplo', $codigo, 'Descrição de exemplo'],
            'curso_vinculo' => [
                $entidade,
                self::codigo_ou_exemplo(cursos::TABELA_CURSO, 'CRSO9001'),
                self::codigo_ou_exemplo(projetos::TABELA, 'PPCS9001'),
                self::codigo_ou_exemplo(curriculos::TABELA_CURRICULO, 'CCLO9001'),
                self::codigo_ou_exemplo(competencias::TABELA_PERFIL, 'PEFL9001'),
                self::token_ou_exemplo('local_gestaoacademica_turma', 'TRMA9001'),
                self::token_ou_exemplo(especialidades::TABELA_ESPECIALIDADE, 'ESPC9001'),
            ],
            'lista_presenca_motivo' => [$entidade, 'Motivo de ausência exemplo', $codigo, 'MOT', 'Descrição de exemplo'],
            'legenda' => [
                $entidade,
                'Fato observado exemplo',
                $codigo,
                'FAT',
                'Descrição de exemplo',
                self::codigo_ou_exemplo(legendas::TABELA_TIPO, 'TLEQ9001'),
            ],
            'diario' => [
                $entidade,
                'DINT9001',
                self::codigo_ou_exemplo_modalidade(enquetes::TABELA_TIPO, 'TIFM9001', 'diario'),
                self::codigo_ou_exemplo(legendas::TABELA_TIPO, 'TLEQ9001'),
                (string) ($DB->get_field_select('course', 'fullname', 'id > 1', [], IGNORE_MULTIPLE)
                    ?: 'Curso exemplo'),
                'Descrição de exemplo',
                json_encode([['usuario' => $eu, 'observacao' => '', 'fatos' => []]],
                    JSON_UNESCAPED_UNICODE),
            ],
            'metodologia' => [
                $entidade,
                'Metodologia didática exemplo',
                $codigo,
                'MTD',
                'Descrição de exemplo',
                '<ol><li>Primeiro passo</li><li>Segundo passo</li></ol>',
            ],
            'lista_presenca' => [
                $entidade,
                'LTPR9001',
                self::codigo_ou_exemplo_modalidade(enquetes::TABELA_TIPO, 'TIFM9001', 'lista_presenca'),
                self::codigo_ou_exemplo(projetos::TABELA, 'PPCS9001'),
                $eu,
                '',
                json_encode(self::eventos_exemplo_lista(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                json_encode([['usuario' => $eu, 'presenca' => 'P']], JSON_UNESCAPED_UNICODE),
            ],
            'vinculo' => [$entidade, $eu, '', ''],
            'tipo_uc' => [$entidade, 'Tipo de unidade curricular exemplo', $codigo, 'Descrição de exemplo'],
            'unidade' => [
                $entidade,
                'Unidade curricular exemplo',
                $codigo,
                'Descrição de exemplo',
                (string) ($DB->get_field_select(unidades::TABELA_TIPO, 'code', '1 = 1', [], IGNORE_MULTIPLE) ?: 'TUCR9001'),
            ],
            'ementa' => [
                $entidade,
                'Ementa exemplo',
                $codigo,
                'Descrição de exemplo',
                self::token_ou_exemplo(unidades::TABELA_UNIDADE, 'UCLR9001'),
            ],
            'tipo_conteudo' => [$entidade, 'Tipo de conteúdo de aprendizagem exemplo', $codigo, 'Descrição de exemplo'],
            'elemento' => [
                $entidade,
                'Conteúdo de aprendizagem exemplo',
                $codigo,
                'Descrição de exemplo',
                'Sim',
                'Não',
                self::token_ou_exemplo(unidades::TABELA_EMENTA, 'EMTA9001'),
                self::token_ou_exemplo(competencias::TABELA_COMPETENCIA, 'COMP9001'),
                self::token_ou_exemplo(unidades::TABELA_TIPO_CONTEUDO, 'TCAP9001'),
            ],
            'fluxo_tipo' => [$entidade, 'Tipo de fluxo exemplo', $codigo, 'Descrição de exemplo',
                implode('|', enquetes::MODALIDADES), 'analise:' . $eu . '|arquivamento:' . $eu],
            'informe_modelo' => [
                $entidade,
                'Modelo de check-list exemplo',
                $codigo,
                'Descrição de exemplo',
                '[{"ordem": 1, "texto": "Documentação anexada"}]',
            ],
            'informe_modelo_texto' => [
                $entidade,
                'Modelo de informe exemplo',
                $codigo,
                'Descrição de exemplo',
                self::codigo_ou_exemplo_modalidade(enquetes::TABELA_TIPO, 'TIFM9001', 'informe'),
                '[{"nome": "Relato", "tipo": "texto"}, {"nome": "Responsável", "tipo": "input"}]',
            ],
            'informe' => [
                $entidade,
                'IFME9001',
                self::codigo_ou_exemplo_modalidade(enquetes::TABELA_TIPO, 'TIFM9001', 'informe'),
                '',
                'Descrição de exemplo',
                '',
            ],
            'quadro' => [$entidade, 'Quadro exemplo', $codigo, 'Descrição de exemplo'],
            'certificacao' => [$entidade, 'Certificação exemplo', $codigo, 'CETF', 'Descrição de exemplo'],
            'especialidade' => [
                $entidade,
                'Especialidade exemplo',
                $codigo,
                'Descrição de exemplo',
                self::token_ou_exemplo(especialidades::TABELA_QUADRO, 'QADR9001'),
            ],
            'competencia_tipo' => [$entidade, 'Tipo de competência exemplo', $codigo, 'Descrição de exemplo'],
            'competencia' => [
                $entidade,
                'Competência exemplo',
                $codigo,
                'Descrição de exemplo',
                (string) ($DB->get_field_select(competencias::TABELA_TIPO, 'code',
                    '1 = 1', [], IGNORE_MULTIPLE) ?: 'TCMP9001'),
            ],
            'perfil' => [
                $entidade,
                'Perfil exemplo',
                $codigo,
                'Descrição de exemplo',
                self::token_ou_exemplo(competencias::TABELA_COMPETENCIA, 'COMP9001'),
            ],
            'funcao_cognitiva_tipo' => [$entidade, 'Tipo de função exemplo', $codigo, 'Descrição de exemplo'],
            'funcao_cognitiva' => [
                $entidade,
                'Função cognitiva exemplo',
                $codigo,
                'Descrição de exemplo',
                (string) ($DB->get_field_select(competencias::TABELA_FUNCAO_TIPO, 'code',
                    '1 = 1', [], IGNORE_MULTIPLE) ?: 'TFCG9001'),
            ],
            'perfil_ocupacional' => [
                $entidade,
                'Perfil ocupacional exemplo',
                $codigo,
                'Descrição de exemplo',
                self::token_ou_exemplo(estrutura::TABELA_OCUPACAO, 'OCUP9001'),
                self::token_ou_exemplo(competencias::TABELA_COMPETENCIA, 'COMP9001'),
                self::token_ou_exemplo(especialidades::TABELA_CERTIFICACAO, 'CETF9001'),
            ],
            'contexto' => [
                $entidade,
                'Contexto ocupacional exemplo',
                $codigo,
                'Descrição de exemplo',
                self::token_ou_exemplo(estrutura::TABELA_OCUPACAO, 'OCUP9001'),
                self::token_ou_exemplo(competencias::TABELA_COMPETENCIA, 'COMP9001'),
            ],
            'agenda_tipo' => [$entidade, 'Tipo de agenda exemplo', $codigo, 'Descrição de exemplo'],
            'agenda' => [
                $entidade,
                'Agenda exemplo',
                $codigo,
                'Descrição de exemplo',
                (string) ($DB->get_field_select(programacao::TABELA_TIPO, 'code',
                    '1 = 1', [], IGNORE_MULTIPLE) ?: 'TAGD9001'),
            ],
            'horario_modelo' => [
                $entidade,
                'Modelo de horário exemplo',
                $codigo,
                'Descrição de exemplo',
                json_encode([
                    ['name' => 'Aula', 'starttime' => '08:00', 'endtime' => '10:00'],
                ], JSON_UNESCAPED_UNICODE),
            ],
            'programacao' => [
                $entidade,
                (string) ($DB->get_field_select(programacao::TABELA_AGENDA, 'code',
                    '1 = 1', [], IGNORE_MULTIPLE) ?: 'AGDA9001'),
                (string) ($DB->get_field_select(programacao::TABELA_MODELO, 'code',
                    '1 = 1', [], IGNORE_MULTIPLE) ?: 'MHRO9001'),
                json_encode([[
                    'data' => date('Y-m-d'),
                    'eventos' => [['name' => 'Aula', 'starttime' => '08:00', 'endtime' => '10:00',
                        'unidadeids' => []]],
                ]], JSON_UNESCAPED_UNICODE),
            ],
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
                'groupids' => ['grupos', 'local_gestaoacademica_grupo', 'name'],
            ],
            default => [
                'userids' => ['usuarios', 'user', 'username'],
                'turmaids' => ['turmas', 'local_gestaoacademica_turma', 'name'],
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
     * @param bool $deduplicar remove ids repetidos (falso só na publicação, onde a posição é a linha)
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
        // Publicação: as listas são pareadas por linha, então a repetição é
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
        $registro = $DB->get_record($tabela, ['id' => $id], 'id, name', IGNORE_MISSING);
        if (!$registro) {
            return '';
        }
        $repetido = $DB->count_records($tabela, ['name' => $registro->name]) > 1;
        return $repetido ? $registro->name . '#' . $registro->id : $registro->name;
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
        // O informe não tem nome (a descrição identifica) e a programação não tem
        // nome nem código: ambos são isentos dessas exigências. O vínculo do
        // currículo, o do curso e o pré-requisito também não têm nome próprio: são
        // a ligação entre dois registros. A lista de presença também não tem nome:
        // o código é o rótulo do registro (§11) — sem esta isenção a coluna `nome`,
        // que nem existe no cabeçalho dela, recusava todo arquivo da etapa.
        if (!in_array($entidade, ['vinculo', 'informe', 'programacao', 'publicacao',
                'curriculo_vinculo', 'curso_vinculo', 'curriculo_prerequisito', 'lista_presenca',
                'diario'], true)
                && $linha['nome'] === '') {
            return ['dados' => [], 'erros' => ['Informe o nome.']];
        }
        // Enquete tem código automático: a coluna é informativa e não é exigida na importação.
        // A metodologia didática também não exige: vazia, o serviço gera o próximo MTDD
        // (preenchida, o código digitado é o que fica — o campo é editável na tela).
        if ($entidade !== 'metodologia' && !in_array($entidade, self::CODIGO_AUTOMATICO, true)
                && $entidade !== 'programacao' && $linha['codigo'] === '') {
            return ['dados' => [], 'erros' => ['Informe o código.']];
        }

        return match ($entidade) {
            'grupo', 'turma', 'subturma' => self::preparar_cadastro($linha, $entidade),
            'modelo' => self::preparar_modelo($linha),
            'enquete' => self::preparar_enquete($linha),
            'ocupacao', 'setor' => ['dados' => [
                'name' => $linha['nome'],
                'code' => $linha['codigo'],
                'description' => $linha['descricao'],
            ], 'erros' => []],
            // A ação tem sigla própria no cadastro (o cabeçalho dela traz a coluna),
            // como o motivo de ausência e a certificação. Sem esta rota a linha caía
            // no `default` (vínculo) e a prévia cobrava um usuário que a etapa não tem.
            'acao' => ['dados' => [
                'name' => $linha['nome'],
                'code' => $linha['codigo'],
                'sigla' => (string) ($linha['sigla'] ?? ''),
                'description' => $linha['descricao'],
            ], 'erros' => []],
            'tipo_uc' => self::preparar_tipo_uc($linha),
            'unidade' => self::preparar_unidade($linha),
            'ementa' => self::preparar_ementa($linha),
            'tipo_conteudo' => self::preparar_simples($linha),
            'elemento' => self::preparar_elemento($linha),
            'fluxo_tipo' => self::preparar_tipo($linha),
            'informe_modelo' => self::preparar_simples_itens($linha),
            'informe_modelo_texto' => self::preparar_modelo_informe_texto($linha),
            'informe' => self::preparar_informe($linha),
            'quadro' => self::preparar_simples($linha),
            'certificacao' => self::preparar_certificacao($linha),
            'especialidade' => self::preparar_especialidade($linha),
            'competencia_tipo' => self::preparar_simples($linha),
            'competencia' => self::preparar_competencia($linha),
            'perfil' => self::preparar_perfil($linha),
            'funcao_cognitiva_tipo' => self::preparar_simples($linha),
            'funcao_cognitiva' => self::preparar_funcao_cognitiva($linha),
            'perfil_ocupacional' => self::preparar_perfil_ocupacional($linha),
            'contexto' => self::preparar_contexto($linha),
            'agenda_tipo' => self::preparar_simples($linha),
            'agenda' => self::preparar_agenda($linha),
            'horario_modelo' => self::preparar_horario_modelo($linha),
            'publicacao_modelo' => self::preparar_publicacao_modelo($linha),
            'publicacao' => self::preparar_publicacao($linha),
            'curriculo_modulo_tipo', 'curriculo_periodo_tipo', 'curriculo_avaliacao_tipo',
                'curso_tipo', 'projeto' => self::preparar_simples($linha),
            'curriculo' => self::preparar_curriculo($linha),
            'curriculo_vinculo' => self::preparar_curriculo_vinculo($linha),
            'curriculo_prerequisito' => self::preparar_curriculo_prerequisito($linha),
            'curriculo_avaliacao' => self::preparar_curriculo_avaliacao($linha),
            'curso' => self::preparar_curso($linha),
            'curso_vinculo' => self::preparar_curso_vinculo($linha),
            'lista_presenca_motivo' => self::preparar_motivo_lista_presenca($linha),
            'lista_presenca' => self::preparar_lista_presenca($linha),
            'legenda' => self::preparar_legenda($linha),
            'diario' => self::preparar_diario($linha),
            'metodologia' => self::preparar_metodologia($linha),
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
        return ['dados' => [
            'name' => $linha['nome'],
            'code' => $linha['codigo'],
            'description' => $linha['descricao'],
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
            'name' => $linha['nome'],
            'code' => $linha['codigo'],
            'description' => $linha['descricao'],
            'modalidades' => $modalidades['modalidades'],
            'tarefas' => $fila['tarefas'],
        ], 'erros' => array_merge($fila['erros'], $modalidades['erros'])];
    }

    /**
     * Modalidades do tipo de fluxo, separadas por `|` e escritas por nome ou código.
     *
     * A importação sempre cria o tipo: sem ao menos uma modalidade ele não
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
            'publicação' => 'publicacao',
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
            $erros[] = 'Informe ao menos uma modalidade do tipo de fluxo.';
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
     * Modelo: perguntas em JSON, como na exportação.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_modelo(array $linha): array {
        // O modelo carrega o tipo de fluxo: é ele que define a fila da enquete.
        $tipoid = self::id_por_token_modalidade(enquetes::TABELA_TIPO,
            (string) $linha['tipocodigo'], informes::MODALIDADE);
        if (!$tipoid) {
            return ['dados' => [], 'erros' => [
                'Tipo de fluxo não encontrado: ' . ($linha['tipocodigo'] ?: '(vazio)'),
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
            'name' => $linha['nome'],
            'code' => $linha['codigo'],
            'description' => $linha['descricao'],
            'tipoid' => $tipoid,
            'perguntas' => $perguntas,
        ], 'erros' => []];
    }

    /**
     * Modelo de informe (MINF): tipo de fluxo por código e campos em JSON.
     *
     * Cada campo do informe tem `nome` e `tipo` (`texto` para a textarea e `input`
     * para a linha única), como no formulário. O tipo ausente vira `texto`, o
     * mesmo padrão dos modelos cadastrados antes de o tipo existir.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_modelo_informe_texto(array $linha): array {
        $erros = [];
        $tipoid = self::id_por_token_modalidade(enquetes::TABELA_TIPO,
            (string) $linha['tipocodigo'], informes::MODALIDADE);
        if (!$tipoid) {
            $erros[] = 'Tipo de fluxo não encontrado: ' . ($linha['tipocodigo'] ?: '(vazio)');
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
            'name' => $linha['nome'],
            'code' => $linha['codigo'],
            'description' => $linha['descricao'],
            'tipoid' => $tipoid,
            'areas' => $areas,
        ], 'erros' => $erros];
    }

    /**
     * Enquete: tipo e modelo por código, subturmas por nome/id, usuários extras
     * acrescentados, datas e anonimato.
     *
     * O código da enquete é gerado pelo sistema; a coluna existe só como referência.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_enquete(array $linha): array {
        $erros = [];
        // O tipo da enquete vem do modelo (a etapa Tipo de enquete saiu da UI).
        $modeloid = self::id_por_codigo(enquetes::TABELA_MODELO, $linha['modelocodigo']);
        if (!$modeloid) {
            $erros[] = 'Modelo de enquete não encontrado: ' . ($linha['modelocodigo'] ?: '(vazio)');
        }
        $subturmas = self::resolver_ids((string) ($linha['subturmas'] ?? ''),
            'local_gestaoacademica_subturma', 'name');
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
            'name' => $linha['nome'],
            'modeloid' => (int) $modeloid,
            'subturmaids' => $subturmas['ids'],
            'adicionados' => $usuarios['ids'],
            'removidos' => [],
            'datainicio' => $linha['datainicio'],
            'datafim' => $linha['datafim'],
            'anonima' => in_array(strtolower($linha['anonima']), ['sim', '1', 'true', 's'], true) ? 1 : 0,
        ], 'erros' => $erros];
    }

    /**
     * Tipo de unidade curricular: nome e descrição. O código é automático.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_tipo_uc(array $linha): array {
        return ['dados' => [
            'name' => $linha['nome'],
            'description' => $linha['descricao'],
        ], 'erros' => []];
    }

    /**
     * Unidade curricular: tipo pelo código (TUCR0001) cadastrado antes.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_unidade(array $linha): array {
        $erros = [];
        $tipoid = self::id_por_codigo(unidades::TABELA_TIPO, (string) $linha['tipocodigo']);
        if (!$tipoid) {
            $erros[] = 'Tipo de unidade curricular não encontrado: ' . ($linha['tipocodigo'] ?: '(vazio)');
        }
        return ['dados' => [
            'name' => $linha['nome'],
            'description' => $linha['descricao'],
            'tipoid' => (int) $tipoid,
        ], 'erros' => $erros];
    }

    /**
     * Ementa: unidades curriculares por nome/id, como as listas do gestor.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_ementa(array $linha): array {
        $erros = [];
        $unidades = self::resolver_ids((string) $linha['unidades'], unidades::TABELA_UNIDADE, 'name');
        foreach ($unidades['nao_encontrados'] as $token) {
            $erros[] = 'Unidade curricular não encontrada: ' . $token;
        }
        if (!$unidades['ids']) {
            $erros[] = 'Informe ao menos uma unidade curricular.';
        }
        return ['dados' => [
            'name' => $linha['nome'],
            'description' => $linha['descricao'],
            'unidadecurricularids' => $unidades['ids'],
        ], 'erros' => $erros];
    }

    /**
     * Conteúdo de aprendizagem: ementas e competências por nome/id.
     *
     * @param array $linha
     * @return array
     */
    /**
     * Booleano do CSV: Sim/Não (também aceita 1/0, true/false e s/n).
     *
     * O campo vazio é falso: a validação de Te/Pr exige ao menos um marcado.
     *
     * @param string $valor
     * @return int 1 ou 0
     */
    private static function sim_nao(string $valor): int {
        return in_array(trim(\core_text::strtolower($valor)), ['sim', '1', 'true', 's'], true) ? 1 : 0;
    }

    private static function preparar_elemento(array $linha): array {
        $erros = [];
        $ementas = self::resolver_ids((string) $linha['ementas'], unidades::TABELA_EMENTA, 'name');
        foreach ($ementas['nao_encontrados'] as $token) {
            $erros[] = 'Ementa não encontrada: ' . $token;
        }
        if (!$ementas['ids']) {
            $erros[] = 'Informe ao menos uma ementa.';
        }
        $competencias = self::resolver_ids((string) $linha['competencias'], competencias::TABELA_COMPETENCIA, 'name');
        foreach ($competencias['nao_encontrados'] as $token) {
            $erros[] = 'Competência não encontrada: ' . $token;
        }
        // As competências são opcionais no conteúdo de aprendizagem (§16).
        $tiposconteudo = self::resolver_ids((string) $linha['tiposconteudo'], unidades::TABELA_TIPO_CONTEUDO, 'name');
        foreach ($tiposconteudo['nao_encontrados'] as $token) {
            $erros[] = 'Tipo de conteúdo de aprendizagem não encontrado: ' . $token;
        }
        if (!$tiposconteudo['ids']) {
            $erros[] = 'Informe ao menos um tipo de conteúdo de aprendizagem.';
        }
        // Te e Pr são obrigatórios em conjunto: ao menos um marcado (§6).
        $teoria = self::sim_nao((string) ($linha['teoria'] ?? ''));
        $pratica = self::sim_nao((string) ($linha['pratica'] ?? ''));
        if (!$teoria && !$pratica) {
            $erros[] = 'Marque Te (teoria) e/ou Pr (prática) do conteúdo de aprendizagem.';
        }
        return ['dados' => [
            'name' => $linha['nome'],
            'description' => $linha['descricao'],
            'ementaids' => $ementas['ids'],
            'competenciaids' => $competencias['ids'],
            'tipoconteudoids' => $tiposconteudo['ids'],
            'teoria' => $teoria,
            'pratica' => $pratica,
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
            'informe_modelo' => informes::proximo_codigo('modelo'),
            'informe_modelo_texto' => informes::proximo_codigo('modelotexto'),
            'quadro' => especialidades::proximo_codigo('quadro'),
            'especialidade' => especialidades::proximo_codigo('especialidade'),
            'certificacao' => especialidades::proximo_codigo('certificacao'),
            'competencia_tipo' => competencias::proximo_codigo(competencias::TIPO),
            'competencia' => competencias::proximo_codigo(competencias::COMPETENCIA),
            'perfil' => competencias::proximo_codigo(competencias::PERFIL),
            'funcao_cognitiva_tipo' => competencias::proximo_codigo(competencias::FUNCAO_TIPO),
            'funcao_cognitiva' => competencias::proximo_codigo(competencias::FUNCAO_COGNITIVA),
            'perfil_ocupacional' => estrutura::proximo_codigo(estrutura::PERFIL_OCUPACIONAL),
            'contexto' => estrutura::proximo_codigo(estrutura::CONTEXTO),
            'tipo_conteudo' => unidades::proximo_codigo(unidades::TIPO_CONTEUDO),
            'agenda_tipo' => programacao::proximo_codigo(programacao::TIPO),
            'agenda' => programacao::proximo_codigo(programacao::AGENDA),
            'horario_modelo' => programacao::proximo_codigo(programacao::MODELO),
            'publicacao_modelo' => publicacoes::proximo_codigo(),
            'legenda' => legendas::proximo_codigo('legenda'),
            'diario' => diarios::proximo_codigo(),
            default => '',
        };
    }

    /**
     * Cadastros de nome, código e descrição (quadro, tipo de agenda e agenda).
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_simples(array $linha): array {
        return ['dados' => [
            'name' => $linha['nome'],
            'code' => $linha['codigo'],
            'description' => $linha['descricao'],
        ], 'erros' => []];
    }

    /**
     * Certificação: nome, código, sigla e descrição, como no formulário.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_certificacao(array $linha): array {
        return ['dados' => [
            'name' => $linha['nome'],
            'code' => $linha['codigo'],
            'sigla' => (string) ($linha['sigla'] ?? ''),
            'description' => $linha['descricao'],
        ], 'erros' => []];
    }

    /**
     * Agenda: tipo de agenda por código.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_agenda(array $linha): array {
        $tipoid = self::id_por_codigo(programacao::TABELA_TIPO, $linha['tipocodigo']);
        $erros = $tipoid > 0 ? [] : ['Tipo de agenda não encontrado: ' . ($linha['tipocodigo'] ?: '(vazio)')];
        return ['dados' => [
            'name' => $linha['nome'],
            'code' => $linha['codigo'],
            'description' => $linha['descricao'],
            'tipoid' => $tipoid,
        ], 'erros' => $erros];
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
            $erros[] = 'Tipo de fluxo não encontrado: ' . ($linha['tipocodigo'] ?: '(vazio)');
        }
        // O modelo de check-list é opcional: sem código, o informe entra sem itens.
        $informemodeloid = 0;
        if (trim((string) $linha['modelocodigo']) !== '') {
            $informemodeloid = self::id_por_codigo(informes::TABELA_MODELO, $linha['modelocodigo']);
            if ($informemodeloid <= 0) {
                $erros[] = 'Modelo de check-list não encontrado: ' . $linha['modelocodigo'];
            }
        }
        // A coluna `checklist` é o snapshot exportado: o `cumprido` de cada item é
        // preservado na reimportação. Sem ela, os itens vêm do modelo escolhido.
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
            'code' => $linha['codigo'],
            'tipoid' => $tipoid,
            'informemodeloid' => $informemodeloid,
            'checklist' => $checklist,
            'description' => $linha['descricao'],
        ], 'erros' => $erros];
    }

    /**
     * Modelo de check-list: nome, código automático e a lista de itens.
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
            'name' => $linha['nome'],
            'code' => $linha['codigo'],
            'description' => $linha['descricao'],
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
     * Modelo de publicação: tipo por código, template e slots em JSON.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_publicacao_modelo(array $linha): array {
        $erros = [];
        $tipoid = self::id_por_codigo(enquetes::TABELA_TIPO, $linha['tipocodigo']);
        if ($tipoid <= 0) {
            $erros[] = 'Tipo de fluxo não encontrado: ' . ($linha['tipocodigo'] ?: '(vazio)');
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
            'name' => $linha['nome'],
            'code' => $linha['codigo'],
            'description' => $linha['descricao'],
            'tipoid' => $tipoid,
            'template' => $linha['template'],
            'slots' => $slots,
        ], 'erros' => $erros];
    }

    /**
     * Publicação: modelo por código e valores por token do template.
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
        $modeloid = self::id_por_codigo(publicacoes::TABELA_MODELO, $linha['modelocodigo']);
        if ($modeloid <= 0) {
            return ['dados' => [], 'erros' => [
                'Modelo de publicação não encontrado: ' . ($linha['modelocodigo'] ?: '(vazio)'),
            ]];
        }
        $modelo = publicacoes::detalhar_modelo($modeloid);
        $valores = json_decode((string) $linha['valores'], true);
        if (!is_array($valores)) {
            return ['dados' => [], 'erros' => [
                'Valores inválidos: informe um JSON de objeto com um valor por token do modelo.',
            ]];
        }

        $preparados = [];
        foreach ($modelo['slots'] as $slot) {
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
                // Sem deduplicar: a posição de cada ocupação é a linha da publicação.
                $ocupacoes = self::resolver_ids($lista, estrutura::TABELA_OCUPACAO, 'name', false);
                foreach ($ocupacoes['nao_encontrados'] as $item) {
                    $erros[] = 'Ocupação não encontrada: ' . $item;
                }
                $preparados[$token] = $ocupacoes['ids'];
            } else if ($slot['tipo'] === publicacoes::UNIDADES) {
                $lista = is_array($bruto) ? implode('|', array_map('strval', $bruto)) : (string) $bruto;
                // Sem deduplicar: a posição de cada unidade é a linha da publicação.
                $unidades = self::resolver_ids($lista, unidades::TABELA_UNIDADE, 'name', false);
                foreach ($unidades['nao_encontrados'] as $item) {
                    $erros[] = 'Unidade curricular não encontrada: ' . $item;
                }
                $preparados[$token] = $unidades['ids'];
            } else {
                $preparados[$token] = (string) $bruto;
            }
        }

        return ['dados' => ['modeloid' => $modeloid, 'valores' => $preparados], 'erros' => $erros];
    }

    /**
     * Especialidade: quadros por nome, id ou token Nome#id.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_especialidade(array $linha): array {
        $quadros = self::resolver_ids($linha['quadros'], especialidades::TABELA_QUADRO, 'name');
        $erros = [];
        foreach ($quadros['nao_encontrados'] as $token) {
            $erros[] = 'Quadro não encontrado: ' . $token;
        }
        return ['dados' => [
            'name' => $linha['nome'],
            'code' => $linha['codigo'],
            'description' => $linha['descricao'],
            'quadroids' => $quadros['ids'],
        ], 'erros' => $erros];
    }

    /**
     * Competência: tipo por código.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_competencia(array $linha): array {
        $tipoid = self::id_por_codigo(competencias::TABELA_TIPO, $linha['tipocodigo']);
        $erros = $tipoid > 0 ? [] : ['Tipo de competência não encontrado: ' . ($linha['tipocodigo'] ?: '(vazio)')];
        return ['dados' => [
            'name' => $linha['nome'],
            'code' => $linha['codigo'],
            'description' => $linha['descricao'],
            'tipoid' => $tipoid,
        ], 'erros' => $erros];
    }

    /**
     * Perfil: competências por nome, id ou token Nome#id.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_perfil(array $linha): array {
        $competencias = self::resolver_ids($linha['competencias'], competencias::TABELA_COMPETENCIA, 'name');
        $erros = [];
        foreach ($competencias['nao_encontrados'] as $token) {
            $erros[] = 'Competência não encontrada: ' . $token;
        }
        return ['dados' => [
            'name' => $linha['nome'],
            'code' => $linha['codigo'],
            'description' => $linha['descricao'],
            'competenciaids' => $competencias['ids'],
        ], 'erros' => $erros];
    }

    /**
     * Função cognitiva: tipo de função por código.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_funcao_cognitiva(array $linha): array {
        $tipoid = self::id_por_codigo(competencias::TABELA_FUNCAO_TIPO, $linha['tipocodigo']);
        $erros = $tipoid > 0 ? [] : ['Tipo de função não encontrado: ' . ($linha['tipocodigo'] ?: '(vazio)')];
        return ['dados' => [
            'name' => $linha['nome'],
            'code' => $linha['codigo'],
            'description' => $linha['descricao'],
            'tipoid' => $tipoid,
        ], 'erros' => $erros];
    }

    /**
     * Perfil ocupacional: a ocupação (uma só), as competências e as certificações,
     * por nome, id ou token Nome#id.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_perfil_ocupacional(array $linha): array {
        $erros = [];
        $ocupacaoid = self::id_por_token(estrutura::TABELA_OCUPACAO, (string) $linha['ocupacao']);
        if (!$ocupacaoid) {
            $erros[] = 'Ocupação não encontrada: ' . ($linha['ocupacao'] ?: '(vazio)');
        }
        $competencias = self::resolver_ids($linha['competencias'], competencias::TABELA_COMPETENCIA, 'name');
        foreach ($competencias['nao_encontrados'] as $token) {
            $erros[] = 'Competência não encontrada: ' . $token;
        }
        // "Informe ao menos uma" só quando a coluna veio vazia: com um token
        // desconhecido a mensagem de "não encontrada" já diz o que corrigir.
        if (!$competencias['ids'] && trim((string) $linha['competencias']) === '') {
            $erros[] = 'Informe ao menos uma competência.';
        }
        $certificacoes = self::resolver_ids($linha['certificacoes'], especialidades::TABELA_CERTIFICACAO, 'name');
        foreach ($certificacoes['nao_encontrados'] as $token) {
            $erros[] = 'Certificação não encontrada: ' . $token;
        }
        if (!$certificacoes['ids'] && trim((string) $linha['certificacoes']) === '') {
            $erros[] = 'Informe ao menos uma certificação.';
        }
        if ($erros) {
            return ['dados' => [], 'erros' => $erros];
        }
        return ['dados' => [
            'name' => $linha['nome'],
            'code' => $linha['codigo'],
            'description' => $linha['descricao'],
            'ocupacaoid' => $ocupacaoid,
            'competenciaids' => $competencias['ids'],
            'certificacaoids' => $certificacoes['ids'],
        ], 'erros' => []];
    }

    /**
     * Contexto ocupacional: ocupações e competências por nome, id ou token Nome#id.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_contexto(array $linha): array {
        $ocupacoes = self::resolver_ids($linha['ocupacoes'], estrutura::TABELA_OCUPACAO, 'name');
        $competencias = self::resolver_ids($linha['competencias'], competencias::TABELA_COMPETENCIA, 'name');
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
            'name' => $linha['nome'],
            'code' => $linha['codigo'],
            'description' => $linha['descricao'],
            'ocupacaoids' => $ocupacoes['ids'],
            'competenciaids' => $competencias['ids'],
        ], 'erros' => $erros];
    }

    /**
     * Modelo de horário: eventos em JSON com nome, início e término.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_horario_modelo(array $linha): array {
        $eventos = json_decode((string) $linha['eventos'], true);
        if (!is_array($eventos)) {
            return ['dados' => [], 'erros' => ['Eventos inválidos: informe um JSON de lista.']];
        }
        return ['dados' => [
            'name' => $linha['nome'],
            'code' => $linha['codigo'],
            'description' => $linha['descricao'],
            'eventos' => $eventos,
        ], 'erros' => []];
    }

    /**
     * Programação: agenda e modelo por código, dias e eventos em JSON.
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
        $modeloid = self::id_por_codigo(programacao::TABELA_MODELO, $linha['modelocodigo']);
        if ($modeloid <= 0) {
            $erros[] = 'Modelo de horário não encontrado: ' . ($linha['modelocodigo'] ?: '(vazio)');
        }
        $dias = json_decode((string) $linha['dias'], true);
        if (!is_array($dias)) {
            $erros[] = 'Dias inválidos: informe um JSON de lista com data e eventos.';
        }
        return ['dados' => [
            'agendaid' => $agendaid,
            'modeloid' => $modeloid,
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
        $ocupacoes = self::resolver_ids($linha['ocupacoes'], estrutura::TABELA_OCUPACAO, 'name');
        foreach ($ocupacoes['nao_encontrados'] as $token) {
            $erros[] = 'Ocupação não encontrada: ' . $token;
        }
        $setores = self::resolver_ids($linha['setores'], estrutura::TABELA_SETOR, 'name');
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
            'name' => $linha['nome'],
            'code' => $linha['codigo'],
            'description' => $linha['descricao'],
            'datainicio' => (string) $linha['datainicio'],
        ], 'erros' => $erros];
    }

    /**
     * Vínculo do currículo: uma linha por unidade curricular vinculada.
     *
     * O currículo, a unidade, o tipo de módulo e o tipo de período entram por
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
            $erros[] = 'Unidade curricular não encontrada: ' . ($linha['unidadecodigo'] ?: '(vazio)');
        }
        $cargahoraria = trim((string) $linha['cargahoraria']);
        if ($cargahoraria === '' || !ctype_digit($cargahoraria)) {
            $erros[] = 'Informe a carga horária, somente com números.';
        }
        $modulotipoid = self::id_por_token(curriculos::TABELA_MODULO, (string) $linha['modulocodigo']);
        if (!$modulotipoid) {
            $erros[] = 'Tipo de módulo não encontrado: ' . ($linha['modulocodigo'] ?: '(vazio)');
        }
        $periodotipoid = self::id_por_token(curriculos::TABELA_PERIODO, (string) $linha['periodocodigo']);
        if (!$periodotipoid) {
            $erros[] = 'Tipo de período não encontrado: ' . ($linha['periodocodigo'] ?: '(vazio)');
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
     * A linha identifica o vínculo pelo currículo e pela unidade curricular e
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
            $erros[] = 'Unidade curricular não encontrada: ' . ($linha['unidadecodigo'] ?: '(vazio)');
        }
        $prerequisitos = self::resolver_ids((string) $linha['prerequisitos'], unidades::TABELA_UNIDADE, 'name');
        foreach ($prerequisitos['nao_encontrados'] as $token) {
            $erros[] = 'Unidade curricular não encontrada: ' . $token;
        }
        if (!$prerequisitos['ids']) {
            $erros[] = 'Informe ao menos uma unidade curricular pré-requisito.';
        }
        if ($erros) {
            return ['dados' => [], 'erros' => $erros];
        }
        $vinculo = $DB->get_record(curriculos::TABELA_VINCULO,
            ['curriculoid' => $curriculoid, 'unidadecurricularid' => $unidadeid], 'id', IGNORE_MISSING);
        if (!$vinculo) {
            return ['dados' => [], 'erros' => [
                'A unidade curricular não está vinculada a este currículo.',
            ]];
        }
        return ['dados' => [
            'vinculoid' => (int) $vinculo->id,
            'prerequisitoids' => $prerequisitos['ids'],
        ], 'erros' => []];
    }

    /**
     * Avaliação do currículo: unidades, tipos de avaliação e quizzes opcionais.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_curriculo_avaliacao(array $linha): array {
        global $DB;
        $erros = [];
        $unidades = self::resolver_ids((string) $linha['unidades'], unidades::TABELA_UNIDADE, 'name');
        foreach ($unidades['nao_encontrados'] as $token) {
            $erros[] = 'Unidade curricular não encontrada: ' . $token;
        }
        if (!$unidades['ids']) {
            $erros[] = 'Informe ao menos uma unidade curricular.';
        }
        $tipos = self::resolver_ids((string) $linha['tiposavaliacao'], curriculos::TABELA_AVALIACAO_TIPO, 'name');
        foreach ($tipos['nao_encontrados'] as $token) {
            $erros[] = 'Tipo de avaliação não encontrado: ' . $token;
        }
        if (!$tipos['ids']) {
            $erros[] = 'Informe ao menos um tipo de avaliação.';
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
            'name' => $linha['nome'],
            'code' => $linha['codigo'],
            'description' => $linha['descricao'],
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
        $tipoid = 0;
        if (trim((string) $linha['tipocodigo']) !== '') {
            $tipoid = self::id_por_token(cursos::TABELA_TIPO, (string) $linha['tipocodigo']);
            if (!$tipoid) {
                $erros[] = 'Tipo de curso não encontrado: ' . $linha['tipocodigo'];
            }
        }
        return ['dados' => [
            'name' => $linha['nome'],
            'code' => $linha['codigo'],
            'description' => $linha['descricao'],
            'tipoid' => $tipoid,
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
            'perfilid' => [competencias::TABELA_PERFIL, 'Perfil de egresso', (string) $linha['perfilcodigo']],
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
        $turmas = self::resolver_ids((string) $linha['turmas'], 'local_gestaoacademica_turma', 'name');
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
     * Motivo de ausência: leva a sigla, como o certificado.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_motivo_lista_presenca(array $linha): array {
        $sigla = trim((string) $linha['sigla']);
        return ['dados' => [
            'name' => $linha['nome'],
            'code' => $linha['codigo'],
            'sigla' => $sigla,
            'description' => $linha['descricao'],
        ], 'erros' => $sigla === '' ? ['Informe a sigla do motivo.'] : []];
    }

    /**
     * Lista de presença: eventos da programação e presença de cada estudante.
     *
     * `eventos` é um JSON de lista com `data`, `name`, `starttime` e `endtime`
     * (o evento é localizado na programação por esses quatro campos) e
     * `presencas` um JSON com `usuario` e `presenca` (P ou A) por estudante. As
     * regras do fluxo — docência em vigor, prazo do tempo limite e todos os
     * estudantes do projeto marcados — continuam sendo as do serviço.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_lista_presenca(array $linha): array {
        $erros = [];
        $tipoid = self::id_por_token_modalidade(enquetes::TABELA_TIPO,
            (string) $linha['tipocodigo'], informes::MODALIDADE);
        if (!$tipoid) {
            $erros[] = 'Tipo de fluxo não encontrado: ' . ($linha['tipocodigo'] ?: '(vazio)');
        }
        $projetoid = self::id_por_token(projetos::TABELA, (string) $linha['projetocodigo']);
        if (!$projetoid) {
            $erros[] = 'Projeto pedagógico não encontrado: ' . ($linha['projetocodigo'] ?: '(vazio)');
        }
        $responsavelid = self::usuario_por_token((string) $linha['responsavel']);
        if (!$responsavelid) {
            $erros[] = 'Estudante responsável não encontrado: ' . ($linha['responsavel'] ?: '(vazio)');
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
            $alunos[] = ['userid' => $userid, 'presenca' => $marcacao];
        }

        if ($erros) {
            return ['dados' => [], 'erros' => $erros];
        }
        return ['dados' => [
            // O código enviado é só referência: a gravação gera o próximo LTPR.
            'code' => $linha['codigo'],
            'tipoid' => $tipoid,
            'projetoid' => $projetoid,
            'responsavelid' => $responsavelid,
            'observacoes' => (string) ($linha['observacoes'] ?? ''),
            'eventos' => $eventoids,
            'alunos' => $alunos,
        ], 'erros' => []];
    }

    /**
     * Legenda do tipo de legenda (etapa Fato observado do diário).
     *
     * A legenda é o cadastro que vira fato observado; o tipo vem em `tipocodigo`
     * e a sigla é opcional, de até 8 caracteres, como no formulário (§6).
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_legenda(array $linha): array {
        $erros = [];
        $tipoid = self::id_por_token(legendas::TABELA_TIPO, (string) $linha['tipocodigo']);
        if (!$tipoid) {
            $erros[] = 'Tipo de legenda não encontrado: ' . ($linha['tipocodigo'] ?: '(vazio)');
        }
        $sigla = trim((string) ($linha['sigla'] ?? ''));
        if ($sigla !== '' && \core_text::strlen($sigla) > 8) {
            $erros[] = 'A sigla deve ter no máximo 8 caracteres.';
        }
        if ($erros) {
            return ['dados' => [], 'erros' => $erros];
        }
        return ['dados' => [
            'entidade' => 'legenda',
            'name' => $linha['nome'],
            'code' => $linha['codigo'],
            'sigla' => $sigla,
            'description' => $linha['descricao'],
            'tipoid' => $tipoid,
        ], 'erros' => []];
    }

    /**
     * Diário de instrução: tipo de fluxo, tipo de legenda, curso e estudantes.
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
            $erros[] = 'Tipo de fluxo não encontrado: ' . ($linha['tipocodigo'] ?: '(vazio)');
        }
        $tipolegendaid = self::id_por_token(legendas::TABELA_TIPO,
            (string) $linha['tipolegendacodigo']);
        if (!$tipolegendaid) {
            $erros[] = 'Tipo de legenda não encontrado: '
                . ($linha['tipolegendacodigo'] ?: '(vazio)');
        }
        $cursos = self::resolver_ids((string) $linha['curso'], 'course', 'fullname', false);
        foreach ($cursos['nao_encontrados'] as $token) {
            $erros[] = 'Curso não encontrado: ' . $token;
        }
        $cursoid = (int) ($cursos['ids'][0] ?? 0);
        if (!$cursoid && !$cursos['nao_encontrados']) {
            $erros[] = 'Informe o curso do Moodle.';
        }

        // Os fatos observados são as legendas do tipo escolhido: o código da legenda
        // vale como código do fato e só as legendas do tipo entram.
        $porcodigo = [];
        $legendaids = [];
        if ($tipolegendaid) {
            foreach (legendas::listar('legenda') as $legenda) {
                if ((int) $legenda['tipoid'] !== $tipolegendaid) {
                    continue;
                }
                $porcodigo[(string) $legenda['code']] = (int) $legenda['id'];
                $legendaids[] = (int) $legenda['id'];
            }
            if (!$legendaids) {
                $erros[] = 'O tipo de legenda escolhido não tem legendas cadastradas.';
            }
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
                    $erros[] = 'Fato observado não encontrado no tipo de legenda: ' . $codigo;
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

        if ($erros) {
            return ['dados' => [], 'erros' => $erros];
        }
        return ['dados' => [
            // O código enviado é só referência: a gravação gera o próximo DINT.
            'code' => $linha['codigo'],
            'tipoid' => $tipoid,
            'tipolegendaid' => $tipolegendaid,
            'legendaids' => $legendaids,
            'cursoid' => $cursoid,
            'description' => (string) ($linha['descricao'] ?? ''),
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
            'name' => $linha['nome'],
            'code' => (string) ($linha['codigo'] ?? ''),
            'sigla' => (string) ($linha['sigla'] ?? ''),
            'description' => (string) ($linha['descricao'] ?? ''),
            'passos' => (string) ($linha['passos'] ?? ''),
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
            return $DB->record_exists($tabela, ['id' => (int) $partes[2], 'name' => $partes[1]])
                ? (int) $partes[2] : 0;
        }
        $porcodigo = (int) $DB->get_field($tabela, 'id', ['code' => $token]);
        if ($porcodigo) {
            return $porcodigo;
        }
        $registros = $DB->get_records($tabela, ['name' => $token], '', 'id');
        return count($registros) === 1 ? (int) reset($registros)->id : 0;
    }

    /**
     * Id de um registro por id, código ou nome, restrito a uma modalidade.
     *
     * O tipo de lista de presença divide a tabela dos tipos com enquetes,
     * informes e publicações: sem o filtro, um código de outro fluxo seria aceito.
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
        // O tipo de fluxo atende várias modalidades: o token vale quando a lista dele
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
    private static function codigo_registro(string $tabela, int $id): string {
        global $DB;
        return $id > 0 ? (string) $DB->get_field($tabela, 'code', ['id' => $id]) : '';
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
        $codigo = (string) $DB->get_field_select($tabela, 'code', '1 = 1', [], IGNORE_MULTIPLE);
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
            return $tipos ? (string) reset($tipos)->code : $exemplo;
        }
        $codigo = (string) $DB->get_field_select($tabela, 'code', '1 = 1', [], IGNORE_MULTIPLE);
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
     * Unidade curricular diferente da primeira, para o exemplo do pré-requisito.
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
            : 'UCLR9002';
    }

    /**
     * Eventos de exemplo da lista de presença: um evento real da programação,
     * quando existe (o modelo precisa de um evento que a importação resolva).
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
     * Id de tipo ou modelo pelo código único.
     *
     * @param string $tabela
     * @param string $codigo
     * @return int 0 quando não existe
     */
    private static function id_por_codigo(string $tabela, string $codigo): int {
        global $DB;
        $codigo = trim($codigo);
        return $codigo === '' ? 0 : (int) $DB->get_field($tabela, 'id', ['code' => $codigo]);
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
