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
 * Fixtures de listas de presença e diários de instrução de teste (AGENTS.md §20).
 *
 * Cria dez listas de presença e dez diários de instrução com o prefixo
 * `[TESTE-LD] `, sobre um curso do Moodle criado pelo próprio fixture, sem dados
 * pessoais reais. Para que as regras reais passem, o script monta antes o meio
 * acadêmico de que os dois serviços dependem:
 *
 * - curso do Moodle com cinco estudantes matriculados (papel de estudante);
 * - duas unidades didáticas (com duas ementas e conteúdos cada), currículo,
 *   projeto pedagógico, curso acadêmico e vínculo do curso (projeto, currículo,
 *   perfil, turma e especialidade) — é o que liga a unidade ao curso do Moodle;
 * - turma e subturma com os estudantes, agenda, modalidade de horário e uma
 *   programação com dez encontros (um por lista/diário);
 * - modalidade de fluxo marcada para lista de presença e diário, com uma
 *   análise e o arquivamento por último; legendas de motivo de ausência e de
 *   fato observado; e uma metodologia didática;
 * - designação do administrador nas unidades, para ele montar os registros.
 *
 * Cada lista usa um encontro próprio, com as presenças de todos os estudantes
 * da subturma (um ausente com motivo) e `Acesso irregular` marcado, porque as
 * datas da programação não caem na janela de 20 minutos. Cada diário usa o
 * encontro do mesmo dia, a ementa da unidade, os conteúdos dela e os fatos
 * observados de cada estudante.
 *
 * O script limpa os próprios registros antes de recriar, então rodar de novo não
 * duplica nada; `--limpar` só apaga.
 *
 * **Não usar em site com dados reais de estudantes**: o fixture grava no banco
 * do site (inclusive um curso e usuários de teste).
 *
 * Uso:
 *
 *     php local/gestaoacademica/cli/fixtures_listas_diarios.php
 *     php local/gestaoacademica/cli/fixtures_listas_diarios.php --limpar
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/enrollib.php');
require_once($CFG->dirroot . '/user/lib.php');
require_once($CFG->dirroot . '/course/lib.php');

use local_gestaoacademica\local\servicos\competencias;
use local_gestaoacademica\local\servicos\curriculos;
use local_gestaoacademica\local\servicos\cursos;
use local_gestaoacademica\local\servicos\diarios;
use local_gestaoacademica\local\servicos\docencias;
use local_gestaoacademica\local\servicos\enquetes;
use local_gestaoacademica\local\servicos\especialidades;
use local_gestaoacademica\local\servicos\estrutura;
use local_gestaoacademica\local\servicos\gestor;
use local_gestaoacademica\local\servicos\legendas;
use local_gestaoacademica\local\servicos\listas_presenca;
use local_gestaoacademica\local\servicos\metodologias;
use local_gestaoacademica\local\servicos\programacao;
use local_gestaoacademica\local\servicos\projetos;
use local_gestaoacademica\local\servicos\unidades;

global $DB, $USER;

/** Prefixo de todos os títulos criados (diferente dos outros fixtures). */
const GFLD_PREFIXO = '[TESTE-LD] ';

/** Prefixo dos usernames criados. */
const GFLD_USUARIO = 'gfixld_';

/** Senha dos usuários de teste. */
const GFLD_SENHA = 'Fixture#2026a';

/** Quantidade de listas e de diários. */
const GFLD_QUANTOS = 10;

/** Quantidade de estudantes matriculados no curso de teste. */
const GFLD_ALUNOS = 5;

/**
 * Remove tudo o que o fixture criou.
 *
 * Listas e diários saem primeiro, pelos serviços: eles limpam etapas, caixas e
 * pareceres. Depois sai o meio acadêmico, na ordem inversa das dependências.
 */
