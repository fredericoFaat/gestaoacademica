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

namespace local_gestaoacademica\local;

/**
 * Trilha de auditoria das gravações do plugin (AGENTS.md §10 e §16).
 *
 * Cada registro guarda quem gravou, o quê, quando e o payload em JSON canônico.
 * O hash encadeia o registro ao anterior: alterar uma linha antiga invalida a
 * cadeia a partir dela, o que permite conferir a integridade do histórico sem
 * guardar cópia dos dados pessoais.
 *
 * A cadeia tem quatro formatos, identificados por `versao` (GA-09):
 * - **1** — SHA-256 sem a descrição. É o formato das linhas anteriores ao
 *   `versao`; elas não são reescritas (refazer o hash apagaria a prova de que a
 *   descrição não entrava na conta);
 * - **2** — SHA-256 com a descrição na cadeia;
 * - **3** — HMAC-SHA-256 com a descrição (formato legado, sem autenticar a versão);
 * - **4** — HMAC-SHA-256 que autentica a versão e todos os campos da linha.
 *   A chave vem do `config.php` (`$CFG->local_gestaoacademica_auditoria_secret`)
 *   ou, quando ele não a define, de uma chave de 256 bits gerada na primeira
 *   gravação e guardada em `config_plugins` (`auditoria_secret`). Uma chave não
 *   é gerada quando já existem linhas HMAC: sem a chave original o histórico
 *   deixa de ser verificável.
 *
 * `validar()` percorre a cadeia inteira e aponta onde ela quebra; o CLI
 * `cli/auditoria_validar.php` expõe o mesmo resultado para quem opera o site.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class auditoria {
    /** Nome da tabela da trilha. */
    public const TABELA = 'local_gestaoacademica_auditoria';

    /** Versão do hash que inclui a `description` na cadeia. */
    public const VERSAO_DESCRICAO = 2;

    /** Formato legado HMAC-SHA-256 que não autentica a versão. */
    public const VERSAO_HMAC = 3;

    /** Formato HMAC-SHA-256 atual, que autentica a versão. */
    public const VERSAO_HMAC_ATUAL = 4;

    /** Quantidade máxima de quebras detalhadas devolvidas por `validar()`. */
    private const MAX_QUEBRAS = 200;

    /** Linhas lidas por vez no validador. */
    private const LOTE_VALIDACAO = 500;

    /** Configuração onde fica o último resultado da validação, lido pela Gestão. */
    public const CONFIG_VALIDACAO = 'auditoria_validacao';

    /** Quebras guardadas na configuração (o aviso da Gestão mostra as primeiras). */
    private const MAX_QUEBRAS_GESTAO = 10;

    /** Hash usado como elo inicial da cadeia (antes do primeiro registro). */
    private const HASH_INICIAL = '0000000000000000000000000000000000000000000000000000000000000000';

    /** Recurso do lock que serializa a escrita na cadeia. */
    private const LOCK_RECURSO = 'auditoria';
    /** Espera (segundos) pelo lock que serializa a escrita na cadeia. */
    private const LOCK_ESPERA = 10;

    /**
     * Locks mantidos até o fim da requisição quando a trilha entra numa transação.
     *
     * @var array
     */
    private static array $locks = [];

    /**
     * Chave já resolvida na requisição (o validador recalcula muitos hashes).
     *
     * @var string|null
     */
    private static ?string $segredo = null;

    /**
     * Indica se o release dos locks pendentes já foi registrado no shutdown.
     *
     * @var bool
     */
    private static bool $shutdownregistrado = false;

    /**
     * Grava um registro de auditoria e devolve o id criado.
     *
     * A escrita é serializada por um lock do Moodle: o elo anterior é lido e o
     * novo registro gravado dentro do mesmo lock e da mesma transação delegada.
     * Sem ele, duas gravações simultâneas leriam o mesmo último hash e a cadeia
     * se ramificaria (dois registros apontando para o mesmo elo).
     *
     * Quando já existe transação aberta (o serviço está no meio da gravação dele,
     * como a programação), a linha entra nessa transação e o commit só acontece
     * com a alteração: ou as duas ficam, ou nenhuma fica (GA-09). Nesse caso o
     * lock é mantido até o fim da requisição — antes do commit, outra requisição
     * leria um elo que ainda não existe e a cadeia se ramificaria.
     *
     * @param string $action ação executada (salvar, excluir, importar...)
     * @param string $entity tipo do registro afetado (grupo, setor, enquete...)
     * @param int $itemid id do registro afetado, 0 quando não houver
     * @param string $description descrição legível da ação
     * @param array $dados payload gravado, apenas ids e valores de cadastro
     * @param int $userid usuário que executou a ação
     * @return int id do registro de auditoria
     */
    public static function registrar(
        string $action,
        string $entity,
        int $itemid,
        string $description,
        array $dados,
        int $userid
    ): int {
        global $DB;

        // Com um lock já mantido por esta requisição (trilha dentro da transação de
        // quem chamou), a escrita seguinte não pega outro: o recurso é o mesmo e o
        // pedido repetido falharia com `erro_auditoria_ocupada`. A serialização da
        // requisição já está garantida pelo lock em vigor.
        $lock = null;
        if (!self::$locks) {
            $fabrica = \core\lock\lock_config::get_lock_factory('local_gestaoacademica');
            $lock = $fabrica->get_lock(self::LOCK_RECURSO, self::LOCK_ESPERA);
            if (!$lock) {
                throw new \moodle_exception('erro_auditoria_ocupada', 'local_gestaoacademica');
            }
        }

        $propria = false;
        $transacao = null;
        if (!$DB->is_transaction_started()) {
            $propria = true;
            $transacao = $DB->start_delegated_transaction();
        } else if ($lock !== null) {
            self::manter_lock($lock);
            $lock = null;
        }

        try {
            $anterior = self::hash_anterior();
            $timecreated = time();
            // JSON canônico: chaves ordenadas, para o mesmo payload gerar sempre o mesmo hash.
            $json = self::json_canonico($dados);
            $segredo = self::segredo();
            if (!self::segredo_valido($segredo)) {
                throw new \moodle_exception('erro_auditoria_chave_ausente', 'local_gestaoacademica');
            }
            $versao = self::VERSAO_HMAC_ATUAL;
            $hash = self::hash([
                'hashanterior' => $anterior,
                'userid' => (string) $userid,
                'action' => $action,
                'entity' => $entity,
                'itemid' => (string) $itemid,
                'timecreated' => (string) $timecreated,
                'description' => $description,
                'dados' => $json,
            ], $versao);

            $id = $DB->insert_record(self::TABELA, (object) [
                'action' => $action,
                'entity' => $entity,
                'itemid' => $itemid,
                'description' => $description,
                'dados' => $json,
                'userid' => $userid,
                'timecreated' => $timecreated,
                'versao' => $versao,
                'hash' => $hash,
                'hashanterior' => $anterior,
            ]);

            if ($propria) {
                $transacao->allow_commit();
            }
            return (int) $id;
        } catch (\Throwable $e) {
            if ($propria && $transacao !== null && $transacao->is_disposed() === false) {
                $transacao->rollback($e);
            }
            throw $e;
        } finally {
            if ($lock !== null) {
                $lock->release();
            }
        }
    }

    /**
     * Confere a cadeia inteira da trilha.
     *
     * Para cada linha, recalcula o hash com o formato da `versao` gravada e
     * confere o elo com a linha anterior. Devolve os totais e a lista das quebras
     * (até `MAX_QUEBRAS`), para o operador saber se o histórico foi alterado.
     *
     * @return array{ok: bool, total: int, quebras: array, truncado: bool}
     */
    public static function validar(): array {
        global $DB;

        $segredo = self::segredo();
        $anterior = self::HASH_INICIAL;
        $ultimo = 0;
        $total = 0;
        $quebras = [];
        $truncado = false;

        while (true) {
            $registros = $DB->get_records_select(
                self::TABELA,
                'id > :ultimo',
                ['ultimo' => $ultimo],
                'id ASC',
                '*',
                0,
                self::LOTE_VALIDACAO
            );
            if (!$registros) {
                break;
            }
            foreach ($registros as $registro) {
                $total++;
                $ultimo = (int) $registro->id;
                $versao = (int) ($registro->versao ?? 1);
                $motivos = [];

                if ((string) $registro->hashanterior !== $anterior) {
                    $motivos[] = 'elo';
                }
                if ($versao < 1 || $versao > self::VERSAO_HMAC_ATUAL) {
                    $motivos[] = 'versao';
                } else if ($ultimo > self::legado_ate_id() && $versao !== self::VERSAO_HMAC_ATUAL) {
                    // A política de versão fica no config.php, fora do banco, para
                    // impedir downgrade de uma linha HMAC ainda não ancorada.
                    $motivos[] = 'versao';
                } else if ($versao >= self::VERSAO_HMAC && !self::segredo_valido($segredo)) {
                    // Sem a chave não dá para recalcular o HMAC; o elo continua conferido.
                    $motivos[] = 'semchave';
                } else {
                    $esperado = self::hash([
                        'hashanterior' => (string) $registro->hashanterior,
                        'userid' => (string) $registro->userid,
                        'action' => (string) $registro->action,
                        'entity' => (string) $registro->entity,
                        'itemid' => (string) $registro->itemid,
                        'timecreated' => (string) $registro->timecreated,
                        'description' => (string) ($registro->description ?? ''),
                        'dados' => (string) ($registro->dados ?? ''),
                    ], $versao);
                    if (!hash_equals($esperado, (string) $registro->hash)) {
                        $motivos[] = 'hash';
                    }
                }

                if ($motivos) {
                    if (count($quebras) < self::MAX_QUEBRAS) {
                        $quebras[] = [
                            'id' => (int) $registro->id,
                            'action' => (string) $registro->action,
                            'entity' => (string) $registro->entity,
                            'itemid' => (int) $registro->itemid,
                            'versao' => $versao,
                            'motivos' => $motivos,
                        ];
                    } else {
                        $truncado = true;
                    }
                }

                // O elo seguinte é conferido contra o hash **gravado**, mesmo quando
                // esta linha quebrou: assim o validador encontra todas as quebras.
                $anterior = (string) $registro->hash;
            }
            if (count($registros) < self::LOTE_VALIDACAO) {
                break;
            }
        }

        return [
            'ok' => !$quebras,
            'total' => $total,
            'quebras' => $quebras,
            'truncado' => $truncado,
        ];
    }

    /**
     * Valida um elo individual antes de publicá-lo no destino externo.
     *
     * @param object $registro linha da tabela de auditoria
     * @param string $hashanterior esperado a partir do cursor remoto/local
     * @return bool
     */
    public static function validar_registro(object $registro, string $hashanterior): bool {
        $versao = (int) ($registro->versao ?? 1);
        if (
            $versao < 1 || $versao > self::VERSAO_HMAC_ATUAL
                || ((int) $registro->id > self::legado_ate_id() && $versao !== self::VERSAO_HMAC_ATUAL)
                || !hash_equals($hashanterior, (string) ($registro->hashanterior ?? ''))
        ) {
            return false;
        }
        $segredo = self::segredo();
        if ($versao >= self::VERSAO_HMAC && !self::segredo_valido($segredo)) {
            return false;
        }
        $esperado = self::hash([
            'hashanterior' => (string) $registro->hashanterior,
            'userid' => (string) $registro->userid,
            'action' => (string) $registro->action,
            'entity' => (string) $registro->entity,
            'itemid' => (string) $registro->itemid,
            'timecreated' => (string) $registro->timecreated,
            'description' => (string) ($registro->description ?? ''),
            'dados' => (string) ($registro->dados ?? ''),
        ], $versao);
        return hash_equals($esperado, (string) ($registro->hash ?? ''));
    }

    /**
     * Grava o último resultado da validação na configuração do plugin.
     *
     * A tarefa agendada e o CLI chamam este método para a Gestão mostrar o aviso de
     * cadeia quebrada sem varrer a trilha a cada carga da página: a varredura custa
     * uma leitura da tabela inteira e não pode acontecer em toda requisição.
     *
     * Guarda apenas o resumo e as primeiras quebras — ids e ações, sem dados
     * pessoais (§16).
     *
     * @param array $resultado retorno de `validar()`
     * @param string $origem quem validou (tarefa, cli, manual)
     */
    public static function registrar_resultado(array $resultado, string $origem = 'manual'): void {
        $quebras = array_slice($resultado['quebras'], 0, self::MAX_QUEBRAS_GESTAO);
        // Todas as quebras sendo `semchave` não é adulteração: é a chave do HMAC
        // ausente do config.php. O aviso da Gestão muda de texto nesse caso.
        $semchave = $quebras !== [];
        foreach ($quebras as $quebra) {
            if (array_diff($quebra['motivos'], ['semchave']) !== []) {
                $semchave = false;
                break;
            }
        }
        set_config(self::CONFIG_VALIDACAO, json_encode([
            'ok' => (bool) $resultado['ok'],
            'total' => (int) $resultado['total'],
            'totalquebras' => count($resultado['quebras']),
            'truncado' => (bool) $resultado['truncado'],
            'semchave' => $semchave,
            'quebras' => $quebras,
            'verificadaem' => time(),
            'origem' => $origem,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'local_gestaoacademica');
    }

    /**
     * Último resultado gravado por `registrar_resultado()`, ou null quando a cadeia
     * ainda não foi validada desde a instalação/atualização.
     *
     * @return array|null
     */
    public static function ultima_validacao(): ?array {
        $json = get_config('local_gestaoacademica', self::CONFIG_VALIDACAO);
        if (!is_string($json) || $json === '') {
            return null;
        }
        $dados = json_decode($json, true);
        if (!is_array($dados) || !array_key_exists('ok', $dados)) {
            return null;
        }
        return $dados;
    }

    /**
     * Entidade única da trilha para um registro de serviço.
     *
     * Os serviços usam nomes curtos ('tipo', 'modalidade', 'vinculo') que existem em
     * mais de uma tabela: tipo de enquete, de competência, de agenda, de
     * aviso e de lista de presença convivem com o mesmo id. Como `listar()`
     * filtra só por entidade e id, gravar o nome curto faz o histórico de um
     * cadastro mostrar linhas de outro. A trilha grava então o nome único da
     * tabela lógica.
     *
     * O drawer de detalhes (`DetalhesDrawer.svelte`) tem o mesmo mapa, em
     * `entidadeDaTrilha()`: um lado não muda sem o outro.
     *
     * Registros antigos continuam com o nome curto — reescrevê-los quebraria a
     * cadeia, que inclui `entity` no hash.
     *
     * @param string $dominio área dona do registro (enquete, competencia, ...)
     * @param string $entidade nome usado pelo serviço
     * @return string entidade única gravada na trilha
     */
    public static function entidade(string $dominio, string $entidade): string {
        $mapa = [
            // O tipo da enquete é a **modalidade de fluxo** (tabela `_fluxo_tipo`): a
            // trilha grava `fluxo_tipo` como nas demais modalidades. As linhas
            // antigas continuam com `enquete_tipo` — reescrevê-las quebraria a
            // cadeia, que inclui `entity`.
            'enquete' => ['tipo' => 'fluxo_tipo', 'modalidade' => 'enquete_modalidade', 'enquete' => 'enquete'],
            'competencia' => [
                'competencia' => 'competencia',
                'perfil' => 'perfil',
                'funcao_cognitiva' => 'funcao_cognitiva',
            ],
            'programacao' => [
                'agenda' => 'agenda',
                'modalidade' => 'horario_modalidade',
                'programacao' => 'programacao',
            ],
            // O aviso não tem tipo próprio: a modalidade escolhe uma modalidade de fluxo
            // (entidade `fluxo_tipo`) e só a modalidade e o aviso têm trilha aqui.
            'publicacao' => [
                'modalidade' => 'publicacao_modalidade',
                'publicacao' => 'publicacao',
            ],
            'informe' => [
                'tipo' => 'fluxo_tipo',
                'modalidade' => 'informe_modalidade',
                'informe' => 'informe',
            ],
            // O tipo da lista também é uma **modalidade de fluxo**. A etapa Motivo de
            // ausência grava o tempo limite em `_lista_presenca_tipo`.
            'lista_presenca' => [
                'tipo' => 'fluxo_tipo',
                'motivo' => 'lista_presenca_tipo',
                'lista' => 'lista_presenca',
            ],
            // O diário tem modalidade própria; o tipo dele também é uma modalidade
            // de fluxo, e a trilha do registro fica na entidade `diario`.
            'diario' => [
                'tipo' => 'fluxo_tipo',
                'diario' => 'diario',
            ],
            'curriculo' => ['vinculo' => 'curriculo_vinculo'],
            'estrutura' => ['vinculo' => 'estrutura_vinculo'],
        ];
        return $mapa[$dominio][$entidade] ?? $entidade;
    }

    /**
     * Lista o histórico de um registro, do mais recente para o mais antigo.
     *
     * @param string $entity tipo do registro (grupo, setor, enquete...)
     * @param int $itemid id do registro
     * @param int $limite máximo de linhas
     * @return array registros com o nome do usuário resolvido
     */
    public static function listar(string $entity, int $itemid, int $limite = 20): array {
        global $DB;

        $sql = "SELECT a.id, a.action, a.entity, a.itemid, a.description, a.timecreated, a.hash, a.hashanterior,
                       a.userid, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic,
                       u.middlename, u.alternatename
                  FROM {" . self::TABELA . "} a
             LEFT JOIN {user} u ON u.id = a.userid
                 WHERE a.entity = :entity AND a.itemid = :itemid
              ORDER BY a.id DESC";
        $registros = $DB->get_records_sql($sql, ['entity' => $entity, 'itemid' => $itemid], 0, $limite);

        $historico = [];
        foreach ($registros as $registro) {
            $historico[] = [
                'id' => (int) $registro->id,
                'action' => $registro->action,
                'entity' => $registro->entity,
                'itemid' => (int) $registro->itemid,
                'description' => (string) ($registro->description ?? ''),
                'timecreated' => (int) $registro->timecreated,
                'hash' => $registro->hash,
                'hashanterior' => $registro->hashanterior,
                'usuario' => $registro->userid
                    ? fullname($registro)
                    : get_string('usuario_removido', 'local_gestaoacademica'),
            ];
        }
        return $historico;
    }

    /**
     * Chave HMAC persistente do site.
     *
     * A ordem de precedência é:
     * 1. a chave do `config.php` (`$CFG->local_gestaoacademica_auditoria_secret`),
     *    que mantém a chave fora do banco nas instalações que já a configuram;
     * 2. a chave guardada em `config_plugins` (`local_gestaoacademica` /
     *    `auditoria_secret`), gerada automaticamente e reutilizada nas próximas
     *    execuções;
     * 3. a geração de uma chave nova, **somente** quando a trilha não tem nenhuma
     *    linha HMAC. Com histórico HMAC, uma chave diferente não recupera a
     *    verificação dos registros anteriores e a gravação é recusada.
     *
     * A geração roda sob um lock do Moodle: duas requisições simultâneas não
     * podem criar chaves diferentes e sobrescrever a primeira (a chave perdida
     * invalidaria as linhas já gravadas com ela).
     *
     * @return string chave válida ou string vazia quando não há como recuperá-la
     */
    private static function segredo(): string {
        global $CFG;

        // Uma resolução por requisição: sem isso o validador tentaria o lock e a
        // consulta de histórico para cada linha da cadeia.
        if (self::$segredo !== null) {
            return self::$segredo;
        }

        if (isset($CFG->local_gestaoacademica_auditoria_secret)) {
            $segredo = (string) $CFG->local_gestaoacademica_auditoria_secret;
            if (self::segredo_valido($segredo)) {
                return self::$segredo = $segredo;
            }
        }

        $segredo = get_config('local_gestaoacademica', 'auditoria_secret');
        if (is_string($segredo) && self::segredo_valido($segredo)) {
            return self::$segredo = $segredo;
        }

        // A chave vazia não fica em cache: a instalação pode receber a chave
        // logo depois (config.php ou gravação concorrente) e a próxima chamada
        // precisa enxergá-la.
        return self::gerar_segredo();
    }

    /**
     * Gera e guarda a chave HMAC, se a instalação ainda não tem histórico HMAC.
     *
     * @return string chave criada (ou já existente) ou string vazia
     */
    private static function gerar_segredo(): string {
        $fabrica = \core\lock\lock_config::get_lock_factory('local_gestaoacademica');
        $lock = $fabrica->get_lock('auditoria_secret', self::LOCK_ESPERA);

        if (!$lock) {
            return '';
        }

        try {
            // Outra requisição pode ter gravado a chave enquanto esperávamos.
            $segredo = get_config('local_gestaoacademica', 'auditoria_secret');
            if (is_string($segredo) && self::segredo_valido($segredo)) {
                return $segredo;
            }

            // Com histórico HMAC, gerar outra chave não recupera o que já existe.
            if (self::tem_registros_hmac()) {
                return '';
            }

            $segredo = bin2hex(random_bytes(32));
            set_config('auditoria_secret', $segredo, 'local_gestaoacademica');

            return $segredo;
        } finally {
            $lock->release();
        }
    }

    /**
     * Indica se a trilha já tem linhas HMAC, que exigem a chave original.
     *
     * @return bool
     */
    private static function tem_registros_hmac(): bool {
        global $DB;

        if (!$DB->get_manager()->table_exists(self::TABELA)) {
            return false;
        }

        return $DB->record_exists_select(
            self::TABELA,
            'versao >= :versao',
            ['versao' => self::VERSAO_HMAC]
        );
    }

    /**
     * Indica se a chave tem o mínimo de 256 bits documentado.
     *
     * @param string $segredo
     * @return bool
     */
    private static function segredo_valido(string $segredo): bool {
        return strlen($segredo) >= 64;
    }

    /**
     * ID máximo legado, definido no config.php antes da ativação em bases antigas.
     */
    private static function legado_ate_id(): int {
        global $CFG;
        return max(0, (int) ($CFG->local_gestaoacademica_auditoria_legado_ate_id ?? 0));
    }

    /**
     * Devolve a chave HMAC para a assinatura dos checkpoints remotos.
     */
    public static function chave_checkpoint(): string {
        $segredo = self::segredo();
        if (!self::segredo_valido($segredo)) {
            throw new \moodle_exception('erro_auditoria_chave_ausente', 'local_gestaoacademica');
        }
        return $segredo;
    }

    /**
     * Hash de um registro, no formato da versão pedida.
     *
     * @param array $campos campos do registro (hashanterior, userid, action, entity, itemid,
     *                      timecreated, description, dados)
     * @param int $versao 1–4, conforme os formatos documentados acima
     * @return string
     */
    private static function hash(array $campos, int $versao): string {
        if ($versao >= self::VERSAO_HMAC_ATUAL) {
            // JSON com nomes de campo evita ambiguidades de separadores e
            // autentica a versão junto com todos os atributos persistidos.
            $envelope = [
                'versao' => $versao,
                'hashanterior' => (string) $campos['hashanterior'],
                'userid' => (string) $campos['userid'],
                'action' => (string) $campos['action'],
                'entity' => (string) $campos['entity'],
                'itemid' => (string) $campos['itemid'],
                'timecreated' => (string) $campos['timecreated'],
                'description' => (string) $campos['description'],
                'dados' => (string) $campos['dados'],
            ];
            return hash_hmac('sha256', self::json_canonico($envelope), self::segredo());
        }

        $partes = [
            (string) $campos['hashanterior'],
            (string) $campos['userid'],
            (string) $campos['action'],
            (string) $campos['entity'],
            (string) $campos['itemid'],
            (string) $campos['timecreated'],
        ];
        if ($versao >= self::VERSAO_DESCRICAO) {
            $partes[] = (string) $campos['description'];
        }
        $partes[] = (string) $campos['dados'];
        $texto = implode('|', $partes);
        if ($versao >= self::VERSAO_HMAC) {
            return hash_hmac('sha256', $texto, self::segredo());
        }
        return hash('sha256', $texto);
    }

    /**
     * Mantém o lock até o fim da requisição (trilha dentro de outra transação).
     *
     * @param \core\lock\lock $lock
     */
    private static function manter_lock(\core\lock\lock $lock): void {
        self::$locks[] = $lock;
        if (self::$shutdownregistrado) {
            return;
        }
        self::$shutdownregistrado = true;
        register_shutdown_function(static function (): void {
            foreach (self::$locks as $pendente) {
                $pendente->release();
            }
            self::$locks = [];
        });
    }

    /**
     * Hash do último registro da cadeia, ou o elo inicial quando a trilha está vazia.
     *
     * @return string
     */
    private static function hash_anterior(): string {
        global $DB;

        $ultimos = $DB->get_records(self::TABELA, null, 'id DESC', 'id, hash', 0, 1);
        if (!$ultimos) {
            return self::HASH_INICIAL;
        }
        $ultimo = reset($ultimos);
        return (string) $ultimo->hash;
    }

    /**
     * Serializa o payload com as chaves ordenadas, para o hash ser reproduzível.
     *
     * @param array $dados
     * @return string
     */
    private static function json_canonico(array $dados): string {
        self::ordenar($dados);
        $json = json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $json === false ? '{}' : $json;
    }

    /**
     * Ordena as chaves de arrays associativos recursivamente (listas mantêm a ordem).
     *
     * @param array $dados passado por referência
     */
    private static function ordenar(array &$dados): void {
        $associativo = array_keys($dados) !== range(0, count($dados) - 1);
        if ($associativo) {
            ksort($dados);
        }
        foreach ($dados as &$valor) {
            if (is_array($valor)) {
                self::ordenar($valor);
            }
        }
        unset($valor);
    }
}
