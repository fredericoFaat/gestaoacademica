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
 * Porta de escrita de tipos, modelos e enquetes (AGENTS.md §16).
 *
 * Encaminhar uma enquete grava a entrega nas caixas (classes/local/servicos/caixas.php).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class enquetes {
    /** Tabela de tipos. */
    public const TABELA_TIPO = 'local_gestaoacademica_enquete_tipo';
    /** Tabela de modelos. */
    public const TABELA_MODELO = 'local_gestaoacademica_enquete_modelo';
    /** Tabela de enquetes. */
    public const TABELA_ENQUETE = 'local_gestaoacademica_enquete';

    /** Prefixo do código automático por entidade. */
    public const PREFIXO_TIPO = 'TENQ';
    /** Prefixo do código automático do modelo. */
    public const PREFIXO_MODELO = 'TMEQ';

    /** Tipos de pergunta aceitos e o número de alternativas fixas de cada um. */
    public const TIPOS_PERGUNTA = [
        'curta' => 0,
        'longa' => 0,
        'alternativas5' => 5,
        'numerica' => 0,
        'escala10' => 10,
        'likert5' => 5,
    ];

    /** Alternativas fixas da escala de 1 a 10 e do Likert, conforme o pedido. */
    public const ESCALA_10 = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10'];
    /** Alternativas fixas do Likert de 5 pontos. */
    public const LIKERT_5 = [
        'Discordo totalmente',
        'Discordo parcialmente',
        'Nem concordo nem discordo',
        'Concordo parcialmente',
        'Concordo totalmente',
    ];

    /**
     * Próximo código automático: prefixo + 4 dígitos crescentes.
     *
     * @param string $tabela
     * @param string $prefixo
     * @return string
     */
    public static function proximo_codigo(string $tabela, string $prefixo): string {
        global $DB;
        $codigos = $DB->get_fieldset_select($tabela, 'code', $DB->sql_like('code', ':p'), ['p' => $prefixo . '%']);
        $maior = 0;
        foreach ($codigos as $codigo) {
            $maior = max($maior, (int) substr((string) $codigo, strlen($prefixo)));
        }
        return $prefixo . str_pad((string) ($maior + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Tipos de enquete, para a lista e o dropdown.
     *
     * @return array
     */
    public static function listar_tipos(): array {
        global $DB;
        return array_values($DB->get_records(self::TABELA_TIPO, null, 'name', '*'));
    }

    /**
     * Modelos de enquete, para a lista e o dropdown. As perguntas vêm decodificadas.
     *
     * @return array
     */
    public static function listar_modelos(): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(self::TABELA_MODELO, null, 'name', '*') as $m) {
            $m->perguntas = json_decode((string) $m->perguntas, true) ?: [];
            $saida[] = $m;
        }
        return $saida;
    }

    /**
     * Enquetes encaminhadas, para a lista de Cadastrados.
     *
     * @return array
     */
    public static function listar_enquetes(): array {
        global $DB;
        return array_values($DB->get_records(self::TABELA_ENQUETE, null, 'name', '*'));
    }

    /**
     * Garante que o cargo informado existe na estrutura organizacional.
     *
     * @param int $id
     * @return int
     */
    private static function cargo_valido(int $id): int {
        global $DB;
        if ($id <= 0 || !$DB->record_exists(estrutura::TABELA_CARGO, ['id' => $id])) {
            throw new \moodle_exception('erro_cargo_invalido', 'local_gestaoacademica');
        }
        return $id;
    }

    /**
     * Valida e grava um tipo de enquete. Analistas e arquivistas são listas de ids.
     *
     * @param array $dados name, code, description, cargoid, analistaids, arquivistaids, id
     * @param int $userid
     * @return int
     */
    public static function salvar_tipo(array $dados, int $userid): int {
        global $DB;
        $nome = trim((string) ($dados['name'] ?? ''));
        $codigo = trim((string) ($dados['code'] ?? ''));
        if ($nome === '') {
            throw new \moodle_exception('erro_nome_obrigatorio', 'local_gestaoacademica');
        }
        if ($codigo === '') {
            throw new \moodle_exception('erro_codigo_obrigatorio', 'local_gestaoacademica');
        }
        self::garantir_codigo_unico(self::TABELA_TIPO, $codigo, $dados['id'] ?? 0);

        $registro = (object) [
            'name' => \core_text::substr($nome, 0, 255),
            'code' => \core_text::substr($codigo, 0, 32),
            'description' => (string) ($dados['description'] ?? ''),
            // O cargo vem da estrutura organizacional: guarda-se o id, validado contra a tabela de cargos.
            'cargoid' => self::cargo_valido((int) ($dados['cargoid'] ?? 0)),
            'analistaids' => self::ids_json($dados['analistaids'] ?? []),
            'arquivistaids' => self::ids_json($dados['arquivistaids'] ?? []),
            'timemodified' => time(),
            'usermodified' => $userid,
        ];
        return self::gravar(self::TABELA_TIPO, $registro, $dados['id'] ?? 0);
    }

    /**
     * Valida e grava um modelo com suas perguntas.
     *
     * @param array $dados name, code, description, perguntas, id
     * @param int $userid
     * @return int
     */
    public static function salvar_modelo(array $dados, int $userid): int {
        $nome = trim((string) ($dados['name'] ?? ''));
        $codigo = trim((string) ($dados['code'] ?? ''));
        if ($nome === '') {
            throw new \moodle_exception('erro_nome_obrigatorio', 'local_gestaoacademica');
        }
        if ($codigo === '') {
            throw new \moodle_exception('erro_codigo_obrigatorio', 'local_gestaoacademica');
        }
        self::garantir_codigo_unico(self::TABELA_MODELO, $codigo, $dados['id'] ?? 0);

        $perguntas = self::validar_perguntas($dados['perguntas'] ?? []);

        $registro = (object) [
            'name' => \core_text::substr($nome, 0, 255),
            'code' => \core_text::substr($codigo, 0, 32),
            'description' => (string) ($dados['description'] ?? ''),
            'perguntas' => json_encode($perguntas),
            'timemodified' => time(),
            'usermodified' => $userid,
        ];
        return self::gravar(self::TABELA_MODELO, $registro, $dados['id'] ?? 0);
    }

    /**
     * Valida as perguntas de um modelo: tipo conhecido, enunciado obrigatório e
     * alternativas fixas quando o tipo as exige.
     *
     * @param mixed $perguntas
     * @return array lista normalizada
     */
    public static function validar_perguntas($perguntas): array {
        if (!is_array($perguntas) || !$perguntas) {
            throw new \moodle_exception('erro_modelo_sem_perguntas', 'local_gestaoacademica');
        }
        $saida = [];
        foreach (array_values($perguntas) as $i => $p) {
            $tipo = (string) ($p['tipo'] ?? '');
            $enunciado = trim((string) ($p['enunciado'] ?? ''));
            if (!array_key_exists($tipo, self::TIPOS_PERGUNTA)) {
                throw new \moodle_exception('erro_tipo_pergunta', 'local_gestaoacademica');
            }
            if ($enunciado === '') {
                throw new \moodle_exception('erro_enunciado_obrigatorio', 'local_gestaoacademica');
            }
            $alternativas = match ($tipo) {
                'escala10' => self::ESCALA_10,
                'likert5' => self::LIKERT_5,
                'alternativas5' => self::alternativas_do_usuario($p['alternativas'] ?? []),
                default => [],
            };
            $saida[] = ['ordem' => $i + 1, 'tipo' => $tipo, 'enunciado' => $enunciado, 'alternativas' => $alternativas];
        }
        return $saida;
    }

    /**
     * As 5 alternativas digitadas pelo usuário, todas preenchidas.
     *
     * @param mixed $alternativas
     * @return string[]
     */
    private static function alternativas_do_usuario($alternativas): array {
        $lista = is_array($alternativas) ? array_map(static fn($a): string => trim((string) $a), $alternativas) : [];
        if (count($lista) !== 5 || in_array('', $lista, true)) {
            throw new \moodle_exception('erro_alternativas_obrigatorias', 'local_gestaoacademica');
        }
        return $lista;
    }

    /**
     * Garante que o código não pertence a outro registro da tabela.
     *
     * @param string $tabela
     * @param string $codigo
     * @param int $id
     */
    private static function garantir_codigo_unico(string $tabela, string $codigo, $id): void {
        global $DB;
        $duplicado = $DB->get_record($tabela, ['code' => $codigo], 'id');
        if ($duplicado && (int) $duplicado->id !== (int) $id) {
            throw new \moodle_exception('erro_codigo_duplicado', 'local_gestaoacademica');
        }
    }

    /**
     * Insere ou atualiza um registro e devolve o id.
     *
     * @param string $tabela
     * @param \stdClass $registro
     * @param int $id
     * @return int
     */
    private static function gravar(string $tabela, \stdClass $registro, $id): int {
        global $DB;
        if (!empty($id)) {
            $registro->id = (int) $id;
            $DB->update_record($tabela, $registro);
            return (int) $registro->id;
        }
        $registro->timecreated = time();
        return (int) $DB->insert_record($tabela, $registro);
    }

    /**
     * Valida e grava uma enquete. Na edição só as datas mudam (a enquete já foi encaminhada).
     *
     * @param array $dados name, code, tipoid, modeloid, groupids, datainicio, datafim, anonima, id
     * @param int $userid
     * @return int
     */
    public static function salvar_enquete(array $dados, int $userid): int {
        global $DB;
        $id = (int) ($dados['id'] ?? 0);
        $inicio = self::data_timestamp($dados['datainicio'] ?? '', false);
        $fim = self::data_timestamp($dados['datafim'] ?? '', true);
        if ($fim < $inicio) {
            throw new \moodle_exception('erro_datas_invalidas', 'local_gestaoacademica');
        }

        if ($id > 0) {
            // Edição: só abertura e encerramento podem mudar; o restante fica como foi encaminhado.
            $registro = (object) [
                'id' => $id,
                'datainicio' => $inicio,
                'datafim' => $fim,
                'timemodified' => time(),
                'usermodified' => $userid,
            ];
            $DB->update_record(self::TABELA_ENQUETE, $registro);
            return $id;
        }

        $nome = trim((string) ($dados['name'] ?? ''));
        if ($nome === '') {
            throw new \moodle_exception('erro_nome_obrigatorio', 'local_gestaoacademica');
        }
        // O pedido não define código para a enquete: ele é gerado automaticamente, sem edição.
        $codigo = self::proximo_codigo(self::TABELA_ENQUETE, 'ENQU');
        self::garantir_existe(self::TABELA_TIPO, (int) ($dados['tipoid'] ?? 0));
        self::garantir_existe(self::TABELA_MODELO, (int) ($dados['modeloid'] ?? 0));

        $grupos = self::ids_json($dados['groupids'] ?? []);
        if ($grupos === '[]') {
            throw new \moodle_exception('erro_grupo_obrigatorio', 'local_gestaoacademica');
        }

        $registro = (object) [
            'name' => \core_text::substr($nome, 0, 255),
            'code' => \core_text::substr($codigo, 0, 32),
            'tipoid' => (int) $dados['tipoid'],
            'modeloid' => (int) $dados['modeloid'],
            // Snapshot dos grupos no momento do encaminhamento (§16).
            'groupids' => $grupos,
            'datainicio' => $inicio,
            'datafim' => $fim,
            'anonima' => !empty($dados['anonima']) ? 1 : 0,
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $userid,
        ];
        $enqueteid = (int) $DB->insert_record(self::TABELA_ENQUETE, $registro);
        // Encaminhar entrega a enquete à caixa de entrada dos usuários do grupo (§11).
        caixas::entregar_ao_grupo($enqueteid, json_decode($grupos, true) ?: [], $userid);
        return $enqueteid;
    }

    /**
     * Converte uma data dd/mm/aaaa ou aaaa-mm-dd em timestamp. O encerramento vai até o fim do dia.
     *
     * @param mixed $data
     * @param bool $fimdodia
     * @return int
     */
    private static function data_timestamp($data, bool $fimdodia): int {
        $texto = trim((string) $data);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $texto, $m) && !preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $texto, $m)) {
            throw new \moodle_exception('erro_data_invalida', 'local_gestaoacademica');
        }
        [$ano, $mes, $dia] = strlen($m[1]) === 4 ? [(int) $m[1], (int) $m[2], (int) $m[3]] : [(int) $m[3], (int) $m[2], (int) $m[1]];
        if (!checkdate($mes, $dia, $ano)) {
            throw new \moodle_exception('erro_data_invalida', 'local_gestaoacademica');
        }
        return $fimdodia ? make_timestamp($ano, $mes, $dia, 23, 59, 59) : make_timestamp($ano, $mes, $dia);
    }

    /**
     * Garante que o registro referenciado existe.
     *
     * @param string $tabela
     * @param int $id
     */
    private static function garantir_existe(string $tabela, int $id): void {
        global $DB;
        if ($id <= 0 || !$DB->record_exists($tabela, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
    }

    /**
     * Normaliza uma lista de ids para JSON sem duplicatas.
     *
     * @param mixed $lista
     * @return string
     */
    private static function ids_json($lista): string {
        $ids = is_array($lista) ? array_map('intval', $lista) : [];
        return json_encode(array_values(array_unique(array_filter($ids, static fn(int $id): bool => $id > 0))));
    }
}
