# Spec Delta

## Purpose

Lets the owner review each poster, settle its tags and text, and find posters again.

## ADDED Requirements

### Requirement: Review screen per poster
The owner SHALL see per poster: the photo, AI suggestions per family, confirmed tags, the text fields and the place, and SHALL be able to confirm or remove each suggestion and add any active tag.

#### Scenario: Accept all suggestions
- **WHEN** the owner chooses "Accept all suggestions" and then "Done"
- **THEN** all suggested tags become confirmed tags and the poster moves to Tagged

#### Scenario: Correct one tag
- **WHEN** the owner removes a suggested tag and picks another one from the same family
- **THEN** only the chosen tag is confirmed

### Requirement: Works well on a phone
The review screen SHALL be usable one-handed on a phone: tags as large tap targets grouped by family, German or English names as the owner chooses, and saving without losing input when the connection is slow.

#### Scenario: Tagging on the train
- **WHEN** the owner reviews a poster on a phone
- **THEN** every control is reachable without zooming, and the next poster in the Inbox opens after "Done"

### Requirement: Family rules are guidance
Family rules SHALL be shown as hints. A poster that breaks a rule (for example no occasion) SHALL be marked, but saving SHALL still be possible.

#### Scenario: Missing occasion
- **WHEN** the owner marks a poster done without an occasion
- **THEN** it is saved and shown with a "missing occasion" hint

### Requirement: Text fields are editable
Title, dates, venue, organiser, languages, poster text and alt text SHALL be editable and SHALL be stored as the owner's version once changed, keeping the AI version for comparison.

#### Scenario: Fix a misread word
- **WHEN** the owner corrects the poster text
- **THEN** the corrected text is shown from then on

### Requirement: Poster lists and filter
The app SHALL list posters as Inbox (not reviewed) and Tagged, newest first, and SHALL filter by one or more tags.

#### Scenario: Filter by tag
- **WHEN** the owner filters by "grotesk" and "two-colour"
- **THEN** only posters with both confirmed tags are listed
