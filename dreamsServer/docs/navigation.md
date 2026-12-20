# Navigation and JSON-provider contract

## Address model

A Dream address identifies one placename (one source world) and one landing destination.

Examples:

```text
https://dreams.example/Crystal-Garden
https://dreams.example/Crystal-Garden/230,345,344
https://dreams.example/Crystal-Garden/230,345,344/0,1,0,0
```

- With no explicit path, Dreams uses the placename's stored default `path`; if that is null, the source JSON's original default is preserved.
- A position-only URL supplies the identity quaternion `0,0,0,1`.
- With an explicit position and orientation, Dreams uses the destination supplied in the URL.
- Explicit URL destinations take precedence over the saved landing path.
- Commas are accepted in coordinate URL segments, but not in placenames.
- The placename portion must be decoded safely and resolved as a placename name. It must not be treated as a filesystem path.

## Discovery visibility

The manager's **Visible publicly in Dreams application** setting controls discovery only.

- Places with this setting disabled are excluded from `GET /api/v1/dreams`.
- Their Dream URLs remain fully functional. Anyone who knows or receives the URL can navigate to the place, just as with a publicly visible place.
- This setting is not an access-control or password-protection feature.

A place is unavailable through navigation only when its placename does not exist.

## Reserved first-level names

Place names are case-insensitive with respect to reserved application and private-directory names. The following names cannot be used as the first URL segment: `api`, `register`, `login`, `logout`, `placenames`, `account`, `assets`, `public`, `application`, `app`, `config`, `tests`, and `docs`.

This prevents place URLs from colliding with Dreams routes or directories used by the server installation. The live name-availability check, server-side creation validation, and navigation URL parser all enforce the restriction.

## Canonical path format

Paths use this structure:

```text
/<x,y,z>/<x,y,z,w>
```

The first triple is position `(x,y,z)`. Each position coordinate must be numeric and between `-16000` and `16000`, inclusive.

The second group is the orientation quaternion `(x,y,z,w)`. All four components must be finite numeric values and form a valid, non-zero quaternion. The implementation must ensure the quaternion supplied to Overte is normalized.

Reject malformed paths, missing components, non-finite values, out-of-range positions, and invalid quaternions. Do not silently substitute a different destination for an invalid explicit path.

## JSON-provider behavior

The navigation provider is not a simple HTTP redirect to the source JSON.

For each navigation request, the server must:

1. Resolve the placename.
2. Select the explicit URL destination or the placename's default path.
3. Fetch the original JSON from `serverlessJsonURL` over HTTPS.
4. Validate that the response is JSON and has the expected serverless-world structure.
5. Update `Paths["/"]` in the decoded JSON in memory with the selected destination.
6. Return the modified JSON as the HTTP response, with an appropriate JSON content type.

The original source JSON must never be modified. Do not save a transformed copy, create intermediate files, or cache a modified world document as a permanent file.

## Confirmed source structure

A representative Overte serverless-world document (`inertiaMinos.json`) stores the default landing point as a string at `Paths["/"]`, for example:

```json
"Paths": {
  "/": "/-3999.98,-4089.8,-4001.9/0,-0.0216264,0.000152732,0.999766"
}
```

The provider updates only this string in the decoded document and returns the transformed JSON. The original source is never modified.

## Remote URL safety

A placename may reference a public HTTPS JSON URL. A URL is not considered safe merely because its hostname looks public.

The fetcher must defend against SSRF:

- Accept HTTPS only.
- Resolve hostnames and reject loopback, private, link-local, multicast, and reserved IP addresses (IPv4 and IPv6).
- Validate every redirect target, or disable redirects.
- Prevent DNS-rebinding gaps by ensuring the address actually connected to is one that passed validation.
- Verify TLS certificates and hostnames.
- Apply connection and total timeouts.
- Enforce a maximum response size before decoding JSON.
- Reject non-success HTTP responses, invalid JSON, and unexpected document structure.

The provider disables redirects, pins the HTTPS connection to a validated DNS address, uses 5-second connection and 15-second total timeouts, and limits the response body to 5 MiB. It requires the PHP cURL extension.
