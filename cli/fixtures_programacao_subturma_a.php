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
 * Fixtures dos eventos da Agenda Subturma A 2027 (AGENTS.md §20).
 *
 * Cada evento da programação da agenda recebe:
 *
 * - as **unidades didáticas do curso relacionado com a agenda**: o curso do
 *   Moodle guardado na agenda → vínculos do curso → currículo → unidades
 *   didáticas do currículo ligadas a esse curso;
 * - as **subturmas herdadas do projeto pedagógico** do evento (ou do projeto do
 *   currículo do curso da agenda): projeto → `_curso_vinculo.turmaids` →
 *   `_subturma.turmaids`, a mesma cadeia da tela de programação. Quando o Título
 *   da agenda cita uma subturma herdada ("Subturma A 2027"), só ela é gravada:
 *   o evento da agenda da Subturma A não deve arrastar a Subturma B;
 * - os **docentes designados** nas unidades didáticas do evento, pela leitura de
 *   `listas_presenca::docentes_das_unidades()` (designação de docente em vigor),
 *   que é a mesma regra do formulário.
 *
 * A atualização é feita **no próprio evento** (`unidadeids`, `subturmaids` e
 * `docenteids`), preservando o id, o nome, o horário e as demais escolhas:
 * `programacao::salvar_programacao()` substitui dias e eventos e mudaria os ids,
 * que aparecem no snapshot das listas de presença e dos diários de instrução. As
 * referências são conferidas contra o cadastro antes da gravação.
 *
 * **Não usar em site com dados reais de estudantes**: o fixture grava no banco
 * do site.
 *
 * Uso (a partir da raiz do Moodle):
 *
 *     php local/gestaoacademica/cli/fixtures_programacao_subturma_a.php
 *     php local/gestaoacademica/cli/fixtures_programacao_subturma_a.php --limpar
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

global $DB;

/** Título da agenda alvo. */
const GFEPROG_TITULO = 'Agenda Subturma A 2027';

/**
 * Agenda alvo, pelo Título (sem diferenciar maiúsculas).
 *
 * @return stdClass
 */
function gfeprog_agenda(): stdClass {
    global $DB;

    $agenda = $DB->get_record_select(
        'local_gestaoacademica_agenda',
        'LOWER(title) = :titulo',
        ['titulo' => \core_text::strtolower(GFEPROG_TITULO)],
        '*',
        IGNORE_MULTIPLE
    );
    if (!$agenda) {
        cli_error('Agenda não encontrada: ' . GFEPROG_TITULO . '.');
    }
    return $agenda;
}

/**
 * Lista de ids de uma coluna JSON, sem duplicatas e sem valores <= 0.
 *
 * @param mixed $valor JSON em texto ou lista já decodificada
 * @return int[]
 */
function gfeprog_ids($valor): array {
    $lista = is_array($valor) ? $valor : (json_decode((string) $valor, true) ?: []);
    $ids = [];
    foreach ($lista as $id) {
        $id = (int) $id;
        if ($id > 0) {
            $ids[$id] = $id;
        }
    }
    return array_values($ids);
}

/**
 * Unidades didáticas do currículo ligadas ao curso do Moodle.
 *
 * A relação unidade → curso do Moodle está em `_curriculo_vinculo.courseids`
 * (o vínculo da unidade no currículo guarda os cursos aos quais ela pertence).
 * A unidade entra quando o curso aparece nessa lista; sem nenhuma marcação
 * (vínculo antigo), entra o currículo do vínculo de curso daquele curso.
 *
 * @param int $courseid
 * @return int[]
 */
