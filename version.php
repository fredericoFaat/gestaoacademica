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
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$plugin->component = 'local_gestaoacademica';
// Categoria de legenda: o cadastro Categoria_de_legenda_ agrupa as legendas e
// cada legenda passa a ter uma categoria. As categorias de sistema "Motivos de
// ausência" e "Fatos observados" alimentam a lista de presença e o diário de
// instrução; a instalação e o upgrade criam as duas e levam as legendas
// existentes para a categoria da marcação que já tinham.
// Modalidade de informe: escolha dos perfis que veem a modalidade para ser
// escolhida (`perfis` em `_informe_modalidade_texto`, vazio = todos); a escolha
// do informe filtra a lista e o CSV da etapa leva a coluna `perfis`.
// Modalidade de enquete e de aviso: a mesma escolha de perfis (`perfis` em
// `_enquete_modalidade`/`_publicacao_modalidade`, vazio = todos), com a lista de
// escolha filtrada e a coluna `perfis` nos dois CSVs. O envio de informe recusa
// modalidade fora do perfil de quem encaminha (`erro_modalidade_informe_fora_do_perfil`).
// Modalidade de competência (Modalidade_de_competência_): novo cadastro do grupo
// Cadastros, com Título editável, sigla/descrição opcionais, CSV e exclusão em lote.
// A competência passa a escolher as suas modalidades no próprio cadastro.
// Perfil cognitivo: os cards (paineis/Cartao) viram accordion —
// o título é o resumo e o conteúdo abre/fecha; as demais telas seguem iguais.
// Relatório de enquetes: filtros, indicadores e gráficos passam a morar no mesmo
// card, recolhível pelo accordion (o restante da tela não muda).
// Análise e Detalhes da enquete anônima: as respostas aparecem (resposta a
// resposta) sem identificar o respondente, no lugar de esconder a lista
// inteira (analise_resultado passa a devolver as respostas da anônima).
// Enquete: o rótulo (texto de apoio) não conta como pergunta — a quantidade
// mostrada na modalidade (lista, etapa e Acesso) e a numeração das perguntas
// (formulário, resposta da Caixa, relatório e detalhe) ignoram os rótulos.
// Relatório: os indicadores por modalidade e os do Painel cognitivo passam a
// usar o tile compartilhado paineis/Kpi.svelte, e os blocos inline de detalhe
// do RelatoriosPainel também (os seletores órfãos daquele estilo saem junto).
// Relatório detalhado: KPIs e gráficos por modalidade extraídos para
// paineis/Kpis*.svelte (as classes gs-kpi*/gs-grafico* do estilo do pai
// passam a :global, para atingir os componentes filhos).
// Arquivamento: enquete pendente até o arquivista finalizar (campos arquivadaem e arquivadapor).
// Tabelas de enquete (tipo, modalidade e enquete) e confirmação sem senha no fluxo de enquetes.
// Estrutura organizacional: tabelas setor, cargo e vínculo.
// Enquete: cargo do tipo passa a ser o id do cargo da estrutura organizacional.
// Caixas de enquete: caixa por usuário e histórico simples de movimentações.
// Reentrega (backfill) das enquetes existentes nas caixas e resposta com validação da modalidade.
// Janela de resposta (datainicio/datafim) validada na listagem e na resposta.
// Esc em camadas (diálogo → detalhe → drawer) e detalheAberto sem vazamento.
// CSV: leitura com , ou ; e exportação/modalidade com ; (Excel pt-BR).
// Privacidade: provider de metadados das tabelas com referências a usuários.
// Drawer: etapas e Voltar/Próximo persistentes nas três seções e tooltip acima do seletor de arquivo.
// Drawer: botão Fechar no canto direito, dentro/sobre a faixa escura do cabeçalho.
// Estrutura organizacional: detalhar, editar e excluir setor, cargo e vínculo.
// Enquetes: título da etapa (gs-passo-titulo) no formulário do drawer.
// Detalhe: o fundo escuro do drawer esquerdo permanece visível ao abrir o detalhe à direita.
// Turma: grupos e turmas do formulário convertidos para id/nome (o filtro mostrava opções vazias).
// Auditoria: confirmação em todo Salvar e trilha encadeada por SHA-256 das gravações.
// Detalhe: clique no fundo do drawer não fecha o detalhe (só Fechar e Esc) e AGENTS.md sem senha.
// Enquetes: editar, detalhar e excluir tipo, modalidade e enquete; selects com bind:value (um clique).
// Caixa: uma linha por usuário e por caixa (o analista que respondeu também recebe a análise).
// Caixa: bloqueia a segunda resposta e marca "Em análise" a entrada de quem já respondeu.
// Enquete: detalhes (membros e coortes) dos grupos selecionados no passo Enquete.
// Relatórios: nova seção no menu com o botão "Relatório de enquetes" (ainda sem ação).
// Relatórios: drawer com as respostas obtidas (enquete, tipo, modalidade, respondente e perguntas).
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
// CSV por etapa: modalidade, prévia, importação e exportação para as nove entidades do plugin.
// Limpeza de legado: sem migrações/backfills, sem compatibilidade antiga de CSV/API.
// Informe: tipo próprio (TIFM), envio com anexo (IFME) e o mesmo fluxo de tarefas/caixas.
// Informe: atalho e etapas na Gestão de serviços, com a fila editável e o anexo.
// Especialidade: atalho com as etapas Quadro e Especialidade, códigos Quadro_/Especialidade_
// e seleção múltipla de quadros (tabelas quadro e especialidade).
// Gestão curricular: seção própria com o fluxo Tipo de competência (TCMP) e
// Competência (COMP), ligada a um único tipo.
// Gestão curricular: perfil (Perfil_de_egresso_) com multiseleção de competências e atalho
// "Novas competências e perfis".
// Gestão curricular: função operacional (FOOP) e contexto ocupacional (CXEP),
// com multiseleção de especialidades e funções.
// Gestão curricular: tipo de unidade didática (Tipo_de_unidade_), unidade (UCLR), ementa
// (Ementa_) e conteúdo curricular (Conteúdo_curricular_), com multiseleção de vínculos.
// Gestão curricular: atalho "Novo currículo" com módulo (Módulo_), tipo de
// período (Período_), currículo (Currículo_), vínculos por unidade didática, pré-requisitos,
// tipo de avaliação (Tipo_de_avaliação_) e avaliação (Avaliação_).
// Gestão curricular: atalho "Novo projeto pedagógico" (Projeto_) com currículos e
// perfis por competências em JSON.
// Gestão curricular: atalho "Novo curso acadêmico" com tipo de curso (Tipo_de_curso_) e
// curso (Curso_) vinculado a projeto pedagógico, turma e especialidade.
// Gestão curricular: data de início obrigatória no currículo (Currículo_) e coluna
// na lista, ordenada pela data.
// Código automático preservado na edição em todos os cadastros (a numeração
// não avança ao editar) e sem sobrescrita por resposta atrasada na tela.
// Currículo: pré-requisitos passam a ser da unidade didática vinculada
// (campo prerequisitoids no vínculo) e saem do currículo.
// Curso acadêmico: escolha do tipo de curso (tipoid) no cadastro do curso.
// Currículo: índice único (curriculoid, unidadecurricularid) no vínculo, para o
// banco recusar unidade repetida no mesmo currículo.
// Gestão curricular: Design da unidade didática vira mapa curricular interativo
// (canvas com nós, vínculos e painel de propriedades) no lugar do formulário em etapas.
// Mapa curricular passa a usar o Svelte Flow (@xyflow/svelte) no canvas.
// Gestão curricular: exportação CSV e upload em massa do currículo (tipo, unidade,
// ementa e elemento) pelas ações exportar/modalidade/previa/importar.
// Gestão curricular: cursos e projetos pedagógicos em um fluxo só, com vínculo
// próprio (curso, projeto, currículo, perfil, turmas e especialidades).
// Competências e perfis saem da Gestão curricular e viram atalho da Gestão de
// serviços (tipo de competência, competência e perfil no mesmo drawer).
// Funções e contextos também migram para a Gestão de serviços, com detalhe
// próprio (`funcao_detalhar`) e as etapas Função operacional e Contexto.
// Gestão curricular: Design do currículo vira mapa completo (currículo, vínculo,
// tipos de módulo/período, pré-requisitos, avaliação e tipo de avaliação).
// Gestão de serviços: atalho "Nova programação" (tipo de agenda, agenda, modalidade
// de horário e a programação com dias, eventos e unidades didáticas).
// Gestão de serviços: atalho "Novo aviso" (tipo TPBL com fila de tarefas,
// modalidade MPBL com campos configuráveis e aviso Aviso_) e o boletim de Caixas
// com os avisos arquivados.
// Aviso por template: modalidade com frase {{tokens}} e slots tipados, post
// com texto renderizado + JSON dos valores e entrega no Avisos pela caixa
// (origem/origemid), somente depois do arquivamento.
// Lista de presença: tipo (TLPR) com tempo limite, motivo (MTLP) e lista
// (LTPR) vinculada aos eventos da programação, com presença e motivo por
// estudante, primeiro responsável escolhido e parecer no fluxo de caixas.
// Aviso: slot de unidades didáticas para a designação docente em vigor.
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
// Nova lista de presença: o evento mostra o nome da unidade didática da
// docência em vigor, não o nome do curso do Moodle.
// Edição de programação: Salvar evento no diálogo do dia também abre a
// confirmação de gravação da programação da agenda.
// Aviso: as linhas da frase passam a ser explícitas (pessoa + cargo +
// unidade na mesma linha), sem pareamento por posição entre multiselects.
// Auditoria: a trilha grava a entidade única da tabela (fluxo_tipo,
// agenda_tipo, publicacao_modalidade...), para o histórico não misturar cadastros
// distintos que usavam 'tipo'/'modalidade'/'vinculo'.
// Privacidade: os valores dos avisos entram nos metadados, na exportação
// e na exclusão de dados do usuário (as linhas dele saem e o texto é refeito).
// Relatório: resumo de enquetes filtra a modalidade (aviso usa `modalidadeid` de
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
// presença) e editor da fila de tarefas em FilaTarefas (informe, aviso e
// lista de presença) — uma implementação por tela, sem markup copiado.
// Informe: Editar (descrição e anexo, preservando código, tipo e fluxo) e
// Excluir na lista de Cadastrados, com informe_excluir na API e limpeza do
// anexo, das caixas, dos pareceres e das etapas.
// Avisos: o antigo "feed" de avisos arquivados passou a se chamar
// "boletim" (API, serviço, valores da coluna `caixa` e tela de Caixas), com o
// passo de migração das linhas já gravadas no upgrade.
// Contexto ocupacional: competências escolhidas em multiselect com consulta
// (coluna competenciaids), na cascata da exclusão da competência e no CSV da etapa.
// Currículo: etapa Tipo de conteúdo curricular (Tipo_de_conteúdo_) e o multiselect de
// tipos no conteúdo curricular (coluna tipoconteudoids).
// Competências e perfis: etapas Tipo de função (TFCG) e Função cognitiva (Função_cognitiva__),
// com a seleção única do tipo de função no dropdown com consulta.
// Detalhe da enquete na Gestão de serviços: o drawer pedia a entidade 'tipo' para
// modalidade e enquete (mostrava outro cadastro ou "Tipo ou modalidade inexistente").
// Enquete: quem entra no grupo depois do encaminhamento recebe as enquetes ainda
// respondíveis ao salvar o grupo (entrega de novos membros na mesma transação).
// Enquete: quem sai do grupo antes de responder perde o convite na caixa, sem
// mexer na resposta já dada nem na entrada de trabalho da análise.
// Análise de informe: dois botões — Análise (modal com descrição, anexo e
// usuários do fluxo) e Detalhes (drawer da direita com fluxo e histórico).
// Análise: a mesma separação em aviso e lista de presença (a enquete continua
// com um único Detalhes no modal central).
// Análise da lista de presença: o parecer deixa de bloquear Concluir análise (o
// backend já o trata como opcional nessa modalidade).
// Análise da lista de presença: o modal usa a altura disponível e o corpo
// (.sys-cartao-corpo) ocupa o tamanho inteiro, rolando por dentro.
// O mesmo modal de altura cheia vale para as análises de informe e aviso,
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
// quatro funções cognitivas e a até quatro conteúdos curriculares).
// Função cognitiva ganhou o campo sigla (até 8 caracteres), exibido na lista,
// no detalhe e no formulário do cadastro.
// Grupos, turmas, subturmas, setores, cargos, funções operacionais, contextos de
// emprego, competências e perfis também ganharam o campo sigla (até 8 caracteres).
// Acesso do informe: a escolha do tipo deixa de ser cartões de rádio e passa a
// ser um dropdown; os atalhos "Novos setores e cargos" e "Novos quadros e
// especialidades" renomeiam a estrutura organizacional e as especialidades.
// Acesso da enquete: a seção Acesso também existe no fluxo "Nova enquete", com
// o formulário alternativo de envio (tipo, modalidade, título, grupos, datas e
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
// Aviso: a seção Acesso abre o formulário alternativo de envio da
// aviso (modalidade, tokens e linhas pareadas), com as regras de preenchimento
// em publicacao.ts compartilhadas com Novo aviso.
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
// programação (agenda, modalidade de horários, unidades didáticas por evento e dias
// no calendário, com aviso de substituição quando a agenda já tem programação), no
// padrão do Acesso do informe.
// Relatório de avisos: KPIs (total, em andamento, arquivadas, pareceres
// médios e tempo médio), gráficos por tipo/situação/volume mensal/tempo até o
// arquivamento, filtros de período, texto, etapa atual e busca, progresso do
// fluxo e tempo na etapa na tabela e métricas de tempo no detalhe (o resumo
// ganhou arquivadaem, etapaemt, timeconcluido e as etapas do fluxo).
// Relatório de enquetes: KPI de tempo médio no fluxo (da criação ao
// arquivamento), fechando os indicadores no mesmo padrão dos informes e das
// avisos, e botão Exportar CSV da lista de avisos já filtrada.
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
// Ação (nome, sigla, código automático Ação_ + 4 números editável e descrição), e
// o atalho e o título do drawer passam a "Novos setores, cargos e ações".
// Programação: o Acesso deixa de criar uma programação nova — escolher a agenda
// abre a Edição de programação dela com os dias e eventos já gravados, com
// edição do evento, inclusive das unidades didáticas vinculadas.
// Lista de presença: a seção Acesso ganha o formulário alternativo de envio
// (dados, eventos, estudantes e observações numa tela só), no desenho do Acesso
// do informe, sem etapas e sem receber as listas já cadastradas.
// Quadros e especialidades: campo sigla (até 8 caracteres) no cadastro, na lista
// e no detalhe, como nos demais itens da estrutura organizacional.
// Relatório de programação: atalho próprio no cartão de Relatórios, com KPIs,
// gráficos (tipo de agenda, dias por mês, eventos por dia da semana e unidades),
// filtros de tipo/agenda/modalidade/período/busca, tabela e detalhe com calendário,
// dias/eventos, unidades e CSV.
// Relatório de cursos: atalho próprio com KPIs (cursos, vínculo completo, PPC,
// currículos e unidades), gráficos (tipo, cobertura do vínculo e carga horária),
// filtros de tipo/vínculo/projeto/currículo/busca, tabela e detalhe em seções
// (resumo, PPC, currículo, unidades com ementas/conteúdos/competências,
// avaliações, perfil/turmas/especialidades e mapa de pré-requisitos).
// Aviso: o slot de texto livre dá lugar ao slot de ações (`acoes`), uma
// lista pareada por índice vinda de "Novos setores, cargos e ações", com o
// upgrade convertendo template e slots das modalidades existentes.
// Grupos e turmas: a seleção de grupos da turma (e de turmas da subturma) é
// recarregada depois de salvar, sem precisar reabrir o drawer, e o atalho passa
// a "Novos grupos, turmas e subturmas".
// Relatório de enquetes: filtro por modalidade, seleção de várias enquetes do mesmo
// modalidade e CSV em matriz (uma coluna por pergunta e uma linha por resposta).
// Dashboard: nova seção em página cheia, com KPIs, gráficos, atalhos para os
// relatórios (relatorio.php?modo=...), fluxos pendentes e alertas, alimentada
// pelo endpoint único dashboard_resumo.
// Dashboard e classificador de itens avaliativos deixam de ser seções: o painel
// executivo vira card do Relatório, abaixo do divisor que separa os atalhos
// dos relatórios do próprio painel, e o classificador passa a ser um fluxo do
// drawer da Gestão de serviços (sem seção própria). As seções Dashboard e
// Corpo docente, suas páginas, bundles e strings saem do plugin.
// Informe: modalidade de check-list (tabela _informe_modalidade, código MCLS) como etapa
// do fluxo (tipo → modalidade → informe). O informe guarda a modalidade escolhida e copia
// os itens no encaminhamento (snapshot), marcados pelo responsável da etapa atual.
// Lista de informes (Cadastrados): coluna com a modalidade de check-list escolhida.
// Caixa: análise e arquivamento concluídos nos apps embutidos recarregam entrada e
// saída na hora, e os selos do informe abrem "Análise de informe"/"Arquivo de informe"
// (caixa_listar passa a dizer quem tem etapa de análise/arquivamento em cada item).
// Gestão de serviços: etapa Certificações em "Novos quadros, especialidades e
// certificações" (tabela _certificacao, código Certificação_, sigla de até 8 caracteres).
// Informe analisado: a check-list fecha na conclusão da análise e o
// arquivamento passa a vê-la somente leitura (marcação só na etapa de análise).
// Análise e Arquivo deixam de ser seções: os oito atalhos (quatro modalidades
// em cada) passam ao cartão do Relatório, em dois grupos abaixo dos relatórios,
// com os mesmos apps embutidos. As páginas analise.php/arquivo.php, os bundles
// analises/arquivo e os atalhos de menu saem do plugin.
// Caixa de saída: os selos "Analisada" e "Arquivada" abrem os drawers de
// análise/arquivo em qualquer modalidade (a enquete segue o padrão do informe).
// Relatório: o boletim filtra por modalidade, os atalhos de Análise/Arquivo de
// enquete ficam no Dashboard e o cartão ganha os relatórios de
// neuroaprendizagem (com parecer próprio) e de questionários.
// Padronização: privacidade cobre _acao e _conteudo_aprendizagem_tipo, serviços
// delegam a comum::salvar_registro(), guarda de geração do código nos seis
// formulários que faltavam e regras compartilhadas de CSS no tema.
// Serviços: nome, código e unicidade do cadastro simples saem de
// comum::registro_cadastro() (estrutura, grupos, tipos do fluxo e projetos).
// Gestão curricular: atalho "Avaliação da aprendizagem" (notas por unidade e
// por avaliação, com réplica da atividade do livro de notas do curso Moodle).
// Gestão: a seção Gestão de serviços vira Gestão (gestao.php, chave `gestao`,
// bundle `gestao`) e a gestão curricular inteira passa para o mesmo drawer — a
// seção Gestão curricular, a página gestaocuricular.php e o bundle
// gestaopedagogica saem do plugin. A home da Gestão fica com três grupos:
// serviços, cadastros e curricular.
// Itens avaliativos e neuroaprendizagem: o classificador de itens avaliativos
// passa a dividir a sidebar com as atividades especializadas (unidade
// curricular → curso do Moodle vinculado → quizzes e lessons, na tabela
// _neuro_atividade, passo 2026102685).
// Gestão e auditoria: com manage, as listas de Análise e de Arquivo e os seus
// detalhes trazem todas as enquetes da modalidade, não só as etapas do próprio
// usuário (a conclusão da etapa continua sendo de quem é o responsável).
// CSV: as sete etapas do currículo (módulo, período, currículo, vínculo,
// pré-requisito, tipo de avaliação e avaliação), as quatro de cursos e projetos
// pedagógicos (tipo, curso, projeto e vínculo do curso) e as três da lista de
// presença (tipo, motivo e lista) ganham arquivo de exemplo, Exportar CSV e
// Upload em massa — que herda o arrastar e soltar do componente compartilhado.
// O vínculo do currículo e o do curso são acrescentados ao arquivo existente,
// sem apagar os vínculos que não estão nele.
// Cargo vira ocupação em todo o plugin: a tabela do cadastro é renomeada
// (_ocupacao), o vínculo troca cargoids por ocupacaoids, nasce o perfil
// ocupacional (ocupação + competências + certificações) e o contexto ocupacional
// passa a escolher ocupações, no atalho "Novos setores, ocupações, ações, perfil e
// contextos ocupacionais". A função operacional sai com o atalho "Novas funções
// e contextos": a tabela é apagada e o contexto passa a morar no serviço da
// estrutura. O slot de aviso `cargos` vira `ocupacoes` nas modalidades gravados.
// Relatório: os relatórios de modalidade (enquete, informe, aviso, lista de
// presença, programação e cursos) abrem em modal central, com o detalhe da
// direita dentro do diálogo.
// Detalhes somente para a gestão (manage): as listas, a Caixa, a Análise, o
// Arquivo e o Relatório deixam de mostrar o botão para quem só tem view — e a
// gestão passa a ler o histórico de qualquer registro, mesmo sem caixa ou etapa
// nele (caixa_historico com vertudo).
// Caixas: código fora da lista (a enquete é identificada pelo título e período e
// o informe pela descrição) e os usuários do grupo aparecem ao selecioná-lo na
// nova enquete.
// Aviso: modalidade de check-list do informe, escolhido na etapa e no Acesso e
// copiado no snapshot (_enquete.informemodalidadeid/checklist); o responsável pela
// análise marca e o Arquivo, a Caixa, o detalhe e o Relatório só leem. As funções
// da check-list saem de informes para `tarefas` e a ação da API passa a ser
// `checklist_atualizar`, comum às duas modalidades.
// Programação: o calendário não exibe mais os eventos do Moodle (a leitura
// programacao_eventos_moodle sai da API) e o dia atual fica marcado na grade.
// Avisos: paginação de 5 avisos por página, com Anterior/Próxima.
// Lista de presença: o campo Nome sai do formulário e do CSV. O código (LTPR) é
// o rótulo e também o `_enquete.name` — coluna compartilhada com enquete, informe
// e aviso, que não sai do schema; o passo 2026102789 reescreve o nome das
// listas existentes para o código.
// Avaliação da aprendizagem no padrão do kit: os seletores de curso, unidade,
// curso do Moodle, avaliação e atividade deixam de ser desabilitados por lista
// vazia (o daisyUI pinta o texto desabilitado a 20% e a seleção sumia); a lista
// vazia passa a explicar por si, como nos demais cadastros. Os blocos usam
// .gs-fluxo/.gs-campos/.gs-rodape no lugar das classes próprias da tela.
// Relatório: a página passa a ter duas vistas no mesmo endereço — o Dashboard
// (padrão) e o Relatório detalhado, com a sidebar das seções (relatórios de
// modalidade, relatórios por estudante, Análise e Arquivo) que monta os apps
// embutidos e os painéis no lugar, sem drawer nem recarregar a página.
// Avisos: exportação CSV (boletim_exportar) de todas os avisos do boletim
// do usuário, sem seguir o filtro de modalidade nem a paginação do card.
// Caixa: responder vem antes do trabalho — quem é destinatário do grupo e ainda
// não respondeu mantém o botão Responder mesmo quando a etapa atual de
// análise/arquivamento também é dele (`disponivel` deixa de exigir que a etapa
// não seja dele, e o item não aparece mais como "Aguardando análise").
// Caixa: o filtro "Analisada" passa a casar também com as enquetes já
// arquivadas, como o selo cumulativo da linha (os demais filtros já seguiam os
// selos); quem acumula análise e arquivamento mantém a mesma linha na saída.
// Relatório detalhado: o botão Detalhes passa a aparecer para todas as enquetes
// (e as respostas), informes, avisos e listas de presença — é leitura e as
// APIs do detalhe pedem só `view`; Programação e Cursos seguem só com `manage`.
// A sidebar de Análise fica sem o atalho "Análise de informe".
// Relatório: o Dashboard perde os cartões de Análise e de Arquivo das quatro
// modalidades (ficam na sidebar do Relatório detalhado, na Caixa e no cartão de
// quem não tem `view`), e a Análise de enquete mostra o botão Detalhes para o
// analista, inclusive na aba Analisadas.
// Análise: o botão Detalhes sai da regra de `manage` e vale para o analista nas
// quatro modalidades; a sidebar do Relatório detalhado volta a ter o atalho
// "Análise de informe". Likert: os rótulos ganham os pesos 5 a 1
// (`enquetes::PESOS_LIKERT`) e o CSV do resultado de enquete exporta o peso no
// lugar do rótulo.
// Likert na tela: o donut do resultado mostra o peso no rótulo da fatia, a média
// é ponderada pelos pesos e a lista de respostas exibe "(peso N)".
// Gestão: novo atalho "Nova modalidade de fluxo, check-list e legenda" (fluxo
// `informefluxo`), que recebe a Modalidade de fluxo, a Modalidade de check-list, o Tipo de
// legenda (TLEQ) e a Legenda (LEGD); o Novo informe fica só com a etapa Informe.
// O "tipo de informe" passa a se chamar "modalidade de fluxo" em toda a UI, na API
// (`fluxo_tipo_*`), no CSV (`fluxo_tipo`) e no banco: a tabela compartilhada dos
// tipos é renomeada para `local_gestaoacademica_fluxo_tipo`. A modalidade de fluxo
// passa a ser da **modalidade de informe** (MINF, coluna `tipoid`): a etapa Modalidade de
// informe pede o tipo e as etapas Informe e Acesso deixam de pedi-lo, herdando-o
// da modalidade escolhida. Na **aviso** a mudança é a mesma e a etapa **Tipo de
// aviso sai**: a modalidade de aviso escolhe a modalidade de fluxo e os tipos
// TPBL existentes são reclassificados como modalidades de fluxo pelo upgrade; o CSV da
// etapa Tipo de aviso deixa de existir.
// Informe: nova etapa Modalidade de informe (MINF: nome, sigla até 5 e áreas de
// texto nomeadas). O informe escolhe a modalidade, perde a descrição, mantém o tipo
// e o anexo e grava o snapshot das áreas em `_enquete.campos`
// (`informemodalidadetextoid`); as áreas aparecem na Análise, no Relatório e no
// detalhe.
// Enquete e lista de presença seguem o aviso: a **modalidade de enquete**
// escolhe a modalidade de fluxo (coluna `tipoid` em `_enquete_modalidade`) e a etapa Tipo
// de enquete sai; a **lista de presença** escolhe a modalidade de fluxo no próprio
// formulário e a etapa Tipo de lista de presença sai. O motivo de ausência passa
// a ser criado a partir das legendas de um tipo de legenda (`legendaid`) e o
// tempo limite, antes do tipo de lista, sobe para a etapa Motivo de ausência.
// O conteúdo curricular passa a ser marcado como **Te** (teoria) e/ou
// **Pr** (prática): as colunas `teoria`/`pratica` entram no cadastro, no CSV do
// elemento e na coluna do documento ODT da unidade didática.
// Diário de instrução: atalho da Gestão que reaproveita a lista de presença
// (modalidade de fluxo, etapas e caixas) e grava, por estudante, a observação e os
// fatos observados vindos das legendas do tipo de legenda escolhido.
// A nova enquete passa a escolher subturmas (em vez de grupos) e a permitir
// retirar e acrescentar destinatários: as colunas `subturmaids` e `userids`
// guardam o snapshot das subturmas e a lista final de quem recebe.
// Modalidade de enquete: o questionário passa a ter **páginas** (a pergunta leva a
// página no JSON `perguntas`) e o novo tipo de pergunta **Rótulo**, um texto de
// apoio que não pede resposta e não tem alternativas.
// Modalidade de fluxo: o cadastro passa a marcar as **modalidades** que o tipo atende
// (Enquete, Informe, Aviso, Lista de presença e Diário de instrução) em
// `modalidades` (JSON), no lugar da coluna única `modalidade`; os dropdowns de
// cada fluxo só oferecem os tipos da sua modalidade. O **tipo de legenda** (TLEQ)
// perde a sigla — a etapa ficou com nome, código e descrição.
//
// A **modalidade de informe** (MINF) também perde a sigla e ganha descrição (textarea);
// os campos do informe passam a escolher o tipo do campo (textarea ou input) e o
// modalidade vira entidade de CSV (exportação e upload em massa).
// As etapas **Motivo de ausência**, **Lista de presença**, **Modalidade de informe**,
// **Informe**, **Modalidade de enquete**, **Enquete**, **Tipo de agenda**, **Agenda**,
// **Modalidade de horário**, **Edição de programação**, **Modalidade de aviso** e
// **Aviso** levam a lista de cadastrados no fim do próprio formulário Novo:
// a seção **Cadastrados** deixa de existir nesses fluxos (exportação, detalhe,
// edição e exclusão ficam sob o formulário).
//
// A **metodologia didática** (MTDD) grava o passo a passo por uma allow-list de
// tags e atributos (servidor e tela, com a mesma lista), avisa na prévia o que
// foi removido e ganha **Detalhes** somente leitura com o passo a passo
// renderizado, além do histórico de auditoria do registro.
//
// O **diário de instrução** também leva os diários cadastrados no fim da etapa
// Fato observado: a seção **Cadastrados** deixa de existir no fluxo (só a gestão
// curricular a mantém).
//
// Ajustes de tela: o atalho de perfil ocupacional passa a **Novos setores,
// ocupações, ações, perfil e contextos ocupacionais** e o antigo **contexto de
// emprego** vira **contexto ocupacional** em todas as telas. O modal de análise
// da enquete mostra cada resposta em um collapse; a modalidade de informe escolhe o
// modalidade de fluxo e a check-list **sem exibir os códigos**, lista as modalidades de 5
// em 5 e, no informe e no Acesso, mostra a modalidade de fluxo herdado com tarefas e
// responsáveis e exige os campos da modalidade (o Acesso não pede mais Descrição).
// A Caixa identifica o informe pelo **nome da modalidade** e o Arquivo montado nela
// (e no Relatório) libera **Detalhes** para a gestão.
//
// Caixa: a lista de presença não expõe mais o código (`LTPR…`) — ela é
// identificada pela descrição e, sem descrição, pelo nome da modalidade, na
// lista, no drawer de detalhes, no modal de motivos e nos rótulos acessíveis.
//
// Correções de erro e de consulta: id inexistente responde
// `erro_referencia_invalida` (sem vazar a mensagem do dml), o nome da modalidade de
// informe das listagens da Caixa e dos arquivamentos pendentes sai em **uma**
// consulta (antes era uma por linha) e os componentes passam a usar `SEM_DATA`
// e os tokens do tema, sem traço e cor hex soltos.
//
// Diário de instrução com o calendário da lista de presença: escolhido o curso,
// os eventos da programação dele aparecem no mês e os dias escolhidos são
// gravados em `_lista_presenca_evento` (detalhe, CSV e detalhe da Gestão),
// com o modal do dia e as classes de evento/estudante compartilhadas em
// `gestao/app.css`.
// Programação identificada pelo código: tipo de agenda, agenda e modalidade de
// horário perderam o campo Nome — a lista, os seletores e o detalhe mostram o
// código gerado, sem repetir o mesmo valor em duas colunas. A largura do
// diário de instrução (1120px) passou a ser a padrão de todo drawer aberto pelo
// canto esquerdo; só o Design do mapa continua com a largura extra.
// Agenda: a modalidade de agenda sai também da lista de Cadastrados e do detalhe
// (a agenda é identificada pelo código), deixando a etapa sem nenhuma referência
// à modalidade de agenda. O código da agenda passa de AGDA + 4 números para
// "Nova agenda" + 4 números, no servidor, no CSV e no texto de ajuda da tela.
// Agenda: o formulário deixa de pedir Descrição (a agenda é identificada pelo
// código); a descrição já gravada continua sendo enviada na edição.
// Modalidade de horário: o código passa de MHRO + 4 números para
// "Nova modalidade de horário" + 4 números, no servidor, no CSV e no texto de ajuda.
// Modalidade de horário: o formulário deixa de pedir Descrição (o registro é
// identificado pelo código); a descrição já gravada continua indo na edição.
// Modalidade de aviso: o formulário deixa de pedir Nome e Descrição (o código
// é o rótulo). O serviço preenche o nome com o código no cadastro novo e preserva
// nome/descrição já gravados na edição.
// Grupo: o formulário deixa de pedir Nome e Descrição (o código é o rótulo); o
// serviço grava o código como nome no cadastro novo e preserva o nome antigo na
// edição. Turma e subturma continuam com os dois campos.
// Turma segue o grupo: o formulário deixa de pedir Nome e Descrição (o código é
// o rótulo) e o serviço grava o código como nome no cadastro novo, preservando o
// nome antigo na edição. Só a subturma mantém os dois campos.
// Subturma fecha o padrão: o formulário também deixa de pedir Nome e Descrição
// (o código é o rótulo) e o serviço grava o código como nome no cadastro novo,
// preservando o nome antigo na edição.
// Setor: o formulário deixa de pedir Nome e Descrição (o código é o rótulo); o
// serviço grava o código como nome no cadastro novo e preserva o nome antigo na
// edição. Ocupação e ação continuam com os dois campos.
// Ocupação segue o setor: o formulário deixa de pedir Nome e Descrição (o código
// é o rótulo) e o serviço grava o código como nome no cadastro novo, preservando
// o nome antigo na edição. Só a ação mantém os dois campos.
// Ação fecha a estrutura: o formulário também deixa de pedir Nome e Descrição (o
// código é o rótulo) e o serviço grava o código como nome no cadastro novo,
// preservando o nome antigo na edição.
// Perfil ocupacional: o formulário deixa de pedir Nome e Descrição (o código é o
// rótulo); o serviço grava o código como nome no cadastro novo e preserva o nome
// antigo na edição.
// Contexto ocupacional: o formulário deixa de pedir Nome e Descrição (o código é
// o rótulo); o serviço grava o código como nome no cadastro novo e preserva o
// nome antigo na edição.
// Quadro: o formulário deixa de pedir Nome e Descrição (o código é o rótulo); o
// serviço grava o código como nome no cadastro novo e preserva o nome antigo na
// edição. Especialidade e certificação mantêm os dois campos.
// Especialidade segue o quadro: o formulário deixa de pedir Nome e Descrição (o
// código é o rótulo) e o serviço grava o código como nome no cadastro novo,
// preservando o nome antigo na edição. Só a certificação mantém os dois campos.
// Certificação fecha o padrão: o formulário também deixa de pedir Nome e
// Descrição (o código é o rótulo) e o serviço grava o código como nome no
// cadastro novo, preservando o nome antigo na edição.
// O tipo de competência saiu do fluxo: a competência não escolhe mais um tipo, a
// etapa e o dropdown saem do drawer, a tabela do tipo e a coluna `tipoid` saem do
// schema e os CSVs de tipo de competência deixam de existir. A competência também
// deixa de pedir Nome e Descrição: o código COMP é o rótulo, e o nome/descrição
// já gravados são preservados na edição. O perfil segue o mesmo padrão: sai o Nome
// e a Descrição da tela e o código Perfil_de_egresso_ é o rótulo. O tipo de função cognitiva
// também saiu: a função não escolhe mais um tipo, a etapa e o dropdown TFCG saem do
// drawer, a tabela do tipo e a coluna `tipoid` saem do schema e o CSV do tipo some.
// A função cognitiva também perde Nome e Descrição na tela: o código Função_cognitiva__ é o
// rótulo e os valores antigos são preservados na edição.
// O tipo de legenda saiu do fluxo: a legenda ganha as marcações "motivos de
// ausência" e "fatos observados", que substituem o dropdown de tipo no Novo
// legenda e o filtro por tipo no Motivo de ausência e no Diário.
//
// Legenda: o formulário deixa de pedir Nome e Descrição — o código LEGD é o
// rótulo e o serviço grava o código como nome no cadastro novo.
// Nova enquete: o campo Título sai e o Código (ENQU + 4 números) passa a ser o
// rótulo; a enquete nova grava o código como nome e a edição o preserva.
// Programação: a modalidade de agenda (TAGD) sai do plugin — a etapa, a tabela, a
// coluna `tipoid` da agenda e a entidade de CSV; a agenda não escolhe mais um
// modalidade. O fluxo fica com Agenda, Modalidade de horário e Programação.
// Códigos: grupo, turma e subturma trocam GRPO/TRMA/STMA por Grupo/Turma/
// Subturma; a agenda e a modalidade de horário passam a "Agenda"/"Modalidade de
// horário" e a modalidade de fluxo, a "Modalidade de fluxo". Os registros antigos
// mantêm o código gravado.
// Unidade curricular vira "unidade didática" em todo o plugin (telas, strings,
// CSV e docs); tabelas, colunas e ações da API seguem com os mesmos nomes.
// Nova modalidade de fluxo: o código (somente leitura) sai do fim do formulário e
// aparece no modal de confirmação da gravação, na mensagem sem repetir o valor.
// Os demais formulários com código gerado (cadastros, serviços, currículo e
// cursos) seguem o mesmo padrão pelo componente CodigoConfirmacao.
// Modalidade de check-list e legenda: os prefixos dos códigos passam de MCLS/LEGD
// para "Modalidade_de_check-list_"/"Legenda_". Os registros antigos mantêm o código
// gravado; a numeração nova começa em 0001 em cada cadastro.
// Título editável em todos os cadastros: o campo do modal de confirmação deixa
// de ser somente leitura e o valor digitado é o código gravado, na criação e na
// edição, com validação de unicidade no serviço.
// Modalidade de fluxo: o prefixo do código passa de "Modalidade de fluxo " para
// "Modalidade_de_fluxo_". Os registros antigos mantêm o código gravado.
// Caixa: a linha do informe passa a mostrar o Título do informe (o código
// editável), e não o nome da modalidade de informe; a modalidade fica no
// drawer Detalhes.
// Caixa: a linha da enquete passa a mostrar o Título dela (o código editável),
// no lugar do rótulo genérico "Enquete".
// Projeto pedagógico de curso: sigla opcional e cadastro sem Nome/Descrição
// (o Título é o rótulo do registro).
// Vínculo do curso: Título próprio (Vínculo_de_curso_ + 4 números), gerado pelo
// servidor e editável no modal de confirmação.
// Modalidade de avaliação do currículo: código `Modalidade_de_avaliação_` + 4
// números (antes `Tipo_de_avaliação_`).
// Metodologia didática: código `Metodologia_` + 4 números (antes `MTDD`).
// Teoria de Resposta ao Item: calibração Rasch (JMLE) e estimativa de θ,
// gravação em `_tri_item`/`_tri_pessoa` e o painel Análise de itens (TRI) no
// Relatório detalhado (tri_questionarios, tri_matriz, tri_parametros, tri_calibrar).
// Histórico acadêmico discente: situação Moodle (conclusão do curso) e situação
// acadêmica em curso, unidade e conteúdo, com notas e auditoria.
// Contexto ocupacional: o código automático passa de CXEP para
// Contexto_ocupacional_ + 4 números (os registros antigos mantêm o código gravado).
// Conteúdo curricular: o rótulo "Natureza do conteúdo" passa a "Abordagem"
// (formulário e detalhe), com Te/Pr mantidos como as marcações da abordagem.
// O conteúdo curricular substitui o nome anterior em telas, strings, CSV,
// documentação e no prefixo do código (Conteúdo_curricular_ + 4 números);
// os registros antigos mantêm o código gravado.
// Créditos de autoria nos cabeçalhos dos arquivos PHP (version, lib e classes)
// e no README do plugin.
// Diário de instrução: a tela usa as legendas marcadas como fato observado e a etapa de cadastro dos fatos observados saiu.
// Diário de instrução: o upgrade apaga as linhas de catálogo (`listaid = 0`) da
// antiga etapa Fato observado; a legenda marcada como fato observado é a fonte.
// Aviso: os slots de ocupação e ação mostram o Título (code) no select, na
// prévia e no texto renderizado — o `name` preservado na edição ficava com o
// título antigo depois de corrigir o Título do cadastro.
// Diário de instrução: o estado vazio do multiselect fala das legendas marcadas
// como fato observado (não existe mais cadastro de fatos observados).
// Arquivo da unidade didática: leitura do documento padrão novo — ementas na
// identificação, Abordagem (Te/Pr), Tipo pela letra C/P/A, ID da competência e
// tipo de unidade ausente (herdado do cadastro ou Disciplina).
// CSV do conteúdo curricular: o arquivo traz as colunas da lista (tipo, codigo,
// ementas, tepr, competencias, tiposconteudo), sem nome/descrição.
// Classificador de itens avaliativos: exportação CSV das questões da categoria
// com as relações de função cognitiva e conteúdo curricular (sem upload em massa).
// CSV: todos os cabeçalhos passam a ser `tipo;id;campos do formulário` — sem
// coluna que a tela não peça (nome/descrição só onde a etapa pede).
// Itens avaliativos: upload em massa das relações (CSV) e filtro do catálogo de
// conteúdos curriculares por unidade didática e por ementa.
// Novo informe: o dropdown de modalidade de informe mostra só o Título do
// registro (a modalidade de fluxo e os campos ficam na prévia e no formulário).
// Nova lista de presença: o projeto pedagógico é herdado dos eventos escolhidos
// (eventos_do_mes devolve os projetos das unidades) no lugar do dropdown de
// projeto; a ação lista_presenca_projetos sai da API. O campo Título sai do
// formulário e passa ao modal de confirmação da gravação, como nos demais
// cadastros (CodigoConfirmacao).
// Novo diário de instrução: o calendário só aparece depois de escolher a agenda,
// no mesmo comportamento da lista de presença.
// Lista de presença: o Título sugerido passa a vir de listas_presenca::proximo_titulo()
// — a ação chamava um método inexistente e o campo abria vazio, o que impedia
// encaminhar depois que o Título saiu do formulário.
// Nova ementa e novo conteúdo curricular: os multiselects mostram só o Título
// do registro (unidade didática, ementa e competência), sem repetir o nome.
// Conteúdos curriculares cadastrados: caixa de seleção por linha e
// "Excluir selecionados" (a ação unidade_excluir_elementos aceita os ids
// marcados; sem ids continua excluindo todos).
// Novo diário de instrução: o multiselect de fatos observados mostra só a sigla
// da legenda (o Título entra quando a sigla está vazia). A observação e os fatos
// observados passam a ser opcionais em cada estudante, na tela e no serviço (a
// string erro_diario_estudante_vazio sai dos dois idiomas).
// Nova lista de presença: a lista e o seletor de responsável mostram só o nome
// do estudante, sem o e-mail.
// Diário de instrução: o prefixo do código passa de DINT para
// Diário_de_instrução_ + 4 números (os registros antigos mantêm o código
// gravado; a numeração nova começa em 0001).
// Caixa: a entrada e a saída mostram o Título da lista de presença
// (Lista_de_presença_ + 4 números) no lugar do rótulo genérico.
// Lista de presença: o prefixo do código passa de LTPR para Lista_de_presença_
// + 4 números, o mesmo do Título (os registros antigos mantêm o código gravado).
// Diário de instrução: o fluxo segue só as análises e o arquivamento da
// modalidade de fluxo escolhida — a Caixa não abre "Informar motivos" para o
// diário (podeMotivos exige lista de presença de verdade) e obter/salvar motivos
// recusam o diário no serviço.
// Aviso: o envio escolhe quem vê o post no painel Avisos da Caixa (mais de um
// perfil: comum, gestor ou docente; nenhum = todos), a leitura do boletim filtra
// pelo perfil do usuário, o detalhe e o card mostram a seleção e o CSV do aviso
// leva a coluna `perfis` (§16).
// Edição dos fluxos de enquete, informe e aviso: o Editar abre os mesmos
// campos do Novo (com os dropdowns pelo Título) e o serviço regrava os campos,
// mantendo o fluxo já copiado. Caixa: o selo do diário de instrução é próprio e
// a análise do diário mostra a sigla dos fatos observados.
// Avaliação da aprendizagem: o seletor "Curso acadêmico" passa a ser "Curso".
// Relatório detalhado: o diário de instrução ganha as seções próprias de Análise
// e de Arquivo (a lista de presença não mostra mais os diários).
// Sidebar do Relatório detalhado: o diário de instrução usa o ícone `notebook-pen`
// com o traço no acento do kit e um selo (ponto) próprio no canto do botão.
// Página principal: menu horizontal (Caixas, Gestão, Relatórios) no lugar da
// grade de cartões, com Caixas marcada por padrão.
// Caixa: o Analisar/Arquivar de uma linha do diário de instrução abre a análise
// e o arquivo próprios do diário (filtro `diario` no app embutido).
// Avaliação da aprendizagem: os dropdowns de curso e de unidade didática mostram
// os itens com fundo e texto explícitos (o SeletorUnico herdava a cor da
// superfície e o item ficava invisível).
// Gestão: grupos, turmas, subturmas, competência, perfil por competências, função
// cognitiva, setor, ocupação, perfil e contexto ocupacional, quadro, especialidade,
// certificação, modalidade de fluxo, check-list, legenda e ação têm um atalho próprio
// cada um, abrindo o drawer na etapa única do seu cadastro.
// Dashboard: card de Diários de instrução (a modalidade própria saiu do recorte da
// lista de presença).
// Caixa: a análise do diário de instrução abre (entra na regra das modalidades sem
// respostas) e o erro de registro indisponível nomeia a modalidade, não "enquete".
// Diário de instrução com modalidade e tabelas próprias (diario, diario_evento,
// diario_aluno): sai da lista de presença, com migração dos registros existentes.
// Gestão: o seletor de etapas só aparece nos fluxos com mais de uma etapa —
// grupo, turma, subturma, cadastros de base, serviços de etapa única, cursos e
// avaliação da aprendizagem não o mostram — e cursos e projetos pedagógicos
// ganham um atalho por cadastro (Nova modalidade de curso, Novo curso, Novo
// projeto pedagógico de curso e Novo vínculo de curso).
// Arquivo do diário de instrução: abrir pelo botão Arquivar da Caixa mostra os
// rótulos do diário ("Arquivo de diário de instrução"), não os da lista de presença.
// Modalidade de enquete, de informe e de aviso com atalho próprio: o Novo
// informe, a Novo aviso e a Nova enquete abrem a etapa de envio e o atalho da
// modalidade abre só o cadastro dela, sem seletor de etapas.
// Nova agenda e Nova modalidade de horário com atalho próprio: a Nova programação
// abre direto na edição da programação da agenda e os dois cadastros de apoio têm
// a etapa única deles, sem seletor de etapas.
// Caixa de saída: o selo "Analisada" abre a análise embutida já na seção
// Analisadas (secaoInicial do app da Análise), com o modal do registro.
// Avaliação da aprendizagem: os dropdowns de curso, unidade didática e avaliação
// mostram o Título do registro (a API devolve name/title e o SeletorUnico lia `nome`).
// Análise (gestão): o selo "Analisada" conta as etapas pendentes do próprio
// usuário, não as da enquete inteira — quem já analisou vê o registro em
// Analisadas mesmo com outra análise pendente.
// Análise e Arquivo: o app só envia o filtro `diario` quando é o diário de
// instrução — com `false` o backend filtrava lista de presença e descartava
// enquete, informe e aviso (o modal do informe não abria na Caixa).
// Home da Gestão: os atalhos usam um quadrado do tamanho do ícone com o rótulo
// à direita, no lugar do tile de 7,5rem com o rótulo abaixo.
// Home da Gestão: as modalidades de informe, de aviso e de enquete e a agenda
// e a modalidade de horário passam do grupo Serviços para o grupo Cadastros, e os
// três grupos organizam os atalhos em colunas de até 4 itens alinhados na vertical.
// Nova ementa com atalho próprio: abre o fluxo de unidades na etapa da ementa, sem
// Design, Arquivo e seletor de etapas.
// Relatório detalhado de diário de instrução: lista (eventos, estudantes, fluxo e
// situação), KPIs, gráficos e o detalhe com eventos, observações e fatos observados.
// Novo currículo com atalho próprio por cadastro: módulo, período, currículo,
// vínculo, pré-requisito, modalidade de avaliação e avaliação, cada um na etapa
// única do seu cadastro, sem Design nem seletor de etapas.
// Novo conteúdo curricular com atalho próprio, como a Nova ementa: abre o fluxo de
// unidades na etapa do conteúdo, sem Design nem seletor de etapas.
// Diário de instrução com a seção Acesso: o envio alternativo em tela única, aberto
// também para quem não tem view (o atalho vira “Acesso ao diário de instrução”).
// Migração da camada visual do daisyUI para o Flowbite Svelte: dependências, plugin
// do Flowbite com a paleta do kit e adaptadores Botao, Selo e Alerta. As classes do
// kit (sys-botao, sys-cartao, sys-etiqueta, sys-campo, sys-tabela, sys-etapas,
// sys-painel, sys-caixa-dialogo) passam a ser desenhadas pelo tema, sem depender
// dos componentes do daisyUI; o Alerta já é usado por todas as telas que mostram
// aviso e o ToastStack empilha os avisos em `sys-avisos`.
// O daisyUI saiu do build: os tokens de cor do kit foram para o `@theme` do
// Tailwind, o `sys-label` passou a ser do tema e todas as etiquetas das telas
// usam o adaptador `Selo`.
// Correção da renomeação: o contêiner da página usa `sys-conteudo` (e não
// `sys-painel`, que é o drawer fixo) e o `<dialog>` fechado volta a ficar oculto.
// Perfil cognitivo e classificador: as consultas usam as colunas
// reais do cadastro de função cognitiva e do conteúdo curricular (`title`/`sigla`),
// que não têm `name`/`code`.
// Diário de instrução: conteúdos curriculares das unidades didáticas dos eventos escolhidos.
// Gestão: atalhos e etapas sem o prefixo "Novo/Nova"; os vínculos do currículo e do
// curso passam a ser montados nos formulários do currículo e do curso em criação.
// Diário de instrução: ementas, conteúdos curriculares e metodologias didáticas em multiseleção.
// Diário de instrução: ementas obrigatórias (ao menos uma) no envio.
// Análise do diário de instrução exige parecer desta etapa antes de concluir.
// Classificador: a lista de funções cognitivas ocupa a altura do cartão.
// Classificador: a lista de questões mostra o nome da questão (coluna `name`).
// Relatório de questionários: gráfico de acerto por conteúdo curricular.
// Perfil cognitivo: seção da página do Relatório (botão do Dashboard).
// Relatório: questionários, explorador e histórico também viram seções da página; o tooltip da sidebar não repete o rótulo.
// Kit: a faixa escura (.sys-faixa-escura) fica mais baixa, com menos padding vertical.
// Relatório: saem os atalhos quadrados das telas por estudante (ficam só nos botões do Dashboard).
// Relatório detalhado: saem os atalhos quadrados de Análise e de Arquivo por modalidade (fica só o diário).
// Dashboard: os cartões de atalho dos relatórios usam padding de 10px.
// Cabeçalhos: a faixa escura mostra somente o título (sem parágrafo de apoio); ícones dos relatórios alinhados aos das modalidades.
// Faixa escura: título centralizado verticalmente; botões do Dashboard empilham em telas estreitas; ícone do diário na Caixa.
// Relatório: o Dashboard é o primeiro item da sidebar do Relatório detalhado (o botão "Voltar ao Dashboard" saiu).
// Relatório detalhado: um divisor destaca o Dashboard dos relatórios na sidebar.
// Relatório: a sidebar das seções também aparece na vista do Dashboard.
// Relatório de questionários: gráfico de linhas do acerto por conteúdo ao longo do tempo.
// Histórico acadêmico: listas de presença e diários de instrução do discente.
// Relatório: o Dashboard fica só com o painel; os relatórios abrem pela sidebar.
// Textos: "estudante" passa a "discente" na interface.
// Relatório: Análise e Arquivo das quatro modalidades na sidebar; Dashboard sem botões/cartões.
// Gestão: cadastros e currículo à esquerda, serviços à direita, com divisor vertical.
// Gestão: as colunas de Cadastros passam a mostrar 6 atalhos.
// Análise e Arquivo: saem os atalhos soltos por modalidade (ficam só na sidebar).
// Aviso: o slot de ações passa a usar a lista fixa do código ({{ações}}).
// Design do currículo: vista Matriz curricular (períodos em colunas, cores por módulo).
// Gestão: o item Design volta a aparecer nos atalhos de etapa única do currículo.
// Design do currículo: matriz acadêmica em tabela (módulo × período) e 6 atalhos por coluna em Currículo e Serviços.
// Gestão: os atalhos de Serviços ganham quadrado e rótulo maiores.
// Itens avaliativos: o card de conteúdos mostra o Título uma única vez.
// Itens avaliativos: a lista de questões estica até o fim dos cards de seleção.
// Perfil cognitivo: gráfico de linhas do acerto por conteúdo curricular ao longo do tempo.
// Gráficos do plugin passam a usar o Apache ECharts (casco único em lib/graficos).
// Programação: importar iCal (.ics) no calendário da agenda (leitura em ajax/ical.php,
// mescla no rascunho e gravação pela própria programação).
// Caixa: card de acompanhamento do envio (entrada enquanto o fluxo corre, saída
// depois do arquivamento) no lugar de uma tarefa.
// Programação: exportar iCal (.ics) da programação gravada da agenda
// (programacao_exportar_ics + ical::exportar).// 2026110104: detalhes de fluxo com os mesmos blocos (cards, usuários, mapa, participantes,
// pareceres, histórico e auditoria) e card de Diários de instrução no relatório do diário.
// 2026110105: atalhos de Cadastros, Currículo e Serviços da Gestão mostram o tooltip no
// primeiro clique e abrem o drawer no segundo (a ação `dica` é dona do clique do botão).
// O detalhe de enquete do Relatório é o mesmo `DetalheFluxo` da Análise, do Arquivo e da
// Caixa: `relatorios::detalhar()` passa a devolver `arquivadapor` e as movimentações.
// Diagnóstico discente: nova seção do Relatório detalhado (serviço
// `diagnostico`, ações `diagnostico_usuarios`/`diagnostico_relatorio`), com
// CSV, gráficos e o detalhe de presença/diário por evento.
// Docência: novo cadastro na Gestão (usuário docente, unidades didáticas e período
// de vigência). A lista de presença e o diário de instrução deixam de ler a
// aviso de designação docente e habilitam os eventos pela docência em vigor
// do usuário logado na unidade didática do evento (tabela
// local_gestaoacademica_docencia, ações docencia_*).
// Informe: informações acrescentadas durante a análise e reenviadas entre o
// analista e quem encaminhou (tabela local_gestaoacademica_informe_reenvio).
// 2026110110: a linha da Caixa sinaliza sempre que uma informação nova foi
// acrescentada ao informe (resumo por lista em informes::resumo_reenvios) e o
// diálogo de acrescentar informação não pede mais o título (o servidor numera).
// Relatório: análise e arquivo de enquete saem da sidebar e passam a abrir pelo
// Relatório de enquetes.
// 2026110111: leitura das informações acrescentadas ao informe
// (local_gestaoacademica_informe_reenvio_visto): abrir o diálogo ou os detalhes
// marca a leitura e o selo "Nova informação" da Caixa some.
// 2026110112: abrir a Análise marca como lidas as informações do informe; a
// contagem delas aparece no Detalhes e o Relatório de enquetes destaca as linhas
// com análise/arquivamento pendentes do usuário.
// 2026110113: informe analisado não aceita novas informações (análise concluída
// fecha a troca entre analista e criador, antes do arquivamento).
// 2026110114: análise e arquivo de informe também moram no Relatório de informes;
// o Relatório de enquetes abre a análise direto da linha destacada, filtra por
// tarefa do usuário e a lista de informes mostra as informações acrescentadas.
// 2026110115: análise e arquivo de aviso também moram no Relatório de avisos.
// 2026110116: análise e arquivo da lista de presença e do diário de instrução
// moram nos relatórios de listas de presença e de diários de instrução.
// 2026110117: o Relatório de enquetes abre o Arquivo no registro da linha e os
// relatórios de informes, listas de presença e diários destacam as linhas com
// tarefa pendente do usuário.
// 2026110118: "perfil de egresso" passa a se chamar "perfil por competências" em
// todas as telas, strings, CSV e relatórios.
// 2026110119: a ocupação escolhe certificações e perfis por competências
// (colunas `certificacaoids`/`perfilids` em JSON, tela, detalhe e CSV).
// 2026110120: o perfil ocupacional saiu do plugin (tabela removida); a ocupação
// reúne as certificações e os perfis por competências.
// 2026110121: as atividades especializadas declaram a área
// (neuroaprendizagem, psicopedagogia ou coordenação pedagógica).
// 2026110122: as "atividades para neuroaprendizagem" passam a se chamar
// "atividades especializadas" nas telas, mensagens e na documentação; o Relatório
// de neuroaprendizagem mostra a área da atividade e a lista filtra por área.
// 2026110123: o vínculo do currículo declara o campo (profissional, militar ou
// geral) após a carga horária; os atalhos de Cadastros e Currículo ficam em
// grupos separados por divisores verticais.
// 2026110124: os Avisos sinalizam os avisos novos por usuário
// (`local_gestaoacademica_aviso_visto`): o card mostra a contagem e o selo
// "Novo" e o aviso conta como visto depois da exibição.
// 2026110125: o Relatório de quem tem docência em vigor em alguma unidade
// didática mostra só Histórico acadêmico discente, Diagnóstico discente,
// Explorador de formação, Relatório de questionários e Relatório de
// neuroaprendizagem.
// 2026110126: a Gestão de quem não é manager fica restrita ao Acesso: só o
// informe, sem docência em vigor, e informe, lista de presença e diário de
// instrução com docência. O manager continua com o plugin inteiro.
// 2026110127: a home da Gestão mostra o perfil de acesso do usuário (gestor,
// docente ou usuário comum) acima dos atalhos.
// 2026110128: sem gestão e sem docência em vigor o Relatório não mostra nada
// (sem menu de seções e sem o painel do app).
// 2026110129: o docente com docência em vigor abre os relatórios por estudante
// (Histórico, Diagnóstico, Explorador, Questionários e Neuroaprendizagem) sem a
// capability de leitura; as demais leituras do plugin continuam exigindo view.
// 2026110130: o usuário comum (sem gestão e sem docência) vê no Relatório só o
// Histórico acadêmico discente e o Explorador de formação, com as leituras
// próprias liberadas e as demais seguindo a capability de leitura.
// 2026110131: legenda_listar e enquete_proximo_codigo passam a dispensar
// capability, como as demais leituras dos formulários de Acesso — o docente sem
// view conseguia abrir o Acesso ao diário de instrução sem ver as legendas de
// fato observado (e recebia "Nenhuma legenda marcada como fato observado").
// 2026110132: a página do Relatório deixa de exigir view — o usuário comum
// (sem gestão e sem docência) entra e vê só o Histórico acadêmico discente e o
// Explorador de formação, sem a mensagem de permissão negada.
// 2026110133: no Histórico acadêmico discente o usuário comum (sem gestão e sem
// docência) vê só o próprio histórico — a lista traz apenas ele e a API recusa
// o id de outra pessoa.
// 2026110134: a Análise do diário de instrução (modal central) e o detalhe
// compartilhado passam a mostrar ementas, conteúdos curriculares e metodologias
// didáticas, além dos eventos, fatos observados e observação por estudante.
// 2026110135: a Análise da lista de presença mostra o tempo limite, o estudante
// responsável pelos motivos de ausência e a sigla da legenda de cada motivo
// (modal central e detalhe compartilhado).
// 2026110138: a Designação escolhe também as ocupações e os setores do docente
// (`ocupacaoids`/`setorids` em JSON), com multiseleção no formulário.
// 2026110139: o item "Respostas de enquetes" sai da sidebar do Relatório — as
// respostas continuam no Relatório de enquetes, no detalhe e no CSV; divisor
// horizontal entre o relatório de diários de instrução e o de programação.
// 2026110140: a sidebar do Relatório detalhado passa a quatro blocos na ordem
// pedida — modalidades, programação e cursos, relatórios por estudante e painéis
// de análise (TRI por último) —, com o divisor do Dashboard entre eles e o grupo
// de ícones ocupando a largura da coluna, para os divisores internos terem o
// mesmo tamanho.
// O Relatório de questionários e o de neuroaprendizagem listam só os
// estudantes que estão em alguma turma (`_turma.userids`, filtro na consulta de
// `tentativas::usuarios()`) e a Análise de itens (TRI) só os questionários
// vinculados a alguma avaliação do currículo (`_curriculo_avaliacao.quizids`).
// 2026110141: novo item "Histórico acadêmico docente" na sidebar do Relatório —
// unidades didáticas da designação, eventos com essas unidades, participação nos
// fluxos (encaminhados, respondidos, analisados, arquivados) e avisos em que o
// docente é citado (`historico_docente::relatorio()`).
// 2026110142: correção em `docencias::unidades_em_vigor()` — a leitura chamava
// `unidades_do_registro()`, método que não existe (o real é `ids_do_registro()`),
// e derrubava com erro interno quem tem designação docente: o boletim de avisos
// da Caixa consulta a vigência para filtrar a visibilidade por perfil.
// 2026110143: o Título automático da lista de presença passa a
// `<sigla do projeto>_<unidade didática>_<data do evento>_<evento>_` + 4 números
// crescentes a partir de 0000 (`listas_presenca::proximo_titulo()`), montado com o
// primeiro evento escolhido; segue editável no modal de confirmação.
// Diário de instrução: Título automático <sigla>_<unidade>_<data>_<evento>_ + 4 números.
// Título automático da enquete (data de abertura_título da subturma_ + 4 números) e data dd/mm/aaaa nos títulos.
// Relatório de lista de presença: o PDF mostra o estudante responsável pelos
// motivos de ausência (bloco de cada lista e tabela do PDF consolidado) e o
// Diagnóstico discente lista só o nome completo do discente no dropdown.
// Relatório: painel cognitivo integrado na sidebar (neuro + TRI + contexto da
// aula), v1 de leitura, sem tabela nova.
// TRI: medida repetida por tentativa em `_tri_medida` (θ com b fixo), gravada na
// calibração e lida pelo painel cognitivo, com exportação e exclusão na
// privacidade; o painel usa a medida persistida e só estima na leitura a
// tentativa posterior à calibração.
// Painel cognitivo: quadro "Ns e erro-padrão por comparação", com o EP da
// diferença e a banda de 95% por marcador (leitura de tela; o indício segue
// saindo de LIMIAR).
// Indício contextual do painel cognitivo: exige também diferença fora da banda
// de 95% (EP das duas proporções), e não só acima de LIMIAR.
// Lista de presença: assinatura do docente designado (com parecer opcional), acesso
// irregular, docente ausente e registro de quem encaminhou primeiro.
// 2026110170: o CSV da lista de presença passa a levar o acesso irregular, o docente
// ausente e o motivo de ausência de cada estudante; a privacidade cobre docente e
// encaminhador; o relatório/PDF mostra a assinatura (docente, parecer e data); e a
// unidade didática ganha **sigla** e fica com a etapa única, sem Ementa nem
// Conteúdo curricular na UI.
// 2026110171: o evento da lista de presença é selecionável também para o estudante
// da subturma dele (além da designação de docente); o CSV da unidade didática leva
// a **sigla**; e o diário de instrução mostra a assinatura da 1.ª etapa no relatório
// e na impressão.
// Perfil cognitivo em três camadas (desenvolvimento, desempenho e
// contexto), com filtro por curso/questionário, tendência por função, lista das
// questões ainda sem função cognitiva e as condições contextuais das ocasiões.
// Série longitudinal do perfil cognitivo ajustada pela dificuldade
// dos itens (Rasch): resíduo acerto − esperado para a habilidade da tentativa,
// com b da TRI, para uma sequência de provas fáceis não virar falsa evolução.
// Série ajustada do perfil cognitivo: erro-padrão do resíduo de
// cada tentativa no gráfico (linha tracejada) e no tooltip, para separar mudança
// real de oscilação dentro do ruído; o eixo passa a aceitar resíduo negativo.
// Perfil cognitivo: drill-down de evidências por função cognitiva
// (ação `neuro_evidencias`), item a item, com θ da tentativa, dificuldade b,
// contexto da aula e diário de instrução, para investigar o indício sem virar
// diagnóstico.
// Drill-down de evidências ligado ao card de indício do Painel cognitivo (o
// botão abre o Perfil cognitivo já na função) e detalhe do item
// sob demanda (`neuro_item`: enunciado e alternativas com o gabarito).
// Painel cognitivo: o botão **Evidências** também na linha de cada função
// (além do card de indício); fixtures do painel geram questões de múltipla
// escolha com quatro alternativas para validar o detalhe do item.
// Perfil cognitivo: covariáveis contextuais na TRI pela via do
// resíduo (`neuro::relatorio()['residuos']`, por marcador e por função, com EP e
// banda de 95%) e resíduo item a item no drill-down — sem recalibrar o Rasch.
// Painel cognitivo: efeito residual no card de indício, resíduo médio por função
// na ocasião e θ ajustado pelo contexto (Rasch com deslocamento por marcador e
// covariável residual), no drill-down e no painel.
// Painel cognitivo: pontos com efeito contextual negativo destacados no gráfico
// da função; ridge calibrado por marcador e erro-padrão/banda de 95% nos β; os
// mesmos β expostos no perfil cognitivo.
// Painel cognitivo: ridge do modelo contextual escolhido por validação cruzada
// agrupada por ocasião (5 dobras, log-loss), com o valor e a perda expostos no
// painel e no perfil cognitivo.
// Perfil cognitivo: modelo formal de estado-traço/crescimento por
// função (τ + γ·t + Σβ·marcador sobre o resíduo Rasch, com EP, banda e ridge por
// validação cruzada), separando desenvolvimento estável de mobilização momentânea.
// Parecer cognitivo orientado por evidência: tabelas próprias (parecer + revisões),
// snapshot imutável das evidências, tipo de indício derivado do painel, status
// rascunho/publicado/arquivado e auditoria — sem qualquer rótulo diagnóstico.
// Lista de presença: o modal de seleção de evento passa a declarar o **acesso
// irregular**, a mostrar o selo de turma do usuário nas unidades do evento e a
// quantidade de listas de presença de cada evento; o card Avisos e as caixas de
// entrada e saída da Caixa viram acordeões e a programação abre o calendário
// sempre no mês atual; o upgrade do
// plugin volta à ordem crescente dos savepoints (o bloco 2026110170 vinha depois
// do 2026110312 e derrubava o upgrade com cannotdowngrade). Subturma mostra o
// Título das turmas (detalhe e seleção) e o modal do evento da programação lista
// os estudantes das subturnas marcadas (ação `usuarios_subturmas`).
// Programação: o formulário aceita **várias agendas** e grava o mesmo rascunho em
// todas elas; o modal do evento informa a agenda de cada evento e os docentes
// designados para a unidade didática escolhida (ação `programacao_docentes`).
// Caixa: o arquivamento não sobrescreve mais `_enquete.usermodified` (quem
// encaminhou), então o card de acompanhamento do criador segue na entrada e vai
// para a saída quando o registro é arquivado; o upgrade restaura o valor das
// listas de presença a partir de `_lista_presenca.encaminhadorid`.
// Perfil cognitivo: sai tudo o que era de **conteúdo curricular**
// (gráfico de evolução, `serie[].conteudos` e o `evolucao` do payload); a leitura
// fica só por **função cognitiva**. O Relatório de questionários mantém os
// conteúdos. Sem mudança de schema.
// Relatório: a seção **Análise de itens (TRI)** saiu da sidebar e virou bloco do
// **Perfil cognitivo** (o ajuste Rasch do relatório usa os b
// calibrados); a leitura `tri_*` passa a seguir a chave `rel_neuro`.
// Caixa: o card de acompanhamento do envio passa a ficar **sempre na saída**,
// inclusive enquanto o fluxo corre (antes começava na entrada e só migrava no
// arquivamento). No Acesso do informe, o seletor da modalidade mostra um único
// Título (o mesmo `title` que o formulário da etapa Informe lista) e a prévia do
// fluxo é rotulada só pelo Título da modalidade de fluxo — sem repetir o código
// no seletor nem no "Campos do informe". A etapa Informe recebeu a mesma regra no
// título do bloco dos campos. Sem mudança de schema.
// Lista de presença: a opção **Presença de turma** no modal do dia libera os
// eventos das unidades em que o usuário está na turma do vínculo do curso, sem
// exigir a subturma do evento (`unidadesturma` em `eventos_do_mes`). No
// Relatório, a gestão (`podeGerir`) passa a incluir o administrador do site, que
// calibra a TRI e grava o parecer de neuroaprendizagem. Sem mudança de schema.
// Caixa: a tarefa da entrada (o "Registrar ciência" da lista de presença do
// próprio docente) não suprime mais o card de acompanhamento do criador — ele
// fica sempre na saída, e só a resposta/tarefa concluída na própria saída o
// substitui. O card da saída do próprio encaminhador passa a trazer o selo
// **Acompanhamento** (`acompanhando`) mesmo quando já mostra Respondida/Tarefa
// concluída — o acompanhamento fica sempre na saída, sem card duplicado. Só
// consulta e tela; sem mudança de schema.
// Relatório: o **Relatório de questionários** saiu da sidebar e virou o bloco
// **Questionários** do **Diagnóstico discente** (`QuestionariosConteudo`), com
// as tentativas, o acerto por conteúdo e a evolução; a chave `rel_questionarios`
// saiu da matriz e `questionarios_*` segue `rel_diagnostico`. Só tela; sem schema.
// Gestão: o grupo **Currículo** volta a ter os atalhos **Ementa** e **Conteúdo
// curricular**, cada um abrindo o fluxo de unidades na etapa única do cadastro
// (o fluxo tem de novo as três etapas: Unidade, Ementa e Conteúdo). Só tela;
// sem mudança de schema.
// Análise de informe: o modal central mostra **Encaminhado por** (o criador do
// informe, `_enquete.usermodified`), como a análise da lista de presença. Só
// tela; sem mudança de schema.
// Análise: a data de encaminhamento acompanha o remetente (informe, lista de
// presença e diário) e o **aviso** também passa a mostrar **Encaminhado por**
// com a data. Só tela; sem mudança de schema.
// Autorizações: o **Painel cognitivo** ganha a chave `rel_cognitivo` no catálogo
// (o item aparecia na sidebar e era escondido pelo filtro), o docente passa a
// vê-lo no padrão e a ponte de leitura cobre `cognitivo_*`. Os componentes
// compartilhados (DialogoConfirmacao, ToastStack, ChecklistInforme,
// CodigoConfirmacao, BotaoExportar, MultiSelect, types, publicacao e
// modalidades) saíram de `gestao/` para `lib/`, e as classes de UI sem regra
// (sys-select, sys-botao-outline, sys-badge, sys-campo-sm) foram corrigidas.
// Só tela; sem mudança de schema.
// UI: a confirmação de gravação usa os botões do kit (sem o adaptador do
// Flowbite), os três uploads multipart (anexo do informe, iCal da programação e
// ODT da unidade) passam pelo `enviarArquivo` de `lib/api.ts` e as operações
// assíncronas têm prazo. Padronização da auditoria: helper de sigla em
// `lib/sigla.ts` (oito caracteres em um só lugar), rótulos de etapa do
// `DetalheDiario` reusando `rotuloTipoEtapa` de `lib/fluxo.ts`, `urlArquivo()`
// em `lib/api.ts` para os endpoints de arquivo e `comum::ids_array()` em
// `informes.php`. Ainda só tela/serviço; sem mudança de schema.
// de cor (sem hex) e a data inicial do parecer sai de `hojeInputData()` —
// fuso local, não UTC. Só tela; sem mudança de schema.
// Refatoração de tela: todo rótulo de etapa (Análise/Arquivamento) do fluxo
// sai de uma única rotuloTipoEtapa() de lib/fluxo.ts, no lugar dos ternários
// repetidos (12 componentes). Sem mudança de schema.
// Gestão › Currículo: o atalho Unidade didática abre o fluxo de unidades na
// etapa única do cadastro, como Ementa e Conteúdo curricular (sem o seletor das
// três etapas). Só tela; sem mudança de schema.
// Auditoria de rótulos: a situação da etapa (Concluída/Pendente) e o nome da
// caixa de movimentação saem de rotuloSituacaoEtapa()/rotuloCaixa() de
// lib/fluxo.ts, no lugar dos ternários e do mapa repetidos em quatro telas
// (o detalhe do diário dizia "Aguardando" onde as demais diziam "Pendente").
// Likert 5 na ordem da escala e com os pesos do pedido: Concordo totalmente (5),
// Concordo parcialmente (4), Nem concordo nem discordo (3), Discordo totalmente
// (2) e Discordo parcialmente (1) — no lugar da escala invertida que media a
// discordância. Só tela e serviço; sem mudança de schema — as modalidades
// antigas mantêm o snapshot de alternativas e pesos já gravado.
// Relatório de enquetes: o CSV em matriz perde a coluna Título (a enquete já
// abre a linha) e ganha a coluna "hora", com o horário de cada resposta.
// Modalidade de enquete: dropdown de unidades didáticas na modalidade, gravado
// em `unidadeids` (JSON) e levado no CSV da etapa.
// Relatório: o seletor `.gs-impressao-lista h4` saiu do estilo do
// RelatoriosPainel — os h4 da impressão são irmãos da lista, não filhos, e a
// regra nunca se aplicou (só o bundle do relatório muda).
// Relatório: o card do Dashboard (`dashboard/KpiCards`) e as duas grades do
// Diagnóstico discente deixam de montar o tile de indicador à mão e passam a
// usar `paineis/Kpi.svelte` na grade `.gs-kpis`, como os `Kpis*.svelte`
// (saem `.dash-kpi-rotulo/valor/nota` e `.gs-diag-indicadores/.gs-diag-numero`).
// Relatório: a casca do cartão de gráfico vai para `paineis/CartaoGrafico.svelte`
// (33 cartões dos `Kpis*.svelte` e do `dashboard/GraficosPrincipais`), e as
// listas `.gs-historico-kpis` dos históricos discente e docente viram tiles
// `Kpi` na grade `.gs-kpis` (sai `.dash-grafico-titulo`).
// Enquete: a unidade didática sai da modalidade (`_enquete_modalidade.unidadeids`)
// e passa para a própria enquete, opcional e única (`_enquete.unidadeid`, com
// backfill da primeira unidade já gravada). O Acesso usa o Título automático da
// etapa Enquete, o relatório de cada modalidade mostra só os seus cartões e o
// Painel cognitivo foi mesclado ao Diagnóstico discente. A casca do cartão vira
// `paineis/Cartao.svelte` (26 dos 37 cartões; os demais têm título dinâmico, `h2`
// de página ou atributos próprios e seguem com o markup local) e o CSV passa a
// exigir Nome só de quem tem a coluna no cabeçalho — antes o exemplo de enquete,
// modalidade e cadastros de base era recusado com “Informe o nome.”. Trocar de
// relatório fecha os detalhes abertos (enquete, informe, registro, programação,
// curso e o gráfico clicado), que ficavam na página da modalidade seguinte.
// O card **Alertas** saiu do Dashboard do Relatório para a Caixa (`caixas/AlertasPainel`),
// só para quem a leitura do `dashboard_resumo` libera, e o app de Análise/Arquivo
// ganhou o botão **Relatório de …** que devolve a página à modalidade.
// O projeto pedagógico ganhou **regra de frequência em instruções** (percentual de
// referência) e o card Alertas da Caixa avisa os discentes com presença até 5
// pontos acima dela em cada unidade didática, pela lista de presença.
// O **Diagnóstico discente** (presença, metodologias, avaliações e o bloco
// Questionários) foi mesclado ao **Perfil cognitivo**: um item de
// sidebar, o mesmo seletor de discente e a leitura pela chave `rel_neuro`.
// O classificador de itens avaliativos deixa de relacionar a questão com
// conteúdos curriculares: saem o catálogo/filtros de conteúdo, a coluna do CSV e
// a classificação por conteúdo; o acerto por conteúdo dos relatórios (bloco
// Questionários e Diagnóstico discente) também sai. O upgrade apaga as linhas
// `tiporelacao = 'conteudo'` da tabela da relação.
// Relatórios de informes, avisos, listas de presença, diários de instrução,
// programação e cursos: filtros, KPIs e gráficos passam a morar no mesmo card,
// recolhível pelo accordion (como o de enquetes), e a barra de filtros ganha
// `gs-barra-ampla` também no diário.
// Histórico acadêmico discente e docente: os cards passam a usar o accordion do
// `Cartao`, como os do Perfil cognitivo.
// O **Perfil cognitivo** (antes neuroaprendizagem) substitui o nome antigo em
// todas as telas, na sidebar, na matriz de autorizações e nas strings.
// Grupos: Cadastrados mostra Usuários e Coortes/Grupos/Turmas, o CSV de exemplo
// traz o token da relação e a exportação/importação seguem os campos da tela —
// sem Nome, Sigla ou Descrição (que saíram do cadastro). A importação de turma e
// subturma com `usuarios` vazio passa a carregar os usuários do vínculo, como a
// tela faz ao escolher os grupos/turmas. A lista de subturmas ganhou seleção por
// linha, **Selecionar todas** e exclusão em lote (`excluir_lote`, uma transação e
// uma linha de auditoria). A seleção em lote passou a valer também para grupos e
// turmas (mesma ação `excluir_lote`, mesma transação). Sem mudança de schema.
// Exclusão em lote nas demais listas de Cadastrados da Gestão: programação
// (agenda, modalidade de horário e programação), diários, enquetes, contextos,
// competências/perfis/funções, quadros/especialidades/certificações, designação,
// unidades e ementas, currículo, cursos, projetos pedagógicos e atividades
// especializadas usam o mesmo `excluir_lote` (uma transação e uma linha de
// auditoria), com o componente compartilhado `lib/SelecaoLote`. O conteúdo
// curricular e os vínculos mantêm a seleção própria. Sem mudança de schema.
// Exclusão em lote nas listas de Cadastrados de **competência**, **função
// cognitiva** e **pré-requisitos**, com o componente `lib/SelecaoLote` e a mesma
// ação `excluir_lote`: o pré-requisito não tem tabela própria, então o lote
// esvazia a lista de pré-requisitos de cada vínculo pela gravação da etapa. O
// botão **Exportar CSV** das etapas Ementa e Conteúdo curricular passa a ficar
// sozinho no topo da lista, como em Módulos. Sem mudança de schema.
// CSV e Cadastrados alinhados aos campos atuais: setor, quadro e especialidade
// exportam e importam a Sigla, e a designação leva as ocupações e os setores
// (lista, exportação, arquivo de exemplo e upload em massa). Sem mudança de schema.
// Edição de programação: a etapa passa a ter a seção Cadastrados com a lista das
// programações gravadas (exclusão em lote, Editar e Detalhes). Sem mudança de schema.
// As etapas Agenda e Modalidade de horário ganham a mesma seção Cadastrados (lista
// da etapa aberta, com lote, Editar e Detalhes) e o formulário deixa de repetir a
// lista no fim do Novo. Sem mudança de schema.
// A seção Cadastrados passa a valer para todos os fluxos de etapa única (enquete,
// informe, aviso e as modalidades, lista de presença, diário, metodologia,
// designação, unidades, currículo e cursos/projetos): a lista saiu do fim do
// formulário Novo e ganhou a seção própria, com exportação, lote, Editar,
// Detalhes e Exclusão. A designação ganhou a lista em `ListaDocencias`.
// Sem mudança de schema.
// Segurança (GA-03/GA-04): a busca de pessoas para os seletores virou
// `usuarios_buscar`, sem e-mail e escopada para quem não é gestão; o catálogo
// de formulário do aviso saiu da listagem (`publicacao_catalogo`) e
// `publicacao_listar`/`publicacao_detalhar` passaram a conferir registro a
// registro (`publicacoes::pode_ver()`). Sem mudança de schema.
// Segurança (revisão dos endpoints sem capability): `listar` só entrega
// subturmas sem `view`, `enquete_listar`/`lista_presenca_listar` só levam os
// Cadastrados com `view`, `programacao_listar` esconde as programações gravadas
// e `programacao_por_agenda`/`programacao_exportar_ics` exigem `view` ou agenda
// editável; `lista_presenca_estudantes`/`diario_estudantes` passam pela guarda
// `listas_presenca::pode_ver_estudantes()`. Sem mudança de schema.
// Segurança (GA-05/GA-06): os históricos acadêmicos passam a autorizar por
// registro (`historico_discente::pode_ver()` — gestão, o próprio ou docente das
// unidades em que o aluno estuda — e `historico_docente::pode_ver()` — unidades
// em comum), e as leituras por estudante (neuro, diagnóstico, questionários e
// painel cognitivo) usam o mesmo escopo. Cada bloco do Relatório detalhado exige
// a chave da **sua** modalidade na matriz, no detalhe, no registro e na
// exportação. Sem mudança de schema.
// Segurança (GA-07/GA-08): o upgrade que descarta estruturas legadas — projetos e
// vínculos da modalidade anterior do curso e as relações questão → conteúdo do
// classificador — arquiva os registros em moodledata/local_gestaoacademica/migracao
// antes de removê-los, imprime as contagens e mantém os projetos pedagógicos no
// cadastro. O envio da enquete ganhou o catálogo público `enquete_catalogo` (só
// modalidades de fluxo, modalidades e tipos de pergunta) e `enquete_listar` passou
// a exigir `view`, devolvendo para quem não é gestão só as enquetes de que
// participa, sem os atributos internos. Sem mudança de schema.
// Segurança (GA-09/GA-10): a trilha de auditoria ganhou a coluna `versao` — a
// descrição passa a entrar na cadeia (versão 2), com HMAC opcional pela chave do
// config.php (versão 3) —, a auditoria da programação entra na mesma transação da
// gravação e o CLI `cli/auditoria_validar.php` confere a cadeia. A importação do
// ODT passou a limitar o `content.xml` descompactado, a estrutura e o tempo de
// leitura do documento.
// Segurança (GA-09, cont.): a cadeia de auditoria ganhou a tarefa agendada
// `\local_gestaoacademica\task\auditoria_validar` (`db/tasks.php`, diária às
// 03:20), que valida a trilha, grava o resumo na configuração do plugin e falha
// quando há quebra; a Gestão mostra o aviso a quem tem `manage` a partir desse
// resultado, sem varrer a tabela na página. Sem mudança de schema.
// Segurança (GA-09, cont.): a trilha passa a entrar na mesma transação de todas
// as gravações da programação (agenda, modalidade e exclusão), como já acontecia
// com a programação, e também da importação do ODT da unidade didática — falha
// na auditoria desfaz a alteração em vez de deixar o registro sem histórico.
// Sem mudança de schema.
// GA-11: a participação na turma ganha o índice `_turma_usuario` (turmaid, userid),
// derivado do snapshot `userids` e mantido por `gestor::salvar()`/`excluir()` —
// `em_turma()` e `usuarios_em_turmas()` deixam de varrer o JSON de todas as turmas.
// GA-12: o relatório de respostas lê o Título da enquete do campo selecionado
// (`enquetename`); `enquetecode` não existia na linha e vinha nulo.
// GA-13: API e upgrade divididos em handlers e arquivos cronológicos, com
// testes PHPUnit/Behat. A versão sobe para reconstruir o cache de classes.
// Relatório: o Perfil de acesso passa para dentro da coluna de conteúdo também
// no Dashboard, para a sidebar ficar no mesmo ponto em todas as vistas.
// Currículo: os atalhos de etapa única (Módulo, Período etc.) embutem a lista
// de cadastrados no fim do formulário, como os grupos; a seção Cadastrados
// permanece só no fluxo completo do currículo.
// Informe: a lista de informes passa para o fim do formulário Novo; a seção
// Cadastrados fica só na etapa Modalidade de informe.
// Perfil cognitivo: a leitura por função, os KPIs e o modelo β não se repetem
// no Painel cognitivo — a tabela e a tendência ficam na camada 1, os marcadores
// na camada 3 e o β na camada 5; o painel fica com a leitura por tentativa, a
// comparação de acerto com e sem marcador, as exigências dos itens e os indícios.
// Perfil cognitivo: os blocos do Painel cognitivo (desenvolvimento por
// tentativa, exigências dos itens, acerto com e sem marcador e indícios) viram
// cards recolhíveis fechados por padrão, no mesmo Cartao acordeão das camadas.
// Relatórios: os painéis de modalidade deixam de repetir o Título da linha
// (name e title são o mesmo valor) e a coluna Respostas da enquete absorve
// Enviados/Respondidos/Taxa, que eram os mesmos números da barra.
// Detalhe do fluxo: a identificação de usuários e a lista de participantes saem;
// o mapa do fluxo já traz criador, data, etapa atual e responsáveis. Dashboard:
// o radar, que só repetia os KPIs normalizados, também sai.
// Caixa e Relatório: os imports de mapa/participantes/usuários que sobraram do
// detalhe inline saem — o detalhe é o DetalheFluxo, e os dois bundles são
// recompilados com o mesmo conteúdo.
// Relatórios por estudante: Histórico e Diagnóstico deixam de repetir no topo a
// contagem das linhas que as tabelas do próprio cartão já mostram (notas, listas,
// diários, eventos, avaliações e quizzes) e o Perfil cognitivo perde o radar, que
// só replotava o percentual por função da camada 1.
// Detalhe do fluxo: o card de Título só aparece quando o cabeçalho não mostra o
// mesmo valor — no drawer da Caixa, da Análise e do Arquivo ele repetia o h2.
// Itens avaliativos: o enunciado e as alternativas renderizam as fórmulas do
// banco de questões escritas em TeX (LaTeX) — \(...\), \[...\] e
// `$$...$$` — em MathML no navegador (lib/tex, KaTeX na saída MathML, sem CSS
// nem fontes no bundle), no classificador e no drill-down de evidências do
// perfil cognitivo. A faixa escura do cabeçalho deixa de empilhar o
// conteúdo em coluna e mantém o título à esquerda.
// Relatórios de modalidade: o cabeçalho, os botões de Análise e de Arquivo da
// modalidade e o card do accordion (filtros, KPIs e gráficos) passam a ficar
// dentro do mesmo card.
// Remoção do editor de conteúdo: a página própria, o bundle `editor`, o
// serviço e as ações da API saem do plugin, e o passo 2026110602 apaga a tabela
// _livro_pagina da instalação.
// Conteúdos curriculares: a seleção em lote usa a barra padrão do plugin
// (Selecionar todas + Excluir selecionados) e o cadastro filtra as competências
// pela modalidade de competência.
// Gestão de conteúdo: cadastro no grupo Curricular da Gestão. Importa ODT com texto e imagens,
// converte para HTML (visualização completa), extrai capítulos por títulos e permite
// relacionar cada capítulo aos conteúdos curriculares já cadastrados.
// Grupos, turmas, subturmas, quadro, especialidade, competência e perfil por
// competências: campo Descrição opcional (textarea), gravado, listado e exportado;
// a coluna description entra nas 25 tabelas de cadastro no passo 2026110622.
// Setor, ocupação e contexto ocupacional: campo Descrição opcional (textarea),
// gravado, listado, detalhado e exportado; a coluna entra no passo 2026110624
// (o 2026110623 atualizou a versão sem o passo estar no encadeamento).
// Cadastrados alinhados aos formulários Novo: Avaliação e as modalidades de
// curso e de avaliação mostram a Descrição, e o Curso segue a ordem do
// formulário (Título, Sigla, Modalidade de curso e Descrição). O bundle da
// Gestão é recompilado.
// Renomeia o cadastro de conteúdo para Gestão de conteúdo na interface, nos
// textos de privacidade e na documentação, preservando tabelas, serviços e ações.
// Lista de presença: o snapshot do evento preserva o nome da programação — o
// helper de cadastro sobrescrevia `name` com `title`, que o evento não tem.
// Informe: a lista e o detalhe indicam quando o registro foi reenviado e o que
// chegou por reenvio; os avisos concluídos (analisados e arquivados) mostram
// "Acompanhada" em verde; os alertas da Caixa paginam de 5 em 5, como a
// frequência por unidade didática.
// Likert 5 na ordem pedida: "Discordo parcialmente" (peso 2) antes de
// "Discordo totalmente" (peso 1), na modalidade de enquete, na resposta e no
// relatório. As modalidades antigas mantêm o snapshot de pesos já gravado.
// Cursos: o rótulo dos Cadastrados passa de "Cursos acadêmicos cadastrados"
// para "Cursos cadastrados", a lista reflete todos os campos do Novo e o
// Editar do curso passa a editar também o vínculo do curso (projeto,
// currículo, perfil, turmas e especialidades), como no cadastro novo.
// Dashboard: o card "Cadastros da gestão" traz as contagens atuais dos
// cadastros (estrutura, competências, currículo/cursos e serviços/fluxos).
// Curso: o cadastro ganha "Início em" e "Término em" opcionais (datainicio e
// datafim, 0 = sem data), com o término inclusivo no fim do dia e validado
// contra o início; formulário, lista, detalhe e CSV mostram as duas datas.
// Gestão de conteúdo: o vínculo do capítulo passa a aceitar, além do conteúdo
// curricular, unidade didática, ementa e avaliação (tiporelacao + relacaoid);
// as relações existentes são migradas para o tipo conteúdo.
// Gestão de conteúdo: o título de cada item da relação ocupa toda a largura da
// coluna (o label usava a classe do checkbox e ficava preso em 1rem).
// Gestão de conteúdo: seleções de trechos do texto, com título próprio e
// relações com conteúdos curriculares, unidades didáticas, ementas e avaliações.
// Gestão de conteúdo: as relações seguem a cascata curso → projeto pedagógico →
// unidades didáticas dos currículos → ementas → conteúdos curriculares, com as
// avaliações das unidades selecionadas.
// Curso: nova seção Grade curricular, com o curso, o projeto pedagógico e o
// currículo herdados do vínculo do curso e as unidades organizadas por período,
// módulo e campo, com sigla, carga horária e pré-requisitos.
// Modalidade de fluxo: os cadastrados passam a ficar em card com accordion, como
// as demais etapas (o conteúdo e as ações não mudam). Informe e Atividades
// especializadas seguem o mesmo formato (a seção solta com divisor sai) e todos
// os cards de cadastrados da Gestão abrem fechados por padrão. No Relatório, as
// listas de cada modalidade (enquetes, informes, avisos, listas, diários,
// programação e cursos) usam o mesmo Cartao com accordion. No Novo informe, o
// formulário inteiro fica em um card com accordion e só os cadastrados ficam
// fora. Só tela; sem schema.
// Gestão: o espaço interno dos blocos dos formulários (`.gs-acesso-bloco`) sobe
// de 0,5rem para 1rem, igual ao gap do formulário e entre os cards. Só tema.
// Dashboard: KPIs, gráficos, o card de Presença com a taxa de presença e o anel
// da taxa média de enquetes, e na base os fluxos pendentes e os cadastros lado
// a lado (duas colunas no desktop, uma no mobile). Só tela; sem schema.
// Dashboard: os cards de Presença e de taxa média de enquetes só aparecem
// quando há registro no período (sem lista de presença e sem enquete ativa eles
// saem, e o card restante ocupa a linha inteira). Só tela; sem schema.
// Relatório de enquetes: a lista ganha a tabela em card arredondado, a coluna
// Título e os selos da modalidade/anônima, e o detalhe passa a ser o card
// próprio `paineis/DetalheEnquete` (cabeçalho com o Título, KPIs, donut de
// respondidos × pendentes e barra da taxa), reaproveitando o DetalheFluxo.
// Dashboard: os cabeçalhos dos cards (Fluxos pendentes, Presença, Taxa média e
// Cadastros da gestão) usam 5px de padding na faixa escura e 5px de recuo no
// título, com as mesmas classes. O formulário do Aviso entra inteiro em um card
// com accordion, como o do Informe (a lista de avisos fica fora); a Edição de
// programação também vira um card com accordion, com a lista de programações
// fora dele. No Dashboard, o cabeçalho de Fluxos pendentes volta a ter padding
// 0. O conteúdo do drawer da Gestão (`.gs-drawer-corpo .gs-conteudo`) vira uma
// grade com gap 1rem, o mesmo respiro de `.gs-acesso`, para o formulário e a
// lista de cadastrados não ficarem encostados na Agenda, na Modalidade de
// horário, nas Atividades especializadas, nas Modalidades de
// informe/aviso/enquete e na Programação. A Lista de presença e o Diário de
// instrução passam a mostrar o formulário inteiro em um card com accordion
// (a lista de cadastrados fica fora); o atalho e o título da etapa de
// check-list da Gestão viram "Modalidade de check-list" e o Aviso perde o
// item Acesso da sidebar — que também sai da Enquete, da Lista de presença,
// da Programação e do Diário de instrução, sobrando só como fallback de quem
// não tem `view`. Só tela; sem schema.
// Relatório: informes, avisos, listas de presença, diários de instrução e
// programação adotam o desenho do relatório de enquetes — barra de ações própria,
// tabela em card arredondado, meta da linha com selos, barras do fluxo e realce
// da linha com tarefa do usuário. As classes `gs-lista-*` vão para o tema, porque
// o `<style>` de cada painel é escopado e não alcança os componentes filhos. Só
// tela; sem schema.
// Auditoria: a chave HMAC deixa de exigir configuração manual no config.php — é
// gerada na primeira gravação de uma instalação sem histórico HMAC, guardada em
// config_plugins (auditoria_secret) sob lock e reutilizada; o config.php, quando
// define a chave, continua tendo precedência. Só comportamento; sem schema.
// Grupos, turmas e subturmas: a tabela de Cadastrados usa o mesmo desenho nas
// três etapas (card com borda, rolagem horizontal e cabeçalho compacto), o de
// grupos. Só tela; sem schema.
// Cadastros: todas as listas (serviços, cadastros e currículo) usam o mesmo
// desenho de tabela dos grupos. Só tela; sem schema.
// Relatório: a lista de avisos cadastrados é paginada de 5 em 5, com a seleção
// em lote agindo sobre a página visível. Só tela; sem schema.
// Relatório: a lista de informes cadastrados segue o mesmo padrão da de avisos
// (5 por página e seleção em lote na página visível). Só tela; sem schema.
// Tabelas: a linha com tarefa pendente do usuário mantém o zebrado e o destaque
// fica só na barra do acento — o realce de fundo escondia as faixas nas listas de
// informes, enquetes, listas de presença e diários. Só tela; sem schema.
// Perfil cognitivo (revisão estrutural): o cartão "Desempenho nas avaliações"
// saiu (repetia os percentuais da tabela de desenvolvimento) e o gráfico por
// função passou a dividir o cartão com a tabela de detalhamento por tentativa.
// Serviços, cálculos, tabelas e autorizações não mudaram. Só tela; sem schema.
// Relatório: as listas de enquetes, informes, listas de presença e diários não
// destacam mais a linha com tarefa do usuário (sem barra de acento à esquerda);
// os selos da etapa continuam. Só tela; sem schema.
// Relatório de enquetes: o card "Enquetes cadastradas" usa o cabeçalho claro do
// card de grupos cadastrados (resumo suave, título pequeno e seta), sem a faixa
// escura. Só tela; sem schema.
// Relatório: o card de detalhe do informe usa o fundo suave
// (`--sys-fundo-subtil`), como os cartões de apoio. Só tela; sem schema.
// Relatório: as listas de informes, avisos, listas de presença e diários
// cadastrados usam o cabeçalho claro do card de grupos cadastrados (sem a faixa
// escura). Só tela; sem schema.
// Relatório: os detalhes de enquete, aviso, lista de presença e diário de
// instrução usam o fundo suave (`--sys-fundo-subtil`), como o do informe.
// Só tela; sem schema.
// Relatório: as listas de programações e de cursos cadastrados adotam o mesmo
// cabeçalho claro do card de grupos cadastrados (sem a faixa escura). Só tela;
// sem schema.
// Relatório: as listas de presença e de diários de instrução cadastrados são
// paginadas de 5 em 5 e a seleção em lote marca a página visível, como os
// avisos. Só tela; sem schema.
// Relatórios: os sete dashboards (enquetes, informes, avisos, listas, diários,
// programação e cursos) ganham o comparativo de períodos (automático de 30 dias
// ou personalizado), montado sem o filtro temporal legado e com a variação
// explicada sem juízo de melhoria/piora. Só leitura; sem schema.
// Avaliação da aprendizagem: a tela ganha a cascata herdada do vínculo do curso
// — projeto pedagógico, currículo, unidade didática e ementa — antes do curso do
// Moodle vinculado, e os discentes passam a sair da turma do vínculo (curso +
// projeto + currículo). A ementa é só contexto: a nota continua por unidade
// didática e por avaliação. Só leitura e tela; sem schema.
// Currículo: o atalho "Avaliação da aprendizagem" passa a se chamar "Desempenho
// acadêmico" (atalho, título do drawer, tela e matriz de Autorizações); a chave
// do fluxo (`avaliacao`) e o comportamento não mudam.
// Currículo: a Nova avaliação ganha a cascata herdada do vínculo do curso
// (projeto pedagógico e currículo filtram as unidades didáticas herdadas) e a
// ementa das unidades escolhidas como contexto, sem gravar a ementa. Só tela e
// leitura; sem schema.
// Dashboard executivo consolidado: resumo das sete áreas com o escopo de
// autorização, alertas e gargalos por modalidade/etapa, volume exato do
// período e cruzamento programação × diário (só com as duas permissões), mais
// a página do relatório mensal de gestão (prévia HTML e PDF). Só leitura e
// tela; sem schema.
// Histórico acadêmico discente: o prontuário volta a detalhar os vínculos
// pedagógicos efetivos das turmas do discente (projeto, currículo, unidades,
// avaliações previstas) e as descrições de ementas e conteúdos, com Te/Pr. A
// leitura é a mesma do vínculo do curso; resultados lançados continuam em seção
// própria. Só leitura; sem schema.
// Avaliação: as ementas passam a ser gravadas na avaliação (multiseleção) e a
// nota do Livro de notas é por unidade didática e por ementa — a tabela
// de notas ganha `ementaid` na chave única e a avaliação ganha `ementaids`. O
// formulário da Nova avaliação coloca Sigla e Modalidades de avaliação logo
// abaixo da Descrição. Schema: passo 2026110802.
// Livro de notas: o campo de nota guarda o quiz de origem
// (`_avaliacao_nota.quizid`) e a tela herda do curso as avaliações, o projeto,
// o currículo e as unidades, e da unidade os cursos do Moodle e os quizzes.
// Schema: passo 2026110803. O atalho e a tela passam a se chamar Livro de notas.
// As avaliações passam a viver dentro das unidades didáticas do currículo
// (`_curriculo_avaliacao.vinculoid`), com modalidade, sigla, ementas e quizzes.
// Schema: passo 2026110805.
// O projeto pedagógico passa a guardar o currículo e o perfil por competências
// que o vínculo do curso herda; a seleção sai do curso. Schema: passo 2026110806.
// O Livro de notas ganha lista de livros cadastrados, Exportar CSV e Upload em
// massa na sidebar do mesmo drawer. Sem mudança de schema.
// Arquivo da unidade didática: o botão **Baixar arquivo de exemplo** serve o ODT
// padrão por `ajax/arquivo.php?exemplo=1`, sem gravar nada. Histórico acadêmico
// discente sem o card Situação Moodle; os históricos e o Perfil cognitivo usam o
// accordion; Análise e Arquivo paginam as listas de 5 em 5. No Dashboard, os
// cards Presença, Fluxos pendentes, Taxa média de enquetes e Cadastros da gestão
// seguem o desenho do card Principais gargalos, sem accordion. Na Análise de
// enquete, a tabela mantém cada registro numa linha, com rolagem horizontal.
// Os históricos discente e docente deixam o accordion e usam o cartão claro do
// Dashboard. O Perfil cognitivo (com Diagnóstico discente e Painel cognitivo)
// recebe o mesmo tratamento (sem mudança de schema).
// Arquivo da unidade didática: a prévia relaciona as referências não
// identificadas (tipo de unidade, unidade, ementa, tipo de conteúdo e
// competência) com os cadastros existentes e envia `mapeamentos` à importação,
// revalidados no servidor (sem mudança de schema).
// Programação: o evento escolhe o curso do Moodle e herda dele o projeto
// pedagógico (turma e subturmas), que deixa de ser escolhido na tela; os
// estudantes das subturmas são listados de 5 em 5. Schema: passo 2026110815
// (`_programacao_evento.courseid`).
// Livro de notas: os botões Preencher com os quizzes e Salvar livro de notas
// passam para baixo da matriz de notas, alinhados à direita.
// Gestão: os atalhos do grupo Cadastros abrem o fluxo na própria página, no
// lugar do drawer fixo (Serviços e Currículo continuam no drawer), com Voltar
// no cabeçalho e a home de atalhos escondida enquanto o fluxo está aberto.
// O fluxo do grupo Cadastros aberto na página usa um contêiner próprio
// (`gs-fluxo-pagina`), sem a classe do drawer fixo: a seção é da página mesmo
// sem CSS carregado, em vez de um painel fixo sobrescrito.
// Os atalhos restantes da Gestão também abrem na página: envio de informe,
// aviso e enquete e todo o grupo Currículo (unidades, currículo, cursos e
// projetos). O drawer fica só nos modos internos/legados.
// Metodologia didática: o passo a passo em HTML deu lugar a uma imagem na
// filearea `local_gestaoacademica/metodologia` (2 MB; 1200 × 675 px no mínimo)
// e o CSV da etapa deixou de trazer a coluna `passos`. Sem mudança de schema:
// a coluna antiga fica como legado e os registros existentes são preservados.
// Selo de informação: `.sys-etiqueta-info` deixa de pintar o fundo
// (`background: var(--color-info)`) e passa a usar o fundo do selo do kit; os
// bundles caixas, gestao e relatorios foram recompilados.
// Projeto pedagógico: regra da nota da unidade didática — as modalidades de
// avaliação escolhidas com os seus pesos geram a nota da unidade pela média
// ponderada das avaliações de cada modalidade (coluna `regranota`, passo
// 2026110906). Sem regra, a nota da unidade continua sendo lançada à mão.
// Programação: o modal de edição do evento cresce (mais campos) e o evento
// passa a vincular um ou mais docentes com designação na unidade didática
// escolhida (`_programacao_evento.docenteids`, passo 2026110907). A agenda
// volta a escolher o curso do Moodle no próprio formulário.
// Programação: ao abrir o evento, o curso nasce com o curso da agenda e os
// docentes designados da unidade didática entram todos por padrão (a seleção
// gravada na edição é preservada).
// Design de unidade didática: a vista Delineamento (depois de Lista) apresenta a
// unidade escolhida no formato do documento modelo — identificação, ementas e
// conteúdos curriculares com tipo, natureza e competências.
// Grupos cadastrados: a tabela ganha filtros por coluna (ID, Título, Descrição,
// Usuários e Coortes/Grupos/Turmas), com paginação sobre o resultado e limpeza
// dos filtros.
// Design de unidade didática: no Delineamento, os conteúdos curriculares de cada
// ementa aparecem logo abaixo dela (e não em uma tabela consolidada no fim).
// Programação: ao editar um evento sem subturma marcada, as subturmas herdadas
// pelo curso do evento entram marcadas por padrão (a seleção gravada é mantida).
// Design de unidade didática: um filtro de múltipla seleção escolhe quais
// unidades didáticas (e o ramo delas) aparecem no canvas e na lista.
// Campo curricular: o campo do vínculo do currículo passa a ser um cadastro
// próprio (Título e Descrição), escolhido em dropdown, com atalho, Exportar CSV
// e Upload em massa (passo 2026110914).
// Diário de instrução: um evento só é selecionável quando o usuário tem
// designação em vigor na unidade didática dele **e** o papel de docente
// (arquétipo teacher/editingteacher) no curso do Moodle vinculado à unidade.
// A regra vale na leitura do calendário e na gravação (`diarios::salvar()`).
// Só serviço e tela; sem mudança de schema.
// Diário de instrução: cada metodologia didática do detalhe ganha o botão
// **Detalhes**, que abre o detalhe somente leitura da metodologia (passo a
// passo) sem fechar o diário. Só tela; sem mudança de schema.
// Filtros por coluna nas listas de cadastrados: modalidade de fluxo, modalidade
// de informe, de aviso, de enquete e de horário, programação, informes,
// enquetes, avisos, listas de presença e diários de instrução; e, no currículo,
// módulo, período, campo curricular, currículo, pré-requisito e modalidade de
// avaliação, além de unidades didáticas, ementas, conteúdos curriculares,
// cursos e projetos pedagógicos. A paginação conta o resultado filtrado e a
// lista vazia avisa que nenhum registro casou com os filtros.
// Agenda: a relação de curso deixa de ser com o curso do Moodle e passa a ser
// com o curso acadêmico cadastrado no plugin (`_agenda.cursoid`, passo
// 2026110918); o `courseid` anterior é preservado nos registros antigos.
// Programação: o modal do evento escolhe o curso acadêmico do plugin
// (`_programacao_evento.cursoid`, passo 2026110919) e herda o projeto
// pedagógico pelo vínculo do curso; o `courseid` do Moodle fica nos eventos
// antigos.
// Calendário do diário de instrução e da lista de presença: o recorte do mês
// passa a usar a data de calendário (datacalendario) e as datas ISO do mês
// local, para o dia gravado no fuso do site não sumir quando o navegador está
// em outro fuso. Só serviço, API e telas; sem mudança de schema.
// Diário de instrução: o seletor de agendas ganha o filtro pelo curso acadêmico
// do plugin, como na programação (Todos/Sem curso + curso da agenda). Só tela;
// sem mudança de schema.
// Diário de instrução: a agenda da programação só aparece depois de escolher
// um curso no filtro (o estado inicial fica sem agenda e sem eventos).
// Programação (Acesso e Edição): a seleção de agendas segue a mesma regra e
// só aparece depois da escolha de um curso.
// Diário de instrução: Editar em Cadastrados regrava o snapshot (eventos,
// ementas, conteúdos, metodologias, fatos e observações) sem recopiar o fluxo;
// a lista de cadastrados passa a exigir `manage`.
// Programação (Edição): o filtro de curso lista **todos** os cursos acadêmicos
// do cadastro, não só os que já têm agenda — o curso novo ficava inalcançável,
// porque a tela exige o curso antes de mostrar as agendas. Só tela (bundle
// gestao recompilado); sem mudança de schema.
// Lista de diários de instrução: a célula de ações do tema (`.gs-acoes`) não
// quebra mais os botões em linhas separadas (`flex-wrap: nowrap`) — a linha dos
// cadastrados ficava desmontada, um botão por linha. Só CSS do tema e os
// bundles recompilados; sem mudança de schema.
// Programação (Edição): a etapa ganha a **matriz agenda × evento** da modalidade
// de horário — colunas são os tempos da modalidade, linhas as agendas cuja
// programação a usa e a célula recebe os eventos do dia cujo horário coincide
// com o tempo (o casamento é por início/término, o evento não guarda o id do
// tempo). Evento avulso continua gravado e não entra na matriz. Leitura nova
// (`programacao_matriz`) e tela; sem mudança de schema.
// Matriz da programação: o card abre a edição do evento e mostra a numeração do
// encontro por unidade didática e a cor da unidade. A unidade didática ganha o
// campo Cor (chave da paleta do tema) no cadastro, na lista e no CSV.
// Programação: saíram a importação e a exportação iCal (.ics) — endpoint
// ajax/ical.php, serviço ical, ação programacao_exportar_ics e os botões e o
// diálogo da tela. Não recriar.
// Agenda: escolhe a modalidade de horário (coluna `_agenda.modalidadeid`, passo
// 2026111003); a programação herda dela os tempos para criar os eventos do dia
// e deixa de ter seleção/replicação de modalidade, com a coluna antiga
// `_programacao.modalidadeid` arquivada e removida.
// Agenda: subturmas herdadas do curso acadêmico escolhido, selecionadas na
// própria agenda (coluna subturmaids, passo 2026111004).
// Programação: tipos, cálculos da matriz, gravação por agenda e os modais do dia
// e do evento saem do ProgramacaoCalendario.svelte para programacao/ (tipos,
// matriz, gravacao, ModalDia e ModalEvento), sem mudança de comportamento.
// Removido o KpiCards órfão do Dashboard; bundle gestao recompilado.
// Matriz: Cancelar a confirmação da replicação desfaz os eventos criados no
// rascunho do dia (antes eles ficavam e podiam ser gravados sem intenção).
// Programação: a gravação envia o dia como data de calendário (aaaa-mm-dd), não
// como o timestamp da meia-noite do navegador — o backend converte no fuso do
// site e o dia não desliza quando os fusos diferem. O modal do dia ganha seleção
// por checkbox e Excluir selecionados, com confirmação.
// Matriz: o rótulo da posição do encontro passa de "Encontro" para "Instrução".
// Programação: excluir evento no modal do dia (individual ou em lote) grava na
// hora pela ação `programacao_evento_excluir`, sem exigir o Salvar da
// programação; a matriz é relida inclusive quando uma leitura estava em curso.
// Matriz agenda × evento: o modal do card também exclui o evento na hora e o
// botão "Remover dia da programação" saiu da matriz (o dia continua removível
// pelo modal do dia).
// Programação: o botão Salvar do card de edição saiu e criar os eventos da
// modalidade no modal do dia passa a gravar na hora, com confirmação. O botão
// "Remover dia" também saiu do modal do dia (não recriar).
// Replicação da modalidade na matriz: cada agenda selecionada recebe só os
// tempos que ainda faltam nela, sem duplicar os que já existem em outra agenda.
// Detalhes do dia: os eventos agora ficam em cards separados por agenda, com
// checkbox por evento e indicação das outras agendas do evento compartilhado.
// Evento: as subturmas herdadas pela agenda/projeto entram marcadas por padrão
// ao abrir o modal. Agenda: a modalidade de horário selecionada mostra os
// horários que serão herdados pela programação.
// Lista de presença: o card "Eventos da programação" fica somente com os
// seletores de curso e agendas; o calendário, os eventos selecionados e a
// matriz agenda × horário ficam no card "Matriz de eventos" abaixo dele.
// Lista de presença: opção "Reprogramação" ao lado de "Presença de turma". A
// presença, a lista de docentes designados e o docente escolhido passam a ser
// da unidade didática escolhida no currículo do projeto herdado; a lista grava
// `reprogramacao` e `unidadereprogramadaid` (passo 2026111019). Matriz agenda ×
// evento compartilhada por Programação, lista de presença e diário de instrução.
// Agenda: tempo limite (minutos) para a lista de presença selecionar os eventos
// dela (coluna `_agenda.tempolimite`, passo 2026111020, 20 nas agendas
// existentes); a lista usa o valor da agenda do primeiro evento no lugar dos
// 20 minutos fixos.
// Lista de presença: "Presença de turma" é a declaração de que a lista foi
// criada por usuário fora da subturma do evento (qualquer um com acesso ao
// serviço) e fica gravada em `_lista_presenca.presencadeturma` (passo
// 2026111021), como o "Acesso irregular" (fora do prazo). A reprogramação
// registrada pela lista aparece no evento da programação, do diário e dos
// relatórios.
// Curso acadêmico: campo booleano "Arquivado" (padrão Não), gravado em
// `_curso.arquivado` (passo 2026111022), na lista, no detalhe e no CSV.
// Cadastros da Gestão e do currículo: o mesmo booleano "Arquivado" (padrão
// Não) em 34 tabelas (passo 2026111023), no formulário, na lista, no detalhe
// e no CSV. Livro de notas e pré-requisito não têm registro próprio.
// Lista de presença: a matriz agenda × evento passa a ter o desenho da
// Programação (a semana, um dia embaixo do outro, `GradeSemana` compartilhada),
// mantendo a seleção de eventos da lista. Só frontend; sem passo de upgrade.
// Diário de instrução: a mesma matriz da Programação (semana, `GradeSemana`),
// mantendo a seleção do diário; a faixa `SeletorSemana` saiu. Só frontend.
// Diário de instrução: o card de eventos só aparece com a modalidade de fluxo
// escolhida e o de discentes só com evento selecionado. Só frontend.
// Programação: o CSV exportado leva curso, projeto, subturmas, docentes,
// reprogramações e registros de cada evento (ids + nomes) e reimporta igual.
// Diário de instrução: seleção de uma ou mais agendas (multiseleção, como na
// lista de presença); eventos de agendas diferentes no mesmo diário. Só frontend.
// Matriz agenda × evento: o selo do card quebra linha (não alarga a coluna) e o
// selo do diário ficou curto como os da lista — sem rolagem horizontal nos dias.
// Lista de presença (e diário): o checkbox do card da matriz ganha a caixa de
// marcação própria, preenchida com o check quando o evento está selecionado.
// Lista de presença: o card Discentes e presença vira tabela (discente,
// P/A e motivo da ausência). Só frontend.
// Diário de instrução: ementa opcional (tela, serviço e CSV; sem ementa não há
// conteúdo) e botão Detalhes em cada metodologia didática escolhida.
// Lista de presença: Limpar e Encaminhar lista só aparecem com o card
// Observações (evento selecionado). Só frontend.
// Diário de instrução: Exportar CSV só no card dos cadastrados; Limpar e
// Encaminhar diário junto do card dos discentes. Só frontend.
// Diário de instrução: multiseleção de eventos só do mesmo encontro (dia,
// início, término e unidade didática), na tela e em `diarios::salvar()`.
// Relatórios: `.gs-oculto` global — os botões mostram só “Detalhes” (o título
// fica para o leitor de tela). Só frontend.
// Relatórios: todos os accordions abrem fechados (filtros/KPIs/gráficos, cards
// de cadastrados e o histórico discente). Só frontend.
// Relatório de listas de presença: card "Relatório em PDF" (curso → unidades
// didáticas → listas) e `listascursos`/`unidadeids` em `relatorio_listar`.
// Diário de instrução: o card do evento na matriz mostra quantos outros diários
// já registram o evento (`diarios` em `eventos_do_mes()`).
// Relatório em PDF das listas: data do evento em cada opção e filtro pela data
// do evento (`eventosdatas` nas linhas de `relatorio_listar`).
// Relatório em PDF das listas: fichas de presença à instrução do modelo
// listaPresencaPDF.odt (uma por dia e agenda), no lugar do documento consolidado.
// Relatório de listas: sem o botão Imprimir/PDF nas listas cadastradas (o PDF é o
// do card "Relatório em PDF"); o documento consolidado saiu. Só frontend.
// Relatório em PDF das listas: corrige a página em branco (regra de impressão
// escopada não alcançava as fichas, que são de outro componente). Só frontend.
// Relatório em PDF das listas: as fichas são impressas sozinhas (portal no
// <body> + display: none no resto) — sem páginas em branco nem repetidas.
// Relatório em PDF das listas: uma ficha por dia (agendas do mesmo tempo na mesma
// coluna) e discentes que passam da página sem repetir o cabeçalho. Só frontend.
// Programação: o arquivo do Upload em massa passa a ser a programação atual de
// cada agenda (formato da exportação); sem programação, exemplo com os tempos.
// Relatório em PDF das listas: ficha atualizada pelo novo listaPresencaPDF.odt
// (Nome da turma e Nº = nome de usuário do Moodle).
// Upload em massa da programação: seleção da agenda e das unidades didáticas
// herdadas por ela; a importação só grava sem pendência (programacao_upload).
// Upload em massa da programação: altera só os dias informados no arquivo (os
// eventos que continuam mantêm o id; listas e diários seguem ligados).
// Upload em massa da programação: eventos carregados gravam por padrão o curso da
// agenda, as subturmas herdadas e os docentes designados da unidade.
// Upload em massa da programação: prévia informa evento avulso ou na modalidade de
// horário da agenda e, se exigido, pede a correção antes de importar.
// Relatório de diários: card Relatório em PDF (curso, unidades, data e diários) com
// as fichas do modelo diarioInstrucaoPDF.odt.
// Programação: gravação reconciliada (upload e Salvar da tela) — eventos casados
// pelo id ou por nome/horário são editados no lugar; o upload não remove nada.
// Padrões do Moodle: código no padrão moodle-cs (phpcbf, variáveis em minúsculas,
// docblocks), riskbitmask nas capabilities, confirm_sesskey() nos uploads e as
// mensagens de erro da API em strings de idioma.
// Card Perfil de acesso: o gestor aparece só com o perfil, sem o resumo
// "Acesso a todo o plugin: Gestão completa e todos os relatórios."
// Modalidade de fluxo: a fila de tarefas não repete os textos de estado vazio e
// de regra ("Nenhuma tarefa adicionada…", "Podem existir uma ou mais análises…").
// Modalidade de aviso: o formulário mostra os slots disponíveis, com o token de
// cada tipo pronto para inserir no template.
// Modalidade de enquete: sem páginas, o texto "Nenhuma página criada…" sai do
// resumo e do modal de perguntas — o botão da ação continua.
// Projeto pedagógico de curso: a regra da nota da unidade não repete o texto
// "Nenhuma modalidade na regra: a nota da unidade é lançada à mão."
// Caixas: o card Alertas não repete o texto de apoio "Indicadores fora do
// esperado nos fluxos, nas listas e nos cursos." e o card Avisos não repete
// "Avisos que concluíram o fluxo de análise e arquivamento." nem oferece o
// Exportar CSV do boletim — o card mostra os avisos e o filtro por modalidade.
// Relatório de enquetes: filtros, indicadores e gráficos ficam em card próprio,
// separado do cabeçalho do relatório, e só aparecem pelo botão Indicadores, ao
// lado de Análise e Arquivo de enquete.
// Relatório de enquetes: o botão Cadastrados, ao lado do Indicadores, mostra e
// esconde o card "Enquetes cadastradas".
// Relatório de enquetes: a célula .gs-acoes das tabelas de cadastrados não é
// flex — os botões ficam inline, com margem entre eles.
// Relatório de enquetes: a Análise e o Arquivo da modalidade abrem em card
// próprio, dentro do corpo do cartão, como o relatório da modalidade.
// Lista de presença: observação opcional por discente (coluna `observacao`
// de `_lista_presenca_aluno`, já no schema) e, no Relatório de enquetes, a
// Análise de enquete abre no lugar do card de filtros, indicadores e gráficos.
// Relatório de enquetes: o Arquivo de enquete também abre no lugar do card de
// filtros, indicadores e gráficos, como a Análise.
// Relatório de enquetes: Análise, Arquivo, Indicadores e Cadastrados abrem um
// card de cada vez, com o botão do card aberto marcado.
// Relatório de enquetes: os cards de Análise e Arquivo de enquete saem sem a
// faixa escura do título (prop `semCabecalho`).
// Relatório de enquetes: o card de filtros, indicadores e gráficos usa o
// accordion do Cartao (leve), como os demais cards do relatório.
// Relatório de enquetes: o card de filtros, indicadores e gráficos sai sem
// accordion e sem título.
// Relatório de enquetes: o card de enquetes cadastradas sai sem accordion e
// sem título.
// Relatório de informes: mesmo comportamento do de enquetes — Análise,
// Arquivo, Indicadores e Cadastrados em cards simples, um de cada vez.
// Caixas: o card Avisos vazio mostra "Nenhum aviso".
// Relatório de avisos: mesmo comportamento do de enquetes (cards simples,
// um de cada vez, com o botão marcado).
// Relatório de diários de instrução: mesmo comportamento do de enquetes.
// Relatório de cursos: mesmo comportamento do de enquetes (Indicadores e
// Cadastrados em cards simples, um de cada vez).
// Relatório de enquetes: Análise, Arquivo, Indicadores e Cadastrados passam
// para uma bottom navigation do Flowbite Svelte, fixa no rodapé.
// Relatório de enquetes: bottom navigation mais larga e com os itens alinhados.
// Relatório de enquetes: bottom navigation com o nome de cada item uma vez só.
// Relatório de informes: mesma bottom navigation do de enquetes.
// Relatório de avisos: mesma bottom navigation do de enquetes.
// Relatórios de listas de presença e de diários de instrução: mesma UI e
// bottom navigation do de enquetes, com o Relatório em PDF após Cadastrados.
// Relatório de programação: mesma UI e bottom navigation do de enquetes.
// Relatório de cursos: mesma bottom navigation do de enquetes.
// Relatório de listas de presença: o card Relatório em PDF ganha "Relatório
// por dia" (fichas) e "Relatório por discente" (relatorio_lista_discente[s]).
// Relatório de enquetes: sai o card do cabeçalho "Relatório de enquetes".
// Relatório de informes: sai o card do cabeçalho "Relatório de informes".
// Relatório de diários de instrução: sai o card do cabeçalho.
// Histórico acadêmico discente: sai o card do título na página do Relatório.
// Perfil cognitivo: sai o card do título na página do Relatório.
// Relatório por discente das listas de presença: filtro de discentes por subturma.
// Relatório de listas de presença: "Relatório por unidade didática" no card
// Relatório em PDF (relatorio_lista_unidade).
// Relatório por discente das listas de presença: filtro em cada coluna.
// Relatório por unidade didática das listas de presença: filtro em cada coluna.
// Relatório por discente: painel de frequência por unidade didática, horas
// presentes / carga horária e a regra de frequência do projeto pedagógico.
// Lista de presença: retificação da presença do discente (`retificada` e
// `presencaoriginal` em `_lista_presenca_aluno`, passo 2026111093); a coluna
// `presenca` guarda a marcação efetiva, seguida por todas as contagens.
// Caixa, card Alertas: a frequência por discente volta pela ação própria
// `alertas_frequencia_listar` (o resumo do Dashboard só leva a contagem), com
// curso, turma e subturma, contada por lista.
// Retificação de presença: justificativa obrigatória (registrada na observação
// do discente) e motivo obrigatório na retificação para ausente.
// Caixas: o card Perfil de acesso fica antes do cabeçalho da página.
// Relatório: o card Perfil de acesso fica antes do cabeçalho da página.
// Retificação de presença: o motivo escolhido no diálogo volta a ser enviado.
// Frequência em relação à carga horária da unidade didática em todo o plugin:
// (carga − horas de ausência) ÷ carga (`listas_presenca::percentual_presenca()`),
// no Relatório por discente, nos alertas da Caixa e no Diagnóstico discente.
// Histórico acadêmico docente: sai o card do título.
// Explorador de formação: sai o card do título na página do Relatório.
// Relatório de cursos: sai o card do cabeçalho.
// Relatório de programação: sai o card do cabeçalho.
// Caixas: sai a faixa do cabeçalho da página.
// Gestão: sai a faixa do cabeçalho da página.
// Perfil de acesso: fundo `--sys-fundo-subtil` no card.
// Relatório: sai a faixa do cabeçalho da página.
// Relatório de avisos: sai o card do cabeçalho.
// Relatório de listas de presença: sai o card do cabeçalho.
// Relatório por discente: ausências por motivo (percentual e horas) no painel.
// Histórico acadêmico discente: observação, retificação e contexto das listas,
// e a frequência por curso (carga horária, regra e motivos) pelo painel
// compartilhado `PainelFrequenciaDiscente`.
// Dashboard: sai a faixa do título do card.
// Dashboard: presença com ausências por motivo, retificações e observações, e
// os alertas de frequência divididos entre abaixo e próximos da regra.
// Relatório de listas de presença: "Relatório por docente designado"
// (relatorio_lista_docentes / relatorio_lista_docente) no card Relatório em PDF.
// Relatório por docente designado: painel da presença da turma por unidade
// didática pela carga horária e a execução da carga.
// Explorador de formação: bottom navigation com "Atividades integradoras", o
// mapa mental das competências (contextos/ocupações à esquerda, conteúdos/
// unidades didáticas à direita), pela ação explorador_integradoras.
// Explorador de formação: abre com o grafo inteiro expandido
// (explorador_tudo), arraste liberado e tela cheia.
// Explorador de formação: saem as Atividades integradoras (tela, bottom
// navigation e a ação explorador_integradoras) e a busca da tela.
// Perfil cognitivo refeito como leitura estado × traço por função
// (perfil_cognitivo): dificuldade prolongada, momentânea, inconclusiva ou sem
// dificuldade, sobre a régua da TRI, com episódio por teste exato e condições
// da aula; sai o Painel cognitivo e a leitura antiga de neuro::relatorio().
// Grade curricular do curso: sai a coluna Módulo; cada unidade didática leva o
// selo e a cor de fundo do seu módulo (paleta --gs-cor-* pela ordem do id).
// Explorador de formação: os nove filtros (ocupação → conteúdo curricular)
// viram multisseleção — itens do mesmo filtro somam caminhos, filtros se cruzam.
// Nível de complexidade (atalho do grupo Currículo, depois do Pré-requisito):
// curso, unidades didáticas ordenadas e nível de 1 a 5 por unidade, na tabela
// `_nivel_complexidade` (passo 2026111122).
// Nível de complexidade: clicar na unidade abre as ementas dela e clicar na
// ementa abre os conteúdos curriculares, os dois também ordenáveis e com nível
// de 1 a 5 (0 = sem nível), aninhados no JSON `itens` (sem mudança de schema;
// ação nova `nivel_complexidade_ementas`).
// Nível de complexidade: a unidade mostra quantas ementas e quantos conteúdos
// estão sem nível e a ementa, quantos conteúdos; as ementas chegam junto das
// unidades (ementas_das_unidades(), em lote).
// Nível de complexidade: Exportar CSV e Upload em massa (entidade
// `nivel_complexidade`, formato longo: uma linha por unidade, ementa ou conteúdo).
// Caixa: a caixa de entrada passa a um DraggablePane (svelte-widgets 1.10.0),
// arrastável e redimensionável, com o Esc preservado para modais e drawers.
// Caixa: botão Reiniciar no cabeçalho da caixa de entrada, que devolve o
// DraggablePane à posição e ao tamanho iniciais.
// Caixa: a caixa de saída também passa a um DraggablePane (svelte-widgets),
// com Reiniciar, painel da frente e reserva de altura no lugar inicial.
// Caixa: adicionar e remover caixas de entrada e de saída (painéis com filtros
// próprios sobre a mesma lista), com a disposição guardada no navegador.
// Caixa: o card Alertas passa a ficar ao lado do card Avisos, na mesma linha.
// Caixa: a caixa de saída sai do DraggablePane e volta ao cartão em acordeão
// (as saídas extras também); a entrada continua no painel arrastável.
// Caixa: a caixa de entrada também volta ao cartão em acordeão; sai o
// DraggablePane e a dependência svelte-widgets (as caixas extras continuam).
// Informe: opção "Fora do fluxo" — sem etapas, com um acompanhante que
// recebe o informe na caixa de saída (`_enquete.semfluxo`/`acompanhanteid`,
// passo 2026111310); quem encaminhou fica como origem e não o recebe.
// Modalidade de fluxo: a opção "Fora do fluxo" sai do informe e passa a ser
// do cadastro (`_fluxo_tipo.forafluxo`, passo 2026111320). Informe, aviso,
// enquete, lista de presença e diário encaminhados com uma modalidade assim
// pedem o usuário que acompanha o fluxo.
// Modalidade de ficha de acompanhamento (atalho novo do grupo Cadastros, logo
// abaixo de Modalidade de enquete): colunas com campos de área de texto, texto,
// número, upload e data, cada um com rótulo, na tabela `_ficha_modalidade`
// (passo 2026111401).
// Modalidade de informe com colunas: cada coluna tem título e campos rotulados
// (área de texto, texto livre, número, upload e data), gravados em `colunas`; a
// lista `areas` continua derivada delas. Uploads de campo na filearea `informecampo`.
// Remoção do serviço de ficha de acompanhamento e do cadastro de modalidade de
// ficha de acompanhamento: atalhos, telas, API, entidades da trilha e strings
// saíram. O upgrade arquiva as tabelas `_ficha` e `_ficha_modalidade` em
// moodledata antes de apagá-las (GA-07).
// Legenda com dois usos novos: acompanhamento discente e acompanhamento
// docente, ao lado de motivo de ausência e fato observado (passo 2026111405).
// Legenda com o serviço Informe e a modalidade de informe com o campo do tipo
// `legenda` (lista suspensa das legendas marcadas para informe, passo 2026111406).
// Perfil `comum` passa a se chamar `discente`, e o perfil discente passa a exigir
// turma cadastrada e vinculada a um curso (`_curso_vinculo.turmaids`). A matriz de
// Autorizações e as listas de perfis das modalidades e dos avisos são migradas
// (passo 2026111409); a leitura antiga de `comum` continua aceita.
// Projeto pedagógico: certificações por unidade didática do currículo
// (`unidadecertificacoes` em JSON no projeto, passo 2026111410), relacionadas no
// formulário, listadas no detalhe e exportadas no CSV.
// Lista de presença: o card "Lista de presença" (discentes, presença, motivo e
// observações) passa para dentro do modal aberto por "Abrir lista de presença",
// que fica mais largo para caber a tabela. Diário de instrução: o card de
// ementas, conteúdos e metodologias também vai para o modal do diário, que passa
// a ter o dobro da largura do modal largo.
// Projeto pedagógico: a relação de certificações por unidade didática sai do
// projeto (a coluna `unidadecertificacoes` é arquivada em moodledata e descartada
// pelo passo 2026111502), com a tela, a lista, o detalhe, o CSV e as cascatas de
// exclusão da certificação e da unidade.
// 2026111503: perfis por competências na certificação e perfis/certificações na
// unidade didática (colunas JSON opcionais; o passo 2026111503 as cria).
// 2026111504: certificações por unidade didática no Histórico acadêmico docente.
// 2026111505: perfis por competências na designação (passo 2026111505).
// 2026111600: botão Salvar disposição na Caixa — quantidade de caixas e filtros
// (e o filtro do Avisos) gravados na preferência do usuário e restaurados ao
// abrir a página (strings e preferência na privacidade; sem schema novo).
// 2026111601: lista de presença — o card "Eventos selecionados" do modal mostra
// a agenda de cada evento (só frontend).
// 2026111602: "categoria de legenda" passa a se chamar "modalidade de legenda"
// nas telas, mensagens, strings e trilha; o código automático passa a
// Modalidade_de_legenda_ (tabela, colunas, chaves de API e do CSV mantidas).
// 2026111603: "Histórico acadêmico discente" passa a se chamar "Relatório
// discente" na sidebar, no cabeçalho da seção, na matriz de Autorizações e na
// documentação (chaves `historico`/`rel_historico` e serviços mantidos).
// 2026111604: Modalidade de informe — as colunas ficam lado a lado (grade em
// fluxo de coluna, com rolagem horizontal) e são reordenadas por esquerda/direita.
// 2026111605: "Histórico acadêmico docente" passa a se chamar "Relatório
// docente" na sidebar, na seção, na matriz de Autorizações e na documentação
// (chaves `docente`/`rel_docente` e serviços mantidos).
// 2026111606: Informe — no bloco "Informações do informe" as colunas da
// modalidade ficam lado a lado (grade em fluxo de coluna, empilhada no celular).
// 2026111607: Modalidade de informe em grade — "Acrescentar linha" e, em cada
// linha, "Acrescentar coluna" com os campos. A linha fica em cada coluna do
// JSON `colunas` (e em `areas`, no snapshot do informe e no CSV), sem schema
// novo: as modalidades anteriores são uma linha só.
// 2026111608: importação de informes por CSV audita uma linha por informe
// criado (entidade `informe`, id do registro), no lugar da linha-resumo.
// 2026111609: Diário de instrução — o Exportar CSV sai sempre com todas as
// legendas; o seletor de legenda da exportação saiu da lista (só frontend).
// 2026111610: Informe — o Exportar CSV sai sempre com todas as legendas; as
// caixas "Legenda no CSV" saíram da lista (só frontend).
// 2026111611: Lista de presença — o Exportar CSV sai sempre com todas as
// legendas; o seletor saiu da lista e o `SeletorLegendaCsv` foi removido.
// 2026111612: Informe fora do fluxo — "Usuários de uma subturma": escolhe as
// subturmas, retira quem não recebe e cria um informe por usuário mantido (cada um
// como acompanhante do seu), numa transação só (`informe_salvar_lote`, uma linha
// de auditoria por informe; sem schema novo).
// 2026111613: Diário de rotina — modalidade `rotina` duplicada do diário de
// instrução, sem eventos nem discentes: curso acadêmico + registros (data,
// descrição, legenda da modalidade "Registros de rotina", turma, subturmas e
// unidades didáticas do currículo da turma). Tabelas `_rotina` e
// `_rotina_registro` (passo 2026111613), fluxo completo (Caixa, Análise,
// Arquivo, Relatório, CSV) e chaves `rotina`/`rel_rotina` nas Autorizações.
// 2026111614: Relatório de diários de rotina na sidebar do Relatório detalhado
// (painel próprio com Análise/Arquivo, filtros, registros e CSV; só frontend).
// 2026111615: "Informe" passa a se chamar "Formulário" no texto visível
// (strings, telas e o prefixo dos novos títulos, Formulário_); identificadores,
// tabelas, ações da API e a modalidade `informe` não mudam.
// 2026111616: campo `curricular` na modalidade de formulário (unidades didáticas,
// ementas e conteúdos curriculares em cascata) e o perfil Psicopedagogo
// (designação em vigor com a ocupação Psicopedagogo) na matriz de Autorizações.
// 2026111617: perfil Gestor acadêmico (designação em vigor com a ocupação
// Gestor acadêmico) na matriz de Autorizações, distinto do Gestor do plugin.
// 2026111618: modalidades de legenda fixas e restritas — Acontecimentos pessoais
// e Acontecimentos profissionais (passo 2026111618, adota as já cadastradas):
// só em modalidade de formulário de perfis e fluxo restritos (Pedagogo,
// Psicopedagogo e Gestor acadêmico) e fora do "todas as modalidades".
// 2026111619: a modalidade de formulário escolhe a modalidade de check-list
// (`_informe_modalidade_texto.informemodalidadeid`); o formulário a herda e
// deixa de escolher a check-list.
// 2026111620: o mesmo para o aviso — a modalidade de aviso escolhe a modalidade
// de check-list (`_publicacao_modalidade.informemodalidadeid`) e o aviso a herda.
// 2026111621: "Fora do fluxo" só para formulários — a opção da modalidade de
// fluxo aparece e é gravada apenas com a modalidade Formulário marcada; o
// passo zera as já gravadas sem ela.
// 2026111622: a modalidade de enquete escolhe a modalidade de check-list
// (`_enquete_modalidade.informemodalidadeid`); a enquete encaminhada copia os
// itens (snapshot) e o analista os marca na Análise.
// 2026111623: selo "Nova informação" na Caixa — `_enquete.alteradoem` (última
// alteração no modal Verificar do formulário) e `_informe_reenvio_visto.vistoem`
// (quando cada usuário viu o formulário).
// 2026111624: diário de rotina pela matriz agenda × evento — o diário guarda os
// dias marcados (`_rotina.dias`) e cada registro várias legendas
// (`_rotina_registro.legendaids` + snapshot `legendas`); backfill dos existentes.
// 2026111625: o discente não faz cadastro — os grupos Cadastros e Currículo da
// matriz de Autorizações ficam travados para ele (`GRUPOS_BLOQUEADOS`), sem schema.
// 2026111626: o docente também não faz cadastro — grupo Cadastros travado para ele.
// 2026111627: o docente também não mexe no currículo — grupo Currículo travado para ele.
// 2026111628: relatório de avisos — a tabela Análise e arquivo perde o filtro de
// situação e mostra sempre todas.
// 2026111629: modal de Análise/Arquivo do formulário — a check-list esconde o
// papel ao lado do nome ("(Acompanha)", "(Analista, você)").
// 2026111630: relatório de avisos sem o item "Análise e arquivo" e o card dele
// (`TarefasAviso.svelte` removido); a análise e o arquivo do aviso ficam na Caixa.
// 2026111631: relatório de avisos — Analisar e Arquivar na coluna de ações dos
// Cadastrados (modal da Caixa).
// 2026111632: o gestor do Moodle analisa e arquiva qualquer aviso pelo Relatório
// de avisos (`tarefas::gestor_atua_no_aviso()` em `pode_concluir()`).
// 2026111633: relatório de avisos — Excluir selecionados nos Cadastrados (excluir_lote).
// 2026111634: Gestão → Aviso — os cards Novo aviso e Avisos cadastrados ficam na
// largura do card com o sidebar (`gs-conteudo-contido`).
// 2026111635: a correção de largura dos cards vale para todas as seções
// (theme.css, `:where()` nas colunas de conteúdo com sidebar).
// 2026111636: detalhe do aviso no Relatório sem o bloco "Aviso para impressão"
// e sem o Imprimir/PDF (que sairia em branco).
// 2026111637: detalhe do aviso sem Exportar CSV/Imprimir e fechado pela bottom navigation.
// 2026111638: relatório de avisos abre com Indicadores aberto.
// 2026111639: detalhe do aviso abre embaixo da tabela de Cadastrados.
// 2026111640: Cadastrados do relatório de avisos sem a nota do CSV.
// 2026111641: relatórios de enquetes e de formulários no padrão do relatório de
// avisos (Indicadores por padrão, Analisar/Arquivar e Excluir selecionados na linha,
// detalhe embaixo da tabela sem impressão nem CSV) e o gestor do Moodle atuando nas
// etapas de enquete e formulário (`tarefas::gestor_atua_no_fluxo()`).
// 2026111642: relatórios de lista de presença, diário de instrução e diário de rotina
// no padrão do relatório de avisos; Relatório em PDF mantido na lista e no diário de
// instrução e criado no diário de rotina; gestor atuando nas três modalidades.
// 2026111643: relatórios de programação e de cursos no padrão de UI do relatório de
// avisos (Indicadores por padrão, detalhe na página embaixo da tabela sem CSV/impressão,
// Excluir selecionados; cursos com seleção e paginação).
// 2026111644: indicadores do relatório de diários de rotina com os recursos do diário de
// instrução (filtros, KPIs, comparação de períodos, gráficos, alertas e gargalos).
// 2026111645: nova ordem da sidebar do Relatório (serviços — cursos e históricos —
// explorador e perfil cognitivo).
// 2026111646: perfil cognitivo — as legendas dos registros do diário de rotina entram
// nas condições da aula, junto dos fatos e metodologias do diário de instrução.
// 2026111647: Caixa reativa em todas as modalidades — a atualização de 30s troca
// os cards de aviso, enquete, lista e diários, não só os de formulário.
// 2026111648: modal Registrar ciência da lista de presença — "Observações do docente" vira "Observações".
// 2026111649: Detalhes da lista de presença (drawer da Caixa, Análise e Arquivo) só com
// o mapa do fluxo e a trilha de auditoria.
// 2026111650: Detalhes de formulário, aviso e enquete (drawer) também só com o mapa do
// fluxo e a trilha de auditoria.
// 2026111651: Detalhes da Caixa para todos os perfis; card de acompanhamento com a
// etapa atual (caixa_listar devolve etapaatual/etapastotal/etapasconcluidas).
// 2026111652: drawer de Detalhes volta com os cards de identificação acima do mapa;
// detalhe da metodologia didática em cards.
// 2026111653: diário de instrução — fatos observados com a sigla e o título da legenda.
// 2026111654: card de acompanhamento da saída sem a linha "Etapa N de M · tipo — usuário".
// 2026111655: lista de presença — "Observações do docente" vira "Observações" nos modais
// de Análise/Arquivo e no detalhe da Gestão.
// 2026111656: lista de presença — motivo da ausência com a sigla e o título da legenda
// (`lib/legendas.ts`, `rotuloLegenda()`).
// 2026111657: fix — diarios::salvar() volta a gravar o snapshot dos fatos observados
// (`$legendas` não era lido); fatos do diário com "SIGLA — Título".
// 2026111658: modal de Analisar a lista de presença sem a observação do discente nas presenças.
// 2026111659: modal Registrar ciência da lista de presença sem o texto de orientação.
// 2026111660: ciência da lista de presença — parecer salvo e reeditável antes de encaminhar.
// 2026111661: presenças do modal de Analisar a lista no desenho do Registrar ciência,
// com a observação de cada discente.
// 2026111662: botão Detalhes da Caixa com contorno (sys-botao-contorno).
// 2026111663: presenças da lista em tabela nos modais de ciência e de Analisar/Arquivo.
// 2026111664: informações do registro da lista em cards nos modais de ciência e de Analisar.
// 2026111665: informações do registro em cards em todas as modalidades do modal de
// Analisar/Arquivo (`cardsRegistro()`; DetalheCards com link, selo Nova e card largo).
// 2026111666: modal de Analisar o diário de instrução — sem a seção Fatos observados e
// discentes em tabela.
// 2026111667: diário de rotina — a descrição do registro passa a ser opcional.
// 2026111668: modalidade de diário de rotina (tabela _rotina_modalidade) com modalidade de
// fluxo, check-list e perfis; o diário de rotina escolhe a modalidade e herda o fluxo e a check-list.
// 2026111669: modalidade de diário de rotina abre na página da Gestão, com Exportar CSV e
// Upload em massa (entidade `rotina_modalidade`).
// 2026111670: Novo diário de rotina — check-list herdada no modal "Diário de rotina" (desenho gs-fm-checklist do Novo aviso).
// 2026111671: modalidade de diário de instrução (tabela _diario_modalidade) com modalidade de fluxo,
// check-list e perfis, CSV e upload; o diário de instrução escolhe a modalidade e herda o fluxo e a check-list.
// 2026111672: Novo diário de instrução — check-list herdada no modal "Diário de instrução" (como no diário de rotina).
// 2026111673: modalidade de lista de presença (tabela _lista_modalidade) com modalidade de fluxo,
// check-list e perfis, CSV e upload; a lista escolhe a modalidade e herda o fluxo e a check-list
// (no modal "Lista de presença"). Serviço base `modalidades_registro` para diário e lista.
// 2026111674: Gestão — Cadastros e Serviços com no máximo 4 atalhos por coluna (os grupos maiores abrem
// colunas lado a lado). Só frontend.
// 2026111675: usuário sem perfil (gestor, designação em vigor ou turma vinculada) deixa de ser
// discente por exclusão e não mexe no plugin: menu, páginas, API, upload e pluginfile recusam
// (string erro_sem_perfil).
// 2026111676: serviço Cronograma de aprendizagem (Gestão → Serviços): um plano por curso vinculado à turma
// do discente, com perfil por competências, unidades, ementas e conteúdos e a situação do
// Relatório discente; sem tabela (leitura). Upgrade libera a chave `plano` na linha do discente.
// 2026111677: Cronograma de aprendizagem reativo — a tela consulta a assinatura das situações
// (plano_aprendizagem_assinatura) a cada 10s e relê o plano quando o Relatório discente grava.
// 2026111678: Cronograma de aprendizagem — cada conteúdo curricular mostra as competências dele
// que também estão no perfil por competências do curso.
// 2026111679: Cronograma de aprendizagem — percentual de conclusão de cada competência do perfil
// pelos conteúdos curriculares concluídos que a têm.
// 2026111680: discente (só esse perfil) sem acesso aos Relatórios — página, menu de seções e API
// recusam (erro_sem_relatorios); grupo Relatórios travado na matriz do discente.
// 2026111681: ordem do currículo — posição da unidade didática no currículo e ordem das
// ementas e dos conteúdos curriculares de cada unidade, reposicionáveis no
// formulário do currículo (`_curriculo_vinculo.sortorder`/`ordemementas`,
// passo 2026111681).
// 2026111682: Nível de complexidade removido do plugin (atalho do grupo Curricular,
// serviço, API, CSV e chave da matriz de Autorizações); a tabela é arquivada
// (GA-07) e descartada no passo 2026111682.
// 2026111683: Caixa — cada card escolhe se mostra a caixa de entrada ou a de saída
// (seletor "Mostrar"); a disposição salva guarda a coluna e a caixa mostrada.
// 2026111684: unidade didática escolhe ocupações (`_unidade_curricular.ocupacaoids`,
// passo 2026111684); perfis por competências e certificações são herdados delas.
// 2026111685: relatório de enquetes — item Relatórios na bottom navigation, com a
// multiseleção das enquetes e o PDF agregado por modalidade (relatorio_enquetes_agregado).
// 2026111686: Unidades didáticas cadastradas — "Excluir com ementas e conteúdos"
// (unidade_excluir_cascata): sai o que é só da unidade; o compartilhado perde a ligação.
// 2026111687: modalidade de enquete com metadados curriculares opcionais — cursos,
// unidades didáticas, ementas e conteúdos curriculares (passo 2026111687).
// 2026111689: pré-requisitos no formulário do currículo — cada unidade vinculada
// escolhe, na aba Vínculo, as outras unidades do currículo que exige
// (`_curriculo_vinculo.prerequisitoids`, sem ciclo); a coluna provisória
// `_unidade_curricular.prerequisitoids` sai (passo 2026111689, arquivada).
// 2026111690: ocupações (com perfis por competências e certificações herdados)
// saem da unidade didática e vão para a unidade no currículo
// (`_curriculo_vinculo.ocupacaoids`, passo 2026111690, com arquivo do descarte).
// 2026111691: as colunas provisórias de ocupação no próprio currículo saem
// (copiadas para os vínculos, arquivadas e descartadas).
// 2026111692: embutido.php?fluxo=diario|listapresenca — novo diário de instrução
// e nova lista de presença embutidos (layout embedded, só o card do formulário),
// abertos pelo formato de curso Moderno em um modal sobre a programação (iframe;
// Esc e salvo avisados por postMessage).
// 2026111693: curriculos::avaliacoes_do_curso_moodle() e salvar_avaliacoes_de_vinculo()
// — o modal de avaliações do plano de unidade didática do formato de curso Moderno
// lê e grava as avaliações de cada unidade vinculada ao curso (mesma validação e
// reconciliação de salvar_vinculos(), com auditoria `curriculo_avaliacoes_salvar`).
// 2026111694: a especialidade pode ser relacionada com uma ou mais ocupações
// (`_especialidade.ocupacaoids`, JSON opcional), no formulário, na lista, no
// detalhe e no CSV; excluir a ocupação a retira das especialidades.
// 2026111695: o Dashboard passa a refletir o plugin todo — diário de rotina
// (área, volume e fluxos abertos), mais cadastros e o card Indicadores
// acadêmicos (notas, situação acadêmica, gestão de conteúdo e análise
// cognitiva); o botão Abrir relatórios sai do resumo executivo.
// 2026111696: na Matriz do Design de currículo cada módulo ganha uma cor da
// paleta do tema, aplicada às unidades didáticas dele, à linha e à legenda.
// 2026111697: a Matriz do Design de currículo organiza as unidades didáticas
// pelos campos curriculares (primeira coluna); o módulo fica só na cor da unidade.
// 2026111698: a Matriz do Design de currículo ganha o seletor de curso acadêmico
// (e de currículo, quando o curso tem mais de um) e mostra só o currículo escolhido.
// 2026111699: o relatório de cursos ganha o item Relatórios na bottom navigation:
// escolhe um curso acadêmico e mostra todas as seções do detalhe dele na mesma página.
// 2026111700: o card Relatórios do relatório de cursos passa ao desenho do
// Relatorio_Curricular_Visual.pdf (paineis/RelatorioCurricular.svelte).
// 2026111701: o card Relatórios do relatório de cursos perde a faixa escura do título.
// 2026111702: o relatório curricular visual do curso perde a Leitura rápida do mapa curricular.
// 2026111703: a Organização da matriz curricular do relatório de curso ganha a matriz
// (campos curriculares × períodos, módulo pela cor) e as colunas Campo curricular e Módulo.
// 2026111704: o card Unidades didáticas do relatório de curso mostra as modalidades das unidades.
// 2026111705: o relatório curricular do curso desdobra as unidades didáticas no padrão do
// Modelo do Design de currículo (dados, avaliações e conteúdos ementa a ementa).
// 2026111706: no relatório curricular do curso o Projeto pedagógico sobe para logo abaixo da identificação.
// 2026111707: no relatório curricular do curso, Perfil, turma e especialidade sobe para abaixo do Projeto pedagógico.
// 2026111708: a Organização da matriz do relatório de curso mostra a % da carga horária por
// período e por unidade; a Visão por período saiu.
// 2026111709: a Organização da matriz do relatório de curso mostra as avaliações de cada unidade.
// 2026111710: a Distribuição dos conteúdos curriculares vai para o fim do relatório curricular do curso.
// 2026111711: a regra de avaliação da unidade e a frequência de referência vão para o Projeto pedagógico do relatório curricular.
// 2026111712: a Identificação do curso do relatório curricular passa a duas colunas (campo, informação).
// 2026111713: o relatório curricular do curso não mostra mais a descrição das unidades didáticas.
// 2026111714: o relatório curricular do curso não mostra mais a descrição das ementas.
// 2026111715: a Matriz do Design de currículo mostra as competências do perfil do curso com a
// quantidade e a % de conteúdos relacionados; o relatório curricular troca "Painel curricular" pelo nome do curso.
// 2026111716: o desdobramento das unidades didáticas do relatório curricular do curso fica em accordions.
// 2026111717: o relatório curricular do curso ganha as competências do perfil com a quantidade e a %
// de conteúdos relacionados (relatorio_curso devolve as competências do perfil e do conteúdo).
// 2026111718: no formulário do currículo cada avaliação escolhe um quiz só do Moodle (seleção única).
// 2026111719: no relatório curricular do curso, "Avaliações e acompanhamento" passa a "Plano de avaliação".
// 2026111720: o relatório curricular do curso oculta as notas de resumo (estrutura curricular, carga
// da matriz, base das competências, contagem das avaliações e base da distribuição).
// 2026111721: a regra de avaliação da unidade e a frequência de referência vão para a Identificação do curso, depois da sigla do PPC.
// 2026111722: Turma e Especialidade vão para a Identificação do curso, depois do perfil por competências.
// 2026111723: o relatório curricular do curso perde os blocos Projeto pedagógico e Perfil, turma e
// especialidade; fica a Identificação do curso.
// 2026111724: a Identificação do curso perde Situação do vínculo e Vínculos; o Início do currículo sobe para depois do Currículo.
// 2026111725: a modalidade de formulário passa a ser do tipo Formulário ou Enquete; a do tipo Enquete
// exige modalidade de fluxo "Fora do fluxo" e monta páginas e perguntas como a Nova enquete
// (`_informe_modalidade_texto.natureza`/`perguntas`), respondidas pelo usuário que acompanha o fluxo.
// 2026111726: a modalidade de formulário do tipo Enquete escolhe, opcionais, os metadados curriculares
// (cursos, unidades didáticas, ementas e conteúdos curriculares), como a modalidade de enquete.
// 2026111727: o serviço de enquete e a modalidade de enquete saem do plugin. A tabela
// `_enquete_modalidade` (e os registros da modalidade `enquete`, quando houver) é arquivada
// em moodledata/migracao (GA-07) e descartada; a modalidade `enquete` sai das modalidades
// de fluxo e as chaves `enquete`/`enquetemodalidade`/`rel_enquete` saem da matriz. O
// formulário (inclusive o do tipo Enquete) segue no núcleo comum do fluxo.
// 2026111728: Cronograma de aprendizagem editável — tabela `_plano_evento` (por curso acadêmico e
// unidade didática, cada tópico do curso do Moodle com eventos da programação e, por evento,
// metodologias, ementas e conteúdos); execução da situação por discente e avaliações
// compartilhadas com o currículo. O docente recebe a chave `plano` na matriz.
// 2026111729: edição do Cronograma de aprendizagem na disposição da referência
// `planoAprendizagem.png` — tópicos, calendário com os eventos do dia e o
// currículo do tópico (`plano/EditorPlano.svelte`); sem mudança de schema.
// 2026111730: execução do Cronograma de aprendizagem em lote — vários discentes marcados e
// várias ementas/conteúdos escolhidos, com a situação aplicada a todos de uma vez
// (`plano_aprendizagem_situacoes`/`_salvar`); sem mudança de schema.
// 2026111731: ficha do projeto didático na unidade didática — a categoria
// "Projeto didático" abre a ficha do projeto na própria unidade (período de
// realização e os textos de justificativa, objetivos, metodologia,
// desenvolvimento, recursos, cronograma, avaliação e referências), gravada em
// `_unidade_curricular.projetoinicio`/`projetofim`/`projetocampos` (passo
// 2026111731). A tela segue a referência `Interface CADA_ Novo projeto didático.png`,
// com as quatro etapas da ficha.
// 2026111732: a ficha do projeto didático fica em duas etapas — Caracterização
// (relevância da atividade, contextualização e problema identificado) e Cronograma
// de atividades (atividades com etapas, conteúdos curriculares relacionados e
// local). A Identificação (período de realização) e o Planejamento saem: as colunas
// `_unidade_curricular.projetoinicio`/`projetofim` são arquivadas em
// moodledata/migracao e descartadas (GA-07) e o cronograma passa a viver em
// `_unidade_curricular.projetoatividades`.
// 2026111733: as etapas do cronograma do projeto didático deixam de relacionar conteúdos
// curriculares — o JSON `projetoatividades` guarda só título e local. O cronograma antigo é
// arquivado em moodledata/migracao (GA-07) antes de os `conteudoids` saírem do JSON.
// 2026111734: o planejamento do projeto didático inverte a hierarquia — a ficha agora lista
// etapas (com título e recursos necessários) e cada etapa reúne as suas atividades (título
// e local); a Caracterização começa pela contextualização e a relevância passa a se chamar
// relevância do projeto. O cronograma antigo é arquivado em moodledata/migracao (GA-07)
// antes de `projetoatividades` ser reescrito no formato novo (passo 2026111734).
// 2026111735: o Arquivo da unidade didática reconhece também o documento do projeto
// didático (PROJETO DIDÁTICO / CARACTERIZAÇÃO / PLANEJAMENTO com a tabela Etapa ×
// Atividades × Recursos): a unidade entra com o tipo Projeto didático e a ficha
// preenchida. Strings novas de aviso/erro da prévia; sem mudança de schema.
// 2026111736: o Planejamento do projeto didático vira Atividades — lista só de títulos,
// sem etapas nem local — e os recursos passam a ser um campo único da ficha
// (projetocampos.recursos). As fichas no formato de etapas são arquivadas em
// moodledata/migracao (GA-07) e convertidas. O Arquivo lê o documento novo
// (ATIVIDADES em tabela + RECURSOS).
// 2026111737: a unidade didática da categoria Atividade complementar ganha a ficha do
// projeto didático (Caracterização e Atividades, nas mesmas colunas projetocampos/
// projetoatividades), sem Relevância nem Problema identificado e com a modalidade da
// atividade (curso, palestra, oficina, evento, visita técnica ou outros) antes da
// Contextualização. String nova de erro; sem mudança de schema.
// 2026111738: a categoria Estágio supervisionado ganha a ficha do projeto didático
// (Caracterização e Atividades, nas colunas projetocampos/projetoatividades), sem
// Relevância nem Problema identificado, com o Nome da organização concedente antes da
// Contextualização e sem Recursos nas atividades. Sem mudança de schema.
// 2026111739: diário de instrução com metodologias, ementas e conteúdos por discente
// (`_diario_aluno.metodologiaids`/`ementaids`/`conteudoids`, JSON), iniciados com o plano
// de aprendizagem do evento; os diários gravados recebem a seleção do diário.
// 2026111740: o Diário de instrução vira o Diário de aprendizagem — sem modalidade
// nem fluxo, edita o plano de cada discente presente nos eventos (tabela nova
// `_plano_discente_evento`: observação, fatos observados, metodologias, ementas e conteúdos
// por discente e evento). Os diários de instrução (dados de teste), as tabelas `_diario*` e a
// modalidade de diário de instrução são arquivados em moodledata/migracao e descartados.
// 2026111741: diário de aprendizagem — `diario_dados` deixa a chave vazia de
// cada discente antes do cronograma de aprendizagem da turma (os campos são ligados por `bind`). E o
// registro do título no cabeçalho do fluxo (`cabecalhoFluxo.ts`) passa a rodar em
// `untrack`: o `registrar` do App lia e gravava `titulosFormulario`, e o efeito do
// formulário se reexecutava para sempre (`effect_update_depth_exceeded` ao abrir o
// serviço na página). Só frontend.
// 2026111744: Cronograma de aprendizagem — a Edição do plano passa a escolher primeiro os
// tópicos (vários), as metodologias, as ementas e os conteúdos e só depois os eventos
// que recebem essas escolhas, em ciclos; o Salvar envia a lista completa de cada tópico
// alterado (`plano_aprendizagem_topico_salvar` substitui a lista do tópico). Cada evento
// do plano ganhou o Editar das próprias escolhas, sem reaplicar os demais, e a marcação
// de eventos atravessa os dias (o Aplicar leva as escolhas aos marcados de vários dias
// de uma vez).
// 2026111745: Diário de aprendizagem — o Abrir diário só habilita com lista de
// presença **e** cronograma de aprendizagem em todos os eventos selecionados
// (`planos_aprendizagem::eventos_planejados()` → `planejado` em `eventos_do_mes()`, com
// o selo Sem cronograma de aprendizagem na matriz). Sem schema.
// 2026111746: Diário de aprendizagem — o evento sem plano não é mais
// selecionável, o card mostra o motivo (unidade sem plano × evento fora do plano,
// `planomotivo` em `eventos_do_mes()`) e o atalho que abre o Cronograma de aprendizagem
// na unidade (`?abrir=plano&unidadeid=N`); o seletor de curso lista só os cursos
// do Moodle com designação vigente em alguma unidade (`diarios::cursos()` recebe o
// usuário). Sem schema.
// 2026111747: Diário de aprendizagem — a gestão (`manage`) vê todos os cursos
// acadêmicos no seletor (`diarios::cursos()`); a lista de presença mostra o aviso e o
// atalho Montar plano quando a unidade do evento ainda não tem cronograma de aprendizagem
// (`eventos_do_mes()` calcula `planejado`/`planomotivo` também na leitura da lista).
// 2026111748: o mesmo aviso e atalho Montar plano chega ao diário de rotina (snippet
// `avisoEvento` do `MatrizSelecaoEventos`) e à Programação (`planomotivo` em
// `programacao::matriz()`), no componente `programacao/AvisoSemPlano.svelte`.
// 2026111749: o aviso de evento sem plano vira um componente único (lista, diário de
// plano, diário de rotina e Programação) e chega ao detalhe do dia da Programação.
// Sem schema.
// 2026111750: Cronograma de aprendizagem — na Visualização, quem edita a unidade (gestão e
// docente designado) corrige as observações e os fatos observados do discente escolhido em
// cada evento (`plano_aprendizagem_observacao_salvar` → `planos_aprendizagem::salvar_observacao()`,
// só esses dois campos de `_plano_discente_evento`); sem registro, ele nasce se o discente
// estiver presente numa lista do evento. Sem schema.
// 2026111751: Cronograma de aprendizagem — o discente (quem não edita a unidade) só vê os
// eventos da sua subturma (`_programacao_evento.subturmaids` com uma subturma dele; o
// evento sem subturma é da turma inteira e continua visível), recortados no servidor em
// `planos_aprendizagem::plano()`. Sem schema.
// 2026111752: Cronograma de aprendizagem — cada conteúdo curricular da unidade mostra quantos
// eventos distintos do plano gravado o trabalham (`eventos` em `plano()`). Sem schema.
// 2026111753: Cronograma de aprendizagem — cada ementa também mostra quantos eventos distintos
// do plano gravado a trabalham (`eventos` da ementa em `plano()`). Sem schema.
// 2026111754: Cronograma de aprendizagem — a Visualização ganha o desenho de
// planoAprendizagemModelo.png (`plano/VisualizacaoPlano.svelte`): faixa da unidade, tópicos
// com a linha do tempo dos eventos e o status do diário, conteúdos com progresso e as
// avaliações em cards. `plano()` devolve `registros` por evento e `quizdatas`. Sem schema.
// 2026111755: o Cronograma de aprendizagem abre na Visualização para todos (o atalho Montar
// plano continua na Edição), e `shell::require_css()` põe a data do CSS na URL (`?v=`):
// sem ela o navegador reaproveitava o CSS antigo depois de um rebuild. Sem schema.
// 2026111756: Cronograma de aprendizagem reativo — `plano_aprendizagem_versao`
// (`planos_aprendizagem::versao()`: cronograma de aprendizagem da turma, diários dos eventos do plano e
// situações) consultada a cada 30s com a aba visível e ao voltar à aba, mais o aviso
// imediato entre abas (`lib/planoAlterado.ts`) quando o diário é gravado. Sem schema.
// 2026111757: Diário de aprendizagem — grava o plano de todos os discentes da
// lista de presença dos eventos, presentes e ausentes (`diarios::estudantes_do_diario()`
// devolve `presenca` P/A e o `motivo`), com o ausente destacado; o Plano mostra
// "Ausente" no evento e registra observações de ausentes. Sem schema.
// 2026111758: Diário de aprendizagem — o plano de cada discente sinaliza as
// metodologias, ementas e conteúdos que divergem do cronograma de aprendizagem da turma nos eventos (a mais:
// fora do cronograma de aprendizagem da turma; a menos: previstos e não marcados). Só frontend; sem schema.
// 2026111759: Cronograma de aprendizagem — a Visualização vira o Calendário de aprendizagem
// (`PainelPlano.png`): progresso da unidade, filtros, calendário Mês/Semana/Lista, eventos
// do dia, avaliações no mês, prazos do diário e legenda. Só frontend; sem schema.
// 2026111760: Diário de aprendizagem — lista "Diários de aprendizagem
// cadastrados" no fim do formulário (gestão): um diário por evento com os discentes,
// Detalhes na linha, Exportar CSV, exclusão em lote e Excluir (`diario_listar`/
// `diario_excluir`, `manage`, auditado em `plano_discente_evento`). Sem schema.
// 2026111761: Situação acadêmica sai do Relatório discente (agora só leitura) e fica no
// Cronograma de aprendizagem — a Execução ganha a situação do curso acadêmico — e no Diário de
// aprendizagem, que edita a situação do discente nas ementas e nos conteúdos das
// unidades dos eventos (`diario_situacoes_salvar` → `diarios::salvar_situacoes()`,
// auditado em `historico_status`). Sem schema.
// 2026111762: Cronograma de aprendizagem — a Visualização perde os Prazos (Diário de
// aprendizagem): card, filtro, marca no calendário e legenda. Só frontend; sem schema.
// 2026111763: Cronograma de aprendizagem — o cabeçalho da Visualização perde o ícone e o título
// passa a ser "curso acadêmico | unidade didática". Só frontend; sem schema.
// 2026111764: Cronograma de aprendizagem — a Visualização mostra o que o Diário de
// aprendizagem registrou para o discente fora do cronograma de aprendizagem da turma (selo no evento, quadro de
// diferenças e o card Customização do cronograma de aprendizagem). Só frontend; sem schema.
// 2026111765: Diário de aprendizagem — o selo "N no plano" da matriz fica reativo
// (relê ao gravar, ao excluir, ao aviso entre abas e a cada 30s, sem piscar). Só frontend.
// 2026111766: Situação acadêmica automática — sai todo controle manual (Relatório
// discente, Execução do plano, Diário e as APIs de gravação) e a situação do curso; a
// situação da unidade, das ementas e dos conteúdos é recalculada pelo Diário de
// aprendizagem sobre os eventos do plano (`situacoes_academicas`). As linhas manuais são
// arquivadas em moodledata/migracao e o recálculo roda no upgrade.
// 2026111767: Diário de aprendizagem — evento com reprogramação na lista de
// presença usa a unidade reprogramada (ementas, conteúdos, designação e snapshot); a
// situação automática conta o evento na unidade reprogramada e, com ementa/conteúdo
// divergente no diário do discente, conta o registrado para ele. Recalcula no upgrade.
// 2026111768: Cronograma de aprendizagem — o evento reprogramado pela lista de presença aparece
// na unidade reprogramada (`plano()` devolve `reprogramados` e, por evento,
// `reprogramadode`/`reprogramadopara`); a original o mostra com "Reprogramado para". Sem schema.
// 2026111769: Cronograma de aprendizagem — o evento reprogramado para a unidade fica fora da
// Edição (calendário do editor e `salvar_topico()`) e dos tópicos dela. Sem schema.
// 2026111770: Cronograma de aprendizagem — a barra de progresso de cada conteúdo, com discente,
// vem do servidor (`progresso` do conteúdo em `plano()`, `situacoes_academicas::
// progresso_conteudos()`), pela mesma regra da situação gravada. Sem schema.
// 2026111771: Perfil cognitivo — o dia mais próximo com registro é escolhido por fonte
// (cronograma de aprendizagem e rotina), para a rotina do dia não esconder o plano da aula
// anterior; o CLI apagar_eventos_agenda confere o diário de plano. Sem schema.
// 2026111772: Perfil cognitivo — Mapa das funções cognitivas (fase 1): a habilidade em cada
// função na régua da TRI (θ_f, escala 0–100 com intervalo de 95%), faixa hipotética, posição
// em relação ao próprio discente (Bonferroni) e evolução semanal; o CSV de função cognitiva
// passa a importar a sigla. Sem schema.
// 2026111773: Funções cognitivas arquivadas — o classificador não as oferece para relação nova
// (`erro_classificador_funcao_arquivada`; o upload prefere a ativa na sigla repetida) e o
// Perfil/mapa mostram só as ativas e as arquivadas com respostas, com o selo. Sem schema.
// 2026111774: Configuração cognitiva (fase 2): cadastro dos arquétipos de perfil — Título, sigla,
// descrição e as funções cognitivas com pesos —, com CSV, Autorizações e a cascata ao excluir
// uma função. Tabela nova `local_gestaoacademica_configuracao_cognitiva`.
// 2026111775: Perfil cognitivo — Compatibilidade com as configurações cognitivas (fase 3):
// pontuação ponderada sobre o mapa das funções, intervalo com a covariância das respostas
// compartilhadas, cobertura mínima e predominante só com separação além do erro. Sem schema.
// 2026111776: O cadastro de atividades especializadas saiu do plugin (tela, serviço, API, CSV,
// Dashboard e chave `itens` da matriz): a tabela `local_gestaoacademica_neuro_atividade` é
// arquivada em moodledata/migracao e descartada (passo 2026111776).
// 2026111777: Perfil cognitivo — Orientação pedagógica (fase 4): a função cognitiva guarda as
// metodologias didáticas indicadas (`metodologiaids`, também no CSV); o Perfil mostra as funções a
// priorizar e os pontos de apoio, e o snapshot do Parecer cognitivo (versão 3) congela o mapa, a
// compatibilidade e a orientação.
// 2026111778: Perfil cognitivo — compatibilidade pelo **formato** do perfil (correlação entre as
// medidas do discente e os pesos da configuração, com intervalo por sorteios da covariância das
// medidas e predominância por separação nos sorteios), motor `correspondencia_perfis`
// independente da fonte; a média ponderada fica como nível. Sem schema.
// 2026111779: Avaliação por formulário do tipo Enquete — cadastro de características sociais;
// as perguntas de escala (Likert 5 e 1 a 10) se relacionam com característica social, função
// cognitiva ou legenda (no snapshot do formulário); a modalidade tem o peso do instrumento; o
// Perfil cognitivo consolida as notas do discente (autoavaliação).
// 2026111780: Perfis sociais — cadastro dos arquétipos (características sociais com pesos) e a
// sugestão dos perfis no Perfil cognitivo pelo mesmo motor de formato (`correspondencia_perfis`)
// sobre as notas das avaliações por formulário.
// 2026111781: Relatório — o item "Perfil cognitivo" da sidebar (título, rótulo da matriz de
// Autorizações e o placeholder do parecer) passa a se chamar "Perfil discente".
// 2026111782: Gestão › Cadastros — "Configuração cognitiva" passa a se chamar "Perfil cognitivo" na tela
// (atalho, formulário, lista, detalhe, matriz de Autorizações, mensagens e o card de compatibilidade do
// Relatório); o Título novo nasce com o prefixo Perfil_cognitivo_. Tabela, ações e chaves não mudam.
// 2026111783: Formulário do tipo Enquete com avaliados — o envio escolhe uma turma e os usuários
// avaliados (_enquete.avaliadoturmaid/valiadoids); cada destinatário responde as perguntas sobre
// cada avaliado, menos sobre si, e cada resposta guarda o valiadoid. O Perfil discente consolida a
// avaliação por pares como instrumento separado da autoavaliação.
// 2026111784: Avaliados por pergunta — o usuário avaliado vira metadado da pergunta Likert 5 da
// modalidade de formulário (avaliadoids na pergunta e no snapshot), como a relação com a
// característica social; o destinatário responde uma vez. A escolha de turma e avaliados no envio
// sai, com _enquete.avaliadoturmaid/avaliadoids e _resposta.avaliadoid (arquivados, GA-07).
// 2026111785: Perfil discente no desenho de perfilDiscente.png — cabeçalho do discente (recorte,
// última avaliação, PDF e Editar parecer), abas (Visão geral, Funções cognitivas, Perfis cognitivos,
// Características sociais, Análises detalhadas e Parecer) e a Visão geral com indicadores, mapa,
// funções, compatibilidade, características, perfis sociais, evolução, orientação e parecer. Sem schema.
// 2026111786: Modal de perguntas da modalidade de formulário — 1120px; vários enunciados de uma vez
// (um por linha); seleção de perguntas entre páginas e o painel "Aplicar às selecionadas" com o
// "Relacionar com" e os "Avaliados" (substituir ou acrescentar), e as escolhas já usadas para
// reaplicar. Só tela: o JSON das perguntas não muda.
// 2026111787: Modal de perguntas — o painel "Aplicar às selecionadas" num bloco só ("Relacionar com e
// avaliados", com "Manter" em cada campo) e sem os campos de relação e avaliados em cada pergunta Likert
// (a pergunta mostra só o resumo do que tem). Só tela.
// 2026111788: "Relacionar com" e avaliados em todos os tipos de pergunta da modalidade de formulário
// do tipo Enquete (menos o rótulo), não só no Likert/escala; só as de escala geram nota no Perfil discente
// (enquetes::TIPOS_COM_NOTA), nas demais ficam como metadado. Sem schema.
// 2026111789: Modal de perguntas — o "Relacionar com" ganha Usuários (os antigos Avaliados) e os metadados
// curriculares (curso, unidade didática, ementa e conteúdo; `curriculares` na pergunta e no snapshot,
// validados em enquetes::curriculares_da_pergunta() e limpos na exclusão por informes::remover_curricular()),
// aplicados um relacionamento por vez. Sem schema.
// 2026111790: O "Relacionar com" saiu da modalidade de formulário e foi para o modal "Nova enquete"
// (RelacionarPerguntas.svelte): cada pergunta tem caixa de seleção e as marcadas recebem característica
// social, função cognitiva, legenda, usuários, curso, unidade didática, ementa, conteúdo curricular ou
// competência (`competenciaids`, enquetes::METADADOS_PERGUNTA). `informe_salvar` aceita `relacionamentos`
// e informes::aplicar_relacionamentos() grava no snapshot do envio. Sem schema.
// 2026111791: Cronograma de aprendizagem sem os textos de apoio (progresso sem discente, divergências sem
// discente, avaliações sem data, ajudas dos tópicos e da marcação de eventos). Só tela.
// 2026111792: O "Montar plano" da Programação leva os eventos (`eventoids`): a Edição do plano abre no
// dia deles, com os eventos já marcados. Sem schema.
// 2026111793: Programação no desenho do Painel de Programação.png: barra com curso, agendas, indicadores
// da semana e Novo evento; filtro e período da semana; dias recolhíveis com contagens; coluna Intervalo
// entre tempos; subturmas na coluna da agenda; card compacto com Montar plano. Agenda no Tempos de
// instruções do plano. Sem schema.
// 2026111794: Lista de presença e diário de aprendizagem no mesmo desenho da Programação (barra com
// curso, agendas e indicadores, faixa da modalidade, filtro, semana recolhível e card compacto);
// MatrizAgendaEvento removido. Sem schema.
// 2026111795: Diário de aprendizagem com a opção "Sem designação vigente": quem tem papel de docente no
// curso do Moodle da unidade seleciona eventos sem designação; a linha grava `semdesignacao` e o
// `docentenome` (passo 2026111795) e a auditoria registra a opção e o docente.
// 2026111796: Cronograma de aprendizagem mostra as competências do perfil por competências do curso com a
// porcentagem de conclusão (conteúdos do currículo que a desenvolvem concluídos; média da turma sem
// discente) e o recorte da unidade. Sem schema.
// 2026111797: Modal de nova lista de presença / novo diário do Cronograma de aprendizagem ocupa quase toda
// a tela (largura e altura). Sem schema.
// 2026111798: o mesmo modal 2% menor (largura e altura). Sem schema.
// 2026111799: Novo diário de aprendizagem e novo diário de rotina abertos pelo Cronograma de aprendizagem
// com o tamanho do modal da nova lista de presença. Sem schema.
// 2026111800: Limpeza e componentes compartilhados: métodos sem uso fora dos serviços (legenda, caixa,
// diário, plano e histórico), validação dos pesos e leitura de datas em `comum`, cadastro único dos
// perfis com pesos (configuração cognitiva e perfil social), bloco de upload do CSV num componente
// (`gestao/EntradaCsv.svelte`) e tipos do Relatório em `relatorios/tiposPainel.ts`. Sem schema.
// 2026111801: Relatório dividido por modalidade: sidebar (`paineis/MenuRelatorios`), detalhe da lista de
// presença (`paineis/DetalheListaPresenca`), detalhe do curso (`paineis/DetalheCursoAcademico`) e da
// programação (`paineis/DetalheProgramacao`) saem do `RelatoriosPainel`; o bloco "Métricas do fluxo"
// (informe e registro) vira `paineis/MetricasFluxo`. O estilo do painel sai do `<style>` e fica em
// `relatorios/app.css` (não no tema, por causa das regras de impressão), e a paleta dos gráficos passa a
// ser `PALETA_GRAFICO` de `lib/graficos/tema`. Sem schema.
// 2026111802: Modalidade de formulário do tipo Enquete sem o campo de metadados curriculares
// (cursos, unidades didáticas, ementas e conteúdos): o cadastro deixa de restringir as opções do
// "Relacionar com" das perguntas, que passam a oferecer o cadastro inteiro.
// 2026111803: o suporte aos metadados curriculares da modalidade sai do backend: as colunas
// `cursoids`/`unidadeids`/`ementaids`/`conteudoids` de `_informe_modalidade_texto` são arquivadas
// em moodledata/migracao e descartadas (GA-07), `enquetes::METADADOS_MODALIDADE`, a leitura de
// títulos e a cascata da modalidade saem; as listas das perguntas (`curriculares`) continuam.
// 2026111804: o Cronograma de aprendizagem deixava de carregar ("erro interno") nas unidades com
// eventos: a contagem de listas de presença por evento filtrava `_lista_presenca.diario`, coluna
// descartada com o diário de instrução. O filtro sai e o campo sai também do install.xml. Sem schema.
// 2026111805: o discente não vê mais o Perfil discente, nem o próprio: saem a exceção
// `roteador::leitura_propria` (neuro_relatorio/cognitivo_parecer_listar com o próprio userid), o
// `proprio` do `embutido.php?fluxo=perfil` e do `NeuroRelatorio`. Sem schema.
// 2026111806: Visualização do Cronograma de aprendizagem em cinco abas (Calendário, Avaliações no mês,
// Customização, Conteúdos da unidade e Competências do perfil), sem os accordions. Só tela; sem schema.
// 2026111807: o discente não vê mais as informações do curso (relatório de curso embutido na página do
// curso): `embutido.php?fluxo=curriculo` e `relatorio_curriculo_embutido` exigem `roteador::le_relatorio_curso()`
// (gestão ou `rel_curso`, nunca só discente), também usado pelo formato Moderno para esconder o botão.
// 2026111808: no Cronograma de aprendizagem o cartão "Progresso da unidade" vira "Progresso da <modalidade
// da unidade didática>" (Disciplina, Projeto didático...): o plano devolve `unidade.modalidade` (nome do tipo). Sem schema.
// 2026111809: botão de modo "Edição do plano" do Cronograma de aprendizagem vira "Edição do cronograma". Só tela.
// 2026111810: Cronograma de aprendizagem — "Instruções de <dia>" em colunas, uma por agenda (cada coluna
// com a linha do tempo das suas instruções; a agenda sai do texto do card). Só tela.
// 2026111811: Cronograma de aprendizagem — o cartão "Instruções de <dia>" vira "Tempos de instrução de <dia>". Só tela.
// 2026111812: Cronograma de aprendizagem — a aba e o cartão "Conteúdos da unidade" viram "Conteúdos da
// <modalidade da unidade didática>" (do Estágio supervisionado, do Projeto didático). Só tela.
// 2026111813: Cronograma de aprendizagem — seletor "Unidade didática" (sem "(currículo do projeto pedagógico)") e a
// árvore de conteúdos com o nível 1 embaixo (os menores níveis embaixo). Só tela.
// 2026111814: Cronograma de aprendizagem — a aba Competências do perfil não mostra mais a nota da conclusão
// (turma/discente) nem a descrição do perfil por competências. Só tela.
// 2026111815: "Carregando o plano…" vira "Carregando o cronograma…" no Cronograma de aprendizagem. Só tela.
// 2026111816: "Tempos de instruções no plano" vira "Tempos de instruções no cronograma". Só tela.
// 2026111817: botão "Salvar plano" da Edição do cronograma vira "Salvar cronograma". Só tela.
// 2026111818: selo "No plano" do Cronograma de aprendizagem vira "No cronograma". Só tela.
// 2026111819: "Explorador de formação" passa a se chamar "Explorador de competências" (sidebar do
// Relatório, título, matriz de Autorizações). Código e chave `rel_explorador` mantêm o nome. Só texto.
// 2026111820: Cronograma de aprendizagem — botão "Abrir no Explorador de competências" na aba Competências do
// perfil: relatorio.php?secao=explorador&curso=&curriculos=&unidade=&competencias= abre o Explorador já filtrado
// (curso, currículos da unidade, unidade e competências dos conteúdos dela). O plano devolve
// `unidade.curriculoids`; o botão só aparece para quem lê o Explorador (`exploradorUrl`). Sem schema.
// 2026111821: o Explorador de competências sai do Relatório (sidebar, seção e ?secao=explorador) e vai para a
// Gestão curricular, com atalho logo abaixo do Currículo (modo `explorador` do App da Gestão). O botão do
// Cronograma abre gestao.php?abrir=explorador&curso=&curriculos=&unidadeid=&competencias=. A chave da
// matriz continua `rel_explorador` (mesmas permissões). Sem schema.
// 2026111822: o card "Relatórios" do relatório de cursos (curso acadêmico + relatório curricular visual e
// Imprimir/PDF) sai do Relatório e vira o atalho "Relatório de curso" da Gestão curricular, logo abaixo de
// Curso (`curricular/RelatorioCursoGestao.svelte`, modo `relatorio_curso`). Nova leitura `relatorio_cursos`
// (lista dos cursos, chave `rel_curso`); o atalho aparece com `podeRelatorioCurso` (`le_relatorio_curso()`). Sem schema.
// 2026111823: o Perfil discente sai da sidebar do Relatório e vira o atalho "Perfil discente" da Gestão
// curricular, logo abaixo do Explorador de competências (`curricular/PerfilDiscenteGestao.svelte` sobre o
// `NeuroRelatorio`, modo `perfil_discente`); aparece com `podePerfilDiscente` (`le_perfil_discente()`). Leituras e
// chave `rel_neuro` sem mudança. Sem schema.
// 2026111824: uma lista de presença por evento: `listas_presenca::salvar_lista()` recusa evento que já está em
// outra lista (`erro_lista_presenca_evento_com_lista`; na edição a própria lista não conta), com trava por evento
// até o fim da requisição (`erro_lista_presenca_evento_ocupado`). Vale para o formulário e para o CSV. A matriz
// do formulário bloqueia o evento e mostra o selo "Já tem lista de presença". Sem schema.
// 2026111825: um diário de aprendizagem por evento (`diarios::salvar()` recusa evento com diário de outra pessoa,
// `erro_diario_evento_com_diario`; o autor regrava o seu e a gestão qualquer um) e um diário de rotina por dia em
// cada curso acadêmico (`rotinas::salvar()`, `erro_rotina_dia_com_diario`; a edição não conta o próprio), com
// trava até o fim da requisição. As matrizes bloqueiam o evento/dia (`diarioautores` em eventos_do_mes,
// `diasocupados` em rotina_dados, `bloqueados` no GradeSemana). Sem schema.
// 2026111826: o botão "Abrir no Explorador de competências" do Cronograma de aprendizagem abre o Explorador num
// modal embutido (`<dialog>` com o `ExploradorFormacao` já filtrado), sem sair da página. Só tela.
// 2026111827: no Cronograma de aprendizagem a seção "Avaliações da unidade didática" vira "Avaliações da/do
// <modalidade da unidade didática>"; a regra do artigo passa a ser `daModalidade()` de `plano/tipos.ts`. Só tela.
// 2026111828: Cronograma de aprendizagem — opção da gestão "Bloquear a Edição do cronograma para o docente nesta
// unidade didática" (tabela `_plano_bloqueio`, curso × unidade). Bloqueado, o docente não vê o modo Edição
// (`plano.podeeditarcronograma`) e `salvar_topico()`/`salvar_avaliacoes()` recusam (`erro_plano_edicao_bloqueada`);
// observações e fatos (Visualização) continuam. Ação `plano_aprendizagem_bloqueio_salvar` (manage, auditada).
// 2026111829: Cronograma de aprendizagem (Edição) — a lista "Tempos de instruções no cronograma" ganha "Organizar
// por" Tópicos, Data, Ementas, Conteúdos ou Metodologias (agrupamento só da tela; a escolha fica no localStorage).
// 2026111830: modalidade de formulário com "Informações pessoais" (só com modalidade de fluxo Fora do fluxo e tipo
// Formulário). O envio grava o snapshot (`_enquete.pessoal`/`pessoalperfis`) e o conteúdo (campos, anexos, check-list,
// reenvios, respostas e pareceres) fica só com o acompanhante e os perfis da modalidade (`informes::pode_ver_conteudo`);
// os demais, inclusive o Gestor do Moodle, veem o registro e o fluxo, com `conteudorestrito`. Schema novo.
// 2026111831: Relatório discente › Acompanhamento sem o texto "Formulários em que … aparece como …"
// (`AcompanhamentoInformes` com `mostrarNota={false}`; o Relatório docente mantém). Só tela.
// 2026111832: lista "Modalidades de formulário cadastradas" com a coluna "Informações pessoais" (Sim/Não, com filtro). Só tela.
// 2026111833: legendas Acontecimentos pessoais/profissionais sem a restrição de perfis (Pedagogo, Psicopedagogo,
// Gestor acadêmico) e de fluxo: a modalidade de formulário que as usa exige a opção Informações pessoais
// (erro_legenda_restrita_pessoal, também no envio). Sem schema.
// 2026111834: Nova modalidade de formulário — campos e Subir/Descer não se sobrepõem: a grade de
// .gs-ordenavel-campo* ganha coluna minmax(0, 1fr) (o select longo prendia a coluna na largura natural)
// e o fieldset da coluna min-width: 0. Só tela.
// 2026111835: campo de legenda da modalidade de formulário com "Permitir selecionar várias legendas" (multipla);
// no Novo formulário e no Verificar do acompanhante vira MultiSelect, e o snapshot guarda valores/siglas (valor e sigla
// em texto "A, B"), validados um a um (informes::legendas_do_valor). Sem schema.
// 2026111836: Relatório de curso › Organização da matriz curricular — primeira coluna (Campo curricular) com largura
// fixa de 8rem em todas as linhas (com table-layout: fixed a largura vinha só do cabeçalho, que não a tinha). Só tela.
// 2026111837: Design de currículo › Matriz — primeira coluna (Campo curricular) com a largura fixa de 8rem da matriz do
// Relatório de curso, em todas as linhas. Só tela.
// 2026111838: Edição de programação — o evento passa a escolher uma avaliação do currículo (`avaliacaoid` em
// `_programacao_evento`, schema novo), filtrada pelo projeto/unidade; no Cronograma de aprendizagem a marca de avaliação
// usa a data e o horário do(s) evento(s) com essa avaliação no lugar das datas do quiz do Moodle.
// 2026111839: Move `avaliacaoid` de `_programacao_evento` para `_plano_evento` (schema novo): a Edição de
// programação volta a escolher só a unidade didática e a avaliação da unidade passa a ser escolhida por evento na
// Edição do cronograma de aprendizagem.
// 2026111840: Substitui o Relatório discente (HistoricoDiscente + historico_discente::relatorio) por visão única
// com seletores de discente, curso acadêmico e unidade didática, programação (eventos), frequência e listas de presença,
// plano de aprendizagem (com diários do plano e diários de rotina), questionários (tentativas e acertos nas questões)
// e avaliações da unidade didática com notas obtidas. Sem schema.
// 2026111841: Edição do cronograma de aprendizagem — ao selecionar uma avaliação da unidade, marca automaticamente
// as ementas vinculadas a essa avaliação e todos os conteúdos curriculares dessas ementas (no passo principal e na
// edição inline da instrução). Só tela.
// 2026111842: Edição do cronograma de aprendizagem — ao clicar em "Salvar escolha da instrução", abre a confirmação
// para salvar também o cronograma no servidor (§9), evitando que a alteração fique apenas no rascunho. Só tela.
// 2026111843: Visualização do cronograma de aprendizagem — exibe a avaliação vinculada (`avaliacaoid`) diretamente
// dentro do card de cada evento na respectiva coluna de agenda/subturma em "Tempos de instrução", preservando
// todas as avaliações ao agrupar o evento por múltiplos tópicos. Só tela.
// 2026111844: Visualização do cronograma de aprendizagem — oculta "Nova lista de presença" quando já existe ao menos
// 1 lista no evento e move o status da lista de presença (com selo no mesmo padrão do Diário de aprendizagem) para
// logo acima do status do Diário de aprendizagem. Só tela.
// 2026111845: Visualização do cronograma de aprendizagem — remove a lista de avaliações do topo de "Tempos de
// instrução", deixando a informação das avaliações somente dentro dos cards de eventos das agendas. Só tela.
// 2026111846: Relatório discente (HistoricoDiscente) — atualiza a UI para o padrão Moderno dos itens de Gestão
// (`gs-md-*` de `styles/theme.css`: painel de cantos retos com cabeçalho azul-marinho e contagens, coluna lateral
// cinza com filtros e dados do discente, abas quadradas com navegação por teclado, indicadores `.gs-md-indicadores`
// e painéis internos planos). Só tela.
// 2026111847: Relatórios — cria o item unificado Relatório geral (RelatorioGeral, chave `rel_geral`, com
// compatibilidade automática para matrizes gravadas com `rel_historico`), movendo para ele o Relatório discente e os
// quatro relatórios antes na aba Relatórios de Listas de presença (Presença por dia/PDF, Presença por discente,
// Presença por unidade didática e Presença por docente designado), todos unificados no padrão Moderno (`gs-md-*`).
// Sem schema.
// 2026111848: Relatório geral — move a aba Presença por discente (RelatorioDiscenteListas) para dentro do Relatório
// discente (HistoricoDiscente), reutilizando o seletor de discente, curso acadêmico e unidade didática de lá;
// `historico_discente::frequencia()` passa a devolver as linhas completas de `relatorios::presencas_do_discente()`.
// Sem schema.
// 2026111849: Relatório discente (Presença por discente) — remove o painel redundante de Frequência por unidade
// didática (`PainelFrequenciaDiscente`) da aba Presença por discente, mantendo-o apenas na aba Frequência. Só tela.
// 2026111850: Relatório geral e Relatório discente — oculta subtítulos descritivos do cabeçalho e das seções e a
// descrição da ementa na aba Ementas e conteúdos curriculares. Só tela.
// 2026111851: Relatório de programação no padrão do relatório de avisos — bottom navigation com o item
// Indicadores ocupando a barra (colunas pelo número de itens), programações cadastradas paginadas de 5 em 5
// com "Selecionar todas" na página visível e o card "Detalhes da programação". Só tela.
// 2026111852: "Relatório do plano por evento" passa a se chamar "Relatório de diário de cronograma" (sidebar,
// título do relatório e rótulo da chave rel_diario na matriz de Autorizações). Só texto.
// 2026111853: "Relatório de diário de cronograma" passa a se chamar "Relatório de diário de aprendizagem". Só texto.
// 2026111854: o bloco "Perfis que veem a modalidade" passa a se chamar "Perfis que podem selecionar a
// modalidade" (cadastros de modalidade, aviso das informações pessoais e mensagem de erro). Só texto.
// 2026111855: Relatório de diário de aprendizagem no padrão do relatório de avisos — bottom navigation com
// Indicadores, accordions "Filtros, indicadores e gráficos" e "Diários de aprendizagem cadastrados", detalhe
// embaixo da tabela e Excluir selecionados para o Gestor (diario_excluir). Só tela.
// 2026111856: modalidades (formulário, aviso, diários e lista de presença) exigem ao menos um perfil em "Perfis
// que podem selecionar a modalidade" — tela e serviço (comum::exigir_perfis, erro_modalidade_perfis_obrigatorio),
// no cadastro novo (inclusive CSV) e na edição que manda os perfis. Sem schema.
// 2026111857: Diário de aprendizagem — oculta "Escolha o curso para ver as agendas.", a explicação da opção
// "Sem designação vigente" e a faixa "Modalidade de horário (herdada da agenda) · Dia escolhido" (props
// ocultarDica/ocultarFaixa; Programação e lista de presença não mudam). Só tela.
// 2026111858: modalidade de formulário do tipo Enquete só lista as modalidades de fluxo sem "Fora do fluxo";
// o serviço recusa a combinação (erro_modalidade_enquete_fora_do_fluxo). Sem schema.
// 2026111859: card Alertas da Caixa — "Unidades didáticas perto do fim" (quinto, quarto, terceiro, segundo ou
// último evento da programação), para Gestor, Gestor acadêmico, Pedagogo, Psicopedagogo, Técnico acadêmico e o
// Docente da unidade (servicos/alertas_unidades.php, ação alertas_unidades_listar). Sem schema.
// 2026111860: card Alertas da Caixa — "Unidades didáticas encerradas" (último encontro num dia anterior ao
// atual, nos últimos 30 dias), com os mesmos perfis do alerta de unidades. Sem schema.
// 2026111861: o conteúdo curricular deixa de se relacionar com competências e passa a relacionar contextos
// ocupacionais (`_unidade_curricular_elemento.contextoids`); as competências do conteúdo são as herdadas dos
// contextos. Migração: contextos com alguma das competências antigas; `competenciaids` arquivada (GA-07) e
// descartada. Formulário, lista, detalhe, CSV (coluna contextos), ODT (coluna Contexto ocupacional), Design,
// Explorador (conteúdo → contexto → competência), relatórios e cronograma ajustados.
// 2026111862: alertas de unidade didática (perto do fim/encerrada) por agenda, não por curso — as subturmas
// do mesmo curso escondiam o fim umas das outras —, e "Último evento" até o fim do dia do último encontro. Só
// leitura, sem schema.
// 2026111863: CSV do conteúdo curricular — a importação aceita o tipo de conteúdo pelo Título (o que a exportação
// grava, Tipo_de_conteúdo_0001) ou pelo nome da categoria; o arquivo exportado volta na importação. Sem schema.
// 2026111864: Relatório geral — aba "Relatório de enquetes" com os formulários do tipo Enquete, filtro pela
// modalidade de formulário (resultados consolidados por pergunta), situação, período e busca, resultados de cada
// enquete e Exportar CSV; resumo_informes devolve `modalidadetextoid`. Só leitura, sem schema.
// 2026111865: Relatório discente (Relatório geral) — a aba Ementas e conteúdos mostra, em cada conteúdo
// curricular, os contextos ocupacionais relacionados no lugar das competências (`planos.contextos`). Sem schema.
// 2026111866: Relatório de enquetes (Relatório geral) no desenho do Relatório discente — coluna lateral com os
// filtros e o resumo da seleção, indicadores clicáveis, abas Enquetes/Resultados consolidados e painéis planos
// gs-md-*. Só tela.
// 2026111867: Relatório de enquetes — filtro "Relacionar com" (tipo e item) pelos relacionamentos gravados nas
// perguntas pelo modal "Nova enquete"; o consolidado fica só com as perguntas relacionadas e o CSV ganha a coluna
// Relacionar com. resumo_informes devolve `relacionamentos` de cada Enquete. Sem schema.
// 2026111868: Relatório de curso — em Competências do perfil por competências, cada competência ganha o accordion
// dos conteúdos curriculares relacionados, com o contexto ocupacional que dá a competência e as unidades;
// relatorio_curso devolve `contextosdetalhe` em cada conteúdo. Sem schema.
// 2026111869: Modalidade de formulário (tipo Formulário) — campo do tipo "Rótulo", só texto de apoio (até 1000
// caracteres, sem valor nem "Quem preenche"); o envio, o Verificar, a Análise, o Arquivo e os detalhes o mostram
// como texto e ele não conta nos preenchidos. Sem schema.
// 2026111870: Relatório de curso — contextos ocupacionais e competências herdadas dos conteúdos (e o "Por meio de"
// das competências do perfil) separados por "; " em vez de vírgula. Só tela.
// 2026111871: Relatório geral — aba "Psicopedagogia" com os formulários e as enquetes visíveis para o perfil
// Psicopedagogo (modalidade com o perfil marcado ou informações pessoais lidas por ele): sub-abas Formulários
// (filtros, detalhe dos campos, CSV) e Enquetes (o Relatório de enquetes recortado). resumo_informes devolve
// `pessoalperfis` e o arquivo dos campos de upload. Sem schema.
// 2026111872: Verificar formulário (Caixa) — o Rótulo aparece só como o texto de apoio (sem o nome como rótulo de
// campo nem "Texto de apoio.") e os campos não mostram mais "· preenchido por …". Só tela.
$plugin->version = 2026111872;
// Designação: o docente passa a escolher certificações no multiselect do
// cadastro (ocupações, setores e certificações), gravadas em
// `_docencia.certificacaoids` (passo 2026110816) e exportadas no CSV.
$plugin->requires  = 2024100700;
$plugin->supported = [405, 503];
$plugin->maturity  = MATURITY_ALPHA;
$plugin->release   = '0.4.2';
