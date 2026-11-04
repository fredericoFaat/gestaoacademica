# Painel cognitivo integrado

Documento de referência do painel por estudante do plugin `local_gestaoacademica`.
Descreve o que a tela mostra, de onde vem cada número, como o painel cruza as
três leituras que já existiam — **desenvolvimento cognitivo** (relatório de
neuroaprendizagem), **dificuldade dos itens** (TRI/Rasch) e **condições da aula**
(diários de instrução) — e quais são os limites de leitura.

> **Ressalva que vale para o painel inteiro:** ele entrega **indícios com
> contagem de respostas (N)**, não diagnóstico. Nenhum campo, selo ou texto
> emite rótulo de déficit ou transtorno. Toda diferença publicada leva
> erro-padrão (EP) e, nas comparações, a banda de 95%: o que cabe na banda é
> ruído amostral, não achado.

---

## 1. Onde o painel fica

- É uma **seção própria da página do Relatório detalhado** (`relatorio.php`),
  aberta pelo item **Painel cognitivo** da sidebar — entre **Diagnóstico
  discente** e **Explorador de formação**, no bloco dos relatórios por estudante
  (Histórico acadêmico discente → Histórico acadêmico docente → Diagnóstico
  discente → **Painel cognitivo** → Explorador de formação).
- Abre **no painel da página** (`naPagina`), sem drawer, sem URL própria e sem
  trocar de endereço. O componente é
  `frontend/src/relatorios/paineis/PainelCognitivo.svelte`, montado por
  `RelatoriosPainel.svelte` com `config` e o callback `aoInvestigar`.
- O painel **não tem tabela própria**: é composição de leitura sobre o
  classificador, as tentativas do Moodle, a TRI gravada e os diários de
  instrução. Nada é gravado nem auditado aqui.
- **Ponte com o relatório de neuroaprendizagem**: o botão **Evidências** (da
  linha da função e do card de indício) troca a seção para o **Relatório de
  neuroaprendizagem** já no estudante e na função escolhidos, com o drill-down
  de evidências aberto. O `RelatoriosPainel` guarda `evidenciaAlvo = { userid,
  funcaoid }`, e o relatório consome o alvo (`aoConsumirAlvo`) para que reabrir a
  seção pela sidebar não repita a abertura.

---

## 2. Fonte de informação

| O que o painel mostra | De onde vem |
|---|---|
| Estudantes do seletor | `cognitivo::usuarios()` → `historico_discente::usuarios()`: quem está em **subturma** (`_subturma.userids`), a mesma população do Histórico acadêmico discente e do Diagnóstico discente |
| Catálogo de funções cognitivas, inclusive as sem dado | `classificador::funcoes()` (`local_gestaoacademica_funcao_cognitiva`) |
| Questão → função cognitiva | `classificador::funcoes_por_questao()` sobre `local_gestaoacademica_classificador_relacao` (`tiporelacao = 'funcao'`) |
| Tentativas, questões, notas e tempo | `{quiz_attempts}` (`state = finished`) + `{question_attempts}` pela leitura única de `tentativas::lote()` / `tentativas::questoes()` |
| Dificuldade dos itens (*b*) e habilidade (θ) | `tri::parametros($quizid)` com reserva no conjunto global `tri::parametros(0)`; θ lido de `_tri_medida` (a série gravada na calibração) ou estimado na leitura por `tri::estimar_theta()` |
| Eventos da unidade, presenças e diários | `diagnostico::relatorio()` (o caminho subturma → turma → vínculo do curso → unidades) e a leitura de diários de `cognitivo::diarios_por_dia()` |
| Fatos observados e metodologias da aula | `_diario_aluno` (fatos por estudante, pela legenda marcada como fato observado) e `_diario.metodologiaids` (metodologias do diário) |

O pareamento tentativa ↔ aula usa o **dia do encerramento da tentativa** e os
`JANELA_DIAS` dias anteriores (`cognitivo::JANELA_DIAS = 1`, ou seja, o próprio
dia e o anterior). A tentativa não guarda o evento: o vínculo é temporal, pela
unidade didática do estudante. **Tentativa sem diário no dia (ou no anterior)
fica fora das duas pontas de qualquer comparação** — ausência de registro não é
ausência da condição.

