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
 * Fixtures do currículo de enfermagem (AGENTS.md §20).
 *
 * Cria quatro unidades didáticas de um curso de enfermagem, cada uma com
 * **duas ementas** e **quatro conteúdos curriculares por ementa** — 4 unidades,
 * 8 ementas e 32 conteúdos. Os títulos levam o prefixo `[FIXTURE-ENF] `, então
 * tudo o que o script cria pode ser apagado com `--limpar` sem tocar nos demais
 * registros do site.
 *
 * A gravação usa os serviços do plugin, como a tela: as validações, os códigos
 * automáticos e as cascatas são os reais. O script limpa os próprios registros
 * antes de recriar, então rodar de novo não duplica nada.
 *
 * **Não usar em site com dados reais de estudantes**: o fixture grava no banco
 * do site.
 *
 * Uso:
 *
 *     php local/gestaoacademica/cli/fixtures_enfermagem.php
 *     php local/gestaoacademica/cli/fixtures_enfermagem.php --limpar
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use local_gestaoacademica\local\servicos\unidades;

global $DB, $USER;

/** Prefixo de todos os títulos criados. */
const GFENF_PREFIXO = '[FIXTURE-ENF] ';

/** Limite da coluna `title` do cadastro (char(80)). */
const GFENF_TITULO_MAX = 80;

/**
 * Currículo de enfermagem criado pelo fixture.
 *
 * Cada unidade tem sigla (até 8 caracteres, regra do cadastro), tipo, descrição
 * e duas ementas. Cada ementa tem descrição e quatro conteúdos, com a categoria
 * (Conceitual, Procedimental ou Atitudinal) e a natureza Te/Pr.
 *
 * @return array
 */
