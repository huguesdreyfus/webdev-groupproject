<?php
    // register.php - public sign-up. New accounts are ALWAYS customers:
    // the role is never read from the form, so nobody can register themselves as admin.

    /*
        Three outcomes, decided by looking the email up (soft-deleted people included):
            1. Email unknown, no card number  -> create person + account (no card issued).
            2. Email belongs to an active person without account, and the card number is one of
               that person's active, unexpired cards -> create the account for that person.
            3. Anything else (suspended/expired/deleted person, no or wrong card, ...)
               -> ONE identical "please visit the library" message, so the page never reveals why.
        Known limitation: no email verification, and the attempt throttle lives in the session
        (it slows down card-number guessing but a client that drops its cookie can reset it).
    */
        
    require_once __DIR__ . '/auth.php';
    require_once __DIR__ . '/config.php';
    require_once __DIR__ . '/users_helpers.php';
    csrf_check(); // Check CSRF token

    // Already logged in? Nothing to register
    if (isset($_SESSION['user_id'])) {
        header("Location: index.php");
        exit;
    }

    const REG_MAX_FAILS    = 5;     // wrong card attempts before a cool-down
    const REG_LOCK_SECONDS = 900;   // 15 minutes

    function note_failed_card_attempt(): void {
        $_SESSION['reg_fails'] = ($_SESSION['reg_fails'] ?? 0) + 1;
        if ($_SESSION['reg_fails'] >= REG_MAX_FAILS) {
            $_SESSION['reg_locked_until'] = time() + REG_LOCK_SECONDS;
            $_SESSION['reg_fails'] = 0;
        }
    }

    $message = "";
    $first_name = "";
    $last_name = "";
    $email = "";
    $card_raw   = "";

    $msg_in_person = "<div class='alert alert-warning'>We couldn't set up your account online. Please visit the library in person and a librarian will help you.</div>";
    $msg_error     = "<div class='alert alert-danger'>Something went wrong, please try again.</div>";
    
    if (isset($_POST['register'])) {
        $first_name = trim((string)($_POST['first_name'] ?? ''));
        $last_name  = trim((string)($_POST['last_name'] ?? ''));
        $email      = trim((string)($_POST['email'] ?? ''));
        $card_raw   = trim((string)($_POST['card_number'] ?? ''));
        $password   = (string)($_POST['password'] ?? '');
        $confirm    = (string)($_POST['confirm'] ?? '');

        if ($email === "" || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = "<div class='alert alert-danger'>Please enter a valid email address.</div>";
        } elseif (strlen($password) < 6) {
            $message = "<div class='alert alert-danger'>Password must be at least 6 characters.</div>";
        } elseif ($password !== $confirm) {
            $message = "<div class='alert alert-danger'>The two passwords do not match.</div>";
        } elseif ($card_raw !== "" && ($_SESSION['reg_locked_until'] ?? 0) > time()) {
            $message = "<div class='alert alert-danger'>Too many attempts. Please try again later, or visit the library in person.</div>";
        } elseif ($card_raw !== "" && !preg_match('/^\d{1,18}$/', $card_raw)) {
            note_failed_card_attempt();
            $message = $msg_in_person;
        } else {
            // Look the email up, soft-deleted people included (email is UNIQUE across all rows)
            $rows = db_select($conn,
                "SELECT p.id, p.status, p.deleted_at, a.person_id AS account_id
                 FROM person p
                 LEFT JOIN account a ON a.person_id = p.id
                 WHERE p.email = ?",
                [$email]);

            if ($rows === null) {
                $message = $msg_error;
            } else {
                $existing = $rows[0] ?? null;

                if ($existing === null && $card_raw === "") {
                    // ----- Option 1: completely new person -----
                    if ($first_name === "" || mb_strlen($first_name) > 50) {
                        $message = "<div class='alert alert-danger'>Please enter a first name (max 50 characters).</div>";
                    } elseif ($last_name === "" || mb_strlen($last_name) > 50) {
                        $message = "<div class='alert alert-danger'>Please enter a last name (max 50 characters).</div>";
                    } else {
                        try {
                            // Person and account are created together: both succeed or neither does
                            mysqli_begin_transaction($conn);

                            [$ok, $code] = add_person($conn, [
                                'first_name' => $first_name,
                                'last_name'  => $last_name,
                                'email'      => $email,
                            ]);
                            if ($ok) {
                                $pid = mysqli_insert_id($conn);   // read right after the insert
                                [$ok, $code] = db_execute($conn,
                                    "INSERT INTO account (person_id, password_hash, role) VALUES (?, ?, ?)",
                                    [$pid, password_hash($password, PASSWORD_DEFAULT), ROLE_CUSTOMER]);
                            }

                            if ($ok) {
                                mysqli_commit($conn);
                                flash_set('success', "Account created. You can log in now.");
                                header("Location: login.php");
                                exit; // Stop the script after redirecting
                            }

                            mysqli_rollback($conn);
                            // 1062 = duplicate email (e.g. two sign-ups at the same moment)
                            $message = ($code === 1062)
                                ? "<div class='alert alert-danger'>That email is already registered.</div>"
                                : $msg_error;
                        } catch (mysqli_sql_exception $e) {
                            mysqli_rollback($conn);
                            $message = $msg_error;
                        }
                    }
                } elseif ($existing !== null && $existing['deleted_at'] === null && $existing['account_id'] !== null) {
                    // This person already has a login
                    $message = "<div class='alert alert-info'>An account already exists for this email. <a href='login.php'>Log in</a> instead.</div>";
                } else {
                    // ----- Option 2 (claim an existing patron record) or option 3 (in person) -----
                    $card_ok = false;
                    if ($existing !== null
                        && $existing['deleted_at'] === null
                        && $existing['status'] === 'active'
                        && $card_raw !== "") {
                        // The card must belong to THIS person, be active and not expired
                        $card_rows = db_select($conn,
                            "SELECT id FROM library_card
                             WHERE id = ? AND person_id = ? AND status = 'active' AND expires_at >= CURDATE()",
                            [(int)$card_raw, (int)$existing['id']]);
                        $card_ok = !empty($card_rows);
                    }

                    if ($card_ok) {
                        [$ok, $code] = db_execute($conn,
                            "INSERT INTO account (person_id, password_hash, role) VALUES (?, ?, ?)",
                            [(int)$existing['id'], password_hash($password, PASSWORD_DEFAULT), ROLE_CUSTOMER]);

                        if ($ok) {
                            unset($_SESSION['reg_fails'], $_SESSION['reg_locked_until']);
                            flash_set('success', "Your account is ready. You can log in now.");
                            header("Location: login.php");
                            exit;
                        }
                        $message = ($code === 1062)
                            ? "<div class='alert alert-info'>An account already exists for this email. <a href='login.php'>Log in</a> instead.</div>"
                            : $msg_error;
                    } else {
                        if ($card_raw !== "") {
                            note_failed_card_attempt();
                        }
                        $message = $msg_in_person;
                    }
                }
            }
        }
    }
