# admin-interface Specification

## Purpose

Keeps the private app consistent, so every page looks and works the same way on phone and computer.

## Requirements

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

### Requirement: Menu follows the poster
The menu SHALL show Inbox and Collection, a button to upload, and "More" with taxonomy, settings, reload, sign-out and the version.

#### Scenario: What is where
- **WHEN** the owner opens the Inbox
- **THEN** Inbox, Collection and upload are visible at once, and taxonomy, settings, reload, sign-out and the version are under "More"

#### Scenario: On the page of a poster
- **WHEN** the owner opens a poster
- **THEN** the menu marks Inbox for an unfinished poster and Collection for a finished one

### Requirement: Taxonomy in one place
Vocabulary, designers and clients SHALL share one entry in the menu. Each of the three lists SHALL lead to the other two and show which one is open.

#### Scenario: Move within the taxonomy
- **WHEN** the owner opens "Taxonomy" and then the list of designers
- **THEN** the menu still marks "Taxonomy", and vocabulary and clients are one tap away

### Requirement: Settings in one place
Account, language, legal texts, backup, iPhone shortcut, AI suggestions, log and building blocks SHALL be reached from the settings. The settings SHALL list them in four groups, each entry with its current state, and SHALL hold no form of their own apart from the language switch.

#### Scenario: Open the account
- **WHEN** the owner opens the account from the settings
- **THEN** a link leads back to the settings, and the menu marks "Settings"

#### Scenario: Settings in groups
- **WHEN** the owner opens the settings
- **THEN** the groups "Collecting posters", "Publishing", "You" and "Technical" list AI suggestions, iPhone shortcut, website, account, backup, language, log and building blocks in this order, and the page has no form

#### Scenario: State at a glance
- **WHEN** the AI is on with 1.84 $ spent of a 5 $ stop, the website is hidden and the shortcut was last used on 28 December
- **THEN** the rows say "An · 1,84 $ von 5 $", "Versteckt" and "Zuletzt 28.12."

#### Scenario: AI has stopped
- **WHEN** the spending stop of the month is reached
- **THEN** the AI row shows the hint "Angehalten" instead of the spending and the AI page says why; when the owner switched the AI off the row just says "Aus"

#### Scenario: Backup too old
- **WHEN** the last backup was downloaded more than 30 days ago, or never
- **THEN** the backup row shows a hint; a backup from last week shows its date without a hint

### Requirement: Continue tagging
The Inbox SHALL offer a button that opens the next poster to review. Posters still waiting for AI suggestions SHALL come after the others.

#### Scenario: Suggestions still on their way
- **WHEN** the newest poster waits for suggestions and an older one has them
- **THEN** "Continue tagging" opens the older one

#### Scenario: Nothing to do
- **WHEN** the Inbox is empty
- **THEN** the button is not shown, and uploading is offered instead

### Requirement: AI suggestions on their own page
The switch, the model and the monthly spending stop for AI suggestions SHALL be set on their own page, reached from the settings.

#### Scenario: Change the model
- **WHEN** the owner saves another model on the AI page
- **THEN** it is used from then on, a pause ends, the page shows "Gespeichert", and the menu marks "Settings"
