<?php

require_once __DIR__ . '/BillsController.php';

class BillsMultiCompanyController extends BillsController
{
    public function __construct()
    {
        parent::__construct('bills_multi_company', 'bills_multi_company');
        $this->schema['fields']['distribution_company_ids'] = [
            'caption' => 'Company ID',
            'form' => false,
            'list' => true,
        ];
        $this->schema['fields']['company_name'] = [
            'caption' => 'Company',
            'form' => false,
            'list' => true,
        ];
    }

    protected function fetchListingRows(): array
    {
        if ($this->getActiveListingTab() === 'companies') {
            return $this->fetchCompanyListingRows();
        }

        return $this->fetchVendorListingRows();
    }

    protected function fetchVendorListingRows(): array
    {
        $conditions = [];
        $params = [];
        if ($this->schemaHasField('is_deleted')) {
            $conditions[] = '(b.is_deleted = 0 OR b.is_deleted IS NULL)';
        }
        if ($this->schemaHasField('org_id')) {
            $this->applyOrgScope($conditions, $params);
        }

        $distributionConditions = [];
        if ($this->relationHasColumn('bills_multi_company_distribution', 'is_deleted')) {
            $distributionConditions[] = '(d.is_deleted = 0 OR d.is_deleted IS NULL)';
        }
        if ($this->relationHasColumn('bills_multi_company_distribution', 'status')) {
            $distributionConditions[] = '(d.status = 1 OR d.status IS NULL)';
        }
        $distributionWhere = !empty($distributionConditions)
            ? ' WHERE ' . implode(' AND ', $distributionConditions)
            : '';

        $companyNameExpr = "TRIM(COALESCE(c.company_name, ''))";
        $companyDisplayExpr = "CASE WHEN {$companyNameExpr} <> '' THEN {$companyNameExpr} ELSE CONCAT('Company #', d.company_id) END";

        $sql = 'SELECT b.*, COALESCE(cd.company_ids, \'\') AS distribution_company_ids, COALESCE(cd.company_names, \'\') AS company_name '
            . 'FROM `bills_multi_company` b '
            . 'LEFT JOIN ('
            . 'SELECT d.bills_multi_company_id, '
            . 'GROUP_CONCAT(DISTINCT d.company_id ORDER BY d.company_id SEPARATOR \', \') AS company_ids, '
            . 'GROUP_CONCAT(DISTINCT ' . $companyDisplayExpr . ' ORDER BY ' . $companyDisplayExpr . ' SEPARATOR \', \') AS company_names '
            . 'FROM `bills_multi_company_distribution` d '
            . 'LEFT JOIN `companies` c ON c.id = d.company_id'
            . $distributionWhere
            . ' GROUP BY d.bills_multi_company_id'
            . ') cd ON cd.bills_multi_company_id = b.id';

        if (!empty($conditions)) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }
        $sql .= ' ' . $this->buildDefaultOrderClause();

