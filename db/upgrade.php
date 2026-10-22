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

    if ($oldversion < 2026102202) {
        // O install.xml é a fonte única do schema: cria só o que ainda não existe.
        $xmlfile = __DIR__ . '/install.xml';
        $tabelas = ['local_gestaoacademica_grupo', 'local_gestaoacademica_turma', 'local_gestaoacademica_subturma'];
        foreach ($tabelas as $nome) {
            $tabela = new \xmldb_table($nome);
            if ($dbman->table_exists($tabela)) {
                continue;
            }
            // Cria a tabela a partir do install.xml via create_table do XMLDB.
            $xmldb = new \xmldb_file($xmlfile);
            $xmldb->loadXMLStructure();
            $structure = $xmldb->getStructure();
            $definicao = $structure->getTable($nome);
            $dbman->create_table($definicao);
        }

        upgrade_plugin_savepoint(true, 2026102202, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102203) {
        // Tabelas de enquete: mesmo padrão incremental, criadas só se ainda não existirem.
        $xmlfile = __DIR__ . '/install.xml';
        $tabelas = [
            'local_gestaoacademica_enquete_tipo',
            'local_gestaoacademica_enquete_modelo',
            'local_gestaoacademica_enquete',
        ];
        foreach ($tabelas as $nome) {
            if ($dbman->table_exists(new \xmldb_table($nome))) {
                continue;
            }
            $xmldb = new \xmldb_file($xmlfile);
            $xmldb->loadXMLStructure();
            $dbman->create_table($xmldb->getStructure()->getTable($nome));
        }

        upgrade_plugin_savepoint(true, 2026102203, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102204) {
        // Estrutura organizacional: cria só as tabelas que ainda não existem.
        $xmlfile = __DIR__ . '/install.xml';
        $tabelas = [
            'local_gestaoacademica_setor',
            'local_gestaoacademica_cargo',
            'local_gestaoacademica_vinculo',
        ];
        foreach ($tabelas as $nome) {
            if ($dbman->table_exists(new \xmldb_table($nome))) {
                continue;
            }
            $xmldb = new \xmldb_file($xmlfile);
            $xmldb->loadXMLStructure();
            $dbman->create_table($xmldb->getStructure()->getTable($nome));
        }

        upgrade_plugin_savepoint(true, 2026102204, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102205) {
        // O cargo do tipo de enquete passou de texto (cargo) para o id da estrutura (cargoid).
        // A tabela só é recriada se estiver vazia: tipos já salvos não são apagados.
        $tabela = new \xmldb_table('local_gestaoacademica_enquete_tipo');
        if ($dbman->table_exists($tabela) && !$DB->count_records('local_gestaoacademica_enquete_tipo')) {
            $dbman->drop_table($tabela);
            $xmldb = new \xmldb_file(__DIR__ . '/install.xml');
            $xmldb->loadXMLStructure();
            $dbman->create_table($xmldb->getStructure()->getTable('local_gestaoacademica_enquete_tipo'));
        }

        upgrade_plugin_savepoint(true, 2026102205, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102206) {
        // Caixas de enquete: cria só as tabelas que ainda não existem.
        $xmlfile = __DIR__ . '/install.xml';
        foreach (['local_gestaoacademica_caixa', 'local_gestaoacademica_movimento', 'local_gestaoacademica_resposta'] as $nome) {
            if ($dbman->table_exists(new \xmldb_table($nome))) {
                continue;
            }
            $xmldb = new \xmldb_file($xmlfile);
            $xmldb->loadXMLStructure();
            $dbman->create_table($xmldb->getStructure()->getTable($nome));
        }

        upgrade_plugin_savepoint(true, 2026102206, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102207) {
        // Enquetes criadas antes das tabelas de caixa não tinham entrega. Reentrega
        // de forma idempotente: quem já tem caixa não é tocado (AGENTS.md §11).
        \local_gestaoacademica\local\servicos\caixas::sincronizar_entregas();

        upgrade_plugin_savepoint(true, 2026102207, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102208) {
        // Janela de resposta validada na listagem (situacao/disponivel) e recusa
        // específica antes da abertura. Sem mudança de schema.
        upgrade_plugin_savepoint(true, 2026102208, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102209) {
        // Esc em camadas e reset de detalheAberto ao fechar o drawer. Só frontend.
        upgrade_plugin_savepoint(true, 2026102209, 'local', 'gestaoacademica');
    }

    if ($oldversion < 2026102210) {
        // CSV com ; na leitura e na exportação; provider de privacidade (metadados).
        // Sem mudança de schema.
        upgrade_plugin_savepoint(true, 2026102210, 'local', 'gestaoacademica');
    }

    return true;
}
