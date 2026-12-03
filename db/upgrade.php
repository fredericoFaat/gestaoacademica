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
        '2026111310_2026111310.php',
        '2026111320_2026111320.php',
        '2026111401_2026111401.php',
        '2026111402_2026111402.php',
        '2026111403_2026111403.php',
        '2026111404_2026111404.php',
        '2026111405_2026111405.php',
        '2026111406_2026111406.php',
        '2026111407_2026111407.php',
        '2026111408_2026111408.php',
        '2026111409_2026111409.php',
        '2026111410_2026111410.php',
        '2026111411_2026111411.php',
        '2026111502_2026111502.php',
        '2026111503_2026111503.php',
        '2026111505_2026111505.php',
        '2026111613_2026111613.php',
        '2026111618_2026111618.php',
        '2026111619_2026111619.php',
        '2026111620_2026111620.php',
        '2026111621_2026111621.php',
        '2026111622_2026111622.php',
        '2026111623_2026111623.php',
        '2026111624_2026111624.php',
        '2026111668_2026111668.php',
        '2026111671_2026111671.php',
        '2026111673_2026111673.php',
        '2026111676_2026111676.php',
        '2026111681_2026111681.php',
        '2026111682_2026111682.php',
        '2026111684_2026111684.php',
        '2026111687_2026111687.php',
        '2026111689_2026111689.php',
        '2026111690_2026111690.php',
        '2026111691_2026111691.php',
        '2026111694_2026111694.php',
        '2026111725_2026111725.php',
        '2026111726_2026111726.php',
        '2026111727_2026111727.php',
        '2026111728_2026111728.php',
        '2026111731_2026111731.php',
        '2026111732_2026111732.php',
        '2026111733_2026111733.php',
        '2026111734_2026111734.php',
        '2026111736_2026111736.php',
        '2026111739_2026111739.php',
        '2026111740_2026111740.php',
        '2026111766_2026111766.php',
        '2026111767_2026111767.php',
        '2026111774_2026111774.php',
        '2026111776_2026111776.php',
        '2026111777_2026111777.php',
        '2026111779_2026111779.php',
        '2026111780_2026111780.php',
        '2026111783_2026111783.php',
        '2026111784_2026111784.php',
        '2026111795_2026111795.php',
        '2026111803_2026111803.php',
        '2026111828_2026111828.php',
        '2026111830_2026111830.php',
        '2026111838_2026111838.php',
        '2026111839_2026111839.php',
        '2026111861_2026111861.php',
    ];

    foreach ($arquivos as $arquivo) {
        require(__DIR__ . '/upgrade/' . $arquivo);
    }

    return true;
}
