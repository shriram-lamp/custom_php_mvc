<?php

require_once __DIR__ . '/../Core/Database.php';

class TaxEngine
{
    protected const TABLE = 'tax_lines';

    public static function isEnabled(array $schema): bool
    {
        return !empty($schema['tax_integration']['enabled']);
    }

    public static function getConfig(array $schema): ?array
    {
        if (!self::isEnabled($schema)) {
            return null;
        }
        $config = $schema['tax_integration'];
        $defaults = [
            'mode' => 'multiple',
            'taxable_field' => null,
            'total_field' => null,
            'tax_total_field' => null,
            'after_field' => null,
            'scale' => 2,
            'percent_scale' => 4,
            'default_rates' => [],
        ];
        $config = array_merge($defaults, $config);
        if (empty($config['taxable_field'])) {
            return null;
        }
        if (empty($config['after_field'])) {
            $config['after_field'] = $config['taxable_field'];
        }
        $config['mode'] = in_array($config['mode'], ['single', 'multiple'], true) ? $config['mode'] : 'multiple';
        $config['scale'] = max(0, (int) $config['scale']);
        $config['percent_scale'] = max(0, (int) $config['percent_scale']);
        return $config;
    }

    public static function renderFormBlock(array $schema, array $data, string $formId, array $options = []): string
    {
        $config = self::getConfig($schema);
        if (!$config) {
            return '';
        }
        $masters = self::loadTaxMasters();
        $rates = self::loadTaxRates();
        $rateIndex = self::indexRatesById($rates);
        if (empty($masters) || empty($rates)) {
            return '<div class="col-12"><div class="alert alert-warning">Configure tax masters and rates to enable tax calculation.</div></div>';
        }
        $rows = self::resolveInitialRows($schema, $config, $data, $rateIndex);
        $modeSingle = $config['mode'] === 'single';
        $blockId = $formId . '_taxBlock';
        $taxableFieldId = $options['taxableFieldId'] ?? '';
        $totalFieldId = $options['totalFieldId'] ?? '';
        $taxFieldId = $options['taxFieldId'] ?? '';
        $clientConfig = [
            'mode' => $config['mode'],
            'scale' => $config['scale'],
            'percentScale' => $config['percent_scale'],
            'maxRows' => $modeSingle ? 1 : null,
        ];
        $ratesForClient = array_values(array_map(function ($row) use ($masters) {
            $row['label'] = $row['rate_label'] . ' (' . ($row['tax_rate'] + 0) . '%)';
            $row['tax_name'] = $masters[$row['tax_master_id']] ?? '';
            $row['tax_type'] = self::normalizeTaxType($row['tax_type'] ?? null);
            return $row;
        }, $rates));
        $dataAttrs = [
            'id' => htmlspecialchars($blockId, ENT_QUOTES),
            'data-tax-block' => '1',
            'data-tax-config' => htmlspecialchars(json_encode($clientConfig), ENT_QUOTES),
            'data-tax-rates' => htmlspecialchars(json_encode($ratesForClient), ENT_QUOTES),
            'data-taxable-field' => htmlspecialchars($taxableFieldId, ENT_QUOTES),
            'data-tax-total-field' => htmlspecialchars($totalFieldId, ENT_QUOTES),
            'data-tax-tax-field' => htmlspecialchars($taxFieldId, ENT_QUOTES),
            'data-next-index' => count($rows),
        ];
        $attrString = '';
        foreach ($dataAttrs as $key => $value) {
            if ($value === '') {
                continue;
            }
            $attrString .= ' ' . $key . '="' . $value . '"';
        }
        $html = '<div class="col-12">';
        $html .= '<div class="card border border-dashed"' . $attrString . '>';
        $html .= '<div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">';
        $html .= '<div><p class="fs-xs text-uppercase text-muted mb-1">Taxes</p><h5 class="card-title mb-0">Tax Breakdown</h5></div>';
        $addDisabled = ($modeSingle && count($rows) >= 1) ? ' disabled' : '';
        $addTitle = $modeSingle ? 'Single tax row allowed' : 'Add tax row';
        $html .= '<button type="button" class="btn btn-soft-primary btn-sm" data-tax-add' . $addDisabled . ' title="' . htmlspecialchars($addTitle, ENT_QUOTES) . '"><i class="bi bi-plus-circle me-1"></i>Add Tax</button>';
        $html .= '</div>';
        $html .= '<div class="card-body">';
        $html .= '<div class="table-responsive">';
        $html .= '<table class="table align-middle mb-0">';
        $html .= '<thead class="table-light"><tr>';
        $html .= '<th style="width:20%">Tax</th>';
        $html .= '<th style="width:25%">Rate</th>';
        $html .= '<th style="width:20%">Taxable Amount</th>';
        $html .= '<th style="width:15%">% Rate</th>';
        $html .= '<th style="width:15%">Tax Amount</th>';
        $html .= '<th class="text-center" style="width:5%"></th>';
        $html .= '</tr></thead><tbody data-tax-rows>';
        if (empty($rows)) {
            $rows[] = [];
        }
        foreach ($rows as $position => $row) {
            $index = array_key_exists('__index', $row) ? $row['__index'] : $position;
            $html .= self::renderRowHtml((string) $index, $row, $masters, $rates, $rateIndex, $config, $modeSingle);
        }
        $html .= '</tbody></table></div>';
        $html .= '<template data-tax-row-template>';
        $html .= self::renderRowHtml('__INDEX__', [], $masters, $rates, $rateIndex, $config, $modeSingle);
        $html .= '</template>';
        $html .= '<div class="row g-3 mt-3">';
        $html .= '<div class="col-md-4"><div class="p-3 bg-light rounded-3">Taxable Amount<br><strong data-tax-summary="base">0.00</strong></div></div>';
        $html .= '<div class="col-md-4"><div class="p-3 bg-light rounded-3">Total Tax<br><strong data-tax-summary="tax">0.00</strong></div></div>';
        $html .= '<div class="col-md-4"><div class="p-3 bg-light rounded-3">Grand Total<br><strong data-tax-summary="grand">0.00</strong></div></div>';
        $html .= '</div>';
        $html .= '</div></div></div>';
        $html .= self::buildClientScript($blockId, $modeSingle);
        return $html;
    }

