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
 * Caixas das enquetes e execução do fluxo por tarefas (AGENTS.md §11).
 *
 * Fluxo: encaminhada ao grupo → entrada dos destinatários → respondida →
 * entrada do responsável pela primeira tarefa de análise → ... → entrada do
 * responsável pelo arquivamento. Cada conclusão marca a etapa como concluída e
 * entrega a enquete à etapa seguinte; a última encerra o fluxo (arquivadaem).
 *
 * Cada mudança grava uma linha em movimento (histórico simples, sem cadeia SHA-256).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class caixas {
    /** Tabela de caixa por usuário. */
    public const TABELA_CAIXA = 'local_gestaoacademica_caixa';
    /** Tabela de histórico de movimentos. */
    public const TABELA_MOVIMENTO = 'local_gestaoacademica_movimento';

    /** Caixa de entrada do usuário destinatário. */
    public const ENTRADA = 'entrada';
    /** Caixa de saída do respondente. */
    public const SAIDA = 'saida';
    /** Caixa de trabalho concluído: enquete que o usuário já analisou ou arquivou. */
    public const ARQUIVAMENTO = 'arquivamento';
    /** Boletim: posts de publicação entregues a todos os usuários depois do arquivamento. */
    public const BOLETIM = 'boletim';

    /** Origem dos itens do fluxo de enquete/informe. */
    public const ORIGEM_ENQUETE = 'enquete';
    /** Origem dos posts de publicação entregues no boletim. */
    public const ORIGEM_PUBLICACAO = 'publicacao';

    /**
     * Entrega a enquete a todos os usuários dos grupos. Chamado no encaminhamento.
     *
     * Usa o snapshot userids de cada grupo e grava uma linha por usuário, sem repetir.
     * Devolve quantas caixas novas foram criadas (0 quando a entrega já estava feita).
     *
     * @param int $enqueteid
     * @param int[] $groupids
     * @param int $userid quem encaminhou
     * @return int total de caixas criadas
     */
    public static function entregar_ao_grupo(int $enqueteid, array $groupids, int $userid): int {
        $criadas = 0;
        foreach (gestor::usuarios_de_grupos($groupids) as $uid) {
            if (self::criar_entrada($enqueteid, (int) $uid, $userid, false)) {
                $criadas++;
            }
        }
        return $criadas;
    }

    /**
     * Entrega as enquetes em andamento do grupo a quem entrou nele depois do encaminhamento.
     *
     * A entrega no encaminhamento é um snapshot (§11): quem era incluído no grupo depois
     * não recebia a enquete já encaminhada, embora passasse a ser destinatário dela — a
     * resposta revalida a participação atual no grupo. Como o grupo é a única origem da
     * lista de destinatários, a entrega é refeita quando o grupo é salvo.
     *
     * Só entram as enquetes ainda respondíveis (não arquivadas e com o encerramento no
     * futuro) e quem já tem qualquer linha na caixa — por exemplo, quem já respondeu e
     * voltou ao grupo — não recebe outra.
     *
     * @param int $grupoid
     * @param int[] $userids usuários que entraram no grupo
     * @param int $feitopor quem salvou o grupo
     * @return int total de caixas criadas
     */
    public static function entregar_novos_membros(int $grupoid, array $userids, int $feitopor): int {
        global $DB;
        $userids = comum::ids_array($userids);
        if ($grupoid <= 0 || !$userids) {
            return 0;
        }
        // As enquetes em andamento são poucas: decodificar o snapshot de grupos aqui é
        // mais seguro do que um LIKE na coluna JSON, que casaria [16] com [116].
        $abertas = $DB->get_records_select(enquetes::TABELA_ENQUETE,
            'modalidade = :modalidade AND arquivadaem = 0 AND datafim >= :agora',
            ['modalidade' => 'enquete', 'agora' => time()], '', 'id, groupids');
        $criadas = 0;
        foreach ($abertas as $enquete) {
            if (!in_array($grupoid, comum::ids_array($enquete->groupids), true)) {
                continue;
            }
            foreach ($userids as $uid) {
                if (self::criar_entrada((int) $enquete->id, (int) $uid, $feitopor, true)) {
                    $criadas++;
                }
            }
        }
        return $criadas;
    }

    /**
     * Retira a enquete da caixa de quem saiu do grupo antes de responder.
     *
     * O convite deixou de fazer sentido: fora do grupo, a resposta é recusada (§11).
     * Só saem as linhas de entrada de quem não respondeu (responder transforma a linha
     * em saída, então quem já respondeu nem tem entrada). Ficam as de quem continua
     * destinatário por outro grupo da mesma enquete e a de quem é o responsável pela
     * etapa atual — a entrada da análise é trabalho, não convite.
     *
     * Não grava movimentação: o que mudou foi o grupo, não o fluxo da enquete, e a
     * gravação do grupo já entra na trilha de auditoria (§10).
     *
     * @param int $grupoid
     * @param int[] $userids usuários que saíram do grupo
     * @return int total de linhas removidas
     */
    public static function retirar_removidos(int $grupoid, array $userids): int {
        global $DB;
        $userids = comum::ids_array($userids);
        if ($grupoid <= 0 || !$userids) {
            return 0;
        }
        // Só as linhas de entrada desses usuários: as do restante da caixa não entram.
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'uid');
        $params['caixa'] = self::ENTRADA;
        $params['modalidade'] = 'enquete';
        $sql = "SELECT c.id, c.enqueteid, c.userid, e.groupids
                  FROM {" . self::TABELA_CAIXA . "} c
                  JOIN {" . enquetes::TABELA_ENQUETE . "} e ON e.id = c.enqueteid
                 WHERE c.caixa = :caixa AND c.userid $insql AND e.modalidade = :modalidade";
        $removidas = 0;
        $cache = [];
        foreach ($DB->get_records_sql($sql, $params) as $linha) {
            $enqueteid = (int) $linha->enqueteid;
            $groupids = comum::ids_array($linha->groupids);
            if (!in_array($grupoid, $groupids, true)) {
                continue;
            }
            if (!isset($cache[$enqueteid])) {
                // Quem também está em outro grupo da enquete continua destinatário.
                $outros = array_values(array_filter($groupids, static fn(int $id): bool => $id !== $grupoid));
                $etapa = tarefas::etapa_atual($enqueteid);
                $cache[$enqueteid] = [
                    'destinatarios' => gestor::usuarios_de_grupos($outros),
                    'etapa' => $etapa ? (int) $etapa->userid : 0,
                ];
            }
            if (in_array((int) $linha->userid, $cache[$enqueteid]['destinatarios'], true)
                || (int) $linha->userid === $cache[$enqueteid]['etapa']) {
                continue;
            }
            $DB->delete_records(self::TABELA_CAIXA, ['id' => (int) $linha->id]);
            $removidas++;
        }
        return $removidas;
    }

    /**
     * Entrega o registro (enquete ou informe) à primeira etapa do fluxo.
     *
     * @param int $enqueteid
     * @param int $feitopor quem encaminhou
     * @return int 1 quando criou a caixa, 0 quando não havia etapa ou já existia
     */
    public static function entregar_etapa_inicial(int $enqueteid, int $feitopor): int {
        return self::entregar_etapa(tarefas::etapa_atual($enqueteid), $enqueteid, $feitopor);
    }

    /**
     * Entrega a enquete à caixa de entrada do responsável por uma etapa.
     *
     * Não duplica: se o usuário já tem a linha de entrada, nada é gravado.
     *
     * @param \stdClass|null $etapa
     * @param int $enqueteid
     * @param int $feitopor quem movimentou
     * @return int 1 quando criou a caixa, 0 quando não havia etapa ou já existia
     */
    private static function entregar_etapa(?\stdClass $etapa, int $enqueteid, int $feitopor): int {
        if (!$etapa) {
            return 0;
        }
        // Etapa sem responsável (o usuário foi removido por privacidade): não há
        // caixa a entregar. Sem essa guarda a linha nasceria para o usuário 0.
        return self::criar_entrada($enqueteid, (int) $etapa->userid, $feitopor, false) ? 1 : 0;
    }

    /**
     * Cria a linha de entrada do usuário para a enquete e registra o movimento.
     *
     * @param int $enqueteid
     * @param int $userid
     * @param int $feitopor quem entregou
     * @param bool $qualquerlinha true quando basta já existir qualquer linha do usuário
     *        (entrada, saída ou arquivamento) para não entregar de novo
     * @return bool true quando criou a linha
     */
    private static function criar_entrada(int $enqueteid, int $userid, int $feitopor, bool $qualquerlinha): bool {
        global $DB;
        if ($userid <= 0) {
            return false;
        }
        $condicao = ['enqueteid' => $enqueteid, 'userid' => $userid];
        if (!$qualquerlinha) {
            $condicao['caixa'] = self::ENTRADA;
        }
        if ($DB->record_exists(self::TABELA_CAIXA, $condicao)) {
            return false;
        }
        $agora = time();
        $DB->insert_record(self::TABELA_CAIXA, (object) [
            'enqueteid' => $enqueteid,
            'userid' => $userid,
            'caixa' => self::ENTRADA,
            'origem' => self::ORIGEM_ENQUETE,
            'origemid' => $enqueteid,
            'timecreated' => $agora,
            'timemodified' => $agora,
        ]);
        self::registrar_movimento($enqueteid, $userid, null, self::ENTRADA, $feitopor);
        return true;
    }

    /**
     * Dados de uma enquete para a tela de resposta, sempre a partir da caixa do usuário.
     *
     * O acesso é negado quando o usuário não tem linha na caixa: o vínculo com a
     * enquete vem do servidor, nunca do id enviado pelo cliente.
     *
     * @param int $enqueteid
     * @param int $userid
     * @return array
     */
    public static function obter(int $enqueteid, int $userid): array {
        global $DB;
        $registro = $DB->get_record(self::TABELA_CAIXA, [
            'enqueteid' => $enqueteid,
            'userid' => $userid,
            'caixa' => self::ENTRADA,
        ]);
        if (!$registro) {
            throw new \moodle_exception('erro_enquete_nao_disponivel', 'local_gestaoacademica');
        }
        // Quem já respondeu não responde de novo: a entrada que sobra é de análise.
        if ($DB->record_exists(self::TABELA_CAIXA, [
            'enqueteid' => $enqueteid,
            'userid' => $userid,
            'caixa' => self::SAIDA,
        ])) {
            throw new \moodle_exception('erro_enquete_ja_respondida', 'local_gestaoacademica');
        }
        $enquete = $DB->get_record(enquetes::TABELA_ENQUETE, ['id' => $enqueteid], '*', MUST_EXIST);
        $informe = (string) $enquete->modalidade === informes::MODALIDADE;
        // Publicação não é respondida: o conteúdo vai para a análise do fluxo, não
        // para uma resposta da Caixa. Recusar aqui evita procurar modelo de enquete
        // no id do modelo de publicação.
        if (in_array((string) $enquete->modalidade, [publicacoes::MODALIDADE, listas_presenca::MODALIDADE], true)) {
            throw new \moodle_exception('erro_enquete_nao_disponivel', 'local_gestaoacademica');
        }
        // Informe não tem modelo nem perguntas: a tela mostra descrição e anexo.
        $perguntas = [];
        if (!$informe) {
            $modelo = $DB->get_record(enquetes::TABELA_MODELO, ['id' => $enquete->modeloid], '*', MUST_EXIST);
            $perguntas = json_decode((string) $modelo->perguntas, true) ?: [];
        }
        return [
            'enquete' => [
                'id' => (int) $enquete->id,
                'name' => (string) $enquete->name,
                'code' => (string) $enquete->code,
                'modalidade' => (string) ($enquete->modalidade ?? 'enquete'),
                'description' => (string) ($enquete->description ?? ''),
                'datainicio' => (int) $enquete->datainicio,
                'datafim' => (int) $enquete->datafim,
                'anonima' => (bool) $enquete->anonima,
                'caixa' => (string) $registro->caixa,
                'situacao' => self::situacao($enquete),
                'disponivel' => self::disponivel($enquete),
            ],
            'perguntas' => $perguntas,
            'arquivo' => $informe ? informes::arquivo_info($enqueteid) : null,
        ];
    }

    /**
     * Histórico de movimentações da enquete para o próprio usuário.
     *
     * Autoriza por linha de caixa ou por etapa do fluxo: o arquivista não tem
     * caixa de entrada da enquete, mas precisa ver o histórico no detalhe.
     *
     * @param int $enqueteid
     * @param int $userid
     * @return array
     */
    public static function historico(int $enqueteid, int $userid): array {
        global $DB;
        $existe = $DB->record_exists_select(self::TABELA_CAIXA,
            'enqueteid = :enqueteid AND userid = :userid',
            ['enqueteid' => $enqueteid, 'userid' => $userid]);
        if (!$existe) {
            $existe = $DB->record_exists(tarefas::TABELA_ETAPA, ['enqueteid' => $enqueteid, 'userid' => $userid]);
        }
        if (!$existe) {
            throw new \moodle_exception('erro_enquete_nao_disponivel', 'local_gestaoacademica');
        }
        $enquete = $DB->get_record(enquetes::TABELA_ENQUETE, ['id' => $enqueteid], '*', MUST_EXIST);
        $registros = $DB->get_records(self::TABELA_MOVIMENTO,
            ['enqueteid' => $enqueteid, 'userid' => $userid], 'timecreated ASC, id ASC');
        $movimentos = [];
        foreach ($registros as $registro) {
            $movimentos[] = [
                'id' => (int) $registro->id,
                'origem' => $registro->origem === null ? null : (string) $registro->origem,
                'destino' => (string) $registro->destino,
                'timecreated' => (int) $registro->timecreated,
            ];
        }
        // Nomes só para quem participa do fluxo (tem etapa na enquete). O
        // respondente vê etapa, situação e datas, mas não quem analisa: os nomes
        // são removidos aqui, não apenas escondidos na tela.
        $participa = $DB->record_exists(tarefas::TABELA_ETAPA, [
            'enqueteid' => $enqueteid, 'userid' => $userid,
        ]);
        $etapas = tarefas::listar_etapas($enqueteid);
        $etapaatual = tarefas::etapa_atual_detalhada($enqueteid);
        $criador = usuarios::por_ids([(int) $enquete->usermodified]);
        $criadopor = $participa ? ($criador[0]['nome'] ?? '') : '';
        if (!$participa) {
            foreach ($etapas as &$etapa) {
                $etapa['usuario'] = '';
                $etapa['userid'] = 0;
            }
            unset($etapa);
            if ($etapaatual) {
                $etapaatual['usuario'] = '';
                $etapaatual['userid'] = 0;
            }
        }
        $informe = (string) $enquete->modalidade === informes::MODALIDADE;
        return [
            'enquete' => [
                'id' => (int) $enquete->id,
                'name' => (string) $enquete->name,
                'code' => (string) $enquete->code,
                'modalidade' => (string) ($enquete->modalidade ?? 'enquete'),
                'description' => (string) ($enquete->description ?? ''),
                'datainicio' => (int) $enquete->datainicio,
                'datafim' => (int) $enquete->datafim,
                'anonima' => (bool) $enquete->anonima,
                'situacao' => self::situacao($enquete),
                'respondida' => $DB->record_exists(self::TABELA_CAIXA, [
                    'enqueteid' => $enqueteid, 'userid' => $userid, 'caixa' => self::SAIDA,
                ]),
                'timecreated' => (int) $enquete->timecreated,
                'criadopor' => $criadopor,
            ],
            'arquivo' => $informe ? informes::arquivo_info($enqueteid) : null,
            // Mapa do fluxo no drawer Detalhes: etapas e responsável atual. Sem
            // pareceres de propósito — a opinião da análise não é da Caixa (§12).
            'etapas' => $etapas,
            'etapaatual' => $etapaatual,
            'nomesvisiveis' => $participa,
            'movimentos' => $movimentos,
        ];
    }

    /**
     * Situação da enquete em relação à janela de resposta.
     *
     * Devolve 'aguardando' antes de datainicio, 'encerrada' depois de datafim e
     * 'aberta' no intervalo. Datas vazias (0) não restringem o lado.
     *
     * @param \stdClass $enquete
     * @return string aguardando|aberta|encerrada
     */
    public static function situacao(\stdClass $enquete): string {
        $agora = time();
        if (!empty($enquete->datainicio) && $agora < (int) $enquete->datainicio) {
            return 'aguardando';
        }
        if (!empty($enquete->datafim) && $agora > (int) $enquete->datafim) {
            return 'encerrada';
        }
        return 'aberta';
    }

    /**
     * Indica se a enquete está no período de resposta.
     *
     * @param \stdClass $enquete
     * @return bool
     */
    public static function disponivel(\stdClass $enquete): bool {
        return self::situacao($enquete) === 'aberta';
    }

    /**
     * Enquetes com etapa de arquivamento do usuário, para a seção Arquivo.
     *
     * Pendente: a etapa atual é o arquivamento dele e a enquete ainda não foi
     * finalizada. Arquivado: a enquete já tem arquivadaem (todas as etapas concluídas).
     *
     * @param int $userid
     * @return array
     */
    public static function arquivadas(int $userid): array {
        global $DB;
        $sql = "SELECT t.id AS etapaid, t.timemodified, t.timeconcluida, e.id AS enqueteid, e.name, e.code,
                       e.datainicio, e.datafim, e.arquivadaem, e.modalidade, e.description
                  FROM {" . tarefas::TABELA_ETAPA . "} t
                  JOIN {" . enquetes::TABELA_ENQUETE . "} e ON e.id = t.enqueteid
                 WHERE t.userid = :userid AND t.tipo = :tipo
              ORDER BY e.name";
        $saida = [];
        foreach ($DB->get_records_sql($sql, ['userid' => $userid, 'tipo' => tarefas::ARQUIVAMENTO]) as $registro) {
            $saida[] = [
                'id' => (int) $registro->etapaid,
                'enqueteid' => (int) $registro->enqueteid,
                'name' => (string) $registro->name,
                'code' => (string) $registro->code,
                'modalidade' => (string) ($registro->modalidade ?? 'enquete'),
                'description' => (string) ($registro->description ?? ''),
                'datainicio' => (int) $registro->datainicio,
                'datafim' => (int) $registro->datafim,
                'timemodified' => (int) ($registro->timeconcluida ?: $registro->timemodified),
                'status' => (int) $registro->arquivadaem > 0 ? 'arquivado' : 'pendente',
            ];
        }
        // Fluxo completo e etapa atual de cada enquete, em uma consulta só.
        $fluxos = tarefas::fluxo_por_enquetes(array_column($saida, 'enqueteid'));
        foreach ($saida as &$item) {
            $etapas = $fluxos[$item['enqueteid']]['etapas'] ?? [];
            $atual = $fluxos[$item['enqueteid']]['atual'] ?? null;
            $item['etapas'] = $etapas;
            $item['etapaatual'] = $atual;
            // A permissão sai do próprio fluxo já carregado: antes era uma consulta
            // (etapa_atual) por linha da lista.
            $item['podearquivar'] = $item['status'] !== 'arquivado'
                && $atual !== null
                && (int) $atual['userid'] === $userid
                && $atual['tipo'] === tarefas::ARQUIVAMENTO;
            $item['etapastotal'] = count($etapas);
            $item['etapasconcluidas'] = count(array_filter($etapas,
                static fn(array $etapa): bool => $etapa['situacao'] === tarefas::CONCLUIDA));
        }
        unset($item);

        usort($saida, static function (array $a, array $b): int {
            return [$a['status'] === 'arquivado', $a['name']] <=> [$b['status'] === 'arquivado', $b['name']];
        });
        return $saida;
    }

    /**
     * Fluxo, pareceres e estado do arquivamento para o detalhe na tela de Arquivo.
     *
     * A autorização é a etapa de arquivamento do próprio usuário naquela enquete.
     *
     * @param int $enqueteid
     * @param int $userid
     * @return array
     */
    public static function arquivo_resultado(int $enqueteid, int $userid): array {
        global $DB;
        $temEtapa = $DB->record_exists(tarefas::TABELA_ETAPA, [
            'enqueteid' => $enqueteid,
            'userid' => $userid,
            'tipo' => tarefas::ARQUIVAMENTO,
        ]);
        if (!$temEtapa) {
            throw new \moodle_exception('erro_enquete_nao_disponivel', 'local_gestaoacademica');
        }
        $enquete = $DB->get_record(enquetes::TABELA_ENQUETE, ['id' => $enqueteid], '*', MUST_EXIST);
        $informe = (string) $enquete->modalidade === informes::MODALIDADE;
        $publicacao = (string) $enquete->modalidade === publicacoes::MODALIDADE;
        $listapresenca = (string) $enquete->modalidade === listas_presenca::MODALIDADE;
        $criador = usuarios::por_ids([(int) $enquete->usermodified]);
        $nomesArquivadores = usuarios::nomes_por_ids([(int) $enquete->arquivadapor]);
        $arquivadapor = $nomesArquivadores[(int) $enquete->arquivadapor] ?? '';
        return [
            'enquete' => [
                'id' => (int) $enquete->id,
                'name' => (string) $enquete->name,
                'code' => (string) $enquete->code,
                'modalidade' => (string) ($enquete->modalidade ?? 'enquete'),
                'description' => (string) ($enquete->description ?? ''),
                'datainicio' => (int) $enquete->datainicio,
                'datafim' => (int) $enquete->datafim,
                'anonima' => (bool) $enquete->anonima,
                'arquivadaem' => (int) $enquete->arquivadaem,
                'situacao' => self::situacao($enquete),
                'timecreated' => (int) $enquete->timecreated,
                'criadopor' => $criador[0]['nome'] ?? '',
            ],
            'arquivadapor' => $arquivadapor,
            'arquivo' => $informe ? informes::arquivo_info($enqueteid) : null,
            // Publicação: o post guarda o texto renderizado e os valores dos slots.
            'texto' => $publicacao ? publicacoes::texto($enqueteid) : '',
            'campos' => $publicacao ? publicacoes::campos($enqueteid) : [],
            'lista' => $listapresenca ? listas_presenca::resultado($enqueteid) : null,
            'etapas' => tarefas::listar_etapas($enqueteid),
            'etapaatual' => tarefas::etapa_atual_detalhada($enqueteid),
            'podearquivar' => (int) $enquete->arquivadaem === 0
                && tarefas::pode_concluir($enqueteid, $userid, tarefas::ARQUIVAMENTO),
            'pareceres' => relatorios::pareceres_da_enquete($enqueteid),
        ];
    }

    /**
     * Lista as enquetes de uma caixa do usuário, com o estado do fluxo.
     *
     * @param int $userid
     * @param string $caixa ENTRADA ou SAIDA
     * @return array
     */
    public static function listar(int $userid, string $caixa): array {
        global $DB;
        // A saída reúne o que o usuário respondeu e o trabalho que concluiu:
        // concluir uma tarefa move a entrada para ARQUIVAMENTO (histórico),
        // que sem este filtro sumia da Caixa de saída do responsável.
        $params = ['userid' => $userid];
        if ($caixa === self::SAIDA) {
            $filtro = 'c.caixa IN (:saida, :arquivamento)';
            $params['saida'] = self::SAIDA;
            $params['arquivamento'] = self::ARQUIVAMENTO;
        } else {
            $filtro = 'c.caixa = :caixa';
            $params['caixa'] = $caixa;
        }
        $sql = "SELECT c.id, c.enqueteid, c.caixa, e.name, e.code, e.modeloid, e.datainicio, e.datafim,
                       e.groupids, e.arquivadaem, e.modalidade, e.description
                  FROM {" . self::TABELA_CAIXA . "} c
                  JOIN {" . enquetes::TABELA_ENQUETE . "} e ON e.id = c.enqueteid
                 WHERE c.userid = :userid AND $filtro
              ORDER BY e.name";
        $registros = $DB->get_records_sql($sql, $params);
        $enqueteids = array_values(array_unique(array_map(
            static fn($registro): int => (int) $registro->enqueteid,
            $registros
        )));

        // Arquivamento pendente aparece na entrada do responsável mesmo sem linha
        // própria na caixa. Os ids dele entram no "já respondeu" abaixo: sem isso o
        // item apendado saía com um shape diferente do resto da lista.
        $pendentes = $caixa === self::ENTRADA ? self::pendentes_arquivo($userid) : [];
        $respondidasids = array_values(array_unique(array_merge(
            $enqueteids,
            array_map(static fn(array $item): int => (int) $item['enqueteid'], $pendentes)
        )));

        // Etapa atual, progresso e snapshot dos grupos: três consultas restritas às
        // enquetes desta caixa. Nunca uma por item e nunca varrendo as tabelas
        // inteiras de etapas e de grupos.
        $etapas = [];
        $progresso = [];
        $snapshots = [];
        $respondidas = [];
        if ($enqueteids) {
            [$insql, $inparams] = $DB->get_in_or_equal($enqueteids, SQL_PARAMS_NAMED, 'cx');

            $sqlAtual = "SELECT t.enqueteid, t.ordem, t.tipo, t.userid
                           FROM {" . tarefas::TABELA_ETAPA . "} t
                          WHERE t.situacao = :situacao
                            AND t.enqueteid $insql
                            AND t.ordem = (SELECT MIN(t2.ordem)
                                             FROM {" . tarefas::TABELA_ETAPA . "} t2
                                            WHERE t2.enqueteid = t.enqueteid AND t2.situacao = :situacao2)";
            foreach ($DB->get_records_sql($sqlAtual, $inparams + [
                'situacao' => tarefas::PENDENTE,
                'situacao2' => tarefas::PENDENTE,
            ]) as $etapa) {
                $etapas[(int) $etapa->enqueteid] = $etapa;
            }

            $sqlProgresso = "SELECT enqueteid,
                                    SUM(CASE WHEN tipo = :analise THEN 1 ELSE 0 END) AS analises,
                                    SUM(CASE WHEN tipo = :analise2 AND situacao = :concluida THEN 1 ELSE 0 END) AS analisesconcluidas
                               FROM {" . tarefas::TABELA_ETAPA . "}
                              WHERE enqueteid $insql
                           GROUP BY enqueteid";
            foreach ($DB->get_records_sql($sqlProgresso, $inparams + [
                'analise' => tarefas::ANALISE,
                'analise2' => tarefas::ANALISE,
                'concluida' => tarefas::CONCLUIDA,
            ]) as $linha) {
                $progresso[(int) $linha->enqueteid] = [
                    'analises' => (int) $linha->analises,
                    'concluidas' => (int) $linha->analisesconcluidas,
                ];
            }

            // Snapshot só dos grupos citados por estas enquetes: quem é destinatário
            // (responde) e quem é responsável.
            $grupoids = [];
            foreach ($registros as $registro) {
                foreach (comum::ids_array($registro->groupids) as $grupoid) {
                    $grupoids[$grupoid] = true;
                }
            }
            if ($grupoids) {
                foreach ($DB->get_records_list('local_gestaoacademica_grupo', 'id', array_keys($grupoids),
                        '', 'id, userids') as $grupo) {
                    $snapshots[(int) $grupo->id] = comum::ids_array($grupo->userids);
                }
            }
        }

        // Quem já respondeu, em uma consulta para todos os itens da caixa (inclusive
        // os arquivamentos pendentes, que não têm etapa nem grupo a resolver).
        if ($respondidasids) {
            [$sqlRespostas, $paramsRespostas] = $DB->get_in_or_equal($respondidasids, SQL_PARAMS_NAMED, 'rs');
            $sqlRespondidas = "SELECT DISTINCT enqueteid
                                 FROM {" . self::TABELA_CAIXA . "}
                                WHERE userid = :userid AND caixa = :saida AND enqueteid $sqlRespostas";
            foreach ($DB->get_fieldset_sql($sqlRespondidas, $paramsRespostas + [
                'userid' => $userid,
                'saida' => self::SAIDA,
            ]) as $enqueteid) {
                $respondidas[(int) $enqueteid] = true;
            }
        }
        // Uma linha por enquete: quem respondeu e depois analisou tem duas linhas.
        $grupos = [];
        foreach ($registros as $registro) {
            $enqueteid = (int) $registro->enqueteid;
            if (!isset($grupos[$enqueteid])) {
                $grupos[$enqueteid] = ['registro' => $registro, 'respondida' => false, 'concluida' => false];
            }
            if ($registro->caixa === self::SAIDA) {
                $grupos[$enqueteid]['respondida'] = true;
            }
            if ($registro->caixa === self::ARQUIVAMENTO) {
                $grupos[$enqueteid]['concluida'] = true;
            }
        }
        $saida = [];
        $vistos = [];
        foreach ($grupos as $enqueteid => $grupo) {
            $registro = $grupo['registro'];
            $enqueteid = (int) $enqueteid;
            $etapa = $etapas[$enqueteid] ?? null;
            $donoEtapa = $etapa && (int) $etapa->userid === $userid;
            $destinatario = false;
            foreach (comum::ids_array($registro->groupids) as $grupoid) {
                if (in_array($userid, $snapshots[(int) $grupoid] ?? [], true)) {
                    $destinatario = true;
                    break;
                }
            }
            $arquivada = (int) $registro->arquivadaem > 0;
            $situacao = self::situacao($registro);
            $analise = $caixa === self::SAIDA ? $grupo['respondida'] : isset($respondidas[$enqueteid]);
            $paraAnalisar = $donoEtapa && $etapa->tipo === tarefas::ANALISE;
            $paraArquivar = $donoEtapa && $etapa->tipo === tarefas::ARQUIVAMENTO;
            // Todas as análises concluídas: a enquete já está "analisada" antes do arquivo.
            $progressoEnquete = $progresso[$enqueteid] ?? ['analises' => 0, 'concluidas' => 0];
            $analisada = $progressoEnquete['analises'] > 0
                && $progressoEnquete['concluidas'] >= $progressoEnquete['analises'];
            $item = [
                'id' => (int) $registro->id,
                'enqueteid' => $enqueteid,
                'caixa' => $caixa,
                'name' => (string) $registro->name,
                'code' => (string) $registro->code,
                'modalidade' => (string) ($registro->modalidade ?? 'enquete'),
                'description' => (string) ($registro->description ?? ''),
                'modeloid' => (int) $registro->modeloid,
                'datainicio' => (int) $registro->datainicio,
                'datafim' => (int) $registro->datafim,
                'situacao' => $situacao,
                'analise' => $analise,
                'respondida' => $grupo['respondida'],
                'concluida' => $grupo['concluida'],
                'destinatario' => $destinatario,
                'paraAnalisar' => $paraAnalisar,
                // Lista de presença: só o responsável pela primeira tarefa grava os motivos.
                'podeMotivos' => $donoEtapa && $etapa && (int) $etapa->ordem === 1
                    && (string) ($registro->modalidade ?? 'enquete') === listas_presenca::MODALIDADE
                    && !$arquivada,
                'arquivamento' => $paraArquivar || ($caixa === self::SAIDA && ($arquivada || $analisada)),
                'status' => $arquivada ? 'arquivado' : 'pendente',
                'disponivel' => $caixa === self::ENTRADA && $situacao === 'aberta'
                    && $destinatario && !$analise && !$paraAnalisar && !$paraArquivar,
            ];
            $saida[] = $item;
            $vistos[$enqueteid] = true;
        }

        if ($caixa === self::ENTRADA) {
            // Mesmas chaves de um item normal: a etapa atual desta enquete é o
            // arquivamento do próprio usuário, e ele pode tê-la respondido antes.
            foreach ($pendentes as $pendente) {
                $enqueteid = (int) $pendente['enqueteid'];
                if (isset($vistos[$enqueteid])) {
                    continue;
                }
                $respondida = isset($respondidas[$enqueteid]);
                $saida[] = $pendente + [
                    'id' => 0,
                    'caixa' => self::ENTRADA,
                    'modeloid' => 0,
                    'situacao' => 'aberta',
                    'analise' => $respondida,
                    'respondida' => $respondida,
                    'concluida' => false,
                    'destinatario' => false,
                    'paraAnalisar' => false,
                    'disponivel' => false,
                    'podeMotivos' => false,
                    // A etapa atual é o arquivamento dele (o payload não expõe
                    // `paraArquivar`: as telas usam `arquivamento`).
                    'arquivamento' => true,
                    'status' => 'pendente',
                ];
            }
        }

        return $saida;
    }

    /**
     * Grava a resposta do usuário e entrega a enquete à primeira etapa do fluxo.
     *
     * A enquete só aceita resposta dentro do período de abertura/encerramento e as
     * respostas são validadas contra o modelo antes de qualquer gravação.
     *
     * @param int $enqueteid
     * @param int $userid respondente
     * @param array $respostas perguntas respondidas (ordem => valor)
     */
    public static function responder(int $enqueteid, int $userid, array $respostas): void {
        global $DB;
        // Quem já respondeu mantém a linha de saída e pode ter ganhado a de análise;
        // sem esta guarda a atualização para saída colidiria com o índice único.
        if ($DB->record_exists(self::TABELA_CAIXA, [
            'enqueteid' => $enqueteid,
            'userid' => $userid,
            'caixa' => self::SAIDA,
        ])) {
            throw new \moodle_exception('erro_enquete_ja_respondida', 'local_gestaoacademica');
        }
        $caixa = $DB->get_record(self::TABELA_CAIXA, [
            'enqueteid' => $enqueteid,
            'userid' => $userid,
            'caixa' => self::ENTRADA,
        ]);
        if (!$caixa) {
            throw new \moodle_exception('erro_enquete_nao_disponivel', 'local_gestaoacademica');
        }
        $enquete = $DB->get_record(enquetes::TABELA_ENQUETE, ['id' => $enqueteid], '*', MUST_EXIST);
        // A entrada de análise não responde: só o destinatário do snapshot dos grupos responde.
        if (!in_array($userid, gestor::usuarios_de_grupos(json_decode((string) $enquete->groupids, true) ?: []), true)) {
            throw new \moodle_exception('erro_enquete_nao_disponivel', 'local_gestaoacademica');
        }
        $situacao = self::situacao($enquete);
        if ($situacao !== 'aberta') {
            // Erros distintos para a tela dizer se ainda não abriu ou se já encerrou.
            throw new \moodle_exception(
                $situacao === 'aguardando' ? 'erro_enquete_nao_aberta' : 'erro_enquete_fechada',
                'local_gestaoacademica',
            );
        }
        $modelo = $DB->get_record(enquetes::TABELA_MODELO, ['id' => $enquete->modeloid], '*', MUST_EXIST);
        $perguntas = json_decode((string) $modelo->perguntas, true) ?: [];
        $respostas = self::validar_respostas($perguntas, $respostas);

        $transacao = $DB->start_delegated_transaction();
        // Resposta: a enquete anônima não guarda o usuário junto da resposta.
        $DB->insert_record('local_gestaoacademica_resposta', (object) [
            'enqueteid' => $enqueteid,
            'userid' => $enquete->anonima ? 0 : $userid,
            'respostas' => json_encode(array_values($respostas)),
            'timecreated' => time(),
        ]);

        $agora = time();
        $DB->update_record(self::TABELA_CAIXA, (object) ['id' => $caixa->id, 'caixa' => self::SAIDA, 'timemodified' => $agora]);
        self::registrar_movimento($enqueteid, $userid, self::ENTRADA, self::SAIDA, $userid);

        // O fluxo só começa depois da resposta: a etapa atual é quem trabalha agora.
        self::entregar_etapa(tarefas::etapa_atual($enqueteid), $enqueteid, $userid);
        $transacao->allow_commit();
    }

    /**
     * Conclui a etapa atual da enquete e entrega o trabalho à etapa seguinte.
     *
     * Análise exige parecer: é o registro do que o responsável decidiu naquela
     * etapa. A conclusão da última etapa encerra o fluxo (arquivadaem/arquivadapor).
     *
     * @param int $enqueteid
     * @param int $userid responsável pela etapa
     * @param string|null $parecer texto do parecer, obrigatório na análise
     * @return array{etapa: string, ordem: int, arquivada: bool, proxima: array|null}
     */
    public static function concluir_etapa(int $enqueteid, int $userid, ?string $parecer = null): array {
        global $DB;
        $enquete = $DB->get_record(enquetes::TABELA_ENQUETE, ['id' => $enqueteid], '*', MUST_EXIST);
        if ((int) $enquete->arquivadaem > 0) {
            throw new \moodle_exception('erro_enquete_arquivada', 'local_gestaoacademica');
        }
        $etapa = tarefas::etapa_atual($enqueteid);
        if (!$etapa) {
            throw new \moodle_exception('erro_fluxo_concluido', 'local_gestaoacademica');
        }
        if ((int) $etapa->userid !== $userid) {
            throw new \moodle_exception('erro_etapa_nao_permitida', 'local_gestaoacademica');
        }
        $texto = trim((string) $parecer);
        // Na lista de presença a análise é a conferência dos motivos: o parecer
        // é opcional, ao contrário da enquete/informe.
        $exigeparecer = $etapa->tipo === tarefas::ANALISE
            && (string) ($enquete->modalidade ?? 'enquete') !== listas_presenca::MODALIDADE;
        if ($exigeparecer && $texto === '') {
            // A tela salva o parecer antes (parecer_salvar) e conclui sem reenviá-lo:
            // vale o texto já gravado para esta etapa.
            $texto = trim((string) $DB->get_field('local_gestaoacademica_parecer', 'parecer', [
                'enqueteid' => $enqueteid,
                'userid' => $userid,
                'etapaid' => (int) $etapa->id,
            ]));
        }
        if ($exigeparecer && $texto === '') {
            throw new \moodle_exception('erro_parecer_obrigatorio', 'local_gestaoacademica');
        }

        $transacao = $DB->start_delegated_transaction();
        if ($etapa->tipo === tarefas::ANALISE && $texto !== '') {
            self::gravar_parecer($enqueteid, $userid, $texto, (int) $etapa->id);
        }
        tarefas::concluir_etapa((int) $etapa->id, $userid);

        // A caixa do responsável vira histórico: trabalho concluído, não pendência.
        $entrada = $DB->get_record(self::TABELA_CAIXA, [
            'enqueteid' => $enqueteid,
            'userid' => $userid,
            'caixa' => self::ENTRADA,
        ]);
        if ($entrada) {
            // A mesma pessoa pode concluir mais de uma tarefa da mesma enquete e já
            // ter a linha de histórico da vez anterior: a caixa tem uma linha por
            // (enquete, usuário, caixa), então a entrada é apagada em vez de duplicar.
            $jaConcluiu = $DB->record_exists(self::TABELA_CAIXA, [
                'enqueteid' => $enqueteid,
                'userid' => $userid,
                'caixa' => self::ARQUIVAMENTO,
            ]);
            if ($jaConcluiu) {
                $DB->delete_records(self::TABELA_CAIXA, ['id' => $entrada->id]);
            } else {
                $DB->update_record(self::TABELA_CAIXA, (object) [
                    'id' => $entrada->id,
                    'caixa' => self::ARQUIVAMENTO,
                    'timemodified' => time(),
                ]);
            }
            self::registrar_movimento($enqueteid, $userid, self::ENTRADA, self::ARQUIVAMENTO, $userid);
        }

        $proxima = tarefas::etapa_atual($enqueteid);
        if ($proxima) {
            self::entregar_etapa($proxima, $enqueteid, $userid);
        } else {
            // Sem próxima etapa, o fluxo termina aqui: última análise ou arquivamento.
            $agora = time();
            $DB->update_record(enquetes::TABELA_ENQUETE, (object) [
                'id' => $enqueteid,
                'arquivadaem' => $agora,
                'arquivadapor' => $userid,
                'timemodified' => $agora,
                'usermodified' => $userid,
            ]);
            // Publicação aprovada: o post entra no boletim de todos os usuários pela
            // própria caixa (origem = publicacao, origemid = post).
            if ((string) ($enquete->modalidade ?? 'enquete') === publicacoes::MODALIDADE) {
                publicacoes::entregar_boletim($enqueteid, $userid);
            }
        }
        $transacao->allow_commit();

        return [
            'etapa' => (string) $etapa->tipo,
            'ordem' => (int) $etapa->ordem,
            'arquivada' => $proxima === null,
            'proxima' => $proxima ? [
                'ordem' => (int) $proxima->ordem,
                'tipo' => (string) $proxima->tipo,
            ] : null,
        ];
    }

    /**
     * Enquetes do analista: todas em que ele tem alguma responsabilidade de análise.
     *
     * Inclui as que aguardam a etapa dele agora, as de etapas futuras (para ele
     * acompanhar o fluxo antes da vez) e as que ele já concluiu. Uma única consulta
     * evita listar duas vezes a mesma enquete quando o usuário tem mais de uma etapa.
     *
     * @param int $userid analista
     * @return array
     */
    public static function analise_listar(int $userid): array {
        global $DB;
        $sql = "SELECT e.id, e.name, e.code, e.datainicio, e.datafim, e.arquivadaem,
                       e.modalidade, e.description,
                       SUM(CASE WHEN t.situacao = :pendente THEN 1 ELSE 0 END) AS pendentesdeste
                  FROM {" . tarefas::TABELA_ETAPA . "} t
                  JOIN {" . enquetes::TABELA_ENQUETE . "} e ON e.id = t.enqueteid
                 WHERE t.userid = :userid AND t.tipo = :tipo
              GROUP BY e.id, e.name, e.code, e.datainicio, e.datafim, e.arquivadaem, e.modalidade, e.description
              ORDER BY e.name";
        $enquetes = $DB->get_records_sql($sql, [
            'pendente' => tarefas::PENDENTE,
            'userid' => $userid,
            'tipo' => tarefas::ANALISE,
        ]);
        // Totais só das enquetes deste analista: antes a lista lia as enquetes e as
        // respostas do site inteiro para preencher as colunas de poucos itens.
        $totais = $enquetes
            ? array_column(relatorios::resumo_enquetes(array_keys($enquetes)), null, 'id')
            : [];
        $saida = [];
        foreach ($enquetes as $enquete) {
            // "Enviado" (já analisada por ele) só quando não resta etapa pendente dele.
            $enviado = (int) $enquete->pendentesdeste === 0;
            $saida[(int) $enquete->id] = self::item_analise($enquete, $totais, $enviado);
        }

        // Fluxo completo e etapa atual de cada enquete, em uma consulta só.
        $fluxos = tarefas::fluxo_por_enquetes(array_keys($saida));
        foreach ($saida as $id => &$item) {
            $item['etapas'] = $fluxos[$id]['etapas'] ?? [];
            $item['etapaatual'] = $fluxos[$id]['atual'] ?? null;
            $item['etapastotal'] = count($item['etapas']);
            $item['etapasconcluidas'] = count(array_filter($item['etapas'],
                static fn(array $etapa): bool => $etapa['situacao'] === tarefas::CONCLUIDA));
        }
        unset($item);

        usort($saida, static function (array $a, array $b): int {
            return [$a['enviado'], $a['arquivado'], $a['name']] <=> [$b['enviado'], $b['arquivado'], $b['name']];
        });
        return array_values($saida);
    }

    /**
     * Item da lista de análise, com os mesmos totais do relatório.
     *
     * @param \stdClass $enquete
     * @param array $totais resumo por id de enquete
     * @param bool $enviado se o usuário já concluiu a etapa dele
     * @return array
     */
    private static function item_analise(\stdClass $enquete, array $totais, bool $enviado): array {
        $id = (int) $enquete->id;
        return [
            'enqueteid' => $id,
            'name' => (string) $enquete->name,
            'code' => (string) $enquete->code,
            'modalidade' => (string) ($enquete->modalidade ?? 'enquete'),
            'description' => (string) ($enquete->description ?? ''),
            'datainicio' => (int) $enquete->datainicio,
            'datafim' => (int) $enquete->datafim,
            'arquivado' => (int) $enquete->arquivadaem > 0,
            'enviado' => $enviado,
            'enviados' => (int) ($totais[$id]['enviados'] ?? 0),
            'respondidos' => (int) ($totais[$id]['respondidos'] ?? 0),
            'pendentes' => (int) ($totais[$id]['pendentes'] ?? 0),
            'taxa' => (int) ($totais[$id]['taxa'] ?? 0),
        ];
    }

    /**
     * Resultados da enquete para o analista responsável por uma etapa dela.
     *
     * Vale para quem tem etapa de análise (pendente ou concluída) na enquete.
     * As respostas de enquete anônima não são devolvidas, pois o relatório não
     * identifica quem respondeu.
     *
     * @param int $enqueteid
     * @param int $userid analista
     * @return array
     */
    public static function analise_resultado(int $enqueteid, int $userid): array {
        global $DB;
        $etapas = tarefas::listar_etapas($enqueteid);
        $temEtapa = false;
        foreach ($etapas as $etapa) {
            if ($etapa['tipo'] === tarefas::ANALISE && (int) $etapa['userid'] === $userid) {
                $temEtapa = true;
                break;
            }
        }
        if (!$temEtapa) {
            throw new \moodle_exception('erro_enquete_nao_disponivel', 'local_gestaoacademica');
        }
        $enquete = $DB->get_record(enquetes::TABELA_ENQUETE, ['id' => $enqueteid], '*', MUST_EXIST);
        $modalidade = (string) ($enquete->modalidade ?? 'enquete');
        $informe = $modalidade === informes::MODALIDADE;
        $publicacao = $modalidade === publicacoes::MODALIDADE;
        $listapresenca = $modalidade === listas_presenca::MODALIDADE;
        // Informe, publicação e lista de presença não têm respostas: o conteúdo é o
        // anexo/descrição, os campos do modelo ou as presenças e os motivos.
        $semrespostas = $informe || $publicacao || $listapresenca;
        if (!$semrespostas && !$DB->record_exists(enquetes::TABELA_RESPOSTA, ['enqueteid' => $enqueteid])) {
            throw new \moodle_exception('erro_enquete_nao_disponivel', 'local_gestaoacademica');
        }
        $resumo = $semrespostas ? null
            : array_values(array_filter(relatorios::resumo_enquetes(), static fn($item) => $item['id'] === $enqueteid));
        $respostas = $semrespostas || $enquete->anonima ? [] : relatorios::listar(relatorios::LIMITE, $enqueteid);
        $atual = tarefas::etapa_atual($enqueteid);
        $atualdetalhada = tarefas::etapa_atual_detalhada($enqueteid);
        $podeparecer = $atual && (int) $atual->userid === $userid
            && $atual->tipo === tarefas::ANALISE && (int) $enquete->arquivadaem === 0;
        $pareceratual = null;
        if ($podeparecer) {
            $registro = $DB->get_record('local_gestaoacademica_parecer', [
                'enqueteid' => $enqueteid,
                'userid' => $userid,
                'etapaid' => (int) $atual->id,
            ]);
            if ($registro) {
                $pareceratual = [
                    'parecer' => (string) $registro->parecer,
                    'timemodified' => (int) $registro->timemodified,
                ];
            }
        }
        $criador = usuarios::por_ids([(int) $enquete->usermodified]);
        // Quem arquivou aparece no drawer Detalhes; o nome sai da mesma consulta
        // única usada para os demais usuários do registro.
        $nomeArquivador = '';
        if ((int) $enquete->arquivadapor > 0) {
            $nomesArquivadores = usuarios::nomes_por_ids([(int) $enquete->arquivadapor]);
            $nomeArquivador = $nomesArquivadores[(int) $enquete->arquivadapor] ?? '';
        }
        return [
            'enquete' => [
                'id' => (int) $enquete->id,
                'name' => (string) $enquete->name,
                'code' => (string) $enquete->code,
                'modalidade' => (string) ($enquete->modalidade ?? 'enquete'),
                'description' => (string) ($enquete->description ?? ''),
                'anonima' => (bool) $enquete->anonima,
                'situacao' => self::situacao($enquete),
                'arquivadaem' => (int) $enquete->arquivadaem,
                'arquivadapor' => $nomeArquivador,
                'timecreated' => (int) $enquete->timecreated,
                'criadopor' => $criador[0]['nome'] ?? '',
            ],
            'resumo' => $semrespostas ? null : ($resumo[0] ?? null),
            'anonima' => (bool) $enquete->anonima,
            'respostas' => $respostas,
            'arquivo' => $informe ? informes::arquivo_info($enqueteid) : null,
            // Publicação: o post guarda o texto renderizado e os valores dos slots.
            'texto' => $publicacao ? publicacoes::texto($enqueteid) : '',
            'campos' => $publicacao ? publicacoes::campos($enqueteid) : [],
            'lista' => $listapresenca ? listas_presenca::resultado($enqueteid) : null,
            'pareceres' => relatorios::pareceres_da_enquete($enqueteid),
            'pareceratual' => $pareceratual,
            'podeparecer' => $podeparecer,
            'podeconcluir' => $podeparecer,
            'etapaatual' => $atualdetalhada,
            'etapas' => $etapas,
        ];
    }

    /**
     * Enquetes pendentes de arquivamento cujo responsável é o usuário.
     *
     * Pendente = a etapa atual é a de arquivamento dele e a enquete não foi finalizada.
     *
     * @param int $userid arquivista
     * @return array
     */
    public static function pendentes_arquivo(int $userid): array {
        global $DB;
        $atuais = tarefas::etapas_atuais_do_usuario($userid, tarefas::ARQUIVAMENTO);
        if (!$atuais) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($atuais), SQL_PARAMS_NAMED, 'enq');
        $params['pendente'] = 0;
        $enquetes = $DB->get_records_select(enquetes::TABELA_ENQUETE, "id $insql AND arquivadaem = :pendente", $params,
            'name', 'id, name, code, datainicio, datafim, modalidade, description');
        $saida = [];
        foreach ($enquetes as $enquete) {
            $saida[] = [
                'enqueteid' => (int) $enquete->id,
                'name' => (string) $enquete->name,
                'code' => (string) $enquete->code,
                'modalidade' => (string) ($enquete->modalidade ?? 'enquete'),
                'description' => (string) ($enquete->description ?? ''),
                'datainicio' => (int) $enquete->datainicio,
                'datafim' => (int) $enquete->datafim,
            ];
        }
        return $saida;
    }

    /**
     * Indica se o usuário pode dar parecer: é o responsável pela etapa de análise atual.
     *
     * @param int $enqueteid
     * @param int $userid
     * @return bool
     */
    public static function pode_parecer(int $enqueteid, int $userid): bool {
        global $DB;
        if ($DB->get_field(enquetes::TABELA_ENQUETE, 'arquivadaem', ['id' => $enqueteid]) > 0) {
            return false;
        }
        return tarefas::pode_concluir($enqueteid, $userid, tarefas::ANALISE);
    }

    /**
     * Ids das enquetes em que o usuário pode dar parecer, em uma consulta só.
     *
     * @param int $userid
     * @return int[]
     */
    public static function enquetes_com_parecer_permitido(int $userid): array {
        return array_keys(tarefas::etapas_atuais_do_usuario($userid, tarefas::ANALISE));
    }

    /**
     * Grava (ou atualiza) o parecer da etapa atual do analista.
     *
     * @param int $enqueteid
     * @param int $userid analista autor
     * @param string $parecer texto do parecer
     */
    public static function salvar_parecer(int $enqueteid, int $userid, string $parecer): void {
        global $DB;
        $texto = trim($parecer);
        if ($texto === '' || !self::pode_parecer($enqueteid, $userid)) {
            throw new \moodle_exception('erro_parecer_nao_permitido', 'local_gestaoacademica');
        }
        $etapa = tarefas::etapa_atual($enqueteid);
        if (!$etapa) {
            throw new \moodle_exception('erro_parecer_nao_permitido', 'local_gestaoacademica');
        }
        self::gravar_parecer($enqueteid, $userid, $texto, (int) $etapa->id);
    }

    /**
     * Insere ou atualiza o parecer de uma etapa.
     *
     * O parecer é por etapa: o mesmo responsável pode assinar duas etapas de
     * análise da mesma enquete (a chave inclui o etapaid).
     *
     * @param int $enqueteid
     * @param int $userid
     * @param string $texto
     * @param int $etapaid
     */
    private static function gravar_parecer(int $enqueteid, int $userid, string $texto, int $etapaid): void {
        global $DB;
        $agora = time();
        $existente = $DB->get_record('local_gestaoacademica_parecer', [
            'enqueteid' => $enqueteid,
            'userid' => $userid,
            'etapaid' => $etapaid,
        ]);
        if ($existente) {
            $DB->update_record('local_gestaoacademica_parecer', (object) [
                'id' => $existente->id,
                'parecer' => $texto,
                'timemodified' => $agora,
            ]);
            return;
        }
        $DB->insert_record('local_gestaoacademica_parecer', (object) [
            'enqueteid' => $enqueteid,
            'userid' => $userid,
            'parecer' => $texto,
            'etapaid' => $etapaid,
            'timecreated' => $agora,
            'timemodified' => $agora,
        ]);
    }

    /**
     * Valida as respostas contra as perguntas do modelo e devolve a lista normalizada.
     *
     * Cada tipo tem a sua regra: texto livre precisa de conteúdo, numérica precisa
     * de número e as de alternativa precisam de um valor existente no modelo.
     *
     * @param array $perguntas perguntas do modelo
     * @param array $respostas respostas na ordem das perguntas
     * @return string[]
     */
    private static function validar_respostas(array $perguntas, array $respostas): array {
        $respostas = array_values($respostas);
        if (count($respostas) !== count($perguntas)) {
            throw new \moodle_exception('erro_respostas_incompletas', 'local_gestaoacademica');
        }
        $saida = [];
        foreach ($perguntas as $indice => $pergunta) {
            $valor = $respostas[$indice] ?? null;
            if (!is_scalar($valor)) {
                throw new \moodle_exception('erro_resposta_invalida', 'local_gestaoacademica');
            }
            $valor = trim((string) $valor);
            $tipo = (string) ($pergunta['tipo'] ?? '');
            $alternativas = array_map('strval', $pergunta['alternativas'] ?? []);

            if (in_array($tipo, ['alternativas5', 'escala10', 'likert5'], true)) {
                if (!in_array($valor, $alternativas, true)) {
                    throw new \moodle_exception('erro_resposta_invalida', 'local_gestaoacademica');
                }
            } else if ($tipo === 'numerica') {
                if ($valor === '' || !is_numeric($valor)) {
                    throw new \moodle_exception('erro_resposta_invalida', 'local_gestaoacademica');
                }
            } else if ($valor === '') {
                throw new \moodle_exception('erro_resposta_invalida', 'local_gestaoacademica');
            }
            $saida[] = $valor;
        }
        return $saida;
    }

    /**
     * Grava uma linha no histórico simples de movimentos.
     *
     * @param int $enqueteid
     * @param int $alvo usuário cuja caixa mudou
     * @param string|null $origem null quando a enquete acabou de entrar na caixa
     * @param string $destino
     * @param int $feitopor quem executou a ação
     */
    private static function registrar_movimento(int $enqueteid, int $alvo, ?string $origem, string $destino, int $feitopor): void {
        global $DB;
        $DB->insert_record(self::TABELA_MOVIMENTO, (object) [
            'enqueteid' => $enqueteid,
            'userid' => $alvo,
            'origem' => $origem,
            'destino' => $destino,
            'usermodified' => $feitopor,
            'timecreated' => time(),
        ]);
    }
}
