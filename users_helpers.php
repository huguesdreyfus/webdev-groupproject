<?php
    // users_helpers.php
    require_once 'config.php';

    // ----- Person management functions -----
    function get_person(int $person_id): ?array {
        /*
        Retrieves a person's information from the database.
        Returns an associative array with keys: id, first_name, last_name,
                                                email, phone,
                                                address_line1, address_line2, city, postal_code, country
                                                status, created_at, updated_at
        Returns null if the person does not exist or is soft-deleted.
        */
        $stmt = mysqli_prepare($conn,
            "SELECT id, first_name, last_name, email, phone, address_line1, address_line2, city, postal_code, country, status, created_at, updated_at FROM person WHERE id = ? AND deleted_at IS NULL");
        if (!$stmt) {                   
            return null;
        }
        mysqli_stmt_bind_param($stmt, 'i', $person_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        mysqli_stmt_close($stmt);
        return $result ? mysqli_fetch_assoc($result) : null;
    }

    function add_person(mysqli $conn, array $person_info): array {
        /*        
        Requires an associative array with keys: first_name, last_name,
                                                 email, phone,
                                                 address_line1, address_line2, city, postal_code, country
        Only first and last names are required, the rest can be missing or empty strings.
        
        Returns [bool $result, int $error_code]:
            [true, 0]       success
            [false, 1]      first_name or last_name missing/empty
            [false, 1062]   duplicate value in a UNIQUE column (email)
            [false, 1406]   data too long for column
            [false, n]      other

        Relies on mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT), as set in config.php.
        */
        $fields = ['first_name', 'last_name', 'email', 'phone',
                   'address_line1', 'address_line2', 'city', 'postal_code', 'country'];

        // Trimming
        $values = [];
        foreach ($fields as $field) {
            $v = trim((string)($person_info[$field] ?? ''));
            $values[] = ($v === '') ? null : $v;
        }

        // First or last name empty/missing
        if ($values[0] === null || $values[1] === null) {
            return [false, 1];
        }

        $stmt = null;
        try {
            $stmt = mysqli_prepare($conn,
                "INSERT INTO person(first_name, last_name, email, phone,
                                    address_line1, address_line2, city, postal_code, country)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            mysqli_stmt_execute($stmt, $values);
            return [true, 0];
        } catch (mysqli_sql_exception $e) {
            $error_code = $e->getCode();
            return [false, $error_code];
        } finally {
            if ($stmt) {
                mysqli_stmt_close($stmt);
            }
        }
    }


    function delete_soft_person(int $person_id): bool {
        /*        
        Soft-deletes a person by setting the deleted_at timestamp to NOW().
        Returns true on success, false on failure.
        */
        $stmt = mysqli_prepare($conn,
            "UPDATE person SET deleted_at = NOW() WHERE id = ?");
        if (!$stmt) {
            return false;
        }

        mysqli_stmt_bind_param($stmt, 'i', $person_id);
        $result = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        return $result;
    }

    function edit_person($person_info_new): bool {
        /*        
        Updates a person's information in the database.
        Requires an associative array with keys: id, first_name, last_name,
                                                 email, phone,
                                                 address_line1, address_line2, city, postal_code, country
        Returns true on success, false on failure.
        */
        $stmt = mysqli_prepare($conn,
            "UPDATE person SET first_name = ?, last_name = ?, email = ?, phone = ?, address_line1 = ?, address_line2 = ?, city = ?, postal_code = ?, country = ? WHERE id = ?");
        if (!$stmt) {
            return false;
        }

        mysqli_stmt_bind_param($stmt, 'sssssssssi', $person_info_new['first_name'], $person_info_new['last_name'], $person_info_new['email'], $person_info_new['phone'], $person_info_new['address_line1'], $person_info_new['address_line2'], $person_info_new['city'], $person_info_new['postal_code'], $person_info_new['country'], $person_info_new['id']);
        $result = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        return $result;
    }

    function update_status_person(int $person_id, $status_new): bool {
        /*        
        Updates a person's status in the database.
        Requires the person id and the new status
        Returns true on success, false on failure.
        */
        $stmt = mysqli_prepare($conn,
            "UPDATE person SET status = ? WHERE id = ?");
        if (!$stmt) {
            return false;
        }

        mysqli_stmt_bind_param($stmt, 'si', $status_new, $person_id);
        $result = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        return $result;
    }





    // ----- Library card management functions -----
    function get_library_card(int $card_id): ?array {
        /*
        Retrieves a library card's information from the database.
        Returns an associative array with keys: id, person_id,
                                                issued_at, expires_at, status
        Returns null if the library card does not exist.  
        */
        $stmt = mysqli_prepare($conn,
            "SELECT id, person_id, issued_at, expires_at, status FROM library_card WHERE id = ?");
        if (!$stmt) {                   
            return null;
        }
        mysqli_stmt_bind_param($stmt, 'i', $card_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        mysqli_stmt_close($stmt);
        return $result ? mysqli_fetch_assoc($result) : null;
    }

        function get_library_cards_from_owner(int $person_id): ?array {
        /*
        Retrieves a library card's information from the database from its owner's id.
        Returns an associative array with keys: id, person_id,
                                                issued_at, expires_at, status
        Returns null if the library card does not exist.  
        */
        $stmt = mysqli_prepare($conn,
            "SELECT id, person_id, issued_at, expires_at, status FROM library_card WHERE person_id = ?");
        if (!$stmt) {                   
            return null;
        }
        mysqli_stmt_bind_param($stmt, 'i', $person_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        mysqli_stmt_close($stmt);
        return $result ? mysqli_fetch_assoc($result) : null;
    }

    function add_library_card($person_id): bool {
        /*        
        Requires person_id
        Returns true on success, false on failure.
        */
        $stmt = mysqli_prepare($conn,
            "INSERT INTO library_card(person_id) VALUES (?)");
        if (!$stmt) {
            return false;
        }

        mysqli_stmt_bind_param($stmt, 'i', $person_id);
        $result = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        return $result;
    }

    function update_library_card(int $card_id, $status_new): bool {
        /*        
        Updates a library card's status in the database.
        Requires the card id and the new status
        Returns true on success, false on failure.
        */
        $stmt = mysqli_prepare($conn,
            "UPDATE library_card SET status = ? WHERE id = ?");
        if (!$stmt) {
            return false;
        }

        mysqli_stmt_bind_param($stmt, 'si', $status_new, $card_id);
        $result = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        return $result;
    }
?>