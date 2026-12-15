@mod @mod_collabmatch @javascript
Feature: Minerva 127 - Configure Collaborative Match as an editing teacher
  As a teacher
  I want feedback on invalid settings before saving
  So that learners receive a playable activity

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email               |
      | minerva  | Professor | Minerva  | minerva@example.com |
      | peter    | Peter     | Learner  | peter@example.com   |
    And the following "courses" exist:
      | fullname       | shortname | numsections |
      | Animal science | C1        | 1           |
    And the following "course enrolments" exist:
      | user    | course | role           |
      | minerva | C1     | editingteacher |
      | peter   | C1     | student        |
    And I am on the "C1" "Course" page logged in as "minerva"
    And I turn editing mode on
    And I add a "Collaborative Match" to section "1" using the activity chooser
    And I set the field "id_name" to "Wildlife challenge"
    And I expand all fieldsets
    And I should see "Target zones"
    And I set the field "id_targetzones" to "Mammal"
    And I set the field "id_matchpairs" to "Zebra|Mammal"

  Scenario: Correct a missing separator and let Peter play the saved activity
    When I set the field "id_matchpairs" to "Zebra Mammal"
    And I press "Save and return to course"
    Then I should see "Each match pair must use exactly one pipe character"
    And I set the field "id_matchpairs" to "Zebra|Mammal"
    And I press "Save and return to course"
    And I should see "Wildlife challenge"
    And I log out
    And I am on the "C1" "Course" page logged in as "peter"
    And I follow "Wildlife challenge"
    And I press "Start single-player game"
    And I should see "1. Choose a question"
    And I set the field "collabmatch-item-select" to "Zebra"
    And I set the field "collabmatch-zone-select" to "Mammal"
    And I press "Submit move"
    And I should see "Game Over! Your last score was 1 out of 1 correct."

  Scenario: Reject a missing answer and missing learner instructions
    When I set the field "id_matchpairs" to "Zebra|"
    And I set the field "id_howitworkstext" to ""
    And I press "Save and return to course"
    Then I should see "Each match pair must contain both an item and a correct zone."
    And I should see "Please enter the How it works text."

  Scenario Outline: Reject an invalid timer and accept the neighbouring valid limit of <valid> seconds
    When I set the field "id_timeseconds" to "<invalid>"
    And I press "Save and return to course"
    Then I should see "<message>"
    And I set the field "id_timeseconds" to "<valid>"
    And I press "Save and return to course"
    And I follow "Wildlife challenge"
    And I should see "Start single-player game"

    Examples:
      | invalid | valid | message                                |
      | 4       | 5     | The timer must be at least 5 seconds.  |
      | 601     | 600   | The timer must not exceed 600 seconds. |
