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
 * Move `avaliacaoid` de `_programacao_evento` para `_plano_evento`: a seleção
 * da avaliação passa a ser feita na Edição do cronograma de aprendizagem.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111839) {
    $plano = new xmldb_table('local_gestaoacademica_plano_evento');
    $campo = new xmldb_field('avaliacaoid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'conteudoids');
    if (!$dbman->field_exists($plano, $campo)) {
        $dbman->add_field($plano, $campo);
    }
    $indice = new xmldb_index('avaliacaoid', XMLDB_INDEX_NOTUNIQUE, ['avaliacaoid']);
    if (!$dbman->index_exists($plano, $indice)) {
        $dbman->add_index($plano, $indice);
    }

    $evento = new xmldb_table('local_gestaoacademica_programacao_evento');
    $campoantigo = new xmldb_field('avaliacaoid');
    if ($dbman->field_exists($evento, $campoantigo)) {
        // Preserva vínculos já gravados antes de remover a coluna do evento.
        $pendentes = $DB->get_records_select(
            'local_gestaoacademica_programacao_evento',
            'avaliacaoid > 0',
            null,
            '',
            'id, avaliacaoid'
        );
        foreach ($pendentes as $ev) {
            $DB->set_field(
                'local_gestaoacademica_plano_evento',
                'avaliacaoid',
                (int) $ev->avaliacaoid,
                ['eventoid' => (int) $ev->id, 'avaliacaoid' => 0]
            );
        }
        $indiceantigo = new xmldb_index('avaliacaoid', XMLDB_INDEX_NOTUNIQUE, ['avaliacaoid']);
        if ($dbman->index_exists($evento, $indiceantigo)) {
            $dbman->drop_index($evento, $indiceantigo);
        }
        $dbman->drop_field($evento, $campoantigo);
    }

    upgrade_plugin_savepoint(true, 2026111839, 'local', 'gestaoacademica');
}
