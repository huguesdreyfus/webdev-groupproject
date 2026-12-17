# webdev-groupproject

## Group #10

- Wafi Fawwaz Sutisna, 5025251017
- Hugues Dreyfus, 5999261006
- Dzulfiqar Rafi`ussunnah, 5025251011

## Objective

A small library web application to manage a library collection, loans, patrons, and staff. A JSON API interface is developed alongside the web application.

## Stack

- HTML
- CSS
- JavaScript
- PHP (**8.1+** recommended — see Troubleshooting if running PHP 8.0)
- SQL (MySQL / MariaDB)

## Roles

Three roles are defined once in `whitelists.php` and referenced in code as constants:

| Role (DB) | Constant | Overview |
| :--- | :--- | :--- |
| `admin` | `ROLE_ADMIN` | Full access: manage admins, librarians, patrons, cards, loans, catalogue, and metadata |
| `librarian` | `ROLE_STAFF` | Manage patrons, library cards, loans, catalogue items, and metadata |
| `patron` | `ROLE_CUSTOMER` | Browse the catalogue, view publication details, and check own loans |

## Features

- **Authentication, Users & Library Cards:** registration, login/logout, session handling, role-based access control, user management, and library card management (`register.php`, `login.php`, `logout.php`, `users.php`, `delete_user.php`, `cards.php`, `users_helpers.php`, `auth.php`).
- **Catalogue, Metadata & Inventory:** searchable and filterable catalogue (`index.php`), dedicated publication details page (`details.php`), publication CRUD (`create.php`, `edit.php`, `delete.php`), authorship/contributor management, physical copy inventory (`item` barcodes, conditions, statuses, shelf locations), and dynamic availability computed via `loans_helpers.php`.
- **Circulation & Loans:** loan checkout and management for staff/admin (`loans.php`, `loan_action.php`, `loans_helpers.php`) and personal loan view (`my_loans.php`).
- **JSON API:** internal JSON endpoints under `api/` consumed via `assets/js/api.js`.

## Project Structure

```text
webdev-groupproject/
├── api/                     # Internal JSON API helpers & endpoints
│   ├── api_auth.php         # API authentication guard
│   ├── api_token.php        # API token / CSRF helper
│   ├── api_publications.php # Publications JSON endpoint
│   ├── api_items.php        # Physical items JSON endpoint
│   ├── api_authorship.php   # Authorship / contributors JSON endpoint
│   └── api_loans.php        # Loans / circulation JSON endpoint
├── assets/
│   ├── js/api.js            # Shared fetch helper (CSRF header & 401 handling)
│   └── sql/
│       ├── db_library.sql   # Database schema
│       └── seed.sql         # Collection dataset
├── docs/
│   └── working.md           # Roles, database schema (db_library), and API documentation
├── seed_demo.sql            # Demo seed data for patrons, library cards, and loans
├── .env.example             # Environment variable template (copy to .env)
├── config.php               # Database connection & environment loader
├── auth.php                 # Authentication & session checks
├── whitelists.php           # Role constants & allowed enum/filter values
├── users_helpers.php        # User & database helper functions
├── loans_helpers.php        # Circulation & dynamic availability helpers
├── head.php                 # Shared HTML head partial
├── navbar.php               # Shared navigation bar
├── index.php                # Catalogue listing, search, filters & pagination
├── details.php              # Publication details, contributors & physical copies
├── create.php               # Add new publication (admin/librarian)
├── edit.php                 # Edit metadata, authorship & copies (admin/librarian)
├── delete.php               # Delete publication (admin/librarian)
├── login.php                # Login page
├── logout.php               # Logout handler (POST + CSRF)
├── register.php             # Account registration
├── users.php                # User management (admin/librarian)
├── delete_user.php          # User deletion handler
├── cards.php                # Library card management (admin/librarian)
├── loans.php                # Loan checkout & management (admin/librarian)
├── loan_action.php          # Loan action handler
├── my_loans.php             # Personal loans view
└── create_admin.php         # CLI script to bootstrap an admin account
```

## Set-up

1. Place the repository inside your web server root (for example `C:\xampp\htdocs\webdev-groupproject` on XAMPP) and start **Apache** and **MySQL**.
2. Create the database by importing `assets/sql/db_library.sql` into MySQL / phpMyAdmin.
3. *(Optional)* Import `assets/sql/seed.sql` to populate the library collection.
4. *(Optional)* Import `seed_demo.sql` to populate demo patrons, library cards, and sample loans.
5. Copy `.env.example` to `.env` and fill in your DBMS credentials so `config.php` can connect to the database.
6. Create an admin account from the command line using `create_admin.php`:
   ```bash
   php create_admin.php admin@example.com thepasswordyouwanttouse
   ```
7. Open the application in your browser (e.g. `http://localhost/webdev-groupproject/index.php`).

## Documentation

See [Working Documentation](docs/working.md) for role privileges, database schema (`db_library`), and API documentation.

## Troubleshooting

- **`mysqli_stmt_execute() expects exactly 1 argument, 2 given` in `users_helpers.php`:** passing a parameter array directly to `mysqli_stmt_execute()` requires **PHP 8.1+**. Either upgrade PHP to 8.1+ or use `mysqli_stmt_bind_param()` before calling `mysqli_stmt_execute($stmt)` for PHP 8.0 compatibility.
- **Empty Patron dropdown on `loans.php`:** only patrons with an `active`, unexpired library card appear. Import `seed_demo.sql`, or create a patron in `users.php` and issue an active card in `cards.php`.

## License

GPL-3.0 (see `LICENSE`).
