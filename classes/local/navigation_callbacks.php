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
    /** Chave do nó no menu principal; page::set_up() a marca como aba ativa. */
    public const CHAVE_MENU = 'gestaoacademica';

    /**
     * Adiciona o item "Gestão acadêmica" ao menu principal.
     *
     * O item é um **link direto para a Caixa** e não tem subitens: a navegação
     * entre as seções é o menu horizontal das páginas (`page::section_menu()`),
     * e repetir as seções como subitens do menu do Moodle duplicava a navegação.
     * A Caixa é de qualquer usuário logado, então o link serve a todos.
     *
     * O item só existe para usuário logado: o hook roda também na sessão
     * anônima e na do convidado, e as páginas exigem login em page::set_up() —
     * sem esta guarda o menu divergia da guarda de rota.
     *
     * @param primary_extend $hook
     */
    public static function add_to_primary_navigation(primary_extend $hook): void {
        // Sem perfil no plugin o item não aparece: as páginas também recusam.
        if (!isloggedin() || isguestuser() || !capabilities::tem_perfil()) {
            return;
        }

        $hook->get_primaryview()->add(
            get_string('pluginname', 'local_gestaoacademica'),
            menu::url(menu::SECTION_CAIXAS),
            \navigation_node::TYPE_CUSTOM,
            null,
            self::CHAVE_MENU
        );
    }
}
