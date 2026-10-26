# AGENTS.md — local/gestaoacademica

Padrões obrigatórios para qualquer nova implementação ou alteração no plugin
`local_gestaoacademica` (Moodle 4.5+).

---

## 1. Estado atual e escopo

O plugin tem **seis seções implementadas de ponta a ponta**. O que existe hoje:

- **Página principal** (`index.php`): grade de cartões das seções, um cartão por
  seção acessível, com título, descrição e o tile quadrado rotulado (7,5rem,
  ícone e nome de ação) que navega para a seção. O item raiz do menu principal
  aponta para ela. O cartão de **Análise** monta o drawer ali mesmo, sem trocar
  de página.
- **Dashboard** (card do **Relatório**, sem seção própria): painel executivo em
  **card da página de Relatório**, logo abaixo do divisor que separa os atalhos
  (acima) do painel (abaixo), com KPIs globais, gráficos (volume por modalidade,
  taxa de resposta das enquetes, fluxos por etapa, carga horária por curso,
  eventos por dia da semana e distribuição de presença), atalhos para os
  relatórios de cada modalidade (`relatorio.php?modo=...`, que já abre a
  modalidade), tabela curta de fluxos pendentes e alertas. O seletor de período
  (7/30/90/365 dias ou tudo) e a atualização automática de 30s alimentam-se do
  endpoint único `dashboard_resumo`, que agrega os mesmos `relatorios::resumo_*`
  das telas de Relatório. É o único app montado como **filho** de outro
  (`src/relatorios/dashboard/` dentro de `RelatoriosPainel.svelte`), sem bundle,
  página ou seção próprios.
- **Gestão de serviços** (`gestaoservicos`): implementação real com tabelas
  próprias, CRUD de grupos/turmas/subturmas, estrutura organizacional
  (setor/cargo/vínculo), enquetes (tipo/modelo/enquete), informes (tipo/informe
  com anexo opcional), competências, perfis e funções cognitivas (tipo de
  competência TCMP, competência COMP, perfil PEFL, tipo de função TFCG e função
  cognitiva FCOG) e funções e contextos (função operacional
  FOOP e contexto de emprego CXEP), programação (tipo de agenda TAGD, agenda
  AGDA, modelo de horário MHRO e a programação com dias e eventos) e publicações
  (tipo TPBL, modelo MPBL com template e slots tipados e publicação PBLC), drawer,
  assistente em etapas, lista de  cadastrados, upload/exportação CSV, detalhe somente leitura, APIs
  assíncronas e o **Classificador de itens avaliativos** (banco e categoria de
  questões do Moodle, lista por todas/pendentes/classificadas, enunciado com
  alternativas e gabarito e as relações da questão com até **quatro funções
  cognitivas** e até **quatro conteúdos de aprendizagem** em
  `local_gestaoacademica_classificador_relacao`, `tiporelacao` =
  `funcao`/`conteudo`; a seção é **somente leitura sem manage** e não tem CSV).
  O **tipo de
  enquete**, o **tipo de informe** e o **tipo de publicação** definem a fila de
  tarefas do fluxo (análises em ordem e a tarefa de arquivamento, obrigatória,
  por último), cada uma com um responsável — não há mais cargo, analistas ou
  arquivistas no tipo.
- **Gestão curricular** (`gestaopedagogica`): três atalhos — **Nova unidade
  curricular** (tipo TUCR, unidade UCLR, ementa
  EMTA, tipo de conteúdo de aprendizagem TCAP e conteúdo de aprendizagem ELCR,
  com a seção **Arquivo** que importa o documento padrão `.odt` da unidade),
  **Novo currículo** (tipo de módulo TMOD,
  tipo de período TPER, currículo CCLO, vínculos da unidade curricular com
  carga horária/módulo/período/cursos e os pré-requisitos por vínculo, tipo de
  avaliação TAVA e avaliação AAPR) e **Novos cursos e projetos pedagógicos**
  (tipo de curso TCSO, curso CRSO, projeto pedagógico PPCS e o vínculo do
  curso com projeto, currículo, perfil de egresso, turmas e especialidades).
  Cada etapa tem formulário, lista de cadastrados, detalhe somente leitura e
  exclusão confirmada. As etapas com entidade em `csv::ENTIDADES` (§16) têm
  exportação CSV e upload em massa próprios, incluindo informes,
  especialidades, competências/perfis, funções/contextos, programação e
  publicações; lista de presença, currículo, cursos e projetos **não** têm CSV.
- **Caixas** (`caixas`): caixa de entrada/saída por usuário, resposta de
  enquete com validação do modelo, histórico simples de movimentações e **mapa
  do fluxo** no drawer Detalhes (sem pareceres). No topo, logo abaixo do
  cabeçalho da página, o card **Boletim** lista as publicações arquivadas. Depois
  da resposta a enquete caminha pela fila de tarefas do tipo. O fluxo completo
  está na §11.
- **Relatório** (`relatorios`): quatro atalhos — **Relatório de enquetes**,
  **Relatório de informe**, **Relatório de publicação** e **Relatório de lista
  de presença**. Cada um abre o mesmo drawer restrito à sua modalidade, com
  **filtro por tipo** e por situação. O de enquete traz o resumo por enquete
  (situação, enviados, respondidos, pendentes e taxa) e as respostas obtidas; o
  de informe lista os informes existentes (tipo, recebido em, etapa atual,
  situação e pareceres); o de publicação mostra o texto renderizado e o de lista
  de presença, eventos, estudantes e etapa atual. O resultado consolidado de
  cada um (enquete: estatísticas e gráficos por questão; informe, publicação e
  lista de presença: identificação, conteúdo, mapa do fluxo e pareceres) abre no
  **drawer da direita**, com pareceres, CSV, impressão e auditoria, como o
  detalhe do Arquivo (§12). `relatorio_listar` devolve `respostas`, `enquetes`,
  `informes`, `listas` e `publicacoes`; o detalhe do informe usa
  `informe_detalhar`, o da lista/publicação usa `relatorio_registro`, e a trilha
  vem das entidades `informe`, `lista_presenca` e `publicacao`. A página traz
  ainda o card do **Dashboard** abaixo do divisor dos atalhos (ver o primeiro
  item desta lista).
- **Análise** (`analises`): quatro atalhos no cartão da seção — **Análise de
  enquete**, **Análise de informe**, **Análise de publicação** e **Análise de
  lista de presença**. Cada um abre o
  mesmo drawer restrito à sua modalidade, com os registros em que o usuário tem
  **alguma** etapa de análise — a atual, as futuras e as já concluídas por ele —,
  separados em “Em análise” e “Analisadas” no menu lateral; resultado
  consolidado, histórico de etapas e conclusão da etapa com parecer (opcional
  na lista de presença). Nas modalidades **informe**, **publicação** e **lista de
  presença** cada linha tem dois botões: **Análise** abre o modal central com o
  que é preciso para analisar (código, descrição, anexo do informe, conteúdo da
  publicação, eventos/presenças da lista, quem enviou, etapa atual e
  responsáveis pelas etapas) mais pareceres e conclusão; **Detalhes** abre o
  drawer da direita com cabeçalho, mapa do fluxo e histórico de movimentações.
  A **enquete** mantém um único **Detalhes**, que abre o modal com tudo.
- **Arquivo** (`arquivo`): quatro atalhos — **Arquivo de enquete**, **Arquivo de
  informe**, **Arquivo de publicação** e **Arquivo de lista de presença** —,
  cada um com os registros da sua
  modalidade cuja etapa de arquivamento atual é do usuário, separados em
  pendentes e arquivadas no menu lateral, com finalização
  (`arquivadaem`/`arquivadapor`). Arquivar encerra o fluxo daquele registro e,
  na publicação, a coloca no **Boletim** de Caixas. A lista de presença tem lista
  própria: não aparece no **Arquivo de enquete** nem na **Análise de enquete**.

As seções 9 e 10 (confirmação sem senha e auditoria com cadeia SHA-256) estão
**implementadas**. A confirmação de gravação usa o `DialogoConfirmacao.svelte`
compartilhado e **não pede senha**; a trilha de auditoria fica na tabela
`local_gestaoacademica_auditoria` (§10). Não existe `assinatura.php` nem
`FlowMap.svelte`: não recriar esses arquivos nem reintroduzir senha/assinatura.
O mapa do fluxo daqui é o `lib/MapaFluxo.svelte` (§12), port do FlowMap com
utilitários Tailwind — arquivo próprio, não o `FlowMap.svelte` do divisaodeensino.

## 2. Arquitetura geral

- Frontend em **Svelte 5 + TypeScript + Tailwind CSS v4 + daisyUI 5**,
  empacotado pelo Vite em `frontend/`.
- Uma **entrada de bundle por seção com app** (`frontend/vite.config.ts`,
  `entries`): são **seis modos** — `caixas`, `gestaoservicos`, `gestaopedagogica`,
  `arquivo`, `relatorios` e `analises`. Compilar com
  `npm exec -- vite build --mode <nome>` (ou `npm run build`, que roda os seis em
  sequência) — **um modo por build**; múltiplas entradas no mesmo build quebram a
  exportação do `init`.
- O bundle vira módulo AMD autocontido em `amd/build/<nome>.min.js`
  (+ `<nome>.min.css`), carregado pelo Moodle via `js_call_amd()` com a função
  exportada `init(config)`.
- Páginas PHP **nunca** montam markup do app: apenas chamam
  `local_gestaoacademica\local\shell::mount('<nome>', $config)` e
  `shell::require_css('<nome>')` **antes** de `$OUTPUT->header()`, e imprimem o
  painel com `shell::open_panel('<containerid>', $attrs)`.
- `styles/theme.css` é a **fonte única do padrão visual**; cada bundle o importa
  pelo respectivo `src/<app>/app.css`. Não duplicar CSS de tema nos componentes.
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
├── index.php                   # PÁGINA PRINCIPAL (grade de cartões)
├── caixas.php  gestaoservicos.php  gestaocuricular.php
├── arquivo.php  relatorio.php  analise.php   # uma página por seção
├── ajax/api.php                # ações assíncronas de todas as seções
├── ajax/upload.php             # rascunho do anexo do informe (multipart)
├── ajax/arquivo.php            # análise do ODT da unidade curricular (multipart, só lê)
├── lib.php                     # pluginfile do anexo do informe
├── db/
│   ├── access.php              # capabilities
│   ├── install.xml             # schema (serviços, enquetes, tarefas/etapas, caixas, pareceres, auditoria)
│   ├── upgrade.php             # passos incrementais novos; sem migrações históricas
│   └── hooks.php               # primary_extend → navigation_callbacks
├── classes/
│   ├── local/
│   │   ├── menu.php            # FONTE ÚNICA de seções, URLs e rótulos
│   │   ├── navigation_callbacks.php  # item no menu principal
│   │   ├── capabilities.php    # can()/can_view()/can_manage(), guards
│   │   ├── auditoria.php       # trilha encadeada SHA-256 (§10)
│   │   ├── shell.php           # mount/require_css/open_panel
│   │   ├── page.php            # set_up()/set_up_home(), heading()/home_heading(), home_shortcut()
│   │   └── servicos/           # comum.php (rotinas compartilhadas), gestor.php (CRUD),
│   │                           # usuarios.php, csv.php, enquetes.php, informes.php,
│   │                           # estrutura.php, especialidades.php, competencias.php,
│   │                           # funcoes.php, unidades.php, unidade_arquivo.php, curriculos.php,
│   │                           # projetos.php, cursos.php, tarefas.php,
│   │                           # programacao.php, publicacoes.php,
│   │                           # caixas.php, relatorios.php (serviço),
│   │                           # dashboard.php (painel executivo),
│   │                           # classificador.php (itens avaliativos)
│   └── privacy/provider.php    # metadados, exportação e exclusão (§16)
├── lang/pt_br/  lang/en/       # strings espelhadas
├── styles/theme.css            # FONTE do padrão visual (não servir cru)
├── styles/page.css             # CSS puro: esconde #page-header h1/h2
├── frontend/
│   ├── vite.config.ts          # uma entrada por --mode
│   └── src/
│       ├── lib/                # tipos, mount, foco (focus trap), calendário do mês
│       │                       # (calendario.ts + CalendarioMes.svelte) e demais compartilhados
│       ├── caixas/             # main.ts + app.css + CaixasEnquete.svelte
│       ├── gestaoservicos/     # app do drawer, wizard, lista, detalhes, upload, competências/perfis, funções/contextos, programação e publicações
│       ├── gestaopedagogica/   # unidades, currículo e cursos
│       │   └── mapa/           # design da unidade curricular em Svelte Flow (§12)
│       ├── relatorios/         # main.ts + app.css + RelatoriosPainel.svelte
│       │   └── dashboard/      # card do Dashboard: KPIs, gráficos, atalhos, pendentes e alertas
│       ├── analises/           # main.ts + app.css + AnalisesEnquete + DialogoParecer
│       └── arquivo/            # main.ts + app.css + ArquivoEnquete.svelte
└── amd/build/                  # BUNDLES COMPILADOS (versionados)
```

## 4. Menu, seções e menu interno

- `classes/local/menu.php` é a **fonte única das seções, URLs e rótulos**.
  Nunca construir links ou menus fora dela (`menu::sections()`, `menu::url()`,
  `menu::page_slug()`, `menu::label()`, `menu::description()`).
- **Não existe menu horizontal de abas.** O `div .gestaoacademica-tabs`,
  `menu::render()` e o CSS correspondente foram **removidos**: a navegação entre
  seções é feita apenas pelo menu principal do Moodle (hook `primary_extend`).
  Não recriar abas, `nav-tabs` nem markup equivalente nas páginas.
- Rótulos e strings vêm de `lang/pt_br/` (+ espelho em `lang/en/`):
  `sec_<secao>`, `sec_<secao>_desc`, `empty_<secao>`, `atalho_<secao>`, `home`,
  `pluginname`. Toda string nova vai nos **dois** pacotes.
- O item do menu principal é criado por
  `navigation_callbacks::add_to_primary_navigation()` via hook
  `\core\hook\navigation\primary_extend` (`db/hooks.php`). O nó raiz aponta
  para a página principal (`menu::home_url()`) e cada subitem para
  `menu::url($secao)`. Os subitens aparecem conforme `capabilities::can_view()`,
  `can_analyse()` e `can_archive()`, e a página reforça as mesmas regras em
  `page::set_up()`/`set_up_home()` — menu e guarda de rota nunca devem discordar.
- Detalhes, formulários e a caixa de saída vivem em **drawers** (estado do
  app), não em URLs próprias: a página da seção é o único endereço e não existe
  parâmetro `?view=`.
- A seção **Análise** mantém a chave interna `analises` (strings `sec_analises`,
  bundle `analises`) e é servida pela página `analise.php`: `menu::url()` resolve
  o nome do arquivo por `menu::page_slug()`. Não renomear a chave nem recriar
  `analises.php`.
- A Caixa é seção própria (`caixas.php`, chave `caixas`), liberada para
  qualquer usuário logado; não existem redirecionamentos de `inbox`/`outbox`.
- Menu, cartões da Principal e guardas de rota usam os mesmos helpers
  (`capabilities::can_view()`, `can_analyse()`, `can_archive()`), para que menu
  e página não divirjam.
- O **Dashboard** não é seção: é um card da página de **Relatório**, abaixo do
  divisor dos atalhos. Os atalhos dele apontam para
  `relatorio.php?modo=<enquete|informe|publicacao|lista_presenca|programacao|curso>`;
  o parâmetro é validado na página e o Relatório já abre na modalidade pedida.
  Sem o parâmetro, o Relatório continua abrindo na grade de cartões.
- **O classificador de itens avaliativos é um fluxo da Gestão de serviços**
  (atalho abaixo do divisor dos cadastros de base, ao lado dos catálogos que ele
  usa): a seção não tem sidebar nem etapas, e usa o drawer largo.

**Receita para adicionar uma seção**

1. Constante + entrada em `menu::sections()`.
2. `src/<secao>/main.ts` + `app.css` (com `@import '../../../styles/theme.css';`)
   e a entrada em `frontend/vite.config.ts`.
3. `<secao>.php` copiando o par `caixas.php`/`arquivo.php`.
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
- A **página principal** não tem app Svelte: `index.php` chama
  `page::set_up_home()`, `page::home_heading()` e monta a grade à mão; cada
  atalho vem de `page::home_shortcut($section)`. Os cartões são navegação
  renderizada no PHP (nunca montar link de seção fora de `menu::url()`).
- O cabeçalho do kit (`page::heading()`, e `page::home_heading()` na
  principal) é a única parte de markup fora do app. Ele é impresso **logo
  depois de `$OUTPUT->header()` e antes de `shell::open_panel()`**, nunca dentro
  do bundle. Emite, nesta ordem: `h1` e `p.sys-muted` — a ordem do DOM é a
  ordem visual (§6). Não há parágrafo com o nome da área acima do título,
  nem abas ou segundo menu na página.
- `page::set_up()`/`set_up_home()` carregam `styles/page.css`, que esconde o
  título duplicado do Moodle (`#page-header h1`/`h2`) nas telas do plugin. O
  título da aba continua vindo de `$PAGE->set_title()`.

