@auth @auth_integracao
Feature: Configure publication and pairing of an institutional partner
  The administrator sees the state of each direction as text, uses labelled forms and gets feedback after each action.

  Background:
    Given the following "cohorts" exist:
      | name            | idnumber |
      | Eligible people | ELIG     |
    And I log in as "admin"
    And I visit "/auth/integracao/partners.php"
    And I press "Add partner platform"
    And I set the following fields to these values:
      | Platform name                            | Partner B                   |
      | Moodle base URL                          | https://moodle.example.test |
      | This Moodle is the destination           | 1                           |
      | This Moodle is the source                | 1                           |
    And I press "Save changes"

  Scenario: Each role of this Moodle has its own tab with labelled controls and text state
    Then I should see "Publish fields and eligible cohorts"
    And I should not see "Consult origin catalogue and equivalences"
    And the "Eligible cohorts" select box should contain "Eligible people"
    And "Save publication" "button" should exist
    And "Generate invitation code" "button" should exist
    When I follow "As destination"
    Then I should see "Consult origin catalogue and equivalences"
    And I should not see "Publish fields and eligible cohorts"
    And I should see "Awaiting pairing"
    And "Generate pairing request" "button" should exist

  @javascript
  Scenario: Saving the publication confirms the change
    When I set the field "Eligible cohorts" to "Eligible people"
    And I press "Save publication"
    Then I should see "Partnership configuration saved."

  Scenario: An invalid request code is rejected with a clear message
    When I set the field "Pairing request code" to "not-a-valid-code"
    And I press "Generate invitation code"
    Then I should see "The pairing request code is incomplete or invalid"
