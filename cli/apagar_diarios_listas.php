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
 * Apaga todos os diários de instrução e todas as listas de presença do site.
 *
 * A exclusão passa pelos serviços (`listas_presenca::excluir_lista()` e
 * `diarios::excluir()`), que apagam as tabelas da modalidade, a linha da
 * `_enquete` e o rastro do fluxo (etapas, caixas, pareceres, movimentos,
 * respostas) na mesma transação. Linhas órfãs — filhos sem a `_enquete`, que um
 * apagamento anterior pode ter deixado — são limpas no fim.
 *
 * Sem `--confirmar` o script **só conta**. Com `--confirmar` a exclusão não tem
 * volta: faça o dump do banco antes.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use local_gestaoacademica\local\servicos\diarios;
use local_gestaoacademica\local\servicos\enquetes;
use local_gestaoacademica\local\servicos\listas_presenca;
use local_gestaoacademica\local\servicos\tarefas;

[$opcoes, $resto] = cli_get_params(
    ['ajuda' => false, 'confirmar' => false, 'tipo' => 'todos'],
    ['h' => 'ajuda']
);

if ($opcoes['ajuda']) {
    echo <<<TEXTO
Apaga os diários de instrução e as listas de presença do site.

Uso:
    php local/gestaoacademica/cli/apagar_diarios_listas.php [--tipo=todos|diarios|listas] [--confirmar]

Sem --confirmar o script apenas conta os registros. Com --confirmar apaga tudo,
sem volta: as etapas do fluxo, as caixas, os pareceres e os movimentos dos
registros também saem, porque pertencem a eles.

TEXTO;
    exit(0);
}

$tipo = (string) $opcoes['tipo'];
if (!in_array($tipo, ['todos', 'diarios', 'listas'], true)) {
    cli_error('--tipo inválido: use todos, diarios ou listas.');
}

raise_memory_limit(MEMORY_EXTRA);
core_php_time_limit::raise();

$modalidades = [];
if ($tipo === 'todos' || $tipo === 'listas') {
    $modalidades[listas_presenca::MODALIDADE] = 'Lista de presença';
}
if ($tipo === 'todos' || $tipo === 'diarios') {
    $modalidades[diarios::MODALIDADE] = 'Diário de instrução';
}

/**
 * Ids das enquetes de uma modalidade.
 *
 * @param string $modalidade
 * @return int[]
 */
function gs_ids(string $modalidade): array {
    global $DB;
    return array_map('intval', $DB->get_fieldset_select(
        enquetes::TABELA_ENQUETE,
        'id',
        'modalidade = ?',
        [$modalidade]
    ));
}

/**
 * Tabela própria e as filhas de cada modalidade.
 *
 * @param string $modalidade
 * @return array{tabela: string, filhos: array<string, string>}
 */
function gs_tabelas(string $modalidade): array {
    if ($modalidade === diarios::MODALIDADE) {
        return [
            'tabela' => diarios::TABELA,
            'filhos' => [
                diarios::TABELA_FATO => 'diarioid',
                diarios::TABELA_EVENTO => 'diarioid',
                diarios::TABELA_ALUNO => 'diarioid',
            ],
        ];
    }
    return [
        'tabela' => listas_presenca::TABELA_LISTA,
        'filhos' => [
            listas_presenca::TABELA_EVENTO => 'listaid',
            listas_presenca::TABELA_ALUNO => 'listaid',
        ],
    ];
}

/**
 * Contadores de uma modalidade.
 *
 * @param string $modalidade
 * @param int[] $ids
 * @return array
 */
function gs_contar(string $modalidade, array $ids): array {
    global $DB;
    $tabelas = gs_tabelas($modalidade);
    $conta = [
        'registros' => count($ids),
        'proprias' => $DB->count_records($tabelas['tabela']),
    ];
    foreach ($tabelas['filhos'] as $tabela => $campo) {
        $conta[$tabela] = $DB->count_records($tabela);
    }
    if (!$ids) {
        $conta['etapas'] = 0;
        return $conta;
    }
    // O rastro do fluxo é o que o serviço limpa junto do registro.
    [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'gs');
    foreach (
        [
        'etapas' => tarefas::TABELA_ETAPA,
        'caixas' => 'local_gestaoacademica_caixa',
        'pareceres' => 'local_gestaoacademica_parecer',
        'movimentos' => 'local_gestaoacademica_movimento',
        'respostas' => 'local_gestaoacademica_resposta',
        ] as $rotulo => $tabela
    ) {
        try {
            $conta[$rotulo] = $DB->count_records_select($tabela, "enqueteid {$insql}", $params);
        } catch (\Throwable $e) {
            // Tabela/coluna diferente nesta instalação: o número é informativo.
            $conta[$rotulo] = -1;
        }
    }
    return $conta;
}

