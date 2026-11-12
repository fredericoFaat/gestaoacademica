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
 * Fixtures isoladas do painel e do perfil cognitivos (AGENTS.md §20).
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
 * do item no drill-down de evidências do Perfil cognitivo —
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
 * Ao final, o script imprime o **painel** (`cognitivo::painel()`) e o **Perfil
 * cognitivo** (`neuro::relatorio()` + `neuro::evidencias()`): as três camadas da
 * tela, o modelo contextual (β por marcador), o modelo de estado-traço por
 * função, as medidas por tentativa e o drill-down de evidências. É a mesma
 * leitura que a página do Relatório faz, sem depender do navegador.
 *
 * As listas de presença (uma por aula, com P/A e motivo de ausência) dão dados
 * ao **Diagnóstico discente** embutido no perfil, e os pareceres do perfil
 * (`_neuro_parecer`) fazem o bloco de parecer sair preenchido.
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
use local_gestaoacademica\local\servicos\diagnostico;
use local_gestaoacademica\local\servicos\diarios;
use local_gestaoacademica\local\servicos\listas_presenca;
use local_gestaoacademica\local\servicos\neuro;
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

/** Sigla da legenda usada como motivo de ausência nas listas de presença. */
const GFC_MOTIVO = 'AUSENTE';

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
        $diarios = $DB->get_records_select_menu(
            'local_gestaoacademica_diario',
            "enqueteid $insql",
            $params,
            '',
            'id, id'
        );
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

    // Listas de presença: as linhas filhas saem pela lista que referencia a
    // enquete do fixture (a `_enquete` só é apagada depois, no bloco acima).
    if ($enquetes) {
        [$linsql, $lparams] = $DB->get_in_or_equal($enquetes, SQL_PARAMS_NAMED, 'lenq');
        $listas = $DB->get_records_select_menu(
            'local_gestaoacademica_lista_presenca',
            "enqueteid $linsql",
            $lparams,
            '',
            'id, id'
        );
        if ($listas) {
            [$plinsql, $plparams] = $DB->get_in_or_equal(array_keys($listas), SQL_PARAMS_NAMED, 'lis');
            $DB->delete_records_select('local_gestaoacademica_lista_presenca_aluno', "listaid $plinsql", $plparams);
            $DB->delete_records_select('local_gestaoacademica_lista_presenca_evento', "listaid $plinsql", $plparams);
            $DB->delete_records_select('local_gestaoacademica_lista_presenca', "id $plinsql", $plparams);
        }
        $removidos['listas_presenca'] = count($listas);
    }

    // Programação da agenda.
    $agendas = gfc_ids('local_gestaoacademica_agenda');
    if ($agendas) {
        [$ainsql, $aparams] = $DB->get_in_or_equal($agendas, SQL_PARAMS_NAMED, 'age');
        $programacoes = $DB->get_records_select_menu(
            'local_gestaoacademica_programacao',
            "agendaid $ainsql",
            $aparams,
            '',
            'id, id'
        );
        if ($programacoes) {
            [$pinsql, $pparams] = $DB->get_in_or_equal(array_keys($programacoes), SQL_PARAMS_NAMED, 'pro');
            $dias = $DB->get_records_select_menu(
                'local_gestaoacademica_programacao_dia',
                "programacaoid $pinsql",
                $pparams,
                '',
                'id, id'
            );
            if ($dias) {
                [$dinsql, $dparams] = $DB->get_in_or_equal(array_keys($dias), SQL_PARAMS_NAMED, 'pdia');
                $DB->delete_records_select('local_gestaoacademica_programacao_evento', "diaid $dinsql", $dparams);
                $DB->delete_records_select('local_gestaoacademica_programacao_dia', "id $dinsql", $dparams);
            }
            $DB->delete_records_select('local_gestaoacademica_programacao', "id $pinsql", $pparams);
        }
    }
    $removidos['agenda'] = $DB->delete_records_select(
        'local_gestaoacademica_agenda',
        $DB->sql_like('title', ':p'),
        ['p' => GFC_PREFIXO . '%']
    );
    $removidos['modalidade_horario'] = $DB->delete_records_select(
        'local_gestaoacademica_horario_modalidade',
        $DB->sql_like('title', ':p'),
        ['p' => GFC_PREFIXO . '%']
    );

    // Currículo e avaliação.
    $DB->delete_records_select(
        'local_gestaoacademica_curriculo_avaliacao',
        $DB->sql_like('title', ':p'),
        ['p' => GFC_PREFIXO . '%']
    );
    $DB->delete_records_select(
        'local_gestaoacademica_curriculo_avaliacao_tipo',
        $DB->sql_like('title', ':p'),
        ['p' => GFC_PREFIXO . '%']
    );
    $curriculos = gfc_ids('local_gestaoacademica_curriculo');
    if ($curriculos) {
        [$cinsql, $cparams] = $DB->get_in_or_equal($curriculos, SQL_PARAMS_NAMED, 'cur');
        $DB->delete_records_select('local_gestaoacademica_curriculo_vinculo', "curriculoid $cinsql", $cparams);
        $DB->delete_records_select('local_gestaoacademica_curriculo', "id $cinsql", $cparams);
    }
    $DB->delete_records_select(
        'local_gestaoacademica_curriculo_modulo_tipo',
        $DB->sql_like('title', ':p'),
        ['p' => GFC_PREFIXO . '%']
    );
    $DB->delete_records_select(
        'local_gestaoacademica_curriculo_periodo_tipo',
        $DB->sql_like('title', ':p'),
        ['p' => GFC_PREFIXO . '%']
    );

    // Unidades didáticas.
    $unidades = gfc_ids('local_gestaoacademica_unidade_curricular');
    if ($unidades) {
        [$uinsql, $uparams] = $DB->get_in_or_equal($unidades, SQL_PARAMS_NAMED, 'uni');
        $DB->delete_records_select('local_gestaoacademica_unidade_curricular', "id $uinsql", $uparams);
    }
    $DB->delete_records_select(
        'local_gestaoacademica_unidade_curricular_tipo',
        $DB->sql_like('title', ':p'),
        ['p' => GFC_PREFIXO . '%']
    );

    // Cursos e projetos acadêmicos.
    $cursos = gfc_ids('local_gestaoacademica_curso');
    if ($cursos) {
        [$cinsql, $cparams] = $DB->get_in_or_equal($cursos, SQL_PARAMS_NAMED, 'acad');
        $DB->delete_records_select('local_gestaoacademica_curso_vinculo', "cursoid $cinsql", $cparams);
        $DB->delete_records_select('local_gestaoacademica_curso', "id $cinsql", $cparams);
    }
    $DB->delete_records_select(
        'local_gestaoacademica_projeto_pedagogico',
        $DB->sql_like('title', ':p'),
        ['p' => GFC_PREFIXO . '%']
    );

    // Turmas e subturmas.
    $DB->delete_records_select(
        'local_gestaoacademica_subturma',
        $DB->sql_like('title', ':p'),
        ['p' => GFC_PREFIXO . '%']
    );
    $DB->delete_records_select(
        'local_gestaoacademica_turma',
        $DB->sql_like('title', ':p'),
        ['p' => GFC_PREFIXO . '%']
    );

    // Legendas e metodologias.
    $DB->delete_records_select(
        'local_gestaoacademica_legenda',
        $DB->sql_like('title', ':p'),
        ['p' => GFC_PREFIXO . '%']
    );
    $DB->delete_records_select(
        'local_gestaoacademica_metodologia_didatica',
        $DB->sql_like('title', ':p'),
        ['p' => GFC_PREFIXO . '%']
    );

    // Funções cognitivas e as relações do classificador.
    $funcoes = gfc_ids('local_gestaoacademica_funcao_cognitiva');
    if ($funcoes) {
        [$finsql, $fparams] = $DB->get_in_or_equal($funcoes, SQL_PARAMS_NAMED, 'fun');
        $DB->delete_records_select(
            'local_gestaoacademica_classificador_relacao',
            "tiporelacao = 'funcao' AND relacaoid $finsql",
            $fparams
        );
        $DB->delete_records_select('local_gestaoacademica_funcao_cognitiva', "id $finsql", $fparams);
    }

    // Questões, tentativas e o quiz.
    $quizids = $DB->get_records_select_menu(
        'quiz',
        $DB->sql_like('name', ':p'),
        ['p' => GFC_PREFIXO . '%'],
        '',
        'id, id'
    );
    if ($quizids) {
        [$qinsql, $qparams] = $DB->get_in_or_equal(array_keys($quizids), SQL_PARAMS_NAMED, 'quiz');
        $usages = $DB->get_records_select_menu('quiz_attempts', "quiz $qinsql", $qparams, '', 'uniqueid, uniqueid');
        if ($usages) {
            [$uinsql, $uparams] = $DB->get_in_or_equal(array_keys($usages), SQL_PARAMS_NAMED, 'uso');
            $tentativas = $DB->get_records_select_menu(
                'question_attempts',
                "questionusageid $uinsql",
                $uparams,
                '',
                'id, id'
            );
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
    $questoes = $DB->get_records_select_menu(
        'question',
        $DB->sql_like('name', ':p'),
        ['p' => GFC_PREFIXO . '%'],
        '',
        'id, id'
    );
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
    $usuarios = $DB->get_records_select_menu(
        'user',
        $DB->sql_like('username', ':p'),
        ['p' => GFC_USUARIO . '%'],
        '',
        'id, id'
    );
    if ($usuarios) {
        [$uinsql, $uparams] = $DB->get_in_or_equal(array_keys($usuarios), SQL_PARAMS_NAMED, 'usu');
        $DB->delete_records_select('local_gestaoacademica_tri_medida', "userid $uinsql", $uparams);
        $DB->delete_records_select('local_gestaoacademica_neuro_parecer', "userid $uinsql", $uparams);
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
    $cursosmoodle = $DB->get_records_select(
        'course',
        $DB->sql_like('shortname', ':p'),
        ['p' => GFC_CURSO . '%'],
        'id ASC',
        'id, category'
    );
    $removidos['curso_moodle'] = 0;
    foreach ($cursosmoodle as $cursoobj) {
        $courseid = (int) $cursoobj->id;
        if ($courseid <= SITEID) {
            continue;
        }
        if (!$DB->record_exists('course_categories', ['id' => (int) $cursoobj->category])) {
            $DB->set_field('course', 'category', (int) $CFG->defaultrequestcategory, ['id' => $courseid]);
        }
        // Uma limpeza anterior pode ter apagado os módulos direto no banco e
        // deixado ids antigos na sequência da seção; `delete_course()` tentaria
        // apagá-los e falharia com "ID de módulo de curso não válido".
        $DB->set_field('course_sections', 'sequence', '', ['course' => $courseid]);
        delete_course($courseid, false);
        $removidos['curso_moodle']++;
    }
    $DB->delete_records_select(
        'course_categories',
        $DB->sql_like('name', ':p'),
        ['p' => GFC_PREFIXO . '%']
    );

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
    global $DB, $USER;

    $agora = time();

    // 1. Funções cognitivas: uma persistente, uma sensível ao contexto e uma
    // de controle (que não muda com nada — serve para o painel não acusar
    // indício onde não há).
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
    // A falta da lista de presença precisa de uma legenda marcada como motivo
    // de ausência: é ela que o Diagnóstico mostra ao lado da ausência.
    $motivoausencia = gfc_inserir('local_gestaoacademica_legenda', [
        'title' => GFC_PREFIXO . 'Ausência justificada',
        'sigla' => GFC_MOTIVO,
        'fatoobservado' => 0,
        'motivoausencia' => 1,
        'timecreated' => $agora,
        'timemodified' => $agora,
    ]);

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
    // raciocínio — é o mapa item → função que dá sentido ao painel.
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
    // A modalidade de horário é da agenda; a programação a herda.
    $modalidade = gfc_inserir('local_gestaoacademica_horario_modalidade', [
        'title' => GFC_PREFIXO . 'Aula de 50 minutos',
        'timecreated' => $agora,
        'timemodified' => $agora,
    ]);
    $agenda = gfc_inserir('local_gestaoacademica_agenda', [
        'title' => GFC_PREFIXO . 'Agenda do fixture',
        'modalidadeid' => $modalidade,
        'timecreated' => $agora,
        'timemodified' => $agora,
    ]);
    $programacao = gfc_inserir('local_gestaoacademica_programacao', [
        'agendaid' => $agenda,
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
    // `Sono` em blocos de duas aulas a cada quatro — o que cruza o marcador
    // com as duas metodologias e ainda dá seis aulas (24 itens) de cada
    // lado, o mínimo que a comparação contextual aceita.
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

    // 10b. Listas de presença por aula: são a base do bloco Diagnóstico
    // discente (presença por unidade) embutido no Perfil cognitivo. Cada
    // aula é uma lista com o evento dela e um P/A por estudante; a falta
    // leva o motivo de ausência da legenda própria.
    $listas = 0;
    $faltas = 0;
    foreach ($eventos as $a => $evento) {
        $enquete = gfc_inserir('local_gestaoacademica_enquete', [
            'title' => GFC_PREFIXO . 'Lista de presença da aula ' . ($a + 1),
            'tipoid' => 0,
            'modalidadeid' => 0,
            'modalidade' => listas_presenca::MODALIDADE,
            'datainicio' => $evento['data'],
            'datafim' => $evento['data'] + DAYSECS,
            'timecreated' => $agora,
            'timemodified' => $agora,
        ]);
        $lista = gfc_inserir('local_gestaoacademica_lista_presenca', [
            'enqueteid' => $enquete,
            'projetoid' => $projeto,
            'cursoid' => $courseid,
            // Sem docente designado na fixture: a lista não abre a etapa dele
            // (a fixture não cria fluxo) e o Diagnóstico só lê as presenças.
            'docenteausente' => 1,
            'timecreated' => $agora,
            'timemodified' => $agora,
        ]);
        gfc_inserir('local_gestaoacademica_lista_presenca_evento', [
            'listaid' => $lista,
            'eventoid' => $evento['id'],
            'data' => $evento['data'],
            'name' => GFC_PREFIXO . 'Aula ' . ($a + 1),
            'starttime' => '08:00',
            'endtime' => '08:50',
            'unidadeids' => json_encode([$unidade]),
            'courseids' => json_encode([$courseid]),
            'sortorder' => 1,
            'timecreated' => $agora,
            'timemodified' => $agora,
        ]);
        foreach ($userids as $indice => $userid) {
            // Um ausente a cada sete posições, alternando com a aula: a
            // porcentagem da unidade fica abaixo de 100% e uma parte das
            // faltas tem motivo — as duas leituras do Diagnóstico.
            $falta = ($indice + $a) % 7 === 0;
            gfc_inserir('local_gestaoacademica_lista_presenca_aluno', [
                'listaid' => $lista,
                'userid' => $userid,
                'presenca' => $falta ? 'A' : 'P',
                'motivolegendaid' => $falta ? $motivoausencia : 0,
                'timecreated' => $agora,
                'timemodified' => $agora,
            ]);
            $faltas += $falta ? 1 : 0;
        }
        $listas++;
    }

    // 11. Tentativas: uma por estudante e aula, com o padrão determinístico
    // descrito no topo do arquivo.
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

    // 12. Pareceres do perfil: o bloco de parecer da tela lê `_neuro_parecer`.
    // O autor é o usuário do CLI; o aluno é o avaliado.
    $pareceres = 0;
    foreach ($userids as $indice => $userid) {
        gfc_inserir('local_gestaoacademica_neuro_parecer', [
            'userid' => $userid,
            'parecer' => 'Acompanhamento do fixture: leitura de indícios do estudante '
                . str_pad((string) ($indice + 1), 2, '0', STR_PAD_LEFT) . '.',
            'data' => strtotime('-7 days 00:00'),
            // O CLI pode rodar sem usuário de sessão: o autor cai no admin para
            // o parecer não aparecer como "usuário removido" na tela.
            'usermodified' => (int) ($USER->id ?? 0) ?: (int) get_admin()->id,
            'timecreated' => $agora,
            'timemodified' => $agora,
        ]);
        $pareceres++;
    }

    return [
        'courseid' => $courseid,
        'quizid' => (int) $quiz,
        'unidade' => $unidade,
        'funcoes' => [$funcaoatencao, $funcaomemoria, $funcaoraciocinio],
        'legenda' => $legenda,
        'motivoausencia' => $motivoausencia,
        'listas' => $listas,
        'faltas' => $faltas,
        'pareceres' => $pareceres,
        'userids' => $userids,
        'tentativas' => $total,
        'alternativas' => 4 * count($questoes),
        'aulas' => $aulas,
        'aulascomsono' => $aulascomsono,
    ];
}

/**
 * Formata um número do painel, com `—` para o que não foi medido.
 *
 * @param mixed $valor número ou null
 * @param int $casas casas decimais
 * @return string
 */
function gfc_numero($valor, int $casas = 2): string {
    return $valor === null ? '—' : sprintf('%.' . $casas . 'f', (float) $valor);
}

/**
 * Imprime o painel de um estudante em texto, na ordem dos blocos consolidados.
 *
 * A saída acompanha a tela: resumo em linha, desenvolvimento por tentativa
 * (θ e θ ajustado), exigências dos itens, acerto com e sem cada marcador e
 * indícios. A consolidação tirou a tabela/gráfico por função e a lista de
 * marcadores repetida, então a fixture confere exatamente o que o Perfil
 * cognitivo mostra — e as linhas que provam que não sobrou duplicação.
 *
 * @param int $userid estudante
 */
function gfc_imprimir_painel(int $userid): void {
    $painel = cognitivo::painel($userid);
    $resumo = $painel['resumo'];

    echo "\n=== Painel: {$painel['usuario']['nome']} ===\n";
    echo "tentativas={$resumo['tentativas']} com contexto={$resumo['tentativascomcontexto']}"
        . " sem contexto={$resumo['tentativassemcontexto']} respostas={$resumo['respostas']}"
        . " acerto geral=" . gfc_numero($resumo['percentual'], 1) . "%\n";
    echo "funções medidas={$resumo['funcoesmedidas']}/{$resumo['funcoes']}"
        . " itens={$resumo['itens']} calibrados={$resumo['itenscalibrados']}"
        . " indícios={$resumo['indicios']}\n";

    // Bloco 1 do painel consolidado: a série por tentativa, com o θ ajustado
    // pelo contexto. Substituiu a tabela por função e o gráfico (que repetiam a
    // camada 1 do relatório e o radar).
    echo "\n1. Desenvolvimento por tentativa (θ ajustado)\n";
    foreach ($painel['funcoes'] as $funcao) {
        if ((int) $funcao['respostas'] === 0) {
            continue;
        }
        $tendencia = $funcao['tendencia'];
        printf(
            "  %-28s acerto=%5.1f%%  n=%3d  ocasiões=%2d  tendência=%s  indício=%s\n",
            $funcao['nome'],
            (float) ($funcao['percentual'] ?? 0),
            (int) $funcao['respostas'],
            (int) $funcao['ocasioes'],
            $tendencia['delta'] === null ? '—' : sprintf('%+.1f p.p.', $tendencia['delta']),
            $funcao['indicio']
        );
        foreach ($funcao['serie'] as $ponto) {
            printf(
                "    #%-2d %-24s %s  acerto=%5.1f%%  itens=%d  θ=%s  θajustado=%s"
                . "  efeito=%s  resíduo=%s  contexto=%s\n",
                (int) $ponto['tentativa'],
                mb_strimwidth((string) $ponto['quiz'], 0, 24, '…'),
                date('d/m/Y', (int) $ponto['time']),
                (float) ($ponto['percentual'] ?? 0),
                (int) $ponto['respostas'],
                gfc_numero($ponto['theta']),
                gfc_numero($ponto['thetaajustado']),
                gfc_numero($ponto['efeito']),
                $ponto['residuo'] === null ? '—' : sprintf(
                    '%+.1f p.p. (±%s)',
                    $ponto['residuo'],
                    gfc_numero($ponto['residuoep'], 1)
                ),
                $ponto['comcontexto']
                    ? ($ponto['marcadores'] ? implode(', ', $ponto['marcadores']) : 'aula sem marcador')
                : 'sem diário'
            );
        }
    }

    // Bloco 2: o que cada item exige — funções, dificuldade calibrada e acerto.
    echo "\n2. Exigências dos itens\n";
    if (!$painel['itens']) {
        echo "  nenhum item respondido com pontuação.\n";
    }
    foreach ($painel['itens'] as $item) {
        $funcoes = array_map(
            static fn(array $funcao): string => $funcao['sigla'] ?: $funcao['nome'],
            $item['funcoes']
        );
        printf(
            "  %-26s b=%8s  acerto=%6s  respostas=%3d  funções=%s\n",
            mb_strimwidth($item['nome'], 0, 26, '…'),
            $item['b'] === null ? '—' : sprintf('%+.3f', $item['b']),
            $item['percentual'] === null ? '—' : sprintf('%.1f%%', $item['percentual']),
            (int) $item['respostas'],
            $funcoes ? implode(' · ', $funcoes) : '—'
        );
    }

    // Bloco 3: a comparação que ficou no painel. A lista de marcadores com as
    // datas e o modelo β por marcador continuam nas camadas 3 e 5 do relatório.
    echo "\n3. Acerto com e sem cada marcador\n";
    foreach ($painel['contexto']['marcadores'] as $marcador) {
        printf(
            "  [%s] %s — ocasiões=%d\n",
            $marcador['tipo'],
            $marcador['rotulo'],
            (int) $marcador['ocasioes']
        );
        foreach ($marcador['funcoes'] as $comparacao) {
            if (!$comparacao['valido']) {
                printf(
                    "    %-28s amostra insuficiente (com=%d, sem=%d; mínimo %d por lado)\n",
                    $comparacao['nome'],
                    (int) $comparacao['ncom'],
                    (int) $comparacao['nsem'],
                    (int) $resumo['minrespostas']
                );
                continue;
            }
            printf(
                "    %-28s com=%5.1f%% (n=%d)  sem=%5.1f%% (n=%d)  delta=%+.1f p.p."
                . "  EP=%s  banda=%s  %s\n",
                $comparacao['nome'],
                (float) ($comparacao['com'] ?? 0),
                (int) $comparacao['ncom'],
                (float) ($comparacao['sem'] ?? 0),
                (int) $comparacao['nsem'],
                (float) ($comparacao['delta'] ?? 0),
                gfc_numero($comparacao['erropadrao'], 1),
                gfc_numero($comparacao['banda'], 1),
                $comparacao['significativo'] ? 'fora do ruído' : 'dentro do ruído'
            );
        }
    }

    echo "\n4. Indícios (não é diagnóstico)\n";
    if (!$painel['indicios']) {
        echo "  nenhum — amostra abaixo dos mínimos ou nenhuma diferença relevante.\n";
        return;
    }
    foreach ($painel['indicios'] as $indicio) {
        if ($indicio['tipo'] === 'situacional') {
            // O indício só existe quando a diferença passou da banda: o payload
            // traz o EP da diferença e a leitura ajustada em `residual`, não uma
            // cópia de `banda`/`significativo` no topo.
            printf(
                "  situacional  %-28s com \"%s\": %.1f%% (n=%d) x sem: %.1f%% (n=%d),"
                . " delta %+.1f p.p.  EP=%s\n",
                $indicio['nome'],
                $indicio['marcador'],
                (float) ($indicio['com'] ?? 0),
                (int) $indicio['ncom'],
                (float) ($indicio['sem'] ?? 0),
                (int) $indicio['nsem'],
                (float) ($indicio['delta'] ?? 0),
                gfc_numero($indicio['erropadrao'] ?? null, 1)
            );
            if (!empty($indicio['residual'])) {
                printf(
                    "    resíduo ajustado (item + θ): delta %+.1f p.p.  EP=%s  banda=%s  %s\n",
                    (float) ($indicio['residual']['delta'] ?? 0),
                    gfc_numero($indicio['residual']['erropadrao'] ?? null, 1),
                    gfc_numero($indicio['residual']['banda'] ?? null, 1),
                    !empty($indicio['residual']['significativo']) ? 'fora do ruído' : 'dentro do ruído'
                );
            }
            continue;
        }
        printf(
            "  persistente  %-28s geral: %.1f%% (n=%d) contra %.1f%% do conjunto\n",
            $indicio['nome'],
            (float) ($indicio['sem'] ?? 0),
            (int) $indicio['nsem'],
            (float) ($indicio['referencia'] ?? 0)
        );
    }
}

/**
 * Imprime o Perfil cognitivo de um estudante, na ordem das camadas da tela.
 *
 * A saída cobre o que `neuro::relatorio()` devolve — resumo, ajuste Rasch,
 * desenvolvimento por função (tendência e estado-traço), desempenho nas
 * avaliações, condições contextuais, resíduo com e sem cada marcador e o modelo
 * contextual — e, por fim, as medidas gravadas em `_tri_medida` e o drill-down
 * de `neuro::evidencias()` da função com mais itens respondidos. É a
 * conferência de código do Perfil cognitivo sem abrir o navegador.
 *
 * @param int $userid estudante
 */
function gfc_imprimir_perfil(int $userid): void {
    $relatorio = neuro::relatorio($userid);
    $resumo = $relatorio['resumo'];
    $ajuste = $relatorio['ajuste'];

    echo "\n=== Perfil cognitivo: {$relatorio['usuario']['nome']} ===\n";
    echo "tentativas={$resumo['tentativas']} dias={$resumo['dias']}"
        . " funções={$resumo['funcoes']} medidas={$resumo['funcoesmedidas']}"
        . " itens classificados={$resumo['questoesclassificadas']}"
        . " sem função={$resumo['questoesnaoclassificadas']}\n";
    echo "ajuste={$ajuste['modelo']} itens calibrados={$ajuste['itenscalibrados']}"
        . " tentativas ajustadas={$ajuste['tentativasajustadas']}/{$resumo['tentativas']}"
        . ' corte=' . gfc_numero($ajuste['corte'], 2) . "\n";

    echo "\n1. Desenvolvimento cognitivo (catálogo, tendência e estado-traço)\n";
    foreach ($relatorio['funcoes'] as $funcao) {
        $tendencia = $funcao['tendencia'];
        $traco = $funcao['traco'];
        printf(
            "  %-28s acerto=%5.1f%%  itens=%3d  ajustados=%2d  medida=%s\n",
            mb_strimwidth($funcao['nome'], 0, 28, '…'),
            (float) $funcao['percentual'],
            (int) $funcao['questoes'],
            (int) $funcao['ajustados'],
            $funcao['medida'] ? 'sim' : 'não'
        );
        printf(
            "    tendência=%-13s delta=%s  inclinação=%s  base=%s\n",
            $tendencia['rotulo'],
            $tendencia['delta'] === null ? '—' : sprintf('%+.1f p.p.', $tendencia['delta']),
            $tendencia['inclinacao'] === null ? '—' : sprintf('%+.2f p.p./tentativa', $tendencia['inclinacao']),
            $tendencia['base']
        );
        if (empty($traco['valido'])) {
            printf(
                "    traço: sem modelo (%s) — ocasiões=%d, mínimo=%d\n",
                ($traco['motivo'] ?? '') !== '' ? $traco['motivo'] : '—',
                (int) $traco['ocasioes'],
                (int) $traco['minocasioes']
            );
        } else {
            printf(
                "    traço τ=%s±%s  γ=%s±%s  R²=%s  ocasiões=%d  ridge=%s\n",
                gfc_numero($traco['tau']),
                gfc_numero($traco['tau_banda']),
                gfc_numero($traco['tendencia']),
                gfc_numero($traco['tendencia_banda']),
                gfc_numero($traco['r2'], 3),
                (int) $traco['ocasioes'],
                gfc_numero($traco['ridge'], 2)
            );
            foreach ($traco['marcadores'] as $marcador) {
                printf(
                    "      β[%s]=%s±%s (%+.1f p.p.) %s\n",
                    $marcador['rotulo'] ?? $marcador['chave'] ?? '—',
                    gfc_numero($marcador['beta'] ?? null, 3),
                    gfc_numero($marcador['banda'] ?? null, 3),
                    (float) ($marcador['efeitopp'] ?? 0),
                    !empty($marcador['significativo']) ? 'fora da banda' : 'dentro do ruído'
                );
            }
        }
        foreach ($funcao['residuos'] as $comparacao) {
            printf(
                "    resíduo [%s] com=%5.1f%% (n=%d)  sem=%5.1f%% (n=%d)  delta=%+.1f p.p."
                . "  EP=%s  banda=%s  %s\n",
                $comparacao['rotulo'],
                (float) ($comparacao['com'] ?? 0),
                (int) $comparacao['ncom'],
                (float) ($comparacao['sem'] ?? 0),
                (int) $comparacao['nsem'],
                (float) ($comparacao['delta'] ?? 0),
                gfc_numero($comparacao['erropadrao'], 1),
                gfc_numero($comparacao['banda'], 1),
                !empty($comparacao['significativo']) ? 'fora do ruído' : 'dentro do ruído'
            );
        }
    }

    echo "\n2. Desempenho nas avaliações\n";
    printf(
        "  série=%d tentativa(s)  evolução: %d dia(s), %d função(ões)\n",
        count($relatorio['serie']),
        count($relatorio['evolucaoFuncoes']['dias']),
        count($relatorio['evolucaoFuncoes']['series'])
    );
    foreach ($relatorio['tentativas'] as $tentativa) {
        $semfuncao = is_array($tentativa['naoclassificadas'])
            ? count($tentativa['naoclassificadas']) : (int) $tentativa['naoclassificadas'];
        printf(
            "  #%-3d %s  %-24s  nota=%s  sem função=%d\n",
            (int) $tentativa['id'],
            date('d/m/Y', (int) $tentativa['fim']),
            mb_strimwidth($tentativa['quiz'], 0, 24, '…'),
            $tentativa['nota'] === null ? '—' : gfc_numero($tentativa['nota'], 2),
            $semfuncao
        );
    }

    echo "\n3. Condições contextuais (diário do dia ou do dia anterior)\n";
    echo "  ocasiões com contexto={$resumo['ocasioescomcontexto']}"
        . " marcadores={$resumo['marcadores']}\n";
    foreach ($relatorio['contexto']['marcadores'] as $marcador) {
        printf(
            "  [%s] %-30s ocasiões=%d  dias=%d\n",
            $marcador['tipo'],
            mb_strimwidth($marcador['rotulo'], 0, 30, '…'),
            (int) $marcador['ocasioes'],
            count($marcador['dias'])
        );
    }

    echo "\n4. Modelo contextual (β por marcador, sem recalibrar a TRI)\n";
    $modelo = $relatorio['modelo'];
    $validacao = $modelo['validacao'] ?? [];
    printf(
        "  %s/%s identificável=%s  ocasiões=%d  respostas=%d  nível=%s  tendência=%s\n",
        $modelo['nome'],
        $modelo['estimacao'],
        $modelo['identificavel'] ? 'sim' : 'não',
        (int) $modelo['ocasioes'],
        (int) $modelo['respostas'],
        gfc_numero($modelo['nivel'], 3),
        gfc_numero($modelo['tendencia'], 3)
    );
    printf(
        "  validação cruzada: ridge=%s  dobras=%d  perda=%s  noborda=%s  %s\n",
        gfc_numero($validacao['ridge'] ?? null, 2),
        (int) ($validacao['dobras'] ?? 0),
        gfc_numero($validacao['perda'] ?? null, 4),
        !empty($validacao['noborda']) ? 'sim' : 'não',
        ($validacao['motivo'] ?? '') !== '' ? $validacao['motivo'] : 'ok'
    );
    foreach ($modelo['marcadores'] as $marcador) {
        printf(
            "  β[%s]=%s±%s  efeito=%+.1f p.p.  ocasiões=%d  ridge=%s  %s\n",
            $marcador['rotulo'],
            gfc_numero($marcador['beta'], 3),
            gfc_numero($marcador['banda'] ?? null, 3),
            (float) $marcador['efeitopp'],
            (int) $marcador['ocasioes'],
            gfc_numero($marcador['ridge'] ?? null, 2),
            !empty($marcador['significativo']) ? 'fora da banda' : 'dentro do ruído'
        );
    }

    echo "\n5. Pareceres do perfil\n";
    if (!$relatorio['pareceres']) {
        echo "  nenhum parecer gravado.\n";
    }
    foreach ($relatorio['pareceres'] as $parecer) {
        printf(
            "  %s  %-16s  %s\n",
            date('d/m/Y', (int) $parecer['data']),
            mb_strimwidth($parecer['autor'], 0, 16, '…'),
            mb_strimwidth($parecer['parecer'], 0, 70, '…')
        );
    }

    echo "\n6. Medidas por tentativa (_tri_medida)\n";
    $medidas = tri::medidas($userid, (int) $relatorio['filtros']['quizid']);
    if (!$medidas) {
        echo "  nenhuma medida gravada para o estudante.\n";
    }
    foreach ($medidas as $medida) {
        printf(
            "  tentativa=%-4d %s  θ=%s±%s  itens=%d  acertos=%d\n",
            (int) $medida['attemptid'],
            date('d/m/Y', (int) $medida['timeconcluida']),
            gfc_numero($medida['theta'], 3),
            gfc_numero($medida['erropadrao'], 3),
            (int) $medida['nitens'],
            (int) $medida['acertos']
        );
    }

    echo "\n7. Drill-down de evidências (função com mais itens respondidos)\n";
    $alvo = null;
    foreach ($relatorio['funcoes'] as $funcao) {
        if (!$funcao['medida']) {
            continue;
        }
        if ($alvo === null || $funcao['questoes'] > $alvo['questoes']) {
            $alvo = $funcao;
        }
    }
    if ($alvo === null) {
        echo "  nenhuma função com item respondido.\n";
        return;
    }
    $evidencias = neuro::evidencias($userid, (int) $alvo['id']);
    $resumoev = $evidencias['resumo'];
    printf(
        "  função=%s  acerto=%d%%  respostas=%d  tentativas=%d  erros=%d  acertos=%d\n",
        $evidencias['funcao']['nome'],
        (int) $evidencias['funcao']['percentual'],
        (int) $resumoev['respostas'],
        (int) $resumoev['tentativas'],
        (int) $resumoev['erros'],
        (int) $resumoev['acertos']
    );
    printf(
        "  ocasiões com diário=%d  marcadores=%d  janela=%d dia(s)  linhas=%d\n",
        (int) $resumoev['ocasioescomdiario'],
        count($resumoev['marcadores']),
        (int) $resumoev['janela'],
        count($evidencias['evidencias'])
    );
    $limite = 12;
    foreach (array_slice($evidencias['evidencias'], 0, $limite) as $linha) {
        $contexto = !$linha['temcontexto'] ? 'sem diário'
            : ($linha['marcadores'] ? implode(', ', $linha['marcadores']) : 'sem marcador');
        printf(
            "  %s  %-18s %-20s acerto=%3d%%  θ=%s  b=%s  resíduo=%s  %s%s\n",
            date('d/m/Y', (int) $linha['time']),
            mb_strimwidth($linha['quiz'], 0, 18, '…'),
            mb_strimwidth($linha['nome'], 0, 20, '…'),
            (int) $linha['acerto'],
            gfc_numero($linha['theta'], 3),
            gfc_numero($linha['dificuldade'], 3),
            gfc_numero($linha['residual'], 1),
            $linha['nafuncao'] ? '' : 'fora da função; ',
            $contexto
        );
    }
    if (count($evidencias['evidencias']) > $limite) {
        echo '  … ' . (count($evidencias['evidencias']) - $limite) . " linha(s) restantes\n";
    }

    // O Diagnóstico discente é o bloco do perfil que lê as listas de presença:
    // sem elas a presença por unidade sai vazia e o bloco não tem o que mostrar.
    echo "\n8. Diagnóstico discente (presença por unidade)\n";
    $diag = diagnostico::relatorio($userid);
    $rdiag = $diag['resumo'];
    printf(
        "  unidades=%d  eventos=%d  listas=%d  presentes=%d  ausentes=%d"
        . "  diários=%d  avaliações=%d  quizzes=%d\n",
        count($diag['unidades']),
        (int) $rdiag['eventos'],
        (int) $rdiag['listas'],
        (int) $rdiag['presentes'],
        (int) $rdiag['ausentes'],
        (int) $rdiag['diarios'],
        (int) $rdiag['avaliacoes'],
        (int) $rdiag['quizzes']
    );
    foreach ($diag['unidades'] as $unidade) {
        $presenca = $unidade['presenca'];
        printf(
            "  %-30s presenças=%d/%d (%s%%)  faltas com motivo=%d  eventos=%d  diários=%d\n",
            mb_strimwidth($unidade['nome'], 0, 30, '…'),
            (int) $presenca['presentes'],
            (int) $presenca['listas'],
            gfc_numero($presenca['percentual'], 0),
            (int) $presenca['com_motivo'],
            count($unidade['eventos']),
            (int) $unidade['diarios']
        );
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
    echo "Fixtures isoladas do painel e do perfil cognitivos (local_gestaoacademica).\n\n";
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
echo "  listas de presença: {$manifesto['listas']} (faltas: {$manifesto['faltas']},"
    . " motivo: {$manifesto['motivoausencia']})  pareceres: {$manifesto['pareceres']}\n";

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
$estudante = (int) reset($manifesto['userids']);
gfc_imprimir_painel($estudante);
// O Perfil cognitivo é a outra tela que lê o mesmo dataset: as três camadas do
// relatório, os dois modelos e o drill-down de evidências.
gfc_imprimir_perfil($estudante);

echo "\nFixtures mantidas no banco. Para remover: "
    . "php local/gestaoacademica/cli/fixtures_cognitivo.php --limpar\n";
