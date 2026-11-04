# Relatório de neuroaprendizagem

Documento de referência do relatório por estudante do plugin
`local_gestaoacademica`. Descreve de onde vêm os dados, como a TRI (Rasch) entra
em cada número, o que cada camada e cada gráfico mostram, como funcionam o
drill-down de evidências e os pareceres, e quais são os limites de leitura.

> **Ressalva que vale para todo o relatório:** o que sai daqui é **indício para
> investigação, não diagnóstico**. Nenhuma tela, campo ou parecer emite rótulo de
> déficit ou transtorno. Toda diferença é publicada com tamanho de amostra (N),
> erro-padrão (EP) e banda de 95%; o que fica dentro da banda é tratado como
> ruído amostral.

---

## 1. Onde o relatório fica

- É uma **seção da página do Relatório detalhado** (`relatorio.php`), o **último
  item da sidebar**, depois do divisor que fecha o bloco dos relatórios por
  estudante: Dashboard → modalidades → histórico/diagnóstico/painel cognitivo/
  explorador → **Relatório de neuroaprendizagem**.
- Abre **no painel da página** (`naPagina`), sem drawer, sem URL própria e sem
  trocar de endereço. O componente
  `frontend/src/relatorios/NeuroRelatorio.svelte` é montado por
  `RelatoriosPainel.svelte`; o mesmo componente ainda aceita o modo drawer, mas a
  entrada atual é a seção da página.
- **Entrada cruzada:** o **Painel cognitivo** abre esta seção já no estudante e
  na função investigados (`alvoEvidencia = { userid, funcaoid }`), com o
  drill-down de evidências aberto; o alvo é consumido (`aoConsumirAlvo`) para que
  reabrir a seção pela sidebar não repita a abertura. Como o Painel lista
  estudantes de **subturma** e este relatório lista os de **turma**, o estudante
  do relatório é acrescentado ao seletor quando não está nele.
- Não existe tela de configuração: tudo é leitura sobre o que já está cadastrado
  (classificador, TRI, diários, atividades especializadas).

---

## 2. Fonte de informação

| O que o relatório mostra | De onde vem |
|---|---|
| Tentativas, notas, acertos por questão | `{quiz_attempts}` (`state = finished`) + `{question_attempts}`; leitura única de `tentativas::lote()` / `tentativas::questoes()` (nota do último passo, `maxmark`, tempo de término) |
| Funções cognitivas e a relação questão → função | `classificador::funcoes()` (catálogo inteiro) e `classificador::funcoes_por_questao()` sobre `local_gestaoacademica_classificador_relacao` (`tiporelacao = 'funcao'`, até 4 funções por questão) |
| Dificuldade dos itens (*b*) | `local_gestaoacademica_tri_item` via `tri::parametros($quizid)` e `tri::parametros(0)` (conjunto global) |
| Habilidade da tentativa (θ) | Calculada na hora, com `tri::estimar_theta()` sobre o *b* calibrado — não depende de `_tri_medida` |
| Área do questionário | `local_gestaoacademica_neuro_atividade` (quizzes × área: neuroaprendizagem, psicopedagogia ou coordenação pedagógica) |
| Fatos observados e metodologias da aula | `local_gestaoacademica_diario`, `_diario_aluno.fatolegendaids` (legendas marcadas como fato observado) e `_diario.metodologiaids` |
| Pareceres | `local_gestaoacademica_neuro_parecer` (texto livre) e `_cognitivo_parecer` / `_cognitivo_parecer_rev` (parecer orientado por evidência) |
| Turmas do estudante | Snapshots `userids` de `local_gestaoacademica_turma` (`gestor::usuarios_em_turmas()`) |

**Quem aparece no seletor:** `neuro::usuarios()` devolve apenas estudantes que
estão em **alguma turma** (união dos snapshots `_turma.userids`) **e** têm ao
menos uma tentativa finalizada — teto de 500 linhas. Quem respondeu questionário
sem estar em turma não entra na lista, mesmo tendo tentativas.

