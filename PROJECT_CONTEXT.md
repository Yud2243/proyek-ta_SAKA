# SAKA Hub Project Context

## Project purpose

SAKA Hub is a Laravel-based CMS for managing content across multiple SAKA
websites from one dashboard. The implementation uses Laravel 10, PHP, Blade,
Tailwind CSS, MySQL, Sanctum, and GitHub REST Contents API integration.

The user explicitly requested **not to use Astro**. Keep the existing Laravel
architecture; do not introduce Astro or replace the current application stack.

## Roles and access

- **Super Admin** can manage all active websites, user accounts, and per-website
  Admin permissions.
- **Admin** can access only websites granted to that account. API operations
  enforce permissions on the server.
- The Laravel dashboard also filters product/article lists and checks each
  site's read, create, update, delete, publish, upload, and price permissions.
  Super Admin retains access across active websites.
- Permission keys and API behavior are documented in the API section of
  [README.md](./README.md).

## Existing capabilities

- Session login/logout and role-aware dashboard.
- Website, user, product, and article management in the Laravel dashboard.
- Website-scoped product and article API with Sanctum authentication.
- Markdown bulk import as drafts.
- Per-website Admin permissions.
- GitHub repository configuration, JSON reading, SHA-checked JSON publication,
  and Markdown article publication.
- Activity logging for CMS actions.
- Product and article API key endpoints used by integrated websites.

Publication stores its GitHub commit or pull request separately from deployment
status. A production status check uses the commit or merge SHA and requires a
successful GitHub deployment for the site's HTTPS host.

## Security notes

- Keep `GITHUB_TOKEN` in server environment configuration only.
- Do not expose GitHub credentials in browser responses, source-controlled
  environment files, or logs.
- Admin access and sensitive-price permissions must be checked in backend
  controllers and middleware.
- Publishing JSON is restricted to the configured catalog directory and checks
  the latest file SHA before writing.
- An Admin without price-view permission cannot read or publish JSON containing
  recognized price fields (`price`, `price_max`, `internal_price`,
  `price_internal`, `cost_price`, or `purchase_price`).
- Product `price`/`price_max` are internal. Public website APIs and local public
  previews use separate `public_price`/`public_price_max` fields only; the new
  migration deliberately does not copy existing prices.

## Deployment handoff

Local Laravel and the pilot bridge pass end-to-end checks. GitHub reads for the
pilot were verified against the repository. GitHub writes and production status
were validated with simulated API responses. The active local environment has no
`GITHUB_TOKEN`, and the public pilot still requires a deployed HTTPS Laravel
origin. See [TASKS.md](./TASKS.md) and the verification results in
[docs/system-design.md](./docs/system-design.md).

## Validation

Run feature tests with the configured in-memory SQLite test database:

```powershell
php artisan test
```

The latest recorded run passed 46 tests and 1,189 assertions. With Laragon PHP
on Windows, run PHPUnit directly with `-d extension=pdo_sqlite` when SQLite is
disabled in the local PHP configuration. The CLI reports a warning about the
unavailable Firebird extension while running the suite.
