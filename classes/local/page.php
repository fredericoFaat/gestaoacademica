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

/**
 * Configuração das páginas do plugin e cabeçalho do kit (AGENTS.md §5).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class page {
    /**
     * Configura uma página de seção: login, capability, URL, título e CSS da página.
     *
     * @param string $section seção (menu::SECTION_*)
     */
    public static function set_up(string $section): void {
        global $PAGE;
        require_login();
        capabilities::require_view();
        $PAGE->set_context(\context_system::instance());
        $PAGE->set_url(menu::url($section));
        $PAGE->set_title(menu::label($section));
        $PAGE->set_heading(menu::label($section));
        $PAGE->set_pagelayout('standard');
        $PAGE->requires->css(new \moodle_url('/local/gestaoacademica/styles/page.css'));
    }

    /**
     * Configura a página principal do plugin.
     */
    public static function set_up_home(): void {
        global $PAGE;
        require_login();
        capabilities::require_view();
        $PAGE->set_context(\context_system::instance());
        $PAGE->set_url(menu::home_url());
        $PAGE->set_title(get_string('pluginname', 'local_gestaoacademica'));
        $PAGE->set_heading(get_string('pluginname', 'local_gestaoacademica'));
        $PAGE->set_pagelayout('standard');
        $PAGE->requires->css(new \moodle_url('/local/gestaoacademica/styles/page.css'));
    }

    /**
     * Cabeçalho do kit de uma seção (h1 + parágrafo de apoio).
     *
     * @param string $section seção
     * @return string
     */
    public static function heading(string $section): string {
        return self::faixa(menu::label($section), menu::description($section));
    }

    /**
     * Cabeçalho do kit da página principal.
     *
     * @return string
     */
    public static function home_heading(): string {
        return self::faixa(
            get_string('pluginname', 'local_gestaoacademica'),
            get_string('home', 'local_gestaoacademica')
        );
    }

    /**
     * Monta a faixa escura do cabeçalho, com h1 antes do parágrafo.
     *
     * @param string $titulo
     * @param string $apoio
     * @return string
     */
    private static function faixa(string $titulo, string $apoio): string {
        return '<header class="sys-page-heading sys-faixa-escura">'
            . '<h1>' . s($titulo) . '</h1>'
            . '<p class="sys-muted">' . s($apoio) . '</p>'
            . '</header>';
    }
}
