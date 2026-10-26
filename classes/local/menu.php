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
 * Fonte única das seções, URLs e rótulos do plugin gestaoacademica.
 *
 * Nenhum link de seção deve ser montado fora desta classe.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class menu {
    /** Seção Caixas. */
    public const SECTION_CAIXAS = 'caixas';
    /** Seção Arquivo. */
    public const SECTION_ARQUIVO = 'arquivo';
    /** Seção Gestão de serviços. */
    public const SECTION_GESTAOSERVICOS = 'gestaoservicos';
    /** Seção Gestão curricular: unidades, currículo e cursos. */
    public const SECTION_GESTAOPEDAGOGICA = 'gestaopedagogica';
    /** Seção Corpo docente: classificador de itens avaliativos. */
    public const SECTION_CORPODOCENTE = 'corpodocente';
    /** Seção Relatório. */
    public const SECTION_RELATORIOS = 'relatorios';
    /** Seção Análise: enquetes enviadas para análise (respondidas), em drawer. */
    public const SECTION_ANALISES = 'analises';

    /**
     * Nome do arquivo de página quando difere da chave da seção.
     *
     * As seções `analises`, `relatorios` e `gestaopedagogica` mantêm a chave
     * interna (strings, bundle e configuração) e expõem as páginas
     * `analise.php`, `relatorio.php` e `gestaocuricular.php` na URL.
     *
     * @var array<string, string>
     */
    private const PAGE_SLUGS = [
        self::SECTION_ANALISES => 'analise',
        self::SECTION_RELATORIOS => 'relatorio',
        self::SECTION_GESTAOPEDAGOGICA => 'gestaocuricular',
    ];

    /**
     * Lista de seções na ordem do menu.
     *
     * @return string[]
     */
    public static function sections(): array {
        return [
            self::SECTION_CAIXAS,
            self::SECTION_GESTAOSERVICOS,
            self::SECTION_GESTAOPEDAGOGICA,
            self::SECTION_CORPODOCENTE,
            self::SECTION_ANALISES,
            self::SECTION_ARQUIVO,
            self::SECTION_RELATORIOS,
        ];
    }

    /**
     * URL da página principal do plugin.
     *
     * @return \moodle_url
     */
    public static function home_url(): \moodle_url {
        return new \moodle_url('/local/gestaoacademica/index.php');
    }

    /**
     * Nome do arquivo de página de uma seção.
     *
     * @param string $section
     * @return string
     */
    public static function page_slug(string $section): string {
        return self::PAGE_SLUGS[$section] ?? $section;
    }

    /**
     * URL de uma seção.
     *
     * @param string $section
     * @return \moodle_url
     */
    public static function url(string $section): \moodle_url {
        if (!in_array($section, self::sections(), true)) {
            throw new \moodle_exception('invalidsection', 'local_gestaoacademica');
        }
        return new \moodle_url('/local/gestaoacademica/' . self::page_slug($section) . '.php');
    }

    /**
     * Rótulo de uma seção.
     *
     * @param string $section
     * @return string
     */
    public static function label(string $section): string {
        return get_string('sec_' . $section, 'local_gestaoacademica');
    }

    /**
     * Descrição de uma seção.
     *
     * @param string $section
     * @return string
     */
    public static function description(string $section): string {
        return get_string('sec_' . $section . '_desc', 'local_gestaoacademica');
    }
}
