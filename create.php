<?php
    // create.php
    require_once __DIR__ . '/auth.php';
    require_once __DIR__ . '/config.php';
    require_staff_or_admin();
    csrf_check();

    // Ambil daftar publisher dan creator yang sudah ada untuk dropdown
    $publishers =$conn->query("SELECT id, name FROM publisher ORDER BY name ASC")->fetch_all(MYSQLI_ASSOC);
    $creators =$conn->query("
        SELECT id, TRIM(CONCAT(COALESCE(first_name, ''), ' ', last_name)) AS full_name
        FROM creator
        ORDER BY last_name ASC, first_name ASC
    ")->fetch_all(MYSQLI_ASSOC);

    $errors = [];$form = [
        'title' => '',
        'media_type' => 'book',
        'year' => '',
        'publisher_id' => '',
        'new_publisher' => '',
        'isbn' => '',
        'language' => 'en',
        'page_count' => '',
        'description' => '',
        'creator_id' => '',
        'new_creator_first' => '',
        'new_creator_last' => '',
        'authorship_role' => 'author',
        'barcode' => '',
        'acquisition_date' => date('Y-m-d'),
        'item_condition' => 'new',
        'status' => 'in_circulation',
        'location' => '',
    ];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        foreach ($form as$key => $default) {$form[$key] = trim((string)($_POST[$key] ?? $default));
        }

        // Validasi Publication
        if ($form['title'] === '' || mb_strlen($form['title']) > 255) {$errors[] = 'Title is required (max 255 characters).';
        }
        if (!in_array($form['media_type'], PUBLICATION_TYPES, true)) {$errors[] = 'Invalid media type.';
        }
        if ($form['year'] !== '' && filter_var($form['year'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1000, 'max_range' => 2100]]) === false) {$errors[] = 'Publication year must be a valid 4-digit year.';
        }
        if ($form['page_count'] !== '' && filter_var($form['page_count'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {$errors[] = 'Page count must be a positive integer.';
        }

        // Validasi Authorship opsional
        $hasCreatorInput = ($form['creator_id'] !== '' || $form['new_creator_last'] !== '' ||$form['new_creator_first'] !== '');
        if ($hasCreatorInput) {
            if ($form['creator_id'] === '' && $form['new_creator_last'] === '') {$errors[] = 'Last name is required when adding a new creator.';
            }
            if (!in_array($form['authorship_role'], AUTHORSHIP_ROLES, true)) {$errors[] = 'Invalid authorship role.';
            }
        }

        // Validasi Item (Copy) opsional
        if ($form['barcode'] !== '') {
            if (!in_array($form['item_condition'], ITEM_CONDITIONS, true)) {$errors[] = 'Invalid item condition.';
            }
            if (!in_array($form['status'], ITEM_STATUSES, true)) {$errors[] = 'Invalid item status.';
            }
        }

        if (!$errors) {$conn->begin_transaction();
            try {
                // 1. Resolve Publisher
                $publisherId = null;
                if ($form['new_publisher'] !== '') {
                    $chkPub =$conn->prepare("SELECT id FROM publisher WHERE name = ? LIMIT 1");
                    $chkPub->bind_param('s',$form['new_publisher']);
                    $chkPub->execute();$existingPub = $chkPub->get_result()->fetch_assoc();$chkPub->close();

                    if ($existingPub) {
                        $publisherId = (int)$existingPub['id'];
                    } else {
                        $insPub =$conn->prepare("INSERT INTO publisher (name) VALUES (?)");
                        $insPub->bind_param('s', $form['new_publisher']);$insPub->execute();
                        $publisherId = (int)$conn->insert_id;
                        $insPub->close();
                    }
                } elseif ($form['publisher_id'] !== '') {
                    $publisherId = (int)$form['publisher_id'];
                }

                // 2. Insert Publication
                $yearVal = $form['year'] !== '' ? (int)$form['year'] : null;
                $isbnVal = $form['isbn'] !== '' ?$form['isbn'] : null;
                $langVal = $form['language'] !== '' ?$form['language'] : null;
                $descVal = $form['description'] !== '' ?$form['description'] : null;
                $pageVal = $form['page_count'] !== '' ? (int)$form['page_count'] : null;

                $insPubl =$conn->prepare("
                    INSERT INTO publication (title, media_type, year, publisher_id, isbn, language, description, page_count)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $insPubl->bind_param(
                    'ssiisssi',
                    $form['title'],$form['media_type'],
                    $yearVal,$publisherId,
                    $isbnVal,$langVal,
                    $descVal,$pageVal
                );
                $insPubl->execute();
                $publicationId = (int)$conn->insert_id;
                $insPubl->close();

                // 3. Insert Authorship (jika diisi)
                if ($hasCreatorInput) {$creatorId = null;
                    if ($form['new_creator_last'] !== '') {$firstName = $form['new_creator_first'] !== '' ?$form['new_creator_first'] : null;
                        $insCreator =$conn->prepare("INSERT INTO creator (first_name, last_name) VALUES (?, ?)");
                        $insCreator->bind_param('ss',$firstName, $form['new_creator_last']);$insCreator->execute();
                        $creatorId = (int)$conn->insert_id;
                        $insCreator->close();
                    } else {
                        $creatorId = (int)$form['creator_id'];
                    }

                    if ($creatorId > 0) {$pos = 1;
                        $insAuth =$conn->prepare("
                            INSERT INTO authorship (publication_id, creator_id, role, position)
                            VALUES (?, ?, ?, ?)
                        ");
                        $insAuth->bind_param('iisi', $publicationId,$creatorId, $form['authorship_role'],$pos);
                        $insAuth->execute();$insAuth->close();
                    }
                }

                // 4. Insert Initial Item / Copy (jika barcode diisi)
                if ($form['barcode'] !== '') {$acqDate = $form['acquisition_date'] !== '' ?$form['acquisition_date'] : null;
                    $locVal = $form['location'] !== '' ?$form['location'] : null;

                    $insItem =$conn->prepare("
                        INSERT INTO item (publication_id, barcode, acquisition_date, item_condition, status, location)
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");
                    $insItem->bind_param(
                        'isssss',
                        $publicationId,$form['barcode'],
                        $acqDate,$form['item_condition'],
                        $form['status'],$locVal
                    );
                    $insItem->execute();$insItem->close();
                }

                $conn->commit();
                flash_set('success', 'Publication added. You can add more authors or copies below.');
                header("Location: edit.php?id=" . $publicationId);
                exit;
            } catch (mysqli_sql_exception $e) {$conn->rollback();
                if ($e->getCode() === 1062) {$errors[] = 'Duplicate ISBN or Barcode detected. Please use a unique value.';
                } else {
                    $errors[] = 'Database error: ' .$e->getMessage();
                }
            }
        }
    }
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <?php include 'head.php'; ?>
    <title>Add Publication</title>
</head>

<body class="bg-light">
    <?php include 'navbar.php'; ?>
    <div class="container mt-5 mb-5">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                <?php foreach ($errors as$e): ?>
                    <div class="alert alert-danger py-2"><?= htmlspecialchars($e, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endforeach; ?>

                <div class="card shadow-sm">
                    <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">Add New Publication</h5>
                        <a href="index.php" class="btn btn-sm btn-light">Back to Catalogue</a>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="">
                            <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

                            <h6 class="text-primary border-bottom pb-2 mb-3">1. Publication Details</h6>
                            <div class="row g-3 mb-4">
                                <div class="col-md-8">
                                    <label for="title" class="form-label">Title <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="title" name="title" maxlength="255" value="<?= htmlspecialchars($form['title'], ENT_QUOTES, 'UTF-8') ?>" required>
                                </div>
                                <div class="col-md-4">
                                    <label for="media_type" class="form-label">Media Type <span class="text-danger">*</span></label>
                                    <select class="form-select" id="media_type" name="media_type" required>
                                        <?php foreach (PUBLICATION_TYPES as $type): ?>
                                            <option value="<?= htmlspecialchars($type, ENT_QUOTES, 'UTF-8') ?>" <?= $form['media_type'] ===$type ? 'selected' : '' ?>>
                                                <?= htmlspecialchars(ucfirst($type), ENT_QUOTES, 'UTF-8') ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-md-6">
                                    <label for="publisher_id" class="form-label">Existing Publisher</label>
                                    <select class="form-select" id="publisher_id" name="publisher_id">
                                        <option value="">— Select Publisher —</option>
                                        <?php foreach ($publishers as$pub): ?>
                                            <option value="<?= (int)$pub['id'] ?>" <?= (string)$pub['id'] ===$form['publisher_id'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($pub['name'], ENT_QUOTES, 'UTF-8') ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label for="new_publisher" class="form-label">Or Add New Publisher</label>
                                    <input type="text" class="form-control" id="new_publisher" name="new_publisher" placeholder="Overrides dropdown if filled" value="<?= htmlspecialchars($form['new_publisher'], ENT_QUOTES, 'UTF-8') ?>">
                                </div>

                                <div class="col-md-4">
                                    <label for="isbn" class="form-label">ISBN</label>
                                    <input type="text" class="form-control" id="isbn" name="isbn" maxlength="20" value="<?= htmlspecialchars($form['isbn'], ENT_QUOTES, 'UTF-8') ?>">
                                </div>
                                <div class="col-md-3">
                                    <label for="year" class="form-label">Year</label>
                                    <input type="number" class="form-control" id="year" name="year" min="1000" max="2100" value="<?= htmlspecialchars($form['year'], ENT_QUOTES, 'UTF-8') ?>">
                                </div>
                                <div class="col-md-2">
                                    <label for="language" class="form-label">Language</label>
                                    <input type="text" class="form-control" id="language" name="language" maxlength="10" placeholder="en / id" value="<?= htmlspecialchars($form['language'], ENT_QUOTES, 'UTF-8') ?>">
                                </div>
                                <div class="col-md-3">
                                    <label for="page_count" class="form-label">Pages</label>
                                    <input type="number" class="form-control" id="page_count" name="page_count" min="1" value="<?= htmlspecialchars($form['page_count'], ENT_QUOTES, 'UTF-8') ?>">
                                </div>

                                <div class="col-12">
                                    <label for="description" class="form-label">Description</label>
                                    <textarea class="form-control" id="description" name="description" rows="2"><?= htmlspecialchars($form['description'], ENT_QUOTES, 'UTF-8') ?></textarea>
                                </div>
                            </div>

                            <h6 class="text-primary border-bottom pb-2 mb-3">2. Primary Author / Creator (Optional)</h6>
                            <div class="row g-3 mb-4">
                                <div class="col-md-4">
                                    <label for="creator_id" class="form-label">Existing Creator</label>
                                    <select class="form-select" id="creator_id" name="creator_id">
                                        <option value="">— Select Creator —</option>
                                        <?php foreach ($creators as$c): ?>
                                            <option value="<?= (int)$c['id'] ?>" <?= (string)$c['id'] ===$form['creator_id'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($c['full_name'], ENT_QUOTES, 'UTF-8') ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label for="new_creator_first" class="form-label">Or New First Name</label>
                                    <input type="text" class="form-control" id="new_creator_first" name="new_creator_first" value="<?= htmlspecialchars($form['new_creator_first'], ENT_QUOTES, 'UTF-8') ?>">
                                </div>
                                <div class="col-md-3">
                                    <label for="new_creator_last" class="form-label">New Last Name</label>
                                    <input type="text" class="form-control" id="new_creator_last" name="new_creator_last" value="<?= htmlspecialchars($form['new_creator_last'], ENT_QUOTES, 'UTF-8') ?>">
                                </div>
                                <div class="col-md-2">
                                    <label for="authorship_role" class="form-label">Role</label>
                                    <select class="form-select" id="authorship_role" name="authorship_role">
                                        <?php foreach (AUTHORSHIP_ROLES as $role): ?>
                                            <option value="<?= htmlspecialchars($role, ENT_QUOTES, 'UTF-8') ?>" <?= $form['authorship_role'] ===$role ? 'selected' : '' ?>>
                                                <?= htmlspecialchars(ucfirst($role), ENT_QUOTES, 'UTF-8') ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <h6 class="text-primary border-bottom pb-2 mb-3">3. First Physical Copy / Item (Optional)</h6>
                            <div class="row g-3 mb-4">
                                <div class="col-md-3">
                                    <label for="barcode" class="form-label">Barcode</label>
                                    <input type="text" class="form-control" id="barcode" name="barcode" placeholder="e.g. LIB-0008" value="<?= htmlspecialchars($form['barcode'], ENT_QUOTES, 'UTF-8') ?>">
                                </div>
                                <div class="col-md-3">
                                    <label for="location" class="form-label">Shelf Location</label>
                                    <input type="text" class="form-control" id="location" name="location" placeholder="e.g. Rak A1" value="<?= htmlspecialchars($form['location'], ENT_QUOTES, 'UTF-8') ?>">
                                </div>
                                <div class="col-md-2">
                                    <label for="item_condition" class="form-label">Condition</label>
                                    <select class="form-select" id="item_condition" name="item_condition">
                                        <?php foreach (ITEM_CONDITIONS as $cond): ?>
                                            <option value="<?= htmlspecialchars($cond, ENT_QUOTES, 'UTF-8') ?>" <?= $form['item_condition'] ===$cond ? 'selected' : '' ?>>
                                                <?= htmlspecialchars(ucfirst($cond), ENT_QUOTES, 'UTF-8') ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <label for="status" class="form-label">Status</label>
                                    <select class="form-select" id="status" name="status">
                                        <?php foreach (ITEM_STATUSES as $st): ?>
                                            <option value="<?= htmlspecialchars($st, ENT_QUOTES, 'UTF-8') ?>" <?= $form['status'] === $st ? 'selected' : '' ?>>
                                                <?= htmlspecialchars(ucfirst(str_replace('_', ' ', $st)), ENT_QUOTES, 'UTF-8') ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <label for="acquisition_date" class="form-label">Acquired</label>
                                    <input type="date" class="form-control" id="acquisition_date" name="acquisition_date" value="<?= htmlspecialchars($form['acquisition_date'], ENT_QUOTES, 'UTF-8') ?>">
                                </div>
                            </div>

                            <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                                <a href="index.php" class="btn btn-secondary">Cancel</a>
                                <button type="submit" class="btn btn-success">Save Publication</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>
