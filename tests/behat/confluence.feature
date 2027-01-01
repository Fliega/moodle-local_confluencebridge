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

  @javascript @accessibility
  Scenario: A student reads a page with a table, a link and foreign code
    Given the course "BIO" is connected to the Confluence space "BIOLOGY" with the page "Safety"
    And the linked Confluence page has the title "Safety <b>rules</b> & p<0.05" and the content:
      """
      <h2>In the laboratory</h2>
      <p onclick="document.title = 'clicked'">Wear goggles.</p>
      <table><tbody><tr><th>Substance</th><th>Limit</th></tr><tr><td>Ethanol</td><td>5 ml</td></tr></tbody></table>
      <a href="https://confluence.invalid/wiki/spaces/BIOLOGY/pages/778">Next page</a>
      <script>document.querySelector('h2').textContent = 'Replaced';</script>
      <img src="x" alt="Goggles" onerror="document.body.textContent = 'Replaced'">
      """
    When I am on the "Biology" course page logged in as student
    And I navigate to "Confluence" in current page administration
    And I click on "Safety" "link" in the "region-main" "region"
    Then I should see "Safety <b>rules</b> & p<0.05"
    And I should see "In the laboratory"
    And I should see "5 ml" in the "Ethanol" "table_row"
    And "Next page" "link" should exist
    And I should not see "Replaced"
    And the page should meet accessibility standards
    And I follow "Back to the Confluence panel"
    And I should see "Linked pages"

  Scenario: While Confluence cannot be reached, a teacher reads the reason and a student does not
    Given the course "BIO" is connected to the Confluence space "BIOLOGY" with the page "Safety"
    When I am on the "Biology" course page logged in as student
    And I navigate to "Confluence" in current page administration
    And I click on "Safety" "link" in the "region-main" "region"
    Then I should see "This page cannot be shown right now."
    And I should not see "confluence.invalid"
    And I am on the "Biology" course page logged in as teacher
    And I navigate to "Confluence" in current page administration
    And I click on "Safety" "link" in the "region-main" "region"
    And I should see "The page could not be read from Confluence"
    And I should see "Network error"

  Scenario: A teacher tries to link pages that do not belong here
    Given the course "BIO" is connected to the Confluence space "BIOLOGY" with the page "Safety"
    When I am on the "Biology" course page logged in as teacher
    And I navigate to "Confluence" in current page administration
    And I set the field "Confluence page address" to "https://other.example.com/wiki/spaces/BIOLOGY/pages/1/Rules"
    And I press "Link page"
    Then I should see "That page is on a different Confluence site. This course is linked to confluence.invalid."
    And I set the field "Confluence page address" to "https://confluence.invalid/wiki/spaces/STAFF/pages/503/Salaries"
    And I press "Link page"
    And I should see "The space STAFF is outside what this course may link to."
    And I set the field "Confluence page address" to "https://confluence.invalid/wiki/x/AbCd"
    And I press "Link page"
    And I should see "Short links (/wiki/x/...) are not supported."
    And "Remove link: Safety" "button" should exist

  Scenario: After a long break a teacher logs in and is back at the course
    Given the course "BIO" is connected to the Confluence space "BIOLOGY" with the page "Safety"
    And I am on the "Biology" course page logged in as teacher
    And I navigate to "Confluence" in current page administration
    And I set the field "Confluence page address" to "https://confluence.invalid/wiki/spaces/BIOLOGY/pages/778"
    When the session of "teacher" ends for Confluence Bridge
    And I press "Link page"
    And I set the field "Username" to "teacher"
    And I set the field "Password" to "teacher"
    And I press "Log in"
    Then I should see "Link another Confluence page"
    And I should see "BIOLOGY"

  Scenario Outline: After a long break an administrator is back at the same site or rule, not at a new one
    Given the course "BIO" is connected to the Confluence space "BIOLOGY" with the page "Safety"
    And I log in as "admin"
    And I navigate to "Plugins > Local plugins > Confluence Bridge > <page>" in site administration
    And I click on "Edit" "link" in the "<name>" "table_row"
    And I set the field "<field>" to "Changed too late"
    When the session of "admin" ends for Confluence Bridge
    And I press "Save changes"
    And I set the field "Username" to "admin"
    And I set the field "Password" to "admin"
    And I press "Log in"
    Then the field "<field>" matches value "<name>"

    Examples:
      | page             | field     | name        |
      | Confluence sites | Name      | Test & wiki |
      | Rules            | Rule name | All courses |

  Scenario: An administrator is told which line of a role map is wrong
    Given the course "BIO" is connected to the Confluence space "BIOLOGY" with the page "Safety"
    And I log in as "admin"
    And I navigate to "Plugins > Local plugins > Confluence Bridge > Rules" in site administration
    And I click on "Edit" "link" in the "All courses" "table_row"
    When I set the following fields to these values:
      | Space permissions | Give individual users access |
      | Role map          | student:owner                |
    And I press "Save changes"
    Then I should see "Line 1: the level must be one of"
    And I set the field "Role map" to "student:view"
    And I press "Save changes"
    And I should see "Give individual users access" in the "All courses" "table_row"
