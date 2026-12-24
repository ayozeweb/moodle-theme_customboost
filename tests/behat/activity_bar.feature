@theme @theme_customboost @javascript
Feature: Bar at the bottom of the activities on phones
  In order to go through a course with large text
  As a student on a phone
  I need the completion and next buttons to stay on the screen

  Background:
    Given the following config values are set as admin:
      | theme | customboost |
    And the following "users" exist:
      | username | firstname | lastname | email           |
      | ana      | Ana       | García   | ana@example.com |
    And the following "courses" exist:
      | fullname          | shortname | enablecompletion |
      | Digital marketing | DM        | 1                |
    And the following "course enrolments" exist:
      | user | course | role    |
      | ana  | DM     | student |
    And the following "activities" exist:
      | activity | name     | course | idnumber | completion |
      | page     | Lesson 1 | DM     | l1       | 1          |
      | page     | Lesson 2 | DM     | l2       | 1          |
      | page     | Lesson 3 | DM     | l3       | 1          |

  Scenario Outline: Every button of the bar fits with large text
    Given I change viewport size to "360x800"
    And I am on the "Lesson 2" "page activity" page logged in as "ana"
    When I enlarge the text to <percent> percent in theme_customboost
    Then "Next" "link" in the ".course-linear-navigation" "css_element" should be visible
    And every control of ".course-linear-navigation" should fit in it in theme_customboost

    Examples:
      | percent |
      | 100     |
      | 150     |
      | 200     |
