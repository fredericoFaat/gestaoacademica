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
 * Fixtures de avisos e informes de teste (AGENTS.md §20).
 *
 * Cria dez avisos e dez informes com prefixo `[TESTE-PUB]`, sem dados pessoais
 * reais, para conferir o Relatório, a Análise, o Arquivo e a Caixa:
 *
 * - **avisos**: três modalidades (usuários + data, usuários + ocupações + data e
 *   usuários + ações + data), com visibilidade em todos os perfis ou restrita, e
 *   um deles com check-list. Os quatro primeiros são arquivados (análise e
 *   arquivamento concluídos pelo administrador) e aparecem no card **Avisos** da
 *   Caixa; os demais ficam no fluxo;
 * - **informes**: três modalidades de informe (textarea e input), um deles com
 *   check-list; dois têm a análise concluída e um está arquivado, os outros ficam
 *   na primeira análise.
 *
 * O fluxo é o real: `publicacoes::salvar()`/`informes::salvar()` copiam a fila do
 * tipo para as etapas e entregam a primeira tarefa nas caixas, e o arquivamento
 * passa por `caixas::concluir_etapa()`. A fixture não escreve nas tabelas de
 * fluxo por fora.
 *
 * O script limpa os próprios registros antes de recriar, então rodar de novo não
 * duplica nada; `--limpar` só apaga. O prefixo é diferente do `[TESTE] ` das
 * enquetes para um fixture não apagar o outro.
 *
 * **Não usar em site com dados reais de estudantes**: o fixture grava no banco
 * do site.
 *
 * Uso:
 *
 *     php local/gestaoacademica/cli/fixtures_avisos_informes.php
 *     php local/gestaoacademica/cli/fixtures_avisos_informes.php --avisos=5 --informes=3
 *     php local/gestaoacademica/cli/fixtures_avisos_informes.php --limpar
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

use local_gestaoacademica\local\servicos\caixas;
use local_gestaoacademica\local\servicos\enquetes;
use local_gestaoacademica\local\servicos\estrutura;
use local_gestaoacademica\local\servicos\informes;
use local_gestaoacademica\local\servicos\publicacoes;

global $DB, $USER;

/** Prefixo de todos os títulos criados (diferente do fixture de enquetes). */
const GFAP_PREFIXO = '[TESTE-PUB] ';

/** Prefixo dos usernames criados. */
const GFAP_USUARIO = 'gfixpub_';

/** Senha dos usuários de teste. */
const GFAP_SENHA = 'Fixture#2026a';

/** Quantidade padrão de avisos. */
const GFAP_AVISOS = 10;
/** Quantidade padrão de informes. */
const GFAP_INFORMES = 10;

/**
 * Remove tudo o que o fixture criou.
 *
 * Avisos e informes saem primeiro: `publicacoes::excluir()` e `informes::excluir()`
 * limpam post, etapas, caixas e pareceres, e as modalidades em uso seriam
 * recusadas na exclusão.
 */