function gfeprog_unidades(int $courseid): array {
    global $DB;

    if ($courseid <= 0) {
        cli_error('A agenda não tem curso do Moodle: não há de onde herdar as unidades didáticas.');
    }
    if (!$DB->record_exists('course', ['id' => $courseid])) {
        cli_error('O curso do Moodle da agenda não existe: ' . $courseid . '.');
    }

    $unidades = [];
    foreach (
        $DB->get_records(
            'local_gestaoacademica_curriculo_vinculo',
            null,
            'id ASC',
            'id, curriculoid, unidadecurricularid, courseids'
        ) as $vinculo
    ) {
        if (in_array($courseid, gfeprog_ids($vinculo->courseids ?? ''), true)) {
            $unidades[(int) $vinculo->unidadecurricularid] = true;
        }
    }
    if (!$unidades) {
        // Reserva: todas as unidades do currículo do vínculo de curso do Moodle.
        $curriculoids = [];
        foreach (
            $DB->get_records(
                'local_gestaoacademica_curso_vinculo',
                ['cursoid' => $courseid],
                'id ASC',
                'id, curriculoid'
            ) as $vinculo
        ) {
            $curriculoids[(int) $vinculo->curriculoid] = true;
        }
        foreach (
            $DB->get_records(
                'local_gestaoacademica_curriculo_vinculo',
                null,
                'id ASC',
                'id, curriculoid, unidadecurricularid'
            ) as $vinculo
        ) {
            if (isset($curriculoids[(int) $vinculo->curriculoid])) {
                $unidades[(int) $vinculo->unidadecurricularid] = true;
            }
        }
    }
    if (!$unidades) {
        cli_error('Nenhuma unidade didática vinculada ao curso ' . $courseid . '.');
    }
    // A unidade precisa existir de verdade: a lista JSON dos vínculos pode citar id excluído.
    foreach (array_keys($unidades) as $unidadeid) {
        if (!$DB->record_exists('local_gestaoacademica_unidade_curricular', ['id' => $unidadeid])) {
            cli_error('Unidade didática inexistente no vínculo do currículo: ' . $unidadeid . '.');
        }
    }
    return array_map('intval', array_keys($unidades));
}

/**
 * Projeto pedagógico do evento.
 *
 * O evento gravado sem projeto (importação antiga de CSV ou evento criado antes
 * do vínculo do curso) herda o projeto pelo **currículo do curso da agenda**:
 * o curso do Moodle aparece em `_curriculo_vinculo.courseids`, o currículo está
 * em `_curso_vinculo` e é dele que sai o projeto — a mesma cadeia da tela. O
 * `cursoid` de `_curso_vinculo` é o curso **acadêmico**, não o curso do Moodle,
 * então não serve para esta busca. Sem curso na agenda, vale o currículo das
 * unidades didáticas do evento.
 *
 * @param stdClass $evento
 * @param stdClass $agenda
 * @return int
 */
function gfeprog_projeto(stdClass $evento, stdClass $agenda): int {
    global $DB;

    $projetoid = (int) ($evento->projetoid ?? 0);
    if ($projetoid > 0) {
        return $projetoid;
    }

    $curriculoids = [];
    $courseid = (int) $agenda->courseid;
    if ($courseid > 0) {
        foreach (
            $DB->get_records(
                'local_gestaoacademica_curriculo_vinculo',
                null,
                'id ASC',
                'id, curriculoid, courseids'
            ) as $vinculo
        ) {
            if (in_array($courseid, gfeprog_ids($vinculo->courseids ?? ''), true)) {
                $curriculoids[(int) $vinculo->curriculoid] = true;
            }
        }
    }
    if (!$curriculoids) {
        // Reserva: o currículo das unidades didáticas do evento.
        foreach (gfeprog_ids($evento->unidadeids ?? '') as $unidadeid) {
            foreach (
                $DB->get_records(
                    'local_gestaoacademica_curriculo_vinculo',
                    ['unidadecurricularid' => $unidadeid],
                    'id ASC',
                    'id, curriculoid'
                ) as $vinculo
            ) {
                $curriculoids[(int) $vinculo->curriculoid] = true;
            }
        }
    }
    if (!$curriculoids) {
        return 0;
    }

    [$insql, $params] = $DB->get_in_or_equal(array_keys($curriculoids), SQL_PARAMS_NAMED, 'cur');
    $vinculos = $DB->get_records_select(
        'local_gestaoacademica_curso_vinculo',
        "curriculoid $insql AND projetoid > 0",
        $params,
        'id ASC',
        'id, projetoid',
        0,
        1
    );
    $vinculo = reset($vinculos);
    return $vinculo ? (int) $vinculo->projetoid : 0;
}

