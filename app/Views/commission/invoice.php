<?php
$esc = static function ($value): string {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
};

$formatMoney = static function ($amount): string {
    return number_format((float) $amount, 2);
};

$formatDate = static function ($dateValue): string {
    $raw = trim((string) $dateValue);
    if ($raw === '') {
        return '-';
    }
    $ts = strtotime($raw);
    if ($ts === false) {
        return $raw;
    }
    return date('d M Y', $ts);
};

$companyName = $company['company_name'] ?? 'Company';
$companyAddress = trim((string) ($company['company_address'] ?? ''));
$companyPhone = trim((string) ($company['company_phone'] ?? ''));
$companyEmail = trim((string) ($company['company_email'] ?? ''));
$companyGst = trim((string) ($company['company_gst'] ?? ''));
$paymentStatus = strtolower(trim((string) ($record['payment_status'] ?? 'pending')));

$statusClassMap = [
    'paid' => 'bg-success-subtle text-success',
    'partial' => 'bg-warning-subtle text-warning',
    'overdue' => 'bg-danger-subtle text-danger',
    'pending' => 'bg-info-subtle text-info',
];
$statusLabelMap = [
    'paid' => 'Paid',
    'partial' => 'Partially Paid',
    'overdue' => 'Overdue',
    'pending' => 'Pending',
];
$statusClass = $statusClassMap[$paymentStatus] ?? 'bg-secondary-subtle text-secondary';
$statusLabel = $statusLabelMap[$paymentStatus] ?? ucfirst($paymentStatus === '' ? 'pending' : $paymentStatus);

$invoiceNo = trim((string) ($record['bill_no'] ?? ''));
if ($invoiceNo === '') {
    $invoiceNo = 'COM-' . (int) ($record['id'] ?? 0);
}
?>

<div class="row">
    <div class="col-12">
        <div class="page-title-box d-sm-flex align-items-center justify-content-between">
            <h4 class="mb-sm-0">Commission Invoice</h4>
            <div class="page-title-right">
                <ol class="breadcrumb m-0">
                    <li class="breadcrumb-item"><a href="?model=commission&action=index">Commission</a></li>
                    <li class="breadcrumb-item active">Invoice</li>
                </ol>
            </div>
        </div>
    </div>
</div>