---

## 3. Contrato do payload (`cognitivo_painel`)

A ação devolve `{ ok, painel }` com:

- `usuario` — `id`, `nome`, `username`;
- `resumo` — `tentativas`, `tentativascomcontexto`, `tentativassemcontexto`,
  `respostas`, `percentual`, `funcoes`, `funcoesmedidas`, `itens`,
  `itenscalibrados`, `indicios`, `janela`, `minrespostas`, `minfuncao`,
  `minocasioes`, `limiar`;
- `funcoes` — o **catálogo inteiro**, cada uma com `respostas`, `ocasioes`,
  `percentual`, `ultima`, `tendencia`, os baldes `semmarcador`/`commarcador`, o
  `indicio` (`persistente`/`situacional`/`sem-dados`/`sem-indicio`), a `serie`
  por tentativa, as `marcadores` (comparações) e os `residuos` (resíduo por
  marcador e o resíduo geral da função), além do `traco` do modelo
  estado-traço (ver §10);
- `itens` — cada questão respondida, com as funções que mobiliza, `b` e o acerto
  do estudante;
- `contexto` — `janela` e os `marcadores` agregados (com as comparações por
  função);
- `indicios` — a lista pronta para a tela (§9);
- `modelo` — o modelo com o contexto dentro (§8.3);
- `residuos` — cabeçalho do bloco (`janela`, `minrespostas`,
  `ocasioescomcontexto`).

O painel **não devolve as respostas cruas**: o que sai é agregado por função,
por ocasião e por marcador.

---

## 4. Seleção do estudante e estados da tela

- O seletor **Discente** carrega `cognitivo_usuarios` no `onMount`; escolher um
  estudante limpa o painel anterior e chama `cognitivo_painel`.
- Sem estudante escolhido, a tela mostra o convite para escolher (“Escolha o
  discente para ver as duas camadas…”); sem ninguém em subturma, um `Alerta`
  informa que não há painel a montar.
- Ao carregar o painel, a função do gráfico é a **primeira com série** (funções
  sem item respondido continuam na tabela, mas não abrem um gráfico vazio).
- **Exportar CSV** fica na barra do topo e só habilita com painel carregado.

---

## 5. Resumo (KPIs)

Quatro cartões, sempre sobre o estudante escolhido:

| Cartão | Valor | Nota |
|---|---|---|
| **Tentativas** | total de tentativas concluídas com item | “N com contexto registrado” |
| **Acerto ponderado** | percentual do estudante (ganhos ÷ soma das notas máximas) | “N respostas de item” |
| **Funções medidas** | `funcoesmedidas/funcoes` | funções do catálogo com ao menos um item respondido |
| **Itens calibrados** | `itenscalibrados/itens` | questões com `b` na TRI |

Abaixo dos KPIs há um `Alerta` (`tom="info"`) explicando a janela do diário:
**a comparação contextual só usa tentativa com diário no dia (ou no anterior)**;
tentativa sem registro fica fora dos dois lados.

---

## 6. Desenvolvimento cognitivo (o que persiste)

A primeira camada é a mesma leitura do relatório de neuroaprendizagem, agora
resumida por função.

### 6.1 Tabela de funções

Colunas: **Função** (sigla · nome), **Respostas**, **Acerto**, **Tendência**,
**Indício** e **Ações**.

- **Acerto**: acerto ponderado pela nota máxima dos itens da função, em todas as
  tentativas do estudante (`ganhos/maximo`). Sem denominador, `SEM_DATA`.
- **Tendência**: delta entre a primeira e a última tentativa com a função, com o
  número de pontos entre parênteses. O detalhe (inclinação por tentativa, mínimos
  de 3 pontos) é o de `cognitivo::tendencia()`, a mesma função usada pelo
  relatório de neuroaprendizagem — os dois não divergem.
- **Indício**: selo de `classificar()` — **Indício persistente** (`erro`),
  **Indício contextual** (`aviso`), **Sem dados** (`neutro`) ou **Sem indício**
  (`sucesso`).
- **Ações**: **Ver** seleciona a função no gráfico (desabilitado sem série) e
  **Evidências** abre o drill-down do relatório de neuroaprendizagem (só aparece
  com `aoInvestigar`, estudante escolhido e `respostas > 0`).

