# poster-tagging Specification

## Purpose

Lets the owner review each poster, settle its tags and text, and find posters again.

## Requirements

### Requirement: Review screen per poster
The owner SHALL see per poster: the photo, AI suggestions per family, confirmed tags, the text fields and the place, and SHALL be able to confirm or remove each suggestion and add any active tag.

#### Scenario: Accept all suggestions
- **WHEN** the owner changes nothing and chooses "Done"
- **THEN** all suggested tags become confirmed tags and the poster moves to the Collection

#### Scenario: Correct one tag
- **WHEN** the owner removes a suggested tag and picks another one from the same family
- **THEN** only the chosen tag is confirmed

### Requirement: Review one category at a time
A poster that has not been reviewed SHALL open one category at a time: each tag family, then the texts, then designers, date and place. Moving on SHALL save the step at once: for a family, its ticked tags are confirmed and its other suggestions dropped; for the other steps, what was entered. A step that was changed SHALL also be saved when it is left by going back or jumping. Every change SHALL also be saved at once, without moving on: a tapped tag right away, typed text once typing pauses. Such a save SHALL keep the AI suggestions the owner has not touched as suggestions and SHALL NOT mark the step as done. A step SHALL be marked as done only once it is saved; if saving fails, a message SHALL name the step. Going back, jumping to any category and showing all categories together SHALL be possible at any time. A poster that was reviewed before SHALL open with all categories together. Without JavaScript all categories SHALL be shown together.

#### Scenario: Confirm one category
- **WHEN** the owner confirms a category in which one suggestion was removed and another tag added
- **THEN** the ticked tags of this category are confirmed, the removed one is gone, and suggestions in other categories are still unconfirmed

#### Scenario: Confirm a category of a poster in the Inbox
- **WHEN** the owner confirms a category without choosing "Done"
- **THEN** the poster stays in the Inbox

#### Scenario: Come back later
- **WHEN** the owner confirmed some categories, left the page and opens the poster again
- **THEN** the review continues at the first category with open suggestions, and the confirmed ones are kept

#### Scenario: Leave after the texts
- **WHEN** the owner corrects the title, writes a sentence, moves on and leaves the page
- **THEN** both are there when the poster is opened again

#### Scenario: Leave without moving on
- **WHEN** the owner taps a tag, types a title and leaves the page without "Next"
- **THEN** both are there when the poster is opened again, untouched suggestions beside the tag are still open, and the step has no tick

#### Scenario: Connection lost
- **WHEN** a step cannot be saved
- **THEN** it gets no tick, a message names it, and "Done" still sends everything

#### Scenario: Last category
- **WHEN** the owner reaches the last category
- **THEN** "Done, next" is offered there and opens the next poster in the Inbox

### Requirement: Poster in view while reviewing
The poster SHALL stay visible at a reduced size while tags are checked, next to or above them. Tapping it SHALL show it full screen, where it can be enlarged with two fingers, a double tap or the mouse wheel, and moved. Closing SHALL return to the same place in the review.

#### Scenario: Check a detail
- **WHEN** the owner taps the poster, enlarges it with two fingers and closes it
- **THEN** the review shows the same category with the same ticks as before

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
Title, dates, venue, languages, poster text and alt text SHALL be editable. When a poster is marked done, all of them SHALL be fixed as the owner's version, also those left unchanged or empty. Before that, unchanged fields SHALL follow the latest AI suggestions. Where the AI version differs, it SHALL be shown for comparison.

#### Scenario: Fix a misread word
- **WHEN** the owner corrects the poster text
- **THEN** the corrected text is shown from then on

#### Scenario: New suggestions after Done
- **WHEN** the AI reads a poster again that is already marked done
- **THEN** its texts stay as approved, and a differing AI version is only shown next to them

#### Scenario: Saved but not done
- **WHEN** the owner saves a poster without "Done" and the AI reads it again
- **THEN** changed texts stay, and unchanged ones follow the new suggestions

### Requirement: Suggestions that arrive while a poster is open
When the AI answers after a review page was opened, saving that page SHALL keep the new suggestions and texts, together with what the owner entered. "Done" SHALL then leave the poster open and point to the new suggestions.

#### Scenario: Save after the answer arrived
- **WHEN** the owner opens a poster without suggestions, the AI answers, and the owner saves
- **THEN** the AI's texts and suggestions are kept, and fields the owner filled in show the owner's text

#### Scenario: Done after the answer arrived
- **WHEN** the owner chooses "Done" instead
- **THEN** the entries are saved, the poster stays in the Inbox, and the new suggestions are shown with a message

### Requirement: Observations and an optional sentence
The review page SHALL show the AI's 4 to 5 observations about the poster's design, in German, and two optional fields for one sentence by the owner, in German and English. The observations SHALL NOT be published; the sentence SHALL be part of what visitors see. This is a trial: after about ten tagged posters the owner decides whether it stays.

#### Scenario: Observations arrived
- **WHEN** the owner opens a poster the AI has answered for
- **THEN** its observations are listed, and the sentence fields are empty

#### Scenario: Sentence written
- **WHEN** the owner writes a sentence and saves
- **THEN** it is stored in that language and shown with the poster; an empty field means no sentence

### Requirement: Poster lists and filter
The app SHALL list posters that are not reviewed in the Inbox and finished ones in the Collection (spec `poster-collection`), newest first, and SHALL filter the Collection by one or more tags. Long lists SHALL be split into pages, with the full number of posters in the heading.

#### Scenario: Filter by tag
- **WHEN** the owner filters by "grotesk" and "two-colour"
- **THEN** only posters with both confirmed tags are listed

#### Scenario: Many posters
- **WHEN** a list has more posters than fit on one page
- **THEN** the heading shows how many there are in total, and the other pages can be opened with the filter kept
