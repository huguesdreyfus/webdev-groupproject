<?php
// api/api_loans.php - Secure JSON API for circulation (checkout, return, renew, list).

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../loans_helpers.php';

require_login();
csrf_check();

$method  = $_SERVER['REQUEST_METHOD'];
$isStaff = is_admin() || is_staff();
$actorId = (int) $_SESSION['user_id'];

if ($method === 'GET') {
    $allowedScopes = ['active', 'overdue', 'returned', 'all'];
    $allowedSorts  = ['due_asc', 'due_desc', 'recent'];

    $scope = (string) ($_GET['scope'] ?? ($isStaff ? 'active' : 'all'));
    if (!in_array($scope, $allowedScopes, true)) {
        json_fail(400, 'Invalid scope parameter.');
    }

    $sort = (string) ($_GET['sort'] ?? 'due_asc');
    if (!in_array($sort, $allowedSorts, true)) {
        json_fail(400, 'Invalid sort parameter.');
    }

    // Anti-IDOR: patrons can only list their own loans; staff/admin may filter by person_id.
    $personId = $isStaff ? (isset($_GET['person_id']) ? (int) $_GET['person_id'] : null) : $actorId;
    if ($personId !== null && $personId <= 0) {
        $personId = null;
    }

    $loans = list_loans($conn, $scope, $personId, $sort);
    json_ok(['loans' => $loans]);
}

if ($method === 'POST') {
    $body   = json_body();
    $action = (string) ($body['action'] ?? 'checkout');

    switch ($action) {
        case 'checkout':
            // Staff/admin can check out for any patron; patrons can only check out for themselves.
            $personId = $isStaff ? (int) ($body['person_id'] ?? 0) : $actorId;
            $itemId   = (int) ($body['item_id'] ?? 0);

            $res = checkout_loan($conn, $personId, $itemId);
            if (!$res['ok']) {
                json_fail($res['code'], $res['error']);
            }
            json_ok(['loan_id' => $res['loan_id'], 'due_date' => $res['due_date']], 201);

        case 'return':
            require_staff_or_admin();
            $loanId = (int) ($body['loan_id'] ?? 0);

            $res = return_loan($conn, $loanId);
            if (!$res['ok']) {
                json_fail($res['code'], $res['error']);
            }
            json_ok(['loan_id' => $loanId, 'returned' => true]);

        case 'renew':
            $loanId = (int) ($body['loan_id'] ?? 0);

            $res = renew_loan($conn, $loanId, $actorId, $isStaff);
            if (!$res['ok']) {
                json_fail($res['code'], $res['error']);
            }
            json_ok(['loan_id' => $loanId, 'due_date' => $res['due_date']]);

        default:
            json_fail(400, 'Unknown action.');
    }
}

json_fail(405, 'Method not allowed.');
