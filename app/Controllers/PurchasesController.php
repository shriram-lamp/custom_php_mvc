<?php

require_once __DIR__ . '/../Core/AutoCrudController.php';
require_once __DIR__ . '/../Core/Database.php';

class PurchasesController extends AutoCrudController
{
    private PDO $db;

    public function __construct()
    {
        parent::__construct('Purchases');
        $this->db = Database::getInstance()->getConnection();
    }

    protected function buildBulkPaymentModal(string $modelParam): string
    {
        $actionUrl = '?model=' . rawurlencode($modelParam) . '&action=bulkPayment';
        $firms = $this->fetchActivePairs('organisations');
        $companies = $firms;
        $vendors = $this->fetchActivePairs('vendors', 'company_name');
        $paymentModes = $this->fetchActivePairs('payment_mode_master', 'mode_name');
        $paymentTypes = $this->getPaymentTypeOptions();
        $today = date('Y-m-d');

        ob_start();
        ?>
        <div class="modal fade" id="bulkPaymentModal" tabindex="-1" aria-labelledby="bulkPaymentModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                <div class="modal-content">
                    <form method="post" action="<?= htmlspecialchars($actionUrl, ENT_QUOTES) ?>" id="bulkPaymentForm">
                        <div class="modal-header">
                            <div>
                                <h5 class="modal-title" id="bulkPaymentModalLabel">Record Payments</h5>
                                <p class="mb-0 text-muted small">Apply payment details to every selected purchase in a single action.</p>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <input type="hidden" name="model" value="<?= htmlspecialchars($modelParam, ENT_QUOTES) ?>">
                            <input type="hidden" name="redirect_action" value="dynamic">
                            <input type="hidden" name="record_ids" id="bulkPaymentRecordIds" value="">

                            <div class="alert alert-info d-flex justify-content-between align-items-center">
                                <div><strong data-bulk-modal-count>0</strong> purchases selected</div>
                                <div>Total <strong data-bulk-modal-amount>0.00</strong></div>
                            </div>
                            <div class="mb-3">
                                <p class="text-muted mb-1">Sample purchases</p>
                                <ul class="list-group small" data-bulk-modal-list></ul>
                            </div>

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">Firm<span class="text-danger">*</span></label>
                                    <select name="firm_id" class="form-select" required>
                                        <option value="">Select firm</option>
                                        <?php foreach ($firms as $id => $label): ?>
                                            <option value="<?= htmlspecialchars((string) $id, ENT_QUOTES) ?>"><?= htmlspecialchars($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Company<span class="text-danger">*</span></label>
                                    <select name="company_id" class="form-select" required>
                                        <option value="">Select company</option>
                                        <?php foreach ($companies as $id => $label): ?>
                                            <option value="<?= htmlspecialchars((string) $id, ENT_QUOTES) ?>"><?= htmlspecialchars($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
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
                                <div class="col-md-6">
                                    <label class="form-label">Override Vendor</label>
                                    <select name="vendor_override" class="form-select">
                                        <option value="">Use vendor from purchase</option>
                                        <?php foreach ($vendors as $id => $label): ?>
                                            <option value="<?= htmlspecialchars((string) $id, ENT_QUOTES) ?>"><?= htmlspecialchars($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Override Amount</label>
                                    <div class="input-group">
                                        <span class="input-group-text">&#8377;</span>
                                        <input type="number" name="amount_override" class="form-control" min="0" step="0.01" placeholder="Use purchase total">
                                    </div>
                                    <div class="form-text">Leave blank to use each purchase's total payable value.</div>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-link" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-warning">Record Payments</button>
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
    var countTarget=modal.querySelector('[data-bulk-modal-count]');
    var amountTarget=modal.querySelector('[data-bulk-modal-amount]');
    var listTarget=modal.querySelector('[data-bulk-modal-list]');

    function formatAmount(value){
        return (Math.round(value*100)/100).toFixed(2);
    }

    function collectSelection(){
        var ids=[];
        var total=0;
        var checkboxes=list.querySelectorAll('input[data-crud-check]');
        checkboxes.forEach(function(cb){
            if(cb.checked){
                ids.push(cb.value);
                var amountAttr=cb.getAttribute('data-payment-amount');
                var amount=parseFloat(amountAttr||'0');
                if(!isNaN(amount)){
                    total+=amount;
                }
            }
        });
        trigger.disabled=ids.length===0;
        return {ids:ids,total:total};
    }

    var current=collectSelection();

    list.addEventListener('change', function(event){
        if(event.target && event.target.matches('input[data-crud-check]')){
            current=collectSelection();
        }
    });

    modal.addEventListener('show.bs.modal', function(){
        current=collectSelection();
        if(idsInput){
            idsInput.value=current.ids.join(',');
        }
        if(countTarget){
            countTarget.textContent=current.ids.length;
        }
        if(amountTarget){
            amountTarget.textContent=formatAmount(current.total);
        }
        if(listTarget){
            listTarget.innerHTML='';
            if(current.ids.length===0){
                var empty=document.createElement('li');
                empty.className='list-group-item text-muted py-1';
                empty.textContent='Select at least one purchase to view the list here.';
                listTarget.appendChild(empty);
            }else{
                current.ids.slice(0,5).forEach(function(id){
                    var item=document.createElement('li');
                    item.className='list-group-item py-1';
                    item.textContent='Purchase #' + id;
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
    });
})();
</script>
HTML;
    }

    private function fetchActivePairs(string $table, ?string $labelColumn = null): array
    {
        $labelColumn = $labelColumn ?: $this->resolveRelationLabelColumn($table);
        $conditions = [];
        if ($this->relationHasColumn($table, 'is_deleted')) {
            $conditions[] = '(is_deleted = 0 OR is_deleted IS NULL)';
        }
        if ($this->relationHasColumn($table, 'status')) {
            $conditions[] = '(status = 1 OR status IS NULL)';
        }
        $sql = 'SELECT id, `' . $labelColumn . '` AS label FROM `' . $table . '`';
        if (!empty($conditions)) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }
        $sql .= ' ORDER BY label';
        $stmt = $this->db->query($sql);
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
        $schema = $this->loadSchemaByModel('payments');
        $options = [];
        $raw = $schema['fields']['payment_type']['options'] ?? [];
        if (is_array($raw) && !empty($raw)) {
            foreach ($raw as $option) {
                if (is_array($option)) {
                    $value = (string) ($option['value'] ?? '');
                    $label = (string) ($option['label'] ?? $value);
                } else {
                    $value = (string) $option;
                    $label = (string) $option;
                }
                if ($value !== '') {
                    $options[$value] = $label;
                }
            }
        }
        if (empty($options)) {
            $options['bill_payment'] = 'Bill Payment';
        }
        return $options;
    }
}
