# Currículo — funcionamento e fluxo

Documento de referência do fluxo de **currículo**, da **Gestão curricular**
(`gestao.php`). Descreve as sete etapas de cadastro, o mapa de
**Design de currículo** e as regras de vínculo, pré-requisito e avaliação,
destacando **como o currículo é montado** e como ele chega aos cursos.

---

## 1. Onde fica e quem usa

- **Página:** Gestão curricular → atalho **Currículo** (ícone
  `book-marked`).
- **Abertura:** o atalho abre o drawer do painel, com o menu de ícones à
  esquerda e o conteúdo à direita.
- **Permissões:** leitura (`local/gestaoacademica:view`) e escrita
  (`local/gestaoacademica:manage`).
- **Quem usa:** a coordenação acadêmica, que monta a grade do curso com as
  unidades didáticas já cadastradas no fluxo de unidades.

O currículo **não tem fluxo de tarefas**: não é analisado nem arquivado. Ele é
usado pelo **vínculo do curso** (junto com projeto pedagógico e perfil por
competências), pela **programação** e pela **lista de presença**.

---

## 2. Seções do drawer

| Ícone | Seção | O que faz |
|---|---|---|
| `+` | **Novo** | Formulário em etapas: tipo de módulo, tipo de período, currículo, vínculos, pré-requisitos, modalidade de avaliação e avaliação |
| lista | **Cadastrados** | Lista as sete etapas, com **Editar**, **Excluir** e **Detalhes** (só com `manage`, §12) |
| upload | **Upload em massa** | Arquivo de exemplo, prévia e importação CSV da etapa ativa |
| caneta | **Design** | Mapa completo do currículo (vínculos, tipos e avaliações) |

O menu tem **Novo, Cadastrados, Upload em massa e Design** — o fluxo de currículo
**não tem** Arquivo (a importação do documento `.odt` é do fluxo de unidade
curricular). Em **Design** os steps e a barra **Voltar/Próximo** ficam
escondidos e o título do drawer passa a `Design: currículo`.

**CSV:** as **sete etapas** têm entidade própria de exportação e importação
(`curriculo_modulo_tipo`, `curriculo_periodo_tipo`, `curriculo`,
`curriculo_vinculo`, `curriculo_prerequisito`, `curriculo_avaliacao_tipo` e
`curriculo_avaliacao`, em §16 do `AGENTS.md`): cada lista de **Cadastrados** tem
**Exportar CSV** e a seção **Upload em massa** importa a etapa escolhida, aceita
arrastar e soltar e valida tudo na prévia antes de gravar.

- **Vínculo**: a importação **acrescenta** ao currículo os vínculos que ainda
  não estão lá, sem apagar os existentes (a tela envia a lista completa, então o
  CSV mantém as linhas atuais e soma a nova).
- **Pré-requisito**: a linha identifica o vínculo (currículo + unidade) e
  substitui a lista de pré-requisitos dele.

---

## 3. Etapas do cadastro

### 3.1 Tipo de módulo

- **Campos:** nome, código `TMOD` + 4 números (gerado pelo servidor, somente
  leitura) e descrição.
- Tipo em uso por algum vínculo não pode ser excluído.

### 3.2 Tipo de período

- **Campos:** nome, código `TPER` + 4 números (somente leitura) e descrição.
- Tipo em uso por algum vínculo não pode ser excluído.

### 3.3 Currículo

- **Campos:** nome, código `CCLO` + 4 números (somente leitura), descrição e
  **data de início** (obrigatória).
- A lista de Cadastrados mostra a data de início, ordenada da mais recente para
  a mais antiga (registros antigos sem data ficam no fim).

### 3.4 Vínculos

- **Campos por linha:** **unidade didática**, **carga horária** (somente
  números), **tipo de módulo**, **tipo de período** e, opcionalmente, os
  **cursos do Moodle**.
- A tela envia a **lista completa** do currículo; o serviço reconcilia por id —
  atualiza as mantidas, cria as novas e exclui as removidas. É o que permite
  editar e **acrescentar mais unidades** na mesma etapa.
- A mesma unidade **não pode aparecer duas vezes** no currículo: além da
  validação em PHP, o banco tem índice único (`curriculoid` +
  `unidadecurricularid`) e a gravação traduz o erro em
  `erro_curriculo_vinculo_duplicado`.
