# AGENTS.md — local/gestaoacademica

Padrões obrigatórios para qualquer nova implementação ou alteração no plugin
`local_gestaoacademica` (Moodle 4.5+).

---

## 1. Estado atual e escopo

O plugin tem **duas seções implementadas de ponta a ponta** e uma ainda em
estado vazio. O que existe hoje:

- **Página principal** (`index.php`): grade de cartões das seções, um cartão por
  seção acessível, com título, descrição e botão quadrado de 3rem que navega
  para a seção. O item raiz do menu principal aponta para ela.
- **Gestão de serviços** (`gestaoservicos`): implementação real com tabelas
  próprias, CRUD de grupos/turmas/subturmas, drawer, assistente em etapas,
  lista de cadastrados, upload/exportação CSV, detalhe somente leitura e APIs
  assíncronas. O cartão da seção abre o assistente; não é mais placeholder.
- **Caixas** (`caixas`): caixa de entrada/saída por usuário, resposta de
  enquete com validação do modelo, histórico simples de movimentações e
  backfill das enquetes existentes. O fluxo completo está na §11.
- **Arquivo** (`arquivo`): apenas o cartão/estado vazio compartilhado
  (`SecaoPainel.svelte`), sem fluxo próprio.

As seções 9 e 10 (assinatura por senha e auditoria/FlowMap com cadeia SHA-256)
descrevem padrões herdados de outros plugins e **não têm implementação neste
plugin**. Mantê-las como referência apenas se esses recursos forem criados;
não presumir que `assinatura.php` ou `FlowMap.svelte` existam aqui. A §11 é
real, mas usa **histórico simples** de movimentos — não a cadeia da §10.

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
- `scopeChunk()` no `vite.config.ts` envolve cada chunk em IIFE; sem isso os
  helpers do Svelte colidem no requirejs concatenado. **Não remover.**

## 3. Estrutura de arquivos

```
gestaoacademica/
├── version.php                 # component, version, requires
├── index.php                   # PÁGINA PRINCIPAL (grade de cartões)
├── caixas.php  gestaoservicos.php  arquivo.php  # uma página por seção
├── ajax/api.php                # ações assíncronas de todas as seções
├── db/
│   ├── access.php              # capabilities
│   ├── install.xml             # schema (serviços, enquetes, estrutura, caixas)
│   ├── upgrade.php             # tabelas incrementais + backfill das caixas
│   └── hooks.php               # primary_extend → navigation_callbacks
├── classes/
│   ├── local/
│   │   ├── menu.php            # FONTE ÚNICA de seções, URLs e rótulos
│   │   ├── navigation_callbacks.php  # item no menu principal
│   │   ├── capabilities.php    # resolução/guard de capabilities
│   │   ├── shell.php           # mount/require_css/open_panel
│   │   ├── page.php            # set_up()/set_up_home(), heading()/home_heading(), home_cards()
│   │   └── servicos/           # gestor.php (CRUD), usuarios.php, csv.php,
│   │                           # enquetes.php, estrutura.php, caixas.php
├── lang/pt_br/  lang/en/       # strings espelhadas
├── styles/theme.css            # FONTE do padrão visual (não servir cru)
├── styles/page.css             # CSS puro: esconde #page-header h1/h2
├── frontend/
│   ├── vite.config.ts          # uma entrada por --mode
│   └── src/
│       ├── lib/                # tipos, mount, componentes compartilhados
│       ├── caixas/             # main.ts + app.css + CaixasEnquete.svelte
│       ├── gestaoservicos/     # app do drawer, wizard, lista, detalhes e upload
│       └── arquivo/            # main.ts + app.css
└── amd/build/                  # BUNDLES COMPILADOS (versionados)
```

## 4. Menu, seções e menu interno

- `classes/local/menu.php` é a **fonte única das seções, views, URLs e rótulos**.
  Nunca construir links ou menus fora dela (`menu::url()`, `menu::views()`,
  `menu::label()`, `menu::title()`).
- **Não existe menu horizontal de abas.** O `div .gestaoacademica-tabs`,
  `menu::render()` e o CSS correspondente foram **removidos**: a navegação entre
  seções é feita apenas pelo menu principal do Moodle (hook `primary_extend`).
  Não recriar abas, `nav-tabs` nem markup equivalente nas páginas.
- Rótulos e strings vêm de `lang/pt_br/` (+ espelho em `lang/en/`):
  `sec_<secao>`, `sec_<secao>_desc`, `empty_<secao>`, `home`, `pluginname`.
  Toda string nova vai nos **dois** pacotes.
