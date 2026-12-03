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
 * Relatório discente (relatório por estudante do Relatório).
 *
 * Consolida duas situações que **não** se misturam na tela:
 *
 * - **Situação Moodle**: o andamento nos cursos do Moodle, lido da conclusão do
 *   curso. O percentual vem de `\core_completion\progress`, que é a conta do
 *   próprio Moodle (atividades, notas e critérios de conclusão) — o plugin não
 *   recalcula nada nem altera a conclusão do curso.
 * - **Situação acadêmica**: a mudança manual do gerente (`manage`) em curso
 *   acadêmico, unidade didática e conteúdo curricular, gravada em
 *   `local_gestaoacademica_historico_status`. O Moodle não conhece essa
 *   hierarquia (curso acadêmico → currículo → unidade → conteúdo), então ela
 *   precisa de tabela própria.
 *
 * Quem é estudante: **quem está em uma subturma** — a mesma base que a enquete
 * usa como destinatários. O curso acadêmico do estudante sai de
 * subturma → turmas → vínculo do curso, nunca de uma lista global: um curso do
 * site não é o curso do aluno.
 *
 * A alteração de situação **não tem linha do tempo própria**: cada gravação
 * entra na trilha encadeada SHA-256 (`auditoria`, §10), gravada pela ação da
 * API — como nas demais escritas do plugin.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class historico_discente {
    /** Tabela da situação acadêmica manual. */
    public const TABELA = 'local_gestaoacademica_historico_status';

    /** Entidade da trilha de auditoria (AGENTS.md §10). */
    public const ENTIDADE = 'historico_status';

    /** A situação mudou em um curso acadêmico. */
    /** Curso acadêmico: só nas linhas antigas (a situação do curso saiu do plugin). */
    public const TIPO_CURSO = 'curso';

    /** A situação mudou em uma unidade didática. */
    public const TIPO_UNIDADE = 'unidade';

    /** A situação mudou em um conteúdo curricular. */
    public const TIPO_CONTEUDO = 'conteudo';
    /** Ementa: os conteúdos curriculares são agrupados por ela na unidade. */
    public const TIPO_EMENTA = 'ementa';

    /** Situação aceita na gravação: concluído. */
    public const STATUS_CONCLUIDO = 'concluido';
    /** Situação aceita na gravação: não concluído. */
    public const STATUS_NAO_CONCLUIDO = 'nao_concluido';
    /** Situação aceita na gravação: em andamento. */
    public const STATUS_EM_ANDAMENTO = 'em_andamento';

    /** Tipos de referência aceitos (coluna `tiporef`). */
    public const TIPOS_VALIDOS = [self::TIPO_UNIDADE, self::TIPO_EMENTA, self::TIPO_CONTEUDO];

    /** Situações aceitas (coluna `status`). */
    public const STATUS_VALIDOS = [
        self::STATUS_CONCLUIDO,
        self::STATUS_NAO_CONCLUIDO,
        self::STATUS_EM_ANDAMENTO,
    ];

    /** Teto de estudantes listados no seletor, como nos demais relatórios. */
    public const LIMITE_USUARIOS = 500;

    /** Teto de informes listados no Acompanhamento do discente. */
    public const LIMITE_INFORMES = 100;

    /**
     * Estudantes com matrícula acadêmica: membros de alguma subturma.
     *
     * A leitura é das colunas JSON `userids` das subturmas — a mesma fonte que a
     * entrega da enquete usa — e não das matrículas do Moodle, porque o
     * relatório trata do curso acadêmico do plugin.
     *
     * @param int $limite máximo de estudantes
     * @return array lista de ['id' => int, 'nome' => string, 'username' => string]
     */
    public static function usuarios(int $limite = self::LIMITE_USUARIOS, int $solicitante = 0): array {
        global $DB;

        $ids = [];
        $registros = $DB->get_recordset('local_gestaoacademica_subturma', null, 'id', 'id, userids');
        foreach ($registros as $subturma) {
            foreach (comum::ids_array($subturma->userids) as $userid) {
                $ids[$userid] = $userid;
            }
        }
        $registros->close();

        if (!$ids) {
            return [];
        }

        // O seletor mostra o **escopo** de quem consulta (GA-05): gestão vê todos,
        // o docente vê os alunos das suas unidades e o usuário comum só o próprio.
        if ($solicitante > 0 && !capabilities::can_for(capabilities::MANAGE, $solicitante)) {
            $permitidos = [];
            foreach ($ids as $userid) {
                if (self::pode_ver($userid, $solicitante)) {
                    $permitidos[$userid] = $userid;
                }
            }
            $permitidos[$solicitante] = $solicitante;
            $ids = $permitidos;
        }

        // usuarios::por_ids() já resolve o nome completo em uma consulta e
        // descarta usuário excluído; o teto é aplicado aqui, depois da ordem.
        $lista = usuarios::por_ids(array_values($ids));
        // O seletor do histórico exibe nome e username (contrato da tela): uma
        // consulta para todos, não uma por estudante.
        $usernames = $DB->get_records_list('user', 'id', array_values($ids), '', 'id, username');
        foreach ($lista as $indice => $item) {
            $lista[$indice]['username'] = (string) ($usernames[(int) $item['id']]->username ?? '');
        }
        if ($limite > 0) {
            $lista = array_slice($lista, 0, $limite);
        }
        return $lista;
    }

    /**
     * Turmas do escopo de um solicitante, por requisição.
     *
     * @var array
     */
    private static array $turmasnoescopo = [];

    /**
     * Turmas de cada estudante consultado, por requisição.
     *
     * @var array
     */
    private static array $turmasdoaluno = [];

    /**
     * Autorização por aluno (GA-05).
     *
     * A capability geral não basta: o histórico consolida notas, presenças e
     * diários de uma pessoa. Abre para a gestão (`manage`), para o próprio
     * estudante e para o docente das unidades didáticas em que o aluno estuda. O
     * vínculo é o acadêmico: turma/subturma do aluno → vínculo do curso →
     * currículo → unidade didática da designação em vigor do solicitante.
     *
     * @param int $alvo estudante consultado
     * @param int $solicitante usuário da sessão
     * @return bool
     */
    public static function pode_ver(int $alvo, int $solicitante = 0): bool {
        global $USER;

        $solicitante = $solicitante ?: (int) $USER->id;
        if ($alvo <= 0 || $solicitante <= 0) {
            return false;
        }
        // `can_for` pelo solicitante, não pela sessão: o serviço também é
        // chamado por testes e por outras rotinas com um usuário explícito
        // (GA-05).
        if ($alvo === $solicitante || capabilities::can_for(capabilities::MANAGE, $solicitante)) {
            return true;
        }
        $unidades = docencias::unidades_em_vigor($solicitante);
        if (!$unidades) {
            return false;
        }
        $turmasaluno = self::turmas_do_aluno($alvo);
        if (!$turmasaluno) {
            return false;
        }
        return (bool) array_intersect($turmasaluno, self::turmas_no_escopo($solicitante, $unidades));
    }

    /**
     * Turmas do estudante: as turmas em que ele aparece e as das suas subturmas.
     *
     * @param int $alvo estudante
     * @return int[]
     */
    private static function turmas_do_aluno(int $alvo): array {
        global $DB;

        if (isset(self::$turmasdoaluno[$alvo])) {
            return self::$turmasdoaluno[$alvo];
        }
        // Índice de participação (GA-11): as turmas do estudante saem de uma
        // consulta por `userid`, sem decodificar o `userids` de todas as turmas.
        // A chave e o valor são o id (o mapa é usado como conjunto depois).
        $turmas = [];
        foreach (\local_gestaoacademica\local\servicos\gestor::turmas_do_usuario($alvo) as $turmaid) {
            $turmas[$turmaid] = $turmaid;
        }
        foreach ($DB->get_records('local_gestaoacademica_subturma', null, '', 'id, turmaids, userids') as $subturma) {
            if (!in_array($alvo, comum::ids_array($subturma->userids), true)) {
                continue;
            }
            foreach (comum::ids_array($subturma->turmaids) as $turmaid) {
                $turmas[$turmaid] = $turmaid;
            }
        }
        return self::$turmasdoaluno[$alvo] = array_values($turmas);
    }

    /**
     * Turmas das unidades didáticas em vigor do solicitante.
     *
     * Cadeia: unidade → vínculo do currículo → vínculo do curso (`turmaids`).
     * Resolvida uma vez por requisição, não uma por estudante da lista.
     *
     * @param int $solicitante usuário da sessão
     * @param int[] $unidades unidades didáticas da designação em vigor
     * @return int[]
     */
    private static function turmas_no_escopo(int $solicitante, array $unidades): array {
        global $DB;

        if (isset(self::$turmasnoescopo[$solicitante])) {
            return self::$turmasnoescopo[$solicitante];
        }
        $curriculoids = [];
        if ($unidades) {
            [$insql, $params] = $DB->get_in_or_equal(array_values($unidades), SQL_PARAMS_NAMED, 'uni');
            $curriculos = $DB->get_fieldset_select(
                'local_gestaoacademica_curriculo_vinculo',
                'DISTINCT curriculoid',
                "unidadecurricularid $insql",
                $params
            );
            foreach ($curriculos as $curriculoid) {
                $curriculoids[(int) $curriculoid] = (int) $curriculoid;
            }
        }
        $turmas = [];
        if ($curriculoids) {
            [$insql, $params] = $DB->get_in_or_equal(array_values($curriculoids), SQL_PARAMS_NAMED, 'cur');
            $vinculos = $DB->get_records_select(
                'local_gestaoacademica_curso_vinculo',
                "curriculoid $insql",
                $params,
                '',
                'id, turmaids'
            );
            foreach ($vinculos as $vinculo) {
                foreach (comum::ids_array($vinculo->turmaids) as $turmaid) {
                    $turmas[$turmaid] = $turmaid;
                }
            }
        }
        // Segunda leitura do vínculo: os **eventos** das unidades em vigor. O
        // evento guarda as subturmas herdadas do projeto e o projeto do encontro,
        // então o aluno de uma aula do docente aparece mesmo quando o currículo
        // da unidade não tem vínculo de curso cadastrado.
        $projetoids = [];
        $subturmaids = [];
        $eventos = $DB->get_records(
            'local_gestaoacademica_programacao_evento',
            null,
            'id',
            'id, projetoid, subturmaids, unidadeids'
        );
        foreach ($eventos as $evento) {
            if (!array_intersect(comum::ids_array($evento->unidadeids), array_values($unidades))) {
                continue;
            }
            if ((int) $evento->projetoid > 0) {
                $projetoids[(int) $evento->projetoid] = (int) $evento->projetoid;
            }
            foreach (comum::ids_array($evento->subturmaids) as $subturmaid) {
                $subturmaids[$subturmaid] = $subturmaid;
            }
        }
        if ($projetoids) {
            [$insql, $params] = $DB->get_in_or_equal(array_values($projetoids), SQL_PARAMS_NAMED, 'prj');
            $vinculos = $DB->get_records_select(
                'local_gestaoacademica_curso_vinculo',
                "projetoid $insql",
                $params,
                '',
                'id, turmaids'
            );
            foreach ($vinculos as $vinculo) {
                foreach (comum::ids_array($vinculo->turmaids) as $turmaid) {
                    $turmas[$turmaid] = $turmaid;
                }
            }
        }
        if ($subturmaids) {
            [$insql, $params] = $DB->get_in_or_equal(array_values($subturmaids), SQL_PARAMS_NAMED, 'sub');
            $subt = $DB->get_records_select(
                'local_gestaoacademica_subturma',
                "id $insql",
                $params,
                '',
                'id, turmaids'
            );
            foreach ($subt as $subturma) {
                foreach (comum::ids_array($subturma->turmaids) as $turmaid) {
                    $turmas[$turmaid] = $turmaid;
                }
            }
        }
        return self::$turmasnoescopo[$solicitante] = array_values($turmas);
    }

    /**
     * Visão completa do estudante: Moodle, cursos acadêmicos, unidades,
     * conteúdos, notas e as situações acadêmicas gravadas.
     *
     * @param int $userid estudante
     * @return array
     */
    public static function relatorio(int $userid): array {
        global $DB;

        $campos = 'id, firstname, lastname, firstnamephonetic, lastnamephonetic, middlename, alternatename, username';
        $usuario = $DB->get_record('user', ['id' => $userid, 'deleted' => 0], $campos);
        if (!$usuario) {
            throw new \moodle_exception('erro_usuario_invalido', 'local_gestaoacademica');
        }

        $situacoes = self::situacoes_do_usuario($userid);
        $cursos = self::cursos_academicos($userid, $situacoes);
        $avaliacoes = self::avaliacoes($userid);
        $listas = self::listas_presenca($userid);
        $diarios = self::diarios($userid);
        $programacao = self::programacao($userid, $cursos, $listas, $diarios);
        $planos = self::planos($userid, $cursos, $listas, $diarios);
        $rotinas = self::rotinas($userid, $cursos);
        $questionarios = questionarios::resultados($userid);

        return [
            'usuario' => [
                'id' => (int) $usuario->id,
                'nome' => fullname($usuario),
                'username' => (string) $usuario->username,
            ],
            'moodle' => self::progresso_moodle($userid),
            'cursos' => $cursos,
            'avaliacoes' => $avaliacoes,
            'resumo' => self::resumo($cursos, $avaliacoes),
            'listas_presenca' => $listas,
            // Frequência por curso acadêmico: a mesma leitura do "Relatório por
            // discente" das listas (presença em relação à carga horária, regra do
            // projeto pedagógico e ausências por motivo), uma por curso do discente.
            'frequencia' => self::frequencia($userid, $cursos),
            'diarios' => $diarios,
            'programacao' => $programacao,
            'planos' => $planos,
            'rotinas' => $rotinas,
            'questionarios' => $questionarios,
        ];
    }

    /**
     * Informes a que o discente se relaciona (Acompanhamento do histórico).
     *
     * O informe não tem destinatários: o vínculo de um discente com o registro é a
     * **participação** nele — criador (`usermodified`), acompanhante do fluxo
     * (`acompanhanteid`, §11), responsável por uma etapa (`_enquete_etapa`) ou
     * autor/destinatário da troca de informações (`_informe_reenvio`). Cada item é
     * o detalhe do informe (`informes::detalhar()`), com os rótulos da relação que
     * liga o estudante ao registro.
     *
     * @param int $userid discente
     * @return array
     */
    public static function informes(int $userid): array {
        global $DB;

        if ($userid <= 0) {
            return [];
        }

        $params = [
            'modalidade' => informes::MODALIDADE,
            'criador' => $userid,
            'acompanhante' => $userid,
            'etapa' => $userid,
            'autor' => $userid,
            'destinatario' => $userid,
        ];
        $sql = "SELECT e.id, e.timecreated
                  FROM {local_gestaoacademica_enquete} e
             LEFT JOIN {local_gestaoacademica_enquete_etapa} t ON t.enqueteid = e.id
             LEFT JOIN {" . informes::TABELA_REENVIO . "} r ON r.informeid = e.id
                 WHERE e.modalidade = :modalidade
                   AND (e.usermodified = :criador
                        OR e.acompanhanteid = :acompanhante
                        OR t.userid = :etapa
                        OR r.userid = :autor
                        OR r.destinatarioid = :destinatario)
              GROUP BY e.id, e.timecreated
              ORDER BY e.timecreated DESC, e.id DESC";
        $ids = $DB->get_fieldset_sql($sql, $params, 0, self::LIMITE_INFORMES);
        if (!$ids) {
            return [];
        }

        // Relações do discente com cada informe, uma consulta por tabela (nunca
        // uma por registro).
        [$insql, $inparams] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'inf');
        $registros = $DB->get_records_select(
            enquetes::TABELA_ENQUETE,
            "id $insql",
            $inparams,
            '',
            'id, usermodified, acompanhanteid'
        );
        $etapas = $DB->get_records_select(
            'local_gestaoacademica_enquete_etapa',
            "enqueteid $insql AND userid = :etapa",
            $inparams + ['etapa' => $userid],
            '',
            'id, enqueteid, tipo'
        );
        $reenvios = $DB->get_records_select(
            informes::TABELA_REENVIO,
            "informeid $insql AND (userid = :autor OR destinatarioid = :destinatario)",
            $inparams + ['autor' => $userid, 'destinatario' => $userid],
            '',
            'id, informeid, userid, destinatarioid'
        );

        $relacoes = [];
        foreach ($registros as $registro) {
            $id = (int) $registro->id;
            if ((int) $registro->usermodified === $userid) {
                $relacoes[$id][] = 'Criou o formulário';
            }
            if ((int) $registro->acompanhanteid === $userid) {
                $relacoes[$id][] = 'Acompanha o fluxo';
            }
        }
        foreach ($etapas as $etapa) {
            $relacoes[(int) $etapa->enqueteid][] = (string) $etapa->tipo === 'arquivamento'
                ? 'Responsável pelo arquivamento'
                : 'Responsável pela análise';
        }
        foreach ($reenvios as $reenvio) {
            if ((int) $reenvio->userid === $userid) {
                $relacoes[(int) $reenvio->informeid][] = 'Acrescentou informação';
            }
            if ((int) $reenvio->destinatarioid === $userid) {
                $relacoes[(int) $reenvio->informeid][] = 'Recebeu informação';
            }
        }

        $saida = [];
        foreach ($ids as $id) {
            $item = informes::detalhar((int) $id, $userid);
            // O mesmo estudante pode ter duas etapas (análise e arquivamento):
            // o rótulo repetido sai uma vez só.
            $item['relacoes'] = array_values(array_unique($relacoes[(int) $id] ?? []));
            $saida[] = $item;
        }
        return $saida;
    }

    /**
     * Frequência do discente em cada curso acadêmico do histórico.
     *
     * Reaproveita `relatorios::presencas_do_discente()` — a regra única de
     * frequência do plugin —, então o histórico e o relatório não divergem. O
     * curso em que o discente não está pelas turmas do vínculo fica de fora.
     *
     * @param int $userid
     * @param array $cursos linhas de `cursos_academicos()`
     * @return array [{cursoid, curso, unidades, projetos, resumo, listas}]
     */
    private static function frequencia(int $userid, array $cursos): array {
        $saida = [];
        foreach ($cursos as $curso) {
            $cursoid = (int) ($curso['id'] ?? 0);
            if ($cursoid <= 0) {
                continue;
            }
            try {
                $dados = relatorios::presencas_do_discente($cursoid, $userid);
            } catch (\moodle_exception $e) {
                continue;
            }
            $saida[] = [
                'cursoid' => $cursoid,
                'curso' => (string) ($curso['nome'] ?? $curso['title'] ?? ''),
                'unidades' => $dados['unidades'],
                'projetos' => $dados['projetos'],
                'resumo' => $dados['resumo'],
                // Linhas completas de `presencas_do_discente()` para alimentar tanto
                // o painel de frequência quanto a aba "Presença por discente".
                'listas' => $dados['listas'],
            ];
        }
        return $saida;
    }

    /**
     * Listas de presença em que o estudante aparece, com presença, motivo,
     * eventos e observações da lista.
     *
     * A linha da lista é a do próprio estudante (`_lista_presenca_aluno`), e os
     * eventos saem da tabela de eventos da lista — não da programação, que pode
     * mudar depois da gravação. Diários ficam de fora (tabela própria).
     *
     * @param int $userid
     * @return array
     */
    public static function listas_presenca(int $userid): array {
        global $DB;

        $sql = "SELECT a.id, a.listaid, a.presenca, a.motivolegendaid, a.timecreated,
                       a.observacao, a.retificada, a.presencaoriginal,
                       l.enqueteid, l.projetoid, l.cursoid, l.observacoes, l.docenteid, l.docenteausente,
                       l.reprogramacao, l.unidadereprogramadaid, l.acessoirregular, l.presencadeturma,
                       l.tempolimite, l.encaminhadorid, t.title AS tiponome,
                       e.title AS titulo, e.arquivadaem
                  FROM {local_gestaoacademica_lista_presenca_aluno} a
                  JOIN {local_gestaoacademica_lista_presenca} l ON l.id = a.listaid
                  JOIN {local_gestaoacademica_enquete} e ON e.id = l.enqueteid
             LEFT JOIN {local_gestaoacademica_fluxo_tipo} t ON t.id = l.tipoid
                 WHERE a.userid = :userid
                   AND e.modalidade = :modalidade
              ORDER BY e.timecreated DESC, a.id DESC";
        $registros = $DB->get_records_sql($sql, [
            'userid' => $userid,
            'modalidade' => listas_presenca::MODALIDADE,
        ]);
        if (!$registros) {
            return [];
        }

        // Títulos envolvidos, em consultas por lote.
        $enqueteids = array_values(array_unique(array_map('intval', array_column($registros, 'enqueteid'))));
        $projetos = self::titulos(
            'local_gestaoacademica_projeto_pedagogico',
            array_column($registros, 'projetoid')
        );
        $cursos = self::cursos_moodle(array_column($registros, 'cursoid'));
        $legendas = self::legendas(array_column($registros, 'motivolegendaid'));
        $eventos = self::eventos_por_lista(array_column($registros, 'listaid'));
        $docentes = usuarios::nomes_por_ids(array_map('intval', array_column($registros, 'docenteid')));
        $encaminhadores = usuarios::nomes_por_ids(array_map('intval', array_column($registros, 'encaminhadorid')));
        $reprogramadas = self::titulos(
            unidades::TABELA_UNIDADE,
            array_column($registros, 'unidadereprogramadaid')
        );
        $fluxos = $enqueteids ? tarefas::fluxo_por_enquetes($enqueteids) : [];
        $pareceres = $enqueteids ? relatorios::pareceres_por_enquete() : [];
        $responsaveisids = [];
        if ($enqueteids) {
            [$inres, $pres] = $DB->get_in_or_equal($enqueteids, SQL_PARAMS_NAMED, 'lresp');
            foreach ($DB->get_records_select(tarefas::TABELA_ETAPA, "enqueteid $inres AND ordem = 1", $pres,
                    '', 'id, enqueteid, userid') as $etapa) {
                if ((int) $etapa->userid > 0) {
                    $responsaveisids[(int) $etapa->enqueteid] = (int) $etapa->userid;
                }
            }
        }
        $nomesresponsaveis = $responsaveisids ? usuarios::nomes_por_ids(array_values($responsaveisids)) : [];

        $saida = [];
        foreach ($registros as $registro) {
            $enqueteid = (int) $registro->enqueteid;
            $legenda = $legendas[(int) $registro->motivolegendaid] ?? null;
            $respid = $responsaveisids[$enqueteid] ?? 0;
            $etapaatual = $fluxos[$enqueteid]['atual'] ?? null;
            $saida[] = [
                'id' => (int) $registro->id,
                'listaid' => (int) $registro->listaid,
                'enqueteid' => $enqueteid,
                'titulo' => (string) $registro->titulo,
                'tipo' => (string) ($registro->tiponome ?? ''),
                'cursoid' => (int) $registro->cursoid,
                'curso' => (string) ($cursos[(int) $registro->cursoid] ?? ''),
                'projetoid' => (int) $registro->projetoid,
                'projeto' => (string) ($projetos[(int) $registro->projetoid] ?? ''),
                'arquivada' => (int) $registro->arquivadaem > 0,
                'etapaatual' => $etapaatual,
                'data' => (int) $registro->timecreated,
                'presenca' => (string) $registro->presenca,
                'motivo' => $legenda ? (string) $legenda['nome'] : '',
                'motivosigla' => $legenda ? (string) $legenda['sigla'] : '',
                'observacoes' => (string) ($registro->observacoes ?? ''),
                // Observação do discente e retificação da presença (Relatório por
                // discente): `presenca` já é a marcação efetiva.
                'observacao' => (string) ($registro->observacao ?? ''),
                'retificada' => (int) ($registro->retificada ?? 0) === 1,
                'presencaoriginal' => (string) ($registro->presencaoriginal ?? ''),
                'docente' => (int) $registro->docenteausente === 1
                    ? 'Docente ausente'
                    : (string) ($docentes[(int) $registro->docenteid] ?? ''),
                'docenteausente' => (int) $registro->docenteausente === 1,
                'encaminhador' => (string) ($encaminhadores[(int) $registro->encaminhadorid] ?? ''),
                'responsavel' => $respid > 0 ? (string) ($nomesresponsaveis[$respid] ?? '') : '',
                'unidadereprogramadaid' => (int) $registro->reprogramacao === 1
                    ? (int) $registro->unidadereprogramadaid : 0,
                'reprogramacao' => (int) $registro->reprogramacao === 1
                    ? (string) ($reprogramadas[(int) $registro->unidadereprogramadaid] ?? '')
                    : '',
                'acessoirregular' => (int) $registro->acessoirregular === 1,
                'presencadeturma' => (int) $registro->presencadeturma === 1,
                'tempolimite' => (int) ($registro->tempolimite ?? 0),
                'eventos' => $eventos[(int) $registro->listaid] ?? [],
                'pareceres' => $pareceres[$enqueteid] ?? [],
            ];
        }
        return $saida;
    }

    /**
     * Cronograma de aprendizagem do estudante em cada evento (Diário de
     * aprendizagem): a observação, os fatos observados, o evento, as ementas, os
     * conteúdos e as metodologias, no formato que o Relatório discente já desenha
     * (uma entrada por evento).
     *
     * @param int $userid
     * @return array
     */
    public static function diarios(int $userid): array {
        global $DB;
        $saida = [];
        $registros = diarios::registros(['userid' => $userid]);
        $cursos = self::cursos_moodle(array_column($registros, 'courseid'));
        $eventoids = comum::ids_array(array_column($registros, 'eventoid'));
        $cursoprogramacao = [];
        if ($eventoids) {
            [$insql, $params] = $DB->get_in_or_equal($eventoids, SQL_PARAMS_NAMED, 'dcp');
            $sql = "SELECT ev.id, ev.cursoid, a.cursoid AS agendacursoid
                      FROM {" . programacao::TABELA_EVENTO . "} ev
                      JOIN {" . programacao::TABELA_DIA . "} d ON d.id = ev.diaid
                      JOIN {" . programacao::TABELA_PROGRAMACAO . "} p ON p.id = d.programacaoid
                      JOIN {" . programacao::TABELA_AGENDA . "} a ON a.id = p.agendaid
                     WHERE ev.id $insql";
            foreach ($DB->get_records_sql($sql, $params) as $ev) {
                $cursoprogramacao[(int) $ev->id] = (int) $ev->cursoid ?: (int) $ev->agendacursoid;
            }
        }
        foreach (array_reverse($registros) as $registro) {
            $eventoid = (int) $registro['eventoid'];
            $saida[] = [
                'id' => (int) $registro['id'],
                'diarioid' => (int) $registro['id'],
                'enqueteid' => 0,
                'titulo' => trim($registro['evento'] . ($registro['agenda'] !== '' ? ' · ' . $registro['agenda'] : '')),
                'cursoid' => (int) $registro['courseid'],
                'curso' => (string) ($cursos[(int) $registro['courseid']] ?? ''),
                'cursoprogramacaoid' => $cursoprogramacao[$eventoid] ?? 0,
                'arquivado' => false,
                'data' => (int) $registro['timemodified'],
                'dataevento' => (int) $registro['data'],
                'datacalendario' => (string) $registro['datacalendario'],
                'starttime' => (string) $registro['starttime'],
                'endtime' => (string) $registro['endtime'],
                'agenda' => (string) $registro['agenda'],
                'registradopor' => $registro['registradopor'],
                'semdesignacao' => !empty($registro['semdesignacao']),
                'docentenome' => (string) ($registro['docentenome'] ?? ''),
                'observacao' => $registro['observacao'],
                'unidadeids' => array_values(array_map('intval', $registro['unidadeids'] ?? [])),
                'unidades' => $registro['unidades'] ?? [],
                'fatos' => array_map(static fn(array $f): string => $f['title'], $registro['fatos']),
                'fatosiglas' => array_map(static fn(array $f): string => $f['sigla'], $registro['fatos']),
                'fatosdetalhe' => $registro['fatos'],
                'eventos' => [[
                    'id' => $eventoid,
                    'data' => (int) $registro['data'],
                    'datacalendario' => $registro['datacalendario'],
                    'nome' => $registro['evento'],
                    'starttime' => $registro['starttime'],
                    'endtime' => $registro['endtime'],
                ]],
                'ementas' => array_map(static fn(array $e): string => $e['title'], $registro['ementas']),
                'conteudos' => array_map(static fn(array $c): string => $c['title'], $registro['conteudos']),
                'metodologias' => array_map(static fn(array $m): string => $m['title'], $registro['metodologias']),
                'metodologiasdetalhe' => $registro['metodologias'],
            ];
        }
        return $saida;
    }

    /**
     * Eventos das listas de presença, por id da lista.
     *
     * @param array $listaids
     * @return array<int, array>
     */
    private static function eventos_por_lista(array $listaids): array {
        global $DB;

        $listaids = comum::ids_array($listaids);
        if (!$listaids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($listaids, SQL_PARAMS_NAMED, 'lis');
        $linhas = $DB->get_records_select(
            'local_gestaoacademica_lista_presenca_evento',
            "listaid $insql",
            $params,
            'data ASC, starttime ASC, id ASC',
            'id, listaid, eventoid, data, name, starttime, endtime, unidadeids'
        );
        $unidadeids = [];
        foreach ($linhas as $ev) {
            foreach (comum::ids_array($ev->unidadeids ?? '') as $uid) {
                $unidadeids[$uid] = $uid;
            }
        }
        $nomesunidades = $unidadeids
            ? $DB->get_records_list(unidades::TABELA_UNIDADE, 'id', array_values($unidadeids), '', 'id, title, sigla')
            : [];
        $saida = [];
        foreach ($linhas as $evento) {
            $item = self::evento($evento);
            $item['eventoid'] = (int) ($evento->eventoid ?? 0);
            $item['datacalendario'] = date('Y-m-d', (int) $evento->data);
            $item['unidades'] = array_values(array_filter(array_map(
                static fn(int $id): ?array => isset($nomesunidades[$id]) ? [
                    'id' => $id,
                    'nome' => (string) $nomesunidades[$id]->title,
                    'sigla' => (string) ($nomesunidades[$id]->sigla ?? ''),
                ] : null,
                $item['unidadeids']
            )));
            $saida[(int) $evento->listaid][] = $item;
        }
        return $saida;
    }

    /**
     * Formato comum do evento na lista e no diário.
     *
     * @param \stdClass $evento
     * @return array
     */
    private static function evento(\stdClass $evento): array {
        return [
            'id' => (int) $evento->id,
            'data' => (int) $evento->data,
            'nome' => (string) $evento->name,
            'starttime' => (string) $evento->starttime,
            'endtime' => (string) $evento->endtime,
            // Só a lista de presença guarda as unidades do evento (o diário não
            // precisa: o curso/conteúdos dele já vêm do próprio diário). É o que
            // permite o percentual de presenças por unidade no histórico.
            'unidadeids' => isset($evento->unidadeids) ? comum::ids_array($evento->unidadeids) : [],
        ];
    }

    /**
     * Títulos por id de uma tabela de cadastro.
     *
     * @param string $tabela
     * @param array $ids
     * @return array<int, string>
     */
    private static function titulos(string $tabela, array $ids): array {
        global $DB;

        $ids = comum::ids_array($ids);
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'tit');
        $registros = $DB->get_records_select($tabela, "id $insql", $params, '', 'id, title');
        $saida = [];
        foreach ($registros as $registro) {
            $saida[(int) $registro->id] = (string) $registro->title;
        }
        return $saida;
    }

    /**
     * Nomes de uma lista de ids, na ordem em que foram passados.
     *
     * @param array<int, string> $nomes
     * @param int[] $ids
     * @return string[]
     */
    private static function nomes_dos_ids(array $nomes, array $ids): array {
        $saida = [];
        foreach ($ids as $id) {
            if (isset($nomes[$id])) {
                $saida[] = (string) $nomes[$id];
            }
        }
        return $saida;
    }

    /**
     * Legendas por id, com nome e sigla.
     *
     * @param array $ids
     * @return array<int, array{nome: string, sigla: string}>
     */
    private static function legendas(array $ids): array {
        global $DB;

        $ids = comum::ids_array($ids);
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'leg');
        $saida = [];
        foreach (
            $DB->get_records_select(
                'local_gestaoacademica_legenda',
                "id $insql",
                $params,
                '',
                'id, title, sigla'
            ) as $legenda
        ) {
            $saida[(int) $legenda->id] = [
                'nome' => (string) $legenda->title,
                'sigla' => (string) $legenda->sigla,
            ];
        }
        return $saida;
    }

    /**
     * Nomes dos cursos do Moodle por id.
     *
     * @param array $courseids
     * @return array<int, string>
     */
    private static function cursos_moodle(array $courseids): array {
        global $DB;

        $courseids = comum::ids_array($courseids);
        if (!$courseids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'cou');
        return array_map('strval', array_column(
            $DB->get_records_select('course', "id $insql", $params, '', 'id, fullname'),
            'fullname',
            'id'
        ));
    }

    /**
     * Cursos do Moodle em que o estudante tem matrícula ativa, com a conclusão.
     *
     * O percentual é o do Moodle: `\core_completion\progress::get_course_progress_percentage()`
     * devolve `null` quando a conclusão não está habilitada no curso, e a tela
     * mostra o marcador de conteúdo ausente em vez de inventar 0%.
     *
     * @param int $userid
     * @return array lista de ['courseid','nome','shortname','conclusao_habilitada','concluido','percentual']
     */
    public static function progresso_moodle(int $userid): array {
        global $CFG, $DB;

        require_once($CFG->libdir . '/completionlib.php');

        $saida = [];
        foreach (tentativas::cursos($userid) as $courseid => $nome) {
            $course = $DB->get_record('course', ['id' => $courseid], '*', IGNORE_MISSING);
            if (!$course) {
                continue;
            }
            $completion = new \completion_info($course);
            $habilitada = $completion->is_enabled();
            $percentual = \core_completion\progress::get_course_progress_percentage($course, $userid);

            $saida[] = [
                'courseid' => (int) $course->id,
                'nome' => (string) $course->fullname,
                'shortname' => (string) $course->shortname,
                'conclusao_habilitada' => (bool) $habilitada,
                'concluido' => $habilitada ? (bool) $completion->is_course_complete($userid) : false,
                'percentual' => $percentual === null ? null : (int) round($percentual),
            ];
        }
        return $saida;
    }

    /**
     * Cursos acadêmicos do estudante, com unidades, conteúdos e situações.
     *
     * O caminho é subturma → turmas → vínculo do curso, em PHP: `turmaids` e
     * `userids` são colunas JSON de texto, então a interseção não é feita em SQL.
     * O vínculo traz o currículo, e dele saem as unidades (mesma leitura da
     * Avaliação da aprendizagem).
     *
     * @param int $userid
     * @param array $situacoes mapa tiporef → refid → situação
     * @return array
     */
    public static function cursos_academicos(int $userid, array $situacoes = []): array {
        return self::cursos_das_turmas($userid, self::turmas_do_estudante($userid), $situacoes);
    }

    /**
     * Cursos acadêmicos dos vínculos que citam as turmas informadas, com as
     * unidades, as ementas, os conteúdos e a situação gravada de cada um.
     *
     * É a montagem única do curso por estudante: o Relatório discente chega
     * pelas turmas das subturmas ({@see self::cursos_academicos()}) e o Plano de
     * aprendizagem pelas turmas do próprio usuário
     * ({@see planos_aprendizagem::planos()}). As situações são as de
     * `_historico_status`, então o que a gestão muda no relatório aparece nos dois.
     *
     * @param int $userid estudante (situações e notas)
     * @param int[] $turmas turmas do estudante
     * @param array $situacoes mapa tiporef → refid → situação
     * @return array
     */
    public static function cursos_das_turmas(int $userid, array $turmas, array $situacoes = []): array {
        global $DB;

        $turmas = array_values(array_filter(array_map('intval', $turmas), static fn(int $id): bool => $id > 0));
        if (!$turmas) {
            return [];
        }

        // Currículos por curso acadêmico: um curso pode ter mais de um vínculo.
        $curriculos = [];
        $vinculoscurso = [];
        $registros = $DB->get_recordset(
            'local_gestaoacademica_curso_vinculo',
            null,
            'id',
            'id, title, cursoid, projetoid, curriculoid, perfilid, turmaids, especialidadeids'
        );
        foreach ($registros as $vinculo) {
            if (!array_intersect(comum::ids_array($vinculo->turmaids), $turmas)) {
                continue;
            }
            $cursoid = (int) $vinculo->cursoid;
            if ($cursoid <= 0) {
                continue;
            }
            $curriculos[$cursoid][(int) $vinculo->curriculoid] = (int) $vinculo->curriculoid;
            $vinculoscurso[$cursoid][] = $vinculo;
        }
        $registros->close();

        if (!$curriculos) {
            return [];
        }

        $cursos = $DB->get_records_list('local_gestaoacademica_curso', 'id', array_keys($curriculos), 'title ASC', 'id, title');

        $saida = [];
        foreach ($cursos as $curso) {
            $cursoid = (int) $curso->id;
            $unidades = [];
            $moodlecursosunidade = [];
            // Cursos do Moodle do currículo: é a ponte entre o curso acadêmico e
            // as listas/diários, que guardam o curso do Moodle do encontro.
            $moodlecursos = [];
            foreach ($curriculos[$cursoid] as $curriculoid) {
                if ($curriculoid <= 0) {
                    continue;
                }
                foreach (self::cursos_moodle_do_curriculo($curriculoid) as $moodlecourseid) {
                    $moodlecursos[$moodlecourseid] = $moodlecourseid;
                }
                foreach (self::unidades_do_curriculo($curriculoid) as $unidade) {
                    $uid = (int) $unidade['id'];
                    // A mesma unidade em dois currículos do curso não se repete.
                    $unidades[$uid] ??= $unidade;
                    foreach ($unidade['courseids'] ?? [] as $mcid) {
                        $moodlecursosunidade[$uid][(int) $mcid] = (int) $mcid;
                    }
                }
            }

            $listaunidades = [];
            foreach ($unidades as $unidade) {
                $unidadeid = (int) $unidade['id'];
                // Os conteúdos aparecem agrupados pela ementa da unidade: a ementa
                // tem situação própria e os conteúdos dela ficam sob o seu título.
                // A lista plana `conteudos` continua no payload para o resumo.
                $ementas = [];
                $conteudos = [];
                // Ordem do currículo (formulário do currículo): ementas da unidade e
                // conteúdos de cada ementa; o que não foi ordenado vem por título.
                $ordem = $unidade['ordemementas'] ?? [];
                $ordemconteudos = [];
                foreach ($ordem as $item) {
                    $ordemconteudos[(int) $item['ementaid']] = $item['conteudoids'];
                }
                $ementasdaunidade = [];
                foreach (self::ementas_por_unidade()[$unidadeid] ?? [] as $ementaid => $ementa) {
                    $ementasdaunidade[] = ['id' => (int) $ementaid] + $ementa;
                }
                foreach (self::ordenar_pelos_ids($ementasdaunidade, array_column($ordem, 'ementaid')) as $ementa) {
                    $ementaid = (int) $ementa['id'];
                    $itens = [];
                    foreach (self::ordenar_pelos_ids(self::elementos_por_ementa()[$ementaid] ?? [],
                            $ordemconteudos[$ementaid] ?? []) as $conteudo) {
                        $item = [
                            'id' => (int) $conteudo['id'],
                            'nome' => (string) $conteudo['nome'],
                            'codigo' => (string) $conteudo['codigo'],
                            'descricao' => (string) ($conteudo['descricao'] ?? ''),
                            'teoria' => (bool) ($conteudo['teoria'] ?? false),
                            'pratica' => (bool) ($conteudo['pratica'] ?? false),
                            'situacao' => self::situacao($situacoes, self::TIPO_CONTEUDO, (int) $conteudo['id']),
                        ];
                        $itens[] = $item;
                        $conteudos[(int) $conteudo['id']] = $item;
                    }
                    $ementas[] = [
                        'id' => (int) $ementaid,
                        'nome' => (string) $ementa['nome'],
                        'codigo' => (string) $ementa['codigo'],
                        'descricao' => (string) ($ementa['descricao'] ?? ''),
                        'situacao' => self::situacao($situacoes, self::TIPO_EMENTA, (int) $ementaid),
                        'conteudos' => $itens,
                    ];
                }
                $listaunidades[] = [
                    'id' => $unidadeid,
                    'nome' => (string) $unidade['nome'],
                    'codigo' => (string) $unidade['codigo'],
                    'cargahoraria' => (float) $unidade['cargahoraria'],
                    'descricao' => (string) ($unidade['descricao'] ?? ''),
                    'tipo' => (string) ($unidade['tipo'] ?? ''),
                    'tiponome' => (string) ($unidade['tiponome'] ?? ''),
                    'modulo' => (string) ($unidade['modulo'] ?? ''),
                    'periodo' => (string) ($unidade['periodo'] ?? ''),
                    'campo' => (string) ($unidade['campo'] ?? ''),
                    'prerequisitos' => $unidade['prerequisitos'] ?? [],
                    'courseids' => array_values($moodlecursosunidade[$unidadeid] ?? []),
                    'situacao' => self::situacao($situacoes, self::TIPO_UNIDADE, $unidadeid),
                    'nota' => self::nota_unidade($userid, $unidadeid),
                    'conteudos' => array_values($conteudos),
                    'ementas' => $ementas,
                ];
            }

            $saida[] = [
                'id' => $cursoid,
                'nome' => (string) $curso->title,
                'codigo' => (string) $curso->title,
                'courseids' => array_values($moodlecursos),
                'vinculos' => self::detalhes_vinculos_pedagogicos($vinculoscurso[$cursoid] ?? []),
                'unidades' => $listaunidades,
            ];
        }
        return $saida;
    }

    /**
     * Detalha os projetos pedagógicos, currículos e avaliações herdados pelos
     * vínculos acadêmicos efetivamente associados às turmas do discente.
     * Mantém cada vínculo separado: um curso pode ter versões pedagógicas
     * distintas e o histórico precisa preservar a procedência de cada uma.
     *
     * @param array $vinculos vínculos filtrados pelas turmas do discente
     * @return array
     */
    private static function detalhes_vinculos_pedagogicos(array $vinculos): array {
        global $DB;

        // As definições de avaliação são compartilhadas pelo catálogo. Lê-las
        // uma vez e associa-as às unidades do currículo de cada vínculo.
        $definicoes = $DB->get_records(
            'local_gestaoacademica_curriculo_avaliacao',
            null,
            'title ASC, id ASC',
            'id, title, description, sigla, unidadecurricularids, ementaids, avaliacaotipoids, quizids'
        );
        $todostipos = [];
        $todasementas = [];
        $todosquizzes = [];
        foreach ($definicoes as $definicao) {
            $todostipos = array_merge($todostipos, comum::ids_array($definicao->avaliacaotipoids));
            $todasementas = array_merge($todasementas, comum::ids_array($definicao->ementaids ?? ''));
            $todosquizzes = array_merge($todosquizzes, comum::ids_array($definicao->quizids));
        }
        $nomestipos = self::titulos('local_gestaoacademica_curriculo_avaliacao_tipo', array_values(array_unique($todostipos)));
        $nomesementas = self::titulos(
            'local_gestaoacademica_unidade_curricular_ementa',
            array_values(array_unique($todasementas))
        );
        $nomesquizzes = [];
        $todosquizzes = array_values(array_unique(array_filter(array_map('intval', $todosquizzes))));
        if ($todosquizzes && $DB->get_manager()->table_exists('quiz')) {
            foreach ($DB->get_records_list('quiz', 'id', $todosquizzes, '', 'id, name, course') as $quiz) {
                $nomesquizzes[(int) $quiz->id] = [
                    'id' => (int) $quiz->id,
                    'nome' => (string) $quiz->name,
                    'courseid' => (int) $quiz->course,
                ];
            }
        }

        $saida = [];
        foreach ($vinculos as $vinculo) {
            $projeto = $DB->get_record(
                'local_gestaoacademica_projeto_pedagogico',
                ['id' => (int) $vinculo->projetoid],
                'id, title, sigla, description, frequencia',
                IGNORE_MISSING
            );
            $curriculo = $DB->get_record(
                'local_gestaoacademica_curriculo',
                ['id' => (int) $vinculo->curriculoid],
                'id, title, description, datainicio',
                IGNORE_MISSING
            );
            $unidadescurriculo = $curriculo ? self::unidades_do_curriculo((int) $curriculo->id) : [];
            $idsunidades = array_column($unidadescurriculo, 'id');
            $nomesunidades = array_column($unidadescurriculo, 'nome', 'id');
            $avaliacoes = [];
            foreach ($definicoes as $avaliacao) {
                $idsavaliacao = comum::ids_array($avaliacao->unidadecurricularids);
                if ($idsavaliacao && !array_intersect($idsavaliacao, $idsunidades)) {
                    continue;
                }
                $idstipos = comum::ids_array($avaliacao->avaliacaotipoids);
                $idsementas = comum::ids_array($avaliacao->ementaids ?? '');
                $idsquizzes = comum::ids_array($avaliacao->quizids);
                $avaliacoes[] = [
                    'id' => (int) $avaliacao->id,
                    'nome' => (string) $avaliacao->title,
                    'descricao' => (string) ($avaliacao->description ?? ''),
                    'sigla' => (string) ($avaliacao->sigla ?? ''),
                    'unidadeids' => $idsavaliacao,
                    'unidades' => self::nomes_dos_ids($nomesunidades, array_values(array_intersect($idsavaliacao, $idsunidades))),
                    'ementaids' => $idsementas,
                    'ementas' => self::nomes_dos_ids($nomesementas, $idsementas),
                    'tipos' => self::nomes_dos_ids($nomestipos, $idstipos),
                    'quizids' => $idsquizzes,
                    'quizzes' => array_values(array_filter(array_map(
                        static fn(int $qid): ?array => $nomesquizzes[$qid] ?? null,
                        $idsquizzes
                    ))),
                ];
            }
            $saida[] = [
                'id' => (int) $vinculo->id,
                'nome' => (string) ($vinculo->title ?? ''),
                'projeto' => $projeto ? [
                    'id' => (int) $projeto->id, 'nome' => (string) $projeto->title,
                    'sigla' => (string) ($projeto->sigla ?? ''), 'descricao' => (string) ($projeto->description ?? ''),
                    'frequencia' => (int) $projeto->frequencia,
                ] : null,
                'curriculo' => $curriculo ? [
                    'id' => (int) $curriculo->id, 'nome' => (string) $curriculo->title,
                    'descricao' => (string) ($curriculo->description ?? ''), 'datainicio' => (int) $curriculo->datainicio,
                    'unidades' => $unidadescurriculo,
                ] : null,
                'avaliacoes_curriculares' => $avaliacoes,
                'perfilid' => (int) $vinculo->perfilid,
                'especialidadeids' => comum::ids_array($vinculo->especialidadeids),
            ];
        }
        return $saida;
    }

    /**
     * Unidades didáticas de um currículo, na ordem do currículo.
     *
     * A posição é a gravada no vínculo (`sortorder`, reposicionada no formulário
     * do currículo); no empate, o nome. `ordemementas` leva a ordem das ementas e
     * dos conteúdos da unidade neste currículo. A posição é o nível de
     * complexidade (1ª posição, nível 1): a lista já sai nessa ordem.
     *
     * @param int $curriculoid
     * @return array lista de ['id','nome','codigo','cargahoraria']
     */
    public static function unidades_do_curriculo(int $curriculoid): array {
        global $DB;

        if ($curriculoid <= 0) {
            return [];
        }

        $sql = "SELECT u.id, u.title, u.sigla, u.description, t.title AS tipo, t.name AS tiponome,
                       v.cargahoraria, mt.title AS modulo, pt.title AS periodo,
                       v.campo, v.prerequisitoids, v.courseids, v.sortorder, v.ordemementas
                  FROM {local_gestaoacademica_curriculo_vinculo} v
                  JOIN {local_gestaoacademica_unidade_curricular} u ON u.id = v.unidadecurricularid
             LEFT JOIN {local_gestaoacademica_unidade_curricular_tipo} t ON t.id = u.tipoid
             LEFT JOIN {local_gestaoacademica_curriculo_modulo_tipo} mt ON mt.id = v.modulotipoid
             LEFT JOIN {local_gestaoacademica_curriculo_periodo_tipo} pt ON pt.id = v.periodotipoid
                 WHERE v.curriculoid = :curriculoid
              ORDER BY v.sortorder ASC, u.title ASC, u.id ASC";
        $saida = [];
        foreach ($DB->get_records_sql($sql, ['curriculoid' => $curriculoid]) as $registro) {
            $saida[] = [
                'id' => (int) $registro->id,
                'nome' => (string) $registro->title,
                'codigo' => (string) ($registro->sigla ?? $registro->title),
                'descricao' => (string) ($registro->description ?? ''),
                'tipo' => (string) ($registro->tipo ?? ''),
                // Nome da modalidade da unidade (Disciplina, Projeto didático...).
                'tiponome' => (string) ($registro->tiponome ?? ''),
                'modulo' => (string) ($registro->modulo ?? ''),
                'periodo' => (string) ($registro->periodo ?? ''),
                'campo' => (string) ($registro->campo ?? ''),
                'prerequisitos' => comum::ids_array($registro->prerequisitoids ?? ''),
                'courseids' => comum::ids_array($registro->courseids ?? ''),
                'cargahoraria' => (float) ($registro->cargahoraria ?? 0),
                'ordemementas' => curriculos::ordem_ementas_gravada($registro->ordemementas ?? null),
            ];
        }
        return $saida;
    }

    /**
     * Reordena itens pela lista de ids: os citados primeiro, na ordem dela; os
     * demais depois, na ordem em que já estavam (por título).
     *
     * @param array $itens itens com a chave `id` (a chave do array é descartada)
     * @param int[] $ids ordem desejada
     * @return array
     */
    private static function ordenar_pelos_ids(array $itens, array $ids): array {
        if (!$ids) {
            return array_values($itens);
        }
        $posicao = array_flip(array_values($ids));
        $lista = array_values($itens);
        $indices = array_keys($lista);
        usort($indices, static function (int $a, int $b) use ($lista, $posicao): int {
            $pa = $posicao[(int) $lista[$a]['id']] ?? PHP_INT_MAX;
            $pb = $posicao[(int) $lista[$b]['id']] ?? PHP_INT_MAX;
            return $pa <=> $pb ?: $a <=> $b;
        });
        return array_map(static fn(int $i) => $lista[$i], $indices);
    }

    /**
     * Cursos do Moodle vinculados a um currículo.
     *
     * A coluna `courseids` do vínculo do currículo é JSON de texto, então a
     * leitura é em PHP. Serve ao filtro por curso acadêmico da tela: a lista de
     * presença e o diário guardam o curso do Moodle, não o curso acadêmico.
     *
     * @param int $curriculoid
     * @return int[]
     */
    private static function cursos_moodle_do_curriculo(int $curriculoid): array {
        global $DB;

        if ($curriculoid <= 0) {
            return [];
        }
        $saida = [];
        $valores = $DB->get_fieldset_select(
            'local_gestaoacademica_curriculo_vinculo',
            'courseids',
            'curriculoid = :curriculoid',
            ['curriculoid' => $curriculoid]
        );
        foreach ($valores as $valor) {
            foreach (comum::ids_array($valor) as $courseid) {
                $saida[$courseid] = $courseid;
            }
        }
        return array_values($saida);
    }


    /**
     * Notas de avaliação da aprendizagem do estudante.
     *
     * `avaliacaoid = 0` é a nota da própria unidade; um id de avaliação é a nota
     * lançada naquela avaliação da unidade. A nota é por unidade didática e por
     * ementa: `ementaid` = 0 é a coluna sem recorte e um id é a ementa da
     * unidade (AGENTS.md §16).
     *
     * @param int $userid
     * @return array lista de ['id','unidadeid','unidade','ementaid','ementa','avaliacaoid','avaliacao','nota']
     */
    public static function avaliacoes(int $userid): array {
        global $DB;

        $comquiz = $DB->get_manager()->table_exists('quiz');
        $joinquiz = $comquiz ? "LEFT JOIN {quiz} q ON q.id = n.quizid" : '';
        $campoquiz = $comquiz ? ", q.name AS quiznome" : '';
        $sql = "SELECT n.id, n.unidadecurricularid, n.ementaid, n.avaliacaoid, n.nota,
                       n.quizid, n.timemodified,
                       u.title AS unidade, e.title AS ementa, a.title AS avaliacao, a.sigla AS avaliacaosigla
                       $campoquiz
                  FROM {local_gestaoacademica_avaliacao_nota} n
                  JOIN {local_gestaoacademica_unidade_curricular} u ON u.id = n.unidadecurricularid
             LEFT JOIN {local_gestaoacademica_unidade_curricular_ementa} e ON e.id = n.ementaid
             LEFT JOIN {local_gestaoacademica_curriculo_avaliacao} a ON a.id = n.avaliacaoid
                  $joinquiz
                 WHERE n.userid = :userid
              ORDER BY u.title ASC, e.title ASC, a.title ASC, n.id ASC";
        $saida = [];
        foreach ($DB->get_records_sql($sql, ['userid' => $userid]) as $registro) {
            $saida[] = [
                'id' => (int) $registro->id,
                'unidadeid' => (int) $registro->unidadecurricularid,
                'unidade' => (string) $registro->unidade,
                'ementaid' => (int) $registro->ementaid,
                'ementa' => (int) $registro->ementaid > 0 ? (string) $registro->ementa : '',
                'avaliacaoid' => (int) $registro->avaliacaoid,
                'avaliacao' => (int) $registro->avaliacaoid > 0
                    ? (string) $registro->avaliacao
                    : get_string('historico_nota_unidade', 'local_gestaoacademica'),
                'sigla' => (int) $registro->avaliacaoid > 0 ? (string) ($registro->avaliacaosigla ?? '') : '',
                'quizid' => (int) ($registro->quizid ?? 0),
                'quiz' => $comquiz && (int) ($registro->quizid ?? 0) > 0 ? (string) ($registro->quiznome ?? '') : '',
                'timemodified' => (int) ($registro->timemodified ?? 0),
                'nota' => $registro->nota === null ? null : (float) $registro->nota,
            ];
        }
        return $saida;
    }

    /**
     * Nota da própria unidade didática (canal `avaliacaoid = 0`).
     *
     * A nota é por unidade didática e por ementa; aqui vale a coluna sem
     * recorte de ementa (`ementaid = 0`), a nota geral da unidade.
     *
     * @param int $userid
     * @param int $unidadeid
     * @return float|null
     */
    public static function nota_unidade(int $userid, int $unidadeid): ?float {
        global $DB;

        $nota = $DB->get_field('local_gestaoacademica_avaliacao_nota', 'nota', [
            'userid' => $userid,
            'unidadecurricularid' => $unidadeid,
            'ementaid' => 0,
            'avaliacaoid' => 0,
        ]);
        return $nota === false || $nota === null ? null : (float) $nota;
    }

    /**
     * Situações acadêmicas gravadas do estudante, por tipo e referência.
     *
     * @param int $userid
     * @return array tiporef → refid → situação
     */
    public static function situacoes_do_usuario(int $userid): array {
        global $DB;

        $mapa = array_fill_keys(self::TIPOS_VALIDOS, []);
        foreach ($DB->get_records(self::TABELA, ['userid' => $userid], 'id', 'id, tiporef, refid, status') as $registro) {
            if (isset($mapa[$registro->tiporef])) {
                $mapa[$registro->tiporef][(int) $registro->refid] = (string) $registro->status;
            }
        }
        return $mapa;
    }

    /**
     * Situação gravada de uma referência, com a situação padrão.
     *
     * Sem linha na tabela a referência ainda não foi avaliada pela gestão:
     * responde "não concluído", como o desenho do recurso.
     *
     * @param array $situacoes mapa de situacoes_do_usuario()
     * @param string $tiporef
     * @param int $refid
     * @return string
     */
    private static function situacao(array $situacoes, string $tiporef, int $refid): string {
        return (string) ($situacoes[$tiporef][$refid] ?? self::STATUS_NAO_CONCLUIDO);
    }

    /**
     * Turmas das subturmas do estudante.
     *
     * @param int $userid
     * @return int[]
     */
    private static function turmas_do_estudante(int $userid): array {
        global $DB;

        $turmas = [];
        $registros = $DB->get_recordset('local_gestaoacademica_subturma', null, 'id', 'id, turmaids, userids');
        foreach ($registros as $subturma) {
            if (!in_array($userid, comum::ids_array($subturma->userids), true)) {
                continue;
            }
            foreach (comum::ids_array($subturma->turmaids) as $turmaid) {
                $turmas[$turmaid] = $turmaid;
            }
        }
        $registros->close();
        return array_values($turmas);
    }

    /**
     * Ementas por unidade didática, resolvidas uma vez.
     *
     * A ementa guarda as unidades em `unidadecurricularids` (JSON), então a
     * mesma ementa aparece em todas as unidades dela. O retorno é indexado pelo
     * id da unidade e, dentro dela, pelo id da ementa.
     *
     * @return array<int, array<int, array{id:int, nome:string, codigo:string}>>
     */
    private static function ementas_por_unidade(): array {
        global $DB;

        static $mapa = null;
        if ($mapa !== null) {
            return $mapa;
        }

        $mapa = [];
        foreach (
            $DB->get_records(
                'local_gestaoacademica_unidade_curricular_ementa',
                null,
                'title ASC, id ASC',
                'id, title, description, unidadecurricularids'
            ) as $ementa
        ) {
            $registro = [
                'id' => (int) $ementa->id,
                'nome' => (string) $ementa->title,
                'codigo' => (string) $ementa->title,
                'descricao' => (string) ($ementa->description ?? ''),
            ];
            foreach (comum::ids_array($ementa->unidadecurricularids) as $unidadeid) {
                $mapa[(int) $unidadeid][(int) $ementa->id] = $registro;
            }
        }
        return $mapa;
    }

    /**
     * Conteúdos curriculares por ementa, resolvidos uma vez.
     *
     * O elemento guarda as ementas em `ementaids` (JSON); o retorno é indexado
     * pelo id da ementa para a tela agrupar os conteúdos sem uma consulta por
     * unidade.
     *
     * @return array<int, array<int, array{id:int, nome:string, codigo:string}>>
     */
    private static function elementos_por_ementa(): array {
        global $DB;

        static $mapa = null;
        if ($mapa !== null) {
            return $mapa;
        }

        $mapa = [];
        foreach (
            $DB->get_records(
                'local_gestaoacademica_unidade_curricular_elemento',
                null,
                'title ASC, id ASC',
                'id, title, description, teoria, pratica, ementaids'
            ) as $elemento
        ) {
            $registro = [
                'id' => (int) $elemento->id,
                'nome' => (string) $elemento->title,
                'codigo' => (string) $elemento->title,
                'descricao' => (string) ($elemento->description ?? ''),
                'teoria' => (bool) ($elemento->teoria ?? false),
                'pratica' => (bool) ($elemento->pratica ?? false),
            ];
            foreach (comum::ids_array($elemento->ementaids) as $ementaid) {
                $mapa[(int) $ementaid][(int) $elemento->id] = $registro;
            }
        }
        return $mapa;
    }

    /**
     * Totais do topo do relatório.
     *
     * @param array $cursos retorno de cursos_academicos()
     * @param array $avaliacoes retorno de avaliacoes()
     * @return array
     */
    private static function resumo(array $cursos, array $avaliacoes): array {
        $resumo = [
            'cursos' => count($cursos),
            'unidades' => 0,
            'ementas' => 0,
            'conteudos' => 0,
            'concluidos' => 0,
            'em_andamento' => 0,
            'avaliacoes' => count($avaliacoes),
        ];
        foreach ($cursos as $curso) {
            foreach ($curso['unidades'] as $unidade) {
                $resumo['unidades']++;
                if ($unidade['situacao'] === self::STATUS_CONCLUIDO) {
                    $resumo['concluidos']++;
                } else if ($unidade['situacao'] === self::STATUS_EM_ANDAMENTO) {
                    $resumo['em_andamento']++;
                }
                foreach ($unidade['ementas'] ?? [] as $ementa) {
                    $resumo['ementas']++;
                    if ($ementa['situacao'] === self::STATUS_CONCLUIDO) {
                        $resumo['concluidos']++;
                    } else if ($ementa['situacao'] === self::STATUS_EM_ANDAMENTO) {
                        $resumo['em_andamento']++;
                    }
                }
                foreach ($unidade['conteudos'] as $conteudo) {
                    $resumo['conteudos']++;
                    if ($conteudo['situacao'] === self::STATUS_CONCLUIDO) {
                        $resumo['concluidos']++;
                    } else if ($conteudo['situacao'] === self::STATUS_EM_ANDAMENTO) {
                        $resumo['em_andamento']++;
                    }
                }
            }
        }
        return $resumo;
    }

    /**
     * Programação das unidades didáticas dos cursos do discente, com os eventos
     * visíveis à sua subturma e a marcação de lista/diário já registrados.
     *
     * @param int $userid discente
     * @param array $cursos cursos de `cursos_academicos()`
     * @param array $listas retorno de `listas_presenca()`
     * @param array $diarios retorno de `diarios()`
     * @return array
     */
    private static function programacao(int $userid, array $cursos, array $listas, array $diarios): array {
        global $DB;

        $cursoids = [];
        $unidadeids = [];
        foreach ($cursos as $curso) {
            $cid = (int) ($curso['id'] ?? 0);
            if ($cid > 0) {
                $cursoids[$cid] = $cid;
            }
            foreach ($curso['unidades'] ?? [] as $unidade) {
                $uid = (int) ($unidade['id'] ?? 0);
                if ($uid > 0) {
                    $unidadeids[$uid] = $uid;
                }
            }
        }
        if (!$unidadeids) {
            return [];
        }

        $minhassubturmas = listas_presenca::subturmas_do_usuario($userid);
        $eventoscomlista = [];
        foreach ($listas as $lista) {
            foreach ($lista['eventos'] ?? [] as $ev) {
                if ((int) ($ev['eventoid'] ?? 0) > 0) {
                    $eventoscomlista[(int) $ev['eventoid']] = true;
                }
            }
        }
        $eventoscomdiario = [];
        foreach ($diarios as $diario) {
            foreach ($diario['eventos'] ?? [] as $ev) {
                if ((int) ($ev['id'] ?? 0) > 0) {
                    $eventoscomdiario[(int) $ev['id']] = true;
                }
            }
        }

        $sql = "SELECT ev.id, ev.name, ev.starttime, ev.endtime, ev.unidadeids, ev.projetoid,
                       ev.cursoid, ev.subturmaids, ev.docenteids, d.data,
                       p.id AS programacaoid, a.id AS agendaid, a.title AS agenda,
                       a.cursoid AS agendacursoid, m.title AS modalidade
                  FROM {" . programacao::TABELA_EVENTO . "} ev
                  JOIN {" . programacao::TABELA_DIA . "} d ON d.id = ev.diaid
                  JOIN {" . programacao::TABELA_PROGRAMACAO . "} p ON p.id = d.programacaoid
                  JOIN {" . programacao::TABELA_AGENDA . "} a ON a.id = p.agendaid
             LEFT JOIN {" . programacao::TABELA_MODALIDADE . "} m ON m.id = a.modalidadeid
                 WHERE a.arquivado = 0
              ORDER BY d.data ASC, ev.starttime ASC, ev.sortorder ASC, ev.id ASC";
        $registros = $DB->get_records_sql($sql);
        if (!$registros) {
            return [];
        }

        $reprogramacoes = listas_presenca::reprogramacoes_por_eventos(array_map('intval', array_keys($registros)));
        $filtrados = [];
        $todosdocentes = [];
        $todossubturmas = [];
        $todosprojetos = [];
        $todasunidades = [];
        foreach ($registros as $ev) {
            $eventoid = (int) $ev->id;
            $cursodoevento = (int) $ev->cursoid ?: (int) $ev->agendacursoid;
            if ($cursodoevento > 0 && !isset($cursoids[$cursodoevento])) {
                continue;
            }
            $evsubturmas = comum::ids_array(json_decode((string) ($ev->subturmaids ?? ''), true));
            if ($evsubturmas && !array_intersect($evsubturmas, $minhassubturmas)
                    && !isset($eventoscomlista[$eventoid]) && !isset($eventoscomdiario[$eventoid])) {
                continue;
            }
            $evunidades = comum::ids_array(json_decode((string) ($ev->unidadeids ?? ''), true));
            $reprog = $reprogramacoes[$eventoid] ?? [];
            $reprogids = comum::ids_array(array_column($reprog, 'unidadeid'));
            $efetivas = array_values(array_unique(array_merge(
                array_intersect($evunidades, $unidadeids),
                array_intersect($reprogids, $unidadeids)
            )));
            if (!$efetivas) {
                continue;
            }
            $docentes = comum::ids_array(json_decode((string) ($ev->docenteids ?? ''), true));
            foreach ($docentes as $did) {
                $todosdocentes[$did] = $did;
            }
            foreach ($evsubturmas as $sid) {
                $todossubturmas[$sid] = $sid;
            }
            if ((int) $ev->projetoid > 0) {
                $todosprojetos[(int) $ev->projetoid] = (int) $ev->projetoid;
            }
            foreach (array_merge($evunidades, $reprogids) as $uid) {
                $todasunidades[$uid] = $uid;
            }
            $filtrados[] = [
                'row' => $ev,
                'cursodoevento' => $cursodoevento,
                'evunidades' => $evunidades,
                'reprogids' => $reprogids,
                'efetivas' => $efetivas,
                'evsubturmas' => $evsubturmas,
                'docentes' => $docentes,
            ];
        }
        if (!$filtrados) {
            return [];
        }

        $nomesdocentes = $todosdocentes ? usuarios::nomes_por_ids(array_values($todosdocentes)) : [];
        $nomessubturmas = $todossubturmas ? self::titulos('local_gestaoacademica_subturma', array_values($todossubturmas)) : [];
        $nomesprojetos = $todosprojetos
            ? self::titulos('local_gestaoacademica_projeto_pedagogico', array_values($todosprojetos)) : [];
        $registrosunidades = $todasunidades
            ? $DB->get_records_list(unidades::TABELA_UNIDADE, 'id', array_values($todasunidades), '', 'id, title, sigla')
            : [];

        $mapunidades = static function (array $ids) use ($registrosunidades): array {
            $itens = [];
            foreach ($ids as $id) {
                if (isset($registrosunidades[$id])) {
                    $itens[] = [
                        'id' => (int) $id,
                        'nome' => (string) $registrosunidades[$id]->title,
                        'sigla' => (string) ($registrosunidades[$id]->sigla ?? ''),
                    ];
                }
            }
            return $itens;
        };

        $saida = [];
        foreach ($filtrados as $item) {
            $ev = $item['row'];
            $eventoid = (int) $ev->id;
            $saida[] = [
                'id' => $eventoid,
                'programacaoid' => (int) $ev->programacaoid,
                'agendaid' => (int) $ev->agendaid,
                'agenda' => (string) $ev->agenda,
                'modalidade' => (string) ($ev->modalidade ?? ''),
                'cursoid' => $item['cursodoevento'],
                'projetoid' => (int) $ev->projetoid,
                'projeto' => (string) ($nomesprojetos[(int) $ev->projetoid] ?? ''),
                'data' => (int) $ev->data,
                'datacalendario' => date('Y-m-d', (int) $ev->data),
                'starttime' => (string) $ev->starttime,
                'endtime' => (string) $ev->endtime,
                'nome' => (string) $ev->name,
                'unidadeids' => $item['evunidades'],
                'unidades' => $mapunidades($item['evunidades']),
                'reprogramadopara' => $mapunidades($item['reprogids']),
                'unidadesefetivas' => $item['efetivas'],
                'subturmas' => self::nomes_dos_ids($nomessubturmas, $item['evsubturmas']),
                'docentes' => self::nomes_dos_ids($nomesdocentes, $item['docentes']),
                'temlista' => isset($eventoscomlista[$eventoid]),
                'temdiario' => isset($eventoscomdiario[$eventoid]),
            ];
        }
        return $saida;
    }

    /**
     * Cronograma de aprendizagem das unidades didáticas dos cursos do discente
     * (`_plano_evento`), com progresso dos conteúdos e competências vinculadas.
     *
     * @param int $userid discente
     * @param array $cursos cursos de `cursos_academicos()`
     * @param array $listas retorno de `listas_presenca()`
     * @param array $diarios retorno de `diarios()`
     * @return array{itens: array, progresso: object, competencias: object, contextos: object}
     */
    private static function planos(int $userid, array $cursos, array $listas, array $diarios): array {
        global $CFG, $DB;

        $paresvalidos = [];
        $cursoids = [];
        $unidadeids = [];
        $conteudoids = [];
        foreach ($cursos as $curso) {
            $cid = (int) ($curso['id'] ?? 0);
            if ($cid <= 0) {
                continue;
            }
            $cursoids[$cid] = $cid;
            foreach ($curso['unidades'] ?? [] as $unidade) {
                $uid = (int) ($unidade['id'] ?? 0);
                if ($uid <= 0) {
                    continue;
                }
                $unidadeids[$uid] = $uid;
                $paresvalidos[$cid . ':' . $uid] = true;
                foreach ($unidade['conteudos'] ?? [] as $conteudo) {
                    $conid = (int) ($conteudo['id'] ?? 0);
                    if ($conid > 0) {
                        $conteudoids[$conid] = $conid;
                    }
                }
            }
        }

        // Progresso de conclusão e competências por conteúdo curricular.
        $progresso = [];
        foreach ($unidadeids as $uid) {
            $progresso[$uid] = situacoes_academicas::progresso_conteudos($userid, $uid);
        }
        $competenciasporconteudo = [];
        // Contextos ocupacionais de cada conteúdo: é a relação gravada no conteúdo
        // curricular, e é o que a aba Ementas e conteúdos mostra.
        $contextosporconteudo = [];
        if ($conteudoids) {
            $elementos = $DB->get_records_list('local_gestaoacademica_unidade_curricular_elemento', 'id',
                array_values($conteudoids), '', 'id, contextoids');
            // Competências herdadas dos contextos ocupacionais de cada conteúdo.
            $herdadas = unidades::competencias_dos_conteudos($elementos);
            foreach ($elementos as $el) {
                $el->competenciaids = $herdadas[(int) $el->id] ?? [];
            }
            $compids = [];
            foreach ($elementos as $el) {
                foreach (comum::ids_array($el->competenciaids) as $compid) {
                    $compids[$compid] = $compid;
                }
            }
            $comps = $compids
                ? $DB->get_records_list(competencias::TABELA_COMPETENCIA, 'id', array_values($compids), 'title ASC',
                    'id, title, sigla, arquivado')
                : [];
            foreach ($elementos as $el) {
                $itenscomp = [];
                foreach (comum::ids_array($el->competenciaids) as $compid) {
                    if (isset($comps[$compid]) && (int) $comps[$compid]->arquivado === 0) {
                        $itenscomp[] = [
                            'id' => (int) $compid,
                            'titulo' => (string) $comps[$compid]->title,
                            'sigla' => (string) ($comps[$compid]->sigla ?? ''),
                        ];
                    }
                }
                $competenciasporconteudo[(int) $el->id] = $itenscomp;
            }
            $ctxids = [];
            foreach ($elementos as $el) {
                foreach (comum::ids_array($el->contextoids ?? '[]') as $ctxid) {
                    $ctxids[$ctxid] = $ctxid;
                }
            }
            $ctxs = $ctxids
                ? $DB->get_records_list(estrutura::TABELA_CONTEXTO, 'id', array_values($ctxids), 'title ASC',
                    'id, title, sigla, arquivado')
                : [];
            foreach ($elementos as $el) {
                $itensctx = [];
                foreach (comum::ids_array($el->contextoids ?? '[]') as $ctxid) {
                    if (isset($ctxs[$ctxid]) && (int) $ctxs[$ctxid]->arquivado === 0) {
                        $itensctx[] = [
                            'id' => (int) $ctxid,
                            'titulo' => (string) $ctxs[$ctxid]->title,
                            'sigla' => (string) ($ctxs[$ctxid]->sigla ?? ''),
                        ];
                    }
                }
                $contextosporconteudo[(int) $el->id] = $itensctx;
            }
        }

        if (!$cursoids || !$unidadeids) {
            return [
                'itens' => [],
                'progresso' => (object) $progresso,
                'competencias' => (object) $competenciasporconteudo,
                'contextos' => (object) $contextosporconteudo,
            ];
        }

        [$inc, $pc] = $DB->get_in_or_equal(array_values($cursoids), SQL_PARAMS_NAMED, 'plc');
        [$inu, $pu] = $DB->get_in_or_equal(array_values($unidadeids), SQL_PARAMS_NAMED, 'plu');
        $linhas = $DB->get_records_select(
            planos_aprendizagem::TABELA_EVENTO,
            "cursoid $inc AND unidadeid $inu",
            $pc + $pu,
            'id ASC'
        );
        $linhas = array_values(array_filter(
            $linhas,
            static fn(\stdClass $l): bool => isset($paresvalidos[(int) $l->cursoid . ':' . (int) $l->unidadeid])
        ));
        if (!$linhas) {
            return [
                'itens' => [],
                'progresso' => (object) $progresso,
                'competencias' => (object) $competenciasporconteudo,
                'contextos' => (object) $contextosporconteudo,
            ];
        }

        $minhassubturmas = listas_presenca::subturmas_do_usuario($userid);
        $presencaem = [];
        $eventoscomlista = [];
        foreach ($listas as $lista) {
            foreach ($lista['eventos'] ?? [] as $ev) {
                $eid = (int) ($ev['eventoid'] ?? 0);
                if ($eid <= 0) {
                    continue;
                }
                $eventoscomlista[$eid] = true;
                if (($presencaem[$eid] ?? '') !== 'P') {
                    $presencaem[$eid] = (string) $lista['presenca'];
                }
            }
        }
        $eventoscomdiario = [];
        foreach ($diarios as $diario) {
            foreach ($diario['eventos'] ?? [] as $ev) {
                $eid = (int) ($ev['id'] ?? 0);
                if ($eid > 0) {
                    $eventoscomdiario[$eid] = true;
                }
            }
        }

        $eventoids = array_values(array_unique(array_map(static fn($l): int => (int) $l->eventoid, $linhas)));
        $sectionids = array_values(array_unique(array_map(static fn($l): int => (int) $l->sectionid, $linhas)));
        $courseids = array_values(array_unique(array_map(static fn($l): int => (int) $l->courseid, $linhas)));
        $metids = [];
        $emids = [];
        $conids = [];
        $avids = [];
        foreach ($linhas as $l) {
            foreach (comum::ids_array($l->metodologiaids) as $id) {
                $metids[$id] = $id;
            }
            foreach (comum::ids_array($l->ementaids) as $id) {
                $emids[$id] = $id;
            }
            foreach (comum::ids_array($l->conteudoids) as $id) {
                $conids[$id] = $id;
            }
            if ((int) ($l->avaliacaoid ?? 0) > 0) {
                $avids[(int) $l->avaliacaoid] = (int) $l->avaliacaoid;
            }
        }

        // Eventos da programação (só os de agenda ativa).
        $eventos = [];
        if ($eventoids) {
            [$ine, $pe] = $DB->get_in_or_equal($eventoids, SQL_PARAMS_NAMED, 'ple');
            $sql = "SELECT ev.id, ev.name, ev.starttime, ev.endtime, ev.subturmaids, d.data, a.title AS agenda
                      FROM {" . programacao::TABELA_EVENTO . "} ev
                      JOIN {" . programacao::TABELA_DIA . "} d ON d.id = ev.diaid
                      JOIN {" . programacao::TABELA_PROGRAMACAO . "} p ON p.id = d.programacaoid
                      JOIN {" . programacao::TABELA_AGENDA . "} a ON a.id = p.agendaid
                     WHERE a.arquivado = 0 AND ev.id $ine";
            foreach ($DB->get_records_sql($sql, $pe) as $ev) {
                $sub = comum::ids_array(json_decode((string) ($ev->subturmaids ?? ''), true));
                if ($sub && !array_intersect($sub, $minhassubturmas)
                        && !isset($eventoscomlista[(int) $ev->id]) && !isset($eventoscomdiario[(int) $ev->id])) {
                    continue;
                }
                $eventos[(int) $ev->id] = [
                    'nome' => (string) $ev->name,
                    'data' => (int) $ev->data,
                    'datacalendario' => date('Y-m-d', (int) $ev->data),
                    'starttime' => (string) $ev->starttime,
                    'endtime' => (string) $ev->endtime,
                    'agenda' => (string) $ev->agenda,
                ];
            }
        }

        // Tópicos dos cursos do Moodle.
        require_once($CFG->dirroot . '/course/lib.php');
        $courses = $courseids ? $DB->get_records_list('course', 'id', $courseids, '', 'id, fullname, format') : [];
        $sections = $sectionids ? $DB->get_records_list('course_sections', 'id', $sectionids, '', 'id, section, name, course') : [];
        $topicos = [];
        foreach ($sections as $sec) {
            $course = $courses[(int) $sec->course] ?? null;
            if (!$course) {
                continue;
            }
            $formato = course_get_format($course);
            $topicos[(int) $sec->id] = [
                'courseid' => (int) $course->id,
                'curso' => format_string((string) $course->fullname),
                'numero' => (int) $sec->section,
                'nome' => (string) $formato->get_section_name($sec),
            ];
        }

        $metodologias = $metids
            ? $DB->get_records_list(metodologias::TABELA, 'id', array_values($metids), '', 'id, title, sigla') : [];
        $ementas = $emids
            ? $DB->get_records_list(diarios::TABELA_EMENTA, 'id', array_values($emids), '', 'id, title') : [];
        $conteudos = $conids
            ? $DB->get_records_list(diarios::TABELA_ELEMENTO, 'id', array_values($conids), '', 'id, title') : [];
        $avaliacoes = $avids
            ? $DB->get_records_list(curriculos::TABELA_AVALIACAO, 'id', array_values($avids), '', 'id, title, sigla') : [];

        $maparotulos = static function (array $ids, array $mapa, bool $comsigla = false): array {
            $out = [];
            foreach ($ids as $id) {
                if (isset($mapa[$id])) {
                    $item = ['id' => (int) $id, 'titulo' => (string) $mapa[$id]->title];
                    if ($comsigla) {
                        $item['sigla'] = (string) ($mapa[$id]->sigla ?? '');
                    }
                    $out[] = $item;
                }
            }
            return $out;
        };

        $itens = [];
        foreach ($linhas as $linha) {
            $eid = (int) $linha->eventoid;
            $sid = (int) $linha->sectionid;
            if (!isset($eventos[$eid], $topicos[$sid])) {
                continue;
            }
            $av = (int) ($linha->avaliacaoid ?? 0);
            $itens[] = [
                'id' => (int) $linha->id,
                'cursoid' => (int) $linha->cursoid,
                'unidadeid' => (int) $linha->unidadeid,
                'courseid' => $topicos[$sid]['courseid'],
                'curso' => $topicos[$sid]['curso'],
                'sectionid' => $sid,
                'topiconumero' => $topicos[$sid]['numero'],
                'topico' => $topicos[$sid]['nome'],
                'eventoid' => $eid,
                'evento' => $eventos[$eid]['nome'],
                'data' => $eventos[$eid]['data'],
                'datacalendario' => $eventos[$eid]['datacalendario'],
                'starttime' => $eventos[$eid]['starttime'],
                'endtime' => $eventos[$eid]['endtime'],
                'agenda' => $eventos[$eid]['agenda'],
                'metodologias' => $maparotulos(comum::ids_array($linha->metodologiaids), $metodologias, true),
                'ementas' => $maparotulos(comum::ids_array($linha->ementaids), $ementas),
                'conteudos' => $maparotulos(comum::ids_array($linha->conteudoids), $conteudos),
                'avaliacao' => ($av > 0 && isset($avaliacoes[$av])) ? [
                    'id' => $av,
                    'titulo' => (string) $avaliacoes[$av]->title,
                    'sigla' => (string) ($avaliacoes[$av]->sigla ?? ''),
                ] : null,
                'presenca' => $presencaem[$eid] ?? '',
                'temdiario' => isset($eventoscomdiario[$eid]),
            ];
        }
        usort($itens, static fn(array $a, array $b): int =>
            [$a['data'], $a['starttime'], $a['topiconumero'], $a['id']]
                <=> [$b['data'], $b['starttime'], $b['topiconumero'], $b['id']]);

        return [
            'itens' => $itens,
            'progresso' => (object) $progresso,
            'competencias' => (object) $competenciasporconteudo,
            'contextos' => (object) $contextosporconteudo,
        ];
    }

    /**
     * Diários de rotina dos cursos do discente, filtrando os registros pelas
     * turmas e subturmas do discente (e trazendo unidades, legendas, fluxo e pareceres).
     *
     * @param int $userid discente
     * @param array $cursos cursos de `cursos_academicos()`
     * @return array
     */
    private static function rotinas(int $userid, array $cursos): array {
        global $DB;

        $cursoids = array_values(array_filter(array_map(static fn(array $c): int => (int) ($c['id'] ?? 0), $cursos)));
        if (!$cursoids) {
            return [];
        }

        [$inc, $pc] = $DB->get_in_or_equal($cursoids, SQL_PARAMS_NAMED, 'rtc');
        $pc['modalidade'] = rotinas::MODALIDADE;
        $sql = "SELECT r.id AS rotinaid, r.enqueteid, r.cursoid, r.dias,
                       e.title, e.timecreated, e.arquivadaem, e.usermodified,
                       t.title AS tiponome, rm.title AS modalidadenome, c.title AS cursonome
                  FROM {" . rotinas::TABELA . "} r
                  JOIN {" . enquetes::TABELA_ENQUETE . "} e ON e.id = r.enqueteid
             LEFT JOIN {" . enquetes::TABELA_TIPO . "} t ON t.id = r.tipoid
             LEFT JOIN {" . rotinas::TABELA_MODALIDADE . "} rm ON rm.id = e.modalidadeid
             LEFT JOIN {" . cursos::TABELA_CURSO . "} c ON c.id = r.cursoid
                 WHERE e.modalidade = :modalidade AND r.cursoid $inc
              ORDER BY e.timecreated DESC, e.id DESC";
        $rotinas = $DB->get_records_sql($sql, $pc);
        if (!$rotinas) {
            return [];
        }

        $rotinaids = array_map(static fn(\stdClass $r): int => (int) $r->rotinaid, array_values($rotinas));
        [$inr, $pr] = $DB->get_in_or_equal($rotinaids, SQL_PARAMS_NAMED, 'rtr');
        $registros = $DB->get_records_select(rotinas::TABELA_REGISTRO, "rotinaid $inr", $pr,
            'data DESC, sortorder ASC, id ASC');
        if (!$registros) {
            return [];
        }

        $turmasaluno = self::turmas_do_aluno($userid);
        $subturmasaluno = listas_presenca::subturmas_do_usuario($userid);
        $porrotina = [];
        $turmaids = [];
        $subturmaids = [];
        $unidadeids = [];
        foreach ($registros as $reg) {
            $turmaid = (int) $reg->turmaid;
            if ($turmaid > 0 && !in_array($turmaid, $turmasaluno, true)) {
                continue;
            }
            $subs = comum::ids_array($reg->subturmaids);
            if ($subs && !array_intersect($subs, $subturmasaluno)) {
                continue;
            }
            if ($turmaid > 0) {
                $turmaids[$turmaid] = $turmaid;
            }
            foreach ($subs as $sid) {
                $subturmaids[$sid] = $sid;
            }
            $uids = comum::ids_array($reg->unidadeids);
            foreach ($uids as $uid) {
                $unidadeids[$uid] = $uid;
            }
            $porrotina[(int) $reg->rotinaid][] = [
                'row' => $reg,
                'turmaid' => $turmaid,
                'subturmaids' => $subs,
                'unidadeids' => $uids,
            ];
        }
        if (!$porrotina) {
            return [];
        }

        $nomesturmas = $turmaids ? self::titulos('local_gestaoacademica_turma', array_values($turmaids)) : [];
        $nomessubturmas = $subturmaids ? self::titulos('local_gestaoacademica_subturma', array_values($subturmaids)) : [];
        $registrosunidades = $unidadeids
            ? $DB->get_records_list(unidades::TABELA_UNIDADE, 'id', array_values($unidadeids), '', 'id, title, sigla')
            : [];

        $enqueteids = [];
        $criadorids = [];
        foreach ($rotinas as $r) {
            if (isset($porrotina[(int) $r->rotinaid])) {
                $enqueteids[] = (int) $r->enqueteid;
                if ((int) $r->usermodified > 0) {
                    $criadorids[(int) $r->usermodified] = (int) $r->usermodified;
                }
            }
        }
        $fluxos = $enqueteids ? tarefas::fluxo_por_enquetes($enqueteids) : [];
        $pareceres = relatorios::pareceres_por_enquete();
        $criadores = $criadorids ? usuarios::nomes_por_ids(array_values($criadorids)) : [];

        $saida = [];
        foreach ($rotinas as $r) {
            $rid = (int) $r->rotinaid;
            if (!isset($porrotina[$rid])) {
                continue;
            }
            $eid = (int) $r->enqueteid;
            $etapas = $fluxos[$eid]['etapas'] ?? [];
            $diasraw = json_decode((string) ($r->dias ?? ''), true);
            $dias = is_array($diasraw) ? array_values(array_filter(array_map('strval', $diasraw))) : [];
            $itensreg = [];
            foreach ($porrotina[$rid] as $item) {
                $reg = $item['row'];
                $legendasraw = json_decode((string) ($reg->legendas ?? ''), true);
                if (is_array($legendasraw) && $legendasraw) {
                    $legendas = array_values(array_map(static fn($l): array => [
                        'id' => (int) ($l['id'] ?? 0),
                        'title' => (string) ($l['title'] ?? ''),
                        'sigla' => (string) ($l['sigla'] ?? ''),
                    ], array_filter($legendasraw, 'is_array')));
                } else {
                    $legendas = (int) $reg->legendaid > 0 ? [[
                        'id' => (int) $reg->legendaid,
                        'title' => (string) $reg->legendatitle,
                        'sigla' => (string) $reg->legendasigla,
                    ]] : [];
                }
                $unidadesreg = [];
                foreach ($item['unidadeids'] as $uid) {
                    if (isset($registrosunidades[$uid])) {
                        $unidadesreg[] = [
                            'id' => (int) $uid,
                            'nome' => (string) $registrosunidades[$uid]->title,
                            'sigla' => (string) ($registrosunidades[$uid]->sigla ?? ''),
                        ];
                    }
                }
                $itensreg[] = [
                    'id' => (int) $reg->id,
                    'data' => (int) $reg->data,
                    'datacalendario' => date('Y-m-d', (int) $reg->data),
                    'descricao' => (string) ($reg->descricao ?? ''),
                    'legendas' => $legendas,
                    'turmaid' => $item['turmaid'],
                    'turma' => (string) ($nomesturmas[$item['turmaid']] ?? ''),
                    'subturmas' => self::nomes_dos_ids($nomessubturmas, $item['subturmaids']),
                    'unidadeids' => $item['unidadeids'],
                    'unidades' => $unidadesreg,
                ];
            }
            $saida[] = [
                'id' => $eid,
                'rotinaid' => $rid,
                'title' => (string) $r->title,
                'modalidadenome' => (string) ($r->modalidadenome ?? ''),
                'tiponome' => (string) ($r->tiponome ?? ''),
                'cursoid' => (int) $r->cursoid,
                'curso' => (string) ($r->cursonome ?? ''),
                'dias' => $dias,
                'criadopor' => (string) ($criadores[(int) $r->usermodified] ?? ''),
                'timecreated' => (int) $r->timecreated,
                'arquivada' => (int) $r->arquivadaem > 0,
                'arquivadaem' => (int) $r->arquivadaem,
                'etapaatual' => $fluxos[$eid]['atual'] ?? null,
                'etapasconcluidas' => count(array_filter($etapas, static fn(array $et): bool =>
                    $et['situacao'] === tarefas::CONCLUIDA)),
                'etapastotal' => count($etapas),
                'pareceres' => $pareceres[$eid] ?? [],
                'registros' => $itensreg,
            ];
        }
        return $saida;
    }
}
