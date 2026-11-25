# Lista de presença — funcionamento e fluxo

Documento de referência da **lista de presença**, da **Gestão**
(`gestao.php`). Descreve as etapas de cadastro, as regras de designação e
de prazo e, principalmente, **como a lista caminha pelo fluxo de tarefas** desde
o envio até o arquivamento.

---

## 1. Onde fica e quem usa

- **Página:** Gestão → atalho **Lista de presença** (ícone
  `clipboard-check`).
- **Abertura:** o atalho abre o drawer do painel (`Lista de presença`), com
  o menu de ícones à esquerda e o conteúdo à direita.
- **Permissões:** leitura (`local/gestaoacademica:view`) para listar as modalidades
  de fluxo, as legendas de motivo de ausência e as listas; escrita (`local/gestaoacademica:manage`)
  para cadastrar, enviar e excluir. A marcação dos motivos, a análise e o
  arquivamento não usam essas capabilities: valem a **linha da caixa** e a
  **etapa atual** do próprio usuário (§14/§15 do AGENTS.md).
- **Quem monta:** o docente, a partir dos eventos da **programação** em que tem
  designação em vigor.
- **Quem conclui a primeira tarefa:** o **estudante responsável** escolhido na
  própria lista, que confirma as presenças e informa o motivo de cada ausente.
- **Quem analisa e quem arquiva:** definido na **fila de tarefas da modalidade de
  fluxo** escolhido na etapa Lista, cada tarefa com um usuário responsável.

A lista de presença é uma modalidade do mesmo fluxo de tarefas: usa as tabelas
da enquete com `modalidade = lista_presenca`. Por isso Caixa, Análise, Arquivo,
Relatórios e auditoria funcionam com as mesmas regras — não existem tabelas
paralelas de etapa, caixa ou parecer.

---

## 2. Seções do drawer

| Ícone | Seção | O que faz |
|---|---|---|
| `+` | **Novo** | Formulário em etapas: **Motivo de ausência** e **Lista de presença** |
| chave | **Acesso** | Formulário alternativo de envio (`variante="acesso"`), para quem só tem o acesso |
| upload | **Upload em massa** | Arquivo de exemplo, prévia e importação CSV da etapa ativa |

A seção **Cadastrados** não existe neste fluxo: a etapa **Motivo de ausência** só
mostra as legendas marcadas como motivo de ausência e o tempo limite (não há
cadastro de motivo para listar), e as **listas** ficam no fim da etapa Lista
(§13 do `AGENTS.md`). As etapas são **Motivo de
ausência** e **Lista de presença** — não há mais etapa Tipo, porque o tipo da
lista é uma **modalidade de fluxo**.

**CSV:** a lista tem entidade própria (`lista_presenca`, em §16 do `AGENTS.md`) e a
etapa Motivo de ausência não tem CSV; o tipo da lista **não** é entidade,
porque é uma modalidade de fluxo importado pelo atalho **Modalidade de fluxo,
check-list, legenda e ações**. A seção **Upload em massa** importa a etapa escolhida,
aceita arrastar e soltar e valida tudo na prévia antes de gravar. A etapa ativa
(Motivo ou Lista de presença) é o contexto de **Novo** e do upload; a barra
**Voltar/Próximo** só troca a etapa — não salva nem valida.

Na lista, `eventos` localiza os eventos da programação pelo dia, horário e nome,
e `presencas` marca todos os estudantes do projeto com `P` ou `A`; valem as
regras do formulário (designação em vigor, prazo do tempo limite e responsável
inscrito no curso).

---

## 3. Fila de tarefas

A lista de presença **não tem tipo próprio**: o tipo dela é uma **modalidade de fluxo**
da modalidade `lista_presenca`, cadastrada no atalho **Modalidade de fluxo,
check-list, legenda e ações** (etapa Tipo de fluxo), e é ele que define **quem analisa e
quem arquiva**.