## 6. Padrão visual (kit UI001)

Referência: `styles/theme.css`. A camada de componentes é o **daisyUI 5 sobre
Tailwind CSS v4**, com o **prefixo `sys-`** e o tema único `sys` (cores do kit em
`@plugin "daisyui/theme"`). O prefixo é obrigatório: o Bootstrap/Boost do Moodle
também tem `.btn`, `.card`, `.alert` e `.table` — só os tokens de tema
(`--color-primary`, `--color-accent`...) são globais.

**Exceções**: o canvas do Design de unidade curricular e de currículo (§12) usa o
`@xyflow/svelte` com `@xyflow/svelte/dist/base.css` e tema só pelos tokens
`--xy-*`; `lib/MapaFluxo.svelte` (§12) usa utilitários Tailwind no desenho,
por ser o mesmo componente do divisaodeensino. Fora desses dois, componente novo
segue `sys-*`/CSS local — os utilitários não são a convenção do plugin. Os utilitários
saem **sem prefixo**; onde o Boost repete o nome com `!important`, o componente
usa valor explícito (§12).

Componentes usados hoje: `sys-btn` (incluindo `sys-btn-quadrado` e
`sys-btn-quadrado-rotulo`), `sys-card`, `sys-badge`, `sys-alert`, `sys-table`,
`sys-input`, `sys-select`, `sys-textarea`, `sys-steps`, `sys-toast`,
`sys-modal`, `sys-drawer`, `sys-drawer-esquerda` e `sys-drawer-direita`.

Cores **obrigatoriamente** via tema/variáveis CSS — nunca hex solto no componente
(exceto transparências sobre os tons do kit):

- Ação/títulos/faixas: azul-marinho `--sys-moodle`/`--sys-brand` `#003a79`
  (escuro `#002d5e`), claro `#eaf1f8`, borda `#bfd0e1`.
- Acento: amarelo `--sys-acento` `#f6c445` (barra inferior dos cabeçalhos,
  realce de hover dos cartões e seleção do seletor múltiplo). As etapas do
  assistente usam **azul** (`sys-step-primary`), não amarelo.
- Textos: `--sys-texto #22343a`, secundário `--sys-muted #647487`.
- Superfícies brancas e azul-acinzentadas (`--sys-superficie`,
  `--sys-fundo-subtil`).

Componentes compartilhados (usar as classes, não copiar CSS):

| Uso | Classe / recurso |
|---|---|
| Cartão | `.sys-card` + `.sys-card-body` + `.sys-card-title` / `.sys-card-texto`; destaque usa `.sys-card` com `bg-base-200` |
| Botões | `.sys-btn sys-btn-primary` (principal) / `sys-btn-outline sys-btn-primary` (secundário) / `sys-btn-outline sys-btn-error` (perigo) / `sys-btn-outline` (cancelar/voltar) / `sys-btn-sm` / `sys-btn-xs` / `sys-btn-ghost` (cabeçalho do drawer) |
| Tabela | `overflow-x-auto` + `.sys-table` |
| Chip/etiqueta | `.sys-badge` + `.sys-badge-ghost` (neutro) / `.sys-badge-warning`, `.sys-badge-success` (estado) |
| Campo e textarea | `.sys-label` + `.sys-input` / `.sys-textarea`; o formulário agrupa os campos em `.gs-campos` (grade definida pela própria tela, §13) |
| Calendário do mês | `lib/CalendarioMes.svelte` + `lib/calendario.ts`: cabeçalho, navegação (Anterior/Próximo) e grade do mês em `gs-calendario`/`gs-dia`; a tela passa `celulas`, `rotuloDia`, `aoDia` e, opcionalmente, `selecionado` (dia alternável, com `aria-pressed`), `ferramentas` (controles à esquerda da navegação) e `conteudo` (marcas dentro do dia). Usado pela programação e pela lista de presença — não recriar a grade na tela |
| Fila de tarefas do tipo | `FilaTarefas.svelte`: `fieldset.gs-tarefas` com a lista de tarefas (tipo + responsável + Remover) e o seletor de nova tarefa; `bind:tarefas` e `prefixo` dos ids. Usado pelos tipos de informe, publicação e lista de presença; a validação fica na tela e o backend reforça em `tarefas::normalizar()` |
| Seletor de arquivo | `SeletorAnexo.svelte` (padrão do plugin): `.gs-anexo` > `.gs-anexo-campo` (input nativo oculto) + `.gs-anexo-area` (label com `.gs-anexo-icone`, `.gs-anexo-texto`, `.gs-anexo-nome`, `.gs-anexo-botao`) e `.gs-arquivo-ok` |
| Etapas | `.sys-steps` + `.sys-step`; etapa ativa/concluída recebe `.sys-step-primary` (azul) |
| Estado vazio | `.sys-vazio`, `.sys-muted` |
| Cabeçalho de tela / view | `.sys-page-heading .sys-faixa-escura`; conteúdo empilhado na ordem do markup |
| Cabeçalho de drawer | `.sys-drawer-cabecalho .sys-faixa-escura` ocupa a largura toda; botão Fechar absoluto no canto direito, sobre a faixa |
| Grade de cartões da tela Principal | `.sys-grade` |
| Grade da seção e fileira de atalhos | `.gs-app` + `.sys-card-atalho .gs-atalhos` (atalhos **sempre centralizados**, como no Arquivo; não sobrescrever `justify-content` no componente). Na **Gestão de serviços** os atalhos formam dois grupos separados por um divisor horizontal (`.gs-atalhos-duplo` + `.gs-atalhos-grupo` + `hr.gs-atalhos-divisor`): acima ficam **Novos grupos e turmas**, **Nova estrutura organizacional**, **Nova especialidade**, **Novas funções e contextos**, **Novas competências, perfis e funções cognitivas** e **Classificador de itens avaliativos**; abaixo, **Nova enquete**, **Novo informe**, **Nova programação**, **Nova publicação** e **Nova lista de presença** |
| Cartão da Principal com atalho | `.sys-card` > `.sys-card-body` (`h2.sys-card-title`, `p.sys-card-texto` e o atalho de `page::home_shortcut()`: `.sys-card-atalho .gs-atalhos` com o tile `.sys-btn sys-btn-quadrado-rotulo` — ícone acima e o nome de ação da seção abaixo, string `atalho_<seção>`, igual às seções) |
| Cartão de seção com botão quadrado | mesma estrutura do cartão, com o tile rotulado `.sys-btn-quadrado-rotulo` (7,5rem) centralizado em `.sys-card-atalho .gs-atalhos`, que abre o drawer |

- **Campo código**: sempre `readonly` (nunca `disabled`, senão o valor não
  segue no envio). O valor vem de `*_proximo_codigo` no cadastro novo e do
  próprio registro ao editar; o usuário **não** digita, cola nem altera o
  código. Não incluir dica de “pode ser editado”. O código só muda por geração
  do servidor ou por importação CSV (§16), que não passa pelo formulário.
- **A numeração não avança na edição**: todo serviço que grava com código
  automático usa o código **já gravado** quando o `id` existe e ignora o
  `code` enviado pelo cliente (`gestor`, `estrutura`, `especialidades`,
  `enquetes`, `competencias`, `funcoes`, `unidades`, `cursos`, `projetos`,
  `curriculos`). Na tela, o formulário invalida a resposta atrasada de
  `*_proximo_codigo` (contador de geração) para não trocar o código do
  registro em edição pelo próximo número.

- **Datas**: toda data de tela sai de `lib/datas.ts` — `dataCurta(ts)`
  (dd/mm/aaaa) e `dataHora(ts)` (dd/mm/aaaa hh:mm:ss), com `SEM_DATA` (`'—'`)
  como marcador único de conteúdo ausente (data, hora, código, descrição,
  e-mail...). Não escrever `toLocaleDateString`/`toLocaleString` nem fallback
  próprio (`''`/`'—'`) dentro de componente: é a divergência de marcador que
  aparecia entre as listas. Toda tela importa `SEM_DATA` de `lib/datas.ts`.

- **Botão quadrado** (`.sys-btn-quadrado`): 3rem × 3rem, `min-width: 3rem`,
  `padding: 0`, `border-radius: var(--sys-raio)`; nos cartões fica dentro de
  `.sys-card-atalho` (`display: flex; justify-content: center`) e, na sidebar
  dos drawers, em `.gs-menu` como `.gs-menu-item` (2,25rem). É quadrado, não
  pílula. **Cor:** o mesmo azul-marinho do fundo do cabeçalho (`--sys-dark`,
  `#003a79`), com ícone/fonte em **branco** (`#fff`) — não usar
  `sys-btn-primary` nem outra cor de botão. Use `.sys-btn sys-btn-quadrado`
  (sem `sys-btn-primary`); o tema traz as regras de estado (`:hover` e
  `:active` em `--sys-brand-darker`, conteúdo branco, anel amarelo no
  `:focus-visible`), não as variáveis de botão do daisyUI. Enquanto
  não houver ação, use `<button disabled>` com `aria-label` e ícone SVG
  `aria-hidden="true"`; o estado desabilitado **não** esmaece o botão
  (`opacity: 1`, azul sólido) e é comunicado por `aria`/`cursor: not-allowed`.

- **Botão quadrado com rótulo** (`.sys-btn-quadrado-rotulo`, junto de
  `.sys-btn-quadrado`): o tile do kit, igual a
  `divisaodeensino/styles/caixas.css` → `.caixas-btn-quadrado`: quadrado de
  **7,5rem × 7,5rem** (`display: grid; place-items: center; align-content:
  center`), ícone de 2,1rem **acima** e rótulo de 0,75rem/650 **abaixo**,
  `gap: 0.35rem`, `padding: 0.55rem`, ambos brancos sobre `--sys-dark`;
  hover/focus escurece para `--sys-brand-darker` e ganha anel amarelo de 1px.
  Use quando o atalho precisa de texto visível (ex.: “Novos grupos e
  turmas”); nesse caso **não** repita a string em `aria-label`/`title`, porque
  o texto já é o nome acessível do botão. O quadrado rígido de 3rem × 3rem
  fica reservado aos atalhos só de ícone; os cartões da Principal usam o mesmo
  tile rotulado das seções. O cartão da Principal mantém o ícone da seção
  (mapa privado `page::home_icon()`, interno ao PHP — não é ponto de chamada);
  nos atalhos por modalidade, **enquete** usa `clipboard-list` e **informe** usa
  `file-text`. Na **Gestão de serviços**,
  cada atalho tem o seu próprio ícone (tabela em Ícones); o traço vem da regra
  `.sys-btn-quadrado-rotulo svg` do tema.

### Ícones (Lucide)

