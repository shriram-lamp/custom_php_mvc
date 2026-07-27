<?php

require_once __DIR__ . '/../Core/AutoCrudController.php';

class CommissionController extends AutoCrudController
{
    public function __construct()
    {
        parent::__construct('Commission');
    }

    protected function buildReceiptLink(array $row): ?string
    {
        $id = (int) ($row['id'] ?? 0);
        return $id > 0 ? '?model=receipts&action=create&commission_id=' . $id : null;
    }

    public function show($id)
    {
        if (!AccessControl::can($this->table, 'show')) {
            http_response_code(403);
            $content = '<div class="alert alert-danger m-4">Access denied to this action.</div>';
            $this->render('layout', ['content' => $content]);
            return;
        }

        $record = $this->fetchRecordById((int) $id);
        if (!$record) {
            http_response_code(404);
            $content = '<div class="alert alert-warning m-4">Record not found.</div>';
            $this->render('layout', ['content' => $content]);
            return;
        }

        $content = $this->renderView('commission/invoice', $this->buildInvoicePayload($record));

        if ($this->shouldUseModalForms() && $this->isModalRequest()) {
            echo $content;
            return;
        }

        $this->render('layout', ['content' => $content]);
    }

    public function salesReport(): void
    {
        if (!AccessControl::can($this->table, 'salesReport')) {
            http_response_code(403);
            $content = '<div class="alert alert-danger m-4">Access denied to this action.</div>';
            $this->render('layout', ['content' => $content]);
            return;
        }

        [$fromDate, $toDate] = $this->resolveDateRange();
        $rows = $this->fetchSalesReportRows($fromDate, $toDate);

        $content = $this->renderView('commission/sales_report', [
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'rows' => $rows,
        ]);

        $this->render('layout', ['content' => $content]);
    }

