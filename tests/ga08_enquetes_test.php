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

use local_gestaoacademica\local\servicos\enquetes;

/**
 * Regressão do GA-08: catálogo público mínimo e listagem escopada.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_gestaoacademica\local\servicos\enquetes
 */
final class ga08_enquetes_test extends \advanced_testcase {
    /**
     * Catálogo não leva enunciado, alternativas, destinatários ou enquetes; a
     * fila de tarefas continua preenchida no formato que o Acesso consome.
     */
    public function test_catalogo_publico_nao_expoe_conteudo(): void {
        global $DB;

        $this->resetAfterTest();
        $agora = time();
        $responsavel = $this->getDataGenerator()->create_user();
        $segredo = 'Enunciado que não pode vazar';

        $tipoid = (int) $DB->insert_record('local_gestaoacademica_fluxo_tipo', (object) [
            'title' => 'GA08_TIPO_CATALOGO',
            'modalidades' => json_encode(['enquete']),
            'timecreated' => $agora,
            'timemodified' => $agora,
            'usermodified' => 0,
        ]);
        $DB->insert_record('local_gestaoacademica_enquete_tarefa', (object) [
            'tipoid' => $tipoid,
            'ordem' => 1,
            'tipo' => 'analise',
            'userid' => (int) $responsavel->id,
            'timecreated' => $agora,
            'timemodified' => $agora,
            'usermodified' => 0,
        ]);
        $modalidadeid = (int) $DB->insert_record('local_gestaoacademica_enquete_modalidade', (object) [
            'title' => 'GA08_MODALIDADE_CATALOGO',
            'tipoid' => $tipoid,
            'perguntas' => json_encode([[
                'tipo' => 'alternativas5',
                'enunciado' => $segredo,
                'alternativas' => ['A', 'B', 'C', 'D', 'E'],
            ]]),
            'timecreated' => $agora,
            'timemodified' => $agora,
            'usermodified' => 0,
        ]);
        $DB->insert_record('local_gestaoacademica_enquete', (object) [
            'title' => 'GA08_ENQUETE_CATALOGO',
            'tipoid' => $tipoid,
            'modalidadeid' => $modalidadeid,
            'userids' => json_encode([(int) $responsavel->id]),
            'datainicio' => $agora,
            'datafim' => $agora + DAYSECS,
            'anonima' => 0,
            'modalidade' => 'enquete',
            'timecreated' => $agora,
            'timemodified' => $agora,
            'usermodified' => 0,
        ]);

        $catalogo = enquetes::catalogo();
        $tipos = array_values(array_filter($catalogo['tipos'], fn(array $t): bool => (int) $t['id'] === $tipoid));
        $this->assertCount(1, $tipos);
        $this->assertSame('analise', $tipos[0]['tarefas'][0]['tipo']);
        $this->assertSame((int) $responsavel->id, $tipos[0]['tarefas'][0]['userid']);

        $modalidades = array_values(array_filter(
            $catalogo['modalidades'],
            fn(array $m): bool => (int) $m['id'] === $modalidadeid
        ));
        $this->assertCount(1, $modalidades);
        $this->assertSame([['tipo' => 'alternativas5']], $modalidades[0]['perguntas']);

        $json = json_encode($catalogo);
        $this->assertStringNotContainsString($segredo, $json);
        $this->assertStringNotContainsString('"enunciado"', $json);
        $this->assertStringNotContainsString('"alternativas"', $json);
        $this->assertStringNotContainsString('"userids"', $json);
        $this->assertArrayNotHasKey('enquetes', $catalogo);
    }

    /**
     * A lista de Cadastrados só devolve as enquetes em que o usuário participa;
     * a gestão recebe todas, sempre na projeção sem atributos internos.
     */
    public function test_listagem_de_enquetes_e_escopada(): void {
        global $DB;

        $this->resetAfterTest();
        $agora = time();
        $destinatario = $this->getDataGenerator()->create_user();
        $criador = $this->getDataGenerator()->create_user();
        $analista = $this->getDataGenerator()->create_user();
        $respondente = $this->getDataGenerator()->create_user();
        $forasteiro = $this->getDataGenerator()->create_user();

        $enquetea = $this->criar_enquete('GA08_ESCOPO_A', [(int) $destinatario->id], (int) $criador->id, $agora);
        $enqueteb = $this->criar_enquete('GA08_ESCOPO_B', [(int) $forasteiro->id], 0, $agora);
        $DB->insert_record('local_gestaoacademica_enquete_etapa', (object) [
            'enqueteid' => $enqueteb,
            'ordem' => 1,
            'tipo' => 'analise',
            'userid' => (int) $analista->id,
            'situacao' => 'pendente',
            'timecreated' => $agora,
            'timeconcluida' => 0,
            'timemodified' => $agora,
            'usermodified' => 0,
        ]);
        $DB->insert_record('local_gestaoacademica_resposta', (object) [
            'enqueteid' => $enqueteb,
            'userid' => (int) $respondente->id,
            'respostas' => '[]',
            'timecreated' => $agora,
        ]);

        $ids = static fn(array $linhas): array => array_map(static fn(array $linha): int => (int) $linha['id'], $linhas);
        $this->assertSame([$enquetea], $ids(enquetes::listar_enquetes_visiveis((int) $destinatario->id)));
        $this->assertSame([$enquetea], $ids(enquetes::listar_enquetes_visiveis((int) $criador->id)));
        $this->assertSame([$enqueteb], $ids(enquetes::listar_enquetes_visiveis((int) $forasteiro->id)));
        $this->assertSame([$enqueteb], $ids(enquetes::listar_enquetes_visiveis((int) $analista->id)));
        $this->assertSame([$enqueteb], $ids(enquetes::listar_enquetes_visiveis((int) $respondente->id)));
        $this->assertSame([], enquetes::listar_enquetes_visiveis((int) $this->getDataGenerator()->create_user()->id));

        $todas = $ids(enquetes::listar_enquetes_visiveis(0, true));
        sort($todas);
        $esperadas = [$enquetea, $enqueteb];
        sort($esperadas);
        $this->assertSame($esperadas, $todas);

        $linha = enquetes::listar_enquetes_visiveis((int) $destinatario->id)[0];
        $this->assertSame(['id', 'name', 'title', 'datainicio', 'datafim', 'anonima'], array_keys($linha));
        $this->assertStringNotContainsString('userids', json_encode($linha));
        $this->assertStringNotContainsString('modalidade', json_encode($linha));
    }

    /**
     * Cria uma enquete mínima para o teste.
     *
     * @param string $titulo
     * @param int[] $destinatarios
     * @param int $criador
     * @param int $agora
     * @return int
     */
    private function criar_enquete(string $titulo, array $destinatarios, int $criador, int $agora): int {
        global $DB;
        return (int) $DB->insert_record('local_gestaoacademica_enquete', (object) [
            'title' => $titulo,
            'tipoid' => 0,
            'modalidadeid' => 0,
            'userids' => json_encode($destinatarios),
            'datainicio' => $agora,
            'datafim' => $agora + DAYSECS,
            'anonima' => 0,
            'modalidade' => 'enquete',
            'timecreated' => $agora,
            'timemodified' => $agora,
            'usermodified' => $criador,
        ]);
    }
}