function gfenf_plano(): array {
    return [
        [
            'unidade' => 'Fundamentos de Enfermagem',
            'sigla' => 'FUNENF',
            'tipo' => 'Disciplina',
            'descricao' => 'Bases do cuidado de enfermagem: processo, semiotécnica, '
                . 'biossegurança, ética e comunicação.',
            'ementas' => [
                [
                    'titulo' => 'Fundamentos do cuidado',
                    'descricao' => 'Bases teóricas e metodológicas do processo de enfermagem, '
                        . 'semiotécnica, biossegurança e administração de medicamentos.',
                    'conteudos' => [
                        ['titulo' => 'Processo de enfermagem e sistematização', 'tipo' => 'Conceitual',
                            'te' => true, 'pr' => false],
                        ['titulo' => 'Semiotécnica e exame físico', 'tipo' => 'Procedimental',
                            'te' => true, 'pr' => true],
                        ['titulo' => 'Biossegurança e controle de infecção', 'tipo' => 'Procedimental',
                            'te' => true, 'pr' => true],
                        ['titulo' => 'Administração de medicamentos', 'tipo' => 'Procedimental',
                            'te' => true, 'pr' => true],
                    ],
                ],
                [
                    'titulo' => 'Ética, legislação e comunicação',
                    'descricao' => 'Aspectos éticos e legais do exercício profissional, '
                        . 'comunicação terapêutica e registros de enfermagem.',
                    'conteudos' => [
                        ['titulo' => 'Código de ética da enfermagem', 'tipo' => 'Atitudinal',
                            'te' => true, 'pr' => false],
                        ['titulo' => 'Comunicação terapêutica e relação de ajuda', 'tipo' => 'Atitudinal',
                            'te' => true, 'pr' => true],
                        ['titulo' => 'Registros e documentação de enfermagem', 'tipo' => 'Procedimental',
                            'te' => false, 'pr' => true],
                        ['titulo' => 'Direitos do usuário e segurança do paciente', 'tipo' => 'Atitudinal',
                            'te' => true, 'pr' => false],
                    ],
                ],
            ],
        ],
        [
            'unidade' => 'Anatomia e Fisiologia Humana',
            'sigla' => 'ANAFIS',
            'tipo' => 'Disciplina',
            'descricao' => 'Estrutura e função dos sistemas corporais que sustentam o '
                . 'raciocínio clínico do cuidado.',
            'ementas' => [
                [
                    'titulo' => 'Sistemas corporais I',
                    'descricao' => 'Estrutura e função dos sistemas cardiovascular, '
                        . 'respiratório, digestório e urinário.',
                    'conteudos' => [
                        ['titulo' => 'Sistema cardiovascular', 'tipo' => 'Conceitual',
                            'te' => true, 'pr' => false],
                        ['titulo' => 'Sistema respiratório', 'tipo' => 'Conceitual',
                            'te' => true, 'pr' => false],
                        ['titulo' => 'Sistema digestório', 'tipo' => 'Conceitual',
                            'te' => true, 'pr' => false],
                        ['titulo' => 'Sistema urinário', 'tipo' => 'Conceitual',
                            'te' => true, 'pr' => true],
                    ],
                ],
                [
                    'titulo' => 'Sistemas corporais II',
                    'descricao' => 'Estrutura e função dos sistemas nervoso, endócrino, '
                        . 'musculoesquelético e reprodutor.',
                    'conteudos' => [
                        ['titulo' => 'Sistema nervoso', 'tipo' => 'Conceitual',
                            'te' => true, 'pr' => false],
                        ['titulo' => 'Sistema endócrino', 'tipo' => 'Conceitual',
                            'te' => true, 'pr' => false],
                        ['titulo' => 'Sistema musculoesquelético', 'tipo' => 'Conceitual',
                            'te' => true, 'pr' => true],
                        ['titulo' => 'Sistema reprodutor', 'tipo' => 'Conceitual',
                            'te' => true, 'pr' => false],
                    ],
                ],
            ],
        ],
        [
            'unidade' => 'Saúde Coletiva e Epidemiologia',
            'sigla' => 'SAUCOL',
            'tipo' => 'Disciplina',
            'descricao' => 'Sistema Único de Saúde, atenção primária, epidemiologia e '
                . 'vigilância em saúde.',
            'ementas' => [
                [
                    'titulo' => 'Políticas públicas e SUS',
                    'descricao' => 'Princípios do SUS, atenção primária, determinantes '
                        . 'sociais e vigilância em saúde.',
                    'conteudos' => [
                        ['titulo' => 'Princípios e diretrizes do SUS', 'tipo' => 'Atitudinal',
                            'te' => true, 'pr' => false],
                        ['titulo' => 'Atenção Primária à Saúde', 'tipo' => 'Conceitual',
                            'te' => true, 'pr' => false],
                        ['titulo' => 'Determinantes sociais da saúde', 'tipo' => 'Conceitual',
                            'te' => true, 'pr' => false],
                        ['titulo' => 'Vigilância em saúde', 'tipo' => 'Procedimental',
                            'te' => true, 'pr' => true],
                    ],
                ],
                [
                    'titulo' => 'Epidemiologia e indicadores',
                    'descricao' => 'Medidas de frequência e associação, desenhos de estudo, '
                        . 'indicadores de saúde e investigação de surtos.',
                    'conteudos' => [
                        ['titulo' => 'Medidas de frequência e associação', 'tipo' => 'Conceitual',
                            'te' => true, 'pr' => false],
                        ['titulo' => 'Estudos epidemiológicos', 'tipo' => 'Conceitual',
                            'te' => true, 'pr' => false],
                        ['titulo' => 'Indicadores de saúde', 'tipo' => 'Procedimental',
                            'te' => true, 'pr' => true],
                        ['titulo' => 'Investigação de surtos e epidemias', 'tipo' => 'Procedimental',
                            'te' => true, 'pr' => true],
                    ],
                ],
            ],
        ],
        [
            'unidade' => 'Enfermagem em Saúde da Mulher e da Criança',
            'sigla' => 'SAUMUC',
            'tipo' => 'Disciplina',
            'descricao' => 'Cuidado de enfermagem à mulher, à criança e ao adolescente '
                . 'na atenção primária e hospitalar.',
            'ementas' => [
                [
                    'titulo' => 'Saúde da mulher',
                    'descricao' => 'Pré-natal de risco habitual, puerpério, planejamento '
                        . 'reprodutivo e prevenção do câncer ginecológico.',
                    'conteudos' => [
                        ['titulo' => 'Pré-natal de risco habitual', 'tipo' => 'Procedimental',
                            'te' => true, 'pr' => true],
                        ['titulo' => 'Puerpério e amamentação', 'tipo' => 'Procedimental',
                            'te' => true, 'pr' => true],
                        ['titulo' => 'Planejamento reprodutivo', 'tipo' => 'Atitudinal',
                            'te' => true, 'pr' => false],
                        ['titulo' => 'Prevenção do câncer de colo e de mama', 'tipo' => 'Procedimental',
                            'te' => true, 'pr' => true],
                    ],
                ],
                [
                    'titulo' => 'Saúde da criança e do adolescente',
                    'descricao' => 'Puericultura, imunizações, alimentação infantil e '
                        . 'cuidado ao recém-nascido.',
                    'conteudos' => [
                        ['titulo' => 'Puericultura e acompanhamento do crescimento', 'tipo' => 'Procedimental',
                            'te' => true, 'pr' => true],
                        ['titulo' => 'Imunizações', 'tipo' => 'Procedimental',
                            'te' => true, 'pr' => true],
                        ['titulo' => 'Aleitamento materno e alimentação infantil', 'tipo' => 'Atitudinal',
                            'te' => true, 'pr' => true],
                        ['titulo' => 'Cuidado ao recém-nascido', 'tipo' => 'Procedimental',
                            'te' => true, 'pr' => true],
                    ],
                ],
            ],
        ],
    ];
}

