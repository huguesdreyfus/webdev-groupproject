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
| | Manage loans | ✓ | ✓ | |
| | Manage reservations *(schema-ready)* | ✓ | ✓ | |
| | Manage fines *(schema-ready)* | ✓ | ✓ | |
| Circulation | Place loan | ✓ | ✓ | ✓ |
| | Place reservation *(schema-ready)* | | ✓ | ✓ |
| | View own loans (`my_loans.php`) | ✓ | ✓ | ✓ |
| Catalogue & Items | Browse catalogue & view details (`index.php`, `details.php`) | ✓ | ✓ | ✓ |
| | Acquire new item / add publication (`create.php`, `edit.php`) | ✓ | ✓ | |
| | Edit metadata & manage authorship/items (`edit.php`) | ✓ | ✓ | |
| | Delete publication (`delete.php`) | ✓ | ✓ | |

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
- **Dynamic availability:** Availability is not stored as a static counter. It is calculated dynamically via `loans_helpers.php` from `item` records with `status = 'in_circulation'` that have no open `loan` (`in_date IS NULL`).
- **Loan eligibility:**
  - `person.status` must be `active` (not `suspended` or `expired`).
  - The borrower must hold a `library_card` with `status = 'active'` and an unexpired `expires_at`.
  - `item.status` must be `in_circulation` (not `in_repair`, `lost`, or `withdrawn`).
  - The physical `item` must have no open loan (`in_date IS NULL`, paired with the `open_item_id` virtual generated column).
- **Virtual generated columns:** `open_item_id` (`loan`), `live_flag` (`reservation`), and `active_person_id` (`library_card`) support uniqueness constraints on active loans, live reservations, and active library cards.
- **Account & user lifecycle fields:** `person.deleted_at` supports soft deletion history, and `account.failed_attempts` / `account.locked_until` support login attempt tracking.

## Use and perimeter of the API

All files inside `api/` form an **internal** JSON API consumed by the web application (via `assets/js/api.js`), rather than a third-party external public API.

### Client Helper (`assets/js/api.js`)
Frontend requests go through `apiFetch(url, options = {})`, which standardizes headers, session cookies, and error handling:
- Sends `Accept: application/json` and sets `Content-Type: application/json` for non-`FormData` request bodies.
- Sends same-origin session cookies via `credentials: 'same-origin'`.
- Reads `<meta name="csrf-token">` and attaches the `X-CSRF-Token` header on all non-`GET`, `HEAD`, and `OPTIONS` requests.
- Redirects to `login.php?expired=1` when the API returns HTTP `401`.
- Parses JSON responses and throws an error using `data?.error?.message ?? res.statusText` when `!res.ok`.

### Error Payload Convention
```json
{
  "error": {
    "message": "Human-readable error description"
  }
}
```

### API Files (`api/`)

| File | Role / Scope |
| :--- | :--- |
| `api/api_auth.php` | Shared authentication and session guard helper for API endpoints |
| `api/api_token.php` | Token / CSRF helper for API requests |
| `api/api_publications.php` | Publications and catalogue metadata JSON endpoint |
| `api/api_items.php` | Physical copies (`item`) and inventory JSON endpoint |
| `api/api_authorship.php` | Publication-creator (`authorship`) JSON endpoint |
| `api/api_loans.php` | Circulation and loans (`loan`) JSON endpoint |

### Security Conventions
- **CSRF Protection:** HTML forms (including `logout.php`) validate CSRF tokens server-side, and `apiFetch()` automatically attaches `X-CSRF-Token` for state-changing API requests.
- **Session & Auth:** Session cookies are sent on same-origin requests; unauthenticated/expired sessions returning `401` redirect to `login.php?expired=1`.
- **SQL Injection Prevention:** Database queries use prepared statements (`prepare()` / parameterized execution).
- **XSS Prevention:** PHP output uses `htmlspecialchars()` and client-side rendering uses HTML escaping before inserting dynamic data into the DOM.
- **Role-Based Access Control:** Admin, librarian, and patron checks consistently use `ROLE_ADMIN`, `ROLE_STAFF`, and `ROLE_CUSTOMER` from `whitelists.php`.
