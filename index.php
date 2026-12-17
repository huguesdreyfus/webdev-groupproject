<?php
    // index.php
    require_once __DIR__ . '/auth.php';
    require_once __DIR__ . '/config.php';
    csrf_check();

    $canManageCatalogue = is_admin() || is_staff();

    $q = trim($_GET['q'] ?? '');
    $mediaType = trim($_GET['media_type'] ?? '');
    $availability = trim($_GET['availability'] ?? '');
    $page = max(1, (int)($_GET['page'] ?? 1));
    $perPage = 10;

    $where = [];
    $types = '';
    $params = [];

    if ($q !== '') {
        $where[] = "(
            p.title LIKE ?
            OR p.isbn LIKE ?
            OR pub.name LIKE ?
            OR EXISTS (
                SELECT 1
                FROM authorship a2
                JOIN creator c2 ON c2.id = a2.creator_id
                WHERE a2.publication_id = p.id
                  AND TRIM(CONCAT(COALESCE(c2.first_name, ''), ' ', c2.last_name)) LIKE ?
            )
            OR EXISTS (
                SELECT 1
                FROM item i2
                WHERE i2.publication_id = p.id
                  AND (i2.barcode LIKE ? OR i2.location LIKE ?)
            )
        )";
        $like = '%' . $q . '%';
        $types .= 'ssssss';
        array_push($params, $like, $like, $like, $like, $like, $like);
    }

    if ($mediaType !== '' && in_array($mediaType, PUBLICATION_TYPES, true)) {
        $where[] = "p.media_type = ?";
        $types .= 's';
        $params[] = $mediaType;
    }

    if ($availability === 'available') {
        $where[] = "EXISTS (
            SELECT 1
            FROM item i3
            LEFT JOIN loan l3 ON l3.item_id = i3.id AND l3.in_date IS NULL
            WHERE i3.publication_id = p.id
              AND i3.status = 'in_circulation'
              AND l3.id IS NULL
        )";
    }

    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    // Hitung total judul untuk pagination
    $countSql = "
        SELECT COUNT(*) AS total
        FROM publication p
        LEFT JOIN publisher pub ON pub.id = p.publisher_id
        $whereSql
    ";
    $countStmt = $conn->prepare($countSql);
    if ($types !== '') {
        $countStmt->bind_param($types, ...$params);
    }
    $countStmt->execute();
    $totalRows = (int)($countStmt->get_result()->fetch_assoc()['total'] ?? 0);
    $countStmt->close();

    $totalPages = max(1, (int)ceil($totalRows / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $perPage;

    // Ambil daftar publikasi beserta penulis, lokasi rak, dan stok tersedia
    $sql = "
        SELECT
            p.id,
            p.title,
            p.media_type,
            p.year,
            p.isbn,
            p.language,
            p.description,
            p.page_count,
            pub.name AS publisher_name,
            (
                SELECT GROUP_CONCAT(
                    TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', c.last_name))
                    ORDER BY a.position ASC
                    SEPARATOR ', '
                )
                FROM authorship a
                JOIN creator c ON c.id = a.creator_id
                WHERE a.publication_id = p.id
            ) AS creators,
            (
                SELECT COUNT(*)
                FROM item i
                WHERE i.publication_id = p.id
            ) AS total_copies,
            (
                SELECT COUNT(*)
                FROM item i
                LEFT JOIN loan l ON l.item_id = i.id AND l.in_date IS NULL
                WHERE i.publication_id = p.id
                  AND i.status = 'in_circulation'
                  AND l.id IS NULL
            ) AS available_copies,
            (
                SELECT GROUP_CONCAT(DISTINCT i.location ORDER BY i.location ASC SEPARATOR ', ')
                FROM item i
                WHERE i.publication_id = p.id
                  AND i.location IS NOT NULL
                  AND i.location <> ''
            ) AS locations
        FROM publication p
        LEFT JOIN publisher pub ON pub.id = p.publisher_id
        $whereSql
        ORDER BY p.title ASC, p.id ASC
        LIMIT ? OFFSET ?
    ";

    $stmt = $conn->prepare($sql);
    $fetchTypes = $types . 'ii';
    $fetchParams = array_merge($params, [$perPage, $offset]);
    $stmt->bind_param($fetchTypes, ...$fetchParams);
    $stmt->execute();
    $publications = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    function build_catalogue_url(array $overrides = []): string {
        $query = array_merge($_GET, $overrides);
        foreach ($query as $k => $v) {
            if ($v === '' || $v === null) {
                unset($query[$k]);
            }
        }
        $qs = http_build_query($query);
        return 'index.php' . ($qs !== '' ? '?' . $qs : '');
    }
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <?php include 'head.php'; ?>
    <title>Catalogue</title>
</head>

<body class="bg-light">
    <?php include 'navbar.php'; ?>
    <div class="container mt-5 mb-5">
        <?php flash_show(); ?>

        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                <div class="d-flex align-items-center gap-2">
                    <h4 class="mb-0">Catalogue</h4>
                    <span class="badge bg-light text-dark"><?= $totalRows ?> title<?= $totalRows === 1 ? '' : 's' ?></span>
                </div>
                <?php if ($canManageCatalogue): ?>
                    <a href="create.php" class="btn btn-light btn-sm fw-semibold">+ Add Publication</a>
                <?php endif; ?>
            </div>

            <div class="card-body">
                <!-- Search & Filter Form -->
                <form method="GET" action="index.php" class="row g-2 mb-4">
                    <div class="col-md-5">
                        <input
                            type="text"
                            name="q"
                            class="form-control"
                            placeholder="Search title, author, ISBN, publisher, barcode, or shelf..."
                            value="<?= htmlspecialchars($q, ENT_QUOTES, 'UTF-8') ?>"
                        >
                    </div>
                    <div class="col-md-3">
                        <select name="media_type" class="form-select">
                            <option value="">All Media Types</option>
                            <?php foreach (PUBLICATION_TYPES as $type): ?>
                                <option value="<?= htmlspecialchars($type, ENT_QUOTES, 'UTF-8') ?>" <?= $mediaType === $type ? 'selected' : '' ?>>
                                    <?= htmlspecialchars(ucfirst($type), ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="availability" class="form-select">
                            <option value="">All Availability</option>
                            <option value="available" <?= $availability === 'available' ? 'selected' : '' ?>>Available Now</option>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-primary w-100">Search</button>
                        <?php if ($q !== '' || $mediaType !== '' || $availability !== ''): ?>
                            <a href="index.php" class="btn btn-outline-secondary">Reset</a>
                        <?php endif; ?>
                    </div>
                </form>

                <!-- Catalogue Table -->
                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-hover align-middle">
                        <thead class="table-dark">
                            <tr>
                                <th class="text-center" style="width: 55px;">No.</th>
                                <th>Title &amp; Details</th>
                                <th>Author(s)</th>
                                <th>Type</th>
                                <th>Location</th>
                                <th class="text-center">Availability</th>
                                <th class="text-center" style="width: <?= $canManageCatalogue ? '190px' : '100px' ?>;">Actions</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php $no = $offset + 1; foreach ($publications as $row): ?>
                                <?php
                                    $avail = (int)$row['available_copies'];
                                    $total = (int)$row['total_copies'];
                                    $badgeClass = $avail > 0 ? 'bg-success' : 'bg-secondary';
                                ?>
                                <tr>
                                    <td class="text-center"><?= $no++ ?></td>
                                    <td>
                                        <div class="fw-semibold"><?= htmlspecialchars($row['title'] ?? '', ENT_QUOTES, 'UTF-8') ?></div>
                                        <small class="text-muted">
                                            <?php
                                                $meta = [];
                                                if (!empty($row['publisher_name'])) {
                                                    $meta[] = htmlspecialchars($row['publisher_name'], ENT_QUOTES, 'UTF-8');
                                                }
                                                if (!empty($row['year'])) {
                                                    $meta[] = htmlspecialchars((string)$row['year'], ENT_QUOTES, 'UTF-8');
                                                }
                                                if (!empty($row['isbn'])) {
                                                    $meta[] = 'ISBN: ' . htmlspecialchars($row['isbn'], ENT_QUOTES, 'UTF-8');
                                                }
                                                echo implode(' · ', $meta);
                                            ?>
                                        </small>
                                        <?php if (!empty($row['description'])): ?>
                                            <div class="small text-secondary mt-1">
                                                <?= htmlspecialchars($row['description'], ENT_QUOTES, 'UTF-8') ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars($row['creators'] ?: '—', ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>
                                        <span class="badge bg-info text-dark">
                                            <?= htmlspecialchars(ucfirst($row['media_type'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </td>
                                    <td><?= htmlspecialchars($row['locations'] ?: '—', ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="text-center">
                                        <span class="badge <?= $badgeClass ?>">
                                            <?= $avail ?> / <?= $total ?> available
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        <div class="d-flex justify-content-center gap-1">
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-outline-secondary btn-view-details"
                                                data-id="<?= (int)$row['id'] ?>"
                                            >
                                                Details
                                            </button>
                                            <?php if ($canManageCatalogue): ?>
                                                <a href="edit.php?id=<?= (int)$row['id'] ?>" class="btn btn-sm btn-outline-primary">
                                                    Edit
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>

                            <?php if (empty($publications)): ?>
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-4">
                                        No matching publications found.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <?php if ($totalPages > 1): ?>
                    <nav aria-label="Catalogue pagination" class="mt-3">
                        <ul class="pagination justify-content-center mb-0">
                            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                <a class="page-link" href="<?= htmlspecialchars(build_catalogue_url(['page' => $page - 1]), ENT_QUOTES, 'UTF-8') ?>">Previous</a>
                            </li>
                            <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                                <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                                    <a class="page-link" href="<?= htmlspecialchars(build_catalogue_url(['page' => $p]), ENT_QUOTES, 'UTF-8') ?>"><?= $p ?></a>
                                </li>
                            <?php endfor; ?>
                            <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                                <a class="page-link" href="<?= htmlspecialchars(build_catalogue_url(['page' => $page + 1]), ENT_QUOTES, 'UTF-8') ?>">Next</a>
                            </li>
                        </ul>
                    </nav>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/details.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>