    protected static function indexRatesById(array $rates): array
    {
        $index = [];
        foreach ($rates as $rate) {
            if (!isset($rate['id'])) {
                continue;
            }
            $index[(int) $rate['id']] = $rate;
        }
        return $index;
    }

    protected static function renderRowHtml($index, array $row, array $masters, array $rates, array $rateIndex, array $config, bool $modeSingle): string
    {
        $fieldPrefix = 'tax_lines[' . $index . ']';
        $taxMasterId = (int) ($row['tax_master_id'] ?? 0);
        $taxRateId = (int) ($row['tax_rate_id'] ?? 0);
        $taxType = self::normalizeTaxType($row['tax_type'] ?? ($rateIndex[$taxRateId]['tax_type'] ?? null));
        $taxableAmount = self::formatNumber($row['taxable_amount'] ?? '', $config['scale']);
        $percent = self::formatNumber($row['tax_percent'] ?? '', $config['percent_scale']);
        $taxAmount = self::formatNumber($row['tax_amount'] ?? '', $config['scale']);
        $allowRemove = !$modeSingle;
        $html = '<tr data-tax-row data-tax-type="' . htmlspecialchars($taxType, ENT_QUOTES) . '">';
        $html .= '<td>' . self::buildMasterSelect($fieldPrefix . '[tax_master_id]', $masters, $taxMasterId) . '</td>';
        $html .= '<td>' . self::buildRateSelect($fieldPrefix . '[tax_rate_id]', $rates, $masters, $taxRateId) . '<div class="form-text text-muted" data-tax-type-label>' . htmlspecialchars(self::formatTaxTypeLabel($taxType), ENT_QUOTES) . '</div></td>';
        $html .= '<td><input type="number" step="0.01" class="form-control" name="' . htmlspecialchars($fieldPrefix . '[taxable_amount]', ENT_QUOTES) . '" value="' . htmlspecialchars($taxableAmount, ENT_QUOTES) . '" data-taxable-input data-taxable-auto="true"></td>';
        $html .= '<td><input type="number" step="0.0001" class="form-control" name="' . htmlspecialchars($fieldPrefix . '[tax_percent]', ENT_QUOTES) . '" value="' . htmlspecialchars($percent, ENT_QUOTES) . '" data-tax-percent readonly></td>';
        $html .= '<td><input type="number" step="0.01" class="form-control" name="' . htmlspecialchars($fieldPrefix . '[tax_amount]', ENT_QUOTES) . '" value="' . htmlspecialchars($taxAmount, ENT_QUOTES) . '" data-tax-amount readonly></td>';
        $html .= '<td class="text-center">';
        if ($allowRemove) {
            $html .= '<button type="button" class="btn btn-ghost-danger btn-icon" data-tax-remove title="Remove"><i class="bi bi-x"></i></button>';
        }
        $html .= '</td>';
        $html .= '</tr>';
        return $html;
    }

