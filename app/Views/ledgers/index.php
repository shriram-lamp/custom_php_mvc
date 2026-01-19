<?php
$formatMoney = function (float $value, bool $allowZero = false): string {
    if (!$allowZero && abs($value) < 0.005) {
        return '';
    }
    return number_format($value, 2);
};

$formatBalance = function (float $value): string {
    $nature = $value >= 0 ? 'Dr' : 'Cr';
    return number_format(abs($value), 2) . ' ' . $nature;
};

$ledgerData = $ledger ?? null;
$entries = $ledgerData['entries'] ?? [];
$runningBalance = $ledgerData['openingBalance'] ?? 0.0;
$periodDebit = $ledgerData['periodDebit'] ?? 0.0;
$periodCredit = $ledgerData['periodCredit'] ?? 0.0;
$closingBalance = $ledgerData['closingBalance'] ?? $runningBalance;
?>
<div class="row g-4">
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header border-0 pb-0">
                <div class="d-flex flex-wrap justify-content-between gap-2">
                    <div>
                        <p class="fs-xs text-uppercase text-muted mb-1">General Ledger</p>
                        <h4 class="card-title mb-0">Accounts</h4>
                    </div>
                    <form method="get" class="d-flex gap-2" role="search">
                        <input type="hidden" name="model" value="ledgers">
                        <?php if ($selectedAccountId > 0): ?>
                            <input type="hidden" name="account_id" value="<?= (int)$selectedAccountId ?>">
                            <input type="hidden" name="from_date" value="<?= htmlspecialchars($fromDate) ?>">
                            <input type="hidden" name="to_date" value="<?= htmlspecialchars($toDate) ?>">
                        <?php endif; ?>
                        <input type="search" class="form-control" name="search" placeholder="Search ledgers..." value="<?= htmlspecialchars($search) ?>">
                        <button class="btn btn-outline-secondary" type="submit">Filter</button>
                    </form>
                </div>
            </div>
            <div class="card-body p-0 mt-3">
                <?php if (!empty($accounts)): ?>
                    <div class="list-group list-group-flush">
                        <?php foreach ($accounts as $account): ?>
                            <?php
                                $isActive = ($account['id'] === $selectedAccountId);
                                $latestDate = $account['last_activity'] ? date('d M Y', strtotime($account['last_activity'])) : '—';
                                $linkParams = [
                                    'model' => 'ledgers',
                                    'account_id' => $account['id'],
                                    'from_date' => $fromDate,
                                    'to_date' => $toDate,
                                ];
                                if ($search !== '') {
                                    $linkParams['search'] = $search;
                                }
                                $viewLink = '?' . http_build_query($linkParams);
                            ?>
                            <div class="list-group-item ledger-account-item <?= $isActive ? 'active' : '' ?>">
                                <div class="d-flex flex-column flex-md-row justify-content-between gap-3">
                                    <div>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="badge bg-primary-subtle text-primary"><?= strtoupper(substr($account['account_type'], 0, 1)) ?></span>
                                            <h6 class="mb-0"><?= htmlspecialchars($account['name']) ?></h6>
                                        </div>
                                        <p class="text-muted mb-2 small">
                                            <?= htmlspecialchars($account['group_name'] ?: 'Ungrouped') ?> · Code <?= htmlspecialchars($account['code'] ?: '—') ?>
                                        </p>
                                        <div class="d-flex flex-wrap gap-3 text-muted small">
                                            <span>Closing <?= $formatBalance($account['closing_balance']) ?></span>
                                            <span><?= (int)$account['voucher_count'] ?> vouchers</span>
                                            <span>Last <?= $latestDate ?></span>
                                        </div>
                                    </div>
                                    <div class="text-md-end">
                                        <a href="<?= htmlspecialchars($viewLink) ?>" class="btn btn-outline-primary btn-sm">
                                            <?= $isActive ? 'Viewing' : 'View more' ?>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="text-center py-5">
                        <p class="text-muted mb-1">No accounts found.</p>
                        <p class="text-muted small">Try adjusting your search.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-7">
        <?php if (!empty($ledgerError)): ?>
            <div class="alert alert-warning"><?= htmlspecialchars($ledgerError) ?></div>
        <?php endif; ?>
        <?php if ($ledgerData): ?>
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header border-0 pb-0">
                    <div class="d-flex flex-wrap justify-content-between gap-2">
                        <div>
                            <p class="fs-xs text-uppercase text-muted mb-1">Ledger Report</p>
                            <h4 class="card-title mb-0"><?= htmlspecialchars($ledgerData['account']['name']) ?></h4>
                            <p class="text-muted small mb-0">
                                <?= htmlspecialchars($ledgerData['account']['group_name'] ?: 'Ungrouped') ?> · Code <?= htmlspecialchars($ledgerData['account']['code'] ?: '—') ?>
                            </p>
                        </div>
                        <div class="text-muted small">Tally-style view</div>
                    </div>
                </div>
                <div class="card-body">
                    <form method="get" class="row g-3 align-items-end">
                        <input type="hidden" name="model" value="ledgers">
                        <input type="hidden" name="account_id" value="<?= (int)$selectedAccountId ?>">
                        <?php if ($search !== ''): ?>
                            <input type="hidden" name="search" value="<?= htmlspecialchars($search) ?>">
                        <?php endif; ?>
                        <div class="col-6 col-md-4">
                            <label for="ledgerFrom" class="form-label">From</label>
                            <input type="date" class="form-control" id="ledgerFrom" name="from_date" value="<?= htmlspecialchars($fromDate) ?>">
                        </div>
                        <div class="col-6 col-md-4">
                            <label for="ledgerTo" class="form-label">To</label>
                            <input type="date" class="form-control" id="ledgerTo" name="to_date" value="<?= htmlspecialchars($toDate) ?>">
                        </div>
                        <div class="col-12 col-md-4 text-md-end">
                            <button type="submit" class="btn btn-primary px-4">Apply</button>
                            <a href="?model=ledgers&account_id=<?= (int)$selectedAccountId ?>" class="btn btn-link text-muted">Reset</a>
                        </div>
                    </form>

                    <div class="row g-3 mt-3">
                        <div class="col-sm-6 col-lg-3">
                            <div class="ledger-stat">
                                <small class="text-muted text-uppercase">Opening</small>
                                <p class="fs-5 mb-0"><?= $formatBalance($ledgerData['openingBalance']) ?></p>
                            </div>
                        </div>
                        <div class="col-sm-6 col-lg-3">
                            <div class="ledger-stat">
                                <small class="text-muted text-uppercase">Total Debit</small>
                                <p class="fs-5 mb-0 text-success"><?= $formatMoney($periodDebit, true) ?></p>
                            </div>
                        </div>
                        <div class="col-sm-6 col-lg-3">
                            <div class="ledger-stat">
                                <small class="text-muted text-uppercase">Total Credit</small>
                                <p class="fs-5 mb-0 text-danger"><?= $formatMoney($periodCredit, true) ?></p>
                            </div>
                        </div>
                        <div class="col-sm-6 col-lg-3">
                            <div class="ledger-stat">
                                <small class="text-muted text-uppercase">Closing</small>
                                <p class="fs-5 mb-0"><?= $formatBalance($closingBalance) ?></p>
                            </div>
                        </div>
                    </div>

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
                                    <td class="text-end fw-semibold text-primary"><?= $formatBalance($runningBalance) ?></td>
                                </tr>
                                <?php if (!empty($entries)): ?>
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
                                            <td class="text-end text-success"><?= $formatMoney($entry['debit_amount']) ?></td>
                                            <td class="text-end text-danger"><?= $formatMoney($entry['credit_amount']) ?></td>
                                            <td class="text-end fw-semibold"><?= $formatBalance($runningBalance) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="7" class="text-center text-muted py-5">No ledger entries for the selected period.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                            <tfoot>
                                <tr class="table-secondary">
                                    <th colspan="4">Closing Balance</th>
                                    <th class="text-end text-success"><?= $formatMoney($periodDebit, true) ?></th>
                                    <th class="text-end text-danger"><?= $formatMoney($periodCredit, true) ?></th>
                                    <th class="text-end fw-bold"><?= $formatBalance($closingBalance) ?></th>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body d-flex flex-column align-items-center justify-content-center text-center text-muted p-5">
                    <div class="avatar-lg mb-3">
                        <div class="avatar-title bg-light text-primary rounded-circle fs-2">
                            <i class="ph-notebook"></i>
                        </div>
                    </div>
                    <h5>Select an account</h5>
                    <p class="mb-0 small">Pick “View more” for any account on the left to open its Tally-style ledger report.</p>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<style>
.ledger-account-item {
    transition: background-color .2s ease, border-color .2s ease;
}
.ledger-account-item.active {
    background: #f3f6ff;
    border-left: 3px solid #5a66f1;
}
.ledger-account-item .badge {
    width: 32px;
    height: 32px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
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
.ledger-stat {
    padding: 0.85rem 1rem;
    border: 1px solid #e9edf5;
    border-radius: 0.75rem;
    background: #fff;
}
</style>
