<?php
$status = $status ?? '';
$message = $message ?? '';
$activeTab = $activeTab ?? 'journal';
$tabConfigs = $tabConfigs ?? [];
$tabRows = $tabRows ?? [];
$accounts = $accounts ?? [];
$cashAccount = $cashAccount ?? null;
$cashBalance = $cashBalance ?? null;
$paymentModeAccounts = $paymentModeAccounts ?? [];
$bankModeAccounts = $bankModeAccounts ?? [];
$bankBalances = $bankBalances ?? [];
$mappedTypeByTab = $mappedTypeByTab ?? [];

$formatBalanceBadge = static function (float $value): string {
    $nature = $value >= 0 ? 'Dr' : 'Cr';
    return number_format(abs($value), 2) . ' ' . $nature;
};

$badgeStyles = [
    ['bg' => 'bg-primary-subtle', 'text' => 'text-primary'],
    ['bg' => 'bg-secondary-subtle', 'text' => 'text-secondary'],
    ['bg' => 'bg-success-subtle', 'text' => 'text-success'],
    ['bg' => 'bg-info-subtle', 'text' => 'text-info'],
    ['bg' => 'bg-warning-subtle', 'text' => 'text-warning'],
    ['bg' => 'bg-danger-subtle', 'text' => 'text-danger'],
    ['bg' => 'bg-dark-subtle', 'text' => 'text-dark'],
    ['bg' => 'bg-light-subtle', 'text' => 'text-body'],
];
?>