**Regra de tentativa:** só tentativa `finished`; a nota de cada questão é a do
último passo; a mesma tentativa pode aparecer várias vezes na série (é uma
**ocasião**), porque o relatório é longitudinal.

---

## 3. Filtros (curso e questionário)

- A tela oferece **Curso** e **Questionário**; o catálogo de cada um é montado a
  partir das tentativas que o estudante **realmente** tem. Um id que não exista
  nesse catálogo é descartado no servidor e volta como "todos" (a tela não
  inventa recorte vazio).
- **Questionário implica curso:** escolher um questionário fixa o curso dele;
  trocar o curso zera o questionário (`escolherCurso()`).
- O recorte é aplicado **antes de qualquer agregação** — vale para as cinco
  camadas, para a lista de questões não classificadas, para o contexto, para a
  série e para os modelos. Trocar filtro recarrega o relatório inteiro.
- O resumo do cartão de filtros mostra: tentativas no recorte, funções com dados
  (de total do catálogo) e questões respondidas **sem** função cognitiva.

---

## 4. Camada 1 — Desenvolvimento cognitivo

**O que é:** o acerto acumulado e a tendência de cada função cognitiva, tentativa
a tentativa, com o efeito da dificuldade da prova removido (Rasch).

### 4.1 Percentual por função

- Entram **todas** as funções do catálogo, inclusive as sem nenhuma questão
  respondida (`medida = false`, exibida como sem dados). "Sem dados" é uma
  resposta do relatório, não uma linha que desaparece.
- O percentual é **ponderado pela nota máxima**: `Σ ganhos / Σ maxmark × 100`,
  arredondado. Uma questão de 2 pontos pesa o dobro de uma de 1.
- Uma questão pode mobilizar **até quatro funções**; ela conta em todas. Por isso
  os percentuais das funções **não somam 100%**.
- Questão sem relação no Classificador **não** entra em nenhum percentual: vai
  para o cartão "Questões ainda não classificadas" e para o detalhe de cada
  tentativa (`naoclassificadas`).

### 4.2 Série por tentativa e resíduo Rasch

Cada ponto da série é **uma tentativa** com questão da função e traz:

- `percentual` — acerto bruto ponderado da função naquela tentativa;
- `ajustado` — **resíduo Rasch médio, em pontos percentuais**;
- `erropadrao` — EP desse resíduo médio (p.p.);
- `itensajustados` — quantos itens entraram no resíduo;
- `questoes` — quantas questões da função a tentativa teve.

O cálculo, para os *n* itens da função na tentativa:

```
r = (1/n) · Σ (x_i − P(θ, b_i)) · 100        (x = 1 acerto, 0 erro)
EP(r) = 100 · sqrt( [ΣP(1−P) + (ΣP(1−P))² · Var(θ)] / n² )
```

- `P(θ, b) = 1 / (1 + e^(−(θ − b)))` — modelo **1PL/Rasch**.
- A dicotomização usa o **corte 0,5** da fração da nota (`tri::CORTE`): metade
  ou mais da nota da questão conta como acerto.
- θ é estimado **para aquela tentativa**, com os *b* fixos. A incerteza de θ
  entra no EP porque ela desloca **todos** os esperados juntos (débil de θ).
- **Sem θ** (item sem *b*, poucos itens, resultado extremo) o ponto fica só no
  acerto bruto e a função informa `itensajustados`.

Leitura: resíduo **zero** = a função rendeu exatamente o que a habilidade do dia
e a dificuldade dos itens previam; **negativo** = rendeu menos que o esperado
para a **própria** habilidade. É o que evita ler como evolução o que foi apenas
uma sequência de provas mais fáceis.

### 4.3 Tendência

- A tendência é calculada sobre os pontos **ajustados** quando há pelo menos 2
  deles (`base = 'ajustado'`); senão, sobre o bruto (`base = 'bruto'`).
