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
        // A Caixa é de qualquer usuário logado: cada um vê só a própria caixa.
        // Análise e Arquivo também abrem para quem é responsável por uma tarefa
        // do tipo, sem exigir view.
        if ($section === menu::SECTION_ANALISES) {
            if (!capabilities::can_view() && !capabilities::can_analyse()) {
                capabilities::require_view();
            }
        } else if ($section === menu::SECTION_ARQUIVO) {
            if (!capabilities::can_view() && !capabilities::can_archive()) {
                capabilities::require_view();
            }
        } else if ($section !== menu::SECTION_CAIXAS) {
            capabilities::require_view();
        }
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
        // Analistas e arquivistas de qualquer tipo também entram na home, mesmo
        // sem a capability view.
        if (!capabilities::can_view() && !capabilities::can_analyse() && !capabilities::can_archive()) {
            capabilities::require_view();
        }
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
     * Atalho quadrado de um cartão da página principal.
     *
     * Usa o mesmo tile das seções (`.sys-btn-quadrado-rotulo`, ícone acima e
     * rótulo abaixo) dentro do `.sys-card-atalho .gs-atalhos`, centralizado, com
     * o mesmo nome de ação que o atalho tem dentro da seção.
     *
     * @param string $section seção (menu::SECTION_*)
     * @return string
     */
    public static function home_shortcut(string $section): string {
        return '<div class="sys-card-atalho gs-atalhos">'
            . '<a class="sys-btn sys-btn-quadrado-rotulo" href="' . s(menu::url($section)->out(false)) . '">'
            . self::home_icon($section)
            . '<span>' . s(get_string('atalho_' . $section, 'local_gestaoacademica')) . '</span>'
            . '</a></div>';
    }

    /**
     * Ícone do atalho da página principal, no mesmo traço das seções.
     *
     * @param string $section seção (menu::SECTION_*)
     * @return string SVG inline
     */
    private static function home_icon(string $section): string {
        $caminhos = [
            menu::SECTION_CAIXAS => '<polyline points="22 12 16 12 14 15 10 15 8 12 2 12" />'
                . '<path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z" />',
            menu::SECTION_GESTAOSERVICOS => '<rect width="7" height="7" x="3" y="3" rx="1" />'
                . '<rect width="7" height="7" x="14" y="3" rx="1" />'
                . '<rect width="7" height="7" x="14" y="14" rx="1" />'
                . '<rect width="7" height="7" x="3" y="14" rx="1" />',
            menu::SECTION_GESTAOPEDAGOGICA => '<path d="M21.42 10.922a1 1 0 0 0-.019-1.838L12.83 5.18a2 2 0 0 0-1.66 0L2.6 9.08a1 1 0 0 0 0 1.832l8.57 3.908a2 2 0 0 0 1.66 0z" />'
                . '<path d="M22 10v6" /><path d="M6 12.5V16a6 3 0 0 0 12 0v-3.5" />',
            menu::SECTION_CORPODOCENTE => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />'
                . '<circle cx="9" cy="7" r="4" /><path d="M22 21v-2a4 4 0 0 0-3-3.87" />'
                . '<path d="M16 3.13a4 4 0 0 1 0 7.75" />',
            menu::SECTION_ANALISES => '<path d="M5 21v-6" /><path d="M12 21V3" /><path d="M19 21V9" />',
            menu::SECTION_ARQUIVO => '<rect width="20" height="5" x="2" y="3" rx="1" />'
                . '<path d="M4 8v11a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8" /><path d="M10 12h4" />',
            menu::SECTION_RELATORIOS => '<path d="M6 22a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h8a2.4 2.4 0 0 1 1.704.706l3.588 3.588A2.4 2.4 0 0 1 20 8v12a2 2 0 0 1-2 2z" />'
                . '<path d="M14 2v5a1 1 0 0 0 1 1h5" /><path d="M10 9H8" />'
                . '<path d="M16 13H8" /><path d="M16 17H8" />',
        ];
        return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none"'
            . ' stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">'
            . ($caminhos[$section] ?? '') . '</svg>';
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
