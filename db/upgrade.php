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
        // Gestão pedagógica: competência (COMP). Só cria a tabela nova; o
        // install.xml segue como fonte do schema. (O tipo de competência, que
        // nasceu aqui, foi removido do plugin no passo 2026102862.)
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
        // e contexto ocupacional (CXEP) com funções em JSON. Só cria as tabelas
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
        // curricular (UCLR), ementa (EMTA) e conteúdo curricular (ELCR), com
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
        // Gestão pedagógica: currículo (CCLO) com módulo (TMOD), tipo de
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
        // (PPCS), os currículos e os perfis por competências em JSON. Só cria a tabela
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
        // currículo, um perfil por competências, turmas e especialidades. A modalidade antigo
        // aceitava vários projetos/turmas/especialidades por curso e vários
        // currículos/perfis por projeto, sem correspondência com o novo vínculo:
        // os projetos cadastrados na modalidade antigo e as listas JSON são removidos.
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

        // GA-07: nenhum dado é descartado sem arquivo histórico. Os projetos
        // pedagógicos da modalidade antiga continuam no cadastro — nome, Título e
        // sigla seguem válidos nele — e só as colunas JSON saem, depois de o
        // conteúdo delas (e o dos cursos, que também deixam de ser lista) ser
        // gravado em moodledata/local_gestaoacademica/migracao. O arquivo é a
        // fonte para recriar o vínculo novo, na etapa Vínculo do curso (§16).
        $tabelaProjeto = new \xmldb_table('local_gestaoacademica_projeto_pedagogico');
        $tabelaCurso = new \xmldb_table('local_gestaoacademica_curso');
        $camposProjeto = ['curriculoids', 'perfilids'];
        $camposCurso = ['projetoids', 'turmaids', 'especialidadeids'];

        $preservado = true;
        try {
            if ($dbman->table_exists($tabelaProjeto)) {
                $projetos = array_values($DB->get_records('local_gestaoacademica_projeto_pedagogico'));
                if ($projetos) {
                    $arquivoProjetos = \local_gestaoacademica\local\arquivo_migracao::arquivar('2026102603',
                        'projeto_pedagogico', $projetos, [
                            'motivo' => 'Projetos pedagógicos e vínculos da modalidade anterior do curso acadêmico.',
                            'preservacao' => 'Os projetos continuam no cadastro; só as colunas JSON saem.',
                            'camposremovidos' => $camposProjeto,
                        ]);
                    mtrace('    Projetos pedagógicos mantidos: ' . count($projetos)
                        . '; vínculos arquivados em '
                        . \local_gestaoacademica\local\arquivo_migracao::caminho_relativo($arquivoProjetos));
                }
            }

            if ($dbman->table_exists($tabelaCurso)) {
                $cursosLegados = [];
                foreach ($DB->get_records('local_gestaoacademica_curso') as $cursoLegado) {
                    $linha = ['id' => (int) $cursoLegado->id, 'title' => (string) ($cursoLegado->title ?? '')];
                    $temVinculo = false;
                    foreach ($camposCurso as $campoCurso) {
                        if (property_exists($cursoLegado, $campoCurso) && (string) $cursoLegado->$campoCurso !== '') {
                            $linha[$campoCurso] = (string) $cursoLegado->$campoCurso;
                            $temVinculo = true;
                        }
                    }
                    if ($temVinculo) {
                        $cursosLegados[] = $linha;
                    }
                }
                if ($cursosLegados) {
                    $arquivoCursos = \local_gestaoacademica\local\arquivo_migracao::arquivar('2026102603',
                        'curso_vinculos', $cursosLegados, [
                            'motivo' => 'Projetos, turmas e especialidades que o curso acadêmico guardava em JSON.',
                            'camposremovidos' => $camposCurso,
                        ]);
                    mtrace('    Cursos com vínculos legados arquivados: ' . count($cursosLegados)
                        . ' em ' . \local_gestaoacademica\local\arquivo_migracao::caminho_relativo($arquivoCursos));
                }
            }
        } catch (\Throwable $e) {
            // Sem arquivo conferido nada é descartado: as colunas antigas ficam e o
            // upgrade segue, para o administrador corrigir moodledata e reexecutar.
            $preservado = false;
            mtrace('    AVISO: não foi possível arquivar os vínculos legados: ' . $e->getMessage());
        }

        if ($preservado) {
            // Só mexe nas colunas quando a tabela existe: uma instalação que nunca
            // teve o cadastro antigo não pode quebrar aqui.
            if ($dbman->table_exists($tabelaProjeto)) {
                foreach ($camposProjeto as $campoProjeto) {
                    $campo = new \xmldb_field($campoProjeto);
                    if ($dbman->field_exists($tabelaProjeto, $campo)) {
                        $dbman->drop_field($tabelaProjeto, $campo);
                    }
                }
            }
            if ($dbman->table_exists($tabelaCurso)) {
                foreach ($camposCurso as $campoCurso) {
                    $campo = new \xmldb_field($campoCurso);
                    if ($dbman->field_exists($tabelaCurso, $campo)) {
                        $dbman->drop_field($tabelaCurso, $campo);
                    }
                }
            }
        } else {
            mtrace('    AVISO: as colunas legadas foram mantidas para não perder dados. Corrija a escrita em '
                . \local_gestaoacademica\local\arquivo_migracao::pasta() . ' e rode o upgrade novamente.');
        }

        upgrade_plugin_savepoint(true, 2026102603, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102607) {
        // Gestão de serviços: atalho "Nova programação" com tipo de agenda
        // (TAGD), agenda (AGDA), modalidade de horário (MHRO) e seus eventos, a
        // programação com os dias escolhidos e os eventos de cada dia (com as
        // unidades curriculares em JSON). Só cria as tabelas novas; o
        // install.xml continua sendo a fonte do schema.
        foreach ([
            'local_gestaoacademica_agenda_tipo',
            'local_gestaoacademica_agenda',
            'local_gestaoacademica_horario_modalidade',
            'local_gestaoacademica_horario_modalidade_evento',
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
        // Avisos: modalidade própria. O fluxo em si reusa as tabelas de enquete;
        // a versão 2026102610 troca os campos da modalidade por template e slots.
        foreach ([
            'local_gestaoacademica_publicacao_modalidade',
        ] as $tabelaPublicacao) {
            $tabela = new \xmldb_table($tabelaPublicacao);
            if (!$dbman->table_exists($tabela)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', $tabelaPublicacao);
            }
        }

        upgrade_plugin_savepoint(true, 2026102609, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102610) {
        // Aviso por template: a modalidade deixa de ter campos e passa a ter a
        // frase com tokens {{...}} e os slots tipados em JSON.
        $tabelaModalidade = new \xmldb_table('local_gestaoacademica_publicacao_modalidade');
        $campoCampos = new \xmldb_field('campos', XMLDB_TYPE_TEXT, null, null, null, null, null, 'description');
        $campoSlots = new \xmldb_field('slots');
        if ($dbman->field_exists($tabelaModalidade, $campoCampos)
                && !$dbman->field_exists($tabelaModalidade, $campoSlots)) {
            $dbman->rename_field($tabelaModalidade, $campoCampos, 'slots');
        }
        $campoTemplate = new \xmldb_field('template', XMLDB_TYPE_TEXT, null, null, null, null, null, 'description');
        if (!$dbman->field_exists($tabelaModalidade, $campoTemplate)) {
            $dbman->add_field($tabelaModalidade, $campoTemplate);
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
        // programações repetidas na programação que tiver modalidade de horário
        // (ou na mais recente) e cria a programação das agendas sem nenhuma.
        $grupos = [];
        foreach ($DB->get_records('local_gestaoacademica_programacao', null, 'agendaid ASC, id DESC') as $registro) {
            $grupos[(int) $registro->agendaid][] = $registro;
        }

        foreach ($grupos as $agendaid => $programacoes) {
            $principal = null;
            foreach ($programacoes as $programacao) {
                if ((int) $programacao->modalidadeid > 0) {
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
                    'modalidadeid' => 0,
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
        // recebe os avisos arquivados usa o novo valor. As linhas antigas
        // são migradas aqui para o `listar()` e a leitura do boletim não
        // perderem as entregas já feitas.
        $DB->set_field('local_gestaoacademica_caixa', 'caixa', 'boletim', ['caixa' => 'feed']);

        upgrade_plugin_savepoint(true, 2026102626, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102627) {
        // Contexto ocupacional: lista JSON das competências escolhidas no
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
        // Currículo: tipo de conteúdo curricular (TCAP) e a lista JSON dos
        // tipos escolhidos no conteúdo curricular (ELCR). O install.xml segue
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
        // cognitivas e os conteúdos curriculares (até quatro de cada). Só cria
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
        // Modalidades de aviso: o slot de texto livre deu lugar ao slot de ações
        // (`acoes`), uma lista pareada por índice com as ações cadastradas em
        // "Novos setores, cargos e ações". Reescreve o token e o tipo das modalidades
        // já gravados: sem isso o template antigo ficaria com {{texto}} e o slot
        // não existiria mais no formulário de aviso.
        $modalidades = $DB->get_records('local_gestaoacademica_publicacao_modalidade', null, 'id ASC', 'id, template, slots');
        foreach ($modalidades as $modalidade) {
            $slots = json_decode((string) $modalidade->slots, true);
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
            $template = (string) $modalidade->template;
            $templateNovo = preg_replace('/\{\{\s*texto\s*\}\}/u', '{{acoes}}', $template);
            if ($templateNovo !== $template) {
                $template = $templateNovo;
                $mudou = true;
            }
            if (!$mudou) {
                continue;
            }
            $DB->update_record('local_gestaoacademica_publicacao_modalidade', (object) [
                'id' => (int) $modalidade->id,
                'template' => $template,
                'slots' => json_encode($novosSlots, JSON_UNESCAPED_UNICODE),
                'timemodified' => time(),
            ]);
        }

        upgrade_plugin_savepoint(true, 2026102668, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102671) {
        // Modalidade de check-list do informe: cadastro novo (nome, código MCLS e itens)
        // e os campos do informe que guardam a modalidade escolhida e o snapshot dos
        // itens. Sem o snapshot, editar a modalidade depois mudaria informes já
        // encaminhados. Só cria/adiciona o que falta; o install.xml continua sendo
        // a fonte do schema.
        $tabelaModalidadeInforme = new \xmldb_table('local_gestaoacademica_informe_modalidade');
        if (!$dbman->table_exists($tabelaModalidadeInforme)) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_gestaoacademica_informe_modalidade');
        }

        $tabelaEnquete = new \xmldb_table('local_gestaoacademica_enquete');
        foreach ([
            // (nome, tipo, precisão, unsigned, notnull, sequence, default): o valor
            // anulável dos campos do informe fica no `notnull`, nunca na posição de
            // `unsigned` (§21).
            new \xmldb_field('informemodalidadeid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0'),
            new \xmldb_field('checklist', XMLDB_TYPE_TEXT, null, null, null, null, null),
        ] as $campo) {
            if (!$dbman->field_exists($tabelaEnquete, $campo)) {
                $dbman->add_field($tabelaEnquete, $campo);
            }
        }

        upgrade_plugin_savepoint(true, 2026102671, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102675) {
        // Certificação: terceira etapa de "Novos quadros, especialidades e
        // certificações" (nome, sigla de até 8 caracteres, código CETF e descrição).
        // Só cria o que falta; o install.xml continua sendo a fonte do schema.
        $tabelaCertificacao = new \xmldb_table('local_gestaoacademica_certificacao');
        if (!$dbman->table_exists($tabelaCertificacao)) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_gestaoacademica_certificacao');
        }

        upgrade_plugin_savepoint(true, 2026102675, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102678) {
        // Parecer do perfil cognitivo: o estudante avaliado em
        // `userid` e o autor em `usermodified`, como no parecer do fluxo — sem
        // papel "specialist" nem capability própria (a escrita usa manage).
        // Só cria o que falta; o install.xml continua sendo a fonte do schema.
        $tabelaParecerNeuro = new \xmldb_table('local_gestaoacademica_neuro_parecer');
        if (!$dbman->table_exists($tabelaParecerNeuro)) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_gestaoacademica_neuro_parecer');
        }

        upgrade_plugin_savepoint(true, 2026102678, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102684) {
        // Avaliação da aprendizagem (gestão curricular): nota do estudante por
        // unidade curricular (`avaliacaoid = 0`) e por avaliação da unidade, com
        // a nota anulável enquanto o campo criado está vazio.
        // Só cria o que falta; o install.xml continua sendo a fonte do schema.
        $tabelaNota = new \xmldb_table('local_gestaoacademica_avaliacao_nota');
        if (!$dbman->table_exists($tabelaNota)) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_gestaoacademica_avaliacao_nota');
        }

        upgrade_plugin_savepoint(true, 2026102684, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102685) {
        // Atividades especializadas (gestão curricular): a unidade
        // curricular, o curso do Moodle vinculado a ela e os quizzes/lessons
        // escolhidos. O par unidade + curso é único (índice) porque a seleção é
        // uma só por vínculo. Só cria o que falta; o install.xml continua sendo a
        // fonte do schema.
        $tabelaNeuro = new \xmldb_table('local_gestaoacademica_neuro_atividade');
        if (!$dbman->table_exists($tabelaNeuro)) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_gestaoacademica_neuro_atividade');
        }

        upgrade_plugin_savepoint(true, 2026102685, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102687) {
        // Cargo vira ocupação em todo o plugin e a função operacional sai de cena:
        //
        // 1. A tabela do cadastro é renomeada (o id continua sendo a referência dos
        //    vínculos, dos contextos e dos perfis ocupacionais já gravados);
        // 2. o vínculo troca `cargoids` por `ocupacaoids`, mantendo o JSON;
        // 3. nasce o perfil ocupacional (ocupação + competências + certificações);
        // 4. o contexto ocupacional passa a escolher ocupações em vez de funções
        //    operacionais: a coluna `funcaoids` sai com o conteúdo antigo (não há
        //    como traduzir função em ocupação) e entra `ocupacaoids`, vazio até a
        //    próxima edição;
        // 5. a função operacional é removida do plugin — nada mais a referencia — e
        //    a tabela é apagada junto com o serviço e a entidade de CSV.
        // O install.xml continua sendo a fonte do schema.
        $tabelaOcupacao = new \xmldb_table('local_gestaoacademica_ocupacao');
        $tabelaCargo = new \xmldb_table('local_gestaoacademica_cargo');
        if (!$dbman->table_exists($tabelaOcupacao) && $dbman->table_exists($tabelaCargo)) {
            $dbman->rename_table($tabelaCargo, 'local_gestaoacademica_ocupacao');
        }

        $tabelaVinculo = new \xmldb_table('local_gestaoacademica_vinculo');
        $campoOcupacaoids = new \xmldb_field('ocupacaoids', XMLDB_TYPE_TEXT, null, null, null, null, null);
        if ($dbman->table_exists($tabelaVinculo) && !$dbman->field_exists($tabelaVinculo, $campoOcupacaoids)) {
            $campoCargoids = new \xmldb_field('cargoids', XMLDB_TYPE_TEXT);
            if ($dbman->field_exists($tabelaVinculo, $campoCargoids)) {
                $dbman->rename_field($tabelaVinculo, $campoCargoids, 'ocupacaoids');
            } else {
                $dbman->add_field($tabelaVinculo, $campoOcupacaoids);
            }
        }

        $tabelaPerfilOcupacional = new \xmldb_table('local_gestaoacademica_perfil_ocupacional');
        if (!$dbman->table_exists($tabelaPerfilOcupacional)) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_gestaoacademica_perfil_ocupacional');
        }

        $tabelaContexto = new \xmldb_table('local_gestaoacademica_contexto_emprego');
        $campoOcupacoes = new \xmldb_field('ocupacaoids', XMLDB_TYPE_TEXT, null, null, null, null, null);
        if ($dbman->table_exists($tabelaContexto) && !$dbman->field_exists($tabelaContexto, $campoOcupacoes)) {
            $campoFuncoes = new \xmldb_field('funcaoids', XMLDB_TYPE_TEXT);
            if ($dbman->field_exists($tabelaContexto, $campoFuncoes)) {
                $dbman->drop_field($tabelaContexto, $campoFuncoes);
            }
            $dbman->add_field($tabelaContexto, $campoOcupacoes);
        }

        $tabelaFuncao = new \xmldb_table('local_gestaoacademica_funcao_operacional');
        if ($dbman->table_exists($tabelaFuncao)) {
            $dbman->drop_table($tabelaFuncao);
        }

        // Slot de aviso: o token e o tipo `cargos` viram `ocupacoes`, como no
        // passo do slot de ações. Sem reescrever a modalidade, o template antigo ficaria
        // com {{cargos}} e o slot não existiria mais no formulário de aviso; o
        // texto já renderizado dos posts publicados fica como está.
        $modalidadesPublicacao = $DB->get_records('local_gestaoacademica_publicacao_modalidade', null, 'id ASC', 'id, template, slots');
        foreach ($modalidadesPublicacao as $modalidade) {
            $slots = json_decode((string) $modalidade->slots, true);
            $slots = is_array($slots) ? $slots : [];
            $novosSlots = [];
            $mudou = false;
            foreach ($slots as $slot) {
                $token = (string) ($slot['token'] ?? '');
                $tipo = (string) ($slot['tipo'] ?? '');
                if ($token === 'cargos') {
                    $token = 'ocupacoes';
                    $mudou = true;
                }
                if ($tipo === 'cargos') {
                    $tipo = 'ocupacoes';
                    $mudou = true;
                }
                $novosSlots[] = ['token' => $token, 'tipo' => $tipo];
            }
            $template = (string) $modalidade->template;
            $templateNovo = preg_replace('/\{\{\s*cargos\s*\}\}/u', '{{ocupacoes}}', $template);
            if ($templateNovo !== $template) {
                $mudou = true;
            }
            if ($mudou) {
                $DB->update_record('local_gestaoacademica_publicacao_modalidade', (object) [
                    'id' => (int) $modalidade->id,
                    'template' => $templateNovo,
                    'slots' => json_encode($novosSlots, JSON_UNESCAPED_UNICODE),
                ]);
            }
        }

        upgrade_plugin_savepoint(true, 2026102687, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102789) {
        // Lista de presença deixou de ter campo Nome: o registro é identificado
        // pelo próprio código. `_enquete.name` é NOT NULL e compartilhada com a
        // enquete, o informe e o aviso, então a coluna não sai do schema —
        // as listas existentes passam a repetir o código nela.
        $DB->execute("UPDATE {local_gestaoacademica_enquete}
                         SET name = code
                       WHERE modalidade = :modalidade
                         AND name <> code", ['modalidade' => 'lista_presenca']);

        upgrade_plugin_savepoint(true, 2026102789, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102798) {
        // Modalidade de informe: cadastro próprio (MINF) com as áreas de texto que o
        // formulário do informe reproduz. `_informe_modalidade` continua sendo o
        // modalidade de check-list (MCLS), outro cadastro, com outra finalidade.
        $tabelaModalidadeTexto = new \xmldb_table('local_gestaoacademica_informe_modalidade_texto');
        if (!$dbman->table_exists($tabelaModalidadeTexto)) {
            $tabelaModalidadeTexto->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
            $tabelaModalidadeTexto->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null, 'id');
            $tabelaModalidadeTexto->add_field('sigla', XMLDB_TYPE_CHAR, '8', null, null, null, null, 'name');
            $tabelaModalidadeTexto->add_field('code', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, null, 'sigla');
            $tabelaModalidadeTexto->add_field('areas', XMLDB_TYPE_TEXT, null, null, null, null, null, 'code');
            $tabelaModalidadeTexto->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'areas');
            $tabelaModalidadeTexto->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'timecreated');
            $tabelaModalidadeTexto->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'timemodified');
            $tabelaModalidadeTexto->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $tabelaModalidadeTexto->add_index('code', XMLDB_INDEX_UNIQUE, ['code']);
            $dbman->create_table($tabelaModalidadeTexto);
        }

        // O informe passa a guardar a modalidade e o snapshot das áreas preenchidas.
        // `informemodalidadeid` continua sendo a modalidade de check-list.
        $tabelaEnquete = new \xmldb_table('local_gestaoacademica_enquete');
        $campoModalidadeTexto = new \xmldb_field('informemodalidadetextoid', XMLDB_TYPE_INTEGER, '10', null,
            XMLDB_NOTNULL, null, '0', 'checklist');
        if (!$dbman->field_exists($tabelaEnquete, $campoModalidadeTexto)) {
            $dbman->add_field($tabelaEnquete, $campoModalidadeTexto);
        }
        $campoCampos = new \xmldb_field('campos', XMLDB_TYPE_TEXT, null, null, null, null, null, 'informemodalidadetextoid');
        if (!$dbman->field_exists($tabelaEnquete, $campoCampos)) {
            $dbman->add_field($tabelaEnquete, $campoCampos);
        }

        upgrade_plugin_savepoint(true, 2026102798, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102800) {
        // "Tipo de informe" passa a se chamar "tipo de fluxo" (§1): a tabela dos
        // tipos (compartilhada por enquete, informe, aviso e lista de presença)
        // é renomeada para `_fluxo_tipo`. A coluna `modalidade` continua separando
        // os tipos de cada modalidade.
        $tabelaTipoAntiga = new \xmldb_table('local_gestaoacademica_enquete_tipo');
        $tabelaTipoNova = new \xmldb_table('local_gestaoacademica_fluxo_tipo');
        if ($dbman->table_exists($tabelaTipoAntiga) && !$dbman->table_exists($tabelaTipoNova)) {
            $dbman->rename_table($tabelaTipoAntiga, 'local_gestaoacademica_fluxo_tipo');
        }

        // Legendas: o tipo de legenda (TLEQ) agrupa as legendas (LEGD), as duas
        // etapas novas do atalho "Novo tipo de fluxo, check-list e legenda".
        $tabelaLegendaTipo = new \xmldb_table('local_gestaoacademica_legenda_tipo');
        if (!$dbman->table_exists($tabelaLegendaTipo)) {
            $tabelaLegendaTipo->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
            $tabelaLegendaTipo->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null, 'id');
            $tabelaLegendaTipo->add_field('sigla', XMLDB_TYPE_CHAR, '8', null, null, null, null, 'name');
            $tabelaLegendaTipo->add_field('code', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, null, 'sigla');
            $tabelaLegendaTipo->add_field('description', XMLDB_TYPE_TEXT, null, null, null, null, null, 'code');
            $tabelaLegendaTipo->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'description');
            $tabelaLegendaTipo->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'timecreated');
            $tabelaLegendaTipo->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'timemodified');
            $tabelaLegendaTipo->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $tabelaLegendaTipo->add_index('code', XMLDB_INDEX_UNIQUE, ['code']);
            $dbman->create_table($tabelaLegendaTipo);
        }
        $tabelaLegenda = new \xmldb_table('local_gestaoacademica_legenda');
        if (!$dbman->table_exists($tabelaLegenda)) {
            $tabelaLegenda->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
            $tabelaLegenda->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null, 'id');
            $tabelaLegenda->add_field('sigla', XMLDB_TYPE_CHAR, '8', null, null, null, null, 'name');
            $tabelaLegenda->add_field('code', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, null, 'sigla');
            $tabelaLegenda->add_field('description', XMLDB_TYPE_TEXT, null, null, null, null, null, 'code');
            $tabelaLegenda->add_field('tipoid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'description');
            $tabelaLegenda->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'tipoid');
            $tabelaLegenda->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'timecreated');
            $tabelaLegenda->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'timemodified');
            $tabelaLegenda->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $tabelaLegenda->add_index('code', XMLDB_INDEX_UNIQUE, ['code']);
            $tabelaLegenda->add_index('tipoid', XMLDB_INDEX_NOTUNIQUE, ['tipoid']);
            $dbman->create_table($tabelaLegenda);
        }

        upgrade_plugin_savepoint(true, 2026102800, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102801) {
        // O tipo de fluxo passa a ser da **modalidade de informe** (MINF): a modalidade é
        // quem define a fila de tarefas do informe, e a etapa Informe (e o Acesso)
        // deixa de pedir o tipo. A coluna nasce anulável? Não: `xmldb_field` recebe
        // (nome, tipo, precisão, null, XMLDB_NOTNULL, null, default, previous).
        $tabelaModalidadeTexto = new \xmldb_table('local_gestaoacademica_informe_modalidade_texto');
        $campoTipoModalidadeTexto = new \xmldb_field('tipoid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL,
            null, '0', 'areas');
        if (!$dbman->field_exists($tabelaModalidadeTexto, $campoTipoModalidadeTexto)) {
            $dbman->add_field($tabelaModalidadeTexto, $campoTipoModalidadeTexto);
        }

        upgrade_plugin_savepoint(true, 2026102801, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102802) {
        // O aviso passa a usar o **tipo de fluxo** (o mesmo tipo dos informes) e
        // a etapa Tipo de aviso sai da UI: a modalidade de aviso escolhe o tipo
        // de fluxo e define a fila do aviso (§11). Os tipos de aviso
        // existentes viram tipos de fluxo, para as modalidades e avisos que apontam
        // para eles continuarem com o mesmo fluxo (o código TPBL é preservado: ele
        // está no hash das linhas da auditoria e nos CSVs já exportados).
        $DB->set_field_select('local_gestaoacademica_fluxo_tipo', 'modalidade', 'informe',
            $DB->sql_equal('modalidade', ':modalidade'), ['modalidade' => 'publicacao']);

        upgrade_plugin_savepoint(true, 2026102802, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102803) {
        // A enquete e a lista de presença passam a usar o **tipo de fluxo** (TIFM) como
        // as demais modalidades, e a etapa Tipo sai das duas. O tipo de fluxo escolhido
        // pela **modalidade de enquete** define a fila da enquete; o da lista de presença é
        // escolhido no próprio formulário da lista.
        //
        // 1. A modalidade de enquete guarda o tipo de fluxo. A coluna nasce com default 0
        //    (modalidades antigos ficam sem fila até serem editados). `xmldb_field` recebe
        //    (nome, tipo, precisão, null, XMLDB_NOTNULL, null, default, previous).
        $tabelaModalidadeEnquete = new \xmldb_table('local_gestaoacademica_enquete_modalidade');
        $campoTipoModalidadeEnquete = new \xmldb_field('tipoid', XMLDB_TYPE_INTEGER, '10', null,
            XMLDB_NOTNULL, null, '0', 'description');
        if (!$dbman->field_exists($tabelaModalidadeEnquete, $campoTipoModalidadeEnquete)) {
            $dbman->add_field($tabelaModalidadeEnquete, $campoTipoModalidadeEnquete);
        }

        // 2. O motivo de ausência passa a vir de uma legenda (LEGD): a coluna guarda de
        //    qual legenda ele foi criado, para a reimportação do tipo de legenda não
        //    duplicar o motivo. Sem índice único: os motivos criados à mão ficam com 0 e
        //    repetir o zero não é violação (a checagem de duplicidade é feita no serviço).
        $tabelaMotivo = new \xmldb_table('local_gestaoacademica_lista_presenca_motivo');
        $campoLegendaMotivo = new \xmldb_field('legendaid', XMLDB_TYPE_INTEGER, '10', null,
            XMLDB_NOTNULL, null, '0', 'description');
        if (!$dbman->field_exists($tabelaMotivo, $campoLegendaMotivo)) {
            $dbman->add_field($tabelaMotivo, $campoLegendaMotivo);
        }
        $indiceLegendaMotivo = new \xmldb_index('legendaid', XMLDB_INDEX_NOTUNIQUE, ['legendaid']);
        if (!$dbman->index_exists($tabelaMotivo, $indiceLegendaMotivo)) {
            $dbman->add_index($tabelaMotivo, $indiceLegendaMotivo);
        }

        // 3. Os tipos de enquete e de lista de presença existentes viram tipos de fluxo,
        //    para as modalidades e registros que apontam para eles continuarem com o mesmo
        //    fluxo (o código TENQ/TLPR é preservado: ele está no hash das linhas da
        //    auditoria e nos CSVs já exportados).
        foreach (['enquete', 'lista_presenca'] as $modalidadeAntiga) {
            $DB->set_field_select('local_gestaoacademica_fluxo_tipo', 'modalidade', 'informe',
                $DB->sql_equal('modalidade', ':modalidade'), ['modalidade' => $modalidadeAntiga]);
        }

        upgrade_plugin_savepoint(true, 2026102803, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102804) {
        // O conteúdo curricular passa a declarar a natureza da aula: **Te**
        // (teoria) e/ou **Pr** (prática). As duas colunas nascem 0 (conteúdos
        // antigos ficam sem marcação e são apontados na tela até serem editados).
        // `xmldb_field` recebe (nome, tipo, precisão, null, XMLDB_NOTNULL, null,
        // default, previous).
        $tabelaElemento = new \xmldb_table('local_gestaoacademica_unidade_curricular_elemento');
        $campoTeoria = new \xmldb_field('teoria', XMLDB_TYPE_INTEGER, '1', null,
            XMLDB_NOTNULL, null, '0', 'tipoconteudoids');
        if (!$dbman->field_exists($tabelaElemento, $campoTeoria)) {
            $dbman->add_field($tabelaElemento, $campoTeoria);
        }
        $campoPratica = new \xmldb_field('pratica', XMLDB_TYPE_INTEGER, '1', null,
            XMLDB_NOTNULL, null, '0', 'teoria');
        if (!$dbman->field_exists($tabelaElemento, $campoPratica)) {
            $dbman->add_field($tabelaElemento, $campoPratica);
        }

        upgrade_plugin_savepoint(true, 2026102804, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102805) {
        // Diário de instrução: a mesma estrutura da lista de presença (tipo de
        // fluxo, etapas, caixas) com fatos observados por estudante. A linha da
        // lista ganha `diario`, o aluno ganha a observação e os fatos marcados e
        // uma tabela própria guarda o snapshot das legendas viradas fato.
        $tabelaLista = new \xmldb_table('local_gestaoacademica_lista_presenca');
        $campoDiario = new \xmldb_field('diario', XMLDB_TYPE_INTEGER, '1', null,
            XMLDB_NOTNULL, null, '0', 'cursoid');
        if (!$dbman->field_exists($tabelaLista, $campoDiario)) {
            $dbman->add_field($tabelaLista, $campoDiario);
        }

        $tabelaAluno = new \xmldb_table('local_gestaoacademica_lista_presenca_aluno');
        $campoObservacao = new \xmldb_field('observacao', XMLDB_TYPE_TEXT, null, null,
            null, null, null, 'motivoid');
        if (!$dbman->field_exists($tabelaAluno, $campoObservacao)) {
            $dbman->add_field($tabelaAluno, $campoObservacao);
        }
        $campoFatos = new \xmldb_field('fatolegendaids', XMLDB_TYPE_TEXT, null, null,
            null, null, null, 'observacao');
        if (!$dbman->field_exists($tabelaAluno, $campoFatos)) {
            $dbman->add_field($tabelaAluno, $campoFatos);
        }

        $tabelaFato = new \xmldb_table('local_gestaoacademica_diario_fato');
        if (!$dbman->table_exists($tabelaFato)) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml',
                'local_gestaoacademica_diario_fato');
        }

        upgrade_plugin_savepoint(true, 2026102805, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102806) {
        // A nova enquete passa a escolher **subturmas** em vez de grupos e a
        // permitir retirar e acrescentar destinatários depois da escolha:
        // `subturmaids` guarda o snapshot das subturmas e `userids` a lista
        // final de quem recebe a enquete. `groupids` fica para os registros
        // antigos e para a importação CSV legada.
        $tabelaEnquete = new \xmldb_table('local_gestaoacademica_enquete');
        $campoSubturmas = new \xmldb_field('subturmaids', XMLDB_TYPE_TEXT, null, null,
            null, null, null, 'groupids');
        if (!$dbman->field_exists($tabelaEnquete, $campoSubturmas)) {
            $dbman->add_field($tabelaEnquete, $campoSubturmas);
        }
        $campoUsuarios = new \xmldb_field('userids', XMLDB_TYPE_TEXT, null, null,
            null, null, null, 'subturmaids');
        if (!$dbman->field_exists($tabelaEnquete, $campoUsuarios)) {
            $dbman->add_field($tabelaEnquete, $campoUsuarios);
        }

        // Enquetes já encaminhadas continuam com os destinatários dos grupos:
        // sem este preenchimento a caixa deixaria de reconhecer quem responde.
        $enquetesAntigas = $DB->get_records_select('local_gestaoacademica_enquete',
            "modalidade = 'enquete'", null, '', 'id, groupids, userids');
        foreach ($enquetesAntigas as $antiga) {
            if (trim((string) $antiga->userids) !== '') {
                continue;
            }
            $destinatarios = [];
            foreach (json_decode((string) $antiga->groupids, true) ?: [] as $grupoid) {
                $usuariosDoGrupo = $DB->get_field('local_gestaoacademica_grupo', 'userids',
                    ['id' => (int) $grupoid]);
                foreach (json_decode((string) $usuariosDoGrupo, true) ?: [] as $uid) {
                    $destinatarios[(int) $uid] = true;
                }
            }
            $DB->set_field('local_gestaoacademica_enquete', 'userids',
                json_encode(array_keys($destinatarios)), ['id' => $antiga->id]);
        }

        upgrade_plugin_savepoint(true, 2026102806, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102811) {
        // O tipo de fluxo passa a declarar as **modalidades** que atende (as
        // caixas de seleção do cadastro), no lugar da coluna única `modalidade`.
        // Até aqui todos os dropdowns liam `modalidade = informe`, então os tipos
        // existentes valiam para todos os fluxos: o preenchimento mantém o
        // comportamento anterior até o usuário ajustar cada tipo.
        $tabelaFluxoTipo = new \xmldb_table('local_gestaoacademica_fluxo_tipo');
        $campoModalidades = new \xmldb_field('modalidades', XMLDB_TYPE_TEXT, null, null,
            null, null, null, 'description');
        if (!$dbman->field_exists($tabelaFluxoTipo, $campoModalidades)) {
            $dbman->add_field($tabelaFluxoTipo, $campoModalidades);
            $DB->set_field_select('local_gestaoacademica_fluxo_tipo', 'modalidades',
                json_encode(['enquete', 'informe', 'publicacao', 'lista_presenca', 'diario']), '1 = 1');
        }
        $campoModalidade = new \xmldb_field('modalidade', XMLDB_TYPE_CHAR, '20', null,
            XMLDB_NOTNULL, null, 'enquete');
        if ($dbman->field_exists($tabelaFluxoTipo, $campoModalidade)) {
            $dbman->drop_field($tabelaFluxoTipo, $campoModalidade);
        }

        // O tipo de legenda perde a sigla: a etapa ficou com nome, código e
        // descrição. A legenda (LEGD) continua com a sigla, que é o rótulo curto
        // usado no diário de instrução.
        $tabelaLegendaTipo = new \xmldb_table('local_gestaoacademica_legenda_tipo');
        $campoSigla = new \xmldb_field('sigla', XMLDB_TYPE_CHAR, '8', null, null, null, null);
        if ($dbman->field_exists($tabelaLegendaTipo, $campoSigla)) {
            $dbman->drop_field($tabelaLegendaTipo, $campoSigla);
        }

        upgrade_plugin_savepoint(true, 2026102811, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102812) {
        // A modalidade de informe (MINF) troca a **sigla** pela **descrição** e os
        // campos do informe ganham tipo (textarea ou input). O `areas` continua
        // um JSON, agora com `tipo` em cada item: as modalidades antigos não precisam
        // de migração porque a leitura assume `texto` (textarea) quando falta.
        $tabelaModalidadeTexto = new \xmldb_table('local_gestaoacademica_informe_modalidade_texto');
        $campoDescricao = new \xmldb_field('description', XMLDB_TYPE_TEXT, null, null,
            null, null, null, 'name');
        if (!$dbman->field_exists($tabelaModalidadeTexto, $campoDescricao)) {
            $dbman->add_field($tabelaModalidadeTexto, $campoDescricao);
        }
        $campoSigla = new \xmldb_field('sigla', XMLDB_TYPE_CHAR, '8', null, null, null, null);
        if ($dbman->field_exists($tabelaModalidadeTexto, $campoSigla)) {
            $dbman->drop_field($tabelaModalidadeTexto, $campoSigla);
        }

        upgrade_plugin_savepoint(true, 2026102812, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102816) {
        // Nova metodologia didática (MTDD): nome, sigla, código, descrição e o
        // passo a passo em HTML, exibido com prévia no próprio formulário da
        // Gestão. A tabela nasce vazia: o cadastro é feito pela tela.
        $tabelaMetodologia = new \xmldb_table('local_gestaoacademica_metodologia_didatica');
        $tabelaMetodologia->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $tabelaMetodologia->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $tabelaMetodologia->add_field('code', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, null);
        $tabelaMetodologia->add_field('sigla', XMLDB_TYPE_CHAR, '8', null, null, null, null);
        $tabelaMetodologia->add_field('description', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $tabelaMetodologia->add_field('passos', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $tabelaMetodologia->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaMetodologia->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaMetodologia->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaMetodologia->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $tabelaMetodologia->add_index('code', XMLDB_INDEX_UNIQUE, ['code']);
        $tabelaMetodologia->add_index('usermodified', XMLDB_INDEX_NOTUNIQUE, ['usermodified']);
        if (!$dbman->table_exists($tabelaMetodologia)) {
            $dbman->create_table($tabelaMetodologia);
        }

        upgrade_plugin_savepoint(true, 2026102816, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102818) {
        // A caixa tem uma linha por (enquete, usuário, caixa). O índice único
        // antigo cobria só (enqueteid, userid): ao concluir a análise para o mesmo
        // responsável da etapa seguinte — ou para quem já tinha linha na enquete —
        // a entrega da próxima etapa precisa inserir a `entrada` ao lado da linha
        // existente (`arquivamento`/`saida`) e o banco recusava a gravação
        // ("erro ao escrever na base de dados"), desfazendo a conclusão. O índice
        // passa a incluir `caixa`, como está no db/install.xml.
        $tabelaCaixa = new \xmldb_table('local_gestaoacademica_caixa');
        $indiceAntigo = new \xmldb_index('enquete_usuario_antigo', XMLDB_INDEX_UNIQUE, ['enqueteid', 'userid']);
        if ($dbman->index_exists($tabelaCaixa, $indiceAntigo)) {
            $dbman->drop_index($tabelaCaixa, $indiceAntigo);
        }
        $indiceNovo = new \xmldb_index('enquete_usuario', XMLDB_INDEX_UNIQUE, ['enqueteid', 'userid', 'caixa']);
        if (!$dbman->index_exists($tabelaCaixa, $indiceNovo)) {
            $dbman->add_index($tabelaCaixa, $indiceNovo);
        }

        upgrade_plugin_savepoint(true, 2026102818, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102862) {
        // A etapa Tipo de competência saiu do fluxo: a competência é identificada
        // pelo próprio código e não depende mais de um tipo. Remove o índice e a
        // coluna `tipoid` da competência e a tabela de tipos, que fica sem uso.
        $tabelaCompetencia = new \xmldb_table('local_gestaoacademica_competencia');
        $indiceTipo = new \xmldb_index('tipoid', XMLDB_INDEX_NOTUNIQUE, ['tipoid']);
        if ($dbman->index_exists($tabelaCompetencia, $indiceTipo)) {
            $dbman->drop_index($tabelaCompetencia, $indiceTipo);
        }
        $campoTipo = new \xmldb_field('tipoid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null, 'description');
        if ($dbman->field_exists($tabelaCompetencia, $campoTipo)) {
            $dbman->drop_field($tabelaCompetencia, $campoTipo);
        }
        $tabelaTipoCompetencia = new \xmldb_table('local_gestaoacademica_competencia_tipo');
        if ($dbman->table_exists($tabelaTipoCompetencia)) {
            $dbman->drop_table($tabelaTipoCompetencia);
        }

        upgrade_plugin_savepoint(true, 2026102862, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102865) {
        // A etapa Tipo de função saiu do fluxo: a função cognitiva é identificada
        // pelo próprio código e não depende mais de um tipo. Remove o índice e a
        // coluna `tipoid` da função e a tabela de tipos, que fica sem uso.
        $tabelaFuncao = new \xmldb_table('local_gestaoacademica_funcao_cognitiva');
        $indiceTipoFuncao = new \xmldb_index('tipoid', XMLDB_INDEX_NOTUNIQUE, ['tipoid']);
        if ($dbman->index_exists($tabelaFuncao, $indiceTipoFuncao)) {
            $dbman->drop_index($tabelaFuncao, $indiceTipoFuncao);
        }
        $campoTipoFuncao = new \xmldb_field('tipoid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null, 'description');
        if ($dbman->field_exists($tabelaFuncao, $campoTipoFuncao)) {
            $dbman->drop_field($tabelaFuncao, $campoTipoFuncao);
        }
        $tabelaTipoFuncao = new \xmldb_table('local_gestaoacademica_funcao_cognitiva_tipo');
        if ($dbman->table_exists($tabelaTipoFuncao)) {
            $dbman->drop_table($tabelaTipoFuncao);
        }

        upgrade_plugin_savepoint(true, 2026102865, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102867) {
        // A etapa Tipo de legenda saiu do fluxo: a legenda não pertence mais a um
        // tipo e ganha duas marcações de uso — motivo de ausência e fato observado —,
        // que substituem o filtro por tipo no Motivo de ausência e no Diário.
        $tabelaLegenda = new \xmldb_table('local_gestaoacademica_legenda');
        $campoMotivo = new \xmldb_field('motivoausencia', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'description');
        if (!$dbman->field_exists($tabelaLegenda, $campoMotivo)) {
            $dbman->add_field($tabelaLegenda, $campoMotivo);
        }
        $campoFato = new \xmldb_field('fatoobservado', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'motivoausencia');
        if (!$dbman->field_exists($tabelaLegenda, $campoFato)) {
            $dbman->add_field($tabelaLegenda, $campoFato);
        }
        // A marcação de uso vem do que já existia: legenda usada em fato do diário
        // passa a "fato observado" e a usada em motivo de ausência passa a "motivo",
        // para as legendas antigas não sumirem das duas telas.
        $legendasfato = $DB->get_fieldset_sql(
            'SELECT DISTINCT legendaid FROM {local_gestaoacademica_diario_fato} WHERE legendaid > 0');
        foreach ($legendasfato as $legendaid) {
            $DB->set_field('local_gestaoacademica_legenda', 'fatoobservado', 1, ['id' => (int) $legendaid]);
        }
        $legendasmotivo = $DB->get_fieldset_sql(
            'SELECT DISTINCT legendaid FROM {local_gestaoacademica_lista_presenca_motivo} WHERE legendaid > 0');
        foreach ($legendasmotivo as $legendaid) {
            $DB->set_field('local_gestaoacademica_legenda', 'motivoausencia', 1, ['id' => (int) $legendaid]);
        }
        $indiceTipoLegenda = new \xmldb_index('tipoid', XMLDB_INDEX_NOTUNIQUE, ['tipoid']);
        if ($dbman->index_exists($tabelaLegenda, $indiceTipoLegenda)) {
            $dbman->drop_index($tabelaLegenda, $indiceTipoLegenda);
        }
        $campoTipoLegenda = new \xmldb_field('tipoid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'description');
        if ($dbman->field_exists($tabelaLegenda, $campoTipoLegenda)) {
            $dbman->drop_field($tabelaLegenda, $campoTipoLegenda);
        }
        $tabelaTipoLegenda = new \xmldb_table('local_gestaoacademica_legenda_tipo');
        if ($dbman->table_exists($tabelaTipoLegenda)) {
            $dbman->drop_table($tabelaTipoLegenda);
        }
        $tabelaFato = new \xmldb_table('local_gestaoacademica_diario_fato');
        $campoTipoFato = new \xmldb_field('tipolegendaid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'listaid');
        if ($dbman->field_exists($tabelaFato, $campoTipoFato)) {
            $dbman->drop_field($tabelaFato, $campoTipoFato);
        }

        upgrade_plugin_savepoint(true, 2026102867, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102901) {
        // A programação perdeu a etapa Modalidade de agenda: a agenda é identificada
        // pelo próprio código ("Agenda" + 4 números) e não escolhe mais uma modalidade
        // de agenda. A coluna `tipoid` sai da agenda (com o índice) e a tabela do
        // modalidade de agenda é apagada, como no tipo de competência e no tipo de
        // legenda. O install.xml continua sendo a fonte do schema.
        $tabelaAgenda = new \xmldb_table('local_gestaoacademica_agenda');
        $indiceTipoAgenda = new \xmldb_index('tipoid', XMLDB_INDEX_NOTUNIQUE, ['tipoid']);
        if ($dbman->table_exists($tabelaAgenda) && $dbman->index_exists($tabelaAgenda, $indiceTipoAgenda)) {
            $dbman->drop_index($tabelaAgenda, $indiceTipoAgenda);
        }
        $campoTipoAgenda = new \xmldb_field('tipoid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        if ($dbman->table_exists($tabelaAgenda) && $dbman->field_exists($tabelaAgenda, $campoTipoAgenda)) {
            $dbman->drop_field($tabelaAgenda, $campoTipoAgenda);
        }
        $tabelaModalidadeAgenda = new \xmldb_table('local_gestaoacademica_agenda_tipo');
        if ($dbman->table_exists($tabelaModalidadeAgenda)) {
            $dbman->drop_table($tabelaModalidadeAgenda);
        }

        upgrade_plugin_savepoint(true, 2026102901, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102910) {
        // Título (code) passa a aceitar 80 caracteres em todos os cadastros (§6).
        // O campo participa de índice único em quase todas as tabelas: o índice é
        // dropado, a precisão alterada e o índice recriado — sem isso o Moodle
        // lança ddldependencyerror (§21).
        foreach ($DB->get_tables(false) as $tabela => $ignorado) {
            if (strpos($tabela, 'local_gestaoacademica_') !== 0) {
                continue;
            }
            $colunas = $DB->get_columns($tabela);
            if (!isset($colunas['code']) || (int) $colunas['code']->max_length >= 80) {
                continue;
            }
            $xmldbtable = new xmldb_table($tabela);
            $campo = new xmldb_field('code', XMLDB_TYPE_CHAR, '80', null, null, null, null, 'id');
            if (!$dbman->field_exists($xmldbtable, $campo)) {
                continue;
            }
            // O índice único `code` é o único que cita o campo: solta antes de
            // alterar e recria depois.
            $indice = new xmldb_index('code', true, ['code']);
            $temindice = $dbman->index_exists($xmldbtable, $indice);
            if ($temindice) {
                $dbman->drop_index($xmldbtable, $indice);
            }
            $dbman->change_field_precision($xmldbtable, $campo);
            if ($temindice) {
                $dbman->add_index($xmldbtable, $indice);
            }
        }
        upgrade_plugin_savepoint(true, 2026102910, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102914) {
        // Agenda com curso do Moodle: o dropdown da etapa Agenda (§16).
        $tabela = new xmldb_table('local_gestaoacademica_agenda');
        $campo = new xmldb_field('courseid', XMLDB_TYPE_INTEGER, '10', null,
            XMLDB_NOTNULL, null, '0', 'description');
        if (!$dbman->field_exists($tabela, $campo)) {
            $dbman->add_field($tabela, $campo);
        }
        $indice = new xmldb_index('courseid', false, ['courseid']);
        if (!$dbman->index_exists($tabela, $indice)) {
            $dbman->add_index($tabela, $indice);
        }
        upgrade_plugin_savepoint(true, 2026102914, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102992) {
        // Curso acadêmico com sigla: o curso deixou de pedir Nome e Descrição.
        $tabela = new xmldb_table('local_gestaoacademica_curso');
        $campo = new xmldb_field('sigla', XMLDB_TYPE_CHAR, '8', null, null, null, null, 'code');
        if (!$dbman->field_exists($tabela, $campo)) {
            $dbman->add_field($tabela, $campo);
        }
        upgrade_plugin_savepoint(true, 2026102992, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102996) {
        // Avaliação do currículo com sigla: a etapa deixou de pedir Nome e Descrição.
        $tabela = new xmldb_table('local_gestaoacademica_curriculo_avaliacao');
        $campo = new xmldb_field('sigla', XMLDB_TYPE_CHAR, '8', null, null, null, null, 'code');
        if (!$dbman->field_exists($tabela, $campo)) {
            $dbman->add_field($tabela, $campo);
        }
        upgrade_plugin_savepoint(true, 2026102996, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026103002) {
        // "modelo" virou "modalidade" em todo o plugin: renomeia as tabelas e as
        // colunas que carregavam a palavra. O install.xml já usa os nomes novos —
        // numa instalação nova este passo não encontra nada para renomear.
        $tabelas = [
            'enquete_modelo' => 'enquete_modalidade',
            'informe_modelo' => 'informe_modalidade',
            'informe_modelo_texto' => 'informe_modalidade_texto',
            'horario_modelo' => 'horario_modalidade',
            'horario_modelo_evento' => 'horario_modalidade_evento',
            'publicacao_modelo' => 'publicacao_modalidade',
        ];
        foreach ($tabelas as $antiga => $nova) {
            $tabela = new xmldb_table('local_gestaoacademica_' . $antiga);
            if ($dbman->table_exists($tabela)) {
                $dbman->rename_table($tabela, 'local_gestaoacademica_' . $nova);
            }
        }

        // Colunas com a palavra no nome (e os índices que as acompanhavam).
        $campos = [
            'publicacao_post' => ['modeloid' => 'modalidadeid'],
            'programacao' => ['modeloid' => 'modalidadeid'],
            'horario_modalidade_evento' => ['modeloid' => 'modalidadeid'],
            'enquete' => [
                'modeloid' => 'modalidadeid',
                'informemodeloid' => 'informemodalidadeid',
                'informemodelotextoid' => 'informemodalidadetextoid',
            ],
        ];
        foreach ($campos as $nometabela => $pares) {
            $tabela = new xmldb_table('local_gestaoacademica_' . $nometabela);
            if (!$dbman->table_exists($tabela)) {
                continue;
            }
            foreach ($pares as $antigo => $novo) {
                $campo = new xmldb_field($antigo, XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
                if (!$dbman->field_exists($tabela, $campo)) {
                    continue;
                }
                // O índice homônimo precisa sair antes e voltar com o nome novo:
                // o rename não renomeia a chave.
                $indice = new xmldb_index($antigo, false, [$antigo]);
                $tinhaindice = $dbman->index_exists($tabela, $indice);
                if ($tinhaindice) {
                    $dbman->drop_index($tabela, $indice);
                }
                $dbman->rename_field($tabela, $campo, $novo);
                if ($tinhaindice) {
                    $novoindice = new xmldb_index($novo, false, [$novo]);
                    if (!$dbman->index_exists($tabela, $novoindice)) {
                        $dbman->add_index($tabela, $novoindice);
                    }
                }
            }
        }

        upgrade_plugin_savepoint(true, 2026103002, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026103003) {
        // A coluna da modalidade de enquete na _enquete não entrou no passo
        // 2026103002 desta instalação (ele já havia rodado quando a coluna foi
        // incluída na lista). O passo fica idempotente: numa instalação nova,
        // 2026103002 já renomeou e este bloco não encontra o nome antigo.
        $tabela = new xmldb_table('local_gestaoacademica_enquete');
        $campo = new xmldb_field('modeloid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        if ($dbman->table_exists($tabela) && $dbman->field_exists($tabela, $campo)) {
            $dbman->rename_field($tabela, $campo, 'modalidadeid');
        }
        upgrade_plugin_savepoint(true, 2026103003, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026103006) {
        // Projeto pedagógico de curso: sigla opcional, como nos demais cadastros,
        // e a tela passa a sem Nome/Descrição (o Título identifica o registro).
        $tabela = new xmldb_table('local_gestaoacademica_projeto_pedagogico');
        $campo = new xmldb_field('sigla', XMLDB_TYPE_CHAR, '8');
        if (!$dbman->field_exists($tabela, $campo)) {
            $dbman->add_field($tabela, $campo);
        }
        upgrade_plugin_savepoint(true, 2026103006, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026103007) {
        // Vínculo do curso: Título próprio (Vínculo_de_curso_ + 4 números), como
        // os demais cadastros. Os vínculos existentes recebem o código na mesma
        // numeração antes de o índice único ser criado.
        $tabela = new xmldb_table('local_gestaoacademica_curso_vinculo');
        $campo = new xmldb_field('code', XMLDB_TYPE_CHAR, '80', null, null, null, null, 'id');
        if (!$dbman->field_exists($tabela, $campo)) {
            $dbman->add_field($tabela, $campo);
        }
        $prefixo = 'Vínculo_de_curso_';
        $maior = 0;
        $registros = $DB->get_records($tabela->getName(), null, 'id ASC', 'id, code');
        foreach ($registros as $registro) {
            $codigo = trim((string) ($registro->code ?? ''));
            if ($codigo !== '' && str_starts_with($codigo, $prefixo)) {
                $maior = max($maior, (int) substr($codigo, strlen($prefixo)));
            }
        }
        foreach ($registros as $registro) {
            if (trim((string) ($registro->code ?? '')) !== '') {
                continue;
            }
            $maior++;
            $DB->set_field($tabela->getName(), 'code',
                $prefixo . str_pad((string) $maior, 4, '0', STR_PAD_LEFT), ['id' => $registro->id]);
        }
        $indice = new xmldb_index('code', XMLDB_INDEX_UNIQUE, ['code']);
        if (!$dbman->index_exists($tabela, $indice)) {
            $dbman->add_index($tabela, $indice);
        }
        upgrade_plugin_savepoint(true, 2026103007, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026103010) {
        // Teoria de Resposta ao Item: parâmetros do item (_tri_item) e habilidade
        // do respondente (_tri_pessoa). As duas tabelas nascem vazias — só o
        // schema entra aqui; calibração, estimativa e tela vêm nas etapas
        // seguintes. Os índices únicos são a regra de unicidade de verdade:
        // um parâmetro por questão/questionário/modelo e um θ por
        // respondente/questionário/modelo.
        $tabela = new xmldb_table('local_gestaoacademica_tri_item');
        if (!$dbman->table_exists($tabela)) {
            $tabela->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $tabela->add_field('questionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('quizid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('modelo', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'rasch');
            $tabela->add_field('a', XMLDB_TYPE_NUMBER, '10,4', null, XMLDB_NOTNULL, null, '1');
            $tabela->add_field('b', XMLDB_TYPE_NUMBER, '10,4', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('c', XMLDB_TYPE_NUMBER, '10,4', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('thresholds', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $tabela->add_field('respostas', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('erropadrao', XMLDB_TYPE_NUMBER, '10,4', null, null, null, null);
            $tabela->add_field('infit', XMLDB_TYPE_NUMBER, '10,4', null, null, null, null);
            $tabela->add_field('outfit', XMLDB_TYPE_NUMBER, '10,4', null, null, null, null);
            $tabela->add_field('calibradoem', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $tabela->add_index('questao_quiz_modelo', XMLDB_INDEX_UNIQUE, ['questionid', 'quizid', 'modelo']);
            $tabela->add_index('quizid', XMLDB_INDEX_NOTUNIQUE, ['quizid']);
            $tabela->add_index('usermodified', XMLDB_INDEX_NOTUNIQUE, ['usermodified']);
            $dbman->create_table($tabela);
        }

        $tabela = new xmldb_table('local_gestaoacademica_tri_pessoa');
        if (!$dbman->table_exists($tabela)) {
            $tabela->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $tabela->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('quizid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('attemptid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('modelo', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'rasch');
            $tabela->add_field('theta', XMLDB_TYPE_NUMBER, '10,4', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('erropadrao', XMLDB_TYPE_NUMBER, '10,4', null, null, null, null);
            $tabela->add_field('nitens', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('calibradoem', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $tabela->add_index('usuario_quiz_modelo', XMLDB_INDEX_UNIQUE, ['userid', 'quizid', 'modelo']);
            $tabela->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
            $tabela->add_index('quizid', XMLDB_INDEX_NOTUNIQUE, ['quizid']);
            $tabela->add_index('usermodified', XMLDB_INDEX_NOTUNIQUE, ['usermodified']);
            $dbman->create_table($tabela);
        }

        upgrade_plugin_savepoint(true, 2026103010, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026103011) {
        // Histórico acadêmico discente: situação acadêmica atribuída pela gestão a
        // curso acadêmico, unidade didática e conteúdo curricular. A situação
        // do Moodle não é copiada para cá (sai da conclusão do curso); o índice
        // único garante uma situação por estudante e referência.
        $tabela = new xmldb_table('local_gestaoacademica_historico_status');
        if (!$dbman->table_exists($tabela)) {
            $tabela->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $tabela->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('tiporef', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'curso');
            $tabela->add_field('refid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'nao_concluido');
            $tabela->add_field('observacao', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $tabela->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $tabela->add_index('usuario_referencia', XMLDB_INDEX_UNIQUE, ['userid', 'tiporef', 'refid']);
            $tabela->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
            $tabela->add_index('usermodified', XMLDB_INDEX_NOTUNIQUE, ['usermodified']);
            $dbman->create_table($tabela);
        }

        upgrade_plugin_savepoint(true, 2026103011, 'local', 'gestaoacademica');
    }
    if ($oldversion < 2026103012) {
        // Lista de presença: o motivo do ausente passa a ser a legenda marcada
        // como motivo de ausência (id em `motivolegendaid`). A coluna `motivoid`
        // fica para as listas antigas, que guardavam o motivo copiado da legenda.
        $tabela = new xmldb_table('local_gestaoacademica_lista_presenca_aluno');
        $campo = new xmldb_field('motivolegendaid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'motivoid');
        if (!$dbman->field_exists($tabela, $campo)) {
            $dbman->add_field($tabela, $campo);
        }

        upgrade_plugin_savepoint(true, 2026103012, 'local', 'gestaoacademica');
    }
    if ($oldversion < 2026103013) {
        // Motivo de ausência aposentado: a lista usa as legendas marcadas como
        // motivo de ausência (`_lista_presenca_aluno.motivolegendaid`). A tabela
        // MTLP e a coluna `motivoid` existiam só para as listas antigas.
        $tabelaAluno = new xmldb_table('local_gestaoacademica_lista_presenca_aluno');
        $indice = new xmldb_index('motivoid', XMLDB_INDEX_NOTUNIQUE, ['motivoid']);
        if ($dbman->index_exists($tabelaAluno, $indice)) {
            $dbman->drop_index($tabelaAluno, $indice);
        }
        $campo = new xmldb_field('motivoid');
        if ($dbman->field_exists($tabelaAluno, $campo)) {
            $dbman->drop_field($tabelaAluno, $campo);
        }
        $tabelaMotivo = new xmldb_table('local_gestaoacademica_lista_presenca_motivo');
        if ($dbman->table_exists($tabelaMotivo)) {
            $dbman->drop_table($tabelaMotivo);
        }

        upgrade_plugin_savepoint(true, 2026103013, 'local', 'gestaoacademica');
    }
    $dbman = $DB->get_manager();

    if ($oldversion < 2026103020) {
        // Diário de instrução: a etapa **Fato observado** saiu do fluxo e as
        // legendas marcadas como fato observado passaram a ser usadas direto no
        // formulário. As linhas de catálogo (`listaid = 0`) que só aquela etapa
        // lia ficam órfãs; o snapshot do diário (`listaid > 0`) continua valendo.
        $tabelaFato = new xmldb_table('local_gestaoacademica_diario_fato');
        if ($dbman->table_exists($tabelaFato)) {
            $DB->delete_records('local_gestaoacademica_diario_fato', ['listaid' => 0]);
        }

        upgrade_plugin_savepoint(true, 2026103020, 'local', 'gestaoacademica');
    }
    if ($oldversion < 2026103031) {
        // Título no lugar de código, sem Descrição: as tabelas de cadastro trocam a
        // coluna `code` por `title` e deixam de ter `description` (§16). A trilha de
        // auditoria mantém a `description`, que é o texto do registro da §10.
        foreach ($DB->get_tables(false) as $nometabela) {
            if (strpos($nometabela, 'local_gestaoacademica') !== 0) {
                continue;
            }
            $tabela = new xmldb_table($nometabela);
            $campo = new xmldb_field('code', XMLDB_TYPE_CHAR, '80');
            if ($dbman->field_exists($tabela, $campo)) {
                // O campo participa de índices (o único `code`, na maioria das
                // tabelas): dropar, renomear e recriar, senão o Moodle recusa a
                // alteração com `ddldependencyerror` (§21).
                $recriar = [];
                foreach ($DB->get_indexes($nometabela) as $nomeindice => $info) {
                    if ($nomeindice === 'primary' || !in_array('code', $info['columns'], true)) {
                        continue;
                    }
                    $recriar[$nomeindice] = $info;
                    $tipoindice = !empty($info['unique']) ? XMLDB_INDEX_UNIQUE : XMLDB_INDEX_NOTUNIQUE;
                    $indice = new xmldb_index($nomeindice, $tipoindice, $info['columns']);
                    if ($dbman->index_exists($tabela, $indice)) {
                        $dbman->drop_index($tabela, $indice);
                    }
                }
                $dbman->rename_field($tabela, $campo, 'title');
                foreach ($recriar as $nomeindice => $info) {
                    $colunas = array_map(static fn(string $coluna): string => $coluna === 'code'
                        ? 'title' : $coluna, $info['columns']);
                    $tipoindice = !empty($info['unique']) ? XMLDB_INDEX_UNIQUE : XMLDB_INDEX_NOTUNIQUE;
                    $indice = new xmldb_index($nomeindice === 'code' ? 'title' : $nomeindice,
                        $tipoindice, $colunas);
                    if (!$dbman->index_exists($tabela, $indice)) {
                        $dbman->add_index($tabela, $indice);
                    }
                }
            }
            $descricao = new xmldb_field('description');
            if ($dbman->field_exists($tabela, $descricao)) {
                $dbman->drop_field($tabela, $descricao);
            }
        }

        upgrade_plugin_savepoint(true, 2026103031, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026103033) {
        // O rótulo do cadastro é o Título: a coluna `name` (que repetia o título ou
        // guardava um segundo nome sem uso) saiu de todas as tabelas de cadastro. As
        // tabelas de EVENTO seguem com `name` (nome do evento/fato) e as de categoria
        // fixa também, porque ali `name` é a categoria, não o rótulo do registro.
        // Os serviços devolvem `name` = `title`, então a UI não muda.
        $tabelas = [
        'local_gestaoacademica_acao',
        'local_gestaoacademica_agenda',
        'local_gestaoacademica_certificacao',
        'local_gestaoacademica_competencia',
        'local_gestaoacademica_contexto_emprego',
        'local_gestaoacademica_curriculo',
        'local_gestaoacademica_curriculo_avaliacao',
        'local_gestaoacademica_curriculo_avaliacao_tipo',
        'local_gestaoacademica_curriculo_modulo_tipo',
        'local_gestaoacademica_curriculo_periodo_tipo',
        'local_gestaoacademica_curso',
        'local_gestaoacademica_curso_tipo',
        'local_gestaoacademica_enquete',
        'local_gestaoacademica_enquete_modalidade',
        'local_gestaoacademica_especialidade',
        'local_gestaoacademica_fluxo_tipo',
        'local_gestaoacademica_funcao_cognitiva',
        'local_gestaoacademica_grupo',
        'local_gestaoacademica_horario_modalidade',
        'local_gestaoacademica_informe_modalidade',
        'local_gestaoacademica_informe_modalidade_texto',
        'local_gestaoacademica_legenda',
        'local_gestaoacademica_metodologia_didatica',
        'local_gestaoacademica_ocupacao',
        'local_gestaoacademica_perfil',
        'local_gestaoacademica_perfil_ocupacional',
        'local_gestaoacademica_projeto_pedagogico',
        'local_gestaoacademica_publicacao_modalidade',
        'local_gestaoacademica_quadro',
        'local_gestaoacademica_setor',
        'local_gestaoacademica_subturma',
        'local_gestaoacademica_turma',
        'local_gestaoacademica_unidade_curricular',
        'local_gestaoacademica_unidade_curricular_elemento',
        'local_gestaoacademica_unidade_curricular_ementa',
        ];
        foreach ($tabelas as $tabela) {
            $table = new xmldb_table($tabela);
            $field = new xmldb_field('name');
            if ($dbman->field_exists($table, $field)) {
                $dbman->drop_field($table, $field);
            }
        }

        upgrade_plugin_savepoint(true, 2026103033, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026103034) {
        // Lista de presença: o tempo limite para montar a lista passou a ser fixo
        // em 20 minutos (listas_presenca::TEMPO_LIMITE). Nenhuma coluna muda — o
        // snapshot continua gravado em `_lista_presenca.tempolimite`.
        upgrade_plugin_savepoint(true, 2026103034, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026103035) {
        // Competências, perfis e funções cognitivas: o seletor de competências do
        // perfil passa a mostrar só o Título (a competência é identificada por ele).
        upgrade_plugin_savepoint(true, 2026103035, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026103036) {
        // Perfil ocupacional: ocupação, competências e certificações aparecem só
        // pelo Título nos seletores da etapa.
        upgrade_plugin_savepoint(true, 2026103036, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026103037) {
        // Contexto ocupacional: ocupações e competências aparecem só pelo Título
        // nos seletores da etapa.
        upgrade_plugin_savepoint(true, 2026103037, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026103038) {
        // Arquivo da unidade didática: o parser reconhece os rótulos do documento
        // padrão e grava os nomes de unidade, ementa e conteúdo como Título.
        upgrade_plugin_savepoint(true, 2026103038, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026103039) {
        // Vínculo do curso: os seis campos de escolha mostram só o Título.
        upgrade_plugin_savepoint(true, 2026103039, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026103040) {
        // Interface: o rótulo do cadastro é Título em todas as telas; os campos e
        // linhas "Nome" que sobreviveram à migração da coluna saíram.
        upgrade_plugin_savepoint(true, 2026103040, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026103041) {
        // Programação: a normalização dos eventos descartava o nome, e a gravação
        // inseria NULL na coluna `name` (erro interno ao salvar).
        upgrade_plugin_savepoint(true, 2026103041, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026103042) {
        // Modalidade de fluxo: a leitura devolve `name` = Título, o que o dropdown
        // das modalidades (enquete, informe, aviso, diário e lista) exibe.
        upgrade_plugin_savepoint(true, 2026103042, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026103043) {
        // Edição de programação: o fim da etapa não lista mais as programações.
        upgrade_plugin_savepoint(true, 2026103043, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026103044) {
        // Lista de presença: a agenda é escolhida no formulário e o calendário só
        // aparece depois dela.
        upgrade_plugin_savepoint(true, 2026103044, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026103045) {
        // Vínculo do currículo: o currículo e a unidade didática aparecem só pelo Título.
        upgrade_plugin_savepoint(true, 2026103045, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026103046) {
        // Listas que repetiam o Título (name = title) no mesmo rótulo.
        upgrade_plugin_savepoint(true, 2026103046, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026103047) {
        // Nova lista de presença com etapa única: a etapa Motivo de ausência saiu
        // (ela só exibia o tempo limite, agora fixo em 20 minutos).
        upgrade_plugin_savepoint(true, 2026103047, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026103048) {
        // Evento da programação: escolhe o projeto pedagógico e, depois, a unidade
        // didática herdada do currículo dele.
        upgrade_plugin_savepoint(true, 2026103048, 'local', 'gestaoacademica');
    }
    if ($oldversion < 2026103070) {
        // Diário de instrução: sai da lista de presença e passa a ter modalidade
        // (`diario`) e tabelas próprias — `_diario`, `_diario_evento` e
        // `_diario_aluno`. Os registros existentes (linhas de lista com
        // `diario = 1`) são migrados, a enquete muda de modalidade e a coluna
        // `diario` sai de `_lista_presenca`.
        $dbman = $DB->get_manager();

        $tabelaDiario = new \xmldb_table('local_gestaoacademica_diario');
        $tabelaDiario->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $tabelaDiario->add_field('enqueteid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaDiario->add_field('tipoid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaDiario->add_field('cursoid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaDiario->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaDiario->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaDiario->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaDiario->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        if (!$dbman->table_exists($tabelaDiario)) {
            $dbman->create_table($tabelaDiario);
        }

        $tabelaEvento = new \xmldb_table('local_gestaoacademica_diario_evento');
        $tabelaEvento->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $tabelaEvento->add_field('diarioid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaEvento->add_field('eventoid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaEvento->add_field('data', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaEvento->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $tabelaEvento->add_field('starttime', XMLDB_TYPE_CHAR, '5', null, XMLDB_NOTNULL, null, null);
        $tabelaEvento->add_field('endtime', XMLDB_TYPE_CHAR, '5', null, XMLDB_NOTNULL, null, null);
        $tabelaEvento->add_field('unidadeids', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $tabelaEvento->add_field('courseids', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $tabelaEvento->add_field('sortorder', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaEvento->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaEvento->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaEvento->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        if (!$dbman->table_exists($tabelaEvento)) {
            $dbman->create_table($tabelaEvento);
        }

        $tabelaAluno = new \xmldb_table('local_gestaoacademica_diario_aluno');
        $tabelaAluno->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $tabelaAluno->add_field('diarioid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaAluno->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaAluno->add_field('observacao', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $tabelaAluno->add_field('fatolegendaids', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $tabelaAluno->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaAluno->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaAluno->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaAluno->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        if (!$dbman->table_exists($tabelaAluno)) {
            $dbman->create_table($tabelaAluno);
        }

        // Migra os diários que viviam como linha de lista de presença.
        $tabelaLista = new \xmldb_table('local_gestaoacademica_lista_presenca');
        $campoDiario = new \xmldb_field('diario', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        if ($dbman->field_exists($tabelaLista, $campoDiario)) {
            $listas = $DB->get_records('local_gestaoacademica_lista_presenca', ['diario' => 1]);
            foreach ($listas as $lista) {
                $diarioid = $DB->insert_record('local_gestaoacademica_diario', (object) [
                    'enqueteid' => (int) $lista->enqueteid,
                    'tipoid' => (int) $lista->tipoid,
                    'cursoid' => (int) $lista->cursoid,
                    'timecreated' => (int) $lista->timecreated,
                    'timemodified' => (int) $lista->timemodified,
                    'usermodified' => (int) $lista->usermodified,
                ]);
                foreach ($DB->get_records('local_gestaoacademica_lista_presenca_evento',
                        ['listaid' => (int) $lista->id]) as $evento) {
                    $DB->insert_record('local_gestaoacademica_diario_evento', (object) [
                        'diarioid' => $diarioid,
                        'eventoid' => (int) $evento->eventoid,
                        'data' => (int) $evento->data,
                        'name' => (string) $evento->name,
                        'starttime' => (string) $evento->starttime,
                        'endtime' => (string) $evento->endtime,
                        'unidadeids' => (string) $evento->unidadeids,
                        'courseids' => (string) $evento->courseids,
                        'sortorder' => (int) $evento->sortorder,
                        'timecreated' => (int) $evento->timecreated,
                        'timemodified' => (int) $evento->timemodified,
                    ]);
                }
                foreach ($DB->get_records('local_gestaoacademica_lista_presenca_aluno',
                        ['listaid' => (int) $lista->id]) as $aluno) {
                    $DB->insert_record('local_gestaoacademica_diario_aluno', (object) [
                        'diarioid' => $diarioid,
                        'userid' => (int) $aluno->userid,
                        'observacao' => (string) ($aluno->observacao ?? ''),
                        'fatolegendaids' => (string) ($aluno->fatolegendaids ?? '[]'),
                        'timecreated' => (int) $aluno->timecreated,
                        'timemodified' => (int) $aluno->timemodified,
                        'usermodified' => (int) $aluno->usermodified,
                    ]);
                }
                // Os fatos apontavam para a linha da lista: passam a apontar para
                // a linha do diário.
                $DB->set_field('local_gestaoacademica_diario_fato', 'listaid', $diarioid,
                    ['listaid' => (int) $lista->id]);
                $DB->set_field('local_gestaoacademica_enquete', 'modalidade', 'diario',
                    ['id' => (int) $lista->enqueteid]);
                $DB->delete_records('local_gestaoacademica_lista_presenca_aluno', ['listaid' => (int) $lista->id]);
                $DB->delete_records('local_gestaoacademica_lista_presenca_evento', ['listaid' => (int) $lista->id]);
                $DB->delete_records('local_gestaoacademica_lista_presenca', ['id' => (int) $lista->id]);
            }
            $dbman->drop_field($tabelaLista, $campoDiario);
        }

        // `_diario_fato.listaid` passa a ser `diarioid` (id do diário).
        $tabelaFato = new \xmldb_table('local_gestaoacademica_diario_fato');
        if ($dbman->table_exists($tabelaFato)) {
            $indiceAntigo = new \xmldb_index('listaid', XMLDB_INDEX_NOTUNIQUE, ['listaid']);
            if ($dbman->index_exists($tabelaFato, $indiceAntigo)) {
                $dbman->drop_index($tabelaFato, $indiceAntigo);
            }
            $campoLista = new \xmldb_field('listaid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            if ($dbman->field_exists($tabelaFato, $campoLista)) {
                $dbman->rename_field($tabelaFato, $campoLista, 'diarioid');
            }
            $indiceNovo = new \xmldb_index('diarioid', XMLDB_INDEX_NOTUNIQUE, ['diarioid']);
            if (!$dbman->index_exists($tabelaFato, $indiceNovo)) {
                $dbman->add_index($tabelaFato, $indiceNovo);
            }
        }

        upgrade_plugin_savepoint(true, 2026103070, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026103092) {
        // Diário de instrução: conteúdos curriculares das unidades didáticas dos
        // eventos escolhidos (JSON de ids, snapshot do que foi registrado).
        $tabelaDiarioConteudo = new \xmldb_table('local_gestaoacademica_diario');
        $campoConteudos = new \xmldb_field('conteudoids', XMLDB_TYPE_TEXT, null, null, null, null, null, 'cursoid');
        if (!$dbman->field_exists($tabelaDiarioConteudo, $campoConteudos)) {
            $dbman->add_field($tabelaDiarioConteudo, $campoConteudos);
        }
        upgrade_plugin_savepoint(true, 2026103092, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026103094) {
        // Diário de instrução: metodologias didáticas usadas na aula (JSON de ids).
        $tabelaDiarioMetodologia = new \xmldb_table('local_gestaoacademica_diario');
        $campoMetodologias = new \xmldb_field('metodologiaids', XMLDB_TYPE_TEXT, null, null, null, null, null, 'conteudoids');
        if (!$dbman->field_exists($tabelaDiarioMetodologia, $campoMetodologias)) {
            $dbman->add_field($tabelaDiarioMetodologia, $campoMetodologias);
        }
        upgrade_plugin_savepoint(true, 2026103094, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026103095) {
        // Diário de instrução: ementas das unidades didáticas (obrigatórias no envio).
        $tabelaDiarioEmenta = new \xmldb_table('local_gestaoacademica_diario');
        $campoEmentas = new \xmldb_field('ementaids', XMLDB_TYPE_TEXT, null, null, null, null, null, 'cursoid');
        if (!$dbman->field_exists($tabelaDiarioEmenta, $campoEmentas)) {
            $dbman->add_field($tabelaDiarioEmenta, $campoEmentas);
        }
        upgrade_plugin_savepoint(true, 2026103095, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110108) {
        // Designação: cadastro próprio da designação docente (usuário, unidades
        // didáticas e vigência). É este cadastro que habilita os eventos da lista
        // de presença e do diário, no lugar do aviso de designação docente.
        $tabelaDocencia = new \xmldb_table('local_gestaoacademica_docencia');
        $tabelaDocencia->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $tabelaDocencia->add_field('title', XMLDB_TYPE_CHAR, '80', null, XMLDB_NOTNULL, null, null);
        $tabelaDocencia->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaDocencia->add_field('unidadeids', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $tabelaDocencia->add_field('datainicio', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaDocencia->add_field('datafim', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaDocencia->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaDocencia->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaDocencia->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaDocencia->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $tabelaDocencia->add_index('title', XMLDB_INDEX_UNIQUE, ['title']);
        $tabelaDocencia->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
        $tabelaDocencia->add_index('usermodified', XMLDB_INDEX_NOTUNIQUE, ['usermodified']);
        if (!$dbman->table_exists($tabelaDocencia)) {
            $dbman->create_table($tabelaDocencia);
        }

        upgrade_plugin_savepoint(true, 2026110108, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110109) {
        // Informe: as informações acrescentadas durante a análise, trocadas entre o
        // analista e quem encaminhou o informe (§11). O informe continua na caixa de
        // entrada do analista; as informações entram no conteúdo dele.
        $tabelaReenvio = new \xmldb_table('local_gestaoacademica_informe_reenvio');
        $tabelaReenvio->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $tabelaReenvio->add_field('informeid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $tabelaReenvio->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaReenvio->add_field('destinatarioid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaReenvio->add_field('title', XMLDB_TYPE_CHAR, '80', null, XMLDB_NOTNULL, null, null);
        $tabelaReenvio->add_field('texto', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $tabelaReenvio->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaReenvio->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaReenvio->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaReenvio->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $tabelaReenvio->add_index('informeid', XMLDB_INDEX_NOTUNIQUE, ['informeid']);
        if (!$dbman->table_exists($tabelaReenvio)) {
            $dbman->create_table($tabelaReenvio);
        }

        upgrade_plugin_savepoint(true, 2026110109, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110111) {
        // Leitura das informações acrescentadas ao informe: abrir o diálogo ou os
        // detalhes marca até qual informação o usuário já leu, e o selo de
        // novidade da Caixa some depois disso (§11).
        $tabelaReenvioVisto = new \xmldb_table('local_gestaoacademica_informe_reenvio_visto');
        $tabelaReenvioVisto->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $tabelaReenvioVisto->add_field('informeid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $tabelaReenvioVisto->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaReenvioVisto->add_field('ultimoreenvioid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaReenvioVisto->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaReenvioVisto->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaReenvioVisto->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaReenvioVisto->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $tabelaReenvioVisto->add_index('informe_usuario', XMLDB_INDEX_UNIQUE, ['informeid', 'userid']);
        $tabelaReenvioVisto->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
        if (!$dbman->table_exists($tabelaReenvioVisto)) {
            $dbman->create_table($tabelaReenvioVisto);
        }

        upgrade_plugin_savepoint(true, 2026110111, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110119) {
        // Ocupação: as certificações e os perfis por competências dela, em JSON
        // (snapshot das escolhas do multiselect, como as competências do perfil
        // ocupacional). Campos anuláveis: as ocupações existentes ficam sem lista.
        $tabelaOcupacaoRelacoes = new \xmldb_table('local_gestaoacademica_ocupacao');
        $camposOcupacao = [
            'certificacaoids' => ['sigla', 'JSON: ids de certificações da ocupação (snapshot)'],
            'perfilids' => ['certificacaoids', 'JSON: ids de perfis por competências da ocupação (snapshot)'],
        ];
        foreach ($camposOcupacao as $nomeCampo => [$anterior, $comentario]) {
            $campo = new \xmldb_field($nomeCampo, XMLDB_TYPE_TEXT, null, null, null, null, null, $anterior);
            $campo->setComment($comentario);
            if (!$dbman->field_exists($tabelaOcupacaoRelacoes, $campo)) {
                $dbman->add_field($tabelaOcupacaoRelacoes, $campo);
            }
        }

        upgrade_plugin_savepoint(true, 2026110119, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110120) {
        // O perfil ocupacional saiu do plugin: a ocupação passou a reunir as
        // certificações e os perfis por competências dela (§16), então a tabela não
        // tem mais uso.
        $tabelaPerfilOcupacionalRemovida = new \xmldb_table('local_gestaoacademica_perfil_ocupacional');
        if ($dbman->table_exists($tabelaPerfilOcupacionalRemovida)) {
            $dbman->drop_table($tabelaPerfilOcupacionalRemovida);
        }

        upgrade_plugin_savepoint(true, 2026110120, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110121) {
        // Atividades especializadas: a seleção passa a declarar a área a que
        // atende (neuroaprendizagem, psicopedagogia ou coordenação pedagógica). As
        // seleções existentes ficam na área padrão.
        $tabelaNeuroArea = new \xmldb_table('local_gestaoacademica_neuro_atividade');
        $campoArea = new \xmldb_field('area', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL,
            null, 'neuroaprendizagem', 'courseid');
        $campoArea->setComment('Área das atividades: neuroaprendizagem, psicopedagogia ou coordenação pedagógica');
        if (!$dbman->field_exists($tabelaNeuroArea, $campoArea)) {
            $dbman->add_field($tabelaNeuroArea, $campoArea);
        }

        upgrade_plugin_savepoint(true, 2026110121, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110123) {
        // Vínculo do currículo: o campo (profissional, militar ou geral) entra logo
        // depois da carga horária; os vínculos existentes ficam no campo geral.
        $tabelaCampoVinculo = new \xmldb_table('local_gestaoacademica_curriculo_vinculo');
        $campoVinculo = new \xmldb_field('campo', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL,
            null, 'geral', 'cargahoraria');
        $campoVinculo->setComment('Campo do vínculo: profissional, militar ou geral');
        if (!$dbman->field_exists($tabelaCampoVinculo, $campoVinculo)) {
            $dbman->add_field($tabelaCampoVinculo, $campoVinculo);
        }

        upgrade_plugin_savepoint(true, 2026110123, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110124) {
        // Avisos: a marca de aviso novo por usuário. O post entregue no Avisos entra
        // como novo até o usuário abrir o card na Caixa (mesma ideia do
        // `informe_reenvio_visto`).
        $tabelaAvisoVisto = new \xmldb_table('local_gestaoacademica_aviso_visto');
        $tabelaAvisoVisto->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $tabelaAvisoVisto->add_field('postid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaAvisoVisto->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaAvisoVisto->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaAvisoVisto->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $tabelaAvisoVisto->add_index('post_usuario', XMLDB_INDEX_UNIQUE, ['postid', 'userid']);
        $tabelaAvisoVisto->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
        if (!$dbman->table_exists($tabelaAvisoVisto)) {
            $dbman->create_table($tabelaAvisoVisto);
        }

        upgrade_plugin_savepoint(true, 2026110124, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110136) {
        // Aviso: a visibilidade no Avisos da Caixa passa a ser escolhida no envio
        // (todos, comum, gestor ou docente). Os posts existentes ficam visíveis a
        // todos, como eram antes do seletor.
        $tabelaPostPerfil = new \xmldb_table('local_gestaoacademica_publicacao_post');
        $campoPerfil = new \xmldb_field('perfil', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL,
            null, 'todos', 'valores');
        $campoPerfil->setComment('Perfil que vê o aviso no Avisos: todos, comum, gestor ou docente');
        if (!$dbman->field_exists($tabelaPostPerfil, $campoPerfil)) {
            $dbman->add_field($tabelaPostPerfil, $campoPerfil);
        }

        upgrade_plugin_savepoint(true, 2026110136, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110137) {
        // Aviso: a visibilidade passa a aceitar mais de um perfil, em JSON. Os
        // posts com perfil único (`todos` ou um perfil) são convertidos; lista
        // vazia continua significando todos os perfis.
        $tabelaPerfisPost = new \xmldb_table('local_gestaoacademica_publicacao_post');
        $campoPerfis = new \xmldb_field('perfis', XMLDB_TYPE_TEXT, null, null, null, null, null, 'valores');
        $campoPerfis->setComment('JSON: perfis que veem o aviso no Avisos (comum, gestor, docente); vazio = todos');
        if (!$dbman->field_exists($tabelaPerfisPost, $campoPerfis)) {
            $dbman->add_field($tabelaPerfisPost, $campoPerfis);
        }
        $campoPerfil = new \xmldb_field('perfil', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'todos');
        if ($dbman->field_exists($tabelaPerfisPost, $campoPerfil)) {
            $postsPerfil = $DB->get_records('local_gestaoacademica_publicacao_post', null, '', 'id, perfil');
            foreach ($postsPerfil as $postPerfil) {
                $perfil = (string) $postPerfil->perfil;
                $lista = in_array($perfil, ['comum', 'gestor', 'docente'], true) ? [$perfil] : [];
                $DB->update_record('local_gestaoacademica_publicacao_post', (object) [
                    'id' => (int) $postPerfil->id,
                    'perfis' => json_encode($lista, JSON_UNESCAPED_UNICODE),
                ]);
            }
            $dbman->drop_field($tabelaPerfisPost, $campoPerfil);
        }

        upgrade_plugin_savepoint(true, 2026110137, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110138) {
        // Designação: além das unidades didáticas, o cadastro passa a escolher
        // as ocupações e os setores do docente, em JSON, como os demais
        // multiselects. Os registros existentes ficam sem as duas listas até
        // serem editados (as colunas são opcionais).
        $tabelaDesignacao = new \xmldb_table('local_gestaoacademica_docencia');
        foreach (['ocupacaoids', 'setorids'] as $campoDesignacao) {
            $campo = new \xmldb_field($campoDesignacao, XMLDB_TYPE_TEXT, null, null, null, null, null, 'unidadeids');
            if (!$dbman->field_exists($tabelaDesignacao, $campo)) {
                $dbman->add_field($tabelaDesignacao, $campo);
            }
        }

        upgrade_plugin_savepoint(true, 2026110138, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110145) {
        // Autorizações: matriz dos botões do plugin liberados por perfil
        // (gestor, docente, técnico acadêmico e comum), uma linha por perfil com
        // as chaves em JSON. Perfil sem linha continua vendo todos os botões.
        $tabelaAutorizacao = new \xmldb_table('local_gestaoacademica_autorizacao');
        $tabelaAutorizacao->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $tabelaAutorizacao->add_field('perfil', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
        $tabelaAutorizacao->add_field('botoes', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $tabelaAutorizacao->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaAutorizacao->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaAutorizacao->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $tabelaAutorizacao->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $tabelaAutorizacao->add_index('perfil', XMLDB_INDEX_UNIQUE, ['perfil']);
        if (!$dbman->table_exists($tabelaAutorizacao)) {
            $dbman->create_table($tabelaAutorizacao);
        }

        upgrade_plugin_savepoint(true, 2026110145, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110146) {
        // Autorizações passam a governar a sidebar do Relatório e os botões da
        // Caixa: o catálogo ganhou os grupos `rel_*` e `cx_*`, sem mudança de
        // schema. Sem linha gravada, todo perfil continua vendo tudo.
        upgrade_plugin_savepoint(true, 2026110146, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110147) {
        // Autorizações: o perfil gestor sai da matriz (administrador e gerente
        // sempre veem todo o plugin). A linha gravada por ele, de uma
        // configuração anterior, deixa de valer.
        $DB->delete_records('local_gestaoacademica_autorizacao', ['perfil' => 'gestor']);

        upgrade_plugin_savepoint(true, 2026110147, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110148) {
        // Autorizações passam a valer também nos perfis restritos: a sidebar do
        // Relatório é uma só, filtrada pela matriz, e o padrão de cada perfil
        // reproduz o que o plugin mostrava antes (docente e comum). Sem mudança
        // de schema e sem linha a migrar.
        upgrade_plugin_savepoint(true, 2026110148, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110149) {
        // Autorizações: a matriz passa a autorizar também a leitura da API dos
        // relatórios (`autorizacoes::OPERACOES`), para o item liberado na sidebar
        // carregar em perfis sem `view`. Sem schema novo.
        upgrade_plugin_savepoint(true, 2026110149, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110150) {
        // Diário de instrução: Título automático no mesmo formato da lista de
        // presença, com o projeto vindo do curso dos eventos. Sem schema novo.
        upgrade_plugin_savepoint(true, 2026110150, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110151) {
        // Designação: unidades didáticas opcionais no cadastro e no CSV. Sem schema novo.
        upgrade_plugin_savepoint(true, 2026110151, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110152) {
        // Designação: perfil de acesso pela vigência (com ou sem unidade) e
        // contagem de unidades em vigor na lista e no CSV. Sem schema novo.
        upgrade_plugin_savepoint(true, 2026110152, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110153) {
        // Autorizações: perfis acumulados por usuário (união das chaves) e home
        // mostrando todos os perfis designados. Sem schema novo.
        upgrade_plugin_savepoint(true, 2026110153, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110154) {
        // Card do perfil de acesso também na Caixa e no Relatório. Sem schema novo.
        upgrade_plugin_savepoint(true, 2026110154, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110155) {
        // Perfis de acesso pela ocupação da designação vigente (Docente e Técnico
        // acadêmico), com perfis acumulados. Sem schema novo.
        upgrade_plugin_savepoint(true, 2026110155, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110156) {
        // Perfil comum para quem não tem designação vigente. Sem schema novo.
        upgrade_plugin_savepoint(true, 2026110156, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110157) {
        // Correção: a ocupação é identificada pela coluna `title` (a tabela não
        // tem `name`/`code`). Sem schema novo.
        upgrade_plugin_savepoint(true, 2026110157, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110158) {
        // Perfil comum para quem está cadastrado em alguma turma. Sem schema novo.
        upgrade_plugin_savepoint(true, 2026110158, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110159) {
        // Home da Gestão seguindo a matriz de Autorizações também sem `view`
        // (técnico acadêmico vê os atalhos liberados). Sem schema novo.
        upgrade_plugin_savepoint(true, 2026110159, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110160) {
        // Serviços da home (Informe, Aviso, Enquete, Programação, Lista e Diário)
        // pela matriz também na gestão restrita. Sem schema novo.
        upgrade_plugin_savepoint(true, 2026110160, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110163) {
        // TRI: medida repetida. `_tri_pessoa` guarda a foto da calibração (uma
        // linha por estudante/questionário); `_tri_medida` guarda o θ de **cada**
        // tentativa concluída, estimado com b fixo, para a trajetória do painel
        // cognitivo. O índice único é a regra de unicidade de verdade: uma
        // medida por tentativa/modelo, sem depender da checagem em PHP.
        $tabela = new xmldb_table('local_gestaoacademica_tri_medida');
        if (!$dbman->table_exists($tabela)) {
            $tabela->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $tabela->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('quizid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('attemptid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('modelo', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'rasch');
            $tabela->add_field('theta', XMLDB_TYPE_NUMBER, '10,4', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('erropadrao', XMLDB_TYPE_NUMBER, '10,4', null, null, null, null);
            $tabela->add_field('nitens', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('acertos', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('timeconcluida', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('calibradoem', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $tabela->add_index('tentativa_modelo', XMLDB_INDEX_UNIQUE, ['attemptid', 'modelo']);
            $tabela->add_index('usuario_ocasiao', XMLDB_INDEX_NOTUNIQUE, ['userid', 'timeconcluida']);
            $tabela->add_index('quizid', XMLDB_INDEX_NOTUNIQUE, ['quizid']);
            $tabela->add_index('usermodified', XMLDB_INDEX_NOTUNIQUE, ['usermodified']);
            $dbman->create_table($tabela);
        }

        upgrade_plugin_savepoint(true, 2026110163, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110168) {
        // Programação: o evento passa a guardar o projeto pedagógico e as subturmas
        // herdadas dele que valem naquele encontro. A **turma** não é gravada: ela
        // vem do vínculo do curso pelo projeto, e guardar de novo criaria uma
        // segunda fonte de verdade — o evento só decide quais subturmas da turma
        // continuam valendo.
        $tabela = new xmldb_table('local_gestaoacademica_programacao_evento');
        $projeto = new xmldb_field('projetoid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'unidadeids');
        if (!$dbman->field_exists($tabela, $projeto)) {
            $dbman->add_field($tabela, $projeto);
        }
        $subturmas = new xmldb_field('subturmaids', XMLDB_TYPE_TEXT, null, null, null, null, null, 'projetoid');
        if (!$dbman->field_exists($tabela, $subturmas)) {
            $dbman->add_field($tabela, $subturmas);
        }

        upgrade_plugin_savepoint(true, 2026110168, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110169) {
        // Lista de presença: a assinatura passa a ser do **docente designado** da
        // unidade didática, com a possibilidade de declarar acesso irregular (fora
        // da janela de 20 minutos) e de marcar o docente como ausente — nesse caso
        // a lista vai direto para a primeira tarefa do fluxo. Fica registrado também
        // o usuário que primeiro encaminhou a lista.
        $tabela = new xmldb_table('local_gestaoacademica_lista_presenca');
        $campos = [
            new xmldb_field('acessoirregular', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'cursoid'),
            new xmldb_field('docenteid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'acessoirregular'),
            new xmldb_field('docenteausente', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'docenteid'),
            new xmldb_field('encaminhadorid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'docenteausente'),
        ];
        foreach ($campos as $campo) {
            if (!$dbman->field_exists($tabela, $campo)) {
                $dbman->add_field($tabela, $campo);
            }
        }
        $indice = new xmldb_index('docenteid', XMLDB_INDEX_NOTUNIQUE, ['docenteid']);
        if (!$dbman->index_exists($tabela, $indice)) {
            $dbman->add_index($tabela, $indice);
        }
        $indice = new xmldb_index('encaminhadorid', XMLDB_INDEX_NOTUNIQUE, ['encaminhadorid']);
        if (!$dbman->index_exists($tabela, $indice)) {
            $dbman->add_index($tabela, $indice);
        }

        upgrade_plugin_savepoint(true, 2026110169, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110170) {
        // Unidade didática: a etapa ganha a **sigla** (opcional, até 8 caracteres) e
        // o fluxo fica com a etapa única Unidade — a Ementa e o Conteúdo curricular
        // saíram da UI (continuam como entidades do Design e do CSV).
        $tabela = new xmldb_table('local_gestaoacademica_unidade_curricular');
        $campo = new xmldb_field('sigla', XMLDB_TYPE_CHAR, '8', null, null, null, null, 'tipoid');
        if (!$dbman->field_exists($tabela, $campo)) {
            $dbman->add_field($tabela, $campo);
        }

        upgrade_plugin_savepoint(true, 2026110170, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110312) {
        // Parecer cognitivo orientado por evidência: o sistema guarda o indício e o
        // snapshot dos números que o professor viu; o texto é sempre dele. A tabela
        // de revisões guarda a versão anterior quando um parecer publicado é
        // editado (a revisão também leva `userid` para a exclusão por usuário).
        $tabela = new xmldb_table('local_gestaoacademica_cognitivo_parecer');
        if (!$dbman->table_exists($tabela)) {
            $tabela->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $tabela->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('funcaoid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('tipoindicio', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'sem-indicio');
            $tabela->add_field('marcador', XMLDB_TYPE_CHAR, '80', null, XMLDB_NOTNULL, null, '');
            $tabela->add_field('interpretacao', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
            $tabela->add_field('encaminhamentos', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $tabela->add_field('encaminhamentooutro', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, '');
            $tabela->add_field('evidencias', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $tabela->add_field('janeladias', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '1');
            $tabela->add_field('periodoinicio', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('periodofim', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('status', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'rascunho');
            $tabela->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $tabela->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $tabela->add_index('userid_funcao', XMLDB_INDEX_NOTUNIQUE, ['userid', 'funcaoid']);
            $tabela->add_index('usermodified', XMLDB_INDEX_NOTUNIQUE, ['usermodified']);
            $tabela->add_index('status_time', XMLDB_INDEX_NOTUNIQUE, ['status', 'timemodified']);
            $tabela->add_index('tipoindicio', XMLDB_INDEX_NOTUNIQUE, ['tipoindicio']);
            $dbman->create_table($tabela);
        }

        $revisoes = new xmldb_table('local_gestaoacademica_cognitivo_parecer_rev');
        if (!$dbman->table_exists($revisoes)) {
            $revisoes->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $revisoes->add_field('parecerid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $revisoes->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $revisoes->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $revisoes->add_field('interpretacao', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
            $revisoes->add_field('encaminhamentos', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $revisoes->add_field('encaminhamentooutro', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, '');
            $revisoes->add_field('evidencias', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $revisoes->add_field('tipoindicio', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'sem-indicio');
            $revisoes->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $revisoes->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $revisoes->add_index('parecerid', XMLDB_INDEX_NOTUNIQUE, ['parecerid']);
            $revisoes->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
            $dbman->create_table($revisoes);
        }

        upgrade_plugin_savepoint(true, 2026110312, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110313) {
        // Tela: o modal de seleção de evento da lista de presença ganhou o acesso
        // irregular, o selo de turma do usuário nas unidades e a contagem de listas
        // por evento; o card Avisos da Caixa virou acordeão. Sem mudança de schema.
        upgrade_plugin_savepoint(true, 2026110313, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110314) {
        // Caixa: o arquivamento gravava o **arquivador** em `_enquete.usermodified`,
        // coluna de quem encaminhou. O criador perdia o card de acompanhamento na
        // entrada (antes do arquivamento) e na saída (depois), e o detalhe passava a
        // mostrar o arquivador como origem (§11). A gravação nova não mexe mais na
        // coluna; aqui o valor antigo é restaurado. A lista de presença guarda o
        // encaminhador em `_lista_presenca.encaminhadorid`, então é recuperável.
        $sql = "SELECT e.id, l.encaminhadorid
                  FROM {local_gestaoacademica_enquete} e
                  JOIN {local_gestaoacademica_lista_presenca} l ON l.enqueteid = e.id
                 WHERE l.encaminhadorid > 0
                   AND e.usermodified <> l.encaminhadorid";
        foreach ($DB->get_records_sql($sql) as $registro) {
            $DB->set_field('local_gestaoacademica_enquete', 'usermodified', (int) $registro->encaminhadorid,
                ['id' => (int) $registro->id]);
        }
        upgrade_plugin_savepoint(true, 2026110314, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110315) {
        // Perfil cognitivo: a leitura por conteúdo curricular saiu
        // do serviço `neuro` e da tela (a leitura por conteúdo é do Relatório de
        // questionários). Só o payload mudou; sem mudança de schema.
        upgrade_plugin_savepoint(true, 2026110315, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110316) {
        // Relatório: a Análise de itens (TRI) deixou de ser seção da sidebar e
        // passou a ser um bloco do Perfil cognitivo. Só a tela e a
        // matriz de autorizações mudaram; sem mudança de schema.
        upgrade_plugin_savepoint(true, 2026110316, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110317) {
        // Lista de presença: a opção "Presença de turma" no modal do dia libera
        // os eventos das unidades da turma do usuário (vínculo do curso), sem
        // exigir a subturma do evento. Relatório: a gestão inclui o
        // administrador do site, que calibra a TRI. Sem mudança de schema.
        upgrade_plugin_savepoint(true, 2026110317, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110318) {
        // Caixa: o card de acompanhamento do envio fica sempre na saída, sem
        // esperar o arquivamento do registro. Acesso do informe: o seletor da
        // modalidade mostra um único Título. Só consulta e tela; sem schema.
        upgrade_plugin_savepoint(true, 2026110318, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110319) {
        // Acesso do informe: a prévia do fluxo usa só o Título da modalidade de
        // fluxo e o bloco dos campos não repete o Título da modalidade escolhida.
        // Só tela; sem mudança de schema.
        upgrade_plugin_savepoint(true, 2026110319, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110320) {
        // Informe: o bloco dos campos também deixa de repetir o Título da
        // modalidade escolhida (que já está no seletor). Só tela; sem schema.
        upgrade_plugin_savepoint(true, 2026110320, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110321) {
        // Caixa: a tarefa da entrada não suprime o card de acompanhamento de quem
        // encaminhou — o criador da lista de presença que também é o docente
        // responsável continua acompanhando o registro na saída. Só consulta;
        // sem mudança de schema.
        upgrade_plugin_savepoint(true, 2026110321, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110322) {
        // Caixa: o card da saída do próprio encaminhador traz o selo Acompanhamento
        // mesmo quando também mostra Respondida/Tarefa concluída, para o
        // acompanhamento aparecer sempre na saída sem duplicar o registro.
        // Só consulta e tela; sem mudança de schema.
        upgrade_plugin_savepoint(true, 2026110322, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110323) {
        // Relatório: o Relatório de questionários virou o bloco Questionários do
        // Diagnóstico discente e a chave rel_questionarios saiu da matriz. Só
        // tela e autorização de leitura; sem mudança de schema.
        upgrade_plugin_savepoint(true, 2026110323, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110324) {
        // Gestão: os atalhos Ementa e Conteúdo curricular voltam ao grupo
        // Currículo, abrindo o fluxo de unidades na etapa única do cadastro.
        // Só tela; sem mudança de schema.
        upgrade_plugin_savepoint(true, 2026110324, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110325) {
        // Análise de informe: o modal mostra quem encaminhou o informe, lido do
        // criador (`_enquete.usermodified`). Só tela; sem mudança de schema.
        upgrade_plugin_savepoint(true, 2026110325, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110326) {
        // Análise: a data do encaminhamento acompanha o remetente em informe,
        // lista de presença e diário, e o aviso passa a mostrar o remetente.
        // Só tela; sem mudança de schema.
        upgrade_plugin_savepoint(true, 2026110326, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110327) {
        // Histórico acadêmico discente: os conteúdos aparecem agrupados pela ementa
        // da unidade, a ementa ganhou situação acadêmica própria (`tiporef =
        // ementa`) e a tela troca a situação dos conteúdos selecionados em lote.
        // Só leitura/gravação na `_historico_status` existente; sem schema.
        upgrade_plugin_savepoint(true, 2026110327, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110328) {
        // Perfil cognitivo: o painel "Análise de itens (TRI)"
        // (PainelTri) saiu da tela. A TRI continua sendo o motor Rasch do
        // relatório, pelo serviço `tri`; sem mudança de schema.
        upgrade_plugin_savepoint(true, 2026110328, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110413) {
        // Modalidade de enquete: o dropdown de unidades didáticas grava a relação
        // em `unidadeids` (JSON), como as demais listas do plugin.
        $tabela = new xmldb_table('local_gestaoacademica_enquete_modalidade');
        if ($dbman->table_exists($tabela) && !$dbman->field_exists($tabela, 'unidadeids')) {
            $dbman->add_field($tabela, new xmldb_field('unidadeids', XMLDB_TYPE_TEXT, null,
                null, null, null, null, 'perguntas'));
        }
        upgrade_plugin_savepoint(true, 2026110413, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110418) {
        // Enquete: a unidade didática sai da modalidade (onde era uma lista) e
        // passa para a enquete, como escolha única e opcional. A enquete leva
        // `unidadeid` (0 = sem unidade) e a coluna da modalidade é descartada
        // depois de copiar a primeira unidade gravada para as enquetes antigas.
        $enquete = new xmldb_table('local_gestaoacademica_enquete');
        $campo = new xmldb_field('unidadeid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'datafim');
        if ($dbman->table_exists($enquete) && !$dbman->field_exists($enquete, $campo)) {
            $dbman->add_field($enquete, $campo);
        }
        $modalidade = new xmldb_table('local_gestaoacademica_enquete_modalidade');
        $unidades = new xmldb_field('unidadeids', XMLDB_TYPE_TEXT, null, null, null, null, null, 'perguntas');
        if ($dbman->table_exists($modalidade) && $dbman->field_exists($modalidade, $unidades)) {
            $sql = "SELECT e.id, m.unidadeids
                      FROM {local_gestaoacademica_enquete} e
                      JOIN {local_gestaoacademica_enquete_modalidade} m ON m.id = e.modalidadeid
                     WHERE e.unidadeid = 0 AND m.unidadeids IS NOT NULL AND m.unidadeids <> ''";
            foreach ($DB->get_records_sql($sql) as $registro) {
                $ids = json_decode((string) $registro->unidadeids, true);
                $primeiro = is_array($ids) && $ids ? (int) reset($ids) : 0;
                if ($primeiro > 0) {
                    $DB->set_field('local_gestaoacademica_enquete', 'unidadeid', $primeiro, ['id' => $registro->id]);
                }
            }
            $dbman->drop_field($modalidade, $unidades);
        }
        upgrade_plugin_savepoint(true, 2026110418, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110423) {
        // Projeto pedagógico: a regra de frequência em instruções (percentual de
        // referência das unidades didáticas) é o que dispara o alerta de
        // ausências por discente no card Alertas da Caixa. 0 = sem regra.
        $tabela = new xmldb_table('local_gestaoacademica_projeto_pedagogico');
        $campo = new xmldb_field('frequencia', XMLDB_TYPE_INTEGER, '3', null, XMLDB_NOTNULL, null, '0', 'sigla');
        if ($dbman->table_exists($tabela) && !$dbman->field_exists($tabela, $campo)) {
            $dbman->add_field($tabela, $campo);
        }
        upgrade_plugin_savepoint(true, 2026110423, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110427) {
        // O classificador de itens avaliativos deixou de relacionar a questão com
        // conteúdos curriculares: a relação (tiporelacao = 'conteudo') sai da
        // tabela, que segue guardando só as funções cognitivas.
        $tabela = new xmldb_table('local_gestaoacademica_classificador_relacao');
        if ($dbman->table_exists($tabela)) {
            // GA-07: as linhas saem depois de arquivadas (§16). O classificador só
            // lê `funcao`, então uma falha no arquivo mantém as linhas sem afetar
            // as telas.
            $relacoesConteudo = array_values($DB->get_records('local_gestaoacademica_classificador_relacao',
                ['tiporelacao' => 'conteudo']));
            $arquivado = true;
            if ($relacoesConteudo) {
                try {
                    $arquivoRelacoes = \local_gestaoacademica\local\arquivo_migracao::arquivar('2026110427',
                        'classificador_relacao_conteudo', $relacoesConteudo, [
                            'motivo' => 'Relações questão → conteúdo curricular retiradas do classificador.',
                        ]);
                    mtrace('    Relações questão → conteúdo arquivadas: ' . count($relacoesConteudo)
                        . ' em ' . \local_gestaoacademica\local\arquivo_migracao::caminho_relativo($arquivoRelacoes));
                } catch (\Throwable $e) {
                    $arquivado = false;
                    mtrace('    AVISO: não foi possível arquivar as relações questão → conteúdo: '
                        . $e->getMessage() . ' As linhas foram mantidas.');
                }
            }
            if ($arquivado) {
                $DB->delete_records('local_gestaoacademica_classificador_relacao', ['tiporelacao' => 'conteudo']);
            }
        }
        upgrade_plugin_savepoint(true, 2026110427, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026110445) {
        // GA-09: a trilha de auditoria ganha a coluna `versao`, que diz como o hash
        // de cada linha foi calculado. As linhas antigas ficam na versão 1 (a
        // descrição não entrava no hash e recalcular apagaria essa evidência); as
        // novas nascem na 2, com a descrição na cadeia, ou na 3, com HMAC quando o
        // site define `$CFG->local_gestaoacademica_auditoria_secret`.
        //
        // A `description` estava no install.xml desde o começo, mas não chegou ao
        // banco nas instalações antigas: o insert descartava a coluna inexistente e
        // a descrição nunca era gravada. Sem ela a cadeia não tem o que conferir.
        $tabelaAuditoria = new \xmldb_table('local_gestaoacademica_auditoria');
        if ($dbman->table_exists($tabelaAuditoria)) {
            $campoDescricao = new \xmldb_field('description', XMLDB_TYPE_TEXT, null, null,
                null, null, null, 'itemid');
            if (!$dbman->field_exists($tabelaAuditoria, $campoDescricao)) {
                $dbman->add_field($tabelaAuditoria, $campoDescricao);
                mtrace('    Trilha de auditoria: coluna description criada.');
            }
            $campoVersao = new \xmldb_field('versao', XMLDB_TYPE_INTEGER, '4', null,
                XMLDB_NOTNULL, null, '1', 'timecreated');
            if (!$dbman->field_exists($tabelaAuditoria, $campoVersao)) {
                $dbman->add_field($tabelaAuditoria, $campoVersao);
                mtrace('    Trilha de auditoria: coluna versao criada (linhas existentes na versão 1).');
            }
        }
        upgrade_plugin_savepoint(true, 2026110445, 'local', 'gestaoacademica');
    }

    return true;
}
