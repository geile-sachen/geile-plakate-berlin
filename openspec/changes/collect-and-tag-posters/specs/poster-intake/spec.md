# Spec Delta

## Purpose

Gets poster photos from the owner's phone or computer into the archive, keeping originals private.

## ADDED Requirements

### Requirement: Upload several photos into the Inbox
The owner SHALL be able to pick several photos at once on a phone or drag them in on a computer. Each photo SHALL become one poster in the Inbox. JPEG, PNG, WebP and HEIC files SHALL be accepted, up to the hosting upload limit per photo.

#### Scenario: Upload from the phone
- **WHEN** the owner picks three photos on the upload page
- **THEN** three new posters appear in the Inbox, each with a thumbnail, and progress is shown per photo

#### Scenario: Not an image
- **WHEN** a file is not a readable image
- **THEN** it is rejected with a message and nothing is stored

#### Scenario: Interrupted connection
- **WHEN** the connection drops during an upload
- **THEN** finished photos stay, and the failed ones can be sent again without creating duplicates

### Requirement: Originals stay private
The full-size original file SHALL be stored unchanged in a place that the web server never serves directly. Only the signed-in owner SHALL be able to download it.

#### Scenario: Guessing the file address
- **WHEN** someone requests the storage folder or an original's file name over the web
- **THEN** the request is refused

### Requirement: Cleaned copies for viewing and AI
For each photo the app SHALL make a re-encoded copy at most 2,500 px on the long side and small thumbnails, upright according to the photo's orientation and without any metadata. Only these copies SHALL be shown or sent to the AI.

#### Scenario: Photo with GPS
- **WHEN** a photo with GPS metadata is uploaded
- **THEN** the copies contain no GPS or other metadata

### Requirement: The same photo is not added twice
An upload of a file identical to an existing poster's original SHALL be reported instead of creating a second poster.

#### Scenario: Same file again
- **WHEN** the owner uploads a photo that was uploaded before
- **THEN** the app links to the existing poster and creates nothing new

### Requirement: Replace image keeps the tags
The owner SHALL be able to replace a poster's photo with a re-edited version. Tags, text fields and place SHALL stay; the previous original SHALL be kept privately.

#### Scenario: Re-edited crop
- **WHEN** the owner replaces the image of a tagged poster
- **THEN** the new copies are shown and all tags remain

#### Scenario: Undo a replacement
- **WHEN** the owner replaces the image with an earlier version of the same poster
- **THEN** the earlier version is shown again

#### Scenario: Photo of another poster
- **WHEN** the owner replaces the image with a photo that belongs to another poster
- **THEN** nothing changes and the app links to the other poster

### Requirement: Delete a poster
The owner SHALL be able to delete a poster, which removes its files and data after a confirmation.

#### Scenario: Blurry photo
- **WHEN** the owner deletes a poster and confirms
- **THEN** it no longer appears anywhere and its files are removed
