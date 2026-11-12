<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Testes obrigatórios de aceite (GA-13) — execução CLI, com fixtures isoladas.
 *
 * Uso: php local/gestaoacademica/tests/aceite_ga13.php
 *
 * O harness abre uma transação delegada e faz rollback no fim: nenhuma fixture
 * fica no banco. Ele exercita os serviços e confere o código de erro que o
 * roteador traduz em 403. A conferência HTTP real continua sendo manual.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require_once(__DIR__ . '/../../../config.php');

global $DB, $USER;

$falhas = 0;
$passos = 0;

/**
 * Registra o resultado de um caso.
 *
 * @param string $nome
 * @param callable $teste
 * @package local_gestaoacademica
 */
function aceite(string $nome, callable $teste): void {
    global $falhas, $passos;
    $passos++;
    try {
        $teste();
        echo "PASS {$passos}: {$nome}\n";
    } catch (\Throwable $e) {
        $falhas++;
        echo "FAIL {$passos}: {$nome}\n";
        echo '      ' . get_class($e) . ': ' . $e->getMessage() . "\n";
    }
}

/**
 * Falha o caso quando a condição não é verdadeira.
 *
 * @param bool $condicao
 * @param string $mensagem
 * @package local_gestaoacademica
 */
function exigir(bool $condicao, string $mensagem): void {
    if (!$condicao) {
        throw new \RuntimeException($mensagem);
    }
}

/**
 * Executa e exige uma exceção Moodle com o código informado.
 *
 * @param callable $acao
 * @param string $codigo
 * @package local_gestaoacademica
 */
function exigir_erro(callable $acao, string $codigo): void {
    try {
        $acao();
    } catch (\moodle_exception $e) {
        exigir(
            $e->errorcode === $codigo,
            "erro esperado '{$codigo}', recebido '{$e->errorcode}'"
        );
        return;
    }
    throw new \RuntimeException("nenhuma exceção; esperado '{$codigo}'");
}

/**
 * Cria um usuário comum (sem papel, designação nem turma) para o caso.
 *
 * O registro entra na transação do harness e sai no rollback do fim: o caso não
 * depende de ids fixos que só existem em alguns sites.
 *
 * @param string $sufixo
 * @return \stdClass usuário completo, pronto para virar o `$USER`
 * @package local_gestaoacademica
 */
function usuario_comum(string $sufixo): \stdClass {
    global $CFG, $DB;

    $agora = time();
    $id = (int) $DB->insert_record('user', (object) [
        'auth' => 'manual',
        'confirmed' => 1,
        'mnethostid' => $CFG->mnet_localhost_id,
        'username' => 'aceite_ga13_' . strtolower($sufixo) . '_' . random_string(6),
        'password' => '!',
        'firstname' => 'Aceite',
        'lastname' => 'GA13 ' . $sufixo,
        'email' => 'aceite_ga13_' . strtolower($sufixo) . '@example.invalid',
        'timecreated' => $agora,
        'timemodified' => $agora,
    ]);
    return get_complete_user_data('id', $id);
}

/**
 * Gerador de dados de teste do Moodle (o mesmo do PHPUnit e do Behat).
 *
 * @return \testing_data_generator
 * @package local_gestaoacademica
 */
function gerador_dados(): \testing_data_generator {
    global $CFG;

    require_once($CFG->libdir . '/testing/generator/lib.php');
    static $gerador = null;
    return $gerador ??= new \testing_data_generator();
}

/**
 * Contexto do banco de questões de um curso, nas duas gerações do Moodle.
 *
 * Até o 4.5 a categoria fica no contexto do curso; do 5.0 em diante os bancos
 * de curso viram módulos `mod_qbank` e a categoria precisa do contexto dele.
 *
 * @param \testing_data_generator $gerador
 * @param \stdClass $curso
 * @return \context
 * @package local_gestaoacademica
 */
function contexto_banco_questoes(\testing_data_generator $gerador, \stdClass $curso): \context {
    if (\core_component::get_component_directory('mod_qbank') !== null) {
        $banco = $gerador->create_module('qbank', ['course' => (int) $curso->id]);
        return \context_module::instance((int) $banco->cmid);
    }
    return \context_course::instance((int) $curso->id);
}

