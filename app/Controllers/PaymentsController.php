<?php

require_once __DIR__ . '/../Core/AutoCrudController.php';
require_once __DIR__ . '/../Core/Database.php';

class PaymentsController extends AutoCrudController
{
    private PDO $db;

    public function __construct(string $model = 'Payments')
    {
        parent::__construct($model);
        $this->db = Database::getInstance()->getConnection();
    }

    public function billOptions(): void
    {
        if (!AccessControl::can($this->table, 'create')) {
            $this->renderJson(['error' => 'Access denied'], 403);
            return;
        }

        $context = strtolower((string) ($_GET['context'] ?? 'vendor_bill'));
        $direction = strtolower((string) ($_GET['payment_direction'] ?? ''));
        $selectedId = (int) ($_GET['selected'] ?? 0);

        try {
            if ($context === 'commission_receivable') {
                $options = $this->commissionBillOptions($selectedId, $direction);
            } elseif ($context === 'bills_multi_company') {
                $options = $this->billsMultiCompanyOptions($selectedId, $direction);
            } else {
                $options = $this->vendorBillOptions($selectedId, $direction);
            }
            $this->renderJson([
                'context' => $context,
                'payment_direction' => $direction,
                'options' => $options,
            ]);
        } catch (\Throwable $e) {
            $this->renderJson(['error' => 'Unable to load bills'], 500);
        }
    }

    public function create()
    {
        if (!AccessControl::can($this->table, 'create')) {
            http_response_code(403);
            $php_errormsg = '<div class="alert alert-danger m-4">Access denied to this action.</div>';
            $this->render('layout', ['content' => $php_errormsg]);
            exit;
        }
        $prefill = $this->resolvePrefillData();
        $form = FormBuilder::build($this->schema, $prefill);
        $form .= $this->extraFormScript();
        if ($this->shouldUseModalForms() && $this->isModalRequest()) {
            echo $form;
            return;
        }
        $this->render('layout', ['content' => $form]);
    }

    private function resolvePrefillData(): array
    {
        $data = [];
        $data['payment_date'] = date('Y-m-d');
        $sourceTable = isset($_GET['source_table']) ? strtolower((string) $_GET['source_table']) : '';
        $sourceId = (int) ($_GET['source_id'] ?? 0);
        $meta = null;
        if ($sourceTable !== '' && $sourceId > 0) {
            $meta = $this->paymentSourceMetaFor($sourceTable);
            if ($meta) {
                $record = $this->fetchPayableRecord($sourceTable, $sourceId, $meta);
                if ($record) {
                    $foreignKey = $meta['payment_fk'] ?? null;
                    if ($foreignKey === 'bill_id') {
                        $data['bill_id'] = $sourceId;
                    } elseif ($foreignKey === 'debit_note_id') {
                        $data['debit_note_id'] = $sourceId;
                    }
                    if (!empty($record['vendor_id'])) {
                        $data['vendor_id'] = (int) $record['vendor_id'];
                    }
                    if (!empty($record['amount'])) {
                        $data['amount'] = number_format((float) $record['amount'], 2, '.', '');
                    }
                    if (!empty($record['company_id'])) {
                        $data['company_id'] = (int) $record['company_id'];
                    }
                    if (isset($record['intercompany_amount'])) {
                        $data['intercompany_amount'] = number_format((float) $record['intercompany_amount'], 2, '.', '');
                    }
                    if (!empty($meta['default_payment_type'])) {
                        $data['payment_type'] = $meta['default_payment_type'];
                    }
                }
            }
        }

        $directVendor = (int) ($_GET['vendor_id'] ?? 0);
        if ($directVendor > 0 && empty($data['vendor_id'])) {
            $data['vendor_id'] = $directVendor;
        }
        if (!empty($_GET['amount']) && empty($data['amount'])) {
            $data['amount'] = number_format((float) $_GET['amount'], 2, '.', '');
        }
        $commissionId = (int) ($_GET['commission_id'] ?? 0);
        if ($commissionId > 0 && !array_key_exists('commission_id', $data)) {
            $data['commission_id']  = $commissionId;
            $data['receipt_source'] = 'bills_receivable';
        }
        $debitNoteId = (int) ($_GET['debit_note_id'] ?? 0);
        if ($debitNoteId > 0 && !array_key_exists('debit_note_id', $data)) {
            $data['debit_note_id']  = $debitNoteId;
            $data['receipt_source'] = 'reimbursement';
        }
        if (!isset($data['payment_type'])) {
            $defaultMeta = $this->paymentSourceMetaFor('bills');
            if ($defaultMeta && !empty($defaultMeta['default_payment_type'])) {
                $data['payment_type'] = $defaultMeta['default_payment_type'];
            }
        }

        $contextDefaults = $this->resolvePaymentContextDefaults($meta);
        foreach ($contextDefaults as $field => $value) {
            if ($value === null) {
                continue;
            }
            if (!array_key_exists($field, $data) || $data[$field] === '' || $data[$field] === null) {
                $data[$field] = $value;
            }
        }

        return $data;
    }