Todo ícone do plugin vem do **[Lucide](https://lucide.dev)** (`lucide.dev`):
use o SVG oficial de 24×24, copiado inline no componente ou no PHP. Não
desenhar caminho à mão nem usar emoji/glifo, fonte de ícones ou CDN externo —
o plugin mantém o SVG inline (§3), e só os ícones usados entram no bundle.

- Markup: `<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">`
  com os elementos oficiais (`path`/`rect`/`circle`/`polyline`). O traço vem do
  CSS do kit (`fill: none`, `stroke: currentColor`, `stroke-width: 2`,
  pontas/cantos arredondados em `.sys-btn-quadrado-rotulo svg` e
  `.gs-menu-item svg`); nos SVGs de `page::home_icon()` e fora dessas classes,
  repita esses atributos no `<svg>`, como no `SeletorAnexo`.
- Tamanho por classe, nunca por `width`/`height` do SVG: **2,1rem** no tile
  (`.sys-btn-quadrado-rotulo svg`), **18px** na sidebar (`.gs-menu-item svg`),
  **1,15rem** nos ícones de área/campo (`.gs-anexo-icone svg`).
- O mesmo botão mantém o ícone em todas as telas. Nos **atalhos por
  modalidade**, a enquete usa `clipboard-list` (Nova enquete, Análise de
  enquete, Arquivo de enquete e Relatório de enquetes), o informe usa
  `file-text` (Novo informe, Análise de informe, Arquivo de informe e
  Relatório de informe) e a lista de presença usa `clipboard-check` (Nova
  lista de presença, Análise de lista de presença e Arquivo de lista de
  presença); o cartão da Principal continua com o ícone da seção
  (o `page::home_icon()`, privado). O SVG do informe é único em
  `frontend/src/lib/IconeInforme.svelte`, usado pelos quatro atalhos: não
  copiar o caminho inline.

| Ação / tela | Ícone Lucide |
|---|---|
| Novo (seção da sidebar) | `plus` |
| Cartão Análise (Principal) | `chart-no-axes-column` |
| Cartão Arquivo (Principal) | `archive` |
| Cartão Relatório (Principal) | `file-text` |
| Upload em massa | `upload` |
| Cadastrados | `list` |
| Caixas | `inbox` |
| Gestão de serviços | `layout-grid` |
| Gestão curricular | `graduation-cap` |
| Novas competências, perfis e funções cognitivas | `badge-check` |
| Novas funções e contextos | `briefcase` |
| Nova programação | `calendar-days` |
| Nova publicação | `megaphone` |
| Classificador de itens avaliativos | `list-checks` |
| Nova unidade curricular | `book-open` |
| Novo currículo | `book-marked` |
| Novos cursos e projetos pedagógicos | `school` |
| Em análise (menu) | `clock` |
| Concluída/arquivada (menu) | `check` |

- Os dez atalhos da **Gestão de serviços** têm um ícone próprio cada um:
  `users` (Novos grupos e turmas), `network` (Nova estrutura organizacional),
  `clipboard-list` (Nova enquete), `file-text` (Novo informe), `layers`
  (Nova especialidade), `badge-check` (Novas competências, perfis e funções
  cognitivas),
  `briefcase` (Novas funções e contextos), `calendar-days`
  (Nova programação), `megaphone` (Nova publicação, em
  `lib/IconePublicacao.svelte`) e `clipboard-check` (Nova lista de presença).
- A **Gestão curricular** tem três atalhos com ícone próprio: `book-open`
  (Nova unidade curricular), `book-marked` (Novo currículo) e `school`
  (Novos cursos e projetos pedagógicos).
  O cartão da Principal mantém `graduation-cap` (no `page::home_icon()`,
  privado; a tabela acima é a fonte para novos atalhos).
- O ícone nunca é o único nome acessível: mantenha `aria-hidden="true"` e o
  texto visível ou o `aria-label` do botão (§17).

### Seletor de arquivo (`.gs-anexo`) — padrão do plugin

O seletor de anexo é o componente compartilhado
`frontend/src/gestaoservicos/SeletorAnexo.svelte`, extraído de **Novo informe**:
qualquer tela que envie arquivo como **anexo/rascunho** importa esse componente
em vez de usar um `<input type="file">` cru ou o filepicker do Moodle. A única
exceção é o CSV do **Upload em massa** (`input#gs-csv` com `.sys-input`), que é
importação em lote e não anexo.

- O `input` nativo continua no DOM, acessível pelo teclado, mas fica
  visualmente escondido e ainda focável (`.gs-anexo-campo`: 1px, `clip`,
  `border: 0`), com `aria-labelledby` para o rótulo e `aria-describedby` para a
  dica de formatos.
- Quem desenha a área é `<label class="gs-anexo-area" for="...">`, com três
  partes: `.gs-anexo-icone` (SVG de upload de 18px, traço do kit),
  `.gs-anexo-texto` (`strong.gs-anexo-nome` com o nome do arquivo e a dica de
  formatos/tamanho em `.sys-muted`) e o botão visual
  `.sys-btn sys-btn-outline sys-btn-sm gs-anexo-botao` (“Escolher”, depois
  “Trocar”).
- A área usa borda tracejada (`--color-base-400`), fundo `--sys-superficie` e
  raio `--sys-raio`; o hover escurece a borda e o `:focus-visible` do input
  nativo desenha o anel no label (irmão adjacente).
- Estado vazio: nome “Selecionar arquivo” e a dica com os formatos aceitos e o
  limite de tamanho. Com arquivo enviado: `p.gs-arquivo-ok` com o badge
  `sys-badge-success` “Anexado”, nome + tamanho e o botão ghost `Remover`;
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
- A validação de extensão e tamanho acontece no componente, com a mensagem em
  `.sys-alert sys-alert-error`, e é revalidada pelo servidor.
- Transporte: `FormData` com `sesskey` + `arquivo` para
  `<seção>/ajax/upload.php` (`multipart/form-data`), resposta
  `{ok, draftitemid}`; o `draftitemid` segue na gravação e o rascunho só é
  movido para a área definitiva quando o registro salva. Sem `draftitemid` o
  registro grava sem anexo.
- Uso em nova tela: importar `SeletorAnexo`, passar `config`, `rotulo`,
  `dica`, `extensoes` e `tamanhoMaximo` conforme o arquivo aceito, e ligar
  `bind:draftitemid` (vai na gravação) e `bind:enviando` (desabilita o envio
  enquanto o upload corre). Erros de validação/upload chegam por `aoErro` e
  devem ir para o `.sys-alert` do formulário; `aoEscolher` limpa o aviso
  anterior assim que um arquivo é escolhido. Para limpar depois de salvar,
  guarde o componente com `bind:this` e chame `limpar()`.
- Não criar outro seletor, outro ícone nem trocar o botão da direita por
  `sys-btn-primary`; não copiar as regras `.gs-anexo*` para a tela. Ajuste o
  componente se o novo caso precisar de algo diferente.

### Cabeçalho de tela (`.sys-page-heading`)

O markup é sempre gerado por `page::heading($section)` (páginas de seção) ou
`page::home_heading()` (página principal), impresso logo depois de
`$OUTPUT->header()`:

```html
<header class="sys-page-heading sys-faixa-escura">
    <h1>Caixas</h1>                               <!-- seção -->
    <p class="sys-muted">Caixas de entrada e saída da gestão acadêmica.</p>
</header>
```

- O bloco é uma **coluna** (`display: flex; flex-direction: column;
  align-items: flex-start; gap: .25rem`): `h1` (nome da seção) → parágrafo de
  apoio (`.sys-muted`, descrição). A ordem do DOM é a ordem visual.
- **A faixa visual vem de `.sys-faixa-escura`**: fundo `--sys-dark`, barra
  inferior de 4px em `--sys-acento`, `padding: 1.15rem 1.5rem`, raio
  `--sys-raio-card`, texto branco e `--sys-sombra-card`. `.sys-page-heading`
  cuida só do layout/margem; `.sys-drawer-cabecalho` é o contexto de
  posicionamento do botão Fechar, com a faixa escura ocupando a largura toda.
  Não repetir cor/barra/padding nessas classes nem criar outra faixa escura.
- **Sem parágrafo de área:** o antigo `p.sys-eyebrow` com o nome do plugin
  ("Gestão acadêmica") foi removido da UI (cabeçalho e cartões). Não recriar
  esse rótulo acima do título; o menu principal já identifica o plugin.
- No cabeçalho de tela, nunca usar `flex` em linha nem
  `justify-content: space-between` para reposicionar esses elementos; a pílula
  do usuário, quando houver, fica à direita do bloco (`align-self: flex-end`).
- Aparência: faixa azul-marinho (`--sys-dark`), barra amarela de 4px embaixo
  (`--sys-acento`), `padding: 1.15rem 1.5rem`, `margin: 0 0 1rem`, cantos
  `--sys-raio-card` e sombra `--sys-sombra-card`. Sobre a faixa, `h1` e
  `.sys-muted`/`.sys-card-texto` ficam brancos; em `max-width: 600px` o
  padding cai para `1rem` e o `h1` para `1.45rem`.
- **Título do Moodle:** a faixa do kit substitui o título padrão. Esconda
  apenas `#page-header h1` e `#page-header h2` (via `styles/page.css`,
  carregado por `page::set_up()`/`set_up_home()`), sempre escopado por
  `body[id^="page-local-gestaoacademica"]`. Nunca remover o `#page-header`
  inteiro nem o `page::heading()`: a faixa é o cabeçalho da tela.
- Não usar `all: unset` nem regras que dependam da ordem de carregamento: o CSS
  roda dentro do Moodle junto de Bootstrap/Boost.
- Respeitar `prefers-reduced-motion` (as animações já o fazem; manter em novas).
- CSS do componente só para o que é local; o que se repete vira classe `sys-*`
  e/ou variável CSS em `styles/theme.css`.

## 7. Toast (aviso efêmero obrigatório)

- Componente único: `frontend/src/gestaoservicos/ToastStack.svelte` (não
  duplicar em outra seção). daisyUI `sys-toast sys-toast-end`, cada aviso num
  `sys-alert sys-toast-item` (canto inferior direito, some sozinho, fechável
  com clique).
- A tela guarda a referência do `ToastStack` (`bind:this={toasts}`) e chama
  `toasts?.mostrar('success' | 'error', texto)` a cada ação; não há variáveis
  `notice`/`error`. A mesma mensagem pode ser emitida de novo sem limpeza
  prévia.
- Duração padrão: **8s** (`DURACAO_TOAST_MS`) — não alterar por tela.
- Toast tem `role="status"`/`aria-live="polite"`; não criar toasts paralelos.
- **O toast fica na frente de tudo:** `.sys-toast` tem `z-index: 1100`, acima do
  fundo do drawer (`1040`), do drawer esquerdo (`1050`) e do detalhe/resposta
  (`1070`). Montar o `ToastStack` no **root do app** (fora de `.gs-app`,
  drawers, cartões e diálogos) e nunca dentro de um ancestral com `transform`,
  `filter`, `opacity` ou `z-index`: isso cria um contexto de empilhamento e
  prende o `position: fixed` atrás das camadas. Não baixar o `z-index` nem
  deixar o toast dentro da tela que o dispara.
- **Exceção:** erro de formulário dentro de `<dialog>` **não** vai para o toast.
  O `<dialog>` modal usa a *top layer* do navegador, que pinta acima de
  qualquer `z-index`: manter `.sys-alert sys-alert-error` com `role="alert"`
  dentro do próprio diálogo.
- Tipos: `sys-alert-success`, `sys-alert-error`, `sys-alert-warning`,
  `sys-alert-info`.
- A seção Caixas reutiliza o mesmo `ToastStack` (importado de
  `gestaoservicos/`) para sucesso e erro de ação; o erro de formulário dentro do
  painel de resposta continua `.sys-alert` inline com `role="alert"`.

## 8. Caixa de alerta customizada (proibido `window.confirm`)

- **Confirmação de ação** (destrutiva, saída com pendências, etc.): diálogo
  compartilhado `frontend/src/gestaoservicos/DialogoConfirmacao.svelte` —
  `<dialog>` nativo com `showModal()`, Esc cancela, Enter confirma e clique no
  fundo cancela. Props: `aberto`, `titulo`, `mensagem`, `textoConfirmar`,
  `aoConfirmar` e `aoCancelar`; o botão de confirmar é sempre
  `sys-btn-error` (não há prop de variante). O componente só apresenta; a
  decisão fica no App via `aoConfirmar`/`aoCancelar`.
- **Caixas de alerta informativas** dentro da página: `.sys-alert` com variantes
  `sys-alert-error`, `sys-alert-success`, `sys-alert-warning`, `sys-alert-info`
  (severidade escolhida pelo conteúdo, nunca pelo gosto). Par `aria` correto:
  mensagens de sistema com `role="status"` ou `role="alert"`.
- Diálogo de confirmação genérica sempre usa o componente compartilhado
  (`<dialog>` nativo + botões `.sys-btn` do daisyUI).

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
  auditoria da §10, com usuário, ação, horário e SHA-256.
- **Não fazer**: voltar a pedir senha, exibir campo de senha, criar tabela de
  assinaturas ou exigir reautenticação para salvar.

## 10. Auditoria (cadeia SHA-256)

**Implementado.** Toda gravação disparada pela API entra em
`local_gestaoacademica_auditoria` (`classes/local/auditoria.php`):

- **Campos**: `id`, `action` (64), `entity` (32), `itemid`, `description`
  (texto legível), `dados` (JSON canônico do payload), `userid`,
  `timecreated`, `hash` (64) e `hashanterior` (64). Índices por
  `entity,itemid`, `userid` e `timecreated`.
- **Cadeia**: `hash = sha256(hashanterior|userid|action|entity|itemid|timecreated|dados)`
  — sem espaços, com `dados` em JSON canônico (chaves ordenadas por `ksort`
  recursivo, listas numéricas preservadas, `JSON_UNESCAPED_UNICODE`). A
  primeira linha usa 64 zeros como `hashanterior`; cada linha aponta para o
  `hash` da anterior (`id DESC`).
- **Onde registrar**: somente em `ajax/api.php`, através de
  `gestaoacademica_api_auditar($action, $entity, $itemid, $description, $dados)`,
  **depois** da mutação e **antes** de responder. Toda escrita e toda conclusão
  de etapa audita; a lista exata são as chamadas a
  `gestaoacademica_api_auditar()` no próprio arquivo (uma por operação, mais
  `caixa_responder`), não uma enumeração neste documento. Não duplicar o
  registro dentro dos serviços (`gestor`, `estrutura`, `enquetes`, `caixas`).
- **Entidade única por tabela**: a trilha grava o nome da tabela lógica
  (`enquete_tipo`, `enquete_modelo`, `competencia_tipo`, `agenda_tipo`,
  `horario_modelo`, `publicacao_tipo`, `publicacao_modelo`,
  `lista_presenca_tipo`, `lista_presenca_motivo`, `lista_presenca`,
  `estrutura_vinculo`, `curriculo_vinculo`), não o nome curto do serviço.
  `tipo`, `modelo` e `vinculo` existem em várias tabelas e `listar()` filtra só
  por `entity` + `itemid`: com o nome curto o histórico de um cadastro mostrava
  linhas de outro. O mapa é `auditoria::entidade($dominio, $entidade)` no
  backend e `entidadeDaTrilha()` no `DetalhesDrawer` — os dois mudam juntos.
  Registros anteriores mantêm o nome curto: reescrever `entity` quebraria a
  cadeia SHA-256, que inclui o campo no hash.
- **Um registro por ação do usuário**: importação de CSV gera uma linha (com
  total importado e total de erros), não uma por linha do arquivo. Resposta de
  enquete grava a contagem de respostas, **nunca** o conteúdo respondido.
- **Transação e lock**: `auditoria::registrar()` abre transação delegada, lê o
  último hash, grava e confirma; falha faz `rollback` e propaga o erro (a
  gravação auditada não pode ficar sem trilha). A escrita é serializada por um
  lock do Moodle (`lock_config::get_lock_factory('local_gestaoacademica')`,
  recurso `auditoria`) em volta da leitura do elo + gravação: sem ele, duas
  requisições simultâneas leem o mesmo `hashanterior` e a cadeia se ramifica.
  A espera é de 10s; sem o lock o registro falha com `erro_auditoria_ocupada`
  (melhor recusar a gravação do que gravar sem trilha íntegra).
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

- **Boletim**: o card **Boletim** é o primeiro elemento do app, logo abaixo do
  cabeçalho da página (antes das duas caixas), com um filtro por **tipo de
  publicação**. Lista as publicações com `arquivadaem > 0`, da mais recente para
  a mais antiga, com modelo, código, **texto renderizado** e data de
  arquivamento. O post é
  entregue pela própria `_caixa` (`caixa = boletim`, `origem = publicacao`,
  `origemid = post`) a **todos os usuários** no arquivamento, e não há segunda
  caixa. `boletim_listar` é leitura para qualquer usuário logado, como a Caixa
  (§14); publicação em fluxo **não** aparece no boletim.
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
- **Entrega**: ao salvar/encaminhar uma enquete, `caixas::entregar_ao_grupo()`
  grava uma linha em `local_gestaoacademica_caixa` por usuário do snapshot
  `userids` dos grupos, sempre em `entrada`, e registra o movimento.
  Reencaminhar não duplica caixa.
- **Quem entra no grupo depois**: como a resposta revalida a participação atual
  no grupo, `gestor::salvar()` compara o `userids` anterior com o novo e chama
  `caixas::entregar_novos_membros()` na mesma transação da gravação do grupo,
  entregando as enquetes **ainda respondíveis** (não arquivadas e com `datafim`
  no futuro) aos membros novos. Quem já tem qualquer linha na caixa daquela
  enquete — por exemplo, já respondeu e voltou ao grupo — não recebe outra, e
  enquete encerrada ou arquivada não é entregue. As coortes do grupo continuam
  fora da lista de destinatários (§16, `cohortids` é só snapshot exibido).
- **Quem sai do grupo antes de responder**: a mesma comparação chama
  `caixas::retirar_removidos()`, que apaga a linha de entrada daquele usuário
  nas enquetes que citam o grupo. Ficam as linhas de quem ainda é destinatário
  por **outro** grupo da mesma enquete, a de quem já respondeu (a linha virou
  saída) e a de quem é o responsável pela etapa atual — a entrada da análise é
  trabalho, não convite. A retirada não grava movimentação: o que mudou foi o
  grupo, e a gravação do grupo já entra na trilha de auditoria (§10).
- **Fluxo**: responder move a caixa do respondente para `saida` e entrega a
  enquete à entrada do responsável pela **etapa atual** (a pendente de menor
  `ordem`). `etapa_concluir` exige que o usuário seja o responsável pela etapa
  atual, marca a etapa como `concluida` e entrega a próxima; a última etapa
  encerra o fluxo gravando `arquivadaem`/`arquivadapor`. Análise exige parecer
  (`erro_parecer_obrigatorio`); arquivamento não. A caixa de quem concluiu vira
  `arquivamento` (histórico) e some da entrada.
- **Parecer por tarefa**: `local_gestaoacademica_parecer.etapaid` entra na
  chave única (`enqueteid`, `userid`, `etapaid`), então o mesmo responsável
  pode assinar duas análises da mesma enquete sem sobrescrever a primeira.
- **Leitura**: `caixa_listar` devolve a entrada ou a saída do usuário da
  sessão; `caixa_obter` devolve a enquete + as perguntas do modelo somente se
  existir a linha de caixa daquele usuário — o id do cliente sozinho não
  autoriza. Cada item traz `situacao` (`aguardando`/`aberta`/`encerrada`),
  `disponivel`, `respondida`, `concluida`, `paraAnalisar` e `arquivamento`, e a
  UI desabilita o **Responder** fora da janela. Cada cartão tem um filtro de
  status próprio (todos, para responder, aguardando abertura, encerrada; na
  saída, em análise/em arquivamento), aplicado sobre os itens daquela caixa. Na
  **saída** entram tanto o que
  o usuário respondeu (`saida`) quanto o trabalho que concluiu (`arquivamento`),
  agrupados em uma linha por enquete.
- **Resposta**: `caixa_responder` exige `entrada`, recusa quem já respondeu
  (`erro_enquete_ja_respondida`), valida a janela `datainicio`/`datafim`
  (`erro_enquete_nao_aberta` antes, `erro_enquete_fechada` depois) e valida cada
  resposta contra o modelo (texto não vazio, numérica, alternativa existente).
- **UI** (`frontend/src/caixas/CaixasEnquete.svelte`): dois cartões
  (entrada/saída), lista da caixa ativa, botão **Responder** na entrada e o
  formulário em **modal central** (`.sys-modal` sobre `<dialog>` nativo, não
  mais drawer) com o formulário por tipo de pergunta
  (`curta`, `longa`, `alternativas5`, `numerica`, `escala10`, `likert5`). A
  resposta da **lista de presença** usa o mesmo modal, com a marcação P/A e o
  motivo do ausente. O modal fecha por **Fechar** e **Esc**, devolve o foco ao
  gatilho; após enviar, muda para a saída e recarrega a lista.
- **Analisar e Arquivar sem sair da Caixa**: a linha com a etapa atual do
  usuário (entrada de análise ou de arquivamento) não navega mais para
  `analise.php`/`arquivo.php` — os botões **Analisar** e **Arquivar** montam o app
  da seção **embutido** (`embutido`, `modoInicial` e, na análise,
  `registroInicial`), sem os atalhos dele e já aberto no registro da linha; ao
  fechar, `aoFechar` desmonta o app e devolve o foco ao botão da Caixa. É o único
  caso de um bundle importar o app de outra seção (`caixas` importa
  `analises/AnalisesEnquete.svelte` e `arquivo/ArquivoEnquete.svelte`).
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
- **Tabelas**: `_enquete_tipo`, `_enquete_modelo`, `_enquete`, `_enquete_tarefa`,
  `_enquete_etapa`, `_caixa`, `_movimento`, `_resposta`, `_parecer`. Perguntas e
  respostas ficam em JSON; a lista de grupos é snapshot em JSON. O fluxo das
  enquetes já encaminhadas fica em `_enquete_etapa`, nunca lido de volta do tipo.
- **Telas**: `gestaoservicos` edita a fila do tipo (adicionar/remover tarefa e
  escolher o responsável), mostra a prévia do fluxo na nova enquete e, ao editar
  um tipo já usado, avisa quantas enquetes existem e que a mudança vale só para
  as próximas (as atuais mantêm o snapshot). `analises` e `arquivo` mostram o
  **mapa do fluxo** (com quem está na etapa atual) e concluem a etapa;
  `arquivo_resultado` alimenta o detalhe do Arquivo (fluxo, pareceres e
  responsável). Todas chamam `etapa_concluir` — não existe mais conclusão
  implícita por cargo.
- **Listagem de Análise**: `caixas::analise_listar()` devolve **todas** as
  enquetes em que o usuário tem etapa de `tipo = analise`, numa única consulta
  com `GROUP BY` — a etapa atual, as futuras e as já concluídas por ele. Não
  voltar a filtrar só pela etapa atual: quem tem responsabilidade futura precisa
  acompanhar a enquete antes da vez. O selo `enviado` (aba “Analisadas”) só fica
  verdadeiro quando **não resta** etapa pendente do usuário; as ações de parecer
  e conclusão continuam restritas à etapa atual (`podeparecer`/`podeconcluir`).

### Informes

O informe usa as tabelas da enquete com `modalidade = informe`
(`informes::MODALIDADE`): `_enquete_tipo.modalidade` separa os tipos TIFM dos
TMEQ e `_enquete.modalidade` separa os informes IFME das enquetes. Por isso o
fluxo de tarefas, as caixas, as etapas, os pareceres e o Arquivo são os mesmos
— não criar tabelas paralelas de fluxo.

- **Tipo de informe** (`classes/local/servicos/informes.php`): nome, código
  TIFM + 4 dígitos crescentes (gerado pelo servidor, somente leitura na tela),
  descrição e fila de tarefas. A fila
  aceita **uma ou mais análises** e **exatamente um arquivamento, por último**;
  cada tarefa tem um `userid`. `tarefas::normalizar()` é a validação única e
  recusa arquivamento duplicado, análise depois do arquivamento, tarefa sem
  responsável e fila sem análise/arquivamento. `salvar_tipo`, `excluir_tipo` e
  `proximo_codigo` delegam para `enquetes`/`tarefas`.
- **Novo informe**: código IFME + 4 dígitos crescentes (gerado pelo servidor,
  somente leitura na tela), tipo,
  **descrição obrigatória** e **um anexo opcional** (PDF, DOC, DOCX, ODT, JPG ou
  PNG; até 10 MB). `informes::salvar()` grava na `_enquete`, copia o fluxo do tipo para
  `_enquete_etapa` (`tarefas::copiar_para_enquete`), move o rascunho (quando
  `draftitemid > 0`) para a área `local_gestaoacademica`/`informe`/`itemid` e
  entrega a primeira análise em `caixas::entregar_etapa_inicial()`.
- **Anexo**: `ajax/upload.php` recebe o arquivo por `multipart/form-data`
  (`sesskey` + `arquivo`), valida extensão/tamanho e devolve `{ok, draftitemid}`.
  O arquivo só sai do rascunho na gravação do informe; sem rascunho o informe é
  gravado sem anexo e `arquivo_info()` devolve `null`. `lib.php` serve o anexo
  por `pluginfile.php` com a mesma autorização do registro (`informes::pode_ver`:
  gestão, criador ou participante do fluxo). A escolha do arquivo na tela segue
  o seletor padrão do §6 (`.gs-anexo`), com a prévia de envio e o botão Remover.
- **Telas**: o atalho **Novo informe** da Gestão de serviços abre o drawer com
  as etapas **Tipo de informe** e **Informe**. `InformeTipoForm.svelte` monta a
  fila (análises em ordem + arquivamento por último) e, após o arquivamento,
  bloqueia novas tarefas; `InformeForm.svelte` faz o upload, mostra a prévia do
  fluxo do tipo escolhido e encaminha por `DialogoConfirmacao`. `ListaTiposInforme`,
  `ListaInformes`, a Caixa, a Análise e o Arquivo mostram `modalidade`, descrição
  e o anexo, quando houver; informe não tem perguntas/modelo nem respostas. As
  duas etapas têm entidade em `csv::ENTIDADES` (`informe_tipo` e `informe`, §16);
  o anexo não trafega no CSV.
- **Detalhes do tipo de informe**: `ListaTiposInforme` abre o `DetalhesDrawer`
  (reuso do drawer do tipo de enquete, via `enquete_detalhar` na mesma tabela)
  com descrição, fila de tarefas e histórico de auditoria da entidade
  `informe_tipo`. Só leitura; editar e excluir continuam na própria lista.
- **Editar e excluir informe**: `ListaInformes` tem **Editar** (abre a etapa
  Informe com o registro carregado) e **Excluir** (confirmação do §8). Na
  edição só **descrição** e **anexo** mudam: `informes::salvar()` com `id`
  preserva código, tipo, criador (`usermodified` é a coluna que o detalhe e o
  mapa do fluxo mostram como origem) e as etapas já copiadas; sem `draftitemid`
  o anexo atual fica, e com rascunho ele substitui. `informes::excluir()` apaga
  o anexo da área de arquivos e delega a limpeza de caixas, movimentos,
  pareceres e etapas para `enquetes::excluir()`, recusando registro de outra
  modalidade (`erro_referencia_invalida`).
- **API**: `informe_tipo_listar`, `informe_tipo_salvar`, `informe_tipo_excluir`,
  `informe_proximo_codigo`, `informe_listar`, `informe_detalhar`,
  `informe_salvar` e `informe_excluir` (as leituras com `view`, as gravações com
  `manage`).

## 12. Drawer (assistente lateral)

- **Painel fixo à esquerda** (`.sys-drawer`, `z-index: 1050`), largura
  `min(820px, calc(100vw - 2.5rem))`, fundo `--sys-superficie`, sombra
  `0 20px 45px rgb(15 23 42 / 0.3)`, `role="dialog"`, `aria-modal="true"`,
  `aria-labelledby` apontando para o `h2` do cabeçalho (cada seção tem o seu id,
  ex.: `gs-drawer-titulo`, `gs-arquivo-titulo`, `gs-relatorio-titulo`),
  `tabindex="-1"` e animação de 0,18s
  (respeitando `prefers-reduced-motion`). O fundo escurecido é
  `.sys-drawer-fundo` (`z-index: 1040`) e fecha ao clique.
- O app é montado **direto** no drawer, sem iframe. O detalhe
  (`.sys-drawer-direita`, `z-index: 1070`) abre **por cima** do drawer
  esquerdo: os dois podem coexistir; não são mutuamente exclusivos.
- **Cabeçalho do drawer** (`.sys-drawer-cabecalho` + `.sys-faixa-escura`): usa a
  mesma faixa visual do `.sys-page-heading` (cor, barra amarela, padding, raio e
  sombra). A faixa ocupa **toda a largura** do cabeçalho. O botão **Fechar**
  fica no **canto superior direito**, **sobre/dentro** da faixa escura: o
  cabeçalho é `position: relative` e o botão é `position: absolute` com
  `top`/`right` (ex.: `0.75rem`/`1rem`) e `z-index` acima da faixa. Não usar
  `space-between` nem reservar uma coluna à direita para o botão; ele não fica
  ao lado da faixa. Dê `padding-right` ao título para o botão não cobrir o
  texto e use contraste claro sobre o azul-marinho. Vale para o drawer esquerdo,
  o de detalhes e o de resposta. Não criar cabeçalho de drawer com outra cor,
  sem a barra amarela ou com padding menor, nem duplicar o visual fora de
  `.sys-faixa-escura`.
- **Corpo do drawer de detalhes** (`.sys-drawer-corpo`): markup
  `<div class="sys-drawer-corpo gs-detalhe">`, área rolável (`overflow: auto`,
  `min-height: 0`) com `padding: 1.25rem` em **todos os lados**. O
  `.gs-detalhe` só troca o layout para `display: block` — nunca redefine
  `padding`, para o conteúdo não encostar nas bordas. Não confundir com o corpo
  do drawer esquerdo (`.gs-drawer-corpo`), que é uma **grade** de sidebar +
  conteúdo e tem classe própria; `sys-*` é o corpo simples/rolável e `gs-*` é a
  grade do assistente.
- **Sidebar do drawer (Gestão de serviços)**: o corpo é uma grade
  `56px minmax(0,1fr)` no desktop (vira `1fr` no mobile), então a sidebar ocupa
  só a faixa dos ícones. O `.gs-menu` é uma coluna centralizada
  (`gap: 0.35rem`) com **somente ícones**, sem rótulo visível: botões
  quadrados de `2.25rem` (36px), `padding: 0`, com SVG inline de 18px
  (tamanho pela regra `.sys-btn.gs-menu-item svg`, sem classe própria de
  ícone). Ícones: `+` em Novo, lista em Cadastrados e upload em
  Upload em massa. O nome acessível fica em `aria-label`; o tooltip vem de
  `data-dica` + `::after` no `:hover` e no `:focus-visible` (fundo
  `--sys-dark`, texto branco, sombra do cartão). O estado ativo usa
  `.gs-menu-ativo` (fundo `--sys-dark`, ícone branco) e `aria-current="page"`.
  Não aumentar os botões, não devolver padding e não exibir o rótulo como
  texto.
  O tooltip precisa ficar em uma camada **acima** do conteúdo do drawer —
  inclusive do controle de escolher arquivo da seção **Upload em massa**
  (`input#gs-csv`, handler `escolher`): aplique `z-index` no `::after` (e
  contexto de empilhamento no item, se necessário) e confira que o `overflow`
  do corpo do drawer não recorta o balão. Esta é a fonte da regra: §17 e §21 só
  apontam para ela.
- **Etapas persistentes (Gestão de serviços)**: o seletor de etapas e a barra
  **Voltar/Próximo** ficam no corpo do drawer, acima do conteúdo da seção, e
  aparecem em **todas** as seções do menu lateral — **Novo**, **Cadastrados** e
  **Upload em massa**. A barra fica **à direita** e **logo abaixo dos steps**.
  Trocar de seção não esconde os steps; trocar de etapa não troca a seção.
- **Fluxo sem sidebar e sem etapas (classificador de itens avaliativos)**: o
  corpo do drawer vira uma coluna só (`.gs-drawer-classificador`) e o drawer
  recebe `gs-drawer-design` (largo), porque a grade dele (lista + detalhe) não
  cabe na largura padrão. O App monta cabeçalho, corpo e toast; a tela cuida só
  do conteúdo e recebe `aoErro`/`aoSucesso`.
- **Seção Acesso (enquete, informe, publicação, programação e lista de
  presença)**: esses fluxos têm o item `acesso` na sidebar (`key-round`), que
  abre um **formulário alternativo de envio** no lugar das etapas — nunca uma
  lista de itens recebidos. Nele os steps e a barra Voltar/Próximo ficam
  escondidos. Cada tela (`AcessoEnquete.svelte`, `AcessoInforme.svelte`,
  `AcessoPublicacao.svelte`) usa o desenho `.gs-acesso*` de
  `gestaoservicos/app.css` (hero com ícone, selos, blocos numerados, código
  gerado no envio e ações Limpar/Encaminhar) e grava pelo mesmo contrato do
  formulário da etapa (`enquete_salvar`, `informe_salvar` e
  `publicacao_salvar`), com `DialogoConfirmacao`. As regras de preenchimento da
  publicação (tokens, linhas pareadas, prévia e payload) ficam em
  `frontend/src/gestaoservicos/publicacao.ts`, compartilhadas com
  `PublicacaoForm.svelte` — não recopiar em tela nova. Na **programação** o
  Acesso escolhe a agenda e entra na Edição de programação dela
  (`AcessoProgramacao.svelte`; não cria outra programação). Na **lista de
  presença** é `ListaPresencaForm.svelte` com `variante="acesso"`: o mesmo
  estado e a mesma gravação (`lista_presenca_salvar`) da etapa Lista, só com a
  apresentação do Acesso, sem steps e sem listar as listas já cadastradas.
- **Sidebar do drawer (Gestão curricular)**: as mesmas regras de ícones, com
  três itens em **todos** os fluxos — **Novo** (`+`), **Cadastrados** (lista) e
  **Design** (`pen-tool`, `aria-label`/`data-dica` "Design"). No fluxo de
  **unidade curricular** entram mais dois itens, só nele: **Upload em massa**
  (`upload`, depois de Cadastrados) e **Arquivo** (`archive`, o último, depois de
  Design — ver §16), que importa o documento `.odt` da unidade.
  A seção **Design**
  esconde os steps do formulário e o título do drawer passa a `Design: <fluxo>`;
  ela tem etapas próprias nos fluxos de **unidade curricular**
  (`DesignUnidades.svelte`) e de **currículo** (`DesignCurriculo.svelte`); no
  fluxo de cursos continua **em construção**, com o texto "Em construção"
  (`.sys-vazio`) e sem chamada de API.
- **Design de unidade curricular** (`DesignUnidades.svelte`): **mapa curricular
  interativo** (canvas), não formulário em etapas. Três colunas: **paleta**
  (busca sem acento, atalho `+ Novo` por entidade e itens arrastáveis), **canvas**
  (grafo) e **propriedades** do nó selecionado. Os nós são as cinco entidades do
  currículo (tipo, unidade, ementa, elemento e competência) e as arestas são os
  vínculos reais, sempre no sentido tipo → unidade → ementa → elemento →
  competência (`mapa/tipos.ts`, `arestaCanonica()`); qualquer outro par é
  recusado com borda vermelha e aviso em `role="status"`. O **tipo de conteúdo
  de aprendizagem** (TCAP) ainda **não** é um nó do mapa: ele existe como etapa
  do fluxo, em Cadastrados e no multiselect do conteúdo de aprendizagem.
  O canvas é o **[Svelte Flow](https://svelteflow.dev)** (`@xyflow/svelte`, a
  única dependência de UI além do kit): `mapa/CanvasGrafo.svelte` monta o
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
  drawer largo (`.sys-drawer.gs-drawer-design`).
- **Design de currículo** (`DesignCurriculo.svelte`): mapa completo do
  currículo, na mesma grade de três colunas e com o mesmo canvas
  (`mapa/CanvasGrafo.svelte`), card `mapa/curriculo/NoCurriculoCard.svelte` e
  painel `mapa/curriculo/PropriedadesCurriculo.svelte`. As entidades e regras
  ficam em `mapa/curriculo/tipos.ts`: currículo → vínculo (unidade no
  currículo), vínculo → tipo de módulo e tipo de período (pai único: o novo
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
  são os mesmos do Design de unidade curricular.
  **CSV do currículo**: só as cinco etapas de unidades têm CSV — cada lista de
  **Cadastrados** de `tipo_uc`, `unidade`, `ementa`, `tipo_conteudo` e `elemento`
  tem **Exportar CSV** (`BotaoExportar.svelte`, com o nome do arquivo da etapa) e
  o fluxo de unidades tem a seção **Upload em massa** (`UploadMassa.svelte`, no
  menu do drawer só para `fluxo === 'unidades'`): arquivo de exemplo, prévia com
  colunas e erros, confirmação e importação das cinco etapas (`tipo_uc`,
  `unidade`, `ementa`, `tipo_conteudo`, `elemento`). Importar incrementa `versao` para as listas
  recarregarem. Currículo, cursos e projetos **não** têm CSV: não existe
  entidade para eles em `csv::ENTIDADES` nem botão nas suas listas. Os
  componentes de CSV são os mesmos da gestão de serviços (§16) — não duplicar.
- **Gestão de serviços** usa `.sys-drawer` à esquerda com essa sidebar e
  conteúdo à direita. O drawer de **detalhes** abre à direita
  (largura `min(760px, 100vw)`), por cima do esquerdo, e é **não modal**: sem
  backdrop e sem `aria-modal`. Fecha **somente** pelo botão Fechar e pela
  tecla Esc — clicar fora não fecha e o foco não fica preso, então a navegação
  do plugin continua disponível com o detalhe aberto. O Esc é em camadas:
  fecha primeiro o detalhe; com ele já fechado, o Esc seguinte fecha o drawer
  esquerdo. Não recriar o backdrop do detalhe (`.gs-fundo-detalhe`) nem um
  handler de clique fora; o backdrop do drawer esquerdo (`.sys-drawer-fundo`)
  não bloqueia o fechamento: o botão Fechar e o clique no fundo do drawer
  esquerdo funcionam com o detalhe aberto, e o detalhe **continua aberto**
  (as camadas são independentes; ele sai só pelo próprio Fechar/Esc). O detalhe
  fecha pelo próprio botão Fechar e pelo Esc. O detalhe é **somente leitura**:
  `DetalhesDrawer.svelte` recebe `config`, `registro`, `aoFechar` e o seletor da
  entidade — `tipo`/`entidade` (estrutura), `enquete`, `informe`,
  `especialidade`, `competencia`, `funcao`, `programacao`, `publicacao` ou
  `listapresenca` — conforme o fluxo. Não repasse `aoEditar`/`aoExcluir` para
  ele nem recrie o rodapé de ações. Editar
  e Excluir ficam na lista de **Cadastrados**; a exclusão nunca usa
  `window.confirm`, abre `DialogoConfirmacao.svelte` (`<dialog>` nativo).
- **Mapa do fluxo**: `lib/MapaFluxo.svelte` com os passos de `lib/fluxo.ts`
  (`passosDoFluxo()`) aparece em seis lugares:
  `DetalhesDrawer.svelte` (Gestão de serviços, entre os campos da enquete e a
  lista de grupos), `CaixasEnquete.svelte` (drawer **Detalhes** da Caixa, acima
  do histórico de movimentações), os detalhes de `AnalisesEnquete.svelte` (modal
  central; no informe, na publicação e na lista de presença, o drawer **Detalhes**)
  e `ArquivoEnquete.svelte`, no lugar da antiga lista “Fluxo”, o
  relatório de informe e o registro (lista de presença/publicação) em
  `relatorios/RelatoriosPainel.svelte`.
  - Dados: `enquete_detalhar`, `caixa_historico`, `analise_resultado`,
    `arquivo_resultado` e `relatorio_registro` → `etapas`, `etapaatual`,
    `criadopor` e `timecreated`.
    O mapa monta origem (criador) + uma etapa por `_enquete_etapa`, com
    responsável, situação (Concluída/Etapa atual/Aguardando) e data de
    conclusão. Tipo e modelo **não** têm mapa na Gestão de serviços: mostram a
    fila de tarefas do tipo.
  - **Sem pareceres em nenhuma tela**: nem o payload do mapa nem o componente
    recebem parecer. A opinião da análise fica nas seções próprias de
    Análise/Relatório (§9).
  - **Nomes na Caixa**: o mapa só mostra responsáveis para quem **participa do
    fluxo** (tem etapa na enquete). Para quem apenas respondeu,
    `caixa_historico` devolve `nomesvisiveis = false` e **remove** `usuario` e
    `userid` das etapas (não basta esconder na tela); o mapa escreve “Origem
    interna” e “Responsável interno”. Nas demais telas os nomes ficam visíveis.
  - O componente é o **port do `FlowMap` do divisaodeensino** e, por isso, usa
    **utilitários Tailwind** (`flex`, `w-72`, `bg-indigo-50`…) no desenho; só a
    casca usa `sys-card`/`sys-card-title`. É a **exceção autorizada** ao “só
    `sys-*`” do §6 — não espalhar utilitários em componentes novos.
  - **Colisão com o Boost**: o tema define `.border`, `.mb-3`, `.shadow-sm`… com
    `!important`, e vence utilitário de mesma classe. Onde o nome coincide, o
    mapa usa valor explícito (`border-[1px]`, `rounded-[0.5rem]`,
    `mb-[0.75rem]`, `shadow-[…]`). Não usar `prefix()` do Tailwind: com ele o
    daisyUI deixa de emitir os componentes `sys-*` no build.
  - A região horizontal é rolável e recebe `tabindex="0"` com
    `role="region"` para o teclado percorrer as etapas (aviso
    `a11y_no_noninteractive_tabindex` é esperado e está documentado no arquivo).
  - Enquete ainda não encaminhada não tem etapas: o mapa mostra só o passo
    **Criada** (criador + data) com o cartão “Ainda não encaminhada”, nunca em
    erro. Com etapas, o mesmo passo vira **Enviada**.
- **Detalhe de grupo — coortes e membros**: a seção **Coortes** só aparece em
  `grupo`. Cada `<li class="gs-coorte">` mostra o nome, o `idnumber` (quando
  houver) e um badge com o total; abaixo, `ul.gs-detalhe-membros` lista nome e
  e-mail de cada membro, ou `p.gs-detalhe-vazio` com o texto literal “Nenhum
  usuário” (o componente não recebe prop de textos: os rótulos ficam nele).
  O backend resolve tudo em **uma única consulta** por
  `usuarios::membros_por_coortes(array $ids)` — recordset em
  `{cohort_members}` + `{user}`, `u.deleted = 0`, ordenado por nome — e
  `gestor::detalhar()` anexa `usuarios` a cada coorte no JSON. Não fazer uma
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

## 13. Assistente de grupos e turmas (`.gs-form`)

Não existe `.flow-wizard` neste plugin. O assistente é um formulário dentro do
drawer esquerdo, sem cabeçalho ou trilha próprios:

- Estrutura: título `h3.gs-passo-titulo` (“Novo: Grupo”, “Editar: Turma”),
  eventual `.sys-alert.sys-alert-error` e um `<form class="gs-campos">`. O
  contêiner externo é `.gs-form`, um wrapper sem regra de tema; o espaçamento
  visível vem de `.gs-campos` (`display: grid; gap: 0.6rem`, definido em cada
  formulário), com `gap: 1rem` só em `FormularioCadastro`, `EstruturaForm` e
  `EnquetesForm`.
- O seletor de etapas fica **fora** do formulário, no shell do drawer (App),
  acima do conteúdo e **persistente nas três seções** — Novo, Cadastrados e
  Upload em massa: `ul.sys-steps.gs-steps.gs-tipos` → `li.sys-step` →
  `button.gs-step-btn`. Cada botão tem `aria-current="step"` quando é o tipo
  ativo; os anteriores e o atual recebem `.sys-step-primary` (azul).
- **Barra Voltar/Próximo**: fica **imediatamente abaixo dos steps**, alinhada à
  **direita** (`display: flex; justify-content: flex-end; gap: 0.6rem`), fora do
  `<form>` e antes do conteúdo da seção. Ela aparece em **todas** as seções
  (Novo, Cadastrados e Upload em massa). **Voltar** aparece a partir da segunda
  etapa; **Próximo** enquanto houver próxima etapa. Em Cadastrados e Upload em
  massa, os botões apenas trocam a etapa e atualizam a lista/modelo/prévia
  daquele tipo: não salvam, não validam e **não** mudam a seção ativa.
- Rodapé `.gs-rodape` (`flex`, `flex-wrap`, `justify-content: flex-end`,
  `gap: 0.6rem`) no fim do formulário. Ele contém **somente** Salvar e, em
  edição, Cancelar:
  - **Grupo**: Salvar. Em edição: Cancelar + Salvar.
  - **Turma**: Salvar. Em edição: Cancelar + Salvar.
  - **Subturma**: Salvar. Em edição: Cancelar + Salvar. **Sem Concluir.**
- Não existe botão Fechar no rodapé nem na barra de etapas: fechar o assistente
  é ação do cabeçalho do drawer (ou Esc/backdrop, §12).
- **Próximo/Voltar não salvam nem validam**: apenas trocam a etapa ativa. Em
  Novo, trocam o formulário; em Cadastrados, a listagem; em Upload em massa, o
  arquivo/modelo/prévia. A validação é a nativa dos campos `required` no submit
  de Salvar. Não condicione a troca de etapa a preencher a etapa atual.
- As etiquetas ficam em arrays no topo do componente: `itensMenu` (seções da
  sidebar) e um `passos<Fluxo>` por fluxo (grupos, estrutura, enquete, informe,
  especialidade, função, competência, programação, publicação e lista de
  presença), com os rótulos no próprio shell do drawer; não espalhar rótulos no
  markup nem criar prop `textos`.
- **Etapa é contexto**: o tipo ativo define ao mesmo tempo a etapa do
  formulário, a lista de **Cadastrados** e o **Upload em massa**. Cadastrados e
  upload nunca misturam tipos: exportação, modelo, prévia e importação recebem
  `tipo` e rejeitam linhas de outro tipo.
- **Seletor de etapas ocupa a largura toda**: o daisyUI define `.steps` como
  `inline-grid`, então `.gs-tipos` usa `width: 100%` + `display: grid` para
  dividir as etapas em colunas iguais. Cada `.gs-step-btn` tem `width: 100%` e
  `text-align: center`. Não voltar a deixar o seletor encolhido ao conteúdo.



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
  `operationApi` de `frontend/src/lib/api.ts` — não existe outro helper de
  `fetch`. Nunca confiar apenas na checagem do frontend: a API reforça
  permissão e propriedade de cada operação.
- **Capability por operação**: a lista canônica é o mapa `$operacoes` de
  `ajax/api.php` — leitura com `local/gestaoacademica:view`, escrita com
  `local/gestaoacademica:manage` e `null` para as operações de Caixa, Análise e
  Arquivo (§15). Não repetir a enumeração aqui: ela muda a cada tela nova e
  divergia do código. Operação fora do mapa responde 400 “Operação
  desconhecida”; o `switch` abaixo do mapa implementa cada ação. O `fetch` usa
  `config.apiUrl`, a URL que a página passa para o bundle; arquivos binários têm
  endpoint próprio ao lado da API, com `FormData` (`sesskey` + `arquivo`):
  `ajax/upload.php` para o rascunho do anexo do informe e `ajax/arquivo.php`
  para a análise do ODT da unidade curricular (que **só lê** — a gravação é a
  ação `unidade_arquivo_importar`, em `ajax/api.php`).
- **Operações sem capability** (`null` no mapa): Caixa, Análise, Arquivo, Boletim e
  os motivos da lista de presença. A autorização fina
  é a **linha da caixa** ou a **etapa atual do próprio usuário**, checada no
  serviço: `caixa_obter`/`caixa_responder` recusam enquete fora da caixa dele e
  `arquivo_resultado` recusa quem não tem a tarefa de arquivamento.

## 15. Capabilities e contexto

- Helper obrigatório: `classes/local/capabilities.php` (`can()`,
  `can_view()`, `can_manage()`, `can_analyse()`, `can_archive()`,
  `require_view()`, `require_manage()`). Nunca chamar `has_capability()`
  direto para capabilities do plugin.
- Convenção: `local/gestaoacademica:<ação>`. Hoje existem apenas
  `local/gestaoacademica:view` (leitura e uso) e
  `local/gestaoacademica:manage` (escrita). A Caixa dispensa `view`: é de
  qualquer usuário logado e cada um só vê a própria caixa. Análise e Arquivo
  também dispensam `view` para quem é responsável por tarefa/etapa daquele
  fluxo (`can_analyse()`/`can_archive()`), na página, na home e no menu.
- Arquétipos: `manager`, `editingteacher` e `teacher` recebem `view`; só
  `manager` recebe `manage`. Operações de análise/arquivo não declaram
  capability própria: a autorização fina é a etapa atual (responsável pela
  tarefa do fluxo) e a linha da caixa do próprio usuário, checada no serviço.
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
  ordem e repetições, para as listas pareadas por linha da publicação),
  `garantir_codigo_unico()` e `validar_ids()` (referência existente em outra
  tabela). Os serviços
  **delegam** para ela; não recopiar o laço de numeração, o `json_decode` com
  filtro nem o teste de código duplicado dentro de um serviço novo.
- **Código no cadastro**: os serviços cuja entidade é importável por CSV
  (grupo/turma/subturma, tipo, modelo, cargo/setor e informe) aceitam o `code`
  do payload no cadastro novo, porque a importação precisa dele; os demais geram
  no servidor. Em todos, a edição usa o código já gravado e ignora o do cliente.
- **Código automático**: a regra de geração, de campo somente leitura e de
  “a numeração não avança na edição” é **uma só**, na §6 (campo código) — os
  blocos por fluxo abaixo só registram o **prefixo** de cada entidade
  (`TCMP`, `FOOP`, `AGDA`, `UCLR`…). Não repetir a regra dentro do fluxo.
- **Exclusões em cascata**: toda exclusão que possa deixar referência órfã roda
  em transação delegada e limpa as colunas JSON e as linhas filhas na mesma
  operação; excluir um cadastro **em uso** é recusado com `erro_*_em_uso` em vez
  de apagar em silêncio. Os blocos por fluxo abaixo listam **o que** cada
  exclusão alcança; o **como** (transação delegada, validação de ids, ordem das
  operações) é o desta regra.
- **Cadeia SHA-256**: as gravações da API entram em `local_gestaoacademica_auditoria`
  (§10). As mutações das caixas mantêm, além disso, **histórico simples** em
  `local_gestaoacademica_movimento` (usuário, origem, destino, quem executou e
  quando). Não criar outra tabela `*_log`.
- **Unicidade no banco**: a validação em PHP não fecha concorrência — duas
  requisições simultâneas passam pela checagem antes de qualquer gravação. Por
  isso a regra “a mesma unidade curricular não se repete no currículo” também é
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
  grupos/turmas/subturmas); os cargos/setores do vínculo são ids e as respostas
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

