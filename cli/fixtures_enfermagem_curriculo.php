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
 * Fixtures do currículo de enfermagem (AGENTS.md §20).
 *
 * Monta o **Currículo de Enfermagem** com as quatro unidades didáticas já
 * cadastradas (Fundamentos de Enfermagem, Anatomia e Fisiologia Humana, Saúde
 * Coletiva e Epidemiologia e Enfermagem em Saúde da Mulher e da Criança),
 * vinculando cada unidade ao **curso do Moodle** dela e ligando a avaliação da
 * unidade aos **dois quizzes** desse curso.
 *
 * A gravação passa pelas portas de escrita reais (`curriculos::salvar_curriculo()`,
 * `salvar_vinculos()` e `salvar_avaliacao_tipo()`), então o resultado é o mesmo
 * que a tela da Gestão produziria: vínculo com carga horária, módulo, período e
 * `courseids`, mais uma avaliação (`Avaliação_`) por unidade com `quizids`.
 *
 * O currículo é identificado pelo Título `Currículo de Enfermagem` e é o único
 * que `--limpar` apaga — as unidades, os cursos e os quizzes não são tocados.
 * Rodar de novo apaga e recria apenas esse currículo.
 *
 * **Não usar em site com dados reais de estudantes**: o fixture grava no banco
 * do site.
 *
 * Uso (a partir da raiz do Moodle):
 *
 *     php local/gestaoacademica/cli/fixtures_enfermagem_curriculo.php
 *     php local/gestaoacademica/cli/fixtures_enfermagem_curriculo.php --limpar
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

global $DB, $USER;

use local_gestaoacademica\local\servicos\curriculos;
use local_gestaoacademica\local\servicos\unidades;

/** Título (código) do currículo criado pelo fixture. */
const GFECUR_TITULO = 'Currículo de Enfermagem';

/** Data de início do currículo, no formato aceito pelo serviço. */
const GFECUR_DATA = '01/02/2026';

/** Idnumber do curso do Moodle criado pelo fixture de cursos. */
const GFECUR_CURSO = 'GFEC-';

/**
 * Unidades didáticas do currículo, com o semestre de cada uma.
 *
 * @return array<string, array{semestre: int, carga: int}>
 */
function gfecur_plano(): array {
    return [
        'FUNENF' => ['semestre' => 1, 'carga' => 80],
        'ANAFIS' => ['semestre' => 1, 'carga' => 80],
        'SAUCOL' => ['semestre' => 2, 'carga' => 80],
        'SAUMUC' => ['semestre' => 2, 'carga' => 80],
    ];
}

/**
 * Reaproveita um cadastro pelo Título ou cria com o Título dado.
 *
 * @param string $tabela
 * @param string $titulo
 * @param callable $criar devolve o id criado
 * @return int
 */
function gfecur_reaproveitar(string $tabela, string $titulo, callable $criar): int {
    global $DB;

    $registro = $DB->get_record_select(
        $tabela,
        'LOWER(title) = :titulo',
        ['titulo' => \core_text::strtolower($titulo)],
        'id',
        IGNORE_MULTIPLE
    );
    if ($registro) {
        return (int) $registro->id;
    }
    return $criar();
}

/**
 * Módulo do currículo: reaproveita "Módulo de Enfermagem" ou cria.
 *
 * @param int $userid
 * @return int
 */
function gfecur_modulo(int $userid): int {
    return gfecur_reaproveitar(
        curriculos::TABELA_MODULO,
        'Módulo de Enfermagem',
        static fn(): int => curriculos::salvar_modulo(['title' => 'Módulo de Enfermagem'], $userid)
    );
}

/**
 * Período do semestre: reaproveita um período já cadastrado ("1º semestre"...)
 * ou cria "Período de Enfermagem N".
 *
 * @param int $semestre
 * @param int $userid
 * @return int
 */
function gfecur_periodo(int $semestre, int $userid): int {
    global $DB;

    foreach ($DB->get_records(curriculos::TABELA_PERIODO, null, 'id ASC', 'id, title') as $periodo) {
        $titulo = \core_text::strtolower($periodo->title);
        foreach ([$semestre . 'º', $semestre . 'o', $semestre . '°'] as $prefixo) {
            if (strpos($titulo, $prefixo) === 0) {
                return (int) $periodo->id;
            }
        }
    }
    return curriculos::salvar_periodo(['title' => 'Período de Enfermagem ' . $semestre], $userid);
}

/**
 * Modalidade de avaliação: reaproveita uma "somativa" ou cria "Avaliação somativa".
 *
 * @param int $userid
 * @return int
 */
