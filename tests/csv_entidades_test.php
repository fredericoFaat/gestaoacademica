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

use local_gestaoacademica\local\servicos\csv;

/**
 * Caracterização do contrato CSV de todas as entidades (AGENTS.md §16).
 *
 * A divisão dos exportadores/importadores por entidade não pode mudar o que o
 * botão **Baixar arquivo de exemplo** entrega nem o cabeçalho que a importação
 * aceita. Os casos abaixo fixam esse contrato para **todas** as entidades de
 * `csv::ENTIDADES` sem depender de cadastros: exportação e exemplo têm o mesmo
 * cabeçalho, a primeira coluna é sempre `tipo`, o cabeçalho sozinho passa na
 * análise (é o que a prévia valida antes de qualquer linha) e arquivo de outra
 * entidade não é importado em silêncio.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_gestaoacademica\local\servicos\csv
 */
final class csv_entidades_test extends \advanced_testcase {
    /**
     * Todas as entidades aceitas pelo CSV, uma por caso de teste.
     *
     * @return array<string, array{string}>
     */
    public static function entidades(): array {
        $casos = [];
        foreach (csv::ENTIDADES as $entidade) {
            $casos[$entidade] = [$entidade];
        }
        return $casos;
    }

    /**
     * Exportação e modalidade compartilham o cabeçalho, e a primeira coluna
     * continua sendo `tipo` em todas as linhas.
     *
     * @dataProvider entidades
     * @param string $entidade
     */
    public function test_exportacao_e_exemplo_terem_o_mesmo_cabecalho(string $entidade): void {
        $this->resetAfterTest();

        $exportado = $this->ler_csv(csv::exportar($entidade));
        $exemplo = $this->ler_csv(csv::modalidade($entidade));

        $this->assertNotEmpty($exportado['cabecalho'], "Sem cabeçalho em {$entidade}");
        $this->assertSame('tipo', $exportado['cabecalho'][0], "Primeira coluna de {$entidade}");
        $this->assertSame(
            $exportado['cabecalho'],
            $exemplo['cabecalho'],
            "Exportação e exemplo divergem em {$entidade}"
        );

        foreach ($exportado['linhas'] as $linha) {
            $this->assertSame($entidade, $linha[0] ?? '', "Linha de outra entidade em {$entidade}");
        }

        $this->assertCount(1, $exemplo['linhas'], "Exemplo de {$entidade} deve ter uma linha");
        $this->assertSame($entidade, $exemplo['linhas'][0][0] ?? '', "Tipo do exemplo de {$entidade}");
    }

    /**
     * O cabeçalho de cada entidade passa na análise, sem depender de registros.
     *
     * @dataProvider entidades
     * @param string $entidade
     */
    public function test_cabecalho_e_aceito_pela_analise(string $entidade): void {
        $this->resetAfterTest();

        $partes = preg_split('/\r\n|\n/', csv::exportar($entidade), 2);
        $analise = csv::analisar($partes[0] . "\n", $entidade);

        $this->assertSame([], $analise['validas'], "Cabeçalho sozinho virou linha em {$entidade}");
        $this->assertSame([], $analise['erros'], "Cabeçalho recusado em {$entidade}");
    }

    /**
     * Um arquivo de outra entidade não é importado em silêncio.
     *
     * @dataProvider entidades
     * @param string $entidade
     */
    public function test_analise_recusa_arquivo_de_outra_entidade(string $entidade): void {
        $this->resetAfterTest();

        $outra = $entidade === 'grupo' ? 'turma' : 'grupo';
        $analise = csv::analisar(csv::modalidade($outra), $entidade);

        $this->assertSame([], $analise['validas'], "Linha de {$outra} aceita como {$entidade}");
        $this->assertNotEmpty($analise['erros'], "Arquivo de {$outra} aceito como {$entidade}");
    }

    /**
     * Entidade fora de `ENTIDADES` é recusada antes de qualquer leitura.
     */
    public function test_entidade_desconhecida_e_recusada(): void {
        $this->resetAfterTest();

        $this->expectException(\moodle_exception::class);
        csv::exportar('entidade_que_nao_existe');
    }

    /**
     * A serialização é a única do plugin: BOM e ponto e vírgula.
     */
    public function test_montar_usa_bom_e_ponto_e_virgula(): void {
        $this->resetAfterTest();

        $conteudo = csv::montar(['a', 'b'], [['1', '2']]);

        $this->assertStringStartsWith("\xEF\xBB\xBF", $conteudo);
        $this->assertStringContainsString('a;b', $conteudo);
        $this->assertStringContainsString('1;2', $conteudo);
    }

    /**
     * Lê o CSV exportado no mesmo formato em que ele é gravado (BOM e `;`).
     *
     * @param string $conteudo
     * @return array{cabecalho: array, linhas: array}
     */
    private function ler_csv(string $conteudo): array {
        $conteudo = (string) preg_replace('/^\xEF\xBB\xBF/', '', $conteudo);
        $linhas = preg_split('/\r\n|\n/', trim($conteudo));
        $registros = array_map(
            static fn(string $linha): array => str_getcsv($linha, ';', '"', ''),
            $linhas
        );
        return ['cabecalho' => array_shift($registros), 'linhas' => $registros];
    }
}
