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
 * Única porta de escrita de grupos, turmas e subturmas (AGENTS.md §16).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gestor {
    /** Tipo grupo. */
    public const TIPO_GRUPO = 'grupo';
    /** Tipo turma. */
    public const TIPO_TURMA = 'turma';
    /** Tipo subturma. */
    public const TIPO_SUBTURMA = 'subturma';

    /** Prefixo do código automático por tipo. */
    private const PREFIXO = [
        self::TIPO_GRUPO => 'Grupo_',
        self::TIPO_TURMA => 'Turma_',
        self::TIPO_SUBTURMA => 'Subturma_',
    ];

    /**
     * Próximo código automático: prefixo + 4 dígitos crescentes.
     *
     * @param string $tipo
     * @return string
     */
    public static function proximo_codigo(string $tipo): string {
        self::validar_tipo($tipo);
        return comum::proximo_codigo('local_gestaoacademica_' . $tipo, self::PREFIXO[$tipo]);
    }

    /**
     * Lista os registros de um tipo.
     *
     * @param string $tipo
     * @return array
     */
    public static function listar(string $tipo, bool $comusuarios = true): array {
        global $DB;
        self::validar_tipo($tipo);
        $registros = array_values($DB->get_records('local_gestaoacademica_' . $tipo, null, 'title', '*'));
        // Cadastrados, CSV e upload em massa usam os mesmos campos da tela: o Título
        // e as relações do cadastro (Usuários e Coortes/Grupos/Turmas). Os rótulos
        // são resolvidos aqui, uma consulta por tipo de vínculo, para a lista não
        // fazer uma consulta por linha.
        $campovinculo = $tipo === self::TIPO_GRUPO ? 'cohortids'
            : ($tipo === self::TIPO_TURMA ? 'groupids' : 'turmaids');
        $userids = [];
        $vinculoids = [];
        foreach ($registros as $registro) {
            $userids = array_merge($userids, comum::ids_array($registro->userids ?? ''));
            $vinculoids = array_merge($vinculoids, comum::ids_array($registro->{$campovinculo} ?? ''));
        }
        $nomesusuarios = [];
        // O Acesso lista subturmas para qualquer usuário logado; sem `view` a
        // resposta fica só com os ids, sem os nomes dos participantes (GA-03).
        if ($comusuarios) {
            foreach (usuarios::por_ids($userids) as $usuario) {
                $nomesusuarios[(int) $usuario['id']] = (string) $usuario['nome'];
            }
        }
        $nomesvinculos = [];
        $vinculoids = array_values(array_unique($vinculoids));
        if ($vinculoids) {
            [$insql, $params] = $DB->get_in_or_equal($vinculoids, SQL_PARAMS_NAMED);
            if ($tipo === self::TIPO_GRUPO) {
                // Coorte é do Moodle: o rótulo da lista é o nome (o idnumber é o token do CSV).
                $coortes = $DB->get_records_select('cohort', "id $insql", $params, 'name', 'id, name');
                foreach ($coortes as $coorte) {
                    $nomesvinculos[(int) $coorte->id] = (string) $coorte->name;
                }
            } else {
                // Grupo e turma são cadastros do plugin: o rótulo é o Título.
                $tabela = $tipo === self::TIPO_TURMA ? self::TIPO_GRUPO : self::TIPO_TURMA;
                $vinculos = $DB->get_records_select(
                    'local_gestaoacademica_' . $tabela,
                    "id $insql",
                    $params,
                    'title',
                    'id, title'
                );
                foreach ($vinculos as $vinculo) {
                    $nomesvinculos[(int) $vinculo->id] = (string) $vinculo->title;
                }
            }
        }
        foreach ($registros as $registro) {
            $registro->usuarios = $comusuarios
                ? self::rotulos_dos_ids(comum::ids_array($registro->userids ?? ''), $nomesusuarios)
                : [];
            $chave = $tipo === self::TIPO_GRUPO ? 'coortes' : ($tipo === self::TIPO_TURMA ? 'grupos' : 'turmas');
            $registro->{$chave} = self::rotulos_dos_ids(
                comum::ids_array($registro->{$campovinculo} ?? ''),
                $nomesvinculos
            );
        }
        return comum::com_nomes($registros);
    }

    /**
     * Rótulos dos ids de um vínculo, na ordem gravada e sem repetir.
     *
     * A lista de Cadastrados mostra o nome e não o id, como o detalhe (§12):
     * a resolução é feita em lote pelo `listar()`, não pelo frontend.
     *
     * @param int[] $ids
     * @param array $rotulos id => rótulo
     * @return string[]
     */
    private static function rotulos_dos_ids(array $ids, array $rotulos): array {
        $lista = [];
        foreach ($ids as $id) {
            if (!empty($rotulos[$id])) {
                $lista[] = $rotulos[$id];
            }
        }
        return array_values(array_unique($lista));
    }

    /**
     * Cria ou atualiza um registro. Lança exceção de domínio se inválido.
     *
     * @param string $tipo
     * @param array $dados nome, codigo, descricao e as listas de vínculo
     * @param int $userid usuário que está gravando
     * @return int id do registro
     */
    public static function salvar(string $tipo, array $dados, int $userid): int {
        global $DB;
        self::validar_tipo($tipo);

        $tabela = 'local_gestaoacademica_' . $tipo;
        // Nome, código (preservado na edição) e o esqueleto do registro vêm da
        // rotina comum; a unicidade é testada depois dos campos JSON, como antes.
        // Grupo, turma e subturma não pedem nome na tela: o código é o rótulo (o
        // nome já gravado é preservado na edição).
        // Com o prefixo, o Título vazio gera o próximo Grupo_/Turma_/Subturma_
        // (§6): o campo fica no formulário e pode ser deixado em branco.
        [$registro, $id] = comum::registro_cadastro(
            $tabela,
            $dados,
            $userid,
            self::PREFIXO[$tipo],
            ['validar_codigo' => false, 'nome_do_codigo' => true]
        );
        // Grupo, turma e subturma não têm mais Sigla na tela (§16): sem o campo no
        // payload, a sigla já gravada é preservada na edição e o registro novo nasce
        // vazio (a coluna existe para os registros antigos).
        if (array_key_exists('sigla', $dados)) {
            $registro->sigla = comum::sigla($dados['sigla']);
        } else if ($id <= 0) {
            $registro->sigla = '';
        }

        // Vínculos são snapshots em JSON (AGENTS.md §16). Cada tipo tem só os seus campos.
        $registro->userids = comum::ids_json($dados['userids'] ?? []);
        if ($tipo === self::TIPO_GRUPO) {
            $registro->cohortids = comum::ids_json($dados['cohortids'] ?? []);
        } else if ($tipo === self::TIPO_TURMA) {
            $registro->groupids = comum::ids_json($dados['groupids'] ?? []);
        } else {
            $registro->turmaids = comum::ids_json($dados['turmaids'] ?? []);
        }

        comum::garantir_codigo_unico($tabela, $registro->title, $id);

        if ($id > 0) {
            $registro->id = $id;
            if ($tipo !== self::TIPO_GRUPO) {
                if ($tipo !== self::TIPO_TURMA) {
                    $DB->update_record($tabela, $registro);
                    return $id;
                }
                // Turma: o snapshot e o índice de participantes mudam juntos.
                $transacaoparticipantes = $DB->start_delegated_transaction();
                try {
                    $DB->update_record($tabela, $registro);
                    self::sincronizar_participantes($id, comum::ids_array($registro->userids));
                    $transacaoparticipantes->allow_commit();
                } catch (\Throwable $e) {
                    $transacaoparticipantes->rollback($e);
                }
                return $id;
            }
            // Quem entra no grupo depois do encaminhamento também recebe as enquetes em
            // andamento: a resposta revalida a participação no grupo, então sem esta
            // entrega o novo membro ficaria como destinatário sem a caixa (§11).
            $anteriores = comum::ids_array($DB->get_field($tabela, 'userids', ['id' => $id]));
            $atuais = comum::ids_array($registro->userids);
            $novos = array_values(array_diff($atuais, $anteriores));
            $removidos = array_values(array_diff($anteriores, $atuais));
            // Grupo e caixas na mesma transação: ou a lista nova e as caixas mudam, ou nada muda.
            $transacao = $DB->start_delegated_transaction();
            try {
                $DB->update_record($tabela, $registro);
                if ($novos) {
                    caixas::entregar_novos_membros($id, $novos, $userid);
                }
                if ($removidos) {
                    caixas::retirar_removidos($id, $removidos);
                }
                $transacao->allow_commit();
            } catch (\Throwable $e) {
                $transacao->rollback($e);
            }
            return $id;
        }

        $registro->timecreated = time();
        if ($tipo !== self::TIPO_TURMA) {
            return (int) $DB->insert_record($tabela, $registro);
        }
        // Turma nova: o registro e o índice de participantes entram na mesma transação.
        $novoid = 0;
        $transacaoparticipantes = $DB->start_delegated_transaction();
        try {
            $novoid = (int) $DB->insert_record($tabela, $registro);
            self::sincronizar_participantes($novoid, comum::ids_array($registro->userids));
            $transacaoparticipantes->allow_commit();
        } catch (\Throwable $e) {
            $transacaoparticipantes->rollback($e);
        }
        return $novoid;
    }

    /**
     * Respostas de `em_turma()` já calculadas nesta requisição.
     *
     * O perfil de acesso é montado em toda página do plugin e a mesma checagem
     * se repete nos menus e nas guardas de rota: guardar o resultado da
     * requisição evita uma consulta por chamada (§15, GA-11).
     *
     * @var array<int, bool>
     */
    private static array $emturma = [];

    /**
     * Turmas de cada usuário já lidas do índice nesta requisição (GA-11).
     *
     * @var array<int, int[]>
     */
    private static array $turmasdousuario = [];

    /**
     * Indica se o usuário está cadastrado em alguma turma.
     *
     * É a regra do perfil de acesso **comum** (§15): a turma é o vínculo
     * acadêmico base do usuário e não depende da designação.
     *
     * A leitura é da tabela índice `_turma_usuario` (GA-11): antes a checagem
     * carregava o JSON `userids` de **todas** as turmas, com custo proporcional
     * ao total de participantes do site a cada chamada.
     *
     * @param int $userid id do usuário
     * @return bool
     */
    public static function em_turma(int $userid): bool {
        global $DB;
        if ($userid <= 0) {
            return false;
        }
        if (!array_key_exists($userid, self::$emturma)) {
            self::$emturma[$userid] = $DB->record_exists(
                'local_gestaoacademica_turma_usuario',
                ['userid' => $userid]
            );
        }
        return self::$emturma[$userid];
    }

    /**
     * O usuário é de alguma **turma cadastrada e vinculada a um curso**?
     *
     * É a regra do perfil **discente** (§15): a turma precisa estar citada por
     * um vínculo de curso (`_curso_vinculo.turmaids`), não bastando o cadastro
     * da turma. Lê o índice `_turma_usuario` (GA-11) e cacheia as turmas
     * vinculadas na requisição.
     *
     * @param int $userid id do usuário
     * @return bool
     */
    public static function em_turma_vinculada(int $userid): bool {
        global $DB;

        $turmas = self::turmas_do_usuario($userid);
        if (!$turmas) {
            return false;
        }
        // As turmas vinculadas são lidas uma vez por requisição (a matriz de
        // Autorizações consulta o perfil de quem está na tela várias vezes).
        static $vinculadas = null;
        if ($vinculadas === null) {
            $vinculadas = [];
            $valores = $DB->get_fieldset_select(cursos::TABELA_VINCULO, 'turmaids', 'id > 0');
            foreach ($valores as $json) {
                foreach (comum::ids_array($json) as $turmaid) {
                    $vinculadas[$turmaid] = true;
                }
            }
            $vinculadas = array_keys($vinculadas);
        }
        return (bool) array_intersect($turmas, $vinculadas);
    }

    /**
     * Turmas em que o usuário participa, lidas do índice `_turma_usuario` (GA-11).
     *
     * Substitui a varredura do JSON `userids` de todas as turmas nas telas que
     * perguntam "de quais turmas este usuário é?" (lista de presença, relatório
     * discente e busca de usuários). O resultado fica na requisição.
     *
     * @param int $userid id do usuário
     * @return int[] ids das turmas
     */
    public static function turmas_do_usuario(int $userid): array {
        global $DB;
        if ($userid <= 0) {
            return [];
        }
        if (!array_key_exists($userid, self::$turmasdousuario)) {
            $turmas = $DB->get_fieldset_select(
                'local_gestaoacademica_turma_usuario',
                'turmaid',
                'userid = ?',
                [$userid]
            );
            self::$turmasdousuario[$userid] = array_map('intval', $turmas);
        }
        return self::$turmasdousuario[$userid];
    }

    /**
     * Participantes (união) das turmas informadas, pelo índice `_turma_usuario` (GA-11).
     *
     * @param mixed $ids ids das turmas
     * @return int[] ids dos usuários, sem repetição
     */
    public static function participantes_das_turmas($ids): array {
        global $DB;
        $turmaids = comum::ids_array($ids);
        if (!$turmaids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($turmaids, SQL_PARAMS_NAMED, 'turma_par');
        $userids = $DB->get_fieldset_select(
            'local_gestaoacademica_turma_usuario',
            'DISTINCT userid',
            "turmaid $insql",
            $params
        );
        return array_map('intval', $userids);
    }

    /**
     * Usuários (união) dos grupos informados, lidos do snapshot gravado em cada grupo.
     *
     * @param mixed $ids
     * @return int[]
     */
    public static function usuarios_de_grupos($ids): array {
        global $DB;
        return self::uniao_campo('local_gestaoacademica_grupo', 'userids', $ids, $DB);
    }

    /**
     * Usuários (união) das turmas informadas, lidos do snapshot gravado em cada turma.
     *
     * @param mixed $ids
     * @return int[]
     */
    public static function usuarios_de_turmas($ids): array {
        // O índice substitui a decodificação do JSON de cada turma (GA-11).
        return self::participantes_das_turmas($ids);
    }

    /**
     * Usuários (união) das subturmas informadas, lidos do snapshot de cada subturma.
     *
     * @param mixed $ids
     * @return int[]
     */
    public static function usuarios_de_subturmas($ids): array {
        global $DB;
        return self::uniao_campo('local_gestaoacademica_subturma', 'userids', $ids, $DB);
    }

    /**
     * Usuários (união) de todas as turmas, sem precisar dos ids.
     *
     * Serve para as telas que só mostram quem está matriculado em alguma turma
     * (o Relatório de questionários), sem carregar a lista de turmas antes.
     *
     * @return int[]
     */
    public static function usuarios_em_turmas(): array {
        global $DB;

        // Uma leitura da tabela índice (GA-11) substitui a varredura do JSON de
        // todas as turmas; o DISTINCT já entrega cada usuário uma vez.
        $ids = $DB->get_fieldset_sql('SELECT DISTINCT userid FROM {local_gestaoacademica_turma_usuario}');
        return array_map('intval', $ids);
    }

    /**
     * Mantém o índice `_turma_usuario` igual ao snapshot `userids` da turma.
     *
     * Chamado dentro da transação da gravação: o índice e o JSON entram juntos,
     * senão uma falha no meio deixaria participação sobrando ou faltando.
     *
     * @param int $turmaid
     * @param int[] $userids participantes do snapshot
     */
    private static function sincronizar_participantes(int $turmaid, array $userids): void {
        global $DB;
        $tabela = 'local_gestaoacademica_turma_usuario';
        $userids = comum::ids_array($userids);

        $atuais = array_map(
            'intval',
            $DB->get_fieldset_select($tabela, 'userid', 'turmaid = ?', [$turmaid])
        );
        $remover = array_values(array_diff($atuais, $userids));
        $novos = array_values(array_diff($userids, $atuais));

        if ($remover) {
            [$insql, $params] = $DB->get_in_or_equal($remover, SQL_PARAMS_NAMED, 'turma_usu');
            $params['turmaid'] = $turmaid;
            $DB->delete_records_select($tabela, "turmaid = :turmaid AND userid $insql", $params);
        }
        if ($novos) {
            $agora = time();
            $DB->insert_records($tabela, array_map(
                static fn(int $userid): object => (object) [
                    'turmaid' => $turmaid,
                    'userid' => $userid,
                    'timecreated' => $agora,
                ],
                $novos
            ));
        }
        // A participação mudou: as leituras desta requisição releem.
        self::$emturma = [];
        self::$turmasdousuario = [];
    }

    /**
     * Une o campo JSON de ids de varios registros, em uma consulta.
     *
     * @param string $tabela
     * @param string $campo
     * @param mixed $ids
     * @param \moodle_database $db
     * @return int[]
     */
    private static function uniao_campo(string $tabela, string $campo, $ids, \moodle_database $db): array {
        // A limpeza da lista é a de `comum::ids_array()` (§16).
        $ids = comum::ids_array($ids);
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $db->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $uniao = [];
        foreach ($db->get_records_select($tabela, "id $insql", $params, '', $campo) as $registro) {
            foreach (comum::ids_array($registro->{$campo}) as $uid) {
                $uniao[(int) $uid] = true;
            }
        }
        return array_keys($uniao);
    }

    /**
     * Exclui um registro e limpa as referências a ele nos tipos superiores (AGENTS.md §16):
     * excluir grupo remove o id de groupids das turmas; excluir turma remove de turmaids das subturmas.
     *
     * @param string $tipo
     * @param int $id
     */
    public static function excluir(string $tipo, int $id): void {
        global $DB;
        self::validar_tipo($tipo);
        $transacao = $DB->start_delegated_transaction();
        $DB->delete_records('local_gestaoacademica_' . $tipo, ['id' => $id]);
        if ($tipo === self::TIPO_GRUPO) {
            comum::remover_id_json('local_gestaoacademica_turma', 'groupids', $id);
        } else if ($tipo === self::TIPO_TURMA) {
            // O índice de participantes é da turma: sai com ela (GA-11).
            $DB->delete_records('local_gestaoacademica_turma_usuario', ['turmaid' => $id]);
            self::$emturma = [];
            self::$turmasdousuario = [];
            comum::remover_id_json('local_gestaoacademica_subturma', 'turmaids', $id);
            // O curso acadêmico guarda turmas em JSON: limpa a referência (§16).
            cursos::remover_turma($id);
        }
        $transacao->allow_commit();
    }

    /**
     * Coortes com nome, idnumber, total e membros, usando uma consulta única de membros.
     *
     * @param int[] $cohortids
     * @return array
     */
    private static function coortes_detalhadas(array $cohortids): array {
        global $DB;
        if (!$cohortids) {
            return [];
        }
        $coortes = $DB->get_records_list('cohort', 'id', $cohortids, 'name', 'id, name, idnumber');
        $membros = usuarios::membros_por_coortes(
            $cohortids,
            \local_gestaoacademica\local\capabilities::can_manage()
        );
        $saida = [];
        foreach ($coortes as $c) {
            $lista = $membros[(int) $c->id] ?? [];
            $saida[] = [
                'id' => (int) $c->id,
                'nome' => (string) $c->name,
                'idnumber' => (string) $c->idnumber,
                'total' => count($lista),
                'usuarios' => $lista,
            ];
        }
        return $saida;
    }

    /**
     * Detalhe completo de um registro, com os vínculos decodificados, para edição.
     *
     * @param string $tipo
     * @param int $id
     * @return array
     */
    public static function detalhar(string $tipo, int $id): array {
        global $DB;
        self::validar_tipo($tipo);
        $registro = $DB->get_record('local_gestaoacademica_' . $tipo, ['id' => $id], '*', MUST_EXIST);
        $detalhe = [
            'id' => (int) $registro->id,
            'name' => (string) $registro->title,
            'title' => (string) $registro->title,
            'sigla' => (string) ($registro->sigla ?? ''),
            'description' => (string) ($registro->description ?? ''),
            'arquivado' => !empty($registro->arquivado),
        ];
        foreach (['userids', 'cohortids', 'groupids', 'turmaids'] as $campo) {
            if (property_exists($registro, $campo)) {
                $detalhe[$campo] = comum::ids_array($registro->{$campo});
            }
        }
        // Nomes dos usuários do registro (§12), resolvidos numa única consulta.
        // O e-mail só acompanha o detalhe da gestão (GA-03): o seletor de pessoas
        // nunca o devolve.
        if (isset($detalhe['userids'])) {
            $detalhe['usuarios'] = usuarios::por_ids(
                $detalhe['userids'],
                \local_gestaoacademica\local\capabilities::can_manage()
            );
        }
        // Coortes do grupo com nome e membros (§12): a seção só existe em grupo.
        if ($tipo === self::TIPO_GRUPO) {
            $detalhe['coortes'] = self::coortes_detalhadas($detalhe['cohortids']);
        }
        // Vínculos resolvidos pelo Título (§12): a subturma lista as turmas e a turma
        // lista os grupos com o título do cadastro — a tela nunca mostra o id.
        foreach (['groupids' => ['grupo', 'grupos'], 'turmaids' => ['turma', 'turmas']] as $campo => $alvo) {
            [$tabela, $chave] = $alvo;
            $ids = $detalhe[$campo] ?? [];
            if (!$ids) {
                $detalhe[$chave] = [];
                continue;
            }
            $registros = $DB->get_records_list('local_gestaoacademica_' . $tabela, 'id', $ids, '', 'id, title');
            $detalhe[$chave] = array_map(
                static fn(int $vinculoid): string => (string) ($registros[$vinculoid]->title ?? '#' . $vinculoid),
                $ids
            );
        }
        return $detalhe;
    }

    /**
     * Garante que o tipo é conhecido.
     *
     * @param string $tipo
     */
    private static function validar_tipo(string $tipo): void {
        if (!isset(self::PREFIXO[$tipo])) {
            throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica');
        }
    }
}
