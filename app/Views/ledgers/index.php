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
$status = trim((string)($status ?? ''));
$message = trim((string)($message ?? ''));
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
        <?php if ($status === 'success'): ?>
            <div class="alert alert-success"><?= htmlspecialchars($message !== '' ? $message : 'Opening balance updated.') ?></div>
        <?php elseif ($status === 'error'): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($message !== '' ? $message : 'Unable to update opening balance.') ?></div>
        <?php endif; ?>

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
                                <form method="post" action="?model=ledgers&amp;action=store" class="mt-2">
                                    <input type="hidden" name="account_id" value="<?= (int)$selectedAccountId ?>">
                                    <input type="hidden" name="from_date" value="<?= htmlspecialchars($fromDate) ?>">
                                    <input type="hidden" name="to_date" value="<?= htmlspecialchars($toDate) ?>">
                                    <?php if ($search !== ''): ?>
                                        <input type="hidden" name="search" value="<?= htmlspecialchars($search) ?>">
                                    <?php endif; ?>
                                    <div class="input-group input-group-sm">
                                        <input
                                            type="number"
                                            step="0.01"
                                            class="form-control"
                                            name="opening_balance"
                                            value="<?= htmlspecialchars(number_format((float)($ledgerData['account']['opening_balance'] ?? 0), 2, '.', '')) ?>"
                                            aria-label="Opening Balance">
                                        <button type="submit" class="btn btn-outline-primary">Update</button>
                                    </div>
                                </form>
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
                                    <th style="width: 140px;">Entry</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr class="table-light">
                                    <td colspan="7"><strong>Opening Balance</strong></td>
                                    <td class="text-end fw-semibold text-primary"><?= $formatBalance($runningBalance) ?></td>
                                </tr>
                                <?php if (!empty($entries)): ?>
                                    <?php foreach ($entries as $entry): ?>
                                        <?php $runningBalance += ($entry['debit_amount'] - $entry['credit_amount']); ?>
                                        <?php
                                            $entryPayload = [
                                                'voucherNumber' => $entry['voucher_number'],
                                                'voucherType' => $entry['voucher_type'],
                                                'voucherDate' => $entry['voucher_date'],
                                                'particulars' => $entry['particulars'],
                                                'narration' => $entry['narration'],
                                                'debit' => $entry['debit_amount'],
                                                'credit' => $entry['credit_amount'],
                                                'referenceLink' => $entry['reference_link'],
                                                'journalId' => $entry['journal_id'] ?? null,
                                                'lineNo' => $entry['line_no'] ?? null,
                                                'counterpartLines' => $entry['counterpart_lines'] ?? [],
                                            ];
                                            $entryJson = htmlspecialchars(json_encode($entryPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES);
                                        ?>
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
                                            <td>
                                                <div class="d-flex flex-column gap-1">
                                                    <button type="button" class="btn btn-outline-secondary btn-sm" data-ledger-entry="<?= $entryJson ?>">View Entry</button>
                                                    <?php if (!empty($entry['reference_link'])): ?>
                                                        <a class="btn btn-link btn-sm p-0 text-wrap" href="<?= htmlspecialchars($entry['reference_link']) ?>" target="_blank" rel="noopener">Go to record</a>
                                                    <?php else: ?>
                                                        <span class="text-muted small">No linked record</span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="8" class="text-center text-muted py-5">No ledger entries for the selected period.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                            <tfoot>
                                <tr class="table-secondary">
                                    <th colspan="5">Closing Balance</th>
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

<div class="modal fade" id="ledgerEntryModal" tabindex="-1" aria-hidden="true" aria-labelledby="ledgerEntryModalLabel">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="ledgerEntryModalLabel">Ledger Entry</h5>
                    <p class="text-muted mb-0 small">Voucher <span data-ledger-number>—</span> · <span data-ledger-type>—</span></p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-sm-4">
                        <small class="text-muted text-uppercase">Date</small>
                        <div class="fw-semibold" data-ledger-date>—</div>
                    </div>
                    <div class="col-sm-4">
                        <small class="text-muted text-uppercase">Debit</small>
                        <div class="text-success fw-semibold" data-ledger-debit>—</div>
                    </div>
                    <div class="col-sm-4">
                        <small class="text-muted text-uppercase">Credit</small>
                        <div class="text-danger fw-semibold" data-ledger-credit>—</div>
                    </div>
                </div>
                <div class="mb-3">
                    <small class="text-muted text-uppercase">Particulars</small>
                    <p class="mb-1 fw-semibold" data-ledger-particulars>—</p>
                    <p class="text-muted mb-0" data-ledger-narration>—</p>
                </div>
                <div>
                    <small class="text-muted text-uppercase">Other Accounts In This Voucher</small>
                    <div class="table-responsive mt-1">
                        <table class="table table-sm mb-0">
                            <thead>
                                <tr>
                                    <th>Account</th>
                                    <th class="text-end">Debit</th>
                                    <th class="text-end">Credit</th>
                                </tr>
                            </thead>
                            <tbody data-ledger-lines-body></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer justify-content-between">
                <div class="text-muted small" data-ledger-link-placeholder>No linked record available.</div>
                <div data-ledger-link-wrapper class="d-flex gap-2">
                    <a href="#" class="btn btn-primary" target="_blank" rel="noopener" data-ledger-link>Open linked record</a>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var modalEl = document.getElementById('ledgerEntryModal');
    if (!modalEl) {
        return;
    }
    var modalInstance = null;
    function getModalInstance() {
        if (modalInstance) {
            return modalInstance;
        }
        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            modalInstance = new bootstrap.Modal(modalEl);
        }
        return modalInstance;
    }
    var fields = {
        number: modalEl.querySelector('[data-ledger-number]'),
        type: modalEl.querySelector('[data-ledger-type]'),
        date: modalEl.querySelector('[data-ledger-date]'),
        particulars: modalEl.querySelector('[data-ledger-particulars]'),
        narration: modalEl.querySelector('[data-ledger-narration]'),
        debit: modalEl.querySelector('[data-ledger-debit]'),
        credit: modalEl.querySelector('[data-ledger-credit]'),
        linesBody: modalEl.querySelector('[data-ledger-lines-body]'),
        linkWrapper: modalEl.querySelector('[data-ledger-link-wrapper]'),
        link: modalEl.querySelector('[data-ledger-link]'),
        linkPlaceholder: modalEl.querySelector('[data-ledger-link-placeholder]')
    };

    function formatMoney(value) {
        var num = Number(value);
        return (isFinite(num) ? num : 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function renderCounterpartLines(lines) {
        if (!fields.linesBody) {
            return;
        }
        fields.linesBody.innerHTML = '';
        if (!Array.isArray(lines) || lines.length === 0) {
            var emptyRow = document.createElement('tr');
            emptyRow.innerHTML = '<td colspan="3" class="text-muted small">No other accounts on this voucher.</td>';
            fields.linesBody.appendChild(emptyRow);
            return;
        }
        lines.forEach(function (line) {
            var row = document.createElement('tr');
            var nameCell = document.createElement('td');
            nameCell.textContent = line.account_name || 'Adjustment';
            var debitCell = document.createElement('td');
            debitCell.className = 'text-end text-success';
            debitCell.textContent = (Number(line.debit_amount) > 0) ? formatMoney(line.debit_amount) : '';
            var creditCell = document.createElement('td');
            creditCell.className = 'text-end text-danger';
            creditCell.textContent = (Number(line.credit_amount) > 0) ? formatMoney(line.credit_amount) : '';
            row.appendChild(nameCell);
            row.appendChild(debitCell);
            row.appendChild(creditCell);
            fields.linesBody.appendChild(row);
        });
    }

    document.addEventListener('click', function (event) {
        var trigger = event.target.closest('[data-ledger-entry]');
        if (!trigger) {
            return;
        }
        event.preventDefault();
        var payloadRaw = trigger.getAttribute('data-ledger-entry');
        if (!payloadRaw) {
            return;
        }
        try {
            var data = JSON.parse(payloadRaw);
        } catch (err) {
            console.error('Unable to parse ledger entry payload', err);
            return;
        }
        fields.number.textContent = data.voucherNumber || '—';
        fields.type.textContent = data.voucherType || '—';
        fields.date.textContent = data.voucherDate ? new Date(data.voucherDate).toLocaleDateString() : '—';
        fields.particulars.textContent = data.particulars || '—';
        fields.narration.textContent = data.narration || '—';
        fields.debit.textContent = formatMoney(data.debit ?? 0);
        fields.credit.textContent = formatMoney(data.credit ?? 0);
        renderCounterpartLines(data.counterpartLines);

        if (data.referenceLink) {
            fields.link.href = data.referenceLink;
            fields.linkWrapper.classList.remove('d-none');
            fields.linkPlaceholder.textContent = 'Linked record available.';
        } else {
            fields.linkWrapper.classList.add('d-none');
            fields.linkPlaceholder.textContent = 'No linked record available.';
        }

        var instance = getModalInstance();
        if (instance && typeof instance.show === 'function') {
            instance.show();
        }
    });
})();
</script>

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
