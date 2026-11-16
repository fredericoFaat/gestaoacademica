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
 * Modalidades de legenda fixas e restritas: Acontecimentos pessoais e
 * Acontecimentos profissionais (tipos `acpessoais` e
 * `acprofissionais`). A categoria já cadastrada com o mesmo título é
 * adotada (recebe o tipo e mantém as legendas); sem ela, a categoria nasce vazia.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111618) {
    \local_gestaoacademica\local\servicos\legendas::garantir_categorias_padrao();
    upgrade_plugin_savepoint(true, 2026111618, 'local', 'gestaoacademica');
}
