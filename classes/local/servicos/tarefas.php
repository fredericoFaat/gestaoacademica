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
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tarefas {
    /** Tabela das tarefas do tipo (modalidade do fluxo). */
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

    /** Tamanho máximo do texto de um item de check-list, como na modalidade (§11). */
    public const MAX_ITEM_CHECKLIST = 500;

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
        $ids = comum::ids_array($userids);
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
        $nomes = usuarios::nomes_por_ids(array_map(static fn($registro): int => (int) $registro->userid, $registros));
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
     * A modalidade de fluxo está marcada como "Fora do fluxo"?
     *
     * @param int $tipoid
     * @return bool
     */
    public static function fora_do_fluxo(int $tipoid): bool {
        global $DB;
        return $tipoid > 0 && (int) $DB->get_field(enquetes::TABELA_TIPO, 'forafluxo', ['id' => $tipoid]) === 1;
    }

    /**
     * Acompanhamento de um registro novo, pela modalidade de fluxo (§11).
     *
     * Com a modalidade marcada "Fora do fluxo" a fila continua valendo — a
     * análise e o arquivamento seguem para os responsáveis, inclusive quando o
     * analista é quem encaminhou. O que muda é o acompanhamento: quem encaminha
     * (usermodified) fica como origem e não acompanha o registro na saída; o
     * acompanhante escolhido — participante de algum grupo, e não o próprio
     * usuário — o acompanha pela caixa de saída. A regra vale **só para o
     * formulário** (modalidade `informe`): aviso, enquete, lista de presença e
     * diários seguem o fluxo normal mesmo com a modalidade de fluxo marcada. É
     * validada **antes** da gravação, para o erro não deixar registro pela metade.
     *
     * @param int $tipoid modalidade de fluxo do registro
     * @param string $modalidade modalidade do registro (`informe`, `enquete`...)
     * @param array $dados payload com `acompanhanteid`
     * @param int $userid quem encaminha
     * @param int[] $aceitos ids aceitos além dos participantes de grupo — os membros
     *                       da subturma do informe em lote (`informes::salvar_lote()`);
     *                       nunca vem do payload
     * @return array{semfluxo: int, acompanhanteid: int}
     */
    public static function acompanhamento(int $tipoid, string $modalidade, array $dados, int $userid,
            array $aceitos = []): array {
        global $DB;
        if ($modalidade !== informes::MODALIDADE || !self::fora_do_fluxo($tipoid)) {
            return ['semfluxo' => 0, 'acompanhanteid' => 0];
        }
        $acompanhanteid = (int) ($dados['acompanhanteid'] ?? 0);
        if ($acompanhanteid <= 0) {
            throw new \moodle_exception('erro_fluxo_acompanhante_obrigatorio', 'local_gestaoacademica');
        }
        if ($acompanhanteid === $userid) {
            throw new \moodle_exception('erro_fluxo_acompanhante_proprio', 'local_gestaoacademica');
        }
        $permitido = in_array($acompanhanteid, $aceitos, true)
            || in_array($acompanhanteid, usuarios::ids_em_grupos(), true);
        if (!$permitido
                || !$DB->record_exists('user', ['id' => $acompanhanteid, 'deleted' => 0, 'suspended' => 0])) {
            throw new \moodle_exception('erro_fluxo_acompanhante_invalido', 'local_gestaoacademica');
        }
        return ['semfluxo' => 1, 'acompanhanteid' => $acompanhanteid];
    }

    /**
     * Acompanhante gravado no registro (0 quando segue o fluxo normal).
     *
     * A trilha de auditoria registra só o id (§10).
     *
     * @param int $enqueteid
     * @return int
     */
    public static function acompanhante_gravado(int $enqueteid): int {
        global $DB;
        $registro = $DB->get_record(enquetes::TABELA_ENQUETE, ['id' => $enqueteid], 'semfluxo, acompanhanteid');
        return $registro && !empty($registro->semfluxo) ? (int) $registro->acompanhanteid : 0;
    }

    /**
     * Grava o acompanhamento no registro recém-encaminhado e registra a entrega.
     *
     * Chamado dentro da transação da gravação, depois da entrega da etapa
     * inicial. O movimento registra que o registro foi para a caixa de saída do
     * acompanhante: a saída dele o lê pelo `acompanhanteid`, sem linha na `_caixa`.
     *
     * @param int $enqueteid
     * @param array $acompanhamento resultado de acompanhamento()
     * @param int $userid quem encaminhou
     */
    public static function aplicar_acompanhamento(int $enqueteid, array $acompanhamento, int $userid): void {
        global $DB;
        if (empty($acompanhamento['semfluxo'])) {
            return;
        }
        $DB->update_record(enquetes::TABELA_ENQUETE, (object) [
            'id' => $enqueteid,
            'semfluxo' => 1,
            'acompanhanteid' => (int) $acompanhamento['acompanhanteid'],
        ]);
        caixas::registrar_acompanhamento($enqueteid, (int) $acompanhamento['acompanhanteid'], $userid);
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
        $temarquivamento = false;
        foreach ($tarefas as $tarefa) {
            if ($tarefa->tipo === self::ARQUIVAMENTO) {
                $temarquivamento = true;
                break;
            }
        }
        if (!$temarquivamento) {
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
        $nomes = usuarios::nomes_por_ids(array_map(static fn($registro): int => (int) $registro->userid, $registros));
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
        $ids = comum::ids_array($enqueteids);
        $saida = [];
        foreach ($ids as $id) {
            $saida[$id] = ['etapas' => [], 'atual' => null];
        }
        if (!$ids) {
            return $saida;
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'enq');
        $registros = $DB->get_records_select(
            self::TABELA_ETAPA,
            "enqueteid $insql",
            $params,
            'enqueteid ASC, ordem ASC, id ASC'
        );
        $nomes = usuarios::nomes_por_ids(array_map(static fn($registro): int => (int) $registro->userid, $registros));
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
        $nomes = usuarios::nomes_por_ids([(int) $etapa->userid]);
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
        if (!$etapa) {
            return false;
        }
        if ((int) $etapa->userid !== $userid && !self::gestor_atua_no_fluxo($enqueteid, $userid)) {
            return false;
        }
        return $tipo === null || $etapa->tipo === $tipo;
    }

    /**
     * Modalidades em que o gestor do Moodle atua em qualquer etapa (§15): as que
     * o Relatório analisa e arquiva pela linha dos Cadastrados.
     */
    public const MODALIDADES_GESTOR_ATUA = ['enquete', 'informe', 'publicacao', 'lista_presenca', 'diario', 'rotina'];

    /**
     * O gestor do Moodle atua na etapa atual de **qualquer** enquete, formulário,
     * aviso, lista de presença, diário de instrução ou diário de rotina (§15).
     *
     * Pelo Relatório (Analisar/Arquivar dos Cadastrados), o administrador do site
     * ou quem tem `local/gestaoacademica:manage` (o **Gestor**, não o Gestor
     * acadêmico) analisa — parecer, check-list e conclusão — ou arquiva o registro
     * mesmo sem ser o responsável pela etapa. Vale só para as modalidades de
     * `MODALIDADES_GESTOR_ATUA` (os seis relatórios de fluxo).
     *
     * @param int $enqueteid
     * @param int $userid
     * @return bool
     */
    public static function gestor_atua_no_fluxo(int $enqueteid, int $userid): bool {
        global $DB;
        if ($userid <= 0) {
            return false;
        }
        $modalidade = (string) $DB->get_field(enquetes::TABELA_ENQUETE, 'modalidade', ['id' => $enqueteid]);
        if (!in_array($modalidade, self::MODALIDADES_GESTOR_ATUA, true)) {
            return false;
        }
        return is_siteadmin($userid)
            || \local_gestaoacademica\local\capabilities::can_for(\local_gestaoacademica\local\capabilities::MANAGE, $userid);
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
        foreach (
            $DB->get_records_sql($sql, [
            'userid' => $userid,
            'tipo' => $tipo,
            'situacao' => self::PENDENTE,
            'situacao2' => self::PENDENTE,
            ]) as $registro
        ) {
            $saida[(int) $registro->enqueteid] = $registro;
        }
        return $saida;
    }

    /**
     * Modalidade do registro (informe, publicacao, enquete...).
     *
     * Usada pela trilha de auditoria: a mesma check-list e o mesmo fluxo servem
     * modalidades diferentes, e a entidade da trilha é a tabela lógica do
     * registro (§10).
     *
     * @param int $enqueteid
     * @return string
     */
    public static function modalidade(int $enqueteid): string {
        global $DB;
        return (string) ($DB->get_field(enquetes::TABELA_ENQUETE, 'modalidade', ['id' => $enqueteid]) ?: '');
    }

    /**
     * Check-list gravada no registro (snapshot), na ordem dos itens.
     *
     * O snapshot vive na coluna `checklist` da enquete e serve às modalidades que
     * usam check-list (informe e aviso): os itens são copiados da modalidade no
     * encaminhamento e o texto nunca é reescrito por quem marca (§11).
     *
     * @param int $enqueteid
     * @return array<int, array{ordem: int, texto: string, cumprido: bool}>
     */
    public static function checklist(int $enqueteid): array {
        global $DB, $USER;
        $registro = $DB->get_record(enquetes::TABELA_ENQUETE, ['id' => $enqueteid],
            'id, checklist, modalidade, usermodified, semfluxo, acompanhanteid');
        if (!$registro) {
            return [];
        }
        $itens = json_decode((string) ($registro->checklist ?? ''), true);
        if (!is_array($itens)) {
            return [];
        }
        // Informe: cada item tem uma marcação por participante — quem encaminhou
        // e cada analista do fluxo — e só fica feito com todas marcadas (§11).
        // O aviso segue com a marcação única do analista.
        $participantes = (string) $registro->modalidade === informes::MODALIDADE
            ? self::participantes_checklist($registro)
            : [];
        $saida = [];
        foreach ($itens as $item) {
            if (!is_array($item)) {
                continue;
            }
            $texto = trim((string) ($item['texto'] ?? ''));
            if ($texto === '') {
                continue;
            }
            $linha = [
                'ordem' => (int) ($item['ordem'] ?? (count($saida) + 1)),
                'texto' => $texto,
                'cumprido' => !empty($item['cumprido']),
                // Quando a marcação do item mudou (0 = nunca): o modal do formulário
                // sinaliza o item alterado desde a última leitura (§11).
                'alteradoem' => (int) ($item['alteradoem'] ?? 0),
                'marcas' => [],
            ];
            if ($participantes) {
                $gravadas = is_array($item['marcas'] ?? null) ? $item['marcas'] : null;
                $todas = true;
                foreach ($participantes as $participante) {
                    // Snapshot anterior às marcações por participante: o item já
                    // cumprido vale como marcado por todos.
                    $marcado = $gravadas === null
                        ? $linha['cumprido']
                        : !empty($gravadas[(string) $participante['userid']]);
                    $todas = $todas && $marcado;
                    $linha['marcas'][] = $participante + [
                        'marcado' => $marcado,
                        'propria' => (int) $participante['userid'] === (int) $USER->id,
                    ];
                }
                $linha['cumprido'] = $todas;
            }
            $saida[] = $linha;
        }
        return $saida;
    }

    /**
     * Quem marca a check-list do informe: quem encaminhou e os analistas do fluxo.
     *
     * Um id por pessoa, na ordem do fluxo: quem encaminhou e também analisa tem
     * uma marcação só, com os dois papéis no rótulo.
     *
     * @param \stdClass $registro linha da `_enquete` (id e usermodified)
     * @return array<int, array{userid: int, nome: string, papel: string}>
     */
    private static function participantes_checklist(\stdClass $registro): array {
        global $DB;
        $papeis = [];
        // Sem fluxo o informe não tem analistas e quem encaminhou não o acompanha:
        // a marcação é do acompanhante (§11).
        if (!empty($registro->semfluxo)) {
            $acompanhante = (int) ($registro->acompanhanteid ?? 0);
            if ($acompanhante > 0) {
                $papeis[$acompanhante] = ['Acompanha'];
            }
        } else {
            $criador = (int) ($registro->usermodified ?? 0);
            if ($criador > 0) {
                $papeis[$criador] = ['Encaminhou'];
            }
        }
        $etapas = $DB->get_records(self::TABELA_ETAPA,
            ['enqueteid' => (int) $registro->id, 'tipo' => self::ANALISE], 'ordem ASC', 'id, userid');
        foreach ($etapas as $etapa) {
            $uid = (int) $etapa->userid;
            if ($uid <= 0) {
                continue;
            }
            $papeis[$uid] = $papeis[$uid] ?? [];
            if (!in_array('Analista', $papeis[$uid], true)) {
                $papeis[$uid][] = 'Analista';
            }
        }
        if (!$papeis) {
            return [];
        }
        $nomes = [];
        foreach ($DB->get_records_list('user', 'id', array_keys($papeis)) as $usuario) {
            $nomes[(int) $usuario->id] = fullname($usuario);
        }
        $saida = [];
        foreach ($papeis as $uid => $lista) {
            $saida[] = [
                'userid' => $uid,
                'nome' => $nomes[$uid] ?? get_string('usuario_removido', 'local_gestaoacademica'),
                'papel' => implode(' e ', $lista),
            ];
        }
        return $saida;
    }

    /**
     * Quem encaminhou o informe marca a própria coluna da check-list até o arquivamento.
     *
     * @param int $enqueteid
     * @param int $userid
     * @return bool
     */
    public static function pode_marcar_checklist_criador(int $enqueteid, int $userid): bool {
        global $DB;
        $registro = $DB->get_record(enquetes::TABELA_ENQUETE, ['id' => $enqueteid],
            'id, modalidade, usermodified, arquivadaem, checklist, semfluxo, acompanhanteid');
        // Sem fluxo, quem marca é o acompanhante (quem encaminhou não o acompanha).
        $responsavel = $registro && !empty($registro->semfluxo)
            ? (int) $registro->acompanhanteid
            : (int) ($registro->usermodified ?? 0);
        return $registro
            && (string) $registro->modalidade === informes::MODALIDADE
            && (int) $registro->arquivadaem === 0
            && $userid > 0
            && $responsavel === $userid
            && self::checklist($enqueteid) !== [];
    }

    /**
     * Normaliza os itens de uma check-list recebida pronta, no formato do snapshot.
     *
     * Vale para os itens vindos da modalidade (sem `cumprido`) e para o snapshot já
     * pronto da importação de CSV (com o `cumprido` de cada item), sempre
     * renumerando a ordem e descartando texto vazio.
     *
     * @param mixed $itens lista de {texto, cumprido?} ou de textos
     * @return array<int, array{ordem: int, texto: string, cumprido: bool}>
     */
    public static function normalizar_checklist($itens): array {
        $saida = [];
        foreach (is_array($itens) ? $itens : [] as $item) {
            $texto = trim((string) (is_array($item) ? ($item['texto'] ?? '') : $item));
            if ($texto === '') {
                continue;
            }
            $saida[] = [
                'ordem' => count($saida) + 1,
                'texto' => \core_text::substr($texto, 0, self::MAX_ITEM_CHECKLIST),
                'cumprido' => !empty($item['cumprido']),
            ];
        }
        return $saida;
    }

    /**
     * Indica se o usuário pode marcar os itens: é o responsável pela etapa atual.
     *
     * A decisão é a mesma das demais ações do fluxo (§15): quem tem a etapa
     * atual de análise é quem trabalha o registro. Concluídas todas as análises o
     * registro está "analisado" e a check-list vira registro do que foi
     * conferido — o responsável pelo arquivamento não a altera mais.
     *
     * @param int $enqueteid
     * @param int $userid
     * @return bool
     */
    public static function pode_marcar_checklist(int $enqueteid, int $userid): bool {
        global $DB;
        if (!$DB->record_exists(enquetes::TABELA_ENQUETE, ['id' => $enqueteid])) {
            return false;
        }
        if ((int) $DB->get_field(enquetes::TABELA_ENQUETE, 'arquivadaem', ['id' => $enqueteid]) > 0) {
            return false;
        }
        return self::pode_concluir($enqueteid, $userid, self::ANALISE);
    }

    /**
     * Marca ou desmarca itens da check-list do registro.
     *
     * Só o responsável pela etapa atual marca (§15) e a gravação altera apenas o
     * `cumprido`: o texto vem do snapshot e não é reescrito pelo cliente.
     *
     * @param int $enqueteid
     * @param mixed $itens lista de {ordem, cumprido}
     * @param int $userid
     * @return array check-list já atualizada
     */
    public static function checklist_atualizar(int $enqueteid, $itens, int $userid): array {
        global $DB;
        $analista = self::pode_marcar_checklist($enqueteid, $userid);
        if (!$analista && !self::pode_marcar_checklist_criador($enqueteid, $userid)) {
            throw new \moodle_exception('erro_checklist_nao_permitida', 'local_gestaoacademica');
        }
        $atuais = self::checklist($enqueteid);
        if (!$atuais) {
            throw new \moodle_exception('erro_checklist_vazia', 'local_gestaoacademica');
        }
        $marcados = [];
        foreach (is_array($itens) ? $itens : [] as $item) {
            if (is_array($item)) {
                // `marcado` é a marcação do próprio usuário; `cumprido` fica aceito
                // para o aviso e para clientes antigos.
                $valor = array_key_exists('marcado', $item) ? $item['marcado'] : ($item['cumprido'] ?? false);
                $marcados[(int) ($item['ordem'] ?? 0)] = !empty($valor);
            }
        }
        $novos = [];
        foreach ($atuais as $item) {
            // Ordem desconhecida é ignorada: o cliente não cria nem apaga item (§11).
            if ($item['marcas']) {
                // Informe: o usuário só muda a própria marcação; as dos outros
                // participantes ficam como estavam.
                $marcas = [];
                $mudou = false;
                foreach ($item['marcas'] as $marca) {
                    $uid = (int) $marca['userid'];
                    $valor = $marca['marcado'];
                    if ($uid === $userid && array_key_exists($item['ordem'], $marcados)) {
                        $mudou = $mudou || $marcados[$item['ordem']] !== (bool) $valor;
                        $valor = $marcados[$item['ordem']];
                    }
                    if ($valor) {
                        $marcas[(string) $uid] = true;
                    }
                }
                $novos[] = [
                    'ordem' => $item['ordem'],
                    'texto' => $item['texto'],
                    'cumprido' => count($marcas) === count($item['marcas']),
                    'marcas' => (object) $marcas,
                    'alteradoem' => $mudou ? time() : (int) $item['alteradoem'],
                ];
                continue;
            }
            if (array_key_exists($item['ordem'], $marcados)) {
                if ($marcados[$item['ordem']] !== (bool) $item['cumprido']) {
                    $item['alteradoem'] = time();
                }
                $item['cumprido'] = $marcados[$item['ordem']];
            }
            unset($item['marcas']);
            $novos[] = $item;
        }
        $DB->set_field(
            enquetes::TABELA_ENQUETE,
            'checklist',
            json_encode($novos, JSON_UNESCAPED_UNICODE),
            ['id' => $enqueteid]
        );
        // Formulário: a marcação acende o selo "Nova informação" para os demais
        // participantes na Caixa (§11).
        if (self::modalidade($enqueteid) === informes::MODALIDADE) {
            informes::registrar_alteracao($enqueteid, $userid);
        }
        return self::checklist($enqueteid);
    }
}