function gfld_limpar(): void {
    global $DB, $USER;

    $like = static fn(string $coluna): string => $DB->sql_like($coluna, ':gfldp');
    $params = ['gfldp' => GFLD_PREFIXO . '%'];
    $ids = static function (string $tabela) use ($DB, $like, $params): array {
        return array_map('intval', $DB->get_fieldset_select($tabela, 'id', $like('title'), $params));
    };
    $autor = (int) ($USER->id ?? 0);

    foreach ($DB->get_records_select(enquetes::TABELA_ENQUETE, $like('title'), $params, '', 'id, modalidade') as $registro) {
        if ($registro->modalidade === listas_presenca::MODALIDADE) {
            listas_presenca::excluir_lista((int) $registro->id);
        }
    }

    // Curso acadêmico e vínculo (o vínculo sai junto com o curso).
    foreach ($ids(cursos::TABELA_CURSO) as $cursoacademico) {
        cursos::excluir(cursos::CURSO, $cursoacademico, $autor);
    }

    // Currículo (apaga os vínculos) e currículo didático.
    foreach ($ids(curriculos::TABELA_CURRICULO) as $curriculoid) {
        curriculos::excluir(curriculos::CURRICULO, $curriculoid, $autor);
    }
    foreach ($ids(unidades::TABELA_ELEMENTO) as $elementoid) {
        unidades::excluir(unidades::ELEMENTO, $elementoid, $autor);
    }
    foreach ($ids(unidades::TABELA_EMENTA) as $ementaid) {
        unidades::excluir(unidades::EMENTA, $ementaid, $autor);
    }
    foreach ($ids(unidades::TABELA_UNIDADE) as $unidadeid) {
        unidades::excluir(unidades::UNIDADE, $unidadeid, $autor);
    }
    foreach ($ids(curriculos::TABELA_MODULO) as $moduloid) {
        curriculos::excluir(curriculos::MODULO, $moduloid, $autor);
    }
    foreach ($ids(curriculos::TABELA_PERIODO) as $periodoid) {
        curriculos::excluir(curriculos::PERIODO, $periodoid, $autor);
    }
    foreach ($ids(projetos::TABELA) as $projetoid) {
        projetos::excluir($projetoid, $autor);
    }

    // Programação: excluir a agenda leva a programação, os dias e os eventos.
    foreach ($ids(programacao::TABELA_AGENDA) as $agendaid) {
        programacao::excluir(programacao::AGENDA, $agendaid, $autor);
    }
    foreach ($ids(programacao::TABELA_MODALIDADE) as $modalidadeid) {
        programacao::excluir(programacao::MODALIDADE, $modalidadeid, $autor);
    }

    // Fluxo, serviços e designações.
    foreach ($ids(enquetes::TABELA_TIPO) as $tipoid) {
        enquetes::excluir('tipo', $tipoid);
    }
    foreach ($ids(legendas::TABELA_LEGENDA) as $legendaid) {
        legendas::excluir($legendaid, $autor);
    }
    foreach ($ids(metodologias::TABELA) as $metodologiaid) {
        metodologias::excluir($metodologiaid, $autor);
    }
    foreach ($ids(docencias::TABELA) as $docenciaid) {
        docencias::excluir($docenciaid);
    }

    // Contexto ocupacional e ocupação do conteúdo, competências, especialidades e pessoas.
    foreach ($ids(estrutura::TABELA_CONTEXTO) as $contextoid) {
        estrutura::excluir(estrutura::CONTEXTO, $contextoid, $autor);
    }
    foreach ($ids(estrutura::TABELA_OCUPACAO) as $ocupacaoid) {
        estrutura::excluir(estrutura::OCUPACAO, $ocupacaoid, $autor);
    }
    foreach ($ids(competencias::TABELA_PERFIL) as $perfilid) {
        competencias::excluir(competencias::PERFIL, $perfilid, $autor);
    }
    foreach ($ids(competencias::TABELA_COMPETENCIA) as $competenciaid) {
        competencias::excluir(competencias::COMPETENCIA, $competenciaid, $autor);
    }
    foreach ($ids(especialidades::TABELA_ESPECIALIDADE) as $especialidadeid) {
        especialidades::excluir('especialidade', $especialidadeid, $autor);
    }
    foreach ($ids(especialidades::TABELA_QUADRO) as $quadroid) {
        especialidades::excluir('quadro', $quadroid, $autor);
    }
    foreach ($ids('local_gestaoacademica_subturma') as $subturmaid) {
        gestor::excluir(gestor::TIPO_SUBTURMA, $subturmaid);
    }
    foreach ($ids('local_gestaoacademica_turma') as $turmaid) {
        gestor::excluir(gestor::TIPO_TURMA, $turmaid);
    }

    // Curso do Moodle de teste.
    foreach (
        $DB->get_records_select(
            'course',
            $DB->sql_like('fullname', ':gfldp'),
            ['gfldp' => GFLD_PREFIXO . '%'],
            '',
            'id'
        ) as $curso
    ) {
        if ((int) $curso->id > 1) {
            delete_course($DB->get_record('course', ['id' => $curso->id], '*', MUST_EXIST), false);
        }
    }

    foreach (
        $DB->get_records_select(
            'user',
            $DB->sql_like('username', ':gfldu'),
            ['gfldu' => GFLD_USUARIO . '%'],
            '',
            'id'
        ) as $usuario
    ) {
        delete_user($DB->get_record('user', ['id' => $usuario->id], '*', MUST_EXIST));
    }
}