function gfecur_avaliacao_tipo(int $userid): int {
    global $DB;

    foreach ($DB->get_records(curriculos::TABELA_AVALIACAO_TIPO, null, 'id ASC', 'id, title') as $tipo) {
        if (strpos(\core_text::strtolower($tipo->title), 'somativ') !== false) {
            return (int) $tipo->id;
        }
    }
    return curriculos::salvar_avaliacao_tipo(['title' => 'Avaliação somativa'], $userid);
}

/**
 * Unidade didática do fixture, pela sigla (com o Título como reserva).
 *
 * @param string $sigla
 * @return stdClass
 */
function gfecur_unidade(string $sigla): stdClass {
    global $DB;

    $unidade = $DB->get_record(unidades::TABELA_UNIDADE, ['sigla' => $sigla], '*', IGNORE_MULTIPLE);
    if (!$unidade) {
        $unidade = $DB->get_record_select(
            unidades::TABELA_UNIDADE,
            $DB->sql_like('title', ':titulo', false),
            ['titulo' => '%' . $sigla . '%'],
            '*',
            IGNORE_MULTIPLE
        );
    }
    if (!$unidade) {
        cli_error('Unidade didática não encontrada para a sigla ' . $sigla
            . '. Rode antes o fixture das unidades de enfermagem.');
    }
    return $unidade;
}

/**
 * Curso do Moodle da unidade: idnumber do fixture de cursos, nome completo da
 * unidade (o curso pode ter sido renomeado) ou o shortname.
 *
 * @param string $sigla
 * @param stdClass $unidade
 * @return stdClass
 */
function gfecur_curso(string $sigla, stdClass $unidade): stdClass {
    global $DB;

    $tentativas = [
        ['idnumber' => GFECUR_CURSO . $sigla],
        ['fullname' => (string) $unidade->title],
        ['shortname' => 'ENF-' . $sigla],
        ['shortname' => $sigla],
    ];
    foreach ($tentativas as $condicao) {
        $curso = $DB->get_records('course', $condicao, 'id ASC', '*', 0, 1);
        if ($curso) {
            return reset($curso);
        }
    }
    cli_error('Curso do Moodle não encontrado para a unidade ' . $unidade->title
        . '. Rode antes o fixture dos cursos de enfermagem.');
}

/**
 * Os quizzes do curso, em ordem de id.
 *
 * @param int $courseid
 * @return stdClass[]
 */
function gfecur_quizzes(int $courseid): array {
    global $DB;

    return array_values($DB->get_records('quiz', ['course' => $courseid], 'id ASC', 'id, name'));
}

/**
 * Ementas que citam a unidade didática.
 *
 * @param int $unidadeid
 * @return int[]
 */
function gfecur_ementas(int $unidadeid): array {
    global $DB;

    $ids = [];
    foreach ($DB->get_records(unidades::TABELA_EMENTA, null, 'id ASC', 'id, unidadecurricularids') as $ementa) {
        if (
            in_array(
                $unidadeid,
                array_map('intval', json_decode((string) $ementa->unidadecurricularids, true) ?: []),
                true
            )
        ) {
            $ids[] = (int) $ementa->id;
        }
    }
    return $ids;
}

/**
 * Apaga somente o currículo criado pelo fixture.
 *
 * @param int $userid
 * @return int total removido
 */
function gfecur_limpar(int $userid): int {
    global $DB;

    $removidos = 0;
    foreach ($DB->get_records(curriculos::TABELA_CURRICULO, ['title' => GFECUR_TITULO], 'id ASC', 'id') as $registro) {
        curriculos::excluir(curriculos::CURRICULO, (int) $registro->id, $userid);
        $removidos++;
    }
    return $removidos;
}

// Opções da linha de comando.
[$opcoes, $resto] = cli_get_params(['help' => false, 'limpar' => false], ['h' => 'help']);

if ($resto) {
    cli_error('Argumentos desconhecidos: ' . implode(' ', $resto));
}

if (!empty($opcoes['help'])) {
    echo <<<TEXTO
Cria (ou recria) o currículo de enfermagem, com as unidades didáticas, os cursos
do Moodle e os quizzes das avaliações.

  --limpar      só apaga o currículo criado pelo fixture
  -h, --help    esta ajuda

TEXTO;
    exit(0);
}

$admins = array_values(get_admins());
if (!$admins) {
    cli_error('Nenhum administrador encontrado: o fixture precisa de um autor.');
}
$USER = $DB->get_record('user', ['id' => (int) $admins[0]->id], '*', MUST_EXIST);

if (!empty($opcoes['limpar'])) {
    cli_writeln('Currículos removidos: ' . gfecur_limpar((int) $USER->id));
    exit(0);
}

