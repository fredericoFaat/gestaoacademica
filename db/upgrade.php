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
        // curricular (UCLR), ementa (EMTA) e conteúdo de aprendizagem (ELCR), com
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

    if ($oldversion < 2026102603) {
        // Curso acadêmico: o vínculo deixa de ser lista JSON no curso e no projeto
        // e passa a ser um registro próprio — um curso, um projeto pedagógico, um
        // currículo, um perfil de egresso, turmas e especialidades. O modelo antigo
        // aceitava vários projetos/turmas/especialidades por curso e vários
        // currículos/perfis por projeto, sem correspondência com o novo vínculo:
        // os projetos cadastrados no modelo antigo e as listas JSON são removidos.
        $tabelaVinculoCurso = new \xmldb_table('local_gestaoacademica_curso_vinculo');
        $tabelaVinculoCurso->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $tabelaVinculoCurso->add_field('cursoid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaVinculoCurso->add_field('projetoid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaVinculoCurso->add_field('curriculoid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaVinculoCurso->add_field('perfilid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaVinculoCurso->add_field('turmaids', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $tabelaVinculoCurso->add_field('especialidadeids', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $tabelaVinculoCurso->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaVinculoCurso->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaVinculoCurso->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaVinculoCurso->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $tabelaVinculoCurso->add_index('cursoid', XMLDB_INDEX_NOTUNIQUE, ['cursoid']);
        $tabelaVinculoCurso->add_index('projetoid', XMLDB_INDEX_NOTUNIQUE, ['projetoid']);
        $tabelaVinculoCurso->add_index('curriculo_perfil', XMLDB_INDEX_NOTUNIQUE, ['curriculoid', 'perfilid']);
        if (!$dbman->table_exists($tabelaVinculoCurso)) {
            $dbman->create_table($tabelaVinculoCurso);
        }

        // O projeto pedagógico agora é criado sem vínculos, na etapa Projeto do
        // fluxo de cursos; os registros do modelo antigo (com currículos e perfis
        // em JSON) não têm equivalente e saem junto com as colunas.
        $DB->delete_records('local_gestaoacademica_projeto_pedagogico');

        $tabelaProjeto = new \xmldb_table('local_gestaoacademica_projeto_pedagogico');
        foreach (['curriculoids', 'perfilids'] as $campoProjeto) {
            $campo = new \xmldb_field($campoProjeto);
            if ($dbman->field_exists($tabelaProjeto, $campo)) {
                $dbman->drop_field($tabelaProjeto, $campo);
            }
        }

        $tabelaCurso = new \xmldb_table('local_gestaoacademica_curso');
        foreach (['projetoids', 'turmaids', 'especialidadeids'] as $campoCurso) {
            $campo = new \xmldb_field($campoCurso);
            if ($dbman->field_exists($tabelaCurso, $campo)) {
                $dbman->drop_field($tabelaCurso, $campo);
            }
        }

        upgrade_plugin_savepoint(true, 2026102603, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102607) {
        // Gestão de serviços: atalho "Nova programação" com tipo de agenda
        // (TAGD), agenda (AGDA), modelo de horário (MHRO) e seus eventos, a
        // programação com os dias escolhidos e os eventos de cada dia (com as
        // unidades curriculares em JSON). Só cria as tabelas novas; o
        // install.xml continua sendo a fonte do schema.
        foreach ([
            'local_gestaoacademica_agenda_tipo',
            'local_gestaoacademica_agenda',
            'local_gestaoacademica_horario_modelo',
            'local_gestaoacademica_horario_modelo_evento',
            'local_gestaoacademica_programacao',
            'local_gestaoacademica_programacao_dia',
            'local_gestaoacademica_programacao_evento',
        ] as $tabelaProgramacao) {
            $tabela = new \xmldb_table($tabelaProgramacao);
            if (!$dbman->table_exists($tabela)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', $tabelaProgramacao);
            }
        }

        upgrade_plugin_savepoint(true, 2026102607, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102608) {
        // A agenda passa a pertencer a um tipo de agenda (TAGD): o campo é
        // obrigatório na tela e no CSV, e o tipo em uso não pode ser excluído.
        // Agendas já gravadas ficam com tipoid = 0 até serem editadas.
        $tabelaAgenda = new \xmldb_table('local_gestaoacademica_agenda');
        $campoTipo = new \xmldb_field('tipoid', XMLDB_TYPE_INTEGER, '10', null,
            XMLDB_NOTNULL, null, '0', 'id');
        if (!$dbman->field_exists($tabelaAgenda, $campoTipo)) {
            $dbman->add_field($tabelaAgenda, $campoTipo);
        }
        $indiceTipo = new \xmldb_index('tipoid', XMLDB_INDEX_NOTUNIQUE, ['tipoid']);
        if (!$dbman->index_exists($tabelaAgenda, $indiceTipo)) {
            $dbman->add_index($tabelaAgenda, $indiceTipo);
        }

        upgrade_plugin_savepoint(true, 2026102608, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102609) {
        // Publicações: modelo próprio. O fluxo em si reusa as tabelas de enquete;
        // a versão 2026102610 troca os campos do modelo por template e slots.
        foreach ([
            'local_gestaoacademica_publicacao_modelo',
        ] as $tabelaPublicacao) {
            $tabela = new \xmldb_table($tabelaPublicacao);
            if (!$dbman->table_exists($tabela)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', $tabelaPublicacao);
            }
        }

        upgrade_plugin_savepoint(true, 2026102609, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102610) {
        // Publicação por template: o modelo deixa de ter campos e passa a ter a
        // frase com tokens {{...}} e os slots tipados em JSON.
        $tabelaModelo = new \xmldb_table('local_gestaoacademica_publicacao_modelo');
        $campoCampos = new \xmldb_field('campos', XMLDB_TYPE_TEXT, null, null, null, null, null, 'description');
        $campoSlots = new \xmldb_field('slots');
        if ($dbman->field_exists($tabelaModelo, $campoCampos)
                && !$dbman->field_exists($tabelaModelo, $campoSlots)) {
            $dbman->rename_field($tabelaModelo, $campoCampos, 'slots');
        }
        $campoTemplate = new \xmldb_field('template', XMLDB_TYPE_TEXT, null, null, null, null, null, 'description');
        if (!$dbman->field_exists($tabelaModelo, $campoTemplate)) {
            $dbman->add_field($tabelaModelo, $campoTemplate);
        }

        // O post guarda o texto já renderizado e o JSON dos valores. A tabela
        // antiga de um valor por campo não é mais usada.
        $tabelaValor = new \xmldb_table('local_gestaoacademica_publicacao_valor');
        if ($dbman->table_exists($tabelaValor)) {
            $dbman->drop_table($tabelaValor);
        }
        $tabelaPost = new \xmldb_table('local_gestaoacademica_publicacao_post');
        if (!$dbman->table_exists($tabelaPost)) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml',
                'local_gestaoacademica_publicacao_post');
        }

        // A caixa passa a identificar a origem do item entregue. Linhas antigas
        // ficam com origemid = 0; o par (origem, origemid) é usado pelo boletim.
        $tabelaCaixa = new \xmldb_table('local_gestaoacademica_caixa');
        $campoOrigem = new \xmldb_field('origem', XMLDB_TYPE_CHAR, '16', null,
            XMLDB_NOTNULL, null, 'enquete', 'caixa');
        if (!$dbman->field_exists($tabelaCaixa, $campoOrigem)) {
            $dbman->add_field($tabelaCaixa, $campoOrigem);
        }
        $campoOrigemId = new \xmldb_field('origemid', XMLDB_TYPE_INTEGER, '10', null,
            XMLDB_NOTNULL, null, '0', 'origem');
        if (!$dbman->field_exists($tabelaCaixa, $campoOrigemId)) {
            $dbman->add_field($tabelaCaixa, $campoOrigemId);
        }
        $indiceOrigem = new \xmldb_index('origem_item', XMLDB_INDEX_NOTUNIQUE, ['origem', 'origemid']);
        if (!$dbman->index_exists($tabelaCaixa, $indiceOrigem)) {
            $dbman->add_index($tabelaCaixa, $indiceOrigem);
        }

        upgrade_plugin_savepoint(true, 2026102610, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102611) {
        // Lista de presença: tipo com tempo limite, motivos de ausência,
        // lista vinculada aos eventos da programação e a presença/motivo de
        // cada estudante. O fluxo reusa as tabelas de enquete/tarefas/caixas.
        foreach ([
            'local_gestaoacademica_lista_presenca_tipo',
            'local_gestaoacademica_lista_presenca_motivo',
            'local_gestaoacademica_lista_presenca',
            'local_gestaoacademica_lista_presenca_evento',
            'local_gestaoacademica_lista_presenca_aluno',
        ] as $tabelaLista) {
            $tabela = new \xmldb_table($tabelaLista);
            if (!$dbman->table_exists($tabela)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', $tabelaLista);
            }
        }

        upgrade_plugin_savepoint(true, 2026102611, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102612) {
        // A agenda passa a ter uma única programação, criada junto com ela.
        // Antes de fechar o índice único, junta os dias/eventos das
        // programações repetidas na programação que tiver modelo de horário
        // (ou na mais recente) e cria a programação das agendas sem nenhuma.
        $grupos = [];
        foreach ($DB->get_records('local_gestaoacademica_programacao', null, 'agendaid ASC, id DESC') as $registro) {
            $grupos[(int) $registro->agendaid][] = $registro;
        }

        foreach ($grupos as $agendaid => $programacoes) {
            $principal = null;
            foreach ($programacoes as $programacao) {
                if ((int) $programacao->modeloid > 0) {
                    $principal = $programacao;
                    break;
                }
            }
            if (!$principal) {
                $principal = reset($programacoes);
            }

            foreach ($programacoes as $extra) {
                if ((int) $extra->id === (int) $principal->id) {
                    continue;
                }
                $diasExtras = $DB->get_records('local_gestaoacademica_programacao_dia',
                    ['programacaoid' => $extra->id]);
                foreach ($diasExtras as $diaExtra) {
                    $diaPrincipal = $DB->get_record('local_gestaoacademica_programacao_dia',
                        ['programacaoid' => $principal->id, 'data' => $diaExtra->data], '*', IGNORE_MISSING);
                    if ($diaPrincipal) {
                        // A mesma data nas duas programações: os eventos das duas
                        // ficam no dia da programação que permanece.
                        $DB->set_field('local_gestaoacademica_programacao_evento', 'diaid',
                            $diaPrincipal->id, ['diaid' => $diaExtra->id]);
                        $DB->delete_records('local_gestaoacademica_programacao_dia', ['id' => $diaExtra->id]);
                    } else {
                        $DB->set_field('local_gestaoacademica_programacao_dia', 'programacaoid',
                            $principal->id, ['id' => $diaExtra->id]);
                    }
                }
                $DB->delete_records('local_gestaoacademica_programacao', ['id' => $extra->id]);
            }
        }

        $agora = time();
        foreach ($DB->get_records('local_gestaoacademica_agenda', null, 'id ASC', 'id') as $agenda) {
            if (!$DB->record_exists('local_gestaoacademica_programacao', ['agendaid' => $agenda->id])) {
                $DB->insert_record('local_gestaoacademica_programacao', (object) [
                    'agendaid' => (int) $agenda->id,
                    'modeloid' => 0,
                    'timecreated' => $agora,
                    'timemodified' => $agora,
                    'usermodified' => 0,
                ]);
            }
        }

        $tabelaProgramacao = new \xmldb_table('local_gestaoacademica_programacao');
        $indiceAntigo = new \xmldb_index('agendaid', XMLDB_INDEX_NOTUNIQUE, ['agendaid']);
        if ($dbman->index_exists($tabelaProgramacao, $indiceAntigo)) {
            $dbman->drop_index($tabelaProgramacao, $indiceAntigo);
        }
        $indiceNovo = new \xmldb_index('agendaid', XMLDB_INDEX_UNIQUE, ['agendaid']);
        if (!$dbman->index_exists($tabelaProgramacao, $indiceNovo)) {
            $dbman->add_index($tabelaProgramacao, $indiceNovo);
        }

        upgrade_plugin_savepoint(true, 2026102612, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102626) {
        // O antigo "feed" passou a se chamar "boletim": a caixa do usuário que
        // recebe as publicações arquivadas usa o novo valor. As linhas antigas
        // são migradas aqui para o `listar()` e a leitura do boletim não
        // perderem as entregas já feitas.
        $DB->set_field('local_gestaoacademica_caixa', 'caixa', 'boletim', ['caixa' => 'feed']);

        upgrade_plugin_savepoint(true, 2026102626, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102627) {
        // Contexto de emprego: lista JSON das competências escolhidas no
        // multiselect, ao lado das funções operacionais. O install.xml continua
        // sendo a fonte do schema; os contextos já gravados ficam sem competências
        // até serem editados (a coluna é opcional).
        $tabelaContextoCompetencias = new \xmldb_table('local_gestaoacademica_contexto_emprego');
        $campoCompetenciaids = new \xmldb_field('competenciaids', XMLDB_TYPE_TEXT, null, null, null, null, null);
        if (!$dbman->field_exists($tabelaContextoCompetencias, $campoCompetenciaids)) {
            $dbman->add_field($tabelaContextoCompetencias, $campoCompetenciaids);
        }

        upgrade_plugin_savepoint(true, 2026102627, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102628) {
        // Currículo: tipo de conteúdo de aprendizagem (TCAP) e a lista JSON dos
        // tipos escolhidos no conteúdo de aprendizagem (ELCR). O install.xml segue
        // como fonte do schema; os conteúdos já gravados ficam sem tipo até serem
        // editados (a coluna é opcional no banco, a exigência é da etapa).
        $tabelaTipoConteudo = new \xmldb_table('local_gestaoacademica_conteudo_aprendizagem_tipo');
        if (!$dbman->table_exists($tabelaTipoConteudo)) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml',
                'local_gestaoacademica_conteudo_aprendizagem_tipo');
        }
        $tabelaElementoTipo = new \xmldb_table('local_gestaoacademica_unidade_curricular_elemento');
        $campoTipoconteudoids = new \xmldb_field('tipoconteudoids', XMLDB_TYPE_TEXT, null, null, null, null, null);
        if (!$dbman->field_exists($tabelaElementoTipo, $campoTipoconteudoids)) {
            $dbman->add_field($tabelaElementoTipo, $campoTipoconteudoids);
        }

        upgrade_plugin_savepoint(true, 2026102628, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102629) {
        // Competências e perfis: as etapas Tipo de função (TFCG) e Função
        // cognitiva (FCOG), ligadas por um único tipo. Só cria as tabelas novas;
        // o install.xml continua sendo a fonte do schema.
        foreach ([
            'local_gestaoacademica_funcao_cognitiva_tipo',
            'local_gestaoacademica_funcao_cognitiva',
        ] as $tabelaCognitiva) {
            $tabela = new \xmldb_table($tabelaCognitiva);
            if (!$dbman->table_exists($tabela)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', $tabelaCognitiva);
            }
        }

        upgrade_plugin_savepoint(true, 2026102629, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102645) {
        // Corpo docente: relação entre uma questão do banco do Moodle e as funções
        // cognitivas e os conteúdos de aprendizagem (até quatro de cada). Só cria
        // a tabela nova; o cadastro das funções e dos conteúdos já existe no
        // plugin e o install.xml continua sendo a fonte do schema.
        $tabelaClassificador = new \xmldb_table('local_gestaoacademica_classificador_relacao');
        if (!$dbman->table_exists($tabelaClassificador)) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml',
                'local_gestaoacademica_classificador_relacao');
        }

        upgrade_plugin_savepoint(true, 2026102645, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102646) {
        // Função cognitiva: sigla com até 8 caracteres. O campo é opcional (default
        // vazio), então as funções já cadastradas ficam sem sigla até serem editadas.
        // O install.xml continua sendo a fonte do schema.
        $tabelaFuncao = new \xmldb_table('local_gestaoacademica_funcao_cognitiva');
        $campoSigla = new \xmldb_field('sigla', XMLDB_TYPE_CHAR, '8', null, XMLDB_NOTNULL, null, '');
        if (!$dbman->field_exists($tabelaFuncao, $campoSigla)) {
            $dbman->add_field($tabelaFuncao, $campoSigla);
        }

        upgrade_plugin_savepoint(true, 2026102646, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102647) {
        // Sigla de até 8 caracteres nos cadastros da Gestão de serviços: grupos,
        // turmas, subturmas, setores, cargos, funções operacionais, contextos de
        // emprego, competências e perfis. O campo é opcional (default vazio), então
        // os registros existentes ficam sem sigla até serem editados.
        // O install.xml continua sendo a fonte do schema.
        $tabelasSigla = [
            'local_gestaoacademica_grupo',
            'local_gestaoacademica_turma',
            'local_gestaoacademica_subturma',
            'local_gestaoacademica_setor',
            'local_gestaoacademica_cargo',
            'local_gestaoacademica_funcao_operacional',
            'local_gestaoacademica_contexto_emprego',
            'local_gestaoacademica_competencia',
            'local_gestaoacademica_perfil',
        ];
        foreach ($tabelasSigla as $nomeTabela) {
            $tabela = new \xmldb_table($nomeTabela);
            $campo = new \xmldb_field('sigla', XMLDB_TYPE_CHAR, '8', null, XMLDB_NOTNULL, null, '');
            if (!$dbman->field_exists($tabela, $campo)) {
                $dbman->add_field($tabela, $campo);
            }
        }

        upgrade_plugin_savepoint(true, 2026102647, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102656) {
        // Fluxo de tarefas, parecer e auditoria: estas tabelas e os campos de
        // arquivamento da enquete estavam no install.xml sem passo de upgrade, então
        // uma instalação já existente subia sem elas. Como a navegação consulta as
        // tarefas do usuário em toda página (capabilities::can_analyse/can_archive),
        // a ausência da tabela derrubava até telas do núcleo com
        // "Erro ao ler a base de dados". Só cria o que falta; o install.xml continua
        // sendo a fonte do schema.
        foreach ([
            'local_gestaoacademica_enquete_tarefa',
            'local_gestaoacademica_enquete_etapa',
            'local_gestaoacademica_parecer',
            'local_gestaoacademica_auditoria',
        ] as $tabelaNova) {
            $tabela = new \xmldb_table($tabelaNova);
            if (!$dbman->table_exists($tabela)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', $tabelaNova);
            }
        }

        $tabelaEnquete = new \xmldb_table('local_gestaoacademica_enquete');
        foreach (['arquivadaem', 'arquivadapor'] as $nomeCampo) {
            $campo = new \xmldb_field($nomeCampo, XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            if (!$dbman->field_exists($tabelaEnquete, $campo)) {
                $dbman->add_field($tabelaEnquete, $campo);
            }
        }

        upgrade_plugin_savepoint(true, 2026102656, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102663) {
        // Ação da estrutura organizacional: cadastro próprio com nome, sigla, código
        // editável e descrição, no lugar do passo Vínculo da Gestão de serviços.
        // Cria só o que falta; o install.xml continua sendo a fonte do schema.
        $tabelaAcao = new \xmldb_table('local_gestaoacademica_acao');
        if (!$dbman->table_exists($tabelaAcao)) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_gestaoacademica_acao');
        }

        upgrade_plugin_savepoint(true, 2026102663, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102665) {
        // Sigla de quadro e de especialidade (até 8 caracteres), como nos demais
        // cadastros da estrutura. Só adiciona o campo que falta; o install.xml
        // continua sendo a fonte do schema.
        foreach (['local_gestaoacademica_quadro', 'local_gestaoacademica_especialidade'] as $tabelaComSigla) {
            $tabela = new \xmldb_table($tabelaComSigla);
            $campo = new \xmldb_field('sigla', XMLDB_TYPE_CHAR, '8', null, XMLDB_NOTNULL, null, '');
            if (!$dbman->field_exists($tabela, $campo)) {
                $dbman->add_field($tabela, $campo);
            }
        }

        upgrade_plugin_savepoint(true, 2026102665, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102668) {
        // Modelos de publicação: o slot de texto livre deu lugar ao slot de ações
        // (`acoes`), uma lista pareada por índice com as ações cadastradas em
        // "Novos setores, cargos e ações". Reescreve o token e o tipo dos modelos
        // já gravados: sem isso o template antigo ficaria com {{texto}} e o slot
        // não existiria mais no formulário de publicação.
        $modelos = $DB->get_records('local_gestaoacademica_publicacao_modelo', null, 'id ASC', 'id, template, slots');
        foreach ($modelos as $modelo) {
            $slots = json_decode((string) $modelo->slots, true);
            $slots = is_array($slots) ? $slots : [];
            $novosSlots = [];
            $mudou = false;
            foreach ($slots as $slot) {
                $token = (string) ($slot['token'] ?? '');
                $tipo = (string) ($slot['tipo'] ?? '');
                if ($token === 'texto') {
                    $token = 'acoes';
                    $mudou = true;
                }
                if ($tipo === 'texto') {
                    $tipo = 'acoes';
                    $mudou = true;
                }
                $novosSlots[] = ['token' => $token, 'tipo' => $tipo];
            }
            $template = (string) $modelo->template;
            $templateNovo = preg_replace('/\{\{\s*texto\s*\}\}/u', '{{acoes}}', $template);
            if ($templateNovo !== $template) {
                $template = $templateNovo;
                $mudou = true;
            }
            if (!$mudou) {
                continue;
            }
            $DB->update_record('local_gestaoacademica_publicacao_modelo', (object) [
                'id' => (int) $modelo->id,
                'template' => $template,
                'slots' => json_encode($novosSlots, JSON_UNESCAPED_UNICODE),
                'timemodified' => time(),
            ]);
        }

        upgrade_plugin_savepoint(true, 2026102668, 'local', 'gestaoacademica');
    }

    return true;
}
