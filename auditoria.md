# Trilha de auditoria — HMAC obrigatório e checkpoint externo

Procedimento operacional da trilha `local_gestaoacademica_auditoria`
(implementação e regras de código na §10 do `AGENTS.md`). Este procedimento cobre
a chave HMAC obrigatória, o destino externo append-only, a validação recorrente e
a resposta a quebras.

## 1. O que a cadeia garante

Cada gravação do plugin entra na trilha com usuário, ação, registro, horário, o
payload em JSON canônico e um `hash` que encadeia a linha ao `hash` da anterior.
Alterar uma linha antiga quebra a cadeia a partir dela — é o que permite
perceber adulteração direta no banco, sem guardar cópia dos dados pessoais.

As ações da API são executadas dentro de uma transação delegada no roteador. A
resposta de sucesso confirma a operação e a linha de auditoria juntas; respostas
de erro revertem a transação. Serviços chamados fora da API precisam gravar a
auditoria por callback dentro da transação local. A tarefa externa publica cada
linha em um destino remoto a cada 15 minutos; isso limita a janela entre o commit
local e a âncora externa.

O campo `versao` diz como o hash daquela linha foi calculado:

| `versao` | Formato | Quando aparece |
|---|---|---|
| 1 | SHA-256 sem a `description` | linhas anteriores à coluna `versao` |
| 2 | SHA-256 com a `description` | linhas legadas gravadas sem chave |
| 3 | HMAC-SHA-256 com a `description`, sem autenticar `versao` | formato legado |
| 4 | HMAC-SHA-256 de envelope JSON canônico com `versao` e todos os campos | obrigatório para novas gravações |

As linhas antigas **não** são recalculadas: refazer o hash apagaria a prova de
que a descrição ficava de fora da conta. A cadeia pode ser mista (1 → 2 → 3 → 4)
e continua validável pelo formato de cada linha. A âncora externa detecta
alterações e truncamentos ocorridos depois da publicação do respectivo checkpoint.

## 2. Chave do HMAC

Não é preciso editar o `config.php`. A chave de 256 bits é gerada na primeira
gravação auditada de uma instalação sem histórico HMAC, gravada em
`config_plugins` (`plugin = local_gestaoacademica`, `name = auditoria_secret`) e
reutilizada nas execuções seguintes. Nunca é gerada uma chave nova em cima de um
histórico existente: sem a chave original as linhas HMAC deixam de ser
verificáveis, e a gravação é recusada em vez de produzir uma cadeia
inconsistentes.

Precedência da chave:

1. `$CFG->local_gestaoacademica_auditoria_secret` no `config.php`, quando o site
   já a configura;
2. `auditoria_secret` em `config_plugins`;
3. geração automática, somente se a tabela da trilha não tiver nenhuma linha
   `versao >= 3`.

A geração roda sob o lock `auditoria_secret`: duas requisições simultâneas não
criam chaves diferentes. Se a tabela já tem linha HMAC e nenhuma chave é
encontrada, `chave_checkpoint()` e as novas gravações falham com
`erro_auditoria_chave_ausente` em vez de gravar com outro segredo.

### 2.1 Reforço opcional: chave no `config.php`

A chave no banco é lida por quem tiver acesso ao SGBD ou a um backup do banco, o
que reduz o isolamento em relação a guardá-la fora dele. Para manter a chave
isolada do banco, gere-a e grave no `config.php` **antes** da primeira gravação
(o plugin passa a usá-la na frente da chave persistida):

