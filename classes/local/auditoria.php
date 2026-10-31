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

namespace local_gestaoacademica\local;

/**
 * Trilha de auditoria das gravações do plugin (AGENTS.md §10 e §16).
 *
 * Cada registro guarda quem gravou, o quê, quando e o payload em JSON canônico.
 * O hash SHA-256 encadeia o registro ao anterior: alterar uma linha antiga
 * invalida a cadeia a partir dela, o que permite conferir a integridade do
 * histórico sem guardar cópia dos dados pessoais.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class auditoria {
    /** Nome da tabela da trilha. */
    public const TABELA = 'local_gestaoacademica_auditoria';

    /** Hash usado como elo inicial da cadeia (antes do primeiro registro). */
    private const HASH_INICIAL = '0000000000000000000000000000000000000000000000000000000000000000';

    /** Recurso e espera (segundos) do lock que serializa a escrita na cadeia. */
    private const LOCK_RECURSO = 'auditoria';
    private const LOCK_ESPERA = 10;

    /**
     * Grava um registro de auditoria e devolve o id criado.
     *
     * A escrita é serializada por um lock do Moodle: o elo anterior é lido e o
     * novo registro gravado dentro do mesmo lock e da mesma transação delegada.
     * Sem ele, duas gravações simultâneas leriam o mesmo último hash e a cadeia
     * se ramificaria (dois registros apontando para o mesmo elo).
     *
     * @param string $action ação executada (salvar, excluir, importar...)
     * @param string $entity tipo do registro afetado (grupo, setor, enquete...)
     * @param int $itemid id do registro afetado, 0 quando não houver
     * @param string $description descrição legível da ação
     * @param array $dados payload gravado, apenas ids e valores de cadastro
     * @param int $userid usuário que executou a ação
     * @return int id do registro de auditoria
     */
    public static function registrar(
        string $action,
        string $entity,
        int $itemid,
        string $description,
        array $dados,
        int $userid
    ): int {
        global $DB;

        $fabrica = \core\lock\lock_config::get_lock_factory('local_gestaoacademica');
        $lock = $fabrica->get_lock(self::LOCK_RECURSO, self::LOCK_ESPERA);
        if (!$lock) {
            throw new \moodle_exception('erro_auditoria_ocupada', 'local_gestaoacademica');
        }

        $transaction = null;
        try {
            $transaction = $DB->start_delegated_transaction();
            $anterior = self::hash_anterior();
            $timecreated = time();
            // JSON canônico: chaves ordenadas, para o mesmo payload gerar sempre o mesmo hash.
            $json = self::json_canonico($dados);
            $hash = hash('sha256', implode('|', [
                $anterior,
                (string) $userid,
                $action,
                $entity,
                (string) $itemid,
                (string) $timecreated,
                $json,
            ]));

            $id = $DB->insert_record(self::TABELA, (object) [
                'action' => $action,
                'entity' => $entity,
                'itemid' => $itemid,
                'description' => $description,
                'dados' => $json,
                'userid' => $userid,
                'timecreated' => $timecreated,
                'hash' => $hash,
                'hashanterior' => $anterior,
            ]);

            $transaction->allow_commit();
            return (int) $id;
        } catch (\Throwable $e) {
            if ($transaction !== null && $transaction->is_disposed() === false) {
                $transaction->rollback($e);
            }
            throw $e;
        } finally {
            $lock->release();
        }
    }

    /**
     * Entidade única da trilha para um registro de serviço.
     *
     * Os serviços usam nomes curtos ('tipo', 'modalidade', 'vinculo') que existem em
     * mais de uma tabela: tipo de enquete, de competência, de agenda, de
     * publicação e de lista de presença convivem com o mesmo id. Como `listar()`
     * filtra só por entidade e id, gravar o nome curto faz o histórico de um
     * cadastro mostrar linhas de outro. A trilha grava então o nome único da
     * tabela lógica.
     *
     * O drawer de detalhes (`DetalhesDrawer.svelte`) tem o mesmo mapa, em
     * `entidadeDaTrilha()`: um lado não muda sem o outro.
     *
     * Registros antigos continuam com o nome curto — reescrevê-los quebraria a
     * cadeia SHA-256, que inclui `entity` no hash.
     *
     * @param string $dominio área dona do registro (enquete, competencia, ...)
     * @param string $entidade nome usado pelo serviço
     * @return string entidade única gravada na trilha
     */
    public static function entidade(string $dominio, string $entidade): string {
        $mapa = [
            // O tipo da enquete é a **modalidade de fluxo** (tabela `_fluxo_tipo`): a
            // trilha grava `fluxo_tipo` como nas demais modalidades. As linhas
            // antigas continuam com `enquete_tipo` — reescrevê-las quebraria a
            // cadeia SHA-256, que inclui `entity`.
            'enquete' => ['tipo' => 'fluxo_tipo', 'modalidade' => 'enquete_modalidade', 'enquete' => 'enquete'],
            'competencia' => [
                'competencia' => 'competencia',
                'perfil' => 'perfil',
                'funcao_cognitiva' => 'funcao_cognitiva',
            ],
            'programacao' => [
                'agenda' => 'agenda',
                'modalidade' => 'horario_modalidade',
                'programacao' => 'programacao',
            ],
            // A publicação não tem tipo próprio: a modalidade escolhe uma modalidade de fluxo
            // (entidade `fluxo_tipo`) e só a modalidade e a publicação têm trilha aqui.
            'publicacao' => [
                'modalidade' => 'publicacao_modalidade',
                'publicacao' => 'publicacao',
            ],
            'informe' => [
                'tipo' => 'fluxo_tipo',
                'modalidade' => 'informe_modalidade',
                'informe' => 'informe',
            ],
            // O tipo da lista também é uma **modalidade de fluxo**. A etapa Motivo de
            // ausência grava o tempo limite em `_lista_presenca_tipo`.
            'lista_presenca' => [
                'tipo' => 'fluxo_tipo',
                'motivo' => 'lista_presenca_tipo',
                'lista' => 'lista_presenca',
            ],
            // O diário tem modalidade própria; o tipo dele também é uma modalidade
            // de fluxo, e a trilha do registro fica na entidade `diario`.
            'diario' => [
                'tipo' => 'fluxo_tipo',
                'diario' => 'diario',
            ],
            'curriculo' => ['vinculo' => 'curriculo_vinculo'],
            'estrutura' => ['vinculo' => 'estrutura_vinculo'],
        ];
        return $mapa[$dominio][$entidade] ?? $entidade;
    }

    /**
     * Lista o histórico de um registro, do mais recente para o mais antigo.
     *
     * @param string $entity tipo do registro (grupo, setor, enquete...)
     * @param int $itemid id do registro
     * @param int $limite máximo de linhas
     * @return array registros com o nome do usuário resolvido
     */
    public static function listar(string $entity, int $itemid, int $limite = 20): array {
        global $DB;

        $sql = "SELECT a.id, a.action, a.entity, a.itemid, a.description, a.timecreated, a.hash, a.hashanterior,
                       a.userid, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic,
                       u.middlename, u.alternatename
                  FROM {" . self::TABELA . "} a
             LEFT JOIN {user} u ON u.id = a.userid
                 WHERE a.entity = :entity AND a.itemid = :itemid
              ORDER BY a.id DESC";
        $registros = $DB->get_records_sql($sql, ['entity' => $entity, 'itemid' => $itemid], 0, $limite);

        $historico = [];
        foreach ($registros as $registro) {
            $historico[] = [
                'id' => (int) $registro->id,
                'action' => $registro->action,
                'entity' => $registro->entity,
                'itemid' => (int) $registro->itemid,
                'description' => (string) ($registro->description ?? ''),
                'timecreated' => (int) $registro->timecreated,
                'hash' => $registro->hash,
                'hashanterior' => $registro->hashanterior,
                'usuario' => $registro->userid
                    ? fullname($registro)
                    : get_string('usuario_removido', 'local_gestaoacademica'),
            ];
        }
        return $historico;
    }

    /**
     * Hash do último registro da cadeia, ou o elo inicial quando a trilha está vazia.
     *
     * @return string
     */
    private static function hash_anterior(): string {
        global $DB;

        $ultimos = $DB->get_records(self::TABELA, null, 'id DESC', 'id, hash', 0, 1);
        if (!$ultimos) {
            return self::HASH_INICIAL;
        }
        $ultimo = reset($ultimos);
        return (string) $ultimo->hash;
    }

    /**
     * Serializa o payload com as chaves ordenadas, para o hash ser reproduzível.
     *
     * @param array $dados
     * @return string
     */
    private static function json_canonico(array $dados): string {
        self::ordenar($dados);
        $json = json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $json === false ? '{}' : $json;
    }

    /**
     * Ordena as chaves de arrays associativos recursivamente (listas mantêm a ordem).
     *
     * @param array $dados passado por referência
     */
    private static function ordenar(array &$dados): void {
        $associativo = array_keys($dados) !== range(0, count($dados) - 1);
        if ($associativo) {
            ksort($dados);
        }
        foreach ($dados as &$valor) {
            if (is_array($valor)) {
                self::ordenar($valor);
            }
        }
        unset($valor);
    }
}
