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
 * Fixtures isoladas do painel cognitivo (AGENTS.md §20).
 *
 * Monta, com dados sintéticos e determinísticos, toda a cadeia que o painel
 * lê: estudantes em subturma → turma → vínculo do curso → currículo → unidade
 * didática → eventos da programação → diários (fatos observados e metodologia)
 * → quiz → tentativas → classificação item → função → TRI (b e θ por
 * tentativa).
 *
 * O objetivo é poder **rodar** a regra com dados reais do banco, sem depender
 * de dados pessoais: todo registro criado fica com o prefixo `[FIXTURE]` (ou o
 * username `gfixcog_`), e `--limpar` apaga tudo que o script criou. Nada aqui
 * é aleatório: o mesmo comando gera sempre o mesmo padrão de acertos, para o
 * indício do painel ser conferível.
 *
 * As questões são de **múltipla escolha com quatro alternativas** cada (gabarito
 * determinístico na posição `questão % 4`): é o que permite conferir o detalhe
 * do item no drill-down de evidências do Relatório de neuroaprendizagem —
 * enunciado, alternativas, peso e gabarito (`classificador::questao()`).
 *
 * Os acertos são desenhados para produzir os dois indícios que o painel
 * distingue:
 *
 * - **situacional**: a função `Atenção sustentada` piora só nas aulas com o
 *   fato observado `Sono` (as aulas de índice 0, 1, 4, 5, 8 e 9 em 12) e volta
 *   ao normal nas demais. Seis aulas de cada lado são o necessário para os 24
 *   itens por lado que `cognitivo::MIN_RESPOSTAS_LADO` exige: com as duas aulas
 *   antigas a comparação ficava inválida e o indício não tinha como aparecer;
 * - **persistente**: a função `Memória de trabalho` fica fraca em todas as
 *   aulas, inclusive nas sem marcador — o erro não acompanha a condição.
 *
 * Uso:
 *
 *     php local/gestaoacademica/cli/fixtures_cognitivo.php
 *     php local/gestaoacademica/cli/fixtures_cognitivo.php --alunos=12 --aulas=12
 *     php local/gestaoacademica/cli/fixtures_cognitivo.php --limpar
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/user/lib.php');

use local_gestaoacademica\local\servicos\classificador;
use local_gestaoacademica\local\servicos\cognitivo;
use local_gestaoacademica\local\servicos\diarios;
use local_gestaoacademica\local\servicos\tentativas;
use local_gestaoacademica\local\servicos\tri;

global $DB, $USER;

/** Prefixo de todos os títulos criados. */
const GFC_PREFIXO = '[FIXTURE] ';

/** Prefixo dos usernames criados. */
const GFC_USUARIO = 'gfixcog_';

/** Shortname do curso do Moodle criado (base do cleanup). */
const GFC_CURSO = 'GFIXCOG';

/** Sigla padrão do fato observado que marca a condição da aula. */
const GFC_FATO = 'SONO';

/**
 * Insere um registro completando as colunas obrigatórias que o schema exige.
 *
 * A fixture não conhece o schema de cor (as tabelas do Moodle mudam entre
 * versões): as colunas NOT NULL sem default e que não foram informadas recebem
 * um valor neutro do tipo. Assim o script continua válido quando o Moodle
 * acrescenta uma coluna obrigatória, em vez de quebrar por detalhe de versão.
 *
 * @param string $tabela nome da tabela (sem chaves)
 * @param array $dados colunas de domínio que a fixture realmente define
 * @return int id criado
 */
function gfc_inserir(string $tabela, array $dados): int {
    global $DB;

    $nulo = [];
    foreach ($DB->get_columns($tabela) as $nome => $info) {
        if ($nome === 'id' || array_key_exists($nome, $dados)) {
            continue;
        }
        if (!empty($info->sequence) || !$info->not_null || !empty($info->has_default)) {
            continue;
        }
        $nulo[$nome] = in_array($info->meta_type, ['C', 'X', 'B'], true) ? '' : 0;
    }

    return (int) $DB->insert_record($tabela, (object) ($dados + $nulo));
}

/**
 * Executa um SELECT de ids por prefixo de título.
 *
 * @param string $tabela tabela
 * @param string $campo coluna do título
 * @return int[]
 */
function gfc_ids(string $tabela, string $campo = 'title'): array {
    global $DB;

    $sql = "SELECT id FROM {" . $tabela . "} WHERE " . $DB->sql_like($campo, ':prefixo');
    return array_map('intval', array_keys($DB->get_records_sql($sql, ['prefixo' => GFC_PREFIXO . '%'])));
}

/**
 * Remove tudo o que o script criou.
 *
 * A ordem vai dos filhos para os pais. É tolerante: tabela que não existe na
 * versão instalada (ou já vazia) não interrompe a limpeza.
 *
 * @return array contagem por grupo removido
 */
