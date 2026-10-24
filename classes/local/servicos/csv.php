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
 * enquetes, cargos, setores e vínculos. Upload é por entidade: linhas de outra
 * entidade viram erro de prévia, nunca importação silenciosa.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class csv {
    /** Entidades aceitas no CSV, na ordem em que aparecem nas telas. */
    public const ENTIDADES = ['grupo', 'turma', 'subturma', 'tipo', 'modelo', 'enquete', 'cargo', 'setor', 'vinculo'];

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
        'vinculo' => ['tipo', 'usuario', 'cargos', 'setores'],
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
                match ($entidade) {
                    'grupo', 'turma', 'subturma' => gestor::salvar($entidade, $linha, $userid),
                    'tipo' => enquetes::salvar_tipo($linha, $userid),
                    'modelo' => enquetes::salvar_modelo($linha, $userid),
                    'enquete' => enquetes::salvar_enquete($linha, $userid),
                    'cargo' => estrutura::salvar_item(estrutura::TABELA_CARGO, $linha, $userid),
                    'setor' => estrutura::salvar_item(estrutura::TABELA_SETOR, $linha, $userid),
                    'vinculo' => estrutura::salvar_vinculo($linha, $userid),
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

        // Cargo e setor têm a mesma forma: nome, código e descrição.
        $tabela = $entidade === 'cargo' ? estrutura::TABELA_CARGO : estrutura::TABELA_SETOR;
        foreach (estrutura::listar($tabela) as $item) {
            $linhas[] = [$entidade, $item->name, $item->code, $item->description];
        }
        return $linhas;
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
            'vinculo' => [$entidade, $eu, '', ''],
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
     * @return array ['ids' => int[], 'nao_encontrados' => string[]]
     */
    public static function resolver_ids(string $valor, string $tabela, string $campo): array {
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
        return ['ids' => array_values(array_unique($ids)), 'nao_encontrados' => $naoEncontrados];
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
        if ($entidade !== 'vinculo' && $linha['nome'] === '') {
            return ['dados' => [], 'erros' => ['Informe o nome.']];
        }
        // Enquete tem código automático: a coluna é informativa e não é exigida na importação.
        if (!in_array($entidade, ['vinculo', 'enquete'], true) && $linha['codigo'] === '') {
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
            default => self::preparar_vinculo($linha),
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
