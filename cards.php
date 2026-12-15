<?php
    // cards.php
    require_once __DIR__ . '/auth.php';
    require_once __DIR__ . '/config.php';
    require_once __DIR__ . '/users_helpers.php';
    require_staff_or_admin();
    csrf_check(); // Check CSRF token

    $page_title = 'Card Management';
    $message = "";

    if (isset($_POST['add_card'])) {
        // ----- Issue a new card, found by the person's email -----
        $email = trim((string)($_POST['email'] ?? ''));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = "<div class='alert alert-danger'>A valid email is required.</div>";
        } else {
            $rows = db_select($conn,
                "SELECT id, first_name, last_name FROM person WHERE email = ? AND deleted_at IS NULL",
                [$email]);

            if ($rows === null) {
                $message = "<div class='alert alert-danger'>Something went wrong, please try again.</div>";
            } elseif (empty($rows)) {
                $message = "<div class='alert alert-danger'>No person found with this email.</div>";
            } else {
                $person = $rows[0];
                [$ok, $code] = add_library_card($conn, (int)$person['id']);

                if ($ok) {
                    $card_number = (int)mysqli_insert_id($conn);   // the card id IS the card number
                    $owner = htmlspecialchars($person['first_name'] . ' ' . $person['last_name']);
                    $message = "<div class='alert alert-success'>Card <strong>#$card_number</strong> issued to $owner.</div>";
                } else {
                    $reason = match ($code) {
                        1       => 'Internal error (invalid expiration date).',
                        2       => 'This person does not exist or has been deleted.',
                        1062    => 'This person already has an active card. Mark it lost or revoked first.',
                        default => 'The card could not be issued.',
                    };
                    $message = "<div class='alert alert-danger'>$reason</div>";
                }
            }
        }
    } elseif (isset($_POST['update_card'])) {
        // ----- Change the status of a card (lost / revoked) -----
        $card_id    = (int)($_POST['card_id'] ?? 0);
        $new_status = (string)($_POST['new_status'] ?? '');

        [$ok, $code] = update_library_card($conn, $card_id, $new_status);

        if ($ok) {
            $message = "<div class='alert alert-success'>Card #$card_id is now " . htmlspecialchars($new_status) . ".</div>";
        } else {
            $reason = match ($code) {
                1       => 'Invalid card status.',
                2       => 'Card not found.',
                1062    => 'This person already has another active card.',
                default => 'The card could not be updated.',
            };
            $message = "<div class='alert alert-danger'>$reason</div>";
        }
    }

    // One row per card (replaced and lost cards stay visible as history).
    // LEFT JOIN on account: patrons registered at the desk have a card but no login yet.
    $cards = mysqli_query($conn,
        "SELECT lc.id, lc.person_id, lc.status AS card_status, lc.issued_at, lc.expires_at,
                p.first_name, p.last_name, p.email, p.status AS person_status, a.role
         FROM library_card lc
         INNER JOIN person p ON p.id = lc.person_id
         LEFT JOIN account a ON a.person_id = p.id
         WHERE p.deleted_at IS NULL
         ORDER BY p.last_name, p.first_name, p.id, lc.issued_at DESC, lc.id DESC");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <?php include 'head.php'; ?>
    <title>Card Management</title>
</head>

<body class="bg-light">
    <?php include 'navbar.php'; ?>
    <div class="container mt-4">
        <?php flash_show(); ?>
        <?= $message ?>
        <div class="row g-4">

            <!-- Issue card form -->
            <div class="col-md-4">
                <div class="card shadow-sm">
                    <div class="card-header bg-success text-white">
                        <h5 class="mb-0">Issue New Card</h5>
                    </div>
                    
                    <div class="card-body">
                        <form method="POST" action="cards.php">
                            <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">

                            <div class="mb-3">
                                <label for="email" class="form-label">Email</label>
                                <input type="email" class="form-control" id="email" name="email" maxlength="255" required>
                                <div class="form-text">The person must already be registered. The card is valid for one year.</div>
                            </div>
            
                            <div class="d-grid">
                                <button type="submit" name="add_card" class="btn btn-success">Issue card</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Cards list -->
            <div class="col-md-8">
                <div class="card shadow-sm">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">Cards List</h5>
                    </div>

                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered table-striped align-middle mb-0">
                                <thead class="table-dark">
                                    <tr>
                                        <th>No</th>
                                        <th>Card Owner</th>
                                        <th>Role &amp; Status</th>
                                        <th>Card #</th>
                                        <th>Expiration date</th>
                                        <th>Card Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                
                                <tbody>
                                    <?php $no = 1; while ($c = mysqli_fetch_assoc($cards)): ?>
                                        <?php $is_me = ($c['person_id'] == $_SESSION['user_id']); ?>
                                        <tr>
                                            <td><?= $no++ ?></td>

                                            <td>
                                                <?= htmlspecialchars($c['first_name'] . ' ' . $c['last_name']) ?>
                                                <?php if (!empty($c['email'])): ?>
                                                    <br><small class="text-muted"><?= htmlspecialchars($c['email']) ?></small>
                                                <?php endif; ?>
                                                <?php if ($is_me): ?>
                                                    <span class="badge bg-info">you</span>
                                                <?php endif; ?>
                                            </td>

                                            <td>
                                                <?= htmlspecialchars(ucfirst($c['person_status'])) ?> -
                                                <?php if ($c['role'] !== null): ?>
                                                    <span class="badge <?= badge_colour(ROLE_COLORS, $c['role']) ?>">
                                                        <?= htmlspecialchars(ucfirst($c['role'])) ?>
                                                    </span>
                                                <?php else: ?>
                                                    <span class="text-muted">no login</span>
                                                <?php endif; ?>
                                            </td>

                                            <td><?= (int)$c['id'] ?></td>

                                            <td><?= htmlspecialchars($c['expires_at']) ?></td>

                                            <td>
                                                <span class="badge <?= badge_colour(CARD_STATUSES_COLORS, $c['card_status']) ?>">
                                                    <?= htmlspecialchars(ucfirst($c['card_status'])) ?>
                                                </span>
                                            </td>

                                            <td>
                                                <?php if ($c['card_status'] === 'active'): ?>
                                                    <form method="POST" action="cards.php" class="d-inline">
                                                        <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">
                                                        <input type="hidden" name="update_card" value="1">
                                                        <input type="hidden" name="card_id" value="<?= (int)$c['id'] ?>">
                                                        <button type="submit" name="new_status" value="lost" class="btn btn-warning btn-sm">Mark lost</button>
                                                        <button type="submit" name="new_status" value="revoked" class="btn btn-danger btn-sm">Revoke</button>
                                                    </form>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