- O item do menu principal é criado por
  `navigation_callbacks::add_to_primary_navigation()` via hook
  `\core\hook\navigation\primary_extend` (`db/hooks.php`). O nó raiz aponta
  para a página principal (`menu::home_url()`) e cada subitem para
  `menu::url($secao)`. Ele só aparece com `local/gestaoacademica:view`, e a
  página reforça a permissão em `page::set_up()`/`set_up_home()` — menu e
  guarda de rota nunca devem discordar.
- Views internas (detalhe, formulário, caixa de saída) **não ganham aba**, mas
  continuam views válidas de `?view=` — o link precisa sobreviver a um F5.
- A Caixa é item próprio: `inbox`/`outbox` de qualquer seção redirecionam para
  `caixas.php` (`menu::url()` trata isso centralizadamente).
- Menus filtrados por permissão usam o par `[rótulo, capability|null]`, listado
  **completo antes de filtrar**, para que menu e guarda de rota não divirjam.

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
- Com bundle ausente, a página mostra a string `buildmissing` em vez de um
  container vazio (`shell::is_built()`).
- A **página principal** não tem app Svelte: `index.php` chama
  `page::set_up_home()`, `page::home_heading()` e `page::home_cards()`; os
  cartões são navegação renderizada no PHP (nunca montar link de seção fora de
  `menu::url()`).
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

Componentes usados hoje: `sys-btn`, `sys-card`, `sys-badge`, `sys-alert`,
`sys-table`, `sys-input`, `sys-textarea`, `sys-steps`, `sys-toast`,
`sys-modal`.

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
| Etapas | `.sys-steps` + `.sys-step`; etapa ativa/concluída recebe `.sys-step-primary` (azul) |
| Estado vazio | `.sys-vazio`, `.sys-muted` |
| Cabeçalho de tela / view | `.sys-page-heading .sys-faixa-escura`; conteúdo empilhado na ordem do markup |
| Cabeçalho de drawer | `.sys-drawer-cabecalho .sys-faixa-escura` ocupa a largura toda; botão Fechar absoluto no canto direito, sobre a faixa |
| Grade de cartões da tela Principal | `.sys-grade` |
| Cartão da Principal com atalho | `.sys-card` > `.sys-card-body` (`h2.sys-card-title`, `p.sys-card-texto`, `.sys-card-atalho` com `.sys-btn sys-btn-quadrado` e `aria-label` "Abrir <seção>") |
| Cartão de seção com botão quadrado | mesma estrutura do cartão, com o botão quadrado centralizado em `.sys-card-atalho`; na Gestão de serviços usa a variante rotulada `.sys-btn-quadrado-rotulo` (7,5rem) que abre o drawer |

- **Botão quadrado** (`.sys-btn-quadrado`): 3rem × 3rem, `min-width: 3rem`,
  `padding: 0`, `border-radius: var(--sys-raio)`; sempre dentro de
  `.sys-card-atalho` (`display: flex; justify-content: center`). É quadrado, não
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
  fica reservado aos atalhos só de ícone (cartões da Principal).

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
- A tela preenche as variáveis `notice` (sucesso) / `error` (erro); cada valor
  novo não vazio vira um toast. Toda ação começa limpando `notice`/`error`, para
  que a mesma mensagem possa aparecer de novo em seguida.
- Duração padrão: **8s** (`DURACAO_TOAST_MS`) — não alterar por tela.
- Toast tem `role="status"`/`aria-live="polite"`; não criar toasts paralelos.
- **Exceção:** erro de formulário dentro de `<dialog>` não vai para o toast (a
  camada modal fica acima dele): manter `.sys-alert sys-alert-error` com
  `role="alert"` dentro do próprio diálogo.
- Tipos: `sys-alert-success`, `sys-alert-error`, `sys-alert-warning`,
  `sys-alert-info`.
- **Pendência de convergência:** a seção Caixas usa `.sys-alert` inline
  (`role="status"`/`role="alert"`) em vez do `ToastStack`, componente que hoje
  vive em `gestaoservicos/`. Ao levar toast para Caixas, mover/reutilizar o
  componente único — não criar um segundo.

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

## 9. Assinatura por senha local

> **Não implementado neste plugin.** Não existe `assinatura.php`, etapa de
> assinatura nem histórico imutável. Este módulo não usa assinatura por senha;
> não criar arquivos nem exigir esse fluxo sem decisão explícita.

## 10. Auditoria de fluxo

