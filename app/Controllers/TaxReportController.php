<?php

require_once __DIR__ . '/../Core/Controller.php';
require_once __DIR__ . '/../Core/Database.php';

class TaxReportController extends Controller
{
    private PDO $db;

    private static array $STATE_MAP = [
        1  => 'Jammu & Kashmir',     2  => 'Himachal Pradesh',
        3  => 'Punjab',               4  => 'Chandigarh',
        5  => 'Uttarakhand',          6  => 'Haryana',
        7  => 'Delhi',                8  => 'Rajasthan',
        9  => 'Uttar Pradesh',        10 => 'Bihar',
        11 => 'Sikkim',               12 => 'Arunachal Pradesh',
        13 => 'Nagaland',             14 => 'Manipur',
        15 => 'Mizoram',              16 => 'Tripura',
        17 => 'Meghalaya',            18 => 'Assam',
        19 => 'West Bengal',          20 => 'Jharkhand',
        21 => 'Odisha',               22 => 'Chhattisgarh',
        23 => 'Madhya Pradesh',       24 => 'Gujarat',
        25 => 'Daman & Diu',          26 => 'Dadra & Nagar Haveli',
        27 => 'Maharashtra',          29 => 'Karnataka',
        30 => 'Goa',                  31 => 'Lakshadweep',
        32 => 'Kerala',               33 => 'Tamil Nadu',
        34 => 'Puducherry',           35 => 'Andaman & Nicobar',
        36 => 'Telangana',            37 => 'Andhra Pradesh',
        38 => 'Ladakh',
    ];

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
    }

    public function index(): void
    {
        $orgId   = $this->currentOrgId();
        $m       = (int) date('n');
        $y       = (int) date('Y');
        $fyStart = ($m >= 4 ? $y : $y - 1) . '-04-01';

        $fromDate = $_GET['from_date'] ?? $fyStart;
        $toDate   = $_GET['to_date']   ?? date('Y-m-d');

        // CSV export — fetch only the needed tab's data and stream
        if (!empty($_GET['export']) && $_GET['export'] === 'csv') {
            $tab = $_GET['tab'] ?? 'output_gst';
            switch ($tab) {
                case 'output_gst':
                    $this->csvOutputGst($this->fetchOutputGst($orgId, $fromDate, $toDate), $fromDate, $toDate);
                    return;
                case 'input_gst':
                    $this->csvInputGst($this->fetchInputGst($orgId, $fromDate, $toDate), $fromDate, $toDate);
                    return;
                case 'gst_summary':
                    $out = $this->fetchOutputGst($orgId, $fromDate, $toDate);
                    $in  = $this->fetchInputGst($orgId, $fromDate, $toDate);
                    $this->csvGstSummary($this->buildGstSummary($out, $in), $fromDate, $toDate);
                    return;
                case 'tds_deducted':
                    $this->csvTdsDeducted($this->fetchTdsDeducted($orgId, $fromDate, $toDate), $fromDate, $toDate);
                    return;
                case 'tds_payable':
                    $this->csvTdsPayable($this->fetchTdsPayable($orgId, $fromDate, $toDate), $fromDate, $toDate);
                    return;
            }
        }

        $outputGst   = $this->fetchOutputGst($orgId, $fromDate, $toDate);
        $inputGst    = $this->fetchInputGst($orgId, $fromDate, $toDate);
        $gstSummary  = $this->buildGstSummary($outputGst, $inputGst);
        $tdsDeducted = $this->fetchTdsDeducted($orgId, $fromDate, $toDate);
        $tdsPayable  = $this->fetchTdsPayable($orgId, $fromDate, $toDate);

        $content = $this->renderView('tax_report/index', compact(
            'fromDate', 'toDate',
            'outputGst', 'inputGst', 'gstSummary',
            'tdsDeducted', 'tdsPayable'
        ));
        $this->render('layout', ['content' => $content]);
    }

    // ── CSV export helpers ────────────────────────────────────────────────────

    private function csvStart(string $filename): mixed
    {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-cache, no-store');
        $out = fopen('php://output', 'w');
        fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF)); // UTF-8 BOM for Excel
        return $out;
    }

    private function csvOutputGst(array $rows, string $from, string $to): void
    {
        $out = $this->csvStart('Output_GST_Register_' . $from . '_' . $to . '.csv');
        fputcsv($out, [
            '#', 'GSTIN / UIN', 'Receiver Name', 'Invoice Number', 'Invoice Date',
            'Invoice Value', 'Place of Supply', 'Reverse Charge', 'Applicable % Tax',
            'Invoice Type', 'Rate', 'Taxable Value',
            'IGST', 'CGST', 'SGST', 'Total Tax',
        ]);
        $i = 1;
        foreach ($rows as $r) {
            $rate = (float)($r['applicable_rate'] ?? 0);
            fputcsv($out, [
                $i++,
                $r['company_gst']      ?? '',
                $r['company_name']     ?? '',
                $r['bill_no']          ?? '',
                $r['bill_date']        ?? '',
                number_format((float)$r['invoice_value'],  2, '.', ''),
                $r['place_of_supply']  ?? '',
                'N',
                $rate > 0 ? number_format($rate, 2, '.', '') : '',
                $r['invoice_type']     ?? '',
                $rate > 0 ? number_format($rate, 2, '.', '') : '',
                number_format((float)$r['taxable_value'],  2, '.', ''),
                number_format((float)$r['igst'],           2, '.', ''),
                number_format((float)$r['cgst'],           2, '.', ''),
                number_format((float)$r['sgst'],           2, '.', ''),
                number_format((float)$r['total_tax'],      2, '.', ''),
            ]);
        }
        fclose($out); exit;
    }

    private function csvInputGst(array $rows, string $from, string $to): void
    {
        $out = $this->csvStart('Input_GST_Register_' . $from . '_' . $to . '.csv');
        fputcsv($out, [
            '#', 'GSTIN / UIN', 'Party Name', 'Invoice Number', 'Invoice Date',
            'Invoice Value', 'Taxable Value',
            'IGST', 'CGST', 'SGST', 'Total Input Tax', 'Rate %',
        ]);
        $i = 1;
        foreach ($rows as $r) {
            fputcsv($out, [
                $i++,
                $r['vendor_gst']      ?? '',
                $r['vendor_name']     ?? '',
                $r['bill_no']         ?? '',
                $r['bill_date']       ?? '',
                number_format((float)$r['invoice_value'],    2, '.', ''),
                number_format((float)$r['taxable_value'],    2, '.', ''),
                number_format((float)$r['igst'],             2, '.', ''),
                number_format((float)$r['cgst'],             2, '.', ''),
                number_format((float)$r['sgst'],             2, '.', ''),
                number_format((float)$r['total_input_tax'],  2, '.', ''),
                $r['rate'] > 0 ? number_format((float)$r['rate'], 2, '.', '') . '%' : '',
            ]);
        }
        fclose($out); exit;
    }

    private function csvGstSummary(array $summary, string $from, string $to): void
    {
        $out = $this->csvStart('GST_Payable_Summary_' . $from . '_' . $to . '.csv');
        fputcsv($out, ['Description', 'Taxable Value', 'IGST', 'CGST', 'SGST', 'Total']);
        $n = fn($v) => $v === null ? '' : number_format((float)$v, 2, '.', '');
        foreach ([
            ['Output Tax (Commission Receivables)', $summary['output']],
            ['Input Tax (Bills / Expense Payable)',  $summary['input']],
            ['GST Payable (Output − Input)',         $summary['payable']],
        ] as [$label, $d]) {
            $total = $d['igst'] + $d['cgst'] + $d['sgst'];
            fputcsv($out, [
                $label,
                $d['taxable'] === null ? '' : number_format((float)$d['taxable'], 2, '.', ''),
                $n($d['igst']),
                $n($d['cgst']),
                $n($d['sgst']),
                number_format((float)$total, 2, '.', ''),
            ]);
        }
        fclose($out); exit;
    }

    private function csvTdsDeducted(array $rows, string $from, string $to): void
    {
        $out = $this->csvStart('TDS_Deducted_' . $from . '_' . $to . '.csv');
        fputcsv($out, [
            '#', 'Date of Commission Bill', 'Commission Bill No',
            'Party / Company Name', 'PAN', 'TDS Category', 'TDS Rate Applied',
            'Rate %', 'Amount on which TDS Deducted', 'TDS Deducted Amount',
        ]);
        $i = 1;
        foreach ($rows as $r) {
            fputcsv($out, [
                $i++,
                $r['bill_date']        ?? '',
                $r['bill_no']          ?? '',
                $r['company_name']     ?? '',
                $r['company_pan']      ?? '',
                $r['tds_nature']       ?? '',
                $r['tds_rate_label']   ?? '',
                $r['tds_rate'] ? number_format((float)$r['tds_rate'], 2, '.', '') . '%' : '',
                number_format((float)$r['tds_base'],   2, '.', ''),
                number_format((float)$r['tds_amount'], 2, '.', ''),
            ]);
        }
        fclose($out); exit;
    }

    private function csvTdsPayable(array $rows, string $from, string $to): void
    {
        $out = $this->csvStart('TDS_Payable_' . $from . '_' . $to . '.csv');
        fputcsv($out, [
            '#', 'Name of Deductee', 'PAN of Deductee', 'Bill No', 'Date of Deduction',
            'Amount on which TDS Calculated', 'Nature of Payment', 'TDS Rate Applied',
            'Rate of TDS %', 'TDS Deducted',
        ]);
        $i = 1;
        foreach ($rows as $r) {
            fputcsv($out, [
                $i++,
                $r['deductee_name']     ?? '',
                $r['pan']               ?? '',
                $r['bill_no']           ?? '',
                $r['deduction_date']    ?? '',
                number_format((float)$r['tds_base'],   2, '.', ''),
                $r['nature_of_payment'] ?? '',
                $r['tds_rate_label']    ?? '',
                $r['tds_rate'] ? number_format((float)$r['tds_rate'], 2, '.', '') . '%' : '',
                number_format((float)$r['tds_amount'], 2, '.', ''),
            ]);
        }
        fclose($out); exit;
    }

    // ── Tab 1: Output GST (Commission / Reimbursement Receivables) ───────────

    private function fetchOutputGst(int $orgId, string $fromDate, string $toDate): array
    {
        // tax_codes in DB: CGST_EXCL, CGST_INCL → LIKE 'CGST%'
        //                  SGST_EXCL, SGST_INCL → LIKE 'SGST%'
        //                  IGST_EXCL, IGST_INCL → LIKE 'IGST%'
        //                  TDS_GST, TDS_CNTR, TDS_PROF → tax_type='deduction' (excluded here)
        $sql = "
            SELECT
                b.source_table,
                b.id,
                b.bill_no,
                b.bill_date,
                b.base_amount     AS taxable_value,
                b.net_receivable  AS invoice_value,
                co.company_name,
                co.company_gst,
                ROUND(COALESCE(SUM(
                    CASE WHEN LOWER(COALESCE(tm.tax_type,'')) <> 'deduction'
                         THEN tl.tax_percent ELSE 0 END
                ), 0), 4) AS applicable_rate,
                ROUND(COALESCE(SUM(
                    CASE WHEN UPPER(tm.tax_code) LIKE 'IGST%'
                         THEN tl.tax_amount ELSE 0 END
                ), 0), 2) AS igst,
                ROUND(COALESCE(SUM(
                    CASE WHEN UPPER(tm.tax_code) LIKE 'CGST%'
                         THEN tl.tax_amount ELSE 0 END
                ), 0), 2) AS cgst,
                ROUND(COALESCE(SUM(
                    CASE WHEN UPPER(tm.tax_code) LIKE 'SGST%'
                         THEN tl.tax_amount ELSE 0 END
                ), 0), 2) AS sgst
            FROM (
                SELECT id, bill_no, bill_date, base_amount, net_receivable, company_id, org_id, is_deleted, 'commission' AS source_table FROM commission
                UNION ALL
                SELECT id, reference_no AS bill_no, issue_date AS bill_date, base_amount, net_receivable, company_id, org_id, is_deleted, 'debit_notes' AS source_table FROM debit_notes
            ) b
            LEFT JOIN companies co ON co.id = b.company_id
            LEFT JOIN tax_lines tl
                ON tl.context_table = b.source_table AND tl.context_id = b.id
                AND (tl.is_deleted = 0 OR tl.is_deleted IS NULL)
            LEFT JOIN tax_master tm ON tm.id = tl.tax_master_id
                AND LOWER(COALESCE(tm.tax_type,'')) <> 'deduction'
            WHERE b.org_id = :org_id
              AND b.bill_date BETWEEN :from_date AND :to_date
              AND (b.is_deleted = 0 OR b.is_deleted IS NULL)
            GROUP BY
                b.source_table, b.id, b.bill_no, b.bill_date,
                b.base_amount, b.net_receivable,
                co.company_name, co.company_gst
            ORDER BY b.bill_date, b.bill_no
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['org_id' => $orgId, 'from_date' => $fromDate, 'to_date' => $toDate]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        foreach ($rows as &$row) {
            $row['total_tax']        = (float)$row['igst'] + (float)$row['cgst'] + (float)$row['sgst'];
            $row['place_of_supply']  = $this->stateFromGstin((string)($row['company_gst'] ?? ''));
            $row['invoice_type']     = (strlen(trim((string)($row['company_gst'] ?? ''))) >= 15)
                                        ? 'Regular B2B' : 'Regular B2C';
        }
        unset($row);
        return $rows;
    }

    // ── Tab 2: Input GST (Bills / Expenses Payable) ──────────────────────────

    private function fetchInputGst(int $orgId, string $fromDate, string $toDate): array
    {
        $sql = "
            SELECT
                b.source_table,
                b.id,
                b.bill_no,
                b.bill_date,
                b.base_amount  AS taxable_value,
                b.net_payable  AS invoice_value,
                v.vendor_name,
                v.vendor_gst,
                ROUND(COALESCE(SUM(
                    CASE WHEN LOWER(COALESCE(tm.tax_type,'')) <> 'deduction'
                         THEN tl.tax_percent ELSE 0 END
                ), 0), 4) AS rate,
                ROUND(COALESCE(SUM(
                    CASE WHEN UPPER(tm.tax_code) LIKE 'IGST%'
                         THEN tl.tax_amount ELSE 0 END
                ), 0), 2) AS igst,
                ROUND(COALESCE(SUM(
                    CASE WHEN UPPER(tm.tax_code) LIKE 'CGST%'
                         THEN tl.tax_amount ELSE 0 END
                ), 0), 2) AS cgst,
                ROUND(COALESCE(SUM(
                    CASE WHEN UPPER(tm.tax_code) LIKE 'SGST%'
                         THEN tl.tax_amount ELSE 0 END
                ), 0), 2) AS sgst
            FROM (
                SELECT id, bill_no, bill_date, base_amount, net_payable, vendor_id, org_id, is_deleted, 'bills' AS source_table FROM bills
                UNION ALL
                SELECT id, bill_no, bill_date, base_amount, net_payable, vendor_id, org_id, is_deleted, 'bills_multi_company' AS source_table FROM bills_multi_company
            ) b
            LEFT JOIN vendors v ON v.id = b.vendor_id
            LEFT JOIN tax_lines tl
                ON tl.context_table = b.source_table AND tl.context_id = b.id
                AND (tl.is_deleted = 0 OR tl.is_deleted IS NULL)
            LEFT JOIN tax_master tm ON tm.id = tl.tax_master_id
                AND LOWER(COALESCE(tm.tax_type,'')) <> 'deduction'
            WHERE b.org_id = :org_id
              AND b.bill_date BETWEEN :from_date AND :to_date
              AND (b.is_deleted = 0 OR b.is_deleted IS NULL)
            GROUP BY
                b.source_table, b.id, b.bill_no, b.bill_date,
                b.base_amount, b.net_payable,
                v.vendor_name, v.vendor_gst
            ORDER BY b.bill_date, b.bill_no
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['org_id' => $orgId, 'from_date' => $fromDate, 'to_date' => $toDate]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        foreach ($rows as &$row) {
            $row['total_input_tax'] = (float)$row['igst'] + (float)$row['cgst'] + (float)$row['sgst'];
        }
        unset($row);
        return $rows;
    }

    // ── Tab 3: GST Payable Summary ────────────────────────────────────────────

    private function buildGstSummary(array $outputRows, array $inputRows): array
    {
        $out = ['taxable' => 0.0, 'igst' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0];
        foreach ($outputRows as $r) {
            $out['taxable'] += (float)$r['taxable_value'];
            $out['igst']    += (float)$r['igst'];
            $out['cgst']    += (float)$r['cgst'];
            $out['sgst']    += (float)$r['sgst'];
        }

        $in = ['taxable' => 0.0, 'igst' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0];
        foreach ($inputRows as $r) {
            $in['taxable'] += (float)$r['taxable_value'];
            $in['igst']    += (float)$r['igst'];
            $in['cgst']    += (float)$r['cgst'];
            $in['sgst']    += (float)$r['sgst'];
        }

        $payable = [
            'taxable' => null,
            'igst'    => $out['igst']  - $in['igst'],
            'cgst'    => $out['cgst']  - $in['cgst'],
            'sgst'    => $out['sgst']  - $in['sgst'],
        ];

        return ['output' => $out, 'input' => $in, 'payable' => $payable];
    }

    // ── Tab 4: TDS Deducted (from Commission) ─────────────────────────────────

    private function fetchTdsDeducted(int $orgId, string $fromDate, string $toDate): array
    {
        // TDS codes: TDS_GST (on GST invoices), TDS_CNTR (contractor), TDS_PROF (professional)
        $sql = "
            SELECT
                c.bill_date,
                c.bill_no,
                co.company_name,
                co.company_pan,
                tl.taxable_amount  AS tds_base,
                tl.tax_amount      AS tds_amount,
                tl.tax_percent     AS tds_rate,
                tm.tax_name        AS tds_nature,
                tm.tax_code        AS tds_code,
                tr.rate_label      AS tds_rate_label
            FROM tax_lines tl
            JOIN tax_master tm ON tm.id = tl.tax_master_id
                AND LOWER(tm.tax_type) = 'deduction'
            LEFT JOIN tax_rate_master tr ON tr.id = tl.tax_rate_id
            JOIN commission c ON tl.context_table = 'commission' AND c.id = tl.context_id
            JOIN companies co ON co.id = c.company_id
            WHERE (tl.is_deleted = 0 OR tl.is_deleted IS NULL)
              AND c.org_id = :org_id
              AND c.bill_date BETWEEN :from_date AND :to_date
              AND (c.is_deleted = 0 OR c.is_deleted IS NULL)
            ORDER BY c.bill_date DESC, c.bill_no, tm.tax_code
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['org_id' => $orgId, 'from_date' => $fromDate, 'to_date' => $toDate]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    // ── Tab 5: TDS Payable (from Bills) ──────────────────────────────────────

    private function fetchTdsPayable(int $orgId, string $fromDate, string $toDate): array
    {
        // TDS codes: TDS_GST (on GST invoices), TDS_CNTR (contractor), TDS_PROF (professional)
        $sql = "
            SELECT
                v.vendor_name      AS deductee_name,
                v.vendor_pan       AS pan,
                b.bill_date        AS deduction_date,
                b.bill_no,
                tl.taxable_amount  AS tds_base,
                tm.tax_name        AS nature_of_payment,
                tm.tax_code        AS tds_code,
                tr.rate_label      AS tds_rate_label,
                tl.tax_percent     AS tds_rate,
                tl.tax_amount      AS tds_amount
            FROM tax_lines tl
            JOIN tax_master tm ON tm.id = tl.tax_master_id
                AND LOWER(tm.tax_type) = 'deduction'
            LEFT JOIN tax_rate_master tr ON tr.id = tl.tax_rate_id
            JOIN (
                SELECT id, bill_no, bill_date, vendor_id, org_id, is_deleted, 'bills' AS source_table FROM bills
                UNION ALL
                SELECT id, bill_no, bill_date, vendor_id, org_id, is_deleted, 'bills_multi_company' AS source_table FROM bills_multi_company
            ) b ON tl.context_table = b.source_table AND b.id = tl.context_id
            JOIN vendors v ON v.id = b.vendor_id
            WHERE (tl.is_deleted = 0 OR tl.is_deleted IS NULL)
              AND b.org_id = :org_id
              AND b.bill_date BETWEEN :from_date AND :to_date
              AND (b.is_deleted = 0 OR b.is_deleted IS NULL)
            ORDER BY b.bill_date DESC, v.vendor_name, tm.tax_code
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['org_id' => $orgId, 'from_date' => $fromDate, 'to_date' => $toDate]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function stateFromGstin(string $gstin): string
    {
        $gstin = trim($gstin);
        if (strlen($gstin) < 2) return '';
        $code = (int) substr($gstin, 0, 2);
        $name = self::$STATE_MAP[$code] ?? null;
        if ($name === null) return $code > 0 ? sprintf('%02d', $code) : '';
        return sprintf('%02d-%s', $code, $name);
    }
}
