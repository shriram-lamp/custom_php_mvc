<?php
require_once __DIR__ . '/../app/Core/Database.php';
require_once __DIR__ . '/../app/Core/ExportHelper.php';

$model = $_GET['model'] ?? 'employee';
$columns = [];
if (isset($_GET['export_columns'])) {
    $columns = $_GET['export_columns'];
} elseif (isset($_POST['export_columns'])) {
    $columns = $_POST['export_columns'];
}
if (empty($columns)) {
    die('No columns selected.');
}
// Get table name from schema
$schemaPath = __DIR__ . '/../database/schemas/' . strtolower($model) . '.schema.json';
if (!file_exists($schemaPath)) {
    die('Schema not found for model: ' . htmlspecialchars($model));
}
$schema = json_decode(file_get_contents($schemaPath), true);
$table = $schema['table'] ?? (strtolower($model) . 's');
$pdo = Database::getInstance()->getConnection();
$sql = 'SELECT ' . implode(',', $columns) . ' FROM ' . $table;
$stmt = $pdo->query($sql);
$data = $stmt->fetchAll(PDO::FETCH_ASSOC);
ExportHelper::export($data, $columns);
