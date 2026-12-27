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

### Requirement: Menu shows the open page
The menu SHALL mark the page that is open.

#### Scenario: Where am I
- **WHEN** the owner opens Inbox, Tagged, Upload, Vocabulary, Settings or Account
- **THEN** exactly this entry is marked in the menu
