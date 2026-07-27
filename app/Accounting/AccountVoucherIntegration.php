<?php

require_once __DIR__ . '/../Core/Database.php';
require_once __DIR__ . '/TaxEngine.php';
require_once __DIR__ . '/AccountIntegration.php';

class AccountVoucherIntegration
{
    public static function sync(array $schema, array $record, ?PDO $connection = null, ?int $userId = null): ?int
    {
        if (empty($schema['accounts_integration_voucher'])) {
            return null;
        }
        $config = $schema['accounts_integration_voucher'];
        $module = strtolower($schema['module'] ?? $schema['table'] ?? '');
        $rowId = (int)($record['id'] ?? 0);
        $orgId = (int)($record['org_id'] ?? 0);
        if ($module === '' || $rowId <= 0) {
            return null;
        }
        $db = $connection ?? Database::getInstance()->getConnection();
        $voucherTypeKey = strtolower($config['voucher_type'] ?? '');
        if ($voucherTypeKey === '') {
            return null;
        }
        $voucherTypeId = self::ensureVoucherType($db, $voucherTypeKey, $userId);
        if (!$voucherTypeId) {
            return null;
        }
        $dateField = $config['date_field'] ?? 'entry_date';
        $amountField = $config['amount_field'] ?? 'total_payable';
        $voucherDate = (string)($record[$dateField] ?? date('Y-m-d'));
        $amount = (float)($record[$amountField] ?? 0);
        if ($amount === 0.0) {
            return null;
        }
        $referenceField = $config['reference_field'] ?? null;
        $referenceNo = $referenceField && isset($record[$referenceField]) ? (string)$record[$referenceField] : null;
        $description = self::buildDescription($record, (array)($config['description_fields'] ?? []));
        $partyDetails = self::resolvePartyDetails($db, $config, $record, $orgId);
        $voucherPartyAccountId = $partyDetails['account_id'] ?? null;
        $status = self::normalizeStatus($record['status'] ?? null);
        $existing = self::findExistingVoucher($db, $module, $rowId);
        $voucherId = null;
        $voucherNo = null;
        if ($existing) {
            $stmt = $db->prepare('UPDATE vouchers SET voucher_type_id = :type_id, voucher_date = :voucher_date, narration = :narration, reference_no = :reference_no, total_amount = :amount, party_account_id = :party_account_id, status = :status, updated = CURRENT_TIMESTAMP WHERE id = :id');
            $stmt->execute([
                'type_id' => $voucherTypeId,
                'voucher_date' => $voucherDate,
                'narration' => $description,
                'reference_no' => $referenceNo,
                'amount' => $amount,
                'party_account_id' => $voucherPartyAccountId,
                'status' => $status,
                'id' => (int)$existing['id'],
            ]);
            $voucherId = (int)$existing['id'];
            $voucherNo = (string)($existing['voucher_no'] ?? self::generateVoucherNumber($voucherTypeKey, $rowId));
        } else {
            $voucherNo = self::generateVoucherNumber($voucherTypeKey, $rowId);
            $stmt = $db->prepare('INSERT INTO vouchers (org_id, voucher_type_id, module, row_id, voucher_no, voucher_date, narration, reference_no, total_amount, party_account_id, created_by, status) VALUES (:org_id, :type_id, :module, :row_id, :voucher_no, :voucher_date, :narration, :reference_no, :amount, :party_account_id, :created_by, :status)');
            $stmt->execute([
                'org_id' => $orgId,
                'type_id' => $voucherTypeId,
                'module' => $module,
                'row_id' => $rowId,
                'voucher_no' => $voucherNo,
                'voucher_date' => $voucherDate,
                'narration' => $description,
                'reference_no' => $referenceNo,
                'amount' => $amount,
                'party_account_id' => $voucherPartyAccountId,
                'created_by' => $userId,
                'status' => $status,
            ]);
            $voucherId = (int)$db->lastInsertId();
        }
        if ($voucherId <= 0) {
            return null;
        }

        self::syncJournal(
            $db,
            $schema,
            $record,
            $config,
            $partyDetails,
            $voucherId,
            $voucherNo,
            $voucherDate,
            $description,
            $amount,
            $userId
        );

        return $voucherId;
    }

    public static function deactivate(array $schema, int $rowId, ?PDO $connection = null): void
    {
        if (empty($schema['accounts_integration_voucher'])) {
            return;
        }
        $module = strtolower($schema['module'] ?? $schema['table'] ?? '');
        if ($module === '' || $rowId <= 0) {
            return;
        }
        $db = $connection ?? Database::getInstance()->getConnection();
        $stmt = $db->prepare('UPDATE vouchers SET status = 0, updated = CURRENT_TIMESTAMP WHERE module = :module AND row_id = :row_id');
        $stmt->execute([
            'module' => $module,
            'row_id' => $rowId,
        ]);
    }

