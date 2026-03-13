<?php
// Run this script to migrate all schemas in database/schemas to database tables
require_once __DIR__ . '/app/Core/Database.php';
require_once __DIR__ . '/app/Core/SchemaToMigration.php';
require_once __DIR__ . '/app/Accounting/AccountingModule.php';

// Surface errors when running via CLI (useful on servers where output is suppressed)
error_reporting(E_ALL);
ini_set('display_errors', '1');

$accessTableReady = false;
$pendingAccessModules = [];

$settingsFile = __DIR__ . '/config/master_settings.json';
$masterSettings = [];
if (file_exists($settingsFile)) {
    $decoded = json_decode(file_get_contents($settingsFile), true);
    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
        $masterSettings = $decoded;
    }
}
$accountingEnabled = $masterSettings['features']['accounting']['enabled'] ?? true;
$taxationEnabled = $masterSettings['features']['taxation']['enabled'] ?? true;

function seedDefaultRecord($table) {
    static $factories = null;
    if ($factories === null) {
        $factories = [
            'roles' => function () {
                return ['name' => 'Administrator'];
            },
            'organisations' => function () {
                $now = date('Y-m-d H:i:s');
                return [
                    'firm_name' => 'Default Firm',
                    'firm_gst' => '',
                    'firm_incharge' => 'Owner',
                    'firm_address' => '',
                    'firm_city' => 0,
                    'firm_phone' => '',
                    'firm_email' => 'firm@example.com',
                    'status' => 1,
                    'is_deleted' => 0,
                    'created' => $now,
                    'updated' => $now,
                ];
            },
            'users' => function () {
                $now = date('Y-m-d H:i:s');
                return [
                    'first_name' => 'Admin',
                    'last_name' => 'User',
                    'email' => 'admin@example.com',
                    'mobile' => '',
                    'username' => 'admin',
                    'password' => 'admin',
                    'role_id' => 1,
                    'org_id' => '1',
                    'vendor_id' => '',
                    'status' => 1,
                    'is_deleted' => 0,
                    'created' => $now,
                    'updated' => $now,
                ];
            },
        ];
    }

    if (!isset($factories[$table])) {
        return false;
    }

    $db = Database::getInstance()->getConnection();
    $countStmt = $db->query("SELECT COUNT(*) FROM `$table`");
    if ($countStmt && (int)$countStmt->fetchColumn() > 0) {
        return false;
    }

    $data = $factories[$table]();
    if (empty($data)) {
        return false;
    }

    $columns = array_keys($data);
    $placeholders = implode(',', array_fill(0, count($columns), '?'));
    $columnSql = implode(',', array_map(function ($col) {
        return "`$col`";
    }, $columns));

    $stmt = $db->prepare("INSERT INTO `$table` ($columnSql) VALUES ($placeholders)");
    $stmt->execute(array_values($data));
    return true;
}

function accessTableExists() {
    try {
        $db = Database::getInstance()->getConnection();
        $db->query('SELECT 1 FROM accessrights LIMIT 1');
        return true;
    } catch (Exception $e) {
        return false;
    }
}

function addAccessEntries(array $modules, $roleId = 1, $access = 'all') {
    if (!accessTableExists()) {
        return false;
    }
    if (empty($modules)) {
        return false;
    }
    $modules = array_unique(array_map('strtolower', $modules));
    $db = Database::getInstance()->getConnection();
    $deleteSql = 'DELETE FROM accessrights WHERE role_id = ? AND module IN ('
        . implode(',', array_fill(0, count($modules), '?')) . ')';
    $delete = $db->prepare($deleteSql);
    $delete->execute(array_merge([$roleId], $modules));

    $now = date('Y-m-d H:i:s');
    $insert = $db->prepare('INSERT INTO accessrights (module, role_id, access, created, updated) VALUES (?, ?, ?, ?, ?)');
    foreach ($modules as $module) {
        $insert->execute([$module, $roleId, $access, $now, $now]);
    }
    return true;
}

function ensureColumnExists(string $table, string $column, string $definition): bool {
    $db = Database::getInstance()->getConnection();
    $stmt = $db->prepare('SHOW COLUMNS FROM `' . $table . '` LIKE ?');
    $stmt->execute([$column]);
    if ($stmt->fetch(PDO::FETCH_ASSOC)) {
        return false;
    }
    $db->exec('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` ' . $definition);
    return true;
}

