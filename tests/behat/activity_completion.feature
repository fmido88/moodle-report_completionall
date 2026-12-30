@report @report_completionall
Feature: Activity completion of all users, active or not
  In order to follow the progress of every student
  As a teacher
  I need to filter the activity completion report by enrolment status and section

  Background:
    Given the following "course" exists:
      | fullname         | Course 1 |
      | shortname        | C1       |
      | format           | topics   |
      | enablecompletion | 1        |
      | initsections     | 1        |
    And the following "activities" exist:
      | activity | name        | course | idnumber | section | completion |
      | page     | First page  | C1     | page1    | 1       | 1          |
      | page     | Second page | C1     | page2    | 2       | 1          |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | One      | teacher1@example.com |
      | student1 | Active    | Student  | student1@example.com |
      | student2 | Stopped   | Student  | student2@example.com |
    And the following "course enrolments" exist:
      | user     | course | role           | status |
      | teacher1 | C1     | editingteacher | 0      |
      | student1 | C1     | student        | 0      |
      | student2 | C1     | student        | 1      |

  Scenario: Suspended students are listed and can be filtered
    Given I am on the "C1" "report_completionall > Activity completion" page logged in as "teacher1"
    Then I should see "Active Student" in the "completion-progress" "table"
    And I should see "Stopped Student" in the "completion-progress" "table"
    When I select "Suspended only" from the "enrolstat" singleselect
    Then I should see "Stopped Student" in the "completion-progress" "table"
    And I should not see "Active Student" in the "completion-progress" "table"

  Scenario: Activities can be filtered by section
    Given I am on the "C1" "report_completionall > Activity completion" page logged in as "teacher1"
    And I should see "First page" in the "completion-progress" "table"
    And I should see "Second page" in the "completion-progress" "table"
    When I select "Section 2" from the "activitysection" singleselect
    Then I should see "Second page" in the "completion-progress" "table"
    And I should not see "First page" in the "completion-progress" "table"
