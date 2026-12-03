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

use local_gestaoacademica\local\capabilities;

/**
 * Diário de rotina: modalidade própria (`rotina`), duplicada do diário de
 * instrução sem eventos da programação nem discentes (AGENTS.md §11).
 *
 * O diário escolhe um **curso acadêmico** e a modalidade de fluxo e traz uma
 * lista de **registros**: cada um com a data, a descrição, uma legenda da
 * modalidade de legenda **Registros de rotina** e, opcionalmente, a turma do
 * vínculo do curso, as subturmas dessa turma e as unidades didáticas do
 * currículo em que a turma está no mesmo curso. O fluxo (etapas, Caixa,
 * Análise, Arquivo) é o da modalidade de fluxo, como nas demais modalidades.
 *
 * Quem cria e é **discente** só vê (e só grava) as turmas de que faz parte.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rotinas {
    /** Modalidade em `_enquete.modalidade` e em `_fluxo_tipo.modalidades`. */
    public const MODALIDADE = 'rotina';

    /** Tabela do diário de rotina. */
    public const TABELA = 'local_gestaoacademica_rotina';
    /** Tabela dos registros. */
    public const TABELA_REGISTRO = 'local_gestaoacademica_rotina_registro';

    /** Tabelas da turma e da subturma. */
    private const TABELA_TURMA = 'local_gestaoacademica_turma';
    private const TABELA_SUBTURMA = 'local_gestaoacademica_subturma';

    /** Prefixo do código do diário de rotina. */
    public const PREFIXO = 'Diário_de_rotina_';

    /** Modalidades de diário de rotina (fluxo, check-list e perfis herdados pelo diário). */
    public const TABELA_MODALIDADE = 'local_gestaoacademica_rotina_modalidade';

    /** Código das modalidades de diário de rotina. */
    public const PREFIXO_MODALIDADE = 'Modalidade_de_diário_de_rotina_';

    /** Título da modalidade de legenda cujas legendas viram registro. */
    public const CATEGORIA_LEGENDA = 'Registros de rotina';

    /** Limite de registros por diário. */
    public const MAX_REGISTROS = 200;

    /** Dias que um diário marca na matriz agenda × evento. */
    public const MAX_DIAS = 62;

    /**
     * Modalidade de legenda "Registros de rotina" (comparação sem maiúsculas,
     * acentos nem sublinhado); `null` quando não foi cadastrada.
     *
     * @return array|null
     */
    public static function categoria(): ?array {
        $alvo = self::normalizar(self::CATEGORIA_LEGENDA);
        foreach (legendas::categorias() as $categoria) {
            if (self::normalizar((string) $categoria['title']) === $alvo) {
                return $categoria;
            }
        }
        return null;
    }

    /**
     * Legendas da modalidade "Registros de rotina" (sem as arquivadas).
     *
     * @return array [{id, title, sigla}]
     */
    public static function legendas(): array {
        $categoria = self::categoria();
        if (!$categoria) {
            return [];
        }
        $saida = [];
        foreach (legendas::listar() as $legenda) {
            if ((int) $legenda['categoriaid'] !== (int) $categoria['id'] || !empty($legenda['arquivado'])) {
                continue;
            }
            $saida[] = [
                'id' => (int) $legenda['id'],
                'title' => (string) $legenda['title'],
                'sigla' => (string) $legenda['sigla'],
                'description' => (string) $legenda['description'],
            ];
        }
        return $saida;
    }

    /**
     * Modalidades de fluxo oferecidas no formulário: só as marcadas para a rotina.
     *
     * @return array
     */
    public static function tipos_fluxo(): array {
        return enquetes::listar_tipos(self::MODALIDADE);
    }

    /**
     * Próximo código da modalidade de diário de rotina.
     *
     * @return string
     */
    public static function proximo_codigo_modalidade(): string {
        return comum::proximo_codigo(self::TABELA_MODALIDADE, self::PREFIXO_MODALIDADE);
    }

    /**
     * Modalidades de diário de rotina, com a modalidade de fluxo e a check-list.
     *
     * Como a modalidade de aviso (`publicacoes::listar_modalidades()`): com
     * `$paraescolha`, só as ativas que o perfil do usuário alcança (o gestor vê
     * todas) — é a lista do formulário do diário; sem ele, todas (Cadastrados).
     *
     * @param bool $paraescolha
     * @param int $userid
     * @return array
     */
    public static function listar_modalidades(bool $paraescolha = false, int $userid = 0): array {
        global $DB;
        $registros = $DB->get_records(self::TABELA_MODALIDADE, null, 'title ASC, id ASC');
        $tipos = $DB->get_records_menu(enquetes::TABELA_TIPO, null, '', 'id, title');
        $checklists = self::checklists_das_modalidades($registros);
        $tarefas = [];
        foreach (enquetes::listar_tipos(self::MODALIDADE) as $tipo) {
            $tarefas[(int) $tipo->id] = array_values((array) ($tipo->tarefas ?? []));
        }
        $saida = [];
        foreach ($registros as $registro) {
            $saida[] = self::formatar_modalidade($registro, $tipos, $checklists, $tarefas);
        }
        if (!$paraescolha) {
            return $saida;
        }
        return array_values(array_filter(
            $saida,
            static fn(array $modalidade): bool => !$modalidade['arquivado']
                && comum::perfil_alcanca($modalidade['perfis'], $userid)
        ));
    }

    /**
     * Uma modalidade de diário de rotina.
     *
     * @param int $id
     * @return array
     */
    public static function detalhar_modalidade(int $id): array {
        global $DB;
        $registro = $DB->get_record(self::TABELA_MODALIDADE, ['id' => $id], '*', MUST_EXIST);
        $tipos = $DB->get_records_menu(enquetes::TABELA_TIPO, null, '', 'id, title');
        $tarefas = [];
        foreach (enquetes::listar_tipos(self::MODALIDADE) as $tipo) {
            $tarefas[(int) $tipo->id] = array_values((array) ($tipo->tarefas ?? []));
        }
        return self::formatar_modalidade($registro, $tipos, self::checklists_das_modalidades([$registro]), $tarefas);
    }

    /**
     * Grava a modalidade de diário de rotina.
     *
     * A modalidade escolhe a **modalidade de fluxo** (da modalidade `rotina`), a
     * **modalidade de check-list** (opcional) e os **perfis** que a veem na escolha
     * do diário (vazio = todos), como a modalidade de aviso.
     *
     * @param array $dados id, title, description, tipoid, informemodalidadeid, perfis, arquivado
     * @param int $userid
     * @return int
     */
    public static function salvar_modalidade(array $dados, int $userid): int {
        global $DB;
        $id = (int) ($dados['id'] ?? 0);
        $tipoid = (int) ($dados['tipoid'] ?? 0);
        if ($tipoid <= 0) {
            throw new \moodle_exception('erro_rotina_tipo_fluxo_obrigatorio', 'local_gestaoacademica');
        }
        if (!enquetes::tipo_atende($tipoid, self::MODALIDADE)) {
            throw new \moodle_exception('erro_rotina_tipo_fluxo_invalido', 'local_gestaoacademica');
        }
        $checklistid = (int) ($dados['informemodalidadeid'] ?? 0);
        if ($checklistid > 0 && !$DB->record_exists(informes::TABELA_MODALIDADE, ['id' => $checklistid])) {
            throw new \moodle_exception('erro_modalidade_checklist_invalido', 'local_gestaoacademica');
        }

        $agora = time();
        $registro = (object) [
            'tipoid' => $tipoid,
            'description' => trim((string) ($dados['description'] ?? '')),
            'timemodified' => $agora,
            'usermodified' => $userid,
        ];
        comum::aplicar_arquivado($registro, $dados);
        if ($id === 0 || array_key_exists('informemodalidadeid', $dados)) {
            $registro->informemodalidadeid = $checklistid;
        }
        comum::exigir_perfis($dados, $id);
        if ($id === 0 || array_key_exists('perfis', $dados)) {
            $registro->perfis = json_encode(comum::normalizar_perfis($dados['perfis'] ?? []), JSON_UNESCAPED_UNICODE);
        }
        $codigo = trim((string) ($dados['title'] ?? ''));
        if ($id > 0) {
            $atual = $DB->get_record(self::TABELA_MODALIDADE, ['id' => $id], '*', MUST_EXIST);
            $registro->id = $id;
            // O Título é editável (§6): o digitado vale; vazio preserva o gravado.
            $registro->title = $codigo !== '' ? \core_text::substr($codigo, 0, 80) : (string) $atual->title;
            comum::garantir_codigo_unico(self::TABELA_MODALIDADE, $registro->title, $id);
            $DB->update_record(self::TABELA_MODALIDADE, $registro);
            return $id;
        }
        $registro->title = $codigo !== '' ? \core_text::substr($codigo, 0, 80) : self::proximo_codigo_modalidade();
        comum::garantir_codigo_unico(self::TABELA_MODALIDADE, $registro->title);
        $registro->timecreated = $agora;
        return (int) $DB->insert_record(self::TABELA_MODALIDADE, $registro);
    }

    /**
     * Exclui a modalidade que ainda não foi usada por nenhum diário de rotina.
     *
     * @param int $id
     */
    public static function excluir_modalidade(int $id): void {
        global $DB;
        if ($DB->record_exists(enquetes::TABELA_ENQUETE, ['modalidade' => self::MODALIDADE, 'modalidadeid' => $id])) {
            throw new \moodle_exception('erro_modalidade_rotina_em_uso', 'local_gestaoacademica');
        }
        $DB->delete_records(self::TABELA_MODALIDADE, ['id' => $id]);
    }

    /**
     * Modalidade de check-list herdada pela modalidade de diário de rotina (0 = sem).
     *
     * @param int $modalidadeid
     * @return int
     */
    public static function checklist_da_modalidade(int $modalidadeid): int {
        global $DB;
        if ($modalidadeid <= 0) {
            return 0;
        }
        $checklistid = (int) $DB->get_field(self::TABELA_MODALIDADE, 'informemodalidadeid', ['id' => $modalidadeid]);
        return $checklistid > 0 && $DB->record_exists(informes::TABELA_MODALIDADE, ['id' => $checklistid])
            ? $checklistid : 0;
    }

    /**
     * Check-lists citadas pelas modalidades, em uma consulta.
     *
     * @param \stdClass[] $registros
     * @return array id => [nome, itens]
     */
    private static function checklists_das_modalidades(array $registros): array {
        global $DB;
        $ids = array_values(array_unique(array_filter(array_map(
            static fn($registro): int => (int) ($registro->informemodalidadeid ?? 0),
            $registros
        ))));
        if (!$ids) {
            return [];
        }
        $saida = [];
        foreach ($DB->get_records_list(informes::TABELA_MODALIDADE, 'id', $ids, '', 'id, title, itens') as $item) {
            $saida[(int) $item->id] = [
                'nome' => (string) $item->title,
                'itens' => tarefas::normalizar_checklist(json_decode((string) ($item->itens ?? ''), true) ?: []),
            ];
        }
        return $saida;
    }

    /**
     * Modalidade no formato da API.
     *
     * @param \stdClass $registro
     * @param array $tipos id => nome das modalidades de fluxo
     * @param array $checklists id => [nome, itens]
     * @param array $tarefas tipoid => fila de tarefas (prévia do fluxo herdado)
     * @return array
     */
    private static function formatar_modalidade(\stdClass $registro, array $tipos, array $checklists, array $tarefas): array {
        $checklist = $checklists[(int) ($registro->informemodalidadeid ?? 0)] ?? null;
        return [
            'id' => (int) $registro->id,
            'name' => (string) $registro->title,
            'title' => (string) $registro->title,
            'description' => (string) ($registro->description ?? ''),
            'tipoid' => (int) $registro->tipoid,
            'tiponome' => (string) ($tipos[(int) $registro->tipoid] ?? ''),
            'tarefas' => $tarefas[(int) $registro->tipoid] ?? [],
            'informemodalidadeid' => $checklist ? (int) $registro->informemodalidadeid : 0,
            'checklistnome' => (string) ($checklist['nome'] ?? ''),
            'checklistitens' => $checklist['itens'] ?? [],
            'perfis' => comum::perfis_gravados($registro->perfis ?? ''),
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
            'arquivado' => !empty($registro->arquivado),
        ];
    }

    /**
     * Próximo código do diário de rotina (Diário_de_rotina_ + 4 números).
     *
     * @return string
     */
    public static function proximo_codigo(): string {
        return comum::proximo_codigo(enquetes::TABELA_ENQUETE, self::PREFIXO);
    }

    /**
     * O usuário só enxerga as próprias turmas? Vale para o **discente** que não
     * é gestão: a gestão vê todas as turmas do curso mesmo estando em uma.
     *
     * @param int $userid
     * @return bool
     */
    public static function restrito_as_proprias_turmas(int $userid): bool {
        if (is_siteadmin($userid) || capabilities::can_for(capabilities::MANAGE, $userid)) {
            return false;
        }
        return in_array(autorizacoes::PERFIL_DISCENTE, autorizacoes::perfis_do_usuario($userid), true);
    }

    /**
     * Cursos acadêmicos com turma vinculada, com as turmas de cada um.
     *
     * Para o discente, só os cursos e as turmas de que ele faz parte.
     *
     * @param int $userid quem monta o diário
     * @return array [{id, nome, sigla, turmas: [{id, nome}]}]
     */
    public static function cursos(int $userid): array {
        global $DB;
        $restrito = self::restrito_as_proprias_turmas($userid);
        $proprias = $restrito ? gestor::turmas_do_usuario($userid) : [];
        $turmasporcurso = [];
        foreach ($DB->get_records(cursos::TABELA_VINCULO, null, 'id ASC', 'id, cursoid, turmaids') as $vinculo) {
            $cursoid = (int) $vinculo->cursoid;
            foreach (comum::ids_array($vinculo->turmaids) as $turmaid) {
                if ($restrito && !in_array($turmaid, $proprias, true)) {
                    continue;
                }
                $turmasporcurso[$cursoid][$turmaid] = $turmaid;
            }
        }
        if (!$turmasporcurso) {
            return [];
        }
        $todasturmas = array_merge(...array_map('array_values', array_values($turmasporcurso)));
        $nomesturma = $DB->get_records_list(self::TABELA_TURMA, 'id', array_values(array_unique($todasturmas)), '', 'id, title');
        $cursosregistros = $DB->get_records_list(
            cursos::TABELA_CURSO,
            'id',
            array_keys($turmasporcurso),
            'title ASC',
            'id, title, sigla, arquivado'
        );
        $saida = [];
        foreach ($cursosregistros as $curso) {
            if (!empty($curso->arquivado)) {
                continue;
            }
            $turmas = [];
            foreach ($turmasporcurso[(int) $curso->id] as $turmaid) {
                if (isset($nomesturma[$turmaid])) {
                    $turmas[] = ['id' => $turmaid, 'nome' => (string) $nomesturma[$turmaid]->title];
                }
            }
            usort($turmas, static fn(array $a, array $b): int => strcmp($a['nome'], $b['nome']));
            $saida[] = [
                'id' => (int) $curso->id,
                'nome' => (string) $curso->title,
                'sigla' => (string) ($curso->sigla ?? ''),
                'turmas' => $turmas,
            ];
        }
        return $saida;
    }

    /**
     * Subturmas da turma e unidades didáticas do currículo da turma no curso.
     *
     * As unidades saem dos vínculos do curso que citam a turma
     * (`_curso_vinculo.turmaids` → `curriculoid` → `_curriculo_vinculo`).
     *
     * @param int $cursoid curso acadêmico
     * @param int $turmaid
     * @return array{subturmas: array, unidades: array}
     */
    public static function opcoes_da_turma(int $cursoid, int $turmaid): array {
        global $DB;
        $subturmas = [];
        foreach ($DB->get_records(self::TABELA_SUBTURMA, null, 'title ASC, id ASC', 'id, title, turmaids') as $subturma) {
            if (in_array($turmaid, comum::ids_array($subturma->turmaids), true)) {
                $subturmas[] = ['id' => (int) $subturma->id, 'nome' => (string) $subturma->title];
            }
        }
        $unidades = [];
        foreach ($DB->get_records(cursos::TABELA_VINCULO, ['cursoid' => $cursoid], 'id ASC', 'id, curriculoid, turmaids') as $vinculo) {
            if (!in_array($turmaid, comum::ids_array($vinculo->turmaids), true)) {
                continue;
            }
            foreach (historico_discente::unidades_do_curriculo((int) $vinculo->curriculoid) as $unidade) {
                $unidades[(int) $unidade['id']] = [
                    'id' => (int) $unidade['id'],
                    'nome' => (string) $unidade['nome'],
                    'sigla' => (string) $unidade['codigo'],
                ];
            }
        }
        $unidades = array_values($unidades);
        usort($unidades, static fn(array $a, array $b): int => strcmp($a['nome'], $b['nome']));
        return ['subturmas' => $subturmas, 'unidades' => $unidades];
    }

    /**
     * Diários de rotina cadastrados, do mais recente para o mais antigo.
     *
     * @return array
     */
    public static function listar(): array {
        global $DB;
        $sql = "SELECT e.id, e.title, e.arquivadaem, e.timecreated, e.tipoid,
                       t.title AS tiponome, r.cursoid, c.title AS cursonome,
                       (SELECT COUNT(1) FROM {" . self::TABELA_REGISTRO . "} g
                         WHERE g.rotinaid = r.id) AS registros
                  FROM {" . enquetes::TABELA_ENQUETE . "} e
                  JOIN {" . self::TABELA . "} r ON r.enqueteid = e.id
             LEFT JOIN {" . enquetes::TABELA_TIPO . "} t ON t.id = e.tipoid
             LEFT JOIN {" . cursos::TABELA_CURSO . "} c ON c.id = r.cursoid
                 WHERE e.modalidade = :modalidade
              ORDER BY e.timecreated DESC, e.id DESC";
        $registros = $DB->get_records_sql($sql, ['modalidade' => self::MODALIDADE]);
        if (!$registros) {
            return [];
        }
        $fluxos = tarefas::fluxo_por_enquetes(array_map(static fn($r): int => (int) $r->id, $registros));
        $saida = [];
        foreach ($registros as $registro) {
            $enqueteid = (int) $registro->id;
            $saida[] = [
                'id' => $enqueteid,
                'title' => (string) $registro->title,
                'name' => (string) $registro->title,
                'tipoid' => (int) $registro->tipoid,
                'tiponome' => (string) ($registro->tiponome ?? ''),
                'cursoid' => (int) $registro->cursoid,
                'cursonome' => (string) ($registro->cursonome ?? ''),
                'registros' => (int) $registro->registros,
                'arquivado' => (int) $registro->arquivadaem > 0,
                'timecreated' => (int) $registro->timecreated,
                'etapaatual' => $fluxos[$enqueteid]['atual'] ?? null,
            ];
        }
        return $saida;
    }

    /**
     * Detalhe do diário de rotina: curso, registros e fluxo.
     *
     * @param int $enqueteid
     * @return array
     */
    public static function detalhar(int $enqueteid): array {
        global $DB;
        $rotina = self::rotina_do_registro($enqueteid);
        $enquete = $DB->get_record(enquetes::TABELA_ENQUETE, ['id' => $enqueteid], '*', MUST_EXIST);
        $etapas = [];
        $etapaatual = null;
        foreach (tarefas::listar_etapas($enqueteid) as $etapa) {
            $etapas[] = $etapa;
            if ($etapaatual === null && $etapa['situacao'] === tarefas::PENDENTE) {
                $etapaatual = $etapa;
            }
        }
        $modalidadeid = (int) ($enquete->modalidadeid ?? 0);
        return [
            'id' => $enqueteid,
            'title' => (string) $enquete->title,
            // Modalidade de diário de rotina escolhida na criação (0 = diário antigo).
            'modalidadeid' => $modalidadeid,
            'modalidadenome' => $modalidadeid > 0
                ? (string) ($DB->get_field(self::TABELA_MODALIDADE, 'title', ['id' => $modalidadeid]) ?: '')
                : '',
            'tipoid' => (int) $rotina->tipoid,
            'tiponome' => (string) ($DB->get_field(enquetes::TABELA_TIPO, 'title', ['id' => (int) $rotina->tipoid]) ?: ''),
            'cursoid' => (int) $rotina->cursoid,
            'cursonome' => (string) ($DB->get_field(cursos::TABELA_CURSO, 'title', ['id' => (int) $rotina->cursoid]) ?: ''),
            // Dias marcados na matriz agenda × evento (`aaaa-mm-dd`).
            'dias' => self::dias_gravados($rotina->dias ?? ''),
            'registros' => self::registros_da_rotina((int) $rotina->id),
            'etapas' => $etapas,
            'etapaatual' => $etapaatual,
            'arquivadaem' => (int) $enquete->arquivadaem,
            'timecreated' => (int) $enquete->timecreated,
            'criadopor' => (int) $enquete->usermodified,
        ];
    }

    /**
     * Resultado para Análise, Arquivo, Caixa e Relatório (somente leitura).
     *
     * @param int $enqueteid
     * @return array
     */
    public static function resultado(int $enqueteid): array {
        global $DB;
        if (!$DB->record_exists(self::TABELA, ['enqueteid' => $enqueteid])) {
            return ['rotina' => null];
        }
        $detalhe = self::detalhar($enqueteid);
        return ['rotina' => [
            'cursonome' => $detalhe['cursonome'],
            'dias' => $detalhe['dias'],
            'registros' => $detalhe['registros'],
        ]];
    }

    /**
     * Grava o diário de rotina e os registros; no novo, copia o fluxo e entrega
     * a primeira tarefa.
     *
     * @param array $dados id (0 cria), title, tipoid, cursoid, dias (aaaa-mm-dd, marcados na
     *                     matriz agenda × evento), registros [{descricao, legendaids, turmaid,
     *                     subturmaids, unidadeids}] — `legendaid` e `data` por registro ainda são
     *                     aceitos (CSV): sem `dias`, os dias saem das datas dos registros
     * @param int $userid
     * @return int id em `_enquete`
     */
    public static function salvar(array $dados, int $userid): int {
        global $DB;
        $enqueteid = (int) ($dados['id'] ?? 0);
        $editando = $enqueteid > 0;
        $acompanhamento = ['semfluxo' => 0, 'acompanhanteid' => 0];
        $existente = null;
        if ($editando) {
            // A modalidade de fluxo é snapshot da criação: a edição não a troca.
            $existente = self::rotina_do_registro($enqueteid);
            $tipoid = (int) $existente->tipoid;
        } else {
            // A **modalidade de diário de rotina** escolhida define a modalidade de
            // fluxo e a check-list (como a modalidade de aviso, §11): o tipo do cliente
            // é ignorado. Sem modalidade — o CSV, que traz `tipocodigo` — o tipo vem
            // do payload, como antes.
            $modalidadeid = (int) ($dados['modalidadeid'] ?? 0);
            if ($modalidadeid > 0) {
                $modalidade = $DB->get_record(self::TABELA_MODALIDADE, ['id' => $modalidadeid]);
                if (!$modalidade || !empty($modalidade->arquivado)) {
                    throw new \moodle_exception('erro_modalidade_rotina_invalida', 'local_gestaoacademica');
                }
                // A lista recortada na tela não protege o payload: a escolha é revalidada.
                if (!comum::perfil_alcanca(comum::perfis_gravados($modalidade->perfis ?? ''), $userid)) {
                    throw new \moodle_exception('erro_modalidade_rotina_fora_do_perfil', 'local_gestaoacademica');
                }
                $tipoid = (int) $modalidade->tipoid;
                $checklistid = self::checklist_da_modalidade($modalidadeid);
            } else {
                $tipoid = (int) ($dados['tipoid'] ?? 0);
                $checklistid = 0;
            }
            if ($tipoid <= 0) {
                throw new \moodle_exception('erro_rotina_tipo_fluxo_obrigatorio', 'local_gestaoacademica');
            }
            if (!enquetes::tipo_atende($tipoid, self::MODALIDADE)) {
                throw new \moodle_exception('erro_rotina_tipo_fluxo_invalido', 'local_gestaoacademica');
            }
            // "Fora do fluxo" (§11) é só do formulário: aqui o fluxo é sempre o normal.
            $acompanhamento = tarefas::acompanhamento($tipoid, self::MODALIDADE, $dados, $userid);
        }

        if (!self::categoria()) {
            throw new \moodle_exception('erro_rotina_sem_categoria', 'local_gestaoacademica');
        }
        $cursoid = (int) ($dados['cursoid'] ?? 0);
        if ($cursoid <= 0) {
            throw new \moodle_exception('erro_rotina_curso_obrigatorio', 'local_gestaoacademica');
        }
        // As turmas permitidas são as do curso que o usuário enxerga (o discente,
        // só as dele). A edição é da gestão (API), que vê a lista inteira.
        $cursos = self::cursos($userid);
        $curso = null;
        foreach ($cursos as $item) {
            if ((int) $item['id'] === $cursoid) {
                $curso = $item;
                break;
            }
        }
        if (!$curso) {
            throw new \moodle_exception('erro_rotina_curso_invalido', 'local_gestaoacademica');
        }
        $turmaspermitidas = array_column($curso['turmas'], 'id');
        $dias = self::normalizar_dias($dados['dias'] ?? []);
        $registros = self::normalizar_registros($dados['registros'] ?? [], $cursoid, $turmaspermitidas,
            $dias ? self::data_do_texto($dias[0]) : 0);
        if (!$dias) {
            // CSV e payload antigo: os dias do diário são as datas dos registros.
            $dias = self::normalizar_dias(array_map(
                static fn(array $registro): string => date('Y-m-d', (int) $registro['data']),
                $registros
            ));
        }
        if (!$dias) {
            throw new \moodle_exception('erro_rotina_sem_dias', 'local_gestaoacademica');
        }
        // **Um diário de rotina por dia** no curso acadêmico: o dia já usado por outro
        // diário do curso recusa a gravação (na edição, o próprio não conta). A trava
        // por curso fica até o fim da requisição (o commit vem depois).
        $trava = \core\lock\lock_config::get_lock_factory('local_gestaoacademica')
            ->get_lock('rotina_curso_' . $cursoid, 10);
        if (!$trava) {
            throw new \moodle_exception('erro_rotina_dia_ocupado', 'local_gestaoacademica');
        }
        \core_shutdown_manager::register_function(static function () use ($trava): void {
            $trava->release();
        });
        $repetidos = array_values(array_intersect($dias, self::dias_ocupados($cursoid, $editando ? $enqueteid : 0)));
        if ($repetidos) {
            throw new \moodle_exception('erro_rotina_dia_com_diario', 'local_gestaoacademica', '',
                implode(', ', array_map(static fn(string $dia): string => date('d/m/Y', strtotime($dia)), $repetidos)));
        }

        $agora = time();
        $transacao = $DB->start_delegated_transaction();
        try {
            $codigo = trim((string) ($dados['title'] ?? ''));
            if ($editando) {
                if ($codigo === '') {
                    $codigo = (string) $DB->get_field(enquetes::TABELA_ENQUETE, 'title', ['id' => $enqueteid], MUST_EXIST);
                }
                comum::garantir_codigo_unico(enquetes::TABELA_ENQUETE, $codigo, $enqueteid);
                $DB->update_record(enquetes::TABELA_ENQUETE, (object) [
                    'id' => $enqueteid,
                    'name' => $codigo,
                    'title' => \core_text::substr($codigo, 0, 80),
                    'timemodified' => $agora,
                ]);
                $rotinaid = (int) $existente->id;
                $DB->update_record(self::TABELA, (object) [
                    'id' => $rotinaid,
                    'cursoid' => $cursoid,
                    'dias' => json_encode($dias),
                    'timemodified' => $agora,
                    'usermodified' => $userid,
                ]);
                // Os registros são o snapshot do diário: a edição os regrava por inteiro.
                $DB->delete_records(self::TABELA_REGISTRO, ['rotinaid' => $rotinaid]);
            } else {
                if ($codigo === '') {
                    $codigo = self::proximo_codigo();
                }
                comum::garantir_codigo_unico(enquetes::TABELA_ENQUETE, $codigo);
                // Check-list da modalidade: snapshot com `cumprido: false`, marcado pelo
                // analista na Análise (o mesmo das demais modalidades, §11).
                $itenschecklist = $checklistid > 0
                    ? tarefas::normalizar_checklist(informes::itens_da_modalidade($checklistid))
                    : [];
                $enqueteid = (int) $DB->insert_record(enquetes::TABELA_ENQUETE, (object) [
                    'name' => $codigo,
                    'title' => \core_text::substr($codigo, 0, 80),
                    'tipoid' => $tipoid,
                    'modalidadeid' => $modalidadeid,
                    'informemodalidadeid' => $checklistid,
                    'checklist' => json_encode($itenschecklist, JSON_UNESCAPED_UNICODE),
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
                ]);
                $rotinaid = (int) $DB->insert_record(self::TABELA, (object) [
                    'enqueteid' => $enqueteid,
                    'tipoid' => $tipoid,
                    'cursoid' => $cursoid,
                    'dias' => json_encode($dias),
                    'timecreated' => $agora,
                    'timemodified' => $agora,
                    'usermodified' => $userid,
                ]);
            }
            foreach ($registros as $ordem => $registro) {
                $DB->insert_record(self::TABELA_REGISTRO, (object) ($registro + [
                    'rotinaid' => $rotinaid,
                    'sortorder' => $ordem,
                    'timecreated' => $agora,
                    'timemodified' => $agora,
                    'usermodified' => $userid,
                ]));
            }
            if (!$editando) {
                tarefas::copiar_para_enquete($tipoid, $enqueteid, $userid);
                caixas::entregar_etapa_inicial($enqueteid, $userid);
                tarefas::aplicar_acompanhamento($enqueteid, $acompanhamento, $userid);
            }
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
        return $enqueteid;
    }

    /**
     * Exclui o diário de rotina, os registros e o fluxo.
     *
     * @param int $enqueteid
     */
    public static function excluir(int $enqueteid): void {
        global $DB;
        self::rotina_do_registro($enqueteid);
        $transacao = $DB->start_delegated_transaction();
        try {
            // `enquetes::excluir()` limpa as tabelas da modalidade (remover_conteudo).
            enquetes::excluir('enquete', $enqueteid);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
    }

    /**
     * Apaga as tabelas próprias de uma enquete da modalidade (idempotente).
     *
     * @param int $enqueteid
     */
    public static function remover_conteudo(int $enqueteid): void {
        global $DB;
        foreach ($DB->get_fieldset_select(self::TABELA, 'id', 'enqueteid = ?', [$enqueteid]) as $rotinaid) {
            $DB->delete_records(self::TABELA_REGISTRO, ['rotinaid' => (int) $rotinaid]);
        }
        $DB->delete_records(self::TABELA, ['enqueteid' => $enqueteid]);
    }

    /**
     * Valida e normaliza os registros recebidos.
     *
     * @param mixed $lista
     * @param int $cursoid
     * @param int[] $turmaspermitidas turmas do curso visíveis para quem grava
     * @param int $diapadrao dia do registro sem data própria (o primeiro dia do diário)
     * @return array linhas prontas para `_rotina_registro`
     */
    private static function normalizar_registros($lista, int $cursoid, array $turmaspermitidas, int $diapadrao = 0): array {
        $lista = is_array($lista) ? array_values($lista) : [];
        if (!$lista) {
            throw new \moodle_exception('erro_rotina_sem_registros', 'local_gestaoacademica');
        }
        if (count($lista) > self::MAX_REGISTROS) {
            throw new \moodle_exception('erro_rotina_registros_limite', 'local_gestaoacademica', '', self::MAX_REGISTROS);
        }
        $legendas = [];
        foreach (self::legendas() as $legenda) {
            $legendas[$legenda['id']] = $legenda;
        }
        $opcoes = [];
        $saida = [];
        foreach ($lista as $indice => $item) {
            $numero = $indice + 1;
            if (!is_array($item)) {
                throw new \moodle_exception('erro_rotina_registro_invalido', 'local_gestaoacademica', '', $numero);
            }
            // O dia é do diário (matriz); `data` no registro só vem do CSV/payload antigo.
            $data = trim((string) ($item['data'] ?? '')) !== ''
                ? self::data_do_texto((string) $item['data'])
                : $diapadrao;
            if ($data <= 0) {
                // Sem data no registro e sem dias marcados: o que falta é o dia do diário.
                throw trim((string) ($item['data'] ?? '')) === ''
                    ? new \moodle_exception('erro_rotina_sem_dias', 'local_gestaoacademica')
                    : new \moodle_exception('erro_rotina_registro_data', 'local_gestaoacademica', '', $numero);
            }
            // A descrição do registro é opcional (na tela, no CSV e na gravação).
            $descricao = trim((string) ($item['descricao'] ?? ''));
            // Uma ou mais legendas de "Registros de rotina" (`legendaid` único ainda vale).
            $legendaids = array_key_exists('legendaids', $item)
                ? comum::ids_array($item['legendaids'])
                : comum::ids_array([(int) ($item['legendaid'] ?? 0)]);
            if (!$legendaids) {
                throw new \moodle_exception('erro_rotina_registro_legenda', 'local_gestaoacademica', '', $numero);
            }
            foreach ($legendaids as $id) {
                if (!isset($legendas[$id])) {
                    throw new \moodle_exception('erro_rotina_registro_legenda', 'local_gestaoacademica', '', $numero);
                }
            }
            $legendaid = $legendaids[0];
            $snapshot = array_map(static fn(int $id): array => [
                'id' => $id,
                'title' => \core_text::substr((string) $legendas[$id]['title'], 0, 80),
                'sigla' => \core_text::substr((string) $legendas[$id]['sigla'], 0, 32),
            ], $legendaids);
            $turmaid = (int) ($item['turmaid'] ?? 0);
            $subturmaids = comum::ids_array($item['subturmaids'] ?? []);
            $unidadeids = comum::ids_array($item['unidadeids'] ?? []);
            if ($turmaid > 0) {
                if (!in_array($turmaid, $turmaspermitidas, true)) {
                    throw new \moodle_exception('erro_rotina_registro_turma', 'local_gestaoacademica', '', $numero);
                }
                $opcoes[$turmaid] ??= self::opcoes_da_turma($cursoid, $turmaid);
                if (array_diff($subturmaids, array_column($opcoes[$turmaid]['subturmas'], 'id'))) {
                    throw new \moodle_exception('erro_rotina_registro_subturma', 'local_gestaoacademica', '', $numero);
                }
                if (array_diff($unidadeids, array_column($opcoes[$turmaid]['unidades'], 'id'))) {
                    throw new \moodle_exception('erro_rotina_registro_unidade', 'local_gestaoacademica', '', $numero);
                }
            } else if ($subturmaids || $unidadeids) {
                // Subturmas e unidades didáticas vêm da turma: sem ela não há de onde tirá-las.
                throw new \moodle_exception('erro_rotina_registro_sem_turma', 'local_gestaoacademica', '', $numero);
            }
            $saida[] = [
                'data' => $data,
                'descricao' => $descricao,
                'legendaid' => $legendaid,
                'legendatitle' => \core_text::substr((string) $legendas[$legendaid]['title'], 0, 80),
                'legendasigla' => \core_text::substr((string) $legendas[$legendaid]['sigla'], 0, 32),
                'legendaids' => json_encode($legendaids),
                'legendas' => json_encode($snapshot, JSON_UNESCAPED_UNICODE),
                'turmaid' => $turmaid,
                'subturmaids' => json_encode($subturmaids),
                'unidadeids' => json_encode($unidadeids),
            ];
        }
        return $saida;
    }

    /**
     * Registros de um diário, com os nomes da turma, das subturmas e das unidades.
     *
     * @param int $rotinaid
     * @return array
     */
    private static function registros_da_rotina(int $rotinaid): array {
        global $DB;
        $linhas = $DB->get_records(self::TABELA_REGISTRO, ['rotinaid' => $rotinaid], 'sortorder ASC, id ASC');
        $turmaids = [];
        $subturmaids = [];
        $unidadeids = [];
        foreach ($linhas as $linha) {
            if ((int) $linha->turmaid > 0) {
                $turmaids[] = (int) $linha->turmaid;
            }
            $subturmaids = array_merge($subturmaids, comum::ids_array($linha->subturmaids));
            $unidadeids = array_merge($unidadeids, comum::ids_array($linha->unidadeids));
        }
        $nomes = static function (string $tabela, array $ids) use ($DB): array {
            $ids = array_values(array_unique($ids));
            if (!$ids) {
                return [];
            }
            $saida = [];
            foreach ($DB->get_records_list($tabela, 'id', $ids, '', 'id, title') as $registro) {
                $saida[(int) $registro->id] = (string) $registro->title;
            }
            return $saida;
        };
        $turmas = $nomes(self::TABELA_TURMA, $turmaids);
        $subturmas = $nomes(self::TABELA_SUBTURMA, $subturmaids);
        $unidades = $nomes(diarios::TABELA_UNIDADE, $unidadeids);
        $lista = static function (array $ids, array $mapa): array {
            $saida = [];
            foreach ($ids as $id) {
                if (isset($mapa[$id])) {
                    $saida[] = ['id' => $id, 'nome' => $mapa[$id]];
                }
            }
            return $saida;
        };
        $saida = [];
        foreach ($linhas as $linha) {
            $ids = comum::ids_array($linha->subturmaids);
            $uids = comum::ids_array($linha->unidadeids);
            $saida[] = [
                'id' => (int) $linha->id,
                'data' => (int) $linha->data,
                // Dia no fuso do site, para o input date da edição.
                'datacalendario' => date('Y-m-d', (int) $linha->data),
                'descricao' => (string) ($linha->descricao ?? ''),
                'legendaid' => (int) $linha->legendaid,
                'legenda' => (string) $linha->legendatitle,
                'legendasigla' => (string) $linha->legendasigla,
                // Todas as legendas do registro (snapshot); o legado tem só a primeira.
                'legendaids' => array_column(self::legendas_do_registro($linha), 'id'),
                'legendas' => self::legendas_do_registro($linha),
                'turmaid' => (int) $linha->turmaid,
                'turma' => (string) ($turmas[(int) $linha->turmaid] ?? ''),
                'subturmaids' => $ids,
                'subturmas' => $lista($ids, $subturmas),
                'unidadeids' => $uids,
                'unidades' => $lista($uids, $unidades),
            ];
        }
        return $saida;
    }

    /**
     * Dias marcados na matriz: `aaaa-mm-dd` válidos, sem repetir e em ordem.
     *
     * @param mixed $lista
     * @return string[]
     */
    /**
     * Dias já usados por outro diário de rotina do mesmo curso acadêmico (um diário
     * de rotina por dia, em cada curso).
     *
     * @param int $cursoid
     * @param int $exceto enquete do diário em edição (0 = nenhum)
     * @return string[] dias aaaa-mm-dd, em ordem
     */
    public static function dias_ocupados(int $cursoid, int $exceto = 0): array {
        global $DB;
        $dias = [];
        foreach ($DB->get_records(self::TABELA, ['cursoid' => $cursoid], '', 'id, enqueteid, dias') as $rotina) {
            if ((int) $rotina->enqueteid === $exceto) {
                continue;
            }
            foreach (self::dias_gravados($rotina->dias ?? '') as $dia) {
                $dias[$dia] = true;
            }
        }
        $dias = array_keys($dias);
        sort($dias);
        return $dias;
    }

    private static function normalizar_dias($lista): array {
        $saida = [];
        foreach (is_array($lista) ? $lista : [] as $texto) {
            $texto = trim((string) $texto);
            $data = self::data_do_texto($texto);
            if ($data <= 0) {
                throw new \moodle_exception('erro_rotina_dia_invalido', 'local_gestaoacademica', '', $texto);
            }
            $saida[date('Y-m-d', $data)] = true;
        }
        $saida = array_keys($saida);
        sort($saida);
        if (count($saida) > self::MAX_DIAS) {
            throw new \moodle_exception('erro_rotina_dias_limite', 'local_gestaoacademica', '', self::MAX_DIAS);
        }
        return $saida;
    }

    /**
     * Dias gravados do diário (`aaaa-mm-dd`).
     *
     * @param string|null $json
     * @return string[]
     */
    private static function dias_gravados(?string $json): array {
        $lista = json_decode((string) $json, true);
        return is_array($lista)
            ? array_values(array_filter(array_map('strval', $lista), static fn(string $dia): bool =>
                (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $dia)))
            : [];
    }

    /**
     * Legendas do registro pelo snapshot; o registro anterior às várias
     * legendas cai na legenda única.
     *
     * @param \stdClass $linha
     * @return array<int, array{id: int, title: string, sigla: string}>
     */
    private static function legendas_do_registro(\stdClass $linha): array {
        $lista = json_decode((string) ($linha->legendas ?? ''), true);
        if (is_array($lista) && $lista) {
            return array_values(array_map(static fn($item): array => [
                'id' => (int) ($item['id'] ?? 0),
                'title' => (string) ($item['title'] ?? ''),
                'sigla' => (string) ($item['sigla'] ?? ''),
            ], array_filter($lista, 'is_array')));
        }
        return (int) $linha->legendaid > 0
            ? [['id' => (int) $linha->legendaid, 'title' => (string) $linha->legendatitle, 'sigla' => (string) $linha->legendasigla]]
            : [];
    }

    /**
     * Converte `aaaa-mm-dd` (ou `dd/mm/aaaa`) no dia à meia-noite, no fuso do site.
     *
     * @param string $texto
     * @return int 0 quando inválida
     */
    private static function data_do_texto(string $texto): int {
        $texto = trim($texto);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $texto, $m)) {
            [$ano, $mes, $dia] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else if (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $texto, $m)) {
            [$dia, $mes, $ano] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            return 0;
        }
        if (!checkdate($mes, $dia, $ano)) {
            return 0;
        }
        return make_timestamp($ano, $mes, $dia, 0, 0, 0);
    }

    /**
     * Texto em minúsculas, sem acento e com espaço no lugar de `_`, para comparar títulos.
     *
     * @param string $texto
     * @return string
     */
    private static function normalizar(string $texto): string {
        $texto = \core_text::strtolower(str_replace('_', ' ', trim($texto)));
        $texto = \core_text::specialtoascii($texto);
        return preg_replace('/\s+/', ' ', $texto);
    }

    /**
     * Linha do diário de rotina de uma enquete (recusa outra modalidade).
     *
     * @param int $enqueteid
     * @return \stdClass
     */
    private static function rotina_do_registro(int $enqueteid): \stdClass {
        global $DB;
        $rotina = $DB->get_record(self::TABELA, ['enqueteid' => $enqueteid]);
        if (!$rotina) {
            throw new \moodle_exception('erro_rotina_invalida', 'local_gestaoacademica');
        }
        return $rotina;
    }
}