function gfap_limpar(): void {
    global $DB;

    $avisos = $DB->get_records_select(
        enquetes::TABELA_ENQUETE,
        "modalidade = :modalidade AND " . $DB->sql_like('title', ':prefixo'),
        ['modalidade' => publicacoes::MODALIDADE, 'prefixo' => GFAP_PREFIXO . '%'],
        '',
        'id'
    );
    foreach ($avisos as $aviso) {
        publicacoes::excluir((int) $aviso->id);
    }

    $registros = $DB->get_records_select(
        enquetes::TABELA_ENQUETE,
        "modalidade = :modalidade AND " . $DB->sql_like('title', ':prefixo'),
        ['modalidade' => informes::MODALIDADE, 'prefixo' => GFAP_PREFIXO . '%'],
        '',
        'id'
    );
    foreach ($registros as $informe) {
        informes::excluir((int) $informe->id);
    }

    foreach (
        $DB->get_records_select(
            informes::TABELA_MODALIDADE_TEXTO,
            $DB->sql_like('title', ':prefixo'),
            ['prefixo' => GFAP_PREFIXO . '%'],
            '',
            'id'
        ) as $modalidade
    ) {
        informes::excluir_modalidade_texto((int) $modalidade->id);
    }

    foreach (
        $DB->get_records_select(
            informes::TABELA_MODALIDADE,
            $DB->sql_like('title', ':prefixo'),
            ['prefixo' => GFAP_PREFIXO . '%'],
            '',
            'id'
        ) as $modalidade
    ) {
        informes::excluir_modalidade((int) $modalidade->id);
    }

    foreach (
        $DB->get_records_select(
            publicacoes::TABELA_MODALIDADE,
            $DB->sql_like('title', ':prefixo'),
            ['prefixo' => GFAP_PREFIXO . '%'],
            '',
            'id'
        ) as $modalidade
    ) {
        publicacoes::excluir_modalidade((int) $modalidade->id);
    }

    foreach (
        $DB->get_records_select(
            enquetes::TABELA_TIPO,
            $DB->sql_like('title', ':prefixo'),
            ['prefixo' => GFAP_PREFIXO . '%'],
            '',
            'id'
        ) as $tipo
    ) {
        enquetes::excluir('tipo', (int) $tipo->id);
    }

    $DB->delete_records_select(
        estrutura::TABELA_OCUPACAO,
        $DB->sql_like('title', ':prefixo'),
        ['prefixo' => GFAP_PREFIXO . '%']
    );

    $usuarios = $DB->get_records_select(
        'user',
        $DB->sql_like('username', ':prefixo'),
        ['prefixo' => GFAP_USUARIO . '%'],
        '',
        'id'
    );
    foreach ($usuarios as $usuario) {
        delete_user($DB->get_record('user', ['id' => $usuario->id], '*', MUST_EXIST));
    }
}

/**
 * Cria (ou reaproveita) um usuário de teste com nome completo.
 *
 * @param int $indice
 * @return int id do usuário
 */
function gfap_usuario(int $indice): int {
    global $DB;

    $username = GFAP_USUARIO . $indice;
    $existente = $DB->get_record('user', ['username' => $username, 'deleted' => 0], 'id');
    if ($existente) {
        return (int) $existente->id;
    }

    $usuario = create_user_record($username, GFAP_SENHA, 'manual');
    $usuario->firstname = 'Participante';
    $usuario->lastname = 'de teste ' . str_pad((string) $indice, 2, '0', STR_PAD_LEFT);
    $usuario->email = $username . '@example.test';
    user_update_user($usuario, false, false);

    return (int) $usuario->id;
}

// Opções da linha de comando.
[$opcoes, $resto] = cli_get_params(
    ['help' => false, 'limpar' => false, 'avisos' => GFAP_AVISOS, 'informes' => GFAP_INFORMES],
    ['h' => 'help']
);

if ($resto) {
    cli_error('Argumentos desconhecidos: ' . implode(' ', $resto));
}

if (!empty($opcoes['help'])) {
    echo <<<TEXTO
Cria (ou recria) os avisos e informes de teste do plugin.

  --avisos=N    avisos a criar (padrão 10)
  --informes=N  informes a criar (padrão 10)
  --limpar      só apaga os registros do fixture
  -h, --help    esta ajuda

TEXTO;
    exit(0);
}

$quantosavisos = max(1, (int) $opcoes['avisos']);
$quantosinformes = max(1, (int) $opcoes['informes']);

cli_writeln('Limpando os registros anteriores do fixture...');
gfap_limpar();

if (!empty($opcoes['limpar'])) {
    cli_writeln('Registros do fixture apagados.');
    exit(0);
}

// A análise e o arquivamento ficam com o primeiro administrador do site: é a
// conta com que o fluxo é conferido.
$admins = array_values(get_admins());
if (!$admins) {
    cli_error('Nenhum administrador encontrado: o fluxo precisa de um responsável.');
}
$admin = $DB->get_record('user', ['id' => (int) $admins[0]->id], '*', MUST_EXIST);
$USER = $admin;
$userids = [(int) $admin->id];
for ($i = 1; $i <= 2; $i++) {
    $userids[] = gfap_usuario($i);
}

cli_writeln('Criando as ocupações e as modalidades de fluxo...');

