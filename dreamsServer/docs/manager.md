# Dream Manager

The Dream Manager is available to signed-in users at `/placenames`.

## Placename management

A signed-in user can:

- List their own placenames.
- Create a placename with a name, description, optional thumbnail, source serverless-world JSON URL, and default landing path.
- Edit their own placenames.
- Delete their own placenames.

The manager never accepts an owner ID from the browser. The authenticated session supplies the owner ID, and the repository checks ownership again inside the locked JSON read-modify-write operation for every update or deletion.

All state-changing forms use the session CSRF token. Deletion is POST-only. A user cannot access another user's placename editor by changing the numeric ID in the URL.

## Field validation

- Name is required, up to 80 Unicode characters, and unique case-insensitively across the directory.
- Description is optional and limited to 2000 Unicode characters.
- Thumbnail URL is optional; when supplied it must use HTTPS.
- Serverless-world JSON URL is required and must use HTTPS.
- Landing path uses `/x,y,z/x,y,z,w`.
- Position values must be finite numbers between -16000 and 16000.
- Orientation must be a finite, non-zero quaternion. The repository normalizes the quaternion before storing it.

The source JSON URL is stored privately and is not exposed by the manager's public-facing HTML or future public API output. Remote URL fetching and SSRF defenses belong to the separate navigation-provider implementation; this PR does not fetch source URLs.

## Routes

- `GET /placenames` — list the signed-in user's placenames.
- `GET /placenames/new` — show the create form.
- `POST /placenames/new` — create a placename.
- `GET /placenames/{id}/edit` — show the edit form for an owned placename.
- `POST /placenames/{id}/edit` — update an owned placename.
- `POST /placenames/{id}/delete` — delete an owned placename.

Unauthenticated requests to manager routes are redirected to `/login`. Missing or non-owned records are presented as not found.

## Tests

Run from the deployed project root:

```sh
php tests/storage.php
php tests/web-session.php
php tests/placenames.php
php tests/web-routes.php
```

The route test checks route wiring and security-related structure. Also exercise create, edit, and delete in a browser after deployment.
