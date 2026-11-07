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
 * Passos de upgrade do plugin gestaoacademica — versões 2026102789 a 2026103007.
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