/**
 * Cria (ou reaproveita) um usuário de teste.
 *
 * @param string $username
 * @param string $firstname
 * @param string $lastname
 * @return int id do usuário
 */
function gfld_usuario(string $username, string $firstname, string $lastname): int {
    global $DB;

    $existente = $DB->get_record('user', ['username' => $username, 'deleted' => 0], 'id');
    if ($existente) {
        return (int) $existente->id;
    }

    $usuario = create_user_record($username, GFLD_SENHA, 'manual');
    $usuario->firstname = $firstname;
    $usuario->lastname = $lastname;
    $usuario->email = $username . '@example.test';
    user_update_user($usuario, false, false);

    return (int) $usuario->id;
}

/**
 * Título do registro do fixture, com o número na ordem.
 *
 * @param string $rotulo
 * @param int $indice
 * @return string
 */
function gfld_titulo(string $rotulo, int $indice): string {
    return GFLD_PREFIXO . $rotulo . ' ' . str_pad((string) $indice, 2, '0', STR_PAD_LEFT);
}

// Opções da linha de comando.
[$opcoes, $resto] = cli_get_params(['help' => false, 'limpar' => false], ['h' => 'help']);

if ($resto) {
    cli_error('Argumentos desconhecidos: ' . implode(' ', $resto));
}

if (!empty($opcoes['help'])) {
    echo <<<TEXTO
Cria (ou recria) as listas de presença e os diários de instrução de teste.

  --limpar      só apaga os registros do fixture (inclusive o curso de teste)
  -h, --help    esta ajuda

TEXTO;
    exit(0);
}

cli_writeln('Limpando os registros anteriores do fixture...');
gfld_limpar();

if (!empty($opcoes['limpar'])) {
    cli_writeln('Registros do fixture apagados.');
    exit(0);
}

$admins = array_values(get_admins());
if (!$admins) {
    cli_error('Nenhum administrador encontrado: o fluxo precisa de um responsável.');
}
$admin = $DB->get_record('user', ['id' => (int) $admins[0]->id], '*', MUST_EXIST);
$USER = $admin;
$autor = (int) $admin->id;

cli_writeln('Criando o curso do Moodle e os estudantes...');
$categoria = core_course_category::get_default();
$curso = create_course((object) [
    'fullname' => GFLD_PREFIXO . 'Curso de teste',
    'shortname' => 'TESTE-LD-' . substr((string) time(), -6),
    'category' => $categoria->id,
    'format' => 'topics',
    'numsections' => 1,
    'visible' => 0,
]);
$courseid = (int) $curso->id;

$roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
$plugin = enrol_get_plugin('manual');
$instancia = $DB->get_record('enrol', ['courseid' => $courseid, 'enrol' => 'manual'], '*', MUST_EXIST);

