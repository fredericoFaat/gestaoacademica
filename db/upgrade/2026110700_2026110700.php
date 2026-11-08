<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

defined('MOODLE_INTERNAL') || die();

// Registra a nova tarefa de publicação de checkpoints externos (GA-09).
if ($oldversion < 2026110700) {
    upgrade_plugin_savepoint(true, 2026110700, 'local', 'gestaoacademica');
}
