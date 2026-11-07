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
 * Passos de upgrade do plugin gestaoacademica — versões 2026103010 a 2026103095.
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