$estudantes = [];
for ($i = 1; $i <= GFLD_ALUNOS; $i++) {
    $estudantes[$i] = gfld_usuario(
        GFLD_USUARIO . 'aluno_' . $i,
        'Estudante',
        'de teste ' . str_pad((string) $i, 2, '0', STR_PAD_LEFT)
    );
    $plugin->enrol_user($instancia, $estudantes[$i], $roleid);
}

cli_writeln('Criando competência, perfil, quadro e especialidade do vínculo...');
$competencia = competencias::salvar_competencia([
    'title' => GFLD_PREFIXO . 'Competência do curso de teste',
], $autor);
$perfil = competencias::salvar_perfil([
    'title' => GFLD_PREFIXO . 'Perfil do curso de teste',
    'competenciaids' => [$competencia],
], $autor);
// O conteúdo curricular relaciona contextos ocupacionais; a competência chega a ele
// pelo contexto.
$ocupacaocontexto = estrutura::salvar_item(estrutura::TABELA_OCUPACAO, [
    'title' => GFLD_PREFIXO . 'Ocupação do curso de teste',
], $autor);
$contexto = estrutura::salvar_contexto([
    'title' => GFLD_PREFIXO . 'Contexto ocupacional do curso de teste',
    'ocupacaoids' => [$ocupacaocontexto],
    'competenciaids' => [$competencia],
], $autor);
$quadro = especialidades::salvar_quadro([
    'title' => GFLD_PREFIXO . 'Quadro do curso de teste',
], $autor);
$especialidade = especialidades::salvar_especialidade([
    'title' => GFLD_PREFIXO . 'Especialidade do curso de teste',
    'quadroids' => [$quadro],
], $autor);

cli_writeln('Criando turma, subturma e unidades didáticas...');
$turma = gestor::salvar(gestor::TIPO_TURMA, [
    'title' => GFLD_PREFIXO . 'Turma do curso de teste',
    'userids' => array_values($estudantes),
], $autor);
$subturma = gestor::salvar(gestor::TIPO_SUBTURMA, [
    'title' => GFLD_PREFIXO . 'Subturma do curso de teste',
    'turmaids' => [$turma],
    'userids' => array_values($estudantes),
], $autor);

$unidade = [];
$ementa = [];
$conteudos = [];
for ($i = 1; $i <= 2; $i++) {
    $unidade[$i] = unidades::salvar_unidade([
        'title' => GFLD_PREFIXO . 'Unidade didática ' . $i,
        'tiponome' => unidades::TIPOS_UNIDADE[0],
    ], $autor);
    $ementa[$i] = unidades::salvar_ementa([
        'title' => GFLD_PREFIXO . 'Ementa ' . $i,
        'unidadecurricularids' => [$unidade[$i]],
    ], $autor);
    $conteudos[$i] = [];
    for ($c = 1; $c <= 3; $c++) {
        $conteudos[$i][] = unidades::salvar_elemento([
            'title' => GFLD_PREFIXO . 'Conteúdo ' . $i . '.' . $c,
            'ementaids' => [$ementa[$i]],
            'contextoids' => [$contexto],
            'tipoconteudonome' => unidades::TIPOS_CONTEUDO[($c - 1) % count(unidades::TIPOS_CONTEUDO)],
            'teoria' => 1,
            'pratica' => 1,
        ], $autor);
    }
}

cli_writeln('Ligando as unidades ao curso (currículo e vínculo do curso)...');
$modulo = curriculos::salvar_modulo(['title' => GFLD_PREFIXO . 'Módulo'], $autor);
$periodo = curriculos::salvar_periodo(['title' => GFLD_PREFIXO . 'Período'], $autor);
$curriculo = curriculos::salvar_curriculo([
    'title' => GFLD_PREFIXO . 'Currículo',
    'datainicio' => '01/02/2026',
], $autor);
curriculos::salvar_vinculos($curriculo, [
    [
        'unidadecurricularid' => $unidade[1],
        'cargahoraria' => '80',
        'modulotipoid' => $modulo,
        'periodotipoid' => $periodo,
        'courseids' => [$courseid],
    ],
    [
        'unidadecurricularid' => $unidade[2],
        'cargahoraria' => '60',
        'modulotipoid' => $modulo,
        'periodotipoid' => $periodo,
        'courseids' => [$courseid],
    ],
], $autor);

