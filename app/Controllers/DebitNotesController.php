<?php

require_once __DIR__ . '/../Core/AutoCrudController.php';

class DebitNotesController extends AutoCrudController
{
    public function __construct()
    {
        parent::__construct('debit_notes');
    }

    protected function buildReceiptLink(array $row): ?string
    {
        $id = (int) ($row['id'] ?? 0);
        return $id > 0 ? '?model=receipts&action=create&debit_note_id=' . $id : null;
    }
}