/**
 * Cria uma questão de múltipla escolha (quatro alternativas) no banco do contexto.
 *
 * Grava direto nas tabelas do banco de questões: o gerador `core_question` usa o
 * `test_question_maker`, que depende do PHPUnit e não carrega neste harness CLI.
 * São as linhas que `classificador::questao()` lê: categoria, entrada do banco,
 * versão `ready`, alternativas e opções do multichoice.
 *
 * @param \context $contexto contexto do banco de questões
 * @param int $autor criador da questão (0 = administrador)
 * @param int $categoriaid categoria existente (0 = cria uma no contexto)
 * @return \stdClass registro da questão, com `categoryid`
 * @package local_gestaoacademica
 */
function questao_no_banco(\context $contexto, int $autor = 0, int $categoriaid = 0): \stdClass {
    global $CFG, $DB;

    require_once($CFG->libdir . '/questionlib.php');
    $agora = time();
    $autor = $autor ?: (int) get_admin()->id;
    if ($categoriaid <= 0) {
        $topo = question_get_top_category($contexto->id, true);
        $categoriaid = (int) $DB->insert_record('question_categories', (object) [
        'name' => 'ACEITE_GA13_CATEGORIA',
        'contextid' => $contexto->id,
        'info' => '',
        'infoformat' => FORMAT_HTML,
        'stamp' => make_unique_id_code(),
            'parent' => (int) $topo->id,
            'sortorder' => 999,
        ]);
    }
    $questaoid = (int) $DB->insert_record('question', (object) [
        'parent' => 0,
        'name' => 'ACEITE_GA13_QUESTAO',
        'questiontext' => 'Quanto é 2 + 2?',
        'questiontextformat' => FORMAT_HTML,
        'generalfeedback' => '',
        'generalfeedbackformat' => FORMAT_HTML,
        'defaultmark' => 1,
        'penalty' => 0.3333333,
        'qtype' => 'multichoice',
        'length' => 1,
        'stamp' => make_unique_id_code(),
        'timecreated' => $agora,
        'timemodified' => $agora,
        'createdby' => $autor,
        'modifiedby' => $autor,
    ]);
    $entradaid = (int) $DB->insert_record('question_bank_entries', (object) [
        'questioncategoryid' => $categoriaid,
        'idnumber' => null,
        'ownerid' => $autor,
    ]);
    $DB->insert_record('question_versions', (object) [
        'questionbankentryid' => $entradaid,
        'version' => 1,
        'questionid' => $questaoid,
        'status' => 'ready',
    ]);
    foreach (['3' => 0.0, '4' => 1.0, '5' => 0.0, '22' => 0.0] as $texto => $fracao) {
        $DB->insert_record('question_answers', (object) [
            'question' => $questaoid,
            'answer' => (string) $texto,
            'answerformat' => FORMAT_HTML,
            'fraction' => $fracao,
            'feedback' => '',
            'feedbackformat' => FORMAT_HTML,
        ]);
    }
    $DB->insert_record('qtype_multichoice_options', (object) [
        'questionid' => $questaoid,
        'layout' => 0,
        'single' => 1,
        'shuffleanswers' => 1,
        'correctfeedback' => '',
        'correctfeedbackformat' => FORMAT_HTML,
        'partiallycorrectfeedback' => '',
        'partiallycorrectfeedbackformat' => FORMAT_HTML,
        'incorrectfeedback' => '',
        'incorrectfeedbackformat' => FORMAT_HTML,
        'answernumbering' => 'abc',
        'shownumcorrect' => 0,
        'showstandardinstruction' => 0,
    ]);
    $questao = $DB->get_record('question', ['id' => $questaoid], '*', MUST_EXIST);
    $questao->categoryid = $categoriaid;
    return $questao;
}

/**
 * Insere uma agenda, uma modalidade de horário e uma programação com um dia.
 *
 * @param string $sufixo
 * @return array{agendaid:int, modalidadeid:int, programacaoid:int, diaid:int}
 * @package local_gestaoacademica
 */
