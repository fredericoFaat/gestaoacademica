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
- **Gestão de serviços** (`gestaoservicos`): implementação real com tabelas
  próprias, CRUD de grupos/turmas/subturmas, estrutura organizacional
  (setor/cargo/vínculo), enquetes (tipo/modelo/enquete) e informes (tipo/informe
  com anexo opcional), drawer, assistente em etapas, lista de cadastrados,
  upload/exportação CSV, detalhe somente leitura e APIs assíncronas. O **tipo de
  enquete** e o **tipo de informe** definem a fila de tarefas do fluxo (análises
  em ordem e a tarefa de arquivamento, obrigatória, por último), cada uma com um
  responsável — não há mais cargo, analistas ou arquivistas no tipo.
- **Gestão pedagógica** (`gestaopedagogica`): seis atalhos — **Novas
  competências e perfis** (tipo de competência TCMP, competência COMP e perfil
  PEFL), **Novas funções e contextos** (função operacional FOOP e contexto de
  emprego CXEP), **Nova unidade curricular** (tipo TUCR, unidade UCLR, ementa
  EMTA e elemento curricular ELCR), **Novo currículo** (tipo de módulo TMOD,
  tipo de período TPER, currículo CCLO, vínculos da unidade curricular com
  carga horária/módulo/período/cursos e os pré-requisitos por vínculo, tipo de
  avaliação TAVA e avaliação AAPR), **Novo projeto pedagógico** (PPCS com
  currículos e perfis de egresso) e **Novo curso acadêmico** (tipo de curso
  TCSO e curso CRSO com projeto pedagógico, turma e especialidade). Cada etapa
  tem formulário, lista de cadastrados, detalhe somente leitura e exclusão
  confirmada. O CSV por etapa continua restrito às nove entidades da Gestão de
  serviços.
- **Caixas** (`caixas`): caixa de entrada/saída por usuário, resposta de
  enquete com validação do modelo, histórico simples de movimentações e **mapa
  do fluxo** no drawer Detalhes (sem pareceres). Depois da resposta a enquete
  caminha pela fila de tarefas do tipo. O fluxo completo está na §11.
- **Relatório** (`relatorios`): dois atalhos — **Relatório de enquetes** e
  **Relatório de informe**. O de enquete traz o resumo por enquete (situação,
  enviados, respondidos, pendentes e taxa) e as respostas obtidas; o de informe
  lista os informes existentes (tipo, recebido em, etapa atual, situação e
  pareceres). O resultado consolidado de cada um (enquete: estatísticas e
  gráficos por questão; informe: descrição, anexo e mapa do fluxo) abre no
  **drawer da direita**, com pareceres, CSV, impressão e auditoria, como o
  detalhe do Arquivo (§12). `relatorio_listar` devolve `respostas`, `enquetes`
  e `informes`; o detalhe do informe usa `informe_detalhar` e a trilha da
  entidade `informe`.
- **Análise** (`analises`): dois atalhos no cartão da seção — **Análise de
  enquete** e **Análise de informe**. Cada um abre o mesmo drawer restrito à
  sua modalidade, com as enquetes/informes em que o usuário tem **alguma** etapa
  de análise — a atual, as futuras e as já concluídas por ele —, separadas em
  “Em análise” e “Analisadas” no menu lateral; resultado consolidado, histórico
  de etapas e conclusão da etapa com parecer.
- **Arquivo** (`arquivo`): dois atalhos — **Arquivo de enquete** e **Arquivo de
  informe** —, cada um com os registros da sua modalidade cuja etapa de
  arquivamento atual é do usuário, separados em pendentes e arquivadas no menu
  lateral, com finalização (`arquivadaem`/`arquivadapor`). Arquivar encerra o
  fluxo daquele registro.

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
  `entries`). Compilar com `npm exec -- vite build --mode <nome>` — **um modo por
  build**; múltiplas entradas no mesmo build quebram a exportação do `init`.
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

## 3. Estrutura de arquivos

