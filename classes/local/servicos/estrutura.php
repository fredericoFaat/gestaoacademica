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
 * Porta de escrita da estrutura organizacional: setor, ocupação, ação, vínculo,
 * contexto ocupacional (AGENTS.md §16).
 *
 * A ocupação é a origem do filtro dos avisos por ocupação e reúne as certificações e
 * os perfis por competências dela. O contexto de emprego escolhe ocupações e
 * competências opcionais, e mora aqui desde que a função operacional saiu do plugin:
 * o fluxo é o atalho "Novos setores, ocupações e contextos ocupacionais" da Gestão
 * de serviços.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class estrutura {
    /** Tabela de setores. */
    public const TABELA_SETOR = 'local_gestaoacademica_setor';
    /** Tabela de ocupações. */
    public const TABELA_OCUPACAO = 'local_gestaoacademica_ocupacao';
    /** Tabela de ações da estrutura. */
    public const TABELA_ACAO = 'local_gestaoacademica_acao';
    /** Tabela de vínculos usuário-ocupação-setor. */
    public const TABELA_VINCULO = 'local_gestaoacademica_vinculo';
    /** Tabela de contextos de emprego. */
    public const TABELA_CONTEXTO = 'local_gestaoacademica_contexto_emprego';

    /** Prefixo do código automático do setor. */
    public const PREFIXO_SETOR = 'Setor_';
    /** Prefixo do código automático da ocupação. */
    public const PREFIXO_OCUPACAO = 'Ocupação_';
    /** Prefixo do código automático da ação. */
    public const PREFIXO_ACAO = 'Ação_';
    /** Prefixo do código automático do contexto ocupacional. */
    public const PREFIXO_CONTEXTO = 'Contexto_ocupacional_';

    /** Etapa do setor. */
    public const SETOR = 'setor';
    /** Etapa da ocupação. */
    public const OCUPACAO = 'ocupacao';
    /** Etapa da ação. */
    public const ACAO = 'acao';
    /** Etapa do vínculo. */
    public const VINCULO = 'vinculo';
    /** Etapa do contexto ocupacional. */
    public const CONTEXTO = 'contexto';

    /** Tabela e prefixo de cada etapa; o vínculo não tem código (AGENTS.md §16). */
    private const MAPA = [
        self::SETOR => [self::TABELA_SETOR, self::PREFIXO_SETOR],
        self::OCUPACAO => [self::TABELA_OCUPACAO, self::PREFIXO_OCUPACAO],
        self::ACAO => [self::TABELA_ACAO, self::PREFIXO_ACAO],
        self::CONTEXTO => [self::TABELA_CONTEXTO, self::PREFIXO_CONTEXTO],
    ];

    /**
     * Próximo código automático: prefixo + 4 dígitos crescentes.
     *
     * @param string $entidade setor, ocupacao, acao ou contexto
     * @return string
     */
    public static function proximo_codigo(string $entidade): string {
        return comum::proximo_codigo(self::tabela($entidade), self::prefixo($entidade));
    }

    /**
     * Valida e grava um setor, ocupação ou ação (mesma forma: nome, código, sigla e
     * descrição). Na ação o código é automático na criação, mas pode ser editado
     * depois; nos demais ele é preservado na edição.
     *
     * @param string $tabela TABELA_SETOR, TABELA_OCUPACAO ou TABELA_ACAO
     * @param array $dados name, title, id
     * @param int $userid
     * @return int
     */
    public static function salvar_item(string $tabela, array $dados, int $userid): int {
        // Ação é a única com o código editável: nasce automático (a tela pede o
        // próximo) e pode ser corrigido na edição; setor e ocupação preservam o
        // código gravado (§6). O prefixo da tabela vai junto para o Título vazio
        // gerar o próximo código também no servidor — sem ele, um envio sem código
        // (o campo só aparece no diálogo de confirmação) era recusado.
        $id = comum::salvar_cadastro($tabela, $dados, $userid, self::prefixo_da_tabela($tabela), [
            'sigla' => true,
            'codigo_do_cliente_na_edicao' => $tabela === self::TABELA_ACAO,
            // Setor, ocupação e ação não pedem nome na tela: o código é o rótulo
            // (o nome já gravado é preservado na edição).
            'nome_do_codigo' => true,
            // A ocupação escolhe certificações e perfis por competências; setor e
            // ação não têm relações.
            'extras' => $tabela === self::TABELA_OCUPACAO ? self::extras_ocupacao($dados) : [],
        ]);
        if ($tabela === self::TABELA_OCUPACAO) {
            // Os currículos herdam perfis e certificações da ocupação.
            curriculos::sincronizar_ocupacao($id, $userid);
        }
        return $id;
    }

    /**
     * Relações da ocupação: certificações e perfis por competências.
     *
     * As duas listas são opcionais, mas id inexistente é recusado como em qualquer
     * multiselect da estrutura. São snapshots em JSON, no padrão das
     * demais listas JSON da estrutura (§16).
     *
     * @param array $dados certificacaoids, perfilids
     * @return array campos JSON prontos para a gravação
     */
    private static function extras_ocupacao(array $dados): array {
        $certificacaoids = comum::ids_array($dados['certificacaoids'] ?? []);
        comum::validar_ids($certificacaoids, especialidades::TABELA_CERTIFICACAO, 'erro_ocupacao_certificacao_invalida');
        $perfilids = comum::ids_array($dados['perfilids'] ?? []);
        comum::validar_ids($perfilids, competencias::TABELA_PERFIL, 'erro_ocupacao_perfil_invalido');
        return [
            'certificacaoids' => json_encode($certificacaoids),
            'perfilids' => json_encode($perfilids),
        ];
    }

    /**
     * Grava o vínculo de um usuário: ocupações e setores como snapshot em JSON
     * (um vínculo por usuário).
     *
     * @param array $dados userid, ocupacaoids, setorids
     * @param int $userid usuário que está gravando
     * @return int
     */
    public static function salvar_vinculo(array $dados, int $userid): int {
        global $DB;
        $alvo = (int) ($dados['userid'] ?? 0);
        if ($alvo <= 0 || !$DB->record_exists('user', ['id' => $alvo, 'deleted' => 0])) {
            throw new \moodle_exception('erro_usuario_invalido', 'local_gestaoacademica');
        }
        $id = (int) ($dados['id'] ?? 0);
        $existente = null;
        if ($id > 0) {
            $existente = $DB->get_record(self::TABELA_VINCULO, ['id' => $id], '*', MUST_EXIST);
        }
        // Um usuário só pode ter um vínculo. Na edição, o próprio id não conta como duplicado;
        // no cadastro novo, o vínculo existente do usuário é atualizado (comportamento anterior).
        $outro = $DB->get_record(self::TABELA_VINCULO, ['userid' => $alvo], 'id');
        if ($id > 0 && $outro && (int) $outro->id !== (int) $existente->id) {
            throw new \moodle_exception('erro_vinculo_duplicado', 'local_gestaoacademica');
        }
        if (!$existente) {
            $existente = $outro;
        }

        $ocupacaoids = comum::ids_json($dados['ocupacaoids'] ?? []);
        $setorids = comum::ids_json($dados['setorids'] ?? []);
        $registro = (object) [
            'userid' => $alvo,
            'ocupacaoids' => $ocupacaoids,
            'setorids' => $setorids,
            'timemodified' => time(),
            'usermodified' => $userid,
        ];
        if ($existente) {
            $registro->id = (int) $existente->id;
            $DB->update_record(self::TABELA_VINCULO, $registro);
            return (int) $existente->id;
        }
        $registro->timecreated = time();
        return (int) $DB->insert_record(self::TABELA_VINCULO, $registro);
    }

    /**
     * Valida e grava um contexto ocupacional, com as ocupações e as competências em JSON.
     *
     * @param array $dados name, title, ocupacaoids, competenciaids, id
     * @param int $userid
     * @return int
     */
    public static function salvar_contexto(array $dados, int $userid): int {
        global $DB;
        $ocupacaoids = comum::ids_array($dados['ocupacaoids'] ?? []);
        if (!$ocupacaoids) {
            throw new \moodle_exception('erro_contexto_ocupacao_obrigatoria', 'local_gestaoacademica');
        }
        // As ocupações precisam existir: ids de outro site/registro excluído não entram.
        comum::validar_ids($ocupacaoids, self::TABELA_OCUPACAO, 'erro_contexto_ocupacao_invalida');
        // As competências são opcionais (o contexto é definido pelas ocupações),
        // mas id inexistente é recusado como em qualquer multiselect.
        $competenciaids = comum::ids_array($dados['competenciaids'] ?? []);
        comum::validar_ids($competenciaids, competencias::TABELA_COMPETENCIA, 'erro_contexto_competencia_invalida');
        return comum::salvar_cadastro(self::TABELA_CONTEXTO, $dados, $userid, self::PREFIXO_CONTEXTO, [
            'sigla' => true,
            // O contexto não pede nome na tela: o código é o rótulo (o nome já
            // gravado é preservado na edição).
            'nome_do_codigo' => true,
            'extras' => [
                'ocupacaoids' => json_encode($ocupacaoids),
                'competenciaids' => json_encode($competenciaids),
            ],
        ]);
    }

    /**
     * Setores, ocupações ou ações, para listas e dropdowns.
     *
     * @param string $tabela
     * @return array
     */
    public static function listar(string $tabela): array {
        global $DB;
        return comum::com_nomes($DB->get_records($tabela, null, 'title', '*'));
    }

    /**
     * Ocupações cadastradas, com os nomes das certificações e dos perfis por
     * competências escolhidos.
     *
     * @return array
     */
    public static function listar_ocupacoes(): array {
        global $DB;
        $certificacoes = $DB->get_records_menu(especialidades::TABELA_CERTIFICACAO, null, '', 'id, title');
        $perfis = $DB->get_records_menu(competencias::TABELA_PERFIL, null, '', 'id, title');
        $saida = [];
        foreach ($DB->get_records(self::TABELA_OCUPACAO, null, 'title ASC, id ASC') as $registro) {
            $certificacaoids = comum::ids_array($registro->certificacaoids ?? '[]');
            $perfilids = comum::ids_array($registro->perfilids ?? '[]');
            $saida[] = [
                'id' => (int) $registro->id,
                'name' => (string) $registro->title,
                'title' => (string) $registro->title,
                'description' => (string) ($registro->description ?? ''),
                'sigla' => (string) ($registro->sigla ?? ''),
                'certificacaoids' => $certificacaoids,
                'certificacoes' => comum::nomes($certificacaoids, $certificacoes),
                'perfilids' => $perfilids,
                'perfis' => comum::nomes($perfilids, $perfis),
                'timecreated' => (int) $registro->timecreated,
                'timemodified' => (int) $registro->timemodified,
                'arquivado' => !empty($registro->arquivado),
            ];
        }
        return $saida;
    }

    /**
     * Vínculos cadastrados com o nome do usuário, das ocupações e dos setores.
     *
     * @return array
     */
    public static function listar_vinculos(): array {
        global $DB;
        $ocupacoes = $DB->get_records_menu(self::TABELA_OCUPACAO, null, '', 'id, title');
        $setores = $DB->get_records_menu(self::TABELA_SETOR, null, '', 'id, title');
        $saida = [];
        foreach ($DB->get_records(self::TABELA_VINCULO, null, 'id', '*') as $v) {
            $ocupacaoids = comum::ids_array($v->ocupacaoids);
            $setorids = comum::ids_array($v->setorids);
            $usuario = $DB->get_record('user', ['id' => $v->userid], 'id, firstname, lastname, email');
            $saida[] = [
                'id' => (int) $v->id,
                'userid' => (int) $v->userid,
                'ocupacaoids' => $ocupacaoids,
                'setorids' => $setorids,
                'usuario' => $usuario ? fullname($usuario) : '',
                'email' => $usuario ? $usuario->email : '',
                'ocupacoes' => array_values(array_filter(array_map(static fn($i) => $ocupacoes[(int) $i] ?? null, $ocupacaoids))),
                'setores' => array_values(array_filter(array_map(static fn($i) => $setores[(int) $i] ?? null, $setorids))),
            ];
        }
        return $saida;
    }

    /**
     * Contextos de emprego cadastrados, com os nomes das ocupações e das competências.
     *
     * @return array
     */
    public static function listar_contextos(): array {
        global $DB;
        $ocupacoes = $DB->get_records_menu(self::TABELA_OCUPACAO, null, '', 'id, title');
        $competencias = $DB->get_records_menu(competencias::TABELA_COMPETENCIA, null, '', 'id, title');
        $saida = [];
        foreach ($DB->get_records(self::TABELA_CONTEXTO, null, 'title ASC, id ASC') as $registro) {
            $item = self::formatar($registro, self::CONTEXTO);
            $item['ocupacoes'] = comum::nomes($item['ocupacaoids'], $ocupacoes);
            $item['competencias'] = comum::nomes($item['competenciaids'], $competencias);
            $saida[] = $item;
        }
        return $saida;
    }

    /**
     * Detalhe somente leitura de um cadastro da estrutura (AGENTS.md §12).
     *
     * @param string $entidade setor, ocupacao, acao, vinculo ou contexto
     * @param int $id
     * @return array
     */
    public static function detalhar(string $entidade, int $id): array {
        global $DB;
        if ($id <= 0) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        if ($entidade === self::OCUPACAO) {
            // A ocupação tem relações próprias: certificações e perfis por
            // competências, lidos do JSON gravado.
            $registro = $DB->get_record(self::TABELA_OCUPACAO, ['id' => $id], '*', MUST_EXIST);
            $certificacaoids = comum::ids_array($registro->certificacaoids ?? '[]');
            $perfilids = comum::ids_array($registro->perfilids ?? '[]');
            return [
                'id' => (int) $registro->id,
                'entidade' => self::OCUPACAO,
                'name' => $registro->title,
                'title' => $registro->title,
                'description' => (string) ($registro->description ?? ''),
                'sigla' => (string) ($registro->sigla ?? ''),
                'certificacaoids' => $certificacaoids,
                'certificacoes' => comum::nomes(
                    $certificacaoids,
                    $DB->get_records_menu(especialidades::TABELA_CERTIFICACAO, null, '', 'id, title')
                ),
                'perfilids' => $perfilids,
                'perfis' => comum::nomes(
                    $perfilids,
                    $DB->get_records_menu(competencias::TABELA_PERFIL, null, '', 'id, title')
                ),
                'timecreated' => (int) $registro->timecreated,
                'timemodified' => (int) $registro->timemodified,
                'arquivado' => !empty($registro->arquivado),
            ];
        }
        if (in_array($entidade, [self::SETOR, self::ACAO], true)) {
            $registro = $DB->get_record(self::tabela($entidade), ['id' => $id], '*', MUST_EXIST);
            return [
                'id' => (int) $registro->id,
                'entidade' => $entidade,
                'name' => $registro->title,
                'title' => $registro->title,
                // A ação não tem a coluna, mas o campo é devolvido vazio para o
                // formato ser único entre os cadastros da estrutura.
                'description' => (string) ($registro->description ?? ''),
                'sigla' => (string) ($registro->sigla ?? ''),
                'timecreated' => (int) $registro->timecreated,
                'timemodified' => (int) $registro->timemodified,
                'arquivado' => !empty($registro->arquivado),
            ];
        }
        if ($entidade === self::VINCULO) {
            $v = $DB->get_record(self::TABELA_VINCULO, ['id' => $id], '*', MUST_EXIST);
            $usuario = $DB->get_record('user', ['id' => $v->userid], 'id, firstname, lastname, email');
            $ocupacaoids = comum::ids_array($v->ocupacaoids);
            $setorids = comum::ids_array($v->setorids);
            $ocupacoes = $DB->get_records_menu(self::TABELA_OCUPACAO, null, '', 'id, title');
            $setores = $DB->get_records_menu(self::TABELA_SETOR, null, '', 'id, title');
            return [
                'id' => (int) $v->id,
                'entidade' => self::VINCULO,
                'userid' => (int) $v->userid,
                'usuario' => $usuario ? fullname($usuario) : '',
                'email' => $usuario ? $usuario->email : '',
                'ocupacaoids' => $ocupacaoids,
                'setorids' => $setorids,
                'ocupacoes' => array_values(array_filter(array_map(static fn($i) => $ocupacoes[(int) $i] ?? null, $ocupacaoids))),
                'setores' => array_values(array_filter(array_map(static fn($i) => $setores[(int) $i] ?? null, $setorids))),
                'timecreated' => (int) $v->timecreated,
                'timemodified' => (int) $v->timemodified,
            ];
        }
        if ($entidade === self::CONTEXTO) {
            $registro = $DB->get_record(self::TABELA_CONTEXTO, ['id' => $id], '*', MUST_EXIST);
            $saida = self::formatar($registro, self::CONTEXTO);
            $saida['ocupacoes'] = comum::nomes(
                $saida['ocupacaoids'],
                $DB->get_records_menu(self::TABELA_OCUPACAO, null, '', 'id, title')
            );
            $saida['competencias'] = comum::nomes(
                $saida['competenciaids'],
                $DB->get_records_menu(competencias::TABELA_COMPETENCIA, null, '', 'id, title')
            );
            return $saida;
        }
        throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica');
    }

    /**
     * Exclui um cadastro da estrutura, limpando quem o cita.
     *
     * Setor e ocupação saem dos vínculos; a ocupação sai também dos contextos.
     *
     * @param string $entidade setor, ocupacao, acao, vinculo ou contexto
     * @param int $id
     * @param int $userid quem excluiu
     */
    public static function excluir(string $entidade, int $id, int $userid): void {
        global $DB;
        if ($id <= 0) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        if ($entidade === self::CONTEXTO) {
            // O conteúdo curricular relaciona contextos ocupacionais em JSON.
            $transacao = $DB->start_delegated_transaction();
            try {
                unidades::remover_contexto($id, $userid);
                $DB->delete_records(self::TABELA_CONTEXTO, ['id' => $id]);
                $transacao->allow_commit();
            } catch (\Throwable $e) {
                $transacao->rollback($e);
                throw $e;
            }
            return;
        }
        if ($entidade === self::VINCULO) {
            $DB->delete_records(self::tabela($entidade), ['id' => $id]);
            return;
        }
        if ($entidade === self::ACAO) {
            // Ação não é citada em outros cadastros: basta apagar o registro.
            $DB->delete_records(self::TABELA_ACAO, ['id' => $id]);
            return;
        }
        if ($entidade !== self::SETOR && $entidade !== self::OCUPACAO) {
            throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica');
        }
        $tabela = self::tabela($entidade);
        if (!$DB->record_exists($tabela, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $campo = $entidade === self::OCUPACAO ? 'ocupacaoids' : 'setorids';
        // Moodle não tem $DB->transaction(): abre a transação delegada e fecha no fim.
        $transacao = $DB->start_delegated_transaction();
        try {
            self::remover_dos_vinculos($campo, $id, $userid);
            if ($entidade === self::OCUPACAO) {
                // O contexto ocupacional guarda as ocupações escolhidas em JSON.
                comum::remover_id_json(self::TABELA_CONTEXTO, 'ocupacaoids', $id, $userid);
                // A especialidade também relaciona ocupações em JSON.
                especialidades::remover_ocupacao($id, $userid);
                // O currículo perde a ocupação e o que herdava dela.
                curriculos::sincronizar_ocupacao($id, $userid, true);
            }
            $DB->delete_records($tabela, ['id' => $id]);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
    }

    /**
     * Remove uma competência da lista JSON dos contextos de emprego.
     *
     * Chamado por `competencias::excluir()` para não deixar referência órfã.
     *
     * @param int $competenciaid
     * @param int $userid
     */
    public static function remover_competencia(int $competenciaid, int $userid): void {
        comum::remover_id_json(self::TABELA_CONTEXTO, 'competenciaids', $competenciaid, $userid);
    }

    /**
     * Remove uma certificação da lista JSON das ocupações que a usavam.
     *
     * Chamado por `especialidades::excluir()`: a ocupação é o único cadastro que cita
     * a certificação.
     *
     * @param int $certificacaoid
     * @param int $userid
     */
    public static function remover_certificacao(int $certificacaoid, int $userid): void {
        comum::remover_id_json(self::TABELA_OCUPACAO, 'certificacaoids', $certificacaoid, $userid);
        // A designação do docente também guarda as certificações dele em JSON.
        comum::remover_id_json(docencias::TABELA, 'certificacaoids', $certificacaoid, $userid);
    }

    /**
     * Remove um perfil por competências das ocupações que o citavam.
     *
     * Chamado por `competencias::excluir()`: a ocupação guarda os perfis em JSON.
     *
     * @param int $perfilid
     * @param int $userid
     */
    public static function remover_perfil(int $perfilid, int $userid): void {
        comum::remover_id_json(self::TABELA_OCUPACAO, 'perfilids', $perfilid, $userid);
    }

    /**
     * Retorna a tabela da etapa.
     *
     * @param string $entidade setor, ocupacao, acao ou contexto
     * @return string
     */
    private static function tabela(string $entidade): string {
        return comum::tabela_do_campo(self::MAPA, $entidade);
    }

    /**
     * Prefixo do código automático a partir da tabela do cadastro.
     *
     * `salvar_item()` recebe a tabela (não a etapa), mas a geração do Título vazio
     * precisa do prefixo da etapa correspondente (§6). Tabela fora do mapa (não
     * deveria acontecer) devolve string vazia e o serviço recusa o código vazio.
     *
     * @param string $tabela TABELA_SETOR, TABELA_OCUPACAO ou TABELA_ACAO
     * @return string
     */
    private static function prefixo_da_tabela(string $tabela): string {
        foreach (self::MAPA as $mapa) {
            if ($mapa[0] === $tabela && $mapa[1] !== null) {
                return $mapa[1];
            }
        }
        return '';
    }

    /**
     * Prefixo do código automático da etapa.
     *
     * @param string $entidade setor, ocupacao, acao ou contexto
     * @return string
     */
    private static function prefixo(string $entidade): string {
        return comum::prefixo_do_campo(self::MAPA, $entidade);
    }

    /**
     * Formato público de um contexto ocupacional.
     *
     * @param \stdClass $registro
     * @param string $entidade contexto
     * @return array
     */
    private static function formatar(\stdClass $registro, string $entidade): array {
        $saida = [
            'id' => (int) $registro->id,
            'entidade' => $entidade,
            'name' => (string) $registro->title,
            'title' => (string) $registro->title,
            'description' => (string) ($registro->description ?? ''),
            'sigla' => (string) ($registro->sigla ?? ''),
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
            'arquivado' => !empty($registro->arquivado),
        ];
        if ($entidade === self::CONTEXTO) {
            $saida['ocupacaoids'] = comum::ids_array($registro->ocupacaoids ?? '[]');
            $saida['ocupacoes'] = [];
            // Contextos anteriores a esta coluna não têm competências gravadas.
            $saida['competenciaids'] = comum::ids_array($registro->competenciaids ?? '[]');
            $saida['competencias'] = [];
        }
        return $saida;
    }


    /**
     * Remove um id de um campo JSON dos vínculos ativos.
     *
     * @param string $campo ocupacaoids ou setorids
     * @param int $id
     * @param int $userid
     */
    private static function remover_dos_vinculos(string $campo, int $id, int $userid): void {
        comum::remover_id_json(self::TABELA_VINCULO, $campo, $id, $userid);
    }
}
