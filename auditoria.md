# Trilha de auditoria — chave do HMAC e validação periódica

Procedimento operacional da trilha `local_gestaoacademica_auditoria`
(implementação e regras de código na §10 do `AGENTS.md`). Três assuntos: como
configurar a chave que fecha o hash com HMAC, como conferir a cadeia de forma
recorrente (tarefa agendada e CLI) e o que fazer quando há quebra — inclusive o
teste controlado de adulteração.

## 1. O que a cadeia garante

Cada gravação do plugin entra na trilha com usuário, ação, registro, horário, o
payload em JSON canônico e um `hash` que encadeia a linha ao `hash` da anterior.
Alterar uma linha antiga quebra a cadeia a partir dela — é o que permite
perceber adulteração direta no banco, sem guardar cópia dos dados pessoais.

O campo `versao` diz como o hash daquela linha foi calculado:

| `versao` | Formato | Quando aparece |
|---|---|---|
| 1 | SHA-256 sem a `description` | linhas anteriores à coluna `versao` |
| 2 | SHA-256 com a `description` | site sem a chave configurada |
| 3 | HMAC-SHA-256 com a `description` | site com a chave configurada |

As linhas antigas **não** são recalculadas: refazer o hash apagaria a prova de
que a descrição ficava de fora da conta. A cadeia pode ser mista (1 → 2 → 3) e
continua válida — cada linha é conferida pelo próprio formato e o elo usa o hash
gravado.

## 2. Configurar a chave do HMAC

A chave fica no `config.php` do site, **fora do banco**: quem tem acesso ao SGBD
não consegue recalcular a cadeia. Sem ela a trilha continua funcionando, mas em
SHA-256 (versão 2), que qualquer um com acesso ao banco reproduz.

### 2.1 Gerar a chave

```bash
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

São 64 caracteres hexadecimais (256 bits). Não reaproveite senha de serviço,
chave de outra aplicação nem valor que apareça em log.

### 2.2 Gravar no `config.php`

Antes da última linha (`require_once(__DIR__ . '/lib/setup.php');`), junto das
demais configurações do site:

```php
// Trilha de auditoria do local_gestaoacademica: chave do HMAC-SHA-256, guardada
// fora do banco. O CLI local/gestaoacademica/cli/auditoria_validar.php confere a
// cadeia com ela.
$CFG->local_gestaoacademica_auditoria_secret = 'COLE_A_CHAVE_AQUI';
```

- **Faça backup do `config.php` antes** de editar (o arquivo não está no git).
- Depois de salvar, limpe o cache (`php admin/cli/purge_caches.php`) e abra
  qualquer tela do plugin para confirmar que o site sobe normalmente. Com
  `opcache.validate_timestamps=0` (comum em produção), o `config.php` fica em
  cache: recarregue o PHP-FPM para a chave valer.
- **Ambientes com mais de um servidor** (cluster, balanceador): a chave precisa
  ser **a mesma** em todos os nós; com chaves diferentes, as linhas gravadas em
  um nó aparecem como `hash` quebrado no outro.
- Guarde a chave no gerenciador de segredos / backup do site. O backup do banco
  **não** a contém: restaurar o banco sem a chave deixa as linhas da versão 3
  inconferíveis (aparecem como `semchave`).

### 2.3 Ativar depois de já haver histórico

É o caso normal: as linhas gravadas até aqui ficam na versão 1 ou 2 e as novas
nascem na 3. O validador confere cada uma pelo formato dela, então a ativação não
exige migração nem recálculo. A linha de base do “a partir de quando o HMAC vale”
é o primeiro `id` com `versao = 3`.

### 2.4 Não troque a chave sem necessidade

Trocar a chave torna **todas** as linhas da versão 3 inconferíveis (`hash` não
confere, não `semchave`), e não há como recuperá-las: o hash antigo dependia da
chave antiga. Se a troca for inevitável (vazamento), trate como incidente:
guarde a chave antiga em local restrito, registre a data da troca e valide a
cadeia **antes** da troca, para ter o atestado do trecho íntegro.

## 3. Validar a cadeia

### 3.1 Manualmente

```bash
php local/gestaoacademica/cli/auditoria_validar.php
```

Saída íntegra:

```
Registros na cadeia: 235
Cadeia íntegra: todos os hashes e elos conferem.
```

Saída com quebra (e código de saída **1**):

```
Cadeia QUEBRADA em 2 registro(s):
  #237 enquete_salvar / enquete (12, versão 3): hash não confere com o conteúdo gravado
  #238 enquete_excluir / enquete (12, versão 3): hash anterior não é o hash do registro precedente
