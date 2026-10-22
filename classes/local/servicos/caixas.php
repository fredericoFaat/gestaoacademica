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
 * Caixas das enquetes: entrada, saída e análise (decisão registrada no AGENTS.md §11).
 *
 * Fluxo: encaminhada ao grupo → entrada dos usuários do grupo → respondida →
 * saída do respondente e entrada dos analistas do tipo. Cada mudança grava
 * uma linha em movimento (histórico simples, sem cadeia SHA-256).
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

    /**
     * Entrega a enquete a todos os usuários dos grupos. Chamado no encaminhamento.
     *
     * Usa o snapshot userids de cada grupo e grava uma linha por usuário, sem repetir.
     * Devolve quantas caixas novas foram criadas (0 quando a entrega já estava feita).
     *
     * @param int $enqueteid
     * @param int[] $groupids
     * @param int $userid quem encaminhou (0 no backfill do upgrade)
     * @return int total de caixas criadas
     */
    public static function entregar_ao_grupo(int $enqueteid, array $groupids, int $userid): int {
        global $DB;
        $destinatarios = gestor::usuarios_de_grupos($groupids);
        $agora = time();
        $criadas = 0;
        foreach ($destinatarios as $uid) {
            if ($DB->record_exists(self::TABELA_CAIXA, ['enqueteid' => $enqueteid, 'userid' => $uid])) {
                continue;
            }
            $DB->insert_record(self::TABELA_CAIXA, (object) [
                'enqueteid' => $enqueteid,
                'userid' => (int) $uid,
                'caixa' => self::ENTRADA,
                'timecreated' => $agora,
                'timemodified' => $agora,
            ]);
            self::registrar_movimento($enqueteid, (int) $uid, null, self::ENTRADA, $userid);
            $criadas++;
        }
        return $criadas;
    }

    /**
     * Reentrega as enquetes já existentes às caixas dos destinatários.
     *
     * Corrige o intervalo em que as tabelas de caixa ainda não existiam: enquetes
     * gravadas antes do upgrade ficavam sem nenhuma linha em local_gestaoacademica_caixa.
     * É idempotente — quem já tem caixa não é tocado — e pode rodar em toda atualização.
     *
     * @return int total de caixas criadas
     */
    public static function sincronizar_entregas(): int {
        global $DB;
        $criadas = 0;
        $enquetes = $DB->get_records(enquetes::TABELA_ENQUETE, null, 'id', 'id, groupids');
        foreach ($enquetes as $enquete) {
            $grupos = json_decode((string) $enquete->groupids, true) ?: [];
            $criadas += self::entregar_ao_grupo((int) $enquete->id, $grupos, 0);
        }
        return $criadas;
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
        $registro = $DB->get_record(self::TABELA_CAIXA, ['enqueteid' => $enqueteid, 'userid' => $userid]);
        if (!$registro) {
            throw new \moodle_exception('erro_enquete_nao_disponivel', 'local_gestaoacademica');
        }
        $enquete = $DB->get_record(enquetes::TABELA_ENQUETE, ['id' => $enqueteid], '*', MUST_EXIST);
        $modelo = $DB->get_record(enquetes::TABELA_MODELO, ['id' => $enquete->modeloid], '*', MUST_EXIST);
        return [
            'enquete' => [
                'id' => (int) $enquete->id,
                'name' => (string) $enquete->name,
                'code' => (string) $enquete->code,
                'datainicio' => (int) $enquete->datainicio,
                'datafim' => (int) $enquete->datafim,
                'anonima' => (bool) $enquete->anonima,
                'caixa' => (string) $registro->caixa,
                'situacao' => self::situacao($enquete),
                'disponivel' => self::disponivel($enquete),
            ],
            'perguntas' => json_decode((string) $modelo->perguntas, true) ?: [],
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
     * Lista as enquetes de uma caixa do usuário, com o nome e o código da enquete.
     *
     * @param int $userid
     * @param string $caixa ENTRADA ou SAIDA
     * @return array
     */
    public static function listar(int $userid, string $caixa): array {
        global $DB;
        $sql = "SELECT c.id, c.enqueteid, c.caixa, e.name, e.code, e.modeloid, e.datainicio, e.datafim
                  FROM {" . self::TABELA_CAIXA . "} c
                  JOIN {" . enquetes::TABELA_ENQUETE . "} e ON e.id = c.enqueteid
                 WHERE c.userid = :userid AND c.caixa = :caixa
              ORDER BY e.name";
        $registros = $DB->get_records_sql($sql, ['userid' => $userid, 'caixa' => $caixa]);
        $saida = [];
        foreach ($registros as $registro) {
            // A janela de resposta vem do servidor: a lista já diz se pode responder.
            $situacao = self::situacao($registro);
            $saida[] = [
                'id' => (int) $registro->id,
                'enqueteid' => (int) $registro->enqueteid,
                'caixa' => (string) $registro->caixa,
                'name' => (string) $registro->name,
                'code' => (string) $registro->code,
                'modeloid' => (int) $registro->modeloid,
                'datainicio' => (int) $registro->datainicio,
                'datafim' => (int) $registro->datafim,
                'situacao' => $situacao,
                'disponivel' => $situacao === 'aberta',
            ];
        }
        return $saida;
    }

    /**
     * Grava a resposta do usuário e movimenta a enquete: sai da entrada, vai para a saída,
     * e entra na caixa de análise de cada analista do tipo.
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
        $caixa = $DB->get_record(self::TABELA_CAIXA, ['enqueteid' => $enqueteid, 'userid' => $userid]);
        if (!$caixa || $caixa->caixa !== self::ENTRADA) {
            throw new \moodle_exception('erro_enquete_nao_disponivel', 'local_gestaoacademica');
        }
        $enquete = $DB->get_record(enquetes::TABELA_ENQUETE, ['id' => $enqueteid], '*', MUST_EXIST);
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

        // Análise: os analistas do tipo recebem a enquete na caixa de entrada.
        $tipo = $DB->get_record(enquetes::TABELA_TIPO, ['id' => $enquete->tipoid], '*', MUST_EXIST);
        foreach (json_decode((string) $tipo->analistaids, true) ?: [] as $analista) {
            $existe = $DB->get_record(self::TABELA_CAIXA, ['enqueteid' => $enqueteid, 'userid' => (int) $analista]);
            if ($existe) {
                continue;
            }
            $DB->insert_record(self::TABELA_CAIXA, (object) [
                'enqueteid' => $enqueteid,
                'userid' => (int) $analista,
                'caixa' => self::ENTRADA,
                'timecreated' => $agora,
                'timemodified' => $agora,
            ]);
            self::registrar_movimento($enqueteid, (int) $analista, null, self::ENTRADA, $userid);
        }
        $transacao->allow_commit();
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
