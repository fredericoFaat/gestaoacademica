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
 * Perfil `comum` passa a se chamar `discente`.
 *
 * A mudança é só de nome: a matriz de Autorizações e as listas de perfis das
 * modalidades/avisos guardavam `comum`. O perfil continua sendo o vínculo base
 * de quem está em turma cadastrada e vinculada a um curso (`autorizacoes` passou
 * a exigir o vínculo do curso), e a leitura antiga continua aceita pelos
 * normalizadores (`comum::normalizar_perfis()` e `publicacoes::perfil_valido()`).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111409) {
    global $DB;

    // 1) Matriz de Autorizações: a linha do perfil antigo vira Discente. Se as
    // duas linhas existirem, a configuração de Discente prevalece.
    if ($DB->record_exists('local_gestaoacademica_autorizacao', ['perfil' => 'discente'])) {
        $DB->delete_records('local_gestaoacademica_autorizacao', ['perfil' => 'comum']);
    } else {
        $DB->set_field('local_gestaoacademica_autorizacao', 'perfil', 'discente', ['perfil' => 'comum']);
    }

    // 2) Listas de perfis em JSON: modalidades de informe, de enquete e de aviso,
    // e a visibilidade dos avisos publicados.
    $colunas = [
        ['local_gestaoacademica_informe_modalidade_texto', 'perfis'],
        ['local_gestaoacademica_enquete_modalidade', 'perfis'],
        ['local_gestaoacademica_publicacao_modalidade', 'perfis'],
        ['local_gestaoacademica_publicacao_post', 'perfis'],
    ];
    foreach ($colunas as [$tabela, $campo]) {
        $registros = $DB->get_records($tabela, null, '', "id, $campo");
        foreach ($registros as $registro) {
            $lista = json_decode((string) $registro->{$campo}, true);
            if (!is_array($lista)) {
                continue;
            }
            $novo = [];
            foreach ($lista as $valor) {
                $valor = $valor === 'comum' ? 'discente' : $valor;
                if (!in_array($valor, $novo, true)) {
                    $novo[] = $valor;
                }
            }
            if ($novo !== $lista) {
                $DB->set_field($tabela, $campo, json_encode($novo, JSON_UNESCAPED_UNICODE), ['id' => $registro->id]);
            }
        }
    }

    upgrade_plugin_savepoint(true, 2026111409, 'local', 'gestaoacademica');
}
