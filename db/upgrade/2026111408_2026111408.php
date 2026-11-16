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
 * Perfis que veem as modalidades de enquete e de aviso na escolha.
 *
 * As duas modalidades passam a escolher para quais perfis aparecem no
 * formulário do envio, como a modalidade de informe (passo 2026111407). A
 * coluna é aditiva e nasce vazia em todas as modalidades existentes, que
 * continuam aparecendo para todos os perfis.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111408) {
    $dbman = $DB->get_manager();

    $tabelas = [
        'local_gestaoacademica_enquete_modalidade',
        'local_gestaoacademica_publicacao_modalidade',
    ];
    foreach ($tabelas as $nometabela) {
        $tabela = new xmldb_table($nometabela);
        $campo = new xmldb_field('perfis', XMLDB_TYPE_TEXT, null, null, null, null, null, 'tipoid');
        if (!$dbman->field_exists($tabela, $campo)) {
            $dbman->add_field($tabela, $campo);
        }
    }

    upgrade_plugin_savepoint(true, 2026111408, 'local', 'gestaoacademica');
}