        $stmt = $this->model->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    protected function fetchCompanyListingRows(): array
    {
        $this->schema['fields']['company_id'] = [
            'type' => 'int',
            'relation' => 'belongsTo',
            'model' => 'companies',
            'option_text' => 'company_name,company_gst',
            'caption' => 'Company',
            'form' => false,
            'list' => true,
        ];
        $this->schema['fields']['line_note'] = [
            'caption' => 'Line Note',
            'form' => false,
            'list' => true,
        ];
        $this->schema['fields']['tax_notes'] = [
            'caption' => 'Tax Breakup',
            'form' => false,
            'list' => true,
        ];
        $this->schema['fields']['distribution_company_ids']['list'] = false;
        $this->schema['fields']['company_name']['list'] = false;

        $conditions = [];
        $params = [];
        if ($this->schemaHasField('is_deleted')) {
            $conditions[] = '(b.is_deleted = 0 OR b.is_deleted IS NULL)';
        }
        if ($this->schemaHasField('org_id')) {
            $this->applyOrgScope($conditions, $params);
        }
        if ($this->relationHasColumn('bills_multi_company_distribution', 'is_deleted')) {
            $conditions[] = '(d.is_deleted = 0 OR d.is_deleted IS NULL)';
        }
        if ($this->relationHasColumn('bills_multi_company_distribution', 'status')) {
            $conditions[] = '(d.status = 1 OR d.status IS NULL)';
        }
        if ($this->schemaHasField('is_reimbursement')) {
            $conditions[] = 'b.is_reimbursement = 1';
        }

        $reimbursementJoin = '';
        $reimbursementSelect = 'b.reimbursement_note_id';
        if ($this->relationTableExists('debit_note_reimbursement_lines')) {
            $reimbursementJoin = ' LEFT JOIN `debit_note_reimbursement_lines` rl ON rl.bills_multi_company_distribution_id = d.id AND (rl.is_deleted = 0 OR rl.is_deleted IS NULL)';
            $reimbursementSelect = 'COALESCE(rl.debit_notes_id, b.reimbursement_note_id)';
        }

        $sql = 'SELECT '
            . 'b.id, '
            . 'b.id AS parent_bill_id, '
            . 'd.id AS distribution_id, '
            . 'b.org_id, '
            . 'b.vendor_id, '
            . 'b.purchase_head, '
            . 'b.reg_no, '
            . 'b.bill_no, '
            . 'b.bill_copy, '
            . 'b.entry_date, '
            . 'b.bill_date, '
            . 'b.description, '
            . 'b.due_date, '
            . 'b.is_reimbursement, '
            . $reimbursementSelect . ' AS reimbursement_note_id, '
            . 'd.company_id, '
            . 'd.base_amount AS base_amount, '
            . 'd.tax_total AS tax_total, '
            . 'd.net_amount AS net_payable, '
            . 'd.tax_notes, '
            . 'd.line_note, '
            . 'b.payment_status, '
            . 'b.workflow_status, '
            . 'b.notes, '
            . 'b.status, '
            . 'b.is_deleted, '
            . 'b.created, '
            . 'b.updated, '
            . 'b.createdby, '
            . 'b.updatedby '
            . 'FROM `bills_multi_company_distribution` d '
            . 'INNER JOIN `bills_multi_company` b ON b.id = d.bills_multi_company_id'
            . $reimbursementJoin;

        if (!empty($conditions)) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }
        $sql .= ' ORDER BY b.updated DESC, d.id DESC';

        $stmt = $this->model->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    protected function getDynamicListingTabs(): array
    {
        return [
            'vendor' => 'By Vendor',
            'companies' => 'By Companies',
        ];
    }

    protected function filterRowsForDynamicListingTab(array $rows, string $tab): array
    {
        return $rows;
    }

    private function getActiveListingTab(): string
    {
        $tab = (string) ($_POST['list_tab'] ?? ($_GET['list_tab'] ?? 'vendor'));
        return in_array($tab, ['vendor', 'companies'], true) ? $tab : 'vendor';
    }

    protected function resolveListingCheckboxValue(array $row, string $tab)
    {
        if ($tab === 'companies' && !empty($row['distribution_id'])) {
            return $row['distribution_id'];
        }

        return parent::resolveListingCheckboxValue($row, $tab);
    }

    protected function resolveListingActionRowId(array $row, string $tab)
    {
        if ($tab === 'companies' && !empty($row['parent_bill_id'])) {
            return $row['parent_bill_id'];
        }

        return parent::resolveListingActionRowId($row, $tab);
    }

    protected function shouldRenderBulkPaymentAction(string $tab): bool
    {
        return $tab !== 'companies';
    }

    protected function shouldRenderReimbursementAggregationAction(string $tab): bool
    {
        return $tab === 'companies';
    }

    protected function getReimbursementAggregationButtonLabel(string $tab): string
    {
        return $tab === 'companies' ? 'Reimbursement' : parent::getReimbursementAggregationButtonLabel($tab);
    }

    protected function buildSingleReimbursementLink(array $row, string $tab): ?string
    {
        if ($tab !== 'companies') {
            return null;
        }
        if ((int) ($row['is_reimbursement'] ?? 0) !== 1) {
            return null;
        }
        if (!empty($row['reimbursement_note_id'])) {
            return null;
        }
        $distributionId = (int) ($row['distribution_id'] ?? 0);
        if ($distributionId <= 0) {
            return null;
        }
        $query = http_build_query([
            'model' => 'bills_multi_company',
            'action' => 'reimbursementForm',
            'distribution_id' => $distributionId,
            'list_tab' => 'companies',
        ]);
        return '?' . $query;
    }

