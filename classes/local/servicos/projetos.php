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
 * Porta de escrita do projeto pedagógico de curso (AGENTS.md §16).
 *
 * O projeto (PPCS + 4 dígitos) guarda os vínculos escolhidos nas etapas: os
 * currículos (CCLO) e os perfis de egresso (PEFL) ficam como listas JSON no
 * próprio registro, como nos demais multiselects do plugin.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class projetos {
    /** Tabela dos projetos pedagógicos. */
    public const TABELA = 'local_gestaoacademica_projeto_pedagogico';

    /** Prefixo do código automático do projeto pedagógico. */
    public const PREFIXO = 'PPCS';

    /** Etapa do projeto pedagógico. */
    public const PROJETO = 'projeto';
    /** Etapa dos vínculos do projeto pedagógico. */
    public const VINCULO = 'projeto_vinculo';

    /**
     * Próximo código automático: PPCS + 4 dígitos crescentes.
     *
     * @return string
     */
    public static function proximo_codigo(): string {
        global $DB;
        $codigos = $DB->get_fieldset_select(
            self::TABELA,
            'code',
            $DB->sql_like('code', ':p'),
            ['p' => self::PREFIXO . '%']
        );
        $maior = 0;
        foreach ($codigos as $codigo) {
            $maior = max($maior, (int) substr((string) $codigo, strlen(self::PREFIXO)));
        }
        return self::PREFIXO . str_pad((string) ($maior + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Projetos cadastrados e as opções dos dois multiselects da etapa de vínculos.
     *
     * @return array
     */
    public static function listar(): array {
        global $DB;
        $curriculos = self::opcoes(curriculos::TABELA_CURRICULO);
        $perfis = self::opcoes(competencias::TABELA_PERFIL);
        $cursos = self::cursos_por_projeto();
        $saida = [];
        foreach ($DB->get_records(self::TABELA, null, 'name ASC, id ASC') as $registro) {
            $item = self::formatar($registro);
            $item['curriculos'] = self::nomes($item['curriculoids'], $curriculos);
            $item['perfis'] = self::nomes($item['perfilids'], $perfis);
            $item['cursos'] = $cursos[$item['id']] ?? [];
            $saida[] = $item;
        }
        return [
            'projetos' => $saida,
            'curriculos' => array_values($curriculos),
            'perfis' => array_values($perfis),
        ];
    }

    /**
     * Projeto pedagógico pelo id, para a edição e o detalhe.
     *
     * @param int $id
     * @return array
     */
    public static function detalhar(int $id): array {
        global $DB;
        if ($id <= 0) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $registro = $DB->get_record(self::TABELA, ['id' => $id], '*', MUST_EXIST);
        $item = self::formatar($registro);
        $item['curriculos'] = self::nomes($item['curriculoids'], self::opcoes(curriculos::TABELA_CURRICULO));
        $item['perfis'] = self::nomes($item['perfilids'], self::opcoes(competencias::TABELA_PERFIL));
        $item['cursos'] = self::cursos_por_projeto($id)[$id] ?? [];
        return $item;
    }

    /**
     * Valida e grava um projeto pedagógico.
     *
     * Sem a chave dos vínculos no payload os gravados são preservados: a etapa
     * do projeto não mexe nas escolhas da etapa de vínculos (§16).
     *
     * @param array $dados name, description, curriculoids, perfilids, id
     * @param int $userid
     * @return int
     */
    public static function salvar_projeto(array $dados, int $userid): int {
        global $DB;
        $nome = trim((string) ($dados['name'] ?? ''));
        if ($nome === '') {
            throw new \moodle_exception('erro_nome_obrigatorio', 'local_gestaoacademica');
        }
        $id = (int) ($dados['id'] ?? 0);
        if ($id > 0 && !$DB->record_exists(self::TABELA, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }

        $registro = (object) [
            'name' => \core_text::substr($nome, 0, 255),
            'code' => self::codigo($id),
            'description' => (string) ($dados['description'] ?? ''),
            'timemodified' => time(),
            'usermodified' => $userid,
        ];
        if (array_key_exists('curriculoids', $dados) || $id <= 0) {
            $curriculoids = self::ids_array($dados['curriculoids'] ?? []);
            self::validar_ids($curriculoids, curriculos::TABELA_CURRICULO, 'erro_projeto_curriculo_invalido');
            $registro->curriculoids = json_encode($curriculoids);
        }
        if (array_key_exists('perfilids', $dados) || $id <= 0) {
            $perfilids = self::ids_array($dados['perfilids'] ?? []);
            self::validar_ids($perfilids, competencias::TABELA_PERFIL, 'erro_projeto_perfil_invalido');
            $registro->perfilids = json_encode($perfilids);
        }
        if ($id > 0) {
            $registro->id = $id;
            $DB->update_record(self::TABELA, $registro);
            return $id;
        }
        $registro->timecreated = time();
        return (int) $DB->insert_record(self::TABELA, $registro);
    }

    /**
     * Grava os vínculos do projeto: currículos e perfis de egresso.
     *
     * @param int $projetoid
     * @param array $curriculoids
     * @param array $perfilids
     * @param int $userid
     * @return int id do projeto
     */
    public static function salvar_vinculos(int $projetoid, array $curriculoids, array $perfilids, int $userid): int {
        global $DB;
        if ($projetoid <= 0 || !$DB->record_exists(self::TABELA, ['id' => $projetoid])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $curriculoids = self::ids_array($curriculoids);
        if (!$curriculoids) {
            throw new \moodle_exception('erro_projeto_curriculo_obrigatorio', 'local_gestaoacademica');
        }
        self::validar_ids($curriculoids, curriculos::TABELA_CURRICULO, 'erro_projeto_curriculo_invalido');
        $perfilids = self::ids_array($perfilids);
        if (!$perfilids) {
            throw new \moodle_exception('erro_projeto_perfil_obrigatorio', 'local_gestaoacademica');
        }
        self::validar_ids($perfilids, competencias::TABELA_PERFIL, 'erro_projeto_perfil_invalido');

        $DB->update_record(self::TABELA, (object) [
            'id' => $projetoid,
            'curriculoids' => json_encode($curriculoids),
            'perfilids' => json_encode($perfilids),
            'timemodified' => time(),
            'usermodified' => $userid,
        ]);
        return $projetoid;
    }

    /**
     * Exclui um projeto pedagógico, limpando as referências nos cursos acadêmicos.
     *
     * @param int $id
     * @param int $userid
     */
    public static function excluir(int $id, int $userid): void {
        global $DB;
        if ($id <= 0 || !$DB->record_exists(self::TABELA, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        // Moodle não tem $DB->transaction(): abre a transação delegada e fecha no fim.
        $transacao = $DB->start_delegated_transaction();
        try {
            cursos::remover_projeto($id, $userid);
            $DB->delete_records(self::TABELA, ['id' => $id]);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
    }

    /**
     * Remove um currículo excluído da lista JSON dos projetos que o usavam.
     *
     * Chamado por `curriculos::excluir()` para não deixar referência órfã.
     *
     * @param int $curriculoid
     * @param int $userid
     */
    public static function remover_curriculo(int $curriculoid, int $userid): void {
        self::remover_da_lista('curriculoids', $curriculoid, $userid);
    }

    /**
     * Remove um perfil de egresso excluído da lista JSON dos projetos.
     *
     * Chamado por `competencias::excluir()`.
     *
     * @param int $perfilid
     * @param int $userid
     */
    public static function remover_perfil(int $perfilid, int $userid): void {
        self::remover_da_lista('perfilids', $perfilid, $userid);
    }

    /**
     * Remove um id de uma das listas JSON dos projetos.
     *
     * @param string $campo curriculoids|perfilids
     * @param int $id
     * @param int $userid
     */
    private static function remover_da_lista(string $campo, int $id, int $userid): void {
        global $DB;
        if ($id <= 0) {
            return;
        }
        foreach ($DB->get_records(self::TABELA, null, 'id', 'id, ' . $campo) as $projeto) {
            $ids = self::ids_array($projeto->{$campo});
            $novos = array_values(array_filter($ids, static fn(int $valor): bool => $valor !== $id));
            if (count($novos) === count($ids)) {
                continue;
            }
            $DB->update_record(self::TABELA, (object) [
                'id' => (int) $projeto->id,
                $campo => json_encode($novos),
                'timemodified' => time(),
                'usermodified' => $userid,
            ]);
        }
    }

    /**
     * Código do registro: o gravado na edição, o próximo na criação.
     *
     * @param int $id
     * @return string
     */
    private static function codigo(int $id): string {
        global $DB;
        return $id > 0
            ? (string) $DB->get_field(self::TABELA, 'code', ['id' => $id], MUST_EXIST)
            : self::proximo_codigo();
    }

    /**
     * Opções (id, name, code) de uma tabela do currículo, na ordem do nome.
     *
     * @param string $tabela
     * @return array id => opção
     */
    private static function opcoes(string $tabela): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records($tabela, null, 'name ASC, id ASC', 'id, name, code') as $registro) {
            $saida[(int) $registro->id] = [
                'id' => (int) $registro->id,
                'name' => (string) $registro->name,
                'code' => (string) $registro->code,
            ];
        }
        return $saida;
    }

    /**
     * Formato público do projeto pedagógico.
     *
     * @param \stdClass $registro
     * @return array
     */
    private static function formatar(\stdClass $registro): array {
        return [
            'id' => (int) $registro->id,
            'entidade' => self::PROJETO,
            'name' => (string) $registro->name,
            'code' => (string) $registro->code,
            'description' => (string) ($registro->description ?? ''),
            'curriculoids' => self::ids_array($registro->curriculoids),
            'curriculos' => [],
            'perfilids' => self::ids_array($registro->perfilids),
            'perfis' => [],
            'cursos' => [],
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
        ];
    }

    /**
     * Cursos acadêmicos que apontam para cada projeto pedagógico.
     *
     * O vínculo mora no curso (`projetoids` em JSON), não no projeto: a leitura
     * é feita do lado do curso e agrupada pelo id do projeto (§16).
     *
     * @param int|null $projetoid restringe a leitura a um projeto
     * @return array id do projeto => nomes dos cursos acadêmicos
     */
    private static function cursos_por_projeto(?int $projetoid = null): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(cursos::TABELA_CURSO, null, 'name ASC, id ASC', 'id, name, projetoids') as $curso) {
            foreach (self::ids_array($curso->projetoids) as $id) {
                if ($projetoid !== null && $id !== $projetoid) {
                    continue;
                }
                $saida[$id][] = (string) $curso->name;
            }
        }
        return $saida;
    }

    /**
     * Nomes na ordem dos ids gravados.
     *
     * @param int[] $ids
     * @param array $opcoes id => opção
     * @return string[]
     */
    private static function nomes(array $ids, array $opcoes): array {
        return array_values(array_filter(array_map(
            static fn(int $id): ?string => $opcoes[$id]['name'] ?? null,
            $ids
        )));
    }

    /**
     * Valida uma lista de ids contra uma tabela existente.
     *
     * @param int[] $ids
     * @param string $tabela
     * @param string $erro
     */
    private static function validar_ids(array $ids, string $tabela, string $erro): void {
        if (!$ids) {
            return;
        }
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'ref');
        $validos = array_map('intval', $DB->get_fieldset_select($tabela, 'id', "id $insql", $params));
        if (count($validos) !== count(array_unique($ids))) {
            throw new \moodle_exception($erro, 'local_gestaoacademica');
        }
    }

    /**
     * Decodifica uma lista de ids vinda de JSON ou array.
     *
     * @param mixed $valor
     * @return int[]
     */
    private static function ids_array($valor): array {
        $ids = is_array($valor) ? $valor : (json_decode((string) $valor, true) ?: []);
        $ids = array_map('intval', is_array($ids) ? $ids : []);
        return array_values(array_unique(array_filter($ids, static fn(int $id): bool => $id > 0)));
    }
}
