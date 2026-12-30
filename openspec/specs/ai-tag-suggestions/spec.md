# ai-tag-suggestions Specification

## Purpose

Uses a vision model to suggest tags and read text from each poster, so tagging is faster, while a person keeps the final say.

## Requirements

### Requirement: Suggestions for every new poster
For every new poster the app SHALL ask the configured model once, using the current vocabulary. It SHALL store suggested tags, ideas for new tags, title, dates, venue, organiser, languages, poster text, a draft alt text and the model's confidence.
The model SHALL describe the poster (poster text and alt text) before it chooses tags, and its tags SHALL agree with its own alt text. After describing, it SHALL note 4 to 5 short observations in German about what is striking in the design; at most 5 are kept.

#### Scenario: Photo seen in the description
- **WHEN** the model's alt text names a photograph, for example an aerial photo in the background
- **THEN** its suggestions include the tag Fotografie, which covers any photo on the poster, not only the main image

#### Scenario: New upload
- **WHEN** a photo is uploaded and the AI step is switched on
- **THEN** the next run, at most about 15 minutes later, fetches its suggestions without the owner doing anything, unless more posters are waiting than one run can handle

#### Scenario: Many uploads at once
- **WHEN** 12 posters are waiting and a run starts
- **THEN** all 12 have suggestions after that run, with at most 5 requests at the same time

#### Scenario: Run nearly out of time
- **WHEN** a run has used up its time and posters are still waiting
- **THEN** it starts no further requests, and the rest waits for the next run

#### Scenario: Previous run still at work
- **WHEN** a run starts while the previous one is still working
- **THEN** the new run sends no requests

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

### Requirement: An honest word about the wait
A poster without suggestions SHALL say what it is waiting for: how many posters are ahead and roughly how long that takes, that its request is under way or was interrupted, the last error and when the next try follows, or why no requests are sent at all.

#### Scenario: Many posters ahead
- **WHEN** more posters are ahead of a poster than one run surely handles
- **THEN** its page shows their number and a wait of more than one run

#### Scenario: Requests on hold
- **WHEN** the spending limit is reached, the AI is off, the key is missing or the model is withdrawn
- **THEN** the page of a waiting poster gives that reason and no time

#### Scenario: Waiting after an error
- **WHEN** the last request failed and another try is due later
- **THEN** the page shows the error and the time of the next try

#### Scenario: Request under way or broken off
- **WHEN** a request for the poster is running, or stopped without an answer
- **THEN** the page says which of the two it is

#### Scenario: Cron job stopped
- **WHEN** the cron job has not run for 45 minutes
- **THEN** the page of a waiting poster says when it last ran, and gives no waiting time

### Requirement: The AI only suggests
AI results SHALL be stored as suggestions, separate from confirmed tags, and marked as such on screen. Nothing SHALL count as tagged until the owner confirms it.

#### Scenario: Unreviewed poster
- **WHEN** a poster has AI suggestions but no review
- **THEN** it stays in the Inbox and has no confirmed tags

### Requirement: Only known tags are accepted
Suggested tag ids that are not in the active vocabulary SHALL be dropped, and family rules SHALL be applied (for example at most two occasions). Free text SHALL be stored as plain text and never executed or rendered as markup.

#### Scenario: Invented tag
- **WHEN** the model returns an id that does not exist
- **THEN** it is ignored and logged, and the other suggestions are kept

#### Scenario: Colour scheme already confirmed
- **WHEN** suggestions arrive for a poster whose colour scheme the owner has confirmed
- **THEN** no second one is suggested; the same holds for every family that takes one tag

### Requirement: Model and switch are settings
The model id, an on/off switch, and a monthly spending stop SHALL be settings the owner changes in the app, without new code. The spending stop SHALL also count requests for posters that were deleted since.

#### Scenario: Switching the model
- **WHEN** the owner sets another model id
- **THEN** the next suggestions use it, and each suggestion records which model made it

#### Scenario: AI switched off
- **WHEN** the AI step is off
- **THEN** no requests are sent and tagging by hand works normally

#### Scenario: Spending limit close
- **WHEN** the rest of the monthly limit covers fewer requests than would start together
- **THEN** only that many start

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

#### Scenario: AI service down
- **WHEN** every request of a group fails
- **THEN** the run stops, and the posters not asked about yet keep all their tries

#### Scenario: One of several requests fails
- **WHEN** one of the requests sent together fails
- **THEN** the others keep their suggestions, and only the failed one is tried again later

#### Scenario: Image file missing
- **WHEN** a waiting poster has no image file
- **THEN** it shows that reason, no request is sent for it, and the posters behind it are not held up

### Requirement: Privacy towards the AI provider
Only the cleaned copy SHALL be sent, never the original or its metadata. Requests SHALL ask the router to use only providers that do not store or train on the data.

#### Scenario: Request content
- **WHEN** a suggestion request is sent
- **THEN** it contains the cleaned image and the prompt, and no GPS, file name or account data