/**
 * Subturmas herdadas de um projeto pedagógico.
 *
 * Projeto → turmas do vínculo do curso (`_curso_vinculo.turmaids`) → subturmas
 * que citam alguma dessas turmas (`_subturma.turmaids`). As duas pontas são JSON,
 * então a interseção é feita em PHP, como em `programacao::heranca_por_projeto()`.
 *
 * Quando o Título da agenda cita uma das subturmas herdadas ("Subturma A
 * 2027"), só ela é gravada: o evento da agenda da Subturma A não deve arrastar
 * a Subturma B da mesma turma. Sem citação, entram todas as herdadas.
 *
 * @param int $projetoid
 * @param string $tituloagenda
 * @return int[]
 */
function gfeprog_subturmas(int $projetoid, string $tituloagenda = ''): array {
    global $DB;

    if ($projetoid <= 0) {
        return [];
    }
    $turmaids = [];
    foreach (
        $DB->get_records(
            'local_gestaoacademica_curso_vinculo',
            ['projetoid' => $projetoid],
            'id ASC',
            'id, turmaids'
        ) as $vinculo
    ) {
        foreach (gfeprog_ids($vinculo->turmaids ?? '') as $turmaid) {
            $turmaids[$turmaid] = $turmaid;
        }
    }
    if (!$turmaids) {
        return [];
    }
    $subturmas = [];
    $citadas = [];
    $titulo = \core_text::strtolower($tituloagenda);
    foreach ($DB->get_records('local_gestaoacademica_subturma', null, 'title ASC', 'id, title, turmaids') as $subturma) {
        if (!array_intersect(gfeprog_ids($subturma->turmaids ?? ''), $turmaids)) {
            continue;
        }
        $subturmas[] = (int) $subturma->id;
        $nome = \core_text::strtolower((string) $subturma->title);
        if ($titulo !== '' && $nome !== '' && str_contains($titulo, $nome)) {
            $citadas[] = (int) $subturma->id;
        }
    }
    return $citadas ?: $subturmas;
}

/**
 * Eventos da programação da agenda, em ordem de dia e horário.
 *
 * @param int $agendaid
 * @return stdClass[]
 */
function gfeprog_eventos(int $agendaid): array {
    global $DB;

    $sql = "SELECT e.id, e.name, e.starttime, e.endtime, e.unidadeids, e.subturmaids,
                   e.docenteids, e.projetoid, d.data
              FROM {local_gestaoacademica_programacao_evento} e
              JOIN {local_gestaoacademica_programacao_dia} d ON d.id = e.diaid
              JOIN {local_gestaoacademica_programacao} p ON p.id = d.programacaoid
             WHERE p.agendaid = :agendaid
          ORDER BY d.data ASC, e.starttime ASC, e.id ASC";
    return array_values($DB->get_records_sql($sql, ['agendaid' => $agendaid]));
}

/**
 * Grava unidades, subturmas e docentes no evento, sem recriar dias nem eventos.
 *
 * @param stdClass $evento
 * @param int[] $unidades
 * @param int[] $subturmas
 * @param int[] $docentes
 */
function gfeprog_gravar(stdClass $evento, array $unidades, array $subturmas, array $docentes): void {
    global $DB;

    $DB->update_record('local_gestaoacademica_programacao_evento', (object) [
        'id' => (int) $evento->id,
        'unidadeids' => json_encode(array_values($unidades)),
        'subturmaids' => json_encode(array_values($subturmas)),
        'docenteids' => json_encode(array_values($docentes)),
        'timemodified' => time(),
    ]);
}

// Opções da linha de comando.
[$opcoes, $resto] = cli_get_params(['help' => false, 'limpar' => false], ['h' => 'help']);

if ($resto) {
    cli_error('Argumentos desconhecidos: ' . implode(' ', $resto));
}

if (!empty($opcoes['help'])) {
    echo <<<TEXTO
Vincula as unidades didáticas, as subturmas e os docentes do curso da agenda a todos os eventos.

  --limpar      só esvazia as unidades, as subturmas e os docentes dos eventos desta agenda
  -h, --help    esta ajuda

TEXTO;
    exit(0);
}