### 6.2 Gráfico da função escolhida

Um gráfico de linhas do **acerto da função por tentativa** (eixo esquerdo,
0–100%) e, no eixo direito (logits), o **θ ajustado pelo contexto** em linha
tracejada — só quando o modelo produziu θ para alguma ocasião.

Leitura dos marcadores, na nota abaixo do gráfico e no próprio desenho:

- ponto **cheio azul**: ocasião com contexto registrado e sem efeito negativo;
- ponto **vermelho**: ocasião com **efeito contextual negativo** (Σβ < 0) — a
  condição da aula deslocou o desempenho para baixo;
- ponto **vazado**: ocasião **sem diário** no dia (ou no anterior), logo sem
  contexto para comparar;
- tooltip: questionário, data, acerto, θ, θ ajustado, efeito contextual e o
  resíduo da função, com a lista de marcadores do dia.

A nota também informa a **inclinação estimada por tentativa** (com o aviso de
amostra curta quando `tendencia.valido` é falso).

### 6.3 Tabela por tentativa

Colunas: **Tentativa** (data e hora), **Questionário**, **Acerto**, **Itens**,
**θ**, **θ ajustado** (com o efeito em logits), **Resíduo da função** (com ±EP em
p.p.) e **Contexto da aula** (marcadores do dia; “Sem marcador registrado” quando
houve diário sem marcador; “Sem registro no dia” quando não houve diário).

A coluna **θ** é a habilidade da tentativa na TRI: lida de `_tri_medida` quando a
calibração já gravou aquela tentativa; senão estimada na leitura com os `b`
calibrados. A coluna **Resíduo da função** é o que o desempenho teve de
**acima ou abaixo do esperado para aquela habilidade**, em pontos percentuais —
é a medida que entra nas comparações e na classificação dos indícios.

---

## 7. Exigências dos itens (o que a questão cobra)

Tabela com **cada questão respondida** pelo estudante:

| Coluna | Conteúdo |
|---|---|
| Questão | nome da questão |
| Funções cognitivas | funções do classificador ligadas à questão (siglas, até 4) |
| Dificuldade (*b*) | `b` da TRI para o questionário da tentativa, com reserva no conjunto global; sem calibração, `SEM_DATA` |
| Acerto do discente | acerto do estudante naquela questão |
| Respostas na TRI | quantas respostas entraram na calibração daquele item |

Sem questão respondida com pontuação, o bloco mostra o estado vazio. As funções
listadas aqui são as mesmas que alimentam a agregação da camada 1 e o drill-down
de evidências; questão **sem função** no classificador aparece sem funções —
e, no relatório de neuroaprendizagem, entra no cartão de questões não
classificadas.

---

## 8. Condições contextuais (o que a aula mudou)

### 8.1 Marcadores

Os marcadores vêm **exclusivamente do diário de instrução** da ocasião:

- **fato observado**: a legenda marcada como fato observado no estudante
  (`_diario_aluno.fatolegendaids`, pela sigla/rótulo da legenda);
- **metodologia didática**: metodologia registrada no diário da aula
  (`_diario.metodologiaids` → `_metodologia_didatica`).

A tabela **Marcador / Origem / Ocasiões** lista os marcadores presentes nas
tentativas do estudante. Sem nenhum, o bloco explica que a origem dos fatos e da
metodologia é o diário de instrução.

### 8.2 Comparações: com × sem, EP e banda

Cada linha da tabela de comparações é **uma função × um marcador**, com:

- **Com**: acerto nas ocasiões em que o marcador apareceu (N);
- **Sem**: acerto nas **outras ocasiões com diário** em que ele não apareceu (N);
- **Diferença**: `sem − com`, em pontos percentuais — **positiva significa pior
  desempenho quando o marcador aparece**;
- **Erro-padrão**: EP da diferença entre duas proporções;
- **Banda (±)**: `1,96 × EP` (95%);
- **Leitura**: **Amostra insuficiente** (menos de
  `MIN_RESPOSTAS_LADO = 24` respostas de um dos lados), **Diferença acima do
  ruído** (`|delta| ≥ banda`) ou **Cabe no ruído**.

