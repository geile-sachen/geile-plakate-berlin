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
- **WHEN** the owner unticks the first of two designers and saves
- **THEN** only the second one is credited

#### Scenario: Known name
- **WHEN** the owner enters a name that already exists, with different capital letters
- **THEN** the existing designer is credited and no second record is created

#### Scenario: Credit added later
- **WHEN** the owner adds a designer to a published poster
- **THEN** the public page shows the credit without publishing again

### Requirement: One record per designer
Each designer or studio SHALL be one record with a name and optional links. Changing the record SHALL change every poster credited to it.

#### Scenario: Corrected spelling
- **WHEN** the owner corrects a designer's name
- **THEN** all their posters show the corrected name

#### Scenario: Name already taken
- **WHEN** the owner renames a designer to the name of another record
- **THEN** it is refused with a message that points to merging, and both records stay as they were

### Requirement: Merge two records of the same name
The page of a designer or client SHALL offer to merge it into another record of the same kind, for two spellings of one name. Every poster of the merged record SHALL be credited to the remaining one instead, in the same place and only once. The links SHALL be combined, and the merged record SHALL disappear.

#### Scenario: Two spellings
- **WHEN** the owner merges "SO 36" into "SO36"
- **THEN** every poster of "SO 36" shows "SO36" in the same place, a poster that had both shows it once, the links of both are kept, and "SO 36" is gone

#### Scenario: Merge with itself
- **WHEN** the owner merges a record into itself or into one that does not exist
- **THEN** it is refused with a message and nothing changes

#### Scenario: Unsafe link
- **WHEN** the owner enters a link that is not an http or https address
- **THEN** it is refused with a message

### Requirement: Credits come from a person
Designer credits SHALL only be entered by the owner. The AI SHALL NOT add them.

#### Scenario: AI suggestions arrive
- **WHEN** the AI answers for a new poster
- **THEN** the designer field stays as it was

### Requirement: Clients as records
Clients SHALL work like designers: one record per name, linked to posters in order, with a name and optional links that apply to all their posters, and a list of all clients. They replace the tag group Absender. Before the first review, the name the AI read from the poster SHALL be offered as the first client; it becomes a record with the first "Done", or earlier when the owner enters another client next to it. Until then a new AI reading replaces it. A reading the owner unticked SHALL NOT be offered again. Client texts saved before this change SHALL become records once, capital letters ignored.

#### Scenario: Same client on two posters
- **WHEN** the owner enters "HAU" on one poster and "hau" on another
- **THEN** both are linked to one client HAU, which visitors see with the poster

#### Scenario: AI reading
- **WHEN** the owner opens a poster in the Inbox and the AI read "SO36"
- **THEN** SO36 is offered as a ticked chip marked AI, and after the first review only what the owner saved counts

#### Scenario: Misread name
- **WHEN** the AI read "S036", the owner asks again without "Done", and the AI now reads "SO36"
- **THEN** SO36 is offered and there is no client S036

#### Scenario: Unticked reading
- **WHEN** the owner unticks the AI's client and saves
- **THEN** it is not offered again, unless the AI reads another name

#### Scenario: Search
- **WHEN** the owner searches the Collection for a client's name
- **THEN** its posters are found, and not those where that name was only the AI's reading

### Requirement: Easy to enter on the review page
Designers and clients SHALL appear as ticked chips; unticking one and saving removes it. A button "+ Gestalter hinzufügen" or "+ Auftraggeber hinzufügen" SHALL open a field that suggests known names; without any name only the button is shown. The client the AI read SHALL appear as a ticked chip marked AI, under the spelling of a known client where there is one. Each designer and client SHALL take several links, for example website and Instagram.

#### Scenario: No designer yet
- **WHEN** the owner opens a poster without designers
- **THEN** only the button to add one is shown

#### Scenario: Client read by the AI
- **WHEN** the AI read "so36" and the client SO36 exists
- **THEN** SO36 is offered ticked and marked AI, and is saved with "Fertig" unless unticked

#### Scenario: Two links
- **WHEN** the owner enters a website and an Instagram link for a designer
- **THEN** both are kept, and the first one is the main link

### Requirement: Posters on the page of a designer or client
The page of a designer or client SHALL list all posters credited to them, newest photo first. Each picture SHALL open full screen with zoom, so the owner can check the credit; each name SHALL lead to the poster.

#### Scenario: Checking a client
- **WHEN** the owner opens the client SO36, credited on two posters
- **THEN** both posters are listed, and tapping one shows it full screen

### Requirement: Clients, not organisers
The records SHALL be called clients ("Auftraggeber"), because not everyone who commissions a poster organises an event, for example a shop or a party. The private app lists them at /clients.

#### Scenario: A shop as client
- **WHEN** the owner opens More and the review page
- **THEN** the records are called Auftraggeber (Clients in English), listed at /clients, and a shop fits as well as a club

### Requirement: New AI suggestions for a finished poster
A finished poster SHALL have a button "KI-Vorschläge anfordern". Its new suggestions SHALL be an offer: unticked and marked AI, with the groups that received them named at the top of the form. Confirmed tags and texts SHALL stay. Where the AI's version of a text differs, a button SHALL put it into the field.

#### Scenario: Asking again after tagging
- **WHEN** the owner asks for suggestions for a finished poster
- **THEN** its confirmed tags stay, the form opens, and new suggestions are unticked and named at the top
