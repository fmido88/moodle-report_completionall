@report @report_completionall
Feature: Course completion of all users, active or not
  In order to follow the completion of every student
  As a teacher
  I need to see suspended students in the course completion report

  Background:
    Given the following "course" exists:
      | fullname         | Course 1 |
      | shortname        | C1       |
      | enablecompletion | 1        |
    And the following "activities" exist:
      | activity | name       | course | idnumber | completion |
      | page     | First page | C1     | page1    | 1          |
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

  @javascript
  Scenario: Suspended students are listed and can be filtered
    Given I am on the "C1" "Course" page logged in as "teacher1"
    And I navigate to "Course completion" in current page administration
    And I expand all fieldsets
    And I set the following fields to these values:
      | Page - First page | 1 |
    And I press "Save changes"
    When I am on the "C1" "report_completionall > Course completion" page
    Then I should see "Active Student" in the "completion-progress" "table"
    And I should see "Stopped Student" in the "completion-progress" "table"
    When I set the field "enrolstat" to "Suspended only"
    Then I should see "Stopped Student" in the "completion-progress" "table"
    And I should not see "Active Student" in the "completion-progress" "table"
