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
        $status = trim((string)($_GET['status'] ?? ''));
        $message = trim((string)($_GET['message'] ?? ''));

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
            'status' => $status,
            'message' => $message,
        ]);

        $this->render('layout', ['content' => $content]);
    }

    public function companyLedgers(): void
    {
        $this->renderPartyLedgerReport('companies', 'Company Ledgers');
    }

    public function vendorLedgers(): void
    {
        $this->renderPartyLedgerReport('vendors', 'Vendor Ledgers');
    }

    public function store(array $request): void
    {
        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            http_response_code(405);
            echo 'Method not allowed.';
            return;
        }

        $orgId = $this->currentOrgId();
        $accountId = (int)($request['account_id'] ?? 0);
        [$fromDate, $toDate] = $this->resolveDateRange();
        $search = trim((string)($request['search'] ?? ''));

        if ($orgId <= 0 || $accountId <= 0) {
            $this->redirectToLedger($accountId, $fromDate, $toDate, $search, 'error', 'Invalid organisation or account.');
        }

        $account = $this->findAccount($orgId, $accountId);
        if (!$account) {
            $this->redirectToLedger($accountId, $fromDate, $toDate, $search, 'error', 'Account not found or not accessible.');
        }

        $openingRaw = trim((string)($request['opening_balance'] ?? ''));
        $openingValue = $this->parseAmount($openingRaw);
        if ($openingValue === null) {
            $this->redirectToLedger($accountId, $fromDate, $toDate, $search, 'error', 'Enter a valid opening balance.');
        }

        $stmt = $this->db->prepare('UPDATE accounts
            SET opening_balance = :opening_balance
            WHERE id = :id
              AND (org_id = :org_id OR org_id = 0 OR org_id IS NULL)
            LIMIT 1');
        $stmt->execute([
            'opening_balance' => $openingValue,
            'id' => $accountId,
            'org_id' => $orgId,
        ]);

        if ($stmt->rowCount() <= 0) {
            $this->redirectToLedger($accountId, $fromDate, $toDate, $search, 'error', 'Opening balance was not updated.');
        }

        $this->redirectToLedger($accountId, $fromDate, $toDate, $search, 'success', 'Opening balance updated successfully.');
    }

    private function renderPartyLedgerReport(string $partyModule, string $title): void
    {
        $orgId = $this->currentOrgId();
        [$fromDate, $toDate] = $this->resolveDateRange();
        $selectedPartyId = (int) ($_GET['party_id'] ?? 0);
        $parties = $this->fetchPartyAccounts($orgId, $partyModule);

        $selectedParty = null;
        $openingBalance = 0.0;
        $entries = [];
        $periodDebit = 0.0;
        $periodCredit = 0.0;
        $closingBalance = 0.0;

        if ($selectedPartyId > 0) {
            $selectedParty = $this->findPartyAccount($orgId, $partyModule, $selectedPartyId);
            if ($selectedParty) {
                $accountId = (int) ($selectedParty['account_id'] ?? 0);
                if ($accountId > 0) {
                    $openingBalance = $this->calculateOpeningBalance($orgId, $accountId, $fromDate);
                    $entries = $this->fetchEntries($orgId, $accountId, $fromDate, $toDate);
                    $periodDebit = array_sum(array_column($entries, 'debit_amount'));
                    $periodCredit = array_sum(array_column($entries, 'credit_amount'));
                    $closingBalance = $openingBalance + $periodDebit - $periodCredit;
                }
            }
        }

        $content = $this->renderView('ledgers/party_ledger', [
            'title' => $title,
            'partyModule' => $partyModule,
            'parties' => $parties,
            'selectedPartyId' => $selectedPartyId,
            'selectedParty' => $selectedParty,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'openingBalance' => $openingBalance,
            'entries' => $entries,
            'periodDebit' => $periodDebit,
            'periodCredit' => $periodCredit,
            'closingBalance' => $closingBalance,
            'orgName' => $this->resolveOrganisationName($orgId),
        ]);

        $this->render('layout', ['content' => $content]);
    }

    private function fetchPartyAccounts(int $orgId, string $partyModule): array
    {
        $partyTable = $partyModule === 'vendors' ? 'vendors' : 'companies';
        $partyNameCol = $partyModule === 'vendors' ? 'vendor_name' : 'company_name';
        $partyGstCol = $partyModule === 'vendors' ? 'vendor_gst' : 'company_gst';

        $sql = 'SELECT a.id AS account_id,
                       a.row_id AS party_id,
                       p.`' . $partyNameCol . '` AS party_name,
                       p.`' . $partyGstCol . '` AS gstin
                FROM accounts a
                LEFT JOIN `' . $partyTable . '` p ON p.id = a.row_id
                WHERE a.module = :module
                  AND (a.org_id = :org_id OR a.org_id = 0 OR a.org_id IS NULL)
                  AND a.is_group = 0
                  AND (a.status = 1 OR a.status IS NULL)
                ORDER BY p.`' . $partyNameCol . '` ASC, a.name ASC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'module' => $partyModule,
            'org_id' => $orgId,
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function findPartyAccount(int $orgId, string $partyModule, int $partyId): ?array
    {
        if ($partyId <= 0) {
            return null;
        }
        $partyTable = $partyModule === 'vendors' ? 'vendors' : 'companies';
        $partyNameCol = $partyModule === 'vendors' ? 'vendor_name' : 'company_name';
        $partyGstCol = $partyModule === 'vendors' ? 'vendor_gst' : 'company_gst';

        $sql = 'SELECT a.id AS account_id,
                       a.row_id AS party_id,
                       a.name AS account_name,
                       p.`' . $partyNameCol . '` AS party_name,
                       p.`' . $partyGstCol . '` AS gstin
                FROM accounts a
                LEFT JOIN `' . $partyTable . '` p ON p.id = a.row_id
                WHERE a.module = :module
                  AND a.row_id = :party_id
                  AND (a.org_id = :org_id OR a.org_id = 0 OR a.org_id IS NULL)
                  AND a.is_group = 0
                  AND (a.status = 1 OR a.status IS NULL)
                LIMIT 1';

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'module' => $partyModule,
            'party_id' => $partyId,
            'org_id' => $orgId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private function resolveOrganisationName(int $orgId): string
    {
        if ($orgId <= 0) {
            return 'Organisation';
        }
        $stmt = $this->db->prepare('SELECT firm_name FROM organisations WHERE id = ? LIMIT 1');
        $stmt->execute([$orgId]);
        $name = (string) ($stmt->fetchColumn() ?: 'Organisation');
        return $name;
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
                   j.reference_id
                FROM journal_lines jl
                INNER JOIN journals j ON j.id = jl.journal_id AND j.org_id = jl.org_id
                WHERE jl.org_id = :org_id
                  AND jl.account_id = :account_id
                  AND j.voucher_date BETWEEN :from_date AND :to_date
                ORDER BY j.voucher_date, j.voucher_number, jl.line_no';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'org_id' => $orgId,
            'account_id' => $accountId,
            'from_date' => $fromDate,
            'to_date' => $toDate,
        ]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $journalIds = array_values(array_unique(array_map(static fn($row) => (int)$row['journal_id'], $rows)));
        $linesByJournal = $this->fetchJournalLinesByJournalIds($orgId, $journalIds);

        $entries = [];
        foreach ($rows as $row) {
            $journalId = (int)$row['journal_id'];
            $ownLineId = (int)$row['id'];
            $counterpartLines = [];
            foreach ($linesByJournal[$journalId] ?? [] as $line) {
                if ((int)$line['id'] === $ownLineId) {
                    continue;
                }
                $counterpartLines[] = [
                    'account_name' => $line['account_name'] !== null && $line['account_name'] !== '' ? $line['account_name'] : 'Adjustment',
                    'debit_amount' => (float)$line['debit_amount'],
                    'credit_amount' => (float)$line['credit_amount'],
                ];
            }
            $entries[] = [
                'journal_id' => $journalId,
                'line_no' => (int)$row['line_no'],
                'voucher_date' => $row['voucher_date'],
                'voucher_number' => $row['voucher_number'],
                'voucher_type' => $row['voucher_type'],
                'particulars' => $this->buildParticulars($row, $counterpartLines),
                'narration' => $row['line_narration'] ?: $row['voucher_narration'],
                'debit_amount' => (float)$row['debit_amount'],
                'credit_amount' => (float)$row['credit_amount'],
                'reference_module' => $row['reference_module'],
                'reference_id' => $row['reference_id'],
                'reference_link' => $this->buildReferenceLink($row['reference_module'], $row['reference_id']),
                'counterpart_lines' => $counterpartLines,
            ];
        }
        return $entries;
    }

    private function fetchJournalLinesByJournalIds(int $orgId, array $journalIds): array
    {
        if (empty($journalIds)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($journalIds), '?'));
        $sql = 'SELECT jl.id, jl.journal_id, jl.debit_amount, jl.credit_amount, jl.line_no, a.name AS account_name
                FROM journal_lines jl
                LEFT JOIN accounts a ON a.id = jl.account_id
                WHERE jl.org_id = ? AND jl.journal_id IN (' . $placeholders . ')
                ORDER BY jl.journal_id, jl.line_no';
        $stmt = $this->db->prepare($sql);
        $stmt->execute(array_merge([$orgId], $journalIds));
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(int)$row['journal_id']][] = $row;
        }
        return $grouped;
    }

    private function buildParticulars(array $row, array $counterpartLines): string
    {
        $names = [];
        foreach ($counterpartLines as $line) {
            $name = trim((string)($line['account_name'] ?? ''));
            if ($name !== '' && !in_array($name, $names, true)) {
                $names[] = $name;
            }
        }
        $counterpart = !empty($names) ? implode(', ', $names) : 'Adjustment';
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

    private function parseAmount(string $value): ?float
    {
        $normalized = str_replace(',', '', $value);
        if ($normalized === '' || !is_numeric($normalized)) {
            return null;
        }
        return round((float)$normalized, 2);
    }

    private function redirectToLedger(
        int $accountId,
        string $fromDate,
        string $toDate,
        string $search,
        string $status,
        string $message
    ): void {
        $query = '?model=ledgers&action=index';
        if ($accountId > 0) {
            $query .= '&account_id=' . rawurlencode((string)$accountId);
        }
        if ($fromDate !== '') {
            $query .= '&from_date=' . rawurlencode($fromDate);
        }
        if ($toDate !== '') {
            $query .= '&to_date=' . rawurlencode($toDate);
        }
        if ($search !== '') {
            $query .= '&search=' . rawurlencode($search);
        }
        if ($status !== '') {
            $query .= '&status=' . rawurlencode($status);
        }
        if ($message !== '') {
            $query .= '&message=' . rawurlencode($message);
        }

        header('Location: ' . $query);
        exit;
    }

}