- `delta` = último − primeiro (p.p.); `inclinacao` = mínimos quadrados por
  tentativa (p.p./tentativa).
- `valido` exige **3 pontos** (`TENDENCIA_MIN_PONTOS`).
- Rótulo (`TENDENCIA_LIMIAR = 1,0 p.p./tentativa`):
  - `alta` — inclinação ≥ +1,0;
  - `queda` — inclinação ≤ −1,0;
  - `estavel` — dentro de ±1,0, com 3+ pontos;
  - `sem-tendencia` — menos de 2/3 pontos ou inclinação indefinida.

A tabela mostra função, acerto, número de questões, tendência (rótulo + Δ + p.p.
por tentativa + nº de tentativas + base) e os botões **Histórico** e
**Evidências**.

### 4.4 Avisos da camada

- **Nenhum item calibrado** no recorte (`ajuste.itenscalibrados = 0`): a série sai
  inteira no bruto e a tela avisa.
- **Ajuste parcial**: `ajuste.tentativasajustadas < resumo.tentativas` → aviso
  informando quantas tentativas têm θ.

---

## 5. Gráficos

Todos os gráficos do plugin usam o **Apache ECharts** pelo casco único
`lib/graficos/EChart.svelte` (adaptadores `LineChart`, `RadarChart`, `BarChart`,
`PieChart`); as cores vêm dos tokens do tema (`lib/graficos/tema.ts`), nunca de
hex no componente.

| Gráfico / desenho | Onde | O que mostra |
|---|---|---|
| **Linhas — histórico da função** (`LineChart`) | Camada 1, abaixo da tabela | O ponto de cada tentativa da função escolhida. Botões **Ajustado pela dificuldade** / **Acerto bruto** trocam a base; no ajustado entra uma **segunda série tracejada** com o **EP do resíduo** de cada tentativa. Eixo com sufixo ` p.p.` ou `%`; no bruto o eixo é fixo em 0–100, no ajustado é livre. O tooltip traz acerto bruto, resíduo e EP. **Clicar num ponto** abre o drill-down daquela tentativa. |
| **Linhas — acerto por função ao longo do tempo** (`LineChart`) | Camada 2 | Uma linha por função cognitiva, com o percentual **agregado por dia da data de término** das tentativas (soma das tentativas do dia). |
| **Teia de aranha / radar** (`RadarChart`) | Camada 2 | Uma série com um eixo por função **medida**; valor = percentual acumulado (0–100); detalhe no tooltip. Só aparece com **3 ou mais** funções medidas (`temRadarFuncoes`). |
| **Barras horizontais (HTML)** | Camada 2 | Lista `.gs-neuro-barras` com trilho proporcional e percentual por função — é CSS do componente, não ECharts, porque é uma tabela visual de uma coluna. |
| **Tabelas** | Camadas 1–5 | Séries, tentativas, estado-traço, resíduo, modelo. |

Observação: o relatório **não** usa `BarChart`/`PieChart` do ECharts; o acerto por
função em barras é markup do próprio componente.

---

## 6. Camada 2 — Desempenho nas avaliações

- Cabeçalho: estudante, número de tentativas e total de questões classificadas.
- **Barras por função** com o acerto acumulado e o número de questões.
- **Radar** (3+ funções) e **linhas por função/dia**.
- **"Desempenho ao longo do tempo"**: tabela por tentativa com data,
  questionário, **área** (da atividade especializada) e as funções da tentativa
  com o percentual de cada uma.
- **"Questões ainda não classificadas por função cognitiva"**: questões
  respondidas sem relação no Classificador, com questionário, data e acerto.
- **"Tentativas e questões"**: um `<details>` por tentativa com curso, data, área,
  nota, início/fim, a tabela de questões classificadas (questão, funções, acerto)
  e a lista das questões sem função daquela tentativa (com pontos).

Esta camada responde "o que cada prova mostrou"; a leitura por **conteúdo
curricular** não está aqui — ela vive no bloco de Questionários do Diagnóstico
discente.

