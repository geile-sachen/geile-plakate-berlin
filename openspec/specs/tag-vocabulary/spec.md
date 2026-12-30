# tag-vocabulary Specification

## Purpose

Holds the controlled, bilingual vocabulary of tag families and tags that posters are described with.

## Requirements

### Requirement: Families and tags
Tags SHALL belong to one family. Families and tags SHALL each have a stable id, a German and an English name, and a short definition. A family SHALL have a rule for how many tags a poster gets (for example "exactly one" or "0 to 2").

#### Scenario: Viewing the vocabulary
- **WHEN** the owner opens the vocabulary page
- **THEN** all families are listed with their tags, both names, definitions and how many posters use each tag

### Requirement: Vocabulary file
The app SHALL load the vocabulary in `data/vocabulary.json` on first setup and again whenever the file changes. Loading SHALL not overwrite tags the owner already edited. Tags the file lists as retired, for example after a tag was split, SHALL be retired when the file is loaded again. Tags the file merges SHALL be merged, and tags SHALL follow the file into another family.

#### Scenario: First start
- **WHEN** the app is set up with an empty database
- **THEN** all families and tags of the file are available

#### Scenario: A tag split in the seed file
- **WHEN** a new version of the file replaces a tag with several narrower ones and lists the old one as retired
- **THEN** the narrower tags are offered, and the old tag is retired but stays on its posters

#### Scenario: Tags merged or moved in the seed file
- **WHEN** a new version of the file merges tags (for example Clubnacht and Konzert into Musik) or moves a tag to another family
- **THEN** posters carry the new tag, confirmed as before, and the moved tag appears in its new family

#### Scenario: A family dropped from the seed file
- **WHEN** a new version of the file no longer has a family
- **THEN** its tags are retired and hidden everywhere, also in the filter of the Collection; posters keep them for the record without asking for a new choice, and the vocabulary page still lists the family but takes no new tags for it

### Requirement: Edit the vocabulary
The owner SHALL be able to add tags, rename them in either language, change definitions, and retire tags. A retired tag SHALL stay on posters that have it until the owner chooses a new tag of its family, but SHALL no longer be suggested or offered.

#### Scenario: Rename
- **WHEN** the owner renames a tag
- **THEN** every poster with that tag shows the new name

#### Scenario: Retire
- **WHEN** the owner retires a tag
- **THEN** the AI no longer gets it, and it is hidden from tag pickers

#### Scenario: Retired tag still on posters
- **WHEN** a retired tag is still confirmed on posters
- **THEN** the filter of the Collection offers it, marked as retired, and each poster's review names it so the owner can choose a new tag

#### Scenario: Saving something else
- **WHEN** the owner changes only the title of a poster with a retired tag
- **THEN** the retired tag is still there

#### Scenario: Clean up retired tags
- **WHEN** no poster waits for a new choice any more and the owner ticks "Ja, endgültig löschen" on the vocabulary page
- **THEN** retired and merged tags and groups left without tags are deleted, also on posters; active tags stay, and the merge history keeps the old keys

#### Scenario: Clean-up while a poster still waits
- **WHEN** a poster still carries a retired tag of an active group
- **THEN** the vocabulary page names it and how many posters wait, and offers no clean-up

### Requirement: Merge tags
The owner SHALL be able to merge one tag into another. Every poster with the merged tag SHALL then carry the target tag once, and the merge SHALL be recorded.

#### Scenario: Two tags for the same idea
- **WHEN** the owner merges tag A into tag B
- **THEN** posters that had A now have B, A disappears from the vocabulary, and the merge is listed in the history

### Requirement: Proposed new tags
Ideas for new tags from the AI SHALL be collected as proposals with the posters they came from. The owner SHALL be able to accept a proposal as a new tag (with names and family), map it to an existing tag, or reject it. An idea that was decided on SHALL not be proposed again.

#### Scenario: Accept a proposal
- **WHEN** the owner accepts a proposal into a family
- **THEN** a new tag exists, and the posters it came from get it as a suggestion to confirm

#### Scenario: Rejected idea
- **WHEN** the AI proposes an idea again that the owner rejected
- **THEN** no new proposal appears
