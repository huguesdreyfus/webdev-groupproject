# Working Documentation

## Roles and their privileges

There are three roles currently: admin, librarian, and patron. They must be referred to in the code as `ROLE_ADMIN`, `ROLE_STAFF`, `ROLE_CUSTOMER`, which are defined once in `whitelists.php`. If the name should change in the database, we can just change it in the file.

Below the privilege table. To be further and more precisely defined.

|Type|Privilege|Admin|Librarian|Patron|
|----|---------|-----|---------|------|
|Users|Manage admins            |✓| | |
||Manage librarians             |✓| | |
||Manage patrons                |✓|✓| |
|Day-to-day|Manage cards        |✓|✓| |
||Manage loans                  |✓|✓| |
||Manage reservations           |✓|✓| |
||Manage fines                  |✓|✓| |
|Orders|Place loan              | |✓|✓|
||Place reservation             | |✓|✓|
|Items|Acquire new item         |✓|✓| |
||Edit metadata                 |✓|✓| |

## Database `db_library`

Quick visual overview of the tables in the database (arrows point to foreign keys' origin).

```
publisher ← publication ← authorship ⟶ creator
                 ↑    ↖
  fine ⟶ loan ⟶ item   reservation
             ↘        ↙
library_card ⟶ person ← account  
```

**Metadata tables**
- **Authorship** - publication_id (FK), creator_id (FK), role ENUM('author', 'editor', 'translator', 'illustrator', 'director', 'actor', 'performer', 'composer', 'other'), position
- **Creator** - id, first_name, last_name, year_of_birth, year_of_death, created_at, updated_at 
- **Publication** - id, title, media_type ENUM('book', 'magazine', 'cd', 'dvd', 'vinyl', 'poster', 'multimedia', 'other'), year, publisher_id (FK), isbn, language, description, cover_image_url, page_count, created_at, updated_at 
- **Publisher** - id, name, created_at, updated_at 

**Item-related tables**
- **Fine** - id, loan_id (FK), amount, issued_at, paid_at
- **Loan** - id, person_id (FK), item_id (FK), out_date, due_date, in_date, renewal_coount, created_at, open_item_id VIRTUAL GENERATED
- **Item** - id, publication_id (FK), barcode, acquisition_date, item_condition ENUM('new', 'good', 'average', 'bad'), status ENUM('in_circulation', 'in_repair', 'lost', 'withdrawn'), location, created_at, updated_at
- **Reservation** - id, person_id (FK), publication_id (FK), created_at, status ENUM('pending', 'ready', 'fulfilled', 'cancelled','expired'), live_flag VIRTUAL GENERATED

**People-related tables**
- **Library card** - id, person_id (FK), issued_at, expires_at, status ENUM('active', 'lost', 'expired', 'revoked'), active_person_id VIRTUAL GENERATED
- **Person** - id, first_name, last_name, email, phone, address_line1, address_line2, city, postal_code, country, status ENUM('active', 'suspended', 'expired'), created_at, updated_at, deleted_at
- **Account** - person_id (FK), password_hash, role ENUM('patron','librarian','admin') DEFAULT patron, email_verified_at, last_login_at, failed_attempts, locked_until, created_at

## Use and perimetre of the API

TBD