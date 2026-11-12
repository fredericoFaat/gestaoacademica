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
 * Modalidade de horário da agenda.
 *
 * A modalidade deixa de ser escolhida na programação e passa a ser um campo da
 * agenda: é dela que a edição da programação herda os tempos usados para criar
 * os eventos do dia (AGENTS.md §16). O valor que cada programação já usava é
 * copiado para a agenda correspondente antes de a coluna antiga sair.
 *
 * GA-07: a coluna `_programacao.modalidadeid` só é descartada depois de os
 * registros serem gravados em moodledata por `arquivo_migracao`. Se o arquivo
 * falhar, a exceção interrompe o upgrade antes do savepoint e as fontes ficam
 * intactas.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($oldversion < 2026111003) {
    $tabelaagenda = new xmldb_table('local_gestaoacademica_agenda');

    // 1. A agenda ganha a modalidade de horário que a programação herda.
    $campomodalidade = new xmldb_field(
        'modalidadeid',
        XMLDB_TYPE_INTEGER,
        '10',
        null,
        XMLDB_NOTNULL,
        null,
        '0',
        'cursoid'
    );
    if (!$dbman->field_exists($tabelaagenda, $campomodalidade)) {
        $dbman->add_field($tabelaagenda, $campomodalidade);
    }
    $indicemodalidade = new xmldb_index('modalidadeid', XMLDB_INDEX_NOTUNIQUE, ['modalidadeid']);
    if (!$dbman->index_exists($tabelaagenda, $indicemodalidade)) {
        $dbman->add_index($tabelaagenda, $indicemodalidade);
    }

    // 2. Backfill: a modalidade que a programação já usava passa para a agenda
    // dela. A agenda que já tiver modalidade (gravada depois desta versão) é
    // preservada; o valor antigo da programação continua no arquivo histórico.
    $programacoes = array_values($DB->get_records(
        'local_gestaoacademica_programacao',
        null,
        'id ASC',
        'id, agendaid, modalidadeid'
    ));
    $copiadas = 0;
    foreach ($programacoes as $programacao) {
        $modalidadeid = (int) $programacao->modalidadeid;
        $agendaid = (int) $programacao->agendaid;
        if ($modalidadeid <= 0 || $agendaid <= 0) {
            continue;
        }
        $atual = (int) $DB->get_field(
            'local_gestaoacademica_agenda',
            'modalidadeid',
            ['id' => $agendaid]
        );
        if ($atual > 0) {
            continue;
        }
        $DB->set_field(
            'local_gestaoacademica_agenda',
            'modalidadeid',
            $modalidadeid,
            ['id' => $agendaid]
        );
        $copiadas++;
    }
    mtrace('    Modalidade de horário copiada para ' . $copiadas . ' agenda(s); '
        . count($programacoes) . ' programação(ões) conferida(s).');

    // 3. A coluna antiga sai depois de arquivada (GA-07).
    $arquivos = $programacoes ? [[
        'passo' => '2026111003',
        'tabela' => 'programacao_modalidade',
        'registros' => $programacoes,
        'meta' => [
            'motivo' => 'A modalidade de horário passou da programação para a agenda.',
            'coluna' => 'modalidadeid',
            'tabela_destino' => 'local_gestaoacademica_agenda',
        ],
    ]] : [];

    $tabelaprogramacao = new xmldb_table('local_gestaoacademica_programacao');
    try {
        $caminhos = \local_gestaoacademica\local\arquivo_migracao::arquivar_antes_de_descartar(
            $arquivos,
            static function () use ($DB, $dbman, $tabelaprogramacao): void {
                $indiceantigo = new xmldb_index('modalidadeid', XMLDB_INDEX_NOTUNIQUE, ['modalidadeid']);
                if ($dbman->index_exists($tabelaprogramacao, $indiceantigo)) {
                    $dbman->drop_index($tabelaprogramacao, $indiceantigo);
                }
                $campoantigo = new xmldb_field('modalidadeid');
                if ($dbman->field_exists($tabelaprogramacao, $campoantigo)) {
                    $dbman->drop_field($tabelaprogramacao, $campoantigo);
                }
            }
        );
        if ($arquivos) {
            mtrace('    Vínculo antigo da programação arquivado em '
                . \local_gestaoacademica\local\arquivo_migracao::caminho_relativo($caminhos[0]));
        }
    } catch (\Throwable $e) {
        // Sem o arquivo conferido, a coluna não é descartada: corrigir o acesso
        // a moodledata e repetir o upgrade encontra os dados originais.
        mtrace('    ERRO: arquivamento falhou; upgrade interrompido sem descartar a coluna. '
            . 'Corrija o acesso a moodledata e execute o upgrade novamente. ' . $e->getMessage());
        throw $e;
    }

    upgrade_plugin_savepoint(true, 2026111003, 'local', 'gestaoacademica');
}
