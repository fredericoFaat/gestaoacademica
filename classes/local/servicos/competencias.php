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
 * Porta de escrita de tipos de competência, competências, perfis, tipos de função
 * cognitiva e funções cognitivas (AGENTS.md §16).
 *
 * O fluxo é o atalho "Novas competências, perfis e funções cognitivas" da Gestão
 * de serviços. O tipo é cadastrado primeiro (TCMP + 4 dígitos), a competência
 * escolhe um único tipo (COMP + 4 dígitos) e o perfil escolhe várias competências
 * (PEFL + 4 dígitos). No fim vêm o tipo de função (TFCG + 4 dígitos) e a função
 * cognitiva (FCOG + 4 dígitos), que escolhe um único tipo de função. Os códigos
 * são gerados pelo servidor e chegam à tela como campo somente leitura
 * (AGENTS.md §6).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class competencias {
    /** Tabela de tipos de competência. */
    public const TABELA_TIPO = 'local_gestaoacademica_competencia_tipo';
    /** Tabela de competências. */
    public const TABELA_COMPETENCIA = 'local_gestaoacademica_competencia';
    /** Tabela de perfis. */
    public const TABELA_PERFIL = 'local_gestaoacademica_perfil';
    /** Tabela de tipos de função cognitiva. */
    public const TABELA_FUNCAO_TIPO = 'local_gestaoacademica_funcao_cognitiva_tipo';
    /** Tabela de funções cognitivas. */
    public const TABELA_FUNCAO_COGNITIVA = 'local_gestaoacademica_funcao_cognitiva';

    /** Prefixo do código automático do tipo. */
    public const PREFIXO_TIPO = 'TCMP';
    /** Prefixo do código automático da competência. */
    public const PREFIXO_COMPETENCIA = 'COMP';
    /** Prefixo do código automático do perfil. */
    public const PREFIXO_PERFIL = 'PEFL';
    /** Prefixo do código automático do tipo de função cognitiva. */
    public const PREFIXO_FUNCAO_TIPO = 'TFCG';
    /** Prefixo do código automático da função cognitiva. */
    public const PREFIXO_FUNCAO_COGNITIVA = 'FCOG';

    /** Tabela e prefixo de cada etapa (AGENTS.md §16). */
    private const MAPA = [
        self::TIPO => [self::TABELA_TIPO, self::PREFIXO_TIPO],
        self::COMPETENCIA => [self::TABELA_COMPETENCIA, self::PREFIXO_COMPETENCIA],
        self::PERFIL => [self::TABELA_PERFIL, self::PREFIXO_PERFIL],
        self::FUNCAO_TIPO => [self::TABELA_FUNCAO_TIPO, self::PREFIXO_FUNCAO_TIPO],
        self::FUNCAO_COGNITIVA => [self::TABELA_FUNCAO_COGNITIVA, self::PREFIXO_FUNCAO_COGNITIVA],
    ];

    /** Etapa do tipo de competência. */
    public const TIPO = 'tipo';
    /** Etapa da competência. */
    public const COMPETENCIA = 'competencia';
    /** Etapa do perfil. */
    public const PERFIL = 'perfil';
    /** Etapa do tipo de função cognitiva. */
    public const FUNCAO_TIPO = 'funcao_cognitiva_tipo';
    /** Etapa da função cognitiva. */
    public const FUNCAO_COGNITIVA = 'funcao_cognitiva';

    /** Etapas aceitas nas ações de competências, perfis e funções cognitivas. */
    public const CAMPOS = [
        self::TIPO,
        self::COMPETENCIA,
        self::PERFIL,
        self::FUNCAO_TIPO,
        self::FUNCAO_COGNITIVA,
    ];

    /**
     * Próximo código automático: prefixo + 4 dígitos crescentes.
     *
     * @param string $campo tipo|competencia|perfil
     * @return string
     */
    public static function proximo_codigo(string $campo): string {
        return comum::proximo_codigo(self::tabela($campo), self::prefixo($campo));
    }

    /**
     * Tipos de competência cadastrados, na ordem do nome.
     *
     * @return array
     */
    public static function listar_tipos(): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(self::TABELA_TIPO, null, 'name ASC, id ASC') as $registro) {
            $saida[] = self::formatar($registro, self::TIPO);
        }
        return $saida;
    }

    /**
     * Competências cadastradas, com o nome do tipo escolhido.
     *
     * @return array
     */
    public static function listar_competencias(): array {
        global $DB;
        $tipos = $DB->get_records_menu(self::TABELA_TIPO, null, '', 'id, name');
        $saida = [];
        foreach ($DB->get_records(self::TABELA_COMPETENCIA, null, 'name ASC, id ASC') as $registro) {
            $item = self::formatar($registro, self::COMPETENCIA);
            $item['tiponome'] = (string) ($tipos[(int) $registro->tipoid] ?? '');
            $saida[] = $item;
        }
        return $saida;
    }

    /**
     * Tipos de função cognitiva cadastrados, na ordem do nome.
     *
     * @return array
     */
    public static function listar_funcao_tipos(): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(self::TABELA_FUNCAO_TIPO, null, 'name ASC, id ASC') as $registro) {
            $saida[] = self::formatar($registro, self::FUNCAO_TIPO);
        }
        return $saida;
    }

    /**
     * Funções cognitivas cadastradas, com o nome do tipo de função escolhido.
     *
     * @return array
     */
    public static function listar_funcoes_cognitivas(): array {
        global $DB;
        $tipos = $DB->get_records_menu(self::TABELA_FUNCAO_TIPO, null, '', 'id, name');
        $saida = [];
        foreach ($DB->get_records(self::TABELA_FUNCAO_COGNITIVA, null, 'name ASC, id ASC') as $registro) {
            $item = self::formatar($registro, self::FUNCAO_COGNITIVA);
            $item['tiponome'] = (string) ($tipos[(int) $registro->tipoid] ?? '');
            $saida[] = $item;
        }
        return $saida;
    }

    /**
     * Perfis cadastrados, com os nomes das competências escolhidas.
     *
     * @return array
     */
    public static function listar_perfis(): array {
        global $DB;
        $competencias = $DB->get_records_menu(self::TABELA_COMPETENCIA, null, '', 'id, name');
        $saida = [];
        foreach ($DB->get_records(self::TABELA_PERFIL, null, 'name ASC, id ASC') as $registro) {
            $item = self::formatar($registro, self::PERFIL);
            $item['competencias'] = self::nomes_competencias($item['competenciaids'], $competencias);
            $saida[] = $item;
        }
        return $saida;
    }

    /**
     * Tipo, competência ou perfil pelo id, para o detalhe somente leitura.
     *
     * @param string $campo tipo|competencia|perfil
     * @param int $id
     * @return array
     */
    public static function detalhar(string $campo, int $id): array {
        global $DB;
        if ($id <= 0) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $registro = $DB->get_record(self::tabela($campo), ['id' => $id], '*', MUST_EXIST);
        $saida = self::formatar($registro, $campo);
        if ($campo === self::COMPETENCIA) {
            $saida['tiponome'] = (string) $DB->get_field(self::TABELA_TIPO, 'name', ['id' => $registro->tipoid], IGNORE_MISSING);
        }
        if ($campo === self::PERFIL) {
            $competencias = $DB->get_records_menu(self::TABELA_COMPETENCIA, null, '', 'id, name');
            $saida['competencias'] = self::nomes_competencias($saida['competenciaids'], $competencias);
        }
        if ($campo === self::FUNCAO_COGNITIVA) {
            $saida['tiponome'] = (string) $DB->get_field(self::TABELA_FUNCAO_TIPO, 'name', ['id' => $registro->tipoid], IGNORE_MISSING);
        }
        return $saida;
    }

    /**
     * Valida e grava um tipo de competência.
     *
     * @param array $dados name, description, id
     * @param int $userid
     * @return int
     */
    public static function salvar_tipo(array $dados, int $userid): int {
        return comum::salvar_cadastro(self::TABELA_TIPO, $dados, $userid, self::PREFIXO_TIPO);
    }

    /**
     * Valida e grava uma competência, obrigatoriamente ligada a um tipo existente.
     *
     * @param array $dados name, description, tipoid, id
     * @param int $userid
     * @return int
     */
    public static function salvar_competencia(array $dados, int $userid): int {
        global $DB;
        $tipoid = (int) ($dados['tipoid'] ?? 0);
        if ($tipoid <= 0) {
            throw new \moodle_exception('erro_competencia_tipo_obrigatorio', 'local_gestaoacademica');
        }
        if (!$DB->record_exists(self::TABELA_TIPO, ['id' => $tipoid])) {
            throw new \moodle_exception('erro_competencia_tipo_invalido', 'local_gestaoacademica');
        }
        return comum::salvar_cadastro(self::TABELA_COMPETENCIA, $dados, $userid, self::PREFIXO_COMPETENCIA, [
            'extras' => [
                'tipoid' => $tipoid,
                'sigla' => comum::sigla($dados['sigla'] ?? ''),
            ],
        ]);
    }

    /**
     * Valida e grava um perfil, com as competências escolhidas em JSON.
     *
     * @param array $dados name, code, description, competenciaids, id
     * @param int $userid
     * @return int
     */
    public static function salvar_perfil(array $dados, int $userid): int {
        $competenciaids = comum::ids_array($dados['competenciaids'] ?? []);
        if (!$competenciaids) {
            throw new \moodle_exception('erro_perfil_competencia_obrigatoria', 'local_gestaoacademica');
        }
        // As competências precisam existir: ids de outro site/registro excluído não entram.
        comum::validar_ids($competenciaids, self::TABELA_COMPETENCIA, 'erro_perfil_competencia_invalida');
        return comum::salvar_cadastro(self::TABELA_PERFIL, $dados, $userid, self::PREFIXO_PERFIL, [
            'extras' => [
                'competenciaids' => json_encode($competenciaids),
                'sigla' => comum::sigla($dados['sigla'] ?? ''),
            ],
        ]);
    }

    /**
     * Valida e grava um tipo de função cognitiva (TFCG).
     *
     * @param array $dados name, description, id
     * @param int $userid
     * @return int
     */
    public static function salvar_funcao_tipo(array $dados, int $userid): int {
        return comum::salvar_cadastro(self::TABELA_FUNCAO_TIPO, $dados, $userid, self::PREFIXO_FUNCAO_TIPO);
    }

    /**
     * Valida e grava uma função cognitiva (FCOG), ligada a um tipo de função existente.
     *
     * @param array $dados name, description, tipoid, id
     * @param int $userid
     * @return int
     */
    public static function salvar_funcao_cognitiva(array $dados, int $userid): int {
        global $DB;
        $tipoid = (int) ($dados['tipoid'] ?? 0);
        if ($tipoid <= 0) {
            throw new \moodle_exception('erro_funcao_cognitiva_tipo_obrigatorio', 'local_gestaoacademica');
        }
        if (!$DB->record_exists(self::TABELA_FUNCAO_TIPO, ['id' => $tipoid])) {
            throw new \moodle_exception('erro_funcao_cognitiva_tipo_invalido', 'local_gestaoacademica');
        }
        // A sigla é opcional, mas quando informada não passa de 8 caracteres.
        $sigla = trim((string) ($dados['sigla'] ?? ''));
        if (\core_text::strlen($sigla) > 8) {
            throw new \moodle_exception('erro_funcao_cognitiva_sigla', 'local_gestaoacademica');
        }
        return comum::salvar_cadastro(self::TABELA_FUNCAO_COGNITIVA, $dados, $userid,
            self::PREFIXO_FUNCAO_COGNITIVA, ['extras' => ['tipoid' => $tipoid, 'sigla' => $sigla]]);
    }

    /**
     * Exclui um tipo, uma competência ou um perfil.
     *
     * O tipo é protegido enquanto houver competências ligadas a ele: excluir
     * deixaria competências sem tipo, e a escolha do vínculo é do usuário.
     * Excluir uma competência a remove da lista JSON dos perfis e dos contextos
     * de emprego que a usavam, como quadro/especialidade na Gestão de serviços (§16).
     *
     * @param string $campo tipo|competencia|perfil
     * @param int $id
     * @param int $userid quem excluiu
     */
    public static function excluir(string $campo, int $id, int $userid): void {
        global $DB;
        $tabela = self::tabela($campo);
        if ($id <= 0 || !$DB->record_exists($tabela, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        if ($campo === self::TIPO && $DB->record_exists(self::TABELA_COMPETENCIA, ['tipoid' => $id])) {
            throw new \moodle_exception('erro_competencia_tipo_em_uso', 'local_gestaoacademica');
        }
        // Mesma proteção do tipo de competência: excluir deixaria funções sem tipo.
        if ($campo === self::FUNCAO_TIPO && $DB->record_exists(self::TABELA_FUNCAO_COGNITIVA, ['tipoid' => $id])) {
            throw new \moodle_exception('erro_funcao_tipo_em_uso', 'local_gestaoacademica');
        }
        if ($campo === self::PERFIL) {
            // O vínculo do curso acadêmico aponta para o perfil de egresso.
            $transacao = $DB->start_delegated_transaction();
            try {
                cursos::remover_perfil($id, $userid);
                $DB->delete_records($tabela, ['id' => $id]);
                $transacao->allow_commit();
            } catch (\Throwable $e) {
                $transacao->rollback($e);
                throw $e;
            }
            return;
        }
        if ($campo === self::FUNCAO_COGNITIVA) {
            // O classificador de itens avaliativos (Corpo docente) relaciona a
            // função às questões: sem esta limpeza a questão guardaria um id órfão.
            $transacao = $DB->start_delegated_transaction();
            try {
                classificador::remover_relacao(classificador::FUNCAO, $id);
                $DB->delete_records($tabela, ['id' => $id]);
                $transacao->allow_commit();
            } catch (\Throwable $e) {
                $transacao->rollback($e);
                throw $e;
            }
            return;
        }
        if ($campo !== self::COMPETENCIA) {
            $DB->delete_records($tabela, ['id' => $id]);
            return;
        }
        // Moodle não tem $DB->transaction(): abre a transação delegada e fecha no fim.
        $transacao = $DB->start_delegated_transaction();
        try {
            self::remover_da_perfil($id, $userid);
            // O conteúdo de aprendizagem (ementas), o contexto ocupacional e o perfil
            // ocupacional também guardam competências em JSON.
            unidades::remover_competencia($id, $userid);
            estrutura::remover_competencia($id, $userid);
            $DB->delete_records($tabela, ['id' => $id]);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
    }

    /**
     * Formato público de um tipo, de uma competência ou de um perfil.
     *
     * @param \stdClass $registro
     * @param string $campo tipo|competencia|perfil
     * @return array
     */
    private static function formatar(\stdClass $registro, string $campo): array {
        $saida = [
            'id' => (int) $registro->id,
            'entidade' => $campo,
            'name' => (string) $registro->name,
            'code' => (string) $registro->code,
            'description' => (string) ($registro->description ?? ''),
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
        ];
        if ($campo === self::COMPETENCIA) {
            $saida['tipoid'] = (int) $registro->tipoid;
            $saida['tiponome'] = '';
            $saida['sigla'] = (string) ($registro->sigla ?? '');
        }
        if ($campo === self::PERFIL) {
            $saida['competenciaids'] = comum::ids_array($registro->competenciaids);
            $saida['competencias'] = [];
            $saida['sigla'] = (string) ($registro->sigla ?? '');
        }
        if ($campo === self::FUNCAO_COGNITIVA) {
            $saida['tipoid'] = (int) $registro->tipoid;
            $saida['tiponome'] = '';
            $saida['sigla'] = (string) ($registro->sigla ?? '');
        }
        return $saida;
    }

    /**
     * Nomes das competências na ordem dos ids gravados.
     *
     * @param int[] $ids
     * @param array $nomes id => nome
     * @return string[]
     */
    private static function nomes_competencias(array $ids, array $nomes): array {
        return array_values(array_filter(array_map(
            static fn(int $id): ?string => $nomes[$id] ?? null,
            $ids
        )));
    }

    /**
     * Remove uma competência da lista JSON dos perfis que a usavam.
     *
     * @param int $competenciaid
     * @param int $userid
     */
    private static function remover_da_perfil(int $competenciaid, int $userid): void {
        global $DB;
        foreach ($DB->get_records(self::TABELA_PERFIL, null, 'id', '*') as $perfil) {
            $ids = comum::ids_array($perfil->competenciaids);
            $novos = array_values(array_filter($ids, static fn(int $valor): bool => $valor !== $competenciaid));
            if (count($novos) === count($ids)) {
                continue;
            }
            $DB->update_record(self::TABELA_PERFIL, (object) [
                'id' => (int) $perfil->id,
                'competenciaids' => json_encode($novos),
                'timemodified' => time(),
                'usermodified' => $userid,
            ]);
        }
    }

    /**
     * Tabela do campo informado.
     *
     * @param string $campo tipo|competencia|perfil|funcao_cognitiva_tipo|funcao_cognitiva
     * @return string
     */
    private static function tabela(string $campo): string {
        return comum::tabela_do_campo(self::MAPA, $campo);
    }

    /**
     * Prefixo do código automático do campo informado.
     *
     * @param string $campo tipo|competencia|perfil|funcao_cognitiva_tipo|funcao_cognitiva
     * @return string
     */
    private static function prefixo(string $campo): string {
        return comum::prefixo_do_campo(self::MAPA, $campo);
    }
}
