# Critérios de qualidade e liberação

Este roteiro distingue verificações automatizadas de ensaios que precisam de
uma instalação Moodle representativa. Não altere a maturidade do plugin apenas
porque os arquivos de teste existem ou porque a pipeline foi configurada.

## Verificações automáticas

O workflow `.github/workflows/quality.yml` executa em push, pull request e
execução manual:

- `npm ci`, verificação de tipos Svelte/TypeScript, build dos três bundles e
  comparação dos bundles compilados com `amd/build` versionado;
- sintaxe PHP;
- validação Moodle, savepoints de upgrade, PHPUnit com avisos tratados como
  falhas e Behat;
- Moodle 4.5 (mínimo declarado) e Moodle 5.3 (linha estável atual ao criar este
  roteiro), com MariaDB e PostgreSQL.

Uma liberação não está validada até que todos os jobs obrigatórios estejam
verdes no commit candidato. Falha ou job ignorado precisa de correção ou de uma
exceção registrada com responsável e prazo.

## Ensaio obrigatório de upgrade

Antes de cada liberação que contenha alteração em `db/upgrade/`:

1. Escolha uma cópia recente e representativa da instalação mais antiga ainda
   suportada, incluindo as versões anteriores do plugin, dados, anexos em
   `moodledata`, plugins e configurações relevantes.
2. Faça backup consistente do banco e de `moodledata`; registre o hash dos
   arquivos de backup, versões de Moodle/PHP/banco/plugin e horário do snapshot.
3. Restaure os backups em ambiente isolado, sem acesso de usuários nem integrações
   externas. Não ensaie sobre produção.
4. Registre, antes da atualização, contagens e identificadores dos dados tocados
   por cada passo de upgrade, relações entre entidades e resultados dos
   relatórios afetados. Guarde as consultas e saídas junto ao registro do ensaio.
5. Instale o commit candidato e execute `php admin/cli/upgrade.php --non-interactive`
   a partir da raiz do Moodle clonado. Preserve a saída completa do comando.
6. Compare contagens, identificadores, relações, arquivos e relatórios antes e
   depois. Execute PHPUnit, Behat e os fluxos funcionais ligados às tabelas
   migradas. Investigue qualquer diferença; totais iguais, isoladamente, não
   provam que os vínculos estão corretos.
7. Confirme que a restauração do snapshot funciona. Registre o resultado, tempos,
   responsável, commit e evidências. Se houver perda ou inconsistência, bloqueie
   a liberação e corrija o passo ou o plano de recuperação.

O ensaio precisa cobrir cada caminho de upgrade suportado, inclusive instalações
que passam por marcos históricos diferentes. Uma instalação limpa não substitui
esse ensaio.

## Critérios de maturidade

Mantenha `MATURITY_ALPHA` enquanto o escopo, as migrações e os fluxos ainda não
tiverem validação representativa. Considere `MATURITY_BETA` quando o escopo
estiver completo e os fluxos estiverem disponíveis para avaliação; `MATURITY_RC`
quando a versão candidata tiver passado pelas verificações e ensaios, restando
somente correções críticas; e `MATURITY_STABLE` somente quando houver evidência
de prontidão para produção, incluindo upgrade e restauração ensaiados, ausência
de bloqueadores conhecidos, documentação operacional e responsável pela
manutenção.

## Registro por release

Copie este bloco para cada candidato e preencha antes de publicar:

```text
Commit/tag:
Moodle/PHP/bancos cobertos pela CI:
Execução da CI (link ou ID):
Clone de upgrade (origem e versões):
Backup/restauração verificados por:
Contagens e vínculos comparados:
Fluxos Behat/manuais adicionais:
Diferenças encontradas e resolução:
Bloqueadores conhecidos:
Responsável e decisão de maturidade:
```