### Gestão de serviços

#### Grupos, turmas e subturmas

- Tabelas: `local_gestaoacademica_grupo` (name, code, sigla, description,
  userids, cohortids), `local_gestaoacademica_turma` (name, code, sigla,
  description, groupids, userids) e `local_gestaoacademica_subturma` (name,
  code, sigla, description, turmaids, userids). A **sigla** é opcional, com até
  8 caracteres, validada por `comum::sigla()`, e aparece no formulário, na lista
  de Cadastrados e no detalhe. O mesmo campo existe em setor, cargo, função
  operacional, contexto de emprego, competência e perfil. As listas de ids são **JSON em coluna de texto**
  (`userids`, `cohortids`, `groupids`, `turmaids`): são snapshots do vínculo no
  momento da gravação.
- `classes/local/servicos/gestor.php` é a única porta de escrita: valida nome
  (obrigatório) e código (obrigatório em turma/subturma), sanitiza ids, grava
  `timecreated`/`timemodified`/`usermodified` e limpa referências ao excluir um
  grupo (remove o id de `groupids` das turmas) ou uma turma (remove de
  `turmaids` das subturmas).
- `usuarios.php` resolve usuários e coortes do Moodle (usado por grupos,
  turmas, subturmas e vínculos).

#### Competências, perfis e funções cognitivas