    private function fetchSalesReportRows(string $fromDate, string $toDate): array
    {
        $params = [
            'from_date' => $fromDate,
            'to_date' => $toDate,
        ];

        $where = ['c.bill_date BETWEEN :from_date AND :to_date'];
        $orgId = (int) ($this->resolveActiveOrgId() ?? 0);
        if ($orgId > 0) {
            $where[] = 'c.org_id = :org_id';
            $params['org_id'] = $orgId;
        }

        $sql = 'SELECT c.id, c.bill_date, c.bill_no, c.description, c.base_amount, c.tax_total, c.net_receivable, '
            . 'co.company_name, co.company_gst, '
            . 'mc_org.state AS org_state, mc_cmp.state AS company_state '
            . 'FROM commission c '
            . 'LEFT JOIN companies co ON co.id = c.company_id '
            . 'LEFT JOIN organisations o ON o.id = c.org_id '
            . 'LEFT JOIN master_city mc_org ON mc_org.id = o.firm_city '
            . 'LEFT JOIN master_city mc_cmp ON mc_cmp.id = co.company_city '
            . 'WHERE ' . implode(' AND ', $where) . ' '
            . 'ORDER BY c.bill_date ASC, c.id ASC';

        $stmt = $this->model->db->prepare($sql);
        $stmt->execute($params);
        $records = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if (empty($records)) {
            return [];
        }

        $ids = array_values(array_unique(array_map(function ($row) {
            return (int) ($row['id'] ?? 0);
        }, $records)));
        $taxMap = $this->fetchTaxBreakdownByCommissionIds($ids);

        $rows = [];
        foreach ($records as $record) {
            $id = (int) ($record['id'] ?? 0);
            $baseAmount = (float) ($record['base_amount'] ?? 0);
            $taxTotal = (float) ($record['tax_total'] ?? 0);
            $netReceivable = (float) ($record['net_receivable'] ?? ($baseAmount + $taxTotal));
            $tax = $taxMap[$id] ?? [
                'excluded' => 0.0,
                'included' => 0.0,
                'deduction' => 0.0,
                'igst18' => 0.0,
                'rate_5' => 0.0,
                'rate_12' => 0.0,
                'rate_18' => 0.0,
                'rate_9' => 0.0,
            ];

            $voucherNo = (string) ($record['bill_no'] ?? '');
            $narration = trim((string) ($record['description'] ?? ''));
            $particular = trim((string) ($record['company_name'] ?? ''));
            if ($particular === '') {
                $particular = 'Commission Receivable';
            }
            if ($narration !== '') {
                $particular .= ' - ' . $narration;
            }

            $isHyd = stripos($voucherNo, 'HYD') !== false;
            if (!$isHyd) {
                $orgState = strtolower(trim((string) ($record['org_state'] ?? '')));
                $companyState = strtolower(trim((string) ($record['company_state'] ?? '')));
                $isHyd = ($orgState === 'telangana' || $companyState === 'telangana');
            }

            $roundDelta = round(round($netReceivable, 0) - $netReceivable, 2);
            $roundNature = $roundDelta >= 0 ? 'Cr' : 'Dr';

            $rows[] = [
                'date' => (string) ($record['bill_date'] ?? ''),
                'particulars' => $particular,
                'voucher_type' => 'Sales',
                'voucher_no' => $voucherNo,
                'gstin' => (string) ($record['company_gst'] ?? ''),
                'narration' => $narration,
                'gross_total' => $netReceivable,
                'commission_income_hyd' => $isHyd ? $baseAmount : 0.0,
                'output_cgst_hyd' => $isHyd ? (float) ($tax['rate_9'] ?? 0) : 0.0,
                'output_sgst_hyd' => $isHyd ? (float) ($tax['rate_9'] ?? 0) : 0.0,
                'round_off_value' => abs($roundDelta),
                'round_off_nature' => $roundNature,
                'commission_nagpur' => $isHyd ? 0.0 : $baseAmount,
                'output_cgst_nagpur' => $isHyd ? 0.0 : (float) ($tax['rate_9'] ?? 0),
                'output_sgst_nagpur' => $isHyd ? 0.0 : (float) ($tax['rate_9'] ?? 0),
                'expense_reimbursement_hyd_18' => (float) ($tax['deduction'] ?? 0),
                'trading_sales_5' => ((float) ($tax['rate_5'] ?? 0) > 0) ? $baseAmount : 0.0,
                'trading_sales_12' => ((float) ($tax['rate_12'] ?? 0) > 0) ? $baseAmount : 0.0,
                'trading_sales_18' => ((float) ($tax['rate_18'] ?? 0) > 0) ? $baseAmount : 0.0,
                'igst_output_mh' => (float) ($tax['igst18'] ?? 0),
            ];
        }

        return $rows;
    }