    protected static function buildMasterSelect(string $name, array $masters, int $selected): string
    {
        $html = '<select class="form-select" name="' . htmlspecialchars($name, ENT_QUOTES) . '" data-tax-master>';
        $html .= '<option value="">Select tax</option>';
        foreach ($masters as $id => $label) {
            $sel = ($selected === (int) $id) ? ' selected' : '';
            $html .= '<option value="' . htmlspecialchars((string) $id, ENT_QUOTES) . '"' . $sel . '>' . htmlspecialchars($label) . '</option>';
        }
        $html .= '</select>';
        return $html;
    }

    protected static function buildRateSelect(string $name, array $rates, array $masters, int $selected): string
    {
        $html = '<select class="form-select" name="' . htmlspecialchars($name, ENT_QUOTES) . '" data-tax-rate>';
        $html .= '<option value="">Select rate</option>';
        $ratesByMaster = [];
        foreach ($rates as $rate) {
            $ratesByMaster[$rate['tax_master_id']][] = $rate;
        }
        foreach ($ratesByMaster as $masterId => $items) {
            $label = $masters[$masterId] ?? ('Tax ' . $masterId);
            $html .= '<optgroup label="' . htmlspecialchars($label, ENT_QUOTES) . '">';
            foreach ($items as $rate) {
                $sel = ($selected === (int) $rate['id']) ? ' selected' : '';
                $typeAttr = self::normalizeTaxType($rate['tax_type'] ?? null);
                $html .= '<option value="' . htmlspecialchars((string) $rate['id'], ENT_QUOTES) . '" data-master="' . htmlspecialchars((string) $rate['tax_master_id'], ENT_QUOTES) . '" data-percent="' . htmlspecialchars((string) $rate['tax_rate'], ENT_QUOTES) . '" data-type="' . htmlspecialchars($typeAttr, ENT_QUOTES) . '"' . $sel . '>' . htmlspecialchars($rate['rate_label'] . ' (' . ($rate['tax_rate'] + 0) . '%)') . '</option>';
            }
            $html .= '</optgroup>';
        }
        $html .= '</select>';
        return $html;
    }

    protected static function formatTaxTypeLabel(string $type): string
    {
        switch ($type) {
            case 'included':
                return 'Included';
            case 'deduction':
                return 'Deduction';
            default:
                return 'Excluded';
        }
    }

    public static function normalizeTaxType($value): string
    {
        if (!is_string($value)) {
            $value = '';
        }
        $normalized = strtolower(trim((string) $value));
        return in_array($normalized, ['included', 'deduction'], true) ? $normalized : 'excluded';
    }

