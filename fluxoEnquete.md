# Enquete — funcionamento e fluxo

Documento de referência da **enquete**, da **Gestão**
(`gestao.php`). Descreve as etapas de cadastro, o que cada uma grava e,
principalmente, **como a enquete caminha pelo fluxo de tarefas** desde o
encaminhamento até o arquivamento.

---

## 1. Onde fica e quem usa

- **Página:** Gestão → atalho **Nova enquete** (ícone
  `clipboard-list`).
- **Abertura:** o atalho abre o drawer do painel (`Nova enquete`), com o menu
  de ícones à esquerda e o conteúdo à direita.
- **Permissões:** leitura (`local/gestaoacademica:view`) para listar tipos,
  modalidades e enquetes; escrita (`local/gestaoacademica:manage`) para cadastrar,
  encaminhar, editar e excluir. A resposta e a análise não usam essas
  capabilities: são liberadas pela **linha da caixa** e pela **etapa atual** do
  próprio usuário (§14/§15 do AGENTS.md).
- **Quem responde:** os usuários do **snapshot dos grupos** escolhidos no
  encaminhamento.
- **Quem analisa e quem arquiva:** definido na **fila de tarefas do tipo**, não
  pela ocupação do usuário. Cada tarefa aponta um usuário responsável.

A enquete é a modalidade original do fluxo de tarefas do plugin. Informe,
publicação e lista de presença reusam as mesmas tabelas com outra
`modalidade`; aqui vale o registro com `modalidade = enquete`.

---

## 2. Seções do drawer

| Ícone | Seção | O que faz |
|---|---|---|
| `+` | **Novo** | Formulário em etapas: Modalidade de fluxo, Modalidade e Enquete |
| lista | **Cadastrados** | Lista modalidades de fluxo, modalidades e enquetes, com **Editar**, **Excluir** e **Detalhes** (só com `manage`, §12) |
| upload | **Upload em massa** | Modalidade, prévia e importação CSV das etapas `fluxo_tipo`, `modalidade` e `enquete` |

O seletor de etapas (`Modalidade de fluxo` → `Modalidade` → `Enquete`) aparece no **Novo**, em
**Cadastrados** e em **Upload em massa**; a barra **Voltar/Próximo** só troca a
etapa — não salva nem valida.

---

## 3. Etapa 1 — Modalidade de fluxo

Cadastra a modalidade de fluxo que define **quem analisa e quem arquiva**.

- **Campos:** código `Modalidade de fluxo` + 4 números (gerado pelo servidor,
  somente leitura), descrição, **modalidades** e a **fila de tarefas**. Não há
  campo Nome: o código é o rótulo do registro.
- **Fila de tarefas** (`FilaTarefas.svelte` → `local_gestaoacademica_enquete_tarefa`):
  - **uma ou mais análises**, na ordem em que devem acontecer;
  - **exatamente um arquivamento**, sempre por último;
  - cada tarefa tem um responsável (`userid`).

  `tarefas::normalizar()` é a validação única: recusa fila sem análise, sem
  arquivamento, com arquivamento duplicado ou com tarefa depois do
  arquivamento (`erro_tarefa_arquivamento_obrigatorio`). Tipo sem fila não
  encaminha (`erro_tipo_sem_tarefas`).

- **Edição de uma modalidade de fluxo já usado:** a fila nova vale só para as próximas
  enquetes. As já encaminhadas mantêm o **snapshot** das etapas e o detalhe do
  tipo avisa quantas enquetes existem.

---

## 4. Etapa 2 — Modalidade

Cadastra o questionário que a enquete aplica.

- **Campos:** código `Modalidade de enquete` + 4 números (gerado pelo servidor,
  somente leitura), descrição, **modalidade de fluxo** e as **perguntas**. Não há
  campo Nome: o código é o rótulo do registro.
- **Perguntas** (`local_gestaoacademica_enquete_modalidade.perguntas`, em JSON), na
  ordem em que aparecem:
  - `curta` e `longa`: resposta em texto livre;
  - `numerica`: resposta numérica;
  - `alternativas5`: exige exatamente **cinco** alternativas informadas;
  - `escala10`: alternativas fixas de 1 a 10;
  - `likert5`: alternativas fixas de discordo totalmente a concordo totalmente.

  Cada pergunta tem `ordem`, `tipo`, `enunciado` e, quando o tipo exige,
  `alternativas`. `enquetes::validar_perguntas()` recusa tipo desconhecido,
  enunciado vazio e alternativas incompletas.

---

## 5. Etapa 3 — Enquete

É o encaminhamento. Aqui a enquete nasce com código, destinatários e fluxo.

- **Campos:** **código** (`Enquete_` + 4 números, gerado pelo servidor e somente
  leitura), **modalidade** (dropdown único), **grupos** (multiselect), **início** e
  **fim** (abertura e encerramento) e **anônima**.
- **Código no lugar do antigo Título:** a enquete não pede Título — o campo é o
  **Código**, gerado no servidor, e a modalidade de fluxo vem da modalidade escolhida.
