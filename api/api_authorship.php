<?php
// api/authorship.php
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
csrf_check();

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $publicationId = (int)($_GET['publication_id'] ?? 0);
    if ($publicationId <= 0) {
        json_fail(400, 'publication_id query parameter is required.');
    }

    $stmt = $conn->prepare("
        SELECT a.publication_id, a.creator_id, a.role, a.position,
               c.first_name, c.last_name,
               TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', c.last_name)) AS full_name
        FROM authorship a
        JOIN creator c ON c.id = a.creator_id
        WHERE a.publication_id = ?
        ORDER BY a.position ASC
    ");
    $stmt->bind_param('i', $publicationId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    json_ok($rows);
}

require_staff_or_admin();

if ($method === 'POST') {
    $body = json_body();
    $publicationId = (int)($body['publication_id'] ?? 0);
    $creatorId = (int)($body['creator_id'] ?? 0);
    $firstName = trim((string)($body['first_name'] ?? ''));
    $lastName = trim((string)($body['last_name'] ?? ''));
    $role = trim((string)($body['role'] ?? 'author'));
    $position = isset($body['position']) && $body['position'] !== '' ? (int)$body['position'] : 0;

    if ($publicationId <= 0) {
        json_fail(400, 'publication_id is required.');
    }
    if ($creatorId <= 0 && $lastName === '') {
        json_fail(400, 'Provide an existing creator_id or a new last_name.');
    }
    if (!in_array($role, AUTHORSHIP_ROLES, true)) {
        json_fail(400, 'Invalid authorship role.');
    }

    $conn->begin_transaction();
    try {
        if ($creatorId <= 0) {
            $fn = $firstName !== '' ? $firstName : null;
            $insC = $conn->prepare("INSERT INTO creator (first_name, last_name) VALUES (?, ?)");
            $insC->bind_param('ss', $fn, $lastName);
            $insC->execute();
            $creatorId = (int)$conn->insert_id;
            $insC->close();
        }

        if ($position <= 0) {
            $posStmt = $conn->prepare("SELECT COALESCE(MAX(position), 0) + 1 AS next_pos FROM authorship WHERE publication_id = ?");
            $posStmt->bind_param('i', $publicationId);
            $posStmt->execute();
            $position = (int)$posStmt->get_result()->fetch_assoc()['next_pos'];
            $posStmt->close();
        }

        $insA = $conn->prepare("
            INSERT INTO authorship (publication_id, creator_id, role, position)
            VALUES (?, ?, ?, ?)
        ");
        $insA->bind_param('iisi', $publicationId, $creatorId, $role, $position);
        $insA->execute();
        $insA->close();

        $conn->commit();
        json_ok([
            'publication_id' => $publicationId,
            'creator_id' => $creatorId,
            'role' => $role,
            'position' => $position,
            'message' => 'Authorship added.',
        ], 201);
    } catch (mysqli_sql_exception $e) {
        $conn->rollback();
        if ($e->getCode() === 1062) {
            json_fail(409, 'This creator is already linked to the publication with that role.');
        }
        if ($e->getCode() === 1452) {
            json_fail(404, 'Publication or creator not found.');
        }
        json_fail(500, 'Failed to add authorship.');
    }
}

if ($method === 'DELETE') {
    $raw = json_decode(file_get_contents('php://input'), true);
    $src = is_array($raw) ? array_merge($_GET, $raw) : $_GET;

    $publicationId = (int)($src['publication_id'] ?? 0);
    $creatorId = (int)($src['creator_id'] ?? 0);
    $role = trim((string)($src['role'] ?? ''));

    if ($publicationId <= 0 || $creatorId <= 0 || $role === '') {
        json_fail(400, 'publication_id, creator_id, and role are required.');
    }

    $stmt = $conn->prepare("
        DELETE FROM authorship
        WHERE publication_id = ? AND creator_id = ? AND role = ?
    ");
    $stmt->bind_param('iis', $publicationId, $creatorId, $role);
    $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();

    if ($affected === 0) {
        json_fail(404, 'Authorship entry not found.');
    }
    json_ok(['message' => 'Authorship removed.']);
}

json_fail(405, 'Method not allowed.');