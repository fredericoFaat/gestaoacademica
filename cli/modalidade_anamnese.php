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
 * Cria a modalidade de formulário "Anamnese psicopedagógica" (AGENTS.md §11).
 *
 * A modalidade é do tipo **Enquete** — é ela que aceita páginas e perguntas — com
 * seis perguntas de anamnese: quatro abertas (linha e texto longo) e duas de
 * escolha, uma de alternativas e uma de concordância (Likert de 5 pontos). A
 * gravação passa por `informes::salvar_modalidade_texto()`, a mesma porta da tela
 * e do CSV, então as validações de perguntas e de modalidade de fluxo valem aqui.
 *
 * A **modalidade de fluxo** é obrigatória no cadastro. O script reaproveita a
 * primeira modalidade de fluxo que atende formulários e não é "Fora do fluxo";
 * com `--tipoid=N` usa a escolhida. Sem nenhuma, cria uma com uma análise e o
 * arquivamento, ambas do administrador.
 *
 * Rodar de novo não duplica: com a modalidade já existente o script só informa o
 * id (use `--recriar` para regravá-la). `--limpar` apaga a modalidade criada.
 *
 * **Não usar em site com dados reais de estudantes** quando a modalidade for
 * criada para testes: o script grava no banco do site.
 *
 * Uso:
 *
 *     php local/gestaoacademica/cli/modalidade_anamnese.php
 *     php local/gestaoacademica/cli/modalidade_anamnese.php --tipoid=209
 *     php local/gestaoacademica/cli/modalidade_anamnese.php --recriar
 *     php local/gestaoacademica/cli/modalidade_anamnese.php --limpar
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use local_gestaoacademica\local\servicos\enquetes;
use local_gestaoacademica\local\servicos\informes;

/** Título da modalidade, que é também o rótulo do cadastro (§6). */
const GAMAP_TITULO = 'Anamnese psicopedagógica';

/** As seis perguntas da anamnese, na ordem da tela. */
const GAMAP_PERGUNTAS = [
    [
        'tipo' => 'longa',
        'enunciado' => 'Qual é o motivo do encaminhamento para a anamnese psicopedagógica?',
    ],
    [
        'tipo' => 'longa',
        'enunciado' => 'Como foi o desenvolvimento na primeira infância (gestação, parto, amamentação, '
            . 'fala, marcha e saúde)?',
    ],
    [
        'tipo' => 'alternativas5',
        'enunciado' => 'Há histórico familiar de dificuldades de aprendizagem, transtornos do '
            . 'neurodesenvolvimento ou acompanhamento psiquiátrico?',
        'alternativas' => [
            'Não há histórico familiar',
            'Há suspeita, sem diagnóstico',
            'Há diagnóstico em familiar de primeiro grau',
            'Há diagnóstico e uso de medicação',
            'Não sei informar',
        ],
    ],
    [
        'tipo' => 'alternativas5',
        'enunciado' => 'Como o estudante se relaciona com colegas e professores na escola?',
        'alternativas' => [
            'Relaciona-se bem com colegas e professores',
            'Boa relação com os professores e dificuldade com os colegas',
            'Dificuldade com os professores',
            'Isola-se e evita interações',
            'Apresenta conflitos frequentes',
        ],
    ],
    [
        'tipo' => 'likert5',
        'enunciado' => 'O estudante mantém a atenção nas atividades propostas durante o tempo esperado.',
    ],
    [
        'tipo' => 'longa',
        'enunciado' => 'Quais estratégias pedagógicas já foram adotadas e quais resultados foram observados?',
    ],
];

/**
 * Modalidade de fluxo usada pela modalidade de formulário.
 *
 * Reaproveita a primeira que atende formulários e não é "Fora do fluxo" (é a
 * modalidade de fluxo com a fila normal de análise e arquivamento). Sem nenhuma,
 * cria uma com uma análise e o arquivamento do administrador.
 *
 * @param int $tipoid escolha feita na linha de comando (0 = automática)
 * @param int $adminid
 * @return int
 */
