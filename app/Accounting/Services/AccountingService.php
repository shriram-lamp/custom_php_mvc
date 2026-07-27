<?php

require_once __DIR__ . '/../Repositories/VoucherTypeRepository.php';
require_once __DIR__ . '/../Repositories/VoucherRepository.php';
require_once __DIR__ . '/../Repositories/JournalRepository.php';
require_once __DIR__ . '/../../Core/Database.php';

class AccountingService
{
    private VoucherTypeRepository $voucherTypes;
    private VoucherRepository $vouchers;
    private JournalRepository $journals;
    private PDO $db;

    public function __construct()
    {
        $this->voucherTypes = new VoucherTypeRepository();
        $this->vouchers = new VoucherRepository();
        $this->journals = new JournalRepository();
        $this->db = Database::getInstance()->getConnection();
    }

    public function listVoucherTypes(): array
    {
        return $this->voucherTypes->all();
    }

    public function saveVoucherType(array $payload): array
    {
        $data = $this->validateVoucherTypePayload($payload);
        $data['user_id'] = $payload['user_id'] ?? null;

        if (!empty($payload['id'])) {
            $existing = $this->voucherTypes->find((int)$payload['id']);
            if (!$existing) {
                throw new InvalidArgumentException('Voucher type not found.');
            }
            $this->voucherTypes->update((int)$payload['id'], $data);
            $id = (int)$payload['id'];
        } else {
            $id = $this->voucherTypes->create($data);
        }

        $record = $this->voucherTypes->find($id);
        return $record ?? [];
    }

    public function listVouchers(int $orgId, array $filters = []): array
    {
        return $this->vouchers->all($orgId, $filters);
    }

    public function getVoucher(int $orgId, int $voucherId): array
    {
        $voucher = $this->vouchers->find($voucherId, $orgId);
        if (!$voucher) {
            throw new InvalidArgumentException('Voucher not found.');
        }
        $journal = $this->journals->findByReference('accounting', $voucherId, $orgId);
        $lines = $journal ? $this->journals->fetchLines((int)$journal['id'], $orgId) : [];
        return [
            'voucher' => $voucher,
            'journal' => $journal,
            'lines' => $lines,
        ];
    }

    private function assertEditable(array $voucher): void
    {
        if (($voucher['module'] ?? '') !== 'entries') {
            throw new InvalidArgumentException('This entry is linked to another record and cannot be edited or deleted here.');
        }
    }

