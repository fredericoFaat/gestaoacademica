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
 * Fixtures dos cadastros de teste (AGENTS.md §20).
 *
 * Cria dez registros de cada cadastro do plugin, todos com o prefixo
 * `[TESTE-CAD] `, sem dados pessoais reais:
 *
 * - estrutura: setores, ocupações (com certificação e perfil), contextos
 *   ocupacionais e as designações dos docentes de teste;
 * - pessoas: grupos, turmas (com os grupos) e subturmas (com as turmas);
 * - competências: modalidades de competência, competências, perfis por
 *   competências, funções cognitivas, quadros, especialidades e certificações;
 * - currículo: módulos, períodos, unidades didáticas (cada uma com **duas
 *   ementas** e **dez conteúdos curriculares**), currículos com dois vínculos,
 *   pré-requisitos, modalidades de avaliação e avaliações;
 * - cursos: modalidades de curso e projetos pedagógicos;
 * - fluxo: modalidades de fluxo (marcadas para as cinco modalidades), de
 *   check-list, de informe, de aviso, de enquete e de horário;
 * - serviços: legendas (motivo de ausência e fato observado), metodologias
 *   didáticas e agendas.
 *
 * A gravação usa os serviços do plugin, como a tela: as validações, os códigos
 * automáticos e as cascatas são os reais. O script limpa os próprios registros
 * antes de recriar, então rodar de novo não duplica nada; `--limpar` só apaga.
 *
 * **Não usar em site com dados reais de estudantes**: o fixture grava no banco
 * do site.
 *
 * Uso:
 *
 *     php local/gestaoacademica/cli/fixtures_cadastros.php
 *     php local/gestaoacademica/cli/fixtures_cadastros.php --limpar
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/user/lib.php');

use local_gestaoacademica\local\servicos\competencias;
use local_gestaoacademica\local\servicos\competencia_modalidades;
use local_gestaoacademica\local\servicos\curriculos;
use local_gestaoacademica\local\servicos\cursos;
use local_gestaoacademica\local\servicos\docencias;
use local_gestaoacademica\local\servicos\enquetes;
use local_gestaoacademica\local\servicos\especialidades;
use local_gestaoacademica\local\servicos\estrutura;
use local_gestaoacademica\local\servicos\gestor;
use local_gestaoacademica\local\servicos\informes;
use local_gestaoacademica\local\servicos\legendas;
use local_gestaoacademica\local\servicos\metodologias;
use local_gestaoacademica\local\servicos\programacao;
use local_gestaoacademica\local\servicos\projetos;
use local_gestaoacademica\local\servicos\publicacoes;
use local_gestaoacademica\local\servicos\unidades;

global $DB, $USER;

/** Prefixo de todos os títulos criados (diferente dos outros fixtures). */
const GFCAD_PREFIXO = '[TESTE-CAD] ';

/** Prefixo dos usernames criados. */
const GFCAD_USUARIO = 'gfixcad_';

/** Senha dos usuários de teste. */
const GFCAD_SENHA = 'Fixture#2026a';

/** Quantidade de registros de cada cadastro. */
const GFCAD_QUANTOS = 10;

/**
 * Remove tudo o que o fixture criou.
 *
 * A ordem é a inversa das dependências: primeiro o que aponta para os outros
 * (avaliações, vínculos, currículos, designações, conteúdos) e por último os
 * cadastros de base. Assim nenhuma exclusão esbarra em registro em uso.
 * A limpeza é direta nas tabelas porque todos os registros do fixture saem
 * juntos; a gravação continua sendo pelos serviços.
 */
