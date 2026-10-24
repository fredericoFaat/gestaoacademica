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

/**
 * Upgrade steps do plugin gestaoacademica.
 *
 * O db/install.xml é a fonte única do schema. O histórico de migrações e
 * backfills foi removido; cada mudança nova de schema começa em um passo aqui.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Executa as atualizações do plugin.
 *
 * @param int $oldversion versão instalada
 * @return bool
 */
function xmldb_local_gestaoacademica_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026102560) {
        // Informe: mesma fila de tarefas e mesmas caixas da enquete, com modalidade
        // própria e descrição. Os registros existentes continuam como enquete.
        $tabelaTipo = new \xmldb_table('local_gestaoacademica_enquete_tipo');
        $campoTipo = new \xmldb_field('modalidade', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'enquete');
        if (!$dbman->field_exists($tabelaTipo, $campoTipo)) {
            $dbman->add_field($tabelaTipo, $campoTipo);
        }

        $tabelaEnquete = new \xmldb_table('local_gestaoacademica_enquete');
        $campoModalidade = new \xmldb_field('modalidade', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'enquete');
        if (!$dbman->field_exists($tabelaEnquete, $campoModalidade)) {
            $dbman->add_field($tabelaEnquete, $campoModalidade);
        }
        $campoDescricao = new \xmldb_field('description', XMLDB_TYPE_TEXT, null, null, null, null, null);
        if (!$dbman->field_exists($tabelaEnquete, $campoDescricao)) {
            $dbman->add_field($tabelaEnquete, $campoDescricao);
        }

        upgrade_plugin_savepoint(true, 2026102560, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102562) {
        // Especialidades: quadro (nome/código/descrição) e especialidade ligada a
        // um ou mais quadros. O install.xml continua sendo a fonte do schema; o
        // passo cria só as duas tabelas novas, sem tocar nas existentes.
        $tabelaQuadro = new \xmldb_table('local_gestaoacademica_quadro');
        if (!$dbman->table_exists($tabelaQuadro)) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_gestaoacademica_quadro');
        }
        $tabelaEspecialidade = new \xmldb_table('local_gestaoacademica_especialidade');
        if (!$dbman->table_exists($tabelaEspecialidade)) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_gestaoacademica_especialidade');
        }

        upgrade_plugin_savepoint(true, 2026102562, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102563) {
        // Gestão pedagógica: tipo de competência (TCMP) e competência (COMP)
        // ligada a um tipo. Só cria as tabelas novas; o install.xml segue como
        // fonte do schema.
        $tabelaTipoCompetencia = new \xmldb_table('local_gestaoacademica_competencia_tipo');
        if (!$dbman->table_exists($tabelaTipoCompetencia)) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_gestaoacademica_competencia_tipo');
        }
        $tabelaCompetencia = new \xmldb_table('local_gestaoacademica_competencia');
        if (!$dbman->table_exists($tabelaCompetencia)) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_gestaoacademica_competencia');
        }

        upgrade_plugin_savepoint(true, 2026102563, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102564) {
        // Gestão pedagógica: perfil (PEFL) com a lista JSON das competências
        // escolhidas no multiselect. Só cria a tabela nova; o install.xml
        // continua sendo a fonte do schema.
        $tabelaPerfil = new \xmldb_table('local_gestaoacademica_perfil');
        if (!$dbman->table_exists($tabelaPerfil)) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_gestaoacademica_perfil');
        }

        upgrade_plugin_savepoint(true, 2026102564, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102565) {
        // Gestão pedagógica: função operacional (FOOP) com especialidades em JSON
        // e contexto de emprego (CXEP) com funções em JSON. Só cria as tabelas
        // novas; o install.xml continua sendo a fonte do schema.
        $tabelaFuncao = new \xmldb_table('local_gestaoacademica_funcao_operacional');
        if (!$dbman->table_exists($tabelaFuncao)) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_gestaoacademica_funcao_operacional');
        }
        $tabelaContexto = new \xmldb_table('local_gestaoacademica_contexto_emprego');
        if (!$dbman->table_exists($tabelaContexto)) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_gestaoacademica_contexto_emprego');
        }

        upgrade_plugin_savepoint(true, 2026102565, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102566) {
        // Gestão pedagógica: tipo de unidade curricular (TUCR), unidade
        // curricular (UCLR), ementa (EMTA) e elemento curricular (ELCR), com
        // as listas JSON de vínculos. O install.xml segue como fonte do schema.
        foreach ([
            'local_gestaoacademica_unidade_curricular_tipo',
            'local_gestaoacademica_unidade_curricular',
            'local_gestaoacademica_unidade_curricular_ementa',
            'local_gestaoacademica_unidade_curricular_elemento',
        ] as $tabelaCurriculo) {
            $tabela = new \xmldb_table($tabelaCurriculo);
            if (!$dbman->table_exists($tabela)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', $tabelaCurriculo);
            }
        }

        upgrade_plugin_savepoint(true, 2026102566, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102567) {
        // Gestão pedagógica: currículo (CCLO) com tipo de módulo (TMOD), tipo de
        // período (TPER), vínculos por unidade curricular, pré-requisitos e
        // avaliações (TAVA/AAPR). Só cria as tabelas novas; o install.xml
        // continua sendo a fonte do schema.
        foreach ([
            'local_gestaoacademica_curriculo_modulo_tipo',
            'local_gestaoacademica_curriculo_periodo_tipo',
            'local_gestaoacademica_curriculo',
            'local_gestaoacademica_curriculo_vinculo',
            'local_gestaoacademica_curriculo_avaliacao_tipo',
            'local_gestaoacademica_curriculo_avaliacao',
        ] as $tabelaCurriculoNovo) {
            $tabela = new \xmldb_table($tabelaCurriculoNovo);
            if (!$dbman->table_exists($tabela)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', $tabelaCurriculoNovo);
            }
        }

        upgrade_plugin_savepoint(true, 2026102567, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102568) {
        // Gestão pedagógica: atalho "Novo projeto pedagógico" com o projeto
        // (PPCS), os currículos e os perfis de egresso em JSON. Só cria a tabela
        // nova; o install.xml continua sendo a fonte do schema.
        $tabelaProjeto = new \xmldb_table('local_gestaoacademica_projeto_pedagogico');
        if (!$dbman->table_exists($tabelaProjeto)) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_gestaoacademica_projeto_pedagogico');
        }

        upgrade_plugin_savepoint(true, 2026102568, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102569) {
        // Gestão pedagógica: atalho "Novo curso acadêmico" com o tipo de curso
        // (TCSO) e o curso (CRSO) que vincula projeto pedagógico, turma e
        // especialidade em JSON. O install.xml segue como fonte do schema.
        foreach ([
            'local_gestaoacademica_curso_tipo',
            'local_gestaoacademica_curso',
        ] as $tabelaCurso) {
            $tabela = new \xmldb_table($tabelaCurso);
            if (!$dbman->table_exists($tabela)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', $tabelaCurso);
            }
        }

        upgrade_plugin_savepoint(true, 2026102569, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102570) {
        // Gestão pedagógica: data de início obrigatória no currículo (CCLO).
        // Campos novos seguem (nome, tipo, precisão, unsigned, notnull,
        // sequence, default, previous); o install.xml continua sendo a fonte
        // do schema.
        $tabelaCurriculoData = new \xmldb_table('local_gestaoacademica_curriculo');
        if ($dbman->table_exists($tabelaCurriculoData)) {
            $campoDataInicio = new \xmldb_field(
                'datainicio',
                XMLDB_TYPE_INTEGER,
                '10',
                null,
                XMLDB_NOTNULL,
                null,
                '0',
                'description'
            );
            if (!$dbman->field_exists($tabelaCurriculoData, $campoDataInicio)) {
                $dbman->add_field($tabelaCurriculoData, $campoDataInicio);
            }
        }

        upgrade_plugin_savepoint(true, 2026102570, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102571) {
        // Gestão pedagógica: o pré-requisito é da unidade curricular vinculada ao
        // currículo, não do currículo. O campo passa para o vínculo e sai do
        // currículo; o install.xml continua sendo a fonte do schema.
        $tabelaVinculoPrereq = new \xmldb_table('local_gestaoacademica_curriculo_vinculo');
        if ($dbman->table_exists($tabelaVinculoPrereq)) {
            $campoPrereq = new \xmldb_field(
                'prerequisitoids',
                XMLDB_TYPE_TEXT,
                null,
                null,
                null,
                null,
                null,
                'courseids'
            );
            if (!$dbman->field_exists($tabelaVinculoPrereq, $campoPrereq)) {
                $dbman->add_field($tabelaVinculoPrereq, $campoPrereq);
            }
        }

        $tabelaCurriculoPrereq = new \xmldb_table('local_gestaoacademica_curriculo');
        if ($dbman->table_exists($tabelaCurriculoPrereq)) {
            $campoPrereqAntigo = new \xmldb_field('prerequisitoids', XMLDB_TYPE_TEXT);
            if ($dbman->field_exists($tabelaCurriculoPrereq, $campoPrereqAntigo)) {
                $dbman->drop_field($tabelaCurriculoPrereq, $campoPrereqAntigo);
            }
        }

        upgrade_plugin_savepoint(true, 2026102571, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102572) {
        // Gestão pedagógica: o curso acadêmico passa a escolher o tipo de curso
        // (TCSO). O install.xml continua sendo a fonte do schema.
        $tabelaCursoTipo = new \xmldb_table('local_gestaoacademica_curso');
        if ($dbman->table_exists($tabelaCursoTipo)) {
            $campoTipoCurso = new \xmldb_field(
                'tipoid',
                XMLDB_TYPE_INTEGER,
                '10',
                null,
                XMLDB_NOTNULL,
                null,
                '0',
                'description'
            );
            if (!$dbman->field_exists($tabelaCursoTipo, $campoTipoCurso)) {
                $dbman->add_field($tabelaCursoTipo, $campoTipoCurso);
            }
        }

        upgrade_plugin_savepoint(true, 2026102572, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102573) {
        // Currículo: a mesma unidade curricular não pode ser vinculada duas vezes
        // ao mesmo currículo. A validação do serviço já recusava a duplicata, mas
        // duas requisições simultâneas podiam gravar as duas; o índice único passa
        // a garantir a regra no banco. Duplicatas antigas (se existirem) ficam com
        // o registro de maior id, o último gravado. O índice simples de
        // `curriculoid` sai porque o índice único composto já atende as consultas
        // por currículo.
        $tabelaVinculoUnico = new \xmldb_table('local_gestaoacademica_curriculo_vinculo');
        if ($dbman->table_exists($tabelaVinculoUnico)) {
            $duplicatas = $DB->get_records_sql(
                "SELECT MIN(id) AS id, curriculoid, unidadecurricularid, MAX(id) AS manter
                   FROM {local_gestaoacademica_curriculo_vinculo}
               GROUP BY curriculoid, unidadecurricularid
                 HAVING COUNT(1) > 1"
            );
            foreach ($duplicatas as $duplicata) {
                $DB->delete_records_select(
                    'local_gestaoacademica_curriculo_vinculo',
                    'curriculoid = :curriculoid AND unidadecurricularid = :unidade AND id <> :manter',
                    [
                        'curriculoid' => (int) $duplicata->curriculoid,
                        'unidade' => (int) $duplicata->unidadecurricularid,
                        'manter' => (int) $duplicata->manter,
                    ]
                );
            }

            $indiceAntigo = new \xmldb_index('curriculoid', false, ['curriculoid']);
            if ($dbman->index_exists($tabelaVinculoUnico, $indiceAntigo)) {
                $dbman->drop_index($tabelaVinculoUnico, $indiceAntigo);
            }
            $indiceUnico = new \xmldb_index('curriculo_unidade', true, ['curriculoid', 'unidadecurricularid']);
            if (!$dbman->index_exists($tabelaVinculoUnico, $indiceUnico)) {
                $dbman->add_index($tabelaVinculoUnico, $indiceUnico);
            }
        }

        upgrade_plugin_savepoint(true, 2026102573, 'local', 'gestaoacademica');
    }

    return true;
}
