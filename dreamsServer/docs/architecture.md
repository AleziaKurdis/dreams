# Architecture

## Purpose

Dreams provides discovery and navigation for Overte serverless worlds. A serverless world is represented by a JSON document that Overte Interface can load directly; it does not require a multiplayer domain server.

Dreams introduces a stable, human-readable placename and a URL that identifies both the source world and the destination within it.

**Core principle: one URL = one world + one destination.**

## Components

### Dreams Server

The PHP server is responsible for:

1. **Dream Manager** — authenticated account management and CRUD operations for placenames.
2. **Navigation provider** — resolves a placename, fetches its original serverless-world JSON, applies the requested landing point in memory, and returns the resulting JSON to Overte.
3. **Public API** — `GET /api/dream`, exposing public discovery information for the future client application.

### Dreams Application

`dreamsApplication/` is reserved for the future Overte in-world application. It is not part of the initial server implementation and will be developed separately.

## Repository layout

```text
dreams/
├── dreamsServer/
│   ├── app/             # PHP application code (outside web root)
│   ├── config/          # Configuration; local secrets are not committed
│   ├── data/            # Private JSON storage; never publicly served
│   ├── public/          # Web document root
│   └── docs/
└── dreamsApplication/   # Reserved for the future Overte client
```

The hosting document root should point to `dreamsServer/public/`. If the hosting provider does not allow that arrangement, use the alternative deployment precautions in [cPanel deployment](deployment-cpanel.md).

## Runtime principles

- Native PHP 8.2+, HTML, CSS, and browser JavaScript.
- JSON files for persistent storage; no database.
- No Composer, Node.js, npm, Vue, or build/compilation step.
- Original world JSON is treated as read-only source material.
- A navigation response is generated dynamically; it is not written back to the source URL or to a generated intermediate file.
- Private account data, password hashes, source JSON URLs, and storage files must never be exposed by public endpoints.

## Security boundaries

- Every manager write operation must require authentication, CSRF protection, and ownership authorization.
- Passwords are stored only as hashes produced by PHP's password functions.
- User-supplied source URLs are HTTPS-only and must be checked against private, loopback, link-local, and otherwise reserved IP ranges. Redirect targets must be validated too.
- Remote fetches need connection and total timeouts, TLS certificate verification, and a strict response-size limit.
- JSON storage writes must use locking and safe replacement (write a complete temporary file, then atomically rename it where supported).

Authentication design is intentionally deferred to a later milestone. Before implementing it, inspect metaStar's existing authentication code and adapt the relevant security mechanisms rather than copying unrelated application logic.