---

## 7. Camada 3 — Condições contextuais

- Marcadores = **fatos observados** (legendas marcadas no diário para o
  estudante) e **metodologias didáticas** usadas na aula.
- O pareamento tentativa ↔ diário é **por data**: conta o diário do **próprio dia**
  ou do **dia anterior** (`cognitivo::JANELA_DIAS = 1`). A tentativa não guarda o
  evento, então a data é o único elo.
- A tabela mostra tipo (Fato observado / Metodologia), marcador, número de
  ocasiões e as datas.
- **Regra de ouro:** ocasião **sem** diário não é "sem condição", é **sem
  registro** — ela fica fora das comparações das camadas 4 e 5. O cartão informa
  `ocasioescomcontexto` de `ocasioes`.
- A comparação estatística com/sem marcador não é feita aqui: fica na camada 4
  (resíduo) e no **Painel cognitivo integrado**.

---

## 8. Camada 4 — Covariáveis contextuais no resíduo

É a leitura que separa **dificuldade da função** de **efeito momentâneo da aula**,
sem recalibrar nada (o modelo continua Rasch).

- Para cada **marcador × função** compara-se o resíduo médio **com** e **sem** o
  marcador, usando só ocasiões **com diário**.
- `Δ = resíduo sem − resíduo com` (p.p.): Δ **positivo** = o resíduo é **pior**
  (mais negativo) nas ocasiões com o marcador.
- `N com` / `N sem` = respostas item-ocasião de cada lado.
- `erropadrao` = EP da **diferença** (soma a variância dos dois lados, já
  corrigida pela incerteza de θ); `banda` = ±1,96·EP.
- `valido` exige **`MIN_RESPOSTAS_LADO = 24`** respostas **em cada lado**;
  `significativo` exige a diferença **fora da banda** de 95%.
- A tabela mostra resíduo com, resíduo sem, Δ, N com, N sem, EP, banda e a leitura
  ("amostra insuficiente" / "fora da banda" / "dentro do ruído").

Por que 24: com 8 por lado, no pior caso (p = 0,5 nas duas pontas) a banda passava
de 49 p.p. e qualquer diferença nominal virava "achado". Com 24 ela fica em ~28
p.p. no mesmo pior caso e estreita conforme o acerto se afasta de 0,5. O custo é
explícito: funções mobilizadas por poucos itens por aula demoram muitas aulas para
chegar ao mínimo, e até lá a comparação aparece como sem dados.

---

## 9. Modelo de estado-traço (τ × estado)

**Pergunta que responde:** quanto do resultado é o nível **estável** da função e
quanto é a **condição daquela aula**?

```
Y = τ + γ·t + Σ β_m · z_m + ε
```

- `Y` = resíduo Rasch da função na ocasião (p.p.); `t` = posição da ocasião na
  linha do tempo em [−1, 1]; `z_m` = presença (0/1) do marcador *m*.
- **τ** = camada **estável** (o desenvolvimento que não é contaminado por um dia
  ruim); **γ** = crescimento por ocasião; **β_m** = deslocamento **momentâneo**
  da condição.
- Estimação por **mínimos quadrados ponderados por `1/EP²`**: ocasião com poucos
  itens (resíduo instável) puxa menos o traço.
- **Só entram ocasiões com diário**, resíduo e EP.
- Mínimos: **5 ocasiões** (`ESTADO_TRACO_MIN_OCASIOES`) para estimar; **8**
  (`ESTADO_TRACO_MIN_CRESCIMENTO`) para incluir γ. Abaixo disso, `valido = false`
  e a tela mostra a pendência de amostra em vez de um número instável.
- **Ridge dos marcadores** por validação cruzada **agrupada por ocasião** (5
  dobras, erro quadrático ponderado); o fator multiplica o traço médio da
  diagonal, então o mesmo número significa a mesma coisa em funções com EP
  diferente. `noborda` avisa quando o ridge caiu na ponta da grade.
