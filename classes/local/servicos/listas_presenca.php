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

namespace local_gestaoacademica\local\servicos;

defined('MOODLE_INTERNAL') || die();

/**
 * Listas de presença (AGENTS.md §16).
 *
 * O fluxo tem a configuração da etapa Motivo de ausência (legendas marcadas e
 * tempo limite) e a lista (LTPR). O motivo de cada ausente é a legenda escolhida,
 * não um cadastro de motivo. A lista reusa as tabelas de
 * enquete, etapas, caixas e pareceres com `modalidade = lista_presenca`, como
 * informes e publicações: o fluxo não é duplicado.
 *
 * Os eventos vêm da programação; a lista só aceita eventos de unidades em que
 * o usuário tem publicação docente em vigor (publicações com slot de unidades
 * e data de término). As presenças são gravadas no ato do cadastro e o primeiro
 * responsável, um estudante escolhido na lista, registra o motivo dos ausentes.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class listas_presenca {
    /** Modalidade gravada em `_fluxo_tipo` e `_enquete`. */
    public const MODALIDADE = 'lista_presenca';

    /** Prefixos dos códigos automáticos. */
    public const PREFIXO_TIPO = 'TLPR';
    public const PREFIXO_LISTA = 'LTPR';
    public const PREFIXO_TITULO = 'Lista_de_presença_';

    /**
     * Etapas do fluxo. A etapa Motivo de ausência não tem cadastro próprio: ela
     * mostra as legendas marcadas e o tempo limite (linha de `_lista_presenca_tipo`).
     */
    public const TIPO = 'tipo';
    public const MOTIVO = 'motivo';
    public const LISTA = 'lista';

    /** Tabelas próprias. */
    public const TABELA_TIPO = 'local_gestaoacademica_lista_presenca_tipo';
    public const TABELA_LISTA = 'local_gestaoacademica_lista_presenca';
    public const TABELA_EVENTO = 'local_gestaoacademica_lista_presenca_evento';
    public const TABELA_ALUNO = 'local_gestaoacademica_lista_presenca_aluno';

    /** Presença. */
    public const PRESENTE = 'P';
    public const AUSENTE = 'A';

    /** Limite de minutos aceito no tipo. */
    private const TEMPO_MAXIMO = 1440;

    /**
     * Próximo título da lista: Lista_de_presença_ + 4 números crescentes.
     *
     * O Título é o rótulo do registro, editável na tela. A lista importada por
     * CSV (o arquivo não tem coluna de título) recebe o próximo número.
     *
     * @return string
     */
    public static function proximo_titulo(): string {
        global $DB;
        $prefixo = self::PREFIXO_TITULO;
        $nomes = $DB->get_fieldset_select(enquetes::TABELA_ENQUETE, 'name',
            $DB->sql_like('name', ':p'), ['p' => $prefixo . '%']);
        $maior = 0;
        foreach ($nomes as $nome) {
            $sufixo = (string) substr((string) $nome, strlen($prefixo));
            if ($sufixo !== '' && ctype_digit($sufixo)) {
                $maior = max($maior, (int) $sufixo);
            }
        }
        return $prefixo . str_pad((string) ($maior + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Próximo código da lista (LTPR).
     *
     * A lista de presença não tem tipo próprio — o tipo é uma modalidade de fluxo —
     * e a etapa Motivo de ausência não gera código: os motivos são as legendas.
     *
     * @return string
     */
    public static function proximo_codigo(): string {
        return comum::proximo_codigo(enquetes::TABELA_ENQUETE, self::PREFIXO_LISTA);
    }

    /**
     * Lista tudo o que as telas de gestão precisam.
     *
     * `tipos` são as **modalidades de fluxo** que a etapa Lista oferece no dropdown,
     * junto do tempo limite configurado na etapa Motivo.
     *
     * @return array
     */
    public static function listar(): array {
        return [
            'tipos' => enquetes::listar_tipos(self::MODALIDADE),
            'legendas' => self::legendas_motivo(),
            'listas' => self::listar_listas(),
            'tempolimite' => self::tempo_limite(),
        ];
    }

    /**
     * Modalidade de fluxo de uma lista (nome e código), para as telas de leitura.
     *
     * @param int $id
     * @return array
     */
    public static function detalhar_fluxo(int $id): array {
        global $DB;
        $registro = $DB->get_record(enquetes::TABELA_TIPO, ['id' => $id], 'id, name, code', MUST_EXIST);
        return ['id' => (int) $registro->id, 'name' => (string) $registro->name, 'code' => (string) $registro->code];
    }

    /**
     * Tempo limite (minutos) para escolher os eventos de uma lista.
     *
     * O tempo limite era do tipo de lista de presença. Com a etapa Tipo fora do
     * fluxo, ele passou para a etapa **Motivo de ausência** e fica numa linha
     * única da tabela satélite (`tipoid = 0`), que antes guardava o tempo por
     * tipo. A lista copia o valor como snapshot na gravação.
     *
     * @return int minutos; 0 quando ainda não configurado
     */
    public static function tempo_limite(): int {
        global $DB;
        return (int) $DB->get_field(self::TABELA_TIPO, 'tempolimite', ['tipoid' => 0]);
    }

    /**
     * Grava o tempo limite da lista de presença (etapa Motivo de ausência).
     *
     * @param int $minutos
     * @param int $userid
     */
    public static function salvar_tempo_limite(int $minutos, int $userid): void {
        global $DB;
        if ($minutos <= 0 || $minutos > self::TEMPO_MAXIMO) {
            throw new \moodle_exception('erro_lista_presenca_tempo', 'local_gestaoacademica');
        }
        $agora = time();
        $atual = $DB->get_record(self::TABELA_TIPO, ['tipoid' => 0]);
        $registro = (object) [
            'tipoid' => 0,
            'tempolimite' => $minutos,
            'timemodified' => $agora,
            'usermodified' => $userid,
        ];
        if ($atual) {
            $registro->id = (int) $atual->id;
            $DB->update_record(self::TABELA_TIPO, $registro);
            return;
        }
        $registro->timecreated = $agora;
        $DB->insert_record(self::TABELA_TIPO, $registro);
    }

    /**
     * Legendas cadastradas como **motivo de ausência**.
     *
     * São elas que a etapa Motivo de ausência mostra e que o responsável pela
     * primeira tarefa escolhe para cada ausente: a lista usa a legenda direto,
     * sem copiar nome, sigla e código para um cadastro de motivo.
     *
     * @return array
     */
    public static function legendas_motivo(): array {
        return legendas::listar(legendas::USO_MOTIVO);
    }
    /**
     * Listas já encaminhadas.
     *
     * @return array
     */
    public static function listar_listas(): array {
        global $DB;
        $registros = $DB->get_records(enquetes::TABELA_ENQUETE, ['modalidade' => self::MODALIDADE],
            'timecreated DESC, id DESC');
        if (!$registros) {
            return [];
        }
        $ids = array_map(static fn($registro): int => (int) $registro->id, $registros);
        $listas = [];
        foreach ($DB->get_records_list(self::TABELA_LISTA, 'enqueteid', $ids, '', '*') as $lista) {
            // O diário de instrução usa a mesma tabela, mas é listado no atalho dele.
            if (!empty($lista->diario)) {
                continue;
            }
            $listas[(int) $lista->enqueteid] = $lista;
        }
        $projetos = $DB->get_records_menu('local_gestaoacademica_projeto_pedagogico', null, '', 'id, name');
        $cursos = $DB->get_records_menu('course', null, '', 'id, fullname');
        $tipos = $DB->get_records_menu(enquetes::TABELA_TIPO, null, '', 'id, name');
        $contagens = [];
        foreach ($DB->get_records_list(self::TABELA_ALUNO, 'listaid', array_keys($listas), '', 'id, listaid') as $aluno) {
            $contagens[(int) $aluno->listaid] = ($contagens[(int) $aluno->listaid] ?? 0) + 1;
        }
        $fluxos = tarefas::fluxo_por_enquetes($ids);
        $saida = [];
        foreach ($registros as $registro) {
            $id = (int) $registro->id;
            if (!isset($listas[$id])) {
                continue;
            }
            $lista = $listas[$id];
            $saida[] = [
                'id' => $id,
                'enqueteid' => $id,
                'entidade' => self::LISTA,
                'name' => (string) $registro->name,
                'code' => (string) $registro->code,
                'description' => (string) ($registro->description ?? ''),
                'tipoid' => (int) $registro->tipoid,
                'tiponome' => (string) ($tipos[(int) $registro->tipoid] ?? ''),
                'projetoid' => (int) ($lista->projetoid ?? 0),
                'projetonome' => (string) ($projetos[(int) ($lista->projetoid ?? 0)] ?? ''),
                'cursoid' => (int) ($lista->cursoid ?? 0),
                'cursonome' => (string) ($cursos[(int) ($lista->cursoid ?? 0)] ?? ''),
                'estudantes' => (int) ($contagens[(int) ($lista->id ?? 0)] ?? 0),
                'observacoes' => (string) ($lista->observacoes ?? ''),
                'arquivado' => (int) $registro->arquivadaem > 0,
                'timecreated' => (int) $registro->timecreated,
                'etapaatual' => $fluxos[$id]['atual'] ?? null,
            ];
        }
        return $saida;
    }

    /**
     * Lista completa para as telas de consulta e de caixa.
     *
     * @param int $enqueteid
     * @return array
     */
    public static function detalhar_lista(int $enqueteid): array {
        global $DB;
        $enquete = $DB->get_record(enquetes::TABELA_ENQUETE,
            ['id' => $enqueteid, 'modalidade' => self::MODALIDADE], '*', MUST_EXIST);
        $lista = $DB->get_record(self::TABELA_LISTA, ['enqueteid' => $enqueteid]);
        if (!$lista) {
            throw new \moodle_exception('erro_lista_presenca_invalida', 'local_gestaoacademica');
        }
        $projeto = $DB->get_record('local_gestaoacademica_projeto_pedagogico',
            ['id' => (int) $lista->projetoid], 'id, name, code');
        $curso = $DB->get_record('course', ['id' => (int) $lista->cursoid], 'id, fullname, shortname');
        $tipo = self::detalhar_fluxo((int) $lista->tipoid);
        $legendas = self::mapa_legendas();
        // O diário usa a mesma linha de lista (`diario = 1`): o detalhe precisa
        // dos fatos observados e da observação de cada estudante, senão a Análise,
        // o Arquivo e o Relatório mostrariam um diário como lista sem conteúdo.
        $diario = (int) $lista->diario === 1;
        $fatos = $diario ? self::fatos_do_diario((int) $lista->id) : [];
        $fatosporlegenda = [];
        foreach ($fatos as $fato) {
            $fatosporlegenda[(int) $fato['legendaid']] = $fato;
        }
        $alunos = [];
        foreach ($DB->get_records(self::TABELA_ALUNO, ['listaid' => (int) $lista->id], 'id ASC') as $aluno) {
            $usuario = $DB->get_record('user', ['id' => (int) $aluno->userid],
                'id, firstname, lastname, email, username');
            $fatolegendaids = $diario ? comum::ids_array($aluno->fatolegendaids ?? '[]') : [];
            $alunos[] = [
                'id' => (int) $aluno->id,
                'userid' => (int) $aluno->userid,
                // Mesmo marcador dos demais serviços (não é texto fixo em pt).
                'nome' => $usuario ? fullname($usuario) : get_string('usuario_removido', 'local_gestaoacademica'),
                'email' => $usuario ? (string) $usuario->email : '',
                'presenca' => (string) $aluno->presenca,
                // Motivo da ausência: a legenda marcada como motivo de ausência.
                'motivolegendaid' => (int) ($aluno->motivolegendaid ?? 0),
                'motivo' => (string) ($legendas[(int) ($aluno->motivolegendaid ?? 0)]['nome'] ?? ''),
                'motivosigla' => (string) ($legendas[(int) ($aluno->motivolegendaid ?? 0)]['sigla'] ?? ''),
                'observacao' => $diario ? (string) ($aluno->observacao ?? '') : '',
                'fatolegendaids' => $fatolegendaids,
                'fatos' => array_values(array_filter(array_map(
                    static fn(int $legendaid): string => (string) ($fatosporlegenda[$legendaid]['name'] ?? ''),
                    $fatolegendaids
                ), 'strlen')),
            ];
        }
        return [
            'id' => (int) $lista->id,
            'enqueteid' => (int) $enquete->id,
            'entidade' => self::LISTA,
            'name' => (string) $enquete->name,
            'code' => (string) $enquete->code,
            'description' => (string) ($enquete->description ?? ''),
            'arquivado' => (int) $enquete->arquivadaem > 0,
            'arquivadaem' => (int) $enquete->arquivadaem,
            'tipoid' => (int) $lista->tipoid,
            'tiponome' => $tipo['name'],
            'tempolimite' => (int) $lista->tempolimite,
            'projetoid' => (int) $lista->projetoid,
            'projetonome' => $projeto ? $projeto->name : '',
            'projetocode' => $projeto ? $projeto->code : '',
            'cursoid' => (int) $lista->cursoid,
            'cursonome' => $curso ? $curso->fullname : '',
            'observacoes' => (string) ($lista->observacoes ?? ''),
            // Diário de instrução: a tela troca as presenças pelos fatos e pela
            // observação de cada estudante.
            'diario' => $diario,
            'fatos' => $fatos,
            'timecreated' => (int) $enquete->timecreated,
            'eventos' => self::eventos_da_lista((int) $lista->id),
            'alunos' => $alunos,
            'etapas' => tarefas::listar_etapas($enqueteid),
            'etapaatual' => tarefas::etapa_atual_detalhada($enqueteid),
        ];
    }

    /**
     * Fatos observados do diário (snapshot das legendas marcadas como fato
     * observado).
     *
     * @param int $listaid
     * @return array
     */
    private static function fatos_do_diario(int $listaid): array {
        global $DB;
        $fatos = [];
        // A tabela é do serviço do diário: a linha da lista é a mesma.
        foreach ($DB->get_records(diarios::TABELA_FATO, ['listaid' => $listaid], 'id ASC') as $fato) {
            $fatos[] = [
                'id' => (int) $fato->id,
                'legendaid' => (int) $fato->legendaid,
                'name' => (string) $fato->name,
                'sigla' => (string) ($fato->sigla ?? ''),
                'code' => (string) $fato->code,
            ];
        }
        return $fatos;
    }

    /**
     * Legendas de motivo de ausência indexadas por id (nome e sigla).
     *
     * @return array<int, array{nome: string, sigla: string}>
     */
    private static function mapa_legendas(): array {
        $mapa = [];
        foreach (self::legendas_motivo() as $legenda) {
            $mapa[(int) $legenda['id']] = [
                'nome' => (string) $legenda['name'],
                'sigla' => (string) ($legenda['sigla'] ?? ''),
            ];
        }
        return $mapa;
    }

    /**
     * Eventos de uma lista, com os dados que a tela mostra.
     *
     * Público também para o diário de instrução, que grava os eventos escolhidos
     * na mesma tabela (o diário é uma linha de lista com `diario = 1`).
     *
     * @param int $listaid
     * @return array
     */
    public static function eventos_da_lista(int $listaid): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(self::TABELA_EVENTO, ['listaid' => $listaid], 'data ASC, starttime ASC, id ASC') as $evento) {
            $saida[] = self::formatar_evento_lista($evento);
        }
        return $saida;
    }

    /**
     * Formata o evento gravado na lista.
     *
     * @param \stdClass $evento
     * @return array
     */
    private static function formatar_evento_lista(\stdClass $evento): array {
        return [
            'id' => (int) $evento->id,
            'eventoid' => (int) $evento->eventoid,
            'data' => (int) $evento->data,
            'nome' => (string) $evento->name,
            'starttime' => (string) $evento->starttime,
            'endtime' => (string) $evento->endtime,
            'unidadeids' => comum::ids_array(json_decode((string) $evento->unidadeids, true)),
            'courseids' => comum::ids_array(json_decode((string) $evento->courseids, true)),
        ];
    }

    /**
     * Eventos da programação no mês: todos os da agenda escolhida aparecem no
     * calendário e `selecionavel` marca os que têm unidade didática com publicação
     * do usuário como docente em vigor (a tela só deixa escolher esses).
     *
     * @param int $agendaid 0 para todas as agendas
     * @param int $inicio timestamp do primeiro dia do mês
     * @param int $fim timestamp do último dia do mês
     * @param int $userid
     * @return array
     */
    public static function eventos_do_mes(int $agendaid, int $inicio, int $fim, int $userid): array {
        global $DB;
        // Sem publicação em vigor o calendário continua mostrando a agenda; nenhum
        // evento fica selecionável.
        $unidadesdocente = publicacoes::unidades_em_vigor($userid);
        $params = ['inicio' => $inicio, 'fim' => $fim];
        $filtroagenda = '';
        if ($agendaid > 0) {
            $filtroagenda = ' AND p.agendaid = :agendaid';
            $params['agendaid'] = $agendaid;
        }
        $sql = "SELECT ev.id, ev.name, ev.starttime, ev.endtime, ev.unidadeids,
                       d.data, p.agendaid, a.name AS agendanome
                  FROM {" . programacao::TABELA_EVENTO . "} ev
                  JOIN {" . programacao::TABELA_DIA . "} d ON d.id = ev.diaid
                  JOIN {" . programacao::TABELA_PROGRAMACAO . "} p ON p.id = d.programacaoid
                  JOIN {" . programacao::TABELA_AGENDA . "} a ON a.id = p.agendaid
                 WHERE d.data BETWEEN :inicio AND :fim$filtroagenda
              ORDER BY d.data ASC, ev.starttime ASC, ev.id ASC";
        $nomescursos = $DB->get_records_menu('course', null, '', 'id, fullname');
        // A tela mostra a unidade didática da docência, não o curso do Moodle.
        $nomesunidades = $DB->get_records_menu('local_gestaoacademica_unidade_curricular', null, '', 'id, name');
        $saida = [];
        foreach ($DB->get_records_sql($sql, $params) as $evento) {
            $unidades = comum::ids_array(json_decode((string) $evento->unidadeids, true));
            $permitidas = array_values(array_intersect($unidades, $unidadesdocente));
            // O evento de outra unidade continua visível; só não é selecionável.
            $cursos = self::cursos_das_unidades($permitidas);
            $saida[] = [
                'id' => (int) $evento->id,
                'name' => (string) $evento->name,
                'data' => (int) $evento->data,
                'starttime' => (string) $evento->starttime,
                'endtime' => (string) $evento->endtime,
                'agendaid' => (int) $evento->agendaid,
                'agendanome' => (string) $evento->agendanome,
                'unidadeids' => $unidades,
                'unidadesdocente' => $permitidas,
                'unidades' => array_values(array_map(
                    static fn(int $id): string => (string) ($nomesunidades[$id] ?? ('#' . $id)),
                    $unidades
                )),
                'courseids' => $cursos,
                'selecionavel' => $permitidas !== [],
                'cursos' => array_values(array_map(
                    static fn(int $id): string => (string) ($nomescursos[$id] ?? ('#' . $id)),
                    $cursos
                )),
            ];
        }
        return $saida;
    }

    /**
     * Cursos do Moodle vinculados às unidades didáticas.
     *
     * @param int[] $unidadeids
     * @return int[]
     */
    public static function cursos_das_unidades(array $unidadeids): array {
        global $DB;
        $ids = comum::ids_array($unidadeids);
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'uni');
        $cursos = [];
        foreach ($DB->get_fieldset_select('local_gestaoacademica_curriculo_vinculo', 'courseids',
                "unidadecurricularid $insql", $params) as $json) {
            $cursos = array_merge($cursos, comum::ids_array(json_decode((string) $json, true)));
        }
        return array_values(array_unique($cursos));
    }

    /**
     * Projetos pedagógicos relacionados às unidades.
     *
     * @param int[] $unidadeids
     * @return array
     */
    public static function projetos_das_unidades(array $unidadeids): array {
        global $DB;
        $ids = comum::ids_array($unidadeids);
        if (!$ids) {
            return [];
        }
        $curriculos = self::curriculos_das_unidades($ids);
        if (!$curriculos) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($curriculos, SQL_PARAMS_NAMED, 'cur');
        $projetoids = array_map('intval', $DB->get_fieldset_select('local_gestaoacademica_curso_vinculo',
            'projetoid', "curriculoid $insql", $params));
        $projetoids = array_values(array_unique(array_filter($projetoids)));
        if (!$projetoids) {
            return [];
        }
        $projetos = $DB->get_records_list('local_gestaoacademica_projeto_pedagogico', 'id', $projetoids, 'name ASC', 'id, name, code');
        return array_values(array_map(static fn($projeto): array => [
            'id' => (int) $projeto->id,
            'name' => (string) $projeto->name,
            'code' => (string) $projeto->code,
        ], $projetos));
    }

    /**
     * Currículos em que as unidades aparecem.
     *
     * @param int[] $unidadeids
     * @return int[]
     */
    private static function curriculos_das_unidades(array $unidadeids): array {
        global $DB;
        if (!$unidadeids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($unidadeids, SQL_PARAMS_NAMED, 'uni');
        return array_values(array_unique(array_map('intval', $DB->get_fieldset_select(
            'local_gestaoacademica_curriculo_vinculo', 'curriculoid', "unidadecurricularid $insql", $params))));
    }

    /**
     * Estudantes inscritos no curso e na turma do projeto selecionado.
     *
     * @param int $cursoid curso do Moodle
     * @param int $projetoid
     * @param int[] $unidadeids
     * @return array
     */
    public static function estudantes_do_projeto(int $cursoid, int $projetoid, array $unidadeids): array {
        global $DB;
        $curso = $DB->get_record('course', ['id' => $cursoid], 'id', MUST_EXIST);
        $curriculos = self::curriculos_das_unidades(comum::ids_array($unidadeids));
        if (!$curriculos) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($curriculos, SQL_PARAMS_NAMED, 'cur');
        $params['projetoid'] = $projetoid;
        $turmaids = [];
        foreach ($DB->get_fieldset_select('local_gestaoacademica_curso_vinculo', 'turmaids',
                "projetoid = :projetoid AND curriculoid $insql", $params) as $json) {
            $turmaids = array_merge($turmaids, comum::ids_array(json_decode((string) $json, true)));
        }
        $turmaids = array_values(array_unique($turmaids));
        if (!$turmaids) {
            return [];
        }
        $porTurma = [];
        foreach ($DB->get_records_list('local_gestaoacademica_turma', 'id', $turmaids, '', 'id, userids') as $turma) {
            $porTurma = array_merge($porTurma, comum::ids_array(json_decode((string) $turma->userids, true)));
        }
        $permitidos = array_flip(array_values(array_unique($porTurma)));
        $contexto = \context_course::instance((int) $curso->id);
        $inscritos = \get_enrolled_users($contexto, '', 0,
            'u.id, u.firstname, u.lastname, u.email, u.username', 'u.lastname ASC, u.firstname ASC');
        $saida = [];
        foreach ($inscritos as $usuario) {
            if (!isset($permitidos[(int) $usuario->id]) || !self::eh_estudante((int) $usuario->id, $contexto)) {
                continue;
            }
            $saida[] = [
                'id' => (int) $usuario->id,
                'nome' => fullname($usuario),
                'email' => (string) $usuario->email,
                'username' => (string) $usuario->username,
            ];
        }
        return $saida;
    }

    /**
     * Estudantes inscritos no curso (para escolher o primeiro responsável).
     *
     * @param int $cursoid
     * @return array
     */
    public static function estudantes_do_curso(int $cursoid): array {
        global $DB;
        $curso = $DB->get_record('course', ['id' => $cursoid], 'id', MUST_EXIST);
        $contexto = \context_course::instance((int) $curso->id);
        $inscritos = \get_enrolled_users($contexto, '', 0,
            'u.id, u.firstname, u.lastname, u.email, u.username', 'u.lastname ASC, u.firstname ASC');
        $saida = [];
        foreach ($inscritos as $usuario) {
            if (!self::eh_estudante((int) $usuario->id, $contexto)) {
                continue;
            }
            $saida[] = [
                'id' => (int) $usuario->id,
                'nome' => fullname($usuario),
                'email' => (string) $usuario->email,
                'username' => (string) $usuario->username,
            ];
        }
        return $saida;
    }

    /**
     * Confere se o usuário tem o papel de estudante no curso.
     *
     * @param int $userid
     * @param \context_course $contexto
     * @return bool
     */
    private static function eh_estudante(int $userid, \context_course $contexto): bool {
        global $DB;
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'student']);
        return $roleid > 0 && user_has_role_assignment($userid, $roleid, $contexto->id);
    }

    /**
     * Salva a lista, as presenças, os eventos e encaminha o fluxo.
     *
     * A lista de presença **não tem nome**: o código (`LTPR` + 4 números) é o
     * rótulo do registro. Como `_enquete.name` é NOT NULL e compartilhada com a
     * enquete, o informe e a publicação, a lista grava o próprio código nela.
     *
     * @param array $dados description, tipoid, projetoid, responsavelid,
     *                     observacoes, eventos (ids), alunos ({userid, presenca})
     * @param int $userid docente que está criando
     * @return int id do registro em `_enquete`
     */
    public static function salvar_lista(array $dados, int $userid): int {
        global $DB;
        // O tipo da lista é uma **modalidade de fluxo** (o mesmo dos informes): a etapa
        // Tipo de lista de presença saiu e a fila vem dele.
        $tipoid = (int) ($dados['tipoid'] ?? 0);
        if ($tipoid <= 0) {
            throw new \moodle_exception('erro_lista_presenca_tipo_obrigatorio', 'local_gestaoacademica');
        }
        if (!enquetes::tipo_atende($tipoid, self::MODALIDADE)) {
            throw new \moodle_exception('erro_lista_presenca_tipo_invalido', 'local_gestaoacademica');
        }
        // O tempo limite é configurado na etapa Motivo de ausência e a lista grava
        // o snapshot dele na gravação.
        $tempolimite = self::tempo_limite();
        if ($tempolimite <= 0) {
            throw new \moodle_exception('erro_lista_presenca_tempo', 'local_gestaoacademica');
        }
        $eventoids = comum::ids_array($dados['eventos'] ?? []);
        if (!$eventoids) {
            throw new \moodle_exception('erro_lista_presenca_eventos', 'local_gestaoacademica');
        }
        $eventos = self::carregar_eventos($eventoids);
        if (count($eventos) !== count($eventoids)) {
            throw new \moodle_exception('erro_lista_presenca_evento_invalido', 'local_gestaoacademica');
        }
        $unidadesdocente = publicacoes::unidades_em_vigor($userid);
        $unidades = [];
        $cursoscomuns = null;
        $primeiro = null;
        foreach ($eventos as $evento) {
            $unidadesevento = comum::ids_array(json_decode((string) $evento->unidadeids, true));
            $permitidas = array_values(array_intersect($unidadesevento, $unidadesdocente));
            if (!$permitidas) {
                throw new \moodle_exception('erro_lista_presenca_sem_docencia', 'local_gestaoacademica');
            }
            $unidades = array_merge($unidades, $permitidas);
            $cursos = self::cursos_das_unidades($permitidas);
            if (!$cursos) {
                throw new \moodle_exception('erro_lista_presenca_sem_curso', 'local_gestaoacademica');
            }
            $cursoscomuns = $cursoscomuns === null ? $cursos : array_values(array_intersect($cursoscomuns, $cursos));
            $inicio = (int) $evento->data + self::segundos_do_horario((string) $evento->starttime);
            if ($primeiro === null || $inicio < $primeiro) {
                $primeiro = $inicio;
            }
        }
        $unidades = array_values(array_unique($unidades));
        if (!$cursoscomuns) {
            throw new \moodle_exception('erro_lista_presenca_cursos_diferentes', 'local_gestaoacademica');
        }
        // A regra do tempo limite usa o primeiro evento em ordem cronológica.
        if ($primeiro === null || time() >= $primeiro + ($tempolimite * MINSECS)) {
            throw new \moodle_exception('erro_lista_presenca_fora_do_prazo', 'local_gestaoacademica');
        }
        $cursoid = (int) reset($cursoscomuns);
        $projetoid = (int) ($dados['projetoid'] ?? 0);
        $projetos = array_column(self::projetos_das_unidades($unidades), 'id');
        if ($projetoid <= 0 || !in_array($projetoid, $projetos, true)) {
            throw new \moodle_exception('erro_lista_presenca_projeto_invalido', 'local_gestaoacademica');
        }
        $estudantes = self::estudantes_do_projeto($cursoid, $projetoid, $unidades);
        if (!$estudantes) {
            throw new \moodle_exception('erro_lista_presenca_sem_estudantes', 'local_gestaoacademica');
        }
        $porid = [];
        foreach ($estudantes as $estudante) {
            $porid[$estudante['id']] = $estudante;
        }
        $alunos = is_array($dados['alunos'] ?? null) ? $dados['alunos'] : [];
        $presencas = [];
        foreach ($alunos as $aluno) {
            $alunoid = (int) ($aluno['userid'] ?? 0);
            $presenca = strtoupper((string) ($aluno['presenca'] ?? ''));
            if (!isset($porid[$alunoid]) || !in_array($presenca, [self::PRESENTE, self::AUSENTE], true)) {
                throw new \moodle_exception('erro_lista_presenca_presenca_invalida', 'local_gestaoacademica');
            }
            $presencas[$alunoid] = $presenca;
        }
        foreach (array_keys($porid) as $alunoid) {
            if (!isset($presencas[$alunoid])) {
                throw new \moodle_exception('erro_lista_presenca_presenca_incompleta', 'local_gestaoacademica');
            }
        }
        $responsavelid = (int) ($dados['responsavelid'] ?? 0);
        $inscritos = self::estudantes_do_curso($cursoid);
        $idsinscritos = array_column($inscritos, 'id');
        if (!in_array($responsavelid, $idsinscritos, true)) {
            throw new \moodle_exception('erro_lista_presenca_responsavel', 'local_gestaoacademica');
        }

        $agora = time();
        $transacao = $DB->start_delegated_transaction();
        try {
            // O Título é o rótulo da lista (gerado como Lista_de_presença_ + 4
            // números e editável). O código LTPR segue interno. `code` nunca se
            // repete.
            $codigo = trim((string) ($dados['code'] ?? ''));
            if ($codigo === '') {
                $codigo = self::proximo_codigo(self::LISTA);
            }
            comum::garantir_codigo_unico(enquetes::TABELA_ENQUETE, $codigo);
            $nome = trim((string) ($dados['name'] ?? ''));
            $enquete = (object) [
                'name' => \core_text::substr($nome !== '' ? $nome : self::proximo_titulo(), 0, 255),
                'code' => $codigo,
                'tipoid' => $tipoid,
                'modalidadeid' => 0,
                'description' => (string) ($dados['description'] ?? ''),
                'groupids' => '[]',
                'datainicio' => 0,
                'datafim' => 0,
                'anonima' => 0,
                'modalidade' => self::MODALIDADE,
                'arquivadaem' => 0,
                'arquivadapor' => 0,
                'timecreated' => $agora,
                'timemodified' => $agora,
                'usermodified' => $userid,
            ];
            $enqueteid = (int) $DB->insert_record(enquetes::TABELA_ENQUETE, $enquete);

            $listaid = (int) $DB->insert_record(self::TABELA_LISTA, (object) [
                'enqueteid' => $enqueteid,
                'tipoid' => $tipoid,
                'tempolimite' => $tempolimite,
                'projetoid' => $projetoid,
                'cursoid' => $cursoid,
                'observacoes' => (string) ($dados['observacoes'] ?? ''),
                'timecreated' => $agora,
                'timemodified' => $agora,
                'usermodified' => $userid,
            ]);

            $ordem = 0;
            foreach ($eventos as $evento) {
                $unidadesevento = comum::ids_array(json_decode((string) $evento->unidadeids, true));
                $permitidas = array_values(array_intersect($unidadesevento, $unidadesdocente));
                $DB->insert_record(self::TABELA_EVENTO, (object) [
                    'listaid' => $listaid,
                    'eventoid' => (int) $evento->id,
                    'data' => (int) $evento->data,
                    'name' => (string) $evento->name,
                    'starttime' => (string) $evento->starttime,
                    'endtime' => (string) $evento->endtime,
                    'unidadeids' => json_encode($permitidas),
                    'courseids' => json_encode(self::cursos_das_unidades($permitidas)),
                    'sortorder' => $ordem++,
                    'timecreated' => $agora,
                    'timemodified' => $agora,
                ]);
            }
            foreach ($presencas as $alunoid => $presenca) {
                $DB->insert_record(self::TABELA_ALUNO, (object) [
                    'listaid' => $listaid,
                    'userid' => $alunoid,
                    'presenca' => $presenca,
                    'timecreated' => $agora,
                    'timemodified' => $agora,
                    'usermodified' => $userid,
                ]);
            }

            tarefas::copiar_para_enquete($tipoid, $enqueteid, $userid);
            // O estudante escolhido substitui o responsável da primeira tarefa.
            $primeira = $DB->get_record(tarefas::TABELA_ETAPA,
                ['enqueteid' => $enqueteid, 'ordem' => 1], '*', MUST_EXIST);
            $DB->update_record(tarefas::TABELA_ETAPA, (object) [
                'id' => (int) $primeira->id,
                'userid' => $responsavelid,
                'timemodified' => $agora,
                'usermodified' => $userid,
            ]);
            caixas::entregar_etapa_inicial($enqueteid, $userid);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
        return $enqueteid;
    }

    /**
     * Carrega os eventos da programação pelos ids, com o dia e a agenda.
     *
     * @param int[] $eventoids
     * @return array
     */
    private static function carregar_eventos(array $eventoids): array {
        global $DB;
        if (!$eventoids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($eventoids, SQL_PARAMS_NAMED, 'ev');
        $sql = "SELECT ev.id, ev.name, ev.starttime, ev.endtime, ev.unidadeids, d.data, p.agendaid
                  FROM {" . programacao::TABELA_EVENTO . "} ev
                  JOIN {" . programacao::TABELA_DIA . "} d ON d.id = ev.diaid
                  JOIN {" . programacao::TABELA_PROGRAMACAO . "} p ON p.id = d.programacaoid
                 WHERE ev.id $insql";
        return array_values($DB->get_records_sql($sql, $params));
    }

    /**
     * Segundos de um horário HH:MM.
     *
     * @param string $horario
     * @return int
     */
    private static function segundos_do_horario(string $horario): int {
        $partes = explode(':', $horario);
        return (int) ($partes[0] ?? 0) * HOURSECS + (int) ($partes[1] ?? 0) * MINSECS;
    }

    /**
     * Dados da lista para o responsável pela primeira tarefa.
     *
     * @param int $enqueteid
     * @param int $userid
     * @return array
     */
    public static function obter_para_caixa(int $enqueteid, int $userid): array {
        global $DB;
        $lista = self::detalhar_lista($enqueteid);
        if (!$DB->record_exists(caixas::TABELA_CAIXA, ['enqueteid' => $enqueteid, 'userid' => $userid])) {
            throw new \moodle_exception('erro_enquete_nao_disponivel', 'local_gestaoacademica');
        }
        $primeira = $DB->get_record(tarefas::TABELA_ETAPA,
            ['enqueteid' => $enqueteid, 'ordem' => 1], '*', MUST_EXIST);
        $atual = tarefas::etapa_atual($enqueteid);
        $pode = (int) $primeira->userid === $userid
            && $atual && (int) $atual->ordem === 1
            && (string) $primeira->situacao === tarefas::PENDENTE;
        $lista['pode_motivos'] = $pode;
        $lista['primeiro_responsavel'] = (int) $primeira->userid;
        // As legendas de motivo de ausência seguem no próprio detalhe autorizado
        // pela linha da caixa: o estudante responsável não tem `view` para chamar
        // lista_presenca_listar nem legenda_listar.
        $lista['legendas'] = self::legendas_motivo();
        return $lista;
    }

    /**
     * Grava os motivos dos ausentes e conclui a primeira tarefa.
     *
     * @param int $enqueteid
     * @param int $userid
     * @param array $motivos userid => id da legenda marcada como motivo de ausência
     * @return array resultado de caixas::concluir_etapa
     */
    public static function salvar_motivos(int $enqueteid, int $userid, array $motivos): array {
        global $DB;
        $lista = $DB->get_record(self::TABELA_LISTA, ['enqueteid' => $enqueteid]);
        if (!$lista) {
            throw new \moodle_exception('erro_lista_presenca_invalida', 'local_gestaoacademica');
        }
        $primeira = $DB->get_record(tarefas::TABELA_ETAPA,
            ['enqueteid' => $enqueteid, 'ordem' => 1], '*', MUST_EXIST);
        $atual = tarefas::etapa_atual($enqueteid);
        if ((int) $primeira->userid !== $userid || !$atual || (int) $atual->ordem !== 1
                || (string) $primeira->situacao !== tarefas::PENDENTE) {
            throw new \moodle_exception('erro_lista_presenca_motivos_etapa', 'local_gestaoacademica');
        }
        // O mapa recebido é userid => id da **legenda** marcada como motivo de
        // ausência: não existe cadastro de motivo intermediário.
        $validos = array_column(self::legendas_motivo(), 'id');
        $ausentes = $DB->get_records(self::TABELA_ALUNO, ['listaid' => (int) $lista->id, 'presenca' => self::AUSENTE]);
        $transacao = $DB->start_delegated_transaction();
        try {
            foreach ($ausentes as $aluno) {
                $legendaid = (int) ($motivos[(int) $aluno->userid] ?? 0);
                if ($legendaid <= 0 || !in_array($legendaid, $validos, true)) {
                    throw new \moodle_exception('erro_lista_presenca_motivo_obrigatorio', 'local_gestaoacademica');
                }
                $DB->update_record(self::TABELA_ALUNO, (object) [
                    'id' => (int) $aluno->id,
                    'motivolegendaid' => $legendaid,
                    'timemodified' => time(),
                    'usermodified' => $userid,
                ]);
            }
            $resultado = caixas::concluir_etapa($enqueteid, $userid);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
        return $resultado;
    }

    /**
     * Resultado da lista para Análise, Arquivo e detalhe somente leitura.
     *
     * @param int $enqueteid
     * @return array
     */
    public static function resultado(int $enqueteid): array {
        global $DB;
        $lista = $DB->get_record(self::TABELA_LISTA, ['enqueteid' => $enqueteid]);
        if (!$lista) {
            return ['lista' => null, 'eventos' => [], 'alunos' => []];
        }
        $detalhe = self::detalhar_lista($enqueteid);
        return [
            'lista' => [
                'tempo_limite' => (int) $detalhe['tempolimite'],
                'projetonome' => $detalhe['projetonome'],
                'projetocode' => $detalhe['projetocode'],
                'cursonome' => $detalhe['cursonome'],
                'observacoes' => $detalhe['observacoes'],
                // Diário de instrução: a mesma linha de lista, com fatos e
                // observação por estudante (AGENTS.md §11).
                'diario' => (bool) $detalhe['diario'],
                'fatos' => $detalhe['fatos'],
            ],
            'eventos' => $detalhe['eventos'],
            'alunos' => $detalhe['alunos'],
        ];
    }

    /**
     * Exclui a lista com eventos, alunos e o rastro do fluxo.
     *
     * @param int $enqueteid
     */
    public static function excluir_lista(int $enqueteid): void {
        global $DB;
        $lista = $DB->get_record(self::TABELA_LISTA, ['enqueteid' => $enqueteid]);
        if (!$lista) {
            throw new \moodle_exception('erro_lista_presenca_invalida', 'local_gestaoacademica');
        }
        $transacao = $DB->start_delegated_transaction();
        try {
            $DB->delete_records(self::TABELA_ALUNO, ['listaid' => (int) $lista->id]);
            $DB->delete_records(self::TABELA_EVENTO, ['listaid' => (int) $lista->id]);
            $DB->delete_records(self::TABELA_LISTA, ['id' => (int) $lista->id]);
            enquetes::excluir('enquete', $enqueteid);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
    }

    /**
     * Listas vinculadas a eventos, para sinalizar o vínculo na programação.
     *
     * @param int[] $eventoids
     * @return array eventoid => [{id, code, name}]
     */
    public static function por_eventos(array $eventoids): array {
        global $DB;
        $ids = comum::ids_array($eventoids);
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'ev');
        $sql = "SELECT le.eventoid, l.enqueteid, e.name, e.code
                  FROM {" . self::TABELA_EVENTO . "} le
                  JOIN {" . self::TABELA_LISTA . "} l ON l.id = le.listaid
                  JOIN {" . enquetes::TABELA_ENQUETE . "} e ON e.id = l.enqueteid
                 WHERE le.eventoid $insql
              ORDER BY e.name ASC";
        $saida = [];
        $registros = $DB->get_recordset_sql($sql, $params);
        foreach ($registros as $registro) {
            $saida[(int) $registro->eventoid][] = [
                'id' => (int) $registro->enqueteid,
                'name' => (string) $registro->name,
                'code' => (string) $registro->code,
            ];
        }
        $registros->close();
        return $saida;
    }
}
