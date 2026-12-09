# SAKA Hub System Design

The CMS tracks GitHub commits and pull requests. Production verification also
requires a deployment for the same commit and the website's HTTPS host.

## Actors and use cases

```mermaid
flowchart LR
    Admin[Admin] --> Login[Login / Logout]
    Admin --> Browse[View assigned websites]
    Admin --> Catalog[Read and manage catalog]
    Admin --> Articles[Read and manage articles]
    Admin --> Import[Import Markdown]
    Admin --> Publish[Publish with permission]
    Admin --> OwnActivity[View own permitted activity]
    SuperAdmin[Super Admin] --> AllAdmin[All Admin use cases]
    SuperAdmin --> Websites[Manage websites]
    SuperAdmin --> Accounts[Manage Admin accounts]
    SuperAdmin --> Permissions[Configure per-website permissions]
    SuperAdmin --> Monitor[Monitor activity and publications]
    SuperAdmin --> Repositories[Configure GitHub repositories]
```

## Login activity

```mermaid
flowchart TD
    Start([Start]) --> Login[Enter username and password]
    Login --> Validate{Credentials valid and account active?}
    Validate -- No --> Error[Show login error]
    Error --> Login
    Validate -- Yes --> Role{Role}
    Role -- Admin --> AdminDash[Admin dashboard: assigned websites]
    Role -- Super Admin --> SuperDash[Super Admin dashboard: all websites]
    AdminDash --> Logout[Logout]
    SuperDash --> Logout
    Logout --> End([End])
```

## Login sequence

```mermaid
sequenceDiagram
    actor User
    participant Browser
    participant Laravel as Laravel Auth
    participant DB as Database
    User->>Browser: Submit username and password
    Browser->>Laravel: POST /login over HTTPS
    Laravel->>DB: Find active account
    DB-->>Laravel: Account and password hash
    Laravel->>Laravel: Verify password hash and apply throttling
    alt Invalid credentials
        Laravel-->>Browser: Validation error
        Browser-->>User: Show error and remain on login
    else Valid credentials
        Laravel->>Laravel: Regenerate session ID
        Laravel-->>Browser: HttpOnly session cookie + redirect
        Browser-->>User: Role-specific dashboard
    end
```

## End-to-end activity flow

```mermaid
flowchart TD
    Start([Mulai]) --> Auth[Login]
    Auth --> Valid{Akun valid?}
    Valid -- Tidak --> AuthError[Tampilkan error] --> Auth
    Valid -- Ya --> Role{Admin atau Super Admin?}
    Role -- Admin --> Assigned[Daftar website berizin]
    Role -- Super Admin --> AllSites[Seluruh website aktif]
    Assigned --> Select[Pilih website]
    AllSites --> Select
    Select --> Work[Pilih baca data, kelola konten, atau pengaturan]
    Work --> Draft[Simpan draft / siapkan perubahan]
    Draft --> Preview[Validasi dan preview perubahan]
    Preview --> Confirm{Pengguna berizin mengonfirmasi?}
    Confirm -- Tidak --> Work
    Confirm -- Ya --> GitHub[Commit melalui GitHub API]
    GitHub --> Status[Catat aktivitas dan status commit]
    Status --> Return[Kembali ke dashboard]
    Return --> Continue{Lanjut mengelola?}
    Continue -- Ya --> Select
    Continue -- Tidak --> Logout[Logout]
    Logout --> End([Selesai])
```

## JSON Reader sequence

```mermaid
sequenceDiagram
    actor User
    participant UI as Dashboard
    participant API as Laravel API
    participant GitHub as GitHub Contents API
    User->>UI: Select website and JSON path
    UI->>API: GET repository/json
    API->>API: Authenticate and authorize website + read_json
    API->>GitHub: Read configured repository file
    GitHub-->>API: Base64 content and SHA
    API->>API: Decode, parse, detect structure, redact prices as needed
    API-->>UI: Parsed content, mapping hint, SHA, safe raw preview
    UI-->>User: Render table/tree and refresh timestamp
```

## Product CRUD sequence

```mermaid
sequenceDiagram
    actor Admin
    participant UI as Dashboard
    participant API as Laravel API
    participant DB as Database
    Admin->>UI: Create or update product
    UI->>API: Send website-scoped request
    API->>API: Authenticate, authorize permission, validate fields
    API->>DB: Save product and website relation
    API->>DB: Record activity
    DB-->>API: Saved product
    API-->>UI: Return permission-filtered product data
    UI-->>Admin: Show saved result
```

