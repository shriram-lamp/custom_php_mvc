<?php

require_once __DIR__ . '/PaymentsController.php';

class ReceiptsController extends PaymentsController
{
    private PDO $ownDb;

    public function __construct()
    {
        parent::__construct('Receipts');
        $this->ownDb = Database::getInstance()->getConnection();
    }

    /**
     * Override listing to always scope to incoming (received) direction only.
     */
    protected function fetchListingRows(): array
    {
        $conditions = ["payment_direction = 'incoming'"];
        $params = [];
        if ($this->schemaHasField('is_deleted')) {
            $conditions[] = '(is_deleted = 0 OR is_deleted IS NULL)';
        }
        if ($this->schemaHasField('org_id')) {
            $this->applyOrgScope($conditions, $params);
        }
        $sql = 'SELECT * FROM `' . $this->table . '`';
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
        $sql .= ' ' . $this->buildDefaultOrderClause();
        $stmt = $this->model->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * AJAX: return commission bill options for the receipt form dropdown.
     * URL: ?model=receipts&action=commissionOptions[&selected=ID]
     */
    public function commissionOptions(): void
    {
        if (!AccessControl::can($this->table, 'create')) {
            $this->renderJson(['error' => 'Access denied'], 403);
            return;
        }

        $selectedId = (int) ($_GET['selected'] ?? 0);
        try {
            $options = $this->commissionBillOptions($selectedId);
            $this->renderJson(['options' => $options]);
        } catch (\Throwable) {
            $this->renderJson(['error' => 'Unable to load commission bills'], 500);
        }
    }

    /**
     * AJAX: return base_amount and net_receivable for a specific commission bill.
     * URL: ?model=receipts&action=commissionDetails&id=ID
     */
    public function commissionDetails(): void
    {
        if (!AccessControl::can($this->table, 'create')) {
            $this->renderJson(['error' => 'Access denied'], 403);
            return;
        }

        $id    = (int) ($_GET['id'] ?? 0);
        $orgId = $this->currentOrgId();

        if ($id <= 0 || $orgId <= 0) {
            $this->renderJson(['error' => 'Invalid request'], 400);
            return;
        }

        try {
            $stmt = $this->ownDb->prepare(
                'SELECT base_amount, net_receivable FROM commission
                  WHERE id = :id AND org_id = :org_id
                    AND (is_deleted = 0 OR is_deleted IS NULL)
                  LIMIT 1'
            );
            $stmt->execute(['id' => $id, 'org_id' => $orgId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                $this->renderJson(['error' => 'Commission bill not found'], 404);
                return;
            }
            $this->renderJson([
                'base_amount'    => (float) $row['base_amount'],
                'net_receivable' => (float) $row['net_receivable'],
            ]);
        } catch (\Throwable) {
            $this->renderJson(['error' => 'Unable to load commission details'], 500);
        }
    }

    /**
     * AJAX: return base_amount and net_receivable for a specific debit note (reimbursement bill).
     * URL: ?model=receipts&action=debitNoteDetails&id=ID
     */
    public function debitNoteDetails(): void
    {
        if (!AccessControl::can($this->table, 'create')) {
            $this->renderJson(['error' => 'Access denied'], 403);
            return;
        }

        $id    = (int) ($_GET['id'] ?? 0);
        $orgId = $this->currentOrgId();

        if ($id <= 0 || $orgId <= 0) {
            $this->renderJson(['error' => 'Invalid request'], 400);
            return;
        }

        try {
            $stmt = $this->ownDb->prepare(
                'SELECT base_amount, net_receivable FROM debit_notes
                  WHERE id = :id AND org_id = :org_id
                    AND (is_deleted = 0 OR is_deleted IS NULL)
                  LIMIT 1'
            );
            $stmt->execute(['id' => $id, 'org_id' => $orgId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                $this->renderJson(['error' => 'Reimbursement bill not found'], 404);
                return;
            }
            $this->renderJson([
                'base_amount'    => (float) $row['base_amount'],
                'net_receivable' => (float) $row['net_receivable'],
            ]);
        } catch (\Throwable) {
            $this->renderJson(['error' => 'Unable to load reimbursement details'], 500);
        }
    }

    protected function extraFormScript(): string
    {
        return <<<'HTML'
<script>
(function () {
    // TaxEngine sets: net_amount = amount(base) - TDS.
    // We correct it to:  net_amount = bill_amount(net_receivable) - TDS.
    // bill_amount and amount are read-only; filled from the selected bill via AJAX.

    function fmt(n) { return parseFloat(n || 0).toFixed(2); }

    function fieldCol(name) {
        var el = document.querySelector('[name="' + name + '"]');
        if (!el) return null;
        var fg = el.closest('.form-group');
        return fg ? fg.parentElement : null;
    }

    // Show only the relevant bill dropdown based on receipt_source.
    function applySourceToggle(sourceValue) {
        var commCol  = fieldCol('commission_id');
        var debitCol = fieldCol('debit_note_id');
        var showComm = (sourceValue !== 'reimbursement');
        if (commCol)  commCol.style.display  = showComm ? '' : 'none';
        if (debitCol) debitCol.style.display = showComm ? 'none' : '';
        if (showComm) {
            var dn = document.querySelector('[name="debit_note_id"]');
            if (dn) dn.value = '';
        } else {
            var cm = document.querySelector('[name="commission_id"]');
            if (cm) cm.value = '';
        }
    }

    // Intercept net_amount setter: correct TaxEngine's (base - TDS) to (bill_amount - TDS).
    function hookNetAmountField() {
        var el = document.querySelector('[name="net_amount"]');
        if (!el || el._rcptHooked) return;
        el._rcptHooked = true;
        var proto = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
        Object.defineProperty(el, 'value', {
            configurable: true,
            get: function () { return proto.get.call(this); },
            set: function (v) {
                var billEl  = document.querySelector('[name="bill_amount"]');
                var baseEl  = document.querySelector('[name="amount"]');
                var billAmt = billEl ? parseFloat(billEl.value || 0) : 0;
                var base    = baseEl ? parseFloat(baseEl.value  || 0) : 0;
                // When bill_amount is populated, correct the result; otherwise pass through.
                var corrected = (billAmt > 0 && base > 0)
                    ? fmt(parseFloat(v || 0) + (billAmt - base))
                    : fmt(parseFloat(v || 0));
                proto.set.call(this, corrected);
            }
        });
    }

    function applyBillData(data) {
        var base = parseFloat(data.base_amount   || 0);
        var netR = parseFloat(data.net_receivable || 0);

        // Fill read-only display fields.
        var billEl = document.querySelector('[name="bill_amount"]');
        if (billEl) billEl.value = fmt(netR);

        // Fill Base Amount and trigger TaxEngine recalculation.
        var amtEl = document.querySelector('[name="amount"]');
        if (amtEl) {
            amtEl.value = fmt(base);
            amtEl.dispatchEvent(new Event('input',  { bubbles: true }));
            amtEl.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }

    function fetchAndFill(action, id) {
        if (!id) return;
        fetch('?model=receipts&action=' + action + '&id=' + id)
            .then(function (r) { return r.json(); })
            .then(function (data) { if (data.base_amount !== undefined) applyBillData(data); })
            .catch(function () {});
    }

    function resetAmounts() {
        var amtEl  = document.querySelector('[name="amount"]');
        var billEl = document.querySelector('[name="bill_amount"]');
        if (amtEl)  { amtEl.value  = '0.00'; amtEl.dispatchEvent(new Event('input',  { bubbles: true })); amtEl.dispatchEvent(new Event('change', { bubbles: true })); }
        if (billEl) billEl.value = '0.00';
    }

    document.addEventListener('DOMContentLoaded', function () {
        hookNetAmountField();

        // Base Amount and Bill Amount are JS-controlled — make them read-only.
        var amtEl  = document.querySelector('[name="amount"]');
        var billEl = document.querySelector('[name="bill_amount"]');
        if (amtEl)  amtEl.readOnly  = true;
        if (billEl) billEl.readOnly = true;

        // Receipt For toggle.
        var srcSel = document.querySelector('[name="receipt_source"]');
        if (srcSel) {
            applySourceToggle(srcSel.value);
            srcSel.addEventListener('change', function () {
                applySourceToggle(this.value);
                resetAmounts();
            });
        }

        // Commission Bill dropdown.
        var commSel = document.querySelector('[name="commission_id"]');
        if (commSel) {
            commSel.addEventListener('change', function () {
                fetchAndFill('commissionDetails', parseInt(this.value, 10) || 0);
            });
            // Auto-fill on load when pre-selected and amounts are blank (new form).
            if (commSel.value && (!amtEl || !parseFloat(amtEl.value))) {
                fetchAndFill('commissionDetails', parseInt(commSel.value, 10));
            }
        }

        // Reimbursement Bill dropdown.
        var debitSel = document.querySelector('[name="debit_note_id"]');
        if (debitSel) {
            debitSel.addEventListener('change', function () {
                fetchAndFill('debitNoteDetails', parseInt(this.value, 10) || 0);
            });
            if (debitSel.value && (!amtEl || !parseFloat(amtEl.value))) {
                fetchAndFill('debitNoteDetails', parseInt(debitSel.value, 10));
            }
        }
    });
})();
</script>
HTML;
    }
}