> **Não implementado neste plugin.** Não existe `FlowMap.svelte` nem cadeia
> SHA-256. O único histórico é o registro simples de movimentos das caixas
> (§11); a auditoria de verdade é a padrão do Moodle. Não criar `*_log` nem
> tela de integridade sem decisão explícita.

## 11. Caixas (`caixas.php`)

**Implementado.** A seção tem caixa de entrada e saída por usuário e o fluxo de
resposta da enquete:

- **Entrega**: ao salvar/encaminhar uma enquete, `enquetes::salvar_enquete()`
  chama `caixas::entregar_ao_grupo()`, que grava uma linha em
  `local_gestaoacademica_caixa` por usuário do snapshot `userids` dos grupos,
  sempre em `entrada`, e registra o movimento. Reencaminhar não duplica caixa.
- **Backfill**: `caixas::sincronizar_entregas()` percorre as enquetes e
  reentrega as que ficaram sem caixa (criadas antes das tabelas). É
  **idempotente** — quem já tem linha não é tocado — e roda no upgrade
  `2026102207`. Ao mudar a regra de entrega, chamar de novo no upgrade com
  nova versão.
- **Leitura**: `caixa_listar` devolve a entrada ou a saída do usuário da
  sessão; `caixa_obter` devolve a enquete + as perguntas do modelo somente se
  existir a linha de caixa daquele usuário — o id do cliente sozinho não
  autoriza. Cada item traz `situacao` (`aguardando`/`aberta`/`encerrada`) e
  `disponivel`, e a UI desabilita o **Responder** fora da janela.
- **Resposta**: `caixa_responder` exige `entrada`, valida a janela
  `datainicio`/`datafim` (`erro_enquete_nao_aberta` antes, `erro_enquete_fechada`
  depois), valida cada resposta contra o modelo (texto não vazio, numérica,
  alternativa existente), grava a resposta, move a caixa para `saida` e entrega
  a enquete à entrada dos analistas do tipo. Responder de novo é recusado
  (`erro_enquete_nao_disponivel`).
- **UI** (`frontend/src/caixas/CaixasEnquete.svelte`): dois cartões
  (entrada/saída), lista da caixa ativa, botão **Responder** na entrada e
  `.sys-drawer-direita` **não modal** com o formulário por tipo de pergunta
  (`curta`, `longa`, `alternativas5`, `numerica`, `escala10`, `likert5`). O
  painel fecha por **Fechar** e **Esc**, devolve o foco ao gatilho e não fecha
  ao clicar fora; após enviar, muda para a saída e recarrega a lista.
- **Histórico**: `local_gestaoacademica_movimento` guarda usuário, origem,
  destino, quem executou e quando — registro comum, **sem** a cadeia SHA-256 da
  §10.
- **Tabelas**: `_enquete_tipo`, `_enquete_modelo`, `_enquete`, `_caixa`,
  `_movimento`, `_resposta`. Perguntas e respostas ficam em JSON; as listas de
  grupos/analistas também são snapshots em JSON.

## 12. Drawer (assistente lateral)

- **Painel fixo à esquerda** (`.sys-drawer`, `z-index: 1050`), largura
  `min(1080px, calc(100vw - 2.5rem))`, fundo `--sys-superficie`, sombra
  `0 20px 45px rgb(15 23 42 / 0.3)`, `role="dialog"`, `aria-modal="true"`,
  `aria-labelledby="gs-drawer-titulo"`, `tabindex="-1"` e animação de 0,18s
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
  (`.sys-drawer-direita`, 560px), por cima do esquerdo, e é **não modal**: sem
  backdrop e sem `aria-modal`. Fecha **somente** pelo botão Fechar e pela
  tecla Esc — clicar fora não fecha e o foco não fica preso, então a navegação
  do plugin continua disponível com o detalhe aberto. O Esc é em camadas:
  fecha primeiro o detalhe; com ele já fechado, o Esc seguinte fecha o drawer
  esquerdo. Não recriar o backdrop do detalhe (`.gs-fundo-detalhe`) nem um
  handler de clique fora; o backdrop do drawer esquerdo (`.sys-drawer-fundo`)
  continua valendo. O detalhe é **somente leitura**:
  `DetalhesDrawer.svelte` recebe apenas `detalhe`, `textos` e `aoFechar` — não
  repasse `aoEditar`/`aoExcluir` para ele nem recrie o rodapé de ações. Editar
  e Excluir ficam na lista de **Cadastrados**; a exclusão nunca usa
  `window.confirm`, abre `DialogoConfirmacao.svelte` (`<dialog>` nativo).
