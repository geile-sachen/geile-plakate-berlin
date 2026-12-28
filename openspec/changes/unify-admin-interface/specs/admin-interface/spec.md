# Spec Delta

## Purpose

Keeps the private app consistent, so every page looks and works the same way on phone and computer.

## ADDED Requirements

### Requirement: Shared base values
The private app's stylesheet SHALL take every colour, font size, distance and corner from one set of base values.

#### Scenario: A colour outside the base values
- **WHEN** a style rule uses its own colour
- **THEN** the automatic tests fail and name it

#### Scenario: A font size, corner or distance outside the base values
- **WHEN** a style rule uses its own font size, corner or distance
- **THEN** the automatic tests fail and name it

### Requirement: Overview of the building blocks
The owner SHALL be able to see all building blocks of the private app on one page.

#### Scenario: Look at everything at once
- **WHEN** the owner opens the overview from the settings
- **THEN** it shows colours, type, distances, buttons, fields, tags, poster tiles, messages, progress, expandable rows and the header

#### Scenario: A stranger opens the overview
- **WHEN** someone who is not signed in opens the address of the overview
- **THEN** they are sent to the sign-in page

### Requirement: Language in the settings
The language SHALL be chosen in the settings, and at the bottom of pages that have no menu.

#### Scenario: Switch the language
- **WHEN** the signed-in owner chooses the other language in the settings
- **THEN** the settings appear in that language

### Requirement: Menu shows the open page
The menu SHALL mark the page that is open, or the entry it is reached from.

#### Scenario: Where am I
- **WHEN** the owner opens the account
- **THEN** exactly one entry, "Settings", is marked in the menu

### Requirement: Pull down to refresh
In the app opened from the iPhone's home screen, the owner SHALL be able to refresh a page by pulling it down. Nothing the owner entered SHALL get lost by it.

#### Scenario: New photos in the Inbox
- **WHEN** the owner pulls down the open Inbox and lets go
- **THEN** the page is loaded again and shows new photos

#### Scenario: Answer to a form
- **WHEN** a page is the direct answer to a form, such as a new upload key
- **THEN** pulling down does nothing, so the form is not sent again

#### Scenario: Unsaved changes
- **WHEN** the owner changed something in a form and pulls the page down
- **THEN** the page is not loaded again

### Requirement: Version and reload
The menu SHALL show under "More" which version of the app made the open page, and offer to load the page again from the server.

#### Scenario: See the version
- **WHEN** the owner opens "More"
- **THEN** it shows the number of the pull request merged last and the time of the deploy in Berlin

#### Scenario: Load the page again
- **WHEN** the owner chooses "Reload" on a page
- **THEN** the same page is loaded from the server, with its search, and no form is sent again

#### Scenario: A deploy that is still running
- **WHEN** a deploy has not uploaded everything yet
- **THEN** the old version is shown
