# Spec Delta

## Purpose

Uses a vision model to suggest tags and read text from each poster, so tagging is faster, while a person keeps the final say.

## ADDED Requirements

### Requirement: Suggestions for every new poster
For every new poster the app SHALL ask the configured model once, using the current vocabulary. It SHALL store suggested tags, ideas for new tags, title, dates, venue, organiser, languages, poster text, a draft alt text and the model's confidence.

#### Scenario: New upload
- **WHEN** a photo is uploaded and the AI step is switched on
- **THEN** within about 15 minutes the poster shows AI suggestions, without the owner doing anything

#### Scenario: Ask now
- **WHEN** the owner opens a poster without suggestions and chooses "Suggest now"
- **THEN** the suggestions are fetched immediately

#### Scenario: Waiting for the answer
- **WHEN** the owner taps "Suggest now" or "Suggest again"
- **THEN** the button at once shows a spinner and "Suggesting …", and further taps send no second request

#### Scenario: Unsaved changes before asking again
- **WHEN** the owner changes tags or texts on the review page and chooses "Suggest now" or "Suggest again" without saving
- **THEN** the changes are saved first and are still there when the new suggestions arrive

#### Scenario: Suggestions nobody has decided on
- **WHEN** the owner asks again before the first review
- **THEN** suggestions left ticked are replaced by the new ones, and suggestions the owner unticked do not come back with this answer

#### Scenario: Unusable entry before asking again
- **WHEN** the Kiez or date entered cannot be used and the owner asks for suggestions
- **THEN** the page says so, everything else is saved, and no request is sent

#### Scenario: Tagged before the AI answered
- **WHEN** the owner marks a poster done while it still waits for suggestions
- **THEN** no request is sent for it any more

### Requirement: The AI only suggests
AI results SHALL be stored as suggestions, separate from confirmed tags, and marked as such on screen. Nothing SHALL count as tagged until the owner confirms it.

#### Scenario: Unreviewed poster
- **WHEN** a poster has AI suggestions but no review
- **THEN** it stays in the Inbox and has no confirmed tags

### Requirement: Only known tags are accepted
Suggested tag ids that are not in the active vocabulary SHALL be dropped, and family rules SHALL be applied (for example only one occasion). Free text SHALL be stored as plain text and never executed or rendered as markup.

#### Scenario: Invented tag
- **WHEN** the model returns an id that does not exist
- **THEN** it is ignored and logged, and the other suggestions are kept

#### Scenario: Occasion already confirmed
- **WHEN** suggestions arrive for a poster whose occasion the owner has confirmed
- **THEN** no second occasion is suggested; the same holds for every family that takes one tag

### Requirement: Model and switch are settings
The model id, an on/off switch, and a monthly spending stop SHALL be settings the owner changes in the app, without new code. The spending stop SHALL also count requests for posters that were deleted since.

#### Scenario: Switching the model
- **WHEN** the owner sets another model id
- **THEN** the next suggestions use it, and each suggestion records which model made it

#### Scenario: AI switched off
- **WHEN** the AI step is off
- **THEN** no requests are sent and tagging by hand works normally

#### Scenario: Poster deleted
- **WHEN** a poster with AI suggestions is deleted
- **THEN** its costs still count towards the monthly stop, and the AI's answer is removed

### Requirement: Failures do not block the archive
When a request fails (no answer, invalid answer, model withdrawn, spending limit reached), the poster SHALL stay usable, the error SHALL be shown on the poster, and the app SHALL retry at most twice over the following hours.

#### Scenario: Model withdrawn
- **WHEN** the configured model no longer exists
- **THEN** the posters show the error, the owner gets one email, and no further requests are sent until the setting changes

#### Scenario: Third request broke off
- **WHEN** the third request for a poster breaks off without an answer
- **THEN** the poster shows an error instead of waiting forever

### Requirement: Privacy towards the AI provider
Only the cleaned copy SHALL be sent, never the original or its metadata. Requests SHALL ask the router to use only providers that do not store or train on the data.

#### Scenario: Request content
- **WHEN** a suggestion request is sent
- **THEN** it contains the cleaned image and the prompt, and no GPS, file name or account data