function gfc_limpar(): array {
    global $DB, $CFG;

    $removidos = [];

    // Diários e os registros do fluxo ligados a eles.
    $enquetes = gfc_ids('local_gestaoacademica_enquete');
    if ($enquetes) {
        [$insql, $params] = $DB->get_in_or_equal($enquetes, SQL_PARAMS_NAMED, 'enq');
        $diarios = $DB->get_records_select_menu('local_gestaoacademica_diario', "enqueteid $insql",
            $params, '', 'id, id');
        if ($diarios) {
            [$dinsql, $dparams] = $DB->get_in_or_equal(array_keys($diarios), SQL_PARAMS_NAMED, 'dia');
            $DB->delete_records_select('local_gestaoacademica_diario_aluno', "diarioid $dinsql", $dparams);
            $DB->delete_records_select('local_gestaoacademica_diario_fato', "diarioid $dinsql", $dparams);
            $DB->delete_records_select('local_gestaoacademica_diario_evento', "diarioid $dinsql", $dparams);
            $DB->delete_records_select('local_gestaoacademica_diario', "id $dinsql", $dparams);
        }
        $DB->delete_records_select('local_gestaoacademica_enquete', "id $insql", $params);
        $removidos['diarios'] = count($diarios);
    }

    // Programação da agenda.
    $agendas = gfc_ids('local_gestaoacademica_agenda');
    if ($agendas) {
        [$ainsql, $aparams] = $DB->get_in_or_equal($agendas, SQL_PARAMS_NAMED, 'age');
        $programacoes = $DB->get_records_select_menu('local_gestaoacademica_programacao',
            "agendaid $ainsql", $aparams, '', 'id, id');
        if ($programacoes) {
            [$pinsql, $pparams] = $DB->get_in_or_equal(array_keys($programacoes), SQL_PARAMS_NAMED, 'pro');
            $dias = $DB->get_records_select_menu('local_gestaoacademica_programacao_dia',
                "programacaoid $pinsql", $pparams, '', 'id, id');
            if ($dias) {
                [$dinsql, $dparams] = $DB->get_in_or_equal(array_keys($dias), SQL_PARAMS_NAMED, 'pdia');
                $DB->delete_records_select('local_gestaoacademica_programacao_evento', "diaid $dinsql", $dparams);
                $DB->delete_records_select('local_gestaoacademica_programacao_dia', "id $dinsql", $dparams);
            }
            $DB->delete_records_select('local_gestaoacademica_programacao', "id $pinsql", $pparams);
        }
    }
    $removidos['agenda'] = $DB->delete_records_select('local_gestaoacademica_agenda',
        $DB->sql_like('title', ':p'), ['p' => GFC_PREFIXO . '%']);
    $removidos['modalidade_horario'] = $DB->delete_records_select('local_gestaoacademica_horario_modalidade',
        $DB->sql_like('title', ':p'), ['p' => GFC_PREFIXO . '%']);

    // Currículo e avaliação.
    $DB->delete_records_select('local_gestaoacademica_curriculo_avaliacao',
        $DB->sql_like('title', ':p'), ['p' => GFC_PREFIXO . '%']);
    $DB->delete_records_select('local_gestaoacademica_curriculo_avaliacao_tipo',
        $DB->sql_like('title', ':p'), ['p' => GFC_PREFIXO . '%']);
    $curriculos = gfc_ids('local_gestaoacademica_curriculo');
    if ($curriculos) {
        [$cinsql, $cparams] = $DB->get_in_or_equal($curriculos, SQL_PARAMS_NAMED, 'cur');
        $DB->delete_records_select('local_gestaoacademica_curriculo_vinculo', "curriculoid $cinsql", $cparams);
        $DB->delete_records_select('local_gestaoacademica_curriculo', "id $cinsql", $cparams);
    }
    $DB->delete_records_select('local_gestaoacademica_curriculo_modulo_tipo',
        $DB->sql_like('title', ':p'), ['p' => GFC_PREFIXO . '%']);
    $DB->delete_records_select('local_gestaoacademica_curriculo_periodo_tipo',
        $DB->sql_like('title', ':p'), ['p' => GFC_PREFIXO . '%']);

    // Unidades didáticas.
    $unidades = gfc_ids('local_gestaoacademica_unidade_curricular');
    if ($unidades) {
        [$uinsql, $uparams] = $DB->get_in_or_equal($unidades, SQL_PARAMS_NAMED, 'uni');
        $DB->delete_records_select('local_gestaoacademica_unidade_curricular', "id $uinsql", $uparams);
    }
    $DB->delete_records_select('local_gestaoacademica_unidade_curricular_tipo',
        $DB->sql_like('title', ':p'), ['p' => GFC_PREFIXO . '%']);

    // Cursos e projetos acadêmicos.
    $cursos = gfc_ids('local_gestaoacademica_curso');
    if ($cursos) {
        [$cinsql, $cparams] = $DB->get_in_or_equal($cursos, SQL_PARAMS_NAMED, 'acad');
        $DB->delete_records_select('local_gestaoacademica_curso_vinculo', "cursoid $cinsql", $cparams);
        $DB->delete_records_select('local_gestaoacademica_curso', "id $cinsql", $cparams);
    }
    $DB->delete_records_select('local_gestaoacademica_projeto_pedagogico',
        $DB->sql_like('title', ':p'), ['p' => GFC_PREFIXO . '%']);

    // Turmas e subturmas.
    $DB->delete_records_select('local_gestaoacademica_subturma',
        $DB->sql_like('title', ':p'), ['p' => GFC_PREFIXO . '%']);
    $DB->delete_records_select('local_gestaoacademica_turma',
        $DB->sql_like('title', ':p'), ['p' => GFC_PREFIXO . '%']);

    // Legendas e metodologias.
    $DB->delete_records_select('local_gestaoacademica_legenda',
        $DB->sql_like('title', ':p'), ['p' => GFC_PREFIXO . '%']);
    $DB->delete_records_select('local_gestaoacademica_metodologia_didatica',
        $DB->sql_like('title', ':p'), ['p' => GFC_PREFIXO . '%']);

    // Funções cognitivas e as relações do classificador.
    $funcoes = gfc_ids('local_gestaoacademica_funcao_cognitiva');
    if ($funcoes) {
        [$finsql, $fparams] = $DB->get_in_or_equal($funcoes, SQL_PARAMS_NAMED, 'fun');
        $DB->delete_records_select('local_gestaoacademica_classificador_relacao',
            "tiporelacao = 'funcao' AND relacaoid $finsql", $fparams);
        $DB->delete_records_select('local_gestaoacademica_funcao_cognitiva', "id $finsql", $fparams);
    }

    // Questões, tentativas e o quiz.
    $quizids = $DB->get_records_select_menu('quiz', $DB->sql_like('name', ':p'),
        ['p' => GFC_PREFIXO . '%'], '', 'id, id');
    if ($quizids) {
        [$qinsql, $qparams] = $DB->get_in_or_equal(array_keys($quizids), SQL_PARAMS_NAMED, 'quiz');
        $usages = $DB->get_records_select_menu('quiz_attempts', "quiz $qinsql", $qparams, '', 'uniqueid, uniqueid');
        if ($usages) {
            [$uinsql, $uparams] = $DB->get_in_or_equal(array_keys($usages), SQL_PARAMS_NAMED, 'uso');
            $tentativas = $DB->get_records_select_menu('question_attempts',
                "questionusageid $uinsql", $uparams, '', 'id, id');
            if ($tentativas) {
                [$tinsql, $tparams] = $DB->get_in_or_equal(array_keys($tentativas), SQL_PARAMS_NAMED, 'tent');
                $DB->delete_records_select('question_attempt_steps', "questionattemptid $tinsql", $tparams);
                $DB->delete_records_select('question_attempts', "id $tinsql", $tparams);
            }
            $DB->delete_records_select('quiz_attempts', "uniqueid $uinsql", $uparams);
        }
        $DB->delete_records_select('quiz', "id $qinsql", $qparams);
        $removidos['quizzes'] = count($quizids);
    }
    $questoes = $DB->get_records_select_menu('question', $DB->sql_like('name', ':p'),
        ['p' => GFC_PREFIXO . '%'], '', 'id, id');
    if ($questoes) {
        [$qinsql, $qparams] = $DB->get_in_or_equal(array_keys($questoes), SQL_PARAMS_NAMED, 'que');
        $DB->delete_records_select('local_gestaoacademica_tri_item', "questionid $qinsql", $qparams);
        // As alternativas e as opções do tipo não são removidas em cascata por
        // `delete_records`: sem esta limpeza, o enunciado de uma questão nova
        // herdaria as alternativas da anterior.
        $DB->delete_records_select('question_answers', "question $qinsql", $qparams);
        $DB->delete_records_select('qtype_multichoice_options', "questionid $qinsql", $qparams);
        $DB->delete_records_select('question', "id $qinsql", $qparams);
        $removidos['questoes'] = count($questoes);
    }

    // Usuários (e as medidas do fixture, que são por estudante).
    $usuarios = $DB->get_records_select_menu('user', $DB->sql_like('username', ':p'),
        ['p' => GFC_USUARIO . '%'], '', 'id, id');
    if ($usuarios) {
        [$uinsql, $uparams] = $DB->get_in_or_equal(array_keys($usuarios), SQL_PARAMS_NAMED, 'usu');
        $DB->delete_records_select('local_gestaoacademica_tri_medida', "userid $uinsql", $uparams);
        $DB->delete_records_select('user_preferences', "userid $uinsql", $uparams);
        $DB->delete_records_select('user', "id $uinsql", $uparams);
        $removidos['usuarios'] = count($usuarios);
    }

    // Curso do Moodle e a categoria do fixture. A ordem importa: a categoria
    // só sai depois do curso. `delete_course()` precisa da categoria existir —
    // se uma limpeza anterior apagou a categoria e deixou o curso órfão, a
    // exclusão falha em silêncio e o shortname continua ocupado, quebrando a
    // criação seguinte. Por isso o curso é reapontado para a categoria padrão
    // antes de excluir.
    $cursosmoodle = $DB->get_records_select('course', $DB->sql_like('shortname', ':p'),
        ['p' => GFC_CURSO . '%'], 'id ASC', 'id, category');
    $removidos['curso_moodle'] = 0;
    foreach ($cursosmoodle as $cursoobj) {
        $courseid = (int) $cursoobj->id;
        if ($courseid <= SITEID) {
            continue;
        }
        if (!$DB->record_exists('course_categories', ['id' => (int) $cursoobj->category])) {
            $DB->set_field('course', 'category', (int) $CFG->defaultrequestcategory, ['id' => $courseid]);
        }
        delete_course($courseid, false);
        $removidos['curso_moodle']++;
    }
    $DB->delete_records_select('course_categories', $DB->sql_like('name', ':p'),
        ['p' => GFC_PREFIXO . '%']);

    return $removidos;
}

