<?php
// api/api_publications.php
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
csrf_check();

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $id = (int)($_GET['id'] ?? 0);

    // Detail 1 publikasi beserta daftar penulis dan eksemplarnya
    if ($id > 0) {
        $stmt = $conn->prepare("
            SELECT p.*, pub.name AS publisher_name
            FROM publication p
            LEFT JOIN publisher pub ON pub.id = p.publisher_id
            WHERE p.id = ?
        ");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $pub = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$pub) {
            json_fail(404, 'Publication not found.');
        }

        $aStmt = $conn->prepare("
            SELECT a.creator_id, a.role, a.position,
                   c.first_name, c.last_name,
                   TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', c.last_name)) AS full_name
            FROM authorship a
            JOIN creator c ON c.id = a.creator_id
            WHERE a.publication_id = ?
            ORDER BY a.position ASC
        ");
        $aStmt->bind_param('i', $id);
        $aStmt->execute();
        $pub['authors'] = $aStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $aStmt->close();

        $iStmt = $conn->prepare("
            SELECT i.*,
                   (SELECT COUNT(*) FROM loan l WHERE l.item_id = i.id AND l.in_date IS NULL) AS is_on_loan
            FROM item i
            WHERE i.publication_id = ?
            ORDER BY i.id ASC
        ");
        $iStmt->bind_param('i', $id);
        $iStmt->execute();
        $pub['items'] = $iStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $iStmt->close();

        json_ok($pub);
    }

    // List, search, filter, dan pagination
    $q = trim((string)($_GET['q'] ?? ''));
    $mediaType = trim((string)($_GET['media_type'] ?? ''));
    $page = max(1, (int)($_GET['page'] ?? 1));
    $perPage = min(50, max(1, (int)($_GET['per_page'] ?? 10)));

    $where = [];
    $types = '';
    $params = [];

    if ($q !== '') {
        $where[] = "(
            p.title LIKE ?
            OR p.isbn LIKE ?
            OR pub.name LIKE ?
            OR EXISTS (
                SELECT 1 FROM authorship a2
                JOIN creator c2 ON c2.id = a2.creator_id
                WHERE a2.publication_id = p.id
                  AND TRIM(CONCAT(COALESCE(c2.first_name, ''), ' ', c2.last_name)) LIKE ?
            )
        )";
        $like = '%' . $q . '%';
        $types .= 'ssss';
        array_push($params, $like, $like, $like, $like);
    }

    if ($mediaType !== '' && in_array($mediaType, PUBLICATION_TYPES, true)) {
        $where[] = "p.media_type = ?";
        $types .= 's';
        $params[] = $mediaType;
    }

    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $countStmt = $conn->prepare("
        SELECT COUNT(*) AS total
        FROM publication p
        LEFT JOIN publisher pub ON pub.id = p.publisher_id
        $whereSql
    ");
    if ($types !== '') {
        $countStmt->bind_param($types, ...$params);
    }
    $countStmt->execute();
    $totalRows = (int)($countStmt->get_result()->fetch_assoc()['total'] ?? 0);
    $countStmt->close();

    $totalPages = max(1, (int)ceil($totalRows / $perPage));
    $offset = ($page - 1) * $perPage;

    $sql = "
        SELECT p.id, p.title, p.media_type, p.year, p.isbn, p.language, p.description, p.page_count,
               pub.name AS publisher_name,
               (
                   SELECT GROUP_CONCAT(
                       TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', c.last_name))
                       ORDER BY a.position ASC SEPARATOR ', '
                   )
                   FROM authorship a
                   JOIN creator c ON c.id = a.creator_id
                   WHERE a.publication_id = p.id
               ) AS creators,
               (SELECT COUNT(*) FROM item i WHERE i.publication_id = p.id) AS total_copies,
               (SELECT COUNT(*) FROM item i WHERE i.publication_id = p.id AND i.status = 'in_circulation') AS circulation_copies
        FROM publication p
        LEFT JOIN publisher pub ON pub.id = p.publisher_id
        $whereSql
        ORDER BY p.title ASC, p.id ASC
        LIMIT ? OFFSET ?
    ";

    $stmt = $conn->prepare($sql);
    $fetchTypes = $types . 'ii';
    $fetchParams = array_merge($params, [$perPage, $offset]);
    $stmt->bind_param($fetchTypes, ...$fetchParams);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    json_ok([
        'items' => $rows,
        'pagination' => [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $totalRows,
            'total_pages' => $totalPages,
        ],
    ]);
}

// Semua operasi ubah data hanya untuk Staff / Admin
require_staff_or_admin();

if ($method === 'POST') {
    $body = json_body();
    $title = trim((string)($body['title'] ?? ''));
    $mediaType = trim((string)($body['media_type'] ?? 'book'));
    $year = isset($body['year']) && $body['year'] !== '' ? (int)$body['year'] : null;
    $publisherId = isset($body['publisher_id']) && $body['publisher_id'] !== '' ? (int)$body['publisher_id'] : null;
    $isbn = isset($body['isbn']) && trim((string)$body['isbn']) !== '' ? trim((string)$body['isbn']) : null;
    $language = isset($body['language']) && trim((string)$body['language']) !== '' ? trim((string)$body['language']) : null;
    $description = isset($body['description']) && trim((string)$body['description']) !== '' ? trim((string)$body['description']) : null;
    $pageCount = isset($body['page_count']) && $body['page_count'] !== '' ? (int)$body['page_count'] : null;

    if ($title === '' || mb_strlen($title) > 255) {
        json_fail(400, 'Title is required (max 255 characters).');
    }
    if (!in_array($mediaType, PUBLICATION_TYPES, true)) {
        json_fail(400, 'Invalid media_type.');
    }

    try {
        $stmt = $conn->prepare("
            INSERT INTO publication (title, media_type, year, publisher_id, isbn, language, description, page_count)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param('ssiisssi', $title, $mediaType, $year, $publisherId, $isbn, $language, $description, $pageCount);
        $stmt->execute();
        $newId = (int)$conn->insert_id;
        $stmt->close();

        json_ok(['id' => $newId, 'message' => 'Publication created.'], 201);
    } catch (mysqli_sql_exception $e) {
        if ($e->getCode() === 1062) {
            json_fail(409, 'ISBN already exists.');
        }
        json_fail(500, 'Failed to create publication.');
    }
}

if ($method === 'PUT' || $method === 'PATCH') {
    $body = json_body();
    $id = (int)($_GET['id'] ?? ($body['id'] ?? 0));
    if ($id <= 0) {
        json_fail(400, 'Valid publication id is required.');
    }

    $curStmt = $conn->prepare("SELECT * FROM publication WHERE id = ?");
    $curStmt->bind_param('i', $id);
    $curStmt->execute();
    $existing = $curStmt->get_result()->fetch_assoc();
    $curStmt->close();

    if (!$existing) {
        json_fail(404, 'Publication not found.');
    }

    $title = array_key_exists('title', $body) ? trim((string)$body['title']) : $existing['title'];
    $mediaType = array_key_exists('media_type', $body) ? trim((string)$body['media_type']) : $existing['media_type'];
    $year = array_key_exists('year', $body) ? ($body['year'] !== '' && $body['year'] !== null ? (int)$body['year'] : null) : $existing['year'];
    $publisherId = array_key_exists('publisher_id', $body) ? ($body['publisher_id'] !== '' && $body['publisher_id'] !== null ? (int)$body['publisher_id'] : null) : $existing['publisher_id'];
    $isbn = array_key_exists('isbn', $body) ? (trim((string)$body['isbn']) !== '' ? trim((string)$body['isbn']) : null) : $existing['isbn'];
    $language = array_key_exists('language', $body) ? (trim((string)$body['language']) !== '' ? trim((string)$body['language']) : null) : $existing['language'];
    $description = array_key_exists('description', $body) ? (trim((string)$body['description']) !== '' ? trim((string)$body['description']) : null) : $existing['description'];
    $pageCount = array_key_exists('page_count', $body) ? ($body['page_count'] !== '' && $body['page_count'] !== null ? (int)$body['page_count'] : null) : $existing['page_count'];

    if ($title === '' || mb_strlen($title) > 255) {
        json_fail(400, 'Title is required (max 255 characters).');
    }
    if (!in_array($mediaType, PUBLICATION_TYPES, true)) {
        json_fail(400, 'Invalid media_type.');
    }

    try {
        $stmt = $conn->prepare("
            UPDATE publication
            SET title = ?, media_type = ?, year = ?, publisher_id = ?, isbn = ?, language = ?, description = ?, page_count = ?
            WHERE id = ?
        ");
        $stmt->bind_param('ssiisssii', $title, $mediaType, $year, $publisherId, $isbn, $language, $description, $pageCount, $id);
        $stmt->execute();
        $stmt->close();

        json_ok(['id' => $id, 'message' => 'Publication updated.']);
    } catch (mysqli_sql_exception $e) {
        if ($e->getCode() === 1062) {
            json_fail(409, 'ISBN already exists.');
        }
        json_fail(500, 'Failed to update publication.');
    }
}

if ($method === 'DELETE') {
    $raw = json_decode(file_get_contents('php://input'), true);
    $id = (int)($_GET['id'] ?? (is_array($raw) ? ($raw['id'] ?? 0) : 0));
    if ($id <= 0) {
        json_fail(400, 'Valid publication id is required.');
    }

    try {
        $stmt = $conn->prepare("DELETE FROM publication WHERE id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $affected = $stmt->affected_rows;
        $stmt->close();

        if ($affected === 0) {
            json_fail(404, 'Publication not found.');
        }
        json_ok(['id' => $id, 'message' => 'Publication deleted.']);
    } catch (mysqli_sql_exception $e) {
        json_fail(409, 'Cannot delete publication while items, loans, or reservations exist.');
    }
}

json_fail(405, 'Method not allowed.');