<?php
    // auth.php

    // ---- Security headers ----
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');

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

            if (is_api_request()) {
                json_fail(401, 'Session expired. Please log in again.');
            } else {
                header('Location: login.php?expired=1');
            }
            exit;
        }

        $_SESSION['last_activity'] = $now;   // slide the idle window
    }

    require_once __DIR__ . '/whitelists.php';

    // ---- Role and permission checks ----
    function is_role(string ...$roles): bool {
        return isset($_SESSION['role']) && in_array($_SESSION['role'], $roles, true);
    }

    function is_admin(): bool       { return is_role(ROLE_ADMIN);}
    function is_staff(): bool       { return is_role(ROLE_STAFF); }
    function is_customer(): bool    { return is_role(ROLE_CUSTOMER); }

    function deny(int $status, string $message): never {
        if (is_api_request()) {
            json_fail($status, $message);
        }
        if ($status === 401) {
            header('Location: login.php');
            exit;
        }
        http_response_code($status);
        exit("$status - $message");
    }

    function require_login(): void {
        if (!isset($_SESSION['user_id'])) { 
            deny(401, 'Please log in.');
        }
    }

    function require_role(string ...$roles): void {
        require_login();
        if (!in_array($_SESSION['role'] ?? '', $roles, true)) { 
            deny(403, 'Access denied.');
        }
    }
    function require_admin(): void          { require_role(ROLE_ADMIN); }
    function require_staff_or_admin(): void { require_role(ROLE_ADMIN, ROLE_STAFF); }
    function require_order_rights(): void   { require_role(ROLE_STAFF, ROLE_CUSTOMER); }

    // To deprecate, use new badge_colour() below instead
    $role_colors = [
        ROLE_ADMIN => 'bg-danger',
        ROLE_STAFF => 'bg-success',
        ROLE_CUSTOMER => 'bg-secondary',
    ];

    function role_badge_class($role) {
        global $role_colors;
        return $role_colors[$role] ?? 'bg-secondary';
    }

    function badge_colour(array $color_roster, ?string $item): string {
        return $color_roster[$item] ?? 'bg-secondary';
    }
    
    // ---- API/JSON check and handler ----
    function is_api_request() {
        return strpos($_SERVER['SCRIPT_NAME'], '/api/') !== false;
    }

    function json_fail(int $status, string $message): never {
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode(['error' => ['message' => $message]]);
        exit;
    }

    function json_ok($data, int $status = 200): never {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(['data' => $data], JSON_UNESCAPED_UNICODE);
        exit;
    }
    function json_body(): array {
        $d = json_decode(file_get_contents('php://input'), true);
        if (!is_array($d)) json_fail(400, 'Invalid JSON body');
        return $d;
    }

    // ---- CSRF protection for forms that change data ----
    function csrf_token() {
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf'];
    }

    function csrf_check(): void {
        // Only state-changing methods need a token
        if (in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD', 'OPTIONS'], true)) {
            return;
        }

        // Header first (API / fetch), form field second (classic forms)
        $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf'] ?? '';
        $ok   = !empty($_SESSION['csrf']) && is_string($sent) && hash_equals($_SESSION['csrf'], $sent);

        if ($ok) {
            return;
        }
        if (is_api_request()) {
            json_fail(403, 'Invalid or missing CSRF token');
        }
        http_response_code(403);
        exit('Invalid or missing CSRF token');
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
