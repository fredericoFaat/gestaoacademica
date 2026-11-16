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
 * O projeto (Projeto_ + 4 dígitos) guarda a identificação, a regra de
 * frequência e o currículo/perfil por competências que os vínculos do curso
 * herdam. O curso, as turmas e as especialidades continuam na tabela de vínculo
 * do curso (`cursos::TABELA_VINCULO`).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class projetos {
    /** Tabela dos projetos pedagógicos. */
    public const TABELA = 'local_gestaoacademica_projeto_pedagogico';

    /** Prefixo do código automático do projeto pedagógico. */
    public const PREFIXO = 'Projeto_';

    /** Etapa do projeto pedagógico. */
    public const PROJETO = 'projeto';

    /**
     * Próximo código automático: Projeto_ + 4 dígitos crescentes.
     *
     * @return string
     */
    public static function proximo_codigo(): string {
        return comum::proximo_codigo(self::TABELA, self::PREFIXO);
    }

    /**
     * Projetos pedagógicos cadastrados.
     *
     * @return array
     */
    public static function listar(): array {
        global $DB;
        $curriculos = self::opcoes(curriculos::TABELA_CURRICULO);
        $perfis = self::opcoes(competencias::TABELA_PERFIL);
        $avaliacaotipos = self::opcoes(curriculos::TABELA_AVALIACAO_TIPO);
        $saida = [];
        foreach ($DB->get_records(self::TABELA, null, 'title ASC, id ASC') as $registro) {
            $saida[] = self::formatar($registro, $curriculos, $perfis, $avaliacaotipos);
        }
        return [
            'projetos' => $saida,
            'curriculos' => array_values($curriculos),
            'perfis' => array_values($perfis),
            'avaliacaotipos' => array_values($avaliacaotipos),
        ];
    }

    /**
     * Valida e grava um projeto pedagógico.
     *
     * O código nunca vem do cliente: na criação é o próximo Projeto_ + 4 dígitos e,
     * na edição, o código gravado é preservado (AGENTS.md §6).
     *
     * @param array $dados title, sigla, frequencia, curriculoid, perfilid, regranota, id
     * @param int $userid
     * @return int
     */
    public static function salvar_projeto(array $dados, int $userid): int {
        global $DB;

        // A tela não pede Nome: o Título (editável) é o rótulo e vai para `name`
        // no cadastro novo; a descrição é opcional e a já gravada é preservada na
        // edição quando o payload não a traz (§6).
        // O código é sempre do servidor; a rotina comum preserva o gravado na
        // edição e gera o próximo Projeto_ no cadastro novo (§6).
        $id = (int) ($dados['id'] ?? 0);
        $extras = ['frequencia' => self::normalizar_frequencia($dados['frequencia'] ?? 0)];
        // Regra da nota da unidade: modalidades de avaliação e pesos. A chave
        // ausente preserva o gravado (edição parcial); lista vazia desliga a regra.
        if (array_key_exists('regranota', $dados)) {
            $extras['regranota'] = json_encode(self::normalizar_regranota($dados['regranota']));
        }
        // Currículo e perfil por competências são os que o vínculo do curso
        // herda; sem as chaves no payload (edição parcial/CSV) o gravado fica.
        $curriculoid = 0;
        if (array_key_exists('curriculoid', $dados) || array_key_exists('perfilid', $dados) || $id <= 0) {
            $curriculoid = (int) ($dados['curriculoid'] ?? 0);
            $perfilid = (int) ($dados['perfilid'] ?? 0);
            if ($curriculoid > 0) {
                comum::validar_ids([$curriculoid], curriculos::TABELA_CURRICULO, 'erro_projeto_curriculo_invalido');
            }
            if ($perfilid > 0) {
                comum::validar_ids([$perfilid], competencias::TABELA_PERFIL, 'erro_projeto_perfil_invalido');
            }
            $extras['curriculoid'] = $curriculoid;
            $extras['perfilid'] = $perfilid;
        }
        return comum::salvar_cadastro(self::TABELA, $dados, $userid, self::PREFIXO, [
            'validar_codigo' => false,
            'nome_do_codigo' => true,
            'sigla' => true,
            'extras' => $extras,
        ]);
    }

    /**
     * Regra de frequência em instruções: percentual de referência (0 = sem regra).
     *
     * O campo recebe somente números: inteiro entre 0 e 100, sem sinal e sem
     * casas decimais. Vazio grava 0, que desliga o alerta de ausências.
     *
     * @param mixed $valor
     * @return int
     */
    public static function normalizar_frequencia($valor): int {
        $texto = trim((string) $valor);
        if ($texto === '') {
            return 0;
        }
        if (!ctype_digit($texto) || (int) $texto > 100) {
            throw new \moodle_exception('erro_frequencia', 'local_gestaoacademica');
        }
        return (int) $texto;
    }

    /**
     * Regra da nota da unidade didática: modalidades de avaliação e pesos.
     *
     * A lista vazia desliga a regra (nota da unidade lançada à mão). Cada
     * modalidade entra uma vez, com peso maior que zero (até duas casas), e
     * precisa existir em `_curriculo_avaliacao_tipo`. O peso é o da média
     * ponderada das avaliações daquela modalidade.
     *
     * @param mixed $valor lista de {tipoid, peso} ou o JSON gravado
     * @param bool $validar confere as modalidades no banco
     * @return array lista normalizada de {tipoid, peso}
     */
    public static function normalizar_regranota($valor, bool $validar = true): array {
        if ($valor === null || $valor === '') {
            return [];
        }
        if (is_string($valor)) {
            $decodificado = json_decode($valor, true);
            if (!is_array($decodificado)) {
                throw new \moodle_exception('erro_regranota', 'local_gestaoacademica');
            }
            $valor = $decodificado;
        }
        if (!is_array($valor)) {
            throw new \moodle_exception('erro_regranota', 'local_gestaoacademica');
        }
        $saida = [];
        $vistos = [];
        foreach ($valor as $item) {
            if (!is_array($item)) {
                throw new \moodle_exception('erro_regranota', 'local_gestaoacademica');
            }
            $tipoid = (int) ($item['tipoid'] ?? 0);
            if ($tipoid <= 0 || isset($vistos[$tipoid])) {
                throw new \moodle_exception('erro_regranota_tipo', 'local_gestaoacademica');
            }
            $peso = trim(str_replace(',', '.', (string) ($item['peso'] ?? '')));
            if (!preg_match('/^\d{1,3}(\.\d{1,2})?$/', $peso) || (float) $peso <= 0) {
                throw new \moodle_exception('erro_regranota_peso', 'local_gestaoacademica');
            }
            $vistos[$tipoid] = true;
            $saida[] = ['tipoid' => $tipoid, 'peso' => round((float) $peso, 2)];
        }
        if ($validar && $saida) {
            comum::validar_ids(
                array_keys($vistos),
                curriculos::TABELA_AVALIACAO_TIPO,
                'erro_regranota_tipo'
            );
        }
        return $saida;
    }

    /**
     * Regra gravada de um projeto, com o nome de cada modalidade.
     *
     * @param int $projetoid
     * @return array lista de {tipoid, peso, nome}
     */
    public static function regra(int $projetoid): array {
        global $DB;
        if ($projetoid <= 0) {
            return [];
        }
        $json = $DB->get_field(self::TABELA, 'regranota', ['id' => $projetoid]);
        $regra = self::normalizar_regranota($json ?: '', false);
        if (!$regra) {
            return [];
        }
        $nomes = self::opcoes(curriculos::TABELA_AVALIACAO_TIPO);
        foreach ($regra as $indice => $item) {
            $regra[$indice]['nome'] = (string) ($nomes[$item['tipoid']]['name'] ?? '');
        }
        return $regra;
    }

    /**
     * Tira uma modalidade de avaliação da regra de todos os projetos.
     *
     * Chamado na exclusão da modalidade: sem isso a regra ficaria apontando
     * para um id inexistente e a média não teria como ser calculada.
     *
     * @param int $tipoid
     */
    public static function remover_tipo_regranota(int $tipoid): void {
        global $DB;
        if ($tipoid <= 0) {
            return;
        }
        foreach ($DB->get_records(self::TABELA, null, 'id ASC', 'id, regranota') as $projeto) {
            $regra = self::normalizar_regranota($projeto->regranota ?: '', false);
            $filtrada = [];
            foreach ($regra as $item) {
                if ((int) $item['tipoid'] !== $tipoid) {
                    $filtrada[] = $item;
                }
            }
            if (count($filtrada) !== count($regra)) {
                $DB->set_field(self::TABELA, 'regranota', json_encode($filtrada), ['id' => $projeto->id]);
            }
        }
    }

    /**
     * Exclui um projeto pedagógico, apagando os vínculos dos cursos que o usam.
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
     * Zera o currículo de projetos que apontavam para um currículo excluído.
     *
     * @param int $curriculoid
     */
    public static function limpar_curriculo(int $curriculoid): void {
        global $DB;
        if ($curriculoid > 0) {
            $DB->set_field(self::TABELA, 'curriculoid', 0, ['curriculoid' => $curriculoid]);
        }
    }

    /**
     * Zera o perfil por competências de projetos que apontavam para um perfil excluído.
     *
     * @param int $perfilid
     */
    public static function limpar_perfil(int $perfilid): void {
        global $DB;
        if ($perfilid > 0) {
            $DB->set_field(self::TABELA, 'perfilid', 0, ['perfilid' => $perfilid]);
        }
    }

    /**
     * Opções (id, title) de currículos e perfis por competências.
     *
     * @param string $tabela
     * @return array
     */
    private static function opcoes(string $tabela): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records($tabela, null, 'title ASC, id ASC', 'id, title') as $registro) {
            $saida[(int) $registro->id] = [
                'id' => (int) $registro->id,
                'name' => (string) $registro->title,
                'title' => (string) $registro->title,
            ];
        }
        return $saida;
    }

    /**
     * Formato público do projeto pedagógico.
     *
     * @param \stdClass $registro
     * @param array $curriculos id => opção
     * @param array $perfis id => opção
     * @param array $tipos id => modalidade de avaliação
     * @return array
     */
    private static function formatar(
        \stdClass $registro,
        array $curriculos = [],
        array $perfis = [],
        array $tipos = []
    ): array {
        $curriculoid = (int) ($registro->curriculoid ?? 0);
        $perfilid = (int) ($registro->perfilid ?? 0);
        $regranota = self::normalizar_regranota($registro->regranota ?? '', false);
        foreach ($regranota as $indice => $item) {
            $regranota[$indice]['nome'] = (string) ($tipos[$item['tipoid']]['name'] ?? '');
        }
        return [
            'id' => (int) $registro->id,
            'entidade' => self::PROJETO,
            'name' => (string) $registro->title,
            'title' => (string) $registro->title,
            'description' => (string) ($registro->description ?? ''),
            'sigla' => (string) ($registro->sigla ?? ''),
            'frequencia' => (int) ($registro->frequencia ?? 0),
            'regranota' => $regranota,
            'curriculoid' => $curriculoid,
            'curriculonome' => (string) ($curriculos[$curriculoid]['name'] ?? ''),
            'perfilid' => $perfilid,
            'perfilnome' => (string) ($perfis[$perfilid]['name'] ?? ''),
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
            'arquivado' => !empty($registro->arquivado),
        ];
    }

}
