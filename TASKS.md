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

## Remaining product work

- [x] Add Super Admin website-form configuration for GitHub owner/repository,
  branch, catalog/article/image folders, and validated JSON field mappings.
- [ ] Add persistent website CRUD fields for URL pattern, adapter, article
  format, deployment provider, and connection status.
- [x] Configure per-repository JSON field mappings, return normalized product
  previews, and preserve unknown properties in the original JSON response.
- [ ] Use those mappings for product CRUD round-trips and publish only mapped
  changes while retaining unknown repository properties.
- [ ] Define per-website public-price publication rules for products shared by
  multiple websites.
- [x] Add permission-gated GitHub image upload and restrict product JSON,
  article Markdown, and image writes to their configured repository folders.
- [ ] Add article metadata/editor support for keywords, topic, intent, funnel,
  reviewer, tags, alt text, internal links, FAQ, and JSON-LD.
- [ ] Add JSON-LD read/edit/validation while avoiding duplicate schemas.
- [ ] Add publication preview/confirmation, PR creation, commit history, and
  deployment status monitoring; verify production independently of commit
  success.
- [ ] Add activity filters and CSV export, including before/after values and
  publication error details.
- [ ] Review soft deletion/deactivation semantics for Admin accounts and
  websites; retain activity history.
- [ ] Complete dashboard permission-based navigation and verify mobile drawer,
  searchable website selection, dark mode, and all specified viewport widths.
- [ ] Add automated tests for permission revocation, mapping round-trips,
  deployment status, sensitive-price publication, and image uploads.
- [ ] Complete formal black-box, responsive, and security test reports.
- [ ] Execute and record the responsive, black-box, and security verification
  plans in `docs/system-design.md`.

## Current validation baseline

- `php artisan test`: 36 passed, 1,089 assertions.
- Pint passed for the modified website/repository controllers, model, and tests.
- No production GitHub credentials or deployment verification were used in
  tests.
