# poster-intake Specification

## Purpose

Gets poster photos from the owner's phone or computer into the archive, keeping originals private.

## Requirements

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

#### Scenario: Not every photo works
- **WHEN** a photo in a batch fails for good, for example because it is not an image
- **THEN** the other photos are still uploaded, and the failed one stays listed until the owner retries or removes it

### Requirement: Uploads continue across pages
Picked photos SHALL be kept on the owner's device until they are uploaded, so that the upload goes on while the owner uses other pages of the app. Closing the app or losing the connection SHALL only pause it. Where the browser does not allow keeping photos, the app SHALL ask the owner to stay on the page.

#### Scenario: Leaving the upload page
- **WHEN** the owner opens the Inbox while a batch is being uploaded
- **THEN** the upload goes on there, and every photo becomes exactly one poster

#### Scenario: Closing the app
- **WHEN** the owner closes the app during an upload and opens it again later in the same browser
- **THEN** the remaining photos are uploaded without choosing them again

#### Scenario: Two tabs
- **WHEN** the app is open in two tabs during an upload
- **THEN** only one of them sends, and the other takes over when it is closed

### Requirement: Total progress
While photos are being uploaded, every page of the app SHALL show at the top how much of the whole batch is done and how many photos failed.

#### Scenario: Progress on another page
- **WHEN** 23 of 65 photos are uploaded and the owner opens the Inbox
- **THEN** a progress bar at the top shows "23 of 65 photos uploaded"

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

#### Scenario: Known photo
- **WHEN** the owner picks a photo that the app already has
- **THEN** the app recognises it before the photo is sent

#### Scenario: Same file sent twice at once
- **WHEN** a photo arrives again while its first upload is still being processed
- **THEN** the second upload waits for the first and creates nothing new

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