- Marcadores só entram quando a **composição varia** entre as ocasiões; com o
  mesmo conjunto em todas, o efeito fica confundido com o nível do aluno.
- Saída: τ ± EP/banda, γ ± banda (p.p./ocasião), R², ocasiões, ridge e a tabela de
  β por marcador com a leitura "fora da banda" / "dentro do ruído".

A tela explica a leitura: **β negativo** = a função rende menos do que o próprio
traço prevê naquela condição; positivo = a condição ajuda. **τ não é recalculado
por marcador** — ele já é a leitura sem o efeito do dia, por isso um erro num dia
de sonolência não vira conclusão sobre a função.

---

## 10. Modelo com o contexto dentro (β em logits)

Enquanto a camada 4 compara resíduos, aqui o contexto entra **dentro** do modelo,
resposta a resposta:

```
logito P = τ + γ·t + Σ β_m · z_m − b_i
```

- O **b do item entra como offset** (não é estimado de novo); τ, γ e β são
  estimados por **regressão logística (Newton–Raphson/IRLS)**.
- A **pena (ridge) entra no gradiente e na informação** — senão o laço converge
  para o MLE comum e o ridge só desacelera.
- Ridge escolhido por **validação cruzada agrupada por ocasião** (5 dobras,
  critério **log-loss** das respostas seguradas); com menos de 10 ocasiões a
  validação é recusada e vale o padrão 0,5.
- **`identificavel`**: exige que a composição de marcadores **varie** entre as
  ocasiões e que cada ocasião tenha pelo menos `MIN_ITENS_THETA = 5` itens
  calibrados. Sem isso a tela mostra o aviso em vez do número — o efeito ficaria
  confundido com o nível do aluno.
- β em **logits**; `efeitopp` = o mesmo efeito em pontos percentuais na altura da
  habilidade do aluno. EP pela **inversa da informação final** (com o ridge);
  banda de 95%; `ciclos`, `convergiu`, `respostas` no ajuste.
- O "θ ajustado" da ocasião é `τ + γ·t` (camada estável, **sem** a condição da
  aula); o `efeito` é `Σβ`.

Um θ livre por tentativa absorveria o deslocamento do marcador (β só é
identificável com as ocasiões ligadas pela mesma pessoa) — por isso a ligação é τ
+ tendência γ.

---

## 11. Como a TRI está integrada

### 11.1 O que o relatório usa

| Peça | Uso no relatório |
|---|---|
| `tri::MODELO = 'rasch'` (1PL) | Base de `P(θ,b)` na série, no resíduo, no drill-down e nos dois modelos |
| `tri::CORTE = 0,5` | Dicotomização da questão (fração da nota ≥ 0,5 = acerto) |
| `tri::parametros($quizid)` | *b* por questão; o **do questionário tem prioridade** sobre o do conjunto global (`parametros(0)`) |
| `tri::estimar_theta()` | θ de cada tentativa, com os *b* fixos; devolve também o EP (que entra no EP do resíduo) |
| `tri::prob(θ, b)` | Probabilidade esperada de acerto item a item |
| `_tri_item` | Única tabela lida; `itenscalibrados` = quantos itens do recorte têm *b* |

A **leitura** do relatório é derivada na hora, a partir dos *b* já calibrados: o
relatório não usa `_tri_pessoa` e não grava θ ao abrir. A **calibração** é uma
ação explícita do cartão **Calibração dos itens (TRI)** (§11.3), que regrava os
*b* e a série de θ por tentativa em `_tri_medida`.

### 11.2 Como os *b* foram produzidos

`tri::calibrar()` faz **Rasch por estimação conjunta alternada (JMLE)**, com *b*
centrado em zero a cada ciclo (máx. 100 iterações, tolerância 1e-4), sobre a
matriz pessoa × item da **tentativa mais recente por estudante e questionário**.
Saem da calibração o item com menos de 10 respostas válidas, o item com 100%
de acerto/erro e o respondente que acertou/errou tudo. `tri::salvar()` grava item e
pessoa; `tri::persistir_medidas()` grava o θ de cada tentativa em `_tri_medida`.

