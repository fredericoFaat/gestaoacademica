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
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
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
    /** Avisos: posts de aviso entregues a todos os usuários depois do arquivamento. */
    public const BOLETIM = 'boletim';

    /** Origem dos itens do fluxo de enquete/informe. */
    public const ORIGEM_ENQUETE = 'enquete';
    /** Origem dos posts de aviso entregues nos Avisos. */
    public const ORIGEM_PUBLICACAO = 'publicacao';

    /**
     * Entrega a enquete a todos os destinatários do snapshot. Chamado no encaminhamento.
     *
     * A lista já vem final da tela: usuários das subturmas escolhidas, menos os
     * retirados e mais os acrescentados. Grava uma linha por usuário, sem repetir.
     * Devolve quantas caixas novas foram criadas (0 quando a entrega já estava feita).
     *
     * @param int $enqueteid
     * @param int[] $userids destinatários
     * @param int $userid quem encaminhou
     * @return int total de caixas criadas
     */
    public static function entregar_aos_usuarios(int $enqueteid, array $userids, int $userid): int {
        $criadas = 0;
        foreach (comum::ids_array($userids) as $uid) {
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
     * @param int $origemid id da subturma (ou do grupo, nas enquetes legadas)
     * @param int[] $userids usuários que entraram na origem
     * @param int $feitopor quem salvou a origem
     * @param string $campo `subturmaids` (padrão) ou `groupids` para as enquetes antigas
     * @return int total de caixas criadas
     */
    public static function entregar_novos_membros(
        int $origemid,
        array $userids,
        int $feitopor,
        string $campo = 'subturmaids'
    ): int {
        global $DB;
        $userids = comum::ids_array($userids);
        if ($origemid <= 0 || !$userids) {
            return 0;
        }
        // As enquetes em andamento são poucas: decodificar o snapshot da origem aqui é
        // mais seguro do que um LIKE na coluna JSON, que casaria [16] com [116].
        $abertas = $DB->get_records_select(
            enquetes::TABELA_ENQUETE,
            'modalidade = :modalidade AND arquivadaem = 0 AND datafim >= :agora',
            ['modalidade' => 'enquete', 'agora' => time()],
            '',
            'id, subturmaids, groupids, userids'
        );
        $criadas = 0;
        foreach ($abertas as $enquete) {
            $origens = comum::ids_array($enquete->{$campo});
            if (!in_array($origemid, $origens, true)) {
                continue;
            }
            foreach ($userids as $uid) {
                if (self::criar_entrada((int) $enquete->id, (int) $uid, $feitopor, true)) {
                    $criadas++;
                }
            }
            // A lista final de destinatários acompanha quem entrou: a resposta
            // revalida o snapshot, senão ela seria recusada.
            $atuais = comum::ids_array($enquete->userids);
            $novos = array_values(array_unique(array_merge($atuais, $userids)));
            if ($novos !== $atuais) {
                $DB->set_field(
                    enquetes::TABELA_ENQUETE,
                    'userids',
                    json_encode($novos),
                    ['id' => (int) $enquete->id]
                );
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
     * @param int $origemid id da subturma (ou do grupo, nas enquetes legadas)
     * @param int[] $userids usuários que saíram da origem
     * @param string $campo `subturmaids` (padrão) ou `groupids` para as enquetes antigas
     * @return int total de linhas removidas
     */
    public static function retirar_removidos(int $origemid, array $userids, string $campo = 'subturmaids'): int {
        global $DB;
        $userids = comum::ids_array($userids);
        if ($origemid <= 0 || !$userids) {
            return 0;
        }
        // Só as linhas de entrada desses usuários: as do restante da caixa não entram.
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'uid');
        $params['caixa'] = self::ENTRADA;
        $params['modalidade'] = 'enquete';
        $sql = "SELECT c.id, c.enqueteid, c.userid, e.subturmaids, e.groupids
                  FROM {" . self::TABELA_CAIXA . "} c
                  JOIN {" . enquetes::TABELA_ENQUETE . "} e ON e.id = c.enqueteid
                 WHERE c.caixa = :caixa AND c.userid $insql AND e.modalidade = :modalidade";
        $removidas = 0;
        $cache = [];
        foreach ($DB->get_records_sql($sql, $params) as $linha) {
            $enqueteid = (int) $linha->enqueteid;
            $origens = comum::ids_array($linha->{$campo});
            if (!in_array($origemid, $origens, true)) {
                continue;
            }
            if (!isset($cache[$enqueteid])) {
                // Quem também está em outra origem da enquete continua destinatário.
                $outros = array_values(array_filter($origens, static fn(int $id): bool => $id !== $origemid));
                $etapa = tarefas::etapa_atual($enqueteid);
                $cache[$enqueteid] = [
                    'destinatarios' => $campo === 'groupids'
                        ? gestor::usuarios_de_grupos($outros)
                        : gestor::usuarios_de_subturmas($outros),
                    'etapa' => $etapa ? (int) $etapa->userid : 0,
                ];
            }
            if (
                in_array((int) $linha->userid, $cache[$enqueteid]['destinatarios'], true)
                || (int) $linha->userid === $cache[$enqueteid]['etapa']
            ) {
                continue;
            }
            $DB->delete_records(self::TABELA_CAIXA, ['id' => (int) $linha->id]);
            $removidas++;
        }
        // A lista final de destinatários passa a ser a união das origens que restaram.
        foreach ($cache as $enqueteid => $info) {
            $DB->set_field(
                enquetes::TABELA_ENQUETE,
                'userids',
                json_encode($info['destinatarios']),
                ['id' => (int) $enqueteid]
            );
        }
        return $removidas;
    }

    /**
     * Retira a enquete da caixa de entrada de quem saiu da lista de destinatários.
     *
     * Mesma regra da saída da subturma (§11): saem só as linhas de **entrada**, e
     * ficam as de quem ainda participa do fluxo — continua destinatário na lista
     * final da enquete ou é o responsável pela **etapa atual** (a entrada da análise
     * é trabalho, não convite). Quem já respondeu não tem entrada (a linha virou
     * saída), então não é tocado.
     *
     * Não grava movimentação: o que mudou foi a lista da enquete, e a gravação dela
     * já entra na trilha de auditoria (§10).
     *
     * @param int $enqueteid
     * @param int[] $userids destinatários que saíram da lista
     * @param int[] $mantidos destinatários que continuam na enquete
     * @return int total de linhas removidas
     */
    public static function retirar_destinatarios(int $enqueteid, array $userids, array $mantidos): int {
        global $DB;
        $userids = comum::ids_array($userids);
        if ($enqueteid <= 0 || !$userids) {
            return 0;
        }
        $mantidos = comum::ids_array($mantidos);
        $etapa = tarefas::etapa_atual($enqueteid);
        $responsavel = $etapa ? (int) $etapa->userid : 0;
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'ret');
        $params['enqueteid'] = $enqueteid;
        $params['caixa'] = self::ENTRADA;
        $removidas = 0;
        $linhas = $DB->get_records_select(
            self::TABELA_CAIXA,
            "enqueteid = :enqueteid AND caixa = :caixa AND userid $insql",
            $params,
            '',
            'id, userid'
        );
        foreach ($linhas as $linha) {
            if (in_array((int) $linha->userid, $mantidos, true) || (int) $linha->userid === $responsavel) {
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
        if (
            $DB->record_exists(self::TABELA_CAIXA, [
            'enqueteid' => $enqueteid,
            'userid' => $userid,
            'caixa' => self::SAIDA,
            ])
        ) {
            throw new \moodle_exception('erro_enquete_ja_respondida', 'local_gestaoacademica');
        }
        $enquete = $DB->get_record(enquetes::TABELA_ENQUETE, ['id' => $enqueteid], '*', MUST_EXIST);
        $informe = (string) $enquete->modalidade === informes::MODALIDADE;
        // Aviso não é respondida: o conteúdo vai para a análise do fluxo, não
        // para uma resposta da Caixa. Recusar aqui evita procurar modalidade de enquete
        // no id da modalidade de aviso.
        if (in_array((string) $enquete->modalidade, [publicacoes::MODALIDADE, listas_presenca::MODALIDADE], true)) {
            throw new \moodle_exception('erro_enquete_nao_disponivel', 'local_gestaoacademica');
        }
        // Informe não tem modalidade nem perguntas: a tela mostra descrição e anexo.
        // O formulário do tipo Enquete tem as perguntas no snapshot dos campos.
        $perguntas = $informe ? informes::perguntas_do_informe($enquete) : [];
        if (!$informe) {
            $modalidade = $DB->get_record(enquetes::TABELA_MODALIDADE, ['id' => $enquete->modalidadeid], '*', MUST_EXIST);
            $perguntas = json_decode((string) $modalidade->perguntas, true) ?: [];
        }
        return [
            'enquete' => [
                'id' => (int) $enquete->id,
                'name' => (string) $enquete->title,
                'title' => (string) $enquete->title,
                'modalidade' => (string) ($enquete->modalidade ?? 'enquete'),
                'informemodalidadetextonome' => $informe
                    ? informes::nome_modalidade_texto((int) ($enquete->informemodalidadetextoid ?? 0))
                    : '',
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
     * Com $vertudo (gestão, §15) o histórico de **qualquer** registro abre para
     * leitura e a trilha de movimentos é a da enquete inteira, não a do usuário:
     * quem tem manage acompanha o fluxo mesmo sem caixa ou etapa nele.
     *
     * @param int $enqueteid
     * @param int $userid
     * @param bool $vertudo gestão lê o histórico inteiro
     * @return array
     */
    public static function historico(int $enqueteid, int $userid, bool $vertudo = false): array {
        global $DB;
        $existe = $vertudo;
        if (!$existe) {
            $existe = $DB->record_exists_select(
                self::TABELA_CAIXA,
                'enqueteid = :enqueteid AND userid = :userid',
                ['enqueteid' => $enqueteid, 'userid' => $userid]
            );
        }
        if (!$existe) {
            $existe = $DB->record_exists(tarefas::TABELA_ETAPA, ['enqueteid' => $enqueteid, 'userid' => $userid]);
        }
        // Quem encaminhou acompanha o próprio registro pelo card de acompanhamento:
        // o Detalhes dele abre o mesmo histórico, sem ser tarefa nem resposta (§11).
        if (!$existe) {
            $existe = (int) $DB->get_field(
                enquetes::TABELA_ENQUETE,
                'usermodified',
                ['id' => $enqueteid]
            ) === $userid;
        }
        // Informe sem fluxo: o acompanhante abre o Detalhes pelo card da saída (§11).
        if (!$existe) {
            $existe = $DB->record_exists(enquetes::TABELA_ENQUETE,
                ['id' => $enqueteid, 'semfluxo' => 1, 'acompanhanteid' => $userid]);
        }
        if (!$existe) {
            throw self::erro_indisponivel($enqueteid);
        }
        $enquete = $DB->get_record(enquetes::TABELA_ENQUETE, ['id' => $enqueteid], '*', MUST_EXIST);
        $movimentos = self::movimentos($enqueteid, $vertudo ? null : $userid);
        // Nomes só para quem participa do fluxo (tem etapa na enquete). O
        // respondente vê etapa, situação e datas, mas não quem analisa: os nomes
        // são removidos aqui, não apenas escondidos na tela.
        $participa = $vertudo
            || (int) $enquete->usermodified === $userid
            || (!empty($enquete->semfluxo) && (int) $enquete->acompanhanteid === $userid)
            || $DB->record_exists(tarefas::TABELA_ETAPA, [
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
        // Abrir o detalhe conta como leitura das informações acrescentadas: o selo
        // de novidade da Caixa some depois disso (§11).
        // O que ele já tinha visto, lido antes de marcar: o modal sinaliza o novo.
        $vistoanterior = $informe ? informes::visto_anterior($enqueteid, $userid) : null;
        if ($informe && $participa) {
            informes::marcar_reenvios_vistos($enqueteid, $userid);
        }
        // Diário de instrução: a mesma modalidade da lista, com o rótulo próprio no
        // drawer Detalhes (a coluna `diario` vive na linha da lista).
        $diario = (string) $enquete->modalidade === diarios::MODALIDADE;
        // A check-list é do informe, do aviso e da enquete cuja modalidade a
        // escolheu (a coluna e a modalidade de check-list são as mesmas).
        $temchecklist = $informe || (string) $enquete->modalidade === publicacoes::MODALIDADE
            || self::enquete_com_checklist($enquete);
        return [
            'enquete' => [
                'id' => (int) $enquete->id,
                'name' => (string) $enquete->title,
                'title' => (string) $enquete->title,
                'modalidade' => (string) ($enquete->modalidade ?? 'enquete'),
                'informemodalidadetextonome' => $informe
                    ? informes::nome_modalidade_texto((int) ($enquete->informemodalidadetextoid ?? 0))
                    : '',
                'datainicio' => (int) $enquete->datainicio,
                'datafim' => (int) $enquete->datafim,
                'anonima' => (bool) $enquete->anonima,
                'situacao' => self::situacao($enquete),
                // Quem lê tudo (gestão) não tem resposta própria: a resposta
                // exibida é a do registro, não a da caixa de quem consulta.
                'respondida' => $vertudo
                    ? $DB->record_exists(enquetes::TABELA_RESPOSTA, ['enqueteid' => $enqueteid])
                    : $DB->record_exists(self::TABELA_CAIXA, [
                        'enqueteid' => $enqueteid, 'userid' => $userid, 'caixa' => self::SAIDA,
                    ]),
                'timecreated' => (int) $enquete->timecreated,
                'criadopor' => $criadopor,
                'diario' => $diario,
                'rotina' => (string) $enquete->modalidade === rotinas::MODALIDADE,
            ] + informes::dados_sem_fluxo($enquete),
            // Diário de rotina: os registros no drawer Detalhes (somente leitura).
            'rotina' => (string) $enquete->modalidade === rotinas::MODALIDADE
                ? rotinas::resultado($enqueteid)['rotina'] : null,
            'arquivo' => $informe ? informes::arquivo_info($enqueteid) : null,
            // Campos preenchidos do formulário, para o modal Verificar/Ver formulário
            // da Caixa mostrar o conteúdo como o modal de análise (§11).
            'informecampos' => $informe ? informes::campos_com_reenvios($enqueteid, $enquete->campos ?? '') : [],
            // Formulário do tipo Enquete: o Verificar troca os campos pelas perguntas e
            // abre o modal de resposta dentro do período (§11).
            'natureza' => $informe ? informes::natureza_do_informe($enquete) : '',
            'datainicio' => (int) ($enquete->datainicio ?? 0),
            'datafim' => (int) ($enquete->datafim ?? 0),
            // Reenvios do informe durante a análise (§11): o total e o que foi
            // endereçado a quem abriu o detalhe (recebido por reenvio).
            // Siglas das legendas escolhidas nos campos do informe: a linha da
            // Caixa e os detalhes mostram a legenda sem abrir os campos (§11).
            'legendasiglas' => $informe ? informes::siglas_legendas($enquete->campos ?? '') : [],
            'informacoes' => $informe ? count(informes::reenvios($enqueteid)) : 0,
            'recebidas' => $informe
                ? (int) (informes::resumo_reenvios([$enqueteid], $userid)[$enqueteid]['recebidas'] ?? 0)
                : 0,
            // Check-list do informe e do aviso no drawer Detalhes, somente
            // leitura: quem marca é o responsável pela etapa atual, e isso
            // acontece na Análise (§12).
            'checklist' => $temchecklist ? tarefas::checklist($enqueteid) : [],
            // Formulário: o que o usuário já tinha visto antes desta leitura (§11).
            'vistoanterior' => $vistoanterior,
            // Mapa do fluxo no drawer Detalhes: etapas e responsável atual. Sem
            // pareceres de propósito — a opinião da análise não é da Caixa (§12).
            'etapas' => $etapas,
            'etapaatual' => $etapaatual,
            'nomesvisiveis' => $participa,
            'movimentos' => $movimentos,
        ];
    }

    /**
     * Movimentações da enquete no histórico simples (§11).
     *
     * `null` em `$userid` devolve a trilha inteira do registro — é o que o
     * Relatório e a gestão leem no detalhe de fluxo (§12); com um usuário, só as
     * linhas dele, como o histórico da Caixa.
     *
     * @param int $enqueteid
     * @param int|null $userid
     * @return array<int, array{id: int, origem: string|null, destino: string, timecreated: int}>
     */
    public static function movimentos(int $enqueteid, ?int $userid = null): array {
        global $DB;
        $filtro = $userid === null
            ? ['enqueteid' => $enqueteid]
            : ['enqueteid' => $enqueteid, 'userid' => $userid];
        $registros = $DB->get_records(self::TABELA_MOVIMENTO, $filtro, 'timecreated ASC, id ASC');
        $movimentos = [];
        foreach ($registros as $registro) {
            $movimentos[] = [
                'id' => (int) $registro->id,
                'origem' => $registro->origem === null ? null : (string) $registro->origem,
                'destino' => (string) $registro->destino,
                'timecreated' => (int) $registro->timecreated,
            ];
        }
        return $movimentos;
    }

    /**
     * Resultado do registro da modalidade para Análise, Arquivo e detalhe.
     *
     * A lista de presença e o diário têm tabelas próprias: cada um devolve o
     * seu `lista`/`eventos`/`alunos`, e as demais modalidades não têm satélite.
     *
     * @param string $modalidade
     * @param int $enqueteid
     * @return array|null
     */
    private static function resultado_modalidade(string $modalidade, int $enqueteid): ?array {
        if ($modalidade === listas_presenca::MODALIDADE) {
            return listas_presenca::resultado($enqueteid);
        }
        if ($modalidade === diarios::MODALIDADE) {
            return diarios::resultado($enqueteid);
        }
        return null;
    }

    /**
     * Exceção de registro indisponível, com o nome da modalidade do registro.
     *
     * A mensagem não pode dizer “enquete” quando o registro é um diário de
     * instrução, um informe, umo aviso ou uma lista de presença: o texto
     * chega ao usuário na tela, e o erro apontava a modalidade errada.
     *
     * @param int $enqueteid
     * @return \moodle_exception
     */
    /** Modalidades em que quem encaminhou e o acompanhante leem a análise concluída. */
    public const MODALIDADES_LEITURA_ANALISE = [informes::MODALIDADE, publicacoes::MODALIDADE];

    /**
     * Quem encaminhou o registro (ou, fora do fluxo, o acompanhante) lê a análise
     * já concluída — pareceres, check-list e conteúdo —, sem parecer nem conclusão.
     * Vale só para o formulário e o aviso, os registros em que o selo da modalidade
     * abre a análise na saída (§11), e só depois de todas as análises concluídas.
     *
     * @param \stdClass $registro linha de `_enquete` (modalidade, usermodified, semfluxo, acompanhanteid)
     * @param int $userid
     * @param bool $analisada todas as análises do registro concluídas
     * @return bool
     */
    public static function le_analise_concluida(\stdClass $registro, int $userid, bool $analisada): bool {
        if (!$analisada || $userid <= 0
            || !in_array((string) ($registro->modalidade ?? ''), self::MODALIDADES_LEITURA_ANALISE, true)) {
            return false;
        }
        return (int) ($registro->usermodified ?? 0) === $userid
            || (!empty($registro->semfluxo) && (int) ($registro->acompanhanteid ?? 0) === $userid);
    }

    private static function erro_indisponivel(int $enqueteid): \moodle_exception {
        global $DB;
        $modalidade = (string) $DB->get_field(enquetes::TABELA_ENQUETE, 'modalidade', ['id' => $enqueteid]);
        $chave = match ($modalidade) {
            diarios::MODALIDADE => 'erro_diario_nao_disponivel',
            rotinas::MODALIDADE => 'erro_rotina_nao_disponivel',
            informes::MODALIDADE => 'erro_informe_nao_disponivel',
            publicacoes::MODALIDADE => 'erro_publicacao_nao_disponivel',
            listas_presenca::MODALIDADE => 'erro_lista_presenca_nao_disponivel',
            default => 'erro_enquete_nao_disponivel',
        };
        return new \moodle_exception($chave, 'local_gestaoacademica');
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
     * Com $vertudo (gestão, §15), a lista traz o arquivamento de todas as
     * enquetes da modalidade, não só das etapas do próprio usuário: quem tem
     * manage acompanha o arquivo inteiro, sem poder concluir etapa alheia.
     *
     * @param int $userid
     * @param bool $vertudo gestão vê todas as enquetes com etapa de arquivamento
     * @return array
     */
    public static function arquivadas(int $userid, bool $vertudo = false, ?bool $diario = null, string $modalidade = ''): array {
        global $DB;
        $filtro = $vertudo ? '' : ' AND t.userid = :userid';
        // Modalidade pedida pela tela (o diário de rotina): vale no lugar do `diario`.
        if ($modalidade !== '' && in_array($modalidade, enquetes::MODALIDADES, true)) {
            $filtro .= ' AND e.modalidade = :modalidadetela';
            $diario = null;
        } else {
            $modalidade = '';
        }
        // O diário de instrução usa a modalidade da lista de presença e tem a sua própria
        // tela de arquivo: a coluna `diario` separa as duas (null devolve as duas).
        // O diário tem modalidade própria (`diario`): a tela dele filtra por
        // modalidade, não pela antiga coluna da lista de presença.
        $sqldiario = $diario === null ? '' : ' AND e.modalidade = :modalidaddiario';
        $sql = "SELECT t.id AS etapaid, t.timemodified, t.timeconcluida, e.id AS enqueteid, e.title,
                       e.datainicio, e.datafim, e.arquivadaem, e.modalidade
                  FROM {" . tarefas::TABELA_ETAPA . "} t
                  JOIN {" . enquetes::TABELA_ENQUETE . "} e ON e.id = t.enqueteid
                 WHERE t.tipo = :tipo$filtro$sqldiario
              ORDER BY e.title";
        $params = ['tipo' => tarefas::ARQUIVAMENTO];
        if ($diario !== null) {
            $params['modalidaddiario'] = $diario ? diarios::MODALIDADE : listas_presenca::MODALIDADE;
        }
        if ($modalidade !== '') {
            $params['modalidadetela'] = $modalidade;
        }
        if (!$vertudo) {
            $params['userid'] = $userid;
        }
        $saida = [];
        foreach ($DB->get_records_sql($sql, $params) as $registro) {
            $saida[] = [
                'id' => (int) $registro->etapaid,
                'enqueteid' => (int) $registro->enqueteid,
                'name' => (string) $registro->title,
                'title' => (string) $registro->title,
                'modalidade' => (string) ($registro->modalidade ?? 'enquete'),
                // Diário de instrução: a mesma modalidade da lista, com tela própria.
                'diario' => (string) ($registro->modalidade ?? '') === diarios::MODALIDADE,
                'rotina' => (string) ($registro->modalidade ?? '') === rotinas::MODALIDADE,
                'datainicio' => (int) $registro->datainicio,
                'datafim' => (int) $registro->datafim,
                'timemodified' => (int) ($registro->timeconcluida ?: $registro->timemodified),
                'status' => (int) $registro->arquivadaem > 0 ? 'arquivado' : 'pendente',
            ];
        }
        // Fluxo completo e etapa atual de cada enquete, em uma consulta só.
        $fluxos = tarefas::fluxo_por_enquetes(array_column($saida, 'enqueteid'));
        // Na enquete, no formulário e no aviso o gestor do Moodle também arquiva (§15).
        $gestor = is_siteadmin($userid)
            || \local_gestaoacademica\local\capabilities::can_for(\local_gestaoacademica\local\capabilities::MANAGE, $userid);
        foreach ($saida as &$item) {
            $etapas = $fluxos[$item['enqueteid']]['etapas'] ?? [];
            $atual = $fluxos[$item['enqueteid']]['atual'] ?? null;
            $item['etapas'] = $etapas;
            $item['etapaatual'] = $atual;
            // A permissão sai do próprio fluxo já carregado: antes era uma consulta
            // (etapa_atual) por linha da lista.
            $item['podearquivar'] = $item['status'] !== 'arquivado'
                && $atual !== null
                && ((int) $atual['userid'] === $userid
                    || ($gestor && in_array($item['modalidade'], tarefas::MODALIDADES_GESTOR_ATUA, true)))
                && $atual['tipo'] === tarefas::ARQUIVAMENTO;
            $item['etapastotal'] = count($etapas);
            $item['etapasconcluidas'] = count(array_filter(
                $etapas,
                static fn(array $etapa): bool => $etapa['situacao'] === tarefas::CONCLUIDA
            ));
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
     * A autorização é a etapa de arquivamento do próprio usuário naquela
     * enquete; $vertudo (gestão, §15) abre a leitura de qualquer enquete com
     * etapa de arquivamento, mas concluir continua sendo só de quem é o
     * responsável pela etapa atual.
     *
     * @param int $enqueteid
     * @param int $userid
     * @param bool $vertudo gestão lê o arquivo inteiro
     * @return array
     */
    public static function arquivo_resultado(int $enqueteid, int $userid, bool $vertudo = false): array {
        global $DB;
        $temetapa = $vertudo || $DB->record_exists(tarefas::TABELA_ETAPA, [
            'enqueteid' => $enqueteid,
            'userid' => $userid,
            'tipo' => tarefas::ARQUIVAMENTO,
        ]);
        if (!$temetapa) {
            throw self::erro_indisponivel($enqueteid);
        }
        $enquete = $DB->get_record(enquetes::TABELA_ENQUETE, ['id' => $enqueteid], '*', MUST_EXIST);
        $informe = (string) $enquete->modalidade === informes::MODALIDADE;
        $publicacao = (string) $enquete->modalidade === publicacoes::MODALIDADE;
        $listapresenca = (string) $enquete->modalidade === listas_presenca::MODALIDADE;
        $temchecklist = $informe || $publicacao || self::enquete_com_checklist($enquete);
        $criador = usuarios::por_ids([(int) $enquete->usermodified]);
        $nomesarquivadores = usuarios::nomes_por_ids([(int) $enquete->arquivadapor]);
        $arquivadapor = $nomesarquivadores[(int) $enquete->arquivadapor] ?? '';
        // Estatísticas por pergunta: só a enquete tem respostas por questão; os
        // gráficos do drawer vêm da mesma agregação do Relatório de enquetes.
        $temperguntas = !$informe && !$publicacao && !$listapresenca
            && !in_array((string) ($enquete->modalidade ?? 'enquete'), [diarios::MODALIDADE, rotinas::MODALIDADE], true);
        return [
            'enquete' => [
                'id' => (int) $enquete->id,
                'name' => (string) $enquete->title,
                'title' => (string) $enquete->title,
                'modalidade' => (string) ($enquete->modalidade ?? 'enquete'),
                'datainicio' => (int) $enquete->datainicio,
                'datafim' => (int) $enquete->datafim,
                'anonima' => (bool) $enquete->anonima,
                'arquivadaem' => (int) $enquete->arquivadaem,
                'situacao' => self::situacao($enquete),
                'timecreated' => (int) $enquete->timecreated,
                'criadopor' => $criador[0]['nome'] ?? '',
            // Fora do fluxo (§11): origem e acompanhante no detalhe.
            ] + informes::dados_sem_fluxo($enquete),
            'arquivadapor' => $arquivadapor,
            'arquivo' => $informe ? informes::arquivo_info($enqueteid) : null,
            'informecampos' => $informe ? informes::campos_com_reenvios($enqueteid, $enquete->campos ?? '') : [],
            // Siglas das legendas escolhidas nos campos do informe: a linha da
            // Caixa e os detalhes mostram a legenda sem abrir os campos (§11).
            'legendasiglas' => $informe ? informes::siglas_legendas($enquete->campos ?? '') : [],
            // Nome da modalidade de formulário: a área do cabeçalho do modal (gs-md).
            'informemodalidadetextonome' => $informe
                ? informes::nome_modalidade_texto((int) ($enquete->informemodalidadetextoid ?? 0))
                : '',
            'informacoes' => $informe ? count(informes::reenvios($enqueteid)) : 0,
            'recebidas' => $informe
                ? (int) (informes::resumo_reenvios([$enqueteid], $userid)[$enqueteid]['recebidas'] ?? 0)
                : 0,
            // Check-list do informe e do aviso: só a análise marca os itens;
            // no arquivamento ela já está fechada e aparece somente leitura (§15).
            'checklist' => $temchecklist ? tarefas::checklist($enqueteid) : [],
            'podechecklist' => $temchecklist && tarefas::pode_marcar_checklist($enqueteid, $userid),
            // Aviso: o post guarda o texto renderizado e os valores dos slots.
            'texto' => $publicacao ? publicacoes::texto($enqueteid) : '',
            'campos' => $publicacao ? publicacoes::campos($enqueteid) : [],
            'lista' => self::resultado_modalidade((string) ($enquete->modalidade ?? ''), $enqueteid),
            'rotina' => (string) ($enquete->modalidade ?? '') === rotinas::MODALIDADE
                ? rotinas::resultado($enqueteid)['rotina'] : null,
            'etapas' => tarefas::listar_etapas($enqueteid),
            'etapaatual' => tarefas::etapa_atual_detalhada($enqueteid),
            'podearquivar' => (int) $enquete->arquivadaem === 0
                && tarefas::pode_concluir($enqueteid, $userid, tarefas::ARQUIVAMENTO),
            'pareceres' => relatorios::pareceres_da_enquete($enqueteid),
            'perguntas' => $temperguntas ? (relatorios::detalhar($enqueteid)['perguntas'] ?? []) : [],
            // O modal do arquivamento mostra as respostas como o da análise (§11);
            // a anônima traz as respostas sem o respondente.
            'anonima' => (bool) $enquete->anonima,
            'respostas' => $temperguntas ? relatorios::listar(relatorios::LIMITE, $enqueteid)
                : ($informe && informes::natureza_do_informe($enquete) === 'enquete' ? informes::respostas_do_informe($enquete) : []),
            'natureza' => $informe ? informes::natureza_do_informe($enquete) : '',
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
        // Formulário (informe) arquivado sai da entrada e vai para a saída (§11):
        // a linha de entrada que sobrou (quem encaminhou, o acompanhante) deixa de
        // ser trabalho quando o fluxo encerra. Só a listagem muda: a `_caixa` não é
        // regravada, então a autorização por linha de caixa segue a mesma.
        $params['informe'] = informes::MODALIDADE;
        if ($caixa === self::SAIDA) {
            $filtro = '(c.caixa IN (:saida, :arquivamento)
                        OR (c.caixa = :entradaarq AND e.modalidade = :informe AND e.arquivadaem > 0))';
            $params['saida'] = self::SAIDA;
            $params['arquivamento'] = self::ARQUIVAMENTO;
            $params['entradaarq'] = self::ENTRADA;
        } else {
            $filtro = 'c.caixa = :caixa';
            $params['caixa'] = $caixa;
            if ($caixa === self::ENTRADA) {
                $filtro .= ' AND NOT (e.modalidade = :informe AND e.arquivadaem > 0)';
            } else {
                unset($params['informe']);
            }
        }
        // O `diario` diz se a linha de lista é o diário de instrução: o diário não tem
        // tarefa de motivos, ele segue só as análises e o arquivamento do tipo.
        $sql = "SELECT c.id, c.enqueteid, c.caixa, e.title, e.modalidadeid, e.datainicio, e.datafim,
                       e.userids, e.arquivadaem, e.modalidade, e.informemodalidadetextoid, e.usermodified,
                       e.checklist, e.semfluxo, e.acompanhanteid, e.anonima
                  FROM {" . self::TABELA_CAIXA . "} c
                  JOIN {" . enquetes::TABELA_ENQUETE . "} e ON e.id = c.enqueteid
                 WHERE c.userid = :userid AND $filtro
              ORDER BY e.title";
        $registros = $DB->get_records_sql($sql, $params);
        $enqueteids = array_values(array_unique(array_map(
            static fn($registro): int => (int) $registro->enqueteid,
            $registros
        )));

        // Card de acompanhamento: o registro que o usuário encaminhou fica
        // **sempre na saída**, inclusive enquanto o fluxo corre — ele não espera o
        // arquivamento para sair da entrada. Não existe para quem tem linha na
        // caixa daquele registro: com tarefa de análise/arquivamento, o card da
        // tarefa é que vale (§11).
        // Exceção (§11): o registro "fora do fluxo" fica na **entrada** do
        // acompanhante até ser arquivado, e só então passa para a saída dele.
        $acompanhamentos = self::acompanhamentos($userid, $caixa);
        if (count($acompanhamentos) > 0) {
            $enqueteids = array_values(array_unique(array_merge(
                $enqueteids,
                array_map(static fn(\stdClass $registro): int => (int) $registro->id, $acompanhamentos)
            )));
        }

        // Arquivamento pendente aparece na entrada do responsável mesmo sem linha
        // própria na caixa. Os ids dele entram no "já respondeu" abaixo: sem isso o
        // item apendado saía com um shape diferente do resto da lista.
        $pendentes = $caixa === self::ENTRADA ? self::pendentes_arquivo($userid) : [];
        $respondidasids = array_values(array_unique(array_merge(
            $enqueteids,
            array_map(static fn(array $item): int => (int) $item['enqueteid'], $pendentes)
        )));

        // Etapa atual e progresso: duas consultas restritas às enquetes desta
        // caixa. Nunca uma por item e nunca varrendo as tabelas inteiras de etapas.
        $etapas = [];
        $progresso = [];
        $respondidas = [];
        if ($enqueteids) {
            [$insql, $inparams] = $DB->get_in_or_equal($enqueteids, SQL_PARAMS_NAMED, 'cx');

            $sqlatual = "SELECT t.enqueteid, t.ordem, t.tipo, t.userid
                           FROM {" . tarefas::TABELA_ETAPA . "} t
                          WHERE t.situacao = :situacao
                            AND t.enqueteid $insql
                            AND t.ordem = (SELECT MIN(t2.ordem)
                                             FROM {" . tarefas::TABELA_ETAPA . "} t2
                                            WHERE t2.enqueteid = t.enqueteid AND t2.situacao = :situacao2)";
            foreach (
                $DB->get_records_sql($sqlatual, $inparams + [
                'situacao' => tarefas::PENDENTE,
                'situacao2' => tarefas::PENDENTE,
                ]) as $etapa
            ) {
                $etapas[(int) $etapa->enqueteid] = $etapa;
            }

            $sqlprogresso = "SELECT enqueteid,
                                    SUM(CASE WHEN tipo = :analise THEN 1 ELSE 0 END) AS analises,
                                    SUM(CASE WHEN tipo = :analise2 AND situacao = :concluida THEN 1 ELSE 0 END) AS analisesconcluidas
                               FROM {" . tarefas::TABELA_ETAPA . "}
                              WHERE enqueteid $insql
                           GROUP BY enqueteid";
            foreach (
                $DB->get_records_sql($sqlprogresso, $inparams + [
                'analise' => tarefas::ANALISE,
                'analise2' => tarefas::ANALISE,
                'concluida' => tarefas::CONCLUIDA,
                ]) as $linha
            ) {
                $progresso[(int) $linha->enqueteid] = [
                    'analises' => (int) $linha->analises,
                    'concluidas' => (int) $linha->analisesconcluidas,
                ];
            }
        }

        // Quem já respondeu, em uma consulta para todos os itens da caixa (inclusive
        // os arquivamentos pendentes, que não têm etapa nem grupo a resolver).
        if ($respondidasids) {
            [$sqlrespostas, $paramsrespostas] = $DB->get_in_or_equal($respondidasids, SQL_PARAMS_NAMED, 'rs');
            $sqlrespondidas = "SELECT DISTINCT enqueteid
                                 FROM {" . self::TABELA_CAIXA . "}
                                WHERE userid = :userid AND caixa = :saida AND enqueteid $sqlrespostas";
            foreach (
                $DB->get_fieldset_sql($sqlrespondidas, $paramsrespostas + [
                'userid' => $userid,
                'saida' => self::SAIDA,
                ]) as $enqueteid
            ) {
                $respondidas[(int) $enqueteid] = true;
            }
        }
        // Etapas do próprio usuário em cada enquete da caixa: é o que autoriza o
        // drawer de "Análise de informe" (etapa de análise) e o de "Arquivo de
        // informe" (etapa de arquivamento) nos selos da saída.
        $etapasdousuario = [];
        if ($respondidasids) {
            [$sqletapas, $paramsetapas] = $DB->get_in_or_equal($respondidasids, SQL_PARAMS_NAMED, 'eu');
            // `id` vem primeiro para o recordset não colapsar as duas etapas do
            // mesmo usuário na mesma enquete (a chave é a primeira coluna).
            $sqlminhasetapas = "SELECT id, enqueteid, tipo
                                  FROM {" . tarefas::TABELA_ETAPA . "}
                                 WHERE userid = :userid AND enqueteid $sqletapas";
            foreach ($DB->get_records_sql($sqlminhasetapas, $paramsetapas + ['userid' => $userid]) as $minha) {
                $enqueteid = (int) $minha->enqueteid;
                $etapasdousuario[$enqueteid][(string) $minha->tipo] = true;
            }
        }

        // Nome da modalidade de informe em uma consulta para toda a caixa: buscá-lo
        // dentro do laço fazia uma consulta por linha da lista (§12).
        $modalidadestextos = informes::nomes_modalidades_texto(array_merge(
            array_map(static fn($registro): int => (int) ($registro->informemodalidadetextoid ?? 0), $registros),
            array_map(static fn($registro): int => (int) ($registro->informemodalidadetextoid ?? 0), $acompanhamentos)
        ));

        // Informações acrescentadas ao informe durante a análise: a linha da Caixa
        // acusa sempre que uma informação nova entrou no registro (§11), em uma
        // consulta só para toda a lista.
        $resumosreenvio = informes::resumo_reenvios($enqueteids, $userid);
        // Formulários alterados no Verificar depois da última leitura do usuário.
        $alteracoesnovas = informes::alteracoes_novas($enqueteids, $userid);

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
            $donoetapa = $etapa && (int) $etapa->userid === $userid;
            // Destinatário é quem estava na lista final gravada no encaminhamento
            // (subturmas com as remoções e adições feitas na tela).
            $destinatario = in_array($userid, comum::ids_array($registro->userids), true);
            $arquivada = (int) $registro->arquivadaem > 0;
            $situacao = self::situacao($registro);
            $analise = $caixa === self::SAIDA ? $grupo['respondida'] : isset($respondidas[$enqueteid]);
            $paraanalisar = $donoetapa && $etapa->tipo === tarefas::ANALISE;
            $paraarquivar = $donoetapa && $etapa->tipo === tarefas::ARQUIVAMENTO;
            // Todas as análises concluídas: a enquete já está "analisada" antes do arquivo.
            $progressoenquete = $progresso[$enqueteid] ?? ['analises' => 0, 'concluidas' => 0];
            $analisada = $progressoenquete['analises'] > 0
                && $progressoenquete['concluidas'] >= $progressoenquete['analises'];
            $item = [
                'id' => (int) $registro->id,
                'enqueteid' => $enqueteid,
                'caixa' => $caixa,
                'name' => (string) $registro->title,
                'title' => (string) $registro->title,
                'modalidade' => (string) ($registro->modalidade ?? 'enquete'),
                'modalidadeid' => (int) $registro->modalidadeid,
                // Informe sem descrição é identificado pela modalidade dele na Caixa.
                'informemodalidadetextonome' => (string) ($registro->modalidade ?? 'enquete') === informes::MODALIDADE
                    ? ($modalidadestextos[(int) ($registro->informemodalidadetextoid ?? 0)] ?? '')
                    : '',
                'datainicio' => (int) $registro->datainicio,
                'datafim' => (int) $registro->datafim,
                'situacao' => $situacao,
                'analise' => $analise,
                'respondida' => $grupo['respondida'],
                'concluida' => $grupo['concluida'],
                // Quem encaminhou continua acompanhando o registro na saída: o selo
                // Acompanhamento entra no próprio card (sem duplicá-lo) mesmo quando
                // ele também respondeu ou concluiu uma tarefa ali.
                // Fora do fluxo quem encaminhou também acompanha pela saída, do
                // envio ao arquivamento; o acompanhante o segue na entrada e só
                // chega à saída depois de **analisado** (§11).
                'acompanhando' => $caixa === self::SAIDA
                    && ((int) ($registro->usermodified ?? 0) === $userid
                        || (!empty($registro->semfluxo)
                            && (int) ($registro->acompanhanteid ?? 0) === $userid
                            && ($arquivada || $analisada))),
                'destinatario' => $destinatario,
                'paraAnalisar' => $paraanalisar,
                // Lista de presença: só o responsável pela primeira tarefa grava os motivos.
                // Só a lista de presença abre a tarefa de motivos: o diário de
                // instrução usa a mesma modalidade, mas a primeira tarefa é a análise
                // da modalidade de fluxo escolhida.
                'podeMotivos' => $donoetapa && $etapa && (int) $etapa->ordem === 1
                    && (string) ($registro->modalidade ?? 'enquete') === listas_presenca::MODALIDADE
                    && !$arquivada,
                // Diário de instrução: mesma modalidade da lista, mas o selo da Caixa é
                // "Diário de instrução" (o registro é da modalidade `diario`).
                'diario' => (string) ($registro->modalidade ?? '') === diarios::MODALIDADE,
                'rotina' => (string) ($registro->modalidade ?? '') === rotinas::MODALIDADE,
                'arquivamento' => $paraarquivar || ($caixa === self::SAIDA && ($arquivada || $analisada)),
                // Só abre os drawers da modalidade quem tem a etapa correspondente: o
                // selo continua visível para os demais (inclusive para o respondente,
                // que não participa do fluxo), mas não é botão. No formulário e no aviso,
                // quem encaminhou e o acompanhante também leem a análise concluída.
                'detalheAnalise' => !empty($etapasdousuario[$enqueteid][tarefas::ANALISE])
                    || self::le_analise_concluida($registro, $userid, $analisada),
                // Respondente da enquete identificada: o selo Enquete da saída abre a
                // análise só com as respostas dele (`analise_resultado`, §11).
                'detalheResposta' => $grupo['respondida']
                    && (string) ($registro->modalidade ?? 'enquete') === 'enquete'
                    && empty($registro->anonima),
                'detalheArquivo' => !empty($etapasdousuario[$enqueteid][tarefas::ARQUIVAMENTO]),
                'status' => $arquivada ? 'arquivado' : 'pendente',
                // Responder vem antes do trabalho: quem é destinatário do grupo e
                // ainda não respondeu abre a resposta mesmo quando a etapa atual
                // (análise ou arquivamento) também é dele — antes, a tarefa
                // escondia o Responder e a enquete ficava sem resposta.
                'disponivel' => $caixa === self::ENTRADA && $situacao === 'aberta'
                    && $destinatario && !$analise,
                // Informe: durante a análise o responsável atual e quem encaminhou
                // trocam informações e reenviam o registro um ao outro (§11).
                // A análise concluída fecha a troca de informações: o informe já
                // está analisado e segue para o arquivamento (§11).
                'podeReenviarInforme' => !$arquivada && !$analisada
                    && (string) ($registro->modalidade ?? '') === informes::MODALIDADE
                    && (informes::acompanhante_de($registro) === $userid
                        || ($donoetapa && $etapa && $etapa->tipo === tarefas::ANALISE)),
                // Informações acrescentadas ao informe: a linha sinaliza sempre que
                // uma informação nova foi registrada, com a última e o seu autor.
                // Informe: quem encaminhou marca a própria coluna da check-list no
                // modal "Atualizar check-list" da Caixa, até o arquivamento (§11).
                'podeAtualizarChecklist' => self::criador_marca_checklist($registro, $userid),
                // Informe "Fora do fluxo": o acompanhante preenche os campos que a
                // modalidade de informe marcou como dele (§11).
                // Formulário com a modalidade de fluxo "Fora do fluxo": a tela troca o
                // rótulo do Ver formulário por Verificar (§11).
                'semfluxo' => !empty($registro->semfluxo),
                'podePreencherCampos' => (string) ($registro->modalidade ?? '') === informes::MODALIDADE
                    && informes::pode_preencher_campos($enqueteid, $userid),
                'informacoes' => (int) ($resumosreenvio[$enqueteid]['total'] ?? 0),
                'informacoesnovas' => (int) ($resumosreenvio[$enqueteid]['novas'] ?? 0),
                'informacaoautor' => (string) ($resumosreenvio[$enqueteid]['autor'] ?? ''),
                'informacaotitulo' => (string) ($resumosreenvio[$enqueteid]['title'] ?? ''),
                'informacaodata' => (int) ($resumosreenvio[$enqueteid]['timecreated'] ?? 0),
                // Selo "Nova informação": alteração no Verificar ainda não vista (§11).
                'novainformacao' => isset($alteracoesnovas[$enqueteid]),
            ];
            $saida[] = $item;
            $vistos[$enqueteid] = true;
        }

        // Acompanhamento do envio: nem resposta nem tarefa — só os selos do fluxo
        // e o Detalhes. As chaves são as mesmas de um item normal, para os filtros
        // da tela valerem igual.
        foreach ($acompanhamentos as $registro) {
            $enqueteid = (int) $registro->id;
            if (isset($vistos[$enqueteid])) {
                continue;
            }
            $arquivada = (int) $registro->arquivadaem > 0;
            $situacaoenquete = (string) ($registro->modalidade ?? 'enquete');
            $progressoenquete = $progresso[$enqueteid] ?? ['analises' => 0, 'concluidas' => 0];
            $analisada = $progressoenquete['analises'] > 0
                && $progressoenquete['concluidas'] >= $progressoenquete['analises'];
            $saida[] = [
                'id' => 0,
                'enqueteid' => $enqueteid,
                'caixa' => $caixa,
                'name' => (string) $registro->title,
                'title' => (string) $registro->title,
                'modalidade' => $situacaoenquete,
                'modalidadeid' => (int) $registro->modalidadeid,
                'informemodalidadetextonome' => $situacaoenquete === informes::MODALIDADE
                    ? ($modalidadestextos[(int) ($registro->informemodalidadetextoid ?? 0)] ?? '')
                    : '',
                'datainicio' => (int) $registro->datainicio,
                'datafim' => (int) $registro->datafim,
                'situacao' => self::situacao($registro),
                'analise' => false,
                'respondida' => false,
                'concluida' => false,
                'destinatario' => false,
                'paraAnalisar' => false,
                'podeMotivos' => false,
                'diario' => $situacaoenquete === diarios::MODALIDADE,
                'rotina' => $situacaoenquete === rotinas::MODALIDADE,
                'arquivamento' => $arquivada || $analisada,
                // Quem acompanha (o criador ou o acompanhante fora do fluxo) lê a
                // análise concluída do formulário e do aviso pelo selo da modalidade.
                'detalheAnalise' => !empty($etapasdousuario[$enqueteid][tarefas::ANALISE])
                    || self::le_analise_concluida($registro, $userid, $analisada),
                'detalheArquivo' => !empty($etapasdousuario[$enqueteid][tarefas::ARQUIVAMENTO]),
                'status' => $arquivada ? 'arquivado' : 'pendente',
                'acompanhamento' => true,
                'disponivel' => false,
                // Quem acompanha (o criador ou, sem fluxo, o acompanhante) acrescenta
                // uma informação ao informe em análise e o reenvia ao analista.
                'podeReenviarInforme' => !$arquivada && !$analisada
                    && $situacaoenquete === informes::MODALIDADE
                    && informes::acompanhante_de($registro) === $userid,
                // Informe: quem encaminhou marca a própria coluna da check-list no
                // modal "Atualizar check-list" da Caixa, até o arquivamento (§11).
                'podeAtualizarChecklist' => self::criador_marca_checklist($registro, $userid),
                // Informe "Fora do fluxo": o acompanhante preenche os campos que a
                // modalidade de informe marcou como dele (§11).
                // Formulário com a modalidade de fluxo "Fora do fluxo": a tela troca o
                // rótulo do Ver formulário por Verificar (§11).
                'semfluxo' => !empty($registro->semfluxo),
                'podePreencherCampos' => (string) ($registro->modalidade ?? '') === informes::MODALIDADE
                    && informes::pode_preencher_campos($enqueteid, $userid),
                'informacoes' => (int) ($resumosreenvio[$enqueteid]['total'] ?? 0),
                'informacoesnovas' => (int) ($resumosreenvio[$enqueteid]['novas'] ?? 0),
                'informacaoautor' => (string) ($resumosreenvio[$enqueteid]['autor'] ?? ''),
                'informacaotitulo' => (string) ($resumosreenvio[$enqueteid]['title'] ?? ''),
                'informacaodata' => (int) ($resumosreenvio[$enqueteid]['timecreated'] ?? 0),
                // Selo "Nova informação": alteração no Verificar ainda não vista (§11).
                'novainformacao' => isset($alteracoesnovas[$enqueteid]),
            ];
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
                    'modalidadeid' => 0,
                    'situacao' => 'aberta',
                    'analise' => $respondida,
                    'respondida' => $respondida,
                    'concluida' => false,
                    'destinatario' => false,
                    'paraAnalisar' => false,
                    'disponivel' => false,
                    'podeMotivos' => false,
                    'diario' => (string) ($pendente['modalidade'] ?? '') === diarios::MODALIDADE,
                    'rotina' => (string) ($pendente['modalidade'] ?? '') === rotinas::MODALIDADE,
                    // A etapa atual é o arquivamento dele (o payload não expõe
                    // `paraArquivar`: as telas usam `arquivamento`).
                    'arquivamento' => true,
                    'detalheAnalise' => !empty($etapasdousuario[$enqueteid][tarefas::ANALISE]),
                    'detalheArquivo' => !empty($etapasdousuario[$enqueteid][tarefas::ARQUIVAMENTO]),
                    'status' => 'pendente',
                    // O pendente de arquivamento não é etapa de análise: sem troca de informações.
                    'podeReenviarInforme' => false,
                    'podeAtualizarChecklist' => false,
                    'podePreencherCampos' => false,
                    'informacoes' => (int) ($resumosreenvio[$enqueteid]['total'] ?? 0),
                    'informacoesnovas' => (int) ($resumosreenvio[$enqueteid]['novas'] ?? 0),
                    'informacaoautor' => (string) ($resumosreenvio[$enqueteid]['autor'] ?? ''),
                    'informacaotitulo' => (string) ($resumosreenvio[$enqueteid]['title'] ?? ''),
                    'informacaodata' => (int) ($resumosreenvio[$enqueteid]['timecreated'] ?? 0),
                    // Selo "Nova informação": alteração no Verificar ainda não vista (§11).
                    'novainformacao' => isset($alteracoesnovas[$enqueteid]),
                ];
            }
        }

        return $saida;
    }

    /**
     * Grava a resposta do usuário e entrega a enquete à primeira etapa do fluxo.
     *
     * A enquete só aceita resposta dentro do período de abertura/encerramento e as
     * respostas são validadas contra a modalidade antes de qualquer gravação.
     *
     * @param int $enqueteid
     * @param int $userid respondente
     * @param array $respostas perguntas respondidas (ordem => valor)
     */
    public static function responder(int $enqueteid, int $userid, array $respostas): void {
        global $DB;
        // Quem já respondeu mantém a linha de saída e pode ter ganhado a de análise;
        // sem esta guarda a atualização para saída colidiria com o índice único.
        if (
            $DB->record_exists(self::TABELA_CAIXA, [
            'enqueteid' => $enqueteid,
            'userid' => $userid,
            'caixa' => self::SAIDA,
            ])
        ) {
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
        // A entrada de análise não responde: só o destinatário do snapshot da enquete responde.
        if (!in_array($userid, comum::ids_array($enquete->userids ?? null), true)) {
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
        if ((string) $enquete->modalidade === informes::MODALIDADE) {
            // Formulário do tipo Enquete: as perguntas vêm do snapshot do formulário.
            if (informes::natureza_do_informe($enquete) !== 'enquete') {
                throw new \moodle_exception('erro_enquete_nao_disponivel', 'local_gestaoacademica');
            }
            $perguntas = informes::perguntas_do_informe($enquete);
        } else {
            $modalidade = $DB->get_record(enquetes::TABELA_MODALIDADE, ['id' => $enquete->modalidadeid], '*', MUST_EXIST);
            $perguntas = json_decode((string) $modalidade->perguntas, true) ?: [];
        }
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
        // O responsável conclui a etapa dele; na enquete, no formulário e no aviso o
        // gestor do Moodle também conclui qualquer etapa (pelo Relatório, §15).
        if (!tarefas::pode_concluir($enqueteid, $userid)) {
            throw new \moodle_exception('erro_etapa_nao_permitida', 'local_gestaoacademica');
        }
        // A caixa movida é a do responsável pela etapa, mesmo quando o gestor
        // conclui no lugar dele: a tarefa sai da entrada de quem a recebeu.
        $responsavel = (int) $etapa->userid;
        $texto = trim((string) $parecer);
        // O parecer é opcional para concluir a análise: a etapa pode ser concluída
        // sem nenhum parecer gravado. Quando já existe parecer desta etapa, ele é
        // lido do registro (a tela grava o parecer antes e conclui sem reenviá-lo) e
        // entra no histórico; sem parecer, a conclusão segue normalmente.
        if ($etapa->tipo === tarefas::ANALISE && $texto === '') {
            $texto = trim((string) $DB->get_field('local_gestaoacademica_parecer', 'parecer', [
                'enqueteid' => $enqueteid,
                'userid' => $userid,
                'etapaid' => (int) $etapa->id,
            ]));
        }

        $transacao = $DB->start_delegated_transaction();
        if ($etapa->tipo === tarefas::ANALISE && $texto !== '') {
            self::gravar_parecer($enqueteid, $userid, $texto, (int) $etapa->id);
        }
        tarefas::concluir_etapa((int) $etapa->id, $userid);

        // A caixa do responsável vira histórico: trabalho concluído, não pendência.
        $entrada = $DB->get_record(self::TABELA_CAIXA, [
            'enqueteid' => $enqueteid,
            'userid' => $responsavel,
            'caixa' => self::ENTRADA,
        ]);
        if ($entrada) {
            // A mesma pessoa pode concluir mais de uma tarefa da mesma enquete e já
            // ter a linha de histórico da vez anterior: a caixa tem uma linha por
            // (enquete, usuário, caixa), então a entrada é apagada em vez de duplicar.
            $jaconcluiu = $DB->record_exists(self::TABELA_CAIXA, [
                'enqueteid' => $enqueteid,
                'userid' => $responsavel,
                'caixa' => self::ARQUIVAMENTO,
            ]);
            if ($jaconcluiu) {
                $DB->delete_records(self::TABELA_CAIXA, ['id' => $entrada->id]);
            } else {
                $DB->update_record(self::TABELA_CAIXA, (object) [
                    'id' => $entrada->id,
                    'caixa' => self::ARQUIVAMENTO,
                    'timemodified' => time(),
                ]);
            }
            // O movimento é da caixa do responsável, feito por quem concluiu.
            self::registrar_movimento($enqueteid, $responsavel, self::ENTRADA, self::ARQUIVAMENTO, $userid);
        }

        $proxima = tarefas::etapa_atual($enqueteid);
        if ($proxima) {
            self::entregar_etapa($proxima, $enqueteid, $userid);
        } else {
            // Sem próxima etapa, o fluxo termina aqui: última análise ou arquivamento.
            // `usermodified` é quem **encaminhou** (origem do fluxo, "Enviado por" no
            // detalhe e dono do card de acompanhamento da Caixa): o arquivamento não
            // pode substituí-lo pelo arquivador, senão o criador perde a linha na saída
            // e o registro passa a apontar para quem arquivou (§11).
            $agora = time();
            $DB->update_record(enquetes::TABELA_ENQUETE, (object) [
                'id' => $enqueteid,
                'arquivadaem' => $agora,
                'arquivadapor' => $userid,
                'timemodified' => $agora,
            ]);
            // Aviso aprovado: o post entra nos Avisos de todos os usuários pela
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
     * Com $vertudo (gestão, §15), a lista traz toda enquete que tem etapa de
     * análise, de qualquer analista. O selo “Analisada” continua vindo das etapas
     * pendentes **do usuário**: quem concluiu a própria análise vê a enquete em
     * “Analisadas” mesmo que outro analista ainda tenha etapa pendente. Sem etapa
     * dele na enquete, a gestão só a marca quando a análise inteira terminou.
     *
     * @param int $userid analista
     * @param bool $vertudo gestão vê todas as enquetes com etapa de análise
     * @return array
     */
    public static function analise_listar(int $userid, bool $vertudo = false, ?bool $diario = null, string $modalidade = ''): array {
        global $DB;
        $filtro = $vertudo ? '' : ' AND t.userid = :userid';
        // Modalidade pedida pela tela (o diário de rotina): vale no lugar do `diario`.
        if ($modalidade !== '' && in_array($modalidade, enquetes::MODALIDADES, true)) {
            $filtro .= ' AND e.modalidade = :modalidadetela';
            $diario = null;
        } else {
            $modalidade = '';
        }
        // O diário usa a modalidade da lista de presença: a coluna `diario` da linha da
        // lista separa as telas quando o chamador pede (null devolve as duas).
        // O diário tem modalidade própria (`diario`): a tela dele filtra por
        // modalidade, não pela antiga coluna da lista de presença.
        $sqldiario = $diario === null ? '' : ' AND e.modalidade = :modalidaddiario';
        // `pendentesdeste` conta só as etapas de análise do usuário da sessão; o
        // total geral só decide “Analisada” para a gestão que não tem etapa na
        // enquete. Antes, com $vertudo, a contagem era a da enquete inteira e a
        // gestão nunca via em “Analisadas” o que já tinha analisado.
        $sql = "SELECT e.id, e.title, e.datainicio, e.datafim, e.arquivadaem,
                       e.modalidade,
                       SUM(CASE WHEN t.situacao = :pendentegeral THEN 1 ELSE 0 END)
                           AS pendentesgeral,
                       SUM(CASE WHEN t.situacao = :pendentedeste AND t.userid = :analista THEN 1 ELSE 0 END)
                           AS pendentesdeste,
                       MAX(CASE WHEN t.situacao = :concluidadeste AND t.userid = :analistab THEN 1 ELSE 0 END)
                           AS concluidasdeste
                  FROM {" . tarefas::TABELA_ETAPA . "} t
                  JOIN {" . enquetes::TABELA_ENQUETE . "} e ON e.id = t.enqueteid
                 WHERE t.tipo = :tipo$filtro$sqldiario
              GROUP BY e.id, e.title, e.datainicio, e.datafim, e.arquivadaem, e.modalidade
              ORDER BY e.title";
        // Nomes sem prefixo comum: o Moodle troca o placeholder por nome e um
        // nome que é prefixo do outro corromperia a troca.
        $params = [
            'pendentegeral' => tarefas::PENDENTE,
            'pendentedeste' => tarefas::PENDENTE,
            'concluidadeste' => tarefas::CONCLUIDA,
            'tipo' => tarefas::ANALISE,
            'analista' => $userid,
            // O Moodle conta cada ocorrência do placeholder: o mesmo valor usado
            // duas vezes precisa de um nome por ocorrência.
            'analistab' => $userid,
        ];
        if ($diario !== null) {
            $params['modalidaddiario'] = $diario ? diarios::MODALIDADE : listas_presenca::MODALIDADE;
        }
        if ($modalidade !== '') {
            $params['modalidadetela'] = $modalidade;
        }
        if (!$vertudo) {
            $params['userid'] = $userid;
        }
        $enquetes = $DB->get_records_sql($sql, $params);
        // Totais só das enquetes deste analista: antes a lista lia as enquetes e as
        // respostas do site inteiro para preencher as colunas de poucos itens.
        $totais = $enquetes
            ? array_column(relatorios::resumo_enquetes(array_keys($enquetes)), null, 'id')
            : [];
        $saida = [];
        foreach ($enquetes as $enquete) {
            // "Enviado" (já analisada por ele) só quando não resta etapa pendente
            // dele. Sem etapa dele na enquete, a gestão vê “Analisada” quando a
            // análise inteira terminou (nenhuma etapa de análise pendente).
            $enviado = $vertudo && (int) $enquete->concluidasdeste === 0
                ? (int) $enquete->pendentesgeral === 0
                : (int) $enquete->pendentesdeste === 0;
            $saida[(int) $enquete->id] = self::item_analise($enquete, $totais, $enviado);
        }

        // Fluxo completo e etapa atual de cada enquete, em uma consulta só.
        $fluxos = tarefas::fluxo_por_enquetes(array_keys($saida));
        foreach ($saida as $id => &$item) {
            $item['etapas'] = $fluxos[$id]['etapas'] ?? [];
            $item['etapaatual'] = $fluxos[$id]['atual'] ?? null;
            $item['etapastotal'] = count($item['etapas']);
            $item['etapasconcluidas'] = count(array_filter(
                $item['etapas'],
                static fn(array $etapa): bool => $etapa['situacao'] === tarefas::CONCLUIDA
            ));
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
            'name' => (string) $enquete->title,
            'title' => (string) $enquete->title,
            'modalidade' => (string) ($enquete->modalidade ?? 'enquete'),
            'datainicio' => (int) $enquete->datainicio,
            'datafim' => (int) $enquete->datafim,
            'arquivado' => (int) $enquete->arquivadaem > 0,
            // Diário de instrução: a mesma modalidade da lista, separado na sidebar.
            'diario' => (string) ($enquete->modalidade ?? '') === diarios::MODALIDADE,
            'rotina' => (string) ($enquete->modalidade ?? '') === rotinas::MODALIDADE,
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
     * Na enquete anônima as respostas são devolvidas como nas demais, mas sem
     * o respondente: a resposta anônima é gravada com `userid = 0` e
     * `relatorios::respostas()` devolve `usuario` vazio.
     *
     * Com $vertudo (gestão, §15) qualquer enquete com etapa de análise abre para
     * leitura; parecer e conclusão continuam restritos à etapa atual do usuário.
     *
     * @param int $enqueteid
     * @param int $userid analista
     * @param bool $vertudo gestão lê a análise inteira
     * @return array
     */
    public static function analise_resultado(int $enqueteid, int $userid, bool $vertudo = false): array {
        global $DB;
        $etapas = tarefas::listar_etapas($enqueteid);
        $temetapa = $vertudo;
        foreach ($etapas as $etapa) {
            if ($etapa['tipo'] === tarefas::ANALISE && (int) $etapa['userid'] === $userid) {
                $temetapa = true;
                break;
            }
        }
        $enquete = $DB->get_record(enquetes::TABELA_ENQUETE, ['id' => $enqueteid], '*', IGNORE_MISSING);
        if (!$temetapa && $enquete) {
            // Formulário e aviso: quem encaminhou e o acompanhante leem a análise
            // concluída (sem parecer nem conclusão: esses exigem a etapa atual).
            $analises = array_filter($etapas, static fn(array $etapa): bool => $etapa['tipo'] === tarefas::ANALISE);
            $pendentes = array_filter($analises, static fn(array $etapa): bool => $etapa['situacao'] !== tarefas::CONCLUIDA);
            $temetapa = self::le_analise_concluida($enquete, $userid, $analises !== [] && $pendentes === []);
        }
        // Respondente da enquete identificada: lê a análise só com as próprias
        // respostas — sem pareceres, check-list nem estatísticas das demais (§11).
        $somenterespostas = false;
        if (!$temetapa && $enquete && (string) ($enquete->modalidade ?? 'enquete') === 'enquete'
                && empty($enquete->anonima)
                && $DB->record_exists(enquetes::TABELA_RESPOSTA, ['enqueteid' => $enqueteid, 'userid' => $userid])) {
            $temetapa = true;
            $somenterespostas = true;
        }
        if (!$temetapa || !$enquete) {
            throw self::erro_indisponivel($enqueteid);
        }
        $modalidade = (string) ($enquete->modalidade ?? 'enquete');
        $informe = $modalidade === informes::MODALIDADE;
        // Abrir a Análise conta como leitura das informações acrescentadas ao
        // informe: o selo de novidade da Caixa some também por este caminho (§11).
        // O que ele já tinha visto, lido antes de marcar: o modal sinaliza o novo.
        $vistoanterior = $informe ? informes::visto_anterior($enqueteid, $userid) : null;
        if ($informe) {
            informes::marcar_reenvios_vistos($enqueteid, $userid);
        }
        $publicacao = $modalidade === publicacoes::MODALIDADE;
        $listapresenca = $modalidade === listas_presenca::MODALIDADE;
        // O diário tem modalidade própria e não é respondido: entra na mesma regra
        // da lista de presença, senão a análise dele caía no teste de respostas.
        $diario = $modalidade === diarios::MODALIDADE;
        // O diário de rotina também não é respondido: o conteúdo são os registros.
        $rotina = $modalidade === rotinas::MODALIDADE;
        $temchecklist = !$somenterespostas && ($informe || $publicacao || self::enquete_com_checklist($enquete));
        // Informe, aviso, lista de presença e diário não têm respostas: o
        // conteúdo é o anexo/descrição, os campos da modalidade, as presenças e os
        // motivos, ou os eventos e os fatos observados.
        $semrespostas = $informe || $publicacao || $listapresenca || $diario || $rotina;
        if (!$semrespostas && !$DB->record_exists(enquetes::TABELA_RESPOSTA, ['enqueteid' => $enqueteid])) {
            throw self::erro_indisponivel($enqueteid);
        }
        $resumo = $semrespostas || $somenterespostas ? null
            : array_values(array_filter(relatorios::resumo_enquetes(), static fn($item) => $item['id'] === $enqueteid));
        // A anônima também traz as respostas: o que ela não traz é o respondente
        // (o `usuario` já sai vazio de `relatorios::listar()`).
        $respostas = $semrespostas ? []
            : ($somenterespostas
                ? relatorios::respostas_do_usuario($enqueteid, $userid)
                : relatorios::listar(relatorios::LIMITE, $enqueteid));
        // Formulário do tipo Enquete: as respostas de cada destinatário (§11).
        $naturezainforme = $informe ? informes::natureza_do_informe($enquete) : '';
        if ($naturezainforme === 'enquete' && !$somenterespostas) {
            $respostas = informes::respostas_do_informe($enquete);
        }
        $atual = tarefas::etapa_atual($enqueteid);
        $atualdetalhada = tarefas::etapa_atual_detalhada($enqueteid);
        // Responsável pela análise atual — ou o gestor do Moodle (enquete, formulário e aviso, §15).
        $podeparecer = $atual && tarefas::pode_concluir($enqueteid, $userid, tarefas::ANALISE)
            && (int) $enquete->arquivadaem === 0;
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
        $nomearquivador = '';
        if ((int) $enquete->arquivadapor > 0) {
            $nomesarquivadores = usuarios::nomes_por_ids([(int) $enquete->arquivadapor]);
            $nomearquivador = $nomesarquivadores[(int) $enquete->arquivadapor] ?? '';
        }
        return [
            'enquete' => [
                'id' => (int) $enquete->id,
                'name' => (string) $enquete->title,
                'title' => (string) $enquete->title,
                'modalidade' => (string) ($enquete->modalidade ?? 'enquete'),
                'anonima' => (bool) $enquete->anonima,
                'situacao' => self::situacao($enquete),
                'arquivadaem' => (int) $enquete->arquivadaem,
                'arquivadapor' => $nomearquivador,
                'timecreated' => (int) $enquete->timecreated,
                // Quem só respondeu não vê os nomes do fluxo (§12, como em `caixa_historico`).
                'criadopor' => $somenterespostas ? '' : ($criador[0]['nome'] ?? ''),
            // Fora do fluxo (§11): origem e acompanhante no detalhe.
            ] + informes::dados_sem_fluxo($enquete),
            'resumo' => $semrespostas ? null : ($resumo[0] ?? null),
            'anonima' => (bool) $enquete->anonima,
            'respostas' => $respostas,
            'arquivo' => $informe ? informes::arquivo_info($enqueteid) : null,
            // Check-list do informe e do aviso: o responsável pela etapa atual
            // marca os itens na própria tela de análise (§12 e §15).
            'checklist' => $temchecklist ? tarefas::checklist($enqueteid) : [],
            // Formulário: o que o usuário já tinha visto antes desta leitura (§11).
            'vistoanterior' => $vistoanterior,
            'podechecklist' => $temchecklist && tarefas::pode_marcar_checklist($enqueteid, $userid),
            // Aviso: o post guarda o texto renderizado e os valores dos slots.
            'texto' => $publicacao ? publicacoes::texto($enqueteid) : '',
            'campos' => $publicacao ? publicacoes::campos($enqueteid) : [],
            // Informe: as áreas de texto da modalidade, com o valor preenchido, e as
            // informações acrescentadas durante a análise (§11).
            'informecampos' => $informe ? informes::campos_com_reenvios($enqueteid, $enquete->campos ?? '') : [],
            // Siglas das legendas escolhidas nos campos do informe: a linha da
            // Caixa e os detalhes mostram a legenda sem abrir os campos (§11).
            'legendasiglas' => $informe ? informes::siglas_legendas($enquete->campos ?? '') : [],
            // Nome da modalidade de formulário: a área do cabeçalho do modal (gs-md).
            'informemodalidadetextonome' => $informe
                ? informes::nome_modalidade_texto((int) ($enquete->informemodalidadetextoid ?? 0))
                : '',
            'informacoes' => $informe ? count(informes::reenvios($enqueteid)) : 0,
            'recebidas' => $informe
                ? (int) (informes::resumo_reenvios([$enqueteid], $userid)[$enqueteid]['recebidas'] ?? 0)
                : 0,
            // Troca de informações do informe: o responsável pela análise e quem o
            // encaminhou acrescentam uma informação e reenviam ao outro.
            'reenvios' => $informe ? informes::reenvios($enqueteid) : [],
            'podereenviar' => $informe && informes::pode_reenviar($enqueteid, $userid),
            'lista' => self::resultado_modalidade((string) ($enquete->modalidade ?? ''), $enqueteid),
            'rotina' => $rotina ? rotinas::resultado($enqueteid)['rotina'] : null,
            'pareceres' => $somenterespostas ? [] : relatorios::pareceres_da_enquete($enqueteid),
            // Leitura do respondente: o modal mostra só as respostas dele.
            'somenterespostas' => $somenterespostas,
            // Formulário do tipo Enquete: o modal mostra as respostas dos destinatários.
            'natureza' => $naturezainforme,
            'pareceratual' => $pareceratual,
            'podeparecer' => $podeparecer,
            'podeconcluir' => $podeparecer,
            // Estatísticas por pergunta (gráficos do drawer): a mesma agregação do
            // Relatório de enquetes, com a distribuição e o peso do Likert.
            'perguntas' => $semrespostas || $somenterespostas ? [] : (relatorios::detalhar($enqueteid)['perguntas'] ?? []),
            'etapaatual' => $somenterespostas ? null : $atualdetalhada,
            'etapas' => $somenterespostas ? [] : $etapas,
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
    /**
     * Informe com check-list, ainda não arquivado, encaminhado pelo próprio usuário.
     *
     * @param \stdClass $registro linha da lista (modalidade, usermodified, arquivadaem, checklist)
     * @param int $userid
     * @return bool
     */
    private static function criador_marca_checklist(\stdClass $registro, int $userid): bool {
        // Sem fluxo, quem marca é o acompanhante, não quem encaminhou (§11).
        $responsavel = !empty($registro->semfluxo)
            ? (int) ($registro->acompanhanteid ?? 0)
            : (int) ($registro->usermodified ?? 0);
        if ((string) ($registro->modalidade ?? '') !== informes::MODALIDADE
            || (int) ($registro->arquivadaem ?? 0) > 0
            || $responsavel !== $userid) {
            return false;
        }
        $itens = json_decode((string) ($registro->checklist ?? ''), true);
        return is_array($itens) && count($itens) > 0;
    }

    /**
     * Registros que o usuário encaminhou e apenas acompanha (§11).
     *
     * O card de acompanhamento não é tarefa nem resposta: fica sempre na caixa
     * de **saída**, do encaminhamento ao arquivamento (antes ele começava na
     * entrada e só migrava ao ser arquivado). A **tarefa na entrada não o
     * remove**: quem encaminhou e também é o responsável pela primeira tarefa
     * (o docente da lista de presença, por exemplo) continua acompanhando o
     * registro na saída, onde o card da tarefa não aparece. Só o que já está na
     * própria saída substitui o card — a resposta do usuário e a tarefa que ele
     * concluiu, que é a mesma linha com outro estado. As linhas do boletim não
     * contam: elas existem para todo mundo e não são trabalho.
     *
     * Exceção: o registro **fora do fluxo** (informe, aviso, enquete, lista de
     * presença ou diário) fica na **entrada** do acompanhante enquanto houver
     * análise pendente e passa para a saída dele assim que for analisado (§11).
     *
     * Exceção do formulário **dentro do fluxo**: enquanto houver análise pendente,
     * o card fica na **entrada** de quem encaminhou (onde ele atualiza a check-list
     * e reenvia com nova informação) e só passa para a saída depois de analisado.
     *
     * @param int $userid quem encaminhou (ou o acompanhante, fora do fluxo)
     * @param string $caixa ENTRADA ou SAIDA
     * @return array
     */
    private static function acompanhamentos(int $userid, string $caixa): array {
        global $DB;

        // Entrada: o registro fora do fluxo ainda em análise, para o acompanhante (§11). Ele fica lá mesmo que o acompanhante já tenha
        // concluído uma tarefa do fluxo: quem acompanha segue o registro até o fim.
        if ($caixa === self::ENTRADA) {
            $sql = "SELECT e.id, e.title, e.modalidadeid, e.datainicio, e.datafim, e.arquivadaem,
                           e.modalidade, e.informemodalidadetextoid, e.usermodified, e.checklist,
                           e.semfluxo, e.acompanhanteid
                      FROM {" . enquetes::TABELA_ENQUETE . "} e
                     WHERE e.arquivadaem = 0
                       AND ((e.semfluxo = 1 AND e.acompanhanteid = :acompanhante
                             AND " . self::sql_analise_pendente('e', 'acp') . ")
                            OR (" . self::sql_formulario_em_analise_do_criador('e', 'criador') . "))
                  ORDER BY e.title";
            return array_values($DB->get_records_sql($sql, [
                'acompanhante' => $userid,
                'criador' => $userid,
            ] + self::params_formulario_em_analise() + self::params_analise_pendente('acp')));
        }
        if ($caixa !== self::SAIDA) {
            return [];
        }

        // Saída: o criador acompanha o que encaminhou — inclusive fora do fluxo,
        // do envio ao arquivamento —; fora do fluxo, o acompanhante também, só
        // depois do arquivamento.
        $sql = "SELECT e.id, e.title, e.modalidadeid, e.datainicio, e.datafim, e.arquivadaem,
                       e.modalidade, e.informemodalidadetextoid, e.usermodified, e.checklist,
                       e.semfluxo, e.acompanhanteid
                  FROM {" . enquetes::TABELA_ENQUETE . "} e
                 WHERE (e.usermodified = :userid
                        OR (e.semfluxo = 1 AND e.acompanhanteid = :acompanhante
                            AND (e.arquivadaem > 0 OR NOT " . self::sql_analise_pendente('e', 'acps') . ")))
                   AND NOT EXISTS (SELECT 1
                                     FROM {" . self::TABELA_CAIXA . "} c
                                    WHERE c.enqueteid = e.id
                                      AND c.userid = :userid2
                                      AND c.caixa IN (:saida, :arquivamento))
                   AND NOT (" . self::sql_formulario_em_analise_do_criador('e', 'criador') . ")
              ORDER BY e.title";
        // Formulário fora do fluxo (§11): quem encaminhou e o acompanhante
        // escolhido seguem o registro.
        return array_values($DB->get_records_sql($sql, [
            'userid' => $userid,
            'acompanhante' => $userid,
            'userid2' => $userid,
            'saida' => self::SAIDA,
            'arquivamento' => self::ARQUIVAMENTO,
            'criador' => $userid,
        ] + self::params_formulario_em_analise() + self::params_analise_pendente('acps')));
    }

    /**
     * Condição SQL: o registro ainda tem etapa de **análise** pendente.
     *
     * O acompanhante fora do fluxo segue o formulário na entrada enquanto houver
     * análise pendente; analisado (ou arquivado), o card passa para a saída (§11).
     *
     * @param string $alias alias da tabela de enquetes
     * @param string $sufixo sufixo dos parâmetros (a mesma consulta pode usar duas vezes)
     * @return string
     */
    private static function sql_analise_pendente(string $alias, string $sufixo): string {
        return "EXISTS (SELECT 1
                          FROM {" . tarefas::TABELA_ETAPA . "} ap{$sufixo}
                         WHERE ap{$sufixo}.enqueteid = {$alias}.id
                           AND ap{$sufixo}.tipo = :aptipo{$sufixo}
                           AND ap{$sufixo}.situacao = :apsituacao{$sufixo})";
    }

    /**
     * Parâmetros de {@see sql_analise_pendente()}.
     *
     * @param string $sufixo o mesmo sufixo da condição
     * @return array
     */
    private static function params_analise_pendente(string $sufixo): array {
        return ["aptipo{$sufixo}" => tarefas::ANALISE, "apsituacao{$sufixo}" => tarefas::PENDENTE];
    }

    /**
     * Condição SQL do formulário **dentro do fluxo** ainda em análise, visto por
     * quem o encaminhou.
     *
     * Esse formulário fica na **entrada** do criador enquanto houver etapa de
     * análise pendente — é ali que ele atualiza a própria coluna da check-list,
     * acrescenta uma informação e reenvia o formulário ao analista (§11). Concluídas
     * as análises, o card passa para a saída. A mesma condição inclui o card na
     * entrada e o exclui da saída, para ele nunca aparecer nas duas.
     *
     * @param string $alias alias da tabela de enquetes
     * @param string $param nome do parâmetro com o id de quem encaminhou
     * @return string
     */
    private static function sql_formulario_em_analise_do_criador(string $alias, string $param): string {
        return "{$alias}.modalidade = :fmmodalidade{$param} AND {$alias}.semfluxo = 0
                AND {$alias}.usermodified = :{$param} AND {$alias}.arquivadaem = 0
                AND EXISTS (SELECT 1
                              FROM {" . tarefas::TABELA_ETAPA . "} fe
                             WHERE fe.enqueteid = {$alias}.id
                               AND fe.tipo = :fmtipo{$param}
                               AND fe.situacao = :fmsituacao{$param})";
    }

    /**
     * Parâmetros fixos de {@see sql_formulario_em_analise_do_criador()} com o
     * parâmetro `criador`.
     *
     * @return array
     */
    private static function params_formulario_em_analise(): array {
        return [
            'fmmodalidadecriador' => informes::MODALIDADE,
            'fmtipocriador' => tarefas::ANALISE,
            'fmsituacaocriador' => tarefas::PENDENTE,
        ];
    }


    /**
     * Registros cuja etapa de arquivamento atual é do usuário.
     *
     * @param int $userid responsável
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
        $enquetes = $DB->get_records_select(
            enquetes::TABELA_ENQUETE,
            "id $insql AND arquivadaem = :pendente",
            $params,
            'title',
            'id, title, datainicio, datafim, modalidade, informemodalidadetextoid'
        );
        // Uma consulta para os nomes das modalidades de informe de todos os pendentes.
        $modalidadestextos = informes::nomes_modalidades_texto(array_map(
            static fn($enquete): int => (int) ($enquete->informemodalidadetextoid ?? 0),
            $enquetes
        ));
        $saida = [];
        foreach ($enquetes as $enquete) {
            $saida[] = [
                'enqueteid' => (int) $enquete->id,
                'name' => (string) $enquete->title,
                'title' => (string) $enquete->title,
                'modalidade' => (string) ($enquete->modalidade ?? 'enquete'),
                'informemodalidadetextonome' => (string) ($enquete->modalidade ?? 'enquete') === informes::MODALIDADE
                    ? ($modalidadestextos[(int) ($enquete->informemodalidadetextoid ?? 0)] ?? '')
                    : '',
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
     * Valida as respostas contra as perguntas da modalidade e devolve a lista normalizada.
     *
     * Cada tipo tem a sua regra: texto livre precisa de conteúdo, numérica precisa
     * de número e as de alternativa precisam de um valor existente na modalidade.
     *
     * @param array $perguntas perguntas da modalidade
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

            if ($tipo === 'rotulo') {
                $saida[] = '';
                continue;
            }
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
     * Registra que o informe sem fluxo foi para a caixa de saída do acompanhante.
     *
     * A saída dele lê o registro pelo `acompanhanteid` (card de acompanhamento,
     * sem linha na `_caixa`); o movimento deixa no histórico quem o encaminhou e
     * para quem.
     *
     * @param int $enqueteid
     * @param int $acompanhanteid
     * @param int $feitopor quem encaminhou (origem)
     */
    public static function registrar_acompanhamento(int $enqueteid, int $acompanhanteid, int $feitopor): void {
        self::registrar_movimento($enqueteid, $acompanhanteid, null, self::SAIDA, $feitopor);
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

    /**
     * Enquete encaminhada com check-list herdada da modalidade de enquete (§11).
     *
     * @param \stdClass $enquete registro da `_enquete`
     * @return bool
     */
    private static function enquete_com_checklist(\stdClass $enquete): bool {
        // Enquete, diários de rotina e de instrução e lista de presença herdam a
        // check-list da modalidade (§11).
        return in_array((string) ($enquete->modalidade ?? ''),
            ['enquete', rotinas::MODALIDADE, diarios::MODALIDADE, listas_presenca::MODALIDADE], true)
            && (int) ($enquete->informemodalidadeid ?? 0) > 0;
    }
}
