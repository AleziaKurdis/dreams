# Navigation and JSON-provider contract

## Address model

A Dream address identifies one placename (one source world) and one landing destination.

Examples:

```text
https://dreams.example/Crystal%20Garden
https://dreams.example/Crystal%20Garden/230,345,344/0,1,0,0
```

- With no explicit path, Dreams uses the placename's stored default `path`.
- With an explicit path, Dreams uses the destination supplied in the URL.
- The placename portion must be decoded safely and resolved as a placename name. It must not be treated as a filesystem path.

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

The sample serverless-world JSON examined during planning stores the default landing point in `Paths["/"]`. The implementation must preserve the surrounding JSON and update only the landing-point value needed for the requested destination.

Before coding the transformer, inspect a representative real Overte serverless-world JSON document and confirm the exact value shape and property names inside `Paths["/"]`. Do not guess the nested structure.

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

The exact timeout and response-size values can be selected during implementation and documented in configuration.
