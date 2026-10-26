# Novo informe — funcionamento e fluxo

Documento de referência do atalho **Novo informe**, da **Gestão de serviços**
(`gestaoservicos.php`). Descreve as seções do drawer, o que cada etapa grava e,
principalmente, **como o informe caminha pelo fluxo de tarefas** depois de
enviado.

---

## 1. Onde fica e quem usa

- **Página:** Gestão de serviços → atalho **Novo informe** (ícone `file-text`).
- **Abertura:** o atalho abre o drawer do painel (`Novo informe`), com o menu de
  ícones à esquerda e o conteúdo à direita.
- **Permissões:** leitura (`local/gestaoacademica:view`) para listar tipos e
  informes; escrita (`local/gestaoacademica:manage`) para cadastrar tipo,
  encaminhar, editar e excluir. As operações usam `informe_tipo_*` e
  `informe_*` em `ajax/api.php`.
- **Quem analisa e quem arquiva:** definido na **fila de tarefas do tipo**, não
  por cargo. Cada tarefa aponta um usuário responsável.

O informe é uma das modalidades do fluxo de tarefas do plugin. Ele reusa as
tabelas da enquete com `modalidade = informe` (`_enquete_tipo` e `_enquete`),
então caixa, etapas, pareceres e arquivo são os mesmos — não existe tabela
paralela de fluxo.

---

## 2. Seções do drawer

| Ícone | Seção | O que faz |
|---|---|---|
| `+` | **Novo** | Formulário do tipo (Tipo de informe) e do informe (Informe), em etapas |
| lista | **Cadastrados** | Lista os tipos e os informes cadastrados, com **Editar** e **Excluir** (o tipo tem também **Detalhes**) |
| upload | **Upload em massa** | Modelo, prévia e importação CSV das etapas `informe_tipo` e `informe` |
| chave | **Acesso** | Formulário alternativo, em tela única: escolhe o tipo, descreve, anexa (opcional) e envia |

O seletor de etapas (`Tipo de informe` → `Informe`) aparece em **Novo**,
**Cadastrados** e **Upload em massa**. Na seção **Acesso** ele fica oculto: ali
o envio é feito de uma vez, no mesmo formulário.

---

## 3. Etapa 1 — Tipo de informe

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

## 4. Etapa 2 — Informe

Encaminha o informe ao fluxo do tipo escolhido.

- **Campos:** tipo (dropdown com os tipos de informe), **descrição
  obrigatória** e um **anexo opcional** (PDF, DOC, DOCX, ODT, JPG ou PNG; até
  10 MB).
- **Código:** `IFME` + 4 números, gerado pelo servidor e exibido somente para
  leitura. Na edição o código (e o tipo) não mudam.
- **Anexo:** o arquivo sobe para o **rascunho** do usuário por
  `ajax/upload.php` (multipart, `sesskey` + `arquivo`) e só sai do rascunho na
  gravação. Sem rascunho, o informe é gravado **sem anexo**. A escolha do
  arquivo usa o seletor padrão (`.gs-anexo`), com arrastar e soltar, prévia e
  **Remover**.
- **Prévia do fluxo:** ao escolher o tipo, a tela mostra a fila do tipo
  (análises em ordem + arquivamento) e os responsáveis, antes de salvar.
- **Confirmação:** o envio só acontece depois do `DialogoConfirmacao` (§8/§9).

### O que a gravação faz

`informes::salvar()` (`classes/local/servicos/informes.php`) grava, **em uma
única transação**:

1. insere o registro em `_enquete` com `modalidade = informe`, código único,
   tipo, descrição e criador (`usermodified`);
2. copia a fila do tipo para `_enquete_etapa` — o **snapshot** com `ordem`,
   `tipo`, `userid`, `situacao = pendente`;
3. move o rascunho para a área de arquivos do informe, quando existe;
4. entrega a **primeira tarefa** na caixa de entrada do responsável
   (`caixas::entregar_etapa_inicial()`);
5. a API registra a trilha de auditoria (`informe_salvar`, entidade
   `informe`).

Falha em qualquer passo desfaz tudo (rollback), inclusive o anexo já movido.

### Editar e excluir

- **Editar** altera apenas **descrição e anexo**. Código, tipo, criador e as
  etapas já copiadas são preservados. Com um novo arquivo, o anexo é
  substituído; sem arquivo novo, o atual permanece.
- **Excluir** pede confirmação, apaga o anexo da área de arquivos e limpa
  caixas, movimentos, pareceres e etapas do informe.

---

## 5. Seção Acesso (envio em tela única)

