# Publicação — funcionamento e fluxo

Documento de referência da **publicação**, da **Gestão**
(`gestao.php`). Descreve as etapas de cadastro, a renderização do texto
com tokens e, principalmente, **como a publicação caminha pelo fluxo de tarefas**
até o arquivamento e a entrega no **Boletim**.

---

## 1. Onde fica e quem usa

- **Página:** Gestão → atalho **Nova publicação** (ícone
  `megaphone`, em `lib/IconePublicacao.svelte`).
- **Abertura:** o atalho abre o drawer do painel (`Nova publicação`), com o menu
  de ícones à esquerda e o conteúdo à direita.
- **Permissões:** leitura (`local/gestaoacademica:view`) para listar modalidades,
  publicações e as modalidades de fluxo do dropdown; escrita
  (`local/gestaoacademica:manage`) para cadastrar, encaminhar, editar e excluir.
  A análise, o arquivamento e a leitura do **Boletim** não usam `view`: valem a
  **etapa atual** do próprio usuário e a leitura liberada a qualquer usuário
  logado para o boletim.
- **Quem analisa e quem arquiva:** definido na **fila de tarefas da modalidade de fluxo** escolhido pela modalidade de publicação, cada tarefa com um usuário responsável.
- **Quem lê:** todo usuário ativo do site recebe a publicação arquivada no
  **Boletim** da seção Caixas.

A publicação é uma modalidade do mesmo fluxo de tarefas: usa as tabelas da
enquete com `modalidade = publicacao`, como o informe. Não existem tabelas
paralelas de tarefa, etapa, caixa ou parecer.

**A publicação não tem tipo próprio.** A modalidade de fluxo (TIFM, cadastrado em
**Nova modalidade de fluxo, check-list, legenda e ações**) é a mesma dos informes e é
escolhido na **modalidade**; a etapa Tipo de publicação foi removida. Os tipos de
publicação que existiam foram reclassificados como modalidades de fluxo
(`db/upgrade.php`), entãa modalidades e publicações antigos continuam apontando
para o mesmo fluxo.

---

## 2. Seções do drawer

| Ícone | Seção | O que faz |
|---|---|---|
| `+` | **Novo** | Formulário em etapas: Modalidade e Publicação |
| lista | **Cadastrados** | Lista modalidades e publicações, com **Editar**, **Excluir** e **Detalhes** (só com `manage`, §12) |
| upload | **Upload em massa** | Modalidade, prévia e importação CSV das etapas `publicacao_modalidade` e `publicacao` |

O seletor de etapas (`Modalidade` → `Publicação`) aparece no **Novo**, em
**Cadastrados** e em **Upload em massa**; a barra **Voltar/Próximo** só troca a
etapa — não salva nem valida.

---

## 3. Etapa 1 — Modalidade

Cadastra a frase com tokens, os campos que o autor preenche e **a modalidade de fluxo
que define quem analisa e quem arquiva**.

- **Campos:** nome, código `Modalidade_de_publicação_` + 4 números (somente leitura), **modalidade de fluxo**
  (dropdown único, com os tipos TIFM), descrição, **template** e **slots**.
- **Fila de tarefas da modalidade de fluxo** (`FilaTarefas.svelte` →
  `local_gestaoacademica_enquete_tarefa`, com `modalidade = informe`):
  - **uma ou mais análises**, na ordem em que devem acontecer;
  - **exatamente um arquivamento**, sempre por último;
  - cada tarefa tem um responsável (`userid`).

  `tarefas::normalizar()` é a validação única e recusa fila sem análise, sem
  arquivamento, com arquivamento duplicado ou tarefa depois do arquivamento.
  A fila é editada no atalho **Nova modalidade de fluxo, check-list, legenda e ações**; a modalidade só escolhe um dos tipos já cadastrados
  (`erro_modalidade_publicacao_tipo_obrigatorio`/`_invalido`).
- **Template:** frase com um ou mais tokens no formato `{{token}}`. Chave
  incompleta é recusada; a modalidade exige ao menos um token.
- **Slots:** um por token, na ordem em que aparecem no template, cada um com um
  tipo conhecido:
  - `texto` — texto livre;
  - `usuarios` — lista de usuários do Moodle;
  - `ocupacoes` — lista de ocupações da estrutura organizacional;
  - `unidades` — lista de unidades didáticas;
  - `acoes` — lista de ações da estrutura organizacional;
  - `data` — data, gravada como `aaaa-mm-dd`.
- Modalidade já usado por alguma publicação não pode ser excluída
  (`erro_modalidade_publicacao_em_uso`); o código é preservado na edição.
- **Reclassificação:** `publicacoes::salvar_modalidade()` só aceita um tipo de
  `modalidade = informe`; a modalidade de fluxo em uso por uma publicação não é excluída.

---

## 4. Etapa 2 — Publicação

É o preenchimento dos slots e o encaminhamento ao fluxo.

- **Campos:** **modalidade** (dropdown único), o **template** em leitura, um campo
  por slot de texto/data e uma **tabela de linhas** para os slots de lista.
