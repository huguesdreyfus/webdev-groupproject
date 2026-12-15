<?php
// api/items.php
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
csrf_check();

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $id = (int)($_GET['id'] ?? 0);
    $publicationId = (int)($_GET['publication_id'] ?? 0);

    if ($id > 0) {
        $stmt = $conn->prepare("
            SELECT i.*, p.title AS publication_title,
                   (SELECT COUNT(*) FROM loan l WHERE l.item_id = i.id AND l.in_date IS NULL) AS is_on_loan
            FROM item i
            LEFT JOIN publication p ON p.id = i.publication_id
            WHERE i.id = ?
        ");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $item = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$item) {
            json_fail(404, 'Item not found.');
        }
        json_ok($item);
    }

    if ($publicationId > 0) {
        $stmt = $conn->prepare("
            SELECT i.*,
                   (SELECT COUNT(*) FROM loan l WHERE l.item_id = i.id AND l.in_date IS NULL) AS is_on_loan
            FROM item i
            WHERE i.publication_id = ?
            ORDER BY i.id ASC
        ");
        $stmt->bind_param('i', $publicationId);
        $stmt->execute();
        $items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        json_ok($items);
    }

    $res = $conn->query("
        SELECT i.*, p.title AS publication_title,
               (SELECT COUNT(*) FROM loan l WHERE l.item_id = i.id AND l.in_date IS NULL) AS is_on_loan
        FROM item i
        LEFT JOIN publication p ON p.id = i.publication_id
        ORDER BY i.id ASC
    ");
    json_ok($res->fetch_all(MYSQLI_ASSOC));
}

require_staff_or_admin();

if ($method === 'POST') {
    $body = json_body();
    $publicationId = (int)($body['publication_id'] ?? 0);
    $barcode = trim((string)($body['barcode'] ?? ''));
    $acqDate = isset($body['acquisition_date']) && trim((string)$body['acquisition_date']) !== ''
        ? trim((string)$body['acquisition_date'])
        : date('Y-m-d');
    $condition = trim((string)($body['item_condition'] ?? 'new'));
    $status = trim((string)($body['status'] ?? 'in_circulation'));
    $location = isset($body['location']) && trim((string)$body['location']) !== ''
        ? trim((string)$body['location'])
        : null;

    if ($publicationId <= 0 || $barcode === '') {
        json_fail(400, 'publication_id and barcode are required.');
    }
    if (!in_array($condition, ITEM_CONDITIONS, true)) {
        json_fail(400, 'Invalid item_condition.');
    }
    if (!in_array($status, ITEM_STATUSES, true)) {
        json_fail(400, 'Invalid item status.');
    }

    try {
        $stmt = $conn->prepare("
            INSERT INTO item (publication_id, barcode, acquisition_date, item_condition, status, location)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param('isssss', $publicationId, $barcode, $acqDate, $condition, $status, $location);
        $stmt->execute();
        $newId = (int)$conn->insert_id;
        $stmt->close();

        json_ok(['id' => $newId, 'message' => 'Item created.'], 201);
    } catch (mysqli_sql_exception $e) {
        if ($e->getCode() === 1062) {
            json_fail(409, 'Barcode already exists.');
        }
        if ($e->getCode() === 1452) {
            json_fail(404, 'Publication not found.');
        }
        json_fail(500, 'Failed to create item.');
    }
}

if ($method === 'PUT' || $method === 'PATCH') {
    $body = json_body();
    $id = (int)($_GET['id'] ?? ($body['id'] ?? 0));
    if ($id <= 0) {
        json_fail(400, 'Valid item id is required.');
    }

    $curStmt = $conn->prepare("SELECT * FROM item WHERE id = ?");
    $curStmt->bind_param('i', $id);
    $curStmt->execute();
    $existing = $curStmt->get_result()->fetch_assoc();
    $curStmt->close();

    if (!$existing) {
        json_fail(404, 'Item not found.');
    }

    $barcode = array_key_exists('barcode', $body) ? trim((string)$body['barcode']) : $existing['barcode'];
    $condition = array_key_exists('item_condition', $body) ? trim((string)$body['item_condition']) : $existing['item_condition'];
    $status = array_key_exists('status', $body) ? trim((string)$body['status']) : $existing['status'];
    $location = array_key_exists('location', $body)
        ? (trim((string)$body['location']) !== '' ? trim((string)$body['location']) : null)
        : $existing['location'];

    if ($barcode === '') {
        json_fail(400, 'Barcode cannot be empty.');
    }
    if (!in_array($condition, ITEM_CONDITIONS, true)) {
        json_fail(400, 'Invalid item_condition.');
    }
    if (!in_array($status, ITEM_STATUSES, true)) {
        json_fail(400, 'Invalid item status.');
    }

    try {
        $stmt = $conn->prepare("
            UPDATE item
            SET barcode = ?, item_condition = ?, status = ?, location = ?
            WHERE id = ?
        ");
        $stmt->bind_param('ssssi', $barcode, $condition, $status, $location, $id);
        $stmt->execute();
        $stmt->close();

        json_ok(['id' => $id, 'message' => 'Item updated.']);
    } catch (mysqli_sql_exception $e) {
        if ($e->getCode() === 1062) {
            json_fail(409, 'Barcode already exists.');
        }
        json_fail(500, 'Failed to update item.');
    }
}

if ($method === 'DELETE') {
    $raw = json_decode(file_get_contents('php://input'), true);
    $id = (int)($_GET['id'] ?? (is_array($raw) ? ($raw['id'] ?? 0) : 0));
    if ($id <= 0) {
        json_fail(400, 'Valid item id is required.');
    }

    try {
        $stmt = $conn->prepare("DELETE FROM item WHERE id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $affected = $stmt->affected_rows;
        $stmt->close();

        if ($affected === 0) {
            json_fail(404, 'Item not found.');
        }
        json_ok(['id' => $id, 'message' => 'Item deleted.']);
    } catch (mysqli_sql_exception $e) {
        json_fail(409, 'Item has loan or reservation history and cannot be deleted.');
    }
}

json_fail(405, 'Method not allowed.');