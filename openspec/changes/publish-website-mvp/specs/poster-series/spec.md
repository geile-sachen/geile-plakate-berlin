# Spec Delta

## Purpose

Shows several motifs that belong together, such as the posters of one campaign or event, as one entry with a slideshow.

## ADDED Requirements

### Requirement: Link posters to a series
The owner SHALL be able to link posters to a series, set their order and remove them again. A poster SHALL belong to one series at most. Every motif SHALL keep its own image, texts, tags, designers, place and date, and each stays editable on its own.

#### Scenario: Link two posters
- **WHEN** the owner links a poster to another one
- **THEN** both form a series and keep their own facts

#### Scenario: Select several in the Inbox
- **WHEN** the owner selects two or more posters in the Inbox and links them
- **THEN** they form one series in the order of upload, and the Inbox shows each with its place in the series, such as "2/4"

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
Linked posters SHALL take over approved facts that belong to the campaign from each other where they lack them: occasion, designers, venue and clients. Values a motif already has SHALL stay, except an occasion that is only a suggestion. Suggestions the owner has not approved SHALL NOT be passed on. Everything that belongs to the single motif or photo SHALL stay separate, such as title, dates, colours, imagery, site, condition, Kiez and date photographed.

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

### Requirement: One entry for the owner
The Collection SHALL show a series as one entry with the number of motifs and how many are done or published, as soon as one motif is done. In the Inbox each motif SHALL stay a poster of its own, because it is tagged by itself.

#### Scenario: Series in the Collection
- **WHEN** two of three motifs are done
- **THEN** the list shows the series once, with "3 motifs, 2 done", and it opens the page with all motifs

#### Scenario: Series and tag filter
- **WHEN** two motifs of a series have the chosen tag
- **THEN** the filtered list shows the series once

#### Scenario: Next motif first
- **WHEN** the owner marks a motif done and others of its series are still in the Inbox
- **THEN** the next poster to review is the next motif of that series

### Requirement: Publish a series as a whole
The owner SHALL publish and take down a series in one step. A series SHALL be publishable only when all its motifs are done and have an image. The owner SHALL also be able to take down a single motif.

#### Scenario: Publish a series
- **WHEN** the owner publishes a series whose motifs are all done
- **THEN** all motifs are public under one new number, with the motif numbers 1, 2, 3 and so on in their order

#### Scenario: Unfinished motif
- **WHEN** one motif is still in the Inbox
- **THEN** no "Publish" button is offered, the unfinished motif is named, and a direct request is refused

#### Scenario: One motif cannot be published
- **WHEN** the images of one motif cannot be made
- **THEN** no motif becomes public and the message names the motif

#### Scenario: Motif found later
- **WHEN** a finished motif is added to a published series and the owner publishes again
- **THEN** it is published too with the next free motif number, and the other motifs and the series keep theirs

#### Scenario: Take a series down
- **WHEN** the owner takes a series down
- **THEN** no motif is public, and publishing it again brings back the same addresses

#### Scenario: Take one motif down
- **WHEN** the owner takes down the second motif of a published series of three
- **THEN** visitors see a series of two, and the address of the second motif leads to the series

### Requirement: One entry with a slideshow
Visitors SHALL see a series as one entry whose motifs they can go through by swiping, with buttons and by keyboard. The entry SHALL show which motif is visible and how many there are. Only published motifs SHALL be shown and counted.

#### Scenario: Series in the stream
- **WHEN** a series has four published motifs
- **THEN** the stream shows it once, with the first motif and an icon that names the number of motifs

#### Scenario: New motif
- **WHEN** another motif of a published series is published for the first time
- **THEN** the series shows it and keeps its place in the stream

#### Scenario: Unpublished motif
- **WHEN** a motif of a series is not published
- **THEN** visitors see no trace of it, and a series with one published motif looks like a single poster

#### Scenario: Without JavaScript
- **WHEN** a visitor's browser runs no scripts
- **THEN** links lead from each motif to the previous and the next one

### Requirement: One address for the series and one for each motif
A series SHALL be reached under its number, starting with its first motif, and each published motif under that number and its motif number. A motif number SHALL be given once and SHALL NOT depend on the place in the slideshow. Lists by tag and place SHALL show a series once, opened at its first motif that matches.

#### Scenario: Open the series
- **WHEN** a visitor opens `/en/50` and entry 50 is a series
- **THEN** the slideshow stands at the first motif

#### Scenario: Open one motif
- **WHEN** a visitor opens `/en/50/3`
- **THEN** the slideshow stands at the motif with number 3 and shows its facts

#### Scenario: Order changed after publishing
- **WHEN** the owner moves motif 3 to the front
- **THEN** `/en/50/3` still shows the same motif and `/en/50` now starts with it

#### Scenario: Series in a list
- **WHEN** two of four motifs have a tag and a visitor opens the list of that tag
- **THEN** the series is listed once, opened at the first of the two

### Requirement: Addresses follow a changed series
When a change to a published series or poster gives a motif a new address, its old address SHALL lead to the new one.

#### Scenario: Motif taken out
- **WHEN** the owner takes the public motif 2 out of series 50
- **THEN** it becomes an entry with a new number, and `/en/50/2` leads there

#### Scenario: Published series joined
- **WHEN** the owner joins series 51 with series 50, which has given five motif numbers
- **THEN** series 50 keeps its numbers, the motifs of 51 follow from 6 on, `/en/51` leads to `/en/50` and each old motif address to its motif

#### Scenario: Published poster joins a series
- **WHEN** the owner adds published poster 49 to series 50 with three motifs
- **THEN** `/en/49` leads to `/en/50/4`

#### Scenario: Published posters become a series
- **WHEN** the owner links the published posters 48 and 49
- **THEN** the series gets a new number and is the newest entry, and both old addresses lead to their motifs

#### Scenario: Published poster with an unpublished one
- **WHEN** the owner links published poster 49 with a poster that was never published and publishes the series
- **THEN** the series has number 49

#### Scenario: One motif left
- **WHEN** only one motif of series 50 remains
- **THEN** `/en/50` shows that poster and its old motif address leads there

#### Scenario: Moved twice
- **WHEN** a motif was taken out of series 50 and later joins series 60
- **THEN** both of its old addresses lead to its address in series 60 in one step
