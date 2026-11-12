<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_gestaoacademica\local\servicos;

/**
 * Parecer cognitivo orientado por evidência (nível 3 do desenho de emissão).
 *
 * O sistema **só** monta o snapshot das evidências e o tipo de indício; o texto
 * interpretativo é sempre do professor e nunca é preenchido aqui. Nada nesta
 * classe emite rótulo de déficit, transtorno ou qualquer classificação clínica:
 * guarda o indício, os números que estavam na tela e a leitura humana.
 *
 * Convivência com `_neuro_parecer` (texto livre do estudante inteiro): esta
 * tabela é por estudante + função (0 = visão geral) e carrega indício,
 * encaminhamento e snapshot imutável das evidências.
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cognitivo_parecer {
    /** Entidade da trilha de auditoria (§10). */
    public const ENTIDADE = 'cognitivo_parecer';

    /** Tipos de indício que as evidências podem classificar. */
    public const TIPOS = ['persistente', 'situacional', 'sem-indicio', 'sem-dados'];

    /** Situações do parecer: rascunho só o autor vê; arquivado fica na trilha. */
    public const STATUS = ['rascunho', 'publicado', 'arquivado'];

    /** Encaminhamentos possíveis, todos de investigação — nenhum é diagnóstico. */
    public const ENCAMINHAMENTOS = ['investigar', 'monitorar', 'revisar_condicoes', 'manter', 'outro'];

    /**
     * Snapshot das evidências que sustentam o parecer.
     *
     * Reaproveita `cognitivo::painel()` de propósito: o indício, as comparações
     * contextuais, a série e os itens são os mesmos números que o professor vê no
     * painel. Nada é recalculado depois da gravação.
     *
     * @param int $userid estudante avaliado
     * @param int $funcaoid função cognitiva (0 = visão geral do estudante)
     * @return array
     */
    public static function evidencias(int $userid, int $funcaoid = 0): array {
        $painel = cognitivo::painel($userid);
        $resumo = $painel['resumo'];
        $baseindicio = [
            'tipo' => 'sem-indicio',
            'marcador' => null,
            'com' => null,
            'sem' => null,
            'ncom' => 0,
            'nsem' => 0,
            'delta' => null,
            'erropadrao' => null,
            'referencia' => $resumo['percentual'],
            'limiar' => $resumo['limiar'],
            'minfuncao' => $resumo['minfuncao'],
            'minrespostaslado' => $resumo['minrespostas'],
            'minocasioes' => $resumo['minocasioes'],
        ];
        $modelo = [
            'versao_painel' => '1.0',
            'fonte_theta' => 'tri_medida',
            'ajustado_por_dificuldade' => true,
            'estado_traco' => null,
        ];

        if ($funcaoid <= 0) {
            return [
                'escopo' => 'geral',
                'estudante' => $painel['usuario'],
                'resumo_funcao' => null,
                'resumo_geral' => [
                    'percentual' => $resumo['percentual'],
                    'tentativas' => $resumo['tentativas'],
                    'respostas' => $resumo['respostas'],
                    'funcoesmedidas' => $resumo['funcoesmedidas'],
                    'indicios' => $resumo['indicios'],
                ],
                'indicio' => $baseindicio,
                'comparacoes_contextuais' => [],
                'serie_resumida' => [],
                'itens_destaque' => [],
                'indicios' => $painel['indicios'],
                'modelo' => $modelo,
            ];
        }

        $funcao = null;
        foreach ($painel['funcoes'] as $item) {
            if ((int) $item['id'] === $funcaoid) {
                $funcao = $item;
                break;
            }
        }
        if (!$funcao) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $indicio = array_merge($baseindicio, [
            'tipo' => (string) $funcao['indicio'],
            'sem' => $funcao['percentual'],
            'nsem' => (int) $funcao['respostas'],
        ]);
        foreach ($painel['indicios'] as $entrada) {
            if ((int) $entrada['funcaoid'] !== $funcaoid) {
                continue;
            }
            $indicio = array_merge($indicio, array_intersect_key($entrada, array_flip([
                'tipo', 'marcador', 'com', 'sem', 'ncom', 'nsem', 'delta', 'erropadrao', 'referencia',
            ])));
            $indicio['residual'] = $entrada['residual'] ?? null;
            break;
        }

        $serie = array_slice($funcao['serie'], -10);
        $serie = array_map(static function (array $ponto): array {
            return [
                'time' => (int) $ponto['time'],
                'percentual' => $ponto['percentual'],
                'respostas' => (int) $ponto['respostas'],
                'theta' => $ponto['theta'],
                'comcontexto' => !empty($ponto['comcontexto']),
                'marcadores' => array_values((array) $ponto['marcadores']),
                'residuo' => $ponto['residuo'] ?? null,
            ];
        }, $serie);

        // Itens em que a função é mobilizada, dos mais difíceis para os mais fáceis.
        $itens = [];
        foreach ($painel['itens'] as $item) {
            foreach ($item['funcoes'] as $relacionada) {
                if ((int) $relacionada['id'] !== $funcaoid) {
                    continue;
                }
                $itens[] = [
                    'questionid' => (int) $item['questionid'],
                    'nome' => (string) $item['nome'],
                    'b' => $item['b'],
                    'percentual' => $item['percentual'],
                    'ocasioes' => (int) $item['ocasioes'],
                ];
                continue 2;
            }
        }
        usort($itens, static function (array $a, array $b): int {
            if ($a['b'] === null && $b['b'] === null) {
                return strcasecmp($a['nome'], $b['nome']);
            }
            if ($a['b'] === null) {
                return 1;
            }
            if ($b['b'] === null) {
                return -1;
            }
            return $b['b'] <=> $a['b'];
        });

        $traco = $funcao['traco'] ?? null;
        if ($traco) {
            $modelo['estado_traco'] = [
                'valido' => !empty($traco['valido']),
                'ocasioes' => (int) $traco['ocasioes'],
                'tau' => $traco['tau'],
                'tau_ep' => $traco['tau_ep'],
                'tau_banda' => $traco['tau_banda'],
                'tendencia' => $traco['tendencia'],
                'tendencia_ep' => $traco['tendencia_ep'],
                'tendencia_banda' => $traco['tendencia_banda'],
                'ridgefator' => $traco['ridgefator'],
                'noborda' => !empty($traco['noborda']),
            ];
        }

        return [
            'escopo' => 'funcao',
            'estudante' => $painel['usuario'],
            'resumo_funcao' => [
                'nome' => (string) $funcao['nome'],
                'sigla' => (string) $funcao['sigla'],
                'percentual' => $funcao['percentual'],
                'respostas' => (int) $funcao['respostas'],
                'ocasioes' => (int) $funcao['ocasioes'],
                'percentual_global_estudante' => $resumo['percentual'],
                'tendencia' => $funcao['tendencia'],
            ],
            'resumo_geral' => null,
            'indicio' => $indicio,
            'comparacoes_contextuais' => array_values($funcao['marcadores']),
            'serie_resumida' => $serie,
            'itens_destaque' => array_slice($itens, 0, 5),
            'indicios' => $painel['indicios'],
            'modelo' => $modelo,
        ];
    }

    /**
     * Pareceres do estudante, do mais recente para o mais antigo.
     *
     * @param int $userid estudante
     * @param bool $incluirarquivados inclui os arquivados (auditoria)
     * @return array
     */
    public static function listar(int $userid, bool $incluirarquivados = false): array {
        global $DB;

        // A tabela da função cognitiva usa `title`/`sigla` (não `name`/`code`).
        $sql = "SELECT p.*, f.title AS funcaonome, f.sigla AS funcaocodigo
                  FROM {local_gestaoacademica_cognitivo_parecer} p
             LEFT JOIN {local_gestaoacademica_funcao_cognitiva} f ON f.id = p.funcaoid
                 WHERE p.userid = :userid";
        $parametros = ['userid' => $userid];
        if (!$incluirarquivados) {
            $sql .= " AND p.status <> :arquivado";
            $parametros['arquivado'] = 'arquivado';
        }
        $sql .= ' ORDER BY p.timemodified DESC, p.id DESC';
        $registros = $DB->get_records_sql($sql, $parametros);
        if (!$registros) {
            return [];
        }

        $autores = $DB->get_records_list('user', 'id', array_values(array_unique(
            array_map(static fn($registro): int => (int) $registro->usermodified, $registros)
        )), '', 'id, firstname, lastname, firstnamephonetic, lastnamephonetic, middlename, alternatename');

        $saida = [];
        foreach ($registros as $registro) {
            $autor = $autores[(int) $registro->usermodified] ?? null;
            $saida[] = [
                'id' => (int) $registro->id,
                'funcaoid' => (int) $registro->funcaoid,
                'funcaonome' => (string) ($registro->funcaonome ?? ''),
                'funcaosigla' => (string) ($registro->funcaocodigo ?? ''),
                'tipoindicio' => (string) $registro->tipoindicio,
                'marcador' => (string) $registro->marcador,
                'interpretacao' => (string) $registro->interpretacao,
                'encaminhamentos' => self::decodificar_lista($registro->encaminhamentos),
                'encaminhamentooutro' => (string) $registro->encaminhamentooutro,
                'status' => (string) $registro->status,
                'autor' => $autor ? fullname($autor) : '',
                'autorid' => (int) $registro->usermodified,
                'evidencias' => self::decodificar($registro->evidencias),
                'janeladias' => (int) $registro->janeladias,
                'periodoinicio' => (int) $registro->periodoinicio,
                'periodofim' => (int) $registro->periodofim,
                'timecreated' => (int) $registro->timecreated,
                'timemodified' => (int) $registro->timemodified,
            ];
        }
        return $saida;
    }

    /**
     * Grava ou atualiza um parecer. O tipo de indício e o snapshot das evidências
     * vêm do serviço, nunca do cliente; o texto é do professor.
     *
     * @param array $payload dados do formulário
     * @param int $autor usuário da sessão
     * @return int id do parecer
     */
    public static function salvar(array $payload, int $autor): int {
        global $DB;

        $userid = (int) ($payload['userid'] ?? 0);
        $funcaoid = (int) ($payload['funcaoid'] ?? 0);
        $id = (int) ($payload['id'] ?? 0);
        $interpretacao = trim((string) ($payload['interpretacao'] ?? ''));
        if ($userid <= 0 || !$DB->record_exists('user', ['id' => $userid, 'deleted' => 0])) {
            throw new \moodle_exception('erro_usuario_invalido', 'local_gestaoacademica');
        }
        if ($interpretacao === '') {
            // Regra do modelo: a interpretação é obrigatória e nunca é do sistema.
            throw new \moodle_exception('erro_parecer_obrigatorio', 'local_gestaoacademica');
        }

        $status = (string) ($payload['status'] ?? 'publicado');
        if (!in_array($status, [self::STATUS[0], self::STATUS[1]], true)) {
            $status = 'publicado';
        }

        $lista = [];
        foreach ((array) ($payload['encaminhamentos'] ?? []) as $codigo) {
            $codigo = clean_param((string) $codigo, PARAM_ALPHANUMEXT);
            if ($codigo !== '' && in_array($codigo, self::ENCAMINHAMENTOS, true)) {
                $lista[$codigo] = $codigo;
            }
        }
        $outro = trim((string) ($payload['encaminhamentooutro'] ?? ''));
        if (isset($lista['outro']) && $outro === '') {
            throw new \moodle_exception('erro_parecer_encaminhamento_outro', 'local_gestaoacademica');
        }

        $evidencias = self::evidencias($userid, $funcaoid);
        $agora = time();
        $registro = (object) [
            'userid' => $userid,
            'funcaoid' => $funcaoid,
            'usermodified' => $autor,
            'tipoindicio' => (string) $evidencias['indicio']['tipo'],
            'marcador' => (string) ($evidencias['indicio']['marcador'] ?? ''),
            'interpretacao' => $interpretacao,
            'encaminhamentos' => self::json(array_values($lista)),
            'encaminhamentooutro' => $outro,
            'janeladias' => max(1, (int) cognitivo::JANELA_DIAS),
            'periodoinicio' => self::menor_tempo($evidencias),
            'periodofim' => self::maior_tempo($evidencias),
            'status' => $status,
            'timemodified' => $agora,
        ];

        if ($id > 0) {
            $atual = $DB->get_record('local_gestaoacademica_cognitivo_parecer', ['id' => $id], '*', MUST_EXIST);
            // Snapshot publicado não é recalculado: ele preserva o que o professor
            // viu. Rascunho acompanha o painel até ser publicado.
            $evidenciasjson = $atual->status === 'publicado'
                ? (string) $atual->evidencias
                : self::json($evidencias);
            if ($atual->status === 'publicado') {
                self::guardar_revisao($atual, $userid);
            }
            $registro->id = $id;
            $registro->evidencias = $evidenciasjson;
            $registro->timecreated = (int) $atual->timecreated;
            $DB->update_record('local_gestaoacademica_cognitivo_parecer', $registro);
            return $id;
        }

        $registro->evidencias = self::json($evidencias);
        $registro->timecreated = $agora;
        return (int) $DB->insert_record('local_gestaoacademica_cognitivo_parecer', $registro);
    }

    /**
     * Publica o parecer: o snapshot das evidências é o do momento da publicação.
     *
     * @param int $id parecer
     * @param int $autor usuário da sessão
     * @return void
     */
    public static function publicar(int $id, int $autor): void {
        global $DB;

        $atual = $DB->get_record('local_gestaoacademica_cognitivo_parecer', ['id' => $id], '*', MUST_EXIST);
        if ($atual->status === 'publicado') {
            return;
        }
        $evidencias = self::evidencias((int) $atual->userid, (int) $atual->funcaoid);
        $atual->status = 'publicado';
        $atual->tipoindicio = (string) $evidencias['indicio']['tipo'];
        $atual->marcador = (string) ($evidencias['indicio']['marcador'] ?? '');
        $atual->evidencias = self::json($evidencias);
        $atual->periodoinicio = self::menor_tempo($evidencias);
        $atual->periodofim = self::maior_tempo($evidencias);
        $atual->usermodified = $autor;
        $atual->timemodified = time();
        $DB->update_record('local_gestaoacademica_cognitivo_parecer', $atual);
    }

    /**
     * Arquiva o parecer: sai das listagens ativas e fica na trilha.
     *
     * @param int $id parecer
     * @param int $autor usuário da sessão
     * @return void
     */
    public static function arquivar(int $id, int $autor): void {
        global $DB;

        $atual = $DB->get_record('local_gestaoacademica_cognitivo_parecer', ['id' => $id], '*', MUST_EXIST);
        $atual->status = 'arquivado';
        $atual->usermodified = $autor;
        $atual->timemodified = time();
        $DB->update_record('local_gestaoacademica_cognitivo_parecer', $atual);
    }

    /**
     * Exclui o parecer e as revisões dele.
     *
     * @param int $id parecer
     * @return void
     */
    public static function excluir(int $id): void {
        global $DB;

        $DB->delete_records('local_gestaoacademica_cognitivo_parecer_rev', ['parecerid' => $id]);
        $DB->delete_records('local_gestaoacademica_cognitivo_parecer', ['id' => $id]);
    }

    /**
     * Guarda a versão vigente antes de uma edição de parecer publicado.
     *
     * @param \stdClass $atual registro atual
     * @param int $userid estudante (denormalizado para a exclusão por usuário)
     * @return void
     */
    private static function guardar_revisao(\stdClass $atual, int $userid): void {
        global $DB;

        $DB->insert_record('local_gestaoacademica_cognitivo_parecer_rev', (object) [
            'parecerid' => (int) $atual->id,
            'userid' => $userid,
            'usermodified' => (int) $atual->usermodified,
            'interpretacao' => (string) $atual->interpretacao,
            'encaminhamentos' => $atual->encaminhamentos,
            'encaminhamentooutro' => (string) $atual->encaminhamentooutro,
            'evidencias' => $atual->evidencias,
            'tipoindicio' => (string) $atual->tipoindicio,
            'timecreated' => time(),
        ]);
    }

    /**
     * Primeiro e último instante da série do snapshot (período do recorte).
     *
     * @param array $evidencias snapshot
     * @return int
     */
    private static function menor_tempo(array $evidencias): int {
        $tempos = array_column($evidencias['serie_resumida'] ?? [], 'time');
        return $tempos ? (int) min($tempos) : 0;
    }

    /**
     * Último instante da série do snapshot.
     *
     * @param array $evidencias snapshot
     * @return int
     */
    private static function maior_tempo(array $evidencias): int {
        $tempos = array_column($evidencias['serie_resumida'] ?? [], 'time');
        return $tempos ? (int) max($tempos) : 0;
    }

    /**
     * JSON canônico do snapshot.
     *
     * @param array $dados snapshot
     * @return string
     */
    private static function json(array $dados): string {
        $json = json_encode($dados, JSON_UNESCAPED_UNICODE);
        return $json === false ? '{}' : $json;
    }

    /**
     * Decodifica um JSON de objeto.
     *
     * @param string|null $json
     * @return array
     */
    private static function decodificar(?string $json): array {
        if ($json === null || $json === '') {
            return [];
        }
        $dados = json_decode($json, true);
        return is_array($dados) ? $dados : [];
    }

    /**
     * Decodifica uma lista JSON de códigos.
     *
     * @param string|null $json
     * @return string[]
     */
    private static function decodificar_lista(?string $json): array {
        $dados = self::decodificar($json);
        return array_values(array_filter(array_map('strval', $dados), static fn(string $item): bool => $item !== ''));
    }
}
