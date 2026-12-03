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
 * Fixtures das competências dos conteúdos curriculares de enfermagem (AGENTS.md §20).
 *
 * Relaciona **cada** conteúdo curricular das quatro unidades de enfermagem a
 * pelo menos uma competência. As competências assistenciais que ainda não
 * existem são criadas com o Título próprio, sem prefixo de código
 * ("Raciocínio clínico", "Segurança do paciente"...), e as competências já
 * cadastradas que servem ao cuidado ("Ética profissional", "Empatia e escuta
 * ativa", "Tomada de decisão", "Gestão de riscos") são reaproveitadas.
 *
 * A gravação passa por `unidades::salvar_elemento()`: o conteúdo é atualizado
 * com os ids das competências e mantém ementa, Te/Pr e tipo de conteúdo. Rodar
 * de novo não duplica competência nem conteúdo.
 *
 * **Não usar em site com dados reais de estudantes**: o fixture grava no banco
 * do site.
 *
 * Uso (a partir da raiz do Moodle):
 *
 *     php local/gestaoacademica/cli/fixtures_enfermagem_competencias.php
 *     php local/gestaoacademica/cli/fixtures_enfermagem_competencias.php --limpar
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

global $DB, $USER;

use local_gestaoacademica\local\servicos\competencias;
use local_gestaoacademica\local\servicos\unidades;

// Versão 2026111861: o conteúdo curricular deixou de se relacionar com competências
// (agora relaciona contextos ocupacionais, que trazem as competências). Este fixture
// só gravava essa relação e ficou sem efeito.
cli_writeln('Fixture obsoleto: o conteúdo curricular relaciona contextos ocupacionais, '
    . 'não competências (versão 2026111861). Relacione os contextos pelo cadastro ou pelo CSV.');
exit(0);

/** Siglas das unidades didáticas de enfermagem. */
const GFECOM_SIGLAS = ['FUNENF', 'ANAFIS', 'SAUCOL', 'SAUMUC'];

/**
 * Competências assistenciais criadas pelo fixture, com o Título limpo.
 *
 * @return array<string, string> título => descrição curta
 */
function gfecom_competencias(): array {
    return [
        'Raciocínio clínico' => 'Interpretar dados clínicos e sustentar decisões de cuidado.',
        'Segurança do paciente' => 'Prevenir eventos adversos e organizar o cuidado com risco controlado.',
        'Comunicação terapêutica' => 'Estabelecer vínculo e trocar informações de forma clara e acolhedora.',
        'Documentação do cuidado' => 'Registrar o cuidado de enfermagem de forma completa e cronológica.',
        'Educação em saúde' => 'Orientar pessoas e famílias para o autocuidado e a promoção da saúde.',
        'Vigilância em saúde' => 'Ler dados epidemiológicos e desencadear ações de proteção coletiva.',
        'Políticas públicas de saúde' => 'Compreender o SUS e organizar o cuidado conforme suas diretrizes.',
        'Cuidado integral à mulher' => 'Assistir a mulher no ciclo gravídico-puerperal e na prevenção de agravos.',
        'Cuidado à criança e ao adolescente' => 'Acompanhar crescimento, desenvolvimento e agravos da infância.',
        'Anatomia e fisiologia aplicadas ao cuidado' => 'Relacionar estrutura e função dos sistemas ao cuidado de enfermagem.',
    ];
}

/**
 * Conteúdo curricular de enfermagem => competências (por Título).
 *
 * Cobre os 32 conteúdos das quatro unidades; cada um recebe ao menos uma
 * competência.
 *
 * @return array<string, string[]>
 */
function gfecom_relacoes(): array {
    $fisiologia = ['Anatomia e fisiologia aplicadas ao cuidado'];
    return [
        'Processo de enfermagem e sistematização' => ['Raciocínio clínico'],
        'Semiotécnica e exame físico' => ['Raciocínio clínico'],
        'Biossegurança e controle de infecção' => ['Segurança do paciente', 'Gestão de riscos'],
        'Administração de medicamentos' => ['Segurança do paciente', 'Raciocínio clínico'],
        'Código de ética da enfermagem' => ['Ética profissional'],
        'Comunicação terapêutica e relação de ajuda' => ['Comunicação terapêutica', 'Empatia e escuta ativa'],
        'Registros e documentação de enfermagem' => ['Documentação do cuidado', 'Ética profissional'],
        'Direitos do usuário e segurança do paciente' => ['Segurança do paciente', 'Ética profissional'],
        'Sistema cardiovascular' => $fisiologia,
        'Sistema respiratório' => $fisiologia,
        'Sistema digestório' => $fisiologia,
        'Sistema urinário' => $fisiologia,
        'Sistema nervoso' => $fisiologia,
        'Sistema endócrino' => $fisiologia,
        'Sistema musculoesquelético' => $fisiologia,
        'Sistema reprodutor' => $fisiologia,
        'Princípios e diretrizes do SUS' => ['Políticas públicas de saúde'],
        'Atenção Primária à Saúde' => ['Políticas públicas de saúde', 'Educação em saúde'],
        'Determinantes sociais da saúde' => ['Políticas públicas de saúde', 'Educação em saúde'],
        'Vigilância em saúde' => ['Vigilância em saúde'],
        'Medidas de frequência e associação' => ['Vigilância em saúde'],
        'Estudos epidemiológicos' => ['Vigilância em saúde'],
        'Indicadores de saúde' => ['Vigilância em saúde'],
        'Investigação de surtos e epidemias' => ['Vigilância em saúde', 'Tomada de decisão'],
        'Pré-natal de risco habitual' => ['Cuidado integral à mulher', 'Educação em saúde'],
        'Puerpério e amamentação' => ['Cuidado integral à mulher', 'Cuidado à criança e ao adolescente'],
        'Planejamento reprodutivo' => ['Cuidado integral à mulher', 'Educação em saúde'],
        'Prevenção do câncer de colo e de mama' => ['Cuidado integral à mulher', 'Educação em saúde'],
        'Puericultura e acompanhamento do crescimento' => ['Cuidado à criança e ao adolescente', 'Educação em saúde'],
        'Imunizações' => ['Cuidado à criança e ao adolescente', 'Vigilância em saúde'],
        'Aleitamento materno e alimentação infantil' => ['Cuidado à criança e ao adolescente', 'Educação em saúde'],
        'Cuidado ao recém-nascido' => ['Cuidado à criança e ao adolescente', 'Segurança do paciente'],
    ];
}

/**
 * Ids das ementas das unidades didáticas de enfermagem.
 *
 * @return int[]
 */
function gfecom_ementas(): array {
    global $DB;

    $unidadesids = [];
    foreach (GFECOM_SIGLAS as $sigla) {
        $unidade = $DB->get_record(unidades::TABELA_UNIDADE, ['sigla' => $sigla], 'id', IGNORE_MISSING);
        if ($unidade) {
            $unidadesids[] = (int) $unidade->id;
        }
    }
    if (!$unidadesids) {
        cli_error('Nenhuma unidade de enfermagem encontrada: rode antes o fixture das unidades.');
    }

    $ementaids = [];
    foreach ($DB->get_records(unidades::TABELA_EMENTA, null, 'id ASC', 'id, unidadecurricularids') as $ementa) {
        $ids = array_map('intval', json_decode((string) $ementa->unidadecurricularids, true) ?: []);
        if (array_intersect($ids, $unidadesids)) {
            $ementaids[] = (int) $ementa->id;
        }
    }
    return $ementaids;
}

/**
 * Conteúdos curriculares das ementas de enfermagem, pelo Título.
 *
 * @param int[] $ementaids
 * @return array<string, stdClass>
 */
function gfecom_conteudos(array $ementaids): array {
    global $DB;

    $saida = [];
    foreach ($DB->get_records(unidades::TABELA_ELEMENTO, null, 'id ASC') as $conteudo) {
        $ids = array_map('intval', json_decode((string) $conteudo->ementaids, true) ?: []);
        if (array_intersect($ids, $ementaids)) {
            $saida[(string) $conteudo->title] = $conteudo;
        }
    }
    return $saida;
}

/**
 * Competência pelo Título (sem prefixo) ou criação com esse Título.
 *
 * @param string $titulo
 * @param string $descricao
 * @param int $userid
 * @return array{0: int, 1: bool} id e se foi criada
 */
function gfecom_competencia(string $titulo, string $descricao, int $userid): array {
    global $DB;

    $existente = $DB->get_record_select(
        competencias::TABELA_COMPETENCIA,
        'LOWER(title) = :titulo',
        ['titulo' => \core_text::strtolower($titulo)],
        'id',
        IGNORE_MULTIPLE
    );
    if ($existente) {
        return [(int) $existente->id, false];
    }
    $id = competencias::salvar_competencia([
        'title' => $titulo,
        'description' => $descricao,
    ], $userid);
    return [$id, true];
}

/**
 * Uma competência ainda é citada por algum cadastro?
 *
 * @param int $competenciaid
 * @return bool
 */
function gfecom_em_uso(int $competenciaid): bool {
    global $DB;

    foreach (
        ['local_gestaoacademica_unidade_curricular_elemento' => 'competenciaids',
            'local_gestaoacademica_perfil' => 'competenciaids',
            'local_gestaoacademica_contexto_emprego' => 'competenciaids'] as $tabela => $campo
    ) {
        foreach ($DB->get_records($tabela, null, 'id ASC', "id, {$campo}") as $registro) {
            $ids = array_map('intval', json_decode((string) $registro->{$campo}, true) ?: []);
            if (in_array($competenciaid, $ids, true)) {
                return true;
            }
        }
    }
    return false;
}

/**
 * Atualiza o conteúdo mantendo ementa, tipo e Te/Pr, trocando as competências.
 *
 * @param stdClass $conteudo
 * @param int[] $competenciaids
 * @param int $userid
 */
function gfecom_relacionar(stdClass $conteudo, array $competenciaids, int $userid): void {
    unidades::salvar_elemento([
        'id' => (int) $conteudo->id,
        'title' => (string) $conteudo->title,
        'ementaids' => array_map('intval', json_decode((string) $conteudo->ementaids, true) ?: []),
        'competenciaids' => $competenciaids,
        'tipoconteudoids' => array_map('intval', json_decode((string) $conteudo->tipoconteudoids, true) ?: []),
        'teoria' => (int) $conteudo->teoria,
        'pratica' => (int) $conteudo->pratica,
    ], $userid);
}

// Opções da linha de comando.
[$opcoes, $resto] = cli_get_params(['help' => false, 'limpar' => false], ['h' => 'help']);

if ($resto) {
    cli_error('Argumentos desconhecidos: ' . implode(' ', $resto));
}

if (!empty($opcoes['help'])) {
    echo <<<TEXTO
Relaciona os conteúdos curriculares de enfermagem a pelo menos uma competência.

  --limpar      remove as relações e as competências criadas pelo fixture
  -h, --help    esta ajuda

TEXTO;
    exit(0);
}

$admins = array_values(get_admins());
if (!$admins) {
    cli_error('Nenhum administrador encontrado: o fixture precisa de um autor.');
}
$USER = $DB->get_record('user', ['id' => (int) $admins[0]->id], '*', MUST_EXIST);

$ementaids = gfecom_ementas();
$conteudos = gfecom_conteudos($ementaids);
$relacoes = gfecom_relacoes();

$faltando = array_diff(array_keys($relacoes), array_keys($conteudos));
if ($faltando) {
    cli_error('Conteúdo de enfermagem não encontrado: ' . implode('; ', $faltando));
}

if (!empty($opcoes['limpar'])) {
    foreach ($relacoes as $titulo => $ignorado) {
        gfecom_relacionar($conteudos[$titulo], [], (int) $USER->id);
    }
    $removidas = 0;
    foreach (array_keys(gfecom_competencias()) as $titulo) {
        $competencia = $DB->get_record_select(
            competencias::TABELA_COMPETENCIA,
            'LOWER(title) = :titulo',
            ['titulo' => \core_text::strtolower($titulo)],
            'id',
            IGNORE_MULTIPLE
        );
        if (!$competencia) {
            continue;
        }
        if (!gfecom_em_uso((int) $competencia->id)) {
            competencias::excluir(competencias::COMPETENCIA, (int) $competencia->id, (int) $USER->id);
            $removidas++;
        }
    }
    cli_writeln('Conteúdos desvinculados: ' . count($relacoes) . '; competências removidas: ' . $removidas);
    exit(0);
}

// Competências primeiro: os ids resolvidos alimentam os conteúdos.
$ids = [];
$criadas = 0;
$titulos = gfecom_competencias();
foreach ($relacoes as $competenciasdoconteudo) {
    foreach ($competenciasdoconteudo as $titulo) {
        if (isset($ids[$titulo])) {
            continue;
        }
        // As competências já cadastradas que servem ao cuidado (Ética profissional,
        // Empatia e escuta ativa...) são reaproveitadas pelo Título, sem entrar na
        // lista criada aqui: a descrição só vale para as novas.
        [$id, $criada] = gfecom_competencia($titulo, $titulos[$titulo] ?? '', (int) $USER->id);
        $ids[$titulo] = $id;
        if ($criada) {
            $criadas++;
        }
    }
}

$total = 0;
foreach ($relacoes as $titulo => $competenciasdoconteudo) {
    $idsconteudo = array_map(static fn(string $nome): int => $ids[$nome], $competenciasdoconteudo);
    gfecom_relacionar($conteudos[$titulo], $idsconteudo, (int) $USER->id);
    $total++;
}

cli_writeln('Competências criadas: ' . $criadas . '; reaproveitadas: ' . (count($ids) - $criadas));
cli_writeln('Conteúdos relacionados: ' . $total);
foreach ($relacoes as $titulo => $competenciasdoconteudo) {
    cli_writeln('  ' . $titulo . ' -> ' . implode('; ', $competenciasdoconteudo));
}

// Conferência: todo conteúdo de enfermagem precisa de ao menos uma competência.
$semcompetencia = 0;
foreach (gfecom_conteudos($ementaids) as $conteudo) {
    if (!array_filter(array_map('intval', json_decode((string) $conteudo->competenciaids, true) ?: []))) {
        $semcompetencia++;
        cli_writeln('  SEM competência: ' . $conteudo->title);
    }
}
cli_writeln('');
cli_writeln('Conferência: conteúdos de enfermagem sem competência: ' . $semcompetencia);
if ($semcompetencia) {
    cli_error('A conferência falhou: algum conteúdo de enfermagem ficou sem competência.');
}

cli_writeln('Onde ver: Gestão → Curricular → Conteúdo curricular (coluna Competências) e o Design de currículo.');
cli_writeln('Para apagar depois: php local/gestaoacademica/cli/fixtures_enfermagem_competencias.php --limpar');
