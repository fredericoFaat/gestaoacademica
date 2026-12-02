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
 * Situação acadêmica automática: o evento reprogramado pela lista de presença conta
 * na unidade reprogramada e a ementa/conteúdo divergente do diário do discente conta
 * no lugar do cronograma de aprendizagem da turma. Recalcula todas as situações com a regra nova (a tabela
 * é derivada do diário; nada manual é perdido).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111767) {
    $alteradas = \local_gestaoacademica\local\servicos\situacoes_academicas::recalcular_tudo((int) get_admin()->id);
    mtrace('Situação acadêmica: ' . $alteradas . ' situação(ões) recalculada(s) (reprogramação e divergência).');
    upgrade_plugin_savepoint(true, 2026111767, 'local', 'gestaoacademica');
}
