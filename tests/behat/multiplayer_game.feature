@mod @mod_collabmatch @javascript
Feature: Play a shared Collaborative Match game
  As two enrolled learners
  We want to take turns matching animals to their groups
  So that each of us sees the correct result from our own perspective

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email             |
      | peter    | Peter     | Learner  | peter@example.com |
      | mary     | Mary      | Partner  | mary@example.com  |
    And the following "courses" exist:
      | fullname       | shortname |
      | Animal science | C1        |
    And the following "course enrolments" exist:
      | user  | course | role    |
      | peter | C1     | student |
      | mary  | C1     | student |
    And the following "activities" exist:
      | activity    | name          | course | idnumber | timerenabled |
      | collabmatch | Animal groups | C1     | cm1      | 0            |
    # Mary visits first so that she appears in the recent course access list.
    And I am on the "C1" "Course" page logged in as "mary"
    And I follow "Animal groups"
    And I log out
    And I am on the "C1" "Course" page logged in as "peter"
    And I follow "Animal groups"
    And I should see "Mary Partner"

  Scenario Outline: Peter invites Mary and they finish a game with <outcome>
    When I press "Invite"
    And I should see "Game progress"
    And I should not see "1. Choose a question"
    And I log out

    # Mary joins but Peter has the first turn.
    And I am on the "C1" "Course" page logged in as "mary"
    And I follow "Animal groups"
    And I should see "Pending invitations"
    And I should see "Peter Learner"
    And I press "Join game"
    And I should see "Waiting for the other learner to complete the next move."
    And I should not see "1. Choose a question"
    And I log out

    # Peter plays first and must then wait.
    And I am on the "C1" "Course" page logged in as "peter"
    And I follow "Animal groups"
    And I should see "Your turn"
    And I set the field "collabmatch-item-select" to "Owl"
    And I set the field "collabmatch-zone-select" to "<owl>"
    And I press "Submit move"
    And I should see "Peter Learner: Owl -> <owl>"
    And I should see "Waiting for the other learner to complete the next move."
    And I should not see "1. Choose a question"
    And I log out

    # Mary sees Peter's recorded move before making the final match.
    And I am on the "C1" "Course" page logged in as "mary"
    And I follow "Animal groups"
    And I should see "Your turn"
    And I should see "Peter Learner: Owl -> <owl>"
    And I set the field "collabmatch-item-select" to "Otter"
    And I set the field "collabmatch-zone-select" to "<otter>"
    And I press "Submit move"
    Then I should see "Game Over! Mary Partner scored <m> and Peter Learner scored <p>. <maryresult>"
    And I should not see "1. Choose a question"
    And I log out

    # The same result must be presented from Peter's perspective.
    And I am on the "C1" "Course" page logged in as "peter"
    And I follow "Animal groups"
    And I should see "Game Over! Peter Learner scored <p> and Mary Partner scored <m>. <peterresult>"
    And I should not see "1. Choose a question"

    Examples:
      | outcome         | owl    | otter  | p | m | peterresult    | maryresult     |
      | a draw          | Bird   | Mammal | 1 | 1 | It was a draw. | It was a draw. |
      | a win for Peter | Bird   | Bird   | 1 | 0 | You won!       | You lost.      |
      | a win for Mary  | Mammal | Mammal | 0 | 1 | You lost.      | You won!       |
