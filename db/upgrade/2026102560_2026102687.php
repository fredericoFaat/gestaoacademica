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
 * Passos de upgrade do plugin gestaoacademica — versões 2026102560 a 2026102687.
 *
 * O arquivo é incluído dentro de `xmldb_local_gestaoacademica_upgrade()` e usa
 * `$oldversion`, `$DB` e `$dbman` do escopo da função. A ordem dos blocos é a
 * ordem cronológica do upgrade; não reordene nem remova passos antigos.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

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

        $arquivosLegados = [];
        try {
            if ($dbman->table_exists($tabelaProjeto)) {
                $projetos = array_values($DB->get_records('local_gestaoacademica_projeto_pedagogico'));
                if ($projetos) {
                    $arquivosLegados[] = [
                        'passo' => '2026102603',
                        'tabela' => 'projeto_pedagogico',
                        'registros' => $projetos,
                        'meta' => [
                            'motivo' => 'Projetos pedagógicos e vínculos da modalidade anterior do curso acadêmico.',
                            'preservacao' => 'Os projetos continuam no cadastro; só as colunas JSON saem.',
                            'camposremovidos' => $camposProjeto,
                        ],
                    ];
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
                    $arquivosLegados[] = [
                        'passo' => '2026102603',
                        'tabela' => 'curso_vinculos',
                        'registros' => $cursosLegados,
                        'meta' => [
                            'motivo' => 'Projetos, turmas e especialidades que o curso acadêmico guardava em JSON.',
                            'camposremovidos' => $camposCurso,
                        ],
                    ];
                }
            }
            $caminhosLegados = \local_gestaoacademica\local\arquivo_migracao::arquivar_antes_de_descartar(
                $arquivosLegados,
                static function () use ($dbman, $tabelaProjeto, $tabelaCurso, $camposProjeto, $camposCurso): void {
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
                }
            );
            foreach ($arquivosLegados as $indice => $arquivoLegado) {
                mtrace('    ' . $arquivoLegado['tabela'] . ' preservado(s): '
                    . count($arquivoLegado['registros']) . ' em '
                    . \local_gestaoacademica\local\arquivo_migracao::caminho_relativo($caminhosLegados[$indice]));
            }
            mtrace('    Projetos pedagógicos mantidos no cadastro; colunas legadas removidas após conferência.');
        } catch (\Throwable $e) {
            // A exceção interrompe o upgrade antes do savepoint. As colunas de
            // origem ficam intactas; após corrigir moodledata, a etapa é repetida.
            mtrace('    ERRO: arquivamento falhou; upgrade interrompido sem descartar dados. '
                . 'Corrija o acesso a moodledata e execute o upgrade novamente. ' . $e->getMessage());
            throw $e;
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