$ocupacaoa = estrutura::salvar_item(estrutura::TABELA_OCUPACAO, [
    'title' => GFAP_PREFIXO . 'Ocupação de teste A',
    'description' => 'Ocupação criada pela fixture de avisos e informes.',
], (int) $admin->id);
$ocupacaob = estrutura::salvar_item(estrutura::TABELA_OCUPACAO, [
    'title' => GFAP_PREFIXO . 'Ocupação de teste B',
    'description' => 'Segunda ocupação criada pela fixture de avisos e informes.',
], (int) $admin->id);

$tipoaviso = enquetes::salvar_tipo([
    'title' => GFAP_PREFIXO . 'Fluxo do aviso de teste',
    'description' => 'Uma análise (administrador) e o arquivamento por último.',
    'modalidades' => [publicacoes::MODALIDADE],
    'tarefas' => [
        ['tipo' => 'analise', 'userid' => (int) $admin->id],
        ['tipo' => 'arquivamento', 'userid' => (int) $admin->id],
    ],
], (int) $admin->id);

$tipoinforme = enquetes::salvar_tipo([
    'title' => GFAP_PREFIXO . 'Fluxo do informe de teste',
    'description' => 'Uma análise (administrador) e o arquivamento por último.',
    'modalidades' => [informes::MODALIDADE],
    'tarefas' => [
        ['tipo' => 'analise', 'userid' => (int) $admin->id],
        ['tipo' => 'arquivamento', 'userid' => (int) $admin->id],
    ],
], (int) $admin->id);

cli_writeln('Criando as modalidades de aviso...');

$modalidadeusuariosdata = publicacoes::salvar_modalidade([
    // Ao menos um perfil é obrigatório na modalidade (§11): todos, como antes.
    'perfis' => ['docente', 'tecnico', 'pedagogo', 'psicopedagogo', 'gestor_academico', 'discente'],
    'title' => GFAP_PREFIXO . 'Modalidade de comunicado com data',
    'tipoid' => $tipoaviso,
    'template' => '{{usuarios}} recebeu o comunicado em {{data}}.',
    'slots' => [
        ['token' => 'usuarios', 'tipo' => 'usuarios'],
        ['token' => 'data', 'tipo' => 'data'],
    ],
], (int) $admin->id);

$modalidadedesignacao = publicacoes::salvar_modalidade([
    // Ao menos um perfil é obrigatório na modalidade (§11): todos, como antes.
    'perfis' => ['docente', 'tecnico', 'pedagogo', 'psicopedagogo', 'gestor_academico', 'discente'],
    'title' => GFAP_PREFIXO . 'Modalidade de designação',
    'tipoid' => $tipoaviso,
    'template' => '{{usuarios}} foi designado para {{ocupacoes}} em {{data}}.',
    'slots' => [
        ['token' => 'usuarios', 'tipo' => 'usuarios'],
        ['token' => 'ocupacoes', 'tipo' => 'ocupacoes'],
        ['token' => 'data', 'tipo' => 'data'],
    ],
], (int) $admin->id);

$modalidadeacao = publicacoes::salvar_modalidade([
    // Ao menos um perfil é obrigatório na modalidade (§11): todos, como antes.
    'perfis' => ['docente', 'tecnico', 'pedagogo', 'psicopedagogo', 'gestor_academico', 'discente'],
    'title' => GFAP_PREFIXO . 'Modalidade de ação',
    'tipoid' => $tipoaviso,
    'template' => '{{usuarios}} — {{acoes}} em {{data}}.',
    'slots' => [
        ['token' => 'usuarios', 'tipo' => 'usuarios'],
        ['token' => 'acoes', 'tipo' => 'acoes'],
        ['token' => 'data', 'tipo' => 'data'],
    ],
], (int) $admin->id);

$checklistaviso = informes::salvar_modalidade([
    'title' => GFAP_PREFIXO . 'Check-list do aviso',
    'description' => 'Itens conferidos na análise do aviso.',
    'itens' => [
        ['texto' => 'Comunicado revisado pela coordenação'],
        ['texto' => 'Destinatários conferidos'],
        ['texto' => 'Publicação autorizada'],
    ],
], (int) $admin->id);