- **Modalidade de fluxo:** não é pedida na tela — vem da modalidade escolhida, que também
  traz a prévia da fila de tarefas.
- **Linhas:** cada linha tem um valor de **cada** slot de lista (por exemplo
  pessoa + ocupação + unidade na mesma linha) e a frase é renderizada uma vez por
  linha. O mesmo usuário, ocupação ou unidade pode repetir em linhas diferentes.
- **Mesmo tamanho:** todas as listas de uma publicação precisam ter o **mesmo
  número de posições** (uma por linha); o servidor recusa listas desalinhadas.
- **Texto renderizado:** o post guarda o texto final **e** o JSON dos valores
  por token. Exemplo: `{{usuarios}} foi designado para {{ocupacoes}}` com as linhas
  Frederico+docente e José+chefe gera “Frederico foi designado para docente,
  José foi designado para chefe”.
- **Código:** `Publicação_` + 4 números, gerado na gravação (a `_enquete` exige código
  único).
- **Confirmação:** o envio passa pelo `DialogoConfirmacao` (§8/§9) antes da
  chamada `publicacao_salvar`.

A gravação (`publicacoes::salvar()`) acontece em **uma transação**:

1. insere a publicação em `local_gestaoacademica_enquete`
   (`modalidade = publicacao`, código `Publicação_`, `tipoid` = modalidade de fluxo da modalidade);
2. renderiza o texto e grava o post em
   `local_gestaoacademica_publicacao_post` (texto + valores em JSON);
3. copia a fila da modalidade de fluxo para `local_gestaoacademica_enquete_etapa`
   (`tarefas::copiar_para_enquete()`), cada etapa nasce `pendente`;
4. entrega a publicação na caixa de **entrada** do responsável pela primeira
   análise (`caixas::entregar_etapa_inicial()`).

Se qualquer passo falhar, nada fica gravado. A trilha de auditoria (§10) é
gravada pela API depois da transação.

- **Exclusão:** apaga o post, caixas, movimentos, pareceres e etapas na mesma
  transação.

---

## 5. O fluxo (destaque)

```
Modalidade de fluxo (fila de tarefas)
        │  escolhido na modalidade
        ▼
Modalidade (modalidade de fluxo + template + slots tipados)
        │
        ▼
Publicação ── valores por linha ──► texto renderizado + valores (JSON)
        │
        ├── snapshot das etapas ──► _enquete_etapa
        └── CAIXA DE ENTRADA do responsável pela 1.ª análise
        │
        ▼
Análise 1 (parecer obrigatório)  ──►  etapa concluída
        │
        ▼
Análise 2…N (parecer obrigatório) ──►  etapa concluída
        │
        ▼
Arquivamento (última tarefa, sem parecer)
        │
        ▼
arquivadaem / arquivadapor
        │
        ▼
BOLETIM de todos os usuários ativos  ──►  origem = publicacao
```

### Passo a passo

1. **Encaminhamento.** A publicação é entregue ao responsável pela primeira
   análise. A publicação **não** tem destinatários nem resposta: não passa por
   `caixa_responder` e não tem perguntas/modalidade de enquete.
2. **Análise.** `etapa_concluir` só aceita o responsável pela etapa atual,
   exige parecer (`erro_parecer_obrigatorio`) — gravado por etapa em `_parecer`,
   então o mesmo usuário pode assinar duas análises da mesma publicação sem
   sobrescrever a primeira — e entrega a próxima etapa. No modal da **Análise**,
   esse responsável também marca a **check-list** quando a publicação foi
   encaminhada com uma modalidade (§5.1).
3. **Arquivamento.** É a última tarefa, obrigatória, e não pede parecer. Sem
   próxima etapa, a publicação recebe `arquivadaem`/`arquivadapor`.
4. **Boletim.** No arquivamento, `publicacoes::entregar_boletim()` grava uma
   linha `caixa = boletim` por usuário ativo (exceto o guest), com
   `origem = publicacao` e `origemid` = id do post. Não há uma segunda caixa.
5. **Depois do arquivamento.** A publicação aparece no **Arquivo de publicação**
   e nos **Relatórios**, e o texto renderizado é lido no **Boletim** de
   Caixas. Publicação em fluxo **não** aparece no boletim.

### 5.1 Check-list da publicação

A publicação usa o **mesma modalidade de check-list do informe**
(`_informe_modalidade`, seção **Informes**), escolhido no formulário de
**Nova publicação** e no **Acesso** pelo `SeletorChecklist` — que lista as modalidades de `informe_modalidade_listar` e mostra a prévia dos itens. A modalidade é
**opcional**: sem ele a publicação segue sem check-list.

- **Snapshot:** `publicacao_salvar` aceita `informemodalidadeid` (0 = sem
  check-list), copia os itens da modalidade com `cumprido: false` para
  `_enquete.checklist` na mesma transação do post: editar a modalidade depois não
  muda o que já foi encaminhado.
- **Quem marca:** somente o responsável pela **etapa de análise atual**, no
  componente `ChecklistInforme.svelte`, pela ação `checklist_atualizar`
  (funções em `tarefas`, sem sufixo de modalidade). Concluídas as análises, a
  check-list **fecha**: o responsável pelo arquivamento não altera os itens.
