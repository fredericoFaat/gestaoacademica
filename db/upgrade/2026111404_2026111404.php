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
 * Remoção do serviço de ficha de acompanhamento e do cadastro de modalidade.
 *
 * O serviço e o cadastro saíram do plugin: as tabelas `_ficha` e
 * `_ficha_modalidade` não têm mais telas, API nem entidade de auditoria. O
 * upgrade arquiva o que existir em moodledata (AGENTS.md §16, GA-07) e só
 * então apaga as tabelas; se o arquivo não puder ser gravado e lido de volta,
 * a exceção aborta o upgrade e nada é removido.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111404) {
    global $DB;

    $dbman = $DB->get_manager();
    $origens = [];
    foreach (['local_gestaoacademica_ficha', 'local_gestaoacademica_ficha_modalidade'] as $tabela) {
        if ($dbman->table_exists(new xmldb_table($tabela))) {
            $origens[$tabela] = array_values($DB->get_records($tabela, null, 'id ASC'));
        }
    }

    if ($origens) {
        $arquivos = [];
        foreach ($origens as $tabela => $registros) {
            $arquivos[] = [
                'passo' => '2026111404',
                'tabela' => $tabela,
                'registros' => $registros,
                'meta' => ['motivo' => 'Serviço de ficha de acompanhamento removido do plugin'],
            ];
        }
        // O drop só acontece depois de todos os arquivos passarem na conferência.
        \local_gestaoacademica\local\arquivo_migracao::arquivar_antes_de_descartar(
            $arquivos,
            static function () use ($dbman, $origens): void {
                foreach (array_keys($origens) as $tabela) {
                    $dbman->drop_table(new xmldb_table($tabela), true, true);
                }
            }
        );
    }

    upgrade_plugin_savepoint(true, 2026111404, 'local', 'gestaoacademica');
}
