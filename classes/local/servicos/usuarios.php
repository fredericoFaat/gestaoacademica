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
 * Consulta de usuários e coortes do Moodle (AGENTS.md §13 e §16).
 *
 * Guarda só ids e nomes: nenhum dado pessoal é copiado para as tabelas do plugin.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class usuarios {
    /**
     * Usuários ativos do Moodle, ordenados por nome (para o dropdown).
     *
     * @return array lista de ['id' => int, 'nome' => string, 'email' => string]
     */
    public static function listar(): array {
        global $DB;
        $registros = $DB->get_records_select('user', 'deleted = 0 AND suspended = 0 AND id > 1', [], 'firstname, lastname',
            'id, firstname, lastname, email');
        $lista = [];
        foreach ($registros as $u) {
            $lista[] = [
                'id' => (int) $u->id,
                'nome' => fullname($u),
                'email' => (string) $u->email,
            ];
        }
        return $lista;
    }

    /**
     * Coortes do sistema (para o dropdown de coortes).
     *
     * @return array lista de ['id' => int, 'nome' => string, 'idnumber' => string]
     */
    public static function coortes(): array {
        global $DB;
        $registros = $DB->get_records('cohort', null, 'name', 'id, name, idnumber');
        $lista = [];
        foreach ($registros as $c) {
            $lista[] = [
                'id' => (int) $c->id,
                'nome' => (string) $c->name,
                'idnumber' => (string) $c->idnumber,
            ];
        }
        return $lista;
    }

    /**
     * Membros de várias coortes em uma única consulta, agrupados por coorte (AGENTS.md §12).
     *
     * Não faz uma consulta por coorte: um recordset em cohort_members + user, ordenado por nome.
     *
     * @param int[] $cohortids
     * @return array mapa cohortid => lista de ['id' => int, 'nome' => string, 'email' => string]
     */
    public static function membros_por_coortes(array $cohortids): array {
        global $DB;
        $cohortids = array_values(array_unique(array_filter(array_map('intval', $cohortids), static fn(int $id): bool => $id > 0)));
        $mapa = array_fill_keys($cohortids, []);
        if (!$cohortids) {
            return $mapa;
        }
        [$insql, $params] = $DB->get_in_or_equal($cohortids, SQL_PARAMS_NAMED);
        $sql = "SELECT cm.cohortid, u.id, u.firstname, u.lastname, u.email
                  FROM {cohort_members} cm
                  JOIN {user} u ON u.id = cm.userid
                 WHERE cm.cohortid $insql AND u.deleted = 0
              ORDER BY u.firstname, u.lastname";
        foreach ($DB->get_recordset_sql($sql, $params) as $linha) {
            $mapa[(int) $linha->cohortid][] = [
                'id' => (int) $linha->id,
                'nome' => fullname($linha),
                'email' => (string) $linha->email,
            ];
        }
        return $mapa;
    }

    /**
     * Nomes completos por id, em uma única consulta.
     *
     * A resolução do nome era repetida em cada serviço (tarefas, relatórios,
     * caixas) com a mesma lista de campos de `fullname()`. A implementação única
     * garante que histórico, mapas de fluxo e listas mostrem o mesmo nome —
     * inclusive para usuário excluído mas ainda não depurado, que mantém o nome
     * (quem decide o que exibir para usuário removido é a tela).
     *
     * @param int[] $userids
     * @return array<int, string> id => nome completo; id inexistente fica fora
     */
    public static function nomes_por_ids(array $userids): array {
        global $DB;
        $ids = comum::ids_array($userids);
        if (!$ids) {
            return [];
        }
        $campos = 'id, firstname, lastname, firstnamephonetic, lastnamephonetic, middlename, alternatename';
        $nomes = [];
        foreach ($DB->get_records_list('user', 'id', $ids, '', $campos) as $usuario) {
            $nomes[(int) $usuario->id] = fullname($usuario);
        }
        return $nomes;
    }

    /**
     * Nome e e-mail de um conjunto de usuários, em uma única consulta, ordenado por nome.
     *
     * @param int[] $userids
     * @return array lista de ['id' => int, 'nome' => string, 'email' => string]
     */
    public static function por_ids(array $userids): array {
        global $DB;
        $userids = array_values(array_unique(array_filter(array_map('intval', $userids), static fn(int $id): bool => $id > 0)));
        if (!$userids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $registros = $DB->get_records_select('user', "id $insql AND deleted = 0", $params, 'firstname, lastname',
            'id, firstname, lastname, email');
        $lista = [];
        foreach ($registros as $u) {
            $lista[] = ['id' => (int) $u->id, 'nome' => fullname($u), 'email' => (string) $u->email];
        }
        return $lista;
    }
}