    private static function ensureVoucherType(PDO $db, string $key, ?int $userId): ?int
    {
        $code = strtolower($key);
        $stmt = $db->prepare('SELECT id FROM voucher_types WHERE LOWER(code) = :code OR LOWER(name) = :code LIMIT 1');
        $stmt->execute(['code' => $code]);
        $id = $stmt->fetchColumn();
        if ($id) {
            return (int)$id;
        }
        $name = ucwords(str_replace(['_', '-'], ' ', $key));
        $abbr = strtoupper(substr(preg_replace('/[^a-z0-9]/i', '', $key), 0, 4));
        if ($abbr === '') {
            $abbr = strtoupper(substr($name, 0, 3));
        }
        $insert = $db->prepare('INSERT INTO voucher_types (name, code, nature, tally_voucher_type, status, createdby, updatedby) VALUES (:name, :code, :nature, :tally, 1, :user, :user)');
        $insert->execute([
            'name' => $name,
            'code' => $abbr,
            'nature' => $name,
            'tally' => $name,
            'user' => $userId,
        ]);
        return (int)$db->lastInsertId();
    }

    private static function findExistingVoucher(PDO $db, string $module, int $rowId): ?array
    {
        $stmt = $db->prepare('SELECT * FROM vouchers WHERE module = :module AND row_id = :row_id LIMIT 1');
        $stmt->execute(['module' => $module, 'row_id' => $rowId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private static function generateVoucherNumber(string $typeKey, int $rowId): string
    {
        $prefix = strtoupper(substr(preg_replace('/[^a-z0-9]/i', '', $typeKey), 0, 4));
        if ($prefix === '') {
            $prefix = 'VCH';
        }
        return sprintf('%s-%s-%04d', $prefix, date('Ymd'), $rowId);
    }

    private static function buildDescription(array $record, array $fields): string
    {
        if (empty($fields)) {
            return '';
        }
        $parts = [];
        foreach ($fields as $field) {
            if (isset($record[$field]) && $record[$field] !== '') {
                $parts[] = $record[$field];
            }
        }
        return trim(implode(' | ', $parts));
    }

    private static function resolvePartyDetails(PDO $db, array $config, array $record, int $orgId): array
    {
        $partyField = $config['party_field'] ?? null;
        $partyModel = strtolower($config['party_model'] ?? '');
        $details = [
            'id' => null,
            'account_id' => null,
            'fallback_account_id' => null,
            'name' => '',
        ];
        if (!$partyField || $partyModel === '') {
            return $details;
        }
        $partyId = (int)($record[$partyField] ?? 0);
        if ($partyId <= 0) {
            return $details;
        }
        $schema = self::loadSchema($partyModel);
        if (!$schema) {
            return $details;
        }
        $table = $schema['table'] ?? $partyModel;
        $stmt = $db->prepare('SELECT * FROM `' . $table . '` WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $partyId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return $details;
        }
        $details['id'] = $partyId;
        $ledgerId = null;
        if (self::tableHasColumn($db, $table, 'account_id')) {
            $ledgerId = (int)($row['account_id'] ?? 0);
            if ($ledgerId <= 0 && !empty($schema['accounts_integration'])) {
                $generatedId = AccountIntegration::sync($schema, $row, $db);
                if ($generatedId) {
                    $ledgerId = $generatedId;
                    $update = $db->prepare('UPDATE `' . $table . '` SET account_id = :account WHERE id = :id');
                    $update->execute([
                        'account' => $ledgerId,
                        'id' => $partyId,
                    ]);
                }
            }
        } else {
            $ledgerId = self::findAccountByModuleRow($db, $schema, $partyId);
            if ($ledgerId <= 0 && !empty($schema['accounts_integration'])) {
                AccountIntegration::sync($schema, $row, $db);
                $ledgerId = self::findAccountByModuleRow($db, $schema, $partyId);
            }
        }
        if ($ledgerId > 0) {
            $details['account_id'] = $ledgerId;
        }
        $details['name'] = self::guessLabel($schema, $row);
        return $details;
    }

    private static function findAccountByModuleRow(PDO $db, array $schema, int $rowId): ?int
    {
        $module = strtolower($schema['module'] ?? $schema['table'] ?? '');
        if ($module === '' || $rowId <= 0) {
            return null;
        }
        $stmt = $db->prepare('SELECT id FROM accounts WHERE module = :module AND row_id = :row_id LIMIT 1');
        $stmt->execute([
            'module' => $module,
            'row_id' => $rowId,
        ]);
        $accountId = $stmt->fetchColumn();
        return $accountId ? (int)$accountId : null;
    }

    private static function syncJournal(
        PDO $db,
        array $schema,
        array $record,
        array $config,
        array $partyDetails,
        int $voucherId,
        string $voucherNo,
        string $voucherDate,
        string $narration,
        float $grandTotal,
        ?int $userId
    ): void {
        $module = strtolower($schema['module'] ?? $schema['table'] ?? '');
        $orgId = (int)($record['org_id'] ?? 0);
        $rowId = (int)($record['id'] ?? 0);
        if ($module === '' || $orgId <= 0 || $rowId <= 0) {
            return;
        }
        $taxLines = class_exists('TaxEngine') ? TaxEngine::fetchLines($schema, $rowId) : [];

        // If the DB has no detail tax lines but the record carries a tax_total, synthesise
        // a single consolidated tax line so the GST amount is never silently merged into income.
        if (empty($taxLines)) {
            $taxTotalField = $schema['tax_integration']['tax_total_field'] ?? null;
            $taxTotal      = $taxTotalField ? (float)($record[$taxTotalField] ?? 0) : 0.0;
            if ($taxTotal > 0.0) {
                $taxLines = [[
                    'tax_amount'    => $taxTotal,
                    'tax_type'      => 'excluded',
                    'tax_rate_id'   => 0,
                    'tax_master_id' => 0,
                    'tax_percent'   => '',
                ]];
            }
        }

        $lines = self::buildJournalLines($db, $schema, $record, $config, $partyDetails, $grandTotal, $taxLines, $orgId);
        if (count($lines) < 2) {
            return;
        }
        $totals = self::calculateLineTotals($lines);
        if ($totals['debit'] <= 0 || $totals['credit'] <= 0) {
            return;
        }
        $difference = round($totals['credit'] - $totals['debit'], 2);
        if (abs($difference) > 0.01) {
            $lines = self::applyBalancingAdjustment($lines, $difference);
            $totals = self::calculateLineTotals($lines);
            if (round($totals['credit'] - $totals['debit'], 2) !== 0.0) {
                return;
            }
        }

        $inTransaction = $db->inTransaction();
        if (!$inTransaction) {
            $db->beginTransaction();
        }

        try {
            $journal = self::findExistingJournal($db, $module, $rowId, $orgId);
            if ($journal) {
                self::updateJournalRow($db, (int)$journal['id'], $voucherNo, $voucherDate, $module, $rowId, $narration, $totals, $userId);
                self::replaceJournalLines($db, (int)$journal['id'], $lines, $orgId);
            } else {
                $journalId = self::insertJournalRow($db, $orgId, $voucherNo, strtoupper($config['voucher_type'] ?? $module), $voucherDate, $module, $rowId, $narration, $totals, $userId);
                self::replaceJournalLines($db, $journalId, $lines, $orgId);
            }
            if (!$inTransaction) {
                $db->commit();
            }
        } catch (\Throwable $e) {
            if (!$inTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    private static function buildJournalLines(
        PDO $db,
        array $schema,
        array $record,
        array $config,
        array $partyDetails,
        float $grandTotal,
        array $taxLines,
        int $orgId
    ): array {
        $taxConfig = $schema['tax_integration'] ?? [];
        $voucherTypeKey = strtolower($config['voucher_type'] ?? '');
        // income/sales/invoice/receipt = money coming in → debit party (AR), credit income
        // expense/purchase/payment      = money going out → credit party (AP), debit expense
        $isIncomeLike = in_array($voucherTypeKey, ['income', 'sales', 'receipt', 'invoice', 'credit_note', 'debit_note'], true);

        if (!empty($config['payment_settlement'])) {
            return self::buildPaymentSettlementLines(
                $db,
                $schema,
                $record,
                $config,
                $partyDetails,
                $grandTotal,
                $orgId,
                $isIncomeLike
            );
        }

        $lines = [];
        $baseField = $config['base_amount_field'] ?? ($taxConfig['taxable_field'] ?? 'amount');
        $baseAmount = self::roundAmount((float)($record[$baseField] ?? 0));
        $preparedTaxes = [];
        $taxEffect = 0.0;
        foreach ($taxLines as $taxLine) {
            $taxAmount = self::roundAmount((float)($taxLine['tax_amount'] ?? 0));
            if ($taxAmount <= 0) {
                continue;
            }
            $taxType = class_exists('TaxEngine') ? TaxEngine::normalizeTaxType($taxLine['tax_type'] ?? null) : 'excluded';
            if ($taxType === 'deduction') {
                $taxEffect -= $taxAmount;
            } elseif ($taxType !== 'included') {
                $taxEffect += $taxAmount;
            }
            $preparedTaxes[] = [
                'data' => $taxLine,
                'amount' => $taxAmount,
                'type' => $taxType,
            ];
        }
        if ($baseAmount <= 0) {
            $baseAmount = max(0.0, $grandTotal - $taxEffect);
        }

        $incomeExpenseAccountId = self::resolveIncomeExpenseAccountId($db, $schema, $record, $config, $orgId, $isIncomeLike);
        if ($incomeExpenseAccountId) {
            $lines[] = $isIncomeLike
                ? ['account_id' => $incomeExpenseAccountId, 'party_id' => null, 'debit_amount' => 0.0,         'credit_amount' => $baseAmount, 'narration' => 'Income']
                : ['account_id' => $incomeExpenseAccountId, 'party_id' => null, 'debit_amount' => $baseAmount, 'credit_amount' => 0.0,         'narration' => 'Expense'];
        }

        foreach ($preparedTaxes as $taxEntry) {
            $taxLine   = $taxEntry['data'];
            $taxAmount = $taxEntry['amount'];
            $taxType   = $taxEntry['type'];
            $taxAccountId = self::resolveTaxAccountId($db, $orgId, $taxLine, $isIncomeLike);
            $label = ($taxType === 'deduction' ? 'Tax Deduction ' : 'Tax ') . ($taxLine['tax_percent'] ?? '');
            if ($taxType === 'deduction') {
                // deductions (TDS) reduce net amount; still a receivable-style DR for any income-like
                // voucher (including debit_note — TDS deducted by the company is our credit to claim).
                $lines[] = $isIncomeLike
                    ? ['account_id' => $taxAccountId, 'party_id' => null, 'debit_amount' => $taxAmount, 'credit_amount' => 0.0,         'narration' => $label]
                    : ['account_id' => $taxAccountId, 'party_id' => null, 'debit_amount' => 0.0,         'credit_amount' => $taxAmount, 'narration' => $label];
            } else {
                // output tax (income) → CR liability; input tax (expense) → DR asset
                $lines[] = $isIncomeLike
                    ? ['account_id' => $taxAccountId, 'party_id' => null, 'debit_amount' => 0.0,         'credit_amount' => $taxAmount, 'narration' => $label]
                    : ['account_id' => $taxAccountId, 'party_id' => null, 'debit_amount' => $taxAmount, 'credit_amount' => 0.0,         'narration' => $label];
            }
        }

        // income: DR party (receivable / customer owes us)
        // expense: CR party (payable / we owe them)
        $partyAccountId = $partyDetails['account_id'] ?? (
            $isIncomeLike
                ? self::ensureSystemAccount($db, $orgId, 'SYS-AR', 'Accounts Receivable', 'Asset', 'AST')
                : self::ensureSystemAccount($db, $orgId, 'SYS-AP', 'Accounts Payable', 'Liability', 'LIB')
        );
        if ($partyAccountId) {
            $lines[] = $isIncomeLike
                ? ['account_id' => $partyAccountId, 'party_id' => $partyDetails['id'], 'debit_amount' => self::roundAmount($grandTotal), 'credit_amount' => 0.0,                           'narration' => $partyDetails['name'] ?: 'Party']
                : ['account_id' => $partyAccountId, 'party_id' => $partyDetails['id'], 'debit_amount' => 0.0,                            'credit_amount' => self::roundAmount($grandTotal), 'narration' => $partyDetails['name'] ?: 'Party'];
        }

        return array_values(array_filter($lines, static fn($l) => !empty($l['account_id'])));
    }

    private static function buildPaymentSettlementLines(
        PDO $db,
        array $schema,
        array $record,
        array $config,
        array $partyDetails,
        float $grandTotal,
        int $orgId,
        bool $isIncomeLike = false
    ): array {
        $settlementConfig = $config['payment_settlement'] ?? [];
        // The party is always settled for the full voucher amount (e.g. amount_field on receipts is
        // the gross bill value). A separate "cash_field" (e.g. net_amount, computed by the tax widget
        // from a selected TDS rate) tells us how much of that actually moved through the bank — the
        // shortfall is TDS deducted by the counterparty, which needs its own line to stay balanced.
        $partyTotal = self::roundAmount($grandTotal);
        if ($partyTotal <= 0) {
            return [];
        }
        $cashField = $settlementConfig['cash_field'] ?? null;
        $cashAmount = ($cashField !== null && ($record[$cashField] ?? null) !== null)
            ? self::roundAmount((float)$record[$cashField])
            : $partyTotal;
        $tdsAmount = self::roundAmount(max(0.0, $partyTotal - $cashAmount));

        // Resolve party account; fall back to AR for income (receipt), AP for expense (payment)
        $partyAccountId = $partyDetails['account_id'] ?? (
            $isIncomeLike
                ? self::ensureSystemAccount($db, $orgId, 'SYS-AR', 'Accounts Receivable', 'Asset', 'AST')
                : self::ensureSystemAccount($db, $orgId, 'SYS-AP', 'Accounts Payable', 'Liability', 'LIB')
        );
        if (!$partyAccountId) {
            return [];
        }
        $bankAccountId = null;
        if ($cashAmount > 0) {
            $bankAccountId = self::resolveSettlementBankAccount($db, $record, $settlementConfig, $orgId);
            if (!$bankAccountId) {
                $bankAccountId = self::ensureSystemAccount($db, $orgId, 'SYS-BANK', 'Bank / Cash Settlement', 'Asset', 'AST');
            }
        }
        // party_balance controls which side the party sits on:
        //   "debit"  → party DR, bank CR  (outgoing payment to vendor: DR AP, CR Bank)
        //   "credit" → party CR, bank DR  (incoming receipt from customer: DR Bank, CR AR)
        $partyDebit = strtolower($config['party_balance'] ?? 'credit') === 'debit';
        $lines = [
            [
                'account_id' => $partyAccountId,
                'party_id'   => $partyDetails['id'],
                'debit_amount'  => $partyDebit ? $partyTotal : 0.0,
                'credit_amount' => $partyDebit ? 0.0 : $partyTotal,
                'narration' => $partyDetails['name'] ?: 'Party',
            ],
        ];
        if ($cashAmount > 0 && $bankAccountId) {
            $lines[] = [
                'account_id' => $bankAccountId,
                'party_id'   => null,
                'debit_amount'  => $partyDebit ? 0.0 : $cashAmount,
                'credit_amount' => $partyDebit ? $cashAmount : 0.0,
                'narration' => 'Bank / Cash',
            ];
        }
        if ($tdsAmount > 0) {
            $tdsAccountId = self::ensureSystemAccount($db, $orgId, 'SYS-TDSR', 'TDS Receivable', 'Asset', 'AST');
            $lines[] = [
                'account_id' => $tdsAccountId,
                'party_id'   => null,
                'debit_amount'  => $partyDebit ? 0.0 : $tdsAmount,
                'credit_amount' => $partyDebit ? $tdsAmount : 0.0,
                'narration' => 'TDS Deducted',
            ];
        }
        return array_values(array_filter($lines, static fn($l) => !empty($l['account_id'])));
    }

    private static function resolveSettlementBankAccount(PDO $db, array $record, array $config, int $orgId): ?int
    {
        $modeField = $config['mode_field'] ?? 'payment_mode';
        $modeId = (int)($record[$modeField] ?? 0);
        if ($modeId <= 0) {
            return null;
        }
        $modeModel = $config['mode_model'] ?? 'payment_mode_master';
        $modeSchema = self::loadSchema($modeModel);
        $modeTable = $modeSchema['table'] ?? $modeModel;
        $stmt = $db->prepare('SELECT * FROM `' . $modeTable . '` WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $modeId]);
        $modeRow = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$modeRow) {
            return null;
        }
        $bankField = $config['mode_bank_field'] ?? 'org_bank_detail_id';
        $bankId = (int)($modeRow[$bankField] ?? 0);
        if ($bankId <= 0) {
            return null;
        }
        $bankModel = $config['bank_model'] ?? 'org_bank_details';
        return self::resolveLedgerIdForModel($db, $bankModel, $bankId);
    }

    private static function resolveLedgerIdForModel(PDO $db, string $model, int $rowId): ?int
    {
        if ($rowId <= 0) {
            return null;
        }
        $schema = self::loadSchema($model);
        if (!$schema) {
            return null;
        }
        $table = $schema['table'] ?? $model;
        if (self::tableHasColumn($db, $table, 'account_id')) {
            $stmt = $db->prepare('SELECT account_id FROM `' . $table . '` WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => $rowId]);
            $ledgerId = (int)($stmt->fetchColumn() ?: 0);
            if ($ledgerId > 0) {
                return $ledgerId;
            }
        }
        $ledgerId = self::findAccountByModuleRow($db, $schema, $rowId);
        if ($ledgerId) {
            return $ledgerId;
        }
        if (!empty($schema['accounts_integration'])) {
            $stmt = $db->prepare('SELECT * FROM `' . $table . '` WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => $rowId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $generated = AccountIntegration::sync($schema, $row, $db);
                if ($generated) {
                    return (int)$generated;
                }
            }
        }
        return null;
    }

    private static function resolveTaxAccountId(PDO $db, int $orgId, array $taxLine, bool $isIncomeLike = false): int
    {
        // For income/sales vouchers: GST collected is OUTPUT tax → Liability
        // For expense/purchase vouchers: GST paid is INPUT tax → Asset
        $taxAccountType  = $isIncomeLike ? 'Liability' : 'Asset';
        $taxGroupCode    = $isIncomeLike ? 'LIB'       : 'AST';
        $taxAccountLabel = $isIncomeLike ? 'Output Tax' : 'Input Tax';

        $taxRateId = (int)($taxLine['tax_rate_id'] ?? 0);
        if ($taxRateId > 0 && self::tableHasColumn($db, 'tax_rate_master', 'account_id')) {
            $stmt = $db->prepare(
                'SELECT tr.account_id, tr.rate_label, tr.tax_master_id, tm.tax_name, tm.tax_code '
                . 'FROM tax_rate_master tr '
                . 'LEFT JOIN tax_master tm ON tm.id = tr.tax_master_id '
                . 'WHERE tr.id = :id LIMIT 1'
            );
            $stmt->execute(['id' => $taxRateId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $accountId = (int)($row['account_id'] ?? 0);
            if ($accountId > 0) {
                return $accountId;
            }
            $taxName   = trim((string)($row['tax_name']   ?? ''));
            $rateLabel = trim((string)($row['rate_label'] ?? ''));
            $parts       = array_filter([$taxName, $rateLabel]);
            $accountName = $parts ? implode(' - ', $parts) : 'Tax Rate ' . $taxRateId;
            $code      = 'TAX-' . str_pad((string)$taxRateId, 4, '0', STR_PAD_LEFT);
            $accountId = self::ensureSystemAccount($db, $orgId, $code, $accountName, $taxAccountType, $taxGroupCode);
            $update = $db->prepare('UPDATE tax_rate_master SET account_id = :account WHERE id = :id');
            $update->execute(['account' => $accountId, 'id' => $taxRateId]);
            return $accountId;
        }

        $taxMasterId = (int)($taxLine['tax_master_id'] ?? 0);
        if ($taxMasterId > 0 && self::tableHasColumn($db, 'tax_master', 'account_id')) {
            $stmt = $db->prepare('SELECT account_id, tax_name, tax_code FROM tax_master WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => $taxMasterId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $accountId = (int)($row['account_id'] ?? 0);
            if ($accountId > 0) {
                return $accountId;
            }
            return self::ensureSystemAccount(
                $db,
                $orgId,
                'TAX-' . ($row['tax_code'] ?? $taxMasterId),
                $taxAccountLabel . ' - ' . ($row['tax_name'] ?? $taxMasterId),
                $taxAccountType,
                $taxGroupCode
            );
        }

        // Fallback system account: output (liability) for income, input (asset) for expense
        $sysCode = $isIncomeLike ? 'SYS-OTAX' : 'SYS-ITAX';
        $sysName = $isIncomeLike ? 'Output Tax Payable' : 'Input Tax Recoverable';
        return self::ensureSystemAccount($db, $orgId, $sysCode, $sysName, $taxAccountType, $taxGroupCode);
    }

    private static function resolveIncomeExpenseAccountId(
        PDO $db, array $schema, array $record, array $config, int $orgId, bool $isIncomeLike
    ): ?int {
        // 1. Explicit override field in voucher config
        $explicitField = $isIncomeLike
            ? ($config['income_account_field'] ?? $config['expense_account_field'] ?? null)
            : ($config['expense_account_field'] ?? null);
        if ($explicitField && !empty($record[$explicitField])) {
            return (int)$record[$explicitField];
        }

        // 2. Direct account_id columns on the record
        foreach (['expense_account_id', 'income_account_id', 'account_id'] as $field) {
            if (!empty($record[$field])) {
                return (int)$record[$field];
            }
        }

        // 3. Relation fields whose name contains 'head' or 'account' → look up linked account_id
        foreach ($schema['fields'] ?? [] as $field => $props) {
            if (empty($props['relation']) || empty($props['model'])) {
                continue;
            }
            if (!isset($record[$field]) || !$record[$field]) {
                continue;
            }
            $name = strtolower($field);
            if (strpos($name, 'head') === false && strpos($name, 'account') === false) {
                continue;
            }
            $related = self::fetchRelatedAccountId($db, $props['model'], (int)$record[$field]);
            if ($related) {
                return $related;
            }
        }

        // 4. Fallback: auto-create a system Income or Expense account for this module
        $caption = $schema['caption'] ?? ucfirst($schema['module'] ?? 'Module');
        $prefix  = strtoupper(substr(preg_replace('/[^a-z0-9]/i', '', $schema['module'] ?? 'MOD'), 0, 4));
        if ($isIncomeLike) {
            return self::ensureSystemAccount($db, $orgId, $prefix . '-INC', $caption . ' Income', 'Income', 'INC');
        }
        return self::ensureSystemAccount($db, $orgId, $prefix . '-EXP', $caption . ' Expense', 'Expense', 'EXP');
    }

    private static function fetchRelatedAccountId(PDO $db, string $model, int $id): ?int
    {
        $schema = self::loadSchema($model);
        if (!$schema) {
            return null;
        }
        $table = $schema['table'] ?? $model;
        if (!self::tableHasColumn($db, $table, 'account_id')) {
            return null;
        }
        $stmt = $db->prepare('SELECT account_id FROM `' . $table . '` WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $value = $stmt->fetchColumn();
        return $value ? (int)$value : null;
    }

    private static function calculateLineTotals(array $lines): array
    {
        $debit = 0.0;
        $credit = 0.0;
        foreach ($lines as $line) {
            $debit += (float)($line['debit_amount'] ?? 0);
            $credit += (float)($line['credit_amount'] ?? 0);
        }
        return [
            'debit' => self::roundAmount($debit),
            'credit' => self::roundAmount($credit),
        ];
    }

    private static function applyBalancingAdjustment(array $lines, float $difference): array
    {
        if (abs($difference) <= 0.0001) {
            return $lines;
        }
        if ($difference > 0) {
            foreach ($lines as &$line) {
                if ($line['debit_amount'] > 0) {
                    $line['debit_amount'] = self::roundAmount($line['debit_amount'] + $difference);
                    return $lines;
                }
            }
        } else {
            foreach ($lines as &$line) {
                if ($line['credit_amount'] > 0) {
                    $line['credit_amount'] = self::roundAmount($line['credit_amount'] - $difference);
                    return $lines;
                }
            }
        }
        return $lines;
    }

    private static function ensureSystemAccount(PDO $db, int $orgId, string $code, string $name, string $accountType, string $groupCode): int
    {
        $code = strtoupper($code);
        $stmt = $db->prepare('SELECT id FROM accounts WHERE org_id = :org_id AND code = :code LIMIT 1');
        $stmt->execute(['org_id' => $orgId, 'code' => $code]);
        $id = $stmt->fetchColumn();
        if ($id) {
            return (int)$id;
        }
        $groupId = self::ensureAccountGroup($db, $orgId, $groupCode, $accountType);
        $insert = $db->prepare('INSERT INTO accounts (org_id, account_group_id, parent_account_id, module, row_id, name, code, account_type, is_group, tally_ledger_name, tally_group_name, opening_balance, status) VALUES (:org_id, :group_id, 0, :module, 0, :name, :code, :type, 0, :ledger, :tally, 0, 1)');
        $insert->execute([
            'org_id' => $orgId,
            'group_id' => $groupId,
            'module' => '_system',
            'name' => $name,
            'code' => $code,
            'type' => $accountType,
            'ledger' => $name,
            'tally' => $accountType,
        ]);
        return (int)$db->lastInsertId();
    }

    private static function ensureAccountGroup(PDO $db, int $orgId, string $groupCode, string $groupName): int
    {
        $groupCode = strtoupper($groupCode ?: 'AST');
        $stmt = $db->prepare('SELECT id FROM account_groups WHERE code = :code LIMIT 1');
        $stmt->execute(['code' => $groupCode]);
        $id = $stmt->fetchColumn();
        if ($id) {
            return (int)$id;
        }
        $insert = $db->prepare('INSERT INTO account_groups (org_id, name, code, parent_group_id, tally_group_name, status) VALUES (0, :name, :code, 0, :tally, 1)');
        $insert->execute([
            'name' => $groupName ?: $groupCode,
            'code' => $groupCode,
            'tally' => $groupName ?: $groupCode,
        ]);
        return (int)$db->lastInsertId();
    }

    private static function findExistingJournal(PDO $db, string $module, int $rowId, int $orgId): ?array
    {
        $stmt = $db->prepare('SELECT * FROM journals WHERE reference_module = :module AND reference_id = :row_id AND org_id = :org_id LIMIT 1');
        $stmt->execute([
            'module' => $module,
            'row_id' => $rowId,
            'org_id' => $orgId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private static function insertJournalRow(PDO $db, int $orgId, string $voucherNo, string $voucherType, string $voucherDate, string $module, int $rowId, string $narration, array $totals, ?int $userId): int
    {
        $stmt = $db->prepare('INSERT INTO journals (org_id, voucher_number, voucher_type, voucher_date, reference_module, reference_id, currency, exchange_rate, total_debit, total_credit, narration, status, posted_by, approved_by) VALUES (:org_id, :voucher_number, :voucher_type, :voucher_date, :reference_module, :reference_id, :currency, :exchange_rate, :total_debit, :total_credit, :narration, 1, :posted_by, NULL)');
        $stmt->execute([
            'org_id' => $orgId,
            'voucher_number' => $voucherNo,
            'voucher_type' => $voucherType,
            'voucher_date' => $voucherDate,
            'reference_module' => $module,
            'reference_id' => $rowId,
            'currency' => 'INR',
            'exchange_rate' => 1,
            'total_debit' => $totals['debit'],
            'total_credit' => $totals['credit'],
            'narration' => $narration,
            'posted_by' => $userId,
        ]);
        return (int)$db->lastInsertId();
    }

    private static function updateJournalRow(PDO $db, int $journalId, string $voucherNo, string $voucherDate, string $module, int $rowId, string $narration, array $totals, ?int $userId): void
    {
        $stmt = $db->prepare('UPDATE journals SET voucher_number = :voucher_number, voucher_date = :voucher_date, reference_module = :module, reference_id = :row_id, total_debit = :total_debit, total_credit = :total_credit, narration = :narration, status = 1, posted_by = COALESCE(:posted_by, posted_by) WHERE id = :id');
        $stmt->execute([
            'voucher_number' => $voucherNo,
            'voucher_date' => $voucherDate,
            'module' => $module,
            'row_id' => $rowId,
            'total_debit' => $totals['debit'],
            'total_credit' => $totals['credit'],
            'narration' => $narration,
            'posted_by' => $userId,
            'id' => $journalId,
        ]);
    }

    private static function replaceJournalLines(PDO $db, int $journalId, array $lines, int $orgId): void
    {
        $db->prepare('DELETE FROM journal_lines WHERE journal_id = :journal_id')->execute(['journal_id' => $journalId]);
        $stmt = $db->prepare('INSERT INTO journal_lines (org_id, journal_id, line_no, account_id, party_id, cost_center_id, tax_code_id, debit_amount, credit_amount, narration, status) VALUES (:org_id, :journal_id, :line_no, :account_id, :party_id, NULL, NULL, :debit_amount, :credit_amount, :narration, 1)');
        $lineNo = 1;
        foreach ($lines as $line) {
            $stmt->execute([
                'org_id' => $orgId,
                'journal_id' => $journalId,
                'line_no' => $lineNo++,
                'account_id' => $line['account_id'],
                'party_id' => $line['party_id'] ?? null,
                'debit_amount' => self::roundAmount($line['debit_amount'] ?? 0),
                'credit_amount' => self::roundAmount($line['credit_amount'] ?? 0),
                'narration' => $line['narration'] ?? null,
            ]);
        }
    }

    private static function roundAmount(float $value, int $scale = 2): float
    {
        return round($value, $scale);
    }

    private static function guessLabel(array $schema, array $row): string
    {
        $candidates = ['name', 'company_name', 'vendor_name', 'display_name', 'title'];
        foreach ($candidates as $field) {
            if (!empty($row[$field])) {
                return (string)$row[$field];
            }
        }
        foreach ($schema['fields'] ?? [] as $field => $props) {
            if (isset($props['form']) && $props['form'] === false) {
                continue;
            }
            if (isset($row[$field]) && is_scalar($row[$field]) && $row[$field] !== '') {
                return (string)$row[$field];
            }
        }
        return 'Party #' . ($row['id'] ?? '?');
    }

    private static function loadSchema(string $module): ?array
    {
        static $cache = [];
        $key = strtolower($module);
        if (isset($cache[$key])) {
            return $cache[$key];
        }
        $base = __DIR__ . '/../Core/models/';
        $candidates = [
            $base . $key . '.schema.json',
            $base . rtrim($key, 's') . '.schema.json',
        ];
        foreach ($candidates as $path) {
            if (is_file($path)) {
                $schema = json_decode(file_get_contents($path), true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    return $cache[$key] = $schema;
                }
            }
        }
        return null;
    }

    private static function tableHasColumn(PDO $db, string $table, string $column): bool
    {
        static $cache = [];
        $key = $table . ':' . $column;
        if (isset($cache[$key])) {
            return $cache[$key];
        }
        $stmt = $db->prepare('SHOW COLUMNS FROM `' . $table . '` LIKE :column');
        $stmt->execute(['column' => $column]);
        return $cache[$key] = (bool)$stmt->fetchColumn();
    }

    private static function normalizeStatus($raw): int
    {
        if ($raw === null) {
            return 1;
        }
        if (is_numeric($raw)) {
            return (int)$raw ? 1 : 0;
        }
        $value = strtolower((string)$raw);
        if (in_array($value, ['draft', 'pending', 'inactive', 'cancelled'], true)) {
            return 0;
        }
        return 1;
    }
}