- Tabelas: `local_gestaoacademica_competencia_tipo` (name, code, description),
  `local_gestaoacademica_competencia` (name, code, description, tipoid),
  `local_gestaoacademica_perfil` (name, code, description, competenciaids),
  `local_gestaoacademica_funcao_cognitiva_tipo` (name, code, description) e
  `local_gestaoacademica_funcao_cognitiva` (name, code, description, tipoid). O
  `competenciaids` é **JSON em coluna de texto**, snapshot das escolhas do
  multiselect.
- `classes/local/servicos/competencias.php` é a porta de escrita: valida nome e
  código obrigatórios, recusa código duplicado na tabela e grava
  `timecreated`/`timemodified`/`usermodified`.
- **Códigos**: `competencia_proximo_codigo` gera `TCMP`/`COMP`/`TFCG`/`FCOG`
  (a etapa vai em `campo`) e `perfil_proximo_codigo` gera `PEFL` + 4 dígitos
  crescentes, pelo maior sufixo já gravado. O resto da regra é a da §6 (campo
  somente leitura, serviço ignora o código do cliente).
- A competência exige `tipoid` existente (`erro_competencia_tipo_obrigatorio`,
  `erro_competencia_tipo_invalido`) e guarda só o nome do tipo na listagem
  (`tiponome`). Excluir um tipo em uso é recusado
  (`erro_competencia_tipo_em_uso`), para não deixar competência órfã. O perfil
  exige ao menos uma competência (`erro_perfil_competencia_obrigatoria`) e
  recusa id inexistente (`erro_perfil_competencia_invalida`).
- A **função cognitiva** exige um `tipoid` existente
  (`erro_funcao_cognitiva_tipo_obrigatorio`,
  `erro_funcao_cognitiva_tipo_invalido`) e mostra o nome do tipo na listagem
  (`tiponome`). Excluir um tipo de função em uso é recusado
  (`erro_funcao_tipo_em_uso`) para não deixar função cognitiva órfã.
- **Cascata**: excluir uma competência a remove do JSON dos perfis, dos
  conteúdos de aprendizagem e dos contextos de emprego.
