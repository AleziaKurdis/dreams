# cPanel deployment

Dreams runs on PHP 8.2+ with native PHP, HTML, CSS, JavaScript, and JSON-file
storage. It does not require a database, Composer, Node.js, npm, or a build
step.

## Supported layout

Dreams supports the same project-root document-root arrangement used by
metaStar. The complete `dreamsServer/` directory can live directly in the
subdomain's document root:

```text
/home/ACCOUNT/public_html/dreams/   # document root for dreams.example.com
├── .htaccess
├── app/
├── bin/
├── certificates/
├── config/
├── data/
├── docs/
├── public/
│   ├── .htaccess
│   └── index.php
├── tests/
└── logo.png
```

The project-root `.htaccess` internally forwards web requests into `public/`.
Visitors use the domain root and clean paths; they do not include `/public/`
in URLs. The `public/.htaccess` file serves existing public assets and routes
application paths to `public/index.php`.

Private directories (`app`, `bin`, `certificates`, `config`, `data`,
`docs`, and `tests`) are explicitly denied by the root rewrite rules.
The public-level rules repeat the directory protection as defense in depth.
Keep local secrets and JSON data in their designated private directories.

## Existing cPanel configuration

When deploying the root `.htaccess`, preserve any hosting-specific directives
already present in your current file. In particular, retain cPanel PHP handler
directives that select PHP 8.2 (for example, an `AddHandler` line). Merge those
directives with the Dreams rewrite rules; do not replace them.

Select PHP 8.2 or later for the subdomain in cPanel MultiPHP Manager. If shell
access is available, check the CLI version separately with `php -v`; the CLI
binary may use a different PHP version from the website.

## Tests

Test scripts are command-line tools and must not be exposed through the
website. Run them from the project directory:

```sh
php tests/storage.php
php tests/web-session.php
php tests/navigation.php
php tests/placenames.php
php tests/web-routes.php
```

If the host's default CLI PHP is older than 8.2, use the provider's PHP 8.2
CLI binary if one is available. Confirm with `php -v` before running tests.

## Permissions and security

- Give PHP read/write access to `data/`; do not make it world-writable.
- Keep local secrets and host-specific settings out of Git.
- Use HTTPS for the Dreams site and every configured source-world JSON URL.
- Outbound source-world fetching must validate TLS certificates and must not
  allow requests to private or reserved network addresses.
- The root and public `.htaccess` rules require Apache-compatible
  `mod_rewrite` and `.htaccess` overrides to be enabled by the host.
- The included `data/.htaccess` remains defense in depth, not the only
  protection for private storage.