<div class="row justify-content-center">
    <div class="col-xxl-9">
        <div class="hstack gap-2 justify-content-end d-print-none mb-4">
            <a href="javascript:window.print()" class="btn btn-success"><i class="ri-printer-line align-bottom me-1"></i> Print</a>
            <a href="?model=commission&action=index" class="btn btn-outline-primary">Back</a>
        </div>

        <div class="card overflow-hidden" id="invoice">
            <div class="invoice-effect-top position-absolute start-0">
                <svg version="1.2" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 764 182" width="764" height="182" aria-hidden="true">
                    <g>
                        <g><path style="fill: var(--tb-light);" d="m-6.6 177.4c17.5 0.1 35.1 0 52.8-0.4 286.8-6.6 537.6-77.8 700.3-184.6h-753.1z" /></g>
                        <g><path style="fill: var(--tb-secondary);" d="m-6.6 132.8c43.5 2.1 87.9 2.7 132.9 1.7 246.9-5.6 467.1-59.2 627.4-142.1h-760.3z" /></g>
                        <g style="opacity: .5"><path style="fill: var(--tb-primary);" d="m-6.6 87.2c73.2 7.4 149.3 10.6 227.3 8.8 206.2-4.7 393.8-42.8 543.5-103.6h-770.8z" /></g>
                    </g>
                </svg>
            </div>

            <div class="card-body z-1 position-relative">
                <div class="d-flex">
                    <div class="flex-grow-1">
                        <h4 class="mb-1"><?= $esc($organisation['firm_name'] ?? 'Organisation') ?></h4>
                        <p class="text-muted mb-0">Bills Receivable</p>
                    </div>
                    <div class="flex-shrink-0 mt-sm-0 mt-3 text-sm-end">
                        <h6><span class="text-muted fw-normal">Bill ID:</span> #<?= (int) ($record['id'] ?? 0) ?></h6>
                        <h6><span class="text-muted fw-normal">Workflow:</span> <?= $esc(ucfirst((string) ($record['workflow_status'] ?? 'draft'))) ?></h6>
                        <h6 class="mb-0"><span class="text-muted fw-normal">Entry Date:</span> <?= $esc($formatDate($record['entry_date'] ?? '')) ?></h6>
                    </div>
                </div>

                <div class="mt-5 pt-4">
                    <div class="row g-3">
                        <div class="col-lg col-6">
                            <p class="text-muted mb-2 text-uppercase">Invoice No</p>
                            <h5 class="fs-md mb-0"><?= $esc($invoiceNo) ?></h5>
                        </div>
                        <div class="col-lg col-6">
                            <p class="text-muted mb-2 text-uppercase">Bill Date</p>
                            <h5 class="fs-md mb-0"><?= $esc($formatDate($record['bill_date'] ?? '')) ?></h5>
                        </div>
                        <div class="col-lg col-6">
                            <p class="text-muted mb-2 text-uppercase">Due Date</p>
                            <h5 class="fs-md mb-0"><?= $esc($formatDate($record['due_date'] ?? '')) ?></h5>
                        </div>
                        <div class="col-lg col-6">
                            <p class="text-muted mb-2 text-uppercase">Payment Status</p>
                            <span class="badge fs-xxs <?= $esc($statusClass) ?>"><?= $esc($statusLabel) ?></span>
                        </div>
                        <div class="col-lg col-6">
                            <p class="text-muted mb-2 text-uppercase">Total Amount</p>
                            <h5 class="fs-md mb-0">Rs <?= $esc($formatMoney($netReceivable)) ?></h5>
                        </div>
                    </div>
                </div>

                <div class="mt-4 pt-2">
                    <div class="row g-3">
                        <div class="col-6">
                            <p class="text-muted text-uppercase">Bill To</p>
                            <h6 class="fs-md"><?= $esc($companyName) ?></h6>
                            <p class="text-muted mb-1"><?= $esc($companyAddress === '' ? '-' : $companyAddress) ?></p>
                            <p class="text-muted mb-1">Phone: <?= $esc($companyPhone === '' ? '-' : $companyPhone) ?></p>
                            <p class="text-muted mb-0">GST: <?= $esc($companyGst === '' ? '-' : $companyGst) ?></p>
                        </div>
                        <div class="col-6">
                            <p class="text-muted text-uppercase">From</p>
                            <h6 class="fs-md"><?= $esc($organisation['firm_name'] ?? 'Organisation') ?></h6>
                            <p class="text-muted mb-1"><?= $esc(($organisation['firm_address'] ?? '') !== '' ? $organisation['firm_address'] : '-') ?></p>
                            <p class="text-muted mb-1">Email: <?= $esc(($organisation['firm_email'] ?? '') !== '' ? $organisation['firm_email'] : '-') ?></p>
                            <p class="text-muted mb-0">Contact: <?= $esc(($organisation['firm_phone'] ?? '') !== '' ? $organisation['firm_phone'] : '-') ?></p>
                        </div>
                    </div>
                </div>

                <div class="table-responsive mt-4">
                    <table class="table table-borderless text-center table-nowrap align-middle mb-0">
                        <thead>
                            <tr class="table-light">
                                <th scope="col" style="width: 50px;">#</th>
                                <th scope="col" class="text-start">Product Details</th>
                                <th scope="col" class="text-end">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <th scope="row">01</th>
                                <td class="text-start">
                                    <span class="fw-medium"><?= $esc($receivableHead['head_name'] ?? 'Receivable') ?></span>
                                    <p class="text-muted mb-0"><?= $esc(($record['description'] ?? '') !== '' ? $record['description'] : 'Commission bill receivable') ?></p>
                                </td>
                                <td class="text-end">Rs <?= $esc($formatMoney($baseAmount)) ?></td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="border-top border-top-dashed mt-2">
                    <table class="table table-borderless table-nowrap align-middle mb-0 ms-auto" style="width:280px">
                        <tbody>
                            <tr>
                                <td>Sub Total</td>
                                <td class="text-end">Rs <?= $esc($formatMoney($baseAmount)) ?></td>
                            </tr>
                            <tr>
                                <td>Tax</td>
                                <td class="text-end">Rs <?= $esc($formatMoney($taxTotal)) ?></td>
                            </tr>
                            <tr class="border-top border-top-dashed fs-15">
                                <th scope="row">Total Amount</th>
                                <th class="text-end">Rs <?= $esc($formatMoney($netReceivable)) ?></th>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <?php if (!empty($companyEmail)): ?>
                    <div class="mt-3">
                        <h6 class="text-muted text-uppercase fw-semibold mb-2">Contact Details</h6>
                        <p class="text-muted mb-0">Email: <span class="fw-medium"><?= $esc($companyEmail) ?></span></p>
                    </div>
                <?php endif; ?>

                <?php if (!empty($record['notes'])): ?>
                    <div class="mt-4 mb-2">
                        <div class="alert alert-info mb-0">
                            <span class="fw-semibold">Notes:</span>
                            <span><?= nl2br($esc($record['notes']), false) ?></span>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <div class="invoice-effect-top position-absolute end-0" style="transform: rotate(180deg); bottom: -80px;">
                <svg version="1.2" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 764 182" width="764" height="182" aria-hidden="true">
                    <g>
                        <g><path style="fill: var(--tb-light);" d="m-6.6 177.4c17.5 0.1 35.1 0 52.8-0.4 286.8-6.6 537.6-77.8 700.3-184.6h-753.1z" /></g>
                        <g><path style="fill: var(--tb-secondary);" d="m-6.6 132.8c43.5 2.1 87.9 2.7 132.9 1.7 246.9-5.6 467.1-59.2 627.4-142.1h-760.3z" /></g>
                        <g style="opacity: .5"><path style="fill: var(--tb-primary);" d="m-6.6 87.2c73.2 7.4 149.3 10.6 227.3 8.8 206.2-4.7 393.8-42.8 543.5-103.6h-770.8z" /></g>
                    </g>
                </svg>
            </div>
        </div>
    </div>
</div>
