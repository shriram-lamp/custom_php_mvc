<?php
$groups = $groups ?? [];
$ledgers = $ledgers ?? [];
$transactions = $transactions ?? [];
$selectedGroupId = (int) ($selectedGroupId ?? 0);
$selectedAccountId = (int) ($selectedAccountId ?? 0);
$selectedGroup = $selectedGroup ?? null;
$selectedLedger = $selectedLedger ?? null;
$search = $search ?? '';

$formatBalance = static function (float $value): string {
    $nature = $value >= 0 ? 'Dr' : 'Cr';
    return number_format(abs($value), 2) . ' ' . $nature;
};

$formatMoney = static function (float $value, bool $allowZero = false): string {
    if (!$allowZero && abs($value) < 0.005) {
        return '';
    }
    return number_format($value, 2);
};
?>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header border-0 pb-0">
                <div class="d-flex flex-wrap justify-content-between gap-2 align-items-start">
                    <div>
                        <p class="fs-xs text-uppercase text-muted mb-1">Accounting</p>
                        <h4 class="card-title mb-0">Account Groups</h4>
                    </div>
                    <form method="get" class="d-flex gap-2" role="search">
                        <input type="hidden" name="model" value="account_groups">
                        <input type="search" class="form-control" name="search" placeholder="Search groups..." value="<?= htmlspecialchars($search) ?>">
                        <button class="btn btn-outline-secondary" type="submit">Filter</button>
                    </form>
                </div>
            </div>
            <div class="card-body p-0 mt-3">
                <?php if (!empty($groups)): ?>
                    <div class="list-group list-group-flush">
                        <?php foreach ($groups as $group): ?>
                            <?php
                            $isActive = (int) ($group['id'] ?? 0) === $selectedGroupId;
                            $query = [
                                'model' => 'account_groups',
                                'group_id' => (int) ($group['id'] ?? 0),
                            ];
                            if ($search !== '') {
                                $query['search'] = $search;
                            }
                            $viewLink = '?' . http_build_query($query);
                            ?>
                            <div class="list-group-item account-groups-item <?= $isActive ? 'active' : '' ?>">
                                <div class="d-flex justify-content-between gap-3 align-items-start">
                                    <div>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="badge bg-primary-subtle text-primary"><?= htmlspecialchars(strtoupper(substr((string) ($group['code'] ?? 'G'), 0, 1))) ?></span>
                                            <h6 class="mb-0"><?= htmlspecialchars((string) ($group['name'] ?? '')) ?></h6>
                                        </div>
                                        <p class="text-muted mb-2 small">
                                            Code <?= htmlspecialchars((string) ($group['code'] ?: '—')) ?>
                                            <?php if (!empty($group['tally_group_name'])): ?>
                                                · Tally <?= htmlspecialchars((string) $group['tally_group_name']) ?>
                                            <?php endif; ?>
                                        </p>
                                        <div class="d-flex flex-wrap gap-3 text-muted small">
                                            <span><?= (int) ($group['ledger_count'] ?? 0) ?> ledgers</span>
                                            <span>Closing <?= $formatBalance((float) ($group['closing_balance'] ?? 0)) ?></span>
                                        </div>
                                    </div>
                                    <div class="text-end">
                                        <a href="<?= htmlspecialchars($viewLink) ?>" class="btn btn-outline-primary btn-sm">
                                            <?= $isActive ? 'Viewing' : 'View' ?>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="text-center py-5 text-muted">
                        <p class="mb-1">No account groups found.</p>
                        <p class="small mb-0">Try a different search or create account groups first.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header border-0 pb-0">
                <div>
                    <p class="fs-xs text-uppercase text-muted mb-1">Drilldown</p>
                    <h4 class="card-title mb-0">Ledgers</h4>
                    <p class="text-muted small mb-0">
                        <?php if ($selectedGroup): ?>
                            Group: <?= htmlspecialchars((string) ($selectedGroup['name'] ?? '')) ?>
                        <?php else: ?>
                            Select a group from the first column.
                        <?php endif; ?>
                    </p>
                </div>
            </div>
            <div class="card-body p-0 mt-3">
                <?php if ($selectedGroup && !empty($ledgers)): ?>
                    <div class="list-group list-group-flush">
                        <?php foreach ($ledgers as $ledger): ?>
                            <?php
                            $isActive = (int) ($ledger['id'] ?? 0) === $selectedAccountId;
                            $query = [
                                'model' => 'account_groups',
                                'group_id' => $selectedGroupId,
                                'account_id' => (int) ($ledger['id'] ?? 0),
                            ];
                            if ($search !== '') {
                                $query['search'] = $search;
                            }
                            $viewLink = '?' . http_build_query($query);
                            $latestDate = !empty($ledger['last_activity']) ? date('d M Y', strtotime((string) $ledger['last_activity'])) : '—';
                            ?>
                            <div class="list-group-item account-groups-item <?= $isActive ? 'active' : '' ?>">
                                <div class="d-flex justify-content-between gap-3 align-items-start">
                                    <div>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="badge bg-success-subtle text-success"><?= htmlspecialchars(strtoupper(substr((string) ($ledger['account_type'] ?? 'L'), 0, 1))) ?></span>
                                            <h6 class="mb-0"><?= htmlspecialchars((string) ($ledger['name'] ?? '')) ?></h6>
                                        </div>
                                        <p class="text-muted mb-2 small">Code <?= htmlspecialchars((string) ($ledger['code'] ?: '—')) ?></p>
                                        <div class="d-flex flex-wrap gap-3 text-muted small">
                                            <span>Closing <?= $formatBalance((float) ($ledger['closing_balance'] ?? 0)) ?></span>
                                            <span><?= (int) ($ledger['voucher_count'] ?? 0) ?> vouchers</span>
                                            <span>Last <?= $latestDate ?></span>
                                        </div>
                                    </div>
                                    <div class="text-end">
                                        <a href="<?= htmlspecialchars($viewLink) ?>" class="btn btn-outline-primary btn-sm">
                                            <?= $isActive ? 'Viewing' : 'View' ?>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php elseif ($selectedGroup): ?>
                    <div class="text-center py-5 text-muted">
                        <p class="mb-1">No ledgers found in this group.</p>
                        <p class="small mb-0">Create ledgers under this group to see them here.</p>
                    </div>
                <?php else: ?>
                    <div class="text-center py-5 text-muted">
                        <p class="mb-1">Select an account group.</p>
                        <p class="small mb-0">Its ledgers will appear in this column.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header border-0 pb-0">
                <div>
                    <p class="fs-xs text-uppercase text-muted mb-1">Ledger Activity</p>
                    <h4 class="card-title mb-0">Transactions</h4>
                    <p class="text-muted small mb-0">
                        <?php if ($selectedLedger): ?>
                            Ledger: <?= htmlspecialchars((string) ($selectedLedger['name'] ?? '')) ?>
                        <?php else: ?>
                            Select a ledger from the second column.
                        <?php endif; ?>
                    </p>
                </div>
            </div>
            <div class="card-body p-0 mt-3">
                <?php if ($selectedLedger && !empty($transactions)): ?>
                    <div class="table-responsive" style="max-height: 780px; overflow-y: auto;">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Date</th>
                                    <th>Particulars</th>
                                    <th>Voucher</th>
                                    <th class="text-end">Dr</th>
                                    <th class="text-end">Cr</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($transactions as $txn): ?>
                                    <tr>
                                        <td><?= !empty($txn['voucher_date']) ? htmlspecialchars(date('d M Y', strtotime((string) $txn['voucher_date']))) : '—' ?></td>
                                        <td>
                                            <div class="fw-semibold"><?= htmlspecialchars((string) ($txn['particulars'] ?? '')) ?></div>
                                            <?php if (!empty($txn['narration'])): ?>
                                                <div class="text-muted small"><?= htmlspecialchars((string) $txn['narration']) ?></div>
                                            <?php endif; ?>
                                            <?php if (!empty($txn['reference_link'])): ?>
                                                <div><a class="btn btn-link btn-sm p-0 text-wrap" href="<?= htmlspecialchars((string) $txn['reference_link']) ?>" target="_blank" rel="noopener">Open record</a></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div><?= htmlspecialchars((string) ($txn['voucher_type'] ?? '')) ?></div>
                                            <div class="text-muted small"><?= htmlspecialchars((string) ($txn['voucher_number'] ?? '')) ?></div>
                                        </td>
                                        <td class="text-end text-success"><?= $formatMoney((float) ($txn['debit_amount'] ?? 0)) ?></td>
                                        <td class="text-end text-danger"><?= $formatMoney((float) ($txn['credit_amount'] ?? 0)) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php elseif ($selectedLedger): ?>
                    <div class="text-center py-5 text-muted">
                        <p class="mb-1">No transactions found for this ledger.</p>
                        <p class="small mb-0">Post vouchers or entries to see them here.</p>
                    </div>
                <?php else: ?>
                    <div class="text-center py-5 text-muted">
                        <p class="mb-1">Select a ledger.</p>
                        <p class="small mb-0">Its transactions will appear in this column.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<style>
.account-groups-item {
    transition: background-color .2s ease, border-color .2s ease;
}

.account-groups-item.active {
    background: #f3f6ff;
    border-left: 3px solid #5a66f1;
}
</style>