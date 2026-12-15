<?php
// loans.php - Staff/Admin circulation dashboard (checkout, return, renew, overdue list).

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/loans_helpers.php';

require_staff_or_admin();

$allowedScopes = ['active', 'overdue', 'returned', 'all'];
$allowedSorts  = ['due_asc', 'due_desc', 'recent'];

$scope = (string) ($_GET['scope'] ?? 'active');
if (!in_array($scope, $allowedScopes, true)) {
    $scope = 'active';
}

$sort = (string) ($_GET['sort'] ?? 'due_asc');
if (!in_array($sort, $allowedSorts, true)) {
    $sort = 'due_asc';
}

$loans = list_loans($conn, $scope, null, $sort);

// Eligible patrons: active person with an active, non-expired library card.
$patrons = db_select(
    $conn,
    "SELECT p.id, p.first_name, p.last_name, p.email, lc.id AS card_id
     FROM person p
     JOIN library_card lc ON lc.person_id = p.id
     WHERE p.deleted_at IS NULL
       AND p.status = 'active'
       AND lc.status = 'active'
       AND lc.expires_at >= CURDATE()
     ORDER BY p.last_name ASC, p.first_name ASC",
    []
) ?? [];

// Available items: in_circulation and not currently on an open loan.
$availableItems = db_select(
    $conn,
    "SELECT i.id, i.barcode, pub.title
     FROM item i
     JOIN publication pub ON i.publication_id = pub.id
     LEFT JOIN loan l ON l.item_id = i.id AND l.in_date IS NULL
     WHERE i.status = 'in_circulation'
       AND l.id IS NULL
     ORDER BY pub.title ASC, i.barcode ASC",
    []
) ?? [];

$csrf = htmlspecialchars(csrf_token());
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php include __DIR__ . '/head.php'; ?>
    <title>Circulation &amp; Loans</title>
</head>
<body class="bg-light">
    <?php include __DIR__ . '/navbar.php'; ?>

    <div class="container mt-4">
        <?php flash_show(); ?>

        <!-- Checkout Form -->
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-dark text-white">
                <h5 class="mb-0">New Checkout</h5>
            </div>
            <div class="card-body">
                <form method="POST" action="loan_action.php" class="row g-3 align-items-end">
                    <input type="hidden" name="csrf" value="<?= $csrf ?>">
                    <input type="hidden" name="action" value="checkout">
                    <input type="hidden" name="redirect" value="loans.php?scope=<?= htmlspecialchars($scope) ?>">

                    <div class="col-md-5">
                        <label for="person_id" class="form-label">Patron (Active Card)</label>
                        <select id="person_id" name="person_id" class="form-select" required>
                            <option value="">-- Select patron --</option>
                            <?php foreach ($patrons as $p): ?>
                                <option value="<?= (int) $p['id'] ?>">
                                    <?= htmlspecialchars($p['last_name'] . ', ' . $p['first_name']) ?>
                                    (Card #<?= (int) $p['card_id'] ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-5">
                        <label for="item_id" class="form-label">Available Item</label>
                        <select id="item_id" name="item_id" class="form-select" required>
                            <option value="">-- Select item --</option>
                            <?php foreach ($availableItems as $it): ?>
                                <option value="<?= (int) $it['id'] ?>">
                                    [<?= htmlspecialchars($it['barcode']) ?>] <?= htmlspecialchars($it['title']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-2 d-grid">
                        <button type="submit" class="btn btn-primary">Checkout</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Loans Table -->
        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h5 class="mb-0">Circulation Loans</h5>
                <div class="d-flex gap-2">
                    <?php foreach (['active' => 'Active', 'overdue' => 'Overdue', 'returned' => 'Returned', 'all' => 'All'] as $key => $label): ?>
                        <a href="loans.php?scope=<?= $key ?>&amp;sort=<?= htmlspecialchars($sort) ?>"
                           class="btn btn-sm <?= $scope === $key ? 'btn-light fw-bold' : 'btn-outline-light' ?>">
                            <?= $label ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped align-middle mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th>#</th>
                                <th>Patron</th>
                                <th>Item</th>
                                <th>Out Date</th>
                                <th>Due Date</th>
                                <th>Renewals</th>
                                <th>Status</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$loans): ?>
                                <tr>
                                    <td colspan="8" class="text-center text-muted py-4">No loans found for this filter.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($loans as $l): ?>
                                    <?php
                                        $isReturned = $l['in_date'] !== null;
                                        $isOverdue  = (bool) $l['is_overdue'];
                                    ?>
                                    <tr>
                                        <td><?= (int) $l['id'] ?></td>
                                        <td>
                                            <?= htmlspecialchars($l['patron_name']) ?>
                                            <?php if (!empty($l['patron_email'])): ?>
                                                <div class="small text-muted"><?= htmlspecialchars($l['patron_email']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <strong><?= htmlspecialchars($l['publication_title']) ?></strong>
                                            <div class="small text-muted">Barcode: <?= htmlspecialchars($l['barcode']) ?></div>
                                        </td>
                                        <td><?= htmlspecialchars($l['out_date']) ?></td>
                                        <td><?= htmlspecialchars($l['due_date']) ?></td>
                                        <td><?= (int) $l['renewal_count'] ?> / <?= LOAN_MAX_RENEWALS ?></td>
                                        <td>
                                            <?php if ($isReturned): ?>
                                                <span class="badge bg-success">Returned (<?= htmlspecialchars($l['in_date']) ?>)</span>
                                            <?php elseif ($isOverdue): ?>
                                                <span class="badge bg-danger">Overdue (<?= (int) $l['days_overdue'] ?>d)</span>
                                            <?php else: ?>
                                                <span class="badge bg-primary">Active</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end text-nowrap">
                                            <?php if (!$isReturned): ?>
                                                <form method="POST" action="loan_action.php" class="d-inline">
                                                    <input type="hidden" name="csrf" value="<?= $csrf ?>">
                                                    <input type="hidden" name="action" value="return">
                                                    <input type="hidden" name="loan_id" value="<?= (int) $l['id'] ?>">
                                                    <input type="hidden" name="redirect" value="loans.php?scope=<?= htmlspecialchars($scope) ?>">
                                                    <button type="submit" class="btn btn-sm btn-success">Return</button>
                                                </form>

                                                <?php if (!$isOverdue && (int) $l['renewal_count'] < LOAN_MAX_RENEWALS): ?>
                                                    <form method="POST" action="loan_action.php" class="d-inline">
                                                        <input type="hidden" name="csrf" value="<?= $csrf ?>">
                                                        <input type="hidden" name="action" value="renew">
                                                        <input type="hidden" name="loan_id" value="<?= (int) $l['id'] ?>">
                                                        <input type="hidden" name="redirect" value="loans.php?scope=<?= htmlspecialchars($scope) ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-primary">Renew</button>
                                                    </form>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="text-muted small">&mdash;</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