cli_writeln('Criando as modalidades de informe...');

$modalidaderelato = informes::salvar_modalidade_texto([
    // Ao menos um perfil é obrigatório na modalidade (§11): todos, como antes.
    'perfis' => ['docente', 'tecnico', 'pedagogo', 'psicopedagogo', 'gestor_academico', 'discente'],
    'title' => GFAP_PREFIXO . 'Modalidade de relato',
    'tipoid' => $tipoinforme,
    'areas' => [
        ['nome' => 'Relato', 'tipo' => 'texto'],
        ['nome' => 'Responsável', 'tipo' => 'input'],
    ],
], (int) $admin->id);

$modalidadeobservacoes = informes::salvar_modalidade_texto([
    // Ao menos um perfil é obrigatório na modalidade (§11): todos, como antes.
    'perfis' => ['docente', 'tecnico', 'pedagogo', 'psicopedagogo', 'gestor_academico', 'discente'],
    'title' => GFAP_PREFIXO . 'Modalidade de observações',
    'tipoid' => $tipoinforme,
    'areas' => [
        ['nome' => 'Descrição', 'tipo' => 'texto'],
        ['nome' => 'Observações', 'tipo' => 'texto'],
    ],
], (int) $admin->id);

$modalidadeparecer = informes::salvar_modalidade_texto([
    // Ao menos um perfil é obrigatório na modalidade (§11): todos, como antes.
    'perfis' => ['docente', 'tecnico', 'pedagogo', 'psicopedagogo', 'gestor_academico', 'discente'],
    'title' => GFAP_PREFIXO . 'Modalidade de parecer técnico',
    'tipoid' => $tipoinforme,
    'areas' => [
        ['nome' => 'Resumo', 'tipo' => 'input'],
        ['nome' => 'Detalhamento', 'tipo' => 'texto'],
        ['nome' => 'Referência', 'tipo' => 'input'],
    ],
], (int) $admin->id);

$checklistinforme = informes::salvar_modalidade([
    'title' => GFAP_PREFIXO . 'Check-list do informe',
    'description' => 'Itens conferidos na análise do informe.',
    'itens' => [
        ['texto' => 'Documentação anexada'],
        ['texto' => 'Assinatura do responsável'],
    ],
], (int) $admin->id);

cli_writeln('Criando os avisos...');

$modalidadesaviso = [
    ['id' => $modalidadeusuariosdata, 'tipo' => 'usuarios-data'],
    ['id' => $modalidadedesignacao, 'tipo' => 'designacao'],
    ['id' => $modalidadeacao, 'tipo' => 'acao'],
];

$avisoscriados = [];
for ($i = 1; $i <= $quantosavisos; $i++) {
    $modalidade = $modalidadesaviso[($i - 1) % count($modalidadesaviso)];
    $data = date('d/m/Y', strtotime('+' . (7 * $i) . ' days'));

    $valores = ['usuarios' => [(int) $admin->id, $userids[1]]];
    if ($modalidade['tipo'] === 'designacao') {
        $valores['usuarios'] = [(int) $admin->id, $userids[2]];
        $valores['ocupacoes'] = [$ocupacaoa, $ocupacaob];
    } else if ($modalidade['tipo'] === 'acao') {
        $valores['acoes'] = ['receber', 'presidir'];
    }
    $valores['data'] = $data;

    // Um de cada três avisos fica visível para todos os perfis (lista vazia).
    $perfis = match ($i % 3) {
        0 => [],
        1 => [publicacoes::PERFIL_GESTOR, publicacoes::PERFIL_DOCENTE],
        default => [publicacoes::PERFIL_DISCENTE],
    };

    $avisoid = publicacoes::salvar([
        'title' => GFAP_PREFIXO . 'Aviso de teste ' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
        'modalidadeid' => $modalidade['id'],
        // Um aviso de cada cinco leva a check-list da modalidade.
        'informemodalidadeid' => $i % 5 === 0 ? $checklistaviso : 0,
        'valores' => $valores,
        'perfis' => $perfis,
    ], (int) $admin->id);

    // Os quatro primeiros são arquivados: concluem a análise e o arquivamento e
    // passam a aparecer no card Avisos da Caixa (o arquivamento entrega o boletim).
    if ($i <= 4) {
        caixas::concluir_etapa($avisoid, (int) $admin->id, 'Parecer da análise da fixture.');
        caixas::concluir_etapa($avisoid, (int) $admin->id);
    }

    $avisoscriados[] = $avisoid;
}

