<?php
// Command to convert schema.json to database table
class SchemaToMigration {
    public static function migrate($schemaFile) {
        $schema = json_decode(file_get_contents($schemaFile), true);
        self::buildTable($schema);
    }

    public static function migrateSchema(array $schema) {
        self::buildTable($schema);
    }

    private static function buildTable(array $schema) {
        if (empty($schema['table']) || empty($schema['fields']) || !is_array($schema['fields'])) {
            throw new InvalidArgumentException('Invalid schema definition.');
        }

        $table = $schema['table'];
        $fields = $schema['fields'];
        $sql = "CREATE TABLE IF NOT EXISTS `$table` (";
        $cols = [];
        $primaryKeys = [];
        $uniques = [];
        foreach ($fields as $name => $props) {
            $col = "`$name` ";
            $type = is_array($props['type']) ? $props['type'][0] : $props['type'];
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
                    $col .= 'VARCHAR(' . $props['length'] . ')';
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
                    break;
            }
            if (!empty($props['auto_increment'])) {
                $col .= ' AUTO_INCREMENT';
            }
            if (!empty($props['primary'])) {
                $primaryKeys[] = $name;
            }
            if (!empty($props['unique'])) {
                $uniques[] = $name;
            }
            if (array_key_exists('default', $props)) {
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
            }

            if (!empty($props['on_update'])) {
                $onUpdate = $props['on_update'];
                if (is_string($onUpdate) && strtoupper($onUpdate) === 'CURRENT_TIMESTAMP') {
                    $col .= ' ON UPDATE CURRENT_TIMESTAMP';
                }
            }
            $cols[] = $col;
        }
        if (!empty($primaryKeys)) {
            $cols[] = 'PRIMARY KEY (`' . implode('`,`', $primaryKeys) . '`)';
        }
        foreach ($uniques as $unique) {
            $cols[] = 'UNIQUE (`' . $unique . '`)';
        }
        $sql .= implode(", ", $cols) . ") ENGINE=InnoDB;";
        $db = Database::getInstance()->getConnection();
        $db->exec($sql);
    }
}
