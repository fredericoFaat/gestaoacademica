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
 * Avaliados por pergunta: o usuário avaliado passa a ser metadado da pergunta
 * Likert 5 da modalidade de formulário (`avaliadoids` na pergunta, copiado no
 * snapshot do formulário enviado), como a relação com a característica social.
 * A escolha de turma e avaliados no envio sai, com as colunas
 * `_enquete.avaliadoturmaid`/`avaliadoids` e `_resposta.avaliadoid` (uma linha de
 * resposta por destinatário volta a valer). O que houver nelas é arquivado em
 * moodledata/migracao antes do descarte (GA-07).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111784) {
    $enquete = new xmldb_table('local_gestaoacademica_enquete');
    $resposta = new xmldb_table('local_gestaoacademica_resposta');
    $campoturma = new xmldb_field('avaliadoturmaid');
    $campoids = new xmldb_field('avaliadoids');
    $campoavaliado = new xmldb_field('avaliadoid');

    $arquivos = [];
    if ($dbman->field_exists($enquete, $campoturma)) {
        $registros = array_values($DB->get_records_select($enquete->getName(), 'avaliadoturmaid > 0', null, 'id ASC',
            'id, title, avaliadoturmaid, avaliadoids'));
        if ($registros) {
            $arquivos[] = ['passo' => '2026111784', 'tabela' => $enquete->getName(), 'registros' => $registros,
                'meta' => ['colunas' => ['avaliadoturmaid', 'avaliadoids']]];
        }
    }
    if ($dbman->field_exists($resposta, $campoavaliado)) {
        $registros = array_values($DB->get_records_select($resposta->getName(), 'avaliadoid > 0', null, 'id ASC'));
        if ($registros) {
            $arquivos[] = ['passo' => '2026111784', 'tabela' => $resposta->getName(), 'registros' => $registros,
                'meta' => ['colunas' => ['avaliadoid']]];
        }
    }

    $caminhos = \local_gestaoacademica\local\arquivo_migracao::arquivar_antes_de_descartar($arquivos,
        static function () use ($dbman, $enquete, $resposta, $campoturma, $campoids, $campoavaliado): void {
            foreach ([$campoids, $campoturma] as $campo) {
                if ($dbman->field_exists($enquete, $campo)) {
                    $dbman->drop_field($enquete, $campo);
                }
            }
            $indice = new xmldb_index('avaliadoid', XMLDB_INDEX_NOTUNIQUE, ['avaliadoid']);
            if ($dbman->index_exists($resposta, $indice)) {
                $dbman->drop_index($resposta, $indice);
            }
            if ($dbman->field_exists($resposta, $campoavaliado)) {
                $dbman->drop_field($resposta, $campoavaliado);
            }
        });
    mtrace('Avaliados no envio descartados; arquivos: ' . count($caminhos) . '.');
    foreach ($caminhos as $caminho) {
        mtrace('  ' . $caminho);
    }
    upgrade_plugin_savepoint(true, 2026111784, 'local', 'gestaoacademica');
}