O lado “sem” só existe porque a ocasião **tem diário**: não é “sem condição”,
é “aula registrada em que aquele marcador não apareceu”.

### 8.3 θ ajustado pelo contexto (covariável no modelo)

O painel não recalibra a TRI. Ele mantém o Rasch e acrescenta, **por cima do
`b` como offset**, dois termos:

```
logito P(acerto) = τ + γ·t + Σ β_m·z_m − b_i
```

- `t` é a posição normalizada da ocasião na série do estudante (−1 a +1);
- `z_m` indica o marcador `m` presente naquela ocasião;
- `τ` é o nível do estudante, `γ` a tendência ao longo da série e `β_m` o
  deslocamento de cada marcador, em **logits**;
- o **ridge** incide só nos `β` e é escolhido por **validação cruzada agrupada
  por ocasião** (5 dobras, critério log-loss); com menos de 10 ocasiões a
  validação é recusada e vale o padrão. A pena entra no gradiente e na
  informação do ajuste (Newton–Raphson/IRLS), senão o laço converge para o MLE
  comum e o ridge só desacelera.

A tela mostra:

- **θ ajustado** da ocasião = `τ + γ·t`: o que o estudante rende naquela altura
  da série **sem** o efeito da condição da aula;
- **efeito** da ocasião = `Σβ` em logits, e `efeitopp` = `100 × (P(Σβ) − 0,5)` —
  o deslocamento em pontos percentuais na altura da habilidade do aluno, medido
  a partir do acerto esperado de 50%;
- a tabela **β / EP / banda 95% / efeito / ocasiões / leitura** por marcador
  (“fora da banda” ou “dentro do ruído”), obtida da diagonal da inversa da
  informação final.

**Quando o modelo não é exibido**: sem variação na composição dos marcadores
entre as ocasiões, `identificavel` é falso e a tela avisa que o efeito de cada
marcador fica confundido com o θ da tentativa (leia pelas comparações de acerto
e resíduo). Se o modelo não estimou θ de ocasião suficiente
(`ocasioescomtheta`), a tela também avisa — acerto total ou nulo não identifica
habilidade. Ridge na ponta da grade testada (`noborda`) recebe o alerta de que o
tamanho de β ainda não é estável: leia a direção, não o número.

> **Escala:** o θ ajustado é estimativa **do modelo**, em logits com o `b` como
> offset. Compare-o com ele mesmo ao longo do tempo; não o compare com o θ da
> TRI.

---

## 9. Indícios para investigar

### 9.1 Regra de classificação

O rótulo de cada função (`cognitivo::classificar()`) usa os mínimos no serviço,
não na tela:

| Constante | Valor | Papel |
|---|---|---|
| `MIN_RESPOSTAS_FUNCAO` | 5 | abaixo disso a função é “sem dados” |
| `MIN_RESPOSTAS_LADO` | 24 | piso de cada lado da comparação contextual |
| `MIN_OCASIOES` | 2 | ocasiões mínimas para o indício persistente |
| `LIMIAR` | 10,0 p.p. | diferença mínima para virar indício |
| `LIMITE_INDICIOS` | 12 | teto de indícios devolvidos |

- **`sem-dados`**: menos de 5 respostas na função.
- **`situacional`** (indício **contextual**): existe comparação **válida** com
  delta ≥ 10 p.p. **e** fora da banda de 95% (`significativo`). Delta grande mas
  dentro do ruído **não** é indício.
- **`persistente`**: não é situacional, tem ≥ 24 respostas, ≥ 2 ocasiões, e o
  acerto da função fica **≤ acerto geral do estudante − 10 p.p.** — e **nenhum**
  marcador explica a diferença.
- **`sem-indicio`**: o resto.

A referência do persistente é o **conjunto do estudante**, não o recorte “sem
nenhum marcador”: toda aula tem metodologia registrada, então esse recorte fica
vazio no uso real e a regra nunca dispararia (é o que as fixtures mostraram).
Por isso o cartão do indício persistente traz o **resíduo geral da função**
(acerto observado − esperado pelo Rasch, em p.p., com EP) em vez de um marcador.

### 9.2 Lista e cartões