cli_writeln('Criando os informes...');

$modalidadesinforme = [
    ['id' => $modalidaderelato, 'campos' => ['Relato', 'Responsável']],
    ['id' => $modalidadeobservacoes, 'campos' => ['Descrição', 'Observações']],
    ['id' => $modalidadeparecer, 'campos' => ['Resumo', 'Detalhamento', 'Referência']],
];

$informescriados = [];
for ($i = 1; $i <= $quantosinformes; $i++) {
    $modalidade = $modalidadesinforme[($i - 1) % count($modalidadesinforme)];

    $campos = [];
    foreach ($modalidade['campos'] as $posicao => $nome) {
        $campos[] = [
            'nome' => $nome,
            'valor' => 'Conteúdo de teste do informe ' . $i . ' — ' . $nome . ' ('
                . ($posicao + 1) . 'º campo da modalidade).',
        ];
    }

    $informeid = informes::salvar([
        'title' => GFAP_PREFIXO . 'Informe de teste ' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
        'informemodalidadetextoid' => $modalidade['id'],
        // Um informe de cada cinco leva a check-list da modalidade.
        'informemodalidadeid' => $i % 5 === 0 ? $checklistinforme : 0,
        'campos' => $campos,
    ], (int) $admin->id);

    // Dois ficam com a análise concluída e um é arquivado, para o Relatório e o
    // Arquivo mostrarem os três estados.
    if ($i <= 2) {
        caixas::concluir_etapa($informeid, (int) $admin->id, 'Parecer da análise da fixture.');
    }
    if ($i === 1) {
        caixas::concluir_etapa($informeid, (int) $admin->id);
    }

    $informescriados[] = $informeid;
}

cli_writeln('');
cli_writeln('Avisos de teste criados (relatorio.php?modo=publicacao):');
foreach ($avisoscriados as $avisoid) {
    $registro = $DB->get_record(
        enquetes::TABELA_ENQUETE,
        ['id' => $avisoid],
        'id, title, modalidadeid, arquivadaem',
        MUST_EXIST
    );
    $modalidade = $DB->get_field(publicacoes::TABELA_MODALIDADE, 'title', ['id' => $registro->modalidadeid]);
    cli_writeln(sprintf(
        '  #%d  %-44s  %-42s  %s',
        $registro->id,
        $registro->title,
        $modalidade,
        $registro->arquivadaem > 0 ? 'arquivado' : 'em fluxo'
    ));
}

cli_writeln('');
cli_writeln('Informes de teste criados (relatorio.php?modo=informe):');
foreach ($informescriados as $informeid) {
    $registro = $DB->get_record(
        enquetes::TABELA_ENQUETE,
        ['id' => $informeid],
        'id, title, informemodalidadetextoid, arquivadaem',
        MUST_EXIST
    );
    $modalidade = $DB->get_field(
        informes::TABELA_MODALIDADE_TEXTO,
        'title',
        ['id' => $registro->informemodalidadetextoid]
    );
    $situacao = $registro->arquivadaem > 0 ? 'arquivado'
        : (informes::analise_concluida((int) $registro->id) ? 'analisado' : 'em análise');
    cli_writeln(sprintf(
        '  #%d  %-44s  %-40s  %s',
        $registro->id,
        $registro->title,
        $modalidade,
        $situacao
    ));
}

cli_writeln('');
cli_writeln('Logins de teste: ' . GFAP_USUARIO . '1 e ' . GFAP_USUARIO . '2 (senha ' . GFAP_SENHA . ')');
cli_writeln('Fluxo: a análise e o arquivamento estão com ' . fullname($admin) . '.');
cli_writeln('Para apagar: php local/gestaoacademica/cli/fixtures_avisos_informes.php --limpar');
