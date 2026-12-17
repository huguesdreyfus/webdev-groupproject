<?php
// loans_helpers.php - Business rules, external Holiday API, and circulation transactions.

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/users_helpers.php';

// ----- Circulation business rule constants -----
const LOAN_DEFAULT_DAYS    = 14;
const LOAN_RENEW_DAYS      = 7;
const LOAN_MAX_ACTIVE      = 5;
const LOAN_MAX_RENEWALS    = 2;
const LOAN_HOLIDAY_COUNTRY = 'ID';

/**
 * Fetches public holidays for a given year and ISO 3166-1 alpha-2 country code
 * from the Nager.Date Public Holiday API.
 *
 * Returns an associative array ['YYYY-MM-DD' => 'Holiday Name', ...].
 * Falls back safely to an empty array if offline or if the API fails.
 */
function fetch_public_holidays(int $year, string $country = LOAN_HOLIDAY_COUNTRY): array
{
    static $cache = [];

    $country = strtoupper(trim($country));
    if ($year < 1970 || $year > 2100 || !preg_match('/^[A-Z]{2}$/', $country)) {
        return [];
    }

    $cacheKey = "{$year}-{$country}";
    if (isset($cache[$cacheKey])) {
        return $cache[$cacheKey];
    }

    $url = "https://date.nager.at/api/v3/PublicHolidays/{$year}/{$country}";
    $raw = false;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 3,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        ]);
        $res  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (is_string($res) && $code >= 200 && $code < 300) {
            $raw = $res;
        }
    } elseif (ini_get('allow_url_fopen')) {
        $ctx = stream_context_create([
            'http' => [
                'method'        => 'GET',
                'timeout'       => 3,
                'ignore_errors' => true,
                'header'        => "Accept: application/json\r\n",
            ],
        ]);
        $res = @file_get_contents($url, false, $ctx);
        if (is_string($res)) {
            $raw = $res;
        }
    }

    $holidays = [];
    if (is_string($raw) && $raw !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            foreach ($decoded as $entry) {
                if (!empty($entry['date'])) {
                    $holidays[(string) $entry['date']] = (string) ($entry['localName'] ?? $entry['name'] ?? 'Public Holiday');
                }
            }
        }
    }

    $cache[$cacheKey] = $holidays;
    return $holidays;
}

/**
 * Calculates a due date starting from $start_date + $days, shifting forward
 * past weekends (Saturday/Sunday) and public holidays from Nager.Date API.
 */
function calculate_due_date(string $start_date, int $days = LOAN_DEFAULT_DAYS, string $country = LOAN_HOLIDAY_COUNTRY): string
{
    $date = DateTimeImmutable::createFromFormat('Y-m-d', $start_date) ?: new DateTimeImmutable('today');
    $due  = $date->modify("+{$days} days");

    $holidays = fetch_public_holidays((int) $due->format('Y'), $country);

    // Shift forward past weekends and public holidays (capped at 30 days as a safety guard).
    for ($i = 0; $i < 30; $i++) {
        $ymd        = $due->format('Y-m-d');
        $dayOfWeek  = (int) $due->format('N'); // 6 = Saturday, 7 = Sunday
        $year       = (int) $due->format('Y');

        if (!isset($holidays[$ymd]) && $year !== (int) $date->modify("+{$days} days")->format('Y')) {
            $holidays = $holidays + fetch_public_holidays($year, $country);
        }

        if ($dayOfWeek < 6 && !isset($holidays[$ymd])) {
            break;
        }
        $due = $due->modify('+1 day');
    }

    return $due->format('Y-m-d');
}

/**
 * Retrieves a single loan row by ID, or null if not found.
 */
function get_loan(mysqli $conn, int $loan_id): ?array
{
    $rows = db_select(
        $conn,
        "SELECT id, person_id, item_id, out_date, due_date, in_date, renewal_count, created_at
         FROM loan
         WHERE id = ?",
        [$loan_id]
    );
    return $rows[0] ?? null;
}

/**
 * Counts how many active (unreturned) loans a person currently holds.
 */
