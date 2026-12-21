# Spec Delta

## Purpose

Keeps the private part of the app (upload, tagging, vocabulary, settings) open to the owner only.

## ADDED Requirements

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
After 5 failed sign-in attempts within 15 minutes, sign-in SHALL be blocked for 15 minutes, and the owner SHALL be notified by email.

#### Scenario: Repeated wrong passwords
- **WHEN** a sixth attempt follows five failures within 15 minutes
- **THEN** it is refused without checking the password and an email is sent once

### Requirement: Sessions end
A session SHALL end on sign out and after 30 days without use. The owner SHALL stay signed in on the phone between visits within that time.

#### Scenario: Sign out
- **WHEN** the owner signs out
- **THEN** the session no longer works on any later request
