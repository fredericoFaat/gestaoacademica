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

namespace local_gestaoacademica\privacy;

defined('MOODLE_INTERNAL') || die();

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Provider de privacidade do plugin.
 *
 * O plugin guarda ids de usuários em colunas JSON (snapshots de vínculo), em
 * colunas userid/usermodified e as respostas das enquetes. Este provider
 * declara essas tabelas e atende aos pedidos de exportação e eliminação de
 * dados pessoais no contexto de sistema, que é o único contexto do plugin.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /** Tabelas com a coluna usermodified (quem criou ou alterou o registro). */
    private const TABELAS_COM_USUARIO_MODIFICADOR = [
        'local_gestaoacademica_grupo',
        'local_gestaoacademica_turma',
        'local_gestaoacademica_subturma',
        'local_gestaoacademica_enquete_tipo',
        'local_gestaoacademica_enquete_modelo',
        'local_gestaoacademica_enquete',
        'local_gestaoacademica_setor',
        'local_gestaoacademica_cargo',
        'local_gestaoacademica_vinculo',
        'local_gestaoacademica_quadro',
        'local_gestaoacademica_especialidade',
        'local_gestaoacademica_competencia_tipo',
        'local_gestaoacademica_competencia',
        'local_gestaoacademica_perfil',
        'local_gestaoacademica_funcao_operacional',
        'local_gestaoacademica_contexto_emprego',
        'local_gestaoacademica_unidade_curricular_tipo',
        'local_gestaoacademica_unidade_curricular',
        'local_gestaoacademica_unidade_curricular_ementa',
        'local_gestaoacademica_unidade_curricular_elemento',
        'local_gestaoacademica_curriculo_modulo_tipo',
        'local_gestaoacademica_curriculo_periodo_tipo',
        'local_gestaoacademica_curriculo',
        'local_gestaoacademica_curriculo_vinculo',
        'local_gestaoacademica_curriculo_avaliacao_tipo',
        'local_gestaoacademica_curriculo_avaliacao',
        'local_gestaoacademica_projeto_pedagogico',
        'local_gestaoacademica_curso_tipo',
        'local_gestaoacademica_curso',
        'local_gestaoacademica_movimento',
        'local_gestaoacademica_enquete_tarefa',
        'local_gestaoacademica_enquete_etapa',
    ];

    /**
     * Tabelas com a coluna userid (o usuário dono do registro).
     *
     * A trilha de auditoria entra aqui porque guarda quem executou cada gravação.
     * Manter a lista em um só lugar evita que uma rotina de exclusão esqueça uma
     * tabela — foi assim que o parecer ficou de fora da exclusão em massa.
     */
    private const TABELAS_COM_USERID = [
        'local_gestaoacademica_caixa',
        'local_gestaoacademica_movimento',
        'local_gestaoacademica_resposta',
        'local_gestaoacademica_vinculo',
        'local_gestaoacademica_parecer',
        'local_gestaoacademica_auditoria',
        'local_gestaoacademica_enquete_tarefa',
        'local_gestaoacademica_enquete_etapa',
    ];

    /** Tabelas com listas JSON de ids de usuários. */
    private const CAMPOS_JSON_USUARIOS = [
        'local_gestaoacademica_grupo' => ['userids'],
        'local_gestaoacademica_turma' => ['userids'],
        'local_gestaoacademica_subturma' => ['userids'],
    ];

    /**
     * Declara as tabelas do plugin que contêm referências a usuários.
     *
     * @param collection $collection coleção de metadados do componente
     * @return collection a mesma coleção, com as tabelas adicionadas
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(
            'local_gestaoacademica_grupo',
            [
                'userids' => 'privacy:metadata:local_gestaoacademica:userids',
                'cohortids' => 'privacy:metadata:local_gestaoacademica:cohortids',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_grupo'
        );

        $collection->add_database_table(
            'local_gestaoacademica_turma',
            [
                'userids' => 'privacy:metadata:local_gestaoacademica:userids',
                'groupids' => 'privacy:metadata:local_gestaoacademica:groupids',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_turma'
        );

        $collection->add_database_table(
            'local_gestaoacademica_subturma',
            [
                'userids' => 'privacy:metadata:local_gestaoacademica:userids',
                'turmaids' => 'privacy:metadata:local_gestaoacademica:turmaids',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_subturma'
        );

        $collection->add_database_table(
            'local_gestaoacademica_enquete_tipo',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_enquete_tipo'
        );

        $collection->add_database_table(
            'local_gestaoacademica_enquete_tarefa',
            [
                'userid' => 'privacy:metadata:local_gestaoacademica:userid',
                'tipo' => 'privacy:metadata:local_gestaoacademica:tipotarefa',
                'ordem' => 'privacy:metadata:local_gestaoacademica:ordem',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_enquete_tarefa'
        );

        $collection->add_database_table(
            'local_gestaoacademica_enquete_etapa',
            [
                'userid' => 'privacy:metadata:local_gestaoacademica:userid',
                'tipo' => 'privacy:metadata:local_gestaoacademica:tipotarefa',
                'ordem' => 'privacy:metadata:local_gestaoacademica:ordem',
                'situacao' => 'privacy:metadata:local_gestaoacademica:situacao',
                'timeconcluida' => 'privacy:metadata:local_gestaoacademica:timeconcluida',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_enquete_etapa'
        );

        $collection->add_database_table(
            'local_gestaoacademica_enquete_modelo',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_enquete_modelo'
        );

        $collection->add_database_table(
            'local_gestaoacademica_enquete',
            [
                'groupids' => 'privacy:metadata:local_gestaoacademica:groupids',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_enquete'
        );

        $collection->add_database_table(
            'local_gestaoacademica_setor',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_setor'
        );

        $collection->add_database_table(
            'local_gestaoacademica_cargo',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_cargo'
        );

        $collection->add_database_table(
            'local_gestaoacademica_vinculo',
            [
                'userid' => 'privacy:metadata:local_gestaoacademica:userid',
                'cargoids' => 'privacy:metadata:local_gestaoacademica:cargoids',
                'setorids' => 'privacy:metadata:local_gestaoacademica:setorids',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_vinculo'
        );

        $collection->add_database_table(
            'local_gestaoacademica_quadro',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_quadro'
        );

        $collection->add_database_table(
            'local_gestaoacademica_especialidade',
            [
                'quadroids' => 'privacy:metadata:local_gestaoacademica:quadroids',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_especialidade'
        );

        $collection->add_database_table(
            'local_gestaoacademica_competencia_tipo',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_competencia_tipo'
        );

        $collection->add_database_table(
            'local_gestaoacademica_competencia',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_competencia'
        );

        $collection->add_database_table(
            'local_gestaoacademica_perfil',
            [
                'competenciaids' => 'privacy:metadata:local_gestaoacademica:competenciaids',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_perfil'
        );

        $collection->add_database_table(
            'local_gestaoacademica_funcao_operacional',
            [
                'especialidadeids' => 'privacy:metadata:local_gestaoacademica:especialidadeids',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_funcao_operacional'
        );

        $collection->add_database_table(
            'local_gestaoacademica_contexto_emprego',
            [
                'funcaoids' => 'privacy:metadata:local_gestaoacademica:funcaoids',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_contexto_emprego'
        );

        $collection->add_database_table(
            'local_gestaoacademica_unidade_curricular_tipo',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_unidade_curricular_tipo'
        );

        $collection->add_database_table(
            'local_gestaoacademica_unidade_curricular',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_unidade_curricular'
        );

        $collection->add_database_table(
            'local_gestaoacademica_unidade_curricular_ementa',
            [
                'unidadecurricularids' => 'privacy:metadata:local_gestaoacademica:unidadecurricularids',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_unidade_curricular_ementa'
        );

        $collection->add_database_table(
            'local_gestaoacademica_unidade_curricular_elemento',
            [
                'ementaids' => 'privacy:metadata:local_gestaoacademica:ementaids',
                'competenciaids' => 'privacy:metadata:local_gestaoacademica:competenciaids',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_unidade_curricular_elemento'
        );

        $collection->add_database_table(
            'local_gestaoacademica_curriculo_modulo_tipo',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_curriculo_modulo_tipo'
        );

        $collection->add_database_table(
            'local_gestaoacademica_curriculo_periodo_tipo',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_curriculo_periodo_tipo'
        );

        $collection->add_database_table(
            'local_gestaoacademica_curriculo',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_curriculo'
        );

        $collection->add_database_table(
            'local_gestaoacademica_curriculo_vinculo',
            [
                'courseids' => 'privacy:metadata:local_gestaoacademica:courseids',
                'prerequisitoids' => 'privacy:metadata:local_gestaoacademica:prerequisitoids',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_curriculo_vinculo'
        );

        $collection->add_database_table(
            'local_gestaoacademica_curriculo_avaliacao_tipo',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_curriculo_avaliacao_tipo'
        );

        $collection->add_database_table(
            'local_gestaoacademica_curriculo_avaliacao',
            [
                'unidadecurricularids' => 'privacy:metadata:local_gestaoacademica:unidadecurricularids',
                'avaliacaotipoids' => 'privacy:metadata:local_gestaoacademica:avaliacaotipoids',
                'quizids' => 'privacy:metadata:local_gestaoacademica:quizids',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_curriculo_avaliacao'
        );

        $collection->add_database_table(
            'local_gestaoacademica_projeto_pedagogico',
            [
                'curriculoids' => 'privacy:metadata:local_gestaoacademica:curriculoids',
                'perfilids' => 'privacy:metadata:local_gestaoacademica:perfilids',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_projeto_pedagogico'
        );

        $collection->add_database_table(
            'local_gestaoacademica_curso_tipo',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_curso_tipo'
        );

        $collection->add_database_table(
            'local_gestaoacademica_curso',
            [
                'projetoids' => 'privacy:metadata:local_gestaoacademica:projetoids',
                'turmaids' => 'privacy:metadata:local_gestaoacademica:turmaids',
                'especialidadeids' => 'privacy:metadata:local_gestaoacademica:especialidadeids',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_curso'
        );

        $collection->add_database_table(
            'local_gestaoacademica_caixa',
            [
                'userid' => 'privacy:metadata:local_gestaoacademica:userid',
                'caixa' => 'privacy:metadata:local_gestaoacademica:caixa',
            ],
            'privacy:metadata:local_gestaoacademica_caixa'
        );

        $collection->add_database_table(
            'local_gestaoacademica_parecer',
            [
                'userid' => 'privacy:metadata:local_gestaoacademica:userid',
                'parecer' => 'privacy:metadata:local_gestaoacademica:parecer',
            ],
            'privacy:metadata:local_gestaoacademica_parecer'
        );

        $collection->add_database_table(
            'local_gestaoacademica_movimento',
            [
                'userid' => 'privacy:metadata:local_gestaoacademica:userid',
                'origem' => 'privacy:metadata:local_gestaoacademica:origem',
                'destino' => 'privacy:metadata:local_gestaoacademica:destino',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_movimento'
        );

        $collection->add_database_table(
            'local_gestaoacademica_resposta',
            [
                'userid' => 'privacy:metadata:local_gestaoacademica:userid',
                'respostas' => 'privacy:metadata:local_gestaoacademica:respostas',
            ],
            'privacy:metadata:local_gestaoacademica_resposta'
        );

        $collection->add_database_table(
            'local_gestaoacademica_auditoria',
            [
                'userid' => 'privacy:metadata:local_gestaoacademica:userid',
                'action' => 'privacy:metadata:local_gestaoacademica:action',
                'entity' => 'privacy:metadata:local_gestaoacademica:entity',
                'itemid' => 'privacy:metadata:local_gestaoacademica:itemid',
                'description' => 'privacy:metadata:local_gestaoacademica:description',
                'timecreated' => 'privacy:metadata:local_gestaoacademica:timecreated',
            ],
            'privacy:metadata:local_gestaoacademica_auditoria'
        );

        return $collection;
    }

    /**
     * Contextos com dados do usuário. Todo o domínio do plugin vive no sistema.
     *
     * @param int $userid usuário consultado
     * @return contextlist contextos que contêm dados do usuário
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        if (self::usuario_tem_dados($userid)) {
            $contextlist->add_system_context();
        }
        return $contextlist;
    }

    /**
     * Usuários com dados no contexto. O plugin só tem dados no sistema.
     *
     * @param userlist $userlist lista a preencher
     */
    public static function get_users_in_context(userlist $userlist): void {
        global $DB;

        if ($userlist->get_context()->contextlevel !== CONTEXT_SYSTEM) {
            return;
        }

        foreach (self::TABELAS_COM_USERID as $tabela) {
            $userlist->add_from_sql('userid', "SELECT userid FROM {{$tabela}}", []);
        }

        foreach (self::TABELAS_COM_USUARIO_MODIFICADOR as $tabela) {
            $userlist->add_from_sql('usermodified', "SELECT usermodified FROM {{$tabela}}", []);
        }

        $ids = [];
        foreach (self::CAMPOS_JSON_USUARIOS as $tabela => $campos) {
            foreach ($campos as $campo) {
                foreach ($DB->get_records($tabela, null, '', 'id, ' . $campo) as $registro) {
                    $ids = array_merge($ids, self::ids_json($registro->{$campo}));
                }
            }
        }
        $userlist->add_users(array_values(array_unique($ids)));
    }

    /**
     * Exporta os dados do usuário no contexto de sistema.
     *
     * @param approved_contextlist $contextlist contextos aprovados
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;

        if (!self::tem_contexto_sistema($contextlist)) {
            return;
        }

        $userid = (int) $contextlist->get_user()->id;
        $plugin = get_string('pluginname', 'local_gestaoacademica');
        $escritor = writer::with_context(\context_system::instance());

        // Caixas do usuário.
        $caixas = $DB->get_records('local_gestaoacademica_caixa', ['userid' => $userid], 'id');
        if ($caixas) {
            $enquetes = self::enquetes_por_ids(array_column($caixas, 'enqueteid'));
            $dados = [];
            foreach ($caixas as $caixa) {
                $enquete = $enquetes[$caixa->enqueteid] ?? null;
                $dados[] = (object) [
                    'enquete' => $enquete ? $enquete->name : '',
                    'codigo' => $enquete ? $enquete->code : '',
                    'caixa' => $caixa->caixa,
                    'criado_em' => transform::datetime($caixa->timecreated),
                    'modificado_em' => transform::datetime($caixa->timemodified),
                ];
            }
            $escritor->export_data(
                [$plugin, get_string('privacy:export:caixas', 'local_gestaoacademica')],
                (object) ['caixas' => $dados]
            );
        }

        // Movimentos do próprio usuário (não expõe ids de terceiros).
        $movimentos = $DB->get_records('local_gestaoacademica_movimento', ['userid' => $userid], 'id');
        if ($movimentos) {
            $enquetes = self::enquetes_por_ids(array_column($movimentos, 'enqueteid'));
            $dados = [];
            foreach ($movimentos as $movimento) {
                $enquete = $enquetes[$movimento->enqueteid] ?? null;
                $dados[] = (object) [
                    'enquete' => $enquete ? $enquete->name : '',
                    'codigo' => $enquete ? $enquete->code : '',
                    'origem' => $movimento->origem,
                    'destino' => $movimento->destino,
                    'criado_em' => transform::datetime($movimento->timecreated),
                ];
            }
            $escritor->export_data(
                [$plugin, get_string('privacy:export:movimentos', 'local_gestaoacademica')],
                (object) ['movimentos' => $dados]
            );
        }

        // Respostas de enquete.
        $respostas = $DB->get_records('local_gestaoacademica_resposta', ['userid' => $userid], 'id');
        if ($respostas) {
            $enquetes = self::enquetes_por_ids(array_column($respostas, 'enqueteid'));
            $dados = [];
            foreach ($respostas as $resposta) {
                $enquete = $enquetes[$resposta->enqueteid] ?? null;
                $dados[] = (object) [
                    'enquete' => $enquete ? $enquete->name : '',
                    'codigo' => $enquete ? $enquete->code : '',
                    'respostas' => json_decode((string) $resposta->respostas, true) ?: [],
                    'criado_em' => transform::datetime($resposta->timecreated),
                ];
            }
            $escritor->export_data(
                [$plugin, get_string('privacy:export:respostas', 'local_gestaoacademica')],
                (object) ['respostas' => $dados]
            );
        }

        // Vínculos do usuário com cargos e setores.
        $vinculos = $DB->get_records('local_gestaoacademica_vinculo', ['userid' => $userid], 'id');
        if ($vinculos) {
            $dados = [];
            foreach ($vinculos as $vinculo) {
                $dados[] = (object) [
                    'cargos' => self::nomes_por_ids(
                        'local_gestaoacademica_cargo',
                        self::ids_json($vinculo->cargoids)
                    ),
                    'setores' => self::nomes_por_ids(
                        'local_gestaoacademica_setor',
                        self::ids_json($vinculo->setorids)
                    ),
                    'criado_em' => transform::datetime($vinculo->timecreated),
                    'modificado_em' => transform::datetime($vinculo->timemodified),
                ];
            }
            $escritor->export_data(
                [$plugin, get_string('privacy:export:vinculos', 'local_gestaoacademica')],
                (object) ['vinculos' => $dados]
            );
        }

        // Grupos, turmas e subturmas em que o usuário está vinculado (sem os demais ids).
        $participacoes = [
            'local_gestaoacademica_grupo' => 'userids',
            'local_gestaoacademica_turma' => 'userids',
            'local_gestaoacademica_subturma' => 'userids',
        ];
        foreach ($participacoes as $tabela => $campo) {
            $registros = self::registros_com_usuario_em_json($tabela, $campo, $userid);
            if (!$registros) {
                continue;
            }
            $rotulo = match ($tabela) {
                'local_gestaoacademica_grupo' => 'privacy:export:grupos',
                'local_gestaoacademica_turma' => 'privacy:export:turmas',
                default => 'privacy:export:subturmas',
            };
            $dados = [];
            foreach ($registros as $registro) {
                $dados[] = (object) [
                    'nome' => $registro->name,
                    'codigo' => $registro->code,
                    'descricao' => $registro->description,
                ];
            }
            $escritor->export_data(
                [$plugin, get_string($rotulo, 'local_gestaoacademica')],
                (object) ['registros' => $dados]
            );
        }

        // Registros criados ou alterados pelo usuário (apenas tabela e id).
        $alterados = [];
        foreach (self::TABELAS_COM_USUARIO_MODIFICADOR as $tabela) {
            foreach ($DB->get_records($tabela, ['usermodified' => $userid], 'id', 'id') as $registro) {
                $alterados[] = (object) ['tabela' => $tabela, 'id' => (int) $registro->id];
            }
        }
        if ($alterados) {
            $escritor->export_data(
                [$plugin, get_string('privacy:export:registros_alterados', 'local_gestaoacademica')],
                (object) ['registros' => $alterados]
            );
        }

        // Tarefas do fluxo em que o usuário é responsável: no tipo (modelo) e na
        // etapa da enquete (snapshot), com o andamento.
        $tarefas = $DB->get_records('local_gestaoacademica_enquete_tarefa', ['userid' => $userid], 'ordem ASC, id ASC');
        if ($tarefas) {
            $dados = [];
            foreach ($tarefas as $tarefa) {
                $dados[] = (object) [
                    'tipo' => $tarefa->tipo,
                    'ordem' => (int) $tarefa->ordem,
                    'local' => 'tipo de enquete #' . (int) $tarefa->tipoid,
                ];
            }
            $escritor->export_data(
                [$plugin, get_string('privacy:export:tarefas', 'local_gestaoacademica')],
                (object) ['tarefas' => $dados]
            );
        }
        $etapas = $DB->get_records('local_gestaoacademica_enquete_etapa', ['userid' => $userid], 'enqueteid, ordem');
        if ($etapas) {
            $dados = [];
            foreach ($etapas as $etapa) {
                $dados[] = (object) [
                    'enquete' => '#' . (int) $etapa->enqueteid,
                    'tipo' => $etapa->tipo,
                    'ordem' => (int) $etapa->ordem,
                    'situacao' => $etapa->situacao,
                    'concluida_em' => (int) $etapa->timeconcluida
                        ? transform::datetime($etapa->timeconcluida)
                        : null,
                ];
            }
            $escritor->export_data(
                [$plugin, get_string('privacy:export:etapas', 'local_gestaoacademica')],
                (object) ['etapas' => $dados]
            );
        }

        // Trilha de auditoria do próprio usuário. O payload gravado (dados) não é
        // exportado porque guarda ids de terceiros; a ação em si é o dado do usuário.
        $auditorias = $DB->get_records(
            'local_gestaoacademica_auditoria',
            ['userid' => $userid],
            'timecreated DESC, id DESC'
        );
        if ($auditorias) {
            $dados = [];
            foreach ($auditorias as $auditoria) {
                $dados[] = (object) [
                    'acao' => $auditoria->action,
                    'registro' => $auditoria->entity . ' #' . (int) $auditoria->itemid,
                    'descricao' => $auditoria->description,
                    'criado_em' => transform::datetime($auditoria->timecreated),
                ];
            }
            $escritor->export_data(
                [$plugin, get_string('privacy:export:auditoria', 'local_gestaoacademica')],
                (object) ['auditoria' => $dados]
            );
        }
    }

    /**
     * Elimina os dados pessoais de todos os usuários no contexto de sistema.
     *
     * Os cadastros de domínio (grupos, turmas, enquetes) permanecem; apenas as
     * referências a usuários, as caixas, os movimentos, as respostas e os
     * vínculos são removidos/anulados.
     *
     * @param \context $context contexto alvo
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;

        if ($context->contextlevel !== CONTEXT_SYSTEM) {
            return;
        }

        // Inclui parecer e auditoria: as duas guardam userid e já eram apagadas
        // na exclusão por usuário — a exclusão em massa precisa fazer o mesmo.
        foreach (self::TABELAS_COM_USERID as $tabela) {
            $DB->delete_records($tabela);
        }

        foreach (self::CAMPOS_JSON_USUARIOS as $tabela => $campos) {
            foreach ($campos as $campo) {
                $DB->set_field($tabela, $campo, '[]');
            }
        }

        foreach (self::TABELAS_COM_USUARIO_MODIFICADOR as $tabela) {
            $DB->set_field($tabela, 'usermodified', 0);
        }
    }

    /**
     * Elimina os dados pessoais de um usuário no contexto de sistema.
     *
     * @param approved_contextlist $contextlist contextos aprovados
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        if (!self::tem_contexto_sistema($contextlist)) {
            return;
        }
        self::apagar_usuario((int) $contextlist->get_user()->id);
    }

    /**
     * Elimina os dados pessoais de uma lista de usuários no contexto de sistema.
     *
     * @param approved_userlist $userlist usuários aprovados
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        if ($userlist->get_context()->contextlevel !== CONTEXT_SYSTEM) {
            return;
        }
        foreach ($userlist->get_userids() as $userid) {
            self::apagar_usuario((int) $userid);
        }
    }

    /**
     * Remove as referências e os dados de um usuário.
     *
     * @param int $userid usuário
     */
    private static function apagar_usuario(int $userid): void {
        global $DB;

        foreach (self::TABELAS_COM_USERID as $tabela) {
            $DB->delete_records($tabela, ['userid' => $userid]);
        }

        foreach (self::TABELAS_COM_USUARIO_MODIFICADOR as $tabela) {
            $DB->set_field($tabela, 'usermodified', 0, ['usermodified' => $userid]);
        }

        foreach (self::CAMPOS_JSON_USUARIOS as $tabela => $campos) {
            foreach ($campos as $campo) {
                self::remover_usuario_do_json($tabela, $campo, $userid);
            }
        }
    }

    /**
     * Verifica se o usuário aparece em alguma tabela do plugin.
     *
     * @param int $userid usuário
     * @return bool
     */
    private static function usuario_tem_dados(int $userid): bool {
        global $DB;

        foreach (self::TABELAS_COM_USERID as $tabela) {
            if ($DB->record_exists($tabela, ['userid' => $userid])) {
                return true;
            }
        }

        foreach (self::TABELAS_COM_USUARIO_MODIFICADOR as $tabela) {
            if ($DB->record_exists($tabela, ['usermodified' => $userid])) {
                return true;
            }
        }

        foreach (self::CAMPOS_JSON_USUARIOS as $tabela => $campos) {
            foreach ($campos as $campo) {
                foreach ($DB->get_records($tabela, null, '', 'id, ' . $campo) as $registro) {
                    if (in_array($userid, self::ids_json($registro->{$campo}), true)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Remove um id de uma lista JSON, preservando os demais.
     *
     * @param string $tabela tabela
     * @param string $campo coluna JSON
     * @param int $userid usuário a remover
     */
    private static function remover_usuario_do_json(string $tabela, string $campo, int $userid): void {
        global $DB;

        foreach ($DB->get_records($tabela, null, '', 'id, ' . $campo) as $registro) {
            $ids = self::ids_json($registro->{$campo});
            $novos = array_values(array_filter($ids, static fn(int $id): bool => $id !== $userid));
            if ($novos !== $ids) {
                $DB->set_field($tabela, $campo, json_encode($novos), ['id' => $registro->id]);
            }
        }
    }

    /**
     * Registros de uma tabela em que o usuário aparece em uma coluna JSON.
     *
     * @param string $tabela tabela
     * @param string $campo coluna JSON
     * @param int $userid usuário
     * @return array registros com id, name, code e description
     */
    private static function registros_com_usuario_em_json(string $tabela, string $campo, int $userid): array {
        global $DB;

        $registros = [];
        foreach ($DB->get_records($tabela, null, 'name ASC', 'id, name, code, description, ' . $campo) as $registro) {
            if (in_array($userid, self::ids_json($registro->{$campo}), true)) {
                $registros[] = $registro;
            }
        }
        return $registros;
    }

    /**
     * Enquetes por id, com nome e código.
     *
     * @param array $ids ids de enquete
     * @return array id => registro
     */
    private static function enquetes_por_ids(array $ids): array {
        global $DB;

        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) {
            return [];
        }
        [$sql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        return $DB->get_records_select('local_gestaoacademica_enquete', "id {$sql}", $params, '', 'id, name, code');
    }

    /**
     * Nomes de registros por id.
     *
     * @param string $tabela tabela
     * @param array $ids ids
     * @return string[] id => nome
     */
    private static function nomes_por_ids(string $tabela, array $ids): array {
        global $DB;

        $ids = array_values(array_unique($ids));
        if (!$ids) {
            return [];
        }
        [$sql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $nomes = $DB->get_records_select_menu($tabela, "id {$sql}", $params, '', 'id, name');
        return array_values($nomes);
    }

    /**
     * Converte uma coluna JSON em ids inteiros positivos.
     *
     * @param string|null $valor JSON
     * @return int[]
     */
    private static function ids_json(?string $valor): array {
        $ids = json_decode((string) $valor, true);
        if (!is_array($ids)) {
            return [];
        }
        return array_values(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0));
    }

    /**
     * O contexto de sistema foi aprovado para a exportação/eliminação?
     *
     * @param approved_contextlist $contextlist contextos aprovados
     * @return bool
     */
    private static function tem_contexto_sistema(approved_contextlist $contextlist): bool {
        foreach ($contextlist->get_contexts() as $contexto) {
            if ($contexto->contextlevel === CONTEXT_SYSTEM) {
                return true;
            }
        }
        return false;
    }
}
