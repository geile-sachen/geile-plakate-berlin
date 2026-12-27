# Spec Delta

## Purpose

Shows several motifs that belong together, such as the posters of one campaign or event, as one entry with a slideshow.

## ADDED Requirements

### Requirement: Link posters to a series
The owner SHALL be able to link posters to a series, set their order and remove them again. A poster SHALL belong to one series at most. Every motif SHALL keep its own image, texts, tags, designers, place, date and number, and each stays editable on its own.

#### Scenario: Link two posters
- **WHEN** the owner links a poster to another one
- **THEN** both form a series and keep their own facts

#### Scenario: Link two series
- **WHEN** the owner links a poster to one that is already in another series
- **THEN** all motifs form one series

#### Scenario: Change the order
- **WHEN** the owner moves a motif to the front
- **THEN** the series starts with that motif everywhere

#### Scenario: Remove a motif
- **WHEN** the owner takes a poster out of a series of three
- **THEN** it stands alone again and the other two stay linked

#### Scenario: Last motif left
- **WHEN** only one poster of a series remains
- **THEN** the series ends and the poster stands alone

#### Scenario: Poster deleted
- **WHEN** the owner deletes a poster that belongs to a series
- **THEN** the other motifs and their order stay

### Requirement: Share the facts of the campaign
Linked posters SHALL take over approved facts that belong to the campaign from each other where they lack them: occasion, designers, venue and organiser. Values a motif already has SHALL stay, except an occasion that is only a suggestion. Suggestions the owner has not approved SHALL NOT be passed on. Everything that belongs to the single motif or photo SHALL stay separate, such as title, dates, colours, imagery, site, condition, Kiez and date photographed.

#### Scenario: Shared facts
- **WHEN** the owner links a poster without occasion and designers to one that has them
- **THEN** both have them, and the page names what was taken over

#### Scenario: Own facts stay
- **WHEN** both posters have a venue
- **THEN** each keeps its own

#### Scenario: Linked before the review
- **WHEN** the owner links posters first and then marks one of them done for the first time
- **THEN** the other motifs take over its shared facts where they lack them

#### Scenario: Field emptied on purpose
- **WHEN** the owner empties a shared fact on one motif and later saves another motif again
- **THEN** the field stays empty

### Requirement: One entry with a slideshow
Visitors SHALL see a series as one entry whose motifs they can go through by swiping, with buttons and by keyboard. The entry SHALL show which motif is visible and how many there are. Only published motifs SHALL be shown and counted.

#### Scenario: Series in the stream
- **WHEN** a series has four published motifs
- **THEN** the stream shows it once, starting with the first motif and "1 / 4"

#### Scenario: New motif
- **WHEN** another motif of a published series is published for the first time
- **THEN** the series moves to the top of the stream

#### Scenario: Unpublished motif
- **WHEN** a motif of a series is not published
- **THEN** visitors see no trace of it, and a series with one published motif looks like a single poster

#### Scenario: Without JavaScript
- **WHEN** a visitor's browser runs no scripts
- **THEN** links lead from each motif to the previous and the next one

### Requirement: Every motif has its own address
Each published motif SHALL keep its own page and address. Lists by tag and place SHALL show a series once, opened at its first motif that matches.

#### Scenario: Open one motif
- **WHEN** a visitor opens the address of the third motif
- **THEN** the slideshow stands at the third motif and shows its facts

#### Scenario: Series in a list
- **WHEN** two of four motifs have a tag and a visitor opens the list of that tag
- **THEN** the series is listed once, opened at the first of the two
