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

defined('MOODLE_INTERNAL') || die();

/**
 * Porta de leitura e escrita do cadastro de docência (AGENTS.md §16).
 *
 * A docência é a designação do docente na unidade didática: um usuário, uma ou
 * mais unidades didáticas e o período de vigência (data de início e data de
 * término). A lista de presença e o diário de instrução deixam de ler a
 * aviso de designação docente e passam a habilitar os eventos pela
 * docência cadastrada aqui — `unidades_em_vigor()` é a única fonte dessa
 * verificação, no lugar de `publicacoes::unidades_em_vigor()`.
 *
 * O registro tem Título próprio (`Docência_` + 4 números), como os demais
 * cadastros, e a vigência vale do início até o fim do dia de término.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class docencias {
    /** Tabela do cadastro de docência. */
    public const TABELA = 'local_gestaoacademica_docencia';

    /** Prefixo do código automático (Título). */
    public const PREFIXO = 'Docência_';

    /** Entidade da trilha de auditoria (§10). */
    public const ENTIDADE = 'docencia';

    /**
     * Próximo Título: Docência_ + 4 dígitos crescentes.
     *
     * @return string
     */
    public static function proximo_codigo(): string {
        return comum::proximo_codigo(self::TABELA, self::PREFIXO);
    }

    /**
     * Docências cadastradas, da vigência mais recente para a mais antiga.
     *
     * @return array
     */
    public static function listar(): array {
        global $DB;
        $registros = $DB->get_records(self::TABELA, null, 'datainicio DESC, id DESC');
        if (!$registros) {
            return [];
        }
        $userids = [];
        $unidadeids = [];
        foreach ($registros as $registro) {
            $userids[(int) $registro->userid] = (int) $registro->userid;
            foreach (self::unidades_do_registro($registro) as $unidadeid) {
                $unidadeids[$unidadeid] = $unidadeid;
            }
        }
        // Resolve nomes de usuários e unidades em uma consulta por tabela, não
        // uma por registro.
        $usuarios = self::nomes_usuarios(array_values($userids));
        $unidades = self::nomes_unidades(array_values($unidadeids));
        return array_values(array_map(
            static fn(\stdClass $registro): array => self::montar($registro, $usuarios, $unidades),
            $registros
        ));
    }

    /**
     * Registro completo de uma docência.
     *
     * @param int $id
     * @return array|null
     */
    public static function detalhar(int $id): ?array {
        global $DB;
        $registro = $DB->get_record(self::TABELA, ['id' => $id]);
        if (!$registro) {
            return null;
        }
        $unidadeids = self::unidades_do_registro($registro);
        return self::montar($registro,
            self::nomes_usuarios([(int) $registro->userid]),
            self::nomes_unidades($unidadeids));
    }

    /**
     * Grava a designação docente: usuário, unidades didáticas e vigência.
     *
     * @param array $dados id, title, userid, unidadeids, datainicio, datafim
     * @param int $autor usuário que está gravando
     * @return int id do registro
     */
    public static function salvar(array $dados, int $autor): int {
        global $DB;
        $id = (int) ($dados['id'] ?? 0);
        $alvo = (int) ($dados['userid'] ?? 0);
        if ($alvo <= 0 || !$DB->record_exists('user', ['id' => $alvo, 'deleted' => 0])) {
            throw new \moodle_exception('erro_docencia_usuario', 'local_gestaoacademica');
        }
        $unidadeids = comum::ids_array($dados['unidadeids'] ?? []);
        if (!$unidadeids) {
            throw new \moodle_exception('erro_docencia_unidade', 'local_gestaoacademica');
        }
        $existentes = $DB->get_records_list('local_gestaoacademica_unidade_curricular', 'id', $unidadeids, '', 'id');
        if (count($existentes) !== count($unidadeids)) {
            throw new \moodle_exception('erro_docencia_unidade_invalida', 'local_gestaoacademica');
        }
        $inicio = self::timestamp_data($dados['datainicio'] ?? '');
        $fim = self::timestamp_data($dados['datafim'] ?? '');
        if ($inicio <= 0 || $fim <= 0) {
            throw new \moodle_exception('erro_docencia_datas', 'local_gestaoacademica');
        }
        if ($fim < $inicio) {
            throw new \moodle_exception('erro_docencia_data_ordem', 'local_gestaoacademica');
        }
        // O Título é editável (§6): vazio gera o próximo no cadastro novo e
        // preserva o gravado na edição.
        $codigo = trim((string) ($dados['title'] ?? ''));
        if ($codigo === '') {
            $codigo = $id > 0
                ? (string) $DB->get_field(self::TABELA, 'title', ['id' => $id], MUST_EXIST)
                : self::proximo_codigo();
        }
        comum::garantir_codigo_unico(self::TABELA, $codigo, $id);

        $agora = time();
        $registro = (object) [
            'title' => $codigo,
            'userid' => $alvo,
            'unidadeids' => comum::ids_json($unidadeids),
            'datainicio' => $inicio,
            'datafim' => $fim,
            'timemodified' => $agora,
            'usermodified' => $autor,
        ];
        if ($id > 0) {
            if (!$DB->record_exists(self::TABELA, ['id' => $id])) {
                throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
            }
            $registro->id = $id;
            $DB->update_record(self::TABELA, $registro);
            return $id;
        }
        $registro->timecreated = $agora;
        return (int) $DB->insert_record(self::TABELA, $registro);
    }

    /**
     * Exclui uma docência cadastrada.
     *
     * @param int $id
     */
    public static function excluir(int $id): void {
        global $DB;
        if (!$DB->record_exists(self::TABELA, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $DB->delete_records(self::TABELA, ['id' => $id]);
    }

    /**
     * Unidades didáticas em que o usuário tem docência em vigor.
     *
     * A vigência começa na data de início e vale até o fim do dia da data de
     * término. É esta lista que habilita os eventos da lista de presença e do
     * diário de instrução (o usuário logado precisa ser docente na unidade
     * didática do evento).
     *
     * @param int $userid
     * @param int|null $agora instante de referência (testes); nulo usa o atual
     * @return int[] ids das unidades didáticas
     */
    public static function unidades_em_vigor(int $userid, ?int $agora = null): array {
        global $DB;
        if ($userid <= 0) {
            return [];
        }
        $agora = $agora ?? time();
        $unidades = [];
        $registros = $DB->get_records(self::TABELA, ['userid' => $userid], '', 'id, unidadeids, datainicio, datafim');
        foreach ($registros as $registro) {
            $inicio = (int) $registro->datainicio;
            // O término é inclusivo: o último dia inteiro conta.
            $fim = (int) $registro->datafim + DAYSECS;
            if ($inicio > 0 && $inicio > $agora) {
                continue;
            }
            if ($fim > 0 && $agora >= $fim) {
                continue;
            }
            foreach (self::unidades_do_registro($registro) as $unidadeid) {
                $unidades[$unidadeid] = $unidadeid;
            }
        }
        return array_values($unidades);
    }

    /**
     * Ids das unidades didáticas gravadas no registro.
     *
     * @param \stdClass $registro
     * @return int[]
     */
    private static function unidades_do_registro(\stdClass $registro): array {
        return comum::ids_array(json_decode((string) $registro->unidadeids, true));
    }

    /**
     * Converte a data do formulário (`aaaa-mm-dd` ou `dd/mm/aaaa`) em timestamp.
     *
     * @param mixed $valor
     * @return int 0 quando a data está vazia ou é inválida
     */
    private static function timestamp_data($valor): int {
        $valor = trim((string) $valor);
        if ($valor === '') {
            return 0;
        }
        if (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $valor, $partes)) {
            $valor = $partes[3] . '-' . $partes[2] . '-' . $partes[1];
        }
        $ts = strtotime($valor . ' 00:00:00');
        return $ts === false ? 0 : (int) $ts;
    }

    /**
     * Nome e e-mail de cada usuário, em uma consulta.
     *
     * @param int[] $ids
     * @return array<int, array{usuario: string, email: string}>
     */
    private static function nomes_usuarios(array $ids): array {
        global $DB;
        if (!$ids) {
            return [];
        }
        $saida = [];
        foreach ($DB->get_records_list('user', 'id', $ids, '', 'id, firstname, lastname, email, deleted') as $usuario) {
            $saida[(int) $usuario->id] = [
                'usuario' => (int) $usuario->deleted === 1
                    ? get_string('usuario_removido', 'local_gestaoacademica')
                    : fullname($usuario),
                'email' => (string) $usuario->email,
            ];
        }
        return $saida;
    }

    /**
     * Título de cada unidade didática, em uma consulta.
     *
     * @param int[] $ids
     * @return array<int, string>
     */
    private static function nomes_unidades(array $ids): array {
        global $DB;
        if (!$ids) {
            return [];
        }
        $saida = [];
        foreach ($DB->get_records_list('local_gestaoacademica_unidade_curricular', 'id', $ids, '', 'id, title') as $unidade) {
            $saida[(int) $unidade->id] = (string) $unidade->title;
        }
        return $saida;
    }

    /**
     * Registro pronto para a tela (lista, edição e detalhe).
     *
     * @param \stdClass $registro
     * @param array $usuarios nomes já resolvidos
     * @param array $unidades títulos já resolvidos
     * @return array
     */
    private static function montar(\stdClass $registro, array $usuarios, array $unidades): array {
        $userid = (int) $registro->userid;
        $unidadeids = self::unidades_do_registro($registro);
        $inicio = (int) $registro->datainicio;
        $fim = (int) $registro->datafim;
        return [
            'id' => (int) $registro->id,
            'title' => (string) $registro->title,
            'name' => (string) $registro->title,
            'userid' => $userid,
            'usuario' => (string) ($usuarios[$userid]['usuario'] ?? ('#' . $userid)),
            'email' => (string) ($usuarios[$userid]['email'] ?? ''),
            'unidadeids' => $unidadeids,
            'unidades' => array_values(array_map(
                static fn(int $id): string => (string) ($unidades[$id] ?? ('#' . $id)),
                $unidadeids
            )),
            'datainicio' => $inicio,
            'datafim' => $fim,
            // Datas já no formato do input type=date, sem depender do fuso do navegador.
            'datainicioiso' => $inicio > 0 ? date('Y-m-d', $inicio) : '',
            'datafimiso' => $fim > 0 ? date('Y-m-d', $fim) : '',
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
        ];
    }
}
