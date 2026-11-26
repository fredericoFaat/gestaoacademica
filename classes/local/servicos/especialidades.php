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
 * Porta de escrita de quadros, especialidades e certificações (AGENTS.md §16).
 *
 * A especialidade guarda a lista de quadros e, opcionalmente, a das ocupações
 * relacionadas como JSON (snapshot do vínculo),
 * no mesmo padrão de turma/subturma e vínculo da estrutura organizacional. A
 * certificação é um cadastro simples (nome, sigla, código e descrição),
 * como o quadro.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class especialidades {
    /** Tabela de quadros. */
    public const TABELA_QUADRO = 'local_gestaoacademica_quadro';
    /** Tabela de especialidades. */
    public const TABELA_ESPECIALIDADE = 'local_gestaoacademica_especialidade';
    /** Tabela de certificações. */
    public const TABELA_CERTIFICACAO = 'local_gestaoacademica_certificacao';
    /** Tabela dos perfis por competências (Perfil_de_egresso_), escolhidos pela certificação. */
    public const TABELA_PERFIL = 'local_gestaoacademica_perfil';
    /** Tabela das ocupações (estrutura organizacional), relacionadas à especialidade. */
    public const TABELA_OCUPACAO = estrutura::TABELA_OCUPACAO;

    /** Prefixo do código automático do quadro. */
    public const PREFIXO_QUADRO = 'Quadro_';
    /** Prefixo do código automático da especialidade. */
    public const PREFIXO_ESPECIALIDADE = 'Especialidade_';
    /** Prefixo do código automático da certificação. */
    public const PREFIXO_CERTIFICACAO = 'Certificação_';

    /** Tabela e prefixo de cada etapa (AGENTS.md §16). */
    private const MAPA = [
        'quadro' => [self::TABELA_QUADRO, self::PREFIXO_QUADRO],
        'especialidade' => [self::TABELA_ESPECIALIDADE, self::PREFIXO_ESPECIALIDADE],
        'certificacao' => [self::TABELA_CERTIFICACAO, self::PREFIXO_CERTIFICACAO],
    ];

    /**
     * Próximo código automático: prefixo + 4 dígitos crescentes.
     *
     * @param string $campo quadro|especialidade|certificacao
     * @return string
     */
    public static function proximo_codigo(string $campo): string {
        return comum::proximo_codigo(self::tabela($campo), self::prefixo($campo));
    }

    /**
     * Quadros cadastrados, na ordem do nome.
     *
     * @return array
     */
    public static function listar_quadros(): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(self::TABELA_QUADRO, null, 'title ASC, id ASC') as $quadro) {
            $saida[] = [
                'id' => (int) $quadro->id,
                'name' => (string) $quadro->title,
                'title' => (string) $quadro->title,
                'sigla' => (string) ($quadro->sigla ?? ''),
                'description' => (string) ($quadro->description ?? ''),
                'timecreated' => (int) $quadro->timecreated,
                'timemodified' => (int) $quadro->timemodified,
                'arquivado' => !empty($quadro->arquivado),
            ];
        }
        return $saida;
    }

    /**
     * Especialidades cadastradas, com os nomes dos quadros escolhidos.
     *
     * @return array
     */
    public static function listar_especialidades(): array {
        global $DB;
        $quadros = $DB->get_records_menu(self::TABELA_QUADRO, null, '', 'id, title');
        $ocupacoes = $DB->get_records_menu(self::TABELA_OCUPACAO, null, '', 'id, title');
        $saida = [];
        foreach ($DB->get_records(self::TABELA_ESPECIALIDADE, null, 'title ASC, id ASC') as $especialidade) {
            $quadroids = comum::ids_array($especialidade->quadroids);
            $ocupacaoids = comum::ids_array($especialidade->ocupacaoids ?? '[]');
            $saida[] = [
                'id' => (int) $especialidade->id,
                'name' => (string) $especialidade->title,
                'title' => (string) $especialidade->title,
                'sigla' => (string) ($especialidade->sigla ?? ''),
                'description' => (string) ($especialidade->description ?? ''),
                'quadroids' => $quadroids,
                'quadros' => array_values(array_filter(array_map(
                    static fn(int $id): ?string => $quadros[$id] ?? null,
                    $quadroids
                ))),
                'ocupacaoids' => $ocupacaoids,
                'ocupacoes' => comum::nomes($ocupacaoids, $ocupacoes),
                'timecreated' => (int) $especialidade->timecreated,
                'timemodified' => (int) $especialidade->timemodified,
                'arquivado' => !empty($especialidade->arquivado),
            ];
        }
        return $saida;
    }

    /**
     * Certificações cadastradas, na ordem do nome.
     *
     * @return array
     */
    public static function listar_certificacoes(): array {
        global $DB;
        $perfis = $DB->get_records_menu(self::TABELA_PERFIL, null, '', 'id, title');
        $saida = [];
        foreach ($DB->get_records(self::TABELA_CERTIFICACAO, null, 'title ASC, id ASC') as $certificacao) {
            // Perfis por competências escolhidos pela certificação (opcional, snapshot).
            $perfilids = comum::ids_array($certificacao->perfilids ?? '[]');
            $saida[] = [
                'id' => (int) $certificacao->id,
                'name' => (string) $certificacao->title,
                'title' => (string) $certificacao->title,
                'description' => (string) ($certificacao->description ?? ''),
                'sigla' => (string) ($certificacao->sigla ?? ''),
                'perfilids' => $perfilids,
                'perfis' => comum::nomes($perfilids, $perfis),
                'timecreated' => (int) $certificacao->timecreated,
                'timemodified' => (int) $certificacao->timemodified,
                'arquivado' => !empty($certificacao->arquivado),
            ];
        }
        return $saida;
    }

    /**
     * Lista quadros, especialidades ou certificações para os dropdowns e as listas.
     *
     * @param string $campo quadro|especialidade|certificacao
     * @return array
     */
    public static function listar(string $campo): array {
        if ($campo === 'quadro') {
            return self::listar_quadros();
        }
        return $campo === 'certificacao' ? self::listar_certificacoes() : self::listar_especialidades();
    }

    /**
     * Valida e grava um quadro.
     *
     * @param array $dados name, title, sigla, id
     * @param int $userid
     * @return int
     */
    public static function salvar_quadro(array $dados, int $userid): int {
        // O código vem do cliente porque a etapa é importável por CSV (§16) e o
        // quadro não pede nome na tela: o código é o rótulo (o nome já gravado é
        // preservado na edição).
        // Com o prefixo, o Título vazio gera o próximo Quadro_ (§6): o campo
        // fica no formulário e pode ser deixado em branco.
        return comum::salvar_cadastro(
            self::TABELA_QUADRO,
            $dados,
            $userid,
            self::prefixo('quadro'),
            ['sigla' => true, 'nome_do_codigo' => true]
        );
    }

    /**
     * Valida e grava uma especialidade, com os quadros escolhidos e as ocupações
     * relacionadas (opcionais) em JSON.
     *
     * Sem a chave `ocupacaoids` no payload, a edição preserva as ocupações
     * gravadas (o cadastro novo nasce sem nenhuma).
     *
     * @param array $dados name, title, sigla, quadroids, ocupacaoids, id
     * @param int $userid
     * @return int
     */
    public static function salvar_especialidade(array $dados, int $userid): int {
        $quadroids = comum::ids_array($dados['quadroids'] ?? []);
        if (!$quadroids) {
            throw new \moodle_exception('erro_quadro_obrigatorio', 'local_gestaoacademica');
        }
        // Os quadros precisam existir: ids de outro site/registro excluído não entram.
        comum::validar_ids($quadroids, self::TABELA_QUADRO, 'erro_quadro_invalido');
        $extras = ['quadroids' => json_encode($quadroids)];
        if (array_key_exists('ocupacaoids', $dados)) {
            // As ocupações são opcionais; id de outro site/registro excluído não entra.
            $ocupacaoids = comum::ids_array($dados['ocupacaoids']);
            comum::validar_ids($ocupacaoids, self::TABELA_OCUPACAO, 'erro_especialidade_ocupacao_invalida');
            $extras['ocupacaoids'] = json_encode($ocupacaoids);
        }
        unset($dados['ocupacaoids']);
        // Com o prefixo, o Título vazio gera o próximo Especialidade_ (§6).
        return comum::salvar_cadastro(self::TABELA_ESPECIALIDADE, $dados, $userid, self::prefixo('especialidade'), [
            'sigla' => true,
            // A especialidade não pede nome na tela: o código é o rótulo (o nome já
            // gravado é preservado na edição).
            'nome_do_codigo' => true,
            'extras' => $extras,
        ]);
    }

    /**
     * Valida e grava uma certificação.
     *
     * @param array $dados name, title, sigla, id
     * @param int $userid
     * @return int
     */
    public static function salvar_certificacao(array $dados, int $userid): int {
        // Os perfis por competências da certificação são opcionais; id de outro
        // site/registro excluído não entra (§16).
        $perfilids = comum::ids_array($dados['perfilids'] ?? []);
        comum::validar_ids($perfilids, self::TABELA_PERFIL, 'erro_certificacao_perfil_invalido');
        unset($dados['perfilids']);
        // A certificação não pede nome na tela: o código é o rótulo (o nome já
        // gravado é preservado na edição).
        // Com o prefixo, o Título vazio gera o próximo Certificação_ (§6).
        return comum::salvar_cadastro(
            self::TABELA_CERTIFICACAO,
            $dados,
            $userid,
            self::prefixo('certificacao'),
            [
                'sigla' => true,
                'nome_do_codigo' => true,
                'extras' => ['perfilids' => json_encode($perfilids)],
            ]
        );
    }

    /**
     * Detalhe somente leitura de um quadro, de uma especialidade ou de uma
     * certificação (AGENTS.md §12).
     *
     * @param string $campo quadro|especialidade|certificacao
     * @param int $id
     * @return array
     */
    public static function detalhar(string $campo, int $id): array {
        global $DB;
        if ($id <= 0) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $registro = $DB->get_record(self::tabela($campo), ['id' => $id], '*', MUST_EXIST);
        $saida = [
            'id' => (int) $registro->id,
            'entidade' => $campo,
            'name' => (string) $registro->title,
            'title' => (string) $registro->title,
            'description' => (string) ($registro->description ?? ''),
            'sigla' => (string) ($registro->sigla ?? ''),
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
            'arquivado' => !empty($registro->arquivado),
        ];
        if ($campo === 'especialidade') {
            $quadroids = comum::ids_array($registro->quadroids);
            $quadros = $DB->get_records_menu(self::TABELA_QUADRO, null, '', 'id, title');
            $saida['quadroids'] = $quadroids;
            $saida['quadros'] = array_values(array_filter(array_map(
                static fn(int $quadroid): ?string => $quadros[$quadroid] ?? null,
                $quadroids
            )));
            $ocupacaoids = comum::ids_array($registro->ocupacaoids ?? '[]');
            $ocupacoes = $DB->get_records_menu(self::TABELA_OCUPACAO, null, '', 'id, title');
            $saida['ocupacaoids'] = $ocupacaoids;
            $saida['ocupacoes'] = comum::nomes($ocupacaoids, $ocupacoes);
        }
        if ($campo === 'certificacao') {
            $perfilids = comum::ids_array($registro->perfilids ?? '[]');
            $perfis = $DB->get_records_menu(self::TABELA_PERFIL, null, '', 'id, title');
            $saida['perfilids'] = $perfilids;
            $saida['perfis'] = comum::nomes($perfilids, $perfis);
        }
        return $saida;
    }

    /**
     * Exclui um quadro, uma especialidade ou uma certificação.
     *
     * Excluir um quadro o remove da lista JSON das especialidades que o usavam;
     * excluir uma especialidade a remove das funções operacionais que a usavam
     * (AGENTS.md §16). A certificação não é citada por nenhum outro cadastro.
     *
     * @param string $campo quadro|especialidade|certificacao
     * @param int $id
     * @param int $userid quem excluiu
     */
    public static function excluir(string $campo, int $id, int $userid): void {
        global $DB;
        $tabela = self::tabela($campo);
        if ($id <= 0 || !$DB->record_exists($tabela, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        // Moodle não tem $DB->transaction(): abre a transação delegada e fecha no fim.
        $transacao = $DB->start_delegated_transaction();
        try {
            if ($campo === 'especialidade') {
                // O curso acadêmico guarda especialidades em JSON.
                cursos::remover_especialidade($id, $userid);
            } else if ($campo === 'quadro') {
                // O quadro é citado pela especialidade.
                self::remover_da_especialidade($id, $userid);
            } else if ($campo === 'certificacao') {
                // A certificação é citada pela ocupação e pela unidade didática.
                estrutura::remover_certificacao($id, $userid);
                curriculos::remover_certificacao($id, $userid);
            }
            $DB->delete_records($tabela, ['id' => $id]);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
    }


    /**
     * Remove um perfil por competências da lista JSON das certificações.
     *
     * Chamado por `competencias::excluir()` para não deixar referência órfã.
     *
     * @param int $perfilid
     * @param int $userid
     */
    public static function remover_perfil(int $perfilid, int $userid): void {
        comum::remover_id_json(self::TABELA_CERTIFICACAO, 'perfilids', $perfilid, $userid);
    }

    /**
     * Remove uma ocupação da lista JSON das especialidades que a relacionavam.
     *
     * Chamado por `estrutura::excluir()` para não deixar referência órfã.
     *
     * @param int $ocupacaoid
     * @param int $userid
     */
    public static function remover_ocupacao(int $ocupacaoid, int $userid): void {
        comum::remover_id_json(self::TABELA_ESPECIALIDADE, 'ocupacaoids', $ocupacaoid, $userid);
    }

    /**
     * Remove um quadro da lista JSON das especialidades que o usavam.
     *
     * @param int $quadroid
     * @param int $userid
     */
    private static function remover_da_especialidade(int $quadroid, int $userid): void {
        global $DB;
        foreach ($DB->get_records(self::TABELA_ESPECIALIDADE, null, 'id', '*') as $especialidade) {
            $ids = comum::ids_array($especialidade->quadroids);
            $novos = array_values(array_filter($ids, static fn(int $valor): bool => $valor !== $quadroid));
            if (count($novos) === count($ids)) {
                continue;
            }
            $DB->update_record(self::TABELA_ESPECIALIDADE, (object) [
                'id' => (int) $especialidade->id,
                'quadroids' => json_encode($novos),
                'timemodified' => time(),
                'usermodified' => $userid,
            ]);
        }
    }

    /**
     * Tabela do campo informado.
     *
     * @param string $campo quadro|especialidade|certificacao
     * @return string
     */
    private static function tabela(string $campo): string {
        return comum::tabela_do_campo(self::MAPA, $campo);
    }

    /**
     * Prefixo do código automático do campo informado.
     *
     * @param string $campo quadro|especialidade|certificacao
     * @return string
     */
    private static function prefixo(string $campo): string {
        return comum::prefixo_do_campo(self::MAPA, $campo);
    }
}
