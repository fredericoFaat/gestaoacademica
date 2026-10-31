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
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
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
        // O Relatório também abre para quem é responsável por uma análise ou
        // arquivamento, sem exigir view: as duas telas ficam nele.
        if ($section === menu::SECTION_RELATORIOS) {
            if (!capabilities::can_view() && !capabilities::can_analyse() && !capabilities::can_archive()) {
                capabilities::require_view();
            }
        } else if ($section !== menu::SECTION_CAIXAS && $section !== menu::SECTION_GESTAO) {
            // A Gestão também abre para qualquer usuário logado: sem view, a tela
            // mostra só a seção Acesso dos cinco fluxos de envio.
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
     * Cabeçalho do kit de uma seção (h1 + parágrafo de apoio).
     *
     * @param string $section seção
     * @return string
     */
    public static function heading(string $section): string {
        return self::faixa(menu::label($section), menu::description($section));
    }

    /**
     * Menu horizontal das seções: uma entrada por seção, com a atual marcada.
     *
     * Cada item leva direto à página respectiva, com a URL de `menu::url()`, e
     * a seção pedida recebe `aria-current="page"`. São links para as páginas,
     * não abas: trocar de seção recarrega a página da seção.
     *
     * @param string $section seção ativa (menu::SECTION_*)
     * @return string
     */
    public static function section_menu(string $section): string {
        $html = '<nav class="gs-home-menu" aria-label="'
            . s(get_string('home_menu', 'local_gestaoacademica')) . '">';
        foreach (menu::sections() as $item) {
            $ativo = $item === $section;
            $html .= '<a class="gs-home-menu-item' . ($ativo ? ' gs-home-menu-ativo' : '') . '"'
                . ' href="' . s(menu::url($item)->out(false)) . '"'
                . ($ativo ? ' aria-current="page"' : '') . '>'
                . s(self::home_menu_label($item)) . '</a>';
        }
        return $html . '</nav>';
    }

    /**
     * Rótulo do item do menu de seções: o Relatório aparece no plural.
     *
     * @param string $section seção (menu::SECTION_*)
     * @return string
     */
    private static function home_menu_label(string $section): string {
        if ($section === menu::SECTION_RELATORIOS) {
            return get_string('home_menu_relatorios', 'local_gestaoacademica');
        }
        return menu::label($section);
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