- **Janela de resposta:** `datainicio` e `datafim`; o encerramento vale até o
  fim do dia. Responder antes da abertura é recusado
  (`erro_enquete_nao_aberta`) e depois do fim também (`erro_enquete_fechada`).
- **Grupos:** a lista de ids é um **snapshot JSON** no momento do
  encaminhamento. Os destinatários são os usuários do snapshot de cada grupo;
  as coortes do grupo não entram na entrega. Cada grupo escolhido mostra ali
  mesmo, sem "Ver membros" recolhido, o nome, o código, a descrição, o total de
  membros e a **lista dos usuários do grupo** — quem encaminha precisa ver para
  quem a enquete vai.
- **Prévia do fluxo:** a tela mostra a fila do tipo escolhido (análises na
  ordem + arquivamento), com os responsáveis.
- **Confirmação:** o envio passa pelo `DialogoConfirmacao` (§8/§9) antes da
  chamada `enquete_salvar`.

A gravação (`enquetes::salvar_enquete()`) acontece em **uma transação**:

1. insere a enquete em `local_gestaoacademica_enquete`
   (`modalidade = enquete`);
2. copia a fila do tipo para `local_gestaoacademica_enquete_etapa`
   (`tarefas::copiar_para_enquete()`), cada etapa nasce `pendente`;
3. entrega a enquete na caixa de **entrada** de cada usuário dos grupos
   (`caixas::entregar_ao_grupo()`), registrando o movimento.

Se qualquer passo falhar, nada fica gravado. A trilha de auditoria (§10) é
gravada pela API depois da transação.

- **Edição:** depois de encaminhada, só **início** e **fim** podem mudar.
  Modalidade de fluxo, modalidade, grupos, código e o snapshot das etapas são
  preservados; a tela avisa que modalidade de fluxo, modalidade, código e grupos não
  mudam depois do encaminhamento.
- **Exclusão:** apaga caixas, movimentos, respostas, pareceres e etapas da
  enquete na mesma transação. Modalidade de fluxo e modalidade em uso por alguma
  enquete não podem ser excluídos (`erro_tipo_em_uso`, `erro_modalidade_em_uso`).

---

## 6. O fluxo (destaque)

```
Modalidade de fluxo (fila de tarefas)
        │
        ▼
Enquete ── snapshot das etapas ──► _enquete_etapa
        │
        ├── entrega na CAIXA DE ENTRADA de cada usuário dos grupos
        │        status: aguardando / aberta / encerrada
        │
        ▼
Resposta do destinatário  ──►  resposta gravada em _resposta
        │                       caixa do respondente vira SAÍDA
        │                       (enquete anônima grava userid = 0)
        ▼
Entrega da PRIMEIRA ETAPA (análise) ao responsável atual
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
arquivadaem / arquivadapor  ──►  fluxo encerrado
```

### Passo a passo

1. **Encaminhamento.** A enquete é entregue aos usuários dos grupos. A caixa de
   entrada deles mostra o item com a situação calculada pela janela:
   *aguardando*, *aberta* ou *encerrada*. Fora da janela o botão **Responder**
   fica desabilitado.
2. **Resposta.** `caixa_responder` exige a linha de **entrada** do usuário,
   recusa quem já respondeu (`erro_enquete_ja_respondida`), revalida a
   participação **atual** no grupo e a janela de datas, e valida cada resposta
   contra a modalidade (texto não vazio, numérica, alternativa existente).
   Na mesma transação:
   - grava a resposta em `_resposta` (anônima: `userid = 0`);
   - converte a caixa do respondente de `entrada` em `saida`;
   - registra o movimento;
   - entrega a enquete à caixa de entrada do responsável pela **etapa atual**
     (a primeira análise pendente).
3. **Análise.** `concluir_etapa` só aceita o responsável pela etapa atual.
   A análise exige parecer (`erro_parecer_obrigatorio`); o parecer é gravado em
   `_parecer` com o `etapaid`, então o mesmo usuário pode assinar duas análises
   da mesma enquete sem sobrescrever a primeira. Concluir marca a etapa como
   `concluida` e entrega a próxima.
   A caixa de entrada de quem concluiu vira `arquivamento` (histórico do
   trabalho) e deixa de aparecer como pendência. Se a mesma pessoa já tinha uma
   linha de arquivamento daquela enquete, a entrada é apagada, para não duplicar
   a linha única por (enquete, usuário, caixa).
4. **Arquivamento.** É a última tarefa, obrigatória, e não pede parecer. Sem
   próxima etapa, a enquete recebe `arquivadaem`/`arquivadapor` e sai do fluxo.
5. **Depois do arquivamento.** A enquete continua no **Arquivo** e nos
   **Relatórios** para consulta; ela não é mais respondível nem analisável.

### Quem entra ou sai do grupo

- **Entrou depois:** ao salvar o grupo, `caixas::entregar_novos_membros()`
  entrega as enquetes ainda respondíveis (não arquivadas e com `datafim` no
  futuro) a quem entrou. Quem já tem qualquer linha na caixa daquela enquete
  (por exemplo, já respondeu e voltou ao grupo) não recebe outra.