- **Fila de tarefas** (`FilaTarefas.svelte` →
  `local_gestaoacademica_enquete_tarefa`):
  - **uma ou mais análises**, na ordem em que devem acontecer;
  - **exatamente um arquivamento**, sempre por último;
  - cada tarefa tem um responsável (`userid`).

  `tarefas::normalizar()` recusa fila sem análise, sem arquivamento, com
  arquivamento duplicado ou tarefa depois do arquivamento. Modalidade de fluxo em
  uso por alguma lista não pode ser excluído.

---

## 4. Etapa 1 — Motivo de ausência

A etapa **não cadastra motivo**: ela lê as **legendas** marcadas como **Motivo de
ausência** em **Modalidade de fluxo, check-list, legenda e ações**
(`legenda_listar` com `uso`, em `legendas::listar(legendas::USO_MOTIVO)`). São
essas legendas que o responsável pela primeira tarefa escolhe para cada estudante
ausente — a lista aponta direto para a legenda, sem cadastro intermediário.

- **Sem lista de motivos:** a etapa mostra as legendas disponíveis (nome, sigla e
  código, somente leitura) e nada é copiado: criar, editar ou excluir a legenda no
  fluxo dela reflete na próxima lista, e listas já informadas guardam o id da
  legenda escolhida.
- **Motivo do ausente:** `_lista_presenca_aluno.motivolegendaid`. Não existe
  cadastro de motivo (MTLP): a lista aponta para a legenda.
- **Tempo limite:** entre 1 minuto e 1440 minutos (24 horas), no mesmo
  formulário. O prazo é contado a partir do **início do primeiro evento** da
  lista, e não do momento do cadastro. Sem tempo limite configurado a lista não
  é montada (`erro_lista_presenca_tempo`). O valor fica numa linha única da
  tabela satélite `local_gestaoacademica_lista_presenca_tipo` (`tipoid = 0`),
  que antes guardava o tempo por tipo, e a lista copia o valor como snapshot.
- **CSV:** a etapa não tem entidade; o **Upload em massa** aparece só na etapa
  Lista de presença.

---

## 5. Etapa 3 — Lista de presença

É a montagem e o encaminhamento da lista.

- **Campos:** código `Lista_de_presença_` + 4 números (somente leitura), **tipo de fluxo**
  (dropdown único, só os de lista de presença), **projeto pedagógico**
  (dropdown único), **eventos** (calendário do mês, com os eventos da
  programação) e **observações**.
- **Sem nome:** a lista **não tem campo Nome** — o código gerado na gravação é
  o rótulo do registro. Como `_enquete.name` é NOT NULL e compartilhada com a
  enquete, o informe e o aviso, a lista grava o próprio código nela (o
  upgrade `2026102789` reescreveu o nome das listas antigas para o código).
- **Código no Acesso:** o formulário do **Acesso** não mostra o campo Código; a
  etapa Lista do assistente continua mostrando, somente leitura.
- **Eventos:** o calendário (`lib/CalendarioMes.svelte`) mostra os eventos da
  programação do mês. Só entram eventos cujas unidades didáticas estejam
  entre as unidades em que o docente tem **designação em vigor**
  (`docencias::unidades_em_vigor()`); evento sem designação é recusado
  (`erro_lista_presenca_sem_docencia`).
- **Link direto no evento:** `gestao.php?abrir=listapresenca&eventoid=N` (botão
  **Nova lista de presença** de cada evento no modal de programação do formato de
  curso Moderno) abre o atalho da lista com curso, agenda, dia e evento já
  escolhidos (`ListaPresencaForm`, prop `eventoInicial`). O evento é selecionado
  por `alternarEvento()`, com as mesmas regras do clique no card: fora da
  subturma ou do prazo ele não entra e a tela mostra o motivo — marcada
  **Presença de turma** ou **Acesso irregular**, basta clicar no card. Mesmo
  mecanismo do diário de instrução (AGENTS.md, “Diário de instrução”).
- **Mesmo curso:** todos os eventos precisam pertencer a cursos do Moodle
  ligados às unidades; sem curso comum a lista é recusada
  (`erro_lista_presenca_sem_curso` e `erro_lista_presenca_cursos_diferentes`).
- **Projeto:** a lista escolhe um projeto pedagógico entre os projetos das
  unidades dos eventos. Trocar os eventos recarrega os projetos.