Formulário alternativo ao fluxo em etapas, com o mesmo contrato de gravação:

1. **Tipo de informe** — cartões com nome e código; ao escolher, aparece a
   prévia do fluxo do tipo.
2. **Informações do informe** — descrição obrigatória.
3. **Arquivos (opcional)** — o mesmo seletor de anexo do formulário.

**Enviar informe** valida tipo e descrição, pede confirmação e chama
`informe_salvar` com `id = 0`. O resultado é idêntico ao da etapa Informe:
snapshot das etapas, entrega da primeira análise e trilha de auditoria. Ao
final, o formulário se limpa e busca o próximo código.

---

## 6. O fluxo (destaque)

```
                       (tipo de informe)
  fila do tipo:  [ Análise 1 ] → [ Análise 2 ] → … → [ Arquivamento ]
                         │              │                  │
                         │              │                  └─ por último, obrigatório
                         │              └─ 1+ análises, em ordem
                         │
  NOVO INFORME ── salvar (transação)
        │
        ├─ grava _enquete (modalidade = informe)
        ├─ copia a fila do tipo para _enquete_etapa (snapshot)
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
3. **Análise** — o responsável pela etapa atual vê o informe em **Análise**
   (`analise.php`), com descrição, anexo, quem enviou e os responsáveis pelas
   etapas. Ele registra o **parecer** (obrigatório no informe) e conclui a
   etapa com confirmação.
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
- O fluxo já encaminhado **não muda** se o tipo for editado depois.
- Nada é gravado sem confirmação, e toda gravação entra na trilha de auditoria
  (§10 do `AGENTS.md`).

---

## 7. Onde o informe aparece

| Tela | O que mostra do informe |
|---|---|
| **Caixa** (`caixas.php`) | Entrada: informe aguardando a análise do usuário. Saída: o que ele já analisou (histórico). Não há resposta de questionário para informe. |
| **Análise** (`analise.php`) | Botão **Análise** (modal central com descrição, anexo, usuários, pareceres e conclusão) e **Detalhes** (drawer com cabeçalho, mapa do fluxo, participantes e histórico). |
| **Arquivo** (`arquivo.php`) | Informes cuja etapa de arquivamento é do usuário: pendentes e arquivados, com finalização. |
| **Relatório** (`relatorio.php`) | Relatório de informe: filtro por tipo e situação, texto, fluxo e pareceres no drawer de detalhe. |
| **Gestão de serviços** | Lista de tipos e informes em **Cadastrados**, detalhe somente leitura e upload/exportação CSV. |

---

## 8. Contrato técnico (resumo)

| Item | Onde |
|---|---|
| Serviço de escrita | `classes/local/servicos/informes.php` (`salvar`, `salvar_tipo`, `excluir`, `arquivo_info`, `pode_ver`) |
| Fila e etapas | `classes/local/servicos/tarefas.php` (`normalizar`, `copiar_para_enquete`, `etapa_atual`, `concluir_etapa`) |
| Caixa, pareceres e arquivamento | `classes/local/servicos/caixas.php` (`entregar_etapa_inicial`, `concluir_etapa`, `analise_resultado`, `pendentes_arquivo`) |
| Tabelas | `_enquete_tipo`, `_enquete` (`modalidade = informe`), `_enquete_tarefa`, `_enquete_etapa`, `_caixa`, `_movimento`, `_parecer` |
| Anexo | `ajax/upload.php` (rascunho), `lib.php` (pluginfile), área `local_gestaoacademica`/`informe`/`itemid` |
| Ações da API | `informe_tipo_listar`, `informe_tipo_salvar`, `informe_tipo_excluir`, `informe_proximo_codigo`, `informe_listar`, `informe_detalhar`, `informe_salvar`, `informe_excluir` |
| Telas | `InformeTipoForm.svelte`, `InformeForm.svelte`, `AcessoInforme.svelte`, `ListaTiposInforme`, `ListaInformes` |
| CSV | entidades `informe_tipo` e `informe` em `csv::ENTIDADES` (o anexo não trafega no CSV) |
| Auditoria | entidades `informe_tipo` e `informe` |

---

## 9. Privacidade

- A trilha de auditoria guarda apenas `userid` e ids — nunca nome, e-mail ou o
  conteúdo do anexo.
- O `provider.php` cobre os metadados, a exportação e a exclusão dos dados do
  usuário. `_enquete_tarefa` e `_enquete_etapa` guardam o **responsável por
  uma etapa**, então são anonimizadas (`userid = 0`), não apagadas; a etapa
  ainda pendente do usuário excluído é removida para o fluxo seguir.
