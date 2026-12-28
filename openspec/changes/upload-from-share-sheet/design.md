# Design

- **Request.** `POST /shortcut/upload`, one form per photo: `key` (text), `original` (file) and optionally `jpeg` (file). The
  answer is plain text, so the shortcut can show it without taking it apart. Without a language cookie it is German.
- **JPEG from the phone.** GD cannot read HEIC, and the iPhone may send a Live Photo as a video. So the
  shortcut converts each photo to a JPEG in full size with its metadata and sends that as the original. A photo that was also uploaded in the browser as HEIC is then not recognised by its checksum.
- **Optional second file.** The server also accepts a HEIC original together with a JPEG version in `jpeg`. The first
  version of the guide used this; it does not work for Live Photos.
- **Key.** 32 random bytes, shown once. The table `upload_keys` holds one SHA-256 hash per user, and is left out of
  the backup. The key travels in the form body, not in the address, so it does not reach server logs. Guessing
  it is not realistic, so wrong keys do not count towards the sign-in lockout, which could otherwise lock the
  owner out.
- **No CSRF token.** The key is the only credential of this address; cookies are ignored.
- **Colours.** iPhone photos use the colour space Display P3, and GD drops the profile that says so, which makes
  them look pale. The browser converts by itself; on the server `gd_to_srgb()` does it from the profile's
  primaries, after shrinking to 2,500 px (about half a second).
- **Not chosen.** A ready-made shortcut file: Apple only imports files signed on a Mac.