```
gestaoacademica/
├── version.php                 # component, version, requires
├── index.php                   # PÁGINA PRINCIPAL (grade de cartões)
├── caixas.php  gestaoservicos.php  gestaopedagogica.php
├── arquivo.php  relatorio.php  analise.php          # uma página por seção
├── ajax/api.php                # ações assíncronas de todas as seções
├── ajax/upload.php             # rascunho do anexo do informe (multipart)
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
│   │                           # funcoes.php, unidades.php, curriculos.php,
│   │                           # projetos.php, cursos.php, tarefas.php,
│   │                           # caixas.php, relatorios.php (serviço)
│   └── privacy/provider.php    # metadados, exportação e exclusão (§16)
├── lang/pt_br/  lang/en/       # strings espelhadas
├── styles/theme.css            # FONTE do padrão visual (não servir cru)
├── styles/page.css             # CSS puro: esconde #page-header h1/h2
├── frontend/
│   ├── vite.config.ts          # uma entrada por --mode
│   └── src/
│       ├── lib/                # tipos, mount, foco (focus trap) e componentes compartilhados
│       ├── caixas/             # main.ts + app.css + CaixasEnquete.svelte
│       ├── gestaoservicos/     # app do drawer, wizard, lista, detalhes e upload
│       ├── gestaopedagogica/   # competências, perfis, funções, contextos e currículo
│       ├── relatorios/         # main.ts + app.css + RelatoriosPainel.svelte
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
  ordem visual (Seção 6). Não há parágrafo com o nome da área acima do título,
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

**Exceção**: `lib/MapaFluxo.svelte` (§12) usa utilitários Tailwind no desenho,
por ser o mesmo componente do divisaodeensino. Fora dele, componente novo segue
`sys-*`/CSS local — os utilitários não são a convenção do plugin. Os utilitários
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
  `--sys-fundo-subtil`, `--sys-card-destaque-*`).

Componentes compartilhados (usar as classes, não copiar CSS):

| Uso | Classe / recurso |
|---|---|
| Cartão | `.sys-card` + `.sys-card-body` + `.sys-card-title` / `.sys-card-texto`; destaque usa `.sys-card` com `bg-base-200` |
| Botões | `.sys-btn sys-btn-primary` (principal) / `sys-btn-outline sys-btn-primary` (secundário) / `sys-btn-outline sys-btn-error` (perigo) / `sys-btn-outline` (cancelar/voltar) / `sys-btn-sm` / `sys-btn-xs` / `sys-btn-ghost` (cabeçalho do drawer) |
| Tabela | `overflow-x-auto` + `.sys-table` |
| Chip/etiqueta | `.sys-badge` + `.sys-badge-ghost` (neutro) / `.sys-badge-warning`, `.sys-badge-success` (estado) |
| Campo e textarea | `.sys-label`, `.sys-input`, `.sys-textarea`; `.sys-field` existe no tema, mas o app usa `.gs-campo` |
| Seletor de arquivo | `SeletorAnexo.svelte` (padrão do plugin): `.gs-anexo` > `.gs-anexo-campo` (input nativo oculto) + `.gs-anexo-area` (label com `.gs-anexo-icone`, `.gs-anexo-texto`, `.gs-anexo-nome`, `.gs-anexo-botao`) e `.gs-arquivo-ok` |
| Etapas | `.sys-steps` + `.sys-step`; etapa ativa/concluída recebe `.sys-step-primary` (azul) |
| Estado vazio | `.sys-vazio`, `.sys-muted` |
| Cabeçalho de tela / view | `.sys-page-heading .sys-faixa-escura`; conteúdo empilhado na ordem do markup |
| Cabeçalho de drawer | `.sys-drawer-cabecalho .sys-faixa-escura` ocupa a largura toda; botão Fechar absoluto no canto direito, sobre a faixa |
| Grade de cartões da tela Principal | `.sys-grade` |
| Grade da seção e fileira de atalhos | `.gs-app` + `.sys-card-atalho .gs-atalhos` (atalhos **sempre centralizados**, como no Arquivo; não sobrescrever `justify-content` no componente) |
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
  como marcador único de “sem data”. Não escrever `toLocaleDateString`/
  `toLocaleString` nem fallback próprio (`''`/`'—'`) dentro de componente: é a
  divergência de marcador que aparecia entre as listas.

- **Botão quadrado** (`.sys-btn-quadrado`): 3rem × 3rem, `min-width: 3rem`,
  `padding: 0`, `border-radius: var(--sys-raio)`; nos cartões fica dentro de
  `.sys-card-atalho` (`display: flex; justify-content: center`) e, na sidebar
  dos drawers, em `.gs-menu` como `.gs-menu-item` (2,25rem). É quadrado, não
  pílula. **Cor:** o mesmo azul-marinho do fundo do cabeçalho (`--sys-dark`,
  `#003a79`), com ícone/fonte em **branco** (`#fff`) — não usar
  `sys-btn-primary` nem outra cor de botão. Use `.sys-btn sys-btn-quadrado`
  (sem `sys-btn-primary`); as variáveis `--sys-btn-bg`/`--sys-btn-fg` do
  daisyUI mantêm hover/active no azul escuro com o conteúdo branco. Enquanto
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
  (`page::home_icon()`); nos atalhos por modalidade, **enquete** usa
  `clipboard-list` e **informe** usa `file-text`. Na **Gestão de serviços**,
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
  enquete, Arquivo de enquete e Relatório de enquetes) e o informe usa
  `file-text` (Novo informe, Análise de informe, Arquivo de informe e
  Relatório de informe); o cartão da Principal continua com o ícone da seção
  (`page::home_icon()`). O SVG do informe é único em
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
| Gestão pedagógica | `graduation-cap` |
| Novas competências e perfis | `badge-check` |
| Novas funções e contextos | `briefcase` |
| Nova unidade curricular | `book-open` |
| Novo currículo | `book-marked` |
| Novo projeto pedagógico | `file-check` |
| Novo curso acadêmico | `school` |
| Em análise (menu) | `clock` |
| Concluída/arquivada (menu) | `check` |
| Relatório: aba Relatório | `chart-column` |

