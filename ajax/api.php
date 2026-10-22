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

/**
 * API AJAX do plugin gestaoacademica (AGENTS.md §14).
 *
 * Corpo esperado: {action, payload, sesskey}. Resposta: {ok: true, ...} ou
 * {ok: false, error: "..."} com o status HTTP correto.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);

require_once(__DIR__ . '/../../../config.php');

use local_gestaoacademica\local\capabilities;
use local_gestaoacademica\local\servicos\caixas;
use local_gestaoacademica\local\servicos\enquetes;
use local_gestaoacademica\local\servicos\estrutura;
use local_gestaoacademica\local\servicos\gestor;
use local_gestaoacademica\local\servicos\usuarios;

// Sem login a API responde no envelope {ok:false}, não na página de erro do Moodle.
header('Content-Type: application/json; charset=utf-8');
if (!isloggedin() || isguestuser()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Faça login para continuar.'], JSON_UNESCAPED_UNICODE);
    exit;
}
require_login();

/**
 * Envia a resposta JSON e encerra.
 *
 * @param array $dados
 * @param int $status código HTTP
 */
function gestaoacademica_api_responder(array $dados, int $status = 200): void {
    http_response_code($status);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

$corpo = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($corpo)) {
    gestaoacademica_api_responder(['ok' => false, 'error' => 'Requisição inválida.'], 400);
}

// A sesskey é validada antes de qualquer operação (AGENTS.md §14, item 3).
$sesskey = (string) ($corpo['sesskey'] ?? '');
if ($sesskey === '' || !hash_equals(sesskey(), $sesskey)) {
    gestaoacademica_api_responder(['ok' => false, 'error' => 'Sessão expirada.'], 403);
}

$action = (string) ($corpo['action'] ?? '');
$payload = $corpo['payload'] ?? [];
if (!is_array($payload)) {
    gestaoacademica_api_responder(['ok' => false, 'error' => 'Dados inválidos.'], 400);
}

// Capability por operação: leitura exige view; gravação exige manage (AGENTS.md §14 e §15).
$operacoes = [
    'listar' => capabilities::VIEW,
    'detalhar' => capabilities::VIEW,
    'usuarios' => capabilities::VIEW,
    'coortes' => capabilities::VIEW,
    'proximo_codigo' => capabilities::VIEW,
    'usuarios_grupos' => capabilities::VIEW,
    'usuarios_turmas' => capabilities::VIEW,
    'salvar' => capabilities::MANAGE,
    'excluir' => capabilities::MANAGE,
    'previa' => capabilities::MANAGE,
    'exportar' => capabilities::VIEW,
    'modelo' => capabilities::MANAGE,
    'importar' => capabilities::MANAGE,
    'enquete_listar' => capabilities::VIEW,
    'enquete_salvar' => capabilities::MANAGE,
    'enquete_proximo_codigo' => capabilities::VIEW,
    'estrutura_listar' => capabilities::VIEW,
    'estrutura_detalhar' => capabilities::VIEW,
    'estrutura_salvar' => capabilities::MANAGE,
    'estrutura_excluir' => capabilities::MANAGE,
    'estrutura_proximo_codigo' => capabilities::VIEW,
    'estrutura_vinculo' => capabilities::MANAGE,
    'caixa_listar' => capabilities::VIEW,
    'caixa_obter' => capabilities::VIEW,
    'caixa_responder' => capabilities::VIEW,
];

if (!array_key_exists($action, $operacoes)) {
    gestaoacademica_api_responder(['ok' => false, 'error' => 'Operação desconhecida.'], 400);
}

if (!has_capability($operacoes[$action], \context_system::instance())) {
    gestaoacademica_api_responder(['ok' => false, 'error' => 'Sem permissão para esta operação.'], 403);
}

// O tipo vem do payload e é validado pelo gestor; nunca vem do cliente sem checagem.
$tipo = (string) ($payload['tipo'] ?? '');

