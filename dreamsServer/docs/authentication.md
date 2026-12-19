# Web authentication

Dreams uses browser sessions for the web manager. These sessions are separate
from any future public API or Overte client credentials.

## Current implementation

`Dreams\\Security\\WebSession` provides:

- PHP password verification through the existing `UserRepository`.
- A dedicated `DREAMSSESSID` cookie with HttpOnly and SameSite=Lax attributes.
- Secure cookies when the request is directly served over HTTPS.
- Strict session mode and cookie-only session identifiers.
- Session ID rotation after successful login.
- A session-bound CSRF token and constant-time validation.
- File-locked login attempt tracking, keyed by IP address and normalized username:
  eight failed attempts are permitted in a rolling 15-minute window.
- Logout that clears session data and expires the session cookie.

## Browser routes

The public front controller currently provides:

- `GET /register` and `POST /register` — create an account and sign in.
- `GET /login` and `POST /login` — authenticate an existing account.
- `POST /logout` — end the current session (CSRF protected).
- `GET /` — public landing page or authenticated welcome page.

Registration validates the CSRF token and delegates account validation,
uniqueness checks, and password hashing to `UserRepository`. Login errors
are intentionally generic so the page does not reveal whether a username
exists. Logout is POST-only.

The current authenticated home page is a temporary welcome screen. Placename
management will be added in a later milestone.

## Integration requirements

Every state-changing browser route must:

1. Require an authenticated user.
2. Validate the submitted CSRF token with `verifyCsrfToken()`.
3. Use the authenticated user ID from `currentUser()`, never an ID supplied by
   the browser, when creating or modifying placenames.
4. Escape user-provided text when rendering HTML.

Call `start()` before sending output. Do not trust forwarded HTTPS headers unless
the deployment explicitly configures and validates a trusted reverse proxy.

## Tests

Run from the deployed Dreams project directory:

```sh
php tests/storage.php
php tests/web-session.php
php tests/web-routes.php
```

All test scripts are CLI-only and must remain inaccessible over HTTP.
