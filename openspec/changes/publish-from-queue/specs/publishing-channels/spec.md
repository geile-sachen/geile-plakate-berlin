# Spec Delta

## Purpose

Lets the owner choose which networks a post goes to, and removes a post when the poster is taken down.

## ADDED Requirements

### Requirement: Channels in the settings
The settings SHALL have a page "Kanäle" showing the address of the website used in links, with the switch for
automatic publishing, the publishing dates and one row per network with its switch and state. A network
SHALL only be switched on once it is connected.

#### Scenario: Not connected
- **WHEN** no Pixelfed account is connected
- **THEN** the Pixelfed row says "Nicht verbunden" and its switch cannot be turned on

#### Scenario: Website address missing
- **WHEN** the deploy configuration has no https address of the website
- **THEN** the Kanäle page says so and no network can be switched on

### Requirement: Connect the account
The Kanäle page SHALL connect a Pixelfed account without the app seeing its password: the owner names the
server (https), allows the access on the server's own page and comes back to the app. The app SHALL keep
the access, renew it before it runs out, and forget it when the owner disconnects. Connecting SHALL not
switch posting on.

#### Scenario: Allowed
- **WHEN** the owner presses "Pixelfed verbinden", follows the link and allows the access
- **THEN** the page names the connected account and the switch is still off

#### Scenario: Refused or not answering
- **WHEN** the owner refuses, the server does not answer, or the answer does not belong to the request
- **THEN** nothing is connected and the page says that connecting did not work

#### Scenario: Disconnect
- **WHEN** the owner disconnects the account
- **THEN** the access is deleted and Pixelfed is switched off

### Requirement: Post to the switched-on networks
When automatic publishing publishes an entry and a network is switched on, the app SHALL post the
entry there with its caption and one image per motif (at most 20), each with its description, and
record the address of the post. A post SHALL never be made twice for the same entry.

#### Scenario: Pixelfed on
- **WHEN** the date of a poster comes and Pixelfed is on
- **THEN** the poster is online on the website, a post with its caption is made, and its address is stored

#### Scenario: Network does not answer
- **WHEN** Pixelfed does not answer
- **THEN** the poster stays on the website, the post is tried again at the next runs of the same day, and the owner gets an email after an hour

#### Scenario: Pixelfed off
- **WHEN** Pixelfed is off
- **THEN** only the website is filled

### Requirement: Take-down removes the post
Taking a poster down SHALL also delete its posts on the networks, after the owner confirms that likes
and replies are lost.

#### Scenario: Take down a posted poster
- **WHEN** the owner takes down a poster that has a Pixelfed post and confirms
- **THEN** the poster is offline and the Pixelfed post is deleted

#### Scenario: Network unreachable while taking down
- **WHEN** Pixelfed does not answer while the owner takes a poster down
- **THEN** the poster is offline at once, and deleting the post is tried again by the cron job until it works
