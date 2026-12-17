<?php
    // details.php
    // Publication details modal. Included from index.php after the catalogue table.
    // Like edit.php, data is loaded server-side with mysqli prepared statements
    // and rendered with htmlspecialchars(). No API call is needed.
    require_once __DIR__ . '/auth.php';
    require_once __DIR__ . '/config.php';
    require_once __DIR__ . '/loans_helpers.php';

    // $publications is provided by index.php (the current catalogue page).
    $detailPublications = (isset($publications) && is_array($publications)) ? $publications : [];
    $detailIds = array_map('intval', array_column($detailPublications, 'id'));

    $detailAuthorships = [];
    $detailItems = [];

    if (!empty($detailIds)) {
        $placeholders = implode(',', array_fill(0, count($detailIds), '?'));
        $idTypes = str_repeat('i', count($detailIds));

        // Contributors (same query shape as edit.php)
        $dAuthStmt = $conn->prepare("
            SELECT a.publication_id, a.creator_id, a.role, a.position,
                   TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', c.last_name)) AS full_name
            FROM authorship a
            JOIN creator c ON c.id = a.creator_id
            WHERE a.publication_id IN ($placeholders)
            ORDER BY a.position ASC, c.last_name ASC
        ");
        $dAuthStmt->bind_param($idTypes, ...$detailIds);
        $dAuthStmt->execute();
        foreach ($dAuthStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $a) {
            $detailAuthorships[(int)$a['publication_id']][] = $a;
        }
        $dAuthStmt->close();

        // Physical copies (same query shape as edit.php)
        $dItemStmt = $conn->prepare("
            SELECT i.*,
                   (SELECT COUNT(*) FROM loan l WHERE l.item_id = i.id AND l.in_date IS NULL) AS is_on_loan
            FROM item i
            WHERE i.publication_id IN ($placeholders)
            ORDER BY i.id ASC
        ");
        $dItemStmt->bind_param($idTypes, ...$detailIds);
        $dItemStmt->execute();
        foreach ($dItemStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $it) {
            $detailItems[(int)$it['publication_id']][] = $it;
        }
        $dItemStmt->close();
    }
?>

<!-- Publication Details & Copies Modals (one per publication on this page) -->
<?php foreach ($detailPublications as $pub): ?>
    <?php
        $pubId = (int)$pub['id'];
        $pubAuthorships = $detailAuthorships[$pubId] ?? [];
        $pubItems = $detailItems[$pubId] ?? [];
    ?>
    <div class="modal fade" id="publicationModal<?= $pubId ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title"><?= htmlspecialchars($pub['title'] ?? 'Publication Details', ENT_QUOTES, 'UTF-8') ?></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <dl class="row mb-3">
                        <dt class="col-sm-3">Publisher</dt>
                        <dd class="col-sm-9">
                            <?= htmlspecialchars(($pub['publisher_name'] ?: '—') . (!empty($pub['year']) ? ' (' . $pub['year'] . ')' : ''), ENT_QUOTES, 'UTF-8') ?>
                        </dd>

                        <dt class="col-sm-3">Media Type</dt>
                        <dd class="col-sm-9"><?= htmlspecialchars($pub['media_type'] ?: '—', ENT_QUOTES, 'UTF-8') ?></dd>

                        <dt class="col-sm-3">ISBN</dt>
                        <dd class="col-sm-9"><?= htmlspecialchars($pub['isbn'] ?: '—', ENT_QUOTES, 'UTF-8') ?></dd>

                        <dt class="col-sm-3">Language / Pages</dt>
                        <dd class="col-sm-9">
                            <?= htmlspecialchars(($pub['language'] ?: '—') . ' · ' . (!empty($pub['page_count']) ? $pub['page_count'] . ' pages' : '—'), ENT_QUOTES, 'UTF-8') ?>
                        </dd>

                        <dt class="col-sm-3">Contributors</dt>
                        <dd class="col-sm-9">
                            <?php if (empty($pubAuthorships)): ?>
                                <span class="text-muted">None listed</span>
                            <?php else: ?>
                                <?php foreach ($pubAuthorships as $idx => $a): ?>
                                    <?= $idx > 0 ? ', ' : '' ?><?= htmlspecialchars($a['full_name'], ENT_QUOTES, 'UTF-8') ?>
                                    <span class="badge bg-secondary"><?= htmlspecialchars($a['role'], ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </dd>

                        <dt class="col-sm-3">Description</dt>
                        <dd class="col-sm-9"><?= htmlspecialchars($pub['description'] ?: '—', ENT_QUOTES, 'UTF-8') ?></dd>
                    </dl>

                    <h6 class="border-bottom pb-2">Physical Copies</h6>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Barcode</th>
                                    <th>Shelf Location</th>
                                    <th>Condition</th>
                                    <th>Availability</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($pubItems as $item): ?>
                                    <tr>
                                        <td><code><?= htmlspecialchars($item['barcode'] ?: '—', ENT_QUOTES, 'UTF-8') ?></code></td>
                                        <td><?= htmlspecialchars($item['location'] ?: '—', ENT_QUOTES, 'UTF-8') ?></td>
                                        <td>
                                            <span class="badge <?= badge_colour(ITEM_CONDITIONS_COLORS, $item['item_condition']) ?>">
                                                <?= htmlspecialchars(ucfirst($item['item_condition'] ?? '')) ?>
                                            </span>
                                        </td>
                                        </td>
                                        <td>
                                            <?php
                                                [$label, $class] = loan_availability($item['status'], (int)$item['is_on_loan']);
                                            ?>
                                            <span class="badge <?= $class ?>"><?= htmlspecialchars($label) ?></span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (empty($pubItems)): ?>
                                    <tr><td colspan="4" class="text-center text-muted">No physical copies registered.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<script>
    // Open the matching modal when a Details button in the catalogue is clicked.
    document.addEventListener('click', function (event) {
        const button = event.target.closest('.btn-view-details');
        if (!button) {
            return;
        }

        const modalElement = document.getElementById('publicationModal' + button.dataset.id);
        if (modalElement) {
            bootstrap.Modal.getOrCreateInstance(modalElement).show();
        }
    });
</script>