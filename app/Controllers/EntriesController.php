<?php

require_once __DIR__ . '/../Core/Controller.php';
require_once __DIR__ . '/../Core/Database.php';
require_once __DIR__ . '/../Accounting/Services/AccountingService.php';

class EntriesController extends Controller
{
    private AccountingService $service;
    private PDO $db;

    public function __construct()
    {
        $this->service = new AccountingService();
        $this->db = Database::getInstance()->getConnection();
    }

    public function index(): void
    {
        $orgId = $this->currentOrgId();
        $activeTab = strtolower(trim((string) ($_GET['tab'] ?? 'journal')));
        $tabConfigs = $this->tabConfigs();
        if (!isset($tabConfigs[$activeTab])) {
            $activeTab = 'journal';
        }

        $voucherTypes = $this->service->listVoucherTypes();
        $mappedTypeByTab = $this->mapVoucherTypesByTab($voucherTypes, $tabConfigs);
        $accounts = $this->listAccounts($orgId);
        $cashAccount = $this->findCashAccount($accounts);
        $paymentModeAccounts = $this->filterPaymentModeAccounts($accounts);
        $bankModeAccounts = $this->filterBankModeAccounts($accounts);
        $balanceAccounts = $paymentModeAccounts;
        if ($cashAccount) {
            $exists = false;
            foreach ($balanceAccounts as $account) {
                if ((int) ($account['id'] ?? 0) === (int) ($cashAccount['id'] ?? 0)) {
                    $exists = true;
                    break;
                }
            }
            if (!$exists) {
                $balanceAccounts[] = $cashAccount;
            }
        }
        $accountBalances = $this->calculateAccountBalances($orgId, $balanceAccounts);
        $cashBalance = $cashAccount ? ($accountBalances[(int) ($cashAccount['id'] ?? 0)] ?? 0.0) : null;
        $bankBalances = [];
        foreach ($bankModeAccounts as $account) {
            $id = (int) ($account['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $bankBalances[] = [
                'id' => $id,
                'name' => (string) ($account['name'] ?? ''),
                'code' => (string) ($account['code'] ?? ''),
                'balance' => $accountBalances[$id] ?? 0.0,
            ];
        }
        $vouchers = $this->service->listVouchers($orgId, ['limit' => 200]);
        $tabRows = $this->groupVouchersByTab($vouchers, $mappedTypeByTab);

        $content = $this->renderView('entries/index', [
            'tabConfigs' => $tabConfigs,
            'activeTab' => $activeTab,
            'accounts' => $accounts,
            'cashAccount' => $cashAccount,
            'cashBalance' => $cashBalance,
            'paymentModeAccounts' => $paymentModeAccounts,
            'bankModeAccounts' => $bankModeAccounts,
            'bankBalances' => $bankBalances,
            'tabRows' => $tabRows,
            'mappedTypeByTab' => $mappedTypeByTab,
            'status' => (string) ($_GET['status'] ?? ''),
            'message' => (string) ($_GET['message'] ?? ''),
        ]);

        $this->render('layout', ['content' => $content]);
    }

    public function store(): void
    {
        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            http_response_code(405);
            echo 'Method not allowed.';
            return;
        }

        try {
            $orgId = $this->currentOrgId();
            if ($orgId <= 0) {
                throw new InvalidArgumentException('Active organisation is required.');
            }

            $tabConfigs = $this->tabConfigs();
            $tab = strtolower(trim((string) ($_POST['voucher_kind'] ?? 'journal')));
            if (!isset($tabConfigs[$tab])) {
                $tab = 'journal';
            }

            $voucherTypeId = (int) ($_POST['voucher_type_id'] ?? 0);
            if ($voucherTypeId <= 0) {
                throw new InvalidArgumentException('Voucher type is required for this entry.');
            }

            $amount = round((float) ($_POST['amount'] ?? 0), 2);
            if ($amount <= 0) {
                throw new InvalidArgumentException('Amount must be greater than zero.');
            }

            $voucherDate = (string) ($_POST['voucher_date'] ?? date('Y-m-d'));
            $referenceNo = trim((string) ($_POST['reference_no'] ?? ''));
            $narration = trim((string) ($_POST['narration'] ?? ''));
            $accounts = $this->listAccounts($orgId);
            $cashAccount = $this->findCashAccount($accounts);
            $paymentModeAccounts = $this->filterPaymentModeAccounts($accounts);
            $bankModeAccounts = $this->filterBankModeAccounts($accounts);

            if ($tab === 'journal') {
                $debitId = (int) ($_POST['debit_account_id'] ?? 0);
                $creditId = (int) ($_POST['credit_account_id'] ?? 0);
                if ($debitId <= 0 || $creditId <= 0) {
                    throw new InvalidArgumentException('Select both debit and credit accounts.');
                }
                if ($debitId === $creditId) {
                    throw new InvalidArgumentException('Debit and credit accounts cannot be the same.');
                }
                $lines = [
                    ['account_id' => $debitId, 'debit_amount' => $amount, 'credit_amount' => 0, 'narration' => $narration],
                    ['account_id' => $creditId, 'debit_amount' => 0, 'credit_amount' => $amount, 'narration' => $narration],
                ];
            } elseif ($tab === 'payment') {
                $drId = (int) ($_POST['primary_account_id'] ?? 0);
                $crId = (int) ($_POST['counter_account_id'] ?? 0);
                if ($drId <= 0 || $crId <= 0) {
                    throw new InvalidArgumentException('Select both Dr and Cr accounts.');
                }
                if ($drId === $crId) {
                    throw new InvalidArgumentException('Dr and Cr accounts cannot be the same.');
                }
                $allowedCr = [];
                foreach ($paymentModeAccounts as $acc) {
                    $allowedCr[(int) ($acc['id'] ?? 0)] = true;
                }
                if (!isset($allowedCr[$crId])) {
                    throw new InvalidArgumentException('Cr account must be a Cash/Bank ledger.');
                }
                $lines = [
                    ['account_id' => $drId, 'debit_amount' => $amount, 'credit_amount' => 0, 'narration' => $narration],
                    ['account_id' => $crId, 'debit_amount' => 0, 'credit_amount' => $amount, 'narration' => $narration],
                ];
            } elseif ($tab === 'receipt') {
                $drId = (int) ($_POST['primary_account_id'] ?? 0);
                $crId = (int) ($_POST['counter_account_id'] ?? 0);
                if ($drId <= 0 || $crId <= 0) {
                    throw new InvalidArgumentException('Select both Dr and Cr accounts.');
                }
                if ($drId === $crId) {
                    throw new InvalidArgumentException('Dr and Cr accounts cannot be the same.');
                }
                $allowedDr = [];
                foreach ($paymentModeAccounts as $acc) {
                    $allowedDr[(int) ($acc['id'] ?? 0)] = true;
                }
                if (!isset($allowedDr[$drId])) {
                    throw new InvalidArgumentException('Dr account must be a Cash/Bank ledger.');
                }
                $lines = [
                    ['account_id' => $drId, 'debit_amount' => $amount, 'credit_amount' => 0, 'narration' => $narration],
                    ['account_id' => $crId, 'debit_amount' => 0, 'credit_amount' => $amount, 'narration' => $narration],
                ];
            } elseif ($tab === 'deposit') {
                if (!$cashAccount) {
                    throw new InvalidArgumentException('Cash account not found. Create a CASH ledger first.');
                }
                $bankId = (int) ($_POST['primary_account_id'] ?? 0);
                if ($bankId <= 0) {
                    throw new InvalidArgumentException('Select the bank account for deposit.');
                }
                if ($bankId === (int) $cashAccount['id']) {
                    throw new InvalidArgumentException('Deposit account cannot be the cash ledger.');
                }
                $allowedBank = [];
                foreach ($bankModeAccounts as $acc) {
                    $allowedBank[(int) ($acc['id'] ?? 0)] = true;
                }
                if (!isset($allowedBank[$bankId])) {
                    throw new InvalidArgumentException('Dr account must be a Bank payment-mode ledger.');
                }
                $lines = [
                    ['account_id' => $bankId, 'debit_amount' => $amount, 'credit_amount' => 0, 'narration' => $narration],
                    ['account_id' => (int) $cashAccount['id'], 'debit_amount' => 0, 'credit_amount' => $amount, 'narration' => $narration],
                ];
            } elseif ($tab === 'withdrawal') {
                if (!$cashAccount) {
                    throw new InvalidArgumentException('Cash account not found. Create a CASH ledger first.');
                }
                $bankId = (int) ($_POST['counter_account_id'] ?? 0);
                if ($bankId <= 0) {
                    throw new InvalidArgumentException('Select the bank account for withdrawal.');
                }
                if ($bankId === (int) $cashAccount['id']) {
                    throw new InvalidArgumentException('Withdrawal account cannot be the cash ledger.');
                }
                $allowedBank = [];
                foreach ($bankModeAccounts as $acc) {
                    $allowedBank[(int) ($acc['id'] ?? 0)] = true;
                }
                if (!isset($allowedBank[$bankId])) {
                    throw new InvalidArgumentException('Cr account must be a Bank payment-mode ledger.');
                }
                $lines = [
                    ['account_id' => (int) $cashAccount['id'], 'debit_amount' => $amount, 'credit_amount' => 0, 'narration' => $narration],
                    ['account_id' => $bankId, 'debit_amount' => 0, 'credit_amount' => $amount, 'narration' => $narration],
                ];
            } else {
                $drId = (int) ($_POST['primary_account_id'] ?? 0);
                $crId = (int) ($_POST['counter_account_id'] ?? 0);
                if ($drId <= 0 || $crId <= 0) {
                    throw new InvalidArgumentException('Select both Dr and Cr accounts.');
                }
                if ($drId === $crId) {
                    throw new InvalidArgumentException('Dr and Cr accounts cannot be the same.');
                }
                $lines = [
                    ['account_id' => $drId, 'debit_amount' => $amount, 'credit_amount' => 0, 'narration' => $narration],
                    ['account_id' => $crId, 'debit_amount' => 0, 'credit_amount' => $amount, 'narration' => $narration],
                ];
            }

            $payload = [
                'voucher_type_id' => $voucherTypeId,
                'voucher_date' => $voucherDate,
                'reference_no' => $referenceNo !== '' ? $referenceNo : null,
                'narration' => $narration !== '' ? $narration : null,
                'reference_module' => 'entries',
                'reference_id' => 0,
                'user_id' => $this->currentUserId(),
                'lines' => $lines,
            ];

            $this->service->createVoucher($orgId, $payload);
            $this->redirectToIndex($tab, 'success', 'Entry posted successfully.');
        } catch (Throwable $e) {
            $tab = strtolower(trim((string) ($_POST['voucher_kind'] ?? 'journal')));
            if ($tab === '') {
                $tab = 'journal';
            }
            $this->redirectToIndex($tab, 'error', $e->getMessage());
        }
    }

