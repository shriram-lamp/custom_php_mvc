<?php
$formatAmount = function (float $value): string {
    return number_format($value, 2);
};

$formatBalance = function (float $value) use ($formatAmount): string {
    $nature = $value >= 0 ? 'Dr' : 'Cr';
    return $formatAmount(abs($value)) . ' ' . $nature;
};

$rows = $rows ?? [];
$totals = $totals ?? ['opening_debit' => 0, 'opening_credit' => 0, 'period_debit' => 0, 'period_credit' => 0, 'closing_debit' => 0, 'closing_credit' => 0];
$closingGap = abs(($totals['closing_debit'] ?? 0) - ($totals['closing_credit'] ?? 0));
?>
<div class="card border-0 shadow-sm">
    <div class="card-header border-0 pb-0">
        <div class="d-flex flex-wrap justify-content-between gap-2">
            <div>
                <p class="fs-xs text-uppercase text-muted mb-1">Accounts</p>
                <h4 class="card-title mb-0">Trial Balance</h4>
            </div>
            <div class="text-muted small">Tally-style report</div>
        </div>
    </div>
    <div class="card-body">
        <form method="get" class="row g-3 align-items-end">
            <input type="hidden" name="model" value="trial-balance">
            <div class="col-6 col-md-3">
                <label for="tbFrom" class="form-label">From</label>
                <input type="date" class="form-control" id="tbFrom" name="from_date" value="<?= htmlspecialchars($fromDate) ?>">
            </div>
            <div class="col-6 col-md-3">
                <label for="tbTo" class="form-label">To</label>
                <input type="date" class="form-control" id="tbTo" name="to_date" value="<?= htmlspecialchars($toDate) ?>">
            </div>
            <div class="col-12 col-md-6 text-md-end">
                <button type="submit" class="btn btn-primary px-4">Apply</button>
                <a href="?model=trial-balance" class="btn btn-link text-muted">Reset</a>
            </div>
        </form>

        <div class="row g-3 mt-3">
            <div class="col-6 col-xl-3">
                <div class="tb-stat">
                    <small class="text-muted text-uppercase">Opening Debit</small>
                    <p class="fs-5 mb-0 text-success"><?= $formatAmount($totals['opening_debit']) ?></p>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="tb-stat">
                    <small class="text-muted text-uppercase">Opening Credit</small>
                    <p class="fs-5 mb-0 text-danger"><?= $formatAmount($totals['opening_credit']) ?></p>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="tb-stat">
                    <small class="text-muted text-uppercase">Closing Debit</small>
                    <p class="fs-5 mb-0 text-success"><?= $formatAmount($totals['closing_debit']) ?></p>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="tb-stat">
                    <small class="text-muted text-uppercase">Closing Credit</small>
                    <p class="fs-5 mb-0 text-danger"><?= $formatAmount($totals['closing_credit']) ?></p>
                    <?php if ($closingGap > 0.01): ?>
                        <span class="badge bg-warning-subtle text-warning mt-1">Difference <?= $formatAmount($closingGap) ?></span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="table-responsive mt-4">
            <table class="table align-middle table-hover trial-table">
                <thead>
                    <tr>
                        <th>Account</th>
                        <th style="width: 180px;">Group</th>
                        <th class="text-end" style="width: 150px;">Opening</th>
                        <th class="text-end" style="width: 130px;">Debit</th>
                        <th class="text-end" style="width: 130px;">Credit</th>
                        <th class="text-end" style="width: 150px;">Closing</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($rows)): ?>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold"><?= htmlspecialchars($row['name']) ?></div>
                                    <div class="text-muted small">Code <?= htmlspecialchars($row['code'] ?: '—') ?> · <?= htmlspecialchars($row['account_type']) ?></div>
                                </td>
                                <td><?= htmlspecialchars($row['group_name'] ?: 'Ungrouped') ?></td>
                                <td class="text-end">
                                    <?php $opening = $row['opening_balance']; ?>
                                    <span class="<?= $opening >= 0 ? 'text-success' : 'text-danger' ?>">
                                        <?= $formatAmount(abs($opening)) ?> <?= $opening >= 0 ? 'Dr' : 'Cr' ?>
                                    </span>
                                </td>
                                <td class="text-end text-success"><?= $formatAmount($row['period_debit']) ?></td>
                                <td class="text-end text-danger"><?= $formatAmount($row['period_credit']) ?></td>
                                <td class="text-end">
                                    <?php $closing = $row['closing_balance']; ?>
                                    <span class="<?= $closing >= 0 ? 'text-success' : 'text-danger' ?> fw-semibold">
                                        <?= $formatAmount(abs($closing)) ?> <?= $closing >= 0 ? 'Dr' : 'Cr' ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-5">
                                No ledger activity found for the selected range.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr class="table-secondary">
                        <th colspan="2">Totals</th>
                        <th class="text-end">
                            <div>Dr <?= $formatAmount($totals['opening_debit']) ?></div>
                            <div>Cr <?= $formatAmount($totals['opening_credit']) ?></div>
                        </th>
                        <th class="text-end text-success"><?= $formatAmount($totals['period_debit']) ?></th>
                        <th class="text-end text-danger"><?= $formatAmount($totals['period_credit']) ?></th>
                        <th class="text-end">
                            <div>Dr <?= $formatAmount($totals['closing_debit']) ?></div>
                            <div>Cr <?= $formatAmount($totals['closing_credit']) ?></div>
                        </th>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<style>
.trial-table thead th {
    background: #f7f9fc;
    border-bottom: 1px solid #e5ecf6;
    text-transform: uppercase;
    font-size: 0.75rem;
    letter-spacing: .08em;
}
.trial-table tbody td {
    border-bottom-color: #f1f3f9;
}
.tb-stat {
    padding: 0.85rem 1rem;
    border: 1px solid #e9edf5;
    border-radius: 0.75rem;
    background: #fff;
}
</style>