/**
 * Remove tudo o que o fixture criou.
 *
 * A ordem é a inversa das dependências: primeiro os conteúdos, depois as
 * ementas e por último as unidades. A limpeza é direta nas tabelas porque todos
 * os registros do fixture saem juntos; a gravação continua sendo pelos serviços.
 */
function gfenf_limpar(): void {
    global $DB;

    $params = ['gfenfp' => GFENF_PREFIXO . '%'];
    $like = static fn(string $coluna): string => $DB->sql_like($coluna, ':gfenfp');

    $DB->delete_records_select('local_gestaoacademica_unidade_curricular_elemento', $like('title'), $params);
    $DB->delete_records_select('local_gestaoacademica_unidade_curricular_ementa', $like('title'), $params);
    $DB->delete_records_select('local_gestaoacademica_unidade_curricular', $like('title'), $params);
}

/**
 * Monta o título do registro com o prefixo do fixture.
 *
 * Valida o limite da coluna `title` (char(80)) antes de gravar: um título
 * truncado pelo banco perderia a unicidade que identifica o registro.
 *
 * @param string ...$partes
 * @return string
 */
function gfenf_titulo(string ...$partes): string {
    $titulo = GFENF_PREFIXO . implode(' ', $partes);
    if (\core_text::strlen($titulo) > GFENF_TITULO_MAX) {
        cli_error('Título acima de ' . GFENF_TITULO_MAX . ' caracteres: ' . $titulo);
    }
    return $titulo;
}

// Opções da linha de comando.
[$opcoes, $resto] = cli_get_params(['help' => false, 'limpar' => false], ['h' => 'help']);

if ($resto) {
    cli_error('Argumentos desconhecidos: ' . implode(' ', $resto));
}

if (!empty($opcoes['help'])) {
    echo <<<TEXTO
Cria (ou recria) as unidades didáticas do currículo de enfermagem.

  --limpar      só apaga os registros do fixture
  -h, --help    esta ajuda

TEXTO;
    exit(0);
}

cli_writeln('Limpando os registros anteriores do fixture...');
gfenf_limpar();

if (!empty($opcoes['limpar'])) {
    cli_writeln('Registros do fixture apagados.');
    exit(0);
}

$admins = array_values(get_admins());
if (!$admins) {
    cli_error('Nenhum administrador encontrado: os cadastros precisam de um autor.');
}
$USER = $DB->get_record('user', ['id' => (int) $admins[0]->id], '*', MUST_EXIST);
$autor = (int) $USER->id;

cli_writeln('Unidades didáticas, ementas e conteúdos curriculares de enfermagem...');
$totalunidades = 0;
$totalementas = 0;
$totalconteudos = 0;

foreach (gfenf_plano() as $plano) {
    $unidadeid = unidades::salvar_unidade([
        'title' => gfenf_titulo($plano['sigla'], '-', $plano['unidade']),
        'description' => $plano['descricao'],
        'sigla' => $plano['sigla'],
        'tiponome' => $plano['tipo'],
    ], $autor);
    $totalunidades++;

    foreach ($plano['ementas'] as $numeroementa => $ementa) {
        $ementaid = unidades::salvar_ementa([
            'title' => gfenf_titulo($plano['sigla'], 'E' . ($numeroementa + 1), '-', $ementa['titulo']),
            'description' => $ementa['descricao'],
            'unidadecurricularids' => [$unidadeid],
        ], $autor);
        $totalementas++;

        foreach ($ementa['conteudos'] as $numeroconteudo => $conteudo) {
            unidades::salvar_elemento([
                'title' => gfenf_titulo(
                    $plano['sigla'],
                    'E' . ($numeroementa + 1),
                    'C' . ($numeroconteudo + 1),
                    '-',
                    $conteudo['titulo']
                ),
                'description' => $conteudo['titulo'] . ' (' . $plano['unidade'] . ').',
                'ementaids' => [$ementaid],
                'tipoconteudonome' => $conteudo['tipo'],
                'teoria' => $conteudo['te'] ? 1 : 0,
                'pratica' => $conteudo['pr'] ? 1 : 0,
            ], $autor);
            $totalconteudos++;
        }
    }
}

cli_writeln('');
cli_writeln('Fixtures do currículo de enfermagem criadas:');
cli_writeln('  unidades didáticas: ' . $totalunidades);
cli_writeln('  ementas: ' . $totalementas . ' (2 por unidade)');
cli_writeln('  conteúdos curriculares: ' . $totalconteudos . ' (4 por ementa)');
cli_writeln('');
cli_writeln('Para apagar depois: php local/gestaoacademica/cli/fixtures_enfermagem.php --limpar');
