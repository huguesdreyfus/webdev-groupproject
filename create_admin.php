<?php
    if (PHP_SAPI !== 'cli') {
        http_response_code(404); exit;
    }
    require_once __DIR__ . '/config.php';
    require_once __DIR__ . '/whitelists.php';

    [$_, $email, $password] = $argv + [null, null, null];
    if (!$email || !$password) exit("Usage: php create_admin.php <email> <password>\n");

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $conn->begin_transaction();
    $p = $conn->prepare("INSERT INTO person (first_name, last_name, email) VALUES ('Admin', 'User', ?)");
    $p->bind_param('s', $email); $p->execute();
    $id = $conn->insert_id;
    $a = $conn->prepare("INSERT INTO account (person_id, password_hash, role) VALUES (?, ?, ?)");
    $role = ROLE_ADMIN; $a->bind_param('iss', $id, $hash, $role); $a->execute();
    $conn->commit();
    echo "Created admin #$id\n";
?>