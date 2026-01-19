<?php
// Helper for exporting selected columns from model listing
class ExportHelper {
    public static function export($data, $columns) {
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="export.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, $columns);
        foreach ($data as $row) {
            $line = [];
            foreach ($columns as $col) {
                $line[] = $row[$col] ?? '';
            }
            fputcsv($out, $line);
        }
        fclose($out);
        exit;
    }
}
