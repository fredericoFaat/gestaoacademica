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
 * Fixtures de tentativas de questionário (AGENTS.md §20).
 *
 * Cria **novas tentativas finalizadas** nos quizzes que já têm tentativas dos
 * discentes de teste (`discente.teste*`), pela API do próprio quiz — inicia a
 * tentativa, responde cada questão de múltipla escolha e finaliza —, então a
 * nota da tentativa, a nota do quiz e o livro de notas do Moodle saem
 * corretos, como numa tentativa feita na tela. É o que alimenta a série por
 * tentativa do Perfil cognitivo, a TRI e o Diagnóstico discente.
 *
 * As respostas são determinísticas (mesmo comando, mesmos acertos): cada
 * discente tem uma habilidade fixa e melhora um pouco a cada tentativa nova.
 * As tentativas novas ficam datadas uma semana depois da anterior do mesmo
 * discente no quiz, sem passar de agora.
 *
 * Uso:
 *
 *     php local/gestaoacademica/cli/fixtures_tentativas.php
 *     php local/gestaoacademica/cli/fixtures_tentativas.php --tentativas=3
 *     php local/gestaoacademica/cli/fixtures_tentativas.php --quizzes=11,12
 *     php local/gestaoacademica/cli/fixtures_tentativas.php --limpar
 *
 * `--limpar` apaga, nos mesmos quizzes, as tentativas de número 2 em diante dos
 * discentes de teste (a primeira tentativa de cada um é preservada). Não usar
 * em site com dados reais de estudantes.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

use mod_quiz\quiz_attempt;
use mod_quiz\quiz_settings;

[$opcoes, $sobras] = cli_get_params(
    ['tentativas' => 1, 'quizzes' => '', 'datas' => '', 'limpar' => false, 'help' => false],
    ['h' => 'help']
);
if ($opcoes['help']) {
    echo "Cria novas tentativas finalizadas nos quizzes dos discentes de teste.\n\n"
        . "  --tentativas=N  tentativas novas por discente e quiz (padrão 1, até 10)\n"
        . "  --quizzes=ids   ids dos quizzes, separados por vírgula (padrão: todos com tentativa de teste)\n"
        . "  --datas=d/m/a,… uma tentativa por data (às 10h, um minuto entre discentes); substitui --tentativas\n"
        . "  --limpar        apaga as tentativas 2+ dos discentes de teste nesses quizzes\n";
    exit(0);
}

/** Prefixo do username dos discentes de teste. */
const GFT_PREFIXO = 'discente.teste';
/** Intervalo entre tentativas do mesmo discente no mesmo quiz. */
const GFT_INTERVALO = WEEKSECS;

global $DB;

$admin = get_admin();
\core\session\manager::set_user($admin);

$likes = $DB->sql_like('u.username', ':prefixo');
$discentes = $DB->get_records_sql(
    "SELECT u.* FROM {user} u WHERE u.deleted = 0 AND $likes ORDER BY u.id",
    ['prefixo' => GFT_PREFIXO . '%']
);
if (!$discentes) {
    cli_error('Nenhum discente de teste (' . GFT_PREFIXO . '*) encontrado.');
}

// Quizzes: os informados ou os que já têm tentativa finalizada de discente de teste.
[$uinsql, $uparams] = $DB->get_in_or_equal(array_keys($discentes), SQL_PARAMS_NAMED, 'u');
$quizids = array_filter(array_map('intval', explode(',', (string) $opcoes['quizzes'])));
if (!$quizids) {
    $quizids = $DB->get_fieldset_sql(
        "SELECT DISTINCT quiz FROM {quiz_attempts} WHERE userid $uinsql AND state = 'finished' AND preview = 0",
        $uparams
    );
}
if (!$quizids) {
    cli_error('Nenhum quiz com tentativa dos discentes de teste.');
}
sort($quizids);

if ($opcoes['limpar']) {
    $apagadas = 0;
    foreach ($quizids as $quizid) {
        $quiz = $DB->get_record('quiz', ['id' => $quizid], '*', MUST_EXIST);
        $tentativas = $DB->get_records_select(
            'quiz_attempts',
            "quiz = :quiz AND attempt > 1 AND userid $uinsql",
            ['quiz' => $quizid] + $uparams
        );
        foreach ($tentativas as $tentativa) {
            quiz_delete_attempt($tentativa, $quiz);
            $apagadas++;
        }
    }
    mtrace("Tentativas apagadas: $apagadas.");
    exit(0);
}

$novas = max(1, min(10, (int) $opcoes['tentativas']));

// Datas explícitas (dd/mm/aaaa, separadas por vírgula): uma tentativa nova em
// cada uma, às 10h do fuso do site. Substituem --tentativas e o intervalo.
$datas = [];
foreach (array_filter(array_map('trim', explode(',', (string) $opcoes['datas']))) as $texto) {
    $partes = explode('/', $texto);
    if (count($partes) !== 3 || !checkdate((int) $partes[1], (int) $partes[0], (int) $partes[2])) {
        cli_error("Data inválida: $texto (use dd/mm/aaaa).");
    }
    $datas[] = make_timestamp((int) $partes[2], (int) $partes[1], (int) $partes[0], 10, 0, 0);
}
sort($datas);
if ($datas) {
    $novas = count($datas);
}
$agora = time();
$criadas = 0;

