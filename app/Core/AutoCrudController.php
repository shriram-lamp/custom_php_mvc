<?php
require_once __DIR__ . '/Controller.php';
require_once __DIR__ . '/FormBuilder.php';
require_once __DIR__ . '/../AccessControl/AccessControl.php';
require_once __DIR__ . '/../Accounting/AccountingModule.php';
require_once __DIR__ . '/../Accounting/AccountIntegration.php';
require_once __DIR__ . '/../Accounting/AccountVoucherIntegration.php';
require_once __DIR__ . '/../Accounting/TaxEngine.php';
require_once __DIR__ . '/../Approval/ApprovalEngine.php';

// Auto CRUD controller, can be overridden by user-defined controller
class AutoCrudController extends Controller {
    protected $model;
    protected $schema;
    protected $table;
    protected $pendingTaxLines = [];
    protected $taxIntegrationActive = false;

    /**
     * Title: Initialize controller
     * Description: Loads schema, binds table/model, and falls back to a generic model if none is defined.
     */
    public function __construct($modelName) {
        $schemaDir = __DIR__ . '/models/';
        $modelLower = strtolower($modelName);
        $schemaPath = $schemaDir . $modelLower . '.schema.json';
        if (!file_exists($schemaPath)) {
            $matches = glob($schemaDir . '*_' . $modelLower . '.schema.json');
            if (!empty($matches)) {
                $schemaPath = $matches[0];
            }
        }
        if (!file_exists($schemaPath)) {
            throw new Exception('Schema not found for ' . $modelName);
        }
        $this->schema = json_decode(file_get_contents($schemaPath), true);
        $this->table = $this->schema['table'];
        $modelClass = $modelName;
        $modelFile = __DIR__ . '/../Models/' . $modelClass . '.php';
        if (class_exists($modelClass)) {
            $this->model = new $modelClass();
        } elseif (file_exists($modelFile)) {
            require_once $modelFile;
            $this->model = new $modelClass();
        } else {
            require_once __DIR__ . '/Model.php';
            $this->model = new class extends Model {
                // Generic model fallback
            };
        }
    }

    /**
     * Title: Render listing page
     * Description: Authorizes access, fetches rows, and renders the listing using static or modal output.
     */
    public function index() {
        if (!AccessControl::can($this->table, 'index')) {
            http_response_code(403);
            $content = '<div class="alert alert-danger m-4">Access denied to this action.</div>';
            $this->render('layout', ['content' => $content]);
            exit;
        }

        if (($this->schema['list'] ?? '') === 'dynamic') {
            $this->dynamic();
            return;
        }

        $rows = $this->fetchListingRows();
        $content = $this->renderTable($rows);

        if ($this->shouldUseModalForms() && $this->isModalRequest()) {
            echo $content;
            return;
        }

        $this->render('layout', ['content' => $content]);
    }

    /**
     * Title: Render dynamic listing
     * Description: Presents paginated/searchable listing with per-page options driven by query params.
     */
    public function dynamic() {
        if (!AccessControl::can($this->table, 'index')) {
            http_response_code(403);
            $content = '<div class="alert alert-danger m-4">Access denied to this action.</div>';
            $this->render('layout', ['content' => $content]);
            exit;
        }

        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = (int) ($_GET['perPage'] ?? 10);
        $allowedPerPage = [10, 25, 50, 100];
        if (!in_array($perPage, $allowedPerPage, true)) {
            $perPage = 10;
        }
        $search = trim((string) ($_GET['search'] ?? ''));

        $rows = $this->fetchListingRows();
        $content = $this->renderDynamicTable($rows, $page, $perPage, $search);

        $this->render('layout', ['content' => $content]);
    }

    /**
     * Title: Show create form
     * Description: Authorizes creation and renders the generated form, supporting modal requests.
     */
    public function create() {
        if (!AccessControl::can($this->table, 'create')) {
            http_response_code(403);
            $content = '<div class="alert alert-danger m-4">Access denied to this action.</div>';
            $this->render('layout', ['content' => $content]);
            exit;
        }

        $form = FormBuilder::build($this->schema);

        if ($this->shouldUseModalForms() && $this->isModalRequest()) {
            echo $form;
            return;
        }

        $this->render('layout', ['content' => $form]);
    }

    /**
     * Title: Persist new record
     * Description: Validates input, handles uploads/tax prep, inserts the row, syncs integrations, and redirects.
     */
    public function store($data = []) {
        if (!AccessControl::can($this->table, 'store')) {
            http_response_code(403);
            $content = '<div class="alert alert-danger m-4">Access denied to this action.</div>';
            $this->render('layout', ['content' => $content]);
            exit;
        }

        if (!is_array($data)) {
            $data = $_POST;
        }

        $data = $this->prepareTaxIntegrationRequest($data);
        $data = $this->mergeUploadedFiles($data);
        $insertData = $this->buildInsertPayload($data);
        if (empty($insertData)) {
            $this->redirectToIndex();
        }

        $columns = array_keys($insertData);
        $columnSql = implode(',', array_map(function ($col) {
            return '`' . $col . '`';
        }, $columns));
        $placeholders = implode(',', array_fill(0, count($columns), '?'));
        $sql = 'INSERT INTO `' . $this->table . '` (' . $columnSql . ') VALUES (' . $placeholders . ')';
        $stmt = $this->model->db->prepare($sql);
        $stmt->execute(array_values($insertData));
        $rowId = (int) $this->model->db->lastInsertId();

        $this->syncAccountsIntegration($rowId);
        $this->syncHasManyRelations($rowId, $data);
        if ($this->taxIntegrationActive) {
            TaxEngine::persistLines($this->model->db, $this->schema, $rowId, $this->pendingTaxLines, $this->currentUserId());
        }
        $this->syncVoucherIntegration($rowId, $this->currentUserId());
        $recordForApproval = $this->fetchRecordById($rowId);
        if ($recordForApproval) {
            ApprovalEngine::syncMatrix($this->model->db, $this->schema, $recordForApproval, $this->currentUserId());
        }

        if ($this->isQuickCreateRequest()) {
            $this->respondQuickCreateSuccess($rowId);
            return;
        }

        $this->redirectToIndex();
    }

    /**
     * Title: Show record details
     * Description: Loads a single record by id, formats relations, and renders its detail view with modal support.
     */
    public function show($id) {
        if (!AccessControl::can($this->table, 'show')) {
            http_response_code(403);
            $content = '<div class="alert alert-danger m-4">Access denied to this action.</div>';
            $this->render('layout', ['content' => $content]);
            exit;
        }

        $record = $this->fetchRecordById((int) $id);
        if (!$record) {
            http_response_code(404);
            $content = '<div class="alert alert-warning m-4">Record not found.</div>';
            $this->render('layout', ['content' => $content]);
            return;
        }

        $content = $this->renderRecordView($record);

        if ($this->shouldUseModalForms() && $this->isModalRequest()) {
            echo $content;
            return;
        }

        $this->render('layout', ['content' => $content]);
    }

    /**
     * Title: Show edit form
     * Description: Fetches a record and renders the edit form, honoring modal usage when requested.
     */
    public function edit($id) {
        if (!AccessControl::can($this->table, 'edit')) {
            http_response_code(403);
            $content = '<div class="alert alert-danger m-4">Access denied to this action.</div>';
            $this->render('layout', ['content' => $content]);
            exit;
        }

        $record = $this->fetchRecordById((int) $id);
        if (!$record) {
            http_response_code(404);
            $content = '<div class="alert alert-warning m-4">Record not found.</div>';
            $this->render('layout', ['content' => $content]);
            return;
        }

        $form = FormBuilder::build($this->schema, $record);
        $form .= $this->extraFormScript();

        if ($this->shouldUseModalForms() && $this->isModalRequest()) {
            echo $form;
            return;
        }

        $this->render('layout', ['content' => $form]);
    }

    /**
     * Title: Update existing record
     * Description: Processes approval inline actions, merges uploads, applies updates, syncs integrations, and redirects.
     */
    public function update($id, $data) {
        if (!AccessControl::can($this->table, 'update')) {
            http_response_code(403);
            $php_errormsg = '<div class="alert alert-danger m-4">Access denied to this action.</div>';
            $this->render('layout', ['content' => $php_errormsg]);
            exit;
        }
        if ($this->handleApprovalInlineAction((int) $id, $data)) {
            return;
        }
        $data = $this->prepareTaxIntegrationRequest($data);
        $data = $this->mergeUploadedFiles($data, (int) $id);
        $updateData = $this->buildUpdatePayload($data);
        if (empty($updateData)) {
            $this->redirectToIndex();
        }
        $set = [];
        $values = [];
        foreach ($updateData as $field => $value) {
            $set[] = '`' . $field . '` = ?';
            $values[] = $value;
        }
        $sql = 'UPDATE ' . $this->table . ' SET ' . implode(', ', $set) . ' WHERE id = ?';
        if ($this->schemaHasField('is_deleted')) {
            $sql .= ' AND is_deleted = 0';
        }
        $values[] = $id;
        $stmt = $this->model->db->prepare($sql);
        $stmt->execute($values);
        $this->syncAccountsIntegration((int) $id);
        $this->syncHasManyRelations((int) $id, $data);
        if ($this->taxIntegrationActive) {
            TaxEngine::persistLines($this->model->db, $this->schema, (int) $id, $this->pendingTaxLines, $this->currentUserId());
        }
        $this->syncVoucherIntegration((int) $id, $this->currentUserId());
        $recordForApproval = $this->fetchRecordById((int) $id);
        if ($recordForApproval) {
            ApprovalEngine::syncMatrix($this->model->db, $this->schema, $recordForApproval, $this->currentUserId());
        }
        $this->redirectToIndex();
    }

    /**
     * Title: Delete record
     * Description: Performs soft or hard delete with related cleanup, approvals removal, and integration deactivation.
     */
    public function delete($id) {
        if (!AccessControl::can($this->table, 'delete')) {
            http_response_code(403);
            $php_errormsg = '<div class="alert alert-danger m-4">Access denied to this action.</div>';
            $this->render('layout', ['content' => $php_errormsg]);
            exit;
        }
        if ($this->schemaHasField('is_deleted')) {
            $set = ['is_deleted = 1'];
            $values = [];
            if ($this->schemaHasField('status')) {
                $set[] = 'status = 0';
            }
            if ($this->schemaHasField('updated')) {
                $set[] = 'updated = ?';
                $values[] = date('Y-m-d H:i:s');
            }
            if ($this->schemaHasField('updatedby')) {
                $set[] = 'updatedby = ?';
                $values[] = $this->currentUserId();
            }
            $values[] = $id;
            $sql = 'UPDATE ' . $this->table . ' SET ' . implode(', ', $set) . ' WHERE id = ?';
            $stmt = $this->model->db->prepare($sql);
            $stmt->execute($values);
        } else {
            $stmt = $this->model->db->prepare('DELETE FROM ' . $this->table . ' WHERE id = ?');
            $stmt->execute([$id]);
        }
        $this->deleteHasManyRelations((int) $id);
        if (TaxEngine::getConfig($this->schema)) {
            TaxEngine::deleteLines($this->model->db, $this->schema, (int) $id, $this->currentUserId());
        }
        ApprovalEngine::deleteLines($this->model->db, $this->schema, (int) $id, $this->currentUserId());
        $this->deactivateAccountsIntegration((int) $id);
        $this->deactivateVoucherIntegration((int) $id);
        $this->redirectToIndex();
    }

    /**
     * Title: Toggle status
     * Description: Flips the status field for a record, updating audit metadata and syncing integrations before redirect.
     */
    public function toggleStatus($id) {
        if (!AccessControl::can($this->table, 'update')) {
            http_response_code(403);
            $php_errormsg = '<div class="alert alert-danger m-4">Access denied to this action.</div>';
            $this->render('layout', ['content' => $php_errormsg]);
            exit;
        }
        if (!$this->schemaHasField('status')) {
            $this->redirectToIndex();
        }
        $desired = isset($_GET['value']) ? (int) $_GET['value'] : null;
        if ($desired === null) {
            $stmt = $this->model->db->prepare('SELECT status FROM ' . $this->table . ' WHERE id = ?');
            $stmt->execute([$id]);
            $current = (int) $stmt->fetchColumn();
            $desired = $current === 1 ? 0 : 1;
        }
        $desired = $desired ? 1 : 0;
        $set = ['status = ?'];
        $values = [$desired];
        if ($this->schemaHasField('updated')) {
            $set[] = 'updated = ?';
            $values[] = date('Y-m-d H:i:s');
        }
        if ($this->schemaHasField('updatedby')) {
            $set[] = 'updatedby = ?';
            $values[] = $this->currentUserId();
        }
        $values[] = $id;
        $sql = 'UPDATE ' . $this->table . ' SET ' . implode(', ', $set) . ' WHERE id = ?';
        if ($this->schemaHasField('is_deleted')) {
            $sql .= ' AND is_deleted = 0';
        }
        $stmt = $this->model->db->prepare($sql);
        $stmt->execute($values);
        $this->syncAccountsIntegration((int) $id);
        $this->syncVoucherIntegration((int) $id, $this->currentUserId());
        $this->redirectBackOrIndex();
    }

