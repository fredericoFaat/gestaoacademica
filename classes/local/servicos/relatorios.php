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
 * Relatório consolidado das respostas de enquete.
 *
 * A resposta é gravada como lista posicional (o índice casa com a ordem das
 * perguntas do modelo), então o relatório junta a enquete, o tipo, o modelo e
 * o respondente em uma única consulta e monta os pares pergunta/resposta.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class relatorios {
    /** Limite de respostas devolvidas por consulta para a tela não travar. */
    public const LIMITE = 200;

    /**
     * Lista as respostas registradas, da mais recente para a mais antiga.
     *
     * @param int $limite Quantidade máxima de respostas.
     * @param int|null $enqueteid Restringe a uma enquete; null lista todas.
     * @return array
     */
    public static function listar(int $limite = self::LIMITE, ?int $enqueteid = null): array {
        global $DB;

        $filtro = $enqueteid === null ? '' : ' WHERE r.enqueteid = :enqueteid';
        $sql = "SELECT r.id, r.enqueteid, r.userid, r.respostas, r.timecreated,
                       e.name AS enquetename, e.code AS enquetecode, e.anonima,
                       t.name AS tiponame, m.name AS modeloname, m.perguntas
                  FROM {local_gestaoacademica_resposta} r
                  JOIN {local_gestaoacademica_enquete} e ON e.id = r.enqueteid
                  JOIN {local_gestaoacademica_enquete_tipo} t ON t.id = e.tipoid
                  JOIN {local_gestaoacademica_enquete_modelo} m ON m.id = e.modeloid"
                . $filtro . "
              ORDER BY r.timecreated DESC, r.id DESC";

        $params = $enqueteid === null ? [] : ['enqueteid' => $enqueteid];
        $registros = $DB->get_records_sql($sql, $params, 0, $limite);
        $nomes = self::nomes_usuarios(array_map(static fn($registro) => (int) $registro->userid, $registros));
        $removido = get_string('usuario_removido', 'local_gestaoacademica');

        $saida = [];
        foreach ($registros as $registro) {
            $perguntas = json_decode((string) $registro->perguntas, true) ?: [];
            $respostas = json_decode((string) $registro->respostas, true) ?: [];

            $itens = [];
            foreach (array_values($perguntas) as $indice => $pergunta) {
                $itens[] = [
                    'ordem' => (int) ($pergunta['ordem'] ?? $indice + 1),
                    'tipo' => (string) ($pergunta['tipo'] ?? ''),
                    'enunciado' => (string) ($pergunta['enunciado'] ?? ''),
                    'resposta' => self::texto_resposta($respostas[$indice] ?? ''),
                ];
            }

            $anonima = (bool) $registro->anonima;
            $saida[] = [
                'id' => (int) $registro->id,
                'enquete' => [
                    'id' => (int) $registro->enqueteid,
                    'name' => $registro->enquetename,
                    'code' => $registro->enquetecode,
                ],
                'tipo' => $registro->tiponame,
                'modelo' => $registro->modeloname,
                'anonima' => $anonima,
                // A enquete anônima não guarda o usuário com a resposta (§10).
                'usuario' => $anonima ? '' : ($nomes[(int) $registro->userid] ?? $removido),
                'timecreated' => (int) $registro->timecreated,
                'itens' => $itens,
            ];
        }

        return $saida;
    }

    /**
     * Resumo por enquete: enviados, respondidos e pendentes.
     *
     * Enviados é a união dos usuários dos grupos da enquete, lida do snapshot de cada
     * grupo (a mesma fonte do encaminhamento). Respondidos conta as respostas gravadas,
     * o que também vale para a enquete anônima, que não guarda o usuário. Tudo sai em
     * três consultas, sem consulta por enquete.
     *
     * @return array
     */
    public static function resumo_enquetes(): array {
        global $DB;

        $sql = "SELECT e.id, e.name, e.code, e.anonima, e.groupids, e.datainicio, e.datafim, e.arquivadaem,
                       t.name AS tiponame, m.name AS modeloname
                  FROM {local_gestaoacademica_enquete} e
                  JOIN {local_gestaoacademica_enquete_tipo} t ON t.id = e.tipoid
                  JOIN {local_gestaoacademica_enquete_modelo} m ON m.id = e.modeloid
              ORDER BY e.name, e.id";
        $enquetes = $DB->get_records_sql($sql);
        if (!$enquetes) {
            return [];
        }

        $respondidos = $DB->get_records_sql_menu(
            'SELECT enqueteid, COUNT(id) AS total FROM {local_gestaoacademica_resposta} GROUP BY enqueteid'
        );
        $snapshots = $DB->get_records_menu('local_gestaoacademica_grupo', null, '', 'id, userids');

        $saida = [];
        foreach ($enquetes as $enquete) {
            $enviados = self::contar_enviados(
                json_decode((string) $enquete->groupids, true) ?: [],
                $snapshots
            );
            $totalrespostas = (int) ($respondidos[(int) $enquete->id] ?? 0);
            $saida[] = [
                'id' => (int) $enquete->id,
                'name' => $enquete->name,
                'code' => $enquete->code,
                'anonima' => (bool) $enquete->anonima,
                'tipo' => $enquete->tiponame,
                'modelo' => $enquete->modeloname,
                'datainicio' => (int) $enquete->datainicio,
                'datafim' => (int) $enquete->datafim,
                'arquivada' => (int) $enquete->arquivadaem > 0,
                'enviados' => $enviados,
                'respondidos' => $totalrespostas,
                // Pode haver resposta de quem saiu do grupo depois: o pendente não fica negativo.
                'pendentes' => max(0, $enviados - $totalrespostas),
                'taxa' => $enviados ? (int) round($totalrespostas / $enviados * 100) : 0,
            ];
        }

        return $saida;
    }

    /**
     * Resumo dos informes existentes: tipo, situação e etapa atual do fluxo.
     *
     * Informe não tem perguntas, modelo nem respostas: o relatório mostra a
     * fila de tarefas e os pareceres registrados nas análises, como as telas da
     * Caixa/Análise/Arquivo.
     *
     * @return array
     */
    public static function resumo_informes(): array {
        global $DB;

        $sql = "SELECT e.id, e.name, e.code, e.description, e.timecreated, e.arquivadaem,
                       t.name AS tiponame
                  FROM {local_gestaoacademica_enquete} e
                  JOIN {local_gestaoacademica_enquete_tipo} t ON t.id = e.tipoid
                 WHERE e.modalidade = :modalidade
              ORDER BY e.timecreated DESC, e.id DESC";
        $informes = $DB->get_records_sql($sql, ['modalidade' => informes::MODALIDADE]);
        if (!$informes) {
            return [];
        }

        $fluxos = tarefas::fluxo_por_enquetes(array_map(static fn($item): int => (int) $item->id, $informes));
        $pareceres = self::pareceres_por_enquete();

        $saida = [];
        foreach ($informes as $informe) {
            $id = (int) $informe->id;
            $etapas = $fluxos[$id]['etapas'] ?? [];
            $saida[] = [
                'id' => $id,
                'name' => (string) $informe->name,
                'code' => (string) $informe->code,
                'description' => (string) ($informe->description ?? ''),
                'tipo' => (string) $informe->tiponame,
                'timecreated' => (int) $informe->timecreated,
                'arquivada' => (int) $informe->arquivadaem > 0,
                'etapaatual' => $fluxos[$id]['atual'] ?? null,
                'etapastotal' => count($etapas),
                'etapasconcluidas' => count(array_filter(
                    $etapas,
                    static fn(array $etapa): bool => $etapa['situacao'] === tarefas::CONCLUIDA
                )),
                'pareceres' => $pareceres[$id] ?? [],
                'arquivo' => informes::arquivo_info($id),
            ];
        }

        return $saida;
    }

    /**
     * Resultado consolidado de uma enquete para o relatório: estatísticas,
     * distribuição por questão, respostas de texto e pareceres.
     *
     * A agregação é feita no servidor porque a lista de respostas da tela é
     * limitada e os gráficos precisam de todos os registros da enquete. Questões
     * fechadas seguem as alternativas do modelo, inclusive as que ficaram com
     * zero respostas; a numérica é ordenada pelo valor.
     *
     * @param int $enqueteid
     * @return array
     */
    public static function detalhar(int $enqueteid): array {
        global $DB;

        $sql = "SELECT e.id, e.name, e.code, e.anonima, e.groupids, e.datainicio, e.datafim, e.arquivadaem,
                       t.name AS tiponame, m.name AS modeloname, m.perguntas
                  FROM {local_gestaoacademica_enquete} e
                  JOIN {local_gestaoacademica_enquete_tipo} t ON t.id = e.tipoid
                  JOIN {local_gestaoacademica_enquete_modelo} m ON m.id = e.modeloid
                 WHERE e.id = :id";
        $enquete = $DB->get_record_sql($sql, ['id' => $enqueteid]);
        if (!$enquete) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }

        $perguntas = json_decode((string) $enquete->perguntas, true) ?: [];
        $registros = $DB->get_records('local_gestaoacademica_resposta', ['enqueteid' => $enqueteid],
            'timecreated ASC, id ASC');
        $anonima = (bool) $enquete->anonima;
        $nomes = $anonima ? [] : self::nomes_usuarios(array_map(
            static fn($registro) => (int) $registro->userid,
            $registros
        ));
        $removido = get_string('usuario_removido', 'local_gestaoacademica');

        // Acumula por índice da pergunta: texto para curta/longa, valores para os demais tipos.
        $acumulado = [];
        foreach ($registros as $registro) {
            $respostas = json_decode((string) $registro->respostas, true) ?: [];
            $respondente = $anonima ? '' : ($nomes[(int) $registro->userid] ?? $removido);
            foreach (array_values($perguntas) as $indice => $pergunta) {
                $valor = self::texto_resposta($respostas[$indice] ?? '');
                if ($valor === '') {
                    continue;
                }
                if (!isset($acumulado[$indice])) {
                    $acumulado[$indice] = ['valores' => [], 'textos' => []];
                }
                $tipo = (string) ($pergunta['tipo'] ?? '');
                if (in_array($tipo, ['curta', 'longa'], true)) {
                    $acumulado[$indice]['textos'][] = [
                        'resposta' => $valor,
                        'respondente' => $respondente,
                        'timecreated' => (int) $registro->timecreated,
                    ];
                } else {
                    $acumulado[$indice]['valores'][] = $valor;
                }
            }
        }

        $resultado = [];
        foreach (array_values($perguntas) as $indice => $pergunta) {
            $tipo = (string) ($pergunta['tipo'] ?? '');
            $alternativas = array_map('strval', $pergunta['alternativas'] ?? []);
            $valores = $acumulado[$indice]['valores'] ?? [];
            $textos = $acumulado[$indice]['textos'] ?? [];
            $contagem = array_count_values($valores);

            if (in_array($tipo, ['alternativas5', 'escala10', 'likert5'], true)) {
                $rotulos = $alternativas;
            } else {
                $rotulos = array_keys($contagem);
                sort($rotulos, SORT_NATURAL);
            }
            $distribuicao = [];
            foreach ($rotulos as $rotulo) {
                $distribuicao[] = [
                    'rotulo' => (string) $rotulo,
                    'total' => (int) ($contagem[$rotulo] ?? 0),
                ];
            }

            $media = null;
            if (in_array($tipo, ['numerica', 'escala10'], true)) {
                $numeros = array_values(array_filter(array_map(
                    static fn($valor) => is_numeric($valor) ? (float) $valor : null,
                    $valores
                ), static fn($valor) => $valor !== null));
                if ($numeros) {
                    $media = round(array_sum($numeros) / count($numeros), 1);
                }
            }

            $resultado[] = [
                'ordem' => (int) ($pergunta['ordem'] ?? $indice + 1),
                'tipo' => $tipo,
                'enunciado' => (string) ($pergunta['enunciado'] ?? ''),
                'alternativas' => $alternativas,
                'total' => count($valores) + count($textos),
                'distribuicao' => $distribuicao,
                'textos' => $textos,
                'media' => $media,
            ];
        }

        $snapshots = $DB->get_records_menu('local_gestaoacademica_grupo', null, '', 'id, userids');
        $enviados = self::contar_enviados(json_decode((string) $enquete->groupids, true) ?: [], $snapshots);
        $respondidos = count($registros);

        return [
            'enquete' => [
                'id' => (int) $enquete->id,
                'name' => $enquete->name,
                'code' => $enquete->code,
                'anonima' => $anonima,
                'tipo' => $enquete->tiponame,
                'modelo' => $enquete->modeloname,
                'datainicio' => (int) $enquete->datainicio,
                'datafim' => (int) $enquete->datafim,
                'arquivada' => (int) $enquete->arquivadaem > 0,
            ],
            'estatisticas' => [
                'enviados' => $enviados,
                'respondidos' => $respondidos,
                'pendentes' => max(0, $enviados - $respondidos),
                'taxa' => $enviados ? (int) round($respondidos / $enviados * 100) : 0,
            ],
            'perguntas' => $resultado,
            'pareceres' => self::pareceres_da_enquete($enqueteid),
        ];
    }

    /**
     * Pareceres de uma enquete, do mais antigo para o mais novo (um por etapa).
     *
     * @param int $enqueteid
     * @return array<int, array{usuario: string, parecer: string, timemodified: int}>
     */
    public static function pareceres_da_enquete(int $enqueteid): array {
        global $DB;
        $registros = $DB->get_records('local_gestaoacademica_parecer', ['enqueteid' => $enqueteid],
            'timemodified ASC, id ASC');
        $nomes = self::nomes_usuarios(array_map(static fn($registro) => (int) $registro->userid, $registros));
        $saida = [];
        foreach ($registros as $registro) {
            $saida[] = [
                'usuario' => $nomes[(int) $registro->userid] ?? get_string('usuario_removido', 'local_gestaoacademica'),
                'parecer' => (string) $registro->parecer,
                'timemodified' => (int) $registro->timemodified,
            ];
        }
        return $saida;
    }

    /**
     * Quantidade de destinatários: união dos usuários do snapshot dos grupos.
     *
     * @param int[] $groupids
     * @param array $snapshots id do grupo → JSON de userids
     * @return int
     */
    private static function contar_enviados(array $groupids, array $snapshots): int {
        $uniao = [];
        foreach ($groupids as $grupoid) {
            foreach (json_decode((string) ($snapshots[(int) $grupoid] ?? ''), true) ?: [] as $uid) {
                $uniao[(int) $uid] = true;
            }
        }
        return count($uniao);
    }

    /**
     * Pareceres gravados, agrupados por enquete e na ordem das etapas.
     *
     * Com o fluxo por tarefas cada etapa de análise tem o seu parecer: a mesma
     * enquete pode ter vários, um por responsável.
     *
     * @return array<int, array<int, array{usuario: string, parecer: string, timemodified: int}>>
     */
    public static function pareceres_por_enquete(): array {
        global $DB;
        $registros = $DB->get_records('local_gestaoacademica_parecer', null, 'timemodified ASC, id ASC');
        $nomes = self::nomes_usuarios(array_map(static fn($registro) => (int) $registro->userid, $registros));
        $saida = [];
        foreach ($registros as $registro) {
            $saida[(int) $registro->enqueteid][] = [
                'usuario' => $nomes[(int) $registro->userid] ?? get_string('usuario_removido', 'local_gestaoacademica'),
                'parecer' => (string) $registro->parecer,
                'timemodified' => (int) $registro->timemodified,
            ];
        }
        return $saida;
    }

    /**
     * Converte o valor gravado em texto exibível.
     *
     * @param mixed $valor
     * @return string
     */
    private static function texto_resposta($valor): string {
        if (is_array($valor)) {
            return json_encode($valor, JSON_UNESCAPED_UNICODE) ?: '';
        }
        if ($valor === null) {
            return '';
        }
        return trim((string) $valor);
    }

    /**
     * Nomes dos respondentes em uma única consulta.
     *
     * @param int[] $ids
     * @return array<int, string>
     */
    private static function nomes_usuarios(array $ids): array {
        global $DB;

        $ids = array_values(array_unique(array_filter($ids)));
        if (!$ids) {
            return [];
        }

        $registros = $DB->get_records_list('user', 'id', $ids, '',
            'id, firstname, lastname, firstnamephonetic, lastnamephonetic, middlename, alternatename');
        $nomes = [];
        foreach ($registros as $registro) {
            $nomes[(int) $registro->id] = fullname($registro);
        }
        return $nomes;
    }
}
