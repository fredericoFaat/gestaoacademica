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
     * Reaproveita `perfil_cognitivo::relatorio()` de propósito: a categoria da
     * função (prolongada, momentânea, inconclusiva, sem dificuldade ou dados
     * insuficientes), o traço, os episódios e as condições da aula são os mesmos
     * números que o professor vê no Perfil cognitivo. Nada é recalculado depois
     * da gravação. O `tipo` do indício segue `perfil_cognitivo::TIPO_PARECER`,
     * para os valores já gravados (`persistente`, `situacional`, `sem-indicio`,
     * `sem-dados`) continuarem válidos.
     *
     * @param int $userid estudante avaliado
     * @param int $funcaoid função cognitiva (0 = visão geral do estudante)
     * @return array
     */
    public static function evidencias(int $userid, int $funcaoid = 0): array {
        $perfil = perfil_cognitivo::relatorio($userid);
        $resumo = $perfil['resumo'];
        $base = [
            // Versão 3: o snapshot passa a congelar também o mapa das funções, a
            // compatibilidade com as configurações cognitivas e a orientação
            // pedagógica (fases 1, 3 e 4 do modelo de perfis por função).
            'versao' => 'perfil-cognitivo-3',
            'estudante' => $perfil['usuario'],
            'criterios' => $perfil['criterios'],
            'resumo_geral' => [
                'tentativas' => $resumo['tentativas'],
                'respostas' => $resumo['respostas'],
                'theta' => $resumo['theta'],
                'thetaep' => $resumo['thetaep'],
                'categorias' => $resumo['categorias'],
            ],
            'mapa' => array_values(array_map(static fn(array $f): array => [
                'id' => $f['id'],
                'nome' => $f['nome'],
                'sigla' => $f['sigla'],
                'respostas' => $f['respostas'],
                'medida' => $f['escala']['medida'] ?? null,
                'inferior' => $f['escala']['inferior'] ?? null,
                'superior' => $f['escala']['superior'] ?? null,
                'faixa' => $f['faixa'],
                'relativo' => $f['relativo']['classe'] ?? null,
            ], array_filter($perfil['mapa']['funcoes'], static fn(array $f): bool => $f['escala'] !== null))),
            'compatibilidade' => [
                'predominante' => $perfil['compatibilidade']['predominante'],
                'configuracoes' => array_map(static fn(array $c): array => [
                    'id' => $c['id'],
                    'title' => $c['title'],
                    'sigla' => $c['sigla'],
                    'valida' => $c['valida'],
                    'medida' => $c['medida'],
                    'inferior' => $c['inferior'],
                    'superior' => $c['superior'],
                    'relativa' => $c['relativa'],
                    'cobertura' => $c['cobertura'],
                    'formato' => $c['formato'],
                ], $perfil['compatibilidade']['configuracoes']),
            ],
            'orientacao' => $perfil['orientacao'],
            // Notas das características sociais, funções e legendas avaliadas por
            // formulários do tipo Enquete (autoavaliação), sem os instrumentos.
            'formularios' => array_map(static fn($grupo) => is_array($grupo) ? array_map(static fn(array $i): array => [
                'id' => $i['id'], 'title' => $i['title'], 'sigla' => $i['sigla'], 'valor' => $i['valor'],
                'inferior' => $i['inferior'], 'superior' => $i['superior'], 'respostas' => $i['respostas'],
            ], $grupo) : $grupo, $perfil['formularios']),
            // Perfis sociais sugeridos (formato e nível de cada perfil).
            'perfissociais' => [
                'predominante' => $perfil['perfissociais']['predominante'],
                'perfis' => array_map(static fn(array $c): array => [
                    'id' => $c['id'], 'title' => $c['title'], 'sigla' => $c['sigla'], 'valida' => $c['valida'],
                    'medida' => $c['medida'], 'cobertura' => $c['cobertura'], 'formato' => $c['formato'],
                ], $perfil['perfissociais']['configuracoes']),
            ],
        ];

        if ($funcaoid <= 0) {
            $tipo = $resumo['categorias']['prolongada'] > 0 ? 'persistente'
                : ($resumo['categorias']['momentanea'] > 0 ? 'situacional' : 'sem-indicio');
            return $base + [
                'escopo' => 'geral',
                'categoria' => '',
                'recuperacao' => false,
                'indicio' => ['tipo' => $tipo, 'marcador' => null],
                'funcoes' => array_map(static fn(array $funcao): array => [
                    'id' => $funcao['id'],
                    'nome' => $funcao['nome'],
                    'sigla' => $funcao['sigla'],
                    'categoria' => $funcao['categoria'],
                    'recuperacao' => $funcao['recuperacao'],
                ], $perfil['funcoes']),
                'resumo_funcao' => null,
                'serie_resumida' => array_map(static fn(array $ocasiao): array => [
                    'time' => (int) $ocasiao['time'],
                ], $perfil['ocasioes']),
            ];
        }

        $funcao = null;
        foreach ($perfil['funcoes'] as $item) {
            if ((int) $item['id'] === $funcaoid) {
                $funcao = $item;
                break;
            }
        }
        if (!$funcao) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $marcador = null;
        foreach ($funcao['condicoes'] as $condicao) {
            if ($condicao['desfavoravel']) {
                $marcador = $condicao['rotulo'];
                break;
            }
        }

        return $base + [
            'escopo' => 'funcao',
            'categoria' => $funcao['categoria'],
            'recuperacao' => $funcao['recuperacao'],
            'indicio' => [
                'tipo' => perfil_cognitivo::TIPO_PARECER[$funcao['categoria']] ?? 'sem-dados',
                'marcador' => $marcador,
            ],
            'funcoes' => [],
            'resumo_funcao' => [
                'nome' => $funcao['nome'],
                'sigla' => $funcao['sigla'],
                'motivo' => $funcao['motivo'],
                'bruto' => $funcao['bruto'],
                'respostas' => $funcao['respostascomb'],
                'ocasioes' => $funcao['ocasioes'],
                'referencia' => $funcao['referencia'],
                'nivel' => $funcao['nivel'],
                'atual' => $funcao['atual'],
                'tendencia' => $funcao['tendencia'],
                'persistencia' => $funcao['persistencia'],
                'heterogeneidade' => $funcao['heterogeneidade'],
                'criterios' => $funcao['criterios'],
                'episodios' => $funcao['episodios'],
                'condicoes' => array_values(array_filter(
                    $funcao['condicoes'],
                    static fn(array $condicao): bool => $condicao['valido']
                )),
            ],
            'serie_resumida' => array_map(static fn(array $ponto): array => [
                'time' => (int) $ponto['time'],
                'residuo' => $ponto['residuo'],
                'ep' => $ponto['ep'],
                'traco' => $ponto['traco'],
                'estado' => $ponto['estado'],
                'episodio' => $ponto['episodio'],
                'registro' => $ponto['registro'],
                'rotulos' => $ponto['rotulos'],
            ], array_slice($funcao['serie'], -12)),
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
