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
 * Montagem dos apps Svelte nas páginas PHP (AGENTS.md §2 e §5).
 *
 * As páginas nunca montam markup do app: apenas chamam mount() e require_css()
 * antes de $OUTPUT->header(), e imprimem o contêiner com open_panel().
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class shell {
    /**
     * Indica se o bundle da seção já foi compilado.
     *
     * @param string $name nome do bundle (caixas, gestao, relatorios)
     * @return bool
     */
    public static function is_built(string $name): bool {
        global $CFG;
        return file_exists($CFG->dirroot . '/local/gestaoacademica/amd/build/' . $name . '.min.js');
    }

    /**
     * Carrega o CSS compilado do bundle (nunca o theme.css-fonte).
     *
     * @param string $name nome do bundle
     */
    public static function require_css(string $name): void {
        global $PAGE, $CFG;
        $arquivo = $CFG->dirroot . '/local/gestaoacademica/amd/build/' . $name . '.min.css';
        if (!file_exists($arquivo)) {
            return;
        }
        // A URL leva a data do arquivo: o CSS é servido como arquivo estático, sem o
        // `jsrev` do requirejs, e o navegador reaproveitaria a versão antiga depois de
        // um rebuild (a tela nova com o CSS velho).
        $PAGE->requires->css(new \moodle_url('/local/gestaoacademica/amd/build/' . $name . '.min.css',
            ['v' => (int) filemtime($arquivo)]));
    }

    /**
     * Carrega o módulo AMD do bundle e chama init(config).
     *
     * O init é a função exportada pelo bundle; um bundle por seção.
     *
     * @param string $name nome do bundle
     * @param array $config configuração enviada ao init
     */
    public static function mount(string $name, array $config): void {
        global $PAGE;
        // Fuso do site: os dias da programação são gravados como a meia-noite do
        // site, e a tela os formata nele (o navegador pode estar em outro fuso).
        $config['fusoSite'] = \core_date::get_server_timezone();
        $PAGE->requires->js_call_amd('local_gestaoacademica/' . $name, 'init', [$config]);
    }

    /**
     * Imprime o contêiner do painel do app.
     *
     * @param string $containerid id do contêiner
     * @param array $attrs atributos extras (data-*)
     * @return string
     */
    public static function open_panel(string $containerid, array $attrs = []): string {
        // Contêiner neutro da página. Não usar `sys-painel`: essa classe é o
        // drawer fixo do assistente (§12) e prenderia a página no canto esquerdo.
        $html = '<div id="' . s($containerid) . '" class="sys-conteudo"';
        foreach ($attrs as $key => $value) {
            $html .= ' ' . s($key) . '="' . s((string) $value) . '"';
        }
        return $html . '></div>';
    }
}