- O atalho **Novas competências, perfis e funções cognitivas** fica na **Gestão
  de serviços** (`gestaoservicos`), com cinco etapas no mesmo drawer (§12): Tipo
  de competência, Competência com tipo em dropdown de seleção única, Perfil com
  competências em multiselect, **Tipo de função** (nome, código TFCG somente
  leitura e descrição) e **Função cognitiva** (nome, código FCOG somente
  leitura, sigla opcional de até 8 caracteres, descrição e o tipo de função em
  `SeletorUnico.svelte`, dropdown de escolha única com consulta). A sigla
  aparece na lista de Cadastrados e no detalhe, e o serviço recusa mais de 8
  caracteres (`erro_funcao_cognitiva_sigla`). **Cadastrados** e o detalhe são somente leitura;
  o detalhe lista o tipo da competência, as competências do perfil ou o tipo da
  função, além do histórico de auditoria (entidades da trilha: `tipo`,
  `competencia`, `perfil`, `funcao_cognitiva_tipo` e `funcao_cognitiva`).

#### Funções e contextos

- Tabelas: `local_gestaoacademica_funcao_operacional` (name, code, description,
  especialidadeids) e `local_gestaoacademica_contexto_emprego` (name, code,
  description, funcaoids, competenciaids). `especialidadeids`, `funcaoids` e
  `competenciaids` são **JSON em coluna de texto**, snapshots das escolhas do
  multiselect.
- `classes/local/servicos/funcoes.php` é a porta de escrita: valida nome e
  código obrigatórios, recusa código duplicado na tabela e grava
  `timecreated`/`timemodified`/`usermodified`.
- **Códigos**: `funcao_proximo_codigo` gera `FOOP`/`CXEP` + 4 dígitos
  crescentes, pelo maior sufixo já gravado (regra geral na §6).
- A função operacional exige ao menos uma especialidade
  (`erro_funcao_especialidade_obrigatoria`) e o contexto exige ao menos uma
  função (`erro_contexto_funcao_obrigatoria`), com os mesmos erros de id
  inválido (`..._invalida`). As **competências do contexto** são opcionais (as
  funções é que definem o contexto), mas id inexistente é recusado
  (`erro_contexto_competencia_invalida`).
- **Cascata**: excluir uma função operacional a remove do JSON dos contextos,
  excluir uma especialidade a remove do JSON das funções operacionais e excluir
  uma competência a remove do JSON dos contextos de emprego.
- O atalho **Novas funções e contextos** fica na **Gestão de serviços**
  (`gestaoservicos`), com duas etapas no mesmo drawer (§12): Função operacional
  com especialidades em multiselect e Contexto de emprego com funções e
  competências em multiselect (`MultiSelect` com o filtro de consulta padrão,
  alimentado por `competencia_listar`; o contexto não exige competência).
  Cadastrados mostra a coluna **Competências** e o detalhe somente leitura usa
  `funcao_detalhar`, que também lista as competências, além do histórico de
  auditoria (entidades `funcao` e `contexto`).

#### Programação

- Tabelas: `local_gestaoacademica_agenda_tipo` (name, code, description),
  `local_gestaoacademica_agenda` (**tipoid**, name, code, description),
  `local_gestaoacademica_horario_modelo` (name, code, description),
  `local_gestaoacademica_horario_modelo_evento` (modeloid, name, starttime,
  endtime, sortorder), `local_gestaoacademica_programacao` (agendaid, modeloid,
  com **índice único por agenda**: a agenda tem uma única programação),
  `local_gestaoacademica_programacao_dia` (programacaoid, data, com índice
  único por programação e dia) e `local_gestaoacademica_programacao_evento`
  (diaid, name, starttime, endtime, unidadeids, sortorder). `unidadeids` é
  **JSON em coluna de texto**, snapshot das unidades curriculares do evento.
  Horários são `char(5)` no formato `HH:MM`.
- `classes/local/servicos/programacao.php` é a porta de escrita: valida nome e
  código obrigatórios, recusa código duplicado na tabela e grava
  `timecreated`/`timemodified`/`usermodified`.
- **Tipo de agenda na agenda**: `salvar_agenda` exige `tipoid` de um tipo
  existente (`erro_agenda_tipo_obrigatorio`/`erro_agenda_tipo_invalido`) e,
  na mesma transação, cria a programação vazia da agenda. O formulário da etapa
  Agenda mostra um dropdown com os tipos cadastrados (`programacao_listar` →
  `tipos`), a lista ganha a coluna **Tipo de agenda** e o detalhe mostra o
  tipo. Um tipo em uso por agenda não pode ser excluído
  (`erro_tipo_agenda_em_uso`).
- **Códigos**: `programacao_proximo_codigo` gera `TAGD` (tipo de agenda),
  `AGDA` (agenda) e `MHRO` (modelo de horário) + 4 dígitos crescentes, pelo
  maior sufixo já gravado (regra geral na §6). A programação não tem código: o
  nome exibido é o da agenda.
- A programação exige `agendaid` e `modeloid` existentes
  (`erro_programacao_agenda_obrigatoria`/`_invalida`,
  `erro_programacao_modelo_obrigatorio`/`_invalido`) e ao menos um dia
  (`erro_programacao_dias_obrigatorios`). `salvar_programacao()` ignora o
  `id` do cliente: localiza (ou cria) a linha única da agenda e substitui os
  dias/eventos dela. Cada evento exige nome (`erro_evento_nome_obrigatorio`),
  início e término (`erro_evento_horario_obrigatorio`) e término depois do
  início (`erro_evento_horario_ordem`). As unidades curriculares do evento são
  validadas contra `local_gestaoacademica_unidade_curricular`
  (`erro_programacao_unidade_invalida`).
- **Cascata**: excluir um modelo remove os eventos dele; excluir
  uma agenda remove a programação, os dias e os eventos dela; excluir uma
  programação remove os dias e os eventos. Modelo em
  uso por programação é recusado (`erro_modelo_em_uso`).
- O atalho **Nova programação** fica na **Gestão de serviços**
  (`gestaoservicos`), com quatro etapas no mesmo drawer (§12): Tipo de agenda,
  Agenda, Modelo de horário (com eventos de nome, início e término) e
  **Edição de programação**. Ao excluir a agenda, a programação dela também
  sai. A 4.ª etapa começa com a escolha da agenda; ao selecioná-la,
  `programacao_por_agenda` carrega a programação única e os dias/eventos já
  gravados no calendário para edição. Clicar no dia apenas marca/desmarca a
  seleção, sem abrir diálogo; os detalhes/eventos de um dia ficam no botão
  **Detalhes** da lista de dias selecionados. Há o botão **Replicar modelo de
  horários nos dias selecionados** (copia os eventos do modelo para cada dia,
  sem duplicar evento idêntico) e o modal do dia com **Novo evento**,
  **Editar** e **Excluir**; cada evento escolhe uma ou mais unidades
  curriculares em multiselect. O detalhe somente leitura usa
  `programacao_detalhar` e mostra dias, eventos e unidades curriculares, além
  do histórico de auditoria (entidades `tipo`, `agenda`, `modelo` e
  `programacao`).

#### Publicação

- Tabelas: `local_gestaoacademica_publicacao_modelo` (name, code, description,
  tipoid, `template` e `slots` em JSON) e
  `local_gestaoacademica_publicacao_post` (publicacaoid, modeloid, `texto` já
  renderizado e `valores` em JSON por token). O tipo e o fluxo reusam as
  tabelas da enquete com `modalidade = publicacao` (`_enquete_tipo` e
  `_enquete`), como os informes: não criar tabelas paralelas de tarefa, etapa,
  caixa ou parecer. A `_caixa` ganhou `origem`/`origemid` para identificar o
  post entregue (`origem = publicacao`), sem uma segunda caixa.
- `classes/local/servicos/publicacoes.php` é a porta de escrita:
  - tipo: `TPBL` + 4 números, `modalidade = publicacao` e fila validada por
    `tarefas::normalizar()` (1+ análises e exatamente 1 arquivamento por
    último); excluir tipo com modelo é recusado
    (`erro_tipo_publicacao_em_uso`).
  - modelo: `MPBL` + 4 números, exige `tipoid` de publicação, `template` com ao
    menos um token e um `slots` na ordem dos tokens com tipo conhecido
    (`texto`, `usuarios`, `cargos` ou `data`); chave `{{...}}` incompleta é
    recusada. O código é preservado na edição e modelo já usado por publicação
    não é excluído (`erro_modelo_publicacao_em_uso`).
  - publicação: `PBLC` + 4 números gerado na gravação (a `_enquete` exige
    código único); normaliza os valores por token, exige todas as listas com o
    **mesmo tamanho** (uma posição por linha), renderiza o texto e grava o post
    em `_publicacao_post` na mesma transação em que copia a fila do tipo
    (`tarefas::copiar_para_enquete`) e entrega a primeira tarefa
    (`caixas::entregar_etapa_inicial`). Publicação não tem perguntas nem
    respostas: não passa por `caixa_responder`.
  - **linhas explícitas**: usuários, cargos e unidades são gravados como listas
    de ids **na ordem das linhas** e sem deduplicar (`comum::ids_lista()`),
    porque a posição é o pareamento: a mesma pessoa pode ter dois cargos ou
    duas unidades e o mesmo cargo pode valer para duas pessoas. Deduplicar
    (`ids_array()`) recusava a segunda linha ou desalinhava os pares.
  - **privacidade**: o `valores` do post guarda ids de usuários; o provider
    (`CAMPOS_JSON_USUARIOS` não serve para estrutura aninhada) chama
    `publicacoes::remover_usuario()`/`remover_usuarios()` na exclusão, que tira
    a **posição** do usuário de todas as listas e rerrenderiza o `texto` (ou o
    zera quando não sobra linha). `usuario_citado()`/`usuarios_citados()` e
    `publicacoes_do_usuario()` alimentam contexto, exportação e eliminação.
- **Slots do template**: `texto` (livre), `usuarios` (lista de usuários do
  Moodle), `cargos` (lista de cargos da estrutura) e `data` (input
  `type=date`, gravada como `aaaa-mm-dd`). O template é repetido uma vez por
  **linha**, com texto e data repetidos: `{{usuarios}} foi designado para
  {{cargos}}` com as linhas Frederico+docente e José+chefe sai “Frederico foi
  designado para docente, José foi designado para chefe”. O post guarda o
  texto renderizado **e** o JSON dos valores.
- **Nova publicação**: um único dropdown de modelo; a tela mostra o template,
  um campo por slot de texto/data e uma **tabela de linhas**, cada linha com um
  select por slot de lista (pessoa + cargo + unidade na mesma linha), com
  Adicionar/Remover. A publicação entra na caixa de entrada do responsável pela
  **primeira tarefa**; análise e arquivamento seguem as telas comuns
  (`analise_listar`/`arquivo_listar` com modalidade `publicacao`) e o parecer é
  por etapa.
- **Boletim**: no arquivamento (`arquivadaem > 0`), `publicacoes::entregar_boletim()`
  grava uma linha `caixa = boletim` por usuário ativo (exceto o guest) com
  `origem = publicacao` e `origemid` = id do post; o card **Boletim** de Caixas lê
  `boletim_listar`, filtra por **tipo de publicação** e mostra o texto renderizado e a data de
  arquivamento (§11); em fluxo, não aparece.
- O atalho **Nova publicação** fica na Gestão de serviços (`gestaoservicos`),
  com três etapas no mesmo drawer (§12): Tipo, Modelo e Publicação.
  **Cadastrados** e o detalhe somente leitura usam `publicacao_detalhar`
  (entidades `tipo`, `modelo` e `publicacao`) e a trilha de auditoria
  (`publicacao_salvar`/`publicacao_excluir`).

### CSV: exportação, importação e cabeçalhos

Fonte única de exportação, modelo, prévia e importação de todas as seções.
Etapa que não aparece em `csv::ENTIDADES` **não** tem CSV — hoje é o caso da
lista de presença e de currículo, cursos e projetos.

- **Entidades** (`csv::ENTIDADES`): `csv.php` lê e grava o CSV de **cada
  etapa**: `grupo`, `turma`, `subturma`, `tipo`, `modelo`, `enquete`, `cargo`,
  `setor`, `vinculo`, as cinco etapas do currículo (`tipo_uc`, `unidade`,
  `ementa`, `tipo_conteudo`, `elemento`) e as etapas dos fluxos de informes (`informe_tipo`,
  `informe`), especialidades (`quadro`, `especialidade`), competências/perfis
  (`competencia_tipo`, `competencia`, `perfil`), funções/contextos (`funcao`,
  `contexto`), programação (`agenda_tipo`, `agenda`, `horario_modelo`,
  `programacao`) e publicações (`publicacao_tipo`, `publicacao_modelo`,
  `publicacao`). Cada entidade tem o seu cabeçalho (`csv::CABECALHOS`):
  - grupo: `tipo,nome,codigo,descricao,usuarios,coortes`
  - turma: `tipo,nome,codigo,descricao,usuarios,grupos`
  - subturma: `tipo,nome,codigo,descricao,usuarios,turmas`
  - tipo: `tipo,nome,codigo,descricao,tarefas`
    (`analise:usuario|arquivamento:usuario`, na ordem do fluxo)
  - modelo: `tipo,nome,codigo,descricao,perguntas` (JSON com `tipo`,
    `enunciado` e, em `alternativas5`, `alternativas`)
  - enquete: `tipo,nome,codigo,tipocodigo,modelocodigo,grupos,datainicio,datafim,anonima`
    (o `codigo` é gerado pelo sistema e serve só de referência na exportação)
  - cargo/setor: `tipo,nome,codigo,descricao`
  - vínculo: `tipo,usuario,cargos,setores` (usuário por username ou id)
  - tipo de unidade curricular: `tipo,nome,codigo,descricao`
  - unidade curricular: `tipo,nome,codigo,descricao,tipocodigo`
  - ementa: `tipo,nome,codigo,descricao,unidades`
  - tipo de conteúdo de aprendizagem: `tipo,nome,codigo,descricao`
  - conteúdo de aprendizagem:
    `tipo,nome,codigo,descricao,ementas,competencias,tiposconteudo`
    (o `codigo` das cinco etapas do currículo é gerado pelo sistema:
    `TUCR`/`UCLR`/`EMTA`/`TCAP`/`ELCR` + 4 números, com a coluna só de referência)
  - tipo de informe: `tipo,nome,codigo,descricao,tarefas` (mesma fila do tipo
    de enquete; código `TIFM` automático, coluna só de referência)
  - informe: `tipo,codigo,tipocodigo,descricao` (o informe não tem nome: a
    descrição identifica; `codigo` é **obrigatório**, `IFME` + 4 números)
  - quadro: `tipo,nome,codigo,descricao` e especialidade:
    `tipo,nome,codigo,descricao,quadros` (códigos `QADR`/`ESPC` automáticos)
  - tipo de competência: `tipo,nome,codigo,descricao`, competência:
    `tipo,nome,codigo,descricao,tipocodigo`, perfil:
    `tipo,nome,codigo,descricao,competencias`, tipo de função:
    `tipo,nome,codigo,descricao` e função cognitiva:
    `tipo,nome,codigo,descricao,tipocodigo`
    (`TCMP`/`COMP`/`PEFL`/`TFCG`/`FCOG`)
  - função operacional: `tipo,nome,codigo,descricao,especialidades` e contexto
    de emprego: `tipo,nome,codigo,descricao,funcoes,competencias`
    (`FOOP`/`CXEP`; as competências são opcionais e podem ir vazias)
  - tipo de agenda: `tipo,nome,codigo,descricao`, agenda:
    `tipo,nome,codigo,descricao,tipocodigo` e modelo de horário:
    `tipo,nome,codigo,descricao,eventos` (`TAGD`/`AGDA`/`MHRO`); `eventos` é
    um JSON de lista com `name`, `starttime` e `endtime` (`HH:MM`)
  - programação: `tipo,agendacodigo,modelocodigo,dias` (sem nome e sem código
    próprios: o nome exibido é o da agenda; `dias` é um JSON de lista com
    `data` (`aaaa-mm-dd`) e `eventos` com `name`, `starttime`, `endtime` e
    `unidadeids`)
  - tipo de publicação: `tipo,nome,codigo,descricao,tarefas` (mesma fila do
    tipo de enquete; código `TPBL` automático)
  - modelo de publicação: `tipo,nome,codigo,descricao,tipocodigo,template,slots`
    (código `MPBL` automático; `template` é a frase com tokens `{{token}}` e
    `slots` é um JSON de lista com `token` e `tipo`)
  - publicação: `tipo,modelocodigo,valores` (`valores` é um JSON de objeto
    token → valor; as listas de usuários/cargos/unidades vêm na ordem das
    linhas e podem repetir o mesmo id, e o código `PBLC` é gerado na gravação)

  Listas separadas por `|`; saída com `;` e BOM (Excel pt-BR), leitura aceita
  `,` ou `;`. O cabeçalho é lido **por nome**, em qualquer ordem, e precisa ter
  exatamente as colunas da entidade: coluna a mais ou a menos recusa o arquivo.
