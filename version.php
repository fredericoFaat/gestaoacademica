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
// Gestão curricular: seção própria com o fluxo Tipo de competência (TCMP) e
// Competência (COMP), ligada a um único tipo.
// Gestão curricular: perfil (PEFL) com multiseleção de competências e atalho
// "Novas competências e perfis".
// Gestão curricular: função operacional (FOOP) e contexto de emprego (CXEP),
// com multiseleção de especialidades e funções.
// Gestão curricular: tipo de unidade curricular (TUCR), unidade (UCLR), ementa
// (EMTA) e conteúdo de aprendizagem (ELCR), com multiseleção de vínculos.
// Gestão curricular: atalho "Novo currículo" com tipo de módulo (TMOD), tipo de
// período (TPER), currículo (CCLO), vínculos por unidade curricular, pré-requisitos,
// tipo de avaliação (TAVA) e avaliação (AAPR).
// Gestão curricular: atalho "Novo projeto pedagógico" (PPCS) com currículos e
// perfis de egresso em JSON.
// Gestão curricular: atalho "Novo curso acadêmico" com tipo de curso (TCSO) e
// curso (CRSO) vinculado a projeto pedagógico, turma e especialidade.
// Gestão curricular: data de início obrigatória no currículo (CCLO) e coluna
// na lista, ordenada pela data.
// Código automático preservado na edição em todos os cadastros (a numeração
// não avança ao editar) e sem sobrescrita por resposta atrasada na tela.
// Currículo: pré-requisitos passam a ser da unidade curricular vinculada
// (campo prerequisitoids no vínculo) e saem do currículo.
// Curso acadêmico: escolha do tipo de curso (tipoid) no cadastro do curso.
// Currículo: índice único (curriculoid, unidadecurricularid) no vínculo, para o
// banco recusar unidade repetida no mesmo currículo.
// Gestão curricular: Design da unidade curricular vira mapa curricular interativo
// (canvas com nós, vínculos e painel de propriedades) no lugar do formulário em etapas.
// Mapa curricular passa a usar o Svelte Flow (@xyflow/svelte) no canvas.
// Gestão curricular: exportação CSV e upload em massa do currículo (tipo, unidade,
// ementa e elemento) pelas ações exportar/modelo/previa/importar.
// Gestão curricular: cursos e projetos pedagógicos em um fluxo só, com vínculo
// próprio (curso, projeto, currículo, perfil, turmas e especialidades).
// Competências e perfis saem da Gestão curricular e viram atalho da Gestão de
// serviços (tipo de competência, competência e perfil no mesmo drawer).
// Funções e contextos também migram para a Gestão de serviços, com detalhe
// próprio (`funcao_detalhar`) e as etapas Função operacional e Contexto.
// Gestão curricular: Design do currículo vira mapa completo (currículo, vínculo,
// tipos de módulo/período, pré-requisitos, avaliação e tipo de avaliação).
// Gestão de serviços: atalho "Nova programação" (tipo de agenda, agenda, modelo
// de horário e a programação com dias, eventos e unidades curriculares).
// Gestão de serviços: atalho "Nova publicação" (tipo TPBL com fila de tarefas,
// modelo MPBL com campos configuráveis e publicação PBLC) e o boletim de Caixas
// com as publicações arquivadas.
// Publicação por template: modelo com frase {{tokens}} e slots tipados, post
// com texto renderizado + JSON dos valores e entrega no Boletim pela caixa
// (origem/origemid), somente depois do arquivamento.
// Lista de presença: tipo (TLPR) com tempo limite, motivo (MTLP) e lista
// (LTPR) vinculada aos eventos da programação, com presença e motivo por
// estudante, primeiro responsável escolhido e parecer no fluxo de caixas.
// Publicação: slot de unidades curriculares para a designação docente em vigor.
// Programação: calendário mostra também os eventos existentes no Moodle.
// Programação: uma única programação por agenda, criada junto com a agenda;
// a 4.ª etapa passa a editar a programação da agenda, carregando os eventos.
// Caixa: os motivos de ausência vêm no detalhe autorizado pela caixa (o
// estudante responsável não tem a capability view).
// Análise e Arquivo: atalhos próprios para a lista de presença, separada da
// enquete nas duas telas.
// Edição de programação: desmarcar um dia não apaga mais os eventos dele
// (remarcar devolvia o dia vazio e o salvamento gravava sem os eventos) e o
// calendário mostra a quantidade de eventos do dia mesmo desmarcado.
// Cadastrados da lista de presença: a etapa Motivo preenche a tabela de motivos
// (a checagem pela chave `tipos`, que sempre vem na listagem, deixava vazio).
// Nova lista de presença: o evento mostra o nome da unidade curricular da
// docência em vigor, não o nome do curso do Moodle.
// Edição de programação: Salvar evento no diálogo do dia também abre a
// confirmação de gravação da programação da agenda.
// Publicação: as linhas da frase passam a ser explícitas (pessoa + cargo +
// unidade na mesma linha), sem pareamento por posição entre multiselects.
// Auditoria: a trilha grava a entidade única da tabela (enquete_tipo,
// agenda_tipo, publicacao_modelo...), para o histórico não misturar cadastros
// distintos que usavam 'tipo'/'modelo'/'vinculo'.
// Privacidade: os valores das publicações entram nos metadados, na exportação
// e na exclusão de dados do usuário (as linhas dele saem e o texto é refeito).
// Relatório: resumo de enquetes filtra a modalidade (publicação usa `modeloid` de
// outra tabela e podia aparecer no relatório e nos totais de Análise).
// Lista de presença: tipo e tempo limite gravados na mesma transação.
// Enquete: exclusão limpa a tabela satélite da modalidade (post/lista).
// Privacidade: tarefa e etapa do fluxo são anonimizadas, não apagadas, para não
// destruir a fila dos tipos nem travar as enquetes em andamento.
// Limpeza: métodos e ações de API sem uso, strings mortas e recarga dupla das
// listas de Cadastrados; mapa de auditoria do informe no detalhe.
// Comum: remoção de id em coluna JSON e nomes de usuários em um só lugar.
// Desempenho: etapas filtradas pelas enquetes da caixa/análise e snapshot só dos
// grupos citados, sem varrer as tabelas inteiras.
// Padronização: mês do calendário em lib/datas, token de cor no lugar de #fff,
// erro de leitura das listas no toast e título do drawer sem cadeia de ternários.
// Auditoria da revisão: lista de presença usa a string usuario_removido (não
// texto fixo em pt) e o item de arquivamento pendente da Caixa passa a ter as
// mesmas chaves dos demais itens, com respondida/analise reais.
// Desempenho: o resumo de enquetes aceita recorte por id (a Análise pede só as
// enquetes do analista) e o Arquivo deriva podearquivar do fluxo já carregado,
// em vez de uma consulta de etapa por linha.
// Padronização do marcador de conteúdo ausente: as telas usam SEM_DATA de
// lib/datas em vez de literal '—' próprio (124 literais em 27 arquivos).
// Refatoração: grade do mês em lib/CalendarioMes (programação e lista de
// presença) e editor da fila de tarefas em FilaTarefas (informe, publicação e
// lista de presença) — uma implementação por tela, sem markup copiado.
// Informe: Editar (descrição e anexo, preservando código, tipo e fluxo) e
// Excluir na lista de Cadastrados, com informe_excluir na API e limpeza do
// anexo, das caixas, dos pareceres e das etapas.
// Boletim: o antigo "feed" de publicações arquivadas passou a se chamar
// "boletim" (API, serviço, valores da coluna `caixa` e tela de Caixas), com o
// passo de migração das linhas já gravadas no upgrade.
// Contexto de emprego: competências escolhidas em multiselect com consulta
// (coluna competenciaids), na cascata da exclusão da competência e no CSV da etapa.
// Currículo: etapa Tipo de conteúdo de aprendizagem (TCAP) e o multiselect de
// tipos no conteúdo de aprendizagem (coluna tipoconteudoids).
// Competências e perfis: etapas Tipo de função (TFCG) e Função cognitiva (FCOG),
// com a seleção única do tipo de função no dropdown com consulta.
// Detalhe da enquete na Gestão de serviços: o drawer pedia a entidade 'tipo' para
// modelo e enquete (mostrava outro cadastro ou "Tipo ou modelo inexistente").
// Enquete: quem entra no grupo depois do encaminhamento recebe as enquetes ainda
// respondíveis ao salvar o grupo (entrega de novos membros na mesma transação).
// Enquete: quem sai do grupo antes de responder perde o convite na caixa, sem
// mexer na resposta já dada nem na entrada de trabalho da análise.
// Análise de informe: dois botões — Análise (modal com descrição, anexo e
// usuários do fluxo) e Detalhes (drawer da direita com fluxo e histórico).
// Análise: a mesma separação em publicação e lista de presença (a enquete continua
// com um único Detalhes no modal central).
// Análise da lista de presença: o parecer deixa de bloquear Concluir análise (o
// backend já o trata como opcional nessa modalidade).
// Análise da lista de presença: o modal usa a altura disponível e o corpo
// (.sys-card-body) ocupa o tamanho inteiro, rolando por dentro.
// O mesmo modal de altura cheia vale para as análises de informe e publicação,
// e também na análise de enquete.
// Análise: o modal usa o cabeçalho da faixa escura (com o Fechar no canto) e os
// "Participantes do fluxo" saem do modal para o drawer Detalhes.
// Análise: código e tipo só no cabeçalho do modal, corpo do modal com 100% da
// largura e a enquete segue o padrão das demais (botões Análise e Detalhes).
// Arquivo (ODT) e anexo do informe: os endpoints carregam a filelib, sem a qual
// file_get_unused_draft_itemid() não existe e a análise caía no erro genérico.
// Análise: as informações de Usuários (envio e etapa atual) saem do modal
// central e ficam na seção própria do drawer Detalhes; os Pareceres vão para o
// fim do modal, depois do que se analisa.
// Gestão de serviços: seção Acesso no fluxo de informe (ícone próprio na
// sidebar), com o formulário alternativo de envio — tipo, descrição e anexo
// opcional — que encaminha o informe ao fluxo do tipo escolhido.
// Corpo docente: nova seção no menu e no cartão da Principal, com o
// classificador de itens avaliativos (questões do Moodle relacionadas a até
// quatro funções cognitivas e a até quatro conteúdos de aprendizagem).
// Função cognitiva ganhou o campo sigla (até 8 caracteres), exibido na lista,
// no detalhe e no formulário do cadastro.
// Grupos, turmas, subturmas, setores, cargos, funções operacionais, contextos de
// emprego, competências e perfis também ganharam o campo sigla (até 8 caracteres).
// Acesso do informe: a escolha do tipo deixa de ser cartões de rádio e passa a
// ser um dropdown; os atalhos "Novos setores e cargos" e "Novos quadros e
// especialidades" renomeiam a estrutura organizacional e as especialidades.
// Acesso da enquete: a seção Acesso também existe no fluxo "Nova enquete", com
// o formulário alternativo de envio (tipo, modelo, título, grupos, datas e
// anonimato) que encaminha a enquete ao fluxo do tipo escolhido.
// Classificador de itens avaliativos: as funções cognitivas passam a aparecer
// pela sigla (o código fica só como reserva quando a sigla está vazia).
// Relatório de informe: KPIs (total, em andamento, arquivados e tempo médio),
// gráficos por tipo/situação/volume mensal/progresso médio, filtros de período,
// anexo, etapa atual e busca, progresso e tempo na etapa na tabela e métricas de
// tempo do fluxo no detalhe (o resumo ganhou arquivadaem, etapaemt e timeconcluido).
// Gestão curricular: a seção Gestão pedagógica passa a se chamar Gestão
// curricular e a página exposta na URL vira gestaocuricular.php (a chave
// interna `gestaopedagogica`, o bundle e as strings continuam os mesmos).
// Publicação: a seção Acesso abre o formulário alternativo de envio da
// publicação (modelo, tokens e linhas pareadas), com as regras de preenchimento
// em publicacao.ts compartilhadas com Nova publicação.
// Relatório de enquetes: KPIs (total, em andamento, arquivadas, taxa média e
// respostas totais), gráficos de taxa por enquete, tipo, volume de respostas e
// situação, filtros de período, anônima, taxa mínima e busca, progresso com faixa
// semafórica na tabela e indicadores/gráfico por pergunta no detalhe (o resumo e
// o detalhe da enquete ganharam timecreated e arquivadaem).
// Schema: o passo 2026102656 cria as tabelas do fluxo de tarefas (enquete_tarefa,
// enquete_etapa), o parecer e a auditoria, além dos campos de arquivamento da
// enquete (arquivadaem, arquivadapor). Sem ele, instalações já existentes subiam
// com o schema incompleto e a navegação quebrava com "Erro ao ler a base de dados".
// Programação: a seção Acesso abre um formulário próprio de criação da
// programação (agenda, modelo de horários, unidades curriculares por evento e dias
// no calendário, com aviso de substituição quando a agenda já tem programação), no
// padrão do Acesso do informe.
// Relatório de publicações: KPIs (total, em andamento, arquivadas, pareceres
// médios e tempo médio), gráficos por tipo/situação/volume mensal/tempo até o
// arquivamento, filtros de período, texto, etapa atual e busca, progresso do
// fluxo e tempo na etapa na tabela e métricas de tempo no detalhe (o resumo
// ganhou arquivadaem, etapaemt, timeconcluido e as etapas do fluxo).
// Relatório de enquetes: KPI de tempo médio no fluxo (da criação ao
// arquivamento), fechando os indicadores no mesmo padrão dos informes e das
// publicações, e botão Exportar CSV da lista de publicações já filtrada.
// Relatório de listas de presença: KPIs (total, em andamento, arquivadas,
// estudantes e eventos somados), gráficos por tipo/situação/volume mensal e
// progresso médio, filtros de período, etapa atual, mínimos de estudantes e
// eventos e busca, progresso do fluxo e tempo na etapa na tabela, além da
// presença no detalhe (presentes, ausentes, ausências com motivo, taxa, donut,
// filtro por presença, busca de estudante e CSV só dos estudantes visíveis).
// Relatório de enquetes e de informes: exportação CSV da lista já filtrada,
// com o mesmo recorte da tabela, e no de enquetes as colunas de progresso do
// fluxo e tempo na etapa (o resumo das enquetes ganhou as etapas do fluxo).
// Gestão de serviços: o passo Vínculo de "Novos setores e cargos" dá lugar a
// Ação (nome, sigla, código automático ACAO + 4 números editável e descrição), e
// o atalho e o título do drawer passam a "Novos setores, cargos e ações".
// Programação: o Acesso deixa de criar uma programação nova — escolher a agenda
// abre a Edição de programação dela com os dias e eventos já gravados, com
// edição do evento, inclusive das unidades curriculares vinculadas.
// Lista de presença: a seção Acesso ganha o formulário alternativo de envio
// (dados, eventos, estudantes e observações numa tela só), no desenho do Acesso
// do informe, sem etapas e sem receber as listas já cadastradas.
// Quadros e especialidades: campo sigla (até 8 caracteres) no cadastro, na lista
// e no detalhe, como nos demais itens da estrutura organizacional.
// Relatório de programação: atalho próprio no cartão de Relatórios, com KPIs,
// gráficos (tipo de agenda, dias por mês, eventos por dia da semana e unidades),
// filtros de tipo/agenda/modelo/período/busca, tabela e detalhe com calendário,
// dias/eventos, unidades e CSV.
// Relatório de cursos: atalho próprio com KPIs (cursos, vínculo completo, PPC,
// currículos e unidades), gráficos (tipo, cobertura do vínculo e carga horária),
// filtros de tipo/vínculo/projeto/currículo/busca, tabela e detalhe em seções
// (resumo, PPC, currículo, unidades com ementas/conteúdos/competências,
// avaliações, perfil/turmas/especialidades e mapa de pré-requisitos).
// Publicação: o slot de texto livre dá lugar ao slot de ações (`acoes`), uma
// lista pareada por índice vinda de "Novos setores, cargos e ações", com o
// upgrade convertendo template e slots dos modelos existentes.
// Grupos e turmas: a seleção de grupos da turma (e de turmas da subturma) é
// recarregada depois de salvar, sem precisar reabrir o drawer, e o atalho passa
// a "Novos grupos, turmas e subturmas".
// Relatório de enquetes: filtro por modelo, seleção de várias enquetes do mesmo
// modelo e CSV em matriz (uma coluna por pergunta e uma linha por resposta).
// Dashboard: nova seção em página cheia, com KPIs, gráficos, atalhos para os
// relatórios (relatorio.php?modo=...), fluxos pendentes e alertas, alimentada
// pelo endpoint único dashboard_resumo.
// Dashboard e classificador de itens avaliativos deixam de ser seções: o painel
// executivo vira card do Relatório, abaixo do divisor que separa os atalhos
// dos relatórios do próprio painel, e o classificador passa a ser um fluxo do
// drawer da Gestão de serviços (sem seção própria). As seções Dashboard e
// Corpo docente, suas páginas, bundles e strings saem do plugin.
$plugin->version   = 2026102670;
$plugin->requires  = 2024100700;
$plugin->maturity  = MATURITY_ALPHA;
$plugin->release   = '0.4.0';
