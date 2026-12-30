# share-sheet-upload Specification

## Purpose

Lets the owner send photos to the Inbox from the iPhone's share menu, with a shortcut and an upload key.

## Requirements

### Requirement: Upload with a key
The app SHALL accept photos that are sent with a valid upload key, without a sign-in. Each photo SHALL become one poster in the Inbox, and the answer SHALL be a short text that says what happened.

#### Scenario: Share a photo
- **WHEN** the shortcut sends a photo with the valid key
- **THEN** a new poster is in the Inbox and the answer is "Hochgeladen"

#### Scenario: Share a photo twice
- **WHEN** the shortcut sends a photo that the app already has
- **THEN** nothing new is created and the answer is "Schon vorhanden"

#### Scenario: Field name typed differently
- **WHEN** the owner typed a field name with a capital letter or a space at the end
- **THEN** the photo is uploaded all the same

#### Scenario: No file in the field
- **WHEN** the field for the photo is missing, empty or of type text
- **THEN** nothing is stored and the answer says which of these it is

#### Scenario: Photo put into the field name
- **WHEN** the photo variable sits in the name of the field instead of its value
- **THEN** nothing is stored and the answer says that the photo belongs on the right side of the field

#### Scenario: Method left on GET
- **WHEN** the shortcut opens the address without sending anything
- **THEN** the answer says that nothing was uploaded and which setting is wrong

#### Scenario: Wrong or missing key
- **WHEN** a photo arrives with a wrong key or none
- **THEN** it is refused and nothing is stored

### Requirement: Last attempts
The page of the shortcut SHALL list the last ten attempts with a valid key: time, result, and type and size of the file.

#### Scenario: Look up the last attempts
- **WHEN** the owner opens the page after a photo was uploaded, one was refused and one was there already
- **THEN** it lists all three results, with a link to the poster where there is one

#### Scenario: Upload breaks off
- **WHEN** the app broke off while it was working on a photo
- **THEN** the attempt is listed as broken off

### Requirement: HEIC photos
A HEIC photo SHALL be accepted when a JPEG version comes with it. The HEIC original SHALL be stored unchanged; copies, date and position SHALL come from the JPEG version.

#### Scenario: HEIC photo
- **WHEN** a HEIC photo arrives with its JPEG version, which holds date and position
- **THEN** the original is stored unchanged, and the poster has copies, date and position

#### Scenario: HEIC photo without JPEG version
- **WHEN** a HEIC photo arrives alone
- **THEN** it is refused with a hint about the shortcut and nothing is stored

### Requirement: Colours stay
Copies that the server makes SHALL show the colours of the photo, also when it has the iPhone's larger colour space.

#### Scenario: iPhone colours
- **WHEN** a JPEG with a Display P3 profile is uploaded
- **THEN** the copy shows the same colours without the profile

#### Scenario: Ordinary colours
- **WHEN** a JPEG without a profile or with an sRGB profile is uploaded
- **THEN** its colours are not changed

### Requirement: The owner controls the key
The signed-in owner SHALL be able to create a key, replace it and block it. The key SHALL be shown only once and SHALL not be stored in readable form or included in the backup. It SHALL allow uploads only.

#### Scenario: Create a key
- **WHEN** the owner creates a key
- **THEN** it is shown once, and only its hash is stored

#### Scenario: Not signed in
- **WHEN** a visitor opens the page or tries to create a key
- **THEN** the page leads to the sign-in and no key is created

#### Scenario: New key
- **WHEN** the owner creates another key
- **THEN** the old one stops working

#### Scenario: Block the key
- **WHEN** the owner blocks the key
- **THEN** the shortcut can no longer upload

#### Scenario: Key is for uploads only
- **WHEN** someone opens a page of the private area with the key
- **THEN** the sign-in page is shown

#### Scenario: Backup
- **WHEN** the owner downloads the database
- **THEN** the key is not in it, not even as a hash