/**
 * Cria as fixtures e devolve o manifesto do que foi gerado.
 *
 * @param int $alunos quantidade de estudantes
 * @param int $aulas quantidade de aulas (e de tentativas por estudante)
 * @return array
 */
function gfc_criar(int $alunos, int $aulas): array {
    global $DB;

    $agora = time();

    // 1. Funções cognitivas: uma persistente, uma sensível ao contexto e uma
    //    de controle (que não muda com nada — serve para o painel não acusar
    //    indício onde não há).
    $funcaoatencao = gfc_inserir('local_gestaoacademica_funcao_cognitiva', [
        'title' => GFC_PREFIXO . 'Atenção sustentada',
        'sigla' => 'ATEN',
        'timecreated' => $agora,
        'timemodified' => $agora,
    ]);
    $funcaomemoria = gfc_inserir('local_gestaoacademica_funcao_cognitiva', [
        'title' => GFC_PREFIXO . 'Memória de trabalho',
        'sigla' => 'MEMT',
        'timecreated' => $agora,
        'timemodified' => $agora,
    ]);
    $funcaoraciocinio = gfc_inserir('local_gestaoacademica_funcao_cognitiva', [
        'title' => GFC_PREFIXO . 'Raciocínio lógico',
        'sigla' => 'RACI',
        'timecreated' => $agora,
        'timemodified' => $agora,
    ]);

    // 2. Duas metodologias, alternadas entre as aulas.
    $metodologia1 = gfc_inserir('local_gestaoacademica_metodologia_didatica', [
        'title' => GFC_PREFIXO . 'Aula expositiva',
        'sigla' => 'EXPO',
        'passos' => '<ol><li>Exposição do conteúdo</li></ol>',
        'timecreated' => $agora,
        'timemodified' => $agora,
    ]);
    $metodologia2 = gfc_inserir('local_gestaoacademica_metodologia_didatica', [
        'title' => GFC_PREFIXO . 'Sala de aula invertida',
        'sigla' => 'SAI',
        'passos' => '<ol><li>Estudo prévio</li><li>Discussão em sala</li></ol>',
        'timecreated' => $agora,
        'timemodified' => $agora,
    ]);

    // 3. Fato observado que nomeia a condição da aula.
    $legendas = $DB->get_records('local_gestaoacademica_legenda', null, 'id ASC', 'id, title, sigla', 0, 50);
    $legenda = 0;
    foreach ($legendas as $existente) {
        if ((string) $existente->sigla === GFC_FATO) {
            $legenda = (int) $existente->id;
            break;
        }
    }
    if (!$legenda) {
        $legenda = gfc_inserir('local_gestaoacademica_legenda', [
            'title' => GFC_PREFIXO . 'Sono',
            'sigla' => GFC_FATO,
            'fatoobservado' => 1,
            'motivoausencia' => 0,
            'timecreated' => $agora,
            'timemodified' => $agora,
        ]);
    }

    // 4. Curso do Moodle e a categoria isolada.
    $categoria = gfc_inserir('course_categories', [
        'name' => GFC_PREFIXO . 'Painel cognitivo',
        'idnumber' => GFC_CURSO,
        'parent' => 0,
        'depth' => 1,
        'path' => '',
        'visible' => 1,
        'timecreated' => $agora,
        'timemodified' => $agora,
    ]);
    $DB->set_field('course_categories', 'path', '/' . $categoria, ['id' => $categoria]);

    $curso = create_course((object) [
        'category' => $categoria,
        'fullname' => GFC_PREFIXO . 'Curso do painel cognitivo',
        'shortname' => GFC_CURSO,
        'summary' => 'Fixtures isoladas do painel cognitivo.',
        'format' => 'topics',
        'visible' => 0,
    ]);
    $courseid = (int) $curso->id;

    // 5. Estudantes.
    $userids = [];
    for ($i = 1; $i <= $alunos; $i++) {
        // `create_user_record()` cria só o essencial (username, senha e auth):
        // nome e e-mail ficam vazios e o seletor do painel mostraria uma linha
        // em branco. O nome completo é o rótulo que a fixture precisa ter.
        $user = create_user_record(GFC_USUARIO . $i, 'Fixture#2026a', 'manual');
        $user->firstname = 'Estudante';
        $user->lastname = 'Fixture ' . str_pad((string) $i, 2, '0', STR_PAD_LEFT);
        $user->email = GFC_USUARIO . $i . '@example.test';
        user_update_user($user, false, false);
        $userids[] = (int) $user->id;
    }

    // 6. Estrutura acadêmica: projeto → curso → currículo → unidade.
    $projeto = gfc_inserir('local_gestaoacademica_projeto_pedagogico', [
        'title' => GFC_PREFIXO . 'Projeto do fixture',
        'sigla' => 'GFX',
        'timecreated' => $agora,
        'timemodified' => $agora,
    ]);
    $cursoacademico = gfc_inserir('local_gestaoacademica_curso', [
        'title' => GFC_PREFIXO . 'Curso acadêmico do fixture',
        'sigla' => 'GFX',
        'timecreated' => $agora,
        'timemodified' => $agora,
    ]);
    $curriculo = gfc_inserir('local_gestaoacademica_curriculo', [
        'title' => GFC_PREFIXO . 'Currículo do fixture',
        'datainicio' => strtotime('-120 days'),
        'timecreated' => $agora,
        'timemodified' => $agora,
    ]);
    $modulo = gfc_inserir('local_gestaoacademica_curriculo_modulo_tipo', [
        'title' => GFC_PREFIXO . 'Módulo do fixture',
        'timecreated' => $agora,
        'timemodified' => $agora,
    ]);
    $periodo = gfc_inserir('local_gestaoacademica_curriculo_periodo_tipo', [
        'title' => GFC_PREFIXO . 'Período do fixture',
        'timecreated' => $agora,
        'timemodified' => $agora,
    ]);
    $tipounidade = gfc_inserir('local_gestaoacademica_unidade_curricular_tipo', [
        'name' => GFC_PREFIXO . 'Disciplina',
        'title' => GFC_PREFIXO . 'Disciplina',
        'timecreated' => $agora,
        'timemodified' => $agora,
    ]);
    $unidade = gfc_inserir('local_gestaoacademica_unidade_curricular', [
        'title' => GFC_PREFIXO . 'Unidade do fixture',
        'tipoid' => $tipounidade,
        'timecreated' => $agora,
        'timemodified' => $agora,
    ]);
    gfc_inserir('local_gestaoacademica_curriculo_vinculo', [
        'curriculoid' => $curriculo,
        'unidadecurricularid' => $unidade,
        'cargahoraria' => 60,
        'modulotipoid' => $modulo,
        'periodotipoid' => $periodo,
        'courseids' => json_encode([$courseid]),
        'prerequisitoids' => json_encode([]),
        'timecreated' => $agora,
        'timemodified' => $agora,
    ]);

    // 7. Turma e subturma: é delas que sai o estudante do painel.
    $turma = gfc_inserir('local_gestaoacademica_turma', [
        'title' => GFC_PREFIXO . 'Turma do fixture',
        'userids' => json_encode($userids),
        'groupids' => json_encode([]),
        'timecreated' => $agora,
        'timemodified' => $agora,
    ]);
    gfc_inserir('local_gestaoacademica_subturma', [
        'title' => GFC_PREFIXO . 'Subturma do fixture',
        'turmaids' => json_encode([$turma]),
        'userids' => json_encode($userids),
        'timecreated' => $agora,
        'timemodified' => $agora,
    ]);
    gfc_inserir('local_gestaoacademica_curso_vinculo', [
        'cursoid' => $cursoacademico,
        'projetoid' => $projeto,
        'curriculoid' => $curriculo,
        'perfilid' => 0,
        'turmaids' => json_encode([$turma]),
        'especialidadeids' => json_encode([]),
        'timecreated' => $agora,
        'timemodified' => $agora,
    ]);

    // 8. Quiz com oito questões: quatro de atenção, duas de memória e duas de
    //    raciocínio — é o mapa item → função que dá sentido ao painel.
    $quiz = gfc_inserir('quiz', [
        'course' => $courseid,
        'name' => GFC_PREFIXO . 'Questionário do fixture',
        'intro' => 'Questionário gerado pelas fixtures do painel cognitivo.',
        'introformat' => FORMAT_HTML,
        'timeopen' => 0,
        'timeclose' => 0,
        'grade' => 8,
        'sumgrades' => 8,
        'timecreated' => $agora,
        'timemodified' => $agora,
    ]);

    $questoes = [];
    $mapa = [];
    for ($q = 1; $q <= 8; $q++) {
        if ($q <= 4) {
            $funcao = $funcaoatencao;
            $rotulo = 'Atenção';
        } else if ($q <= 6) {
            $funcao = $funcaomemoria;
            $rotulo = 'Memória';
        } else {
            $funcao = $funcaoraciocinio;
            $rotulo = 'Raciocínio';
        }
        $questao = gfc_inserir('question', [
            'category' => 0,
            'parent' => 0,
            'name' => GFC_PREFIXO . $rotulo . ' ' . $q,
            'questiontext' => '<p>Item ' . $q . ' do fixture (' . $rotulo . ').</p>',
            'questiontextformat' => FORMAT_HTML,
            'qtype' => 'multichoice',
            'defaultmark' => 1,
            'penalty' => 0,
            'length' => 1,
            'stamp' => md5(GFC_PREFIXO . $q . microtime(true)),
            'version' => 1,
            'hidden' => 0,
            'timecreated' => $agora,
            'timemodified' => $agora,
        ]);
        // Quatro alternativas por item, com o gabarito na posição `$q % 4`.
        // O detalhe do item no drill-down de evidências mostra justamente isto:
        // enunciado, alternativas, peso de cada uma e qual é o gabarito.
        for ($alternativa = 0; $alternativa < 4; $alternativa++) {
            gfc_inserir('question_answers', [
                'question' => $questao,
                'answer' => '<p>Alternativa ' . chr(65 + $alternativa) . ' do item ' . $q . '.</p>',
                'answerformat' => FORMAT_HTML,
                'fraction' => $alternativa === ($q % 4) ? 1 : 0,
                'feedback' => '',
                'feedbackformat' => FORMAT_HTML,
            ]);
        }
        gfc_inserir('qtype_multichoice_options', [
            'questionid' => $questao,
            'layout' => 0,
            'single' => 1,
            'shuffleanswers' => 0,
            'answernumbering' => 'abc',
            'shownumcorrect' => 0,
            'showstandardinstruction' => 0,
            'correctfeedback' => '',
            'correctfeedbackformat' => FORMAT_HTML,
            'partiallycorrectfeedback' => '',
            'partiallycorrectfeedbackformat' => FORMAT_HTML,
            'incorrectfeedback' => '',
            'incorrectfeedbackformat' => FORMAT_HTML,
        ]);

        $questoes[$q] = $questao;
        $mapa[$q] = $funcao;
        gfc_inserir('local_gestaoacademica_classificador_relacao', [
            'questionid' => $questao,
            'tiporelacao' => classificador::FUNCAO,
            'relacaoid' => $funcao,
            'timecreated' => $agora,
            'timemodified' => $agora,
        ]);
    }

    // A avaliação do currículo é o que liga o quiz à unidade (Diagnóstico).
    gfc_inserir('local_gestaoacademica_curriculo_avaliacao', [
        'title' => GFC_PREFIXO . 'Avaliação do fixture',
        'unidadecurricularids' => json_encode([$unidade]),
        'avaliacaotipoids' => json_encode([]),
        'quizids' => json_encode([$quiz]),
        'timecreated' => $agora,
        'timemodified' => $agora,
    ]);

    // 9. Agenda, programação e as aulas (uma por semana, no passado).
    $agenda = gfc_inserir('local_gestaoacademica_agenda', [
        'title' => GFC_PREFIXO . 'Agenda do fixture',
        'timecreated' => $agora,
        'timemodified' => $agora,
    ]);
    $modalidade = gfc_inserir('local_gestaoacademica_horario_modalidade', [
        'title' => GFC_PREFIXO . 'Aula de 50 minutos',
        'timecreated' => $agora,
        'timemodified' => $agora,
    ]);
    $programacao = gfc_inserir('local_gestaoacademica_programacao', [
        'agendaid' => $agenda,
        'modalidadeid' => $modalidade,
        'timecreated' => $agora,
        'timemodified' => $agora,
    ]);

    $eventos = [];
    // A última aula cai hoje: a janela do painel é de semanas para trás.
    $primeira = strtotime('-' . max(0, $aulas - 1) . ' weeks 00:00');
    for ($a = 0; $a < $aulas; $a++) {
        $dia = strtotime('+' . $a . ' week', $primeira);
        $diadia = gfc_inserir('local_gestaoacademica_programacao_dia', [
            'programacaoid' => $programacao,
            'data' => $dia,
            'timecreated' => $agora,
            'timemodified' => $agora,
        ]);
        $eventoid = gfc_inserir('local_gestaoacademica_programacao_evento', [
            'diaid' => $diadia,
            'name' => GFC_PREFIXO . 'Aula ' . ($a + 1),
            'starttime' => '08:00',
            'endtime' => '08:50',
            'unidadeids' => json_encode([$unidade]),
            'sortorder' => 1,
        ]);
        $eventos[$a] = ['id' => $eventoid, 'data' => $dia];
    }

    // 10. Diário de instrução por aula, com metodologia alternada e o fato
    //     `Sono` em blocos de duas aulas a cada quatro — o que cruza o marcador
    //     com as duas metodologias e ainda dá seis aulas (24 itens) de cada
    //     lado, o mínimo que a comparação contextual aceita.
    $aulascomsono = [];
    for ($a = 0; $a < $aulas; $a++) {
        if ($a % 4 < 2) {
            $aulascomsono[] = $a;
        }
    }
    foreach ($eventos as $a => $evento) {
        $titulo = GFC_PREFIXO . 'Diário da aula ' . ($a + 1);
        $enquete = gfc_inserir('local_gestaoacademica_enquete', [
            'title' => $titulo,
            'tipoid' => 0,
            'modalidadeid' => 0,
            'modalidade' => diarios::MODALIDADE,
            'datainicio' => $evento['data'],
            'datafim' => $evento['data'] + DAYSECS,
            'timecreated' => $agora,
            'timemodified' => $agora,
        ]);
        $comsono = in_array($a, $aulascomsono, true);
        $diario = gfc_inserir('local_gestaoacademica_diario', [
            'enqueteid' => $enquete,
            'metodologiaids' => json_encode([$a % 2 === 0 ? $metodologia1 : $metodologia2]),
            'timecreated' => $agora,
            'timemodified' => $agora,
        ]);
        gfc_inserir('local_gestaoacademica_diario_evento', [
            'diarioid' => $diario,
            'eventoid' => $evento['id'],
            'data' => $evento['data'],
            'name' => GFC_PREFIXO . 'Aula ' . ($a + 1),
            'starttime' => '08:00',
            'endtime' => '08:50',
            'unidadeids' => json_encode([$unidade]),
        ]);
        foreach ($userids as $userid) {
            gfc_inserir('local_gestaoacademica_diario_aluno', [
                'diarioid' => $diario,
                'userid' => $userid,
                'observacao' => $comsono
                    ? 'Turma com sinais de sonolência durante a atividade.'
                    : 'Aula sem ocorrências registradas.',
                'fatolegendaids' => json_encode($comsono ? [$legenda] : []),
                'timecreated' => $agora,
                'timemodified' => $agora,
            ]);
        }
    }

    // 11. Tentativas: uma por estudante e aula, com o padrão determinístico
    //     descrito no topo do arquivo.
    $total = 0;
    foreach ($userids as $indice => $userid) {
        foreach ($eventos as $a => $evento) {
            $comsono = in_array($a, $aulascomsono, true);
            $uid = gfc_inserir('question_usages', [
                'contextid' => \context_course::instance($courseid)->id,
                'component' => 'mod_quiz',
                'preferredbehaviour' => 'deferredfeedback',
                'timecreated' => $evento['data'] + 9 * HOURSECS,
                'timemodified' => $evento['data'] + 10 * HOURSECS,
            ]);
            $attemptid = gfc_inserir('quiz_attempts', [
                'quiz' => $quiz,
                'userid' => $userid,
                'attempt' => $a + 1,
                'uniqueid' => $uid,
                'layout' => '1,0',
                'currentpage' => 0,
                'preview' => 0,
                'state' => 'finished',
                'timestart' => $evento['data'] + 9 * HOURSECS,
                'timefinish' => $evento['data'] + 10 * HOURSECS,
                'timemodified' => $evento['data'] + 10 * HOURSECS,
                'sumgrades' => 0,
            ]);

            $soma = 0;
            for ($q = 1; $q <= 8; $q++) {
                // A semente inclui a aula: sem ela, o acerto de duas questões
                // da mesma função fica preso ao índice do estudante e a taxa
                // vira 50% em toda função (as duas questões se revezam).
                $semente = $indice * 7 + $a * 3 + $q;
                if ($q <= 4) {
                    // Atenção: cai só com sono; nas demais aulas quase sempre acerta.
                    $acerto = $comsono ? ($semente % 5 === 0) : ($semente % 10 !== 0);
                } else if ($q <= 6) {
                    // Memória: fraca em todas as aulas (o indício persistente).
                    $acerto = $semente % 4 === 0;
                } else {
                    // Raciocínio: estável, sem relação com a condição.
                    $acerto = $semente % 4 !== 0;
                }
                $soma += $acerto ? 1 : 0;

                $tentativaq = gfc_inserir('question_attempts', [
                    'questionusageid' => $uid,
                    'slot' => $q,
                    'behaviour' => 'deferredfeedback',
                    'questionid' => $questoes[$q],
                    'variant' => 1,
                    'maxmark' => 1,
                    'minfraction' => 0,
                    'maxfraction' => 1,
                    'flagged' => 0,
                    'questionsummary' => '',
                    'rightanswer' => '',
                    'responsesummary' => '',
                    'timemodified' => $evento['data'] + 10 * HOURSECS,
                ]);
                gfc_inserir('question_attempt_steps', [
                    'questionattemptid' => $tentativaq,
                    'sequencenumber' => 1,
                    'state' => 'gradedright',
                    'fraction' => $acerto ? 1 : 0,
                    'timecreated' => $evento['data'] + 10 * HOURSECS,
                    'userid' => $userid,
                ]);
            }
            $DB->set_field('quiz_attempts', 'sumgrades', $soma, ['id' => $attemptid]);
            $total++;
        }
    }

    return [
        'courseid' => $courseid,
        'quizid' => (int) $quiz,
        'unidade' => $unidade,
        'funcoes' => [$funcaoatencao, $funcaomemoria, $funcaoraciocinio],
        'legenda' => $legenda,
        'userids' => $userids,
        'tentativas' => $total,
        'alternativas' => 4 * count($questoes),
        'aulas' => $aulas,
        'aulascomsono' => $aulascomsono,
    ];
}

