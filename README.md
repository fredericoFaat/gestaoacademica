# Gestão acadêmica (`local_gestaoacademica`)

Plugin do Moodle 4.5+ para a gestão acadêmica: Caixas, Gestão de serviços,
gestão curricular, Relatório (Dashboard, relatórios de modalidade, relatórios
por estudante, explorador de formação, histórico acadêmico discente e TRI),
além das telas de Análise e de Arquivo embutidas no Relatório e na Caixa.

## Autoria

- **Autor:** Frederico Augusto Almeida Tavares
- **E-mail:** fred.faat@gmail.com

## Licença

GNU GPL v3 ou superior — http://www.gnu.org/copyleft/gpl.html

## Requisitos

- Moodle 4.5 ou superior (`$plugin->requires = 2024100700`).
- Banco de dados suportado pelo Moodle (MySQL/MariaDB ou PostgreSQL).

## Estrutura

- `caixas.php`, `gestao.php`, `relatorio.php`: as três páginas de seção, com o
  menu horizontal de seções (`page::section_menu()`) entre o cabeçalho e o app.
  Não existe página principal (`index.php` removido): o item **Gestão acadêmica**
  do menu do Moodle leva direto para a Caixa.
- `ajax/api.php`: ponto único das ações assíncronas.
- `classes/`: serviços (regras de negócio), helpers de página/menu e privacidade.
- `frontend/`: aplicação Svelte 5 + Tailwind/daisyUI, compilada em `amd/build/`.
- `db/`: capabilities, schema e passos de upgrade.
- `lang/`: strings em `pt_br` e `en`.

## Qualidade e release

O workflow [`.github/workflows/quality.yml`](.github/workflows/quality.yml)
verifica frontend, sintaxe PHP, PHPUnit e Behat em Moodle 4.5 e 5.3, usando
MariaDB e PostgreSQL. O job de cobertura publica um relatório Clover como
artefato. Antes de publicar, siga [`RELEASE.md`](RELEASE.md): a pipeline não
substitui o ensaio de upgrade e restauração em clone representativo. A maturidade
declarada em `version.php` só deve avançar após os critérios de release serem
atendidos.
