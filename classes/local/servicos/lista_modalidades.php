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

namespace local_gestaoacademica\local\servicos;

/**
 * Modalidade de lista de presença (§16): fluxo, check-list e perfis herdados pela lista.
 *
 * O cadastro e as regras são os de `modalidades_registro`.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lista_modalidades extends modalidades_registro {
    public const TABELA_MODALIDADE = 'local_gestaoacademica_lista_modalidade';
    public const PREFIXO_MODALIDADE = 'Modalidade_de_lista_de_presença_';
    public const MODALIDADE_FLUXO = listas_presenca::MODALIDADE;
    public const ERRO_TIPO_OBRIGATORIO = 'erro_lista_presenca_tipo_obrigatorio';
    public const ERRO_TIPO_INVALIDO = 'erro_lista_presenca_tipo_invalido';
    public const ERRO_EM_USO = 'erro_modalidade_lista_em_uso';
}
