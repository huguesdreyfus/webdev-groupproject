# Working Documentation

## Roles and their privileges

There are three roles currently: admin, librarian, and patron. They must be referred to in the code as `ROLE_ADMIN`, `ROLE_STAFF`, `ROLE_CUSTOMER`, which are defined once in `roles.php`. If the name should change in the database, we can just change it in the file.

Below the privilege table. To be further and more precisely defined.

|Privilege|Admin|Librarian|Patron|
|---------|-----|---------|------|
|Manage admins             |X|O|O|
|Manage librarians         |X|O|O|
|Manage patrons            |X|X|O|
|Manage cards              |X|X|O|
|Manage loans              |X|X|O|
|Place loan                |O|X|X|
|Manage reservations       |X|X|O|
|Place reservation         |O|X|X|
|Manage fines              |X|X|O|

## Database `db_library`

Quick visual overview of the tables in the database (arrows indicate foreign keys).

```
Publisher ← Publication ← Authorship ⟶ Creator
                ↑
 Fine ⟶ Loan ⟶ Item ← Reservation
            ↖        ↗
       Card ⟶ Person ← Account  
```

## Use and perimetre of the API

TBD