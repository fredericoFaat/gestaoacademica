# Novo informe — funcionamento e fluxo

Documento de referência dos atalhos **Nova modalidade de fluxo, check-list, legenda e ações** (a configuração: modalidade de fluxo, modalidade de check-list, legenda e ações) e
**Novo informe** (o registro), da **Gestão** (`gestao.php`).
Descreve as seções do drawer, o que cada etapa grava e, principalmente, **como o
informe caminha pelo fluxo de tarefas** depois de enviado.

---

## 1. Onde fica e quem usa

- **Página:** Gestão → atalho **Novo informe** (ícone `file-text`).
- **Abertura:** o atalho abre o drawer do painel (`Novo informe`), com o menu de
  ícones à esquerda e o conteúdo à direita.
- **Permissões:** leitura (`local/gestaoacademica:view`) para listar tipos e
  informes; escrita (`local/gestaoacademica:manage`) para cadastrar tipo,
  encaminhar, editar e excluir. As operações usam `fluxo_tipo_*` e
  `informe_*` (mais `legenda_*` e `informe_modalidade_*`) em `ajax/api.php`.
- **Quem analisa e quem arquiva:** definido na **fila de tarefas da modalidade de
  fluxo**, não pela ocupação do usuário. Cada tarefa aponta um usuário responsável.

O informe é uma das modalidades do fluxo de tarefas do plugin. Ele reusa as
tabelas da modalidade de fluxo com `modalidade = informe` (`_fluxo_tipo` e `_enquete`),
então caixa, etapas, pareceres e arquivo são os mesmos — não existe tabela
paralela de fluxo.

---

## 2. Seções do drawer

| Ícone | Seção | O que faz |
|---|---|---|
| `+` | **Novo** | Formulário da etapa ativa: modalidade de fluxo, modalidade de check-list, legenda (no atalho de configuração) ou informe (no **Novo informe**), em etapas |
| lista | **Cadastrados** | Lista a etapa ativa — tipos, modalidades de check-list, legendas ou informes —, com **Editar** e **Excluir** (a modalidade de fluxo tem também **Detalhes**, só com `manage`, §12) |
| upload | **Upload em massa** | Modalidade, prévia e importação CSV das etapas `fluxo_tipo`, `informe_modalidade`, `legenda` e `informe`. Fica escondida na modalidade de informe |
| chave | **Acesso** | Formulário alternativo, em tela única: escolhe o tipo e a modalidade, descreve, anexa (opcional) e envia |

O seletor de etapas aparece em **Novo**, **Cadastrados** e **Upload em massa**:
no atalho de configuração são `Modalidade_de_fluxo_` → `Modalidade de check-list` →
`Legenda`; no **Novo informe** são `Modalidade de informe` →
`Informe`. Na seção
**Acesso** ele fica oculto: ali o envio é feito de uma vez, no mesmo formulário.

---

## 3. Etapa 1 — Modalidade de fluxo

Cadastra o tipo que define **quem analisa e quem arquiva**.

- **Campos:** nome, código `TIFM` + 4 números (gerado pelo servidor, somente
  leitura), descrição e a **fila de tarefas**.
- **Fila de tarefas** (`FilaTarefas.svelte` → `local_gestaoacademica_enquete_tarefa`):
  - **uma ou mais análises**, na ordem em que devem acontecer;
  - **exatamente um arquivamento**, sempre por último;
  - cada tarefa tem um responsável (`userid`).

  `tarefas::normalizar()` é a validação única: recusa fila sem análise, sem
  arquivamento, com arquivamento duplicado ou com tarefa depois do
  arquivamento (`erro_tarefa_arquivamento_obrigatorio`). Tipo sem fila não
  encaminha (`erro_tipo_sem_tarefas`).

- **Edição de um tipo já usado:** a fila nova vale só para os próximos
  informes. Os já encaminhados mantêm o **snapshot** das etapas copiado no
  envio — editar o tipo depois não muda informes em andamento.

---

## 4. Etapa 2 — Modalidade de check-list

Cadastro reutilizável dos itens que serão conferidos no informe.

- **Campos:** nome, código `MCLS` + 4 números (gerado pelo servidor, somente
  leitura), descrição opcional e os **itens** (uma linha por item, com
  Acrescentar/Remover; pelo menos um item, texto obrigatório até 500
  caracteres).
