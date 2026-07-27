<?php
$title = $title ?? 'Party Ledger';
$partyModule = $partyModule ?? 'companies';
$parties = $parties ?? [];
$selectedPartyId = (int) ($selectedPartyId ?? 0);
$selectedParty = $selectedParty ?? null;
$fromDate = $fromDate ?? date('Y-m-d');
$toDate = $toDate ?? date('Y-m-d');
$openingBalance = (float) ($openingBalance ?? 0);
$entries = $entries ?? [];
$periodDebit = (float) ($periodDebit ?? 0);
$periodCredit = (float) ($periodCredit ?? 0);
$closingBalance = (float) ($closingBalance ?? 0);
$orgName = trim((string) ($orgName ?? 'Organisation'));

$formatIndian = function (float $value): string {
    $abs = abs(round($value, 2));
    $parts = explode('.', sprintf('%.2f', $abs));
    $int = $parts[0];
    $dec = $parts[1] ?? '00';
    if (strlen($int) > 3) {
        $last3 = substr($int, -3);
        $rest = substr($int, 0, -3);
        $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
        $int = $rest . ',' . $last3;
    }
    return $int . '.' . $dec;
};

$formatDate = function (string $date): string {
    if ($date === '') {
        return '';
    }
    $ts = strtotime($date);
    if ($ts === false) {
        return $date;
    }
    return date('d-M-y', $ts);
};

$partyLabel = $partyModule === 'vendors' ? 'Vendor' : 'Company';
$selectedName = trim((string) ($selectedParty['party_name'] ?? ''));
if ($selectedName === '') {
    $selectedName = trim((string) ($selectedParty['account_name'] ?? ''));
}

$runningDebit = max(0.0, $openingBalance);
$runningCredit = max(0.0, -1 * $openingBalance);
?>

