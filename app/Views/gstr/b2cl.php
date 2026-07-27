<?php
$rows     = $rows     ?? [];
$summary  = $summary  ?? ['count' => 0, 'invoiceTotal' => 0.0, 'taxableTotal' => 0.0, 'cessTotal' => 0.0];
$fromDate = $fromDate ?? '';
$toDate   = $toDate   ?? '';

$fmt = static function (float $v, int $d = 2): string {
    return number_format($v, $d, '.', ',');
};
$fmtDate = static function (string $d): string {
    $ts = strtotime($d);
    return $ts ? date('d/m/Y', $ts) : $d;
};
?>

<div class="card border-0 shadow-sm">

    <?php /* ── Header & Filters ─────────────────────────────────────── */ ?>
    <div class="card-header border-0 pb-0">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
            <div>
                <p class="fs-xs text-uppercase text-muted mb-1">Reports / GST</p>
                <h4 class="card-title mb-0">GSTR-1 &mdash; B2CL (Table 5)</h4>
                <p class="text-muted small mb-0">Invoices to Unregistered Consumers (Value &gt; ₹2.5 Lakh)</p>
            </div>
            <form method="get" class="row g-2 align-items-end">
                <input type="hidden" name="model"  value="gstr">
                <input type="hidden" name="action" value="b2cl">
                <div class="col-auto">
                    <label class="form-label mb-1">From</label>
                    <input type="date" class="form-control form-control-sm" name="from_date"
                           value="<?= htmlspecialchars($fromDate, ENT_QUOTES) ?>">
                </div>
                <div class="col-auto">
                    <label class="form-label mb-1">To</label>
                    <input type="date" class="form-control form-control-sm" name="to_date"
                           value="<?= htmlspecialchars($toDate, ENT_QUOTES) ?>">
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                    <a href="?model=gstr&action=b2cl&from_date=<?= urlencode($fromDate) ?>&to_date=<?= urlencode($toDate) ?>&export=csv"
                       class="btn btn-outline-secondary btn-sm ms-1">Export CSV</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card-body pt-3">

        <?php /* ── Summary Box ────────────────────────────────────────── */ ?>
        <div class="table-responsive mb-4">
            <table class="table table-bordered table-sm gstr-summary-table mb-0"
                   style="min-width:800px; background:#1565C0; color:#fff; font-size:.82rem;">
                <thead>
                    <tr>
                        <th colspan="3" style="background:#1565C0;color:#fff;font-weight:600;font-size:.85rem;">
                            Summary For B2CL(5)
                        </th>
                        <th colspan="6" class="text-end" style="background:#1565C0;color:#fff;">
                            <a href="#" class="text-white text-decoration-underline small">HELP</a>
                        </th>
                    </tr>
                    <tr style="background:#1565C0;color:#fff;">
                        <th>No. of Invoices</th>
                        <th></th>
                        <th></th>
                        <th></th>
                        <th></th>
                        <th class="text-end">Taxable Value</th>
                        <th class="text-end">Cess Amount</th>
                        <th></th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr style="background:#FFF3E0;color:#333;">
                        <td class="fw-semibold"><?= $summary['count'] ?></td>
                        <td></td>
                        <td><?= $fmt((float)$summary['invoiceTotal']) ?></td>
                        <td></td>
                        <td></td>
                        <td class="text-end"><?= $fmt((float)$summary['taxableTotal']) ?></td>
                        <td class="text-end"><?= $fmt((float)$summary['cessTotal']) ?></td>
                        <td></td>
                        <td></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <?php /* ── Detail Table ──────────────────────────────────────── */ ?>
        <div class="table-responsive">
            <table class="table table-bordered table-sm align-middle gstr-detail-table mb-0"
                   style="font-size:.82rem; min-width:1000px;">
                <thead>
                    <tr style="background:#1565C0;color:#fff;text-align:center;">
                        <th rowspan="2" class="align-middle">Invoice<br>Number</th>
                        <th rowspan="2" class="align-middle">Invoice<br>date</th>
                        <th rowspan="2" class="align-middle">Invoice<br>Value</th>
                        <th rowspan="2" class="align-middle">Place Of<br>Supply</th>
                        <th colspan="2" class="text-center">Applicable % of</th>
                        <th rowspan="2" class="align-middle text-end">Taxable<br>Value</th>
                        <th rowspan="2" class="align-middle text-end">Cess<br>Amount</th>
                        <th rowspan="2" class="align-middle">E-Commerce<br>GSTIN</th>
                    </tr>
                    <tr style="background:#1565C0;color:#fff;">
                        <th class="text-center">Tax Rate</th>
                        <th class="text-center">Rate</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="9" class="text-center text-muted py-4">
                                No invoices found for the selected period.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($rows as $r): ?>
                            <?php
                            $rate = (float)($r['applicable_rate'] ?? 0);
                            $rateDisplay = $rate > 0 ? $fmt($rate, 2) . '%' : '';
                            ?>
                            <tr>
                                <td><?= htmlspecialchars($r['bill_no'] ?? '', ENT_QUOTES) ?></td>
                                <td class="text-nowrap"><?= htmlspecialchars($fmtDate((string)($r['bill_date'] ?? '')), ENT_QUOTES) ?></td>
                                <td class="text-end"><?= $fmt((float)($r['invoice_value'] ?? 0)) ?></td>
                                <td><?= htmlspecialchars($r['place_of_supply'] ?? '', ENT_QUOTES) ?></td>
                                <td class="text-center"><?= htmlspecialchars($rateDisplay, ENT_QUOTES) ?></td>
                                <td class="text-center"><?= htmlspecialchars($rateDisplay, ENT_QUOTES) ?></td>
                                <td class="text-end"><?= $fmt((float)($r['taxable_value'] ?? 0)) ?></td>
                                <td class="text-end"><?= $fmt((float)($r['cess_amount'] ?? 0)) ?></td>
                                <td></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php /* Totals row */ ?>
                        <tr class="fw-semibold" style="background:#FFF3E0;">
                            <td colspan="2">Total</td>
                            <td class="text-end"><?= $fmt((float)$summary['invoiceTotal']) ?></td>
                            <td></td>
                            <td></td>
                            <td></td>
                            <td class="text-end"><?= $fmt((float)$summary['taxableTotal']) ?></td>
                            <td class="text-end"><?= $fmt((float)$summary['cessTotal']) ?></td>
                            <td></td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

    </div><!-- /card-body -->
</div>

<style>
.gstr-summary-table th,
.gstr-summary-table td,
.gstr-detail-table  th,
.gstr-detail-table  td {
    border-color: #90CAF9 !important;
    vertical-align: middle;
}
.gstr-detail-table tbody tr:hover {
    background: #E3F2FD;
}
</style>
