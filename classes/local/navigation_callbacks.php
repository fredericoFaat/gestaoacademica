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

namespace local_gestaoacademica\local;

use core\hook\navigation\primary_extend;

/**
 * Callbacks de navegação do plugin gestaoacademica.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class navigation_callbacks {
    /**
     * Adiciona o item "Gestão acadêmica" ao menu principal.
     *
     * Quem não tem a capability view vê a Caixa, que é de qualquer usuário
     * logado, e o Relatório quando é responsável por uma tarefa de análise ou de
     * arquivamento em qualquer tipo — as duas telas moram lá.
     *
     * O item só existe para usuário logado: o hook roda também na sessão
     * anônima e na do convidado, e as páginas exigem login em page::set_up()/
     * set_up_home() — sem esta guarda o menu divergia da guarda de rota.
     *
     * @param primary_extend $hook
     */
    public static function add_to_primary_navigation(primary_extend $hook): void {
        if (!isloggedin() || isguestuser()) {
            return;
        }

        $podever = capabilities::can_view();
        $podetarefa = capabilities::can_analyse() || capabilities::can_archive();

        $root = $hook->get_primaryview()->add(
            get_string('pluginname', 'local_gestaoacademica'),
            menu::home_url(),
            \navigation_node::TYPE_CUSTOM,
            null,
            'gestaoacademica'
        );

        foreach (menu::sections() as $section) {
            $liberada = $section === menu::SECTION_CAIXAS
                || $section === menu::SECTION_GESTAO
                || ($section === menu::SECTION_RELATORIOS && $podetarefa);
            if (!$podever && !$liberada) {
                continue;
            }
            $root->add(
                menu::label($section),
                menu::url($section),
                \navigation_node::TYPE_CUSTOM,
                null,
                'gestaoacademica-' . $section
            );
        }
    }
}
