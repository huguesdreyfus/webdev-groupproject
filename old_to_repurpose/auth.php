<?php
    const IDLE_TIMEOUT     = 1200;   // 20 min without activity
    const ABSOLUTE_TIMEOUT = 3600;   // 1 h since login

    if (session_status() === PHP_SESSION_NONE) {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    if (isset($_SESSION['user_id'])) {   // use whichever key your login sets
        $now = time();

        if ($now - ($_SESSION['last_activity'] ?? 0) > IDLE_TIMEOUT
            || $now - ($_SESSION['login_at'] ?? 0) > ABSOLUTE_TIMEOUT) {

            $_SESSION = [];
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
            session_destroy();

            if (strpos($_SERVER['SCRIPT_NAME'], '/api/') !== false) {
                http_response_code(401);
                header('Content-Type: application/json');
                echo json_encode(['error' => ['message' => 'Session expired']]);
            } else {
                header('Location: login.php?expired=1');
            }
            exit;
        }

        $_SESSION['last_activity'] = $now;   // slide the idle window
    }

    require_once __DIR__ . '/roles.php';

    $role_colors = [
        ROLE_ADMIN => 'bg-danger',
        ROLE_STAFF => 'bg-success',
        ROLE_CUSTOMER => 'bg-secondary',
    ];

    $statusBadges = [
        'pending' => 'bg-info text-dark',
        'active'  => 'bg-primary',
        'done'    => 'bg-success',
    ];

    const CUSTOMER_DISCOUNT = 10;     // percent
    const STAFF_DISCOUNT = 20;   // percent

    function is_admin() {
        return ($_SESSION['role'] ?? '') === ROLE_ADMIN;
    }

    function is_staff() {
        return ($_SESSION['role'] ?? '') === ROLE_STAFF;
    }

    function is_customer() {
        return isset($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === ROLE_CUSTOMER;
    }


    function require_admin() {
        if (!isset($_SESSION['user_id'])) {
            header("Location: login.php");   // guests are sent to the login page
            exit;
        }
        if (!is_admin()) {
            http_response_code(403);
            die("403 - Access denied. This page is for admins only.");
        }
    }

    // Admins and staff may open the user list
    function require_staff_or_admin() {
        if (!isset($_SESSION['user_id'])) {
            header("Location: login.php");
            exit;
        }
        if (!is_admin() && !is_staff()) {
            http_response_code(403);
            die("403 - Access denied. This page is for staff and admins only.");
        }
    }

    function require_order_rights() {
        if (!isset($_SESSION['user_id'])) {
            header("Location: login.php");   // guests are sent to the login page
            exit;
        }
        if (is_admin()) {
            http_response_code(403);
            die("403 - Access denied. You are an admin, this page requires order rights.");
        }
    }


    function role_badge_class($role) {
        global $role_colors;
        return $role_colors[$role] ?? 'bg-secondary';
    }
    

    function current_discount() {
        if (is_customer()) return CUSTOMER_DISCOUNT;
        if (is_staff())    return STAFF_DISCOUNT;
        return 0;   
    }

    // $price_k = price as stored in products.price (thousands of IDR).
    // Returns whole IDR, with the customer discount applied when it applies.
    // This is the ONLY place where the discount is calculated.
    function final_price_idr($price_k) {
        return (int) round($price_k * 1000 * (100 - current_discount()) / 100);
    }

    // ---- CSRF protection for forms that change data ----
    function csrf_token() {
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf'];
    }

    function csrf_check() {
        $sent = $_POST['csrf'] ?? '';
        if (!hash_equals($_SESSION['csrf'] ?? '', $sent)) {
            http_response_code(400);
            die("400 - Invalid request (CSRF token).");
        }
    }

    // ---- One-time messages that survive a redirect ----
    function flash_set($type, $message) {
        $_SESSION['flash'] = [$type, $message];
    }

    function flash_show() {
        if (!empty($_SESSION['flash'])) {
            [$type, $message] = $_SESSION['flash'];
            unset($_SESSION['flash']);
            echo "<div class='alert alert-" . htmlspecialchars($type) . "'>" . htmlspecialchars($message) . "</div>";
        }
    }

    // ---- Server-side validation shared by create.php and edit.php ----
    function validate_product($name, $price, $image_link) {
        $errors = [];

        if ($name === '' || mb_strlen($name) > 100) {
            $errors[] = "Name is required (max 100 characters).";
        }

        if (filter_var($price, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            $errors[] = "Price must be a whole number above 0 (in thousands of IDR, e.g. 25 = IDR 25,000).";
        }

        if ($image_link !== '') {
            $scheme = strtolower((string) parse_url($image_link, PHP_URL_SCHEME));
            if (filter_var($image_link, FILTER_VALIDATE_URL) === false || !in_array($scheme, ['http', 'https'])) {
                $errors[] = "Image URL must be a valid http(s) link.";
            }
        }

        return $errors;
    }
?>