<div class="card border-0 shadow-sm">
    <div class="card-body">
        <form method="get" class="row g-2 align-items-end mb-3 d-print-none">
            <input type="hidden" name="model" value="ledgers">
            <input type="hidden" name="action" value="<?= htmlspecialchars($partyModule === 'vendors' ? 'vendorLedgers' : 'companyLedgers', ENT_QUOTES) ?>">
            <div class="col-12 col-md-4">
                <label class="form-label mb-1"><?= htmlspecialchars($partyLabel, ENT_QUOTES) ?></label>
                <select class="form-select" name="party_id" required>
                    <option value="">Select <?= htmlspecialchars($partyLabel, ENT_QUOTES) ?></option>
                    <?php foreach ($parties as $party): ?>
                        <?php $pid = (int) ($party['party_id'] ?? 0); ?>
                        <option value="<?= $pid ?>" <?= $pid === $selectedPartyId ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string) ($party['party_name'] ?: $party['account_id']), ENT_QUOTES) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label mb-1">From</label>
                <input type="date" class="form-control" name="from_date" value="<?= htmlspecialchars($fromDate, ENT_QUOTES) ?>">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label mb-1">To</label>
                <input type="date" class="form-control" name="to_date" value="<?= htmlspecialchars($toDate, ENT_QUOTES) ?>">
            </div>
            <div class="col-12 col-md-2 d-grid">
                <button type="submit" class="btn btn-primary">Apply</button>
            </div>
        </form>

        <?php if ($selectedPartyId > 0 && $selectedParty): ?>
            <div class="hstack gap-2 justify-content-end d-print-none mb-3">
                <a href="javascript:window.print()" class="btn btn-success"><i class="ri-printer-line align-bottom me-1"></i> Print</a>
            </div>
            <div class="ledger-print-wrap">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <div>
                        <h4 class="mb-0 fw-bold"><?= htmlspecialchars($orgName, ENT_QUOTES) ?></h4>
                        <div class="fs-4 fw-semibold"><?= htmlspecialchars($selectedName, ENT_QUOTES) ?></div>
                        <div class="small">Ledger Account &nbsp;&nbsp;: <?= htmlspecialchars($formatDate($fromDate), ENT_QUOTES) ?> to <?= htmlspecialchars($formatDate($toDate), ENT_QUOTES) ?></div>
                    </div>
                    <div class="fw-semibold">Page 1</div>
                </div>

                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 party-ledger-table">
                        <thead>
                            <tr>
                                <th style="width:120px;">Date</th>
                                <th>Particulars</th>
                                <th style="width:130px;">Vch Type</th>
                                <th style="width:160px;">Vch No.</th>
                                <th class="text-end" style="width:160px;">Debit</th>
                                <th class="text-end" style="width:160px;">Credit</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td></td>
                                <td class="fw-semibold">Brought Forward</td>
                                <td></td>
                                <td></td>
                                <td class="text-end"><?= $runningDebit > 0 ? $formatIndian($runningDebit) : '' ?></td>
                                <td class="text-end"><?= $runningCredit > 0 ? $formatIndian($runningCredit) : '' ?></td>
                            </tr>
                            <?php foreach ($entries as $entry): ?>
                                <?php
                                    $debit = (float) ($entry['debit_amount'] ?? 0);
                                    $credit = (float) ($entry['credit_amount'] ?? 0);
                                    $runningDebit += $debit;
                                    $runningCredit += $credit;
                                ?>
                                <tr>
                                    <td><?= htmlspecialchars($formatDate((string) ($entry['voucher_date'] ?? '')), ENT_QUOTES) ?></td>
                                    <td class="fw-semibold"><?= htmlspecialchars((string) ($entry['particulars'] ?? ''), ENT_QUOTES) ?></td>
                                    <td><?= htmlspecialchars((string) ($entry['voucher_type'] ?? ''), ENT_QUOTES) ?></td>
                                    <td><?= htmlspecialchars((string) ($entry['voucher_number'] ?? ''), ENT_QUOTES) ?></td>
                                    <td class="text-end"><?= $debit > 0 ? $formatIndian($debit) : '' ?></td>
                                    <td class="text-end"><?= $credit > 0 ? $formatIndian($credit) : '' ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <tr class="total-line">
                                <td colspan="4"></td>
                                <td class="text-end fw-semibold"><?= $formatIndian($runningDebit) ?></td>
                                <td class="text-end fw-semibold"><?= $formatIndian($runningCredit) ?></td>
                            </tr>
                            <tr>
                                <td></td>
                                <td class="fw-semibold">By</td>
                                <td class="fw-semibold">Closing Balance</td>
                                <td></td>
                                <?php
                                    $delta = $runningDebit - $runningCredit;
                                    $closingDebit = $delta > 0 ? $delta : 0.0;
                                    $closingCredit = $delta < 0 ? abs($delta) : 0.0;
                                ?>
                                <td class="text-end"><?= $closingCredit > 0 ? $formatIndian($closingCredit) : '' ?></td>
                                <td class="text-end"><?= $closingDebit > 0 ? $formatIndian($closingDebit) : '' ?></td>
                            </tr>
                            <tr class="grand-total-line">
                                <td colspan="4"></td>
                                <td class="text-end fw-bold"><?= $formatIndian(max($runningDebit, $runningCredit)) ?></td>
                                <td class="text-end fw-bold"><?= $formatIndian(max($runningDebit, $runningCredit)) ?></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php elseif ($selectedPartyId > 0): ?>
            <div class="alert alert-warning mb-0">Selected <?= htmlspecialchars(strtolower($partyLabel), ENT_QUOTES) ?> ledger was not found.</div>
        <?php else: ?>
            <div class="alert alert-info mb-0">Select a <?= htmlspecialchars(strtolower($partyLabel), ENT_QUOTES) ?> and date range to view ledger report.</div>
        <?php endif; ?>
    </div>
</div>

<style>
.ledger-print-wrap {
    background: #f7f7f7;
    border: 1px solid #d8d8d8;
    padding: 1rem;
}
.party-ledger-table thead th {
    border-top: 2px solid #444;
    border-bottom: 2px solid #444;
    font-size: 1.15rem;
    font-weight: 700;
}
.party-ledger-table td,
.party-ledger-table th {
    border: none;
    font-size: 1.15rem;
    white-space: nowrap;
    padding-top: .6rem;
    padding-bottom: .6rem;
}
.party-ledger-table .total-line td {
    border-top: 2px solid #666;
    font-size: 1.2rem;
}
.party-ledger-table .grand-total-line td {
    border-top: 3px double #333;
    font-size: 1.25rem;
}

@media print {
    body {
        font-size: 13pt;
    }
    .card {
        border: none !important;
        box-shadow: none !important;
    }
    .ledger-print-wrap {
        background: #fff;
        border: none;
        padding: 0;
    }
    .ledger-print-wrap h4 {
        font-size: 20pt;
    }
    .ledger-print-wrap .fs-4 {
        font-size: 16pt !important;
    }
    .ledger-print-wrap .small {
        font-size: 12pt !important;
    }
    .party-ledger-table thead th {
        font-size: 13pt;
    }
    .party-ledger-table td,
    .party-ledger-table th {
        font-size: 13pt;
    }
    .party-ledger-table .total-line td {
        font-size: 13.5pt;
    }
    .party-ledger-table .grand-total-line td {
        font-size: 14pt;
    }
    .d-print-none {
        display: none !important;
    }
}
</style>