- **Detalhe de grupo — coortes e membros**: a seção **Coortes** só aparece em
  `grupo`. Cada `<li class="gs-coorte">` mostra o nome, o `idnumber` (quando
  houver) e um badge com o total; abaixo, `ul.gs-detalhe-membros` lista nome e
  e-mail de cada membro, ou `p.gs-detalhe-vazio` com `textos.noUsers`
  ("Nenhum usuário"). O backend resolve tudo em **uma única consulta** por
  `usuarios::membros_por_coortes(array $ids)` — recordset em
  `{cohort_members}` + `{user}`, `u.deleted = 0`, ordenado por nome — e
  `gestor::detalhar()` anexa `usuarios` a cada coorte no JSON. Não fazer uma
  consulta por coorte nem buscar membros no frontend.
- **Gestão de foco real**: `abrir()` guarda `document.activeElement` em
  `gatilho` e foca o próprio drawer depois de `tick()`; `fechar()` devolve o
  foco ao gatilho depois de `tick()`. O detalhe foca seu painel no `$effect` ao
  abrir. **Não há focus trap** no drawer esquerdo — é uma pendência de
  acessibilidade a corrigir, não um comportamento a copiar.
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
- As etiquetas ficam em arrays no topo do componente (`abas`, `tipos`, `passos`)
  e vêm de `textos`; não espalhar rótulos no markup.
- **Etapa é contexto**: o tipo ativo define ao mesmo tempo a etapa do
  formulário, a lista de **Cadastrados** e o **Upload em massa**. Cadastrados e
  upload nunca misturam tipos: exportação, modelo, prévia e importação recebem
  `tipo` e rejeitam linhas de outro tipo.
- **Seletor de etapas ocupa a largura toda**: o daisyUI define `.steps` como
  `inline-grid`, então `.gs-tipos` usa `width: 100%` + `display: grid` para
  dividir as etapas em colunas iguais. Cada `.gs-step-btn` tem `width: 100%` e
  `text-align: center`. Não voltar a deixar o seletor encolhido ao conteúdo.



## 14. APIs assíncronas (`*/ajax/api.php`)

- Ponto único de ações por seção (ex.: `informes/ajax/api.php` →
  `manager::handle()`). Estrutura obrigatória:
  1. `AJAX_SCRIPT`, `require_once config.php`, `require_login()`,
     `Content-Type: application/json; charset=utf-8`;
  2. checagem de capabilities **por operação** com o helper
     `local_gestaoacademica\local\capabilities::can()`;
  3. validação do corpo: `{action, payload, sesskey}` com `payload` array e
     sesskey comparada com `hash_equals(sesskey(), ...)` → 403 “Sessão expirada”;
  4. resposta sempre `{ok: true, ...}` ou `{ok: false, error: "..."}` com o
     status HTTP certo (400/403/500); mensagens de erro **em português e
     neutras**; exceções de domínio são `erro_requisicao`; erros inesperados vão
     para `error_log` com mensagem genérica ao cliente.
- Frontend: `fetch` com `method: 'POST'`, `credentials: 'same-origin'`, headers
  de JSON e o mesmo envelope `{sesskey, action, payload}` (helpers
  `operationApi`, `post()`). Nunca confiar apenas na checagem do frontend: a API
  reforça permissão e propriedade de cada operação.
- Gestão de serviços (`gestaoservicos/ajax/api.php`): leitura com
  `local/gestaoacademica:view` (`listar`, `detalhar`, `usuarios`, `coortes`,
  `usuarios_grupos`, `usuarios_turmas`, `preview`) e escrita com
  `local/gestaoacademica:manage` (`salvar`, `excluir`, `importar`). O caminho
  do `fetch` é relativo (`gestaoservicos/ajax/api.php`), porque a página está na
  raiz do plugin.
- Caixas (`ajax/api.php`): `caixa_listar`, `caixa_obter` e `caixa_responder`,
  todas com `local/gestaoacademica:view`. A autorização fina é a **linha da
  caixa do próprio usuário**: `caixa_obter` e `caixa_responder` recusam enquete
  que não esteja na caixa dele, mesmo com id válido.

## 15. Capabilities e contexto

- Helper obrigatório: `classes/local/capabilities.php` (resolve capabilities
  declaradas em contexto de sistema para quem só as tem em papel de curso/módulo).
  Nunca chamar `has_capability()` direto para capabilities do plugin.
- Convenção de nomes: `local/gestaoacademica:<área><ação>` (ex.: `infoaccess`,
  `infosign`, `infoconfigure`, `inforeport`, `infoaudit`, `infomanage`,
  `procmanage`, `av*`). Acesso geral: `local/gestaoacademica:view`;
  administração das configurações: `local/gestaoacademica:manage`.