    protected function buildReimbursementAggregationModal(string $modelParam): string
    {
        $html = parent::buildReimbursementAggregationModal($modelParam);
        $requireCompany = $this->getActiveListingTab() === 'companies' ? '1' : '0';
        $listTab = $this->getActiveListingTab();
        $html = str_replace('data-reimb-require-company="0"', 'data-reimb-require-company="' . $requireCompany . '"', $html);
        $html = str_replace(
            '<input type="hidden" name="redirect_action" value="dynamic">',
            '<input type="hidden" name="redirect_action" value="dynamic"><input type="hidden" name="list_tab" value="' . htmlspecialchars($listTab, ENT_QUOTES) . '">',
            $html
        );
        return $html;
    }

    protected function redirectAfterReimbursement(string $status, string $message = '', int $count = 0): void
    {
        $modelParam = $_POST['model'] ?? ($_GET['model'] ?? $this->table);
        $actionParam = $_POST['redirect_action'] ?? ($_GET['redirect_action'] ?? 'dynamic');
        $listTab = $_POST['list_tab'] ?? ($_GET['list_tab'] ?? $this->getActiveListingTab());
        $query = '?model=' . rawurlencode($modelParam) . '&action=' . rawurlencode($actionParam);
        if ($listTab !== '') {
            $query .= '&list_tab=' . rawurlencode((string) $listTab);
        }
        if ($status !== '') {
            $query .= '&reimb_status=' . rawurlencode($status);
        }
        if ($message !== '') {
            $query .= '&reimb_message=' . rawurlencode($message);
        }
        if ($count > 0) {
            $query .= '&reimb_count=' . $count;
        }
        header('Location: ' . $query);
        exit;
    }

    /**
     * Override store to handle validation errors
     */
    public function store($data = [])
    {
        try {
            return parent::store($data);
        } catch (RuntimeException $e) {
            $this->handleValidationError($e->getMessage());
        }
    }

    /**
     * Override update to handle validation errors
     */
    public function update($id, $data)
    {
        try {
            return parent::update($id, $data);
        } catch (RuntimeException $e) {
            $this->handleValidationError($e->getMessage());
        }
    }

    /**
     * Display validation error message
     */
    protected function handleValidationError(string $message): void
    {
        $content = '<div class="container mt-4">';
        $content .= '<div class="alert alert-danger alert-dismissible fade show" role="alert">';
        $content .= '<strong>Validation Error:</strong> ' . htmlspecialchars($message);
        $content .= '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>';
        $content .= '</div>';
        $content .= '<a href="?model=bills_multi_company&action=dynamic" class="btn btn-secondary">Back to Bills</a>';
        $content .= '</div>';
        
        $this->render('layout', ['content' => $content]);
        exit;
    }

