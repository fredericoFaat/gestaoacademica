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
 * Plano de aprendizagem do discente (serviço da Gestão, somente leitura).
 *
 * O plano **não é gravado**: é a leitura de cada vínculo de curso
 * (`_curso_vinculo.turmaids`) que cita uma turma do usuário — a mesma regra que
 * torna alguém discente ({@see gestor::em_turma_vinculada()}). Por isso todo
 * discente "recebe" o plano no momento em que a turma dele é vinculada ao curso,
 * um por curso acadêmico, e o plano some quando o vínculo sai. Uma tabela
 * própria seria uma segunda fonte de verdade a manter em sincronia com as
 * turmas e os vínculos.
 *
 * As unidades didáticas, as ementas e os conteúdos curriculares vêm da montagem
 * do Relatório discente ({@see historico_discente::cursos_das_turmas()}), com a
 * situação de `_historico_status`: o que a gestão muda no relatório aparece no
 * plano na próxima leitura.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class planos_aprendizagem {
    /**
     * Assinatura das situações do discente em `_historico_status`.
     *
     * É o que a tela consulta de tempos em tempos para o plano reagir às
     * mudanças feitas no Relatório discente sem montar o plano inteiro a cada
     * consulta: só quando a assinatura muda a tela relê os planos. Entra cada
     * linha (tipo, referência, situação e `timemodified`), então duas gravações
     * no mesmo segundo ou a volta à situação anterior também mudam o valor.
     *
     * @param int $userid discente
     * @return string
     */
    public static function assinatura(int $userid): string {
        global $DB;

        if ($userid <= 0) {
            return '';
        }
        $linhas = [];
        $registros = $DB->get_recordset(historico_discente::TABELA, ['userid' => $userid], 'id ASC',
            'id, tiporef, refid, status, timemodified');
        foreach ($registros as $registro) {
            $linhas[] = $registro->id . ':' . $registro->tiporef . ':' . $registro->refid . ':'
                . $registro->status . ':' . $registro->timemodified;
        }
        $registros->close();
        return sha1(implode('|', $linhas));
    }

    /**
     * Planos de aprendizagem do usuário, um por curso acadêmico.
     *
     * @param int $userid discente
     * @return array lista de planos (curso, perfis por competências, unidades e resumo)
     */
    public static function planos(int $userid): array {
        global $DB;

        if ($userid <= 0) {
            return [];
        }
        $turmas = gestor::turmas_do_usuario($userid);
        if (!$turmas) {
            return [];
        }
        $situacoes = historico_discente::situacoes_do_usuario($userid);
        $cursos = historico_discente::cursos_das_turmas($userid, $turmas, $situacoes);
        if (!$cursos) {
            return [];
        }

        // Perfis por competências: o do vínculo do curso (herdado do projeto
        // pedagógico). Um curso pode ter mais de um vínculo com as turmas do
        // discente, então os perfis são reunidos sem repetir.
        $perfisporcurso = [];
        $registros = $DB->get_recordset('local_gestaoacademica_curso_vinculo', null, 'id', 'id, cursoid, perfilid, turmaids');
        foreach ($registros as $vinculo) {
            if (!array_intersect(comum::ids_array($vinculo->turmaids), $turmas) || (int) $vinculo->perfilid <= 0) {
                continue;
            }
            $perfisporcurso[(int) $vinculo->cursoid][(int) $vinculo->perfilid] = (int) $vinculo->perfilid;
        }
        $registros->close();

        $perfilids = [];
        foreach ($perfisporcurso as $ids) {
            $perfilids += $ids;
        }
        $perfis = $perfilids
            ? $DB->get_records_list(competencias::TABELA_PERFIL, 'id', array_values($perfilids), 'title ASC',
                'id, title, sigla, description, competenciaids')
            : [];
        $competenciaids = [];
        foreach ($perfis as $perfil) {
            foreach (comum::ids_array($perfil->competenciaids) as $id) {
                $competenciaids[$id] = $id;
            }
        }
        $competencias = $competenciaids
            ? $DB->get_records_list(competencias::TABELA_COMPETENCIA, 'id', array_values($competenciaids), 'title ASC',
                'id, title, description')
            : [];

        // Competências de cada conteúdo curricular do plano (`_elemento.competenciaids`),
        // lidas numa consulta só. O plano mostra, em cada conteúdo, só as que
        // também estão no perfil por competências do curso.
        $conteudoids = [];
        foreach ($cursos as $curso) {
            foreach ($curso['unidades'] as $unidade) {
                foreach ($unidade['ementas'] as $ementa) {
                    foreach ($ementa['conteudos'] as $conteudo) {
                        $conteudoids[(int) $conteudo['id']] = (int) $conteudo['id'];
                    }
                }
            }
        }
        $competenciasdoconteudo = [];
        if ($conteudoids) {
            foreach (
                $DB->get_records_list('local_gestaoacademica_unidade_curricular_elemento', 'id',
                    array_values($conteudoids), '', 'id, competenciaids') as $elemento
            ) {
                $competenciasdoconteudo[(int) $elemento->id] = comum::ids_array($elemento->competenciaids);
            }
        }

        $saida = [];
        foreach ($cursos as $curso) {
            $cursoid = (int) $curso['id'];
            // Competências do(s) perfil(is) do curso: o recorte das competências
            // mostradas nos conteúdos.
            $doperfil = [];
            foreach ($perfisporcurso[$cursoid] ?? [] as $perfilid) {
                foreach (isset($perfis[$perfilid]) ? comum::ids_array($perfis[$perfilid]->competenciaids) : [] as $id) {
                    $doperfil[$id] = true;
                }
            }
            $competenciasdoplano = static function (int $conteudoid) use ($competenciasdoconteudo, $doperfil, $competencias): array {
                $itens = [];
                foreach ($competenciasdoconteudo[$conteudoid] ?? [] as $id) {
                    if (isset($doperfil[$id], $competencias[$id])) {
                        $itens[] = ['id' => (int) $id, 'titulo' => (string) $competencias[$id]->title];
                    }
                }
                usort($itens, static fn(array $a, array $b): int => strcmp($a['titulo'], $b['titulo']));
                return $itens;
            };
            // Progresso de cada competência: os conteúdos curriculares distintos do
            // plano que têm a competência, e quantos deles estão concluídos (a
            // situação do Relatório discente). O mesmo conteúdo em duas ementas
            // conta uma vez.
            $porcompetencia = [];
            $vistos = [];
            foreach ($curso['unidades'] as $unidade) {
                foreach ($unidade['ementas'] as $ementa) {
                    foreach ($ementa['conteudos'] as $conteudo) {
                        $conteudoid = (int) $conteudo['id'];
                        if (isset($vistos[$conteudoid])) {
                            continue;
                        }
                        $vistos[$conteudoid] = true;
                        $concluido = $conteudo['situacao'] === historico_discente::STATUS_CONCLUIDO;
                        foreach ($competenciasdoconteudo[$conteudoid] ?? [] as $id) {
                            $porcompetencia[$id]['total'] = ($porcompetencia[$id]['total'] ?? 0) + 1;
                            $porcompetencia[$id]['concluidos'] = ($porcompetencia[$id]['concluidos'] ?? 0)
                                + ($concluido ? 1 : 0);
                        }
                    }
                }
            }
            $listaperfis = [];
            foreach ($perfisporcurso[$cursoid] ?? [] as $perfilid) {
                if (!isset($perfis[$perfilid])) {
                    continue;
                }
                $perfil = $perfis[$perfilid];
                $itens = [];
                foreach (comum::ids_array($perfil->competenciaids) as $id) {
                    if (isset($competencias[$id])) {
                        $total = (int) ($porcompetencia[$id]['total'] ?? 0);
                        $concluidos = (int) ($porcompetencia[$id]['concluidos'] ?? 0);
                        $itens[] = [
                            'id' => (int) $id,
                            'titulo' => (string) $competencias[$id]->title,
                            'descricao' => (string) ($competencias[$id]->description ?? ''),
                            // Sem conteúdo no plano o percentual é nulo (não 0%):
                            // nada a concluir não é o mesmo que nada concluído.
                            'conteudos' => $total,
                            'concluidos' => $concluidos,
                            'percentual' => $total > 0 ? (int) round($concluidos * 100 / $total) : null,
                        ];
                    }
                }
                $listaperfis[] = [
                    'id' => (int) $perfil->id,
                    'titulo' => (string) $perfil->title,
                    'sigla' => (string) ($perfil->sigla ?? ''),
                    'descricao' => (string) ($perfil->description ?? ''),
                    'competencias' => $itens,
                ];
            }
            $saida[] = [
                'curso' => [
                    'id' => $cursoid,
                    'titulo' => (string) $curso['nome'],
                    'situacao' => (string) $curso['situacao'],
                ],
                'perfis' => $listaperfis,
                'unidades' => array_map(fn(array $unidade): array => [
                    'id' => (int) $unidade['id'],
                    'titulo' => (string) $unidade['nome'],
                    'sigla' => (string) $unidade['codigo'],
                    'descricao' => (string) $unidade['descricao'],
                    'tipo' => (string) $unidade['tipo'],
                    'modulo' => (string) $unidade['modulo'],
                    'periodo' => (string) $unidade['periodo'],
                    'cargahoraria' => (float) $unidade['cargahoraria'],
                    'situacao' => (string) $unidade['situacao'],
                    'ementas' => array_map(fn(array $ementa): array => [
                        'id' => (int) $ementa['id'],
                        'titulo' => (string) $ementa['nome'],
                        'descricao' => (string) $ementa['descricao'],
                        'situacao' => (string) $ementa['situacao'],
                        'conteudos' => array_map(fn(array $conteudo): array => [
                            'id' => (int) $conteudo['id'],
                            'titulo' => (string) $conteudo['nome'],
                            'descricao' => (string) $conteudo['descricao'],
                            'teoria' => (bool) $conteudo['teoria'],
                            'pratica' => (bool) $conteudo['pratica'],
                            'situacao' => (string) $conteudo['situacao'],
                            // Só as competências do conteúdo que estão no perfil do curso.
                            'competencias' => $competenciasdoplano((int) $conteudo['id']),
                        ], $ementa['conteudos']),
                    ], $unidade['ementas']),
                ], $curso['unidades']),
                'resumo' => self::resumo($curso['unidades']),
            ];
        }
        return $saida;
    }

    /**
     * Contagem por situação das unidades, ementas e conteúdos do plano.
     *
     * @param array $unidades unidades de {@see historico_discente::cursos_das_turmas()}
     * @return array<string, array<string, int>>
     */
    private static function resumo(array $unidades): array {
        $vazio = array_fill_keys(historico_discente::STATUS_VALIDOS, 0) + ['total' => 0];
        $resumo = ['unidades' => $vazio, 'ementas' => $vazio, 'conteudos' => $vazio];
        $conteudosvistos = [];
        foreach ($unidades as $unidade) {
            $resumo['unidades'][$unidade['situacao']] = ($resumo['unidades'][$unidade['situacao']] ?? 0) + 1;
            $resumo['unidades']['total']++;
            foreach ($unidade['ementas'] as $ementa) {
                $resumo['ementas'][$ementa['situacao']] = ($resumo['ementas'][$ementa['situacao']] ?? 0) + 1;
                $resumo['ementas']['total']++;
                foreach ($ementa['conteudos'] as $conteudo) {
                    // O mesmo conteúdo pode estar em duas ementas: conta uma vez.
                    if (isset($conteudosvistos[$conteudo['id']])) {
                        continue;
                    }
                    $conteudosvistos[$conteudo['id']] = true;
                    $resumo['conteudos'][$conteudo['situacao']] = ($resumo['conteudos'][$conteudo['situacao']] ?? 0) + 1;
                    $resumo['conteudos']['total']++;
                }
            }
        }
        return $resumo;
    }
}