- **Somente leitura:** Arquivo, Caixa (nos detalhes), detalhe da Gestão,
  **Cadastrados** (colunas “Modalidade de check-list” e “Check-list”, com N de M) e
  Relatório — tabela (coluna “N de M”), registro e exportação CSV.

### Boletim

- É o primeiro card da seção **Caixas**, logo abaixo do cabeçalho.
- Lista as publicações com `arquivadaem > 0`, da mais recente para a mais
  antiga, com modalidade, código, **texto renderizado** e data de arquivamento,
  **paginadas de 5 em 5** (barra Anterior/Próxima; a carga traz as 30 mais
  recentes e filtrar por modalidade volta à primeira página).
- Tem filtro por **modalidade de publicação**.
- O card tem **Exportar CSV** (`boletim_exportar`, sem entidade): baixa **todas**
  as publicações do boletim do usuário, sem seguir o filtro de modalidade nem a
  página, no formato `codigo;modalidade;tipo;publicadoem;texto` (mesmo CSV das
  etapas, com BOM).
- `boletim_listar` e `boletim_exportar` são leitura para qualquer usuário
  logado, como a Caixa, e não exigem `view`.

---

## 6. Onde a publicação aparece

| Tela | O que mostra |
|---|---|
| **Caixas** | **Boletim** com as publicações arquivadas (texto, modalidade, código e data). O fluxo de trabalho fica na caixa de entrada de quem analisa/arquiva. |
| **Análise** | Atalho **Análise de publicação**: publicações em que o usuário tem alguma etapa de análise, separadas em “Em análise” e “Analisadas”. O botão **Análise** abre o modal com o texto, os campos e os pareceres; **Detalhes** (só com `manage`) abre o drawer à direita com o mapa do fluxo e o histórico. |
| **Arquivo** | Atalho **Arquivo de publicação**: publicações cuja etapa de arquivamento atual é do usuário. |
| **Relatório** | **Relatório de publicação** em **modal central**: filtro por tipo e situação, com o texto renderizado; o resultado consolidado abre no drawer da direita com mapa do fluxo, pareceres, CSV, impressão e auditoria, pelo botão **Detalhes** — que só aparece com `manage`. |
| **Gestão › Cadastrados** | Modalidade e publicação, com edição, detalhe somente leitura e exclusão confirmada. |

---

## 7. Contrato técnico

- **Serviço:** `classes/local/servicos/publicacoes.php` (modalidade, publicação,
  renderização, post, boletim e remoção de usuário citado). As modalidades de fluxo
  vêm de `informes::listar_tipos()`; a check-list usa as funções de `tarefas` e
  o cadastro de `informes::itens_da_modalidade()`/`informes::nome_modalidade()`.
- **Tabelas:** `local_gestaoacademica_publicacao_modalidade` (modalidade de fluxo,
  template e slots em JSON) e `local_gestaoacademica_publicacao_post` (texto
  renderizado e valores em JSON). O fluxo reusa `_fluxo_tipo`, `_enquete`,
  `_enquete_tarefa`, `_enquete_etapa`, `_caixa`, `_movimento` e `_parecer` com
  `modalidade = publicacao`.
- **Ações da API:** `publicacao_listar` (modalidades, publicações e os tipos de
  fluxo do dropdown), `publicacao_detalhar`, `publicacao_proximo_codigo`,
  `publicacao_salvar`, `publicacao_excluir`, `analise_listar`,
  `analise_resultado`, `parecer_salvar`, `arquivo_listar`, `arquivo_resultado`,
  `etapa_concluir`, `boletim_listar` e `checklist_atualizar` (sem capability:
  vale a etapa atual do fluxo). `publicacao_salvar`/`publicacao_excluir` só
  aceitam as entidades `modalidade` e `publicacao`.
- **CSV por etapa:** `publicacao_modalidade` (`tipocodigo` — código de uma modalidade de fluxo —, `template` e `slots` em JSON) e `publicacao` (`modalidadecodigo` e
  `valores` em JSON, com listas na ordem das linhas). O código `Publicação_` é gerado
  na gravação. O antigo `publicacao_tipo` saiu de `csv::ENTIDADES`.
- **Auditoria (§10):** `publicacao_salvar`, `publicacao_excluir`,
  `parecer_salvar` e `etapa_concluir` entram na trilha encadeada; o texto e os
  valores do post não são copiados para a trilha. As entidades são
  `publicacao_modalidade` e `publicacao` (a modalidade de fluxo usa `fluxo_tipo`).
- **Privacidade:** o `valores` do post guarda ids de usuários. A exclusão de
  dados do usuário chama `publicacoes::remover_usuario()`/
  `remover_usuarios()`, que retira a **posição** do usuário de todas as listas e
  rerrenderiza o texto (ou o zera quando não sobra linha). `usuario_citado()`,
  `usuarios_citados()` e `publicacoes_do_usuario()` alimentam contexto,
  exportação e eliminação.
