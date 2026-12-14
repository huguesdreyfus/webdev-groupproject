# Working Documentation

## Roles and their privileges

There are three roles currently: admin, librarian, and patron. They must be referred to in the code as `ROLE_ADMIN`, `ROLE_STAFF`, `ROLE_CUSTOMER`, which are defined once in `roles.php`. If the name should change in the database, we can just change it in the file.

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
Publisher ← Publication ← Authorship ⟶ Creator
                ↑
 Fine ⟶ Loan ⟶ Item ← Reservation
            ↖        ↗
       Card ⟶ Person ← Account  
```

## Use and perimetre of the API

TBD