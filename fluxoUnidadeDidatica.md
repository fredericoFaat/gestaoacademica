# Unidade didática — funcionamento e fluxo

Documento de referência do fluxo de **unidades didáticas**, da **Gestão
curricular** (`gestao.php`). Descreve as cinco etapas de cadastro, o
mapa do **Design** e a importação do documento padrão na seção **Arquivo**,
destacando **como uma unidade didática é montada** e reaproveitada pelo
currículo.

---

## 1. Onde fica e quem usa

- **Página:** Gestão curricular → atalho **Unidade didática** (ícone
  `book-open`).
- **Abertura:** o atalho abre o drawer do painel, com o menu de ícones à
  esquerda e o conteúdo à direita.
- **Permissões:** leitura (`local/gestaoacademica:view`) e escrita
  (`local/gestaoacademica:manage`). As mesmas capabilities liberam a página, o
  menu principal e os cartões da Principal.
- **Quem usa:** a coordenação acadêmica, que cadastra o tipo, a unidade, a
  ementa, o tipo de conteúdo e o conteúdo curricular.

A unidade didática **não tem fluxo de tarefas**: não é analisada nem
arquivada. Ela é a base usada pelo **currículo**, pela **programação** (unidades
dos eventos), pela **lista de presença** (designação em vigor) e pelos
**currículos dos cursos**.

---

## 2. Seções do drawer

| Ícone | Seção | O que faz |
|---|---|---|
| `+` | **Novo** | Formulário em etapas: Tipo de unidade, Unidade, Ementa, Tipo de conteúdo e Conteúdo curricular |
| lista | **Cadastrados** | Lista as cinco etapas, com **Editar**, **Detalhes**, **Excluir** e **Exportar CSV** |
| upload | **Upload em massa** | Modalidade, prévia e importação CSV das cinco etapas |
| caneta | **Design** | Mapa curricular interativo das cinco entidades e dos vínculos |
| arquivo | **Arquivo** | Importa o documento padrão `.odt` da unidade |

A ordem do menu é **Novo, Cadastrados, Upload em massa, Design e Arquivo** —
essas duas últimas seções só existem no fluxo de unidade didática. Em
**Design** e **Arquivo** os steps e a barra **Voltar/Próximo** ficam escondidos;
o título do drawer passa a `Design: unidade didática` e
`Arquivo: unidade didática`.

---

## 3. Etapas do cadastro

### 3.1 Tipo de unidade didática

- **Campos:** nome, código `TUCR` + 4 números (gerado pelo servidor, somente
  leitura) e descrição.
- Toda unidade pertence a um tipo. Tipo em uso por alguma unidade não pode ser
  excluído.

### 3.2 Unidade didática

- **Campos:** nome, código `UCLR` + 4 números (somente leitura), descrição e
  **tipo** (dropdown único, obrigatório).
- O tipo precisa existir (`erro_unidade_tipo_*`).

### 3.3 Ementa

- **Campos:** nome, código `EMTA` + 4 números (somente leitura), descrição e as
  **unidades didáticas** (multiselect).
- A ementa pode ser usada por mais de uma unidade; a lista de ids é um
  **snapshot JSON** no momento da gravação.
- Excluir uma unidade didática remove o id dela do JSON das ementas; excluir
  uma ementa remove o id dela do JSON dos conteúdos curriculares.

### 3.4 Tipo de conteúdo curricular

- **Campos:** nome, código `TCAP` + 4 números (somente leitura) e descrição.
- Tipo em uso por qualquer conteúdo curricular não pode ser excluído
  (`erro_tipo_conteudo_em_uso`).

### 3.5 Conteúdo curricular

- **Campos:** nome, código `ELCR` + 4 números (somente leitura), descrição,
  **ementas** (multiselect, obrigatório), **competências** (multiselect,
  **opcional**), **tipos de conteúdo** (multiselect, obrigatório) e a
  **natureza** do conteúdo: **Te** (teoria) e/ou **Pr** (prática).
- Ementas, tipos de conteúdo e ao menos uma marcação Te/Pr são obrigatórios
  (`erro_elemento_tipo_conteudo_obrigatorio`, `erro_elemento_teoria_pratica`);
  id inexistente vira `erro_elemento_tipo_conteudo_invalido` ou
  `erro_elemento_competencia_invalida`.
- As competências são opcionais porque o documento padrão declara conteúdos sem
  competência relacionada e a importação precisa gravar o documento como está.

Todas as etapas usam o **campo código somente leitura**: o número é gerado pelo
servidor (`TUCR`/`UCLR`/`EMTA`/`TCAP`/`ELCR` + 4 dígitos) e a edição preserva o
código já gravado, sem avançar a numeração.