function gfcad_limpar(): void {
    global $DB;

    $like = static fn(string $coluna): string => $DB->sql_like($coluna, ':gfcadp');
    $params = ['gfcadp' => GFCAD_PREFIXO . '%'];
    $ids = static function (string $tabela) use ($DB, $like, $params): array {
        return array_map('intval', $DB->get_fieldset_select($tabela, 'id', $like('title'), $params));
    };

    // Currículo: avaliações, vínculos e currículos.
    $DB->delete_records_select('local_gestaoacademica_curriculo_avaliacao', $like('title'), $params);
    foreach ($ids('local_gestaoacademica_curriculo') as $curriculoid) {
        $DB->delete_records('local_gestaoacademica_curriculo_vinculo', ['curriculoid' => $curriculoid]);
    }
    $DB->delete_records_select('local_gestaoacademica_curriculo', $like('title'), $params);
    foreach (
        [
        'local_gestaoacademica_curriculo_modulo_tipo',
        'local_gestaoacademica_curriculo_periodo_tipo',
        'local_gestaoacademica_curriculo_avaliacao_tipo',
        'local_gestaoacademica_projeto_pedagogico',
        'local_gestaoacademica_curso_tipo',
        ] as $tabela
    ) {
        $DB->delete_records_select($tabela, $like('title'), $params);
    }

    // Designações e currículo didático.
    $DB->delete_records_select('local_gestaoacademica_docencia', $like('title'), $params);
    $DB->delete_records_select('local_gestaoacademica_unidade_curricular_elemento', $like('title'), $params);
    $DB->delete_records_select('local_gestaoacademica_unidade_curricular_ementa', $like('title'), $params);
    $DB->delete_records_select('local_gestaoacademica_unidade_curricular', $like('title'), $params);

    // Programação: toda agenda nasce com a programação vazia dela.
    foreach ($ids('local_gestaoacademica_agenda') as $agendaid) {
        $DB->delete_records('local_gestaoacademica_programacao', ['agendaid' => $agendaid]);
    }
    $DB->delete_records_select('local_gestaoacademica_agenda', $like('title'), $params);
    foreach ($ids('local_gestaoacademica_horario_modalidade') as $modalidadeid) {
        $DB->delete_records('local_gestaoacademica_horario_modalidade_evento', ['modalidadeid' => $modalidadeid]);
    }
    $DB->delete_records_select('local_gestaoacademica_horario_modalidade', $like('title'), $params);

    // Fluxo: fila do tipo antes do tipo; modalidades dos cinco fluxos.
    foreach ($ids('local_gestaoacademica_fluxo_tipo') as $tipoid) {
        $DB->delete_records('local_gestaoacademica_enquete_tarefa', ['tipoid' => $tipoid]);
    }
    $DB->delete_records_select('local_gestaoacademica_fluxo_tipo', $like('title'), $params);
    foreach (
        [
        'local_gestaoacademica_enquete_modalidade',
        'local_gestaoacademica_informe_modalidade',
        'local_gestaoacademica_informe_modalidade_texto',
        'local_gestaoacademica_publicacao_modalidade',
        'local_gestaoacademica_legenda',
        'local_gestaoacademica_metodologia_didatica',
        'local_gestaoacademica_funcao_cognitiva',
        'local_gestaoacademica_competencia_modalidade',
        ] as $tabela
    ) {
        $DB->delete_records_select($tabela, $like('title'), $params);
    }

    // Pessoas: subturma, turma (com o índice de participantes) e grupo.
    $DB->delete_records_select('local_gestaoacademica_subturma', $like('title'), $params);
    foreach ($ids('local_gestaoacademica_turma') as $turmaid) {
        $DB->delete_records('local_gestaoacademica_turma_usuario', ['turmaid' => $turmaid]);
    }
    $DB->delete_records_select('local_gestaoacademica_turma', $like('title'), $params);
    $DB->delete_records_select('local_gestaoacademica_grupo', $like('title'), $params);

    // Estrutura e competências.
    $DB->delete_records_select('local_gestaoacademica_contexto_emprego', $like('title'), $params);
    $DB->delete_records_select('local_gestaoacademica_ocupacao', $like('title'), $params);
    $DB->delete_records_select('local_gestaoacademica_setor', $like('title'), $params);
    $DB->delete_records_select('local_gestaoacademica_especialidade', $like('title'), $params);
    $DB->delete_records_select('local_gestaoacademica_quadro', $like('title'), $params);
    $DB->delete_records_select('local_gestaoacademica_certificacao', $like('title'), $params);
    $DB->delete_records_select('local_gestaoacademica_perfil', $like('title'), $params);
    $DB->delete_records_select('local_gestaoacademica_competencia', $like('title'), $params);

    foreach (
        $DB->get_records_select(
            'user',
            $DB->sql_like('username', ':gfcadu'),
            ['gfcadu' => GFCAD_USUARIO . '%'],
            '',
            'id'
        ) as $usuario
    ) {
        delete_user($DB->get_record('user', ['id' => $usuario->id], '*', MUST_EXIST));
    }
}

