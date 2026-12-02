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
 * Cronograma de aprendizagem: o serviço novo entra liberado para o discente.
 *
 * O plano não tem tabela (é a leitura dos vínculos de curso das turmas do
 * discente). Só a matriz de Autorizações muda: a linha já gravada do perfil
 * discente não conhecia a chave `plano` e esconderia o atalho; ela ganha a
 * chave, como o padrão do perfil (`autorizacoes::PADRAO`). As demais linhas
 * ficam como estão — a gestão libera o plano a outros perfis na tela.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111676) {
    $tabela = 'local_gestaoacademica_autorizacao';
    if ($dbman->table_exists(new xmldb_table($tabela))) {
        foreach ($DB->get_records($tabela, ['perfil' => 'discente'], 'id', 'id, botoes') as $registro) {
            $botoes = json_decode((string) $registro->botoes, true);
            $botoes = is_array($botoes) ? array_values(array_map('strval', $botoes)) : [];
            if (in_array('plano', $botoes, true)) {
                continue;
            }
            $botoes[] = 'plano';
            $DB->set_field($tabela, 'botoes', json_encode($botoes), ['id' => $registro->id]);
        }
    }
    upgrade_plugin_savepoint(true, 2026111676, 'local', 'gestaoacademica');
}
