<?php
/** @var string $fromDate */  $fromDate   = $fromDate   ?? '';
/** @var string $toDate */    $toDate     = $toDate     ?? '';
/** @var array  $outputGst */ $outputGst  = $outputGst  ?? [];
/** @var array  $inputGst */  $inputGst   = $inputGst   ?? [];
/** @var array  $gstSummary */$gstSummary = $gstSummary ?? ['output'=>['taxable'=>0,'igst'=>0,'cgst'=>0,'sgst'=>0],'input'=>['taxable'=>0,'igst'=>0,'cgst'=>0,'sgst'=>0],'payable'=>['taxable'=>null,'igst'=>0,'cgst'=>0,'sgst'=>0]];
/** @var array  $tdsDeducted */$tdsDeducted = $tdsDeducted ?? [];
/** @var array  $tdsPayable */ $tdsPayable  = $tdsPayable  ?? [];

$fmt     = fn($v) => number_format((float) $v, 2, '.', ',');
$fmtn    = fn($v) => $v === null ? '—' : number_format((float) $v, 2, '.', ',');
$sign    = fn($v) => (float)$v >= 0 ? '' : 'color:#c62828';
$csvUrl  = fn(string $tab) =>
    '?model=tax_report&export=csv&tab=' . $tab
    . '&from_date=' . urlencode($fromDate)
    . '&to_date='   . urlencode($toDate);