    protected static function buildClientScript(string $blockId, bool $modeSingle): string
    {
        $blockIdEsc = htmlspecialchars($blockId, ENT_QUOTES);
        return <<<HTML
<script>
(function(){
    function init(){
        const block=document.getElementById('$blockIdEsc');
        if(!block||block.dataset.taxReady){return;}
        block.dataset.taxReady='1';
        const config=JSON.parse(block.getAttribute('data-tax-config')||'{}');
        const rates=JSON.parse(block.getAttribute('data-tax-rates')||'[]');
        const rateMap={};
        rates.forEach(function(rate){rateMap[String(rate.id)]=rate;});
        const tbody=block.querySelector('[data-tax-rows]');
        const template=block.querySelector('template[data-tax-row-template]');
        const addBtn=block.querySelector('[data-tax-add]');
        const summary={
            base:block.querySelector('[data-tax-summary="base"]'),
            tax:block.querySelector('[data-tax-summary="tax"]'),
            grand:block.querySelector('[data-tax-summary="grand"]')
        };
        const taxableFieldId=block.getAttribute('data-taxable-field');
        const totalFieldId=block.getAttribute('data-tax-total-field');
        const taxFieldId=block.getAttribute('data-tax-tax-field');
        const baseInput=taxableFieldId?document.getElementById(taxableFieldId):null;
        const totalInput=totalFieldId?document.getElementById(totalFieldId):null;
        const taxInput=taxFieldId?document.getElementById(taxFieldId):null;
        if(totalInput){totalInput.readOnly=true;}
        if(taxInput){taxInput.readOnly=true;}
        let nextIndex=parseInt(block.getAttribute('data-next-index')||'0',10)||0;

        function formatAmount(value,precision){
            const num=Number(value);
            return (isFinite(num)?num:0).toFixed(Math.max(0,precision||0));
        }

        function normalizeType(value){
            if(!value){return 'excluded';}
            const normalized=String(value).toLowerCase();
            return normalized==='included'||normalized==='deduction'?normalized:'excluded';
        }

        function formatTypeLabel(type){
            switch(type){
                case 'included':return 'Included';
                case 'deduction':return 'Deduction';
                default:return 'Excluded';
            }
        }

        function setRowType(row,type){
            if(!row){return;}
            const normalized=normalizeType(type);
            row.dataset.taxType=normalized;
            const label=row.querySelector('[data-tax-type-label]');
            if(label){label.textContent=formatTypeLabel(normalized);}
        }

        function getBaseAmount(){
            if(!baseInput){return 0;}
            const value=parseFloat(baseInput.value);
            return isFinite(value)?value:0;
        }

        function getBaseFormatted(){
            return formatAmount(getBaseAmount(),config.scale||2);
        }

        function syncRowsToBase(force){
            if(!baseInput){return;}
            const formattedBase=getBaseFormatted();
            tbody.querySelectorAll('[data-tax-row]').forEach(function(row){
                const taxable=row.querySelector('[data-taxable-input][data-taxable-auto]');
                if(!taxable){return;}
                if(!force){
                    const current=parseFloat(taxable.value);
                    if(isFinite(current)&&Math.abs(current)>0){
                        return;
                    }
                }
                taxable.value=formattedBase;
                recalcRow(row);
            });
            updateSummary();
        }

        function applyBaseToRow(row){
            if(!row||!baseInput){
                recalcRow(row);
                updateSummary();
                return;
            }
            const taxable=row.querySelector('[data-taxable-input][data-taxable-auto]');
            if(taxable){
                taxable.value=getBaseFormatted();
            }
            recalcRow(row);
            updateSummary();
        }

        function updateSummary(){
            const base=getBaseAmount();
            let taxAbsolute=0;
            let taxEffect=0;
            tbody.querySelectorAll('[data-tax-row]').forEach(function(row){
                const amountInput=row.querySelector('[data-tax-amount]');
                const amount=parseFloat(amountInput&&amountInput.value||'0');
                if(!isFinite(amount)){return;}
                const type=normalizeType(row.dataset.taxType);
                taxAbsolute+=Math.abs(amount);
                if(type==='deduction'){
                    taxEffect-=amount;
                }else if(type==='included'){
                    return;
                }else{
                    taxEffect+=amount;
                }
            });
            const grand=base+taxEffect;
            if(summary.base){summary.base.textContent=formatAmount(base,config.scale||2);}
            if(summary.tax){summary.tax.textContent=formatAmount(taxAbsolute,config.scale||2);}
            if(summary.grand){summary.grand.textContent=formatAmount(grand,config.scale||2);}
            if(totalInput){totalInput.value=formatAmount(grand,config.scale||2);}
            if(taxInput){taxInput.value=formatAmount(taxAbsolute,config.scale||2);}
        }

        function filterRates(select,masterId){
            if(!select){return;}
            const targetId=masterId?String(masterId):'';
            let firstVisible='';
            Array.from(select.options).forEach(function(option){
                if(!option.value){option.hidden=false;return;}
                const matches=!targetId||option.getAttribute('data-master')===targetId;
                option.hidden=!matches;
                if(matches&&!firstVisible){firstVisible=option.value;}
            });
            if(targetId){
                const currentOption=select.options[select.selectedIndex];
                if(!currentOption||currentOption.hidden){
                    select.value=firstVisible;
                }
            }
        }

        function recalcRow(row){
            if(!row){return;}
            const rateSelect=row.querySelector('[data-tax-rate]');
            const percentInput=row.querySelector('[data-tax-percent]');
            const amountInput=row.querySelector('[data-tax-amount]');
            const taxableInput=row.querySelector('[data-taxable-input]');
            const rateId=rateSelect?rateSelect.value:'';
            const rate=rateMap[String(rateId)]||null;
            const percent=rate?Number(rate.tax_rate):parseFloat(percentInput&&percentInput.value||'0');
            if(percentInput){percentInput.value=formatAmount(percent,config.percentScale||2);}
            const taxable=taxableInput?Number(taxableInput.value||0):0;
            const amount=(taxable*percent)/100;
            if(amountInput){amountInput.value=formatAmount(amount,config.scale||2);}
            setRowType(row,rate?rate.tax_type:row.dataset.taxType);
        }

        function recalcAll(){
            tbody.querySelectorAll('[data-tax-row]').forEach(function(row){
                recalcRow(row);
            });
            updateSummary();
        }

        function toggleAddState(){
            if(!addBtn){return;}
            if(!config.maxRows){addBtn.disabled=false;return;}
            const count=tbody.querySelectorAll('[data-tax-row]').length;
            addBtn.disabled=count>=config.maxRows;
        }

        function addRow(){
            if(!template||!tbody){return;}
            if(addBtn&&addBtn.disabled){return;}
            const wrapper=document.createElement('tbody');
            wrapper.innerHTML=template.innerHTML.replace(/__INDEX__/g,nextIndex++);
            const row=wrapper.querySelector('[data-tax-row]');
            if(!row){return;}
            tbody.appendChild(row);
            const master=row.querySelector('[data-tax-master]');
            if(master){filterRates(row.querySelector('[data-tax-rate]'),master.value);}
            if(baseInput){
                applyBaseToRow(row);
            }else{
                recalcRow(row);
                updateSummary();
            }
            toggleAddState();
        }

        function removeRow(button){
            if(!button){return;}
            const row=button.closest('[data-tax-row]');
            if(row){
                row.remove();
                toggleAddState();
                updateSummary();
            }
        }

        block.addEventListener('click',function(event){
            const removeBtn=event.target.closest('[data-tax-remove]');
            if(removeBtn){
                event.preventDefault();
                removeRow(removeBtn);
            }
        });

        block.addEventListener('change',function(event){
            const target=event.target;
            if(target.matches('[data-tax-master]')){
                const row=target.closest('[data-tax-row]');
                const rateSelect=row?row.querySelector('[data-tax-rate]'):null;
                filterRates(rateSelect,target.value);
                recalcRow(row);
                updateSummary();
            }
            if(target.matches('[data-tax-rate]')){
                recalcRow(target.closest('[data-tax-row]'));
                updateSummary();
            }
        });

        block.addEventListener('input',function(event){
            const target=event.target;
            if(target.matches('[data-taxable-input]')){
                recalcRow(target.closest('[data-tax-row]'));
                updateSummary();
            }
        });

        if(addBtn){
            addBtn.addEventListener('click',function(){
                addRow();
            });
        }

        if(baseInput){
            baseInput.addEventListener('input',function(){
                syncRowsToBase(true);
            });
        }

        tbody.querySelectorAll('[data-tax-row]').forEach(function(row){
            const master=row.querySelector('[data-tax-master]');
            if(master){
                filterRates(row.querySelector('[data-tax-rate]'),master.value);
            }
            recalcRow(row);
        });
        if(baseInput){
            syncRowsToBase(false);
        }else{
            updateSummary();
        }
        toggleAddState();
    }
    if(document.readyState==='loading'){
        document.addEventListener('DOMContentLoaded',init,{once:true});
    }else{
        init();
    }
})();
</script>
HTML;
    }

