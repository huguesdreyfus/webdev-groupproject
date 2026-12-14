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

    function add_person($person_info): bool {
        /*        
        Requires an associative array with keys: first_name, last_name,
                                                 email, phone,
                                                 address_line1, address_line2, city, postal_code, country
        Only first and last names are required, the rest can be empty strings.
        Returns true on success, false on failure.
        */
        $stmt = mysqli_prepare($conn,
            "INSERT INTO person(first_name, last_name, email, phone, address_line1, address_line2, city, postal_code, country) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if (!$stmt) {
            return false;
        }

        mysqli_stmt_bind_param($stmt, 'ssssssss', $person_info['first_name'], $person_info['last_name'], $person_info['email'], $person_info['phone'], $person_info['address_line1'], $person_info['address_line2'], $person_info['city'], $person_info['postal_code'], $person_info['country']);
        $result = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        return $result;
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

    function edit_person(int $person_info_new): bool {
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
?>