<?php
// Example export view for Employee
if (!empty($exportData)) {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="employee_export.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, array_keys($exportData[0]));
    foreach ($exportData as $row) {
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}
?>