- Os cinco atalhos da **Gestão de serviços** têm um ícone próprio cada um:
  `users` (Novos grupos e turmas), `network` (Nova estrutura organizacional),
  `clipboard-list` (Nova enquete), `file-text` (Novo informe) e `layers`
  (Nova especialidade).
- A **Gestão pedagógica** tem seis atalhos com ícone próprio: `badge-check`
  (Novas competências e perfis), `briefcase` (Novas funções e contextos),
  `book-open` (Nova unidade curricular), `book-marked` (Novo currículo),
  `file-check` (Novo projeto pedagógico) e `school` (Novo curso acadêmico).
  O cartão da Principal mantém `graduation-cap` (`page::home_icon()`).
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
  `<dialog>` nativo com `showModal()`, botões Confirmar/Cancelar (variante
  `perigo`), Esc cancela, Enter confirma, clique no fundo cancela. O componente
  só apresenta; a decisão fica no App via `aoConfirmar`/`aoCancelar`.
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
- **Onde confirmar**: `FormularioCadastro.svelte` (salvar grupo/turma/subturma),
  `EstruturaForm.svelte` (setor, cargo e vínculo), `EnquetesForm.svelte` (tipo,
  modelo e encaminhamento da enquete), `UploadMassa.svelte` (importação),
  `caixas/CaixasEnquete.svelte` (resposta), `analises/DialogoParecer.svelte` e
  `analises/AnalisesEnquete.svelte` (parecer e conclusão da análise),
  `arquivo/ArquivoEnquete.svelte` (arquivamento),
  `relatorios/RelatoriosPainel.svelte` (parecer) e as listas de Cadastrados
  (`ListaCadastrados`, `ListaTiposEnquete`, `ListaModelosEnquete`,
  `ListaEnquetes`, `ListaItensEstrutura`, `ListaVinculos`) na exclusão.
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
  **depois** da mutação e **antes** de responder. Ações cobertas: `salvar`,
  `excluir`, `importar`, `estrutura_salvar`, `estrutura_excluir`,
  `estrutura_vinculo`, `enquete_salvar`, `enquete_excluir`, `parecer_salvar`,
  `etapa_concluir` e `caixa_responder`. Não duplicar o
  registro dentro dos serviços (`gestor`, `estrutura`, `enquetes`, `caixas`).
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
  (entrada/saída), lista da caixa ativa, botão **Responder** na entrada e
  `.sys-drawer-esquerda` **não modal** (abre pela esquerda) com o formulário por tipo de pergunta
  (`curta`, `longa`, `alternativas5`, `numerica`, `escala10`, `likert5`). O
  painel fecha por **Fechar** e **Esc**, devolve o foco ao gatilho e não fecha
  ao clicar fora; após enviar, muda para a saída e recarrega a lista.