- **Tabela:** `local_gestaoacademica_informe_modalidade`; os itens ficam em JSON
  `[{ordem, texto}]` e a ordem é renumerada a cada gravação.
- **Código:** na edição o código gravado é preservado (a numeração não avança).
- **Exclusão:** recusada quando algum informe já usa a modalidade
  (`erro_modalidade_checklist_em_uso`).
- **Snapshot:** os itens são copiados para o informe no encaminhamento, então
  editar a modalidade depois **não** muda os informes já enviados. A modalidade é
  **opcional**: o informe pode ser encaminhado sem check-list.

---

## 5. Etapa 3 — Legenda (LEGD)

A última etapa do atalho de configuração, no mesmo drawer.

- **Legenda** (tabela `local_gestaoacademica_legenda`): **sigla opcional de até
  8 caracteres** (`comum::sigla()`, `erro_sigla`), código `LEGD` + 4 números
  gerado pelo servidor (somente leitura) e as duas **checkboxes de uso** —
  **Motivos de ausência** (`motivoausencia`) e **Fatos observados**
  (`fatoobservado`) —, no lugar do antigo dropdown de tipo de legenda. Ao menos
  uma precisa vir marcada (`erro_legenda_uso_obrigatorio`). O formulário **não
  tem campos Nome nem Descrição**: o código é o rótulo do registro.
- **Onde a legenda aparece:** a etapa **Motivo de ausência** da lista de
  presença lista só as legendas marcadas como motivo de ausência; o **diário de
  instrução** oferece direto no multiselect de cada estudante só as marcadas
  como fato observado. Os dois recusam legenda sem a marcação correspondente.
- **Serviço:** `classes/local/servicos/legendas.php` (`proximo_codigo`,
  `listar($uso)`, `salvar`, `detalhar`, `excluir`). O código do cliente é
  ignorado: o servidor gera pelo maior sufixo gravado e a edição preserva o
  código (§6).
- **Exclusão:** a legenda pode ser excluída direto, porque nenhum outro
  cadastro a cita por referência: os **fatos observados** do diário guardam cópia
  de nome, sigla e código, e o **motivo de ausência** da lista aponta para o id da
  legenda (`motivolegendaid`).
- **Telas:** `LegendaForm.svelte` (com a lista embutida no fim da etapa) e
  `ListaLegendas.svelte`, com **Editar** e **Excluir** confirmado (§8). A lista
  mostra **Código**, **Sigla** e **Usos**.
- **CSV:** a legenda é entidade (`tipo,nome,codigo,sigla,descricao,
  motivoausencia,fatoobservado`), com **Exportar CSV** na lista e **Upload em
  massa** na etapa; as marcações aceitam `Sim`/`Não`. As colunas `nome` e
  `descricao` existem só no arquivo (dado de importação): a tela não as pede.

---

## 6. Modalidade de informe (MINF) — 1ª etapa do Novo informe

O cadastro que define **o fluxo e o formulário** do informe: é ele que carrega a
**modalidade de fluxo**.

- **Campos:** nome, **sigla opcional de até 5 caracteres**, código `MINF` + 4
  números (gerado pelo servidor, somente leitura), **modalidade de fluxo em dropdown
  obrigatório** e as **áreas de texto** (uma linha por área, com
  Acrescentar/Remover; pelo menos uma, nome de até 100 caracteres).
- **Tabela:** `local_gestaoacademica_informe_modalidade_texto` (`tipoid` + `areas`
  em JSON `[{ordem, nome}]`).
- **Modalidade de fluxo:** `informes::salvar_modalidade_texto()` exige uma modalidade de fluxo
  da modalidade informe (`erro_modalidade_informe_tipo_obrigatorio` e
  `erro_modalidade_informe_tipo_invalido`). Trocar a modalidade na edição vale só para os
  **próximos** informes: os já encaminhados mantêm o snapshot da fila.
- **Código:** na edição o código gravado é preservado (a numeração não avança).
- **Exclusão:** recusada quando algum informe já usa a modalidade
  (`erro_modalidade_informe_em_uso`).
- **Sem CSV:** a etapa não é entidade de `csv::ENTIDADES` (a seção **Upload em
  massa** fica escondida nela).

---

## 7. Informe — 2ª etapa do Novo informe

Encaminha o informe ao fluxo **da modalidade de informe escolhida**.

