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
 * Porta de escrita do currículo (AGENTS.md §16).
 *
 * O tipo (TUCR) é cadastrado primeiro; a unidade curricular (UCLR) escolhe um
 * tipo; a ementa (EMTA) escolhe várias unidades; o tipo de conteúdo de
 * aprendizagem (TCAP) classifica o nível seguinte; e o conteúdo de aprendizagem
 * (ELCR) escolhe várias ementas, competências e tipos de conteúdo. Os códigos
 * são gerados pelo servidor e chegam à tela como campo somente leitura
 * (AGENTS.md §6).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class unidades {
    /** Tabela de tipos de unidade curricular. */
    public const TABELA_TIPO = 'local_gestaoacademica_unidade_curricular_tipo';
    /** Tabela de unidades curriculares. */
    public const TABELA_UNIDADE = 'local_gestaoacademica_unidade_curricular';
    /** Tabela de ementas. */
    public const TABELA_EMENTA = 'local_gestaoacademica_unidade_curricular_ementa';
    /** Tabela de conteúdos de aprendizagem. */
    public const TABELA_ELEMENTO = 'local_gestaoacademica_unidade_curricular_elemento';
    /** Tabela de tipos de conteúdo de aprendizagem. */
    public const TABELA_TIPO_CONTEUDO = 'local_gestaoacademica_conteudo_aprendizagem_tipo';

    /** Prefixo do código automático do tipo. */
    public const PREFIXO_TIPO = 'TUCR';
    /** Prefixo do código automático da unidade curricular. */
    public const PREFIXO_UNIDADE = 'UCLR';
    /** Prefixo do código automático da ementa. */
    public const PREFIXO_EMENTA = 'EMTA';
    /** Prefixo do código automático do conteúdo de aprendizagem. */
    public const PREFIXO_ELEMENTO = 'ELCR';
    /** Prefixo do código automático do tipo de conteúdo de aprendizagem. */
    public const PREFIXO_TIPO_CONTEUDO = 'TCAP';

    /** Etapa do tipo de unidade curricular. */
    public const TIPO = 'tipo_uc';
    /** Etapa da unidade curricular. */
    public const UNIDADE = 'unidade';
    /** Etapa da ementa. */
    public const EMENTA = 'ementa';
    /** Etapa do conteúdo de aprendizagem. */
    public const ELEMENTO = 'elemento';
    /** Etapa do tipo de conteúdo de aprendizagem. */
    public const TIPO_CONTEUDO = 'tipo_conteudo';

    /**
     * Próximo código automático: prefixo + 4 dígitos crescentes.
     *
     * @param string $campo tipo_uc|unidade|ementa|elemento|tipo_conteudo
     * @return string
     */
    public static function proximo_codigo(string $campo): string {
        return comum::proximo_codigo(self::tabela($campo), self::prefixo($campo));
    }

    /**
     * Tipos de unidade curricular cadastrados, na ordem do nome.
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
     * Tipos de conteúdo de aprendizagem cadastrados, na ordem do nome.
     *
     * @return array
     */
    public static function listar_tipos_conteudo(): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(self::TABELA_TIPO_CONTEUDO, null, 'name ASC, id ASC') as $registro) {
            $saida[] = self::formatar($registro, self::TIPO_CONTEUDO);
        }
        return $saida;
    }

    /**
     * Unidades curriculares cadastradas, com o nome do tipo escolhido.
     *
     * @return array
     */
    public static function listar_unidades(): array {
        global $DB;
        $tipos = $DB->get_records_menu(self::TABELA_TIPO, null, '', 'id, name');
        $saida = [];
        foreach ($DB->get_records(self::TABELA_UNIDADE, null, 'name ASC, id ASC') as $registro) {
            $item = self::formatar($registro, self::UNIDADE);
            $item['tiponome'] = (string) ($tipos[(int) $registro->tipoid] ?? '');
            $saida[] = $item;
        }
        return $saida;
    }

    /**
     * Ementas cadastradas, com as unidades curriculares e os elementos que as usam.
     *
     * @return array
     */
    public static function listar_ementas(): array {
        global $DB;
        $unidades = $DB->get_records_menu(self::TABELA_UNIDADE, null, '', 'id, name');
        $elementos = self::elementos_por_ementa();
        $saida = [];
        foreach ($DB->get_records(self::TABELA_EMENTA, null, 'name ASC, id ASC') as $registro) {
            $item = self::formatar($registro, self::EMENTA);
            $item['unidades'] = self::nomes($item['unidadecurricularids'], $unidades);
            $vinculos = $elementos[(int) $registro->id] ?? [];
            $item['elementosids'] = array_column($vinculos, 'id');
            $item['elementos'] = array_column($vinculos, 'name');
            $saida[] = $item;
        }
        return $saida;
    }

    /**
     * Conteúdos de aprendizagem cadastrados, com ementas, unidades, competências
     * e tipos de conteúdo.
     *
     * @return array
     */
    public static function listar_elementos(): array {
        global $DB;
        $ementas = $DB->get_records_menu(self::TABELA_EMENTA, null, '', 'id, name');
        $unidades = $DB->get_records_menu(self::TABELA_UNIDADE, null, '', 'id, name');
        $competencias = $DB->get_records_menu(competencias::TABELA_COMPETENCIA, null, '', 'id, name');
        $tiposconteudo = $DB->get_records_menu(self::TABELA_TIPO_CONTEUDO, null, '', 'id, name');
        $unidadesDaEmenta = self::unidades_por_ementa();
        $saida = [];
        foreach ($DB->get_records(self::TABELA_ELEMENTO, null, 'name ASC, id ASC') as $registro) {
            $item = self::formatar($registro, self::ELEMENTO);
            $item['ementas'] = self::nomes($item['ementaids'], $ementas);
            $item['unidadecurricularids'] = self::ids_das_ementas($item['ementaids'], $unidadesDaEmenta);
            $item['unidades'] = self::nomes($item['unidadecurricularids'], $unidades);
            $item['competencias'] = self::nomes($item['competenciaids'], $competencias);
            $item['tiposconteudo'] = self::nomes($item['tipoconteudoids'], $tiposconteudo);
            $saida[] = $item;
        }
        return $saida;
    }

    /**
     * Tipo, unidade, ementa, tipo de conteúdo ou elemento pelo id, para o detalhe.
     *
     * @param string $campo tipo_uc|unidade|ementa|elemento|tipo_conteudo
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
        if ($campo === self::UNIDADE) {
            $saida['tiponome'] = (string) $DB->get_field(self::TABELA_TIPO, 'name', ['id' => $registro->tipoid], IGNORE_MISSING);
        }
        if ($campo === self::EMENTA) {
            $unidades = $DB->get_records_menu(self::TABELA_UNIDADE, null, '', 'id, name');
            $saida['unidades'] = self::nomes($saida['unidadecurricularids'], $unidades);
            $vinculos = self::elementos_por_ementa()[$id] ?? [];
            $saida['elementosids'] = array_column($vinculos, 'id');
            $saida['elementos'] = array_column($vinculos, 'name');
        }
        if ($campo === self::ELEMENTO) {
            $ementas = $DB->get_records_menu(self::TABELA_EMENTA, null, '', 'id, name');
            $unidades = $DB->get_records_menu(self::TABELA_UNIDADE, null, '', 'id, name');
            $competencias = $DB->get_records_menu(competencias::TABELA_COMPETENCIA, null, '', 'id, name');
            $tiposconteudo = $DB->get_records_menu(self::TABELA_TIPO_CONTEUDO, null, '', 'id, name');
            $saida['ementas'] = self::nomes($saida['ementaids'], $ementas);
            $saida['unidadecurricularids'] = self::ids_das_ementas($saida['ementaids'], self::unidades_por_ementa());
            $saida['unidades'] = self::nomes($saida['unidadecurricularids'], $unidades);
            $saida['competencias'] = self::nomes($saida['competenciaids'], $competencias);
            $saida['tiposconteudo'] = self::nomes($saida['tipoconteudoids'], $tiposconteudo);
        }
        return $saida;
    }

    /**
     * Valida e grava um tipo de unidade curricular.
     *
     * @param array $dados name, description, id
     * @param int $userid
     * @return int
     */
    public static function salvar_tipo(array $dados, int $userid): int {
        return self::salvar_registro(self::TABELA_TIPO, $dados, $userid);
    }

    /**
     * Valida e grava um tipo de conteúdo de aprendizagem (TCAP).
     *
     * @param array $dados name, description, id
     * @param int $userid
     * @return int
     */
    public static function salvar_tipo_conteudo(array $dados, int $userid): int {
        return self::salvar_registro(self::TABELA_TIPO_CONTEUDO, $dados, $userid);
    }

    /**
     * Valida e grava uma unidade curricular ligada a um tipo existente.
     *
     * @param array $dados name, description, tipoid, id
     * @param int $userid
     * @return int
     */
    public static function salvar_unidade(array $dados, int $userid): int {
        global $DB;
        $tipoid = (int) ($dados['tipoid'] ?? 0);
        if ($tipoid <= 0) {
            throw new \moodle_exception('erro_uc_tipo_obrigatorio', 'local_gestaoacademica');
        }
        if (!$DB->record_exists(self::TABELA_TIPO, ['id' => $tipoid])) {
            throw new \moodle_exception('erro_uc_tipo_invalido', 'local_gestaoacademica');
        }
        return self::salvar_registro(self::TABELA_UNIDADE, $dados, $userid, ['tipoid' => $tipoid]);
    }

    /**
     * Valida e grava uma ementa, com as unidades curriculares em JSON.
     *
     * @param array $dados name, description, unidadecurricularids, id
     * @param int $userid
     * @return int
     */
    public static function salvar_ementa(array $dados, int $userid): int {
        $ids = comum::ids_array($dados['unidadecurricularids'] ?? []);
        if (!$ids) {
            throw new \moodle_exception('erro_ementa_unidade_obrigatoria', 'local_gestaoacademica');
        }
        comum::validar_ids($ids, self::TABELA_UNIDADE, 'erro_ementa_unidade_invalida');
        return self::salvar_registro(self::TABELA_EMENTA, $dados, $userid, [
            'unidadecurricularids' => json_encode($ids),
        ]);
    }

    /**
     * Valida e grava um conteúdo de aprendizagem, com ementas, competências e
     * tipos de conteúdo em JSON.
     *
     * As competências são **opcionais**: o plano de aprendizagem em ODT declara
     * conteúdos sem competência relacionada, e a importação precisa gravar o
     * conteúdo exatamente como está no documento. A ementa e o tipo de conteúdo
     * continuam obrigatórios.
     *
     * @param array $dados name, description, ementaids, competenciaids, tipoconteudoids, id
     * @param int $userid
     * @return int
     */
    public static function salvar_elemento(array $dados, int $userid): int {
        $ementaids = comum::ids_array($dados['ementaids'] ?? []);
        $competenciaids = comum::ids_array($dados['competenciaids'] ?? []);
        $tipoconteudoids = comum::ids_array($dados['tipoconteudoids'] ?? []);
        if (!$ementaids) {
            throw new \moodle_exception('erro_elemento_ementa_obrigatoria', 'local_gestaoacademica');
        }
        if (!$tipoconteudoids) {
            throw new \moodle_exception('erro_elemento_tipo_conteudo_obrigatorio', 'local_gestaoacademica');
        }
        comum::validar_ids($ementaids, self::TABELA_EMENTA, 'erro_elemento_ementa_invalida');
        comum::validar_ids($competenciaids, competencias::TABELA_COMPETENCIA, 'erro_elemento_competencia_invalida');
        comum::validar_ids($tipoconteudoids, self::TABELA_TIPO_CONTEUDO, 'erro_elemento_tipo_conteudo_invalido');
        return self::salvar_registro(self::TABELA_ELEMENTO, $dados, $userid, [
            'ementaids' => json_encode($ementaids),
            'competenciaids' => json_encode($competenciaids),
            'tipoconteudoids' => json_encode($tipoconteudoids),
        ]);
    }

    /**
     * Exclui um item do currículo, limpando as referências em cascata.
     *
     * @param string $campo tipo_uc|unidade|ementa|elemento|tipo_conteudo
     * @param int $id
     * @param int $userid quem excluiu
     */
    public static function excluir(string $campo, int $id, int $userid): void {
        global $DB;
        $tabela = self::tabela($campo);
        if ($id <= 0 || !$DB->record_exists($tabela, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        if ($campo === self::TIPO) {
            if ($DB->record_exists(self::TABELA_UNIDADE, ['tipoid' => $id])) {
                throw new \moodle_exception('erro_uc_tipo_em_uso', 'local_gestaoacademica');
            }
            $DB->delete_records($tabela, ['id' => $id]);
            return;
        }
        if ($campo === self::TIPO_CONTEUDO) {
            if (self::tipo_conteudo_em_uso($id)) {
                throw new \moodle_exception('erro_tipo_conteudo_em_uso', 'local_gestaoacademica');
            }
            $DB->delete_records($tabela, ['id' => $id]);
            return;
        }
        if ($campo === self::ELEMENTO) {
            // O classificador de itens avaliativos (Corpo docente) relaciona o
            // conteúdo às questões: sem esta limpeza a questão guardaria um id órfão.
            $transacao = $DB->start_delegated_transaction();
            try {
                classificador::remover_relacao(classificador::CONTEUDO, $id);
                $DB->delete_records($tabela, ['id' => $id]);
                $transacao->allow_commit();
            } catch (\Throwable $e) {
                $transacao->rollback($e);
                throw $e;
            }
            return;
        }
        // Moodle não tem $DB->transaction(): abre a transação delegada e fecha no fim.
        $transacao = $DB->start_delegated_transaction();
        try {
            if ($campo === self::UNIDADE) {
                self::remover_da_ementa($id, $userid);
                // O currículo da gestão pedagógica aponta para a mesma unidade:
                // sem esta limpeza sobram vínculos e pré-requisitos órfãos (§16).
                curriculos::remover_unidade($id, $userid);
            } else {
                self::remover_da_elemento($id, $userid);
            }
            $DB->delete_records($tabela, ['id' => $id]);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
    }

    /**
     * Remove uma competência da lista JSON dos conteúdos de aprendizagem.
     *
     * Chamado por `competencias::excluir()` para não deixar referência órfã.
     *
     * @param int $competenciaid
     * @param int $userid
     */
    public static function remover_competencia(int $competenciaid, int $userid): void {
        comum::remover_id_json(self::TABELA_ELEMENTO, 'competenciaids', $competenciaid, $userid);
    }

    /**
     * Grava name/description validando nome e referência.
     *
     * O código nunca vem do cliente: na criação é o próximo prefixo + 4
     * dígitos e, na edição, o código já gravado é preservado.
     *
     * @param string $tabela
     * @param array $dados name, description, id
     * @param int $userid
     * @param array $extras campos adicionais
     * @return int
     */
    private static function salvar_registro(string $tabela, array $dados, int $userid, array $extras = []): int {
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
            : self::proximo_codigo(self::campo_da_tabela($tabela));
        comum::garantir_codigo_unico($tabela, $codigo, $id);

        $registro = (object) [
            'name' => \core_text::substr($nome, 0, 255),
            'code' => \core_text::substr($codigo, 0, 32),
            'description' => (string) ($dados['description'] ?? ''),
            'timemodified' => time(),
            'usermodified' => $userid,
        ];
        foreach ($extras as $campo => $valor) {
            $registro->{$campo} = $valor;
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
     * Ids das unidades curriculares de cada ementa.
     *
     * @return array<int, int[]> id da ementa => ids das unidades
     */
    private static function unidades_por_ementa(): array {
        global $DB;
        $mapa = [];
        foreach ($DB->get_records(self::TABELA_EMENTA, null, 'id ASC', 'id, unidadecurricularids') as $ementa) {
            $mapa[(int) $ementa->id] = comum::ids_array($ementa->unidadecurricularids);
        }
        return $mapa;
    }

    /**
     * Unidades curriculares das ementas de um elemento, sem repetição e na ordem.
     *
     * @param int[] $ementaids
     * @param array<int, int[]> $mapa id da ementa => ids das unidades
     * @return int[]
     */
    private static function ids_das_ementas(array $ementaids, array $mapa): array {
        $ids = [];
        foreach ($ementaids as $ementaid) {
            foreach ($mapa[$ementaid] ?? [] as $unidadeid) {
                $ids[$unidadeid] = $unidadeid;
            }
        }
        return array_values($ids);
    }

    /**
     * Conteúdos de aprendizagem agrupados pelo id da ementa escolhida.
     *
     * O vínculo fica no JSON do elemento; percorrer a tabela é o que mostra, no
     * detalhe da ementa, quem a utiliza e permite abrir cada elemento
     * (AGENTS.md §16).
     *
     * @return array<int, array<int, array{id: int, name: string}>> id da ementa => elementos
     */
    private static function elementos_por_ementa(): array {
        global $DB;
        $mapa = [];
        foreach ($DB->get_records(self::TABELA_ELEMENTO, null, 'name ASC, id ASC') as $elemento) {
            foreach (comum::ids_array($elemento->ementaids) as $ementaid) {
                $mapa[$ementaid][] = ['id' => (int) $elemento->id, 'name' => (string) $elemento->name];
            }
        }
        return $mapa;
    }

    /**
     * Remove uma unidade curricular da lista JSON das ementas que a usavam.
     *
     * @param int $unidadeid
     * @param int $userid
     */
    private static function remover_da_ementa(int $unidadeid, int $userid): void {
        comum::remover_id_json(self::TABELA_EMENTA, 'unidadecurricularids', $unidadeid, $userid);
    }

    /**
     * Remove uma ementa da lista JSON dos conteúdos de aprendizagem que a usavam.
     *
     * @param int $ementaid
     * @param int $userid
     */
    private static function remover_da_elemento(int $ementaid, int $userid): void {
        comum::remover_id_json(self::TABELA_ELEMENTO, 'ementaids', $ementaid, $userid);
    }

    /**
     * Formato público de um item do currículo.
     *
     * @param \stdClass $registro
     * @param string $campo tipo_uc|unidade|ementa|elemento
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
        if ($campo === self::UNIDADE) {
            $saida['tipoid'] = (int) $registro->tipoid;
            $saida['tiponome'] = '';
        }
        if ($campo === self::EMENTA) {
            $saida['unidadecurricularids'] = comum::ids_array($registro->unidadecurricularids);
            $saida['unidades'] = [];
            $saida['elementosids'] = [];
            $saida['elementos'] = [];
        }
        if ($campo === self::ELEMENTO) {
            $saida['ementaids'] = comum::ids_array($registro->ementaids);
            $saida['ementas'] = [];
            $saida['unidadecurricularids'] = [];
            $saida['unidades'] = [];
            $saida['competenciaids'] = comum::ids_array($registro->competenciaids);
            $saida['competencias'] = [];
            // Conteúdos anteriores a esta coluna não têm tipo gravado.
            $saida['tipoconteudoids'] = comum::ids_array($registro->tipoconteudoids ?? '[]');
            $saida['tiposconteudo'] = [];
        }
        return $saida;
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
     * Tabela do campo informado.
     *
     * @param string $campo tipo_uc|unidade|ementa|elemento|tipo_conteudo
     * @return string
     */
    private static function tabela(string $campo): string {
        if ($campo === self::TIPO) {
            return self::TABELA_TIPO;
        }
        if ($campo === self::UNIDADE) {
            return self::TABELA_UNIDADE;
        }
        if ($campo === self::EMENTA) {
            return self::TABELA_EMENTA;
        }
        if ($campo === self::ELEMENTO) {
            return self::TABELA_ELEMENTO;
        }
        if ($campo === self::TIPO_CONTEUDO) {
            return self::TABELA_TIPO_CONTEUDO;
        }
        throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica');
    }

    /**
     * Campo (tipo_uc|unidade|ementa|elemento|tipo_conteudo) da tabela informada.
     *
     * @param string $tabela
     * @return string
     */
    private static function campo_da_tabela(string $tabela): string {
        if ($tabela === self::TABELA_TIPO) {
            return self::TIPO;
        }
        if ($tabela === self::TABELA_UNIDADE) {
            return self::UNIDADE;
        }
        if ($tabela === self::TABELA_EMENTA) {
            return self::EMENTA;
        }
        return $tabela === self::TABELA_TIPO_CONTEUDO ? self::TIPO_CONTEUDO : self::ELEMENTO;
    }

    /**
     * Prefixo do código automático do campo informado.
     *
     * @param string $campo tipo_uc|unidade|ementa|elemento|tipo_conteudo
     * @return string
     */
    private static function prefixo(string $campo): string {
        if ($campo === self::TIPO) {
            return self::PREFIXO_TIPO;
        }
        if ($campo === self::UNIDADE) {
            return self::PREFIXO_UNIDADE;
        }
        if ($campo === self::EMENTA) {
            return self::PREFIXO_EMENTA;
        }
        if ($campo === self::ELEMENTO) {
            return self::PREFIXO_ELEMENTO;
        }
        if ($campo === self::TIPO_CONTEUDO) {
            return self::PREFIXO_TIPO_CONTEUDO;
        }
        throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica');
    }

    /**
     * Indica se algum conteúdo de aprendizagem usa o tipo informado.
     *
     * O vínculo fica em JSON na tabela do elemento: excluir o tipo em uso
     * deixaria o conteúdo com um id que não existe mais (§16).
     *
     * @param int $tipoid
     * @return bool
     */
    private static function tipo_conteudo_em_uso(int $tipoid): bool {
        global $DB;
        foreach ($DB->get_records(self::TABELA_ELEMENTO, null, 'id', 'id, tipoconteudoids') as $registro) {
            if (in_array($tipoid, comum::ids_array($registro->tipoconteudoids ?? '[]'), true)) {
                return true;
            }
        }
        return false;
    }
}