?>

<!DOCTYPE html>
<html lang="en">

    <head>
        <?php include 'head.php'; ?>
        <title>Register</title>
    </head>

    <body class="bg-light">
        <?php include 'navbar.php'; ?>

        <div class="container mt-5">
            <div class="row justify-content-center">
                <div class="col-md-6">
                    <?= $message ?>
                    <div class="card shadow-sm">
                        <div class="card-header bg-success text-white">
                            <h5 class="mb-0">Create an account!</h5>
                        </div>
                        <div class="card-body">
                            <form name="userForm" method="POST" action="register.php">
                                <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">

                                <div class="mb-3">
                                    <label for="card_number" class="form-label">Library card number <span class="text-muted">(optional)</span></label>
                                    <input type="text" class="form-control" id="card_number" name="card_number" inputmode="numeric" pattern="[0-9]*" maxlength="18" value="<?= htmlspecialchars($card_raw) ?>">
                                    <div class="form-text">
                                        Already have a library card? Enter its number and your email below to link your account. You don't need to fill in your name.
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label for="first_name" class="form-label">First Name</label>
                                    <input type="text" class="form-control" id="first_name" name="first_name" maxlength="50" value="<?= htmlspecialchars($first_name) ?>">
                                </div>
                                <div class="mb-3">
                                    <label for="last_name" class="form-label">Last Name</label>
                                    <input type="text" class="form-control" id="last_name" name="last_name" maxlength="50" value="<?= htmlspecialchars($last_name) ?>">
                                </div>
                                <div class="mb-3">
                                    <label for="email" class="form-label">Email</label>
                                    <input type="email" class="form-control" id="email" name="email" maxlength="100" value="<?= htmlspecialchars($email) ?>" required>
                                </div>
                                <div class="mb-3"> 
                                    <label for="password" class="form-label">Password</label> 
                                    <input type="password" class="form-control" id="password" name="password" minlength="6" required> 
                                </div> 
                                <div class="mb-3"> 
                                    <label for="confirm" class="form-label">Confirm password</label> 
                                    <input type="password" class="form-control" id="confirm" name="confirm" minlength="6" required> 
                                </div> 
                                <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                                    <a href="index.php" class="btn btn-secondary">
                                        Cancel
                                    </a>
                                    <button type="submit" name="register" class="btn btn-success">
                                        Register
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Bootstrap 5 JS Bundle -->
        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    </body>
</html>