A lista é **de investigação, não ranking**: persistentes primeiro (do menor
acerto para o maior), depois os contextuais (do maior delta para o menor), até 12.

Cada cartão traz:

- selo **Indício persistente** (`erro`) ou **Indício contextual** (`aviso`) com a
  função (sigla · nome);
- no contextual: “Com **marcador**: X% (N) · sem ele: Y% (N) — diferença de D,
  com erro-padrão de EP”; no persistente: acerto de X% nas N respostas contra a
  referência do conjunto do discente;
- o **efeito residual da mesma condição** (`residual`: delta em p.p., EP, banda
  e se está fora da banda) — o controle de item e θ que sustenta o indício;
- no persistente, também o **resíduo da função**;
- **Investigar evidências**, que leva ao drill-down do relatório de
  neuroaprendizagem já na função e no estudante.

Sem indícios, a tela mostra o estado vazio; os mínimos aplicados aparecem no
texto do bloco para o N de cada lado não virar número escondido.

---

## 10. Modelo de estado-traço por função (`traco`)

O `cognitivo::painel()` também devolve, por função, o ajuste de **estado-traço**
— a decomposição do resíduo em camada estável e deslocamento momentâneo:

```
resíduo (p.p.) = τ + γ·t + Σ β_m·z_m + ε
```

- ajuste por mínimos quadrados **ponderados**, peso `1/EP²` de cada ocasião (o
  EP do resíduo médio da função naquela tentativa);
- `τ` é a camada estável (desenvolvimento), `γ` o crescimento por ocasião — só
  estimado a partir de `ESTADO_TRACO_MIN_CRESCIMENTO = 8` ocasiões — e `β_m` o
  deslocamento momentâneo de cada condição;
- mínimo de `ESTADO_TRACO_MIN_OCASIOES = 5` ocasiões com resíduo **e** com
  diário; abaixo disso `valido = false` (a tela do relatório de
  neuroaprendizagem mostra a pendência de amostra);
- ridge dos marcadores por validação cruzada agrupada por ocasião (5 dobras,
  erro quadrático ponderado); `noborda` sinaliza ridge no teto da grade;
- saída: `tau`, `tau_ep`, `tau_banda`, `tendencia`, `tendencia_banda`, `r2`,
  `ridge`, `marcadores` (efeito, EP, banda, significativo, ocasiões) e
  `ajustado` por tentativa (`traco`, `estado`, `observado`).

**No painel cognitivo esse bloco não é desenhado**: o `traco` viaja no payload
porque o **parecer cognitivo orientado por evidência**
(`cognitivo_parecer::evidencias()`) reusa `cognitivo::painel()` e congela o
snapshot do que o professor viu. No relatório de neuroaprendizagem o mesmo
modelo aparece em cartão próprio.

---

## 11. Exportar CSV

O botão da barra do topo baixa `painel-cognitivo-<userid>.csv` com **uma linha
por função do catálogo** (inclusive as sem dado), colunas:

```
Função cognitiva;Sigla;Respostas;Ocasiões;Acerto (%);Tendência (p.p.);
Sem marcador (%);Sem marcador (N);Com marcador (%);Com marcador (N);Indício
```

- **Sem marcador / Com marcador** são os baldes de todas as respostas da função
  em ocasiões **com diário**, separadas por “nenhum marcador no dia” × “algum
  marcador no dia”.
- O CSV é gerado no cliente (`lib/csv.ts`) e não passa pela API: é **relatório**,
  não entidade de `csv::ENTIDADES`. As comparações por marcador e o modelo **não**
  entram no arquivo.

---

## 12. Permissões e API

| Ação | Capability (`ajax/api.php`) | Efeito |
|---|---|---|
| `cognitivo_usuarios` | `capabilities::RELATORIOS_DISCENTE` | lista os estudantes em subturma |
| `cognitivo_painel` | `capabilities::RELATORIOS_DISCENTE` | monta o painel do estudante |

`RELATORIOS_DISCENTE` é chave de guarda da API: libera com
`local/gestaoacademica:view` **ou** com **designação em vigor**
(`can_view_relatorios_discente()`). O painel é **somente leitura** — não há ação
de gravação, nem auditoria, nem entidade de trilha.

