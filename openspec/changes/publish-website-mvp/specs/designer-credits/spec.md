# Spec Delta

## Purpose

Records who designed a poster, so designers and studios are credited wherever the poster is shown.

## ADDED Requirements

### Requirement: Credit designers on a poster
The owner SHALL be able to add, order and remove one or more designers or studios on a poster, before or after publishing. Existing names SHALL be offered while typing.

#### Scenario: Two designers
- **WHEN** the owner adds two designers to a poster
- **THEN** both names are shown in the chosen order

#### Scenario: Remove a designer
- **WHEN** the owner clears the first of two designers and saves
- **THEN** only the second one is credited

#### Scenario: Known name
- **WHEN** the owner enters a name that already exists, with different capital letters
- **THEN** the existing designer is credited and no second record is created

#### Scenario: Credit added later
- **WHEN** the owner adds a designer to a published poster
- **THEN** the public page shows the credit without publishing again

### Requirement: One record per designer
Each designer or studio SHALL be one record with a name and an optional website link. Changing the record SHALL change every poster credited to it.

#### Scenario: Corrected spelling
- **WHEN** the owner corrects a designer's name
- **THEN** all their posters show the corrected name

#### Scenario: Name already taken
- **WHEN** the owner renames a designer to the name of another record
- **THEN** it is refused with a message and both records stay as they were

#### Scenario: Unsafe link
- **WHEN** the owner enters a link that is not an http or https address
- **THEN** it is refused with a message

### Requirement: Credits come from a person
Designer credits SHALL only be entered by the owner. The AI SHALL NOT add them.

#### Scenario: AI suggestions arrive
- **WHEN** the AI answers for a new poster
- **THEN** the designer field stays as it was