    protected static function resolveInitialRows(array $schema, array $config, array $data, array $rateIndex): array
    {
        $rows = [];
        $defaultRowIndex = 0;
        if (!empty($data['tax_lines']) && is_array($data['tax_lines'])) {
            $keys = array_keys($data['tax_lines']);
            if (!empty($keys)) {
                $numericKeys = array_filter(array_map(function ($key) {
                    return is_numeric($key) ? (int) $key : null;
                }, $keys), function ($value) {
                    return $value !== null;
                });
                if (!empty($numericKeys)) {
                    $defaultRowIndex = max(0, min($numericKeys));
                }
            }
        }
        $parentId = isset($data['id']) ? (int) $data['id'] : null;
        if ($parentId) {
            $rows = self::fetchLines($schema, $parentId);
            foreach ($rows as &$row) {
                $rateId = (int) ($row['tax_rate_id'] ?? 0);
                $existingType = $row['tax_type'] ?? null;
                $row['tax_type'] = self::normalizeTaxType($existingType ?? ($rateIndex[$rateId]['tax_type'] ?? null));
            }
            unset($row);
        }
        if (empty($rows) && !empty($config['default_rates'])) {
            $baseAmount = $data[$config['taxable_field']] ?? '';
            foreach ($config['default_rates'] as $entry) {
                $rateId = 0;
                $masterId = 0;
                if (is_array($entry)) {
                    $rateId = (int) ($entry['tax_rate_id'] ?? 0);
                    $masterId = (int) ($entry['tax_master_id'] ?? 0);
                } else {
                    $rateId = (int) $entry;
                }
                if (!$rateId || !isset($rateIndex[$rateId])) {
                    continue;
                }
                $rateRow = $rateIndex[$rateId];
                if (!$masterId) {
                    $masterId = (int) $rateRow['tax_master_id'];
                }
                $rows[] = [
                    'tax_master_id' => $masterId,
                    'tax_rate_id' => $rateId,
                    'tax_percent' => $rateRow['tax_rate'],
                    'taxable_amount' => $baseAmount,
                    'tax_type' => self::normalizeTaxType($rateRow['tax_type'] ?? null),
                ];
            }
        }
        if (!empty($rows)) {
            $rows = array_values($rows);
        } else {
            $rows[] = ['__index' => $defaultRowIndex];
        }
        return $rows;
    }

