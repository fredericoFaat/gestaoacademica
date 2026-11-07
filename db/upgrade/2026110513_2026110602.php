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
 * Passos de upgrade do plugin gestaoacademica — versões 2026110513 a 2026110602.
 *
 * O arquivo é incluído dentro de `xmldb_local_gestaoacademica_upgrade()` e usa
 * `$oldversion`, `$DB` e `$dbman` do escopo da função.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

    if ($oldversion < 2026110513) {
        // A competência passa a escolher as modalidades de competência que a
        // descrevem: lista JSON de ids, como as competências do perfil (§16).
        $tabelaCompetencia = new \xmldb_table('local_gestaoacademica_competencia');
        $campoModalidades = new \xmldb_field('modalidadeids', XMLDB_TYPE_TEXT, null, null, null, null, null, 'sigla');
        if (!$dbman->field_exists($tabelaCompetencia, $campoModalidades)) {
            $dbman->add_field($tabelaCompetencia, $campoModalidades);
        }
        upgrade_plugin_savepoint(true, 2026110513, 'local', 'gestaoacademica');
    }
