# Spec Delta

## ADDED Requirements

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
Account, language, legal texts, backup, iPhone shortcut and building blocks SHALL be reached from the settings.

#### Scenario: Open the account
- **WHEN** the owner opens the account from the settings
- **THEN** a link leads back to the settings, and the menu marks "Settings"

### Requirement: Continue tagging
The Inbox SHALL offer a button that opens the next poster to review. Posters still waiting for AI suggestions SHALL come after the others.

#### Scenario: Suggestions still on their way
- **WHEN** the newest poster waits for suggestions and an older one has them
- **THEN** "Continue tagging" opens the older one

#### Scenario: Nothing to do
- **WHEN** the Inbox is empty
- **THEN** the button is not shown, and uploading is offered instead
