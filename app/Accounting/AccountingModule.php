<?php

require_once __DIR__ . '/../Core/SchemaToMigration.php';
require_once __DIR__ . '/../Core/Database.php';

class AccountingModule
{
    public static function migrate(): void
    {
        foreach (self::schemas() as $schema) {
            SchemaToMigration::migrateSchema($schema);
        }
        self::seedDefaults();
    }

    private static function schemas(): array
    {
        return [
            [
                'module' => 'account_groups',
                'table' => 'account_groups',
                'fields' => [
                    'id' => ['type' => 'int', 'auto_increment' => true, 'primary' => true],
                    'org_id' => ['type' => 'int'],
                    'name' => ['type' => 'varchar', 'length' => 255],
                    'code' => ['type' => 'varchar', 'length' => 50],
                    'parent_group_id' => ['type' => 'int', 'default' => 0],
                    'tally_group_name' => ['type' => 'varchar', 'length' => 255],
                    'status' => ['type' => 'int', 'default' => 1],
                    'created' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP'],
                    'updated' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP', 'on_update' => 'CURRENT_TIMESTAMP'],
                    'createdby' => ['type' => 'int'],
                    'updatedby' => ['type' => 'int'],
                ],
            ],
            [
                'module' => 'accounts',
                'table' => 'accounts',
                'fields' => [
                    'id' => ['type' => 'int', 'auto_increment' => true, 'primary' => true],
                    'org_id' => ['type' => 'int'],
                    'account_group_id' => ['type' => 'int'],
                    'parent_account_id' => ['type' => 'int', 'default' => 0],
                    'module' => ['type' => 'varchar', 'length' => 100, 'nullable' => true],
                    'row_id' => ['type' => 'int', 'default' => 0],
                    'name' => ['type' => 'varchar', 'length' => 255],
                    'code' => ['type' => 'varchar', 'length' => 50],
                    'account_type' => ['type' => 'varchar', 'length' => 20],
                    'is_group' => ['type' => 'int', 'default' => 0],
                    'tally_ledger_name' => ['type' => 'varchar', 'length' => 255],
                    'tally_group_name' => ['type' => 'varchar', 'length' => 255],
                    'opening_balance' => ['type' => 'decimal', 'precision' => 15, 'scale' => 2, 'default' => 0],
                    'status' => ['type' => 'int', 'default' => 1],
                    'created' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP'],
                    'updated' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP', 'on_update' => 'CURRENT_TIMESTAMP'],
                    'createdby' => ['type' => 'int'],
                    'updatedby' => ['type' => 'int'],
                ],
            ],
            [
                'module' => 'journals',
                'table' => 'journals',
                'fields' => [
                    'id' => ['type' => 'int', 'auto_increment' => true, 'primary' => true],
                    'org_id' => ['type' => 'int'],
                    'voucher_number' => ['type' => 'varchar', 'length' => 100],
                    'voucher_type' => ['type' => 'varchar', 'length' => 50],
                    'voucher_date' => ['type' => 'date'],
                    'reference_module' => ['type' => 'varchar', 'length' => 100],
                    'reference_id' => ['type' => 'varchar', 'length' => 100],
                    'currency' => ['type' => 'varchar', 'length' => 10, 'default' => 'INR'],
                    'exchange_rate' => ['type' => 'decimal', 'precision' => 15, 'scale' => 6, 'default' => 1],
                    'total_debit' => ['type' => 'decimal', 'precision' => 18, 'scale' => 2, 'default' => 0],
                    'total_credit' => ['type' => 'decimal', 'precision' => 18, 'scale' => 2, 'default' => 0],
                    'narration' => ['type' => 'text'],
                    'status' => ['type' => 'int', 'default' => 1],
                    'posted_by' => ['type' => 'int'],
                    'approved_by' => ['type' => 'int'],
                    'created' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP'],
                    'updated' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP', 'on_update' => 'CURRENT_TIMESTAMP'],
                    'createdby' => ['type' => 'int'],
                    'updatedby' => ['type' => 'int'],
                ],
            ],
            [
                'module' => 'journal_lines',
                'table' => 'journal_lines',
                'fields' => [
                    'id' => ['type' => 'int', 'auto_increment' => true, 'primary' => true],
                    'org_id' => ['type' => 'int'],
                    'journal_id' => ['type' => 'int'],
                    'line_no' => ['type' => 'int'],
                    'account_id' => ['type' => 'int'],
                    'party_id' => ['type' => 'int'],
                    'cost_center_id' => ['type' => 'int'],
                    'tax_code_id' => ['type' => 'int'],
                    'debit_amount' => ['type' => 'decimal', 'precision' => 18, 'scale' => 2, 'default' => 0],
                    'credit_amount' => ['type' => 'decimal', 'precision' => 18, 'scale' => 2, 'default' => 0],
                    'narration' => ['type' => 'varchar', 'length' => 500],
                    'status' => ['type' => 'int', 'default' => 1],
                    'created' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP'],
                    'updated' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP', 'on_update' => 'CURRENT_TIMESTAMP'],
                    'createdby' => ['type' => 'int'],
                    'updatedby' => ['type' => 'int'],
                ],
            ],
            [
                'module' => 'voucher_types',
                'table' => 'voucher_types',
                'fields' => [
                    'id' => ['type' => 'int', 'auto_increment' => true, 'primary' => true],
                    'org_id' => ['type' => 'int'],
                    'name' => ['type' => 'varchar', 'length' => 50],
                    'code' => ['type' => 'varchar', 'length' => 10],
                    'nature' => ['type' => 'varchar', 'length' => 20],
                    'tally_voucher_type' => ['type' => 'varchar', 'length' => 50],
                    'status' => ['type' => 'int', 'default' => 1],
                    'created' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP'],
                    'updated' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP', 'on_update' => 'CURRENT_TIMESTAMP'],
                    'createdby' => ['type' => 'int'],
                    'updatedby' => ['type' => 'int'],
                ],
            ],
            [
                'module' => 'vouchers',
                'table' => 'vouchers',
                'fields' => [
                    'id' => ['type' => 'int', 'auto_increment' => true, 'primary' => true],
                    'org_id' => ['type' => 'int'],
                    'voucher_type_id' => ['type' => 'int'],
                    'module' => ['type' => 'varchar', 'length' => 100],
                    'row_id' => ['type' => 'int', 'default' => 0],
                    'voucher_no' => ['type' => 'varchar', 'length' => 50],
                    'voucher_date' => ['type' => 'date'],
                    'narration' => ['type' => 'text'],
                    'reference_no' => ['type' => 'varchar', 'length' => 100],
                    'total_amount' => ['type' => 'decimal', 'precision' => 15, 'scale' => 2],
                    'party_account_id' => ['type' => 'int'],
                    'created_by' => ['type' => 'int'],
                    'status' => ['type' => 'int', 'default' => 1],
                    'created' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP'],
                    'updated' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP', 'on_update' => 'CURRENT_TIMESTAMP'],
                ],
            ],
            [
                'module' => 'parties',
                'table' => 'parties',
                'fields' => [
                    'id' => ['type' => 'int', 'auto_increment' => true, 'primary' => true],
                    'org_id' => ['type' => 'int'],
                    'party_type' => ['type' => 'varchar', 'length' => 50],
                    'name' => ['type' => 'varchar', 'length' => 255],
                    'tally_party_name' => ['type' => 'varchar', 'length' => 255],
                    'email' => ['type' => 'varchar', 'length' => 255],
                    'phone' => ['type' => 'varchar', 'length' => 30],
                    'gstin' => ['type' => 'varchar', 'length' => 20],
                    'pan' => ['type' => 'varchar', 'length' => 20],
                    'address_line1' => ['type' => 'varchar', 'length' => 255],
                    'address_line2' => ['type' => 'varchar', 'length' => 255],
                    'city' => ['type' => 'varchar', 'length' => 100],
                    'state' => ['type' => 'varchar', 'length' => 100],
                    'pincode' => ['type' => 'varchar', 'length' => 15],
                    'country' => ['type' => 'varchar', 'length' => 100],
                    'default_account_id' => ['type' => 'int'],
                    'status' => ['type' => 'int', 'default' => 1],
                    'created' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP'],
                    'updated' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP', 'on_update' => 'CURRENT_TIMESTAMP'],
                    'createdby' => ['type' => 'int'],
                    'updatedby' => ['type' => 'int'],
                ],
            ],
            [
                'module' => 'cost_centers',
                'table' => 'cost_centers',
                'fields' => [
                    'id' => ['type' => 'int', 'auto_increment' => true, 'primary' => true],
                    'org_id' => ['type' => 'int'],
                    'name' => ['type' => 'varchar', 'length' => 255],
                    'code' => ['type' => 'varchar', 'length' => 50],
                    'parent_cost_center_id' => ['type' => 'int', 'default' => 0],
                    'tally_cost_center' => ['type' => 'varchar', 'length' => 255],
                    'status' => ['type' => 'int', 'default' => 1],
                    'created' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP'],
                    'updated' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP', 'on_update' => 'CURRENT_TIMESTAMP'],
                    'createdby' => ['type' => 'int'],
                    'updatedby' => ['type' => 'int'],
                ],
            ],
            [
                'module' => 'tax_codes',
                'table' => 'tax_codes',
                'fields' => [
                    'id' => ['type' => 'int', 'auto_increment' => true, 'primary' => true],
                    'org_id' => ['type' => 'int'],
                    'code' => ['type' => 'varchar', 'length' => 50],
                    'description' => ['type' => 'varchar', 'length' => 255],
                    'tax_type' => ['type' => 'varchar', 'length' => 50],
                    'percentage' => ['type' => 'decimal', 'precision' => 7, 'scale' => 4],
                    'account_id' => ['type' => 'int'],
                    'tally_duty_head' => ['type' => 'varchar', 'length' => 100],
                    'status' => ['type' => 'int', 'default' => 1],
                    'created' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP'],
                    'updated' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP', 'on_update' => 'CURRENT_TIMESTAMP'],
                    'createdby' => ['type' => 'int'],
                    'updatedby' => ['type' => 'int'],
                ],
            ],
            [
                'module' => 'attachments',
                'table' => 'attachments',
                'fields' => [
                    'id' => ['type' => 'int', 'auto_increment' => true, 'primary' => true],
                    'org_id' => ['type' => 'int'],
                    'journal_id' => ['type' => 'int'],
                    'file_path' => ['type' => 'varchar', 'length' => 255],
                    'file_type' => ['type' => 'varchar', 'length' => 50],
                    'original_name' => ['type' => 'varchar', 'length' => 255],
                    'file_size' => ['type' => 'int'],
                    'uploaded_by' => ['type' => 'int'],
                    'uploaded_at' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP'],
                ],
            ],
            [
                'module' => 'receipt_links',
                'table' => 'receipt_links',
                'fields' => [
                    'id' => ['type' => 'int', 'auto_increment' => true, 'primary' => true],
                    'org_id' => ['type' => 'int'],
                    'receipt_id' => ['type' => 'int'],
                    'journal_id' => ['type' => 'int'],
                    'payment_mode' => ['type' => 'varchar', 'length' => 50],
                    'bank_account_id' => ['type' => 'int'],
                    'reference_no' => ['type' => 'varchar', 'length' => 100],
                    'receipt_date' => ['type' => 'datetime'],
                    'amount' => ['type' => 'decimal', 'precision' => 18, 'scale' => 2],
                    'status' => ['type' => 'int', 'default' => 1],
                    'created' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP'],
                    'updated' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP', 'on_update' => 'CURRENT_TIMESTAMP'],
                ],
            ],
            [
                'module' => 'payment_links',
                'table' => 'payment_links',
                'fields' => [
                    'id' => ['type' => 'int', 'auto_increment' => true, 'primary' => true],
                    'org_id' => ['type' => 'int'],
                    'payment_id' => ['type' => 'int'],
                    'journal_id' => ['type' => 'int'],
                    'instrument_no' => ['type' => 'varchar', 'length' => 100],
                    'bank_account_id' => ['type' => 'int'],
                    'payment_date' => ['type' => 'datetime'],
                    'amount' => ['type' => 'decimal', 'precision' => 18, 'scale' => 2],
                    'status' => ['type' => 'int', 'default' => 1],
                    'created' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP'],
                    'updated' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP', 'on_update' => 'CURRENT_TIMESTAMP'],
                ],
            ],
            [
                'module' => 'bill_links',
                'table' => 'bill_links',
                'fields' => [
                    'id' => ['type' => 'int', 'auto_increment' => true, 'primary' => true],
                    'org_id' => ['type' => 'int'],
                    'bill_id' => ['type' => 'int'],
                    'journal_id' => ['type' => 'int'],
                    'due_date' => ['type' => 'date'],
                    'amount' => ['type' => 'decimal', 'precision' => 18, 'scale' => 2],
                    'balance_amount' => ['type' => 'decimal', 'precision' => 18, 'scale' => 2],
                    'status' => ['type' => 'int', 'default' => 1],
                    'created' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP'],
                    'updated' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP', 'on_update' => 'CURRENT_TIMESTAMP'],
                ],
            ],
            [
                'module' => 'expense_claim_links',
                'table' => 'expense_claim_links',
                'fields' => [
                    'id' => ['type' => 'int', 'auto_increment' => true, 'primary' => true],
                    'org_id' => ['type' => 'int'],
                    'expense_claim_id' => ['type' => 'int'],
                    'journal_id' => ['type' => 'int'],
                    'employee_id' => ['type' => 'int'],
                    'approval_status' => ['type' => 'varchar', 'length' => 50],
                    'reimbursable_amount' => ['type' => 'decimal', 'precision' => 18, 'scale' => 2],
                    'settled_amount' => ['type' => 'decimal', 'precision' => 18, 'scale' => 2],
                    'status' => ['type' => 'int', 'default' => 1],
                    'created' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP'],
                    'updated' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP', 'on_update' => 'CURRENT_TIMESTAMP'],
                ],
            ],
            [
                'module' => 'tax_ledger_details',
                'table' => 'tax_ledger_details',
                'fields' => [
                    'id' => ['type' => 'int', 'auto_increment' => true, 'primary' => true],
                    'org_id' => ['type' => 'int'],
                    'journal_line_id' => ['type' => 'int'],
                    'tax_code_id' => ['type' => 'int'],
                    'tax_component' => ['type' => 'varchar', 'length' => 50],
                    'taxable_amount' => ['type' => 'decimal', 'precision' => 18, 'scale' => 2],
                    'tax_amount' => ['type' => 'decimal', 'precision' => 18, 'scale' => 2],
                    'created' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP'],
                    'updated' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP', 'on_update' => 'CURRENT_TIMESTAMP'],
                ],
            ],
            [
                'module' => 'bank_accounts',
                'table' => 'bank_accounts',
                'fields' => [
                    'id' => ['type' => 'int', 'auto_increment' => true, 'primary' => true],
                    'org_id' => ['type' => 'int'],
                    'account_id' => ['type' => 'int'],
                    'bank_name' => ['type' => 'varchar', 'length' => 150],
                    'branch' => ['type' => 'varchar', 'length' => 150],
                    'account_number' => ['type' => 'varchar', 'length' => 50],
                    'ifsc' => ['type' => 'varchar', 'length' => 20],
                    'swift_code' => ['type' => 'varchar', 'length' => 20],
                    'opening_balance' => ['type' => 'decimal', 'precision' => 15, 'scale' => 2, 'default' => 0],
                    'status' => ['type' => 'int', 'default' => 1],
                    'created' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP'],
                    'updated' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP', 'on_update' => 'CURRENT_TIMESTAMP'],
                ],
            ],
            [
                'module' => 'bank_reconciliations',
                'table' => 'bank_reconciliations',
                'fields' => [
                    'id' => ['type' => 'int', 'auto_increment' => true, 'primary' => true],
                    'org_id' => ['type' => 'int'],
                    'journal_id' => ['type' => 'int'],
                    'bank_account_id' => ['type' => 'int'],
                    'statement_date' => ['type' => 'date'],
                    'cleared_flag' => ['type' => 'int', 'default' => 0],
                    'cleared_on' => ['type' => 'date'],
                    'remarks' => ['type' => 'varchar', 'length' => 255],
                    'created' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP'],
                    'updated' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP', 'on_update' => 'CURRENT_TIMESTAMP'],
                ],
            ],
            [
                'module' => 'tally_export_queue',
                'table' => 'tally_export_queue',
                'fields' => [
                    'id' => ['type' => 'int', 'auto_increment' => true, 'primary' => true],
                    'org_id' => ['type' => 'int'],
                    'journal_id' => ['type' => 'int'],
                    'export_status' => ['type' => 'varchar', 'length' => 30],
                    'export_file' => ['type' => 'varchar', 'length' => 255],
                    'attempts' => ['type' => 'int', 'default' => 0],
                    'last_error' => ['type' => 'text'],
                    'exported_at' => ['type' => 'datetime'],
                    'created' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP'],
                    'updated' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP', 'on_update' => 'CURRENT_TIMESTAMP'],
                ],
            ],
            [
                'module' => 'fiscal_periods',
                'table' => 'fiscal_periods',
                'fields' => [
                    'id' => ['type' => 'int', 'auto_increment' => true, 'primary' => true],
                    'org_id' => ['type' => 'int'],
                    'period_name' => ['type' => 'varchar', 'length' => 50],
                    'period_start' => ['type' => 'date'],
                    'period_end' => ['type' => 'date'],
                    'status' => ['type' => 'int', 'default' => 1],
                    'locked_by' => ['type' => 'int'],
                    'locked_at' => ['type' => 'datetime'],
                    'created' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP'],
                    'updated' => ['type' => 'timestamp', 'default' => 'CURRENT_TIMESTAMP', 'on_update' => 'CURRENT_TIMESTAMP'],
                ],
            ],
        ];
    }

