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
 * Porta de escrita do currículo da gestão pedagógica (AGENTS.md §16).
 *
 * O tipo de módulo (TMOD) e o tipo de período (TPER) são cadastrados primeiro;
 * o currículo (CCLO) recebe as unidades curriculares vinculadas (com carga
 * horária, módulo, período e cursos do Moodle). O pré-requisito é da unidade
 * curricular vinculada: cada vínculo guarda as outras unidades do mesmo
 * currículo que precisam ser cursadas antes. O tipo de avaliação (TAVA)
 * alimenta a avaliação (AAPR), que aponta as unidades curriculares e,
 * opcionalmente, quizzes dos cursos vinculados a elas.
 *
 * Os códigos são gerados pelo servidor (prefixo + 4 dígitos crescentes) e chegam
 * à tela como campo somente leitura (AGENTS.md §6).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class curriculos {
    /** Tabela dos tipos de módulo. */
    public const TABELA_MODULO = 'local_gestaoacademica_curriculo_modulo_tipo';
    /** Tabela dos tipos de período. */
    public const TABELA_PERIODO = 'local_gestaoacademica_curriculo_periodo_tipo';
    /** Tabela dos currículos. */
    public const TABELA_CURRICULO = 'local_gestaoacademica_curriculo';
    /** Tabela dos vínculos entre currículo e unidade curricular. */
    public const TABELA_VINCULO = 'local_gestaoacademica_curriculo_vinculo';
    /** Tabela dos tipos de avaliação. */
    public const TABELA_AVALIACAO_TIPO = 'local_gestaoacademica_curriculo_avaliacao_tipo';
    /** Tabela das avaliações. */
    public const TABELA_AVALIACAO = 'local_gestaoacademica_curriculo_avaliacao';

    /** Prefixo do código automático do tipo de módulo. */
    public const PREFIXO_MODULO = 'TMOD';
    /** Prefixo do código automático do tipo de período. */
    public const PREFIXO_PERIODO = 'TPER';
    /** Prefixo do código automático do currículo. */
    public const PREFIXO_CURRICULO = 'CCLO';
    /** Prefixo do código automático do tipo de avaliação. */
    public const PREFIXO_AVALIACAO_TIPO = 'TAVA';
    /** Prefixo do código automático da avaliação. */
    public const PREFIXO_AVALIACAO = 'AAPR';

    /** Etapa do tipo de módulo. */
    public const MODULO = 'modulo';
    /** Etapa do tipo de período. */
    public const PERIODO = 'periodo';
    /** Etapa do currículo. */
    public const CURRICULO = 'curriculo';
    /** Etapa dos vínculos do currículo. */
    public const VINCULO = 'vinculo';
    /** Etapa dos pré-requisitos do currículo. */
    public const PREREQUISITO = 'prerequisito';
    /** Etapa do tipo de avaliação. */
    public const AVALIACAO_TIPO = 'avaliacao_tipo';
    /** Etapa da avaliação. */
    public const AVALIACAO = 'avaliacao';

    /**
     * Próximo código automático: prefixo + 4 dígitos crescentes.
     *
     * @param string $campo modulo|periodo|curriculo|avaliacao_tipo|avaliacao
     * @return string
     */
    public static function proximo_codigo(string $campo): string {
        global $DB;
        $tabela = self::tabela($campo);
        $prefixo = self::prefixo($campo);
        $codigos = $DB->get_fieldset_select($tabela, 'code', $DB->sql_like('code', ':p'), ['p' => $prefixo . '%']);
        $maior = 0;
        foreach ($codigos as $codigo) {
            $maior = max($maior, (int) substr((string) $codigo, strlen($prefixo)));
        }
        return $prefixo . str_pad((string) ($maior + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Tudo o que as telas do currículo precisam para montar os dropdowns.
     *
     * @return array
     */
    public static function listar(): array {
        return [
            'modulos' => self::listar_simples(self::TABELA_MODULO, self::MODULO),
            'periodos' => self::listar_simples(self::TABELA_PERIODO, self::PERIODO),
            'avaliacaotipos' => self::listar_simples(self::TABELA_AVALIACAO_TIPO, self::AVALIACAO_TIPO),
            'curriculos' => self::listar_curriculos(),
            'vinculos' => self::listar_vinculos(),
            'avaliacoes' => self::listar_avaliacoes(),
            // Unidades curriculares vêm do currículo já cadastrado, não de tabela nova.
            'unidades' => unidades::listar_unidades(),
            'cursos' => self::listar_cursos(),
        ];
    }

    /**
     * Tipo de módulo, tipo de período, currículo, vínculo ou avaliação pelo id.
     *
     * @param string $campo modulo|periodo|curriculo|vinculo|avaliacao_tipo|avaliacao
     * @param int $id
     * @return array
     */
    public static function detalhar(string $campo, int $id): array {
        global $DB;
        if ($id <= 0) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        if ($campo === self::VINCULO) {
            $registro = $DB->get_record(self::TABELA_VINCULO, ['id' => $id], '*', MUST_EXIST);
            return self::formatar_vinculo($registro, self::mapas_do_vinculo());
        }
        if (!in_array($campo, [self::MODULO, self::PERIODO, self::CURRICULO, self::AVALIACAO_TIPO, self::AVALIACAO], true)) {
            throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica');
        }
        $registro = $DB->get_record(self::tabela($campo), ['id' => $id], '*', MUST_EXIST);
        $saida = self::formatar($registro, $campo);
        if ($campo === self::AVALIACAO) {
            self::completar_avaliacao($saida);
        }
        return $saida;
    }

    /**
     * Valida e grava um tipo de módulo.
     *
     * @param array $dados name, description, id
     * @param int $userid
     * @return int
     */
    public static function salvar_modulo(array $dados, int $userid): int {
        return self::salvar_registro(self::TABELA_MODULO, $dados, self::MODULO, $userid);
    }

    /**
     * Valida e grava um tipo de período.
     *
     * @param array $dados name, description, id
     * @param int $userid
     * @return int
     */
    public static function salvar_periodo(array $dados, int $userid): int {
        return self::salvar_registro(self::TABELA_PERIODO, $dados, self::PERIODO, $userid);
    }

    /**
     * Valida e grava um tipo de avaliação.
     *
     * @param array $dados name, description, id
     * @param int $userid
     * @return int
     */
    public static function salvar_avaliacao_tipo(array $dados, int $userid): int {
        return self::salvar_registro(self::TABELA_AVALIACAO_TIPO, $dados, self::AVALIACAO_TIPO, $userid);
    }

    /**
     * Valida e grava um currículo, com os pré-requisitos em JSON.
     *
     * A data de início é obrigatória. Os pré-requisitos não pertencem ao
     * currículo: eles ficam no vínculo da unidade curricular.
     *
     * @param array $dados name, description, datainicio, id
     * @param int $userid
     * @return int
     */
    public static function salvar_curriculo(array $dados, int $userid): int {
        $extras = ['datainicio' => self::data_timestamp((string) ($dados['datainicio'] ?? ''))];
        return self::salvar_registro(self::TABELA_CURRICULO, $dados, self::CURRICULO, $userid, $extras);
    }

    /**
     * Grava as unidades curriculares pré-requisito de uma unidade vinculada ao currículo.
     *
     * Só valem unidades do mesmo currículo: a lista é limitada aos vínculos dele
     * e a própria unidade não pode ser pré-requisito de si.
     *
     * @param int $vinculoid vínculo da unidade curricular que recebe os pré-requisitos
     * @param array $ids unidades curriculares pré-requisito
     * @param int $userid
     * @return int id do vínculo
     */
    public static function salvar_prerequisitos(int $vinculoid, array $ids, int $userid): int {
        global $DB;
        $vinculo = $DB->get_record(self::TABELA_VINCULO, ['id' => $vinculoid]);
        if (!$vinculo) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $propria = (int) $vinculo->unidadecurricularid;
        $ids = array_values(array_filter(self::ids_array($ids), static fn(int $id): bool => $id !== $propria));
        if ($ids) {
            $doCurriculo = array_map('intval', $DB->get_fieldset_select(
                self::TABELA_VINCULO,
                'unidadecurricularid',
                'curriculoid = :curriculoid',
                ['curriculoid' => (int) $vinculo->curriculoid]
            ));
            foreach ($ids as $id) {
                if (!in_array($id, $doCurriculo, true)) {
                    throw new \moodle_exception('erro_curriculo_prerequisito_invalido', 'local_gestaoacademica');
                }
            }
        }
        $DB->update_record(self::TABELA_VINCULO, (object) [
            'id' => $vinculoid,
            'prerequisitoids' => json_encode($ids),
            'timemodified' => time(),
            'usermodified' => $userid,
        ]);
        return $vinculoid;
    }

    /**
     * Valida e grava uma avaliação, com unidades, tipos e quizzes em JSON.
     *
     * O vínculo com quizzes do Moodle é opcional; quando vem, precisa existir.
     *
     * @param array $dados name, description, unidadecurricularids, avaliacaotipoids, quizids, id
     * @param int $userid
     * @return int
     */
    public static function salvar_avaliacao(array $dados, int $userid): int {
        global $DB;
        $unidadeids = self::ids_array($dados['unidadecurricularids'] ?? []);
        if (!$unidadeids) {
            throw new \moodle_exception('erro_avaliacao_unidade_obrigatoria', 'local_gestaoacademica');
        }
        self::validar_unidades($unidadeids, 'erro_avaliacao_unidade_invalida');
        $tipoids = self::ids_array($dados['avaliacaotipoids'] ?? []);
        if (!$tipoids) {
            throw new \moodle_exception('erro_avaliacao_tipo_obrigatorio', 'local_gestaoacademica');
        }
        self::validar_ids($tipoids, self::TABELA_AVALIACAO_TIPO, 'erro_avaliacao_tipo_invalido');
        $quizids = self::ids_array($dados['quizids'] ?? []);
        if ($quizids) {
            // Sem a tabela do quiz no site, nenhum quiz escolhido pode existir.
            if (!$DB->get_manager()->table_exists('quiz')) {
                throw new \moodle_exception('erro_avaliacao_quiz_invalido', 'local_gestaoacademica');
            }
            self::validar_ids($quizids, 'quiz', 'erro_avaliacao_quiz_invalido');
        }
        return self::salvar_registro(self::TABELA_AVALIACAO, $dados, self::AVALIACAO, $userid, [
            'unidadecurricularids' => json_encode($unidadeids),
            'avaliacaotipoids' => json_encode($tipoids),
            'quizids' => json_encode($quizids),
        ]);
    }

    /**
     * Grava os vínculos de um currículo, preservando os ids das linhas mantidas.
     *
     * A tela envia a lista completa: linhas com id são atualizadas, linhas sem id
     * são criadas e as que sumiram da lista são excluídas. É o que permite
     * editar os vínculos e acrescentar mais unidades curriculares (§16).
     *
     * @param int $curriculoid
     * @param array $linhas cada linha com id?, unidadecurricularid, cargahoraria, modulotipoid, periodotipoid, courseids
     * @param int $userid
     * @return int quantidade de vínculos gravados
     */
    public static function salvar_vinculos(int $curriculoid, array $linhas, int $userid): int {
        global $DB;
        if ($curriculoid <= 0 || !$DB->record_exists(self::TABELA_CURRICULO, ['id' => $curriculoid])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        if (!$linhas) {
            throw new \moodle_exception('erro_curriculo_vinculo_obrigatorio', 'local_gestaoacademica');
        }

        $existentes = $DB->get_records(self::TABELA_VINCULO, ['curriculoid' => $curriculoid], 'id ASC');
        $mantidos = [];
        $unidadesvistas = [];
        $normalizadas = [];
        foreach ($linhas as $linha) {
            $unidadeid = (int) ($linha['unidadecurricularid'] ?? 0);
            if ($unidadeid <= 0) {
                throw new \moodle_exception('erro_curriculo_vinculo_obrigatorio', 'local_gestaoacademica');
            }
            if (isset($unidadesvistas[$unidadeid])) {
                throw new \moodle_exception('erro_curriculo_vinculo_duplicado', 'local_gestaoacademica');
            }
            $unidadesvistas[$unidadeid] = true;

            $cargahoraria = trim((string) ($linha['cargahoraria'] ?? ''));
            if ($cargahoraria === '' || !ctype_digit($cargahoraria)) {
                throw new \moodle_exception('erro_curriculo_carga_horaria_invalida', 'local_gestaoacademica');
            }
            $moduloid = (int) ($linha['modulotipoid'] ?? 0);
            if ($moduloid <= 0) {
                throw new \moodle_exception('erro_curriculo_modulo_obrigatorio', 'local_gestaoacademica');
            }
            $periodoid = (int) ($linha['periodotipoid'] ?? 0);
            if ($periodoid <= 0) {
                throw new \moodle_exception('erro_curriculo_periodo_obrigatorio', 'local_gestaoacademica');
            }
            $normalizadas[] = [
                'id' => (int) ($linha['id'] ?? 0),
                'unidadecurricularid' => $unidadeid,
                'cargahoraria' => (int) $cargahoraria,
                'modulotipoid' => $moduloid,
                'periodotipoid' => $periodoid,
                'courseids' => self::ids_array($linha['courseids'] ?? []),
            ];
        }

        self::validar_unidades(array_keys($unidadesvistas), 'erro_curriculo_unidade_invalida');
        self::validar_ids(array_column($normalizadas, 'modulotipoid'), self::TABELA_MODULO, 'erro_curriculo_modulo_invalido');
        self::validar_ids(array_column($normalizadas, 'periodotipoid'), self::TABELA_PERIODO, 'erro_curriculo_periodo_invalido');
        $cursos = self::nomes_cursos();
        foreach ($normalizadas as $linha) {
            foreach ($linha['courseids'] as $courseid) {
                if (!isset($cursos[$courseid])) {
                    throw new \moodle_exception('erro_curriculo_curso_invalido', 'local_gestaoacademica');
                }
            }
        }

        // Moodle não tem $DB->transaction(): abre a transação delegada e fecha no fim.
        $transacao = $DB->start_delegated_transaction();
        try {
            foreach ($normalizadas as $linha) {
                if ($linha['id'] > 0) {
                    if (!isset($existentes[$linha['id']])) {
                        throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
                    }
                    $mantidos[$linha['id']] = true;
                    $DB->update_record(self::TABELA_VINCULO, (object) [
                        'id' => $linha['id'],
                        'curriculoid' => $curriculoid,
                        'unidadecurricularid' => $linha['unidadecurricularid'],
                        'cargahoraria' => $linha['cargahoraria'],
                        'modulotipoid' => $linha['modulotipoid'],
                        'periodotipoid' => $linha['periodotipoid'],
                        'courseids' => json_encode($linha['courseids']),
                        'timemodified' => time(),
                        'usermodified' => $userid,
                    ]);
                    continue;
                }
                $DB->insert_record(self::TABELA_VINCULO, (object) [
                    'curriculoid' => $curriculoid,
                    'unidadecurricularid' => $linha['unidadecurricularid'],
                    'cargahoraria' => $linha['cargahoraria'],
                    'modulotipoid' => $linha['modulotipoid'],
                    'periodotipoid' => $linha['periodotipoid'],
                    'courseids' => json_encode($linha['courseids']),
                    'timecreated' => time(),
                    'timemodified' => time(),
                    'usermodified' => $userid,
                ]);
            }
            $unidadesremovidas = [];
            foreach ($existentes as $idExistente => $vinculoExistente) {
                if (!isset($mantidos[$idExistente])) {
                    $DB->delete_records(self::TABELA_VINCULO, ['id' => $idExistente]);
                    $unidadesremovidas[] = (int) $vinculoExistente->unidadecurricularid;
                }
            }
            // Unidade que saiu do currículo deixa de ser pré-requisito das demais.
            self::limpar_prerequisitos_removidos($unidadesremovidas, $userid);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }

        return count($normalizadas);
    }

    /**
     * Exclui um item do currículo, limpando as referências em cascata.
     *
     * @param string $campo modulo|periodo|curriculo|vinculo|avaliacao_tipo|avaliacao
     * @param int $id
     * @param int $userid quem excluiu
     */
    public static function excluir(string $campo, int $id, int $userid): void {
        global $DB;
        if ($campo === self::VINCULO) {
            if ($id <= 0 || !$DB->record_exists(self::TABELA_VINCULO, ['id' => $id])) {
                throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
            }
            $unidadeRemovida = (int) $DB->get_field(self::TABELA_VINCULO, 'unidadecurricularid', ['id' => $id]);
            $DB->delete_records(self::TABELA_VINCULO, ['id' => $id]);
            self::limpar_prerequisitos_removidos([$unidadeRemovida], $userid);
            return;
        }
        if (!in_array($campo, [self::MODULO, self::PERIODO, self::CURRICULO, self::AVALIACAO_TIPO, self::AVALIACAO], true)) {
            throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica');
        }
        if ($id <= 0 || !$DB->record_exists(self::tabela($campo), ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        if ($campo === self::MODULO && $DB->record_exists(self::TABELA_VINCULO, ['modulotipoid' => $id])) {
            throw new \moodle_exception('erro_curriculo_modulo_em_uso', 'local_gestaoacademica');
        }
        if ($campo === self::PERIODO && $DB->record_exists(self::TABELA_VINCULO, ['periodotipoid' => $id])) {
            throw new \moodle_exception('erro_curriculo_periodo_em_uso', 'local_gestaoacademica');
        }
        if ($campo === self::AVALIACAO_TIPO && self::tipo_avaliacao_em_uso($id)) {
            throw new \moodle_exception('erro_avaliacao_tipo_em_uso', 'local_gestaoacademica');
        }
        if ($campo !== self::CURRICULO) {
            $DB->delete_records(self::tabela($campo), ['id' => $id]);
            return;
        }

        $transacao = $DB->start_delegated_transaction();
        try {
            // O projeto pedagógico guarda currículos em JSON: limpa a referência.
            projetos::remover_curriculo($id, $userid);
            $DB->delete_records(self::TABELA_VINCULO, ['curriculoid' => $id]);
            $DB->delete_records(self::TABELA_CURRICULO, ['id' => $id]);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
    }

    /**
     * Remove as referências a uma unidade curricular excluída.
     *
     * Chamado por `unidades::excluir()`: os vínculos que apontavam para a unidade
     * deixam de existir e as avaliações perdem o id da lista JSON (§16).
     *
     * @param int $unidadeid
     * @param int $userid
     */
    public static function remover_unidade(int $unidadeid, int $userid): void {
        global $DB;
        if ($unidadeid <= 0) {
            return;
        }
        $DB->delete_records(self::TABELA_VINCULO, ['unidadecurricularid' => $unidadeid]);

        // A unidade sai dos pré-requisitos das demais unidades vinculadas.
        self::limpar_prerequisitos_removidos([$unidadeid], $userid);

        foreach ($DB->get_records(self::TABELA_AVALIACAO, null, 'id', 'id, unidadecurricularids') as $avaliacao) {
            $ids = self::ids_array($avaliacao->unidadecurricularids);
            $novos = array_values(array_filter($ids, static fn(int $valor): bool => $valor !== $unidadeid));
            if (count($novos) === count($ids)) {
                continue;
            }
            $DB->update_record(self::TABELA_AVALIACAO, (object) [
                'id' => (int) $avaliacao->id,
                'unidadecurricularids' => json_encode($novos),
                'timemodified' => time(),
                'usermodified' => $userid,
            ]);
        }
    }

    /**
     * Quizzes dos cursos vinculados às unidades curriculares escolhidas.
     *
     * A lista só traz cursos em que a unidade foi vinculada (§16): é o que a
     * nova avaliação oferece para relacionar com quizzes do Moodle.
     *
     * @param array $unidadeids
     * @return array
     */
    public static function quizzes_das_unidades(array $unidadeids): array {
        global $DB;
        $unidadeids = self::ids_array($unidadeids);
        if (!$unidadeids) {
            return [];
        }
        $cursos = [];
        [$insql, $params] = $DB->get_in_or_equal($unidadeids, SQL_PARAMS_NAMED, 'ucr');
        $registros = $DB->get_records_select(self::TABELA_VINCULO, "unidadecurricularid $insql", $params, 'id', 'id, courseids');
        foreach ($registros as $registro) {
            foreach (self::ids_array($registro->courseids) as $courseid) {
                $cursos[$courseid] = $courseid;
            }
        }
        if (!$cursos || !$DB->get_manager()->table_exists('quiz')) {
            return [];
        }
        [$insqlCurso, $paramsCurso] = $DB->get_in_or_equal(array_values($cursos), SQL_PARAMS_NAMED, 'crs');
        $sql = "SELECT q.id, q.name, c.id AS courseid, c.fullname
                  FROM {quiz} q
                  JOIN {course} c ON c.id = q.course
                 WHERE q.course $insqlCurso
              ORDER BY c.fullname ASC, q.name ASC";
        $saida = [];
        foreach ($DB->get_records_sql($sql, $paramsCurso) as $registro) {
            $saida[] = [
                'id' => (int) $registro->id,
                'name' => (string) $registro->name,
                'courseid' => (int) $registro->courseid,
                'cursonome' => (string) $registro->fullname,
            ];
        }
        return $saida;
    }

    /**
     * Cursos do Moodle disponíveis para o vínculo (exceto o site).
     *
     * @return array
     */
    public static function listar_cursos(): array {
        global $DB;
        $saida = [];
        $cursos = $DB->get_records_select('course', 'id > 1', null, 'fullname ASC, id ASC', 'id, fullname, shortname');
        foreach ($cursos as $curso) {
            $saida[] = [
                'id' => (int) $curso->id,
                'name' => (string) $curso->fullname,
                'code' => (string) $curso->shortname,
            ];
        }
        return $saida;
    }

    /**
     * Tipos de módulo, de período ou de avaliação cadastrados.
     *
     * @param string $tabela
     * @param string $campo
     * @return array
     */
    private static function listar_simples(string $tabela, string $campo): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records($tabela, null, 'name ASC, id ASC') as $registro) {
            $saida[] = self::formatar($registro, $campo);
        }
        return $saida;
    }

    /**
     * Currículos cadastrados.
     *
     * A ordem é a da data de início, dos mais recentes para os mais antigos;
     * registros antigos sem data ficam no fim.
     *
     * @return array
     */
    private static function listar_curriculos(): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(self::TABELA_CURRICULO, null, 'datainicio DESC, name ASC, id ASC') as $registro) {
            $saida[] = self::formatar($registro, self::CURRICULO);
        }
        return $saida;
    }

    /**
     * Vínculos cadastrados, com os nomes das referências.
     *
     * @return array
     */
    private static function listar_vinculos(): array {
        global $DB;
        // Mapas carregados uma vez: listar vínculos não pode consultar por linha.
        $mapas = self::mapas_do_vinculo();
        $saida = [];
        foreach ($DB->get_records(self::TABELA_VINCULO, null, 'curriculoid ASC, id ASC') as $registro) {
            $saida[] = self::formatar_vinculo($registro, $mapas);
        }
        return $saida;
    }

    /**
     * Avaliações cadastradas, com unidades, tipos e quizzes.
     *
     * @return array
     */
    private static function listar_avaliacoes(): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(self::TABELA_AVALIACAO, null, 'name ASC, id ASC') as $registro) {
            $item = self::formatar($registro, self::AVALIACAO);
            self::completar_avaliacao($item);
            $saida[] = $item;
        }
        return $saida;
    }

    /**
     * Acrescenta unidades, tipos de avaliação e quizzes à avaliação.
     *
     * @param array $item avaliação já formatada
     */
    private static function completar_avaliacao(array &$item): void {
        global $DB;
        $item['unidades'] = self::nomes(
            $item['unidadecurricularids'],
            $DB->get_records_menu(unidades::TABELA_UNIDADE, null, '', 'id, name')
        );
        $item['tipos'] = self::nomes(
            $item['avaliacaotipoids'],
            $DB->get_records_menu(self::TABELA_AVALIACAO_TIPO, null, '', 'id, name')
        );
        $item['quizzes'] = self::quizzes_por_ids($item['quizids']);
    }

    /**
     * Nomes dos quizzes ("curso · quiz"), como a tela os apresenta.
     *
     * @param int[] $ids
     * @return string[]
     */
    private static function quizzes_por_ids(array $ids): array {
        global $DB;
        if (!$ids || !$DB->get_manager()->table_exists('quiz')) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'qiz');
        $sql = "SELECT q.id, q.name, c.fullname
                  FROM {quiz} q
                  JOIN {course} c ON c.id = q.course
                 WHERE q.id $insql";
        $registros = $DB->get_records_sql($sql, $params);
        $saida = [];
        foreach ($ids as $id) {
            if (isset($registros[$id])) {
                $saida[] = $registros[$id]->fullname . ' · ' . $registros[$id]->name;
            }
        }
        return $saida;
    }

    /**
     * Tira das listas de pré-requisitos as unidades que deixaram de estar vinculadas.
     *
     * @param int[] $unidadeids
     * @param int $userid
     */
    private static function limpar_prerequisitos_removidos(array $unidadeids, int $userid): void {
        global $DB;
        $unidadeids = array_values(array_unique(array_map('intval', $unidadeids)));
        if (!$unidadeids) {
            return;
        }
        foreach ($DB->get_records(self::TABELA_VINCULO, null, 'id', 'id, prerequisitoids') as $vinculo) {
            $ids = self::ids_array($vinculo->prerequisitoids);
            $novos = array_values(array_filter($ids, static fn(int $id): bool => !in_array($id, $unidadeids, true)));
            if (count($novos) === count($ids)) {
                continue;
            }
            $DB->update_record(self::TABELA_VINCULO, (object) [
                'id' => (int) $vinculo->id,
                'prerequisitoids' => json_encode($novos),
                'timemodified' => time(),
                'usermodified' => $userid,
            ]);
        }
    }

    /**
     * Nomes das referências de um vínculo, em uma consulta por tabela.
     *
     * @return array
     */
    private static function mapas_do_vinculo(): array {
        global $DB;
        return [
            'curriculos' => $DB->get_records_menu(self::TABELA_CURRICULO, null, '', 'id, name'),
            'unidades' => $DB->get_records_menu(unidades::TABELA_UNIDADE, null, '', 'id, name'),
            'modulos' => $DB->get_records_menu(self::TABELA_MODULO, null, '', 'id, name'),
            'periodos' => $DB->get_records_menu(self::TABELA_PERIODO, null, '', 'id, name'),
            'cursos' => self::nomes_cursos(),
        ];
    }

    /**
     * Formato público de um vínculo, com os nomes das referências.
     *
     * @param \stdClass $registro
     * @param array $mapas nomes já carregados (evita consulta por linha)
     * @return array
     */
    private static function formatar_vinculo(\stdClass $registro, array $mapas): array {
        $courseids = self::ids_array($registro->courseids);
        $prerequisitoids = self::ids_array($registro->prerequisitoids ?? null);
        return [
            'id' => (int) $registro->id,
            'entidade' => self::VINCULO,
            'curriculoid' => (int) $registro->curriculoid,
            'curriculonome' => (string) ($mapas['curriculos'][(int) $registro->curriculoid] ?? ''),
            'unidadecurricularid' => (int) $registro->unidadecurricularid,
            'unidadecurricularnome' => (string) ($mapas['unidades'][(int) $registro->unidadecurricularid] ?? ''),
            'cargahoraria' => (int) $registro->cargahoraria,
            'modulotipoid' => (int) $registro->modulotipoid,
            'modulonome' => (string) ($mapas['modulos'][(int) $registro->modulotipoid] ?? ''),
            'periodotipoid' => (int) $registro->periodotipoid,
            'periodonome' => (string) ($mapas['periodos'][(int) $registro->periodotipoid] ?? ''),
            'courseids' => $courseids,
            'cursos' => self::nomes($courseids, $mapas['cursos']),
            'prerequisitoids' => $prerequisitoids,
            'prerequisitos' => self::nomes($prerequisitoids, $mapas['unidades']),
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
        ];
    }

    /**
     * Formato público de um item do currículo.
     *
     * @param \stdClass $registro
     * @param string $campo modulo|periodo|curriculo|avaliacao_tipo|avaliacao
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
        if ($campo === self::CURRICULO) {
            $saida['datainicio'] = (int) ($registro->datainicio ?? 0);
        }
        if ($campo === self::AVALIACAO) {
            $saida['unidadecurricularids'] = self::ids_array($registro->unidadecurricularids);
            $saida['unidades'] = [];
            $saida['avaliacaotipoids'] = self::ids_array($registro->avaliacaotipoids);
            $saida['tipos'] = [];
            $saida['quizids'] = self::ids_array($registro->quizids);
            $saida['quizzes'] = [];
        }
        return $saida;
    }

    /**
     * Grava name/description validando nome e código.
     *
     * O código nunca vem do cliente: na criação é o próximo prefixo + 4 dígitos
     * e, na edição, o código já gravado é preservado (AGENTS.md §6).
     *
     * @param string $tabela
     * @param array $dados name, description, id
     * @param string $campo
     * @param int $userid
     * @param array $extras campos adicionais
     * @return int
     */
    private static function salvar_registro(string $tabela, array $dados, string $campo, int $userid, array $extras = []): int {
        global $DB;
        $nome = trim((string) ($dados['name'] ?? ''));
        if ($nome === '') {
            throw new \moodle_exception('erro_nome_obrigatorio', 'local_gestaoacademica');
        }
        $id = (int) ($dados['id'] ?? 0);
        if ($id > 0 && !$DB->record_exists($tabela, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $codigo = $id > 0
            ? (string) $DB->get_field($tabela, 'code', ['id' => $id], MUST_EXIST)
            : self::proximo_codigo($campo);
        $duplicado = $DB->get_record($tabela, ['code' => $codigo], 'id');
        if ($duplicado && (int) $duplicado->id !== $id) {
            throw new \moodle_exception('erro_codigo_duplicado', 'local_gestaoacademica');
        }

        $registro = (object) [
            'name' => \core_text::substr($nome, 0, 255),
            'code' => \core_text::substr($codigo, 0, 32),
            'description' => (string) ($dados['description'] ?? ''),
            'timemodified' => time(),
            'usermodified' => $userid,
        ];
        foreach ($extras as $chave => $valor) {
            $registro->{$chave} = $valor;
        }
        if ($id > 0) {
            $registro->id = $id;
            $DB->update_record($tabela, $registro);
            return $id;
        }
        $registro->timecreated = time();
        return (int) $DB->insert_record($tabela, $registro);
    }

    /**
     * Um tipo de avaliação está em uso por alguma avaliação?
     *
     * @param int $tipoid
     * @return bool
     */
    private static function tipo_avaliacao_em_uso(int $tipoid): bool {
        global $DB;
        foreach ($DB->get_records(self::TABELA_AVALIACAO, null, 'id', 'id, avaliacaotipoids') as $avaliacao) {
            if (in_array($tipoid, self::ids_array($avaliacao->avaliacaotipoids), true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Todos os cursos do Moodle por id, para os nomes dos vínculos.
     *
     * @return array id => nome
     */
    private static function nomes_cursos(): array {
        global $DB;
        // Cache por requisição: listar vínculos não pode consultar os cursos por linha.
        static $nomes = null;
        if ($nomes === null) {
            $nomes = [];
            foreach ($DB->get_records_select('course', 'id > 1', null, '', 'id, fullname') as $curso) {
                $nomes[(int) $curso->id] = (string) $curso->fullname;
            }
        }
        return $nomes;
    }

    /**
     * Valida uma lista de unidades curriculares existentes.
     *
     * @param int[] $ids
     * @param string $erro string de erro para id inexistente
     */
    private static function validar_unidades(array $ids, string $erro): void {
        if (!$ids) {
            return;
        }
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'ucr');
        $validos = array_map('intval', $DB->get_fieldset_select(unidades::TABELA_UNIDADE, 'id', "id $insql", $params));
        if (count($validos) !== count(array_unique($ids))) {
            throw new \moodle_exception($erro, 'local_gestaoacademica');
        }
    }

    /**
     * Valida uma lista de ids contra uma tabela existente.
     *
     * @param int[] $ids
     * @param string $tabela
     * @param string $erro string de erro para id inexistente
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
     * Nomes na ordem dos ids gravados.
     *
     * @param int[] $ids
     * @param array $nomes id => nome
     * @return string[]
     */
    private static function nomes(array $ids, array $nomes): array {
        return array_values(array_filter(array_map(
            static fn(int $id): ?string => $nomes[$id] ?? null,
            $ids
        )));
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

    /**
     * Converte a data de início (aaaa-mm-dd ou dd/mm/aaaa) em timestamp.
     *
     * A data é obrigatória no currículo: sem ela a gravação é recusada.
     *
     * @param string $data
     * @return int
     */
    private static function data_timestamp(string $data): int {
        $texto = trim($data);
        if ($texto === '') {
            throw new \moodle_exception('erro_curriculo_data_obrigatoria', 'local_gestaoacademica');
        }
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $texto, $m) && !preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $texto, $m)) {
            throw new \moodle_exception('erro_data_invalida', 'local_gestaoacademica');
        }
        [$ano, $mes, $dia] = strlen($m[1]) === 4 ? [(int) $m[1], (int) $m[2], (int) $m[3]] : [(int) $m[3], (int) $m[2], (int) $m[1]];
        if (!checkdate($mes, $dia, $ano)) {
            throw new \moodle_exception('erro_data_invalida', 'local_gestaoacademica');
        }
        return make_timestamp($ano, $mes, $dia);
    }

    /**
     * Tabela do campo informado.
     *
     * @param string $campo
     * @return string
     */
    private static function tabela(string $campo): string {
        return match ($campo) {
            self::MODULO => self::TABELA_MODULO,
            self::PERIODO => self::TABELA_PERIODO,
            self::CURRICULO => self::TABELA_CURRICULO,
            self::VINCULO => self::TABELA_VINCULO,
            self::AVALIACAO_TIPO => self::TABELA_AVALIACAO_TIPO,
            self::AVALIACAO => self::TABELA_AVALIACAO,
            default => throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica'),
        };
    }

    /**
     * Prefixo do código automático do campo informado.
     *
     * @param string $campo
     * @return string
     */
    private static function prefixo(string $campo): string {
        return match ($campo) {
            self::MODULO => self::PREFIXO_MODULO,
            self::PERIODO => self::PREFIXO_PERIODO,
            self::CURRICULO => self::PREFIXO_CURRICULO,
            self::AVALIACAO_TIPO => self::PREFIXO_AVALIACAO_TIPO,
            self::AVALIACAO => self::PREFIXO_AVALIACAO,
            default => throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica'),
        };
    }
}
