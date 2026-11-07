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

namespace local_gestaoacademica;

use local_gestaoacademica\local\servicos\relatorios;

/**
 * Testes do serviço de relatórios.
 *
 * O caso coberto é a linha de `relatorios::listar()` (GA-12): o select monta
 * `e.title AS enquetename` e a leitura do Título usava `enquetecode`, que nunca
 * era selecionado. O teste fixa o contrato para a propriedade não voltar a ser
 * lida de um campo inexistente — sem ele o JSON saía com `title` nulo e o PHP
 * registrava aviso de propriedade indefinida.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_gestaoacademica\local\servicos\relatorios
 */
final class relatorios_test extends \advanced_testcase {
    /**
     * `listar()` devolve o Título da enquete e as respostas por pergunta.
     */
    public function test_listar_devolve_titulo_e_respostas(): void {
        global $DB;

        $this->resetAfterTest();
        $agora = time();
        $usuarioid = (int) $this->getDataGenerator()->create_user()->id;

        // Massa mínima da cadeia: modalidade de fluxo → modalidade de enquete →
        // enquete → resposta. O relatório lê as três com JOIN.
        $tipoid = (int) $DB->insert_record('local_gestaoacademica_fluxo_tipo', (object) [
            'title' => 'TIFM_teste_relatorios',
            'modalidades' => json_encode(['enquete']),
            'timecreated' => $agora,
            'timemodified' => $agora,
            'usermodified' => 0,
        ]);
        $modalidadeid = (int) $DB->insert_record('local_gestaoacademica_enquete_modalidade', (object) [
            'title' => 'Modalidade_de_enquete_teste_relatorios',
            'tipoid' => $tipoid,
            'perguntas' => json_encode([
                ['tipo' => 'curta', 'enunciado' => 'Como foi o atendimento?'],
            ]),
            'timecreated' => $agora,
            'timemodified' => $agora,
            'usermodified' => 0,
        ]);
        $enqueteid = (int) $DB->insert_record('local_gestaoacademica_enquete', (object) [
            'title' => 'Enquete_teste_relatorios',
            'tipoid' => $tipoid,
            'modalidadeid' => $modalidadeid,
            'userids' => json_encode([$usuarioid]),
            'datainicio' => 0,
            'datafim' => 0,
            'anonima' => 0,
            'modalidade' => 'enquete',
            'timecreated' => $agora,
            'timemodified' => $agora,
            'usermodified' => 0,
        ]);
        $DB->insert_record('local_gestaoacademica_resposta', (object) [
            'enqueteid' => $enqueteid,
            'userid' => $usuarioid,
            'respostas' => json_encode(['Muito bom']),
            'timecreated' => $agora,
        ]);

        $linhas = relatorios::listar(10, $enqueteid);

        $this->assertCount(1, $linhas);
        $linha = reset($linhas);
        // O Título é o código da enquete: os dois campos saem do mesmo `e.title`.
        $this->assertSame('Enquete_teste_relatorios', $linha['enquete']['name']);
        $this->assertSame('Enquete_teste_relatorios', $linha['enquete']['title']);
        $this->assertSame($enqueteid, $linha['enquete']['id']);
        $this->assertSame('TIFM_teste_relatorios', $linha['tipo']);
        $this->assertCount(1, $linha['itens']);
        $this->assertSame('Como foi o atendimento?', $linha['itens'][0]['enunciado']);
        $this->assertSame('Muito bom', $linha['itens'][0]['resposta']);
    }
}