/**
 * Imprime o painel de um estudante em texto, para conferir a regra.
 *
 * @param int $userid estudante
 */
function gfc_imprimir_painel(int $userid): void {
    $painel = cognitivo::painel($userid);
    $resumo = $painel['resumo'];

    echo "\n=== Painel: {$painel['usuario']['nome']} ===\n";
    echo "tentativas={$resumo['tentativas']} com contexto={$resumo['tentativascomcontexto']}"
        . " sem contexto={$resumo['tentativassemcontexto']} respostas={$resumo['respostas']}"
        . " acerto geral=" . ($resumo['percentual'] ?? '—') . "%\n";
    echo "funções medidas={$resumo['funcoesmedidas']}/{$resumo['funcoes']}"
        . " itens={$resumo['itens']} calibrados={$resumo['itenscalibrados']}\n";

    foreach ($painel['funcoes'] as $funcao) {
        if ((int) $funcao['respostas'] === 0) {
            continue;
        }
        printf("  %-28s acerto=%5.1f%%  n=%3d  ocasiões=%2d  tendência=%s  indício=%s\n",
            $funcao['nome'],
            (float) ($funcao['percentual'] ?? 0),
            (int) $funcao['respostas'],
            (int) $funcao['ocasioes'],
            $funcao['tendencia']['delta'] === null ? '—' : sprintf('%+.1f', $funcao['tendencia']['delta']),
            $funcao['indicio']);
    }

    echo "\nMarcadores contextuais:\n";
    foreach ($painel['contexto']['marcadores'] as $marcador) {
        printf("  [%s] %s — ocasiões=%d\n", $marcador['tipo'], $marcador['rotulo'], $marcador['ocasioes']);
        foreach ($marcador['funcoes'] as $comparacao) {
            if (!$comparacao['valido']) {
                continue;
            }
            printf("    %-28s com=%5.1f%% (n=%d)  sem=%5.1f%% (n=%d)  delta=%+.1f\n",
                $comparacao['nome'],
                (float) ($comparacao['com'] ?? 0),
                (int) $comparacao['ncom'],
                (float) ($comparacao['sem'] ?? 0),
                (int) $comparacao['nsem'],
                (float) ($comparacao['delta'] ?? 0));
        }
    }

    echo "\nIndícios (não é diagnóstico):\n";
    if (!$painel['indicios']) {
        echo "  nenhum — amostra abaixo dos mínimos ou nenhuma diferença relevante.\n";
    }
    foreach ($painel['indicios'] as $indicio) {
        if ($indicio['tipo'] === 'situacional') {
            printf("  situacional  %-28s com \"%s\": %.1f%% (n=%d) x sem: %.1f%% (n=%d), delta %+.1f p.p.\n",
                $indicio['nome'], $indicio['marcador'],
                (float) ($indicio['com'] ?? 0), (int) $indicio['ncom'],
                (float) ($indicio['sem'] ?? 0), (int) $indicio['nsem'],
                (float) ($indicio['delta'] ?? 0));
            continue;
        }
        printf("  persistente  %-28s geral: %.1f%% (n=%d) contra %.1f%% do conjunto\n",
            $indicio['nome'], (float) ($indicio['sem'] ?? 0), (int) $indicio['nsem'],
            (float) ($indicio['referencia'] ?? 0));
    }
}