    private function vendorBillOptions(int $selectedId = 0, string $direction = ''): array
    {
        $orgId = $this->currentOrgId();
        if ($orgId <= 0) {
            return [];
        }

        $conditions = [];
        $params = ['org_id' => $orgId];
        if ($selectedId > 0) {
            $conditions[] = 'b.id = :selected_id';
            $params['selected_id'] = $selectedId;
        }

                $sql = 'SELECT b.id, b.bill_no, b.net_payable, b.payment_status, v.vendor_name, cmp.company_name
                FROM bills b
                LEFT JOIN vendors v ON v.id = b.vendor_id
                LEFT JOIN companies cmp ON cmp.id = b.company_id
                WHERE b.org_id = :org_id
                  AND (b.is_deleted = 0 OR b.is_deleted IS NULL)
                  AND (b.status = 1 OR b.status IS NULL)
                  AND (
                        b.payment_status IN (\'pending\', \'partial\', \'overdue\')
                        ' . (!empty($conditions) ? ' OR ' . implode(' OR ', $conditions) : '') . '
                  )
                ORDER BY b.due_date ASC, b.id DESC
                LIMIT 50';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return array_map(function (array $row): array {
            $vendor = trim((string) ($row['vendor_name'] ?? ''));
            $company = trim((string) ($row['company_name'] ?? ''));
            $party = $vendor !== '' ? $vendor : $company;
            return [
                'value' => (int) $row['id'],
                'label' => $this->formatDocumentLabel(
                    (string) ($row['bill_no'] ?? ''),
                    $party,
                    (float) ($row['net_payable'] ?? 0),
                    (string) ($row['payment_status'] ?? '')
                ),
            ];
        }, $rows);
    }

    protected function billsMultiCompanyOptions(int $selectedId = 0, string $direction = ''): array
    {
        $orgId = $this->currentOrgId();
        if ($orgId <= 0) {
            return [];
        }

        $params = ['org_id' => $orgId];
        $selectedClause = '';
        if ($selectedId > 0) {
            $selectedClause = ' OR b.id = :selected_id';
            $params['selected_id'] = $selectedId;
        }

                $sql = 'SELECT b.id, b.bill_no, b.net_payable, b.payment_status, v.vendor_name
                FROM bills_multi_company b
                LEFT JOIN vendors v ON v.id = b.vendor_id
                WHERE b.org_id = :org_id
                  AND (b.is_deleted = 0 OR b.is_deleted IS NULL)
                  AND (b.status = 1 OR b.status IS NULL)
                  AND (
                        b.payment_status IN (\'pending\', \'partial\', \'overdue\')
                        ' . $selectedClause . '
                  )
                ORDER BY b.id DESC
                LIMIT 50';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return array_map(function (array $row): array {
            return [
                'value' => (int) $row['id'],
                'label' => $this->formatDocumentLabel(
                    (string) ($row['bill_no'] ?? ''),
                    (string) ($row['vendor_name'] ?? ''),
                    (float) ($row['net_payable'] ?? 0),
                    (string) ($row['payment_status'] ?? '')
                ),
            ];
        }, $rows);
    }

    protected function commissionBillOptions(int $selectedId = 0, string $direction = ''): array
    {
        $orgId = $this->currentOrgId();
        if ($orgId <= 0) {
            return [];
        }

        $params = ['org_id' => $orgId];
        $selectedClause = '';
        if ($selectedId > 0) {
            $selectedClause = ' OR c.id = :selected_id';
            $params['selected_id'] = $selectedId;
        }

                $sql = 'SELECT c.id, c.bill_no, c.net_receivable, c.payment_status, cmp.company_name
                FROM commission c
                LEFT JOIN companies cmp ON cmp.id = c.company_id
                WHERE c.org_id = :org_id
                  AND (c.is_deleted = 0 OR c.is_deleted IS NULL)
                  AND (c.status = 1 OR c.status IS NULL)
                  AND (
                        c.payment_status IN (\'pending\', \'partial\', \'overdue\')
                        ' . $selectedClause . '
                  )
                ORDER BY c.due_date ASC, c.id DESC
                LIMIT 50';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return array_map(function (array $row): array {
            return [
                'value' => (int) $row['id'],
                'label' => $this->formatDocumentLabel(
                    (string) ($row['bill_no'] ?? ''),
                    (string) ($row['company_name'] ?? ''),
                    (float) ($row['net_receivable'] ?? 0),
                    (string) ($row['payment_status'] ?? '')
                ),
            ];
        }, $rows);
    }

    private function formatDocumentLabel(string $billNo, string $party, float $amount, string $status): string
    {
        $parts = [];
        if ($billNo !== '') {
            $parts[] = '#' . $billNo;
        }
        if (trim($party) !== '') {
            $parts[] = trim($party);
        }
        $parts[] = '₹ ' . number_format($amount, 2);
        if ($status !== '') {
            $parts[] = ucfirst($status);
        }
        return implode(' • ', $parts);
    }

    protected function renderJson(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode($payload);
        exit;
    }

    private function fetchPayableRecord(string $table, int $id, array $meta): ?array
    {
        $allowedTables = ['bills', 'bills_multi_company', 'debit_notes'];
        if (!in_array($table, $allowedTables, true)) {
            return null;
        }
        $tableName = $meta['table'] ?? $table;
        $vendorColumn = array_key_exists('vendor_field', $meta) ? $meta['vendor_field'] : 'vendor_id';
        if ($vendorColumn && !$this->relationHasColumn($tableName, $vendorColumn)) {
            $vendorColumn = $this->relationHasColumn($tableName, 'vendor_id') ? 'vendor_id' : null;
        }
        $legacyVendor = $meta['vendor_fallback_field'] ?? null;
        if ($legacyVendor && !$this->relationHasColumn($tableName, $legacyVendor)) {
            $legacyVendor = null;
        }
        $amountColumn = $meta['amount_field'] ?? '';
        if ($amountColumn !== '' && !$this->relationHasColumn($tableName, $amountColumn)) {
            $amountColumn = '';
        }
        $counterpartyField = $meta['counterparty_field'] ?? null;
        if ($counterpartyField && !$this->relationHasColumn($tableName, $counterpartyField)) {
            $counterpartyField = null;
        }
        $intercompanyAmountField = $meta['intercompany_amount_field'] ?? null;
        if ($intercompanyAmountField && !$this->relationHasColumn($tableName, $intercompanyAmountField)) {
            $intercompanyAmountField = null;
        }
        $columns = ['id'];
        if ($vendorColumn) {
            $columns[] = '`' . $vendorColumn . '` AS vendor_primary';
        }
        if ($legacyVendor) {
            $columns[] = '`' . $legacyVendor . '` AS vendor_fallback';
        }
        if ($amountColumn !== '') {
            $columns[] = '`' . $amountColumn . '` AS payable_amount';
        }
        if ($counterpartyField) {
            $columns[] = '`' . $counterpartyField . '` AS company_id';
        } elseif ($this->relationHasColumn($tableName, 'company_id')) {
            $columns[] = '`company_id`';
        }
        if ($intercompanyAmountField) {
            $columns[] = '`' . $intercompanyAmountField . '` AS intercompany_amount';
        }
        $sql = 'SELECT ' . implode(',', $columns) . ' FROM ' . $tableName . ' WHERE id = :id';
        if ($this->relationHasColumn($table, 'is_deleted')) {
            $sql .= ' AND (is_deleted = 0 OR is_deleted IS NULL)';
        }
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        $vendorId = (int) ($row['vendor_primary'] ?? 0);
        if ($vendorId <= 0 && $legacyVendor) {
            $vendorId = (int) ($row['vendor_fallback'] ?? 0);
        }
        if ($vendorId > 0) {
            $row['vendor_id'] = $vendorId;
        }
        if (isset($row['payable_amount'])) {
            $row['amount'] = (float) $row['payable_amount'];
        }
        if (isset($row['intercompany_amount'])) {
            $row['intercompany_amount'] = (float) $row['intercompany_amount'];
        }
        return $row;
    }

    private function resolvePaymentContextDefaults(?array $meta): array
    {
        $meta = $meta ?? [];
        $schema = $this->loadSchemaByModel('payments') ?: [];
        $directionOptions = $this->schemaOptionsForField($schema, 'payment_direction', [
            'outgoing' => 'Outgoing (Paid)',
            'incoming' => 'Incoming (Received)'
        ]);
        $directionDefault = $this->schemaDefaultForField(
            $schema,
            'payment_direction',
            $directionOptions,
            $meta['default_payment_direction'] ?? 'outgoing'
        );
        $settlementOptions = $this->schemaOptionsForField($schema, 'settlement_for', [
            'vendor_bill' => 'Vendor Bill',
            'purchase' => 'Purchase',
            'intercompany_debit_note' => 'Inter-Company Debit Note',
            'advance' => 'Advance'
        ]);
        $settlementDefault = $this->schemaDefaultForField(
            $schema,
            'settlement_for',
            $settlementOptions,
            $meta['default_settlement_for'] ?? 'vendor_bill'
        );
        $counterpartyOptions = $this->schemaOptionsForField($schema, 'counterparty_type', [
            'vendor' => 'Vendor',
            'intercompany' => 'Inter-Company'
        ]);
        $counterpartyDefault = $this->schemaDefaultForField(
            $schema,
            'counterparty_type',
            $counterpartyOptions,
            $meta['default_counterparty_type'] ?? 'vendor'
        );

        return [
            'payment_direction' => $directionDefault,
            'settlement_for' => $settlementDefault,
            'counterparty_type' => $counterpartyDefault,
        ];
    }
}