## Article CRUD sequence

```mermaid
sequenceDiagram
    actor Admin
    participant UI as Dashboard
    participant API as Laravel API
    participant DB as Database
    Admin->>UI: Create, edit, or import Markdown
    UI->>API: Send website-scoped article request
    API->>API: Authenticate, authorize, validate, check slug
    API->>DB: Save draft/article and website relation
    API->>DB: Record activity
    DB-->>API: Saved article
    API-->>UI: Return article data
    UI-->>Admin: Show saved result and preview
```

## GitHub publishing sequence

```mermaid
sequenceDiagram
    actor User
    participant UI as Dashboard
    participant API as Laravel API
    participant GitHub as GitHub Contents API
    User->>UI: Confirm publish
    UI->>API: Publish request with expected SHA
    API->>API: Authenticate, authorize, validate payload/path
    API->>GitHub: Read current file and SHA
    GitHub-->>API: Current SHA or not found
    API->>API: Reject stale SHA with conflict
    API->>GitHub: Write content using latest SHA
    GitHub-->>API: File SHA and commit SHA
    API->>API: Record activity; set live status unverified
    API-->>UI: Commit succeeded, deployment not verified
    UI-->>User: Show publication state
```

## Core class relationship sketch

```mermaid
classDiagram
    class User {
      +role
      +isSuperAdmin()
      +hasWebsitePermission(website, permission)
    }
    class Website {
      +name
      +slug
      +domain
      +is_active
    }
    class Product {
      +name
      +slug
      +price
      +price_max
      +status
    }
    class Article {
      +title
      +slug
      +content
      +status
    }
    class WebsiteRepository {
      +owner
      +repository
      +branch
      +product_directory
      +article_directory
    }
    class ActivityLog {
      +user_id
      +action
      +subject_type
      +subject_id
      +description
    }
    User "0..*" -- "0..*" Website : per-site permissions
    Website "0..*" -- "0..*" Product : catalog
    Website "0..*" -- "0..*" Article : content
    Website "1" -- "0..1" WebsiteRepository : repository config
    User "1" -- "0..*" ActivityLog : performs
```

## Publication state

```mermaid
stateDiagram-v2
    [*] --> Draft
    Draft --> AwaitingConfirmation
    AwaitingConfirmation --> Processing
    Processing --> Conflict: stale SHA
    Processing --> CommitSucceeded: GitHub accepts commit
    Processing --> PullRequestOpen: GitHub accepts pull request
    Processing --> Failed: validation or GitHub error
    PullRequestOpen --> DeploymentPending: pull request merged
    CommitSucceeded --> DeploymentPending: deployment integration available
    CommitSucceeded --> Unverified: no deployment verification
    DeploymentPending --> Live: deployment verified
    DeploymentPending --> DeploymentFailed
```

The API records GitHub commit and pull request status. Deployment polling
compares the commit or merge SHA with the configured website host. The
operator can refresh deployment status from the publication history.

## Data model and dictionary

| Entity | Current fields of interest | Notes |
| --- | --- | --- |
| User | `name`, `email`, `password`, `role`, `deleted_at` | Archiving revokes API tokens and preserves activity history. |
| Website | `name`, `slug`, `domain`, `api_key`, `is_active`, `deleted_at` | The site key authenticates catalogue consumers. Archived sites preserve content associations. |
| Admin website access | `user_id`, `website_id`, `permissions` | Permission JSON is scoped to one Admin and one website. |
| Website repository | `owner`, `repository`, `branch`, directory settings, `catalog_mapping`, `url_pattern`, `adapter`, `content_format`, `deployment_provider`, connection state | The GitHub token is server configuration. |
| Product | `name`, `slug`, `sku`, `category`, internal `price`/`price_max`, public `public_price`/`public_price_max`, `description`, `status` | The product-website association can inherit, hide, or override the public price. |
| Article | `title`, `slug`, `category`, `content`, `status`, `published_at`, `editorial_metadata` | Markdown imports create drafts. Public responses expose selected metadata fields. |
| Activity log | `user_id`, `website_id`, `action`, `subject_type`, `subject_id`, `description`, `before_values`, `after_values` | Snapshots use an allowlist. Publication errors appear in activity and publication history. |
| Content publication | `website_id`, `user_id`, repo identity, file path, file/commit/merge SHA, pull request number, publication state, live state, last check, error | Reviewed from publication history. Failed requests preserve recovery details when GitHub created a branch. |

### Permission matrix

