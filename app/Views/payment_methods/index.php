<div class="row">
    <div class="col-12">
        <div class="card">
            <div class="card-header d-flex flex-wrap justify-content-between gap-3 align-items-center">
                <div>
                    <p class="text-muted text-uppercase fs-xs mb-1">Payment Methods</p>
                    <h4 class="card-title mb-0">Available Channels</h4>
                </div>
                <a href="?model=payment_mode_master" class="btn btn-outline-primary btn-sm">
                    Manage Payment Modes
                </a>
            </div>
            <div class="card-body">
                <?php if (empty($rows)): ?>
                    <div class="alert alert-warning mb-0">No payment methods configured yet.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>Name</th>
                                    <th>Channel Details</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($rows as $row): ?>
                                    <tr>
                                        <td class="fw-semibold"><?= htmlspecialchars($row['mode_name'], ENT_QUOTES) ?></td>
                                        <td>
                                            <span class="badge bg-info-subtle text-info me-2">
                                                <?= htmlspecialchars($row['mode_type_label'] ?? '—', ENT_QUOTES) ?>
                                            </span>
                                            <?php if (!empty($row['account_alias'])): ?>
                                                <span class="text-muted small">Alias: <?= htmlspecialchars($row['account_alias'], ENT_QUOTES) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ((int)($row['status'] ?? 0) === 1): ?>
                                                <span class="badge bg-success-subtle text-success">Active</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary-subtle text-secondary">Inactive</span>
                                            <?php endif; ?>
                                            <?php if ((int)($row['is_default'] ?? 0) === 1): ?>
                                                <span class="badge bg-primary-subtle text-primary ms-2">Default</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
