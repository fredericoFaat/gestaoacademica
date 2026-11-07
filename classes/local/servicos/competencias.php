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
 * Porta de escrita de competências, perfis, tipos de função cognitiva e funções
 * cognitivas (AGENTS.md §16).
 *
 * O fluxo é o atalho "Novas competências, perfis e funções cognitivas" da Gestão
 * de serviços. A competência é identificada pelo próprio código (Competência_ + 4
 * dígitos), o perfil escolhe várias competências (Perfil_de_egresso_ + 4 dígitos) e a função
 * cognitiva é identificada pelo próprio código (Função_cognitiva__ + 4 dígitos) — nenhuma das
 * etapas tem tipo. Os códigos são gerados pelo servidor e chegam à tela como
 * campo somente leitura (AGENTS.md §6).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class competencias {
    /** Tabela de competências. */
    public const TABELA_COMPETENCIA = 'local_gestaoacademica_competencia';
    /** Tabela de perfis. */
    public const TABELA_PERFIL = 'local_gestaoacademica_perfil';
    /** Tabela de funções cognitivas. */
    public const TABELA_FUNCAO_COGNITIVA = 'local_gestaoacademica_funcao_cognitiva';

    /** Prefixo do código automático da competência. */
    public const PREFIXO_COMPETENCIA = 'Competência_';
    /** Prefixo do código automático do perfil. */
    public const PREFIXO_PERFIL = 'Perfil_de_egresso_';
    /** Prefixo do código automático da função cognitiva. */
    public const PREFIXO_FUNCAO_COGNITIVA = 'Função_cognitiva__';

    /** Tabela e prefixo de cada etapa (AGENTS.md §16). */
    private const MAPA = [
        self::COMPETENCIA => [self::TABELA_COMPETENCIA, self::PREFIXO_COMPETENCIA],
        self::PERFIL => [self::TABELA_PERFIL, self::PREFIXO_PERFIL],
        self::FUNCAO_COGNITIVA => [self::TABELA_FUNCAO_COGNITIVA, self::PREFIXO_FUNCAO_COGNITIVA],
    ];

    /** Etapa da competência. */
    public const COMPETENCIA = 'competencia';
    /** Etapa do perfil. */
    public const PERFIL = 'perfil';
    /** Etapa da função cognitiva. */
    public const FUNCAO_COGNITIVA = 'funcao_cognitiva';

    /** Etapas aceitas nas ações de competências, perfis e funções cognitivas. */
    public const CAMPOS = [
        self::COMPETENCIA,
        self::PERFIL,
        self::FUNCAO_COGNITIVA,
    ];

    /**
     * Próximo código automático: prefixo + 4 dígitos crescentes.
     *
     * @param string $campo competencia|perfil|funcao_cognitiva
     * @return string
     */
    public static function proximo_codigo(string $campo): string {
        return comum::proximo_codigo(self::tabela($campo), self::prefixo($campo));
    }

    /**
     * Competências cadastradas, na ordem do nome.
     *
     * @return array
     */
    public static function listar_competencias(): array {
        global $DB;
        $modalidades = $DB->get_records_menu(competencia_modalidades::TABELA, null, '', 'id, title');
        $saida = [];
        foreach ($DB->get_records(self::TABELA_COMPETENCIA, null, 'title ASC, id ASC') as $registro) {
            $item = self::formatar($registro, self::COMPETENCIA);
            $item['modalidades'] = self::nomes_competencias($item['modalidadeids'], $modalidades);
            $saida[] = $item;
        }
        return $saida;
    }

    /**
     * Funções cognitivas cadastradas, na ordem do nome.
     *
     * @return array
     */
    public static function listar_funcoes_cognitivas(): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(self::TABELA_FUNCAO_COGNITIVA, null, 'title ASC, id ASC') as $registro) {
            $saida[] = self::formatar($registro, self::FUNCAO_COGNITIVA);
        }
        return $saida;
    }

    /**
     * Perfis por competências cadastrados, com os nomes das competências escolhidas.
     *
     * @return array
     */
    public static function listar_perfis(): array {
        global $DB;
        $competencias = $DB->get_records_menu(self::TABELA_COMPETENCIA, null, '', 'id, title');
        $saida = [];
        foreach ($DB->get_records(self::TABELA_PERFIL, null, 'title ASC, id ASC') as $registro) {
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
        if ($campo === self::PERFIL) {
            $competencias = $DB->get_records_menu(self::TABELA_COMPETENCIA, null, '', 'id, title');
            $saida['competencias'] = self::nomes_competencias($saida['competenciaids'], $competencias);
        }
        if ($campo === self::COMPETENCIA) {
            $modalidades = $DB->get_records_menu(competencia_modalidades::TABELA, null, '', 'id, title');
            $saida['modalidades'] = self::nomes_competencias($saida['modalidadeids'], $modalidades);
        }
        return $saida;
    }

    /**
     * Valida e grava uma competência (Competência_ + 4 dígitos).
     *
     * A etapa não pede nome nem descrição na tela: o código Competência_ é o rótulo. Na
     * edição, sem nome enviado, o gravado é preservado; o CSV ainda pode trazer o
     * nome porque a etapa é importável (§16).
     *
     * @param array $dados name, title, sigla, id
     * @param int $userid
     * @return int
     */
    public static function salvar_competencia(array $dados, int $userid): int {
        $extras = ['sigla' => comum::sigla($dados['sigla'] ?? '')];
        // Modalidades de competência escolhidas no multiselect (§16): lista JSON de
        // ids, opcional. Sem a chave no envio (CSV), o gravado é preservado.
        if (array_key_exists('modalidadeids', $dados)) {
            $modalidadeids = comum::ids_array($dados['modalidadeids']);
            comum::validar_ids($modalidadeids, competencia_modalidades::TABELA,
                'erro_referencia_invalida');
            $extras['modalidadeids'] = json_encode($modalidadeids);
        }
        return comum::salvar_cadastro(self::TABELA_COMPETENCIA,
            self::preservar_descricao(self::TABELA_COMPETENCIA, $dados), $userid, self::PREFIXO_COMPETENCIA, [
                'nome_do_codigo' => true,
                'extras' => $extras,
            ]);
    }

    /**
     * Valida e grava um perfil, com as competências escolhidas em JSON.
     *
     * A etapa não pede nome (o código Perfil_de_egresso_ é o rótulo) e o campo da tela é a
     * descrição, em textarea: o valor enviado é gravado como veio, inclusive vazio
     * (o usuário pode limpar o campo). A sigla saiu do perfil.
     *
     * @param array $dados name, title, competenciaids, id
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
        // A descrição é campo do formulário: sem a preservação usada por competência
        // e função cognitiva, senão não daria para limpar o texto gravado.
        return comum::salvar_cadastro(self::TABELA_PERFIL, $dados, $userid, self::PREFIXO_PERFIL, [
            'nome_do_codigo' => true,
            'sigla' => true,
            'extras' => ['competenciaids' => json_encode($competenciaids)],
        ]);
    }

    /**
     * Preserva a descrição gravada quando a tela não a envia (campo fora do formulário).
     *
     * Competência, perfil e função cognitiva deixaram de pedir Nome e Descrição: na
     * edição, o envio vazio não pode apagar o que já estava gravado (§6, mesma regra
     * do Nome).
     *
     * @param string $tabela
     * @param array $dados payload do formulário
     * @return array dados com a descrição preservada
     */
    private static function preservar_descricao(string $tabela, array $dados): array {
        global $DB;
        $id = (int) ($dados['id'] ?? 0);
        return $dados;
    }

    /**
     * Valida e grava uma função cognitiva (Função_cognitiva__).
     *
     * A etapa não escolhe mais um tipo de função e não pede nome nem descrição: o
     * código Função_cognitiva__ identifica o registro, a sigla é opcional e o nome/descrição já
     * gravados são preservados na edição.
     *
     * @param array $dados name, title, sigla, id
     * @param int $userid
     * @return int
     */
    public static function salvar_funcao_cognitiva(array $dados, int $userid): int {
        // A sigla é opcional, mas quando informada não passa de 8 caracteres.
        $sigla = trim((string) ($dados['sigla'] ?? ''));
        if (\core_text::strlen($sigla) > 8) {
            throw new \moodle_exception('erro_funcao_cognitiva_sigla', 'local_gestaoacademica');
        }
        return comum::salvar_cadastro(self::TABELA_FUNCAO_COGNITIVA,
            self::preservar_descricao(self::TABELA_FUNCAO_COGNITIVA, $dados), $userid,
            self::PREFIXO_FUNCAO_COGNITIVA, ['nome_do_codigo' => true, 'extras' => ['sigla' => $sigla]]);
    }

    /**
     * Exclui uma competência, um perfil ou uma etapa das funções cognitivas.
     *
     * Excluir uma competência a remove da lista JSON dos perfis e dos contextos
     * de emprego que a usavam, como quadro/especialidade na Gestão de serviços (§16).
     *
     * @param string $campo competencia|perfil|funcao_cognitiva
     * @param int $id
     * @param int $userid quem excluiu
     */
    public static function excluir(string $campo, int $id, int $userid): void {
        global $DB;
        $tabela = self::tabela($campo);
        if ($id <= 0 || !$DB->record_exists($tabela, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        if ($campo === self::PERFIL) {
            // O vínculo do curso acadêmico aponta para o perfil por competências.
            $transacao = $DB->start_delegated_transaction();
            try {
                cursos::remover_perfil($id, $userid);
                // A ocupação também escolhe perfis por competências (etapa Ocupação).
                estrutura::remover_perfil($id, $userid);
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
                classificador::remover_relacao($id);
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
            // O conteúdo curricular (ementas), o contexto ocupacional e o perfil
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
     * Formato público de uma competência, de um perfil ou das etapas de função.
     *
     * @param \stdClass $registro
     * @param string $campo competencia|perfil|funcao_cognitiva
     * @return array
     */
    private static function formatar(\stdClass $registro, string $campo): array {
        $saida = [
            'id' => (int) $registro->id,
            'entidade' => $campo,
            'name' => (string) $registro->title,
            'title' => (string) $registro->title,
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
        ];
        if ($campo === self::COMPETENCIA) {
            $saida['sigla'] = (string) ($registro->sigla ?? '');
            // Modalidades de competência ligadas à competência (cadastro de apoio).
            $saida['modalidadeids'] = comum::ids_array($registro->modalidadeids ?? '');
            $saida['modalidades'] = [];
        }
        if ($campo === self::PERFIL) {
            $saida['competenciaids'] = comum::ids_array($registro->competenciaids);
            $saida['competencias'] = [];
            $saida['sigla'] = (string) ($registro->sigla ?? '');
        }
        if ($campo === self::FUNCAO_COGNITIVA) {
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
     * @param string $campo competencia|perfil|funcao_cognitiva
     * @return string
     */
    private static function tabela(string $campo): string {
        return comum::tabela_do_campo(self::MAPA, $campo);
    }

    /**
     * Prefixo do código automático do campo informado.
     *
     * @param string $campo competencia|perfil|funcao_cognitiva
     * @return string
     */
    private static function prefixo(string $campo): string {
        return comum::prefixo_do_campo(self::MAPA, $campo);
    }
}