- **Campos:** **modalidade de informe** (dropdown; traz a modalidade de fluxo e as áreas
  de texto), **modalidade de check-list opcional** (com a prévia dos itens), as áreas
  de texto da modalidade, a **descrição** e um **anexo opcional** (PDF, DOC, DOCX,
  ODT, JPG ou PNG; até 10 MB).
- **Modalidade de fluxo:** a etapa **não** tem dropdown de tipo. O `tipoid` do informe é
  o da modalidade escolhida: `informes::salvar()` o deriva de
  `_informe_modalidade_texto.tipoid` e ignora o que vier do cliente. Sem modalidade de
  informe — o caso da importação CSV, que não traz o MINF —, o tipo vem do
  payload (`tipocodigo`).
- **Código:** `Informe_` + 4 números, gerado pelo servidor e exibido somente para
  leitura. Na edição o código (e o tipo) não mudam.
- **Anexo:** o arquivo sobe para o **rascunho** do usuário por
  `ajax/upload.php` (multipart, `sesskey` + `arquivo`) e só sai do rascunho na
  gravação. Sem rascunho, o informe é gravado **sem anexo**. A escolha do
  arquivo usa o seletor padrão (`.gs-anexo`), com arrastar e soltar, prévia e
  **Remover**.
- **Prévia do fluxo:** ao escolher a modalidade, a tela mostra a fila do **tipo da modalidade** (análises em ordem + arquivamento) e os responsáveis, antes de salvar.
- **Confirmação:** o envio só acontece depois do `DialogoConfirmacao` (§8/§9).

### O que a gravação faz

`informes::salvar()` (`classes/local/servicos/informes.php`) grava, **em uma
única transação**:

1. insere o registro em `_enquete` com `modalidade = informe`, código único,
   **tipo derivado da modalidade de informe** (`_informe_modalidade_texto.tipoid`),
   modalidade de informe (`informemodalidadetextoid`), modalidade de check-list
   (`informemodalidadeid`), descrição e criador (`usermodified`);
2. copia as áreas da modalidade para `_enquete.campos` com o valor digitado
   (snapshot `[{ordem, nome, valor}]`);
3. copia a fila do tipo para `_enquete_etapa` — o **snapshot** com `ordem`,
   `tipo`, `userid`, `situacao = pendente`;
4. copia os itens da modalidade para `_enquete.checklist` com `cumprido: false`
   (snapshot da check-list);
5. move o rascunho para a área de arquivos do informe, quando existe;
6. entrega a **primeira tarefa** na caixa de entrada do responsável
   (`caixas::entregar_etapa_inicial()`);
7. a API registra a trilha de auditoria (`informe_salvar`, entidade
   `informe`).

Falha em qualquer passo desfaz tudo (rollback), inclusive o anexo já movido.

### Editar e excluir

- **Editar** altera apenas **descrição e anexo**. Código, tipo, modalidade de
  check-list, criador e as etapas já copiadas são preservados. Com um novo
  arquivo, o anexo é substituído; sem arquivo novo, o atual permanece.
- **Excluir** pede confirmação, apaga o anexo da área de arquivos e limpa
  caixas, movimentos, pareceres e etapas do informe.

---

## 8. Seção Acesso (envio em tela única)

Formulário alternativo ao fluxo em etapas, com o mesmo contrato de gravação:

1. **Modalidade de informe** — dropdown; ao escolher, aparecem a **modalidade de fluxo**
   dele (com a prévia da fila) e as áreas de texto a preencher. A modalidade de fluxo
   não é pedida aqui, como na etapa Informe.
2. **Check-list (opcional)** — escolha da modalidade; ao escolher, aparecem os
   itens que serão copiados.
3. **Informações do informe** — descrição e as áreas de texto da modalidade.
4. **Arquivos (opcional)** — o mesmo seletor de anexo do formulário.

**Enviar informe** valida tipo e descrição, pede confirmação e chama
`informe_salvar` com `id = 0`. O resultado é idêntico ao da etapa Informe:
snapshot das etapas e da check-list, entrega da primeira análise e trilha de
auditoria. Ao final, o formulário se limpa e busca o próximo código.

A seção **Acesso** é a única parte da Gestão aberta a **qualquer
usuário logado**: sem `view`, a página, o menu e o cartão da principal liberam a
seção, a tela mostra só os cinco envios (os rótulos passam a “Acesso a …”), o
drawer abre direto nela e não há sidebar de cadastro nem steps. Sem `manage` a
API só aceita o **registro novo** (`id = 0`): editar um informe existente, criar
tipo ou modalidade e as demais gravações continuam exigindo a capability de escrita.

