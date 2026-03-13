<?php

require_once __DIR__ . '/../Core/Controller.php';
require_once __DIR__ . '/../Core/Database.php';

class LedgersController extends Controller
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
    }

    public function index(): void
    {
        $orgId = $this->currentOrgId();
        $search = trim((string)($_GET['search'] ?? ''));
        $accounts = $this->fetchAccountsSummary($orgId, $search);

        $selectedAccountId = (int)($_GET['account_id'] ?? 0);
        [$fromDate, $toDate] = $this->resolveDateRange();

        $ledger = null;
        $error = null;
        if ($selectedAccountId > 0) {
            $account = $this->findAccount($orgId, $selectedAccountId);
            if ($account) {
                $openingBalance = $this->calculateOpeningBalance($orgId, $selectedAccountId, $fromDate);
                $entries = $this->fetchEntries($orgId, $selectedAccountId, $fromDate, $toDate);
                $periodDebit = array_sum(array_column($entries, 'debit_amount'));
                $periodCredit = array_sum(array_column($entries, 'credit_amount'));
                $closingBalance = $openingBalance + $periodDebit - $periodCredit;

                $ledger = [
                    'account' => $account,
                    'openingBalance' => $openingBalance,
                    'entries' => $entries,
                    'periodDebit' => $periodDebit,
                    'periodCredit' => $periodCredit,
                    'closingBalance' => $closingBalance,
                ];
            } else {
                $error = 'Selected account is no longer available. Please refresh the list.';
            }
        }

        $content = $this->renderView('ledgers/index', [
            'accounts' => $accounts,
            'search' => $search,
            'selectedAccountId' => $selectedAccountId,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'ledger' => $ledger,
            'ledgerError' => $error,
        ]);

        $this->render('layout', ['content' => $content]);
    }

    private function fetchAccountsSummary(int $orgId, string $search): array
    {
         $sql = 'SELECT a.id,
                  a.name,
                  a.code,
                  a.account_type,
                  a.opening_balance,
                  ag.name AS group_name,
                  COALESCE(SUM(jl.debit_amount), 0) AS total_debit,
                  COALESCE(SUM(jl.credit_amount), 0) AS total_credit,
                  COUNT(DISTINCT j.id) AS voucher_count,
                  MAX(j.voucher_date) AS last_activity
              FROM accounts a
              LEFT JOIN account_groups ag ON ag.id = a.account_group_id
              LEFT JOIN journal_lines jl ON jl.account_id = a.id AND jl.org_id = :org_id
              LEFT JOIN journals j ON j.id = jl.journal_id
              WHERE (a.org_id = :org_id OR a.org_id = 0 OR a.org_id IS NULL)
                AND a.is_group = 0 AND a.status = 1';
        $params = ['org_id' => $orgId];
        if ($search !== '') {
            $sql .= ' AND (LOWER(a.name) LIKE :term OR LOWER(a.code) LIKE :term OR LOWER(ag.name) LIKE :term)';
            $params['term'] = '%' . strtolower($search) . '%';
        }
        $sql .= ' GROUP BY a.id, a.name, a.code, a.account_type, a.opening_balance, ag.name
                  ORDER BY a.name';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(function (array $row) {
            $closing = (float)$row['opening_balance'] + (float)$row['total_debit'] - (float)$row['total_credit'];
            return [
                'id' => (int)$row['id'],
                'name' => $row['name'],
                'code' => $row['code'],
                'group_name' => $row['group_name'] ?? '',
                'account_type' => $row['account_type'],
                'voucher_count' => (int)$row['voucher_count'],
                'last_activity' => $row['last_activity'],
                'closing_balance' => $closing,
            ];
        }, $rows);
    }

    private function findAccount(int $orgId, int $accountId): ?array
    {
                $stmt = $this->db->prepare('SELECT a.id, a.name, a.code, a.account_type, a.opening_balance, ag.name AS group_name
                                                                        FROM accounts a
                                                                        LEFT JOIN account_groups ag ON ag.id = a.account_group_id
                                                                        WHERE a.id = :id AND (a.org_id = :org_id OR a.org_id = 0 OR a.org_id IS NULL)
                                                                            AND a.is_group = 0 AND a.status = 1');
        $stmt->execute([
            'id' => $accountId,
            'org_id' => $orgId,
        ]);
        $account = $stmt->fetch(PDO::FETCH_ASSOC);
        return $account ?: null;
    }

    private function calculateOpeningBalance(int $orgId, int $accountId, string $fromDate): float
    {
        $stmt = $this->db->prepare('SELECT opening_balance FROM accounts WHERE id = :id AND (org_id = :org_id OR org_id = 0 OR org_id IS NULL)');
        $stmt->execute([
            'id' => $accountId,
            'org_id' => $orgId,
        ]);
        $opening = (float)$stmt->fetchColumn();

        $movementStmt = $this->db->prepare('SELECT COALESCE(SUM(jl.debit_amount - jl.credit_amount), 0)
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
                   jl.line_no,
                   j.id AS journal_id,
                       j.voucher_date,
                       j.voucher_number,
                       j.voucher_type,
                       j.narration AS voucher_narration,
                       jl.debit_amount,
                       jl.credit_amount,
                       jl.narration AS line_narration,
                   j.reference_module,
                   j.reference_id,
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
        $entries = [];
        foreach ($rows as $row) {
            $entries[] = [
                'journal_id' => (int)$row['journal_id'],
                'line_no' => (int)$row['line_no'],
                'voucher_date' => $row['voucher_date'],
                'voucher_number' => $row['voucher_number'],
                'voucher_type' => $row['voucher_type'],
                'particulars' => $this->buildParticulars($row),
                'narration' => $row['line_narration'] ?: $row['voucher_narration'],
                'debit_amount' => (float)$row['debit_amount'],
                'credit_amount' => (float)$row['credit_amount'],
                'reference_module' => $row['reference_module'],
                'reference_id' => $row['reference_id'],
                'reference_link' => $this->buildReferenceLink($row['reference_module'], $row['reference_id']),
            ];
        }
        return $entries;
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

    private function buildReferenceLink($module, $referenceId): ?string
    {
        $module = trim((string)($module ?? ''));
        $referenceId = trim((string)($referenceId ?? ''));
        if ($module === '' || $referenceId === '') {
            return null;
        }
        return '?model=' . rawurlencode($module) . '&action=show&id=' . rawurlencode($referenceId);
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

}
