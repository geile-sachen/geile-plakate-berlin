# Spec Delta

## Purpose

Publishes finished posters one by one at fixed dates, in an order the owner can change, and tells the
owner when the queue runs low.

## ADDED Requirements

### Requirement: Finished posters join the queue
Every finished single poster, and every series whose motifs are all finished, that was never published
SHALL be in the queue, unless the owner took it out. A series SHALL take one place.

#### Scenario: Poster finished
- **WHEN** the owner finishes the review of a poster
- **THEN** "Geplant" lists it with a date

#### Scenario: Series not finished
- **WHEN** one motif of a series is still in the Inbox
- **THEN** the series is not in the queue

#### Scenario: Series finished
- **WHEN** all three motifs of a series are finished
- **THEN** the series takes one place in the queue

#### Scenario: Published by hand
- **WHEN** the owner publishes a queued poster by hand
- **THEN** it leaves the queue

#### Scenario: Taken down
- **WHEN** a poster was online and was taken down
- **THEN** it does not come back into the queue by itself

### Requirement: Order and dates
The queue SHALL put the newest photo first, by the day of the photo, and give each entry the next free
date. The dates SHALL be Tuesday and Thursday at 18:30 Europe/Berlin unless the owner sets others.
An entry the owner put on a date SHALL keep that date; the others SHALL fill the free dates.

#### Scenario: Newest photo first
- **WHEN** a poster photographed in May and one photographed in June are finished
- **THEN** the June poster gets the first date and the May poster the second

#### Scenario: Dates
- **WHEN** it is Monday, 5 January 2026, 12:00 in Berlin and three posters are queued
- **THEN** their dates are Tuesday 6, Thursday 8 and Tuesday 13 January, each at 18:30

#### Scenario: Move to the top
- **WHEN** the owner moves the last entry to the top
- **THEN** it gets the first date and the others move one date later

#### Scenario: Put on a date
- **WHEN** the owner puts an entry on the third date and then a newer poster is finished
- **THEN** the entry keeps the third date and the newer poster takes the first

#### Scenario: Two on one date
- **WHEN** the owner puts a second entry on a date another entry was put on
- **THEN** the second one gets the date and the first goes back to the order by photo

#### Scenario: Take out and put back
- **WHEN** the owner takes an entry out
- **THEN** it is listed under "Herausgenommen" without a date, and putting it back gives it a date by its photo again

#### Scenario: Other dates
- **WHEN** the owner sets only Wednesday at 12:00
- **THEN** every entry gets a Wednesday at 12:00

### Requirement: Drag to reorder
With JavaScript, the owner SHALL be able to drag an entry onto another place of the list, with a mouse
and with a finger. Dropping it SHALL put it on the date of that place. Without JavaScript the buttons
SHALL do the same.

#### Scenario: Drag down
- **WHEN** the owner drags the first entry onto the third place
- **THEN** after the page reloads it is third and has the third date

#### Scenario: Finger on a phone
- **WHEN** the owner drags an entry by its handle with a finger
- **THEN** the list does not scroll away and the entry lands where the finger lifts (manual check by the owner on the iPhone)

### Requirement: Automatic publishing
When automatic publishing is on and a date has come, the cron job SHALL publish the entry of that date
on the website, the same way the owner does by hand, and hand it to the switched-on networks. A date
SHALL be handled once. A date missed by the timer SHALL be caught up the same day and skipped after
that. While automatic publishing is off, nothing SHALL be published.

#### Scenario: Date has come
- **WHEN** it is Tuesday 18:31, automatic publishing is on and two posters are queued
- **THEN** the first poster is online with the next number, and the second one stays queued

#### Scenario: Run twice
- **WHEN** the cron job runs again at 18:46 on the same Tuesday
- **THEN** nothing more is published

#### Scenario: Switch off
- **WHEN** automatic publishing is off and a date has come
- **THEN** nothing is published and "Geplant" says that automatic publishing is off

#### Scenario: Timer missed the date
- **WHEN** the cron job did not run on Tuesday and runs again on Wednesday
- **THEN** nothing is published for Tuesday

#### Scenario: Entry cannot be published
- **WHEN** the entry of the date has no image any more
- **THEN** the next entry is published instead and the owner gets an email naming the one that failed

### Requirement: Emails about the queue
The owner SHALL get an email when a date leaves only two entries in the queue and when a date comes
with an empty queue; that date is skipped. Each email SHALL be sent once per date.

#### Scenario: Two left
- **WHEN** a date publishes a poster and two entries are left
- **THEN** the owner gets one email saying that two posters are left

#### Scenario: Empty
- **WHEN** a date comes and the queue is empty
- **THEN** nothing is published and the owner gets one email saying that the date was skipped