$opcoes = [
    'limpar' => false,
    'alunos' => 12,
    'aulas' => 12,
    'help' => false,
];
[$opcoes, $sobras] = cli_get_params($opcoes, [
    'h' => 'help',
    'l' => 'limpar',
]);

if ($opcoes['help']) {
    echo "Fixtures isoladas do painel cognitivo (local_gestaoacademica).\n\n";
    echo "  --limpar        remove tudo o que o script criou\n";
    echo "  --alunos=N      estudantes gerados (padrão 12)\n";
    echo "  --aulas=N       aulas e tentativas por estudante (padrão 12)\n";
    echo "  --help          esta ajuda\n";
    exit(0);
}

$alunos = max(2, (int) $opcoes['alunos']);
$aulas = max(4, (int) $opcoes['aulas']);

echo "=== Limpando fixtures anteriores ===\n";
$removidos = gfc_limpar();
foreach ($removidos as $grupo => $quantidade) {
    // Imprime também os zeros: é assim que se confere que a limpeza foi
    // completa, e não que o grupo só ficou de fora do relatório.
    echo "  {$grupo}: {$quantidade}\n";
}

if ($opcoes['limpar']) {
    echo "Fixtures removidas.\n";
    exit(0);
}

echo "=== Criando fixtures ({$alunos} estudantes, {$aulas} aulas) ===\n";
$manifesto = gfc_criar($alunos, $aulas);
echo "  curso do Moodle: {$manifesto['courseid']}\n";
echo "  quiz: {$manifesto['quizid']}  tentativas: {$manifesto['tentativas']}\n";
echo "  alternativas: {$manifesto['alternativas']} (4 por questão, gabarito determinístico)\n";
echo "  unidade didática: {$manifesto['unidade']}  fato observado: {$manifesto['legenda']}\n";