> **Ponto de atenção atual:** a matriz de **Autorizações** não tem chave para o
> Painel cognitivo e `autorizacoes::OPERACOES` não mapeia `cognitivo_*`. Na
> prática, o item da sidebar aparece para quem vê o Relatório e a leitura não é
> escondida pela matriz (diferente de `neuro_*`, mapeado em `rel_neuro`).

---

## 13. Privacidade

- O painel **não grava**: nada em `_cognitivo_*`, nada em `_tri_*`. Ler o painel
  não cria registro de acesso.
- Os dados pessoais que ele exibe já estão cobertos pelas tabelas de origem:
  `_tri_pessoa`/`_tri_medida` (θ por estudante), `_diario_aluno` (observação e
  fatos por estudante) e as respostas do Moodle (que **não** são copiadas para o
  plugin).
- O parecer vinculado ao painel (`_cognitivo_parecer`) tem tratamento de
  privacidade próprio, documentado no `neuroaprendizagem.md` §13.2.

---

## 14. Limites e armadilhas de leitura

1. **Indício não é diagnóstico.** Os rótulos `persistente`/`situacional` dizem
   “investigue”, não “tem” ou “não tem”.
2. **O N manda.** Comparação com um dos lados abaixo de 24 respostas é
   “amostra insuficiente”, mesmo que a diferença pareça grande; delta dentro da
   banda é ruído.
3. **Sem diário, sem comparação.** A tentativa sem registro no dia (ou no
   anterior) não entra em “com” nem em “sem” — e o ponto vazado do gráfico
   lembra disso.
4. **O lado “sem” é aula registrada sem aquele marcador**, não “aula sem
   condição alguma”.
5. **O θ ajustado não é o θ da TRI**: mesma escala de logits, papéis diferentes
   (modelo com offset `−b` × habilidade calibrada). Compare o θ ajustado com ele
   mesmo ao longo do tempo.
6. **Um item mobiliza mais de uma função**: as respostas entram em cada função
   relacionada, então os totais por função não somam o total de respostas.
7. **O painel não calibra.** `b` e θ vêm do que a TRI gravou; calibrar é ação do
   relatório de neuroaprendizagem (com `manage`). Sem calibração, as colunas de
   dificuldade e θ ficam em `SEM_DATA` e a classificação contextual perde a
   referência de resíduo — resta o acerto bruto.
8. **Função sem resposta continua na tabela** (catálogo inteiro), com “Sem
   dados”: a ausência é informação, não erro.
9. **O painel lista estudantes de subturma**, enquanto o relatório de
   neuroaprendizagem lista os de turma. Quem está só em turma não aparece aqui;
   ao abrir as evidências, o relatório acrescenta o estudante ao seletor dele.

---

## 15. O que conferir no navegador

Verificação de interface é pendência do usuário (o agente valida só código):

- [ ] Item **Painel cognitivo** na sidebar, entre Diagnóstico discente e
      Explorador, abrindo no painel da página sem trocar de endereço.
- [ ] Seletor de discente populado e troca de estudante limpando o painel
      anterior.
- [ ] KPIs coerentes com o resumo e o alerta da janela do diário visível.
- [ ] Tabela de desenvolvimento com o catálogo inteiro, selos corretos e **Ver**
      trocando o gráfico.
- [ ] Gráfico: ponto vermelho (efeito negativo), vazado (sem diário), linha
      tracejada do θ ajustado no eixo da direita e tooltip completo.
- [ ] Tabela por tentativa com θ, θ ajustado, resíduo ±EP e contexto da aula.
- [ ] Bloco de itens com `b`, funções e acerto; estado vazio quando não há item.
- [ ] Comparações com N dos dois lados, EP, banda e leitura; “amostra
      insuficiente” onde couber.
- [ ] Modelo contextual: alerta de não identificável / sem convergência / ridge
      na borda, e a tabela de β quando estável.
- [ ] Cartões de indício com o botão **Investigar evidências** levando ao
      drill-down do relatório de neuroaprendizagem na função certa.
- [ ] **Exportar CSV** baixando as 11 colunas por função.
- [ ] Teclado e foco: seletores, botões e o retorno da seção de neuro ao painel.