- **Pré-requisitos** ficam no próprio vínculo (`prerequisitoids` em JSON): são da
  unidade vinculada, não do currículo.

### 3.5 Pré-requisitos

- A etapa escolhe o **currículo**, abre as unidades vinculadas a ele, seleciona
  a unidade que vai **receber** os pré-requisitos e oferece as outras unidades do
  **mesmo currículo** como multiselect opcional (a própria unidade não entra).
- A gravação é `curriculo_prerequisitos_salvar` com `vinculoid` +
  `prerequisitoids`. Unidade que sai do currículo é retirada dos pré-requisitos
  das demais.

### 3.6 Modalidade de avaliação

- **Campos:** nome, código `TAVA` + 4 números (somente leitura) e descrição.
- Tipo usado por alguma avaliação não pode ser excluído.

### 3.7 Avaliação

- **Campos:** nome, código `AAPR` + 4 números (somente leitura), descrição,
  **unidades didáticas** e **modalidades de avaliação** (multiselect) e,
  opcionalmente, **quizzes**.
- `curriculo_quizzes` só devolve quizzes dos cursos vinculados às unidades
  escolhidas (vínculos do currículo), então a tela nunca oferece quiz de curso
  sem vínculo; ao mudar as unidades a seleção é podada.

---

## 4. Design de currículo

`DesignCurriculo.svelte` é o mapa completo do currículo, na mesma grade de três
colunas do Design de unidade didática, com o mesmo canvas
(`mapa/CanvasGrafo.svelte`), card `mapa/curriculo/NoCurriculoCard.svelte` e
painel `mapa/curriculo/PropriedadesCurriculo.svelte`.

- **Entidades e regras** (`mapa/curriculo/tipos.ts`):
  - currículo → vínculo (unidade no currículo);
  - vínculo → tipo de módulo e tipo de período (pai único: o novo substitui o
    anterior);
  - vínculo → vínculo como **pré-requisito** (só no mesmo currículo e sem
    ciclo, via `criaCiclo()`);
  - avaliação → vínculos + modalidade de avaliação.
- **Campos:** vínculo (unidade, carga horária e cursos), currículo (com data de
  início) e as entidades simples usam os mesmos campos do formulário.
- **Salvar estrutura** grava na ordem do fluxo com as APIs existentes:
  1. entidades simples (`curriculo_salvar`);
  2. vínculos por currículo (`curriculo_vinculos_salvar`, lista completa
     preservando os ids);
  3. avaliações (`curriculo_salvar` com unidades/tipos, mantendo `quizids` e as
     unidades sem vínculo no mapa);
  4. por fim os pré-requisitos alterados (`curriculo_prerequisitos_salvar`,
     depois de recarregar os ids).

  Ao final, `curriculo_listar` remonta o grafo preservando as posições.
- **Excluir:** usa `curriculo_excluir` com confirmação e, para o vínculo,
  `curriculo_vinculos_salvar` com as linhas restantes. A exclusão do vínculo é
  recusada quando é a **última unidade** do currículo ou quando há mudanças
  pendentes nele.
- **Lista alternativa:** mostra currículo, vínculos, tipos, avaliações e
  unidades no mesmo grafo em texto.
- **Atalhos:** `Ctrl/Cmd+S` salva, `Delete` remove o item selecionado e `Esc`
  limpa a seleção. O drawer fica largo (`.sys-drawer.gs-drawer-design`).

---

## 5. O fluxo (destaque)

```
Tipo de módulo (TMOD)      Tipo de período (TPER)
        │                         │
        └──────────┬──────────────┘
                   ▼
            Currículo (CCLO) ── data de início
                   │
                   ▼
        Vínculos (unidade + carga horária + módulo + período + cursos)
                   │        │
                   │        └──► PRÉ-REQUISITOS (mesmo currículo, sem ciclo)
                   ▼
        Modalidade de avaliação (TAVA) ──► Avaliação (AAPR) ── unidades + tipos + quizzes
                   │
                   ▼
        Design do currículo ──► Salvar estrutura (ordem do fluxo)
                   │
                   ▼
        Vínculo do curso (Gestão curricular › Cursos)
        projeto pedagógico + currículo + perfil por competências
                   │
                   ▼
        Programação (unidades dos eventos) ──► lista de presença
```

