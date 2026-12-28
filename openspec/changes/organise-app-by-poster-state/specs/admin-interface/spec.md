# Spec Delta

## ADDED Requirements

### Requirement: Menu follows the poster
The menu SHALL show Inbox and Collection, a button to upload, and "More" with vocabulary, designers, organisers, settings, account, language and sign-out.

#### Scenario: What is where
- **WHEN** the owner opens the Inbox
- **THEN** Inbox, Collection and upload are visible at once, and vocabulary, designers and organisers are under "More"

#### Scenario: On the page of a poster
- **WHEN** the owner opens a poster
- **THEN** the menu marks Inbox for an unfinished poster and Collection for a finished one

### Requirement: Continue tagging
The Inbox SHALL offer a button that opens the next poster to review. Posters still waiting for AI suggestions SHALL come after the others.

#### Scenario: Suggestions still on their way
- **WHEN** the newest poster waits for suggestions and an older one has them
- **THEN** "Continue tagging" opens the older one

#### Scenario: Nothing to do
- **WHEN** the Inbox is empty
- **THEN** the button is not shown, and uploading is offered instead
