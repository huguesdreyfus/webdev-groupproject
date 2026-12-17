<?php
    // edit.php
    require_once __DIR__ . '/auth.php';
    require_once __DIR__ . '/config.php';
    require_staff_or_admin();
    csrf_check();

    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        flash_set('danger', 'Invalid publication ID.');
        header('Location: index.php');
        exit;
    }

    $errors = [];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? '';

        try {
            // A. Update Publication Metadata
            if ($action === 'update_publication') {
                $title = trim((string)($_POST['title'] ?? ''));
                $mediaType = trim((string)($_POST['media_type'] ?? ''));
                $year = trim((string)($_POST['year'] ?? ''));
                $publisherIdRaw = trim((string)($_POST['publisher_id'] ?? ''));
                $newPublisher = trim((string)($_POST['new_publisher'] ?? ''));
                $isbn = trim((string)($_POST['isbn'] ?? ''));
                $language = trim((string)($_POST['language'] ?? ''));
                $pageCount = trim((string)($_POST['page_count'] ?? ''));
                $description = trim((string)($_POST['description'] ?? ''));

                if ($title === '' || mb_strlen($title) > 255) {
                    $errors[] = 'Title is required (max 255 characters).';
                }
                if (!in_array($mediaType, PUBLICATION_TYPES, true)) {
                    $errors[] = 'Invalid media type.';
                }
                if ($year !== '' && filter_var($year, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1000, 'max_range' => 2100]]) === false) {
                    $errors[] = 'Publication year must be a valid 4-digit year.';
                }
                if ($pageCount !== '' && filter_var($pageCount, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                    $errors[] = 'Page count must be a positive integer.';
                }

                if (!$errors) {
                    $publisherId = null;
                    if ($newPublisher !== '') {
                        $chkPub = $conn->prepare("SELECT id FROM publisher WHERE name = ? LIMIT 1");
                        $chkPub->bind_param('s', $newPublisher);
                        $chkPub->execute();
                        $existingPub = $chkPub->get_result()->fetch_assoc();
                        $chkPub->close();

                        if ($existingPub) {
                            $publisherId = (int)$existingPub['id'];
                        } else {
                            $insPub = $conn->prepare("INSERT INTO publisher (name) VALUES (?)");
                            $insPub->bind_param('s', $newPublisher);
                            $insPub->execute();
                            $publisherId = (int)$conn->insert_id;
                            $insPub->close();
                        }
                    } elseif ($publisherIdRaw !== '') {
                        $publisherId = (int)$publisherIdRaw;
                    }

                    $yearVal = $year !== '' ? (int)$year : null;
                    $isbnVal = $isbn !== '' ? $isbn : null;
                    $langVal = $language !== '' ? $language : null;
                    $descVal = $description !== '' ? $description : null;
                    $pageVal = $pageCount !== '' ? (int)$pageCount : null;

                    $stmt = $conn->prepare("
                        UPDATE publication
                        SET title = ?, media_type = ?, year = ?, publisher_id = ?, isbn = ?, language = ?, description = ?, page_count = ?
                        WHERE id = ?
                    ");
                    $stmt->bind_param('ssiisssii', $title, $mediaType, $yearVal, $publisherId, $isbnVal, $langVal, $descVal, $pageVal, $id);
                    $stmt->execute();
                    $stmt->close();

                    flash_set('success', 'Publication details updated.');
                    header("Location: edit.php?id=" . $id);
                    exit;
                }
            }

            // B. Add Authorship
            if ($action === 'add_authorship') {
                $creatorIdRaw = trim((string)($_POST['creator_id'] ?? ''));
                $newFirst = trim((string)($_POST['new_creator_first'] ?? ''));
                $newLast = trim((string)($_POST['new_creator_last'] ?? ''));
                $role = trim((string)($_POST['role'] ?? 'author'));
                $positionRaw = trim((string)($_POST['position'] ?? ''));

                if ($creatorIdRaw === '' && $newLast === '') {
                    $errors[] = 'Select an existing creator or enter a new creator last name.';
                }
                if (!in_array($role, AUTHORSHIP_ROLES, true)) {
                    $errors[] = 'Invalid authorship role.';
                }

                if (!$errors) {
                    $creatorId = 0;
                    if ($newLast !== '') {
                        $fn = $newFirst !== '' ? $newFirst : null;
                        $insC = $conn->prepare("INSERT INTO creator (first_name, last_name) VALUES (?, ?)");
                        $insC->bind_param('ss', $fn, $newLast);
                        $insC->execute();
                        $creatorId = (int)$conn->insert_id;
                        $insC->close();
                    } else {
                        $creatorId = (int)$creatorIdRaw;
                    }

                    if ($positionRaw !== '' && filter_var($positionRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false) {
                        $position = (int)$positionRaw;
                    } else {
                        $posStmt = $conn->prepare("SELECT COALESCE(MAX(position), 0) + 1 AS next_pos FROM authorship WHERE publication_id = ?");
                        $posStmt->bind_param('i', $id);
                        $posStmt->execute();
                        $position = (int)$posStmt->get_result()->fetch_assoc()['next_pos'];
                        $posStmt->close();
                    }

                    $insA = $conn->prepare("INSERT INTO authorship (publication_id, creator_id, role, position) VALUES (?, ?, ?, ?)");
                    $insA->bind_param('iisi', $id, $creatorId, $role, $position);
                    $insA->execute();
                    $insA->close();

                    flash_set('success', 'Creator linked to publication.');
                    header("Location: edit.php?id=" . $id);
                    exit;
                }
            }

            // C. Remove Authorship
            if ($action === 'remove_authorship') {
                $creatorId = (int)($_POST['creator_id'] ?? 0);
                $role = trim((string)($_POST['role'] ?? ''));

                $delA = $conn->prepare("DELETE FROM authorship WHERE publication_id = ? AND creator_id = ? AND role = ?");
                $delA->bind_param('iis', $id, $creatorId, $role);
                $delA->execute();
                $delA->close();

                flash_set('success', 'Authorship removed.');
                header("Location: edit.php?id=" . $id);
                exit;
            }

            // D. Add Item (Physical Copy)
            if ($action === 'add_item') {
                $barcode = trim((string)($_POST['barcode'] ?? ''));
                $acqDate = trim((string)($_POST['acquisition_date'] ?? ''));
                $condition = trim((string)($_POST['item_condition'] ?? 'new'));
                $status = trim((string)($_POST['status'] ?? 'in_circulation'));
                $location = trim((string)($_POST['location'] ?? ''));

                if ($barcode === '') {
                    $errors[] = 'Barcode is required to add a copy.';
                }
                if (!in_array($condition, ITEM_CONDITIONS, true)) {
                    $errors[] = 'Invalid item condition.';
                }
                if (!in_array($status, ITEM_STATUSES, true)) {
                    $errors[] = 'Invalid item status.';
                }

                if (!$errors) {
                    $acqVal = $acqDate !== '' ? $acqDate : null;
                    $locVal = $location !== '' ? $location : null;

                    $insI = $conn->prepare("
                        INSERT INTO item (publication_id, barcode, acquisition_date, item_condition, status, location)
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");
                    $insI->bind_param('isssss', $id, $barcode, $acqVal, $condition, $status, $locVal);
                    $insI->execute();
                    $insI->close();

                    flash_set('success', 'New physical copy added.');
                    header("Location: edit.php?id=" . $id);
                    exit;
                }
            }

            // E. Update Item (Physical Copy)
            if ($action === 'update_item') {
                $itemId = (int)($_POST['item_id'] ?? 0);
                $barcode = trim((string)($_POST['barcode'] ?? ''));
                $condition = trim((string)($_POST['item_condition'] ?? ''));
                $status = trim((string)($_POST['status'] ?? ''));
                $location = trim((string)($_POST['location'] ?? ''));

                if ($itemId <= 0 || $barcode === '') {
                    $errors[] = 'Barcode cannot be empty.';
                }
                if (!in_array($condition, ITEM_CONDITIONS, true) || !in_array($status, ITEM_STATUSES, true)) {
                    $errors[] = 'Invalid item condition or status.';
                }

                if (!$errors) {
                    $locVal = $location !== '' ? $location : null;
                    $updI = $conn->prepare("
                        UPDATE item
                        SET barcode = ?, item_condition = ?, status = ?, location = ?
                        WHERE id = ? AND publication_id = ?
                    ");
                    $updI->bind_param('ssssii', $barcode, $condition, $status, $locVal, $itemId, $id);
                    $updI->execute();
                    $updI->close();

                    flash_set('success', 'Copy updated.');
                    header("Location: edit.php?id=" . $id);
                    exit;
                }
            }
        } catch (mysqli_sql_exception $e) {
            if ($e->getCode() === 1062) {
                $errors[] = 'Duplicate entry (barcode, ISBN, or creator role already exists).';
            } else {
                $errors[] = 'Database error: ' . $e->getMessage();
            }
        }
    }

    // Load Publication Data
    $stmt = $conn->prepare("SELECT * FROM publication WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $pub = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$pub) {
        flash_set('danger', 'Publication not found.');
        header('Location: index.php');
        exit;
    }

    $publishers = $conn->query("SELECT id, name FROM publisher ORDER BY name ASC")->fetch_all(MYSQLI_ASSOC);
    $allCreators = $conn->query("
        SELECT id, TRIM(CONCAT(COALESCE(first_name, ''), ' ', last_name)) AS full_name
        FROM creator
        ORDER BY last_name ASC, first_name ASC
    ")->fetch_all(MYSQLI_ASSOC);

    $authStmt = $conn->prepare("
        SELECT a.creator_id, a.role, a.position, TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', c.last_name)) AS full_name
        FROM authorship a
        JOIN creator c ON c.id = a.creator_id
        WHERE a.publication_id = ?
        ORDER BY a.position ASC, c.last_name ASC
    ");
    $authStmt->bind_param('i', $id);
    $authStmt->execute();
    $authorships = $authStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $authStmt->close();

    $itemStmt = $conn->prepare("
        SELECT i.*,
               (SELECT COUNT(*) FROM loan l WHERE l.item_id = i.id AND l.in_date IS NULL) AS is_on_loan
        FROM item i
        WHERE i.publication_id = ?
        ORDER BY i.id ASC
    ");
    $itemStmt->bind_param('i', $id);
    $itemStmt->execute();
    $items = $itemStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $itemStmt->close();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <?php include 'head.php'; ?>
    <title>Edit Publication — <?= htmlspecialchars($pub['title'], ENT_QUOTES, 'UTF-8') ?></title>
</head>

<body class="bg-light">
    <?php include 'navbar.php'; ?>
    <div class="container mt-5 mb-5">
        <?php flash_show(); ?>
        <?php foreach ($errors as $e): ?>
            <div class="alert alert-danger py-2"><?= htmlspecialchars($e, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endforeach; ?>

        <div class="d-flex justify-content-between align-items-center mb-3">
            <h4 class="mb-0">Manage Publication</h4>
            <div class="d-flex gap-2">
                <a href="index.php" class="btn btn-secondary btn-sm">Back to Catalogue</a>
                <form method="POST" action="delete.php" onsubmit="return confirm('Delete this publication permanently?');">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="type" value="publication">
                    <input type="hidden" name="id" value="<?= (int)$pub['id'] ?>">
                    <button type="submit" class="btn btn-danger btn-sm">Delete Publication</button>
                </form>
            </div>
        </div>

        <!-- 1. Publication Metadata -->
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-warning text-dark">
                <h5 class="mb-0">1. Publication Details</h5>
            </div>
            <div class="card-body">
                <form method="POST" action="">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="update_publication">

                    <div class="row g-3">
                        <div class="col-md-8">
                            <label for="title" class="form-label">Title <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="title" name="title" maxlength="255" value="<?= htmlspecialchars($pub['title'], ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label for="media_type" class="form-label">Media Type <span class="text-danger">*</span></label>
                            <select class="form-select" id="media_type" name="media_type" required>
                                <?php foreach (PUBLICATION_TYPES as $type): ?>
                                    <option value="<?= htmlspecialchars($type, ENT_QUOTES, 'UTF-8') ?>" <?= $pub['media_type'] === $type ? 'selected' : '' ?>>
                                        <?= htmlspecialchars(ucfirst($type), ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label for="publisher_id" class="form-label">Publisher</label>
                            <select class="form-select" id="publisher_id" name="publisher_id">
                                <option value="">— None —</option>
                                <?php foreach ($publishers as $p): ?>
                                    <option value="<?= (int)$p['id'] ?>" <?= (int)$pub['publisher_id'] === (int)$p['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($p['name'], ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="new_publisher" class="form-label">Or Create New Publisher</label>
                            <input type="text" class="form-control" id="new_publisher" name="new_publisher" placeholder="Leave empty to keep selected publisher">
                        </div>

                        <div class="col-md-4">
                            <label for="isbn" class="form-label">ISBN</label>
                            <input type="text" class="form-control" id="isbn" name="isbn" maxlength="20" value="<?= htmlspecialchars($pub['isbn'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="col-md-3">
                            <label for="year" class="form-label">Year</label>
                            <input type="number" class="form-control" id="year" name="year" min="1000" max="2100" value="<?= htmlspecialchars((string)($pub['year'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="col-md-2">
                            <label for="language" class="form-label">Language</label>
                            <input type="text" class="form-control" id="language" name="language" maxlength="10" value="<?= htmlspecialchars($pub['language'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="col-md-3">
                            <label for="page_count" class="form-label">Pages</label>
                            <input type="number" class="form-control" id="page_count" name="page_count" min="1" value="<?= htmlspecialchars((string)($pub['page_count'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        </div>

                        <div class="col-12">
                            <label for="description" class="form-label">Description</label>
                            <textarea class="form-control" id="description" name="description" rows="2"><?= htmlspecialchars($pub['description'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end mt-3">
                        <button type="submit" class="btn btn-warning">Update Publication</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- 2. Authorship (Creators) -->
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-dark text-white">
                <h5 class="mb-0">2. Authorship &amp; Contributors</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive mb-3">
                    <table class="table table-sm table-bordered align-middle">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 80px;" class="text-center">Order</th>
                                <th>Creator Name</th>
                                <th>Role</th>
                                <th style="width: 110px;" class="text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($authorships as $a): ?>
                                <tr>
                                    <td class="text-center"><?= (int)$a['position'] ?></td>
                                    <td><?= htmlspecialchars($a['full_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><span class="badge bg-secondary"><?= htmlspecialchars(ucfirst($a['role']), ENT_QUOTES, 'UTF-8') ?></span></td>
                                    <td class="text-center">
                                        <form method="POST" action="" class="d-inline">
                                            <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="action" value="remove_authorship">
                                            <input type="hidden" name="creator_id" value="<?= (int)$a['creator_id'] ?>">
                                            <input type="hidden" name="role" value="<?= htmlspecialchars($a['role'], ENT_QUOTES, 'UTF-8') ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Remove</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (empty($authorships)): ?>
                                <tr><td colspan="4" class="text-center text-muted py-2">No creators linked yet.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <form method="POST" action="" class="row g-2 align-items-end">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="add_authorship">

                    <div class="col-md-3">
                        <label class="form-label small mb-1">Existing Creator</label>
                        <select class="form-select form-select-sm" name="creator_id">
                            <option value="">— Select —</option>
                            <?php foreach ($allCreators as $c): ?>
                                <option value="<?= (int)$c['id'] ?>"><?= htmlspecialchars($c['full_name'], ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small mb-1">Or First Name</label>
                        <input type="text" class="form-control form-control-sm" name="new_creator_first">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1">New Last Name</label>
                        <input type="text" class="form-control form-control-sm" name="new_creator_last">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small mb-1">Role</label>
                        <select class="form-select form-select-sm" name="role">
                            <?php foreach (AUTHORSHIP_ROLES as $role): ?>
                                <option value="<?= htmlspecialchars($role, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(ucfirst($role), ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-sm btn-primary w-100">+ Link Creator</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- 3. Physical Copies (Items) -->
        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0">3. Physical Copies (Items)</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive mb-4">
                    <table class="table table-bordered align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Barcode</th>
                                <th>Shelf Location</th>
                                <th>Condition</th>
                                <th>Status</th>
                                <th>Loan State</th>
                                <th class="text-center" style="width: 170px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($items as $item): ?>
                                <?php $formId = 'itemForm' . (int)$item['id']; ?>
                                <tr>
                                    <td>
                                        <form id="<?= $formId ?>" method="POST" action="">
                                            <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="action" value="update_item">
                                            <input type="hidden" name="item_id" value="<?= (int)$item['id'] ?>">
                                        </form>
                                        <input type="text" form="<?= $formId ?>" name="barcode" class="form-control form-control-sm" value="<?= htmlspecialchars($item['barcode'], ENT_QUOTES, 'UTF-8') ?>" required>
                                    </td>
                                    <td>
                                        <input type="text" form="<?= $formId ?>" name="location" class="form-control form-control-sm" value="<?= htmlspecialchars($item['location'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                    </td>
                                    <td>
                                        <select form="<?= $formId ?>" name="item_condition" class="form-select form-select-sm">
                                            <?php foreach (ITEM_CONDITIONS as $cond): ?>
                                                <option value="<?= htmlspecialchars($cond, ENT_QUOTES, 'UTF-8') ?>" <?= $item['item_condition'] === $cond ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars(ucfirst($cond), ENT_QUOTES, 'UTF-8') ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td>
                                        <select form="<?= $formId ?>" name="status" class="form-select form-select-sm">
                                            <?php foreach (ITEM_STATUSES as $st): ?>
                                                <option value="<?= htmlspecialchars($st, ENT_QUOTES, 'UTF-8') ?>" <?= $item['status'] === $st ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars(ucfirst(str_replace('_', ' ', $st)), ENT_QUOTES, 'UTF-8') ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td>
                                        <?php
                                            $status = $item['status'];
                                            if ((int)$item['is_on_loan'] > 0) {
                                                $label = 'On loan';
                                                $class = 'bg-warning text-dark';
                                            } elseif ($item['status'] === 'in_circulation'){
                                                $label = 'Available';
                                                $class = 'bg-success';
                                            } else {
                                                $label = 'Not Available';
                                                $class = 'bg-danger';
                                            }
                                        ?>
                                        <span class="badge <?= $class ?>"><?= htmlspecialchars($label) ?></span>
                                    </td>
                                    <td class="text-center">
                                        <button type="submit" form="<?= $formId ?>" class="btn btn-sm btn-success">Save</button>
                                        <form method="POST" action="delete.php" class="d-inline" onsubmit="return confirm('Delete this copy?');">
                                            <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="type" value="item">
                                            <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
                                            <input type="hidden" name="publication_id" value="<?= (int)$pub['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (empty($items)): ?>
                                <tr><td colspan="6" class="text-center text-muted py-3">No copies registered for this publication.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <h6 class="border-bottom pb-2 mb-3">Add New Copy</h6>
                <form method="POST" action="" class="row g-2 align-items-end">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="add_item">

                    <div class="col-md-3">
                        <label class="form-label small mb-1">Barcode <span class="text-danger">*</span></label>
                        <input type="text" class="form-control form-control-sm" name="barcode" placeholder="e.g. LIB-0008" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1">Shelf Location</label>
                        <input type="text" class="form-control form-control-sm" name="location" placeholder="e.g. Rak A2">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small mb-1">Condition</label>
                        <select class="form-select form-select-sm" name="item_condition">
                            <?php foreach (ITEM_CONDITIONS as $cond): ?>
                                <option value="<?= htmlspecialchars($cond, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(ucfirst($cond), ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small mb-1">Status</label>
                        <select class="form-select form-select-sm" name="status">
                            <?php foreach (ITEM_STATUSES as $st): ?>
                                <option value="<?= htmlspecialchars($st, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(ucfirst(str_replace('_', ' ', $st)), ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <input type="hidden" name="acquisition_date" value="<?= date('Y-m-d') ?>">
                        <button type="submit" class="btn btn-sm btn-primary w-100">+ Add Copy</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>
