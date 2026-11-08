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
 * Fixtures das avaliações da aprendizagem (AGENTS.md §20).
 *
 * Cria dez avaliações de teste pela porta real (`curriculos::salvar_avaliacao()`),
 * reusando as unidades didáticas que já têm ementa e as modalidades de avaliação
 * cadastradas: variam sigla, descrição, unidade, ementas e modalidades, e as duas
 * últimas nascem sem ementa (o Livro de notas cai na coluna única da
 * unidade). Nada é gravado por fora do serviço.
 *
 * Os registros nascem com a descrição `[TESTE] …` e o código automático
 * `Avaliação_` + 4 números. O script limpa os próprios registros antes de
 * recriar, então rodar de novo não duplica nada; `--limpar` só apaga.
 *
 * **Não usar em site com dados reais de estudantes**: o fixture grava no banco
 * do site, como o `fixtures_cognitivo.php` e o `fixtures_enquetes.php`.
 *
 * Uso:
 *
 *     php local/gestaoacademica/cli/fixtures_avaliacoes.php
 *     php local/gestaoacademica/cli/fixtures_avaliacoes.php --limpar
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use local_gestaoacademica\local\servicos\comum;
use local_gestaoacademica\local\servicos\curriculos;
use local_gestaoacademica\local\servicos\unidades;

global $DB, $USER;

/** Prefixo da descrição de todos os registros criados. */
const GFA_PREFIXO = '[TESTE] ';

/** Quantidade de avaliações criadas por execução. */
const GFA_QUANTIDADE = 10;

[$opcoes, $resto] = cli_get_params(
    ['limpar' => false, 'help' => false],
    ['h' => 'help']
);

if ($opcoes['help']) {
    cli_writeln('Uso: php local/gestaoacademica/cli/fixtures_avaliacoes.php [--limpar]');
    cli_writeln('Cria dez avaliações da aprendizagem de teste; --limpar só remove as criadas por este fixture.');
    exit(0);
}

$USER = get_admin();

/**
 * Remove as avaliações criadas por este fixture.
 *
 * @return int Quantidade removida.
 */
function gfa_limpar(): int {
    global $DB, $USER;
    $registros = $DB->get_records_select(
        curriculos::TABELA_AVALIACAO,
        $DB->sql_like('description', ':prefixo'),
        ['prefixo' => GFA_PREFIXO . '%'],
        'id ASC',
        'id'
    );
    foreach ($registros as $registro) {
        curriculos::excluir('avaliacao', (int) $registro->id, (int) $USER->id);
    }
    return count($registros);
}

cli_heading('Avaliações da aprendizagem — fixture');

$removidas = gfa_limpar();
if ($removidas > 0) {
    cli_writeln("Removidas {$removidas} avaliação(ões) de execuções anteriores.");
}
if ($opcoes['limpar']) {
    cli_writeln('Nada foi criado (--limpar).');
    exit(0);
}

// Unidades que já têm ementa: a avaliação pode recortar a nota por unidade e
// por ementa, e o serviço recusa ementa que não cita a unidade escolhida.
$ementasPorUnidade = [];
foreach ($DB->get_records(unidades::TABELA_EMENTA, null, 'id ASC', 'id, unidadecurricularids') as $ementa) {
    foreach (comum::ids_array($ementa->unidadecurricularids) as $unidadeid) {
        $ementasPorUnidade[$unidadeid][] = (int) $ementa->id;
    }
}
$unidadesDisponiveis = [];
foreach ($DB->get_records(unidades::TABELA_UNIDADE, null, 'id ASC', 'id, title') as $unidade) {
    if (!empty($ementasPorUnidade[(int) $unidade->id])) {
        $unidadesDisponiveis[] = $unidade;
    }
    if (count($unidadesDisponiveis) === 3) {
        break;
    }
}

$tipos = array_values($DB->get_records(curriculos::TABELA_AVALIACAO_TIPO, null, 'id ASC', 'id, title', 0, 3));

if (!$unidadesDisponiveis) {
    cli_error('Nenhuma unidade didática com ementa cadastrada: cadastre uma unidade e uma ementa antes do fixture.');
}
if (!$tipos) {
    cli_error('Nenhuma modalidade de avaliação cadastrada: cadastre ao menos uma antes do fixture.');
}

$criadas = [];
for ($i = 1; $i <= GFA_QUANTIDADE; $i++) {
    $unidade = $unidadesDisponiveis[($i - 1) % count($unidadesDisponiveis)];
    $unidadeid = (int) $unidade->id;
    // As duas últimas nascem sem ementa: a nota fica só na unidade didática.
    $ementaids = $i <= 8 ? array_slice($ementasPorUnidade[$unidadeid], 0, 2) : [];
    // Alterna uma e duas modalidades para a lista e o detalhe mostrarem a relação.
    $tipoids = $i % 4 === 0 && count($tipos) > 1
        ? [(int) $tipos[0]->id, (int) $tipos[1]->id]
        : [(int) $tipos[($i - 1) % count($tipos)]->id];

    $id = curriculos::salvar_avaliacao([
        'description' => GFA_PREFIXO . 'Avaliação da aprendizagem de teste ' . sprintf('%02d', $i) . '.',
        'sigla' => sprintf('TST%02d', $i),
        'unidadecurricularids' => [$unidadeid],
        'ementaids' => $ementaids,
        'avaliacaotipoids' => $tipoids,
        'quizids' => [],
    ], (int) $USER->id);

    $criadas[] = $DB->get_record(curriculos::TABELA_AVALIACAO, ['id' => $id], '*', MUST_EXIST);
}

cli_writeln('');
cli_writeln(sprintf('%-22s %-6s %-28s %-18s %s', 'Título', 'Sigla', 'Unidade didática', 'Ementas', 'Modalidades'));
foreach ($criadas as $avaliacao) {
    $unidadeids = comum::ids_array($avaliacao->unidadecurricularids);
    $unidade = $DB->get_field(unidades::TABELA_UNIDADE, 'title', ['id' => reset($unidadeids)], IGNORE_MISSING);
    $ementaids = comum::ids_array($avaliacao->ementaids);
    $nomesEmentas = [];
    foreach ($ementaids as $ementaid) {
        $nomesEmentas[] = (string) $DB->get_field(unidades::TABELA_EMENTA, 'title', ['id' => $ementaid], IGNORE_MISSING);
    }
    $tipoids = comum::ids_array($avaliacao->avaliacaotipoids);
    $nomesTipos = [];
    foreach ($tipoids as $tipoid) {
        $nomesTipos[] = (string) $DB->get_field(curriculos::TABELA_AVALIACAO_TIPO, 'title', ['id' => $tipoid], IGNORE_MISSING);
    }
    cli_writeln(sprintf(
        '%-22s %-6s %-28s %-18s %s',
        $avaliacao->title,
        $avaliacao->sigla,
        \core_text::substr((string) $unidade, 0, 27),
        $nomesEmentas ? implode(', ', array_map(fn($n) => \core_text::substr($n, 0, 14), $nomesEmentas)) : '—',
        implode(', ', $nomesTipos)
    ));
}

cli_writeln('');
cli_writeln('Criadas ' . count($criadas) . ' avaliações da aprendizagem de teste.');
cli_writeln('Para remover: php local/gestaoacademica/cli/fixtures_avaliacoes.php --limpar');
