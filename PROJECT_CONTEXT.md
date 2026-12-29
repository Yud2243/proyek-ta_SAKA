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
  [README.md](../README.md).

## Existing capabilities

- Session login/logout and role-aware dashboard.
- Website, user, product, and article management in the Laravel dashboard.
- Super Admin website form for GitHub owner/repository, branch, catalog/article/
  image directories, and per-repository JSON field mapping; GitHub credentials
  remain server-side.
- Website-scoped product and article API with Sanctum authentication.
- Markdown bulk import as drafts.
- Per-website Admin permissions.
- GitHub repository configuration, JSON reading, SHA-checked JSON publication,
  per-repository JSON field mapping with normalized read previews, permission-
  gated GitHub image uploads, and Markdown article publication.
- Activity logging for CMS actions.
- Product and article API key endpoints used by integrated websites.

GitHub commit success is not proof of a successful deployment. Publishing
responses intentionally report the live state as `unverified`.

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

## Current gaps

This repository is not yet a complete implementation of every item in the
final CMS requirements. In particular, deployment verification/monitoring,
GitHub pull requests and history UI, mapped catalog CRUD round-trips/adapters,
JSON-LD tooling, full activity reporting/export, and
formal responsive/security test evidence still need work. Mermaid system
diagrams and the initial model/permission/test documentation are in
[docs/system-design.md](./docs/system-design.md). See [TASKS.md](./TASKS.md)
for the tracked scope.

## Validation

Run feature tests with the configured in-memory SQLite test database:

```powershell
php artisan test
```

The latest recorded full-suite run passed 36 tests and 1,089 assertions. PHP
emitted environment warnings about extensions being loaded more than once; two
authentication tests emitted PHPUnit warnings because the workspace has no
`.env` file. These did not fail the suite.
