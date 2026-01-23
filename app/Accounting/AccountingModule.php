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

        self::publishCrudSchemas();
        self::normalizeVoucherTypesTable();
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
        $groupMap = self::seedAccountGroups($db);

        self::seedVoucherTypes($db);

        foreach ($orgIds as $orgId) {
            self::seedAccounts($db, $orgId, $groupMap);
        }

        self::ensureAccessRights($db);
    }

    public static function bootstrapOrganisation(int $orgId): void
    {
        if ($orgId <= 0) {
            return;
        }

        $db = Database::getInstance()->getConnection();
        $groupMap = self::seedAccountGroups($db);
        self::seedVoucherTypes($db);
        self::seedAccounts($db, $orgId, $groupMap);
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

    private static function seedVoucherTypes(PDO $db): void
    {
        $stmt = $db->query('SELECT COUNT(*) FROM voucher_types');
        $count = $stmt ? (int)$stmt->fetchColumn() : 0;
        if ($count > 0) {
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

        $insert = $db->prepare('INSERT INTO voucher_types (name, code, nature, tally_voucher_type, status) VALUES (:name, :code, :nature, :tally, 1)');
        foreach ($defaults as [$name, $code, $nature]) {
            $insert->execute([
                'name' => $name,
                'code' => $code,
                'nature' => $nature,
                'tally' => $nature,
            ]);
        }
    }

    private static function seedAccountGroups(PDO $db): array
    {
        $stmt = $db->query('SELECT code, id FROM account_groups');
        $existing = $stmt ? $stmt->fetchAll(PDO::FETCH_KEY_PAIR) : [];
        $required = [
            'AST' => 'Assets',
            'LIB' => 'Liabilities',
            'EQT' => 'Equity',
            'INC' => 'Income',
            'EXP' => 'Expenses',
        ];

        $missing = array_diff_key($required, $existing);
        if (!empty($missing)) {
            $insert = $db->prepare('INSERT INTO account_groups (name, code, parent_group_id, tally_group_name, status) VALUES (:name, :code, 0, :tally, 1)');
            foreach ($missing as $code => $name) {
                $insert->execute([
                    'name' => $name,
                    'code' => $code,
                    'tally' => $name,
                ]);
            }
            $stmt = $db->query('SELECT code, id FROM account_groups');
            $existing = $stmt ? $stmt->fetchAll(PDO::FETCH_KEY_PAIR) : [];
        }

        return $existing;
    }

    private static function publishCrudSchemas(): void
    {
        $targetDir = __DIR__ . '/../Core/models';
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0777, true);
        }

        foreach (self::schemas() as $schema) {
            $table = $schema['table'] ?? '';
            if ($table === '') {
                continue;
            }
            $filePath = $targetDir . '/' . $table . '.schema.json';
            if (file_exists($filePath)) {
                continue;
            }
            $payload = self::buildCrudSchemaPayload($schema);
            if (empty($payload)) {
                continue;
            }
            file_put_contents(
                $filePath,
                json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            );
        }
    }

    private static function normalizeVoucherTypesTable(): void
    {
        $db = Database::getInstance()->getConnection();
        if (!self::tableHasColumn($db, 'voucher_types', 'org_id')) {
            return;
        }

        try {
            $db->exec('ALTER TABLE voucher_types DROP COLUMN org_id');
        } catch (\Throwable $e) {
            // ignore drop failures so migrations can proceed
        }
    }

    private static function buildCrudSchemaPayload(array $schema): array
    {
        if (empty($schema['table']) || empty($schema['module']) || empty($schema['fields'])) {
            return [];
        }

        $fields = [];
        foreach ($schema['fields'] as $field => $props) {
            if (!is_array($props)) {
                continue;
            }
            if (!isset($props['caption'])) {
                $props['caption'] = self::humanize($field);
            }
            $fields[$field] = $props;
        }

        if (empty($fields)) {
            return [];
        }

        $payload = [
            'module' => $schema['module'],
            'table' => $schema['table'],
            'caption' => $schema['caption'] ?? self::humanize($schema['table']),
            'list' => $schema['list'] ?? 'dynamic',
            'fields' => $fields,
        ];

        if (!empty($schema['required']) && is_array($schema['required'])) {
            $payload['required'] = array_values(array_filter($schema['required'], 'strlen'));
        }

        return $payload;
    }

    private static function humanize(string $value): string
    {
        $normalized = trim(str_replace(['_', '-'], ' ', $value));
        if ($normalized === '') {
            return $value;
        }
        return ucwords($normalized);
    }

    private static function tableHasColumn(PDO $db, string $table, string $column): bool
    {
        try {
            $stmt = $db->prepare('SHOW COLUMNS FROM `' . $table . '` LIKE :column');
            $stmt->execute(['column' => $column]);
            return (bool)$stmt->fetch(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static function ensureAccessRights(PDO $db): void
    {
        $roleId = self::administratorRoleId($db);
        if ($roleId === null) {
            return;
        }

        try {
            $checkStmt = $db->prepare('SELECT COUNT(*) FROM accessrights WHERE role_id = :role_id AND module = :module');
            $insertStmt = $db->prepare('INSERT INTO accessrights (module, role_id, access, status) VALUES (:module, :role_id, :access, 1)');
        } catch (\Throwable $e) {
            return;
        }

        $modules = [];
        foreach (self::schemas() as $schema) {
            $module = $schema['module'] ?? ($schema['table'] ?? '');
            if ($module === '') {
                continue;
            }
            $modules[] = $module;
        }
        $modules = array_values(array_unique(array_merge($modules, self::accountMenuModules())));

        foreach ($modules as $module) {
            try {
                $checkStmt->execute(['role_id' => $roleId, 'module' => $module]);
                $exists = ((int)$checkStmt->fetchColumn()) > 0;
            } catch (\Throwable $e) {
                return;
            }

            if ($exists) {
                continue;
            }

            try {
                $insertStmt->execute([
                    'module' => $module,
                    'role_id' => $roleId,
                    'access' => 'all',
                ]);
            } catch (\Throwable $e) {
                // ignore duplicate insert errors
            }
        }
    }

    private static function accountMenuModules(): array
    {
        $menuFile = __DIR__ . '/../../config/menu.php';
        if (!file_exists($menuFile)) {
            return [];
        }

        try {
            $menu = require $menuFile;
        } catch (\Throwable $e) {
            return [];
        }

        if (!is_array($menu)) {
            return [];
        }

        foreach ($menu as $section) {
            if (($section['key'] ?? null) !== 'accounts') {
                continue;
            }
            $children = $section['children'] ?? [];
            if (!is_array($children)) {
                continue;
            }

            $modules = [];
            foreach ($children as $child) {
                $module = $child['module'] ?? null;
                if (is_string($module) && $module !== '') {
                    $modules[] = $module;
                }
            }
            return array_values(array_unique($modules));
        }

        return [];
    }

    private static function administratorRoleId(PDO $db): ?int
    {
        try {
            $stmt = $db->prepare('SELECT id FROM roles WHERE LOWER(name) = :name LIMIT 1');
            $stmt->execute(['name' => 'administrator']);
            $id = $stmt->fetchColumn();
            if ($id) {
                return (int)$id;
            }
            $fallback = $db->query('SELECT id FROM roles ORDER BY id ASC LIMIT 1');
            $fallbackId = $fallback ? $fallback->fetchColumn() : false;
            return $fallbackId ? (int)$fallbackId : null;
        } catch (\Throwable $e) {
            return null;
        }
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
