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
        // Sem perfil (gestor, designação em vigor ou turma vinculada) o usuário
        // não mexe no plugin: nem a Caixa abre (§15).
        capabilities::require_perfil();
        // O discente (só esse perfil) não acessa os relatórios (§15).
        if ($section === menu::SECTION_RELATORIOS && !capabilities::pode_relatorios()) {
            throw new \moodle_exception('erro_sem_relatorios', 'local_gestaoacademica');
        }
        // A Caixa é de qualquer usuário logado: cada um vê só a própria caixa.
        // A Gestão abre para qualquer usuário logado (sem view, só a seção
        // Acesso dos fluxos de envio) e o Relatório também: sem gestão e sem
        // designação, a página mostra só o Relatório discente e o
        // Explorador de competências (§15). As demais seções exigem view.
        if (
            $section !== menu::SECTION_CAIXAS
                && $section !== menu::SECTION_GESTAO
                && $section !== menu::SECTION_RELATORIOS
        ) {
            capabilities::require_view();
        }
        $PAGE->set_context(\context_system::instance());
        $PAGE->set_url(menu::url($section));
        $PAGE->set_title(menu::label($section));
        $PAGE->set_heading(menu::label($section));
        $PAGE->set_pagelayout('standard');
        // O item "Gestão acadêmica" do menu principal aponta só para a Caixa:
        // em Gestão e Relatório nenhum nó casa com a URL e o core marcava
        // "Página inicial" como ativo (fallback de primary::set_active_node()).
        // A chave é a do nó criado em navigation_callbacks.
        $PAGE->set_primary_active_tab(navigation_callbacks::CHAVE_MENU);
        $PAGE->requires->css(new \moodle_url('/local/gestaoacademica/styles/page.css'));
    }

    /**
     * Cabeçalho do kit de uma seção: somente o h1.
     *
     * O parágrafo de apoio saiu de todos os cabeçalhos (§6): a faixa mostra
     * apenas o título da seção.
     *
     * @param string $section seção
     * @return string
     */
    public static function heading(string $section): string {
        return '<header class="sys-page-heading sys-faixa-escura">'
            . '<h1>' . s(menu::label($section)) . '</h1>'
            . '</header>';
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
            // Sem acesso aos relatórios (o discente), o item some do menu.
            if ($item === menu::SECTION_RELATORIOS && !capabilities::pode_relatorios()) {
                continue;
            }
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
}
