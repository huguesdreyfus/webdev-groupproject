<?php
// loan_action.php - POST handler for checkout, return, and renew forms.

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/loans_helpers.php';

require_login();
csrf_check();

$isStaff = is_admin() || is_staff();
$defaultRedirect = $isStaff ? 'loans.php' : 'my_loans.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: {$defaultRedirect}");
    exit;
}

// Whitelist redirect target to prevent open-redirect attacks.
$rawRedirect = (string) ($_POST['redirect'] ?? '');
$redirect = $defaultRedirect;
if (preg_match('/^(loans\.php(\?scope=(active|overdue|returned|all))?|my_loans\.php)$/', $rawRedirect)) {
    $redirect = $rawRedirect;
}

$action  = (string) ($_POST['action'] ?? '');
$actorId = (int) $_SESSION['user_id'];

switch ($action) {
    case 'checkout':
        require_staff_or_admin();
        $personId = (int) ($_POST['person_id'] ?? 0);
        $itemId   = (int) ($_POST['item_id'] ?? 0);

        $res = checkout_loan($conn, $personId, $itemId);
        if ($res['ok']) {
            flash_set('success', "Loan #{$res['loan_id']} created. Due date: {$res['due_date']}.");
        } else {
            flash_set('danger', $res['error'] ?? 'Checkout failed.');
        }
        break;

    case 'return':
        require_staff_or_admin();
        $loanId = (int) ($_POST['loan_id'] ?? 0);

        $res = return_loan($conn, $loanId);
        if ($res['ok']) {
            flash_set('success', "Loan #{$loanId} marked as returned.");
        } else {
            flash_set('danger', $res['error'] ?? 'Return failed.');
        }
        break;

    case 'renew':
        $loanId = (int) ($_POST['loan_id'] ?? 0);

        $res = renew_loan($conn, $loanId, $actorId, $isStaff);
        if ($res['ok']) {
            flash_set('success', "Loan #{$loanId} renewed. New due date: {$res['due_date']}.");
        } else {
            flash_set('danger', $res['error'] ?? 'Renewal failed.');
        }
        break;

    default:
        flash_set('danger', 'Unknown circulation action.');
        break;
}

header("Location: {$redirect}");
exit;
