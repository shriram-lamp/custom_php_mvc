<?php
$formatMoney = function (float $value): string {
    if (abs($value) < 0.005) {
        return '';
    }
    return number_format($value, 2);
};

$runningBalance = $openingBalance;
$hasEntries = !empty($entries);
$periodDebit = array_sum(array_column($entries, 'debit_amount'));
$periodCredit = array_sum(array_column($entries, 'credit_amount'));
?>
<div class="card border-0 shadow-sm">
    <div class="card-header border-0 pb-0">
        <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between">
            <div>
                <p class="fs-xs text-uppercase text-muted mb-1">Accounts</p>
                <h4 class="card-title mb-0">Cashbook</h4>
            </div>
            <div class="text-muted small">Tally-style view</div>
        </div>
    </div>
    <div class="card-body">
        <form method="get" class="row g-3 align-items-end">
            <input type="hidden" name="model" value="cashbook">
            <div class="col-12 col-md-5">
                <label for="cashbookAccount" class="form-label">Cash Ledger</label>
                <select class="form-select" id="cashbookAccount" name="account_id" data-choices>
                    <?php foreach ($accounts as $account): ?>
                        <option value="<?= (int)$account['id'] ?>" <?= $account['id'] === $selectedAccountId ? 'selected' : '' ?>>
                            <?= htmlspecialchars($account['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label for="cashbookFrom" class="form-label">From</label>
                <input type="date" class="form-control" id="cashbookFrom" name="from_date" value="<?= htmlspecialchars($fromDate) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label for="cashbookTo" class="form-label">To</label>
                <input type="date" class="form-control" id="cashbookTo" name="to_date" value="<?= htmlspecialchars($toDate) ?>">
            </div>
            <div class="col-12 col-md-3 text-md-end">
                <button type="submit" class="btn btn-primary px-4">Apply</button>
            </div>
        </form>

        <div class="table-responsive mt-4">
            <table class="table align-middle table-hover cashbook-table">
                <thead>
                    <tr>
                        <th style="width: 120px;">Date</th>
                        <th>Particulars</th>
                        <th style="width: 140px;">Voucher Type</th>
                        <th style="width: 140px;">Voucher No.</th>
                        <th class="text-end" style="width: 130px;">Debit</th>
                        <th class="text-end" style="width: 130px;">Credit</th>
                        <th class="text-end" style="width: 140px;">Balance</th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="table-light">
                        <td colspan="6"><strong>Opening Balance</strong></td>
                        <td class="text-end fw-semibold text-primary">
                            <?= $formatMoney($runningBalance) !== '' ? $formatMoney($runningBalance) : '0.00' ?>
                        </td>
                    </tr>
                    <?php if ($hasEntries): ?>
                        <?php foreach ($entries as $entry): ?>
                            <?php $runningBalance += ($entry['debit_amount'] - $entry['credit_amount']); ?>
                            <tr>
                                <td><?= date('d M Y', strtotime($entry['voucher_date'])) ?></td>
                                <td>
                                    <div class="cashbook-particulars"><?= htmlspecialchars($entry['particulars']) ?></div>
                                    <?php if (!empty($entry['narration'])): ?>
                                        <div class="cashbook-narration"><?= htmlspecialchars($entry['narration']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($entry['voucher_type']) ?></td>
                                <td><?= htmlspecialchars($entry['voucher_number']) ?></td>
                                <td class="text-end text-success">
                                    <?= $formatMoney($entry['debit_amount']) ?>
                                </td>
                                <td class="text-end text-danger">
                                    <?= $formatMoney($entry['credit_amount']) ?>
                                </td>
                                <td class="text-end fw-semibold">
                                    <?= $formatMoney($runningBalance) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-5">
                                No ledger movement found for the selected period.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr class="table-secondary">
                        <th colspan="4">Closing Balance</th>
                        <th class="text-end text-success">
                            <?php $sumDebit = $formatMoney((float)$periodDebit); ?>
                            <?= $sumDebit !== '' ? $sumDebit : '0.00' ?>
                        </th>
                        <th class="text-end text-danger">
                            <?php $sumCredit = $formatMoney((float)$periodCredit); ?>
                            <?= $sumCredit !== '' ? $sumCredit : '0.00' ?>
                        </th>
                        <th class="text-end fw-bold">
                            <?php $closing = $formatMoney($runningBalance); ?>
                            <?= $closing !== '' ? $closing : '0.00' ?>
                        </th>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<style>
.cashbook-table thead th {
    background: #f7f9fc;
    border-bottom: 1px solid #e5ecf6;
    text-transform: uppercase;
    font-size: 0.75rem;
    letter-spacing: .08em;
}
.cashbook-particulars {
    font-weight: 600;
}
.cashbook-narration {
    font-size: 0.75rem;
    color: #6b7280;
}
.cashbook-table tbody tr td {
    border-bottom-color: #f1f3f9;
}
</style>
