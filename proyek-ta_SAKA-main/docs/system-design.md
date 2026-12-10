# SAKA Hub System Design

These diagrams describe the current intended flows. Publishing currently writes
to GitHub but does not independently verify deployment.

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
    Processing --> Failed: validation or GitHub error
    CommitSucceeded --> DeploymentPending: deployment integration available
    CommitSucceeded --> Unverified: no deployment verification
    DeploymentPending --> Live: deployment verified
    DeploymentPending --> DeploymentFailed
```

The application currently implements Draft, conflict, commit success, and
unverified outcomes for the GitHub publishing APIs. Deployment monitoring and
verification remain outstanding.

## Data model and dictionary

| Entity | Current fields of interest | Notes |
| --- | --- | --- |
| User | `name`, `email`, `password`, `role`, account state | Password is stored as a hash; roles are Admin and Super Admin. |
| Website | `name`, `slug`, `domain`, `api_key`, `is_active` | API key authenticates website content API consumers. |
| Admin website access | `user_id`, `website_id`, `permissions` | Permission JSON is scoped to one Admin and one website. |
| Website repository | `owner`, `repository`, `branch`, `product_directory`, `article_directory` | GitHub token is not stored in this row. |
| Product | `name`, `slug`, `sku`, `category`, internal `price`/`price_max`, public `public_price`/`public_price_max`, `description`, `status` | Public website API and local preview expose only public-price fields. |
| Article | `title`, `slug`, `category`, `content`, `status`, `published_at`, SEO metadata | Bulk Markdown imports are draft-only. |
| Activity log | `user_id`, `action`, `subject_type`, `subject_id`, `description`, `ip_address` | Current log does not yet guarantee before/after snapshots or a dedicated deployment error field. |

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

The API checks permissions server-side. The table describes current role intent;
additional reporting and UI permission coverage remains to be verified.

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
