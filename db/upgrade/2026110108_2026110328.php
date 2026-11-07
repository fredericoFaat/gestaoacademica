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
 * Passos de upgrade do plugin gestaoacademica — versões 2026110108 a 2026110328.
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

