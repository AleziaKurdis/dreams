# cPanel deployment notes

Dreams is intended to run on ordinary cPanel hosting with PHP 8.2 or later. It does not require a database, Composer, Node.js, npm, or a build step.

These are deployment-layout guidelines for the initial foundation; the application is not yet implemented.

## Recommended layout

The safest arrangement is to keep the application and data outside the public web document root and expose only `dreamsServer/public/`.

For example:

```text
/home/ACCOUNT/
├── dreamsServer/
│   ├── app/
│   ├── config/
│   ├── data/
│   └── public/
└── public_html/          # configured to serve dreamsServer/public,
                          # or contains only the public entry point
```

The exact paths depend on the hosting account and domain/subdomain configuration. Configure the domain's document root to point to `dreamsServer/public/` when cPanel permits it.

## If the document root cannot be changed

Prefer placing `app/`, `config/`, and `data/` in a directory above `public_html/`, then expose only the public entry point and required public assets.

Do not place private JSON storage in a publicly browsable directory. The included `data/.htaccess` denial rule is defense in depth for Apache-compatible hosting; it is not a substitute for keeping private data outside the web root. Do not rely on `.htaccess` if the host uses a web server or configuration that does not honor it.

## PHP version

Select PHP 8.2 or later for the domain/subdomain in cPanel's MultiPHP Manager (or the equivalent control provided by the host).

The eventual application will use native PHP features and should not require shell access, Composer, or a compilation step.

## Permissions and configuration

- Give the PHP process read/write access to the private `data/` directory, while keeping it inaccessible to web visitors.
- Keep local secrets and host-specific settings out of Git.
- Do not make data files world-writable.
- Use HTTPS for the Dreams site and for every configured source-world JSON URL.
- Confirm that outbound HTTPS requests are permitted by the hosting provider before relying on remote JSON fetching.

## Deployment checklist for the implemented server

This checklist will be completed when the server code exists:

- [ ] Domain document root exposes only `dreamsServer/public/`.
- [ ] PHP 8.2+ is selected.
- [ ] HTTPS certificate is active.
- [ ] Private data directory is outside the web root.
- [ ] PHP can safely read and write the data directory.
- [ ] Public requests cannot download private data or configuration.
- [ ] Outbound HTTPS fetching works with TLS verification enabled.
- [ ] No database, Composer, Node.js, npm, or build process is required.
