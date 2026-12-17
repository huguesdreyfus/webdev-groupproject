# Working Documentation

## Roles and their privileges

There are three roles currently: `admin`, `librarian`, and `patron`. They must be referred to in the code as `ROLE_ADMIN`, `ROLE_STAFF`, and `ROLE_CUSTOMER`, which are defined once in `whitelists.php`. If a role name changes in the database, it only needs to be updated in that file.

Below is the privilege matrix across the library workflows.

| Type | Privilege | Admin | Librarian | Patron |
| :--- | :--- | :---: | :---: | :---: |
| Users | Manage admins | ✓ | | |
| | Manage librarians | ✓ | | |
| | Manage patrons | ✓ | ✓ | |
| Day-to-day | Manage cards | ✓ | ✓ | |
| | Manage loans (`api_loans.php` return, `loans.php`) | ✓ | ✓ | |
| | Manage reservations *(schema-ready)* | ✓ | ✓ | |
| | Manage fines *(schema-ready)* | ✓ | ✓ | |
| Circulation | Place loan (`checkout` — own for patron, any patron for staff/admin) | ✓ | ✓ | ✓ |
| | Renew loan (`renew` — enforced via `renew_loan()`) | ✓ | ✓ | ✓ |
| | Return loan (`return`) | ✓ | ✓ | |
| | Place reservation *(schema-ready)* | | ✓ | ✓ |
| | View loans (`my_loans.php` / `api_loans.php`, own only for patron) | ✓ | ✓ | ✓ |
| Catalogue & Items | Browse catalogue & view details (`index.php`, `details.php`, `GET` API) | ✓ | ✓ | ✓ *(also public/guest)* |
| | Create / update / delete publications (`create.php`, `edit.php`, `delete.php`, API) | ✓ | ✓ | |
| | Create / update / delete physical items (`edit.php`, `api_items.php`) | ✓ | ✓ | |
| | Add / remove authorship links (`edit.php`, `api_authorship.php`) | ✓ | ✓ | |

## Database `db_library`

The schema is stored in `assets/sql/db_library.sql`, with collection data in `assets/sql/seed.sql` and demo patron/card/loan records in `seed_demo.sql`.

