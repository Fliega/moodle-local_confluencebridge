@local @local_confluencebridge
Feature: Connect courses with Confluence
  In order to use the pages of a wiki in a course
  As a teacher
  I need to see, link and remove Confluence pages

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email               |
      | teacher  | Mara      | Keller   | teacher@example.com |
      | student  | Jonas     | Frei     | student@example.com |
    And the following "courses" exist:
      | fullname | shortname |
      | Biology  | BIO       |
    And the following "course enrolments" exist:
      | user    | course | role           |
      | teacher | BIO    | editingteacher |
      | student | BIO    | student        |

  Scenario: A teacher takes a linked page off the course
    Given the course "BIO" is connected to the Confluence space "BIOLOGY" with the page "Safety & p<0.05"
    When I am on the "Biology" course page logged in as teacher
    And I navigate to "Confluence" in current page administration
    Then I should see "BIOLOGY"
    And I should see "Done"
    And "Safety & p<0.05" "link" should exist
    And I press "Remove link: Safety & p<0.05"
    And I should see "The page is no longer linked to this course"
    And "Safety & p<0.05" "link" should not exist

  Scenario: A teacher starts a synchronisation
    Given the course "BIO" is connected to the Confluence space "BIOLOGY" with the page "Safety"
    When I am on the "Biology" course page logged in as teacher
    And I navigate to "Confluence" in current page administration
    And I click on "Sync now" "link"
    Then I should see "Sync queued"

  @javascript @accessibility
  Scenario: A student sees the pages and no controls
    Given the course "BIO" is connected to the Confluence space "BIOLOGY" with the page "Safety"
    When I am on the "Biology" course page logged in as student
    And I navigate to "Confluence" in current page administration
    Then "Safety" "link" should exist
    And "Sync now" "link" should not exist
    And "Remove link" "button" should not exist
    And I should not see "Link another Confluence page"
    And the page should meet accessibility standards

  @javascript @accessibility
  Scenario: The panel of a teacher meets the accessibility standards
    Given the course "BIO" is connected to the Confluence space "BIOLOGY" with the page "Safety"
    When I am on the "Biology" course page logged in as teacher
    And I navigate to "Confluence" in current page administration
    Then "Remove link: Safety" "button" should exist
    And the page should meet accessibility standards

  @javascript
  Scenario: An administrator adds a site and a rule
    Given I log in as "admin"
    When I navigate to "Plugins > Local plugins > Confluence Bridge > Confluence sites" in site administration
    And I press "Add Confluence site"
    And I set the following fields to these values:
      | Name                     | Test & wiki p<0.05      |
      | Site address             | http://wiki.example.com |
      | Atlassian account e-mail | wiki@example.com        |
    And I press "Save changes"
    Then I should see "The site address must start with https://"
    And I set the field "Site address" to "https://wiki.example.com"
    And I click on "Click to enter text" "link"
    And I set the field "API token" to "orchid-token"
    And I press "Save changes"
    And I should see "Test & wiki p<0.05"
    And I navigate to "Plugins > Local plugins > Confluence Bridge > Rules" in site administration
    And I press "Add rule"
    And I set the field "Rule name" to "All courses"
    And I press "Save changes"
    And I should see "All courses"

  Scenario: An administrator filters the activity log
    Given the course "BIO" is connected to the Confluence space "BIOLOGY" with the page "Safety"
    And I log in as "admin"
    When I navigate to "Plugins > Local plugins > Confluence Bridge > Activity log" in site administration
    Then I should see "One person was not found."
    And I click on "Error" "link" in the "region-main" "region"
    And I should not see "One person was not found."
    And I click on "Warning" "link" in the "region-main" "region"
    And I should see "One person was not found."
