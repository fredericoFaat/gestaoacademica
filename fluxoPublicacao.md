# Publicação — funcionamento e fluxo

Documento de referência da **publicação**, da **Gestão de serviços**
(`gestaoservicos.php`). Descreve as etapas de cadastro, a renderização do texto
com tokens e, principalmente, **como a publicação caminha pelo fluxo de tarefas**
até o arquivamento e a entrega no **Boletim**.

---

## 1. Onde fica e quem usa

- **Página:** Gestão de serviços → atalho **Nova publicação** (ícone
  `megaphone`, em `lib/IconePublicacao.svelte`).
- **Abertura:** o atalho abre o drawer do painel (`Nova publicação`), com o menu
  de ícones à esquerda e o conteúdo à direita.
- **Permissões:** leitura (`local/gestaoacademica:view`) para listar tipos,
  modelos e publicações; escrita (`local/gestaoacademica:manage`) para cadastrar,
  encaminhar, editar e excluir. A análise, o arquivamento e a leitura do
  **Boletim** não usam `view`: valem a **etapa atual** do próprio usuário e
  a leitura liberada a qualquer usuário logado para o boletim.
- **Quem analisa e quem arquiva:** definido na **fila de tarefas do tipo**,
  cada tarefa com um usuário responsável.
- **Quem lê:** todo usuário ativo do site recebe a publicação arquivada no
  **Boletim** da seção Caixas.

A publicação é uma modalidade do mesmo fluxo de tarefas: usa as tabelas da
enquete com `modalidade = publicacao`, como o informe. Não existem tabelas
paralelas de tarefa, etapa, caixa ou parecer.

---

## 2. Seções do drawer

| Ícone | Seção | O que faz |
|---|---|---|
| `+` | **Novo** | Formulário em etapas: Tipo, Modelo e Publicação |
| lista | **Cadastrados** | Lista tipos, modelos e publicações, com **Editar**, **Detalhes** e **Excluir** |
| upload | **Upload em massa** | Modelo, prévia e importação CSV das etapas `publicacao_tipo`, `publicacao_modelo` e `publicacao` |

O seletor de etapas (`Tipo` → `Modelo` → `Publicação`) aparece no **Novo**, em
**Cadastrados** e em **Upload em massa**; a barra **Voltar/Próximo** só troca a
etapa — não salva nem valida.

---

## 3. Etapa 1 — Tipo

Cadastra o tipo que define **quem analisa e quem arquiva**.

- **Campos:** nome, código `TPBL` + 4 números (gerado pelo servidor, somente
  leitura), descrição e a **fila de tarefas**.
- **Fila de tarefas** (`FilaTarefas.svelte` →
  `local_gestaoacademica_enquete_tarefa`):
  - **uma ou mais análises**, na ordem em que devem acontecer;
  - **exatamente um arquivamento**, sempre por último;
  - cada tarefa tem um responsável (`userid`).

  `tarefas::normalizar()` é a validação única e recusa fila sem análise, sem
  arquivamento, com arquivamento duplicado ou tarefa depois do arquivamento.
  Tipo em uso por algum modelo não pode ser excluído
  (`erro_tipo_publicacao_em_uso`).

O tipo também é o filtro do **Boletim**: o card lista as publicações arquivadas
e permite filtrar pelo tipo escolhido.

---

## 4. Etapa 2 — Modelo

Cadastra a frase com tokens e os campos que o autor preenche.

- **Campos:** nome, código `MPBL` + 4 números (somente leitura), descrição,
  **tipo de publicação** (dropdown único), **template** e **slots**.
- **Template:** frase com um ou mais tokens no formato `{{token}}`. Chave
  incompleta é recusada; o modelo exige ao menos um token.
- **Slots:** um por token, na ordem em que aparecem no template, cada um com um
  tipo conhecido:
  - `texto` — texto livre;
  - `usuarios` — lista de usuários do Moodle;
  - `cargos` — lista de cargos da estrutura organizacional;
  - `unidades` — lista de unidades curriculares;
  - `data` — data, gravada como `aaaa-mm-dd`.
- Modelo já usado por alguma publicação não pode ser excluído
  (`erro_modelo_publicacao_em_uso`); o código é preservado na edição.

---

## 5. Etapa 3 — Publicação

É o preenchimento dos slots e o encaminhamento ao fluxo.

- **Campos:** **modelo** (dropdown único), o **template** em leitura, um campo
  por slot de texto/data e uma **tabela de linhas** para os slots de lista.
- **Linhas:** cada linha tem um valor de **cada** slot de lista (por exemplo
  pessoa + cargo + unidade na mesma linha) e a frase é renderizada uma vez por
  linha. O mesmo usuário, cargo ou unidade pode repetir em linhas diferentes.
- **Mesmo tamanho:** todas as listas de uma publicação precisam ter o **mesmo
  número de posições** (uma por linha); o servidor recusa listas desalinhadas.
- **Texto renderizado:** o post guarda o texto final **e** o JSON dos valores
  por token. Exemplo: `{{usuarios}} foi designado para {{cargos}}` com as linhas
  Frederico+docente e José+chefe gera “Frederico foi designado para docente,
  José foi designado para chefe”.
- **Código:** `PBLC` + 4 números, gerado na gravação (a `_enquete` exige código
  único).
- **Confirmação:** o envio passa pelo `DialogoConfirmacao` (§8/§9) antes da
  chamada `publicacao_salvar`.

