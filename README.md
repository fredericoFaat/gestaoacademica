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

- `index.php`: página principal com a grade de cartões das seções.
- `caixas.php`, `gestao.php`, `relatorio.php`: páginas das seções.
- `ajax/api.php`: ponto único das ações assíncronas.
- `classes/`: serviços (regras de negócio), helpers de página/menu e privacidade.
- `frontend/`: aplicação Svelte 5 + Tailwind/daisyUI, compilada em `amd/build/`.
- `db/`: capabilities, schema e passos de upgrade.
- `lang/`: strings em `pt_br` e `en`.