// Habilidade fixa de cada discente (0,30 a 0,75), na ordem dos usernames.
$ordem = array_values($discentes);
$habilidade = [];
foreach ($ordem as $indice => $discente) {
    $habilidade[$discente->id] = 0.30 + 0.45 * ($indice / max(1, count($ordem) - 1));
}

foreach ($quizids as $quizid) {
    $quiz = $DB->get_record('quiz', ['id' => $quizid], 'id, name', MUST_EXIST);
    mtrace("Quiz $quizid — {$quiz->name}");
    foreach ($discentes as $discente) {
        $ultima = $DB->get_records(
            'quiz_attempts',
            ['quiz' => $quizid, 'userid' => $discente->id, 'preview' => 0],
            'attempt DESC',
            '*',
            0,
            1
        );
        $ultima = $ultima ? reset($ultima) : null;
        if (!$ultima) {
            continue; // Só quem já fez o quiz recebe tentativas novas.
        }
        if ($ultima->state !== quiz_attempt::FINISHED) {
            mtrace("  {$discente->username}: tentativa {$ultima->attempt} em aberto, ignorado.");
            continue;
        }

        \core\session\manager::set_user($discente);
        $quizobj = quiz_settings::create($quizid, $discente->id);
        $base = (int) ($ultima->timefinish ?: $ultima->timestart);

        // Posição do discente na lista (os ids vêm como texto do banco).
        $posicao = (int) array_search((int) $discente->id, array_map('intval', array_keys($discentes)), true);
        for ($n = 1; $n <= $novas; $n++) {
            $numero = (int) $ultima->attempt + 1;
            $quando = $datas
                ? min($agora - 300, $datas[$n - 1] + 60 * (int) $posicao)
                : min($agora - 60, $base + $n * GFT_INTERVALO);
            $acertos = gft_tentativa($quizobj, $discente, $numero, $ultima, $quando, $habilidade[$discente->id]);
            $ultima = $DB->get_record(
                'quiz_attempts',
                ['quiz' => $quizid, 'userid' => $discente->id, 'attempt' => $numero],
                '*',
                MUST_EXIST
            );
            $criadas++;
            mtrace(sprintf(
                '  %s: tentativa %d em %s — %s acerto(s), nota %s',
                $discente->username,
                $numero,
                userdate($quando, '%d/%m/%Y'),
                $acertos,
                format_float((float) $ultima->sumgrades, 2)
            ));
        }
    }
}

\core\session\manager::set_user($admin);
mtrace("Tentativas criadas: $criadas.");

/**
 * Cria, responde e finaliza uma tentativa.
 *
 * Cada questão é acertada quando o sorteio determinístico do par discente ×
 * questão × tentativa fica abaixo da probabilidade (habilidade + 0,08 por
 * tentativa depois da primeira); errada, marca a primeira alternativa errada.
 *
 * @param quiz_settings $quizobj
 * @param stdClass $discente
 * @param int $numero número da nova tentativa
 * @param stdClass $anterior tentativa anterior (para "cada tentativa parte da anterior")
 * @param int $quando horário da tentativa
 * @param float $habilidade
 * @return int acertos
 */
function gft_tentativa(
    quiz_settings $quizobj,
    stdClass $discente,
    int $numero,
    stdClass $anterior,
    int $quando,
    float $habilidade
): int {
    $quba = question_engine::make_questions_usage_by_activity('mod_quiz', $quizobj->get_context());
    $quba->set_preferred_behaviour($quizobj->get_quiz()->preferredbehaviour);
    $tentativa = quiz_create_attempt($quizobj, $numero, $anterior, $quando, false, $discente->id);
    $tentativa = quiz_start_new_attempt($quizobj, $quba, $tentativa, $numero, $quando);
    $tentativa = quiz_attempt_save_started($quizobj, $quba, $tentativa);

    $objeto = quiz_attempt::create($tentativa->id);
    $chance = min(0.95, $habilidade + 0.08 * ($numero - 1));
    $respostas = [];
    $acertos = 0;
    foreach ($objeto->get_slots() as $slot) {
        $questao = $objeto->get_question_attempt($slot)->get_question();
        if (!$questao instanceof qtype_multichoice_single_question) {
            continue; // Os quizzes de teste são de múltipla escolha com uma resposta.
        }
        $sorteio = (crc32("{$discente->id}:{$questao->id}:{$numero}") % 1000) / 1000;
        $certa = null;
        $errada = null;
        foreach ($questao->answers as $alternativa) {
            if ((float) $alternativa->fraction > 0.99 && $certa === null) {
                $certa = $alternativa;
            } else if ((float) $alternativa->fraction <= 0 && $errada === null) {
                $errada = $alternativa;
            }
        }
        $acerta = $sorteio < $chance && $certa !== null;
        $escolhida = $acerta ? $certa : ($errada ?? $certa);
        if ($escolhida === null) {
            continue;
        }
        $acertos += $acerta ? 1 : 0;
        // Formato que `prepare_simulated_post_data()` da múltipla escolha compara.
        $respostas[$slot] = ['answer' => clean_param($escolhida->answer, PARAM_NOTAGS)];
    }

    // Respostas um minuto depois do início; finalização dois minutos depois.
    $objeto->process_submitted_actions($quando + 60, false, $respostas);
    $objeto->process_finish($quando + 120, false);
    return $acertos;
}