### 11.3 Calibração na própria tela

O cartão **Calibração dos itens (TRI)** fica **logo abaixo do cartão de
filtros**, na primeira camada, e só aparece com `podeGerir` (`manage`) — quem só
lê o relatório não vê a ação de gravação. Ele existe porque o ajuste Rasch deste
relatório consome os *b* calibrados: sem uma entrada de calibração, a leitura
ajustada dependeria de chamar a API à mão.

- **Cabeçalho do cartão**: quantos itens têm *b* calibrado, quantas tentativas do
  recorte entram ajustadas e o modelo (`rasch`).
- **Conjunto da calibração**: `0` = **conjunto global** (todos os questionários)
  ou um questionário da lista de `tri_questionarios` — que só traz questionários
  vinculados a alguma **avaliação do currículo** (`_curriculo_avaliacao.quizids`).
  Cada opção mostra curso e número de tentativas.
- **Prévia da matriz** (`tri_matriz`): leitura, devolve só as contagens
  — estudantes, itens e respostas que entrariam na calibração.
- **Calibrar** (`tri_calibrar`, `manage`): abre o `DialogoConfirmacao` (§8/§9) e,
  confirmado, roda JMLE, grava item e pessoa, **persiste o θ de cada tentativa
  concluída** do conjunto (`tri::persistir_medidas()`), audita a entidade `tri` e
  recarrega o relatório. O resumo na tela traz itens e habilidades gravados, θ
  gravado em quantas tentativas, ciclos e se convergiu.
- **Erros e avisos** ficam no próprio cartão: `Alerta` de sucesso (verde) para o
  resultado e de erro para a recusa (amostra insuficiente, modelo inválido,
  sessão).

### 11.4 Efeito prático quando não há calibração

- `itenscalibrados = 0` → **todo** o relatório cai no acerto bruto: a série perde
  o ajuste, `ajustado`/`erropadrao` ficam nulos, a camada 4 e o estado-traço não
  têm resíduo, e o modelo da camada 5 fica sem offset. O cartão de calibração e o
  aviso da camada 1 apontam para isso.
- **`_tri_medida` vazia** (nunca calibrado naquele âmbito): o **Painel cognitivo**
  ainda estima θ na leitura para a tentativa com pelo menos 5 itens calibrados e
  usa o bruto quando não há *b*; o que ele não tem é a série gravada da
  calibração. Calibrar pela tela preenche as duas leituras de uma vez.
- Calibrar **substitui** os *b* do âmbito escolhido (`questionid + quizid +
  modelo` são únicos) e regrava as medidas por `attemptid`; não apaga o que é de
  outro questionário. Uma nova calibração muda o ajuste de **todas** as leituras
  que dependem daquele *b*, inclusive as já vistas — o número não é congelado.

---

## 12. Drill-down de evidências

**Abre por:** botão **Evidências** da linha da função, ou **clique num ponto** do
gráfico histórico (já filtrado naquela tentativa). A leitura é `neuro_evidencias`
(`userid` + `funcaoid`) e **nada é gravado**.

- Traz **todas as respostas aos itens que mobilizam a função** nas tentativas do
  estudante e, também, os itens **das mesmas tentativas** que não são da função
  (`nafuncao = false`), para abrir a tentativa completa.
- Cada linha: tentativa, data, questionário, questão, funções do item
  (`codigo` = sigla quando existe), acerto (%), dicotômico, nota máxima,
  **θ** da tentativa, **dificuldade (b)**, esperado, **resíduo** (p.p.),
  marcadores da ocasião, `temcontexto`, `semmarcador` (diário no dia/dia anterior
  **e** nenhum marcador — o núcleo da persistência) e o **diário do dia**
  (título, fatos, metodologias, observação).
