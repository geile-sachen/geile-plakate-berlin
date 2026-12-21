# 0012. Security baseline

- Status: Accepted
- Date: 2026-12-21
- Decided by: etarak-36

## Context

Realistic threats are automated bots scanning for known holes, a stolen password, and a leaked API
key used to run up a bill. A targeted attack is unlikely.

## Decision

- **Accounts**: two-factor login on the hosting account, the domain registrar, GitHub, OpenRouter, Pixelfed and
  email. The app's own login uses two-factor (authenticator app or passkey) and locks after repeated
  failed attempts.
- **Secrets**: API keys in a config file outside the public web folder, never in Git. The OpenRouter
  key has a monthly limit; the Pixelfed token may only post.
- **Uploads**: checked to be real images by their content. Every copy that is shown or sent to the AI is
  decoded and re-encoded with PHP's GD library (updated 2026-12-21: ImageMagick is not available on the
  hosting), which also strips GPS and all other metadata. Originals are kept unchanged and private.
  Random file names, in a folder where the server never executes code.
- **Web basics**: prepared SQL statements, output escaping, CSRF tokens, HTTPS only, strict security
  headers.
- **AI input**: model output is parsed into a fixed format and reviewed; the model cannot act.
- **Updates**: a supported PHP version, few libraries, GitHub security alerts; one dedicated FTP user,
  FTPS only.
- **Backups**: the host's daily backups plus a monthly export of all photos and data to a second place,
  and one test restore.
- **Visitor privacy**: no trackers, fonts served locally, short server logs.

## Consequences

- Every code change gets a security review before it goes live.
