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
 * Certificações por unidade didática saem do projeto pedagógico.
 *
 * A relação entre a unidade didática do currículo e as certificações existia na
 * coluna `unidadecertificacoes` (JSON) e foi retirada do cadastro: o projeto
 * guarda só a identificação, a regra de frequência, o currículo, o perfil por
 * competências e a regra da nota da unidade.
 *
 * GA-07: a coluna só é descartada depois de os registros serem gravados em
 * moodledata por `arquivo_migracao`. Se o arquivo falhar, a exceção interrompe
 * o upgrade antes do savepoint e as fontes ficam intactas.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111502) {
    $tabela = new xmldb_table('local_gestaoacademica_projeto_pedagogico');
    $campo = new xmldb_field('unidadecertificacoes');

    // 1. Lê o que sai antes de qualquer alteração de schema.
    $registros = [];
    if ($dbman->field_exists($tabela, $campo)) {
        $registros = array_values($DB->get_records(
            'local_gestaoacademica_projeto_pedagogico',
            null,
            'id ASC',
            'id, title, curriculoid, unidadecertificacoes'
        ));
    }

    // 2. Arquiva os registros e só então remove a coluna (GA-07).
    $arquivos = $registros ? [[
        'passo' => '2026111502',
        'tabela' => 'projeto_pedagogico_unidadecertificacoes',
        'registros' => $registros,
        'meta' => [
            'motivo' => 'A relação de certificações por unidade didática saiu do projeto pedagógico.',
            'coluna' => 'unidadecertificacoes',
            'tabela' => 'local_gestaoacademica_projeto_pedagogico',
        ],
    ]] : [];

    try {
        $caminhos = \local_gestaoacademica\local\arquivo_migracao::arquivar_antes_de_descartar(
            $arquivos,
            static function () use ($dbman, $tabela, $campo): void {
                if ($dbman->field_exists($tabela, $campo)) {
                    $dbman->drop_field($tabela, $campo);
                }
            }
        );
        mtrace('    Projetos conferidos: ' . count($registros) . '; certificações por unidade '
            . ($arquivos
                ? 'arquivadas em ' . \local_gestaoacademica\local\arquivo_migracao::caminho_relativo($caminhos[0])
                : 'sem registros para arquivar') . '.');
    } catch (\Throwable $e) {
        mtrace('    ERRO: arquivamento falhou; upgrade interrompido sem descartar a coluna. '
            . 'Corrija o acesso a moodledata e execute o upgrade novamente. ' . $e->getMessage());
        throw $e;
    }

    upgrade_plugin_savepoint(true, 2026111502, 'local', 'gestaoacademica');
}
