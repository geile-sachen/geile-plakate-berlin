# owner-access Specification

## Purpose

Keeps the private part of the app (upload, tagging, vocabulary, settings) open to the owner only.

## Requirements

### Requirement: Private pages need a signed-in owner
Every page and action of the private area SHALL require a signed-in owner. Requests without a valid session SHALL be sent to the sign-in page, and actions SHALL be refused.

#### Scenario: Visitor opens the Inbox
- **WHEN** someone who is not signed in opens the Inbox
- **THEN** the sign-in page is shown and no poster data is revealed

#### Scenario: Action without session
- **WHEN** a request to change data arrives without a valid session
- **THEN** it is refused and nothing changes

### Requirement: Sign in with password and second factor
Signing in SHALL need the owner's password and a current six-digit code from an authenticator app. Recovery codes SHALL be offered for a lost phone, each usable once.

#### Scenario: Correct password and code
- **WHEN** the owner enters the right password and a valid code
- **THEN** the owner is signed in and sees the Inbox

#### Scenario: Wrong code
- **WHEN** the password is right but the code is wrong
- **THEN** sign-in fails with the same message as a wrong password

#### Scenario: Recovery code
- **WHEN** the owner uses an unused recovery code instead of the app code
- **THEN** sign-in succeeds and that recovery code stops working

### Requirement: First-time setup
When no owner account exists, a setup page protected by the setup token SHALL let the owner choose a password and register the authenticator app. Once an account exists, setup SHALL no longer be reachable.

#### Scenario: Setup after first deploy
- **WHEN** no account exists and the owner opens setup with the right token
- **THEN** they can set a password, add the app by link or key, confirm one code, and receive recovery codes

#### Scenario: Setup after account exists
- **WHEN** an account exists and anyone opens setup
- **THEN** the page answers "Not found"

### Requirement: Lockout after failed attempts
After 5 failed sign-in attempts from one visitor within 15 minutes, sign-in SHALL be blocked for that visitor for 15 minutes. After 100 failures from everyone together within 15 minutes, sign-in SHALL be blocked for everyone. The owner SHALL be notified by email, at most once a day.

#### Scenario: Repeated wrong passwords
- **WHEN** a sixth attempt follows five failures within 15 minutes
- **THEN** it is refused without checking the password and an email is sent once

#### Scenario: Someone else fails
- **WHEN** another visitor has failed many times and the owner signs in correctly
- **THEN** the owner is signed in

#### Scenario: Attack from many addresses
- **WHEN** 100 attempts from different addresses failed within 15 minutes
- **THEN** the next attempt is refused, whoever makes it

### Requirement: Account page
The signed-in owner SHALL be able to change the password, connect a new authenticator app, create new recovery codes and sign out other devices. All but the last SHALL need the current password, and a wrong one SHALL count as a failed sign-in attempt. A new password or app SHALL sign out all other devices.

#### Scenario: Change the password
- **WHEN** the owner enters the current password and a new one twice
- **THEN** the new password works, and only this device stays signed in

#### Scenario: Wrong current password
- **WHEN** the current password is wrong
- **THEN** nothing on the account changes

#### Scenario: New phone
- **WHEN** the owner adds the app on a new phone and enters its code
- **THEN** codes of the new app work and codes of the old one do not

#### Scenario: New recovery codes
- **WHEN** the owner creates new recovery codes
- **THEN** ten new codes are shown once and the old ones stop working

### Requirement: Language of the app
The owner SHALL be able to switch between German and English on every page and SHALL stay on that page.

#### Scenario: Switch language
- **WHEN** the owner switches the language on the settings page
- **THEN** the settings page is shown in the other language

### Requirement: Sessions end
A session SHALL end on sign out and after 30 days without use. The owner SHALL stay signed in on the phone between visits within that time.

#### Scenario: Sign out
- **WHEN** the owner signs out
- **THEN** the session no longer works on any later request
