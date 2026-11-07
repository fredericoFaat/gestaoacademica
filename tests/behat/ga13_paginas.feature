@local_gestaoacademica
Feature: Páginas principais do plugin
  Como administrador do site
  Quero abrir as seções do plugin
  Para confirmar que a navegação básica continua funcionando após a divisão da API

  Scenario: Abrir a Caixa
    Given I am logged in as admin
    When I visit "/local/gestaoacademica/caixas.php"
    Then I should see "Caixas"

  Scenario: Abrir a Gestão
    Given I am logged in as admin
    When I visit "/local/gestaoacademica/gestao.php"
    Then I should see "Gestão"

  Scenario: Abrir o Relatório
    Given I am logged in as admin
    When I visit "/local/gestaoacademica/relatorio.php"
    Then I should see "Relatórios"
