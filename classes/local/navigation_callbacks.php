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

namespace local_gestaoacademica\local;

use core\hook\navigation\primary_extend;

/**
 * Callbacks de navegação do plugin gestaoacademica.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class navigation_callbacks {
    /**
     * Adiciona o item "Gestão acadêmica" ao menu principal.
     *
     * O item só aparece para quem tem a capability view, o mesmo critério
     * usado pela página principal.
     *
     * @param primary_extend $hook
     */
    public static function add_to_primary_navigation(primary_extend $hook): void {
        if (!capabilities::can_view()) {
            return;
        }

        $root = $hook->get_primaryview()->add(
            get_string('pluginname', 'local_gestaoacademica'),
            menu::home_url(),
            \navigation_node::TYPE_CUSTOM,
            null,
            'gestaoacademica'
        );

        foreach (menu::sections() as $section) {
            $root->add(
                menu::label($section),
                menu::url($section),
                \navigation_node::TYPE_CUSTOM,
                null,
                'gestaoacademica-' . $section
            );
        }
    }
}