function count_active_loans(mysqli $conn, int $person_id): int
{
    $rows = db_select(
        $conn,
        "SELECT COUNT(*) AS cnt FROM loan WHERE person_id = ? AND in_date IS NULL",
        [$person_id]
    );
    return (int) ($rows[0]['cnt'] ?? 0);
}

/**
 * Returns the patron's currently valid (active and non-expired) library card, or null.
 */
function get_active_library_card(mysqli $conn, int $person_id): ?array
{
    $rows = db_select(
        $conn,
        "SELECT id, person_id, issued_at, expires_at, status
         FROM library_card
         WHERE person_id = ? AND status = 'active' AND expires_at >= CURDATE()
         LIMIT 1",
        [$person_id]
    );
    return $rows[0] ?? null;
}

/**
 * Checks out an item to a patron inside a SQL transaction with row-level locks.
 *
 * Enforces all circulation business rules:
 *  - Patron exists, is not soft-deleted, and has status 'active'
 *  - Patron holds an active, non-expired library card
 *  - Patron has fewer than LOAN_MAX_ACTIVE open loans
 *  - Item exists, has status 'in_circulation', and has no open loan
 *
 * Returns ['ok' => bool, 'code' => int, 'loan_id' => ?int, 'due_date' => ?string, 'error' => ?string].
 */
function checkout_loan(mysqli $conn, int $person_id, int $item_id, int $days = LOAN_DEFAULT_DAYS): array
{
    if ($person_id <= 0 || $item_id <= 0 || $days <= 0) {
        return ['ok' => false, 'code' => 400, 'loan_id' => null, 'due_date' => null, 'error' => 'Invalid patron or item ID.'];
    }

    // Compute dates before starting the DB transaction so external HTTP calls never hold locks.
    $out_date = date('Y-m-d');
    $due_date = calculate_due_date($out_date, $days);

    try {
        mysqli_begin_transaction($conn);

        // 1. Lock and verify patron status
        $stmt = mysqli_prepare($conn, "SELECT id, status FROM person WHERE id = ? AND deleted_at IS NULL FOR UPDATE");
        mysqli_stmt_execute($stmt, [$person_id]);
        $person = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if (!$person) {
            mysqli_rollback($conn);
            return ['ok' => false, 'code' => 404, 'loan_id' => null, 'due_date' => null, 'error' => 'Patron not found.'];
        }
        if ($person['status'] !== 'active') {
            mysqli_rollback($conn);
            return ['ok' => false, 'code' => 422, 'loan_id' => null, 'due_date' => null, 'error' => 'Patron account is not active.'];
        }

        // 2. Verify active, non-expired library card
        $stmt = mysqli_prepare(
            $conn,
            "SELECT id FROM library_card WHERE person_id = ? AND status = 'active' AND expires_at >= CURDATE() LIMIT 1 FOR UPDATE"
        );
        mysqli_stmt_execute($stmt, [$person_id]);
        $card = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if (!$card) {
            mysqli_rollback($conn);
            return ['ok' => false, 'code' => 422, 'loan_id' => null, 'due_date' => null, 'error' => 'Patron does not have an active, non-expired library card.'];
        }

        // 3. Enforce maximum active loan limit
        $stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS cnt FROM loan WHERE person_id = ? AND in_date IS NULL FOR UPDATE");
        mysqli_stmt_execute($stmt, [$person_id]);
        $activeCount = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['cnt'] ?? 0);
        mysqli_stmt_close($stmt);

        if ($activeCount >= LOAN_MAX_ACTIVE) {
            mysqli_rollback($conn);
            return ['ok' => false, 'code' => 422, 'loan_id' => null, 'due_date' => null, 'error' => 'Patron has reached the maximum active loan limit (' . LOAN_MAX_ACTIVE . ').'];
        }

        // 4. Lock and verify item availability
        $stmt = mysqli_prepare($conn, "SELECT id, status FROM item WHERE id = ? FOR UPDATE");
        mysqli_stmt_execute($stmt, [$item_id]);
        $item = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if (!$item) {
            mysqli_rollback($conn);
            return ['ok' => false, 'code' => 404, 'loan_id' => null, 'due_date' => null, 'error' => 'Item not found.'];
        }
        if ($item['status'] !== 'in_circulation') {
            mysqli_rollback($conn);
            return ['ok' => false, 'code' => 422, 'loan_id' => null, 'due_date' => null, 'error' => 'Item is not available for circulation (' . $item['status'] . ').'];
        }

        // 5. Ensure item has no open loan
        $stmt = mysqli_prepare($conn, "SELECT id FROM loan WHERE item_id = ? AND in_date IS NULL LIMIT 1 FOR UPDATE");
        mysqli_stmt_execute($stmt, [$item_id]);
        $openLoan = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if ($openLoan) {
            mysqli_rollback($conn);
            return ['ok' => false, 'code' => 409, 'loan_id' => null, 'due_date' => null, 'error' => 'Item is already checked out.'];
        }

        // 6. Insert the loan record
        $stmt = mysqli_prepare($conn, "INSERT INTO loan (person_id, item_id, out_date, due_date) VALUES (?, ?, ?, ?)");
        mysqli_stmt_execute($stmt, [$person_id, $item_id, $out_date, $due_date]);
        $loan_id = (int) mysqli_insert_id($conn);
        mysqli_stmt_close($stmt);

        mysqli_commit($conn);
        return ['ok' => true, 'code' => 201, 'loan_id' => $loan_id, 'due_date' => $due_date, 'error' => null];
    } catch (mysqli_sql_exception $e) {
        mysqli_rollback($conn);
        if ((int) $e->getCode() === 1062) {
            return ['ok' => false, 'code' => 409, 'loan_id' => null, 'due_date' => null, 'error' => 'Item is already checked out.'];
        }
        error_log('checkout_loan failed: ' . $e->getMessage());
        return ['ok' => false, 'code' => 500, 'loan_id' => null, 'due_date' => null, 'error' => 'Could not complete checkout.'];
    }
}

