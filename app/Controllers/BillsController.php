<?php

require_once __DIR__ . '/../Core/AutoCrudController.php';
require_once __DIR__ . '/../Core/Database.php';

class BillsController extends AutoCrudController
{
    protected PDO $db;
    protected ?array $paymentSchema = null;
    protected string $billTable;

    public function __construct(string $modelName = 'Bills', ?string $billTable = null)
    {
        parent::__construct($modelName);
        $this->db = Database::getInstance()->getConnection();
        $this->billTable = $billTable ?: $this->table;
    }

    protected function billTableSql(): string
    {
        return '`' . str_replace('`', '', $this->billTable) . '`';
    }

    public function aggregateReimbursements(): void
    {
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

        $idsRaw = $_POST['record_ids'] ?? '';
        $candidates = is_array($idsRaw) ? $idsRaw : preg_split('/[\s,]+/', (string) $idsRaw);
        $recordIds = [];
        foreach ($candidates as $candidate) {
            $id = (int) $candidate;
            if ($id > 0) {
                $recordIds[$id] = $id;
            }
        }
        if (empty($recordIds)) {
            $this->redirectAfterReimbursement('error', 'Select at least one reimbursement bill.');
        }

        $referenceNo = trim($_POST['reference_no'] ?? '');
        $issueDate = trim($_POST['issue_date'] ?? '');
        $dueDate = trim($_POST['due_date'] ?? '');
        $notes = trim($_POST['notes'] ?? '');
        if ($referenceNo === '' || $issueDate === '') {
            $this->redirectAfterReimbursement('error', 'Reference number and issue date are required.');
        }
        if ($dueDate === '') {
            $dueDate = $issueDate;
        }

        $ids = array_values($recordIds);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $requiresCompany = $this->relationHasColumn($this->billTable, 'company_id');
        $columns = [
            'id',
            'org_id',
            'base_amount',
            'tax_total',
            'net_payable',
            'is_reimbursement',
            'reimbursement_note_id'
        ];
        if ($requiresCompany) {
            $columns[] = 'company_id';
        }
        $sql = 'SELECT ' . implode(',', $columns) . ' FROM ' . $this->billTableSql() . ' WHERE id IN (' . $placeholders . ')';
        if ($this->schemaHasField('is_deleted')) {
            $sql .= ' AND (is_deleted = 0 OR is_deleted IS NULL)';
        }
        $stmt = $this->db->prepare($sql);
        $stmt->execute($ids);
        $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($records) !== count($ids)) {
            $this->redirectAfterReimbursement('error', 'Unable to load all selected bills.');
        }

        $orgId = null;
        $companyId = null;
        $baseTotal = 0.0;
        $taxTotal = 0.0;
        $netTotal = 0.0;
        foreach ($records as $record) {
            if ((int) ($record['is_reimbursement'] ?? 0) !== 1) {
                $this->redirectAfterReimbursement('error', 'Only reimbursement bills can be aggregated.');
            }
            if (!empty($record['reimbursement_note_id'])) {
                $this->redirectAfterReimbursement('error', 'One or more bills are already linked to a debit note.');
            }
            $billCompanyId = (int) ($record['company_id'] ?? 0);
            $billOrgId = (int) ($record['org_id'] ?? 0);
            if ($billOrgId <= 0) {
                $this->redirectAfterReimbursement('error', 'Selected bills are missing firm information.');
            }
            if ($requiresCompany) {
                if ($billCompanyId <= 0) {
                    $this->redirectAfterReimbursement('error', 'Selected bills are missing company information.');
                }
                if ($companyId === null) {
                    $companyId = $billCompanyId;
                } elseif ($companyId !== $billCompanyId) {
                    $this->redirectAfterReimbursement('error', 'Select bills belonging to the same company.');
                }
            }
            if ($orgId === null) {
                $orgId = $billOrgId;
            } elseif ($orgId !== $billOrgId) {
                $this->redirectAfterReimbursement('error', 'Select bills under the same firm.');
            }
            $baseTotal += (float) ($record['base_amount'] ?? 0);
            $taxTotal += (float) ($record['tax_total'] ?? 0);
            $netTotal += (float) ($record['net_payable'] ?? 0);
        }