    private function fetchTaxBreakdownByCommissionIds(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids), function ($id) {
            return $id > 0;
        }));
        if (empty($ids)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = 'SELECT tl.context_id,
                       SUM(CASE WHEN tm.tax_type = "excluded" THEN tl.tax_amount ELSE 0 END) AS excluded_tax,
                       SUM(CASE WHEN tm.tax_type = "included" THEN tl.tax_amount ELSE 0 END) AS included_tax,
                       SUM(CASE WHEN tm.tax_type = "deduction" THEN tl.tax_amount ELSE 0 END) AS deduction_tax,
                       SUM(CASE WHEN ABS(COALESCE(trm.tax_rate, 0) - 5) < 0.001 THEN tl.tax_amount ELSE 0 END) AS tax_rate_5,
                       SUM(CASE WHEN ABS(COALESCE(trm.tax_rate, 0) - 9) < 0.001 THEN tl.tax_amount ELSE 0 END) AS tax_rate_9,
                       SUM(CASE WHEN ABS(COALESCE(trm.tax_rate, 0) - 12) < 0.001 THEN tl.tax_amount ELSE 0 END) AS tax_rate_12,
                       SUM(CASE WHEN ABS(COALESCE(trm.tax_rate, 0) - 18) < 0.001 THEN tl.tax_amount ELSE 0 END) AS tax_rate_18,
                       SUM(CASE WHEN ABS(COALESCE(trm.tax_rate, 0) - 18) < 0.001
                                 AND LOWER(COALESCE(tm.tax_name, "")) LIKE "%igst%"
                                THEN tl.tax_amount ELSE 0 END) AS igst_18
                FROM tax_lines tl
                LEFT JOIN tax_master tm ON tm.id = tl.tax_master_id
                LEFT JOIN tax_rate_master trm ON trm.id = tl.tax_rate_id
                WHERE tl.context_table = "commission"
                  AND tl.context_id IN (' . $placeholders . ')
                  AND (tl.is_deleted = 0 OR tl.is_deleted IS NULL)
                GROUP BY tl.context_id';

        $stmt = $this->model->db->prepare($sql);
        $stmt->execute($ids);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $result = [];
        foreach ($rows as $row) {
            $id = (int) ($row['context_id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $result[$id] = [
                'excluded' => (float) ($row['excluded_tax'] ?? 0),
                'included' => (float) ($row['included_tax'] ?? 0),
                'deduction' => (float) ($row['deduction_tax'] ?? 0),
                'rate_5' => (float) ($row['tax_rate_5'] ?? 0),
                'rate_9' => (float) ($row['tax_rate_9'] ?? 0),
                'rate_12' => (float) ($row['tax_rate_12'] ?? 0),
                'rate_18' => (float) ($row['tax_rate_18'] ?? 0),
                'igst18' => (float) ($row['igst_18'] ?? 0),
            ];
        }

        return $result;
    }

    private function resolveDateRange(): array
    {
        $today = date('Y-m-d');
        $currentYear = (int) date('Y');
        $currentMonth = (int) date('n');
        $fyStartYear = $currentMonth >= 4 ? $currentYear : $currentYear - 1;
        $defaultFrom = sprintf('%04d-04-01', $fyStartYear);
        $defaultFyEnd = sprintf('%04d-03-31', $fyStartYear + 1);
        $defaultTo = $today > $defaultFyEnd ? $defaultFyEnd : $today;

        $fromInput = (string) ($_GET['from_date'] ?? $defaultFrom);
        $toInput = (string) ($_GET['to_date'] ?? $defaultTo);

        $fromDate = $this->normalizeDate($fromInput, $defaultFrom);
        $toDate = $this->normalizeDate($toInput, $defaultTo);

        if ($fromDate > $toDate) {
            [$fromDate, $toDate] = [$toDate, $fromDate];
        }
        if ($toDate > $defaultFyEnd) {
            $toDate = $defaultFyEnd;
        }
        if ($toDate > $today) {
            $toDate = $today;
        }

        return [$fromDate, $toDate];
    }

    private function normalizeDate(string $value, string $fallback): string
    {
        $dt = \DateTime::createFromFormat('Y-m-d', $value);
        if ($dt && $dt->format('Y-m-d') === $value) {
            return $value;
        }
        return $fallback;
    }

    private function buildInvoicePayload(array $record): array
    {
        $org = $this->findById('organisations', (int) ($record['org_id'] ?? 0));
        $company = $this->findById('companies', (int) ($record['company_id'] ?? 0));
        $head = $this->findById('receivable_heads', (int) ($record['receivable_head_id'] ?? 0));

        $baseAmount = (float) ($record['base_amount'] ?? 0);
        $taxTotal = (float) ($record['tax_total'] ?? 0);
        $netReceivable = (float) ($record['net_receivable'] ?? ($baseAmount + $taxTotal));

        return [
            'record' => $record,
            'organisation' => $org,
            'company' => $company,
            'receivableHead' => $head,
            'baseAmount' => $baseAmount,
            'taxTotal' => $taxTotal,
            'netReceivable' => $netReceivable,
        ];
    }

    private function findById(string $table, int $id): array
    {
        if ($id <= 0) {
            return [];
        }

        $stmt = $this->model->db->prepare('SELECT * FROM `' . $table . '` WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: [];
    }
}
