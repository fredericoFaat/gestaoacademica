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
 * Fixtures isoladas do relatório de enquetes (AGENTS.md §20).
 *
 * Cria o que o Relatório de enquetes precisa para ser conferido sem dados
 * pessoais: alunos de teste (`gfixenq_`), uma subturma, uma modalidade de fluxo
 * com uma análise e o arquivamento, três modalidades de enquete (escala,
 * Likert e alternativas) e quatro enquetes, uma em cada estado:
 *
 * - **aberta com respostas parciais** — a taxa de resposta fica no meio, para
 *   o donut de respondidos × pendentes e a barra da taxa aparecerem;
 * - **anônima**, também com respostas: o relatório mostra "Respondente
 *   anônimo" na lista de respostas;
 * - **sem nenhuma resposta** — pendentes = 100% e taxa = 0;
 * - **encerrada** (janela no passado) e **aguardando** (janela no futuro).
 *
 * O fluxo é o real: `enquetes::salvar_enquete()` copia a fila do tipo para as
 * etapas e entrega nas caixas, e `caixas::responder()` grava as respostas pela
 * validação da modalidade — a fixture não escreve nas tabelas por fora (a única
 * exceção é a janela da enquete encerrada, ajustada depois das respostas
 * porque a resposta exige a enquete aberta).
 *
 * Todo registro criado fica com o prefixo `[TESTE]` (ou o username
 * `gfixenq_`). O script limpa os próprios registros antes de recriar, então
 * rodar de novo não duplica nada; `--limpar` só apaga.
 *
 * **Não usar em site com dados reais de estudantes**: o fixture grava no banco
 * do site, como o `fixtures_cognitivo.php`.
 *
 * Uso:
 *
 *     php local/gestaoacademica/cli/fixtures_enquetes.php
 *     php local/gestaoacademica/cli/fixtures_enquetes.php --alunos=12
 *     php local/gestaoacademica/cli/fixtures_enquetes.php --limpar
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
use local_gestaoacademica\local\servicos\gestor;

global $DB, $USER;

/** Prefixo de todos os títulos criados. */
const GFE_PREFIXO = '[TESTE] ';

/** Prefixo dos usernames criados. */
const GFE_USUARIO = 'gfixenq_';

/** Senha dos usuários de teste (para entrar como aluno, se precisar). */
const GFE_SENHA = 'Fixture#2026a';

/**
 * Remove tudo o que o fixture criou.
 *
 * As enquetes saem primeiro: `enquetes::excluir()` limpa etapas, caixas,
 * pareceres e respostas, e a modalidade de fluxo em uso seria recusada.
 */
function gfe_limpar(): void {
    global $DB;

    $enquetes = $DB->get_records_select(
        enquetes::TABELA_ENQUETE,
        $DB->sql_like('title', ':prefixo'),
        ['prefixo' => GFE_PREFIXO . '%'],
        '',
        'id'
    );
    foreach ($enquetes as $enquete) {
        enquetes::excluir('enquete', (int) $enquete->id);
    }

    foreach (
        $DB->get_records_select(
            'local_gestaoacademica_subturma',
            $DB->sql_like('title', ':prefixo'),
            ['prefixo' => GFE_PREFIXO . '%'],
            '',
            'id'
        ) as $subturma
    ) {
        $DB->delete_records('local_gestaoacademica_subturma', ['id' => $subturma->id]);
    }

    foreach (
        $DB->get_records_select(
            enquetes::TABELA_MODALIDADE,
            $DB->sql_like('title', ':prefixo'),
            ['prefixo' => GFE_PREFIXO . '%'],
            '',
            'id'
        ) as $modalidade
    ) {
        enquetes::excluir('modalidade', (int) $modalidade->id);
    }

    foreach (
        $DB->get_records_select(
            enquetes::TABELA_TIPO,
            $DB->sql_like('title', ':prefixo'),
            ['prefixo' => GFE_PREFIXO . '%'],
            '',
            'id'
        ) as $tipo
    ) {
        enquetes::excluir('tipo', (int) $tipo->id);
    }

    $usuarios = $DB->get_records_select(
        'user',
        $DB->sql_like('username', ':prefixo'),
        ['prefixo' => GFE_USUARIO . '%'],
        '',
        'id'
    );
    foreach ($usuarios as $usuario) {
        delete_user($DB->get_record('user', ['id' => $usuario->id], '*', MUST_EXIST));
    }
}

