<?php
/**
 * Publication details modal.
 * Include this file from index.php after the catalogue table.
 * The existing api/api_publications.php endpoint supplies the detail data.
 */
?>

<!-- Publication Details & Copies Modal -->
<div class="modal fade" id="publicationModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title" id="pubModalTitle">Publication Details</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="pubModalBody">
                <div class="text-center text-muted py-4">Loading...</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    document.addEventListener('DOMContentLoaded', function () {
        const modalEl = document.getElementById('publicationModal');
        if (!modalEl) return;

        const modal = new bootstrap.Modal(modalEl);
        const modalTitle = document.getElementById('pubModalTitle');
        const modalBody = document.getElementById('pubModalBody');

        document.querySelectorAll('.btn-view-details').forEach(function (btn) {
            btn.addEventListener('click', async function () {
                const id = btn.dataset.id;
                modalTitle.textContent = 'Loading...';
                modalBody.innerHTML = '<div class="text-center text-muted py-4">Fetching catalogue data...</div>';
                modal.show();

                try {
                    const res = await apiFetch(`api/api_publications.php?id=${encodeURIComponent(id)}`);
                    const pub = res.data;

                    modalTitle.textContent = pub.title;

                    const authorsHtml = pub.authors && pub.authors.length
                        ? pub.authors.map(function (author) {
                            return `${escapeHtml(author.full_name)} <span class="badge bg-secondary">${escapeHtml(author.role)}</span>`;
                        }).join(', ')
                        : '<span class="text-muted">None listed</span>';

                    const itemsRows = pub.items && pub.items.length
                        ? pub.items.map(function (item) {
                            let stateBadge = '<span class="badge bg-success">Available</span>';

                            if (Number(item.is_on_loan) > 0) {
                                stateBadge = '<span class="badge bg-warning text-dark">On Loan</span>';
                            } else if (item.status !== 'in_circulation') {
                                stateBadge = `<span class="badge bg-secondary">${escapeHtml(item.status.replace('_', ' '))}</span>`;
                            }

                            return `
                                <tr>
                                    <td><code>${escapeHtml(item.barcode)}</code></td>
                                    <td>${escapeHtml(item.location || '—')}</td>
                                    <td>${escapeHtml(item.item_condition)}</td>
                                    <td>${stateBadge}</td>
                                </tr>
                            `;
                        }).join('')
                        : '<tr><td colspan="4" class="text-center text-muted">No physical copies registered.</td></tr>';

                    modalBody.innerHTML = `
                        <dl class="row mb-3">
                            <dt class="col-sm-3">Publisher</dt>
                            <dd class="col-sm-9">${escapeHtml(pub.publisher_name || '—')} ${pub.year ? `(${escapeHtml(pub.year)})` : ''}</dd>

                            <dt class="col-sm-3">Media Type</dt>
                            <dd class="col-sm-9">${escapeHtml(pub.media_type)}</dd>

                            <dt class="col-sm-3">ISBN</dt>
                            <dd class="col-sm-9">${escapeHtml(pub.isbn || '—')}</dd>

                            <dt class="col-sm-3">Language / Pages</dt>
                            <dd class="col-sm-9">${escapeHtml(pub.language || '—')} · ${pub.page_count ? escapeHtml(pub.page_count) + ' pages' : '—'}</dd>

                            <dt class="col-sm-3">Contributors</dt>
                            <dd class="col-sm-9">${authorsHtml}</dd>

                            <dt class="col-sm-3">Description</dt>
                            <dd class="col-sm-9">${escapeHtml(pub.description || '—')}</dd>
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
                                <tbody>${itemsRows}</tbody>
                            </table>
                        </div>
                    `;
                } catch (err) {
                    modalTitle.textContent = 'Error';
                    modalBody.innerHTML = `<div class="alert alert-danger mb-0">${escapeHtml(err.message)}</div>`;
                }
            });
        });
    });
})();
</script>