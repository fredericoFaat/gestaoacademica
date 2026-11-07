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
 * Ponto de entrada da API AJAX do plugin gestaoacademica (AGENTS.md §14).
 *
 * O contrato HTTP, o mapa de capabilities e o despacho por domínio ficam em
 * `classes/local/api/roteador.php`. Este arquivo só prepara o Moodle e entrega
 * a requisição ao roteador.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);

require_once(__DIR__ . '/../../../config.php');
// Anexo do informe e importação do ODT usam a filelib (rascunhos e área de
// arquivos); o setup.php só a carrega em alguns requests.
require_once($CFG->libdir . '/filelib.php');

\local_gestaoacademica\local\api\roteador::executar();
