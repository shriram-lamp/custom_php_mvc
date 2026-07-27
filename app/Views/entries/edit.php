<?php
$voucher = $voucher ?? [];
$lines = $lines ?? [];
$accounts = $accounts ?? [];
$status = $status ?? '';
$message = $message ?? '';
$voucherId = (int) ($voucher['id'] ?? 0);
?>

<div class="row g-3">
    <div class="col-12">
        <div class="card border-0 shadow-sm">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h5 class="mb-1">Edit Entry</h5>
                    <p class="text-muted mb-0">Voucher <?= htmlspecialchars((string) ($voucher['voucher_no'] ?? '-')) ?> &middot; <?= htmlspecialchars((string) ($voucher['voucher_type_code'] ?? '-')) ?></p>
                </div>
                <a href="?model=entries&action=index" class="btn btn-outline-secondary btn-sm">Back to Entries</a>
            </div>
            <div class="card-body">
                <?php if ($status === 'success') : ?>
                    <div class="alert alert-success mb-3"><?= htmlspecialchars($message !== '' ? $message : 'Entry updated.') ?></div>
                <?php elseif ($status === 'error') : ?>
                    <div class="alert alert-danger mb-3"><?= htmlspecialchars($message !== '' ? $message : 'Unable to update entry.') ?></div>
                <?php endif; ?>

                <form method="post" action="?model=entries&action=update&id=<?= $voucherId ?>" id="entryEditForm">
                    <div class="row g-3 mb-3">
                        <div class="col-12 col-md-4">
                            <label class="form-label">Voucher Date</label>
                            <input type="date" class="form-control" name="voucher_date" value="<?= htmlspecialchars((string) ($voucher['voucher_date'] ?? '')) ?>" required>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label">Reference No.</label>
                            <input type="text" class="form-control" name="reference_no" value="<?= htmlspecialchars((string) ($voucher['reference_no'] ?? '')) ?>">
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label">Narration</label>
                            <input type="text" class="form-control" name="narration" value="<?= htmlspecialchars((string) ($voucher['narration'] ?? '')) ?>">
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-sm align-middle" id="entryLinesTable">
                            <thead class="table-light">
                                <tr>
                                    <th>Account</th>
                                    <th style="width:160px;">Debit</th>
                                    <th style="width:160px;">Credit</th>
                                    <th style="width:50px;"></th>
                                </tr>
                            </thead>
                            <tbody data-lines-body>
                                <?php foreach ($lines as $index => $line) : ?>
                                    <tr>
                                        <td>
                                            <select class="form-select" name="lines[<?= $index ?>][account_id]" required>
                                                <option value="">Select account</option>
                                                <?php foreach ($accounts as $acc) : ?>
                                                    <option value="<?= (int) $acc['id'] ?>" <?= ((int) $acc['id'] === (int) ($line['account_id'] ?? 0)) ? 'selected' : '' ?>>
                                                        <?= htmlspecialchars(($acc['name'] ?? '') . ' (' . ($acc['code'] ?? '-') . ')') ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </td>
                                        <td><input type="number" step="0.01" class="form-control" name="lines[<?= $index ?>][debit_amount]" value="<?= (float) ($line['debit_amount'] ?? 0) ?>"></td>
                                        <td><input type="number" step="0.01" class="form-control" name="lines[<?= $index ?>][credit_amount]" value="<?= (float) ($line['credit_amount'] ?? 0) ?>"></td>
                                        <td class="text-center"><button type="button" class="btn btn-ghost-danger btn-sm" data-remove-line><i class="ph-x"></i></button></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <template data-line-template>
                            <tr>
                                <td>
                                    <select class="form-select" name="lines[__INDEX__][account_id]" required>
                                        <option value="">Select account</option>
                                        <?php foreach ($accounts as $acc) : ?>
                                            <option value="<?= (int) $acc['id'] ?>"><?= htmlspecialchars(($acc['name'] ?? '') . ' (' . ($acc['code'] ?? '-') . ')') ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td><input type="number" step="0.01" class="form-control" name="lines[__INDEX__][debit_amount]" value="0"></td>
                                <td><input type="number" step="0.01" class="form-control" name="lines[__INDEX__][credit_amount]" value="0"></td>
                                <td class="text-center"><button type="button" class="btn btn-ghost-danger btn-sm" data-remove-line><i class="ph-x"></i></button></td>
                            </tr>
                        </template>
                    </div>
                    <button type="button" class="btn btn-soft-primary btn-sm mb-3" id="addLineBtn"><i class="bi bi-plus-circle me-1"></i>Add Line</button>

                    <div class="d-flex justify-content-end gap-2">
                        <a href="?model=entries&action=index" class="btn btn-link text-muted">Cancel</a>
                        <button type="submit" class="btn btn-primary">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var nextIndex = <?= count($lines) ?>;
    var body = document.querySelector('[data-lines-body]');
    var template = document.querySelector('[data-line-template]');
    var addBtn = document.getElementById('addLineBtn');
    if (!body || !template || !addBtn) { return; }
    addBtn.addEventListener('click', function () {
        var html = template.innerHTML.replace(/__INDEX__/g, nextIndex++);
        var wrapper = document.createElement('tbody');
        wrapper.innerHTML = html;
        body.appendChild(wrapper.firstElementChild);
    });
    body.addEventListener('click', function (event) {
        var btn = event.target.closest('[data-remove-line]');
        if (!btn) { return; }
        var row = btn.closest('tr');
        if (row) { row.remove(); }
    });
})();
</script>