- Arquétipos: `user` para uso/participação; `manager`/`editingteacher` para
  gestão, relatório e auditoria. A auditoria de terceiros no relatório exige
  capability `*audit` (arquétipo `manager`).
- Declarar em `db/access.php` e reforçar na API, por operação.

## 16. Banco de dados

- `db/install.xml` (XMLDB) + `db/upgrade.php` incremental; cada mudança eleva
  `$plugin->version` em `version.php` com comentário explicando a mudança.
  O upgrade usa `install_from_xmldb_file()` guardado por `table_exists()`,
  porque o `install.xml` é a fonte única do schema.
- Prefixo de tabelas `local_gestaoacademica_<área>_*`.
- Não há cadeia SHA-256 neste plugin (§10). As mutações das caixas registram
  **histórico simples** em `local_gestaoacademica_movimento` (usuário, origem,
  destino, quem executou e quando). Se um dia houver log crítico com snapshot +
  cadeia, seguir a regra da §10.
- Privacidade: **ainda não existe `classes/privacy/provider.php`** (pendência).
  Ao criá-lo, declarar as tabelas que guardam referências a usuários
  (`_grupo`, `_turma`, `_subturma`, `_enquete`, `_caixa`, `_movimento`,
  `_resposta`, `_vinculo`) como metadados — os vínculos são ids e as respostas
  ficam em `_resposta`. Strings em `privacy:metadata:*`.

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
  (cabeçalho `tipo,nome,codigo,descricao,usuarios,grupos,coortes,turmas`,
  listas separadas por `|`, BOM para o Excel, detecção de vírgula ou ponto e
  vírgula).
- Exportação: `gestaoservicos/exportar.php` (exige `sesskey` na URL e
  `local/gestaoacademica:view`). Modelo: `gestaoservicos/modelo.php` (exige
  `:manage`). Ambos aceitam `?tipo=grupo|turma|subturma` e devolvem só aquele
  tipo; sem o parâmetro, devolvem os três.
- Upload em massa é por tipo: o CSV enviado só pode conter linhas daquele tipo
  (`csv::analisar($csv, $tipo)` e `csv::importar($csv, $userid, $tipo)`); linhas
  de outro tipo viram erro de prévia, nunca importação silenciosa.
- **Tooltip da sidebar no Upload em massa**: o tooltip da opção **Upload em
  massa** (`data-dica` → `::after`) deve aparecer em uma camada **acima** do
  controle de escolher arquivo (`input#gs-csv`, `onchange={escolher}`), nunca
  atrás dele. Use `z-index` no tooltip e contexto de empilhamento no item da
  sidebar; garanta que o `overflow` do corpo do drawer não recorte o balão.
- Privacidade: as tabelas guardam **ids de usuários** (referências), não dados
  pessoais copiados. Ao criar o provider (§16), declarar as três tabelas.

## 17. Acessibilidade

- **Drawer esquerdo (modal)**: `role="dialog"`, `aria-modal="true"`,
  `aria-labelledby` apontando para o `h2` do cabeçalho, `tabindex="-1"`, foco
  inicial no painel e retorno ao gatilho ao fechar. **Pendência real:** não há
  focus trap; quem navega por teclado consegue sair do drawer. Não descrever
  como completo até implementar o ciclo de foco.
- **Detalhe (não modal)**: `role="dialog"` + `aria-labelledby`, **sem**
  `aria-modal` e sem backdrop; foco no painel ao abrir, sem prender. Fecha
  somente por Fechar/Esc para não bloquear a navegação do plugin.
- **Resposta de enquete (Caixas, não modal)**: `.sys-drawer-direita` com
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
  `lang/en/`; prefixos por área (`neuro_`, `pres_`, `proc_`, `info_` etc.).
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
npm exec -- vite build --mode caixas
npm exec -- vite build --mode gestaoservicos
npm exec -- vite build --mode arquivo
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

## 22. Checklist de alteração

- [ ] `menu.php` atualizado (se houver seção/view nova)
- [ ] Strings nos dois idiomas
- [ ] `version.php` elevado com comentário
- [ ] `php -l` + `npm run typecheck` + bundle rebuildado (§19)
- [ ] `upgrade.php` + `purge_caches.php` + requirejs (§20)
- [ ] `caixas::sincronizar_entregas()` reexecutado quando a regra de entrega mudar
- [ ] Páginas e hook de navegação verificados
- [ ] Nenhum CSS-fonte servido cru, nenhum hex solto, nenhum `window.confirm`
