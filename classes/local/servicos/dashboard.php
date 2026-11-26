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
 * Painel executivo da gestão acadêmica.
 *
 * A Dashboard não substitui os relatórios: ela resume o que já existe e aponta
 * para eles. Por isso a agregação reaproveita os mesmos `relatorios::resumo_*`
 * das telas de Relatório — assim os números do painel e do relatório não podem
 * divergir — e só faz consultas próprias onde o resumo não traz o dado (a
 * distribuição de presença, por exemplo).
 *
 * Tudo sai em uma única resposta (`dashboard_resumo`) para a página abrir com
 * uma requisição só; o frontend não volta ao servidor para cada gráfico.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dashboard {
    /** Período padrão do painel, em dias. */
    public const DIAS_PADRAO = 30;

    /** Períodos aceitos pelo seletor da tela (0 = tudo). */
    public const PERIODOS = [7, 30, 90, 365, 0];

    /** Meses das séries temporais dos gráficos. */
    private const SERIE_MESES = 6;

    /** Cursos no gráfico de carga horária. */
    private const TOP_CURSOS = 8;

    /** Linhas da tabela curta de fluxos pendentes. */
    private const LIMITE_FLUXOS = 8;

    /** Dias na mesma etapa para o registro contar como parado. */
    private const DIAS_PARADO = 14;

    /** Taxa de resposta abaixo da qual a enquete vira alerta (%). */
    private const TAXA_BAIXA = 30;

    /** Ausências a partir das quais a lista vira alerta (%). */
    private const AUSENCIA_ALTA = 30;

    /**
     * Margem da regra de frequência do projeto pedagógico, em pontos percentuais.
     *
     * O discente entra no alerta quando a presença na unidade didática fica até
     * 5 pontos acima da referência: com referência 75, quem está em 80% aparece e
     * sai do card ao chegar a 81%.
     */
    private const MARGEM_FREQUENCIA = 5;

    /**
     * Resumo consolidado de todas as áreas do plugin.
     *
     * @param int $dias período em dias (0 = todo o histórico)
     * @return array
     */
    public static function resumo(
        int $dias = self::DIAS_PADRAO,
        ?int $iniciopersonalizado = null,
        ?int $fimpersonalizado = null
    ): array {
        $dias = in_array($dias, self::PERIODOS, true) ? $dias : self::DIAS_PADRAO;
        $fim = $fimpersonalizado ?? time();
        $inicio = $iniciopersonalizado ?? ($dias > 0 ? $fim - $dias * DAYSECS : 0);
        if ($fim < 1 || ($inicio > 0 && $inicio > $fim)) {
            throw new \invalid_parameter_exception('Invalid dashboard period.');
        }

        global $USER;
        $userid = isset($USER->id) ? (int) $USER->id : 0;

        // Reaproveita o mesmo recorte de autorização da tela de relatórios.
        // Ter acesso ao dashboard não concede automaticamente acesso às sete áreas.
        $permissoes = [
            'enquetes' => autorizacoes::pode('rel_enquete', $userid),
            'informes' => autorizacoes::pode('rel_informe', $userid),
            'avisos' => autorizacoes::pode('rel_publicacao', $userid),
            'listas' => autorizacoes::pode('rel_lista_presenca', $userid),
            'diarios' => autorizacoes::pode('rel_diario', $userid),
            'rotinas' => autorizacoes::pode('rel_rotina', $userid),
            'programacoes' => autorizacoes::pode('rel_programacao', $userid),
            'cursos' => autorizacoes::pode('rel_curso', $userid),
        ];
        $enquetes = $permissoes['enquetes'] ? relatorios::resumo_enquetes() : [];
        $informes = $permissoes['informes'] ? relatorios::resumo_informes() : [];
        $listas = $permissoes['listas'] ? relatorios::resumo_listas() : [];
        $diarios = $permissoes['diarios'] ? relatorios::resumo_diarios() : [];
        $rotinas = $permissoes['rotinas'] ? relatorios::resumo_rotinas() : [];
        $publicacoes = $permissoes['avisos'] ? relatorios::resumo_publicacoes() : [];
        $programacoes = $permissoes['programacoes'] ? relatorios::resumo_programacao(false) : [];
        $cursos = $permissoes['cursos'] ? relatorios::resumo_cursos() : [];

        // O cruzamento só é calculado quando o perfil pode consultar as duas
        // áreas. A agregação usa apenas contagens, sem expor nomes de discentes.
        $podeintegracao = $permissoes['programacoes'] && $permissoes['diarios'];
        $integracao = $podeintegracao ? self::integracao_programacao_diario($inicio, $fim) : null;

        $presenca = $permissoes['listas'] ? self::presenca($inicio, $fim) : [
            'presentes' => 0, 'ausentes' => 0, 'comMotivo' => 0, 'total' => 0, 'porLista' => [],
        ];

        // Fluxos abertos (informe, aviso, lista e diário) numa lista única, já
        // ordenada pelo tempo parado na etapa atual.
        $pendentes = self::fluxos_pendentes($informes, $publicacoes, $listas, $fim, $diarios, $rotinas);

        $kpis = self::kpis(
            $enquetes,
            $informes,
            $listas,
            $publicacoes,
            $programacoes,
            $cursos,
            $presenca,
            $pendentes,
            $inicio,
            $fim,
            $diarios,
            $rotinas
        );

        $frequenciasituacao = autorizacoes::pode('rel_lista_presenca', $userid)
            ? self::alertas_frequencia(false) : null;

        return [
            'areasDisponiveis' => $permissoes,
            'periodo' => [
                'dias' => $dias,
                'inicio' => $inicio,
                'fim' => $fim,
            ],
            'kpis' => $kpis,
            'volumeModalidade' => self::volume_modalidade($enquetes, $informes, $publicacoes, $listas, $fim, $diarios, $rotinas),
            'volumePeriodo' => self::volume_periodo(
                $enquetes,
                $informes,
                $publicacoes,
                $listas,
                $diarios,
                $programacoes,
                $inicio,
                $fim,
                $rotinas
            ),
            'taxaEnqueteSerie' => self::taxa_enquete_serie($enquetes, $fim),
            'fluxosPorEtapa' => self::fluxos_por_etapa($pendentes),
            'gargalos' => self::gargalos($pendentes),
            'pendenciasCriticas' => count(array_filter(
                $pendentes,
                static fn(array $item): bool => $item['tempo'] >= self::DIAS_PARADO
            )),
            'pendenciasAtencao' => count(array_filter(
                $pendentes,
                static fn(array $item): bool => $item['tempo'] >= 7 && $item['tempo'] < self::DIAS_PARADO
            )),
            'fluxosPendentes' => array_slice($pendentes, 0, self::LIMITE_FLUXOS),
            'cargaCursos' => self::carga_cursos($cursos),
            'eventosDiaSemana' => self::eventos_dia_semana($programacoes, $inicio, $fim),
            'presenca' => [
                'presentes' => $presenca['presentes'],
                'ausentes' => $presenca['ausentes'],
                'comMotivo' => $presenca['comMotivo'],
                'total' => $presenca['total'],
                'porMotivo' => $presenca['porMotivo'],
                'retificadas' => $presenca['retificadas'],
                'comObservacao' => $presenca['comObservacao'],
            ],
            'alertas' => self::alertas(
                $enquetes,
                $listas,
                $cursos,
                $programacoes,
                $presenca,
                $pendentes,
                $inicio,
                $fim
            ),
            // Exibe somente a quantidade no painel executivo; os dados pessoais
            // permanecem no fluxo específico de alertas de frequência.
            'alertasFrequenciaTotal' => $frequenciasituacao === null ? null : count($frequenciasituacao),
            // Divisão dos alertas pela regra (frequência pela carga horária): só
            // contagens, sem dado pessoal.
            'alertasFrequenciaAbaixo' => $frequenciasituacao === null ? null
                : count(array_filter($frequenciasituacao, static fn(array $l): bool => $l['situacao'] === 'abaixo')),
            'integracaoProgramacaoDiario' => $integracao,
            'cadastros' => self::cadastros(),
            'academico' => self::academico($userid, $inicio, $fim),
        ];
    }

    /**
     * Números do topo do painel.
     *
     * Enquetes, informes e fluxos pendentes são o estado atual; avisos,
     * listas, programações e pareceres são o que entrou no período escolhido.
     *
     * @param array $enquetes
     * @param array $informes
     * @param array $listas
     * @param array $publicacoes
     * @param array $programacoes
     * @param array $cursos
     * @param array $presenca
     * @param array $pendentes
     * @param int $inicio
     * @param int $fim
     * @return array
     */
    private static function kpis(
        array $enquetes,
        array $informes,
        array $listas,
        array $publicacoes,
        array $programacoes,
        array $cursos,
        array $presenca,
        array $pendentes,
        int $inicio,
        int $fim,
        array $diarios = [],
        array $rotinas = []
    ): array {
        global $DB;

        $ativas = array_values(array_filter($enquetes, static function (array $enquete) use ($fim): bool {
            if ($enquete['arquivada']) {
                return false;
            }
            return $enquete['datafim'] <= 0 || $enquete['datafim'] >= $fim;
        }));

        $periodo = static function (int $timecreated) use ($inicio, $fim): bool {
            return $inicio === 0 || ($timecreated >= $inicio && $timecreated <= $fim);
        };

        $pareceres = $inicio > 0
            ? $DB->count_records_select('local_gestaoacademica_parecer', 'timemodified >= :inicio', ['inicio' => $inicio])
            : $DB->count_records('local_gestaoacademica_parecer');

        return [
            'enquetesAtivas' => count($ativas),
            'taxaMediaEnquete' => $ativas
                ? (int) round(array_sum(array_column($ativas, 'taxa')) / count($ativas))
                : 0,
            'informesAndamento' => count(array_filter($informes, static fn(array $item): bool => !$item['arquivada'])),
            'publicacoes' => count(array_filter($publicacoes, static fn(array $item): bool => $periodo((int) $item['timecreated']))),
            'listas' => count(array_filter($listas, static fn(array $item): bool => $periodo((int) $item['timecreated']))),
            'diarios' => count(array_filter($diarios, static fn(array $item): bool => $periodo((int) $item['timecreated']))),
            'rotinas' => count(array_filter($rotinas, static fn(array $item): bool => $periodo((int) $item['timecreated']))),
            'programacoes' => count(array_filter($programacoes, static fn(array $item): bool => $periodo((int) $item['timecreated']))),
            'cursosVinculados' => count(array_filter($cursos, static fn(array $item): bool => $item['situacaovinculo'] === 'completo')),
            'cursosTotal' => count($cursos),
            'fluxosPendentes' => count($pendentes),
            'pareceresPeriodo' => $pareceres,
            'taxaPresenca' => $presenca['total'] > 0
                ? (int) round(($presenca['presentes'] / $presenca['total']) * 100)
                : 0,
        ];
    }

    /**
     * Presença das listas do período, por situação do estudante.
     *
     * Uma consulta agrupada resolve o total e o recorte por lista usado nos
     * alertas, sem ler aluno por aluno na tela.
     *
     * @param int $inicio início do período (0 = tudo)
     * @return array{presentes:int,ausentes:int,comMotivo:int,total:int,porLista:array}
     */
    private static function presenca(int $inicio, int $fim = 0): array {
        global $DB;

        $params = ['modalidade' => listas_presenca::MODALIDADE];
        $filtro = '';
        if ($inicio > 0) {
            $filtro .= ' AND e.timecreated >= :inicio';
            $params['inicio'] = $inicio;
        }
        if ($fim > 0) {
            $filtro .= ' AND e.timecreated <= :fim';
            $params['fim'] = $fim;
        }
        $sql = "SELECT l.enqueteid, a.presenca, a.motivolegendaid, COUNT(a.id) AS total
                  FROM {" . listas_presenca::TABELA_ALUNO . "} a
                  JOIN {" . listas_presenca::TABELA_LISTA . "} l ON l.id = a.listaid
                  JOIN {" . enquetes::TABELA_ENQUETE . "} e ON e.id = l.enqueteid
                 WHERE e.modalidade = :modalidade" . $filtro . "
              GROUP BY l.enqueteid, a.presenca, a.motivolegendaid";

        $saida = ['presentes' => 0, 'ausentes' => 0, 'comMotivo' => 0, 'total' => 0, 'porLista' => [],
            'porMotivo' => [], 'retificadas' => 0, 'comObservacao' => 0];
        // Recordset e não get_records_sql: a primeira coluna é o id da enquete, e
        // get_records_sql devolveria uma linha só por enquete, perdendo as
        // demais presenças do GROUP BY (presentes e ausentes do mesmo id).
        $registros = $DB->get_recordset_sql($sql, $params);
        foreach ($registros as $registro) {
            $enqueteid = (int) $registro->enqueteid;
            $total = (int) $registro->total;
            $saida['porLista'][$enqueteid] ??= ['presentes' => 0, 'ausentes' => 0];
            if ($registro->presenca === 'P') {
                $saida['presentes'] += $total;
                $saida['porLista'][$enqueteid]['presentes'] += $total;
            } else {
                $saida['ausentes'] += $total;
                $saida['porLista'][$enqueteid]['ausentes'] += $total;
                if ((int) $registro->motivolegendaid > 0) {
                    $saida['comMotivo'] += $total;
                    $saida['porMotivo'][(int) $registro->motivolegendaid] =
                        ($saida['porMotivo'][(int) $registro->motivolegendaid] ?? 0) + $total;
                }
            }
            $saida['total'] += $total;
        }
        $registros->close();

        // Retificações (Relatório por discente) e observações por discente no
        // período: o estado atual das marcações, sem ler aluno por aluno.
        $extras = $DB->get_record_sql(
            "SELECT SUM(CASE WHEN a.retificada = 1 THEN 1 ELSE 0 END) AS retificadas,
                    SUM(CASE WHEN a.observacao IS NOT NULL AND a.observacao <> '' THEN 1 ELSE 0 END) AS observacoes
               FROM {" . listas_presenca::TABELA_ALUNO . "} a
               JOIN {" . listas_presenca::TABELA_LISTA . "} l ON l.id = a.listaid
               JOIN {" . enquetes::TABELA_ENQUETE . "} e ON e.id = l.enqueteid
              WHERE e.modalidade = :modalidade" . $filtro,
            $params
        );
        $saida['retificadas'] = (int) ($extras->retificadas ?? 0);
        $saida['comObservacao'] = (int) ($extras->observacoes ?? 0);

        // Ausências por motivo: rótulo da legenda (sigla · nome), da maior para a menor.
        $motivos = [];
        if ($saida['porMotivo']) {
            $legendas = $DB->get_records_list('local_gestaoacademica_legenda', 'id',
                array_keys($saida['porMotivo']), '', 'id, title, sigla');
            foreach ($saida['porMotivo'] as $legendaid => $quantidade) {
                $legenda = $legendas[$legendaid] ?? null;
                $motivos[] = [
                    'id' => $legendaid,
                    'rotulo' => $legenda
                        ? ($legenda->sigla ? $legenda->sigla . ' · ' . $legenda->title : (string) $legenda->title)
                        : 'Motivo removido',
                    'quantidade' => $quantidade,
                ];
            }
            usort($motivos, static fn(array $a, array $b): int => $b['quantidade'] <=> $a['quantidade']);
        }
        $saida['porMotivo'] = $motivos;
        return $saida;
    }

    /**
     * Informes, avisos e listas ainda no fluxo, do mais parado ao mais novo.
     *
     * @param array $informes
     * @param array $publicacoes
     * @param array $listas
     * @param int $agora
     * @return array
     */
    private static function fluxos_pendentes(
        array $informes,
        array $publicacoes,
        array $listas,
        int $agora,
        array $diarios = [],
        array $rotinas = []
    ): array {
        $saida = [];
        $origens = [
            informes::MODALIDADE => $informes,
            publicacoes::MODALIDADE => $publicacoes,
            listas_presenca::MODALIDADE => $listas,
            diarios::MODALIDADE => $diarios,
            rotinas::MODALIDADE => $rotinas,
        ];
        foreach ($origens as $modalidade => $itens) {
            foreach ($itens as $item) {
                if ($item['arquivada']) {
                    continue;
                }
                $etapaemt = (int) $item['etapaemt'];
                $saida[] = [
                    'id' => (int) $item['id'],
                    'nome' => (string) $item['name'],
                    'codigo' => (string) $item['title'],
                    'modalidade' => $modalidade,
                    'etapaordem' => (int) ($item['etapaatual']['ordem'] ?? 0),
                    'etapatipo' => (string) ($item['etapaatual']['tipo'] ?? ''),
                    'responsavel' => (string) ($item['etapaatual']['usuario'] ?? ''),
                    'etapaemt' => $etapaemt,
                    'tempo' => max(0, (int) floor(($agora - $etapaemt) / DAYSECS)),
                ];
            }
        }
        usort($saida, static function (array $a, array $b): int {
            return $b['tempo'] <=> $a['tempo'] ?: strcmp($a['nome'], $b['nome']);
        });
        return $saida;
    }

    /**
     * Gargalos por etapa: volume, idade média e maior idade observada.
     *
     * Considera todos os fluxos abertos, não apenas as linhas exibidas na
     * tabela de pendentes — o gargalo precisa do conjunto, não do recorte.
     *
     * @param array $pendentes
     * @return array
     */
    private static function gargalos(array $pendentes): array {
        $grupos = [];
        foreach ($pendentes as $item) {
            $chave = $item['modalidade'] . '|' . $item['etapaordem'] . '|' . $item['etapatipo'];
            $grupos[$chave] ??= [
                'modalidade' => (string) $item['modalidade'],
                'ordem' => (int) $item['etapaordem'],
                'tipo' => (string) $item['etapatipo'],
                'quantidade' => 0,
                'somaDias' => 0,
                'maisAntigoDias' => 0,
            ];
            $grupos[$chave]['quantidade']++;
            $grupos[$chave]['somaDias'] += (int) $item['tempo'];
            $grupos[$chave]['maisAntigoDias'] = max(
                $grupos[$chave]['maisAntigoDias'],
                (int) $item['tempo']
            );
        }
        $saida = [];
        foreach ($grupos as $grupo) {
            $saida[] = [
                'modalidade' => $grupo['modalidade'],
                'ordem' => $grupo['ordem'],
                'tipo' => $grupo['tipo'],
                'quantidade' => $grupo['quantidade'],
                'idadeMediaDias' => (int) round($grupo['somaDias'] / max(1, $grupo['quantidade'])),
                'maisAntigoDias' => $grupo['maisAntigoDias'],
            ];
        }
        usort($saida, static function (array $a, array $b): int {
            return $b['quantidade'] <=> $a['quantidade']
                ?: $b['idadeMediaDias'] <=> $a['idadeMediaDias'];
        });
        return array_slice($saida, 0, 6);
    }

    /**
     * Integração agregada programação × diário no período selecionado.
     *
     * Um evento vinculado não é prova de execução ou conclusão da instrução: o
     * cruzamento é documental e a tela repete essa ressalva.
     *
     * @param int $inicio 0 para todo o histórico
     * @param int $fim
     * @return array{eventostotais:int,eventosvinculados:int,eventossemvinculo:int,diariosvinculados:int,percentualvinculado:float}
     */
    private static function integracao_programacao_diario(int $inicio, int $fim): array {
        global $DB;

        $filtro = '';
        $params = [];
        if ($inicio > 0) {
            $fuso = \core_date::get_user_timezone_object();
            $iniciodia = (new \DateTime('@' . $inicio))->setTimezone($fuso)->setTime(0, 0, 0)->getTimestamp();
            $filtro = ' AND d.data >= :inicio AND d.data <= :fim';
            $params = ['inicio' => $iniciodia, 'fim' => $fim];
        }
        $registro = $DB->get_record_sql(
            "SELECT COUNT(DISTINCT ev.id) AS eventostotais,
                    COUNT(DISTINCT CASE WHEN di.id IS NOT NULL THEN ev.id ELSE NULL END) AS eventosvinculados,
                    COUNT(DISTINCT di.id) AS diariosvinculados
               FROM {" . programacao::TABELA_EVENTO . "} ev
               JOIN {" . programacao::TABELA_DIA . "} d ON d.id = ev.diaid
          LEFT JOIN {" . diarios::TABELA_EVENTO . "} de ON de.eventoid = ev.id
          LEFT JOIN {" . diarios::TABELA . "} di ON di.id = de.diarioid
              WHERE 1 = 1" . $filtro,
            $params
        );
        $total = (int) ($registro->eventostotais ?? 0);
        $vinculados = (int) ($registro->eventosvinculados ?? 0);
        return [
            'eventostotais' => $total,
            'eventosvinculados' => $vinculados,
            'eventossemvinculo' => max(0, $total - $vinculados),
            'diariosvinculados' => (int) ($registro->diariosvinculados ?? 0),
            'percentualvinculado' => $total > 0 ? round(($vinculados / $total) * 100, 1) : 0.0,
        ];
    }

    /**
     * Quantos fluxos abertos há em cada etapa, para o gráfico de barras.
     *
     * @param array $pendentes
     * @return array
     */
    private static function fluxos_por_etapa(array $pendentes): array {
        $etapas = [];
        foreach ($pendentes as $item) {
            $chave = $item['etapaordem'] . '|' . $item['etapatipo'];
            $etapas[$chave] ??= [
                'ordem' => $item['etapaordem'],
                'tipo' => $item['etapatipo'],
                'total' => 0,
            ];
            $etapas[$chave]['total']++;
        }
        $etapas = array_values($etapas);
        usort($etapas, static function (array $a, array $b): int {
            return $a['ordem'] <=> $b['ordem'] ?: strcmp($a['tipo'], $b['tipo']);
        });
        return $etapas;
    }

    /**
     * Início dos últimos meses, do mais antigo para o atual.
     *
     * Usa o fuso do usuário para o mês bater com o calendário de quem olha a
     * tela, não com o UTC do servidor.
     *
     * @param int $agora
     * @return array<int, array{inicio:int, fim:int}>
     */
    private static function meses(int $agora): array {
        $fuso = \core_date::get_user_timezone_object();
        $base = new \DateTime('@' . $agora);
        $base->setTimezone($fuso);
        $base->modify('first day of this month');
        $base->setTime(0, 0, 0);

        $meses = [];
        for ($deslocamento = self::SERIE_MESES - 1; $deslocamento >= 0; $deslocamento--) {
            $inicio = clone $base;
            $inicio->modify('-' . $deslocamento . ' months');
            $fim = clone $inicio;
            $fim->modify('+1 month');
            $meses[] = [
                'inicio' => $inicio->getTimestamp(),
                'fim' => $fim->getTimestamp(),
            ];
        }
        return $meses;
    }

    /**
     * Volume de registros criados dentro do intervalo exato solicitado.
     *
     * Diferente da série visual de seis meses, este resumo permite emitir
     * relatórios de qualquer mês histórico sem depender da janela do gráfico.
     *
     * @param array $enquetes
     * @param array $informes
     * @param array $publicacoes
     * @param array $listas
     * @param array $diarios
     * @param array $programacoes
     * @param int $inicio
     * @param int $fim
     * @return array<string, int>
     */
    private static function volume_periodo(
        array $enquetes,
        array $informes,
        array $publicacoes,
        array $listas,
        array $diarios,
        array $programacoes,
        int $inicio,
        int $fim,
        array $rotinas = []
    ): array {
        $contar = static function (array $itens) use ($inicio, $fim): int {
            return count(array_filter($itens, static function (array $item) use ($inicio, $fim): bool {
                $criado = (int) ($item['timecreated'] ?? 0);
                return $criado >= $inicio && $criado <= $fim;
            }));
        };

        return [
            'enquetes' => $contar($enquetes),
            'informes' => $contar($informes),
            'avisos' => $contar($publicacoes),
            'listas' => $contar($listas),
            'diarios' => $contar($diarios),
            'rotinas' => $contar($rotinas),
            'programacoes' => $contar($programacoes),
        ];
    }

    /**
     * Registros criados por mês e por modalidade (colunas empilhadas).
     *
     * @param array $enquetes
     * @param array $informes
     * @param array $publicacoes
     * @param array $listas
     * @param int $agora
     * @return array
     */
    private static function volume_modalidade(
        array $enquetes,
        array $informes,
        array $publicacoes,
        array $listas,
        int $agora,
        array $diarios = [],
        array $rotinas = []
    ): array {
        $modalidades = ['enquete', 'informe', 'publicacao', 'lista_presenca', 'diario', 'rotina'];
        $conjuntos = [
            'enquete' => $enquetes,
            'informe' => $informes,
            'publicacao' => $publicacoes,
            'lista_presenca' => $listas,
            'diario' => $diarios,
            'rotina' => $rotinas,
        ];

        $saida = [];
        foreach (self::meses($agora) as $mes) {
            $totais = [];
            foreach ($modalidades as $modalidade) {
                $totais[$modalidade] = count(array_filter(
                    $conjuntos[$modalidade],
                    static fn(array $item): bool => (int) $item['timecreated'] >= $mes['inicio']
                    && (int) $item['timecreated'] < $mes['fim']
                ));
            }
            $saida[] = ['mes' => $mes['inicio'], 'totais' => $totais];
        }
        return ['modalidades' => $modalidades, 'meses' => $saida];
    }

    /**
     * Enviados e respondidos das enquetes criadas em cada mês.
     *
     * A taxa é calculada no frontend a partir destes totais. O agrupamento é
     * pelo mês de criação da enquete: não há série histórica de respostas por
     * dia na tabela, e inventar uma seria pior que assumir a data da enquete.
     *
     * @param array $enquetes
     * @param int $agora
     * @return array
     */
    private static function taxa_enquete_serie(array $enquetes, int $agora): array {
        $saida = [];
        foreach (self::meses($agora) as $mes) {
            $enviados = 0;
            $respondidos = 0;
            foreach ($enquetes as $enquete) {
                $criada = (int) $enquete['timecreated'];
                if ($criada >= $mes['inicio'] && $criada < $mes['fim']) {
                    $enviados += (int) $enquete['enviados'];
                    $respondidos += (int) $enquete['respondidos'];
                }
            }
            $saida[] = ['mes' => $mes['inicio'], 'enviados' => $enviados, 'respondidos' => $respondidos];
        }
        return $saida;
    }

    /**
     * Cursos com maior carga horária no currículo (top 8).
     *
     * @param array $cursos
     * @return array
     */
    private static function carga_cursos(array $cursos): array {
        $lista = array_values(array_filter($cursos, static fn(array $curso): bool => (int) $curso['cargahorariatotal'] > 0));
        usort($lista, static function (array $a, array $b): int {
            return $b['cargahorariatotal'] <=> $a['cargahorariatotal'] ?: strcmp($a['name'], $b['name']);
        });
        return array_map(static fn(array $curso): array => [
            'nome' => (string) $curso['name'],
            'carga' => (int) $curso['cargahorariatotal'],
            'unidades' => (int) $curso['totalunidades'],
        ], array_slice($lista, 0, self::TOP_CURSOS));
    }

    /**
     * Eventos de programação por dia da semana (0 = domingo).
     *
     * @param array $programacoes
     * @param int $inicio
     * @param int $fim
     * @return array
     */
    private static function eventos_dia_semana(array $programacoes, int $inicio, int $fim): array {
        $totais = array_fill(0, 7, 0);
        $fuso = \core_date::get_user_timezone_object();
        foreach ($programacoes as $programacao) {
            foreach ($programacao['dias'] as $dia) {
                $data = (int) $dia['data'];
                if ($inicio > 0 && ($data < $inicio || $data > $fim)) {
                    continue;
                }
                $semana = (int) (new \DateTime('@' . $data))->setTimezone($fuso)->format('w');
                $totais[$semana] += (int) $dia['eventos'];
            }
        }
        $saida = [];
        foreach ($totais as $dia => $total) {
            $saida[] = ['dia' => $dia, 'total' => $total];
        }
        return $saida;
    }

    /**
     * Alertas do painel.
     *
     * Cada alerta vai como dado estruturado (`chave`, `valor`, `referencia`):
     * o texto fica no frontend, junto dos demais rótulos da tela.
     *
     * @param array $enquetes
     * @param array $listas
     * @param array $cursos
     * @param array $programacoes
     * @param array $presenca
     * @param array $pendentes
     * @param int $inicio
     * @param int $fim
     * @return array
     */
    private static function alertas(
        array $enquetes,
        array $listas,
        array $cursos,
        array $programacoes,
        array $presenca,
        array $pendentes,
        int $inicio,
        int $fim
    ): array {
        $alertas = [];

        // Enquetes abertas com taxa de resposta baixa.
        $baixas = array_values(array_filter($enquetes, static function (array $enquete) use ($fim): bool {
            if ($enquete['arquivada'] || ($enquete['datafim'] > 0 && $enquete['datafim'] < $fim)) {
                return false;
            }
            return (int) $enquete['enviados'] > 0 && (int) $enquete['taxa'] < self::TAXA_BAIXA;
        }));
        if ($baixas) {
            usort($baixas, static fn(array $a, array $b): int => $a['taxa'] <=> $b['taxa']);
            $alertas[] = [
                'nivel' => 'alto',
                'chave' => 'enquete_taxa',
                'valor' => count($baixas),
                'referencia' => (string) $baixas[0]['name'],
                'taxa' => (int) $baixas[0]['taxa'],
            ];
        }

        // Fluxos parados na mesma etapa.
        $parados = array_values(array_filter(
            $pendentes,
            static fn(array $item): bool => $item['tempo'] >= self::DIAS_PARADO
        ));
        if ($parados) {
            $alertas[] = [
                'nivel' => 'medio',
                'chave' => 'fluxo_parado',
                'valor' => count($parados),
                'referencia' => (string) $parados[0]['nome'],
                'dias' => (int) $parados[0]['tempo'],
            ];
        }

        // Listas de presença com muitas ausências.
        $ausentes = [];
        foreach ($listas as $lista) {
            $id = (int) $lista['id'];
            if (
                ($inicio > 0 && (int) $lista['timecreated'] < $inicio)
                    || ($fim > 0 && (int) $lista['timecreated'] > $fim)
            ) {
                continue;
            }
            $contagem = $presenca['porLista'][$id] ?? null;
            if (!$contagem) {
                continue;
            }
            $total = $contagem['presentes'] + $contagem['ausentes'];
            if ($total > 0 && (int) round(($contagem['ausentes'] / $total) * 100) >= self::AUSENCIA_ALTA) {
                $ausentes[] = [
                    'nome' => (string) $lista['name'],
                    'percentual' => (int) round(($contagem['ausentes'] / $total) * 100),
                ];
            }
        }
        if ($ausentes) {
            usort($ausentes, static fn(array $a, array $b): int => $b['percentual'] <=> $a['percentual']);
            $alertas[] = [
                'nivel' => 'medio',
                'chave' => 'lista_ausencias',
                'valor' => count($ausentes),
                'referencia' => (string) $ausentes[0]['nome'],
                'percentual' => (int) $ausentes[0]['percentual'],
            ];
        }

        // Cursos sem vínculo completo (PPC, currículo, perfil e turmas).
        $semvinculo = count(array_filter(
            $cursos,
            static fn(array $curso): bool => $curso['situacaovinculo'] !== 'completo'
        ));
        if ($semvinculo > 0) {
            $alertas[] = [
                'nivel' => 'medio',
                'chave' => 'curso_vinculo',
                'valor' => $semvinculo,
            ];
        }

        // Programações sem nenhum dia no mês corrente.
        $iniciomes = (int) (new \DateTime(
            'first day of this month 00:00:00',
            \core_date::get_user_timezone_object()
        ))->getTimestamp();
        $vaziames = 0;
        foreach ($programacoes as $programacao) {
            $temmes = false;
            foreach ($programacao['dias'] as $dia) {
                if ((int) $dia['data'] >= $iniciomes && (int) $dia['data'] <= $fim) {
                    $temmes = true;
                    break;
                }
            }
            if (!$temmes) {
                $vaziames++;
            }
        }
        if ($vaziames > 0) {
            $alertas[] = [
                'nivel' => 'baixo',
                'chave' => 'programacao_vazia',
                'valor' => $vaziames,
            ];
        }

        return $alertas;
    }

    /**
     * Frequência dos discentes por unidade didática contra a regra do projeto.
     *
     * A presença sai das listas de presença: cada evento da lista carrega as
     * unidades didáticas em `unidadeids`, e o projeto pedagógico da lista traz a
     * referência (`frequencia`). A conta é **por lista** (uma lista com eventos
     * de duas agendas no mesmo encontro conta uma vez) e usa a marcação efetiva
     * de `presenca` (inclusive a retificada no Relatório por discente). O alerta é
     * por discente e unidade e é recalculado a cada carga — por isso ele se
     * mantém atualizado e só sai quando a presença passa de referência +
     * `MARGEM_FREQUENCIA` (com 75, some em 81%).
     *
     * Com nomes, cada alerta traz o curso acadêmico (vínculo do projeto da lista),
     * as turmas do discente nesse vínculo e as subturmas dele nessas turmas.
     *
     * @return array lista de {userid, usuario, unidadeid, unidade, percentual,
     *               presencas, total, referencia, situacao, cursos, turmas, subturmas}
     */
    public static function alertas_frequencia(bool $incluirnomes = true): array {
        global $DB;

        $sql = "SELECT ev.id, a.userid, a.presenca, l.id AS listaid, l.projetoid, ev.unidadeids,
                       ev.starttime, ev.endtime, p.frequencia
                  FROM {" . listas_presenca::TABELA_ALUNO . "} a
                  JOIN {" . listas_presenca::TABELA_LISTA . "} l ON l.id = a.listaid
                  JOIN {" . listas_presenca::TABELA_EVENTO . "} ev ON ev.listaid = l.id
                  JOIN {" . projetos::TABELA . "} p ON p.id = l.projetoid
                 WHERE p.frequencia > 0
                   AND ev.unidadeids IS NOT NULL
                   AND ev.unidadeids <> ''";

        $contagem = [];
        $vistas = [];
        $registros = $DB->get_recordset_sql($sql, []);
        foreach ($registros as $registro) {
            $ids = json_decode((string) $registro->unidadeids, true);
            if (!is_array($ids)) {
                continue;
            }
            $userid = (int) $registro->userid;
            $referencia = (int) $registro->frequencia;
            foreach (comum::ids_array($ids) as $unidadeid) {
                $chave = $userid . ':' . $unidadeid;
                // Uma vez por lista: os eventos da mesma lista são o mesmo encontro
                // (vale a maior duração entre eles, a hora-aula do encontro).
                $duracao = listas_presenca::duracao_horas((string) $registro->starttime, (string) $registro->endtime);
                if (isset($vistas[$chave][(int) $registro->listaid])) {
                    $anterior = $vistas[$chave][(int) $registro->listaid];
                    if ($duracao > $anterior && (string) $registro->presenca !== 'P') {
                        $contagem[$chave]['horasausentes'] += $duracao - $anterior;
                    }
                    $vistas[$chave][(int) $registro->listaid] = max($anterior, $duracao);
                    continue;
                }
                $vistas[$chave][(int) $registro->listaid] = $duracao;
                if (!isset($contagem[$chave])) {
                    $contagem[$chave] = [
                        'userid' => $userid,
                        'unidadeid' => $unidadeid,
                        'presencas' => 0,
                        'total' => 0,
                        'referencia' => $referencia,
                        'projetoids' => [],
                        'horasausentes' => 0.0,
                    ];
                }
                // O mesmo discente pode estar em projetos diferentes na mesma
                // unidade: vale a referência mais alta, a mais exigente das duas.
                $contagem[$chave]['referencia'] = max($contagem[$chave]['referencia'], $referencia);
                $contagem[$chave]['projetoids'][(int) $registro->projetoid] = (int) $registro->projetoid;
                $contagem[$chave]['total']++;
                if ((string) $registro->presenca === 'P') {
                    $contagem[$chave]['presencas']++;
                } else {
                    $contagem[$chave]['horasausentes'] += $duracao;
                }
            }
        }
        $registros->close();

        // Presença em relação à carga horária da unidade (regra única do plugin).
        $cargas = listas_presenca::cargas_das_unidades(array_column($contagem, 'unidadeid'));
        $alertas = [];
        foreach ($contagem as $chave => $linha) {
            if ($linha['total'] <= 0) {
                continue;
            }
            $calculo = listas_presenca::percentual_presenca((float) $linha['horasausentes'],
                (int) ($cargas[$linha['unidadeid']] ?? 0), (int) $linha['presencas'], (int) $linha['total']);
            $percentual = (int) round((float) $calculo['percentual']);
            $linha['base'] = $calculo['base'];
            $linha['cargahoraria'] = (int) ($cargas[$linha['unidadeid']] ?? 0);
            if ($percentual > $linha['referencia'] + self::MARGEM_FREQUENCIA) {
                continue;
            }
            $alertas[$chave] = $linha + ['percentual' => $percentual];
        }

        if (!$alertas) {
            return [];
        }
        // O dashboard precisa apenas do total agregado: não carrega nomes nem
        // devolve identificadores pessoais nesse caminho.
        if (!$incluirnomes) {
            return array_values(array_map(static fn(array $l): array => [
                'situacao' => (int) $l['percentual'] < (int) $l['referencia'] ? 'abaixo' : 'proxima',
            ], $alertas));
        }

        $userids = array_values(array_unique(array_column($alertas, 'userid')));
        $nomes = usuarios::nomes_por_ids($userids);
        $unidades = $DB->get_records_list(
            unidades::TABELA_UNIDADE,
            'id',
            array_values(array_unique(array_column($alertas, 'unidadeid'))),
            '',
            'id, title, sigla'
        );
        // Contexto acadêmico: vínculos dos projetos (curso + turmas), turmas do
        // discente (`_turma_usuario`) e subturmas dele nessas turmas (JSON).
        $projetoids = [];
        foreach ($alertas as $linha) {
            $projetoids += $linha['projetoids'];
        }
        [$inprj, $parprj] = $DB->get_in_or_equal(array_values($projetoids), SQL_PARAMS_NAMED, 'prj');
        $vinculos = $DB->get_records_select(cursos::TABELA_VINCULO, "projetoid $inprj", $parprj, '',
            'id, cursoid, projetoid, turmaids');
        $nomescursos = [];
        $cursoids = array_values(array_unique(array_map(static fn($v): int => (int) $v->cursoid, $vinculos)));
        if ($cursoids) {
            foreach ($DB->get_records_list(cursos::TABELA_CURSO, 'id', $cursoids, '', 'id, title, sigla') as $curso) {
                $nomescursos[(int) $curso->id] = (string) $curso->title . ($curso->sigla ? ' (' . $curso->sigla . ')' : '');
            }
        }
        [$inusr, $parusr] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'usr');
        $turmasdousuario = [];
        foreach ($DB->get_records_select('local_gestaoacademica_turma_usuario', "userid $inusr", $parusr, '',
                'id, turmaid, userid') as $tu) {
            $turmasdousuario[(int) $tu->userid][(int) $tu->turmaid] = (int) $tu->turmaid;
        }
        $nomesturmas = [];
        foreach ($DB->get_records('local_gestaoacademica_turma', null, '', 'id, title') as $turma) {
            $nomesturmas[(int) $turma->id] = (string) $turma->title;
        }
        $subturmas = $DB->get_records('local_gestaoacademica_subturma', null, 'title ASC', 'id, title, turmaids, userids');
        $subturmasdousuario = [];
        foreach ($subturmas as $subturma) {
            $turmasdasub = comum::ids_array($subturma->turmaids ?? '[]');
            foreach (comum::ids_array($subturma->userids ?? '[]') as $uid) {
                $subturmasdousuario[$uid][] = ['nome' => (string) $subturma->title, 'turmaids' => $turmasdasub];
            }
        }

        $saida = [];
        foreach ($alertas as $linha) {
            $uid = (int) $linha['userid'];
            $minhas = $turmasdousuario[$uid] ?? [];
            $cursosdalinha = [];
            $turmasdalinha = [];
            foreach ($vinculos as $vinculo) {
                if (!isset($linha['projetoids'][(int) $vinculo->projetoid])) {
                    continue;
                }
                $turmasvinculo = array_values(array_intersect(comum::ids_array($vinculo->turmaids ?? '[]'), $minhas));
                if (!$turmasvinculo) {
                    continue;
                }
                $cursosdalinha[(int) $vinculo->cursoid] = $nomescursos[(int) $vinculo->cursoid] ?? '';
                foreach ($turmasvinculo as $tid) {
                    $turmasdalinha[$tid] = $nomesturmas[$tid] ?? '';
                }
            }
            $subturmasdalinha = [];
            foreach ($subturmasdousuario[$uid] ?? [] as $sub) {
                if (!$turmasdalinha || array_intersect($sub['turmaids'], array_keys($turmasdalinha))) {
                    $subturmasdalinha[] = $sub['nome'];
                }
            }
            $unidade = $unidades[$linha['unidadeid']] ?? null;
            $saida[] = [
                'userid' => $uid,
                'usuario' => (string) ($nomes[$uid] ?? 'Usuário removido'),
                'unidadeid' => (int) $linha['unidadeid'],
                'unidade' => $unidade
                    ? (string) $unidade->title . ($unidade->sigla ? ' (' . $unidade->sigla . ')' : '')
                    : 'Unidade didática',
                'percentual' => (int) $linha['percentual'],
                'presencas' => (int) $linha['presencas'],
                'total' => (int) $linha['total'],
                'referencia' => (int) $linha['referencia'],
                'base' => (string) $linha['base'],
                'cargahoraria' => (int) $linha['cargahoraria'],
                'horasausentes' => round((float) $linha['horasausentes'], 2),
                'situacao' => (int) $linha['percentual'] < (int) $linha['referencia'] ? 'abaixo' : 'proxima',
                'cursos' => array_values(array_filter($cursosdalinha)),
                'turmas' => array_values(array_filter($turmasdalinha)),
                'subturmas' => array_values(array_unique($subturmasdalinha)),
            ];
        }

        usort($saida, static function (array $a, array $b): int {
            return [$a['percentual'], $a['usuario']] <=> [$b['percentual'], $b['usuario']];
        });

        return $saida;
    }

    /**
     * Indicadores acadêmicos agregados: notas, situação acadêmica, gestão de
     * conteúdo e análise cognitiva (classificação, TRI e pareceres).
     *
     * Só contagens e médias, nunca nomes ou ids de estudantes. Cada bloco segue
     * a chave de leitura do relatório de onde o dado vem; sem a chave o bloco
     * sai `null` e a tela informa que ele não está autorizado.
     *
     * @param int $userid usuário da sessão
     * @param int $inicio início do período (0 = tudo)
     * @param int $fim fim do período
     * @return array
     */
    private static function academico(int $userid, int $inicio, int $fim): array {
        global $DB;

        // O período filtra o que foi lançado ou alterado nele (timemodified).
        $periodo = '';
        $params = [];
        if ($inicio > 0) {
            $periodo = ' AND timemodified >= :inicio AND timemodified <= :fim';
            $params = ['inicio' => $inicio, 'fim' => $fim];
        }

        $notas = null;
        if (autorizacoes::pode('rel_curso', $userid) || autorizacoes::pode('rel_historico', $userid)) {
            $linha = $DB->get_record_sql(
                "SELECT COUNT(1) AS total,
                        SUM(CASE WHEN avaliacaoid = 0 THEN 1 ELSE 0 END) AS unidade,
                        COUNT(DISTINCT userid) AS discentes,
                        COUNT(DISTINCT unidadecurricularid) AS unidades,
                        AVG(nota) AS media,
                        AVG(CASE WHEN avaliacaoid = 0 THEN nota ELSE NULL END) AS mediaunidade
                   FROM {" . avaliacao_aprendizagem::TABELA . "}
                  WHERE nota IS NOT NULL" . $periodo,
                $params
            );
            $notas = [
                'total' => (int) ($linha->total ?? 0),
                'notasUnidade' => (int) ($linha->unidade ?? 0),
                'discentes' => (int) ($linha->discentes ?? 0),
                'unidades' => (int) ($linha->unidades ?? 0),
                'media' => ($linha->media ?? null) === null ? null : round((float) $linha->media, 2),
                'mediaUnidade' => ($linha->mediaunidade ?? null) === null
                    ? null : round((float) $linha->mediaunidade, 2),
            ];
        }

        $situacao = null;
        if (autorizacoes::pode('rel_historico', $userid)) {
            $situacao = [];
            foreach (['curso', 'unidade', 'ementa', 'conteudo'] as $tipo) {
                $situacao[$tipo] = ['concluido' => 0, 'em_andamento' => 0, 'nao_concluido' => 0];
            }
            $linhas = $DB->get_recordset_sql(
                "SELECT tiporef, status, COUNT(1) AS total
                   FROM {" . historico_discente::TABELA . "}
                  WHERE 1 = 1" . $periodo . "
               GROUP BY tiporef, status",
                $params
            );
            foreach ($linhas as $linha) {
                $tipo = (string) $linha->tiporef;
                $status = (string) $linha->status;
                if (isset($situacao[$tipo][$status])) {
                    $situacao[$tipo][$status] += (int) $linha->total;
                }
            }
            $linhas->close();
        }

        // Estado atual da gestão de conteúdo (não segue o período).
        $conteudo = null;
        if (autorizacoes::pode('rel_curso', $userid)) {
            $conteudo = [
                'livros' => (int) $DB->count_records(livro_digital::TABELA),
                'capitulos' => (int) $DB->count_records(livro_digital::TABELA_CAPITULO),
                'capitulosRelacionados' => (int) $DB->count_records_sql(
                    "SELECT COUNT(DISTINCT capituloid) FROM {" . livro_digital::TABELA_RELACAO . "}"
                ),
                'selecoes' => (int) $DB->count_records(livro_digital::TABELA_SELECAO),
                'relacoes' => (int) $DB->count_records(livro_digital::TABELA_RELACAO)
                    + (int) $DB->count_records(livro_digital::TABELA_SELECAO_RELACAO),
            ];
        }

        // Classificação e TRI são estado atual; os pareceres seguem o período.
        $cognitivo = null;
        if (autorizacoes::pode('rel_neuro', $userid)) {
            $calibracao = $DB->get_record_sql(
                "SELECT COUNT(1) AS itens, MAX(calibradoem) AS ultima FROM {" . tri::TABELA_ITEM . "}"
            );
            $cognitivo = [
                'questoesClassificadas' => (int) $DB->count_records_sql(
                    "SELECT COUNT(DISTINCT questionid) FROM {" . classificador::TABELA . "} WHERE tiporelacao = :tipo",
                    ['tipo' => 'funcao']
                ),
                'itensCalibrados' => (int) ($calibracao->itens ?? 0),
                'ultimaCalibracao' => (int) ($calibracao->ultima ?? 0),
                'pessoasMedidas' => (int) $DB->count_records_sql(
                    "SELECT COUNT(DISTINCT userid) FROM {" . tri::TABELA_PESSOA . "}"
                ),
                'medidas' => (int) $DB->count_records(tri::TABELA_MEDIDA),
                'pareceres' => (int) $DB->count_records_select(
                    'local_gestaoacademica_cognitivo_parecer',
                    '1 = 1' . $periodo,
                    $params
                ),
            ];
        }

        return [
            'notas' => $notas,
            'situacao' => $situacao,
            'conteudo' => $conteudo,
            'cognitivo' => $cognitivo,
        ];
    }

    /**
     * Contagens dos cadastros da Gestão, por área.
     *
     * O Dashboard mostra o estado atual dos cadastros (quantos grupos, turmas,
     * unidades, modalidades etc. existem), independente do período escolhido:
     * são dados de configuração, não de movimento. Cada linha é um
     * `count_records` — barato e sem carga por linha.
     *
     * @return array{total:int,grupos:array}
     */
    private static function cadastros(): array {
        $grupos = [
            [
                'chave' => 'estrutura',
                'rotulo' => 'Estrutura acadêmica',
                'itens' => [
                    self::contagem('grupos', 'Grupos', 'local_gestaoacademica_grupo'),
                    self::contagem('turmas', 'Turmas', 'local_gestaoacademica_turma'),
                    self::contagem('subturmas', 'Subturmas', 'local_gestaoacademica_subturma'),
                    self::contagem('setores', 'Setores', estrutura::TABELA_SETOR),
                    self::contagem('ocupacoes', 'Ocupações', estrutura::TABELA_OCUPACAO),
                    self::contagem('contextos', 'Contextos ocupacionais', estrutura::TABELA_CONTEXTO),
                    self::contagem('autorizacoes', 'Perfis com autorização configurada', autorizacoes::TABELA),
                ],
            ],
            [
                'chave' => 'pessoas',
                'rotulo' => 'Pessoas e competências',
                'itens' => [
                    self::contagem('designacoes', 'Designações', docencias::TABELA),
                    self::contagem('competencias', 'Competências', competencias::TABELA_COMPETENCIA),
                    self::contagem('perfis', 'Perfis por competências', competencias::TABELA_PERFIL),
                    self::contagem('funcoes', 'Funções cognitivas', competencias::TABELA_FUNCAO_COGNITIVA),
                    self::contagem(
                        'competenciamodalidades',
                        'Modalidades de competência',
                        competencia_modalidades::TABELA
                    ),
                    self::contagem('quadros', 'Quadros', especialidades::TABELA_QUADRO),
                    self::contagem('especialidades', 'Especialidades', especialidades::TABELA_ESPECIALIDADE),
                    self::contagem('certificacoes', 'Certificações', especialidades::TABELA_CERTIFICACAO),
                ],
            ],
            [
                'chave' => 'curriculo',
                'rotulo' => 'Currículo, cursos e avaliação',
                'itens' => [
                    self::contagem('unidades', 'Unidades didáticas', unidades::TABELA_UNIDADE),
                    self::contagem('ementas', 'Ementas', unidades::TABELA_EMENTA),
                    self::contagem('conteudos', 'Conteúdos curriculares', unidades::TABELA_ELEMENTO),
                    self::contagem('curriculos', 'Currículos', curriculos::TABELA_CURRICULO),
                    self::contagem('curriculovinculos', 'Unidades vinculadas a currículos', curriculos::TABELA_VINCULO),
                    self::contagem('modulos', 'Módulos', curriculos::TABELA_MODULO),
                    self::contagem('periodos', 'Períodos', curriculos::TABELA_PERIODO),
                    self::contagem('campos', 'Campos curriculares', curriculos::TABELA_CAMPO),
                    self::contagem('avaliacaotipos', 'Modalidades de avaliação', curriculos::TABELA_AVALIACAO_TIPO),
                    self::contagem('avaliacoes', 'Avaliações', curriculos::TABELA_AVALIACAO),
                    self::contagem('cursotipos', 'Modalidades de curso', cursos::TABELA_TIPO),
                    self::contagem('cursos', 'Cursos', cursos::TABELA_CURSO),
                    self::contagem('projetos', 'Projetos pedagógicos', projetos::TABELA),
                    self::contagem('cursosvinculos', 'Vínculos de curso', cursos::TABELA_VINCULO),
                    self::contagem('livros', 'Livros digitais (gestão de conteúdo)', livro_digital::TABELA),
                    self::contagem('classificacoes', 'Relações item × função', classificador::TABELA),
                    self::contagem('atividades', 'Atividades especializadas', neuro_atividades::TABELA),
                ],
            ],
            [
                'chave' => 'fluxos',
                'rotulo' => 'Serviços e fluxos',
                'itens' => [
                    self::contagem('fluxotipos', 'Modalidades de fluxo', enquetes::TABELA_TIPO),
                    self::contagem('enquetemodalidades', 'Modalidades de enquete', enquetes::TABELA_MODALIDADE),
                    self::contagem(
                        'informemodalidades',
                        'Modalidades de formulário',
                        informes::TABELA_MODALIDADE_TEXTO
                    ),
                    self::contagem('checklists', 'Modalidades de check-list', informes::TABELA_MODALIDADE),
                    self::contagem(
                        'avisomodalidades',
                        'Modalidades de aviso',
                        publicacoes::TABELA_MODALIDADE
                    ),
                    self::contagem(
                        'listamodalidades',
                        'Modalidades de lista de presença',
                        lista_modalidades::TABELA_MODALIDADE
                    ),
                    self::contagem(
                        'diariomodalidades',
                        'Modalidades de diário de instrução',
                        diario_modalidades::TABELA_MODALIDADE
                    ),
                    self::contagem(
                        'rotinamodalidades',
                        'Modalidades de diário de rotina',
                        rotinas::TABELA_MODALIDADE
                    ),
                    self::contagem('agendas', 'Agendas', programacao::TABELA_AGENDA),
                    self::contagem('horarios', 'Modalidades de horário', programacao::TABELA_MODALIDADE),
                    self::contagem('legendacategorias', 'Modalidades de legenda', legendas::TABELA_CATEGORIA),
                    self::contagem('legendas', 'Legendas', legendas::TABELA_LEGENDA),
                    self::contagem('metodologias', 'Metodologias didáticas', metodologias::TABELA),
                ],
            ],
        ];

        $total = 0;
        foreach ($grupos as &$grupo) {
            $grupo['total'] = (int) array_sum(array_column($grupo['itens'], 'total'));
            $total += $grupo['total'];
        }
        unset($grupo);

        return ['total' => $total, 'grupos' => $grupos];
    }

    /**
     * Uma linha de contagem de cadastro.
     *
     * @param string $chave
     * @param string $rotulo
     * @param string $tabela
     * @return array{chave:string,rotulo:string,total:int}
     */
    private static function contagem(string $chave, string $rotulo, string $tabela): array {
        global $DB;
        return [
            'chave' => $chave,
            'rotulo' => $rotulo,
            'total' => (int) $DB->count_records($tabela),
        ];
    }
}
