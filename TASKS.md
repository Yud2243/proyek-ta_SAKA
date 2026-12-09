# SAKA Hub Implementation Tasks

This checklist tracks the final CMS requirements against the current Laravel
application. Keep incomplete items open; a successful API test suite does not
mean every product requirement is complete.

## Implemented and verified

- [x] Keep Laravel and do not migrate to Astro.
- [x] Maintain only Admin and Super Admin application roles.
- [x] Provide Sanctum login, logout, and authenticated account endpoints.
- [x] Provide website-scoped product and article CRUD APIs.
- [x] Enforce website access and granular permissions in dashboard controllers
  and API endpoints.
- [x] Support Markdown batch import as draft articles and reject duplicate slugs.
- [x] Read GitHub JSON, decode content, report SHA, detect common structures, and
  redact price fields for users without price permission.
- [x] Publish catalog JSON using the latest GitHub SHA and reject stale writes.
- [x] Publish article Markdown to the configured article directory using the
  GitHub API and report deployment as unverified.
- [x] Prevent users without price permission from publishing recognized price
  fields in JSON.
- [x] Separate internal product prices from public catalog prices; public
  endpoints and previews expose only explicitly configured public prices.
- [x] Document the current API endpoints and run the complete Laravel test suite.
- [x] Add Mermaid use-case, activity/flow, login/product/article/JSON/GitHub
  sequences, class diagram, model/data dictionary, permission matrix, and
  black-box/responsive/security test plans.
- [x] Add per-website permission checkboxes to Admin account management and
  share the permission allowlist between dashboard and API validation.

## API, dashboard, and local verification

- [x] Add persistent website CRUD fields for JSON mapping, URL pattern, adapter,
  image folder, format, deployment provider, and connection status.
- [x] Add configurable JSON field mappings and preserve unknown JSON properties
  while editing mapped catalog records.
- [x] Define per-website public-price publication rules for products shared by
  multiple websites.
- [x] Add GitHub-hosted product/article image upload and enforce repository
  allowlists for every write operation.
- [x] Add article metadata/editor support for keywords, topic, intent, funnel,
  reviewer, tags, alt text, internal links, FAQ, and JSON-LD.
- [x] Add JSON-LD read/edit/validation while avoiding duplicate schemas.
- [x] Add API publication preview and confirmation, pull requests, commit history,
  and deployment checks against GitHub production status and the website domain.
- [x] Add activity filters and CSV export, including before/after values and
  publication error details.
- [x] Add archiving and restoration for Admin accounts and
  websites; retain activity history.
- [x] Complete dashboard permission-based navigation and verify mobile menu,
  searchable website selection, dark mode, and all specified viewport widths.
- [x] Add automated tests for permission revocation, mapping round-trips,
  deployment status, sensitive-price publication, and image uploads.
- [x] Record local black-box, responsive, and security verification in
  [system-design.md](docs/system-design.md#verification-results).

## Production verification

- [ ] Configure a repository-scoped `GITHUB_TOKEN` in the Laravel server
  environment and verify GitHub write, pull request, and deployment status
  against a configured test branch.
- [ ] Set the production or Vercel Preview bridge environment to an HTTPS
  SAKA Hub origin with the appropriate site key. Verify the web deployment,
  including the production session cookie settings and actual catalogue updates.
  On 9 December 2026 the public Souvenir bridge returned HTTP `404` for both
  products and articles.

## Current validation baseline

- Laravel suite on SQLite with `pdo_sqlite` enabled passed 46 tests and 1,189 assertions.
- All 4 Souvenir integration tests passed and the Vite production build succeeded.
- All migrations ran on local Laragon MySQL.
- Live localhost API and the Souvenir bridge returned 29 products and 53 articles.
- GitHub returned 28 entries in the pilot product folder and 53 in the article
  folder. Publishing used simulated responses. Live deployment remains unverified.