---

## 9. O fluxo (destaque)

```
                       (modalidade de fluxo)
  fila do tipo:  [ Análise 1 ] → [ Análise 2 ] → … → [ Arquivamento ]
                         │              │                  │
                         │              │                  └─ por último, obrigatório
                         │              └─ 1+ análises, em ordem
                         │
  NOVO INFORME ── salvar (transação)
        │
        ├─ grava _enquete (modalidade = informe)
        ├─ copia a fila do tipo para _enquete_etapa (snapshot)
        ├─ copia os itens da modalidade para _enquete.checklist (snapshot)
        ├─ move o anexo do rascunho (se houver)
        └─ entrega a 1ª tarefa na CAIXA DE ENTRADA do responsável

  CAIXA DE ENTRADA (responsável pela etapa atual)
        │  concluir análise (parecer obrigatório)
        ▼
  _enquete_etapa: etapa atual → concluída
  caixa do responsável: entrada → arquivamento (histórico)
        │
        ├─ existe próxima etapa?  ── sim ──► entrega na caixa do próximo responsável
        │
        └─ era a última etapa (arquivamento)
                 │
                 ▼
        grava arquivadaem/arquivadapor  ──►  ARQUIVO (registro finalizado)
```

### Passo a passo

1. **Cadastro do tipo** — nome, código `TIFM`, descrição e a fila
   (análises + arquivamento). A fila é a “planta” do caminho que todo informe
   daquele tipo vai percorrer.
2. **Envio do informe** — escolha do tipo, descrição e anexo opcional. Na
   mesma transação o informe é criado, o fluxo do tipo é **copiado** para o
   informe e a primeira análise recebe a entrega.
3. **Análise** — o responsável pela etapa atual vê o informe no atalho
   **Análise de informe** (cartão do **Relatório**, `relatorio.php`), com
   descrição, anexo, check-list, quem enviou e os
   responsáveis pelas etapas. Ele **marca os itens da check-list** (só ele pode:
   `informes::pode_marcar_checklist()`), registra o **parecer** (obrigatório no
   informe) e conclui a etapa com confirmação.
4. **Próxima etapa** — concluir entrega o registro na caixa do próximo
   responsável e muda a linha do atual para **arquivamento** (histórico, some
   da entrada). Se o mesmo usuário tiver outra tarefa na mesma enquete, a
   entrada é substituída pelo histórico sem duplicar linha.
5. **Arquivamento** — a última tarefa encerra o fluxo: grava
   `arquivadaem`/`arquivadapor` e o informe sai do fluxo. Arquivamento **não
   exige parecer**.
6. **Depois do fluxo** — o registro aparece como **arquivado** em
   **Arquivo**, em Cadastrados e nos relatórios; não há nova entrega.

Regras que valem em todas as etapas:

- **Só o responsável da etapa atual** conclui (validação no serviço, não só na
  tela).
- O fluxo já encaminhado **não muda** se o tipo ou a modalidade de check-list
  forem editados depois (os dois são snapshots).
- **Só o responsável pela etapa de análise** marca a check-list; item cumprido
  aparece riscado, com a contagem "N de M" (`ChecklistInforme.svelte`). Com as
  análises concluídas (situação **Analisada**), a check-list **fecha**: no
  arquivamento ela aparece somente leitura. O texto vem do snapshot: a marcação
  altera apenas o `cumprido`.
- Nada é gravado sem confirmação, e toda gravação entra na trilha de auditoria
  (§10 do `AGENTS.md`).

---

## 10. Onde o informe aparece

