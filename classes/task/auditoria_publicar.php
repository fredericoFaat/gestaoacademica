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

namespace local_gestaoacademica\task;

use local_gestaoacademica\local\auditoria_destino;

/**
 * Replica checkpoints assinados para o destino externo append-only (GA-09).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class auditoria_publicar extends \core\task\scheduled_task {
    /**
     * Nome exibido no agendador.
     */
    public function get_name(): string {
        return get_string('task_auditoria_publicar', 'local_gestaoacademica');
    }

    /**
     * Confere o cursor remoto e publica até 100 eventos pendentes.
     */
    public function execute(): void {
        $resultado = auditoria_destino::publicar_pendentes(100);
        mtrace('Checkpoints de auditoria publicados: ' . $resultado['publicados']
            . '; cursor remoto #' . $resultado['auditid'] . '.');
    }
}
