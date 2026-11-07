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

defined('MOODLE_INTERNAL') || die();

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
     * Envia a resposta JSON e encerra.
     *
     * @param array $dados
     * @param int $status
     */
    public static function enviar(array $dados, int $status = 200): void {
        http_response_code($status);
        echo json_encode($dados, JSON_UNESCAPED_UNICODE);
        exit;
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
