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
 * Version details.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$plugin->component = 'local_gestaoacademica';
// Tabelas de enquete (tipo, modelo e enquete) e assinatura por senha no fluxo de enquetes.
// Estrutura organizacional: tabelas setor, cargo e vínculo.
// Enquete: cargo do tipo passa a ser o id do cargo da estrutura organizacional.
// Caixas de enquete: caixa por usuário e histórico simples de movimentações.
// Reentrega (backfill) das enquetes existentes nas caixas e resposta com validação do modelo.
// Janela de resposta (datainicio/datafim) validada na listagem e na resposta.
// Esc em camadas (diálogo → detalhe → drawer) e detalheAberto sem vazamento.
// CSV: leitura com , ou ; e exportação/modelo com ; (Excel pt-BR).
// Privacidade: provider de metadados das tabelas com referências a usuários.
// Drawer: etapas e Voltar/Próximo persistentes nas três seções e tooltip acima do seletor de arquivo.
// Drawer: botão Fechar no canto direito, dentro/sobre a faixa escura do cabeçalho.
// Estrutura organizacional: detalhar, editar e excluir setor, cargo e vínculo.
// Enquetes: título da etapa (gs-passo-titulo) no formulário do drawer.
$plugin->version   = 2026102214;
$plugin->requires  = 2024100700;
$plugin->maturity  = MATURITY_ALPHA;
$plugin->release   = '0.2.0';
