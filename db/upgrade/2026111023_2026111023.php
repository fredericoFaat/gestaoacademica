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
 * Campo "Arquivado" nos cadastros da Gestão e do currículo.
 *
 * O mesmo booleano do curso acadêmico (passo 2026111022), com padrão 0 (Não):
 * os registros existentes continuam ativos, então não há dado a migrar. O
 * Livro de notas e o Pré-requisito ficam de fora porque não têm registro
 * próprio (notas por unidade e JSON do vínculo do currículo).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111023) {
    $tabelasarquivado = ['grupo', 'turma', 'subturma', 'setor', 'ocupacao', 'contexto_emprego', 'quadro',
        'especialidade', 'certificacao', 'competencia', 'perfil', 'funcao_cognitiva', 'competencia_modalidade',
        'informe_modalidade', 'legenda', 'agenda', 'docencia', 'metodologia_didatica', 'neuro_atividade',
        'fluxo_tipo', 'enquete_modalidade', 'publicacao_modalidade', 'informe_modalidade_texto',
        'horario_modalidade', 'curriculo_modulo_tipo', 'curriculo_periodo_tipo', 'curriculo_campo',
        'unidade_curricular', 'unidade_curricular_ementa', 'unidade_curricular_elemento',
        'curriculo_avaliacao_tipo', 'curriculo', 'projeto_pedagogico', 'curso_tipo'];
    foreach ($tabelasarquivado as $sufixotabela) {
        $tabelaarquivado = new xmldb_table('local_gestaoacademica_' . $sufixotabela);
        // Ordem dos argumentos (§16): nome, tipo, precisão, unsigned, notnull,
        // sequence, default, previous.
        $campoarquivado = new xmldb_field(
            'arquivado',
            XMLDB_TYPE_INTEGER,
            '1',
            null,
            XMLDB_NOTNULL,
            null,
            '0'
        );
        if (!$dbman->field_exists($tabelaarquivado, $campoarquivado)) {
            $dbman->add_field($tabelaarquivado, $campoarquivado);
        }
    }

    upgrade_plugin_savepoint(true, 2026111023, 'local', 'gestaoacademica');
}