- Exportação, modelo, prévia e importação são as ações `exportar` (view),
  `modelo` (manage), `previa` (manage) e `importar` (manage) do `ajax/api.php`,
  com o payload `entidade`. O modelo é gerado com o usuário da sessão no
  exemplo de fluxo e de vínculo.
  Não existem `gestaoservicos/exportar.php` nem `gestaoservicos/modelo.php`.
- Upload em massa é por etapa: o CSV enviado só pode conter linhas daquela
  entidade (`csv::analisar($csv, $entidade)` e
  `csv::importar($csv, $entidade, $userid)`); linhas de outra entidade viram
  erro de prévia, nunca importação silenciosa. Enquete importada segue as
  mesmas regras do formulário (cópia do fluxo e entrega nas caixas).
- **Exportar CSV** (`BotaoExportar.svelte`): existe nas etapas com entidade em
  `csv::ENTIDADES`, no formato que a importação aceita. **Não** existe na lista
  de presença (tipo, motivo e lista) nem nas etapas de currículo, cursos e
  projetos — essas não têm entidade CSV, então tela nova só ganha o botão
  depois de a entidade existir em `csv.php`.

#### Exemplos de CSV por etapa

Cada bloco abaixo é um arquivo completo: a primeira linha é o cabeçalho e a
segunda, um registro válido. Troque nomes, códigos e usuários pelos cadastrados
do site — `usuario` é o **username** do Moodle, não o nome completo. A
importação sempre **cria** registros: o código `...9001` precisa estar livre e
código repetido vira erro de prévia, nunca atualização silenciosa (a exceção é
vínculo, único por usuário). O botão **Baixar arquivo de exemplo** gera estes
mesmos formatos com dados reais do site.

**Grupo** (etapa Grupo, em Grupos, turmas e subturmas):

```csv
tipo;nome;codigo;descricao;usuarios;coortes
grupo;Grupo exemplo;GRPO9001;Descrição do grupo;docente01;
```

**Turma** (etapa Turma):

```csv
tipo;nome;codigo;descricao;usuarios;grupos
turma;Turma exemplo;TRMA9001;Descrição da turma;docente01;Grupo exemplo
```

**Subturma** (etapa Subturma):

```csv
tipo;nome;codigo;descricao;usuarios;turmas
subturma;Subturma exemplo;STMA9001;Descrição da subturma;docente01;Turma exemplo
```

**Tipo de enquete** (etapa Tipo, em Enquetes):

```csv
tipo;nome;codigo;descricao;tarefas
tipo;Tipo de enquete exemplo;TENQ9001;Fluxo padrão;analise:docente01|arquivamento:docente01
```

O campo `tarefas` segue a ordem do fluxo: uma ou mais `analise:username` e um
único `arquivamento:username` no fim. Sem uma análise e um arquivamento, a
prévia recusa a linha.

**Modelo de enquete** (etapa Modelo):

```csv
tipo;nome;codigo;descricao;perguntas
modelo;Modelo de clima;TMEQ9001;Perguntas de exemplo;"[{ ""tipo"": ""escala10"", ""enunciado"": ""Como você avalia o atendimento?"" }]"
```

`perguntas` é um JSON em uma única célula: `tipo` é `curta`, `longa`,
`alternativas5`, `numerica`, `escala10` ou `likert5`; `enunciado` é obrigatório;
`alternativas5` exige `alternativas` com exatamente 5 textos. No Excel/Calc,
mantenha a célula entre aspas e as aspas internas duplicadas, como no exemplo.

**Enquete** (etapa Enquete):

```csv
tipo;nome;codigo;tipocodigo;modelocodigo;grupos;datainicio;datafim;anonima
enquete;Enquete de clima;;TENQ9001;TMEQ9001;Grupo exemplo;01/01/2027;31/12/2027;Não
```

`tipocodigo` e `modelocodigo` precisam existir (códigos de Tipo e Modelo) e
`grupos` aceita nome ou `Nome#id`. As datas são `dd/mm/aaaa` (ou
`aaaa-mm-dd`) e o encerramento é inclusivo até o fim do dia. `codigo` é gerado
pelo sistema: deixe vazio na importação; na exportação ele aparece só como
referência. `anonima` aceita `Sim`/`Não`. Importar uma enquete copia o fluxo do
tipo e entrega nas caixas, como o formulário.

**Cargo** (etapa Cargo, em Estrutura):

```csv
tipo;nome;codigo;descricao
cargo;Cargo exemplo;CRGO9001;Analisa as enquetes
```

**Setor** (etapa Setor):

```csv
tipo;nome;codigo;descricao
setor;Setor exemplo;STOR9001;Setor acadêmico
```

**Vínculo** (etapa Vínculo):

```csv
tipo;usuario;cargos;setores
vinculo;docente01;Cargo exemplo;Setor exemplo
```

Cargos e setores são separados por `|` (`Cargo exemplo|Cargo arquivista`) e
aceitam nome ou `Nome#id`. O vínculo é único por usuário: importar de novo o
mesmo username atualiza cargos e setores.

**Tipo de unidade curricular** (etapa Tipo de unidade curricular, na Gestão
curricular):

```csv
tipo;nome;codigo;descricao
tipo_uc;Optativa;TUCR9001;Unidade optativa do curso
```

**Unidade curricular** (etapa Unidade curricular):

```csv
tipo;nome;codigo;descricao;tipocodigo
unidade;Cálculo I;UCLR9001;Limites e derivadas;TUCR0001
```

`tipocodigo` precisa ser o **código** de um tipo já cadastrado (`TUCR0001`), então
importe o tipo antes. A coluna `codigo` da unidade é gerada pelo sistema e serve
só de referência: pode ir vazia.

**Ementa** (etapa Ementa):

```csv
tipo;nome;codigo;descricao;unidades
ementa;Ementa de Cálculo;;Limites e derivadas;Cálculo I
```

**Tipo de conteúdo de aprendizagem** (etapa Tipo de conteúdo de aprendizagem):

```csv
tipo;nome;codigo;descricao
tipo_conteudo;Conteúdo conceitual;;Conceitos e definições
```

**Conteúdo de aprendizagem** (etapa Conteúdo de aprendizagem):

```csv
tipo;nome;codigo;descricao;ementas;competencias;tiposconteudo
elemento;Limites;;Introdução ao cálculo;Ementa de Cálculo;Raciocínio lógico;Conteúdo conceitual
```

Unidades, ementas, competências e tipos de conteúdo usam `|` e aceitam nome ou
`Nome#id`, como nos demais arquivos. A **ordem do currículo** vale para o
upload: tipo → unidade → ementa → tipo de conteúdo → elemento, porque cada etapa
resolve as referências da anterior.

**Tipo de informe** (etapa Tipo de informe, em Informes):

```csv
tipo;nome;codigo;descricao;tarefas
informe_tipo;Informe de estágio;;Fluxo do informe;analise:docente01|arquivamento:docente01
```

Mesma fila do tipo de enquete: ao menos uma `analise:username` e um único
`arquivamento:username` no fim. O código é gerado pelo sistema.

**Informe** (etapa Informe):

```csv
tipo;codigo;tipocodigo;descricao
informe;IFME0001;TIFM0001;Relato de estágio do semestre
```

O informe **não tem nome**: a descrição identifica o registro. `codigo` é
obrigatório (diferente das demais etapas) e `tipocodigo` precisa ser o código de
um tipo de informe. Importar um informe cria também o fluxo nas caixas, como o
formulário.

**Quadro** (etapa Quadro, em Especialidades):

```csv
tipo;nome;codigo;descricao
quadro;Quadro de saúde;;Formações da área da saúde
```

**Especialidade** (etapa Especialidade):

```csv
tipo;nome;codigo;descricao;quadros
especialidade;Enfermagem;;Cuidado e gestão em enfermagem;Quadro de saúde
```

`quadros` usa `|` e aceita nome ou `Nome#id`, como as demais relações.

**Tipo de competência** (etapa Tipo de competência, em Competências, perfis e
funções cognitivas):

```csv
tipo;nome;codigo;descricao
competencia_tipo;Competências técnicas;;Agrupamento técnico
```

**Competência** (etapa Competência):

```csv
tipo;nome;codigo;descricao;tipocodigo
competencia;Raciocínio lógico;;Analisa situações e conclui;TCMP0001
```

**Perfil** (etapa Perfil):

```csv
tipo;nome;codigo;descricao;competencias
perfil;Perfil de gestão;;Competências esperadas do gestor;Raciocínio lógico
```

**Tipo de função** (etapa Tipo de função, em Competências, perfis e funções
cognitivas):

```csv
tipo;nome;codigo;descricao
funcao_cognitiva_tipo;Função executiva;;Processos de planejamento
```

**Função cognitiva** (etapa Função cognitiva):

```csv
tipo;nome;codigo;descricao;tipocodigo
funcao_cognitiva;Memória de trabalho;;Retenção temporária;TFCG0001
```

`tipocodigo` precisa ser o **código** de um tipo de função já cadastrado, então
importe o tipo antes. O código da função é `FCOG` + 4 números, gerado pelo
sistema.

**Função operacional** (etapa Função operacional, em Funções e contextos):

```csv
tipo;nome;codigo;descricao;especialidades
funcao;Coordenação de curso;;Coordena o colegiado;Enfermagem
```

**Contexto de emprego** (etapa Contexto de emprego):

```csv
tipo;nome;codigo;descricao;funcoes;competencias
contexto;Hospital universitário;;Contexto assistencial;Coordenação de curso;Raciocínio lógico
```

`funcoes` é obrigatório (ao menos uma função) e `competencias` é opcional: a
célula vazia grava o contexto sem competências, e a mesma lista separada por `|`
dos demais arquivos aceita nome ou `Nome#id`.

**Tipo de agenda** (etapa Tipo de agenda, em Programação):

```csv
tipo;nome;codigo;descricao
agenda_tipo;Agenda letiva;;Calendário do semestre
```

**Agenda** (etapa Agenda):

```csv
tipo;nome;codigo;descricao;tipocodigo
agenda;Agenda 2027.1;;Primeiro semestre de 2027;TAGD0001
```

Toda agenda pertence a um tipo de agenda: `tipocodigo` é obrigatório e precisa
ser o **código** de um tipo já cadastrado (`TAGD0001`), então importe o tipo
antes. Agendas criadas antes desta coluna existir ficam sem tipo (`—` na lista)
até serem editadas; a exportação delas sai com `tipocodigo` vazio e a prévia
recusa a reimportação.

**Modelo de horário** (etapa Modelo de horário):

```csv
tipo;nome;codigo;descricao;eventos
horario_modelo;Turno da manhã;;Aulas de 50 minutos;"[{ ""name"": ""Aula 1"", ""starttime"": ""08:00"", ""endtime"": ""08:50"" }]"
```

`eventos` é um JSON em uma única célula, com `name`, `starttime` e `endtime` em
`HH:MM` (término depois do início). Como no modelo de enquete, mantenha a célula
entre aspas e as aspas internas duplicadas no Excel/Calc.

**Programação** (etapa Programação):

```csv
tipo;agendacodigo;modelocodigo;dias
programacao;AGDA0001;MHRO0001;"[{ ""data"": ""2027-03-01"", ""eventos"": [{ ""name"": ""Aula 1"", ""starttime"": ""08:00"", ""endtime"": ""08:50"", ""unidadeids"": [] }] }]"
```

`agendacodigo` e `modelocodigo` precisam existir, e `dias` é um JSON de lista
com `data` (`aaaa-mm-dd`) e `eventos`. Cada evento aceita `unidadeids`
(ids de unidades curriculares, opcional); a programação não tem nome nem código
próprios — o nome exibido é o da agenda, e importar o mesmo arquivo de novo cria
outra programação.

**Tipo de publicação** (etapa Tipo, em Publicações):

```csv
tipo;nome;codigo;descricao;tarefas
publicacao_tipo;Tipo de publicação exemplo;TPBL9001;Fluxo de comunicados;analise:docente01|arquivamento:docente01
```

Mesma fila do tipo de enquete: uma ou mais `analise:username` e um único
`arquivamento:username` no fim. O código é gerado como `TPBL` + 4 números e a
coluna serve só de referência.

**Modelo de publicação** (etapa Modelo):

```csv
tipo;nome;codigo;descricao;tipocodigo;template;slots
publicacao_modelo;Modelo de comunicado;MPBL9001;Comunicado interno;TPBL0001;{{usuarios}} foi designado para {{cargos}};"[{ ""token"": ""usuarios"", ""tipo"": ""usuarios"" }, { ""token"": ""cargos"", ""tipo"": ""cargos"" }]"
```

`tipocodigo` precisa ser o **código** de um tipo de publicação já cadastrado. O
`template` é a frase com tokens `{{token}}` e `slots` é um JSON em uma única
célula, na ordem dos tokens: cada slot tem `token` e `tipo` (`texto`,
`usuarios`, `cargos` ou `data`). O código é `MPBL` + 4 números.

**Publicação** (etapa Publicação):

```csv
tipo;modelocodigo;valores
publicacao;MPBL0001;"{ ""usuarios"": [""docente01"", ""discente01""], ""cargos"": [""Coordenação de curso"", ""Docente""] }"
```

`valores` é um JSON de **objeto token → valor**: texto livre, listas de
usuários por `username` e de cargos por nome (ou `Nome#id`) separados por `|`
ou como lista, e data em `dd/mm/aaaa` ou `aaaa-mm-dd`. Cada posição das listas
é uma linha (a mesma pessoa/cargo pode repetir) e todas precisam ter o mesmo
tamanho. Importar uma publicação renderiza o texto, grava o post e copia o
fluxo do tipo, entregando a primeira tarefa nas caixas; o código `PBLC` é
gerado pelo sistema.

Regras comuns a todos os arquivos: o campo `tipo` repete o nome da etapa; listas
usam `|`; o separador de saída é `;` (a leitura também aceita `,`); o cabeçalho
é lido por nome, em qualquer ordem, e precisa ter exatamente as colunas da
etapa — coluna a mais ou a menos recusa o arquivo; `Nome#id` desambigua nomes
repetidos. Cada arquivo contém **uma única entidade** — linhas de outra etapa
viram erro de prévia.

### Gestão curricular

#### Unidades e currículo

- Tabelas:
  `local_gestaoacademica_unidade_curricular_tipo` (name, code, description),
  `local_gestaoacademica_unidade_curricular` (name, code, description, tipoid),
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
  `timecreated`/`timemodified`/`usermodified`.
- **Códigos**: `unidade_proximo_codigo` gera `TUCR`/`UCLR`/`EMTA`/`TCAP`/`ELCR`
  + 4 dígitos crescentes, pelo maior sufixo já gravado (regra geral na §6).
- **Conteúdo de aprendizagem**: exige ementas e tipos de conteúdo
  (`erro_elemento_tipo_conteudo_obrigatorio`; id inexistente vira
  `erro_elemento_tipo_conteudo_invalido`). As **competências são opcionais**: o
  plano de aprendizagem em ODT declara conteúdos sem competência relacionada e a
  importação precisa gravar o documento como está (erro de id continua sendo
  `erro_elemento_competencia_invalida`). O tipo de conteúdo é uma etapa própria
  do fluxo (TCAP), como o tipo de unidade, e a etapa do conteúdo mostra os tipos
  em multiselect com o filtro de consulta padrão.
- **Cascata**: excluir uma unidade curricular a remove do JSON das ementas; e
  excluir uma ementa a remove do JSON dos conteúdos de aprendizagem. O tipo de
  unidade em uso é recusado, e o tipo de conteúdo em uso por qualquer conteúdo
  de aprendizagem também (`erro_tipo_conteudo_em_uso`).
- A seção é `gestaopedagogica` (`gestaocuricular.php`), liberada por
  `local/gestaoacademica:view`/`:manage`. A página tem três
  atalhos, cada um com o seu fluxo no mesmo drawer (§12): **Nova unidade
  curricular** (Tipo de unidade, Unidade com tipo em dropdown único, Ementa com
  unidades em multiselect, Tipo de conteúdo de aprendizagem e Conteúdo de
  aprendizagem com ementas, competências opcionais e tipos de conteúdo em
  multiselect),
  **Novo currículo** (Tipo de módulo, Tipo de período, Currículo, Vínculos,
  Pré-requisitos, Tipo de avaliação e Avaliação) e **Novos cursos e projetos
  pedagógicos** (Tipo de curso, Curso acadêmico, Projeto pedagógico e Vínculo do
  curso). A etapa **Vínculo do curso** combina dropdowns únicos (curso, projeto,
  currículo e perfil de egresso) com multiselects (turmas e especialidades). Não
  existe mais atalho de projeto pedagógico: o projeto é criado dentro da etapa
  **Projeto pedagógico** do fluxo de cursos. **Cadastrados** e os detalhes são
  somente leitura; o detalhe da
  ementa lista os conteúdos de aprendizagem que a utilizam e abre cada um no mesmo
  detalhe.

