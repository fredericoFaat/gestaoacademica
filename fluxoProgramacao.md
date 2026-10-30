# Programação — funcionamento e fluxo

Documento de referência da **programação**, da **Gestão**
(`gestao.php`). Descreve as três etapas de cadastro, as regras de
horário e a montagem do calendário, destacando **como a programação é
construída e reaproveitada** pela lista de presença.

---

## 1. Onde fica e quem usa

- **Página:** Gestão → atalho **Nova programação** (ícone
  `calendar-days`).
- **Abertura:** o atalho abre o drawer do painel (`Nova programação`), com o
  menu de ícones à esquerda e o conteúdo à direita.
- **Permissões:** leitura (`local/gestaoacademica:view`) para listar agendas,
  modalidades e programações; escrita (`local/gestaoacademica:manage`) para
  cadastrar, editar e excluir.
- **Quem usa a programação:** o docente, ao montar a **lista de presença**, que
  lê os eventos da programação no calendário (`eventos_do_mes`).

A programação não tem fluxo de tarefas próprio: ela não é analisada nem
arquivada. O que caminha pelo fluxo são as listas de presença geradas a partir
dos seus eventos.

---

## 2. Seções do drawer

| Ícone | Seção | O que faz |
|---|---|---|
| `+` | **Novo** | Formulário em etapas: Agenda, Modalidade de horário e Edição de programação |
| lista | **Cadastrados** | Lista agendas, modalidades e programações, com **Editar**, **Excluir** e **Detalhes** (só com `manage`, §12) |
| upload | **Upload em massa** | Modalidade, prévia e importação CSV das etapas `agenda`, `horario_modalidade` e `programacao` |

O seletor de etapas aparece no **Novo**, em **Cadastrados** e em **Upload em
massa**; a barra **Voltar/Próximo** só troca a etapa — não salva nem valida.

---

## 3. Etapa 1 — Agenda

- **Campos:** código `Agenda` + 4 números (gerado pelo servidor, somente
  leitura) e descrição.
- `salvar_agenda()` grava a agenda e, **na mesma transação**, cria a
  **programação vazia** dela (`garantir_programacao()`): cada agenda tem uma
  única programação, garantida pelo índice único por `agendaid`. A etapa 3
  apenas edita essa linha.

---

## 4. Etapa 2 — Modalidade de horário

- **Campos:** código `Modalidade de horário` + 4 números (somente leitura), descrição e os
  **eventos** da modalidade.
- **Eventos:** cada um tem nome, **início** e **término** no formato `HH:MM`
  (`char(5)`), com término depois do início
  (`erro_evento_horario_ordem`). Nome e horários são obrigatórios.
- A modalidade é um molde de turno (por exemplo, “Aulas de 50 minutos”) e pode ser
  **replicado** em vários dias da programação.
- Editar a modalidade substitui a lista de eventos dele; excluir a modalidade remove os
  eventos. Modalidade em uso por alguma programação não pode ser excluída
  (`erro_modalidade_em_uso`).

---

## 5. Etapa 3 — Edição de programação

É a montagem do calendário da agenda.

- **Escolha da agenda:** a etapa começa com o dropdown de **agenda**. Ao
  selecioná-la, `programacao_por_agenda` carrega a programação única e os
  dias/eventos já gravados no calendário para edição.
- **Modalidade de horário:** o dropdown escolhe o molde usado no botão
  **Replicar modalidade de horários nos dias selecionados**.
- **Calendário:** `lib/CalendarioMes.svelte` mostra o mês. Clicar no dia apenas
  **marca/desmarca** a seleção — não abre diálogo. Os eventos de um dia ficam
  no botão **Detalhes** da lista de dias selecionados, que abre o modal do dia
  com **Novo evento**, **Editar** e **Excluir**.
- **Eventos do dia:** nome, início e término (`HH:MM`, término depois do
  início) e uma ou mais **unidades didáticas** em multiselect, validadas
  contra `local_gestaoacademica_unidade_curricular`
  (`erro_programacao_unidade_invalida`).
- **Replicar modalidade:** copia os eventos da modalidade escolhida para **cada dia
  selecionado**, sem duplicar evento idêntico (mesmo nome e horário).