<div class="row g-3">
    <div class="col-12">
        <div class="card border-0 shadow-sm">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h5 class="mb-1">Entries</h5>
                    <p class="text-muted mb-0">Tally-style voucher posting with instant Dr/Cr balancing.</p>
                </div>
            </div>
            <div class="card-body">
                <?php if ($status === 'success') : ?>
                    <div class="alert alert-success mb-3"><?= htmlspecialchars($message !== '' ? $message : 'Entry saved.') ?></div>
                <?php elseif ($status === 'error') : ?>
                    <div class="alert alert-danger mb-3"><?= htmlspecialchars($message !== '' ? $message : 'Unable to save entry.') ?></div>
                <?php endif; ?>

                <div class="d-flex flex-wrap gap-2 mb-3">
                    <?php if ($cashAccount && $cashBalance !== null) : ?>
                        <span class="badge badge-border bg-primary-subtle text-primary">
                            Cash: <?= htmlspecialchars(($cashAccount['name'] ?? 'CASH') . ' (' . ($cashAccount['code'] ?? '-') . ')') ?>
                            = <?= htmlspecialchars($formatBalanceBadge((float) $cashBalance)) ?>
                        </span>
                    <?php endif; ?>

                    <?php foreach ($bankBalances as $index => $bank) : ?>
                        <?php $style = $badgeStyles[($index + 1) % count($badgeStyles)]; ?>
                        <span class="badge badge-border <?= htmlspecialchars($style['bg']) ?> <?= htmlspecialchars($style['text']) ?>">
                            Bank: <?= htmlspecialchars(($bank['name'] ?? 'Bank') . ' (' . ($bank['code'] ?? '-') . ')') ?>
                            = <?= htmlspecialchars($formatBalanceBadge((float) ($bank['balance'] ?? 0))) ?>
                        </span>
                    <?php endforeach; ?>

                    <?php if ((!$cashAccount || $cashBalance === null) && empty($bankBalances)) : ?>
                        <span class="badge badge-border bg-light-subtle text-body">No cash/bank balances found.</span>
                    <?php endif; ?>
                </div>

                <ul class="nav nav-tabs" id="entriesTab" role="tablist">
                    <?php $first = true; foreach ($tabConfigs as $key => $tab) : ?>
                        <?php $isActive = $activeTab === $key || ($first && !isset($tabConfigs[$activeTab])); ?>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link <?= $isActive ? 'active' : '' ?>" id="tab-<?= htmlspecialchars($key) ?>" data-bs-toggle="tab" data-bs-target="#pane-<?= htmlspecialchars($key) ?>" type="button" role="tab" aria-controls="pane-<?= htmlspecialchars($key) ?>" aria-selected="<?= $isActive ? 'true' : 'false' ?>">
                                <?= htmlspecialchars($tab['label'] ?? ucfirst($key)) ?>
                            </button>
                        </li>
                    <?php $first = false; endforeach; ?>
                </ul>

                <div class="tab-content pt-3">
                    <?php $firstPane = true; foreach ($tabConfigs as $key => $tab) : ?>
                        <?php
                        $isActive = $activeTab === $key || ($firstPane && !isset($tabConfigs[$activeTab]));
                        $rows = $tabRows[$key] ?? [];
                        $voucherType = $mappedTypeByTab[$key] ?? null;
                        $voucherTypeId = is_array($voucherType) ? (int) ($voucherType['id'] ?? 0) : 0;
                        $voucherTypeName = is_array($voucherType) ? (string) ($voucherType['name'] ?? '') : '';
                        $journalMode = !empty($tab['journal_mode']);
                        ?>
                        <div class="tab-pane fade <?= $isActive ? 'show active' : '' ?>" id="pane-<?= htmlspecialchars($key) ?>" role="tabpanel" aria-labelledby="tab-<?= htmlspecialchars($key) ?>">
                            <div class="row g-3">
                                <div class="col-lg-7">
                                    <div class="card border h-100">
                                        <div class="card-header d-flex justify-content-between align-items-center">
                                            <h6 class="mb-0"><?= htmlspecialchars(($tab['label'] ?? ucfirst($key)) . ' Listing') ?></h6>
                                            <span class="badge bg-light text-dark"><?= count($rows) ?> records</span>
                                        </div>
                                        <div class="card-body p-0">
                                            <div class="table-responsive" style="max-height: 420px; overflow-y: auto;">
                                                <table class="table table-sm align-middle mb-0">
                                                    <thead class="table-light">
                                                        <tr>
                                                            <th>No.</th>
                                                            <th>Date</th>
                                                            <th>Type</th>
                                                            <th class="text-end">Amount</th>
                                                            <th class="text-end">Actions</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        <?php if (empty($rows)) : ?>
                                                            <tr>
                                                                <td colspan="5" class="text-center text-muted py-4">No entries posted yet.</td>
                                                            </tr>
                                                        <?php else : ?>
                                                            <?php foreach ($rows as $row) : ?>
                                                                <?php $isUnlinked = ($row['module'] ?? '') === 'entries'; ?>
                                                                <tr>
                                                                    <td><?= htmlspecialchars((string) ($row['voucher_no'] ?? '-')) ?></td>
                                                                    <td><?= htmlspecialchars((string) ($row['voucher_date'] ?? '-')) ?></td>
                                                                    <td><?= htmlspecialchars((string) ($row['voucher_type_code'] ?? '-')) ?></td>
                                                                    <td class="text-end"><?= number_format((float) ($row['total_amount'] ?? 0), 2) ?></td>
                                                                    <td class="text-end">
                                                                        <?php if ($isUnlinked) : ?>
                                                                            <a class="btn btn-outline-secondary btn-sm" href="?model=entries&amp;action=edit&amp;id=<?= (int) ($row['id'] ?? 0) ?>"><i class="ph-pencil"></i></a>
                                                                            <a class="btn btn-outline-danger btn-sm" href="?model=entries&amp;action=delete&amp;id=<?= (int) ($row['id'] ?? 0) ?>" onclick="return confirm('Delete this entry?');"><i class="ph-trash"></i></a>
                                                                        <?php else : ?>
                                                                            <span class="text-muted small" title="Linked to <?= htmlspecialchars((string) ($row['module'] ?? '')) ?> — edit/delete from there">&mdash;</span>
                                                                        <?php endif; ?>
                                                                    </td>
                                                                </tr>
                                                            <?php endforeach; ?>
                                                        <?php endif; ?>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-lg-5">
                                    <div class="card border h-100">
                                        <div class="card-header">
                                            <h6 class="mb-0"><?= htmlspecialchars(($tab['label'] ?? ucfirst($key)) . ' Entry Form') ?></h6>
                                            <small class="text-muted">Designed for fast keyboard-style posting with clear Dr/Cr lanes.</small>
                                        </div>
                                        <div class="card-body">
                                            <?php if ($voucherTypeId <= 0) : ?>
                                                <div class="alert alert-warning mb-0">No matching voucher type is configured for <?= htmlspecialchars($tab['label'] ?? ucfirst($key)) ?>. Create voucher type first, then post entries.</div>
                                            <?php else : ?>
                                                <form method="post" action="?model=entries&action=store" class="row g-2">
                                                    <input type="hidden" name="voucher_kind" value="<?= htmlspecialchars($key) ?>">
                                                    <input type="hidden" name="voucher_type_id" value="<?= $voucherTypeId ?>">

                                                    <div class="col-12">
                                                        <label class="form-label">Voucher Type</label>
                                                        <input type="text" class="form-control" value="<?= htmlspecialchars($voucherTypeName) ?>" readonly>
                                                    </div>

                                                    <div class="col-md-6">
                                                        <label class="form-label">Date</label>
                                                        <input type="date" name="voucher_date" class="form-control" value="<?= htmlspecialchars(date('Y-m-d')) ?>" required>
                                                    </div>
                                                    <div class="col-md-6">
                                                        <label class="form-label">Reference No</label>
                                                        <input type="text" name="reference_no" class="form-control" placeholder="Ref no">
                                                    </div>

                                                    <div class="col-12">
                                                        <label class="form-label">Amount</label>
                                                        <input type="number" name="amount" class="form-control" step="0.01" min="0.01" placeholder="0.00" required>
                                                    </div>

                                                    <?php if ($journalMode) : ?>
                                                        <div class="col-12">
                                                            <label class="form-label">Dr Account (To)</label>
                                                            <select name="debit_account_id" class="form-select" required>
                                                                <option value="">Select account</option>
                                                                <?php foreach ($accounts as $acc) : ?>
                                                                    <option value="<?= (int) $acc['id'] ?>"><?= htmlspecialchars(($acc['name'] ?? '') . ' [' . ($acc['code'] ?? '') . ']') ?></option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </div>
                                                        <div class="col-12">
                                                            <label class="form-label">Cr Account (By)</label>
                                                            <select name="credit_account_id" class="form-select" required>
                                                                <option value="">Select account</option>
                                                                <?php foreach ($accounts as $acc) : ?>
                                                                    <option value="<?= (int) $acc['id'] ?>"><?= htmlspecialchars(($acc['name'] ?? '') . ' [' . ($acc['code'] ?? '') . ']') ?></option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </div>
                                                    <?php elseif ($key === 'payment') : ?>
                                                        <div class="col-12">
                                                            <label class="form-label"><?= htmlspecialchars($tab['primary_label'] ?? 'Dr Account') ?></label>
                                                            <select name="primary_account_id" class="form-select" required>
                                                                <option value="">Select account</option>
                                                                <?php foreach ($accounts as $acc) : ?>
                                                                    <option value="<?= (int) $acc['id'] ?>"><?= htmlspecialchars(($acc['name'] ?? '') . ' [' . ($acc['code'] ?? '') . ']') ?></option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </div>
                                                        <div class="col-12">
                                                            <label class="form-label"><?= htmlspecialchars($tab['counter_label'] ?? 'Cr Account') ?></label>
                                                            <select name="counter_account_id" class="form-select" required>
                                                                <option value="">Select Cash/Bank ledger</option>
                                                                <?php foreach ($paymentModeAccounts as $acc) : ?>
                                                                    <option value="<?= (int) $acc['id'] ?>"><?= htmlspecialchars(($acc['name'] ?? '') . ' [' . ($acc['code'] ?? '') . ']') ?></option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </div>
                                                    <?php elseif ($key === 'receipt') : ?>
                                                        <div class="col-12">
                                                            <label class="form-label"><?= htmlspecialchars($tab['primary_label'] ?? 'Dr Account') ?></label>
                                                            <select name="primary_account_id" class="form-select" required>
                                                                <option value="">Select Cash/Bank ledger</option>
                                                                <?php foreach ($paymentModeAccounts as $acc) : ?>
                                                                    <option value="<?= (int) $acc['id'] ?>"><?= htmlspecialchars(($acc['name'] ?? '') . ' [' . ($acc['code'] ?? '') . ']') ?></option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </div>
                                                        <div class="col-12">
                                                            <label class="form-label"><?= htmlspecialchars($tab['counter_label'] ?? 'Cr Account') ?></label>
                                                            <select name="counter_account_id" class="form-select" required>
                                                                <option value="">Select account</option>
                                                                <?php foreach ($accounts as $acc) : ?>
                                                                    <option value="<?= (int) $acc['id'] ?>"><?= htmlspecialchars(($acc['name'] ?? '') . ' [' . ($acc['code'] ?? '') . ']') ?></option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </div>
                                                    <?php elseif ($key === 'deposit') : ?>
                                                        <?php if (!$cashAccount) : ?>
                                                            <div class="col-12">
                                                                <div class="alert alert-warning mb-0">Cash ledger not found. Create a CASH account to use Deposit entries.</div>
                                                            </div>
                                                        <?php else : ?>
                                                            <div class="col-12">
                                                                <label class="form-label">Dr Account (Bank)</label>
                                                                <select name="primary_account_id" class="form-select" required>
                                                                    <option value="">Select bank account</option>
                                                                    <?php foreach ($bankModeAccounts as $acc) : ?>
                                                                        <option value="<?= (int) $acc['id'] ?>"><?= htmlspecialchars(($acc['name'] ?? '') . ' [' . ($acc['code'] ?? '') . ']') ?></option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                            </div>
                                                            <div class="col-12">
                                                                <label class="form-label">Cr Account (Cash)</label>
                                                                <input type="text" class="form-control" value="<?= htmlspecialchars(($cashAccount['name'] ?? '') . ' [' . ($cashAccount['code'] ?? '') . ']') ?>" readonly>
                                                            </div>
                                                        <?php endif; ?>
                                                    <?php elseif ($key === 'withdrawal') : ?>
                                                        <?php if (!$cashAccount) : ?>
                                                            <div class="col-12">
                                                                <div class="alert alert-warning mb-0">Cash ledger not found. Create a CASH account to use Withdrawal entries.</div>
                                                            </div>
                                                        <?php else : ?>
                                                            <div class="col-12">
                                                                <label class="form-label">Dr Account (Cash)</label>
                                                                <input type="text" class="form-control" value="<?= htmlspecialchars(($cashAccount['name'] ?? '') . ' [' . ($cashAccount['code'] ?? '') . ']') ?>" readonly>
                                                            </div>
                                                            <div class="col-12">
                                                                <label class="form-label">Cr Account (Bank)</label>
                                                                <select name="counter_account_id" class="form-select" required>
                                                                    <option value="">Select bank account</option>
                                                                    <?php foreach ($bankModeAccounts as $acc) : ?>
                                                                        <option value="<?= (int) $acc['id'] ?>"><?= htmlspecialchars(($acc['name'] ?? '') . ' [' . ($acc['code'] ?? '') . ']') ?></option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                            </div>
                                                        <?php endif; ?>
                                                    <?php else : ?>
                                                        <div class="col-12">
                                                            <label class="form-label"><?= htmlspecialchars($tab['primary_label'] ?? 'Dr Account') ?></label>
                                                            <select name="primary_account_id" class="form-select" required>
                                                                <option value="">Select account</option>
                                                                <?php foreach ($accounts as $acc) : ?>
                                                                    <option value="<?= (int) $acc['id'] ?>"><?= htmlspecialchars(($acc['name'] ?? '') . ' [' . ($acc['code'] ?? '') . ']') ?></option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </div>
                                                        <div class="col-12">
                                                            <label class="form-label"><?= htmlspecialchars($tab['counter_label'] ?? 'Cr Account') ?></label>
                                                            <select name="counter_account_id" class="form-select" required>
                                                                <option value="">Select account</option>
                                                                <?php foreach ($accounts as $acc) : ?>
                                                                    <option value="<?= (int) $acc['id'] ?>"><?= htmlspecialchars(($acc['name'] ?? '') . ' [' . ($acc['code'] ?? '') . ']') ?></option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </div>
                                                    <?php endif; ?>

                                                    <div class="col-12">
                                                        <label class="form-label">Narration</label>
                                                        <textarea name="narration" class="form-control" rows="2" placeholder="Narration (optional)"></textarea>
                                                    </div>

                                                    <div class="col-12 d-grid mt-2">
                                                        <button type="submit" class="btn btn-primary">Post <?= htmlspecialchars($tab['label'] ?? ucfirst($key)) ?> Entry</button>
                                                    </div>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php $firstPane = false; endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>
