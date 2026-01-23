<?php

require_once __DIR__ . '/../Core/Controller.php';
require_once __DIR__ . '/../Core/Database.php';

use PDO;

class Payment_methodsController extends Controller
{
    private PDO $db;
    private const MODE_TYPE_LABELS = [
        'cash' => 'Cash',
        'bank_transfer' => 'Bank Transfer',
        'upi' => 'UPI',
        'cheque' => 'Cheque',
        'other' => 'Other',
    ];

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
    }

    public function index(): void
    {
        $rows = $this->fetchPaymentModes();
        $content = $this->renderView('payment_methods/index', [
            'rows' => $rows,
        ]);

        $this->render('layout', ['content' => $content]);
    }

    private function fetchPaymentModes(): array
    {
        $sql = 'SELECT id, mode_name, mode_type, account_alias, status, is_default FROM payment_mode_master WHERE is_deleted = 0 ORDER BY mode_name';
        $stmt = $this->db->query($sql);
        if (!$stmt) {
            return [];
        }

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$row) {
            $type = $row['mode_type'] ?? '';
            $row['mode_type_label'] = self::MODE_TYPE_LABELS[$type] ?? $this->humanizeModeType($type);
        }
        unset($row);

        return $rows;
    }

    private function humanizeModeType(?string $type): string
    {
        if (!$type) {
            return 'Unspecified';
        }

        $label = str_replace('_', ' ', strtolower($type));
        return ucwords($label);
    }
}
