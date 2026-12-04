@auth @auth_integracao
Feature: Manage partner Moodle platforms and unidirectional pairing
  An administrator can configure each direction independently, generate PKCE requests and delete unused partners.

  Background:
    Given I log in as "admin"
    And I visit "/auth/integracao/partners.php"

  Scenario: Open partner settings from Manage authentication
    When I navigate to "Plugins > Authentication > Manage authentication" in site administration
    And I click on "Settings" "link" in the "Partner platforms" "table_row"
    Then "Add partner platform" "button" should exist

  Scenario: Create a partner, generate a PKCE pairing request and change directions independently
    When I press "Add partner platform"
    And I set the following fields to these values:
      | Platform name                      | Partner A                   |
      | Moodle base URL                    | https://moodle.example.test |
      | This Moodle is the destination     | 1                           |
    And I press "Save changes"
    Then I should see "Platform saved."
    And I should see "Consult origin catalogue and equivalences"
    When I press "Generate pairing request"
    Then "#generated-request-code" "css_element" should exist
    And "#institutional-invitation" "css_element" should exist
    When I follow "Partner settings"
    Then the following fields match these values:
      | This Moodle is the destination           | 1 |
      | This Moodle is the source                | 0 |
    When I set the following fields to these values:
      | Platform name                            | Partner A updated |
      | This Moodle is the destination           | 0                 |
      | This Moodle is the source                | 1                 |
    And I press "Save changes"
    Then I should see "Partner A updated"
    When I follow "Delete"
    And "#notice form[method=post] input[name=confirm]" "css_element" should exist
    And "#notice form[method=post] input[name=sesskey]" "css_element" should exist
    And I press "Continue"
    Then I should see "Partner platform deleted."
    And I should not see "Partner A updated"

  Scenario: Reject a duplicate Moodle URL with a trailing slash
    When I press "Add partner platform"
    And I set the following fields to these values:
      | Platform name   | Partner A                   |
      | Moodle base URL | https://moodle.example.test |
    And I press "Save changes"
    And I press "Add partner platform"
    And I set the following fields to these values:
      | Platform name   | Duplicate                    |
      | Moodle base URL | https://moodle.example.test/ |
    And I press "Save changes"
    Then I should see "A partner with this Moodle URL already exists."

  Scenario: Test an unpaired partner without collecting user credentials
    When I press "Add partner platform"
    And I set the following fields to these values:
      | Platform name                 | Diagnostic partner           |
      | Moodle base URL               | https://moodle.example.test  |
      | This Moodle is the destination | 1                            |
    And I press "Save changes"
    And I follow "Test connection"
    And "input[type=password]" "css_element" should not exist
    And I press "id_submitbutton"
    Then "#auth-integracao-diagnostic" "css_element" should exist
    And I should see "partnernotpaired"
