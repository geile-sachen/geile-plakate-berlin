# Spec Delta

## MODIFIED Requirements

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

## ADDED Requirements

### Requirement: AI suggestions on their own page
The switch, the model and the monthly spending stop for AI suggestions SHALL be set on their own page, reached from the settings.

#### Scenario: Change the model
- **WHEN** the owner saves another model on the AI page
- **THEN** it is used from then on, a pause ends, the page shows "Gespeichert", and the menu marks "Settings"
