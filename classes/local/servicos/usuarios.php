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
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class usuarios {
    /** Máximo de usuários devolvidos a quem não é gestão (busca escopada). */
    public const LIMITE_ESCOPO = 200;

    /**
     * Busca de usuários para os seletores, sem e-mail.
     *
     * A listagem global de pessoas com e-mail deixava qualquer sessão enumerar a
     * base inteira (GA-03): a consulta agora é escopada para quem não é gestão,
     * aceita termo e página e devolve apenas id e nome. O e-mail saiu do payload
     * porque nenhum seletor precisa dele — só o detalhe de grupo/coorte, e ali
     * apenas para a gestão.
     *
     * @param string $termo trecho do nome (vazio devolve do início)
     * @param int $limite 0 = sem limite (só gestão); escopo tem teto em LIMITE_ESCOPO
     * @param int $pagina página, a partir de 1
     * @param int $userid usuário da sessão (0 usa $USER)
     * @param bool $emgrupo só quem está no snapshot `userids` de algum grupo (Designação)
     * @return array lista de ['id' => int, 'nome' => string]
     */
    public static function buscar(string $termo = '', int $limite = 0, int $pagina = 1, int $userid = 0,
            bool $emgrupo = false): array {
        global $DB, $USER;

        $userid = $userid ?: (int) $USER->id;
        if ($userid <= 0) {
            return [];
        }
        // A permissão é do usuário que pediu a busca, não da sessão: o helper
        // recebe `$userid` e a decisão precisa acompanhar (GA-01/GA-03).
        $gestao = \local_gestaoacademica\local\capabilities::can_for(
            \local_gestaoacademica\local\capabilities::MANAGE,
            $userid
        );
        $condicoes = ['deleted = 0', 'suspended = 0', 'id > 1'];
        $params = [];
        $termo = trim($termo);
        if ($termo !== '') {
            // Só o nome é pesquisável: procurar por e-mail também exporia o dado.
            $partes = array_slice(preg_split('/\s+/u', $termo) ?: [], 0, 2);
            $ou = [];
            foreach ($partes as $indice => $parte) {
                if ($parte === '') {
                    continue;
                }
                // Parâmetro próprio por coluna: o Moodle conta cada ocorrência
                // de placeholder, e reaproveitar o nome quebra a contagem.
                $chavenome = 'nome' . $indice;
                $chavesobrenome = 'sobrenome' . $indice;
                $params[$chavenome] = '%' . $parte . '%';
                $params[$chavesobrenome] = '%' . $parte . '%';
                $ou[] = $DB->sql_like('firstname', ':' . $chavenome, false);
                $ou[] = $DB->sql_like('lastname', ':' . $chavesobrenome, false);
            }
            if ($ou) {
                $condicoes[] = '(' . implode(' OR ', $ou) . ')';
            }
        }
        if (!$gestao) {
            $escopo = self::escopo_ids($userid);
            if (!$escopo) {
                return [];
            }
            [$insql, $paramsescopo] = $DB->get_in_or_equal($escopo, SQL_PARAMS_NAMED, 'escopo');
            $condicoes[] = "id $insql";
            $params += $paramsescopo;
            $limite = $limite > 0 ? min($limite, self::LIMITE_ESCOPO) : self::LIMITE_ESCOPO;
        }
        if ($emgrupo) {
            // A Designação só oferece quem pertence a algum grupo: a união do
            // JSON `userids` de todos os grupos (o snapshot gravado no cadastro).
            $nosgrupos = self::ids_em_grupos();
            if (!$nosgrupos) {
                return [];
            }
            [$insqlgrupo, $paramsgrupo] = $DB->get_in_or_equal($nosgrupos, SQL_PARAMS_NAMED, 'grupo');
            $condicoes[] = "id $insqlgrupo";
            $params += $paramsgrupo;
        }
        $pagina = max(1, $pagina);
        $offset = $limite > 0 ? ($pagina - 1) * $limite : 0;
        $sql = 'SELECT id, firstname, lastname, firstnamephonetic, lastnamephonetic, middlename, alternatename'
            . ' FROM {user} WHERE ' . implode(' AND ', $condicoes)
            . ' ORDER BY firstname, lastname, id';
        $lista = [];
        foreach ($DB->get_records_sql($sql, $params, $offset, $limite) as $u) {
            $lista[] = ['id' => (int) $u->id, 'nome' => fullname($u)];
        }
        return $lista;
    }

    /**
     * Participantes dos grupos cadastrados: a união do JSON `userids` de todos os grupos.
     *
     * É a lista da Designação e do acompanhante do informe sem fluxo (§11).
     *
     * @return int[]
     */
    public static function ids_em_grupos(): array {
        global $DB;
        $nosgrupos = [];
        foreach ($DB->get_fieldset_select('local_gestaoacademica_grupo', 'userids', '1 = 1') as $json) {
            foreach (comum::ids_array($json) as $uid) {
                $nosgrupos[(int) $uid] = true;
            }
        }
        return array_keys($nosgrupos);
    }

    /**
     * Ids de usuários que o usuário pode ver sem gestão: os próprios vínculos.
     *
     * É o escopo autorizado da busca (GA-03): colegas de grupo, turma e subturma,
     * docentes das unidades em que ele tem designação e ele mesmo. Nada de site
     * inteiro para perfil comum.
     *
     * @param int $userid
     * @return int[]
     */
    private static function escopo_ids(int $userid): array {
        global $DB;

        $ids = [$userid];
        $grupos = [];
        foreach ($DB->get_records('local_gestaoacademica_grupo', null, '', 'id, userids') as $grupo) {
            $membros = comum::ids_array(json_decode((string) $grupo->userids, true));
            if (in_array($userid, $membros, true)) {
                $grupos[] = (int) $grupo->id;
                $ids = array_merge($ids, $membros);
            }
        }
        // Índice de participação (GA-11): as turmas do usuário e os colegas saem
        // do índice; a coluna `groupids` (pequena) só resolve as turmas ligadas
        // aos grupos dele.
        $minhasturmas = gestor::turmas_do_usuario($userid);
        $turmas = $minhasturmas;
        foreach ($DB->get_records('local_gestaoacademica_turma', null, '', 'id, groupids') as $turma) {
            if (in_array((int) $turma->id, $minhasturmas, true)) {
                continue;
            }
            if (array_intersect($grupos, comum::ids_array(json_decode((string) $turma->groupids, true)))) {
                $turmas[] = (int) $turma->id;
            }
        }
        $ids = array_merge($ids, gestor::participantes_das_turmas($turmas));
        foreach ($DB->get_records('local_gestaoacademica_subturma', null, '', 'id, userids, turmaids') as $subturma) {
            $membros = comum::ids_array(json_decode((string) $subturma->userids, true));
            $vinculos = comum::ids_array(json_decode((string) $subturma->turmaids, true));
            if (in_array($userid, $membros, true) || array_intersect($turmas, $vinculos)) {
                $ids = array_merge($ids, $membros);
            }
        }
        // Docentes das unidades em que ele tem designação: são as pessoas que ele
        // cita no envio (aviso, lista) e precisa encontrar na busca.
        $minhas = [];
        foreach ($DB->get_records('local_gestaoacademica_docencia', ['userid' => $userid], '', 'id, unidadeids') as $docencia) {
            $minhas = array_merge($minhas, comum::ids_array(json_decode((string) $docencia->unidadeids, true)));
        }
        if ($minhas) {
            foreach ($DB->get_records('local_gestaoacademica_docencia', null, '', 'id, userid, unidadeids') as $docencia) {
                if (array_intersect($minhas, comum::ids_array(json_decode((string) $docencia->unidadeids, true)))) {
                    $ids[] = (int) $docencia->userid;
                }
            }
        }
        $ids = array_values(array_unique(array_filter($ids, static fn($id): bool => (int) $id > 1)));
        return array_map('intval', $ids);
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
     * O e-mail só acompanha o payload com `$comemail` (detalhe de grupo na gestão).
     *
     * @param int[] $cohortids
     * @param bool $comemail inclui o e-mail (só gestão)
     * @return array mapa cohortid => lista de ['id' => int, 'nome' => string, 'email' => string]
     */
    public static function membros_por_coortes(array $cohortids, bool $comemail = false): array {
        global $DB;
        $cohortids = comum::ids_array($cohortids);
        $mapa = array_fill_keys($cohortids, []);
        if (!$cohortids) {
            return $mapa;
        }
        [$insql, $params] = $DB->get_in_or_equal($cohortids, SQL_PARAMS_NAMED);
        $colunaemail = $comemail ? ', u.email' : '';
        $sql = "SELECT cm.cohortid, u.id, u.firstname, u.lastname$colunaemail
                  FROM {cohort_members} cm
                  JOIN {user} u ON u.id = cm.userid
                 WHERE cm.cohortid $insql AND u.deleted = 0
              ORDER BY u.firstname, u.lastname";
        foreach ($DB->get_recordset_sql($sql, $params) as $linha) {
            $item = ['id' => (int) $linha->id, 'nome' => fullname($linha)];
            if ($comemail) {
                $item['email'] = (string) ($linha->email ?? '');
            }
            $mapa[(int) $linha->cohortid][] = $item;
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
     * @param bool $comemail inclui o e-mail (só onde a tela é da gestão)
     * @return array lista de ['id' => int, 'nome' => string, 'email' => string]
     */
    public static function por_ids(array $userids, bool $comemail = false): array {
        global $DB;
        $userids = comum::ids_array($userids);
        if (!$userids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $campos = $comemail ? 'id, firstname, lastname, email' : 'id, firstname, lastname';
        $registros = $DB->get_records_select('user', "id $insql AND deleted = 0", $params, 'firstname, lastname', $campos);
        $lista = [];
        foreach ($registros as $u) {
            $item = ['id' => (int) $u->id, 'nome' => fullname($u)];
            if ($comemail) {
                $item['email'] = (string) ($u->email ?? '');
            }
            $lista[] = $item;
        }
        return $lista;
    }
}