```bash
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

São 64 caracteres hexadecimais (256 bits). Não reaproveite senha de serviço,
chave de outra aplicação nem valor que apareça em log. Antes da última linha
(`require_once(__DIR__ . '/lib/setup.php');`):

```php
// Trilha de auditoria do local_gestaoacademica: chave do HMAC-SHA-256. Opcional:
// sem ela, o plugin gera e guarda a chave em config_plugins.
$CFG->local_gestaoacademica_auditoria_secret = 'COLE_A_CHAVE_AQUI';
$CFG->local_gestaoacademica_auditoria_legado_ate_id = 0;
```

A chave precisa ter no mínimo 64 caracteres (256 bits quando gerada pelo comando
acima). O plugin também precisa de um destino HTTPS append-only e um token Bearer:

```php
$CFG->local_gestaoacademica_auditoria_endpoint = 'https://auditoria.exemplo.edu/gestaoacademica';
$CFG->local_gestaoacademica_auditoria_token = 'TOKEN_FORNECIDO_PELO_DESTINO';
```

- **Faça backup do `config.php` antes** de editar (o arquivo não está no git).
- Depois de salvar, limpe o cache (`php admin/cli/purge_caches.php`) e abra
  qualquer tela do plugin para confirmar que o site sobe normalmente. Com
  `opcache.validate_timestamps=0` (comum em produção), o `config.php` fica em
  cache: recarregue o PHP-FPM para a chave valer.
- **Ambientes com mais de um servidor** (cluster, balanceador): a chave precisa
  ser **a mesma** em todos os nós; com chaves diferentes, as linhas gravadas em
  um nó aparecem como `hash` quebrado no outro.
- Guarde chave e token no gerenciador de segredos / backup protegido do site. A
  chave do `config.php` não está no backup do banco; a chave de `config_plugins`
  está, e por isso o backup do banco precisa ser protegido. Sem a chave, linhas
  HMAC são inconferíveis e novas gravações auditadas são recusadas.
- Configure o mesmo segredo HMAC no destino remoto para validar os eventos e
  assinar as respostas do cursor. O token Bearer deve ser distinto e limitado a
  append/read do cursor.

### 2.3 Ativar depois de já haver histórico

As linhas antigas continuam nas versões 1–3; as novas nascem na versão 4. O
validador confere cada uma pelo formato próprio, sem recálculo nem migração. A
primeira publicação cria a âncora remota; a partir daí, adulteração ou remoção de
linhas já ancoradas causa divergência do cursor.

`auditoria_legado_ate_id` é o último ID permitido nos formatos antigos e fica
no `config.php`, fora do banco. Em uma instalação limpa ou nesta instalação de
desenvolvimento, mantenha `0`. Ao atualizar um site com histórico anterior,
valide-o e configure para o último ID legado antes de habilitar as novas
gravações; acima desse corte o validador exige versão 4 e rejeita downgrade.

### 2.4 Não troque a chave sem necessidade

Trocar a chave torna **todas** as linhas HMAC inconferíveis (`hash` não
confere, não `semchave`), e não há como recuperá-las: o hash antigo dependia da
chave antiga. Se a troca for inevitável (vazamento), trate como incidente:
guarde a chave antiga em local restrito, registre a data da troca e valide a
cadeia **antes** da troca, para ter o atestado do trecho íntegro.

### 2.5 Contrato do destino externo

O destino deve ser HTTPS, independente do banco Moodle e append-only/WORM. O
plugin consulta `GET {endpoint}/v1/head` e publica cada evento em
`POST {endpoint}/v1/events`. O serviço valida o Bearer token e o HMAC, rejeita
forks e alterações, e aceita repetição idempotente do mesmo evento.

O cursor remoto e a confirmação de cada POST usam:

```json
{"auditid":123,"hash":"<sha256-hex>","timecreated":1794000000,"signature":"<hmac-sha256-hex>"}
```

A assinatura cobre os outros três campos em JSON UTF-8, com chaves ordenadas
lexicograficamente, sem espaços e sem escapar Unicode ou `/`. Para uma cadeia
vazia, o destino retorna `auditid: 0`, `timecreated: 0` e 64 zeros em `hash`,
também assinados.

O evento POST contém `plugin`, `auditid`, `version`, `hashprevious`, `hash`,
`timecreated` e `signature`. A assinatura cobre os seis primeiros campos,
serializados pelas mesmas regras. O destino assina a resposta com a mesma chave
HMAC. O plugin confere o cursor remoto, a assinatura e os hashes antes de avançar.

A tarefa `\local_gestaoacademica\task\auditoria_publicar` roda a cada 15
minutos, confere o cursor remoto, valida os registros locais ainda não publicados
e publica até 100 eventos pendentes. A tarefa diária `auditoria_validar` percorre
a cadeia local completa. Sem endpoint
ou token, ou diante de divergência, a tarefa falha visivelmente e não avança o
cursor. A janela máxima normal entre o commit local e a âncora externa é de 15
minutos. Se a cadeia for reiniciada com destino já ativo, o cursor externo deve
ser reinicializado de forma autorizada e registrada; nunca o apague como rotina.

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
  #237 enquete_salvar / enquete (12, versão 4): hash não confere com o conteúdo gravado
  #238 enquete_excluir / enquete (12, versão 4): hash anterior não é o hash do registro precedente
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
preciso cron do sistema. A tarefa `auditoria_publicar` roda a cada 15 minutos e
mantém a âncora externa atualizada.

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

Para publicar ou conferir o cursor remoto manualmente:

```bash
php admin/tool/task/schedule_task.php --execute='\local_gestaoacademica\task\auditoria_publicar'
```

- O CLI `cli/auditoria_validar.php` continua sendo a via de diagnóstico: imprime
  a lista completa das quebras (a tarefa e a Gestão mostram um resumo) e também
  grava o resultado para o aviso.

## 4. Como ler o resultado

| Motivo | Significado | O que fazer |
|---|---|---|
| `hash` | o conteúdo da linha não gera o hash gravado | adulteração da linha (ou troca da chave do HMAC) |
| `elo` | `hashanterior` não é o hash da linha anterior | linha apagada/inserida no meio, ou hash de linha anterior alterado |
| `versao` | valor de `versao` fora de 1–4 | linha gravada por versão desconhecida do plugin |
| `semchave` | linha HMAC sem a chave no `config.php` | configuração ausente/incompleta, não adulteração |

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

Adultere o campo **`dados`**: ele entra no hash nas quatro versões. A
`description` só vale a partir da versão 2 — numa linha da versão 1 (histórico
anterior à coluna `versao`) alterá-la não quebra nada, o que faz o teste passar
em falso. `dados` é o JSON do payload e não carrega dado pessoal novo; a linha
volta ao valor original no mesmo comando.

Depois do teste, valide de novo pelo CLI (`ok=true`) e confirme que o aviso
sumiu da Gestão. O plugin exige a chave HMAC para gravar, então a adulteração é
detectada pelo HMAC nas linhas novas.

## 7. Checklist rápido

- [ ] Chave gerada com `random_bytes(32)` e gravada no `config.php`.
- [ ] Backup do `config.php` feito antes da edição e chave guardada no
      gerenciador de segredos.
- [ ] Mesma chave em todos os nós do site.
- [ ] `php local/gestaoacademica/cli/auditoria_validar.php` sai com 0.
- [ ] Endpoint HTTPS append-only configurado e token Bearer instalado.
- [ ] Tarefas `auditoria_validar` (diária) e `auditoria_publicar` (15 min)
      habilitadas; destino remoto confirma os checkpoints.
- [ ] Aviso de cadeia quebrada aparecendo na Gestão para quem tem `manage`.
- [ ] Teste controlado de adulteração executado e cadeia restaurada.
- [ ] Primeiro `id` com `versao = 4` anotado como início do HMAC vinculado à versão.