    public static function fetchLines(array $schema, ?int $parentId): array
    {
        if (empty($parentId)) {
            return [];
        }
        $pdo = Database::getInstance()->getConnection();
        $table = self::TABLE;
        $context = self::contextTable($schema);
        $sql = 'SELECT tl.*, tm.tax_type FROM `' . $table . '` tl '
            . 'LEFT JOIN tax_master tm ON tm.id = tl.tax_master_id '
            . 'WHERE tl.context_table = :context AND tl.context_id = :id AND (tl.is_deleted = 0 OR tl.is_deleted IS NULL) ORDER BY tl.id';
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['context' => $context, 'id' => $parentId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$row) {
            $row['tax_type'] = self::normalizeTaxType($row['tax_type'] ?? null);
        }
        unset($row);
        return $rows;
    }

    public static function prepareRequest(array $schema, array $request): ?array
    {
        $config = self::getConfig($schema);
        if (!$config) {
            return null;
        }
        $linesRaw = $request['tax_lines'] ?? [];
        $rateMap = [];
        foreach (self::loadTaxRates() as $rate) {
            $rateMap[(int) $rate['id']] = $rate;
        }
        $lines = self::sanitizeLines($linesRaw, $config, $request, $rateMap);
        $baseAmount = self::toFloat($request[$config['taxable_field']] ?? 0);
        $taxAbsolute = 0.0;
        $taxEffect = 0.0;
        $scale = $config['scale'];
        $firstIndex = null;
        foreach ($lines as $idx => &$line) {
            $rateId = isset($line['tax_rate_id']) ? (int) $line['tax_rate_id'] : 0;
            if ($firstIndex === null) {
                $firstIndex = $idx;
            }
            $percent = isset($line['tax_percent']) ? (float) $line['tax_percent'] : 0.0;
            $taxable = self::toFloat($line['taxable_amount'] ?? $baseAmount);
            $line['taxable_amount'] = self::roundAmount($taxable, $scale);
            $line['tax_amount'] = self::roundAmount(($taxable * $percent) / 100, $scale);
            $line['tax_type'] = self::normalizeTaxType($line['tax_type'] ?? null);
            $taxAbsolute += $line['tax_amount'];
            if ($line['tax_type'] === 'deduction') {
                $taxEffect -= $line['tax_amount'];
            } elseif ($line['tax_type'] !== 'included') {
                $taxEffect += $line['tax_amount'];
            }
        }
        unset($line);
        $grandTotal = self::roundAmount($baseAmount + $taxEffect, $scale);
        if (!empty($config['total_field'])) {
            $request[$config['total_field']] = $grandTotal;
        }
        if (!empty($config['tax_total_field'])) {
            $request[$config['tax_total_field']] = self::roundAmount($taxAbsolute, $scale);
        }
        if ($firstIndex !== null && isset($lines[$firstIndex])) {
            $lines[$firstIndex]['__index'] = $firstIndex;
        }
        $request['tax_lines'] = $lines;
        return [
            'data' => $request,
            'lines' => $lines,
            'tax_total' => $taxAbsolute,
            'tax_effect' => $taxEffect,
            'grand_total' => $grandTotal,
        ];
    }