---

## 4. Design (mapa curricular)

`DesignUnidades.svelte` é um **mapa interativo** em três colunas: paleta, canvas
e propriedades do nó selecionado.

- **Nós:** as cinco entidades do fluxo — tipo, unidade, ementa, elemento
  (conteúdo curricular) e competência. O **tipo de conteúdo de
  aprendizagem** ainda não é nó do mapa: ele existe como etapa, em Cadastrados e
  no multiselect do conteúdo.
- **Arestas:** os vínculos reais, sempre no sentido
  tipo → unidade → ementa → elemento → competência (`mapa/tipos.ts`,
  `arestaCanonica()`). Qualquer outro par é recusado com borda vermelha e aviso
  em `role="status"`.
- **Canvas:** [Svelte Flow](https://svelteflow.dev) (`@xyflow/svelte`) com nó
  customizado (`mapa/NoCurriculo.svelte`), controles nativos (zoom, ajustar à
  tela, travar/liberar a edição) e ponte `mapa/ControleFluxo.svelte`. HTML5 DnD
  traz itens da paleta: soltar no fundo posiciona; soltar sobre um nó cria o
  vínculo.
- **Layout:** `mapa/layoutHierarquico.ts` organiza/centraliza; as posições vivem
  só no frontend e são devolvidas ao painel ao arrastar.
- **Propriedades:** edita nome, descrição e vínculos (também pelo teclado, com
  `select` + Adicionar/Remover) e marca o que está pendente até **Salvar
  estrutura**. O rascunho de nó novo só existe na tela até a gravação.
- **Gravação:** pelo mesmo contrato do formulário, nível por nível e na ordem do
  currículo (`unidade_salvar`, confirmação e auditoria); ao final recarrega
  `unidade_listar`/`competencia_listar` preservando as posições. Excluir usa
  `unidade_excluir` com confirmação.
- **Lista alternativa:** o botão **Lista** mostra o mesmo grafo em texto, para
  teclado e mobile.
- **Atalhos:** `Ctrl/Cmd+S` salva, `Delete` remove o item selecionado e `Esc`
  limpa a seleção (capturado no mapa, sem fechar o drawer). O drawer fica largo
  (`.sys-drawer.gs-drawer-design`).

---

## 5. Arquivo (importação do documento padrão)

A seção **Arquivo** importa o documento `.odt` (ou `.fodt`) da unidade e **não**
tem etapas.

- **Download do modelo:** o botão **Baixar arquivo de exemplo** baixa
  `files/unidade_didatica_exemplo.odt` pelo mesmo endpoint da análise
  (`ajax/arquivo.php?exemplo=1` + `sesskey`), sem gravar nem auditar nada.
- **Documento:** seção *A. Identificação* com **TÍTULO DA UNIDADE
  CURRICULAR** e **TÍTULO DAS EMENTA(S)** (uma ementa por parágrafo, com a
  numeração "1.1" opcional) e um bloco *B. Desdobramento da(s) ementa(s)* por
  ementa, com o título da ementa e a tabela
  `TÍTULO DOS CONTEÚDOS CURRICULARES | Abordagem | Tipo | ID da competência`.
  Os títulos do documento são os **Títulos** gravados na unidade, na ementa e no
  conteúdo curricular.
- **Referências:** o documento não traz nomes de tipo/competência. Todo código
  precisa existir no cadastro (`Tipo_de_unidade_`, `Tipo_de_conteúdo_`, `Competência_`);
  quando não existir, a prévia oferece a seleção do cadastro que será relacionado
  ao documento — tipo de unidade, unidade didática, ementa, tipo de conteúdo e
  competência. Competência, tipo de unidade e tipo de conteúdo não identificados
  **bloqueiam** até a escolha; unidade e ementa podem ser criadas. A escolha da
  unidade também define o tipo dela, e a ementa só aceita uma unidade da mesma
  unidade didática escolhida.
  A **coluna Te/Pr** é obrigatória e cada conteúdo precisa de Te, Pr ou os dois;
  sem a coluna ou sem a marcação a importação fica bloqueada. Avisos (ementa que
  só aparece no bloco B, ementa sem conteúdo, conteúdo repetido, bloco sem título)
  não bloqueiam.
- **Reaproveitamento:** unidade (mesmo nome e tipo), ementa (mesmo nome na
  unidade) e conteúdo (mesmo nome na ementa) já cadastrados são reaproveitados —
  reimportar o mesmo documento não duplica nada. O que é criado mantém a ordem
  unidade → ementas → conteúdos, com os códigos automáticos.
- **Prévia × gravação:** **Analisar arquivo** envia o documento a
  `ajax/arquivo.php`, que guarda no rascunho do usuário e devolve
  `{draftitemid, planos, pendencias, bloqueado, estrutural}` — nada é gravado nem
  auditado ali. `estrutural` separa o erro do documento (Te/Pr, unidade sem nome,
  documento sem ementa) do erro de referência, que a prévia resolve pela seleção
  do cadastro. **Importar unidade didática** fica desabilitado enquanto houver
  pendência estrutural ou referência sem seleção e, após a confirmação, chama
  `unidade_arquivo_importar` com os `mapeamentos` da prévia; o servidor relê o
  rascunho, reparseia o arquivo, revalida cada id, grava em **uma transação**,
  audita uma linha (ação `unidade_arquivo_importar`, entidade `unidade`) e apaga o
  rascunho. O mapa `mapeamentos` tem `unidades`, `ementas`, `tipounidade`,
  `tipoconteudo` e `competencia` (referência do documento → id).
- **Transporte:** `multipart/form-data` com `sesskey` + `arquivo`, até 10 MB.

---

## 6. O fluxo (destaque)

```
Tipo de unidade didática (TUCR)
        │
        ▼
Unidade didática (UCLR) ── tipo obrigatório
        │
        ├──────────────► Ementa (EMTA) ── unidades (JSON)
        │                        │
        │                        ▼
        │                Conteúdo curricular (ELCR)
        │                  ementas + competências opcionais
        │                  + tipos de conteúdo (TCAP)
        │
        ▼
Design (mapa: tipo → unidade → ementa → elemento → competência)
        │
        ▼
Arquivo (.odt) ──► prévia (pendências) ──► importação transacional
        │
        ▼
Currículo ──► vínculo (carga horária, módulo, período, cursos)
        │
        ▼
Programação (unidades dos eventos) ──► lista de presença
```

### Passo a passo

1. **Base.** O tipo de unidade didática é cadastrado antes da unidade; a
   unidade guarda o nome, o código automático e o tipo.
2. **Ementa.** A ementa liga uma ou mais unidades e serve de base para o
   conteúdo.
3. **Conteúdo curricular.** Cada conteúdo aponta ementas, tipos de conteúdo
   e, opcionalmente, competências — o plano do documento padrão é aceito como
   está.
4. **Design.** O mapa permite ver e editar os vínculos reais entre as cinco
   entidades (e a competência) sem perder as posições; a gravação usa os mesmos
   serviços do formulário, nível por nível.
5. **Arquivo.** O documento padrão pode substituir o cadastro manual, criando o
   que falta e reaproveitando o que já existe.
6. **Reaproveitamento.** A unidade aparece nos vínculos do **currículo** (com
   carga horária, módulo, período e cursos), nos eventos da **programação** e na
   **lista de presença** (designação em vigor); excluir uma unidade a remove dos
   JSON de pré-requisitos, avaliações e demais vínculos.

---

## 7. Contrato técnico

- **Serviços:** `classes/local/servicos/unidades.php` (tipo, unidade, ementa,
  tipo de conteúdo e elemento), `unidade_arquivo.php` (leitura do ODT,
  resolução de códigos e importação) e `curriculos.php` (vínculos e remoção).
- **Tabelas:** `local_gestaoacademica_unidade_curricular_tipo`,
  `_unidade_curricular`, `_unidade_curricular_ementa`,
  `_conteudo_aprendizagem_tipo` e `_unidade_curricular_elemento`. As listas
  (`unidadecurricularids`, `ementaids`, `competenciaids`, `tipoconteudoids`) são
  **JSON em coluna de texto**.
- **Ações da API:** `unidade_listar`, `unidade_detalhar`,
  `unidade_proximo_codigo`, `unidade_salvar`, `unidade_excluir` e
  `unidade_arquivo_importar`; o endpoint `ajax/arquivo.php` só lê o documento.
- **CSV por etapa:** `tipo_uc`, `unidade` (`tipocodigo`), `ementa`
  (`unidades`), `tipo_conteudo` e `elemento` (`ementas`, `competencias`,
  `tiposconteudo`). A importação segue a ordem do currículo — tipo → unidade →
  ementa → tipo de conteúdo → elemento.
- **Auditoria (§10):** `unidade_salvar` e `unidade_excluir` (entidades `tipo`,
  `unidade`, `ementa`, `tipo_conteudo` e `elemento`) e a importação
  `unidade_arquivo_importar` (entidade `unidade`, uma linha por importação).
- **Privacidade:** as tabelas guardam `usermodified` e entram no provider; a
  importação do ODT não copia dados pessoais para a unidade.
