<?php

require_once __DIR__ . '/../Core/AutoCrudController.php';
require_once __DIR__ . '/../Core/Database.php';

class PaymentsController extends AutoCrudController
{
    private PDO $db;

    public function __construct()
    {
        parent::__construct('Payments');
        $this->db = Database::getInstance()->getConnection();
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
        if ($sourceTable !== '' && $sourceId > 0) {
            $meta = $this->paymentSourceMetaFor($sourceTable);
            if ($meta) {
                $record = $this->fetchPayableRecord($sourceTable, $sourceId, $meta);
                if ($record) {
                    $foreignKey = $meta['payment_fk'] ?? null;
                    if ($foreignKey === 'bill_id') {
                        $data['bill_id'] = $sourceId;
                    } elseif ($foreignKey === 'purchase_id') {
                        $data['purchase_id'] = $sourceId;
                    }
                    if (!empty($record['vendor_id'])) {
                        $data['vendor_id'] = (int) $record['vendor_id'];
                    }
                    if (!empty($record['amount'])) {
                        $data['amount'] = number_format((float) $record['amount'], 2, '.', '');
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
        if (!isset($data['payment_type'])) {
            $defaultMeta = $this->paymentSourceMetaFor('bills');
            if ($defaultMeta && !empty($defaultMeta['default_payment_type'])) {
                $data['payment_type'] = $defaultMeta['default_payment_type'];
            }
        }
        return $data;
    }

    private function fetchPayableRecord(string $table, int $id, array $meta): ?array
    {
        $allowedTables = ['bills', 'purchases'];
        if (!in_array($table, $allowedTables, true)) {
            return null;
        }
        $vendorColumn = $meta['vendor_field'] ?? 'vendor_id';
        $legacyVendor = $meta['vendor_fallback_field'] ?? null;
        $amountColumn = $meta['amount_field'] ?? '';
        $columns = ['id', '`' . $vendorColumn . '` AS vendor_primary'];
        if ($legacyVendor) {
            $columns[] = '`' . $legacyVendor . '` AS vendor_fallback';
        }
        if ($amountColumn !== '') {
            $columns[] = '`' . $amountColumn . '` AS payable_amount';
        }
        $sql = 'SELECT ' . implode(',', $columns) . ' FROM ' . $table . ' WHERE id = :id';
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
        return $row;
    }
}
