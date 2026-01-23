<?php

require_once __DIR__ . '/../Core/Controller.php';
require_once __DIR__ . '/../Core/Database.php';

class Balance_sheetController extends Controller
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
    }

    public function index(): void
    {
        $orgId = $this->currentOrgId();
        $asOf = $this->resolveAsOfDate();
        $sections = $this->buildSections($orgId, $asOf);
        $totals = $this->computeTotals($sections);

        $content = $this->renderView('balance_sheet/index', [
            'sections' => $sections,
            'asOf' => $asOf,
            'totals' => $totals,
        ]);

        $this->render('layout', ['content' => $content]);
    }

    private function buildSections(int $orgId, string $asOf): array
    {
        $buckets = [
            'Assets' => [],
            'Liabilities' => [],
            'Equity' => [],
        ];

        foreach ($this->fetchBalances($orgId, $asOf) as $row) {
            $balance = (float)$row['balance'];
            if (abs($balance) < 0.005) {
                continue;
            }
            $bucket = $this->mapAccountType($row['account_type'] ?? '', $row['group_code'] ?? '');
            $buckets[$bucket][] = [
                'name' => $row['name'],
                'code' => $row['code'],
                'balance' => $balance,
            ];
        }

        return $buckets;
    }

    private function fetchBalances(int $orgId, string $asOf): array
    {
        $sql = 'SELECT a.id,
                       a.name,
                       a.code,
                       a.account_type,
                       ag.code AS group_code,
                       a.opening_balance + COALESCE(SUM(CASE WHEN j.voucher_date <= :as_of THEN jl.debit_amount - jl.credit_amount ELSE 0 END), 0) AS balance
                FROM accounts a
                LEFT JOIN account_groups ag ON ag.id = a.account_group_id
                LEFT JOIN journal_lines jl ON jl.account_id = a.id AND jl.org_id = a.org_id
                LEFT JOIN journals j ON j.id = jl.journal_id AND j.org_id = jl.org_id
                WHERE a.org_id = :org_id AND a.is_group = 0 AND a.status = 1
                GROUP BY a.id, a.name, a.code, a.account_type, ag.code, a.opening_balance
                ORDER BY ag.name, a.name';

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'org_id' => $orgId,
            'as_of' => $asOf,
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function mapAccountType(string $type, string $groupCode): string
    {
        $type = strtolower($type);
        $group = strtoupper($groupCode);

        if (in_array($type, ['asset', 'assets'], true) || $group === 'AST') {
            return 'Assets';
        }
        if (in_array($type, ['liability', 'liabilities'], true) || $group === 'LIB') {
            return 'Liabilities';
        }

        return 'Equity';
    }

    private function computeTotals(array $sections): array
    {
        $totals = [
            'Assets' => 0.0,
            'Liabilities' => 0.0,
            'Equity' => 0.0,
        ];

        foreach ($sections as $name => $entries) {
            foreach ($entries as $entry) {
                $totals[$name] += $entry['balance'];
            }
        }

        return $totals;
    }

    private function resolveAsOfDate(): string
    {
        $input = $_GET['as_of'] ?? date('Y-m-d');
        $dt = DateTime::createFromFormat('Y-m-d', $input);
        if ($dt && $dt->format('Y-m-d') === $input) {
            return $input;
        }
        return date('Y-m-d');
    }

    private function currentOrgId(): int
    {
        if (!empty($_GET['org_id'])) {
            return (int)$_GET['org_id'];
        }
        return (int)($_SESSION['user']['org_id'] ?? 0);
    }
}
