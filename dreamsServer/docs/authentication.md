# Web authentication

Dreams uses browser sessions for the web manager. These sessions are separate
from any future public API or Overte client credentials.

## Current implementation

`Dreams\Security\WebSession` provides:

- PHP password verification through the existing `UserRepository`.
- A dedicated `DREAMSSESSID` cookie with HttpOnly and SameSite=Lax attributes.
- Secure cookies when the request is directly served over HTTPS.
- Strict session mode and cookie-only session identifiers.
- Session ID rotation after successful login.
- A session-bound CSRF token and constant-time validation.
- File-locked login attempt tracking, keyed by IP address and normalized username:
  eight failed attempts are permitted in a rolling 15-minute window.
- Logout that clears session data and expires the session cookie.

The login attempt state is stored in the private `login_attempts.json` file
through `JsonFileStore`. It must remain in the private data directory.

## Integration requirements

Every state-changing browser route must:

1. Require an authenticated user.
2. Validate the submitted CSRF token with `verifyCsrfToken()`.
3. Use the authenticated user ID from `currentUser()`, never an ID supplied by
   the browser, when creating or modifying placenames.
4. Escape user-provided text when rendering HTML.

Call `start()` before sending output. Do not trust forwarded HTTPS headers unless
the deployment explicitly configures and validates a trusted reverse proxy.

## Test

Run:

```sh
php dreamsServer/tests/web-session.php
```

Expected output:

`All Dreams web session tests passed.`

The next implementation step is to connect this service to registration, login,
logout, and the authenticated Dream Manager pages.