| Tela | O que mostra do informe |
|---|---|
| **Caixa** (`caixas.php`) | Entrada: informe aguardando a análise do usuário. Saída: o que ele já analisou (histórico). A linha mostra o selo **Informe** e a descrição (que é o próprio nome do informe) — o **código Informe_ não aparece**. A check-list aparece no drawer **Detalhes**, somente leitura, e o botão é da gestão (sem `manage` não aparece). Não há resposta de questionário para informe. |
| **Análise** (atalho **Análise de informe**, no cartão do Relatório) | Botão **Análise** (modal central com descrição, anexo, check-list marcável, usuários, pareceres e conclusão) e **Detalhes** (só com `manage`; drawer com cabeçalho, mapa do fluxo, participantes e histórico). |
| **Arquivo** (atalho **Arquivo de informe**, no cartão do Relatório) | Informes cuja etapa de arquivamento é do usuário: pendentes e arquivados, com finalização e check-list marcável. |
| **Relatório** (`relatorio.php`) | Relatório de informe em **modal central**: filtro por tipo e situação, coluna da check-list (cumpridos) e a lista dos itens; o detalhe (texto, fluxo, pareceres) abre no drawer da direita, pelo botão **Detalhes** — que só aparece com `manage`. |
| **Gestão** | Listas de tipos, modalidades de check-list e informes em **Cadastrados**, detalhe somente leitura (com a check-list) e upload/exportação CSV. |

---

## 11. Contrato técnico (resumo)

| Item | Onde |
|---|---|
| Serviço de escrita | `classes/local/servicos/informes.php` (`salvar`, `salvar_tipo`, `salvar_modalidade`, `excluir_modalidade`, `itens_da_modalidade`, `nome_modalidade`, `excluir`, `arquivo_info`, `pode_ver`). A check-list em si (ler, normalizar, marcar) fica em `tarefas`, compartilhada com a publicação |
| Fila e etapas | `classes/local/servicos/tarefas.php` (`normalizar`, `copiar_para_enquete`, `etapa_atual`, `concluir_etapa`) |
| Caixa, pareceres e arquivamento | `classes/local/servicos/caixas.php` (`entregar_etapa_inicial`, `concluir_etapa`, `analise_resultado`, `pendentes_arquivo`) |
| Tabelas | `_fluxo_tipo` (modalidades de fluxo e de enquete), `_enquete` (`modalidade = informe`, com `informemodalidadetextoid`, `campos`, `informemodalidadeid` e `checklist`), `_informe_modalidade_texto` (MINF, com `tipoid` e `areas`), `_informe_modalidade`, `_legenda`, `_enquete_tarefa`, `_enquete_etapa`, `_caixa`, `_movimento`, `_parecer` |
| Anexo | `ajax/upload.php` (rascunho), `lib.php` (pluginfile), área `local_gestaoacademica`/`informe`/`itemid` |
| Ações da API | `fluxo_tipo_listar`, `fluxo_tipo_salvar`, `fluxo_tipo_excluir`, `informe_modalidade_listar`, `informe_modalidade_salvar`, `informe_modalidade_excluir`, `legenda_listar`, `legenda_proximo_codigo`, `legenda_salvar`, `legenda_excluir`, `informe_proximo_codigo` (`tipo`/`modalidade`/`informe`), `informe_listar`, `informe_detalhar`, `informe_salvar`, `informe_excluir`, `checklist_atualizar` (sem capability: etapa atual; a mesma ação serve ao informe e à publicação) |
| Telas | `InformeTipoForm.svelte`, `ModalidadeChecklistInformeForm.svelte`, `LegendaForm.svelte`, `ListaLegendas.svelte`, `InformeModalidadeForm.svelte`, `InformeForm.svelte`, `AcessoInforme.svelte`, `ListaTiposInforme`, `ListaModalidadesChecklistInforme`, `ListaInformes`, `ChecklistInforme.svelte` |
| CSV | entidades `fluxo_tipo`, `informe_modalidade`, `legenda` e `informe` em `csv::ENTIDADES` (o anexo não trafega no CSV) |
| Auditoria | entidades `fluxo_tipo`, `informe_modalidade`, `informe` e `legenda` (§10) |

---

## 12. Privacidade

- A trilha de auditoria guarda apenas `userid` e ids — nunca nome, e-mail ou o
  conteúdo do anexo.
- O `provider.php` cobre os metadados, a exportação e a exclusão dos dados do
  usuário. `_enquete_tarefa` e `_enquete_etapa` guardam o **responsável por
  uma etapa**, então são anonimizadas (`userid = 0`), não apagadas; a etapa
  ainda pendente do usuário excluído é removida para o fluxo seguir.
- `_informe_modalidade` entra em `TABELAS_COM_USUARIO_MODIFICADOR` (o
  `usermodified` é zerado na exclusão do usuário). A check-list é conteúdo do
  informe (itens de conferência), não dado pessoal, e não cita usuários.
