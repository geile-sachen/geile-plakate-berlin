# backup-export Specification

## Purpose

Lets the owner keep a copy of all photos and data in a second place and restore the app from it.

## Requirements

### Requirement: Download the database
The signed-in owner SHALL be able to download the whole database as one file. The file SHALL not contain sign-in data (accounts, recovery codes, sessions, sign-in attempts).

#### Scenario: Restore the database
- **WHEN** the downloaded file is imported after data was changed or lost
- **THEN** all posters, tags, texts and settings are as they were at the time of the download

#### Scenario: Sign-in data
- **WHEN** the owner downloads the database
- **THEN** the file contains no password, authenticator key or recovery code

#### Scenario: Visitor asks for a backup
- **WHEN** someone who is not signed in requests a backup download
- **THEN** the sign-in page is shown and nothing is downloaded

### Requirement: Download the photos
The signed-in owner SHALL be able to download all stored photos as ZIP files, one per month of upload. A large month SHALL be split into several files.

#### Scenario: Photos of a month
- **WHEN** the owner downloads a month
- **THEN** the ZIP file holds every photo file of that month, unchanged and in the folders of the storage folder

#### Scenario: Large month
- **WHEN** the photos of a month exceed the size of one file
- **THEN** the month is offered in several files that together hold every photo once

### Requirement: Reminder
The owner SHALL get an email, at most once a month, when there are posters older than a month and the last database download is more than 31 days old.

#### Scenario: Backup forgotten
- **WHEN** the last database download was 32 days ago
- **THEN** one email is sent, and no second one the next day

#### Scenario: Backup made recently
- **WHEN** the database was downloaded yesterday
- **THEN** no email is sent
