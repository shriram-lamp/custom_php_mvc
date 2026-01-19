<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$config = include __DIR__ . '/../../config/config.php';
$baseUrl = $config['app']['base_url'] ?? '/';
$normalizedBase = '/' . trim($baseUrl, '/');
if ($normalizedBase === '//') {
    $normalizedBase = '/';
}
$publicRoot = rtrim($normalizedBase, '/');
if ($publicRoot === '') {
    $publicRoot = '/';
}
$rootGuess = $publicRoot === '/' ? '/' : dirname($publicRoot);
$appRoot = rtrim($rootGuess, '/') . '/';
if ($appRoot === '//') {
    $appRoot = '/';
}
$templateAssets = $appRoot . 'admin-ui-template/assets/';
$userName = $_SESSION['user']['username'] ?? 'User';
?>
<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                <div>
                    <h4 class="mb-sm-0">Logistics Control Center</h4>
                    <p class="text-muted mb-0">Welcome back, <?= htmlspecialchars($userName, ENT_QUOTES) ?>.</p>
                </div>
                <div class="page-title-right">
                    <ol class="breadcrumb m-0">
                        <li class="breadcrumb-item"><a href="javascript:void(0);">Dashboards</a></li>
                        <li class="breadcrumb-item active">Finance</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-xxl-9">
            <div class="d-flex flex-column gap-4">
                <div class="card shadow-sm">
                    <div class="card-body d-flex flex-wrap gap-3 align-items-center justify-content-between">
                        <div>
                            <p class="text-uppercase text-muted fs-xs mb-1">Tirupati Logistics</p>
                            <h4 class="mb-2">Control Center Snapshot</h4>
                            <p class="text-muted mb-0">Companies, dashboards, payables, and cash health at a glance.</p>
                        </div>
                        <div class="text-end">
                            <span class="badge bg-dark-subtle text-dark mb-2">Static mock</span>
                            <p class="text-muted mb-0">Updated 29 Dec 2025</p>
                        </div>
                    </div>
                </div>

                <div class="row g-4">
                    <div class="col-xxl-3 col-md-6">
                        <div class="card shadow-sm h-100">
                            <div class="card-body d-flex align-items-center">
                                <div class="flex-grow-1">
                                    <p class="text-muted mb-1">Active Companies</p>
                                    <h3 class="mb-0"><span class="counter-value" data-target="18">0</span></h3>
                                    <small class="text-success">+2 added this month</small>
                                </div>
                                <div class="avatar-sm flex-shrink-0">
                                    <div class="avatar-title bg-primary-subtle text-primary rounded fs-3xl">
                                        <i class="ph-buildings"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-xxl-3 col-md-6">
                        <div class="card shadow-sm h-100">
                            <div class="card-body d-flex align-items-center">
                                <div class="flex-grow-1">
                                    <p class="text-muted mb-1">Open Bills</p>
                                    <h3 class="mb-0">₹<span class="counter-value" data-target="92.4">0</span>M</h3>
                                    <small class="text-danger">42 invoices due &lt; 15 days</small>
                                </div>
                                <div class="avatar-sm flex-shrink-0">
                                    <div class="avatar-title bg-warning-subtle text-warning rounded fs-3xl">
                                        <i class="ph-file-text"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-xxl-3 col-md-6">
                        <div class="card shadow-sm h-100">
                            <div class="card-body d-flex align-items-center">
                                <div class="flex-grow-1">
                                    <p class="text-muted mb-1">Payments Cleared (QTD)</p>
                                    <h3 class="mb-0">₹<span class="counter-value" data-target="58.7">0</span>M</h3>
                                    <small class="text-muted">Avg. 4.5 days to clear</small>
                                </div>
                                <div class="avatar-sm flex-shrink-0">
                                    <div class="avatar-title bg-success-subtle text-success rounded fs-3xl">
                                        <i class="ph-bank"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-xxl-3 col-md-6">
                        <div class="card shadow-sm h-100">
                            <div class="card-body d-flex align-items-center">
                                <div class="flex-grow-1">
                                    <p class="text-muted mb-1">GST Liability (Current)</p>
                                    <h3 class="mb-0">₹<span class="counter-value" data-target="11.35">0</span>M</h3>
                                    <small class="text-info">Filing window closes in 9 days</small>
                                </div>
                                <div class="avatar-sm flex-shrink-0">
                                    <div class="avatar-title bg-info-subtle text-info rounded fs-3xl">
                                        <i class="ph-percent"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row g-4">
                    <div class="col-xxl-7">
                        <div class="card shadow-sm h-100">
                            <div class="card-header d-flex align-items-center">
                                <h5 class="card-title mb-0 flex-grow-1">Cash Flow Velocity</h5>
                                <input type="text" class="form-control form-control-sm w-auto" data-provider="flatpickr" data-range-date="true" data-date-format="d M, Y" value="01 Dec 2025 to 28 Dec 2025">
                            </div>
                            <div class="card-body">
                                <p class="text-muted mb-3">Mocked trend of daily inflow vs outflow to illustrate upcoming chart.</p>
                                <div id="cash_flow_velocity" data-series='[{"name":"Inflow","data":[3.2,3.6,4.1,4.8,4.4,5.1,4.9]},{"name":"Outflow","data":[2.8,3.4,3.7,4.2,4.5,4.1,4.3]}]' data-categories='["21 Dec","22 Dec","23 Dec","24 Dec","25 Dec","26 Dec","27 Dec"]' data-chart="line" data-colors='["--tb-primary","--tb-danger"]' class="apex-charts" style="height: 280px;"></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-xxl-5">
                        <div class="card shadow-sm h-100">
                            <div class="card-header">
                                <h5 class="card-title mb-0">Key Ratios</h5>
                            </div>
                            <div class="card-body">
                                <div class="row g-4">
                                    <div class="col-sm-6">
                                        <div class="border rounded p-3 h-100">
                                            <p class="text-muted mb-1">DSO (Days)</p>
                                            <h3 class="mb-0">34.8</h3>
                                            <small class="text-success">Improved 3 days vs Nov</small>
                                        </div>
                                    </div>
                                    <div class="col-sm-6">
                                        <div class="border rounded p-3 h-100">
                                            <p class="text-muted mb-1">DPO (Days)</p>
                                            <h3 class="mb-0">41.2</h3>
                                            <small class="text-warning">Slightly above target 38</small>
                                        </div>
                                    </div>
                                    <div class="col-sm-6">
                                        <div class="border rounded p-3 h-100">
                                            <p class="text-muted mb-1">Commission Payout</p>
                                            <h3 class="mb-0">₹6.8M</h3>
                                            <small class="text-muted">68% of monthly provision</small>
                                        </div>
                                    </div>
                                    <div class="col-sm-6">
                                        <div class="border rounded p-3 h-100">
                                            <p class="text-muted mb-1">Expense Burn</p>
                                            <h3 class="mb-0">₹3.2M</h3>
                                            <small class="text-danger">+9% vs plan</small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row g-4">
                    <div class="col-xxl-8">
                        <div class="card shadow-sm">
                            <div class="card-header d-flex align-items-center">
                                <h5 class="card-title mb-0 flex-grow-1">Consolidated Company List</h5>
                                <span class="badge bg-dark-subtle text-dark">Static mock</span>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-borderless table-centered align-middle mb-0">
                                        <thead class="text-muted table-light">
                                            <tr>
                                                <th>Company</th>
                                                <th>Locations</th>
                                                <th>Primary Contact</th>
                                                <th>Open Bills</th>
                                                <th>Next Payment</th>
                                                <th>Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr>
                                                <td>
                                                    <div class="d-flex align-items-center gap-2">
                                                        <div class="avatar-xs"><span class="avatar-title rounded bg-primary-subtle text-primary">TL</span></div>
                                                        <div>
                                                            <h6 class="mb-0">Trinity Logistics Pvt Ltd</h6>
                                                            <small class="text-muted">PAN AACCT1234M</small>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td>5</td>
                                                <td>Mohan Rao</td>
                                                <td>₹12.6M</td>
                                                <td>03 Jan 2026</td>
                                                <td><span class="badge bg-success-subtle text-success">Active</span></td>
                                            </tr>
                                            <tr>
                                                <td>
                                                    <div class="d-flex align-items-center gap-2">
                                                        <div class="avatar-xs"><span class="avatar-title rounded bg-info-subtle text-info">GL</span></div>
                                                        <div>
                                                            <h6 class="mb-0">Global Lanes Transport</h6>
                                                            <small class="text-muted">PAN AACCG9987Q</small>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td>3</td>
                                                <td>Shreya Patil</td>
                                                <td>₹8.4M</td>
                                                <td>29 Dec 2025</td>
                                                <td><span class="badge bg-warning-subtle text-warning">Watch</span></td>
                                            </tr>
                                            <tr>
                                                <td>
                                                    <div class="d-flex align-items-center gap-2">
                                                        <div class="avatar-xs"><span class="avatar-title rounded bg-secondary-subtle text-secondary">AC</span></div>
                                                        <div>
                                                            <h6 class="mb-0">Atlas Cargo Movers</h6>
                                                            <small class="text-muted">PAN AADCA4432D</small>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td>7</td>
                                                <td>Rudra Iyer</td>
                                                <td>₹15.9M</td>
                                                <td>05 Jan 2026</td>
                                                <td><span class="badge bg-success-subtle text-success">Active</span></td>
                                            </tr>
                                            <tr>
                                                <td>
                                                    <div class="d-flex align-items-center gap-2">
                                                        <div class="avatar-xs"><span class="avatar-title rounded bg-danger-subtle text-danger">ST</span></div>
                                                        <div>
                                                            <h6 class="mb-0">SouthTrack Consolidators</h6>
                                                            <small class="text-muted">PAN AADCS2211F</small>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td>4</td>
                                                <td>Anjana Menon</td>
                                                <td>₹6.2M</td>
                                                <td>31 Dec 2025</td>
                                                <td><span class="badge bg-secondary-subtle text-secondary">Audit</span></td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-xxl-4">
                        <div class="card shadow-sm h-100">
                            <div class="card-header d-flex align-items-center">
                                <h5 class="card-title mb-0 flex-grow-1">Upcoming Payments</h5>
                                <input type="text" class="form-control form-control-sm w-auto" data-provider="flatpickr" data-range-date="true" data-date-format="d M, Y" value="28 Dec 2025 to 10 Jan 2026">
                            </div>
                            <div class="card-body">
                                <div class="list-group list-group-flush">
                                    <div class="list-group-item px-0 d-flex align-items-center">
                                        <div class="flex-grow-1">
                                            <h6 class="mb-0">₹4.2M · Global Lanes</h6>
                                            <small class="text-muted">Bill #GL/455 – diesel reimbursements</small>
                                        </div>
                                        <span class="badge bg-danger-subtle text-danger">Due in 3 days</span>
                                    </div>
                                    <div class="list-group-item px-0 d-flex align-items-center">
                                        <div class="flex-grow-1">
                                            <h6 class="mb-0">₹1.1M · SouthTrack</h6>
                                            <small class="text-muted">Commission settlement cycle 24</small>
                                        </div>
                                        <span class="badge bg-warning-subtle text-warning">Due in 6 days</span>
                                    </div>
                                    <div class="list-group-item px-0 d-flex align-items-center">
                                        <div class="flex-grow-1">
                                            <h6 class="mb-0">₹3.8M · Atlas Cargo</h6>
                                            <small class="text-muted">Bill #ACM/7881 – fleet lease</small>
                                        </div>
                                        <span class="badge bg-info-subtle text-info">Due in 9 days</span>
                                    </div>
                                    <div class="list-group-item px-0 d-flex align-items-center">
                                        <div class="flex-grow-1">
                                            <h6 class="mb-0">₹0.9M · Trinity Logistics</h6>
                                            <small class="text-muted">Expense reimbursement batch TL-88</small>
                                        </div>
                                        <span class="badge bg-success-subtle text-success">Due in 12 days</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row g-4">
                    <div class="col-12">
                        <div class="card shadow-sm h-100">
                            <div class="card-header d-flex align-items-center">
                                <h5 class="card-title mb-0 flex-grow-1">Bills by Company</h5>
                                <small class="text-muted">Static mock data</small>
                            </div>
                            <div class="card-body">
                                <div class="row g-3">
                                    <div class="col-sm-3 col-6">
                                        <div class="border rounded p-3 h-100">
                                            <p class="text-muted mb-1">Trinity Logistics</p>
                                            <h4 class="mb-0">₹5.4M</h4>
                                            <small class="text-danger">6 bills overdue</small>
                                        </div>
                                    </div>
                                    <div class="col-sm-3 col-6">
                                        <div class="border rounded p-3 h-100">
                                            <p class="text-muted mb-1">Global Lanes</p>
                                            <h4 class="mb-0">₹3.9M</h4>
                                            <small class="text-warning">2 bills due this week</small>
                                        </div>
                                    </div>
                                    <div class="col-sm-3 col-6">
                                        <div class="border rounded p-3 h-100">
                                            <p class="text-muted mb-1">Atlas Cargo</p>
                                            <h4 class="mb-0">₹2.1M</h4>
                                            <small class="text-muted">All current</small>
                                        </div>
                                    </div>
                                    <div class="col-sm-3 col-6">
                                        <div class="border rounded p-3 h-100">
                                            <p class="text-muted mb-1">SouthTrack</p>
                                            <h4 class="mb-0">₹1.0M</h4>
                                            <small class="text-muted">Clears on 31 Dec</small>
                                        </div>
                                    </div>
                                </div>
                                <div class="mt-3">
                                        <div id="bills_company_chart" data-series='[{"name":"Bills","data":[5.4,3.9,2.1,1.0]}]' data-categories='["Trinity","Global","Atlas","SouthTrack"]' data-chart="bar" data-colors='["--tb-warning"]' class="apex-charts" style="height: 180px;"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xxl-3">
            <div class="card shadow-sm h-100">
                <div class="card-header d-flex align-items-center">
                    <h5 class="card-title mb-0 flex-grow-1">Payments Released by Company</h5>
                    <small class="text-muted">Mock ledger</small>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped align-middle mb-0">
                            <thead class="text-muted">
                                <tr>
                                    <th>Company</th>
                                    <th>Payments (Dec)</th>
                                    <th>Avg Clearing</th>
                                    <th>Commission Settled</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td>Trinity Logistics</td>
                                    <td>₹18.2M</td>
                                    <td>3.4 days</td>
                                    <td>₹2.1M</td>
                                </tr>
                                <tr>
                                    <td>Global Lanes</td>
                                    <td>₹9.7M</td>
                                    <td>5.1 days</td>
                                    <td>₹1.3M</td>
                                </tr>
                                <tr>
                                    <td>Atlas Cargo</td>
                                    <td>₹7.9M</td>
                                    <td>4.0 days</td>
                                    <td>₹0.8M</td>
                                </tr>
                                <tr>
                                    <td>SouthTrack</td>
                                    <td>₹5.4M</td>
                                    <td>6.2 days</td>
                                    <td>₹0.6M</td>
                                </tr>
                                <tr>
                                    <td>NorthBridge Logistics</td>
                                    <td>₹4.1M</td>
                                    <td>4.9 days</td>
                                    <td>₹0.4M</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>