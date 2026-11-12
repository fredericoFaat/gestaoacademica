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
 * Fixture completo do plugin (AGENTS.md §20).
 *
 * Roda os fixtures já existentes, na ordem das dependências, e complementa o
 * cenário com os dados que nenhum deles cria sozinho:
 *
 * - **livro de notas**: uma avaliação da unidade e notas por estudante na
 *   cadeia `[TESTE-LD]`, que é a que tem curso do Moodle, turma, currículo,
 *   projeto e vínculo completos;
 * - **lista de presença com assinatura docente**: cria uma lista com o
 *   administrador como docente designado, conclui a etapa do docente, a
 *   análise e o arquivamento — é o caminho que as listas do fixture de listas
 *   e diários não percorrem porque nascem com `docenteausente`;
 * - **atividades especializadas**: seleciona o questionário do fixture
 *   cognitivo e uma lesson criada no mesmo curso;
 * - **gestão de conteúdo**: importa um ODT pequeno, relaciona o capítulo e uma
 *   seleção de texto com unidade, ementa, conteúdo e avaliação.
 *
 * Todo registro complementar usa o prefixo `[TESTE-COMP]` e a execução é
 * idempotente: a limpeza remove o que este script criou antes de recriar.
 *
 * **Não usar em site com dados reais de estudantes**: os fixtures gravam no
 * banco e criam usuários, cursos e notas de teste.
 *
 * Uso:
 *
 *     php local/gestaoacademica/cli/fixtures_completo.php
 *     php local/gestaoacademica/cli/fixtures_completo.php --limpar
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/filelib.php');

use local_gestaoacademica\local\servicos\avaliacao_aprendizagem;
use local_gestaoacademica\local\servicos\caixas;
use local_gestaoacademica\local\servicos\comum;
use local_gestaoacademica\local\servicos\curriculos;
use local_gestaoacademica\local\servicos\diarios;
use local_gestaoacademica\local\servicos\docencias;
use local_gestaoacademica\local\servicos\enquetes;
use local_gestaoacademica\local\servicos\estrutura;
use local_gestaoacademica\local\servicos\legendas;
use local_gestaoacademica\local\servicos\listas_presenca;
use local_gestaoacademica\local\servicos\livro_digital;
use local_gestaoacademica\local\servicos\neuro_atividades;
use local_gestaoacademica\local\servicos\programacao;

global $DB, $USER;

/** Prefixo dos registros complementares. */
const GFX_PREFIXO = '[TESTE-COMP] ';

/** Senha dos usuários criados pelos fixtures. */
const GFX_SENHA = 'Fixture#2026a';

/**
 * Executa um fixture filho e interrompe se ele falhar.
 *
 * @param string $script nome do arquivo em cli/
 * @param array $argumentos argumentos adicionais
 */
function gfx_rodar(string $script, array $argumentos = []): void {
    $comando = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/' . $script);
    foreach ($argumentos as $argumento) {
        $comando .= ' ' . escapeshellarg((string) $argumento);
    }
    cli_writeln('');
    cli_writeln('>>> ' . $script . ($argumentos ? ' ' . implode(' ', $argumentos) : ''));
    passthru($comando, $status);
    if ($status !== 0) {
        cli_error('O fixture ' . $script . ' terminou com código ' . $status . '.');
    }
}

/**
 * Devolve o administrador que assina os registros.
 *
 * @return stdClass
 */
function gfx_admin(): stdClass {
    global $DB;

    $admins = array_values(get_admins());
    if (!$admins) {
        cli_error('Nenhum administrador encontrado: os fixtures precisam de um autor.');
    }
    return $DB->get_record('user', ['id' => (int) $admins[0]->id], '*', MUST_EXIST);
}

/**
 * Insere uma linha completando as colunas obrigatórias sem default.
 *
 * A fixture usa INSERT direto só para a lesson: o Moodle não expõe um helper
 * simples de criação de lesson sem formulário. As demais gravações passam
 * pelos serviços do plugin.
 *
 * @param string $tabela
 * @param array $dados
 * @return int
 */