    protected static function sanitizeLines($lines, array $config, array $request, array $rateMap): array
    {
        if (!is_array($lines)) {
            return [];
        }
        $clean = [];
        foreach ($lines as $line) {
            if (!is_array($line)) {
                continue;
            }
            $rateId = (int) ($line['tax_rate_id'] ?? 0);
            $masterId = (int) ($line['tax_master_id'] ?? 0);
            if ($rateId <= 0 && $masterId <= 0) {
                continue;
            }
            $rateRow = $rateMap[$rateId] ?? null;
            if ($rateRow) {
                $line['tax_rate_id'] = $rateId;
                $line['tax_master_id'] = $masterId ?: (int) $rateRow['tax_master_id'];
                $line['tax_percent'] = $rateRow['tax_rate'];
                $line['tax_type'] = self::normalizeTaxType($rateRow['tax_type'] ?? null);
            } else {
                $line['tax_percent'] = self::toFloat($line['tax_percent'] ?? 0);
                $line['tax_type'] = self::normalizeTaxType($line['tax_type'] ?? null);
            }
            $line['taxable_amount'] = self::toFloat($line['taxable_amount'] ?? ($request[$config['taxable_field']] ?? 0));
            $clean[] = $line;
            if ($config['mode'] === 'single') {
                break;
            }
        }
        return $clean;
    }