cli_writeln('Limpando o currículo anterior do fixture...');
$removidos = gfecur_limpar((int) $USER->id);
if ($removidos) {
    cli_writeln('  currículo(s) removido(s): ' . $removidos);
}

$moduloid = gfecur_modulo((int) $USER->id);
$avaliacaotipoid = gfecur_avaliacao_tipo((int) $USER->id);

$linhas = [];
$resumo = [];
foreach (gfecur_plano() as $sigla => $plano) {
    $unidade = gfecur_unidade($sigla);
    $curso = gfecur_curso($sigla, $unidade);
    $quizzes = gfecur_quizzes((int) $curso->id);
    if (!$quizzes) {
        cli_error('O curso ' . $curso->fullname . ' não tem quiz: rode o fixture dos cursos antes.');
    }
    $quizzes = array_slice($quizzes, 0, 2);

    $periodoid = gfecur_periodo((int) $plano['semestre'], (int) $USER->id);
    $linhas[] = [
        'unidadecurricularid' => (int) $unidade->id,
        'cargahoraria' => (int) $plano['carga'],
        'campo' => 'geral',
        'modulotipoid' => $moduloid,
        'periodotipoid' => $periodoid,
        'courseids' => [(int) $curso->id],
        'avaliacoes' => [[
            'avaliacaotipoid' => $avaliacaotipoid,
            'ementaids' => gfecur_ementas((int) $unidade->id),
            'quizids' => array_map(static fn(stdClass $quiz): int => (int) $quiz->id, $quizzes),
            'sigla' => 'AV' . count($linhas) + 1,
        ]],
    ];
    $resumo[] = [
        'sigla' => $sigla,
        'unidade' => (string) $unidade->title,
        'curso' => (string) $curso->fullname,
        'courseid' => (int) $curso->id,
        'quizzes' => array_map(static fn(stdClass $quiz): string => $quiz->name, $quizzes),
        'semestre' => (int) $plano['semestre'],
    ];
}

$curriculoid = curriculos::salvar_curriculo([
    'title' => GFECUR_TITULO,
    'datainicio' => GFECUR_DATA,
], (int) $USER->id);

$gravados = curriculos::salvar_vinculos($curriculoid, $linhas, (int) $USER->id);

cli_writeln('');
cli_writeln('Currículo criado: ' . GFECUR_TITULO . ' (id ' . $curriculoid . ')');
cli_writeln('Vínculos gravados: ' . $gravados);
foreach ($resumo as $item) {
    cli_writeln('  ' . $item['sigla'] . ' — ' . $item['unidade']);
    cli_writeln('      curso: ' . $item['curso'] . ' (id ' . $item['courseid'] . ')');
    cli_writeln('      quizzes: ' . implode('; ', $item['quizzes']));
    cli_writeln('      semestre: ' . $item['semestre'] . ', 80 h');
}

// Conferência do que foi gravado: o fixture só termina em sucesso se as quatro
// unidades estiverem vinculadas ao curso e as quatro avaliações aos dois quizzes.
$vinculos = $DB->get_records(curriculos::TABELA_VINCULO, ['curriculoid' => $curriculoid], 'id ASC');
$avaliacoes = $DB->get_records(curriculos::TABELA_AVALIACAO, null, 'id ASC');
$avaliacoes = array_filter($avaliacoes, static function (stdClass $avaliacao) use ($vinculos): bool {
    return isset($vinculos[(int) $avaliacao->vinculoid]);
});

$semcurso = 0;
foreach ($vinculos as $vinculo) {
    if (!json_decode((string) $vinculo->courseids, true)) {
        $semcurso++;
    }
}
$semquizzes = 0;
foreach ($avaliacoes as $avaliacao) {
    if (count(array_filter((array) json_decode((string) $avaliacao->quizids, true))) < 2) {
        $semquizzes++;
    }
}

cli_writeln('');
cli_writeln('Conferência:');
cli_writeln('  vínculos: ' . count($vinculos) . ' (sem curso: ' . $semcurso . ')');
cli_writeln('  avaliações: ' . count($avaliacoes) . ' (sem dois quizzes: ' . $semquizzes . ')');

if (count($vinculos) !== 4 || count($avaliacoes) !== 4 || $semcurso || $semquizzes) {
    cli_error('A conferência falhou: o currículo não ficou com as quatro unidades, cursos e quizzes.');
}

cli_writeln('');
cli_writeln('Onde ver: Gestão → Curricular → Currículo (Design de currículo e Matriz) e Livro de notas.');
cli_writeln('Para apagar depois: php local/gestaoacademica/cli/fixtures_enfermagem_curriculo.php --limpar');
