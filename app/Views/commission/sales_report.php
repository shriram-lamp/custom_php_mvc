<?php
$rows = $rows ?? [];
$fromDate = $fromDate ?? '';
$toDate = $toDate ?? '';

$fmt = function (float $value): string {
    return number_format($value, 2);
};

$fmtDrCr = function (float $value): string {
    if (abs($value) < 0.005) {
        return '';
    }
    return number_format(abs($value), 2) . ' ' . ($value >= 0 ? 'Cr' : 'Dr');
};
?>
<div class="card border-0 shadow-sm">
    <div class="card-header border-0 pb-0">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
            <div>
                <p class="fs-xs text-uppercase text-muted mb-1">Reports</p>
                <h4 class="card-title mb-1">Sales Register</h4>
                <div class="text-muted small"><?= htmlspecialchars($fromDate, ENT_QUOTES) ?> to <?= htmlspecialchars($toDate, ENT_QUOTES) ?></div>
            </div>
            <form method="get" class="row g-2 align-items-end">
                <input type="hidden" name="model" value="commission">
                <input type="hidden" name="action" value="salesReport">
                <div class="col-auto">
                    <label class="form-label mb-1" for="salesFrom">From</label>
                    <input type="date" class="form-control form-control-sm" id="salesFrom" name="from_date" value="<?= htmlspecialchars($fromDate, ENT_QUOTES) ?>">
                </div>
                <div class="col-auto">
                    <label class="form-label mb-1" for="salesTo">To</label>
                    <input type="date" class="form-control form-control-sm" id="salesTo" name="to_date" value="<?= htmlspecialchars($toDate, ENT_QUOTES) ?>">
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card-body pt-3">
        <div class="table-responsive">
            <table class="table table-sm align-middle sales-report-table mb-0">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Particulars</th>
                        <th>Voucher Type</th>
                        <th>Voucher No.</th>
                        <th>GSTIN/UIN</th>
                        <th>Narration</th>
                        <th class="text-end">Gross Total</th>
                        <th class="text-end">COMMISSION INCOME- Hyderabad</th>
                        <th class="text-end">OUTPUT CGST HYD</th>
                        <th class="text-end">OUTPUT SGST HYD</th>
                        <th class="text-end">Round Off</th>
                        <th class="text-end">Commission - Nagpur</th>
                        <th class="text-end">OutPut CGST Nagpur</th>
                        <th class="text-end">Output SGST Nagpur</th>
                        <th class="text-end">Expenses Reimbursement - Hyd 18%</th>
                        <th class="text-end">Trading Sales @ 5%</th>
                        <th class="text-end">Trading Sales @ 12%</th>
                        <th class="text-end">Trading Sales @ 18%</th>
                        <th class="text-end">IGST Output MH</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($rows)): ?>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td><?= htmlspecialchars($row['date'] ?? '', ENT_QUOTES) ?></td>
                                <td class="fw-semibold"><?= htmlspecialchars($row['particulars'] ?? '', ENT_QUOTES) ?></td>
                                <td><?= htmlspecialchars($row['voucher_type'] ?? '', ENT_QUOTES) ?></td>
                                <td><?= htmlspecialchars($row['voucher_no'] ?? '', ENT_QUOTES) ?></td>
                                <td><?= htmlspecialchars($row['gstin'] ?? '', ENT_QUOTES) ?></td>
                                <td><?= htmlspecialchars($row['narration'] ?? '', ENT_QUOTES) ?></td>
                                <td class="text-end fw-semibold"><?= $fmt((float) ($row['gross_total'] ?? 0)) ?></td>
                                <td class="text-end"><?= $fmt((float) ($row['commission_income_hyd'] ?? 0)) ?></td>
                                <td class="text-end"><?= $fmt((float) ($row['output_cgst_hyd'] ?? 0)) ?></td>
                                <td class="text-end"><?= $fmt((float) ($row['output_sgst_hyd'] ?? 0)) ?></td>
                                <td class="text-end"><?= $fmtDrCr((float) (($row['round_off_nature'] ?? '') === 'Cr' ? ($row['round_off_value'] ?? 0) : -1 * ((float) ($row['round_off_value'] ?? 0)))) ?></td>
                                <td class="text-end"><?= $fmt((float) ($row['commission_nagpur'] ?? 0)) ?></td>
                                <td class="text-end"><?= $fmt((float) ($row['output_cgst_nagpur'] ?? 0)) ?></td>
                                <td class="text-end"><?= $fmt((float) ($row['output_sgst_nagpur'] ?? 0)) ?></td>
                                <td class="text-end"><?= $fmt((float) ($row['expense_reimbursement_hyd_18'] ?? 0)) ?></td>
                                <td class="text-end"><?= $fmt((float) ($row['trading_sales_5'] ?? 0)) ?></td>
                                <td class="text-end"><?= $fmt((float) ($row['trading_sales_12'] ?? 0)) ?></td>
                                <td class="text-end"><?= $fmt((float) ($row['trading_sales_18'] ?? 0)) ?></td>
                                <td class="text-end"><?= $fmt((float) ($row['igst_output_mh'] ?? 0)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="19" class="text-center text-muted py-5">No sales records found for selected dates.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<style>
.sales-report-table thead th {
    background: #f7f9fc;
    border-bottom: 1px solid #d9e3f3;
    font-size: 0.73rem;
    text-transform: uppercase;
    letter-spacing: .06em;
    white-space: nowrap;
}
.sales-report-table td,
.sales-report-table th {
    white-space: nowrap;
}
</style>
