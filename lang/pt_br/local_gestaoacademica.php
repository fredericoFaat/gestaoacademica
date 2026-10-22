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
 * Strings em português do Brasil do plugin gestaoacademica.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['pluginname'] = 'Gestão acadêmica';
$string['gestaoacademica:view'] = 'Ver Gestão acadêmica';
$string['gestaoacademica:manage'] = 'Gerenciar Gestão acadêmica';
$string['home'] = 'Gestão acadêmica';
$string['invalidsection'] = 'Seção inválida.';
$string['abrir_secao'] = 'Abrir {$a}';
$string['erro_nome_obrigatorio'] = 'Informe o nome.';
$string['erro_codigo_obrigatorio'] = 'Informe o código.';
$string['erro_codigo_duplicado'] = 'Já existe um cadastro com este código.';
$string['erro_tipo_invalido'] = 'Tipo inválido.';
$string['erro_modelo_sem_perguntas'] = 'O modelo precisa de pelo menos uma pergunta.';
$string['erro_tipo_pergunta'] = 'Tipo de pergunta inválido.';
$string['erro_enunciado_obrigatorio'] = 'Informe o enunciado de cada pergunta.';
$string['erro_alternativas_obrigatorias'] = 'Preencha as 5 alternativas da pergunta.';
$string['erro_datas_invalidas'] = 'A data de encerramento deve ser igual ou posterior à de abertura.';
$string['erro_data_invalida'] = 'Informe uma data válida (dd/mm/aaaa).';
$string['erro_grupo_obrigatorio'] = 'Escolha pelo menos um grupo.';
$string['erro_referencia_invalida'] = 'Tipo ou modelo inexistente.';
$string['erro_usuario_invalido'] = 'Escolha um usuário válido.';
$string['erro_cargo_invalido'] = 'Escolha um cargo cadastrado na estrutura organizacional.';
$string['erro_cargo_em_uso'] = 'Este cargo está em uso por um tipo de enquete e não pode ser excluído.';
$string['erro_vinculo_duplicado'] = 'Já existe um vínculo para este usuário.';
$string['erro_enquete_nao_disponivel'] = 'Esta enquete não está na sua caixa de entrada.';
$string['erro_enquete_nao_aberta'] = 'Esta enquete ainda não está aberta para respostas.';
$string['erro_enquete_fechada'] = 'Esta enquete já foi encerrada e não aceita mais respostas.';
$string['erro_respostas_incompletas'] = 'Responda todas as perguntas antes de enviar.';
$string['erro_resposta_invalida'] = 'Resposta inválida em uma das perguntas.';
$string['estrutura_novo_setor'] = 'Novo setor';
$string['estrutura_novo_cargo'] = 'Novo cargo';
$string['estrutura_novo_vinculo'] = 'Novo vínculo';

$string['sec_caixas'] = 'Caixas';
$string['sec_caixas_desc'] = 'Caixas de entrada e saída da gestão acadêmica.';
$string['sec_arquivo'] = 'Arquivo';
$string['sec_arquivo_desc'] = 'Arquivo de documentos da gestão acadêmica.';
$string['sec_gestaoservicos'] = 'Gestão de serviços';
$string['sec_gestaoservicos_desc'] = 'Gestão de serviços acadêmicos.';

$string['empty_caixas'] = 'Nenhuma caixa cadastrada.';
$string['empty_arquivo'] = 'Nenhum item arquivado.';
$string['empty_gestaoservicos'] = 'Nenhum serviço cadastrado.';

// Privacidade (§16): metadados das tabelas que guardam referências a usuários.
$string['privacy:metadata:local_gestaoacademica_grupo'] = 'Grupos de serviços acadêmicos e os vínculos com usuários e coortes.';
$string['privacy:metadata:local_gestaoacademica_turma'] = 'Turmas de serviços acadêmicos e os vínculos com usuários e grupos.';
$string['privacy:metadata:local_gestaoacademica_subturma'] = 'Subturmas de serviços acadêmicos e os vínculos com usuários e turmas.';
$string['privacy:metadata:local_gestaoacademica_enquete_tipo'] = 'Tipos de enquete e os analistas e arquivistas responsáveis.';
$string['privacy:metadata:local_gestaoacademica_enquete_modelo'] = 'Modelos de enquete e o usuário que os criou ou alterou.';
$string['privacy:metadata:local_gestaoacademica_enquete'] = 'Enquetes encaminhadas e os grupos destinatários.';
$string['privacy:metadata:local_gestaoacademica_setor'] = 'Setores da estrutura organizacional e o usuário que os criou ou alterou.';
$string['privacy:metadata:local_gestaoacademica_cargo'] = 'Cargos da estrutura organizacional e o usuário que os criou ou alterou.';
$string['privacy:metadata:local_gestaoacademica_vinculo'] = 'Vínculos entre usuário, cargos e setores.';
$string['privacy:metadata:local_gestaoacademica_caixa'] = 'Caixa de entrada ou saída de cada usuário por enquete.';
$string['privacy:metadata:local_gestaoacademica_movimento'] = 'Histórico de movimentações entre caixas, com o usuário afetado e quem executou.';
$string['privacy:metadata:local_gestaoacademica_resposta'] = 'Respostas das enquetes, por usuário ou anônimas.';
$string['privacy:metadata:local_gestaoacademica:userid'] = 'Id do usuário.';
$string['privacy:metadata:local_gestaoacademica:usermodified'] = 'Id do usuário que criou ou alterou o registro.';
$string['privacy:metadata:local_gestaoacademica:userids'] = 'Lista JSON com ids de usuários vinculados (snapshot).';
$string['privacy:metadata:local_gestaoacademica:cohortids'] = 'Lista JSON com ids de coortes vinculadas (snapshot).';
$string['privacy:metadata:local_gestaoacademica:groupids'] = 'Lista JSON com ids de grupos vinculados (snapshot).';
$string['privacy:metadata:local_gestaoacademica:turmaids'] = 'Lista JSON com ids de turmas vinculadas (snapshot).';
$string['privacy:metadata:local_gestaoacademica:analistaids'] = 'Lista JSON com ids dos analistas responsáveis.';
$string['privacy:metadata:local_gestaoacademica:arquivistaids'] = 'Lista JSON com ids dos arquivistas responsáveis.';
$string['privacy:metadata:local_gestaoacademica:cargoids'] = 'Lista JSON com ids de cargos do vínculo.';
$string['privacy:metadata:local_gestaoacademica:setorids'] = 'Lista JSON com ids de setores do vínculo.';
$string['privacy:metadata:local_gestaoacademica:respostas'] = 'Respostas da enquete, em JSON.';
$string['privacy:metadata:local_gestaoacademica:caixa'] = 'Caixa atual do usuário (entrada, saída, análise ou arquivamento).';
$string['privacy:metadata:local_gestaoacademica:origem'] = 'Caixa de origem da movimentação.';
$string['privacy:metadata:local_gestaoacademica:destino'] = 'Caixa de destino da movimentação.';
$string['privacy:export:caixas'] = 'Caixas';
$string['privacy:export:movimentos'] = 'Movimentações';
$string['privacy:export:respostas'] = 'Respostas de enquetes';
$string['privacy:export:vinculos'] = 'Vínculos';
$string['privacy:export:grupos'] = 'Grupos';
$string['privacy:export:turmas'] = 'Turmas';
$string['privacy:export:subturmas'] = 'Subturmas';
$string['privacy:export:tipos_enquete'] = 'Tipos de enquete';
$string['privacy:export:registros_alterados'] = 'Registros criados ou alterados';