### Passo a passo

1. **Base.** Tipos de módulo e de período são cadastrados antes do currículo;
   o currículo guarda nome, código automático e data de início.
2. **Vínculo.** Cada unidade entra no currículo com carga horária, módulo,
   período e cursos do Moodle. A lista é reconciliada por id, então acrescentar
   uma unidade nova não apaga as existentes.
3. **Pré-requisitos.** A unidade vinculada recebe as outras unidades do mesmo
   currículo como pré-requisito; o sistema recusa ciclo e unidade de outro
   currículo.
4. **Avaliação.** A avaliação liga unidades e modalidades de avaliação e, se houver,
   quizzes dos cursos vinculados.
5. **Design.** O mapa mostra currículo → vínculos → tipos, pré-requisitos e
   avaliações. **Salvar estrutura** grava na ordem do fluxo com as APIs
   existentes e remonta o grafo preservando as posições.
6. **Uso.** O currículo aparece no **vínculo do curso** (junto com projeto
   pedagógico e perfil por competências), e as unidades vinculadas alimentam a
   programação e a lista de presença.

### Exclusões em cascata

- Excluir o **currículo** apaga os vínculos dele e os ids nas avaliações.
- Excluir um **vínculo** (pela etapa ou pelo Design) é recusado quando é a
  última unidade do currículo ou quando há mudanças pendentes; ao sair, o id da
  unidade é retirado dos pré-requisitos e das avaliações.
- Excluir uma **unidade didática** chama `curriculos::remover_unidade()`, que
  apaga os vínculos e retira o id dos JSON de pré-requisitos e avaliações.
- Tipo de módulo/período em uso por vínculo e modalidade de avaliação usado por
  avaliação são recusados.

---

## 6. Onde o currículo aparece

| Tela | O que mostra |
|---|---|
| **Gestão curricular › Cadastrados** | Tipo de módulo, tipo de período, currículo, vínculos, pré-requisitos, modalidade de avaliação e avaliação, com edição, detalhe somente leitura e exclusão confirmada. |
| **Gestão curricular › Design** | Mapa completo do currículo, com vínculos, tipos, pré-requisitos e avaliações. |
| **Gestão curricular › Cursos › Vínculo do curso** | Currículo escolhido no vínculo do curso, com projeto pedagógico e perfil por competências. |
| **Detalhe do currículo** | Identificação, data de início, vínculos e histórico de auditoria. |

---

## 7. Contrato técnico

- **Serviço:** `classes/local/servicos/curriculos.php` (tipos, currículo,
  vínculos, pré-requisitos, avaliações, quizzes e exclusões) e
  `unidades.php` (unidades didáticas usadas nos vínculos).
- **Tabelas:** `local_gestaoacademica_curriculo_modulo_tipo` (TMOD),
  `_curriculo_periodo_tipo` (TPER), `_curriculo` (CCLO, com `datainicio`),
  `_curriculo_vinculo` (currículo + unidade + carga horária + módulo + período +
  `courseids` e `prerequisitoids` em JSON),
  `_curriculo_avaliacao_tipo` (TAVA) e `_curriculo_avaliacao` (AAPR, com
  `unidadecurricularids`, `avaliacaotipoids` e `quizids` em JSON). O índice
  único `curriculo_unidade` impede repetir a mesma unidade no currículo.
- **Ações da API:** `curriculo_listar`, `curriculo_proximo_codigo`,
  `curriculo_quizzes`, `curriculo_salvar`, `curriculo_vinculos_salvar`,
  `curriculo_prerequisitos_salvar` e `curriculo_excluir`.
- **Auditoria (§10):** `curriculo_salvar` e `curriculo_excluir` gravam na trilha
  a entidade da etapa (`modulo`, `periodo`, `curriculo`, `avaliacao_tipo` ou
  `avaliacao`); `curriculo_vinculos_salvar` e `curriculo_prerequisitos_salvar`
  usam a entidade `curriculo_vinculo`, uma linha por operação. A remoção de
  unidade no currículo é registrada pela gravação da unidade.
- **Privacidade:** as tabelas guardam `usermodified` e entram no provider; não
  há dados pessoais nos vínculos além dos ids de curso.