$agenda = gfeprog_agenda();
$eventos = gfeprog_eventos((int) $agenda->id);
if (!$eventos) {
    cli_error('A agenda ' . $agenda->title . ' não tem eventos na programação.');
}

if (!empty($opcoes['limpar'])) {
    foreach ($eventos as $evento) {
        gfeprog_gravar($evento, [], [], []);
    }
    cli_writeln('Eventos sem unidades, subturmas e docentes: ' . count($eventos));
    exit(0);
}

$courseid = (int) $agenda->courseid;
$unidades = gfeprog_unidades($courseid);
$unidadeids = $unidades;

// Docentes designados nas unidades do evento: a mesma leitura do formulário da
// lista de presença (designação de docente em vigor).
$docentes = [];
foreach (\local_gestaoacademica\local\servicos\listas_presenca::docentes_das_unidades($unidadeids) as $docente) {
    $docentes[] = (int) $docente['id'];
}
if (!$docentes) {
    cli_error('Nenhum docente com designação em vigor nas unidades do curso '
        . $courseid . ': cadastre a designação antes de rodar o fixture.');
}

$nomesunidades = [];
foreach ($unidades as $unidadeid) {
    $nomesunidades[] = $unidadeid . ' — ' . $DB->get_field(
        'local_gestaoacademica_unidade_curricular',
        'title',
        ['id' => $unidadeid]
    );
}

cli_writeln('Agenda: ' . $agenda->title . ' (id ' . $agenda->id . ')');
cli_writeln('Curso do Moodle: ' . $DB->get_field('course', 'fullname', ['id' => $courseid])
    . ' (' . $courseid . ')');
cli_writeln('Unidades didáticas: ' . implode('; ', $nomesunidades));
cli_writeln('Docentes: ' . implode('; ', array_map(static function (int $docenteid): string {
    global $DB;
    return $docenteid . ' — ' . $DB->get_field('user', 'username', ['id' => $docenteid]);
}, $docentes)));

$subturmasporprojeto = [];
foreach ($eventos as $evento) {
    $projetoid = gfeprog_projeto($evento, $agenda);
    if (!array_key_exists($projetoid, $subturmasporprojeto)) {
        $subturmasporprojeto[$projetoid] = gfeprog_subturmas($projetoid, (string) $agenda->title);
    }
    $subturmas = $subturmasporprojeto[$projetoid];
    if (!$subturmas) {
        cli_writeln('  aviso: evento ' . $evento->id . ' sem subturmas herdadas (projeto ' . $projetoid . ')');
    }
    gfeprog_gravar($evento, $unidades, $subturmas, $docentes);
}
cli_writeln('Eventos atualizados: ' . count($eventos));

// Conferência: unidades, subturmas e docentes gravados em todos os eventos.
$esperadounidades = json_encode(array_values($unidades));
$esperadodocentes = json_encode(array_values($docentes));
$erros = 0;
foreach (gfeprog_eventos((int) $agenda->id) as $evento) {
    $projetoid = gfeprog_projeto($evento, $agenda);
    $esperadosubturmas = json_encode(array_values(
        $subturmasporprojeto[$projetoid] ?? gfeprog_subturmas($projetoid, (string) $agenda->title)
    ));
    if (
        (string) $evento->unidadeids !== $esperadounidades
            || (string) $evento->subturmaids !== $esperadosubturmas
            || (string) $evento->docenteids !== $esperadodocentes
    ) {
        $erros++;
        cli_writeln('  divergente: evento ' . $evento->id . ' (' . $evento->name . ')');
    }
}
cli_writeln('');
cli_writeln('Conferência: eventos divergentes: ' . $erros);
if ($erros) {
    cli_error('A conferência falhou: algum evento ficou sem as unidades, as subturmas ou os docentes.');
}

cli_writeln('Onde ver: Gestão → Serviços → Programação, na edição da agenda (eventos com unidades, subturmas e docentes).');
cli_writeln('Para desfazer: php local/gestaoacademica/cli/fixtures_programacao_subturma_a.php --limpar');