    /**
     * Edit form for a manual entry — only entries not linked to another
     * module (vouchers.module === 'entries') can be opened here.
     */
    public function edit($id): void
    {
        $orgId = $this->currentOrgId();
        $voucherId = (int) $id;
        try {
            $data = $this->service->getVoucher($orgId, $voucherId);
        } catch (Throwable $e) {
            $this->renderEntryError('Entry not found.');
            return;
        }
        if (($data['voucher']['module'] ?? '') !== 'entries') {
            $this->renderEntryError('This entry is linked to another record (' . htmlspecialchars((string) ($data['voucher']['module'] ?? '')) . ') and can only be edited from there.');
            return;
        }

        $accounts = $this->listAccounts($orgId);
        $content = $this->renderView('entries/edit', [
            'voucher' => $data['voucher'],
            'lines' => $data['lines'],
            'accounts' => $accounts,
            'status' => (string) ($_GET['status'] ?? ''),
            'message' => (string) ($_GET['message'] ?? ''),
        ]);
        $this->render('layout', ['content' => $content]);
    }

    public function update($id): void
    {
        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            http_response_code(405);
            echo 'Method not allowed.';
            return;
        }
        $orgId = $this->currentOrgId();
        $voucherId = (int) $id;
        try {
            $voucherDate = (string) ($_POST['voucher_date'] ?? date('Y-m-d'));
            $referenceNo = trim((string) ($_POST['reference_no'] ?? ''));
            $narration = trim((string) ($_POST['narration'] ?? ''));

            $lines = [];
            foreach ((array) ($_POST['lines'] ?? []) as $line) {
                $accountId = (int) ($line['account_id'] ?? 0);
                if ($accountId <= 0) {
                    continue;
                }
                $lines[] = [
                    'account_id' => $accountId,
                    'debit_amount' => (float) ($line['debit_amount'] ?? 0),
                    'credit_amount' => (float) ($line['credit_amount'] ?? 0),
                    'narration' => trim((string) ($line['narration'] ?? '')) ?: null,
                ];
            }

            $this->service->updateVoucher($orgId, $voucherId, [
                'voucher_date' => $voucherDate,
                'reference_no' => $referenceNo !== '' ? $referenceNo : null,
                'narration' => $narration !== '' ? $narration : null,
                'lines' => $lines,
            ]);
            $this->redirectToEdit($voucherId, 'success', 'Entry updated successfully.');
        } catch (Throwable $e) {
            $this->redirectToEdit($voucherId, 'error', $e->getMessage());
        }
    }

    public function delete($id): void
    {
        $orgId = $this->currentOrgId();
        $voucherId = (int) $id;
        try {
            $this->service->deleteVoucher($orgId, $voucherId);
            $this->redirectToIndex('journal', 'success', 'Entry deleted successfully.');
        } catch (Throwable $e) {
            $this->redirectToIndex('journal', 'error', $e->getMessage());
        }
    }

    private function renderEntryError(string $message): void
    {
        $content = '<div class="alert alert-danger m-4">' . htmlspecialchars($message) . '</div>'
            . '<div class="m-4"><a href="?model=entries&action=index" class="btn btn-secondary">Back to Entries</a></div>';
        $this->render('layout', ['content' => $content]);
    }

    private function redirectToEdit(int $voucherId, string $status, string $message): void
    {
        $query = '?model=entries&action=edit&id=' . $voucherId . '&status=' . rawurlencode($status) . '&message=' . rawurlencode($message);
        header('Location: ' . $query);
        exit;
    }

    private function listAccounts(int $orgId): array
    {
        if ($orgId <= 0) {
            return [];
        }
                $sql = 'SELECT id, name, code, account_type, module, row_id, opening_balance
                FROM accounts
                                WHERE (org_id = :org_id OR org_id = 0 OR org_id IS NULL)
                  AND (status = 1 OR status IS NULL)
                  AND (is_group = 0 OR is_group IS NULL)
                ORDER BY name ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['org_id' => $orgId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function calculateAccountBalances(int $orgId, array $accounts): array
    {
        $ids = [];
        foreach ($accounts as $account) {
            $id = (int) ($account['id'] ?? 0);
            if ($id > 0) {
                $ids[$id] = true;
            }
        }
        if (empty($ids) || $orgId <= 0) {
            return [];
        }

        $placeholders = [];
        $params = ['org_id' => $orgId];
        $index = 0;
        foreach (array_keys($ids) as $id) {
            $key = 'id' . $index;
            $placeholders[] = ':' . $key;
            $params[$key] = $id;
            $index++;
        }

        $sql = 'SELECT a.id,
                       (COALESCE(a.opening_balance, 0) + COALESCE(SUM(jl.debit_amount - jl.credit_amount), 0)) AS closing_balance
                FROM accounts a
                LEFT JOIN journal_lines jl
                    ON jl.account_id = a.id
                   AND jl.org_id = :org_id
                WHERE a.id IN (' . implode(', ', $placeholders) . ')
                  AND (a.org_id = :org_id OR a.org_id = 0 OR a.org_id IS NULL)
                GROUP BY a.id, a.opening_balance';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $balances = [];
        foreach ($rows as $row) {
            $balances[(int) ($row['id'] ?? 0)] = (float) ($row['closing_balance'] ?? 0);
        }

        return $balances;
    }

    private function findCashAccount(array $accounts): ?array
    {
        foreach ($accounts as $account) {
            $code = strtoupper(trim((string) ($account['code'] ?? '')));
            if ($code === 'CASH') {
                return $account;
            }
        }
        foreach ($accounts as $account) {
            $name = strtoupper(trim((string) ($account['name'] ?? '')));
            if ($name === 'CASH IN HAND' || str_contains($name, 'CASH')) {
                return $account;
            }
        }
        return null;
    }

    private function filterPaymentModeAccounts(array $accounts): array
    {
        $filtered = [];
        foreach ($accounts as $account) {
            $code = strtoupper(trim((string) ($account['code'] ?? '')));
            $name = strtoupper(trim((string) ($account['name'] ?? '')));
            $module = strtolower(trim((string) ($account['module'] ?? '')));
            $type = strtoupper(trim((string) ($account['account_type'] ?? '')));
            if (
                $code === 'CASH'
                || $code === 'BANK'
                || str_contains($name, 'CASH')
                || str_contains($name, 'BANK')
                || str_contains($type, 'BANK')
                || $module === 'org_bank_details'
            ) {
                $filtered[] = $account;
            }
        }
        return $filtered;
    }

    private function filterBankModeAccounts(array $accounts): array
    {
        $filtered = [];
        foreach ($accounts as $account) {
            $code = strtoupper(trim((string) ($account['code'] ?? '')));
            $name = strtoupper(trim((string) ($account['name'] ?? '')));
            $module = strtolower(trim((string) ($account['module'] ?? '')));
            $type = strtoupper(trim((string) ($account['account_type'] ?? '')));
            if ($code === 'BANK' || str_contains($name, 'BANK') || str_contains($type, 'BANK') || $module === 'org_bank_details') {
                $filtered[] = $account;
            }
        }
        return $filtered;
    }

    private function tabConfigs(): array
    {
        return [
            'journal' => [
                'label' => 'Journal',
                'codes' => ['JOURNAL', 'JRNL'],
                'primary_label' => 'Dr Account (To)',
                'counter_label' => 'Cr Account (By)',
                'journal_mode' => true,
            ],
            'payment' => [
                'label' => 'Payment',
                'codes' => ['PAYMENT', 'PMT'],
                'primary_label' => 'Dr Account (Expense/Party)',
                'counter_label' => 'Cr Account (Cash/Bank)',
                'journal_mode' => false,
            ],
            'receipt' => [
                'label' => 'Receipt',
                'codes' => ['RECEIPT', 'RCPT'],
                'primary_label' => 'Dr Account (Cash/Bank)',
                'counter_label' => 'Cr Account (Income/Party)',
                'journal_mode' => false,
            ],
            'deposit' => [
                'label' => 'Deposit',
                'codes' => ['DEPOSIT'],
                'primary_label' => 'Dr Account (Bank)',
                'counter_label' => 'Cr Account (Cash)',
                'journal_mode' => false,
            ],
            'withdrawal' => [
                'label' => 'Withdrawal',
                'codes' => ['WITHDRAWAL'],
                'primary_label' => 'Dr Account (Cash)',
                'counter_label' => 'Cr Account (Bank)',
                'journal_mode' => false,
            ],
            'contra' => [
                'label' => 'Contra',
                'codes' => ['CONTRA'],
                'primary_label' => 'Dr Account (Destination)',
                'counter_label' => 'Cr Account (Source)',
                'journal_mode' => false,
            ],
        ];
    }

    private function mapVoucherTypesByTab(array $voucherTypes, array $tabs): array
    {
        $map = [];
        foreach ($tabs as $tabKey => $tab) {
            $codes = $tab['codes'] ?? [];
            $found = null;
            foreach ($voucherTypes as $type) {
                $code = strtoupper(trim((string) ($type['code'] ?? '')));
                $name = strtoupper(trim((string) ($type['name'] ?? '')));
                foreach ($codes as $candidate) {
                    if ($code === $candidate || $name === $candidate || str_contains($name, $candidate)) {
                        $found = $type;
                        break 2;
                    }
                }
            }
            $map[$tabKey] = $found;
        }
        return $map;
    }

    private function groupVouchersByTab(array $vouchers, array $mappedTypeByTab): array
    {
        $byTypeId = [];
        foreach ($mappedTypeByTab as $tab => $type) {
            if (is_array($type) && !empty($type['id'])) {
                $byTypeId[(int) $type['id']][] = $tab;
            }
        }

        $result = [
            'journal' => [],
            'payment' => [],
            'receipt' => [],
            'deposit' => [],
            'withdrawal' => [],
            'contra' => [],
        ];

        foreach ($vouchers as $row) {
            $typeId = (int) ($row['voucher_type_id'] ?? 0);
            if (!isset($byTypeId[$typeId])) {
                continue;
            }
            foreach ($byTypeId[$typeId] as $tab) {
                $result[$tab][] = $row;
            }
        }

        return $result;
    }

    private function currentUserId(): ?int
    {
        return isset($_SESSION['user']['id']) ? (int) $_SESSION['user']['id'] : null;
    }

    private function redirectToIndex(string $tab, string $status, string $message): void
    {
        $query = '?model=entries&action=index&tab=' . rawurlencode($tab);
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
