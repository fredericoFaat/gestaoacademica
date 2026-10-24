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
 * Tarefas do fluxo das enquetes (AGENTS.md §11).
 *
 * O tipo de enquete define a fila: uma ou mais tarefas de análise, em ordem,
 * e no máximo uma de arquivamento, sempre por último. Encaminhar uma enquete
 * copia a fila do tipo para as etapas daquela enquete (snapshot): editar o
 * tipo depois não muda o fluxo das enquetes já encaminhadas.
 *
 * A etapa pendente de menor ordem é a "etapa atual" — é ela que define quem
 * recebe a enquete e quem pode concluí-la.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tarefas {
    /** Tabela das tarefas do tipo (modelo do fluxo). */
    public const TABELA_TAREFA = 'local_gestaoacademica_enquete_tarefa';
    /** Tabela das etapas da enquete (snapshot do fluxo). */
    public const TABELA_ETAPA = 'local_gestaoacademica_enquete_etapa';

    /** Tarefa de análise. */
    public const ANALISE = 'analise';
    /** Tarefa de arquivamento. */
    public const ARQUIVAMENTO = 'arquivamento';

    /** Etapa ainda não concluída. */
    public const PENDENTE = 'pendente';
    /** Etapa concluída pelo responsável. */
    public const CONCLUIDA = 'concluida';

    /** Limite de tarefas por tipo, só para barrar payload absurdo. */
    private const MAX_TAREFAS = 50;

    /**
     * Valida a fila recebida e devolve a lista normalizada na ordem final.
     *
     * Regras do pedido: 1+ tarefas de análise, exatamente 1 de arquivamento e o
     * arquivamento sempre por último. Cada tarefa precisa de um responsável.
     *
     * @param mixed $tarefas lista de {tipo, userid}
     * @return array<int, array{tipo: string, userid: int}>
     */
    public static function normalizar($tarefas): array {
        if (!is_array($tarefas)) {
            throw new \moodle_exception('erro_tarefa_analise_obrigatoria', 'local_gestaoacademica');
        }
        $saida = [];
        $arquivamento = null;
        foreach ($tarefas as $item) {
            if (!is_array($item)) {
                continue;
            }
            $tipo = (string) ($item['tipo'] ?? '');
            $userid = (int) ($item['userid'] ?? 0);
            // Linha em branco do formulário (sem tipo e sem usuário) não é tarefa.
            if ($tipo === '' && $userid <= 0) {
                continue;
            }
            if (!in_array($tipo, [self::ANALISE, self::ARQUIVAMENTO], true)) {
                throw new \moodle_exception('erro_tarefa_tipo_invalido', 'local_gestaoacademica');
            }
            if ($userid <= 0) {
                throw new \moodle_exception('erro_tarefa_sem_usuario', 'local_gestaoacademica');
            }
            if ($tipo === self::ARQUIVAMENTO) {
                if ($arquivamento !== null) {
                    throw new \moodle_exception('erro_tarefa_arquivamento_unico', 'local_gestaoacademica');
                }
                $arquivamento = $userid;
                continue;
            }
            // Análise depois do arquivamento inverteria a ordem do fluxo.
            if ($arquivamento !== null) {
                throw new \moodle_exception('erro_tarefa_arquivamento_ultima', 'local_gestaoacademica');
            }
            $saida[] = ['tipo' => self::ANALISE, 'userid' => $userid];
        }
        if (!$saida) {
            throw new \moodle_exception('erro_tarefa_analise_obrigatoria', 'local_gestaoacademica');
        }
        if ($arquivamento === null) {
            throw new \moodle_exception('erro_tarefa_arquivamento_obrigatorio', 'local_gestaoacademica');
        }
        $saida[] = ['tipo' => self::ARQUIVAMENTO, 'userid' => $arquivamento];
        if (count($saida) > self::MAX_TAREFAS) {
            throw new \moodle_exception('erro_tarefa_tipo_invalido', 'local_gestaoacademica');
        }
        self::validar_usuarios(array_column($saida, 'userid'));
        return $saida;
    }

    /**
     * Garante que todos os responsáveis existem e não estão excluídos.
     *
     * @param int[] $userids
     */
    private static function validar_usuarios(array $userids): void {
        global $DB;
        $ids = array_values(array_unique(array_map('intval', $userids)));
        if (!$ids) {
            throw new \moodle_exception('erro_tarefa_sem_usuario', 'local_gestaoacademica');
        }
        $encontrados = $DB->get_fieldset_select('user', 'id', 'deleted = 0 AND id IN (' . implode(',', $ids) . ')');
        if (count($encontrados) !== count($ids)) {
            throw new \moodle_exception('erro_tarefa_sem_usuario', 'local_gestaoacademica');
        }
    }

    /**
     * Tarefas de um tipo, na ordem do fluxo, com o nome do responsável.
     *
     * @param int $tipoid
     * @return array
     */
    public static function listar_tarefas(int $tipoid): array {
        global $DB;
        $registros = $DB->get_records(self::TABELA_TAREFA, ['tipoid' => $tipoid], 'ordem ASC, id ASC');
        $nomes = self::nomes_usuarios(array_map(static fn($registro): int => (int) $registro->userid, $registros));
        $saida = [];
        foreach ($registros as $registro) {
            $saida[] = [
                'id' => (int) $registro->id,
                'tipoid' => (int) $registro->tipoid,
                'ordem' => (int) $registro->ordem,
                'tipo' => (string) $registro->tipo,
                'userid' => (int) $registro->userid,
                'usuario' => $nomes[(int) $registro->userid] ?? '',
            ];
        }
        return $saida;
    }

    /**
     * Substitui a fila de um tipo pela lista recebida (já normalizada).
     *
     * @param int $tipoid
     * @param mixed $tarefas lista de {tipo, userid}
     * @param int $userid quem gravou
     * @return int total de tarefas gravadas
     */
    public static function salvar_tarefas(int $tipoid, $tarefas, int $userid): int {
        global $DB;
        $lista = self::normalizar($tarefas);
        if ($tipoid <= 0) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }

        $transacao = $DB->start_delegated_transaction();
        self::gravar_tarefas($tipoid, $lista, $userid);
        $transacao->allow_commit();
        return count($lista);
    }

    /**
     * Grava a fila sem abrir transação (quem chama controla a transação).
     *
     * @param int $tipoid
     * @param array $lista já normalizada
     * @param int $userid
     */
    private static function gravar_tarefas(int $tipoid, array $lista, int $userid): void {
        global $DB;
        $DB->delete_records(self::TABELA_TAREFA, ['tipoid' => $tipoid]);
        $agora = time();
        foreach (array_values($lista) as $indice => $tarefa) {
            $DB->insert_record(self::TABELA_TAREFA, (object) [
                'tipoid' => $tipoid,
                'ordem' => $indice + 1,
                'tipo' => $tarefa['tipo'],
                'userid' => (int) $tarefa['userid'],
                'timecreated' => $agora,
                'timemodified' => $agora,
                'usermodified' => $userid,
            ]);
        }
    }

    /**
     * Copia a fila do tipo para as etapas de uma enquete recém-encaminhada.
     *
     * @param int $tipoid
     * @param int $enqueteid
     * @param int $userid quem encaminhou
     * @return int total de etapas criadas
     */
    public static function copiar_para_enquete(int $tipoid, int $enqueteid, int $userid): int {
        global $DB;
        $tarefas = $DB->get_records(self::TABELA_TAREFA, ['tipoid' => $tipoid], 'ordem ASC, id ASC');
        if (!$tarefas) {
            // Tipo sem fila não pode encaminhar: o fluxo não teria por onde começar.
            throw new \moodle_exception('erro_tipo_sem_tarefas', 'local_gestaoacademica');
        }
        // Fila sem arquivamento não pode iniciar nova enquete.
        $temArquivamento = false;
        foreach ($tarefas as $tarefa) {
            if ($tarefa->tipo === self::ARQUIVAMENTO) {
                $temArquivamento = true;
                break;
            }
        }
        if (!$temArquivamento) {
            throw new \moodle_exception('erro_tarefa_arquivamento_obrigatorio', 'local_gestaoacademica');
        }
        $agora = time();
        $criadas = 0;
        foreach ($tarefas as $tarefa) {
            if ($DB->record_exists(self::TABELA_ETAPA, ['enqueteid' => $enqueteid, 'ordem' => (int) $tarefa->ordem])) {
                continue;
            }
            $DB->insert_record(self::TABELA_ETAPA, (object) [
                'enqueteid' => $enqueteid,
                'ordem' => (int) $tarefa->ordem,
                'tipo' => (string) $tarefa->tipo,
                'userid' => (int) $tarefa->userid,
                'situacao' => self::PENDENTE,
                'timecreated' => $agora,
                'timeconcluida' => 0,
                'timemodified' => $agora,
                'usermodified' => $userid,
            ]);
            $criadas++;
        }
        return $criadas;
    }

    /**
     * Etapas de uma enquete, na ordem do fluxo.
     *
     * @param int $enqueteid
     * @return array
     */
    public static function listar_etapas(int $enqueteid): array {
        global $DB;
        $registros = $DB->get_records(self::TABELA_ETAPA, ['enqueteid' => $enqueteid], 'ordem ASC, id ASC');
        $nomes = self::nomes_usuarios(array_map(static fn($registro): int => (int) $registro->userid, $registros));
        return array_map(static fn($registro): array => self::formatar_etapa($registro, $nomes), array_values($registros));
    }

    /**
     * Fluxo completo de várias enquetes em uma consulta (listas de Análise/Arquivo).
     *
     * @param int[] $enqueteids
     * @return array<int, array{etapas: array, atual: array|null}>
     */
    public static function fluxo_por_enquetes(array $enqueteids): array {
        global $DB;
        $ids = array_values(array_unique(array_filter(array_map('intval', $enqueteids), static fn(int $id): bool => $id > 0)));
        $saida = [];
        foreach ($ids as $id) {
            $saida[$id] = ['etapas' => [], 'atual' => null];
        }
        if (!$ids) {
            return $saida;
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'enq');
        $registros = $DB->get_records_select(self::TABELA_ETAPA, "enqueteid $insql", $params,
            'enqueteid ASC, ordem ASC, id ASC');
        $nomes = self::nomes_usuarios(array_map(static fn($registro): int => (int) $registro->userid, $registros));
        foreach ($registros as $registro) {
            $enqueteid = (int) $registro->enqueteid;
            $etapa = self::formatar_etapa($registro, $nomes);
            $saida[$enqueteid]['etapas'][] = $etapa;
            if ($etapa['situacao'] === self::PENDENTE && $saida[$enqueteid]['atual'] === null) {
                $saida[$enqueteid]['atual'] = $etapa;
            }
        }
        return $saida;
    }

    /**
     * Etapa atual com o nome do responsável, para as telas mostrarem quem a tem.
     *
     * @param int $enqueteid
     * @return array|null
     */
    public static function etapa_atual_detalhada(int $enqueteid): ?array {
        $etapa = self::etapa_atual($enqueteid);
        if (!$etapa) {
            return null;
        }
        $nomes = self::nomes_usuarios([(int) $etapa->userid]);
        return self::formatar_etapa($etapa, $nomes);
    }

    /**
     * Formata uma etapa para o formato consumido pelas telas.
     *
     * @param \stdClass $registro
     * @param array<int, string> $nomes id => nome
     * @return array
     */
    private static function formatar_etapa(\stdClass $registro, array $nomes): array {
        return [
            'id' => (int) $registro->id,
            'enqueteid' => (int) $registro->enqueteid,
            'ordem' => (int) $registro->ordem,
            'tipo' => (string) $registro->tipo,
            'userid' => (int) $registro->userid,
            'usuario' => $nomes[(int) $registro->userid] ?? '',
            'situacao' => (string) $registro->situacao,
            'timeconcluida' => (int) $registro->timeconcluida,
        ];
    }

    /**
     * Etapa pendente de menor ordem: a vez de quem está nela.
     *
     * @param int $enqueteid
     * @return \stdClass|null
     */
    public static function etapa_atual(int $enqueteid): ?\stdClass {
        global $DB;
        $registros = $DB->get_records(self::TABELA_ETAPA, [
            'enqueteid' => $enqueteid,
            'situacao' => self::PENDENTE,
        ], 'ordem ASC, id ASC', '*', 0, 1);
        return $registros ? reset($registros) : null;
    }

    /**
     * Indica se o usuário pode concluir a etapa atual (do tipo pedido).
     *
     * @param int $enqueteid
     * @param int $userid
     * @param string|null $tipo restringe a análise ou ao arquivamento
     * @return bool
     */
    public static function pode_concluir(int $enqueteid, int $userid, ?string $tipo = null): bool {
        $etapa = self::etapa_atual($enqueteid);
        if (!$etapa || (int) $etapa->userid !== $userid) {
            return false;
        }
        return $tipo === null || $etapa->tipo === $tipo;
    }

    /**
     * Marca uma etapa como concluída.
     *
     * @param int $etapaid
     * @param int $userid quem concluiu
     */
    public static function concluir_etapa(int $etapaid, int $userid): void {
        global $DB;
        $agora = time();
        $DB->update_record(self::TABELA_ETAPA, (object) [
            'id' => $etapaid,
            'situacao' => self::CONCLUIDA,
            'timeconcluida' => $agora,
            'timemodified' => $agora,
            'usermodified' => $userid,
        ]);
    }

    /**
     * Tipos em que o usuário é responsável por alguma análise.
     *
     * @param int $userid
     * @return int[]
     */
    public static function tipos_com_analise_do_usuario(int $userid): array {
        global $DB;
        return array_map('intval', $DB->get_fieldset_select(
            self::TABELA_TAREFA,
            'tipoid',
            'tipo = :tipo AND userid = :userid',
            ['tipo' => self::ANALISE, 'userid' => $userid],
        ));
    }

    /**
     * Tipos em que o usuário é responsável pela tarefa de arquivamento.
     *
     * @param int $userid
     * @return int[]
     */
    public static function tipos_com_arquivamento_do_usuario(int $userid): array {
        global $DB;
        return array_map('intval', $DB->get_fieldset_select(
            self::TABELA_TAREFA,
            'tipoid',
            'tipo = :tipo AND userid = :userid',
            ['tipo' => self::ARQUIVAMENTO, 'userid' => $userid],
        ));
    }

    /**
     * Enquetes em que o usuário tem alguma etapa (pendente ou concluída).
     *
     * @param int $userid
     * @return \stdClass[] id => etapa (a de menor ordem do usuário)
     */
    public static function etapas_do_usuario(int $userid): array {
        global $DB;
        $sql = "SELECT t.*
                  FROM {" . self::TABELA_ETAPA . "} t
                  JOIN (SELECT enqueteid, MIN(ordem) AS ordem
                          FROM {" . self::TABELA_ETAPA . "}
                         WHERE userid = :userid
                      GROUP BY enqueteid) primeira
                    ON primeira.enqueteid = t.enqueteid AND primeira.ordem = t.ordem
                 WHERE t.userid = :userid2";
        return $DB->get_records_sql($sql, ['userid' => $userid, 'userid2' => $userid]);
    }

    /**
     * Enquetes cuja etapa atual é do usuário e do tipo pedido.
     *
     * @param int $userid
     * @param string $tipo
     * @return array<int, \stdClass> enqueteid => etapa atual
     */
    public static function etapas_atuais_do_usuario(int $userid, string $tipo): array {
        global $DB;
        $sql = "SELECT e.id AS enqueteid, t.*
                  FROM {" . self::TABELA_ETAPA . "} t
                  JOIN {" . enquetes::TABELA_ENQUETE . "} e ON e.id = t.enqueteid
                 WHERE t.userid = :userid
                   AND t.tipo = :tipo
                   AND t.situacao = :situacao
                   AND t.ordem = (SELECT MIN(t2.ordem)
                                    FROM {" . self::TABELA_ETAPA . "} t2
                                   WHERE t2.enqueteid = t.enqueteid AND t2.situacao = :situacao2)";
        $saida = [];
        foreach ($DB->get_records_sql($sql, [
            'userid' => $userid,
            'tipo' => $tipo,
            'situacao' => self::PENDENTE,
            'situacao2' => self::PENDENTE,
        ]) as $registro) {
            $saida[(int) $registro->enqueteid] = $registro;
        }
        return $saida;
    }

    /**
     * Nomes completos de usuários por id.
     *
     * @param int[] $ids
     * @return array<int, string> id => nome
     */
    private static function nomes_usuarios(array $ids): array {
        global $DB;
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
        if (!$ids) {
            return [];
        }
        $campos = 'id, firstname, lastname, firstnamephonetic, lastnamephonetic, middlename, alternatename';
        $usuarios = $DB->get_records_list('user', 'id', $ids, '', $campos);
        $nomes = [];
        foreach ($usuarios as $usuario) {
            $nomes[(int) $usuario->id] = fullname($usuario);
        }
        return $nomes;
    }
}
