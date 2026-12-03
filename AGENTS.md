# AGENTS.md — local/gestaoacademica

Padrões obrigatórios para qualquer nova implementação ou alteração no plugin
`local_gestaoacademica` (Moodle 4.5+).

---

## 1. Estado atual e escopo

O plugin tem **três seções implementadas de ponta a ponta**. O que existe hoje:

> **O Diário de instrução e a Modalidade de diário de instrução saíram do plugin**
> (versão `2026111740`): o serviço virou o **Diário de aprendizagem**, sem
> fluxo, que edita o plano de cada discente presente nos eventos (§11). O que este
> documento ainda diz sobre o diário de instrução como registro com fluxo (Caixa,
> Análise, Arquivo, CSV, modalidade, ficha `diarioInstrucaoPDF`) é histórico.

> **O serviço de enquete e a modalidade de enquete saíram do plugin** (versão
> `2026111727`). Não existem mais os atalhos **Enquete** e **Modalidade de enquete**,
> o `EnquetesForm`/`ListaEnquetes`/`ListaModalidadesEnquete`, o **Relatório de
> enquetes** (painel, KPIs, detalhe, PDF agregado), a **Análise/Arquivo de enquete**,
> as ações `enquete_catalogo`/`_listar`/`_participante_listar`/`_salvar`/`_excluir`/
> `_proximo_codigo`, `relatorio_detalhar`, `relatorio_enquetes_agregado` e
> `relatorio_respostas`, as entidades de CSV `modalidade`/`enquete`, a modalidade
> `enquete` nas modalidades de fluxo (`enquetes::MODALIDADES`), as chaves `enquete`,
> `enquetemodalidade` e `rel_enquete` da matriz, os KPIs/série/alerta de enquete do
> Dashboard e o grupo de enquetes do Relatório docente. A tabela
> `_enquete_modalidade` foi arquivada em `moodledata/local_gestaoacademica/migracao/`
> (GA-07) e descartada. **Fica o núcleo comum do fluxo** — a classe `enquetes`
> (modalidade de fluxo, `_enquete`, `_resposta`, `validar_perguntas()`, pesos Likert,
> `detalhar()`/`excluir()` de `tipo` e `enquete`), a Caixa (Responder) e o
> `enquete_detalhar` —, porque é dele que vive o **Formulário**, inclusive o do tipo
> **Enquete** (que é a forma de fazer enquete no plugin agora). O que este documento
> ainda diz sobre "enquete" como serviço próprio é histórico: **não recriar**.

- **Navegação — sem página principal**: o `index.php` foi removido junto com
  `menu::home_url()`. As **três páginas de seção** — **Caixas** (`caixas.php`),
  **Gestão** (`gestao.php`) e **Relatórios** (`relatorio.php`) — imprimem o
  **menu horizontal** do kit (`page::section_menu($secao)`, markup
  `gs-home-menu`) entre o cabeçalho e o painel do app, com a seção atual em
  `aria-current="page"`; o item **Gestão acadêmica** do menu principal do
  Moodle é um **link direto para a Caixa** e não tem subitens (§4).
- **Dashboard** (card do **Relatório**, sem seção própria): painel executivo em
  **card da página de Relatório**, com o cabeçalho `.sys-faixa-escura` (só o
  título), logo abaixo do divisor que separa os atalhos
  (acima) do painel (abaixo), com KPIs globais, gráficos (volume por modalidade,
  taxa de resposta das enquetes, fluxos por etapa, carga horária por curso,
  eventos por dia da semana e distribuição de presença), atalhos para os
  relatórios de cada modalidade (`relatorio.php?modo=...`, que já abre a
  modalidade), tabela curta de fluxos pendentes, e o card **Cadastros da gestão** com as
contagens atuais dos cadastros, por área. O card **Alertas** saiu do
  Dashboard e vive na **Caixa** (§11), acima das caixas, com os indicadores
  agregados e a **frequência por discente e unidade didática** da regra do
  projeto pedagógico. O seletor de período
  (7/30/90/365 dias ou tudo) e a atualização automática de 30s alimentam-se do
  endpoint único `dashboard_resumo`, que agrega os mesmos `relatorios::resumo_*`
  das telas de Relatório. O painel cobre as **oito áreas** (enquete, formulário,
  aviso, lista de presença, diário de instrução, **diário de rotina**,
  programação e cursos, cada uma pela sua chave `rel_*`); o card **Cadastros da
  gestão** conta também as modalidades de lista/diários/legenda, módulo,
  período, campo curricular, modalidade de avaliação, avaliação, modalidade de
  curso, livros digitais e autorizações; e o card **Indicadores acadêmicos**
  (`relatorios/dashboard/IndicadoresAcademicos.svelte`, chave `academico` de
  `dashboard::academico()`) traz, só agregados, o Livro de notas e a gestão de
  conteúdo (`rel_curso`; as notas também com `rel_historico`), a situação
  acadêmica (`rel_historico`) e a análise cognitiva — questões classificadas,
  TRI e pareceres (`rel_neuro`); bloco sem a chave sai `null`. O resumo
  executivo **não** tem botão “Abrir relatórios”. O card **Diários de instrução** saiu do Dashboard: ele abre no topo do
relatório de diários de instrução (`relatorios/paineis/CardDiarios.svelte`), com
os números do filtro do relatório e sem repetir a tabela do painel. É o único app montado como **filho** de outro
  (`src/relatorios/dashboard/` dentro de `RelatoriosPainel.svelte`), sem bundle,
  página ou seção próprios.
- **Gestão** (`gestao`, página `gestao.php`): os serviços, os cadastros de base,
  os itens avaliativos e a gestão curricular ficam **na mesma
  página principal da Gestão** — não em seções nem em telas separadas: os atalhos
  moram ali e cada um abre o fluxo **na própria página** (o mesmo painel em
  fluxo normal, com **Voltar** no lugar do Fechar; o drawer fixo permanece só
  nos modos internos/legados). A home da
  Gestão tem **três grupos** de atalhos separados por divisor horizontal — **Serviços**
  (Informe, Aviso, Programação, Nova lista de
  presença e Diário de instrução), **Cadastros** (Grupo, Turma e Nova
  subturma; Setor, Ocupação e Novo contexto
  ocupacional; Quadro, Especialidade e Certificação; Competência,
  Perfil por competências e Função cognitiva; **Modalidade de competência**;
  **Modalidade de fluxo**,
  **Check-list** e **Legenda**; **Metodologia didática**, **Modalidade de informe**, **Modalidade de aviso**,
  **Agenda**,
  **Modalidade de horário**, **Designação** e **Autorizações**)
  e **Curricular**
  (**Unidade didática** — o fluxo de unidades na etapa única dele —,
  **Ementa** e **Conteúdo curricular** — cada um abre o mesmo fluxo na etapa única
  do seu cadastro —,
  **Módulo**, **Período**, **Currículo** (os pré-requisitos ficam na aba Vínculo
  de cada unidade do currículo; o atalho **Pré-requisito** saiu),
  **Modalidade de avaliação** — cada um abre o fluxo do
  currículo na etapa única do seu cadastro, sem Design nem seletor de etapas;
  o **vínculo do currículo** é montado no formulário do currículo —,
  **Curso** (com o **vínculo do curso** no próprio formulário), **Modalidade
  de curso**,  **Projeto pedagógico de curso**, **Livro de notas**,
  **Itens avaliativos** e **Gestão de conteúdo**).
  Implementação real com tabelas
  próprias, CRUD de grupos/turmas/subturmas, estrutura organizacional
  (setor/ocupação/ação/vínculo, e
  contexto ocupacional Contexto_ocupacional_), enquetes (tipo/modalidade/enquete), informes (tipo,
  modalidade de check-list e informe, com anexo e check-list opcionais, e a legenda
  Legenda_ com as marcações de uso),
  competências, perfis e funções cognitivas (competência Competência_, perfil Perfil_de_egresso_ e
  função cognitiva Função_cognitiva__ — nenhuma das etapas tem tipo), programação (agenda
  “Agenda” e “Modalidade de horário”, com a programação de dias e eventos) e avisos
  (modalidade Modalidade_de_aviso_ com modalidade de fluxo, template e slots tipados e aviso com código Aviso_), drawer,
  assistente em etapas, lista de cadastrados, upload/exportação CSV, detalhe
  somente leitura, APIs
  assíncronas e o **fluxo Itens avaliativos**, com o seu drawer próprio (a sidebar
  tem os dois atalhos do **Classificador de itens avaliativos** — banco e categoria de
  questões do Moodle, lista por todas/pendentes/classificadas, enunciado com
  alternativas e gabarito e as relações da questão com até **quatro funções
  cognitivas** em `local_gestaoacademica_classificador_relacao` (`tiporelacao`
  = `funcao`) — e do **Upload em massa** das relações em CSV; a tela é
  **somente leitura sem manage**).
  O **tipo de
  enquete** e a **modalidade de fluxo** definem a fila de tarefas do fluxo (análises
  em ordem e a tarefa de arquivamento, obrigatória, por último), cada uma com um
  responsável — o tipo não guarda analistas nem arquivistas. A **aviso não
  tem tipo próprio**: a modalidade de aviso escolhe uma modalidade de fluxo e é ela
  que define a fila.
- **Perfis de acesso e autorizações**: o perfil vem da **designação** em vigor
  (ocupação **Docente** ou **Técnico acadêmico**), da gestão (`manage` ou
  administrador) e da **turma** vinculada a um curso (perfil **discente**); os perfis **acumulam** e as
  três páginas mostram o card **Perfil de acesso** acima do menu de seções
  (`lib/PerfilAcesso.svelte` move o nó para antes de `nav.gs-home-menu` pela
  ação `antesDoMenu` de `lib/portal.ts`). O atalho **Autorizações** (grupo
  **Cadastros**) é a matriz do que cada perfil vê: esconde botões e libera a
  leitura dos relatórios, sem conceder escrita (§15).
- **Gestão curricular** (fluxos do drawer da Gestão, sem seção própria): quatro
  atalhos — **Nova unidade
  curricular** (unidade `Unidade_didática_`, ementa
  Ementa_ e conteúdo curricular Conteúdo_curricular_,
  com a seção **Arquivo** que importa o documento padrão `.odt` da unidade),
  **Currículo** (módulo Módulo_,
  tipo de período Período_, currículo Currículo_, vínculos da unidade didática com
  carga horária/módulo/período/cursos e os pré-requisitos por vínculo, tipo de
  avaliação Modalidade_de_avaliação_ e avaliação Avaliação_) e **Cursos e projetos
  pedagógicos**, com um atalho por cadastro — **Curso**,
  **Modalidade de curso**, **Projeto pedagógico de curso** e **Vínculo de curso** (modalidade de curso Modalidade_de_curso_, curso Curso_, projeto
  pedagógico Projeto_ com o currículo e o perfil por competências herdados pelo
  vínculo, turmas e especialidades), e
  **Livro de notas** (tela única, sem etapas, com a cascata curso → projeto
  pedagógico → currículo → unidade didática; a turma do vínculo do curso dá os
  discentes e as avaliações da unidade dão as colunas da matriz, já
  pré-preenchida com a nota dos quizzes relacionados e com a coluna fixa **Nota
  da unidade**, gravada em lote) e a **Gestão de conteúdo**
  (importa um documento ODT com texto e imagens, converte para HTML, extrai
  capítulos e relaciona cada capítulo aos conteúdos curriculares).
  Cada etapa tem formulário, lista de cadastrados, detalhe somente leitura e
  exclusão confirmada. **Todas** as etapas com entidade em `csv::ENTIDADES` (§16)
  têm exportação CSV e upload em massa próprios — serviços, informes,
  especialidades, competências/perfis, funções/contextos, programação,
  avisos, unidades didáticas, currículo, cursos/projetos, lista de
  presença, diário de instrução (o diário na etapa única) e metodologia
  didática —, e a lista de presença ganhou o CSV com as
  suas três etapas.
- **Caixas** (`caixas`): caixa de entrada/saída por usuário, resposta de
  enquete com validação da modalidade, histórico simples de movimentações e **mapa
  do fluxo** no drawer Detalhes (sem pareceres). No topo, logo abaixo do
  cabeçalho da página, o card **Avisos** lista os avisos arquivados. Depois
  da resposta a enquete caminha pela fila de tarefas do tipo. O fluxo completo
  está na §11.
- **Relatório** (`relatorios`): a página tem **duas vistas no mesmo endereço**
  (§4). A do **Dashboard** (padrão) traz só o card do **Dashboard** (ver o
  primeiro item desta lista) — **sem atalhos quadrados e sem botões**: as
  **seções próprias** (**Perfil cognitivo**, com seletor de
  estudante, a leitura estado × traço por função e parecer com `manage` —,
  **Explorador de competências** e **Relatório discente**, que traz no fim
  o **Diagnóstico discente** (presença, metodologias, avaliações e o bloco
  **Questionários**)) abrem pela sidebar. Sem `view` ficam só os atalhos da
  tarefa (Análise ou Arquivo) e o card do Dashboard não aparece.
  O **Relatório detalhado** — item da sidebar, atalho do próprio painel ou
  `relatorio.php?modo=...` — troca a vista **sem recarregar** e monta a
  sidebar das seções à esquerda, com o divisor do Dashboard entre os blocos, nesta
  ordem: **Dashboard** — divisor — **Formulários**, **Avisos**, **Enquetes**,
  **Programação**, **Listas de presença**, **Diários de instrução**, **Diários de
  rotina**, **Cursos** — divisor — **Relatório discente**, **Relatório docente** —
  divisor — **Explorador de competências** e **Perfil cognitivo** (leitura estado ×
  traço por função, §16). A fonte é `SIDEBAR_RELATORIO` no `RelatoriosPainel`
  (`separador` = divisor antes do item); quando o perfil não vê o item que abre um
  bloco, o divisor passa para o próximo item visível. O **Diagnóstico discente** mora no fim do **Histórico acadêmico
  discente**. A **Análise de itens (TRI)**
  não tem item de sidebar nem painel próprio: é o motor Rasch do próprio
  perfil cognitivo (os `b` calibrados e o θ das tentativas), e a
  **calibração** tem entrada no cartão **Calibração dos itens (TRI)** desse
  relatório (com `manage`). A
  sidebar **não** traz mais os atalhos de **Análise** e **Arquivo**:
  cada modalidade abre os seus **logo abaixo do cabeçalho do próprio relatório**
  (enquete, informe, aviso, lista de presença e diário de instrução), na mesma
  posição para todas, sempre **dentro do mesmo card** do accordion: o
  cabeçalho (`.sys-faixa-escura`), os botões de Análise/Arquivo da modalidade e
  o recolhível de filtros, KPIs e gráficos formam um card só (`gs-cartao-cabecalho`
  separa o topo do accordion). A **sidebar aparece nas duas vistas** (Dashboard e Relatório
  detalhado), com o **Dashboard como primeiro item** (ícone `layout-dashboard`),
  **separado dos relatórios por um divisor** (`hr.gs-detalhado-divisor`), e
  marcado como ativo na vista inicial; cada relatório de modalidade
  abre no painel ao lado (`gs-painel-relatorio`),
  com **filtro por tipo** e por situação. O de enquete traz o resumo por enquete
  (situação, enviados, respondidos, pendentes e taxa) e as respostas obtidas; o
  de informe lista os informes existentes (tipo, recebido em, etapa atual,
  situação e pareceres); o de aviso mostra o texto renderizado e o de lista
  de presença, eventos, estudantes e etapa atual. Cada relatório de modalidade
  (enquetes, informes, avisos, listas de presença, diários de instrução e
  programação) tem **seleção de linhas** — checkbox por linha e **Selecionar
  todas**/Limpar — e o **Exportar CSV (N)** leva o que está marcado; sem
  marcação, a lista filtrada. A seleção é só de exportação: KPIs, gráficos e
  detalhe continuam sobre a lista filtrada. Em **todas** as modalidades os
  filtros (`gs-barra gs-barra-ampla`), os **KPIs** (`gs-kpis`) e os gráficos
  (`gs-graficos`) ficam no **mesmo card**, recolhível por um accordion
  (**fechado por padrão**). Todos os accordions dos relatórios abrem fechados: o
  de filtros/KPIs/gráficos, os cards “… cadastrados” (`paineis/Cartao.svelte`
  com `acordeao`, padrão `aberto = false`) e os cursos/vínculos do Relatório
  discente. Cada relatório mostra as informações
  da própria etapa de origem: na **enquete**, perguntas e subturmas de destino;
  no **informe**, modalidade de informe, modalidade de check-list e campos
  preenchidos; no **aviso**, modalidade de aviso e a visibilidade (`Visível
  para`, “Todos os perfis” quando vazio); na **lista de presença**, projeto
  pedagógico, curso, prazo de justificativa e discente responsável pelos
  motivos; no **diário de instrução**, curso, ementas e metodologias; no
  **curso**, sigla e perfil por competências. O detalhe e a impressão de cada
  modalidade levam os mesmos campos. O resultado consolidado da
  **enquete** (estatísticas, respostas por pergunta e respostas), o do
  **informe**, o do **aviso**, o da **lista de presença** e o do **diário de
  instrução** (identificação, conteúdo, mapa do fluxo e pareceres) abrem **na
  própria página**, no cartão de detalhe acima da lista, com pareceres, CSV,
  impressão e auditoria — nenhum deles usa o drawer da direita (§12). O
  **Imprimir/PDF** da lista de presença sai no bloco `.gs-relatorio-impressao`
  com identificação (quem criou e quando), projeto pedagógico, unidades
  didáticas dos eventos, eventos, presenças com o motivo (sigla), o **estudante
  responsável pelos motivos de ausência**, observações e
  pareceres. O card **Listas de presença cadastradas** **não tem** botão de
  Imprimir/PDF (só Selecionar todas e Exportar CSV): o PDF de várias listas é o
  do card **Relatório em PDF** — o antigo documento consolidado
  (`.gs-impressao-listas`, discentes consolidados) saiu. Antes do
  card **Listas de presença cadastradas** fica o card **Relatório em PDF**
  (`paineis/RelatorioPdfListas.svelte`, accordion fechado): escolha em cascata do
  **curso acadêmico**, das **unidades didáticas** do currículo dele e das **listas
  de presença** dessas unidades (projeto do vínculo do curso + unidade no snapshot
  dos eventos), com Selecionar todas/Limpar. Cada opção mostra a **data e o
  horário do evento** da lista (não a data de criação), em ordem cronológica, e o
  campo **Data do evento** filtra as opções — o filtro só recorta a escolha: as
  listas já escolhidas de outras datas continuam no relatório (a linha de
  `listas` leva `eventosdatas`, do snapshot `_lista_presenca_evento`, com a agenda
  do evento); o botão **Relatório em PDF** gera **só** as **fichas de presença à
  instrução** do modelo `listaPresencaPDF.odt` (`paineis/FichaPresencaPdf.svelte`
  + `paineis/fichaPresenca.ts`, bloco `.gs-impressao-fichas`): uma ficha por
  **dia** — cada coluna é um **tempo** do dia e reúne as listas desse tempo de
  todas as agendas (subturmas A e B na mesma coluna; chefe, docente e parecer
  distintos aparecem juntos por “ / ” e os totais somam) —, A4 deitado e cada dia
  começando numa página. A tabela **não tem `<thead>`/`<tfoot>`** (o navegador os
  repetiria a cada página): são três `<tbody>` — topo e rodapé inteiros, e os
  discentes que passam da página continuam na seguinte **só com as linhas**, sem
  repetir o cabeçalho do dia — cabeçalho ACADEMIA DA FORÇA AÉREA /
  DIVISÃO DE ENSINO / FICHA DE PRESENÇA À INSTRUÇÃO, Dia, Nome do curso (o curso
  acadêmico escolhido), Nome da turma (as turmas herdadas pelo vínculo do curso,
  `listascursos[].turmas`), uma coluna por evento do dia na ordem dos horários (Chefe
  da turma = quem encaminhou a lista, Docente ausente? = docente designado +
  SIM/NÃO, Unidade didática do evento = sigla), uma linha por discente (Nº = nome de usuário do Moodle, `alunos[].username`,
  nome e P ou A (sigla do motivo)), Parecer do docente e Total de Discentes/de
  Ausências por coluna. A sigla vem de `listascursos` (`unidades[].sigla`); os
  detalhes vêm de `relatorio_registro` por lista e o bloco é descartado no
  `afterprint`. A impressão abre a caixa do navegador — “Salvar como PDF”
  gera o arquivo. O catálogo é o `listascursos` de
  `relatorio_listar` (`relatorios::cursos_das_listas()`, só os cursos com lista
  visível), e cada linha de `listas` leva `projetoid` e `unidadeids`. O relatório de **diários de
  instrução** tem o **mesmo card Relatório em PDF** (o mesmo
  `paineis/RelatorioPdfListas.svelte`, com `rotuloItens`/`nomeItens`/`nenhum`/`idBase`),
  antes de “Diários de instrução cadastrados”: curso acadêmico → unidades didáticas →
  data do evento → diários, com Selecionar todas/Limpar. O catálogo é `diarioscursos`
  (`cursos_das_listas()` sobre as linhas dos diários) e cada linha de `diarios` leva
  `projetoid` (do evento da programação; evento que saiu da programação cai no projeto
  único das unidades do diário), `unidadeids` e `eventosdatas` do snapshot. O PDF são
  as fichas do modelo `diarioInstrucaoPDF.odt` (`paineis/FichaDiarioPdf.svelte` +
  `paineis/fichaDiario.ts`), com as mesmas regras da ficha de presença — uma por **dia**,
  uma coluna por **tempo** reunindo as agendas, A4 deitado, três `<tbody>` sem
  `<thead>`/`<tfoot>` e impressão sozinha (`use:portal` + `gs-imprimindo-fichas`): DIA,
  Nome do curso, a linha dos eventos, Docente (quem encaminhou o diário,
  `enquete.criadopor`), Unidade didática (sigla), Ementas, Conteúdos curriculares e
  Metodologias didáticas (siglas), Nº (id do discente)/Discente/eventos com as
  observações e os fatos observados (siglas) entre parênteses, Parecer do analista (os
  pareceres da linha) e Total de Discentes. Cada diário registra todos os discentes do
  curso: no mesmo tempo, o total conta discentes **distintos** e as observações
  diferentes das agendas aparecem juntas por “ / ”. O CSV do resultado de enquete exporta, nas questões
  **likert5**, o **peso** de cada rótulo (Concordo totalmente = 5, Concordo
  parcialmente = 4, Nem concordo nem discordo = 3, Discordo parcialmente = 2,
  Discordo totalmente = 1) no lugar do texto da escala; os pesos são fixos em
  `enquetes::PESOS_LIKERT` e `relatorios::detalhar()` devolve `peso` em cada
  item da distribuição. O mesmo peso aparece **na tela**: o donut do resultado
  rotula "Concordo totalmente (peso 5)", a média é ponderada pelos pesos e a
  lista de respostas mostra "(peso N)" ao lado do rótulo — o CSV, a tabela e o
  gráfico nunca divergem do texto da escala. Os CSVs do
  **Relatório** — a matriz de respostas da enquete, a lista de informes, o
  resultado do informe, a lista de avisos e o detalhe do registro — levam a
  coluna **Perfis da modalidade**, com os mesmos tokens do CSV da etapa
  separados por `|` (célula vazia = todos), distinta da visibilidade do post
  (`perfis` do aviso). O botão **Detalhes** é **de leitura** e aparece para
  todos os registros de **enquete** (inclusive as respostas), **informe**,
  **aviso** e **lista de presença** para quem vê o relatório (as APIs
  `relatorio_detalhar`, `informe_detalhar`, `relatorio_registro` e
  `auditoria_listar` pedem só `view`); **Programação** e **Cursos** continuam
  abrindo o detalhe só com `manage`. `relatorio_listar` devolve `respostas`, `enquetes`,
  `informes`, `listas` e `publicacoes`; o detalhe do informe usa
  `informe_detalhar`, o da lista/aviso usa `relatorio_registro`, e a trilha
  vem das entidades `informe`, `lista_presenca` e `publicacao`. A página traz
  ainda o card do **Dashboard** abaixo do divisor dos atalhos (ver o primeiro
  item desta lista).
- **Análise de itens (TRI)** (motor do **Perfil cognitivo**):
  estima a dificuldade dos itens (b) e a habilidade dos estudantes (θ) pelo
  modelo **Rasch**, sobre as tentativas finalizadas de questionário do Moodle
  (uma por estudante e questionário, a mais recente), e grava em
  `_tri_item`/`_tri_pessoa`, mais o θ de **cada** tentativa em `_tri_medida`
  (§16). **Não tem painel, componente, página nem item de sidebar**: o antigo
  `PainelTri` foi removido e o perfil cognitivo consome os
  parâmetros e as medidas direto do serviço `tri`. A **calibração deixou de
  depender da API**: `NeuroRelatorio.svelte` monta o cartão **Calibração dos
  itens (TRI)** (só com `podeGerir`) com o conjunto global/questionário, a
  **Prévia da matriz** (`tri_matriz`), o **Calibrar** com `DialogoConfirmacao`
  (`tri_calibrar`, que também persiste a série `_tri_medida`) e o resumo do que
  foi gravado; ao final recarrega o relatório. A leitura `tri_*` segue a
  chave `rel_neuro` na matriz de autorizações.
- **Nomes na tela (2026111781/2026111782)**: o relatório **Perfil cognitivo** aparece como **Perfil discente**, e o cadastro **Configuração cognitiva** (Gestão › Cadastros) aparece como **Perfil cognitivo**, com Título `Perfil_cognitivo_` + 4 números; código, tabelas, ações e chaves mantêm os nomes antigos. Abaixo, "Perfil cognitivo" é o relatório.
- **Perfil cognitivo** — na tela, **Perfil discente** desde a `2026111781` (item da sidebar, título e rótulo da matriz de Autorizações; o código e este documento seguem com "perfil cognitivo") (seção da sidebar do **Relatório detalhado**,
  `relatorios/NeuroRelatorio.svelte`, serviço `servicos/perfil_cognitivo.php`):
  responde, por função cognitiva, se a dificuldade é **prolongada** (traço),
  **momentânea** (estado), **inconclusiva**, **sem dificuldade** ou se faltam
  dados — sobre a régua da TRI (Rasch), com o modelo de estado-traço, os fatos
  observados e as metodologias dos diários como condições da aula e o
  drill-down resposta a resposta. Leitura para investigação, não diagnóstico
  clínico. Detalhes na §16. O antigo **Painel cognitivo**
  (`paineis/PainelCognitivo.svelte`) saiu: não recriar.
- **Análise** (grupo do cartão do Relatório, componentes
  `frontend/src/analises/`): três atalhos — **Análise
  de informe**, **Análise de aviso** e **Análise de lista de presença** (a de enquete
  saiu com o serviço de enquete).
  O Dashboard **não tem mais** os cartões de Análise/Arquivo (o bloco "Análise e
  arquivamento" saiu): esses atalhos vivem na sidebar do **Relatório detalhado** e
  na Caixa (Analisar/Arquivar), e o grupo de quem não tem `view` continua no
  cartão da tarefa com os oito, porque é a única entrada dele. Na sidebar, a
  seção  **Análise** traz as **quatro** modalidades, do mesmo jeito que a seção
  **Arquivo** (Análise e Arquivo de informe inclusos). Em **todas** as
  modalidades, as listas **Em análise**/**Analisadas** e
  **Pendentes**/**Arquivadas** paginam de **5 em 5**, com a página no estado e
  retorno à primeira ao trocar de seção ou de modalidade.
  Cada um abre o app da seção **na própria página** (`naPagina`): sem drawer
  próprio e com **Em análise**/**Analisadas** em abas no lugar do menu lateral,
  restrito à sua modalidade, com os registros em que o usuário tem
  **alguma** etapa de análise — a atual, as futuras e as já concluídas por ele —,
  separados em “Em análise” e “Analisadas” no menu lateral; resultado
  consolidado, histórico de etapas e conclusão da etapa, com parecer
  **opcional** (a análise conclui sem parecer, em todas as modalidades, inclusive
  na lista de presença). Nas modalidades **informe**, **aviso** e **lista de
  presença** cada linha tem dois botões: **Análise** abre o modal central com o
  que é preciso para analisar (código, descrição, anexo do informe, conteúdo da
  aviso, eventos/presenças da lista, quem enviou, etapa atual e
  responsáveis pelas etapas) mais pareceres e conclusão; **Detalhes** abre o
  drawer da direita com cabeçalho, mapa do fluxo e trilha de auditoria (sem histórico de movimentações).
  O **Detalhes** é do **analista** nas quatro modalidades: aparece para quem tem
  etapa de análise no fluxo — inclusive na aba **Analisadas** —, porque
  `caixa_historico` e `analise_resultado` liberam por etapa; a auditoria do
  drawer continua sendo `view`. Não condicionar o botão a `manage`.
  No modal de análise da **enquete**, cada resposta fica em um **collapse**
  (`<details>`), com respondente e data no cabeçalho e as perguntas abertas
  somente quando o analista clica.
- **Arquivo** (grupo do cartão do Relatório, componentes
  `frontend/src/arquivo/`): três atalhos — **Arquivo
  de informe**, **Arquivo de aviso** e **Arquivo de lista de presença** (o de enquete
  saiu com o serviço de enquete);
  os quatro são seções da sidebar do **Relatório detalhado** (e, sem `view`, do
  cartão da tarefa — o Dashboard não traz mais esses atalhos), cada um com os
  registros da sua
  modalidade cuja etapa de arquivamento atual é do usuário, separados em
  pendentes e arquivadas no menu lateral, com finalização
  (`arquivadaem`/`arquivadapor`). Arquivar encerra o fluxo daquele registro e,
  no aviso, a coloca no **Avisos** de Caixas. A lista de presença tem lista
  própria: não aparece no **Arquivo de enquete** nem na **Análise de enquete**.

Análise e Arquivo **não têm seção, página nem bundle**: as páginas
`analise.php`/`arquivo.php` e os bundles `analises`/`arquivo` foram removidos, e
o cartão do Relatório monta `AnalisesEnquete.svelte`/`ArquivoEnquete.svelte`
embutido, já na modalidade do atalho. O grupo aparece conforme
`capabilities::can_view() || can_analyse()` e `can_view() || can_archive()`
(`config.podeAnalisar`/`podeArquivar`); quem só tem a tarefa não vê os
relatórios de leitura nem o Dashboard (`config.podeVer`). Não recriar as
seções.

As seções 9 e 10 (confirmação sem senha e auditoria HMAC encadeada) estão
**implementadas**. A confirmação de gravação usa o `DialogoConfirmacao.svelte`
compartilhado e **não pede senha**; a trilha de auditoria fica na tabela
`local_gestaoacademica_auditoria` (§10). Não existe `assinatura.php` nem
`FlowMap.svelte`: não recriar esses arquivos nem reintroduzir senha/assinatura.
O mapa do fluxo daqui é o `lib/MapaFluxo.svelte` (§12), com utilitários
Tailwind — arquivo próprio; não recriar outro componente de mapa.

## 2. Arquitetura geral

- Frontend em **Svelte 5 + TypeScript + Tailwind CSS v4 + Flowbite Svelte**,
  empacotado pelo Vite em `frontend/`.
- Uma **entrada de bundle por seção com app** (`frontend/vite.config.ts`,
  `entries`): são **três modos** — `caixas`, `gestao` e `relatorios`. Compilar com
  `npm exec -- vite build --mode <nome>` (ou `npm run build`, que roda os três
  em sequência) — **um modo por build**; múltiplas entradas no mesmo build
  quebram a exportação do `init`. Análise e Arquivo não têm bundle: os
  componentes entram no bundle de quem os monta (Relatório e Caixa).
- O bundle vira módulo AMD autocontido em `amd/build/<nome>.min.js`
  (+ `<nome>.min.css`), carregado pelo Moodle via `js_call_amd()` com a função
  exportada `init(config)`.
- Páginas PHP **nunca** montam markup do app: apenas chamam
  `local_gestaoacademica\local\shell::mount('<nome>', $config)` e
  `shell::require_css('<nome>')` **antes** de `$OUTPUT->header()`, e imprimem o
  painel com `shell::open_panel('<containerid>', $attrs)`.
- `styles/theme.css` é a **fonte única do padrão visual**; cada bundle o importa
  pelo respectivo `src/<app>/app.css`. Não duplicar CSS de tema nos componentes.
- O **CSS do Relatório** (sidebar de seções, KPIs, gráficos, detalhe, bottom
  navigation e impressão) mora em `src/relatorios/app.css`, **não** no tema: as
  regras de impressão (`body * { visibility: hidden }` e afins) valem para a
  página inteira e afetariam Gestão e Caixas se fossem compartilhadas. Os
  componentes de `relatorios/` usam essas classes sem `:global` — no bundle do
  Relatório só há um escopo. Regra repetida em dois componentes do Relatório
  sobe para esse arquivo (ex.: `.gs-num`, `.gs-numero`, `.dash-vazio`).
- O build usa `lib` com `formats: ['umd']` e nome
  `local_gestaoacademica_<modo>`: o Moodle carrega o resultado via
  `js_call_amd()` e chama `init(config)`. Não há `scopeChunk()` nem IIFE manual
  no `vite.config.ts`.
- `build.lib` **desliga** a substituição automática de `process.env.NODE_ENV`:
  o `define` do `vite.config.ts` fixa o valor, senão dependências com guardas de
  desenvolvimento (o `@xyflow/svelte`) chegam ao navegador e estouram
  `process is not defined` ao abrir o painel. O bundle compilado não pode conter
  nenhuma referência a `process`.

## 3. Estrutura de arquivos

```
gestaoacademica/
├── version.php                 # component, version, requires
├── caixas.php  gestao.php
├── relatorio.php               # uma página por seção (Análise/Arquivo moram nela)
├── ajax/api.php                # ações assíncronas de todas as seções
├── ajax/upload.php             # rascunho do anexo do informe (multipart)
├── ajax/arquivo.php            # análise do ODT da unidade didática (multipart, só lê)
├── ajax/livro.php              # rascunho do ODT da gestão de conteúdo (multipart)
├── lib.php                     # pluginfile do anexo do informe e do ODT da gestão de conteúdo
├── cli/fixtures_cognitivo.php  # fixtures do painel e do perfil cognitivos (--limpar)
├── db/
│   ├── access.php              # capabilities
│   ├── install.xml             # schema (serviços, enquetes, tarefas/etapas, caixas, pareceres, auditoria)
│   ├── upgrade.php             # passos incrementais novos; sem migrações históricas
│   ├── hooks.php               # primary_extend → navigation_callbacks
│   └── tasks.php               # tarefa agendada: valida a cadeia de auditoria
├── classes/
│   ├── local/
│   │   ├── menu.php            # FONTE ÚNICA de seções, URLs e rótulos
│   │   ├── navigation_callbacks.php  # item "Gestão acadêmica": link direto para a Caixa
│   │   ├── capabilities.php    # can()/can_for()/can_view()/can_manage(), perfis e guards
│   │   ├── auditoria.php       # trilha HMAC encadeada (§10)
│   │   ├── auditoria_destino.php # publicação/reconciliação do checkpoint externo (§10)
│   │   ├── shell.php           # mount/require_css/open_panel
│   │   ├── page.php            # set_up(), heading(), section_menu()
│   │   └── servicos/           # comum.php (rotinas compartilhadas), gestor.php (CRUD),
│   │                           # usuarios.php, csv.php, enquetes.php, informes.php,
│   │                           # estrutura.php (setor, ocupação, ação, vínculo, perfil
│   │                           # ocupacional e contexto), especialidades.php, competencias.php,
│   │                           # unidades.php, unidade_arquivo.php, livro_digital.php,
│   │                           # curriculos.php, projetos.php, cursos.php, tarefas.php,
│   │                           # programacao.php, publicacoes.php,
│   │                           # caixas.php, relatorios.php (serviço),
│   │                           # dashboard.php (painel executivo),
│   │                           # historico_discente.php (relatório discente),
│   │                           # classificador.php (itens avaliativos),
│   │                           # metodologias.php (metodologia didática Metodologia_)
│   │                           # e explorador.php (grafo do Explorador de competências),
│   │                           # tri.php (TRI: matriz, calibração Rasch, θ e parâmetros),
│   │                           # autorizacoes.php (matriz de botões por perfil),
│   │                           # docencias.php (designação do docente e vigência),
│   │                           # diagnostico.php (diagnóstico discente),
│   │                           # historico_docente.php (relatório docente)
│   │                           # listas_presenca.php, diarios.php, legendas.php,
│   │                           # neuro.php e questionarios.php (relatórios por estudante),
│   │                           # tentativas.php (leitura única das tentativas do Moodle)
│   ├── task/
│   │   ├── auditoria_validar.php  # tarefa agendada: valida a cadeia de auditoria
│   │   └── auditoria_publicar.php # publica checkpoints no destino externo
│   └── privacy/provider.php    # metadados, exportação e exclusão (§16)
├── lang/pt_br/  lang/en/       # strings espelhadas
├── styles/theme.css            # FONTE do padrão visual (não servir cru)
├── styles/page.css             # CSS puro: esconde #page-header h1/h2
├── frontend/
│   ├── vite.config.ts          # uma entrada por --mode
│   └── src/
│       ├── lib/                # o compartilhado entre seções: tipos do fluxo, mount, api,
│       │                       # foco (focus trap), datas, CSV, calendário do mês e os
│       │                       # componentes usados por mais de um app (DialogoConfirmacao,
│       │                       # ToastStack, ChecklistInforme, CodigoConfirmacao,
│       │                       # BotaoExportar, MultiSelect, publicacao, modalidades)
│       │   └── ui/             # adaptadores do kit sobre o Flowbite Svelte: Botao, Selo e Alerta
│       ├── caixas/             # main.ts + app.css + CaixasEnquete.svelte
│       ├── gestao/             # app do drawer da Gestão: serviços, cadastros e itens
│       │                       # avaliativos (só o que é da seção)
│       ├── curricular/         # unidades, currículo, cursos, avaliação da aprendizagem e Gestão de conteúdo (montados pela Gestão)
│       │   └── mapa/           # design da unidade didática em Svelte Flow (§12)
│       ├── relatorios/         # main.ts + app.css (CSS do Relatório: sidebar, KPIs, gráficos,
│       │                       # detalhe, bottom nav e impressão) + RelatoriosPainel.svelte
│       │   ├── comum.ts        # período, tempo decorrido, etapa, rótulos do vínculo e percentuais do curso
│       │   ├── tipos.ts        # linhas dos relatórios (enquete, informe, lista, aviso...)
│       │   ├── tiposPainel.ts  # tipos dos relatórios de fluxo do painel, seções e helpers do CSV
│       │   ├── paineis/        # PainelEnquetes, PainelInformes, PainelListas, PainelProgramacao,
│       │   │                   # PainelCursos, PainelPublicacoes; MenuRelatorios (sidebar + ícones),
│       │   │                   # DetalheListaPresenca, DetalheCursoAcademico, DetalheProgramacao e
│       │   │                   # MetricasFluxo (bloco "Métricas do fluxo" do informe e do registro)
│       │   ├── dashboard/      # card do Dashboard: KPIs, gráficos, atalhos, pendentes e alertas
│       │   └── explorador/     # Explorador de competências: canvas Svelte Flow e card do nó
│       ├── analises/           # AnalisesEnquete + DialogoParecer (montado pelo Relatório e pela Caixa)
│       └── arquivo/            # ArquivoEnquete.svelte (montado pelo Relatório e pela Caixa)
└── amd/build/                  # BUNDLES COMPILADOS (versionados)
```

## 4. Menu, seções e menu interno

- `classes/local/menu.php` é a **fonte única das seções, URLs e rótulos**.
  Nunca construir links ou menus fora dela (`menu::sections()`, `menu::url()`,
  `menu::page_slug()`, `menu::label()`, `menu::description()`).
- **Menu horizontal de seções, sem abas**: `page::section_menu($secao)`
  (`Caixas`, `Gestão` e `Relatórios`) aparece nas **três páginas de seção**,
  páginas de seção, logo depois de `page::heading()` e antes de
  `shell::open_panel()`, com a seção atual em `aria-current="page"`
  (`gs-home-menu`/`gs-home-menu-ativo`, CSS em `styles/page.css`). **Não existe
  página principal**: `page::home_menu()` saiu junto com o `index.php`. São
  **links para as páginas** (trocam de URL), não abas que trocam o conteúdo no
  lugar: não recriar `nav-tabs`, o antigo `div .gestaoacademica-tabs` nem
  `menu::render()`.
- Rótulos e strings vêm de `lang/pt_br/` (+ espelho em `lang/en/`):
  `sec_<secao>`, `sec_<secao>_desc`, `empty_<secao>`, `atalho_<secao>`, `home`,
  `pluginname`. Toda string nova vai nos **dois** pacotes.
- O item **Gestão acadêmica** do menu principal é criado por
  `navigation_callbacks::add_to_primary_navigation()` via hook
  `\core\hook\navigation\primary_extend` (`db/hooks.php`). Ele é um **link
  direto para a Caixa** (`menu::url(menu::SECTION_CAIXAS)`) e **não tem
  subitens** — a navegação entre seções é o menu horizontal das páginas
  (`page::section_menu()`). Não recriar as seções como subitens do menu do
  Moodle nem uma página principal: ela deixou de existir (`index.php`
  removido), e `menu::home_url()` saiu de `menu.php` junto com ela.
- Detalhes, formulários e a caixa de saída vivem em **drawers** (estado do
  app), não em URLs próprias: a página da seção é o único endereço e não existe
  parâmetro `?view=`.
- **Análise e Arquivo não são seções**: saíram de `menu::sections()` com as
  páginas `analise.php`/`arquivo.php`, os bundles `analises`/`arquivo` e as
  strings `sec_analises`/`sec_arquivo`/`empty_*`/`atalho_*`. Os oito itens
  (quatro de cada) são seções da sidebar do **Relatório detalhado** e montam
  `AnalisesEnquete`/`ArquivoEnquete` com `naPagina`, no painel da página, sem
  trocar de endereço. Não recriar as seções nem as páginas.
- A Caixa é seção própria (`caixas.php`, chave `caixas`), liberada para
  qualquer usuário logado com perfil no plugin (§15); não existem redirecionamentos de `inbox`/`outbox`.
- **Edição de enquete, informe e aviso**: o **Editar** abre o formulário com
  os mesmos campos do Novo — a modalidade e os destinatários da enquete e a
  modalidade de informe/check-list do informe são dropdowns com o **Título** de
  cada item, e `enquetes::salvar_enquete()`/`informes::atualizar()`/
  `publicacoes::salvar()` com `id` regravam esses campos. O fluxo já copiado é
  preservado (snapshot, §11): editar a modalidade não recria as etapas.
- **Diário de instrução tem Análise e Arquivo próprios** no Relatório detalhado:
  o diário tem **modalidade própria** (`diario`) e `caixas::analise_listar()`/
  `caixas::arquivadas()` filtram por modalidade (o parâmetro `diario` da tela vira
  `e.modalidade = 'diario'`). A lista de presença e o diário não se misturam na
  sidebar nem nas listas dos apps.
- **Diário de instrução na Caixa**: o selo da linha é **Diário de instrução**
  (não “Lista de presença”), a partir da modalidade `diario` devolvida por
  `caixa_listar`. Na **Análise**, no **Arquivo** e no **Detalhes** do diário, os fatos
  observados de cada estudante aparecem com a **sigla e o título** da legenda
  (“SIGLA — Título”, `fatosiglas` na mesma ordem de `fatos`); no formulário do
  diário de instrução (`DiarioForm`) o multiselect de cada discente usa o mesmo
  rótulo. Na **lista de presença**, o motivo da ausência de cada discente sai do
  mesmo jeito (“SIGLA — Título”) nas presenças dos modais de Análise e Arquivo, no
  Detalhes, no Registrar ciência e no detalhe da Gestão, e no select do formulário:
  o helper único é `rotuloLegenda()` (`lib/legendas.ts`). A seção **Fatos observados** do modal de Análise/Arquivo e do Detalhes do
  diário usa o mesmo rótulo. O snapshot `_diario_fato` (título e sigla de cada legenda)
  é gravado por `diarios::salvar()` a partir das legendas escolhidas (`$legendas`, lido
  logo depois da validação): sem ele o diário não mostra fatos nem siglas. As **presenças** do modal de Análise/Arquivo da **lista de presença** seguem o
  desenho do modal **Registrar ciência**: título “Presenças (N)”, o filtro “Mostrar
  somente os ausentes” e as presenças numa **tabela** do kit (`Table`/`TableBodyRow`
  com `.sys-tabela`, em `.gs-lista-tabela`) — nos dois modais — com as colunas
  **Discente** (nome e e-mail), **Presença** (selo Presente/Ausente), **Motivo da
  ausência** (“SIGLA — Título”, só nos ausentes) e **Observações** do discente. As **informações do registro** da lista ficam em **cards** (`DetalheCards`)
  nos dois modais: no Registrar ciência (“Informações da lista”: Encaminhada por,
  Projeto pedagógico, Curso, Docente designado, Acesso irregular, Presença de turma,
  Reprogramação, Observações) e no Analisar/Arquivo. No Analisar/Arquivo **todas as
  modalidades** usam cards nas “Informações do registro” (`cardsRegistro()`, que
  substituiu a `<dl>`): lista de presença, formulário (remetente, anexo e cada campo,
  com “Preenchido por” na nota, o selo “Nova” e o botão de abrir nos uploads), aviso
  (remetente, conteúdo publicado e slots), enquete (remetente, período, modo,
  resposta), diário de instrução (remetente, curso, assinatura, observações) e diário
  de rotina (remetente, curso acadêmico), mais a Situação quando há histórico. O
  `DetalheCards` aceita `href`/`textoLink` (botão de abrir), `novo` (selo “Nova”) e
  `largo` (card na linha inteira, para texto longo). No modal de Analisar/Arquivo do **diário de instrução** a seção **Fatos
  observados** (o catálogo das legendas do diário) **saiu** e os **Discentes** ficam
  numa **tabela** do kit — Discente (nome e e-mail), Fatos observados (“SIGLA —
  Título”) e Observações. No modal **Registrar ciência** da lista (Caixa, etapa do docente) o parecer
  pode ser **salvo e reeditado antes de encaminhar**: o botão **Salvar parecer**
  (confirmação do §8) grava por `parecer_salvar` (a etapa do docente é de análise,
  auditado), `lista_presenca_obter` devolve `parecer_atual` para o modal reabrir com o
  texto salvo, e o encaminhamento (`lista_presenca_motivos_salvar` →
  `concluir_etapa()`) usa o parecer do campo — vazio, o já salvo. O texto de
  orientação sobre a marcação de presença saiu do modal.
- Menu, páginas e guardas de rota usam os mesmos helpers
  (`capabilities::can_view()`, `can_analyse()`, `can_archive()`), para que menu
  e página não divirjam.
- O **Dashboard** não é seção: é o card da página de **Relatório**, com a
  sidebar ao lado e **sem botões nem cartões de relatório**. Os relatórios de
  modalidade abrem pela sidebar (`relatorio.php?modo=<enquete|informe|publicacao|lista_presenca|programacao|curso>`);
  o parâmetro é validado na página e o Relatório já abre no **Relatório
  detalhado**, na modalidade pedida. Sem o parâmetro, o Relatório abre no
  **Dashboard**; os itens do próprio painel abrem o relatório no lugar, sem
  recarregar.
- **A Gestão curricular não é mais uma seção**: `gestaocuricular.php`, o bundle
  `gestaopedagogica` e as strings `sec_gestaopedagogica`/`empty_gestaopedagogica`/
  `atalho_gestaopedagogica` saíram. Os quatro atalhos (unidade didática,
  currículo, cursos/projetos e avaliação da aprendizagem) moram no grupo
  **Curricular** da home da Gestão e usam o mesmo drawer, com as seções Novo,
  Upload em massa (unidades, currículo e cursos) e Design, e a lista de
  cadastrados embutida no fim do Novo; o **Arquivo** (documento `.odt`) é só do
  fluxo de unidades — Ementa e Conteúdo curricular não têm Design nem Arquivo.
- **Itens avaliativos é um fluxo da Gestão** (grupo Curricular): usa o drawer
  padrão do canto esquerdo (sem `gs-drawer-design`), não tem etapas e a sidebar
  tem os dois atalhos do classificador de itens avaliativos (a tela que já
  existia) e do upload em massa das relações. No classificador, o enunciado e as
  alternativas renderizam as fórmulas escritas em **TeX** do banco de questões —
  `\(...\)`, `\[...\]` e `$$...$$` — em **MathML** pelo `lib/tex.ts` (KaTeX com
  `output: 'mathml'`, sem CSS nem fontes do KaTeX no bundle); `$` sozinho não é
  delimitador e TeX inválido fica como foi escrito.

**Receita para adicionar uma seção**

1. Constante + entrada em `menu::sections()`.
2. `src/<secao>/main.ts` + `app.css` (com `@import '../../../styles/theme.css';`)
   e a entrada em `frontend/vite.config.ts`.
3. `<secao>.php` copiando o par `caixas.php`/`relatorio.php`.
4. Strings nos dois idiomas (`sec_*`, `sec_*_desc`, `empty_*`).
5. Build do bundle + `version.php` elevado com comentário do motivo.
6. `php admin/cli/upgrade.php --non-interactive` e `purge_caches.php`.

## 5. Páginas PHP e bootstrap

Ordem obrigatória em toda página de seção:

```php
require_once(__DIR__ . '/../../config.php');   // SEMPRE require_once
$section = menu::SECTION_CAIXAS;
page::set_up($section);                        // login, capability, URL, layout

if (shell::is_built('caixas')) {
    shell::require_css('caixas');              // antes do header
    shell::mount('caixas', $config);           // antes do header
}

$OUTPUT->header();
echo page::heading($section);
echo shell::open_panel('svelte-app', ['data-section' => $section]);
$OUTPUT->footer();
```

- **Nunca** `require()` do `config.php`: quando ele já está carregado (CLI,
  testes, inclusão por outro script) o `require` reexecuta o arquivo, faz
  `unset($CFG)` e apaga `$CFG->libdir` → erro
  `Failed opening required '/ddllib.php'`. Use `require_once`.
- Sem bundle compilado (`shell::is_built()` falso), a página abre normalmente e
  imprime o painel **vazio** — não existe string `buildmissing`.
- **O painel da página é `#svelte-app.sys-conteudo`**: classe neutra, sem regra
  de tema. Não usar `sys-painel` no contêiner — essa classe é o drawer fixo do
  assistente (§12) e prenderia a página inteira no canto esquerdo.
- **Não existe página principal**: as três páginas de seção imprimem o menu
  horizontal de `page::section_menu($section)` entre o cabeçalho e o painel do
  app. Os links são navegação renderizada no PHP, sempre por `menu::url()`
  (nunca montar link de seção fora dele).
- O cabeçalho do kit (`page::heading()`) é a única parte de markup fora do app. Ele é impresso **logo
  depois de `$OUTPUT->header()` e antes de `shell::open_panel()`**, nunca dentro
  do bundle. Emite **somente o `h1`** — o parágrafo de apoio saiu de todos os
  cabeçalhos (§6). Não há parágrafo com o nome da área acima do título. O
  único menu da página é o horizontal de seções (§4), logo abaixo do cabeçalho.
- `page::set_up()` carrega `styles/page.css`, que esconde o
  título duplicado do Moodle (`#page-header h1`/`h2`) nas telas do plugin. O
  título da aba continua vindo de `$PAGE->set_title()`.

## 6. Padrão visual (kit UI001)

Referência: `styles/theme.css`. A camada de componentes é **do kit**: Tailwind
CSS v4 + Flowbite Svelte, **sem daisyUI** (o plugin saiu do build). As classes
`sys-*` (`sys-botao`, `sys-cartao`, `sys-etiqueta`, `sys-campo`, `sys-tabela`,
`sys-etapas`, `sys-painel`, `sys-caixa-dialogo`…) são desenhadas em
`styles/theme.css`, e o prefixo `sys-` continua obrigatório porque o
Bootstrap/Boost do Moodle também tem `.btn`, `.card`, `.alert` e `.table`. Os
tokens de cor (`--color-base-*`, `--color-info`, `--color-success`…) ficam no
`@theme` do Tailwind, junto da paleta `primary` do Flowbite (azul-marinho
`#003a79` em `--color-primary-700`). O Flowbite entra por
`@plugin "flowbite/plugin"` + `@source` da dependência, e a tela usa os
adaptadores de `frontend/src/lib/ui/` com a API do plugin (`variante`, `tom`,
`tamanho`): `Botao` e `Alerta` embrulham `Button` e `Alert`; `Selo` desenha a
pílula do kit (`.sys-etiqueta`). Não espalhar classes do Flowbite pela tela.

**Exceções**: o canvas do Design de unidade didática e de currículo (§12) usa o
`@xyflow/svelte` com `@xyflow/svelte/dist/base.css` e tema só pelos tokens
`--xy-*`; `lib/MapaFluxo.svelte` (§12) usa utilitários Tailwind no desenho.
Fora desses dois, componente novo
segue `sys-*`/CSS local — os utilitários não são a convenção do plugin. Os utilitários
saem **sem prefixo**; onde o Boost repete o nome com `!important`, o componente
usa valor explícito (§12).

Componentes usados hoje: `sys-botao` (incluindo `sys-btn-quadrado` e
`sys-btn-quadrado-rotulo`), `sys-cartao`, `sys-etiqueta`, `sys-campo`,
`sys-area-texto`, `sys-selecao`, `sys-tabela`, `sys-caixa-selecao`,
`sys-label`, `sys-etapas`, `sys-avisos`, `sys-caixa-dialogo`, `sys-painel`,
`sys-painel-cabecalho`, `sys-painel-corpo` e `sys-painel-direita`. O desenho
dessas classes vem de `styles/theme.css`; `sys-etiqueta` não é escrito na tela
— quem monta o selo é o `Selo`. Os adaptadores de `frontend/src/lib/ui/`
(`Alerta`, `Botao` e `Selo`) são a porta da tela para esses componentes.

Cores **obrigatoriamente** via tema/variáveis CSS — nunca hex solto no componente
(exceto transparências sobre os tons do kit):

- Ação/títulos/faixas: azul-marinho `--sys-moodle`/`--sys-brand` `#003a79`
  (escuro `#002d5e`), claro `#eaf1f8`, borda `#bfd0e1`.
- Acento: azul-claro `--sys-acento` `#83a9e6` (barra inferior dos cabeçalhos,
  realce de hover dos cartões e seleção do seletor múltiplo). As etapas do
  assistente usam **azul** (`sys-etapa-ativa`), não o acento.
- Textos: `--sys-texto #22343a`, secundário `--sys-muted #647487`.
- Superfícies brancas e azul-acinzentadas (`--sys-superficie`,
  `--sys-fundo-subtil`).

Componentes compartilhados (usar as classes, não copiar CSS):

| Uso | Classe / recurso |
|---|---|
| Cartão | `.sys-cartao` + `.sys-cartao-corpo` + `.sys-cartao-titulo` / `.sys-cartao-texto`; destaque usa `.sys-cartao` com `bg-base-200`. No **Relatório** o cabeçalho padrão do cartão é a **faixa escura** (`div.sys-faixa-escura` + `h3`), inclusive no modo acordeão (`relatorios/paineis/Cartao.svelte`); Dashboard, históricos discente/docente e Perfil cognitivo usam `relatorios/dashboard/CartaoPainel.svelte` (moldura clara, sem accordion, desenho do card **Principais gargalos**) |
| Botões | `.sys-botao sys-botao-primario` (principal) / `sys-botao-contorno` (secundária, cancelar e voltar) / `sys-botao-perigo` (destrutiva) / `sys-botao-sm` / `sys-botao-xs` / `sys-botao-fantasma` (cabeçalho do drawer); nos formulários que já passaram pela migração, o adaptador `Botao` (`variante`, `tamanho`) |
| Tabela | `Table` e `TableBodyRow` do Flowbite Svelte com `striped={true}`; manter `.sys-tabela` no componente da tabela e as linhas do `tbody` como `TableBodyRow` |
| Chip/etiqueta | `Selo` (`tom`: `neutro`, `info`, `sucesso`, `aviso`, `erro`; `tamanho="sm"`, `classe` para o extra da tela e `como="button"` no selo que é ação) — ele desenha `.sys-etiqueta` + a variante do tom, então a tela **não** repete `sys-etiqueta*` no markup. Como o selo é componente, o CSS local que mira a classe extra usa `:global(...)` |
| Campo e textarea | `.sys-label` + `.sys-campo` / `.sys-area-texto` / `.sys-selecao`; o formulário agrupa os campos em `.gs-campos` (grade definida pela própria tela, §13) |
| Calendário do mês | `lib/CalendarioMes.svelte` + `lib/calendario.ts`: cabeçalho, navegação (Anterior/Próximo) e grade do mês em `gs-calendario`/`gs-dia`, com o **dia atual**  marcado pelo componente (anel azul-claro `gs-dia-hoje` e “, hoje” no nome acessível do dia — a tela não calcula isso); a tela passa `celulas`, `rotuloDia`, `aoDia` e, opcionalmente, `selecionado` (dia alternável, com `aria-pressed`), `ferramentas` (controles à esquerda da navegação) e `conteudo` (marcas dentro do dia). Usado pelo relatório de programação — a lista de presença e o diário escolhem os eventos pela **matriz agenda × evento** (§16), não pelo calendário; não recriar a grade na tela |
| Fila de tarefas do tipo | `FilaTarefas.svelte`: `fieldset.gs-tarefas` com a lista de tarefas (tipo + responsável + Remover) e o seletor de nova tarefa; `bind:tarefas` e `prefixo` dos ids. É a **edição** da fila; a leitura é o `FluxoTipo`. Usado pelas modalidades de fluxo, aviso e lista de presença; a validação fica na tela e o backend reforça em `tarefas::normalizar()` |
| Prévia do fluxo de um tipo | `FluxoTipo.svelte`: `section.gs-fluxo` com `p.sys-label`, `ol.gs-tarefas-lista` e `li.gs-tarefa` (número em `sys-etiqueta`, Análise/Arquivamento e responsável). É o desenho da **Enquete**, padrão do plugin: todos os formulários que mostram a fila de um tipo usam este componente (`tarefas`, `rotulo`, `nomeUsuario` opcional e `nota`), nunca a frase “Fluxo: a → b” |
| Lista ordenável dos cadastros de modalidade | `.gs-ordenavel-lista` > `li.gs-ordenavel-item` (`gestao/app.css`), o desenho da **modalidade de formulário**: alça `.gs-ordenavel-alca`, número `.gs-ordenavel-posicao`, campos em `.gs-ordenavel-campo`/`-campo-curto`/`-campo-hora` que quebram linha em tela estreita, Subir/Descer em `.gs-ordenavel-mover` (caminho de teclado, foco por `focarMover()`), Remover e arraste (`.gs-ordenavel-arrastando`/`-alvo`, troca por `moverItem()` de `lib/ordenavel.ts`), com o anúncio em `role="status"`. Usado pelos campos da modalidade de formulário, os itens da modalidade de check-list e os eventos da modalidade de horário; lista repetível nova de modalidade segue o mesmo |
| Seletor de arquivo | `SeletorAnexo.svelte` (padrão do plugin): `.gs-anexo` > `.gs-anexo-campo` (input nativo oculto) + `.gs-anexo-area` (label com `.gs-anexo-icone`, `.gs-anexo-texto`, `.gs-anexo-nome`, `.gs-anexo-botao`) e `.gs-arquivo-ok` |
| Etapas | `.sys-etapas` + `.sys-etapa`; etapa ativa/concluída recebe `.sys-etapa-ativa` (azul) |
| Estado vazio | `.sys-vazio`, `.sys-muted` |
| Cabeçalho de tela / view | `.sys-page-heading .sys-faixa-escura`; conteúdo empilhado na ordem do markup |
| Cabeçalho de drawer | `.sys-painel-cabecalho .sys-faixa-escura` ocupa a largura toda; botão Fechar absoluto no canto direito, sobre a faixa |
| Grade da seção e fileira de atalhos | `.gs-app` + `.sys-cartao-atalho .gs-atalhos` (atalhos **sempre centralizados**, como no Arquivo; não sobrescrever `justify-content` no componente). Na **Gestão** os atalhos ficam em **duas metades** separadas por um **divisor vertical** (`.gs-atalhos-duplo` + `.gs-atalhos-coluna` + `hr.gs-atalhos-divisor-vertical`): **Cadastros** e **Currículo** à esquerda, empilhados, e **Serviços** à direita; cada grupo fica em **colunas** (`.gs-atalhos-colunas`: grid com fluxo em coluna, quadrado e rótulo alinhados na vertical, rolagem horizontal quando não cabe e grade de linhas até 900px) — **no máximo 4 atalhos por coluna em Serviços** (`.gs-atalhos-colunas-4`) — nos **Cadastros**, no **Currículo** e nos **Serviços** os atalhos são **só de ícone**: sem rótulo visível, o nome fica no `aria-label` do botão e o tooltip de clique mostra **só o rótulo do atalho** de clique (`use:dica={{ texto, aoAbrir }}`, primeiro clique abre o balão e o segundo o drawer), com a grade em `.gs-atalhos-icones` (colunas de 3rem) (`.gs-atalhos-colunas-6`), na ordem da página: **Serviços** (**Informe**, **Aviso**, **Programação**, **Lista de presença** e **Diário de instrução**), **Cadastros** (os atalhos ficam em grupos separados por divisor vertical, cada grupo com **no máximo 4 itens por coluna**, preenchidas de cima para baixo — `.gs-atalhos-grupo-cadastro`, grid com fluxo em coluna e 4 linhas; o grupo com mais itens (as modalidades) abre colunas lado a lado; rolagem horizontal quando não cabe e quebra de linha até 900px: **Novos grupos, turmas e subturmas**, **Novos setores, ocupações e contextos ocupacionais**, **Novos quadros, especialidades e certificações**, **Novas competências, perfis e funções cognitivas**, **Modalidade de fluxo, check-list e legenda**, **Metodologia didática**, **Modalidade de informe**, **Modalidade de aviso**, **Agenda**, **Modalidade de horário** e **Designação** — a **Ação** saiu do grupo: o slot dos avisos usa a lista fixa do código) e **Curricular** (**Unidade didática**, **Ementa**, **Conteúdo curricular**, **Modalidade de avaliação**, **Currículo**, **Curso**, **Modalidade de curso**, **Projeto pedagógico de curso**, **Livro de notas** e **Itens avaliativos**). Sem `view` sobra só o grupo dos serviços, com os seis rótulos "Acesso a …" (inclusive o diário de instrução) |
| Cartão de seção com botão quadrado | mesma estrutura do cartão, com o tile rotulado `.sys-btn-quadrado-rotulo` (7,5rem) centralizado em `.sys-cartao-atalho .gs-atalhos`, que abre o drawer |

- **Cards na largura do card com o sidebar (todas as seções)**: as colunas de
  conteúdo ao lado do sidebar (`.gs-conteudo` da Gestão, da Análise, do Arquivo
  e dos relatórios por estudante, `.gs-detalhado-corpo` e `.gs-painel-relatorio`
  do Relatório) e os empilhamentos `.gs-acesso`/`.gs-relatorio`/`.gs-na-pagina`
  têm a coluna em `minmax(0, 1fr)` e `min-width: 0` nos itens (`styles/theme.css`,
  com `:where()`, especificidade zero). Nenhum card passa da borda do card com o
  sidebar: o que não cabe (tabela larga) rola no próprio contêiner
  (`.gs-lista-tabela`). Tela nova com sidebar usa essas classes; não recriar a
  correção por tela.
- **Cadastrados paginados**: todas as listas de cadastrados — as da seção
  **Cadastrados** e as **embutidas no fim do formulário Novo** — mostram
  **5 registros por página** (`lib/Paginacao.svelte` + `lib/paginar.ts`, com
  Anterior/Próxima e a página no estado da tela). A paginação acompanha a etapa
  ativa e volta à primeira página ao trocar de etapa; nas listas com seleção em
  lote, **Selecionar todas** marca a página visível.
- **Campo título**: na tela o campo se chama **Título** e o valor dele é o
  código do registro. **É editável em todos os cadastros**, na criação e na
  edição (nunca `disabled`, senão o valor não segue no envio): o campo nasce com
  o próximo código de `*_proximo_codigo` e o valor digitado é o gravado. O
  serviço valida a unicidade (`garantir_codigo_unico`, ignorando o próprio id
  na edição) e, com o campo vazio, gera o próximo no cadastro novo e preserva o
  gravado na edição.
  Nos formulários que gravam, o campo **Título** fica no **modal de
  confirmação da gravação** (§8/§9), não no corpo do formulário: os componentes
  usam `CodigoConfirmacao.svelte` no snippet `detalhe` do `DialogoConfirmacao`,
  com a mesma dica de geração. O formulário mantém o estado do código e o
  envia normalmente; só a posição do campo muda.
- **Onde aparece “Título”**: todo rótulo visível do campo é **Título** —
  confirmação da gravação, tabelas de Cadastrados, detalhes (drawers e modais),
  relatórios e o Explorador. “Código” continua só no texto técnico: colunas
  `codigo`/`code` do banco e do CSV, chaves de API, comentários e os códigos de
  documento do ODT (§12, Arquivo da unidade didática).
- **Sem coluna “Nome” nos Cadastrados**: nos fluxos que não pedem Nome na tela
  (grupos/turmas/subturmas, estrutura, perfis e contextos ocupacionais,
  quadros/especialidades/certificações, competências/perfis/funções cognitivas,
  modalidades de fluxo/check-list/informe/enquete/aviso, motivos e legendas)
  a tabela mostra **Título**, **Sigla** e as relações da etapa — o `name`
  gravado é o próprio código e repetiria a coluna. A **metodologia didática** e
  os cadastros **curriculares** (unidade, ementa, conteúdo, currículo e curso)
  mantêm a coluna **Nome**: ali o nome é próprio e não é o código. O **projeto
  pedagógico** saiu dessa lista: o Título identifica o registro e a Sigla é
  opcional.
- **Aviso de edição com o Título atual**: ao clicar em **Editar** num cadastrado,
  o formulário mostra o aviso vermelho de edição com o **Título gravado** do
  registro em destaque (`lib/AvisoEdicao.svelte`, `<AvisoEdicao {registro} />`).
  O Título vem do registro carregado (`tituloDoRegistro()`: `title`, `code`,
  `codigo`, agenda ou unidade + curso), não do campo em edição. Formulário novo
  com edição usa o componente; não reescrever o `Alerta` de edição na tela.
- **Título com 80 caracteres**: as colunas `code` são `char(80)` e o campo da
  tela (input ou textarea da confirmação) usa `maxlength="80"` em todos os
  cadastros.
- **A numeração não avança na edição**: ao editar, o campo é preenchido com o
  código do registro (não com o próximo número) e o formulário invalida a
  resposta atrasada de `*_proximo_codigo` (contador de geração) para não trocar
  o valor em edição. Enviado vazio, o serviço gera no cadastro novo e preserva o
  gravado na edição; preenchido, grava o valor digitado.

- **Arquivado**: 35 cadastros têm o booleano `arquivado` (padrão **Não**, coluna
  `int(1)` NOT NULL default 0, passos `2026111022`/`2026111023`): grupo, turma,
  subturma, setor, ocupação, contexto ocupacional, quadro, especialidade,
  certificação, competência, perfil por competências, função cognitiva,
  modalidade de competência, modalidade de check-list, legenda, agenda,
  designação, metodologia didática, atividade especializada, modalidade de
  fluxo, modalidade de enquete, modalidade de aviso, modalidade de informe,
  modalidade de horário, módulo, período, campo curricular, unidade didática,
  ementa, conteúdo curricular, modalidade de avaliação, currículo, projeto
  pedagógico, modalidade de curso e curso. **Livro de notas e pré-requisito não
  têm** (não têm registro próprio). Uma regra só em cada camada:
  - **Gravação**: `comum::aplicar_arquivado()` (dentro de `registro_cadastro()`
    e, nos serviços que gravam por fora, direto ou por `comum::com_arquivado()`)
    só grava quando o payload traz a chave — cadastro novo sem ela nasce Não e
    edição sem ela (Design, CSV antigo, outra tela) preserva o gravado.
  - **Leitura**: os formatadores devolvem `'arquivado' => !empty(...)`; os que
    devolvem o registro cru mandam `"0"`/`"1"`, por isso a tela lê **sempre** por
    `estaArquivado()`/`textoArquivado()` de `lib/arquivado.ts` (`"0"` é
    verdadeiro em JS).
  - **Tela**: `lib/CampoArquivado.svelte` no formulário (ao lado da Descrição ou
    antes das ações), coluna **Arquivado** com filtro nas listas e a linha
    **Arquivado** no detalhe. No aviso (post) o `arquivado` do detalhe é outro
    (arquivado no fluxo): o campo do cadastro é só da modalidade de aviso.
  - **CSV**: `csv::ARQUIVAVEIS` (entidade → tabela) acrescenta a coluna
    `arquivado` no fim do cabeçalho (`cabecalho()`), exporta `Sim`/`Não` pelo id
    da linha (`com_coluna_arquivado()`), põe `Não` no exemplo e importa por
    `sim_nao()` (vazio = Não). Entidade nova com o campo entra só nesse mapa.

- **Datas**: toda data de tela sai de `lib/datas.ts` — `dataCurta(ts)`
  (dd/mm/aaaa) e `dataHora(ts)` (dd/mm/aaaa hh:mm:ss), com `SEM_DATA` (`'—'`)
  como marcador único de conteúdo ausente (data, hora, código, descrição,
  e-mail...). Não escrever `toLocaleDateString`/`toLocaleString` nem fallback
  próprio (`''`/`'—'`) dentro de componente: é a divergência de marcador que
  aparecia entre as listas. Toda tela importa `SEM_DATA` de `lib/datas.ts`.

- **Botão quadrado** (`.sys-btn-quadrado`): 3rem × 3rem, `min-width: 3rem`,
  `padding: 0`, `border-radius: var(--sys-raio)`; nos cartões fica dentro de
  `.sys-cartao-atalho` (`display: flex; justify-content: center`) e, na sidebar
  dos drawers, em `.gs-menu` como `.gs-menu-item` (2,25rem). É quadrado, não
  pílula. **Cor:** o mesmo azul-marinho do fundo do cabeçalho (`--sys-dark`,
  `#003a79`), com ícone/fonte em **branco** (`#fff`) — não usar
  `sys-botao-primario` nem outra cor de botão. Use `.sys-botao sys-btn-quadrado`
  (sem `sys-botao-primario`); o tema traz as regras de estado (`:hover` e
  `:active` em `--sys-brand-darker`, conteúdo branco, anel azul-claro no
  `:focus-visible`), e não as variantes do botão do kit. Enquanto
  não houver ação, use `<button disabled>` com `aria-label` e ícone SVG
  `aria-hidden="true"`; o estado desabilitado **não** esmaece o botão
  (`opacity: 1`, azul sólido) e é comunicado por `aria`/`cursor: not-allowed`.

- **Botão quadrado com rótulo** (`.sys-btn-quadrado-rotulo`, junto de
  `.sys-btn-quadrado`): o tile do kit: quadrado de
  **7,5rem × 7,5rem** (`display: grid; place-items: center; align-content:
  center`), ícone de 2,1rem **acima** e rótulo de 0,75rem/650 **abaixo**,
  `gap: 0.35rem`, `padding: 0.55rem`, ambos brancos sobre `--sys-dark`;
  hover/focus escurece para `--sys-brand-darker` e ganha anel azul-claro de 1px.
  Use quando o atalho precisa de texto visível (ex.: “Novos grupos e
  turmas”); nesse caso **não** repita a string em `aria-label`/`title`, porque
  o texto já é o nome acessível do botão. O quadrado rígido de 3rem × 3rem
  fica reservado aos atalhos só de ícone; os cartões das seções usam o mesmo
  tile rotulado. Nos atalhos por modalidade, **enquete** usa `clipboard-list` e
  **informe** usa `file-text`. Na **Gestão**,
  cada atalho tem o seu próprio ícone (tabela em Ícones); o traço vem da regra
  `.sys-btn-quadrado-rotulo svg` do tema.

### Ícones (flowbite-svelte-icons)

Todo ícone do plugin vem do pacote **[flowbite-svelte-icons](https://flowbite-svelte-icons.codewithshin.com)**
(`flowbite-svelte-icons`), importado no `<script>` do componente. Não existe
SVG inline na tela: não desenhar caminho à mão nem usar emoji/glifo, fonte de
ícones ou CDN externo — só os ícones usados entram no bundle.

- Markup: componente da variante `Outline` (`<ClockOutline />`). O
  `aria-hidden`/`role` vêm do próprio pacote (ele só expõe o SVG quando recebe
  `ariaLabel`). O traço continua vindo do CSS do kit (`fill: none`,
  `stroke: currentColor`, `stroke-width: 2`, pontas/cantos arredondados em
  `.sys-btn-quadrado-rotulo svg`, `.gs-menu-item svg` e `.gs-atalho svg`).
- Quando o CSS da própria tela dimensiona ou colore o ícone, o seletor mira o
  `svg` do componente com `:global(svg)` — `.gs-anexo-selo :global(svg)` —,
  senão o Svelte marca a regra como não usada.
- Tamanho por classe, nunca por `width`/`height` do SVG: **2,1rem** no tile
  (`.sys-btn-quadrado-rotulo svg`), **18px** na sidebar (`.gs-menu-item svg`),
  **1,15rem** nos ícones de área/campo (`.gs-anexo-icone svg`).
- **Equivalente no pacote**: a tabela abaixo nomeia o conceito; o componente é
  a variante `Outline` do mesmo nome quando ela existe. Sem equivalente direto
  no pacote: `network` → `BuildingOutline`, `workflow` → `CodeMergeOutline`,
  `scroll-text` → `FileDocOutline`, `notebook-pen` → `BookOutline`,
  `file-text` → `FileLinesOutline`, `megaphone` → `BullhornOutline`,
  `list-checks`/`clipboard-list` → `ClipboardListOutline`, `layout-template` →
  `RectangleListOutline`, `layout-dashboard` → `GridOutline`, `square-pen` →
  `DrawSquareOutline`, `check` → `CheckOutline`, `plus` → `PlusOutline`,
  `list` → `ListOutline`, `upload` → `UploadOutline`, `pen-tool` →
  `PenNibOutline`, `archive` → `ArchiveOutline`, `key-round` →
  `ApiKeyOutline`, `calendar-days` → `CalendarWeekOutline`, `link-2` →
  `LinkOutline`, `clipboard-check` → `ClipboardCheckOutline`.
- O mesmo botão mantém o ícone em todas as telas. Nos **atalhos por
  modalidade**, a enquete usa `clipboard-list` (Enquete, Análise de
  enquete, Arquivo de enquete e Relatório de enquetes), o informe usa
  `file-text` (Informe, Análise de informe, Arquivo de informe e
  Relatório de informe) e a lista de presença usa `clipboard-check` (Nova
  lista de presença, Análise de lista de presença e Arquivo de lista de
  presença). O ícone do informe é único em `frontend/src/lib/IconeInforme.svelte`,
  usado pelos quatro atalhos: não repetir o componente na tela.

| Ação / tela | Ícone Lucide |
|---|---|
| Novo (seção da sidebar) | `plus` |
| Upload em massa | `upload` |
| Cadastrados | `list` |
| Caixas | `inbox` |
| Gestão | `layout-grid` |
| Novas competências, perfis e funções cognitivas | `badge-check` |
| Novos setores, ocupações e contextos ocupacionais | `network` |
| Programação | `calendar-days` |
| Agenda | `calendar-plus` |
| Modalidade de horário | `clock` |
| Aviso | `megaphone` |
| Modalidade de informe | `file-pen-line` |
| Modalidade de aviso | `layout-template` |
| Modalidade de enquete | `list-ordered` |
| Diário de instrução | `notebook-pen` |
| Metodologia didática | `lightbulb` |
| Designação | `user-graduate` |
| Itens avaliativos | `list-checks` |
| Unidade didática | `book-open` |
| Ementa | `scroll-text` |
| Conteúdo curricular | `list` |
| Gestão de conteúdo | `file-lines` |
| Currículo | `book-marked` |
| Modalidade de curso | `school` |
| Curso | `graduation-cap` |
| Projeto pedagógico de curso | `scroll-text` |
| Vínculo de curso | `link-2` |
| Livro de notas | `square-pen` |
| Em análise (menu) | `clock` |
| Concluída/arquivada (menu) | `check` |

- Os atalhos da **Gestão** têm um ícone próprio cada um:
  `users` (Novos grupos e turmas), `network` (Novos setores, ocupações e contextos ocupacionais), `clipboard-list` (Enquete),
  `file-text` (Informe), `workflow` (Modalidade de fluxo, check-list e legenda), `layers`
  (Novos quadros, especialidades e certificações), `badge-check` (Novas
  competências, perfis e funções cognitivas), `calendar-days`
  (Programação), `megaphone` (Aviso, em
  `lib/IconePublicacao.svelte`), `clipboard-check` (Lista de presença) e
  `notebook-pen` (Diário de instrução — a lista de presença com fatos
  observados por estudante, no fluxo `diario`) e `lightbulb` (Nova metodologia
  didática).
- A **Gestão curricular** tem atalhos com ícone próprio: `book-open`
  (Unidade didática), `book-marked` (Currículo), `school`
  (Modalidade de curso), `graduation-cap` (Curso), `scroll-text`
  (Projeto pedagógico de curso), `link-2` (Vínculo de curso),
  `square-pen` (Livro de notas — lançamento de notas) e
  `file-lines` (Gestão de conteúdo). A tabela acima é a fonte para novos atalhos.
- O ícone nunca é o único nome acessível: mantenha `aria-hidden="true"` e o
  texto visível ou o `aria-label` do botão (§17).

### Caixa de diálogo (`.sys-caixa-dialogo`) — padrão único

Todo `<dialog>` do plugin — confirmação de gravação/exclusão (§8/§9), parecer,
resposta da Caixa, dia da programação, da lista de presença e do diário, evento,
perguntas da modalidade e Análise — monta **as mesmas três
partes, nesta ordem**. A tela escolhe só a largura (`gs-modal-largo`,
`gs-modal-resposta`, `gs-modal-perguntas`, `gs-modal-analise-cheia`) e o
conteúdo:

1. **Cabeçalho** — `.sys-painel-cabecalho` + `.sys-faixa-escura` com o título em
   `h2` (o id apontado pelo `aria-labelledby`) e, quando houver, o subtítulo em
   `p.sys-muted` (período, modalidade, orientação curta). O **Fechar**
   (`.sys-botao .sys-botao-fantasma .sys-botao-sm`) fica absoluto no canto
   superior direito da faixa — a mesma posição do drawer (§12).
2. **Corpo** — `.sys-cartao-corpo .sys-dialogo-corpo`: sem padding próprio (usa o
   do cartão), fonte 0,95rem/1,5 e `display: grid; gap: 0.6rem`. Campos, listas e
   prévias entram nessa grade; a tela não redefine padding, fonte nem gap.
3. **Rodapé** — `.sys-dialogo-rodape` como **último filho do corpo**: botões à
   direita, na ordem **secundário/Cancelar → primário**, com `gap: 0.6rem` e
   `margin-top: 0.25rem`. A ação de fechar nunca é a última.

Nada de `sys-cartao-titulo` no título do diálogo (a faixa já pinta o texto de
branco), de cabeçalho próprio (`.gs-modal-cabecalho`) ou de rodapé próprio por
tela; o erro de formulário continua no `Alerta` **dentro** do diálogo (§7), e
Esc, foco inicial e retorno ao gatilho seguem a §17.

### Seletor de arquivo (`.gs-anexo`) — padrão do plugin

O seletor de anexo é o componente compartilhado
`frontend/src/gestao/SeletorAnexo.svelte`, extraído de **Informe**:
qualquer tela que envie arquivo como **anexo/rascunho** importa esse componente
em vez de usar um `<input type="file">` cru ou o filepicker do Moodle. A única
exceção é o CSV do **Upload em massa** (`input#gs-csv` com `.sys-campo`), que é
importação em lote e não anexo — e que tem bloco próprio, o componente único
`frontend/src/gestao/EntradaCsv.svelte` (rótulo, área de escolha/arraste, prévia
das primeiras linhas e lista de erros), usado pelo Upload em massa das etapas e
pelo upload das relações dos itens avaliativos. Tela nova de importação em lote
importa esse componente em vez de recopiar o bloco.

- O `input` nativo continua no DOM, acessível pelo teclado, mas fica
  visualmente escondido e ainda focável (`.gs-anexo-campo`: 1px, `clip`,
  `border: 0`), com `aria-labelledby` para o rótulo e `aria-describedby` para a
  dica de formatos.
- Quem desenha a área é `<label class="gs-anexo-area" for="...">`, com três
  partes: `.gs-anexo-icone` (SVG de upload de 18px, traço do kit),
  `.gs-anexo-texto` (`strong.gs-anexo-nome` com o nome do arquivo e a dica de
  formatos/tamanho em `.sys-muted`) e o botão visual
  `.sys-botao sys-botao-contorno sys-botao-sm gs-anexo-botao` (“Escolher”, depois
  “Trocar”).
- A área usa borda tracejada (`--color-base-300`), fundo `--sys-superficie` e
  raio `--sys-raio`; o hover escurece a borda e o `:focus-visible` do input
  nativo desenha o anel no label (irmão adjacente).
- Estado vazio: nome “Selecionar arquivo” e a dica com os formatos aceitos e o
  limite de tamanho. Com arquivo enviado: `p.gs-arquivo-ok` com a etiqueta
  `sys-etiqueta sys-etiqueta-sucesso` “Anexado”, nome + tamanho e o botão
  fantasma `Remover`;
  durante o envio, `p.sys-muted` com `role="status"` e `aria-busy="true"`
  (“Enviando o anexo…”).
- O submit fica `disabled` enquanto o upload corre; **Remover** limpa o estado
  e o `value` do input nativo, para o mesmo arquivo poder ser escolhido de novo.
- **Arrastar e soltar**: todo ponto de upload aceita o arquivo solto, além da
  escolha pelo input nativo — a área `.gs-anexo-area` (a mesma do clique) recebe
  `dragover`/`dragleave`/`drop` e o CSV do **Upload em massa** tem área de
  soltura própria (`.gs-upload-area`, `role="group"`), com realce enquanto o
  arquivo é arrastado. Arquivo solto passa pela **mesma rotina** do escolhido
  (`processarArquivo`/`receberArquivo`): validação, envio e estado não mudam. O
  `value` do input nativo é sempre zerado ao receber o arquivo, para o mesmo
  arquivo poder ser escolhido (ou solto) de novo;
  `dragleave` só encerra o realce quando o ponteiro sai da área, não ao passar
  pelos filhos, e soltar algo que não é arquivo (texto, link) é ignorado, sem
  apagar o anexo já enviado.
- A validação de extensão e tamanho acontece no componente, com a mensagem no
  `Alerta` (`tom="erro"`, `papel="alert"`), e é revalidada pelo servidor.
- Transporte: `FormData` com `sesskey` + `arquivo` para
  `<seção>/ajax/upload.php` (`multipart/form-data`), resposta
  `{ok, draftitemid}`; o `draftitemid` segue na gravação e o rascunho só é
  movido para a área definitiva quando o registro salva. Sem `draftitemid` o
  registro grava sem anexo.
- Uso em nova tela: importar `SeletorAnexo`, passar `config`, `rotulo`,
  `dica`, `extensoes` e `tamanhoMaximo` conforme o arquivo aceito, e ligar
  `bind:draftitemid` (vai na gravação) e `bind:enviando` (desabilita o envio
  enquanto o upload corre). Erros de validação/upload chegam por `aoErro` e
  devem ir para o `Alerta` do formulário; `aoEscolher` limpa o aviso
  anterior assim que um arquivo é escolhido. Para limpar depois de salvar,
  guarde o componente com `bind:this` e chame `limpar()`.
- Não criar outro seletor, outro ícone nem trocar o botão da direita por
  `sys-botao-primario`; não copiar as regras `.gs-anexo*` para a tela. Ajuste o
  componente se o novo caso precisar de algo diferente.

### Cabeçalho de tela (`.sys-page-heading`)

O markup é sempre gerado por `page::heading($section)`, impresso logo depois de
`$OUTPUT->header()`:

```html
<header class="sys-page-heading sys-faixa-escura">
    <h1>Caixas</h1>                               <!-- seção -->
</header>
```

- O bloco é uma **coluna** (`display: flex; flex-direction: column;
  align-items: flex-start; gap: .25rem`) com **somente o título**. O parágrafo
  de apoio (`.sys-muted`) saiu de **todos** os cabeçalhos — página, drawers,
  modais e painéis do Relatório: `.sys-faixa-escura > p { display: none; }`
  garante o padrão nas faixas montadas pelos componentes. Não acrescentar
  parágrafo de descrição de volta.
- **A faixa visual vem de `.sys-faixa-escura`**: fundo `--sys-dark`, barra
  inferior de 4px em `--sys-acento`, `padding: 0.7rem 1.5rem` (faixa mais
  baixa, sem folga vertical sobrando), raio
  `--sys-raio-card`, texto branco e `--sys-sombra-card`. `.sys-page-heading`
  cuida só do layout/margem; `.sys-painel-cabecalho` é o contexto de
  posicionamento do botão Fechar, com a faixa escura ocupando a largura toda.
  Não repetir cor/barra/padding nessas classes nem criar outra faixa escura.
- **Sem parágrafo de área:** o antigo `p.sys-eyebrow` com o nome do plugin
  ("Gestão acadêmica") foi removido da UI (cabeçalho e cartões). Não recriar
  esse rótulo acima do título; o menu principal já identifica o plugin.
- No cabeçalho de tela, nunca usar `flex` em linha nem
  `justify-content: space-between` para reposicionar esses elementos; a pílula
  do usuário, quando houver, fica à direita do bloco (`align-self: flex-end`).
- Aparência: faixa azul-marinho (`--sys-dark`), barra azul-clara de 4px embaixo
  (`--sys-acento`), `padding: 0.7rem 1.5rem`, `margin: 0 0 1rem`, cantos
  `--sys-raio-card` e sombra `--sys-sombra-card`. Sobre a faixa, `h1` e
  `.sys-muted`/`.sys-cartao-texto` ficam brancos; em `max-width: 600px` o
  padding cai para `0.65rem 1rem` e o `h1` para `1.45rem`.
- **Título do Moodle:** a faixa do kit substitui o título padrão. Esconda
  apenas `#page-header h1` e `#page-header h2` (via `styles/page.css`,
  carregado por `page::set_up()`), sempre escopado por
  `body[id^="page-local-gestaoacademica"]`. Nunca remover o `#page-header`
  inteiro nem o `page::heading()`: a faixa é o cabeçalho da tela.
- Não usar `all: unset` nem regras que dependam da ordem de carregamento: o CSS
  roda dentro do Moodle junto de Bootstrap/Boost.
- Respeitar `prefers-reduced-motion` (as animações já o fazem; manter em novas).
- CSS do componente só para o que é local; o que se repete vira classe `sys-*`
  e/ou variável CSS em `styles/theme.css`.

### Gráficos (Apache ECharts)

Todo gráfico do plugin usa o **[Apache ECharts](https://echarts.apache.org)**
(`echarts`, a segunda dependência de UI além do kit), nunca SVG montado à mão.

- Componentes em `frontend/src/lib/graficos/`: `EChart.svelte` é o **casco
  único** (inicializa no canvas, acompanha o tamanho do container pelo
  `ResizeObserver`, repassa o clique e descarta o gráfico ao desmontar). As
  telas montam a `option` e usam o casco; não inicializar `echarts.init()`
  dentro de tela nem espalhar configuração do ECharts pelos componentes.
- Adaptadores com a API do kit: `BarChart` (`barras`, `sufixo`, `onselect`),
  `PieChart` (donut, `fatias`, `centroTitulo`/`centroSubtitulo`), `RadarChart`
  (`series`, `onselect`) e `LineChart` (`series`, séries por dia com eixo de
  tempo). O clique continua emitindo o item (`Fatia`/`Barra`/`SerieRadar`), que
  alimenta o `DetalheGrafico`.
- **Cores só pelos tokens do tema**: `lib/graficos/tema.ts` lê `--sys-*` e
  `--color-*` e resolve `var()`/`color-mix()` em RGB para o canvas (que não
  entende funções CSS). Use `tema()`, `paletaSeries()`, `resolverCor()`,
  `misturar()`, `comAlfa()` e a `PALETA_GRAFICO` (donut e barras dos relatórios,
  na mesma ordem em todas as telas) — nunca hex solto no componente.
- O bundle só traz os módulos registrados em `EChart.svelte` (`echarts/core` +
  gráficos, componentes e `CanvasRenderer`); importar `echarts` inteiro não é
  permitido. O build continua sendo um `--mode` por vez (§2).

## 7. Toast (aviso efêmero obrigatório)

- Componente único: `frontend/src/lib/ToastStack.svelte` (não
  duplicar em outra seção). `div.sys-avisos` fixo no canto inferior direito —
  o posicionamento e o `z-index` ficam no tema, não na tela — e, por aviso, um
  `Alerta` do kit (`tom="sucesso"`/`"erro"`), que some sozinho e fecha no
  botão de dispensar.
- A tela guarda a referência do `ToastStack` (`bind:this={toasts}`) e chama
  `toasts?.mostrar('success' | 'error', texto)` a cada ação; não há variáveis
  `notice`/`error`. A mesma mensagem pode ser emitida de novo sem limpeza
  prévia.
- Duração padrão: **8s** (`DURACAO_TOAST_MS`) — não alterar por tela.
- Toast tem `role="status"`/`aria-live="polite"`; não criar toasts paralelos.
- **O toast fica na frente de tudo:** `.sys-avisos` tem `z-index: 1100`, acima do
  fundo do drawer (`1040`), do drawer esquerdo (`1050`) e do detalhe/resposta
  (`1070`). Montar o `ToastStack` no **root do app** (fora de `.gs-app`,
  drawers, cartões e diálogos) e nunca dentro de um ancestral com `transform`,
  `filter`, `opacity` ou `z-index`: isso cria um contexto de empilhamento e
  prende o `position: fixed` atrás das camadas. Não baixar o `z-index` nem
  deixar o toast dentro da tela que o dispara.
- **Exceção:** erro de formulário dentro de `<dialog>` **não** vai para o toast.
  O `<dialog>` modal usa a *top layer* do navegador, que pinta acima de
  qualquer `z-index`: manter o `Alerta` (`tom="erro"`, `papel="alert"`)
  dentro do próprio diálogo.
- Tipos (`tom` do `Alerta`): `sucesso`, `erro`, `aviso` e `info`.
- A seção Caixas reutiliza o mesmo `ToastStack` (importado de
  `gestao/`) para sucesso e erro de ação; o erro de formulário dentro do
  painel de resposta continua um `Alerta` inline com `papel="alert"`.

## 8. Caixa de alerta customizada (proibido `window.confirm`)

- **Confirmação de ação** (destrutiva, saída com pendências, etc.): diálogo
  compartilhado `frontend/src/lib/DialogoConfirmacao.svelte` —
  `<dialog>` nativo com `showModal()`, Esc cancela, Enter confirma e clique no
  fundo cancela. Props: `aberto`, `titulo`, `mensagem`, `textoConfirmar`,
  `detalhe` (snippet opcional entre a mensagem e os botões, usado pela modalidade
  de fluxo para mostrar o código), `aoConfirmar` e `aoCancelar`; o botão de confirmar é sempre
  `perigo` (não há prop de variante). O componente só apresenta; a
  decisão fica no App via `aoConfirmar`/`aoCancelar`.
- **Caixas de alerta informativas** dentro da página: `Alerta` de
  `frontend/src/lib/ui/Alerta.svelte` com o `tom` da severidade — `erro`,
  `sucesso`, `aviso` e `info` — escolhida pelo conteúdo, nunca pelo gosto. Par `aria` correto:
  mensagens de sistema com `role="status"` ou `role="alert"`.
- Diálogo de confirmação genérica sempre usa o componente compartilhado
  (`<dialog>` nativo + botões `.sys-botao` do kit).

## 9. Confirmação (assinatura) sem senha

**Implementado.** Toda ação que grava pede confirmação antes de chamar a API —
**sem senha**, sem `assinatura.php` e sem segunda autenticação:

- **Componente único**: `DialogoConfirmacao.svelte` (`<dialog>` nativo, §8).
  Nunca usar `window.confirm`/`window.alert` nem criar modal próprio.
- **Onde confirmar**: toda tela que grava — formulário de cadastro, upload em
  massa, resposta de enquete, parecer, conclusão de etapa, arquivamento e
  exclusão em qualquer lista de Cadastrados. Quem importa o componente é a
  busca por `DialogoConfirmacao` em `frontend/src`; tela nova que grave entra
  nessa lista, sem enumeração fixa aqui.
- **Fluxo**: o `onsubmit` do formulário (ou o clique do botão) abre o diálogo;
  a chamada assíncrona só acontece em `aoConfirmar`. Cancelar não grava nada.
- **Quem assina**: o usuário logado (`$USER->id`). A identificação vem da
  sessão do Moodle, não de senha digitada; a prova da gravação é o registro de
  auditoria da §10, com usuário, ação, horário e HMAC-SHA-256.
- **Não fazer**: voltar a pedir senha, exibir campo de senha, criar tabela de
  assinaturas ou exigir reautenticação para salvar.

## 10. Auditoria (HMAC encadeado e checkpoint externo)

**Implementado.** Toda gravação disparada pela API entra em
`local_gestaoacademica_auditoria` (`classes/local/auditoria.php`):

- **Campos**: `id`, `action` (64), `entity` (32), `itemid`, `description`
  (texto legível), `dados` (JSON canônico do payload), `userid`,
  `timecreated`, `versao`, `hash` (64) e `hashanterior` (64). Índices por
  `entity,itemid`, `userid` e `timecreated`.
- **Cadeia**: os campos entram no hash separados por `|`, sem espaços, com
  `dados` em JSON canônico (chaves ordenadas por `ksort` recursivo, listas
  numéricas preservadas, `JSON_UNESCAPED_UNICODE`). A primeira linha usa 64
  zeros como `hashanterior` e cada linha aponta para o `hash` da anterior
  (`id DESC`). A coluna **`versao`** diz qual formato foi usado e o validador
  recalcula cada linha pelo formato dela (GA-09):
  - **1** — `sha256(hashanterior|userid|action|entity|itemid|timecreated|dados)`,
    das linhas anteriores à coluna. **Não** são recalculadas: refazer o hash
    apagaria a prova de que a `description` ficava de fora;
  - **2** — o mesmo com `description` depois de `timecreated` (formato das
    linhas novas);
  - **3** — HMAC legado sobre o texto da versão 2, sem autenticar a versão;
  - **4** — HMAC-SHA-256 de um envelope JSON canônico com a versão e todos os
    campos autenticados. É o único formato aceito para novas gravações e exige
    chave externa de 256 bits.
- **Validador**: `auditoria::validar()` percorre a cadeia por `id ASC`, em lotes,
  confere o elo (`hashanterior` = hash gravado da linha anterior) e recalcula o
  hash de cada linha pela `versao`, devolvendo `ok`, `total`, `quebras` (até 200)
  e `truncado`. O CLI `php local/gestaoacademica/cli/auditoria_validar.php`
  (`--json`) imprime o resultado e sai com código 1 quando há quebra; a linha de
  versões HMAC sem a chave no `config.php` aparecem como `semchave` (o elo continua
  conferido).
- **Atomicidade da API**: o roteador abre uma transação delegada antes de
  despachar uma ação. `resposta::enviar()` confirma apenas respostas de sucesso e
  reverte respostas de erro; as gravações dos serviços e as chamadas de auditoria
  feitas no handler ficam no mesmo commit. Transações delegadas dos serviços
  permanecem aninhadas nessa transação externa. Escritas feitas fora da API devem
  gravar a auditoria por callback dentro da transação local.
- **Chave HMAC e destino externo**: a chave de 256 bits vem de
  `$CFG->local_gestaoacademica_auditoria_secret` no `config.php` (quando
  definida) ou, senão, de `auditoria_secret` em `config_plugins`, gerada na
  primeira gravação sob lock e reutilizada sempre; sem chave e **com** histórico
  HMAC a gravação falha (`erro_auditoria_chave_ausente`), porque chave nova não
  valida o que já foi gravado. Não há fallback para SHA-256 sem segredo. O
  destino HTTPS append-only usa
  `$CFG->local_gestaoacademica_auditoria_endpoint` e
  `$CFG->local_gestaoacademica_auditoria_token`. A tarefa
  `auditoria_publicar` publica e reconcilia checkpoints a cada 15 minutos. O
  corte legado externo usa `$CFG->local_gestaoacademica_auditoria_legado_ate_id`;
  em uma cadeia limpa, mantenha-o em `0`. O contrato, a geração da chave e o
  destino estão em **`auditoria.md`**. Guarde o token fora do banco e inclua-o
  no backup protegido do site; a chave persistida está no banco (e no backup
  dele), e a do `config.php` não.
- **Aviso na Gestão e tarefa agendada**: a tarefa
  `\local_gestaoacademica\task\auditoria_validar` (`db/tasks.php`, diária às
  03:20) roda `auditoria::validar()`, grava o resumo em
  `auditoria::CONFIG_VALIDACAO` por `registrar_resultado()` e **falha** quando há
  quebra, para o painel de tarefas agendadas avisar o administrador. `gestao.php`
  passa `auditoria::ultima_validacao()` a quem tem `manage` e o App mostra um
  `Alerta` de erro acima dos atalhos — a página **não** varre a trilha (a
  varredura custa ler a tabela inteira e não pode acontecer a cada requisição).
  Sem resultado gravado, nenhum aviso aparece. As quebras só com motivo
  `semchave` mudam o texto (chave do HMAC ausente do `config.php`), porque não
  são adulteração. O CLI continua existindo para a conferência manual e também
  grava o resultado.
- **Onde registrar**: somente em `ajax/api.php`, através de
  `gestaoacademica_api_auditar($action, $entity, $itemid, $description, $dados)`,
  **depois** da mutação e **antes** de responder. Toda escrita e toda conclusão
  de etapa audita; a lista exata são as chamadas a
  `gestaoacademica_api_auditar()` no próprio arquivo (uma por operação, mais
  `caixa_responder`), não uma enumeração neste documento. Não duplicar o
  registro dentro dos serviços (`gestor`, `estrutura`, `enquetes`, `caixas`).
- **Entidade única por tabela**: a trilha grava o nome da tabela lógica
  (`fluxo_tipo` na modalidade de fluxo — a mesma entidade para os tipos de enquete,
  informe, aviso, lista de presença e diário, com o id separando os
  registros —, `enquete_modalidade`, `informe_modalidade`, `legenda`,
  `horario_modalidade`, `publicacao_modalidade`, `publicacao`,
  `lista_presenca`,
  `estrutura_vinculo`, `curriculo_vinculo`), não o nome curto do serviço.
  `tipo`, `modalidade` e `vinculo` existem em várias tabelas e `listar()` filtra só
  por `entity` + `itemid`: com o nome curto o histórico de um cadastro mostrava
  linhas de outro. O mapa é `auditoria::entidade($dominio, $entidade)` no
  backend e `entidadeDaTrilha()` no `DetalhesDrawer` — os dois mudam juntos.
  Registros anteriores mantêm o nome curto: reescrever `entity` quebraria a
  cadeia autenticada, que inclui o campo no hash.
- **Um registro por ação do usuário**: importação de CSV gera uma linha (com
  total importado e total de erros), não uma por linha do arquivo. **Exceção:**
  as entidades de `csv::AUDITORIA_POR_REGISTRO` (hoje o `informe`) gravam **uma
  linha por registro criado** (ação `importar`, entidade e id do registro), para
  o histórico de cada informe mostrar a criação pela importação. Resposta de
  enquete grava a contagem de respostas, **nunca** o conteúdo respondido.
- **Transação e lock**: `auditoria::registrar()` **entra na transação aberta**
  do chamador; sem transação em curso ele abre a delegada, lê o último hash,
  grava e confirma. Falha faz `rollback` (quando a transação é dele) e propaga o
  erro: a gravação auditada não pode ficar sem trilha. A escrita é serializada
  por um lock do Moodle
  (`lock_config::get_lock_factory('local_gestaoacademica')`, recurso
  `auditoria`) em volta da leitura do elo + gravação: sem ele, duas requisições
  simultâneas leem o mesmo `hashanterior` e a cadeia se ramifica. Quando a
  trilha entra na transação do chamador, o lock é mantido **até o fim da
  requisição** (`register_shutdown_function`), porque o commit acontece depois:
  liberar antes deixaria outra requisição ler um elo que ainda não existe. A
  espera é de 10s; sem o lock o registro falha com `erro_auditoria_ocupada`
  (melhor recusar a gravação do que gravar sem trilha íntegra).
- **Atomicidade com a gravação (GA-09)**: o serviço que já está numa transação
  pode chamar a trilha antes do commit. Hoje os quatro caminhos que a revisão
  apontou (e os equivalentes) usam o callback `$auditar`, gravado **dentro** da
  transação, logo antes de `allow_commit()`: `programacao::salvar_programacao()`
  (dias e eventos), `salvar_agenda()` (agenda + programação que nasce com ela),
  `salvar_modalidade()` e `excluir()` (as três etapas) e
  `unidade_arquivo::importar()`/`importar_rascunho()` (importação do ODT). Se a
  auditoria falhar, nada é confirmado e o usuário pode tentar de novo — a
  gravação não fica sem trilha. Fora desses caminhos, o serviço confirma a
  gravação e `gestaoacademica_api_auditar()` registra logo depois; a falha ali
  devolve erro e deixa a alteração sem trilha, por isso o callback é o padrão a
  seguir em serviço novo que abra transação própria.
- **Leitura**: `auditoria::listar($entity, $itemid, $limite = 20)` devolve
  `action`, `description`, `timecreated`, `hash`, `hashanterior` e o nome do
  usuário (`fullname()`; usuário removido vira a string
  `usuario_removido`). Exposta pela ação `auditoria_listar` (capability
  `local/gestaoacademica:view`) e mostrada no drawer de detalhes.
- **Privacidade (§16)**: guardar apenas `userid` e ids; não copiar nome,
  e-mail ou outros dados pessoais para a trilha.
- **Proibido**: criar outra tabela `*_log`, registrar leitura, ou gravar a
  trilha fora de `ajax/api.php` sem decisão explícita.

## 11. Caixas (`caixas.php`)

**Implementado.** A seção tem caixa de entrada e saída por usuário e o fluxo de
resposta e de trabalho por tarefas:

- **Alertas**: o card **Alertas** (vindo do Dashboard, `caixas/AlertasPainel.svelte`)
  fica **ao lado do card Avisos**, na mesma linha (`.gs-topo-cards`, duas colunas
  iguais; sem Alertas o Avisos ocupa a linha e até 900px os dois empilham), e só aparece para quem a leitura do
  `dashboard_resumo` libera (`config.podeAlertas`, `view` ou a matriz). Ele mostra
  os indicadores agregados do painel e a lista **Frequência por unidade
  didática**: discente, unidade, presenças/total, percentual e a referência do
  projeto pedagógico (§16, `dashboard::alertas_frequencia()`).
- **Unidades didáticas perto do fim** (versão `2026111859`): o card **Alertas** traz
  ainda a lista das unidades didáticas que estão no **quinto, quarto, terceiro,
  segundo ou último evento** da programação — por unidade e curso acadêmico, os eventos
  que ainda não terminaram (o em andamento conta), com a reprogramação da lista de
  presença valendo para a unidade reprogramada (`servicos/alertas_unidades.php`,
  `LIMITE` = 5; ação `alertas_unidades_listar`, `null` no mapa, leitura sem auditoria).
  Recebem o alerta o **Gestor**, o **Gestor acadêmico**, o **Pedagogo**, o
  **Psicopedagogo** e o **Técnico acadêmico** (todas as unidades) e o **Docente** (só as
  unidades da designação em vigor) — `config.podeAlertasUnidades`
  (`alertas_unidades::pode_ver()`); para eles o card aparece mesmo sem `podeAlertas`
  quando há unidade no alerta. Só o card: não há notificação do Moodle.
- **Unidades didáticas encerradas** (versão `2026111860`): no mesmo card, para os
  mesmos perfis e com o mesmo recorte do docente, a lista das unidades sem evento
  restante cujo **último encontro foi num dia anterior ao atual** (fuso do site; a
  unidade que terminou hoje só entra amanhã), das encerradas nos últimos
  `alertas_unidades::JANELA_ENCERRADAS` (30) dias, mais recentes primeiro, com o curso
  e o último evento. `alertas_unidades::resumo()` devolve `proximas` e `encerradas`, e
  `alertas_unidades_listar` responde `unidades` (perto do fim) e `encerradas`.
- **Por agenda** (versão `2026111862`): os dois alertas são calculados por **unidade
  didática em cada agenda** (turma/subturma com calendário próprio), e cada linha mostra a
  agenda. Somar as agendas do mesmo curso escondia o fim da unidade numa subturma enquanto
  a outra ainda tinha encontro. No **dia do último encontro** o "Último evento" fica no card
  até o fim do dia, mesmo depois de o encontro terminar (`realizado`, "último encontro
  realizado hoje"); no dia seguinte a unidade passa a "encerrada".
- **Avisos e Alertas**: o card **Avisos** é um acordeão (`details`/`summary`,
  fechado por padrão) e o card **Alertas** do Dashboard, exibido na Caixa para
  quem tem `podeAlertas`, segue o mesmo desenho (`AlertasPainel.svelte`, com o
  número de alertas no resumo). O card **Avisos** é o primeiro elemento do app, logo abaixo do
  cabeçalho da página (antes das duas caixas), com um filtro por **modalidade de
  aviso**. Lista os avisos com `arquivadaem > 0`, da mais recente para
  a mais antiga, com o **Título do aviso** (o código) como título, o **texto renderizado** e
  a data (`Publicado em`) — tipo e modalidade não aparecem —, **paginadas de 5 em 5**
  com a barra Anterior/Próxima (a página atual vai no estado; filtrar por modalidade
  volta à primeira página, e a carga traz as 30 avisos mais recentes). O post é
  entregue pela própria `_caixa` (`caixa = boletim`, `origem = publicacao`,
  `origemid = post`) a **todos os usuários** no arquivamento, e não há segunda
  caixa. `boletim_listar` é leitura para qualquer usuário logado, como a Caixa
  (§14); aviso em fluxo **não** aparece nos Avisos.
  O card tem **Exportar CSV** (`BotaoExportar` do §16, com `acao="boletim_exportar"`
  e sem entidade): sai **todas** os avisos do boletim do usuário — sem seguir
  o filtro de modalidade nem a página —, no mesmo formato CSV das etapas
  (`codigo;modalidade;tipo;publicadoem;texto`, com BOM), pela série de `csv::montar()`
  em `publicacoes::boletim_csv()`. A autorização é a mesma da lista (as linhas da
  caixa dele) e a leitura não é auditada (§10).
- **Fila do tipo**: `local_gestaoacademica_enquete_tarefa` guarda, por tipo, a
  ordem, o tipo (`analise`/`arquivamento`) e o `userid` responsável de cada
  tarefa. `tarefas::normalizar()` exige **1+ análises**, **exatamente 1
  arquivamento** e o arquivamento **sempre por último**
  (`erro_tarefa_arquivamento_obrigatorio`); a tela bloqueia adicionar tarefas
  depois do arquivamento e `salvar_tipo()` recusa a fila inválida. Tipo sem fila
  não encaminha (`erro_tipo_sem_tarefas`).
- **Snapshot**: `enquetes::salvar_enquete()` copia a fila do tipo para
  `local_gestaoacademica_enquete_etapa` na mesma transação da entrega. Editar o
  tipo depois **não** muda as enquetes já encaminhadas. Cada etapa nasce
  `pendente`, com `ordem`, `tipo`, `userid`, `timeconcluida` e `situacao`.
- **Destinatários**: a enquete escolhe **subturmas** e a tela mostra os
  usuários de cada uma; o encaminhamento pode **retirar** quem veio da subturma
  e **acrescentar** outras pessoas. O resultado é a lista final de `userids` do
  snapshot (colunas `subturmaids` e `userids`), e o backend reaplica a mesma
  regra. As coortes da subturma não entram na entrega (§16, `cohortids` é só
  snapshot exibido).
- **Entrega**: ao salvar/encaminhar uma enquete, `caixas::entregar_aos_usuarios()`
  grava uma linha em `local_gestaoacademica_caixa` por usuário do snapshot
  `userids`, sempre em `entrada`, e registra o movimento.
  Reencaminhar não duplica caixa.
- **Quem entra na subturma depois**: como a resposta revalida a participação
  atual, `gestor::salvar()` compara o `userids` anterior com o novo e chama
  `caixas::entregar_novos_membros()` na mesma transação da gravação da subturma,
  entregando as enquetes **ainda respondíveis** (não arquivadas e com `datafim`
  no futuro) aos membros novos. Quem já tem qualquer linha na caixa daquela
  enquete — por exemplo, já respondeu e voltou à subturma — não recebe outra, e
  enquete encerrada ou arquivada não é entregue.
- **Quem sai da subturma antes de responder**: a mesma comparação chama
  `caixas::retirar_removidos()`, que apaga a linha de entrada daquele usuário
  nas enquetes que citam a subturma. Ficam as linhas de quem ainda é
  destinatário por **outra** subturma da mesma enquete, a de quem já respondeu
  (a linha virou saída), a de quem foi acrescentado à mão e a de quem é o
  responsável pela etapa atual — a entrada da análise é trabalho, não convite.
  A retirada não grava movimentação: o que mudou foi a subturma, e a gravação
  dela já entra na trilha de auditoria (§10).
- **Fluxo**: responder move a caixa do respondente para `saida` e entrega a
  enquete à entrada do responsável pela **etapa atual** (a pendente de menor
  `ordem`). `etapa_concluir` exige que o usuário seja o responsável pela etapa
  atual, marca a etapa como `concluida` e entrega a próxima; a última etapa
  encerra o fluxo gravando `arquivadaem`/`arquivadapor`. O parecer é **opcional**:
  a análise pode ser concluída sem nenhum parecer gravado (quando existe, o texto
  da etapa entra no histórico); o arquivamento não tem parecer. A caixa de quem
  concluiu vira
  `arquivamento` (histórico) e some da entrada.
- **Parecer por tarefa**: `local_gestaoacademica_parecer.etapaid` entra na
  chave única (`enqueteid`, `userid`, `etapaid`), então o mesmo responsável
  pode assinar duas análises da mesma enquete sem sobrescrever a primeira.
- **Leitura**: `caixa_listar` devolve a entrada ou a saída do usuário da
  sessão; `caixa_obter` devolve a enquete + as perguntas da modalidade somente se
  existir a linha de caixa daquele usuário — o id do cliente sozinho não
  autoriza. `caixa_historico` aceita `vertudo` (`capabilities::can_manage()`,
  §15): a gestão abre o histórico e o mapa do fluxo de **qualquer** registro,
  mesmo sem caixa ou etapa nele, e vê a trilha de movimentos da enquete inteira. Cada item traz `situacao` (`aguardando`/`aberta`/`encerrada`),
  `disponivel`, `respondida`, `concluida`, `paraAnalisar` e `arquivamento`, e a
  UI desabilita o **Responder** fora da janela. **Responder vem antes do
  trabalho**: `disponivel` é entrada + janela aberta + destinatário do snapshot
  `userids` + sem resposta do próprio usuário, **sem** olhar `paraAnalisar`/
  `paraArquivar` — quem é destinatário e ainda não respondeu vê o **Responder**
  (e o filtro de status o conta como “aberta”/“aguardando”) mesmo quando a
  etapa atual de análise/arquivamento também é dele; o selo **Aguardando
  análise** só aparece depois da resposta dele. Cada cartão tem um filtro de
  status próprio (todos, para responder, aguardando abertura, encerrada; na
  saída, em análise/em arquivamento), aplicado sobre os itens daquela caixa. Na
  **saída** entram tanto o que
  o usuário respondeu (`saida`) quanto o trabalho que concluiu (`arquivamento`),
  agrupados em uma linha por enquete.
- **Selo e filtro andam juntos**: cada opção do filtro de status casa com o selo
  que a própria linha desenha — `statusEntrada()` na entrada (responder → 
  `situacao`; `arquivamento` → “Para arquivo”; `paraAnalisar` → “Aguardando
  análise”) e `correspondeStatus()` na saída. Os selos da saída são
  **cumulativos** (Respondida, Tarefa concluída, Analisada/Em análise,
  Arquivada/Para arquivo), então o filtro também é: **Analisada** inclui as já
  arquivadas e **Em análise** é só o fluxo sem todas as análises concluídas.
  Quem acumula análise e arquivamento na mesma enquete percorre a ordem
  `Responder` → `Aguardando análise`/**Analisar** → `Para arquivo`/**Arquivar**
  (item único na entrada, movido para a saída quando conclui) e vê na saída os
  selos do que já fez, sem perder a linha ao concluir a segunda tarefa.
- **Acompanhamento do envio**: quem encaminhou (o criador, `_enquete.usermodified`)
  acompanha o próprio registro por um card de acompanhamento que fica **sempre
  na saída** — do encaminhamento ao arquivamento, sem esperar o fluxo encerrar
  (a entrada não mostra mais esse card e o filtro Acompanhamento existe só na
  saída). Sem Responder, Analisar ou Arquivar: só os selos do fluxo
  (Acompanhamento, Em análise/Analisada, Para arquivo/Arquivada) e o
  **Detalhes**. Arquivado o registro, o selo **Acompanhamento** vira
  **Finalizada** (verde), no card de acompanhamento e no selo `acompanhando`,
  em todas as modalidades; o card continua na saída. **Exceção do formulário
  dentro do fluxo** (`informe` com `semfluxo = 0`): enquanto houver etapa de análise
  pendente o card de acompanhamento fica na **entrada** de quem encaminhou
  (`caixas::sql_formulario_em_analise_do_criador()`, a mesma condição que o tira da
  saída) e só vai para a saída depois de analisado; na entrada a linha tem o botão
  **Verificar** (o selo Formulário é só texto), que abre o modal com o título
  Verificar (`rotuloVerFormulario()`), onde ele marca a própria coluna da check-list e
  acrescenta uma informação para reenviar ao analista. A **tarefa na entrada não o suprime**: quem encaminhou e também é
  o responsável pela primeira tarefa (é o caso do docente que abre a própria
  lista de presença e vê o **Registrar ciência**) continua com o card de
  acompanhamento na saída, onde o card da tarefa não aparece. Só o que já está na
  **própria saída** substitui o acompanhamento — a resposta do usuário e a tarefa
  que ele concluiu (`saida`/`arquivamento`), que são a mesma linha com outro
  estado. Nesse caso o card da saída — o que também mostra Respondida/Tarefa
  concluída — recebe o selo **Acompanhamento** (`acompanhando`), então o
  acompanhamento aparece **sempre** na saída, sem um segundo card do mesmo
  registro (vale para enquete, informe, aviso, lista de presença e diário de
  instrução, que é o mesmo serviço). `caixa_listar` monta esses itens sem gravar linha na `_caixa`
  (nenhuma entrega nova) e `caixa_historico` libera a leitura do histórico para
  o criador, com os nomes visíveis.
- **Resposta**: `caixa_responder` exige `entrada`, recusa quem já respondeu
  (`erro_enquete_ja_respondida`), valida a janela `datainicio`/`datafim`
  (`erro_enquete_nao_aberta` antes, `erro_enquete_fechada` depois) e valida cada
  resposta contra a modalidade (texto não vazio, numérica, alternativa existente).
- **Rótulo não conta como pergunta**: o tipo `rotulo` é texto de apoio — aparece
  para o respondente, não pede resposta e fica fora da lista de respostas e dos
  gráficos (o backend já o ignora em `relatorios::respostas`, `relatorios::detalhar`
  e `resumo_enquetes`). As quantidades e a numeração das perguntas nas telas saem
  dos helpers `contarPerguntas()` e `numerosDasPerguntas()` de
  `frontend/src/lib/enquetes.ts`; tela nova que conte ou numere perguntas de
  modalidade usa o helper, não `perguntas.length`.
- **Enquete anônima nas telas de análise**: a resposta é gravada com
  `userid = 0` e `relatorios::respostas()` devolve `usuario` vazio. A Análise e
  o drawer **Detalhes** (Análise e Caixa) **mostram as respostas**, em
  accordions, com o cabeçalho **Respondente anônimo** — não esconder a lista
  inteira por a enquete ser anônima. `caixas::analise_resultado()` devolve as
  respostas da anônima como as das demais.
- **Lista da caixa**: a linha mostra o **Título** do registro e o selo da modalidade —
  no **informe**, o Título (`Informe_…`, editável na confirmação de gravação; a modalidade
  fica no drawer Detalhes); na **lista de presença**, o Título (`Lista_de_presença_` + 4
  números) e o selo; na **aviso**, o Título (`Aviso_`), com a descrição quando
  houver; na **enquete**, o Título (`Enquete_`) e o selo **Enquete** (o período de resposta
  fica no modal de resposta e no histórico). O botão **Detalhes** (histórico do fluxo) da **linha da Caixa** aparece para
  **todos os perfis** (só a matriz de Autorizações, chave `cx_detalhes`, o esconde):
  `caixa_historico` autoriza pela linha da caixa, pela etapa, por quem encaminhou ou
  acompanha, e tira os nomes de quem só respondeu; a trilha de auditoria pede `view`
  e, sem ela, a seção fica oculta. Nos apps de **Arquivo** montados dentro da Caixa e
  do Relatório o Detalhes continua da gestão (`podeGerir` na configuração embutida).
- **Caixas extras**: entrada e saída são **cartões em acordeão**
  (`details.gs-coluna-acordeao`, abertos). O estado é uma lista de caixas
  (`paineis: PainelCaixa[]`): cada uma é de entrada ou de saída, com filtros de
  tipo e de status e página próprios. As entradas ficam empilhadas na coluna da
  esquerda e as saídas na da direita; cada coluna termina em **Adicionar caixa**
  (o card nasce mostrando a caixa da coluna), e a partir da segunda caixa do mesmo
  tipo o corpo ganha **Remover** no topo (botão dentro do `<summary>` não é
  permitido; fica sempre ao menos uma de cada). A caixa extra é **só uma vista**:
  todas leem a mesma lista do servidor (`itensPorCaixa`), então adicionar ou
  remover não grava nem audita. **Cada card escolhe o que mostra**: o primeiro filtro
  do corpo, **Mostrar** (Caixa de entrada/Caixa de saída), troca a caixa do card
  (`trocarCaixaDoPainel()`: o status que não existe na outra caixa volta a
  “Todos” e a página à primeira). A posição é separada do conteúdo — o painel tem
  `coluna` (onde fica) e `cx` (o que mostra) —, então o card não muda de coluna ao
  trocar; o Adicionar cria o card na coluna dele mostrando a caixa dela, o
  Remover vale a partir do segundo card **da coluna** e a disposição salva
  (`caixas_disposicao`) guarda `coluna` + `cx` (a antiga, sem `coluna`, fica na
  coluna da caixa mostrada), com ao menos um card por coluna. A disposição (caixa + filtros) fica no
  `localStorage` (`local_gestaoacademica_caixas_paineis`, com try/catch e
  validação na leitura: sem armazenamento, volta uma de cada) e os rótulos
  numeram as extras ("Caixa de entrada 2", `rotuloPainel()`). O corpo de todas
  (filtros, lista e paginação) é o snippet `corpoCaixa(painel)`. O
  `DraggablePane` (svelte-widgets) foi experimentado e saiu, junto com a
  dependência: não recriar.
- **UI** (`frontend/src/caixas/CaixasEnquete.svelte`): dois cartões
  (entrada/saída, em acordeão), lista da caixa ativa, botão **Responder** na entrada e o
  formulário em **modal central** (`.sys-caixa-dialogo` sobre `<dialog>` nativo, não
  mais drawer) com o formulário por tipo de pergunta
  (`curta`, `longa`, `alternativas5`, `numerica`, `escala10`, `likert5`). A
  resposta da **lista de presença** usa o mesmo modal, com a marcação P/A e o
  motivo do ausente. O modal fecha por **Fechar** e **Esc**, devolve o foco ao
  gatilho; após enviar, muda para a saída e recarrega a lista.
- **Paginação das caixas**: entrada e saída listam **5 itens por página**, com
  Anterior/Próxima e a página atual no estado **de cada painel**; trocar o filtro
  de tipo ou de status volta à primeira página, e a página guardada nunca passa
  do total.
- **Diário de instrução na Caixa**: a linha do diário abre a **análise** e o **arquivo próprios do diário** (`diario = true` no app embutido), não os da lista de presença. O selo e os botões seguem a regra da linha.
- **Analisar e Arquivar sem sair da Caixa**: a linha com a etapa atual do
  usuário (entrada de análise ou de arquivamento) não navega para outra página —
  os botões **Analisar** e **Arquivar** montam o app **embutido**
  (`embutido`, `modoInicial` e, na análise, `registroInicial`), sem os atalhos
  dele e já aberto no registro da linha; ao fechar, `aoFechar` desmonta o app e
  devolve o foco ao botão da Caixa. O bundle `caixas` importa
  `analises/AnalisesEnquete.svelte` e `arquivo/ArquivoEnquete.svelte`; o bundle
  `relatorios` importa os mesmos dois para os oito atalhos do cartão.
  **Na enquete, no informe, no aviso, na lista de presença e no diário de instrução o Analisar abre
  só o modal**: embutido fora da página (`somenteModal` no `AnalisesEnquete`),
  o registro não monta o drawer da lista (Em análise/Analisadas) — o relatório
  da modalidade já traz o que ela mostrava. O diário chega com o mesmo modo
  (`lista_presenca` + `diario`).
  O botão (e o selo **Analisada**) abre direto o modal de análise do registro;
  fechá-lo chama `aoFechar`, e os toasts vão para o anfitrião por `aoAviso`,
  porque o app é desmontado junto. O **Arquivar** do informe segue a mesma
  regra no `ArquivoEnquete` (`somenteModal` + `registroInicial` vindo da
  Caixa), e o da **enquete**, do **aviso**, da **lista de presença** e do **diário de instrução** também: abre direto o **modal do arquivamento**, sem o drawer da lista; fechar o modal
  ou arquivar devolve à Caixa (cancelar a confirmação volta ao modal). O selo
  **Arquivada** é só texto (não abre o arquivamento).
  Os dois apps aceitam `aoAtualizar`, chamado depois de `etapa_concluir`:
  a Caixa recarrega entrada, saída e boletim com `carregar(true)` (sem trocar a
  lista pelo “Carregando…”) — sem isso a linha só mudava de estado ao recarregar
  a página.
- **Selos na saída (todas as modalidades)**: com a análise concluída, o **selo da
  modalidade** vira botão e abre a **mesma** camada do atalho de Análise do
  cartão do Relatório — o app embutido (`analiseAlvo`), já aberto no registro, na
  seção **Analisadas** (`secaoInicial`). Nada de drawer próprio: o selo usa
  `abrirAnalise()`, o mesmo do botão **Analisar** da entrada. O
  selo só é botão para quem tem a etapa correspondente — `caixa_listar`
  devolve `detalheAnalise` e `detalheArquivo` por item, para **qualquer**
  modalidade (enquete, informe, aviso e lista de presença) —, porque a
  liberação fina é a etapa no serviço; para quem não participa do fluxo (por
  exemplo, o respondente), o selo continua texto. **Selo da modalidade abre a
  análise** (todas as modalidades, `SELO_MODALIDADE_ABRE_ANALISE`): quem abre a
  análise na saída é o selo da modalidade — **Formulário**, **Aviso**, **Diário de
  rotina**, **Diário de instrução**, **Lista de presença** ou **Enquete**
  (`seloModalidadeAbreAnalise()` na Caixa: saída + análise concluída +
  `detalheAnalise`), e o selo **Analisada** delas fica só texto. O **Arquivada** é só
  texto em todas as modalidades (o arquivamento abre pelo **Arquivar** da entrada).
  Na saída os selos de modalidade têm contorno
  azul-marinho (`gs-selo-contorno`), clicáveis ou não.
  **Respondente da enquete**: na saída, quem respondeu uma enquete **identificada**
  também abre o modal da análise pelo selo **Enquete** (`detalheResposta` de
  `caixa_listar`), **só com as próprias respostas**: `analise_resultado` devolve
  `somenterespostas = true`, as respostas de `relatorios::respostas_do_usuario()` e
  nada de pareceres, check-list, estatísticas, etapas ou nomes do fluxo; o modal
  esconde Pareceres e chama a seção de "Suas respostas". A enquete anônima não
  guarda o respondente, então o selo dela continua texto.
  O **formulário do tipo Enquete** segue a mesma regra: na saída do destinatário que
  já respondeu, o selo **Formulário** abre o modal **Verificar** (o
  `ModalFluxoModerno` com "Verificar · <modalidade>" e só a aba **Suas respostas**,
  sem check-list, reenvios nem pareceres); `analise_resultado` devolve
  `somenterespostas` com `informes::respostas_do_informe($informe, $userid)` e sem os
  campos e o anexo, e `caixa_listar` liga o `detalheResposta` também no `informe`.
  **Leitura da análise por quem acompanha**: no formulário e no aviso, depois de
  todas as análises concluídas, **quem encaminhou** e o **acompanhante** (fora do
  fluxo) também abrem a análise pelo selo da modalidade, só leitura
  (`caixas::le_analise_concluida()`, usada por `caixa_listar` em `detalheAnalise` e
  por `analise_resultado`; `MODALIDADES_LEITURA_ANALISE`). Parecer, conclusão e
  marcação da check-list continuam exigindo a etapa atual. O app embutido abre o
  registro pelo id quando ele não está na lista de análise do usuário.
- **Histórico**: `local_gestaoacademica_movimento` guarda usuário, origem,
  destino, quem executou e quando — registro comum, **sem** a cadeia SHA-256 da
  §10. O drawer da direita (histórico) abre com o **mapa do fluxo** da enquete (etapas,
  responsável e situação) acima dos movimentos; `caixa_historico` devolve
  `etapas`, `etapaatual` e `nomesvisiveis`, mas **nunca** pareceres, e remove os
  nomes de quem só respondeu. O drawer é **não modal** e segue a §12:
  fecha só por **Fechar** e **Esc** (sem backdrop), e o **foco volta ao botão
  "Detalhes"** que o abriu (`historicoGatilho`), ou ao atalho da página se a
  linha saiu da lista. Com o painel de resposta aberto, o foco vai para esse
  painel (a lista está atrás dele); fechar a resposta com o histórico aberto
  leva o foco ao histórico. O Tab é preso pelas camadas abertas com
  `aprisionarFoco` de `frontend/src/lib/foco.ts`, e o `<dialog>` de confirmação
  do envio mantém o próprio Esc/foco.
- **Tabelas**: `_fluxo_tipo` (renomeada de `_enquete_tipo`), `_enquete_modalidade`,
  `_enquete`, `_enquete_tarefa`,
  `_enquete_etapa`, `_caixa`, `_movimento`, `_resposta`, `_parecer`. Perguntas e
  respostas ficam em JSON; as subturmas e a lista final de destinatários
  (`subturmaids`/`userids`) são snapshot em JSON. O fluxo das enquetes já
  encaminhadas fica em `_enquete_etapa`, nunca lido de volta do tipo.
- **Nova enquete, Título da enquete e modalidade de enquete**: saíram com o serviço de
  enquete (2026111727). O envio a vários destinatários com perguntas é o
  **Formulário do tipo Enquete** (modal "Nova enquete" do `InformeForm`, §11
  Informes), que usa os mesmos `DestinatariosEnquete` e `PerguntasModalidade`.
- **Telas**: a Gestão edita a fila do tipo (adicionar/remover tarefa e
  escolher o  responsável), mostra a prévia do fluxo na nova enquete e, ao editar
  um tipo já usado, avisa quantas enquetes existem e que a mudança vale só para
  as próximas (as atuais mantêm o snapshot). Os grupos **Análise** e **Arquivo**
  do cartão do Relatório mostram o **mapa do fluxo** (com quem está na etapa
  atual) e concluem a etapa;
  `arquivo_resultado` alimenta o detalhe do Arquivo (fluxo, pareceres e
  responsável). Todas chamam `etapa_concluir` — não existe mais conclusão
  implícita pelo perfil do usuário.
- **Listagem de Análise**: `caixas::analise_listar()` devolve **todas** as
  enquetes em que o usuário tem etapa de `tipo = analise`, numa única consulta
  com `GROUP BY` — a etapa atual, as futuras e as já concluídas por ele. Não
  voltar a filtrar só pela etapa atual: quem tem responsabilidade futura precisa
  acompanhar a enquete antes da vez. O selo `enviado` (aba “Analisadas”) só fica
  verdadeiro quando **não resta** etapa pendente do usuário; as ações de parecer
  e conclusão continuam restritas à etapa atual (`podeparecer`/`podeconcluir`).

### Informes

> **Nome na tela: “Formulário”.** Desde a versão `2026111615`, o texto visível
> (strings dos dois idiomas, telas, mensagens e o prefixo dos títulos novos,
> `Formulário_`) chama o informe de **Formulário** (“Modalidade de formulário”,
> “Relatório de formulários”…). O código continua chamando de *informe*: a
> modalidade `informe`, as tabelas, as ações `informe_*`, as chaves de
> autorização, as entidades de CSV e os componentes (`InformeForm` etc.). Os
> registros antigos mantêm o título `Informe_…`. Neste documento, “informe” é o
> nome do código.

O informe usa as tabelas da enquete com `modalidade = informe`
(`informes::MODALIDADE`): `_fluxo_tipo.modalidade` separa as modalidades de fluxo de
informe dos de enquete e `_enquete.modalidade` separa os informes (`Informe_`) das
enquetes. Por isso o
fluxo de tarefas, as caixas, as etapas, os pareceres e o Arquivo são os mesmos
— não criar tabelas paralelas de fluxo.

- **Modalidade de fluxo** (`classes/local/servicos/informes.php`): código
  `Modalidade_de_fluxo_` + 4 dígitos crescentes (gerado pelo servidor, somente
  leitura na tela — não há campo Nome), descrição, **modalidades** (caixas de seleção: Enquete, Informe, Aviso,
  Lista de presença e Diário de instrução) e fila de tarefas. A fila
  aceita **uma ou mais análises** e **exatamente um arquivamento, por último**;
  cada tarefa tem um `userid`. `tarefas::normalizar()` é a validação única e
  recusa arquivamento duplicado, análise depois do arquivamento, tarefa sem
  responsável e fila sem análise/arquivamento. `salvar_tipo`, `excluir_tipo` e
  `proximo_codigo` delegam para `enquetes`/`tarefas`.
- **Modalidades do tipo** (`_fluxo_tipo.modalidades`, JSON): o tipo é cadastrado
  uma vez e marcado para os fluxos em que pode ser escolhido; cada dropdown só
  lista os tipos da sua modalidade (`enquetes::listar_tipos($modalidade)`) e a
  gravação de cada fluxo recusa tipo sem a modalidade dele
  (`enquetes::tipo_atende()`). Tipo sem nenhuma marcada é recusado
  (`erro_tipo_fluxo_sem_modalidade`). Os tipos anteriores às caixas de seleção
  foram preenchidos com as cinco modalidades pelo upgrade.
- **Modalidade de check-list** (`classes/local/servicos/informes.php`, tabela
  `local_gestaoacademica_informe_modalidade`): nome, código Modalidade_de_check-list_ + 4 números (gerado
  pelo servidor, somente leitura na tela), descrição opcional e **itens** (JSON
  `[{ordem, texto}]`, pelo menos um). `salvar_modalidade()` normaliza os itens (texto
  obrigatório, até 500 caracteres) e na edição preserva o código gravado (§6);
  `excluir_modalidade()` é recusado quando algum informe já usa a modalidade
  (`erro_modalidade_checklist_em_uso`). A modalidade é **opcional**: o informe pode ser
  encaminhado sem check-list.
- **Modalidade de informe** (MINF): cadastro próprio — tabela
  `local_gestaoacademica_informe_modalidade_texto`, código `Modalidade_de_formulário_` + 4 números gerado
  pelo servidor, **nome**, **descrição** (textarea, opcional), a **modalidade de fluxo** (`tipoid`, obrigatório: é ele que define a fila do informe) e os
  as **colunas** do formulário (`colunas` JSON
  `[{ordem, titulo, campos[{ordem, rotulo, tipo}]}]`), cada campo com o **rótulo** e o
  **tipo**: `texto` (textarea), `input` (linha de texto livre), `numero` (só números),
  `arquivo` (upload), `data` (aaaa-mm-dd) ou `rotulo` (**Rótulo**, só texto de apoio — versão
  `2026111869`: até 1000 caracteres, sem valor nem "Quem preenche", gravado com valor vazio; o
  Novo formulário, o Verificar, os modais de Análise/Arquivo e os detalhes o mostram como texto e
  ele não conta nos campos preenchidos). A lista plana `areas`
  (`[{ordem, nome, tipo, coluna}]`) continua gravada, derivada das colunas, porque as
  telas e o CSV existentes a consomem; a importação CSV sem `colunas` agrupa os
  campos na coluna padrão (ou pela `coluna` de cada campo). O snapshot do informe
  (`_enquete.campos`) leva `coluna`, `tipo` e o `arquivo` do upload de cada campo
  (filearea `informecampo`, itemid = informe, pasta `/campo-N/`).
  `informes::salvar_modalidade_texto()` valida nome, as colunas e os campos (ao menos um,
  `erro_modalidade_informe_campos`) e o tipo
  (`erro_modalidade_informe_tipo_obrigatorio`/`erro_modalidade_informe_tipo_invalido`);
  `excluir_modalidade_texto()` é recusado quando
  algum informe já usa a modalidade (`erro_modalidade_informe_em_uso`). A **sigla saiu** do
  cadastro. A modalidade escolhe ainda, em **Perfis que podem selecionar a modalidade**
  (`perfis` JSON), para quais perfis aparece na **escolha** do
  informe e do Acesso — **ao menos um perfil é obrigatório** (versão `2026111856`) em
  todas as modalidades com esse bloco (formulário, aviso, diário de rotina, diário de
  instrução e lista de presença): o formulário barra a gravação e o serviço recusa por
  `comum::exigir_perfis()` (`erro_modalidade_perfis_obrigatorio`) no cadastro novo —
  inclusive pelo CSV — e na edição que manda a chave `perfis`; a edição sem a chave
  preserva o gravado, e as modalidades antigas sem perfil continuam valendo para todos: `informe_modalidade_texto_listar` com `escolha` recorta a
  lista por `informes::listar_modalidades_texto(true)` (o gestor vê todas) e o
  cadastro, o CSV e o detalhe seguem com todas. A gravação do informe revalida a
  escolha: modalidade fora do perfil de quem encaminha é recusada
  (`erro_modalidade_informe_fora_do_perfil`), porque a lista recortada na tela
  não protege o payload. A mesma guarda vale no envio de **enquete**
  (`enquetes::salvar_enquete()` → `erro_modalidade_enquete_fora_do_perfil`) e de
  **aviso** (`publicacoes::salvar()` → `erro_modalidade_publicacao_fora_do_perfil`),
  só na criação: a edição é da gestão e o gestor sempre alcança todas. As três modalidades compartilham o bloco
  `gestao/PerfisModalidade.svelte` e os helpers `comum::normalizar_perfis()`/
  `comum::perfil_alcanca()`/`comum::perfis_gravados()`. Não confundir
  com a **modalidade de check-list** (Modalidade_de_check-list_, `_informe_modalidade`), que continua no
  atalho **Modalidade de fluxo, check-list e legenda**.
- **Tipo da modalidade de formulário — Formulário ou Enquete** (passo `2026111725`,
  `_informe_modalidade_texto.natureza`/`perguntas`): o **Formulário** é a grade de colunas
  e campos de sempre; a **Enquete** monta **páginas e perguntas** com o mesmo construtor da
  modalidade de enquete (`gestao/PerguntasModalidade.svelte`, compartilhado com o
  `EnquetesForm`; validação `enquetes::validar_perguntas()`) e aceita só as modalidades de
  fluxo do formulário **sem** "Fora do fluxo" (versão `2026111858`): a enquete não tem acompanhante, o
  dropdown só lista as demais e o serviço recusa (`erro_modalidade_enquete_fora_do_fluxo`). As colunas da
  enquete são derivadas das perguntas (`informes::colunas_de_perguntas()`: uma coluna
  "Página N" por linha), com o valor vazio no snapshot (as respostas ficam em `_resposta`).
  Pergunta → campo: curta → `input`, longa → `texto`, numérica → `numero`, e os tipos
  só de pergunta `alternativas5`/`escala10`/`likert5` (escolha única, com `alternativas` no
  snapshot e validação `erro_modalidade_informe_alternativa`) e `rotulo` (texto de apoio, sem
  valor) — `TIPOS_CAMPO_FORMULARIO` recusa esses quatro na grade do Formulário. Sem a chave
  `natureza` (CSV) a edição preserva o tipo e o cadastro novo nasce Formulário; o CSV não
  leva as perguntas. A lista de modalidades tem a coluna **Tipo**.
  O campo de **metadados curriculares** saiu da modalidade (versões `2026111802`/`2026111803`):
  a tela não escolhe mais cursos, unidades didáticas, ementas e conteúdos no cadastro, então ele
  não restringe mais as opções do “Relacionar com” das perguntas — elas são sempre as do cadastro
  inteiro. O suporte saiu do backend também: as colunas `cursoids`/`unidadeids`/`ementaids`/
  `conteudoids` de `_informe_modalidade_texto` foram arquivadas em moodledata/migracao e
  descartadas (GA-07), e `enquetes::METADADOS_MODALIDADE`, `titulos_metadados()`,
  `com_metadados()` e a remoção na modalidade em `remover_metadado()` deixaram de existir. O que
  fica são as listas **da pergunta** (`curriculares`, `enquetes::METADADOS_PERGUNTA`), inclusive
  a cascata da exclusão de curso, unidade, ementa, conteúdo e competência. **O formulário do tipo Enquete funciona
  como uma enquete**: é **um** registro entregue a vários destinatários, e cada um responde com as
  próprias respostas. No Novo formulário o card 1 mostra só o fluxo herdado e o **Abrir enquete**
  (sem "Quem acompanha o fluxo"); o modal "Nova enquete" traz a check-list herdada (quando há), as
  páginas e perguntas e os metadados (leitura), o **período de resposta** (obrigatório) e os
  **destinatários** (`DestinatariosEnquete`: subturmas, retirar e acrescentar). O envio é o próprio
  **"Relacionar com" no envio (2026111790)**: o painel saiu do construtor da modalidade (`PerguntasModalidade` não
  relaciona mais, nem tem caixas de seleção) e foi para o bloco 2 do modal **"Nova enquete"** do `InformeForm`
  (`gestao/RelacionarPerguntas.svelte`): as perguntas por página, cada uma com caixa de seleção (Selecionar todas, por
  página e Limpar), e o painel aplica às marcadas, um relacionamento por vez — característica social, função
  cognitiva, legenda, Usuários, curso acadêmico, unidade didática, ementa, conteúdo curricular e **competência**
  (`competenciaids` em `curriculares`, `enquetes::METADADOS_PERGUNTA` = as listas curriculares da pergunta + competências; a
  exclusão da competência a tira das perguntas das modalidades por `enquetes::remover_metadado('competenciaids')`) —,
  acrescentando ou substituindo as listas, e "Retirar …". Os relacionamentos que a modalidade já guardava chegam
  pré-aplicados. O componente tem duas colunas: o painel **Relacionar com** à esquerda (fixo ao rolar) e as páginas
  com as perguntas à direita (empilhadas até 760px). O modal **não** mostra mais o card **Metadados curriculares** da
  modalidade (o bloco 3 é "Período de resposta e destinatários"): curso, unidade, ementa e conteúdo são relacionados
  pergunta a pergunta, com as opções do cadastro inteiro. `informe_salvar` recebe `relacionamentos` `[{ordem, relacao, avaliadoids, curriculares}]` (a `ordem`
  do campo no snapshot: páginas em ordem e a ordem da modalidade em cada página) e
  `informes::aplicar_relacionamentos()` valida pelas mesmas regras e grava no **snapshot do envio**, substituindo os
  da modalidade (pergunta ausente fica sem relacionamento). O texto abaixo sobre o painel no modal de perguntas é
  histórico.
  **"Relacionar com" único (2026111789)**: no painel "Aplicar às selecionadas" o campo é um só, **Relacionar com**, com os
  tipos característica social, função cognitiva, legenda, **Usuários** (os antigos "Avaliados", `avaliadoids`) e os
  **metadados curriculares** — curso acadêmico, unidade didática, ementa e conteúdo curricular (`curriculares`
  `{cursoids, unidadeids, ementaids, conteudoids}` na pergunta, todos os tipos menos o rótulo). Cada aplicação grava **um**
  relacionamento (o item; ou a lista de usuários ou de um metadado, **Acrescentar** ou **Substituir**), e "Retirar …" tira
  cada tipo. As opções curriculares são sempre as do cadastro inteiro (`curso_listar`/`unidade_listar`): o
  `InformeModalidadeForm` não passa mais `metadados`, porque o campo saiu do cadastro. O servidor
  valida os ids (`enquetes::curriculares_da_pergunta()`, `erro_pergunta_curricular_invalido`), copia-os ao snapshot
  (`com_alternativas()`, `perguntas_do_informe()`) e a exclusão de um curso, unidade, ementa ou conteúdo os tira das
  perguntas das modalidades (`informes::remover_curricular()`, chamado por `enquetes::remover_metadado()`; os snapshots
  enviados ficam como histórico). O resumo da pergunta lista todos ("Relacionar com: … · Usuários: … · Curso acadêmico: …")
  e "Relacionamentos já usados" mostra cada um separado. Os metadados curriculares não geram nota.
  **Edição em lote das perguntas (2026111786)**: o modal "Perguntas da modalidade" (`PerguntasModalidade`) tem 1120px e
  92% da altura; além de "Adicionar pergunta", **Vários enunciados (um por linha)** cria uma pergunta do tipo escolhido por
  linha na página aberta. Com `config`, cada pergunta (menos o rótulo) tem uma caixa de seleção e o painel **Aplicar às
  selecionadas** é o **único** lugar que escolhe o "Relacionar com" e os "Avaliados" (2026111787): um bloco só,
  **Relacionar com e avaliados**, com a relação (Manter a de cada pergunta, Sem relação ou o item) e os avaliados (Manter
  os de cada pergunta, **Substituir** ou **Acrescentar** aos atuais), aplicados juntos — a pergunta não tem mais esses
  campos e mostra só o resumo (Relacionar com: …; Avaliados: …). Desde `2026111788` os dois valem para **todos os tipos
  de pergunta** menos o rótulo (`enquetes::TIPOS_SEM_RELACAO`, `aceitaRelacao()` na tela), validados em
  `relacao_da_pergunta()`/`avaliados_da_pergunta()` e copiados por `com_alternativas()`; só as de escala
  (`enquetes::TIPOS_COM_NOTA`, Likert 5 e 1 a 10) viram nota do item em `avaliacoes_formulario` — nas demais ficam como
  metadado (leitura, "Sobre: …" e CSV). A seleção vale **entre páginas** (por referência da pergunta; remover página ajusta a
  posição no lugar para não perdê-la), as escolhas **ficam** no painel depois de aplicar, e **Escolhas já usadas nesta
  modalidade** lista as combinações relação + avaliados presentes nas perguntas — clicar carrega no painel. Só tela.
  **Avaliados por pergunta (2026111784)**: o usuário avaliado é **metadado da pergunta Likert 5** da modalidade de formulário do tipo Enquete, como a relação com a característica social — o envio **não** escolhe turma nem avaliados (o card **Avaliados** do modal "Nova enquete", `avaliados_do_envio()`/`avaliados_para()`, a resposta por avaliado × página da Caixa e as colunas `_enquete.avaliadoturmaid`/`avaliadoids` e `_resposta.avaliadoid` do passo `2026111783` saíram, arquivadas pelo `2026111784`, GA-07; não recriar). Em `PerguntasModalidade`, cada pergunta `likert5` tem **Avaliados (opcional)**: filtros de turma (`informe_avaliados_turmas`, null no mapa: com `view` todas as não arquivadas, sem ela só as do usuário) e de subturma, só da tela, e o `MultiSelect` dos usuários (busca remota `usuarios_buscar` sem filtro). A pergunta grava `avaliadoids` (`enquetes::avaliados_da_pergunta()`: só no `likert5` — outro tipo descarta —, usuários existentes, no máximo `informes::MAX_AVALIADOS` = 60, e quem salva não escolhe a si mesmo, `erro_pergunta_avaliado_proprio_usuario`/`_invalido`), e eles viajam como a `relacao` (`com_alternativas()` → colunas → áreas → snapshot `_enquete.campos`), então editar a modalidade não muda o formulário já enviado. A leitura da modalidade (`informe_modalidade_texto_listar`/`_detalhar`) devolve os nomes (`avaliados`), a edição os preserva e o detalhe mostra **Avaliados por pergunta**. Cada destinatário responde **uma vez** (uma linha de `_resposta`): `caixa_obter` traz `avaliados` em cada pergunta (`perguntas_do_informe($informe, true)`) e o modal de resposta, o "Nova enquete", a Análise, o Arquivo, o Verificar e os Detalhes mostram "Sobre: …"/"(sobre …)" no enunciado (`lib/respostas.ts`, `enunciadoComAvaliados()`; `rotuloResposta()` é só o respondente); `respostas_do_informe()` põe `avaliados` em cada item e a coluna **Avaliado** dos CSVs de respostas é por linha de pergunta (nomes por `|`). No **Perfil discente**, `avaliacoes_formulario::por_discente()` decide pergunta a pergunta: com avaliados, a resposta vale para cada avaliado — `pares` quando outro respondeu, `auto` quando o próprio avaliado respondeu —; sem avaliados, vale para quem respondeu (`auto`). Privacidade: metadado `informe_modalidade_texto:perguntas`, `informes::avaliados_citados()` no contexto/`get_users_in_context`, exportação "Respostas às perguntas sobre você" (só as perguntas que o citam, sem o respondente) e `informes::remover_avaliado()` na exclusão (tira o id das perguntas da modalidade e dos snapshots).
  `informe_salvar` (não o lote): `informes::salvar()` grava `subturmaids`, `userids` (a lista final,
  sem quem encaminha) e `datainicio`/`datafim`, sem acompanhante (`semfluxo = 0`), e entrega como
  `enquetes::salvar_enquete()` — `caixas::entregar_aos_usuarios()`; o fluxo começa na primeira
  resposta. Quem responde usa o **Responder** da Caixa e o modal de resposta de enquete: `caixa_obter`
  e `caixa_responder` leem as perguntas do snapshot dos campos (`informes::perguntas_do_informe()`,
  página = linha "Página N") e a resposta vai para `_resposta`, uma por destinatário (a segunda é
  recusada com `erro_enquete_ja_respondida`). `analise_resultado`/`arquivo_resultado` devolvem
  `natureza` e as respostas (`informes::respostas_do_informe()`, formato de `relatorios::respostas()`),
  e o modal de Análise/Arquivo do formulário troca **Campos do formulário** por **Respostas (N)**, uma
  por collapse. O Verificar não mostra os campos da Enquete (`caixa_historico` devolve `natureza` e o
  período). No **Relatório de formulários** a linha da Enquete traz o selo **Enquete** e "N de M
  responderam" (`resumo_informes()` devolve `natureza`, `destinatarios`, `respondidos` e o período,
  sem `campos`), e o detalhe embutido (`informe_detalhar` com `natureza`, `destinatarios` e
  `respostas`) mostra **Respostas (N de M destinatários)** no `DetalheFluxo`, no lugar dos campos.
  Os dois **CSVs** do relatório levam as respostas numa linha por resposta
  (`Formulário;Respondente;Respondido em;Pergunta;Enunciado;Resposta`, `linhasRespostasFormulario()`;
  no Likert o **peso**, como no CSV de enquete): o do formulário aberto, depois de tipo, período,
  destinatários e "Responderam"; o da lista, num bloco abaixo das linhas, que ganharam as colunas
  `Tipo de formulário`, `Destinatários` e `Responderam` (`resumo_informes()` devolve `respostas` só
  das Enquetes com resposta). A coluna `Descrição` do cabeçalho da lista, que não tinha valor e
  deslocava as seguintes, saiu.
- **Informe**: etapa única — **Informe**; a **Modalidade de informe** (MINF)
  tem atalho próprio, **Modalidade de informe**.
  **Título** com `Informe_` + 4 dígitos crescentes (gerado pelo servidor, somente
  leitura na tela), **modalidade de informe** (que traz a **modalidade de fluxo** e os campos do
  formulário), e a **modalidade de check-list herdada da modalidade de formulário**: a modalidade de formulário escolhe a check-list (`_informe_modalidade_texto.informemodalidadeid`, opcional, passo `2026111619`), o formulário só a mostra (somente leitura) e `informes::salvar()` a deriva por `checklist_da_modalidade_texto()`, ignorando o cliente (sem modalidade — CSV — vale o payload); na edição a check-list só é recopiada quando a modalidade de formulário muda, e a check-list usada por uma modalidade não pode ser excluída. O CSV `informe_modalidade_texto` ainda não tem a coluna (a importação preserva a gravada). O card de **anexo opcional** saiu do formulário: os uploads do informe são os **campos de upload** da modalidade, e o anexo dos registros antigos continua servido por `pluginfile.php`. Com a modalidade de fluxo marcada **Fora do fluxo**, a modalidade de informe permite marcar, **campo a campo**, quem preenche: **quem encaminha** (padrão) ou o **usuário que acompanha o fluxo**; fora desse fluxo o servidor grava `encaminhador`, a marcação vai no snapshot `campos` (`responsavel`) e o formulário de envio mostra desabilitados os campos do acompanhante (sem upload). O diálogo **Ver formulário** da Caixa é `caixas/VerFormulario.svelte` (recriado no lugar do antigo `VerInforme.svelte`, com os nomes da tela em *formulário*; ficam com *informe* só as ações da API, o uso das legendas e os tipos/componentes compartilhados de `lib/`): o botão **Ver formulário** da linha (rotulado **Verificar** — também no título do diálogo — no formulário com modalidade de fluxo "Fora do fluxo", pelo `semfluxo` de `caixa_listar`) aparece **só na caixa de entrada** (nunca na saída), no formulário com `podePreencherCampos` (o acompanhante, até o arquivamento) ou com `podeAtualizarChecklist`/`podeReenviarInforme` fora de "Aguardando análise" — e **nunca** na linha de arquivamento do responsável (Para arquivo, só o **Arquivar**; o card de acompanhamento não conta) —, e segue o desenho do **Novo grupo** (`gs-md-*` do tema, como os modais de Analisar/Arquivar, 1120px): cabeçalho azul-marinho com "<Ver formulário|Verificar> · <modalidade>", o Título, as contagens e o Fechar; coluna lateral com a check-list cumprida, Encaminhado por, Modalidade, Acompanhado por, Etapa atual, Anexo e o último parecer; abas **Check-list**, **Campos do formulário** (a aba padrão de quem preenche), **Reenvios** e **Pareceres**, com os indicadores; rodapé Fechar → **Salvar campos** (o acompanhante; leva à aba dos campos e envia o form). Antes ele seguia o **modal de Novo formulário** (classes `gs-fm-*` de `styles/theme.css`, compartilhadas pelos dois modais: ícone e Título do registro no `h2`, Fechar com X, seções numeradas `gs-fm-secao` com a linha até a borda, check-list no quadro azul-claro `gs-fm-checklist` e os campos em cards por coluna `gs-fm-coluna`), com 836px — a mesma largura dos modais de Análise e de Arquivo — e altura da tela com só o corpo rolando, nesta ordem: 1) a **check-list** em tabela (`checklist_obter`), 2) os **pareceres** das análises (leitura; `checklist_obter` devolve `pareceres` com a mesma guarda `informes::pode_ver`), 3) a troca de informações (**Reenvios do formulário**, `InformacoesInforme`), 4) o bloco **Informações do formulário** (Encaminhado por com a data, modalidade de formulário, Acompanhado por, etapa atual e anexo, de `caixa_historico`, que devolve `informecampos` no formulário), 5) os **campos do formulário**, uma coluna da modalidade por card (a coluna só do acompanhante com o ícone de retorno): em cada card, os campos de quem encaminhou (somente leitura) e depois os do acompanhante (`informe_campos_acompanhante`/`informe_campos_acompanhante_salvar`, sem capability, autorizadas pelo vínculo do acompanhante e auditando só a contagem), editáveis para ele — com o **Salvar campos** no rodapé, depois da linha — e somente leitura para os demais. O detalhe (Caixa/Análise/Arquivo) e o Relatório mostram, ao lado de cada campo, **quem o preencheu** (`preenchidopor`, derivado de `usermodified`/`acompanhanteid` em `campos_com_reenvios()`). A etapa **Informe não pede a modalidade de fluxo**:
  `informes::salvar()` deriva o `tipoid` da modalidade escolhida
  (`_informe_modalidade_texto.tipoid`) e ignora o tipo que vier do cliente; sem modalidade
  de informe — o caso da **importação CSV**, que não traz o MINF —, o tipo vem do
  payload (`tipocodigo`). A **descrição saiu do formulário**: o conteúdo são as áreas da modalidade, e o registro sem descrição é identificado pelo **nome da modalidade de
  informe** na Caixa (e pelo código nas telas de gestão). `informes::salvar()` grava na `_enquete`, copia o fluxo do tipo para
  `_enquete_etapa` (`tarefas::copiar_para_enquete`), copia os itens da modalidade para
  a coluna `checklist` com `cumprido: false` (**snapshot**: editar a modalidade depois
  não muda o informe), move o rascunho (quando
  `draftitemid > 0`) para a área `local_gestaoacademica`/`informe`/`itemid` e
  entrega a primeira análise em `caixas::entregar_etapa_inicial()`.
- **Campos do informe**: `_enquete.informemodalidadetextoid` guarda a modalidade
  escolhido e `_enquete.campos` o snapshot
  `[{ordem, coluna, nome, tipo, responsavel, valor, sigla}]` (a `sigla` só no
  campo do tipo `legenda`: o detalhe mostra `Legenda_0001 — INF`) — o tipo
  acompanha o registro, então o informe continua desenhando input/textarea mesmo
  que a modalidade mude depois. A escolha da modalidade monta o formulário com um campo
  por linha, rotulado pelo nome: `textarea` quando o tipo é `texto` e `input`
  quando é `input`; na edição só os valores mudam (tipo, fluxo, check-list e
  modalidade já foram copiados). `informes::decodificar_campos()` lê o snapshot e o
  mesmo dado sai em `informe_listar`/`informe_detalhar` (`campos`,
  `modalidadetextonome`) e em `analise_resultado`/`arquivo_resultado`
  (`informecampos`) — a Análise, o Arquivo, o detalhe da Gestão e o Relatório de
  informes mostram nome e valor de cada campo. A etapa **Modalidade de informe** é a
  entidade `informe_modalidade_texto` de `csv::ENTIDADES` (exportação e upload em
  massa, §16); o CSV do **informe** não referencia a modalidade, então o informe
  importado entra sem campos e o tipo vem da própria coluna `tipocodigo`.
- **Fora do fluxo** (marcação da **modalidade de fluxo**): a caixa **Fora do
  fluxo** fica no formulário da modalidade de fluxo (`InformeTipoForm`, abaixo da
  fila; `_fluxo_tipo.forafluxo`, passo `2026111320`), na lista de modalidades
  (coluna **Fora do fluxo**) e no CSV `fluxo_tipo` (coluna `forafluxo`,
  `Sim`/`Não`). **Só para formulários**: a caixa aparece apenas com **somente** a
  modalidade **Formulário** (`informe`) marcada — com qualquer outra modalidade
  junto ela some — e `enquetes::salvar_tipo()` grava `forafluxo = 0` quando as
  modalidades não são exatamente `['informe']` (inclusive pelo CSV; passo
  `2026111621` zerou as já gravadas). O formulário do informe **não** tem mais a opção. **Só no
  formulário (informe)** escolher, pela modalidade de informe, uma modalidade de
  fluxo marcada mostra o dropdown **Usuário que acompanhará o fluxo**
  (`gestao/SeletorAcompanhante.svelte`); aviso, enquete, lista de presença e os
  diários **não** têm o seletor e seguem sempre o fluxo normal, mesmo com uma
  modalidade de fluxo marcada (a modalidade de enquete também aceita escolhê-la).
  Os participantes vêm dos grupos cadastrados
  (`usuarios_buscar` com `emgrupo`; `usuarios::ids_em_grupos()`). A regra é
  **uma só**, em `tarefas`: `acompanhamento($tipoid, $modalidade, $dados, $userid)`
  devolve o fluxo normal para qualquer modalidade que não seja `informe` e valida
  antes da gravação (recusas `erro_fluxo_acompanhante_obrigatorio`, `_proprio`
  — o próprio usuário — e `_invalido` — fora dos grupos ou inativo) e
  `aplicar_acompanhamento()` grava `_enquete.semfluxo = 1`/`acompanhanteid` e o
  movimento (`destino = saida`) dentro da transação, depois da entrega. Vale só
  para o registro **novo**: a edição preserva o acompanhamento gravado. A fila
  **continua valendo**: as etapas são copiadas e a primeira tarefa é entregue
  normalmente — inclusive quando o analista é quem encaminhou. Muda só o
  **acompanhamento**: quem encaminhou (`usermodified`) fica como **origem** e
  **continua acompanhando** o registro pela **saída**, do envio ao arquivamento
  (card de acompanhamento e selo `acompanhando`, como no fluxo normal), além de
  receber o que for tarefa dele; o acompanhante **também** o segue pelo card de
  acompanhamento (`caixas::acompanhamentos()` inclui o `acompanhanteid` quando
  `semfluxo = 1`: na entrada até o arquivamento, depois na saída) e abre o
  Detalhes (`caixa_historico`). Os campos e a check-list do acompanhante
  continuam só dele.
  **Legenda com seleção múltipla** (versão `2026111835`): o campo do tipo `legenda` da modalidade de
  formulário tem a caixa **Permitir selecionar várias legendas** (`multipla` no campo das colunas/áreas e no
  CSV da modalidade). No Novo formulário (`InformeForm`) e no Verificar do acompanhante (`VerFormulario`) o
  campo vira `MultiSelect` das legendas da categoria herdada; a tela envia o JSON dos títulos e
  `informes::legendas_do_valor()` valida cada um (`erro_modalidade_informe_legenda`). O snapshot grava
  `valores`/`siglas` (alinhados) e `valor`/`sigla` em texto ("A, B"), que as telas de leitura mostram sem
  mudança; `siglas_legendas()` leva uma sigla por legenda escolhida.
  **Informações pessoais** (versão `2026111830`): a modalidade de formulário com modalidade de
  fluxo "Fora do fluxo" e tipo Formulário tem a opção **Informações pessoais**
  (`_informe_modalidade_texto.pessoal`, caixa no quadro "Fluxo herdado, check-list e perfis" do
  `InformeModalidadeForm`). Marcada, exige perfis em "Perfis que podem selecionar a modalidade" (sem contar o
  Gestor) e que cada responsável da fila tenha um deles (`informes::validar_pessoal()`,
  `erro_modalidade_pessoal_*`, conferido de novo no envio). O envio grava o snapshot
  `_enquete.pessoal`/`pessoalperfis`, e o **conteúdo** do formulário — campos, anexo e uploads,
  check-list, informações acrescentadas, respostas e pareceres — fica só com o **acompanhante** e
  com quem tem um dos perfis gravados (`informes::pode_ver_conteudo()`). Os demais, **inclusive o
  Gestor do Moodle**, veem o registro, a situação e o fluxo: `informes::restringir_resultado()`
  esvazia o conteúdo e marca `conteudorestrito` em `caixa_historico`, `analise_resultado`,
  `arquivo_resultado`, `informe_listar`/`_detalhar` (e o Acompanhamento dos relatórios
  discente/docente), `resumo_informes` e no CSV; `informes::pode_ver()` (anexos, check-list,
  reenvios) e `pode_reenviar()` já recusam, `checklist_atualizar` e o salvar dos campos do
  acompanhante respondem 403, a linha da Caixa perde Verificar e troca de informações
  (`caixas::linha_restrita()`) e a edição pela gestão é recusada (`erro_informe_nao_disponivel`).
  A tela explica o vazio com `lib/AvisoConteudoRestrito.svelte` (`ModalFluxoModerno`,
  `DetalheFluxo`, `AcompanhamentoInformes`). O CSV da modalidade não tem a coluna: a importação
  preserva a marcação gravada.
  **Informe por subturma**: no informe novo com modalidade de fluxo "Fora do
  fluxo", o bloco 1 do `InformeForm` oferece **Quem acompanha o fluxo** — **Um
  usuário** (o `SeletorAcompanhante`) ou **Usuários de uma subturma**: as
  subturmas escolhidas listam os membros no `DestinatariosEnquete` (com
  `acrescentar={false}`: só membros das subturmas), quem não recebe é retirado e
  o envio cria **um informe por usuário mantido**, cada um como acompanhante do
  seu, com os mesmos campos, check-list e uploads. A ação é
  `informe_salvar_lote` (`null` no mapa, só cria) → `informes::salvar_lote()`:
  exige modalidade fora do fluxo (`erro_informe_lote_fora_do_fluxo`), subturmas
  existentes, usuários membros delas (`erro_informe_lote_usuario_fora`), no
  máximo `informes::MAX_LOTE` (200), e chama `salvar()` por usuário numa
  transação só — um usuário inválido recusa o lote. Cada informe recebe o próprio
  Título `Informe_` (a confirmação não mostra o campo), e a trilha tem **uma
  linha por informe** (`informe_salvar`, `lote: true`). Os membros das subturmas
  são aceitos como acompanhante mesmo fora dos grupos
  (`tarefas::acompanhamento(..., $aceitos)`, parâmetro só do servidor), e o
  rascunho dos uploads é copiado para cada informe e apagado no fim
  (`salvar(..., ['manterrascunhos' => true])`).
  Nas **cinco modalidades** o card fica na **caixa de entrada** do acompanhante
  enquanto houver **análise pendente** (filtro **Acompanhamento** na entrada) e
  passa para a **saída** assim que o registro é **analisado** (todas as análises
  concluídas, ou arquivado — `caixas::sql_analise_pendente()`; a mesma regra rege o
  selo `acompanhando`). Na saída, o **selo Formulário** do acompanhante é botão e
  abre o **Verificar** (`seloFormularioAbreVerificar()`), no lugar da análise.
  No **informe** ele também vê o anexo (`informes::pode_ver()`), é quem marca a
  check-list (papel **Acompanha**) e é a ponta da **troca de informações** com o
  analista (`informes::acompanhante_de()`, usado por `pode_reenviar()`,
  `destinatario_reenvio()` e o `podeReenviarInforme` da Caixa). A trilha leva o
  id do acompanhante (`tarefas::acompanhante_gravado()`); o detalhe
  (`DetalheFluxo`, bloco **Acompanhamento**, em todas as modalidades, com os
  dados de `informes::dados_sem_fluxo()` em `caixa_historico`,
  `analise_resultado` e `arquivo_resultado`) mostra “Fora do fluxo”, a origem e
  “Acompanhado por”. Privacidade: `acompanhanteid` tem metadado próprio e é
  anonimizado (0) nas exclusões. Os CSVs dos cinco registros **não** têm coluna
  de acompanhante: importar com uma modalidade de fluxo marcada é recusado
  (`erro_fluxo_acompanhante_obrigatorio`), como no formulário sem a escolha.
- **Troca de informações durante a análise**: enquanto o informe está em análise, o
  **responsável pela etapa de análise atual** e **quem encaminhou o informe**
  acrescentam uma **nova informação** (`input`, sem título na tela: o servidor numera
  "Informação N") e **reenviam** o
  registro um ao outro: o analista devolve ao criador (`_enquete.usermodified`) e
  o criador reenvia ao analista da etapa atual. O reenvio **não move caixas** — o
  informe continua na caixa de entrada do analista (§11) —, e concluída a
  análise o fluxo segue normalmente. Cada informação fica em
  `local_gestaoacademica_informe_reenvio` (`informeid`, `userid`,
  `destinatarioid`, `title`, `texto`) e entra no conteúdo do informe como mais um
  campo, por `informes::campos_com_reenvios()` (as telas que desenham
  `informecampos` a mostram sem mudança). **Análise concluída fecha a troca**:
  sem etapa de análise pendente (`informes::analise_concluida()`) ninguém mais
  acrescenta informação — nem o criador nem o analista —, e a linha da Caixa
  deixa de oferecer o botão. A autorização é a etapa atual ou o
  criador (`informes::pode_reenviar()`), checada no serviço: as ações
  `informe_reenvio_listar` e `informe_reenviar` não têm capability no mapa (§14) e
  a gravação entra na trilha (entidade `informe`, só destinatário e contagem). O
  bloco de acréscimo é um só, `frontend/src/lib/InformacoesInforme.svelte` (lista
  das informações já acrescentadas e o campo da nova): ele aparece **dentro do
  modal de análise do informe** (`AnalisesEnquete.svelte`, abaixo da check-list,
  e o modal é relido ao final) e no diálogo **Ver formulário** da Caixa
  (`podeAtualizarChecklist`/`podeReenviarInforme`/`podePreencherCampos` de
  `caixa_listar` decidem o botão da linha). As informações
  acrescentadas também aparecem nos campos do informe.
  A linha da Caixa **sinaliza sempre** que uma informação nova foi acrescentada:
  o selo mostra a contagem, com autor e data no `title`, a partir de
  `informacoes`/`informacoesnovas` que `caixa_listar` recebe de
  `informes::resumo_reenvios()` em uma consulta por lista.
  **Nova informação**: a mudança feita no modal **Verificar**/**Ver formulário** —
  os campos do acompanhante (`salvar_campos_acompanhante()`) e a marcação da
  check-list do formulário (`tarefas::checklist_atualizar()`) — grava
  `_enquete.alteradoem` por `informes::registrar_alteracao()` (passo `2026111623`),
  que também marca a leitura de quem alterou. A linha da **caixa de entrada** dos demais
  participantes mostra o selo **Nova informação** (a saída não mostra) (`novainformacao` de
  `caixa_listar`, por `informes::alteracoes_novas()`, uma consulta por lista)
  enquanto `alteradoem` for posterior ao `_informe_reenvio_visto.vistoem` do
  usuário; abrir o Verificar, a Análise ou os Detalhes (`marcar_reenvios_vistos()`,
  que agora grava `vistoem` mesmo sem informação acrescentada) apaga o selo. O
  reenvio não lido usa o mesmo selo laranja **Nova informação** (com a contagem, "N novas
  informações"), e então o selo da alteração não se repete na linha.
  Clicar em **Analisar** ou **Verificar** esconde o selo na hora (`marcarNovidadesLidas()`
  na Caixa). A Caixa é **reativa** na entrada e na saída: a cada 30s com a aba visível (e
  ao voltar para a aba) ela relê `caixa_listar` das duas caixas e troca os cards de
  **todas as modalidades** pela versão do servidor (`atualizarNovidades()` +
  `mesclarItens()`): selos do fluxo, botões da etapa e “Nova informação”. Cada card fica
  na posição em que estava, o que saiu do servidor sai e o novo entra na posição do
  servidor, sem trocar a página nem os filtros; com Analisar/Verificar/Arquivar aberto a
  consulta espera. (Até a `2026111647` só os cards de formulário eram trocados, e o card
  de aviso da saída ficava parado no estado anterior.) O card de **acompanhamento** da saída **não** mostra a
  etapa atual (“Etapa N de M · Análise — Fulano” saiu na `2026111654`): só os três
  selos do fluxo e o Detalhes, onde está o mapa com as etapas. **Dentro do modal** (Análise e Verificar) o que é novo ganha o selo laranja
  **Nova** (`lib/SeloNovo.svelte` + `lib/novidades.ts`, `ehNovo()`): `caixa_historico` e
  `analise_resultado` devolvem `vistoanterior` (`informes::visto_anterior()`, lido
  **antes** de marcar a leitura: `vistoem` e `ultimoreenvioid`); os campos do snapshot e
  os itens da check-list guardam `alteradoem` (gravado por `salvar_campos_acompanhante()`
  quando o valor ou o upload muda e por `tarefas::checklist_atualizar()` quando a marcação
  muda) e as informações acrescentadas vêm com `reenvioid`. O Verificar só monta o bloco
  de Reenvios depois de `caixa_historico`, para a leitura das informações não apagar a
  marca anterior antes do tempo. O selo é das
  informações **ainda não lidas**: `local_gestaoacademica_informe_reenvio_visto`
  (`informeid`, `userid`, `ultimoreenvioid`, única por informe + usuário) guarda
  até onde cada um leu, e `informes::marcar_reenvios_vistos()` é chamado ao abrir
  o diálogo (`informe_reenvio_listar`), o detalhe (`caixa_historico` do informe e
  `informe_detalhar`) e depois de reenviar — aí o selo some.
- **Check-list no fluxo**: `_enquete.informemodalidadeid` guarda a modalidade escolhida e
  `_enquete.checklist` o snapshot `[{ordem, texto, cumprido}]`. As funções são
  **comuns às modalidades que usam check-list** (informe, aviso e enquete) e moram
  em `tarefas`: `checklist()`, `normalizar_checklist()`,
  `pode_marcar_checklist()` (via `tarefas::pode_concluir()` com
  `tipo = analise`) e `checklist_atualizar()`. Quem marca é **somente o
  responsável pela etapa de análise atual**: concluídas todas as análises o
  registro está **analisado** e a check-list fecha — o responsável pelo
  arquivamento já não altera os itens. A ação da API é `checklist_atualizar`
  (sem sufixo de modalidade): altera apenas o `cumprido` (o texto vem do
  snapshot, ordem desconhecida é ignorada), recusa etapa encerrada
  (`erro_checklist_nao_permitida`) ou registro sem itens (`erro_checklist_vazia`)
  e audita a contagem de itens cumpridos.
  **Informe: uma marcação por participante.** No informe cada item tem um
  checkbox para **quem encaminhou** (`_enquete.usermodified`) e um para **cada
  analista** do fluxo (etapas `analise` do snapshot, um por pessoa — quem
  encaminhou e também analisa tem um só, com os dois papéis). O snapshot grava
  `marcas` (`{"<userid>": true}`) por item e `tarefas::checklist()` devolve
  `marcas: [{userid, nome, papel, marcado, propria}]`, com `cumprido` = **todas
  marcadas** (item **feito**); snapshot antigo sem `marcas` vale como marcado
  por todos quando já estava cumprido. Cada um altera **só a própria** marcação
  (`checklist_atualizar` com `{ordem, marcado}`): o analista na **Análise**
  (etapa de análise atual, como antes); a marcação de quem encaminhou
  (`tarefas::pode_marcar_checklist_criador()`, leitura por `checklist_obter`)
  fica no diálogo **Ver formulário** da Caixa (`VerFormulario.svelte`). O **aviso** continua
  com a marcação única do analista. O CSV do informe segue `[{ordem, texto,
  cumprido}]`, sem as marcações.
  O componente único é `frontend/src/lib/ChecklistInforme.svelte`,
  usado editável **só na Análise** e somente leitura no Arquivo, na Caixa, no
  detalhe e no Relatório, com o texto cumprido riscado e a contagem "N de M".
  No **modal de Análise/Arquivo do formulário** (`ConteudoModalFluxo`) e no
  **Verificar** da Caixa a check-list é montada com `mostrarPapel={false}`: o
  nome de quem marca aparece **sem** o papel entre parênteses ("(Acompanha)",
  "(Analista, você)").
  A **modalidade de check-list** é escolhida na modalidade de formulário (o informe a herda), na
  modalidade de enquete (a enquete a herda, `_enquete_modalidade.informemodalidadeid`, passo
  `2026111622`, `enquetes::checklist_da_modalidade()`; marcada pelo analista na Análise, com a coluna
  **Check-list** na lista de modalidades) e na
  modalidade de aviso (o aviso a herda, `_publicacao_modalidade.informemodalidadeid`, passo `2026111620`,
  `publicacoes::checklist_da_modalidade()`) pelo `SeletorChecklist.svelte`, que lista as
  mesmas modalidades de `informe_modalidade_listar` **pelo nome, sem o código**, e mostra
  a prévia dos itens; nos dois casos a modalidade é opcional.
- **Anexo**: `ajax/upload.php` recebe o arquivo por `multipart/form-data`
  (`sesskey` + `arquivo`), valida extensão/tamanho e devolve `{ok, draftitemid}`.
  O arquivo só sai do rascunho na gravação do informe; sem rascunho o informe é
  gravado sem anexo e `arquivo_info()` devolve `null`. `lib.php` serve o anexo
  por `pluginfile.php` com a mesma autorização do registro (`informes::pode_ver`:
  gestão, criador ou participante do fluxo). A escolha do arquivo na tela segue
  o seletor padrão do §6 (`.gs-anexo`), com a prévia de envio e o botão Remover.
- **Telas**: a configuração do fluxo saiu do **Informe** e ganhou atalho
  próprio na Gestão, **Modalidade de fluxo, check-list e legenda** (fluxo
  `informefluxo`), com as três etapas **Modalidade de fluxo**, **Modalidade de
  check-list** e **Legenda**; o atalho **Informe** fica só com a etapa
  **Informe** e a **Modalidade de informe** ganhou o atalho **Modalidade de informe**, com a etapa única do cadastro dela (sem seletor de etapas).
  `InformeTipoForm.svelte` monta a fila (análises em ordem + arquivamento por
  último) e, após o arquivamento, bloqueia novas tarefas;
  `ModalidadeChecklistInformeForm.svelte` cadastra a modalidade (nome, código Modalidade_de_check-list_
  somente leitura e as linhas de item, com Acrescentar/Remover) e
  `ListaModalidadesChecklistInforme.svelte` lista as modalidades com Editar/Excluir;
  no **fim de cada etapa do Novo** fica a lista dos registros dela (tipo,
  modalidade de check-list e legenda no atalho novo; modalidade de
  informe e informes no Informe) e o **Upload em massa** segue a etapa
  ativa;
  `InformeModalidadeForm.svelte` cadastra a modalidade de informe (nome, descrição em
  textarea, Título `Modalidade_de_formulário_`, **modalidade de fluxo** em dropdown obrigatório
  — só o nome, sem o código — e os **campos do informe**, cada linha com o nome e
  o seletor de tipo — Texto (textarea), Linha (input), Número, Upload, Data,
  **Unidades didáticas, ementas e conteúdos curriculares** (tipo `curricular`: três
  multisseletores em cascata, `lib/SeletorCurricular.svelte`; o envio manda o JSON
  de ids, `informes::curricular_do_valor()` valida a cascata e o snapshot grava o
  texto legível em `valor` mais os ids em `curricular`, usados na edição) ou
  Legenda (lista suspensa das legendas da **categoria herdada** pelo campo;
  sem categoria escolhida, todas as categorias de informe), com a **contagem
  das legendas de informe** logo abaixo do título da etapa — e aviso quando não
  houver nenhuma; com campo do tipo `legenda` a modalidade **não é salva** sem
  ao menos uma legenda de categoria de informe,
  `erro_modalidade_informe_sem_legendas`, regra também na importação CSV). A
  linha da Caixa mostra a sigla de cada legenda do informe em selo próprio
  (`Legenda INF`), a partir de `informes::siglas_legendas()`, e a coluna
  `legendas` do CSV leva as mesmas siglas separadas por `|` — **só leitura na
  importação**, porque o informe importado entra sem os campos da modalidade. A
  tabela de informes tem a coluna **Legenda**, com a sigla de cada legenda do
  registro em selo (`informe_listar` devolve `legendasiglas` de
  `informes::siglas_legendas()`, com filtro por coluna). O **Exportar CSV não
  tem seletor de legenda**: sai sempre com todos os informes e todas as siglas.
  O recorte `csv::exportar('informe', ['legendas' => [...]])` continua aceito
  pelo serviço, sem uso na tela. E
  `ListaModalidadesInforme.svelte` lista as modalidades com descrição, modalidade de fluxo e
  campos na tabela, **paginados de 5 em 5**, com **Exportar CSV**, Editar e Excluir;
  `InformeForm.svelte` escolhe a **modalidade de informe** (sem dropdown de
  modalidade de fluxo: ela vem da modalidade de informe) e logo abaixo mostra a **modalidade de fluxo
  herdada** com as tarefas e os responsáveis, como a nova enquete; monta os
  campos conforme o tipo — todos **obrigatórios** —, faz o upload e encaminha por
  `DialogoConfirmacao`. A seção **Acesso** oferece os mesmos selects — modalidade de
  informe (modalidade de fluxo e campos) e modalidade de check-list —, **sem o campo
  Descrição** e com os campos da modalidade obrigatórios.
  `ListaTiposInforme`, `ListaModalidadesChecklistInforme`, `ListaInformes`, a Caixa,
  a Análise, o Arquivo e o Relatório mostram `modalidade`, descrição, anexo e
  check-list, quando houver; informe não tem perguntas/modalidade de enquete nem
  respostas. As quatro etapas têm entidade em `csv::ENTIDADES` (`fluxo_tipo`,
  `informe_modalidade`, `informe_modalidade_texto` e `informe`, §16); as duas etapas de
  legenda **não** têm CSV e o anexo não trafega no CSV.
- **Detalhes da modalidade de fluxo**: `ListaTiposInforme` abre o `DetalhesDrawer`
  (reuso do drawer do tipo de enquete, via `enquete_detalhar` na mesma tabela)
  com descrição, fila de tarefas e histórico de auditoria da entidade
  `fluxo_tipo`. Só leitura; editar e excluir continuam na própria lista.
- **Editar e excluir informe**: o Editar abre a etapa com os **mesmos campos do Novo** — a modalidade de informe e a modalidade de check-list continuam sendo dropdowns (pelo Título) e os campos da modalidade podem ser corrigidos; `informes::atualizar()` recopia os campos da modalidade e só recopia a check-list quando ela muda (sem mudança o snapshot mantém o que já foi marcado). O fluxo já copiado não muda.
- `ListaInformes` tem **Editar** (abre a etapa
  Informe com o registro carregado) e **Excluir** (confirmação do §8). Na
  edição só **descrição** e **anexo** mudam: `informes::salvar()` com `id`
  preserva código, tipo, modalidade de check-list, criador (`usermodified` é a coluna
  que o detalhe e o mapa do fluxo mostram como origem) e as etapas já copiadas;
  sem `draftitemid` o anexo atual fica, e com rascunho ele substitui.
  `informes::excluir()` apaga
  o anexo da área de arquivos e delega a limpeza de caixas, movimentos,
  pareceres e etapas para `enquetes::excluir()`, recusando registro de outra
  modalidade (`erro_referencia_invalida`).
- **API**: `fluxo_tipo_listar`, `fluxo_tipo_salvar`, `fluxo_tipo_excluir`,
  `informe_modalidade_listar`, `informe_modalidade_salvar`, `informe_modalidade_excluir`,
  `informe_modalidade_texto_detalhar` (o detalhe dos Cadastrados, com a modalidade de fluxo,
  as colunas, os campos e os **perfis** que veem a modalidade na escolha),
  `informe_proximo_codigo` (campos `tipo`, `modalidade` e `informe`),
  `informe_listar`, `informe_detalhar`, `informe_salvar` e `informe_excluir` (as
  leituras com `view` — exceto `informe_listar`, da gestão, com `manage` —, as
  gravações com `manage`). `checklist_atualizar`
  fica **sem capability** no mapa: a autorização é a etapa atual do fluxo (§15) e
  a gravação entra na trilha de auditoria com a contagem de itens cumpridos.

### Legendas

- **Modalidade de legenda**: cadastro próprio (tabela
  `local_gestaoacademica_legenda_categoria`, código `Modalidade_de_legenda_` +
  4 números) com **Título** (editável no modal de confirmação), **Sigla** e
  **Descrição** opcionais. Cada legenda pertence a **uma categoria**
  (`_legenda.categoriaid`, obrigatório). As categorias de **sistema** têm um
  `tipo` fixo — **Motivos de ausência** (`motivoausencia`) e **Fatos
  observados** (`fatoobservado`) — criado na instalação e no upgrade
  (`legendas::garantir_categorias_padrao()`); renomear o título não muda os
  fluxos. A lista de presença usa as legendas da categoria de **motivos de
  ausência** e o diário de instrução as da categoria de **fatos observados**
  (`legendas::listar()`, que mapeia serviço → tipo). As marcações
  `motivoausencia`/`fatoobservado` da legenda são **derivadas** da categoria na
  gravação; a legenda de qualquer outra categoria (inclusive as antigas sem
  categoria) é usada pelo **informe**, sem escolha de serviço na tela.
  **Categorias restritas (fixas)**: **Acontecimentos pessoais** (`acpessoais`) e
  **Acontecimentos profissionais** (`acprofissionais`), em `legendas::TIPOS_RESTRITOS`,
  criadas (ou adotadas pelo título) em `garantir_categorias_padrao()` (passo
  `2026111618`); não são excluídas e o tipo não muda. As legendas delas servem ao
  formulário, mas **não** entram no "todas as modalidades" do campo de legenda
  (`titulo_na_categoria(…, 0)` e a tela filtram `categoriarestrita`): o campo precisa
  escolher a categoria. Desde a versão `2026111833` **não há restrição própria de perfil
  nem de fluxo** (saíram `PERFIS_RESTRITOS`, `legendas::validar_uso_restrito()` e
  `erro_legenda_restrita_perfis`/`_fluxo`): a modalidade de formulário com campo dessas
  categorias só grava com a opção **Informações pessoais** marcada
  (`erro_legenda_restrita_pessoal`), revalidado no envio de cada formulário novo
  (`informes::validar_modalidade_restrita()`); quem lê o conteúdo é a regra das
  informações pessoais (acompanhante + perfis da modalidade, §11 Informes).
  Categoria em uso por legenda não pode ser excluída
  (`erro_categoria_legenda_em_uso`). A lista de presença e o diário avisam no
  formulário quando a categoria do seu serviço não existe. A categoria não tem
  CSV; a legenda leve a coluna `categoria` no arquivo.
- **Etapa**: **Legenda** (Legenda_) é a etapa do atalho **Modalidade de fluxo,
  check-list e legenda** (fluxo `informefluxo`), no mesmo drawer. O cadastro de
  **Ação** saiu da Gestão e o slot dos avisos usa a lista fixa do código
  (§Aviso). A
  legenda não pertence mais a um tipo e **não escolhe serviço**: a categoria
  define o uso — **Motivos de ausência** alimenta a lista de presença,
  **Fatos observados** alimenta o diário e qualquer outra categoria (inclusive
  as antigas sem categoria) alimenta o **informe**. A tela tem só categoria,
  descrição, arquivado e a sigla opcional de até 8 caracteres. Na modalidade de
  informe, o campo do tipo legenda escolhe a **modalidade da legenda** que ele
  herda (`categoriaid` no campo; vazio = todas as categorias de informe).
- **Campos**: a legenda não pede **Nome nem Descrição** na tela: o código Legenda_
  é o rótulo (o serviço grava o código como nome no cadastro novo e preserva o
  nome antigo na edição) e a coluna `description` fica só para o CSV.
- **Tabela**: `local_gestaoacademica_legenda` (name, code, sigla, description e
  uma coluna por serviço: `motivoausencia` = **Lista de presença**,
  `fatoobservado` = **Diário de instrução**, `informe` = **Informe**,
  `acompanhamentodiscente` e `acompanhamentodocente`; o mapa serviço → coluna é
  `legendas::SERVICOS`).
  A `_legenda_tipo` e a coluna `tipoid` saíram
  do schema (versão `2026102867`), com backfill das marcações a partir dos
  fatos do diário e dos motivos de ausência já gravados.
- **Códigos**: `Legenda_` + 4 dígitos crescentes, **gerados pelo servidor**; a
  edição preserva o gravado.
- **Serviço** (`classes/local/servicos/legendas.php`): `salvar()` recebe
  `servicos` (lista das chaves) e exige ao menos um
  (`erro_legenda_uso_obrigatorio`; o catálogo é `legendas::SERVICOS`), e a sigla
  passa por `comum::sigla()` (`erro_sigla`); `listar($servico)` filtra pelo
  serviço e é o que alimenta a lista de presença (`listas_presenca::legendas_motivo()`,
  `lista_presenca`), o diário de instrução (`diario` — a gravação do diário
  revalida a coluna do serviço) e o **campo de legenda da modalidade de
  informe** (`informe`); `titulo_marcado($titulo, $servico)` diz se um título
  (código Legenda_) é de legenda do serviço e `titulo_na_categoria($titulo,
  $categoriaid)` confere a **categoria herdada** pelo campo (0 = qualquer
  categoria de informe), e é o que `informes::validar_valor_campo()` usa
  (`erro_modalidade_informe_legenda`), e
  `sigla_do_titulo($titulo)` devolve a sigla gravada (o snapshot do campo de
  legenda guarda **título e sigla**).
  Chave desconhecida é recusada com `erro_referencia_invalida`. A legenda não é citada por
  outro cadastro, então excluí-la não tem cascata.
- **Telas**: `LegendaForm.svelte` cobre a etapa (sigla, título somente
  leitura e as cinco checkboxes de serviço) e `ListaLegendas.svelte` é a lista
  embutida no fim dela, com as colunas **Título**, **Sigla** e **Serviços**, um
  filtro por **serviço** na linha de filtros da tabela (que também recorta a
  exportação: o `BotaoExportar` de `LegendaForm` envia
  `csv::exportar('legenda', ['servico' => ...])`), Editar e Excluir confirmado.
  **CSV**: a **legenda** é entidade de `csv::ENTIDADES`
  (`tipo,id,codigo,descricao,sigla,lista_presenca,diario,informe,acompanhamento_discente,acompanhamento_docente`,
  com `Sim`/`Não`), com
  **Exportar CSV** na lista e **Upload em massa** na etapa. O arquivo tem as
  mesmas colunas da tela: o nome é o próprio código e não há descrição.
- **API**: `legenda_listar` (com `uso` opcional) e `legenda_proximo_codigo`
  (`view`); `legenda_salvar`/`legenda_excluir` (`manage`); a trilha grava
  `legenda` (§10). A legenda não tem detalhe próprio: a lista embutida mostra
  as colunas e a edição abre o mesmo formulário.
- **Privacidade**: a tabela entra em `TABELAS_COM_USUARIO_MODIFICADOR` (não tem
  `userid`), com metadados e exportação próprios
  (`privacy:metadata:local_gestaoacademica_legenda`).

#### Metodologia didática

- **Atalho**: **Metodologia didática** (`lightbulb`), no grupo **Cadastros** da
  home da Gestão, só com `view` — não tem seção **Acesso**.
- **CSV**: a etapa tem **Exportar CSV** e **Upload em massa** próprios
  (`csv::ENTIDADES` → `metodologia`, cabeçalho
  `tipo;nome;codigo;sigla;descricao;passos`), como as demais etapas.
- **Etapa única** (fluxo `metodologia`): `MetodologiaForm.svelte` com **sigla**
  (opcional, até 8 caracteres), o **Título** (`Metodologia_` + 4 números
  crescentes, **editável** — a exceção do §6, no modal de confirmação) e o
  **passo a passo**, que recebe **código HTML** e aparece na hora em **Prévia do
  passo a passo**. A etapa **não pede Nome nem Descrição**: o Título é o rótulo,
  o nome nasce com o código e a descrição gravada é preservada na edição (§6). A lista
  de cadastrados fica **embutida no fim do formulário Novo**
  (`ListaMetodologias.svelte`), com **Detalhes** (somente leitura), Exportar CSV,
  exclusão em lote, Editar e Excluir confirmado. A sidebar tem **Novo** e **Upload
  em massa** (§13).
- **Passo a passo em HTML — allow-list (§6 e §9)**: o campo é conteúdo de
  autoria da gestão, mas **nunca é gravado nem exibido cru**. A lista de tags e
  atributos existe **duas vezes, espelhada**: `metodologias::sanitizar_passos()`
  no servidor (aplicada em `salvar()`, portanto também no CSV e no Upload em
  massa) e `frontend/src/gestao/htmlSeguro.ts` (`sanitizarHtml()`), usada na
  prévia do formulário e no detalhe. Tag fora da lista é **desembrulhada** (o
  texto fica) e as perigosas (`script`, `style`, `iframe`, `object`, `embed`,
  `svg`, `form`, `input`, mídia...) saem inteiras; de atributo só ficam `href` e
  `title` do link, e o `href` precisa ser `http`, `https`, `mailto`, âncora
  (`#…`) ou caminho interno — `javascript:`, `data:` e `vbscript:` saem, inclusive
  disfarçados com espaço/caractere de controle no meio. O que foi removido
  aparece num `Alerta` (`tom="aviso"`, `papel="status"`) na prévia. Mudar
  a lista exige mudar **os dois lados**; a prévia mostra o que a gravação
  guarda, e `metodologia_salvar` devolve `passos` já filtrado para a tela se
  corrigir depois de salvar.
- **Detalhe em cards**: o `DetalheMetodologia` mostra Título, Descrição, Sigla,
  Arquivado, Criado em e Alterado em nos cards de identificação (`DetalheCards`) e o
  **Passo a passo** (a imagem) num card próprio na largura toda, antes da trilha.
- **Detalhe somente leitura** (`DetalheMetodologia.svelte`): drawer da direita,
  não modal (§12), aberto pelo **Detalhes** da lista e elevado ao App como o do
  diário — guarda o gatilho e devolve o foco; o Esc em camadas fecha o detalhe
  antes do drawer esquerdo. Mostra o Título, a sigla, as datas, o **passo a
  passo renderizado** (pelo mesmo `sanitizarHtml()`, com aviso do que um
  registro antigo trazia de fora da lista) e o histórico de auditoria da
  entidade `metodologia`.
- **Tabela**: `local_gestaoacademica_metodologia_didatica` (name, code, sigla,
  description, **passos** com o HTML, timecreated/timemodified/usermodified), com
  índice único em `code`.
- **Serviço** (`classes/local/servicos/metodologias.php`): `proximo_codigo()`
  (Metodologia_), `listar()`, `detalhar()`, `salvar()` e `excluir()`. `salvar()` grava o
  código informado (inclusive na edição), usa o próximo `Metodologia_` quando o campo vem
  vazio, grava o código como nome no cadastro novo (`nome_do_codigo`) e valida a
  sigla por `comum::sigla()`. A exclusão não tem cascata: a
  metodologia não é citada por outro cadastro.
- **API**: `metodologia_listar`, `metodologia_detalhar` e
  `metodologia_proximo_codigo` (`view`); `metodologia_salvar` e
  `metodologia_excluir` (`manage`), com auditoria na entidade `metodologia`.
- **Privacidade**: a tabela entra em `TABELAS_COM_USUARIO_MODIFICADOR` (não tem
  `userid`), com metadados próprios
  (`privacy:metadata:local_gestaoacademica_metodologia_didatica`).

#### Designação

- **Atalho**: **Designação** (`UserGraduateOutline`), no grupo **Cadastros** da home da Gestão,
  só com `view` — não tem seção **Acesso**.
- **Etapa única** (fluxo `docencia`): `DocenciaForm.svelte` com o **Título**
  (`Designação_` + 4 números, editável no modal de confirmação), o **docente**
  (usuário do Moodle — o seletor lista **só quem pertence a algum grupo**, pela
  união do `userids` dos grupos: `usuarios_buscar` com `emgrupo`; na edição o
  docente já gravado continua na opção), as **unidades didáticas**, as **ocupações**, os
  **setores**, as **certificações** e os **perfis por competências** em multiselect
  (ocupações, setores, certificações e perfis opcionais — `certificacaoids` e `perfilids`
  em JSON no card **Ocupações, setores e certificações**) e a **vigência**
  (início e término; o término vale até o fim do dia). A lista de cadastrados fica
  **no fim do formulário Novo** (`ListaDocencias.svelte`), com **Exportar CSV**,
  exclusão em lote, Editar e Excluir confirmado (§13) e as colunas de unidades,
  ocupações e setores.
- **Para que serve**: `docencias::unidades_em_vigor($userid)` é a lista que
  habilita os eventos do **diário de instrução** e define os **docentes
  designados** que recebem a lista de presença (na lista ela não libera a
  seleção do evento);
  `docencias::tem_ocupacao($userid, 'Docente' | 'Técnico acadêmico')` é o que define o
  **perfil de acesso** (a ocupação da designação vigente), com ou sem unidade escolhida — vale da data de início até o fim do dia do término.
  Os perfis **acumulam**: `autorizacoes::perfis_do_usuario()` devolve todos os do
  usuário (gestor, docente — designação vigente para a ocupação **Docente** —, técnico
  acadêmico — ocupação **Técnico acadêmico** — e discente para quem está em **turma
  cadastrada e vinculada a um curso**, somado aos demais perfis), `autorizacoes::do_usuario()` devolve a **união** das chaves deles e a
  home mostra todos os perfis designados (ex.: “Docente + Técnico acadêmico”) pelo card **Perfil de acesso**
  (`frontend/src/lib/PerfilAcesso.svelte`, o mesmo na Gestão, na Caixa e no Relatório); a home da Gestão também segue a matriz: sem `view`
  ela abre na gestão restrita com os serviços que a matriz liberou e, se um
  cadastro/currículo estiver liberado, abre completa com os atalhos filtrados —
  sem designação em vigor na unidade didática do evento, o evento aparece com o
  selo **Sem designação** (§1).
- **Tabela**: `local_gestaoacademica_docencia` (title, userid, `unidadeids`,
  `ocupacaoids` e `setorids` em JSON, datainicio, datafim,
  timecreated/timemodified/usermodified), com índice único em `title`.
- **Serviço** (`classes/local/servicos/docencias.php`): `proximo_codigo()`
  (Designação_), `listar()`, `detalhar()`, `salvar()`, `excluir()` e
  `unidades_em_vigor()`. `salvar()` grava o Título informado (vazio gera o
  próximo no cadastro novo e preserva o gravado na edição), exige o docente; as unidades
didáticas, as ocupações e os setores são opcionais e, quando vêm, são
  validados pelo Título (listas vazias são aceitas) e recusa término anterior ao início; a exclusão não tem
  cascata. `listar()`/`detalhar()` devolvem `ocupacaoids`/`ocupacoes` e
  `setorids`/`setores`, resolvidos em uma consulta por tabela, e
  `unidadesemvigor` (quantas unidades didáticas estão em vigor hoje para o docente).
- **CSV**: a etapa é a entidade `docencia` de `csv::ENTIDADES` (cabeçalho
  `tipo;id;codigo;docente;unidades;unidadesemvigor;datainicio;datafim`), com **Exportar CSV** na
  lista e **Upload em massa** na seção própria do fluxo. O docente entra pelo
  **username**, as unidades por Título (ou `Título#id`) e as datas em
  `dd/mm/aaaa`; usuário, unidade ou data inválida bloqueiam a linha na prévia.
- **API**: `docencia_listar`, `docencia_detalhar` e `docencia_proximo_codigo`
  (`view`); `docencia_salvar` e `docencia_excluir` (`manage`), com auditoria na
  entidade `docencia`.
- **Privacidade**: a tabela entra em `TABELAS_COM_USUARIO_MODIFICADOR` (tem
  `userid` = o docente designado) e em `TABELAS_COM_USERID`, com metadados e
  exportação próprios (`privacy:metadata:local_gestaoacademica_docencia`).

### Diário de aprendizagem

> O antigo **Diário de instrução** (registro com modalidade, fluxo, Caixa, Análise,
> Arquivo, CSV e lista de cadastrados) e a **Modalidade de diário de instrução**
> saíram do plugin (passo `2026111740`): os 174 diários de teste, as tabelas
> `_diario`, `_diario_evento`, `_diario_aluno`, `_diario_fato` e
> `_diario_modalidade` e o fluxo dos registros (`_enquete` da modalidade `diario` e
> as etapas, caixas, movimentos, respostas e pareceres) foram arquivados em
> `moodledata/local_gestaoacademica/migracao/` (GA-07) e descartados; `diario` saiu
> de `enquetes::MODALIDADES`, de `tarefas::MODALIDADES_GESTOR_ATUA`, de
> `csv::ENTIDADES` (com `diario_modalidade`), da Caixa e dos relatórios de fluxo, e a
> chave `diariomodalidade` saiu da matriz. **Não recriar.** As chaves `diario`
> (atalho, Autorizações, `abrir=diario`) e `rel_diario` continuam, com o texto novo.

- **O que é**: o serviço **Diário de aprendizagem** (atalho do grupo
  **Serviços**, `BookOutline`) **edita o cronograma de aprendizagem de cada discente
  presente** nos eventos escolhidos. Não tem modalidade, fluxo, Título, check-list
  nem Upload em massa (`secaoVisivel` só devolve o Novo); a lista de cadastrados é a do
  item **Cadastrados** abaixo.
- **Cursos do seletor**: a **gestão** (`manage`) vê **todos** os cursos acadêmicos
  cadastrados; os demais só veem os cursos em que têm **designação vigente em
  alguma unidade didática do curso** (`diarios::cursos($userid)`: sem `manage`,
  unidades de `docencias::unidades_em_vigor()` → `_curriculo_vinculo` →
  `_curso_vinculo`; sempre sem os cursos arquivados. A tela filtra as agendas do
  `programacao_listar` pela leitura `diario_cursos`); sem curso na lista, a tela
  avisa “Nenhum curso acadêmico tem designação vigente sua…” para quem não é
  gestão.
- **Reprogramação** (versão `2026111767`): evento com reprogramação registrada na lista
  de presença é tratado no diário pela **unidade reprogramada** — `diarios::eventos_validos()`
  e `unidades_dos_eventos()` usam `diarios::reprogramadas()` (designação, papel de docente,
  encontro, ementas e conteúdos oferecidos e o snapshot `unidadeids` gravado), e
  `listas_presenca::eventos_do_mes()` com `diario` calcula `unidadesdocente`/
  `bloqueiodocencia` sobre ela. O curso do Moodle do evento é conferido pelas duas unidades.
- **Escolha dos eventos**: curso → agendas → **matriz agenda × evento**
  (`MatrizSelecaoEventos` com `diario`), com a regra do antigo diário — designação
  em vigor **e** papel de docente no curso do Moodle da unidade (selos **Sem
  designação vigente**/**Sem papel de docente**), o mesmo encontro (mesmo dia,
  início, término e unidade em comum, selo **Outro encontro**), **só com lista de
  presença** no evento (selo **Sem lista de presença**, a tela bloqueia e o serviço
  recusa com `erro_diario_sem_lista`) e **só com cronograma de aprendizagem montado** no
  evento (selo **Sem cronograma de aprendizagem**, a tela **não deixa selecionar**):
  `planos_aprendizagem::eventos_planejados()` marca em lote os eventos que algum
  tópico do plano cita e `eventos_do_mes()` devolve `planejado` mais o `planomotivo`
  (`''` quando está; `'unidade'` quando nenhuma linha do plano cita as unidades do
  evento — `planos_aprendizagem::unidades_com_plano()` — e `'evento'` quando a
  unidade tem plano e nenhum tópico trabalha aquele evento). O card mostra o motivo
  em texto e o atalho **Montar plano**, que abre o serviço
  `gestao.php?abrir=plano&unidadeid=N` já na unidade do evento (`App` passa
  `unidadeinicial` ao `PlanoAprendizagem`, que escolhe o curso da unidade). O
  **Abrir diário de aprendizagem** só habilita com **lista de presença e
  plano em todos os eventos selecionados** (a tela avisa qual dos dois falta), e
  `abrirDiario()` recusa a abertura fora dessa regra. O card mostra
  “N no plano” (discentes com plano gravado, `diarios::contagem_por_eventos()` em
  `eventos_do_mes()`). O selo é **reativo** (versão `2026111765`): o `DiarioForm` passa
  `versao` à matriz, que relê os eventos da semana **sem** o "Carregando" (mesma semana e
  agendas = releitura silenciosa no `MatrizSelecaoEventos`) depois de gravar o diário, ao aviso
  `ouvirPlanoAlterado` (outra aba e a exclusão na lista de cadastrados, que chama
  `avisarPlanoAlterado`) e a cada 30s com a aba visível (e ao voltar à aba).
- **Modal** (“Abrir diário de aprendizagem”): eventos selecionados, o plano
  da turma nos eventos (`PlanoEventosDiario`, leitura) e **todos os discentes da lista
  de presença** dos eventos, **presentes e ausentes** (`diarios::estudantes_do_diario()`
  devolve cada um com `presenca` — `P` presente em ao menos uma lista, `A` só ausente —
  e o `motivo` da ausência "SIGLA — Título"; quem a lista não marca, como a outra
  subturma, fica de fora). O ausente aparece destacado (borda vermelha e selo
  **Ausente · motivo**), o presente com o selo **Presente**, e o plano é gravado para
  todos; a ausência não é gravada no plano, vem da lista.
- **Divergência com o cronograma de aprendizagem da turma** (`PlanoDiscenteDiario.svelte`): o bloco do plano
  de cada discente compara as metodologias, ementas e conteúdos marcados para ele com o
  cronograma de aprendizagem da turma nos eventos (a união das linhas de `diario_plano`). O resumo mostra
  **Diverge do cronograma de aprendizagem da turma (N)** ou **Igual ao cronograma de aprendizagem da turma**; o quadro
  "Diferenças em relação ao cronograma de aprendizagem da turma" lista, por categoria, o que
  está **fora do cronograma de aprendizagem da turma** (`+`, azul) e o que a turma prevê e não foi marcado
  para ele (`−`, riscado em vermelho, também riscado nas linhas do cronograma de aprendizagem da turma). É só
  sinalização da tela: a gravação não muda e a divergência é permitida. Em cada
  discente: **Observações** e **Fatos observados** (legendas da modalidade “Fatos
  observados”) e o recolhível **Cronograma de aprendizagem** (`PlanoDiscenteDiario`) com
  as **metodologias**, **ementas** e **conteúdos** dele no evento e a **situação** na
  unidade, nas ementas e nos conteúdos (só leitura: é automática, ver **Situação
  acadêmica automática** no Cronograma de aprendizagem). Os campos de quem já tem plano gravado vêm do
  gravado; os demais, do cronograma de aprendizagem da turma (a união das linhas). **Salvar plano de
  aprendizagem** (confirmação do §9) grava todos.
- **Tabela** `local_gestaoacademica_plano_discente_evento` (passo `2026111740`): uma
  linha por **evento × discente** (índice único `eventoid, userid`) com `courseid`,
  o snapshot do dia (`data`, `starttime`, `endtime`), `unidadeids` (as designadas de
  quem registrou), `observacao`, `fatolegendaids`, `metodologiaids`, `ementaids`,
  `conteudoids` e `usermodified`. O encontro de vários eventos grava o mesmo plano em
  cada um; regravar atualiza a linha (não duplica). Evento que sai da programação
  leva as linhas (`diarios::remover_eventos()` em `programacao`). Privacidade:
  `TABELAS_COM_USERID` e `TABELAS_COM_USUARIO_MODIFICADOR`.
- **Serviço** `servicos/diarios.php` (classe `diarios`): `validar_eventos()`,
  `dados()` (discentes da lista + plano gravado), `salvar()` (valida cada discente: na lista do evento, presente ou ausente,
  fato da modalidade Fatos observados, ementa das unidades designadas, conteúdo de
  uma ementa escolhida para ele, metodologia cadastrada; `erro_diario_estudante_ausente`),
  `registros()` (a **leitura única** dos relatórios, com os nomes em lote),
  `contagem_por_eventos()` e os helpers `cursos()`, `estudantes()`,
  `estudantes_do_diario()`, `ementas()` e `conteudos()` (este devolve `ementaids`).
- **API**: `diario_dados` e `diario_salvar` (`null` no mapa: a guarda é o serviço;
  `diario_dados` também exige `listas_presenca::pode_ver_estudantes()`), mais as
  leituras `diario_cursos`, `diario_estudantes`, `diario_ementas`, `diario_conteudos`,
  `diario_metodologias`, `diario_plano` e `diario_plano_situacoes`. A gravação audita
  uma linha (entidade `plano_discente_evento`, só contagens).
- **Situação acadêmica no diário** (só leitura desde `2026111766`): cada discente tem o
  recolhível **Situação acadêmica** (`PlanoDiscenteDiario.svelte`) com a unidade das linhas do
  plano e as ementas e conteúdos das unidades dos eventos, em selos, e a nota de que ela é
  atualizada ao salvar o diário. `diario_salvar` recalcula a situação dos discentes gravados
  (`situacoes_academicas::recalcular_eventos()`, dentro da transação) e a tela relê
  `diario_plano_situacoes` depois de gravar. A antiga edição (`diario_situacoes_salvar`,
  `diarios::salvar_situacoes()`) saiu: não recriar.
- **Cadastrados** (versão `2026111760`, só a gestão — `config.podeGerir`): no fim do
  formulário, o card **Diários de aprendizagem cadastrados**
  (`gestao/ListaDiariosPlano.svelte`) lista **um diário por evento** (data e horário,
  evento e agenda, unidades didáticas, nº de discentes, registrado por), paginado de 5
  em 5, com filtros por coluna, **Detalhes** na própria linha (tabela dos discentes:
  observações, fatos, metodologias, ementas e conteúdos), **Exportar CSV** (uma linha
  por discente; a seleção ou a lista filtrada, `baixarCsv`), **Excluir selecionados** e
  **Excluir** confirmados (§8). API `diario_listar` (`diarios::listar_diarios()`, sobre
  `registros()`) e `diario_excluir` (`diarios::excluir_diarios($eventoids)`, apaga o plano
  de todos os discentes nos eventos), ambas `manage`; a exclusão grava **uma** linha de
  auditoria (entidade `plano_discente_evento`, eventos e contagem). Salvar o diário relê a
  lista (`versaoCadastros`).
- **Quem lê o plano**: Perfil cognitivo (`cognitivo::diarios_por_dia()`: fatos e
  metodologias do dia como condições da aula), Diagnóstico discente (metodologias e
  fatos por unidade, o plano do evento no detalhe), Relatório discente (card “Diário
  de aprendizagem”), Relatório docente (eventos em que registrou),
  Dashboard (volume e cruzamento Programação × Plano) e o **Relatório de diário de
  aprendizagem** (sidebar do Relatório detalhado, chave `rel_diario`,
  `relatorios/paineis/PainelPlanoEventos.svelte` sobre `relatorios::resumo_diarios()`,
  no **padrão do relatório de avisos**: bottom navigation fixa só com **Indicadores**
  (rola até o card e fecha o detalhe), os accordions fechados **Filtros, indicadores e
  gráficos** (com o cruzamento Programação × Plano no fim) e **Diários de aprendizagem
  cadastrados** sempre na página, tabela de 5 em 5 com **Selecionar todas** da página,
  **Exportar CSV** — uma linha por discente —, **Relatório em PDF** — uma ficha por
  evento, impressa sozinha por `use:portal` — e, para o Gestor, **Excluir selecionados**
  (`diario_excluir`, confirmação do §8); o **Detalhes** abre o card “Detalhes do diário
  de aprendizagem” embaixo da tabela, fechado pelo próprio botão). O **Cronograma de aprendizagem** (Visualização) mostra, em cada evento do
  tópico, o cronograma de aprendizagem do discente escolhido (observações, fatos, metodologias, ementas e
  conteúdos; `planos_aprendizagem::plano()` devolve `discente` por evento).
- **Formato Moderno**: o botão do evento (`abrir=diario&eventoid=N`) abre o diário de
  aprendizagem com o evento escolhido (strings `ui_programacao_novodiario*`).

### Relatório geral — Relatório de enquetes

A aba **Relatório de enquetes** do **Relatório geral** (`relatorios/RelatorioGeral.svelte`,
componente `relatorios/paineis/RelatorioEnquetesFormulario.svelte`, versão `2026111864`)
lista os **formulários do tipo Enquete** — as linhas de `informes` do `relatorio_listar`
com `natureza = enquete` (leitura com a chave `rel_informe`; sem ela a aba fica vazia). O
filtro principal é a **modalidade de formulário** (`modalidadetextoid`, devolvido por
`relatorios::resumo_informes()`), com situação (aberta, encerrada, arquivada), período de
criação e busca; os indicadores somam enquetes, abertas, destinatários, respostas e a taxa
de resposta. Com uma modalidade escolhida aparece o card **Resultados consolidados**, que
junta as respostas de todas as enquetes filtradas por pergunta (barras nas escolhas, com o
peso no Likert; média/mín./máx. nas numéricas; lista nas abertas). A tabela pagina de 5 em 5,
com Selecionar todas da página, **Exportar CSV** (uma linha por enquete e, abaixo, uma por
resposta) e **Resultados** de cada enquete embaixo da tabela. Somente leitura.
O desenho segue o do **Relatório discente** embutido no Relatório geral (versão
`2026111866`): `gs-md-corpo` com a coluna lateral (`gs-md-lateral`: Filtros e Resumo da
seleção, com a taxa de resposta em `gs-md-progresso`) e a coluna de conteúdo
(`gs-md-conteudo`) com os indicadores clicáveis (`gs-md-indicadores`), as abas
**Enquetes** e **Resultados consolidados** (`gs-md-abas`; a segunda pede a modalidade
quando ela não foi escolhida) e os painéis planos `gs-md-painel` com cabeçalho em caixa
alta.
O filtro **Relacionar com** (versão `2026111867`) usa os relacionamentos que o modal "Nova
enquete" gravou nas perguntas (snapshot do envio): `resumo_informes()` devolve, em cada Enquete,
`relacionamentos` `[{tipo, id, rotulo, ordens}]` (`relatorios::relacionamentos_das_enquetes()`,
rótulos em lote; tipos `caracteristica`, `funcao`, `legenda`, `usuario` — os avaliados —, `curso`,
`unidade`, `ementa`, `conteudo` e `competencia`; cadastro excluído sai da lista). A tela escolhe o
tipo e, opcionalmente, o item (só os presentes nas enquetes da modalidade escolhida): a lista fica
com as enquetes que citam o relacionamento, os **Resultados consolidados** só com as perguntas
dele (`ordens`) e o CSV leva a coluna **Relacionar com**. Os resultados de uma enquete aberta
continuam com todas as perguntas.

### Relatório geral — Psicopedagogia

A aba **Psicopedagogia** do Relatório geral (versão `2026111871`,
`relatorios/paineis/RelatorioPsicopedagogia.svelte`) recebe todas as linhas de `informes` do
`relatorio_listar` (chave `rel_informe`) e mostra só as **visíveis para o perfil Psicopedagogo**:
modalidade de formulário com `psicopedagogo` em `modalidadeperfis` ou formulário com informações
pessoais que gravou o perfil em `pessoalperfis` (snapshot, devolvido por `resumo_informes()`). A
modalidade sem perfil marcado (a antiga "todos os perfis") **não** entra. Sub-abas **Formulários**
(filtros de modalidade, situação e busca, indicadores, tabela de 5 em 5 com seleção, **Exportar
CSV** com uma linha por formulário e uma por campo, e o **Detalhes** com os campos por coluna — o
arquivo dos campos de upload vem de `informes::arquivo_campo_info()` —, ou o
`AvisoConteudoRestrito` para quem não lê o conteúdo) e **Enquetes** (o `RelatorioEnquetesFormulario`
com as enquetes do perfil). Somente leitura.

### Relatórios de fluxo — padrão único (enquetes, formulários, avisos, listas de presença, diários de instrução e de rotina)

**O padrão abaixo vale para os seis relatórios de fluxo — enquetes
(`enquete`), formulários (`informe`), avisos (`publicacao`), listas de presença
(`lista_presenca`), diários de instrução (`diario`) e diários de rotina
(`rotina`) —, listados em `MODOS_PADRAO_AVISO` no `RelatoriosPainel`**. A lista
de presença e o diário de instrução mantêm o **Relatório em PDF** (terceiro item
da bottom navigation, com as fichas do modelo ODT); o diário de rotina ganhou o
seu (`paineis/RelatorioPdfRotinas.svelte` + `paineis/FichaRotinaPdf.svelte`:
curso acadêmico → data do registro → diários, uma ficha por diário com os
registros e os pareceres, A4 deitado, impressa sozinha por `use:portal` +
`gs-imprimindo-fichas`). O detalhe da lista e do diário perdeu a ficha de faltas
e o bloco de impressão (o PDF é o do card). O diário de rotina entra no
relatório principal como o diário de instrução (`MODOS_CARDS`, bottom navigation
com Indicadores, Cadastrados e Relatório em PDF); o `paineis/PainelRotinas.svelte`
é só a tabela de Cadastrados (como o `PainelDiarios`), com a seleção
`rotinasSelecionadas` e o CSV `exportarRotinasCsv()` no pai. Os **Indicadores**
têm todos os recursos do diário de instrução: a barra de filtros (situação,
tipo, período, etapa atual, mais curso acadêmico, legenda, mínimo de registros e
busca — `passaFiltrosRotina()`), os KPIs (`paineis/KpisRotinas.svelte`: diários,
em andamento, arquivados, registros, dias registrados e tempo médio do fluxo), a
**comparação de períodos** (`ComparativoPeriodo`, sobre `baseComparacaoRotinas`),
os gráficos (por tipo, situação, volume mensal, progresso médio do fluxo,
registros por legenda e diários por curso) e os **alertas e gargalos
operacionais** (`AlertasGerenciais` sobre `analiseGerencial`: pendências de 7 e
de 14 dias, etapas com maior concentração de pendências, diários sem registros e
sem curso acadêmico). Para isso `relatorios::resumo_rotinas()` devolve `etapaemt`
e `timeconcluido`, como o resumo dos diários de instrução. O cruzamento com a
programação (`IntegracaoProgramacaoDiario`) fica só no diário de instrução: o
diário de rotina não registra eventos da programação.

**Programação e cursos** seguem o mesmo padrão **de UI** (`MODOS_PADRAO_UI` =
os seis de fluxo + `programacao` e `curso`), sem o que depende de fluxo (não
têm Analisar/Arquivar nem a regra do gestor): card **Indicadores** na página com o accordion **fechado** por padrão,
a bottom navigation (Indicadores, Cadastrados) fecha o detalhe, **Excluir
selecionados** (gestor; `excluir_lote` com `programacao`/`curso`, que levam os
dias e eventos / os vínculos), sem a nota do CSV, e o
**detalhe embaixo da tabela**, sem Exportar CSV nem Imprimir/PDF. O detalhe da
**programação** saiu do drawer da direita: é um cartão `gs-detalhe-pagina` na
página (foco em `painelProgramacaoDetalhe`); o drawer da direita ficou só com a
resposta de enquete. O relatório de cursos ganhou a **seleção de linhas**
(checkbox + Selecionar todas da página, `cursosSelecionados`; o Exportar CSV
leva a seleção) e a **paginação de 5 em 5**. a descrição usa o aviso como
exemplo, e na enquete e no formulário vale o mesmo com `PainelEnquetes`/
`PainelInformes`, `DetalheEnquete`/`DetalheFluxo` e a seleção de cada um
(`enquetesSelecionadas`/`informesSelecionados`). O `tarefasAviso` é lido da
modalidade do relatório aberto e o modal abre em `modoTarefa`.

Nos relatórios com bottom navigation (enquete, formulário, aviso, lista de presença,
diários de instrução e de rotina, programação e curso) os cards de **Indicadores**
(`filtrosIndicadores`, “Filtros, indicadores e gráficos”) e de **Cadastrados**
(“… cadastrados”) são **accordions** (`details.gs-acordeao`, estados
`acordeaoIndicadores`/`acordeaoCadastrados`). O de **Filtros, indicadores e
gráficos** fica **sempre fechado** até o usuário abrir o resumo: nem a troca de
relatório nem o item **Indicadores** da bottom navigation o abrem (o item só rola
até o card). O item **Relatórios** (enquete) / **Relatório em PDF** (lista e
diários) mostra **só** o card dele: Indicadores e Cadastrados saem da página
(`listasFixasVisiveis`) e voltam ao clicar de novo no item ou em Indicadores. Em **todos** eles (`MODOS_CADASTRADOS_FIXOS`: formulário,
aviso, enquete, programação, lista de presença, diários de instrução e de rotina e curso) os dois ficam
sempre na página (Cadastrados depois de Indicadores) e a bottom navigation **não tem
o item Cadastrados**: Indicadores rola até o card dele e o item **Relatórios** (enquete,
lista e diários) abre o card de relatórios **depois** do de Cadastrados, rolando até
ele.

No relatório de **cursos** a bottom navigation tem o item **Relatórios**
(`FileChartBarOutline`, card `#gs-curso-relatorios` no `RelatoriosPainel`): o
`SeletorUnico` **Curso acadêmico** escolhe **um** curso, que carrega o mesmo
detalhe do Cadastrados (`relatorio_curso`, chave `rel_curso`), mostrado numa
página só, com **Imprimir/PDF**, no desenho do modelo
`Relatorio_Curricular_Visual.pdf` (`paineis/RelatorioCurricular.svelte`):
Painel curricular (o título é o nome do curso, com tipo e currículo abaixo) com os quatro KPIs (unidades com as modalidades delas — o
tipo da unidade, com a quantidade —, carga, avaliações por
modalidade, turmas), Identificação do curso em duas colunas (Campo, Informação; o Início do
currículo logo depois do Currículo, sem Situação do vínculo nem Vínculos; a Regra de
avaliação da unidade e a Frequência de referência vêm logo depois da Sigla do
PPC, e a Turma e a Especialidade logo depois do Perfil por competências — elas
saíram de Perfil, turma e especialidade; os blocos Projeto pedagógico e
Perfil, turma e especialidade saíram — a Identificação reúne o que o card mostra
deles), Organização da matriz (a matriz campos curriculares × períodos com o
módulo na cor da unidade e a legenda, como na Matriz do Design, e a tabela com
Período, Campo curricular, Módulo, Unidade, Carga, % da carga, Pré-requisitos
e Avaliações da unidade (também em cada unidade da matriz);
a % da carga horária aparece também em cada período e em cada unidade da
matriz — a antiga Visão por período saiu), Competências do perfil por
competências (as mesmas contas da Matriz do Design: competência, quantidade e
% dos conteúdos do currículo relacionados; `relatorio_curso` devolve
`perfil.competencias` e, no conteúdo, `contextos` e as `competenciaids` herdadas deles;
cada competência tem o accordion fechado **Conteúdos curriculares relacionados** — aberto na
impressão — com cada conteúdo, o contexto ocupacional por meio do qual ele tem a competência
e as unidades do currículo em que aparece, de `contextosdetalhe` `[{id, title, competenciaids}]`
do conteúdo, versão `2026111868`),
Unidades didáticas por período (cada unidade num accordion fechado por padrão,
aberto na impressão; desdobradas no padrão do
Modelo do Design de currículo, sem a descrição da unidade nem a das ementas: dados da unidade — sigla, tipo, campo, módulo,
período, carga e pré-requisitos —, Avaliações da unidade com as ementas
vinculadas e, ementa a ementa, os conteúdos com tipo, natureza e competências;
as ementas são as das avaliações ou, sem elas, as da unidade; `relatorio_curso`
devolve `ementaids` no conteúdo e `unidadeids`/`ementaids` na avaliação), Plano de avaliação (as avaliações do currículo),
Distribuição dos
conteúdos (barras por natureza e por tipo) — no fim do card —
e a observação de
consistência quando o total do resumo difere dos conteúdos listados. Os tipos
do detalhe (`DetalheCursoRelatorio` e afins) moram em `relatorios/tipos.ts`. As
abas do detalhe embaixo da tabela usam o snippet `secaoCursoConteudo(secao)`.
Enquanto o card está aberto o detalhe dos Cadastrados não aparece (os dois usam
`cursoAbertoId`/`cursoDetalhe`); ao voltar ao item, o curso escolhido é relido.

O relatório de **enquetes** (com o card **Relatórios** e o PDF agregado
`FichaEnquetesPdf`/`relatorio_enquetes_agregado`) saiu com o serviço de enquete
(2026111727): não recriar.

No relatório de avisos (`modo = publicacao` do `RelatoriosPainel`) **não há**
Análise nem Arquivo: a bottom navigation tem só **Indicadores** e **Cadastrados**.
O item **Análise e arquivo**, o card dele e o componente `TarefasAviso.svelte`
saíram — o aviso é analisado e arquivado pela **Caixa** (Analisar/Arquivar da
linha) e pela coluna de ações dos **Cadastrados** do próprio relatório
(`PainelPublicacoes`): ao lado de **Detalhes**, **Analisar** (ou **Ver análise**,
já analisada) e **Arquivar** (ou **Ver arquivo**, já arquivada) aparecem só nos
avisos em que o usuário tem a etapa — o mapa `tarefasAviso` do `RelatoriosPainel`
vem de `analise_listar`/`arquivo_listar` (modalidade `publicacao`; com `manage`,
todos) — e abrem o mesmo modal da Caixa (`AnalisesEnquete`/`ArquivoEnquete` com
`embutido`, só o modal; o foco volta ao botão). Não recriar o item nem o card.
O **detalhe do aviso** (card “Detalhes do aviso”, na própria página) **não tem**
o bloco de impressão (`section` “Aviso para impressão”, `.gs-impressao-aviso`)
nem as ações do registro (**Exportar CSV** e **Imprimir/PDF**: o `DetalheFluxo`
do aviso recebe `acoes` vazio; lista de presença e diário mantêm os dois). Clicar
em qualquer item da bottom navigation (Indicadores, Cadastrados) **fecha** o
detalhe do aviso aberto (`alternarCardEnquete` chama `fecharDetalhes()` no modo
`publicacao`). Ao abrir o relatório de avisos, o card **Indicadores** já vem
na página, com o accordion fechado (o `$effect` da troca de modo põe
`cardEnquete = 'indicadores'` e `acordeaoIndicadores = false` nos modos de
`MODOS_PADRAO_UI`; os demais abrem sem card). O card **Detalhes do aviso**
abre **embaixo da tabela de Cadastrados** (snippet `detalheRegistroPagina`,
renderizado depois do `PainelPublicacoes` no modo `publicacao`; lista de presença
e diário seguem com o detalhe acima da lista), e o foco vai para ele. Não recriar.
A barra dos Cadastrados tem ainda **Excluir selecionados (N)** — só para o Gestor
(`config.podeGerir`) e com ao menos uma linha marcada —, ao lado de Selecionar
todas e Exportar CSV: usa a mesma seleção do CSV, confirma pelo
`DialogoConfirmacao` do §8 e chama `excluir_lote` (`tipo = publicacao`, `manage`),
que exclui em uma transação e grava **uma** linha de auditoria com a contagem.
As demais modalidades continuam com os itens Análise de…/Arquivo de… e as abas
internas.

### Diário de rotina

- **Atalho**: **Diário de rotina** (`CalendarEditOutline`), no grupo **Serviços**
  da Gestão, logo depois do Diário de instrução; chave `rotina` nas
  Autorizações (no padrão do docente e do discente) e `rel_rotina` para o
  relatório. Duplica o diário de instrução **sem eventos da programação nem
  discentes**: modalidade própria **`rotina`** em `_enquete.modalidade` e em
  `_fluxo_tipo.modalidades` (`enquetes::MODALIDADES`), com o fluxo completo da
  modalidade de fluxo (Caixa, Análise, Arquivo, Relatório, CSV e Upload em massa).
- **Conteúdo** (pela matriz agenda × evento): 1) a **modalidade de fluxo**; com
  ela aparece o card **Eventos da programação**: 2) o **curso acadêmico** e, escolhido
  o curso, **todas as agendas dele** (`_agenda.cursoid`) ficam marcadas no
  `MultiSelect` desabilitado — a escolha não muda — e a matriz agenda × evento delas
  (`MatrizSelecaoEventos` com `selecaoDias`: a caixa de cada dia do `GradeSemana`,
  cards só de leitura) marca os **dias** do diário, não os eventos. No fim do card,
  **Abrir diário de rotina** (só com dia marcado) abre o modal **Diário de rotina**
  (desenho `gs-fm-*`): um ou mais **registros**, cada um com **uma ou mais legendas**
  da modalidade de legenda **Registros de rotina** (achada pelo título, sem diferença
  de maiúsculas, acentos ou `_`; sem ela o formulário avisa e o serviço recusa,
  `erro_rotina_sem_categoria`), a **descrição** (opcional) e, opcionalmente, a
  **turma** do vínculo do curso (`_curso_vinculo.turmaids`), as **subturmas dessa
  turma** e as **unidades didáticas do currículo** dos vínculos do curso que citam a
  turma. Rodapé: **Limpar** (volta a um registro em branco) e **Encaminhar diário**.
  Subturma ou unidade sem turma é recusada (`erro_rotina_registro_sem_turma`); sem
  dia, `erro_rotina_sem_dias` (no máximo `rotinas::MAX_DIAS`, 62).
- **Discente**: quem tem o perfil discente e não é gestão
  (`rotinas::restrito_as_proprias_turmas()`) só vê — e só grava — os cursos e
  as turmas de que faz parte (`gestor::turmas_do_usuario()`); `rotina_dados`
  já devolve o recorte e `rotina_opcoes_turma`/`salvar()` revalidam.
- **Tabelas**: `local_gestaoacademica_rotina` (`enqueteid`, `tipoid`, `cursoid`,
  `dias` JSON de `aaaa-mm-dd`, passo `2026111624`)
  e `local_gestaoacademica_rotina_registro` (`data`, `descricao`, `legendaid` +
  snapshot `legendatitle`/`legendasigla`, `turmaid`, `subturmaids`/`unidadeids`
  JSON, `sortorder`), passo `2026111613`. Cada registro tem **várias legendas**
  (`legendaids` JSON + snapshot `legendas` [{id, title, sigla}], passo `2026111624`);
  `legendaid`/`legendatitle`/`legendasigla` guardam a primeira e `data` o primeiro
  dia do diário, para os leitores antigos. O payload sem `dias` (CSV) usa as datas dos
  registros como dias; o CSV aceita `legendas` (lista ou `|`) além de `legenda`. A edição (só `manage`) regrava os
  registros e preserva o fluxo; `enquetes::excluir()` limpa as duas tabelas
  (`rotinas::remover_conteudo()`).
- **Modalidade de diário de rotina** (atalho **Modalidade de diário de rotina**,
  `CalendarEditOutline`, grupo **Cadastros**, chave `rotinamodalidade`; fluxo
  `rotina_modalidade`, etapa única, aberto **na própria página** como as demais modalidades, com **Novo** (lista embutida e **Exportar CSV**) e **Upload em massa**; CSV `rotina_modalidade` = `tipo;id;codigo;descricao;tipocodigo;checklist;perfis` + `arquivado`, com a modalidade de fluxo e a check-list pelo Título): tabela
  `local_gestaoacademica_rotina_modalidade` (`title` único `Modalidade_de_diário_de_rotina_`
  + 4 números, `description`, `tipoid` = modalidade de fluxo da modalidade `rotina`,
  `informemodalidadeid` = check-list opcional, `perfis` JSON vazio = todos, `arquivado`),
  passo `2026111668`. Telas `gestao/RotinaModalidadeForm.svelte` (modalidade de fluxo com
  `FluxoTipo`, `SeletorChecklist`, `PerfisModalidade`, `CampoArquivado`) e
  `gestao/ListaModalidadesRotina.svelte`. Serviço em `rotinas` (`listar_modalidades($paraescolha,
  $userid)`, `detalhar_modalidade()`, `salvar_modalidade()`, `excluir_modalidade()` — recusa a
  usada por diário, `erro_modalidade_rotina_em_uso` —, `checklist_da_modalidade()`), espelhando a
  modalidade de aviso. API `rotina_modalidade_listar`/`_detalhar`/`_proximo_codigo` (`view`) e
  `_salvar`/`_excluir` (`manage`, auditadas na entidade `rotina_modalidade`; exclusão em lote por
  `excluir_lote`). **O diário escolhe a modalidade** (1º card do `RotinaForm`, no lugar do
  dropdown de modalidade de fluxo; `rotina_dados` devolve `modalidades` recortadas pelo perfil):
  `rotinas::salvar()` deriva o `tipoid` da modalidade (ignora o do cliente), revalida perfil
  (`erro_modalidade_rotina_fora_do_perfil`) e arquivado (`erro_modalidade_rotina_invalida`),
  grava `_enquete.modalidadeid`/`informemodalidadeid` e o snapshot `checklist` (`cumprido: false`,
  marcado pelo analista; `caixas::enquete_com_checklist()` cobre `rotina`). Sem modalidade — o
  CSV, com `tipocodigo` — o tipo vem do payload, sem check-list. A edição preserva modalidade,
  fluxo e check-list.
- **Serviço**: `classes/local/servicos/rotinas.php` — `categoria()`,
  `legendas()`, `cursos()`, `opcoes_da_turma()`, `listar()`, `detalhar()`,
  `resultado()` (a chave `rotina` de `caixa_historico`, `analise_resultado`,
  `arquivo_resultado` e `relatorio_registro`), `salvar()` e `excluir()`.
- **API**: `rotina_dados`, `rotina_opcoes_turma`, `rotina_proximo_codigo` e
  `rotina_salvar` (`null`: só o registro novo sem `manage`); `rotina_listar`,
  `rotina_detalhar` e `rotina_excluir` (`manage`). Auditoria na entidade
  `rotina`, só a contagem de registros (não as descrições).
- **Telas de fluxo**: a Caixa, a Análise e o Arquivo tratam a rotina como o
  diário — `modoInicial='lista_presenca'` + prop `rotina` — e a lista pede
  `analise_listar`/`arquivo_listar` com `modalidade: 'rotina'` (o parâmetro
  `modalidade` de `caixas::analise_listar()`/`arquivadas()`). Os registros
  aparecem pelo componente único `lib/RegistrosRotina.svelte` (Análise,
  Arquivo, `DetalheFluxo`, `DetalheRotina` e o Relatório).
- **Relatório**: item **Relatório de diários de rotina** na sidebar, painel
  `relatorios/paineis/PainelRotinas.svelte` (atalhos de Análise/Arquivo da
  modalidade, filtros de situação, curso, legenda e busca, registros em
  accordion e Exportar CSV com uma linha por registro), alimentado por
  `relatorios::resumo_rotinas()` em `relatorio_listar`.

## 12. Drawer (assistente lateral)

- **Painel fixo à esquerda** (`.sys-painel`, `z-index: 1050`), largura
  `min(1120px, calc(100vw - 2.5rem))` — largura padrão de **todos** os drawers
  que abrem pelo canto esquerdo, inclusive o do diário de instrução e o de
  avaliação da aprendizagem; só o Design do
  mapa (`gs-drawer-design`) usa `min(1320px, …)` —, fundo `--sys-superficie`, sombra
  `0 20px 45px rgb(15 23 42 / 0.3)`, `role="dialog"`, `aria-modal="true"`,
  `aria-labelledby` apontando para o `h2` do cabeçalho (cada seção tem o seu id,
  ex.: `gs-drawer-titulo`, `gs-arquivo-titulo`, `gs-relatorio-titulo`),
  `tabindex="-1"` e animação de 0,18s
  (respeitando `prefers-reduced-motion`). O fundo escurecido é
  `.sys-painel-fundo` (`z-index: 1040`) e fecha ao clique.
- **Todos** os atalhos da home da Gestão abrem o fluxo **na própria página**
  (contêiner `gs-fluxo-pagina`, sem a classe do drawer, sem fundo escurecido,
  sem focus trap e com **Voltar** no lugar do Fechar); a home de atalhos fica
  oculta enquanto ele está aberto. O drawer fixo permanece só nos modos
  internos/legados.
- O app é montado **direto** no drawer, sem iframe. O detalhe
  (`.sys-painel-direita`, `z-index: 1070`) abre **por cima** do drawer
  esquerdo: os dois podem coexistir; não são mutuamente exclusivos.
- **Relatório de modalidade no painel da página** (`.gs-painel-relatorio`, no
  `RelatoriosPainel`): os seis relatórios (enquete, informe, aviso, lista
  de presença, programação e cursos) abrem ao lado da sidebar, no lugar do
  Dashboard e sem trocar de endereço; a sidebar é a mesma do Dashboard e o
  **primeiro item** (**Dashboard**, destacado por um divisor antes dos
  relatórios) devolve a vista inicial. Não há modal central nesse caminho — o **detalhe** é que abre no
  `.sys-painel-direita`, por cima, com o mapa do fluxo, os pareceres, o CSV e a
  impressão.
- **Botão Detalhes**: o detalhe somente leitura (histórico do fluxo, trilha de
  auditoria, resultado consolidado) é da gestão nas listas de Cadastrados da
  Gestão e das curadorias curriculares, na Caixa e no Arquivo — só com `manage`
  (`config.podeGerir`).
  É **de leitura** em dois lugares: no **Relatório** (enquetes e as respostas,
  informes, avisos e listas de presença — as APIs do detalhe pedem só
  `view`) e na **Análise** das quatro modalidades (o analista vê o Detalhes
  mesmo na aba Analisadas; `caixa_historico`/`analise_resultado` liberam por
  etapa).
- **Cabeçalho do drawer** (`.sys-painel-cabecalho` + `.sys-faixa-escura`): usa a
  mesma faixa visual do `.sys-page-heading` (cor, barra azul-clara, padding, raio e
  sombra). A faixa ocupa **toda a largura** do cabeçalho. O botão **Fechar**
  fica no **canto superior direito**, **sobre/dentro** da faixa escura: o
  cabeçalho é `position: relative` e o botão é `position: absolute` com
  `top`/`right` (ex.: `0.75rem`/`1rem`) e `z-index` acima da faixa. Não usar
  `space-between` nem reservar uma coluna à direita para o botão; ele não fica
  ao lado da faixa. Dê `padding-right` ao título para o botão não cobrir o
  texto e use contraste claro sobre o azul-marinho. Vale para o drawer esquerdo,
  o de detalhes e o de resposta. Não criar cabeçalho de drawer com outra cor,
  sem a barra azul-clara ou com padding menor, nem duplicar o visual fora de
  `.sys-faixa-escura`.
- **Corpo do drawer de detalhes** (`.sys-painel-corpo`): markup
  `<div class="sys-painel-corpo gs-detalhe">`, área rolável (`overflow: auto`,
  `min-height: 0`) com `padding: 1.25rem` em **todos os lados**. O
  `.gs-detalhe` só troca o layout para `display: block` — nunca redefine
  `padding`, para o conteúdo não encostar nas bordas. Não confundir com o corpo
  do drawer esquerdo (`.gs-drawer-corpo`), que é uma **grade** de sidebar +
  conteúdo e tem classe própria; `sys-*` é o corpo simples/rolável e `gs-*` é a
  grade do assistente.
- **Sidebar do drawer (Gestão)**: o corpo é uma grade
  `56px minmax(0,1fr)` no desktop (vira `1fr` no mobile), então a sidebar ocupa
  só a faixa dos ícones. O `.gs-menu` é uma coluna centralizada
  (`gap: 0.35rem`) com **somente ícones**, sem rótulo visível: botões
  quadrados de `2.25rem` (36px), `padding: 0`, com SVG inline de 18px
  (tamanho pela regra `.sys-botao.gs-menu-item svg`, sem classe própria de
  ícone). Ícones: `+` em Novo e upload em Upload em massa (a lista de
  cadastrados é embutida no fim do Novo, sem item próprio).  O nome acessível fica em `aria-label`; o tooltip vem de `data-dica` + `::after` no `:hover`, no `:focus-visible`
  e no **clique** (classe `gs-dica-aberta`, pela ação `dica` de `frontend/src/lib/dica.ts`: abre no clique do botão,
  fecha no segundo clique, no clique fora, no Esc e sozinho após 4s; fundo `--sys-dark`, texto branco, sombra do cartão). O estado ativo usa
  `.gs-menu-ativo` (fundo `--sys-dark`, ícone branco) e `aria-current="page"`.
  Não aumentar os botões, não devolver padding e não exibir o rótulo como
  texto.
  O tooltip precisa ficar em uma camada **acima** do conteúdo do drawer —
  inclusive do controle de escolher arquivo da seção **Upload em massa**
  (`input#gs-csv`, handler `escolher`): aplique `z-index` no `::after` (e
  contexto de empilhamento no item, se necessário) e confira que o `overflow`
  do corpo do drawer não recorta o balão. Esta é a fonte da regra: §17 e §21 só
  apontam para ela. **Com texto** o balão é outro: `use:dica={'…'}` cria um
  `.gs-dica-flutuante` no `<body>` (posicionado abaixo do botão, fechado na
  rolagem), porque os atalhos da home da Gestão ficam em colunas com rolagem
  horizontal e recortariam o `::after`. Hoje os **atalhos do grupo Cadastros**
  vão além: usam `use:dica={{ texto, aoAbrir }}` e a ação `dica` é **dona do
  clique** — o **primeiro clique só mostra o balão** com a descrição curta do
  cadastro e o **segundo clique abre o drawer** (`aoAbrir`), sem `onclick` no
  botão; o clique por teclado (Enter/Espaço) executa a ação direto. Atalho novo
  desse grupo entra como `use:dica={{ texto: '…', aoAbrir: (elemento) =>
  abrir(elemento, '…') }}`.
- **Etapas persistentes (Gestão)**: o seletor de etapas e a barra
  **Voltar/Próximo** ficam no corpo do drawer, acima do conteúdo da seção, e
  aparecem nas duas seções do menu lateral — **Novo** e **Upload em massa**. A barra fica **à direita** e **logo abaixo dos steps**.
  Trocar de seção não esconde os steps; trocar de etapa não troca a seção.
  **Sem seletor nos fluxos de etapa única**: o bloco `.gs-passos` só é
  renderizado com **mais de uma etapa** (`passos.length > 1`). Não têm seletor
  os atalhos de grupo, turma e subturma, os cadastros de base (setor, ocupação,
  perfil e contexto ocupacional, quadro, especialidade, certificação,
  competência, perfil por competências, função cognitiva, modalidade de fluxo,
  check-list, legenda, ação e metodologia didática), os serviços de etapa única
  (lista de presença e diário de instrução), os atalhos de modalidade de enquete,
  de informe e de aviso, os de agenda e de modalidade de horário, os quatro
  atalhos de cursos e projetos pedagógicos e a avaliação da aprendizagem.
- **Sidebar de itens avaliativos**: o fluxo `classificador` usa o drawer padrão do
  canto esquerdo (`sys-painel`) e a sidebar tem um grupo com `role="group"` e
  `aria-label` — **Itens avaliativos** (o classificador, item `list-checks`, e o
  **Upload em massa** das relações, `upload`). O fluxo não tem etapas (`passos`
  vazio) e o App monta cabeçalho, corpo e toast; a tela cuida só do conteúdo e
  recebe `aoErro`/`aoSucesso` (o classificador, também `aoSucesso`).
- **Fluxo com sidebar e sem etapas (livro de notas)**: o fluxo `avaliacao`
  não tem etapas, mas usa a sidebar padrão com **Novo** (a tela
  `AvaliacaoAprendizagem.svelte`, com a lista de livros cadastrados embutida) e
  **Upload em massa** (`livro_notas`); o drawer é o padrão do canto esquerdo
  (`sys-painel`) e a tela recebe `aoErro`/`aoSucesso`.
- **Sem seção Acesso**: nenhum fluxo tem mais o item `acesso` na sidebar — o
  **aviso** foi o último a perder o seu (`AcessoPublicacao.svelte` saiu). Os
  serviços de envio continuam sendo a única parte da Gestão aberta a
  **qualquer usuário logado**: sem `view`, a página, o menu e o cartão da
  principal liberam os serviços (rótulos "Acesso a …") e o drawer abre direto no
  **Novo** do fluxo, sem steps. Não recriar a seção nem o tipo `Secao` `acesso`.
  O **Aviso** segue a regra do informe e da enquete: quem só envia abre o
  próprio **Novo** (`PublicacaoForm.svelte`, que lê só `publicacao_catalogo`,
  `usuarios_buscar`, `estrutura_listar`, `unidade_listar` e
  `publicacao_proximo_codigo`), e o Upload em massa e o card dos cadastrados
  seguem `config.podeGerirPublicacao`. O **Informe** e a **Enquete não têm Acesso** (`AcessoInforme.svelte`
  e `AcessoEnquete.svelte` saíram): quem só envia abre o próprio **Novo**
  (`InformeForm.svelte`/`EnquetesForm.svelte`), e o **Upload em massa** e o
  card dos cadastrados só aparecem com `manage` (`config.podeGerir`;
  `informe_listar` e `enquete_listar` exigem `manage` — sem ele o
  `EnquetesForm` lê o `enquete_catalogo`). Na **enquete**, no **informe** e no
  **aviso** o card dos cadastrados e o Upload em massa também abrem para o
  **técnico acadêmico** com o botão liberado nas Autorizações
  (`autorizacoes::gere_servico('enquete'|'informe'|'publicacao')` →
  `config.podeGerirEnquete`/`podeGerirInforme`/`podeGerirPublicacao`): o
  roteador (`liberada_ao_tecnico()`) libera `enquete_listar`, `informe_listar`,
  `publicacao_listar` e o CSV dessas entidades, e `publicacoes::pode_ver()` e
  `informes::pode_ver()` (anexo incluso) mostram todos os registros a ele.
  Editar, Detalhes e excluir nas listas continuam só com `manage`.
  As leituras que os formulários usam
  (`enquete_catalogo`, `listar`,
  `usuarios_buscar`, `fluxo_tipo_listar`, `informe_modalidade_listar`,
  `informe_modalidade_texto_listar`,
  `informe_proximo_codigo`, `publicacao_catalogo`, `estrutura_listar`,
  `unidade_listar`, `programacao_listar`, `programacao_por_agenda`,
  `lista_presenca_*`) e o rascunho de anexo
  (`ajax/upload.php`) também dispensam capability; a gravação sem `manage`
  aceita **somente o registro novo** pelo Acesso (`enquete_salvar` com
  `entidade=enquete`, `informe_salvar` com `id=0`, `publicacao_salvar` com
  `entidade=publicacao`, `programacao_salvar` com `entidade=programacao` e
  `lista_presenca_salvar` com `entidade=lista` e `diario_salvar`) — cadastrar ou editar etapas
  continua exigindo `manage` e é recusado com 403. Nele os steps e a barra Voltar/Próximo ficam
  escondidos. Os formulários de envio ficam na moldura `gestao/PainelServico.svelte`
  (padrão do formato de curso Moderno, `gs-md-*`: cabeçalho azul-marinho com o
  rótulo "Serviços", o título e o Voltar) e, no corpo, os blocos numerados
  `.gs-acesso*` de `gestao/app.css` e as ações Limpar/Encaminhar, com
  `DialogoConfirmacao`. As regras de preenchimento da
  aviso (tokens, linhas pareadas, prévia e payload) ficam em
  `frontend/src/lib/publicacao.ts`, compartilhadas com
  `PublicacaoForm.svelte` — não recopiar em tela nova. A **programação não tem
  Acesso** (`AcessoProgramacao.svelte` saiu): quem só preenche abre o **Novo**
  (`ProgramacaoCalendario`), que oferece só as `agendaseditaveis`; o **Upload
  em massa** e o card das programações cadastradas são do gestor **e do técnico
  acadêmico** (`programacao::pode_gerir()` → `config.podeGerirProgramacao`), que
  também edita qualquer agenda e usa o CSV da entidade `programacao` (o
  roteador libera `exportar`/`modalidade`/`previa`/`importar` dessa entidade
  por `pode_gerir()`); excluir continua com `manage`. A **lista de
  presença e o diário de instrução não têm Acesso**: quem só envia (sem `view`
  ou na gestão restrita) abre o próprio **Novo** (`ListaPresencaForm.svelte` e
  `DiarioForm.svelte`, sem variante), e o **Upload em massa** e o card dos
  cadastrados no fim do Novo só aparecem com `manage` (`config.podeGerir`;
  `lista_presenca_listar` devolve `listas` só para `can_manage()` e
  `diario_listar` exige `manage`). Não recriar o `variante="acesso"` desses
  dois formulários.
  O **Novo** do diário de quem não tem `manage` usa as mesmas leituras
  (`diario_cursos`, `legenda_listar`, `programacao_listar`,
  `lista_presenca_eventos`, `diario_estudantes`, `diario_proximo_codigo`) e a
  mesma gravação (`diario_salvar`, que sem `manage` só aceita registro novo).
- **Sidebar do drawer (fluxos curriculares da Gestão)**: as mesmas regras de ícones.
  O fluxo de **unidades** tem **Novo** (`+`), **Upload em
  massa** (`upload`) e **Arquivo** (`archive`); o **Design** (`pen-tool`) da unidade
  didática está **oculto** do sidebar (`secaoVisivel('design')` falso no fluxo
  `unidades`; `DesignUnidades.svelte` continua no código). O currículo
  tem **Novo**, **Upload em massa** e **Design**; os atalhos
  de **cursos e projetos pedagógicos** (Modalidade de curso, Novo curso, Projeto
  pedagógico de curso e Vínculo de curso) têm só **Novo** e **Upload em massa** —
  sem Design. Em todos eles a lista da etapa é **embutida no fim do formulário
  Novo**, como no Novo grupo: não existe mais seção Cadastrados.
  **Ementa** e **Conteúdo curricular** (atalhos de etapa única do fluxo de
  unidades) escondem **Design** e **Arquivo**: o mapa e o documento `.odt` são da
  unidade didática.
  Todos os fluxos com
  etapa em `csv::ENTIDADES` têm **Upload em massa** (`upload`, depois de
  Novo) — hoje unidades, currículo e cursos. No fluxo de
  **unidade didática** entra ainda **Arquivo** (`archive`, o último, depois de
  Design — ver §16), que importa o documento `.odt` da unidade.
  A seção **Design**
  esconde os steps do formulário e o título do drawer passa a `Design: <fluxo>`;
  ela tem etapas próprias nos fluxos de **unidade didática**
  (`DesignUnidades.svelte`) e de **currículo** (`DesignCurriculo.svelte`); os
  fluxos de **cursos** e de **avaliação da aprendizagem** não têm Design:
  `secaoVisivel()` esconde a seção (só unidades e currículo têm mapa).
- **Design de unidade didática** (`DesignUnidades.svelte`): **mapa curricular
  interativo** (canvas), não formulário em etapas. Três colunas: **paleta**
  (busca sem acento, atalho `+ Novo` por entidade e itens arrastáveis), **canvas**
  (grafo) e **propriedades** do nó selecionado. Os nós são as cinco entidades do
  currículo (tipo, unidade, ementa, elemento e competência) e as arestas são os
  vínculos reais O **tipo de unidade didática** não é criado nem editado no mapa: as quatro
    categorias fixas criam o cadastro ao salvar a unidade, o nó do tipo aparece
    **somente leitura** e a categoria é escolhida no painel de propriedades da
    unidade (`TIPOS_UNIDADE`)., sempre no sentido tipo → unidade → ementa → elemento →
  contexto ocupacional (`mapa/tipos.ts`, `arestaCanonica()`; o nó do contexto é somente
  leitura, cadastrado no fluxo da estrutura); qualquer outro par é
  recusado com borda vermelha e aviso em `role="status"`. O **tipo de conteúdo
  curricular** (Tipo_de_conteúdo_) não é nó do mapa nem etapa do fluxo: as
  três categorias fixas são escolhidas no próprio conteúdo curricular.
  O canvas é o **[Svelte Flow](https://svelteflow.dev)** (`@xyflow/svelte`, uma
  das duas dependências de UI além do kit — a outra é o ECharts dos gráficos):
  `mapa/CanvasGrafo.svelte` monta o
  `<SvelteFlow>` com `mapa/NoCurriculo.svelte` como nó customizado, os
  `<Controls>` nativos (zoom, ajustar à tela e travar/liberar a edição, com
  rótulos em português via `ariaLabelConfig`) e `mapa/ControleFluxo.svelte`
  como ponte de `useSvelteFlow` para o painel (focar, reposicionar item solto e
  converter o ponto do drop). Pan/zoom, arraste, conexões, mini-mapa, grid e
  controles são da biblioteca; **não** recriar canvas à mão nem duplicar esses
  botões na barra do painel. `base.css` não traz o visual dos controles (isso
  fica no `style.css` da biblioteca): vesti-los pelos tokens do kit em
  `CanvasGrafo.svelte`. Importar `@xyflow/svelte/dist/base.css` (não o `style.css` com tema
  próprio) e vestir o grafo pelos tokens `--xy-*` definidos em
  `CanvasGrafo.svelte` a partir de `styles/theme.css` — nada de hex solto.
  HTML5 DnD traz itens da paleta (soltar no fundo posiciona; soltar sobre um nó
  cria o vínculo) e `onbeforeconnect` normaliza/bloqueia a aresta antes de ela
  existir; a seleção visual usa o `marcador` compartilhado (não reconstruir os
  nós a cada clique) e o Svelte Flow fica com `elementsSelectable={false}`,
  `nodesFocusable={false}` e `deleteKey={null}` (Delete/Esc são do painel).
  O layout hierárquico é `mapa/layoutHierarquico.ts`
  (organizar/centralizar), e as posições vivem só no frontend — `onnodedragstop`
  devolve a posição ao painel.
  Edita nome, descrição e vínculos no painel (também o caminho de teclado, com
  `select` + Adicionar/Remover) e marca o que está pendente até **Salvar
  estrutura**; o rascunho de nó novo só existe na tela até a gravação.
  Grava pelo **mesmo contrato** do formulário, nível por nível e na ordem do
  currículo (`unidade_salvar`, confirmação e auditoria), e recarrega
  `unidade_listar`/`competencia_listar` preservando as posições; excluir usa
  `unidade_excluir` com confirmação (competência só no fluxo próprio).
  A **lista** alternativa (botão Lista) mostra o mesmo grafo em texto, para
  teclado/mobile.
  Atalhos: `Ctrl/Cmd+S` salva, `Delete` remove o item selecionado e `Esc` limpa
  a seleção (capturado no mapa, sem fechar o drawer). A seção Design usa o
  drawer largo (`.sys-painel.gs-drawer-design`).
- **Design de currículo** (`DesignCurriculo.svelte`): mapa completo do
  currículo, na mesma grade de três colunas e com o mesmo canvas
  (`mapa/CanvasGrafo.svelte`), card `mapa/curriculo/NoCurriculoCard.svelte` e
  painel `mapa/curriculo/PropriedadesCurriculo.svelte`. As entidades e regras
  ficam em `mapa/curriculo/tipos.ts`: currículo → vínculo (unidade no
  currículo), vínculo → módulo e período (pai único: o novo
  substitui o anterior), vínculo → vínculo como **pré-requisito** (só no mesmo
  currículo e sem ciclo, via `criaCiclo()`) e avaliação → vínculos + tipo de
  avaliação. Vínculo (unidade, carga horária e cursos), currículo (com data de
  início) e as entidades simples usam os mesmos campos do formulário.
  **Salvar estrutura** grava na ordem do fluxo com as APIs existentes:
  entidades simples (`curriculo_salvar`), vínculos por currículo
  (`curriculo_vinculos_salvar`, lista completa preservando os ids), avaliações
  (`curriculo_salvar` com unidades/tipos, mantendo `quizids` e as unidades sem
  vínculo no mapa) e por fim os pré-requisitos alterados
  (`curriculo_prerequisitos_salvar`, depois de recarregar os ids); ao final
  `curriculo_listar` remonta o grafo preservando as posições. Excluir usa
  `curriculo_excluir` com confirmação e, para o vínculo,
  `curriculo_vinculos_salvar` com as linhas restantes — recusado quando é a
  última unidade do currículo ou quando há mudanças pendentes nele. A lista
  alternativa mostra currículo, vínculos, tipos, avaliações e unidades no
  mesmo grafo em texto. Atalhos, `Ctrl/Cmd+S`, `Delete`/`Esc` e drawer largo
  são os mesmos do Design de unidade didática.
  **Vistas**: a barra tem **Mapa**, **Matriz** e **Lista**. A **Matriz**
  (`mapa/curriculo/MatrizCurricular.svelte`) é uma **tabela HTML somente
  leitura** — **campos curriculares** nas linhas (primeira coluna, o
  `campoid` do vínculo), períodos nas colunas, cada célula com as unidades, a
  **carga horária** e os **pré-requisitos** (a linha e a coluna “Sem campo
  curricular”/“Sem período” entram quando existem vínculos soltos, e o rodapé
  soma a carga por período). O **módulo não é linha**: cada unidade leva a cor
  do seu módulo (`paletaSeries()` do tema, legenda acima da tabela, “Sem
  módulo” neutro) e o nome do módulo vai no `title` e em texto para o leitor
  de tela. A Matriz mostra **um currículo por vez**: o seletor **Curso
  acadêmico** (`SeletorUnico`, lido de `curso_listar`, só os cursos com
  currículo no vínculo do curso; um curso só já entra escolhido) dá o
  currículo pelo `_curso_vinculo.curriculoid`, e o seletor **Currículo**
  aparece quando o curso tem mais de um. Entram só os vínculos ligados ao
  currículo (aresta currículo → vínculo), só os períodos e módulos usados por
  eles, e os seletores não saem na impressão. Abaixo da matriz, o bloco
  **Competências do perfil por competências** lista as competências dos perfis
  dos vínculos do curso (no currículo escolhido) com a **quantidade** e a **%**
  dos conteúdos curriculares do currículo relacionados a cada uma (unidades dos
  vínculos → ementas que as citam → conteúdos dessas ementas, sem repetir; a %
  é sobre esse total), lidos de `competencia_listar` e `unidade_listar`. Ela lê os mesmos `nos`/`arestas` do mapa (nada é
  gravado) e usa `.sys-tabela` com CSS de impressão; a edição continua no Mapa
  e a paleta/propriedades não aparecem nessa vista.
  **CSV da gestão curricular**: cada lista (embutida no fim do **Novo**) tem
  **Exportar
  CSV** (`BotaoExportar.svelte`, com o nome do arquivo da etapa) e os fluxos de
  unidades, currículo e cursos têm a seção **Upload em massa**
  (`UploadMassa.svelte`, no menu do drawer quando `secaoVisivel('upload')`):
  arquivo de exemplo, prévia com colunas e erros, arrastar e soltar, confirmação
  e importação da etapa escolhida. Cada etapa tem a sua entidade em
  `csv::ENTIDADES` (as cinco de unidades, as sete do currículo e as quatro de
  cursos/projetos, em `CSV_CURRICULO`/`CSV_CURSOS` de `curricular/types.ts` — a
  mesma fonte que o App usa no `passoUpload`) e importar incrementa `versao`
  para as listas recarregarem. Os componentes de CSV são os mesmos da gestão de
  serviços (§16) — não duplicar.
- **A Gestão** usa `.sys-painel` à esquerda com essa sidebar e conteúdo à
  direita, para os dezoito fluxos (serviços, modalidade de fluxo, check-list e legenda,
  cadastros, designação, diário de instrução, itens/neuro e curricular). O drawer de **detalhes** abre à direita
  (largura `min(760px, 100vw)`), por cima do esquerdo, e é **não modal**: sem
  backdrop e sem `aria-modal`. Fecha **somente** pelo botão Fechar e pela
  tecla Esc — clicar fora não fecha e o foco não fica preso, então a navegação
  do plugin continua disponível com o detalhe aberto. O Esc é em camadas:
  fecha primeiro o detalhe; com ele já fechado, o Esc seguinte fecha o drawer
  esquerdo. Não recriar o backdrop do detalhe (`.gs-fundo-detalhe`) nem um
  handler de clique fora; o backdrop do drawer esquerdo (`.sys-painel-fundo`)
  não bloqueia o fechamento: o botão Fechar e o clique no fundo do drawer
  esquerdo funcionam com o detalhe aberto, e o detalhe **continua aberto**
  (as camadas são independentes; ele sai só pelo próprio Fechar/Esc). O detalhe
  fecha pelo próprio botão Fechar e pelo Esc. O detalhe é **somente leitura**:
  `DetalhesDrawer.svelte` recebe `config`, `registro`, `aoFechar` e o seletor da
  entidade — `tipo`/`entidade` (estrutura, incluindo a ocupação e o
  contexto ocupacional), `enquete`, `informe`,
  `especialidade`, `competencia`, `programacao`, `publicacao` ou
  `listapresenca` — conforme o fluxo. Não repasse `aoEditar`/`aoExcluir` para
  ele nem recrie o rodapé de ações. Editar
  e Excluir ficam na lista de **Cadastrados**; a exclusão nunca usa
  `window.confirm`, abre `DialogoConfirmacao.svelte` (`<dialog>` nativo).
- **Mapa do fluxo**: `lib/MapaFluxo.svelte` com os passos de `lib/fluxo.ts`
  (`passosDoFluxo()`) aparece em seis lugares:
  `DetalhesDrawer.svelte` (Gestão, entre os campos da enquete e a
  lista de grupos), `CaixasEnquete.svelte` (drawer **Detalhes** da Caixa), os detalhes de `AnalisesEnquete.svelte` (modal
  central; no informe, no aviso e na lista de presença, o drawer **Detalhes**)
  e `ArquivoEnquete.svelte`, no lugar da antiga lista “Fluxo”, o
  relatório de informe e o registro (lista de presença/aviso) em
  `relatorios/RelatoriosPainel.svelte`.
  - Dados: `enquete_detalhar`, `caixa_historico`, `analise_resultado`,
    `arquivo_resultado` e `relatorio_registro` → `etapas`, `etapaatual`,
    `criadopor` e `timecreated`.
    O mapa monta origem (criador) + uma etapa por `_enquete_etapa`, com
    responsável, situação (Concluída/Etapa atual/Aguardando) e data de
    conclusão. Tipo e modalidade **não** têm mapa na Gestão: mostram a
    fila de tarefas do tipo.
  - **Detalhe em tabela**: no `DetalheFluxo` de **todas** as modalidades
    (enquete, informe, aviso, lista de presença e diário de instrução) o mapa usa
    `formato="tabela"` — o mesmo `MapaFluxo`, com os mesmos passos, numa
    tabela do kit (`Table`/`TableBodyRow` + `.sys-tabela`: #, Etapa, Tipo,
    Responsável, Situação em `Selo` e Data), sem a legenda de cores. O detalhe
    da enquete na Gestão (`DetalhesDrawer`) usa a mesma tabela; o formato
    `mapa` continua no componente, sem uso nas telas de detalhe.
  - **Sem pareceres em nenhuma tela**: nem o payload do mapa nem o componente
    recebem parecer. A opinião da análise fica nas telas de Análise e de
    Relatório (§11).
  - **Nomes na Caixa**: o mapa só mostra responsáveis para quem **participa do
    fluxo** (tem etapa na enquete). Para quem apenas respondeu,
    `caixa_historico` devolve `nomesvisiveis = false` e **remove** `usuario` e
    `userid` das etapas (não basta esconder na tela); o mapa escreve “Origem
    interna” e “Responsável interno”. Nas demais telas os nomes ficam visíveis.
  - O componente usa **utilitários Tailwind** (`flex`, `w-72`,
    `bg-indigo-50`…) no desenho; só a
    casca usa `sys-cartao`/`sys-cartao-titulo`. É a **exceção autorizada** ao “só
    `sys-*`” do §6 — não espalhar utilitários em componentes novos.
  - **Colisão com o Boost**: o tema define `.border`, `.mb-3`, `.shadow-sm`… com
    `!important`, e vence utilitário de mesma classe. Onde o nome coincide, o
    mapa usa valor explícito (`border-[1px]`, `rounded-[0.5rem]`,
    `mb-[0.75rem]`, `shadow-[…]`). Não usar `prefix()` do Tailwind: ele
    renomeia os utilitários e o Flowbite deixa de emitir as classes dele.
  - A região horizontal é rolável e recebe `tabindex="0"` com
    `role="region"` para o teclado percorrer as etapas (aviso
    `a11y_no_noninteractive_tabindex` é esperado e está documentado no arquivo).
  - Enquete ainda não encaminhada não tem etapas: o mapa mostra só o passo
    **Criada** (criador + data) com o cartão “Ainda não encaminhada”, nunca em
    erro. Com etapas, o mesmo passo vira **Enviada**.
- **Grupos da nova enquete**: escolher um grupo no multiselect do passo
  **Enquete** já lista os **usuários do grupo** ali mesmo (nome do grupo, código,
  descrição, "N de membros" e a lista de nomes), sem `Ver membros` recolhido —
  quem encaminha a enquete precisa ver para quem ela vai. As coortes continuam
  em `Ver coortes`.
- **Detalhe de grupo — coortes e membros**: a seção **Coortes** só aparece em
  `grupo`. Cada `<li class="gs-coorte">` mostra o nome, o `idnumber` (quando
  houver) e um badge com o total; abaixo, `ul.gs-detalhe-membros` lista nome e
  e-mail de cada membro, ou `p.gs-detalhe-vazio` com o texto literal “Nenhum
  usuário” (o componente não recebe prop de textos: os rótulos ficam nele).
  O backend resolve tudo em **uma única consulta** por
  `usuarios::membros_por_coortes(array $ids, bool $comemail = false)` — recordset
  em `{cohort_members}` + `{user}`, `u.deleted = 0`, ordenado por nome — e
  `gestor::detalhar()` anexa `usuarios` a cada coorte no JSON. O e-mail só
  acompanha o detalhe da **gestão** (`can_manage()`), como em `por_ids()`: a
  busca de pessoas e as listas dos fluxos nunca o devolvem. Não fazer uma
  consulta por coorte nem buscar membros no frontend.
- **Gestão de foco real**: `abrir()` guarda `document.activeElement` em
  `gatilho` e foca o próprio drawer depois de `tick()`; `fechar()` devolve o
  foco ao gatilho depois de `tick()`. O detalhe foca seu painel no `$effect` ao
  abrir. O drawer esquerdo tem focus trap (`aprisionarFoco`, de
  `frontend/src/lib/foco.ts`, chamado em `aoTeclar`), que também cobre o detalhe
  aberto por cima.
- **Fechamento**: o drawer esquerdo fecha por clique no backdrop, botão
  **Fechar** e **Esc**; o detalhe fecha **somente** por Fechar e Esc. O
  `aoTeclar` global prioriza o detalhe: primeiro Esc fecha o detalhe; com ele
  já fechado, o Esc seguinte fecha o drawer esquerdo. Nada é gravado ao fechar.
- **Sem confirmação ao fechar**: como não há gravação pendente, o drawer
  desmonta direto. Confirmação customizada (§8) fica para ações destrutivas de
  verdade (exclusão de cadastrado). Salvar e importar atualizam a lista via
  `carregar()` e emitem toast; não recarregam a página.

### Detalhe de fluxo (drawer da direita) — padrão único

Os detalhes de **Análise**, **Arquivo**, **Acompanhamento** (Caixa) e do
**Relatório** são **um componente só**: `lib/detalhe/DetalheFluxo.svelte` monta o
drawer da direita inteiro e recebe o contrato de `analise_resultado`,
`arquivo_resultado`, `caixa_historico`, `informe_detalhar`, `relatorios::detalhar_registro()`
e `relatorios::detalhar()` (que devolvem `etapas`, `etapaatual`, `criadopor`,
`arquivadapor` e, na enquete, `movimentos`, como os outros três). No **Relatório**
os detalhes de registro — **enquete**, **informe**, **aviso**, **lista de
presença** e **diário de instrução** — abrem **embutidos na própria página**
(`embutido`), num cartão acima da lista com título e **Fechar** da página, e
**não** usam o drawer da direita. Os blocos que só existem no Relatório —
CSV/impressão, KPIs e o formulário do parecer — chegam pelos snippets `acoes`,
`extras` e `rodape` (`embutido` também é o caminho de quem já monta o painel). O
drawer da direita no Relatório fica só com a **resposta de enquete** (a
**programação** e o **curso** abrem na própria página, embaixo da tabela). Na **Caixa** o componente recebe
`nomesvisiveis={false}` e `mostrarPareceres={false}`. Tela nova de detalhe de
registro usa esse componente; os blocos dele são, nos mesmos componentes:

1. **Cards de identificação** — `lib/detalhe/DetalheCards.svelte`: **Título**,
   **Encaminhado por** (com a data na nota; só com `nomesvisiveis`), **Tipo**,
   **Situação** e **Arquivada por** (com a data na nota).
2. **Dados do registro** — o que a modalidade acrescenta antes do fluxo:
   modalidade e anexo do informe, check-list, período/modo/resposta da enquete,
   projeto e curso da lista de presença.
3. **Mapa do fluxo** — `lib/MapaFluxo.svelte` (§12), sempre com
   `passosDoFluxo()`. É também onde ficam o criador, a data de envio, a etapa
   atual e os participantes; não há componentes separados para esses campos.
4. **Conteúdo da modalidade** — texto e slots do aviso, eventos/presenças
   da lista, fatos observados e observações do diário e, na enquete, as
   **respostas por pergunta em accordions** (donut nas alternativas e no Likert,
   barras nos valores, com a distribuição e o peso do Likert, de
   `relatorios::detalhar()`; sem resposta por questão em informe, aviso,
   lista e diário) mais as respostas de cada respondente em accordions.
5. **Pareceres** — `lib/detalhe/PareceresFluxo.svelte`.
6. **Histórico de movimentações** — **não aparece** no detalhe de nenhuma
   modalidade (enquete, informe, aviso, lista de presença e diário): o fluxo
   já está no mapa/tabela do bloco 3 (o antigo `lib/HistoricoMovimentos.svelte`
   saiu com a limpeza de código morto); `caixa_historico` continua devolvendo
   `movimentos`.
7. **Trilha de auditoria** — `lib/AuditoriaLista.svelte` (§10), com o rótulo da
   ação; `auditoria_listar` pede `view`, então sem a capability o bloco fica
   oculto (não vira erro). A seção aparece **sempre** que a tela passa a lista
   (vazia inclusive, com “Nenhum registro de auditoria para este item”): as
   quatro telas de detalhe de registro a carregam — Análise, Arquivo, Caixa e
   Relatório (`relatorios::detalhar()` devolve as etapas do fluxo, e o
   `sobre/detalhe` recebe `auditoria` + `carregandoAuditoria`).

**Detalhes no drawer da lista de presença, do formulário, do aviso e da enquete**
(Caixa, Análise e Arquivo — o `DetalheFluxo` sem `embutido`): mostram os
**cards de identificação** (Título, Encaminhado por, Tipo, Situação, Arquivada
por), o **Mapa do fluxo** e a **Trilha de auditoria** (`somenteFluxo`); os dados
da modalidade (anexo, campos, texto, eventos, presenças), a check-list, as
perguntas e respostas e os pareceres saem desse drawer — o conteúdo do registro fica nos modais de Análise e de Arquivo. O
detalhe embutido do Relatório e os dos diários de instrução e de rotina
continuam completos.

**Desenho do modal no drawer**: o `DetalheFluxo` segue o modal de Análise e de
Arquivo — o card **Encaminhado por** (com a data na nota, só com `nomesvisiveis`)
entre os cards de identificação, e cada bloco (dados da modalidade,
eventos, ementas, conteúdos, metodologias, fatos, discentes, presenças,
respostas, mapa do fluxo, check-list, pareceres e auditoria) com o divisor
`hr.gs-detalhe-divisor` acima e o título em `sys-cartao-titulo`.

**Accordions nos detalhes**: em **todos** os detalhes — o `DetalheFluxo` (Análise,
Arquivo, Caixa e Relatório) e os de cadastro (`DetalhesDrawer`, `DetalheMetodologia`,
`DetalheCompetenciaModalidade`) — o **Mapa do fluxo**, a **Check-list** e a **Trilha de
auditoria** ficam cada um no seu accordion, **fechado** por padrão, pelo componente
único `lib/detalhe/AcordeaoDetalhe.svelte` (`id`, `titulo`, `nivel`). O `MapaFluxo`
entra nele pela prop `acordeao` (o título vai para o `summary`, sem repetir). Não
recriar `details` próprio para esses blocos.

**Modal de Análise e de Arquivo — padrão único**: o corpo dos dois modais
centrais é `lib/detalhe/ConteudoModalFluxo.svelte`, igual em todas as
modalidades (enquete, formulário, aviso, lista de presença, diário de instrução e
diário de rotina), **sempre nesta ordem**: 1) a **check-list** (formulário, aviso e
enquete que a herdou), 2) os **pareceres** com as ações da etapa — no formulário, **precedidos** dos **Reenvios do formulário** (`informacoes`, só na Análise: check-list → Reenvios → Pareceres) — e 3) as **demais
informações** — o bloco **Informações do registro** (os dados da lista, "Encaminhado
por" e a data primeiro) e o conteúdo da modalidade (troca de informações do
formulário, eventos, presenças, registros e respostas) —, cada bloco com
`hr.gs-analise-divisor` e título `sys-cartao-titulo`.
O **Concluir análise** (Análise) e o **Concluir arquivamento** (Arquivo) vêm pelo snippet `conclusao`, no **fim do modal** (depois de todas as informações, à direita), com um separador horizontal logo acima, só junto do botão. Quem monta passa as demais ações pelo snippet `acoes`, no fim dos pareceres e à direita
(parecer + **Concluir análise** na Análise; **Concluir arquivamento** no Arquivo,
que abre a confirmação do §8), e, só na Análise do formulário, o snippet
`informacoes`. O **Arquivar** abre esse modal (não mais direto a confirmação), e
`arquivo_resultado` devolve `respostas` e `anonima` para a enquete. Não recriar o
corpo do modal na tela.
**No formulário** (`modalidade = informe`) o mesmo corpo usa o desenho do modal de
Novo formulário (classes `gs-fm-*` do tema): seções numeradas com a linha até a
borda (1 Check-list no quadro azul-claro, 2 Reenvios — só na Análise, com
`InformacoesInforme` em `mostrarCabecalho={false}` —, Pareceres com as ações,
Informações do formulário e Campos do formulário), os campos em cards por coluna
da modalidade (valor somente leitura; a coluna só do acompanhante com o ícone de
retorno e, sem o bloco Reenvios — Arquivo —, as informações acrescentadas num card
próprio). **As demais modalidades seguem o mesmo desenho** no mesmo corpo: seções numeradas
`gs-fm-secao` (Check-list no quadro azul-claro quando há, Pareceres, Informações do
registro e o conteúdo — Registros; Eventos e Presenças, ou Eventos, Ementas,
Conteúdos, Metodologias, Fatos e Discentes no diário; Resultados na enquete), com a
numeração pelas seções que existem (`numeroSecao()`). Nos dois modais o cabeçalho
tem o ícone da modalidade (`lib/detalhe/IconeModalidade.svelte`) e o Fechar com X.
**Modais de envio no mesmo desenho**: os modais de **Nova enquete**
(`EnquetesForm`) e de **Novo aviso** (`PublicacaoForm`) seguem o do Novo formulário
(`gs-fm-*`): ícone e Fechar com X, blocos numerados com a linha até a borda, a
check-list herdada no quadro azul-claro (a enquete a lê de `checklistnome`/
`checklistitens`, que `enquetes::listar_modalidades()` devolve e o catálogo repassa
na `escolha`) e o conteúdo em cards com faixa azul-marinho — na enquete, uma página
do questionário por card e os cards Unidade didática, Período de resposta e
Destinatários; no aviso, Visível para, Dados do aviso, Linhas do aviso e Prévia do
texto. Os dois modais têm 1120px, como o do Novo formulário.
**Largura única**: os modais de Análise (`gs-modal-analise`) e de Arquivo
(`gs-modal-arquivo`) têm **836px** em todas as modalidades — a maior das que
existiam (a do formulário e do Verificar); não voltar a uma largura por modalidade.
**Exceção — Analisar/Arquivar no padrão Moderno**: no formulário, no aviso, na lista
de presença e nos diários de instrução e de rotina (`usaModalModerno()`; a enquete
segue no `ConteudoModalFluxo`) o `<dialog>` de Análise e de Arquivo monta
`lib/detalhe/ModalFluxoModerno.svelte`. Nas modalidades que não são formulário as
abas são Check-list (quando há), **Informações do registro**, o conteúdo da
modalidade — Registros (rotina); Eventos e Presenças (lista); Eventos, "Ementas,
conteúdos e metodologias" e Discentes (diário) — e Pareceres, e o conteúdo de cada
aba é o próprio `ConteudoModalFluxo` recortado pela prop `somente` (sem a numeração
das seções); a coluna lateral traz a check-list cumprida, Encaminhado por, Situação e
o último parecer, e os indicadores mudam por modalidade. O cabeçalho diz "Análise de
<modalidade>"/"Arquivo de <modalidade>" (`nomeModalidadeFluxo()`). No formulário,
em detalhe: o `<dialog>` monta o mesmo componente, no desenho do **Novo grupo**
(`gs-md-*`): cabeçalho azul-marinho com "Análise de formulário · <modalidade>"
(`analise_resultado` devolve `informemodalidadetextonome`), o Título, as contagens e
o Fechar; à esquerda a coluna cinza com a barra da check-list cumprida, Encaminhado
por, Situação, Anexo e o último parecer; à direita as abas **Check-list**, **Campos
do formulário** (ou **Respostas**, no tipo Enquete), **Reenvios** (o
`InformacoesInforme`) e **Pareceres**, com setas/Home/End, e os indicadores; no
rodapé `gs-md-rodape` Fechar → Adicionar/Editar parecer → **Concluir análise**. O
modal tem 1120px (`gs-modal-analise-md`), como o drawer do Novo grupo. O modal de
**Arquivar** (`ArquivoEnquete`) usa o mesmo componente (`gs-modal-arquivo-md`,
1120px), com "Arquivo de formulário · <modalidade>" (`arquivo_resultado` também devolve
`informemodalidadetextonome`), a coluna das abas "Arquivamento do formulário", tudo só
leitura (a aba Reenvios lista as informações acrescentadas) e o rodapé Fechar →
**Concluir arquivamento** (a confirmação do §8 não muda). O CSS `gs-md-*` saiu de `gestao/app.css`
e mora em `styles/theme.css`, porque os bundles `caixas` e `relatorios` também o usam.

A **Análise** e o **Arquivo** montam o **mesmo** componente no botão
**Detalhes** — `lib/detalhe/DetalheFluxo.svelte` —, inclusive na aba
**Analisadas** e nas **arquivadas**: o conteúdo é o da modalidade do registro
(anexo, campos do informe, check-list, respostas, eventos/presenças, fatos,
conteúdo publicado, pareceres, mapa, histórico e auditoria), em leitura.

Os drawers de **cadastro** da Gestão (`DetalhesDrawer`) são outra coisa: só
leitura, com os campos do cadastro, a fila de tarefas (quando é tipo/modalidade)
e a trilha de auditoria — não têm fluxo nem movimentações.

## 13. Assistente de grupos e turmas (`.gs-form`)

Não existe `.flow-wizard` neste plugin. O assistente é um formulário dentro do
drawer esquerdo, sem cabeçalho ou trilha próprios:

- Estrutura: título `h3.gs-passo-titulo` (“Novo: Grupo”, “Editar: Turma”),
  eventual `Alerta` (`tom="erro"`, `papel="alert"`) e um `<form class="gs-campos">`. O
  contêiner externo é `.gs-form`, um wrapper sem regra de tema; o espaçamento
  visível vem de `.gs-campos` (`display: grid; gap: 0.6rem`, definido em cada
  formulário), com `gap: 1rem` só em `FormularioCadastro`, `EstruturaForm` e
  `EnquetesForm`.
- O seletor de etapas fica **fora** do formulário, no shell do drawer (App),
  acima do conteúdo e **persistente nas duas seções** — Novo e Upload em massa:
  `ul.sys-etapas.gs-steps.gs-tipos` → `li.sys-etapa` →
  `button.gs-step-btn`. Cada botão tem `aria-current="step"` quando é o tipo
  ativo; os anteriores e o atual recebem `.sys-etapa-ativa` (azul). Fluxo de
  **etapa única não renderiza** o seletor — ele só existe com mais de uma etapa
  (§12).
- **Barra Voltar/Próximo**: fica **imediatamente abaixo dos steps**, alinhada à
  **direita** (`display: flex; justify-content: flex-end; gap: 0.6rem`), fora do
  `<form>` e antes do conteúdo da seção. Ela aparece em **todas** as seções
  (Novo e Upload em massa). **Voltar** aparece a partir da segunda
  etapa; **Próximo** enquanto houver próxima etapa. Em Upload em massa, os
  botões apenas trocam a etapa e atualizam a modalidade/prévia daquele tipo: não
  salvam, não validam e **não** mudam a seção ativa.
- Rodapé `.gs-rodape` (`flex`, `flex-wrap`, `justify-content: flex-end`,
  `gap: 0.6rem`) no fim do formulário. Ele contém **somente** Salvar e, em
  edição, Cancelar:
  - **Grupo**: Salvar. Em edição: Cancelar + Salvar.
  - **Turma**: Salvar. Em edição: Cancelar + Salvar.
  - **Subturma**: Salvar. Em edição: Cancelar + Salvar. **Sem Concluir.**
- Não existe botão Fechar no rodapé nem na barra de etapas: fechar o assistente
  é ação do cabeçalho do drawer (ou Esc/backdrop, §12).
- **Próximo/Voltar não salvam nem validam**: apenas trocam a etapa ativa. Em
  Novo, trocam o formulário; em Upload em massa, o arquivo/modalidade/prévia. A validação é a nativa dos campos `required` no submit
  de Salvar. Não condicione a troca de etapa a preencher a etapa atual.
- As etiquetas ficam em arrays no topo do componente: `itensMenu` (seções da
  sidebar) e um `passos<Fluxo>` por fluxo (estrutura, enquete, informe,
  modalidade de fluxo, check-list e legenda, especialidade, função, competência, programação,
  aviso e lista de presença) — a fonte só cobre os fluxos com mais de uma
  etapa; os demais devolvem `passos` vazio, para o seletor não aparecer;
  não espalhar rótulos no markup nem criar prop `textos`.
- **Etapa é contexto**: o tipo ativo define ao mesmo tempo a etapa do
  formulário, a lista embutida no fim do **Novo** e o **Upload em massa**. A
  lista e o upload nunca misturam tipos: exportação, modalidade, prévia e importação recebem
  `tipo` e rejeitam linhas de outro tipo.
- **Seletor de etapas ocupa a largura toda**: `.gs-tipos` (junto de
  `.gs-steps`) usa `width: 100%` + `display: grid` para dividir as etapas em
  colunas iguais. Cada `.gs-step-btn` tem `width: 100%` e `text-align: center`.
  Não voltar a deixar o seletor encolhido ao conteúdo.- **Cadastrados embutidos no fim do Novo — regra única**: em **todos** os
  serviços, cadastros e currículo a lista de cadastrados é impressa **abaixo do
  formulário Novo** (`gs-cadastrados-embutidos`), como no Novo grupo; a seção
  **Cadastrados** não existe em nenhum fluxo — o sidebar tem só **Novo** (mais
  **Upload em massa**, **Design** e **Arquivo** quando o fluxo tem) e
  `secaoVisivel('cadastrados')` é sempre falso. Cada fluxo embute a lista da
  etapa aberta (`ListaEnquetes`, `ListaModalidadesEnquete`, `ListaInformes`,
  `ListaPublicacoes`, `ListaModalidadesPublicacao`, `ListaPresencas`,
  `ListaDiarios`, `ListaMetodologias`, `ListaDocencias`, `ListaUnidades`,
  `ListaCurriculos`, `ListaCursos`, `ListaProjetos`,
  `ListaModalidadesCompetencia`), com Exportar CSV,
  exclusão em lote, Editar, Detalhes e Excluir. Todas as listas são paginadas
  de 5 em 5 com o `lib/Paginacao.svelte`, e a seleção em lote considera apenas
  a **página visível**. Os formulários só salvam e emitem o toast; a lista é
  recarregada por `versaoCadastros`. Nos fluxos com **vários cadastros no mesmo
  drawer** (grupos/turmas/subturmas, estrutura, quadro/especialidade/
  certificação, competência/perfil/função cognitiva, modalidade de fluxo/
  check-list/legenda, programação com `ListaProgramacao`, informe, diário de
  instrução na etapa Fato observado e lista de presença com motivo e lista) a
  lista da etapa fica no fim do formulário da própria etapa.
- **Modalidade de fluxo em cada Nova modalidade**: o dropdown só lista as modalidades da
  **modalidade do fluxo** — `enquete_catalogo` já devolve apenas os de Enquete,
  `informe_modalidade_texto`/`fluxo_tipo_listar` os de Informe, a modalidade de
  aviso os de Aviso, `lista_presenca_listar` os de Lista de presença e
  `diario_cursos` os de Diário de instrução (`enquetes::listar_tipos($modalidade)`
  no serviço). Não abrir o dropdown para todas as modalidades nem filtrar por
  caixas de seleção na tela: tipo marcado para outra modalidade não aparece, e o
  backend recusa a gravação.



## 14. APIs assíncronas (`*/ajax/api.php`)

- Ponto único de ações: `ajax/api.php`, com o mapa `$operacoes` (ação →
  capability) e um `switch` por operação. Estrutura obrigatória:
  1. `AJAX_SCRIPT`, `require_once config.php`, `require_login()`,
     `Content-Type: application/json; charset=utf-8`;
  2. checagem de capabilities **por operação** com o helper
     `local_gestaoacademica\local\capabilities::can()`;
  3. validação do corpo: `{action, payload, sesskey}` com `payload` array e
     sesskey comparada com `hash_equals(sesskey(), ...)` → 403 “Sessão expirada”;
  4. resposta sempre `{ok: true, ...}` ou `{ok: false, error: "..."}` com o
     status HTTP certo (400/403/500); mensagens de erro **em português e
     neutras**; exceções de domínio devolvem a mensagem traduzida com status
     400; erros inesperados vão para `debugging()` e o cliente recebe mensagem
     genérica com status 500.
- Frontend: `fetch` com `method: 'POST'`, `credentials: 'same-origin'`, headers
  de JSON e o mesmo envelope `{sesskey, action, payload}`, sempre pelo helper
  `operationApi` de `frontend/src/lib/api.ts` — os uploads multipart usam o
  `enviarArquivo` do mesmo arquivo (que envia `sesskey` + `arquivo`) e as telas
  não montam `fetch`/`FormData` na mão. Os dois helpers têm prazo (60s; as
  operações pesadas, como a calibração da TRI e a importação em massa, passam
  `TEMPO_LIMITE_LONGO_MS`) e devolvem `{ok: false, error}` em vez de deixar a
  promise rejeitada. Nunca confiar apenas na checagem do frontend: a API
  reforça permissão e propriedade de cada operação.
- **Capability por operação**: a lista canônica é o mapa `$operacoes` de
  `ajax/api.php` — leitura com `local/gestaoacademica:view`, escrita com
  `local/gestaoacademica:manage` e `null` para as operações de Caixa, Análise e
  Arquivo (§15). Não repetir a enumeração aqui: ela muda a cada tela nova e
  divergia do código. Operação fora do mapa responde 400 “Operação
  desconhecida”; o `switch` abaixo do mapa implementa cada ação. O `fetch` usa
  `config.apiUrl`, a URL que a página passa para o bundle; arquivos binários têm
  endpoint próprio ao lado da API, com `FormData` (`sesskey` + `arquivo`):
  `ajax/upload.php` para o rascunho do anexo do informe e `ajax/arquivo.php`
  para a análise do ODT da unidade didática (este **só lê** — a gravação é a
  ação `unidade_arquivo_importar`, em `ajax/api.php`).
- **Guarda do registro nas operações sem capability**: `null` no mapa não
  significa “usuário logado basta” — o serviço confere o **registro** citado
  pelo cliente. `programacao_salvar` só grava em agenda que o usuário pode
  editar (`programacao::pode_editar()`: gestão e técnico acadêmico em qualquer agenda; sem gestão,
  apenas a programação ainda **vazia** de uma agenda que ele criou ou com todos
  os eventos em unidades da sua designação em vigor), recusa versão
  desatualizada (409, `versao` enviada pela tela) e serializa a escrita por
  agenda com `lock_config`; o Novo de quem não gere a programação lista apenas
  `agendaseditaveis`.
  `classificador_*` e `neuro_item` resolvem o **contexto do banco de questões**
  e exigem `moodle/question:viewall` (ou `viewmine` para a questão que o
  próprio usuário criou) — inclusive `classificador_relacoes`, cujo id de
  questão também é global; o gabarito (`percent`/`correct`) só acompanha
  `viewall`, e `neuro_item` confere que o item foi respondido **pelo estudante
  do relatório**, com vínculo ao curso (docente do curso ou designação nas
  unidades do vínculo). Recusa de permissão responde 403.
- **Lista de avisos e catálogo de formulário**: `publicacao_listar` exige
  `view` e o serviço filtra **registro a registro** (`publicacoes::pode_ver()`):
  a gestão vê tudo; os demais veem o que criaram, o que passou por uma etapa
  deles, o que está na caixa **do fluxo** deles (a linha `boletim` do Avisos é
  entregue a todos e não autoriza a leitura) e o aviso arquivado visível ao
  perfil — a mesma regra do boletim. O `publicacao_detalhar` de um aviso passa pela mesma
  autorização; a capability de leitura sozinha não abre aviso de outro perfil.
  Os formulários (etapa Aviso e Acesso) usam `publicacao_catalogo`, que devolve
  só as modalidades de fluxo e as modalidades de aviso — nenhum post. A busca de
  pessoas dos seletores é `usuarios_buscar`: **sem e-mail**, com
  `termo`/`limite`/`pagina`, e quem não é gestão só vê o próprio escopo
  (grupo/turma/subturma do usuário, docentes das unidades da designação e ele
  mesmo). A listagem de subturmas do Acesso (`listar` sem `view`) também não
  resolve nomes de participantes. `usuarios_subturmas` valida o projeto e as
  subturmas contra `programacao::projetos_unidades()`; projetos só aparecem para
  gestão ou para quem tem designação vigente em uma unidade curricular do
  projeto. Não voltar a expor a lista global de usuários com e-mail. Seletor de
  pessoas usa a **busca remota** do `MultiSelect` (`aoBuscar`, com
  `lib/usuarios.ts` → `buscadorUsuarios()`): abrir pede a primeira página e
  digitar pede o `termo` 300 ms depois, com cache dos rótulos já vistos — a base
  grande nunca precisa chegar inteira à tela.
- **Operações sem capability** (`null` no mapa): Caixa, Análise, Arquivo, Avisos,
  `estrutura_listar`, `legenda_listar`, `programacao_listar`/`programacao_salvar`,
  `programacao_por_agenda`, `usuarios_buscar`,
  `publicacao_catalogo`,
  `publicacao_proximo_codigo`, `lista_presenca_*`, `diario_*`, `unidade_listar`,
  `enquete_proximo_codigo`,
  os motivos da lista de presença e o **Acesso** dos seis fluxos de envio (as
  leituras que os formulários usam e as seis gravações, que no `switch` só
  aceitam o registro novo — `id = 0` e a entidade de envio; o resto responde
  403). A autorização fina é a **linha da caixa** ou a **etapa atual do próprio
  usuário**, checada no serviço: `  caixa_obter`/`caixa_responder` recusam enquete
  fora da caixa dele e `arquivo_resultado` recusa quem não tem a tarefa de
  arquivamento. Além da etapa/caixa, cada uma tem **guarda de registro**:
  `listar` entrega só **subturmas** sem `view` (grupo e turma são cadastro da
  gestão), `enquete_catalogo` é o único catálogo público da enquete (modalidades
  de fluxo, modalidades e tipos de pergunta, sem registros nem identificadores
  de responsáveis; com `escolha`, as modalidades que o perfil alcança trazem
  também página, enunciado e alternativas, mostrados somente leitura no modal
  da nova enquete), `enquete_listar` exige `manage` e devolve a projeção mínima
  gerencial; `enquete_participante_listar` usa a participação no registro como
  guarda e devolve só as enquetes vinculadas ao usuário. O detalhe por ID também
  confere vínculo, exceto para `manage`. A exportação CSV completa de enquetes é
  exclusiva da gestão. `lista_presenca_listar` só inclui os Cadastrados com
  `manage`, `programacao_listar` esconde as **programações gravadas** e
  `programacao_por_agenda` exige `view` ou uma
  agenda de `agendas_editaveis()` — o id da agenda sozinho não abre o registro.
  As leituras de pessoas (`lista_presenca_estudantes` e `diario_estudantes`)
  passam por `listas_presenca::pode_ver_estudantes()` (`view`, designação em
  vigor, turma ou subturma): o id do curso sozinho não autoriza os inscritos
  (GA-03).

## 15. Capabilities e contexto

- Helper obrigatório: `classes/local/capabilities.php` (`can()`,
  `can_view()`, `can_manage()`, `can_analyse()`, `can_archive()` e
  `require_view()`). Nunca chamar `has_capability()`
  direto para capabilities do plugin.
- **Sem perfil, sem plugin**: o usuário precisa de ao menos um perfil
  (`autorizacoes::perfis_do_usuario()`: gestor, designação em vigor ou turma
  vinculada a um curso — este último é o único caminho para **discente**). Sem
  nenhum, a lista sai **vazia** (não há mais o "discente por exclusão") e
  `capabilities::tem_perfil()` fecha tudo: o item do menu principal some,
  `page::set_up()` recusa as três páginas (`require_perfil()`,
  `erro_sem_perfil`), o roteador da API e o `ajax/upload.php` respondem 403 e o
  `pluginfile` não serve arquivo. Onde este documento diz "qualquer usuário
  logado", leia "qualquer usuário logado **com perfil**".
- **Discente sem relatórios**: quem tem **só** o perfil discente
  (`autorizacoes::somente_discente()`) não acessa a seção **Relatórios** —
  `capabilities::pode_relatorios()` é falso, `page::set_up()` recusa
  `relatorio.php` (`erro_sem_relatorios`), `page::section_menu()` tira o item
  "Relatórios" do menu de seções e o roteador da API responde 403 às operações
  `RELATORIOS_COMUM`/`RELATORIOS_DISCENTE` e a todas as de
  `autorizacoes::OPERACOES` (as ligadas a chaves `rel_*`). Na matriz, o grupo
  **Relatórios** está em `GRUPOS_BLOQUEADOS` do discente (sai do padrão, de
  linha já gravada e fica travado na tela). Quem acumula o discente com outro
  perfil (docente, técnico, gestor…) segue com os relatórios desse perfil. O
  acompanhamento do discente é o **Cronograma de aprendizagem**. Isto substitui o
  antigo "todo usuário logado vê o Relatório discente e o Explorador".
- Convenção: `local/gestaoacademica:<ação>`. Hoje existem apenas
  `local/gestaoacademica:view` (leitura e uso) e
  `local/gestaoacademica:manage` (escrita). A Caixa dispensa `view`: é de
  qualquer usuário logado e cada um só vê a própria caixa. As telas de Análise
  e de Arquivo — grupos do cartão do Relatório — também dispensam `view` para
  quem é responsável por tarefa/etapa daquele fluxo
  (`can_analyse()`/`can_archive()`), na página, na home e no menu; sem `view` o
  usuário vê só o grupo da sua tarefa, sem os relatórios de leitura nem o
  Dashboard (`relatorio.php` passa `podeVer`/`podeAnalisar`/`podeArquivar`).
  A **Gestão** também abre para qualquer usuário logado, mas só a
  seção **Acesso** dos seis fluxos de envio (`gestao.php` passa
  `podeVer`; sem ele o App esconde a sidebar de cadastro, os steps e os demais
  atalhos). O parecer do perfil cognitivo usa `manage` — não há
  papel `specialist` nem capability nova.
- **Chaves de guarda dos relatórios por estudante**: `RELATORIOS_DISCENTE` e
  `RELATORIOS_COMUM` são **chaves da API**, não capabilities (`db/access.php`
  declara só `view` e `manage`). O guarda de `ajax/api.php` as trata em separado:
  `RELATORIOS_DISCENTE` exige `can_view_relatorios_discente()` (`view` **ou**
  designação em vigor) ou a matriz; `RELATORIOS_COMUM` exige apenas usuário
  logado (Relatório discente, Histórico docente e Explorador). A
  leitura de **registro** desses dois históricos é separada da capability
  (GA-05): `historico_discente::pode_ver($alvo, $solicitante)` abre para a
  gestão (`manage`), para o próprio estudante e para o docente das unidades
  didáticas em que o aluno estuda (turma/subturma → vínculo do curso → currículo
  → unidade da designação em vigor); `historico_docente::pode_ver()` abre para a
  gestão, para o próprio docente e para quem compartilha ao menos uma unidade
  em vigor. Os seletores (`historico_usuarios`/`historico_docente_usuarios`)
  listam só esse escopo, e as leituras por estudante (`neuro_*`,
  `diagnostico_relatorio`, `questionarios_relatorio`, `cognitivo_painel`) usam a
  mesma guarda. O resto
  do mapa usa `capabilities::can()` **ou** `autorizacoes::permite_operacao()`.
  O helper traz ainda `can_for()`, `is_gestor()`, `has_docencia()`,
  `can_view_relatorios_discente()` e `require_view()`; nunca chamar
  `has_capability()` direto.
- Arquétipos: `manager`, `editingteacher` e `teacher` recebem `view`; só
  `manager` recebe `manage`. Operações de análise/arquivo não declaram
  capability própria: a autorização fina é a etapa atual (responsável pela
  tarefa do fluxo) e a linha da caixa do próprio usuário, checada no serviço.
- **Quem tem `manage` vê tudo em Análise e Arquivo**: `analise_listar`,
  `arquivadas`, `analise_resultado` e `arquivo_resultado` recebem
  `capabilities::can_manage()` da API e, com ele, listam e abrem **todas** as
  enquetes com etapa de análise/arquivamento, de qualquer modalidade, sem
  depender de ter a etapa. O mesmo vale para o **detalhe**: `caixa_historico`
  recebe o `vertudo` e abre o histórico de **qualquer** registro (inclusive os
  que nunca passaram pela caixa daquele usuário, que é o caso de um gestor
  olhando uma análise alheia), com a trilha de movimentos e os nomes visíveis. A
  leitura é a única coisa que muda: parecer,
  conclusão de etapa e arquivamento continuam saindo de `podeparecer`/
  `podeconcluir`/`podearquivar`, que exigem ser o responsável pela etapa atual.
  Sem `manage` nada muda — cada um segue vendo apenas as próprias etapas.
- **Exceção dos relatórios de fluxo — o Gestor atua em qualquer
  etapa**: nas modalidades de `tarefas::MODALIDADES_GESTOR_ATUA` (`enquete`,
  `informe`, `publicacao`, `lista_presenca`, `diario` e `rotina`), o **Gestor do Moodle** (administrador do site ou `manage`; não o
  Gestor acadêmico) **analisa** (parecer, check-list e conclusão) e **arquiva**
  qualquer registro dessas modalidades pelo Relatório (Analisar/Arquivar dos
  Cadastrados),
  mesmo sem ser o responsável pela etapa atual. A regra é uma só,
  `tarefas::gestor_atua_no_fluxo()`, dentro de `tarefas::pode_concluir()` — e por
  ela passam `caixas::concluir_etapa()`, `pode_parecer()`, os `podeparecer`/
  `podeconcluir` de `analise_resultado`, o `podearquivar` de `arquivo_resultado`
  e de `arquivadas()`, e `pode_marcar_checklist()`. Quando o gestor conclui no
  lugar do responsável, a entrada movida para o histórico é a **do responsável**
  (o movimento registra o gestor como quem executou), o parecer e a conclusão
  ficam no nome do gestor e a trilha de auditoria (`etapa_concluir`) grava o id
  dele. As demais modalidades continuam só com o responsável.
- **Gestor × Gestor acadêmico (terminologia obrigatória)**: são perfis
  **diferentes** e não podem ser confundidos em código, strings, telas ou neste
  documento.
  - **Gestor** (`autorizacoes::PERFIL_GESTOR`, chave `gestor`) é o gestor **do
    Moodle**: o **administrador do site** (`is_siteadmin()`) ou quem tem a
    capability `local/gestaoacademica:manage` (arquétipo `manager`). Vem do
    Moodle, não de cadastro do plugin; fica **fora da matriz** de Autorizações e
    vê todo o plugin sempre. Toda menção a "gestão", "da gestão", `manage`,
    `can_manage()`, `is_gestor()` e `podeGerir` neste documento é este perfil.
  - **Gestor acadêmico** (`autorizacoes::PERFIL_GESTOR_ACADEMICO`, chave
    `gestor_academico`) é um **perfil dentro do plugin Gestão acadêmica**: vem da
    **designação** em vigor com a ocupação **Gestor acadêmico**
    (`docencias::OCUPACAO_GESTOR_ACADEMICO`), entra na matriz de Autorizações
    como Pedagogo e Psicopedagogo e **não** recebe `manage` nem escrita por ser
    gestor acadêmico — o que ele vê é o que a matriz libera.
  - Nunca abreviar "Gestor acadêmico" para "Gestor", nem tratar `gestor` e
    `gestor_academico` como equivalentes (por exemplo, em `alcanca_perfis()` ou
    na visibilidade dos avisos).
- **Autorizações** (atalho do grupo **Cadastros** da home da Gestão, fluxo
  `autorizacoes`, etapa única): matriz de visibilidade dos botões por perfil —
  **Docente**, **Técnico acadêmico** (tem `view`, sem gestão nem designação),
  **Pedagogo** (designação em vigor com a ocupação **Pedagogo**; sem linha
  gravada vê **todos** os botões), **Psicopedagogo** (o mesmo, com a ocupação
  **Psicopedagogo**), **Gestor acadêmico** (o mesmo, com a ocupação **Gestor
  acadêmico**; chave `gestor_academico`, perfil do plugin, distinto do Gestor do Moodle) e **Discente** (turma cadastrada e vinculada a
  um curso — **o discente não faz cadastro**: os grupos **Cadastros** e
  **Currículo** ficam travados para ele em `autorizacoes::GRUPOS_BLOQUEADOS`,
  fora da seleção mesmo com linha gravada, descartados na gravação e
  desabilitados na tela; os serviços de envio seguem na matriz). **O docente
  também não faz cadastro nem mexe no currículo**: os grupos **Cadastros** e
  **Currículo** ficam travados para ele pela mesma regra. O **Gestor** fica fora da matriz e vê todo o plugin sempre (a
  gravação apaga qualquer linha dele que exista de configuração anterior). Sem
  linha gravada vale o **padrão do perfil** (`autorizacoes::PADRAO`), que
  reproduz o comportamento anterior: docente com os envios do Acesso e os seis
  relatórios por estudante, comum com o informe e a lista de presença, a Caixa e os dois
  relatórios que sempre viu, técnico acadêmico com tudo. A sidebar do Relatório
  é **uma só**, filtrada pela matriz — os blocos fixos de perfil
  (`somenteDocente`/`somenteComum`) saíram do menu, e o card do Dashboard segue
  a chave `rel_dashboard`. Uma linha por perfil em
  `local_gestaoacademica_autorizacao` com as chaves liberadas em JSON; **perfil
  sem linha vê todos** os botões (padrão antes da configuração), e desligar tudo
  exige a linha com a lista vazia. O catálogo é `autorizacoes::catalogo()` (as
  mesmas chaves de `abrir()` da Gestão) e a home esconde o atalho que o perfil não
  tem liberado (`config.autorizacoes.chaves`, lido por `podeFluxo()`); a gravação
  audita a contagem por perfil (entidade `autorizacao`) e a leitura é `view`.
  Não confundir com as capabilities: a matriz esconde botões, não concede
  permissão.
- **Ponte de leitura da matriz**: liberar um relatório para um perfil sem `view`
  só funciona porque `autorizacoes::OPERACOES` liga cada operação de leitura
  (`relatorio_*`, `dashboard_resumo`, `neuro_*`, `questionarios_*`,
  `historico_*`, `historico_docente_*`, `diagnostico_*`, `explorador_*`,
  `tri_*`) às chaves `rel_*`, e o guarda da API aceita
  `capabilities::can()` **ou** `autorizacoes::permite_operacao()`. A ponte é
  só de leitura: as gravações continuam exigindo `manage`, e a Gestão dos
  cadastros segue presa à capability — a matriz esconde e libera leitura, não
  concede escrita. Cada bloco do **Relatório detalhado** exige a chave da
  **sua** modalidade (GA-06): `relatorio_listar` devolve só os blocos
  liberados, `relatorio_registro` pede a chave da modalidade do registro
  (`autorizacoes::chave_modalidade()`) e `relatorio_programacao`/`relatorio_curso`
  pedem `rel_programacao`/`rel_curso`. Uma chave não abre as demais.
- Declarar em `db/access.php` e reforçar na API, por operação.

## 16. Banco de dados

- `db/install.xml` (XMLDB) é a fonte única do schema; `db/upgrade.php` não
  guarda mais histórico de migrações/backfill. Cada mudança nova de schema
  entra como um passo incremental no upgrade e eleva `$plugin->version` em
  `version.php` com comentário explicando a mudança.
- Prefixo de tabelas `local_gestaoacademica_<área>_*`.
- **Rotinas compartilhadas**: `classes/local/servicos/comum.php` é a
  implementação única de `proximo_codigo()` (prefixo + 4 dígitos crescentes),
  `sigla()` (opcional, no máximo 8 caracteres, erro `erro_sigla`),
  `ids_array()`/`ids_json()` (normalização das listas JSON: `int`, sem
  duplicatas e sem valores `<= 0`), `ids_lista()` (mesma limpeza **mantendo**
  ordem e repetições, para as listas pareadas por linha do aviso),
  `garantir_codigo_unico()` e `validar_ids()` (referência existente em outra
  tabela). Os serviços
  **delegam** para ela; não recopiar o laço de numeração, o `json_decode` com
  filtro nem o teste de código duplicado dentro de um serviço novo.
- **Código no cadastro**: o `code` do payload é aceito por **todos** os
  serviços, na criação e na edição — é o campo Título editável da tela (§6) —,
  validado por `garantir_codigo_unico`. Sem `code`, o serviço gera o próximo no
  cadastro novo e preserva o gravado na edição.
- **Código automático**: a regra de geração, de campo editável e de
  “a numeração não avança na edição” é **uma só**, na §6 (campo título) — os
  blocos por fluxo abaixo só registram o **prefixo** de cada entidade
  (`Ocupação_`, `Contexto_ocupacional_`, `Agenda`, `Unidade_didática_`…). Não repetir a regra dentro do fluxo.
- **Exclusões em cascata**: toda exclusão que possa deixar referência órfã roda
  em transação delegada e limpa as colunas JSON e as linhas filhas na mesma
  operação; excluir um cadastro **em uso** é recusado com `erro_*_em_uso` em vez
  de apagar em silêncio. Os blocos por fluxo abaixo listam **o que** cada
  exclusão alcança; o **como** (transação delegada, validação de ids, ordem das
  operações) é o desta regra.
- **Cadeia de auditoria**: as gravações da API entram em `local_gestaoacademica_auditoria`
  (§10). As mutações das caixas mantêm, além disso, **histórico simples** em
  `local_gestaoacademica_movimento` (usuário, origem, destino, quem executou e
  quando). Não criar outra tabela `*_log`.
- **Unicidade no banco**: a validação em PHP não fecha concorrência — duas
  requisições simultâneas passam pela checagem antes de qualquer gravação. Por
  isso a regra “a mesma unidade didática não se repete no currículo” também é
  um **índice único** (`curriculo_unidade`, `curriculoid` +
  `unidadecurricularid`, versão `2026102573`), e `curriculos::salvar_vinculos()`
  traduz o `dml_write_exception` no erro `erro_curriculo_vinculo_duplicado`.
  Ao criar regra de unicidade composta, indexar no schema e tratar a exceção de
  gravação no serviço.
- **`xmldb_field`**: a ordem dos argumentos é `(nome, tipo, precisão, unsigned,
  notnull, sequence, default, previous)`. Passar `XMLDB_NOTNULL` na quarta
  posição cria a coluna **anulável** (vira `unsigned`) e sem default — foi o que
  aconteceu com `arquivadaem`/`arquivadapor` e com `parecer.etapaid`. Alterar
  campo que participa de índice exige **dropar o índice, alterar e recriar**
  (senão Moodle lança `ddldependencyerror`). Corrigir o campo e religar os
  pareceres antigos num bloco de reparo (`2026102516`).
- Privacidade: `classes/privacy/provider.php` **existe** e cobre metadados,
  exportação e exclusão (por usuário, por lista e por contexto). Cobre as
  tabelas do `install.xml`: `TABELAS_COM_USERID` guarda as que têm
  `userid`, `TABELAS_COM_USUARIO_MODIFICADOR` as que têm `usermodified` e
  `CAMPOS_JSON_USUARIOS` as colunas JSON com ids de usuários (`userids` dos
  grupos/turmas/subturmas); as ocupações e os setores do vínculo são ids e as respostas
  ficam em `_resposta`. Strings em
  `privacy:metadata:*` e `privacy:export:*` nos dois idiomas. Ao criar tabela
  nova com `userid`/`usermodified` ou coluna JSON de ids, atualizar o provider —
  e, se a tabela tiver `userid`, incluí-la em `TABELAS_COM_USERID`, que é a
  lista única usada pelas três rotinas de exclusão (foi a divergência dessa
  lista que deixou o parecer fora da exclusão em massa). Coluna JSON nova com
  ids de usuários entra em `CAMPOS_JSON_USUARIOS`. **Exceção**: as tabelas do
  fluxo (`_enquete_tarefa`, a fila do tipo, e `_enquete_etapa`, o snapshot da
  enquete) guardam `userid` como **responsável por uma etapa**, não como dono do
  registro. Elas ficam em `TABELAS_FLUXO_ANONIMIZAR`, não em
  `TABELAS_COM_USERID`: apagá-las destruiria a configuração de todos os tipos
  (`erro_tipo_sem_tarefas`) e deixaria os fluxos sem etapa. A referência sai por
  anonimização (`userid = 0`) e, na exclusão de um usuário, a etapa ainda
  **pendente** dele é apagada para a enquete seguir para a próxima etapa.
- **Auditoria e privacidade**: as linhas da trilha (`_auditoria`) entram na
  exportação (ação, registro e data — o `dados` não é exportado porque carrega
  ids de terceiros) e são apagadas nas exclusões por usuário, por lista e por
  contexto. Apagar uma linha no meio da cadeia deixa o elo seguinte sem o
  registro anterior; isso é aceito, porque a exclusão de dado pessoal prevalece
  sobre a conferência histórica.

### Migrações que descartam estruturas (arquivo histórico)

O upgrade **não apaga dado sem arquivo histórico** (GA-07). Antes de remover
colunas ou linhas legadas, o passo grava os registros em
`moodledata/local_gestaoacademica/migracao/<passo>_<tabela>_<data>.json`, por
`classes/local/arquivo_migracao.php` (`arquivar()`): plugin, savepoint, tabela,
data, quantidade, contexto (`meta`) e os registros completos. O arquivo é lido de
volta na hora — quantidade diferente derruba a chamada. O upgrade só remove as
colunas/linhas depois de todos os arquivos passarem na conferência; se a escrita
falhar, a exceção interrompe o upgrade antes do savepoint e as fontes ficam
intactas. Corrija o acesso/espaço do moodledata e execute o upgrade novamente.

- **Projetos e vínculos de curso (`2026102603`)**: os projetos pedagógicos da
  modalidade anterior **continuam no cadastro** (o cadastro atual é só
  identificação) e apenas as colunas JSON saem —
  `_projeto_pedagogico.curriculoids`/`perfilids` e
  `_curso.projetoids`/`turmaids`/`especialidadeids`. Os arquivos
  (`projeto_pedagogico`, `curso_vinculos`) trazem os vínculos antigos, que a
  gestão recria na etapa **Vínculo do curso**.
- **Atividades especializadas (`2026111776`)**: as linhas de
  `local_gestaoacademica_neuro_atividade` são arquivadas antes de a tabela ser
  descartada, e a chave `itens` sai das linhas gravadas de
  `local_gestaoacademica_autorizacao`. O classificador de itens avaliativos
  continua (chave `classificador`).
- **Relações questão → conteúdo (`2026110427`)**: as linhas
  `classificador_relacao.tiporelacao = 'conteudo'` são arquivadas antes de sair; o
  classificador só lê `funcao`.
- **Contagens**: cada passo imprime no upgrade quantos registros foram mantidos e
  quantos foram arquivados, com o caminho relativo a moodledata (`mtrace`).
- **Antes de atualizar** uma instalação com dados reais: dump do banco **e** cópia
  de `moodledata`, ensaio em clone fiel, e conferência de identificadores e totais
  (projetos, vínculos de curso, relações) antes e depois.
- **Restauração**: com o dump do banco e o `moodledata` da cópia, volta-se a
  instalação inteira (o upgrade não é revertido no lugar); para recuperar só um
  registro, ler o JSON do arquivo e recriá-lo pelo cadastro — a importação CSV das
  etapas também reconstrói os registros. Não apagar a pasta `migracao`: ela é o
  registro do que existia antes da atualização.
- **Aceite de falha**: `aceite_ga13.php` simula `moodledata` sem escrita e confirma
  que `arquivar_antes_de_descartar()` não chama a operação destrutiva e mantém a
  relação de origem.

### Gestão

#### Grupos, turmas e subturmas

- Tabelas: `local_gestaoacademica_grupo` (name, code, sigla, description,
  userids, cohortids), `local_gestaoacademica_turma` (name, code, sigla,
  description, groupids, userids) e `local_gestaoacademica_subturma` (name,
  code, sigla, description, turmaids, userids). Os **três** cadastros têm o campo
  opcional **Descrição** (textarea, exibido na lista de Cadastrados e no detalhe)
  e não têm mais o campo **Sigla** na tela nem a coluna Sigla na lista de Cadastrados (a coluna `sigla` fica no schema só para os
  registros antigos, preservada na edição e vazia nos novos); o detalhe
  continua mostrando o valor gravado. O mesmo campo
  existe em setor, ocupação, contexto ocupacional, competência,
  função cognitiva, certificação, legenda, motivo de ausência e metodologia —
  **ocupação e ação não pedem Sigla**. As listas de ids são **JSON em coluna de texto**
  (`userids`, `cohortids`, `groupids`, `turmaids`): são snapshots do vínculo no
  momento da gravação. A participação em turma também fica indexada em
  `local_gestaoacademica_turma_usuario` (`turmaid`, `userid`, índice único),
  escrita por `gestor::salvar()`/`gestor::excluir()` e preenchida no upgrade:
  `em_turma()` e `usuarios_em_turmas()` leem dela em vez de varrer o JSON
  `userids` de todas as turmas (GA-11). O JSON continua sendo a fonte do
  snapshot — o índice é derivado e não deve ser editado à mão.
- `classes/local/servicos/gestor.php` é a única porta de escrita: valida nome
  (obrigatório) e código (obrigatório em turma/subturma), sanitiza ids, grava a
  descrição opcional, `timecreated`/`timemodified`/`usermodified` e limpa referências ao excluir um
  grupo (remove o id de `groupids` das turmas) ou uma turma (remove de
  `turmaids` das subturmas).
- **Códigos**: o prefixo do código automático é o nome do cadastro seguido de
  sublinhado — `Grupo_`, `Turma_` e `Subturma_` + 4 números crescentes (`MAPA`
  de `gestor.php`), como a agenda (`Agenda`), a modalidade de horário (`Modalidade de
  horário`) e a modalidade de fluxo (`Modalidade_de_fluxo_`). Não voltar às siglas curtas
  antigas nem ao prefixo sem sublinhado.
- `usuarios.php` resolve usuários e coortes do Moodle (usado por grupos,
  turmas, subturmas e vínculos).
- **Tela no padrão do formato de curso Moderno** (`course/format/modern`): o
  Novo grupo, a Nova turma e a Nova subturma (`FormularioCadastro.svelte`) usam
  o painel `gs-md-*` local do componente — cantos retos, cabeçalho azul-marinho
  (`--color-primary-700`) com o rótulo em caixa alta ("Grupos, turmas e
  subturmas · Grupo"), o título e as contagens; à esquerda a coluna cinza
  (`--sys-fundo-subtil`) com o cadastro (Título, Descrição e Arquivado) e os
  vínculos escolhidos (coortes, grupos ou turmas, com a borda azul à esquerda e
  o Remover só de ícone, com `aria-label`); à direita as abas **Usuários** e
  **Coortes/Grupos/Turmas** como botões quadrados (o ativo preenchido), o
  `MultiSelect` e os indicadores, e o rodapé com Limpar/Cancelar e Salvar
  planos. Na turma e na subturma o indicador **Mantidos** é uma barra de
  progresso (`role="progressbar"`) com quantos usuários dos vínculos continuam
  no cadastro, e o selo "fora dos grupos/das turmas" mostra os acrescentados à
  mão (a origem vem de `usuarios_grupos`/`usuarios_turmas`, lida também na
  edição sem trocar os usuários gravados). Cores só pelos tokens do tema.
  **Cadastros sem o cabeçalho do fluxo**: no fluxo aberto na página, o
  `div.sys-painel-cabecalho` do `App` não é impresso enquanto um formulário de
  cadastro está montado; o título é o `h3` do cabeçalho `gs-md` do formulário
  (rótulo do contêiner) e o **Voltar** fica nesse cabeçalho (`.gs-md-voltar`).
  A regra é uma só, por contexto (`gestao/cabecalhoFluxo.ts`): o `App` fornece
  `voltar` (nulo fora da página) e `registrar(idTitulo)`; a casca
  `CadastroModerno`, o `FormularioCadastro`, o currículo/vínculos do
  `CurriculosForm`, o `ContextoForm` carregando/sem ocupação e a moldura dos
  serviços `PainelServico` (informe, aviso, enquete, lista de presença,
  diários de instrução e de rotina, calendário da programação, plano de
  aprendizagem e Autorizações — sem o antigo `details`/`summary.gs-acesso-hero`)
  se registram num `$effect` (`registrarTitulo()`), e o `App` usa o último id
  registrado (`tituloDoFormulario`). Na página embutida (`ServicoEmbutido`) não
  há contexto: a moldura aparece sem Voltar. Tela que não se registra — Upload
  em massa, Design, telas carregando ou sem dados de base —
  continua com o cabeçalho do fluxo e o Voltar dele. Não passar `aoVoltar` nem
  flags por fluxo.
  **Todos os cadastros simples** usam o mesmo desenho pela casca única
  `gestao/CadastroModerno.svelte` (a antiga `CadastroPlano` saiu; não
  recriar): os selos vão para o cabeçalho, a coluna lateral traz a barra
  **Preenchimento**, os campos (`dados`) e uma lista por relação (`relacao`/
  `relacoes`, com Remover só de ícone), e o conteúdo traz a descrição (`nota`),
  o seletor, os `quadros`, o **Usado por** e os indicadores (o de percentual
  vira barra); `largo` fica na largura toda abaixo do corpo e `sobrelinha` dá a
  área no rótulo em caixa alta. O currículo/vínculos (`CurriculosForm`) tem a
  moldura `gs-md` com o mestre-detalhe `gs-pa-*` dentro. O CSS `gs-md-*` mora em
  `styles/theme.css`, compartilhado — não recopiar na tela.
- **Exceção do Título em grupo, turma e subturma**: no **Novo grupo**, na
  **Nova turma** e na **Nova subturma** o campo **Título** fica no próprio
  formulário (cartão do cadastro, acima da Descrição), **sem** a dica de geração
  (`CampoTitulo` com `ajuda={false}`; o bloco das pessoas também não tem texto de
  apoio), e o modal de confirmação não repete o campo. O mesmo vale para **setor**, **ocupação** (`EstruturaForm`)
  e **contexto ocupacional** (`ContextoForm`), **quadro**, **especialidade** e
  **certificação** (`EspecialidadesForm`) e **competência**, **perfil por
  competências** e **função cognitiva** (`CompetenciasForm`), a **ação**
  (`EstruturaForm`), a **modalidade de competência**
  (`CompetenciaModalidadeForm`), a **modalidade de check-list**, a **legenda**,
  a **modalidade de legenda**, a **agenda**, a **modalidade de horário**, a
  **designação**, a **metodologia didática**, a **modalidade de fluxo** e as
  modalidades de **formulário**, **aviso**, **diário de rotina**, **diário de
  instrução**, **lista de presença** e **enquete**, e os curriculares
  (**módulo**, **período**, **campo curricular**, **currículo**, **modalidade de
  avaliação**, **unidade didática**, **ementa**, **conteúdo curricular**,
  **projeto pedagógico**, **modalidade de curso**, **curso** e **vínculo de
  curso**). Para o Título
  em branco gerar o próximo código, o serviço precisa passar o **prefixo** a
  `comum::salvar_cadastro()`/`registro_cadastro()`: `gestor::salvar()` e
  `especialidades::salvar_quadro/especialidade/certificacao()` passavam `''` e
  recusavam o Título vazio (`erro_codigo_obrigatorio`), assim como
  `enquetes::salvar_tipo()` (modalidade de fluxo) e
  `enquetes::salvar_modalidade()` (modalidade de enquete). O campo é o componente único
  `lib/CampoTitulo.svelte` (rótulo, `maxlength="80"` e a dica de geração);
  vazio, o serviço gera o próximo código, então a tela não barra o Título em
  branco. Os demais cadastros seguem a regra do §6 (Título no modal).

#### Quadros, especialidades e certificações

Três etapas no mesmo drawer, abertas pelo atalho **Novos quadros,
especialidades e certificações**: **Quadro** (`Quadro_`), **Especialidade**
(`Especialidade_`, com os quadros e as ocupações em multiselect) e **Certificações** (`Certificação_`).

- Tabelas: `local_gestaoacademica_quadro` (name, code, sigla, description),
  `local_gestaoacademica_especialidade` (name, code, sigla, description,
  `quadroids` e `ocupacaoids` em JSON) e `local_gestaoacademica_certificacao` (name, code,
  sigla, description).
- `classes/local/servicos/especialidades.php` é a porta de escrita das três: o
  campo (`quadro`/`especialidade`/`certificacao`) escolhe a tabela, o prefixo do
  código e a validação extra — especialidade exige ao menos um quadro
  (`erro_quadro_obrigatorio`/`erro_quadro_invalido`) e aceita **uma ou mais
  ocupações** opcionais (`ocupacaoids`, passo `2026111694`; id inexistente é
  recusado com `erro_especialidade_ocupacao_invalida` e, sem a chave no
  payload, a edição preserva as gravadas); a lista de Cadastrados tem a coluna
  **Ocupações** (com filtro) e o detalhe a seção Ocupações; quadro e especialidade
  validam nome, código, sigla (`comum::sigla()`, até 8) e descrição opcional, e a
  **certificação não tem o campo Descrição**.
- Uma única ação na API (`especialidade_listar`, `especialidade_salvar`,
  `especialidade_excluir`, `especialidade_detalhar`,
  `especialidade_proximo_codigo`) recebe a etapa em `entidade`; valor
  desconhecido cai em `quadro`. A trilha grava a entidade da etapa
  (`quadro`/`especialidade`/`certificacao`).
- **Cascata**: excluir um quadro o remove do JSON das especialidades; excluir
  uma especialidade a remove das funções operacionais e dos vínculos de curso;
  excluir uma ocupação a retira das especialidades
  (`especialidades::remover_ocupacao()`, chamado por `estrutura::excluir()`).
  A certificação é citada pela ocupação e pela unidade didática: excluí-la retira o id das duas listas JSON.
- **Tela no padrão do formato de curso Moderno**: competência, perfil por competências e
  função cognitiva (`CompetenciasForm`), a modalidade de competência
  (`CompetenciaModalidadeForm`), a modalidade de check-list
  (`ModalidadeChecklistInformeForm`, com a lista ordenável dos itens no quadro
  da direita), a legenda (`LegendaForm`: o uso derivado da modalidade em selo e
  as outras legendas da mesma modalidade), a modalidade de legenda
  (`CategoriaLegendaForm`: as legendas dela em **Usado por**) e a agenda e a
  modalidade de horário (`ProgramacaoForm`: curso, subturmas, modalidade e tempo
  limite no quadro da direita, os horários herdados em **Usado por**; a lista
  ordenável dos eventos da modalidade no quadro), a designação (`DocenciaForm`,
  com a vigência em selo), a metodologia didática (`MetodologiaForm`, o passo a
  passo no quadro), a modalidade de fluxo (`InformeTipoForm`, a fila e a prévia
  `FluxoTipo` no quadro), as modalidades de formulário (`InformeModalidadeForm`,
  a grade de colunas e campos no quadro), de aviso (`PublicacaoModalidadeForm`,
  template e slots no quadro), de diário de rotina, de diário de instrução e de
  lista de presença (`ModalidadeDiarioForm`) e de enquete (o ramo `modalidade`
  do `EnquetesForm`; a enquete continua no cartão dela), os cadastros
  curriculares — módulo, período, campo curricular, modalidade de avaliação e
  pré-requisito (`CurriculosForm`, com os vínculos do currículo que usam o
  cadastro e, no pré-requisito, as unidades que exigem a escolhida em **Usado
  por**), unidade didática, ementa e conteúdo curricular (`UnidadesForm`: as
  ementas da unidade e os conteúdos da ementa em **Usado por**), projeto
  pedagógico (`ProjetosForm`: a regra da nota no quadro e a composição em
  **Usado por**), curso, modalidade de curso e vínculo de curso (`CursosForm`:
  o vínculo no quadro; os cursos da modalidade em **Usado por**) — e o livro de
  notas (`AvaliacaoAprendizagem`: a cascata à esquerda e a matriz no bloco
  `largo`, na largura toda abaixo da grade) montam o formulário pela casca única
  `gestao/CadastroModerno.svelte` (`gs-md-*` de `styles/theme.css`):
  no cabeçalho azul-marinho o título, os selos e o Voltar; na coluna lateral
  cinza a barra **Preenchimento**, Sigla, Descrição e Arquivado e a lista da
  relação escolhida (quadros, perfis, competências ou modalidades, com
  Remover); no conteúdo o seletor da relação, o **Usado por** (especialidades do
  quadro, perfis da competência, competências da modalidade e contextos
  ocupacionais da ocupação, lidos das listagens que a tela já carrega) e os
  indicadores. Com duas relações (ocupação: certificações e perfis; contexto:
  ocupações e competências) a tela passa `relacoes` e ganha um cartão por
  relação; a relação opcional com `ocultarVazia` só aparece com itens (a
  designação tem cinco). Bloco grande a mais na direita entra em `quadros`
  (`{titulo, conteudo}`): nas modalidades com fluxo, o quadro **Fluxo herdado,
  check-list e perfis** reúne `FluxoTipo`, `SeletorChecklist` e
  `PerfisModalidade` (que aceita ficar sem `numero` dentro do quadro). Dos vínculos de pessoas (setor e ocupação) sai só a **contagem**: os
  nomes não vão para essas telas. Cadastro simples novo com
  esse desenho usa a casca; não recriar o mestre-detalhe na tela.

#### Competências, perfis e funções cognitivas

- Tabelas: `local_gestaoacademica_competencia` (name, code, description),
  `local_gestaoacademica_perfil` (name, code, description, competenciaids) e
  `local_gestaoacademica_funcao_cognitiva` (name, code, description). O
  `competenciaids` é **JSON em coluna de texto**, snapshot das escolhas do
  multiselect.
- `classes/local/servicos/competencias.php` é a porta de escrita: valida nome e
  código obrigatórios, recusa código duplicado na tabela e grava
  `timecreated`/`timemodified`/`usermodified`.
- **Códigos**: `competencia_proximo_codigo` gera `Competência_`/`Função_cognitiva__`
  (a etapa vai em `campo`) e `perfil_proximo_codigo` gera `Perfil_de_egresso_` + 4 dígitos
  crescentes, pelo maior sufixo já gravado. O resto da regra é a da §6 (campo
  somente leitura, serviço ignora o código do cliente).
- A competência **não tem tipo nem nome**: o próprio título `Competência_` a
  identifica, gerado automaticamente como `Competência_` + 4 números e editável
  no modal de confirmação (§6), pelo mesmo `CodigoConfirmacao` das demais etapas.
  A competência **não pede Sigla** e pede **Descrição** opcional; o formulário vai
  direto ao Perfil — o antigo tipo de competência e a coluna `tipoid` saíram do schema, e
  `salvar_competencia()` grava o código como nome no cadastro novo, preservando
  nome e descrição já gravados na edição. A etapa **Competência** tem ainda o
  multiselect opcional **Modalidades de competência** (JSON `modalidadeids`,
  validado contra `_competencia_modalidade` com `erro_referencia_invalida`);
  `listar_competencias()`/`detalhar()` devolvem `modalidadeids` e `modalidades`
  (nomes), e a lista de Cadastrados mostra a coluna **Modalidades**.
- **Modalidade de competência** (`local_gestaoacademica_competencia_modalidade`:
  name, code, sigla, description): atalho próprio no grupo **Cadastros**, etapa
  única com **Título** (`Modalidade_de_competência_` + 4 números, editável),
  **sigla** opcional e **descrição** opcional; não pede Nome. Nenhum outro
  cadastro a cita, então excluir não tem cascata. O **perfil** segue o mesmo padrão de
  Nome (Título → Sigla → Descrição → Competências → Salvar): ele tem **sigla** e
  **descrição** opcionais. O perfil exige ao menos uma competência
  (`erro_perfil_competencia_obrigatoria`) e recusa id inexistente
  (`erro_perfil_competencia_invalida`).
- A **função cognitiva** também **não tem tipo nem nome**: o código `Função_cognitiva__` a
  identifica e a etapa pede só Título e Sigla — o tipo de função saiu do schema
  (tabela e coluna `tipoid`) e `salvar_funcao_cognitiva()` grava o código como
  nome no cadastro novo, preservando nome e descrição já gravados na edição.
- **Cascata**: excluir uma competência a remove do JSON dos perfis, dos
  conteúdos curriculares e dos contextos de emprego.
- O atalho **Novas competências, perfis e funções cognitivas** fica na **Gestão
  de serviços** (`gestao`), com três etapas no mesmo drawer (§12):
  **Competência** (título Competência_ e o vínculo ao perfil),
  **Perfil por competências** (título Perfil_de_egresso_, **sigla** e **descrição**
  opcionais e competências em multiselect) e
  **Função cognitiva** (título Função_cognitiva__ e sigla opcional de até 8
  caracteres) — nenhuma delas pede Nome. A sigla aparece na lista de Cadastrados
  e no detalhe do perfil e da função cognitiva (a coluna da competência fica, mas
  nasce vazia nos registros novos);
  e o serviço recusa mais de 8 caracteres
  (`erro_funcao_cognitiva_sigla`). **Cadastrados** e o detalhe são somente leitura;
  o detalhe lista as competências do perfil, além do histórico de auditoria
  (entidades da trilha: `competencia`, `perfil` e `funcao_cognitiva`).

#### Ocupação e contexto ocupacional

A **função operacional** (FOOP) **saiu do plugin**: o atalho *Novas funções e
contextos* e a tabela `local_gestaoacademica_funcao_operacional` não existem
mais. O **perfil ocupacional** também saiu: a ocupação passou a reunir as
certificações e os perfis por competências dela, e o contexto ocupacional
continua no fluxo da estrutura organizacional.

- Tabela do contexto: `local_gestaoacademica_contexto_emprego` (name, code,
  description, ocupacaoids, competenciaids) — as duas listas são **JSON em
  coluna de texto**, snapshots das escolhas do multiselect.
- `classes/local/servicos/estrutura.php` é a porta de escrita: valida nome e
  código obrigatórios, recusa código duplicado na tabela e grava
  `timecreated`/`timemodified`/`usermodified`.
- **Códigos**: `estrutura_proximo_codigo` gera `Contexto_ocupacional_` + 4
  dígitos crescentes, pelo maior sufixo já gravado (regra geral na §6).
- O contexto exige ao menos uma ocupação
  (`erro_contexto_ocupacao_obrigatoria`); as **competências do contexto** são
  opcionais, mas id inexistente é recusado
  (`erro_contexto_competencia_invalida`).
- A **ocupação** escolhe as **certificações** e os **perfis por competências**
  dela, em dois multiselects opcionais da etapa Ocupação
  (`certificacaoids`/`perfilids` em JSON, como as competências do perfil
  ocupacional); id inexistente é recusado (`erro_ocupacao_certificacao_invalida`
  e `erro_ocupacao_perfil_invalido`). Excluir uma certificação
  (`estrutura::remover_certificacao()`) ou um perfil
  (`estrutura::remover_perfil()`) retira o id do JSON das ocupações.
- **Cascata**: excluir uma ocupação a remove do JSON dos contextos e dos
  vínculos. Excluir uma **certificação** a remove do JSON das ocupações
  (`estrutura::remover_certificacao()`), o único cadastro que a cita; excluir um
  **perfil por competências** a remove do JSON das ocupações
  (`estrutura::remover_perfil()`); excluir uma **competência** a remove do JSON
  dos contextos (`estrutura::remover_competencia()`).
- A **Ação** saiu do plugin como cadastro da Gestão: o slot de ações da
  publicação usa a lista fixa do código. Aqui as etapas do atalho **Novos setores,
  ocupações e contextos ocupacionais** da **Gestão** (`gestao`), no
  mesmo drawer (§12), são **Setor**, **Ocupação** (certificações e perfis por
  competências em multiselect) e **Contexto ocupacional** (ocupações em
  multiselect e competências opcionais, alimentadas por `competencia_listar`).
  A lista embutida no fim da etapa mostra as colunas **Certificações/Perfis por
  competências** na ocupação e **Ocupações/Competências** no contexto; o
  detalhe somente leitura usa `estrutura_detalhar` (entidades `ocupacao` e
  `contexto`) e o histórico de auditoria sai da ação `estrutura_salvar`.

#### Programação

- Tabelas: `local_gestaoacademica_agenda` (name, code, description),
  `local_gestaoacademica_horario_modalidade` (name, code, description),
  `local_gestaoacademica_horario_modalidade_evento` (modalidadeid, name, starttime,
  endtime, sortorder), `local_gestaoacademica_programacao` (agendaid, modalidadeid,
  com **índice único por agenda**: a agenda tem uma única programação),
  `local_gestaoacademica_programacao_dia` (programacaoid, data, com índice
  único por programação e dia) e `local_gestaoacademica_programacao_evento`
  (diaid, name, starttime, endtime, unidadeids, **projetoid**, **subturmaids**,
  sortorder). `unidadeids` e `subturmaids` são **JSON em coluna de texto**,
  snapshots das unidades didáticas e das subturmas mantidas no evento.
  Horários são `char(5)` no formato `HH:MM`.
- **Projeto, turma e subturmas do evento**: o evento escolhe o **projeto
  pedagógico** (`projetoid`) e herda dele a **turma** e as **subturmas** —
  projeto → `_curso_vinculo.turmaids` → `_subturma.turmaids`, a mesma cadeia do
  Relatório discente, resolvida em PHP porque as duas pontas são JSON
  (`heranca_por_projeto()`, privado). A **turma não é gravada**: ela vem do
  vínculo do curso e guardá-la criaria uma segunda fonte de verdade; o evento
  grava só `subturmaids` — as subturmas herdadas que continuam valendo, das
  quais a tela permite remover as que não participam do encontro.
  `normalizar_eventos_programacao()` recusa subturma que não seja herdada do
  projeto escolhido (`erro_programacao_subturma_invalida`) e subturma sem
  projeto (`erro_programacao_projeto_invalido`). `projetos_unidades()` devolve
  `turmas`, `subturmas`, `turmaids` e `subturmaids` para a tela montar o
  seletor, e `dias_da_programacao()` devolve `projetoid`, `subturmaids`,
  `subturmas` e `projetonome` para a lista do dia. O CSV da programação
  continua igual: evento importado entra com projeto 0 e sem subturma.
- `classes/local/servicos/programacao.php` é a porta de escrita: valida o
  código obrigatório, recusa código duplicado na tabela e grava
  `timecreated`/`timemodified`/`usermodified`. **Agenda e modalidade de horário não
  pedem Nome**: os dois são identificados pelo código
  gerado (`comum::salvar_cadastro()` com `nome_do_codigo`), e a lista de
  Cadastrados, os dropdowns e o detalhe mostram só o código — sem coluna Nome
  repetindo o mesmo valor. A coluna `name` da tabela guarda o código, porque
  as tabelas são compartilhadas e `_enquete`/listagens usam `name` como
  rótulo.
- **Curso e modalidade de horário na agenda**: a etapa Agenda oferece o dropdown
  **Curso** (Moodle, opcional; `courseid` em `local_gestaoacademica_agenda`, 0 =
  sem curso) e o dropdown **Modalidade de horário** obrigatório
  (`modalidadeid`, passo `2026111003`). A lista de Cadastrados e o detalhe
  mostram o nome do curso e o código da modalidade. O CSV da agenda leva
  `modalidadecodigo`.
- **Tempo limite da lista de presença na agenda**: a etapa Agenda tem o campo
  numérico **Tempo limite da lista de presença (minutos)**, inteiro de 1 a 1440
  (`_agenda.tempolimite`, passo `2026111020`, padrão 20 — as agendas existentes
  ficaram com 20). `salvar_agenda()` recusa valor fora da faixa
  (`erro_agenda_tempo_limite`) e, sem a chave no payload (CSV), preserva o
  gravado. A lista de agendas e o detalhe mostram o valor. O CSV da agenda ainda
  não tem a coluna.
- **Matriz da semana na Programação**: a matriz agenda × evento da Programação
  mostra a **semana do dia escolhido, de segunda a domingo, um dia embaixo do
  outro** (`programacao/MatrizSemana.svelte`, entregue pelo snippet `conteudo`
  de `MatrizAgendaEvento` no lugar da tabela de um dia). Cada dia tem a sua
  tabela (`programacao_matriz` com `agendaids` + `TabelaMatriz`); o **nome do
  dia** escolhe o dia das ações (Detalhes, Novo evento, Replicar modalidade no
  dia), destacado na semana, e o **card de qualquer dia** abre o evento para
  edição naquele dia (`abrirEventoDaMatriz(linha, evento, data)`). Cada dia
  tem uma caixa de seleção (e **Marcar a semana**/**Desmarcar**): com dias
  marcados — inclusive de semanas diferentes — o botão vira **Replicar
  modalidade em N dia(s) marcado(s)** e replica nos dias marcados numa
  confirmação e numa gravação só (o Cancelar desfaz todos); sem marcação vale o
  dia do campo Dia. A gravação limpa as marcações. **Semana
  anterior/Próxima semana** movem o campo Dia. A semana relê ao trocar de
  semana e depois de cada gravação (`recarregarMatriz()`), não a cada troca de
  dia dentro dela. O card separado "Matrizes da semana" e a faixa de dias
  (`SeletorSemana`) saíram do plugin — não recriar a faixa de dias. O
  desenho da semana (setas, dias empilhados, cabeçalho do dia com o resumo,
  realce do dia escolhido e a tabela de cada dia) é o componente compartilhado
  `programacao/GradeSemana.svelte`: a `MatrizSemana` da Programação lê uma
  `programacao_matriz` por dia e o usa com `marcavel` (caixas e "Marcar a
  semana", da replicação); a lista de presença e o diário usam o mesmo desenho
  (§16). As
  datas saem de `semanaDoDia()`/`somarDias()` em `lib/calendario.ts`.
- **Programação herda a modalidade da agenda**: a programação **não escolhe**
  modalidade — a coluna `_programacao.modalidadeid` saiu no passo `2026111003`,
  com a agenda preenchida pelo backfill e o descarte arquivado em
  `migracao/` (GA-07). `salvar_agenda` exige a modalidade
  (`erro_agenda_modalidade_obrigatoria`/`_invalida`) e cria a programação vazia
  da agenda na mesma transação; `salvar_programacao` lê a modalidade da agenda,
  recusa `erro_agenda_sem_modalidade` e ignora o valor que vier no payload. A
  agenda não escolhe mais uma modalidade de agenda: não existe a etapa, a
  tabela (`local_gestaoacademica_agenda_tipo`), a coluna `tipoid` nem a
  entidade de CSV `agenda_tipo`.
- **Códigos**: `programacao_proximo_codigo` gera `Agenda` (agenda) e
  `Modalidade de horário` + 4 dígitos crescentes, pelo maior sufixo já gravado
  (regra geral na §6). A programação não tem código: o rótulo exibido é o
  **código da agenda**.
- A programação exige `agendaid` existente
  (`erro_programacao_agenda_obrigatoria`/`_invalida`), agenda com modalidade de
  horário (`erro_agenda_sem_modalidade`) e ao menos um dia
  (`erro_programacao_dias_obrigatorios`). `salvar_programacao()` ignora o
  `id` do cliente: localiza (ou cria) a linha única da agenda e substitui os
  dias/eventos dela. Cada evento exige nome (`erro_evento_nome_obrigatorio`),
  início e término (`erro_evento_horario_obrigatorio`) e término depois do
  início (`erro_evento_horario_ordem`). As unidades didáticas do evento são
  validadas contra `local_gestaoacademica_unidade_curricular`
  (`erro_programacao_unidade_invalida`).
- **Lista da Programação**: as três etapas do fluxo (Agenda, Modalidade
  de horário e Edição de programação) têm a lista da **etapa aberta embutida no
  fim do formulário Novo**, com o título acompanhando a etapa ("Agendas cadastradas",
  "Modalidades de horário cadastradas" ou "Programações cadastradas"). Todas
  usam a `ListaProgramacao` em `entidade={etapaProgramacao}`: exclusão em lote
  (`agenda`, `horario_modalidade` e `programacao`), **Editar** (a agenda e a
  modalidade abrem o próprio formulário; a programação abre o calendário da
  agenda dela) e **Detalhes** (`programacao_detalhar`). O formulário deixou de
  ter a lista embutida no fim do Novo e não recebe mais `aoErro`/`aoEditar`/
  `aoDetalhar`: ele só salva e sobe o toast.
  **Sem iCal**: a programação **não** importa nem exporta `.ics` — o endpoint
  `ajax/ical.php`, o serviço `ical`, a ação `programacao_exportar_ics` e os
  botões e o diálogo da tela foram removidos. Não recriar: os dias e eventos
  são montados e gravados só pelo calendário da agenda (`programacao_salvar`).
- **Docentes do evento**: o modal do evento (mais largo, `gs-modal-evento`)
  seleciona um ou mais docentes com designação na unidade didática escolhida,
  gravados em `_programacao_evento.docenteids` (JSON, passo `2026110907`); a
  lista da tela é a designação em vigor e a gravação aceita qualquer designação
  da unidade, para o evento antigo continuar editável. A lista do dia mostra os
  nomes dos docentes vinculados.
- **Sobreposição de eventos**: o modal do evento e a lista do dia comparam os
  intervalos do mesmo dia (fim igual ao início não conta) e mostram o aviso com
  a data, o intervalo sobreposto, o evento e as agendas envolvidas ("A × B"
  quando são diferentes). A sinalização é informativa: salvar um encontro
  simultâneo continua permitido.
- **Cascata**: excluir uma modalidade remove os eventos dele; excluir
  uma agenda remove a programação, os dias e os eventos dela; excluir uma
  programação remove os dias e os eventos. Modalidade em
  uso por programação é recusado (`erro_modalidade_em_uso`).
- Os atalhos **Programação**, **Agenda** e **Modalidade de horário** ficam na **Gestão** (`gestao`), cada um com a etapa única do seu
  cadastro (§12): a agenda, a modalidade de horário (com eventos de nome, início
  e término) e a edição da programação da agenda.
  Ao excluir a agenda, a programação dela também
  sai. A etapa da programação começa com a escolha da agenda; ao selecioná-la,
  `programacao_por_agenda` carrega a programação única e os dias/eventos já
  gravados no calendário para edição. Clicar no dia apenas marca/desmarca a
  seleção, sem abrir diálogo; os detalhes/eventos de um dia ficam no botão
  **Detalhes** da lista de dias selecionados. O modal do dia tem **Criar os
  eventos da modalidade neste dia** (copia os eventos da modalidade herdada pela
  agenda para aquele dia, sem duplicar evento idêntico) e **Novo evento**,
  **Editar** e **Excluir**; cada evento escolhe uma ou mais unidades
  didáticas em multiselect. A programação **não** tem seletor de modalidade nem
  replicação nos dias selecionados: a modalidade vem da agenda e o rascunho
  recusa agendas com modalidades diferentes. O detalhe somente leitura usa
  `programacao_detalhar` e mostra dias, eventos e unidades didáticas, além
  do histórico de auditoria (entidades `agenda`, `modalidade` e
  `programacao`).

#### Aviso

- Tabelas: `local_gestaoacademica_publicacao_modalidade` (name, code, description,
  tipoid, `template` e `slots` em JSON) e
  `local_gestaoacademica_publicacao_post` (publicacaoid, modalidadeid, `texto` já
  renderizado e `valores` em JSON por token). O fluxo reusa as tabelas da modalidade de fluxo e da enquete com `modalidade = publicacao` (`_fluxo_tipo` e
  `_enquete`), como os informes: não criar tabelas paralelas de tarefa, etapa,
  caixa ou parecer. A `_caixa` ganhou `origem`/`origemid` para identificar o
  post entregue (`origem = publicacao`), sem uma segunda caixa.
- **O aviso não tem tipo próprio**: o `tipoid` da modalidade aponta para uma
  **modalidade de fluxo** (`modalidade = informe`, TIFM), cadastrada no atalho **Modalidade de fluxo, check-list e legenda**. A etapa **Tipo de aviso** saiu da
  UI, da API, do CSV e da auditoria; os tipos TPBL que existiam foram
  reclassificados como modalidades de fluxo no upgrade (`2026102802`), preservando o
  código, para as modalidades e avisos antigos continuarem com o mesmo fluxo.
- `classes/local/servicos/publicacoes.php` é a porta de escrita:
  - `proximo_codigo()` devolve o `Modalidade_de_aviso_` + 4 números da **modalidade** (é o único
    código da tela); o aviso recebe `Aviso_` na gravação.
  - modalidade: `Modalidade_de_aviso_` + 4 números, exige `tipoid` de uma **modalidade de fluxo**
    (`erro_modalidade_publicacao_tipo_obrigatorio`/`_invalido`), `template` com ao
    menos um token e um `slots` na ordem dos tokens com tipo conhecido
    (`usuarios`, `ocupacoes`, `unidades`, `acoes` ou `data`,
    `publicacoes::TIPOS_SLOT`; outro tipo é recusado com
    `erro_modalidade_publicacao_slot_tipo`); chave
    `{{...}}` incompleta é recusada.O código é preservado na edição e modalidade já usado por aviso não é excluído (`erro_modalidade_publicacao_em_uso`). A modalidade escolhe ainda, em **Perfis que podem selecionar a modalidade** (`perfis` JSON, vazio = todos), para quais perfis aparece na escolha do aviso: `publicacao_catalogo` com `escolha` filtra por `publicacoes::listar_modalidades(true, $userid)` (o gestor vê todas), e a lista de Cadastrados, o detalhe e o CSV seguem com todas.
  - aviso: `Aviso_` + 4 números **sugerido no envio e editável** no modal de
    confirmação (`CodigoConfirmacao`; a API `publicacao_proximo_codigo` aceita
    `campo: 'publicacao'` e é leitura sem capability para o Acesso) (a `_enquete` exige
    código único), `tipoid` copiado da modalidade; normaliza os valores por token,
    exige todas as listas com o **mesmo tamanho** (uma posição por linha),
    renderiza o texto e grava o post
    em `_publicacao_post` na mesma transação em que copia a fila da modalidade de fluxo (`tarefas::copiar_para_enquete`) e entrega a primeira tarefa
    (`caixas::entregar_etapa_inicial`). Aviso não tem perguntas nem
    respostas: não passa por `caixa_responder`.
  - **linhas explícitas**: usuários, ocupações e unidades são gravados como listas
    de ids **na ordem das linhas** e sem deduplicar (`comum::ids_lista()`),
    porque a posição é o pareamento: a mesma pessoa pode ter duas ocupações ou
    duas unidades e a mesma ocupação pode valer para duas pessoas. Deduplicar
    (`ids_array()`) recusava a segunda linha ou desalinhava os pares.
  - **privacidade**: o `valores` do post guarda ids de usuários; o provider
    (`CAMPOS_JSON_USUARIOS` não serve para estrutura aninhada) chama
    `publicacoes::remover_usuario()`/`remover_usuarios()` na exclusão, que tira
    a **posição** do usuário de todas as listas e rerrenderiza o `texto` (ou o
    zera quando não sobra linha). `usuario_citado()`/`usuarios_citados()` e
    `publicacoes_do_usuario()` alimentam contexto, exportação e eliminação.
- **Slots do template**: não existe slot de texto livre — o texto fixo é
  escrito direto no template, fora dos tokens. Os tipos são `usuarios` (lista de
  usuários do Moodle), `ocupacoes` (lista de ocupações da estrutura), `unidades` (lista de
  unidades didáticas), `acoes` (**lista fixa no código**, não é cadastro da
  estrutura) e `data` (input `type=date`, gravada como `aaaa-mm-dd`). As ações
  de `publicacoes::ACOES_FIXAS` — `designado`, `atuar`, `exercer`, `compor`,
  `presidir`, `receber`, `concluiu` e `obteve` — são o catálogo do token
  `{{ações}}` (o mesmo de `ACOES_PUBLICACAO` em `publicacao.ts`); a gravação
  guarda o rótulo e recusa qualquer outro. O template é repetido uma vez por
  **linha**, com o texto fixo e a data repetidos: `{{usuarios}} foi designado para
  {{ocupacoes}}` com as linhas Frederico+docente e José+chefe sai “Frederico foi
  designado para docente, José foi designado para chefe”. O post guarda o
  texto renderizado **e** o JSON dos valores.
- **Aviso**: um único dropdown de modalidade; a tela mostra o template,
  um campo por slot de data e uma **tabela de linhas**, cada linha com um
  select por slot de lista (pessoa + ocupação + unidade na mesma linha), com
  Adicionar/Remover. O aviso entra na caixa de entrada do responsável pela
  **primeira tarefa**; análise e arquivamento seguem as telas comuns
  (`analise_listar`/`arquivo_listar` com modalidade `publicacao`) e o parecer é
  por etapa.
- **Check-list do aviso**: o aviso usa o **mesma modalidade de check-list do
  informe** (`_informe_modalidade`, escolhido pelo `SeletorChecklist` na etapa
  Aviso e no Acesso) e a mesma coluna de snapshot: `publicacao_salvar`
  aceita `informemodalidadeid` (0 = sem check-list), copia os itens com
  `cumprido: false` e grava em `_enquete.checklist` na mesma transação do post.
  Quem marca é o responsável pela etapa de análise atual, pela ação
  `checklist_atualizar` (§11, funções em `tarefas`); as demais telas — Arquivo,
  Caixa, detalhe da Gestão, **Cadastrados** (colunas da modalidade e “N de M”) e
  Relatório (tabela, registro e exportação CSV) — mostram a check-list
  **somente leitura**.
- **Novo aviso responsivo**: o formulário (`gs-pub-form`) e o modal (`gs-modal-aviso`) zeram o
  `min-width` dos blocos e a tabela de linhas rola na horizontal em `.gs-pub-rolagem`, sem alargar
  a página em tela estreita ou com zoom.
- **Visibilidade no Avisos**: o envio do aviso escolhe em **Visível para** quais
  perfis veem o post no painel **Avisos** da Caixa — os **perfis do plugin**
  (`publicacoes::PERFIS` = `autorizacoes::ROTULOS`: Gestor, Docente, Técnico
  acadêmico, Pedagogo, Psicopedagogo, Gestor acadêmico e Discente, no
  `PERFIS_PUBLICACAO` de `lib/publicacao.ts`), JSON em `_publicacao_post.perfis`
  — o formulário do aviso **não oferece o Gestor** (`PERFIS_VISIVEL_PARA`, os
  perfis sem ele; `PERFIS_PUBLICACAO` segue rotulando os avisos já gravados);
  **nenhum marcado = todos os perfis**. A entrega nas caixas continua sendo para
  todos; a leitura é que filtra, em `publicacoes::boletim()` (lista, CSV e selo
  "Novo"), `listar()` e `pode_ver()`, por `alcanca_perfis()`: os perfis
  **acumulam** (`autorizacoes::perfis_do_usuario()`), então basta o usuário ter um
  dos perfis marcados. O valor antigo `comum` vale como `discente`. A seleção
  aparece no detalhe e no card Avisos, e o CSV do aviso leva a coluna `perfis`
  (valores separados por `|`).
  O selo **Novo** por usuário fica em `local_gestaoacademica_aviso_visto` e é
  marcado por `boletim_marcar_vistos`. A edição regrava a seleção sem reentregar
  as caixas.
- **Avisos**: no arquivamento (`arquivadaem > 0`), `publicacoes::entregar_boletim()`
  grava uma linha `caixa = boletim` por usuário ativo (exceto o guest) com
  `origem = publicacao` e `origemid` = id do post; o card **Avisos** de Caixas lê
  `boletim_listar`, filtra por **modalidade** e mostra o texto renderizado e a data de
  aviso (§11); em fluxo, não aparece.
- Os atalhos **Aviso** e **Modalidade de aviso** ficam na
  Gestão (`gestao`), cada um com a etapa única do seu cadastro (§12) — a etapa
  Tipo de aviso foi removida e a modalidade escolhe a **modalidade de fluxo**.
  **Cadastrados** e o detalhe somente leitura usam `publicacao_detalhar`
  (entidades `modalidade` e `publicacao`) e a trilha de auditoria
  (`publicacao_salvar`/`publicacao_excluir`, entidades `publicacao_modalidade` e
  `publicacao`).

### CSV: exportação, importação e cabeçalhos

Fonte única de exportação, modalidade, prévia e importação de todas as seções.
Etapa que não aparece em `csv::ENTIDADES` **não** tem CSV — hoje todas as etapas
dos dezoito fluxos têm entidade, exceto as duas telas por estudante — neuroaprendizagem e questionários —, que são
relatório, não cadastro. A **legenda** (Legenda_) e o **diário de instrução**
(Diário_de_instrução_)
têm entidade: o diário usa a legenda na etapa **Fato observado** e o próprio
diário na etapa **Diário de instrução**.

- **Entidades** (`csv::ENTIDADES`): `csv.php` lê e grava o CSV de **cada
  etapa**: `grupo`, `turma`, `subturma`, `ocupacao`,
  `setor`, `acao`, `vinculo`, as três etapas de unidades didáticas (`unidade`,
  `ementa`, `elemento`), as etapas dos fluxos de informes (`fluxo_tipo`,
  `informe_modalidade`, `informe_modalidade_texto`, `informe`), especialidades (`quadro`, `especialidade`, `certificacao`), competências/perfis
  (`competencia`, `perfil`, `funcao_cognitiva`, `competencia_modalidade`),
  ocupação e contexto (`ocupacao`, `contexto`), programação (`agenda`, `horario_modalidade`,
  `programacao`), avisos (`publicacao_modalidade`, `publicacao`), currículo
  (`curriculo_modulo_tipo`, `curriculo_periodo_tipo`,
  `curriculo`, `curriculo_vinculo`, `curriculo_prerequisito`,
  `curriculo_avaliacao_tipo`, `curriculo_avaliacao`), cursos e projetos
  (`curso_tipo`, `curso`, `projeto`, `curso_vinculo`), lista de presença
  (`lista_presenca`; o tipo da lista não é entidade: é uma
  **modalidade de fluxo**, a mesma dos informes), diário de instrução (`legenda` e
  `diario`), metodologia didática (`metodologia`), designação (`docencia`) e
  livro de notas (`livro_notas`, uma linha por nota).
  Cada entidade tem o seu cabeçalho (`csv::CABECALHOS`) — **sempre `tipo`,
  `id` e os campos do formulário**: não há coluna que a tela não peça (Nome e
  Descrição só onde a etapa pede; o Título é o rótulo nos demais) e o `id` é só
  referência na exportação, porque importar sempre **cria** (a importação
  descarta a coluna). A lista abaixo descreve os campos de cada etapa:
  - grupo: `tipo,id,codigo,descricao,usuarios,coortes`
  - turma: `tipo,id,codigo,descricao,usuarios,grupos`
  - subturma: `tipo,id,codigo,descricao,usuarios,turmas`
  - ocupação: `tipo,id,codigo,certificacoes,perfis` (as duas listas por `|`)
  - setor: `tipo,id,codigo`
  - vínculo: `tipo,id,usuario,ocupacoes,setores` (usuário por username ou id)
  - tipo de unidade didática: `tipo,id,codigo`
  - unidade didática: `tipo,id,codigo,descricao,sigla,cor,tipocodigo` (+ `arquivado`; as
    ocupações saíram da unidade e estão no CSV do vínculo do currículo)
  - ementa: `tipo,id,codigo,unidades`
  - conteúdo curricular:
    `tipo,codigo,ementas,tepr,contextos,tiposconteudo` — as mesmas colunas da
    lista, **sem Nome nem Descrição** (o Título é o rótulo): `tepr` traz `Te`,
    `Pr`, `Te/Pr` ou vazio (a natureza é opcional, como no formulário) e o
    `codigo` das três etapas do currículo é gerado pelo
    sistema: `Unidade_didática_`/`Ementa_`/`Conteúdo_curricular_` + 4 números, com a coluna só de
    referência)
  - modalidade de fluxo: `tipo,id,codigo,modalidades,forafluxo,tarefas` (`forafluxo` em `Sim`/`Não`; mesma fila
    do tipo de enquete e as modalidades separadas por `|`, por nome ou código;
    código `TIFM` automático, coluna só de referência)
  - modalidade de check-list: `tipo,id,codigo,itens` (JSON de lista com
    `ordem` e `texto`; código `Modalidade_de_check-list_` automático, coluna só de referência)
  - modalidade de informe: `tipo,id,codigo,tipocodigo,campos,perfis` (o
    `tipocodigo` é o código de uma **modalidade de fluxo** da modalidade informe e
    `campos` é o JSON de lista com `nome`, `tipo`, `responsavel` (`encaminhador` ou `acompanhante`, este só com a modalidade de fluxo "Fora do fluxo") e, no campo de legenda, `categoriaid` (categoria herdada; 0 = todas as de informe) — `texto` para textarea, `input` para a linha única e `legenda` para a lista suspensa; tipo ausente vira `texto` e tipo desconhecido
    recusa a linha; `perfis` lista os perfis que veem a modalidade na escolha (`docente`, `tecnico`, `pedagogo`, `comum`), célula vazia = todos e perfil desconhecido recusa a linha; código `Modalidade_de_formulário_` automático, coluna só de referência)
  - informe: `tipo,id,codigo,tipocodigo,modalidadecodigo,checklist,legendas` (o informe
    não tem nome nem descrição no arquivo; `codigo` é **obrigatório**, `Informe_` + 4
    números). `modalidadecodigo` é opcional (vazio = sem check-list) e `checklist` é o
    snapshot `[{texto, cumprido}]` — vazio copia os itens da modalidade, preenchido
    mantém o `cumprido` de cada item na reimportação. O `tipocodigo` continua na
    coluna porque a importação do informe não passa pela **modalidade de informe**
    (MINF): o informe importado não tem campos e o tipo vem da própria coluna
  - quadro: `tipo,id,codigo,descricao,sigla`, especialidade:
    `tipo,id,codigo,descricao,sigla,quadros,ocupacoes` e certificação:
    `tipo,id,codigo,sigla` (códigos `Quadro_`/`Especialidade_`/`Certificação_`
    automáticos; a certificação leva a sigla na exportação, como a ação)
  - competência: `tipo,id,codigo,descricao`, perfil:
    `tipo,id,codigo,descricao,sigla,competencias` e função cognitiva:
    `tipo,id,codigo,sigla` (`Competência_`/`Perfil_de_egresso_`/`Função_cognitiva__`; nenhuma das etapas tem tipo)
  - contexto de emprego: `tipo,id,codigo,sigla,ocupacoes,competencias`
    (`Contexto_ocupacional_`; as competências do contexto são opcionais e podem
    ir vazias)
  - agenda: `tipo,id,codigo,modalidadecodigo,descricao,curso,subturmas` e
    modalidade de horário:
    `tipo,id,codigo,eventos` (`Agenda`/`Modalidade de horário`; os dois são
    identificados pelo código e **não têm coluna `nome`**); `curso` e
    `subturmas` são os herdados pelo cadastro da agenda e `eventos` é
    um JSON de lista com `name`, `starttime` e `endtime` (`HH:MM`)
  - programação: `tipo,id,agendacodigo,dias` (sem nome, sem código e sem
    modalidade próprios: o rótulo exibido é o código da agenda e a modalidade é
    a dela; `dias` é um JSON de lista com `data` (`aaaa-mm-dd`) e `eventos` com
    `name`, `starttime`, `endtime` e os ids que a gravação lê — `unidadeids`,
    `cursoid` (curso acadêmico; o projeto é herdado dele), `subturmaids`,
    `docenteids` e, nos eventos antigos, `courseid` (Moodle). A exportação leva
    também, **só para leitura** (a importação ignora), `unidades`, `curso`,
    `projetoid`/`projeto`, `subturmas`, `docentes`, `reprogramacoes` (unidade e
    lista) e `registros` (listas e diários do evento); o arquivo exportado
    reimporta com os mesmos eventos)
  - modalidade de aviso: `tipo,id,codigo,tipocodigo,template,slots,perfis`
    (código `Modalidade_de_aviso_` automático; `tipocodigo` é o código de uma **modalidade de fluxo**,
    `template` é a frase com tokens `{{token}}` e
    `slots` é um JSON de lista com `token` e `tipo`). Não existe entidade de tipo
    de aviso: a etapa saiu e o tipo do aviso é a modalidade de fluxo
  - aviso: `tipo,id,modalidadecodigo,perfis,valores` (`perfis` lista os perfis que
    veem o post no Avisos — `comum|gestor|docente`, vazio = todos; `valores` é um JSON de objeto
    token → valor; as listas de usuários/ocupações/unidades vêm na ordem das
    linhas e podem repetir o mesmo id, e o código `Aviso_` é gerado na gravação)
  - currículo: `tipo,id,codigo,datainicio` e as etapas simples
    `curriculo_modulo_tipo`/`curriculo_periodo_tipo`/`curriculo_avaliacao_tipo`:
    `tipo,id,codigo` (códigos `Módulo_`/`Período_`/`Currículo_`/`Modalidade_de_avaliação_`/`Avaliação_`
    automáticos, coluna só de referência)
  - vínculo do currículo: `tipo,id,curriculocodigo,unidadecodigo,cargahoraria,campo,modulocodigo,periodocodigo,cursos,ocupacoes`
    (uma linha por unidade vinculada; os cursos do Moodle são opcionais e
    entram por nome completo, `Nome#id` ou id; as ocupações da unidade no
    currículo são opcionais, por Título ou `Título#id`, separadas por `|`)
  - ação: `tipo,id,codigo,sigla` (a ação é o único cadastro de
    estrutura com a sigla **e** o código editável na tela, então o arquivo precisa
    trazer o código; ocupação e setor geram o código no servidor)
  - pré-requisitos: `tipo,id,curriculocodigo,unidadecodigo,prerequisitos` (a
    unidade que **recebe** os pré-requisitos e as outras unidades do mesmo
    currículo, separadas por `|`) — o pré-requisito não tem tabela própria:
    vive no vínculo, e a linha identifica o vínculo pelo currículo e pela unidade
  - currículo e avaliação: `tipo,id,codigo,sigla,ementas,unidades,tiposavaliacao,quizzes`
    (as `ementas` são opcionais e precisam citar uma das unidades escolhidas)
    (`Avaliação_` automático; os quizzes são opcionais) e curso acadêmico:
    `tipo,id,codigo,descricao,sigla,tipocodigo,datainicio,datafim` (+ `arquivado`, como nos demais cadastros; a modalidade é **opcional**: célula vazia
    grava sem modalidade; o curso não tem Nome/Descrição e a sigla tem até 8 caracteres; as datas são opcionais,
    em `dd/mm/aaaa` ou `aaaa-mm-dd`, com término inclusivo no fim do dia e nunca antes do início)
  - projeto pedagógico: `tipo,id,codigo,descricao,sigla,frequencia,regranota`
    (`Projeto_` automático; a regra de frequência é o percentual de referência,
    vazio ou 0 sem regra, e só aceita inteiro de 0 a 100; `regranota` é o JSON
    `[{tipocodigo, peso}]`) e
    vínculo do curso: `tipo,id,cursocodigo,projetocodigo,curriculocodigo,perfilcodigo,turmas,especialidades`
    (o vínculo é único por curso + projeto + currículo + perfil; repetir a
    combinação é recusado)
  - motivo de ausência: **não tem entidade de CSV**. A etapa **Motivo de ausência**
    mostra as legendas marcadas como motivo de ausência e só configura o **tempo
    limite** em minutos, na linha única de `_lista_presenca_tipo` com `tipoid = 0`;
    o motivo de cada ausente é a legenda gravada em
    `_lista_presenca_aluno.motivolegendaid`. A etapa **Tipo** saiu do fluxo: o tipo
    da lista é uma **modalidade de fluxo** e não tem entidade.
  - lista de presença: `tipo,id,codigo,tipocodigo,projetocodigo,responsavel,acessoirregular,docenteausente,observacoes,eventos,presencas`
    (o `codigo` (`Lista_de_presença_` + 4 números) serve só de referência; a lista importada
    nasce **sem nome**, com o código como rótulo)
    (`eventos` é um JSON de lista com `data`, `name`, `starttime` e `endtime` —
    o evento é localizado na programação por esses quatro campos — e`presencas` um JSON com `usuario`, `presenca` (`P`/`A`), `motivo` (código da legenda do
    ausente, vazio quando não houver) e `motivosigla` (a sigla da mesma legenda, só
    leitura na importação) por estudante; `responsavel` é o `username`
    do **docente designado** e `acessoirregular`/`docenteausente` aceitam
    `Sim`/`Não`; valem as regras do formulário: designação em vigor, prazo do
    tempo limite e todos os estudantes do projeto marcados)
  - legenda: `tipo,id,codigo,categoria,descricao,sigla,lista_presenca,diario,informe,acompanhamento_discente,acompanhamento_docente`
    (`Legenda_` automático; a `categoria` é obrigatória e resolvida pelo
    Título, e os serviços `lista_presenca` e `diario` são **derivados** da
    categoria (Motivos de ausência / Fatos observados); `informe` e os dois
    acompanhamentos são só leitura e saem `Não`). O arquivo tem as colunas
    da tela: o nome do registro é o próprio código e a descrição é opcional)
  - diário de instrução: `tipo,id,codigo,tipocodigo,curso,eventos,ementas,conteudos,metodologias,alunos`
    (o diário **não tem nome** — o `codigo` `Diário_de_instrução_` + 4 números é o rótulo e a
    coluna serve só de referência; `curso` é o nome completo do curso do Moodle
    e `alunos` um JSON com `usuario`, `observacao`, `fatos` — os códigos das
    legendas marcadas no estudante, que precisam estar cadastradas como fato
    observado — e `fatossiglas`, com a sigla de cada fato na mesma ordem (só
    leitura na importação); valem as regras do formulário: modalidade de fluxo da modalidade
    diário e todos os estudantes do curso no arquivo)
  - diário de rotina: `tipo,id,codigo,tipocodigo,curso,registros` (o `codigo`
    `Diário_de_rotina_` + 4 números é só referência; `curso` é o Título do curso
    acadêmico e `registros` um JSON de lista com `data` (`aaaa-mm-dd`),
    `descricao`, `legenda` (Título ou sigla, da modalidade "Registros de
    rotina"), `turma`, `subturmas` e `unidades` pelo Título ou `Título#id`;
    `legendasigla` sai na exportação e é ignorada na importação)
  - designação: `tipo,id,codigo,docente,unidades,unidadesemvigor,datainicio,datafim` (o `docente` é o
    **username** do Moodle e as `unidades` aceitam o Título ou `Título#id`, separadas
    por `|`; as datas em `dd/mm/aaaa` ou `aaaa-mm-dd` e o código `Designação_` é
    gerado na gravação, com a coluna só de referência)
  - atividade especializada: `tipo,id,unidade,curso,area,quizzes,lessons` (unidade
    por Título, curso do Moodle por nome completo, área pelo rótulo e as
    atividades pelos nomes do curso, separadas por `|`; importar cria ou
    reaproveita a seleção do par unidade + curso)
  - metodologia didática: `tipo,id,codigo,sigla,passos` (o código
    `Metodologia_` + 4 números é **editável** na tela e vale no arquivo; célula vazia faz
    o serviço gerar o próximo; `passos` é o passo a passo em **HTML**, gravado
    já filtrado pela allow-list do serviço). A tela não pede Nome nem Descrição,
    e a importação grava só essas colunas (o arquivo não tem Nome nem Descrição)

  Listas separadas por `|`; saída com `;` e BOM (Excel pt-BR), leitura aceita
  `,` ou `;`. O cabeçalho é lido **por nome**, em qualquer ordem, e precisa ter
  exatamente as colunas da entidade: coluna a mais ou a menos recusa o arquivo.
- Exportação, modalidade, prévia e importação são as ações `exportar` (view),
  `modalidade` (manage), `previa` (manage) e `importar` (manage) do `ajax/api.php`,
  com o payload `entidade`. A modalidade é gerada com o usuário da sessão no
  exemplo de fluxo e de vínculo.
- **Recortes da exportação** (`csv::exportar($entidade, $filtros)`):
  `legendas` (lista de siglas; aceita também a forma antiga `legenda`) recorta
  o **informe** pela coluna `legendas`, a **lista de presença** pelo
  `motivosigla` das presenças e o **diário** pelo `fatossiglas` dos estudantes —
  sigla que não aparece na linha deixa a linha fora; `servico` recorta a
  **legenda** pela coluna do serviço (`Sim`), usado pelo filtro de serviço da
  lista de legendas. O recorte por `legendas` fica só no serviço: **informe,
  lista de presença e diário de instrução não têm seletor de legenda** — o
  Exportar CSV de `ListaInformes`, `ListaPresencas` e `ListaDiarios` leva sempre
  todas as legendas (o antigo `SeletorLegendaCsv` saiu; não recriar).
  Não existem `gestao/exportar.php` nem `gestao/modalidade.php`.
- Upload em massa é por etapa: o CSV enviado só pode conter linhas daquela
  entidade (`csv::analisar($csv, $entidade)` e
  `csv::importar($csv, $entidade, $userid)`); linhas de outra entidade viram
  erro de prévia, nunca importação silenciosa. Enquete importada segue as
  mesmas regras do formulário (cópia do fluxo e entrega nas caixas).
- **Exportar CSV** (`BotaoExportar.svelte`): existe em **todas** as etapas com
  entidade em `csv::ENTIDADES`, no formato que a importação aceita — serviços,
  cadastros, unidades didáticas, currículo, cursos/projetos e lista de
  presença. Tela nova só ganha o botão depois de a entidade existir em
  `csv.php`; não criar entidade de CSV para relatório.

#### Exemplos de CSV por etapa

> **Atenção**: o cabeçalho canônico é o de `csv::CABECALHOS` (sempre `tipo`,
> `id` e os campos do formulário) e o arquivo de exemplo correto sai pelo botão
> **Baixar arquivo de exemplo** da tela. Os blocos abaixo são ilustrativos e
> **não** estão no formato atual — as colunas `nome`/`descricao` deixaram de
> existir onde a tela usa o Título como rótulo.

Cada bloco abaixo é um arquivo completo: a primeira linha é o cabeçalho e a
segunda, um registro válido. **Toda etapa abre com `tipo;id`** e depois os campos
do formulário; os blocos mostram a linha de cada etapa e o arquivo definitivo sai
do botão **Baixar arquivo de exemplo** (`csv::modalidade()`), que já inclui a
coluna `id` (valor `0`). Troque nomes, códigos e usuários pelos cadastrados
do site — `usuario` é o **username** do Moodle, não o nome completo. A
importação sempre **cria** registros: o código `...9001` precisa estar livre e
código repetido vira erro de prévia, nunca atualização silenciosa (a exceção é
vínculo, único por usuário). O botão **Baixar arquivo de exemplo** gera estes
mesmos formatos com dados reais do site.

**Grupo** (etapa Grupo, em Grupos, turmas e subturmas):

```csv
tipo;id;codigo;descricao;usuarios;coortes
grupo;0;Grupo_9001;Grupo de exemplo;docente01;
```

**Turma** (etapa Turma):

```csv
tipo;id;codigo;descricao;usuarios;grupos
turma;0;Turma_9001;Turma de exemplo;docente01;Grupo exemplo
```

**Subturma** (etapa Subturma):

```csv
tipo;id;codigo;descricao;usuarios;turmas
subturma;0;Subturma_9001;Subturma de exemplo;docente01;Turma exemplo
```

As entidades `modalidade` (modalidade de enquete) e `enquete` saíram do CSV com o
serviço de enquete (2026111727).

**Ocupação** (etapa Ocupação, em Novos setores, ocupações e contextos ocupacionais):

```csv
tipo;codigo;certificacoes;perfis
ocupacao;Ocupação_9001;Certificação_9001;Perfil_de_egresso_9001
```

`certificacoes` e `perfis` são opcionais, separados por `|` e aceitam código, nome ou
`Nome#id`, como as demais relações; token desconhecido vira erro de prévia.

**Setor** (etapa Setor):

```csv
tipo;nome;codigo;descricao
setor;Setor exemplo;Setor_9001;Setor acadêmico
```

**Vínculo** (etapa Vínculo):

```csv
tipo;usuario;ocupacoes;setores
vinculo;docente01;Ocupação exemplo;Setor exemplo
```

Ocupações e setores são separados por `|` (`Ocupação exemplo|Ocupação arquivista`) e
aceitam nome ou `Nome#id`. O vínculo é único por usuário: importar de novo o
mesmo username atualiza ocupações e setores.

O **tipo de unidade didática** não tem mais etapa no fluxo: as quatro categorias
fixas (Disciplina, Estágio supervisionado, Atividade complementar e Projeto
didático) criam o cadastro na primeira utilização, e o **Design** do mapa ainda
cria tipos novos. A entidade `tipo_uc` continua aceita pela API de CSV
(`tipo;codigo;descricao`), sem botão de exportação/upload nas telas.

**Unidade didática** (etapa Unidade didática):

```csv
tipo;id;codigo;descricao;sigla;cor;ocupacoes;tipocodigo;arquivado
unidade;0;Unidade_didática_9001;;CAL;;Ocupação_0001;Disciplina;Não
```

`tipocodigo` aceita a **categoria** da unidade — **Disciplina**, **Estágio
supervisionado**, **Atividade complementar** ou **Projeto didático** — e o
cadastro do tipo é criado automaticamente na importação, como no formulário; o
código de um tipo já cadastrado (`Tipo_de_unidade_0001`) também é aceito. A
coluna `codigo` da unidade é gerada pelo sistema e serve só de referência: pode
ir vazia. `sigla` é a sigla opcional da unidade (até 8 caracteres), a mesma da
tela: célula vazia grava sem sigla.

**Ementa** (etapa Ementa):

```csv
tipo;nome;codigo;descricao;unidades
ementa;;;;Cálculo I
```

`unidades` usa `|` e aceita nome ou `Nome#id`. A ementa **não pede Nome nem
Descrição** na tela: o Título (`Ementa_` + 4 números) identifica o registro, as
duas colunas podem ir vazias e o nome nasce com o código.

**Conteúdo curricular** (etapa Conteúdo curricular):

```csv
tipo;codigo;ementas;tepr;contextos;tiposconteudo
elemento;;Ementa de Cálculo;Te/Pr;Contexto_ocupacional_0001;Conteúdo conceitual
```

O conteúdo curricular **não tem Nome nem Descrição** no arquivo: o `codigo` (Título)
é gerado pelo sistema e a coluna serve só de referência. `tepr` aceita `Te`, `Pr`,
as duas (`Te/Pr`, `Te - Pr`, `Te e Pr`) ou vazio — a natureza é opcional, como no
formulário. O cabeçalho antigo, com `nome`/`descricao`/`teoria`/`pratica`, é recusado. O tipo de conteúdo entra pelo
Título (`Tipo_de_conteúdo_0001`, o que a exportação grava) ou pelo nome da categoria
(Conceitual, Procedimental, Atitudinal) — versão `2026111863`; antes só o nome era aceito e
o arquivo exportado não voltava na importação.
Unidades, ementas, competências e tipos de conteúdo usam `|` e aceitam nome ou
`Nome#id`, como nos demais arquivos. A **ordem do currículo** vale para o
upload: unidade → ementa → elemento, porque cada etapa
resolve as referências da anterior. O tipo da unidade não entra na ordem: a
categoria em `tipocodigo` cria o cadastro junto com a unidade.

**Modalidade de fluxo** (etapa Modalidade de fluxo, em Informes):

```csv
tipo;nome;codigo;descricao;modalidades;tarefas
fluxo_tipo;Informe de estágio;;Fluxo do informe;informe;analise:docente01|arquivamento:docente01
```

`modalidades` lista os fluxos que podem escolher o tipo (`enquete`, `informe`,
`publicacao`, `lista_presenca`, `diario`, pelo nome ou pelo código, separados por
`|`), com ao menos uma obrigatória. Mesma fila do tipo de enquete: ao menos uma
`analise:username` e um único `arquivamento:username` no fim. O código é gerado
pelo sistema.

**Modalidade de check-list** (etapa Modalidade de check-list, em Informes):

```csv
tipo;nome;codigo;descricao;itens
informe_modalidade;Modalidade de conferência;;Conferência do informe;"[{ ""ordem"": 1, ""texto"": ""Documentação anexada"" }, { ""ordem"": 2, ""texto"": ""Assinatura do responsável"" }]"
```

`itens` é um JSON em uma única célula, na ordem da check-list: cada item tem
`texto` (obrigatório) e `ordem` (renumerada pela gravação). Pelo menos um item é
obrigatório. O código é `Modalidade_de_check-list_` + 4 números, gerado pelo sistema.

**Modalidade de informe** (etapa Modalidade de informe, no Informe):

```csv
tipo;nome;codigo;descricao;tipocodigo;campos;perfis
informe_modalidade_texto;Modalidade de relato;;Modalidade do relato de estágio;TIFM0001;"[{ ""nome"": ""Relato"", ""tipo"": ""texto"" }, { ""nome"": ""Responsável"", ""tipo"": ""input"" }]";docente|comum
```

`tipocodigo` precisa ser o código de uma **modalidade de fluxo** que atenda a modalidade
informe e `campos` é um JSON em uma única célula, na ordem do formulário: cada
campo tem `nome` e `tipo` (`texto` = textarea, `input` = linha única,
`legenda` = lista suspensa das legendas da categoria do campo). Tipo
ausente vira `texto`; tipo desconhecido e célula vazia recusam a linha. `perfis`
lista os perfis que veem a modalidade na escolha (`docente`, `tecnico`,
`pedagogo` e/ou `comum`, separados por `|`); célula vazia = todos os perfis e
perfil desconhecido recusa a linha. O código é `Modalidade_de_formulário_` + 4 números, gerado pelo sistema.

**Informe** (etapa Informe):

```csv
tipo;codigo;tipocodigo;modalidadecodigo;descricao;checklist
informe;Informe_0001;TIFM0001;;Relato de estágio do semestre;
```

O informe **não tem nome**: a descrição identifica o registro. `codigo` é
obrigatório (diferente das demais etapas) e `tipocodigo` precisa ser o código de
uma modalidade de fluxo. `modalidadecodigo` é **opcional** (vazio = informe sem
check-list) e `checklist` é o snapshot dos itens
(`[{"texto": "Documentação anexada", "cumprido": true}]`): vazio copia os itens
da modalidade com `cumprido: false`, preenchido mantém o estado de cada item. Importar
um informe cria também o fluxo nas caixas, como o formulário.

**Quadro** (etapa Quadro, em Especialidades):

```csv
tipo;id;codigo;descricao;sigla
quadro;0;Quadro_9001;Formações da área da saúde;QDR
```

**Especialidade** (etapa Especialidade):

```csv
tipo;id;codigo;descricao;sigla;quadros;ocupacoes
especialidade;0;Especialidade_9001;Cuidado e gestão em enfermagem;ENF;Quadro de saúde;Ocupação_0001
```

`quadros` e `ocupacoes` usam `|` e aceitam nome ou `Nome#id`, como as demais
relações; `ocupacoes` é opcional (célula vazia grava sem ocupação).

**Certificação** (etapa Certificações):

```csv
tipo;nome;codigo;sigla;descricao;perfis
certificacao;Certificação de qualidade;Certificação_9001;CQL;Auditoria interna da qualidade;Perfil_de_egresso_0001
```

A certificação tem os mesmos campos do quadro mais a `sigla` (até 8 caracteres) e os
**perfis por competências** da certificação (opcional, separados por `|`);
o código `Certificação_` é gerado pelo sistema e a coluna serve só de referência.

**Competência** (etapa Competência, em Competências, perfis e funções
cognitivas):

```csv
tipo;id;codigo;descricao
competencia;0;Competência_9001;Analisa situações e conclui
```

**Perfil** (etapa Perfil):

```csv
tipo;id;codigo;descricao;sigla;competencias
perfil;0;Perfil_de_egresso_9001;Competências esperadas do gestor;PGE;Raciocínio lógico
```

**Função cognitiva** (etapa Função cognitiva, em Competências, perfis e funções
cognitivas):

```csv
tipo;nome;codigo;descricao
funcao_cognitiva;Memória de trabalho;;Retenção temporária
```

O código da função é `Função_cognitiva__` + 4 números, gerado pelo sistema e não exigido no
arquivo.

**Contexto ocupacional** (etapa Contexto ocupacional, no mesmo atalho):

```csv
tipo;nome;codigo;descricao;ocupacoes;competencias
contexto;Hospital universitário;;Contexto assistencial;Coordenação de curso;Raciocínio lógico
```

`ocupacoes` é obrigatório (ao menos uma ocupação) e `competencias` é opcional: a
célula vazia grava o contexto sem competências, e a mesma lista separada por `|`
dos demais arquivos aceita nome ou `Nome#id`. O código `Contexto_ocupacional_` também é gerado
pelo sistema.

**Agenda** (etapa Agenda):

```csv
tipo;id;codigo;modalidadecodigo;descricao
agenda;0;Agenda_9001;Modalidade_de_horário_0001;Primeiro semestre de 2027
```

Agenda e modalidade de horário são identificados pelo código — o arquivo **não tem
coluna `nome`** e a gravação usa o próprio código como rótulo. Como nas demais
etapas com código automático, o `codigo` do arquivo é conferido mas a gravação
gera o próximo número (`Agenda_0001`). `modalidadecodigo` é obrigatório: é dela
que a programação herda os tempos dos eventos do dia.

**Modalidade de horário** (etapa Modalidade de horário):

```csv
tipo;codigo;descricao;eventos
horario_modalidade;Modalidade_de_horário_9001;Aulas de 50 minutos;"[{ ""name"": ""Aula 1"", ""starttime"": ""08:00"", ""endtime"": ""08:50"" }]"
```

`eventos` é um JSON em uma única célula, com `name`, `starttime` e `endtime` em
`HH:MM` (término depois do início). Como na modalidade de enquete, mantenha a célula
entre aspas e as aspas internas duplicadas no Excel/Calc.

**Programação** (etapa Programação):

```csv
tipo;id;agendacodigo;dias
programacao;0;Agenda_0001;"[{ ""data"": ""2027-03-01"", ""eventos"": [{ ""name"": ""Aula 1"", ""starttime"": ""08:00"", ""endtime"": ""08:50"", ""unidadeids"": [], ""cursoid"": 0, ""subturmaids"": [], ""docenteids"": [] }] }]"
```

`agendacodigo` precisa existir (com modalidade de horário) e `dias` é um JSON de lista
com `data` (`aaaa-mm-dd`) e `eventos`. Cada evento aceita `unidadeids`
(unidades didáticas), `cursoid` (curso acadêmico do plugin, do qual o projeto é
herdado), `subturmaids` (só as herdadas do projeto) e `docenteids` (docentes com
designação na unidade) — todos opcionais e validados como no modal do evento. As
demais chaves da exportação (nomes, projeto, reprogramações e registros) são só
leitura. A programação não tem nome nem código próprios — o nome exibido é o da
agenda —, e importar o arquivo edita **somente os eventos presentes nele**
(`somenteinformados`). **A programação nunca é apagada e recriada**: tanto o upload
quanto o Salvar da tela passam por `programacao::reconciliar_dias()`, que casa cada
evento recebido primeiro pelo **id** (`ids` no payload: o arquivo exportado leva o
`id` de cada evento e o rascunho da tela manda os ids das agendas de origem — vale o
desta programação; casado pelo id, o evento pode mudar de dia e de horário) e depois
pelo nome + início + término no mesmo dia, **atualiza no lugar** (o id continua, e
com ele as listas de presença e os diários ligados) e cria só o que não casou. No
upload **nada é removido** — nem os outros dias nem os outros eventos do mesmo dia; o
Salvar da tela, que envia o rascunho inteiro, remove só o evento e o dia que o
usuário tirou. Não voltar a `remover_dias()` + reinserção na gravação: os ids novos
deixavam listas e diários apontando para eventos inexistentes. **Padrões do evento carregado**
(`programacao_upload::com_padroes()`): nome, início, término e unidade didática vêm
do arquivo (a unidade pela relação da prévia); quando o arquivo não traz, o evento
grava o **curso acadêmico da agenda** (o projeto é herdado dele), **todas as
subturmas herdadas pela agenda** e **todos os docentes com designação em vigor**
nas unidades do evento (`listas_presenca::docentes_das_unidades()`, a lista do
modal do evento). Valor preenchido no arquivo é mantido; a gravação revalida
curso, subturmas e docentes. **Encaixe na modalidade de horário**
(`programacao_upload::encaixe()`): a prévia marca cada evento do arquivo como **na
modalidade** (nome, início e término iguais aos de um tempo da modalidade de horário
da agenda; nome sem diferença de maiúsculas) ou **avulso** (vai para “Fora da
modalidade” na matriz), com a correção sugerida (o tempo de mesmo nome, senão o de
início mais próximo) em `mapa.eventos`. A opção **Exigir que todos os eventos
estejam na modalidade de horário da agenda** (`mapeamentos.exigirmodalidade`,
desmarcada por padrão) transforma cada avulso em erro com o pedido de correção e
bloqueia a importação. **Relação de agendas e unidades no upload**
(`servicos/programacao_upload.php` + `gestao/programacao/RelacaoUploadProgramacao.svelte`):
a prévia da programação devolve `mapa` (cada agenda e cada unidade citadas no
arquivo, a resolução e o catálogo de agendas com as unidades **herdadas** — agenda
→ curso acadêmico → vínculo do curso → currículo → unidades) e a tela mostra um
seletor por agenda e, dentro dela, um por unidade, só com as herdadas pela agenda
escolhida. O texto do arquivo resolve sozinho quando corresponde a **um** cadastro
só (Título, sigla, “Título (sigla)” ou `Título#id`; sem diferença de maiúsculas);
o resto fica pendente. As escolhas vão em `mapeamentos`
(`{agendas: {token: id}, unidades: {agenda: {token: id}}}`) na `previa` e na
`importar`, e o servidor revalida: linha com agenda ou unidade sem relação, ou com
unidade não herdada, é erro — **a importação só grava sem dúvida**, e o botão
Importar fica desabilitado com pendência. Quando o evento traz `unidades` (nomes),
elas valem e os `unidadeids` do arquivo são só referência; sem nomes, os ids
precisam ser herdados pela agenda. A prévia também acusa a coluna `dias` sem
`data` (inclusive a linha inteira aninhada em `{"dias": [...]}`). Por isso o **arquivo do Upload em massa** (o “Baixar
arquivo de exemplo”, `csv::modalidade('programacao')`) é a **programação atual**
de cada agenda, no formato completo da exportação — o mesmo arquivo do Exportar
CSV: editar e reimportar mexe só no que mudou, e reimportar sem mudar mantém os
mesmos eventos. Só num site sem programação gravada sai o exemplo
(`exemplo_programacao()`): um dia com os tempos da modalidade de horário da
primeira agenda e o curso e as subturmas dela.

**Modalidade de aviso** (etapa Modalidade, em Avisos):

```csv
tipo;nome;codigo;descricao;tipocodigo;template;slots;perfis
publicacao_modalidade;Modalidade de comunicado;Modalidade_de_aviso_9001;Comunicado interno;TIFM0001;{{usuarios}} foi designado para {{ocupacoes}};"[{ ""token"": ""usuarios"", ""tipo"": ""usuarios"" }, { ""token"": ""ocupacoes"", ""tipo"": ""ocupacoes"" }]"
```

`tipocodigo` precisa ser o **código** de uma **modalidade de fluxo** já cadastrado
(`TIFM0001`): não existe entidade de tipo de aviso, então importe a modalidade de fluxo pelo atalho **Modalidade de fluxo, check-list e legenda** antes. O
`template` é a frase com tokens `{{token}}` e `slots` é um JSON em uma única
célula, na ordem dos tokens: cada slot tem `token` e `tipo` (`usuarios`,
`ocupacoes`, `unidades`, `acoes` ou `data`; não há tipo `texto` — o texto
fixo vai direto no `template`). O token `acoes` (ou
`{{ações}}`) usa a lista fixa de ações do código. O código é
`Modalidade_de_aviso_` + 4 números.

**Aviso** (etapa Aviso):

```csv
tipo;modalidadecodigo;perfis;valores
publicacao;Modalidade_de_aviso_0001;comum|docente;"{ ""usuarios"": [""docente01"", ""discente01""], ""ocupacoes"": [""Coordenação de curso"", ""Docente""] }"
```

`valores` é um JSON de **objeto token → valor**: listas de
usuários por `username` e de ocupações por nome (ou `Nome#id`) separados por `|`
ou como lista, **ações da lista fixa** (`designado`, `atuar`, `exercer`,
`compor`, `presidir`, `receber`, `concluiu`, `obteve`) e data em `dd/mm/aaaa` ou
`aaaa-mm-dd`. Cada posição das listas
é uma linha (a mesma pessoa/ocupação pode repetir) e todas precisam ter o mesmo
tamanho. Importar umo aviso renderiza o texto, grava o post e copia o
fluxo do tipo, entregando a primeira tarefa nas caixas; o código `Aviso_` é
gerado pelo sistema.

**Módulo do currículo** (etapa Módulo, em Currículo):

```csv
tipo;nome;codigo;descricao
curriculo_modulo_tipo;Optativo;;Carga horária optativa
```

**Currículo** (etapa Currículo):

```csv
tipo;nome;codigo;descricao;datainicio
curriculo;Currículo 2027.1;;Grade do primeiro semestre;01/02/2027
```

A data de início é obrigatória (`dd/mm/aaaa` ou `aaaa-mm-dd`). O código `Currículo_`
é gerado pelo sistema: a coluna serve só de referência.

**Vínculo do currículo** (etapa Vínculos):

```csv
tipo;curriculocodigo;unidadecodigo;cargahoraria;modulocodigo;periodocodigo;cursos
curriculo_vinculo;Currículo_0001;Unidade_didática_0001;80;Módulo_0001;Período_0001;Cálculo I
```

Cada linha é **uma unidade vinculada**: o currículo, a unidade, o módulo
e o período entram por código, nome ou `Nome#id`, e `cursos` (Moodle) é
opcional. Importar **acrescenta** ao currículo os vínculos que ainda não estão
lá, sem apagar os existentes; repetir a mesma unidade no mesmo currículo é
recusado (`erro_curriculo_vinculo_duplicado`).

**Pré-requisitos** (entidade `curriculo_prerequisito`, só pela API de CSV — a etapa saiu da tela):

```csv
tipo;curriculocodigo;unidadecodigo;prerequisitos
curriculo_prerequisito;Currículo_0001;Cálculo I;Cálculo 0|Álgebra
```

A linha identifica o vínculo (currículo + unidade didática) e **substitui** a
lista de pré-requisitos dele. Só valem unidades do mesmo currículo e a própria
unidade não entra.

**Avaliação do currículo** (etapa Avaliação):

```csv
tipo;nome;codigo;descricao;unidades;tiposavaliacao;quizzes
curriculo_avaliacao;Avaliação parcial 1;;Primeira verificação;Cálculo I;Parcial;
```

**Modalidade de curso acadêmico** (etapa Modalidade de curso, em Cursos e projetos):

```csv
tipo;nome;codigo;descricao
curso_tipo;Bacharelado;;Curso de graduação
```

**Curso acadêmico** (etapa Curso):

```csv
tipo;codigo;descricao;sigla;tipocodigo;datainicio;datafim
curso;Curso_9001;;ENG;Modalidade_de_curso_0001;01/02/2027;31/12/2027
```

As datas **Início em** e **Término em** são opcionais (células vazias gravam sem data) e o término não pode ser anterior ao início. A **modalidade de curso** é opcional (célula vazia grava o curso sem modalidade).
O curso não tem Nome nem Descrição: o Título (`Curso_`) é o rótulo e a sigla é
opcional (até 8 caracteres).

**Projeto pedagógico** (etapa Projeto pedagógico):

```csv
tipo;nome;codigo;descricao
projeto;Projeto de Engenharia;;PPC;PPC do curso
```

**Vínculo do curso acadêmico** (etapa Vínculo):

```csv
tipo;cursocodigo;projetocodigo;curriculocodigo;perfilcodigo;turmas;especialidades
curso_vinculo;Curso_0001;Projeto_0001;Currículo_0001;Perfil_de_egresso_0001;Turma exemplo;Enfermagem
```

As quatro referências são obrigatórias, assim como ao menos uma turma e uma
especialidade (listas separadas por `|`, com nome, `Nome#id` ou id).

Não existe entidade de **tipo de lista de presença**: o tipo da lista é um
**tipo de fluxo** da modalidade lista de presença, importado pelo atalho **Novo
tipo de fluxo, check-list e legenda** (`fluxo_tipo`).

**Lista de presença** (etapa Lista de presença):

```csv
tipo;codigo;tipocodigo;projetocodigo;responsavel;acessoirregular;docenteausente;observacoes;eventos;presencas
lista_presenca;;TLPR0001;Projeto_0001;docente01;Não;Não;;"[{ ""data"": ""2027-03-01"", ""name"": ""Aula 1"", ""starttime"": ""08:00"", ""endtime"": ""08:50"" }]";"[{ ""usuario"": ""discente01"", ""presenca"": ""A"", ""motivo"": ""Legenda_0001"" }]"
```

`tipocodigo` precisa ser o código (ou o nome) de uma **modalidade de fluxo** da
modalidade lista de presença (`TLPR0001`; o tipo é conferido pela modalidade) e
`responsavel` o `username` do **docente designado** que assina a lista.
`acessoirregular` (`Sim`/`Não`) libera os eventos fora do prazo, como no
formulário, e
`docenteausente` (`Sim`/`Não`) a lista que vai direto para a primeira tarefa do
fluxo — importada com `Sim`, nenhuma etapa de docente é criada. O `motivo` de
cada presença é o **código da legenda** marcada como motivo de ausência (célula
vazia = ausente sem motivo, como no formulário).

    **Modalidade de lista de presença** (atalho **Modalidade de lista de presença**,
    `ClipboardCheckOutline`, grupo **Cadastros**, chave `listamodalidade`; fluxo
    `lista_modalidade`, na página, com **Novo** — lista embutida e Exportar CSV — e **Upload em
    massa**): o mesmo cadastro das modalidades de diário — tabela
    `local_gestaoacademica_lista_modalidade` (passo `2026111673`, `title`
    `Modalidade_de_lista_de_presença_` + 4 números), serviço `servicos/lista_modalidades.php`
    (subclasse de `servicos/modalidades_registro.php`, a base comum com `diario_modalidades`:
    tabela, prefixo, modalidade de fluxo e erros por constante), API `lista_modalidade_*`, CSV
    `lista_modalidade` e exclusão em lote; telas `ModalidadeDiarioForm`/`ListaModalidadesDiario`
    com `diario="lista"`. **A lista escolhe a modalidade** (card 1 do `ListaPresencaForm`, no
    lugar do dropdown de modalidade de fluxo, com o fluxo herdado; a check-list herdada fica no
    topo do modal "Lista de presença"; `lista_presenca_listar` devolve `modalidades` recortadas
    pelo perfil): `listas_presenca::salvar_lista()` deriva o `tipoid` da modalidade, revalida
    perfil e arquivado (`erro_modalidade_lista_fora_do_perfil`/`_invalida`) e grava
    `_enquete.modalidadeid`/`informemodalidadeid` e o snapshot `checklist`, marcado pelo
    analista (`caixas::enquete_com_checklist()` cobre `lista_presenca`). Sem modalidade — o CSV
    da lista, com `tipocodigo` — o tipo vem do payload, sem check-list.

    **Edição das listas cadastradas** (só a gestão, `manage` — a API já recusa `id`
    sem ela): o **Editar** de `ListaPresencas` lê `lista_presenca_detalhar` e abre o
    `ListaPresencaForm` com `registro` (Título, declarações, observações, os eventos
    do snapshot — a matriz reabre nas agendas e no dia deles; `eventos_da_lista()`
    devolve `agendaid` — e a marcação, o motivo e a observação de cada discente), com
    o `AvisoEdicao`, **Cancelar** e **Salvar lista**. `salvar_lista()` com `id`
    regrava a `_enquete` (Título), a linha da lista e o snapshot de eventos e
    discentes (`gravar_snapshot()`, a mesma gravação da criação) **sem** recopiar o
    fluxo: modalidade, modalidade de fluxo, check-list, etapas, caixas, pareceres e o
    **docente designado** (dono da etapa 1) ficam como na criação, e a subturma e o
    prazo não são exigidos de quem corrige. A retificação de presença do discente é
    mantida quando a marcação dele não muda. A auditoria leva `edicao: true`.

    **Assinatura do docente**: quem assina a lista é o **docente designado** da
    unidade didática (`docencias` vigente + ocupação `Docente`), escolhido no
    formulário entre `listas_presenca::docentes_das_unidades()` (ação
    `lista_presenca_docentes`, sem capability, como o Acesso). `_lista_presenca`
    guarda `docenteid`, `docenteausente`, `acessoirregular` e `encaminhadorid`
    (quem primeiro encaminhou). O docente recebe uma etapa **nova** de ordem 1:
    ele **não altera** a marcação P/A nem os motivos — só registra o parecer
    (opcional) e encaminha em `concluir_docente()`, que delega a
    `caixas::concluir_etapa()` (a assinatura fica no parecer da etapa e na
    auditoria). Com **docente ausente** a etapa não é criada e a lista vai direto
    para a primeira tarefa da fila do tipo.

    **Acesso irregular** é para o discente da subturma do evento que **não
    conseguiu dentro do tempo limite**: libera o evento fora do prazo e fica
    gravado em `_lista_presenca.acessoirregular` (“fora do prazo”). **Presença de
    turma** é para quando quem cria a lista **não é da subturma** do evento —
    qualquer usuário com acesso ao serviço — e fica gravado em
    `_lista_presenca.presencadeturma` (“sem subturma”, passo `2026111021`). Sem
    subturma **e** fora do prazo exige as **duas** marcadas, e a lista registra as
    duas situações. Detalhe, Análise, Caixa e Relatório mostram “Acesso irregular
    (fora do prazo)” e “Presença de turma (sem subturma)”; as duas também entram
    no resumo da auditoria de `lista_presenca_salvar`. Os    **motivos de ausência** são escolhidos na criação, um por ausente, entre as
    legendas da categoria **Motivos de ausência**
    (`_lista_presenca_aluno.motivolegendaid`); o serviço valida a legenda quando
    vem preenchida, mas não a exige — a lista importada sem `motivo` também entra.

    **Relatório e impressão**: o relatório de listas, o detalhe do registro, a
    análise, a caixa e o **PDF** do `RelatoriosPainel` mostram a assinatura — o
    docente designado (ou “Docente ausente”), o parecer da etapa e a data da
    conclusão (`listas_presenca::assinatura()`, devolvida em `lista.assinatura`
    por `resultado()`/`detalhar_lista()`) —, além do **acesso irregular** e de
    quem primeiro encaminhou. O PDF troca a antiga coluna “Estudante responsável”
    por “Docente designado”.

    **Privacidade**: `docenteid` e `encaminhadorid` entram nos metadados da
    tabela `_lista_presenca`, na exportação (com o `papel` — docente ou
    encaminhador — e o `docente_ausente`) e na exclusão/anonimização do usuário
    no provider (§16). Os **discentes** saem das subturmas herdadas pelos eventos
    (`estudantes_das_subturmas()`) filtradas pelos inscritos no curso do Moodle da
    unidade; evento sem subturma cai na turma do projeto.

    **Desenho da matriz (versão `2026111794`, `Painel de Programação.png`)**: a
    Programação, a lista de presença e o diário de aprendizagem (e o diário de
    rotina, pela mesma `MatrizSelecaoEventos`) usam a **mesma UI**: a barra
    `programacao/BarraProgramacao.svelte` (Curso com ícone, Agendas em
    `MultiSelect`, os indicadores da semana — agendas, eventos e unidades — e a
    ação da tela, o Novo evento da Programação), a faixa `FaixaMatriz.svelte`
    (modalidade herdada e dia escolhido, com o Replicar da Programação), o campo
    `CampoFiltro.svelte` ("Filtrar na programação…", `filtrarLinhas()` de
    `matriz.ts`) e a `GradeSemana` (período com setas e seletor de data,
    Semana anterior/Próxima semana, dias recolhíveis com as contagens; o dia com
    evento abre aberto e abrir o dia o escolhe), com o card compacto do
    `CartaoMatriz` (`compacto`: faixa da cor da unidade, subturmas, N/M em selo
    verde; na seleção, a caixa de marcação no canto e os selos). A tabela traz as
    subturmas em selo na coluna da agenda; a coluna Intervalo do modelo saiu. O
    antigo `MatrizAgendaEvento.svelte` (legenda, campo Dia) foi removido; o texto
    abaixo sobre ele é histórico. Os totais da semana sobem por `bind:resumo`
    (`MatrizSemana`/`MatrizSelecaoEventos`). O formulário usa `.gs-prog-form`
    (`gestao/app.css`), que dá `minmax(0, 1fr)` e `min-width: 0` ao formulário e
    aos fieldsets, para nada passar da borda do card.

    **Matriz agenda × evento (componente compartilhado)**: Programação, lista de
    presença e diário de instrução usam o mesmo bloco,
    `gestao/programacao/MatrizAgendaEvento.svelte` — título com o dia e o resumo,
    modalidade de horário herdada, campo **Dia**, estados e a tabela
    (`TabelaMatriz.svelte`: linhas por agenda, colunas pelos tempos, “Fora da
    modalidade” e filtro pela contagem da linha) com o card
    `CartaoMatriz.svelte` (cor da unidade, Instrução N/M, docentes e subturmas).
    Na **Programação** ele recebe as ações (Detalhes, Novo evento, Replicar
    modalidade no dia) e o card abre o evento para edição/exclusão. Na **lista
    de presença** e no **diário** ele vem pela casca
    `programacao/MatrizSelecaoEventos.svelte`, que **substitui o antigo
    calendário + modal do dia**: lê os eventos do dia em
    `lista_presenca_eventos` (com `diario` no diário), lê
    `programacao_matriz` com `agendaids` para as cores/numeração (recorte
    opcional das linhas, vazio = todas as agendas da modalidade), mostra o card
    com checkbox e “Eventos selecionados”, e só **seleciona** eventos já
    criados — não cria, edita nem exclui. A regra de seleção é do formulário
    (`podeSelecionar`/`aoAlternar`). Na **lista de presença** e no **diário** a
    matriz é **igual à da Programação**: a semana do dia (segunda a domingo), um
    dia embaixo do outro, pela `GradeSemana` (entregue no snippet `conteudo` de
    `MatrizAgendaEvento`, sem as caixas de replicação), com o card de seleção e os
    selos de cada formulário — na lista, listas, Sem subturma, Fora do prazo,
    Outro encontro e, quando a unidade do evento ainda não tem plano, Sem plano de
    aprendizagem com o atalho **Montar plano** (`gestao.php?abrir=plano&unidadeid=N`;
    a lista não exige plano, o aviso é informativo); no diário, Sem designação
    vigente ou Sem papel de docente —, a **caixa de marcação**. O aviso e o atalho
    são **um componente só** (`programacao/AvisoSemPlano.svelte`: selo, motivo e
    **Montar plano**), usado pela lista, pelo diário de plano, pelo **diário de
    rotina** (snippet `avisoEvento` do `MatrizSelecaoEventos`, modo `selecaoDias`;
    no diário de plano ele entra no card) e pela **Programação** — card e semana,
    **abaixo** do card porque ele é um `<button>`, e o **detalhe do dia**
    (`ModalDia`, pelo id gravado do evento). Na Programação o motivo vem de
    `planomotivo` em `programacao::matriz()` (uma consulta de
    `eventos_planejados()` e outra de `unidades_com_plano()` por dia).
    do card (`CartaoMatriz`: quadrado próprio, vazio ou preenchido em
    `--sys-brand` com o `CheckOutline` branco, sobre o checkbox nativo
    transparente que mantém teclado e leitor de tela, e o card marcado com anel
    duplo), “Eventos
    selecionados” e as opções de cada formulário (na lista, Acesso irregular,
    Presença de turma e Reprogramação; no diário, ementas, conteúdos e
    metodologias). As cores e a numeração dos cards são lidas
    (`programacao_matriz`) para cada dia da semana com evento. A casca lê os
    eventos da **semana inteira** numa chamada (`lista_presenca_eventos` de
    segunda a domingo); trocar o dia dentro da semana não relê. O resumo `N evento(s) · N unidade(s) · N
    fora` sai de `textoResumo()` (`programacao/matriz.ts`) e a barra de filtros
    (`.gs-matriz-filtros`) mora em `gestao/app.css`. Não recriar outra
    tabela/card de matriz numa tela.

    **Tempo limite (por evento)**: cada evento só pode ser selecionado do **início
    dele** até o **tempo limite da agenda dele** (`início ≤ agora < início +
    tempo limite`, `listas_presenca::dentro_do_prazo()` no servidor e
    `dentroDaJanela()` na tela) — evento que **ainda não começou** também está
    fora do prazo. Não há mais 20 minutos fixos nem a janela do primeiro evento. `eventos_do_mes()` devolve `tempolimite` e
    `dentro_do_prazo` por evento, a tela confere pela mesma conta
    (`dentroDaJanela()`, selo **Fora do prazo**) e `salvar_lista()` recusa
    evento fora da janela sem **Acesso irregular**
    (`erro_lista_presenca_fora_do_prazo`). O
    snapshot `_lista_presenca.tempolimite` guarda o tempo da agenda do primeiro
    evento. `listas_presenca::TEMPO_LIMITE` (20) fica só como reserva e padrão.

    **Reprogramação**: opção no bloco da matriz. Marcada, a tela
    pede uma **unidade didática do currículo do projeto pedagógico herdado**
    (`lista_presenca_unidades_projeto` → `listas_presenca::unidades_do_projeto()`:
    currículo do projeto e dos vínculos de curso que o usam). A permissão de
    montar a lista continua sendo conferida no evento escolhido, mas a
    **presença**, a **lista de docentes designados** e o **docente escolhido**
    passam a ser da unidade escolhida: `salvar_lista()` valida a unidade
    (`erro_lista_presenca_reprogramacao_unidade`), confere o docente nela e grava
    o snapshot do evento (`_lista_presenca_evento.unidadeids`) com ela — é de lá
    que frequência, diagnóstico e histórico leem a presença. A lista grava
    `reprogramacao` e `unidadereprogramadaid` (passo `2026111019`), o Título
    automático usa a unidade escolhida e detalhe, Análise, Caixa e Relatório
    mostram “Reprogramação: Sim — <unidade>”. O CSV da lista ainda não tem a
    coluna: a importação cria a lista sem reprogramação.

    **Reprogramação no evento da programação**: a unidade escolhida aparece no
    próprio evento — “Reprogramado para <unidade>” — na matriz da Programação
    (card e modal do dia), nas matrizes da lista e do diário, no detalhe do
    diário, na Análise, na Caixa e nos relatórios de programação e de diário. A
    fonte é única, a lista que registrou
    (`listas_presenca::reprogramacoes_por_eventos()`, lida em lote por
    `programacao::dias_da_programacao()`/`matriz()`, `eventos_do_mes()`,
    `relatorios::dados_das_programacoes()` e `diarios::eventos_do_diario()`): nada
    é copiado para `_programacao_evento`, e excluir a lista retira a informação.
    O texto vem de `lib/ReprogramacaoEvento.svelte` + `lib/reprogramacao.ts`; a
    gravação da programação não envia o campo.

    **Um diário de aprendizagem por evento e um diário de rotina por dia** (versão `2026111825`): `diarios::salvar()` recusa evento cujo diário foi registrado por outra pessoa (`erro_diario_evento_com_diario`; quem registrou regrava o seu e a gestão regrava qualquer um), e `rotinas::salvar()` recusa dia que já está em outro diário de rotina do **mesmo curso acadêmico** (`erro_rotina_dia_com_diario`, com as datas; na edição o próprio não conta). As duas gravações têm trava `lock_config` (por evento / por curso) até o fim da requisição. Na tela, `eventos_do_mes()` devolve `diarioautores` e o `DiarioForm` bloqueia o evento com o selo **Já tem diário de aprendizagem**; `rotina_dados` devolve `diasocupados` por curso e o `RotinaForm` passa `diasBloqueados` à matriz (`GradeSemana` com `bloqueados`: a caixa do dia fica desabilitada e o "Marcar a semana" pula esses dias).

    **Uma lista de presença por evento** (versão `2026111824`): `salvar_lista()` recusa evento que já esteja em outra lista (`erro_lista_presenca_evento_com_lista`; na edição a própria lista não conta), com trava `lock_config` por evento mantida até o fim da requisição (`erro_lista_presenca_evento_ocupado`) para duas gravações simultâneas não passarem juntas. Vale para o formulário e para a importação CSV. Na matriz do `ListaPresencaForm` o evento com lista não é selecionável e mostra o selo **Já tem lista de presença** (`jaTemLista()`).

    **Vários eventos, um encontro**: a lista aceita eventos de **agendas
    diferentes** desde que sejam do **mesmo dia**, com o **mesmo início e
    término** e ao menos uma **unidade didática em comum**. A tela bloqueia o
    evento que não combina (`mesmoEncontro()`, selo **Outro encontro**) e
    `salvar_lista()` recusa (`erro_lista_presenca_eventos_incompativeis`). A
    unidade da lista é a comum aos eventos (o snapshot de cada evento grava ela,
    ou a da reprogramação), os discentes são os das **subturmas de todos os
    eventos** e a reprogramação aparece em **cada** evento selecionado.

    **Quem monta a lista**: por evento, `pertence && noPrazo`, com
    `pertence = souestudante || Presença de turma` e
    `noPrazo = dentro_do_prazo || Acesso irregular`. `eventos_do_mes()` devolve
    `souestudante` e `dentro_do_prazo`; `selecionavel` é a regra sem as opções
    (`souestudante && dentro_do_prazo`) e a tela aplica as duas marcações
    (`pertenceAoEvento()`/`noPrazo()`), que `salvar_lista()` repete. A
    **designação de docente não é critério** (o docente designado é quem
    **recebe** a lista): `eventos_do_mes()` só calcula `unidadesdocente` no
    diário (`diario: true`). Os selos da matriz são **Sem subturma** (pede
    Presença de turma) e **Fora do prazo** (pede Acesso irregular). Fora disso o evento aparece na matriz e não entra na lista — a tela desabilita e o serviço
    recusa em `salvar_lista()` (`erro_lista_presenca_sem_docencia` /
    `erro_lista_presenca_fora_do_prazo`); a unidade da lista é a do próprio
    evento. O dropdown **Docente designado** lista os docentes das unidades dos
    eventos, que é quem recebe a lista. O `codigo` da lista é gerado na
gravação (`Lista_de_presença_` + 4 números) e a coluna serve só de referência, como nas
demais etapas com código automático.

A lista de presença tem **Título** (input de texto no formulário e no Acesso):
nasce no formato `<sigla do projeto pedagógico>_<sigla da unidade didática (o Título quando não tem sigla)>_<data
do evento>_<título do evento>_` + 4 números crescentes começando em **0000**
(`listas_presenca::proximo_titulo($projetoid, $eventoids)`, sempre a partir do
primeiro evento escolhido em ordem cronológica e da primeira unidade didática
dele; sem projeto ou evento — tela recém-aberta —, cai em
`Lista_de_presença_` + número) e é editável no modal de confirmação; o valor vai
para `_enquete.title`, que é NOT NULL e compartilhada com a enquete, o informe e
o aviso. O código interno (`Lista_de_presença_` + 4 números) é só referência do
CSV, que não tem coluna de título — a lista importada recebe o próximo. As telas que mostram título e
código não repetem o valor (`lib/registros.ts`, `linhaSecundaria()`).
`eventos` localiza os eventos na programação (pelo dia, horário e nome) e
`presencas` marca **todos** os estudantes do projeto com `P` ou `A`. Importar a
lista copia o fluxo do tipo, **abre a etapa do docente designado** (ordem 1, como
o formulário) e grava as presenças e os motivos, como o formulário — e recusa o
que o formulário recusa (designação em vigor, prazo do tempo limite, estudante
fora do projeto). A etapa do docente fica acima da fila do tipo: a fila copiada
desce uma posição e continua intacta. Com `docenteausente = Sim`, nenhuma etapa
de docente é criada e a lista entra na primeira tarefa do fluxo.

No formulário (Novo, edição e Acesso), o card **Discentes e presença** mostra os
discentes numa **tabela do kit** (`Table`/`TableBodyRow` com `.sys-tabela`, §6):
colunas **Discente**, **Presença** (os botões P/A com `role="radio"`, sem rádio
oculto — §21) e **Motivo da ausência** (o select das legendas, só para o
ausente; o presente mostra `SEM_DATA`). O filtro por presença fica acima da
tabela. Os cards **Discentes e presença** e **Observações** só aparecem com ao
menos um evento selecionado, e os botões **Limpar** e **Encaminhar lista**
aparecem **junto do card Observações** — antes de
escolher evento o formulário não oferece encaminhar.

**Legenda** (etapa Fato observado do diário de instrução):

```csv
tipo;id;codigo;categoria;descricao;sigla;lista_presenca;diario;informe;acompanhamento_discente;acompanhamento_docente
legenda;0;Legenda_0001;Fatos observados;Fato observado do encontro;PART;Não;Sim;Não;Não;Não
```

`categoria` é obrigatória e aceita o Título (ou `Título#id`) de uma categoria
de legenda; `lista_presenca` e `diario` são **derivados** da categoria
(**Motivos de ausência** e **Fatos observados**) e as demais colunas de serviço
são **só leitura** (a gravação deriva o destino da categoria). A sigla é opcional, com até 8 caracteres, e o código
`Legenda_` é gerado pelo sistema — a coluna serve só de referência.

**Diário de instrução** (etapa Diário de instrução):

```csv
tipo;codigo;tipocodigo;curso;descricao;eventos;ementas;conteudos;metodologias;alunos
diario;;TLPR0001;Curso exemplo;Observações do encontro;"[{ ""data"": ""2027-03-01"", ""name"": ""Aula 1"", ""starttime"": ""08:00"", ""endtime"": ""08:50"" }]";Ementa de Cálculo;Cálculo I|Limites;Sala de aula invertida;"[{ ""usuario"": ""discente01"", ""observacao"": ""Participou das atividades"", ""fatos"": [""Legenda_0001""] }]"
```

`tipocodigo` é o código de uma **modalidade de fluxo** da modalidade diário; `curso`
aceita o nome completo do curso, `Nome#id` ou o id. `eventos` localiza na
programação, pelo dia, horário e nome, as aulas escolhidas no calendário (ao
menos uma; o evento precisa ser do curso). `conteudos` lista os **conteúdos
curriculares das unidades didáticas dos eventos**, por título ou `Título#id`,
separados por `|` (opcional: célula vazia grava o diário sem conteúdo). `alunos`
traz **todos** os estudantes do curso, cada um com a observação e os fatos
(códigos das legendas cadastradas como **fato observado**, que podem vir também
separados por `|`). Importar copia o fluxo do tipo, entrega a primeira tarefa e
grava os eventos, os conteúdos, os fatos e as observações, como o formulário.

**Metodologia didática** (etapa Metodologia didática):

```csv
tipo;nome;codigo;sigla;descricao;passos
metodologia;Sala de aula invertida;Metodologia_9001;SAI;Conteúdo estudado antes do encontro;"<ol><li>Enviar o material antes da aula</li><li>Discutir em sala</li></ol>"
```

O `codigo` é o `Metodologia_` + 4 números sugerido na tela e **pode ser editado** — o
valor do arquivo é o gravado; a célula vazia faz o serviço gerar o próximo. O
`passos` é o passo a passo em **HTML**: no Excel/Calc, mantenha a célula entre
aspas e as aspas internas duplicadas.

Regras comuns a todos os arquivos: a primeira coluna é `tipo` (repete o nome da
etapa) e a segunda é `id` (o registro exportado; ignorado na importação); listas
usam `|`; o separador de saída é `;` (a leitura também aceita `,`); o cabeçalho
é lido por nome, em qualquer ordem, e precisa ter exatamente as colunas da
etapa — coluna a mais ou a menos recusa o arquivo; `Nome#id` desambigua nomes
repetidos. Cada arquivo contém **uma única entidade** — linhas de outra etapa
viram erro de prévia.

### Gestão curricular

#### Unidades e currículo

- Tabelas:
  `local_gestaoacademica_unidade_curricular_tipo` (name, code, description),
  `local_gestaoacademica_unidade_curricular` (name, code, **sigla**, description, tipoid),
  `local_gestaoacademica_unidade_curricular_ementa` (name, code, description,
  unidadecurricularids), `local_gestaoacademica_conteudo_aprendizagem_tipo`
  (name, code, description) e
  `local_gestaoacademica_unidade_curricular_elemento`
  (name, code, description, ementaids, competenciaids, tipoconteudoids).
  `competenciaids`, `unidadecurricularids`, `ementaids` e `tipoconteudoids` são
  **JSON em coluna de texto**, snapshots das escolhas do multiselect, como
  quadros da especialidade.
- `classes/local/servicos/unidades.php` é a porta de escrita: valida nome
  e código obrigatórios, recusa código duplicado na tabela e grava
  `timecreated`/`timemodified`/`usermodified`. A unidade didática tem **sigla
  opcional** (até 8 caracteres, `comum::sigla()`), como os demais cadastros — o
  campo fica no corpo do formulário, ao lado do tipo, e a gravação usa
  `comum::salvar_cadastro()` com `'sigla' => true`.
- **Ocupações por unidade didática no currículo** (passos `2026111690`/`2026111691`):
  a unidade didática **não** escolhe ocupações, nem o currículo como um todo. Quem
  escolhe é **cada unidade vinculada ao currículo**, na aba **Vínculo** do
  formulário do currículo (multiseleção opcional **Ocupações**,
  `_curriculo_vinculo.ocupacaoids`, id conferido —
  `erro_curriculo_ocupacao_invalida`), que **herda** delas os **perfis por
  competências** e as **certificações** (a união das listas,
  `curriculos::herdados_das_ocupacoes()`), mostrados só leitura na aba e gravados
  como derivados em `_curriculo_vinculo.perfilids`/`certificacaoids`. A gravação é
  a mesma `curriculo_vinculos_salvar` (chave `ocupacaoids` por linha; sem a chave —
  Design, importação CSV das outras linhas — preserva). Salvar uma ocupação
  ressincroniza os vínculos que a citam e excluí-la tira a ocupação e o que ela
  dava (`curriculos::sincronizar_ocupacao()`, chamado por `estrutura`); excluir um
  perfil ou uma certificação os tira dos herdados (`curriculos::remover_perfil()`/
  `remover_certificacao()`). As certificações **de uma unidade** (Relatório
  docente) são a união das dos vínculos dela (`curriculos::certificacoes_por_unidade()`).
  O passo `2026111690` copiou as ocupações de cada unidade para os vínculos dela e
  arquivou/descartou `_unidade_curricular.ocupacaoids`/`perfilids`/`certificacaoids`;
  o `2026111691` descarta as colunas provisórias de `_curriculo` (GA-07). Não
  recriar as ocupações na unidade nem no currículo.
- **Projeto didático** (referência `Interface CADA_ Novo projeto didático.png`): a
  categoria **Projeto didático** da unidade didática não cria outro cadastro — a
  **ficha do projeto vive na própria unidade** (`_unidade_curricular.projetocampos`
  e `projetoatividades`, passo `2026111732`). Com essa categoria a etapa única abre
  a ficha em **duas etapas** (barra numerada `.gs-md-etapas` no topo da coluna de
  conteúdo, pelo `CadastroModerno`): **Caracterização** (contextualização,
  relevância do projeto e problema identificado, nesta ordem) e **Atividades** —
  uma lista **só de atividades** (o título de cada uma; **não há etapas nem
  local**) e um campo **Recursos** único, que vale para todas as atividades. As
  atividades **não** relacionam conteúdos curriculares. O antigo **Planejamento**
  em etapas (passos `2026111733`/`2026111734`) foi convertido pelo passo
  `2026111736`: as atividades das etapas entram na ordem (a etapa sem atividade
  entra pelo título), os recursos das etapas se juntam por "; " no campo único e
  o formato antigo foi arquivado em moodledata/migracao (GA-07). Os textos da
  ficha vão em JSON pelas chaves de `unidades::PROJETO_CAMPOS` (a caracterização
  e `recursos`) e as atividades em `projetoatividades` (`[{titulo}]`),
  espelhados em `UnidadesForm.svelte`;
  nenhum campo da ficha é obrigatório e o serviço só grava a ficha quando o tipo da
  unidade é **Projeto didático** — CSV e unidade de outra categoria preservam o
  gravado. A **Identificação** (período de realização, passo `2026111731`) saiu
  da ficha: as colunas `projetoinicio`/`projetofim` foram arquivadas em
  moodledata/migracao e descartadas (GA-07), e a justificativa antiga passou a ser
  a relevância do projeto. O cabeçalho passa a **Projeto didático /
  Novo projeto didático** e a coluna lateral continua com Título, tipo, sigla, cor,
  descrição e arquivado.
- **Atividade complementar**: a categoria **Atividade complementar** abre a
  **mesma ficha** do projeto didático (as duas etapas Caracterização e
  Atividades, nas mesmas colunas `projetocampos`/`projetoatividades`), com duas
  diferenças na Caracterização: **sem** Relevância e Problema identificado, e com
  o seletor **Modalidade da atividade** **antes** da Contextualização —
  `curso`, `palestra`, `oficina`, `evento`, `visita_tecnica` ou `outros`
  (`unidades::MODALIDADES_ATIVIDADE`, espelho `MODALIDADES_ATIVIDADE` no
  `UnidadesForm`; chave gravada em `projetocampos.modalidade`, vazia = não
  escolhida, outra é recusada com `erro_atividade_modalidade_invalida`). Os
  campos de cada ficha saem de `unidades::campos_da_ficha()` (`PROJETO_CAMPOS` ou
  `ATIVIDADE_CAMPOS`): a gravação guarda só as chaves da categoria e a leitura
  devolve as das duas. O cabeçalho passa a **Atividade complementar / Nova
  atividade complementar**, a modalidade entra como selo e a lista embutida se
  chama "Atividades complementares cadastradas". O Arquivo (ODT) continua só com
  o documento do projeto didático.
- **Estágio supervisionado**: a categoria **Estágio supervisionado** abre a
  mesma ficha (Caracterização e Atividades, colunas `projetocampos`/
  `projetoatividades`), com estas diferenças: na Caracterização **sem** Relevância
  e Problema identificado e com o campo **Nome da organização concedente**
  (linha de texto, `projetocampos.organizacao`) **antes** da Contextualização; em
  Atividades **sem** o campo Recursos — só a lista de atividades
  (`unidades::ESTAGIO_CAMPOS` = `organizacao` + `contextualizacao`, por
  `campos_da_ficha()`). Cabeçalho **Estágio supervisionado / Novo estágio
  supervisionado** e lista embutida "Estágios supervisionados cadastrados". Só a
  **Disciplina** fica sem ficha.
- **Códigos**: `unidade_proximo_codigo` gera `Unidade_didática_`/`Ementa_`/`Conteúdo_curricular_`
  + 4 dígitos crescentes, pelo maior sufixo já gravado (regra geral na §6).
- **Conteúdo curricular**: exige ementas e oferece o tipo entre **Conceitual**,
  **Procedimental** e **Atitudinal** (categorias fixas, criadas na primeira gravação);
  o CSV continua aceitando `tiposconteudo` por nome ou código. O **tipo de conteúdo**
  e a **natureza** — **Te** (teoria) e/ou **Pr** (prática) — são **opcionais**, na
  tela, no CSV e na gravação; id de tipo inexistente continua recusado
  (`erro_elemento_tipo_conteudo_invalido`). As duas colunas (`teoria`/`pratica`) entram
  no cadastro, no CSV e na coluna Te/Pr do documento ODT; a lista e o detalhe
  mostram Te, Pr, Te/Pr ou `SEM_DATA`. **Contextos ocupacionais no lugar de
  competências** (versão `2026111861`): o conteúdo curricular relaciona **contextos
  ocupacionais** (`_unidade_curricular_elemento.contextoids`, opcionais; id inexistente é
  `erro_elemento_contexto_invalido`) e **não** se relaciona mais com competências. As
  competências do conteúdo são as **herdadas** dos contextos
  (`unidades::competencias_dos_contextos()`/`competencias_dos_conteudos()`): é o que
  `unidade_listar`/`unidade_detalhar` devolvem em `competenciaids`/`competencias` (só
  leitura) e o que o Relatório de curso, a Matriz curricular, o Cronograma de aprendizagem,
  o Relatório discente e o Explorador contam. O formulário escolhe os contextos (filtro por
  ocupação) e mostra as competências herdadas; excluir um contexto o tira dos conteúdos
  (`unidades::remover_contexto()` em `estrutura::excluir()`). O passo `2026111861`
  preencheu `contextoids` com os contextos que tinham alguma das competências antigas e
  arquivou/descartou `competenciaids` (GA-07). O tipo de conteúdo **não** é uma etapa
  do fluxo nem tem lista própria: a etapa do conteúdo oferece as três categorias
  fixas em rádio e o cadastro do tipo nasce junto com o conteúdo.
- **Excluir com ementas e conteúdos** (lista de unidades cadastradas, só `manage`):
  ao lado do Excluir de cada unidade, apaga a unidade com as **ementas que são só
  dela** e os **conteúdos curriculares cujas ementas saem todas**; a ementa que
  também cita outra unidade e o conteúdo que também está numa ementa mantida ficam,
  só perdendo a ligação. O diálogo de confirmação (§8) mostra as contagens (a tela
  aplica a mesma regra sobre `unidade_listar`). Ação `unidade_excluir_cascata`
  (`manage`) → `unidades::excluir_com_conteudo()`: cada registro passa pelo
  `excluir()` da etapa (currículo, gestão de conteúdo e itens avaliativos), numa
  transação só, com **uma** linha de auditoria (entidade `unidade`, as contagens em
  `dados`).
- **Etapa única do fluxo**: **Unidade didática**. A **Ementa** e o **Conteúdo
  curricular** saíram da UI do assistente (não são mais etapas nem têm step):
  continuam como entidades do currículo, editadas no **Design** e importadas
  pelo **Arquivo** (ODT) e pelo CSV, e as tabelas delas seguem no schema. O tipo
  da unidade (Disciplina, Estágio supervisionado, Atividade complementar e
  Projeto didático) é campo da etapa, não etapa. Com uma etapa só o seletor de
  etapas não aparece (o shell o esconde quando há menos de duas), sem barra
  Voltar/Próximo — o padrão dos fluxos de etapa única (§13).
  A **lista embutida no fim do formulário Novo** mostra as unidades da etapa, com
  **ID**, **Título**, **Sigla** e o **Tipo**, além de Exportar CSV, exclusão em
  lote, Editar, Detalhes e Excluir. As listas de ementa e de conteúdo curricular
  ficam nos atalhos/CSV próprios (e no Design), não neste fluxo.
- **Cascata**: excluir uma unidade didática a remove do JSON das ementas; e
  excluir uma ementa a remove do JSON dos conteúdos curriculares.O tipo de unidade em uso é recusado; as categorias de conteúdo não têm exclusão na tela.
  A lista da etapa **Conteúdo de aprendizagem** marca cada linha com uma caixa de seleção
  e tem **Excluir selecionados** (só com `manage`): abre o `DialogoConfirmacao` do §8
  e chama a ação `unidade_excluir_elementos` com os `ids` marcados, em uma transação,
  com **uma** linha de auditoria (entidade `elemento`, itemid 0) e a mesma limpeza das
  relações do classificador. O botão **Excluir todos os conteúdos curriculares** saiu
  da tela; a ação ainda aceita `ids` vazio (todos), sem uso na interface.
- Os fluxos são da seção **Gestão** (`gestao.php`), liberados por
  `local/gestaoacademica:view`/`:manage`. A página tem quatro
  atalhos, cada um com o seu fluxo no mesmo drawer (§12): **Nova unidade
  curricular** (etapa única: Unidade com o tipo escolhido entre as quatro
  categorias fixas (Disciplina, Estágio supervisionado, Atividade complementar e
  Projeto didático) e **sigla opcional**; sem a Ementa e o Conteúdo curricular no
  assistente),
  **Currículo** (Módulo, Período, Currículo e Modalidade de avaliação sem
  Nome/Descrição, Vínculos — com as **avaliações de cada unidade didática** — e
  Pré-requisitos) e os quatro atalhos de
  **cursos e projetos pedagógicos** (Modalidade de curso, Curso, Novo
  projeto pedagógico de curso e Vínculo de curso, cada um com a etapa única
  do seu cadastro). A unidade **não tem campo de Nome/Título no corpo do formulário**: ela é
  identificada pelo **Título** (código `Unidade_didática_`, no modal de confirmação) e pelo
  tipo, e a etapa **não tem Descrição** — as demais etapas do
  currículo mantêm Nome e Descrição. A etapa **Vínculo do curso** combina dropdowns únicos (curso, projeto,
  currículo e perfil por competências) com multiselects (turmas e especialidades). Não
  existe mais atalho de projeto pedagógico: o projeto é criado dentro da etapa
  **Projeto pedagógico** do fluxo de cursos. Os dois últimos atalhos —
  **Livro de notas** e **Gestão de conteúdo** — não são assistentes: a
  avaliação abre uma tela única de notas e a gestão de conteúdo abre a tela de
  importação/visualização do ODT, ambos no drawer padrão do canto esquerdo
  (§12). **Cadastrados** e os detalhes são
  somente leitura; o detalhe da
  ementa lista os conteúdos curriculares que a utilizam e abre cada um no mesmo
  detalhe.

#### Arquivo da unidade didática (importação do ODT)

A seção **Arquivo** do drawer é o último item do fluxo de **Nova unidade
curricular**, depois de **Design** (a ordem é Novo, Upload em
massa, Design e Arquivo), só nesse fluxo. Ela importa o documento padrão da unidade didática
(`.odt`, também `.fodt`) e **não** tem etapas: os steps e a barra Voltar/Próximo
ficam escondidos, como no Design, e o título do drawer é
`Arquivo: unidade didática`.

- **Documento** (padrão `unidadeDidatica.odt`): seção *A. Identificação* (nome
  da unidade e as ementas, cada uma em um parágrafo numerado) e um bloco
  *B. Desdobramento da(s) ementa(s)* por ementa, com o título da ementa e a
  tabela `CONTEÚDOS CURRICULARES | Abordagem | Tipo | Contexto ocupacional`.
  O cabeçalho é lido por nome (as colunas podem vir em qualquer posição):
  **Abordagem** traz **Te** (teoria), **Pr** (prática) ou as duas ("Te - Pr");
  **Tipo** traz a categoria pela letra — **C** (Conceitual), **P**
  (Procedimental) ou **A** (Atitudinal); **Contexto ocupacional** traz o **id** ou o
  Título (`Contexto_ocupacional_0001`) do contexto, relacionado na prévia quando não é
  encontrado (`mapeamentos.contexto`). A coluna antiga **ID da competência** é ignorada
  com o aviso `arquivo_aviso_coluna_competencia`. O nome da categoria e os códigos
  `Tipo_de_conteúdo_0001` de documentos antigos continuam aceitos. O texto dos
  conteúdos e das ementas vive em listas aninhadas (`text:list`), então o parser
  lê os `text:p` da célula e ignora a numeração, que vem do estilo; células
  mescladas entram como vazias.
- **Tipo de unidade**: o documento padrão **não** traz o tipo. A unidade já
  cadastrada mantém o tipo dela e a unidade nova entra como **Disciplina** (a
  primeira de `unidades::TIPOS_UNIDADE`), com o aviso
  `arquivo_aviso_tipo_uc_padrao` na prévia; a linha de código/tipo de unidade de
  documentos antigos continua sendo lida.
- **Referências**: a competência do documento é o `id` numérico (ou o código
  `Competência_0001` dos documentos antigos); o tipo de unidade e o tipo de
  conteúdo também vêm por código. Quando a referência não existe no cadastro, a
  prévia oferece a seleção do cadastro correspondente — **tipo de unidade**,
  **unidade didática**, **ementa**, **tipo de conteúdo** e **competência**. A
  competência, o tipo de unidade e o tipo de conteúdo não identificados
  **bloqueiam** até a escolha; unidade e ementa não identificadas podem ser
  criadas pelo documento. A escolha da unidade também resolve o tipo dela, e a
  ementa só pode ser relacionada com uma unidade da mesma unidade didática. A
  **coluna Abordagem é obrigatória** e cada conteúdo precisa de ao menos uma
  marcação (`arquivo_erro_tabela_sem_te_pr` / `arquivo_erro_conteudo_sem_te_pr`);
  os dois casos bloqueiam. Os avisos (ementa que só aparece no bloco B, ementa sem
  conteúdo, conteúdo repetido, bloco sem título e tipo de unidade padrão) não
  bloqueiam.
- **Reaproveitamento**: unidade (mesmo nome e tipo), ementa (mesmo nome na
  unidade) e conteúdo (mesmo nome na ementa) já cadastrados são reaproveitados —
  reimportar o mesmo documento não duplica nada. O que é criado mantém a ordem
  do currículo: unidade → ementas → conteúdos, com os códigos automáticos
  (Unidade_didática_/Ementa_/Conteúdo_curricular_).
- **Relação de referências (`mapeamentos`)**: a tela envia as escolhas da prévia
  em `mapeamentos`, com `unidades` (índice do plano → id), `ementas` (índice do
  plano → índice da ementa → id), `tipounidade`, `tipoconteudo` e `competencia`
  (referência lida do documento → id). O servidor **reparseia** o rascunho e
  revalida cada id na tabela correspondente; a ementa precisa pertencer à
  unidade escolhida e a unidade escolhida define o tipo quando o documento não o
  traz. O mapa não autoriza gravar referência inexistente: seleção inválida vira
  `arquivo_erro_selecao_invalida` e bloqueia.
- **Competências opcionais** no conteúdo curricular, como no documento.
- **Serviço**: `classes/local/servicos/unidade_arquivo.php` — `ler()` (parser
  puro, sem Moodle), `resolver()` (códigos → ids + pendências) e `importar()` /
  `importar_rascunho()` (transação delegada pela porta de escrita de
  `unidades`).
- **Prévia × gravação**: `ajax/arquivo.php` recebe o documento em
  `multipart/form-data` (`sesskey` + `arquivo`, até 10 MB), valida a extensão,
  guarda o arquivo no **rascunho do usuário** e devolve
  `{draftitemid, planos, pendencias, bloqueado, estrutural}` — **nada** é gravado
  nem auditado ali. `estrutural` separa o erro do próprio documento (Te/Pr,
  unidade sem nome, documento sem ementa), que não se resolve por seleção, do
  erro de referência não identificada, que a prévia relaciona com um cadastro.
  A gravação é a ação `unidade_arquivo_importar` (capability `manage`) em
  `ajax/api.php`: lê o rascunho, **reparseia** o arquivo, revalida os
  `mapeamentos`, grava em uma transação, **audita uma linha** (ação
  `unidade_arquivo_importar`, entidade `unidade`, a mesma da gravação manual,
  para o histórico da unidade mostrar a importação) e apaga o rascunho. A tela
  confirma pelo `DialogoConfirmacao` antes de chamar a API.
- **Limites de leitura (GA-10)**: ODT/FODT passam por limites antes e durante o
  parser: ZIP até **10 MB**, no máximo **5.000 entradas**, uma única entrada
  `content.xml`, tamanho descompactado até **8 MB** verificado pelos metadados e
  pela contagem real do stream, e razão de descompressão máxima **200:1**.
  FODT também não passa de 8 MB. Cada limite tem o seu erro: tamanho acima de
  8 MB é `arquivo_erro_grande`, razão acima de 200:1 é `arquivo_erro_compressao`
  e ZIP sem um `content.xml` único (ou com entradas demais) é
  `arquivo_erro_estrutura` — não juntar os três, porque a mensagem de estrutura
  fala de tabelas e linhas e confundia quem enviou um documento grande demais. O XML é lido em duas passagens com `XMLReader`
  (`LIBXML_NONET`, sem DTD nem substituição de entidades): a primeira impõe
  limites de **10 s**, profundidade 64, nós, atributos, texto, tabelas, linhas e
  células; a segunda expande uma tabela de cada vez para reaproveitar a lógica
  de extração. Um lock Moodle impede análises simultâneas no plugin. A extensão
  é validada dentro de `ler()`, inclusive quando o arquivo vem do rascunho.
- **Documento do projeto didático**: o mesmo Arquivo distingue os dois padrões
  pelos campos. Com a tabela de identificação (seção A) e os blocos de ementa
  (seção B) o documento é **disciplina** (plano de unidade com ementas e
  conteúdos). Sem eles, com *PROJETO DIDÁTICO* ou *CARACTERIZAÇÃO* +
  *ATIVIDADES*, é **projeto didático** (`extrair_projeto()`): Contextualização,
  Relevância da atividade/do projeto e Problema identificado vão para
  `projetocampos` (`unidades::PROJETO_CAMPOS`); a tabela da seção *ATIVIDADES*
  (uma atividade por linha — cada parágrafo da célula conta como uma — ou, sem
  tabela, os parágrafos da seção) vai para `projetoatividades`; e os itens da
  seção *RECURSOS* entram juntos por "; " em `projetocampos.recursos`, sem
  repetir (o ";"/"." do fim de cada item sai). O layout anterior, *PLANEJAMENTO*
  com a tabela Etapa × Atividades × Recursos, continua lido do mesmo jeito (o
  título da etapa sai). O documento não traz o nome do projeto: o Título vem do
  nome do arquivo (`projeto_didatico_horta_escolar.odt` → "Projeto didático
  Horta escolar"). A prévia mostra o selo **Projeto didático** e o aviso
  `arquivo_aviso_projeto_didatico`; ficha vazia é `arquivo_erro_projeto_vazio`.
  Relacionado a um projeto já cadastrado (`fichaatualizavel`, aviso
  `arquivo_aviso_projeto_atualiza`), a importação **substitui a ficha** dele por
  `unidades::salvar_ficha_projeto()` — Título, tipo e demais campos ficam; a
  unidade de outra categoria não recebe a ficha
  (`arquivo_aviso_projeto_outra_categoria`).
- **Tela**: `frontend/src/curricular/ArquivoUnidades.svelte`, com input
  de arquivo no padrão do import (`.sys-campo`, como o CSV — não é anexo, então
  não usa `SeletorAnexo`), botão **Analisar arquivo**, cartões de prévia por
  unidade/ementa/conteúdo (tipo e competência resolvidos, selo de
  novo/já cadastrado) e **Importar unidade didática** desabilitado enquanto
  houver pendência estrutural ou referência ainda sem seleção. Os cartões e a
  tabela de conteúdos trazem os `select`s de **unidade**, **ementa**, **tipo de
  unidade**, **tipo de conteúdo** e **competência** (`unidade_listar` e
  `competencia_listar`), com os cadastros da unidade e da ementa escolhidas; o
  erro de referência já resolvido sai da lista. O botão **Baixar arquivo de exemplo** baixa
  `files/unidade_didatica_exemplo.odt` pelo próprio endpoint
  (`ajax/arquivo.php?exemplo=1`, `sesskey` e `send_file()`); o download é só
  leitura e não grava nem audita nada.

#### Currículo

- Tabelas: `local_gestaoacademica_curriculo_modulo_tipo` (Módulo_),
  `local_gestaoacademica_curriculo_periodo_tipo` (Período_),
  `local_gestaoacademica_curriculo` (Currículo_, com `datainicio` obrigatória),
  `local_gestaoacademica_curriculo_vinculo` (currículo + unidade didática +
  carga horária + módulo + período + `courseids` e `prerequisitoids` em JSON),
  `local_gestaoacademica_curriculo_avaliacao_tipo` (Modalidade_de_avaliação_) e
  `local_gestaoacademica_curriculo_avaliacao` (Avaliação_, com
  `ementaids`, `unidadecurricularids`, `avaliacaotipoids` e `quizids` em JSON).
- `classes/local/servicos/curriculos.php` é a porta de escrita: gera os códigos
  Módulo_/Período_/Currículo_/Modalidade_de_avaliação_/Avaliação_ + 4 dígitos, recusa código duplicado, valida as
  referências e grava `timecreated`/`timemodified`/`usermodified`. O código
  **nunca** vem do cliente e **não avança na edição**: o gravado é preservado (§6).
- O currículo exige **data de início** (`datainicio`, obrigatória na etapa
  Currículo) e a lista de Cadastrados mostra essa coluna, ordenada da data
  mais recente para a mais antiga (registros antigos sem data ficam no fim).
- **Listas**: as tabelas mostram **ID**, **Título** e as relações — no currículo,
  a data de início; na avaliação, modalidades de avaliação, unidades didáticas,
  ementas e quizzes (a lista, o detalhe e o relatório de curso refletem todos os
  campos do formulário); no vínculo
  e nos pré-requisitos, currículo, unidade didática e as escolhas. Todas as
  etapas de currículo e de cursos têm a **lista embutida no fim do formulário
  Novo** (**Módulo**, **Período**, **Currículo**, **Vínculos** — com as avaliações
  de cada unidade didática —, **Pré-requisitos**, **Curso**,
  **Modalidade de curso**, **Projeto pedagógico** e **Vínculo do curso**); módulo, período,
  currículo, modalidade de avaliação,
  modalidade de curso e curso não pedem Nome nem Descrição (o Título é o rótulo, o
  currículo mantém a data de início e curso e avaliação têm sigla).
- **Vínculos**: são montados **no formulário do currículo** (a etapa Vínculos e o
  atalho Vínculo de currículo saíram): o currículo em criação é o dono das linhas e,
  na edição, o formulário carrega os vínculos do registro; a gravação é
  `curriculo_vinculos_salvar` logo depois de `curriculo_salvar`. A tela envia a lista
  completa do currículo e o serviço reconcilia por id (atualiza as mantidas, cria as novas e exclui as removidas) — é
  o que permite editar e **acrescentar mais unidades didáticas**. Cada linha
  exige unidade didática, carga horária somente com números, módulo e
  período; os cursos do Moodle são opcionais e a mesma unidade não pode
  aparecer duas vezes no currículo.
- **Tela do currículo no padrão do cronograma de aprendizagem**: o formulário do
  currículo (`CurriculosForm.svelte`, entidades `curriculo` e `vinculo`) usa o
  mesmo mestre-detalhe do **Cronograma de aprendizagem** — à esquerda o cartão do
  currículo (data de início, descrição, arquivado e a barra "Vínculos
  completos") e a lista das unidades vinculadas (filtro por tipo, ícone do
  tipo, módulo · período · carga e a marca de completo/pendente); à direita a
  trilha "Currículo › Unidade Didática", o cabeçalho da unidade escolhida e as
  abas **Vínculo** (unidade, carga, campo, módulo, período e cursos),
  **Avaliações** e **Ementas** (quais já têm avaliação, e sob cada ementa — um
  `details` aberto — os **conteúdos curriculares** dela numerados "N.M", com
  Te/Pr, tipo de conteúdo, competências, descrição e a marca de arquivado; os
  conteúdos vêm de `unidade_listar`, lido uma vez, sem bloquear a tela), mais
  três indicadores em anel.
- **Nível de complexidade = posição no currículo** (regra do plugin): o nível
  de complexidade **entre unidades didáticas**, **entre as ementas** de uma
  unidade e **entre os conteúdos curriculares** de uma ementa é a **posição**
  deles definida no currículo (abaixo, Ordem do currículo): a 1ª posição é o
  nível 1, a 2ª o nível 2, e assim por diante, contando dentro de cada lista
  (unidades no currículo; ementas na unidade; conteúdos na ementa). Não há
  cadastro nem campo de nível: reposicionar **é** mudar o nível, e a mesma
  unidade pode ter nível diferente em outro currículo. Quem precisar do nível
  lê a posição — `_curriculo_vinculo.sortorder` (unidade) e a ordem de
  `_curriculo_vinculo.ordemementas` (ementas e conteúdos); item que não está
  na ordem gravada vem depois, por Título. O formulário do currículo mostra o
  selo **Nível N** em cada unidade, ementa e conteúdo. O antigo cadastro
  "Nível de complexidade" saiu (abaixo): não recriar campo ou tabela de nível.
- **Ordem do currículo**: no formulário do currículo as **unidades didáticas**
  (lista da esquerda), as **ementas** de cada unidade e os **conteúdos
  curriculares** de cada ementa (aba Ementas) são reposicionáveis por arraste
  (alça) e por **Subir/Descer** (teclado, foco acompanhando o item e anúncio em
  `role="status"`; com o filtro por tipo ativo as unidades não se movem). A
  ordem é **do currículo**, não do cadastro (a ligação ementa → unidade é
  global): `_curriculo_vinculo.sortorder` (posição da unidade) e
  `_curriculo_vinculo.ordemementas` (JSON `[{ementaid, conteudoids}]`, passo
  `2026111681`; os vínculos antigos ficaram na ordem do `id`). A tela envia
  `sortorder` e a ordem visível completa em `curriculo_vinculos_salvar`;
  `curriculos::normalizar_ordem_ementas()` descarta, sem erro, ementa que não é
  da unidade e conteúdo que não é da ementa. Sem as chaves (Design, CSV) a ordem
  gravada é preservada e a linha nova entra na posição do envio. A listagem
  (`curriculo_listar`) sai por `sortorder`, e o **Cronograma de aprendizagem** e o
  **Relatório discente** seguem a mesma ordem (`historico_discente::
  unidades_do_curriculo()` por `sortorder`; ementas e conteúdos por
  `ordenar_pelos_ids()`; o que não foi ordenado vem depois, por título). O CSV
  do vínculo do currículo não tem coluna de ordem. A validação abre a unidade e a aba do erro. O CSS `gs-pa-*` saiu do
  componente do plano e mora em `gestao/app.css`, compartilhado pelas duas
  telas — não recopiar nas telas.
- **Pré-requisitos no formulário do currículo** (passo `2026111689`): na aba
  **Vínculo** de cada unidade vinculada, o multiselect **Pré-requisitos
  (opcional)** escolhe as outras unidades **deste currículo** que ela exige — só
  aparece com ao menos duas unidades vinculadas, e as opções tiram a própria e as
  que já a exigem (sem ciclo). A gravação é a mesma `curriculo_vinculos_salvar`
  (chave `prerequisitoids` por linha, ids de unidade didática): o serviço recusa
  unidade fora do envio (`erro_curriculo_prerequisito_invalido`) e ciclo
  (`erro_curriculo_prerequisito_ciclo`), e sem a chave (Design, CSV) preserva o
  gravado. A unidade didática **não** tem pré-requisito próprio (a coluna
  provisória `_unidade_curricular.prerequisitoids` foi arquivada e descartada).
- **Sem tela própria de pré-requisitos**: a antiga etapa **Pré-requisitos** do
  fluxo do currículo (atalho, formulário, lista e o caso `prerequisito` da
  exclusão em lote) saiu. Os pré-requisitos ficam só na aba **Vínculo** de cada
  unidade do formulário do currículo (acima). Continuam no servidor
  `curriculo_prerequisitos_salvar` (usada pelo Design do currículo) e a entidade
  de CSV `curriculo_prerequisito` (sem botão nas telas). Não recriar a etapa.
- **Avaliação da aprendizagem**: deixou de ser um cadastro independente e agora
  vive na unidade didática vinculada ao currículo (etapa **Vínculos** do
  formulário do currículo): cada linha tem a lista de avaliações, com **uma
  modalidade de avaliação**, **sigla** opcional, **ementas** da unidade e
  **um quiz** dos cursos do Moodle do vínculo (seleção única no formulário; o
  servidor segue com a lista `quizids`). A gravação reconcilia as linhas
  (`curriculo_vinculos_salvar`, `_curriculo_avaliacao.vinculoid`) e a avaliação
  excluída leva as notas do Livro de notas e as relações da gestão de conteúdo.
- **Avaliações pelo formato de curso Moderno**: o modal de avaliações do plano de
  unidade didática (format_modern) lê `curriculos::avaliacoes_do_curso_moodle()`
  (vínculos cujo `courseids` tem o curso, com ementas da unidade, quizzes dos
  cursos do vínculo, modalidades ativas e o total de notas de cada avaliação) e
  grava por `curriculos::salvar_avaliacoes_de_vinculo()` — a lista completa de um
  vínculo, com a mesma `normalizar_avaliacoes()`/`salvar_avaliacoes_do_vinculo()`
  de `salvar_vinculos()` (avaliação removida leva as notas) e a auditoria
  `curriculo_avaliacoes_salvar` na mesma transação. A permissão é decidida pelo
  formato (plano "Em edição" + `moodle/course:update` no curso). Mudar a regra das
  avaliações muda as duas portas.
- **Exclusões em cascata**: excluir o currículo apaga os vínculos; excluir um
  módulo/período em uso ou uma modalidade de avaliação usada por avaliação é
  recusado; e `unidades::excluir()` chama `curriculos::remover_unidade()`, que
  apaga os vínculos e retira o id dos JSON de pré-requisitos e avaliações.
- A edição de vínculos e pré-requisitos é feita na própria etapa do drawer
  (seleciona o currículo e, no caso dos pré-requisitos, a unidade didática,
  recarregando o que já está gravado), não em URL própria.

#### Nível de complexidade (removido)

O **Nível de complexidade** saiu do plugin (versão `2026111682`): o atalho do
grupo **Curricular**, as telas (`NivelComplexidadeForm`,
`ListaNiveisComplexidade`, `ListaOrdenavelNiveis`), o serviço
`niveis_complexidade`, as ações `nivel_complexidade_*`, a entidade de CSV, as
cascatas em `cursos::excluir()`/`unidades::excluir()`, a chave
`nivel_complexidade` da matriz de Autorizações (tirada também das linhas
gravadas) e a tabela `local_gestaoacademica_nivel_complexidade`, arquivada em
`moodledata/local_gestaoacademica/migracao/` antes do descarte (GA-07). As
linhas antigas da trilha de auditoria com essa entidade ficam como estão (§10).
O nível de complexidade passou a ser a **posição** das unidades, ementas e
conteúdos definida no próprio currículo (Nível de complexidade = posição no
currículo, acima). Não recriar.

#### Projeto pedagógico

- Tabela: `local_gestaoacademica_projeto_pedagogico` (name, code Projeto_ +
  4 dígitos, sigla opcional, description, `curriculoid`, `perfilid`,
  `frequencia` e `regranota`). O projeto guarda a identificação, a regra de
  frequência, a regra da nota da unidade, o **currículo** e o **perfil por
  competências** que o vínculo do curso herda. A antiga relação de certificações
  por unidade didática saiu do cadastro (a coluna foi arquivada e descartada pelo
  passo `2026111502`): as certificações da ocupação e da designação seguem nos
  cadastros delas. Na importação o projeto nasce com `curriculoid = 0` e o
  currículo é escolhido na edição.
- `classes/local/servicos/projetos.php` é a porta de escrita: gera o Projeto_ e
  preserva o código na edição. A etapa **Projeto pedagógico** cria o projeto; a
  lista embutida no fim do Novo edita e exclui. Os projetos cadastrados alimentam a
  seleção única **Projeto pedagógico** da etapa **Vínculo do curso**.
- **Currículo e perfil por competências**: o formulário do projeto tem os dois
  dropdowns (`curriculoid`/`perfilid`). O curso não os escolhe mais:
  `cursos::salvar_vinculo()` ignora o payload e grava os valores do projeto
  selecionado, e o formulário do curso os mostra somente leitura.
- O detalhe do projeto mostra título, sigla e datas; os cursos que
  usam o projeto aparecem na lista de **Vínculo do curso** (no fim do formulário
  Novo), que lê
  `local_gestaoacademica_curso_vinculo` por `projetoid`.
- A etapa **Projeto pedagógico** **não pede Nome nem Descrição**: o Título
  (`Projeto_`) identifica o registro e a **Sigla** é opcional (até 8 caracteres).
  `salvar_projeto()` grava o código como nome no cadastro novo e preserva
  nome, descrição e sigla na edição; o CSV da etapa leva a coluna `sigla`.
- **Regra para nota da unidade didática** (`regranota`, JSON `[{tipoid, peso}]`,
  vazio = sem regra): o projeto escolhe as **modalidades de avaliação** e os
  **pesos** que geram a nota da unidade didática. A nota é a **média ponderada**
  das médias das avaliações de cada modalidade (só modalidades com nota entram;
  sem nota em nenhuma, a nota gerada é nula). O serviço valida modalidade
  existente, sem repetição e peso maior que zero (até duas casas) e limpa a
  modalidade das regras quando ela é excluída
  (`projetos::remover_tipo_regranota()` em `curriculos::excluir()`). O livro de
  notas lê a regra do projeto (`projetos::regra()`), mostra a coluna **Nota da
  unidade** somente leitura e grava a nota gerada em `avaliacaoid = 0` ao salvar
  (`avaliacao_aprendizagem::calcular_nota_unidade()` /
  `gerar_nota_unidade()`). O CSV do projeto leva a coluna `regranota` com o
  código da modalidade e o peso.
- **Regra de frequência em instruções** (`frequencia`, 0 = sem regra): percentual
  de referência das unidades didáticas do projeto, no campo numérico da etapa
  (só inteiro de 0 a 100, validado no serviço e na prévia do CSV) e na coluna
  `frequencia` do CSV. Com ela, `dashboard::alertas_frequencia()` calcula, pela
  lista de presença, a presença de cada discente em cada unidade didática e
  devolve o alerta quando o percentual fica até **5 pontos acima da referência**
  (referência 75 → 80% entra, 81% sai). O alerta é recalculado a cada carga do
  card **Alertas** da Caixa (§11), que por isso o mantém atualizado e só o
  remove quando a presença passa da margem.
- **Cascata**: excluir o projeto (`projetos::excluir()`) apaga os vínculos que o
  usam; excluir um currículo (`curriculos::excluir()`), um perfil
  (`competencias::excluir()`), uma turma (`gestor::excluir()`) ou uma
  especialidade (`especialidades::excluir()`) retira o id das colunas JSON do
  vínculo.

#### Curso acadêmico

- Tabelas: `local_gestaoacademica_curso_tipo` (Modalidade_de_curso_),
  `local_gestaoacademica_curso` (Curso_, com `tipoid`) e
  `local_gestaoacademica_curso_vinculo` (`cursoid`, `projetoid`, `curriculoid`
  e `perfilid` únicos; `turmaids` e `especialidadeids` em JSON).
- `classes/local/servicos/cursos.php` é a porta de escrita: gera Modalidade_de_curso_/Curso_ + 4
  dígitos, preserva o código na edição, grava o vínculo (`salvar_vinculo()`) e o
  remove (`excluir_vinculo()`). A etapa **Curso acadêmico** permite escolher o
  **tipo de curso** (`tipoid`, opcional: 0 = sem tipo) e tem **Início em** e
  **Término em** opcionais (`datainicio`/`datafim`, 0 = sem data; o término é
  inclusivo no fim do dia e nunca anterior ao início, `erro_curso_data_ordem`);
  a lista, o detalhe e o CSV mostram as duas datas. Excluir um tipo em uso é
  recusado (`erro_curso_tipo_em_uso`).
- Etapa **Vínculo do curso** (no próprio **formulário do curso**, novo e em
  edição, sem o dropdown de curso; opcional: sem nenhum campo preenchido o curso
  nasce sem vínculo): dois dropdowns únicos — **Curso acadêmico** e
  **Projeto pedagógico** (Projeto_) — e dois multiselects — **Turmas**
  (`local_gestaoacademica_turma`, da Gestão de serviços) e **Especialidades**
  (`local_gestaoacademica_especialidade`). O **Currículo**
  (`local_gestaoacademica_curriculo`) e o **Perfil por competências**
  (`local_gestaoacademica_perfil`, o Perfil_de_egresso_ de "Novas competências,
  perfis e funções cognitivas") vêm do projeto pedagógico selecionado e aparecem
  somente leitura; os quatro campos do vínculo são obrigatórios e a tela lista
  os vínculos gravados para consulta e exclusão.
- **Título do vínculo**: o vínculo do curso tem código próprio (`Vínculo_de_curso_`
  + 4 números), gerado pelo servidor e editável no modal de confirmação; o
  código próprio não se repete (`comum::garantir_codigo_unico`) e a lista e o
  detalhe mostram a coluna **Título**.
- **Cascatas**: excluir o curso (`cursos::excluir()`) apaga os vínculos dele; os
  demais cadastros citados em **Projeto pedagógico** apenas retiram o id das
  colunas JSON do vínculo.

#### Livro de notas

Tela única (sem etapas), com **Novo livro de notas** e **Upload em massa** na
sidebar do drawer da Gestão, aberta pelo atalho **Livro de notas**. A cascata é
**curso acadêmico → projeto pedagógico → currículo →
unidade didática** (`_curso_vinculo` e `_curriculo_vinculo`), cada nível como
escolha única e só com o que o anterior herda; um nível com uma única opção já
entra selecionado. Os **discentes** são os da turma do vínculo
(`_curso_vinculo.turmaids` → `gestor::participantes_das_turmas()`), sem exigir
um curso do Moodle na tela; as **colunas** são as avaliações da unidade
(`_curriculo_avaliacao.vinculoid`, mais as antigas `vinculoid = 0` que citam a
unidade).

- **Conteúdos de cada avaliação** (leitura, `avaliacao_aprendizagem::
  com_conteudos()`, no `avaliacoes[].conteudos` de `avaliacao_aprendizagem_livro`):
  os conteúdos curriculares das **ementas** escolhidas na avaliação (na ordem do
  currículo, `ordemementas` do vínculo, e depois por Título com o
  `core_collator`) e os que o classificador relaciona às **questões dos quizzes**
  da avaliação (quiz → `quiz_slots` → `question_references` → qualquer versão da
  questão → `_classificador_relacao` com `tiporelacao = conteudo`; questão
  aleatória fica de fora). O conteúdo das duas fontes aparece uma vez, com
  `origem` `ementa`/`quiz`/`ambos`. A tela mostra o quadro **Avaliações e
  conteúdos curriculares** na coluna da direita (cada avaliação em `details`
  aberto, com Te/Pr e o selo da origem) e "N conteúdo(s) curricular(es)" no
  cabeçalho de cada coluna da matriz.
- **Matriz**: uma linha por discente, a coluna fixa **Nota da unidade** e uma
  coluna por avaliação; cada célula é um campo de nota em
  `local_gestaoacademica_avaliacao_nota` (`unidadecurricularid`, `ementaid = 0`,
  `avaliacaoid`, `userid`, `nota`, `quizid`, `usermodified` e datas; índice
  único por unidade + ementa + avaliação + estudante). A **nota da unidade** é
  `avaliacaoid = 0`, aparece sempre (mesmo sem avaliação cadastrada) e é
  gravada junto com as demais; as avaliações são `avaliacaoid > 0`. O campo já vem com a nota gravada e, quando não há,
  com a **soma das notas finais dos quizzes** relacionados com a avaliação
  (`_curriculo_avaliacao.quizids` → `grade_grades`/`grade_items`, item `mod`
  `quiz`), que é quanto o conjunto de quizzes vale na avaliação. **Preencher com
  os quizzes** reaplica as sugestões antes de gravar; `nota` é anulável e
  aceita inteiro ou decimal, com vírgula ou ponto e até duas casas.
- **Leitura**: `avaliacao_aprendizagem_livro` devolve `alunos` (id, nome e
  e-mail), `avaliacoes` (título, sigla, modalidade e quizzes) e as matrizes
  `notas`/`sugeridas`. O serviço confere o contexto: a unidade precisa estar no
  currículo e o currículo no vínculo do curso/projeto; discente fora da turma é
  recusado.
- **Gravação**: **Salvar livro de notas** envia a matriz inteira em uma chamada
  (`avaliacao_aprendizagem_livro_salvar`, `manage`), grava em uma **transação
  única** com upsert por unidade + avaliação + discente e **uma** linha de
  auditoria (entidade `avaliacao_nota`, itemid = unidade). Campo vazio limpa a
  nota; texto inválido recusa a gravação e o livro não é alterado. A tela abre a
  confirmação do §8 antes de gravar e recarrega o livro com a resposta.
- **Telas**: `frontend/src/curricular/AvaliacaoAprendizagem.svelte` monta os
  quatro `SeletorUnico`, a tabela rolável (Flowbite `Table`/`TableBodyRow` com
  `.sys-tabela`) e os estados vazios por nível. O fluxo tem a sidebar padrão
  (**Novo livro de notas** e **Upload em massa**), sem etapas: no Novo, a lista
  **Livros de notas cadastrados** fica embutida no fim do formulário, paginada
  de 5 em 5, com **Exportar CSV** e o botão **Abrir**, que carrega o livro com
  o contexto do vínculo. O livro é a unidade didática com campos em
  `_avaliacao_nota` (não há tabela própria de livro); a lista mostra o contexto,
  os discentes, as notas e a data da última atualização.
- As ações antigas (`avaliacao_aprendizagem_notas`, `..._nota_salvar`,
  `..._campos_criar`, `..._replicar`, `..._quizzes` e a cascata com ementa/curso
  do Moodle) continuam no serviço/API para não quebrar dados e telas legadas,
  mas a tela usa o livro em matriz.
- **Privacidade**: as notas continuam em `_avaliacao_nota` (o estudante em
  `TABELAS_COM_USERID` e quem lançou em `TABELAS_COM_USUARIO_MODIFICADOR`).
- **CSV**: a etapa é a entidade `livro_notas` (`tipo;id;curso;projeto;curriculo;unidade;discente;avaliacao;nota`),
  no formato longo — uma linha por nota, com a avaliação vazia para a nota da
  unidade. O contexto entra pelo Título (ou `Título#id`) e o discente pelo
  `username`; a importação usa o mesmo `salvar_livro()` do formulário e recusa
  contexto/turma inválidos.
#### Gestão de conteúdo

- **Atalho**: **Gestão de conteúdo** (`file-lines`), no grupo **Curricular** da home
  da Gestão, no drawer padrão. Leitura com `view`; importar, relacionar e
  excluir com `manage`. A chave `livro` entra também no catálogo da matriz de
  **Autorizações**.
- **Tabelas**: `local_gestaoacademica_livro_digital` (Título `Livro_digital_`,
  nome, descrição, `htmlcontent`, arquivo e autoria),
  `local_gestaoacademica_livro_capitulo` (título, ordem e âncora `cap-N`) e
  `local_gestaoacademica_livro_capitulo_conteudo` (relação única capítulo ×
  item curricular: `tiporelacao` + `relacaoid`, aceitando conteúdo de
  `_unidade_curricular_elemento`, unidade didática, ementa e avaliação; a coluna
  `conteudoid` é preservada para as relações antigas de conteúdo),
  `local_gestaoacademica_livro_selecao` (título, trecho, offsets `inicio`/`fim`
  no texto renderizado e autoria) e
  `local_gestaoacademica_livro_selecao_relacao` (relação única seleção × item
  curricular, com a mesma `tiporelacao`/`relacaoid`).
- **Importação**: `ajax/livro.php` recebe o `.odt` em `multipart/form-data`
  (`sesskey` + `arquivo`, até 50 MB) e grava só o rascunho; a gravação é
  `livro_importar`, que converte o documento, extrai os capítulos, grava as
  tabelas na mesma transação e move o arquivo para a filearea `livro`
  (contexto de sistema, `itemid` = livro). A tela confirma com
  `DialogoConfirmacao`; a API audita em `livro_digital`.
- **Conversão**: usa LibreOffice (`soffice`/`libreoffice`) quando disponível.
  Sem ele, o fallback lê `content.xml` e também extrai as imagens
  (`draw:image` + `Pictures/*`) como `data:image/*`, para o conteúdo continuar
  visualizável com texto e imagens. O HTML do LibreOffice é purificado com
  `purify_html()`; as imagens data URI são preservadas por placeholders durante
  a purificação. Tags perigosas, scripts, handlers e links `javascript:` saem.
- **Capítulos e relações**: os títulos `h1`–`h3` viram capítulos com âncora
  injetada no HTML. A tela lista os capítulos e permite relacionar **conteúdos
  curriculares**, **unidades didáticas**, **ementas** e **avaliações** pela
  cascata curricular abaixo; a gravação é `livro_relacoes_salvar` com
  `relacoes: {conteudos, unidades, ementas, avaliacoes}`. Ids inexistentes são
  recusados (`erro_referencia_invalida`), não descartados em silêncio. Excluir
  um conteúdo, uma unidade, uma ementa ou uma avaliação remove as relações dele
  (`livro_digital::remover_*()` em `unidades::excluir()` e
  `curriculos::excluir()`, incluindo as relações das seleções de texto).
- **Cascata das relações**: a tela escolhe primeiro o **curso acadêmico** e
  mostra os **projetos pedagógicos** dos vínculos do curso
  (`_curso_vinculo.cursoid`/`projetoid`); dos currículos herdados pelos
  projetos (`_curso_vinculo.curriculoid`) saem as **unidades didáticas** de
  `_curriculo_vinculo`; das unidades selecionadas saem as **ementas**
  (`_unidade_curricular_ementa.unidadecurricularids`), das ementas os
  **conteúdos curriculares** (`_unidade_curricular_elemento.ementaids`) e das
  unidades as **avaliações** (`_curriculo_avaliacao.unidadecurricularids`).
  `livro_conteudos` devolve cada item com os ids pais (`cursoids`,
  `projetoids`, `unidadeids`, `ementaids`) e a tela filtra sem novas chamadas
  por nível; curso e projeto são **filtros**, enquanto unidade, ementa,
  conteúdo e avaliação são as **relações gravadas**. Uma unidade já
  relacionada continua visível ao trocar o projeto, para a edição não perder
  relações de mais de um currículo.
- **Seleções de texto**: na visualização, o usuário seleciona um trecho do
  HTML renderizado e o botão **Criar seleção** abre o diálogo de confirmação
  com o campo **Título da seleção** (obrigatório). O trecho vira um `<mark>`
  pelo texto selecionado e fica na lista **Seleções de texto**, com
  **Relacionar seleção** e **Excluir**. Os offsets (`inicio`/`fim`) contam os
  caracteres do `textContent` do HTML, e o destaque é reaplicado no cliente
  (`TreeWalker` sobre os nós de texto), inclusive depois de salvar ou excluir.
  A gravação usa `livro_selecao_salvar`; as relações, o mesmo contrato dos
  capítulos em `livro_selecao_relacoes_salvar`; a exclusão,
  `livro_selecao_excluir`. O trecho é limitado a 20.000 caracteres
  (`livro_digital::MAX_TEXTO`).
- **Download**: o ODT original é servido por `pluginfile.php`
  (`local_gestaoacademica`/`livro`) com `capabilities::can_view()`.
- **API**: `livro_listar`, `livro_detalhar` e `livro_conteudos` (`view`);
  `livro_importar`, `livro_salvar`, `livro_relacoes_salvar`,
  `livro_selecao_salvar`, `livro_selecao_relacoes_salvar`,
  `livro_selecao_excluir` e `livro_excluir` (`manage`). A exclusão remove
  capítulos, seleções, relações e o arquivo. A trilha das seleções usa a
  entidade `livro_selecao`. Não tem CSV.
- **Formatação do ODT**: sem LibreOffice, o fallback de `content.xml` preserva
  parágrafos, alinhamento, recuos, fontes (família, tamanho, cor, negrito,
  itálico, sublinhado), listas e numeração; a visualização não reduz o
  documento a texto puro. Com LibreOffice instalado, a conversão HTML nativa
  continua sendo usada.
- **Tela**: `frontend/src/curricular/LivroDigital.svelte`, montada pelo drawer
  da Gestão (`livroAberto`), com a lista, a importação, a visualização com a
  sidebar de capítulos e a lista de seleções de texto.
- **Privacidade**: `_livro_digital` e `_livro_selecao` entram em
  `TABELAS_COM_USERID` e em `TABELAS_COM_USUARIO_MODIFICADOR`;
  `_livro_capitulo_conteudo` e `_livro_selecao_relacao` entram em
  `TABELAS_COM_USUARIO_MODIFICADOR`, com metadados e exportações
  `privacy:export:livro_digital` e `privacy:export:livro_selecao`. A exclusão do
  usuário remove capítulos, seleções (inclusive as criadas em livro de outra
  pessoa), relações e o ODT antes de apagar a linha do livro.

### Itens avaliativos

- Tabela: `local_gestaoacademica_classificador_relacao` (`questionid`,
  `tiporelacao`, `relacaoid`, `usermodified` e as datas), com índice único por
  `questionid + tiporelacao + relacaoid`. A questão se relaciona com até **4
  funções cognitivas** (`tiporelacao = funcao`, `MAX_FUNCOES`) e com até **4
  conteúdos curriculares** (`tiporelacao = conteudo`, `MAX_CONTEUDOS`, os
  elementos da unidade didática). `salvar_relacoes($questao, $funcaoids,
  $userid, $conteudoids = null)` substitui cada lista **só no seu tipo**, na
  mesma transação; `conteudoids` nulo (cliente ou CSV sem a coluna) preserva os
  conteúdos gravados. Os leitores das funções (perfil cognitivo, TRI,
  diagnóstico) filtram `tiporelacao = funcao` — leitura nova da tabela também
  precisa filtrar. "Pendente" na lista continua sendo **sem função cognitiva**.
  Na tela, o cartão **Conteúdos curriculares** tem filtro em cascata — **Curso**
  (acadêmico) → **Unidade didática** → **Ementa** — e a busca por Título,
  unidade ou ementa; os conteúdos já marcados ficam sempre na lista.
  `classificador_funcoes` devolve, além das funções, `conteudos` (com
  `unidadeids`, `ementaids` e `cursoids`, o curso pela cadeia curso → vínculo do
  curso → currículo → unidade, sem os arquivados) e `filtrosconteudo`
  (`classificador::filtros_conteudos()`: só os cursos, unidades e ementas que têm
  conteúdo).
- `classes/local/servicos/classificador.php` é a porta de escrita e leitura:
  `categorias()`, `questoes()` (versão atual de cada entrada), `questao()`
  (enunciado/alternativas), `funcoes()`, `relacoes()` e `salvar_relacoes()`
  (até 4, ids existentes, transação delegada).
- **Cascata**: excluir uma função cognitiva (`competencias::excluir()`) chama
  `classificador::remover_relacao()` antes de apagar o registro; excluir um
  conteúdo curricular (`unidades::excluir()`, inclusive em lote) chama
  `classificador::remover_relacao_conteudo()`.
- **CSV das relações**: a questão e a relação com o banco do Moodle não são
  entidade de `csv::ENTIDADES` — o arquivo é próprio do classificador. O
  **Exportar CSV** da categoria (`classificador_exportar` → `classificador::csv()`,
  pelo `BotaoExportar` com `payload={{ categoriaid }}`) sai com as questões da
  categoria, o **enunciado** e as **alternativas** e as relações:
  `questao;pergunta;enunciado;alternativas;tipo;situacao;funcoes;conteudos`
  (enunciado e alternativas em texto puro, uma linha por questão, sem gabarito;
  as alternativas, as funções e os conteúdos curriculares vêm separados por
  `|`). A importação aceita o `CSV_CABECALHO` (5 colunas), o mesmo com a coluna
  opcional `conteudos` (`CSV_OPCIONAIS`, que é o arquivo de exemplo,
  `CSV_MODELO`) e o `CSV_EXPORTACAO`, e ignora enunciado/alternativas, que vêm
  do banco do Moodle. Os conteúdos entram pelo Título (ou `Título#id`, que
  desambigua Títulos repetidos entre unidades); sem a coluna, os conteúdos já
  relacionados ficam como estão.
- **Upload em massa das relações** (seção `upload` do grupo Itens avaliativos,
  `UploadRelacoes.svelte`): importa o **mesmo** arquivo do export, com prévia,
  erros por linha e `DialogoConfirmacao`. A questão é localizada pelo **id**
  (ou pelo nome) na categoria escolhida; funções entram pela sigla, código ou
  nome (com `Nome#id`) e conteúdos pelo Título (até 4 de cada). Cada linha substitui as listas da questão
  (`classificador::importar_csv()` → `salvar_relacoes()`), e a ação
  `classificador_importar` (`manage`) entra na trilha de auditoria.
- **Função cognitiva arquivada**: `classificador::funcoes()` devolve todas com `arquivado`. A tela
  do classificador só oferece as ativas e, das arquivadas, as que a questão já tem (com o selo
  "arquivada"); `salvar_relacoes()` recusa relacionar uma arquivada que a questão ainda não tinha
  (`erro_classificador_funcao_arquivada`) e o upload de relações resolve a sigla/nome repetido para a
  função **ativa** (`catalogo()` ordena as ativas primeiro). No **Perfil cognitivo** e no **mapa das
  funções** entram as ativas e as arquivadas que ainda têm respostas, com o selo — elas saem quando as
  questões forem reclassificadas.
- **Privacidade**: a tabela entra em `TABELAS_COM_USUARIO_MODIFICADOR`; na
  exclusão do usuário o `usermodified` é zerado e a relação (que é da questão,
  não do usuário) permanece.
- **CSV das relações**: o classificador de itens avaliativos **não** é entidade
  de `csv::ENTIDADES`: as relações têm o arquivo próprio e o upload em massa da
  seção Itens avaliativos.

### Relatórios por estudante: Perfil cognitivo (estado × traço)

**Pergunta única, por função cognitiva**: a dificuldade é **prolongada** (no
traço, estável), **momentânea** (no estado, episódica ou ligada a uma condição
da aula), **inconclusiva**, **sem dificuldade** ou faltam dados? A conta é toda
de `classes/local/servicos/perfil_cognitivo.php` (somente leitura); a tela é
`relatorios/NeuroRelatorio.svelte`.

- **Régua (TRI, Rasch)**: o `b` de cada item vem de `tri::parametros()` (o do
  questionário, com o conjunto global como reserva) e a resposta é dicotomizada
  em `tri::CORTE`. Sem `b` a função sai “dados insuficientes — sem calibração”;
  a calibração é o cartão **Calibração dos itens (TRI)** (`manage`,
  `tri_calibrar`), que relê o perfil ao final.
- **Referência da função (intraindividual)**: θ₋f, a habilidade geral do
  discente **sem os itens da própria função**, por máxima verossimilhança com
  priori fraca N(0, 2²) sobre todas as respostas do recorte (itens repetidos
  contam cada vez). Tirar a função da referência evita que a dificuldade abaixe
  a régua e se esconda. O resíduo da ocasião é a média de `x − P(θ₋f, b)` em
  p.p., com EP binomial do Rasch mais a incerteza de θ₋f.
- **Traço**: `cognitivo::modelo_estado_traco()` sobre **todas** as ocasiões, sem
  marcadores: nível τ ± banda de 95%, tendência γ (a partir de 8 ocasiões) e o
  nível no fim da série (τ + γ).
- **Estado**: o desvio de cada ocasião em relação ao traço. **Episódio** = desvio
  ≤ −`LIMIAR` **e** o número de acertos abaixo do esperado pelo **teste exato
  Poisson-binomial** (probabilidades do traço na ocasião), com **Bonferroni**
  pelo número de ocasiões — a aproximação normal, com 1–2 itens por ocasião,
  fabricava episódios num erro de item fácil. O Q de Cochran (χ², Wilson–Hilferty)
  diz se as ocasiões variam além do ruído.
- **Condições da aula (efeito momentâneo)**: fatos observados e metodologias
  didáticas do diário de instrução **e as legendas dos registros do diário de
  rotina** que alcançam o estudante (marcador `rotina:`, tipo “Registro de
  rotina”) do dia **mais próximo** dentro da janela
  (`cognitivo::JANELA_DIAS`, o dia da tentativa ou até 10 dias antes — juntar
  todos os diários da janela daria todos os marcadores a quase toda ocasião).
  O dia mais próximo é escolhido **por fonte** (`instrucao` = Diário de
  aprendizagem, `rotina` = diário de rotina, `perfil_cognitivo::contexto()`): a
  rotina, registrada quase todo dia, não esconde o plano da aula de dias antes.
  Efeito = estado médio com o marcador − sem ele (pesos 1/EP²), com
  `MIN_OCASIOES_LADO` ocasiões de cada lado e **Bonferroni** pelo número de
  marcadores comparáveis. Ocasião sem diário fica fora dos dois lados.
  **Diário de rotina** (`cognitivo::rotinas_por_dia()`, somado em
  `cognitivo::diarios_por_dia()`, a leitura única das condições — vale para o
  perfil e para o painel cognitivo): um registro alcança o estudante quando ele
  é de uma das **subturmas** do registro; sem subturma, da **turma** do registro;
  sem turma, de uma turma do **vínculo do curso** do diário. Os registros do mesmo
  diário no mesmo dia viram uma entrada (`fonte = rotina`, `rotinas` = legendas,
  `observacao` = descrições), na forma das entradas do diário de instrução
  (`fonte = instrucao`). O tipo do marcador sai de `cognitivo::tipo_marcador()`
  (`fato:`, `rotina:` ou metodologia).
- **Regra** (`perfil_cognitivo`, constantes `LIMIAR` = 10 p.p., `PERSISTENCIA`
  = 60%, `MIN_OCASIOES` = 5, `MIN_RESPOSTAS` = 15): **prolongada** = τ ≤ −LIMIAR,
  banda de τ inteira abaixo de zero e a função abaixo do esperado em ≥ 60% das
  ocasiões (“em recuperação” quando a tendência sobe de forma significativa e o
  nível no fim já está acima de −LIMIAR); **momentânea** = não é prolongada, mas
  há episódio ou condição desfavorável (efeito ≤ −LIMIAR, significativa);
  **sem dificuldade** = nenhum dos dois **e** limite inferior de τ acima de
  −LIMIAR (margem de equivalência: a dificuldade fica descartada);
  **inconclusiva** = a banda ainda alcança a margem. Cada função devolve os
  `criterios` um a um, e a tela os mostra com o valor.
- **Saída** de `relatorio($userid, $cursoid, $quizid)`: `usuario`, `filtros`,
  `resumo` (tentativas, respostas com b, θ geral, contagem por categoria,
  janela), `criterios`, `funcoes` (categoria, motivo, referência θ₋f, `nivel`,
  `atual`, `tendencia`, `persistencia`, `heterogeneidade`, `episodios`,
  `condicoes`, `criterios` e a `serie` por ocasião com resíduo, traço, estado e
  p exato), `ocasioes` (resíduo geral e queda geral da ocasião) e `pareceres`.
  `evidencias($userid, $funcaoid)` é o drill-down com o mesmo esperado
  (`P(θ₋f, b)`) e o diário da ocasião; o enunciado do item é `neuro::item()`.
- **Desenho (2026111785, `perfilDiscente.png`)**: a seção abre com o seletor de discente e, com o
  relatório, o **cabeçalho do discente** (avatar, nome, os filtros Curso e Questionários em linha, a
  **Última avaliação** — a tentativa mais recente do recorte —, **Baixar relatório (PDF)**, que imprime a
  Visão geral sozinha pela marca `body.gs-imprimindo-perfil`, e **Editar parecer**, só com `podeGerir`,
  que leva ao campo da interpretação) e as **abas** (`role="tablist"`, setas/Home/End): **Visão geral**
  (indicadores — habilidade geral do mapa com o intervalo e as contagens por leitura —, radar do mapa,
  as cinco primeiras funções por gravidade com medida e posição relativa, a compatibilidade com os
  perfis cognitivos pelo **formato** (r × 100), as características sociais em barras, o perfil social
  predominante ou combinado com o formato do primeiro, a evolução resíduo × traço da função escolhida, a
  orientação pedagógica e o parecer cognitivo rápido da visão geral, ou o último publicado para quem não
  grava), **Funções cognitivas** (Leitura por função + Mapa), **Perfis cognitivos** (compatibilidade +
  orientação), **Características sociais** (avaliações por formulário + perfis sociais), **Análises
  detalhadas** (análise da função, drill-down e calibração da TRI — "Análise", "Evidências" e o clique
  na série levam a ela) e **Parecer** (parecer cognitivo + pareceres livres). Cada bloco da Visão geral
  leva à sua aba. A barra lateral e a marca do modelo não entram: a navegação é a do Relatório.
- **Tela**: cartão **Leitura por função cognitiva** (filtros de curso e
  questionário, contagem por categoria, tabela das funções e “Como a leitura é
  feita”), a **análise da função** escolhida (veredito em frase, números,
  critérios, série resíduo × traço com a margem e os episódios — clique abre as
  respostas da ocasião —, tabela de ocasiões e condições da aula), o
  **drill-down**, a calibração da TRI, o **Parecer cognitivo** e os
  **Pareceres** livres.
- **API**: `neuro_usuarios`, `neuro_relatorio` e `neuro_evidencias` (chave
  `rel_neuro`, `RELATORIOS_DISCENTE` e a guarda `historico_discente::pode_ver`),
  `neuro_item` e `neuro_parecer_salvar` (`manage`). `neuro.php` ficou com o
  seletor, o item e o parecer livre; a leitura antiga (`neuro::relatorio()`/
  `evidencias()`, três camadas, resíduo por θ da tentativa e o modelo contextual
  logístico) saiu.
- **Mapa das funções cognitivas** (fase 1 do modelo de perfis por função, card
  `relatorios/MapaFuncoesCognitivas.svelte` logo depois da Leitura por função, tipos em
  `relatorios/mapaFuncoes.ts`; chave `mapa` de `perfil_cognitivo::relatorio()`, calculada em
  `perfil_cognitivo::mapa()`): a **medida** de cada função é a habilidade θ_f do discente na
  **régua da TRI** — máxima verossimilhança com os `b` fixos, só com as respostas aos itens da
  função —, **não o acerto bruto** (que aparece só como referência), convertida para 0–100 como
  `100·P(θ, b = 0)` (chance de acerto num item de dificuldade média; a calibração centra os `b`)
  com o intervalo de 95%. A **faixa** (`perfil_cognitivo::FAIXAS`: inicial 0, em desenvolvimento
  40, consolidado 60, avançado 80 — hipotéticas, não são níveis oficiais de Feuerstein) sai da
  medida, e quando o intervalo cruza duas faixas a função fica "entre" elas. **Em relação ao
  discente**: θ_f contra θ₋f (a mesma referência da leitura), com Bonferroni pelo número de
  funções comparadas — "mais desenvolvida", "a desenvolver" ou "na média do discente". Abaixo de
  `MIN_RESPOSTAS` não há faixa nem comparação. Radar das medidas com a habilidade geral e
  **evolução semanal** (θ_f só com as respostas da semana, segunda a domingo). Só leitura; o mapa
  **não** entra no snapshot do Parecer cognitivo. As funções são as do cadastro (o modelo de
  Feuerstein tem 29, importáveis pelo CSV de função cognitiva, que leva a `sigla`).
- **Configuração cognitiva** (fase 2 do modelo de perfis por função; atalho **Configuração
  cognitiva**, `AtomOutline`, no grupo **Cadastros** logo depois de Função cognitiva, chave
  `configuracao_cognitiva` nas Autorizações; fluxo `configuracao_cognitiva`, etapa única na página,
  com **Novo** — lista embutida e Exportar CSV — e **Upload em massa**): o **arquétipo** de perfil
  (ex.: "Analítico-lógico"), tabela `local_gestaoacademica_configuracao_cognitiva` (passo
  `2026111774`: `title` único `Configuração_cognitiva_` + 4 números, `sigla`, `description`,
  `funcoes` JSON `[{funcaoid, peso}]`, `arquivado`). O nome evita colidir com o relatório "Perfil
  cognitivo" e com o "Perfil por competências". Serviço `servicos/configuracoes_cognitivas.php`:
  ao menos `MIN_FUNCOES` (2) funções, sem repetir, peso > 0 e ≤ `MAX_PESO` (100) com até duas casas
  (vazio = 1, vírgula aceita); função **arquivada** só fica na configuração que já a tinha
  (`erro_configuracao_cognitiva_funcao_arquivada`); sem a chave `funcoes` a edição preserva.
  `listar()`/`detalhar()` devolvem cada função com `percentual` (peso ÷ soma). Excluir uma função
  cognitiva a retira das configurações (`remover_funcao()`, em `competencias::excluir()`). API
  `configuracao_cognitiva_listar`/`_detalhar`/`_proximo_codigo` (`view`) e `_salvar`/`_excluir`
  (`manage`, auditadas na entidade `configuracao_cognitiva`), exclusão em lote por `excluir_lote`.
  CSV `configuracao_cognitiva` = `tipo;id;codigo;sigla;descricao;funcoes` + `arquivado`, com
  `funcoes` em `SIGLA:peso` separados por `|` (sigla, Título ou `Título#id`; a sigla repetida
  resolve para a função ativa). Telas `gestao/ConfiguracaoCognitivaForm.svelte` (casca fina do
  componente único `gestao/CadastroPerfilPesos.svelte` — o mesmo do **perfil social**, definido por
  `gestao/perfilPesos.ts`; quadro "Funções cognitivas e pesos" com a parte de cada peso),
  `ListaConfiguracoesCognitivas.svelte` e `DetalheConfiguracaoCognitiva.svelte`. Só cadastro: a
  compatibilidade do discente com cada configuração é a fase 3, e os arquétipos são hipotéticos.
- **Compatibilidade com as configurações cognitivas** (fase 3; card
  `relatorios/CompatibilidadeConfiguracoes.svelte` logo depois do mapa, tipos em
  `relatorios/mapaFuncoes.ts`; chave `compatibilidade` de `perfil_cognitivo::relatorio()`,
  calculada em `perfil_cognitivo::compatibilidade()` sobre `medidas_funcoes()`, a mesma medida do
  mapa): para cada configuração **ativa**, a pontuação P_k é a média das medidas 0–100 das funções
  dela, ponderada pelos pesos, só com as funções de medida suficiente (`MIN_RESPOSTAS`). A
  **cobertura** é a parte do peso com medida: abaixo de `COBERTURA_MIN` (50%) ou com menos de 2
  funções medidas, "dados insuficientes". O **intervalo de 95%** propaga a covariância entre as
  medidas pelas respostas compartilhadas (item com várias funções conta em todas):
  cov(θ̂_j, θ̂_l) ≈ Σ_comum p(1−p)/(I_j·I_l), método delta para a escala — sem ela o intervalo sai
  estreito demais. "Em relação ao geral" = P_k − medida geral (a ordem não muda). **Predominante**
  só quando a primeira se separa da segunda além de `Z` erros-padrão (com a covariância entre as
  duas); senão, **combinada** — as que empatam com a primeira. Nenhum perfil é atribuído ao
  discente.
  **Formato (critério principal, versão `2026111778`)**: a média ponderada acima virou o **nível**
  (secundário), porque não distingue perfis — um discente forte em tudo pontua alto em todos. O
  perfil é decidido pelo **formato**: a correlação de Pearson entre as medidas 0–100 do discente nas
  funções com medida e o vetor de pesos da configuração (peso 0 fora dela), só nas configurações com
  cobertura. Intervalo de 95% e predominância vêm de `SORTEIOS` (2000) cenários das medidas pela
  normal multivariada com a covariância das respostas compartilhadas (Cholesky, semente = userid,
  reprodutível); **predominante** só quando a primeira supera a segunda em ≥ `CONFIANCA` (97,5%) dos
  sorteios, senão **combinada**. O motor é `servicos/correspondencia_perfis.php`, puro e
  **independente da fonte** (recebe característica → valor e covariância, perfil → pesos): serve a
  características sociais medidas por outro instrumento — por exemplo um formulário do tipo Enquete
  com perguntas Likert por característica — sem mudar o cálculo. Tela: coluna Formato com barra
  divergente (−1 a +1) e o Nível ao lado; o snapshot do parecer leva o `formato` de cada configuração.
- **Orientação pedagógica** (fase 4; card `relatorios/OrientacaoPedagogica.svelte` logo depois da
  compatibilidade; chave `orientacao` de `perfil_cognitivo::relatorio()`, calculada em
  `perfil_cognitivo::orientacao()`): **prioridade** é a função com medida suficiente e ao menos um
  sinal — abaixo da habilidade do próprio discente (mapa, Bonferroni), intervalo inteiro na faixa
  inicial, ou leitura `prolongada`/`momentanea` —, com os motivos, as **metodologias indicadas** no
  cadastro da função, as **favoráveis** (metodologia com efeito positivo significativo nas condições
  da aula do discente) e as **desfavoráveis** (a rever). **Pontos de apoio**: as funções acima do
  próprio discente ou com o intervalo inteiro em consolidado/avançado. As metodologias indicadas
  ficam na **função cognitiva** (`_funcao_cognitiva.metodologiaids`, JSON, passo `2026111777`;
  multiselect "Metodologias indicadas" no `CompetenciasForm`, coluna na lista e coluna `metodologias`
  no CSV `funcao_cognitiva`, pelo Título ou `Título#id`); sem a chave no envio a edição preserva, e
  excluir a metodologia a retira das funções (`competencias::remover_metodologia()`, em
  `metodologias::excluir()`). Sugestão para o professor, não prescrição.
- **Snapshot do parecer (versão `perfil-cognitivo-3`)**: além da leitura estado × traço,
  `cognitivo_parecer::evidencias()` congela o **mapa** (funções com medida: medida, intervalo, faixa,
  posição relativa), a **compatibilidade** (predominante e cada configuração) e a **orientação**.
- **Avaliação por formulário do tipo Enquete** (versão `2026111779`): o cadastro **Característica
  social** (atalho no grupo Cadastros, `UserHeadsetOutline`, chave `caracteristica_social`; tabela
  `local_gestaoacademica_caracteristica_social`: `title` único `Característica_social_` + 4 números,
  sigla, descrição, arquivado; serviço `servicos/caracteristicas_sociais.php`, API
  `caracteristica_social_*`, CSV `tipo;id;codigo;sigla;descricao` + `arquivado`, exclusão em lote;
  excluir a característica que uma pergunta usa é recusado, `erro_caracteristica_social_em_uso`).
  As perguntas da modalidade de formulário do tipo Enquete — todos os tipos menos o rótulo
  (`enquetes::TIPOS_SEM_RELACAO`, desde `2026111788`; antes só a escala) — ganham o **"Relacionar com"**
  (`PerguntasModalidade` com `config`): característica social, função cognitiva ou legenda (`relacao:
  {tipo, id}` na pergunta, `enquetes::RELACOES_PERGUNTA`, validada em `validar_perguntas()` — tipo/id
  inválido é `erro_pergunta_relacao_invalida`; no rótulo é descartada). Só as de **escala** (Likert 5 e
  1 a 10, `enquetes::TIPOS_COM_NOTA`) viram nota; nas demais a relação é metadado. A relação viaja pelo
  `informes::com_alternativas()` até o **snapshot** do formulário enviado (`perguntas_do_informe()`
  a devolve), então editar a modalidade não muda o que já foi respondido. A modalidade tem o **peso
  do instrumento** (`_informe_modalidade_texto.pesoinstrumento`, padrão 1, só na Enquete;
  `erro_modalidade_peso_instrumento`). `servicos/avaliacoes_formulario.php::por_discente()`
  consolida: resposta → nota 0–100 (Likert pelo peso, 1→0 e 5→100; escala (v−1)/9), média por
  instrumento (EP com o desvio-padrão e piso `DP_MINIMO`), média ponderada pelos pesos dos
  instrumentos com intervalo de 95%; preliminar abaixo de `MIN_RESPOSTAS`. **Avaliado = quem
  respondeu** (autoavaliação). Card **Avaliações por formulário** no Perfil cognitivo
  (`relatorios/AvaliacoesFormulario.svelte`, chave `formularios` do relatório), também no snapshot
  do parecer. As notas das características ainda não entram na compatibilidade (próximo passo:
  configurações com características sociais, pelo mesmo `correspondencia_perfis`).
- **Perfis sociais** (versão `2026111780`): cadastro **Perfil social** (atalho no grupo Cadastros,
  `UserCircleOutline`, chave `perfil_social`; tabela `local_gestaoacademica_perfil_social`: `title`
  único `Perfil_social_` + 4 números, sigla, descrição, `caracteristicas` JSON
  `[{caracteristicaid, peso}]`, arquivado; serviço `servicos/perfis_sociais.php`, API `perfil_social_*`,
  CSV `tipo;id;codigo;sigla;descricao;caracteristicas` + `arquivado` com `SIGLA:peso` separados por `|`,
  exclusão em lote; telas `PerfilSocialForm`/`ListaPerfisSociais`/`DetalhePerfilSocial`). Regras como a
  configuração cognitiva: ≥ 2 características, peso > 0 e ≤ 100 com até duas casas, sem repetir,
  arquivada só no perfil que já a tinha; excluir a característica a retira dos perfis
  (`remover_caracteristica()`). **Só características sociais** — funções cognitivas não entram (escala e
  fonte diferentes). A **sugestão** (`perfis_sociais::sugestao()`, chave `perfissociais` do relatório,
  card "Perfis sociais sugeridos" = o mesmo `CompatibilidadeConfiguracoes` com `textos` próprios) usa as
  notas **suficientes** das características (`avaliacoes_formulario`) no motor `correspondencia_perfis`:
  formato (critério principal), nível (média ponderada), cobertura ≥ 50%, covariância diagonal (as
  notas vêm de perguntas distintas), predominante só com separação, senão leitura combinada. Também no
  snapshot do parecer. Com 5 características e 3 respostas cada a margem é larga: a leitura tende a
  combinada até haver mais respostas (mais perguntas, mais instrumentos) ou mais características.
- **Parecer cognitivo** (`cognitivo_parecer`, tabelas `_cognitivo_parecer` e
  `_cognitivo_parecer_rev`): o snapshot congela a leitura de
  `perfil_cognitivo::relatorio()` (versão `perfil-cognitivo-2`: categoria,
  traço, critérios, episódios, condições e a série) e o `tipoindicio` segue
  `perfil_cognitivo::TIPO_PARECER` (prolongada → `persistente`, momentânea →
  `situacional`, sem dificuldade → `sem-indicio`, inconclusiva/insuficiente →
  `sem-dados`). A interpretação continua obrigatória e sempre do professor; o
  parecer livre (`_neuro_parecer`) segue igual. Privacidade sem mudança.
- **Questionários**: o bloco **Questionários** do **Diagnóstico discente**
  (`QuestionariosConteudo.svelte`, ação `questionarios_relatorio`, chave
  `rel_neuro`) mora no **Relatório discente**. Nenhum dos dois tem CSV.

### Relatório discente

- **Atalho do cartão do Relatório** (com `view`), ao lado do Explorador, no
  **mesmo drawer do assistente**
  (`frontend/src/relatorios/HistoricoDiscente.svelte`), na **seção própria da
  página do Relatório detalhado** (`naPagina`, sem drawer). Somente a situação
  acadêmica grava; o resto é leitura. Os cards da seção usam o `CartaoPainel`
  (moldura clara, cabeçalho com título/apoio e conteúdo), no mesmo desenho do
  card **Principais gargalos** do Dashboard,  **sem accordion**.
- **Bottom navigation com duas seções**: a seção tem a `BottomNav` do Flowbite
  Svelte fixa (a mesma do Relatório de enquetes, `gs-bottom-nav`) com **Histórico**
  (o conteúdo atual) e **Acompanhamento**. O Acompanhamento usa o mesmo seletor de
  discente do topo e lista os **informes a que ele se relaciona** — criador
  (`usermodified`), acompanhante do fluxo (`acompanhanteid`), responsável por etapa
  (`_enquete_etapa.userid`) ou autor/destinatário da troca de informações
  (`_informe_reenvio`) —, cada um num accordion com modalidade de fluxo, criador,
  datas, etapa atual, fluxo completo, campos, check-list, pareceres e anexo.
  Leitura com a mesma guarda por aluno do histórico (§15); o filtro de curso
  acadêmico aparece só na aba Histórico.
- **Estudante é quem está em subturma**: `usuarios()` lê a coluna JSON `userids`
  de `_subturma` (`usuarios::por_ids()` resolve os nomes) — não as matrículas do
  Moodle. O curso acadêmico sai de subturma → `turmaids` →
  `_curso_vinculo.turmaids`; a interseção das listas JSON é feita em PHP, nunca
  em SQL (não existe FK estudante ↔ curso acadêmico).
- **Conteúdo × unidade**: o elemento aponta para a ementa (`ementaids`) e é a
  ementa que aponta para as unidades (`unidadecurricularids`). A cadeia é
  resolvida em PHP por `elementos_por_unidade()`, uma vez por requisição — a
  consulta por `unidadecurricularid` no elemento não existe no schema.
- **Situação acadêmica** (só leitura): a da unidade didática, das ementas e dos
  conteúdos curriculares (`concluido`, `nao_concluido`, `em_andamento`), **automática**
  pelo Diário de aprendizagem (ver **Situação acadêmica automática** no Plano de
  aprendizagem). O curso acadêmico **não tem situação** (saiu em `2026111766`). O antigo card **Situação Moodle** saiu da tela: o
  serviço ainda devolve `moodle` para leitura, mas o prontuário não mostra mais
  a conclusão do curso do Moodle.
- **Tabela**: `_historico_status` (`userid`, `tiporef` = `unidade`/
  `ementa`/`conteudo` — `curso` só em instalações antigas —, `refid`, `status`, `observacao`, `usermodified` e datas), com
  índice único `userid + tiporef + refid`. Sem linha gravada, a situação é
  "não concluído".
- **Sem edição**: a tabela é escrita **só** por `situacoes_academicas` (derivada do
  diário; a auditoria é a da ação que disparou o recálculo). As ações
  `historico_status_salvar`/`historico_status_lote`, `historico_discente::salvar_status()`/
  `salvar_status_lote()`, os seletores, o lote e os diálogos da tela saíram: não recriar.
- **Conteúdos agrupados pela ementa**: `relatorio()` devolve, em cada unidade,
  `ementas` (id, nome, código, situação e os `conteudos` que a citam) além da
  lista plana `conteudos` que o resumo usa (um conteúdo pode estar em mais de
  uma ementa).
- **Listas de presença e diários do estudante**: `relatorio()` devolve também
  `listas_presenca` (presença P/A, motivo da ausência com a sigla da legenda,
  curso, projeto, eventos, observações, data e se está arquivada) e `diarios`
  (observação, fatos observados com a sigla, eventos, ementas, conteúdos
  curriculares, metodologias, curso, data e se está arquivado). A leitura é só
  das linhas do próprio estudante (`_lista_presenca_aluno` e `_diario_aluno`),
  com os eventos gravados na lista/diário — nunca recalculados da programação.
- **Serviço** (`servicos/historico_discente.php`): `usuarios()`, `relatorio()`,
  `informes($userid)` (Acompanhamento)
  (`usuario`, `moodle`, `cursos`, `avaliacoes`, `resumo`, `listas_presenca`,
  `diarios`), `progresso_moodle()`,
  `cursos_academicos()`, `unidades_do_curriculo()`,
  `avaliacoes()` (notas de `_avaliacao_nota`; `avaliacaoid = 0` é a nota da
  unidade, as demais são as avaliações da unidade), `listas_presenca()`,
  `diarios()` e `salvar_status()` (valida
  tipo, situação, estudante e referência; a auditoria é da API). As notas são as
  mesmas do Livro de notas — não recalcular.
- **Prontuário pedagógico ampliado**: `relatorio()` devolve os `vinculos`
  pedagógicos efetivos das turmas do discente (curso acadêmico, projeto,
  currículo, unidade didática, ementa e avaliação prevista) e as unidades com
  `descricao`, `modulo`, `periodo`, `prerequisitos` e os conteúdos com
  `teoria`/`pratica` (Te, Pr, Te/Pr) e descrição. Estudante fora da turma do
  vínculo continua com o prontuário básico. Os **resultados lançados** (notas
  por unidade, por avaliação e por ementa, listas de presença e diários)
  continuam em seção própria, cada nota com a coluna **Ementa**.
- **API**: `historico_usuarios`, `historico_relatorio` e `historico_informes`
  (Acompanhamento, `RELATORIOS_COMUM` + `pode_ver`). Não há ação de gravação da situação.
- **Privacidade**: a tabela entra em `TABELAS_COM_USERID` (o estudante) e em
  `TABELAS_COM_USUARIO_MODIFICADOR` (quem alterou), com metadados próprios e
  exportação `privacy:export:historico_situacao`.

### Cronograma de aprendizagem

- **Atalho**: **Cronograma de aprendizagem** (`BookOpenReaderOutline`), o último do grupo
  **Serviços** da Gestão; chave `plano` na matriz, no padrão do **discente** e, desde a
  `2026111728`, também do **docente** (o passo acrescentou a chave à linha gravada do
  docente). Abre na página, na moldura `PainelServico`.
- **Escolha**: o **curso acadêmico** (`plano_aprendizagem_cursos` →
  `planos_aprendizagem::cursos()`: a gestão vê todos os cursos com vínculo; o docente,
  os cursos cujo currículo tem unidade da sua designação em vigor; o discente, os da
  sua turma) e a **unidade didática** do currículo do projeto pedagógico do curso
  (`plano_aprendizagem_unidades`, na ordem do currículo; o docente que não é discente
  do curso vê só as unidades que edita).
- **Um plano por curso × unidade, a situação por discente**: a estrutura é a mesma
  para toda a turma do curso (`_curso_vinculo.turmaids`); cada discente recebe o seu
  plano pela **situação** da unidade, de cada ementa e de cada conteúdo — não
  concluído, em andamento ou concluído —, que é a de `_historico_status`, a mesma do
  Relatório discente, **automática** (abaixo).
- **Quem edita e executa**: a gestão (`manage`) em qualquer unidade e o **docente
  designado** só nas unidades da designação em vigor
  (`planos_aprendizagem::pode_editar_unidade()`); o discente só **visualiza o
  próprio** plano (o servidor força `discenteid` = usuário e não devolve a lista de
  discentes). Todas as ações têm `null` no mapa: a guarda é do serviço.
- **Situação acadêmica automática** (versão `2026111766`, serviço
  `servicos/situacoes_academicas.php`): **não há controle manual** da situação em nenhuma
  tela nem API — a Execução do plano, a edição no diário e no Relatório discente e a situação
  do curso acadêmico saíram (as linhas manuais foram arquivadas em moodledata/migracao,
  GA-07, e recalculadas no upgrade). A regra, por discente e unidade, sobre os eventos do
  cronograma de aprendizagem da turma (`_plano_evento`, nos cursos acadêmicos em cuja turma o discente está e
  visíveis à subturma dele — evento sem subturma vale para a turma):
  - **conteúdo**: diário do discente (`_plano_discente_evento`) em **todos** os eventos do
    plano que trabalham o conteúdo = **concluído**; em alguns = **em andamento**; em nenhum
    (ou conteúdo sem evento) = **não concluído**;
  - **ementa**: pelos conteúdos dela na unidade (todos concluídos = concluído; algum
    iniciado = em andamento); a ementa sem conteúdo usa os eventos dela;
  - **unidade**: pelos conteúdos de todas as ementas da unidade (e as ementas sem conteúdo).
  Exceções por evento (versão `2026111767`): **reprogramação** — evento com reprogramação
  na lista de presença (`diarios::reprogramadas()`, sobre
  `listas_presenca::reprogramacoes_por_eventos()`) conta só na **unidade reprogramada**
  (sai da original; o diário dele, com `unidadeids` da reprogramada, entra nela mesmo sem
  linha do plano); **divergência** — quando o diário do discente no evento registra
  ementas ou conteúdos, o evento conta para **o que foi registrado para ele** (o previsto
  no cronograma de aprendizagem da turma e retirado dele deixa de pesar; o acrescentado passa a pesar);
  registro sem ementa nem conteúdo (o criado pelas observações) usa o cronograma de aprendizagem da turma.
  "Não concluído" é o padrão e não deixa linha. Recalculam: `diarios::salvar()`
  (`recalcular_eventos()`), `diarios::excluir_diarios()` e `remover_eventos()` (programação),
  `planos_aprendizagem::salvar_observacao()` (registro novo) e `salvar_topico()` (o cronograma de aprendizagem da
  turma mudou: `recalcular_curso()`, todos os discentes da turma na unidade);
  `recalcular_tudo()` é do upgrade. Não recriar edição manual nem a situação do curso.
- **Leitura** (`plano_aprendizagem_plano` → `planos_aprendizagem::plano()`): a unidade
  (com a situação do discente escolhido), os **tópicos** dos cursos do Moodle do
  vínculo da unidade no currículo (`_curriculo_vinculo.courseids` → `course_sections`,
  nome pelo formato do curso), os **eventos** da programação que têm a unidade em
  `unidadeids` e cujo curso acadêmico (o do evento, senão o da agenda) é o do plano
  ou nenhum, o catálogo de **metodologias** (não arquivadas), as **ementas e
  conteúdos** da unidade (ordem do currículo, montagem de
  `historico_discente::cursos_das_turmas()`) com as **competências** de cada conteúdo
  e a marca `noplano` (algum evento de algum tópico já o trabalha), as **avaliações**
  (`curriculos::avaliacoes_dos_vinculos()`) e os discentes da turma (só para quem
  edita). Tópico e evento que sumiram são ignorados na leitura.
- **Tabela** `local_gestaoacademica_plano_evento` (passo `2026111728`): `cursoid`,
  `unidadeid`, `courseid`, `sectionid`, `eventoid` e, por evento, `metodologiaids`,
  `ementaids` e `conteudoids` (JSON), com índice único curso + unidade + tópico +
  evento. É **própria do Gestão acadêmica**: o plano de unidade didática do formato de
  curso Moderno (`format_modern_plano*`, tópico × evento × metodologia, com ementas e
  conteúdos por tópico nas opções da seção) continua independente. Privacidade:
  `TABELAS_COM_USUARIO_MODIFICADOR` e metadados próprios.
- **Telas** (`gestao/PlanoAprendizagem.svelte` + `gestao/plano/`): dois botões de modo
  (Visualização e Edição; a **Execução** saiu em `2026111766`)
  — só para quem edita a unidade; quem não edita cai direto na Visualização:
  - **Edição do cronograma** (`plano/EditorPlano.svelte`, na disposição da referência
    `planoAprendizagem.png`), em **dois passos e em ciclos**: primeiro as
    **escolhas** — um ou mais **tópicos** do curso do Moodle (caixas de seleção à
    esquerda, agrupados pelo curso, com Todos/Nenhum e a contagem do plano), as
    **metodologias didáticas**, as **ementas** e os **conteúdos curriculares das
    ementas escolhidas** (sem ementa o seletor de conteúdos fica desabilitado;
    tirar uma ementa tira os conteúdos dela), no centro, com o **calendário** do mês
    (    `lib/CalendarioMes.svelte`, com a contagem dos eventos do dia) e o filtro de
    **agendas**; depois os **eventos** do dia escolhido, à direita, marcados em
    **vários** — a marcação **atravessa os dias** (trocar de dia não desmarca; a
    lista **N evento(s) marcado(s) em M dia(s)** mostra os marcados de todos os
    dias, com a desmarcação de cada um) — e aplicados de uma vez pelo **Aplicar
    aos N evento(s) marcado(s)**: cada evento entra em **cada** tópico escolhido
    com aquelas metodologias, ementas e conteúdos, e a marcação é limpa para o
    ciclo seguinte (as escolhas podem ser trocadas e repassadas a outros eventos). O rascunho é da unidade
    (tópico → evento → escolhas), aparece em **Eventos no plano** (um accordion por
    tópico, com as escolhas de cada evento, o **Editar** — troca as metodologias,
    ementas e conteúdos **daquele evento naquele tópico**, sem reaplicar os demais —
    e o Remover; a lista, "Tempos de instruções no cronograma", tem **Organizar por**
    Tópicos (padrão), Data, Ementas, Conteúdos ou Metodologias — só agrupamento da tela,
    a instrução com várias escolhas entra em cada grupo e a sem nenhuma em "Sem …", e a
    escolha fica no `localStorage`) e vai ao servidor por
    `plano_aprendizagem_topico_salvar` — **uma chamada por tópico alterado, com a
    lista completa do tópico**, porque o serviço substitui a lista dele
    (confirmação do §9, auditoria na entidade `plano_evento`), com **Desfazer**; as
    **avaliações** seguem abaixo do editor.
  - **Visualização do cronograma de aprendizagem**: tópicos com os eventos e, em cada um,
    as metodologias, ementas e conteúdos; ementas e conteúdos com as competências e a
    situação (do discente escolhido, opcional para quem edita); avaliações — somente
    leitura, **exceto** as **observações** e os **fatos observados** do discente
    escolhido em cada evento: quem edita a unidade (gestão e docente designado) abre
    **Editar observações e fatos** no evento (ou **Registrar…**, quando ainda não há
    registro e a lista de presença do evento marca o discente, presente ou ausente —
    `presenca` P/A por evento em `plano()`, que a Visualização mostra como o selo
    **Ausente**; com o catálogo `fatos` das legendas Fatos observados) e grava com a
    confirmação do §9 por `plano_aprendizagem_observacao_salvar` (`null` no mapa) →
    `planos_aprendizagem::salvar_observacao()`, que muda **só** `observacao` e
    `fatolegendaids` de `_plano_discente_evento` (metodologias, ementas e conteúdos do
    discente ficam), recusa discente fora da turma, evento fora da unidade, fato fora
    da modalidade e, sem registro, discente que a lista do evento não marca (`erro_diario_estudante_ausente`);
    auditoria na entidade `plano_discente_evento`, só ids e contagem. O discente não
    edita o próprio plano.
- **Discente vê só a própria subturma**: para quem não edita a unidade (o discente),
  `planos_aprendizagem::plano()` recorta os eventos da unidade aos da **subturma do
  discente** — o evento cujo `_programacao_evento.subturmaids` tem uma subturma dele
  (`listas_presenca::subturmas_do_usuario()`); o evento **sem subturma** é da turma
  inteira e continua visível. O recorte é no servidor, antes de montar os tópicos, o
  cronograma de aprendizagem do discente nos eventos e as marcas "no plano" das ementas e conteúdos — a
  tela não recebe os eventos das outras subturmas. Quem edita (gestão e docente
  designado) segue vendo todos.
- **Reativo ao diário**: a tela relê o plano quando a **versão** dele muda —
  `plano_aprendizagem_versao` (`null` no mapa) → `planos_aprendizagem::versao()`,
  assinatura de contagem + maior `timemodified` + maior id do cronograma de aprendizagem da turma
  (`_plano_evento`), dos registros do Diário de aprendizagem nos eventos do
  plano (`_plano_discente_evento`; o discente pesa só os dele) e das situações
  (`_historico_status` da turma, ou só do discente). A tela consulta a cada **30s** com a
  aba visível e ao voltar à aba; o `DiarioForm`, o `PlanoDiscenteDiario` e as gravações
  do próprio Plano chamam `avisarPlanoAlterado()` (`lib/planoAlterado.ts`,
  `BroadcastChannel`), e a tela aberta em outra aba confere na hora. Não relê com
  trabalho em andamento (modo Edição, situações pendentes ou marcadas, observações em
  edição ou confirmação aberta): a mudança entra na consulta seguinte.
- **Modo inicial**: o Plano abre na **Visualização** para todos (é o primeiro botão de
  modo); o atalho **Montar plano** (`?abrir=plano&unidadeid=N`) abre na **Edição**.
- **Bloqueio da Edição pelo docente** (versão `2026111828`): a gestão (`manage`) marca, no Cronograma de aprendizagem, "Bloquear a Edição do cronograma para o docente nesta unidade didática" (confirmação do §9). A marca é uma linha em `local_gestaoacademica_plano_bloqueio` (curso acadêmico × unidade didática, índice único; a linha existir = bloqueado), gravada por `plano_aprendizagem_bloqueio_salvar` (`manage`, auditada na entidade `plano_evento`). Bloqueado, o docente designado não vê o modo **Edição** (`plano()` devolve `podeeditarcronograma`/`edicaobloqueada`) e `salvar_topico()`/`salvar_avaliacoes()` recusam (`erro_plano_edicao_bloqueada`, regra `pode_editar_cronograma()`); a Visualização, a escolha do discente e as observações/fatos continuam (`pode_editar_unidade()`). A gestão segue editando. Privacidade: `usermodified` em `TABELAS_COM_USUARIO_MODIFICADOR`.
- **Explorador no Cronograma em modal** (versão `2026111826`): o botão "Abrir no Explorador de competências" da aba Competências do perfil abre o `ExploradorFormacao` num `<dialog>` (`.sys-caixa-dialogo.gs-modal-explorador`, quase a tela toda) dentro do próprio `VisualizacaoPlano`, com `filtrosIniciais` (curso, currículos da unidade, unidade e competências dos conteúdos dela); Esc/Fechar desmontam e devolvem o foco ao botão. O botão segue condicionado a `exploradorUrl` (permissão) e recebe a configuração da API por `configApi`. O link `gestao.php?abrir=explorador` continua aceito, sem uso no Cronograma.
- **Perfil discente na Gestão curricular** (versão `2026111823`): o item **Perfil discente** saiu da sidebar do Relatório detalhado e virou o atalho do grupo **Gestão curricular** logo abaixo do **Explorador de competências** (modo `perfil_discente`, `curricular/PerfilDiscenteGestao.svelte`, que monta o mesmo `NeuroRelatorio` na página e define `gs-num`/`gs-numero`/`gs-oculto`, utilitários do CSS do Relatório que a Gestão não carrega). Aparece com `podePerfilDiscente` (gestao.php, `roteador::le_perfil_discente()`); parecer e calibração com `podeGerir`. As leituras (`neuro_*`, `tri_*`, `cognitivo_*`) e a chave `rel_neuro` não mudaram; o Perfil discente embutido na página do curso (`PerfilEmbutido`) continua. O texto sobre o Perfil discente na sidebar do Relatório é histórico.
- **Relatório de curso na Gestão curricular** (versão `2026111822`): o item **Relatórios** da bottom navigation do relatório de cursos (card `#gs-curso-relatorios`, curso acadêmico → `RelatorioCurricular` com Imprimir/PDF) saiu do Relatório; o relatório de cursos ficou só com **Indicadores**. Ele virou o atalho **Relatório de curso** do grupo **Gestão curricular**, logo abaixo de **Curso** (modo `relatorio_curso`, `curricular/RelatorioCursoGestao.svelte`, na página), com a lista pela leitura `relatorio_cursos` (`relatorios::resumo_cursos()`) e o detalhe por `relatorio_curso`, as duas com a chave `rel_curso`; a impressão leva só o relatório (`body.gs-imprimindo-curso`). O atalho aparece com `podeRelatorioCurso` (gestao.php, `roteador::le_relatorio_curso()`). O texto sobre o card Relatórios do relatório de cursos mais abaixo é histórico.
- **Explorador de competências na Gestão curricular** (versão `2026111821`): o Explorador saiu do Relatório (item da sidebar, seção e `relatorio.php?secao=explorador`) e é um atalho do grupo **Gestão curricular** logo abaixo do **Currículo** (modo `explorador` do App da Gestão, aberto na página, `ExploradorFormacao` com `naPagina`). O atalho e o botão do Cronograma aparecem só com `exploradorUrl` (gestao.php/embutido.php: `pode_relatorios()` e a chave `rel_explorador`, que continua na matriz com o mesmo nome e as mesmas regras); o botão abre `gestao.php?abrir=explorador&curso=&curriculos=&unidadeid=&competencias=`. O que vem abaixo sobre o Explorador no Relatório é histórico.
- **Abrir no Explorador de competências** (versão `2026111820`): a aba Competências do perfil tem o botão que abre `relatorio.php?secao=explorador&curso=&curriculos=&unidade=&competencias=` numa nova aba, com o Explorador já filtrado no curso acadêmico, nos currículos do curso que trazem a unidade (`unidade.curriculoids` do plano), na unidade e nas competências ligadas a algum conteúdo curricular da unidade. `relatorio.php` repassa `secaoInicial`/`exploradorFiltros`, o `RelatoriosPainel` abre a seção (se `rel_explorador` estiver liberada) e o `ExploradorFormacao` aplica `filtrosIniciais` depois da carga (só ids presentes no grafo). O botão só aparece com `exploradorUrl` (gestao.php/embutido.php: `pode_relatorios()` e `rel_explorador`).
- **Abas da Visualização** (versão `2026111806`): abaixo do cabeçalho, cinco abas (`role="tablist"`, setas/Home/End, `gs-md-aba`): **Calendário** (progresso da unidade, filtros, calendário, **Tempos de instrução de <dia>** — cartão aberto, sem accordion — e a legenda; as instruções do dia ficam em **colunas, uma por agenda**, cada uma com a sua linha do tempo — versão `2026111810`), **Avaliações no mês**, **Customização** (divergências do diário do discente com o cronograma da turma), **Conteúdos da <modalidade da unidade didática>** e **Competências do perfil**. Os accordions desses blocos saíram: cada um é um cartão na sua aba, e o **Mostrar no calendário** das abas 2 e 3 volta à aba Calendário já no dia. O texto abaixo sobre posição dos cards (ao lado, abaixo, accordion) é histórico.
- **Desenho da Visualização — Calendário de aprendizagem** (`gestao/plano/VisualizacaoPlano.svelte`,
  referência `PainelPlano.png`, versão `2026111759`): cabeçalho **sem ícone** cujo título é
  "<curso acadêmico> | <unidade didática>" (com a sigla; o texto "Calendário de aprendizagem"
  saiu do título na `2026111763`), a situação da unidade do discente escolhido abaixo e o
  seletor **Discente** à direita para quem edita; à esquerda o **Progresso da unidade**
  (anel em `conic-gradient` com os conteúdos concluídos/em andamento/pendentes — com
  discente, pela situação dele; sem discente, pelos eventos do conteúdo já realizados) e os
  **Filtros** (Eventos da unidade = os do plano, Avaliações e Outras atividades = eventos da
  unidade fora do plano, desmarcado); à direita o **calendário** com as vistas **Mês**,
  **Semana** (domingo a sábado do dia escolhido) e **Lista**, cada dia marcado por evento
  (fundo azul-claro e ponto), avaliação (frasco; a data é a abertura do questionário de
  `quizdatas`) ou concluído (todos os diários do dia registrados, verde). Abaixo, **Eventos de dd/mm/aaaa**
  em linha do tempo (horário, "Tópico NN • <curso do Moodle>", metodologias e conteúdos; o
  card abre o status do **Diário de aprendizagem**, o **Registrar diário**
  `?abrir=diario&eventoid=N` e o "Cronograma de aprendizagem do discente no evento" com a edição das observações
  e fatos — o snippet do pai), ao lado **Avaliações no mês** (clicar leva ao dia), a
  **legenda** e, por fim, os **Conteúdos da unidade** com a barra de progresso. A barra de cada conteúdo, **com discente**, vem do servidor (`progresso` `{feitos, total}` do conteúdo em `plano()`, por `situacoes_academicas::progresso_conteudos()`) e usa a **mesma** regra da situação gravada — subturma, reprogramação e divergência do diário (`eventos_que_valem()`, compartilhado com `recalcular()`) —, para não divergir do anel; sem discente, conta os eventos do plano que já aconteceram. Não recalcular o progresso do discente na tela. O
  calendário trabalha com a data de calendário (`aaaa-mm-dd`, fuso do site), nunca com o
  timestamp no fuso do navegador. A Edição segue com a seção "Ementas e
  conteúdos curriculares da unidade" e as avaliações editáveis. A barra lateral do modelo
  não foi reproduzida: a navegação é a do plugin. Os **Prazos (Diário de aprendizagem)** do
  modelo (card, filtro, marca no dia e legenda) saíram a pedido (`2026111762`): não recriar.
- **Evento reprogramado** (versão `2026111768`): o evento que uma lista de presença
  reprogramou para outra unidade aparece **no plano da unidade reprogramada** —
  `plano()` inclui os eventos de `eventos_reprogramados_para()` (lista com `reprogramacao`
  e `unidadereprogramadaid` = a unidade) em `eventos` (com `reprogramadode`, as unidades
  originais) e devolve em `reprogramados` os que nenhum tópico da unidade trabalha, com o
  diário e a presença do discente; a Visualização os põe no calendário e na linha do tempo
  como "Reprogramado de <unidade>" (sem comparação de divergência: o cronograma de aprendizagem da turma deles é
  o da unidade original). Na unidade original o evento continua nos tópicos (a Edição não
  perde a linha do plano) com o selo **Reprogramado para <unidade>** (`reprogramadopara`).
  O evento reprogramado **para** a unidade fica **fora da Edição** dela (versão
  `2026111769`): o `EditorPlano` usa `eventosEditaveis` (sem `reprogramadode`),
  `salvar_topico()` recusa o evento (`erro_plano_evento_invalido`) e `plano()` não o põe nos
  tópicos da unidade — ele aparece só em `reprogramados`.
  `salvar_observacao()` aceita os eventos reprogramados para a unidade.
- **Divergência do diário com o cronograma de aprendizagem da turma** (Visualização, versão `2026111764`): com um
  discente escolhido (ou o próprio discente), cada evento compara o que o **Diário de
  aprendizagem** registrou para ele (`discente.metodologias/ementas/conteudos` de `plano()`) com
  o cronograma de aprendizagem da turma no evento (a união dos tópicos): o card do evento ganha o selo **Diverge do
  cronograma de aprendizagem da turma (N)** e o "Cronograma de aprendizagem do discente no evento" o quadro "Diferenças em relação ao plano
  de aprendizagem da turma" (`+` fora do cronograma de aprendizagem da turma, azul; `−` previsto e não registrado,
  riscado em vermelho — o mesmo desenho do diário), e a coluna da direita tem o card
  **Customização do cronograma de aprendizagem** com todos os eventos divergentes (de todos os meses, cada um
  com o quadro e o **Mostrar no calendário**). Sem discente o card pede a escolha. Só leitura,
  calculado na tela; a divergência é permitida.
- **Relacionamentos do conteúdo com eventos**: em "Ementas e conteúdos curriculares da
  unidade" (Edição; na Visualização, a ementa sem discente escolhido) cada **ementa** e cada **conteúdo** mostram o selo **N
  evento(s)** — quantos eventos **distintos** do plano gravado os citam (o mesmo evento
  em dois tópicos conta uma vez; `eventos` de cada ementa e de cada conteúdo em
  `plano()`; a ementa conta pelos `ementaids` da linha do plano). Para o discente, a contagem
  segue o recorte da subturma dele. O rascunho não salvo da Edição não entra.
- **Competências do perfil do curso** (versão `2026111796`): a Visualização tem o card
  **Competências do perfil do curso** (accordion aberto, entre a legenda e os Conteúdos da
  unidade) com as competências ativas do(s) perfil(is) por competências dos vínculos do curso
  (`_curso_vinculo.perfilid`) e a **% de conclusão** de cada uma, de
  `planos_aprendizagem::competencias_do_perfil()` (chave `perfis` de `plano()`): conteúdos
  curriculares **distintos do currículo do curso** que a desenvolvem (`_elemento.competenciaids`)
  já concluídos pela situação automática (`_historico_status`). Com discente, os dele; sem
  discente, a **média da turma** (pares discente × conteúdo concluídos ÷ conteúdos × discentes,
  numa consulta agrupada). Cada competência traz também o recorte **desta unidade** (`unidade`).
  Sem conteúdo com a competência o percentual é `null` (a tela mostra `SEM_DATA`), não 0%.
  Só leitura.
- **Avaliações compartilhadas**: as avaliações do plano são as **mesmas** do vínculo da
  unidade no currículo (aba Avaliações do formulário do currículo e modal do formato
  Moderno). `plano/AvaliacoesPlano.svelte` lista, acrescenta (modalidade obrigatória,
  sigla, ementas e um quiz opcional) e remove, e grava a lista inteira do vínculo por
  `plano_aprendizagem_avaliacoes_salvar` → `curriculos::salvar_avaliacoes_de_vinculo()`
  (a mesma porta, que valida, reconcilia — avaliação removida leva as notas, avisado na
  confirmação — e audita `curriculo_avaliacoes_salvar` com a origem "pelo Plano de
  aprendizagem"). `curriculos::avaliacoes_dos_vinculos()` e `avaliacoes_do_curso_moodle()`
  usam a mesma montagem (`montar_avaliacoes()`).
- **Compatibilidade**: `planos_aprendizagem::planos()` e `assinatura()` (o cronograma de
  aprendizagem do discente por curso) continuam, porque o formato de curso Moderno os lê
  (`format_modern\external\get_plano_aprendizagem`); as ações
  `plano_aprendizagem_listar`/`_assinatura` seguem no mapa. A tela antiga (mestre-detalhe
  reativo do discente, referência `PlanodeAprendizagem.png`) saiu, substituída pelos três
  modos acima.

### Relatório docente

- **Item da sidebar** do **Relatório detalhado** (**Relatório docente**,
  ícone `user-graduate`, logo depois do Relatório discente), com
  **seção própria da página** (`frontend/src/relatorios/HistoricoDocente.svelte`,
  `naPagina`, sem drawer). Somente leitura: nada é gravado nem auditado. Os
  cards da seção usam o `CartaoPainel` (moldura clara, cabeçalho com título e
  conteúdo), no mesmo desenho do card **Principais gargalos** do Dashboard,
  **sem accordion**.
- **Docente é quem tem designação**: `usuarios()` lê os `userid` distintos de
  `_docencia` (a mesma base que habilita os eventos do diário e lista os
  docentes que recebem a lista de presença) e resolve os nomes por `usuarios::por_ids()`.
- **Bottom navigation com três seções**: como no Relatório discente, a
  seção tem a `BottomNav` do Flowbite Svelte fixa com **Histórico** (o conteúdo
  atual), **Acompanhamento** e **Indicação**, todos com o mesmo seletor de
  docente. O Acompanhamento usa o componente compartilhado
  `relatorios/AcompanhamentoInformes.svelte` e lista os **informes a que ele se
  relaciona** — criador, acompanhante do fluxo, responsável por etapa ou
  autor/destinatário da troca de informações —, com modalidade, datas, etapa
  atual, campos, check-list, pareceres, anexo e o fluxo completo. A **Indicação**
  mostra as **certificações** das designações do docente e, para cada uma, as
  **unidades didáticas que se relacionam com ela** — as do mesmo registro de
  designação (`_docencia.certificacaoids` + `_docencia.unidadeids`), a relação
  registrada na própria designação —, com a vigência acumulada
  (serviço `historico_docente::indicacao()`, ação `historico_docente_indicacao`).
  O card **Certificações por unidade didática** do Histórico lista **todas** as
  unidades didáticas cadastradas e, em cada uma, as certificações dela que o
  docente **possui** (as registradas nas designações) e as que a unidade possui
  — herdadas das ocupações dela nos currículos em que está vinculada — e ele
  **não possui**, com
  o selo de arquivada
  (`historico_docente::certificacoes_por_unidade()`, no `historico_docente_relatorio`).
  Leitura com `historico_docente::pode_ver()`.
- **Serviço** (`classes/local/servicos/historico_docente.php`): `usuarios()`,
  `relatorio($userid)`, `unidades($userid)` (todas as designações, com vigência
  acumulada por unidade, pela mesma regra de `docencias::unidades_em_vigor()` —
  término inclusivo no fim do dia), `eventos($unidadeids)` (eventos de
  `_programacao_evento` cujo `unidadeids` cruza as unidades do docente, com a
  agenda) e a participação nos fluxos.
- **Participação por modalidade** (enquete, informe, lista de presença e diário
  de instrução): **encaminhados** (`_enquete.usermodified`), **respondidos**
  (`_resposta`, só na enquete), **analisados** (etapa de análise concluída pelo
  docente em `_enquete_etapa`) e **arquivados** (etapa de arquivamento concluída
  por ele ou `arquivadapor`). Cada modalidade devolve `resumo` (contagens) e
  `itens` (título, data e as marcas de participação).
- **Avisos em que é citado**: `publicacoes::publicacoes_do_usuario()` — a mesma
  leitura dos valores por token da privacidade (§16) —, com título, texto
  renderizado e data.
- **API**: `historico_docente_usuarios`, `historico_docente_relatorio`,
  `historico_docente_informes` e `historico_docente_indicacao`
  (`capabilities::RELATORIOS_COMUM`, leitura).

### Diagnóstico discente

- **Bloco do Relatório discente**: o Diagnóstico discente saiu do
  Perfil cognitivo e fica no fim do **Relatório discente**
  (`DiagnosticoDiscente.svelte` montado por `HistoricoDiscente.svelte` com
  `embutido` e `useridExterno`), sem item de sidebar e sem seletor próprio — o
  discente é o escolhido no topo do histórico. As leituras continuam com a chave
  do Perfil cognitivo (`rel_neuro`, `diagnostico_*`/`questionarios_*`/
  `cognitivo_*` com `RELATORIOS_DISCENTE`): o `RelatoriosPainel` só passa
  `mostrarDiagnostico` quando a matriz libera `rel_neuro`, então quem vê só o
  histórico (o próprio estudante, por exemplo) não recebe o bloco. Somente
  leitura: nada é gravado nem auditado.
- **Painel cognitivo**: não faz parte do bloco nem existe mais como cartão; a
  leitura por função é a do **Perfil cognitivo** (estado × traço, §16).
- **Serviço** (`classes/local/servicos/diagnostico.php`): `usuarios()` (os
  estudantes das subturmas, como no histórico) e
  `relatorio($userid, $cursoid, $projetoid, $unidadeid)`. O caminho é o do
  Relatório discente — subturma → turma → `_curso_vinculo` (curso,
  projeto e currículo) → unidades de
  `historico_discente::unidades_do_curriculo()` —, e dele saem os eventos da
  programação (`_programacao_evento.unidadeids`), as listas de presença e os
  diários do estudante (cada linha pela unidade do **snapshot** do evento), as
  avaliações das unidades com os quizzes vinculados e o acerto por função
  cognitiva do classificador, com as tentativas de
  `tentativas::lote()`/`tentativas::questoes()` (a regra única de tentativa
  concluída).
- **Porcentagens**: presença = listas com `P` sobre as listas da unidade;
  metodologia = diários da unidade que a usaram sobre os diários dela; fato
  observado = diários em que foi marcado no estudante sobre os diários dela;
  acerto = soma dos pontos ganhos sobre a soma das notas máximas dos itens da
  relação. Sem denominador o valor é `null` e a tela mostra `SEM_DATA`.
- **Filtros**: curso acadêmico, projeto pedagógico e unidade didática. As opções
  vêm do conjunto completo do estudante (`filtros`) e o cálculo é refeito no
  servidor com os filtros escolhidos — a tela não recalcula porcentagem.
- **Questionários**: o antigo **Relatório de questionários** virou o bloco
  **Questionários** desta seção (`relatorios/QuestionariosConteudo.svelte`,
  montado por `DiagnosticoDiscente.svelte`): tentativas por curso e
  questionário e o acerto de cada questão, de `questionarios::resultados()` pela
  ação `questionarios_relatorio`.
  O bloco usa **todas** as tentativas do estudante, sem os filtros acadêmicos
  da seção. O item **Relatório de questionários** saiu da sidebar e a chave
  `rel_questionarios` saiu da matriz: as operações `questionarios_*`,
  `diagnostico_*` e `cognitivo_*` seguem a chave **`rel_neuro`**
  (`autorizacoes::OPERACOES`), porque agora são blocos do relatório; as chaves
  `rel_diagnostico`/`rel_cognitivo` saíram do catálogo da matriz.
- **API**: `diagnostico_usuarios` e `diagnostico_relatorio` (leitura, `view`).
- **CSV**: é relatório, **não** entidade de `csv::ENTIDADES`: a exportação é
  feita na tela pelo `baixarCsv` de `lib/csv.ts` (como a TRI), uma linha por
  porcentagem (`Curso;Projeto pedagógico;Unidade didática;Tipo;Item;Ocorrências;Percentual`),
  com os filtros atuais.
- **Eventos**: cada evento da unidade abre no próprio lugar (`<details>`) com a
  **presença** do estudante na lista e o **diário de instrução** do dia (título,
  observação, metodologias e fatos observados). Fatos e motivo trazem a
  **sigla** da legenda (fato no formato `SIGLA — nome`) na tela e no CSV do
  diagnóstico. A presença e o diário saem do
  **snapshot** do evento na lista/diário (`eventoid`), não da programação;
  evento que saiu da programação mas está no snapshot entra pela unidade dele.
- **Tela** (`frontend/src/relatorios/DiagnosticoDiscente.svelte`): seletor de
  discente, os três filtros, os indicadores do estudante, os gráficos
  (`BarChart` de presença por unidade e de acerto por função cognitiva e
  `RadarChart` das funções), e, por unidade, os eventos com o detalhe do dia, a
  presença, as metodologias, os fatos observados, as avaliações/quizzes e a
  tabela de funções cognitivas, mais o acerto geral.

### Explorador de competências

- **Atalho do cartão do Relatório** (com `view`) e **seção própria da página do
  Relatório detalhado** (`frontend/src/relatorios/ExploradorFormacao.svelte` com
  `naPagina`), aberta pelo botão do Dashboard e pela sidebar — sem drawer.
  Somente leitura: nada é gravado nem auditado.
- **Grafo expansível** (`@xyflow/svelte`, como o Design): começa nos **cursos
  acadêmicos** e cada nó carrega os vizinhos sob demanda. A cadeia é curso →
  currículo → unidade didática → ementa → conteúdo curricular → **contexto
  ocupacional** → competência (e ocupação); a competência mostra os **perfis por
  competências** e os contextos, e o contexto mostra os conteúdos curriculares dele
  (versão `2026111861`: o conteúdo não se liga mais direto à competência). As colunas do
  mapa seguem essa ordem, da esquerda para a direita. A tela **não tem busca** (o "Buscar no currículo" saiu): o
  recorte é pelos filtros; `explorador_buscar` segue na API sem uso na tela.
- **Service** (`servicos/explorador.php`): `iniciar()`, `expandir($tipo, $id)` e
  `buscar($termo)`, com o mapa `ROTULOS` dos tipos de nó. Cada nó devolve
  `chave` (`tipo:id`), nome, código, descrição, `meta` (tipo do curso, carga
  horária/módulo/período, ...), `selos` (Te/Pr, carga horária) e `expansivel`.
- **Abre expandido**: o primeiro carregamento (e o Recomeçar) usa
  `explorador_tudo` (`explorador::expandir_tudo()`), a expansão em largura de
  `expandir()` a partir dos cursos num pedido só, com as arestas na ordem da
  expansão; acima de
  `LIMITE_TUDO` (800) nós ela para (`truncado`) e os nós restantes mantêm o
  Expandir manual. O arraste dos nós é liberado por padrão e o canvas tem
  **Tela cheia** (`explorador/telaCheia.svelte.ts`). A seção **não tem bottom
  navigation nem Atividades integradoras** (removidas): não recriar.
- **Colunas por tipo**: o mapa é organizado (`organizar()`) em colunas fixas,
  da esquerda para a direita — ocupação, contexto ocupacional, perfil por
  competências, competência, curso, currículo, unidade didática, ementa e
  conteúdo curricular —, cada coluna centrada e ordenada pelo baricentro dos
  vizinhos; refeito ao carregar, expandir e incluir um resultado da busca. O
  card tem alças dos dois lados e a aresta escolhe o lado pela posição.
- **Filtros e destaque**: ocupação, contexto ocupacional, perfil por
  competências, competência, curso, currículo, unidade, ementa e conteúdo
  (na ordem das colunas); cada filtro (e o destaque do nó clicado) mostra o caminho do
  cadastro só por ligações no sentido da cadeia (`NIVEL`), e os filtros se
  restringem entre si.
- **API**: `explorador_iniciar`, `explorador_expandir`, `explorador_buscar`
  e `explorador_tudo` (leitura, `RELATORIOS_COMUM` + chave
  `rel_explorador`, §14).
- **Telas** (`relatorios/explorador/`): o canvas é o `CanvasExplorador.svelte`
  com o card `NoExplorador.svelte`; o app guarda posições, o painel do nó
  selecionado e o modo **Lista** (mesmo grafo em texto, para teclado/mobile).
  Expandir coloca os filhos à direita do pai, sem sobrepor a coluna, e ajusta a
  vista.

### Teoria de Resposta ao Item (TRI)

Camada **Análise de itens (TRI)**, sem painel, página, bundle, seção ou item de
sidebar: o modelo Rasch é o motor do **Perfil cognitivo** (o
painel `PainelTri` foi removido). É leitura sobre o que o plugin já tem: as
tentativas (`tentativas`) e a classificação dos itens (`classificador`).

- **Tabelas** (passo `2026103010`, com `install.xml`):
  `local_gestaoacademica_tri_item` (`questionid`, `quizid` com 0 = conjunto
  global, `modelo`, `a`, `b`, `c`, `thresholds` em JSON, `respostas`,
  `erropadrao`, `infit`, `outfit`, `calibradoem`) e
  `local_gestaoacademica_tri_pessoa` (`userid`, `quizid`, `attemptid`,
  `modelo`, `theta`, `erropadrao`, `nitens`, `calibradoem`) e
  `local_gestaoacademica_tri_medida` (`userid`, `quizid`, `attemptid`,
  `modelo`, `theta`, `erropadrao`, `nitens`, `acertos`, `timeconcluida`,
  `calibradoem`, `usermodified`) — a medida repetida, uma linha por tentativa
  (passo `2026110163`). Índices únicos `questao_quiz_modelo`
  (`questionid, quizid, modelo`), `usuario_quiz_modelo`
  (`userid, quizid, modelo`) e `tentativa_modelo` (`attemptid, modelo`) são a
  regra de unicidade de verdade (§16). `_tri_pessoa` continua sendo a **foto**
  da calibração (a tentativa mais recente por estudante e questionário);
  `_tri_medida` é a **série**: cada tentativa concluída com o seu θ.
- **Serviço** (`classes/local/servicos/tri.php`, porta única):
  `matriz()` monta pessoa × item por `tentativas::lote()`; `calibrar()` faz
  Rasch por estimação conjunta alternada (JMLE), com `b` centrado em zero a cada
  ciclo; `estimar_theta()` dá θ a quem respondeu depois, com `b` fixo;
  `salvar()` grava item e pessoa na mesma transação; `persistir_medidas()`
  estima θ de **cada** tentativa do âmbito com o `b` já calibrado e grava em
  `_tri_medida` (idempotente por `attemptid` + `modelo`, questões lidas em
  blocos de `LOTE_MEDIDAS`); `medidas()` lê a série em ordem cronológica e
  `parametros()`, `thetas()`, `questionarios()` e `prob()` leem o que foi
  gravado.
- **Regras da matriz**: uma tentativa por estudante e questionário (a mais
  recente por `timeconcluida`, com `inicio` e id no desempate) — medida repetida
  do mesmo questionário não entra; dicotomia em 50% da fração
  (`tri::CORTE`); célula `null` é resposta ausente, **nunca** erro, e fica fora
  das somas e da informação.
- **Extremos**: saem da calibração com `valido = false` o item com menos de 10
  respostas válidas (`tri::MIN_RESPOSTAS`), o item com 100% de acerto ou erro e o
  respondente que acertou/errou tudo — acima de duas pessoas e dois itens
  válidos, senão `erro_tri_amostra`. A exclusão é **repetida até estabilizar**:
  tirar o respondente que acertou tudo pode tornar extremo um item (todos os
  respondentes restantes erram), e tirar o item pode tornar extremo outro
  respondente; o extremo do item é contado entre os respondentes válidos, e a
  amostra mínima continua sobre todas as respostas. Com uma passada só, o item
  ficava válido e o `b` disparava (19,7 com erro-padrão 0). `tri::salvar()` apaga
  o parâmetro do item que ficou fora da calibração no mesmo âmbito, para o
  perfil não ler um `b` antigo. Teste: `tests/tri_calibrar_test.php`. Modelo diferente de `rasch` responde
  `erro_tri_modelo`. Sem PHP CLI para smoke, a convergência é conferida na tela
  (b ordenado pela dificuldade observada `p`).
- **API** (§14): `tri_questionarios`, `tri_matriz`, `tri_parametros` e
  `tri_medidas` (série por tentativa, filtros `userid`/`quizid`) com `view`;
  `tri_calibrar` com `manage`, gravando **uma** linha de auditoria na entidade
  `tri` (itemid = `quizid`, 0 no conjunto global) com modelo, itens e pessoas
  gravados, ciclos, convergência, medidas e tentativas — a calibração também
  chama `persistir_medidas()` para o âmbito escolhido. O corpo da matriz não trafega: a
  prévia devolve só contagens e as listas de itens e pessoas.
- **Sem painel, com calibração no relatório**: não há `PainelTri`, item de
  sidebar nem seção de TRI. A calibração vive no cartão **Calibração dos itens
  (TRI)** do **Perfil cognitivo** (`NeuroRelatorio.svelte`), que
  reusa `tri_questionarios`, `tri_matriz` e `tri_calibrar`; o serviço
  (`tri::calibrar()`, `persistir_medidas()`, `parametros()`, `medidas()`) segue
  como porta única. O consumidor da leitura é `perfil_cognitivo::relatorio()`
  (o `b` de cada item e o θ das tentativas para exibição); a **TRI não calibra
  sozinha** ao abrir uma tela — sem `b` gravado, as funções saem “dados
  insuficientes — sem calibração”. Não recriar o painel nem uma
  seção de TRI no Relatório.
- **Privacidade**: `_tri_pessoa` e `_tri_medida` entram em `TABELAS_COM_USERID`
  (θ do estudante); `_tri_item` e `_tri_medida` em
  `TABELAS_COM_USUARIO_MODIFICADOR` (quem calibrar), com metadados
  (`privacy:metadata:local_gestaoacademica_tri_pessoa`/`_tri_item`/
  `_tri_medida`), exportação própria (`privacy:export:tri_thetas` e
  `privacy:export:tri_medidas`, esta com tentativa, θ, erro-padrão, itens,
  acertos e datas) e strings nos dois idiomas. A exclusão do usuário sai pelas
  duas listas; a medida é do estudante e a referência do operador cai junto.
  As respostas em si **não** são copiadas: ficam só nas tabelas do Moodle.

### Painel cognitivo integrado (serviço sem tela)

O cartão **Painel cognitivo** (`paineis/PainelCognitivo.svelte`) saiu do
Relatório: a leitura por função é a do **Perfil cognitivo** (estado × traço,
acima). `classes/local/servicos/cognitivo.php` continua como biblioteca dos
relatórios por estudante — `contexto_por_dia()`/`diarios_por_dia()` (os diários
do estudante por dia), `JANELA_DIAS` (10), `modelo_estado_traco()` (usado pelo
perfil para o traço), `tendencia()`, `residuos_por_marcador()` e
`modelo_contextual()` — e `cognitivo::painel()` segue só para a ação
`cognitivo_painel` (sem tela) e para o fixture `cli/fixtures_cognitivo.php`.
Não recriar o cartão nem uma segunda leitura de indício na tela.

## 17. Acessibilidade

- **Drawer esquerdo (modal)**: `role="dialog"`, `aria-modal="true"`,
  `aria-labelledby` apontando para o `h2` do cabeçalho, `tabindex="-1"`, foco
  inicial no painel e retorno ao gatilho ao fechar. **Focus trap:**
  `lib/foco.ts` (`aprisionarFoco`, usado por todas as telas com drawer) faz
  Tab/Shift+Tab circularem pelos controles do painel e do detalhe, sem sair para
  a página. Não há trap quando um `<dialog>` de confirmação está aberto (ele tem
  o próprio foco).
- **Detalhe (não modal)**: `role="dialog"` + `aria-labelledby`, **sem**
  `aria-modal` e sem backdrop; foco no painel ao abrir, sem prender. Fecha
  somente por Fechar/Esc para não bloquear a navegação do plugin.
- **Resposta de enquete e de lista de presença (Caixas, modal central)**:
  `<dialog class="sys-caixa-dialogo">` nativo com `showModal()`, `aria-labelledby` no
  `h2` do cabeçalho; o foco entra no diálogo, Esc fecha e o foco volta ao botão
  **Responder** que o abriu. Não voltar a abrir a resposta em drawer.
- **Análise (modal central, grupo do cartão do Relatório)**: o detalhe/análise da etapa também usa
  `<dialog class="sys-caixa-dialogo gs-modal-analise">`, não o drawer da direita; o
  `h2` do cabeçalho é o rótulo acessível, Esc fecha e o foco volta ao botão que
  o abriu. O drawer esquerdo da seção continua sendo a navegação entre
  “Em análise” e “Analisadas”. No **informe**, na **aviso** e na **lista de
  presença** o fluxo e o histórico saem do modal: o botão **Detalhes** abre o
  `.sys-painel-direita` não modal (§12), com cabeçalho, `.sys-faixa-escura`,
  mapa do fluxo e histórico; ele fecha só por **Fechar** e **Esc**, e o Esc em
  camadas fecha primeiro ele e depois a lista.
- Estados com `aria-current="step"` (etapas do assistente) e
  `aria-current="page"` (aba ativa da sidebar), `aria-busy` (carregando),
  `role="status"`/`role="alert"` para mensagens, `aria-label` nas listas,
  seletores e mapas.
- Esc fecha diálogos e drawers; no assistente, fecha primeiro o detalhe e
  depois o drawer esquerdo; na Caixa, fecha o modal de resposta. O backdrop do
  drawer esquerdo também fecha.
- Todo controle interativo alcançável por teclado, com foco visível; a sidebar
  só de ícones expõe o rótulo em `aria-label` e tooltip em `data-dica` — a
  regra de camada do tooltip está na §12 e a armadilha na §21.
- O **Fechar** do drawer fica no canto superior direito do cabeçalho, dentro da
  faixa escura, com nome acessível ("Fechar"), foco visível e sem cobrir o
  título; não usar um "X" sem rótulo.
- Proibido `window.confirm`/`window.alert` (§8).

## 18. Idioma e estilo de código

- **Português do Brasil** nas strings de usuário (`lang/pt_br/`) com espelho em
  `lang/en/`; prefixos por assunto (`sec_`, `atalho_`, `empty_`, `erro_`,
  `privacy:`).
- Comentários em português explicando **o porquê**, especialmente nos pontos que
  já causaram bugs (foco do drawer, cache do requirejs, colisão de chunks,
  `require_once` do config).
- Svelte 5 com `lang="ts"`; tipos exportados de `*/types.ts`; helpers de domínio
  compartilhados em `frontend/src/lib/`; componentes de domínio separados por
  pasta da seção e reutilizados entre telas.

## 19. Build e ferramentas

```bash
cd frontend
npm install                 # primeira vez
npm run typecheck           # svelte-check
npm run build               # os três modos, em sequência
npm exec -- vite build --mode caixas
npm exec -- vite build --mode gestao
npm exec -- vite build --mode relatorios
```

- Um `--mode` por execução. O resultado (`amd/build/<secao>.min.js` + `.min.css`)
  **é versionado**: o Moodle não compila nada em produção.
- Rebuildar sempre que mudar `src/` ou `styles/theme.css`.
- Após gerar arquivos: `chgrp www-data -R .` e `chmod g+s` nos diretórios.
- O CSS do bundle é servido como arquivo estático (`shell::require_css()`), fora do
  `jsrev` do requirejs: a URL leva `?v=<data do arquivo>` para o navegador não
  reaproveitar o CSS antigo depois de um rebuild. Não tirar o parâmetro.
- **Nunca** servir `styles/theme.css` por `$PAGE->requires->css()`: é a fonte do
  Tailwind (`@import "tailwindcss"; @plugin "flowbite/plugin"`), não CSS pronto. O
  navegador resolveria os `@import` relativos e daria 404 em
  `styles/tailwindcss/*`. O CSS do tema chega **só** pelo bundle compilado.

## 20. Verificação (antes de dizer que está pronto)

**Quem verifica o quê:** o agente de IA faz a verificação de **código** (§19 e a
lista abaixo); a verificação **no navegador** — clicar nas telas, abrir drawers e
modais, teclado/foco, fluxo ponta a ponta pela interface — é do **usuário**. O
agente não abre o navegador, não loga e não anuncia como verificado o que só é
possível conferir na interface: entrega a lista do que precisa ser conferido no
navegador e registra isso como pendência visível.

Verificação de código (agente), com os comandos de §19:

- `php -l` sem erros nos arquivos alterados;
- `npm run typecheck` sem erros/avisos e bundle rebuildado;
- `upgrade.php` + `purge_caches.php` + limpeza de `localcache/requirejs`;
- `get_config('local_gestaoacademica', 'version')` igual ao `version.php`;
- assets `amd/build/<secao>.min.{js,css}` em HTTP 200 (sem proxy) e o bundle sem
  referência a `process`;
- hook de navegação e capability conferidos;
- smoke por CLI quando a regra mudar (validação, persistência, cascata);
  o painel e o perfil cognitivos têm fixtures próprias, que criam estudantes,
  curso, quiz, tentativas, agenda e diários com fatos e metodologia e imprimem,
  de um estudante, o painel (`cognitivo::painel()`) e o perfil
  (`perfil_cognitivo::relatorio()`/`::evidencias()`, a categoria de cada função
  e o drill-down): `php local/gestaoacademica/cli/fixtures_cognitivo.php`
  (`--alunos=N`, `--aulas=N`, `--limpar`). As avaliações da aprendizagem têm
  `cli/fixtures_avaliacoes.php` (dez registros com sigla, ementas e modalidades,
  `--limpar`), para conferir a lista, o detalhe e o Livro de notas. Novas
  tentativas finalizadas nos quizzes dos discentes de teste (`discente.teste*`)
  saem de `cli/fixtures_tentativas.php` (`--tentativas=N`, `--datas=…`,
  `--periodo=início,fim` — um quiz por dia, em rodízio, criando também a
  primeira tentativa de quem está inscrito —, `--quizzes=ids`, `--limpar` apaga
  as tentativas 2+), pela API do quiz — nota, nota do quiz e
  livro de notas do Moodle ficam corretos. Ele também semeia **listas de
  presença** (uma por aula, P/A com motivo de ausência) e **pareceres do
  perfil**, para o bloco Diagnóstico discente e o bloco de parecer saírem com
  dados. O script limpa o que criou antes de recriar e marca tudo com
  `[FIXTURE]`/`gfixcog_`; **não** usar em site com dados reais de estudantes —
  o fixture grava no banco do site.

Verificação no navegador (usuário): navegação, drawers e modais, camadas e
foco, telas responsivas, mensagens e o fluxo completo com as permissões reais.

Testes smoke usam **fixtures isoladas** (CLI ou AJAX) e os bundles compilados;
nunca dados pessoais reais. `cli/fixtures_cognitivo.php` gera questões de
múltipla escolha com **quatro alternativas** (gabarito em `questão % 4`), além
das tentativas, diários e da calibração — é com elas que o detalhe do item do
drill-down de evidências é conferido (`classificador::questao()`); Fluxos com permissão por papel exigem validação
manual após a atualização — registrar como pendência visível, não como
verificado.

## 21. Armadilhas já encontradas

| Sintoma | Causa | Correção |
|---|---|---|
| `Failed opening required '/ddllib.php'` | `require(config.php)` reexecutado | usar `require_once` |
| 404 em `styles/tailwindcss/theme.css` | `theme.css` (fonte) servido cru | carregar só `amd/build/*.min.css` |
| App não monta após alteração | bundle não recompilado / cache do requirejs | rebuild + `purge_caches` + limpar `localcache/requirejs` |
| CSS do kit ausente na página | `shell::require_css()` chamado depois do `header()` | chamar antes de `$OUTPUT->header()` |
| Colisão de classes do Moodle | classe do kit sem prefixo | sempre `sys-*` |
| Página inteira aparece dentro de um drawer encostado à esquerda | contêiner do `shell::open_panel()` com `class="sys-painel"`, que é o drawer fixo | o contêiner usa `sys-conteudo`; `sys-painel` só no drawer (§12) |
| Caixa de diálogo aparece aberta ao carregar a página | `<dialog>` com regra de tema (`display: block`) vencendo o `display: none` do navegador para o diálogo fechado | `.sys-caixa-dialogo:not([open]) { display: none; }` (§6) |
| `init` não exportado | múltiplas entradas no mesmo build | um `--mode` por build |
| Consulta a `mdl_role_capabilities` falha | nesta instalação a coluna é a string `capability`, não `capabilityid` | ajustar a query |
| Tooltip da sidebar fica atrás do seletor de arquivo no Upload em massa | `::after` sem `z-index`/contexto de empilhamento e conteúdo posterior pinta por cima | dar `z-index` ao tooltip e contexto ao item; conferir contra `input#gs-csv` |
| Botão Fechar fica ao lado da faixa escura, fora do cabeçalho | cabeçalho em `flex` + `space-between` com o botão como coluna separada | faixa com largura total e Fechar absoluto no canto direito, dentro da faixa, com `z-index` |
| Coluna criada pelo upgrade nasce anulável e sem default | `XMLDB_NOTNULL` passado como 4º argumento de `xmldb_field` (posição de `unsigned`) | usar `(nome, tipo, precisão, null, XMLDB_NOTNULL, null, default, previous)`; conferir com `get_columns()` |
| `ddldependencyerror` ao alterar campo | campo participa de índice único | dropar o índice, alterar o campo e recriar o índice |
| Mesma pessoa em duas tarefas da mesma enquete quebra ao concluir a segunda | a caixa tem uma linha por (enquete, usuário, caixa) e a entrada seria convertida em `arquivamento` duplicado | se já existe a linha `arquivamento`, apagar a `entrada` em vez de atualizar |
| Enquete concluída some da Caixa de saída do responsável | `concluir_etapa` move a entrada para `arquivamento` e `listar(saida)` filtrava só `caixa = saida` | a saída consulta `caixa IN (saida, arquivamento)` e agrupa uma linha por enquete |
| Formulário da lista de presença “salta”/rola ao marcar P ou A | `input type=radio` visualmente escondido recebia o foco e o navegador rolava até ele no container com rolagem | marcar com botões (`role="radio"` + `aria-checked`), sem input oculto; o foco fica onde foi clicado |
| Usuários da turma/subturma não acompanham os vínculos escolhidos | carga só no `onMount`, sem reação à troca de grupos/turmas | `$effect` sobre `groupids`/`turmaids` chamando `usuarios_grupos`/`usuarios_turmas`, sem botão de carregar |
| Detalhes de enquete/modalidade mostra “Tipo ou modalidade inexistente” (ou outro cadastro) | `DetalhesDrawer` mandava `entidade: 'tipo'` fixo para tipo, modalidade e enquete, e `enquete_detalhar` busca na tabela da entidade pedida | enviar a entidade real (`enquete`, `modalidade` ou `tipo`; o informe (`Informe_`) usa `enquete`, a mesma `_enquete`) |
| Detalhe para de responder (não rola, não clica) quando aberto a partir de um `<dialog>` modal | o `.sys-painel-direita` ficou **fora** do `<dialog>`; com `showModal()` tudo o que está fora da top layer fica inerte | manter o detalhe como filho do próprio `<dialog>` (é `position: fixed`, então continua abrindo na direita, por cima) |
| Gestor abre a Análise e recebe “Esta enquete não está em sua caixa de entrada” | `caixa_historico` autorizava só por linha de caixa ou etapa do próprio usuário | `caixa_historico` recebe `vertudo` (`capabilities::can_manage()`), como `analise_listar`/`analise_resultado` (§15) |
| PDF do relatório sai em branco quando o documento impresso é de outro componente (ex.: fichas do “Relatório em PDF”) | a regra de impressão `.gs-relatorio-impressao *` do `RelatoriosPainel` é escopada (`:where(.svelte-…)`) e só devolve a visibilidade aos elementos do próprio componente; o resto fica no `visibility: hidden` de `body *` | `.gs-relatorio-impressao :global(*)`; e para a página deitada usar `@page` montado só durante a impressão (`<svelte:head>` no componente), não página nomeada (`page:` força quebra e pode abrir com página vazia) |
| PDF do “Relatório em PDF” com blocos repetidos e páginas em branco | impressão por `visibility`: os outros `.gs-relatorio-impressao` da página também aparecem (sobrepostos, `position: absolute`) e o que fica escondido continua ocupando altura | o documento vai para o fim do `<body>` (`use:portal`, `lib/portal.ts`) e, com a marca `body.gs-imprimindo-fichas` (posta antes do `print()` e tirada no `afterprint`), todo o resto sai com `display: none` — a impressão leva só as fichas |
| PDF do card **Relatórios** (enquetes) e do **Relatório em PDF** do diário de rotina sai em branco ou com a 1ª folha vazia | a regra de impressão dependia da marca `gs-imprimindo-fichas`, que o `RelatoriosPainel` tira no `afterprint`, e o documento era apagado nesse evento: a pré-visualização montada depois pegava a página sem a marca (o Moodle invisível empurra o documento) ou sem o documento | a regra vale pela presença do documento (`body:has(> .gs-pdf-enquetes-doc)` / `.gs-pdf-rotinas-doc`), ele fica `position: absolute; top: 0` e só é descartado na próxima interação, numa nova exportação ou ao fechar o card |
| Ao editar, o `<select>` da modalidade de fluxo abre vazio | `fluxo_tipo_listar` devolve `id` em texto (`"197"`) e o formulário guarda o `tipoid` como número: o `bind:value` compara estritamente | `<option value={Number(tipo.id)}>` nos selects de id |
| Cronograma de aprendizagem (e listas de eventos) mostra o evento um dia antes (01/11 aparece em 31/10) | o dia da programação é a meia-noite do **site** (Europe/London) e a tela formatava o timestamp no fuso do navegador (UTC−3: 21:00 do dia anterior) | `shell::mount()` passa `fusoSite` (`core_date::get_server_timezone()`) e `montarApp` o registra (`definirFusoSite`); a tela usa `dataDoCalendario(datacalendario, ts)` (quando o serviço devolve `datacalendario`), `dataDoDia(ts)`, `isoNoFusoSite(ts)` e `diaDoEvento(evento)` de `lib/datas.ts`/`plano/tipos.ts`, que formatam no fuso do site; nunca `dataCurta(evento.data)` num dia de programação |
| Botão do relatório mostra “Detalhes <título>” (e os cabeçalhos “Selecionar”/“Ações” aparecem) | `.gs-oculto` definido no `<style>` do `RelatoriosPainel` sem `:global`: o Svelte escopa a regra e ela não chega aos `paineis/*.svelte` | a regra é `:global(.gs-oculto)` no `RelatoriosPainel`; classe usada em componente filho precisa de `:global` (ou da classe do tema) |

## 22. Checklist de alteração

- [ ] `menu.php` atualizado (se houver seção/view nova)
- [ ] Strings nos dois idiomas
- [ ] `version.php` elevado com comentário
- [ ] `php -l` + `npm run typecheck` + bundle rebuildado (§19)
- [ ] `upgrade.php` + `purge_caches.php` + requirejs (§20)
- [ ] Fila de tarefas do tipo validada (análises em ordem, arquivamento único e por último)
- [ ] Fluxo ponta a ponta exercitado (resposta → etapas → arquivamento) quando a regra mudar
- [ ] Mapa do fluxo conferido nos seis lugares (Detalhes da Gestão,
  Detalhes da Caixa, Análise e Arquivo — grupos do cartão do Relatório —,
  Relatório de informe e Relatório de registro): origem + etapas
  na ordem, responsável, selo (Concluída/Etapa atual/Aguardando), estado vazio,
  rolagem horizontal — **sem pareceres** e **sem nomes para respondentes na
  Caixa** (§12)
- [ ] Lista de Análise mostra a enquete para **todo** responsável por etapa de
  análise (atual, futura ou já concluída por ele), com “Em análise”/“Analisada” corretos
- [ ] Com `manage`, Análise e Arquivo listam e abrem **todas** as enquetes da
  modalidade (sem parecer/conclusão fora da etapa) e o **histórico** de qualquer
  registro abre mesmo sem caixa/etapa do usuário; sem `manage`, só as do usuário
- [ ] Botão **Detalhes** com `manage` onde é da gestão (Caixa, listas de
  Cadastrados, Arquivo) e **de leitura** no Relatório (quatro modalidades +
  respostas) e na Análise das quatro modalidades; sem ele o resto da tela
  continua funcionando
- [ ] Relatório de modalidade em **modal central**, com o detalhe da direita
  como filho do `<dialog>` (senão fica inerte), Esc em camadas (detalhe e depois
  o relatório), Fechar/fundo devolvendo o foco ao atalho
- [ ] Gestão: home com **Cadastros e Currículo à esquerda e Serviços à direita**, separados por divisor vertical, os
  atalhos abrindo o mesmo drawer e a sidebar de cada fluxo coerente com
  as seções disponíveis (Upload em massa em unidades, currículo e cursos;
  Arquivo só em unidades e fora dos atalhos de Ementa e Conteúdo curricular;
  Acesso só nos cinco serviços; Design e Arquivo escondendo as etapas; lista de
  cadastrados embutida no fim do Novo, paginada de 5 em 5; **Aviso**, **Enquete** e **Informe**
  com etapa única, ao lado dos atalhos **Modalidade de aviso**, **Modalidade de enquete** e **Modalidade de informe**); os cadastros de base com um atalho por
  cadastro (grupo, turma, subturma, setor, ocupação, contexto
  ocupacional, quadro, especialidade, certificação, competência, perfil por competências,
  função cognitiva, **modalidade de fluxo, check-list e legenda**), cada um
  abrindo a etapa única do seu cadastro (Legenda_, com as checkboxes de motivo de
  ausência e fato observado), separado do **Informe** (etapas Modalidade de informe e Informe, com os campos da modalidade — textarea ou input — obrigatórios no formulário)
- [ ] Itens avaliativos (drawer próprio: classificador e upload das relações), com a
  relação das questões às funções cognitivas e à importação em massa do CSV
- [ ] Páginas e hook de navegação verificados (sem página principal: as três
  seções com o menu horizontal e o item do menu do Moodle levando à Caixa)
- [ ] Autorizações: matriz por perfil, padrão sem linha gravada e ponte de
  leitura de `autorizacoes::OPERACOES` conferidos (§15)
- [ ] Designação: vigência (término inclusivo) habilitando os eventos e
  definindo o perfil de acesso (§16)
- [ ] Drawers conferidos na tela: fechamento por backdrop/Fechar/Esc, camadas
  independentes (esquerda e direita), Tab preso por `aprisionarFoco` e **retorno
  de foco ao gatilho** (§12/§17) — inclusive o histórico da Caixa, que volta ao
  botão "Detalhes" (ou ao painel aberto)
- [ ] Verificação de código feita pelo agente (`php -l`, typecheck, build,
  upgrade/purge, assets e smoke) e a **pendência de conferência no navegador**
  entregue ao usuário, com a lista do que abrir e testar (§20)
- [ ] Nenhum CSS-fonte servido cru, nenhum hex solto, nenhum `window.confirm`

## CI e liberação (GA-13)

- O workflow `.github/workflows/quality.yml` é a validação automatizada do
  pacote: typecheck/build dos três bundles e verificação de que `amd/build`
  corresponde às fontes, sintaxe PHP, Moodle Plugin CI, PHPUnit e Behat em
  Moodle 4.5 e 5.3 com MariaDB/PostgreSQL.
- O roteiro de release e ensaio de upgrade/restauração está em `RELEASE.md`.
  Não promover maturidade sem jobs verdes e ensaio documentado em clone
  representativo; `MATURITY_STABLE` declara prontidão para produção, não apenas
  existência de testes.
