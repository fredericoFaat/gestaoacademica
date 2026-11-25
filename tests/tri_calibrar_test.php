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

use local_gestaoacademica\local\servicos\tri;

/**
 * Calibração Rasch: exclusão dos extremos repetida até estabilizar.
 *
 * O caso que quebrava: o respondente que acertou tudo sai da calibração e, sem
 * ele, todos os respondentes restantes erram um item — esse item vira extremo.
 * Com uma passada só, o item ficava "válido" e o b dele disparava (19,7 com
 * erro-padrão 0 numa calibração real).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_gestaoacademica\local\servicos\tri
 */
final class tri_calibrar_test extends \basic_testcase {
    /**
     * Matriz com 12 respondentes e 3 itens: o respondente 0 acerta tudo e é o
     * único a acertar o item 2; os itens 0 e 1 têm acertos variados.
     *
     * @return array
     */
    private function dados(): array {
        // Respostas dos itens 0 e 1 dos respondentes 1..11 (o item 2 é sempre erro).
        $variados = [[1, 0], [0, 1], [1, 0], [0, 1], [1, 1], [1, 0], [0, 1], [1, 0], [0, 1], [1, 0], [0, 1]];
        $matriz = [[1, 1, 1]];
        foreach ($variados as [$a, $b]) {
            $matriz[] = [$a, $b, 0];
        }
        $itens = [];
        foreach ([0, 1, 2] as $i) {
            $itens[] = ['questionid' => 100 + $i, 'nome' => 'Item ' . $i, 'respostas' => count($matriz)];
        }
        $pessoas = [];
        foreach (array_keys($matriz) as $p) {
            $pessoas[] = ['userid' => 200 + $p, 'nome' => 'Pessoa ' . $p, 'attemptid' => 0, 'quizid' => 0, 'quiz' => ''];
        }
        return ['matriz' => $matriz, 'itens' => $itens, 'pessoas' => $pessoas];
    }

    /**
     * O item que só o respondente extremo acertou sai da calibração.
     */
    public function test_item_extremo_depois_de_excluir_respondente(): void {
        $resultado = tri::calibrar($this->dados());
        $itens = array_column($resultado['itens'], null, 'questionid');
        $pessoas = array_column($resultado['pessoas'], null, 'userid');

        // O respondente que acertou tudo e o item que só ele acertou ficam de fora.
        $this->assertFalse($pessoas[200]['valido']);
        $this->assertFalse($itens[102]['valido']);
        $this->assertNull($itens[102]['b']);

        // Os demais itens calibram com b finito e na escala usual.
        $this->assertTrue($itens[100]['valido']);
        $this->assertTrue($itens[101]['valido']);
        $this->assertLessThan(5, abs($itens[100]['b']));
        $this->assertLessThan(5, abs($itens[101]['b']));
        $this->assertTrue($resultado['convergiu']);
    }
}
