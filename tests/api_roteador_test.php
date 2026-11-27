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

use local_gestaoacademica\local\api\operacoes;
use local_gestaoacademica\local\api\roteador;
use local_gestaoacademica\local\capabilities;

/**
 * Testes do roteador da API (AGENTS.md §14 e GA-13).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_gestaoacademica\local\api\roteador
 * @covers     \local_gestaoacademica\local\api\operacoes
 */
final class api_roteador_test extends \basic_testcase {
    /**
     * O serviço de enquete saiu do plugin (2026111727): as ações dele não estão no
     * mapa — fica só o detalhe da modalidade de fluxo e do registro do fluxo.
     */
    public function test_enquete_removida_e_listagens_com_view(): void {
        $mapa = operacoes::mapa();

        foreach (['enquete_catalogo', 'enquete_listar', 'enquete_participante_listar', 'enquete_salvar',
                'enquete_excluir', 'enquete_proximo_codigo', 'relatorio_detalhar', 'relatorio_enquetes_agregado',
                'relatorio_respostas'] as $removida) {
            $this->assertArrayNotHasKey($removida, $mapa, $removida);
        }
        $this->assertSame(capabilities::VIEW, $mapa['enquete_detalhar']);
        $this->assertSame(capabilities::MANAGE, $mapa['informe_listar']);
        $this->assertSame(capabilities::VIEW, $mapa['relatorio_listar']);
    }

    /**
     * Toda ação do mapa precisa ser reconhecida pelo roteador.
     */
    public function test_todas_as_acoes_do_mapa_sao_suportadas(): void {
        foreach (array_keys(operacoes::mapa()) as $action) {
            $this->assertTrue(roteador::suportada($action), 'Ação sem rota: ' . $action);
        }
        $this->assertFalse(roteador::suportada('acao_que_nao_existe'));
        $this->assertCount(9, roteador::handlers());
    }

    /**
     * Cada `case` dos handlers precisa existir no mapa e vice-versa.
     *
     * Esse teste é a rede de segurança da divisão do antigo `switch`: uma ação
     * que ficou no mapa sem handler, ou um handler sem capability declarada,
     * quebra a suíte em vez de virar 400 em produção.
     */
    public function test_mapa_e_handlers_nao_divergem(): void {
        $mapa = operacoes::mapa();
        $nosmapa = array_fill_keys(array_keys($mapa), true);
        $noshandlers = [];

        foreach (roteador::handlers() as $handler) {
            $reflexao = new \ReflectionClass($handler);
            $arquivo = $reflexao->getFileName();
            $fonte = file_get_contents($arquivo);
            preg_match_all("/^\\s*case '([^']+)':/m", $fonte, $achados);
            foreach ($achados[1] as $action) {
                $this->assertArrayHasKey($action, $mapa, 'Handler sem capability no mapa: ' . $action);
                $this->assertArrayNotHasKey($action, $noshandlers, 'Ação repetida em dois handlers: ' . $action);
                $noshandlers[$action] = true;
            }
        }

        foreach (array_keys($nosmapa) as $action) {
            $this->assertArrayHasKey($action, $noshandlers, 'Ação do mapa sem case no handler: ' . $action);
        }
    }

    /**
     * O ponto de entrada não pode voltar a concentrar o switch.
     */
    public function test_entrypoint_da_api_e_apenas_bootstrap(): void {
        $arquivo = dirname(__DIR__) . '/ajax/api.php';
        $fonte = file_get_contents($arquivo);

        $this->assertStringContainsString('roteador::executar()', $fonte);
        $this->assertStringNotContainsString('switch ($action)', $fonte);
        $this->assertStringNotContainsString("\$operacoes = [", $fonte);
    }
}