    private static function seedDefaults(): void
    {
        $db = Database::getInstance()->getConnection();
        $orgIds = self::organisationIds($db);

        foreach ($orgIds as $orgId) {
            self::seedVoucherTypes($db, $orgId);
            $groupMap = self::seedAccountGroups($db, $orgId);
            self::seedAccounts($db, $orgId, $groupMap);
        }
    }

    private static function organisationIds(PDO $db): array
    {
        $ids = [];
        try {
            $stmt = $db->query('SELECT id FROM organisations');
            $ids = $stmt ? array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'id') : [];
        } catch (\Throwable $e) {
            // organisations table may not exist yet; fall back to org_id 0
        }
        if (empty($ids)) {
            $ids[] = 0;
        }
        return array_map('intval', $ids);
    }

    private static function seedVoucherTypes(PDO $db, int $orgId): void
    {
        $stmt = $db->prepare('SELECT COUNT(*) FROM voucher_types WHERE org_id = :org_id');
        $stmt->execute(['org_id' => $orgId]);
        if ((int)$stmt->fetchColumn() > 0) {
            return;
        }

        $defaults = [
            ['Receipt', 'REC', 'Receipt'],
            ['Payment', 'PAY', 'Payment'],
            ['Journal', 'JRN', 'Journal'],
            ['Contra', 'CON', 'Contra'],
            ['Sales', 'SAL', 'Sales'],
            ['Purchase', 'PUR', 'Purchase'],
        ];

        $insert = $db->prepare('INSERT INTO voucher_types (org_id, name, code, nature, tally_voucher_type, status) VALUES (:org_id, :name, :code, :nature, :tally, 1)');
        foreach ($defaults as [$name, $code, $nature]) {
            $insert->execute([
                'org_id' => $orgId,
                'name' => $name,
                'code' => $code,
                'nature' => $nature,
                'tally' => $nature,
            ]);
        }
    }

    private static function seedAccountGroups(PDO $db, int $orgId): array
    {
        $stmt = $db->prepare('SELECT code, id FROM account_groups WHERE org_id = :org_id');
        $stmt->execute(['org_id' => $orgId]);
        $existing = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        $required = [
            'AST' => 'Assets',
            'LIB' => 'Liabilities',
            'EQT' => 'Equity',
            'INC' => 'Income',
            'EXP' => 'Expenses',
        ];

        $missing = array_diff_key($required, $existing);
        if (!empty($missing)) {
            $insert = $db->prepare('INSERT INTO account_groups (org_id, name, code, parent_group_id, tally_group_name, status) VALUES (:org_id, :name, :code, 0, :tally, 1)');
            foreach ($missing as $code => $name) {
                $insert->execute([
                    'org_id' => $orgId,
                    'name' => $name,
                    'code' => $code,
                    'tally' => $name,
                ]);
            }
            $stmt->execute(['org_id' => $orgId]);
            $existing = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        }

        return $existing;
    }

    private static function seedAccounts(PDO $db, int $orgId, array $groupMap): void
    {
        $stmt = $db->prepare('SELECT COUNT(*) FROM accounts WHERE org_id = :org_id');
        $stmt->execute(['org_id' => $orgId]);
        if ((int)$stmt->fetchColumn() > 0) {
            return;
        }

        $insert = $db->prepare('INSERT INTO accounts (org_id, account_group_id, parent_account_id, module, row_id, name, code, account_type, is_group, tally_ledger_name, tally_group_name, opening_balance, status) VALUES (:org_id, :group_id, 0, :module, 0, :name, :code, :type, :is_group, :tally_ledger, :tally_group, 0, 1)');

        $defaults = [
            ['Cash In Hand', 'CASH', 'Asset', 'AST', 0],
            ['Bank Account', 'BANK', 'Asset', 'AST', 0],
            ['Suspense Account', 'SUSP', 'Asset', 'AST', 0],
            ['Retained Earnings', 'RETN', 'Equity', 'EQT', 0],
        ];

        foreach ($defaults as [$name, $code, $type, $groupCode, $isGroup]) {
            if (empty($groupMap[$groupCode])) {
                continue;
            }
            $groupId = (int)$groupMap[$groupCode];
            $insert->execute([
                'org_id' => $orgId,
                'group_id' => $groupId,
                'module' => 'seed',
                'name' => $name,
                'code' => $code,
                'type' => $type,
                'is_group' => $isGroup,
                'tally_ledger' => $name,
                'tally_group' => $type,
            ]);
        }
    }
}