    public function updateVoucher(int $orgId, int $voucherId, array $payload): array
    {
        $voucher = $this->vouchers->find($voucherId, $orgId);
        if (!$voucher) {
            throw new InvalidArgumentException('Voucher not found.');
        }
        $this->assertEditable($voucher);

        $lines = $this->normalizeLines($payload['lines'] ?? []);
        if (count($lines) < 2) {
            throw new InvalidArgumentException('At least two voucher lines are required.');
        }
        [$totalDebit, $totalCredit] = $this->calculateTotals($lines);
        if (round($totalDebit, 2) !== round($totalCredit, 2)) {
            throw new InvalidArgumentException('Total debit and credit must match.');
        }

        $journal = $this->journals->findByReference('accounting', $voucherId, $orgId);
        if (!$journal) {
            throw new InvalidArgumentException('Journal not found for this entry.');
        }

        $voucherDate = $payload['voucher_date'] ?? $voucher['voucher_date'];

        $this->db->beginTransaction();
        try {
            $this->vouchers->updateCore($voucherId, $orgId, [
                'voucher_date' => $voucherDate,
                'narration' => $payload['narration'] ?? null,
                'reference_no' => $payload['reference_no'] ?? null,
                'total_amount' => $totalDebit,
            ]);
            $this->journals->updateCore((int)$journal['id'], [
                'voucher_date' => $voucherDate,
                'narration' => $payload['narration'] ?? null,
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
            ]);
            $this->journals->deleteLines((int)$journal['id']);
            $this->journals->insertLines((int)$journal['id'], $lines, $orgId);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        return $this->getVoucher($orgId, $voucherId);
    }

    public function deleteVoucher(int $orgId, int $voucherId): void
    {
        $voucher = $this->vouchers->find($voucherId, $orgId);
        if (!$voucher) {
            throw new InvalidArgumentException('Voucher not found.');
        }
        $this->assertEditable($voucher);

        $journal = $this->journals->findByReference('accounting', $voucherId, $orgId);

        $this->db->beginTransaction();
        try {
            if ($journal) {
                $this->journals->deleteLines((int)$journal['id']);
                $this->journals->delete((int)$journal['id']);
            }
            $this->vouchers->delete($voucherId, $orgId);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function createVoucher(int $orgId, array $payload): array
    {
        $voucherTypeId = (int)($payload['voucher_type_id'] ?? 0);
        $voucherType = $this->voucherTypes->find($voucherTypeId);
        if (!$voucherType) {
            throw new InvalidArgumentException('Invalid voucher type.');
        }

        $lines = $this->normalizeLines($payload['lines'] ?? []);
        if (count($lines) < 2) {
            throw new InvalidArgumentException('At least two voucher lines are required.');
        }

        [$totalDebit, $totalCredit] = $this->calculateTotals($lines);
        if (round($totalDebit, 2) !== round($totalCredit, 2)) {
            throw new InvalidArgumentException('Total debit and credit must match.');
        }

        $voucherDate = $payload['voucher_date'] ?? date('Y-m-d');
        $voucherNo = $payload['voucher_no'] ?? $this->generateVoucherNumber($voucherType['code'] ?? 'ACC');

        $this->db->beginTransaction();
        try {
            $voucherId = $this->vouchers->create([
                'org_id' => $orgId,
                'voucher_type_id' => $voucherTypeId,
                'module' => $payload['reference_module'] ?? 'accounting',
                'row_id' => $payload['reference_id'] ?? 0,
                'voucher_no' => $voucherNo,
                'voucher_date' => $voucherDate,
                'narration' => $payload['narration'] ?? null,
                'reference_no' => $payload['reference_no'] ?? null,
                'total_amount' => $totalDebit,
                'party_account_id' => $payload['party_account_id'] ?? null,
                'created_by' => $payload['user_id'] ?? null,
                'status' => 1,
            ]);

            $journalId = $this->journals->create([
                'org_id' => $orgId,
                'voucher_number' => $voucherNo,
                'voucher_type' => $voucherType['code'] ?? $voucherType['name'],
                'voucher_date' => $voucherDate,
                'reference_module' => 'accounting',
                'reference_id' => $voucherId,
                'currency' => $payload['currency'] ?? 'INR',
                'exchange_rate' => $payload['exchange_rate'] ?? 1,
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
                'narration' => $payload['narration'] ?? null,
                'status' => 1,
                'posted_by' => $payload['user_id'] ?? null,
                'approved_by' => $payload['approved_by'] ?? null,
            ]);

            $this->journals->insertLines($journalId, $lines, $orgId);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        return $this->getVoucher($orgId, $voucherId);
    }

    private function validateVoucherTypePayload(array $payload): array
    {
        $name = trim($payload['name'] ?? '');
        $code = strtoupper(trim($payload['code'] ?? ''));
        $nature = trim($payload['nature'] ?? '');
        if ($name === '' || $code === '' || $nature === '') {
            throw new InvalidArgumentException('Voucher type name, code, and nature are required.');
        }
        return [
            'name' => $name,
            'code' => $code,
            'nature' => $nature,
            'tally_voucher_type' => $payload['tally_voucher_type'] ?? null,
            'status' => isset($payload['status']) ? (int)$payload['status'] : 1,
        ];
    }

    private function normalizeLines(array $lines): array
    {
        $normalized = [];
        foreach ($lines as $line) {
            $accountId = (int)($line['account_id'] ?? 0);
            $debit = round((float)($line['debit_amount'] ?? 0), 2);
            $credit = round((float)($line['credit_amount'] ?? 0), 2);
            if ($accountId <= 0) {
                throw new InvalidArgumentException('Each line needs an account.');
            }
            if ($debit === 0 && $credit === 0) {
                throw new InvalidArgumentException('Each line must contain a debit or credit amount.');
            }
            $normalized[] = [
                'account_id' => $accountId,
                'party_id' => !empty($line['party_id']) ? (int)$line['party_id'] : null,
                'cost_center_id' => !empty($line['cost_center_id']) ? (int)$line['cost_center_id'] : null,
                'tax_code_id' => !empty($line['tax_code_id']) ? (int)$line['tax_code_id'] : null,
                'debit_amount' => $debit,
                'credit_amount' => $credit,
                'narration' => $line['narration'] ?? null,
            ];
        }
        return $normalized;
    }

    private function calculateTotals(array $lines): array
    {
        $totalDebit = 0;
        $totalCredit = 0;
        foreach ($lines as $line) {
            $totalDebit += $line['debit_amount'];
            $totalCredit += $line['credit_amount'];
        }
        return [$totalDebit, $totalCredit];
    }

    private function generateVoucherNumber(string $prefix): string
    {
        $sequence = substr((string)microtime(true), -6);
        return sprintf('%s-%s-%s', strtoupper($prefix), date('Ymd'), $sequence);
    }
}
