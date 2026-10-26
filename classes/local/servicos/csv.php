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
 * enquetes, cargos, setores, vínculos e o currículo (tipos de unidade
 * curricular, unidades, ementas e elementos). Upload é por entidade: linhas de
 * outra entidade viram erro de prévia, nunca importação silenciosa.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class csv {
    /** Entidades aceitas no CSV, na ordem em que aparecem nas telas. */
    public const ENTIDADES = [
        'grupo', 'turma', 'subturma', 'tipo', 'modelo', 'enquete', 'cargo', 'setor', 'acao', 'vinculo',
        'tipo_uc', 'unidade', 'ementa', 'tipo_conteudo', 'elemento',
        'informe_tipo', 'informe', 'quadro', 'especialidade', 'competencia_tipo', 'competencia',
        'perfil', 'funcao_cognitiva_tipo', 'funcao_cognitiva', 'funcao', 'contexto',
        'agenda_tipo', 'agenda', 'horario_modelo', 'programacao',
        'publicacao_tipo', 'publicacao_modelo', 'publicacao',
    ];

    /** Cabeçalho de cada entidade (nomes normalizados: sem acento, espaço ou sublinhado). */
    private const CABECALHOS = [
        'grupo' => ['tipo', 'nome', 'codigo', 'descricao', 'usuarios', 'coortes'],
        'turma' => ['tipo', 'nome', 'codigo', 'descricao', 'usuarios', 'grupos'],
        'subturma' => ['tipo', 'nome', 'codigo', 'descricao', 'usuarios', 'turmas'],
        'tipo' => ['tipo', 'nome', 'codigo', 'descricao', 'tarefas'],
        'modelo' => ['tipo', 'nome', 'codigo', 'descricao', 'perguntas'],
        'enquete' => ['tipo', 'nome', 'codigo', 'tipocodigo', 'modelocodigo', 'grupos', 'datainicio', 'datafim', 'anonima'],
        'cargo' => ['tipo', 'nome', 'codigo', 'descricao'],
        'setor' => ['tipo', 'nome', 'codigo', 'descricao'],
        // Ação tem a sigla no CSV: é um campo do cadastro, como nos demais itens.
        'acao' => ['tipo', 'nome', 'codigo', 'sigla', 'descricao'],
        'vinculo' => ['tipo', 'usuario', 'cargos', 'setores'],
        // Currículo: o código das cinco etapas é automático e serve só de referência.
        'tipo_uc' => ['tipo', 'nome', 'codigo', 'descricao'],
        'unidade' => ['tipo', 'nome', 'codigo', 'descricao', 'tipocodigo'],
        'ementa' => ['tipo', 'nome', 'codigo', 'descricao', 'unidades'],
        'tipo_conteudo' => ['tipo', 'nome', 'codigo', 'descricao'],
        'elemento' => ['tipo', 'nome', 'codigo', 'descricao', 'ementas', 'competencias', 'tiposconteudo'],
        // Informes: o informe não tem nome próprio; a descrição é obrigatória.
        'informe_tipo' => ['tipo', 'nome', 'codigo', 'descricao', 'tarefas'],
        'informe' => ['tipo', 'codigo', 'tipocodigo', 'descricao'],
        // Especialidades, competências, funções e programação.
        'quadro' => ['tipo', 'nome', 'codigo', 'descricao'],
        'especialidade' => ['tipo', 'nome', 'codigo', 'descricao', 'quadros'],
        'competencia_tipo' => ['tipo', 'nome', 'codigo', 'descricao'],
        'competencia' => ['tipo', 'nome', 'codigo', 'descricao', 'tipocodigo'],
        'perfil' => ['tipo', 'nome', 'codigo', 'descricao', 'competencias'],
        'funcao_cognitiva_tipo' => ['tipo', 'nome', 'codigo', 'descricao'],
        'funcao_cognitiva' => ['tipo', 'nome', 'codigo', 'descricao', 'tipocodigo'],
        'funcao' => ['tipo', 'nome', 'codigo', 'descricao', 'especialidades'],
        'contexto' => ['tipo', 'nome', 'codigo', 'descricao', 'funcoes', 'competencias'],
        'agenda_tipo' => ['tipo', 'nome', 'codigo', 'descricao'],
        'agenda' => ['tipo', 'nome', 'codigo', 'descricao', 'tipocodigo'],
        'horario_modelo' => ['tipo', 'nome', 'codigo', 'descricao', 'eventos'],
        'programacao' => ['tipo', 'agendacodigo', 'modelocodigo', 'dias'],
        // Publicações: tipo com fila de tarefas, modelo com campos e a publicação
        // com os valores preenchidos na ordem dos campos do modelo.
        'publicacao_tipo' => ['tipo', 'nome', 'codigo', 'descricao', 'tarefas'],
        'publicacao_modelo' => ['tipo', 'nome', 'codigo', 'descricao', 'tipocodigo', 'template', 'slots'],
        'publicacao' => ['tipo', 'modelocodigo', 'valores'],
    ];

    /** Prefixo do código de exemplo por entidade com código próprio. */
    private const PREFIXO_CODIGO = [
        'grupo' => 'GRPO',
        'turma' => 'TRMA',
        'subturma' => 'STMA',
        'tipo' => 'TENQ',
        'modelo' => 'TMEQ',
        'cargo' => 'CRGO',
        'setor' => 'STOR',
        'acao' => 'ACAO',
        'tipo_uc' => 'TUCR',
        'unidade' => 'UCLR',
        'ementa' => 'EMTA',
        'tipo_conteudo' => 'TCAP',
        'elemento' => 'ELCR',
        'informe_tipo' => 'TIFM',
        'informe' => 'IFME',
        'quadro' => 'QADR',
        'especialidade' => 'ESPC',
        'competencia_tipo' => 'TCMP',
        'competencia' => 'COMP',
        'perfil' => 'PEFL',
        'funcao_cognitiva_tipo' => 'TFCG',
        'funcao_cognitiva' => 'FCOG',
        'funcao' => 'FOOP',
        'contexto' => 'CXEP',
        'agenda_tipo' => 'TAGD',
        'agenda' => 'AGDA',
        'horario_modelo' => 'MHRO',
        'publicacao_tipo' => 'TPBL',
        'publicacao_modelo' => 'MPBL',
    ];

    /** Entidades cujo código é gerado pelo sistema: a coluna é só referência. */
    private const CODIGO_AUTOMATICO = [
        'vinculo', 'enquete', 'tipo_uc', 'unidade', 'ementa', 'tipo_conteudo', 'elemento',
        'informe_tipo', 'quadro', 'especialidade', 'competencia_tipo', 'competencia',
        'perfil', 'funcao_cognitiva_tipo', 'funcao_cognitiva', 'funcao', 'contexto',
        'agenda_tipo', 'agenda', 'horario_modelo', 'publicacao_tipo', 'publicacao_modelo',
        'publicacao',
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
                    'tipo' => enquetes::salvar_tipo($linha, $userid),
                    'modelo' => enquetes::salvar_modelo($linha, $userid),
                    'enquete' => enquetes::salvar_enquete($linha, $userid),
                    'cargo' => estrutura::salvar_item(estrutura::TABELA_CARGO, $linha, $userid),
                    'setor' => estrutura::salvar_item(estrutura::TABELA_SETOR, $linha, $userid),
                    'acao' => estrutura::salvar_item(estrutura::TABELA_ACAO, $linha, $userid),
                    'vinculo' => estrutura::salvar_vinculo($linha, $userid),
                    'tipo_uc' => unidades::salvar_tipo($linha, $userid),
                    'unidade' => unidades::salvar_unidade($linha, $userid),
                    'ementa' => unidades::salvar_ementa($linha, $userid),
                    'tipo_conteudo' => unidades::salvar_tipo_conteudo($linha, $userid),
                    'elemento' => unidades::salvar_elemento($linha, $userid),
                    'informe_tipo' => informes::salvar_tipo($linha, $userid),
                    'informe' => informes::salvar($linha, $userid),
                    'quadro' => especialidades::salvar_quadro($linha, $userid),
                    'especialidade' => especialidades::salvar_especialidade($linha, $userid),
                    'competencia_tipo' => competencias::salvar_tipo($linha, $userid),
                    'competencia' => competencias::salvar_competencia($linha, $userid),
                    'perfil' => competencias::salvar_perfil($linha, $userid),
                    'funcao_cognitiva_tipo' => competencias::salvar_funcao_tipo($linha, $userid),
                    'funcao_cognitiva' => competencias::salvar_funcao_cognitiva($linha, $userid),
                    'funcao' => funcoes::salvar_funcao($linha, $userid),
                    'contexto' => funcoes::salvar_contexto($linha, $userid),
                    'agenda_tipo' => programacao::salvar_tipo($linha, $userid),
                    'agenda' => programacao::salvar_agenda($linha, $userid),
                    'horario_modelo' => programacao::salvar_modelo($linha, $userid),
                    'programacao' => programacao::salvar_programacao($linha, $userid),
                    'publicacao_tipo' => publicacoes::salvar_tipo($linha, $userid),
                    'publicacao_modelo' => publicacoes::salvar_modelo($linha, $userid),
                    'publicacao' => publicacoes::salvar($linha, $userid),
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
        $saida = fopen('php://memory', 'r+');
        fputcsv($saida, self::CABECALHOS[$entidade], self::DELIMITADOR_SAIDA);
        foreach (self::linhas_exportacao($entidade) as $linha) {
            fputcsv($saida, $linha, self::DELIMITADOR_SAIDA);
        }
        rewind($saida);
        $conteudo = stream_get_contents($saida);
        fclose($saida);
        return "\xEF\xBB\xBF" . $conteudo;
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
        $saida = fopen('php://memory', 'r+');
        fputcsv($saida, self::CABECALHOS[$entidade], self::DELIMITADOR_SAIDA);
        fputcsv($saida, self::linha_exemplo($entidade, $userid), self::DELIMITADOR_SAIDA);
        rewind($saida);
        $conteudo = stream_get_contents($saida);
        fclose($saida);
        return "\xEF\xBB\xBF" . $conteudo;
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

        if ($entidade === 'tipo') {
            foreach (enquetes::listar_tipos() as $tipo) {
                $tarefas = [];
                foreach ($tipo->tarefas as $tarefa) {
                    $username = $DB->get_field('user', 'username', ['id' => (int) $tarefa['userid']]);
                    if ($username) {
                        $tarefas[] = $tarefa['tipo'] . ':' . $username;
                    }
                }
                $linhas[] = [$entidade, $tipo->name, $tipo->code, $tipo->description, implode('|', $tarefas)];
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
                    json_encode($modelo->perguntas, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'enquete') {
            $tipos = $DB->get_records_menu(enquetes::TABELA_TIPO, null, '', 'id, code');
            $modelos = $DB->get_records_menu(enquetes::TABELA_MODELO, null, '', 'id, code');
            foreach (enquetes::listar_enquetes() as $enquete) {
                $grupos = [];
                foreach (json_decode((string) $enquete->groupids, true) ?: [] as $gid) {
                    $grupos[] = self::token_registro('local_gestaoacademica_grupo', (int) $gid);
                }
                $linhas[] = [
                    $entidade,
                    $enquete->name,
                    $enquete->code,
                    $tipos[(int) $enquete->tipoid] ?? '',
                    $modelos[(int) $enquete->modeloid] ?? '',
                    implode('|', array_filter($grupos, 'strlen')),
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
                    implode('|', array_filter($ementas, 'strlen')),
                    implode('|', array_filter($competencias, 'strlen')),
                    implode('|', array_filter($tiposconteudo, 'strlen')),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'informe_tipo') {
            foreach (informes::listar_tipos() as $tipo) {
                $tarefas = [];
                foreach ($tipo->tarefas as $tarefa) {
                    $username = $DB->get_field('user', 'username', ['id' => (int) $tarefa['userid']]);
                    $tarefas[] = $tarefa['tipo'] . ':' . $username;
                }
                $linhas[] = [$entidade, $tipo->name, $tipo->code, (string) $tipo->description,
                    implode('|', $tarefas)];
            }
            return $linhas;
        }

        if ($entidade === 'informe') {
            $tipos = $DB->get_records_menu(enquetes::TABELA_TIPO, null, '', 'id, code');
            foreach (informes::listar() as $informe) {
                $linhas[] = [
                    $entidade,
                    $informe['code'],
                    (string) ($tipos[(int) $informe['tipoid']] ?? ''),
                    $informe['description'],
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

        if ($entidade === 'funcao') {
            foreach (funcoes::listar_funcoes() as $funcao) {
                $lista = array_map(
                    static fn(int $id): string => self::token_registro(especialidades::TABELA_ESPECIALIDADE, $id),
                    $funcao['especialidadeids']
                );
                $linhas[] = [
                    $entidade,
                    $funcao['name'],
                    $funcao['code'],
                    $funcao['description'],
                    implode('|', array_filter($lista, 'strlen')),
                ];
            }
            return $linhas;
        }

        if ($entidade === 'contexto') {
            foreach (funcoes::listar_contextos() as $contexto) {
                $lista = array_map(
                    static fn(int $id): string => self::token_registro(funcoes::TABELA_FUNCAO, $id),
                    $contexto['funcaoids']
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

        if ($entidade === 'publicacao_tipo') {
            foreach (publicacoes::listar_tipos() as $tipo) {
                $tarefas = [];
                foreach ($tipo->tarefas as $tarefa) {
                    $username = $DB->get_field('user', 'username', ['id' => (int) $tarefa['userid']]);
                    if ($username) {
                        $tarefas[] = $tarefa['tipo'] . ':' . $username;
                    }
                }
                $linhas[] = [$entidade, $tipo->name, $tipo->code, $tipo->description, implode('|', $tarefas)];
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
                $cargos = array_map(
                    static fn(int $id): string => self::token_registro(estrutura::TABELA_CARGO, $id),
                    $vinculo['cargoids']
                );
                $setores = array_map(
                    static fn(int $id): string => self::token_registro(estrutura::TABELA_SETOR, $id),
                    $vinculo['setorids']
                );
                $linhas[] = [
                    $entidade,
                    (string) $username,
                    implode('|', array_filter($cargos, 'strlen')),
                    implode('|', array_filter($setores, 'strlen')),
                ];
            }
            return $linhas;
        }

        // Setor e cargo têm a mesma forma: nome, código e descrição. A ação leva
        // também a sigla, que é campo do cadastro dela.
        $tabelasEstrutura = [
            'cargo' => estrutura::TABELA_CARGO,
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
     * pareamento (pessoa + cargo + unidade), então deduplicar aqui perderia
     * linhas na reimportação (`comum::ids_lista()`).
     *
     * @param string $tipo tipo do slot (texto, usuarios, cargos ou data)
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
        if ($tipo === publicacoes::CARGOS) {
            $cargos = array_map(
                static fn(int $id): string => self::token_registro(estrutura::TABELA_CARGO, $id),
                comum::ids_lista($valor)
            );
            return implode('|', array_filter($cargos, 'strlen'));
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
        $cargo = (string) $DB->get_field_select(estrutura::TABELA_CARGO, 'name', '1 = 1', [], IGNORE_MULTIPLE);
        $unidade = (string) $DB->get_field_select(unidades::TABELA_UNIDADE, 'name', '1 = 1', [], IGNORE_MULTIPLE);
        $valores = [];
        foreach ($slots as $slot) {
            $token = (string) ($slot['token'] ?? 'texto');
            $tipo = (string) ($slot['tipo'] ?? publicacoes::TEXTO);
            $valores[$token] = match ($tipo) {
                publicacoes::USUARIOS => $usuario,
                publicacoes::CARGOS => $cargo,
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
        // Grupo por token (Nome#id quando o nome se repete): o exemplo precisa ser reimportável.
        $grupoid = (int) $DB->get_field_select('local_gestaoacademica_grupo', 'id', '1 = 1', [], IGNORE_MULTIPLE);
        $grupoToken = $grupoid > 0 ? self::token_registro('local_gestaoacademica_grupo', $grupoid) : 'GRPO9001';

        return match ($entidade) {
            'grupo' => [$entidade, 'Grupo exemplo', $codigo, 'Descrição de exemplo', $eu, ''],
            'turma' => [$entidade, 'Turma exemplo', $codigo, 'Descrição de exemplo', $eu, ''],
            'subturma' => [$entidade, 'Subturma exemplo', $codigo, 'Descrição de exemplo', $eu, ''],
            'tipo' => [$entidade, 'Tipo de enquete exemplo', $codigo, 'Descrição de exemplo',
                'analise:' . $eu . '|arquivamento:' . $eu],
            'modelo' => [$entidade, 'Modelo de enquete exemplo', $codigo, 'Descrição de exemplo',
                json_encode([['tipo' => 'escala10', 'enunciado' => 'Como você avalia o atendimento?']], JSON_UNESCAPED_UNICODE)],
            'enquete' => [
                $entidade,
                'Enquete exemplo',
                'ENQU9001',
                (string) ($DB->get_field_select(enquetes::TABELA_TIPO, 'code', '1 = 1', [], IGNORE_MULTIPLE) ?: 'TENQ9001'),
                (string) ($DB->get_field_select(enquetes::TABELA_MODELO, 'code', '1 = 1', [], IGNORE_MULTIPLE) ?: 'TMEQ9001'),
                $grupoToken,
                date('d/m/Y'),
                date('d/m/Y', time() + 30 * DAYSECS),
                'Não',
            ],
            'cargo' => [$entidade, 'Cargo exemplo', $codigo, 'Descrição de exemplo'],
            'setor' => [$entidade, 'Setor exemplo', $codigo, 'Descrição de exemplo'],
            'acao' => [$entidade, 'Ação exemplo', $codigo, 'ACAO', 'Descrição de exemplo'],
            'publicacao_tipo' => [$entidade, 'Tipo de publicação exemplo', $codigo, 'Descrição de exemplo',
                'analise:' . $eu . '|arquivamento:' . $eu],
            'publicacao_modelo' => [
                $entidade,
                'Modelo de publicação exemplo',
                $codigo,
                'Descrição de exemplo',
                (string) ($DB->get_field_select(enquetes::TABELA_TIPO, 'code',
                    "modalidade = :modalidade", ['modalidade' => publicacoes::MODALIDADE], IGNORE_MULTIPLE)
                    ?: 'TPBL9001'),
                '{{usuarios}} foi designado para {{cargos}}',
                json_encode([
                    ['token' => 'usuarios', 'tipo' => publicacoes::USUARIOS],
                    ['token' => 'cargos', 'tipo' => publicacoes::CARGOS],
                ], JSON_UNESCAPED_UNICODE),
            ],
            'publicacao' => [
                $entidade,
                (string) ($DB->get_field_select(publicacoes::TABELA_MODELO, 'code',
                    '1 = 1', [], IGNORE_MULTIPLE) ?: 'MPBL9001'),
                json_encode(self::valores_exemplo_publicacao($userid), JSON_UNESCAPED_UNICODE),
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
                self::token_ou_exemplo(unidades::TABELA_EMENTA, 'EMTA9001'),
                self::token_ou_exemplo(competencias::TABELA_COMPETENCIA, 'COMP9001'),
                self::token_ou_exemplo(unidades::TABELA_TIPO_CONTEUDO, 'TCAP9001'),
            ],
            'informe_tipo' => [$entidade, 'Tipo de informe exemplo', $codigo, 'Descrição de exemplo',
                'analise:' . $eu . '|arquivamento:' . $eu],
            'informe' => [
                $entidade,
                'IFME9001',
                (string) ($DB->get_field_select(enquetes::TABELA_TIPO, 'code',
                    "modalidade = :modalidade", ['modalidade' => 'informe'], IGNORE_MULTIPLE) ?: 'TIFM9001'),
                'Descrição de exemplo',
            ],
            'quadro' => [$entidade, 'Quadro exemplo', $codigo, 'Descrição de exemplo'],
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
            'funcao' => [
                $entidade,
                'Função operacional exemplo',
                $codigo,
                'Descrição de exemplo',
                self::token_ou_exemplo(especialidades::TABELA_ESPECIALIDADE, 'ESPC9001'),
            ],
            'contexto' => [
                $entidade,
                'Contexto de emprego exemplo',
                $codigo,
                'Descrição de exemplo',
                self::token_ou_exemplo(funcoes::TABELA_FUNCAO, 'FOOP9001'),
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
        // nome nem código: ambos são isentos dessas exigências.
        if (!in_array($entidade, ['vinculo', 'informe', 'programacao', 'publicacao'], true) && $linha['nome'] === '') {
            return ['dados' => [], 'erros' => ['Informe o nome.']];
        }
        // Enquete tem código automático: a coluna é informativa e não é exigida na importação.
        if (!in_array($entidade, self::CODIGO_AUTOMATICO, true)
                && $entidade !== 'programacao' && $linha['codigo'] === '') {
            return ['dados' => [], 'erros' => ['Informe o código.']];
        }

        return match ($entidade) {
            'grupo', 'turma', 'subturma' => self::preparar_cadastro($linha, $entidade),
            'tipo' => self::preparar_tipo($linha),
            'modelo' => self::preparar_modelo($linha),
            'enquete' => self::preparar_enquete($linha),
            'cargo', 'setor' => ['dados' => [
                'name' => $linha['nome'],
                'code' => $linha['codigo'],
                'description' => $linha['descricao'],
            ], 'erros' => []],
            'tipo_uc' => self::preparar_tipo_uc($linha),
            'unidade' => self::preparar_unidade($linha),
            'ementa' => self::preparar_ementa($linha),
            'tipo_conteudo' => self::preparar_simples($linha),
            'elemento' => self::preparar_elemento($linha),
            'informe_tipo' => self::preparar_tipo($linha),
            'informe' => self::preparar_informe($linha),
            'quadro' => self::preparar_simples($linha),
            'especialidade' => self::preparar_especialidade($linha),
            'competencia_tipo' => self::preparar_simples($linha),
            'competencia' => self::preparar_competencia($linha),
            'perfil' => self::preparar_perfil($linha),
            'funcao_cognitiva_tipo' => self::preparar_simples($linha),
            'funcao_cognitiva' => self::preparar_funcao_cognitiva($linha),
            'funcao' => self::preparar_funcao($linha),
            'contexto' => self::preparar_contexto($linha),
            'agenda_tipo' => self::preparar_simples($linha),
            'agenda' => self::preparar_agenda($linha),
            'horario_modelo' => self::preparar_horario_modelo($linha),
            'publicacao_tipo' => self::preparar_tipo($linha),
            'publicacao_modelo' => self::preparar_publicacao_modelo($linha),
            'publicacao' => self::preparar_publicacao($linha),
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
        $tarefas = [];
        $erros = [];
        foreach (array_filter(array_map('trim', explode('|', (string) $linha['tarefas'])), 'strlen') as $token) {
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
        return ['dados' => [
            'name' => $linha['nome'],
            'code' => $linha['codigo'],
            'description' => $linha['descricao'],
            'tarefas' => $tarefas,
        ], 'erros' => $erros];
    }

    /**
     * Modelo: perguntas em JSON, como na exportação.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_modelo(array $linha): array {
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
            'perguntas' => $perguntas,
        ], 'erros' => []];
    }

    /**
     * Enquete: tipo e modelo por código, grupos por nome/id, datas e anonimato.
     *
     * O código da enquete é gerado pelo sistema; a coluna existe só como referência.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_enquete(array $linha): array {
        $erros = [];
        $tipoid = self::id_por_codigo(enquetes::TABELA_TIPO, $linha['tipocodigo']);
        if (!$tipoid) {
            $erros[] = 'Tipo de enquete não encontrado: ' . ($linha['tipocodigo'] ?: '(vazio)');
        }
        $modeloid = self::id_por_codigo(enquetes::TABELA_MODELO, $linha['modelocodigo']);
        if (!$modeloid) {
            $erros[] = 'Modelo de enquete não encontrado: ' . ($linha['modelocodigo'] ?: '(vazio)');
        }
        $grupos = self::resolver_ids($linha['grupos'], 'local_gestaoacademica_grupo', 'name');
        foreach ($grupos['nao_encontrados'] as $token) {
            $erros[] = 'Grupo não encontrado: ' . $token;
        }
        if (!$grupos['ids']) {
            $erros[] = 'Informe ao menos um grupo.';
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
            'tipoid' => (int) $tipoid,
            'modeloid' => (int) $modeloid,
            'groupids' => $grupos['ids'],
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
        return ['dados' => [
            'name' => $linha['nome'],
            'description' => $linha['descricao'],
            'ementaids' => $ementas['ids'],
            'competenciaids' => $competencias['ids'],
            'tipoconteudoids' => $tiposconteudo['ids'],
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
            'informe_tipo' => informes::proximo_codigo('tipo'),
            'quadro' => especialidades::proximo_codigo('quadro'),
            'especialidade' => especialidades::proximo_codigo('especialidade'),
            'competencia_tipo' => competencias::proximo_codigo(competencias::TIPO),
            'competencia' => competencias::proximo_codigo(competencias::COMPETENCIA),
            'perfil' => competencias::proximo_codigo(competencias::PERFIL),
            'funcao_cognitiva_tipo' => competencias::proximo_codigo(competencias::FUNCAO_TIPO),
            'funcao_cognitiva' => competencias::proximo_codigo(competencias::FUNCAO_COGNITIVA),
            'funcao' => funcoes::proximo_codigo(funcoes::FUNCAO),
            'contexto' => funcoes::proximo_codigo(funcoes::CONTEXTO),
            'tipo_conteudo' => unidades::proximo_codigo(unidades::TIPO_CONTEUDO),
            'agenda_tipo' => programacao::proximo_codigo(programacao::TIPO),
            'agenda' => programacao::proximo_codigo(programacao::AGENDA),
            'horario_modelo' => programacao::proximo_codigo(programacao::MODELO),
            'publicacao_tipo' => publicacoes::proximo_codigo('tipo'),
            'publicacao_modelo' => publicacoes::proximo_codigo('modelo'),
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
            $erros[] = 'Tipo de informe não encontrado: ' . ($linha['tipocodigo'] ?: '(vazio)');
        }
        return ['dados' => [
            'code' => $linha['codigo'],
            'tipoid' => $tipoid,
            'description' => $linha['descricao'],
        ], 'erros' => $erros];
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
            $erros[] = 'Tipo de publicação não encontrado: ' . ($linha['tipocodigo'] ?: '(vazio)');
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
     * dd/mm/aaaa, usuários por username e cargos por nome, com as listas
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
            } else if ($slot['tipo'] === publicacoes::CARGOS) {
                $lista = is_array($bruto) ? implode('|', array_map('strval', $bruto)) : (string) $bruto;
                // Sem deduplicar: a posição de cada cargo é a linha da publicação.
                $cargos = self::resolver_ids($lista, estrutura::TABELA_CARGO, 'name', false);
                foreach ($cargos['nao_encontrados'] as $item) {
                    $erros[] = 'Cargo não encontrado: ' . $item;
                }
                $preparados[$token] = $cargos['ids'];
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
     * Função operacional: especialidades por nome, id ou token Nome#id.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_funcao(array $linha): array {
        $especialidades = self::resolver_ids($linha['especialidades'], especialidades::TABELA_ESPECIALIDADE, 'name');
        $erros = [];
        foreach ($especialidades['nao_encontrados'] as $token) {
            $erros[] = 'Especialidade não encontrada: ' . $token;
        }
        return ['dados' => [
            'name' => $linha['nome'],
            'code' => $linha['codigo'],
            'description' => $linha['descricao'],
            'especialidadeids' => $especialidades['ids'],
        ], 'erros' => $erros];
    }

    /**
     * Contexto de emprego: funções operacionais e competências por nome, id ou token Nome#id.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_contexto(array $linha): array {
        $funcoes = self::resolver_ids($linha['funcoes'], funcoes::TABELA_FUNCAO, 'name');
        $competencias = self::resolver_ids($linha['competencias'], competencias::TABELA_COMPETENCIA, 'name');
        $erros = [];
        foreach ($funcoes['nao_encontrados'] as $token) {
            $erros[] = 'Função operacional não encontrada: ' . $token;
        }
        foreach ($competencias['nao_encontrados'] as $token) {
            $erros[] = 'Competência não encontrada: ' . $token;
        }
        return ['dados' => [
            'name' => $linha['nome'],
            'code' => $linha['codigo'],
            'description' => $linha['descricao'],
            'funcaoids' => $funcoes['ids'],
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
     * Vínculo: usuário por username (ou id), cargos e setores por nome/id.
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
        $cargos = self::resolver_ids($linha['cargos'], estrutura::TABELA_CARGO, 'name');
        foreach ($cargos['nao_encontrados'] as $token) {
            $erros[] = 'Cargo não encontrado: ' . $token;
        }
        $setores = self::resolver_ids($linha['setores'], estrutura::TABELA_SETOR, 'name');
        foreach ($setores['nao_encontrados'] as $token) {
            $erros[] = 'Setor não encontrado: ' . $token;
        }
        return ['dados' => [
            'userid' => (int) $userid,
            'cargoids' => $cargos['ids'],
            'setorids' => $setores['ids'],
        ], 'erros' => $erros];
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
