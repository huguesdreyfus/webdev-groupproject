<?php
// my_loans.php - Patron's personal loan history (IDOR-safe: strictly filtered by session user_id).

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/loans_helpers.php';

require_order_rights();

$actorId = (int) $_SESSION['user_id'];
$loans   = list_loans($conn, 'all', $actorId, 'recent');
$csrf    = htmlspecialchars(csrf_token());
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php include __DIR__ . '/head.php'; ?>
    <title>My Loans</title>
</head>
<body class="bg-light">
    <?php include __DIR__ . '/navbar.php'; ?>

    <div class="container mt-4">
        <?php flash_show(); ?>

        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0">My Loans</h5>
            </div>

            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped align-middle mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th>Title</th>
                                <th>Barcode</th>
                                <th>Out Date</th>
                                <th>Due Date</th>
                                <th>Returned Date</th>
                                <th>Renewals</th>
                                <th>Status</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$loans): ?>
                                <tr>
                                    <td colspan="8" class="text-center text-muted py-4">You have no loan history yet.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($loans as $l): ?>
                                    <?php
                                        $isReturned = $l['in_date'] !== null;
                                        $isOverdue  = (bool) $l['is_overdue'];
                                        $canRenew   = !$isReturned && !$isOverdue && (int) $l['renewal_count'] < LOAN_MAX_RENEWALS;
                                    ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars($l['publication_title']) ?></strong></td>
                                        <td><?= htmlspecialchars($l['barcode']) ?></td>
                                        <td><?= htmlspecialchars($l['out_date']) ?></td>
                                        <td><?= htmlspecialchars($l['due_date']) ?></td>
                                        <td><?= $isReturned ? htmlspecialchars($l['in_date']) : '<span class="text-muted">&mdash;</span>' ?></td>
                                        <td><?= (int) $l['renewal_count'] ?> / <?= LOAN_MAX_RENEWALS ?></td>
                                        <td>
                                            <?php if ($isReturned): ?>
                                                <span class="badge bg-success">Returned</span>
                                            <?php elseif ($isOverdue): ?>
                                                <span class="badge bg-danger">Overdue (<?= (int) $l['days_overdue'] ?>d)</span>
                                            <?php else: ?>
                                                <span class="badge bg-primary">Active</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end">
                                            <?php if ($canRenew): ?>
                                                <form method="POST" action="loan_action.php" class="d-inline">
                                                    <input type="hidden" name="csrf" value="<?= $csrf ?>">
                                                    <input type="hidden" name="action" value="renew">
                                                    <input type="hidden" name="loan_id" value="<?= (int) $l['id'] ?>">
                                                    <input type="hidden" name="redirect" value="my_loans.php">
                                                    <button type="submit" class="btn btn-sm btn-outline-primary">Renew</button>
                                                </form>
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