try {
    switch ($action) {
        case 'listar':
            gestaoacademica_api_responder(['ok' => true, 'registros' => gestor::listar($tipo)]);
        case 'usuarios':
            gestaoacademica_api_responder(['ok' => true, 'usuarios' => usuarios::listar()]);
        case 'coortes':
            gestaoacademica_api_responder(['ok' => true, 'coortes' => usuarios::coortes()]);
        case 'proximo_codigo':
            gestaoacademica_api_responder(['ok' => true, 'codigo' => gestor::proximo_codigo($tipo)]);
        case 'usuarios_grupos':
            // Usuários dos grupos escolhidos: vêm do snapshot gravado no grupo.
            gestaoacademica_api_responder(['ok' => true, 'userids' => gestor::usuarios_de_grupos($payload['ids'] ?? [])]);
        case 'usuarios_turmas':
            gestaoacademica_api_responder(['ok' => true, 'userids' => gestor::usuarios_de_turmas($payload['ids'] ?? [])]);
        case 'detalhar':
            gestaoacademica_api_responder(['ok' => true, 'registro' => gestor::detalhar($tipo, (int) ($payload['id'] ?? 0))]);
        case 'modelo':
            gestaoacademica_api_responder(['ok' => true, 'csv' => \local_gestaoacademica\local\servicos\csv::modelo($tipo)]);
        case 'exportar':
            // Exporta só o tipo pedido: o mesmo formato que a importação aceita (§16).
            gestaoacademica_api_responder(['ok' => true, 'csv' => \local_gestaoacademica\local\servicos\csv::exportar($tipo)]);
        case 'previa':
            $analise = \local_gestaoacademica\local\servicos\csv::analisar((string) ($payload['csv'] ?? ''), $tipo);
            $amostra = \local_gestaoacademica\local\servicos\csv::amostra((string) ($payload['csv'] ?? ''), 5);
            gestaoacademica_api_responder([
                'ok' => true,
                'validas' => count($analise['validas']),
                'erros' => $analise['erros'],
                'amostra' => $amostra,
            ]);
        case 'importar':
            $resultado = \local_gestaoacademica\local\servicos\csv::importar((string) ($payload['csv'] ?? ''), $tipo, (int) $USER->id);
            gestaoacademica_api_responder(['ok' => true] + $resultado);
        case 'excluir':
            gestor::excluir($tipo, (int) ($payload['id'] ?? 0));
            gestaoacademica_api_responder(['ok' => true]);
        case 'enquete_listar':
            // Tipos e modelos alimentam os dropdowns; enquetes, a lista de Cadastrados de enquete.
            gestaoacademica_api_responder(['ok' => true, 'tipos' => enquetes::listar_tipos(), 'modelos' => enquetes::listar_modelos(), 'enquetes' => enquetes::listar_enquetes()]);
        case 'enquete_proximo_codigo':
            $modelo = ($payload['entidade'] ?? '') === 'modelo';
            gestaoacademica_api_responder(['ok' => true, 'codigo' => enquetes::proximo_codigo(
                $modelo ? enquetes::TABELA_MODELO : enquetes::TABELA_TIPO,
                $modelo ? enquetes::PREFIXO_MODELO : enquetes::PREFIXO_TIPO
            )]);
        case 'estrutura_listar':
            gestaoacademica_api_responder(['ok' => true, 'setores' => estrutura::listar(estrutura::TABELA_SETOR), 'cargos' => estrutura::listar(estrutura::TABELA_CARGO), 'vinculos' => estrutura::listar_vinculos()]);
        case 'estrutura_detalhar':
            gestaoacademica_api_responder(['ok' => true, 'registro' => estrutura::detalhar((string) ($payload['entidade'] ?? ''), (int) ($payload['id'] ?? 0))]);
        case 'estrutura_excluir':
            estrutura::excluir((string) ($payload['entidade'] ?? ''), (int) ($payload['id'] ?? 0), (int) $USER->id);
            gestaoacademica_api_responder(['ok' => true]);
        case 'estrutura_proximo_codigo':
            $cargo = ($payload['entidade'] ?? '') === 'cargo';
            gestaoacademica_api_responder(['ok' => true, 'codigo' => estrutura::proximo_codigo(
                $cargo ? estrutura::TABELA_CARGO : estrutura::TABELA_SETOR,
                $cargo ? estrutura::PREFIXO_CARGO : estrutura::PREFIXO_SETOR
            )]);
        case 'estrutura_salvar':
            $tabela = ($payload['entidade'] ?? '') === 'cargo' ? estrutura::TABELA_CARGO : estrutura::TABELA_SETOR;
            $id = estrutura::salvar_item($tabela, $payload, (int) $USER->id);
            gestaoacademica_api_responder(['ok' => true, 'id' => $id]);
        case 'estrutura_vinculo':
            $id = estrutura::salvar_vinculo($payload, (int) $USER->id);
            gestaoacademica_api_responder(['ok' => true, 'id' => $id]);
        case 'caixa_listar':
            // Cada usuário só vê a própria caixa: o id vem da sessão, nunca do payload.
            $caixa = (string) ($payload['caixa'] ?? caixas::ENTRADA);
            if ($caixa !== caixas::ENTRADA && $caixa !== caixas::SAIDA) {
                gestaoacademica_api_responder(['ok' => false, 'error' => 'Caixa inválida.'], 400);
            }
            gestaoacademica_api_responder(['ok' => true, 'enquetes' => caixas::listar((int) $USER->id, $caixa)]);
        case 'caixa_obter':
            // A caixa do usuário é a autorização: o id da enquete sozinho não dá acesso.
            gestaoacademica_api_responder(['ok' => true] + caixas::obter((int) ($payload['enqueteid'] ?? 0), (int) $USER->id));
        case 'caixa_responder':
            caixas::responder((int) ($payload['enqueteid'] ?? 0), (int) $USER->id, is_array($payload['respostas'] ?? null) ? $payload['respostas'] : []);
            gestaoacademica_api_responder(['ok' => true]);
        case 'enquete_salvar':
            $tabela = (string) ($payload['entidade'] ?? '');
            if ($tabela === 'tipo') {
                $id = enquetes::salvar_tipo($payload, (int) $USER->id);
            } else if ($tabela === 'modelo') {
                $id = enquetes::salvar_modelo($payload, (int) $USER->id);
            } else {
                $id = enquetes::salvar_enquete($payload, (int) $USER->id);
            }
            gestaoacademica_api_responder(['ok' => true, 'id' => $id]);
        case 'salvar':
            $id = gestor::salvar($tipo, $payload, (int) $USER->id);
            gestaoacademica_api_responder(['ok' => true, 'id' => $id]);
    }
} catch (\moodle_exception $e) {
    // Exceção de domínio: a mensagem é neutra e já vem traduzida.
    gestaoacademica_api_responder(['ok' => false, 'error' => $e->getMessage()], 400);
} catch (\Throwable $e) {
    // Erro inesperado: registra no log e devolve mensagem genérica (AGENTS.md §14).
    debugging($e->getMessage(), DEBUG_DEVELOPER);
    gestaoacademica_api_responder(['ok' => false, 'error' => 'Erro interno. Tente novamente.'], 500);
}