function gfx_inserir(string $tabela, array $dados): int {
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
 * Remove os registros complementares de execuções anteriores.
 *
 * A ordem é a das dependências: livro, atividade especializada, lista e notas;
 * a avaliação sai depois das notas. A limpeza dos fixtures filhos é feita
 * pelos próprios scripts com `--limpar`.
 */
function gfx_limpar(): void {
    global $DB, $USER;

    $autor = (int) $USER->id;
    $prefixo = static fn(string $coluna = 'title'): array => [
        $DB->sql_like($coluna, ':gfxp'),
        ['gfxp' => GFX_PREFIXO . '%'],
    ];

    // Livro digital (capítulos, seleções, relações e arquivo).
    [$like, $params] = $prefixo();
    foreach ($DB->get_records_select(livro_digital::TABELA, $like, $params, 'id ASC', 'id') as $livro) {
        livro_digital::excluir((int) $livro->id, $autor);
    }

    // Lesson criada diretamente para a atividade especializada; o curso do
    // fixture cognitivo não a remove em cascata quando ela não tem módulo.
    foreach (
        $DB->get_records_select(
            'lesson',
            $DB->sql_like('name', ':gfxp'),
            ['gfxp' => GFX_PREFIXO . '%'],
            'id ASC',
            'id'
        ) as $lesson
    ) {
        $DB->delete_records('lesson', ['id' => (int) $lesson->id]);
    }

    // Atividades especializadas da unidade do fixture cognitivo.
    $unidades = $DB->get_fieldset_select(
        'local_gestaoacademica_unidade_curricular',
        'id',
        $DB->sql_like('title', ':prefixo'),
        ['prefixo' => '[FIXTURE]%']
    );
    if ($unidades) {
        [$insql, $inparams] = $DB->get_in_or_equal($unidades, SQL_PARAMS_NAMED, 'gfxu');
        foreach (
            $DB->get_records_select(
                neuro_atividades::TABELA,
                "unidadecurricularid $insql",
                $inparams,
                'id ASC',
                'id'
            ) as $atividade
        ) {
            neuro_atividades::excluir((int) $atividade->id);
        }
    }

    // Lista complementar (a exclusão limpa etapas, caixas e pareceres).
    [$like, $params] = $prefixo();
    foreach ($DB->get_records_select(enquetes::TABELA_ENQUETE, $like, $params, 'id ASC', 'id, modalidade') as $registro) {
        if ($registro->modalidade === listas_presenca::MODALIDADE) {
            listas_presenca::excluir_lista((int) $registro->id);
        } else if ($registro->modalidade === diarios::MODALIDADE) {
            diarios::excluir((int) $registro->id);
        }
    }

    // Ocupação `Docente` criada por este fixture (a designação é removida pelo
    // fixture filho; uma ocupação `Docente` que já existia no site é preservada).
    foreach (
        $DB->get_records_select(
            estrutura::TABELA_OCUPACAO,
            $DB->sql_like('description', ':gfxp'),
            ['gfxp' => GFX_PREFIXO . '%'],
            'id ASC',
            'id'
        ) as $ocupacao
    ) {
        estrutura::excluir(estrutura::OCUPACAO, (int) $ocupacao->id, $autor);
    }

    // Notas da cadeia `[TESTE-LD]` (o script é o único que as cria).
    $unidadesteste = $DB->get_fieldset_select(
        'local_gestaoacademica_unidade_curricular',
        'id',
        $DB->sql_like('title', ':prefixo'),
        ['prefixo' => '[TESTE-LD]%']
    );
    if ($unidadesteste) {
        [$insql, $inparams] = $DB->get_in_or_equal($unidadesteste, SQL_PARAMS_NAMED, 'gfxn');
        $DB->delete_records_select(
            avaliacao_aprendizagem::TABELA,
            "unidadecurricularid $insql",
            $inparams
        );
    }

    // Avaliação complementar. O tipo não é criado nem apagado por este fixture:
    // o livro de notas reutiliza uma modalidade existente, que o fixture de
    // avaliações também escolhe.
    [$like, $params] = $prefixo();
    foreach ($DB->get_records_select(curriculos::TABELA_AVALIACAO, $like, $params, 'id ASC', 'id') as $avaliacao) {
        curriculos::excluir('avaliacao', (int) $avaliacao->id, $autor);
    }
}

/**
 * Localiza a cadeia acadêmica completa criada por `fixtures_listas_diarios`.
 *
 * @return array
 */
function gfx_contexto(): array {
    global $DB;

    $obter = static function (string $tabela, string $titulo) use ($DB): stdClass {
        return $DB->get_record($tabela, ['title' => $titulo], '*', MUST_EXIST);
    };

    $cursoacademico = $obter('local_gestaoacademica_curso', '[TESTE-LD] Curso acadêmico');
    $projeto = $obter('local_gestaoacademica_projeto_pedagogico', '[TESTE-LD] Projeto pedagógico');
    $curriculo = $obter('local_gestaoacademica_curriculo', '[TESTE-LD] Currículo');
    $unidade = $obter('local_gestaoacademica_unidade_curricular', '[TESTE-LD] Unidade didática 1');
    $ementa = $obter('local_gestaoacademica_unidade_curricular_ementa', '[TESTE-LD] Ementa 1');
    $conteudo = $obter('local_gestaoacademica_unidade_curricular_elemento', '[TESTE-LD] Conteúdo 1.1');
    $turma = $obter('local_gestaoacademica_turma', '[TESTE-LD] Turma do curso de teste');
    $subturma = $obter('local_gestaoacademica_subturma', '[TESTE-LD] Subturma do curso de teste');
    $evento = $DB->get_record(
        programacao::TABELA_EVENTO,
        ['name' => '[TESTE-LD] Aula 01'],
        '*',
        MUST_EXIST
    );
    $curso = $DB->get_record(
        'course',
        ['fullname' => '[TESTE-LD] Curso de teste'],
        '*',
        MUST_EXIST
    );

    return [
        'cursoacademico' => (int) $cursoacademico->id,
        'projeto' => (int) $projeto->id,
        'curriculo' => (int) $curriculo->id,
        'unidade' => (int) $unidade->id,
        'ementa' => (int) $ementa->id,
        'conteudo' => (int) $conteudo->id,
        'turma' => (int) $turma->id,
        'subturma' => (int) $subturma->id,
        'evento' => (int) $evento->id,
        'courseid' => (int) $curso->id,
    ];
}

/**
 * Monta um ODT mínimo com dois capítulos para a gestão de conteúdo.
 *
 * O serviço usa o LibreOffice quando existe; sem ele, o fallback lê o
 * `content.xml`. Os dois caminhos entendem este documento.
 *
 * @return string conteúdo binário do ODT
 */
function gfx_odt(): string {
    $xml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<office:document-content
    xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0"
    xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0"
    office:version="1.2">
  <office:body>
    <office:text>
      <text:h text:outline-level="1">Apresentação</text:h>
      <text:p>Este livro de teste reúne o conteúdo curricular da unidade didática.</text:p>
      <text:h text:outline-level="1">Conteúdo curricular</text:h>
      <text:p>O capítulo relaciona a unidade, a ementa, o conteúdo curricular e a avaliação.</text:p>
    </office:text>
  </office:body>
</office:document-content>
XML;

    $manifest = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<manifest:manifest xmlns:manifest="urn:oasis:names:tc:opendocument:xmlns:manifest:1.0"
    manifest:version="1.2">
  <manifest:file-entry manifest:full-path="/" manifest:media-type="application/vnd.oasis.opendocument.text"/>
  <manifest:file-entry manifest:full-path="content.xml" manifest:media-type="text/xml"/>
</manifest:manifest>
XML;

    $arquivo = tempnam(sys_get_temp_dir(), 'gfxlivro');
    $zip = new ZipArchive();
    if ($zip->open($arquivo, ZipArchive::OVERWRITE) !== true) {
        cli_error('Não foi possível criar o ODT da fixture.');
    }
    $zip->addFromString('mimetype', 'application/vnd.oasis.opendocument.text');
    $zip->setCompressionName('mimetype', ZipArchive::CM_STORE);
    $zip->addFromString('META-INF/manifest.xml', $manifest);
    $zip->addFromString('content.xml', $xml);
    $zip->close();

    $conteudo = (string) file_get_contents($arquivo);
    unlink($arquivo);
    return $conteudo;
}

/**
 * Cria o livro de notas na cadeia `[TESTE-LD]`.
 *
 * @param array $contexto
 * @param int $autor
 * @return array resumo
 */
function gfx_livro_notas(array $contexto, int $autor): array {
    global $DB;

    $estudantes = avaliacao_aprendizagem::estudantes(
        $contexto['cursoacademico'],
        $contexto['projeto'],
        $contexto['curriculo'],
        $contexto['unidade'],
        $contexto['courseid']
    );
    if (!$estudantes) {
        cli_error('Nenhum estudante na turma do curso `[TESTE-LD]`: confira a matrícula do fixture de listas.');
    }

    // Reutiliza uma modalidade de avaliação já cadastrada (o fixture de
    // avaliações usa as primeiras e não teria como criar outra sem conflito).
    $tipos = array_values($DB->get_records(
        curriculos::TABELA_AVALIACAO_TIPO,
        null,
        'id ASC',
        'id',
        0,
        1
    ));
    if (!$tipos) {
        cli_error('Nenhuma modalidade de avaliação cadastrada para o livro de notas.');
    }
    $tipoid = (int) $tipos[0]->id;
    $avaliacao = curriculos::salvar_avaliacao([
        'title' => GFX_PREFIXO . 'Avaliação do livro de notas',
        'sigla' => 'CMP',
        'unidadecurricularids' => [$contexto['unidade']],
        'ementaids' => [$contexto['ementa']],
        'avaliacaotipoids' => [$tipoid],
        'quizids' => [],
    ], $autor);

    $linhas = [];
    foreach (array_values($estudantes) as $indice => $estudante) {
        $linhas[] = [
            'avaliacaoid' => 0,
            'userid' => (int) $estudante['id'],
            'nota' => number_format(6.0 + ($indice % 4), 1, '.', ''),
        ];
        $linhas[] = [
            'avaliacaoid' => $avaliacao,
            'userid' => (int) $estudante['id'],
            'nota' => number_format(5.5 + (($indice + 1) % 5), 1, '.', ''),
        ];
    }

    $resultado = avaliacao_aprendizagem::salvar_livro(
        $contexto['cursoacademico'],
        $contexto['projeto'],
        $contexto['curriculo'],
        $contexto['unidade'],
        $linhas,
        $autor
    );

    return [
        'avaliacao' => $avaliacao,
        'tipoid' => $tipoid,
        'estudantes' => count($estudantes),
        'gravadas' => (int) $resultado['gravadas'],
    ];
}

/**
 * Garante uma ocupação com o Título `Docente` e a vincula à designação do
 * administrador criada pelo fixture de listas.
 *
 * O dropdown de docente da lista de presença só aceita quem tem designação em
 * vigor **e** a ocupação `Docente` (§16). A fixture de listas cria a designação
 * sem ocupação — aqui ela é completada, sem apagar as unidades e a vigência.
 *
 * @param array $contexto
 * @param int $autor
 * @return int id da ocupação
 */
function gfx_garantir_docente(array $contexto, int $autor): int {
    global $DB;

    $existente = $DB->get_record_select(
        estrutura::TABELA_OCUPACAO,
        $DB->sql_like('title', ':titulo'),
        ['titulo' => docencias::OCUPACAO_DOCENTE],
        'id'
    );
    $ocupacaoid = $existente
        ? (int) $existente->id
        : estrutura::salvar_item(estrutura::TABELA_OCUPACAO, [
            'title' => docencias::OCUPACAO_DOCENTE,
            'description' => GFX_PREFIXO . 'Ocupação de docente',
        ], $autor);

    $registro = $DB->get_record(
        docencias::TABELA,
        ['title' => '[TESTE-LD] Designação do administrador'],
        '*',
        MUST_EXIST
    );
    $ocupacoes = comum::ids_array(json_decode((string) $registro->ocupacaoids, true));
    if (!in_array($ocupacaoid, $ocupacoes, true)) {
        $ocupacoes[] = $ocupacaoid;
        docencias::salvar([
            'id' => (int) $registro->id,
            'title' => (string) $registro->title,
            'description' => (string) $registro->description,
            'userid' => (int) $registro->userid,
            'unidadeids' => comum::ids_array(json_decode((string) $registro->unidadeids, true)),
            'ocupacaoids' => $ocupacoes,
            'setorids' => comum::ids_array(json_decode((string) $registro->setorids, true)),
            'datainicio' => date('Y-m-d', (int) $registro->datainicio),
            'datafim' => date('Y-m-d', (int) $registro->datafim),
        ], $autor);
    }

    return $ocupacaoid;
}

/**
 * Cria uma lista com docente designado e percorre docente, análise e arquivo.
 *
 * @param array $contexto
 * @param int $autor
 * @return int id da enquete da lista
 */
function gfx_lista_com_docente(array $contexto, int $autor): int {
    global $DB;

    $tipo = $DB->get_record(
        enquetes::TABELA_TIPO,
        ['title' => '[TESTE-LD] Fluxo da lista e do diário'],
        '*',
        MUST_EXIST
    );
    $legenda = $DB->get_record(
        legendas::TABELA_LEGENDA,
        ['title' => '[TESTE-LD] Legenda de motivo de ausência'],
        '*',
        MUST_EXIST
    );
    $estudantes = listas_presenca::estudantes_das_subturmas(
        $contexto['courseid'],
        [$contexto['subturma']]
    );
    if (!$estudantes) {
        cli_error('Nenhum estudante na subturma `[TESTE-LD]`.');
    }

    $alunos = [];
    foreach (array_values($estudantes) as $indice => $estudante) {
        $ausente = $indice === count($estudantes) - 1;
        $aluno = [
            'userid' => (int) $estudante['id'],
            'presenca' => $ausente ? 'A' : 'P',
        ];
        if ($ausente) {
            $aluno['motivolegendaid'] = (int) $legenda->id;
        }
        $alunos[] = $aluno;
    }

    $enqueteid = listas_presenca::salvar_lista([
        'title' => GFX_PREFIXO . 'Lista de presença com assinatura docente',
        'tipoid' => (int) $tipo->id,
        'projetoid' => $contexto['projeto'],
        'eventos' => [$contexto['evento']],
        'alunos' => $alunos,
        'acessoirregular' => 1,
        'docenteid' => $autor,
        'docenteausente' => 0,
        'observacoes' => 'Lista criada pelo fixture completo para conferir a assinatura do docente.',
    ], $autor);

    // Etapa do docente (parecer opcional) e, na sequência, análise e arquivo.
    listas_presenca::concluir_docente(
        $enqueteid,
        $autor,
        'Parecer do docente designado na fixture completa.'
    );
    caixas::concluir_etapa(
        $enqueteid,
        $autor,
        'Parecer da análise da fixture completa.'
    );
    caixas::concluir_etapa($enqueteid, $autor);

    return $enqueteid;
}

/**
 * Cria a atividade especializada do fixture cognitivo.
 *
 * @param int $autor
 * @return array
 */
function gfx_neuro_atividade(int $autor): array {
    global $DB;

    $unidade = $DB->get_record(
        'local_gestaoacademica_unidade_curricular',
        ['title' => '[FIXTURE] Unidade do fixture'],
        '*',
        MUST_EXIST
    );
    $curso = $DB->get_record('course', ['shortname' => 'GFIXCOG'], '*', MUST_EXIST);
    $quiz = $DB->get_record('quiz', ['name' => '[FIXTURE] Questionário do fixture'], '*', MUST_EXIST);
    $lessonid = gfx_inserir('lesson', [
        'course' => (int) $curso->id,
        'name' => GFX_PREFIXO . 'Lesson de atividades especializadas',
        'intro' => '<p>Lesson criada pelo fixture completo.</p>',
        'introformat' => FORMAT_HTML,
        'grade' => 100,
        'timemodified' => time(),
    ]);

    $resultado = neuro_atividades::salvar([
        'unidadecurricularid' => (int) $unidade->id,
        'courseid' => (int) $curso->id,
        'area' => 'neuroaprendizagem',
        'quizids' => [(int) $quiz->id],
        'lessonids' => [$lessonid],
    ], $autor);

    return [
        'id' => (int) $resultado['id'],
        'unidade' => (string) $unidade->title,
        'curso' => (string) $curso->fullname,
        'quiz' => (string) $quiz->name,
        'lessonid' => $lessonid,
    ];
}

/**
 * Importa o livro digital e relaciona capítulo e seleção.
 *
 * @param array $contexto
 * @param int $avaliacaoid
 * @param int $autor
 * @return array
 */
function gfx_livro_digital(array $contexto, int $avaliacaoid, int $autor): array {
    global $DB;

    $draftitemid = file_get_unused_draft_itemid();
    $fs = get_file_storage();
    $contextousuario = context_user::instance($autor);
    $fs->create_file_from_string([
        'contextid' => $contextousuario->id,
        'component' => 'user',
        'filearea' => 'draft',
        'itemid' => $draftitemid,
        'filepath' => '/',
        'filename' => 'livro-teste.odt',
    ], gfx_odt());

    $livro = livro_digital::importar_rascunho(
        $draftitemid,
        $autor,
        GFX_PREFIXO . 'Livro digital de teste',
        'Livro importado pelo fixture completo para conferir capítulos, relações e seleções.',
        GFX_PREFIXO . 'Livro digital de teste'
    );
    $capitulos = livro_digital::capitulos_do_livro((int) $livro['id']);
    if (!$capitulos) {
        cli_error('O ODT de teste foi importado sem capítulos.');
    }

    livro_digital::salvar_relacoes((int) $capitulos[0]['id'], [
        'conteudos' => [$contexto['conteudo']],
        'unidades' => [$contexto['unidade']],
        'ementas' => [$contexto['ementa']],
        'avaliacoes' => [$avaliacaoid],
    ], $autor);

    $texto = 'Este livro de teste reúne o conteúdo curricular da unidade didática.';
    $selecao = livro_digital::salvar_selecao([
        'livroid' => (int) $livro['id'],
        'titulo' => 'Seleção de teste do fixture completo',
        'texto' => $texto,
        'inicio' => 0,
        'fim' => core_text::strlen($texto),
    ], $autor);
    livro_digital::salvar_relacoes_selecao((int) $selecao['id'], [
        'conteudos' => [$contexto['conteudo']],
        'unidades' => [$contexto['unidade']],
    ], $autor);

    return [
        'id' => (int) $livro['id'],
        'capitulos' => count($capitulos),
        'selecoes' => count($selecao['selecoes']),
    ];
}

/**
 * Cria os registros complementares e imprime o resumo.
 *
 * @return void
 */
function gfx_criar(): void {
    global $DB, $USER;

    $autor = (int) $USER->id;
    // Torna a execução repetível: os fixtures filhos já limpam os próprios
    // registros, mas os complementares precisam sair antes de serem recriados.
    gfx_limpar();
    $contexto = gfx_contexto();

    cli_writeln('');
    cli_writeln('Complementando o cenário `[TESTE-LD]` (livro de notas, lista com docente e gestão de conteúdo)...');
    $livro = gfx_livro_notas($contexto, $autor);
    $docente = gfx_garantir_docente($contexto, $autor);
    $lista = gfx_lista_com_docente($contexto, $autor);
    $digital = gfx_livro_digital($contexto, $livro['avaliacao'], $autor);

    cli_writeln('Complementando o cenário `[FIXTURE]` (atividades especializadas)...');
    $neuro = gfx_neuro_atividade($autor);

    $livros = avaliacao_aprendizagem::listar_livros();
    $listas = $DB->get_records_select(
        enquetes::TABELA_ENQUETE,
        $DB->sql_like('title', ':prefixo'),
        ['prefixo' => GFX_PREFIXO . '%'],
        'id ASC',
        'id, title, arquivadaem'
    );
    $atividades = neuro_atividades::listar();
    $livrosdigitais = livro_digital::listar();

    cli_writeln('');
    cli_writeln('=== Fixture completo criado ===');
    cli_writeln('Ocupação Docente: #' . $docente . '.');
    cli_writeln('Livro de notas: unidade ' . $contexto['unidade']
        . ', avaliação ' . $livro['avaliacao']
        . ', ' . $livro['estudantes'] . ' estudantes, ' . $livro['gravadas'] . ' notas gravadas.');
    cli_writeln('Livros listados: ' . count($livros) . '.');
    foreach ($listas as $registro) {
        cli_writeln('Lista: #' . $registro->id . ' — ' . $registro->title
            . ($registro->arquivadaem > 0 ? ' (arquivada)' : ' (em fluxo)'));
    }
    cli_writeln('Atividades especializadas: #' . $neuro['id'] . ' — ' . $neuro['unidade']
        . ' / ' . $neuro['curso'] . ' / quiz ' . $neuro['quiz'] . ' / lesson ' . $neuro['lessonid']);
    cli_writeln('Livro digital: #' . $digital['id'] . ' — ' . $digital['capitulos']
        . ' capítulo(s), ' . $digital['selecoes'] . ' seleção(ões).');
    cli_writeln('Atividades especializadas listadas: ' . count($atividades) . '.');
    cli_writeln('Livros digitais listados: ' . count($livrosdigitais) . '.');
    cli_writeln('');
    cli_writeln('Logins de teste (senha ' . GFX_SENHA . '):');
    cli_writeln('  gfixcad_1 ... gfixcad_10  (docentes)');
    cli_writeln('  gfixenq_1 ... gfixenq_8   (alunos das enquetes)');
    cli_writeln('  gfixpub_1 ... gfixpub_2   (participantes dos avisos)');
    cli_writeln('  gfixld_aluno_1 ... 5      (estudantes da lista e do diário)');
    cli_writeln('  gfixcog_1 ... gfixcog_12  (estudantes do perfil cognitivo)');
    cli_writeln('  admin / 1234@Afa          (gestão e fluxo)');
    cli_writeln('');
    cli_writeln('Telas: gestao.php, caixas.php, relatorio.php e relatorio.php?modo=enquete|informe|publicacao|lista_presenca|diario');
    cli_writeln('Para remover tudo: php local/gestaoacademica/cli/fixtures_completo.php --limpar');
}

// Opções da linha de comando.
[$opcoes, $resto] = cli_get_params(['help' => false, 'limpar' => false], ['h' => 'help']);

if ($resto) {
    cli_error('Argumentos desconhecidos: ' . implode(' ', $resto));
}

if (!empty($opcoes['help'])) {
    echo <<<TEXTO
Cria o conjunto completo de dados de teste do plugin.

  --limpar      remove os dados deste fixture e dos fixtures filhos
  -h, --help    esta ajuda

TEXTO;
    exit(0);
}

$USER = gfx_admin();

$fixtures = [
    'fixtures_cadastros.php',
    'fixtures_avaliacoes.php',
    'fixtures_listas_diarios.php',
    'fixtures_enquetes.php',
    'fixtures_avisos_informes.php',
    'fixtures_cognitivo.php',
];

if (!empty($opcoes['limpar'])) {
    cli_writeln('Removendo os registros complementares...');
    gfx_limpar();
    foreach ($fixtures as $fixture) {
        gfx_rodar($fixture, ['--limpar']);
    }
    cli_writeln('');
    cli_writeln('Fixtures do plugin removidos.');
    exit(0);
}

// Limpa os complementares antes dos filhos: uma lista `[TESTE-COMP]` de uma
// execução anterior usa o tipo do fixture de listas e impediria a exclusão
// dele na limpeza do próprio filho.
gfx_limpar();
foreach ($fixtures as $fixture) {
    gfx_rodar($fixture);
}

gfx_criar();
