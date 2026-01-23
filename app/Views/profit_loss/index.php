<div class="row">
    <div class="col-12">
        <div class="card">
            <div class="card-header border-0 pb-0 d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div>
                    <p class="text-muted text-uppercase fs-xs mb-1">Profit &amp; Loss</p>
                    <h4 class="card-title mb-0">Statement from <?= htmlspecialchars($fromDate, ENT_QUOTES) ?> to <?= htmlspecialchars($toDate, ENT_QUOTES) ?></h4>
                </div>
                <form class="d-flex flex-wrap gap-2" method="get">
                    <input type="hidden" name="model" value="profit-loss">
                    <div class="input-group">
                        <span class="input-group-text">From</span>
                        <input type="date" name="from_date" class="form-control" value="<?= htmlspecialchars($fromDate, ENT_QUOTES) ?>">
                    </div>
                    <div class="input-group">
                        <span class="input-group-text">To</span>
                        <input type="date" name="to_date" class="form-control" value="<?= htmlspecialchars($toDate, ENT_QUOTES) ?>">
                    </div>
                    <button type="submit" class="btn btn-primary">Apply</button>
                </form>
            </div>
            <div class="card-body">
                <div class="row g-4">
                    <?php foreach ($sections as $sectionName => $entries): ?>
                        <div class="col-md-6">
                            <div class="border rounded-3 h-100">
                                <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
                                    <h5 class="mb-0"><?= htmlspecialchars($sectionName, ENT_QUOTES) ?></h5>
                                    <span class="badge bg-light text-body"><?= number_format($totals[$sectionName] ?? 0, 2) ?></span>
                                </div>
                                <div class="p-3">
                                    <?php if (empty($entries)): ?>
                                        <p class="text-muted mb-0">No activity recorded.</p>
                                    <?php else: ?>
                                        <div class="table-responsive">
                                            <table class="table table-sm align-middle mb-0">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th>Account</th>
                                                        <th class="text-end">Amount</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($entries as $entry): ?>
                                                        <tr>
                                                            <td>
                                                                <div class="fw-semibold"><?= htmlspecialchars($entry['name'], ENT_QUOTES) ?></div>
                                                                <small class="text-muted"><?= htmlspecialchars($entry['code'], ENT_QUOTES) ?></small>
                                                            </td>
                                                            <td class="text-end"><?= number_format($entry['amount'], 2) ?></td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="mt-4 p-3 bg-light rounded-3 text-center">
                    <p class="text-muted mb-1">Net <?= $netProfit >= 0 ? 'Profit' : 'Loss' ?></p>
                    <h4 class="mb-0 <?= $netProfit >= 0 ? 'text-success' : 'text-danger' ?>">
                        <?= number_format($netProfit, 2) ?>
                    </h4>
                </div>
            </div>
        </div>
    </div>
</div>
