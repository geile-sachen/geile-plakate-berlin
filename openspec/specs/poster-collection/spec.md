# poster-collection Specification

## Purpose

Lets the owner find finished posters again and see at a glance where each one stands.

## Requirements

### Requirement: State of a poster
Every finished poster SHALL be in exactly one state: done, online or offline. A series SHALL have one state for all its motifs.

#### Scenario: The three states
- **WHEN** one poster was never published, one is published and one was taken down
- **THEN** they are shown as done, online and offline

#### Scenario: Series with a later motif
- **WHEN** a published series gets a new motif that is not public yet
- **THEN** the series is online

### Requirement: Order of the Collection
The Collection SHALL list the newest photos first, by the day of the photo. Without that day, the day of the upload SHALL count. A series SHALL count by its newest photo.

#### Scenario: Newest photo first
- **WHEN** an old photo is uploaded and tagged after a newer one
- **THEN** the newer photo still comes first

### Requirement: Narrow the Collection by state
The Collection SHALL show how many entries are in each state and SHALL list only one state on request.

#### Scenario: Only online posters
- **WHEN** the owner chooses "Online"
- **THEN** only published posters are listed, and the numbers of all states stay visible

### Requirement: Search the Collection
The owner SHALL be able to search by title, public number, venue, client, text on the poster, Kiez, Ortsteil and designer. Every word SHALL be found. Search, state and tags SHALL work together.

#### Scenario: Find by designer
- **WHEN** the owner searches for a designer's name
- **THEN** the posters credited to them are listed

#### Scenario: Find by number
- **WHEN** the owner searches for "Nr. 12"
- **THEN** poster number 12 is listed, but not a poster that has a 12 only in its small print

#### Scenario: Several words
- **WHEN** the owner searches for a word of the title and the Kiez
- **THEN** only posters that match both are listed

#### Scenario: Special characters
- **WHEN** the owner searches for "%"
- **THEN** only posters that contain this character are listed

#### Scenario: Search and state
- **WHEN** the owner searches and then chooses a state
- **THEN** the search is kept

#### Scenario: Nothing found
- **WHEN** no poster matches
- **THEN** the page says so and offers to show all

### Requirement: Page of a finished poster
A finished poster SHALL open with its picture, state, facts and what is missing. The form SHALL open on request. Rare actions SHALL be folded away.

#### Scenario: Look at a finished poster
- **WHEN** the owner opens a finished poster
- **THEN** state and facts are shown without a form for tags, and "Edit" opens the form

#### Scenario: Save changes
- **WHEN** the owner saves the form of a finished poster
- **THEN** its page is shown again with the change

#### Scenario: Unfinished poster
- **WHEN** the owner opens a poster in the Inbox
- **THEN** the review starts at once

### Requirement: Old address
The former address of the Tagged list SHALL lead to the Collection and keep its filter.

#### Scenario: Bookmark
- **WHEN** the owner opens the old address with a tag filter
- **THEN** the Collection opens with the same filter