    public static function persistLines(PDO $pdo, array $schema, int $parentId, array $lines, ?int $userId = null): void
    {
        $config = self::getConfig($schema);
        if (!$config || $parentId <= 0) {
            return;
        }
        self::deleteLines($pdo, $schema, $parentId, $userId);
        if (empty($lines)) {
            return;
        }
        $table = self::TABLE;
        $context = self::contextTable($schema);
        $now = date('Y-m-d H:i:s');
        $sql = 'INSERT INTO `' . $table . '` (context_table, context_id, tax_master_id, tax_rate_id, taxable_amount, tax_percent, tax_amount, status, is_deleted, created, updated, createdby, updatedby) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)';
        $stmt = $pdo->prepare($sql);
        foreach ($lines as $line) {
            if (empty($line['tax_master_id']) || empty($line['tax_rate_id'])) {
                continue;
            }
            $stmt->execute([
                $context,
                $parentId,
                (int) $line['tax_master_id'],
                (int) $line['tax_rate_id'],
                self::roundAmount($line['taxable_amount'] ?? 0, $config['scale']),
                (float) ($line['tax_percent'] ?? 0),
                self::roundAmount($line['tax_amount'] ?? 0, $config['scale']),
                1,
                0,
                $now,
                $now,
                $userId,
                $userId,
            ]);
        }
    }

    public static function deleteLines(PDO $pdo, array $schema, int $parentId, ?int $userId = null): void
    {
        if ($parentId <= 0) {
            return;
        }
        $table = self::TABLE;
        $context = self::contextTable($schema);
        $now = date('Y-m-d H:i:s');
        $sql = 'UPDATE `' . $table . '` SET is_deleted = 1, status = 0, updated = ?, updatedby = ? WHERE context_table = ? AND context_id = ?';
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$now, $userId, $context, $parentId]);
    }

    protected static function contextTable(array $schema): string
    {
        return $schema['table'] ?? ($schema['module'] ?? '');
    }

    protected static function loadTaxMasters(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $pdo = Database::getInstance()->getConnection();
        $sql = 'SELECT id, tax_name, tax_code FROM tax_master WHERE (is_deleted = 0 OR is_deleted IS NULL) AND (status = 1 OR status IS NULL) ORDER BY tax_name';
        $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        $result = [];
        foreach ($rows as $row) {
            $label = $row['tax_name'];
            if (!empty($row['tax_code'])) {
                $label .= ' (' . $row['tax_code'] . ')';
            }
            $result[$row['id']] = $label;
        }
        return $cache = $result;
    }

    protected static function loadTaxRates(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $pdo = Database::getInstance()->getConnection();
        $sql = 'SELECT tr.*, tm.tax_type FROM tax_rate_master tr '
            . 'LEFT JOIN tax_master tm ON tm.id = tr.tax_master_id '
            . 'WHERE (tr.is_deleted = 0 OR tr.is_deleted IS NULL) AND (tr.status = 1 OR tr.status IS NULL) '
            . 'ORDER BY tr.rate_label';
        $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $row['tax_type'] = self::normalizeTaxType($row['tax_type'] ?? null);
        }
        unset($row);
        return $cache = $rows ?: [];
    }

    protected static function toFloat($value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }
        if (is_numeric($value)) {
            return (float) $value;
        }
        $clean = preg_replace('/[^0-9.\-]/', '', (string) $value);
        return is_numeric($clean) ? (float) $clean : 0.0;
    }

    protected static function roundAmount($value, int $scale): float
    {
        $scale = max(0, $scale);
        return round((float) $value, $scale);
    }

    protected static function formatNumber($value, int $scale): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        $num = (float) $value;
        return number_format($num, max(0, $scale), '.', '');
    }
}
