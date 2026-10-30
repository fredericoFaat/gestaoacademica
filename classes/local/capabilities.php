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

namespace local_gestaoacademica\local;

/**
 * Resolução e guarda de capabilities do plugin (AGENTS.md §15).
 *
 * Nunca chamar has_capability() direto para capabilities do plugin: toda
 * checagem passa por aqui, sempre no contexto de sistema.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class capabilities {
    /** Capability de leitura. */
    public const VIEW = 'local/gestaoacademica:view';
    /** Capability de escrita. */
    public const MANAGE = 'local/gestaoacademica:manage';

    /**
     * Checa uma capability do plugin no contexto de sistema.
     *
     * É o único ponto de checagem usado pela API (§14): nenhuma operação deve
     * chamar has_capability() direto para capabilities do plugin.
     *
     * @param string $capability capability declarada em db/access.php
     * @return bool
     */
    public static function can(string $capability): bool {
        return has_capability($capability, \context_system::instance());
    }

    /**
     * Indica se o usuário atual pode ver o plugin.
     *
     * @return bool
     */
    public static function can_view(): bool {
        return self::can(self::VIEW);
    }

    /**
     * Indica se o usuário atual pode gerenciar o plugin.
     *
     * @return bool
     */
    public static function can_manage(): bool {
        return self::can(self::MANAGE);
    }

    /**
     * Indica se o usuário é responsável por alguma tarefa de análise.
     *
     * A seção Análise abre também para quem é responsável por uma tarefa de
     * análise em qualquer tipo ou tem uma etapa de análise pendente, mesmo sem
     * a capability de leitura (§15).
     *
     * @param int $userid id do usuário; 0 usa o usuário atual
     * @return bool
     */
    public static function can_analyse(int $userid = 0): bool {
        global $USER;

        $userid = $userid ?: (int) $USER->id;
        if ($userid <= 0) {
            return false;
        }

        if (servicos\tarefas::tipos_com_analise_do_usuario($userid)) {
            return true;
        }
        return (bool) servicos\tarefas::etapas_atuais_do_usuario($userid, servicos\tarefas::ANALISE);
    }

    /**
     * Indica se o usuário é responsável por alguma tarefa de arquivamento.
     *
     * A seção Arquivo abre também para quem é responsável pela tarefa de
     * arquivamento em qualquer tipo ou tem uma etapa de arquivamento pendente,
     * mesmo sem a capability de leitura (§15).
     *
     * @param int $userid id do usuário; 0 usa o usuário atual
     * @return bool
     */
    public static function can_archive(int $userid = 0): bool {
        global $USER;

        $userid = $userid ?: (int) $USER->id;
        if ($userid <= 0) {
            return false;
        }

        if (servicos\tarefas::tipos_com_arquivamento_do_usuario($userid)) {
            return true;
        }
        return (bool) servicos\tarefas::etapas_atuais_do_usuario($userid, servicos\tarefas::ARQUIVAMENTO);
    }

    /**
     * Guarda de página: encerra a requisição sem a capability de leitura.
     */
    public static function require_view(): void {
        require_capability(self::VIEW, \context_system::instance());
    }

    /**
     * Guarda de operação de escrita.
     */
    public static function require_manage(): void {
        require_capability(self::MANAGE, \context_system::instance());
    }
}