echo "\n=== TRI: calibrando os itens do fixture ===\n";
$matriz = tri::matriz([$manifesto['quizid']]);
echo "  matriz: {$matriz['n_pessoas']} pessoa(s), {$matriz['n_itens']} item(ns),"
    . " {$matriz['n_respostas']} resposta(s)\n";
try {
    $calibracao = tri::calibrar($matriz);
    $gravado = tri::salvar($calibracao, $manifesto['quizid'], (int) $USER->id);
    echo "  calibração: {$gravado['itens']} item(ns) e {$gravado['pessoas']} pessoa(s)"
        . " em {$calibracao['iteracoes']} ciclo(s), convergiu=" . (int) $calibracao['convergiu'] . "\n";
} catch (\moodle_exception $e) {
    echo '  calibração recusada: ' . $e->getMessage() . "\n";
}

echo "\n=== Medidas por tentativa (_tri_medida) ===\n";
$medidas = tri::persistir_medidas($manifesto['quizid'], 0, (int) $USER->id);
echo "  tentativas={$medidas['tentativas']} medidas={$medidas['medidas']}"
    . " sem θ={$medidas['semtheta']}\n";

// Um estudante do fixture é suficiente para conferir a regra: o padrão de
// acertos é o mesmo para todos (só muda o deslocamento determinístico).
gfc_imprimir_painel((int) reset($manifesto['userids']));

echo "\nFixtures mantidas no banco. Para remover: "
    . "php local/gestaoacademica/cli/fixtures_cognitivo.php --limpar\n";