Quick visual overview of the tables in the database (arrows point to the foreign key's origin):

```text
publisher ← publication ← authorship ⟶ creator
                 ↑    ↖
  fine ⟶ loan ⟶ item   reservation
             ↘        ↙
library_card ⟶ person ← account
```

### Metadata tables
- **`authorship`** — `publication_id` (FK), `creator_id` (FK), `role` `ENUM('author', 'editor', 'translator', 'illustrator', 'director', 'actor', 'performer', 'composer', 'other')`, `position`
- **`creator`** — `id`, `first_name`, `last_name`, `year_of_birth`, `year_of_death`, `created_at`, `updated_at`
- **`publication`** — `id`, `title`, `media_type` `ENUM('book', 'magazine', 'cd', 'dvd', 'vinyl', 'poster', 'multimedia', 'other')`, `year`, `publisher_id` (FK), `isbn`, `language`, `description`, `cover_image_url`, `page_count`, `created_at`, `updated_at`
- **`publisher`** — `id`, `name`, `created_at`, `updated_at`

### Item-related tables
- **`fine`** — `id`, `loan_id` (FK), `amount`, `issued_at`, `paid_at`
- **`loan`** — `id`, `person_id` (FK), `item_id` (FK), `out_date`, `due_date`, `in_date`, `renewal_coount`, `created_at`, `open_item_id` (`VIRTUAL GENERATED`)
- **`item`** — `id`, `publication_id` (FK), `barcode`, `acquisition_date`, `item_condition` `ENUM('new', 'good', 'average', 'bad')`, `status` `ENUM('in_circulation', 'in_repair', 'lost', 'withdrawn')`, `location`, `created_at`, `updated_at`
- **`reservation`** — `id`, `person_id` (FK), `publication_id` (FK), `created_at`, `status` `ENUM('pending', 'ready', 'fulfilled', 'cancelled', 'expired')`, `live_flag` (`VIRTUAL GENERATED`)

### People-related tables
- **`library_card`** — `id`, `person_id` (FK), `issued_at`, `expires_at`, `status` `ENUM('active', 'lost', 'expired', 'revoked')`, `active_person_id` (`VIRTUAL GENERATED`)
- **`person`** — `id`, `first_name`, `last_name`, `email`, `phone`, `address_line1`, `address_line2`, `city`, `postal_code`, `country`, `status` `ENUM('active', 'suspended', 'expired')`, `created_at`, `updated_at`, `deleted_at`
- **`account`** — `person_id` (FK), `password_hash`, `role` `ENUM('patron', 'librarian', 'admin') DEFAULT 'patron'`, `email_verified_at`, `last_login_at`, `failed_attempts`, `locked_until`, `created_at`

### Design Notes & Business Rules
- **`publication` vs. `item` (1:N):** Shared bibliographic metadata is stored once in `publication`, while each physical copy has its own row in `item` with a unique `barcode`, shelf `location`, `item_condition`, and `status`.
- **`authorship` (M:N):** Links `publication` and `creator` with a `role` and ordering `position`, supporting multiple contributors per title and multiple titles per contributor.
- **Dynamic availability:** Open loans are checked dynamically (`SELECT COUNT(*) FROM loan l WHERE l.item_id = i.id AND l.in_date IS NULL` for `is_on_loan` in the API, and circulation helpers in `loans_helpers.php`) rather than storing a static availability counter.
- **Loan eligibility:** Checked server-side by `loans_helpers.php` (`checkout_loan()`); requires an eligible active borrower/card, an `in_circulation` item, and no existing open loan (`in_date IS NULL` / `open_item_id`).
- **Virtual generated columns:** `open_item_id` (`loan`), `live_flag` (`reservation`), and `active_person_id` (`library_card`) enforce uniqueness on open loans, live reservations, and active library cards.
- **Account & user lifecycle fields:** `person.deleted_at` supports soft deletion history, and `account.failed_attempts` / `account.locked_until` support login attempt tracking.

## Use and perimeter of the API

The active endpoints inside `api/` form an **internal JSON API** consumed by the web application via `assets/js/api.js` (not a third-party external public API).

### Client Helper (`assets/js/api.js`) & Security Controls
All four active endpoints require `../auth.php` and `../config.php` and use `json_ok()`, `json_fail()`, and `json_body()`:
- **CSRF Protection:** Every active endpoint calls `csrf_check()`. `apiFetch()` reads `<meta name="csrf-token">` and attaches `X-CSRF-Token` on non-`GET`, `HEAD`, and `OPTIONS` requests.
- **Session & Role-Based Access:** Same-origin session cookies are sent (`credentials: 'same-origin'`), and HTTP `401` responses trigger a redirect to `login.php?expired=1`. Write operations require `require_staff_or_admin()` on catalogue/item/authorship endpoints; `api_loans.php` enforces `require_login()` for all methods, anti-IDOR scoping (`$_SESSION['user_id']` for patrons), and `require_staff_or_admin()` for `return`. - **SQL Injection Prevention:** All queries use prepared statements (`$conn->prepare()` + `bind_param()`).
- **Input & Whitelist Validation:** `media_type`, `item_condition`, `status`, `role`, `scope`, and `sort` are validated strictly against allowlists (`PUBLICATION_TYPES`, `ITEM_CONDITIONS`, `ITEM_STATUSES`, `AUTHORSHIP_ROLES`, plus local arrays in `api_loans.php`).
- **Transaction Safety & Constraint Errors:** `api_authorship.php` wraps creator creation + authorship insertion in a DB transaction. Duplicate keys (`1062`) return `409 Conflict`, foreign key misses (`1452`) return `404` (in `api_items.php` and `api_authorship.php`), and unsupported HTTP methods return `405`.

### Active Endpoints

| Endpoint | Methods | Auth (`GET`) | Auth (Writes) | CSRF |
| :--- | :--- | :--- | :--- | :---: |
| `api/api_publications.php` | `GET`, `POST`, `PUT`, `PATCH`, `DELETE` | Public | `require_staff_or_admin()` | `csrf_check()` |
| `api/api_items.php` | `GET`, `POST`, `PUT`, `PATCH`, `DELETE` | Public | `require_staff_or_admin()` | `csrf_check()` |
| `api/api_authorship.php` | `GET`, `POST`, `DELETE` | Public | `require_staff_or_admin()` | `csrf_check()` |
| `api/api_loans.php` | `GET`, `POST` | `require_login()` (anti-IDOR) | `require_login()` (`return` requires staff/admin) | `csrf_check()` |

---

#### 1. `api/api_publications.php`
- **`GET ?id=<int>`** — Returns a single publication (`p.*`, `publisher_name`) with nested `authors` (ordered by `position ASC`) and `items` (each including `is_on_loan`). Errors: `404`.
- **`GET ?q=&media_type=&page=1&per_page=10`** — Searches `title`, `isbn`, `publisher.name`, and creator full name; filters by `media_type` (`PUBLICATION_TYPES`); clamps `per_page` to `1–50`. Returns `{ items: [...], pagination: { page, per_page, total, total_pages } }`, where each item includes `creators`, `total_copies`, and `circulation_copies`.
- **`POST`** *(staff/admin)* — JSON body: `title` (required, max 255), `media_type` (default `'book'`, in `PUBLICATION_TYPES`), optional `year`, `publisher_id`, `isbn`, `language`, `description`, `page_count`. Returns `201` `{ id, message }`. Errors: `400`, `409` (duplicate ISBN), `500`.
- **`PUT` / `PATCH`** *(staff/admin)* — Target via `?id=` or body `id`. Partial update preserving existing column values for omitted fields. Returns `200` `{ id, message }`. Errors: `400`, `404`, `409` (duplicate ISBN), `500`.
- **`DELETE`** *(staff/admin)* — Target via `?id=` or JSON body `id`. Returns `200` `{ id, message }`. Errors: `400`, `404`, `409` (related items, loans, or reservations exist).

#### 2. `api/api_items.php`
- **`GET ?id=<int>`** — Returns a single item with `publication_title` and `is_on_loan`. Errors: `404`.
- **`GET ?publication_id=<int>`** — Returns all items for a publication (ordered by `id ASC`) with `is_on_loan`.
- **`GET`** — Returns all items with `publication_title` and `is_on_loan`.
- **`POST`** *(staff/admin)* — JSON body: `publication_id` (required), `barcode` (required), optional `acquisition_date` (default today `Y-m-d`), `item_condition` (default `'new'`, in `ITEM_CONDITIONS`), `status` (default `'in_circulation'`, in `ITEM_STATUSES`), `location` (nullable). Returns `201` `{ id, message }`. Errors: `400`, `404` (publication not found), `409` (duplicate barcode), `500`.
- **`PUT` / `PATCH`** *(staff/admin)* — Target via `?id=` or body `id`. Partial update for `barcode`, `item_condition`, `status`, and `location`. Returns `200` `{ id, message }`. Errors: `400`, `404`, `409` (duplicate barcode), `500`.
- **`DELETE`** *(staff/admin)* — Target via `?id=` or JSON body `id`. Returns `200` `{ id, message }`. Errors: `400`, `404`, `409` (loan or reservation history exists).

#### 3. `api/api_authorship.php`
- **`GET ?publication_id=<int>`** — Required `publication_id`. Returns array of `{ publication_id, creator_id, role, position, first_name, last_name, full_name }` ordered by `position ASC`. Errors: `400`.
- **`POST`** *(staff/admin)* — JSON body: `publication_id` (required), either `creator_id` (`> 0`) or `last_name` (non-empty, with optional `first_name` to create a new `creator` row inside a transaction), `role` (default `'author'`, in `AUTHORSHIP_ROLES`), optional `position` (auto-incremented as `MAX(position) + 1` when omitted/`<= 0`). Returns `201` `{ publication_id, creator_id, role, position, message }`. Errors: `400`, `404` (publication or creator not found), `409` (duplicate `(publication_id, creator_id, role)`), `500`.
- **`DELETE`** *(staff/admin)* — Parameters via query string and/or JSON body: `publication_id`, `creator_id`, `role` (all required). Returns `200` `{ message }`. Errors: `400`, `404`.

#### 4. `api/api_loans.php`
All requests require `require_login()` and `csrf_check()`.
- **`GET ?scope=&sort=&person_id=`**
  - `scope`: `active` | `overdue` | `returned` | `all` (defaults to `active` for staff/admin, `all` for patrons).
  - `sort`: `due_asc` | `due_desc` | `recent` (default `due_asc`).
  - `person_id`: optional filter for staff/admin; **patrons are always locked to their own `$_SESSION['user_id']`** (anti-IDOR).
  - Returns `{ loans: [...] }` from `list_loans()`. Errors: `400`.
- **`POST`** — JSON body with `action` (default `'checkout'`):
  - `checkout`: takes `item_id` and (for staff/admin only) `person_id`; patrons always check out for themselves. Calls `checkout_loan()`. Returns `201` `{ loan_id, due_date }`.
  - `return`: staff/admin only (`require_staff_or_admin()`). Takes `loan_id`. Calls `return_loan()`. Returns `200` `{ loan_id, returned: true }`.
  - `renew`: takes `loan_id`. Calls `renew_loan($conn,$loanId, $actorId,$isStaff)`. Returns `200` `{ loan_id, due_date }`.
  - Unknown `action` returns `400`.

### Legacy / Unused Files in `api/`
- **`api/api_auth.php`** — Legacy bearer-token authentication helper (`Authorization: Bearer <token>`, SHA-256 hash lookup in `api_tokens` joined with `users`, `ROLE_ADMIN` check, `WWW-Authenticate: Bearer realm="stats"`). References `stats_common.php` and is **not** used by the four active endpoints above.
- **`api/api_token.php`** — Legacy CLI-only token management script (`create`, `list`, `revoke` commands generating `uwu_`-prefixed tokens). References `__DIR__ . '/config.php'`, `__DIR__ . '/whitelists.php'`, and the old `users` / `api_tokens` tables; **not** part of the active `db_library` schema.
