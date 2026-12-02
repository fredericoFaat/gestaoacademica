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
 * Porta de leitura e escrita do cadastro de designação (AGENTS.md §16).
 *
 * A designação é a designação do docente na unidade didática: um usuário, uma ou
 * mais unidades didáticas e o período de vigência (data de início e data de
 * término). A lista de presença e o diário de instrução deixam de ler a
 * aviso de designação docente e passam a habilitar os eventos pela
 * designação cadastrada aqui — `unidades_em_vigor()` é a única fonte dessa
 * verificação, no lugar de `publicacoes::unidades_em_vigor()`.
 *
 * O registro tem Título próprio (`Designação_` + 4 números), como os demais
 * cadastros, e a vigência vale do início até o fim do dia de término.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class docencias {
    /** Tabela do cadastro de designação. */
    public const TABELA = 'local_gestaoacademica_docencia';

    /** Prefixo do código automático (Título). */
    public const PREFIXO = 'Designação_';

    /** Entidade da trilha de auditoria (§10). */
    public const ENTIDADE = 'docencia';

    /** Tabela do perfil por competências (Perfil_de_egresso_). */
    public const TABELA_PERFIL = 'local_gestaoacademica_perfil';

    /** Ocupação da designação que atribui o perfil de acesso **Docente** (§15). */
    public const OCUPACAO_DOCENTE = 'Docente';

    /** Ocupação da designação que atribui o perfil **Técnico acadêmico** (§15). */
    public const OCUPACAO_TECNICO = 'Técnico acadêmico';

    /** Ocupação da designação que atribui o perfil **Pedagogo** (§15). */
    public const OCUPACAO_PEDAGOGO = 'Pedagogo';
    /** Ocupação da designação que atribui o perfil **Psicopedagogo** (§15). */
    public const OCUPACAO_PSICOPEDAGOGO = 'Psicopedagogo';
    /** Ocupação da designação que atribui o perfil **Gestor acadêmico** (§15). */
    public const OCUPACAO_GESTOR_ACADEMICO = 'Gestor acadêmico';

    /**
     * Próximo Título: Designação_ + 4 dígitos crescentes.
     *
     * @return string
     */
    public static function proximo_codigo(): string {
        return comum::proximo_codigo(self::TABELA, self::PREFIXO);
    }

    /**
     * Designações cadastradas, da vigência mais recente para a mais antiga.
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
        $ocupacaoids = [];
        $setorids = [];
        $certificacaoids = [];
        $perfilids = [];
        foreach ($registros as $registro) {
            $userids[(int) $registro->userid] = (int) $registro->userid;
            foreach (self::ids_do_registro($registro, 'unidadeids') as $unidadeid) {
                $unidadeids[$unidadeid] = $unidadeid;
            }
            foreach (self::ids_do_registro($registro, 'ocupacaoids') as $ocupacaoid) {
                $ocupacaoids[$ocupacaoid] = $ocupacaoid;
            }
            foreach (self::ids_do_registro($registro, 'setorids') as $setorid) {
                $setorids[$setorid] = $setorid;
            }
            foreach (self::ids_do_registro($registro, 'certificacaoids') as $certificacaoid) {
                $certificacaoids[$certificacaoid] = $certificacaoid;
            }
            foreach (self::ids_do_registro($registro, 'perfilids') as $perfilid) {
                $perfilids[$perfilid] = $perfilid;
            }
        }
        // Resolve nomes de usuários, unidades, ocupações e setores em uma
        // consulta por tabela, não uma por registro.
        $usuarios = self::nomes_usuarios(array_values($userids));
        $unidades = self::nomes_cadastro('local_gestaoacademica_unidade_curricular', array_values($unidadeids));
        $ocupacoes = self::nomes_cadastro(estrutura::TABELA_OCUPACAO, array_values($ocupacaoids));
        $setores = self::nomes_cadastro(estrutura::TABELA_SETOR, array_values($setorids));
        $certificacoes = self::nomes_cadastro(especialidades::TABELA_CERTIFICACAO, array_values($certificacaoids));
        $perfis = self::nomes_cadastro(self::TABELA_PERFIL, array_values($perfilids));
        return array_values(array_map(
            static fn(\stdClass $registro): array => self::com_vigencia(
                $registro,
                self::montar($registro, $usuarios, $unidades, $ocupacoes, $setores, $certificacoes, $perfis)
            ),
            $registros
        ));
    }

    /**
     * Registro completo de uma designação.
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
        $unidadeids = self::ids_do_registro($registro, 'unidadeids');
        return self::com_vigencia($registro, self::montar(
            $registro,
            self::nomes_usuarios([(int) $registro->userid]),
            self::nomes_cadastro('local_gestaoacademica_unidade_curricular', $unidadeids),
            self::nomes_cadastro(estrutura::TABELA_OCUPACAO, self::ids_do_registro($registro, 'ocupacaoids')),
            self::nomes_cadastro(estrutura::TABELA_SETOR, self::ids_do_registro($registro, 'setorids')),
            self::nomes_cadastro(
                especialidades::TABELA_CERTIFICACAO,
                self::ids_do_registro($registro, 'certificacaoids')
            ),
            self::nomes_cadastro(self::TABELA_PERFIL, self::ids_do_registro($registro, 'perfilids'))
        ));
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
        // As unidades didáticas são opcionais: a designação pode registrar só o
        // vínculo do docente (ocupações/setores) sem unidade em vigor.
        $unidadeids = comum::ids_array($dados['unidadeids'] ?? []);
        if ($unidadeids) {
            $existentes = $DB->get_records_list('local_gestaoacademica_unidade_curricular', 'id', $unidadeids, '', 'id');
        } else {
            $existentes = [];
        }
        if (count($existentes) !== count($unidadeids)) {
            throw new \moodle_exception('erro_docencia_unidade_invalida', 'local_gestaoacademica');
        }
        // Ocupações e setores são opcionais: a multiseleção pode ficar vazia e
        // a importação do CSV não traz as duas listas.
        $ocupacaoids = self::ids_do_payload($dados, 'ocupacaoids', $id);
        if ($ocupacaoids) {
            comum::validar_ids(
                $ocupacaoids,
                estrutura::TABELA_OCUPACAO,
                'erro_docencia_ocupacao_invalida'
            );
        }
        $setorids = self::ids_do_payload($dados, 'setorids', $id);
        if ($setorids) {
            comum::validar_ids($setorids, estrutura::TABELA_SETOR, 'erro_docencia_setor_invalida');
        }
        // Certificações do docente: multiseleção opcional do cadastro de
        // certificações (o mesmo da ocupação).
        $certificacaoids = self::ids_do_payload($dados, 'certificacaoids', $id);
        if ($certificacaoids) {
            comum::validar_ids(
                $certificacaoids,
                especialidades::TABELA_CERTIFICACAO,
                'erro_docencia_certificacao_invalida'
            );
        }
        // Perfis por competências do docente: multisseleção opcional do cadastro
        // de perfis, ao lado das certificações.
        $perfilids = self::ids_do_payload($dados, 'perfilids', $id);
        if ($perfilids) {
            comum::validar_ids($perfilids, self::TABELA_PERFIL, 'erro_docencia_perfil_invalido');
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
            'description' => trim((string) ($dados['description'] ?? '')),
            'userid' => $alvo,
            'unidadeids' => comum::ids_json($unidadeids),
            'ocupacaoids' => comum::ids_json($ocupacaoids),
            'setorids' => comum::ids_json($setorids),
            'certificacaoids' => comum::ids_json($certificacaoids),
            'perfilids' => comum::ids_json($perfilids),
            'datainicio' => $inicio,
            'datafim' => $fim,
            'timemodified' => $agora,
            'usermodified' => $autor,
        ];
        comum::aplicar_arquivado($registro, $dados);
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
     * Exclui uma designação cadastrada.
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
     * Retira um perfil por competências das designações (exclusão do perfil).
     *
     * @param int $perfilid
     * @param int $userid quem executou a exclusão
     */
    public static function remover_perfil(int $perfilid, int $userid): void {
        comum::remover_id_json(self::TABELA, 'perfilids', $perfilid, $userid);
    }

    /**
     * Unidades didáticas em que o usuário tem designação em vigor.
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
            if (!self::dentro_da_vigencia($registro, $agora)) {
                continue;
            }
            foreach (self::ids_do_registro($registro, 'unidadeids') as $unidadeid) {
                $unidades[$unidadeid] = $unidadeid;
            }
        }
        return array_values($unidades);
    }

    /**
     * Indica se o usuário tem designação em vigor agora.
     *
     * É o critério do **perfil de acesso**: o perfil docente vale da data de
     * início até o fim do dia da data de término da designação, com ou sem
     * unidade didática escolhida (a unidade habilita os eventos, não o perfil).
     *
     * @param int $userid id do usuário
     * @param int|null $agora momento de referência; null usa now()
     * @return bool
     */
    public static function vigente(int $userid, ?int $agora = null): bool {
        global $DB;
        if ($userid <= 0) {
            return false;
        }
        $agora = $agora ?? time();
        $registros = $DB->get_records(self::TABELA, ['userid' => $userid], '', 'id, datainicio, datafim');
        foreach ($registros as $registro) {
            if (self::dentro_da_vigencia($registro, $agora)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Intervalo de vigência de uma designação.
     *
     * O início é inclusivo e o término vale até o fim do dia; data de início
     * zerada conta como vigente desde sempre (registros antigos).
     *
     * @param \stdClass $registro
     * @param int $agora
     * @return bool
     */
    /**
     * Acrescenta quantas unidades didáticas estão em vigor hoje para o docente.
     *
     * O perfil de acesso vale pela **vigência** da designação; as unidades em
     * vigor são as que habilitam os eventos. A tela e o CSV mostram a contagem
     * por designação, com uma consulta por usuário na mesma requisição.
     *
     * @param \stdClass $registro
     * @param array $linha
     * @return array
     */
    private static function com_vigencia(\stdClass $registro, array $linha): array {
        static $contagem = [];
        $userid = (int) $registro->userid;
        if (!array_key_exists($userid, $contagem)) {
            $contagem[$userid] = count(self::unidades_em_vigor($userid));
        }
        $linha['unidadesemvigor'] = $contagem[$userid];
        return $linha;
    }

    /**
     * Indica se a designação vale no instante dado (término inclusivo no fim do dia).
     *
     * @param \stdClass $registro linha de _docencia
     * @param int $agora instante de referência
     * @return bool
     */
    private static function dentro_da_vigencia(\stdClass $registro, int $agora): bool {
        $inicio = (int) $registro->datainicio;
        $fim = (int) $registro->datafim + DAYSECS;
        if ($inicio > 0 && $inicio > $agora) {
            return false;
        }
        if ($fim > 0 && $agora >= $fim) {
            return false;
        }
        return true;
    }

    /**
     * Ocupações das designações em vigor do usuário.
     *
     * São elas que definem o perfil de acesso: **Docente** e **Técnico
     * acadêmico** vêm da ocupação escolhida na designação vigente, não da
     * capability de leitura (§15). As unidades didáticas em vigor continuam
     * vindo de `unidades_em_vigor()`, que não depende da ocupação.
     *
     * @param int $userid id do usuário
     * @param int|null $agora momento de referência; null usa now()
     * @return int[] ids de ocupação, sem repetição
     */
    public static function ocupacoes_em_vigor(int $userid, ?int $agora = null): array {
        global $DB;
        if ($userid <= 0) {
            return [];
        }
        $agora = $agora ?? time();
        $ocupacoes = [];
        $registros = $DB->get_records(self::TABELA, ['userid' => $userid], '', 'id, ocupacaoids, datainicio, datafim');
        foreach ($registros as $registro) {
            if (!self::dentro_da_vigencia($registro, $agora)) {
                continue;
            }
            foreach (self::ids_do_registro($registro, 'ocupacaoids') as $ocupacaoid) {
                $ocupacoes[$ocupacaoid] = $ocupacaoid;
            }
        }
        return array_values($ocupacoes);
    }

    /**
     * Indica se alguma designação vigente do usuário é para a ocupação pedida.
     *
     * A comparação é pelo **Título** da ocupação (`_ocupacao.title`), sem
     * diferenciar maiúsculas nem acentos (a ocupação digitada como "Tecnico
     * academico" também vale).
     *
     * @param int $userid id do usuário
     * @param string $ocupacao Título da ocupação
     * @param int|null $agora momento de referência; null usa now()
     * @return bool
     */
    public static function tem_ocupacao(int $userid, string $ocupacao, ?int $agora = null): bool {
        global $DB;

        $ocupacoes = self::ocupacoes_em_vigor($userid, $agora);
        if (!$ocupacoes) {
            return false;
        }
        $alvo = self::normalizar_ocupacao($ocupacao);
        if ($alvo === '') {
            return false;
        }
        [$sql, $params] = $DB->get_in_or_equal($ocupacoes, SQL_PARAMS_NAMED);
        $registros = $DB->get_records_select(estrutura::TABELA_OCUPACAO, "id {$sql}", $params, '', 'id, title');
        foreach ($registros as $registro) {
            if (self::normalizar_ocupacao((string) $registro->title) === $alvo) {
                return true;
            }
        }
        return false;
    }

    /**
     * Ocupações de perfil (Docente, Técnico acadêmico, Pedagogo e Psicopedagogo) que não existem no cadastro.
     *
     * Sem a ocupação, nenhuma designação consegue atribuir o perfil: a tela de
     * Autorizações avisa a gestão (§15). A comparação é a mesma de `tem_ocupacao()`.
     *
     * @return string[] nomes das ocupações ausentes
     */
    public static function ocupacoes_de_perfil_ausentes(): array {
        global $DB;

        $existentes = [];
        foreach ($DB->get_fieldset_select(estrutura::TABELA_OCUPACAO, 'title', '1 = 1') as $titulo) {
            $existentes[self::normalizar_ocupacao((string) $titulo)] = true;
        }
        $ausentes = [];
        foreach ([self::OCUPACAO_DOCENTE, self::OCUPACAO_TECNICO, self::OCUPACAO_PEDAGOGO,
                self::OCUPACAO_PSICOPEDAGOGO, self::OCUPACAO_GESTOR_ACADEMICO] as $ocupacao) {
            if (empty($existentes[self::normalizar_ocupacao($ocupacao)])) {
                $ausentes[] = $ocupacao;
            }
        }
        return $ausentes;
    }

    /**
     * Nome de ocupação em caixa baixa, sem acento e sem espaços nas pontas.
     *
     * @param string $valor
     * @return string
     */
    private static function normalizar_ocupacao(string $valor): string {
        $valor = trim($valor);
        if ($valor === '') {
            return '';
        }
        return \core_text::strtolower(\core_text::specialtoascii($valor));
    }

    /**
     * Ids de uma coluna JSON do registro (lista vazia quando ainda não existe).
     *
     * @param \stdClass $registro
     * @param string $campo unidadeids, ocupacaoids, setorids, certificacaoids ou perfilids
     * @return int[]
     */
    private static function ids_do_registro(\stdClass $registro, string $campo): array {
        return comum::ids_array(json_decode((string) ($registro->{$campo} ?? ''), true));
    }

    /**
     * Ids de uma lista do payload; sem a chave, preserva o que está gravado.
     *
     * @param array $dados
     * @param string $campo
     * @param int $id registro em edição (0 no cadastro novo)
     * @return int[]
     */
    private static function ids_do_payload(array $dados, string $campo, int $id): array {
        global $DB;
        if (array_key_exists($campo, $dados)) {
            return comum::ids_array($dados[$campo]);
        }
        if ($id <= 0) {
            return [];
        }
        return comum::ids_array($DB->get_field(self::TABELA, $campo, ['id' => $id]));
    }

    /**
     * Converte a data do formulário (`aaaa-mm-dd` ou `dd/mm/aaaa`) em timestamp.
     *
     * @param mixed $valor
     * @return int 0 quando a data está vazia ou é inválida
     */
    private static function timestamp_data($valor): int {
        $texto = trim((string) $valor);
        if ($texto === '') {
            return 0;
        }
        // A conversão única de `comum` (§16) cobre as duas formas da tela; o
        // `strtotime` continua aceitando as datas sem zero à esquerda que o CSV
        // antigo permitia.
        $ts = comum::data_timestamp_ou_nulo($texto);
        if ($ts === null) {
            if (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $texto, $partes)) {
                $texto = $partes[3] . '-' . $partes[2] . '-' . $partes[1];
            }
            $ts = strtotime($texto . ' 00:00:00');
        }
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
     * Título de cada registro de um cadastro, em uma consulta.
     *
     * Serve para as unidades didáticas, as ocupações e os setores, que
     * identificam o registro pelo Título (§6).
     *
     * @param string $tabela
     * @param int[] $ids
     * @return array<int, string>
     */
    private static function nomes_cadastro(string $tabela, array $ids): array {
        global $DB;
        if (!$ids) {
            return [];
        }
        $saida = [];
        foreach ($DB->get_records_list($tabela, 'id', $ids, '', 'id, title') as $registro) {
            $saida[(int) $registro->id] = (string) $registro->title;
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
    private static function montar(
        \stdClass $registro,
        array $usuarios,
        array $unidades,
        array $ocupacoes = [],
        array $setores = [],
        array $certificacoes = [],
        array $perfis = []
    ): array {
        $userid = (int) $registro->userid;
        $unidadeids = self::ids_do_registro($registro, 'unidadeids');
        $ocupacaoids = self::ids_do_registro($registro, 'ocupacaoids');
        $setorids = self::ids_do_registro($registro, 'setorids');
        $certificacaoids = self::ids_do_registro($registro, 'certificacaoids');
        $perfilids = self::ids_do_registro($registro, 'perfilids');
        $inicio = (int) $registro->datainicio;
        $fim = (int) $registro->datafim;
        return [
            'id' => (int) $registro->id,
            'title' => (string) $registro->title,
            'name' => (string) $registro->title,
            'description' => (string) ($registro->description ?? ''),
            'userid' => $userid,
            'usuario' => (string) ($usuarios[$userid]['usuario'] ?? ('#' . $userid)),
            'email' => (string) ($usuarios[$userid]['email'] ?? ''),
            'unidadeids' => $unidadeids,
            'unidades' => array_values(array_map(
                static fn(int $id): string => (string) ($unidades[$id] ?? ('#' . $id)),
                $unidadeids
            )),
            'ocupacaoids' => $ocupacaoids,
            'ocupacoes' => array_values(array_map(
                static fn(int $id): string => (string) ($ocupacoes[$id] ?? ('#' . $id)),
                $ocupacaoids
            )),
            'setorids' => $setorids,
            'setores' => array_values(array_map(
                static fn(int $id): string => (string) ($setores[$id] ?? ('#' . $id)),
                $setorids
            )),
            'certificacaoids' => $certificacaoids,
            'certificacoes' => array_values(array_map(
                static fn(int $id): string => (string) ($certificacoes[$id] ?? ('#' . $id)),
                $certificacaoids
            )),
            'perfilids' => $perfilids,
            'perfis' => array_values(array_map(
                static fn(int $id): string => (string) ($perfis[$id] ?? ('#' . $id)),
                $perfilids
            )),
            'datainicio' => $inicio,
            'datafim' => $fim,
            // Datas já no formato do input type=date, sem depender do fuso do navegador.
            'datainicioiso' => $inicio > 0 ? date('Y-m-d', $inicio) : '',
            'datafimiso' => $fim > 0 ? date('Y-m-d', $fim) : '',
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
            'arquivado' => !empty($registro->arquivado),
        ];
    }
}