#### Arquivo da unidade curricular (importação do ODT)

A seção **Arquivo** do drawer é o último item do fluxo de **Nova unidade
curricular**, depois de **Design** (a ordem é Novo, Cadastrados, Upload em
massa, Design e Arquivo), só nesse fluxo. Ela importa o documento padrão da unidade curricular
(`.odt`, também `.fodt`) e **não** tem etapas: os steps e a barra Voltar/Próximo
ficam escondidos, como no Design, e o título do drawer é
`Arquivo: unidade curricular`.

- **Documento**: seção *A. Identificação* (código do tipo de unidade
  curricular, nome da unidade e as ementas) e um bloco *B. Desdobramento da(s)
  ementa(s)* por ementa, com o título da ementa e a tabela
  `CONTEÚDOS DE APRENDIZAGEM | Código do tipo de conteúdo de aprendizagem |
  Código da competência`. O texto dos conteúdos e das ementas vive em listas
  aninhadas (`text:list`), então o parser lê os `text:p` da célula e ignora a
  numeração, que vem do estilo; células mescladas entram como vazias.
- **Só códigos**: o documento não traz nomes de tipo/competência. Todo código
  precisa existir no cadastro (`TUCR`, `TCAP`, `COMP`); código inexistente vira
  **pendência de erro** e **bloqueia** a importação, com a mensagem dizendo o
  código que falta. Os avisos (ementa que só aparece no bloco B, ementa sem
  conteúdo, conteúdo repetido, bloco sem título) não bloqueiam.
- **Reaproveitamento**: unidade (mesmo nome e tipo), ementa (mesmo nome na
  unidade) e conteúdo (mesmo nome na ementa) já cadastrados são reaproveitados —
  reimportar o mesmo documento não duplica nada. O que é criado mantém a ordem
  do currículo: unidade → ementas → conteúdos, com os códigos automáticos
  (UCLR/EMTA/ELCR).
- **Competências opcionais** no conteúdo de aprendizagem, como no documento.
- **Serviço**: `classes/local/servicos/unidade_arquivo.php` — `ler()` (parser
  puro, sem Moodle), `resolver()` (códigos → ids + pendências) e `importar()` /
  `importar_rascunho()` (transação delegada pela porta de escrita de
  `unidades`).
- **Prévia × gravação**: `ajax/arquivo.php` recebe o documento em
  `multipart/form-data` (`sesskey` + `arquivo`, até 10 MB), valida a extensão,
  guarda o arquivo no **rascunho do usuário** e devolve
  `{draftitemid, planos, pendencias, bloqueado}` — **nada** é gravado nem
  auditado ali. A gravação é a ação `unidade_arquivo_importar` (capability
  `manage`) em `ajax/api.php`: lê o rascunho, **reparseia** o arquivo, grava em
  uma transação, **audita uma linha** (ação `unidade_arquivo_importar`, entidade
  `unidade`, a mesma da gravação manual, para o histórico da unidade mostrar a
  importação) e apaga o rascunho. A tela confirma pelo `DialogoConfirmacao` antes de chamar a API.
- **Tela**: `frontend/src/gestaopedagogica/ArquivoUnidades.svelte`, com input
  de arquivo no padrão do import (`.sys-input`, como o CSV — não é anexo, então
  não usa `SeletorAnexo`), botão **Analisar arquivo**, cartões de prévia por
  unidade/ementa/conteúdo (tipo e competência resolvidos, selo de
  novo/já cadastrado) e **Importar unidade curricular** desabilitado enquanto
  houver pendência de erro.

#### Currículo

- Tabelas: `local_gestaoacademica_curriculo_modulo_tipo` (TMOD),
  `local_gestaoacademica_curriculo_periodo_tipo` (TPER),
  `local_gestaoacademica_curriculo` (CCLO, com `datainicio` obrigatória),
  `local_gestaoacademica_curriculo_vinculo` (currículo + unidade curricular +
  carga horária + módulo + período + `courseids` e `prerequisitoids` em JSON),
  `local_gestaoacademica_curriculo_avaliacao_tipo` (TAVA) e
  `local_gestaoacademica_curriculo_avaliacao` (AAPR, com
  `unidadecurricularids`, `avaliacaotipoids` e `quizids` em JSON).
- `classes/local/servicos/curriculos.php` é a porta de escrita: gera os códigos
  TMOD/TPER/CCLO/TAVA/AAPR + 4 dígitos, recusa código duplicado, valida as
  referências e grava `timecreated`/`timemodified`/`usermodified`. O código
  **nunca** vem do cliente e **não avança na edição**: o gravado é preservado (§6).
- O currículo exige **data de início** (`datainicio`, obrigatória na etapa
  Currículo) e a listagem de Cadastrados mostra essa coluna, ordenada da data
  mais recente para a mais antiga (registros antigos sem data ficam no fim).
- **Vínculos**: a tela envia a lista completa do currículo e o serviço
  reconcilia por id (atualiza as mantidas, cria as novas e exclui as removidas) — é
  o que permite editar e **acrescentar mais unidades curriculares**. Cada linha
  exige unidade curricular, carga horária somente com números, tipo de módulo e
  tipo de período; os cursos do Moodle são opcionais e a mesma unidade não pode
  aparecer duas vezes no currículo.
- **Pré-requisitos**: são da **unidade curricular vinculada**, não do currículo.
  A etapa escolhe o currículo, abre as unidades vinculadas a ele (os vínculos),
  seleciona a unidade que vai **receber** os pré-requisitos e então oferece as
  outras unidades do mesmo currículo como multiselect opcional (a própria
  unidade não entra). A gravação é `curriculo_prerequisitos_salvar` com
  `vinculoid` + `prerequisitoids`, no JSON do vínculo; unidade que sai do
  currículo é retirada dos pré-requisitos das demais.
- A lista de Cadastrados do passo Pré-requisitos mostra os vínculos (currículo,
  unidade curricular e pré-requisitos) e o Editar abre a etapa já com a unidade
  escolhida.
- **Avaliação**: multiselect de unidades curriculares e de tipos de avaliação,
  com vínculo opcional a quizzes. `curriculo_quizzes` só devolve quizzes dos
  cursos vinculados às unidades escolhidas (vínculos do currículo), então a tela
  nunca oferece quiz de curso sem vínculo; ao mudar as unidades a seleção é
  podada.
- **Exclusões em cascata**: excluir o currículo apaga os vínculos; excluir um
  tipo de módulo/período em uso ou um tipo de avaliação usado por avaliação é
  recusado; e `unidades::excluir()` chama `curriculos::remover_unidade()`, que
  apaga os vínculos e retira o id dos JSON de pré-requisitos e avaliações.
- A edição de vínculos e pré-requisitos é feita na própria etapa do drawer
  (seleciona o currículo e, no caso dos pré-requisitos, a unidade curricular,
  recarregando o que já está gravado), não em URL própria.

#### Projeto pedagógico

- Tabela: `local_gestaoacademica_projeto_pedagogico` (name, code PPCS +
  4 dígitos, description). O projeto guarda só a identificação: currículo e
  perfil de egresso agora pertencem ao vínculo do curso.
- `classes/local/servicos/projetos.php` é a porta de escrita: gera o PPCS e
  preserva o código na edição. A etapa **Projeto pedagógico** cria o projeto; a
  lista de Cadastrados edita e exclui. Os projetos cadastrados alimentam a
  seleção única **Projeto pedagógico** da etapa **Vínculo do curso**.
- O detalhe do projeto mostra nome, código, descrição e datas; os cursos que
  usam o projeto aparecem em **Cadastrados › Vínculo do curso**, que lê
  `local_gestaoacademica_curso_vinculo` por `projetoid`.
- **Cascata**: excluir o projeto (`projetos::excluir()`) apaga os vínculos que o
  usam; excluir um currículo (`curriculos::excluir()`), um perfil
  (`competencias::excluir()`), uma turma (`gestor::excluir()`) ou uma
  especialidade (`especialidades::excluir()`) retira o id das colunas JSON do
  vínculo.

#### Curso acadêmico

- Tabelas: `local_gestaoacademica_curso_tipo` (TCSO),
  `local_gestaoacademica_curso` (CRSO, com `tipoid`) e
  `local_gestaoacademica_curso_vinculo` (`cursoid`, `projetoid`, `curriculoid`
  e `perfilid` únicos; `turmaids` e `especialidadeids` em JSON).
- `classes/local/servicos/cursos.php` é a porta de escrita: gera TCSO/CRSO + 4
  dígitos, preserva o código na edição, grava o vínculo (`salvar_vinculo()`) e o
  remove (`excluir_vinculo()`). A etapa **Curso acadêmico** permite escolher o
  **tipo de curso** (`tipoid`, opcional: 0 = sem tipo); a lista e o detalhe
  mostram o nome do tipo e excluir um tipo em uso é recusado
  (`erro_curso_tipo_em_uso`).
- Etapa **Vínculo do curso**: quatro dropdowns únicos — **Curso acadêmico**,
  **Projeto pedagógico** (PPCS), **Currículo**
  (`local_gestaoacademica_curriculo`) e **Perfil de egresso**
  (`local_gestaoacademica_perfil`, o PEFL de "Novas competências, perfis e
  funções cognitivas") — e
  dois multiselects — **Turmas** (`local_gestaoacademica_turma`, da Gestão de
  serviços) e **Especialidades** (`local_gestaoacademica_especialidade`). Os seis
  campos são obrigatórios e a tela lista os vínculos gravados para consulta e
  exclusão.
- **Cascatas**: excluir o curso (`cursos::excluir()`) apaga os vínculos dele; os
  demais cadastros citados em **Projeto pedagógico** apenas retiram o id das
  colunas JSON do vínculo.

### Corpo docente

- Tabela: `local_gestaoacademica_classificador_relacao` (`questionid`,
  `tiporelacao` = `funcao` ou `conteudo`, `relacaoid`, `usermodified` e as
  datas), com índice único por `questionid + tiporelacao + relacaoid`. Uma
  tabela só para as duas relações: a gravação substitui as duas listas da
  questão na mesma transação.
- `classes/local/servicos/classificador.php` é a porta de escrita e leitura:
  `categorias()`, `questoes()` (versão atual de cada entrada), `questao()`
  (enunciado/alternativas), `funcoes()`, `conteudos()`, `relacoes()` e
  `salvar_relacoes()` (até 4 de cada, ids existentes, transação delegada).
- **Cascata**: excluir uma função cognitiva (`competencias::excluir()`) ou um
  conteúdo de aprendizagem (`unidades::excluir()`) chama
  `classificador::remover_relacao()` antes de apagar o registro.
- **Sem CSV**: a questão e a relação com o banco do Moodle não são entidade de
  `csv::ENTIDADES`; a seção não tem upload em massa.
- **Privacidade**: a tabela entra em `TABELAS_COM_USUARIO_MODIFICADOR`; na
  exclusão do usuário o `usermodified` é zerado e a relação (que é da questão,
  não do usuário) permanece.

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
  `<dialog class="sys-modal">` nativo com `showModal()`, `aria-labelledby` no
  `h2` do cabeçalho; o foco entra no diálogo, Esc fecha e o foco volta ao botão
  **Responder** que o abriu. Não voltar a abrir a resposta em drawer.
- **Análise (modal central)**: o detalhe/análise da etapa também usa
  `<dialog class="sys-modal gs-modal-analise">`, não o drawer da direita; o
  `h2` do cabeçalho é o rótulo acessível, Esc fecha e o foco volta ao botão que
  o abriu. O drawer esquerdo da seção continua sendo a navegação entre
  “Em análise” e “Analisadas”. No **informe**, na **publicação** e na **lista de
  presença** o fluxo e o histórico saem do modal: o botão **Detalhes** abre o
  `.sys-drawer-direita` não modal (§12), com cabeçalho, `.sys-faixa-escura`,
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
npm run build               # os seis modos, em sequência
npm exec -- vite build --mode caixas
npm exec -- vite build --mode gestaoservicos
npm exec -- vite build --mode gestaopedagogica
npm exec -- vite build --mode arquivo
npm exec -- vite build --mode relatorios
npm exec -- vite build --mode analises
```

- Um `--mode` por execução. O resultado (`amd/build/<secao>.min.js` + `.min.css`)
  **é versionado**: o Moodle não compila nada em produção.
- Rebuildar sempre que mudar `src/` ou `styles/theme.css`.
- Após gerar arquivos: `chgrp www-data -R .` e `chmod g+s` nos diretórios.
- **Nunca** servir `styles/theme.css` por `$PAGE->requires->css()`: é a fonte do
  Tailwind (`@import "tailwindcss/..."; @plugin "daisyui"`), não CSS pronto. O
  navegador resolveria os `@import` relativos e daria 404 em
  `styles/tailwindcss/*`. O CSS do tema chega **só** pelo bundle compilado.

## 20. Verificação (antes de dizer que está pronto)

Use os comandos de §19 e confirme:

- `php -l` sem erros nos arquivos alterados;
- `npm run typecheck` sem erros/avisos e bundle rebuildado;
- `upgrade.php` + `purge_caches.php` + limpeza de `localcache/requirejs`;
- `get_config('local_gestaoacademica', 'version')` igual ao `version.php`;
- assets `amd/build/<secao>.min.{js,css}` em HTTP 200 e página carregando;
- hook de navegação e capability conferidos.

Testes smoke usam **fixtures AJAX isoladas** e os bundles compilados; nunca dados
pessoais reais. Fluxos com permissão por papel exigem validação manual após a
atualização — registrar como pendência visível, não como verificado.

## 21. Armadilhas já encontradas

| Sintoma | Causa | Correção |
|---|---|---|
| `Failed opening required '/ddllib.php'` | `require(config.php)` reexecutado | usar `require_once` |
| 404 em `styles/tailwindcss/theme.css` | `theme.css` (fonte) servido cru | carregar só `amd/build/*.min.css` |
| App não monta após alteração | bundle não recompilado / cache do requirejs | rebuild + `purge_caches` + limpar `localcache/requirejs` |
| CSS do kit ausente na página | `shell::require_css()` chamado depois do `header()` | chamar antes de `$OUTPUT->header()` |
| Colisão de classes do Moodle | daisyUI sem prefixo | sempre `sys-*` |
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
| Detalhes de enquete/modelo mostra “Tipo ou modelo inexistente” (ou outro cadastro) | `DetalhesDrawer` mandava `entidade: 'tipo'` fixo para tipo, modelo e enquete, e `enquete_detalhar` busca na tabela da entidade pedida | enviar a entidade real (`enquete`, `modelo` ou `tipo`; o informe IFME usa `enquete`, a mesma `_enquete`) |

## 22. Checklist de alteração

- [ ] `menu.php` atualizado (se houver seção/view nova)
- [ ] Strings nos dois idiomas
- [ ] `version.php` elevado com comentário
- [ ] `php -l` + `npm run typecheck` + bundle rebuildado (§19)
- [ ] `upgrade.php` + `purge_caches.php` + requirejs (§20)
- [ ] Fila de tarefas do tipo validada (análises em ordem, arquivamento único e por último)
- [ ] Fluxo ponta a ponta exercitado (resposta → etapas → arquivamento) quando a regra mudar
- [ ] Mapa do fluxo conferido nos seis lugares (Detalhes da Gestão de serviços,
  Detalhes da Caixa, Análise, Arquivo, Relatório de informe e Relatório de
  registro): origem + etapas
  na ordem, responsável, selo (Concluída/Etapa atual/Aguardando), estado vazio,
  rolagem horizontal — **sem pareceres** e **sem nomes para respondentes na
  Caixa** (§12)
- [ ] Lista de Análise mostra a enquete para **todo** responsável por etapa de
  análise (atual, futura ou já concluída por ele), com “Em análise”/“Analisada” corretos
- [ ] Páginas e hook de navegação verificados
- [ ] Drawers conferidos na tela: fechamento por backdrop/Fechar/Esc, camadas
  independentes (esquerda e direita), Tab preso por `aprisionarFoco` e **retorno
  de foco ao gatilho** (§12/§17) — inclusive o histórico da Caixa, que volta ao
  botão "Detalhes" (ou ao painel aberto)
- [ ] Nenhum CSS-fonte servido cru, nenhum hex solto, nenhum `window.confirm`
