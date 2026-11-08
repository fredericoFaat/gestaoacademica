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

/**
 * Passo de upgrade do plugin gestaoacademica — versão 2026110624.
 *
 * Garante a descrição opcional em setor, ocupação e contexto ocupacional.
 * O passo anterior (2026110623) atualizou a versão sem ser incluído no
 * encadeamento de db/upgrade.php; este passo aplica a mesma estrutura para as
 * instalações que já passaram por aquela versão.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026110624) {
    $tabelas = [
        'local_gestaoacademica_setor',
        'local_gestaoacademica_ocupacao',
        'local_gestaoacademica_contexto_emprego',
    ];
    foreach ($tabelas as $nometabela) {
        $tabela = new \xmldb_table($nometabela);
        // Texto anulável, logo depois do Título: a descrição é opcional e
        // não participa de nenhum índice.
        $campo = new \xmldb_field('description', XMLDB_TYPE_TEXT, null, null, null, null, null, 'title');
        if (!$dbman->field_exists($tabela, $campo)) {
            $dbman->add_field($tabela, $campo);
        }
    }
    upgrade_plugin_savepoint(true, 2026110624, 'local', 'gestaoacademica');
}
