<?php

require_once __DIR__ . '/../Core/Database.php';

class AccountIntegration
{
    public static function sync(array $schema, array $record, ?PDO $connection = null): ?int
    {
        if (empty($schema['accounts_integration'])) {
            return null;
        }

        $module = strtolower($schema['module'] ?? $schema['table'] ?? '');
        $rowId = (int)($record['id'] ?? 0);
        if ($module === '' || $rowId <= 0) {
            return null;
        }

        $db = $connection ?? Database::getInstance()->getConnection();
        $fields = $schema['accounts_integration_fields'] ?? [];

        $accountName = (string)self::resolveValue($record, $fields['account_name'] ?? null, ($schema['caption'] ?? $module) . ' #' . $rowId);
        $accountType = (string)self::resolveValue($record, $fields['account_type'] ?? null, 'Asset');
        $groupCode = (string)self::resolveValue($record, $fields['account_group_code'] ?? null, '');
        if ($groupCode === '') {
            $groupCode = self::inferGroupCode($accountType);
        }
        $orgId = (int)self::resolveValue($record, $fields['org_id'] ?? null, (int)($record['org_id'] ?? 0));
        $status = (int)self::resolveValue($record, $fields['status'] ?? null, (int)($record['status'] ?? 1));
        $status = $status ? 1 : 0;
        $tallyLedgerName = (string)self::resolveValue($record, $fields['tally_ledger_name'] ?? null, $accountName);
        $tallyGroupName = (string)self::resolveValue($record, $fields['tally_group_name'] ?? null, $accountType);
        $code = (string)self::resolveValue($record, $fields['code'] ?? null, self::generateCode($accountName, $rowId));

        $groupId = self::ensureAccountGroup($db, $orgId, $groupCode, $tallyGroupName);
        $existingId = self::findAccountId($db, $module, $rowId);

        if ($existingId) {
            $stmt = $db->prepare('UPDATE accounts SET org_id = :org_id, account_group_id = :group_id, name = :name, code = :code, account_type = :type, tally_ledger_name = :ledger, tally_group_name = :tally, status = :status, updated = CURRENT_TIMESTAMP WHERE id = :id');
            $stmt->execute([
                'org_id' => $orgId,
                'group_id' => $groupId,
                'name' => $accountName,
                'code' => $code,
                'type' => $accountType,
                'ledger' => $tallyLedgerName,
                'tally' => $tallyGroupName,
                'status' => $status,
                'id' => $existingId,
            ]);
            return (int)$existingId;
        }

        $stmt = $db->prepare('INSERT INTO accounts (org_id, account_group_id, parent_account_id, module, row_id, name, code, account_type, is_group, tally_ledger_name, tally_group_name, opening_balance, status) VALUES (:org_id, :group_id, 0, :module, :row_id, :name, :code, :type, 0, :ledger, :tally, 0, :status)');
        $stmt->execute([
            'org_id' => $orgId,
            'group_id' => $groupId,
            'module' => $module,
            'row_id' => $rowId,
            'name' => $accountName,
            'code' => $code,
            'type' => $accountType,
            'ledger' => $tallyLedgerName,
            'tally' => $tallyGroupName,
            'status' => $status,
        ]);
        return (int)$db->lastInsertId();
    }

    public static function deactivate(array $schema, int $rowId, ?PDO $connection = null): void
    {
        if (empty($schema['accounts_integration'])) {
            return;
        }
        $module = strtolower($schema['module'] ?? $schema['table'] ?? '');
        if ($module === '' || $rowId <= 0) {
            return;
        }
        $db = $connection ?? Database::getInstance()->getConnection();
        $stmt = $db->prepare('UPDATE accounts SET status = 0, updated = CURRENT_TIMESTAMP WHERE module = :module AND row_id = :row_id');
        $stmt->execute(['module' => $module, 'row_id' => $rowId]);
    }

    private static function resolveValue(array $record, $descriptor, $default = null)
    {
        if ($descriptor === null) {
            return $default;
        }
        if (is_string($descriptor) && array_key_exists($descriptor, $record)) {
            return $record[$descriptor];
        }
        return $descriptor;
    }

    private static function inferGroupCode(string $accountType): string
    {
        $type = strtolower($accountType);
        if (strpos($type, 'liab') !== false || strpos($type, 'credit') !== false) {
            return 'LIB';
        }
        if (strpos($type, 'equity') !== false || strpos($type, 'capital') !== false) {
            return 'EQT';
        }
        if (strpos($type, 'income') !== false || strpos($type, 'revenue') !== false) {
            return 'INC';
        }
        if (strpos($type, 'expense') !== false || strpos($type, 'cost') !== false) {
            return 'EXP';
        }
        return 'AST';
    }

    private static function ensureAccountGroup(PDO $db, int $orgId, string $groupCode, string $groupName): int
    {
        $groupCode = $groupCode !== '' ? strtoupper($groupCode) : 'AST';
        $stmt = $db->prepare('SELECT id FROM account_groups WHERE org_id = :org_id AND code = :code LIMIT 1');
        $stmt->execute(['org_id' => $orgId, 'code' => $groupCode]);
        $id = $stmt->fetchColumn();
        if ($id) {
            return (int)$id;
        }
        $insert = $db->prepare('INSERT INTO account_groups (org_id, name, code, parent_group_id, tally_group_name, status) VALUES (:org_id, :name, :code, 0, :tally, 1)');
        $insert->execute([
            'org_id' => $orgId,
            'name' => $groupName ?: $groupCode,
            'code' => $groupCode,
            'tally' => $groupName ?: $groupCode,
        ]);
        return (int)$db->lastInsertId();
    }

    private static function findAccountId(PDO $db, string $module, int $rowId): ?int
    {
        $stmt = $db->prepare('SELECT id FROM accounts WHERE module = :module AND row_id = :row_id LIMIT 1');
        $stmt->execute(['module' => $module, 'row_id' => $rowId]);
        $id = $stmt->fetchColumn();
        return $id ? (int)$id : null;
    }

    private static function generateCode(string $name, int $rowId): string
    {
        $base = strtoupper(preg_replace('/[^A-Z0-9]/', '', substr($name, 0, 8)));
        if ($base === '') {
            $base = 'ACC';
        }
        return sprintf('%s-%04d', $base, $rowId);
    }
}