/**
 * Returns an active loan using a conditional UPDATE to prevent race conditions.
 *
 * Returns ['ok' => bool, 'code' => int, 'error' => ?string].
 */
function return_loan(mysqli $conn, int $loan_id): array
{
    if ($loan_id <= 0) {
        return ['ok' => false, 'code' => 400, 'error' => 'Invalid loan ID.'];
    }

    [$ok, $code, $affected] = db_execute(
        $conn,
        "UPDATE loan SET in_date = CURDATE() WHERE id = ? AND in_date IS NULL",
        [$loan_id]
    );

    if (!$ok) {
        return ['ok' => false, 'code' => 500, 'error' => 'Could not return loan.'];
    }
    if ($affected === 0) {
        $existing = get_loan($conn, $loan_id);
        if (!$existing) {
            return ['ok' => false, 'code' => 404, 'error' => 'Loan not found.'];
        }
        return ['ok' => false, 'code' => 409, 'error' => 'Loan has already been returned.'];
    }

    return ['ok' => true, 'code' => 200, 'error' => null];
}

/**
 * Renews an active, non-overdue loan using a conditional UPDATE to prevent race conditions.
 * When $is_staff is false, enforces ownership against $actor_person_id (IDOR protection).
 *
 * Returns ['ok' => bool, 'code' => int, 'due_date' => ?string, 'error' => ?string].
 */
