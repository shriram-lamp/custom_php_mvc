<?php

require_once __DIR__ . '/../Core/Controller.php';
require_once __DIR__ . '/../Core/Database.php';

class GstrController extends Controller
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
        $this->b2cl();
    }

    public function b2cl(): void
    {
        $orgId = $this->currentOrgId();

        // Default: current financial year
        $m = (int) date('n');
        $y = (int) date('Y');
        $fyStart = $m >= 4 ? $y : $y - 1;

        $fromDate = $_GET['from_date'] ?? ($fyStart . '-04-01');
        $toDate   = $_GET['to_date']   ?? date('Y-m-d');

        $rows    = $this->fetchRows($orgId, $fromDate, $toDate);
        $summary = $this->buildSummary($rows);

        if (!empty($_GET['export']) && $_GET['export'] === 'csv') {
            $this->exportCsv($rows, $fromDate, $toDate);
            return;
        }

        $content = $this->renderView('gstr/b2cl', [
            'rows'     => $rows,
            'summary'  => $summary,
            'fromDate' => $fromDate,
            'toDate'   => $toDate,
        ]);
        $this->render('layout', ['content' => $content]);
    }

    private function exportCsv(array $rows, string $fromDate, string $toDate): void
    {
        $filename = 'GSTR1_B2CL_' . str_replace('-', '', $fromDate) . '_' . str_replace('-', '', $toDate) . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-cache');
        $out = fopen('php://output', 'w');
        fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF)); // UTF-8 BOM for Excel
        fputcsv($out, [
            'Invoice Number', 'Invoice Date', 'Invoice Value', 'Place Of Supply',
            'Applicable % of Tax Rate', 'Rate', 'Taxable Value', 'Cess Amount', 'E-Commerce GSTIN',
        ]);
        foreach ($rows as $r) {
            $rate = (float) ($r['applicable_rate'] ?? 0);
            fputcsv($out, [
                $r['bill_no']           ?? '',
                $r['bill_date']         ?? '',
                number_format((float) ($r['invoice_value']  ?? 0), 2, '.', ''),
                $r['place_of_supply']   ?? '',
                $rate > 0 ? number_format($rate, 2, '.', '') : '',
                $rate > 0 ? number_format($rate, 2, '.', '') : '',
                number_format((float) ($r['taxable_value'] ?? 0), 2, '.', ''),
                number_format((float) ($r['cess_amount']   ?? 0), 2, '.', ''),
                '',
            ]);
        }
        fclose($out);
        exit;
    }

    private function fetchRows(int $orgId, string $fromDate, string $toDate): array
    {
        $sql = "
            SELECT
                c.id,
                c.bill_no,
                c.bill_date,
                c.base_amount     AS taxable_value,
                c.tax_total,
                c.net_receivable  AS invoice_value,
                co.company_name,
                co.company_gst,
                ROUND(COALESCE(
                    SUM(CASE WHEN LOWER(COALESCE(tm.tax_type,'')) NOT IN ('deduction','cess') THEN tl.tax_percent ELSE 0 END)
                , 0), 4) AS applicable_rate,
                ROUND(COALESCE(
                    SUM(CASE WHEN LOWER(COALESCE(tm.tax_type,'')) = 'cess' THEN tl.tax_amount ELSE 0 END)
                , 0), 2)  AS cess_amount
            FROM commission c
            LEFT JOIN companies co ON co.id = c.company_id
            LEFT JOIN tax_lines tl
                ON tl.context_table = 'commission'
                AND tl.context_id = c.id
                AND (tl.is_deleted = 0 OR tl.is_deleted IS NULL)
            LEFT JOIN tax_master tm ON tm.id = tl.tax_master_id
            WHERE c.org_id    = :org_id
              AND c.bill_date BETWEEN :from_date AND :to_date
              AND (c.is_deleted = 0 OR c.is_deleted IS NULL)
              AND c.status = 1
            GROUP BY
                c.id, c.bill_no, c.bill_date,
                c.base_amount, c.tax_total, c.net_receivable,
                co.company_name, co.company_gst
            ORDER BY c.bill_date, c.bill_no
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['org_id' => $orgId, 'from_date' => $fromDate, 'to_date' => $toDate]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        foreach ($rows as &$row) {
            $row['place_of_supply'] = $this->stateFromGstin((string) ($row['company_gst'] ?? ''));
        }
        unset($row);

        return $rows;
    }

    private function buildSummary(array $rows): array
    {
        $count        = count($rows);
        $invoiceTotal = 0.0;
        $taxableTotal = 0.0;
        $cessTotal    = 0.0;
        foreach ($rows as $r) {
            $invoiceTotal += (float) ($r['invoice_value'] ?? 0);
            $taxableTotal += (float) ($r['taxable_value'] ?? 0);
            $cessTotal    += (float) ($r['cess_amount']   ?? 0);
        }
        return compact('count', 'invoiceTotal', 'taxableTotal', 'cessTotal');
    }

    private function stateFromGstin(string $gstin): string
    {
        $gstin = trim($gstin);
        if (strlen($gstin) < 2) {
            return '';
        }
        $code = (int) substr($gstin, 0, 2);
        $name = self::$STATE_MAP[$code] ?? null;
        if ($name === null) {
            return $code > 0 ? sprintf('%02d', $code) : '';
        }
        return sprintf('%02d-%s', $code, $name);
    }
}
