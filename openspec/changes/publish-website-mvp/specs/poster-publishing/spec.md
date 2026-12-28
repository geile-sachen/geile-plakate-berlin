# Spec Delta

## Purpose

Lets the owner make a reviewed poster public, gives it a permanent address, and lets the owner take it down again.

## ADDED Requirements

### Requirement: Publish a reviewed poster
The owner SHALL be able to publish a poster that has been reviewed and has an image. Posters that are still in the Inbox SHALL NOT be publishable.

#### Scenario: Publish
- **WHEN** the owner presses "Publish" on a reviewed poster
- **THEN** it is recorded as published with the current time and appears first in the stream

#### Scenario: Still in the Inbox
- **WHEN** a poster has not been reviewed
- **THEN** no "Publish" button is offered and a direct request to publish it is refused

#### Scenario: Pressed twice
- **WHEN** the publish request arrives twice for the same poster
- **THEN** the poster keeps its first number and first publication time

### Requirement: Check before publishing
Before publishing, the app SHALL show the owner what visitors will see and which optional facts are missing. Missing optional facts SHALL NOT block publishing.

#### Scenario: Organiser and sentence
- **WHEN** a poster has an organiser and a sentence by the owner
- **THEN** both are shown before publishing, and a poster without them has no gap

#### Scenario: Missing facts
- **WHEN** a poster has no title, place or confirmed photo date
- **THEN** the gaps are listed and the owner can still publish

#### Scenario: Very recent photo
- **WHEN** the photo was taken less than three days ago
- **THEN** the owner is reminded that date and Kiez together show where they were recently

### Requirement: Confirm the date photographed
The owner SHALL be able to enter, correct or clear the date a photo was taken. A date that only comes from the upload SHALL be marked as unconfirmed and SHALL NOT become confirmed by saving other changes.

#### Scenario: Enter a missing date
- **WHEN** the owner enters 3 May 2025 for a poster that only has an upload date
- **THEN** 3 May 2025 is stored as the confirmed date photographed

#### Scenario: Save something else
- **WHEN** the owner saves a poster that only has an upload date and leaves the date field empty
- **THEN** the date stays unconfirmed

#### Scenario: Clear a wrong date
- **WHEN** the owner clears the date that came from the photo
- **THEN** the poster has no date photographed

### Requirement: Permanent number
Every entry in the stream, a single poster or a series, SHALL receive the next number of one running count at its first publication. A number SHALL never be given to another entry, even after deletion. Posters that were never published SHALL use up no number.

#### Scenario: Title corrected later
- **WHEN** the owner changes the title of poster 12
- **THEN** its address stays the same

#### Scenario: Poster and series share the count
- **WHEN** poster 12 is the newest entry and the owner publishes a series of three and then a single poster
- **THEN** the series gets number 13 and the poster number 14

#### Scenario: Latest poster deleted
- **WHEN** poster 12 is the newest and is deleted, and another poster is published
- **THEN** the new poster gets number 13

### Requirement: Take down and publish again
The owner SHALL be able to take a published poster down at once and to publish it again later with the same number and original publication time.

#### Scenario: Take down
- **WHEN** the owner takes poster 12 down
- **THEN** its page answers "gone", its images are no longer served to visitors, and it disappears from every list

#### Scenario: Publish again
- **WHEN** the owner publishes poster 12 again
- **THEN** it returns to its earlier position in the stream under the same address

### Requirement: Public content is approved content
Visitors SHALL only see confirmed tags and texts the owner approved. New AI suggestions SHALL NOT change a published poster until the owner saves them.

#### Scenario: New suggestions for a published poster
- **WHEN** the owner requests new AI suggestions for a published poster
- **THEN** its public title, description and tags stay as they were until the owner saves the review
