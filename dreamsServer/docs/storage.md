# Data and storage contract

Dreams uses JSON files rather than a database. Runtime data belongs in `dreamsServer/data/`, which must not be publicly accessible.

Initial files:

- `users.json`
- `placenames.json`

The files may be initialized as empty JSON arrays (`[]`). Missing or malformed files must be handled safely; malformed data must not be silently overwritten.

## User record

The initial user record contract is:

```json
{
  "id": 42,
  "displayName": "Example User",
  "profileImageURL": "https://example.com/profile.jpg",
  "username": "exampleuser",
  "password": "$2y$...password-hash...",
  "email": "account@example.com"
}
```

The example is illustrative. `password` must contain a PHP password hash, never a plaintext password. `email` is for authentication/account operations and must not be included in public API output.

## Placename record

```json
{
  "id": 123,
  "name": "Crystal Garden",
  "image": "https://example.com/crystal-garden.jpg",
  "description": "A peaceful experimental environment.",
  "serverlessJsonURL": "https://example.com/crystal-garden.json",
  "path": "/230,345,344/0,1,0.76,0.2",
  "authorID": 42
}
```

Field meanings:

- `id` — unique placename identifier.
- `name` — display name used in the public address.
- `image` — public thumbnail URL.
- `description` — public description.
- `serverlessJsonURL` — original serverless-world JSON URL; private/internal and never returned by the public API.
- `path` — default landing destination in the canonical path format documented in [Navigation](navigation.md).
- `authorID` — owning user's ID; used internally to enforce ownership and resolve public author details.

The manager must only allow an authenticated user to edit or delete placenames they own. The ownership check must be performed server-side for every mutation; hiding controls in the UI is not authorization.

## Public/private boundary

The public API may expose placename `id`, `name`, `image`, `description`, a generated `address`, and public author display information (`author`, `authorImage`).

It must not expose:

- `password` or `email`;
- `username` or authentication/session data;
- `authorID`;
- `serverlessJsonURL`;
- local storage paths or internal configuration.

The public `address` is generated from the Dreams base URL and URL-encoded placename name. It is not stored in the placename record.

## JSON storage implementation

The initial implementation is `app/Storage/JsonFileStore.php`.

- The store is constructed with an existing private data directory.
- Filenames are restricted to simple `name.json` forms; directory traversal is rejected.
- A missing file returns the caller's default (or an empty array through `readArray()`).
- Invalid JSON, unreadable files, and invalid stored value types raise exceptions. They are never silently replaced with empty data.
- Reads use a shared per-file lock. Writes and read-modify-write operations use an exclusive per-file lock.
- Writes are encoded with JSON error handling, written to a uniquely named temporary file in the same directory, and atomically renamed into place.
- Data and lock files are given restrictive permissions where the hosting filesystem permits.
- `modifyArray()` keeps the read-modify-write sequence inside one exclusive lock, avoiding lost updates between concurrent requests.

Run the dependency-free CLI checks from the repository root:

```sh
php dreamsServer/tests/storage.php
```

The application must still ensure that the data directory is outside the public web root. File locking and atomic replacement do not replace that deployment requirement.

## File safety requirements

The implementation must:

1. Use `flock()` (or equivalent locking) around read-modify-write operations.
2. Encode JSON with error handling; never write partial/invalid JSON.
3. Write to a temporary file in the same directory, flush/close it, then rename it over the destination.
4. Set restrictive filesystem permissions where the host permits.
5. Treat missing files separately from malformed files.
6. Avoid exposing filesystem paths or raw storage errors to clients.

Do not commit live `users.json` or `placenames.json` files to the repository.
