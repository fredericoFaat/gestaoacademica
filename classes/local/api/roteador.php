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

use local_gestaoacademica\local\api\acoes\acoes_cadastros;
use local_gestaoacademica\local\api\acoes\acoes_classificador;
use local_gestaoacademica\local\api\acoes\acoes_curriculo;
use local_gestaoacademica\local\api\acoes\acoes_enquetes;
use local_gestaoacademica\local\api\acoes\acoes_fluxo;
use local_gestaoacademica\local\api\acoes\acoes_informes;
use local_gestaoacademica\local\api\acoes\acoes_listas;
use local_gestaoacademica\local\api\acoes\acoes_publicacoes;
use local_gestaoacademica\local\api\acoes\acoes_relatorios;
use local_gestaoacademica\local\capabilities;
use local_gestaoacademica\local\servicos\autorizacoes;

/**
 * Roteador HTTP da API do plugin (§14).
 *
 * O arquivo `ajax/api.php` é só o ponto de entrada: define `AJAX_SCRIPT`,
 * carrega o Moodle e chama este roteador. Aqui ficam o envelope, a sesskey, o
 * mapa de capabilities e o tratamento uniforme de exceções. Cada domínio
 * executa as suas ações em `local\api\acoes\acoes_*`.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class roteador {
    /**
     * Handlers na ordem em que o roteador procura a ação.
     *
     * A ordem não muda o contrato: cada handler devolve `true` só quando tratou
     * a ação. A lista é também a fonte do teste de cobertura das ações.
     *
     * @var class-string[]
     */
    private const HANDLERS = [
        acoes_cadastros::class,
        acoes_enquetes::class,
        acoes_informes::class,
        acoes_publicacoes::class,
        acoes_listas::class,
        acoes_curriculo::class,
        acoes_classificador::class,
        acoes_relatorios::class,
        acoes_fluxo::class,
    ];

    /**
     * Executa a requisição da API.
     */
    public static function executar(): void {
        header('Content-Type: application/json; charset=utf-8');
        if (!isloggedin() || isguestuser()) {
            resposta::enviar(['ok' => false, 'error' => get_string('api_erro_login', 'local_gestaoacademica')], 403);
        }
        require_login();
        // Sem perfil no plugin nenhuma operação é aceita, nem as da Caixa (§15).
        if (!\local_gestaoacademica\local\capabilities::tem_perfil()) {
            resposta::enviar(['ok' => false, 'error' => get_string('erro_sem_perfil', 'local_gestaoacademica')], 403);
        }

        $corpo = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($corpo)) {
            resposta::enviar(['ok' => false, 'error' => get_string('api_erro_requisicao_invalida', 'local_gestaoacademica')], 400);
        }

        // A sesskey é validada antes de qualquer operação (§14, item 3).
        $sesskey = (string) ($corpo['sesskey'] ?? '');
        if ($sesskey === '' || !hash_equals(sesskey(), $sesskey)) {
            resposta::enviar(['ok' => false, 'error' => get_string('sessao_expirada', 'local_gestaoacademica')], 403);
        }

        $action = (string) ($corpo['action'] ?? '');
        $payload = $corpo['payload'] ?? [];
        if (!is_array($payload)) {
            resposta::enviar(['ok' => false, 'error' => get_string('api_erro_dados_invalidos', 'local_gestaoacademica')], 400);
        }

        $operacoes = operacoes::mapa();
        if (!array_key_exists($action, $operacoes)) {
            resposta::enviar(['ok' => false, 'error' => get_string('api_erro_operacao_desconhecida', 'local_gestaoacademica')], 400);
        }

        if (!self::liberada_ao_tecnico($action, $payload) && !self::leitura_propria($action, $payload)) {
            self::autorizar($action, $operacoes[$action]);
        }

        try {
            // Transação de envelope: inclui gravações do serviço e chamadas de
            // auditoria feitas pelo handler. As transações delegadas dos serviços
            // ficam aninhadas; `resposta::enviar()` confirma só no JSON de sucesso
            // e reverte qualquer resposta de erro (GA-09).
            resposta::iniciar_transacao_api();
            foreach (self::HANDLERS as $handler) {
                if ($handler::executar($action, $payload)) {
                    return;
                }
            }
            // O mapa e os handlers não devem divergir; se divergirem, a ação
            // existe mas não tem implementação carregada.
            resposta::enviar(['ok' => false, 'error' => get_string('api_erro_operacao_desconhecida', 'local_gestaoacademica')], 400);
        } catch (\dml_missing_record_exception $e) {
            // Id que já não existe: a mensagem do dml é de depuração e não vai
            // para a tela (§14).
            debugging($e->getMessage(), DEBUG_DEVELOPER);
            resposta::enviar([
                'ok' => false,
                'error' => get_string('erro_referencia_invalida', 'local_gestaoacademica'),
            ], 400);
        } catch (\dml_exception $e) {
            debugging($e->getMessage(), DEBUG_DEVELOPER);
            resposta::enviar(['ok' => false, 'error' => get_string('api_erro_interno', 'local_gestaoacademica')], 500);
        } catch (\moodle_exception $e) {
            // Exceção de domínio: a mensagem é neutra e já vem traduzida.
            $status = 400;
            if (
                in_array($e->errorcode, ['erro_programacao_sem_permissao', 'erro_questao_sem_permissao',
                    'erro_questao_fora_do_relatorio'], true)
            ) {
                $status = 403;
            } else if ($e->errorcode === 'erro_programacao_desatualizada') {
                $status = 409;
            }
            resposta::enviar(['ok' => false, 'error' => $e->getMessage()], $status);
        } catch (\Throwable $e) {
            debugging($e->getMessage(), DEBUG_DEVELOPER);
            resposta::enviar(['ok' => false, 'error' => get_string('api_erro_interno', 'local_gestaoacademica')], 500);
        }
    }

    /**
     * Operações que o técnico acadêmico usa como a gestão (§15).
     *
     * A programação é gerida por ele (`programacao::pode_gerir()`): CSV completo
     * da entidade. Na enquete, no informe e no aviso, com o botão liberado na matriz
     * (`autorizacoes::gere_servico()`), ele vê a lista de cadastrados e usa o CSV
     * — editar e excluir continuam com `manage`. As demais seguem o mapa.
     *
     * @param string $action
     * @param array $payload
     * @return bool
     */
    private static function liberada_ao_tecnico(string $action, array $payload): bool {
        $csv = in_array($action, ['exportar', 'modalidade', 'previa', 'importar'], true);
        $entidade = (string) ($payload['entidade'] ?? '');
        if ($csv && $entidade === 'programacao') {
            return \local_gestaoacademica\local\servicos\programacao::pode_gerir();
        }
        $servico = [
            'informe' => 'informe',
            'publicacao' => 'publicacao',
        ];
        if ($csv && isset($servico[$entidade])) {
            return autorizacoes::gere_servico($servico[$entidade]);
        }
        if ($action === 'publicacao_listar') {
            return autorizacoes::gere_servico('publicacao');
        }
        if ($action === 'informe_listar') {
            return autorizacoes::gere_servico('informe');
        }
        return false;
    }

    /** Operações que o discente pode chamar sobre o próprio perfil (`userid` dele). */
    private const LEITURA_PROPRIA = ['neuro_relatorio', 'cognitivo_parecer_listar'];

    /**
     * Leitura do próprio perfil discente pelo discente (Visão geral do perfil
     * discente na página do curso do formato Moderno): o discente não lê
     * relatórios (§15), mas lê o **próprio** perfil cognitivo e os pareceres
     * **publicados** sobre ele. Vale só para o `userid` da sessão.
     *
     * @param string $action
     * @param array $payload
     * @return bool
     */
    public static function leitura_propria(string $action, array $payload): bool {
        global $USER;
        $userid = (int) $USER->id;
        return in_array($action, self::LEITURA_PROPRIA, true)
            && $userid > 0
            && (int) ($payload['userid'] ?? 0) === $userid
            && in_array(autorizacoes::PERFIL_DISCENTE, autorizacoes::perfis_do_usuario($userid), true);
    }

    /**
     * O usuário da sessão lê o relatório Perfil discente pelas regras normais
     * (sem a exceção da leitura do próprio perfil).
     *
     * @return bool
     */
    public static function le_perfil_discente(): bool {
        global $USER;
        return !autorizacoes::somente_discente((int) $USER->id)
            && (capabilities::can_view_relatorios_discente()
                || autorizacoes::permite_operacao('neuro_relatorio', (int) $USER->id));
    }

    /**
     * Aplica a capability da operação, com as chaves de leitura por perfil.
     *
     * @param string $action
     * @param string|null $capacidade
     */
    private static function autorizar(string $action, ?string $capacidade): void {
        global $USER;

        // O serviço da operação valida o alvo e o contexto antes de gravar.
        // Diferente de null, este marcador torna explícito que a autorização
        // não é uma capability global nem uma permissão da matriz de botões.
        if ($capacidade === operacoes::REGISTRO) {
            return;
        }

        // O discente (só esse perfil) não lê relatórios (§15): as operações dos
        // relatórios por estudante e todas as que a matriz liga a uma chave
        // `rel_*` recusam, mesmo as abertas a qualquer usuário logado.
        if (
            autorizacoes::somente_discente((int) $USER->id)
                && ($capacidade === capabilities::RELATORIOS_COMUM
                    || $capacidade === capabilities::RELATORIOS_DISCENTE
                    || array_key_exists($action, autorizacoes::OPERACOES))
        ) {
            resposta::enviar(['ok' => false, 'error' => get_string('erro_sem_relatorios', 'local_gestaoacademica')], 403);
        }

        if ($capacidade === capabilities::RELATORIOS_DISCENTE) {
            if (
                !capabilities::can_view_relatorios_discente()
                    && !autorizacoes::permite_operacao($action, (int) $USER->id)
            ) {
                resposta::enviar(['ok' => false, 'error' => get_string('api_erro_sem_permissao', 'local_gestaoacademica')], 403);
            }
            return;
        }
        if ($capacidade === capabilities::RELATORIOS_COMUM) {
            if (!isloggedin() || isguestuser()) {
                resposta::enviar(['ok' => false, 'error' => get_string('api_erro_sem_permissao', 'local_gestaoacademica')], 403);
            }
            return;
        }
        if (
            $capacidade !== null && !capabilities::can($capacidade)
                && !autorizacoes::permite_operacao($action, (int) $USER->id)
        ) {
            resposta::enviar(['ok' => false, 'error' => get_string('api_erro_sem_permissao', 'local_gestaoacademica')], 403);
        }
    }

    /**
     * Informa se a ação existe no mapa (sem executá-la).
     *
     * @param string $action
     * @return bool
     */
    public static function suportada(string $action): bool {
        return array_key_exists($action, operacoes::mapa());
    }

    /**
     * Handlers registrados, para o teste de cobertura.
     *
     * @return class-string[]
     */
    public static function handlers(): array {
        return self::HANDLERS;
    }
}