    public function aggregateReimbursements(): void
    {
        if ($this->getActiveListingTab() !== 'companies') {
            parent::aggregateReimbursements();
            return;
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo 'Method not allowed';
            return;
        }
        if (!AccessControl::can($this->table, 'update') || !AccessControl::can('debit_notes', 'store')) {
            http_response_code(403);
            echo 'Access denied';
            return;
        }
        if (!$this->relationTableExists('debit_note_reimbursement_lines')) {
            $this->redirectAfterReimbursement('error', 'Reimbursement line table is missing. Create the debit_note_reimbursement_lines table first.');
        }

        $idsRaw = $_POST['record_ids'] ?? '';
        $candidates = is_array($idsRaw) ? $idsRaw : preg_split('/[\s,]+/', (string) $idsRaw);
        $distributionIds = [];
        foreach ($candidates as $candidate) {
            $id = (int) $candidate;
            if ($id > 0) {
                $distributionIds[$id] = $id;
            }
        }
        if (empty($distributionIds)) {
            $this->redirectAfterReimbursement('error', 'Select at least one reimbursement company share.');
        }

        $referenceNo = trim((string) ($_POST['reference_no'] ?? ''));
        $issueDate = trim((string) ($_POST['issue_date'] ?? ''));
        $dueDate = trim((string) ($_POST['due_date'] ?? ''));
        $notes = trim((string) ($_POST['notes'] ?? ''));
        if ($referenceNo === '' || $issueDate === '') {
            $this->redirectAfterReimbursement('error', 'Reference number and issue date are required.');
        }
        if ($dueDate === '') {
            $dueDate = $issueDate;
        }

        $ids = array_values($distributionIds);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = 'SELECT '
            . 'd.id AS distribution_id, d.company_id, d.base_amount, d.tax_total, d.net_amount, d.tax_notes, d.line_note, '
            . 'b.id AS bill_id, b.org_id, b.purchase_head, b.is_reimbursement, b.bill_no, b.reg_no, '
            . 'rl.debit_notes_id AS linked_note_id '
            . 'FROM `bills_multi_company_distribution` d '
            . 'INNER JOIN `bills_multi_company` b ON b.id = d.bills_multi_company_id '
            . 'LEFT JOIN `debit_note_reimbursement_lines` rl ON rl.bills_multi_company_distribution_id = d.id AND (rl.is_deleted = 0 OR rl.is_deleted IS NULL) '
            . 'WHERE d.id IN (' . $placeholders . ')';
        if ($this->relationHasColumn('bills_multi_company_distribution', 'is_deleted')) {
            $sql .= ' AND (d.is_deleted = 0 OR d.is_deleted IS NULL)';
        }
        if ($this->relationHasColumn('bills_multi_company_distribution', 'status')) {
            $sql .= ' AND (d.status = 1 OR d.status IS NULL)';
        }
        if ($this->schemaHasField('is_deleted')) {
            $sql .= ' AND (b.is_deleted = 0 OR b.is_deleted IS NULL)';
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($ids);
        $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($records) !== count($ids)) {
            $this->redirectAfterReimbursement('error', 'Unable to load all selected company shares.');
        }

        $orgId = null;
        $companyId = null;
        $billIds = [];
        $baseTotal = 0.0;
        $taxTotal = 0.0;
        $netTotal = 0.0;
        foreach ($records as $record) {
            if ((int) ($record['is_reimbursement'] ?? 0) !== 1) {
                $this->redirectAfterReimbursement('error', 'Only reimbursement company shares can be aggregated.');
            }
            if (!empty($record['linked_note_id'])) {
                $this->redirectAfterReimbursement('error', 'One or more selected company shares are already linked to a debit note.');
            }
            $currentCompanyId = (int) ($record['company_id'] ?? 0);
            $currentOrgId = (int) ($record['org_id'] ?? 0);
            if ($currentCompanyId <= 0) {
                $this->redirectAfterReimbursement('error', 'Selected company shares are missing company information.');
            }
            if ($currentOrgId <= 0) {
                $this->redirectAfterReimbursement('error', 'Selected company shares are missing firm information.');
            }
            if ((int) ($record['purchase_head'] ?? 0) <= 0) {
                $this->redirectAfterReimbursement('error', 'Selected company shares are missing expense head information.');
            }
            if ($companyId === null) {
                $companyId = $currentCompanyId;
            } elseif ($companyId !== $currentCompanyId) {
                $this->redirectAfterReimbursement('error', 'Select company shares belonging to the same company.');
            }
            if ($orgId === null) {
                $orgId = $currentOrgId;
            } elseif ($orgId !== $currentOrgId) {
                $this->redirectAfterReimbursement('error', 'Select company shares under the same firm.');
            }

            $billId = (int) ($record['bill_id'] ?? 0);
            if ($billId > 0) {
                $billIds[$billId] = $billId;
            }

            $baseTotal += (float) ($record['base_amount'] ?? 0);
            $taxTotal += (float) ($record['tax_total'] ?? 0);
            $netTotal += (float) ($record['net_amount'] ?? 0);
        }
        if (empty($billIds)) {
            $this->redirectAfterReimbursement('error', 'Unable to resolve selected bills for reimbursement.');
        }

        $baseOverride = trim((string) ($_POST['base_amount'] ?? ''));
        if ($baseOverride !== '' && is_numeric($baseOverride)) {
            $baseTotal = round((float) $baseOverride, 2);
        }
        $taxOverride = trim((string) ($_POST['tax_total'] ?? ''));
        if ($taxOverride !== '' && is_numeric($taxOverride)) {
            $taxTotal = round((float) $taxOverride, 2);
        }
        $netOverride = trim((string) ($_POST['net_receivable'] ?? ''));
        if ($netOverride !== '' && is_numeric($netOverride)) {
            $netTotal = round((float) $netOverride, 2);
        }

        $taxPrepared = null;
        $debitNotesSchemaForTax = null;
        if (isset($_POST['tax_lines']) && class_exists('TaxEngine')) {
            $debitNotesSchemaForTax = $this->loadSchemaByModel('debit_notes');
            if ($debitNotesSchemaForTax && TaxEngine::isEnabled($debitNotesSchemaForTax)) {
                $taxRequest = $_POST;
                $taxRequest['base_amount'] = $baseTotal;
                $taxPrepared = TaxEngine::prepareRequest($debitNotesSchemaForTax, $taxRequest);
            }
        }
        if ($taxPrepared) {
            $taxTotal = round((float) ($taxPrepared['tax_total'] ?? 0), 2);
            $netTotal = round((float) ($taxPrepared['grand_total'] ?? $baseTotal), 2);
        }

        $userId = $this->currentUserId();
        $noteText = $notes !== '' ? $notes . "\n\n" : '';
        $noteText .= 'Bills: #' . implode(', #', array_values($billIds));
        $noteText .= "\n" . 'Company shares: #' . implode(', #', $ids);
        $insertNoteSql = 'INSERT INTO debit_notes (org_id, company_id, reference_no, issue_date, due_date, base_amount, tax_total, net_receivable, status, notes, createdby, updatedby) '
            . 'VALUES (:org_id, :company_id, :reference_no, :issue_date, :due_date, :base_amount, :tax_total, :net_receivable, :status, :notes, :createdby, :updatedby)';
        $insertLineSql = 'INSERT INTO debit_note_reimbursement_lines '
            . '(debit_notes_id, bills_multi_company_distribution_id, company_id, purchase_head, amount, tax_total, net_amount, tax_notes, line_note, createdby, updatedby) '
            . 'VALUES (:debit_notes_id, :distribution_id, :company_id, :purchase_head, :amount, :tax_total, :net_amount, :tax_notes, :line_note, :createdby, :updatedby)';
        $debitNoteId = 0;

        try {
            $this->db->beginTransaction();
            $insertNote = $this->db->prepare($insertNoteSql);
            $insertNote->execute([
                'org_id' => $orgId,
                'company_id' => $companyId,
                'reference_no' => $referenceNo,
                'issue_date' => $issueDate,
                'due_date' => $dueDate,
                'base_amount' => $baseTotal,
                'tax_total' => $taxTotal,
                'net_receivable' => $netTotal,
                'status' => 'issued',
                'notes' => $noteText,
                'createdby' => $userId,
                'updatedby' => $userId,
            ]);
            $debitNoteId = (int) $this->db->lastInsertId();

            if ($taxPrepared && !empty($taxPrepared['lines'])) {
                TaxEngine::persistLines($this->db, $debitNotesSchemaForTax, $debitNoteId, $taxPrepared['lines'], $userId);
            }

            $insertLine = $this->db->prepare($insertLineSql);
            foreach ($records as $record) {
                $insertLine->execute([
                    'debit_notes_id' => $debitNoteId,
                    'distribution_id' => (int) $record['distribution_id'],
                    'company_id' => (int) $record['company_id'],
                    'purchase_head' => (int) ($record['purchase_head'] ?? 0) ?: null,
                    'amount' => (float) ($record['base_amount'] ?? 0),
                    'tax_total' => (float) ($record['tax_total'] ?? 0),
                    'net_amount' => (float) ($record['net_amount'] ?? 0),
                    'tax_notes' => $record['tax_notes'] ?? null,
                    'line_note' => $record['line_note'] ?? null,
                    'createdby' => $userId,
                    'updatedby' => $userId,
                ]);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->redirectAfterReimbursement('error', $e instanceof RuntimeException ? $e->getMessage() : 'Unable to generate reimbursement debit note.');
        }

        $this->syncReimbursementDebitNoteVoucher($debitNoteId, $userId);
        $this->redirectAfterReimbursement('success', 'Debit note #' . $referenceNo . ' created for ' . count($billIds) . ' bill(s).', count($billIds));
    }

    /**
     * Full-page (non-modal) reimbursement form for a single company share, with editable amount fields.
     */
    public function reimbursementForm(): void
    {
        if (!AccessControl::can($this->table, 'update') || !AccessControl::can('debit_notes', 'store')) {
            http_response_code(403);
            echo 'Access denied';
            return;
        }
        if (!$this->relationTableExists('debit_note_reimbursement_lines')) {
            $content = '<div class="alert alert-danger m-4">Reimbursement line table is missing. Create the debit_note_reimbursement_lines table first.</div>';
            $this->render('layout', ['content' => $content]);
            return;
        }

        $distributionId = (int) ($_GET['distribution_id'] ?? 0);
        if ($distributionId <= 0) {
            $content = '<div class="alert alert-danger m-4">Missing or invalid company share.</div>';
            $this->render('layout', ['content' => $content]);
            return;
        }

        $sql = 'SELECT d.id AS distribution_id, d.company_id, d.base_amount, d.tax_total, d.net_amount, '
            . 'b.id AS bill_id, b.org_id, b.bill_no, b.reg_no, b.is_reimbursement, '
            . 'rl.debit_notes_id AS linked_note_id '
            . 'FROM `bills_multi_company_distribution` d '
            . 'INNER JOIN `bills_multi_company` b ON b.id = d.bills_multi_company_id '
            . 'LEFT JOIN `debit_note_reimbursement_lines` rl ON rl.bills_multi_company_distribution_id = d.id AND (rl.is_deleted = 0 OR rl.is_deleted IS NULL) '
            . 'WHERE d.id = ? LIMIT 1';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$distributionId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            $content = '<div class="alert alert-danger m-4">Company share not found.</div>';
            $this->render('layout', ['content' => $content]);
            return;
        }
        if ((int) ($row['is_reimbursement'] ?? 0) !== 1) {
            $content = '<div class="alert alert-warning m-4">Only reimbursement bills can be aggregated.</div>';
            $this->render('layout', ['content' => $content]);
            return;
        }
        if (!empty($row['linked_note_id'])) {
            $content = '<div class="alert alert-warning m-4">This company share is already linked to a reimbursement (debit note #' . (int) $row['linked_note_id'] . ').</div>';
            $this->render('layout', ['content' => $content]);
            return;
        }

        $companyLabel = 'Company #' . (int) $row['company_id'];
        $companyStmt = $this->db->prepare('SELECT company_name FROM companies WHERE id = ? LIMIT 1');
        $companyStmt->execute([(int) $row['company_id']]);
        $companyName = trim((string) ($companyStmt->fetchColumn() ?: ''));
        if ($companyName !== '') {
            $companyLabel = $companyName;
        }

        $today = date('Y-m-d');
        $dueDefault = date('Y-m-d', strtotime('+7 days'));
        $reference = 'RB-' . date('ymd-His');
        $actionUrl = '?model=bills_multi_company&action=aggregateReimbursements';

        $formId = 'reimbForm';
        $baseFieldId = $formId . '_base_amount';
        $taxFieldId = $formId . '_tax_total';
        $netFieldId = $formId . '_net_receivable';
        $taxBlockHtml = '';
        $debitNotesSchema = $this->loadSchemaByModel('debit_notes');
        if ($debitNotesSchema && class_exists('TaxEngine') && TaxEngine::isEnabled($debitNotesSchema)) {
            // Preselect the same tax rates used on the original bill so the reimbursement
            // starts with a matching GST breakdown instead of an empty tax row.
            $sourceLines = TaxEngine::fetchLines($this->schema, (int) $row['bill_id']);
            $defaultRates = [];
            foreach ($sourceLines as $sourceLine) {
                $rateId = (int) ($sourceLine['tax_rate_id'] ?? 0);
                if ($rateId > 0) {
                    $defaultRates[] = [
                        'tax_rate_id' => $rateId,
                        'tax_master_id' => (int) ($sourceLine['tax_master_id'] ?? 0),
                    ];
                }
            }
            if (!empty($defaultRates)) {
                $debitNotesSchema['tax_integration']['default_rates'] = $defaultRates;
            }
            $taxBlockHtml = TaxEngine::renderFormBlock($debitNotesSchema, [
                'base_amount' => $row['base_amount'],
            ], $formId, [
                'taxableFieldId' => $baseFieldId,
                'totalFieldId' => $netFieldId,
                'taxFieldId' => $taxFieldId,
            ]);
        }

        ob_start();
        ?>
        <div class="row">
            <div class="col-12">
                <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                    <h4 class="mb-sm-0">Reimbursement</h4>
                    <div class="page-title-right">
                        <ol class="breadcrumb m-0">
                            <li class="breadcrumb-item"><a href="?model=bills_multi_company&action=dynamic&list_tab=companies">Expense Bills</a></li>
                            <li class="breadcrumb-item active">Reimbursement</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>
        <div class="row justify-content-center">
            <div class="col-xxl-8">
                <div class="card border-0 shadow-sm">
                    <div class="card-header border-0 pb-0">
                        <h5 class="card-title mb-0">Generate Reimbursement</h5>
                        <p class="text-muted small mb-0">Bill #<?= htmlspecialchars((string) $row['bill_no'], ENT_QUOTES) ?> &middot; <?= htmlspecialchars($companyLabel, ENT_QUOTES) ?></p>
                    </div>
                    <div class="card-body">
                        <form method="post" action="<?= htmlspecialchars($actionUrl, ENT_QUOTES) ?>">
                            <input type="hidden" name="model" value="bills_multi_company">
                            <input type="hidden" name="redirect_action" value="dynamic">
                            <input type="hidden" name="list_tab" value="companies">
                            <input type="hidden" name="record_ids" value="<?= (int) $distributionId ?>">

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">Reference #<span class="text-danger">*</span></label>
                                    <input type="text" name="reference_no" class="form-control" value="<?= htmlspecialchars($reference, ENT_QUOTES) ?>" required>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Issue Date<span class="text-danger">*</span></label>
                                    <input type="date" name="issue_date" class="form-control" value="<?= htmlspecialchars($today, ENT_QUOTES) ?>" required>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Due Date</label>
                                    <input type="date" name="due_date" class="form-control" value="<?= htmlspecialchars($dueDefault, ENT_QUOTES) ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="<?= htmlspecialchars($baseFieldId, ENT_QUOTES) ?>">Base Amount</label>
                                    <input type="number" step="0.01" id="<?= htmlspecialchars($baseFieldId, ENT_QUOTES) ?>" name="base_amount" class="form-control" value="<?= htmlspecialchars(number_format((float) $row['base_amount'], 2, '.', ''), ENT_QUOTES) ?>">
                                </div>
                            </div>
                            <?php if ($taxBlockHtml !== ''): ?>
                                <div class="row g-3 mt-0"><?= $taxBlockHtml ?></div>
                            <?php endif; ?>
                            <div class="row g-3 mt-0">
                                <div class="col-md-4">
                                    <label class="form-label" for="<?= htmlspecialchars($taxFieldId, ENT_QUOTES) ?>">Tax Total</label>
                                    <input type="number" step="0.01" id="<?= htmlspecialchars($taxFieldId, ENT_QUOTES) ?>" name="tax_total" class="form-control" value="<?= htmlspecialchars(number_format((float) $row['tax_total'], 2, '.', ''), ENT_QUOTES) ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="<?= htmlspecialchars($netFieldId, ENT_QUOTES) ?>">Net Receivable</label>
                                    <input type="number" step="0.01" id="<?= htmlspecialchars($netFieldId, ENT_QUOTES) ?>" name="net_receivable" class="form-control" value="<?= htmlspecialchars(number_format((float) $row['net_amount'], 2, '.', ''), ENT_QUOTES) ?>">
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Notes</label>
                                    <textarea name="notes" class="form-control" rows="3" placeholder="Optional note for the reimbursement"></textarea>
                                </div>
                            </div>
                            <div class="d-flex justify-content-end gap-2 mt-4">
                                <a href="?model=bills_multi_company&action=dynamic&list_tab=companies" class="btn btn-link text-muted">Cancel</a>
                                <button type="submit" class="btn btn-primary">Create Reimbursement</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
        <?php
        $content = (string) ob_get_clean();
        $this->render('layout', ['content' => $content]);
    }

