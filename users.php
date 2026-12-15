<?php
    // users.php
    require_once __DIR__ . '/auth.php';
    require_once __DIR__ . '/config.php';
    require_once __DIR__ . '/users_helpers.php';
    require_staff_or_admin();
    csrf_check(); // Check CSRF token

    $message = "";

    if (isset($_POST['add_person'])) {
        $email    = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $role     = (string)($_POST['role'] ?? ROLE_CUSTOMER);
        if (!is_admin()) {
            $role = ROLE_CUSTOMER; // staff can only add patrons
        }

        if (strlen($password) < 6) {
            $message = "<div class='alert alert-danger'>Password must be at least 6 characters.</div>";
        } elseif (!in_array($role, [ROLE_ADMIN, ROLE_STAFF, ROLE_CUSTOMER], true)) {
            $message = "<div class='alert alert-danger'>Invalid role.</div>";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = "<div class='alert alert-danger'>A valid email is required (it is the login).</div>";
        } else {
            try {
                // Person and account are created together: both succeed or neither does
                $conn->begin_transaction();

                [$ok, $code] = add_person($conn, [
                    'first_name'    => $_POST['first_name'] ?? '',
                    'last_name'     => $_POST['last_name'] ?? '',
                    'email'         => $email,
                    'phone'         => $_POST['phone'] ?? '',
                    'address_line1' => $_POST['address_line1'] ?? '',
                    'address_line2' => $_POST['address_line2'] ?? '',
                    'city'          => $_POST['city'] ?? '',
                    'postal_code'   => $_POST['postal_code'] ?? '',
                    'country'       => $_POST['country'] ?? '',
                ]);

                if ($ok) {
                    $person_id = mysqli_insert_id($conn);   // read right after the insert
                    [$ok, $code] = db_execute($conn,
                        "INSERT INTO account (person_id, password_hash, role) VALUES (?, ?, ?)",
                        [$person_id, password_hash($password, PASSWORD_DEFAULT), $role]);
                }

                if ($ok) {
                    $conn->commit();
                    $message = "<div class='alert alert-success'>Person added successfully.</div>";
                } else {
                    $conn->rollback();
                    $reason = match ($code) {
                        1       => 'First name and last name are required.',
                        1062    => 'This email is already registered.',
                        1406    => 'A value is too long (the country must be a 2-letter code).',
                        default => 'The person could not be added.',
                    };
                    $message = "<div class='alert alert-danger'>$reason</div>";
                }
            } catch (mysqli_sql_exception $e) {
                $conn->rollback();
                $message = "<div class='alert alert-danger'>The person could not be added.</div>";
            }
        }
    }

    // LEFT JOIN: a person without a login account (e.g. registered at the desk) is still listed
    $users = mysqli_query($conn,
        "SELECT p.id, p.first_name, p.last_name, p.email, p.status, a.role
         FROM person p
         LEFT JOIN account a ON a.person_id = p.id
         WHERE p.deleted_at IS NULL
         ORDER BY p.last_name, p.first_name, p.email");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <?php include 'head.php'; ?>
    <title>User Management</title>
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
                        <h5 class="mb-0">Add User</h5>
                    </div>
                    
                    <div class="card-body">
                        <form method="POST" action="users.php">
                            <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">
                            
                             <div class="mb-3">
                                <label for="first_name" class="form-label">First name (*)</label>
                                <input type="text" class="form-control" id="first_name" name="first_name" maxlength="100" required>
                            </div>

                            <div class="mb-3">
                                <label for="last_name" class="form-label">Last name (*)</label>
                                <input type="text" class="form-control" id="last_name" name="last_name" maxlength="100" required>
                            </div>

                            <div class="mb-3">
                                <label for="email" class="form-label">Email (login) (*)</label>
                                <input type="email" class="form-control" id="email" name="email" maxlength="255" required>
                            </div>
            
                            <div class="mb-3">
                                <label for="password" class="form-label">Password (*)</label>
                                <input type="password" class="form-control" id="password" name="password" minlength="6" required>
                            </div>

                            <div class="mb-3">
                                <label for="phone" class="form-label">Phone</label>
                                <input type="text" class="form-control" id="phone" name="phone" maxlength="30">
                            </div>

                            <div class="mb-3">
                                <label for="address_line1" class="form-label">Address line 1</label>
                                <input type="text" class="form-control" id="address_line1" name="address_line1" maxlength="255">
                            </div>

                            <div class="mb-3">
                                <label for="address_line2" class="form-label">Address line 2</label>
                                <input type="text" class="form-control" id="address_line2" name="address_line2" maxlength="255">
                            </div>

                            <div class="mb-3">
                                <label for="city" class="form-label">City</label>
                                <input type="text" class="form-control" id="city" name="city" maxlength="100">
                            </div>

                            <div class="mb-3">
                                <label for="postal_code" class="form-label">Postal code</label>
                                <input type="text" class="form-control" id="postal_code" name="postal_code" maxlength="20">
                            </div>

                            <div class="mb-3">
                                <label for="country" class="form-label">Country (2-letter code)</label>
                                <input type="text" class="form-control" id="country" name="country" maxlength="2">
                            </div>
            
                            <div class="mb-4">
                                <label for="role" class="form-label">Role</label>
                                <?php if (is_admin()): ?>
                                    <select class="form-select" id="role" name="role">
                                        <option value="<?= ROLE_CUSTOMER ?>" selected>Patron</option>
                                        <option value="<?= ROLE_STAFF ?>">Librarian</option>
                                        <option value="<?= ROLE_ADMIN ?>">Admin</option>
                                    </select>
                                <?php elseif (is_staff()): ?>
                                    <input type="text" class="form-control" id="role" value="<?= ucfirst(ROLE_CUSTOMER) ?>" readonly>
                                    <input type="hidden" name="role" value="<?= ROLE_CUSTOMER ?>">
                                <?php endif; ?>
                            </div>
            
                            <div class="d-grid">
                                <button type="submit" name="add_person" class="btn btn-success">Save User</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- User list -->
            <div class="col-md-8">
                <div class="card shadow-sm">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">User List</h5>
                    </div>

                    <form name="deleteForm" method="POST" action="delete_user.php">
                        <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">

                        <div class="card-body">
                            <?php
                                // Group people by role, in a fixed order (admins first, people without a login last)
                                $role_labels = [
                                    ROLE_ADMIN    => 'Admins',
                                    ROLE_STAFF    => 'Librarians',
                                    ROLE_CUSTOMER => 'Patrons',
                                    'no_login'    => 'No login',
                                ];
                                $by_role = array_fill_keys(array_keys($role_labels), []);

                                while ($row = mysqli_fetch_assoc($users)) {
                                    $key = $row['role'] ?? 'no_login';   // a person without an account has role NULL
                                    $by_role[$key][] = $row;
                                }
                                $by_role = array_filter($by_role);       // drop empty groups
                                $colspan = is_admin() ? 6 : 5;           // must match the number of columns below
                            ?>
                            <table class="table table-bordered table-striped align-middle mb-0">
                                <thead class="table-dark">
                                    <tr>
                                        <?php if (is_admin()): ?>
                                            <th class="text-center"><input type="checkbox" class="form-check-input" id="selectAll" title="Select all"></th>
                                        <?php endif; ?>
                                        <th>No</th>
                                        <th>Name</th>
                                        <th>Email</th>
                                        <th>Role</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>

                                <?php if (!$by_role): ?>
                                    <tbody>
                                        <tr><td colspan="<?= $colspan ?>" class="text-center text-muted py-4">No users yet.</td></tr>
                                    </tbody>
                                <?php endif; ?>

                                <?php foreach ($by_role as $role_key => $people): ?>
                                    <tbody>
                                        <tr class="table-secondary">
                                            <th colspan="<?= $colspan ?>" id="role-<?= htmlspecialchars($role_key) ?>">
                                                <?= htmlspecialchars($role_labels[$role_key] ?? ucfirst($role_key)) ?>
                                                <span class="badge bg-secondary ms-1"><?= count($people) ?></span>
                                            </th>
                                        </tr>

                                        <?php $no = 1; foreach ($people as $u): ?>
                                            <?php $is_me = ($u['id'] == $_SESSION['user_id']); ?>
                                            <tr>
                                                <?php if (is_admin()): ?>
                                                    <td class="text-center">
                                                        <!-- You cannot tick your own account -->
                                                        <input type="checkbox" class="form-check-input row-check" name="ids[]" value="<?= (int) $u['id'] ?>" <?= $is_me ? 'disabled' : '' ?>>
                                                    </td>
                                                <?php endif; ?>

                                                <td><?= $no++ ?></td>

                                                <td>
                                                    <?= htmlspecialchars($u['first_name'] . ' ' . $u['last_name']) ?>
                                                    <?php if ($is_me): ?>
                                                        <span class="badge bg-info">you</span>
                                                    <?php endif; ?>
                                                </td>

                                                <td><?= htmlspecialchars($u['email'] ?? '') ?></td>

                                                <td>
                                                    <?php if ($u['role'] !== null): ?>
                                                        <span class="badge <?= badge_colour(ROLE_COLORS, $u['role']) ?>">
                                                            <?= htmlspecialchars(ucfirst($u['role'])) ?>
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="text-muted">no login</span>
                                                    <?php endif; ?>
                                                </td>

                                                <td>
                                                    <span class="badge <?= badge_colour(PERSON_STATUSES_COLORS, $u['status']) ?>">
                                                        <?= htmlspecialchars(ucfirst($u['status'])) ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                <?php endforeach; ?>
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