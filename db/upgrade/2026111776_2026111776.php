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
 * O cadastro de **atividades especializadas** saiu do plugin.
 *
 * A seleção de quizzes e lessons por unidade didática (e a área que ela declarava)
 * não tem mais tela, serviço, API, CSV nem entrada no Dashboard. A tabela
 * `local_gestaoacademica_neuro_atividade` é arquivada em moodledata/migracao
 * (GA-07) e descartada, e a chave `itens` sai das linhas gravadas da matriz de
 * Autorizações (o classificador de itens avaliativos segue com a chave
 * `classificador`). A trilha de auditoria não é tocada (cadeia HMAC).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111776) {
    // 1) Atividades especializadas: arquivadas antes de descartar (GA-07).
    $tabela = new xmldb_table('local_gestaoacademica_neuro_atividade');
    if ($dbman->table_exists($tabela)) {
        $registros = array_values($DB->get_records('local_gestaoacademica_neuro_atividade', null, 'id ASC'));
        \local_gestaoacademica\local\arquivo_migracao::arquivar_antes_de_descartar(
            [[
                'passo' => '2026111776',
                'tabela' => 'local_gestaoacademica_neuro_atividade',
                'registros' => $registros,
                'meta' => ['motivo' => 'Cadastro de atividades especializadas removido'],
            ]],
            static function () use ($DB, $dbman, $tabela): void {
                $DB->delete_records('local_gestaoacademica_neuro_atividade');
                $dbman->drop_table($tabela);
            }
        );
        mtrace('  Atividades especializadas: ' . count($registros)
            . ' registro(s) arquivado(s) e descartado(s); tabela removida.');
    }

    // 2) A chave `itens` sai da matriz de Autorizações (a do classificador continua).
    foreach ($DB->get_records('local_gestaoacademica_autorizacao', null, 'id', 'id, botoes') as $registro) {
        $botoes = json_decode((string) $registro->botoes, true);
        if (is_array($botoes) && in_array('itens', $botoes, true)) {
            $botoes = array_values(array_filter($botoes, static fn($chave): bool => $chave !== 'itens'));
            $DB->set_field('local_gestaoacademica_autorizacao', 'botoes', json_encode($botoes), ['id' => $registro->id]);
        }
    }

    upgrade_plugin_savepoint(true, 2026111776, 'local', 'gestaoacademica');
}
