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

use local_gestaoacademica\local\capabilities;

/**
 * Histórico acadêmico docente (relatório por docente do Relatório).
 *
 * O docente é quem tem **designação** cadastrada (`_docencia`), a mesma base que
 * habilita os eventos da lista de presença e do diário de instrução (§1). Dele
 * saem as unidades didáticas em que leciona (com a vigência de cada designação),
 * os eventos da programação que citam essas unidades e a participação nos
 * fluxos: encaminhou (`_enquete.usermodified`), respondeu (`_resposta`),
 * analisou (etapa de análise concluída por ele) e arquivou (etapa de
 * arquivamento concluída por ele ou `arquivadapor`).
 *
 * Os avisos em que é citado saem de `publicacoes::publicacoes_do_usuario()`, a
 * leitura única dos valores por token que a privacidade já usa.
 *
 * Tudo é leitura: nada é gravado nem auditado aqui (§10).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class historico_docente {
    /** Teto de docentes listados no seletor, como nos demais relatórios. */
    public const LIMITE_USUARIOS = 500;

    /** Etapa de análise do fluxo (§11). */
    public const ETAPA_ANALISE = 'analise';

    /** Etapa de arquivamento do fluxo (§11). */
    public const ETAPA_ARQUIVAMENTO = 'arquivamento';

    /**
     * Docentes com designação cadastrada, em ordem de nome.
     *
     * @param int $limite máximo de docentes
     * @return array lista de ['id' => int, 'nome' => string, 'username' => string]
     */
    public static function usuarios(int $limite = self::LIMITE_USUARIOS, int $solicitante = 0): array {
        global $DB;

        $userids = $DB->get_fieldset_select(docencias::TABELA, 'userid', 'userid > 0');
        $userids = array_values(array_unique(array_map('intval', $userids)));
        // O seletor mostra o **escopo** de quem consulta (GA-05): a gestão vê todos
        // e o docente vê a si mesmo e quem compartilha unidade didática com ele.
        if ($solicitante > 0 && !capabilities::can_for(capabilities::MANAGE, $solicitante)) {
            $userids = array_values(array_filter(
                $userids,
                static fn(int $userid): bool => self::pode_ver($userid, $solicitante)
            ));
        }
        if (!$userids) {
            return [];
        }

        // usuarios::por_ids() já resolve o nome completo em uma consulta e
        // descarta usuário excluído; o teto é aplicado depois da ordem.
        $lista = usuarios::por_ids($userids);
        if ($limite > 0) {
            $lista = array_slice($lista, 0, $limite);
        }
        return $lista;
    }

    /**
     * Autorização por docente (GA-05).
     *
     * A capability geral não basta: o relatório mostra eventos, participação nos
     * fluxos e avisos em que a pessoa é citada. Abre para a gestão (`manage`),
     * para o próprio docente e para quem compartilha ao menos uma unidade
     * didática em vigor com ele — o vínculo acadêmico do docente.
     *
     * @param int $alvo docente consultado
     * @param int $solicitante usuário da sessão
     * @return bool
     */
    public static function pode_ver(int $alvo, int $solicitante = 0): bool {
        global $USER;

        $solicitante = $solicitante ?: (int) $USER->id;
        if ($alvo <= 0 || $solicitante <= 0) {
            return false;
        }
        if ($alvo === $solicitante || capabilities::can_for(capabilities::MANAGE, $solicitante)) {
            return true;
        }
        $minhas = docencias::unidades_em_vigor($solicitante);
        if (!$minhas) {
            return false;
        }
        return (bool) array_intersect($minhas, docencias::unidades_em_vigor($alvo));
    }

    /**
     * Visão completa do docente: unidades, eventos e participação nos fluxos.
     *
     * @param int $userid docente
     * @return array
     */
    public static function relatorio(int $userid): array {
        global $DB;

        $campos = 'id, firstname, lastname, firstnamephonetic, lastnamephonetic, middlename, alternatename, username';
        $usuario = $DB->get_record('user', ['id' => $userid, 'deleted' => 0], $campos);
        if (!$usuario) {
            throw new \moodle_exception('erro_usuario_invalido', 'local_gestaoacademica');
        }

        $unidades = self::unidades($userid);
        $unidadeids = array_map(static fn(array $unidade): int => (int) $unidade['id'], $unidades);

        $participacao = self::participacao($userid);
        $registros = self::registros($userid, array_keys($participacao));

        $fluxos = [];
        foreach (enquetes::MODALIDADES as $modalidade) {
            $fluxos[$modalidade] = [
                'resumo' => [
                    'encaminhados' => 0,
                    'respondidos' => 0,
                    'analisados' => 0,
                    'arquivados' => 0,
                ],
                'itens' => [],
            ];
        }

        foreach ($registros as $registro) {
            $enqueteid = (int) $registro->id;
            $modalidade = (string) $registro->modalidade;
            if (!isset($fluxos[$modalidade])) {
                continue;
            }

            $dados = $participacao[$enqueteid] ?? [];
            $item = [
                'id' => $enqueteid,
                'titulo' => (string) $registro->title,
                'modalidade' => $modalidade,
                'data' => (int) $registro->timecreated,
                'encaminhado' => (int) $registro->usermodified === $userid,
                'respondido' => (bool) ($dados['respondeu'] ?? false),
                'analisado' => (bool) ($dados['analisou'] ?? false),
                'arquivado' => (bool) ($dados['arquivou'] ?? false) || (int) $registro->arquivadapor === $userid,
            ];

            $fluxos[$modalidade]['itens'][] = $item;
            $fluxos[$modalidade]['resumo']['encaminhados'] += $item['encaminhado'] ? 1 : 0;
            $fluxos[$modalidade]['resumo']['respondidos'] += $item['respondido'] ? 1 : 0;
            $fluxos[$modalidade]['resumo']['analisados'] += $item['analisado'] ? 1 : 0;
            $fluxos[$modalidade]['resumo']['arquivados'] += $item['arquivado'] ? 1 : 0;
        }

        return [
            'usuario' => [
                'id' => (int) $usuario->id,
                'nome' => fullname($usuario),
                'username' => (string) $usuario->username,
            ],
            'unidades' => $unidades,
            'designacoes' => self::designacoes($userid),
            'eventos' => self::eventos($unidadeids),
            'enquetes' => $fluxos[enquetes::MODALIDADES[0]] ?? null,
            'informes' => $fluxos[informes::MODALIDADE] ?? null,
            'listas_presenca' => $fluxos[listas_presenca::MODALIDADE] ?? null,
            'diarios' => $fluxos[diarios::MODALIDADE] ?? null,
            'publicacoes' => self::citacoes($userid),
        ];
    }

    /**
     * Unidades didáticas em que o docente tem designação.
     *
     * A vigência é a mesma regra de `docencias::unidades_em_vigor()`: o início
     * é inclusivo e o término vale até o fim do dia. Uma unidade citada em mais
     * de uma designação aparece uma vez, com a vigência acumulada.
     *
     * @param int $userid
     * @param int|null $agora instante de referência (testes); nulo usa o atual
     * @return array lista de ['id','nome','codigo','emvigor','inicio','fim','designacoes']
     */
    public static function unidades(int $userid, ?int $agora = null): array {
        global $DB;

        if ($userid <= 0) {
            return [];
        }
        $agora = $agora ?? time();

        $mapa = [];
        $designacoes = $DB->get_records(docencias::TABELA, ['userid' => $userid], 'datainicio DESC, id DESC');
        foreach ($designacoes as $designacao) {
            $inicio = (int) $designacao->datainicio;
            $fim = (int) $designacao->datafim;
            // O término é inclusivo: o último dia inteiro conta.
            $emvigor = self::em_vigor($inicio, $fim, $agora);
            foreach (comum::ids_array($designacao->unidadeids) as $unidadeid) {
                $mapa[$unidadeid] ??= [
                    'id' => $unidadeid,
                    'emvigor' => false,
                    'inicio' => 0,
                    'fim' => 0,
                    'designacoes' => [],
                ];
                $mapa[$unidadeid]['emvigor'] = $mapa[$unidadeid]['emvigor'] || $emvigor;
                $mapa[$unidadeid]['inicio'] = max($mapa[$unidadeid]['inicio'], $inicio);
                $mapa[$unidadeid]['fim'] = max($mapa[$unidadeid]['fim'], $fim);
                $mapa[$unidadeid]['designacoes'][(string) $designacao->title] = (string) $designacao->title;
            }
        }

        if (!$mapa) {
            return [];
        }

        $nomes = $DB->get_records_list(
            'local_gestaoacademica_unidade_curricular',
            'id',
            array_keys($mapa),
            '',
            'id, title'
        );
        $saida = [];
        foreach ($mapa as $unidadeid => $dados) {
            if (!isset($nomes[$unidadeid])) {
                continue;
            }
            $saida[] = [
                'id' => (int) $unidadeid,
                'nome' => (string) $nomes[$unidadeid]->title,
                'codigo' => (string) $nomes[$unidadeid]->title,
                'emvigor' => (bool) $dados['emvigor'],
                'inicio' => (int) $dados['inicio'],
                'fim' => (int) $dados['fim'],
                'designacoes' => array_values($dados['designacoes']),
            ];
        }
        usort($saida, static fn(array $a, array $b): int => strcasecmp($a['nome'], $b['nome']));
        return $saida;
    }

    /**
     * Designações do docente com as certificações de cada uma.
     *
     * A certificação é da **designação**, não da unidade didática: o mesmo
     * docente pode ter certificações diferentes em designações distintas. Os
     * títulos e as siglas saem em uma consulta só, como em `docencias::listar()`.
     *
     * @param int $userid
     * @param int|null $agora instante de referência (testes); nulo usa o atual
     * @return array lista de ['titulo','inicio','fim','emvigor','certificacoes']
     */
    public static function designacoes(int $userid, ?int $agora = null): array {
        global $DB;

        if ($userid <= 0) {
            return [];
        }
        $agora = $agora ?? time();

        $registros = $DB->get_records(docencias::TABELA, ['userid' => $userid], 'datainicio DESC, id DESC');
        if (!$registros) {
            return [];
        }

        $ids = [];
        foreach ($registros as $registro) {
            foreach (comum::ids_array($registro->certificacaoids) as $certificacaoid) {
                $ids[$certificacaoid] = $certificacaoid;
            }
        }
        $certificacoes = $ids
            ? $DB->get_records_list(especialidades::TABELA_CERTIFICACAO, 'id', array_values($ids), '', 'id, title, sigla')
            : [];

        $saida = [];
        foreach ($registros as $registro) {
            $lista = [];
            foreach (comum::ids_array($registro->certificacaoids) as $certificacaoid) {
                if (!isset($certificacoes[$certificacaoid])) {
                    continue;
                }
                $lista[] = [
                    'id' => (int) $certificacaoid,
                    'nome' => (string) $certificacoes[$certificacaoid]->title,
                    'sigla' => (string) $certificacoes[$certificacaoid]->sigla,
                ];
            }
            $inicio = (int) $registro->datainicio;
            $fim = (int) $registro->datafim;
            $saida[] = [
                'titulo' => (string) $registro->title,
                'inicio' => $inicio,
                'fim' => $fim,
                'emvigor' => self::em_vigor($inicio, $fim, $agora),
                'certificacoes' => $lista,
            ];
        }
        return $saida;
    }

    /**
     * Vigência de uma designação no instante pedido (término inclusivo).
     *
     * @param int $inicio
     * @param int $fim
     * @param int $agora
     * @return bool
     */
    private static function em_vigor(int $inicio, int $fim, int $agora): bool {
        return ($inicio <= 0 || $inicio <= $agora) && ($fim <= 0 || $agora < $fim + DAYSECS);
    }

    /**
     * Eventos da programação que citam alguma unidade didática do docente.
     *
     * O `unidadeids` do evento é JSON em coluna de texto (§16), então a
     * interseção é feita em PHP — não há tabela de vínculo evento × unidade.
     *
     * @param int[] $unidadeids unidades do docente
     * @return array lista de ['id','nome','data','starttime','endtime','agenda','unidades']
     */
    public static function eventos(array $unidadeids): array {
        global $DB;

        $unidadeids = comum::ids_array($unidadeids);
        if (!$unidadeids) {
            return [];
        }

        $sql = "SELECT ev.id, ev.name, ev.starttime, ev.endtime, ev.unidadeids,
                       d.data, a.title AS agenda
                  FROM {" . programacao::TABELA_EVENTO . "} ev
                  JOIN {" . programacao::TABELA_DIA . "} d ON d.id = ev.diaid
                  JOIN {" . programacao::TABELA_PROGRAMACAO . "} p ON p.id = d.programacaoid
                  JOIN {" . programacao::TABELA_AGENDA . "} a ON a.id = p.agendaid
              ORDER BY d.data ASC, ev.starttime ASC, ev.id ASC";
        $registros = $DB->get_records_sql($sql);
        if (!$registros) {
            return [];
        }

        // Nomes das unidades de todos os eventos em uma consulta.
        $todas = [];
        foreach ($registros as $registro) {
            foreach (comum::ids_array($registro->unidadeids) as $unidadeid) {
                $todas[$unidadeid] = $unidadeid;
            }
        }
        $nomes = $todas
            ? $DB->get_records_list('local_gestaoacademica_unidade_curricular', 'id', array_values($todas), '', 'id, title')
            : [];

        $saida = [];
        foreach ($registros as $registro) {
            $doevento = comum::ids_array($registro->unidadeids);
            $comuns = array_values(array_intersect($doevento, $unidadeids));
            if (!$comuns) {
                continue;
            }
            $unidades = [];
            foreach ($comuns as $unidadeid) {
                if (isset($nomes[$unidadeid])) {
                    $unidades[] = (string) $nomes[$unidadeid]->title;
                }
            }
            $saida[] = [
                'id' => (int) $registro->id,
                'nome' => (string) $registro->name,
                'data' => (int) $registro->data,
                'starttime' => (string) $registro->starttime,
                'endtime' => (string) $registro->endtime,
                'agenda' => (string) $registro->agenda,
                'unidades' => $unidades,
            ];
        }
        return $saida;
    }

    /**
     * Participação do docente nos fluxos, por enquete.
     *
     * @param int $userid
     * @return array enqueteid → ['analisou' => bool, 'arquivou' => bool, 'respondeu' => bool]
     */
    private static function participacao(int $userid): array {
        global $DB;

        $mapa = [];
        $etapas = $DB->get_records(
            tarefas::TABELA_ETAPA,
            ['userid' => $userid],
            'id ASC',
            'id, enqueteid, tipo, timeconcluida'
        );
        foreach ($etapas as $etapa) {
            $enqueteid = (int) $etapa->enqueteid;
            $mapa[$enqueteid] ??= ['analisou' => false, 'arquivou' => false, 'respondeu' => false];
            if ((int) $etapa->timeconcluida <= 0) {
                continue;
            }
            if ($etapa->tipo === self::ETAPA_ANALISE) {
                $mapa[$enqueteid]['analisou'] = true;
            }
            if ($etapa->tipo === self::ETAPA_ARQUIVAMENTO) {
                $mapa[$enqueteid]['arquivou'] = true;
            }
        }

        $respostas = $DB->get_records(enquetes::TABELA_RESPOSTA, ['userid' => $userid], 'id ASC', 'id, enqueteid');
        foreach ($respostas as $resposta) {
            $enqueteid = (int) $resposta->enqueteid;
            $mapa[$enqueteid] ??= ['analisou' => false, 'arquivou' => false, 'respondeu' => false];
            $mapa[$enqueteid]['respondeu'] = true;
        }
        return $mapa;
    }

    /**
     * Registros do plugin em que o docente participou.
     *
     * @param int $userid
     * @param array $enqueteids registros das etapas e das respostas
     * @return array id → registro (título, modalidade, datas e arquivamento)
     */
    private static function registros(int $userid, array $enqueteids): array {
        global $DB;

        $condicoes = ['e.usermodified = :autor', 'e.arquivadapor = :arquivista'];
        $params = ['autor' => $userid, 'arquivista' => $userid];
        $enqueteids = comum::ids_array($enqueteids);
        if ($enqueteids) {
            [$insql, $inparams] = $DB->get_in_or_equal($enqueteids, SQL_PARAMS_NAMED, 'enq');
            $condicoes[] = "e.id $insql";
            $params += $inparams;
        }

        $sql = "SELECT e.id, e.title, e.modalidade, e.timecreated, e.arquivadapor, e.usermodified
                  FROM {" . enquetes::TABELA_ENQUETE . "} e
                 WHERE " . implode(' OR ', $condicoes) . "
              ORDER BY e.timecreated DESC, e.id DESC";
        return $DB->get_records_sql($sql, $params);
    }

    /**
     * Avisos em que o docente é citado, com o texto renderizado.
     *
     * @param int $userid
     * @return array ['total' => int, 'itens' => lista de titulo/texto/data]
     */
    private static function citacoes(int $userid): array {
        $itens = [];
        foreach (publicacoes::publicacoes_do_usuario($userid) as $item) {
            $itens[] = [
                'titulo' => (string) $item['title'],
                'texto' => (string) $item['texto'],
                'data' => (int) $item['timecreated'],
            ];
        }
        return ['total' => count($itens), 'itens' => $itens];
    }
}
