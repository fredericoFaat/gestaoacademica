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

/**
 * Diário de instrução: modalidade própria, com tabelas próprias (AGENTS.md §11).
 *
 * O diário **não é uma lista de presença**: tem modalidade `diario` em
 * `_enquete.modalidade` e guarda o conteúdo em `_diario`, `_diario_evento`,
 * `_diario_aluno` e `_diario_fato` — sem presença P/A e sem o estudante
 * responsável pela primeira tarefa. O fluxo é o da modalidade de fluxo
 * escolhida (tipo), como nas demais modalidades.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class diarios {
    /** Modalidade do diário em `_enquete.modalidade` e em `_fluxo_tipo.modalidades`. */
    public const MODALIDADE = 'diario';

    /** Tabela do diário. */
    public const TABELA = 'local_gestaoacademica_diario';
    /** Tabela dos eventos escolhidos no calendário. */
    public const TABELA_EVENTO = 'local_gestaoacademica_diario_evento';
    /** Tabela dos estudantes, da observação e dos fatos marcados. */
    public const TABELA_ALUNO = 'local_gestaoacademica_diario_aluno';
    /** Tabela dos fatos observados do diário. */
    public const TABELA_FATO = 'local_gestaoacademica_diario_fato';

    /** Tabela das ementas (o conteúdo aponta para a ementa, não para a unidade). */
    public const TABELA_EMENTA = 'local_gestaoacademica_unidade_curricular_ementa';
    /** Tabela dos conteúdos curriculares. */
    public const TABELA_ELEMENTO = 'local_gestaoacademica_unidade_curricular_elemento';
    /** Tabela das unidades didáticas (nome exibido ao lado do conteúdo). */
    public const TABELA_UNIDADE = 'local_gestaoacademica_unidade_curricular';

    /** Prefixo do código do diário. */
    public const PREFIXO = 'Diário_de_instrução_';

    /**
     * Cursos do Moodle que podem receber um diário.
     *
     * @return array [{id, fullname, shortname}]
     */
    public static function cursos(): array {
        global $DB;
        $saida = [];
        foreach (
            $DB->get_records_select(
                'course',
                'id > 1 AND visible = 1',
                null,
                'fullname ASC',
                'id, fullname, shortname'
            ) as $curso
        ) {
            $saida[] = [
                'id' => (int) $curso->id,
                'fullname' => (string) $curso->fullname,
                'shortname' => (string) $curso->shortname,
            ];
        }
        return $saida;
    }

    /**
     * Modalidades de fluxo oferecidas no formulário: só as marcadas para o diário.
     *
     * @return array
     */
    public static function tipos_fluxo(): array {
        return enquetes::listar_tipos(self::MODALIDADE);
    }

    /**
     * Estudantes do curso do Moodle (os mesmos da lista de presença).
     *
     * @param int $cursoid
     * @return array
     */
    public static function estudantes(int $cursoid): array {
        return listas_presenca::estudantes_do_curso($cursoid);
    }

    /**
     * Próximo código do diário (Diário_de_instrução_ + 4 números).
     *
     * @return string
     */
    public static function proximo_codigo(): string {
        return comum::proximo_codigo(enquetes::TABELA_ENQUETE, self::PREFIXO);
    }

    /**
     * Título automático do diário de instrução (§6).
     *
     * Formato: `<sigla do projeto pedagógico>_<título da unidade didática>_<data
     * do evento>_<título do evento>_` + 4 números crescentes, começando em 0000.
     * O diário não escolhe projeto: ele vem do curso do Moodle dos eventos, pelo
     * vínculo do curso (`_curso_vinculo.courseids` → `projetoid`). Sem curso, sem
     * vínculo ou sem evento (tela recém-aberta), cai no prefixo interno
     * `Diário_de_instrução_` de sempre.
     *
     * @param int $cursoid curso do Moodle dos eventos escolhidos
     * @param int[] $eventoids eventos escolhidos no calendário
     * @return string
     */
    public static function proximo_titulo(int $cursoid = 0, array $eventoids = []): string {
        global $DB;

        $projetoid = 0;
        if ($cursoid > 0) {
            // O curso do Moodle aparece só no vínculo do **currículo**
            // (`_curriculo_vinculo.courseids`); dele sai o currículo e, no vínculo do
            // curso acadêmico (`_curso_vinculo`), o projeto pedagógico. As duas
            // listas são JSON e a comparação é em PHP (§16).
            $curriculoids = [];
            foreach (
                $DB->get_records(
                    curriculos::TABELA_VINCULO,
                    null,
                    'id ASC',
                    'id, curriculoid, courseids'
                ) as $vinculo
            ) {
                if (in_array($cursoid, comum::ids_array($vinculo->courseids), true)) {
                    $curriculoids[(int) $vinculo->curriculoid] = true;
                }
            }
            foreach (
                $DB->get_records(
                    cursos::TABELA_VINCULO,
                    null,
                    'id ASC',
                    'id, projetoid, curriculoid'
                ) as $vinculo
            ) {
                if (
                    (int) $vinculo->projetoid > 0
                    && isset($curriculoids[(int) $vinculo->curriculoid])
                ) {
                    $projetoid = (int) $vinculo->projetoid;
                    break;
                }
            }
        }
        $titulo = $projetoid > 0
            ? listas_presenca::titulo_automatico($projetoid, $eventoids, self::MODALIDADE)
            : '';
        return $titulo !== '' ? $titulo : self::proximo_codigo();
    }

    /**
     * Conteúdos curriculares das unidades didáticas dos eventos escolhidos.
     *
     * A unidade não aponta para o conteúdo: o conteúdo aponta para as ementas
     * (`ementaids`) e a ementa aponta para as unidades
     * (`unidadecurricularids`). A cadeia é resolvida em PHP, como no histórico
     * discente — não existe consulta por unidade no schema.
     *
     * Com `$userid`, só entram as unidades com aviso do usuário como
     * docente em vigor (o que o formulário oferece); sem ele, entram todas — é o
     * caso do CSV, cuja autorização é a gravação.
     *
     * @param int[] $eventoids eventos da programação escolhidos
     * @param int $userid 0 = sem filtro de designação
     * @return array [{id, nome, codigo, unidadeid, unidadenome}]
     */
    public static function conteudos(array $eventoids, int $userid = 0, array $ementaids = []): array {
        $unidadeids = self::unidades_dos_eventos($eventoids, $userid);
        if (!$unidadeids) {
            return [];
        }
        return self::conteudos_das_unidades(array_values($unidadeids), $ementaids);
    }

    /**
     * Ementas das unidades didáticas dos eventos escolhidos.
     *
     * A primeira escolha do diário: escolhidas as ementas, os conteúdos
     * curriculares oferecidos são só os delas.
     *
     * @param int[] $eventoids eventos da programação escolhidos
     * @param int $userid 0 = sem filtro de designação
     * @return array [{id, nome, codigo}]
     */
    public static function ementas(array $eventoids, int $userid = 0): array {
        global $DB;

        $unidadeids = self::unidades_dos_eventos($eventoids, $userid);
        if (!$unidadeids) {
            return [];
        }
        $saida = [];
        foreach (
            $DB->get_records(
                self::TABELA_EMENTA,
                null,
                'title ASC, id ASC',
                'id, title, unidadecurricularids'
            ) as $ementa
        ) {
            $unidades = comum::ids_array($ementa->unidadecurricularids);
            if (!array_intersect($unidades, array_keys($unidadeids))) {
                continue;
            }
            $saida[] = [
                'id' => (int) $ementa->id,
                'nome' => (string) $ementa->title,
                'codigo' => (string) $ementa->title,
            ];
        }
        return $saida;
    }

    /**
     * Unidades didáticas dos eventos escolhidos (com designação, quando pedida).
     *
     * @param int[] $eventoids
     * @param int $userid 0 = sem filtro de designação
     * @return array<int, int> id => id
     */
    private static function unidades_dos_eventos(array $eventoids, int $userid = 0): array {
        global $DB;

        $ids = comum::ids_array($eventoids);
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'cev');
        $unidadeids = [];
        $sql = "SELECT id, unidadeids FROM {" . programacao::TABELA_EVENTO . "} WHERE id $insql";
        foreach ($DB->get_records_sql($sql, $params) as $evento) {
            foreach (comum::ids_array(json_decode((string) $evento->unidadeids, true)) as $unidadeid) {
                $unidadeids[$unidadeid] = $unidadeid;
            }
        }
        if ($userid > 0) {
            $docencia = array_flip(docencias::unidades_em_vigor($userid));
            $unidadeids = array_intersect_key($unidadeids, $docencia);
        }
        return $unidadeids;
    }

    /**
     * Diários cadastrados, do mais recente para o mais antigo.
     *
     * @return array
     */
    public static function listar(): array {
        global $DB;
        $sql = "SELECT e.id, e.title, e.arquivadaem, e.timecreated, e.tipoid,
                       t.title AS tiponome, d.cursoid, c.fullname AS cursonome,
                       (SELECT COUNT(1) FROM {" . self::TABELA_ALUNO . "} a
                         WHERE a.diarioid = d.id) AS estudantes
                  FROM {" . enquetes::TABELA_ENQUETE . "} e
                  JOIN {" . self::TABELA . "} d ON d.enqueteid = e.id
             LEFT JOIN {" . enquetes::TABELA_TIPO . "} t ON t.id = e.tipoid
             LEFT JOIN {course} c ON c.id = d.cursoid
                 WHERE e.modalidade = :modalidade
              ORDER BY e.timecreated DESC, e.id DESC";
        $registros = $DB->get_records_sql($sql, ['modalidade' => self::MODALIDADE]);
        if (!$registros) {
            return [];
        }
        $ids = array_map(static fn($registro): int => (int) $registro->id, $registros);
        $fluxos = tarefas::fluxo_por_enquetes($ids);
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
                'estudantes' => (int) $registro->estudantes,
                'arquivado' => (int) $registro->arquivadaem > 0,
                'timecreated' => (int) $registro->timecreated,
                'etapaatual' => $fluxos[$enqueteid]['atual'] ?? null,
            ];
        }
        return $saida;
    }

    /**
     * Detalhe do diário: fatos observados, eventos, estudantes e fluxo.
     *
     * @param int $enqueteid
     * @return array
     */
    public static function detalhar(int $enqueteid): array {
        global $DB;
        $diario = self::diario_do_registro($enqueteid);
        $enquete = $DB->get_record(enquetes::TABELA_ENQUETE, ['id' => $enqueteid], '*', MUST_EXIST);

        $fatos = [];
        foreach ($DB->get_records(self::TABELA_FATO, ['diarioid' => (int) $diario->id], 'id ASC') as $fato) {
            $fatos[] = [
                'id' => (int) $fato->id,
                'legendaid' => (int) $fato->legendaid,
                'name' => (string) $fato->name,
                'sigla' => (string) $fato->sigla,
                'title' => (string) $fato->title,
            ];
        }

        $alunos = [];
        $sql = "SELECT a.id, a.userid, a.observacao, a.fatolegendaids,
                       " . $DB->sql_fullname('u.firstname', 'u.lastname') . " AS nome, u.email
                  FROM {" . self::TABELA_ALUNO . "} a
                  JOIN {user} u ON u.id = a.userid
                 WHERE a.diarioid = :diarioid
              ORDER BY u.lastname ASC, u.firstname ASC";
        foreach ($DB->get_records_sql($sql, ['diarioid' => (int) $diario->id]) as $aluno) {
            $alunos[] = [
                'id' => (int) $aluno->id,
                'userid' => (int) $aluno->userid,
                'nome' => (string) $aluno->nome,
                'email' => (string) $aluno->email,
                'observacao' => (string) ($aluno->observacao ?? ''),
                'fatolegendaids' => comum::ids_array($aluno->fatolegendaids ?? '[]'),
            ];
        }

        $etapas = [];
        $etapaatual = null;
        foreach (tarefas::listar_etapas($enqueteid) as $etapa) {
            $etapas[] = $etapa;
            if ($etapaatual === null && $etapa['situacao'] === tarefas::PENDENTE) {
                $etapaatual = $etapa;
            }
        }

        return [
            'id' => $enqueteid,
            'title' => (string) $enquete->title,
            // Modalidade de diário de instrução escolhida na criação (0 = diário antigo).
            'modalidadeid' => (int) ($enquete->modalidadeid ?? 0),
            'modalidadenome' => (int) ($enquete->modalidadeid ?? 0) > 0
                ? (string) ($DB->get_field(diario_modalidades::TABELA_MODALIDADE, 'title',
                    ['id' => (int) $enquete->modalidadeid]) ?: '')
                : '',
            'tipoid' => (int) $diario->tipoid,
            'tiponome' => (string) ($DB->get_field(
                enquetes::TABELA_TIPO,
                'title',
                ['id' => (int) $diario->tipoid]
            ) ?: ''),
            'cursoid' => (int) $diario->cursoid,
            'cursonome' => (string) ($DB->get_field(
                'course',
                'fullname',
                ['id' => (int) $diario->cursoid]
            ) ?: ''),
            'fatos' => $fatos,
            // Ementas e conteúdos curriculares registrados no diário (snapshot de ids).
            'ementas' => self::ementas_por_ids(comum::ids_array($diario->ementaids ?? '[]')),
            'conteudos' => self::conteudos_por_ids(comum::ids_array($diario->conteudoids ?? '[]')),
            'metodologias' => self::metodologias_por_ids(comum::ids_array($diario->metodologiaids ?? '[]')),
            'eventos' => self::eventos_do_diario((int) $diario->id),
            'alunos' => $alunos,
            'etapas' => $etapas,
            'etapaatual' => $etapaatual,
            'arquivadaem' => (int) $enquete->arquivadaem,
            'timecreated' => (int) $enquete->timecreated,
        ];
    }

    /**
     * Grava o diário, os fatos, os eventos e as observações e entrega a primeira tarefa.
     *
     * @param array $dados tipoid, legendaids, cursoid, eventos e alunos
     * @param int $userid
     * @return int id em `_enquete`
     */
    public static function salvar(array $dados, int $userid): int {
        global $DB;
        // Edição (Cadastrados): atualiza o diário existente. O fluxo já copiado é
        // snapshot, então a modalidade de fluxo não muda e as etapas, a caixa e os
        // pareceres continuam os da criação.
        $enqueteid = (int) ($dados['id'] ?? 0);
        $editando = $enqueteid > 0;
        $diarioexistente = null;
        // Modalidade de diário de instrução e check-list herdada: só no registro novo
        // (a edição preserva o que foi copiado no encaminhamento).
        $modalidadeid = 0;
        $checklistid = 0;
        // Edição não muda o acompanhamento: ele foi decidido no encaminhamento.
        $acompanhamento = ['semfluxo' => 0, 'acompanhanteid' => 0];
        if ($editando) {
            $diarioexistente = self::diario_do_registro($enqueteid);
            $tipoid = (int) $diarioexistente->tipoid;
        } else {
            // A **modalidade de diário de instrução** escolhida define a modalidade de
            // fluxo e a check-list (como o diário de rotina, §11): o tipo do cliente é
            // ignorado. Sem modalidade — o CSV, que traz `tipocodigo` — o tipo vem do
            // payload, sem check-list.
            $modalidadeid = (int) ($dados['modalidadeid'] ?? 0);
            if ($modalidadeid > 0) {
                $modalidade = $DB->get_record(diario_modalidades::TABELA_MODALIDADE, ['id' => $modalidadeid]);
                if (!$modalidade || !empty($modalidade->arquivado)) {
                    throw new \moodle_exception('erro_modalidade_diario_invalida', 'local_gestaoacademica');
                }
                // A lista recortada na tela não protege o payload: revalida o perfil.
                if (!comum::perfil_alcanca(comum::perfis_gravados($modalidade->perfis ?? ''), $userid)) {
                    throw new \moodle_exception('erro_modalidade_diario_fora_do_perfil', 'local_gestaoacademica');
                }
                $tipoid = (int) $modalidade->tipoid;
                $checklistid = diario_modalidades::checklist_da_modalidade($modalidadeid);
            } else {
                $tipoid = (int) ($dados['tipoid'] ?? 0);
            }
            if ($tipoid <= 0) {
                throw new \moodle_exception('erro_diario_tipo_fluxo_obrigatorio', 'local_gestaoacademica');
            }
            if (!enquetes::tipo_atende($tipoid, self::MODALIDADE)) {
                throw new \moodle_exception('erro_diario_tipo_fluxo_invalido', 'local_gestaoacademica');
            }
            // "Fora do fluxo" (§11) é só do formulário: aqui o fluxo é sempre o normal.
            $acompanhamento = tarefas::acompanhamento($tipoid, self::MODALIDADE, $dados, $userid);
        }

        $legendaids = comum::ids_array($dados['legendaids'] ?? []);
        if (!$legendaids) {
            throw new \moodle_exception('erro_diario_sem_fato', 'local_gestaoacademica');
        }
        // Só as legendas da categoria Fatos observados viram fato do diário.
        $legendasvalidas = array_column(legendas::listar(legendas::SERVICO_DIARIO), 'id');
        if (array_diff($legendaids, $legendasvalidas)) {
            throw new \moodle_exception('erro_diario_fato_invalido', 'local_gestaoacademica');
        }
        // Legendas escolhidas: o snapshot do diário (`_diario_fato`) guarda o título e a
        // sigla de cada uma. Sem esta leitura o laço da gravação percorria uma variável
        // inexistente e o diário ficava sem fatos — o modal de Análise não mostrava os
        // fatos nem as siglas, nem os de cada discente.
        $legendas = $DB->get_records_list(legendas::TABELA_LEGENDA, 'id', $legendaids, 'title ASC, id ASC',
            'id, title, sigla');

        $cursoid = (int) ($dados['cursoid'] ?? 0);
        if ($cursoid <= 0) {
            throw new \moodle_exception('erro_diario_curso_obrigatorio', 'local_gestaoacademica');
        }
        if (!$DB->record_exists('course', ['id' => $cursoid])) {
            throw new \moodle_exception('erro_diario_curso_invalido', 'local_gestaoacademica');
        }
        $eventoids = comum::ids_array($dados['eventos'] ?? []);
        if (!$eventoids) {
            throw new \moodle_exception('erro_diario_eventos', 'local_gestaoacademica');
        }
        $eventos = self::eventos_validos($eventoids, $cursoid);
        // Vários eventos (de agendas diferentes) formam **um** encontro: mesmo dia,
        // mesmo início e término e ao menos uma unidade didática em comum — a
        // mesma regra da lista de presença (`listas_presenca::salvar_lista()`).
        $encontro = null;
        $unidadescomuns = null;
        foreach ($eventos as $evento) {
            $chave = date('Y-m-d', (int) $evento['data']) . '|' . $evento['starttime'] . '|' . $evento['endtime'];
            $unidadescomuns = $unidadescomuns === null
                ? $evento['unidadeids']
                : array_values(array_intersect($unidadescomuns, $evento['unidadeids']));
            if (($encontro !== null && $encontro !== $chave) || !$unidadescomuns) {
                throw new \moodle_exception('erro_diario_eventos_incompativeis', 'local_gestaoacademica');
            }
            $encontro = $chave;
        }
        // Designação em vigor: o calendário é filtro de tela, não autorização.
        // Na edição o escopo acadêmico já foi validado na criação; exigir a
        // designação do editor impediria a gestão de corrigir o registro.
        if (!$editando) {
            $unidadesdocente = docencias::unidades_em_vigor($userid);
            foreach ($eventos as $evento) {
                $unidadesdesignadas = array_values(array_intersect($evento['unidadeids'], $unidadesdocente));
                if (!$unidadesdesignadas) {
                    throw new \moodle_exception('erro_diario_sem_docencia', 'local_gestaoacademica');
                }
                // O diário exige também o papel de docente no curso do Moodle da
                // unidade didática: a designação sozinha não caracteriza quem leciona
                // no curso vinculado a ela.
                if (!listas_presenca::unidades_com_papel_docente($unidadesdesignadas, $userid)) {
                    throw new \moodle_exception('erro_diario_sem_papel_docente', 'local_gestaoacademica');
                }
            }
        }

        // Ementas: opcionais — quando vêm, precisam ser das unidades didáticas dos
        // eventos escolhidos.
        $ementaids = comum::ids_array($dados['ementaids'] ?? []);
        $ementaspermitidas = [];
        foreach (self::ementas($eventoids, $editando ? 0 : $userid) as $ementa) {
            $ementaspermitidas[(int) $ementa['id']] = true;
        }
        foreach ($ementaids as $ementaid) {
            if (!isset($ementaspermitidas[$ementaid])) {
                throw new \moodle_exception('erro_diario_ementa_invalida', 'local_gestaoacademica');
            }
        }

        // Conteúdos curriculares: só os das ementas escolhidas, com designação em vigor.
        // Sem ementa não há conteúdo: `conteudos()` com a lista vazia devolveria
        // todos os das unidades, e o conteúdo deixaria de vir da ementa.
        $conteudoids = comum::ids_array($dados['conteudoids'] ?? []);
        if ($conteudoids && !$ementaids) {
            throw new \moodle_exception('erro_diario_conteudo_invalido', 'local_gestaoacademica');
        }
        if ($conteudoids) {
            $permitidos = [];
            foreach (self::conteudos($eventoids, $editando ? 0 : $userid, $ementaids) as $conteudo) {
                $permitidos[(int) $conteudo['id']] = true;
            }
            foreach ($conteudoids as $conteudoid) {
                if (!isset($permitidos[$conteudoid])) {
                    throw new \moodle_exception('erro_diario_conteudo_invalido', 'local_gestaoacademica');
                }
            }
        }

        // Metodologias didáticas usadas na aula: multiseleção opcional do cadastro.
        $metodologiaids = comum::ids_array($dados['metodologiaids'] ?? []);
        if ($metodologiaids) {
            comum::validar_ids(
                $metodologiaids,
                metodologias::TABELA,
                'erro_diario_metodologia_invalida'
            );
        }

        $estudantes = self::estudantes($cursoid);
        if (!$estudantes) {
            throw new \moodle_exception('erro_diario_sem_estudantes', 'local_gestaoacademica');
        }
        $porid = [];
        foreach ($estudantes as $estudante) {
            $porid[(int) $estudante['id']] = $estudante;
        }
        $recebidos = [];
        foreach ((array) ($dados['alunos'] ?? []) as $aluno) {
            $alunoid = (int) ($aluno['userid'] ?? 0);
            if (!isset($porid[$alunoid])) {
                throw new \moodle_exception('erro_diario_estudante_invalido', 'local_gestaoacademica');
            }
            $fatos = comum::ids_array($aluno['fatolegendaids'] ?? []);
            foreach ($fatos as $fato) {
                if (!in_array($fato, $legendaids, true)) {
                    throw new \moodle_exception('erro_diario_fato_invalido', 'local_gestaoacademica');
                }
            }
            // Observação e fatos são opcionais em cada estudante.
            $recebidos[$alunoid] = [
                'observacao' => trim((string) ($aluno['observacao'] ?? '')),
                'fatolegendaids' => $fatos,
            ];
        }
        foreach (array_keys($porid) as $alunoid) {
            if (!isset($recebidos[$alunoid])) {
                throw new \moodle_exception('erro_diario_estudante_incompleto', 'local_gestaoacademica');
            }
        }

        $agora = time();
        $transacao = $DB->start_delegated_transaction();
        try {
            if ($editando) {
                $codigo = trim((string) ($dados['title'] ?? ''));
                if ($codigo === '') {
                    $codigo = (string) $DB->get_field(
                        enquetes::TABELA_ENQUETE,
                        'title',
                        ['id' => $enqueteid],
                        MUST_EXIST
                    );
                }
                comum::garantir_codigo_unico(enquetes::TABELA_ENQUETE, $codigo, $enqueteid);
                $DB->update_record(enquetes::TABELA_ENQUETE, (object) [
                    'id' => $enqueteid,
                    'name' => $codigo,
                    'title' => $codigo,
                    'timemodified' => $agora,
                    'usermodified' => $userid,
                ]);

                $diarioid = (int) $diarioexistente->id;
                $DB->update_record(self::TABELA, (object) [
                    'id' => $diarioid,
                    'cursoid' => $cursoid,
                    'ementaids' => json_encode($ementaids),
                    'conteudoids' => json_encode($conteudoids),
                    'metodologiaids' => json_encode($metodologiaids),
                    'timemodified' => $agora,
                    'usermodified' => $userid,
                ]);

                // Fatos, eventos e alunos são o snapshot do registro: a edição os
                // regrava por inteiro, como o snapshot da modalidade de fluxo é
                // preservado.
                $DB->delete_records(self::TABELA_FATO, ['diarioid' => $diarioid]);
                $DB->delete_records(self::TABELA_EVENTO, ['diarioid' => $diarioid]);
                $DB->delete_records(self::TABELA_ALUNO, ['diarioid' => $diarioid]);
            } else {
                $codigo = trim((string) ($dados['title'] ?? ''));
                if ($codigo === '') {
                    // Sugestão do formato `<sigla>_<unidade>_<data>_<evento>_0000`; o
                    // valor editado na confirmação continua prevalecendo.
                    $codigo = self::proximo_titulo($cursoid, $eventoids);
                }
                comum::garantir_codigo_unico(enquetes::TABELA_ENQUETE, $codigo);
                // Check-list da modalidade: snapshot com `cumprido: false`, marcado pelo
                // analista na Análise (o mesmo das demais modalidades, §11).
                $itenschecklist = $checklistid > 0
                    ? tarefas::normalizar_checklist(informes::itens_da_modalidade($checklistid))
                    : [];
                $enqueteid = (int) $DB->insert_record(enquetes::TABELA_ENQUETE, (object) [
                    'name' => $codigo,
                    'title' => $codigo,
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

                $diarioid = (int) $DB->insert_record(self::TABELA, (object) [
                    'enqueteid' => $enqueteid,
                    'tipoid' => $tipoid,
                    'cursoid' => $cursoid,
                    'ementaids' => json_encode($ementaids),
                    'conteudoids' => json_encode($conteudoids),
                    'metodologiaids' => json_encode($metodologiaids),
                    'timecreated' => $agora,
                    'timemodified' => $agora,
                    'usermodified' => $userid,
                ]);
            }

            foreach ($legendas as $legenda) {
                $DB->insert_record(self::TABELA_FATO, (object) [
                    'diarioid' => $diarioid,
                    'legendaid' => (int) $legenda->id,
                    'name' => \core_text::substr((string) $legenda->title, 0, 255),
                    'sigla' => \core_text::substr((string) ($legenda->sigla ?? ''), 0, 32),
                    'title' => \core_text::substr((string) $legenda->title, 0, 32),
                    'timecreated' => $agora,
                    'timemodified' => $agora,
                    'usermodified' => $userid,
                ]);
            }

            $ordem = 0;
            foreach ($eventos as $evento) {
                $DB->insert_record(self::TABELA_EVENTO, (object) [
                    'diarioid' => $diarioid,
                    'eventoid' => $evento['id'],
                    'data' => $evento['data'],
                    'name' => $evento['name'],
                    'starttime' => $evento['starttime'],
                    'endtime' => $evento['endtime'],
                    'unidadeids' => json_encode($evento['unidadeids']),
                    'courseids' => json_encode($evento['courseids']),
                    'sortorder' => $ordem++,
                    'timecreated' => $agora,
                    'timemodified' => $agora,
                ]);
            }

            foreach ($recebidos as $alunoid => $aluno) {
                $DB->insert_record(self::TABELA_ALUNO, (object) [
                    'diarioid' => $diarioid,
                    'userid' => $alunoid,
                    'observacao' => $aluno['observacao'],
                    'fatolegendaids' => json_encode($aluno['fatolegendaids']),
                    'timecreated' => $agora,
                    'timemodified' => $agora,
                    'usermodified' => $userid,
                ]);
            }

            if (!$editando) {
                tarefas::copiar_para_enquete($tipoid, $enqueteid, $userid);
                // A primeira tarefa continua com o responsável do tipo: o diário não
                // tem estudante responsável pelos motivos.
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
     * Exclui o diário, os fatos, os eventos, os estudantes e o fluxo.
     *
     * @param int $enqueteid
     */
    public static function excluir(int $enqueteid): void {
        global $DB;
        $diario = self::diario_do_registro($enqueteid);
        $transacao = $DB->start_delegated_transaction();
        try {
            $DB->delete_records(self::TABELA_FATO, ['diarioid' => (int) $diario->id]);
            $DB->delete_records(self::TABELA_EVENTO, ['diarioid' => (int) $diario->id]);
            $DB->delete_records(self::TABELA_ALUNO, ['diarioid' => (int) $diario->id]);
            $DB->delete_records(self::TABELA, ['id' => (int) $diario->id]);
            enquetes::excluir('enquete', $enqueteid);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
    }

    /**
     * Resultado do diário para Análise, Arquivo, Relatório e detalhe somente leitura.
     *
     * Mantém a forma da lista de presença (`lista`, `eventos`, `alunos`) para as
     * telas de fluxo mostrarem o diário sem presença P/A, com a observação e os
     * fatos observados de cada estudante.
     *
     * @param int $enqueteid
     * @return array
     */
    /**
     * Assinatura do diário: a **primeira etapa** do fluxo (responsável, parecer e
     * data de conclusão).
     *
     * O diário não tem etapa de docente designado como a lista de presença: quem
     * assina é o responsável pela primeira tarefa da modalidade de fluxo.
     *
     * @param int $enqueteid
     * @return array
     */
    private static function assinatura(int $enqueteid): array {
        global $DB;
        $etapas = $DB->get_records(
            tarefas::TABELA_ETAPA,
            ['enqueteid' => $enqueteid],
            'ordem ASC, id ASC',
            'id, userid, situacao, timeconcluida'
        );
        $etapa = $etapas ? reset($etapas) : null;
        $parecer = $etapa ? $DB->get_record(
            'local_gestaoacademica_parecer',
            ['enqueteid' => $enqueteid, 'etapaid' => (int) $etapa->id],
            'parecer, timemodified'
        ) : null;
        $userid = (int) ($etapa->userid ?? 0);
        $nomes = $userid > 0 ? usuarios::nomes_por_ids([$userid]) : [];
        return [
            'docenteid' => $userid,
            'docentenome' => (string) ($nomes[$userid] ?? ''),
            'parecer' => $parecer ? (string) $parecer->parecer : '',
            'data' => $etapa && (string) $etapa->situacao === 'concluida'
                ? (int) $etapa->timeconcluida : 0,
        ];
    }

    /**
     * Resultado do diário para as telas de fluxo (Análise, Arquivo, Caixa e Relatório).
     *
     * @param int $enqueteid id da _enquete do diário
     * @return array
     */
    public static function resultado(int $enqueteid): array {
        global $DB;
        $diario = $DB->get_record(self::TABELA, ['enqueteid' => $enqueteid]);
        if (!$diario) {
            return ['lista' => null, 'eventos' => [], 'alunos' => [], 'diario' => true];
        }
        $detalhe = self::detalhar($enqueteid);
        $fatosporlegenda = [];
        foreach ($detalhe['fatos'] as $fato) {
            $fatosporlegenda[(int) $fato['legendaid']] = $fato;
        }
        $alunos = [];
        foreach ($detalhe['alunos'] as $aluno) {
            $nomes = [];
            $siglas = [];
            foreach ($aluno['fatolegendaids'] as $legendaid) {
                if (!isset($fatosporlegenda[$legendaid])) {
                    continue;
                }
                $nomes[] = (string) $fatosporlegenda[$legendaid]['name'];
                $siglas[] = (string) ($fatosporlegenda[$legendaid]['sigla'] ?? '');
            }
            $alunos[] = $aluno + [
                'presenca' => '',
                'motivo' => '',
                'motivosigla' => '',
                'fatos' => $nomes,
                'fatosiglas' => $siglas,
            ];
        }
        return [
            'lista' => [
                'tempo_limite' => 0,
                'projetonome' => '',
                'projetocode' => '',
                'cursonome' => $detalhe['cursonome'],
                'observacoes' => '',
                'diario' => true,
                'fatos' => $detalhe['fatos'],
                'ementas' => $detalhe['ementas'],
                'conteudos' => $detalhe['conteudos'],
                'metodologias' => $detalhe['metodologias'],
                // Quem assina o diário: o responsável pela primeira etapa do fluxo.
                'assinatura' => self::assinatura($enqueteid),
            ],
            'eventos' => $detalhe['eventos'],
            'alunos' => $alunos,
        ];
    }

    /**
     * Conteúdos curriculares de um conjunto de unidades didáticas.
     *
     * Resolve a cadeia unidade ← ementa ← conteúdo em duas consultas, porque as
     * duas colunas são JSON de texto. Cada conteúdo entra uma vez, com a
     * primeira unidade da lista em que aparece.
     *
     * @param int[] $unidadeids
     * @param int[] $ementaids quando informado, só os conteúdos dessas ementas
     * @return array [{id, nome, codigo, unidadeid, unidadenome}]
     */
    private static function conteudos_das_unidades(array $unidadeids, array $ementaids = []): array {
        global $DB;

        $alvo = array_flip(comum::ids_array($unidadeids));
        if (!$alvo) {
            return [];
        }
        $alvoementas = array_flip(comum::ids_array($ementaids));

        $ementas = [];
        foreach ($DB->get_records(self::TABELA_EMENTA, null, 'id', 'id, unidadecurricularids') as $ementa) {
            $ementas[(int) $ementa->id] = comum::ids_array($ementa->unidadecurricularids);
        }

        $nomes = [];
        $saida = [];
        foreach (
            $DB->get_records(
                self::TABELA_ELEMENTO,
                null,
                'title ASC, id ASC',
                'id, title, ementaids'
            ) as $elemento
        ) {
            $elementoementas = comum::ids_array($elemento->ementaids);
            // Com ementas escolhidas, o conteúdo só entra se for de uma delas.
            if ($alvoementas && !array_intersect($elementoementas, array_keys($alvoementas))) {
                continue;
            }
            $unidadeid = 0;
            foreach ($elementoementas as $ementaid) {
                foreach ($ementas[$ementaid] ?? [] as $candidata) {
                    if (isset($alvo[$candidata])) {
                        $unidadeid = $candidata;
                        break 2;
                    }
                }
            }
            if (!$unidadeid) {
                continue;
            }
            if (!isset($nomes[$unidadeid])) {
                $nomes[$unidadeid] = (string) ($DB->get_field(
                    self::TABELA_UNIDADE,
                    'title',
                    ['id' => $unidadeid]
                ) ?: '');
            }
            $saida[] = [
                'id' => (int) $elemento->id,
                'nome' => (string) $elemento->title,
                'codigo' => (string) $elemento->title,
                'unidadeid' => $unidadeid,
                'unidadenome' => $nomes[$unidadeid],
            ];
        }
        return $saida;
    }

    /**
     * Conteúdos de um diário já gravado, pelo snapshot de ids.
     *
     * @param int[] $ids
     * @return array [{id, title, nome, codigo}]
     */
    private static function conteudos_por_ids(array $ids): array {
        global $DB;

        $lista = comum::ids_array($ids);
        if (!$lista) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($lista, SQL_PARAMS_NAMED, 'cue');
        $saida = [];
        foreach (
            $DB->get_records_select(
                self::TABELA_ELEMENTO,
                "id $insql",
                $params,
                'title ASC, id ASC',
                'id, title'
            ) as $conteudo
        ) {
            $saida[] = [
                'id' => (int) $conteudo->id,
                'title' => (string) $conteudo->title,
                'nome' => (string) $conteudo->title,
                'codigo' => (string) $conteudo->title,
            ];
        }
        return $saida;
    }

    /**
     * Ementas de um diário já gravado, pelo snapshot de ids.
     *
     * @param int[] $ids
     * @return array [{id, title, nome, codigo}]
     */
    private static function ementas_por_ids(array $ids): array {
        global $DB;

        $lista = comum::ids_array($ids);
        if (!$lista) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($lista, SQL_PARAMS_NAMED, 'eme');
        $saida = [];
        foreach (
            $DB->get_records_select(
                self::TABELA_EMENTA,
                "id $insql",
                $params,
                'title ASC, id ASC',
                'id, title'
            ) as $ementa
        ) {
            $saida[] = [
                'id' => (int) $ementa->id,
                'title' => (string) $ementa->title,
                'nome' => (string) $ementa->title,
                'codigo' => (string) $ementa->title,
            ];
        }
        return $saida;
    }

    /**
     * Metodologias didáticas de um diário já gravado, pelo snapshot de ids.
     *
     * @param int[] $ids
     * @return array [{id, title, nome, sigla}]
     */
    private static function metodologias_por_ids(array $ids): array {
        global $DB;

        $lista = comum::ids_array($ids);
        if (!$lista) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($lista, SQL_PARAMS_NAMED, 'mtd');
        $saida = [];
        foreach (
            $DB->get_records_select(
                metodologias::TABELA,
                "id $insql",
                $params,
                'title ASC, id ASC',
                'id, title, sigla'
            ) as $metodologia
        ) {
            $saida[] = [
                'id' => (int) $metodologia->id,
                'title' => (string) $metodologia->title,
                'nome' => (string) $metodologia->title,
                'sigla' => (string) ($metodologia->sigla ?? ''),
            ];
        }
        return $saida;
    }

    /**
     * Eventos de um diário, com os dados que as telas mostram.
     *
     * @param int $diarioid
     * @return array
     */
    public static function eventos_do_diario(int $diarioid): array {
        global $DB;
        // A agenda e o nome dela vêm da programação do evento (o snapshot do
        // diário guarda só o evento): o formulário de edição precisa deles para
        // reabrir a agenda e o mês no calendário.
        $sql = "SELECT de.id, de.eventoid, de.data, de.name, de.starttime, de.endtime,
                       de.unidadeids, de.courseids,
                       p.agendaid, a.title AS agendanome
                  FROM {" . self::TABELA_EVENTO . "} de
             LEFT JOIN {" . programacao::TABELA_EVENTO . "} ev ON ev.id = de.eventoid
             LEFT JOIN {" . programacao::TABELA_DIA . "} pd ON pd.id = ev.diaid
             LEFT JOIN {" . programacao::TABELA_PROGRAMACAO . "} p ON p.id = pd.programacaoid
             LEFT JOIN {" . programacao::TABELA_AGENDA . "} a ON a.id = p.agendaid
                 WHERE de.diarioid = :diarioid
              ORDER BY de.data ASC, de.starttime ASC, de.id ASC";
        $registros = $DB->get_records_sql($sql, ['diarioid' => $diarioid]);
        // Reprogramações das listas de presença nos mesmos eventos da programação.
        $reprogramacoes = listas_presenca::reprogramacoes_por_eventos(array_map(
            static fn($evento): int => (int) $evento->eventoid,
            array_values($registros)
        ));
        $saida = [];
        foreach ($registros as $evento) {
            $saida[] = [
                'id' => (int) $evento->id,
                'eventoid' => (int) $evento->eventoid,
                'reprogramacoes' => $reprogramacoes[(int) $evento->eventoid] ?? [],
                'data' => (int) $evento->data,
                'nome' => (string) $evento->name,
                'name' => (string) $evento->name,
                'starttime' => (string) $evento->starttime,
                'endtime' => (string) $evento->endtime,
                'unidadeids' => comum::ids_array(json_decode((string) $evento->unidadeids, true)),
                'courseids' => comum::ids_array(json_decode((string) $evento->courseids, true)),
                // Dia no fuso do site: a edição reabre o mês do calendário sem
                // depender do fuso do navegador. `date()` garante o zero à
                // esquerda (o `%d` do userdate desta instalação não preenche).
                'datacalendario' => date('Y-m-d', (int) $evento->data),
                'agendaid' => (int) ($evento->agendaid ?? 0),
                'agendanome' => (string) ($evento->agendanome ?? ''),
            ];
        }
        return $saida;
    }

    /**
     * Diários vinculados a eventos, para sinalizar o vínculo na programação.
     *
     * @param int[] $eventoids
     * @return array eventoid => [{id, name, title}]
     */
    public static function por_eventos(array $eventoids): array {
        global $DB;
        $ids = comum::ids_array($eventoids);
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'dev');
        $sql = "SELECT de.eventoid, d.enqueteid, e.title
                  FROM {" . self::TABELA_EVENTO . "} de
                  JOIN {" . self::TABELA . "} d ON d.id = de.diarioid
                  JOIN {" . enquetes::TABELA_ENQUETE . "} e ON e.id = d.enqueteid
                 WHERE de.eventoid $insql
              ORDER BY e.title ASC";
        $saida = [];
        $registros = $DB->get_recordset_sql($sql, $params);
        foreach ($registros as $registro) {
            $saida[(int) $registro->eventoid][] = [
                'id' => (int) $registro->enqueteid,
                'name' => (string) $registro->title,
                'title' => (string) $registro->title,
            ];
        }
        $registros->close();
        return $saida;
    }

    /**
     * Eventos da programação escolhidos para o diário, com o dia resolvido.
     *
     * @param int[] $eventoids
     * @param int $cursoid
     * @return array
     */
    private static function eventos_validos(array $eventoids, int $cursoid): array {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal($eventoids, SQL_PARAMS_NAMED, 'evt');
        $sql = "SELECT ev.id, ev.name, ev.starttime, ev.endtime, ev.unidadeids, d.data
                  FROM {" . programacao::TABELA_EVENTO . "} ev
                  JOIN {" . programacao::TABELA_DIA . "} d ON d.id = ev.diaid
                 WHERE ev.id $insql";
        $registros = $DB->get_records_sql($sql, $params);
        $saida = [];
        foreach ($eventoids as $eventoid) {
            if (!isset($registros[$eventoid])) {
                throw new \moodle_exception('erro_diario_evento_invalido', 'local_gestaoacademica');
            }
            $evento = $registros[$eventoid];
            $unidades = comum::ids_array(json_decode((string) $evento->unidadeids, true));
            $cursos = listas_presenca::cursos_das_unidades($unidades);
            if (!in_array($cursoid, $cursos, true)) {
                throw new \moodle_exception('erro_diario_evento_curso', 'local_gestaoacademica');
            }
            $saida[] = [
                'id' => (int) $evento->id,
                'data' => (int) $evento->data,
                'name' => (string) $evento->name,
                'starttime' => (string) $evento->starttime,
                'endtime' => (string) $evento->endtime,
                'unidadeids' => $unidades,
                'courseids' => $cursos,
            ];
        }
        usort($saida, static fn(array $a, array $b): int => [$a['data'], $a['starttime'], $a['id']]
            <=> [$b['data'], $b['starttime'], $b['id']]);
        return $saida;
    }

    /**
     * Linha do diário de uma enquete (recusa registro de outra modalidade).
     *
     * @param int $enqueteid
     * @return \stdClass
     */
    private static function diario_do_registro(int $enqueteid): \stdClass {
        global $DB;
        $diario = $DB->get_record(self::TABELA, ['enqueteid' => $enqueteid]);
        if (!$diario) {
            throw new \moodle_exception('erro_diario_invalido', 'local_gestaoacademica');
        }
        return $diario;
    }
}
