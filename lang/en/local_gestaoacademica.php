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
 * English strings for the gestaoacademica plugin.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['pluginname'] = 'Academic management';
$string['gestaoacademica:view'] = 'View Academic management';
$string['gestaoacademica:manage'] = 'Manage Academic management';
$string['home'] = 'Academic management';
$string['invalidsection'] = 'Invalid section.';
$string['abrir_secao'] = 'Open {$a}';
$string['erro_nome_obrigatorio'] = 'Enter a name.';
$string['erro_codigo_obrigatorio'] = 'Enter a code.';
$string['erro_codigo_duplicado'] = 'A record with this code already exists.';
$string['erro_tipo_invalido'] = 'Invalid type.';
$string['erro_modelo_sem_perguntas'] = 'The template needs at least one question.';
$string['erro_tipo_pergunta'] = 'Invalid question type.';
$string['erro_enunciado_obrigatorio'] = 'Enter the text of each question.';
$string['erro_alternativas_obrigatorias'] = 'Fill in the 5 options of the question.';
$string['erro_datas_invalidas'] = 'The closing date must be the same as or later than the opening date.';
$string['erro_data_invalida'] = 'Enter a valid date (dd/mm/yyyy).';
$string['erro_grupo_obrigatorio'] = 'Choose at least one group.';
$string['erro_referencia_invalida'] = 'Type or template does not exist.';
$string['erro_usuario_invalido'] = 'Choose a valid user.';
$string['erro_cargo_invalido'] = 'Choose a position registered in the organizational structure.';
$string['erro_cargo_em_uso'] = 'This position is used by a survey type and cannot be deleted.';
$string['erro_vinculo_duplicado'] = 'A link already exists for this user.';
$string['erro_enquete_nao_disponivel'] = 'This survey is not in your inbox.';
$string['erro_enquete_nao_aberta'] = 'This survey is not open for answers yet.';
$string['erro_enquete_fechada'] = 'This survey has been closed and no longer accepts answers.';
$string['erro_respostas_incompletas'] = 'Answer all questions before submitting.';
$string['erro_resposta_invalida'] = 'Invalid answer in one of the questions.';
$string['estrutura_novo_setor'] = 'New sector';
$string['estrutura_novo_cargo'] = 'New position';
$string['estrutura_novo_vinculo'] = 'New link';

$string['sec_caixas'] = 'Boxes';
$string['sec_caixas_desc'] = 'Incoming and outgoing boxes for academic management.';
$string['sec_arquivo'] = 'Archive';
$string['sec_arquivo_desc'] = 'Document archive for academic management.';
$string['sec_gestaoservicos'] = 'Service management';
$string['sec_gestaoservicos_desc'] = 'Academic service management.';

$string['empty_caixas'] = 'No boxes registered.';
$string['empty_arquivo'] = 'No archived items.';
$string['empty_gestaoservicos'] = 'No services registered.';

// Privacy (§16): metadata for tables that store user references.
$string['privacy:metadata:local_gestaoacademica_grupo'] = 'Academic service groups and their links to users and cohorts.';
$string['privacy:metadata:local_gestaoacademica_turma'] = 'Academic service classes and their links to users and groups.';
$string['privacy:metadata:local_gestaoacademica_subturma'] = 'Academic service subclasses and their links to users and classes.';
$string['privacy:metadata:local_gestaoacademica_enquete_tipo'] = 'Survey types and the analysts and archivists responsible for them.';
$string['privacy:metadata:local_gestaoacademica_enquete_modelo'] = 'Survey templates and the user who created or changed them.';
$string['privacy:metadata:local_gestaoacademica_enquete'] = 'Surveys sent and their target groups.';
$string['privacy:metadata:local_gestaoacademica_setor'] = 'Organizational structure sectors and the user who created or changed them.';
$string['privacy:metadata:local_gestaoacademica_cargo'] = 'Organizational structure positions and the user who created or changed them.';
$string['privacy:metadata:local_gestaoacademica_vinculo'] = 'Links between a user, positions and sectors.';
$string['privacy:metadata:local_gestaoacademica_caixa'] = 'Each user incoming or outgoing box per survey.';
$string['privacy:metadata:local_gestaoacademica_movimento'] = 'History of movements between boxes, with the affected user and who performed it.';
$string['privacy:metadata:local_gestaoacademica_resposta'] = 'Survey answers, by user or anonymous.';
$string['privacy:metadata:local_gestaoacademica:userid'] = 'User id.';
$string['privacy:metadata:local_gestaoacademica:usermodified'] = 'Id of the user who created or changed the record.';
$string['privacy:metadata:local_gestaoacademica:userids'] = 'JSON list of linked user ids (snapshot).';
$string['privacy:metadata:local_gestaoacademica:cohortids'] = 'JSON list of linked cohort ids (snapshot).';
$string['privacy:metadata:local_gestaoacademica:groupids'] = 'JSON list of linked group ids (snapshot).';
$string['privacy:metadata:local_gestaoacademica:turmaids'] = 'JSON list of linked class ids (snapshot).';
$string['privacy:metadata:local_gestaoacademica:analistaids'] = 'JSON list of analyst ids responsible for the survey type.';
$string['privacy:metadata:local_gestaoacademica:arquivistaids'] = 'JSON list of archivist ids responsible for the survey type.';
$string['privacy:metadata:local_gestaoacademica:cargoids'] = 'JSON list of position ids in the link.';
$string['privacy:metadata:local_gestaoacademica:setorids'] = 'JSON list of sector ids in the link.';
$string['privacy:metadata:local_gestaoacademica:respostas'] = 'Survey answers, in JSON.';
$string['privacy:metadata:local_gestaoacademica:caixa'] = 'Current user box (incoming, outgoing, analysis or archiving).';
$string['privacy:metadata:local_gestaoacademica:origem'] = 'Source box of the movement.';
$string['privacy:metadata:local_gestaoacademica:destino'] = 'Destination box of the movement.';
$string['privacy:export:caixas'] = 'Boxes';
$string['privacy:export:movimentos'] = 'Movements';
$string['privacy:export:respostas'] = 'Survey answers';
$string['privacy:export:vinculos'] = 'Links';
$string['privacy:export:grupos'] = 'Groups';
$string['privacy:export:turmas'] = 'Classes';
$string['privacy:export:subturmas'] = 'Subclasses';
$string['privacy:export:tipos_enquete'] = 'Survey types';
$string['privacy:export:registros_alterados'] = 'Records created or changed';
