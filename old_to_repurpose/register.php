<?php
    // register.php - public sign-up. New accounts are ALWAYS customers:
    // the role is never read from the form, so nobody can register themselves as admin.
    require_once 'auth.php';
    require_once 'config.php';
    csrf_check(); // Check CSRF token

    // Already logged in? Nothing to register
    if (isset($_SESSION['user_id'])) {
        header("Location: index.php");
        exit;
    }

    $message = "";
    $first_name = "";
    $last_name = "";
    $email = "";
    
    if (isset($_POST['register'])) {
        $first_name = trim($_POST['first_name']);
        $last_name = trim($_POST['last_name']);
        $email = trim($_POST['email']);
        $password = $_POST['password'];
        $confirm  = $_POST['confirm'];
        
        if ($first_name === "" || mb_strlen($first_name) > 50) {
            $message = "<div class='alert alert-danger'>Please choose a first name (max 50 characters).</div>";
        } elseif ($last_name === "" || mb_strlen($last_name) > 50) {
            $message = "<div class='alert alert-danger'>Please choose a last name (max 50 characters).</div>";
        } elseif ($email === "" || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = "<div class='alert alert-danger'>Please enter a valid email address.</div>";
        } elseif (strlen($password) < 6) {
            $message = "<div class='alert alert-danger'>Password must be at least 6 characters.</div>";
        } elseif ($password !== $confirm) {
            $message = "<div class='alert alert-danger'>The two passwords do not match.</div>";
        } else {
            begin_transaction($conn);
            try {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $role = ROLE_CUSTOMER;

                $stmt_p = mysqli_prepare($conn, "INSERT INTO person (first_name, last_name, email) VALUES (?, ?, ?)");
                mysqli_stmt_bind_param($stmt_p, "sss", $first_name, $last_name, $email);
                mysqli_stmt_execute($stmt_p);
                $pid = mysqli_insert_id($conn);

                $stmt_a = mysqli_prepare($conn, "INSERT INTO account (person_id, password_hash, role) VALUES (?, ?, ?)");
                mysqli_stmt_bind_param($stmt_a, "iss", $pid, $hash, $role);
                mysqli_stmt_execute($stmt_a);

                commit_transaction($conn);
                flash_set('success', "Account created. You can log in now.");
                header("Location: login.php");
                exit; // Stop the script after redirecting
            } catch (mysqli_sql_exception $e) {
                rollback_transaction($conn);
                if ($e->getCode() == 1062) {
                    // Error 1062 = duplicate value in a UNIQUE column (email)
                    $message = "<div class='alert alert-danger'>That email is already registered.</div>";
                } else {
                    $message = "<div class='alert alert-danger'>Something went wrong, please try again.</div>";
                }
            }
        }
    }
?>

<!DOCTYPE html>
<html lang="en">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Register</title>

        <!-- Bootstrap 5 CSS -->
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    </head>

    <body class="bg-light">
        <?php include 'navbar.php'; ?>

        <div class="container mt-5">
            <div class="row justify-content-center">
                <div class="col-md-6">
                    <?= $message ?>
                    <div class="card shadow-sm">
                        <div class="card-header bg-success text-white">
                            <h5 class="mb-0">Join the Uwu Family! (•u•)</h5>
                        </div>
                        <div class="card-body">
                            <form name="userForm" method="POST" action="">
                                <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">

                                <div class="mb-3">
                                    <label for="first_name" class="form-label">First Name</label>
                                    <input type="text" class="form-control" id="first_name" name="first_name" maxlength="50" value="<?= htmlspecialchars($first_name) ?>" required>
                                </div>
                                <div class="mb-3">
                                    <label for="last_name" class="form-label">Last Name</label>
                                    <input type="text" class="form-control" id="last_name" name="last_name" maxlength="50" value="<?= htmlspecialchars($last_name) ?>" required>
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
