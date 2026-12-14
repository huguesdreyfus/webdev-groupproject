<?php
    // config.php
    $env = parse_ini_file(__DIR__ . '/../.env');
    if ($env === false) {
        http_response_code(500);
        exit('Server configuration error.');
    }
    
    // Make SQL errors throw mysqli_sql_exception (needed by the try/catch blocks)
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $conn = new mysqli($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME']);
    $conn->set_charset('utf8mb4');
    
    if (!$conn) {
        die("Connection error: " . mysqli_connect_error());
    }
?>