- **Estudantes:** vêm do projeto escolhido, no curso comum dos eventos
  (`estudantes_do_projeto()`); sem estudante a lista não é criada
  (`erro_lista_presenca_sem_estudantes`).
- **Presenças:** a tela lista os estudantes com marcação **P/A** em botões
  (`role="radio"` + `aria-checked`, sem `input` oculto). A gravação exige
  **todos** os estudantes marcados (`erro_lista_presenca_presenca_incompleta`).
- **Responsável:** é um **estudante inscrito no curso**, escolhido entre os
  listados. Ele assume a **primeira tarefa** do tipo no lugar do responsável
  configurado (`erro_lista_presenca_responsavel` quando não pertence ao curso).
- **Prazo:** a gravação é recusada quando `agora` já passou do início do
  primeiro evento mais o tempo limite do tipo
  (`erro_lista_presenca_fora_do_prazo`).
- **Confirmação:** o envio passa pelo `DialogoConfirmacao` (§8/§9) antes da
  chamada `lista_presenca_salvar`.

A gravação (`listas_presenca::salvar_lista()`) acontece em **uma transação**:

1. insere a lista em `local_gestaoacademica_enquete`
   (`modalidade = lista_presenca`, código `Lista_de_presença_`, gravado também em `name`);
2. grava `local_gestaoacademica_lista_presenca` (tipo, tempo limite, projeto,
   curso e observações);
3. grava um `local_gestaoacademica_lista_presenca_evento` por evento, com o dia,
   o horário, as unidades permitidas do docente e os cursos;
4. grava um `local_gestaoacademica_lista_presenca_aluno` por estudante, com
   `P`/`A` e o motivo ainda vazio;
5. copia a fila da modalidade de fluxo para `local_gestaoacademica_enquete_etapa`
   (`tarefas::copiar_para_enquete()`) e **troca o responsável da primeira
   etapa** pelo estudante escolhido;
6. entrega a lista na caixa de **entrada** do responsável pela primeira etapa
   (`caixas::entregar_etapa_inicial()`).

Se qualquer passo falhar, nada fica gravado. A trilha de auditoria (§10) é
gravada pela API depois da transação.

- **Edição:** a lista em andamento mantém as presenças já marcadas e o snapshot
  das etapas; editar a etapa refaz a montagem apenas enquanto a primeira tarefa
  não foi concluída.
- **Exclusão:** apaga eventos, alunos, caixas, movimentos, pareceres e etapas da
  lista na mesma transação.

---

## 6. O fluxo (destaque)