- **Gravação:** `salvar_programacao()` exige agenda e modalidade existentes
  (`erro_programacao_agenda_*`, `erro_programacao_modalidade_*`) e ao menos um dia
  (`erro_programacao_dias_obrigatorios`). O `id` do cliente é ignorado: a
  gravação é sempre na linha única da agenda e **substitui** os dias e eventos
  dela em uma transação.
- **Código:** a programação **não tem código próprio**; o nome exibido é o da
  agenda.

---

## 7. O fluxo (destaque)

```
Agenda (Agenda) ──► cria a PROGRAMAÇÃO VAZIA da agenda (1 por agenda)
        │
        ▼
Modalidade de horário (Modalidade de horário) ── eventos: nome + início + término
        │
        ▼
Edição de programação
        │   escolhe a agenda ──► carrega dias/eventos gravados
        │   seleciona dias no calendário
        │   replica a modalidade (sem duplicar evento idêntico)
        │   ajusta eventos do dia + unidades didáticas
        ▼
salvar_programacao ──► substitui dias e eventos da agenda
        │
        ▼
Calendário da agenda  ──►  listas de presença (eventos_do_mes)
```

### Passo a passo

1. **Agenda.** A agenda nasce com a programação vazia que será editada na
   etapa 3.
2. **Modalidade.** O molde de horários define os eventos que serão replicados nos
   dias escolhidos.
3. **Montagem.** O usuário escolhe a agenda, marca os dias no calendário,
   replica a modalidade e ajusta os eventos de cada dia (inclusive as unidades
   curriculares).
4. **Gravação.** A programação é salva substituindo os dias e eventos anteriores
   daquela agenda; nenhuma outra agenda é afetada.
5. **Uso pela lista de presença.** A lista consulta os eventos do mês
   (`eventos_do_mes`) e só aceita eventos cujas unidades estejam entre as
   unidades em que o docente tem **docência em vigor**. As presenças são
   montadas a partir desses eventos.

### Exclusões em cascata

- Excluir uma **programação** remove os dias e os eventos dela.
- Excluir uma **agenda** remove a programação, os dias e os eventos dela.
- Excluir uma **modalidade** remove os eventos dele.

---

## 8. Onde a programação aparece

| Tela | O que mostra |
|---|---|
| **Gestão › Cadastrados** | Agenda, modalidade de horário e programação, com edição, detalhe somente leitura e exclusão confirmada. |
| **Edição de programação** | Calendário do mês com o **dia atual** marcado, os dias selecionados e a contagem de eventos de cada dia. |
| **Gestão › Nova lista de presença** | Calendário do mês com os eventos da programação, que alimentam a lista. |
| **Detalhe da programação** | Agenda, modalidade, dias, eventos e unidades didáticas, além do histórico de auditoria. |

---

## 9. Contrato técnico

- **Serviço:** `classes/local/servicos/programacao.php` (agenda, modalidade,
  programação, dias, eventos e exclusões). O calendário da programação mostra
  **só** os dias e eventos gravados na programação: os eventos do calendário do
  Moodle não são exibidos na grade.
- **Tabelas:** `local_gestaoacademica_agenda`,
  `_horario_modalidade`, `_horario_modalidade_evento`,
  `_programacao` (única por agenda), `_programacao_dia` (único por programação
  e dia) e `_programacao_evento` (`unidadeids` em JSON). Horários são `char(5)`
  no formato `HH:MM`. A tabela `_agenda_tipo` (TAGD) saiu do plugin.
- **Ações da API:** `programacao_listar`, `programacao_detalhar`,
  `programacao_proximo_codigo`, `programacao_salvar`,
  `programacao_por_agenda` e `programacao_excluir`.
- **CSV por etapa:** `agenda` (`tipo,codigo,descricao`),
  `horario_modalidade` (`eventos` em JSON com `name`, `starttime` e `endtime`) e
  `programacao` (`agendacodigo`, `modalidadecodigo` e `dias` em JSON com `data` e
  `eventos`, incluindo `unidadeids`). A programação não tem nome nem código: o
  nome exibido é o da agenda.
- **Auditoria (§10):** `programacao_salvar` e `programacao_excluir` entram na
  trilha encadeada; as entidades da trilha são `agenda`, `modalidade` e
  `programacao`.
