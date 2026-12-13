<?php
    // login.php
    require_once 'auth.php';
    require_once 'config.php';
    csrf_check(); // Check CSRF token

    // Already logged in? Go straight to the dashboard
    if (isset($_SESSION['user_id'])) {
        header("Location: index.php");
        exit;
    }

    const MAX_ATTEMPTS = 5;
    const LOCK_MINUTES = 15;
    $generic = 'Invalid credentials, or account temporarily locked.';

    $error = "";
    if (isset($_POST['login'])) {
        $email      = trim((string)($_POST['email'] ?? ''));
        $password   = (string)($_POST['password'] ?? '');

        $stmt = mysqli_prepare($conn, 
            "SELECT p.id, p.email, p.first_name, a.password_hash, a.role,
                    a.failed_attempts, (a.locked_until > NOW()) AS is_locked,
                    (a.locked_until IS NOT NULL AND a.locked_until <= NOW()) AS lock_expired
            FROM person p JOIN account a ON a.person_id = p.id
            WHERE p.email = ? AND p.deleted_at IS NULL"
        );
        mysqli_stmt_bind_param($stmt, 's', $email);
        mysqli_stmt_execute($stmt);
        $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        // Unknown email: still do the hashing work so response time doesn't reveal it
        $hash = $user['password_hash'] ?? password_hash('dummy', PASSWORD_DEFAULT);

        if ($user && $user['is_locked']) {
            $error = $generic; // don't even check the password
        } elseif (!password_verify($password, $hash) || !$user) {
            if ($user) {
                // Lock just expired: start counting from zero again
                if ($user['lock_expired']) {
                    $conn->query("UPDATE account SET failed_attempts = 0, locked_until = NULL
                                WHERE person_id = " . (int)$user['id']);
                }
                // MySQL evaluates SET left to right, so the 2nd expression sees the incremented value
                $u = $conn->prepare(
                    "UPDATE account
                    SET failed_attempts = failed_attempts + 1,
                        locked_until = IF(failed_attempts >= ?, NOW() + INTERVAL ? MINUTE, locked_until)
                    WHERE person_id = ?"
                );
                $max = MAX_ATTEMPTS; $mins = LOCK_MINUTES;
                $u->bind_param('iii', $max, $mins, $user['id']);
                $u->execute();
            }
            $error = $generic;
        } else {
            // Successful login: reset failed attempts and lock
            $conn->query("UPDATE account SET failed_attempts = 0, locked_until = NULL, last_login_at = NOW() WHERE person_id = " . (int)$user['id']);
            session_regenerate_id(true); // Prevent session fixation
            unset($_SESSION['csrf']);
            $_SESSION['user_id']        = $user['id'];
            $_SESSION['email']          = $user['email'];
            $_SESSION['username']       = $user['first_name'];
            $_SESSION['role']           = $user['role'];
            $_SESSION['login_at']       = time(); // Set login time
            $_SESSION['last_activity']  = time(); // Set last activity time

            header("Location: index.php");
            exit;
        }
    }
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light">
    <div class="container">
        <div class="row justify-content-center" style="margin-top: 15vh;">
            <div class="col-md-4">
                <div class="card shadow-sm">
                    <div class="card-header bg-dark text-white text-center">
                        <h5 class="mb-0">(•⩊•) Uwu Café - Friend Login (•⩊•)</h5>
                    </div>
                    
                    <div class="card-body">
                        <?php flash_show(); ?>
                        <?php if (isset($_GET['expired']) && !$error): ?>
                            <div class="alert alert-warning py-2">Your session expired. Please log in again.</div>
                        <?php endif; ?>
                        <?php if ($error): ?>
                            <div class="alert alert-danger py-2"><?= $error ?></div>
                        <?php endif; ?>
                        
                        <form method="POST" action="">
                            <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">
                            
                            <div class="mb-3">
                                <label for="email" class="form-label">Email</label>
                                <input type="email" class="form-control" id="email" name="email" required autofocus>
                            </div>
                            
                            <div class="mb-4">
                                <label for="password" class="form-label">Password</label>
                                <input type="password" class="form-control" id="password" name="password" required>
                            </div>
                        
                            <div class="d-grid">
                                <button type="submit" name="login" class="btn btn-dark">Login</button>
                            </div>
                        </form>

                        <p class="text-center small mt-3 mb-0">
                            New here? <a href="register.php">Join the Uwu Family</a> &middot;
                            <a href="index.php">Order as a guest</a>
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