    /**
     * Override buildInsertPayload to validate billmonth in YYYY-MM format
     */
    protected function buildInsertPayload(array $data)
    {
        // Validate billmonth before calling parent
        $this->validateBillMonth($data);
        
        // Check for duplicate bill entry
        $this->checkDuplicateBill($data);

        return parent::buildInsertPayload($data);
    }

    /**
     * Override buildUpdatePayload to validate billmonth in YYYY-MM format
     */
    protected function buildUpdatePayload(array $data)
    {
        // Validate billmonth before calling parent
        $this->validateBillMonth($data);
        
        // Check for duplicate bill entry (excluding current record)
        $recordId = (int) ($_GET['id'] ?? ($_POST['id'] ?? 0));
        $this->checkDuplicateBill($data, $recordId);

        return parent::buildUpdatePayload($data);
    }

    /**
     * Validate and normalize billmonth field to YYYY-MM format
     */
    protected function validateBillMonth(array &$data): void
    {
        if (!array_key_exists('billmonth', $data)) {
            return;
        }

        $billMonth = trim((string) $data['billmonth']);
        
        // Allow empty values if field is nullable
        if ($billMonth === '') {
            return;
        }

        // Strict YYYY-MM format validation
        if (!preg_match('/^\d{4}-\d{2}$/', $billMonth)) {
            throw new RuntimeException('Bill Month must be in YYYY-MM format (e.g., 2026-04)');
        }

        // Validate year and month ranges
        $parts = explode('-', $billMonth);
        $year = (int) $parts[0];
        $month = (int) $parts[1];

        // Year validation (reasonable range: 1900-2100)
        if ($year < 1900 || $year > 2100) {
            throw new RuntimeException('Bill Month: Year must be between 1900 and 2100');
        }

        // Month validation (1-12)
        if ($month < 1 || $month > 12) {
            throw new RuntimeException('Bill Month: Month must be between 01 and 12');
        }

        // Keep the normalized format
        $data['billmonth'] = sprintf('%04d-%02d', $year, $month);
    }