function fixture_programacao(string $sufixo): array {
    global $DB;

    $agora = time();
    // A modalidade é da agenda (a programação herda dela): a agenda precisa dela
    // antes da programação, senão `salvar_programacao()` recusa a gravação.
    $modalidadeid = (int) $DB->insert_record('local_gestaoacademica_horario_modalidade', (object) [
        'title' => 'ACEITE_GA13_HORARIO_' . $sufixo,
        'timecreated' => $agora,
        'timemodified' => $agora,
        'usermodified' => 2,
    ]);
    $agendaid = (int) $DB->insert_record('local_gestaoacademica_agenda', (object) [
        'title' => 'ACEITE_GA13_AGENDA_' . $sufixo,
        'courseid' => 0,
        'modalidadeid' => $modalidadeid,
        'timecreated' => $agora,
        'timemodified' => $agora,
        'usermodified' => 2,
    ]);
    $programacaoid = (int) $DB->insert_record('local_gestaoacademica_programacao', (object) [
        'agendaid' => $agendaid,
        'timecreated' => $agora,
        'timemodified' => $agora,
        'usermodified' => 2,
    ]);
    $diaid = (int) $DB->insert_record('local_gestaoacademica_programacao_dia', (object) [
        'programacaoid' => $programacaoid,
        'data' => strtotime('2026-12-01 00:00:00'),
        'timecreated' => $agora,
        'timemodified' => $agora,
    ]);
    $DB->insert_record('local_gestaoacademica_programacao_evento', (object) [
        'diaid' => $diaid,
        'name' => 'Aula original',
        'starttime' => '08:00',
        'endtime' => '09:00',
        'unidadeids' => '[]',
        'projetoid' => 0,
        'subturmaids' => '[]',
        'sortorder' => 0,
        'timecreated' => $agora,
        'timemodified' => $agora,
    ]);

    return compact('agendaid', 'modalidadeid', 'programacaoid', 'diaid');
}

/**
 * Remove a fixture da programação criada fora da transação do harness.
 *
 * @param array $fixture
 * @package local_gestaoacademica
 */
function limpar_programacao(array $fixture): void {
    global $DB;

    foreach (
        $DB->get_records(
            'local_gestaoacademica_programacao_dia',
            ['programacaoid' => $fixture['programacaoid']],
            '',
            'id'
        ) as $dia
    ) {
        $DB->delete_records('local_gestaoacademica_programacao_evento', ['diaid' => $dia->id]);
        $DB->delete_records('local_gestaoacademica_programacao_dia', ['id' => $dia->id]);
    }
    $DB->delete_records('local_gestaoacademica_programacao', ['id' => $fixture['programacaoid']]);
    $DB->delete_records('local_gestaoacademica_agenda', ['id' => $fixture['agendaid']]);
    $DB->delete_records('local_gestaoacademica_horario_modalidade', ['id' => $fixture['modalidadeid']]);
}

$transacao = $DB->start_delegated_transaction();

