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
 * Instalação: cria as modalidades de legenda de sistema.
 *
 * A instalação nova recebe as categorias **Motivos de ausência** e **Fatos
 * observados**, que a lista de presença e o diário de instrução usam para
 * escolher as legendas.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Executa a instalação do plugin.
 */
function xmldb_local_gestaoacademica_install() {
    \local_gestaoacademica\local\servicos\legendas::garantir_categorias_padrao();
}
