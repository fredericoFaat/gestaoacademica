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
 * Porta de escrita do currículo da gestão curricular (AGENTS.md §16).
 *
 * O módulo (Módulo_) e o tipo de período (Período_) são cadastrados primeiro;
 * o currículo (Currículo_) recebe as unidades didáticas vinculadas (com carga
 * horária, módulo, período e cursos do Moodle). O pré-requisito é da unidade
 * curricular vinculada: cada vínculo guarda as outras unidades do mesmo
 * currículo que precisam ser cursadas antes. A modalidade de avaliação (Modalidade_de_avaliação_)
 * alimenta a avaliação (Avaliação_), que aponta as unidades didáticas e,
 * opcionalmente, quizzes dos cursos vinculados a elas.
 *
 * Os códigos são gerados pelo servidor (prefixo + 4 dígitos crescentes) e chegam
 * à tela como campo somente leitura (AGENTS.md §6).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class curriculos {
    /**
     * Campos do vínculo do currículo: valor gravado => rótulo exibido.
     *
     * O campo entra na linha do vínculo logo depois da carga horária; o padrão é
     * `geral`, e o serviço recusa chave desconhecida
     * (`erro_curriculo_campo_invalido`).
     */
    public const CAMPOS = [
        'profissional' => 'Campo profissional',
        'militar' => 'Campo militar',
        'geral' => 'Campo geral',
    ];

    /** Tabela dos tipos de módulo. */
    public const TABELA_MODULO = 'local_gestaoacademica_curriculo_modulo_tipo';
    /** Tabela dos tipos de período. */
    public const TABELA_PERIODO = 'local_gestaoacademica_curriculo_periodo_tipo';
    /** Tabela dos campos curriculares. */
    public const TABELA_CAMPO = 'local_gestaoacademica_curriculo_campo';
    /** Tabela dos currículos. */
    public const TABELA_CURRICULO = 'local_gestaoacademica_curriculo';
    /** Tabela dos vínculos entre currículo e unidade didática. */
    public const TABELA_VINCULO = 'local_gestaoacademica_curriculo_vinculo';
    /** Tabela das modalidades de avaliação. */
    public const TABELA_AVALIACAO_TIPO = 'local_gestaoacademica_curriculo_avaliacao_tipo';
    /** Tabela das avaliações. */
    public const TABELA_AVALIACAO = 'local_gestaoacademica_curriculo_avaliacao';

    /** Campos de nota do Livro de notas; a avaliação excluída leva as notas junto. */
    public const TABELA_AVALIACAO_NOTA = 'local_gestaoacademica_avaliacao_nota';
    /** Tabela dos projetos pedagógicos (a cascata da avaliação começa nela). */
    public const TABELA_PROJETO = 'local_gestaoacademica_projeto_pedagogico';
    /** Tabela do vínculo do curso: curso → projeto → currículo. */
    public const TABELA_CURSO_VINCULO = 'local_gestaoacademica_curso_vinculo';

    /** Prefixo do código automático do módulo. */
    public const PREFIXO_MODULO = 'Módulo_';
    /** Prefixo do código automático do tipo de período. */
    public const PREFIXO_PERIODO = 'Período_';
    /** Prefixo do código automático do campo curricular. */
    public const PREFIXO_CAMPO = 'Campo_curricular_';
    /** Prefixo do código automático do currículo. */
    public const PREFIXO_CURRICULO = 'Currículo_';
    /** Prefixo do código automático da modalidade de avaliação. */
    public const PREFIXO_AVALIACAO_TIPO = 'Modalidade_de_avaliação_';
    /** Prefixo do código automático da avaliação. */
    public const PREFIXO_AVALIACAO = 'Avaliação_';

    /** Etapa do módulo. */
    public const MODULO = 'modulo';
    /** Etapa do tipo de período. */
    public const PERIODO = 'periodo';
    /** Etapa do campo curricular. */
    public const CAMPO_CURRICULAR = 'campo_curricular';
    /** Etapa do currículo. */
    public const CURRICULO = 'curriculo';
    /** Etapa dos vínculos do currículo. */
    public const VINCULO = 'vinculo';
    /** Etapa da modalidade de avaliação. */
    public const AVALIACAO_TIPO = 'avaliacao_tipo';
    /** Etapa da avaliação. */
    public const AVALIACAO = 'avaliacao';

    /** Tabela e prefixo de cada etapa; o vínculo não tem código (AGENTS.md §16). */
    private const MAPA = [
        self::MODULO => [self::TABELA_MODULO, self::PREFIXO_MODULO],
        self::PERIODO => [self::TABELA_PERIODO, self::PREFIXO_PERIODO],
        self::CAMPO_CURRICULAR => [self::TABELA_CAMPO, self::PREFIXO_CAMPO],
        self::CURRICULO => [self::TABELA_CURRICULO, self::PREFIXO_CURRICULO],
        self::VINCULO => [self::TABELA_VINCULO, null],
        self::AVALIACAO_TIPO => [self::TABELA_AVALIACAO_TIPO, self::PREFIXO_AVALIACAO_TIPO],
        self::AVALIACAO => [self::TABELA_AVALIACAO, self::PREFIXO_AVALIACAO],
    ];

    /**
     * Próximo código automático: prefixo + 4 dígitos crescentes.
     *
     * @param string $campo modulo|periodo|curriculo|avaliacao_tipo|avaliacao
     * @return string
     */
    public static function proximo_codigo(string $campo): string {
        return comum::proximo_codigo(self::tabela($campo), self::prefixo($campo));
    }

    /**
     * Tudo o que as telas do currículo precisam para montar os dropdowns.
     *
     * @return array
     */
    public static function listar(): array {
        return [
            'modulos' => self::listar_simples(self::TABELA_MODULO, self::MODULO),
            'periodos' => self::listar_simples(self::TABELA_PERIODO, self::PERIODO),
            'campos' => self::listar_simples(self::TABELA_CAMPO, self::CAMPO_CURRICULAR),
            'avaliacaotipos' => self::listar_simples(self::TABELA_AVALIACAO_TIPO, self::AVALIACAO_TIPO),
            'curriculos' => self::listar_curriculos(),
            'vinculos' => self::listar_vinculos(),
            'avaliacoes' => self::listar_avaliacoes(),
            // Unidades didáticas vêm do currículo já cadastrado, não de tabela nova.
            'unidades' => unidades::listar_unidades(),
            'cursos' => self::listar_cursos(),
        ];
    }

    /**
     * Valida e grava um módulo.
     *
     * @param array $dados name, title, id
     * @param int $userid
     * @return int
     */
    public static function salvar_modulo(array $dados, int $userid): int {
        // Módulo, de período e de avaliação não têm campo Nome na tela.
        return comum::salvar_cadastro(self::TABELA_MODULO, $dados, $userid, self::PREFIXO_MODULO, [
            'nome_do_codigo' => true,
        ]);
    }

    /**
     * Valida e grava um tipo de período.
     *
     * @param array $dados name, title, id
     * @param int $userid
     * @return int
     */
    public static function salvar_periodo(array $dados, int $userid): int {
        return comum::salvar_cadastro(self::TABELA_PERIODO, $dados, $userid, self::PREFIXO_PERIODO, [
            'nome_do_codigo' => true,
        ]);
    }

    /**
     * Valida e grava um campo curricular.
     *
     * O campo é identificado pelo Título (Campo_curricular_ + 4 números) e tem
     * Descrição opcional; o vínculo do currículo escolhe um deles no dropdown.
     *
     * @param array $dados name, title, description, id
     * @param int $userid
     * @return int
     */
    public static function salvar_campo_curricular(array $dados, int $userid): int {
        return comum::salvar_cadastro(self::TABELA_CAMPO, $dados, $userid, self::PREFIXO_CAMPO, [
            'nome_do_codigo' => true,
        ]);
    }

    /**
     * Valida e grava uma modalidade de avaliação.
     *
     * @param array $dados name, title, id
     * @param int $userid
     * @return int
     */
    public static function salvar_avaliacao_tipo(array $dados, int $userid): int {
        return comum::salvar_cadastro(
            self::TABELA_AVALIACAO_TIPO,
            $dados,
            $userid,
            self::PREFIXO_AVALIACAO_TIPO,
            ['nome_do_codigo' => true]
        );
    }

    /**
     * Valida e grava um currículo, com os pré-requisitos em JSON.
     *
     * A data de início é obrigatória. Os pré-requisitos não pertencem ao
     * currículo: eles ficam no vínculo da unidade didática.
     *
     * @param array $dados name, title, datainicio, id
     * @param int $userid
     * @return int
     */
    public static function salvar_curriculo(array $dados, int $userid): int {
        $extras = ['datainicio' => self::data_timestamp((string) ($dados['datainicio'] ?? ''))];
        // Ocupações são de cada unidade didática no currículo (o vínculo), não do
        // currículo: o que vier no payload é descartado.
        unset($dados['ocupacaoids'], $dados['perfilids'], $dados['certificacaoids']);
        return comum::salvar_cadastro(self::TABELA_CURRICULO, $dados, $userid, self::PREFIXO_CURRICULO, [
            // Sem campo Nome na tela: o Título (Currículo_) é o rótulo; na edição o
            // nome gravado é preservado.
            'nome_do_codigo' => true,
            'extras' => $extras,
        ]);
    }

    /**
     * Perfis por competências e certificações herdados das ocupações: a união das
     * listas de cada ocupação, sem repetição, na ordem das ocupações.
     *
     * @param int[] $ocupacaoids
     * @return array{perfilids: int[], certificacaoids: int[]}
     */
    public static function herdados_das_ocupacoes(array $ocupacaoids): array {
        global $DB;
        $perfis = [];
        $certificacoes = [];
        if ($ocupacaoids) {
            $registros = $DB->get_records_list(estrutura::TABELA_OCUPACAO, 'id', $ocupacaoids, '',
                'id, perfilids, certificacaoids');
            foreach ($ocupacaoids as $ocupacaoid) {
                $ocupacao = $registros[$ocupacaoid] ?? null;
                if (!$ocupacao) {
                    continue;
                }
                foreach (comum::ids_array($ocupacao->perfilids ?? '[]') as $perfilid) {
                    $perfis[$perfilid] = $perfilid;
                }
                foreach (comum::ids_array($ocupacao->certificacaoids ?? '[]') as $certificacaoid) {
                    $certificacoes[$certificacaoid] = $certificacaoid;
                }
            }
        }
        return ['perfilids' => array_values($perfis), 'certificacaoids' => array_values($certificacoes)];
    }

    /**
     * Regrava os perfis e as certificações herdados dos vínculos que citam a
     * ocupação. Chamado quando a ocupação é salva (as listas dela mudaram) e
     * quando ela é excluída (depois de sair do `ocupacaoids`).
     *
     * @param int $ocupacaoid
     * @param int $userid
     * @param bool $remover tira a ocupação da lista antes de recalcular (exclusão)
     */
    public static function sincronizar_ocupacao(int $ocupacaoid, int $userid, bool $remover = false): void {
        global $DB;
        if ($ocupacaoid <= 0) {
            return;
        }
        $like = $DB->sql_like('ocupacaoids', ':padrao');
        $registros = $DB->get_records_select(self::TABELA_VINCULO, $like,
            ['padrao' => '%' . $DB->sql_like_escape((string) $ocupacaoid) . '%'], '', 'id, ocupacaoids');
        foreach ($registros as $registro) {
            $ids = comum::ids_array($registro->ocupacaoids ?? '[]');
            if (!in_array($ocupacaoid, $ids, true)) {
                continue;
            }
            if ($remover) {
                $ids = array_values(array_filter($ids, static fn(int $id): bool => $id !== $ocupacaoid));
            }
            $herdados = self::herdados_das_ocupacoes($ids);
            $DB->update_record(self::TABELA_VINCULO, (object) [
                'id' => $registro->id,
                'ocupacaoids' => json_encode($ids),
                'perfilids' => json_encode($herdados['perfilids']),
                'certificacaoids' => json_encode($herdados['certificacaoids']),
                'timemodified' => time(),
                'usermodified' => $userid,
            ]);
        }
    }

    /**
     * Remove um perfil por competências dos herdados dos vínculos do currículo.
     *
     * Chamado por `competencias::excluir()` para não deixar referência órfã.
     *
     * @param int $perfilid
     * @param int $userid
     */
    public static function remover_perfil(int $perfilid, int $userid): void {
        comum::remover_id_json(self::TABELA_VINCULO, 'perfilids', $perfilid, $userid);
    }

    /**
     * Remove uma certificação dos herdados dos vínculos do currículo.
     *
     * Chamado por `especialidades::excluir()` (etapa Certificação).
     *
     * @param int $certificacaoid
     * @param int $userid
     */
    public static function remover_certificacao(int $certificacaoid, int $userid): void {
        comum::remover_id_json(self::TABELA_VINCULO, 'certificacaoids', $certificacaoid, $userid);
    }

    /**
     * Certificações de cada unidade didática: a união das certificações herdadas
     * pelas ocupações da unidade em cada currículo em que ela está vinculada.
     *
     * @return array<int, int[]> unidade => certificações
     */
    public static function certificacoes_por_unidade(): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(self::TABELA_VINCULO, null, 'id ASC', 'id, unidadecurricularid, certificacaoids') as $vinculo) {
            foreach (comum::ids_array($vinculo->certificacaoids ?? null) as $certificacaoid) {
                $saida[(int) $vinculo->unidadecurricularid][$certificacaoid] = $certificacaoid;
            }
        }
        return array_map('array_values', $saida);
    }

    /**
     * Grava as unidades didáticas pré-requisito de uma unidade vinculada ao currículo.
     *
     * Só valem unidades do mesmo currículo: a lista é limitada aos vínculos dele
     * e a própria unidade não pode ser pré-requisito de si.
     *
     * @param int $vinculoid vínculo da unidade didática que recebe os pré-requisitos
     * @param array $ids unidades didáticas pré-requisito
     * @param int $userid
     * @return int id do vínculo
     */
    public static function salvar_prerequisitos(int $vinculoid, array $ids, int $userid): int {
        global $DB;
        $vinculo = $DB->get_record(self::TABELA_VINCULO, ['id' => $vinculoid]);
        if (!$vinculo) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $propria = (int) $vinculo->unidadecurricularid;
        $ids = array_values(array_filter(comum::ids_array($ids), static fn(int $id): bool => $id !== $propria));
        if ($ids) {
            $docurriculo = array_map('intval', $DB->get_fieldset_select(
                self::TABELA_VINCULO,
                'unidadecurricularid',
                'curriculoid = :curriculoid',
                ['curriculoid' => (int) $vinculo->curriculoid]
            ));
            foreach ($ids as $id) {
                if (!in_array($id, $docurriculo, true)) {
                    throw new \moodle_exception('erro_curriculo_prerequisito_invalido', 'local_gestaoacademica');
                }
            }
        }
        $DB->update_record(self::TABELA_VINCULO, (object) [
            'id' => $vinculoid,
            'prerequisitoids' => json_encode($ids),
            'timemodified' => time(),
            'usermodified' => $userid,
        ]);
        return $vinculoid;
    }

    /**
     * Valida e grava uma avaliação, com unidades, tipos e quizzes em JSON.
     *
     * O vínculo com quizzes do Moodle é opcional; quando vem, precisa existir.
     *
     * @param array $dados name, title, unidadecurricularids, ementaids, avaliacaotipoids, quizids, id
     * @param int $userid
     * @return int
     */
    public static function salvar_avaliacao(array $dados, int $userid): int {
        global $DB;
        $unidadeids = comum::ids_array($dados['unidadecurricularids'] ?? []);
        if (!$unidadeids) {
            throw new \moodle_exception('erro_avaliacao_unidade_obrigatoria', 'local_gestaoacademica');
        }
        comum::validar_ids($unidadeids, unidades::TABELA_UNIDADE, 'erro_avaliacao_unidade_invalida');
        // A nota é por unidade didática e por ementa: a ementa escolhida precisa
        // citar ao menos uma unidade da avaliação, senão o campo não teria onde
        // existir no Livro de notas.
        $ementaids = comum::ids_array($dados['ementaids'] ?? []);
        if ($ementaids) {
            comum::validar_ids($ementaids, unidades::TABELA_EMENTA, 'erro_avaliacao_ementa_invalida');
            $ementas = $DB->get_records_list(
                unidades::TABELA_EMENTA,
                'id',
                $ementaids,
                '',
                'id, unidadecurricularids'
            );
            foreach ($ementas as $ementa) {
                if (!array_intersect($unidadeids, comum::ids_array($ementa->unidadecurricularids))) {
                    throw new \moodle_exception('erro_avaliacao_ementa_invalida', 'local_gestaoacademica');
                }
            }
        }
        $tipoids = comum::ids_array($dados['avaliacaotipoids'] ?? []);
        if (!$tipoids) {
            throw new \moodle_exception('erro_avaliacao_tipo_obrigatorio', 'local_gestaoacademica');
        }
        comum::validar_ids($tipoids, self::TABELA_AVALIACAO_TIPO, 'erro_avaliacao_tipo_invalido');
        $quizids = comum::ids_array($dados['quizids'] ?? []);
        if ($quizids) {
            // Sem a tabela do quiz no site, nenhum quiz escolhido pode existir.
            if (!$DB->get_manager()->table_exists('quiz')) {
                throw new \moodle_exception('erro_avaliacao_quiz_invalido', 'local_gestaoacademica');
            }
            comum::validar_ids($quizids, 'quiz', 'erro_avaliacao_quiz_invalido');
        }
        return comum::salvar_cadastro(self::TABELA_AVALIACAO, $dados, $userid, self::PREFIXO_AVALIACAO, [
            // Sem campo Nome: o Título (Avaliação_) é o rótulo; a sigla é opcional.
            'nome_do_codigo' => true,
            'sigla' => true,
            'extras' => [
                'unidadecurricularids' => json_encode($unidadeids),
                'ementaids' => json_encode($ementaids),
                'vinculoid' => (int) ($dados['vinculoid'] ?? 0),
                'avaliacaotipoids' => json_encode($tipoids),
                'quizids' => json_encode($quizids),
            ],
        ]);
    }

    /**
     * Grava os vínculos de um currículo, preservando os ids das linhas mantidas.
     *
     * A tela envia a lista completa: linhas com id são atualizadas, linhas sem id
     * são criadas e as que sumiram da lista são excluídas. É o que permite
     * editar os vínculos e acrescentar mais unidades didáticas (§16).
     *
     * **Nível de complexidade = posição**: `sortorder` (posição da unidade no
     * currículo) e a ordem de `ordemementas` (ementas na unidade, conteúdos na
     * ementa) são o nível de complexidade deles neste currículo — 1ª posição,
     * nível 1. Não existe outro campo de nível.
     *
     * @param int $curriculoid
     * @param array $linhas cada linha com id?, unidadecurricularid, cargahoraria, modulotipoid, periodotipoid, courseids
     * @param int $userid
     * @return int quantidade de vínculos gravados
     */
    public static function salvar_vinculos(int $curriculoid, array $linhas, int $userid): int {
        global $DB;
        if ($curriculoid <= 0 || !$DB->record_exists(self::TABELA_CURRICULO, ['id' => $curriculoid])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        if (!$linhas) {
            throw new \moodle_exception('erro_curriculo_vinculo_obrigatorio', 'local_gestaoacademica');
        }

        $existentes = $DB->get_records(self::TABELA_VINCULO, ['curriculoid' => $curriculoid], 'id ASC');
        $mantidos = [];
        $unidadesvistas = [];
        $normalizadas = [];
        // Ementas de cada unidade e conteúdos de cada ementa: base da validação da
        // ordem enviada pela tela (lida uma vez, não por linha).
        $estrutura = null;
        foreach (array_values($linhas) as $posicao => $linha) {
            $unidadeid = (int) ($linha['unidadecurricularid'] ?? 0);
            if ($unidadeid <= 0) {
                throw new \moodle_exception('erro_curriculo_vinculo_obrigatorio', 'local_gestaoacademica');
            }
            if (isset($unidadesvistas[$unidadeid])) {
                throw new \moodle_exception('erro_curriculo_vinculo_duplicado', 'local_gestaoacademica');
            }
            $unidadesvistas[$unidadeid] = true;

            $cargahoraria = trim((string) ($linha['cargahoraria'] ?? ''));
            if ($cargahoraria === '' || !ctype_digit($cargahoraria)) {
                throw new \moodle_exception('erro_curriculo_carga_horaria_invalida', 'local_gestaoacademica');
            }
            // Campo curricular do vínculo: escolhido no dropdown dos campos cadastrados.
            $campoid = (int) ($linha['campoid'] ?? 0);
            if ($campoid <= 0) {
                throw new \moodle_exception('erro_curriculo_campo_obrigatorio', 'local_gestaoacademica');
            }
            $moduloid = (int) ($linha['modulotipoid'] ?? 0);
            if ($moduloid <= 0) {
                throw new \moodle_exception('erro_curriculo_modulo_obrigatorio', 'local_gestaoacademica');
            }
            $periodoid = (int) ($linha['periodotipoid'] ?? 0);
            if ($periodoid <= 0) {
                throw new \moodle_exception('erro_curriculo_periodo_obrigatorio', 'local_gestaoacademica');
            }
            $normalizadas[] = [
                'id' => (int) ($linha['id'] ?? 0),
                'unidadecurricularid' => $unidadeid,
                'cargahoraria' => (int) $cargahoraria,
                'campoid' => $campoid,
                'modulotipoid' => $moduloid,
                'periodotipoid' => $periodoid,
                'courseids' => comum::ids_array($linha['courseids'] ?? []),
                // Posição e ordem das ementas/conteúdos só vêm do formulário do
                // currículo; sem a chave (Design, CSV) a gravada é preservada e a
                // linha nova vai para o fim.
                'sortorder' => array_key_exists('sortorder', $linha) ? max(0, (int) $linha['sortorder']) : null,
                'posicao' => $posicao,
                'ordemementas' => array_key_exists('ordemementas', $linha)
                    ? self::normalizar_ordem_ementas(
                        $linha['ordemementas'],
                        $unidadeid,
                        $estrutura ??= self::estrutura_das_ementas()
                    )
                    : null,
                // Ocupações da unidade neste currículo (opcionais); os herdados são
                // calculados na gravação. Sem a chave (Design, CSV) a gravada fica.
                'ocupacaoids' => array_key_exists('ocupacaoids', $linha)
                    ? comum::ids_array($linha['ocupacaoids'])
                    : null,
                // Pré-requisitos da unidade neste currículo (outras unidades do
                // mesmo envio, ids de unidade didática). Só o formulário do
                // currículo manda a chave; sem ela (Design, CSV) a gravada fica.
                'prerequisitoids' => array_key_exists('prerequisitoids', $linha)
                    ? array_values(array_filter(comum::ids_array($linha['prerequisitoids']),
                        static fn(int $id): bool => $id !== $unidadeid))
                    : null,
                // A chave só existe no formulário do currículo: o Design envia a
                // linha sem avaliações e as já gravadas são preservadas.
                'avaliacoes' => array_key_exists('avaliacoes', $linha)
                    ? self::normalizar_avaliacoes(
                        $linha['avaliacoes'],
                        $unidadeid,
                        comum::ids_array($linha['courseids'] ?? [])
                    )
                    : null,
            ];
        }

        comum::validar_ids(array_keys($unidadesvistas), unidades::TABELA_UNIDADE, 'erro_curriculo_unidade_invalida');
        self::validar_prerequisitos_das_linhas($normalizadas, $unidadesvistas, $existentes);
        $todasocupacoes = [];
        foreach ($normalizadas as $linha) {
            foreach ($linha['ocupacaoids'] ?? [] as $ocupacaoid) {
                $todasocupacoes[$ocupacaoid] = $ocupacaoid;
            }
        }
        comum::validar_ids(array_values($todasocupacoes), estrutura::TABELA_OCUPACAO, 'erro_curriculo_ocupacao_invalida');
        comum::validar_ids(array_column($normalizadas, 'modulotipoid'), self::TABELA_MODULO, 'erro_curriculo_modulo_invalido');
        comum::validar_ids(array_column($normalizadas, 'periodotipoid'), self::TABELA_PERIODO, 'erro_curriculo_periodo_invalido');
        comum::validar_ids(array_column($normalizadas, 'campoid'), self::TABELA_CAMPO, 'erro_curriculo_campo_invalido');
        $cursos = self::nomes_cursos();
        foreach ($normalizadas as $linha) {
            foreach ($linha['courseids'] as $courseid) {
                if (!isset($cursos[$courseid])) {
                    throw new \moodle_exception('erro_curriculo_curso_invalido', 'local_gestaoacademica');
                }
            }
        }

        foreach ($normalizadas as $linha) {
            if ($linha['id'] > 0) {
                if (!isset($existentes[$linha['id']])) {
                    throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
                }
                $mantidos[$linha['id']] = true;
            }
        }

        // Moodle não tem $DB->transaction(): abre a transação delegada e fecha no fim.
        $transacao = $DB->start_delegated_transaction();
        try {
            // Exclusões primeiro: a unidade que sai nesta gravação fica livre para
            // ser reaproveitada por outra linha, sem esbarrar no índice único
            // (curriculoid, unidadecurricularid) com uma linha que vai ser apagada.
            $unidadesremovidas = [];
            foreach ($existentes as $idexistente => $vinculoexistente) {
                if (!isset($mantidos[$idexistente])) {
                    // As avaliações são da unidade vinculada: saem com o vínculo.
                    self::excluir_avaliacoes_do_vinculo((int) $idexistente);
                    $DB->delete_records(self::TABELA_VINCULO, ['id' => $idexistente]);
                    $unidadesremovidas[] = (int) $vinculoexistente->unidadecurricularid;
                }
            }
            foreach ($normalizadas as $linha) {
                if ($linha['id'] > 0) {
                    // O índice único (curriculoid, unidadecurricularid) fecha a
                    // corrida entre duas gravações simultâneas (§16).
                    try {
                        $DB->update_record(self::TABELA_VINCULO, (object) ([
                            'id' => $linha['id'],
                            'curriculoid' => $curriculoid,
                            'unidadecurricularid' => $linha['unidadecurricularid'],
                            'cargahoraria' => $linha['cargahoraria'],
                            'campoid' => $linha['campoid'],
                            'modulotipoid' => $linha['modulotipoid'],
                            'periodotipoid' => $linha['periodotipoid'],
                            'courseids' => json_encode($linha['courseids']),
                            'timemodified' => time(),
                            'usermodified' => $userid,
                        ] + self::campos_de_ordem($linha)
                          + ($linha['prerequisitoids'] !== null
                            ? ['prerequisitoids' => json_encode($linha['prerequisitoids'])] : [])
                          + self::campos_de_ocupacao($linha['ocupacaoids'])));
                    } catch (\dml_write_exception $e) {
                        throw new \moodle_exception('erro_curriculo_vinculo_duplicado', 'local_gestaoacademica');
                    }
                    if ($linha['avaliacoes'] !== null) {
                        self::salvar_avaliacoes_do_vinculo(
                            (int) $linha['id'],
                            $linha['unidadecurricularid'],
                            $linha['avaliacoes'],
                            $userid
                        );
                    }
                    continue;
                }
                try {
                    $idvinculonovo = (int) $DB->insert_record(self::TABELA_VINCULO, (object) ([
                        'curriculoid' => $curriculoid,
                        'unidadecurricularid' => $linha['unidadecurricularid'],
                        'cargahoraria' => $linha['cargahoraria'],
                        'campoid' => $linha['campoid'],
                        // Coluna legada: os registros novos não usam mais o valor curto.
                        'campo' => '',
                        'modulotipoid' => $linha['modulotipoid'],
                        'periodotipoid' => $linha['periodotipoid'],
                        'courseids' => json_encode($linha['courseids']),
                        // Linha nova sem posição explícita: a sua posição no envio.
                        'sortorder' => $linha['sortorder'] ?? $linha['posicao'],
                        'ordemementas' => json_encode($linha['ordemementas'] ?? []),
                        'prerequisitoids' => json_encode($linha['prerequisitoids'] ?? []),
                    ] + self::campos_de_ocupacao($linha['ocupacaoids'] ?? []) + [
                        'timecreated' => time(),
                        'timemodified' => time(),
                        'usermodified' => $userid,
                    ]));
                } catch (\dml_write_exception $e) {
                    throw new \moodle_exception('erro_curriculo_vinculo_duplicado', 'local_gestaoacademica');
                }
                if ($linha['avaliacoes'] !== null) {
                    self::salvar_avaliacoes_do_vinculo(
                        $idvinculonovo,
                        $linha['unidadecurricularid'],
                        $linha['avaliacoes'],
                        $userid
                    );
                }
            }
            // Unidade que saiu deste currículo deixa de ser pré-requisito das demais.
            self::limpar_prerequisitos_removidos($unidadesremovidas, $userid, $curriculoid);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }

        return count($normalizadas);
    }

    /**
     * Pré-requisitos das unidades do currículo: só unidades do mesmo envio e sem
     * ciclo entre elas (A exige B que exige A).
     *
     * @param array $linhas linhas normalizadas de `salvar_vinculos()`
     * @param array $unidadesvistas unidade => true, das linhas enviadas
     * @param array $existentes vínculos gravados do currículo, por id
     */
    private static function validar_prerequisitos_das_linhas(array $linhas, array $unidadesvistas,
            array $existentes): void {
        // Grafo do currículo depois da gravação: unidade => pré-requisitos (o
        // enviado ou, sem a chave, o já gravado no vínculo).
        $porid = [];
        foreach ($existentes as $registro) {
            $porid[(int) $registro->id] = comum::ids_array($registro->prerequisitoids ?? null);
        }
        $grafo = [];
        foreach ($linhas as $linha) {
            $ids = $linha['prerequisitoids'] ?? ($porid[$linha['id']] ?? []);
            if ($linha['prerequisitoids'] !== null) {
                foreach ($ids as $id) {
                    if (!isset($unidadesvistas[$id])) {
                        throw new \moodle_exception('erro_curriculo_prerequisito_invalido', 'local_gestaoacademica');
                    }
                }
            }
            $grafo[$linha['unidadecurricularid']] = array_values(array_filter($ids,
                static fn(int $id): bool => isset($unidadesvistas[$id])));
        }
        // Ciclo (A exige B que exige A): busca em profundidade com três estados.
        $estado = [];
        $visitar = static function (int $no) use (&$visitar, &$estado, $grafo): void {
            $estado[$no] = 1;
            foreach ($grafo[$no] ?? [] as $proximo) {
                if (($estado[$proximo] ?? 0) === 1) {
                    throw new \moodle_exception('erro_curriculo_prerequisito_ciclo', 'local_gestaoacademica');
                }
                if (($estado[$proximo] ?? 0) === 0) {
                    $visitar($proximo);
                }
            }
            $estado[$no] = 2;
        };
        foreach (array_keys($grafo) as $no) {
            if (($estado[$no] ?? 0) === 0) {
                $visitar($no);
            }
        }
    }

    /**
     * Ocupações do vínculo e os herdados delas, prontos para a gravação; nulo
     * (a linha não mandou a chave) não grava nada e preserva o que existe.
     *
     * @param int[]|null $ocupacaoids
     * @return array
     */
    private static function campos_de_ocupacao(?array $ocupacaoids): array {
        if ($ocupacaoids === null) {
            return [];
        }
        $herdados = self::herdados_das_ocupacoes($ocupacaoids);
        return [
            'ocupacaoids' => json_encode($ocupacaoids),
            'perfilids' => json_encode($herdados['perfilids']),
            'certificacaoids' => json_encode($herdados['certificacaoids']),
        ];
    }

    /**
     * Campos de ordem que entram na gravação do vínculo: só os que vieram no envio.
     *
     * @param array $linha linha normalizada de `salvar_vinculos()`
     * @return array
     */
    private static function campos_de_ordem(array $linha): array {
        $campos = [];
        if ($linha['sortorder'] !== null) {
            $campos['sortorder'] = $linha['sortorder'];
        }
        if ($linha['ordemementas'] !== null) {
            $campos['ordemementas'] = json_encode($linha['ordemementas']);
        }
        return $campos;
    }

    /**
     * Ementas de cada unidade didática e conteúdos curriculares de cada ementa.
     *
     * A ementa guarda as unidades e o conteúdo guarda as ementas em JSON: a
     * inversão é feita em PHP, uma vez por gravação.
     *
     * @return array{ementas: array<int, array<int, true>>, conteudos: array<int, array<int, true>>}
     */
    private static function estrutura_das_ementas(): array {
        global $DB;
        $ementas = [];
        foreach ($DB->get_records(unidades::TABELA_EMENTA, null, '', 'id, unidadecurricularids') as $ementa) {
            foreach (comum::ids_array($ementa->unidadecurricularids) as $unidadeid) {
                $ementas[$unidadeid][(int) $ementa->id] = true;
            }
        }
        $conteudos = [];
        foreach ($DB->get_records(unidades::TABELA_ELEMENTO, null, '', 'id, ementaids') as $elemento) {
            foreach (comum::ids_array($elemento->ementaids) as $ementaid) {
                $conteudos[$ementaid][(int) $elemento->id] = true;
            }
        }
        return ['ementas' => $ementas, 'conteudos' => $conteudos];
    }

    /**
     * Ordem das ementas da unidade e dos conteúdos de cada ementa, neste currículo.
     *
     * A posição é o nível de complexidade (1ª posição, nível 1) entre as ementas
     * da unidade e entre os conteúdos de cada ementa.
     *
     * É só ordem: ementa que não é da unidade e conteúdo que não é da ementa são
     * descartados (sem erro) e ids repetidos ficam uma vez. O que não vier na
     * lista continua aparecendo depois dos ordenados, por título.
     *
     * @param mixed $valor lista de {ementaid, conteudoids}
     * @param int $unidadeid
     * @param array $estrutura de `estrutura_das_ementas()`
     * @return array lista de {ementaid, conteudoids}
     */
    public static function normalizar_ordem_ementas($valor, int $unidadeid, array $estrutura): array {
        if (is_string($valor)) {
            $valor = json_decode($valor, true);
        }
        if (!is_array($valor)) {
            return [];
        }
        $daunidade = $estrutura['ementas'][$unidadeid] ?? [];
        $saida = [];
        $vistas = [];
        foreach ($valor as $item) {
            $ementaid = (int) (is_array($item) ? ($item['ementaid'] ?? 0) : 0);
            if ($ementaid <= 0 || isset($vistas[$ementaid]) || !isset($daunidade[$ementaid])) {
                continue;
            }
            $vistas[$ementaid] = true;
            $daementa = $estrutura['conteudos'][$ementaid] ?? [];
            $conteudoids = [];
            foreach (comum::ids_lista($item['conteudoids'] ?? []) as $conteudoid) {
                if (isset($daementa[$conteudoid]) && !in_array($conteudoid, $conteudoids, true)) {
                    $conteudoids[] = $conteudoid;
                }
            }
            $saida[] = ['ementaid' => $ementaid, 'conteudoids' => $conteudoids];
        }
        return $saida;
    }

    /**
     * Ordem gravada no vínculo, decodificada (vazia quando não há).
     *
     * @param mixed $json
     * @return array lista de {ementaid, conteudoids}
     */
    public static function ordem_ementas_gravada($json): array {
        $valor = json_decode((string) ($json ?? ''), true);
        if (!is_array($valor)) {
            return [];
        }
        $saida = [];
        foreach ($valor as $item) {
            if (is_array($item) && (int) ($item['ementaid'] ?? 0) > 0) {
                $saida[] = [
                    'ementaid' => (int) $item['ementaid'],
                    'conteudoids' => comum::ids_lista($item['conteudoids'] ?? []),
                ];
            }
        }
        return $saida;
    }

    /**
     * Exclui um item do currículo, limpando as referências em cascata.
     *
     * @param string $campo modulo|periodo|curriculo|vinculo|avaliacao_tipo|avaliacao
     * @param int $id
     * @param int $userid quem excluiu
     */
    public static function excluir(string $campo, int $id, int $userid): void {
        global $DB;
        if ($campo === self::VINCULO) {
            if ($id <= 0 || !$DB->record_exists(self::TABELA_VINCULO, ['id' => $id])) {
                throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
            }
            $vinculoremovido = $DB->get_record(self::TABELA_VINCULO, ['id' => $id], 'id, unidadecurricularid, curriculoid', MUST_EXIST);
            self::excluir_avaliacoes_do_vinculo($id);
            $DB->delete_records(self::TABELA_VINCULO, ['id' => $id]);
            self::limpar_prerequisitos_removidos(
                [(int) $vinculoremovido->unidadecurricularid],
                $userid,
                (int) $vinculoremovido->curriculoid
            );
            return;
        }
        if (
            !in_array($campo, [self::MODULO, self::PERIODO, self::CAMPO_CURRICULAR, self::CURRICULO,
                self::AVALIACAO_TIPO, self::AVALIACAO], true)
        ) {
            throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica');
        }
        if ($id <= 0 || !$DB->record_exists(self::tabela($campo), ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        if ($campo === self::MODULO && $DB->record_exists(self::TABELA_VINCULO, ['modulotipoid' => $id])) {
            throw new \moodle_exception('erro_curriculo_modulo_em_uso', 'local_gestaoacademica');
        }
        if ($campo === self::PERIODO && $DB->record_exists(self::TABELA_VINCULO, ['periodotipoid' => $id])) {
            throw new \moodle_exception('erro_curriculo_periodo_em_uso', 'local_gestaoacademica');
        }
        if ($campo === self::CAMPO_CURRICULAR && $DB->record_exists(self::TABELA_VINCULO, ['campoid' => $id])) {
            throw new \moodle_exception('erro_campo_curricular_em_uso', 'local_gestaoacademica');
        }
        if ($campo === self::AVALIACAO_TIPO && self::tipo_avaliacao_em_uso($id)) {
            throw new \moodle_exception('erro_avaliacao_tipo_em_uso', 'local_gestaoacademica');
        }
        if ($campo === self::AVALIACAO) {
            // A gestão de conteúdo relaciona capítulos à avaliação; a relação
            // some junto com ela na mesma transação.
            $transacao = $DB->start_delegated_transaction();
            try {
                livro_digital::remover_avaliacao($id);
                planos_aprendizagem::remover_avaliacao($id);
                $DB->delete_records(self::TABELA_AVALIACAO_NOTA, ['avaliacaoid' => $id]);
                $DB->delete_records(self::TABELA_AVALIACAO, ['id' => $id]);
                $transacao->allow_commit();
            } catch (\Throwable $e) {
                $transacao->rollback($e);
                throw $e;
            }
            return;
        }
        if ($campo !== self::CURRICULO) {
            // A regra de nota dos projetos guarda a modalidade: limpar antes de
            // apagar, para a média não apontar para um id inexistente.
            if ($campo === self::AVALIACAO_TIPO) {
                projetos::remover_tipo_regranota($id);
            }
            $DB->delete_records(self::tabela($campo), ['id' => $id]);
            return;
        }

        $transacao = $DB->start_delegated_transaction();
        try {
            // O vínculo do curso acadêmico aponta para o currículo: apaga o vínculo.
            cursos::remover_curriculo($id, $userid);
            foreach ($DB->get_records(self::TABELA_VINCULO, ['curriculoid' => $id], 'id', 'id') as $vinculo) {
                self::excluir_avaliacoes_do_vinculo((int) $vinculo->id);
            }
            $DB->delete_records(self::TABELA_VINCULO, ['curriculoid' => $id]);
            $DB->delete_records(self::TABELA_CURRICULO, ['id' => $id]);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
    }

    /**
     * Remove as referências a uma unidade didática excluída.
     *
     * Chamado por `unidades::excluir()`: os vínculos que apontavam para a unidade
     * deixam de existir e as avaliações perdem o id da lista JSON (§16).
     *
     * @param int $unidadeid
     * @param int $userid
     */
    public static function remover_unidade(int $unidadeid, int $userid): void {
        global $DB;
        if ($unidadeid <= 0) {
            return;
        }
        $DB->delete_records(self::TABELA_VINCULO, ['unidadecurricularid' => $unidadeid]);

        // A unidade sai dos pré-requisitos das demais unidades vinculadas.
        self::limpar_prerequisitos_removidos([$unidadeid], $userid);

        foreach (
            $DB->get_records(
                self::TABELA_AVALIACAO,
                null,
                'id',
                'id, vinculoid, unidadecurricularids'
            ) as $avaliacao
        ) {
            $ids = comum::ids_array($avaliacao->unidadecurricularids);
            if (!in_array($unidadeid, $ids, true)) {
                continue;
            }
            // A avaliação da unidade vinculada deixa de existir com ela; só a
            // avaliação legada (sem vínculo) perde o id da lista.
            if ((int) $avaliacao->vinculoid > 0) {
                self::excluir_avaliacao_com_cascata((int) $avaliacao->id);
                continue;
            }
            $novos = array_values(array_filter($ids, static fn(int $valor): bool => $valor !== $unidadeid));
            $DB->update_record(self::TABELA_AVALIACAO, (object) [
                'id' => (int) $avaliacao->id,
                'unidadecurricularids' => json_encode($novos),
                'timemodified' => time(),
                'usermodified' => $userid,
            ]);
        }
    }

    /**
     * Quizzes dos cursos vinculados às unidades didáticas escolhidas.
     *
     * A lista só traz cursos em que a unidade foi vinculada (§16): é o que a
     * nova avaliação oferece para relacionar com quizzes do Moodle.
     *
     * @param array $unidadeids
     * @return array
     */
    public static function quizzes_das_unidades(array $unidadeids): array {
        global $DB;
        $unidadeids = comum::ids_array($unidadeids);
        if (!$unidadeids) {
            return [];
        }
        $cursos = [];
        [$insql, $params] = $DB->get_in_or_equal($unidadeids, SQL_PARAMS_NAMED, 'ucr');
        $registros = $DB->get_records_select(self::TABELA_VINCULO, "unidadecurricularid $insql", $params, 'id', 'id, courseids');
        foreach ($registros as $registro) {
            foreach (comum::ids_array($registro->courseids) as $courseid) {
                $cursos[$courseid] = $courseid;
            }
        }
        if (!$cursos || !$DB->get_manager()->table_exists('quiz')) {
            return [];
        }
        [$insqlcurso, $paramscurso] = $DB->get_in_or_equal(array_values($cursos), SQL_PARAMS_NAMED, 'crs');
        $sql = "SELECT q.id, q.name, c.id AS courseid, c.fullname
                  FROM {quiz} q
                  JOIN {course} c ON c.id = q.course
                 WHERE q.course $insqlcurso
              ORDER BY c.fullname ASC, q.name ASC";
        $saida = [];
        foreach ($DB->get_records_sql($sql, $paramscurso) as $registro) {
            $saida[] = [
                'id' => (int) $registro->id,
                'name' => (string) $registro->name,
                'courseid' => (int) $registro->courseid,
                'cursonome' => (string) $registro->fullname,
            ];
        }
        return $saida;
    }

    /**
     * Projetos pedagógicos com currículo no vínculo do curso, com os currículos
     * herdados por cada um (projeto → currículo).
     *
     * É a primeira metade da cascata da "Nova avaliação": o currículo só existe
     * pela combinação gravada em `_curso_vinculo`, então projeto sem vínculo não
     * aparece e trocar de projeto troca a lista de currículos.
     *
     * @return array id, name, title e curriculoids
     */
    public static function projetos_do_vinculo(): array {
        global $DB;
        $curriculosporprojeto = [];
        $vinculos = $DB->get_records(
            self::TABELA_CURSO_VINCULO,
            null,
            'id ASC',
            'id, projetoid, curriculoid'
        );
        foreach ($vinculos as $vinculo) {
            $projetoid = (int) $vinculo->projetoid;
            $curriculoid = (int) $vinculo->curriculoid;
            if ($projetoid > 0 && $curriculoid > 0) {
                $curriculosporprojeto[$projetoid][$curriculoid] = $curriculoid;
            }
        }
        if (!$curriculosporprojeto) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(
            array_keys($curriculosporprojeto),
            SQL_PARAMS_NAMED,
            'prj'
        );
        $projetos = $DB->get_records_select(
            self::TABELA_PROJETO,
            "id $insql",
            $params,
            'title ASC, id ASC',
            'id, title'
        );
        $saida = [];
        foreach ($projetos as $projeto) {
            $saida[] = [
                'id' => (int) $projeto->id,
                'name' => (string) $projeto->title,
                'title' => (string) $projeto->title,
                'curriculoids' => array_values($curriculosporprojeto[(int) $projeto->id]),
            ];
        }
        return $saida;
    }

    /**
     * Ementas que citam as unidades didáticas escolhidas.
     *
     * A ementa guarda as unidades em JSON, então a interseção é feita em PHP
     * (não há FK unidade ↔ ementa). Na avaliação as ementas escolhidas são
     * gravadas: a nota é por unidade didática e por ementa (§16).
     *
     * @param int[] $unidadeids
     * @return array id, name e title
     */
    public static function ementas_das_unidades(array $unidadeids): array {
        global $DB;
        $unidadeids = comum::ids_array($unidadeids);
        if (!$unidadeids) {
            return [];
        }
        $saida = [];
        foreach (
            $DB->get_records(
                unidades::TABELA_EMENTA,
                null,
                'title ASC, id ASC',
                'id, title, unidadecurricularids'
            ) as $ementa
        ) {
            if (!array_intersect($unidadeids, comum::ids_array($ementa->unidadecurricularids))) {
                continue;
            }
            $saida[] = [
                'id' => (int) $ementa->id,
                'name' => (string) $ementa->title,
                'title' => (string) $ementa->title,
            ];
        }
        return $saida;
    }

    /**
     * Cursos do Moodle disponíveis para o vínculo (exceto o site).
     *
     * @return array
     */
    public static function listar_cursos(): array {
        global $DB;
        $saida = [];
        $cursos = $DB->get_records_select('course', 'id > 1', null, 'fullname ASC, id ASC', 'id, fullname, shortname');
        foreach ($cursos as $curso) {
            $saida[] = [
                'id' => (int) $curso->id,
                'name' => (string) $curso->fullname,
                'title' => (string) $curso->shortname,
            ];
        }
        return $saida;
    }

    /**
     * Tipos de módulo, de período ou de avaliação cadastrados.
     *
     * @param string $tabela
     * @param string $campo
     * @return array
     */
    private static function listar_simples(string $tabela, string $campo): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records($tabela, null, 'title ASC, id ASC') as $registro) {
            $saida[] = self::formatar($registro, $campo);
        }
        return $saida;
    }

    /**
     * Currículos cadastrados.
     *
     * A ordem é a da data de início, dos mais recentes para os mais antigos;
     * registros antigos sem data ficam no fim.
     *
     * @return array
     */
    private static function listar_curriculos(): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(self::TABELA_CURRICULO, null, 'datainicio DESC, title ASC, id ASC') as $registro) {
            $saida[] = self::formatar($registro, self::CURRICULO);
        }
        return $saida;
    }

    /**
     * Vínculos cadastrados, com os nomes das referências.
     *
     * @return array
     */
    private static function listar_vinculos(): array {
        global $DB;
        // Mapas carregados uma vez: listar vínculos não pode consultar por linha.
        $mapas = self::mapas_do_vinculo();
        $saida = [];
        // Na ordem do currículo: a posição gravada e, no empate, a criação.
        foreach ($DB->get_records(self::TABELA_VINCULO, null, 'curriculoid ASC, sortorder ASC, id ASC') as $registro) {
            $saida[] = self::formatar_vinculo($registro, $mapas);
        }
        return $saida;
    }

    /**
     * Avaliações cadastradas, com unidades, tipos e quizzes.
     *
     * @return array
     */
    private static function listar_avaliacoes(): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(self::TABELA_AVALIACAO, null, 'title ASC, id ASC') as $registro) {
            $item = self::formatar($registro, self::AVALIACAO);
            self::completar_avaliacao($item);
            $saida[] = $item;
        }
        return $saida;
    }

    /**
     * Acrescenta unidades, modalidades de avaliação e quizzes à avaliação.
     *
     * @param array $item avaliação já formatada
     */
    private static function completar_avaliacao(array &$item): void {
        global $DB;
        $item['unidades'] = comum::nomes(
            $item['unidadecurricularids'],
            $DB->get_records_menu(unidades::TABELA_UNIDADE, null, '', 'id, title')
        );
        $item['ementas'] = comum::nomes(
            $item['ementaids'],
            $DB->get_records_menu(unidades::TABELA_EMENTA, null, '', 'id, title')
        );
        $item['tipos'] = comum::nomes(
            $item['avaliacaotipoids'],
            $DB->get_records_menu(self::TABELA_AVALIACAO_TIPO, null, '', 'id, title')
        );
        $item['quizzes'] = self::quizzes_por_ids($item['quizids']);
    }

    /**
     * Nomes dos quizzes ("curso · quiz"), como a tela os apresenta.
     *
     * @param int[] $ids
     * @return string[]
     */
    private static function quizzes_por_ids(array $ids): array {
        global $DB;
        if (!$ids || !$DB->get_manager()->table_exists('quiz')) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'qiz');
        $sql = "SELECT q.id, q.name, c.fullname
                  FROM {quiz} q
                  JOIN {course} c ON c.id = q.course
                 WHERE q.id $insql";
        $registros = $DB->get_records_sql($sql, $params);
        $saida = [];
        foreach ($ids as $id) {
            if (isset($registros[$id])) {
                $saida[] = $registros[$id]->fullname . ' · ' . $registros[$id]->name;
            }
        }
        return $saida;
    }

    /**
     * Tira das listas de pré-requisitos as unidades que deixaram de estar vinculadas.
     *
     * Com `$curriculoid`, só os vínculos daquele currículo são limpos: a unidade
     * pode continuar vinculada a outro currículo e seguir como pré-requisito lá.
     * Sem ele (unidade excluída do plugin), a limpeza vale para todos.
     *
     * @param int[] $unidadeids
     * @param int $userid
     * @param int $curriculoid currículo de origem da remoção, 0 para todos
     */
    private static function limpar_prerequisitos_removidos(array $unidadeids, int $userid, int $curriculoid = 0): void {
        $condicoes = $curriculoid > 0 ? ['curriculoid' => $curriculoid] : null;
        comum::remover_ids_json(self::TABELA_VINCULO, 'prerequisitoids', $unidadeids, $userid, $condicoes);
    }

    /**
     * Nomes das referências de um vínculo, em uma consulta por tabela.
     *
     * @return array
     */
    /**
     * Avaliações agrupadas pelo vínculo do currículo (as antigas, sem vínculo,
     * ficam fora e continuam só no Livro de notas).
     *
     * @return array vinculoid => lista de avaliações
     */
    private static function avaliacoes_por_vinculo(): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records_select(self::TABELA_AVALIACAO, 'vinculoid > 0', null, 'id ASC') as $registro) {
            $tipos = comum::ids_array($registro->avaliacaotipoids);
            $saida[(int) $registro->vinculoid][] = [
                'id' => (int) $registro->id,
                'title' => (string) $registro->title,
                'sigla' => (string) ($registro->sigla ?? ''),
                'avaliacaotipoid' => (int) ($tipos[0] ?? 0),
                'ementaids' => comum::ids_array($registro->ementaids ?? ''),
                'quizids' => comum::ids_array($registro->quizids),
            ];
        }
        return $saida;
    }

    /**
     * Valida as avaliações de uma unidade vinculada.
     *
     * Cada uma tem uma modalidade de avaliação, sigla opcional, ementas da
     * própria unidade e quizzes dos cursos do Moodle escolhidos no vínculo.
     *
     * @param mixed $avaliacoes lista vinda do formulário
     * @param int $unidadeid unidade didática do vínculo
     * @param int[] $courseids cursos do Moodle do vínculo
     * @return array lista normalizada
     */
    private static function normalizar_avaliacoes($avaliacoes, int $unidadeid, array $courseids): array {
        global $DB;
        if (!is_array($avaliacoes)) {
            return [];
        }
        $saida = [];
        foreach ($avaliacoes as $avaliacao) {
            $tipoid = (int) ($avaliacao['avaliacaotipoid'] ?? 0);
            if ($tipoid <= 0) {
                throw new \moodle_exception('erro_avaliacao_tipo_obrigatorio', 'local_gestaoacademica');
            }
            comum::validar_ids([$tipoid], self::TABELA_AVALIACAO_TIPO, 'erro_avaliacao_tipo_invalido');
            $ementaids = comum::ids_array($avaliacao['ementaids'] ?? []);
            if ($ementaids) {
                comum::validar_ids($ementaids, unidades::TABELA_EMENTA, 'erro_avaliacao_ementa_invalida');
                foreach (
                    $DB->get_records_list(
                        unidades::TABELA_EMENTA,
                        'id',
                        $ementaids,
                        '',
                        'id, unidadecurricularids'
                    ) as $ementa
                ) {
                    if (!in_array($unidadeid, comum::ids_array($ementa->unidadecurricularids), true)) {
                        throw new \moodle_exception('erro_avaliacao_ementa_invalida', 'local_gestaoacademica');
                    }
                }
            }
            $quizids = comum::ids_array($avaliacao['quizids'] ?? []);
            if ($quizids) {
                if (!$DB->get_manager()->table_exists('quiz')) {
                    throw new \moodle_exception('erro_avaliacao_quiz_invalido', 'local_gestaoacademica');
                }
                comum::validar_ids($quizids, 'quiz', 'erro_avaliacao_quiz_invalido');
                [$insql, $params] = $DB->get_in_or_equal($quizids, SQL_PARAMS_NAMED, 'qav');
                $cursos = array_map('intval', $DB->get_fieldset_select('quiz', 'course', "id $insql", $params));
                foreach ($cursos as $courseid) {
                    if (!in_array($courseid, $courseids, true)) {
                        throw new \moodle_exception('erro_avaliacao_quiz_invalido', 'local_gestaoacademica');
                    }
                }
            }
            $saida[] = [
                'id' => (int) ($avaliacao['id'] ?? 0),
                'sigla' => comum::sigla($avaliacao['sigla'] ?? ''),
                'avaliacaotipoid' => $tipoid,
                'ementaids' => $ementaids,
                'quizids' => $quizids,
            ];
        }
        return $saida;
    }

    /**
     * Reconcilia as avaliações de um vínculo: atualiza as mantidas, cria as
     * novas (Avaliação_ + 4 números) e exclui as que saíram da tela.
     *
     * @param int $vinculoid
     * @param int $unidadeid
     * @param array $avaliacoes lista normalizada
     * @param int $userid
     */
    private static function salvar_avaliacoes_do_vinculo(
        int $vinculoid,
        int $unidadeid,
        array $avaliacoes,
        int $userid
    ): void {
        global $DB;
        $existentes = $DB->get_records(self::TABELA_AVALIACAO, ['vinculoid' => $vinculoid], 'id ASC');
        $mantidos = [];
        $agora = time();
        foreach ($avaliacoes as $avaliacao) {
            $dados = (object) [
                'vinculoid' => $vinculoid,
                'unidadecurricularids' => json_encode([$unidadeid]),
                'ementaids' => json_encode($avaliacao['ementaids']),
                'avaliacaotipoids' => json_encode([$avaliacao['avaliacaotipoid']]),
                'quizids' => json_encode($avaliacao['quizids']),
                'sigla' => $avaliacao['sigla'],
                'timemodified' => $agora,
                'usermodified' => $userid,
            ];
            if ($avaliacao['id'] > 0) {
                if (!isset($existentes[$avaliacao['id']])) {
                    throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
                }
                $dados->id = $avaliacao['id'];
                $DB->update_record(self::TABELA_AVALIACAO, $dados);
                $mantidos[$avaliacao['id']] = true;
                continue;
            }
            $titulo = comum::proximo_codigo(self::TABELA_AVALIACAO, self::PREFIXO_AVALIACAO);
            $dados->title = $titulo;
            $dados->name = $titulo;
            $dados->description = '';
            $dados->timecreated = $agora;
            try {
                $novo = (int) $DB->insert_record(self::TABELA_AVALIACAO, $dados);
            } catch (\dml_write_exception $e) {
                // Duas gravações simultâneas podem pegar o mesmo código: recalcula.
                $titulo = comum::proximo_codigo(self::TABELA_AVALIACAO, self::PREFIXO_AVALIACAO);
                $dados->title = $titulo;
                $dados->name = $titulo;
                $novo = (int) $DB->insert_record(self::TABELA_AVALIACAO, $dados);
            }
            $mantidos[$novo] = true;
        }
        foreach ($existentes as $id => $registro) {
            if (!isset($mantidos[$id])) {
                self::excluir_avaliacao_com_cascata((int) $id);
            }
        }
    }

    /**
     * Avaliações das unidades didáticas vinculadas a um curso do Moodle, para o
     * modal de avaliações do plano de unidade didática do formato de curso Moderno.
     *
     * Um vínculo entra quando o curso está nos `courseids` dele. Cada vínculo traz
     * o que o editor oferece: as ementas da unidade e os quizzes **dos cursos do
     * vínculo** (a mesma regra de `normalizar_avaliacoes()`), e cada avaliação traz
     * quantas notas já foram lançadas (excluí-la apaga as notas).
     *
     * @param int $courseid curso do Moodle
     * @return array vinculos (lista) e tipos (modalidades de avaliação ativas)
     */
    public static function avaliacoes_do_curso_moodle(int $courseid): array {
        global $DB;
        $like = $DB->sql_like('courseids', ':padrao');
        $vinculos = array_filter(
            $DB->get_records_select(self::TABELA_VINCULO, $like, ['padrao' => '%' . $courseid . '%'], 'sortorder ASC, id ASC'),
            static fn(\stdClass $v): bool => in_array($courseid, comum::ids_array($v->courseids), true)
        );
        return self::montar_avaliacoes($vinculos);
    }

    /**
     * Avaliações de vínculos do currículo escolhidos pelo id, no mesmo formato de
     * {@see avaliacoes_do_curso_moodle()}: é o que o Cronograma de aprendizagem mostra e
     * edita para a unidade didática do curso acadêmico (a criação é compartilhada
     * com o formulário do currículo e com o formato de curso Moderno).
     *
     * @param int[] $vinculoids
     * @return array vinculos (lista) e tipos (modalidades de avaliação ativas)
     */
    public static function avaliacoes_dos_vinculos(array $vinculoids): array {
        global $DB;
        $ids = comum::ids_array($vinculoids);
        $vinculos = $ids ? $DB->get_records_list(self::TABELA_VINCULO, 'id', $ids, 'sortorder ASC, id ASC') : [];
        return self::montar_avaliacoes($vinculos);
    }

    /**
     * Monta as avaliações dos vínculos informados: as ementas da unidade, os
     * quizzes dos cursos do vínculo e as notas já lançadas de cada avaliação.
     *
     * @param \stdClass[] $vinculos linhas de `_curriculo_vinculo`
     * @return array vinculos (lista) e tipos (modalidades de avaliação ativas)
     */
    private static function montar_avaliacoes(array $vinculos): array {
        global $DB;
        $saida = ['vinculos' => [], 'tipos' => []];
        foreach ($DB->get_records(self::TABELA_AVALIACAO_TIPO, ['arquivado' => 0], 'title ASC, id ASC', 'id, title') as $tipo) {
            $saida['tipos'][] = ['id' => (int) $tipo->id, 'title' => (string) $tipo->title];
        }
        if (!$vinculos) {
            return $saida;
        }
        $curriculos = $DB->get_records_list(self::TABELA_CURRICULO, 'id',
            array_unique(array_map(static fn(\stdClass $v): int => (int) $v->curriculoid, $vinculos)), '', 'id, title');
        $unidades = $DB->get_records_list(unidades::TABELA_UNIDADE, 'id',
            array_unique(array_map(static fn(\stdClass $v): int => (int) $v->unidadecurricularid, $vinculos)), '',
            'id, title, sigla, arquivado');
        $porvinculo = self::avaliacoes_por_vinculo();
        $avaliacaoids = [];
        foreach ($vinculos as $vinculo) {
            foreach ($porvinculo[(int) $vinculo->id] ?? [] as $avaliacao) {
                $avaliacaoids[] = $avaliacao['id'];
            }
        }
        $notas = [];
        if ($avaliacaoids) {
            [$insql, $params] = $DB->get_in_or_equal($avaliacaoids, SQL_PARAMS_NAMED, 'avn');
            $notas = $DB->get_records_sql_menu(
                "SELECT avaliacaoid, COUNT(1) FROM {" . self::TABELA_AVALIACAO_NOTA . "}
                  WHERE avaliacaoid $insql GROUP BY avaliacaoid", $params);
        }
        foreach ($vinculos as $vinculo) {
            $unidade = $unidades[(int) $vinculo->unidadecurricularid] ?? null;
            if (!$unidade || (int) $unidade->arquivado === 1) {
                continue;
            }
            $avaliacoes = [];
            foreach ($porvinculo[(int) $vinculo->id] ?? [] as $avaliacao) {
                $avaliacoes[] = $avaliacao + ['notas' => (int) ($notas[$avaliacao['id']] ?? 0)];
            }
            $saida['vinculos'][] = [
                'id' => (int) $vinculo->id,
                'curriculoid' => (int) $vinculo->curriculoid,
                'curriculo' => (string) ($curriculos[(int) $vinculo->curriculoid]->title ?? ''),
                'unidadeid' => (int) $unidade->id,
                'unidade' => (string) $unidade->title,
                'unidadesigla' => (string) ($unidade->sigla ?? ''),
                'ementas' => array_map(static fn(array $e): array => ['id' => $e['id'], 'title' => $e['title']],
                    self::ementas_das_unidades([(int) $unidade->id])),
                'quizzes' => self::quizzes_dos_cursos(comum::ids_array($vinculo->courseids)),
                'avaliacoes' => $avaliacoes,
            ];
        }
        return $saida;
    }

    /**
     * Grava as avaliações de uma unidade vinculada (lista completa do vínculo):
     * atualiza as mantidas, cria as novas e exclui as que saíram, com as notas.
     *
     * Porta de escrita do modal de avaliações do formato de curso Moderno: a mesma
     * validação e reconciliação de `salvar_vinculos()`, só para um vínculo, na
     * mesma transação da trilha de auditoria (entidade do vínculo do currículo).
     *
     * @param int $vinculoid
     * @param array $avaliacoes id (0 = nova), sigla, avaliacaotipoid, ementaids, quizids
     * @param int $userid
     * @return int total de avaliações do vínculo depois da gravação
     */
    public static function salvar_avaliacoes_de_vinculo(int $vinculoid, array $avaliacoes, int $userid,
            string $origem = 'pelo formato de curso Moderno'): int {
        global $DB;
        $vinculo = $DB->get_record(self::TABELA_VINCULO, ['id' => $vinculoid]);
        if (!$vinculo) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $normalizadas = self::normalizar_avaliacoes(
            array_values($avaliacoes),
            (int) $vinculo->unidadecurricularid,
            comum::ids_array($vinculo->courseids)
        );
        $transacao = $DB->start_delegated_transaction();
        try {
            self::salvar_avaliacoes_do_vinculo($vinculoid, (int) $vinculo->unidadecurricularid, $normalizadas, $userid);
            \local_gestaoacademica\local\auditoria::registrar(
                'curriculo_avaliacoes_salvar',
                \local_gestaoacademica\local\auditoria::entidade('curriculo', self::VINCULO),
                $vinculoid,
                'Avaliações da unidade didática do vínculo #' . $vinculoid . ' salvas ' . $origem . ': '
                    . count($normalizadas) . ' avaliação(ões).',
                ['vinculoid' => $vinculoid, 'avaliacoes' => count($normalizadas)],
                $userid
            );
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
        return count($normalizadas);
    }

    /**
     * Quizzes dos cursos do Moodle informados (os de um vínculo).
     *
     * @param int[] $courseids
     * @return array id, name, courseid e cursonome
     */
    private static function quizzes_dos_cursos(array $courseids): array {
        global $DB;
        if (!$courseids || !$DB->get_manager()->table_exists('quiz')) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'qcr');
        $saida = [];
        foreach ($DB->get_records_sql(
            "SELECT q.id, q.name, c.id AS courseid, c.fullname
               FROM {quiz} q
               JOIN {course} c ON c.id = q.course
              WHERE q.course $insql
           ORDER BY c.fullname ASC, q.name ASC", $params) as $registro) {
            $saida[] = [
                'id' => (int) $registro->id,
                'name' => (string) $registro->name,
                'courseid' => (int) $registro->courseid,
                'cursonome' => (string) $registro->fullname,
            ];
        }
        return $saida;
    }

    /**
     * Exclui as avaliações de um vínculo (e as notas delas).
     *
     * @param int $vinculoid
     */
    private static function excluir_avaliacoes_do_vinculo(int $vinculoid): void {
        global $DB;
        foreach ($DB->get_records(self::TABELA_AVALIACAO, ['vinculoid' => $vinculoid], 'id', 'id') as $registro) {
            self::excluir_avaliacao_com_cascata((int) $registro->id);
        }
    }

    /**
     * Exclui uma avaliação com as notas do Livro de notas e as relações da
     * gestão de conteúdo.
     *
     * @param int $id
     */
    private static function excluir_avaliacao_com_cascata(int $id): void {
        global $DB;
        $DB->delete_records(self::TABELA_AVALIACAO_NOTA, ['avaliacaoid' => $id]);
        livro_digital::remover_avaliacao($id);
        planos_aprendizagem::remover_avaliacao($id);
        $DB->delete_records(self::TABELA_AVALIACAO, ['id' => $id]);
    }

    /**
     * Mapas id → título usados para rotular os vínculos do currículo.
     *
     * @return array
     */
    private static function mapas_do_vinculo(): array {
        global $DB;
        return [
            'curriculos' => $DB->get_records_menu(self::TABELA_CURRICULO, null, '', 'id, title'),
            'unidades' => $DB->get_records_menu(unidades::TABELA_UNIDADE, null, '', 'id, title'),
            'modulos' => $DB->get_records_menu(self::TABELA_MODULO, null, '', 'id, title'),
            'periodos' => $DB->get_records_menu(self::TABELA_PERIODO, null, '', 'id, title'),
            'campos' => $DB->get_records_menu(self::TABELA_CAMPO, null, '', 'id, title'),
            'cursos' => self::nomes_cursos(),
            'avaliacoes' => self::avaliacoes_por_vinculo(),
            'ocupacoes' => $DB->get_records_menu(estrutura::TABELA_OCUPACAO, null, '', 'id, title'),
            'perfis' => $DB->get_records_menu(unidades::TABELA_PERFIL, null, '', 'id, title'),
            'certificacoes' => $DB->get_records_menu(unidades::TABELA_CERTIFICACAO, null, '', 'id, title'),
        ];
    }

    /**
     * Formato público de um vínculo, com os nomes das referências.
     *
     * @param \stdClass $registro
     * @param array $mapas nomes já carregados (evita consulta por linha)
     * @return array
     */
    private static function formatar_vinculo(\stdClass $registro, array $mapas): array {
        $courseids = comum::ids_array($registro->courseids);
        $prerequisitoids = comum::ids_array($registro->prerequisitoids ?? null);
        $ocupacaoids = comum::ids_array($registro->ocupacaoids ?? null);
        $perfilids = comum::ids_array($registro->perfilids ?? null);
        $certificacaoids = comum::ids_array($registro->certificacaoids ?? null);
        return [
            'id' => (int) $registro->id,
            'entidade' => self::VINCULO,
            'curriculoid' => (int) $registro->curriculoid,
            'curriculonome' => (string) ($mapas['curriculos'][(int) $registro->curriculoid] ?? ''),
            'unidadecurricularid' => (int) $registro->unidadecurricularid,
            'unidadecurricularnome' => (string) ($mapas['unidades'][(int) $registro->unidadecurricularid] ?? ''),
            'cargahoraria' => (int) $registro->cargahoraria,
            // `campo` guarda o valor legado (profissional, militar ou geral); o
            // campo curricular escolhido é o `campoid`.
            'campoid' => (int) ($registro->campoid ?? 0),
            // `campo` acompanha o Título do campo curricular: é a chave com que a
            // grade curricular agrupa as unidades. Nos vínculos antigos, sem
            // `campoid`, cai no rótulo legado gravado.
            'campo' => (string) ($mapas['campos'][(int) ($registro->campoid ?? 0)]
                ?? self::CAMPOS[(string) ($registro->campo ?? 'geral')] ?? ''),
            'camponome' => (string) ($mapas['campos'][(int) ($registro->campoid ?? 0)]
                ?? self::CAMPOS[(string) ($registro->campo ?? 'geral')] ?? ''),
            'modulotipoid' => (int) $registro->modulotipoid,
            'modulonome' => (string) ($mapas['modulos'][(int) $registro->modulotipoid] ?? ''),
            'periodotipoid' => (int) $registro->periodotipoid,
            'periodonome' => (string) ($mapas['periodos'][(int) $registro->periodotipoid] ?? ''),
            'courseids' => $courseids,
            'cursos' => comum::nomes($courseids, $mapas['cursos']),
            'prerequisitoids' => $prerequisitoids,
            'prerequisitos' => comum::nomes($prerequisitoids, $mapas['unidades']),
            // Ocupações da unidade neste currículo e, herdados delas, perfis e certificações.
            'ocupacaoids' => $ocupacaoids,
            'ocupacoes' => comum::nomes($ocupacaoids, $mapas['ocupacoes']),
            'perfilids' => $perfilids,
            'perfis' => comum::nomes($perfilids, $mapas['perfis']),
            'certificacaoids' => $certificacaoids,
            'certificacoes' => comum::nomes($certificacaoids, $mapas['certificacoes']),
            'avaliacoes' => $mapas['avaliacoes'][(int) $registro->id] ?? [],
            'sortorder' => (int) ($registro->sortorder ?? 0),
            'ordemementas' => self::ordem_ementas_gravada($registro->ordemementas ?? null),
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
        ];
    }

    /**
     * Formato público de um item do currículo.
     *
     * @param \stdClass $registro
     * @param string $campo modulo|periodo|curriculo|avaliacao_tipo|avaliacao
     * @return array
     */
    private static function formatar(\stdClass $registro, string $campo): array {
        $saida = [
            'id' => (int) $registro->id,
            'entidade' => $campo,
            'name' => (string) $registro->title,
            'title' => (string) $registro->title,
            'description' => (string) ($registro->description ?? ''),
            'sigla' => (string) ($registro->sigla ?? ''),
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
            'arquivado' => !empty($registro->arquivado),
        ];
        if ($campo === self::CURRICULO) {
            $saida['datainicio'] = (int) ($registro->datainicio ?? 0);
        }
        if ($campo === self::AVALIACAO) {
            $saida['unidadecurricularids'] = comum::ids_array($registro->unidadecurricularids);
            $saida['unidades'] = [];
            $saida['ementaids'] = comum::ids_array($registro->ementaids ?? '');
            $saida['ementas'] = [];
            $saida['avaliacaotipoids'] = comum::ids_array($registro->avaliacaotipoids);
            $saida['tipos'] = [];
            $saida['quizids'] = comum::ids_array($registro->quizids);
            $saida['quizzes'] = [];
        }
        return $saida;
    }

    /**
     * Uma modalidade de avaliação está em uso por alguma avaliação?
     *
     * @param int $tipoid
     * @return bool
     */
    private static function tipo_avaliacao_em_uso(int $tipoid): bool {
        global $DB;
        foreach ($DB->get_records(self::TABELA_AVALIACAO, null, 'id', 'id, avaliacaotipoids') as $avaliacao) {
            if (in_array($tipoid, comum::ids_array($avaliacao->avaliacaotipoids), true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Todos os cursos do Moodle por id, para os nomes dos vínculos.
     *
     * @return array id => nome
     */
    private static function nomes_cursos(): array {
        global $DB;
        // Cache por requisição: listar vínculos não pode consultar os cursos por linha.
        static $nomes = null;
        if ($nomes === null) {
            $nomes = [];
            foreach ($DB->get_records_select('course', 'id > 1', null, '', 'id, fullname') as $curso) {
                $nomes[(int) $curso->id] = (string) $curso->fullname;
            }
        }
        return $nomes;
    }


    /**
     * Converte a data de início (aaaa-mm-dd ou dd/mm/aaaa) em timestamp.
     *
     * A data é obrigatória no currículo: sem ela a gravação é recusada.
     *
     * @param string $data
     * @return int
     */
    private static function data_timestamp(string $data): int {
        // O currículo exige a data: o vazio tem mensagem própria e a conversão é a
        // de `comum::data_timestamp()` (§16).
        if (trim($data) === '') {
            throw new \moodle_exception('erro_curriculo_data_obrigatoria', 'local_gestaoacademica');
        }
        return comum::data_timestamp($data);
    }

    /**
     * Tabela do campo informado.
     *
     * @param string $campo
     * @return string
     */
    private static function tabela(string $campo): string {
        return comum::tabela_do_campo(self::MAPA, $campo);
    }

    /**
     * Prefixo do código automático do campo informado.
     *
     * @param string $campo
     * @return string
     */
    private static function prefixo(string $campo): string {
        return comum::prefixo_do_campo(self::MAPA, $campo);
    }
}