```
Modalidade de fluxo (fila de tarefas)   +   tempo limite (etapa Motivo)
        │
        ▼
Docente monta a lista  ── eventos da programação (designação em vigor)
        │                 P/A de todos os estudantes
        │                 estudante responsável pela 1.ª tarefa
        ▼
Lista entra na CAIXA DE ENTRADA do estudante responsável
        │
        ▼
Responsável confirma as presenças e informa o MOTIVO de cada ausente
        │  (lista_presenca_motivos_salvar)
        │  etapa 1 concluída ── caixa vira ARQUIVAMENTO (histórico)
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

1. **Montagem.** O docente escolhe o tipo de fluxo, os eventos do calendário, o
   projeto, marca P/A de todos os estudantes e escolhe o responsável. A lista
   nasce `pendente` na caixa de entrada desse responsável.
2. **Motivos.** `lista_presenca_obter` só devolve a lista para quem tem a linha
   na caixa; `pode_motivos` é verdadeiro apenas para o responsável pela **etapa
   1 pendente**. A tela mostra os estudantes (com filtro “Mostrar somente os
   ausentes”) e um seletor com as **legendas marcadas como motivo de ausência**
   para cada ausente. `lista_presenca_motivos_salvar` grava o `motivolegendaid` de
   **todos** os ausentes
   (`erro_lista_presenca_motivo_obrigatorio`) e, na mesma transação, conclui a
   etapa 1 (`caixas::concluir_etapa()`), entregando a lista ao responsável pela
   análise seguinte.
3. **Análise.** `etapa_concluir` só aceita o responsável pela etapa atual, exige
   parecer (`erro_parecer_obrigatorio`) e grava o parecer por etapa em
   `_parecer`. Concluir marca a etapa como `concluida` e entrega a próxima.
4. **Arquivamento.** É a última tarefa, obrigatória, e não pede parecer. Sem
   próxima etapa, a lista recebe `arquivadaem`/`arquivadapor` e sai do fluxo.
5. **Depois do arquivamento.** A lista continua no **Arquivo de lista de
   presença**, nos **Relatórios** e no detalhe somente leitura das telas de
   Análise/Arquivo, com eventos, presenças e motivos.

Diferente da enquete e do informe, a lista **não** tem resposta de
destinatários: a primeira tarefa é um trabalho do responsável estudantil, que
confirma as presenças e complementa os motivos.

---

## 7. Onde a lista aparece

| Tela | O que mostra |
|---|---|
| **Caixas** | Caixa de entrada do responsável pela etapa 1 (confirmar presenças e motivos) e caixa de saída de quem concluiu o trabalho, em uma linha por lista. O **Detalhes** (histórico com o mapa do fluxo, sem pareceres) é da gestão: sem `manage` o botão não aparece. |
| **Análise** | Atalho **Análise de lista de presença**: listas em que o usuário tem alguma etapa de análise (atual, futura ou concluída por ele), separadas em “Em análise” e “Analisadas”. O botão **Análise** abre o modal com eventos, presenças e motivos; **Detalhes** (só com `manage`) abre o drawer à direita com o mapa do fluxo e o histórico. |
| **Arquivo** | Atalho **Arquivo de lista de presença**: listas cuja etapa de arquivamento atual é do usuário, com finalização. |
| **Relatório** | **Relatório de lista de presença** em **modal central**: eventos, estudantes e etapa atual; o resultado consolidado abre no drawer da direita com mapa do fluxo, pareceres, CSV de impressão e auditoria, pelo botão **Detalhes** — que só aparece com `manage`. |
| **Gestão › Novo** | Legendas de motivo de ausência e tempo limite na etapa Motivo; listas no fim da etapa Lista, com edição, detalhe somente leitura e exclusão confirmada. |

A lista de presença tem listas próprias: **não** aparece no Arquivo de enquete
nem na Análise de enquete.

---

## 8. Contrato técnico

- **Serviço:** `classes/local/servicos/listas_presenca.php` (tempo limite,
  motivo, lista, eventos, alunos, motivos dos ausentes, resultado e exclusão).
- **Tabelas:** `local_gestaoacademica_lista_presenca_tipo` (só a linha única do
  tempo limite), `_lista_presenca`,
  `_lista_presenca_evento` e `_lista_presenca_aluno`. O fluxo reusa
  `_fluxo_tipo`, `_enquete`, `_enquete_tarefa`, `_enquete_etapa`, `_caixa`,
  `_movimento` e `_parecer` com `modalidade = lista_presenca`.
- **Ações da API:** `lista_presenca_listar`, `lista_presenca_detalhar`,
  `lista_presenca_proximo_codigo`,
  `lista_presenca_salvar`, `lista_presenca_excluir`,
  `lista_presenca_eventos` (`eventos_do_mes`, com o projeto pedagógico herdado
  de cada evento), `lista_presenca_estudantes`, `lista_presenca_obter` (Caixa) e
  `lista_presenca_motivos_salvar` (Caixa).
  `lista_presenca_obter` e `lista_presenca_motivos_salvar` não declaram
  capability: a autorização é a linha da caixa do próprio usuário.
- **Auditoria (§10):** `lista_presenca_salvar`, `lista_presenca_excluir` e
  `lista_presenca_motivos` entram na trilha encadeada; o motivo informado de
  cada estudante **não** é copiado para a trilha.
- **Privacidade:** a presença e o motivo ficam em `_lista_presenca_aluno` com
  `userid` e `usermodified`, cobertos por `TABELAS_COM_USERID` no provider; a
  exclusão de dados do usuário apaga a linha dele.
