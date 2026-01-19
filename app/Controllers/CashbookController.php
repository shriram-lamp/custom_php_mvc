<?php

require_once __DIR__ . '/../Core/Controller.php';
require_once __DIR__ . '/../Core/Database.php';

use DateTime;
use PDO;

class CashbookController extends Controller
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
    }

    public function index(): void
    {
        $orgId = $this->currentOrgId();
        $accounts = $this->fetchCashAccounts($orgId);
        $selectedAccountId = (int)($_GET['account_id'] ?? ($accounts[0]['id'] ?? 0));

        [$fromDate, $toDate] = $this->resolveDateRange();

        $openingBalance = 0.0;
        $entries = [];
        if ($selectedAccountId > 0) {
            $openingBalance = $this->calculateOpeningBalance($orgId, $selectedAccountId, $fromDate);
            $entries = $this->fetchEntries($orgId, $selectedAccountId, $fromDate, $toDate);
        }
        $content = $this->renderView('cashbook/index', [
            'accounts' => $accounts,
            'selectedAccountId' => $selectedAccountId,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'openingBalance' => $openingBalance,
            'entries' => $entries,
        ]);

        $this->render('layout', ['content' => $content]);
    }

    private function fetchCashAccounts(int $orgId): array
    {
        $sql = 'SELECT id, name FROM accounts
                WHERE org_id = :org_id AND is_group = 0 AND status = 1
                  AND (
                      LOWER(name) LIKE :cash
                      OR LOWER(code) = :cash_code
                      OR LOWER(tally_ledger_name) LIKE :cash
                  )
                ORDER BY name';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'org_id' => $orgId,
            'cash' => '%cash%',
            'cash_code' => 'cash',
        ]);
        $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!empty($records)) {
            return array_map(function ($row) {
                return ['id' => (int)$row['id'], 'name' => $row['name']];
            }, $records);
        }

        $fallback = $this->db->prepare('SELECT id, name FROM accounts WHERE org_id = :org_id AND is_group = 0 AND status = 1 ORDER BY name LIMIT 10');
        $fallback->execute(['org_id' => $orgId]);
        return array_map(function ($row) {
            return ['id' => (int)$row['id'], 'name' => $row['name']];
        }, $fallback->fetchAll(PDO::FETCH_ASSOC));
    }

    private function calculateOpeningBalance(int $orgId, int $accountId, string $fromDate): float
    {
        $accountStmt = $this->db->prepare('SELECT opening_balance FROM accounts WHERE id = :id AND org_id = :org_id');
        $accountStmt->execute(['id' => $accountId, 'org_id' => $orgId]);
        $opening = (float)$accountStmt->fetchColumn();

        $movementStmt = $this->db->prepare('SELECT COALESCE(SUM(jl.debit_amount - jl.credit_amount), 0) AS movement
            FROM journal_lines jl
            INNER JOIN journals j ON j.id = jl.journal_id AND j.org_id = jl.org_id
            WHERE jl.org_id = :org_id AND jl.account_id = :account_id AND j.voucher_date < :from_date');
        $movementStmt->execute([
            'org_id' => $orgId,
            'account_id' => $accountId,
            'from_date' => $fromDate,
        ]);
        $movement = (float)$movementStmt->fetchColumn();
        return $opening + $movement;
    }

    private function fetchEntries(int $orgId, int $accountId, string $fromDate, string $toDate): array
    {
        $sql = 'SELECT jl.id,
                       j.voucher_date,
                       j.voucher_number,
                       j.voucher_type,
                       j.narration AS voucher_narration,
                       jl.debit_amount,
                       jl.credit_amount,
                       jl.narration AS line_narration,
                   GROUP_CONCAT(DISTINCT otherAcc.name ORDER BY other.line_no SEPARATOR ", ") AS counterpart,
                   MIN(jl.line_no) AS line_order
                FROM journal_lines jl
                INNER JOIN journals j ON j.id = jl.journal_id AND j.org_id = jl.org_id
                LEFT JOIN journal_lines other ON other.journal_id = jl.journal_id AND other.org_id = jl.org_id AND other.id <> jl.id
                LEFT JOIN accounts otherAcc ON other.account_id = otherAcc.id
                WHERE jl.org_id = :org_id
                  AND jl.account_id = :account_id
                  AND j.voucher_date BETWEEN :from_date AND :to_date
                GROUP BY jl.id, j.voucher_date, j.voucher_number, j.voucher_type, j.narration, jl.debit_amount, jl.credit_amount, jl.narration
                ORDER BY j.voucher_date, j.voucher_number, line_order';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'org_id' => $orgId,
            'account_id' => $accountId,
            'from_date' => $fromDate,
            'to_date' => $toDate,
        ]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'voucher_date' => $row['voucher_date'],
                'voucher_number' => $row['voucher_number'],
                'voucher_type' => $row['voucher_type'],
                'particulars' => $this->buildParticulars($row),
                'narration' => $row['line_narration'] ?: $row['voucher_narration'],
                'debit_amount' => (float)$row['debit_amount'],
                'credit_amount' => (float)$row['credit_amount'],
            ];
        }
        return $result;
    }

    private function buildParticulars(array $row): string
    {
        $counterpart = trim((string)($row['counterpart'] ?? ''));
        if ($counterpart === '') {
            $counterpart = 'Adjustment';
        }
        $prefix = ((float)$row['debit_amount'] > 0) ? 'To ' : 'By ';
        return $prefix . $counterpart;
    }

    private function resolveDateRange(): array
    {
        $today = date('Y-m-d');
        $defaultFrom = date('Y-m-01');
        $defaultTo = date('Y-m-t');

        $fromInput = $_GET['from_date'] ?? $defaultFrom;
        $toInput = $_GET['to_date'] ?? $defaultTo;

        $fromDate = $this->normalizeDate($fromInput, $defaultFrom);
        $toDate = $this->normalizeDate($toInput, $defaultTo);

        if ($fromDate > $toDate) {
            [$fromDate, $toDate] = [$toDate, $fromDate];
        }
        if ($toDate > $today) {
            $toDate = $today;
        }
        return [$fromDate, $toDate];
    }

    private function normalizeDate(string $value, string $fallback): string
    {
        $dt = DateTime::createFromFormat('Y-m-d', $value);
        if ($dt && $dt->format('Y-m-d') === $value) {
            return $value;
        }
        return $fallback;
    }

    private function currentOrgId(): int
    {
        if (!empty($_GET['org_id'])) {
            return (int)$_GET['org_id'];
        }
        return (int)($_SESSION['user']['org_id'] ?? 0);
    }
}