    /**
     * Title: Create bulk payments
     * Description: Validates selected records and payment inputs, batches payment inserts, and redirects with status.
     */
    public function bulkPayment(): void
    {
        $meta = $this->getPaymentSourceMeta();
        if ($meta === null) {
            http_response_code(404);
            echo 'Action not available.';
            return;
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo 'Method not allowed.';
            return;
        }
        if (!AccessControl::can('payments', 'store')) {
            http_response_code(403);
            echo 'Access denied.';
            return;
        }

        $recordIds = [];
        $rawIds = $_POST['record_ids'] ?? ($_POST['bill_ids'] ?? '');
        $candidates = is_array($rawIds) ? $rawIds : (preg_split('/[,\s]+/', (string) $rawIds) ?: []);
        foreach ($candidates as $candidate) {
            $id = (int) $candidate;
            if ($id > 0) {
                $recordIds[$id] = $id;
            }
        }
        $recordIds = array_values($recordIds);
        $recordLabel = $meta['label'] ?? 'record';
        $pluralLabel = $meta['plural_label'] ?? ($recordLabel . 's');
        if (empty($recordIds)) {
            $this->redirectAfterBulkPayment('error', 'Select at least one ' . $recordLabel . '.');
        }

        $orgId = (int) ($_POST['org_id'] ?? 0);
        $companyId = (int) ($_POST['company_id'] ?? 0);
        $paymentMode = (int) ($_POST['payment_mode'] ?? 0);
        $paymentDate = trim($_POST['payment_date'] ?? '');
        $paymentSchema = $this->loadSchemaByModel('payments') ?: [];
        $typeOptions = $this->schemaOptionsForField($paymentSchema, 'payment_type', ['bill_payment' => 'Bill Payment']);
        $defaultTypeCandidate = $meta['default_payment_type'] ?? null;
        $defaultType = $this->schemaDefaultForField($paymentSchema, 'payment_type', $typeOptions, $defaultTypeCandidate ?? null);
        $paymentType = (string) ($_POST['payment_type'] ?? $defaultType);
        if (!isset($typeOptions[$paymentType])) {
            $paymentType = $defaultType;
        }

        $directionOptions = $this->schemaOptionsForField($paymentSchema, 'payment_direction', [
            'outgoing' => 'Outgoing (Paid)',
            'incoming' => 'Incoming (Received)',
        ]);
        $defaultDirection = $meta['default_payment_direction'] ?? $this->schemaDefaultForField($paymentSchema, 'payment_direction', $directionOptions, 'outgoing');
        $paymentDirection = (string) ($_POST['payment_direction'] ?? $defaultDirection);
        if (!isset($directionOptions[$paymentDirection])) {
            $paymentDirection = $defaultDirection;
        }

        $settlementOptions = $this->schemaOptionsForField($paymentSchema, 'settlement_for', [
            'vendor_bill' => 'Vendor Bill',
            'purchase' => 'Purchase',
            'intercompany_debit_note' => 'Inter-Company Debit Note',
            'advance' => 'Advance',
        ]);
        $defaultSettlementFallback = $meta['default_settlement_for'] ?? 'vendor_bill';
        $defaultSettlement = $this->schemaDefaultForField($paymentSchema, 'settlement_for', $settlementOptions, $defaultSettlementFallback);
        $settlementFor = (string) ($_POST['settlement_for'] ?? $defaultSettlement);
        if (!isset($settlementOptions[$settlementFor])) {
            $settlementFor = $defaultSettlement;
        }

        $counterpartyOptions = $this->schemaOptionsForField($paymentSchema, 'counterparty_type', [
            'vendor' => 'Vendor',
            'intercompany' => 'Inter-Company',
        ]);
        $defaultCounterpartyFallback = $meta['default_counterparty_type'] ?? 'vendor';
        $defaultCounterparty = $this->schemaDefaultForField($paymentSchema, 'counterparty_type', $counterpartyOptions, $defaultCounterpartyFallback);
        $counterpartyType = (string) ($_POST['counterparty_type'] ?? $defaultCounterparty);
        if (!isset($counterpartyOptions[$counterpartyType])) {
            $counterpartyType = $defaultCounterparty;
        }

        $debitNoteId = (int) ($_POST['debit_note_id'] ?? 0);
        $intercompanyAmountInput = isset($_POST['intercompany_amount']) && $_POST['intercompany_amount'] !== '' ? (float) $_POST['intercompany_amount'] : 0.0;
        if ($intercompanyAmountInput < 0) {
            $intercompanyAmountInput = 0.0;
        }
        $paymentRefNo = trim($_POST['payment_ref_no'] ?? '');
        $remark = trim($_POST['remark'] ?? '');
        $vendorOverride = (int) ($_POST['vendor_override'] ?? 0);
        $amountOverride = isset($_POST['amount_override']) && $_POST['amount_override'] !== '' ? (float) $_POST['amount_override'] : 0.0;
        if ($amountOverride < 0) {
            $amountOverride = 0.0;
        }

        if ($paymentMode <= 0 || $paymentDate === '') {
            $this->redirectAfterBulkPayment('error', 'Please complete all payment details.');
        }
        if ($settlementFor === 'intercompany_debit_note' && $debitNoteId <= 0) {
            $this->redirectAfterBulkPayment('error', 'Select a debit note for this settlement.');
        }

        $placeholders = implode(',', array_fill(0, count($recordIds), '?'));
        $vendorColumn = $meta['vendor_field'] ?? 'vendor_id';
        $legacyVendor = $meta['vendor_fallback_field'] ?? null;
        $amountColumn = $meta['amount_field'] ?? '';
        $orgField = $meta['org_field'] ?? ($meta['firm_field'] ?? null);
        if ($orgField && !$this->relationHasColumn($this->table, $orgField)) {
            $orgField = null;
        }
        $companyField = $meta['company_field'] ?? null;
        if ($companyField && !$this->relationHasColumn($this->table, $companyField)) {
            $companyField = null;
        }
        $selectedColumns = ['id'];
        $selectedColumns[] = '`' . $vendorColumn . '` AS vendor_primary';
        if ($legacyVendor) {
            $selectedColumns[] = '`' . $legacyVendor . '` AS vendor_fallback';
        }
        if ($amountColumn !== '') {
            $selectedColumns[] = '`' . $amountColumn . '` AS payable_amount';
        }
        if ($orgField) {
            $selectedColumns[] = '`' . $orgField . '` AS org_source';
        }
        if ($companyField) {
            $selectedColumns[] = '`' . $companyField . '` AS company_source';
        }
        $sql = 'SELECT ' . implode(',', $selectedColumns) . ' FROM ' . $this->table . ' WHERE id IN (' . $placeholders . ')';
        if ($this->schemaHasField('is_deleted')) {
            $sql .= ' AND (is_deleted = 0 OR is_deleted IS NULL)';
        }
        $stmt = $this->model->db->prepare($sql);
        $stmt->execute($recordIds);
        $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($records) !== count($recordIds)) {
            $this->redirectAfterBulkPayment('error', 'Some ' . $pluralLabel . ' could not be loaded.');
        }

        $derivedOrgId = null;
        $derivedCompanyId = null;
        foreach ($records as $record) {
            if (array_key_exists('org_source', $record)) {
                $value = (int) ($record['org_source'] ?? 0);
                if ($value > 0) {
                    if ($derivedOrgId === null) {
                        $derivedOrgId = $value;
                    } elseif ($derivedOrgId !== $value) {
                        $this->redirectAfterBulkPayment('error', 'Selected ' . $pluralLabel . ' span multiple organisations.');
                    }
                }
            }
            if (array_key_exists('company_source', $record)) {
                $value = (int) ($record['company_source'] ?? 0);
                if ($value > 0) {
                    if ($derivedCompanyId === null) {
                        $derivedCompanyId = $value;
                    } elseif ($derivedCompanyId !== $value) {
                        $this->redirectAfterBulkPayment('error', 'Selected ' . $pluralLabel . ' span multiple companies.');
                    }
                }
            }
        }
        if ($orgId <= 0 && $derivedOrgId !== null) {
            $orgId = $derivedOrgId;
        }
        if ($companyId <= 0 && $derivedCompanyId !== null) {
            $companyId = $derivedCompanyId;
        }
        $requiresCompany = $companyField !== null;
        if ($orgId <= 0 || ($requiresCompany && $companyId <= 0)) {
            $scopeText = $requiresCompany ? 'organisation or company' : 'organisation';
            $this->redirectAfterBulkPayment('error', 'Unable to resolve ' . $scopeText . ' for the selected ' . $pluralLabel . '.');
        }

        $userId = $this->currentUserId();
        $columns = [
            'org_id',
            'company_id',
            'vendor_id',
            'bill_id',
            'amount',
            'payment_date',
            'payment_mode',
            'payment_type',
            'payment_direction',
            'settlement_for',
            'counterparty_type',
            'debit_note_id',
            'intercompany_amount',
            'payment_ref_no',
            'remark',
            'createdby',
            'updatedby',
        ];
        $columns = array_values(array_filter($columns, function (string $column): bool {
            return $this->relationHasColumn('payments', $column);
        }));
        $columnSql = implode(',', array_map(function ($col) {
            return '`' . $col . '`';
        }, $columns));
        $valuePlaceholders = implode(',', array_fill(0, count($columns), '?'));
        $insertSql = 'INSERT INTO payments (' . $columnSql . ') VALUES (' . $valuePlaceholders . ')';
        $insertStmt = $this->model->db->prepare($insertSql);
        $paymentForeignKey = $meta['payment_fk'] ?? 'bill_id';

        $createdPaymentIds = [];
        try {
            $this->model->db->beginTransaction();
            foreach ($records as $record) {
                $vendorId = $vendorOverride > 0 ? $vendorOverride : (int) ($record['vendor_primary'] ?? 0);
                if ($vendorId <= 0 && $legacyVendor) {
                    $vendorId = (int) ($record['vendor_fallback'] ?? 0);
                }
                if ($counterpartyType === 'vendor' && $vendorId <= 0) {
                    throw new RuntimeException('Vendor missing for ' . $recordLabel . ' #' . ($record['id'] ?? '?'));
                }
                $amount = $amountOverride > 0 ? $amountOverride : (float) ($record['payable_amount'] ?? 0);
                if ($amount <= 0) {
                    throw new RuntimeException('Amount unavailable for ' . $recordLabel . ' #' . ($record['id'] ?? '?'));
                }
                $billRef = $paymentForeignKey === 'bill_id' ? (int) $record['id'] : null;
                $debitNoteRef = $settlementFor === 'intercompany_debit_note' ? ($paymentForeignKey === 'debit_note_id' ? (int) $record['id'] : $debitNoteId) : $debitNoteId;
                $intercompanyAmountValue = $counterpartyType === 'intercompany'
                    ? ($intercompanyAmountInput > 0 ? $intercompanyAmountInput : $amount)
                    : null;
                $valueMap = [
                    'org_id' => $orgId,
                    'company_id' => $companyId > 0 ? $companyId : null,
                    'vendor_id' => $vendorId > 0 ? $vendorId : null,
                    'bill_id' => $billRef,
                    'amount' => $amount,
                    'payment_date' => $paymentDate,
                    'payment_mode' => $paymentMode,
                    'payment_type' => $paymentType,
                    'payment_direction' => $paymentDirection,
                    'settlement_for' => $settlementFor,
                    'counterparty_type' => $counterpartyType,
                    'debit_note_id' => $debitNoteRef > 0 ? $debitNoteRef : null,
                    'intercompany_amount' => $intercompanyAmountValue,
                    'payment_ref_no' => $paymentRefNo !== '' ? $paymentRefNo : null,
                    'remark' => $remark !== '' ? $remark : null,
                    'createdby' => $userId,
                    'updatedby' => $userId,
                ];
                $payload = [];
                foreach ($columns as $column) {
                    $payload[] = $valueMap[$column] ?? null;
                }
                $insertStmt->execute($payload);
                $createdPaymentIds[] = (int) $this->model->db->lastInsertId();
            }
            $this->model->db->commit();
        } catch (Throwable $e) {
            if ($this->model->db->inTransaction()) {
                $this->model->db->rollBack();
            }
            $message = $e instanceof RuntimeException ? $e->getMessage() : 'Unable to record payments.';
            $this->redirectAfterBulkPayment('error', $message);
        }

        foreach ($createdPaymentIds as $paymentId) {
            $this->syncPaymentVoucherRecord($paymentId, $userId);
        }