$projeto = projetos::salvar_projeto([
    'title' => GFLD_PREFIXO . 'Projeto pedagógico',
    'sigla' => 'TLD',
    'frequencia' => 75,
    // O vínculo do curso herda currículo e perfil do projeto; sem eles a
    // gravação do vínculo é recusada (`erro_curso_vinculo_projeto_sem_curriculo`).
    'curriculoid' => $curriculo,
    'perfilid' => $perfil,
], $autor);
$cursoacademico = cursos::salvar_curso([
    'title' => GFLD_PREFIXO . 'Curso acadêmico',
    'sigla' => 'TLD',
], $autor);
cursos::salvar_vinculo([
    'cursoid' => $cursoacademico,
    'projetoid' => $projeto,
    'curriculoid' => $curriculo,
    'perfilid' => $perfil,
    'turmaids' => [$turma],
    'especialidadeids' => [$especialidade],
], $autor);

cli_writeln('Criando agenda, modalidade de horário e programação...');
// A modalidade de horário é escolhida na agenda; a programação a herda.
$modalidade = programacao::salvar_modalidade([
    'title' => GFLD_PREFIXO . 'Modalidade de horário',
    'eventos' => [['name' => 'Aula', 'starttime' => '08:00', 'endtime' => '09:00']],
], $autor);
$agenda = programacao::salvar_agenda([
    'title' => GFLD_PREFIXO . 'Agenda',
    'modalidadeid' => $modalidade,
], $autor);

$dias = [];
$inicio = strtotime('2026-09-01');
for ($i = 1; $i <= GFLD_QUANTOS; $i++) {
    $dias[] = [
        'data' => date('Y-m-d', $inicio + (($i - 1) * 7 * DAYSECS)),
        'eventos' => [[
            'name' => GFLD_PREFIXO . 'Aula ' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
            'starttime' => '08:00',
            'endtime' => '09:00',
            'unidadeids' => [$unidade[(($i - 1) % 2) + 1]],
            'projetoid' => $projeto,
            'subturmaids' => [$subturma],
        ]],
    ];
}
programacao::salvar_programacao([
    'agendaid' => $agenda,
    'dias' => $dias,
], $autor);

// Encontros do fixture, na ordem da programação.
$eventos = [];
foreach (
    $DB->get_records_select(
        programacao::TABELA_EVENTO,
        $DB->sql_like('name', ':gfldp'),
        ['gfldp' => GFLD_PREFIXO . 'Aula %'],
        'name ASC',
        'id, name'
    ) as $evento
) {
    $eventos[] = (int) $evento->id;
}
if (count($eventos) !== GFLD_QUANTOS) {
    cli_error('Esperava ' . GFLD_QUANTOS . ' encontros, encontrei ' . count($eventos) . '.');
}

cli_writeln('Criando o fluxo, as legendas, a metodologia e a designação...');
$tipo = enquetes::salvar_tipo([
    'title' => GFLD_PREFIXO . 'Fluxo da lista e do diário',
    'modalidades' => [listas_presenca::MODALIDADE],
    'tarefas' => [
        ['tipo' => 'analise', 'userid' => $autor],
        ['tipo' => 'arquivamento', 'userid' => $autor],
    ],
], $autor);
$legendamotivo = legendas::salvar([
    'title' => GFLD_PREFIXO . 'Legenda de motivo de ausência',
    'sigla' => 'AUS',
    'servicos' => [legendas::SERVICO_LISTA_PRESENCA],
], $autor);
$legendafato = legendas::salvar([
    'title' => GFLD_PREFIXO . 'Legenda de fato observado',
    'sigla' => 'FAT',
    'servicos' => [legendas::SERVICO_DIARIO],
], $autor);
// Inserção direta: o cadastro novo exige a imagem do passo a passo, que o
// fixture não monta. As listas e os diários usam só o id da metodologia.
$agorametodologia = time();
$metodologia = $DB->insert_record('local_gestaoacademica_metodologia_didatica', (object) [
    'title' => GFLD_PREFIXO . 'Metodologia da aula',
    'description' => 'Metodologia de teste do fixture.',
    'sigla' => 'MET',
    'passos' => '',
    'timecreated' => $agorametodologia,
    'timemodified' => $agorametodologia,
    'usermodified' => $autor,
]);
docencias::salvar([
    'title' => GFLD_PREFIXO . 'Designação do administrador',
    'userid' => $autor,
    'unidadeids' => [$unidade[1], $unidade[2]],
    'datainicio' => '01/01/2026',
    'datafim' => '31/12/2027',
], $autor);

