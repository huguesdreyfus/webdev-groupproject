<?php
    // users.php
    require_once __DIR__ . '/auth.php';
    require_once __DIR__ . '/config.php';
    require_once __DIR__ . '/users_helpers.php';
    require_staff_or_admin();
    csrf_check(); // Check CSRF token

    $message = "";

    if (isset($_POST['add_card'])) {
        $email    = trim((string)($_POST['email'] ?? ''));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = "<div class='alert alert-danger'>A valid email is required.</div>";
        } else {
            try {
                // Issue new card
                $conn->begin_transaction();
                $person_id  = db_select($conn,
                    "SELECT id FROM person WHERE email = ? AND deleted_at IS NULL",
                    [$email]);
                [$ok, $code] = add_library_card($conn, $person_id);

                if ($ok) {
                    $conn->commit();
                    $message = "<div class='alert alert-success'>Card issued successfully.</div>";
                } else {
                    $conn->rollback();
                    $reason = match ($code) {
                        1       => 'Internal error (erroneous expiration date).',
                        2       => 'This person does not exist or has been soft deleted.',
                        1062    => 'This person already has an active card, mark it lost or withdrawn first.',
                        default => 'The card could not be added.',
                    };
                    $message = "<div class='alert alert-danger'>$reason</div>";
                }
            } catch (mysqli_sql_exception $e) {
                $conn->rollback();
                $message = "<div class='alert alert-danger'>The card could not be issued.</div>";
            }
        }
    }

    
    $cards = mysqli_query($conn,
        "SELECT lc.id, lc.status AS card_status, lc.issued_at, lc.expires_at, p.first_name, p.last_name, p.email, p.status AS person_status, a.role
         FROM library_card lc
         INNER JOIN person p ON p.id = lc.person_id
         INNER JOIN account a ON a.person_id = lc.person_id
         WHERE p.deleted_at IS NULL
         GROUP BY p.id
         ORDER BY p.last_name, p.first_name, p.email");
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

            <!-- Add User Form -->
            <div class="col-md-4">
                <div class="card shadow-sm">
                    <div class="card-header bg-success text-white">
                        <h5 class="mb-0">Issue New Card</h5>
                    </div>
                    
                    <div class="card-body">
                        <form method="POST" action="">
                            <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">

                            <div class="mb-3">
                                <label for="email" class="form-label">Email</label>
                                <input type="email" class="form-control" id="email" name="email" maxlength="255" required>
                            </div>
            
                            <div class="d-grid">
                                <button type="submit" name="add_card" class="btn btn-success">Issue card</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- User list -->
            <div class="col-md-8">
                <div class="card shadow-sm">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">Cards List</h5>
                    </div>

                    <form name="deleteForm" method="POST" action="delete_user.php">
                        <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">

                        <div class="card-body">
                            <table class="table table-bordered table-striped align-middle mb-0">
                                <thead class="table-dark">
                                    <tr>
                                        <?php if (is_admin()): ?>
                                            <th class="text-center"><input type="checkbox" class="form-check-input" id="selectAll" title="Select all"></th>
                                        <?php endif; ?>
                                        <th>No</th>
                                        <th>Card Owner</th>
                                        <th>Role & Status</th>
                                        <th>Card #</th>
                                        <th>Expiration date</th>
                                        <th>Card Status</th>
                                    </tr>
                                </thead>
                                
                                <tbody>
                                    <?php $no = 1; while ($c = mysqli_fetch_assoc($cards)): ?>
                                        <?php $is_me = ($u['id'] == $_SESSION['user_id']); ?>
                                        <tr>
                                            <?php if (is_admin()): ?>
                                                <td class="text-center">
                                                    <!-- You cannot tick your own account -->
                                                    <input type="checkbox" class="form-check-input row-check" name="ids[]" value="<?= $u['id'] ?>" <?= $is_me ? 'disabled' : '' ?>>
                                                </td>
                                            <?php endif; ?>

                                            <td><?= $no++ ?></td>

                                            <td>
                                                <?= htmlspecialchars($u['first_name'] . ' ' . $u['last_name']). ' (' . $u['email'] . ')' ?>
                                                <?php if ($is_me): ?>
                                                    <span class="badge bg-info">you</span>
                                                <?php endif; ?>
                                            </td>

                                            //<td> <?= htmlspecialchars($u['email'] ?? '') ?> </td>

                                            <td>
                                                <?= htmlspecialchars(ucfirst($u['person_status']) . ' - ') ?>
                                                <?php if ($u['role'] !== null): ?>
                                                    <span class="badge <?= role_badge_class($u['role']) ?>">
                                                        <?= htmlspecialchars($u['role']) ?>
                                                    </span>
                                                <?php else: ?>
                                                    <span class="text-muted">no login</span>
                                                <?php endif; ?>
                                            </td>

                                            <td> <?= htmlspecialchars($u['id']) ?> </td>

                                            <td><?= htmlspecialchars($c['expires_at']) ?></td>

                                            <td> <?= htmlspecialchars(ucfirst($u['card_status'])) ?> </td>

                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>

                        <?php if (is_admin()): ?>
                            <div class="card-footer text-end">
                                <button type="submit" id="deleteBtn" class="btn btn-danger" disabled>Delete selected</button>
                            </div>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <?php if (is_admin()): ?>
        <script>
            const deleteForm = document.forms["deleteForm"];
            const selectAll = document.getElementById("selectAll");
            const deleteBtn = document.getElementById("deleteBtn");
            // Disabled boxes (your own account) are never selectable
            const boxes = document.querySelectorAll(".row-check:not(:disabled)");

            // Enable the button only when something is ticked, and keep "select all" in sync.
            function refresh() {
                const checked = document.querySelectorAll(".row-check:checked").length;

                deleteBtn.disabled = checked === 0;
                deleteBtn.textContent = checked ? "Delete selected (" + checked + ")" : "Delete selected";
                selectAll.checked = boxes.length > 0 && checked === boxes.length;
            }

            selectAll.addEventListener("change", () => {
                boxes.forEach(box => box.checked = selectAll.checked);
                refresh();
            });

            boxes.forEach(box => box.addEventListener("change", refresh));

            // Ask for confirmation before anything is deleted.
            deleteForm.addEventListener("submit", function(event) {
                const checked = document.querySelectorAll(".row-check:checked").length;

                if (!confirm("Delete " + checked + " selected user(s)? Their past orders are kept, but will no longer be linked to an account.")) {
                    event.preventDefault();
                }
            });
        </script>
    <?php endif; ?>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>