| Operation | Admin | Super Admin |
| --- | --- | --- |
| View website | Only when granted | All active websites |
| Read catalog / JSON | Requires per-website permission | Allowed |
| Create, update, delete product | Requires matching per-website permission | Allowed |
| View or update prices | Requires matching per-website permission | Allowed |
| Read, create, update, delete article | Requires matching per-website permission | Allowed |
| Import Markdown | Requires `import_markdown` | Allowed |
| Publish catalog/article | Requires matching publish permission | Allowed |
| Configure repository | Not allowed | Allowed |
| Grant/revoke website permissions | Not allowed | Allowed |
| Manage accounts and websites | Not allowed | Allowed |
| View activity | Own permitted activity | All activity |

The API checks permissions server-side. Dashboard links reflect the account's
permissions, and the target routes enforce access independently.

## Black-box test cases

These are required test scenarios, not a claim that every case has been run.

| ID | Scenario | Expected result |
| --- | --- | --- |
| BB-01 | Login with valid active account | Session established and role-specific dashboard shown |
| BB-02 | Login with wrong password | Error shown; account existence is not disclosed |
| BB-03 | Admin reads unassigned website | Request denied without exposing website content |
| BB-04 | Admin uses endpoint without operation permission | HTTP 403 |
| BB-05 | Invalid JSON payload submitted | HTTP 422; no GitHub write |
| BB-06 | Stale GitHub SHA submitted | HTTP 409; no content overwritten |
| BB-07 | User without price permission reads or publishes price fields | Fields hidden or write rejected |
| BB-08 | GitHub commit succeeds but deployment is not verified | Response does not claim live success |
| BB-09 | Duplicate article slug imported | Import rejected and duplicate not created |
| BB-10 | API key is invalid or website inactive | Website content endpoint returns an error |

## Responsive and security verification plan

Responsive viewport targets: 360, 375, 390, 640, 768, 1024, 1280, 1440, and
1920 CSS pixels. Verify no horizontal overflow, usable touch targets, accessible
mobile navigation, scrollable or card-based tables, single-column mobile forms,
and in-viewport dialogs. Record screenshots/results before marking this plan
complete.

Security checks must cover password hashing, session ID regeneration, CSRF
protection for session-based forms, login throttling, HttpOnly/Secure/SameSite
cookie settings in deployment, server-only GitHub token use, website and
permission authorization on every API operation, path allowlists, SHA conflict
handling, and redaction of sensitive price fields from responses and logs.

## Verification results

Local verification on 9 December 2026 used PHP 8.1 on Laragon, MySQL for HTTP
requests, SQLite for feature tests, and Chrome for responsive checks.

| Area | Observed result |
| --- | --- |
| Login and logout | HTTP login accepted valid credentials, rejected invalid credentials with 422, and returned 401 after token revocation. Login throttling returned 429 on repeated requests. |
| Website access | HTTP tests confirmed 404 for unassigned sites, 403 for operations lacking permission, and revocation effective on an already-issued token. |
| Catalogue lifecycle | HTTP requests created and published temporary product and article records, confirmed draft exclusion and public price filtering, and removed the records. Pilot catalogue and bridge returned 29 products and 53 articles through MySQL. |
| GitHub read | Live folder check returned 28 product files and 53 article files in the configured pilot repo. |
| Public pilot | The deployed Souvenir domain returned HTTP 404 for both catalogue bridge endpoints. The local bridge returned 200 for both using the active Laravel API. |
| GitHub write and deployment | Simulated responses covered invalid and stale payloads, preservation of unmapped JSON, protected price fields, image retry, confirmed pull requests, and production status verification for the matching SHA and host. Write credentials and a deployed HTTPS backend remain required for the production check. |
| Markdown and structured data | Feature tests verified duplicate-slug rejection, duplicate JSON-LD rejection, and omission of private editorial fields from public responses. |
| Session and CORS | Browser login and logout worked with CSRF. A request without CSRF returned 419. The local session cookie used HttpOnly and SameSite=Lax. The pilot origin received 204 for a CORS preflight. Secure cookie flags remain part of the HTTPS deployment check. |
| Responsive layout | Dashboard, product list, article editor, repository settings, and activity history fit at 360, 375, 390, 640, 768, 1024, 1280, 1440, and 1920 px. Search, mobile menu, Escape and focus return, and persistent dark mode were exercised in Chrome. |
| Regression suite | 46 Laravel tests and 1,189 assertions, 4 JavaScript integration tests, and the Vite production build succeeded. |
