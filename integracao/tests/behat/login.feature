@auth @auth_integracao
Feature: Access partner authentication from the Moodle login page
  The Partner platforms button only appears on the standard Moodle login page once a partner is paired and mapped.

  Scenario: An unpaired partner does not expose the Partner platforms login button
    Given the following config values are set as admin:
      | auth | integracao |
    And the following "custom profile fields" exist:
      | datatype | shortname | name | locked | visible | param2 |
      | text     | cpf       | CPF  | 0      | 1       | 14     |
    And I log in as "admin"
    And I visit "/auth/integracao/partners.php"
    When I press "Add partner platform"
    And I set the following fields to these values:
      | Platform name                 | Partner A                   |
      | Moodle base URL               | https://moodle.example.test |
      | This Moodle is the destination | 1                            |
    And I press "Save changes"
    Then I should see "Platform saved."
    When I log out
    And I visit "/login/index.php"
    Then "Partner platforms" "link" should not exist