function dropColumnIfExists(string $table, string $column): bool {
    $db = Database::getInstance()->getConnection();
    $stmt = $db->prepare('SHOW COLUMNS FROM `' . $table . '` LIKE ?');
    $stmt->execute([$column]);
    if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
        return false;
    }
    $db->exec('ALTER TABLE `' . $table . '` DROP COLUMN `' . $column . '`');
    return true;
}

function tableExists(string $table): bool {
    try {
        $db = Database::getInstance()->getConnection();
        $db->query('SELECT 1 FROM `' . $table . '` LIMIT 1');
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

function existingColumns(string $table): array {
    if (!tableExists($table)) {
        return [];
    }
    $db = Database::getInstance()->getConnection();
    $stmt = $db->query('SHOW COLUMNS FROM `' . $table . '`');
    $cols = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if (!empty($row['Field'])) {
            $cols[] = $row['Field'];
        }
    }
    return $cols;
}

function backupTableWithTimestamp(string $table): ?string {
    if (!tableExists($table)) {
        return null;
    }
    $db = Database::getInstance()->getConnection();
    $suffix = date('Ymd_His');
    $backup = $table . '_bak_' . $suffix;
    try {
        $db->exec('CREATE TABLE `' . $backup . '` LIKE `' . $table . '`');
        $db->exec('INSERT INTO `' . $backup . '` SELECT * FROM `' . $table . '`');
        return $backup;
    } catch (Throwable $e) {
        return null;
    }
}

function dropColumnsNotInSchema(string $table, array $schemaFields): array {
    $db = Database::getInstance()->getConnection();
    try {
        $stmt = $db->query('SHOW COLUMNS FROM `' . $table . '`');
    } catch (Throwable $e) {
        return [];
    }
    $existing = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if (!empty($row['Field'])) {
            $existing[] = $row['Field'];
        }
    }
    if (empty($existing)) {
        return [];
    }
    $toDrop = array_values(array_diff($existing, $schemaFields));
    foreach ($toDrop as $column) {
        $db->exec('ALTER TABLE `' . $table . '` DROP COLUMN `' . $column . '`');
    }
    return $toDrop;
}

function columnDefinitionFromProps(string $name, array $props): string {
    $col = '`' . $name . '` ';
    $type = is_array($props['type'] ?? null) ? ($props['type'][0] ?? '') : ($props['type'] ?? '');
    switch ($type) {
        case 'int':
            $col .= 'INT';
            break;
        case 'string':
            if (!empty($props['format']) && $props['format'] === 'uuid') {
                $col .= 'CHAR(36)';
            } elseif (!empty($props['format']) && $props['format'] === 'email') {
                $col .= 'VARCHAR(255)';
            } else {
                $col .= 'VARCHAR(' . ($props['length'] ?? 255) . ')';
            }
            break;
        case 'varchar':
            $col .= 'VARCHAR(' . ($props['length'] ?? 255) . ')';
            break;
        case 'text':
            $col .= 'TEXT';
            break;
        case 'decimal':
            $precision = $props['precision'] ?? 10;
            $scale = $props['scale'] ?? 2;
            $col .= 'DECIMAL(' . $precision . ',' . $scale . ')';
            break;
        case 'double':
            $col .= 'DOUBLE';
            break;
        case 'float':
            $col .= 'FLOAT';
            break;
        case 'datetime':
            $col .= 'DATETIME';
            break;
        case 'timestamp':
            $col .= 'TIMESTAMP';
            break;
        case 'date':
            $col .= 'DATE';
            break;
        default:
            $col .= 'VARCHAR(255)';
            break;
    }

    if (!empty($props['auto_increment'])) {
        $col .= ' AUTO_INCREMENT';
    }

    $hasDefault = array_key_exists('default', $props);
    if ($hasDefault) {
        $default = $props['default'];
        if ($default === null) {
            $col .= ' DEFAULT NULL';
        } elseif (is_bool($default)) {
            $col .= ' DEFAULT ' . ($default ? 1 : 0);
        } elseif (is_numeric($default)) {
            $col .= ' DEFAULT ' . $default;
        } elseif (is_string($default) && strtoupper($default) === 'CURRENT_TIMESTAMP') {
            $col .= ' DEFAULT CURRENT_TIMESTAMP';
        } else {
            $col .= " DEFAULT '" . addslashes($default) . "'";
        }
    } else {
        if (!empty($props['nullable'])) {
            $col .= ' NULL';
        } else {
            $col .= ' NOT NULL';
        }
    }

    if (!empty($props['on_update']) && is_string($props['on_update']) && strtoupper($props['on_update']) === 'CURRENT_TIMESTAMP') {
        $col .= ' ON UPDATE CURRENT_TIMESTAMP';
    }

    return $col;
}