        if ($orgId === null || ($requiresCompany && $companyId === null)) {
            $this->redirectAfterReimbursement('error', 'Invalid selection.');
        }

        $userId = $this->currentUserId();
        $noteText = $notes !== '' ? $notes . "\n\n" : '';
        $noteText .= 'Bills: #' . implode(', #', $ids);
        $insertSql = 'INSERT INTO debit_notes (org_id, company_id, reference_no, issue_date, due_date, base_amount, tax_total, net_receivable, status, notes, createdby, updatedby) '
            . 'VALUES (:org_id, :company_id, :reference_no, :issue_date, :due_date, :base_amount, :tax_total, :net_receivable, :status, :notes, :createdby, :updatedby)';
        $updateSql = 'UPDATE ' . $this->billTableSql() . ' SET reimbursement_note_id = :note_id WHERE id = :id';
        $debitNoteId = null;

        try {
            $this->db->beginTransaction();
            $insert = $this->db->prepare($insertSql);
            $insert->execute([
                'org_id' => $orgId,
                'company_id' => $companyId > 0 ? $companyId : null,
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

            $update = $this->db->prepare($updateSql);
            foreach ($ids as $billId) {
                $update->execute([
                    'note_id' => $debitNoteId,
                    'id' => $billId,
                ]);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $message = $e instanceof RuntimeException ? $e->getMessage() : 'Unable to generate debit note.';
            $this->redirectAfterReimbursement('error', $message);
        }

        $this->syncReimbursementDebitNoteVoucher((int) $debitNoteId, $userId);
        $this->redirectAfterReimbursement('success', 'Debit note #' . $referenceNo . ' created.', count($ids));
    }

    protected function syncReimbursementDebitNoteVoucher(int $debitNoteId, ?int $userId): void
    {
        if ($debitNoteId <= 0) {
            return;
        }
        $schema = $this->loadSchemaByModel('debit_notes');
        if (empty($schema) || empty($schema['accounts_integration_voucher'])) {
            return;
        }
        $stmt = $this->db->prepare('SELECT * FROM debit_notes WHERE id = ? LIMIT 1');
        $stmt->execute([$debitNoteId]);
        $record = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$record) {
            return;
        }
        AccountVoucherIntegration::sync($schema, $record, $this->db, $userId);
    }

    protected function buildBulkPaymentModal(string $modelParam): string
    {
        $actionUrl = '?model=' . rawurlencode($modelParam) . '&action=bulkPayment';
        $requiresCompany = $this->schemaHasField('company_id');
        $paymentModes = $this->fetchActivePairs('payment_mode_master', 'mode_name');
        $paymentTypes = $this->getPaymentTypeOptions();
        $paymentDirections = $this->getPaymentFieldOptions('payment_direction', [
            'outgoing' => 'Outgoing (Paid)',
            'incoming' => 'Incoming (Received)'
        ]);
        $defaultDirection = $this->getPaymentFieldDefault('payment_direction', $paymentDirections, 'outgoing');
        $settlementOptions = $this->getPaymentFieldOptions('settlement_for', [
            'vendor_bill' => 'Vendor Bill',
            'purchase' => 'Purchase',
            'intercompany_debit_note' => 'Inter-Company Debit Note',
            'advance' => 'Advance'
        ]);
        $defaultSettlement = $this->getPaymentFieldDefault('settlement_for', $settlementOptions, 'vendor_bill');
        $counterpartyTypes = $this->getPaymentFieldOptions('counterparty_type', [
            'vendor' => 'Vendor',
            'intercompany' => 'Inter-Company'
        ]);
        $defaultCounterparty = $this->getPaymentFieldDefault('counterparty_type', $counterpartyTypes, 'vendor');
        $debitNotes = $this->fetchActivePairs('debit_notes', 'reference_no');
        $today = date('Y-m-d');

        ob_start();
        ?>
        <div class="modal fade" id="bulkPaymentModal" data-bulk-require-company="<?= $requiresCompany ? '1' : '0' ?>" tabindex="-1" aria-labelledby="bulkPaymentModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                <div class="modal-content">
                    <form method="post" action="<?= htmlspecialchars($actionUrl, ENT_QUOTES) ?>" id="bulkPaymentForm">
                        <div class="modal-header">
                            <div>
                                <h5 class="modal-title" id="bulkPaymentModalLabel">Record Payments</h5>
                                <p class="mb-0 text-muted small">Apply payment details to every selected bill in a single action.</p>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <input type="hidden" name="model" value="<?= htmlspecialchars($modelParam, ENT_QUOTES) ?>">
                            <input type="hidden" name="redirect_action" value="dynamic">
                            <input type="hidden" name="record_ids" id="bulkPaymentRecordIds" value="">
                            <input type="hidden" name="org_id" id="bulkPaymentOrgId" value="">
                            <input type="hidden" name="company_id" id="bulkPaymentCompanyId" value="">

                            <div class="alert alert-info d-flex flex-column flex-md-row gap-2 justify-content-between align-items-start align-items-md-center">
                                <div><strong data-bulk-modal-count>0</strong> bills selected</div>
                                <div>Company: <strong data-bulk-modal-company>—</strong></div>
                                <div>Total <strong data-bulk-modal-amount>0.00</strong></div>
                            </div>
                            <div class="mb-3">
                                <p class="text-muted mb-1">Sample bills</p>
                                <ul class="list-group small" data-bulk-modal-list></ul>
                            </div>
                            <div class="alert alert-warning d-none" data-bulk-warning></div>

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">Payment Date<span class="text-danger">*</span></label>
                                    <input type="date" name="payment_date" class="form-control" value="<?= htmlspecialchars($today, ENT_QUOTES) ?>" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Payment Mode<span class="text-danger">*</span></label>
                                    <select name="payment_mode" class="form-select" required>
                                        <option value="">Select mode</option>
                                        <?php foreach ($paymentModes as $id => $label): ?>
                                            <option value="<?= htmlspecialchars((string) $id, ENT_QUOTES) ?>"><?= htmlspecialchars($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Payment Type</label>
                                    <select name="payment_type" class="form-select">
                                        <?php foreach ($paymentTypes as $value => $label): ?>
                                            <option value="<?= htmlspecialchars($value, ENT_QUOTES) ?>"><?= htmlspecialchars($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Payment Reference</label>
                                    <input type="text" name="payment_ref_no" class="form-control" placeholder="Transaction / reference number">
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Remark</label>
                                    <textarea name="remark" class="form-control" rows="2" placeholder="Optional note for these payments"></textarea>
                                </div>
                            </div>

                            <hr class="my-4">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label">Payment Direction<span class="text-danger">*</span></label>
                                    <select name="payment_direction" class="form-select" required>
                                        <?php foreach ($paymentDirections as $value => $label): ?>
                                            <option value="<?= htmlspecialchars($value, ENT_QUOTES) ?>" <?= $value === $defaultDirection ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Settlement For<span class="text-danger">*</span></label>
                                    <select name="settlement_for" class="form-select" data-settlement-select required>
                                        <?php foreach ($settlementOptions as $value => $label): ?>
                                            <option value="<?= htmlspecialchars($value, ENT_QUOTES) ?>" <?= $value === $defaultSettlement ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Counterparty Type<span class="text-danger">*</span></label>
                                    <select name="counterparty_type" class="form-select" data-counterparty-select required>
                                        <?php foreach ($counterpartyTypes as $value => $label): ?>
                                            <option value="<?= htmlspecialchars($value, ENT_QUOTES) ?>" <?= $value === $defaultCounterparty ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div class="form-text">Choose "Inter-Company" when settling debit notes or reimbursements.</div>
                                </div>
                                <div class="col-md-6 d-none" data-intercompany-field>
                                    <label class="form-label">Inter-Company Amount</label>
                                    <div class="input-group">
                                        <span class="input-group-text">&#8377;</span>
                                        <input type="number" name="intercompany_amount" class="form-control" min="0" step="0.01" placeholder="Defaults to amount per bill">
                                    </div>
                                </div>
                                <div class="col-md-6 d-none" data-debit-note-field>
                                    <label class="form-label">Reimbursement<span class="text-danger">*</span></label>
                                    <select name="debit_note_id" class="form-select" data-debit-note-input>
                                        <option value="">Select reimbursement</option>
                                        <?php foreach ($debitNotes as $id => $label): ?>
                                            <option value="<?= htmlspecialchars((string) $id, ENT_QUOTES) ?>"><?= htmlspecialchars($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div class="form-text">Required when settling inter-company reimbursements.</div>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-link" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-warning" data-bulk-submit>Record Payments</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    protected function buildBulkPaymentScript(): string
    {
        return <<<'HTML'
<script>
(function(){
    var list=document.getElementById('dynamicCrudList');
    var modal=document.getElementById('bulkPaymentModal');
    var trigger=document.getElementById('bulkPaymentTrigger');
    if(!list||!modal||!trigger){return;}
    var idsInput=document.getElementById('bulkPaymentRecordIds');
    var orgInput=document.getElementById('bulkPaymentOrgId');
    var companyInput=document.getElementById('bulkPaymentCompanyId');
    var countTarget=modal.querySelector('[data-bulk-modal-count]');
    var amountTarget=modal.querySelector('[data-bulk-modal-amount]');
    var companyTarget=modal.querySelector('[data-bulk-modal-company]');
    var warning=modal.querySelector('[data-bulk-warning]');
    var submitBtn=modal.querySelector('[data-bulk-submit]');
    var listTarget=modal.querySelector('[data-bulk-modal-list]');
    var counterpartySelect=modal.querySelector('[data-counterparty-select]');
    var settlementSelect=modal.querySelector('[data-settlement-select]');
    var intercompanyFields=modal.querySelectorAll('[data-intercompany-field]');
    var debitNoteFields=modal.querySelectorAll('[data-debit-note-field]');
    var requireCompany=modal.getAttribute('data-bulk-require-company')==='1';

    function formatAmount(value){
        return (Math.round(value*100)/100).toFixed(2);
    }

    function syncAdvancedFields(){
        var isIntercompany=counterpartySelect&&counterpartySelect.value==='intercompany';
        intercompanyFields.forEach(function(field){
            field.classList.toggle('d-none', !isIntercompany);
            field.querySelectorAll('[data-intercompany-required]').forEach(function(input){
                input.required=isIntercompany;
            });
        });
        var needsDebit=settlementSelect&&settlementSelect.value==='intercompany_debit_note';
        debitNoteFields.forEach(function(field){
            field.classList.toggle('d-none', !needsDebit);
            field.querySelectorAll('[data-debit-note-input]').forEach(function(input){
                input.required=needsDebit;
            });
        });
    }

    function collectSelection(){
        var data={ids:[],total:0,orgId:null,companyId:null,companyName:'',error:''};
        var checkboxes=list.querySelectorAll('input[data-crud-check]');
        checkboxes.forEach(function(cb){
            if(!cb.checked){return;}
            var id=cb.value;
            if(!id){return;}
            data.ids.push(id);
            var amountAttr=cb.getAttribute('data-payment-amount')||cb.getAttribute('data-bill-amount');
            var amount=parseFloat(amountAttr||'0');
            if(!isNaN(amount)){
                data.total+=amount;
            }
            var orgAttr=cb.getAttribute('data-org-id')||'';
            var compAttr=cb.getAttribute('data-company-id')||'';
            var nameAttr=cb.getAttribute('data-company-name')||'';
            if(orgAttr===''){
                if(!data.error){data.error='Selected bills are missing firm information.';}
            }else if(data.orgId===null){
                data.orgId=orgAttr;
            }else if(data.orgId!==orgAttr && !data.error){
                data.error='Select bills from the same firm.';
            }
            if(requireCompany){
                if(compAttr===''){
                    if(!data.error){data.error='Selected bills are missing company information.';}
                }else if(data.companyId===null){
                    data.companyId=compAttr;
                }else if(data.companyId!==compAttr && !data.error){
                    data.error='Select bills for a single company.';
                }
            }else if(data.companyId===null&&compAttr!==''){
                data.companyId=compAttr;
            }
            if(!data.companyName){
                if(nameAttr!==''){
                    data.companyName=nameAttr;
                }else if(compAttr!==''){
                    data.companyName='Company #'+compAttr;
                }else if(!requireCompany){
                    data.companyName='N/A';
                }
            }
        });
        trigger.disabled=data.ids.length===0||data.error!=='';
        return data;
    }

    var current=collectSelection();

    list.addEventListener('change', function(event){
        if(event.target && event.target.matches('input[data-crud-check]')){
            current=collectSelection();
        }
    });

    if(counterpartySelect){
        counterpartySelect.addEventListener('change', syncAdvancedFields);
    }
    if(settlementSelect){
        settlementSelect.addEventListener('change', syncAdvancedFields);
    }
    syncAdvancedFields();

    modal.addEventListener('show.bs.modal', function(){
        current=collectSelection();
        if(idsInput){
            idsInput.value=current.ids.join(',');
        }
        if(orgInput){
            orgInput.value=current.orgId||'';
        }
        if(companyInput){
            companyInput.value=current.companyId||'';
        }
        if(countTarget){
            countTarget.textContent=current.ids.length;
        }
        if(amountTarget){
            amountTarget.textContent=formatAmount(current.total);
        }
        if(companyTarget){
            companyTarget.textContent=current.companyName||'—';
        }
        if(warning){
            if(current.error){
                warning.textContent=current.error;
                warning.classList.remove('d-none');
            }else{
                warning.textContent='';
                warning.classList.add('d-none');
            }
        }
        if(submitBtn){
            submitBtn.disabled=current.error!==''||current.ids.length===0;
        }
        if(listTarget){
            listTarget.innerHTML='';
            if(current.ids.length===0){
                var empty=document.createElement('li');
                empty.className='list-group-item text-muted py-1';
                empty.textContent='Select at least one bill to view the list here.';
                listTarget.appendChild(empty);
            }else{
                current.ids.slice(0,5).forEach(function(id){
                    var item=document.createElement('li');
                    item.className='list-group-item py-1';
                    item.textContent='Bill #' + id;
                    listTarget.appendChild(item);
                });
                if(current.ids.length>5){
                    var more=document.createElement('li');
                    more.className='list-group-item py-1 text-muted';
                    more.textContent='+' + (current.ids.length-5) + ' more';
                    listTarget.appendChild(more);
                }
            }
        }
        syncAdvancedFields();
    });
})();
</script>
HTML;
    }

    protected function buildReimbursementAggregationModal(string $modelParam): string
    {
        $actionUrl = '?model=' . rawurlencode($modelParam) . '&action=aggregateReimbursements';
        $today = date('Y-m-d');
        $dueDefault = date('Y-m-d', strtotime('+7 days'));
        $reference = 'RB-' . date('ymd-His');
        $requiresCompany = $this->relationHasColumn($this->billTable, 'company_id');

        ob_start();
        ?>
        <div class="modal fade" id="reimbursementAggregateModal" data-reimb-require-company="<?= $requiresCompany ? '1' : '0' ?>" tabindex="-1" aria-labelledby="reimbursementAggregateLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                <div class="modal-content">
                    <form method="post" action="<?= htmlspecialchars($actionUrl, ENT_QUOTES) ?>" id="reimbursementAggregateForm">
                        <div class="modal-header">
                            <div>
                                <h5 class="modal-title" id="reimbursementAggregateLabel">Generate Reimbursement</h5>
                                <p class="mb-0 text-muted small">Aggregate reimbursement bills into a single company reimbursement.</p>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <input type="hidden" name="model" value="<?= htmlspecialchars($modelParam, ENT_QUOTES) ?>">
                            <input type="hidden" name="redirect_action" value="dynamic">
                            <input type="hidden" name="record_ids" id="reimbursementRecordIds" value="">

                            <div class="alert alert-info d-flex flex-column flex-md-row gap-2 justify-content-between align-items-start align-items-md-center">
                                <div><strong data-reimb-count>0</strong> bills selected</div>
                                <div>Company: <strong data-reimb-company>—</strong></div>
                                <div>Total <strong data-reimb-amount>0.00</strong></div>
                            </div>

                            <div class="mb-3">
                                <p class="text-muted mb-1">Included bills</p>
                                <ul class="list-group small" data-reimb-list></ul>
                            </div>

                            <div class="alert alert-warning d-none" data-reimb-warning></div>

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
                                <div class="col-12">
                                    <label class="form-label">Notes</label>
                                    <textarea name="notes" class="form-control" rows="3" placeholder="Optional note for the reimbursement"></textarea>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-link" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary" data-reimb-submit disabled>Create Reimbursement</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    protected function buildReimbursementAggregationScript(): string
    {
        return <<<'HTML'
<script>
(function(){
    var list=document.getElementById('dynamicCrudList');
    var modal=document.getElementById('reimbursementAggregateModal');
    var trigger=document.getElementById('reimbursementAggregateTrigger');
    if(!list||!modal||!trigger){return;}
    var idsInput=document.getElementById('reimbursementRecordIds');
    var countTarget=modal.querySelector('[data-reimb-count]');
    var amountTarget=modal.querySelector('[data-reimb-amount]');
    var companyTarget=modal.querySelector('[data-reimb-company]');
    var warning=modal.querySelector('[data-reimb-warning]');
    var listTarget=modal.querySelector('[data-reimb-list]');
    var submitBtn=modal.querySelector('[data-reimb-submit]');
    var requireCompany=modal.getAttribute('data-reimb-require-company')==='1';

    function formatAmount(value){
        var num=Number(value);
        return (isFinite(num)?num:0).toFixed(2);
    }

    function collectSelection(){
        var data={ids:[],total:0,companyId:null,companyName:'',orgId:null,error:'',samples:[]};
        list.querySelectorAll('input[data-crud-check]').forEach(function(cb){
            if(!cb.checked){return;}
            var id=cb.value;
            if(!id){return;}
            data.ids.push(id);
            var amount=parseFloat(cb.getAttribute('data-bill-amount')||cb.getAttribute('data-payment-amount')||'0');
            if(!isNaN(amount)){data.total+=amount;}
            var isReimb=cb.getAttribute('data-is-reimbursement')==='1';
            var noteId=cb.getAttribute('data-reimbursement-note')||'';
            var companyId=cb.getAttribute('data-company-id')||'';
            var companyName=cb.getAttribute('data-company-name')||'';
            var orgId=cb.getAttribute('data-org-id')||'';
            if(!isReimb){data.error='Only reimbursement bills can be aggregated.';}
            if(noteId&&noteId!=='0'){data.error='Some bills are already linked to a debit note.';}
            if(requireCompany){
                if(!companyId){data.error='Selected bills are missing company information.';}
                if(data.companyId&&companyId&&data.companyId!==companyId){data.error='Select bills for a single company.';}
            }
            if(data.orgId&&orgId&&data.orgId!==orgId){data.error='Select bills under the same firm.';}
            if(!data.companyId){data.companyId=companyId;}
            if(!data.companyName){
                if(companyName){
                    data.companyName=companyName;
                }else if(companyId){
                    data.companyName='Company #'+companyId;
                }else if(!requireCompany){
                    data.companyName='N/A';
                }
            }
            if(!data.orgId){data.orgId=orgId;}
            if(data.samples.length<5){data.samples.push(id);}
        });
        if(data.ids.length===0){data.error='';}
        return data;
    }

    function refreshTrigger(){
        var data=collectSelection();
        trigger.disabled=data.ids.length===0||!!data.error;
    }

    list.addEventListener('change', function(event){
        if(event.target&&event.target.matches('input[data-crud-check]')){
            refreshTrigger();
        }
    });
    refreshTrigger();

    modal.addEventListener('show.bs.modal', function(){
        var data=collectSelection();
        if(idsInput){idsInput.value=data.ids.join(',');}
        if(countTarget){countTarget.textContent=data.ids.length;}
        if(amountTarget){amountTarget.textContent=formatAmount(data.total);}
        if(companyTarget){companyTarget.textContent=data.companyName||'—';}
        if(listTarget){
            listTarget.innerHTML='';
            if(data.samples.length===0){
                var empty=document.createElement('li');
                empty.className='list-group-item text-muted py-1';
                empty.textContent='Select at least one bill to view the list here.';
                listTarget.appendChild(empty);
            }else{
                data.samples.forEach(function(id){
                    var item=document.createElement('li');
                    item.className='list-group-item py-1';
                    item.textContent='Bill #'+id;
                    listTarget.appendChild(item);
                });
                if(data.ids.length>data.samples.length){
                    var more=document.createElement('li');
                    more.className='list-group-item py-1 text-muted';
                    more.textContent='+'+(data.ids.length-data.samples.length)+' more';
                    listTarget.appendChild(more);
                }
            }
        }
        if(warning){
            if(data.error){
                warning.textContent=data.error;
                warning.classList.remove('d-none');
            }else{
                warning.textContent='';
                warning.classList.add('d-none');
            }
        }
        if(submitBtn){
            submitBtn.disabled=!!data.error||data.ids.length===0;
        }
    });
})();
</script>
HTML;
    }

    protected function redirectAfterReimbursement(string $status, string $message = '', int $count = 0): void
    {
        $modelParam = $_POST['model'] ?? ($_GET['model'] ?? $this->table);
        $actionParam = $_POST['redirect_action'] ?? ($_GET['redirect_action'] ?? 'dynamic');
        $query = '?model=' . rawurlencode($modelParam) . '&action=' . rawurlencode($actionParam);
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

    private function fetchActivePairs(string $table, ?string $labelColumn = null): array
    {
        $labelColumn = $labelColumn ?: $this->resolveRelationLabelColumn($table);
        $conditions = [];
        $params = [];
        if ($this->relationHasColumn($table, 'is_deleted')) {
            $conditions[] = '(is_deleted = 0 OR is_deleted IS NULL)';
        }
        if ($this->relationHasColumn($table, 'status')) {
            $conditions[] = '(status = 1 OR status IS NULL)';
        }
        if ($this->relationHasColumn($table, 'org_id')) {
            $orgId = $this->activeOrganisationId();
            if ($orgId !== null) {
                $conditions[] = '(org_id = :__pairsOrgId OR org_id IS NULL OR org_id = 0)';
                $params['__pairsOrgId'] = $orgId;
            }
        }
        $sql = 'SELECT id, `' . $labelColumn . '` AS label FROM `' . $table . '`';
        if (!empty($conditions)) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }
        $sql .= ' ORDER BY label';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $options = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $label = trim((string) ($row['label'] ?? ''));
            if ($label === '') {
                $label = 'Record #' . $id;
            }
            $options[$id] = $label;
        }
        return $options;
    }

    private function getPaymentTypeOptions(): array
    {
        return $this->getPaymentFieldOptions('payment_type', ['bill_payment' => 'Bill Payment']);
    }

    private function getPaymentFieldOptions(string $field, array $fallback = []): array
    {
        return $this->schemaOptionsForField($this->getPaymentSchema(), $field, $fallback);
    }

    private function getPaymentFieldDefault(string $field, array $options, ?string $fallback = null): ?string
    {
        return $this->schemaDefaultForField($this->getPaymentSchema(), $field, $options, $fallback);
    }

    private function getPaymentSchema(): array
    {
        if ($this->paymentSchema === null) {
            $this->paymentSchema = $this->loadSchemaByModel('payments') ?: [];
        }
        return $this->paymentSchema;
    }
}