- **Filtro inicial: "só ocasiões sem fatores desfavoráveis"** (`semmarcador`) —
  é o que separa dificuldade da função de condição da aula.
- **Chips**: todas, só sem marcador, só erros, só acertos, só itens desta função,
  cada marcador existente, e limpar tentativa.
- Contadores dinâmicos do filtro: respostas, erros, acertos, ocasiões, ocasiões
  "limpas" com erro, e os **itens mais recorrentes no erro**.
- **Questão sob demanda:** clicar no nome do item chama `neuro_item` e carrega
  enunciado e alternativas com gabarito e peso (`classificador::questao()`) —
  a lista não traz o texto de todas as questões de uma vez.

---

## 13. Pareceres

Há **dois registros distintos**, que convivem:

### 13.1 Parecer do relatório (texto livre) — `_neuro_parecer`

- Formulário com **Parecer** (textarea) e **Data do parecer**; autor = usuário da
  sessão; gravação `neuro_parecer_salvar` (`manage`) e uma linha de auditoria na
  entidade `neuro_parecer`.
- Lista do mais recente para o mais antigo, com autor, data e texto.
- `neuro::pareceres()` devolve os pareceres do estudante; não substitui o parecer
  cognitivo e não é diagnóstico.

### 13.2 Parecer cognitivo orientado por evidência — `_cognitivo_parecer`

- **Escopo:** uma função cognitiva ou a **visão geral** do estudante
  (`funcaoid = 0`).
- O sistema fornece **tipo de indício** (`persistente`, `situacional`, `sem-dados`,
  `sem-indicio`) e o **snapshot dos números** que o professor viu (acerto, média
  geral do estudante, marcadores com N, EP e banda, tendência, τ do estado-traço,
  comparações contextuais, itens em destaque, modelo). A **interpretação é
  obrigatória e sempre do professor** — o serviço nunca a preenche.
- **Encaminhamentos** (opcional, editável): `investigar`, `monitorar`,
  `revisar_condicoes`, `manter`, `outro` (exige texto quando `outro`).
- **Status:** `rascunho` (acompanha o painel) e `publicado` (snapshot congelado);
  editar um publicado grava a versão anterior em `_cognitivo_parecer_rev`.
  **Publicar**, **Arquivar** (sai das listagens) e **Excluir** (apaga parecer e
  revisões) são ações separadas, todas com `manage` e auditadas na entidade
  `cognitivo_parecer`.
- A lista mostra o selo do tipo de indício, a função (ou "Visão geral"), o status,
  autor, data, a interpretação e os encaminhamentos.
- O parecer cognitivo **não** substitui o parecer do §13.1 e não propaga rótulo
  para boletim, parecer final ou alerta.

---

## 14. Permissões e API

| Ação | Capability | Observação |
|---|---|---|
| `neuro_usuarios`, `neuro_relatorio`, `neuro_evidencias`, `neuro_item` | `local/gestaoacademica:relatoriosdiscente` | Leitura; o guarda aceita `view`, designação em vigor ou a matriz de Autorizações |
| `neuro_parecer_salvar` | `local/gestaoacademica:manage` | Auditoria `neuro_parecer` |
| `cognitivo_parecer_evidencias`, `cognitivo_parecer_listar` | `relatoriosdiscente` | Leitura do snapshot |
| `cognitivo_parecer_salvar`, `_status`, `_excluir` | `manage` | Auditoria `cognitivo_parecer` |
| `tri_calibrar` | `manage` | Calibra e grava medidas; auditoria `tri` |
| `tri_questionarios`, `tri_matriz`, `tri_parametros`, `tri_medidas` | `view` | Leitura da calibração |

Na tela, `podeGerir` (manage) libera os formulários e os botões de parecer; sem
ele o relatório é somente leitura. Nada é gravado pela leitura — o relatório não
cria tabela, cache ou log.

---

## 15. Privacidade