    /**
     * Check for duplicate bill entry based on vendor_id, bill_no, and bill_date
     * 
     * @param array $data The bill data
     * @param int $excludeId Record ID to exclude (for updates)
     * @throws RuntimeException if duplicate found
     */
    protected function checkDuplicateBill(array $data, int $excludeId = 0): void
    {
        $vendor_id = $data['vendor_id'] ?? null;
        $bill_no = $data['bill_no'] ?? null;
        $bill_date = $data['bill_date'] ?? null;
        $org_id = $data['org_id'] ?? $this->resolveActiveOrgId();

        // Skip validation if required fields are missing
        if ($vendor_id === null || $bill_no === null || $bill_date === null || $org_id === null) {
            return;
        }

        $vendor_id = (int) $vendor_id;
        $org_id = (int) $org_id;
        $bill_no = trim((string) $bill_no);
        $bill_date = trim((string) $bill_date);

        // Build the query
        $conditions = [];
        $params = [];
        
        $conditions[] = '`org_id` = :org_id';
        $params['org_id'] = $org_id;
        
        $conditions[] = '`vendor_id` = :vendor_id';
        $params['vendor_id'] = $vendor_id;
        
        $conditions[] = '`bill_no` = :bill_no';
        $params['bill_no'] = $bill_no;
        
        $conditions[] = '`bill_date` = :bill_date';
        $params['bill_date'] = $bill_date;

        // Exclude soft-deleted records
        if ($this->schemaHasField('is_deleted')) {
            $conditions[] = '(is_deleted = 0 OR is_deleted IS NULL)';
        }

        // Exclude the current record if updating
        if ($excludeId > 0) {
            $conditions[] = '`id` != :exclude_id';
            $params['exclude_id'] = $excludeId;
        }

        $sql = 'SELECT COUNT(*) as cnt FROM `' . $this->table . '` WHERE ' . implode(' AND ', $conditions);
        
        $stmt = $this->model->db->prepare($sql);
        $stmt->execute($params);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!empty($result['cnt'])) {
            throw new RuntimeException(
                'A bill with Bill # "' . htmlspecialchars($bill_no) . '" from vendor #' . $vendor_id . 
                ' dated ' . htmlspecialchars($bill_date) . ' already exists. Please check the bill details.'
            );
        }
    }
}