/**
 * Cria (ou reaproveita) um aluno de teste com nome completo.
 *
 * @param int $indice
 * @return int id do usuário
 */
function gfe_aluno(int $indice): int {
    global $DB;

    $username = GFE_USUARIO . $indice;
    $existente = $DB->get_record('user', ['username' => $username, 'deleted' => 0], 'id');
    if ($existente) {
        return (int) $existente->id;
    }

    // `create_user_record()` cria só o essencial: nome e e-mail são preenchidos
    // aqui, porque o nome completo é o rótulo que a enquete mostra.
    $usuario = create_user_record($username, GFE_SENHA, 'manual');
    $usuario->firstname = 'Aluno';
    $usuario->lastname = 'de teste ' . str_pad((string) $indice, 2, '0', STR_PAD_LEFT);
    $usuario->email = $username . '@example.test';
    user_update_user($usuario, false, false);

    return (int) $usuario->id;
}

/**
 * Respostas determinísticas para as perguntas de uma modalidade.
 *
 * O valor respeita o tipo da pergunta (a mesma validação de
 * `caixas::responder()`): alternativa existente, número, texto não vazio e
 * vazio no rótulo, que não pede resposta.
 *
 * @param array $perguntas perguntas como foram enviadas à modalidade
 * @param int $semente varia por respondente, para as respostas não serem todas iguais
 * @return array respostas na ordem das perguntas
 */
function gfe_respostas(array $perguntas, int $semente): array {
    $respostas = [];
    foreach (array_values($perguntas) as $indice => $pergunta) {
        $tipo = (string) ($pergunta['tipo'] ?? '');
        $respostas[] = match ($tipo) {
            'escala10' => (string) ((($semente + $indice) % 10) + 1),
            'likert5' => enquetes::LIKERT_5[($semente + $indice) % 5],
            'alternativas5' => (string) ($pergunta['alternativas'][($semente + $indice) % 5] ?? ''),
            'numerica' => (string) (20 + (($semente * 7 + $indice * 3) % 60)),
            'curta' => 'Comentário ' . $semente,
            'longa' => 'Resposta de teste do respondente ' . $semente . ': o atendimento foi avaliado '
                . 'de forma positiva, com sugestões de melhoria no laboratório.',
            'rotulo' => '',
            default => 'Resposta ' . $semente,
        };
    }
    return $respostas;
}

/**
 * Responde uma enquete por um aluno, sem interromper a fixture quando um dos
 * destinatários já tiver linha de caixa (não deve acontecer, é registro novo).
 *
 * @param int $enqueteid
 * @param int $userid
 * @param array $perguntas
 * @param int $semente
 */
function gfe_responder(int $enqueteid, int $userid, array $perguntas, int $semente): void {
    try {
        caixas::responder($enqueteid, $userid, gfe_respostas($perguntas, $semente));
    } catch (\Throwable $e) {
        cli_writeln('  ! resposta ignorada para o usuário ' . $userid . ': ' . $e->getMessage());
    }
}

// Opções da linha de comando.
[$opcoes, $resto] = cli_get_params(
    ['help' => false, 'limpar' => false, 'alunos' => 8],
    ['h' => 'help']
);

if ($resto) {
    cli_error('Argumentos desconhecidos: ' . implode(' ', $resto));
}

if (!empty($opcoes['help'])) {
    echo <<<TEXTO
Cria (ou recria) as enquetes de teste do Relatório.

  --alunos=N   alunos de teste a criar/reaproveitar (padrão 8)
  --limpar     só apaga os registros do fixture
  -h, --help   esta ajuda

TEXTO;
    exit(0);
}

$alunos = max(2, (int) $opcoes['alunos']);

cli_writeln('Limpando os registros anteriores do fixture...');
gfe_limpar();

if (!empty($opcoes['limpar'])) {
    cli_writeln('Registros do fixture apagados.');
    exit(0);
}

