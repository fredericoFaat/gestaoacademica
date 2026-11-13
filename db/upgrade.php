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
 * Entrypoint dos upgrade steps do plugin gestaoacademica.
 *
 * O `db/install.xml` é a fonte única do schema. Os passos incrementais ficam
 * em `db/upgrade/`, em arquivos cronológicos incluídos nesta função; eles usam
 * `$oldversion`, `$DB` e `$dbman` do escopo abaixo. A divisão não altera a
 * ordem nem o savepoint de cada passo.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Executa as atualizações do plugin.
 *
 * @param int $oldversion versão instalada
 * @return bool
 */
function xmldb_local_gestaoacademica_upgrade($oldversion) {
    global $DB;

    $dbman = $DB->get_manager();

    // A ordem é a ordem cronológica do upgrade. Os arquivos são incluídos no
    // escopo desta função para manter `$oldversion`, `$DB` e `$dbman` visíveis
    // exatamente como estavam no arquivo único anterior.
    $arquivos = [
        '2026102560_2026102687.php',
        '2026102789_2026103007.php',
        '2026103010_2026103095.php',
        '2026110108_2026110328.php',
        '2026110413_2026110501.php',
        '2026110512_2026110601.php',
        '2026110513_2026110602.php',
        '2026110602_2026110602.php',
        '2026110620_2026110620.php',
        '2026110621_2026110622.php',
        '2026110622_2026110623.php',
        '2026110623_2026110624.php',
        '2026110634_2026110635.php',
        '2026110635_2026110636.php',
        '2026110636_2026110637.php',
        '2026110637_2026110638.php',
        '2026110700_2026110700.php',
        '2026110802_2026110802.php',
        '2026110803_2026110803.php',
        '2026110805_2026110805.php',
        '2026110806_2026110806.php',
        '2026110815_2026110815.php',
        '2026110816_2026110816.php',
        '2026110906_2026110906.php',
        '2026110907_2026110907.php',
        '2026110914_2026110914.php',
        '2026110918_2026110918.php',
        '2026110919_2026110919.php',
        '2026111001_2026111001.php',
        '2026111003_2026111003.php',
        '2026111004_2026111004.php',
        '2026111019_2026111019.php',
        '2026111020_2026111020.php',
        '2026111021_2026111021.php',
        '2026111022_2026111022.php',
        '2026111023_2026111023.php',
        '2026111093_2026111093.php',
        '2026111122_2026111122.php',
    ];

    foreach ($arquivos as $arquivo) {
        require(__DIR__ . '/upgrade/' . $arquivo);
    }

    return true;
}