- `_neuro_parecer` (estudante `userid`, autor `usermodified`) e `_cognitivo_parecer`
  / `_cognitivo_parecer_rev` entram em `TABELAS_COM_USERID` e
  `TABELAS_COM_USUARIO_MODIFICADOR`, com metadados, exportação
  (`privacy:export:neuro_pareceres`, `privacy:export:cognitivo_pareceres`) e
  exclusão por usuário/contexto.
- As **respostas dos questionários não são copiadas**: continuam apenas nas
  tabelas do Moodle. O relatório apenas lê.
- A trilha de auditoria guarda usuário, ação e ids — nunca o texto do parecer.

---

## 16. Limites e armadilhas de leitura

1. **Não é diagnóstico.** Tendência, resíduo, β e parecer são indícios com N, EP
   e banda; nada conclui sobre o estudante isoladamente.
2. **Sem diário ≠ sem condição.** Ocasião sem diário fica fora das comparações;
   o relatório diz "sem registro", nunca "sem o marcador".
3. **Banda de 95% manda.** Diferença dentro da banda é ruído; o indício contextual
   exige Δ acima do limiar **e** fora da banda.
4. **N mínimo de 24 por lado** na comparação contextual — abaixo disso a linha
   aparece como "amostra insuficiente", mesmo com Δ grande.
5. **Funções se sobrepõem.** A mesma questão pode mobilizar até quatro funções;
   os percentuais não somam 100% e um item contribui para todas as suas funções.
6. **Percentual ≠ resíduo.** O percentual usa a nota fracionária; o resíduo usa a
   dicotomia em 0,5. Uma questão parcialmente certa pesa no percentual e conta
   como erro (ou acerto) no resíduo.
7. **Tendência com 3 pontos é frágil.** `valido` é o mínimo estatístico, não uma
   garantia; o EP do resíduo (linha tracejada) é o que diz se dois pontos estão
   de fato separados.
8. **O ajuste depende da calibração.** Sem *b* em `_tri_item`, tudo cai no bruto e
   as camadas 4–5 e o estado-traço ficam sem número.
9. **O curso importa para o *b*.** O *b* do questionário tem prioridade sobre o
   global; recortar por curso/questionário muda o conjunto de itens calibrados.
10. **A área vem das Atividades especializadas**, não do nome do questionário.
11. **Só estudantes em turma aparecem no seletor** (e com tentativa finalizada);
    fora da turma, o estudante não é listado.
12. **Questões não classificadas ficam fora** dos percentuais e do contexto — a
    correção é classificar no Classificador (Gestão › Itens avaliativos).

---

## 17. O que conferir no navegador

A verificação de interface é manual (não há teste automatizado de tela):

- abrir a seção pela sidebar e conferir os filtros (curso/questionário) mudando o
  recorte das cinco camadas;
- com `manage`, conferir o cartão **Calibração dos itens (TRI)**: trocar o
  conjunto, rodar **Prévia da matriz**, calibrar pelo `DialogoConfirmacao` e ver
  o resumo (itens, habilidades, medidas, ciclos, convergência) e o relatório
  recarregado com os *b* novos; com `view` sem `manage`, o cartão não aparece;
- alternar **Ajustado pela dificuldade** / **Acerto bruto** e verificar a linha
  tracejada do EP e o tooltip;
- clicar num ponto da série e no botão **Evidências** (filtro inicial "só sem
  fatores desfavoráveis", chips, contadores e abertura do item sob demanda);
- conferir as tabelas de estado-traço e do modelo (τ, γ, β, EP, banda, leitura) e
  a mensagem de amostra curta quando não há ocasiões suficientes;
- salvar/editar/publicar/arquivar/excluir parecer cognitivo com `manage` e
  confirmar o reflexo na lista e na trilha de auditoria;
- com `view` sem `manage`, confirmar que o relatório abre em leitura e sem os
  formulários de parecer;
- abrir pelo card de indício do Painel cognitivo e confirmar que a seção monta no
  estudante/função certos e que reabrir pela sidebar não repete o drill-down.