// A análise e o arquivamento ficam com o primeiro administrador do site: é a
// conta com a qual o fluxo é conferido.
$admins = array_values(get_admins());
if (!$admins) {
    cli_error('Nenhum administrador encontrado: o fluxo precisa de um responsável.');
}
$admin = $DB->get_record('user', ['id' => (int) $admins[0]->id], '*', MUST_EXIST);
$USER = $admin;

cli_writeln('Criando ' . $alunos . ' alunos de teste...');
$usuarios = [];
for ($i = 1; $i <= $alunos; $i++) {
    $usuarios[] = gfe_aluno($i);
}

cli_writeln('Criando a subturma, a modalidade de fluxo e as modalidades de enquete...');

$subturmaid = gestor::salvar('subturma', [
    'title' => GFE_PREFIXO . 'Subturma de teste',
    'description' => 'Subturma criada pela fixture do relatório de enquetes.',
    'turmaids' => [],
    'userids' => $usuarios,
], (int) $admin->id);

$tipoid = enquetes::salvar_tipo([
    'title' => GFE_PREFIXO . 'Fluxo da enquete de teste',
    'description' => 'Uma análise (administrador) e o arquivamento por último.',
    'modalidades' => ['enquete'],
    'tarefas' => [
        ['tipo' => 'analise', 'userid' => (int) $admin->id],
        ['tipo' => 'arquivamento', 'userid' => (int) $admin->id],
    ],
], (int) $admin->id);

$perguntasescala = [
    ['tipo' => 'escala10', 'enunciado' => 'Como você avalia o atendimento da coordenação?'],
    ['tipo' => 'alternativas5', 'enunciado' => 'Com que frequência você usa a biblioteca?',
        'alternativas' => ['Nunca', 'Raramente', 'Às vezes', 'Frequentemente', 'Diariamente']],
    ['tipo' => 'longa', 'enunciado' => 'Que melhorias você sugere para o campus?'],
];

$perguntaslikert = [
    ['tipo' => 'rotulo', 'enunciado' => 'Sobre a prática docente neste semestre'],
    ['tipo' => 'likert5', 'enunciado' => 'O plano de ensino foi apresentado com clareza.'],
    ['tipo' => 'likert5', 'enunciado' => 'As atividades práticas contribuíram para o aprendizado.'],
    ['tipo' => 'numerica', 'enunciado' => 'Quantas horas por semana você dedica ao estudo?'],
];

$perguntascurta = [
    ['tipo' => 'curta', 'enunciado' => 'Qual é o seu curso?'],
    ['tipo' => 'alternativas5', 'enunciado' => 'Como avalia a infraestrutura do campus?',
        'alternativas' => ['Muito ruim', 'Ruim', 'Regular', 'Boa', 'Muito boa']],
    ['tipo' => 'escala10', 'enunciado' => 'De 1 a 10, quanto recomendaria a instituição?'],
];

$modalidadeescala = enquetes::salvar_modalidade([
    'title' => GFE_PREFIXO . 'Modalidade escala e alternativas',
    'tipoid' => $tipoid,
    'perguntas' => $perguntasescala,
], (int) $admin->id);

$modalidadelikert = enquetes::salvar_modalidade([
    'title' => GFE_PREFIXO . 'Modalidade Likert',
    'tipoid' => $tipoid,
    'perguntas' => $perguntaslikert,
], (int) $admin->id);

$modalidadecurta = enquetes::salvar_modalidade([
    'title' => GFE_PREFIXO . 'Modalidade curta e alternativas',
    'tipoid' => $tipoid,
    'perguntas' => $perguntascurta,
], (int) $admin->id);

$agora = time();
$formato = static fn(int $timestamp): string => date('d/m/Y', $timestamp);

// Cria uma enquete pelo serviço real (copia o fluxo e entrega nas caixas) e
// devolve o id gravado.
$criar = static function (
    string $titulo,
    int $modalidadeid,
    int $inicio,
    int $fim,
    bool $anonima
) use (
    $subturmaid,
    $admin,
    $formato
): int {
    return enquetes::salvar_enquete([
        'title' => $titulo,
        'modalidadeid' => $modalidadeid,
        'subturmaids' => [$subturmaid],
        'datainicio' => $formato($inicio),
        'datafim' => $formato($fim),
        'anonima' => $anonima,
    ], (int) $admin->id);
};

