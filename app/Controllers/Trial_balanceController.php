<?php

require_once __DIR__ . '/../Core/Controller.php';
require_once __DIR__ . '/../Core/Database.php';

use DateTime;
use PDO;

class Trial_balanceController extends Controller
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
    }

    public function index(): void
    {
        $orgId = $this->currentOrgId();
        [$fromDate, $toDate] = $this->resolveDateRange();

        $rows = $this->fetchTrialBalance($orgId, $fromDate, $toDate);
        $totals = $this->calculateTotals($rows);

        $content = $this->renderView('trial_balance/index', [
            'rows' => $rows,
            'totals' => $totals,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
        ]);

        $this->render('layout', ['content' => $content]);
    }

    private function fetchTrialBalance(int $orgId, string $fromDate, string $toDate): array
    {
        $sql = 'SELECT a.id,
                       a.name,
                       a.code,
                       ag.name AS group_name,
                       a.account_type,
                       a.opening_balance,
                       COALESCE(SUM(CASE WHEN j.voucher_date < :from_date THEN jl.debit_amount - jl.credit_amount ELSE 0 END), 0) AS prior_movement,
                       COALESCE(SUM(CASE WHEN j.voucher_date BETWEEN :from_date AND :to_date THEN jl.debit_amount ELSE 0 END), 0) AS period_debit,
                       COALESCE(SUM(CASE WHEN j.voucher_date BETWEEN :from_date AND :to_date THEN jl.credit_amount ELSE 0 END), 0) AS period_credit
                FROM accounts a
                LEFT JOIN account_groups ag ON ag.id = a.account_group_id
                LEFT JOIN journal_lines jl ON jl.account_id = a.id AND jl.org_id = a.org_id
                LEFT JOIN journals j ON j.id = jl.journal_id AND j.org_id = jl.org_id
                WHERE a.org_id = :org_id AND a.is_group = 0 AND a.status = 1
                GROUP BY a.id, a.name, a.code, ag.name, a.account_type, a.opening_balance
                ORDER BY ag.name, a.name';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'org_id' => $orgId,
            'from_date' => $fromDate,
            'to_date' => $toDate,
        ]);
        $records = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $rows = [];
        foreach ($records as $row) {
            $opening = (float)$row['opening_balance'] + (float)$row['prior_movement'];
            $periodDebit = (float)$row['period_debit'];
            $periodCredit = (float)$row['period_credit'];
            $closing = $opening + $periodDebit - $periodCredit;
            $rows[] = [
                'id' => (int)$row['id'],
                'name' => $row['name'],
                'code' => $row['code'],
                'group_name' => $row['group_name'] ?? '',
                'account_type' => $row['account_type'],
                'opening_balance' => $opening,
                'period_debit' => $periodDebit,
                'period_credit' => $periodCredit,
                'closing_balance' => $closing,
            ];
        }
        return $rows;
    }

    private function calculateTotals(array $rows): array
    {
        $totals = [
            'opening_debit' => 0.0,
            'opening_credit' => 0.0,
            'period_debit' => 0.0,
            'period_credit' => 0.0,
            'closing_debit' => 0.0,
            'closing_credit' => 0.0,
        ];

        foreach ($rows as $row) {
            if ($row['opening_balance'] >= 0) {
                $totals['opening_debit'] += $row['opening_balance'];
            } else {
                $totals['opening_credit'] += abs($row['opening_balance']);
            }
            if ($row['closing_balance'] >= 0) {
                $totals['closing_debit'] += $row['closing_balance'];
            } else {
                $totals['closing_credit'] += abs($row['closing_balance']);
            }
            $totals['period_debit'] += $row['period_debit'];
            $totals['period_credit'] += $row['period_credit'];
        }

        return $totals;
    }

    private function resolveDateRange(): array
    {
        $today = date('Y-m-d');
        $currentYear = (int)date('Y');
        $currentMonth = (int)date('n');
        $fyStartYear = $currentMonth >= 4 ? $currentYear : $currentYear - 1;
        $defaultFrom = sprintf('%04d-04-01', $fyStartYear);
        $defaultFyEnd = sprintf('%04d-03-31', $fyStartYear + 1);
        $defaultTo = $today > $defaultFyEnd ? $defaultFyEnd : $today;

        $fromInput = $_GET['from_date'] ?? $defaultFrom;
        $toInput = $_GET['to_date'] ?? $defaultTo;

        $fromDate = $this->normalizeDate($fromInput, $defaultFrom);
        $toDate = $this->normalizeDate($toInput, $defaultTo);

        if ($fromDate > $toDate) {
            [$fromDate, $toDate] = [$toDate, $fromDate];
        }
        if ($toDate > $defaultFyEnd) {
            $toDate = $defaultFyEnd;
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