```

Com `--json` o resultado sai em uma linha, para monitoração:

```json
{"ok":true,"total":235,"quebras":[],"truncado":false}
```

O CLI lê o `config.php`, então roda como o **mesmo usuário do servidor web**
(normalmente `www-data`) e de qualquer diretório.

### 3.2 Agendada

Rode na janela de baixa carga (a leitura percorre a tabela inteira em lotes de
500) e deixe o código de saída disparar o alerta:

```cron
# Todo dia às 03:20: registra o resultado e avisa quando a cadeia quebrar.
20 3 * * * www-data php /var/www/moodle/local/gestaoacademica/cli/auditoria_validar.php --json >> /var/log/moodle/auditoria.log 2>&1 || /usr/bin/php /var/www/moodle/local/gestaoacademica/cli/auditoria_validar.php >> /var/log/moodle/auditoria-quebra.log 2>&1
```

Em vez do segundo comando, aponte o `||` para o canal de alerta já usado pelo
site (e-mail do administrador, monitoração). O importante é que **código 1 não
passe em silêncio**.

Frequência sugerida: diária. Semanal serve para site pequeno; mensal não — o
objetivo é descobrir a adulteração perto do momento em que ela aconteceu, quando
ainda dá para cruzar com logs de acesso.

### 3.3 Pela tarefa agendada (padrão do plugin)

O plugin registra a tarefa `\local_gestaoacademica\task\auditoria_validar` em
`db/tasks.php`, habilitada, diária às **03:20**. Ela faz a mesma varredura do CLI
e, além de registrar o resultado, **falha** quando a cadeia quebra — a falha
aparece no painel de tarefas agendadas e o Moodle avisa o administrador. Não é
preciso cron do sistema.

- O resultado fica na configuração do plugin (`auditoria_validar`), lido pela
  **Gestão**: quem tem `manage` vê um alerta de erro acima dos atalhos com o
  número de quebras e a data da última validação. A página não varre a trilha.
- A execução padrão é diária; ajuste em *Administração do site → Servidor →
  Tarefas agendadas* se quiser outra janela (a varredura compete com o resto do
  site por uma leitura completa da tabela).
- Rodar na mão, sem esperar o horário:

```bash
php admin/tool/task/schedule_task.php --execute='\local_gestaoacademica\task\auditoria_validar'
```

- O CLI `cli/auditoria_validar.php` continua sendo a via de diagnóstico: imprime
  a lista completa das quebras (a tarefa e a Gestão mostram um resumo) e também
  grava o resultado para o aviso.

## 4. Como ler o resultado

| Motivo | Significado | O que fazer |
|---|---|---|
| `hash` | o conteúdo da linha não gera o hash gravado | adulteração da linha (ou troca da chave do HMAC) |
| `elo` | `hashanterior` não é o hash da linha anterior | linha apagada/inserida no meio, ou hash de linha anterior alterado |
| `versao` | valor de `versao` fora de 1–3 | linha gravada por versão desconhecida do plugin |
| `semchave` | linha da versão 3 sem a chave no `config.php` | configuração ausente/incompleta, não adulteração |

Um `elo` logo após uma exclusão de dados pessoais é **esperado**: a §16 do
`AGENTS.md` manda apagar a trilha do usuário na exclusão por privacidade, e isso
deixa o elo seguinte sem o registro anterior. Registre a data e o motivo no log
de incidentes para não confundir com adulteração mais tarde.

## 5. Quando a cadeia quebra

1. **Guarde a saída** (`--json` incluso) com data e hora — é a evidência.
2. **Não recalcule, não reescreva e não apague** linhas da trilha para “consertar”:
   isso destrói a prova e não devolve a integridade.
3. Localize os registros pelos `id` apontados e compare com os logs de acesso ao
   banco e ao servidor no intervalo entre a linha íntegra anterior e a quebra.
4. Verifique se houve exclusão por privacidade ou restauração de backup no
   período (as duas explicam quebras legítimas).
5. Abra incidente com a saída do validador e a linha do tempo; a partir daí a
   decisão é da gestão do site, não do plugin.

## 6. Teste controlado de adulteração

Para confirmar que o alerta e o relatório de quebras funcionam no ambiente,
adultere uma linha **e restaure em seguida**. Use uma instalação de teste: a
linha escolhida perde o hash até ser restaurada e, se algo interromper o
processo, a cadeia fica quebrada de verdade.

```bash
cd /var/www/moodle
php -r '
define("CLI_SCRIPT", true);
require("config.php");
use local_gestaoacademica\local\auditoria;
global $DB;
$ultima = reset($DB->get_records("local_gestaoacademica_auditoria", null, "id DESC", "id, dados, versao", 0, 1));
$original = (string) $ultima->dados;
$DB->set_field("local_gestaoacademica_auditoria", "dados", '{"teste":"adulterado"}', ["id" => $ultima->id]);
$quebrada = auditoria::validar();
auditoria::registrar_resultado($quebrada, "manual");
echo "adulterada: ok=", var_export($quebrada["ok"], true), " quebras=", count($quebrada["quebras"]), PHP_EOL;
foreach ($quebrada["quebras"] as $q) { echo "#", $q["id"], " ", $q["action"], " motivos=", implode(",", $q["motivos"]), PHP_EOL; }
$DB->set_field("local_gestaoacademica_auditoria", "dados", $original, ["id" => $ultima->id]);
$restaurada = auditoria::validar();
auditoria::registrar_resultado($restaurada, "manual");
echo "restaurada: ok=", var_export($restaurada["ok"], true), PHP_EOL;
'
```

Esperado: `adulterada: ok=false` com a linha apontada por `motivos=hash` (e
`elo` nas linhas seguintes, se houver), o aviso da Gestão passando a aparecer
para quem tem `manage`, e `restaurada: ok=true` no fim.

Adultere o campo **`dados`**: ele entra no hash nas três versões. A
`description` só vale a partir da versão 2 — numa linha da versão 1 (histórico
anterior à coluna `versao`) alterá-la não quebra nada, o que faz o teste passar
em falso. `dados` é o JSON do payload e não carrega dado pessoal novo; a linha
volta ao valor original no mesmo comando.

Depois do teste, valide de novo pelo CLI (`ok=true`) e confirme que o aviso
sumiu da Gestão. Se a instalação tiver a chave do HMAC configurada, o teste se
comporta igual — a adulteração é detectada no HMAC.

## 7. Checklist rápido

- [ ] Chave gerada com `random_bytes(32)` e gravada no `config.php`.
- [ ] Backup do `config.php` feito antes da edição e chave guardada no
      gerenciador de segredos.
- [ ] Mesma chave em todos os nós do site.
- [ ] `php local/gestaoacademica/cli/auditoria_validar.php` sai com 0.
- [ ] Tarefa agendada `auditoria_validar` habilitada (diária) ou cron do
      sistema com alerta no código de saída 1.
- [ ] Aviso de cadeia quebrada aparecendo na Gestão para quem tem `manage`.
- [ ] Teste controlado de adulteração executado e cadeia restaurada.
- [ ] Primeiro `id` com `versao = 3` anotado como início do HMAC.