A gravação (`publicacoes::salvar()`) acontece em **uma transação**:

1. insere a publicação em `local_gestaoacademica_enquete`
   (`modalidade = publicacao`, código `PBLC`);
2. renderiza o texto e grava o post em
   `local_gestaoacademica_publicacao_post` (texto + valores em JSON);
3. copia a fila do tipo para `local_gestaoacademica_enquete_etapa`
   (`tarefas::copiar_para_enquete()`), cada etapa nasce `pendente`;
4. entrega a publicação na caixa de **entrada** do responsável pela primeira
   análise (`caixas::entregar_etapa_inicial()`).

Se qualquer passo falhar, nada fica gravado. A trilha de auditoria (§10) é
gravada pela API depois da transação.

- **Exclusão:** apaga o post, caixas, movimentos, pareceres e etapas na mesma
  transação.

---

## 6. O fluxo (destaque)

```
Tipo (fila de tarefas)
        │
        ▼
Modelo (template + slots tipados)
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
   `caixa_responder` e não tem perguntas/modelo de enquete.
2. **Análise.** `etapa_concluir` só aceita o responsável pela etapa atual,
   exige parecer (`erro_parecer_obrigatorio`) — gravado por etapa em `_parecer`,
   então o mesmo usuário pode assinar duas análises da mesma publicação sem
   sobrescrever a primeira — e entrega a próxima etapa.
3. **Arquivamento.** É a última tarefa, obrigatória, e não pede parecer. Sem
   próxima etapa, a publicação recebe `arquivadaem`/`arquivadapor`.
4. **Boletim.** No arquivamento, `publicacoes::entregar_boletim()` grava uma
   linha `caixa = boletim` por usuário ativo (exceto o guest), com
   `origem = publicacao` e `origemid` = id do post. Não há uma segunda caixa.
5. **Depois do arquivamento.** A publicação aparece no **Arquivo de publicação**
   e nos **Relatórios**, e o texto renderizado é lido no **Boletim** de
   Caixas. Publicação em fluxo **não** aparece no boletim.

### Boletim

- É o primeiro card da seção **Caixas**, logo abaixo do cabeçalho.
- Lista as publicações com `arquivadaem > 0`, da mais recente para a mais
  antiga, com modelo, código, **texto renderizado** e data de arquivamento.
- Tem filtro por **tipo de publicação**.
- `boletim_listar` é leitura para qualquer usuário logado, como a Caixa, e não
  exige `view`.

---

## 7. Onde a publicação aparece

| Tela | O que mostra |
|---|---|
| **Caixas** | **Boletim** com as publicações arquivadas (texto, modelo, código e data). O fluxo de trabalho fica na caixa de entrada de quem analisa/arquiva. |
| **Análise** | Atalho **Análise de publicação**: publicações em que o usuário tem alguma etapa de análise, separadas em “Em análise” e “Analisadas”. O botão **Análise** abre o modal com o texto, os campos e os pareceres; **Detalhes** abre o drawer à direita com o mapa do fluxo e o histórico. |
| **Arquivo** | Atalho **Arquivo de publicação**: publicações cuja etapa de arquivamento atual é do usuário. |
| **Relatório** | **Relatório de publicação**: filtro por tipo e situação, com o texto renderizado; o resultado consolidado abre no drawer da direita com mapa do fluxo, pareceres, CSV, impressão e auditoria. |
| **Gestão de serviços › Cadastrados** | Tipo, modelo e publicação, com edição, detalhe somente leitura e exclusão confirmada. |

---

## 8. Contrato técnico

- **Serviço:** `classes/local/servicos/publicacoes.php` (tipo, modelo,
  publicação, renderização, post, boletim e remoção de usuário citado).
- **Tabelas:** `local_gestaoacademica_publicacao_modelo` (template e slots em
  JSON) e `local_gestaoacademica_publicacao_post` (texto renderizado e valores
  em JSON). O fluxo reusa `_enquete_tipo`, `_enquete`, `_enquete_tarefa`,
  `_enquete_etapa`, `_caixa`, `_movimento` e `_parecer` com
  `modalidade = publicacao`.
- **Ações da API:** `publicacao_listar`, `publicacao_detalhar`,
  `publicacao_proximo_codigo`, `publicacao_salvar`, `publicacao_excluir`,
  `analise_listar`, `analise_resultado`, `parecer_salvar`, `arquivo_listar`,
  `arquivo_resultado`, `etapa_concluir` e `boletim_listar`.
- **CSV por etapa:** `publicacao_tipo` (mesma fila do tipo de enquete),
  `publicacao_modelo` (`tipocodigo`, `template` e `slots` em JSON) e
  `publicacao` (`modelocodigo` e `valores` em JSON, com listas na ordem das
  linhas). O código `PBLC` é gerado na gravação.
- **Auditoria (§10):** `publicacao_salvar`, `publicacao_excluir`,
  `parecer_salvar` e `etapa_concluir` entram na trilha encadeada; o texto e os
  valores do post não são copiados para a trilha.
- **Privacidade:** o `valores` do post guarda ids de usuários. A exclusão de
  dados do usuário chama `publicacoes::remover_usuario()`/
  `remover_usuarios()`, que retira a **posição** do usuário de todas as listas e
  rerrenderiza o texto (ou o zera quando não sobra linha). `usuario_citado()`,
  `usuarios_citados()` e `publicacoes_do_usuario()` alimentam contexto,
  exportação e eliminação.
