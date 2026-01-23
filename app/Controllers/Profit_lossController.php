<?php

require_once __DIR__ . '/../Core/Controller.php';
require_once __DIR__ . '/../Core/Database.php';

class Profit_lossController extends Controller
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
        $movements = $this->fetchMovements($orgId, $fromDate, $toDate);
        $sections = $this->buildSections($movements);
        $totals = $this->calculateTotals($sections);

        $content = $this->renderView('profit_loss/index', [
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'sections' => $sections,
            'totals' => $totals,
            'netProfit' => $totals['Income'] - $totals['Expenses'],
        ]);

        $this->render('layout', ['content' => $content]);
    }

    private function fetchMovements(int $orgId, string $fromDate, string $toDate): array
    {
        $sql = 'SELECT a.id,
                       a.name,
                       a.code,
                       a.account_type,
                       ag.code AS group_code,
                       COALESCE(SUM(CASE WHEN j.voucher_date BETWEEN :from_date AND :to_date THEN jl.debit_amount ELSE 0 END), 0) AS period_debit,
                       COALESCE(SUM(CASE WHEN j.voucher_date BETWEEN :from_date AND :to_date THEN jl.credit_amount ELSE 0 END), 0) AS period_credit
                FROM accounts a
                LEFT JOIN account_groups ag ON ag.id = a.account_group_id
                LEFT JOIN journal_lines jl ON jl.account_id = a.id AND jl.org_id = a.org_id
                LEFT JOIN journals j ON j.id = jl.journal_id AND j.org_id = jl.org_id
                WHERE a.org_id = :org_id AND a.is_group = 0 AND a.status = 1
                GROUP BY a.id, a.name, a.code, a.account_type, ag.code
                ORDER BY ag.name, a.name';

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'org_id' => $orgId,
            'from_date' => $fromDate,
            'to_date' => $toDate,
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function buildSections(array $rows): array
    {
        $sections = [
            'Income' => [],
            'Expenses' => [],
        ];

        foreach ($rows as $row) {
            $bucket = $this->mapBucket($row['account_type'] ?? '', $row['group_code'] ?? '');
            if (!$bucket) {
                continue;
            }
            $debit = (float)$row['period_debit'];
            $credit = (float)$row['period_credit'];
            $amount = $bucket === 'Income' ? ($credit - $debit) : ($debit - $credit);
            if (abs($amount) < 0.005) {
                continue;
            }
            $sections[$bucket][] = [
                'name' => $row['name'],
                'code' => $row['code'],
                'amount' => $amount,
            ];
        }

        return $sections;
    }

    private function calculateTotals(array $sections): array
    {
        $totals = [
            'Income' => 0.0,
            'Expenses' => 0.0,
        ];

        foreach ($sections as $bucket => $entries) {
            foreach ($entries as $entry) {
                $totals[$bucket] += $entry['amount'];
            }
        }

        return $totals;
    }

    private function mapBucket(string $type, string $groupCode): ?string
    {
        $type = strtolower($type);
        $group = strtoupper($groupCode);

        if (in_array($type, ['income', 'revenue'], true) || $group === 'INC') {
            return 'Income';
        }
        if (in_array($type, ['expense', 'expenses'], true) || $group === 'EXP') {
            return 'Expenses';
        }
        return null;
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