function gamap_tipoid(int $tipoid, int $adminid): int {
    global $DB;

    if ($tipoid > 0) {
        if (!enquetes::tipo_atende($tipoid, informes::MODALIDADE)) {
            cli_error('A modalidade de fluxo ' . $tipoid . ' não atende a modalidade formulário.');
        }
        return $tipoid;
    }

    $tipos = $DB->get_records('local_gestaoacademica_fluxo_tipo', null, 'id ASC');
    foreach ($tipos as $tipo) {
        if ((int) ($tipo->forafluxo ?? 0) === 1) {
            continue;
        }
        if (enquetes::tipo_atende((int) $tipo->id, informes::MODALIDADE)) {
            return (int) $tipo->id;
        }
    }

    cli_writeln('Nenhuma modalidade de fluxo de formulário encontrada; criando uma.');
    return informes::salvar_tipo([
        'title' => 'Modalidade_de_fluxo_Anamnese',
        'modalidades' => [informes::MODALIDADE],
        'tarefas' => [
            ['tipo' => 'analise', 'userid' => $adminid],
            ['tipo' => 'arquivamento', 'userid' => $adminid],
        ],
    ], $adminid);
}

/**
 * A modalidade de anamnese já gravada, se houver.
 *
 * @return \stdClass|null
 */
function gamap_existente(): ?\stdClass {
    global $DB;
    $registros = $DB->get_records(
        informes::TABELA_MODALIDADE_TEXTO,
        ['title' => GAMAP_TITULO],
        'id DESC',
        '*',
        0,
        1
    );
    return $registros ? reset($registros) : null;
}

[$opcoes, $resto] = cli_get_params(
    [
        'limpar' => false,
        'recriar' => false,
        'tipoid' => 0,
        'ajuda' => false,
    ],
    ['h' => 'ajuda']
);

if ($opcoes['ajuda']) {
    cli_writeln('Cria a modalidade de formulário "Anamnese psicopedagógica" com seis perguntas.');
    cli_writeln('');
    cli_writeln('  --tipoid=N   modalidade de fluxo a usar (padrão: a primeira de formulário)');
    cli_writeln('  --recriar    regrava a modalidade se ela já existir');
    cli_writeln('  --limpar     apaga a modalidade criada');
    exit(0);
}

if ($resto) {
    cli_error('Argumentos não reconhecidos: ' . implode(' ', $resto));
}

$admin = get_admin();
if (!$admin) {
    cli_error('Administrador do site não encontrado.');
}

$existente = gamap_existente();

if ($opcoes['limpar']) {
    if (!$existente) {
        cli_writeln('Nenhuma modalidade "' . GAMAP_TITULO . '" encontrada.');
        exit(0);
    }
    informes::excluir_modalidade_texto((int) $existente->id);
    cli_writeln('Modalidade removida (id ' . $existente->id . ').');
    exit(0);
}

if ($existente && empty($opcoes['recriar'])) {
    cli_writeln('A modalidade "' . GAMAP_TITULO . '" já existe (id ' . $existente->id . ').');
    cli_writeln('Use --recriar para regravá-la ou --limpar para removê-la.');
    exit(0);
}

if ($existente) {
    // Regravar recria o cadastro: a exclusão recusa a modalidade já usada por um
    // formulário, e nesse caso a edição é a da tela, não a do script.
    informes::excluir_modalidade_texto((int) $existente->id);
    cli_writeln('Modalidade anterior removida (id ' . $existente->id . ').');
}

$tipoid = gamap_tipoid((int) $opcoes['tipoid'], (int) $admin->id);

$id = informes::salvar_modalidade_texto([
    // Ao menos um perfil é obrigatório na modalidade (§11): todos, como antes.
    'perfis' => ['docente', 'tecnico', 'pedagogo', 'psicopedagogo', 'gestor_academico', 'discente'],
    'title' => GAMAP_TITULO,
    'tipoid' => $tipoid,
    'natureza' => 'enquete',
    'perguntas' => GAMAP_PERGUNTAS,
], (int) $admin->id);

cli_writeln('Modalidade "' . GAMAP_TITULO . '" criada (id ' . $id . ', fluxo ' . $tipoid . ').');
cli_writeln(count(GAMAP_PERGUNTAS) . ' perguntas gravadas.');