/**
 * Cria (ou reaproveita) um docente de teste.
 *
 * @param int $indice
 * @return int id do usuário
 */
function gfcad_usuario(int $indice): int {
    global $DB;

    $username = GFCAD_USUARIO . $indice;
    $existente = $DB->get_record('user', ['username' => $username, 'deleted' => 0], 'id');
    if ($existente) {
        return (int) $existente->id;
    }

    $usuario = create_user_record($username, GFCAD_SENHA, 'manual');
    $usuario->firstname = 'Docente';
    $usuario->lastname = 'de teste ' . str_pad((string) $indice, 2, '0', STR_PAD_LEFT);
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
function gfcad_titulo(string $rotulo, int $indice): string {
    return GFCAD_PREFIXO . $rotulo . ' ' . str_pad((string) $indice, 2, '0', STR_PAD_LEFT);
}

// Opções da linha de comando.
[$opcoes, $resto] = cli_get_params(['help' => false, 'limpar' => false], ['h' => 'help']);

if ($resto) {
    cli_error('Argumentos desconhecidos: ' . implode(' ', $resto));
}

if (!empty($opcoes['help'])) {
    echo <<<TEXTO
Cria (ou recria) os cadastros de teste do plugin.

  --limpar      só apaga os registros do fixture
  -h, --help    esta ajuda

TEXTO;
    exit(0);
}

cli_writeln('Limpando os registros anteriores do fixture...');
gfcad_limpar();

if (!empty($opcoes['limpar'])) {
    cli_writeln('Registros do fixture apagados.');
    exit(0);
}

$admins = array_values(get_admins());
if (!$admins) {
    cli_error('Nenhum administrador encontrado: os cadastros precisam de um autor.');
}
$admin = $DB->get_record('user', ['id' => (int) $admins[0]->id], '*', MUST_EXIST);
$USER = $admin;
$autor = (int) $admin->id;

$docentes = [];
for ($i = 1; $i <= GFCAD_QUANTOS; $i++) {
    $docentes[$i] = gfcad_usuario($i);
}

cli_writeln('Competências: modalidades, competências, perfis e funções cognitivas...');
$modalidadescompetencia = [];
$competenciascriadas = [];
$perfis = [];
$funcoes = [];
for ($i = 1; $i <= GFCAD_QUANTOS; $i++) {
    $modalidadescompetencia[$i] = competencia_modalidades::salvar([
        'title' => gfcad_titulo('Modalidade de competência', $i),
        'sigla' => 'MC' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
        'description' => 'Modalidade criada pela fixture dos cadastros.',
    ], $autor);
}
for ($i = 1; $i <= GFCAD_QUANTOS; $i++) {
    $competenciascriadas[$i] = competencias::salvar_competencia([
        'title' => gfcad_titulo('Competência', $i),
        'description' => 'Competência ' . $i . ' criada pela fixture dos cadastros.',
        'modalidadeids' => [$modalidadescompetencia[$i]],
    ], $autor);
}
for ($i = 1; $i <= GFCAD_QUANTOS; $i++) {
    $perfis[$i] = competencias::salvar_perfil([
        'title' => gfcad_titulo('Perfil por competências', $i),
        'sigla' => 'PC' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
        'description' => 'Perfil ' . $i . ' criado pela fixture dos cadastros.',
        'competenciaids' => [$competenciascriadas[$i]],
    ], $autor);
}
for ($i = 1; $i <= GFCAD_QUANTOS; $i++) {
    $funcoes[$i] = competencias::salvar_funcao_cognitiva([
        'title' => gfcad_titulo('Função cognitiva', $i),
        'sigla' => 'FC' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
    ], $autor);
}

cli_writeln('Quadros, especialidades e certificações...');
$quadros = [];
$certificacoes = [];
for ($i = 1; $i <= GFCAD_QUANTOS; $i++) {
    $quadros[$i] = especialidades::salvar_quadro([
        'title' => gfcad_titulo('Quadro', $i),
        'sigla' => 'QD' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
    ], $autor);
}
$especialidades = [];
for ($i = 1; $i <= GFCAD_QUANTOS; $i++) {
    $especialidades[$i] = especialidades::salvar_especialidade([
        'title' => gfcad_titulo('Especialidade', $i),
        'sigla' => 'ES' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
        'quadroids' => [$quadros[$i]],
    ], $autor);
}
for ($i = 1; $i <= GFCAD_QUANTOS; $i++) {
    $certificacoes[$i] = especialidades::salvar_certificacao([
        'title' => gfcad_titulo('Certificação', $i),
        'sigla' => 'CT' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
    ], $autor);
}

cli_writeln('Setores, ocupações e contextos ocupacionais...');
$setores = [];
$ocupacoes = [];
$contextos = [];
for ($i = 1; $i <= GFCAD_QUANTOS; $i++) {
    $setores[$i] = estrutura::salvar_item(estrutura::TABELA_SETOR, [
        'title' => gfcad_titulo('Setor', $i),
        'description' => 'Setor ' . $i . ' criado pela fixture dos cadastros.',
    ], $autor);
}
for ($i = 1; $i <= GFCAD_QUANTOS; $i++) {
    $ocupacoes[$i] = estrutura::salvar_item(estrutura::TABELA_OCUPACAO, [
        'title' => gfcad_titulo('Ocupação', $i),
        'description' => 'Ocupação ' . $i . ' criada pela fixture dos cadastros.',
        'certificacaoids' => [$certificacoes[$i]],
        'perfilids' => [$perfis[$i]],
    ], $autor);
}
for ($i = 1; $i <= GFCAD_QUANTOS; $i++) {
    $contextos[$i] = estrutura::salvar_contexto([
        'title' => gfcad_titulo('Contexto ocupacional', $i),
        'sigla' => 'CX' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
        'ocupacaoids' => [$ocupacoes[$i]],
        'competenciaids' => [$competenciascriadas[$i]],
    ], $autor);
}

cli_writeln('Grupos, turmas e subturmas...');
$grupos = [];
$turmas = [];
$subturmas = [];
for ($i = 1; $i <= GFCAD_QUANTOS; $i++) {
    $grupos[$i] = gestor::salvar(gestor::TIPO_GRUPO, [
        'title' => gfcad_titulo('Grupo', $i),
        'description' => 'Grupo ' . $i . ' criado pela fixture dos cadastros.',
        'userids' => $docentes,
    ], $autor);
}
for ($i = 1; $i <= GFCAD_QUANTOS; $i++) {
    $turmas[$i] = gestor::salvar(gestor::TIPO_TURMA, [
        'title' => gfcad_titulo('Turma', $i),
        'description' => 'Turma ' . $i . ' criada pela fixture dos cadastros.',
        'groupids' => [$grupos[$i]],
        'userids' => $docentes,
    ], $autor);
}
for ($i = 1; $i <= GFCAD_QUANTOS; $i++) {
    $subturmas[$i] = gestor::salvar(gestor::TIPO_SUBTURMA, [
        'title' => gfcad_titulo('Subturma', $i),
        'description' => 'Subturma ' . $i . ' criada pela fixture dos cadastros.',
        'turmaids' => [$turmas[$i]],
        'userids' => $docentes,
    ], $autor);
}

cli_writeln('Modalidades de fluxo e de check-list...');
$fluxos = [];
$checklists = [];
for ($i = 1; $i <= GFCAD_QUANTOS; $i++) {
    $fluxos[$i] = enquetes::salvar_tipo([
        'title' => gfcad_titulo('Modalidade de fluxo', $i),
        'description' => 'Uma análise e o arquivamento por último, ambos do administrador.',
        'modalidades' => ['enquete', 'informe', 'publicacao', 'lista_presenca', 'diario'],
        'tarefas' => [
            ['tipo' => 'analise', 'userid' => $autor],
            ['tipo' => 'arquivamento', 'userid' => $autor],
        ],
    ], $autor);
}
for ($i = 1; $i <= GFCAD_QUANTOS; $i++) {
    $checklists[$i] = informes::salvar_modalidade([
        'title' => gfcad_titulo('Modalidade de check-list', $i),
        'description' => 'Check-list ' . $i . ' criada pela fixture dos cadastros.',
        'itens' => [
            ['texto' => 'Documentação conferida'],
            ['texto' => 'Responsável identificado'],
            ['texto' => 'Registro revisado'],
        ],
    ], $autor);
}

cli_writeln('Modalidades de informe, de aviso e de enquete...');
$modalidadesinforme = [];
$modalidadesaviso = [];
$modalidadesenquete = [];
for ($i = 1; $i <= GFCAD_QUANTOS; $i++) {
    $modalidadesinforme[$i] = informes::salvar_modalidade_texto([
        'title' => gfcad_titulo('Modalidade de informe', $i),
        'tipoid' => $fluxos[$i],
        'areas' => [
            ['nome' => 'Relato', 'tipo' => 'texto'],
            ['nome' => 'Responsável', 'tipo' => 'input'],
        ],
    ], $autor);
}
for ($i = 1; $i <= GFCAD_QUANTOS; $i++) {
    $modalidadesaviso[$i] = publicacoes::salvar_modalidade([
        'title' => gfcad_titulo('Modalidade de aviso', $i),
        'tipoid' => $fluxos[$i],
        'template' => '{{usuarios}} — comunicado publicado em {{data}}.',
        'slots' => [
            ['token' => 'usuarios', 'tipo' => 'usuarios'],
            ['token' => 'data', 'tipo' => 'data'],
        ],
    ], $autor);
}
for ($i = 1; $i <= GFCAD_QUANTOS; $i++) {
    $modalidadesenquete[$i] = enquetes::salvar_modalidade([
        'title' => gfcad_titulo('Modalidade de enquete', $i),
        'tipoid' => $fluxos[$i],
        'perguntas' => [
            [
                'tipo' => 'escala10',
                'enunciado' => 'Como você avalia a atividade ' . $i . '?',
            ],
        ],
    ], $autor);
}

cli_writeln('Modalidades de horário e agendas...');
$horarios = [];
$agendas = [];
for ($i = 1; $i <= GFCAD_QUANTOS; $i++) {
    $horarios[$i] = programacao::salvar_modalidade([
        'title' => gfcad_titulo('Modalidade de horário', $i),
        'description' => 'Horário ' . $i . ' criado pela fixture dos cadastros.',
        'eventos' => [
            ['name' => 'Aula 1', 'starttime' => '08:00', 'endtime' => '08:50'],
            ['name' => 'Aula 2', 'starttime' => '09:00', 'endtime' => '09:50'],
        ],
    ], $autor);
}
for ($i = 1; $i <= GFCAD_QUANTOS; $i++) {
    $agendas[$i] = programacao::salvar_agenda([
        'title' => gfcad_titulo('Agenda', $i),
        'description' => 'Agenda ' . $i . ' criada pela fixture dos cadastros.',
        // A agenda escolhe a modalidade de horário que a programação herda.
        'modalidadeid' => $horarios[$i],
    ], $autor);
}

cli_writeln('Legendas e metodologias didáticas...');
$legendas = [];
$metodologias = [];
for ($i = 1; $i <= GFCAD_QUANTOS; $i++) {
    $legendas[$i] = legendas::salvar([
        'title' => gfcad_titulo('Legenda', $i),
        'sigla' => 'LG' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
        'servicos' => $i % 2 === 1
            ? [legendas::SERVICO_LISTA_PRESENCA]
            : [legendas::SERVICO_DIARIO],
    ], $autor);
}
for ($i = 1; $i <= GFCAD_QUANTOS; $i++) {
    // Inserção direta: o cadastro novo exige a imagem do passo a passo, que o
    // fixture não tem como montar sem GD. As listas e diários usam só o id da
    // metodologia, então a linha basta (o campo `passos` é legado e fica vazio).
    $agorametodologia = time();
    $metodologias[$i] = $DB->insert_record('local_gestaoacademica_metodologia_didatica', (object) [
        'title' => gfcad_titulo('Metodologia didática', $i),
        'description' => 'Metodologia de teste do fixture.',
        'sigla' => 'MD' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
        'passos' => '',
        'timecreated' => $agorametodologia,
        'timemodified' => $agorametodologia,
        'usermodified' => $autor,
    ]);
}

cli_writeln('Unidades didáticas, ementas e conteúdos curriculares...');
$unidades = [];
$ementas = [];
for ($i = 1; $i <= GFCAD_QUANTOS; $i++) {
    $unidades[$i] = unidades::salvar_unidade([
        'title' => gfcad_titulo('Unidade didática', $i),
        'sigla' => 'UC' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
        'tiponome' => unidades::TIPOS_UNIDADE[($i - 1) % count(unidades::TIPOS_UNIDADE)],
    ], $autor);
    // Duas ementas por unidade.
    $ementas[$i] = [];
    for ($e = 1; $e <= 2; $e++) {
        $ementas[$i][$e] = unidades::salvar_ementa([
            'title' => gfcad_titulo('Ementa da unidade ' . $i . ' -', $e),
            'unidadecurricularids' => [$unidades[$i]],
        ], $autor);
    }
    // Dez conteúdos curriculares, alternando entre as duas ementas.
    for ($c = 1; $c <= 10; $c++) {
        unidades::salvar_elemento([
            'title' => gfcad_titulo('Conteúdo da unidade ' . $i . ' -', $c),
            'ementaids' => [$ementas[$i][(($c - 1) % 2) + 1]],
            'competenciaids' => [$competenciascriadas[(($c - 1) % GFCAD_QUANTOS) + 1]],
            'tipoconteudonome' => unidades::TIPOS_CONTEUDO[($c - 1) % count(unidades::TIPOS_CONTEUDO)],
            'teoria' => 1,
            'pratica' => $c % 2 === 0 ? 1 : 0,
        ], $autor);
    }
}

cli_writeln('Designações dos docentes...');
for ($i = 1; $i <= GFCAD_QUANTOS; $i++) {
    docencias::salvar([
        'title' => gfcad_titulo('Designação', $i),
        'userid' => $docentes[$i],
        'unidadeids' => [$unidades[$i]],
        'ocupacaoids' => [$ocupacoes[$i]],
        'setorids' => [$setores[$i]],
        'datainicio' => '01/03/2026',
        'datafim' => '31/12/2027',
    ], $autor);
}

cli_writeln('Módulos, períodos, modalidades de avaliação e currículos...');
$modulos = [];
$periodos = [];
$modalidadesavaliacao = [];
$curriculos = [];
$avaliacoes = [];
for ($i = 1; $i <= GFCAD_QUANTOS; $i++) {
    $modulos[$i] = curriculos::salvar_modulo([
        'title' => gfcad_titulo('Módulo', $i),
    ], $autor);
}
for ($i = 1; $i <= GFCAD_QUANTOS; $i++) {
    $periodos[$i] = curriculos::salvar_periodo([
        'title' => gfcad_titulo('Período', $i),
    ], $autor);
}
for ($i = 1; $i <= GFCAD_QUANTOS; $i++) {
    $modalidadesavaliacao[$i] = curriculos::salvar_avaliacao_tipo([
        'title' => gfcad_titulo('Modalidade de avaliação', $i),
    ], $autor);
}

for ($i = 1; $i <= GFCAD_QUANTOS; $i++) {
    $curriculos[$i] = curriculos::salvar_curriculo([
        'title' => gfcad_titulo('Currículo', $i),
        'datainicio' => '01/02/2026',
    ], $autor);
    // Duas unidades por currículo: a unidade $i e a seguinte (a última volta para a primeira).
    $segunda = $i % GFCAD_QUANTOS + 1;
    $linhas = [
        [
            'unidadecurricularid' => $unidades[$i],
            'cargahoraria' => '80',
            'modulotipoid' => $modulos[$i],
            'periodotipoid' => $periodos[$i],
        ],
        [
            'unidadecurricularid' => $unidades[$segunda],
            'cargahoraria' => '60',
            'modulotipoid' => $modulos[$segunda],
            'periodotipoid' => $periodos[$segunda],
        ],
    ];
    curriculos::salvar_vinculos($curriculos[$i], $linhas, $autor);

    // Pré-requisito: a segunda unidade exige a primeira.
    $vinculos = array_values($DB->get_records(
        'local_gestaoacademica_curriculo_vinculo',
        ['curriculoid' => $curriculos[$i]],
        'id ASC',
        'id, unidadecurricularid'
    ));
    if (count($vinculos) === 2) {
        curriculos::salvar_prerequisitos(
            (int) $vinculos[1]->id,
            [(int) $vinculos[0]->unidadecurricularid],
            $autor
        );
    }

    $avaliacoes[$i] = curriculos::salvar_avaliacao([
        'title' => gfcad_titulo('Avaliação', $i),
        'sigla' => 'AV' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
        'unidadecurricularids' => [$unidades[$i]],
        'avaliacaotipoids' => [$modalidadesavaliacao[$i]],
    ], $autor);
}

cli_writeln('Modalidades de curso e projetos pedagógicos...');
for ($i = 1; $i <= GFCAD_QUANTOS; $i++) {
    cursos::salvar_tipo([
        'title' => gfcad_titulo('Modalidade de curso', $i),
    ], $autor);
}
for ($i = 1; $i <= GFCAD_QUANTOS; $i++) {
    projetos::salvar_projeto([
        'title' => gfcad_titulo('Projeto pedagógico', $i),
        'sigla' => 'PP' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
        'frequencia' => 75,
    ], $autor);
}

cli_writeln('');
cli_writeln('Fixtures dos cadastros criadas:');
cli_writeln('  grupos, turmas, subturmas, setores, ocupações, contextos: ' . GFCAD_QUANTOS . ' cada');
cli_writeln('  quadros, especialidades, certificações: ' . GFCAD_QUANTOS . ' cada');
cli_writeln('  competências, perfis, modalidades de competência, funções cognitivas: ' . GFCAD_QUANTOS . ' cada');
cli_writeln('  modalidades de fluxo, check-list, informe, aviso, enquete e horário: ' . GFCAD_QUANTOS . ' cada');
cli_writeln('  legendas, metodologias, agendas, designações: ' . GFCAD_QUANTOS . ' cada');
cli_writeln('  módulos, períodos, modalidades de avaliação, currículos, avaliações: ' . GFCAD_QUANTOS . ' cada');
cli_writeln('  modalidades de curso e projetos pedagógicos: ' . GFCAD_QUANTOS . ' cada');
cli_writeln('  unidades didáticas: ' . GFCAD_QUANTOS . ' (2 ementas e 10 conteúdos cada)');
cli_writeln('  usuários docentes de teste: ' . GFCAD_QUANTOS . ' (senha ' . GFCAD_SENHA . ')');
cli_writeln('');
cli_writeln('Para apagar depois: php local/gestaoacademica/cli/fixtures_cadastros.php --limpar');