        $this->redirectAfterBulkPayment('success', '', count($records));
    }

    /**
     * Title: Redirect after bulk payment
     * Description: Builds a result URL with status, message, and count query params then redirects the user.
     */
    protected function redirectAfterBulkPayment(string $status, string $message = '', int $count = 0): void
    {
        $modelParam = $_POST['model'] ?? ($_GET['model'] ?? 'bills');
        $actionParam = $_POST['redirect_action'] ?? ($_GET['redirect_action'] ?? 'dynamic');
        $query = '?model=' . rawurlencode($modelParam) . '&action=' . rawurlencode($actionParam);
        if ($status !== '') {
            $query .= '&bulk_payment=' . rawurlencode($status);
        }
        if ($message !== '') {
            $query .= '&bulk_payment_message=' . rawurlencode($message);
        }
        if ($count > 0) {
            $query .= '&bulk_payment_count=' . $count;
        }
        header('Location: ' . $query);
        exit;
    }

    /**
     * Title: Render record view
     * Description: Formats a single record with relation labels, user references, and status badges for detail display.
     */
    protected function renderRecordView(array $record): string
    {
        $modelParam = $_GET['model'] ?? $this->table;
        $modelEsc = htmlspecialchars($modelParam, ENT_QUOTES);
        $title = $this->schema['caption'] ?? ucfirst($modelParam);
        $relationMaps = $this->buildRelationMappings();
        $auditFields = array_values(array_intersect(['createdby', 'updatedby'], array_keys($record)));
        $userMap = $this->buildUserNameMap([$record], $auditFields);

        $rowsHtml = '';
        foreach ($this->schema['fields'] as $field => $meta) {
            if (!array_key_exists($field, $record)) {
                continue;
            }
            $label = $meta['caption'] ?? ucfirst(str_replace('_', ' ', $field));
            $value = $record[$field];
            if (isset($relationMaps[$field])) {
                $relationMeta = $relationMaps[$field];
                $value = $this->formatRelationValue($relationMeta['type'], $value, $relationMeta['options']);
            } elseif (in_array($field, $auditFields, true)) {
                $value = $this->formatUserReference($value, $userMap);
            } else {
                $value = $this->formatFieldDisplayValue($field, $value);
            }

            if ($field === 'status' && $this->schemaHasField('status')) {
                $display = $this->formatStatusBadge($record[$field] ?? null);
            } else {
                $stringValue = (string) $value;
                $display = $stringValue === ''
                    ? '<span class="text-muted">—</span>'
                    : nl2br(htmlspecialchars($stringValue, ENT_QUOTES), false);
            }

            $rowsHtml .= '<tr><th scope="row" class="w-25 text-muted">'
                . htmlspecialchars($label, ENT_QUOTES)
                . '</th><td>' . $display . '</td></tr>';
        }

        if ($rowsHtml === '') {
            $rowsHtml = '<tr><td colspan="2" class="text-center text-muted py-4">No details available.</td></tr>';
        }

        $recordId = htmlspecialchars((string) ($record['id'] ?? ''), ENT_QUOTES);
        $backLink = '?model=' . $modelEsc . '&action=index';
        $html = '<div class="row">';
        $html .= '<div class="col-12 col-xl-10 mx-auto">';
        $html .= '<div class="card border-0 shadow-sm">';
        $html .= '<div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">';
        $html .= '<div><p class="fs-xs text-uppercase text-muted mb-1">Details</p><h4 class="card-title mb-0">'
            . htmlspecialchars($title, ENT_QUOTES) . '</h4></div>';
        $html .= '<div class="d-flex gap-2">';
        $html .= '<a href="' . htmlspecialchars($backLink, ENT_QUOTES) . '" class="btn btn-ghost-secondary">Back</a>';
        if (AccessControl::can($this->table, 'edit') && !empty($record['id'])) {
            $editLink = '?model=' . $modelEsc . '&action=edit&id=' . $recordId;
            $html .= '<a href="' . htmlspecialchars($editLink, ENT_QUOTES) . '" class="btn btn-primary">Edit</a>';
        }
        $html .= '</div></div>';
        $html .= '<div class="card-body p-0">';
        $html .= '<div class="table-responsive"><table class="table mb-0">';
        $html .= $rowsHtml;
        $html .= '</table></div>';
        $html .= '</div></div></div></div>';
        return $html;
    }

    /**
     * Title: Fetch listing rows
     * Description: Retrieves rows with optional soft-delete and org scoping, applying default ordering.
     */
    protected function fetchListingRows(): array
    {
        $conditions = [];
        $params = [];
        if ($this->schemaHasField('is_deleted')) {
            $conditions[] = '(is_deleted = 0 OR is_deleted IS NULL)';
        }
        // users.org_id holds a comma-separated list (a user can belong to several firms), so an
        // exact-match scope against the header's single active firm doesn't apply — show all users.
        if ($this->table !== 'users' && $this->schemaHasField('org_id')) {
            $this->applyOrgScope($conditions, $params);
        }
        $sql = 'SELECT * FROM `' . $this->table . '`';
        if (!empty($conditions)) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }
        $sql .= ' ' . $this->buildDefaultOrderClause();
        $stmt = $this->model->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Title: Determine default order
     * Description: Resolves ORDER BY clause from schema settings or falls back to updated/created/id descending.
     */
    protected function buildDefaultOrderClause(): string
    {
        $orderSpec = $this->schema['order'] ?? $this->schema['order_by'] ?? null;
        if (is_string($orderSpec) && trim($orderSpec) !== '') {
            $sanitized = trim(preg_replace('/[^a-z0-9_,\s`.-]/i', '', $orderSpec));
            if ($sanitized !== '') {
                return 'ORDER BY ' . $sanitized;
            }
        }
        if ($this->schemaHasField('updated')) {
            return 'ORDER BY `updated` DESC';
        }
        if ($this->schemaHasField('created')) {
            return 'ORDER BY `created` DESC';
        }
        return 'ORDER BY `id` DESC';
    }

    // Basic table rendering with Steex orders-table styling
    /**
     * Title: Render basic table
     * Description: Outputs a responsive listing table with search, bulk-select, row actions, and optional audit column.
     */
    protected function renderTable($rows) {
        $modelParam = $_GET['model'] ?? '';
        $modelEsc = htmlspecialchars($modelParam, ENT_QUOTES);
        $tableCaption = $this->schema['caption'] ?? ucfirst($modelParam);
        $useModal = $this->shouldUseModalForms();
        $columns = !empty($rows) ? array_keys($rows[0]) : array_keys($this->schema['fields']);
        $columns = $this->filterListingColumns($columns);
        [$columns, $auditColumns] = $this->splitAuditColumns($columns);
        $showAuditColumn = !empty($auditColumns);
        $hasStatusField = $this->schemaHasField('status');
        $cardId = 'staticCrudCard_' . md5($modelParam . $tableCaption);
        $createAttrs = $useModal ? ' data-crud-modal="true"' : '';

        $html = '<div class="row" id="' . $cardId . '_wrapper">';
        $html .= '<div class="col-12">';
        $html .= '<div class="card border-0 shadow-sm" id="' . $cardId . '">';
        $html .= '<div class="card-header">';
        $html .= '<div class="row align-items-center gy-2">';
        $html .= '<div class="col-xl-4 col-lg-5">';
        $html .= '<h5 class="card-title mb-0">' . htmlspecialchars($tableCaption) . '</h5>';
        $html .= '</div>';
        $html .= '<div class="col-xl-4 col-lg-4 col-md-6">';
        $html .= '<div class="search-box">';
        $html .= '<input type="text" class="form-control" placeholder="Search records..." data-crud-search>'; 
        $html .= '<i class="ri-search-line search-icon"></i>';
        $html .= '</div></div>';
        $html .= '<div class="col-md-auto ms-md-auto">';
        $html .= '<div class="d-flex flex-wrap align-items-center gap-2">';
        $html .= '<a href="?model=' . $modelEsc . '&action=create" class="btn btn-primary"' . $createAttrs . '><i class="bi bi-plus-circle align-baseline me-1"></i>Create</a>';
        $html .= '</div></div>';
        $html .= '</div></div>';

        $html .= '<div class="card-body">';
        if (empty($rows)) {
            $html .= '<div class="text-center py-5">';
            $html .= '<div class="avatar-md mx-auto mb-3">';
            $html .= '<div class="avatar-title bg-light text-primary rounded-circle fs-3xl"><i class="bi bi-search"></i></div>';
            $html .= '</div>';
            $html .= '<h5 class="mb-2">No records yet</h5>';
            $html .= '<p class="text-muted mb-3">Use the Create button above to add your first entry.</p>';
            $html .= '<a href="?model=' . $modelEsc . '&action=create" class="btn btn-primary"' . $createAttrs . '><i class="bi bi-plus-circle me-1"></i>Create</a>';
            $html .= '</div>';
        } else {
            $relationMaps = $this->buildRelationMappings();
            $userColumns = array_values(array_intersect(['createdby', 'updatedby'], $auditColumns));
            $userNameMap = $this->buildUserNameMap($rows, $userColumns);

            $html .= '<div class="table-responsive" data-crud-table-wrapper style="overflow-x:auto;overflow-y:visible">';
            $html .= '<table class="table table-borderless table-centered align-middle table-nowrap mb-0">';
            $html .= '<thead class="text-muted table-light"><tr>';
            $html .= '<th style="width:46px">';
            $html .= '<div class="form-check">';
            $html .= '<input class="form-check-input" type="checkbox" data-crud-check-all>';
            $html .= '<label class="form-check-label"></label>';
            $html .= '</div></th>';
            $html .= '<th class="text-center" style="width:60px"><i class="ph-dots-three-vertical"></i></th>';
            foreach ($columns as $col) {
                $caption = $this->schema['fields'][$col]['caption'] ?? $col;
                $html .= '<th scope="col">' . htmlspecialchars($caption) . '</th>';
            }
            if ($showAuditColumn) {
                $html .= '<th class="text-center" style="width:50px"><i class="bi bi-info-circle"></i></th>';
            }
            $html .= '</tr></thead><tbody>';

            foreach ($rows as $row) {
                $rowValues = [];
                $cellsHtml = '';
                foreach ($columns as $col) {
                    $val = $row[$col] ?? '';
                    if (isset($relationMaps[$col])) {
                        $relationMeta = $relationMaps[$col];
                        $val = $this->formatRelationValue($relationMeta['type'], $val, $relationMeta['options']);
                    }
                    if (in_array($col, $userColumns, true)) {
                        $val = $this->formatUserReference($val, $userNameMap);
                    }
                    $displayValue = $this->formatFieldDisplayValue($col, $val);
                    $rowValues[] = $displayValue;

                    if ($col === 'status' && $this->schemaHasField('status')) {
                        $cellsHtml .= '<td>' . $this->formatStatusBadge($row['status'] ?? null) . '</td>';
                    } else {
                        if ($this->isFileField($col) && $displayValue !== '') {
                            $fileLink = $this->buildFileLink((string) $val);
                            $cellsHtml .= '<td>' . ($fileLink ?? htmlspecialchars($displayValue, ENT_QUOTES)) . '</td>';
                        } else {
                            $cellsHtml .= '<td>' . htmlspecialchars($displayValue, ENT_QUOTES) . '</td>';
                        }
                    }
                }
                $auditTooltip = $showAuditColumn ? $this->buildAuditTooltip($row, $auditColumns, $userNameMap) : '';
                if ($showAuditColumn && $auditTooltip !== '') {
                    $rowValues[] = $auditTooltip;
                }
                $searchTokens = strtolower(trim(preg_replace('/\s+/', ' ', implode(' ', $rowValues))));
                $searchAttr = htmlspecialchars($searchTokens, ENT_QUOTES);
                $rowId = htmlspecialchars((string) ($row['id'] ?? ''), ENT_QUOTES);
                $html .= '<tr data-search="' . $searchAttr . '">';
                $html .= '<td><div class="form-check"><input class="form-check-input" type="checkbox" data-crud-check name="chk_child"><label class="form-check-label"></label></div></td>';
                $html .= '<td class="text-end">';
                $dropdown = '<div class="dropdown dropend">';
                $dropdown .= '<button class="btn btn-ghost-secondary btn-icon btn-sm" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Actions"><i class="ph-dots-three-vertical"></i></button>';
                $dropdown .= '<div class="dropdown-menu dropdown-menu-end">';
                if ($hasStatusField) {
                    $isActive = (int) ($row['status'] ?? 0) === 1;
                    $toggleValue = $isActive ? 0 : 1;
                    $toggleLabel = $isActive ? 'Disable' : 'Enable';
                    $toggleIcon = $isActive ? 'ph-power' : 'ph-check-circle';
                    $dropdown .= '<a class="dropdown-item" href="?model=' . $modelEsc . '&action=toggleStatus&id=' . $rowId . '&value=' . $toggleValue . '"><i class="' . $toggleIcon . ' me-2"></i>' . $toggleLabel . '</a>';
                }
                $modalAttr = $useModal ? ' data-crud-modal="true"' : '';
                $dropdown .= '<a class="dropdown-item" href="?model=' . $modelEsc . '&action=show&id=' . $rowId . '"><i class="ph-eye me-2"></i>View</a>';
                $dropdown .= '<a class="dropdown-item" href="?model=' . $modelEsc . '&action=edit&id=' . $rowId . '"' . $modalAttr . '><i class="ph-pencil me-2"></i>Edit</a>';
                $dropdown .= '<a class="dropdown-item text-danger" href="?model=' . $modelEsc . '&action=delete&id=' . $rowId . '" onclick="return confirm(\'Delete this record?\');"><i class="ph-trash me-2"></i>Delete</a>';
                $dropdown .= '</div></div>';
                $html .= $dropdown;
                $html .= '</td>';
                $html .= $cellsHtml;
                if ($showAuditColumn) {
                    $html .= '<td class="text-center">' . $this->renderAuditInfoIcon($auditTooltip) . '</td>';
                }
                $html .= '</tr>';
            }

            $html .= '</tbody></table>';
            $html .= '</div>';
            $html .= '<div class="table-noresult text-center py-4" style="display:none">';
            $html .= '<i class="ph-magnifying-glass fs-1 text-primary"></i>';
            $html .= '<h5 class="mt-2">Sorry! No Result Found</h5>';
            $html .= '<p class="text-muted mb-0">We could not find any matching records for your search.</p>';
            $html .= '</div>';
        }
        $html .= '</div>';
        $html .= '</div>';
        $html .= '</div>';
        $html .= '</div>';

        if ($useModal) {
            $html .= $this->buildCrudModal();
        }

        if (!empty($rows)) {
            $html .= '<script>(function(){var card=document.getElementById("' . $cardId . '");if(!card||card.dataset.enhanced){return;}card.dataset.enhanced="1";var searchInput=card.querySelector("[data-crud-search]");var rows=card.querySelectorAll("tbody tr[data-search]");var tableWrap=card.querySelector("[data-crud-table-wrapper]");var emptyState=card.querySelector(".table-noresult");function applyFilter(){if(!rows.length){return;}var term=searchInput?searchInput.value.trim().toLowerCase():"";var visible=0;rows.forEach(function(row){var hay=row.getAttribute("data-search")||"";var match=term===""||hay.indexOf(term)!==-1;row.classList.toggle("d-none",!match);if(match){visible++;}});if(tableWrap){tableWrap.style.display=visible?"":"none";}if(emptyState){emptyState.style.display=visible?"none":"";}}if(searchInput){searchInput.addEventListener("input",applyFilter);}applyFilter();var checkAll=card.querySelector("[data-crud-check-all]");if(checkAll){var childChecks=card.querySelectorAll("[data-crud-check]");checkAll.addEventListener("change",function(){childChecks.forEach(function(cb){cb.checked=checkAll.checked;});});childChecks.forEach(function(cb){cb.addEventListener("change",function(){if(!cb.checked){checkAll.checked=false;}});});}if(window.bootstrap){card.querySelectorAll(\'[data-bs-toggle="tooltip"]\').forEach(function(el){new bootstrap.Tooltip(el);});}})();</script>';
        }

        return $html;
    }

    // Advanced table rendering: pagination, search, row count selection
    /**
     * Title: Render dynamic table
     * Description: Builds paginated, filterable listings with column toggles, payment filters, and pagination controls.
     */
    public function renderDynamicTable($rows, $page = 1, $perPage = 10, $search = '') {
        $modelParam = $_GET['model'] ?? '';
        $actionParam = $_GET['action'] ?? 'index';
        $modelEsc = htmlspecialchars($modelParam, ENT_QUOTES);
        $tableCaption = $this->schema['caption'] ?? ucfirst($modelParam);
        $listingTabs = $this->getDynamicListingTabs();
        $activeListingTab = '';
        if (!empty($listingTabs)) {
            $requestedTab = (string) ($_GET['list_tab'] ?? '');
            $activeListingTab = array_key_exists($requestedTab, $listingTabs)
                ? $requestedTab
                : (string) array_key_first($listingTabs);
        }
        $columns = !empty($rows) ? array_keys($rows[0]) : array_keys($this->schema['fields']);
        $columns = $this->filterListingColumns($columns);
        [$columns, $auditColumns] = $this->splitAuditColumns($columns);
        $showAuditColumn = !empty($auditColumns);
        $hasStatusField = $this->schemaHasField('status');
        $isPaymentsModule = ($this->table === 'payments');
        $supportsReimbursement = $this->schemaHasField('is_reimbursement');
        $hasReimbursementNoteField = $this->schemaHasField('reimbursement_note_id');
        $hasCompanyField = $this->schemaHasField('company_id');
        $hasOrgField = $this->schemaHasField('org_id');
        $paymentSourceMeta = $this->getPaymentSourceMeta();
        $bulkPaymentUiEnabled = $paymentSourceMeta && method_exists($this, 'buildBulkPaymentModal');
        $reimbursementAggregationEnabled = $supportsReimbursement
            && AccessControl::can('debit_notes', 'store')
            && method_exists($this, 'buildReimbursementAggregationModal')
            && method_exists($this, 'buildReimbursementAggregationScript');
        $showReimbursementFilter = $supportsReimbursement;
        $reimbursementFilter = $showReimbursementFilter ? ($_GET['reimbursement'] ?? '') : '';
        $linkedCompanyFilterConfig = !$hasCompanyField ? $this->resolveLinkedCompanyFilterConfig() : null;
        $showCompanyFilter = $hasCompanyField || $linkedCompanyFilterConfig !== null;
        $companyFilter = $showCompanyFilter ? (int) ($_GET['company_id'] ?? 0) : 0;
        $companyFilterOptions = [];
        if ($showCompanyFilter) {
            if ($hasCompanyField && !empty($this->schema['fields']['company_id'])) {
                $companyFilterOptions = $this->loadRelationOptions($this->schema['fields']['company_id']);
            } elseif ($linkedCompanyFilterConfig !== null) {
                $companyFilterOptions = $linkedCompanyFilterConfig['options'];
            }
        }
        $showPaymentDirectionFilter = $isPaymentsModule && $this->schemaHasField('payment_direction');
        $paymentDirectionFilter = $showPaymentDirectionFilter ? ($_GET['payment_direction'] ?? '') : '';
        $bulkPaymentState = $bulkPaymentUiEnabled ? ($_GET['bulk_payment'] ?? '') : '';
        $bulkPaymentMessage = $bulkPaymentUiEnabled ? ($_GET['bulk_payment_message'] ?? '') : '';
        $bulkPaymentCount = $bulkPaymentUiEnabled ? (int) ($_GET['bulk_payment_count'] ?? 0) : 0;
        $reimbStatus = $reimbursementAggregationEnabled ? ($_GET['reimb_status'] ?? '') : '';
        $reimbMessage = $reimbursementAggregationEnabled ? ($_GET['reimb_message'] ?? '') : '';
        $reimbCount = $reimbursementAggregationEnabled ? (int) ($_GET['reimb_count'] ?? 0) : 0;

        if (isset($_GET['columns'])) {
            $submitted = is_array($_GET['columns']) ? $_GET['columns'] : explode(',', $_GET['columns']);
            $visibleCols = array_values(array_intersect($columns, $submitted));
        } else {
            $visibleCols = $columns;
        }
        if (empty($visibleCols)) {
            $visibleCols = $columns;
        }

        if (isset($_GET['export_columns'])) {
            $submittedExport = is_array($_GET['export_columns']) ? $_GET['export_columns'] : explode(',', $_GET['export_columns']);
            $exportCols = array_values(array_intersect($columns, $submittedExport));
        } else {
            $exportCols = $columns;
        }

        if ($search !== '') {
            $rows = array_filter($rows, function ($row) use ($search) {
                foreach ($row as $val) {
                    if (stripos((string) $val, $search) !== false) {
                        return true;
                    }
                }
                return false;
            });
        }

        if ($showReimbursementFilter && in_array($reimbursementFilter, ['0', '1'], true)) {
            $rows = array_values(array_filter($rows, function ($row) use ($reimbursementFilter) {
                return (string) ($row['is_reimbursement'] ?? '0') === $reimbursementFilter;
            }));
        }

        if ($showCompanyFilter && $companyFilter > 0) {
            if ($hasCompanyField) {
                $rows = array_values(array_filter($rows, function ($row) use ($companyFilter) {
                    return (int) ($row['company_id'] ?? 0) === $companyFilter;
                }));
            } elseif ($linkedCompanyFilterConfig !== null) {
                $rows = $this->filterRowsByLinkedCompany($rows, $companyFilter, $linkedCompanyFilterConfig);
            }
        }

        if ($showPaymentDirectionFilter && in_array($paymentDirectionFilter, ['outgoing', 'incoming'], true)) {
            $rows = array_values(array_filter($rows, function ($row) use ($paymentDirectionFilter) {
                return (string) ($row['payment_direction'] ?? '') === $paymentDirectionFilter;
            }));
        }

        if ($activeListingTab !== '') {
            $rows = $this->filterRowsForDynamicListingTab($rows, $activeListingTab);
        }

        $totalRows = count($rows);
        $totalPages = max(1, (int) ceil($totalRows / $perPage));
        $page = max(1, min($page, $totalPages));
        $offset = ($page - 1) * $perPage;
        $rows = array_slice($rows, $offset, $perPage);
        $currentCount = count($rows);

        $relationMaps = $this->buildRelationMappings();

        $columnsQueryString = !empty($visibleCols) ? '&columns=' . rawurlencode(implode(',', $visibleCols)) : '';
        $actionQueryString = $actionParam !== '' ? '&action=' . rawurlencode($actionParam) : '';
        $searchQueryString = '&search=' . urlencode($search);
        $paymentDirectionQueryString = ($showPaymentDirectionFilter && $paymentDirectionFilter !== '')
            ? '&payment_direction=' . rawurlencode($paymentDirectionFilter)
            : '';
        $reimbursementQueryString = ($showReimbursementFilter && $reimbursementFilter !== '')
            ? '&reimbursement=' . rawurlencode($reimbursementFilter)
            : '';
        $companyQueryString = ($showCompanyFilter && $companyFilter > 0)
            ? '&company_id=' . $companyFilter
            : '';
        $listTabQueryString = $activeListingTab !== ''
            ? '&list_tab=' . rawurlencode($activeListingTab)
            : '';
        $baseLink = '?model=' . rawurlencode($modelParam) . $actionQueryString . '&perPage=' . $perPage . $searchQueryString . $columnsQueryString . $paymentDirectionQueryString . $reimbursementQueryString . $companyQueryString . $listTabQueryString;
        $resetLink = '?model=' . rawurlencode($modelParam) . $actionQueryString . $listTabQueryString;
        $showBulkPaymentAction = $bulkPaymentUiEnabled && $this->shouldRenderBulkPaymentAction($activeListingTab);
        $showReimbursementAggregationAction = $reimbursementAggregationEnabled && $this->shouldRenderReimbursementAggregationAction($activeListingTab);
        $reimbursementButtonLabel = $this->getReimbursementAggregationButtonLabel($activeListingTab);

        $html = '<div class="row" id="dynamicCrudList">';
        $html .= '<div class="col-12">';

        if (!empty($listingTabs)) {
            $query = $_GET;
            unset($query['page']);
            $query['model'] = $modelParam;
            $query['action'] = $actionParam;
            $html .= '<div class="mb-4">';
            $html .= '<ul class="nav nav-tabs nav-tabs-custom nav-success" role="tablist">';
            foreach ($listingTabs as $tabId => $tabLabel) {
                $query['list_tab'] = $tabId;
                $isActive = $activeListingTab === (string) $tabId ? ' active' : '';
                $tabLink = '?' . http_build_query($query);
                $html .= '<li class="nav-item" role="presentation">';
                $html .= '<a class="nav-link' . $isActive . '" href="' . htmlspecialchars($tabLink, ENT_QUOTES) . '">' . htmlspecialchars((string) $tabLabel, ENT_QUOTES) . '</a>';
                $html .= '</li>';
            }
            $html .= '</ul>';
            $html .= '</div>';
        }

        $html .= '<div class="card border-0 shadow-sm mb-4">';
        $html .= '<div class="card-body">';
        $html .= '<form method="get" class="row g-3 align-items-center" id="dynamicTableForm">';
        $html .= '<input type="hidden" name="model" value="' . $modelEsc . '">';
        $html .= '<input type="hidden" name="action" value="' . htmlspecialchars($actionParam, ENT_QUOTES) . '">';
        $html .= '<input type="hidden" name="page" value="1">';
        if ($activeListingTab !== '') {
            $html .= '<input type="hidden" name="list_tab" value="' . htmlspecialchars($activeListingTab, ENT_QUOTES) . '">';
        }

        $html .= '<div class="col-xxl-4 col-lg-5">';
        $html .= '<div class="search-box">';
        $html .= '<input type="text" class="form-control search" name="search" placeholder="Search records..." value="' . htmlspecialchars($search, ENT_QUOTES) . '">';
        $html .= '<i class="ri-search-line search-icon"></i>';
        $html .= '</div>';
        $html .= '</div>';

        $html .= '<div class="col-xxl-2 col-md-4">';
        $html .= '<select name="perPage" class="form-select" id="perPageSelect">';
        foreach ([10, 25, 50, 100] as $opt) {
            $selected = ($perPage == $opt) ? 'selected' : '';
            $html .= '<option value="' . $opt . '" ' . $selected . '>' . $opt . ' rows</option>';
        }
        $html .= '</select>';
        $html .= '</div>';

        if ($showPaymentDirectionFilter) {
            $html .= '<div class="col-xxl-2 col-md-4">';
            $html .= '<select name="payment_direction" class="form-select" id="paymentDirectionFilter">';
            $options = [
                '' => 'All payments',
                'outgoing' => 'Outgoing',
                'incoming' => 'Incoming',
            ];
            foreach ($options as $value => $label) {
                $selected = ($paymentDirectionFilter === (string) $value) ? 'selected' : '';
                $html .= '<option value="' . htmlspecialchars((string) $value, ENT_QUOTES) . '" ' . $selected . '>' . htmlspecialchars($label) . '</option>';
            }
            $html .= '</select>';
            $html .= '</div>';
        }

        if ($showReimbursementFilter) {
            $html .= '<div class="col-xxl-2 col-md-4">';
            $html .= '<select name="reimbursement" class="form-select" id="reimbursementFilter">';
            $options = [
                '' => 'All bills',
                '1' => 'Reimbursements only',
                '0' => 'Exclude reimbursements',
            ];
            foreach ($options as $value => $label) {
                $selected = ($reimbursementFilter === (string) $value) ? 'selected' : '';
                $html .= '<option value="' . htmlspecialchars((string) $value, ENT_QUOTES) . '" ' . $selected . '>' . htmlspecialchars($label) . '</option>';
            }
            $html .= '</select>';
            $html .= '</div>';
        }

        if ($showCompanyFilter) {
            $html .= '<div class="col-xxl-2 col-md-4">';
            $html .= '<select name="company_id" class="form-select" id="companyFilter">';
            $html .= '<option value="">All companies</option>';
            foreach ($companyFilterOptions as $value => $label) {
                $valueInt = (int) $value;
                if ($valueInt <= 0) {
                    continue;
                }
                $selected = ($companyFilter === $valueInt) ? 'selected' : '';
                $html .= '<option value="' . htmlspecialchars((string) $valueInt, ENT_QUOTES) . '" ' . $selected . '>' . htmlspecialchars((string) $label, ENT_QUOTES) . '</option>';
            }
            $html .= '</select>';
            $html .= '</div>';
        }

        $html .= '<div class="col-xxl-3 col-md-4">';
        $html .= '<div class="dropdown w-100">';
        $html .= '<button class="btn btn-light w-100 dropdown-toggle" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside">Select Columns (' . count($visibleCols) . ')</button>';
        $html .= '<div class="dropdown-menu dropdown-menu-md p-3" style="max-height:260px;overflow:auto;">';
        foreach ($columns as $col) {
            $checked = in_array($col, $visibleCols) ? 'checked' : '';
            $caption = $this->schema['fields'][$col]['caption'] ?? $col;
            $colId = preg_replace('/[^a-z0-9_-]/i', '-', $col);
            $html .= '<div class="form-check mb-2">';
            $html .= '<input class="form-check-input column-toggle" type="checkbox" name="columns[]" value="' . htmlspecialchars($col, ENT_QUOTES) . '" id="column-toggle-' . $colId . '" ' . $checked . '>';
            $html .= '<label class="form-check-label" for="column-toggle-' . $colId . '">' . htmlspecialchars($caption) . '</label>';
            $html .= '</div>';
        }
        $html .= '</div>';
        $html .= '</div>';
        $html .= '</div>';

        $html .= '<div class="col-xxl-3 col-md-4 d-flex gap-2">';
        $html .= '<button type="submit" class="btn btn-primary flex-fill"><i class="bi bi-funnel align-baseline me-1"></i>Apply Filters</button>';
        $html .= '<a href="' . htmlspecialchars($resetLink, ENT_QUOTES) . '" class="btn btn-ghost-secondary flex-fill">Reset</a>';
        $html .= '</div>';

        $html .= '</form>';
        $html .= '</div>';
        $html .= '</div>';

        $html .= '<div class="card border-0 shadow-sm">';
        $html .= '<div class="card-header d-flex align-items-center flex-wrap gap-2">';
        $html .= '<div class="flex-grow-1">';
        $html .= '<h5 class="card-title mb-0">' . htmlspecialchars($tableCaption) . ' <span class="badge bg-dark-subtle text-dark ms-1">' . $totalRows . '</span></h5>';
        $html .= '</div>';
        $html .= '<div class="flex-shrink-0 d-flex flex-wrap align-items-center gap-2">';
        $html .= '<form method="get" action="export.php" class="d-flex align-items-center gap-2" id="exportForm">';
        $html .= '<input type="hidden" name="model" value="' . $modelEsc . '">';
        if ($activeListingTab !== '') {
            $html .= '<input type="hidden" name="list_tab" value="' . htmlspecialchars($activeListingTab, ENT_QUOTES) . '">';
        }
        if ($showPaymentDirectionFilter && $paymentDirectionFilter !== '') {
            $html .= '<input type="hidden" name="payment_direction" value="' . htmlspecialchars($paymentDirectionFilter, ENT_QUOTES) . '">';
        }
        if ($showReimbursementFilter && $reimbursementFilter !== '') {
            $html .= '<input type="hidden" name="reimbursement" value="' . htmlspecialchars($reimbursementFilter, ENT_QUOTES) . '">';
        }
        if ($showCompanyFilter && $companyFilter > 0) {
            $html .= '<input type="hidden" name="company_id" value="' . $companyFilter . '">';
        }
        $html .= '<div class="btn-group">';
        $html .= '<button type="submit" class="btn btn-subtle-success">Export</button>';
        $html .= '<button type="button" class="btn btn-subtle-success dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false"><span class="visually-hidden">Toggle export columns</span></button>';
        $html .= '<div class="dropdown-menu dropdown-menu-end p-3" style="min-width:220px;max-height:260px;overflow:auto;">';
        foreach ($columns as $col) {
            $checked = in_array($col, $exportCols) ? 'checked' : '';
            $caption = $this->schema['fields'][$col]['caption'] ?? $col;
            $colId = preg_replace('/[^a-z0-9_-]/i', '-', $col);
            $html .= '<div class="form-check mb-2">';
            $html .= '<input class="form-check-input export-column-toggle" type="checkbox" name="export_columns[]" value="' . htmlspecialchars($col, ENT_QUOTES) . '" id="export-column-' . $colId . '" ' . $checked . '>';
            $html .= '<label class="form-check-label" for="export-column-' . $colId . '">' . htmlspecialchars($caption) . '</label>';
            $html .= '</div>';
        }
        $html .= '</div>';
        $html .= '</div>';
        $html .= '</form>';
        if ($showBulkPaymentAction) {
            $html .= '<button type="button" class="btn btn-warning" id="bulkPaymentTrigger" data-bs-toggle="modal" data-bs-target="#bulkPaymentModal" disabled><i class="bi bi-cash-coin align-baseline me-1"></i>Record Payment</button>';
        }
        if ($showReimbursementAggregationAction) {
            $html .= '<button type="button" class="btn btn-outline-secondary" id="reimbursementAggregateTrigger" data-bs-toggle="modal" data-bs-target="#reimbursementAggregateModal" disabled><i class="bi bi-arrow-left-right align-baseline me-1"></i>' . htmlspecialchars($reimbursementButtonLabel, ENT_QUOTES) . '</button>';
        }
        $html .= '<a href="?model=' . $modelEsc . '&action=create" class="btn btn-primary"><i class="bi bi-plus-circle align-baseline me-1"></i>Create</a>';
        $html .= '</div>';
        $html .= '</div>';

        $html .= '<div class="card-body">';
        if ($bulkPaymentUiEnabled && $bulkPaymentState !== '') {
            $alertType = $bulkPaymentState === 'success' ? 'success' : 'danger';
            if ($bulkPaymentState === 'success' && $bulkPaymentMessage === '' && $bulkPaymentCount > 0) {
                $bulkPaymentMessage = $bulkPaymentCount . ' payment' . ($bulkPaymentCount === 1 ? '' : 's') . ' recorded successfully.';
            }
            $alertCopy = $bulkPaymentMessage !== '' ? htmlspecialchars($bulkPaymentMessage) : ($bulkPaymentState === 'success' ? 'Payments recorded successfully.' : 'Unable to record payments.');
            $html .= '<div class="alert alert-' . $alertType . ' alert-dismissible fade show" role="alert">' . $alertCopy;
            $html .= '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>';
            $html .= '</div>';
        }
        if ($reimbursementAggregationEnabled && $reimbStatus !== '') {
            $reimbAlertType = $reimbStatus === 'success' ? 'success' : 'danger';
            if ($reimbStatus === 'success' && $reimbMessage === '' && $reimbCount > 0) {
                $reimbMessage = $reimbCount . ' bill' . ($reimbCount === 1 ? '' : 's') . ' aggregated successfully.';
            }
            $reimbCopy = $reimbMessage !== '' ? htmlspecialchars($reimbMessage) : ($reimbStatus === 'success' ? 'Debit note created successfully.' : 'Unable to generate debit note.');
            $html .= '<div class="alert alert-' . $reimbAlertType . ' alert-dismissible fade show" role="alert">' . $reimbCopy;
            $html .= '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>';
            $html .= '</div>';
        }
        $userColumns = array_values(array_intersect(['createdby', 'updatedby'], $auditColumns));
        $userNameMap = $this->buildUserNameMap($rows, $userColumns);

        if ($totalRows === 0) {
            $html .= '<div class="text-center py-5">';
            $html .= '<div class="avatar-md mx-auto mb-3">';
            $html .= '<div class="avatar-title bg-light text-primary rounded-circle fs-3xl">';
            $html .= '<i class="bi bi-search"></i>';
            $html .= '</div></div>';
            $html .= '<h5 class="mb-2">No records found</h5>';
            $html .= '<p class="text-muted mb-0">' . ($search !== '' ? 'Try adjusting your search criteria.' : 'Start by creating your first record.') . '</p>';
            $html .= '</div>';
        } else {
            $html .= '<div class="table-responsive" style="overflow-x:auto;overflow-y:visible">';
            $html .= '<table class="table table-centered align-middle table-nowrap mb-0">';
            $html .= '<thead class="table-active"><tr>';
            $html .= '<th style="width:46px">';
            $html .= '<div class="form-check">';
            $html .= '<input class="form-check-input" type="checkbox" data-crud-check-all>';
            $html .= '<label class="form-check-label"></label>';
            $html .= '</div></th>';
            $html .= '<th class="text-center" style="width:60px"><i class="ph-dots-three-vertical"></i></th>';
            foreach ($columns as $col) {
                if (!in_array($col, $visibleCols)) {
                    continue;
                }
                $caption = $this->schema['fields'][$col]['caption'] ?? $col;
                $html .= '<th>' . htmlspecialchars($caption) . '</th>';
            }
            if ($showAuditColumn) {
                $html .= '<th class="text-center" style="width:50px"><i class="bi bi-info-circle"></i></th>';
            }
            $html .= '</tr></thead><tbody>';
            foreach ($rows as $row) {
                $html .= '<tr>';
                $actionRowId = htmlspecialchars((string) $this->resolveListingActionRowId($row, $activeListingTab), ENT_QUOTES);
                $checkboxValue = htmlspecialchars((string) $this->resolveListingCheckboxValue($row, $activeListingTab), ENT_QUOTES);
                $checkboxAttrs = ' value="' . $checkboxValue . '"';
                if ($paymentSourceMeta && !empty($paymentSourceMeta['amount_field'])) {
                    $amountField = $paymentSourceMeta['amount_field'];
                    $amount = isset($row[$amountField]) ? (float) $row[$amountField] : 0;
                    $formattedAmount = htmlspecialchars(number_format($amount, 2, '.', ''), ENT_QUOTES);
                    $checkboxAttrs .= ' data-payment-amount="' . $formattedAmount . '"';
                    $checkboxAttrs .= ' data-bill-amount="' . $formattedAmount . '"';
                }
                if ($hasCompanyField) {
                    $companyIdRaw = (int) ($row['company_id'] ?? 0);
                    $companyLabel = '';
                    if ($companyIdRaw > 0 && isset($relationMaps['company_id']['options'][$companyIdRaw])) {
                        $companyLabel = (string) $relationMaps['company_id']['options'][$companyIdRaw];
                    }
                    if ($companyLabel === '' && $companyIdRaw > 0) {
                        $companyLabel = 'Company #' . $companyIdRaw;
                    }
                    if ($companyIdRaw > 0) {
                        $checkboxAttrs .= ' data-company-id="' . htmlspecialchars((string) $companyIdRaw, ENT_QUOTES) . '"';
                        $checkboxAttrs .= ' data-company-name="' . htmlspecialchars($companyLabel, ENT_QUOTES) . '"';
                    } else {
                        $checkboxAttrs .= ' data-company-id="" data-company-name=""';
                    }
                }
                if ($hasOrgField) {
                    $orgIdRaw = (int) ($row['org_id'] ?? 0);
                    if ($orgIdRaw > 0) {
                        $checkboxAttrs .= ' data-org-id="' . htmlspecialchars((string) $orgIdRaw, ENT_QUOTES) . '"';
                    }
                }
                if ($supportsReimbursement) {
                    $isReimb = (int) ($row['is_reimbursement'] ?? 0) === 1 ? '1' : '0';
                    $checkboxAttrs .= ' data-is-reimbursement="' . $isReimb . '"';
                    if ($hasReimbursementNoteField) {
                        $noteLinked = (int) ($row['reimbursement_note_id'] ?? 0);
                        if ($noteLinked > 0) {
                            $checkboxAttrs .= ' data-reimbursement-note="' . htmlspecialchars((string) $noteLinked, ENT_QUOTES) . '"';
                        }
                    }
                }
                $html .= '<td><div class="form-check"><input class="form-check-input" type="checkbox" data-crud-check' . $checkboxAttrs . '><label class="form-check-label"></label></div></td>';
                $html .= '<td class="text-end">';
                $html .= '<div class="dropdown dropend">';
                $html .= '<button class="btn btn-ghost-secondary btn-icon btn-sm" type="button" data-bs-toggle="dropdown" aria-label="Actions"><i class="ph-dots-three-vertical"></i></button>';
                $html .= '<div class="dropdown-menu dropdown-menu-end">';
                if ($hasStatusField) {
                    $isActive = (int) ($row['status'] ?? 0) === 1;
                    $toggleValue = $isActive ? 0 : 1;
                    $toggleLabel = $isActive ? 'Disable' : 'Enable';
                    $toggleIcon = $isActive ? 'ph-power' : 'ph-check-circle';
                    $html .= '<a class="dropdown-item" href="?model=' . $modelEsc . '&action=toggleStatus&id=' . $actionRowId . '&value=' . $toggleValue . '"><i class="' . $toggleIcon . ' me-2"></i>' . $toggleLabel . '</a>';
                }
                if ($showBulkPaymentAction && $paymentSourceMeta && AccessControl::can('payments', 'create')) {
                    $paymentLink = $this->buildSinglePaymentLink($row, $paymentSourceMeta);
                    if ($paymentLink !== null) {
                        $html .= '<a class="dropdown-item" href="' . htmlspecialchars($paymentLink, ENT_QUOTES) . '"><i class="ph-currency-circle-dollar me-2"></i>Record Payment</a>';
                    }
                } elseif ($showReimbursementAggregationAction && $supportsReimbursement && AccessControl::can('debit_notes', 'store')) {
                    $reimbLink = $this->buildSingleReimbursementLink($row, $activeListingTab);
                    if ($reimbLink !== null) {
                        $html .= '<a class="dropdown-item" href="' . htmlspecialchars($reimbLink, ENT_QUOTES) . '"><i class="ph-arrow-left-right me-2"></i>Reimbursement</a>';
                    }
                }
                $receiptLink = $this->buildReceiptLink($row);
                if ($receiptLink !== null && AccessControl::can('receipts', 'create')) {
                    $html .= '<a class="dropdown-item" href="' . htmlspecialchars($receiptLink, ENT_QUOTES) . '"><i class="ph-receipt me-2"></i>Record Receipt</a>';
                }
                $html .= '<a class="dropdown-item" href="?model=' . $modelEsc . '&action=show&id=' . $actionRowId . '"><i class="ph-eye me-2"></i>View</a>';
                $html .= '<a class="dropdown-item" href="?model=' . $modelEsc . '&action=edit&id=' . $actionRowId . '"><i class="ph-pencil me-2"></i>Edit</a>';
                $html .= '<a class="dropdown-item text-danger" href="?model=' . $modelEsc . '&action=delete&id=' . $actionRowId . '" onclick="return confirm(\'Delete this record?\');"><i class="ph-trash me-2"></i>Delete</a>';
                $html .= '</div></div>';
                $html .= '</td>';
                foreach ($columns as $col) {
                    if (!in_array($col, $visibleCols)) {
                        continue;
                    }
                    $val = $row[$col] ?? '';
                    if (isset($relationMaps[$col])) {
                        $relationMeta = $relationMaps[$col];
                        $val = $this->formatRelationValue($relationMeta['type'], $val, $relationMeta['options']);
                    }
                    if (in_array($col, $userColumns, true)) {
                        $val = $this->formatUserReference($val, $userNameMap);
                    }
                    $displayValue = $this->formatFieldDisplayValue($col, $val);
                    if ($col === 'status' && $this->schemaHasField('status')) {
                        $html .= '<td>' . $this->formatStatusBadge($row['status'] ?? null) . '</td>';
                    } else {
                        if ($this->isFileField($col) && $displayValue !== '') {
                            $fileLink = $this->buildFileLink((string) $val);
                            $html .= '<td>' . ($fileLink ?? htmlspecialchars($displayValue, ENT_QUOTES)) . '</td>';
                        } else {
                            $html .= '<td>' . htmlspecialchars($displayValue, ENT_QUOTES) . '</td>';
                        }
                    }
                }
                if ($showAuditColumn) {
                    $auditTooltip = $this->buildAuditTooltip($row, $auditColumns, $userNameMap);
                    $html .= '<td class="text-center">' . $this->renderAuditInfoIcon($auditTooltip) . '</td>';
                }
                $html .= '</tr>';
            }
            $html .= '</tbody></table>';
            $html .= '</div>';

            $html .= '<div class="row mt-4 align-items-center" id="pagination-element">';
            $html .= '<div class="col-sm">';
            $html .= '<div class="text-muted text-center text-sm-start">Showing <span class="fw-semibold">' . $currentCount . '</span> of <span class="fw-semibold">' . $totalRows . '</span> results</div>';
            $html .= '</div>';
            $html .= '<div class="col-sm-auto mt-3 mt-sm-0">';
            $html .= '<div class="pagination-wrap hstack gap-2 justify-content-center">';
            $prevDisabled = ($page <= 1) ? ' disabled' : '';
            $prevLink = $page <= 1 ? 'javascript:void(0);' : htmlspecialchars($baseLink . '&page=' . ($page - 1), ENT_QUOTES);
            $html .= '<a class="page-item pagination-prev' . $prevDisabled . '" href="' . $prevLink . '"><i class="mdi mdi-chevron-left align-middle"></i></a>';
            $html .= '<ul class="pagination mb-0">';
            for ($i = 1; $i <= $totalPages; $i++) {
                $active = ($i == $page) ? ' active' : '';
                $html .= '<li class="page-item' . $active . '"><a class="page-link" href="' . htmlspecialchars($baseLink . '&page=' . $i, ENT_QUOTES) . '">' . $i . '</a></li>';
            }
            $html .= '</ul>';
            $nextDisabled = ($page >= $totalPages) ? ' disabled' : '';
            $nextLink = $page >= $totalPages ? 'javascript:void(0);' : htmlspecialchars($baseLink . '&page=' . ($page + 1), ENT_QUOTES);
            $html .= '<a class="page-item pagination-next' . $nextDisabled . '" href="' . $nextLink . '"><i class="mdi mdi-chevron-right align-middle"></i></a>';
            $html .= '</div>';
            $html .= '</div>';
            $html .= '</div>';
            $html .= '</div>';
            $html .= '</div>';
        }
        $html .= '</div>';
        $html .= '</div>';
        $html .= '</div>';
        $html .= '</div>';

        $html .= '<script>(function(){var form=document.getElementById("dynamicTableForm");if(form){var perPage=document.getElementById("perPageSelect");if(perPage){perPage.addEventListener("change",function(){form.submit();});}form.querySelectorAll(".column-toggle").forEach(function(cb){cb.addEventListener("change",function(){form.submit();});});}
    var list=document.getElementById("dynamicCrudList");if(list&&!list.dataset.selectReady){list.dataset.selectReady="1";var master=list.querySelector("[data-crud-check-all]");var children=list.querySelectorAll("[data-crud-check]");if(master){master.addEventListener("change",function(){children.forEach(function(cb){cb.checked=master.checked;try{cb.dispatchEvent(new Event("change",{bubbles:true}));}catch(e){var evt=document.createEvent("Event");evt.initEvent("change",true,true);cb.dispatchEvent(evt);}});});}
    children.forEach(function(cb){cb.addEventListener("change",function(){if(!cb.checked&&master){master.checked=false;}});});if(window.bootstrap){list.querySelectorAll(\'[data-bs-toggle="tooltip"]\').forEach(function(el){new bootstrap.Tooltip(el);});}}})();</script>';

        if ($bulkPaymentUiEnabled) {
            if (method_exists($this, 'buildBulkPaymentModal')) {
                $html .= $this->buildBulkPaymentModal($modelParam);
            }
            if (method_exists($this, 'buildBulkPaymentScript')) {
                $html .= $this->buildBulkPaymentScript();
            }
        }

        if ($reimbursementAggregationEnabled) {
            if (method_exists($this, 'buildReimbursementAggregationModal')) {
                $html .= $this->buildReimbursementAggregationModal($modelParam);
            }
            if (method_exists($this, 'buildReimbursementAggregationScript')) {
                $html .= $this->buildReimbursementAggregationScript();
            }
        }

        return $html;
    }

    protected function buildSinglePaymentLink(array $row, array $meta): ?string
    {
        /**
         * Title: Build single payment link
         * Description: Creates a prefilled payments route for a row based on payment source metadata.
         */
        $rowId = (int) ($row['id'] ?? 0);
        if ($rowId <= 0) {
            return null;
        }
        $sourceTable = $meta['table'] ?? $this->table;
        if (!is_string($sourceTable) || $sourceTable === '') {
            return null;
        }
        $query = http_build_query([
            'model' => 'payments',
            'action' => 'create',
            'source_table' => $sourceTable,
            'source_id' => $rowId,
        ]);
        return '?' . $query;
    }

    /**
     * Title: Build single reimbursement link
     * Description: Overridable hook for modules that support a per-row reimbursement action; base class has none.
     */
    protected function buildSingleReimbursementLink(array $row, string $tab): ?string
    {
        return null;
    }

    /**
     * Title: Build receipt link
     * Description: Overridable hook for modules (commission, debit_notes) that support a per-row "Record Receipt" action.
     */
    protected function buildReceiptLink(array $row): ?string
    {
        return null;
    }

    /**
     * Title: Resolve payment source meta
     * Description: Chooses payment source configuration based on current table/module name.
     */
    protected function getPaymentSourceMeta(): ?array
    {
        return $this->paymentSourceMetaFor($this->table);
    }

    /**
     * Title: Payment source meta by table
     * Description: Returns metadata that maps source tables to payment configuration for bulk/single payments.
     */
    protected function paymentSourceMetaFor(string $table): ?array
    {
        switch ($table) {
            case 'bills':
                return [
                    'table' => 'bills',
                    'label' => 'bill',
                    'plural_label' => 'bills',
                    'amount_field' => 'net_payable',
                    'vendor_field' => 'vendor_id',
                    'payment_fk' => 'bill_id',
                    'org_field' => 'org_id',
                    'company_field' => 'company_id',
                    'default_payment_type' => 'bill_payment',
                    'default_payment_direction' => 'outgoing',
                    'default_settlement_for' => 'vendor_bill',
                    'default_counterparty_type' => 'vendor',
                ];
            case 'bills_multi_company':
                return [
                    'table' => 'bills_multi_company',
                    'label' => 'bill',
                    'plural_label' => 'bills',
                    'amount_field' => 'net_payable',
                    'vendor_field' => 'vendor_id',
                    'payment_fk' => 'bill_id',
                    'org_field' => 'org_id',
                    'company_field' => null,
                    'default_payment_type' => 'bill_payment',
                    'default_payment_direction' => 'outgoing',
                    'default_settlement_for' => 'vendor_bill',
                    'default_counterparty_type' => 'vendor',
                ];
            case 'debit_notes':
                return [
                    'table' => 'debit_notes',
                    'label' => 'debit note',
                    'plural_label' => 'debit notes',
                    'amount_field' => 'net_receivable',
                    'vendor_field' => null,
                    'counterparty_field' => 'company_id',
                    'intercompany_amount_field' => 'net_receivable',
                    'payment_fk' => 'debit_note_id',
                    'default_payment_type' => 'bill_payment',
                    'default_payment_direction' => 'incoming',
                    'default_settlement_for' => 'intercompany_debit_note',
                    'default_counterparty_type' => 'intercompany',
                ];
            default:
                return null;
        }
    }

    /**
     * Title: Get schema options
     * Description: Pulls option list for a field from the provided schema with a fallback list.
     */
    protected function schemaOptionsForField(array $schema, string $field, array $fallback = []): array
    {
        $options = [];
        $rawOptions = $schema['fields'][$field]['options'] ?? [];
        if (is_array($rawOptions) && !empty($rawOptions)) {
            foreach ($rawOptions as $key => $option) {
                if (is_array($option)) {
                    $value = isset($option['value']) ? (string) $option['value'] : null;
                    if ($value === null || $value === '') {
                        continue;
                    }
                    $label = (string) ($option['label'] ?? $value);
                    $options[$value] = $label;
                } else {
                    if (is_string($key) && !is_int($key)) {
                        $value = (string) $key;
                        $label = (string) $option;
                    } else {
                        $value = (string) $option;
                        $label = (string) $option;
                    }
                    if ($value === '') {
                        continue;
                    }
                    $options[$value] = $label;
                }
            }
        }
        if (empty($options)) {
            $options = $fallback;
        }
        return $options;
    }

    /**
     * Title: Get schema default
     * Description: Chooses a default value for a field using configured defaults, fallbacks, or first option.
     */
    protected function schemaDefaultForField(array $schema, string $field, array $options, ?string $fallback = null): ?string
    {
        if (empty($options)) {
            return null;
        }
        $configured = $schema['fields'][$field]['default'] ?? null;
        if ($configured !== null && isset($options[$configured])) {
            return $configured;
        }
        if ($fallback !== null && isset($options[$fallback])) {
            return $fallback;
        }
        return array_key_first($options);
    }

    /**
     * Title: Return relation details
     * Description: Provides related record info for belongsTo detail panels via JSON, with access checks.
     */
    public function relationDetails(): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        if (!AccessControl::can($this->table, 'show')) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Access denied.']);
            exit;
        }

        $field = $_GET['field'] ?? '';
        $relatedId = (int) ($_GET['id'] ?? 0);
        if ($field === '' || $relatedId <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid request.']);
            exit;
        }

        $fieldMeta = $this->schema['fields'][$field] ?? null;
        if (!$fieldMeta || empty($fieldMeta['model']) || strtolower($fieldMeta['relation'] ?? '') !== 'belongsto') {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Relation not found.']);
            exit;
        }

        $panelConfig = $fieldMeta['detail_panel'] ?? null;
        $panelEnabled = true;
        if ($panelConfig === null || $panelConfig === false) {
            $panelEnabled = false;
        } elseif (is_array($panelConfig)) {
            $panelEnabled = ($panelConfig['enabled'] ?? true) !== false;
        }
        if (!$panelEnabled) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Detail panel disabled.']);
            exit;
        }

        $relatedSchema = $this->loadSchemaByModel($fieldMeta['model']);
        if (!$relatedSchema || empty($relatedSchema['table'])) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Schema unavailable.']);
            exit;
        }

        $conditions = ['id = ?'];
        if (isset($relatedSchema['fields']['is_deleted'])) {
            $conditions[] = '(is_deleted = 0 OR is_deleted IS NULL)';
        }
        $sql = 'SELECT * FROM `' . $relatedSchema['table'] . '` WHERE ' . implode(' AND ', $conditions) . ' LIMIT 1';

        try {
            $stmt = $this->model->db->prepare($sql);
            $stmt->execute([$relatedId]);
            $record = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Unable to load details.']);
            exit;
        }

        if (!$record) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Record not found.']);
            exit;
        }

        echo json_encode(['success' => true, 'record' => $record], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /**
     * Title: Return tax defaults for selected source row
     * Description: Resolves tax master/rate rows from source entity links (e.g. master item -> HSN/SAC) via JSON.
     */
    public function taxDefaults(): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        if (!AccessControl::can($this->table, 'create') && !AccessControl::can($this->table, 'edit')) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Access denied.']);
            exit;
        }
        if (!class_exists('TaxEngine') || !TaxEngine::isEnabled($this->schema)) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Tax integration is not enabled.']);
            exit;
        }

        $sourceId = (int) ($_GET['source_id'] ?? 0);
        $sourceField = trim((string) ($_GET['source_field'] ?? ''));
        $partyId = (int) ($_GET['party_id'] ?? 0);
        $partyField = trim((string) ($_GET['party_field'] ?? ''));
        $vendorId = (int) ($_GET['vendor_id'] ?? 0);
        $companyId = (int) ($_GET['company_id'] ?? 0);
        if ($partyId <= 0 && $vendorId > 0) {
            $partyId = $vendorId;
            if ($partyField === '') {
                $partyField = 'vendor_id';
            }
        }
        if ($partyId <= 0 && $companyId > 0) {
            $partyId = $companyId;
            if ($partyField === '') {
                $partyField = 'company_id';
            }
        }
        $orgId = (int) ($this->resolveActiveOrgId() ?? 0);
        if ($sourceId <= 0) {
            echo json_encode(['success' => true, 'rows' => []], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        try {
            $rows = TaxEngine::resolveDefaultRowsFromSource($this->schema, $sourceField, $sourceId, [
                'party_id' => $partyId,
                'party_field' => $partyField,
                'vendor_id' => $vendorId,
                'company_id' => $companyId,
                'org_id' => $orgId,
            ]);
            echo json_encode(['success' => true, 'rows' => $rows], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Unable to resolve tax defaults.']);
            exit;
        }
    }

    /**
     * Title: Return relation options
     * Description: Returns filtered relation options as JSON for dependent field rendering.
     */
    public function relationOptions(): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        if (!AccessControl::can($this->table, 'create') && !AccessControl::can($this->table, 'edit')) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Access denied.']);
            exit;
        }

        $field = trim((string) ($_GET['field'] ?? ''));
        if ($field === '') {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Field is required.']);
            exit;
        }

        $fieldMeta = $this->schema['fields'][$field] ?? null;
        if (!is_array($fieldMeta) || empty($fieldMeta['model']) || empty($fieldMeta['relation'])) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Relation field not found.']);
            exit;
        }

        $relationType = strtolower((string) ($fieldMeta['relation'] ?? ''));
        if (!in_array($relationType, ['belongsto', 'hasmany'], true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Unsupported relation type.']);
            exit;
        }

        $table = (string) $fieldMeta['model'];
        if (!$this->relationTableExists($table)) {
            echo json_encode(['success' => true, 'options' => []], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        $valueColumn = trim((string) ($fieldMeta['option_value'] ?? 'id'));
        if ($valueColumn === '' || !preg_match('/^[a-zA-Z0-9_]+$/', $valueColumn) || !$this->relationHasColumn($table, $valueColumn)) {
            $valueColumn = 'id';
        }
        $optionTextRaw = (string) ($fieldMeta['option_text'] ?? '');
        $labelColumns = $this->resolveRelationLabelColumnsList($table, $optionTextRaw);
        $columnsToSelect = array_unique(array_merge([$valueColumn], $labelColumns));

        $conditions = [];
        $params = [];
        if ($this->relationHasColumn($table, 'is_deleted')) {
            $conditions[] = '(is_deleted = 0 OR is_deleted IS NULL)';
        }
        if ($this->relationHasColumn($table, 'status')) {
            $conditions[] = '(status = 1 OR status IS NULL)';
        }
        // Users are assigned to companies/vendors across firms by an admin, not scoped to the
        // admin's own active firm, so skip the auto active-org restriction for this module.
        if ($this->table !== 'users' && $this->relationHasColumn($table, 'org_id')) {
            $activeOrgId = $this->resolveActiveOrgId();
            if ($activeOrgId !== null) {
                $conditions[] = '(`org_id` = :orgId OR `org_id` IS NULL OR `org_id` = 0)';
                $params['orgId'] = $activeOrgId;
            }
        }

        $filterColumn = trim((string) ($_GET['filter_column'] ?? ''));
        if ($filterColumn !== '' && preg_match('/^[a-zA-Z0-9_]+$/', $filterColumn) && $this->relationHasColumn($table, $filterColumn)) {
            $filterValuesRaw = $_GET['filter_values'] ?? ($_GET['filter'] ?? []);
            $filterValues = [];
            if (is_array($filterValuesRaw)) {
                foreach ($filterValuesRaw as $single) {
                    $single = trim((string) $single);
                    if ($single !== '') {
                        $filterValues[] = $single;
                    }
                }
            } else {
                $filterValues = array_values(array_filter(array_map('trim', explode(',', (string) $filterValuesRaw)), 'strlen'));
            }
            $filterValues = array_values(array_unique($filterValues));
            if (!empty($filterValues)) {
                $holders = [];
                foreach ($filterValues as $index => $value) {
                    $paramName = 'f' . $index;
                    $holders[] = ':' . $paramName;
                    $params[$paramName] = $value;
                }
                $conditions[] = '`' . $filterColumn . '` IN (' . implode(', ', $holders) . ')';
            }
        }

        $selectParts = array_map(static function ($column) {
            return '`' . $column . '`';
        }, $columnsToSelect);
        $sql = 'SELECT ' . implode(', ', $selectParts) . ' FROM `' . $table . '`';
        if (!empty($conditions)) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }
        $orderColumns = array_map(static function ($column) {
            return '`' . $column . '`';
        }, $labelColumns);
        if (!empty($orderColumns)) {
            $sql .= ' ORDER BY ' . implode(', ', $orderColumns);
        }

        try {
            $stmt = $this->model->db->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Unable to load relation options.']);
            exit;
        }

        $options = [];
        foreach ($rows as $row) {
            $value = $row[$valueColumn] ?? null;
            if ($value === null || $value === '') {
                continue;
            }
            $labelParts = [];
            foreach ($labelColumns as $column) {
                $part = trim((string) ($row[$column] ?? ''));
                if ($part !== '') {
                    $labelParts[] = $part;
                }
            }
            $label = !empty($labelParts) ? implode(' - ', $labelParts) : (string) $value;
            $options[] = [
                'value' => (string) $value,
                'label' => $label,
            ];
        }

        echo json_encode(['success' => true, 'options' => $options], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    protected function filterListingColumns(array $columns): array {
        $defaultHidden = ['is_deleted'];
        $fields = $this->schema['fields'] ?? [];

        return array_values(array_filter($columns, function ($column) use ($defaultHidden, $fields) {
            $props = $fields[$column] ?? null;
            if (is_array($props) && array_key_exists('list', $props)) {
                return $props['list'] !== false;
            }
            return !in_array($column, $defaultHidden, true);
        }));
    }

    protected function getDynamicListingTabs(): array
    {
        return [];
    }

    protected function filterRowsForDynamicListingTab(array $rows, string $tab): array
    {
        return $rows;
    }

    protected function shouldRenderBulkPaymentAction(string $tab): bool
    {
        return true;
    }

    protected function shouldRenderReimbursementAggregationAction(string $tab): bool
    {
        return true;
    }

    protected function getReimbursementAggregationButtonLabel(string $tab): string
    {
        return 'Aggregate Reimbursements';
    }

    protected function resolveListingCheckboxValue(array $row, string $tab)
    {
        return $row['id'] ?? '';
    }

    protected function resolveListingActionRowId(array $row, string $tab)
    {
        return $row['id'] ?? '';
    }

    protected function resolveLinkedCompanyFilterConfig(): ?array
    {
        $hasMany = $this->schema['has_many'] ?? [];
        if (!is_array($hasMany) || empty($hasMany)) {
            return null;
        }

        foreach ($hasMany as $relation) {
            if (!is_array($relation)) {
                continue;
            }
            $childModel = trim((string) ($relation['model'] ?? ''));
            $parentForeignKey = trim((string) ($relation['foreign_key'] ?? ''));
            if ($childModel === '' || $parentForeignKey === '') {
                continue;
            }

            $childSchema = $this->loadSchemaByModel($childModel);
            if (empty($childSchema['table']) || empty($childSchema['fields']['company_id'])) {
                continue;
            }

            $companyField = $childSchema['fields']['company_id'];
            $isBelongsTo = strtolower((string) ($companyField['relation'] ?? '')) === 'belongsto';
            if (!$isBelongsTo || empty($companyField['model'])) {
                continue;
            }

            return [
                'table' => (string) $childSchema['table'],
                'parent_key' => $parentForeignKey,
                'options' => $this->loadRelationOptions($companyField),
            ];
        }

        return null;
    }

    protected function filterRowsByLinkedCompany(array $rows, int $companyId, array $config): array
    {
        if ($companyId <= 0 || empty($rows)) {
            return $rows;
        }
        $table = trim((string) ($config['table'] ?? ''));
        $parentKey = trim((string) ($config['parent_key'] ?? ''));
        if ($table === '' || $parentKey === '' || !$this->relationTableExists($table)) {
            return $rows;
        }

        $rowIds = [];
        foreach ($rows as $row) {
            $rowId = (int) ($row['id'] ?? 0);
            if ($rowId > 0) {
                $rowIds[$rowId] = $rowId;
            }
        }
        if (empty($rowIds)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($rowIds), '?'));
        $sql = 'SELECT DISTINCT `' . $parentKey . '` AS parent_id FROM `' . $table . '` WHERE `company_id` = ? AND `' . $parentKey . '` IN (' . $placeholders . ')';
        $params = array_merge([$companyId], array_values($rowIds));
        if ($this->relationHasColumn($table, 'is_deleted')) {
            $sql .= ' AND (is_deleted = 0 OR is_deleted IS NULL)';
        }
        if ($this->relationHasColumn($table, 'status')) {
            $sql .= ' AND (status = 1 OR status IS NULL)';
        }

        $stmt = $this->model->db->prepare($sql);
        $stmt->execute($params);
        $allowedIds = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $item) {
            $parentId = (int) ($item['parent_id'] ?? 0);
            if ($parentId > 0) {
                $allowedIds[$parentId] = true;
            }
        }
        if (empty($allowedIds)) {
            return [];
        }

        return array_values(array_filter($rows, function ($row) use ($allowedIds) {
            $rowId = (int) ($row['id'] ?? 0);
            return $rowId > 0 && isset($allowedIds[$rowId]);
        }));
    }

    protected function buildRelationMappings(): array
    {
        $mappings = [];
        foreach ($this->schema['fields'] as $field => $props) {
            if (empty($props['relation']) || empty($props['model'])) {
                continue;
            }
            $relationType = strtolower($props['relation']);
            if (!in_array($relationType, ['belongsto', 'hasmany'], true)) {
                continue;
            }
            $options = $this->loadRelationOptions($props);
            $mappings[$field] = [
                'type' => $relationType,
                'options' => $options,
            ];
                /**
                 * Title: Get schema options
                 * Description: Pulls option list for a field from the provided schema with a fallback list.
                 */
        }
        return $mappings;
    }

    protected function loadRelationOptions(array $props): array
    {
        static $cache = [];
        $table = $props['model'] ?? '';
        if ($table === '') {
            return [];
        }
        $optionTextRaw = (string) ($props['option_text'] ?? '');
        $valueColumn = trim((string) ($props['option_value'] ?? 'id'));
        if ($valueColumn === '' || !preg_match('/^[a-zA-Z0-9_]+$/', $valueColumn) || !$this->relationHasColumn($table, $valueColumn)) {
            $valueColumn = 'id';
        }
        $cacheKey = strtolower($table) . '|' . strtolower($valueColumn) . '|' . strtolower($optionTextRaw);
        if (isset($cache[$cacheKey])) {
            return $cache[$cacheKey];
        }

        require_once __DIR__ . '/Database.php';
        $pdo = Database::getInstance()->getConnection();
        $labelColumns = $this->resolveRelationLabelColumnsList($table, $optionTextRaw);
        $columnsToSelect = array_unique(array_merge([$valueColumn], $labelColumns));

        $conditions = [];
        if ($this->relationHasColumn($table, 'is_deleted')) {
            $conditions[] = '(is_deleted = 0 OR is_deleted IS NULL)';
        }
        if ($this->relationHasColumn($table, 'status')) {
            $conditions[] = '(status = 1 OR status IS NULL)';
        }

        if (!$this->relationTableExists($table)) {
            return $cache[$cacheKey] = [];
        }

        $selectParts = array_map(static function ($column) {
            return '`' . $column . '`';
        }, $columnsToSelect);
        $sql = 'SELECT ' . implode(', ', $selectParts) . ' FROM `' . $table . '`';
        if (!empty($conditions)) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }
        $orderColumns = array_map(static function ($column) {
            return '`' . $column . '`';
        }, $labelColumns);
        if (!empty($orderColumns)) {
            $sql .= ' ORDER BY ' . implode(', ', $orderColumns);
        }
        $stmt = $pdo->query($sql);
        $options = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $value = $row[$valueColumn] ?? null;
            if ($value === null || $value === '') {
                continue;
            }
            $labelParts = [];
            foreach ($labelColumns as $column) {
                $part = trim((string) ($row[$column] ?? ''));
                if ($part !== '') {
                    $labelParts[] = $part;
                }
            }
            $label = $labelParts ? implode(' - ', $labelParts) : (string) $value;
            $options[(string) $value] = $label;
        }

        return $cache[$cacheKey] = $options;
    }

    protected function relationHasColumn(string $table, string $column): bool
    {
        static $cache = [];
        $key = strtolower($table) . ':' . strtolower($column);
        if (isset($cache[$key])) {
            return $cache[$key];
        }

        if (!$this->relationTableExists($table)) {
            return $cache[$key] = false;
        }

        require_once __DIR__ . '/Database.php';
        $pdo = Database::getInstance()->getConnection();
        $stmt = $pdo->prepare('SHOW COLUMNS FROM `' . $table . '` LIKE :column');
        $stmt->execute(['column' => $column]);
        return $cache[$key] = (bool) $stmt->fetch();
    }

    protected function relationTableExists(string $table): bool
    {
        static $cache = [];
        $table = strtolower(trim($table));
        if ($table === '') {
            return false;
        }
        if (isset($cache[$table])) {
            return $cache[$table];
        }

        require_once __DIR__ . '/Database.php';
        $pdo = Database::getInstance()->getConnection();
        $stmt = $pdo->prepare('SHOW TABLES LIKE :table');
        $stmt->execute(['table' => $table]);
        $exists = (bool) $stmt->fetchColumn();
        $cache[$table] = $exists;
        return $exists;
    }

    /**
     * Title: Format relation value
     * Description: Converts foreign key values to human labels, handling has-many lists and single option lookups.
     */
    protected function formatRelationValue(string $type, $rawValue, array $options): string
    {
        if ($type === 'hasmany') {
            $values = is_array($rawValue) ? $rawValue : explode(',', (string) $rawValue);
            $values = array_values(array_filter(array_map('trim', $values), 'strlen'));
            if (empty($values)) {
                return '';
            }
            $labels = array_map(function ($value) use ($options) {
                return $options[$value] ?? $value;
            }, $values);
            return implode(', ', $labels);
        }

        $key = is_array($rawValue) ? reset($rawValue) : $rawValue;
        return (string) ($options[$key] ?? $key);
    }

    /**
     * Title: Format field display
     * Description: Renders a value using schema options, boolean labels, or stringification for listing/detail views.
     */
    protected function formatFieldDisplayValue(string $field, $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        $fieldMeta = $this->schema['fields'][$field] ?? null;
        if ($fieldMeta === null) {
            return $this->stringifyValue($value);
        }

        if (!empty($fieldMeta['options']) && is_array($fieldMeta['options'])) {
            $values = $this->normalizeOptionValues($value, $fieldMeta);
            $labels = [];
            foreach ($values as $single) {
                $labels[] = $this->matchOptionLabel($fieldMeta['options'], $single);
            }
            $labels = array_values(array_filter($labels, function ($label) {
                return $label !== null && $label !== '';
            }));
                /**
                 * Title: Get schema default
                 * Description: Determines the default value for a field using schema config, option keys, or a fallback.
                 */
            if (!empty($labels)) {
                return implode(', ', $labels);
            }
        }

        $inputType = strtolower($fieldMeta['input'] ?? '');
        $fieldType = strtolower($fieldMeta['type'] ?? '');
        if ($inputType === 'switch' || $fieldType === 'boolean') {
            return $this->formatBooleanLabel($value);
        }

        return $this->stringifyValue($value);
    }
        /**
         * Title: Return relation details
         * Description: Outputs related records for AJAX relation lookups with optional filters and pagination.
         */

    /**
     * Title: Normalize option values
     * Description: Ensures option values are in array form, splitting comma-separated strings when allowed.
     */
    protected function normalizeOptionValues($value, array $fieldMeta): array
    {
        if (is_array($value)) {
            return array_values(array_filter(array_map('trim', array_map('strval', $value)), 'strlen'));
        }
        $allowsMultiple = !empty($fieldMeta['multiple'])
            || in_array(strtolower($fieldMeta['input'] ?? ''), ['multiselect', 'checkboxlist'], true);
        if ($allowsMultiple && is_string($value) && strpos($value, ',') !== false) {
            $parts = array_map('trim', explode(',', $value));
            return array_values(array_filter($parts, 'strlen'));
        }
        return [(string) $value];
    }

    /**
     * Title: Match option label
     * Description: Finds the label for a given option value within schema-defined options.
     */
    protected function matchOptionLabel(array $options, $value): ?string
    {
        foreach ($options as $option) {
            if (!is_array($option)) {
                continue;
            }
            $optionValue = (string) ($option['value'] ?? '');
            if ((string) $value === $optionValue) {
                return (string) ($option['label'] ?? $optionValue);
            }
        }
        return null;
    }

    /**
     * Title: Check file field
     * Description: Determines whether a schema field is configured as a file input/type.
     */
    protected function isFileField(string $field): bool
    {
        $meta = $this->schema['fields'][$field] ?? null;
        if ($meta === null) {
            return false;
        }
        $input = strtolower($meta['input'] ?? '');
        $type = strtolower($meta['type'] ?? '');
        return $input === 'file' || $type === 'file';
    }

    /**
     * Title: Build file link
     * Description: Sanitizes and converts a stored file path to a download/view anchor respecting base URL settings.
     */
    protected function buildFileLink(string $value): ?string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }
        if (preg_match('/^(javascript:|data:)/i', $trimmed)) {
            return null;
        }
        $isAbsolute = preg_match('#^https?://#i', $trimmed) === 1;
        if ($isAbsolute) {
            $url = $trimmed;
        } else {
            $base = rtrim($this->getBaseUrl(), '/');
            $url = $base . '/' . ltrim($trimmed, '/');
        }
        $path = parse_url($trimmed, PHP_URL_PATH) ?: $trimmed;
        $label = basename($path) ?: 'Download';
        $safeUrl = htmlspecialchars($url, ENT_QUOTES);
        $safeLabel = htmlspecialchars($label, ENT_QUOTES);
        return '<a href="' . $safeUrl . '" target="_blank" rel="noopener" download>' . $safeLabel . '</a>';
    }

    /**
     * Title: Resolve base URL
     * Description: Loads and normalizes the application base_url from config for constructing relative links.
     */
    protected function getBaseUrl(): string
    {
        static $baseUrl = null;
        if ($baseUrl !== null) {
            return $baseUrl;
        }
        $configPath = __DIR__ . '/../../config/config.php';
        $config = file_exists($configPath) ? include $configPath : [];
        $base = $config['app']['base_url'] ?? '/';
        $normalized = '/' . trim($base, '/');
        if ($normalized === '//') {
            $normalized = '/';
        }
        return $baseUrl = $normalized;
    }

    /**
     * Title: Format boolean label
     * Description: Normalizes truthy/falsy inputs into Yes/No labels for display.
     */
    protected function formatBooleanLabel($value): string
    {
        $truthy = in_array($value, [true, 1, '1', 'true', 'yes'], true);
        return $truthy ? 'Yes' : 'No';
    }

    /**
     * Title: Format status badge
     * Description: Wraps a status value in a styled badge, defaulting to Active/Inactive when empty.
     */
    protected function formatStatusBadge($value): string
    {
        $label = $this->formatFieldDisplayValue('status', $value);
        $isActive = in_array($value, [1, '1', true], true);
        $badgeClass = $isActive ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary';
        $caption = $label !== '' ? $label : ($isActive ? 'Active' : 'Inactive');
        return '<span class="badge ' . $badgeClass . '">' . htmlspecialchars($caption, ENT_QUOTES) . '</span>';
    }

    /**
     * Title: Stringify value
     * Description: Converts scalars, arrays, or objects to displayable strings with minimal formatting.
     */
    protected function stringifyValue($value): string
    {
        if (is_scalar($value)) {
            return (string) $value;
        }
        if (is_array($value)) {
            return implode(', ', array_map('strval', $value));
        }
        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    protected function getAuditFieldNames(): array
    {
        return ['created', 'updated', 'createdby', 'updatedby'];
    }

    protected function splitAuditColumns(array $columns): array
    {
        $auditFields = array_values(array_intersect($columns, $this->getAuditFieldNames()));
        if (empty($auditFields)) {
            return [$columns, []];
        }
        $filtered = array_values(array_diff($columns, $auditFields));
        return [$filtered, $auditFields];
    }

    protected function buildAuditTooltip(array $row, array $fields, array $userMap): string
    {
        if (empty($fields)) {
            return '';
        }
        $lines = [];
        foreach ($fields as $field) {
            if (!array_key_exists($field, $row)) {
                continue;
            }
            $rawValue = $row[$field];
            if ($rawValue === null || $rawValue === '') {
                continue;
            }
            $label = $this->schema['fields'][$field]['caption'] ?? ucwords(str_replace('_', ' ', $field));
            if (in_array($field, ['createdby', 'updatedby'], true)) {
                $value = $this->formatUserReference($rawValue, $userMap);
            } else {
                $value = $this->formatFieldDisplayValue($field, $rawValue);
            }
            if ($value === '') {
                continue;
            }
            $lines[] = $label . ': ' . $value;
        }
        return implode("\n", $lines);
    }

    protected function renderAuditInfoIcon(string $tooltip): string
    {
        $tooltip = trim($tooltip);
        if ($tooltip === '') {
            $tooltip = 'No audit details available';
        }
        $tooltipHtml = nl2br(htmlspecialchars($tooltip, ENT_QUOTES), false);
        return '<button type="button" class="btn btn-link p-0 text-muted" data-bs-toggle="tooltip" data-bs-html="true" data-bs-placement="top" title="' . $tooltipHtml . '"><i class="bi bi-info-circle"></i></button>';
    }

    protected function buildUserNameMap(array $rows, array $fields): array
    {
        $fields = array_values(array_filter($fields, function ($field) {
            return in_array($field, ['createdby', 'updatedby'], true);
        }));
        if (empty($fields)) {
            return [];
        }
        $ids = [];
        foreach ($rows as $row) {
            foreach ($fields as $field) {
                if (empty($row[$field])) {
                    continue;
                }
                $ids[] = (int) $row[$field];
            }
        }
        $ids = array_values(array_unique(array_filter($ids)));
        if (empty($ids)) {
            return [];
        }

        require_once __DIR__ . '/Database.php';
        $pdo = Database::getInstance()->getConnection();
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = 'SELECT id, first_name, last_name, username, email FROM users WHERE id IN (' . $placeholders . ')';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($ids);
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $nameParts = array_filter([
                trim((string) ($row['first_name'] ?? '')),
                trim((string) ($row['last_name'] ?? '')),
            ], 'strlen');
            $label = implode(' ', $nameParts);
            if ($label === '') {
                $label = $row['username'] ?? $row['email'] ?? ('User #' . $row['id']);
            }
            $map[(int) $row['id']] = $label;
        }
        return $map;
    }

    protected function formatUserReference($value, array $userMap): string
    {
        $id = is_scalar($value) ? (int) $value : (int) ($value['id'] ?? 0);
        if ($id <= 0) {
            return '';
        }
        return $userMap[$id] ?? ('User #' . $id);
    }

    protected function schemaHasField($field) {
        return isset($this->schema['fields'][$field]);
    }

    protected function shouldUseModalForms() {
        return ($this->schema['list'] ?? '') !== 'dynamic';
    }

    protected function isModalRequest() {
        if (!empty($_GET['modal']) && $_GET['modal'] === '1') {
            return true;
        }
        return isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
    }

    protected function expectsJsonResponse(): bool
    {
        $accept = strtolower($_SERVER['HTTP_ACCEPT'] ?? '');
        if (strpos($accept, 'application/json') !== false) {
            return true;
        }
        return isset($_SERVER['HTTP_X_REQUESTED_WITH'])
            && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
    }

    protected function currentUserId() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        return $_SESSION['user']['id'] ?? null;
    }

    protected function redirectToIndex() {
        $modelParam = $_GET['model'] ?? '';
        header('Location: ?model=' . urlencode($modelParam) . '&action=index');
        exit;
    }

    protected function redirectBackOrIndex() {
        $fallback = '?model=' . urlencode($_GET['model'] ?? '') . '&action=index';
        $target = $_SERVER['HTTP_REFERER'] ?? $fallback;
        header('Location: ' . $target);
        exit;
    }

    protected function redirectToEdit(int $id): void {
        $modelParam = $_GET['model'] ?? '';
        header('Location: ?model=' . urlencode($modelParam) . '&action=edit&id=' . urlencode((string) $id));
        exit;
    }

    protected function flashApprovalFeedback(string $type, string $message): void {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $_SESSION['approval_feedback'] = [
            'type' => $type,
            'message' => $message,
        ];
    }

    protected function handleApprovalInlineAction(int $rowId, array $requestData): bool {
        if ($rowId <= 0 || !ApprovalEngine::isEnabled($this->schema)) {
            return false;
        }
        $action = strtolower(trim((string) ($requestData['approval_action'] ?? '')));
        if ($action === '') {
            return false;
        }
        $payload = [
            'action' => $action,
            'line_id' => (int) ($requestData['approval_line_id'] ?? 0),
            'reason' => $requestData['approval_reason'] ?? '',
        ];
        $record = $this->fetchRecordById($rowId);
        if (!$record) {
            $this->flashApprovalFeedback('danger', 'Unable to load this record for approvals.');
            $this->redirectToEdit($rowId);
            return true;
        }
        $result = ApprovalEngine::processAction($this->model->db, $this->schema, $record, $payload, $this->currentUserId());
        $type = !empty($result['success']) ? 'success' : 'danger';
        $message = $result['message'] ?? ($result['success'] ? 'Approval updated.' : 'Unable to update approval.');
        $this->flashApprovalFeedback($type, $message);
        $this->redirectToEdit($rowId);
        return true;
    }

    protected function fetchRecordById(int $id): ?array {
        if ($id <= 0) {
            return null;
        }
        $stmt = $this->model->db->prepare('SELECT * FROM ' . $this->table . ' WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    protected function syncAccountsIntegration(int $rowId): void {
        if (
            $rowId <= 0
            || empty($this->schema['accounts_integration'])
            || empty($this->schema['accounts_integration_fields'])
        ) {
            return;
        }
        $record = $this->fetchRecordById($rowId);
        if (!$record) {
            return;
        }
        $accountId = AccountIntegration::sync($this->schema, $record, $this->model->db);
        if ($accountId && $this->schemaHasField('account_id')) {
            if ((int)($record['account_id'] ?? 0) !== $accountId) {
                $stmt = $this->model->db->prepare('UPDATE ' . $this->table . ' SET account_id = ? WHERE id = ?');
                $stmt->execute([$accountId, $rowId]);
            }
        }
    }

    protected function deactivateAccountsIntegration(int $rowId): void {
        if (
            $rowId <= 0
            || empty($this->schema['accounts_integration'])
            || empty($this->schema['accounts_integration_fields'])
        ) {
            return;
        }
        AccountIntegration::deactivate($this->schema, $rowId, $this->model->db);
    }

    protected function syncVoucherIntegration(int $rowId, ?int $userId = null): void {
        if ($rowId <= 0 || empty($this->schema['accounts_integration_voucher'])) {
            return;
        }
        $record = $this->fetchRecordById($rowId);
        if (!$record) {
            return;
        }
        AccountVoucherIntegration::sync($this->schema, $record, $this->model->db, $userId);
    }

    protected function deactivateVoucherIntegration(int $rowId): void {
        if ($rowId <= 0 || empty($this->schema['accounts_integration_voucher'])) {
            return;
        }
        AccountVoucherIntegration::deactivate($this->schema, $rowId, $this->model->db);
    }

    protected function syncPaymentVoucherRecord(int $paymentId, ?int $userId = null): void
    {
        if ($paymentId <= 0) {
            return;
        }
        $paymentSchema = $this->loadSchemaByModel('payments') ?: [];
        if (empty($paymentSchema['accounts_integration_voucher'])) {
            return;
        }
        $stmt = $this->model->db->prepare('SELECT * FROM payments WHERE id = ?');
        $stmt->execute([$paymentId]);
        $record = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$record) {
            return;
        }
        AccountVoucherIntegration::sync($paymentSchema, $record, $this->model->db, $userId);
    }

    protected function syncHasManyRelations(int $parentId, array $requestData): void
    {
        if ($parentId <= 0 || empty($this->schema['has_many']) || !is_array($this->schema['has_many'])) {
            return;
        }
        foreach ($this->schema['has_many'] as $key => $config) {
            $rows = $requestData[$key] ?? [];
            $rows = is_array($rows) ? array_values($rows) : [];
            $deletedKey = $key . '_deleted';
            $deletedIds = isset($requestData[$deletedKey]) ? (array) $requestData[$deletedKey] : [];
            $this->persistHasManyRows((string) $key, $config, $parentId, $rows, $deletedIds);
        }
    }

    protected function deleteHasManyRelations(int $parentId): void
    {
        if ($parentId <= 0 || empty($this->schema['has_many']) || !is_array($this->schema['has_many'])) {
            return;
        }
        foreach ($this->schema['has_many'] as $key => $config) {
            $childSchema = $this->loadSchemaByModel($config['model'] ?? $key);
            if (empty($childSchema['table'])) {
                continue;
            }
            $foreignKey = $config['foreign_key'] ?? (($this->schema['table'] ?? 'parent') . '_id');
            $userId = $this->currentUserId();
            if (isset($childSchema['fields']['is_deleted'])) {
                $set = ['is_deleted = 1'];
                $values = [];
                if (isset($childSchema['fields']['status'])) {
                    $set[] = 'status = 0';
                }
                if (isset($childSchema['fields']['updated'])) {
                    $set[] = 'updated = ?';
                    $values[] = date('Y-m-d H:i:s');
                }
                if (isset($childSchema['fields']['updatedby'])) {
                    $set[] = 'updatedby = ?';
                    $values[] = $userId;
                }
                $values[] = $parentId;
                $sql = 'UPDATE ' . $childSchema['table'] . ' SET ' . implode(', ', $set) . ' WHERE `' . $foreignKey . '` = ?';
            } else {
                $sql = 'DELETE FROM ' . $childSchema['table'] . ' WHERE `' . $foreignKey . '` = ?';
                $values = [$parentId];
            }
            $stmt = $this->model->db->prepare($sql);
            $stmt->execute($values);
        }
    }

    protected function persistHasManyRows(string $key, array $config, int $parentId, array $rows, array $deletedIds): void
    {
        $childModel = $config['model'] ?? $key;
        $childSchema = $this->loadSchemaByModel($childModel);
        if (empty($childSchema['table']) || empty($childSchema['fields'])) {
            return;
        }
        $foreignKey = $config['foreign_key'] ?? (($this->schema['table'] ?? 'parent') . '_id');
        $fieldList = $this->resolveHasManyFieldList($childSchema, $config, $foreignKey);
        if (!empty($deletedIds)) {
            $this->deleteChildRows($childSchema, $deletedIds);
        }
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $rowId = isset($row['id']) ? (int) $row['id'] : 0;
            if ($rowId <= 0 && $this->isChildRowEmpty($row, $fieldList)) {
                continue;
            }
            if ($rowId > 0) {
                $payload = $this->buildChildUpdatePayload($childSchema, $row, $foreignKey);
                if (empty($payload)) {
                    continue;
                }
                $set = [];
                $values = [];
                foreach ($payload as $column => $value) {
                    $set[] = '`' . $column . '` = ?';
                    $values[] = $value;
                }
                if (isset($childSchema['fields']['is_deleted']) && !array_key_exists('is_deleted', $payload)) {
                    $set[] = '`is_deleted` = 0';
                    $values[] = 0;
                }
                $values[] = $rowId;
                $sql = 'UPDATE ' . $childSchema['table'] . ' SET ' . implode(', ', $set) . ' WHERE id = ?';
                $stmt = $this->model->db->prepare($sql);
                $stmt->execute($values);
            } else {
                $payload = $this->buildChildInsertPayload($childSchema, $row, $foreignKey, $parentId);
                if (empty($payload)) {
                    continue;
                }
                $columns = array_keys($payload);
                $placeholders = implode(',', array_fill(0, count($columns), '?'));
                $columnSql = implode(',', array_map(function ($col) {
                    return '`' . $col . '`';
                }, $columns));
                $sql = 'INSERT INTO ' . $childSchema['table'] . ' (' . $columnSql . ') VALUES (' . $placeholders . ')';
                $stmt = $this->model->db->prepare($sql);
                $stmt->execute(array_values($payload));
            }
        }
    }

    protected function resolveHasManyFieldList(array $childSchema, array $config, string $foreignKey): array
    {
        $fields = [];
        if (!empty($config['fields']) && is_array($config['fields'])) {
            $fields = $config['fields'];
        } elseif (!empty($childSchema['fields'])) {
            $fields = array_keys($childSchema['fields']);
        }
        $alwaysSkip = ['id', $foreignKey, 'created', 'updated', 'createdby', 'updatedby', 'is_deleted'];
        return array_values(array_filter($fields, function ($field) use ($childSchema, $alwaysSkip) {
            if (!isset($childSchema['fields'][$field])) {
                return false;
            }
            return !in_array($field, $alwaysSkip, true);
        }));
    }

    protected function isChildRowEmpty(array $row, array $fieldList): bool
    {
        if (empty($fieldList)) {
            return true;
        }
        foreach ($fieldList as $field) {
            if (!array_key_exists($field, $row)) {
                continue;
            }
            $value = $row[$field];
            if (is_array($value)) {
                $flattened = implode('', array_filter(array_map('trim', $value), 'strlen'));
                if ($flattened !== '') {
                    return false;
                }
            } else {
                if ($value !== '' && $value !== null) {
                    return false;
                }
            }
        }
        return true;
    }

    protected function buildChildInsertPayload(array $childSchema, array $row, string $foreignKey, int $parentId): array
    {
        $payload = [];
        $skip = ['id', $foreignKey, 'created', 'updated', 'createdby', 'updatedby', 'is_deleted'];
        foreach ($childSchema['fields'] as $field => $props) {
            if (in_array($field, $skip, true)) {
                continue;
            }
            if (!array_key_exists($field, $row)) {
                continue;
            }
            $value = $row[$field];
            if ($value === '' || $value === null || (is_array($value) && count(array_filter($value, 'strlen')) === 0)) {
                continue;
            }
            $payload[$field] = $this->normalizePostedValue($field, $value);
        }
        $payload[$foreignKey] = $parentId;
        if (isset($childSchema['fields']['status']) && !array_key_exists('status', $payload)) {
            $payload['status'] = $row['status'] ?? ($childSchema['fields']['status']['default'] ?? 1);
        }
        if (isset($childSchema['fields']['is_deleted'])) {
            $payload['is_deleted'] = 0;
        }
        $now = date('Y-m-d H:i:s');
        if (isset($childSchema['fields']['created'])) {
            $payload['created'] = $now;
        }
        if (isset($childSchema['fields']['updated'])) {
            $payload['updated'] = $now;
        }
        $userId = $this->currentUserId();
        if (isset($childSchema['fields']['createdby'])) {
            $payload['createdby'] = $userId;
        }
        if (isset($childSchema['fields']['updatedby'])) {
            $payload['updatedby'] = $userId;
        }
        return $payload;
    }

    protected function buildChildUpdatePayload(array $childSchema, array $row, string $foreignKey): array
    {
        $payload = [];
        $skip = ['id', $foreignKey, 'created', 'createdby'];
        foreach ($childSchema['fields'] as $field => $props) {
            if (in_array($field, $skip, true)) {
                continue;
            }
            if (!array_key_exists($field, $row)) {
                continue;
            }
            $value = $row[$field];
            if ($value === null) {
                $payload[$field] = null;
                continue;
            }
            $payload[$field] = $this->normalizePostedValue($field, $value);
        }
        if (isset($childSchema['fields']['is_deleted'])) {
            $payload['is_deleted'] = 0;
        }
        $now = date('Y-m-d H:i:s');
        if (isset($childSchema['fields']['updated'])) {
            $payload['updated'] = $now;
        }
        if (isset($childSchema['fields']['updatedby'])) {
            $payload['updatedby'] = $this->currentUserId();
        }
        return $payload;
    }

    protected function deleteChildRows(array $childSchema, array $ids): void
    {
        if (empty($ids)) {
            return;
        }
        $ids = array_values(array_filter(array_map('intval', $ids), function ($value) {
            return $value > 0;
        }));
        if (empty($ids)) {
            return;
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        if (isset($childSchema['fields']['is_deleted'])) {
            $set = ['is_deleted = 1'];
            $values = [];
            if (isset($childSchema['fields']['status'])) {
                $set[] = 'status = 0';
            }
            if (isset($childSchema['fields']['updated'])) {
                $set[] = 'updated = ?';
                $values[] = date('Y-m-d H:i:s');
            }
            if (isset($childSchema['fields']['updatedby'])) {
                $set[] = 'updatedby = ?';
                $values[] = $this->currentUserId();
            }
            $values = array_merge($values, $ids);
            $sql = 'UPDATE ' . $childSchema['table'] . ' SET ' . implode(', ', $set) . ' WHERE id IN (' . $placeholders . ')';
        } else {
            $sql = 'DELETE FROM ' . $childSchema['table'] . ' WHERE id IN (' . $placeholders . ')';
            $values = $ids;
        }
        $stmt = $this->model->db->prepare($sql);
        $stmt->execute($values);
    }

    protected function buildInsertPayload(array $data) {
        $payload = [];
        $skip = ['id', 'created', 'updated', 'createdby', 'updatedby', 'is_deleted'];
        foreach ($this->schema['fields'] as $field => $props) {
            if (in_array($field, $skip, true)) {
                continue;
            }
            if (array_key_exists($field, $data)) {
                $payload[$field] = $this->normalizePostedValue($field, $data[$field]);
            }
        }
        if ($this->schemaHasField('org_id') && (!array_key_exists('org_id', $payload) || $payload['org_id'] === '' || $payload['org_id'] === null)) {
            $preferredOrg = $data['org_id'] ?? $this->activeOrganisationId();
            if ($preferredOrg !== null && $preferredOrg !== '') {
                $payload['org_id'] = (int) $preferredOrg;
            }
        }
        if ($this->schemaHasField('status') && !array_key_exists('status', $payload)) {
            $payload['status'] = $data['status'] ?? ($this->schema['fields']['status']['default'] ?? 1);
        }
        if ($this->schemaHasField('is_deleted')) {
            $payload['is_deleted'] = 0;
        }
        $now = date('Y-m-d H:i:s');
        if ($this->schemaHasField('created')) {
            $payload['created'] = $now;
        }
        if ($this->schemaHasField('updated')) {
            $payload['updated'] = $now;
        }
        $userId = $this->currentUserId();
        if ($this->schemaHasField('createdby')) {
            $payload['createdby'] = $userId;
        }
        if ($this->schemaHasField('updatedby')) {
            $payload['updatedby'] = $userId;
        }
        return $payload;
    }

    protected function buildUpdatePayload(array $data) {
        $payload = [];
        $skip = ['id', 'created', 'createdby', 'is_deleted'];
        foreach ($this->schema['fields'] as $field => $props) {
            if (in_array($field, $skip, true)) {
                continue;
            }
            if (array_key_exists($field, $data)) {
                $payload[$field] = $this->normalizePostedValue($field, $data[$field]);
            }
        }
        $now = date('Y-m-d H:i:s');
        if ($this->schemaHasField('updated')) {
            $payload['updated'] = $now;
        }
        if ($this->schemaHasField('updatedby')) {
            $payload['updatedby'] = $this->currentUserId();
        }
        return $payload;
    }

    protected function activeOrganisationId(): ?int
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (!empty($_SESSION['active_org']['id'])) {
            return (int) $_SESSION['active_org']['id'];
        }
        if (!empty($_SESSION['active_org_id'])) {
            return (int) $_SESSION['active_org_id'];
        }
        return null;
    }

    protected function isQuickCreateRequest(): bool
    {
        if (isset($_GET['quickCreate']) && $_GET['quickCreate'] === '1') {
            return true;
        }
        if (isset($_POST['quick_create']) && $_POST['quick_create'] === '1') {
            return true;
        }
        return false;
    }

    protected function respondQuickCreateSuccess(int $rowId): void
    {
        $field = $_GET['quickField'] ?? $_POST['quick_field'] ?? '';
        $label = $this->resolveQuickCreateLabel($rowId);
        $payload = [
            'type' => 'quick-create-success',
            'field' => $field,
            'value' => $rowId,
            'label' => $label,
        ];
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($this->expectsJsonResponse()) {
            header('Content-Type: application/json; charset=UTF-8');
            echo $json;
            exit;
        }

        header('Content-Type: text/html; charset=UTF-8');
        echo '<!doctype html><html><head><meta charset="utf-8"><title>Saved</title>'
            . '<style>body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;background:#f8f9fa;margin:0;padding:24px;}'
            . '.quick-create-feedback{background:#fff;border-radius:12px;padding:24px;box-shadow:0 20px 45px rgba(15,23,42,0.08);text-align:center;}'
            . '.quick-create-feedback h1{font-size:1.25rem;margin-bottom:0.5rem;}'
            . '.quick-create-feedback p{margin:0;color:#5f6b7c;}</style>'
            . '</head><body>'
            . '<div class="quick-create-feedback">'
            . '<h1>Record saved</h1>'
            . '<p>You can close this window.</p>'
            . '</div>'
            . '<script>if(window.parent){window.parent.postMessage(' . $json . ',"*");}</script>'
            . '</body></html>';
        exit;
    }

    protected function resolveQuickCreateLabel(int $rowId): string
    {
        $record = $this->fetchRecordById($rowId);
        if (!$record) {
            return (string) $rowId;
        }
        $labelColumn = $this->resolveRelationLabelColumn($this->table);
        $label = $record[$labelColumn] ?? '';
        if ($label === '') {
            foreach ($record as $value) {
                if (is_scalar($value) && $value !== '' && $value !== null) {
                    $label = (string) $value;
                    break;
                }
            }
        }
        return (string) ($label ?: $rowId);
    }

    protected function buildCrudModal() {
        $modal = '<div class="modal fade" id="crudFormModal" tabindex="-1" aria-hidden="true">'
            . '<div class="modal-dialog modal-lg modal-dialog-centered">'
            . '<div class="modal-content">'
            . '<div class="modal-header">'
            . '<h5 class="modal-title">' . htmlspecialchars($this->schema['caption'] ?? 'Form') . '</h5>'
            . '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>'
            . '</div>'
            . '<div class="modal-body" id="crudFormModalBody"></div>'
            . '</div>'
            . '</div>'
            . '</div>';

        $modal .= '<script>(function(){'
            . 'var modalEl=document.getElementById("crudFormModal");'
            . 'if(!modalEl){return;}'
            . 'var modalBody=document.getElementById("crudFormModalBody");'
            . 'var currentModal=null;'
            . 'function getModal(){if(currentModal){return currentModal;}if(typeof bootstrap!=="undefined"){currentModal=new bootstrap.Modal(modalEl);return currentModal;}return null;}'
            . 'function attachHandlers(scope){(scope||document).querySelectorAll("[data-crud-modal=\"true\"]").forEach(function(link){if(link.dataset.crudBound){return;}link.dataset.crudBound="1";link.addEventListener("click",function(ev){ev.preventDefault();var target=ev.currentTarget;var url=new URL(target.href,window.location.href);url.searchParams.set("modal","1");fetch(url).then(function(resp){return resp.text();}).then(function(html){modalBody.innerHTML=html;var modalInstance=getModal();if(modalInstance){modalInstance.show();attachHandlers(modalBody);}else{window.location=target.href;}}).catch(function(){window.location=target.href;});});});}'
            . 'attachHandlers();'
            . 'modalEl.addEventListener("hidden.bs.modal",function(){modalBody.innerHTML="";});'
            . '})();</script>';

        return $modal;
    }

    protected function prepareTaxIntegrationRequest(array $data): array
    {
        $this->taxIntegrationActive = false;
        $this->pendingTaxLines = [];
        if (!class_exists('TaxEngine')) {
            return $data;
        }
        $prepared = TaxEngine::prepareRequest($this->schema, $data);
        if (!$prepared) {
            return $data;
        }
        $this->taxIntegrationActive = true;
        $this->pendingTaxLines = $prepared['lines'] ?? [];
        return $prepared['data'];
    }

    protected function normalizePostedValue(string $field, $value)
    {
        if (!is_array($value)) {
            return $value;
        }
        $value = array_values(array_filter(array_map('trim', $value), 'strlen'));
        return implode(',', $value);
    }

    /**
     * Title: Merge uploaded files
     * Description: Persists incoming file uploads, reuses existing file paths when absent, and returns merged data.
     */
    protected function mergeUploadedFiles(array $data, ?int $recordId = null): array
    {
        $fields = $this->fileUploadFields();
        if (empty($fields)) {
            return $data;
        }

        $existingRecord = null;
        foreach ($fields as $field) {
            $file = $_FILES[$field] ?? null;
            if (is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && !empty($file['tmp_name']) && is_uploaded_file($file['tmp_name'])) {
                $stored = $this->persistUploadedFile($field, $file);
                if ($stored !== null) {
                    $data[$field] = $stored;
                }
                continue;
            }

            if ($recordId !== null && !array_key_exists($field, $data)) {
                if ($existingRecord === null) {
                    $existingRecord = $this->fetchRecordById($recordId);
                }
                if ($existingRecord && array_key_exists($field, $existingRecord)) {
                    $data[$field] = $existingRecord[$field];
                }
            }
        }

        return $data;
    }

    /**
     * Title: Detect file fields
     * Description: Scans schema for fields marked as file input/type and returns their names.
     */
    protected function fileUploadFields(): array
    {
        $fields = [];
        foreach ($this->schema['fields'] ?? [] as $name => $props) {
            $input = strtolower($props['input'] ?? '');
            $type = strtolower($props['type'] ?? '');
            if ($input === 'file' || $type === 'file') {
                $fields[] = $name;
            }
        }
        return $fields;
    }

    /**
     * Title: Save uploaded file
     * Description: Stores an uploaded file under public/uploads/YYYY/MM with a random filename and returns its path.
     */
    protected function persistUploadedFile(string $field, array $file): ?string
    {
        $root = dirname(__DIR__, 2);
        $baseDir = $root . '/public/uploads';
        $subDir = date('Y/m');
        $targetDir = $baseDir . '/' . $subDir;
        if (!is_dir($targetDir) && !mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
            return null;
        }

        $originalName = $file['name'] ?? '';
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $safeExtension = $extension !== '' ? '.' . preg_replace('/[^a-z0-9]/i', '', $extension) : '';
        try {
            $random = bin2hex(random_bytes(8));
        } catch (\Throwable $e) {
            if (function_exists('openssl_random_pseudo_bytes')) {
                $fallback = openssl_random_pseudo_bytes(8);
                $random = $fallback !== false ? bin2hex($fallback) : str_replace('.', '', uniqid('', true));
            } else {
                $random = str_replace('.', '', uniqid('', true));
            }
        }
        $fileName = $field . '_' . date('Ymd_His') . '_' . $random . $safeExtension;
        $destination = $targetDir . '/' . $fileName;
        if (!move_uploaded_file($file['tmp_name'], $destination)) {
            return null;
        }

        return 'uploads/' . $subDir . '/' . $fileName;
    }

    protected function loadSchemaByModel(string $model): ?array
    {
        static $cache = [];
        $key = strtolower($model);
        if ($key === '') {
            return null;
        }
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }
        $base = __DIR__ . '/models/';
        $path = $base . $key . '.schema.json';
        if (!file_exists($path)) {
            $matches = glob($base . '*_' . $key . '.schema.json');
            if (!empty($matches)) {
                $path = $matches[0];
            }
        }
        if (!file_exists($path)) {
            return $cache[$key] = null;
        }
        $contents = file_get_contents($path);
        $decoded = json_decode($contents, true);
        return $cache[$key] = (is_array($decoded) ? $decoded : null);
    }

    protected function resolveRelationLabelColumnsList(string $table, string $optionText = ''): array
    {
        $custom = $this->filterRequestedRelationColumns($table, $optionText);
        if (!empty($custom)) {
            return $custom;
        }
        return [$this->resolveRelationLabelColumn($table)];
    }

    protected function filterRequestedRelationColumns(string $table, string $optionText): array
    {
        $optionText = trim($optionText);
        if ($optionText === '') {
            return [];
        }
        $requested = array_filter(array_map('trim', explode(',', $optionText)), 'strlen');
        if (empty($requested)) {
            return [];
        }
        $valid = [];
        foreach ($requested as $column) {
            if (!preg_match('/^[a-zA-Z0-9_]+$/', $column)) {
                continue;
            }
            if (!$this->relationHasColumn($table, $column)) {
                continue;
            }
            $valid[] = $column;
        }
        return $valid;
    }

    protected function resolveRelationLabelColumn($table) {
        static $cache = [];
        if (isset($cache[$table])) {
            return $cache[$table];
        }
        if (!$this->relationTableExists($table)) {
            return $cache[$table] = 'id';
        }
        $pdo = Database::getInstance()->getConnection();
        $stmt = $pdo->query('SHOW COLUMNS FROM `' . $table . '`');
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $preferredExact = ['name', 'title', 'caption'];
        foreach ($preferredExact as $target) {
            foreach ($columns as $column) {
                if (strtolower($column['Field']) === $target) {
                    return $cache[$table] = $column['Field'];
                }
            }
        }
        foreach ($columns as $column) {
            if ($column['Field'] === 'id') continue;
            if (strpos(strtolower($column['Field']), 'name') !== false) {
                return $cache[$table] = $column['Field'];
            }
        }
        foreach ($columns as $column) {
            if ($column['Field'] !== 'id') {
                return $cache[$table] = $column['Field'];
            }
        }
        return $cache[$table] = 'id';
    }
}