?>
<style>
.tr-filter-bar { background:#F5F5F5; border-radius:6px; padding:14px 20px; margin-bottom:20px; }
.tr-filter-bar label { font-size:.82rem; font-weight:600; color:#555; }
/* Tabs */
.nav-tabs .nav-link { font-size:.88rem; padding:8px 16px; }
.nav-tabs .nav-link.active { font-weight:700; }
/* Tables */
.tr-table { width:100%; border-collapse:collapse; font-size:.83rem; }
.tr-table th { padding:7px 8px; text-align:left; white-space:nowrap; color:#fff; }
.tr-table td { padding:6px 8px; border-bottom:1px solid #EEEEEE; vertical-align:top; }
.tr-table tr:nth-child(even) td { background:#FAFAFA; }
.tr-table tfoot td { background:#ECEFF1 !important; font-weight:700; border-top:2px solid #90A4AE; }
.tr-table .num { text-align:right; }
/* Summary card rows */
.sum-card { border-radius:6px; overflow:hidden; margin-bottom:20px; }
.sum-card .sc-head { padding:10px 16px; font-weight:700; font-size:.9rem; color:#fff; }
.sum-card .sc-body { padding:14px 16px; }
.sum-card table { width:100%; border-collapse:collapse; font-size:.88rem; }
.sum-card table th { background:#EEEEEE; padding:7px 12px; text-align:right; white-space:nowrap; }
.sum-card table th:first-child { text-align:left; }
.sum-card table td { padding:7px 12px; text-align:right; border-bottom:1px solid #E0E0E0; }
.sum-card table td:first-child { text-align:left; font-weight:600; }
.sum-card table tr.payable-row td { background:#FFF9C4; font-weight:700; }
</style>

<div class="container-fluid py-3">

  <!-- Date Filter -->
  <form method="GET" class="tr-filter-bar d-flex align-items-end gap-3 flex-wrap">
    <input type="hidden" name="model" value="tax_report">
    <div>
      <label class="d-block mb-1">From Date</label>
      <input type="date" name="from_date" value="<?= htmlspecialchars($fromDate) ?>" class="form-control form-control-sm" style="width:160px">
    </div>
    <div>
      <label class="d-block mb-1">To Date</label>
      <input type="date" name="to_date" value="<?= htmlspecialchars($toDate) ?>" class="form-control form-control-sm" style="width:160px">
    </div>
    <div>
      <button type="submit" class="btn btn-sm btn-primary px-4">Apply</button>
      <a href="?model=tax_report" class="btn btn-sm btn-outline-secondary ms-1">Reset</a>
    </div>
    <div class="ms-auto text-muted" style="font-size:.8rem">
      Period: <strong><?= htmlspecialchars($fromDate) ?></strong> to <strong><?= htmlspecialchars($toDate) ?></strong>
    </div>
  </form>

  <!-- Nav Tabs -->
  <ul class="nav nav-tabs mb-0" id="taxReportTabs" role="tablist">
    <li class="nav-item">
      <a class="nav-link active" id="tab-output-gst" data-bs-toggle="tab" href="#pane-output-gst" role="tab">
        <span class="badge bg-success me-1"><?= count($outputGst) ?></span> Output GST Register
      </a>
    </li>
    <li class="nav-item">
      <a class="nav-link" id="tab-input-gst" data-bs-toggle="tab" href="#pane-input-gst" role="tab">
        <span class="badge bg-danger me-1"><?= count($inputGst) ?></span> Input GST Register
      </a>
    </li>
    <li class="nav-item">
      <a class="nav-link" id="tab-gst-summary" data-bs-toggle="tab" href="#pane-gst-summary" role="tab">
        GST Payable Summary
      </a>
    </li>
    <li class="nav-item">
      <a class="nav-link" id="tab-tds-deducted" data-bs-toggle="tab" href="#pane-tds-deducted" role="tab">
        <span class="badge bg-warning text-dark me-1"><?= count($tdsDeducted) ?></span> TDS Deducted
      </a>
    </li>
    <li class="nav-item">
      <a class="nav-link" id="tab-tds-payable" data-bs-toggle="tab" href="#pane-tds-payable" role="tab">
        <span class="badge bg-secondary me-1"><?= count($tdsPayable) ?></span> TDS Payable
      </a>
    </li>
  </ul>

  <div class="tab-content border border-top-0 rounded-bottom p-3">

    <!-- ── Tab 1: Output GST Register ───────────────────────────────────── -->
    <div class="tab-pane fade show active" id="pane-output-gst" role="tabpanel">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-semibold mb-0" style="color:#2E7D32">1. Output GST Register — Commission / Reimbursement Receivables</h6>
        <a href="<?= htmlspecialchars($csvUrl('output_gst')) ?>" class="btn btn-sm btn-outline-success">
          <i class="ph ph-file-csv me-1"></i> Export CSV
        </a>
      </div>
      <?php if (empty($outputGst)): ?>
        <div class="alert alert-info py-2">No output GST records found for this period.</div>
      <?php else:
        $oTax = 0; $oBase = 0; $oInv = 0; $oIgst = 0; $oCgst = 0; $oSgst = 0;
        foreach ($outputGst as $r) {
            $oBase += (float)$r['taxable_value']; $oInv  += (float)$r['invoice_value'];
            $oIgst += (float)$r['igst']; $oCgst += (float)$r['cgst']; $oSgst += (float)$r['sgst'];
            $oTax  += (float)$r['total_tax'];
        }
      ?>
      <div class="table-responsive">
        <table class="tr-table">
          <thead>
            <tr style="background:#2E7D32">
              <th>#</th>
              <th>GSTIN / UIN</th>
              <th>Receiver Name</th>
              <th>Invoice Number</th>
              <th>Invoice Date</th>
              <th class="num">Invoice Value</th>
              <th>Place of Supply</th>
              <th>Rev. Charge</th>
              <th class="num">Appl. % Tax</th>
              <th>Invoice Type</th>
              <th class="num">Rate</th>
              <th class="num">Taxable Value</th>
              <th class="num">IGST</th>
              <th class="num">CGST</th>
              <th class="num">SGST</th>
              <th class="num">Total Tax</th>
            </tr>
          </thead>
          <tbody>
            <?php $i = 1; foreach ($outputGst as $r): ?>
            <tr>
              <td><?= $i++ ?></td>
              <td><?= htmlspecialchars($r['company_gst'] ?? '—') ?></td>
              <td><?= htmlspecialchars($r['company_name'] ?? '—') ?></td>
              <td><?= htmlspecialchars($r['bill_no'] ?? '—') ?></td>
              <td><?= htmlspecialchars($r['bill_date'] ?? '—') ?></td>
              <td class="num"><?= $fmt($r['invoice_value']) ?></td>
              <td><?= htmlspecialchars($r['place_of_supply'] ?? '—') ?></td>
              <td>N</td>
              <td class="num"><?= $r['applicable_rate'] > 0 ? number_format((float)$r['applicable_rate'], 2) : '—' ?></td>
              <td><?= htmlspecialchars($r['invoice_type']) ?></td>
              <td class="num"><?= $r['applicable_rate'] > 0 ? number_format((float)$r['applicable_rate'], 2) : '—' ?></td>
              <td class="num"><?= $fmt($r['taxable_value']) ?></td>
              <td class="num"><?= (float)$r['igst'] != 0 ? $fmt($r['igst']) : '—' ?></td>
              <td class="num"><?= (float)$r['cgst'] != 0 ? $fmt($r['cgst']) : '—' ?></td>
              <td class="num"><?= (float)$r['sgst'] != 0 ? $fmt($r['sgst']) : '—' ?></td>
              <td class="num"><strong><?= $fmt($r['total_tax']) ?></strong></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot>
            <tr>
              <td colspan="5"><strong>Total (<?= count($outputGst) ?> records)</strong></td>
              <td class="num"><?= $fmt($oInv) ?></td>
              <td colspan="5"></td>
              <td class="num"><?= $fmt($oBase) ?></td>
              <td class="num"><?= $fmt($oIgst) ?></td>
              <td class="num"><?= $fmt($oCgst) ?></td>
              <td class="num"><?= $fmt($oSgst) ?></td>
              <td class="num"><?= $fmt($oTax) ?></td>
            </tr>
          </tfoot>
        </table>
      </div>
      <?php endif; ?>
    </div>

    <!-- ── Tab 2: Input GST Register ─────────────────────────────────────── -->
    <div class="tab-pane fade" id="pane-input-gst" role="tabpanel">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-semibold mb-0" style="color:#B71C1C">2. Input GST Register — Bills / Expenses Payable</h6>
        <a href="<?= htmlspecialchars($csvUrl('input_gst')) ?>" class="btn btn-sm btn-outline-danger">
          <i class="ph ph-file-csv me-1"></i> Export CSV
        </a>
      </div>
      <?php if (empty($inputGst)): ?>
        <div class="alert alert-info py-2">No input GST records found for this period.</div>
      <?php else:
        $iTaxable = 0; $iInv = 0; $iIgst = 0; $iCgst = 0; $iSgst = 0; $iTot = 0;
        foreach ($inputGst as $r) {
            $iTaxable += (float)$r['taxable_value']; $iInv  += (float)$r['invoice_value'];
            $iIgst    += (float)$r['igst'];          $iCgst += (float)$r['cgst'];
            $iSgst    += (float)$r['sgst'];          $iTot  += (float)$r['total_input_tax'];
        }
      ?>
      <div class="table-responsive">
        <table class="tr-table">
          <thead>
            <tr style="background:#B71C1C">
              <th>#</th>
              <th>GSTIN / UIN</th>
              <th>Party Name</th>
              <th>Invoice Number</th>
              <th>Invoice Date</th>
              <th class="num">Invoice Value</th>
              <th class="num">Taxable Value</th>
              <th class="num">IGST</th>
              <th class="num">CGST</th>
              <th class="num">SGST</th>
              <th class="num">Total Input Tax</th>
              <th class="num">Rate %</th>
            </tr>
          </thead>
          <tbody>
            <?php $i = 1; foreach ($inputGst as $r): ?>
            <tr>
              <td><?= $i++ ?></td>
              <td><?= htmlspecialchars($r['vendor_gst'] ?? '—') ?></td>
              <td><?= htmlspecialchars($r['vendor_name'] ?? '—') ?></td>
              <td><?= htmlspecialchars($r['bill_no'] ?? '—') ?></td>
              <td><?= htmlspecialchars($r['bill_date'] ?? '—') ?></td>
              <td class="num"><?= $fmt($r['invoice_value']) ?></td>
              <td class="num"><?= $fmt($r['taxable_value']) ?></td>
              <td class="num"><?= (float)$r['igst'] != 0 ? $fmt($r['igst']) : '—' ?></td>
              <td class="num"><?= (float)$r['cgst'] != 0 ? $fmt($r['cgst']) : '—' ?></td>
              <td class="num"><?= (float)$r['sgst'] != 0 ? $fmt($r['sgst']) : '—' ?></td>
              <td class="num"><strong><?= $fmt($r['total_input_tax']) ?></strong></td>
              <td class="num"><?= $r['rate'] > 0 ? number_format((float)$r['rate'], 2) . '%' : '—' ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot>
            <tr>
              <td colspan="5"><strong>Total (<?= count($inputGst) ?> records)</strong></td>
              <td class="num"><?= $fmt($iInv) ?></td>
              <td class="num"><?= $fmt($iTaxable) ?></td>
              <td class="num"><?= $fmt($iIgst) ?></td>
              <td class="num"><?= $fmt($iCgst) ?></td>
              <td class="num"><?= $fmt($iSgst) ?></td>
              <td class="num"><?= $fmt($iTot) ?></td>
              <td></td>
            </tr>
          </tfoot>
        </table>
      </div>
      <?php endif; ?>
    </div>

    <!-- ── Tab 3: GST Payable Summary ─────────────────────────────────────── -->
    <div class="tab-pane fade" id="pane-gst-summary" role="tabpanel">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-semibold mb-0" style="color:#4527A0">3. GST Payable Summary — Output vs Input for Period</h6>
        <a href="<?= htmlspecialchars($csvUrl('gst_summary')) ?>" class="btn btn-sm btn-outline-secondary">
          <i class="ph ph-file-csv me-1"></i> Export CSV
        </a>
      </div>
      <?php
        $s = $gstSummary;
        $rows = [
            ['label' => 'Output Tax (Commission Receivables)', 'data' => $s['output'], 'color' => '#E8F5E9', 'head_color' => '#2E7D32'],
            ['label' => 'Input Tax (Bills / Expense Payable)',  'data' => $s['input'],  'color' => '#FFEBEE', 'head_color' => '#B71C1C'],
            ['label' => 'GST Payable (Output − Input)',         'data' => $s['payable'],'color' => '#FFF9C4', 'head_color' => '#F57F17'],
        ];
      ?>
      <div class="sum-card border" style="max-width:680px">
        <div class="sc-body">
          <table>
            <thead>
              <tr>
                <th style="width:35%;text-align:left">Description</th>
                <th>Taxable Value</th>
                <th>IGST</th>
                <th>CGST</th>
                <th>SGST</th>
                <th>Total</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($rows as $row):
                $d = $row['data'];
                $total = isset($d['taxable']) ? null :
                    ($d['igst'] + $d['cgst'] + $d['sgst']);
                $isPayable = ($d['taxable'] === null);
                $rowClass = $isPayable ? 'payable-row' : '';
              ?>
              <tr class="<?= $rowClass ?>">
                <td><?= htmlspecialchars($row['label']) ?></td>
                <td><?= $isPayable ? '—' : $fmt($d['taxable']) ?></td>
                <td style="<?= $sign($d['igst']) ?>"><?= $fmtn($d['igst']) ?></td>
                <td style="<?= $sign($d['cgst']) ?>"><?= $fmtn($d['cgst']) ?></td>
                <td style="<?= $sign($d['sgst']) ?>"><?= $fmtn($d['sgst']) ?></td>
                <td style="<?= $sign($d['igst'] + $d['cgst'] + $d['sgst']) ?>">
                  <?= $fmtn($d['igst'] + $d['cgst'] + $d['sgst']) ?>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
      <p class="text-muted" style="font-size:.8rem">
        * Negative payable means Input Credit exceeds Output Tax for this period.
      </p>
    </div>

    <!-- ── Tab 4: TDS Deducted ────────────────────────────────────────────── -->
    <div class="tab-pane fade" id="pane-tds-deducted" role="tabpanel">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-semibold mb-0" style="color:#E65100">4. TDS Deducted — Deposit / Current Assets Group (from Commission)</h6>
        <a href="<?= htmlspecialchars($csvUrl('tds_deducted')) ?>" class="btn btn-sm btn-outline-warning">
          <i class="ph ph-file-csv me-1"></i> Export CSV
        </a>
      </div>
      <?php if (empty($tdsDeducted)): ?>
        <div class="alert alert-info py-2">No TDS deduction records found for this period.</div>
      <?php else:
        $tdBase = 0; $tdAmt = 0;
        foreach ($tdsDeducted as $r) { $tdBase += (float)$r['tds_base']; $tdAmt += (float)$r['tds_amount']; }
      ?>
      <div class="table-responsive">
        <table class="tr-table">
          <thead>
            <tr style="background:#E65100">
              <th>#</th>
              <th>Date of Commission Bill</th>
              <th>Commission Bill No</th>
              <th>Party / Company Name</th>
              <th>PAN</th>
              <th>TDS Category</th>
              <th>Rate Applied</th>
              <th class="num">Rate %</th>
              <th class="num">Amount on which TDS Deducted</th>
              <th class="num">TDS Deducted Amount</th>
            </tr>
          </thead>
          <tbody>
            <?php $i = 1; foreach ($tdsDeducted as $r): ?>
            <tr>
              <td><?= $i++ ?></td>
              <td><?= htmlspecialchars($r['bill_date'] ?? '—') ?></td>
              <td><?= htmlspecialchars($r['bill_no'] ?? '—') ?></td>
              <td><?= htmlspecialchars($r['company_name'] ?? '—') ?></td>
              <td><?= htmlspecialchars($r['company_pan'] ?? '—') ?></td>
              <td><?= htmlspecialchars($r['tds_nature'] ?? '—') ?></td>
              <td><?= htmlspecialchars($r['tds_rate_label'] ?? '—') ?></td>
              <td class="num"><?= $r['tds_rate'] ? number_format((float)$r['tds_rate'], 2) . '%' : '—' ?></td>
              <td class="num"><?= $fmt($r['tds_base']) ?></td>
              <td class="num"><strong><?= $fmt($r['tds_amount']) ?></strong></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot>
            <tr>
              <td colspan="8"><strong>Total (<?= count($tdsDeducted) ?> records)</strong></td>
              <td class="num"><?= $fmt($tdBase) ?></td>
              <td class="num"><?= $fmt($tdAmt) ?></td>
            </tr>
          </tfoot>
        </table>
      </div>
      <?php endif; ?>
    </div>

    <!-- ── Tab 5: TDS Payable ─────────────────────────────────────────────── -->
    <div class="tab-pane fade" id="pane-tds-payable" role="tabpanel">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-semibold mb-0" style="color:#37474F">5. TDS Payable — Provision Group (from Bills / Expenses)</h6>
        <a href="<?= htmlspecialchars($csvUrl('tds_payable')) ?>" class="btn btn-sm btn-outline-dark">
          <i class="ph ph-file-csv me-1"></i> Export CSV
        </a>
      </div>
      <?php if (empty($tdsPayable)): ?>
        <div class="alert alert-info py-2">No TDS payable records found for this period.</div>
      <?php else:
        $tpBase = 0; $tpAmt = 0;
        foreach ($tdsPayable as $r) { $tpBase += (float)$r['tds_base']; $tpAmt += (float)$r['tds_amount']; }
      ?>
      <div class="table-responsive">
        <table class="tr-table">
          <thead>
            <tr style="background:#37474F">
              <th>#</th>
              <th>Name of Deductee</th>
              <th>PAN of Deductee</th>
              <th>Bill No</th>
              <th>Date of Deduction</th>
              <th class="num">Amount on which TDS Calculated</th>
              <th>Nature of Payment</th>
              <th>Rate Applied</th>
              <th class="num">Rate of TDS %</th>
              <th class="num">TDS Deducted</th>
            </tr>
          </thead>
          <tbody>
            <?php $i = 1; foreach ($tdsPayable as $r): ?>
            <tr>
              <td><?= $i++ ?></td>
              <td><?= htmlspecialchars($r['deductee_name'] ?? '—') ?></td>
              <td><?= htmlspecialchars($r['pan'] ?? '—') ?></td>
              <td><?= htmlspecialchars($r['bill_no'] ?? '—') ?></td>
              <td><?= htmlspecialchars($r['deduction_date'] ?? '—') ?></td>
              <td class="num"><?= $fmt($r['tds_base']) ?></td>
              <td><?= htmlspecialchars($r['nature_of_payment'] ?? '—') ?></td>
              <td><?= htmlspecialchars($r['tds_rate_label'] ?? '—') ?></td>
              <td class="num"><?= $r['tds_rate'] ? number_format((float)$r['tds_rate'], 2) . '%' : '—' ?></td>
              <td class="num"><strong><?= $fmt($r['tds_amount']) ?></strong></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot>
            <tr>
              <td colspan="5"><strong>Total (<?= count($tdsPayable) ?> records)</strong></td>
              <td class="num"><?= $fmt($tpBase) ?></td>
              <td colspan="3"></td>
              <td class="num"><?= $fmt($tpAmt) ?></td>
            </tr>
          </tfoot>
        </table>
      </div>
      <?php endif; ?>
    </div>

  </div><!-- /.tab-content -->
</div><!-- /.container-fluid -->
