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
     * Chave da API para as leituras dos relatórios por estudante, liberadas
     * também para quem tem designação em vigor, sem a capability de leitura.
     */
    public const RELATORIOS_DISCENTE = 'local/gestaoacademica:relatoriosdiscente';

    /**
     * Chave da API para o Relatório discente e o Explorador de
     * formação, que o usuário comum vê no Relatório.
     */
    public const RELATORIOS_COMUM = 'local/gestaoacademica:relatorioscomum';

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
     * Checa uma capability do plugin para outro usuário.
     *
     * A matriz de autorizações precisa do perfil de qualquer usuário; o helper
     * mantém a regra de nunca chamar has_capability() direto (§15).
     *
     * @param string $capability capability declarada em db/access.php
     * @param int $userid
     * @return bool
     */
    public static function can_for(string $capability, int $userid): bool {
        if ($userid <= 0) {
            return false;
        }
        return has_capability($capability, \context_system::instance(), $userid);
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
     * Indica se o usuário é gestor do plugin: administrador do site ou quem tem
     * a capability de escrita.
     *
     * As restrições de designação (Gestão só com o Acesso, Relatório só com os
     * relatórios por estudante) não valem para o gestor: o administrador tem
     * acesso a todo o plugin, mesmo com designação cadastrada em vigor (§15).
     *
     * @return bool
     */
    public static function is_gestor(): bool {
        return is_siteadmin() || self::can_manage();
    }

    /**
     * Indica se o usuário tem designação vigente para a ocupação **Docente**.
     *
     * É o critério do perfil de acesso: a ocupação da designação define o
     * perfil (§15), com ou sem unidade didática escolhida.
     *
     * @param int $userid id do usuário; 0 usa o usuário atual
     * @return bool
     */
    public static function has_docencia(int $userid = 0): bool {
        global $USER;

        $userid = $userid ?: (int) $USER->id;
        if ($userid <= 0) {
            return false;
        }
        return servicos\docencias::tem_ocupacao($userid, servicos\docencias::OCUPACAO_DOCENTE);
    }

    /**
     * Guarda das leituras dos relatórios por estudante.
     *
     * Quem tem a capability de leitura vê tudo; quem só tem designação em vigor
     * vê os relatórios por estudante do Relatório, sem abrir as demais leituras
     * do plugin (§15).
     *
     * @return bool
     */
    public static function can_view_relatorios_discente(): bool {
        return self::can_view() || self::has_docencia();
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
     * O usuário tem algum perfil no plugin (gestor, designação em vigor ou
     * turma vinculada a um curso)? Quem não tem nenhum **não mexe no plugin**:
     * sem menu, sem páginas, sem API e sem arquivos (§15).
     *
     * @param int $userid 0 usa o usuário da sessão
     * @return bool
     */
    public static function tem_perfil(int $userid = 0): bool {
        return (bool) servicos\autorizacoes::perfis_do_usuario($userid);
    }

    /**
     * O usuário pode abrir a seção Relatórios? Precisa de perfil no plugin e de
     * algum perfil além do discente: o discente não acessa relatórios (§15).
     *
     * @param int $userid 0 usa o usuário da sessão
     * @return bool
     */
    public static function pode_relatorios(int $userid = 0): bool {
        return self::tem_perfil($userid) && !servicos\autorizacoes::somente_discente($userid);
    }

    /**
     * Guarda de página: encerra a requisição de quem não tem perfil no plugin.
     */
    public static function require_perfil(): void {
        if (!self::tem_perfil()) {
            throw new \moodle_exception('erro_sem_perfil', 'local_gestaoacademica');
        }
    }
}