function ensureSchemaColumns(array $schema): array {
    $table = $schema['table'] ?? null;
    $fields = $schema['fields'] ?? [];
    if (!$table || !is_array($fields) || empty($fields)) {
        return [];
    }
    if (!tableExists($table)) {
        return [];
    }

    $db = Database::getInstance()->getConnection();
    $existing = existingColumns($table);
    $added = [];
    foreach ($fields as $name => $props) {
        if (in_array($name, $existing, true)) {
            continue;
        }
        $definition = columnDefinitionFromProps($name, $props);
        $db->exec('ALTER TABLE `' . $table . '` ADD COLUMN ' . $definition);
        $added[] = $name;
    }
    return $added;
}

function builtinTaxationSchemas(): array {
    return [
        [
            'module' => 'tax_master',
            'table' => 'tax_master',
            'caption' => 'Tax Master',
            'list' => 'dynamic',
            'fields' => [
                'id' => [
                    'type' => 'int',
                    'auto_increment' => true,
                    'primary' => true,
                    'caption' => 'ID',
                    'form' => false,
                    'list' => false,
                ],
                'tax_name' => [
                    'type' => 'varchar',
                    'length' => 150,
                    'caption' => 'Tax Name',
                ],
                'tax_code' => [
                    'type' => 'varchar',
                    'length' => 50,
                    'caption' => 'Tax Code',
                ],
                'description' => [
                    'type' => 'text',
                    'nullable' => true,
                    'caption' => 'Description',
                ],
                'tax_type' => [
                    'type' => 'varchar',
                    'length' => 20,
                    'default' => 'excluded',
                    'input' => 'select',
                    'options' => [
                        ['value' => 'included', 'label' => 'Included'],
                        ['value' => 'excluded', 'label' => 'Excluded'],
                        ['value' => 'deduction', 'label' => 'Deduction'],
                    ],
                    'caption' => 'Tax Type',
                ],
                'status' => [
                    'type' => 'int',
                    'default' => 1,
                    'input' => 'select',
                    'options' => [
                        ['value' => 1, 'label' => 'Active'],
                        ['value' => 0, 'label' => 'Inactive'],
                    ],
                    'caption' => 'Status',
                ],
                'is_deleted' => [
                    'type' => 'int',
                    'default' => 0,
                    'input' => 'select',
                    'options' => [
                        ['value' => 0, 'label' => 'No'],
                        ['value' => 1, 'label' => 'Yes'],
                    ],
                    'caption' => 'Deleted',
                    'form' => false,
                    'list' => false,
                ],
                'created' => [
                    'type' => 'timestamp',
                    'default' => 'CURRENT_TIMESTAMP',
                    'caption' => 'Created',
                    'form' => false,
                    'list' => false,
                ],
                'updated' => [
                    'type' => 'timestamp',
                    'default' => 'CURRENT_TIMESTAMP',
                    'on_update' => 'CURRENT_TIMESTAMP',
                    'caption' => 'Updated',
                    'form' => false,
                    'list' => false,
                ],
                'createdby' => [
                    'type' => 'int',
                    'nullable' => true,
                    'caption' => 'Created By',
                    'form' => false,
                    'list' => false,
                ],
                'updatedby' => [
                    'type' => 'int',
                    'nullable' => true,
                    'caption' => 'Updated By',
                    'form' => false,
                    'list' => false,
                ],
            ],
            'required' => ['tax_name', 'tax_code'],
        ],
        [
            'module' => 'tax_rate_master',
            'table' => 'tax_rate_master',
            'caption' => 'Tax Rate Master',
            'list' => 'dynamic',
            'fields' => [
                'id' => [
                    'type' => 'int',
                    'auto_increment' => true,
                    'primary' => true,
                    'caption' => 'ID',
                    'form' => false,
                    'list' => false,
                ],
                'tax_master_id' => [
                    'type' => 'int',
                    'relation' => 'belongsTo',
                    'model' => 'tax_master',
                    'caption' => 'Tax Master',
                    'option_text' => 'tax_name,tax_type',
                ],
                'rate_label' => [
                    'type' => 'varchar',
                    'length' => 100,
                    'caption' => 'Rate Label',
                ],
                'tax_rate' => [
                    'type' => 'decimal',
                    'precision' => 10,
                    'scale' => 4,
                    'caption' => 'Rate (%)',
                ],
                'effective_from' => [
                    'type' => 'date',
                    'caption' => 'Effective From',
                ],
                'effective_to' => [
                    'type' => 'date',
                    'nullable' => true,
                    'caption' => 'Effective To',
                ],
                'status' => [
                    'type' => 'int',
                    'default' => 1,
                    'input' => 'select',
                    'options' => [
                        ['value' => 1, 'label' => 'Active'],
                        ['value' => 0, 'label' => 'Inactive'],
                    ],
                    'caption' => 'Status',
                ],
                'is_deleted' => [
                    'type' => 'int',
                    'default' => 0,
                    'input' => 'select',
                    'options' => [
                        ['value' => 0, 'label' => 'No'],
                        ['value' => 1, 'label' => 'Yes'],
                    ],
                    'caption' => 'Deleted',
                    'form' => false,
                    'list' => false,
                ],
                'created' => [
                    'type' => 'timestamp',
                    'default' => 'CURRENT_TIMESTAMP',
                    'caption' => 'Created',
                    'form' => false,
                    'list' => false,
                ],
                'updated' => [
                    'type' => 'timestamp',
                    'default' => 'CURRENT_TIMESTAMP',
                    'on_update' => 'CURRENT_TIMESTAMP',
                    'caption' => 'Updated',
                    'form' => false,
                    'list' => false,
                ],
                'createdby' => [
                    'type' => 'int',
                    'nullable' => true,
                    'caption' => 'Created By',
                    'form' => false,
                    'list' => false,
                ],
                'updatedby' => [
                    'type' => 'int',
                    'nullable' => true,
                    'caption' => 'Updated By',
                    'form' => false,
                    'list' => false,
                ],
            ],
            'required' => ['tax_master_id', 'rate_label', 'tax_rate', 'effective_from'],
            'accounts_integration' => true,
            'accounts_integration_fields' => [
                'account_name' => 'rate_label',
                'account_type' => 'Tax',
                'account_group_code' => 'TAX',
            ],
        ],
        [
            'module' => 'tax_lines',
            'table' => 'tax_lines',
            'caption' => 'Tax Lines',
            'list' => false,
            'fields' => [
                'id' => [
                    'type' => 'int',
                    'auto_increment' => true,
                    'primary' => true,
                    'caption' => 'ID',
                    'form' => false,
                    'list' => false,
                ],
                'context_table' => [
                    'type' => 'varchar',
                    'length' => 120,
                    'caption' => 'Context Table',
                ],
                'context_id' => [
                    'type' => 'int',
                    'caption' => 'Context ID',
                ],
                'tax_master_id' => [
                    'type' => 'int',
                    'relation' => 'belongsTo',
                    'model' => 'tax_master',
                    'caption' => 'Tax',
                ],
                'tax_rate_id' => [
                    'type' => 'int',
                    'relation' => 'belongsTo',
                    'model' => 'tax_rate_master',
                    'caption' => 'Tax Rate',
                ],
                'taxable_amount' => [
                    'type' => 'decimal',
                    'precision' => 14,
                    'scale' => 2,
                    'default' => 0,
                    'caption' => 'Taxable Amount',
                ],
                'tax_percent' => [
                    'type' => 'decimal',
                    'precision' => 10,
                    'scale' => 4,
                    'default' => 0,
                    'caption' => '%',
                ],
                'tax_amount' => [
                    'type' => 'decimal',
                    'precision' => 14,
                    'scale' => 2,
                    'default' => 0,
                    'caption' => 'Tax Amount',
                ],
                'status' => [
                    'type' => 'int',
                    'default' => 1,
                    'input' => 'select',
                    'options' => [
                        ['value' => 1, 'label' => 'Active'],
                        ['value' => 0, 'label' => 'Inactive'],
                    ],
                    'caption' => 'Status',
                    'form' => false,
                ],
                'is_deleted' => [
                    'type' => 'int',
                    'default' => 0,
                    'input' => 'select',
                    'options' => [
                        ['value' => 0, 'label' => 'No'],
                        ['value' => 1, 'label' => 'Yes'],
                    ],
                    'caption' => 'Deleted',
                    'form' => false,
                    'list' => false,
                ],
                'created' => [
                    'type' => 'timestamp',
                    'default' => 'CURRENT_TIMESTAMP',
                    'caption' => 'Created',
                    'form' => false,
                    'list' => false,
                ],
                'updated' => [
                    'type' => 'timestamp',
                    'default' => 'CURRENT_TIMESTAMP',
                    'on_update' => 'CURRENT_TIMESTAMP',
                    'caption' => 'Updated',
                    'form' => false,
                    'list' => false,
                ],
                'createdby' => [
                    'type' => 'int',
                    'nullable' => true,
                    'caption' => 'Created By',
                    'form' => false,
                    'list' => false,
                ],
                'updatedby' => [
                    'type' => 'int',
                    'nullable' => true,
                    'caption' => 'Updated By',
                    'form' => false,
                    'list' => false,
                ],
            ],
            'required' => ['context_table', 'context_id', 'tax_rate_id', 'tax_amount'],
        ],
    ];
}

