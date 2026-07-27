<?php

require_once __DIR__ . '/../Core/Controller.php';
require_once __DIR__ . '/../Core/Database.php';

class AccountGroupsController extends Controller
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
    }

    public function index(): void
    {
        $orgId = $this->currentOrgId();
        $selectedGroupId = (int) ($_GET['group_id'] ?? 0);
        $selectedAccountId = (int) ($_GET['account_id'] ?? 0);
        $search = trim((string) ($_GET['search'] ?? ''));

        $groups = $this->fetchGroups($orgId, $search);
        $groupIds = array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $groups);
        if ($selectedGroupId > 0 && !in_array($selectedGroupId, $groupIds, true)) {
            $selectedGroupId = 0;
        }

        $ledgers = $selectedGroupId > 0 ? $this->fetchLedgersByGroup($orgId, $selectedGroupId) : [];
        $ledgerIds = array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $ledgers);
        if ($selectedAccountId > 0 && !in_array($selectedAccountId, $ledgerIds, true)) {
            $selectedAccountId = 0;
        }

        $selectedGroup = null;
        foreach ($groups as $group) {
            if ((int) ($group['id'] ?? 0) === $selectedGroupId) {
                $selectedGroup = $group;
                break;
            }
        }

        $selectedLedger = null;
        foreach ($ledgers as $ledger) {
            if ((int) ($ledger['id'] ?? 0) === $selectedAccountId) {
                $selectedLedger = $ledger;
                break;
            }
        }

        $transactions = $selectedAccountId > 0 ? $this->fetchTransactions($orgId, $selectedAccountId) : [];

        $content = $this->renderView('account_groups/index', [
            'groups' => $groups,
            'ledgers' => $ledgers,
            'transactions' => $transactions,
            'selectedGroupId' => $selectedGroupId,
            'selectedAccountId' => $selectedAccountId,
            'selectedGroup' => $selectedGroup,
            'selectedLedger' => $selectedLedger,
            'search' => $search,
        ]);

        $this->render('layout', ['content' => $content]);
    }

    private function fetchGroups(int $orgId, string $search): array
    {
        $sql = 'SELECT ag.id,
                       ag.name,
                       ag.code,
                       ag.tally_group_name,
                       COUNT(DISTINCT a.id) AS ledger_count,
                       COALESCE(SUM(a.opening_balance), 0) AS total_opening,
                       COALESCE(SUM(jl.debit_amount), 0) AS total_debit,
                       COALESCE(SUM(jl.credit_amount), 0) AS total_credit
                FROM account_groups ag
                LEFT JOIN accounts a
                    ON a.account_group_id = ag.id
                   AND (a.org_id = :org_id OR a.org_id = 0 OR a.org_id IS NULL)
                   AND (a.is_group = 0 OR a.is_group IS NULL)
                   AND (a.status = 1 OR a.status IS NULL)
                LEFT JOIN journal_lines jl
                    ON jl.account_id = a.id
                   AND jl.org_id = :org_id
                WHERE ag.status = 1';
        $params = ['org_id' => $orgId];
        if ($search !== '') {
            $sql .= ' AND (LOWER(ag.name) LIKE :term OR LOWER(ag.code) LIKE :term OR LOWER(ag.tally_group_name) LIKE :term)';
            $params['term'] = '%' . strtolower($search) . '%';
        }
        $sql .= ' GROUP BY ag.id, ag.name, ag.code, ag.tally_group_name
                  ORDER BY ag.name ASC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return array_map(static function (array $row): array {
            $balance = (float) ($row['total_opening'] ?? 0)
                + (float) ($row['total_debit'] ?? 0)
                - (float) ($row['total_credit'] ?? 0);
            return [
                'id' => (int) ($row['id'] ?? 0),
                'name' => (string) ($row['name'] ?? ''),
                'code' => (string) ($row['code'] ?? ''),
                'tally_group_name' => (string) ($row['tally_group_name'] ?? ''),
                'ledger_count' => (int) ($row['ledger_count'] ?? 0),
                'closing_balance' => $balance,
            ];
        }, $rows);
    }

    private function fetchLedgersByGroup(int $orgId, int $groupId): array
    {
        $sql = 'SELECT a.id,
                       a.name,
                       a.code,
                       a.account_type,
                       a.opening_balance,
                       COALESCE(SUM(jl.debit_amount), 0) AS total_debit,
                       COALESCE(SUM(jl.credit_amount), 0) AS total_credit,
                       COUNT(DISTINCT j.id) AS voucher_count,
                       MAX(j.voucher_date) AS last_activity
                FROM accounts a
                LEFT JOIN journal_lines jl
                    ON jl.account_id = a.id
                   AND jl.org_id = :org_id
                LEFT JOIN journals j
                    ON j.id = jl.journal_id
                   AND j.org_id = jl.org_id
                WHERE a.account_group_id = :group_id
                  AND (a.org_id = :org_id OR a.org_id = 0 OR a.org_id IS NULL)
                  AND (a.is_group = 0 OR a.is_group IS NULL)
                  AND (a.status = 1 OR a.status IS NULL)
                GROUP BY a.id, a.name, a.code, a.account_type, a.opening_balance
                ORDER BY a.name ASC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'org_id' => $orgId,
            'group_id' => $groupId,
        ]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return array_map(static function (array $row): array {
            $balance = (float) ($row['opening_balance'] ?? 0)
                + (float) ($row['total_debit'] ?? 0)
                - (float) ($row['total_credit'] ?? 0);
            return [
                'id' => (int) ($row['id'] ?? 0),
                'name' => (string) ($row['name'] ?? ''),
                'code' => (string) ($row['code'] ?? ''),
                'account_type' => (string) ($row['account_type'] ?? ''),
                'voucher_count' => (int) ($row['voucher_count'] ?? 0),
                'last_activity' => (string) ($row['last_activity'] ?? ''),
                'closing_balance' => $balance,
            ];
        }, $rows);
    }

    private function fetchTransactions(int $orgId, int $accountId): array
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
                       GROUP_CONCAT(DISTINCT other_acc.name ORDER BY other.line_no SEPARATOR ", ") AS counterpart
                FROM journal_lines jl
                INNER JOIN journals j
                    ON j.id = jl.journal_id
                   AND j.org_id = jl.org_id
                LEFT JOIN journal_lines other
                    ON other.journal_id = jl.journal_id
                   AND other.org_id = jl.org_id
                   AND other.id <> jl.id
                LEFT JOIN accounts other_acc
                    ON other_acc.id = other.account_id
                WHERE jl.org_id = :org_id
                  AND jl.account_id = :account_id
                GROUP BY jl.id, jl.line_no, j.id, j.voucher_date, j.voucher_number, j.voucher_type, j.narration,
                         jl.debit_amount, jl.credit_amount, jl.narration, j.reference_module, j.reference_id
                ORDER BY j.voucher_date DESC, j.voucher_number DESC, jl.line_no DESC
                LIMIT 200';

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'org_id' => $orgId,
            'account_id' => $accountId,
        ]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $transactions = [];
        foreach ($rows as $row) {
            $transactions[] = [
                'journal_id' => (int) ($row['journal_id'] ?? 0),
                'line_no' => (int) ($row['line_no'] ?? 0),
                'voucher_date' => (string) ($row['voucher_date'] ?? ''),
                'voucher_number' => (string) ($row['voucher_number'] ?? ''),
                'voucher_type' => (string) ($row['voucher_type'] ?? ''),
                'particulars' => $this->buildParticulars($row),
                'narration' => (string) (($row['line_narration'] ?: $row['voucher_narration']) ?? ''),
                'debit_amount' => (float) ($row['debit_amount'] ?? 0),
                'credit_amount' => (float) ($row['credit_amount'] ?? 0),
                'reference_link' => $this->buildReferenceLink($row['reference_module'] ?? '', $row['reference_id'] ?? ''),
            ];
        }

        return $transactions;
    }

    private function buildParticulars(array $row): string
    {
        $counterpart = trim((string) ($row['counterpart'] ?? ''));
        if ($counterpart === '') {
            $counterpart = 'Adjustment';
        }
        $prefix = ((float) ($row['debit_amount'] ?? 0) > 0) ? 'To ' : 'By ';
        return $prefix . $counterpart;
    }

    private function buildReferenceLink($module, $referenceId): ?string
    {
        $module = trim((string) ($module ?? ''));
        $referenceId = trim((string) ($referenceId ?? ''));
        if ($module === '' || $referenceId === '') {
            return null;
        }
        return '?model=' . rawurlencode($module) . '&action=show&id=' . rawurlencode($referenceId);
    }
}