cli_writeln('Criando as listas de presença...');
$estudantesdassubturmas = listas_presenca::estudantes_das_subturmas($courseid, [$subturma]);
if (!$estudantesdassubturmas) {
    cli_error('Nenhum estudante inscrito na subturma: confira a matrícula do curso de teste.');
}
for ($i = 1; $i <= GFLD_QUANTOS; $i++) {
    $alunos = [];
    $total = count($estudantesdassubturmas);
    foreach ($estudantesdassubturmas as $posicao => $estudante) {
        // O último estudante de cada lista fica ausente, com o motivo da legenda.
        $ausente = $posicao === $total - 1;
        $aluno = [
            'userid' => (int) $estudante['id'],
            'presenca' => $ausente ? 'A' : 'P',
        ];
        if ($ausente) {
            $aluno['motivolegendaid'] = $legendamotivo;
        }
        $alunos[] = $aluno;
    }
    listas_presenca::salvar_lista([
        'title' => gfld_titulo('Lista de presença', $i),
        'tipoid' => $tipo,
        'projetoid' => $projeto,
        'eventos' => [$eventos[$i - 1]],
        'alunos' => $alunos,
        'acessoirregular' => 1,
        'docenteausente' => 1,
        'observacoes' => 'Lista criada pela fixture de listas e diários.',
    ], $autor);
}

cli_writeln('Gravando o cronograma de aprendizagem dos presentes (Diário de aprendizagem)...');
for ($i = 1; $i <= GFLD_QUANTOS; $i++) {
    $unidadedoencontro = (($i - 1) % 2) + 1;
    // Só os presentes na lista de presença do evento recebem o plano.
    $presentes = diarios::estudantes_do_diario($courseid, [$eventos[$i - 1]])['estudantes'];
    if (!$presentes) {
        continue;
    }
    $alunos = [];
    foreach ($presentes as $posicao => $estudante) {
        $alunos[] = [
            'userid' => (int) $estudante['id'],
            'observacao' => 'Observação ' . $i . ' do estudante ' . ($posicao + 1) . '.',
            'fatolegendaids' => $posicao === 0 ? [$legendafato] : [],
            'ementaids' => [$ementa[$unidadedoencontro]],
            'conteudoids' => $conteudos[$unidadedoencontro],
            'metodologiaids' => [$metodologia],
        ];
    }
    diarios::salvar(['cursoid' => $courseid, 'eventos' => [$eventos[$i - 1]], 'alunos' => $alunos], $autor);
}

cli_writeln('');
cli_writeln('Fixtures de listas e diários criadas:');
cli_writeln('  listas de presença: ' . GFLD_QUANTOS);
cli_writeln('  cronogramas de aprendizagem gravados: ' . GFLD_QUANTOS . ' evento(s)');
cli_writeln('  curso do Moodle de teste: ' . format_string($curso->fullname) . ' (id ' . $courseid . ')');
cli_writeln('  estudantes matriculados: ' . GFLD_ALUNOS . ' (senha ' . GFLD_SENHA . ')');
cli_writeln('');
cli_writeln('Para apagar depois: php local/gestaoacademica/cli/fixtures_listas_diarios.php --limpar');
