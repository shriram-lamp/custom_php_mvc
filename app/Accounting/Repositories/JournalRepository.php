<?php

require_once __DIR__ . '/BaseRepository.php';

class JournalRepository extends BaseRepository
{
    public function create(array $data): int
    {
        $stmt = $this->db->prepare('INSERT INTO journals (org_id, voucher_number, voucher_type, voucher_date, reference_module, reference_id, currency, exchange_rate, total_debit, total_credit, narration, status, posted_by, approved_by) VALUES (:org_id, :voucher_number, :voucher_type, :voucher_date, :reference_module, :reference_id, :currency, :exchange_rate, :total_debit, :total_credit, :narration, :status, :posted_by, :approved_by)');
        $stmt->execute([
            'org_id' => $data['org_id'],
            'voucher_number' => $data['voucher_number'],
            'voucher_type' => $data['voucher_type'],
            'voucher_date' => $data['voucher_date'],
            'reference_module' => $data['reference_module'] ?? 'accounting',
            'reference_id' => $data['reference_id'],
            'currency' => $data['currency'] ?? 'INR',
            'exchange_rate' => $data['exchange_rate'] ?? 1,
            'total_debit' => $data['total_debit'],
            'total_credit' => $data['total_credit'],
            'narration' => $data['narration'] ?? null,
            'status' => $data['status'] ?? 1,
            'posted_by' => $data['posted_by'] ?? null,
            'approved_by' => $data['approved_by'] ?? null,
        ]);
        return (int)$this->db->lastInsertId();
    }

    public function insertLines(int $journalId, array $lines, int $orgId): void
    {
        $stmt = $this->db->prepare('INSERT INTO journal_lines (org_id, journal_id, line_no, account_id, party_id, cost_center_id, tax_code_id, debit_amount, credit_amount, narration, status) VALUES (:org_id, :journal_id, :line_no, :account_id, :party_id, :cost_center_id, :tax_code_id, :debit_amount, :credit_amount, :narration, :status)');
        $lineNo = 1;
        foreach ($lines as $line) {
            $stmt->execute([
                'org_id' => $orgId,
                'journal_id' => $journalId,
                'line_no' => $lineNo++,
                'account_id' => $line['account_id'],
                'party_id' => $line['party_id'] ?? null,
                'cost_center_id' => $line['cost_center_id'] ?? null,
                'tax_code_id' => $line['tax_code_id'] ?? null,
                'debit_amount' => $line['debit_amount'],
                'credit_amount' => $line['credit_amount'],
                'narration' => $line['narration'] ?? null,
                'status' => 1,
            ]);
        }
    }

    public function findByReference(string $referenceModule, int $referenceId, int $orgId): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM journals WHERE reference_module = :reference_module AND reference_id = :reference_id AND org_id = :org_id');
        $stmt->execute([
            'reference_module' => $referenceModule,
            'reference_id' => $referenceId,
            'org_id' => $orgId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function fetchLines(int $journalId, int $orgId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM journal_lines WHERE journal_id = :journal_id AND org_id = :org_id ORDER BY line_no');
        $stmt->execute([
            'journal_id' => $journalId,
            'org_id' => $orgId,
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function updateCore(int $journalId, array $data): void
    {
        $stmt = $this->db->prepare('UPDATE journals SET voucher_date = :voucher_date, narration = :narration, total_debit = :total_debit, total_credit = :total_credit WHERE id = :id');
        $stmt->execute([
            'voucher_date' => $data['voucher_date'],
            'narration' => $data['narration'] ?? null,
            'total_debit' => $data['total_debit'],
            'total_credit' => $data['total_credit'],
            'id' => $journalId,
        ]);
    }

    public function deleteLines(int $journalId): void
    {
        $stmt = $this->db->prepare('DELETE FROM journal_lines WHERE journal_id = :journal_id');
        $stmt->execute(['journal_id' => $journalId]);
    }

    public function delete(int $journalId): void
    {
        $stmt = $this->db->prepare('DELETE FROM journals WHERE id = :id');
        $stmt->execute(['id' => $journalId]);
    }
}
