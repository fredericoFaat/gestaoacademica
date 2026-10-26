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
    /** Tabela de respostas (usada ao sincronizar as caixas de análise). */
    public const TABELA_RESPOSTA = 'local_gestaoacademica_resposta';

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
        return comum::proximo_codigo($tabela, $prefixo);
    }

    /**
     * Tipos da modalidade, para a lista e o dropdown.
     *
     * @param string $modalidade enquete ou informe
     * @return array
     */
    public static function listar_tipos(string $modalidade = 'enquete'): array {
        global $DB;
        $tipos = array_values($DB->get_records(self::TABELA_TIPO, ['modalidade' => $modalidade], 'name', '*'));
        // O fluxo vai junto: a tela da nova enquete mostra a fila do tipo escolhido.
        foreach ($tipos as $tipo) {
            $tipo->tarefas = tarefas::listar_tarefas((int) $tipo->id);
        }
        return $tipos;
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
     * Registros encaminhados da modalidade, para a lista de Cadastrados.
     *
     * @param string $modalidade enquete ou informe
     * @return array
     */
    public static function listar_enquetes(string $modalidade = 'enquete'): array {
        global $DB;
        return array_values($DB->get_records(self::TABELA_ENQUETE, ['modalidade' => $modalidade], 'name', '*'));
    }

    /**
     * Detalhe de tipo, modelo ou enquete para o drawer somente leitura (§12).
     *
     * @param string $entidade tipo, modelo ou enquete
     * @param int $id
     * @return array
     */
    public static function detalhar(string $entidade, int $id): array {
        global $DB;
        $tabela = self::tabela_da_entidade($entidade);
        $registro = $DB->get_record($tabela, ['id' => $id]);
        if (!$registro) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $saida = (array) $registro;
        $saida['entidade'] = $entidade;
        if ($entidade === 'tipo') {
            // A fila do tipo, na ordem em que as enquetes vão percorrê-la.
            $saida['tarefas'] = tarefas::listar_tarefas((int) $registro->id);
            // A tela avisa que mudar a fila não altera as enquetes já encaminhadas.
            $saida['enquetes'] = $DB->count_records(self::TABELA_ENQUETE, ['tipoid' => (int) $registro->id]);
        } else if ($entidade === 'modelo') {
            $saida['perguntas'] = json_decode((string) $registro->perguntas, true) ?: [];
        } else {
            $saida['groupids'] = json_decode((string) $registro->groupids, true) ?: [];
            $saida['grupos'] = self::nomes_grupos($saida['groupids']);
            // Destinatários: usuários do snapshot dos grupos, a mesma fonte usada no encaminhamento.
            $saida['usuarios'] = usuarios::por_ids(gestor::usuarios_de_grupos($saida['groupids']));
            $saida['anonima'] = (int) $registro->anonima;
            // Mapa do fluxo do detalhe: o snapshot das etapas, a etapa atual e quem criou
            // a enquete. Só a enquete tem fluxo; tipo e modelo mostram a fila de tarefas.
            $saida['etapas'] = tarefas::listar_etapas((int) $registro->id);
            $saida['etapaatual'] = tarefas::etapa_atual_detalhada((int) $registro->id);
            $criador = usuarios::por_ids([(int) $registro->usermodified]);
            $saida['criadopor'] = $criador[0]['nome'] ?? '';
        }
        return $saida;
    }

    /**
     * Exclui tipo, modelo ou enquete. Enquete leva junto caixas, movimentos e respostas.
     *
     * Tipo e modelo em uso não são excluídos: a enquete encaminhada ficaria órfã.
     *
     * @param string $entidade tipo, modelo ou enquete
     * @param int $id
     */
    public static function excluir(string $entidade, int $id): void {
        global $DB;
        $tabela = self::tabela_da_entidade($entidade);
        if (!$DB->record_exists($tabela, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        if ($entidade === 'tipo' && $DB->record_exists(self::TABELA_ENQUETE, ['tipoid' => $id])) {
            throw new \moodle_exception('erro_tipo_em_uso', 'local_gestaoacademica');
        }
        if ($entidade === 'modelo' && $DB->record_exists(self::TABELA_ENQUETE, ['modeloid' => $id])) {
            throw new \moodle_exception('erro_modelo_em_uso', 'local_gestaoacademica');
        }

        $transacao = $DB->start_delegated_transaction();
        if ($entidade === 'enquete') {
            // Sem isto restariam caixas, etapas e respostas apontando para uma enquete inexistente.
            $DB->delete_records('local_gestaoacademica_caixa', ['enqueteid' => $id]);
            $DB->delete_records('local_gestaoacademica_movimento', ['enqueteid' => $id]);
            $DB->delete_records('local_gestaoacademica_resposta', ['enqueteid' => $id]);
            $DB->delete_records('local_gestaoacademica_parecer', ['enqueteid' => $id]);
            $DB->delete_records(tarefas::TABELA_ETAPA, ['enqueteid' => $id]);
            // Publicação e lista de presença guardam o conteúdo em tabela própria, além
            // do fluxo: a exclusão genérica precisa limpar a satélite da modalidade,
            // senão o post/lista fica órfão (§16).
            self::excluir_satelite(
                (string) $DB->get_field(self::TABELA_ENQUETE, 'modalidade', ['id' => $id]),
                $id
            );
        }
        if ($entidade === 'tipo') {
            $DB->delete_records(tarefas::TABELA_TAREFA, ['tipoid' => $id]);
        }
        $DB->delete_records($tabela, ['id' => $id]);
        $transacao->allow_commit();
    }

    /**
     * Exclui a tabela satélite da modalidade do registro.
     *
     * Cada modalidade guarda o conteúdo em tabela própria: a publicação no post
     * (`_publicacao_post`) e a lista de presença na lista, nos eventos e nos alunos.
     * A rotina é idempotente, então as exclusões por modalidade
     * (`publicacoes::excluir()` e `listas_presenca::excluir_lista()`) podem limpar
     * antes sem conflito.
     *
     * @param string $modalidade modalidade gravada em `_enquete.modalidade`
     * @param int $id id do registro em `_enquete`
     */
    private static function excluir_satelite(string $modalidade, int $id): void {
        global $DB;
        if ($modalidade === publicacoes::MODALIDADE) {
            $DB->delete_records(publicacoes::TABELA_POST, ['publicacaoid' => $id]);
            return;
        }
        if ($modalidade !== listas_presenca::MODALIDADE) {
            return;
        }
        $listas = $DB->get_fieldset_select(listas_presenca::TABELA_LISTA, 'id', 'enqueteid = ?', [$id]);
        foreach ($listas as $listaid) {
            $DB->delete_records(listas_presenca::TABELA_ALUNO, ['listaid' => (int) $listaid]);
            $DB->delete_records(listas_presenca::TABELA_EVENTO, ['listaid' => (int) $listaid]);
        }
        $DB->delete_records(listas_presenca::TABELA_LISTA, ['enqueteid' => $id]);
    }

    /**
     * Tabela da entidade, validando o nome recebido da API.
     *
     * @param string $entidade
     * @return string
     */
    private static function tabela_da_entidade(string $entidade): string {
        return match ($entidade) {
            'tipo' => self::TABELA_TIPO,
            'modelo' => self::TABELA_MODELO,
            'enquete' => self::TABELA_ENQUETE,
            default => throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica'),
        };
    }

    /**
     * Nomes dos grupos do snapshot da enquete, na ordem dos ids.
     *
     * @param int[] $ids
     * @return string[]
     */
    private static function nomes_grupos(array $ids): array {
        global $DB;
        if (!$ids) {
            return [];
        }
        $grupos = $DB->get_records_list('groups', 'id', $ids, '', 'id, name');
        $nomes = [];
        foreach ($ids as $id) {
            if (isset($grupos[$id])) {
                $nomes[] = $grupos[$id]->name;
            }
        }
        return $nomes;
    }

    /**
     * Valida e grava um tipo de enquete com a fila de tarefas do fluxo.
     *
     * A fila é validada antes de gravar o tipo: erro de tarefa não deixa o
     * cadastro pela metade (AGENTS.md §11).
     *
     * @param array $dados name, code, description, tarefas, id
     * @param int $userid
     * @return int
     */
    public static function salvar_tipo(array $dados, int $userid, string $modalidade = 'enquete'): int {
        global $DB;
        $nome = trim((string) ($dados['name'] ?? ''));
        $id = (int) ($dados['id'] ?? 0);
        if ($nome === '') {
            throw new \moodle_exception('erro_nome_obrigatorio', 'local_gestaoacademica');
        }
        if ($id > 0 && !$DB->record_exists(self::TABELA_TIPO, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        // Edição: o código já gravado é preservado e a numeração não avança (§6).
        $codigo = $id > 0
            ? (string) $DB->get_field(self::TABELA_TIPO, 'code', ['id' => $id], MUST_EXIST)
            : trim((string) ($dados['code'] ?? ''));
        if ($codigo === '') {
            throw new \moodle_exception('erro_codigo_obrigatorio', 'local_gestaoacademica');
        }
        comum::garantir_codigo_unico(self::TABELA_TIPO, $codigo, $id);
        $fila = tarefas::normalizar($dados['tarefas'] ?? []);

        $transacao = $DB->start_delegated_transaction();
        try {
            $registro = (object) [
                'name' => \core_text::substr($nome, 0, 255),
                'code' => \core_text::substr($codigo, 0, 32),
                'description' => (string) ($dados['description'] ?? ''),
                'modalidade' => $modalidade,
                'timemodified' => time(),
                'usermodified' => $userid,
            ];
            $id = self::gravar(self::TABELA_TIPO, $registro, $id);
            tarefas::salvar_tarefas($id, $fila, $userid);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
        }
        return $id;
    }

    /**
     * Valida e grava um modelo com suas perguntas.
     *
     * @param array $dados name, code, description, perguntas, id
     * @param int $userid
     * @return int
     */
    public static function salvar_modelo(array $dados, int $userid): int {
        global $DB;
        $nome = trim((string) ($dados['name'] ?? ''));
        $id = (int) ($dados['id'] ?? 0);
        if ($nome === '') {
            throw new \moodle_exception('erro_nome_obrigatorio', 'local_gestaoacademica');
        }
        if ($id > 0 && !$DB->record_exists(self::TABELA_MODELO, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        // Edição: o código já gravado é preservado e a numeração não avança (§6).
        $codigo = $id > 0
            ? (string) $DB->get_field(self::TABELA_MODELO, 'code', ['id' => $id], MUST_EXIST)
            : trim((string) ($dados['code'] ?? ''));
        if ($codigo === '') {
            throw new \moodle_exception('erro_codigo_obrigatorio', 'local_gestaoacademica');
        }
        comum::garantir_codigo_unico(self::TABELA_MODELO, $codigo, $id);

        $perguntas = self::validar_perguntas($dados['perguntas'] ?? []);

        $registro = (object) [
            'name' => \core_text::substr($nome, 0, 255),
            'code' => \core_text::substr($codigo, 0, 32),
            'description' => (string) ($dados['description'] ?? ''),
            'perguntas' => json_encode($perguntas),
            'timemodified' => time(),
            'usermodified' => $userid,
        ];
        return self::gravar(self::TABELA_MODELO, $registro, $id);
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
        if ($DB->get_field(self::TABELA_TIPO, 'modalidade', ['id' => (int) $dados['tipoid']]) !== 'enquete') {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        self::garantir_existe(self::TABELA_MODELO, (int) ($dados['modeloid'] ?? 0));

        $grupos = comum::ids_json($dados['groupids'] ?? []);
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
            'modalidade' => 'enquete',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $userid,
        ];
        // O snapshot do fluxo é copiado junto com a entrega: ou a enquete nasce
        // com as etapas, ou nada é gravado (tipo sem tarefas recusa o encaminhamento).
        $transacao = $DB->start_delegated_transaction();
        try {
            $enqueteid = (int) $DB->insert_record(self::TABELA_ENQUETE, $registro);
            tarefas::copiar_para_enquete((int) $dados['tipoid'], $enqueteid, $userid);
            // Encaminhar entrega a enquete à caixa de entrada dos usuários do grupo (§11).
            caixas::entregar_ao_grupo($enqueteid, json_decode($grupos, true) ?: [], $userid);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
        }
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
}
