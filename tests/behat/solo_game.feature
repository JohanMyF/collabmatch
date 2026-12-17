@mod @mod_collabmatch @javascript
Feature: Play a single-player Collaborative Match game
  As a learner
  I want to match each animal to a group
  So that I can check my score after the last turn

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                 |
      | student1 | Peter     | Learner  | student1@example.com  |
    And the following "courses" exist:
      | fullname       | shortname |
      | Animal science | C1        |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |
    And the following "activities" exist:
      | activity    | name          | course | idnumber | timerenabled |
      | collabmatch | Animal groups | C1     | cm1      | 0            |
    And I am on the "C1" "Course" page logged in as "student1"
    And I follow "Animal groups"

  Scenario Outline: Complete a solo round with <score> correct answers
    When I press "Start single-player game"
    And I should see "1. Choose a question"
    And I set the field "collabmatch-item-select" to "Owl"
    And I set the field "collabmatch-zone-select" to "<answer>"
    And I press "Submit move"
    And I should see "Owl -> <answer>"
    And I should see "<feedback>" in the ".collabmatch-move-result" "css_element"
    And I set the field "collabmatch-item-select" to "Otter"
    And I set the field "collabmatch-zone-select" to "Mammal"
    And I press "Submit move"
    Then I should see "Game Over! Your last score was <score> out of 2 correct."
    And I should not see "1. Choose a question"

    Examples:
      | answer | score | feedback  |
      | Bird   | 2     | Correct   |
      | Mammal | 1     | Incorrect |
