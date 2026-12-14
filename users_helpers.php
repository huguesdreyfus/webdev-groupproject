<?php
    // users_helpers.php
    require_once 'config.php'; // sets mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT)

    /*
    Conventions used by every function below that changes data:
      - $conn is always the first parameter.
      - They return [bool $success, int $error_code].
            0       success
            1       invalid input (missing/empty required value, bad status, bad date...)
            2       not found (unknown id, or person already soft-deleted)
            >= 1000 MySQL error code: 1062 duplicate value (email, or second active card),
                    1406 data too long, 1452 unknown person (foreign key), 3819 CHECK failed
      - Functions that read data return the row(s), or null/[] if nothing was found or the query failed.
    */

    const PERSON_STATUSES = ['active', 'suspended', 'expired'];
    const CARD_STATUSES   = ['active', 'lost', 'expired', 'revoked'];
    const PERSON_FIELDS   = ['first_name', 'last_name', 'email', 'phone',
                             'address_line1', 'address_line2', 'city', 'postal_code', 'country'];

    // ----- Internal helpers -----
    /* Runs an INSERT/UPDATE. Returns [bool $success, int $error_code, int $affected_rows]. */
    function db_execute(mysqli $conn, string $sql, array $params): array {
        $stmt = null;
        try {
            $stmt = mysqli_prepare($conn, $sql);
            mysqli_stmt_execute($stmt, $params);
            return [true, 0, (int)mysqli_stmt_affected_rows($stmt)];
        } catch (mysqli_sql_exception $e) {
            return [false, (int)$e->getCode(), 0];
        } finally {
            if ($stmt) {
                mysqli_stmt_close($stmt);
            }
        }
    }

    /* Runs a SELECT. Returns all rows as associative arrays, or null if the query failed. */
    function db_select(mysqli $conn, string $sql, array $params): ?array {
        $stmt = null;
        try {
            $stmt = mysqli_prepare($conn, $sql);
            mysqli_stmt_execute($stmt, $params);
            $result = mysqli_stmt_get_result($stmt);
            return mysqli_fetch_all($result, MYSQLI_ASSOC);
        } catch (mysqli_sql_exception $e) {
            error_log('db_select failed: ' . $e->getMessage());
            return null;
        } finally {
            if ($stmt) {
                mysqli_stmt_close($stmt);
            }
        }
    }

    /*
    Trims the person fields and turns empty optional values into NULL
    The email column is     UNIQUE, so '' would collide between two people; NULLs never do.
    Returns the 9 values in PERSON_FIELDS order, or null if first_name or last_name is empty.
    */
    function person_values(array $person_info): ?array {
        $values = [];
        foreach (PERSON_FIELDS as $field) {
            $v = trim((string)($person_info[$field] ?? ''));
            $values[] = ($v === '') ? null : $v;
        }
        return ($values[0] === null || $values[1] === null) ? null : $values;
    }






    // ----- Person management functions -----

    function get_person(mysqli $conn, int $person_id): ?array {
        /*
        Retrieves a person's information from the database.
        Returns an associative array with keys: id, first_name, last_name,
                                                email, phone,
                                                address_line1, address_line2, city, postal_code, country
                                                status, created_at, updated_at
        Returns null if the person does not exist, is soft-deleted, or the query fails
        */
        $rows = db_select($conn,
            "SELECT id, first_name, last_name, email, phone, address_line1, address_line2,
                    city, postal_code, country, status, created_at, updated_at
             FROM person WHERE id = ? AND deleted_at IS NULL",
            [$person_id]);
        return $rows[0] ?? null;
    }

    function add_person(mysqli $conn, array $person_info): array {
        /*        
        Requires an associative array with keys: first_name, last_name,
                                                 email, phone,
                                                 address_line1, address_line2, city, postal_code, country
        Only first and last names are required, the rest can be missing or empty strings.
        Read mysqli_insert_id($conn) right after a success to get the new id.
        */
        $values = person_values($person_info);
        if ($values === null) {
            return [false, 1];
        }

        [$ok, $code] = db_execute($conn,
            "INSERT INTO person (first_name, last_name, email, phone,
                                 address_line1, address_line2, city, postal_code, country)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
            $values);
        return [$ok, $code];
    }


    function delete_soft_person(mysqli $conn, int $person_id): bool {
        /*        
        Soft-deletes a person by setting the deleted_at timestamp to NOW().
        [false, 2] if the person does not exist or is already deleted.
        */
        [$ok, $code, $affected] = db_execute($conn,
            "UPDATE person SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL",
            [$person_id]);

        if (!$ok) {
            return [false, $code];
        }
        return $affected === 0 ? [false, 2] : [true, 0];
    }

    function edit_person(mysqli $conn, array $person_info_new): bool {
        /*        
        Updates a person's information in the database.
        Requires an associative array with keys: id, first_name, last_name,
                                                 email, phone,
                                                 address_line1, address_line2, city, postal_code, country
        Returns true on success, false on failure.
        */
        $id     = (int)($person_info_new['id'] ?? 0);
        $values = person_values($person_info_new);
        if ($id <= 0 || $values === null) {
            return [false, 1];
        }
        $values[] = $id;

        [$ok, $code, $affected] = db_execute($conn,
            "UPDATE person
             SET first_name = ?, last_name = ?, email = ?, phone = ?, address_line1 = ?,
                 address_line2 = ?, city = ?, postal_code = ?, country = ?
             WHERE id = ? AND deleted_at IS NULL",
            $values);

        if (!$ok) {
            return [false, $code];
        }
        // MySQL reports 0 affected rows both for "unchanged" and "no such row"
        // This allows to tell them apart
        if ($affected === 0 && get_person($conn, $id) === null) {
            return [false, 2];
        }
        return [true, 0];
    }

    function update_status_person(mysqli $conn, int $person_id, string $status_new): bool {
        /*        
        Updates a person's status in the database.
        Requires the person id and the new status
        Returns true on success, false on failure.
        */
        if (!in_array($status_new, PERSON_STATUSES, true)) {
            return [false, 1];
        }

        [$ok, $code, $affected] = db_execute($conn,
            "UPDATE person SET status = ? WHERE id = ? AND deleted_at IS NULL",
            [$status_new, $person_id]);

        if (!$ok) {
            return [false, $code];
        }
        if ($affected === 0 && get_person($conn, $person_id) === null) {
            return [false, 2];
        }
        return [true, 0];
    }





    // ----- Library card management functions -----
    function get_library_card(mysqli $conn, int $card_id): ?array {
        /*
        Retrieves a library card's information from the database.
        Returns an associative array with keys: id, person_id,
                                                issued_at, expires_at, status
        Returns null if the library card does not exist or the query failed.
        */
        $rows = db_select($conn,
            "SELECT id, person_id, issued_at, expires_at, status FROM library_card WHERE id = ?",
            [$card_id]);
        return $rows[0] ?? null;
    }

        function get_library_cards_from_owner(mysqli $conn, int $person_id): ?array {
        /*
        Retrieves all library cards information from the database from their owner's id.
        Returns an associative array with keys: id, person_id,
                                                issued_at, expires_at, status
        Returns an empty array if there are none (or the query failed).
        */
        return db_select($conn,
            "SELECT id, person_id, issued_at, expires_at, status
             FROM library_card WHERE person_id = ?
             ORDER BY issued_at DESC, id DESC",
            [$person_id]) ?? [];
    }

    function add_library_card(mysqli $conn, int $person_id, ?string $expires_at = null): array {
        /*
        Issues a card for a person. expires_at is 'YYYY-MM-DD' and defaults to one year from today
        (the column is NOT NULL, so it has to be given).
        [false, 2]     the person does not exist or is soft-deleted
        [false, 1062]  the person already has an active card (mark it lost/revoked first)
        Read mysqli_insert_id($conn) right after a success: the id IS the card number.
        */
        $expires_at ??= date('Y-m-d', strtotime('+1 year'));
        $d = DateTime::createFromFormat('Y-m-d', $expires_at);
        if (!$d || $d->format('Y-m-d') !== $expires_at) {
            return [false, 1];
        }
        if (get_person($conn, $person_id) === null) {
            return [false, 2];
        }

        [$ok, $code] = db_execute($conn,
            "INSERT INTO library_card (person_id, expires_at) VALUES (?, ?)",
            [$person_id, $expires_at]);
        return [$ok, $code];
    }

    function update_library_card(mysqli $conn, int $card_id, string $status_new): array {
        /*
        Status must be one of CARD_STATUSES: active, lost, expired, revoked.
        [false, 1062] when setting 'active' while the person already has another active card.
        */
        if (!in_array($status_new, CARD_STATUSES, true)) {
            return [false, 1];
        }

        [$ok, $code, $affected] = db_execute($conn,
            "UPDATE library_card SET status = ? WHERE id = ?",
            [$status_new, $card_id]);

        if (!$ok) {
            return [false, $code];
        }
        if ($affected === 0 && get_library_card($conn, $card_id) === null) {
            return [false, 2];
        }
        return [true, 0];
    }
?>