/**
 * Apaga um registro pela porta do serviço da modalidade.
 *
 * @param string $modalidade
 * @param int $enqueteid
 */
function gs_apagar(string $modalidade, int $enqueteid): void {
    global $DB;
    $tabelas = gs_tabelas($modalidade);
    if ($DB->record_exists($tabelas['tabela'], ['enqueteid' => $enqueteid])) {
        if ($modalidade === diarios::MODALIDADE) {
            diarios::excluir($enqueteid);
        } else {
            listas_presenca::excluir_lista($enqueteid);
        }
        return;
    }
    // Sem a linha da modalidade: sobra a `_enquete` e o fluxo dela.
    enquetes::excluir('enquete', $enqueteid);
}

/**
 * Apaga as filhas órfãs (registro sem a linha da modalidade) das duas tabelas.
 *
 * @return int linhas próprias removidas
 */
function gs_limpar_orfas(): int {
    global $DB;
    $removidas = 0;
    foreach ([diarios::MODALIDADE, listas_presenca::MODALIDADE] as $modalidade) {
        $tabelas = gs_tabelas($modalidade);
        $sql = "SELECT t.id
                  FROM {" . $tabelas['tabela'] . "} t
             LEFT JOIN {" . enquetes::TABELA_ENQUETE . "} e ON e.id = t.enqueteid
                 WHERE e.id IS NULL";
        $orfas = $DB->get_records_sql($sql);
        if (!$orfas) {
            continue;
        }
        $transacao = $DB->start_delegated_transaction();
        try {
            foreach ($orfas as $orfa) {
                foreach ($tabelas['filhos'] as $tabela => $campo) {
                    $DB->delete_records($tabela, [$campo => (int) $orfa->id]);
                }
                $DB->delete_records($tabelas['tabela'], ['id' => (int) $orfa->id]);
                $removidas++;
            }
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
    }
    return $removidas;
}

$confirmar = !empty($opcoes['confirmar']);
$antes = [];
foreach ($modalidades as $modalidade => $rotulo) {
    $antes[$modalidade] = gs_contar($modalidade, gs_ids($modalidade));
}

mtrace('Antes da exclusão:');
foreach ($modalidades as $modalidade => $rotulo) {
    $conta = $antes[$modalidade];
    $partes = [];
    foreach ($conta as $chave => $valor) {
        $partes[] = $chave . '=' . ($valor < 0 ? '?' : $valor);
    }
    mtrace('  ' . $rotulo . ': ' . implode(', ', $partes));
}

if (!$confirmar) {
    mtrace('');
    mtrace('Nada foi apagado. Rode com --confirmar para excluir (operação sem volta).');
    exit(0);
}

$total = 0;
$apagados = 0;
$erros = [];
foreach ($modalidades as $modalidade => $rotulo) {
    $ids = gs_ids($modalidade);
    $total += count($ids);
    mtrace('');
    mtrace('Apagando ' . count($ids) . ' registro(s) de ' . $rotulo . '…');
    foreach ($ids as $indice => $enqueteid) {
        try {
            gs_apagar($modalidade, $enqueteid);
            $apagados++;
        } catch (\Throwable $e) {
            $erros[] = $rotulo . ' #' . $enqueteid . ': ' . $e->getMessage();
        }
        if (($indice + 1) % 50 === 0) {
            mtrace('  ' . ($indice + 1) . '/' . count($ids));
        }
    }
}

$orfas = gs_limpar_orfas();
if ($orfas > 0) {
    mtrace('Linhas órfãs removidas (sem a enquete): ' . $orfas);
}

$depois = [];
foreach ($modalidades as $modalidade => $rotulo) {
    $depois[$modalidade] = gs_contar($modalidade, gs_ids($modalidade));
}

mtrace('');
mtrace('Depois da exclusão:');
foreach ($modalidades as $modalidade => $rotulo) {
    $conta = $depois[$modalidade];
    $partes = [];
    foreach ($conta as $chave => $valor) {
        $partes[] = $chave . '=' . ($valor < 0 ? '?' : $valor);
    }
    mtrace('  ' . $rotulo . ': ' . implode(', ', $partes));
}

mtrace('');
mtrace('Registros apagados: ' . $apagados . ' de ' . $total . '.');

if ($erros) {
    mtrace('Erros (' . count($erros) . '):');
    foreach (array_slice($erros, 0, 50) as $erro) {
        mtrace('  ' . $erro);
    }
    exit(1);
}

exit(0);
