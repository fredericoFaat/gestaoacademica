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

namespace local_gestaoacademica\local\api;

use local_gestaoacademica\local\auditoria;
use local_gestaoacademica\local\servicos\competencias;

/**
 * Resposta e auditoria compartilhadas pelos handlers da API.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class resposta {
    /**
     * Transação externa que une a operação da API e a respectiva auditoria.
     *
     * @var mixed
     */
    private static $transacaoapi = null;

    /**
     * Abre a transação da requisição antes do despacho da operação.
     *
     * As transações delegadas iniciadas pelos serviços passam a ser aninhadas
     * nesta. Assim, a resposta de sucesso só confirma depois de a ação e sua
     * auditoria terminarem; qualquer resposta de erro desfaz ambas.
     */
    public static function iniciar_transacao_api(): void {
        global $DB;

        if (self::$transacaoapi !== null) {
            throw new \coding_exception('A transação da API já foi iniciada.');
        }
        self::$transacaoapi = $DB->start_delegated_transaction();
    }

    /**
     * Envia a resposta JSON e encerra.
     *
     * @param array $dados
     * @param int $status
     */
    public static function enviar(array $dados, int $status = 200): void {
        $json = json_encode($dados, JSON_UNESCAPED_UNICODE);
        $sucesso = $status >= 200 && $status < 400 && ($dados['ok'] ?? true) !== false;
        self::finalizar_transacao_api($sucesso && $json !== false);
        if ($json === false) {
            $status = 500;
            $json = json_encode(['ok' => false, 'error' => get_string('api_erro_interno', 'local_gestaoacademica')]);
        }
        http_response_code($status);
        echo $json;
        exit;
    }

    /**
     * Confirma em sucesso e desfaz em erro; o rollback delegado lança a exceção
     * recebida por contrato do Moodle, que é consumida aqui para manter o JSON.
     *
     * @param bool $confirmar
     */
    private static function finalizar_transacao_api(bool $confirmar): void {
        $transacao = self::$transacaoapi;
        self::$transacaoapi = null;
        if ($transacao === null || $transacao->is_disposed()) {
            return;
        }

        if ($confirmar) {
            try {
                $transacao->allow_commit();
            } catch (\Throwable $e) {
                if (!$transacao->is_disposed()) {
                    try {
                        $transacao->rollback($e);
                    } catch (\Throwable $ignorado) {
                        // Propaga-se o erro original do commit ao roteador.
                    }
                }
                throw $e;
            }
            return;
        }

        try {
            $transacao->rollback(new \RuntimeException('A operação da API foi revertida.'));
        } catch (\Throwable $ignorado) {
            // O Moodle lança a exceção passada ao rollback depois de desfazer.
        }
    }

    /**
     * Registra a ação na trilha de auditoria (§10).
     */
    public static function auditar(string $action, string $entity, int $itemid, string $description, array $dados = []): void {
        global $USER;
        auditoria::registrar($action, $entity, $itemid, $description, $dados, (int) $USER->id);
    }

    /**
     * Etapa do fluxo de competências, perfis e funções cognitivas.
     */
    public static function campo_competencia(array $payload): string {
        $entidade = (string) ($payload['entidade'] ?? competencias::COMPETENCIA);
        return in_array($entidade, competencias::CAMPOS, true) ? $entidade : competencias::COMPETENCIA;
    }

    /**
     * Etapa do fluxo de especialidades.
     */
    public static function campo_especialidade(array $payload): string {
        $entidade = (string) ($payload['entidade'] ?? 'quadro');
        return in_array($entidade, ['quadro', 'especialidade', 'certificacao'], true) ? $entidade : 'quadro';
    }
}