- **Histórico**: `local_gestaoacademica_movimento` guarda usuário, origem,
  destino, quem executou e quando — registro comum, **sem** a cadeia SHA-256 da
  §10. O drawer da direita abre com o **mapa do fluxo** da enquete (etapas,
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
  e o anexo, quando houver; informe não tem perguntas/modelo nem respostas.
- **Detalhes do tipo de informe**: `ListaTiposInforme` abre o `DetalhesDrawer`
  (reuso do drawer do tipo de enquete, via `enquete_detalhar` na mesma tabela)
  com descrição, fila de tarefas e histórico de auditoria da entidade
  `informe_tipo`. Só leitura; editar e excluir continuam na própria lista.
- **API**: `informe_tipo_listar`, `informe_tipo_salvar`, `informe_tipo_excluir`,
  `informe_proximo_codigo`, `informe_listar`, `informe_detalhar` e
  `informe_salvar` (as leituras com `view`, as gravações com `manage`).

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
  (`.gs-menu-icone`). Ícones: `+` em Novo, lista em Cadastrados e upload em
  Upload em massa. O nome acessível fica em `aria-label`; o tooltip vem de
  `data-dica` + `::after` no `:hover` e no `:focus-visible` (fundo
  `--sys-dark`, texto branco, sombra do cartão). O estado ativo usa
  `.gs-menu-ativo` (fundo `--sys-dark`, ícone branco) e `aria-current="page"`.
  Não aumentar os botões, não devolver padding e não exibir o rótulo como
  texto.
  O tooltip precisa ficar em uma camada **acima** do conteúdo do drawer —
  inclusive do controle de escolher arquivo da seção **Upload em massa**
  (`input#gs-csv`, handler `escolher`): aplique `z-index` no `::after` (e
  contexto de empilhamento no item, se necessário) para ele não ser encoberto
  pelo seletor de arquivo.
- **Etapas persistentes (Gestão de serviços)**: o seletor de etapas e a barra
  **Voltar/Próximo** ficam no corpo do drawer, acima do conteúdo da seção, e
  aparecem em **todas** as seções do menu lateral — **Novo**, **Cadastrados** e
  **Upload em massa**. A barra fica **à direita** e **logo abaixo dos steps**.
  Trocar de seção não esconde os steps; trocar de etapa não troca a seção.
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
  `DetalhesDrawer.svelte` recebe `config`, `tipo`, `entidade`, `enquete`,
  `registro` e `aoFechar` — não repasse `aoEditar`/`aoExcluir` para ele nem
  recrie o rodapé de ações. Editar
  e Excluir ficam na lista de **Cadastrados**; a exclusão nunca usa
  `window.confirm`, abre `DialogoConfirmacao.svelte` (`<dialog>` nativo).
- **Mapa do fluxo**: `lib/MapaFluxo.svelte` com os passos de `lib/fluxo.ts`
  (`passosDoFluxo()`) aparece em quatro lugares:
  `DetalhesDrawer.svelte` (Gestão de serviços, entre os campos da enquete e a
  lista de grupos), `CaixasEnquete.svelte` (drawer **Detalhes** da Caixa, acima
  do histórico de movimentações) e os detalhes de `AnalisesEnquete.svelte` e
  `ArquivoEnquete.svelte`, no lugar da antiga lista “Fluxo”.
  - Dados: `enquete_detalhar`, `caixa_historico`, `analise_resultado` e
    `arquivo_resultado` → `etapas`, `etapaatual`, `criadopor` e `timecreated`.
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
  - **Sem pareceres no mapa**: o detalhe da Gestão de serviços exige `view` e
    não é o lugar da opinião interna de cada análise. O mapa mostra etapa,
    responsável e situação; parecer fica em Análise/Relatório.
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
  contêiner externo é `.gs-form` (`display: grid; gap: 1rem`).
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
- As etiquetas ficam em arrays no topo do componente (`itensMenu`,
  `passosGrupos`, `passosEstrutura`, `passosEnquete`), com os rótulos no próprio
  shell do drawer; não espalhar rótulos no markup nem criar prop `textos`.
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
  de JSON e o mesmo envelope `{sesskey, action, payload}` (helpers
  `operationApi`, `post()`). Nunca confiar apenas na checagem do frontend: a API
  reforça permissão e propriedade de cada operação.
- Leitura no `ajax/api.php` com `local/gestaoacademica:view`: `listar`,
  `detalhar`, `usuarios`, `coortes`, `proximo_codigo`, `usuarios_grupos`,
  `usuarios_turmas`, `exportar`, `enquete_listar`, `enquete_detalhar`,
  `enquete_proximo_codigo`, `relatorio_listar`, `relatorio_detalhar`,
  `estrutura_listar`, `estrutura_detalhar`, `estrutura_proximo_codigo`,
  `informe_tipo_listar`, `informe_proximo_codigo`, `informe_listar`,
  `informe_detalhar`, `competencia_proximo_codigo`, `competencia_listar`,
  `competencia_detalhar`, `perfil_proximo_codigo`, `funcao_listar`,
  `funcao_proximo_codigo`, `unidade_listar`, `unidade_detalhar`,
  `unidade_proximo_codigo`, `curriculo_listar`, `curriculo_detalhar`,
  `curriculo_proximo_codigo`, `curriculo_quizzes`, `projeto_listar`,
  `projeto_detalhar`, `projeto_proximo_codigo`, `curso_listar`,
  `curso_detalhar`, `curso_proximo_codigo` e `auditoria_listar`. Escrita com
  `local/gestaoacademica:manage`: `salvar`, `excluir`, `previa`, `modelo`,
  `importar`, `enquete_salvar`, `enquete_excluir`, `estrutura_salvar`,
  `estrutura_excluir`, `estrutura_vinculo`, `informe_tipo_salvar`,
  `informe_tipo_excluir`, `informe_salvar`, `competencia_salvar`,
  `competencia_excluir`, `perfil_salvar`, `perfil_excluir`, `funcao_salvar`,
  `funcao_excluir`, `unidade_salvar`, `unidade_excluir`, `curriculo_salvar`,
  `curriculo_excluir`, `curriculo_vinculos_salvar`,
  `curriculo_prerequisitos_salvar`, `projeto_salvar`, `projeto_excluir`,
  `projeto_vinculos_salvar`, `curso_salvar`, `curso_excluir` e
  `curso_vinculos_salvar`. O `fetch` usa `config.apiUrl`, a
  URL que a página passa para o bundle; o upload do informe usa o `ajax/upload.php`
  ao lado da API, com `FormData` (`sesskey` + `arquivo`).
- Caixas e fluxo (`ajax/api.php`): `caixa_listar`, `caixa_obter`,
  `caixa_responder`, `caixa_historico`, `analise_listar`, `analise_resultado`,
  `arquivo_listar`, `arquivo_resultado`, `arquivo_pendentes`,
  `parecer_salvar` e `etapa_concluir` dispensam capability. A autorização fina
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
  `ids_array()`/`ids_json()` (normalização das listas JSON: `int`, sem
  duplicatas e sem valores `<= 0`), `garantir_codigo_unico()` e
  `validar_ids()` (referência existente em outra tabela). Os serviços
  **delegam** para ela; não recopiar o laço de numeração, o `json_decode` com
  filtro nem o teste de código duplicado dentro de um serviço novo.
- **Código no cadastro**: os serviços cuja entidade é importável por CSV
  (grupo/turma/subturma, tipo, modelo, cargo/setor) aceitam o `code` do payload
  no cadastro novo, porque a importação precisa dele; os demais geram no
  servidor. Em todos, a edição usa o código já gravado e ignora o do cliente.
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
  **36 tabelas** do `install.xml`: `TABELAS_COM_USERID` guarda as que têm
  `userid`, `TABELAS_COM_USUARIO_MODIFICADOR` as que têm `usermodified` e
  `CAMPOS_JSON_USUARIOS` as colunas JSON com ids de usuários (`userids` dos
  grupos/turmas/subturmas); os cargos/setores do vínculo são ids e as respostas
  ficam em `_resposta`. Strings em
  `privacy:metadata:*` e `privacy:export:*` nos dois idiomas. Ao criar tabela
  nova com `userid`/`usermodified` ou coluna JSON de ids, atualizar o provider —
  e, se a tabela tiver `userid`, incluí-la em `TABELAS_COM_USERID`, que é a
  lista única usada pelas três rotinas de exclusão (foi a divergência dessa
  lista que deixou o parecer fora da exclusão em massa). Coluna JSON nova com
  ids de usuários entra em `CAMPOS_JSON_USUARIOS`.
- **Auditoria e privacidade**: as linhas da trilha (`_auditoria`) entram na
  exportação (ação, registro e data — o `dados` não é exportado porque carrega
  ids de terceiros) e são apagadas nas exclusões por usuário, por lista e por
  contexto. Apagar uma linha no meio da cadeia deixa o elo seguinte sem o
  registro anterior; isso é aceito, porque a exclusão de dado pessoal prevalece
  sobre a conferência histórica.

### Gestão de serviços: grupos, turmas e subturmas

- Tabelas: `local_gestaoacademica_grupo` (name, description, userids,
  cohortids), `local_gestaoacademica_turma` (name, code, description, groupids,
  userids) e `local_gestaoacademica_subturma` (name, code, description,
  turmaids, userids). As listas de ids são **JSON em coluna de texto**
  (`userids`, `cohortids`, `groupids`, `turmaids`): são snapshots do vínculo no
  momento da gravação.
- `classes/local/servicos/gestor.php` é a única porta de escrita: valida nome
  (obrigatório) e código (obrigatório em turma/subturma), sanitiza ids, grava
  `timecreated`/`timemodified`/`usermodified` e limpa referências ao excluir um
  grupo (remove o id de `groupids` das turmas) ou uma turma (remove de
  `turmaids` das subturmas).
- `usuarios.php` resolve usuários e coortes do Moodle; `csv.php` lê/gera o CSV
  de **cada etapa** (`csv::ENTIDADES`): `grupo`, `turma`, `subturma`, `tipo`,
  `modelo`, `enquete`, `cargo`, `setor` e `vinculo`. Cada entidade tem o seu
  cabeçalho (`csv::CABECALHOS`):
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
- Toda lista de Cadastrados tem **Exportar CSV** (`BotaoExportar.svelte`) com a
  entidade da própria etapa, no formato que a importação aceita.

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

Regras comuns a todos os arquivos: o campo `tipo` repete o nome da etapa; listas
usam `|`; o separador de saída é `;` (a leitura também aceita `,`); o cabeçalho
é lido por nome, em qualquer ordem, e precisa ter exatamente as colunas da
etapa — coluna a mais ou a menos recusa o arquivo; `Nome#id` desambigua nomes
repetidos. Cada arquivo contém **uma única entidade** — linhas de outra etapa
viram erro de prévia.

- **Tooltip da sidebar no Upload em massa**: o tooltip da opção **Upload em
  massa** (`data-dica` → `::after`) deve aparecer em uma camada **acima** do
  controle de escolher arquivo (`input#gs-csv`, `onchange={escolher}`), nunca
  atrás dele. Use `z-index` no tooltip e contexto de empilhamento no item da
  sidebar; garanta que o `overflow` do corpo do drawer não recorte o balão.
- Privacidade: as tabelas guardam **ids de usuários** (referências), não dados
  pessoais copiados. Ao criar o provider (§16), declarar as três tabelas.

### Gestão pedagógica: competências, perfis, funções, contextos e currículo

- Tabelas: `local_gestaoacademica_competencia_tipo` (name, code, description),
  `local_gestaoacademica_competencia` (name, code, description, tipoid),
  `local_gestaoacademica_perfil` (name, code, description, competenciaids),
  `local_gestaoacademica_funcao_operacional` (name, code, description,
  especialidadeids), `local_gestaoacademica_contexto_emprego` (name, code,
  description, funcaoids),
  `local_gestaoacademica_unidade_curricular_tipo` (name, code, description),
  `local_gestaoacademica_unidade_curricular` (name, code, description, tipoid),
  `local_gestaoacademica_unidade_curricular_ementa` (name, code, description,
  unidadecurricularids) e `local_gestaoacademica_unidade_curricular_elemento`
  (name, code, description, ementaids, competenciaids). `competenciaids`,
  `especialidadeids`, `funcaoids`, `unidadecurricularids` e `ementaids` são
  **JSON em coluna de texto**, snapshots das escolhas do multiselect, como
  quadros da especialidade.
- `classes/local/servicos/competencias.php` e
  `classes/local/servicos/funcoes.php` e
  `classes/local/servicos/unidades.php` são as portas de escrita: validam nome
  e código obrigatórios, recusam código duplicado na tabela e gravam
  `timecreated`/`timemodified`/`usermodified`.
- **Código automático, não editável na tela**: `competencia_proximo_codigo`
  devolve `TCMP`/`COMP` e `perfil_proximo_codigo` devolve `PEFL` + 4 dígitos;
  `funcao_proximo_codigo` devolve `FOOP`/`CXEP` e `unidade_proximo_codigo`
  devolve `TUCR`/`UCLR`/`EMTA`/`ELCR` + 4 dígitos crescentes, sempre calculado
  pelo maior sufixo já gravado. A tela mostra o campo como somente
  leitura e o serviço **ignora** o código do cliente: na criação usa o próximo
  gerado e, na edição, preserva o código já gravado.
- A competência exige `tipoid` existente (`erro_competencia_tipo_obrigatorio`,
  `erro_competencia_tipo_invalido`) e guarda só o nome do tipo na listagem
  (`tiponome`). Excluir um tipo em uso é recusado
  (`erro_competencia_tipo_em_uso`), para não deixar competência órfã.
- O perfil exige ao menos uma competência (`erro_perfil_competencia_obrigatoria`)
  e recusa id inexistente (`erro_perfil_competencia_invalida`). A função
  operacional exige ao menos uma especialidade
  (`erro_funcao_especialidade_obrigatoria`) e o contexto exige ao menos uma
  função (`erro_contexto_funcao_obrigatoria`), com os mesmos erros de id
  inválido (`..._invalida`).
- **Exclusões em cascata**: excluir uma competência a remove do JSON dos perfis
  e dos elementos curriculares; excluir uma função operacional a remove do JSON
  dos contextos; excluir uma especialidade a remove do JSON das funções
  operacionais; excluir uma unidade curricular a remove do JSON das ementas; e
  excluir uma ementa a remove do JSON dos elementos curriculares. Tudo em
  transação delegada, sem deixar referência órfã. O tipo de unidade em uso é
  recusado, como o tipo de competência.
- A seção é `gestaopedagogica` (`gestaopedagogica.php`), liberada por
  `local/gestaoacademica:view`/`:manage`; o cartão da Principal usa
  `atalho_gestaopedagogica` ("Novas competências e perfis"). A página tem quatro
  atalhos, cada um com o seu fluxo no mesmo drawer (§12): **Novas competências e
  perfis** (Tipo de competência, Competência com tipo em dropdown de seleção
  única, Perfil com competências em multiselect), **Novas funções e contextos**
  (Função operacional com especialidades em multiselect, Contexto de emprego com
  funções em multiselect), **Nova unidade curricular** (Tipo de unidade, Unidade
  com tipo em dropdown único, Ementa com unidades em multiselect e Elemento
  curricular com ementas e competências em multiselect) e **Novo currículo**
  (Tipo de módulo, Tipo de período, Currículo, Vínculos, Pré-requisitos, Tipo de
  avaliação e Avaliação), **Novo projeto pedagógico** (Projeto pedagógico e
  Vínculos) e **Novo curso acadêmico** (Tipo de curso, Curso acadêmico e
  Vínculos). **Cadastrados** e os detalhes são somente leitura; o detalhe da
  ementa lista os elementos curriculares que a utilizam e abre cada um no mesmo
  detalhe.

**Currículo (Novo currículo)**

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

**Projeto pedagógico (Novo projeto pedagógico)**

- Tabela: `local_gestaoacademica_projeto_pedagogico` (name, code PPCS +
  4 dígitos, description, `curriculoids` e `perfilids` em JSON).
- `classes/local/servicos/projetos.php` é a porta de escrita: gera o PPCS,
  preserva o código na edição e mantém os vínculos já gravados quando a etapa do
  projeto não envia as listas (§6).
- Etapa **Vínculos**: seleciona o projeto e faz dois multiselects obrigatórios —
  **Currículos** (`local_gestaoacademica_curriculo`) e **Perfis de egresso**
  (`local_gestaoacademica_perfil`, o PEFL de "Novas competências e perfis").
- O detalhe do projeto mostra também os **Cursos acadêmicos** que o apontam: o
  vínculo mora no curso (`projetoids`), então `projetos::listar()` e
  `detalhar()` leem os cursos e agrupam pelo id do projeto.
- **Cascatas**: excluir o projeto limpa a referência nos cursos acadêmicos;
  excluir um currículo (`curriculos::excluir()`) ou um perfil
  (`competencias::excluir()`) retira o id do JSON dos projetos.

**Curso acadêmico (Novo curso acadêmico)**

- Tabelas: `local_gestaoacademica_curso_tipo` (TCSO) e
  `local_gestaoacademica_curso` (CRSO, com `tipoid` e `projetoids`, `turmaids`
  e `especialidadeids` em JSON).
- `classes/local/servicos/cursos.php` é a porta de escrita: gera TCSO/CRSO + 4
  dígitos, preserva o código na edição e mantém os vínculos quando a etapa do
  curso não envia as listas. A etapa **Curso acadêmico** permite escolher o
  **tipo de curso** (`tipoid`, opcional: 0 = sem tipo); a lista e o detalhe
  mostram o nome do tipo e excluir um tipo em uso é recusado
  (`erro_curso_tipo_em_uso`).
- Etapa **Vínculos**: seleciona o curso e faz três multiselects obrigatórios —
  **Projetos pedagógicos** (PPCS), **Turmas** (`local_gestaoacademica_turma`, da
  Gestão de serviços) e **Especialidades**
  (`local_gestaoacademica_especialidade`).
- **Cascatas**: excluir o projeto pedagógico (`projetos::excluir()`), a turma
  (`gestor::excluir()`) ou a especialidade (`especialidades::excluir()`) retira o
  id do JSON dos cursos.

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
- **Resposta de enquete (Caixas, não modal)**: `.sys-drawer-esquerda` com
  `role="dialog"` e `aria-labelledby`, sem `aria-modal`; foco no painel ao
  abrir, retorno ao gatilho ao fechar, Esc fecha só o painel e clique fora não
  fecha.
- Estados com `aria-current="step"` (etapas do assistente) e
  `aria-current="page"` (aba ativa da sidebar), `aria-busy` (carregando),
  `role="status"`/`role="alert"` para mensagens, `aria-label` nas listas,
  seletores e mapas.
- Esc fecha diálogos e drawers; no assistente, fecha primeiro o detalhe e
  depois o drawer esquerdo; na Caixa, fecha o painel de resposta. O backdrop do
  drawer esquerdo também fecha.
- Todo controle interativo alcançável por teclado, com foco visível; a sidebar
  só de ícones expõe o rótulo em `aria-label` e tooltip em `data-dica`. O
  tooltip deve ficar em camada acima do conteúdo (inclusive do `input#gs-csv`
  do Upload em massa), não apenas visível por `opacity`.
- O **Fechar** do drawer fica no canto superior direito do cabeçalho, dentro da
  faixa escura, com nome acessível ("Fechar"), foco visível e sem cobrir o
  título; não usar um "X" sem rótulo.
- Proibido `window.confirm`/`window.alert` (Seção 8).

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

## 22. Checklist de alteração

- [ ] `menu.php` atualizado (se houver seção/view nova)
- [ ] Strings nos dois idiomas
- [ ] `version.php` elevado com comentário
- [ ] `php -l` + `npm run typecheck` + bundle rebuildado (§19)
- [ ] `upgrade.php` + `purge_caches.php` + requirejs (§20)
- [ ] Fila de tarefas do tipo validada (análises em ordem, arquivamento único e por último)
- [ ] Fluxo ponta a ponta exercitado (resposta → etapas → arquivamento) quando a regra mudar
- [ ] Mapa do fluxo conferido nos quatro lugares (Detalhes da Gestão de serviços,
  Detalhes da Caixa, Análise e Arquivo): origem + etapas na ordem, responsável,
  selo (Concluída/Etapa atual/Aguardando), estado vazio, rolagem horizontal —
  **sem pareceres** e **sem nomes para respondentes na Caixa** (§12)
- [ ] Lista de Análise mostra a enquete para **todo** responsável por etapa de
  análise (atual, futura ou já concluída por ele), com “Em análise”/“Analisada” corretos
- [ ] Páginas e hook de navegação verificados
- [ ] Drawers conferidos na tela: fechamento por backdrop/Fechar/Esc, camadas
  independentes (esquerda e direita), Tab preso por `aprisionarFoco` e **retorno
  de foco ao gatilho** (§12/§17) — inclusive o histórico da Caixa, que volta ao
  botão "Detalhes" (ou ao painel aberto)
- [ ] Nenhum CSS-fonte servido cru, nenhum hex solto, nenhum `window.confirm`