- **Saiu antes de responder:** `caixas::retirar_removidos()` apaga a entrada
  daquele usuário nas enquetes do grupo. Ficam as linhas de quem continua
  destinatário por outro grupo, a de quem já respondeu e a do responsável pela
  etapa atual (a entrada da análise é trabalho, não convite).
- A retirada não grava movimentação; a alteração do grupo já entra na trilha de
  auditoria.

---

## 7. Onde a enquete aparece

| Tela | O que mostra |
|---|---|
| **Caixas** | Caixa de entrada (responder / trabalho da análise) e caixa de saída (o que o usuário respondeu ou concluiu), em uma linha por enquete, identificada pelo **período** — o **código** não aparece (nem no detalhe, nem no modal de resposta). O **Detalhes** (histórico com o mapa do fluxo, sem pareceres) é da gestão: sem `manage` o botão não aparece. |
| **Análise** | Todas as enquetes em que o usuário tem **alguma** etapa de análise — atual, futura ou já concluída por ele —, separadas em “Em análise” e “Analisadas”. O botão **Análise** abre o modal com os resultados, os usuários do envio e os pareceres; **Detalhes** (só com `manage`) abre o drawer à direita com o fluxo e o histórico. |
| **Arquivo** | Enquetes cuja etapa de arquivamento atual é do usuário, separadas em pendentes e arquivadas, com finalização. |
| **Relatório** | Relatório de enquetes em **modal central**: filtro por tipo e situação, resumo (enviados, respondidos, pendentes e taxa) e respostas obtidas; o resultado consolidado (estatísticas, gráficos por questão, CSV, impressão e auditoria) abre no drawer da direita, pelo botão **Detalhes** — que só aparece com `manage`. |
| **Gestão › Cadastrados** | Tipo, modalidade e enquete cadastrados, com edição, detalhe somente leitura e exclusão confirmada. |

A **lista de presença** tem atalhos próprios de Análise e Arquivo — não aparece
nas listas de enquete —, mas o responsável pela primeira tarefa recebe a lista
na Caixa para marcar as presenças.

---

## 8. Contrato técnico

- **Serviços:** `classes/local/servicos/enquetes.php` (tipo, modalidade e enquete),
  `tarefas.php` (fila e snapshot das etapas), `caixas.php` (entrega, resposta,
  etapa e arquivamento), `relatorios.php` (resultados) e `csv.php` (importação e
  exportação).
- **Tabelas:** `local_gestaoacademica_fluxo_tipo` (o tipo de enquete; a tabela é
  compartilhada com os tipos de fluxo, publicação e lista de presença, separados
  por `modalidade`),
  `_enquete_modalidade`, `_enquete`, `_enquete_tarefa`, `_enquete_etapa`,
  `_caixa`, `_movimento`, `_resposta` e `_parecer`. Perguntas, respostas e a
  lista de grupos são JSON.
- **Capability por operação:** a lista canônica é o mapa `$operacoes` de
  `ajax/api.php`. As operações `caixa_*`, `etapa_concluir`, `analise_*` e
  `arquivo_*` não declaram capability: a autorização fina é a linha da caixa ou
  a etapa atual do próprio usuário, checada no serviço.
- **Ações da API:** `enquete_listar`, `enquete_detalhar`, `enquete_salvar`,
  `enquete_excluir`, `enquete_proximo_codigo`, `caixa_listar`, `caixa_obter`,
  `caixa_responder`, `caixa_historico`, `analise_listar`,
  `analise_resultado`, `parecer_salvar`, `arquivo_listar`,
  `arquivo_resultado`, `etapa_concluir` e `relatorio_*`.
- **CSV por etapa:** `tipo` (`tarefas`), `modalidade` (`perguntas` em JSON) e
  `enquete` (`tipocodigo`, `modalidadecodigo`, `grupos`, `datainicio`, `datafim`,
  `anonima`). O código da enquete é gerado no encaminhamento e a coluna serve
  só de referência. Importar uma enquete copia o fluxo do tipo e entrega nas
  caixas, como o formulário.
- **Auditoria (§10):** a API registra `enquete_salvar`, `enquete_excluir`,
  `caixa_responder` (só a quantidade de respostas), `parecer_salvar` e
  `etapa_concluir` na trilha encadeada. O conteúdo respondido não é copiado para
  a trilha.

---

## 9. Privacidade

- A resposta guarda o usuário e as respostas em `_resposta`; na enquete
  **anônima** o `userid` é gravado como 0, e o relatório não identifica quem
  respondeu.
- A trilha de auditoria guarda apenas `userid` e ids; não copia nome, e-mail nem
  o conteúdo das respostas.
- Na exclusão de dados do usuário, as caixas, movimentos, respostas, pareceres
  e linhas da lista de presença dele são apagados; a responsabilidade por etapa
  (`_enquete_tarefa` e `_enquete_etapa`) é **anonimizada** (`userid = 0`) e a
  etapa ainda pendente do usuário é apagada, para a enquete seguir para a
  próxima etapa sem parar na mão de quem não existe mais.
