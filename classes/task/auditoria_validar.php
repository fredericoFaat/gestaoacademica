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

use local_gestaoacademica\local\auditoria;

/**
 * Confere a cadeia da trilha de auditoria (AGENTS.md §10, `auditoria.md`).
 *
 * A validação percorre a tabela inteira, então não roda na página: esta tarefa
 * faz a varredura e grava o resumo em `auditoria::CONFIG_VALIDACAO`, que a Gestão
 * lê para mostrar o aviso a quem tem `manage`.
 *
 * Quando a cadeia quebra, a tarefa lança exceção: o Moodle marca a execução como
 * falha e avisa o administrador, que é o comportamento desejado — uma quebra
 * silenciosa não serve para nada.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class auditoria_validar extends \core\task\scheduled_task {
    /**
     * Nome exibido na lista de tarefas agendadas.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_auditoria_validar', 'local_gestaoacademica');
    }

    /**
     * Valida a cadeia, registra o resultado e falha quando há quebra.
     */
    public function execute(): void {
        $resultado = auditoria::validar();
        auditoria::registrar_resultado($resultado, 'tarefa');

        if ($resultado['ok']) {
            mtrace('Cadeia de auditoria íntegra: ' . $resultado['total'] . ' registro(s).');
            return;
        }

        $motivos = [
            'hash' => 'hash não confere com o conteúdo gravado',
            'elo' => 'hash anterior não é o hash do registro precedente',
            'versao' => 'versao desconhecida',
            'semchave' => 'HMAC sem a chave no config.php',
        ];
        mtrace('Cadeia de auditoria QUEBRADA em ' . count($resultado['quebras']) . ' registro(s):');
        foreach ($resultado['quebras'] as $quebra) {
            $rotulos = [];
            foreach ($quebra['motivos'] as $motivo) {
                $rotulos[] = $motivos[$motivo] ?? $motivo;
            }
            mtrace('  #' . $quebra['id'] . ' ' . $quebra['action'] . ' / ' . $quebra['entity']
                . ' (' . $quebra['itemid'] . ', versão ' . $quebra['versao'] . '): ' . implode('; ', $rotulos));
        }
        if ($resultado['truncado']) {
            mtrace('A lista foi truncada; há mais quebras do que as exibidas.');
        }

        // A exceção é o que faz a falha aparecer no painel de tarefas agendadas.
        throw new \moodle_exception(
            'erro_auditoria_quebrada',
            'local_gestaoacademica',
            '',
            count($resultado['quebras'])
        );
    }
}
