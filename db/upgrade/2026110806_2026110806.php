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
 * Currículo e perfil por competências no projeto pedagógico.
 *
 * O vínculo do curso passa a herdar essas escolhas do projeto: as colunas são
 * adicionadas ao projeto e preenchidas, quando possível, a partir do primeiro
 * vínculo do curso de cada projeto. Nenhum vínculo ou coluna é apagado.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026110806) {
    $tabelaprojeto = new xmldb_table('local_gestaoacademica_projeto_pedagogico');

    $campocurriculo = new xmldb_field(
        'curriculoid',
        XMLDB_TYPE_INTEGER,
        '10',
        null,
        XMLDB_NOTNULL,
        null,
        '0',
        'sigla'
    );
    if (!$dbman->field_exists($tabelaprojeto, $campocurriculo)) {
        $dbman->add_field($tabelaprojeto, $campocurriculo);
    }

    $campoperfil = new xmldb_field(
        'perfilid',
        XMLDB_TYPE_INTEGER,
        '10',
        null,
        XMLDB_NOTNULL,
        null,
        '0',
        'curriculoid'
    );
    if (!$dbman->field_exists($tabelaprojeto, $campoperfil)) {
        $dbman->add_field($tabelaprojeto, $campoperfil);
    }

    // Backfill sem apagar nada: cada projeto assume o currículo e o perfil do
    // primeiro vínculo do curso que já o usava. Projeto sem vínculo fica com 0
    // e pede a escolha na próxima edição.
    $projetos = $DB->get_records('local_gestaoacademica_projeto_pedagogico', null, 'id ASC', 'id');
    foreach ($projetos as $projeto) {
        $vinculos = $DB->get_records(
            'local_gestaoacademica_curso_vinculo',
            ['projetoid' => $projeto->id],
            'id ASC',
            'id, curriculoid, perfilid',
            0,
            1
        );
        $vinculo = reset($vinculos);
        if ($vinculo) {
            $DB->set_field(
                'local_gestaoacademica_projeto_pedagogico',
                'curriculoid',
                (int) $vinculo->curriculoid,
                ['id' => $projeto->id]
            );
            $DB->set_field(
                'local_gestaoacademica_projeto_pedagogico',
                'perfilid',
                (int) $vinculo->perfilid,
                ['id' => $projeto->id]
            );
        }
    }

    upgrade_plugin_savepoint(true, 2026110806, 'local', 'gestaoacademica');
}