cli_writeln('Criando as enquetes e as respostas...');

// 1. Aberta, com respostas parciais: metade dos alunos já respondeu.
$aberta = $criar(
    GFE_PREFIXO . 'Clima acadêmico 2026.2',
    $modalidadeescala,
    $agora - 5 * DAYSECS,
    $agora + 20 * DAYSECS,
    false
);
foreach (array_slice($usuarios, 0, (int) ceil($alunos / 2)) as $posicao => $userid) {
    gfe_responder($aberta, $userid, $perguntasescala, $posicao + 2);
}

// 2. Anônima: as respostas não guardam o respondente, e o relatório mostra
// "Respondente anônimo" no detalhe.
$anonima = $criar(
    GFE_PREFIXO . 'Avaliação da prática docente',
    $modalidadelikert,
    $agora - 3 * DAYSECS,
    $agora + 12 * DAYSECS,
    true
);
foreach (array_slice($usuarios, 0, 3) as $posicao => $userid) {
    gfe_responder($anonima, $userid, $perguntaslikert, $posicao + 1);
}

// 3. Sem nenhuma resposta: pendentes = 100% e taxa = 0.
$criar(
    GFE_PREFIXO . 'Infraestrutura do campus',
    $modalidadecurta,
    $agora - 1 * DAYSECS,
    $agora + 30 * DAYSECS,
    false
);

// 4. Encerrada: a janela é ajustada depois das respostas porque responder exige
// a enquete aberta. A situação e o relatório leem as datas gravadas.
$encerrada = $criar(
    GFE_PREFIXO . 'Enquete encerrada do semestre anterior',
    $modalidadeescala,
    $agora - 2 * DAYSECS,
    $agora + 2 * DAYSECS,
    false
);
foreach (array_slice($usuarios, 0, 2) as $posicao => $userid) {
    gfe_responder($encerrada, $userid, $perguntasescala, $posicao + 6);
}
$DB->set_field(enquetes::TABELA_ENQUETE, 'datainicio', $agora - 60 * DAYSECS, ['id' => $encerrada]);
$DB->set_field(enquetes::TABELA_ENQUETE, 'datafim', $agora - 30 * DAYSECS, ['id' => $encerrada]);

// 5. Aguardando: a janela começa amanhã.
$criar(
    GFE_PREFIXO . 'Pesquisa de satisfação do próximo semestre',
    $modalidadecurta,
    $agora + DAYSECS,
    $agora + 40 * DAYSECS,
    false
);

// Resumo: as quatro linhas que o Relatório de enquetes lista.
$total = $DB->get_records_select(
    enquetes::TABELA_ENQUETE,
    $DB->sql_like('title', ':prefixo'),
    ['prefixo' => GFE_PREFIXO . '%'],
    'id',
    'id, title, datainicio, datafim, anonima'
);

cli_writeln('');
cli_writeln('Enquetes de teste criadas (relatorio.php?modo=enquete):');
foreach ($total as $enquete) {
    $respostas = $DB->count_records('local_gestaoacademica_resposta', ['enqueteid' => $enquete->id]);
    $destinatarios = count(json_decode((string) $DB->get_field(
        enquetes::TABELA_ENQUETE,
        'userids',
        ['id' => $enquete->id]
    ), true) ?: []);
    cli_writeln(sprintf(
        '  #%d  %-52s  %d/%d respostas%s',
        $enquete->id,
        $enquete->title,
        $respostas,
        $destinatarios,
        $enquete->anonima ? '  (anônima)' : ''
    ));
}

cli_writeln('');
cli_writeln('Logins: ' . GFE_USUARIO . '1 ... ' . GFE_USUARIO . $alunos
    . ' (senha ' . GFE_SENHA . ')');
cli_writeln('Fluxo: a análise e o arquivamento estão com ' . fullname($admin) . '.');
cli_writeln('Para apagar: php local/gestaoacademica/cli/fixtures_enquetes.php --limpar');
