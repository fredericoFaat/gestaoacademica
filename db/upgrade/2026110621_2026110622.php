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
 * Passo de upgrade do plugin gestaoacademica — versão 2026110622.
 *
 * Acrescenta a descrição opcional aos cadastros de serviços, estrutura, currículo
 * e cursos que ainda não tinham a coluna.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

    if ($oldversion < 2026110622) {
        $tabelas = [
            'local_gestaoacademica_grupo',
            'local_gestaoacademica_turma',
            'local_gestaoacademica_subturma',
            'local_gestaoacademica_quadro',
            'local_gestaoacademica_especialidade',
            'local_gestaoacademica_competencia',
            'local_gestaoacademica_perfil',
            'local_gestaoacademica_informe_modalidade',
            'local_gestaoacademica_legenda',
            'local_gestaoacademica_agenda',
            'local_gestaoacademica_docencia',
            'local_gestaoacademica_certificacao',
            'local_gestaoacademica_metodologia_didatica',
            'local_gestaoacademica_funcao_cognitiva',
            'local_gestaoacademica_curriculo_modulo_tipo',
            'local_gestaoacademica_curriculo_periodo_tipo',
            'local_gestaoacademica_unidade_curricular',
            'local_gestaoacademica_unidade_curricular_ementa',
            'local_gestaoacademica_unidade_curricular_elemento',
            'local_gestaoacademica_curriculo',
            'local_gestaoacademica_curriculo_avaliacao',
            'local_gestaoacademica_curso_tipo',
            'local_gestaoacademica_curriculo_avaliacao_tipo',
            'local_gestaoacademica_projeto_pedagogico',
            'local_gestaoacademica_curso',
        ];
        foreach ($tabelas as $nometabela) {
            $tabela = new \xmldb_table($nometabela);
            // Texto anulável, logo depois do Título: a descrição é opcional e
            // não participa de nenhum índice.
            $campo = new \xmldb_field('description', XMLDB_TYPE_TEXT, null, null, null, null, null, 'title');
            if (!$dbman->field_exists($tabela, $campo)) {
                $dbman->add_field($tabela, $campo);
            }
        }
        upgrade_plugin_savepoint(true, 2026110622, 'local', 'gestaoacademica');
    }