function renew_loan(mysqli $conn, int $loan_id, ?int $actor_person_id = null, bool $is_staff = false): array
{
    if ($loan_id <= 0) {
        return ['ok' => false, 'code' => 400, 'due_date' => null, 'error' => 'Invalid loan ID.'];
    }

    $loan = get_loan($conn, $loan_id);
    if (!$loan) {
        return ['ok' => false, 'code' => 404, 'due_date' => null, 'error' => 'Loan not found.'];
    }

    if (!$is_staff && (int) $loan['person_id'] !== (int) $actor_person_id) {
        return ['ok' => false, 'code' => 403, 'due_date' => null, 'error' => 'Access denied.'];
    }
    if ($loan['in_date'] !== null) {
        return ['ok' => false, 'code' => 409, 'due_date' => null, 'error' => 'Returned loans cannot be renewed.'];
    }
    if ($loan['due_date'] < date('Y-m-d')) {
        return ['ok' => false, 'code' => 422, 'due_date' => null, 'error' => 'Overdue loans cannot be renewed. Please return the item first.'];
    }
    if ((int) $loan['renewal_count'] >= LOAN_MAX_RENEWALS) {
        return ['ok' => false, 'code' => 422, 'due_date' => null, 'error' => 'Maximum renewal limit (' . LOAN_MAX_RENEWALS . ') reached.'];
    }

    $new_due = calculate_due_date($loan['due_date'], LOAN_RENEW_DAYS);
    $max_renewals = LOAN_MAX_RENEWALS;

    [$ok, $code, $affected] = db_execute(
        $conn,
        "UPDATE loan
         SET due_date = ?, renewal_count = renewal_count + 1
         WHERE id = ? AND in_date IS NULL AND due_date >= CURDATE() AND renewal_count < ?",
        [$new_due, $loan_id, $max_renewals]
    );

    if (!$ok) {
        return ['ok' => false, 'code' => 500, 'due_date' => null, 'error' => 'Could not renew loan.'];
    }
    if ($affected === 0) {
        return ['ok' => false, 'code' => 409, 'due_date' => null, 'error' => 'Loan could not be renewed (status changed concurrently).'];
    }

    return ['ok' => true, 'code' => 200, 'due_date' => $new_due, 'error' => null];
}

/**
 * Lists loans with whitelisted scope and sort options.
 *
 * @param string   $scope     One of 'active', 'overdue', 'returned', 'all'
 * @param int|null $person_id When provided, restricts results to that patron (IDOR-safe for My Loans)
 * @param string   $sort      One of 'due_asc', 'due_desc', 'recent'
 */
function list_loans(mysqli $conn, string $scope = 'active', ?int $person_id = null, string $sort = 'due_asc'): array
{
    $where = [];
    $params = [];

    switch ($scope) {
        case 'active':
            $where[] = 'l.in_date IS NULL';
            break;
        case 'overdue':
            $where[] = 'l.in_date IS NULL AND l.due_date < CURDATE()';
            break;
        case 'returned':
            $where[] = 'l.in_date IS NOT NULL';
            break;
        case 'all':
        default:
            break;
    }

    if ($person_id !== null) {
        $where[]  = 'l.person_id = ?';
        $params[] = $person_id;
    }

    $orderMap = [
        'due_asc'  => 'l.due_date ASC, l.id DESC',
        'due_desc' => 'l.due_date DESC, l.id DESC',
        'recent'   => 'l.id DESC',
    ];
    $orderBy = $orderMap[$sort] ?? $orderMap['due_asc'];
    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $sql = "SELECT l.id, l.person_id, l.item_id, l.out_date, l.due_date, l.in_date, l.renewal_count,
                   CONCAT(p.first_name, ' ', p.last_name) AS patron_name, p.email AS patron_email,
                   i.barcode, pub.title AS publication_title, pub.media_type,
                   (l.in_date IS NULL AND l.due_date < CURDATE()) AS is_overdue,
                   GREATEST(DATEDIFF(COALESCE(l.in_date, CURDATE()), l.due_date), 0) AS days_overdue
            FROM loan l
            JOIN person p      ON l.person_id = p.id
            JOIN item i        ON l.item_id = i.id
            JOIN publication pub ON i.publication_id = pub.id
            {$whereSql}
            ORDER BY {$orderBy}";

    return db_select($conn, $sql, $params) ?? [];
}

function loan_availability(string $status, int $is_on_loan): array {
    // expected usage
    // [$label, $class] = loan_availability($item['status'], (int)$item['is_on_loan']);
    if ($is_on_loan > 0) {
        return ['On loan', 'bg-warning text-dark'];
    }
    if ($status === ITEM_STATUSES[0]) {
        return ['Available', 'bg-success'];
    }
    return ['Not available', 'bg-danger'];
}
?>