try {
    // ---------------------------------------------------------------------
    // 1. Estudante não sobrescreve programação existente.
    // ---------------------------------------------------------------------
    aceite('Estudante tenta editar programação existente: bloqueio e dados intactos', function (): void {
        global $DB, $USER;

        $fixture = fixture_programacao('CASO1');
        $estudante = usuario_comum('CASO1');
        // O bloqueio só prova o GA-01 se o usuário não tiver outra porta de
        // entrada: nem gestão, nem a autoria da agenda.
        exigir(
            !\local_gestaoacademica\local\capabilities::can_for(
                \local_gestaoacademica\local\capabilities::MANAGE,
                (int) $estudante->id
            ),
            'o estudante do caso tem manage'
        );
        exigir(
            (int) $DB->get_field('local_gestaoacademica_agenda', 'usermodified', ['id' => $fixture['agendaid']])
                !== (int) $estudante->id,
            'o estudante do caso é o autor da agenda'
        );
        $USER = $estudante;
        try {
            exigir_erro(static fn() => \local_gestaoacademica\local\servicos\programacao::salvar_programacao([
                'agendaid' => $fixture['agendaid'],
                'modalidadeid' => $fixture['modalidadeid'],
                'dias' => [[
                    'data' => '2026-12-02',
                    'eventos' => [[
                        'name' => 'Tentativa do estudante',
                        'starttime' => '10:00',
                        'endtime' => '11:00',
                        'unidadeids' => [],
                    ]],
                ]],
            ], (int) $estudante->id), 'erro_programacao_sem_permissao');
        } finally {
            $USER = get_complete_user_data('id', (int) get_admin()->id);
        }

        $dias = $DB->get_records(
            'local_gestaoacademica_programacao_dia',
            ['programacaoid' => $fixture['programacaoid']],
            'id ASC'
        );
        exigir(count($dias) === 1, 'a quantidade de dias foi alterada');
        $dia = reset($dias);
        exigir((int) $dia->data === strtotime('2026-12-01 00:00:00'), 'a data do dia foi alterada');
        $evento = $DB->get_record('local_gestaoacademica_programacao_evento', ['diaid' => $dia->id]);
        exigir($evento && $evento->name === 'Aula original', 'o evento original foi alterado');
    });

    // ---------------------------------------------------------------------
    // 2. Docente do curso A não lê questão privada do curso B.
    // ---------------------------------------------------------------------
    aceite('Docente de outro curso não obtém questão/gabarito', function (): void {
        global $DB;

        // Dois cursos, cada um com o seu docente; a questão mora no banco do
        // curso A. Tudo sai no rollback do harness.
        $gerador = gerador_dados();
        $cursoa = $gerador->create_course(['shortname' => 'ACEITE_GA13_A_' . random_string(6)]);
        $cursob = $gerador->create_course(['shortname' => 'ACEITE_GA13_B_' . random_string(6)]);
        $docentea = usuario_comum('CASO2A');
        $docenteb = usuario_comum('CASO2B');
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        exigir($roleid > 0, 'papel editingteacher não encontrado');
        role_assign($roleid, (int) $docentea->id, \context_course::instance((int) $cursoa->id)->id);
        role_assign($roleid, (int) $docenteb->id, \context_course::instance((int) $cursob->id)->id);

        $questao = questao_no_banco(contexto_banco_questoes($gerador, $cursoa));

        // Controle: o docente do curso A lê a questão e o gabarito. Sem isso, a
        // recusa abaixo poderia vir de uma fixture quebrada, não da guarda.
        $lida = \local_gestaoacademica\local\servicos\classificador::questao((int) $questao->id, (int) $docentea->id);
        exigir((int) $lida['id'] === (int) $questao->id, 'o docente do curso A não leu a questão');
        exigir(
            $lida['answers'] && $lida['answers'][0]['percent'] !== null,
            'o docente do curso A não recebeu o gabarito'
        );

        exigir_erro(
            static fn() => \local_gestaoacademica\local\servicos\classificador::questao(
                (int) $questao->id,
                (int) $docenteb->id
            ),
            'erro_questao_sem_permissao'
        );

        // As rotas por categoria também recusam o banco do outro curso: a lista
        // de questões, o CSV (enunciado e alternativas) e as relações.
        $classificador = '\\local_gestaoacademica\\local\\servicos\\classificador';
        exigir_erro(
            static fn() => $classificador::questoes((int) $questao->categoryid, true, (int) $docenteb->id),
            'erro_questao_sem_permissao'
        );
        exigir_erro(
            static fn() => $classificador::csv((int) $questao->categoryid, (int) $docenteb->id),
            'erro_questao_sem_permissao'
        );
        exigir_erro(
            static fn() => $classificador::relacoes((int) $questao->id, (int) $docenteb->id),
            'erro_questao_sem_permissao'
        );
        $bancos = array_column($classificador::categorias((int) $docenteb->id), 'id');
        exigir(
            !in_array((int) $questao->categoryid, array_map('intval', $bancos), true),
            'a lista de categorias revela o banco do outro curso'
        );

        // Papel com `viewmine` e sem `viewall`: o usuário lê só a própria questão, sem
        // gabarito, e a lista/CSV da categoria não mostra as dos outros.
        $papelproprias = create_role('Aceite GA13 viewmine', 'aceite_ga13_viewmine_' . random_string(6), '');
        $contextocursoa = \context_course::instance((int) $cursoa->id);
        assign_capability('moodle/question:viewmine', CAP_ALLOW, $papelproprias, $contextocursoa->id, true);
        $autorproprio = usuario_comum('CASO2C');
        role_assign($papelproprias, (int) $autorproprio->id, $contextocursoa->id);
        $propria = questao_no_banco(
            contexto_banco_questoes($gerador, $cursoa),
            (int) $autorproprio->id,
            (int) $questao->categoryid
        );
        $listadas = array_column($classificador::questoes((int) $questao->categoryid, true, (int) $autorproprio->id), 'id');
        exigir(
            array_map('intval', $listadas) === [(int) $propria->id],
            'viewmine listou questões de outro autor: ' . json_encode($listadas)
        );
        $csv = $classificador::csv((int) $questao->categoryid, (int) $autorproprio->id);
        exigir(strpos($csv, (string) $questao->id . ';') === false, 'o CSV de viewmine leva questão de outro autor');
        $lidapropria = $classificador::questao((int) $propria->id, (int) $autorproprio->id);
        exigir(
            $lidapropria['answers'] && $lidapropria['answers'][0]['percent'] === null
                && $lidapropria['answers'][0]['correct'] === null,
            'viewmine recebeu o gabarito da própria questão'
        );
        exigir_erro(
            static fn() => $classificador::questao((int) $questao->id, (int) $autorproprio->id),
            'erro_questao_sem_permissao'
        );
    });

    // ---------------------------------------------------------------------
    // 3. Estudante não recebe a lista global de usuários.
    // ---------------------------------------------------------------------
    aceite('Estudante recebe apenas o próprio escopo, sem e-mail', function (): void {
        $estudante = usuario_comum('CASO3');
        // Outro usuário do site, fora de qualquer turma em comum: não pode
        // aparecer na busca do estudante.
        $outro = usuario_comum('CASO3OUTRO');

        $lista = \local_gestaoacademica\local\servicos\usuarios::buscar('', 0, 1, (int) $estudante->id);
        exigir(count($lista) === 1, 'a busca devolveu ' . count($lista) . ' usuários');
        exigir((int) $lista[0]['id'] === (int) $estudante->id, 'a busca devolveu outro usuário');
        foreach ($lista as $item) {
            exigir(array_keys($item) === ['id', 'nome'], 'a resposta expõe campos além de id/nome');
        }

        // Nem pelo nome o estudante alcança quem está fora do escopo dele.
        $pornome = \local_gestaoacademica\local\servicos\usuarios::buscar(
            $outro->lastname,
            0,
            1,
            (int) $estudante->id
        );
        exigir(
            !in_array((int) $outro->id, array_map(static fn(array $u): int => (int) $u['id'], $pornome), true),
            'a busca por nome devolveu usuário fora do escopo'
        );
    });

    // ---------------------------------------------------------------------
    // 3b. Estudante não resolve participantes de uma subturma por id global.
    // ---------------------------------------------------------------------
    aceite('Estudante não consulta subturma fora de projeto autorizado', function (): void {
        global $DB;

        $agora = time();
        $subturmaid = (int) $DB->insert_record('local_gestaoacademica_subturma', (object) [
            'title' => 'ACEITE_GA13_SUBTURMA_PRIVADA',
            'description' => '',
            'sigla' => 'G13PRIV',
            'turmaids' => '[]',
            'userids' => '[5]',
            'timecreated' => $agora,
            'timemodified' => $agora,
            'usermodified' => 2,
        ]);
        try {
            exigir_erro(static fn() => \local_gestaoacademica\local\servicos\programacao::participantes_subturmas_projeto(
                PHP_INT_MAX,
                [$subturmaid],
                4
            ), 'erro_programacao_sem_permissao');
        } finally {
            $DB->delete_records('local_gestaoacademica_subturma', ['id' => $subturmaid]);
        }
    });

    // ---------------------------------------------------------------------
    // 4. Aviso restrito não aparece para fora do público-alvo.
    // ---------------------------------------------------------------------
    aceite('publicacao_listar não expõe aviso restrito a outro perfil', function (): void {
        global $DB;

        $agora = time();
        $enqueteid = (int) $DB->insert_record('local_gestaoacademica_enquete', (object) [
            'title' => 'ACEITE_GA13_AVISO_RESTRITO',
            'tipoid' => 0,
            'modalidadeid' => 0,
            'subturmaids' => '[]',
            'userids' => '[]',
            'datainicio' => 0,
            'datafim' => 0,
            'anonima' => 0,
            'modalidade' => 'publicacao',
            'informemodalidadeid' => 0,
            'informemodalidadetextoid' => 0,
            'arquivadaem' => $agora,
            'arquivadapor' => 2,
            'timecreated' => $agora,
            'timemodified' => $agora,
            'usermodified' => 2,
        ]);
        $DB->insert_record('local_gestaoacademica_publicacao_post', (object) [
            'publicacaoid' => $enqueteid,
            'modalidadeid' => 0,
            'texto' => 'Conteúdo restrito ao docente',
            'valores' => '{}',
            'perfis' => json_encode(['docente']),
            'timecreated' => $agora,
            'timemodified' => $agora,
            'usermodified' => 2,
        ]);

        $comum = \local_gestaoacademica\local\servicos\publicacoes::listar(4);
        foreach ($comum as $item) {
            exigir((int) $item['id'] !== $enqueteid, 'o aviso restrito apareceu para o usuário comum');
        }

        // Controle positivo: a gestão vê o mesmo registro.
        $gestao = array_filter(
            \local_gestaoacademica\local\servicos\publicacoes::listar(2),
            static fn(array $item): bool => (int) $item['id'] === $enqueteid
        );
        exigir(count($gestao) === 1, 'o aviso não apareceu nem para a gestão (fixture inválida)');
    });

    // ---------------------------------------------------------------------
    // 5. Docente da turma A não vê o histórico do aluno da turma B.
    // ---------------------------------------------------------------------
    aceite('Docente da turma A não consulta aluno da turma B', function (): void {
        global $DB;

        $agora = time();
        $turmaa = (int) $DB->insert_record('local_gestaoacademica_turma', (object) [
            'title' => 'ACEITE_GA13_TURMA_A',
            'sigla' => '',
            'groupids' => '[]',
            'userids' => json_encode([8]),
            'timecreated' => $agora,
            'timemodified' => $agora,
            'usermodified' => 2,
        ]);
        $turmab = (int) $DB->insert_record('local_gestaoacademica_turma', (object) [
            'title' => 'ACEITE_GA13_TURMA_B',
            'sigla' => '',
            'groupids' => '[]',
            'userids' => json_encode([7]),
            'timecreated' => $agora,
            'timemodified' => $agora,
            'usermodified' => 2,
        ]);
        $DB->insert_record(
            'local_gestaoacademica_turma_usuario',
            (object) ['turmaid' => $turmaa, 'userid' => 8, 'timecreated' => $agora]
        );
        $DB->insert_record(
            'local_gestaoacademica_turma_usuario',
            (object) ['turmaid' => $turmab, 'userid' => 7, 'timecreated' => $agora]
        );

        $unidadeid = (int) $DB->insert_record('local_gestaoacademica_unidade_curricular', (object) [
            'title' => 'ACEITE_GA13_UNIDADE',
            'tipoid' => 0,
            'sigla' => '',
            'timecreated' => $agora,
            'timemodified' => $agora,
            'usermodified' => 2,
        ]);
        $curriculoid = (int) $DB->insert_record('local_gestaoacademica_curriculo', (object) [
            'title' => 'ACEITE_GA13_CURRICULO',
            'datainicio' => $agora,
            'timecreated' => $agora,
            'timemodified' => $agora,
            'usermodified' => 2,
        ]);
        $DB->insert_record('local_gestaoacademica_curriculo_vinculo', (object) [
            'curriculoid' => $curriculoid,
            'unidadecurricularid' => $unidadeid,
            'cargahoraria' => 10,
            'campo' => 'geral',
            'modulotipoid' => 0,
            'periodotipoid' => 0,
            'courseids' => '[]',
            'prerequisitoids' => '[]',
            'timecreated' => $agora,
            'timemodified' => $agora,
            'usermodified' => 2,
        ]);
        $DB->insert_record('local_gestaoacademica_curso_vinculo', (object) [
            'title' => 'ACEITE_GA13_VINCULO',
            'cursoid' => 0,
            'projetoid' => 0,
            'curriculoid' => $curriculoid,
            'perfilid' => 0,
            'turmaids' => json_encode([$turmaa]),
            'especialidadeids' => '[]',
            'timecreated' => $agora,
            'timemodified' => $agora,
            'usermodified' => 2,
        ]);
        $DB->insert_record('local_gestaoacademica_docencia', (object) [
            'title' => 'ACEITE_GA13_DOCENCIA',
            'userid' => 8,
            'unidadeids' => json_encode([$unidadeid]),
            'ocupacaoids' => '[]',
            'setorids' => '[]',
            'datainicio' => $agora - HOURSECS,
            'datafim' => $agora + DAYSECS,
            'timecreated' => $agora,
            'timemodified' => $agora,
            'usermodified' => 2,
        ]);

        exigir(
            !\local_gestaoacademica\local\servicos\historico_discente::pode_ver(7, 8),
            'pode_ver liberou o aluno da turma B para o docente da turma A'
        );
    });

    // ---------------------------------------------------------------------
    // 6. Quem só tem rel_programacao não recebe dados de enquetes.
    // ---------------------------------------------------------------------
    aceite('Permissão apenas rel_programacao não vaza enquetes', function (): void {
        global $DB;

        $DB->insert_record('local_gestaoacademica_autorizacao', (object) [
            'perfil' => 'comum',
            'botoes' => json_encode(['rel_programacao']),
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => 2,
        ]);

        $resumo = \local_gestaoacademica\local\servicos\relatorios::resumo_por_permissao(4);
        exigir($resumo['enquetes'] === [], 'enquetes vieram preenchidas');
        exigir($resumo['respostas'] === [], 'respostas de enquete vieram preenchidas');
    });

    // ---------------------------------------------------------------------
    // 7. Projeto/relações legadas: arquivo de migração legível e fiel.
    // ---------------------------------------------------------------------
    aceite('Migração preserva projetos e relações legadas em arquivo conferível', function (): void {
        $registros = [
            (object) ['id' => 9001, 'projetoid' => 77, 'curriculoid' => 88, 'titulo' => 'Legado'],
            (object) ['id' => 9002, 'projetoid' => 77, 'curriculoid' => 89, 'titulo' => 'Legado 2'],
        ];
        $arquivo = \local_gestaoacademica\local\arquivo_migracao::arquivar(
            'aceite_ga13',
            'projeto_legado',
            $registros,
            ['origem' => 'teste de aceite']
        );
        try {
            exigir(is_file($arquivo) && is_readable($arquivo), 'arquivo de migração não foi criado');
            $conteudo = json_decode((string) file_get_contents($arquivo), true);
            exigir(is_array($conteudo), 'arquivo de migração não é JSON válido');
            exigir((int) $conteudo['quantidade'] === 2, 'quantidade de registros divergente');
            exigir(count($conteudo['registros']) === 2, 'registros não foram preservados');
            exigir((int) $conteudo['registros'][0]['projetoid'] === 77, 'projeto legado não foi preservado');
        } finally {
            @unlink($arquivo);
        }
    });

    // ---------------------------------------------------------------------
    // 7b. Falha de escrita não roda a operação destrutiva e deixa fonte intacta.
    // ---------------------------------------------------------------------
    aceite('Falha no arquivo histórico interrompe o descarte e preserva a origem', function (): void {
        global $DB, $CFG;

        $idrelacao = (int) $DB->insert_record('local_gestaoacademica_classificador_relacao', (object) [
            'questionid' => 3000000000 + time() % 1000000000,
            'tiporelacao' => 'conteudo',
            'relacaoid' => 7654321,
            'usermodified' => 2,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $datarootoriginal = $CFG->dataroot;
        // O helper tentará criar a pasta sob este arquivo e falhará em mkdir,
        // simulando moodledata indisponível mesmo quando o processo roda como root.
        $bloqueio = tempnam(sys_get_temp_dir(), 'ga07_dataroot_');
        $descartou = false;
        try {
            $CFG->dataroot = $bloqueio;
            $falhou = false;
            try {
                \local_gestaoacademica\local\arquivo_migracao::arquivar_antes_de_descartar([[
                    'passo' => 'aceite_ga07',
                    'tabela' => 'classificador_relacao_conteudo',
                    'registros' => $DB->get_records('local_gestaoacademica_classificador_relacao', [
                        'id' => $idrelacao,
                    ]),
                ]], static function () use ($DB, $idrelacao, &$descartou): void {
                    $DB->delete_records('local_gestaoacademica_classificador_relacao', ['id' => $idrelacao]);
                    $descartou = true;
                });
            } catch (\moodle_exception $e) {
                $falhou = $e->errorcode === 'erro_migracao_arquivo';
            }
            exigir($falhou, 'a falha de escrita não interrompeu o arquivamento');
            exigir(!$descartou, 'a operação destrutiva rodou apesar da falha do arquivo');
            exigir(
                $DB->record_exists('local_gestaoacademica_classificador_relacao', ['id' => $idrelacao]),
                'a relação original foi removida'
            );
        } finally {
            $CFG->dataroot = $datarootoriginal;
            @unlink($bloqueio);
            $DB->delete_records('local_gestaoacademica_classificador_relacao', ['id' => $idrelacao]);
        }
    });

    // ---------------------------------------------------------------------
    // 8. ODT com content.xml acima do limite é recusado antes de carregar.
    // ---------------------------------------------------------------------
    aceite('ODT com content.xml excessivo é rejeitado sem leitura integral', function (): void {
        exigir(class_exists('ZipArchive'), 'extensão ZipArchive indisponível');
        $arquivo = tempnam(sys_get_temp_dir(), 'aceite_ga13_') . '.odt';
        $zip = new \ZipArchive();
        exigir(
            $zip->open($arquivo, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true,
            'não foi possível criar o ODT de teste'
        );
        // 8 MiB + 1 byte: acima de MAXXMLBYTES e abaixo de MAXBYTES do ZIP.
        $zip->addFromString('content.xml', str_repeat('x', 8388609));
        $zip->close();
        try {
            $antes = memory_get_usage(true);
            exigir_erro(
                static fn() => \local_gestaoacademica\local\servicos\unidade_arquivo::ler($arquivo),
                'arquivo_erro_grande'
            );
            $depois = memory_get_usage(true);
            // O limite é de 8 MiB; um crescimento modesto confirma que o XML não
            // foi materializado inteiro. O valor é só uma trava de regressão.
            exigir(
                ($depois - $antes) < 16 * 1024 * 1024,
                'a memória cresceu ' . (($depois - $antes) / 1048576) . ' MiB'
            );
        } finally {
            @unlink($arquivo);
        }
    });

    // ---------------------------------------------------------------------
    // 10b. Razão de compressão anômala (bomba de ZIP) dentro do limite de
    // tamanho: o erro é o de compressão, não o de tamanho nem o de estrutura.
    // ---------------------------------------------------------------------
    aceite('ODT com compressão anômala é rejeitado pela razão do ZIP', function (): void {
        exigir(class_exists('ZipArchive'), 'extensão ZipArchive indisponível');
        $arquivo = tempnam(sys_get_temp_dir(), 'aceite_ga13_') . '.odt';
        $zip = new \ZipArchive();
        exigir(
            $zip->open($arquivo, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true,
            'não foi possível criar o ODT de teste'
        );
        // 1 MiB de um só caractere: bem abaixo de MAXXMLBYTES e comprimido
        // muito acima de MAXRAZAOZIP (200:1).
        $zip->addFromString('content.xml', str_repeat('x', 1048576));
        $zip->close();
        try {
            exigir_erro(
                static fn() => \local_gestaoacademica\local\servicos\unidade_arquivo::ler($arquivo),
                'arquivo_erro_compressao'
            );
        } finally {
            @unlink($arquivo);
        }
    });
} finally {
    $USER = get_complete_user_data('id', 2);
    try {
        $transacao->rollback(new \RuntimeException('rollback dos casos 1 a 8'));
    } catch (\Throwable $e) {
        // O rollback delegado relança a exceção recebida; é o encerramento
        // esperado, não uma falha de teste.
        exigir($e->getMessage() === 'rollback dos casos 1 a 8', $e->getMessage());
    }
}

// ---------------------------------------------------------------------
// 9. Falha na auditoria reverte a escrita da programação.
//
// Fora da transação do harness: uma transação aninhada em rollback não desfaz
// SQL no Moodle (só marca `force_rollback`); o cenário de produção é o nível
// superior, onde a transação do serviço é a única aberta.
// ---------------------------------------------------------------------
aceite('Falha na auditoria desfaz a programação por inteiro', function (): void {
    global $DB;

    $fixture = fixture_programacao('CASO9');
    try {
        // A própria `salvar_programacao()` abre e desfaz a transação quando o
        // callback de auditoria lança.
        try {
            \local_gestaoacademica\local\servicos\programacao::salvar_programacao([
                'agendaid' => $fixture['agendaid'],
                'modalidadeid' => $fixture['modalidadeid'],
                'dias' => [[
                    'data' => '2026-12-03',
                    'eventos' => [[
                        'name' => 'Aula que não pode ficar',
                        'starttime' => '10:00',
                        'endtime' => '11:00',
                        'unidadeids' => [],
                    ]],
                ]],
            ], 2, static function (): void {
                throw new \RuntimeException('falha simulada na auditoria');
            });
            throw new \RuntimeException('a gravação não falhou');
        } catch (\RuntimeException $e) {
            exigir(
                $e->getMessage() === 'falha simulada na auditoria',
                'erro inesperado: ' . $e->getMessage()
            );
        }

        $dias = $DB->get_records(
            'local_gestaoacademica_programacao_dia',
            ['programacaoid' => $fixture['programacaoid']],
            'id ASC'
        );
        exigir(count($dias) === 1, 'a falha de auditoria deixou dias novos');
        $dia = reset($dias);
        exigir((int) $dia->data === strtotime('2026-12-01 00:00:00'), 'o dia original não foi restaurado');
        $evento = $DB->get_record('local_gestaoacademica_programacao_evento', ['diaid' => $dia->id]);
        exigir($evento && $evento->name === 'Aula original', 'o evento original não foi restaurado');
    } finally {
        limpar_programacao($fixture);
    }
});

echo "\nRESULTADO: " . ($passos - $falhas) . "/{$passos} aprovados";
if ($falhas > 0) {
    echo ", {$falhas} falharam\n";
    exit(1);
}
echo "\n";
