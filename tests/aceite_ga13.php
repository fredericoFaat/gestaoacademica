<?php
// Testes obrigatórios de aceite (GA-13) — execução CLI, com fixtures isoladas.
//
// Uso: php local/gestaoacademica/tests/aceite_ga13.php
//
// O harness abre uma transação delegada e faz rollback no fim: nenhuma fixture
// fica no banco. Ele exercita os serviços e confere o código de erro que o
// roteador traduz em 403. A conferência HTTP real continua sendo manual.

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
 */
function exigir_erro(callable $acao, string $codigo): void {
    try {
        $acao();
    } catch (\moodle_exception $e) {
        exigir($e->errorcode === $codigo,
            "erro esperado '{$codigo}', recebido '{$e->errorcode}'");
        return;
    }
    throw new \RuntimeException("nenhuma exceção; esperado '{$codigo}'");
}

/**
 * Insere uma agenda, uma modalidade de horário e uma programação com um dia.
 *
 * @param string $sufixo
 * @return array{agendaid:int, modalidadeid:int, programacaoid:int, diaid:int}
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
 */
function limpar_programacao(array $fixture): void {
    global $DB;

    foreach ($DB->get_records('local_gestaoacademica_programacao_dia',
            ['programacaoid' => $fixture['programacaoid']], '', 'id') as $dia) {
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
        $USER = get_complete_user_data('id', 4);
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
            ], 4), 'erro_programacao_sem_permissao');
        } finally {
            $USER = get_complete_user_data('id', 2);
        }

        $dias = $DB->get_records('local_gestaoacademica_programacao_dia',
            ['programacaoid' => $fixture['programacaoid']], 'id ASC');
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

        exigir($DB->record_exists('question', ['id' => 616]), 'questão 616 não existe no banco');
        $curso = $DB->get_record('course', ['id' => 12]);
        exigir((bool) $curso, 'curso 12 não existe no banco');
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        exigir($roleid > 0, 'papel editingteacher não encontrado');
        role_assign($roleid, 8, \context_course::instance(12)->id);

        exigir_erro(static fn() => \local_gestaoacademica\local\servicos\classificador::questao(616, 8),
            'erro_questao_sem_permissao');
    });

    // ---------------------------------------------------------------------
    // 3. Estudante não recebe a lista global de usuários.
    // ---------------------------------------------------------------------
    aceite('Estudante recebe apenas o próprio escopo, sem e-mail', function (): void {
        $lista = \local_gestaoacademica\local\servicos\usuarios::buscar('', 0, 1, 4);
        exigir(count($lista) === 1, 'a busca devolveu ' . count($lista) . ' usuários');
        exigir((int) $lista[0]['id'] === 4, 'a busca devolveu outro usuário');
        foreach ($lista as $item) {
            exigir(array_keys($item) === ['id', 'nome'], 'a resposta expõe campos além de id/nome');
        }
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
        $gestao = array_filter(\local_gestaoacademica\local\servicos\publicacoes::listar(2),
            static fn(array $item): bool => (int) $item['id'] === $enqueteid);
        exigir(count($gestao) === 1, 'o aviso não apareceu nem para a gestão (fixture inválida)');
    });

    // ---------------------------------------------------------------------
    // 5. Docente da turma A não vê o histórico do aluno da turma B.
    // ---------------------------------------------------------------------
    aceite('Docente da turma A não consulta aluno da turma B', function (): void {
        global $DB;

        $agora = time();
        $turmaA = (int) $DB->insert_record('local_gestaoacademica_turma', (object) [
            'title' => 'ACEITE_GA13_TURMA_A',
            'sigla' => '',
            'groupids' => '[]',
            'userids' => json_encode([8]),
            'timecreated' => $agora,
            'timemodified' => $agora,
            'usermodified' => 2,
        ]);
        $turmaB = (int) $DB->insert_record('local_gestaoacademica_turma', (object) [
            'title' => 'ACEITE_GA13_TURMA_B',
            'sigla' => '',
            'groupids' => '[]',
            'userids' => json_encode([7]),
            'timecreated' => $agora,
            'timemodified' => $agora,
            'usermodified' => 2,
        ]);
        $DB->insert_record('local_gestaoacademica_turma_usuario',
            (object) ['turmaid' => $turmaA, 'userid' => 8, 'timecreated' => $agora]);
        $DB->insert_record('local_gestaoacademica_turma_usuario',
            (object) ['turmaid' => $turmaB, 'userid' => 7, 'timecreated' => $agora]);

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
            'turmaids' => json_encode([$turmaA]),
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

        exigir(!\local_gestaoacademica\local\servicos\historico_discente::pode_ver(7, 8),
            'pode_ver liberou o aluno da turma B para o docente da turma A');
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

        $idRelacao = (int) $DB->insert_record('local_gestaoacademica_classificador_relacao', (object) [
            'questionid' => 3000000000 + time() % 1000000000,
            'tiporelacao' => 'conteudo',
            'relacaoid' => 7654321,
            'usermodified' => 2,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $datarootOriginal = $CFG->dataroot;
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
                        'id' => $idRelacao,
                    ]),
                ]], static function () use ($DB, $idRelacao, &$descartou): void {
                    $DB->delete_records('local_gestaoacademica_classificador_relacao', ['id' => $idRelacao]);
                    $descartou = true;
                });
            } catch (\moodle_exception $e) {
                $falhou = $e->errorcode === 'erro_migracao_arquivo';
            }
            exigir($falhou, 'a falha de escrita não interrompeu o arquivamento');
            exigir(!$descartou, 'a operação destrutiva rodou apesar da falha do arquivo');
            exigir($DB->record_exists('local_gestaoacademica_classificador_relacao', ['id' => $idRelacao]),
                'a relação original foi removida');
        } finally {
            $CFG->dataroot = $datarootOriginal;
            @unlink($bloqueio);
            $DB->delete_records('local_gestaoacademica_classificador_relacao', ['id' => $idRelacao]);
        }
    });

    // ---------------------------------------------------------------------
    // 8. ODT com content.xml acima do limite é recusado antes de carregar.
    // ---------------------------------------------------------------------
    aceite('ODT com content.xml excessivo é rejeitado sem leitura integral', function (): void {
        exigir(class_exists('ZipArchive'), 'extensão ZipArchive indisponível');
        $arquivo = tempnam(sys_get_temp_dir(), 'aceite_ga13_') . '.odt';
        $zip = new \ZipArchive();
        exigir($zip->open($arquivo, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true,
            'não foi possível criar o ODT de teste');
        // 8 MiB + 1 byte: acima de MAXXMLBYTES e abaixo de MAXBYTES do ZIP.
        $zip->addFromString('content.xml', str_repeat('x', 8388609));
        $zip->close();
        try {
            $antes = memory_get_usage(true);
            exigir_erro(static fn() => \local_gestaoacademica\local\servicos\unidade_arquivo::ler($arquivo),
                'arquivo_erro_grande');
            $depois = memory_get_usage(true);
            // O limite é de 8 MiB; um crescimento modesto confirma que o XML não
            // foi materializado inteiro. O valor é só uma trava de regressão.
            exigir(($depois - $antes) < 16 * 1024 * 1024,
                'a memória cresceu ' . (($depois - $antes) / 1048576) . ' MiB');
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
            exigir($e->getMessage() === 'falha simulada na auditoria',
                'erro inesperado: ' . $e->getMessage());
        }

        $dias = $DB->get_records('local_gestaoacademica_programacao_dia',
            ['programacaoid' => $fixture['programacaoid']], 'id ASC');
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
