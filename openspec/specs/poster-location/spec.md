# poster-location Specification

## Purpose

Records where and when a poster was spotted, keeping exact positions private and using the Kiez as the public place.

## Requirements

### Requirement: Date and position from the photo
On upload the app SHALL read the capture date and GPS position from the original's metadata when present and prefill "spotted on" and the place.

#### Scenario: Photo with metadata
- **WHEN** a photo with date and GPS is uploaded
- **THEN** the poster shows the date and the worked-out Kiez

#### Scenario: Photo without metadata
- **WHEN** a photo has no GPS
- **THEN** the place is empty and marked "set place", and the upload date is used as a provisional date

### Requirement: Exact position stays private
The exact GPS position SHALL be stored only in the private database and SHALL never appear in any copy, page outside the private area, or AI request.

#### Scenario: AI request
- **WHEN** suggestions are requested for a poster with GPS
- **THEN** the request contains no position

### Requirement: Kiez and Ortsteil from open data
The app SHALL work out the Berlin planning area (Kiez) and Ortsteil from the position using bundled open boundary data, without an outside service. Positions outside Berlin SHALL be marked "outside Berlin".

#### Scenario: Photo taken in Neukölln
- **WHEN** the position lies inside the Reuterplatz planning area
- **THEN** the place reads "Reuterplatz, Neukölln"

### Requirement: Set the place by hand
The owner SHALL be able to pick or change the Kiez from a searchable list, or to leave the place empty. A hand-set place, also an empty one, SHALL win over the worked-out one.

#### Scenario: Wrong position
- **WHEN** the owner chooses another Kiez
- **THEN** the poster shows the chosen Kiez, and the exact position is cleared if it no longer fits

#### Scenario: No place
- **WHEN** the owner clears the Kiez of a poster whose photo has a position
- **THEN** the place stays empty

#### Scenario: Unknown Kiez
- **WHEN** the owner types a name that is not in the list and chooses "Done"
- **THEN** a message says so, everything else is saved, and the poster stays in the Inbox
