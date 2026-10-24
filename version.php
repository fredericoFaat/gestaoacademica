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
// Arquivamento: enquete pendente até o arquivista finalizar (campos arquivadaem e arquivadapor).
// Tabelas de enquete (tipo, modelo e enquete) e confirmação sem senha no fluxo de enquetes.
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
// Detalhe: o fundo escuro do drawer esquerdo permanece visível ao abrir o detalhe à direita.
// Turma: grupos e turmas do formulário convertidos para id/nome (o filtro mostrava opções vazias).
// Auditoria: confirmação em todo Salvar e trilha encadeada por SHA-256 das gravações.
// Detalhe: clique no fundo do drawer não fecha o detalhe (só Fechar e Esc) e AGENTS.md sem senha.
// Enquetes: editar, detalhar e excluir tipo, modelo e enquete; selects com bind:value (um clique).
// Caixa: uma linha por usuário e por caixa (o analista que respondeu também recebe a análise).
// Caixa: bloqueia a segunda resposta e marca "Em análise" a entrada de quem já respondeu.
// Enquete: detalhes (membros e coortes) dos grupos selecionados no passo Enquete.
// Relatórios: nova seção no menu com o botão "Relatório de enquetes" (ainda sem ação).
// Relatórios: drawer com as respostas obtidas (enquete, tipo, modelo, respondente e perguntas).
// Menu: ordem das seções — Caixas, Gestão de serviços, Análises, Arquivo, Relatórios.
// Relatórios: filtro, estatísticas, gráficos por questão, CSV, impressão, pareceres e auditoria.
// Relatórios: drawers esquerdo/direito no padrão do Arquivo (foco, Esc em camadas e cabeçalho).
// Relatórios: comentário do componente movido para dentro do <script> (não aparece na tela).
// Sidebar: tooltip (data-dica) em camada própria, sempre acima do conteúdo do drawer.
// Caixa: entrada do analista mostra "Aguardando análise" e não oferece Responder (a análise fica em Análises).
// Estrutura: exclusão de setor/cargo usa transação delegada do Moodle ($DB->transaction não existe).
// Caixa: card "Em análise" padronizado com o botão Analisar (mesmo visual da entrada do analista).
// Análises: seção liberada para analistas de qualquer tipo, mesmo sem a capability view.
// Análises: analista pode enviar ao arquivo a entrada de análise (sem precisar ter respondido).
// Caixa: card "Para arquivo" com botão Arquivar e confirmação antes de finalizar.
// Caixa: saída do respondente mostra o andamento real (analisada/arquivada) da enquete.
// Caixa: card "Para arquivo" abre a página de Arquivo (mesmo padrão do card de análise).
// Arquivo: arquivista vê as pendências dos tipos em que está marcado, não só a própria caixa.
// Análises: página servida em analise.php (URL /local/gestaoacademica/analise.php).
// Privacidade: auditoria declarada no provider (metadados, exportação e exclusão)
// e parecer incluído na exclusão em massa.
// Fluxo por tarefas: fila de análise/arquivamento no tipo, snapshot por enquete,
// parecer por etapa e remoção do cargo/analistas/arquivistas do tipo.
// Reparo do schema: etapaid e os campos de arquivamento voltam a ser NOT NULL
// com default 0 (o upgrade anterior passou XMLDB_NOTNULL como unsigned).
// Fluxo nas telas: etapa atual nas listas de Análises/Arquivo, detalhe do
// arquivo, tarefa de arquivamento obrigatória e saída do responsável.
// Relatórios: resultados no drawer da direita (padrão do Arquivo), situação
// na lista e confirmação antes de gravar o parecer.
// Relatórios: página servida em relatorio.php (URL /local/gestaoacademica/relatorio.php)
// e relatorio_detalhar passa a exigir a capability view, como a lista.
// Menu: rótulos das seções no singular — Relatório e Análise.
// Relatório: atalho quadrado centralizado no cartão, como no Arquivo.
// Atalhos: `.gs-app`/`.gs-atalhos` no theme.css com alinhamento centralizado
// único para todas as seções (sem override local).
// Página principal: cartões com o mesmo tile quadrado rotulado das seções
// (page::home_shortcut) e CSS do kit carregado sempre.
// Página principal: rótulos dos tiles iguais aos nomes de ação das seções.
// Relatório: fechamento dos drawers no padrão do plugin (camadas independentes,
// Esc em camadas, guarda do <dialog> e focus trap no drawer esquerdo).
// Drawers: focus trap compartilhado (lib/foco.ts) e Esc em camadas em Análise,
// Arquivo e Caixas, com retorno de foco ao gatilho.
// Caixas: o histórico devolve o foco ao botão Detalhes (ou ao painel aberto)
// ao fechar, como o detalhe das demais seções.
// Detalhe da enquete: mapa do fluxo (origem, etapas, responsável e situação)
// com utilitários Tailwind no componente compartilhado lib/MapaFluxo.
// Análise: lista as enquetes em que o usuário tem qualquer etapa de análise,
// inclusive as que ainda não chegaram na vez dele.
// Caixa: mapa do fluxo no drawer Detalhes (etapas/etapa atual no caixa_historico),
// sempre sem pareceres.
// Caixa: mapa sem nomes para quem só respondeu (nomesvisiveis + remoção no backend).
// Mapa do fluxo também nos detalhes de Análise e Arquivo, com criador/data no payload.
// CSV por etapa: modelo, prévia, importação e exportação para as nove entidades do plugin.
// Limpeza de legado: sem migrações/backfills, sem compatibilidade antiga de CSV/API.
// Informe: tipo próprio (TIFM), envio com anexo (IFME) e o mesmo fluxo de tarefas/caixas.
// Informe: atalho e etapas na Gestão de serviços, com a fila editável e o anexo.
// Especialidade: atalho com as etapas Quadro e Especialidade, códigos QADR/ESPC
// e seleção múltipla de quadros (tabelas quadro e especialidade).
// Gestão pedagógica: seção própria com o fluxo Tipo de competência (TCMP) e
// Competência (COMP), ligada a um único tipo.
// Gestão pedagógica: perfil (PEFL) com multiseleção de competências e atalho
// "Novas competências e perfis".
// Gestão pedagógica: função operacional (FOOP) e contexto de emprego (CXEP),
// com multiseleção de especialidades e funções.
// Gestão pedagógica: tipo de unidade curricular (TUCR), unidade (UCLR), ementa
// (EMTA) e elemento curricular (ELCR), com multiseleção de vínculos.
// Gestão pedagógica: atalho "Novo currículo" com tipo de módulo (TMOD), tipo de
// período (TPER), currículo (CCLO), vínculos por unidade curricular, pré-requisitos,
// tipo de avaliação (TAVA) e avaliação (AAPR).
// Gestão pedagógica: atalho "Novo projeto pedagógico" (PPCS) com currículos e
// perfis de egresso em JSON.
// Gestão pedagógica: atalho "Novo curso acadêmico" com tipo de curso (TCSO) e
// curso (CRSO) vinculado a projeto pedagógico, turma e especialidade.
// Gestão pedagógica: data de início obrigatória no currículo (CCLO) e coluna
// na lista, ordenada pela data.
// Código automático preservado na edição em todos os cadastros (a numeração
// não avança ao editar) e sem sobrescrita por resposta atrasada na tela.
// Currículo: pré-requisitos passam a ser da unidade curricular vinculada
// (campo prerequisitoids no vínculo) e saem do currículo.
// Curso acadêmico: escolha do tipo de curso (tipoid) no cadastro do curso.
// Currículo: índice único (curriculoid, unidadecurricularid) no vínculo, para o
// banco recusar unidade repetida no mesmo currículo.
$plugin->version   = 2026102573;
$plugin->requires  = 2024100700;
$plugin->maturity  = MATURITY_ALPHA;
$plugin->release   = '0.2.5';
