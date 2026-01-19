<div class="row g-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm">
            <div class="card-header d-flex justify-content-between align-items-center">
                <div>
                    <h5 class="mb-1">Accounting Hub</h5>
                    <p class="text-muted mb-0">Create vouchers and manage journal postings without Auto CRUD schemas.</p>
                </div>
                <a href="?model=accounting&action=listVouchers" class="btn btn-sm btn-outline-primary">API: List Vouchers</a>
            </div>
            <div class="card-body">
                <p class="text-muted">Use the JSON endpoints below to integrate receipts, payments, and expenses with the accounting engine:</p>
                <ul class="mb-0">
                    <li><code>?model=accounting&amp;action=voucherTypes</code> (GET) &mdash; fetch configured voucher types.</li>
                    <li><code>?model=accounting&amp;action=saveVoucherType</code> (POST JSON)</li>
                    <li><code>?model=accounting&amp;action=listVouchers</code> (GET with filters)</li>
                    <li><code>?model=accounting&amp;action=createVoucher</code> (POST JSON) &mdash; creates voucher + double-entry journal.</li>
                    <li><code>?model=accounting&amp;action=showVoucher&amp;id=&lt;id&gt;</code> (GET) &mdash; fetch header and lines.</li>
                </ul>
            </div>
        </div>
    </div>

    <div class="col-xl-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header">
                <h6 class="mb-0">Voucher Types</h6>
            </div>
            <div class="card-body">
                <?php if (empty($voucherTypes)) : ?>
                    <p class="text-muted mb-0">No voucher types yet. POST to <code>?model=accounting&amp;action=saveVoucherType</code> to seed them.</p>
                <?php else : ?>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Code</th>
                                    <th>Nature</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($voucherTypes as $type) : ?>
                                    <tr>
                                        <td><?= htmlspecialchars($type['name']) ?></td>
                                        <td><?= htmlspecialchars($type['code']) ?></td>
                                        <td><?= htmlspecialchars($type['nature']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-xl-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header">
                <h6 class="mb-0">Recent Vouchers</h6>
            </div>
            <div class="card-body">
                <?php if (empty($recentVouchers)) : ?>
                    <p class="text-muted mb-0">No vouchers yet.</p>
                <?php else : ?>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle">
                            <thead>
                                <tr>
                                    <th>No.</th>
                                    <th>Type</th>
                                    <th>Date</th>
                                    <th class="text-end">Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentVouchers as $voucher) : ?>
                                    <tr>
                                        <td><?= htmlspecialchars($voucher['voucher_no']) ?></td>
                                        <td><?= htmlspecialchars($voucher['voucher_type_code']) ?></td>
                                        <td><?= htmlspecialchars($voucher['voucher_date']) ?></td>
                                        <td class="text-end"><?= number_format((float)$voucher['total_amount'], 2) ?></td>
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
