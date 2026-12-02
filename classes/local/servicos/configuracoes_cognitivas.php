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
 * Porta de escrita da configuração cognitiva (Configuração_cognitiva_).
 *
 * Fase 2 do modelo de perfis por função cognitiva (AGENTS.md §16): cada
 * configuração é um **arquétipo** de perfil — um núcleo de funções cognitivas
 * inter-relacionadas, cada uma com um **peso** —, como "Analítico-lógico" ou
 * "Estratégico-planejador". O nome evita colidir com o relatório "Perfil
 * cognitivo" e com o cadastro "Perfil por competências".
 *
 * A compatibilidade de cada discente com as configurações é a fase 3 (sobre o
 * mapa das funções na régua da TRI); aqui é só o cadastro. Os arquétipos são
 * hipotéticos e precisam de validação: o cadastro não atribui perfil a ninguém.
 *
 * - **Título** (o código, editável), **sigla** e **descrição** opcionais e
 *   **arquivado**, como os demais cadastros simples.
 * - **Funções** (`funcoes`, JSON `[{funcaoid, peso}]`): ao menos
 *   `MIN_FUNCOES`, sem repetir, com peso maior que zero e até `comum::PESO_MAXIMO`,
 *   em até duas casas. A função **arquivada** não entra numa configuração nova:
 *   só fica na que já a tinha (a mesma regra do classificador de itens).
 * - Excluir uma função cognitiva a retira das configurações
 *   ({@see remover_funcao()}, chamado por `competencias::excluir()`).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class configuracoes_cognitivas {
    /** Tabela da configuração cognitiva. */
    public const TABELA = 'local_gestaoacademica_configuracao_cognitiva';
    /** Prefixo do código automático (Configuração_cognitiva_ + 4 números). */
    public const PREFIXO = 'Perfil_cognitivo_';
    /** Funções mínimas de uma configuração: um arquétipo é um núcleo de funções. */
    public const MIN_FUNCOES = 2;

    /**
     * Próximo código automático: Configuração_cognitiva_ + 4 dígitos crescentes.
     *
     * @return string
     */
    public static function proximo_codigo(): string {
        return comum::proximo_codigo(self::TABELA, self::PREFIXO);
    }

    /**
     * Configurações cadastradas, na ordem do Título, com as funções resolvidas.
     *
     * @return array
     */
    public static function listar(): array {
        global $DB;
        $registros = $DB->get_records(self::TABELA, null, 'title ASC, id ASC');
        $catalogo = self::catalogo_funcoes();
        return array_values(array_map(static fn(\stdClass $r): array => self::formatar($r, $catalogo), $registros));
    }

    /**
     * Detalhe somente leitura da configuração.
     *
     * @param int $id
     * @return array
     */
    public static function detalhar(int $id): array {
        global $DB;
        if ($id <= 0) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        return self::formatar($DB->get_record(self::TABELA, ['id' => $id], '*', MUST_EXIST), self::catalogo_funcoes());
    }

    /**
     * Grava a configuração (cadastro novo ou edição).
     *
     * O código nasce com `Configuração_cognitiva_` + 4 números e é editável (§6):
     * em branco, o cadastro novo recebe o próximo número e a edição mantém o
     * gravado. Sem a chave `funcoes` no envio, a edição preserva as funções.
     *
     * @param array $dados id, title, sigla, description, funcoes, arquivado
     * @param int $userid
     * @return int
     */
    public static function salvar(array $dados, int $userid): int {
        global $DB;
        $id = (int) ($dados['id'] ?? 0);
        $codigo = trim((string) ($dados['title'] ?? ''));
        if ($codigo === '') {
            $codigo = $id > 0
                ? (string) $DB->get_field(self::TABELA, 'title', ['id' => $id], MUST_EXIST)
                : self::proximo_codigo();
        }
        $dados['title'] = $codigo;
        $extras = [];
        if (array_key_exists('description', $dados)) {
            $extras['description'] = trim((string) $dados['description']);
        }
        if (array_key_exists('funcoes', $dados) || $id === 0) {
            $anteriores = $id > 0 ? array_column(self::decodificar(
                (string) $DB->get_field(self::TABELA, 'funcoes', ['id' => $id], MUST_EXIST)), 'funcaoid') : [];
            $extras['funcoes'] = json_encode(self::normalizar_funcoes($dados['funcoes'] ?? [], $anteriores));
        }
        $opcoes = [
            'sigla' => true,
            // O Título é o rótulo (§6): o nome gravado acompanha o código.
            'nome_do_codigo' => true,
            'codigo_do_cliente_na_edicao' => true,
            'extras' => $extras,
        ];
        return comum::salvar_cadastro(self::TABELA, $dados, $userid, '', $opcoes);
    }

    /**
     * Exclui a configuração. Nenhum outro cadastro a cita: sem cascata.
     *
     * @param int $id
     * @param int $userid quem excluiu
     */
    public static function excluir(int $id, int $userid): void {
        global $DB;
        if ($id <= 0 || !$DB->record_exists(self::TABELA, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $DB->delete_records(self::TABELA, ['id' => $id]);
    }

    /**
     * Retira uma função cognitiva excluída de todas as configurações.
     *
     * Chamado dentro da transação de `competencias::excluir()`: sem isso a
     * configuração guardaria um id órfão.
     *
     * @param int $funcaoid
     */
    public static function remover_funcao(int $funcaoid): void {
        comum::remover_da_lista_pesos(self::TABELA, 'funcoes', 'funcaoid', $funcaoid);
    }

    /**
     * Valida e normaliza a lista de funções com pesos.
     *
     * A regra é a de `comum::normalizar_pesos()` (§16): peso vazio vale 1,
     * aceita vírgula decimal, exige o mínimo de funções, recusa repetição,
     * peso fora da faixa e função inexistente; a arquivada só fica na
     * configuração que já a tinha.
     *
     * @param mixed $funcoes
     * @param int[] $anteriores funções já gravadas na configuração (a arquivada pode ficar)
     * @return array lista de ['funcaoid' => int, 'peso' => float]
     */
    public static function normalizar_funcoes($funcoes, array $anteriores = []): array {
        return comum::normalizar_pesos($funcoes, $anteriores, 'funcaoid', competencias::TABELA_FUNCAO_COGNITIVA,
            self::MIN_FUNCOES, [
                'lista' => 'erro_configuracao_cognitiva_funcoes',
                'invalida' => 'erro_configuracao_cognitiva_funcao_invalida',
                'repetida' => 'erro_configuracao_cognitiva_funcao_repetida',
                'peso' => 'erro_configuracao_cognitiva_peso',
                'arquivada' => 'erro_configuracao_cognitiva_funcao_arquivada',
            ]);
    }

    /**
     * Lê o JSON gravado das funções.
     *
     * @param string $json
     * @return array lista de ['funcaoid' => int, 'peso' => float]
     */
    public static function decodificar(string $json): array {
        return comum::decodificar_pesos($json, 'funcaoid');
    }

    /**
     * Funções cognitivas por id (Título, sigla e arquivado), numa consulta só.
     *
     * @return array<int, \stdClass>
     */
    private static function catalogo_funcoes(): array {
        global $DB;
        return $DB->get_records(competencias::TABELA_FUNCAO_COGNITIVA, null, '', 'id, title, sigla, arquivado');
    }

    /**
     * Registro no formato que a tela consome, com as funções resolvidas e a parte
     * de cada peso no total (o percentual que a função representa no arquétipo).
     *
     * @param \stdClass $registro
     * @param array<int, \stdClass> $catalogo
     * @return array
     */
    private static function formatar(\stdClass $registro, array $catalogo): array {
        $funcoes = self::decodificar((string) ($registro->funcoes ?? ''));
        $total = array_sum(array_column($funcoes, 'peso'));
        $itens = [];
        foreach ($funcoes as $funcao) {
            $cadastro = $catalogo[$funcao['funcaoid']] ?? null;
            $itens[] = [
                'funcaoid' => $funcao['funcaoid'],
                'peso' => $funcao['peso'],
                'percentual' => $total > 0 ? round(100 * $funcao['peso'] / $total, 1) : 0.0,
                'title' => $cadastro ? (string) $cadastro->title : '',
                'sigla' => $cadastro ? (string) ($cadastro->sigla ?? '') : '',
                'arquivado' => $cadastro ? !empty($cadastro->arquivado) : false,
            ];
        }
        return [
            'id' => (int) $registro->id,
            'name' => (string) $registro->title,
            'title' => (string) $registro->title,
            'sigla' => (string) ($registro->sigla ?? ''),
            'description' => (string) ($registro->description ?? ''),
            'funcoes' => $itens,
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
            'arquivado' => !empty($registro->arquivado),
        ];
    }
}
