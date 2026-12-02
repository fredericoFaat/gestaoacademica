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
 * A situação acadêmica deixa de ser controlada à mão: passa a ser recalculada
 * pelo Diário de aprendizagem sobre os eventos do cronograma de aprendizagem da turma
 * (`situacoes_academicas`). As situações gravadas à mão (inclusive as do curso
 * acadêmico, que saiu) são arquivadas em moodledata/migracao (GA-07),
 * descartadas e substituídas pelo recálculo. A trilha de auditoria não é tocada.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111766) {
    $tabelastatus = 'local_gestaoacademica_historico_status';
    $registros = array_values($DB->get_records($tabelastatus));
    \local_gestaoacademica\local\arquivo_migracao::arquivar_antes_de_descartar(
        [[
            'passo' => '2026111766',
            'tabela' => 'historico_status',
            'registros' => $registros,
            'meta' => ['motivo' => 'situação acadêmica manual substituída pela automática'],
        ]],
        static function () use ($DB, $tabelastatus): void {
            $DB->delete_records($tabelastatus);
        }
    );
    $alteradas = \local_gestaoacademica\local\servicos\situacoes_academicas::recalcular_tudo((int) get_admin()->id);
    mtrace('Situação acadêmica: ' . count($registros) . ' linha(s) manual(is) arquivada(s); '
        . $alteradas . ' situação(ões) recalculada(s) pelo diário.');
    upgrade_plugin_savepoint(true, 2026111766, 'local', 'gestaoacademica');
}
