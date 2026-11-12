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

/**
 * Teste estrutural da divisão do `db/upgrade.php` (GA-13).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class upgrade_estrutura_test extends \basic_testcase {
    /**
     * Os arquivos cronológicos cobrem todos os passos, uma vez, em ordem.
     */
    public function test_arquivos_cobrem_os_passos_em_ordem(): void {
        $pasta = dirname(__DIR__) . '/db/upgrade';
        $arquivos = glob($pasta . '/*.php');
        sort($arquivos);
        $this->assertNotEmpty($arquivos);

        $versoes = [];
        foreach ($arquivos as $arquivo) {
            $fonte = file_get_contents($arquivo);
            $this->assertStringContainsString("defined('MOODLE_INTERNAL') || die();", $fonte);
            preg_match_all('/if \(\$oldversion < (\d+)\) \{/', $fonte, $achados);
            $this->assertNotEmpty($achados[1], 'Sem passos em ' . basename($arquivo));
            $this->assertSame(
                count($achados[1]),
                substr_count($fonte, 'upgrade_plugin_savepoint'),
                'Passo sem savepoint em ' . basename($arquivo)
            );
            foreach ($achados[1] as $versao) {
                $versoes[] = (int) $versao;
            }
        }

        $this->assertCount(142, $versoes);
        $ordenadas = $versoes;
        sort($ordenadas);
        $this->assertSame($ordenadas, $versoes, 'Passos fora de ordem cronológica');
        $this->assertSame(count($versoes), count(array_unique($versoes)), 'Versão de upgrade repetida');
    }

    /**
     * O entrypoint apenas inclui os arquivos, sem reintroduzir schema nele.
     */
    public function test_entrypoint_inclui_os_arquivos_na_ordem(): void {
        $entrypoint = dirname(__DIR__) . '/db/upgrade.php';
        $fonte = file_get_contents($entrypoint);

        $this->assertStringContainsString('xmldb_local_gestaoacademica_upgrade', $fonte);
        $this->assertStringContainsString("require(__DIR__ . '/upgrade/' . \$arquivo)", $fonte);
        $this->assertStringNotContainsString('new \\xmldb_table', $fonte);

        preg_match_all("/'([0-9_]+\.php)'/", $fonte, $achados);
        $declarados = $achados[1];
        $arquivos = array_map('basename', glob(dirname(__DIR__) . '/db/upgrade/*.php'));
        sort($arquivos);
        $this->assertSame($arquivos, $declarados, 'O entrypoint não inclui todos os arquivos na ordem');
    }
}