function writeSchemaToModelsDir(array $schema, string $modelsDir): void {
    $baseName = $schema['module'] ?? $schema['table'] ?? null;
    if ($baseName === null) {
        throw new RuntimeException('Schema must define a module or table name.');
    }
    $fileName = strtolower($baseName) . '.schema.json';
    $target = rtrim($modelsDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $fileName;
    $encoded = json_encode($schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if ($encoded === false) {
        throw new RuntimeException('Unable to encode schema for ' . $baseName);
    }
    if (file_put_contents($target, $encoded) === false) {
        throw new RuntimeException('Unable to write schema file to ' . $target);
    }
}

function migrateBuiltInTaxationSchemas(
    string $modelsDir,
    bool &$accessTableReady,
    array &$pendingAccessModules
): void {
    $schemas = builtinTaxationSchemas();
    if (empty($schemas)) {
        return;
    }
    echo "Migrating built-in taxation schemas...\n";
    foreach ($schemas as $schema) {
        $moduleName = strtolower($schema['module'] ?? $schema['table'] ?? '');
        if ($moduleName === '') {
            continue;
        }
        echo "Migrating schema for {$moduleName}... ";
        SchemaToMigration::migrateSchema($schema);
        $seeded = !empty($schema['table']) ? seedDefaultRecord($schema['table']) : false;
        writeSchemaToModelsDir($schema, $modelsDir);

        if ($accessTableReady && accessTableExists()) {
            addAccessEntries([$moduleName]);
        } else {
            $pendingAccessModules[] = $moduleName;
        }
        echo 'Done' . ($seeded ? ' (seeded default record)' : '') . "\n";
    }
}

$schemasDir = __DIR__ . '/database/schemas';
$modelsDir = __DIR__ . '/app/Core/models';
if (!is_dir($modelsDir) && !mkdir($modelsDir, 0777, true) && !is_dir($modelsDir)) {
    throw new RuntimeException('Unable to create core/models directory for schema copies.');
}

$files = scandir($schemasDir);
$coreAccessModules = ['users', 'organisations', 'roles', 'accessrights'];
$taxationModules = ['tax_master', 'tax_rate_master', 'tax_lines'];
foreach ($files as $file) {
    if (pathinfo($file, PATHINFO_EXTENSION) === 'json') {
        try {
            $schemaPath = $schemasDir . '/' . $file;
            $schema = json_decode(file_get_contents($schemaPath), true);
            if (!is_array($schema)) {
                echo "Skipping $file due to invalid schema definition.\n";
                continue;
            }

            $cleanName = preg_replace('/^\d+[_-]*/', '', $file);
            $moduleName = strtolower($schema['module'] ?? $schema['table'] ?? pathinfo($cleanName, PATHINFO_FILENAME));
            if (in_array($moduleName, $taxationModules, true)) {
                $reason = $taxationEnabled
                    ? 'Skipping schema file because taxation uses built-in definitions.'
                    : 'Skipping schema file because taxation is disabled.';
                echo $reason . "\n";
                continue;
            }

            echo "Migrating $file... ";

            $schemaFields = array_keys($schema['fields'] ?? []);
            $existingCols = existingColumns($schema['table']);
            $plannedDrops = array_diff($existingCols, $schemaFields);
            $backupName = null;
            if (!empty($plannedDrops)) {
                $backupName = backupTableWithTimestamp($schema['table']);
            }

            SchemaToMigration::migrate($schemaPath);

            $addedColumns = ensureSchemaColumns($schema);
            $droppedColumns = dropColumnsNotInSchema($schema['table'], $schemaFields);

            $seeded = false;
            if (!empty($schema['table'])) {
                $seeded = seedDefaultRecord($schema['table']);
            }

            if ($schema['table'] === 'accessrights') {
                $accessTableReady = true;
                $pendingAccessModules[] = 'accessrights';
                $queue = array_unique(array_merge($coreAccessModules, $pendingAccessModules));
                addAccessEntries($queue);
                $pendingAccessModules = [];
            } else {
                if ($accessTableReady && accessTableExists()) {
                    addAccessEntries([$moduleName]);
                } else {
                    $pendingAccessModules[] = $moduleName;
                }
            }

            $destination = $modelsDir . '/' . $cleanName;
            if (!copy($schemaPath, $destination)) {
                throw new RuntimeException("Failed to copy $file to core/models.");
            }
            $addNote = empty($addedColumns) ? '' : ' (added: ' . implode(',', $addedColumns) . ')';
            $dropNote = empty($droppedColumns) ? '' : ' (dropped: ' . implode(',', $droppedColumns) . ')';
            $backupNote = $backupName ? ' (backup: ' . $backupName . ')' : '';
            echo 'Done' . ($seeded ? ' (seeded default record)' : '') . $addNote . $dropNote . $backupNote . "\n";
        } catch (Throwable $e) {
            echo "Error migrating $file: " . $e->getMessage() . "\n";
        }
    }
}

if ($taxationEnabled) {
    migrateBuiltInTaxationSchemas($modelsDir, $accessTableReady, $pendingAccessModules);
} else {
    echo "Taxation module disabled via master_settings.json. Skipping built-in taxation schemas.\n";
}

if ($accountingEnabled) {
    echo "Migrating accounting module... ";
    AccountingModule::migrate();
    addAccessEntries(['accounting', 'bank_accounts']);
    echo "Done\n";
} else {
    echo "Accounting module disabled via master_settings.json. Skipping...\n";
}

try {
    $addedCompanyCol = ensureColumnExists('bills', 'company_id', 'INT NULL DEFAULT NULL AFTER `org_id`');
    if ($addedCompanyCol) {
        echo "Ensured bills.company_id column... Done\n";
    }
    $addedVendorCol = ensureColumnExists('bills', 'vendor_id', 'INT NULL DEFAULT NULL AFTER `company_id`');
    if ($addedVendorCol) {
        echo "Ensured bills.vendor_id column... ";
        $db = Database::getInstance()->getConnection();
        $db->exec('UPDATE bills SET vendor_id = consignee_id WHERE (vendor_id IS NULL OR vendor_id = 0) AND consignee_id IS NOT NULL');
        echo "Done\n";
    }
    $addedReimbNoteCol = ensureColumnExists('bills', 'reimbursement_note_id', 'INT NULL DEFAULT NULL AFTER `is_reimbursement`');
    if ($addedReimbNoteCol) {
        echo "Ensured bills.reimbursement_note_id column... Done\n";
    }
    $addedOrgBankOrg = ensureColumnExists('org_bank_details', 'org_id', 'INT NULL DEFAULT NULL AFTER `id`');
    if ($addedOrgBankOrg) {
        echo "Ensured org_bank_details.org_id column... Done\n";
    }
    $addedDebitNoteCompany = ensureColumnExists('debit_notes', 'company_id', 'INT NULL DEFAULT NULL AFTER `org_id`');
    if ($addedDebitNoteCompany) {
        echo "Ensured debit_notes.company_id column... Done\n";
    }
    $addedPaymentCompany = ensureColumnExists('payments', 'company_id', 'INT NULL DEFAULT NULL AFTER `org_id`');
    if ($addedPaymentCompany) {
        echo "Ensured payments.company_id column... Done\n";
    }
    $addedVendorPan = ensureColumnExists('vendors', 'vendor_pan', 'VARCHAR(20) NULL DEFAULT NULL AFTER `vendor_gst`');
    if ($addedVendorPan) {
        echo "Ensured vendors.vendor_pan column... Done\n";
    }
    $addedVendorTan = ensureColumnExists('vendors', 'vendor_tan', 'VARCHAR(20) NULL DEFAULT NULL AFTER `vendor_pan`');
    if ($addedVendorTan) {
        echo "Ensured vendors.vendor_tan column... Done\n";
    }
    $addedCompanyPan = ensureColumnExists('companies', 'company_pan', 'VARCHAR(20) NULL DEFAULT NULL AFTER `company_gst`');
    if ($addedCompanyPan) {
        echo "Ensured companies.company_pan column... Done\n";
    }
    $addedCompanyTan = ensureColumnExists('companies', 'company_tan', 'VARCHAR(20) NULL DEFAULT NULL AFTER `company_pan`');
    if ($addedCompanyTan) {
        echo "Ensured companies.company_tan column... Done\n";
    }
    $addedCompanyOrg = ensureColumnExists('companies', 'org_id', 'INT NULL DEFAULT NULL AFTER `id`');
    if ($addedCompanyOrg) {
        echo "Ensured companies.org_id column... Done\n";
    }
    $addedVendorOrg = ensureColumnExists('vendors', 'org_id', 'INT NULL DEFAULT NULL AFTER `id`');
    if ($addedVendorOrg) {
        echo "Ensured vendors.org_id column... Done\n";
    }
    $addedBillCopy = ensureColumnExists('bills', 'bill_copy', 'VARCHAR(255) NULL DEFAULT NULL AFTER `bill_no`');
    if ($addedBillCopy) {
        echo "Ensured bills.bill_copy column... Done\n";
    }
    $addedBillsPaymentStatus = ensureColumnExists('bills', 'payment_status', "VARCHAR(20) NULL DEFAULT 'pending' AFTER `net_payable`");
    if ($addedBillsPaymentStatus) {
        echo "Ensured bills.payment_status column... Done\n";
    }
    $addedBillsWorkflowStatus = ensureColumnExists('bills', 'workflow_status', "VARCHAR(20) NULL DEFAULT 'draft' AFTER `payment_status`");
    if ($addedBillsWorkflowStatus) {
        echo "Ensured bills.workflow_status column... Done\n";
    }
    $addedCommissionPaymentStatus = ensureColumnExists('commission', 'payment_status', "VARCHAR(20) NULL DEFAULT 'pending' AFTER `net_receivable`");
    if ($addedCommissionPaymentStatus) {
        echo "Ensured commission.payment_status column... Done\n";
    }
    $addedCommissionWorkflowStatus = ensureColumnExists('commission', 'workflow_status', "VARCHAR(20) NULL DEFAULT 'draft' AFTER `payment_status`");
    if ($addedCommissionWorkflowStatus) {
        echo "Ensured commission.workflow_status column... Done\n";
    }
    $addedCommissionBillCopy = ensureColumnExists('commission', 'bill_copy', 'VARCHAR(255) NULL DEFAULT NULL AFTER `bill_no`');
    if ($addedCommissionBillCopy) {
        echo "Ensured commission.bill_copy column... Done\n";
    }
    $addedCommissionHsn = ensureColumnExists('commission', 'hsn_sac', 'VARCHAR(20) NULL DEFAULT NULL AFTER `bill_no`');
    if ($addedCommissionHsn) {
        echo "Ensured commission.hsn_sac column... Done\n";
    }
    $addedCommissionDescription = ensureColumnExists('commission', 'description', 'TEXT NULL DEFAULT NULL AFTER `hsn_sac`');
    if ($addedCommissionDescription) {
        echo "Ensured commission.description column... Done\n";
    }
    $droppedDebitNoteCounterparty = dropColumnIfExists('debit_notes', 'counterparty_org_id');
    if ($droppedDebitNoteCounterparty) {
        echo "Dropped debit_notes.counterparty_org_id column... Done\n";
    }
    $droppedPaymentCounterparty = dropColumnIfExists('payments', 'counterparty_org_id');
    if ($droppedPaymentCounterparty) {
        echo "Dropped payments.counterparty_org_id column... Done\n";
    }
    $droppedAccountGroupOrg = dropColumnIfExists('account_groups', 'org_id');
    if ($droppedAccountGroupOrg) {
        echo "Dropped account_groups.org_id column... Done\n";
    }
} catch (Throwable $e) {
    echo 'Warning: Unable to ensure bills.vendor_id column (' . $e->getMessage() . ")\n";
}

if (!empty($pendingAccessModules) && accessTableExists()) {
    addAccessEntries(array_unique($pendingAccessModules));
    $pendingAccessModules = [];
}
echo "All migrations complete.\n";
