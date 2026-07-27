<?php

require_once __DIR__ . '/../Accounting/TaxEngine.php';
require_once __DIR__ . '/../Approval/ApprovalEngine.php';

// Generates Steex-styled forms out of schema metadata
class FormBuilder
{
    public static function build(array $schema, array $data = []): string
    {
        $fields = $schema['fields'] ?? [];
        if (empty($fields)) {
            return '<div class="alert alert-warning">No fields defined for this schema.</div>';
        }

        $modelParam = $_GET['model'] ?? '';
        $formCaption = $schema['caption'] ?? ucfirst($modelParam);
        $isEdit = !empty($data) && isset($data['id']);
        $actionSuffix = $isEdit ? 'update&id=' . urlencode((string) $data['id']) : 'store';
        $requiresMultipart = self::requiresMultipart($fields);
        $formId = 'crudForm_' . md5($modelParam . ($data['id'] ?? 'new'));
        $modelEsc = htmlspecialchars($modelParam, ENT_QUOTES);
        $detailPanelEnabled = self::schemaHasDetailPanels($fields);
        $detailPanelInstances = [];
        $detailOffcanvasId = $detailPanelEnabled ? $formId . '_detailOffcanvas' : '';
        $detailOffcanvasLabelId = $detailPanelEnabled ? $detailOffcanvasId . '_label' : '';

        $html = '<div class="card border-0 shadow-sm">';
        $html .= '<div class="card-header border-0 pb-0">';
        $html .= '<div class="d-flex flex-wrap gap-2 align-items-center justify-content-between">';
        $html .= '<div>';
        $html .= '<p class="fs-xs text-uppercase text-muted mb-1">Form</p>';
        $html .= '<h4 class="card-title mb-0">' . htmlspecialchars($formCaption) . '</h4>';
        $html .= '</div>';
        $html .= '<div class="d-flex flex-wrap align-items-center gap-2">';
        if ($isEdit && isset($data['id'])) {
            $html .= '<span class="badge bg-dark-subtle text-dark">Record #' . htmlspecialchars($data['id']) . '</span>';
        }
        if ($detailPanelEnabled) {
            $offcanvasAttr = htmlspecialchars($detailOffcanvasId, ENT_QUOTES);
            $html .= '<button type="button" class="btn btn-secondary" data-detail-offcanvas-toggle="' . $offcanvasAttr . '" data-bs-toggle="offcanvas" data-bs-target="#' . $offcanvasAttr . '" aria-controls="' . $offcanvasAttr . '"><i class="bi bi-person-vcard me-1"></i>Linked Records</button>';
        }
        $html .= '</div>';
        $html .= '</div></div>';

        $actionUrl = '?model=' . $modelEsc . '&action=' . $actionSuffix;
        $actionExtras = self::buildActionQueryString();
        if ($actionExtras !== '') {
            $actionUrl .= '&' . $actionExtras;
        }

        $html .= '<div class="card-body pt-4">';
        $html .= '<form id="' . $formId . '" method="post" action="' . htmlspecialchars($actionUrl, ENT_QUOTES) . '" class="needs-validation" novalidate';
        if ($requiresMultipart) {
            $html .= ' enctype="multipart/form-data"';
        }
        $html .= '>';
        if ($isEdit && isset($data['id'])) {
            $html .= '<input type="hidden" name="id" value="' . htmlspecialchars($data['id']) . '">';
        }
        $html .= self::buildQuickCreateHiddenFields();

        $html .= '<div class="row g-4">';
        $hasManyBlocks = self::buildHasManyBlocks($schema, $data, $formId);
        $taxConfig = class_exists('TaxEngine') ? TaxEngine::getConfig($schema) : null;
        $taxBlockInserted = false;
        $taxBlockAfter = $taxConfig['after_field'] ?? null;
        $taxableFieldName = $taxConfig['taxable_field'] ?? null;
        $grandTotalFieldName = $taxConfig['total_field'] ?? null;
        $taxTotalFieldName = $taxConfig['tax_total_field'] ?? null;
        $taxableFieldId = null;
        $grandTotalFieldId = null;
        $taxTotalFieldId = null;
        $taxSourceFieldName = $taxConfig['source_field'] ?? 'purchase_head';
        $taxSourceFieldId = null;
        $taxPartyFieldName = $taxConfig['party_field'] ?? null;
        $taxPartyFieldId = null;
        $taxDefaultsUrl = '';
        if ($taxConfig) {
            if ($taxableFieldName && isset($fields[$taxableFieldName]) && !self::shouldSkipField($taxableFieldName, $fields[$taxableFieldName])) {
                $taxableFieldId = self::makeFieldId($formId, $taxableFieldName);
            }
            if ($grandTotalFieldName && isset($fields[$grandTotalFieldName]) && !self::shouldSkipField($grandTotalFieldName, $fields[$grandTotalFieldName])) {
                $grandTotalFieldId = self::makeFieldId($formId, $grandTotalFieldName);
            }
            if ($taxTotalFieldName && isset($fields[$taxTotalFieldName]) && !self::shouldSkipField($taxTotalFieldName, $fields[$taxTotalFieldName])) {
                $taxTotalFieldId = self::makeFieldId($formId, $taxTotalFieldName);
            }
            if ($taxSourceFieldName && isset($fields[$taxSourceFieldName]) && !self::shouldSkipField($taxSourceFieldName, $fields[$taxSourceFieldName])) {
                $taxSourceFieldId = self::makeFieldId($formId, $taxSourceFieldName);
            } else {
                foreach ($fields as $candidateName => $candidateProps) {
                    if (self::shouldSkipField($candidateName, $candidateProps)) {
                        continue;
                    }
                    if (strtolower($candidateProps['relation'] ?? '') !== 'belongsto') {
                        continue;
                    }
                    $candidateModel = strtolower((string) ($candidateProps['model'] ?? ''));
                    if (!in_array($candidateModel, ['master_items', 'receivable_heads'], true)) {
                        continue;
                    }
                    $taxSourceFieldName = $candidateName;
                    $taxSourceFieldId = self::makeFieldId($formId, $candidateName);
                    break;
                }
            }
            if ($taxPartyFieldName && isset($fields[$taxPartyFieldName]) && !self::shouldSkipField($taxPartyFieldName, $fields[$taxPartyFieldName])) {
                $taxPartyFieldId = self::makeFieldId($formId, $taxPartyFieldName);
            } else {
                $voucherPartyField = (string) ($schema['accounts_integration_voucher']['party_field'] ?? '');
                if ($voucherPartyField !== '' && isset($fields[$voucherPartyField]) && !self::shouldSkipField($voucherPartyField, $fields[$voucherPartyField])) {
                    $taxPartyFieldName = $voucherPartyField;
                    $taxPartyFieldId = self::makeFieldId($formId, $voucherPartyField);
                } elseif (isset($fields['vendor_id']) && !self::shouldSkipField('vendor_id', $fields['vendor_id'])) {
                    $taxPartyFieldName = 'vendor_id';
                    $taxPartyFieldId = self::makeFieldId($formId, 'vendor_id');
                } elseif (isset($fields['company_id']) && !self::shouldSkipField('company_id', $fields['company_id'])) {
                    $taxPartyFieldName = 'company_id';
                    $taxPartyFieldId = self::makeFieldId($formId, 'company_id');
                }
            }
            $taxDefaultsUrl = '?model=' . $modelEsc . '&action=taxDefaults';
        }
        $hasAutofillFields = false;
        foreach ($fields as $name => $props) {
            if (self::shouldSkipField($name, $props)) {
                continue;
            }

            if ($name === 'org_id' && strtolower($props['relation'] ?? '') !== 'hasmany' && empty($props['multiple'])) {
                $orgValue = array_key_exists($name, $data)
                    ? $data[$name]
                    : self::resolveDefaultValue($name, $props);
                $html .= '<input type="hidden" name="org_id" value="' . htmlspecialchars((string) $orgValue, ENT_QUOTES) . '">';
                continue;
            }

            if (self::fieldHasAutofillDirective($props)) {
                $hasAutofillFields = true;
            }

            $value = array_key_exists($name, $data)
                ? $data[$name]
                : self::resolveDefaultValue($name, $props);
            $label = $props['caption'] ?? ucfirst(str_replace('_', ' ', $name));
            $required = in_array($name, $schema['required'] ?? [], true);
            $requiredAttr = $required ? 'required' : '';
            $fieldId = self::makeFieldId($formId, $name);
            if ($taxConfig) {
                if ($taxableFieldName === $name) {
                    $taxableFieldId = $fieldId;
                }
                if ($grandTotalFieldName === $name) {
                    $grandTotalFieldId = $fieldId;
                }
                if ($taxTotalFieldName === $name) {
                    $taxTotalFieldId = $fieldId;
                }
            }
            $colClass = self::resolveColumnClass($props);
            $helpText = $props['help'] ?? '';

            if (self::isSwitchField($props)) {
                $html .= '<div class="' . $colClass . '">';
                $html .= self::renderSwitchField($name, $label, $fieldId, $value, $requiredAttr, $helpText);
                $html .= '</div>';
                continue;
            }

            $control = self::buildControl($name, $props, $value, $fieldId, $requiredAttr, $label);
            if ($control === '') {
                continue;
            }

            $html .= '<div class="' . $colClass . '">';
            $html .= '<div class="form-group">';
            $html .= '<label for="' . $fieldId . '" class="form-label">' . htmlspecialchars($label);
            if ($required) {
                $html .= '<span class="text-danger ms-1">*</span>';
            }
            $html .= '</label>';
            $html .= $control;
            if (!empty($helpText)) {
                $html .= '<div class="form-text">' . htmlspecialchars($helpText) . '</div>';
            }
            $html .= '</div></div>';

            if (self::fieldHasDetailPanel($props)) {
                $panelMeta = self::buildDetailPanelInstance($modelParam, $formId, $name, $label, $props, $fieldId, $value);
                if ($panelMeta) {
                    $detailPanelInstances[] = $panelMeta;
                }
            }

            if (!empty($hasManyBlocks[$name])) {
                foreach ($hasManyBlocks[$name] as $blockHtml) {
                    $html .= $blockHtml;
                }
                unset($hasManyBlocks[$name]);
            }

            if ($taxConfig && !$taxBlockInserted && $taxBlockAfter === $name) {
                $blockHtml = TaxEngine::renderFormBlock($schema, $data, $formId, [
                    'taxableFieldId' => $taxableFieldId,
                    'totalFieldId' => $grandTotalFieldId,
                    'taxFieldId' => $taxTotalFieldId,
                    'taxSourceFieldId' => $taxSourceFieldId,
                    'taxSourceFieldName' => $taxSourceFieldName,
                    'taxPartyFieldId' => $taxPartyFieldId,
                    'taxPartyFieldName' => $taxPartyFieldName,
                    'taxDefaultsUrl' => $taxDefaultsUrl,
                ]);
                if ($blockHtml !== '') {
                    $html .= $blockHtml;
                    $taxBlockInserted = true;
                }
            }
        }
        if (!empty($hasManyBlocks['__end__'])) {
            foreach ($hasManyBlocks['__end__'] as $blockHtml) {
                $html .= $blockHtml;
            }
            unset($hasManyBlocks['__end__']);
        }
        if ($taxConfig && !$taxBlockInserted) {
            $blockHtml = TaxEngine::renderFormBlock($schema, $data, $formId, [
                'taxableFieldId' => $taxableFieldId,
                'totalFieldId' => $grandTotalFieldId,
                'taxFieldId' => $taxTotalFieldId,
                'taxSourceFieldId' => $taxSourceFieldId,
                'taxSourceFieldName' => $taxSourceFieldName,
                'taxPartyFieldId' => $taxPartyFieldId,
                'taxPartyFieldName' => $taxPartyFieldName,
                'taxDefaultsUrl' => $taxDefaultsUrl,
            ]);
            if ($blockHtml !== '') {
                $html .= $blockHtml;
            }
        }
        $approvalBlock = class_exists('ApprovalEngine') ? ApprovalEngine::renderFormBlock($schema, $data, $formId) : '';
        if ($approvalBlock !== '') {
            $html .= $approvalBlock;
        }
        $html .= '</div>';

        $html .= '<div class="d-flex justify-content-end gap-2 mt-4">';
        if (self::isQuickCreateContext()) {
            $html .= '<button type="button" class="btn btn-ghost-secondary" data-quick-create-cancel="true">Cancel</button>';
        } else {
            $html .= '<a href="?model=' . $modelEsc . '&action=index" class="btn btn-ghost-secondary">Cancel</a>';
        }
        $html .= '<button type="submit" class="btn btn-primary">' . ($isEdit ? 'Update Record' : 'Create Record') . '</button>';
        $html .= '</div>';

        $html .= '</form></div></div>';
        if (!empty($detailPanelInstances)) {
            $html .= self::renderDetailOffcanvas($detailPanelInstances, $detailOffcanvasId, $detailOffcanvasLabelId);
        }
        if ($hasAutofillFields) {
            $html .= self::buildAutofillScript($formId);
        }
        if (strtolower($modelParam) === 'hsn_sac') {
            $html .= self::buildHsnSacTaxRateDependencyScript($formId);
        }
        if (!empty($detailPanelInstances)) {
            $html .= self::buildDetailPanelScript($detailPanelInstances, $detailOffcanvasId);
        }
        return $html;
    }

    protected static function shouldSkipField(string $field, array $props = []): bool
    {
        if (array_key_exists('form', $props)) {
            return $props['form'] === false;
        }

        $skip = ['id', 'created', 'updated', 'createdby', 'updatedby', 'is_deleted', 'status'];
        return in_array($field, $skip, true);
    }

    protected static function requiresMultipart(array $fields): bool
    {
        foreach ($fields as $props) {
            $type = strtolower(is_array($props['type'] ?? '') ? $props['type'][0] : ($props['type'] ?? ''));
            $input = strtolower($props['input'] ?? '');
            if ($type === 'file' || $input === 'file') {
                return true;
            }
        }
        return false;
    }

    protected static function makeFieldId(string $formId, string $fieldName): string
    {
        return $formId . '_' . preg_replace('/[^a-z0-9_]+/i', '_', $fieldName);
    }

    protected static function resolveColumnClass(array $props): string
    {
        $default = (!empty($props['input']) && $props['input'] === 'textarea') ? 12 : 6;
        $width = (int) ($props['width'] ?? $default);
        $width = max(3, min(12, $width));
        return $width === 12 ? 'col-12' : 'col-12 col-md-' . $width;
    }

    protected static function buildControl(string $name, array $props, $value, string $fieldId, string $requiredAttr, string $label): string
    {
        $inputType = strtolower($props['input'] ?? '');
        $type = strtolower(is_array($props['type'] ?? '') ? $props['type'][0] : ($props['type'] ?? 'string'));
        $relationType = strtolower($props['relation'] ?? '');

        if ($relationType === 'hasmany') {
            if ($inputType === 'checkbox') {
                $options = self::getOptionsFromProps($props);
                return self::buildCheckboxGroup($name, $props, $value, $fieldId, $requiredAttr, $options);
            }
            $props['multiple'] = true;
            return self::buildSelectControl($name, $props, $value, $fieldId, $requiredAttr, $inputType ?: 'multiselect');
        }

        if ($inputType === 'select' || $inputType === 'multiselect' || $inputType === 'tags' || !empty($props['relation'])) {
            $control = self::buildSelectControl($name, $props, $value, $fieldId, $requiredAttr, $inputType);
            return self::maybeWrapWithQuickCreate($control, $name, $props, $label, $fieldId);
        }

        if ($inputType === 'checkbox' && !empty($props['options'])) {
            return self::buildCheckboxGroup($name, $props, $value, $fieldId, $requiredAttr);
        }

        if ($inputType === 'radio' && !empty($props['options'])) {
            return self::buildRadioGroup($name, $props, $value, $fieldId, $requiredAttr);
        }

        if ($inputType === 'textarea') {
            $rows = (int) ($props['rows'] ?? 4);
            $placeholder = htmlspecialchars($props['placeholder'] ?? $label, ENT_QUOTES);
            return '<textarea class="form-control" id="' . $fieldId . '" name="' . htmlspecialchars($name, ENT_QUOTES) . '" rows="' . max(3, $rows) . '" ' . $requiredAttr . ' placeholder="' . $placeholder . '">' . htmlspecialchars((string) $value) . '</textarea>';
        }

        if ($inputType === 'file' || $type === 'file') {
            $attributes = array_filter([$requiredAttr, self::buildFileAcceptAttribute($props)]);
            $attrString = empty($attributes) ? '' : ' ' . implode(' ', $attributes);
            $input = '<input type="file" class="form-control" id="' . $fieldId . '" name="' . htmlspecialchars($name, ENT_QUOTES) . '"' . $attrString . '>';
            if (!empty($value)) {
                $input .= '<div class="form-text">Current: ' . htmlspecialchars((string) $value) . '</div>';
            }
            $allowedList = self::parseAllowedExtensions($props);
            if (!empty($allowedList)) {
                $input .= '<div class="form-text">Allowed types: ' . htmlspecialchars(strtoupper(implode(', ', $allowedList)), ENT_QUOTES) . '</div>';
            }
            return $input;
        }

        if ($inputType === 'color' || $type === 'color') {
            return '<input type="color" class="form-control form-control-color w-100" id="' . $fieldId . '" name="' . htmlspecialchars($name, ENT_QUOTES) . '" value="' . htmlspecialchars((string) ($value ?: '#364574')) . '" ' . $requiredAttr . ' title="Choose color">';
        }

        if ($type === 'date' || $inputType === 'date') {
            $attrTokens = array_filter([$requiredAttr, self::buildAutofillAttributes($props)]);
            $attrString = empty($attrTokens) ? '' : ' ' . implode(' ', $attrTokens);
            return '<input type="date" class="form-control" data-provider="flatpickr" data-date-format="Y-m-d" id="' . $fieldId . '" name="' . htmlspecialchars($name, ENT_QUOTES) . '" value="' . htmlspecialchars((string) $value) . '"' . $attrString . ' placeholder="YYYY-MM-DD">';
        }

        if ($inputType === 'month') {
            return '<input type="month" class="form-control" id="' . $fieldId . '" name="' . htmlspecialchars($name, ENT_QUOTES) . '" value="' . htmlspecialchars((string) $value) . '" ' . $requiredAttr . ' placeholder="YYYY-MM">';
        }

        if ($type === 'datetime' || $type === 'timestamp' || $inputType === 'datetime') {
            return '<input type="text" class="form-control" data-provider="flatpickr" data-enable-time="true" data-date-format="Y-m-d H:i" id="' . $fieldId . '" name="' . htmlspecialchars($name, ENT_QUOTES) . '" value="' . htmlspecialchars((string) $value) . '" ' . $requiredAttr . ' placeholder="YYYY-MM-DD HH:MM">';
        }

        $format = strtolower($props['format'] ?? '');
        $input = 'text';
        if ($format === 'email') {
            $input = 'email';
        } elseif (in_array($type, ['int', 'integer', 'number'], true)) {
            $input = 'number';
        } elseif ($type === 'password' || $inputType === 'password') {
            $input = 'password';
        }

        $placeholder = htmlspecialchars($props['placeholder'] ?? $label, ENT_QUOTES);
        $extraAttrs = '';
        if (!empty($props['minlength'])) {
            $extraAttrs .= ' minlength="' . (int) $props['minlength'] . '"';
        }
        if (!empty($props['pattern'])) {
            $extraAttrs .= ' pattern="' . htmlspecialchars($props['pattern'], ENT_QUOTES) . '"';
        }
        if (!empty($props['title'])) {
            $extraAttrs .= ' title="' . htmlspecialchars($props['title'], ENT_QUOTES) . '"';
        }
        return '<input type="' . $input . '" class="form-control" id="' . $fieldId . '" name="' . htmlspecialchars($name, ENT_QUOTES) . '" value="' . htmlspecialchars((string) $value) . '" ' . $requiredAttr . $extraAttrs . ' placeholder="' . $placeholder . '">';
    }

    protected static function buildSelectControl(string $name, array $props, $value, string $fieldId, string $requiredAttr, string $inputType): string
    {
        $options = self::getOptionsFromProps($props);
        if (empty($options)) {
            return '<input type="text" class="form-control" id="' . $fieldId . '" name="' . htmlspecialchars($name, ENT_QUOTES) . '" value="' . htmlspecialchars((string) $value) . '">';
        }

        $isMultiple = !empty($props['multiple']) || $inputType === 'multiselect' || $inputType === 'tags';
        $nameAttr = htmlspecialchars($name, ENT_QUOTES) . ($isMultiple ? '[]' : '');
        $selectedValues = $isMultiple ? self::toArrayValue($value) : [(string) $value];
        $attributes = [];
        $attributes[] = 'id="' . $fieldId . '"';
        $attributes[] = 'name="' . $nameAttr . '"';
        if ($isMultiple) {
            $attributes[] = 'multiple';
        }
        if ($requiredAttr !== '') {
            $attributes[] = $requiredAttr;
        }
        if (self::allowsQuickCreate($props)) {
            $attributes[] = 'data-quick-choices="true"';
        } else {
            $attributes[] = 'data-choices';
        }
        if (!empty($props['search']) && $props['search'] === false) {
            $attributes[] = 'data-choices-search-false="true"';
        }
        if ($isMultiple) {
            $attributes[] = 'data-choices-removeItem="true"';
        }
        if ($inputType === 'tags') {
            $attributes[] = 'data-choices-create-sort="true"';
            $attributes[] = 'data-choices-text-unique-true="true"';
        }

        $html = '<select class="form-select" ' . implode(' ', $attributes) . '>';
        if (!$isMultiple) {
            $placeholder = htmlspecialchars($props['placeholder'] ?? 'Select ' . ($props['caption'] ?? $name), ENT_QUOTES);
            $html .= '<option value="">' . $placeholder . '</option>';
        }

        foreach ($options as $optionValue => $optionLabel) {
            if (is_array($optionLabel)) {
                $html .= '<optgroup label="' . htmlspecialchars($optionValue) . '">';
                foreach ($optionLabel as $subValue => $subLabel) {
                    $selected = in_array((string) $subValue, array_map('strval', $selectedValues), true) ? ' selected' : '';
                    $html .= '<option value="' . htmlspecialchars($subValue) . '"' . $selected . '>' . htmlspecialchars($subLabel) . '</option>';
                }
                $html .= '</optgroup>';
                continue;
            }
            $selected = in_array((string) $optionValue, array_map('strval', $selectedValues), true) ? ' selected' : '';
            $html .= '<option value="' . htmlspecialchars($optionValue) . '"' . $selected . '>' . htmlspecialchars($optionLabel) . '</option>';
        }

        $html .= '</select>';
        return $html;
    }

    protected static function buildCheckboxGroup(string $name, array $props, $value, string $fieldId, string $requiredAttr, ?array $optionsOverride = null): string
    {
        $options = $optionsOverride ?? self::getOptionsFromProps($props);
        $groupId = htmlspecialchars($fieldId . '_group', ENT_QUOTES);
        if (empty($options)) {
            return '<div class="d-flex flex-wrap gap-3" id="' . $groupId . '"></div>';
        }
        $selected = array_map('strval', self::toArrayValue($value));
        $html = '<div class="d-flex flex-wrap gap-3" id="' . $groupId . '">';
        $index = 0;
        foreach ($options as $optionValue => $optionLabel) {
            $currentId = $fieldId . '_' . $index++;
            $checked = in_array((string) $optionValue, $selected, true) ? ' checked' : '';
            $required = ($index === 1) ? $requiredAttr : '';
            $html .= '<div class="form-check">';
            $html .= '<input class="form-check-input" type="checkbox" id="' . $currentId . '" name="' . htmlspecialchars($name, ENT_QUOTES) . '[]" value="' . htmlspecialchars($optionValue) . '" ' . $required . $checked . '>';
            $html .= '<label class="form-check-label" for="' . $currentId . '">' . htmlspecialchars($optionLabel) . '</label>';
            $html .= '</div>';
        }
        $html .= '</div>';
        return $html;
    }

    protected static function buildRadioGroup(string $name, array $props, $value, string $fieldId, string $requiredAttr): string
    {
        $options = self::getOptionsFromProps($props);
        if (empty($options)) {
            return '';
        }
        $html = '<div class="d-flex flex-wrap gap-3">';
        $index = 0;
        foreach ($options as $optionValue => $optionLabel) {
            $currentId = $fieldId . '_' . $index++;
            $checked = ((string) $value === (string) $optionValue) ? ' checked' : '';
            $html .= '<div class="form-check">';
            $html .= '<input class="form-check-input" type="radio" id="' . $currentId . '" name="' . htmlspecialchars($name, ENT_QUOTES) . '" value="' . htmlspecialchars($optionValue) . '" ' . $requiredAttr . $checked . '>';
            $html .= '<label class="form-check-label" for="' . $currentId . '">' . htmlspecialchars($optionLabel) . '</label>';
            $html .= '</div>';
        }
        $html .= '</div>';
        return $html;
    }

    protected static function getOptionsFromProps(array $props): array
    {
        if (!empty($props['relation']) && in_array($props['relation'], ['belongsTo', 'hasMany'], true) && !empty($props['model'])) {
            return self::loadRelationOptions($props);
        }
        $options = $props['options'] ?? [];
        if (empty($options) || !is_array($options)) {
            return [];
        }
        $result = [];
        foreach ($options as $key => $opt) {
            if (is_array($opt)) {
                if (isset($opt['group']) && is_array($opt['items'] ?? null)) {
                    $groupLabel = $opt['group'];
                    $result[$groupLabel] = [];
                    foreach ($opt['items'] as $item) {
                        if (is_array($item)) {
                            $itemValue = $item['value'] ?? ($item['label'] ?? $key);
                            $itemLabel = $item['label'] ?? $itemValue;
                        } else {
                            $itemValue = $item;
                            $itemLabel = $item;
                        }
                        $result[$groupLabel][$itemValue] = $itemLabel;
                    }
                    continue;
                }
                $value = $opt['value'] ?? $key;
                $label = $opt['label'] ?? $value;
            } else {
                $value = $opt;
                $label = $opt;
            }
            $result[$value] = $label;
        }
        return $result;
    }

    protected static function loadRelationOptions(array $props): array
    {
        static $cache = [];
        $table = $props['model'] ?? '';
        if ($table === '') {
            return [];
        }

        if (!self::relationTableExists($table)) {
            return [];
        }

        $optionTextRaw = (string) ($props['option_text'] ?? '');
        $valueColumn = trim((string) ($props['option_value'] ?? 'id'));
        if ($valueColumn === '' || !preg_match('/^[a-zA-Z0-9_]+$/', $valueColumn) || !self::relationHasColumn($table, $valueColumn)) {
            $valueColumn = 'id';
        }
        $activeOrgId = self::resolveActiveOrgId();
        $cacheKey = strtolower($table) . '|' . strtolower($valueColumn) . '|' . strtolower($optionTextRaw) . '|' . ($activeOrgId ?? '0');
        if (isset($cache[$cacheKey])) {
            return $cache[$cacheKey];
        }

        require_once __DIR__ . '/Database.php';
        $pdo = Database::getInstance()->getConnection();
        $labelColumns = self::resolveRelationLabelColumnsList($table, $optionTextRaw);
        $columnsToSelect = array_unique(array_merge([$valueColumn], $labelColumns));

        $conditions = [];
        $params = [];
        if (self::relationHasColumn($table, 'is_deleted')) {
            $conditions[] = '(is_deleted = 0 OR is_deleted IS NULL)';
        }
        if (self::relationHasColumn($table, 'status')) {
            $conditions[] = '(status = 1 OR status IS NULL)';
        }
        if (self::relationHasColumn($table, 'org_id')) {
            if ($activeOrgId !== null) {
                $conditions[] = '(`org_id` = :__relationOrgId OR `org_id` IS NULL OR `org_id` = 0)';
                $params['__relationOrgId'] = $activeOrgId;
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
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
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

    protected static function resolveActiveOrgId(): ?int
    {
        if (!isset($_SESSION)) {
            return null;
        }
        $candidates = [
            $_GET['org_id'] ?? null,
            $_POST['org_id'] ?? null,
        ];
        if (!empty($_SESSION['active_org']['id'])) {
            $candidates[] = $_SESSION['active_org']['id'];
        }
        if (!empty($_SESSION['active_org_id'])) {
            $candidates[] = $_SESSION['active_org_id'];
        }
        if (!empty($_SESSION['user']['org_id'])) {
            $candidates[] = $_SESSION['user']['org_id'];
        }
        foreach ($candidates as $candidate) {
            $id = (int) $candidate;
            if ($id > 0) {
                return $id;
            }
        }
        return null;
    }

    protected static function toArrayValue($value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if ($value === null || $value === '') {
            return [];
        }
        if (is_string($value) && strpos($value, ',') !== false) {
            return array_map('trim', explode(',', $value));
        }
        return [$value];
    }

    protected static function isSwitchField(array $props): bool
    {
        return (($props['input'] ?? '') === 'switch');
    }

    protected static function renderSwitchField(string $name, string $label, string $fieldId, $value, string $requiredAttr, string $helpText): string
    {
        $checked = !empty($value) ? ' checked' : '';
        $html = '<div class="form-check form-switch form-switch-lg">';
        $html .= '<input type="hidden" name="' . htmlspecialchars($name, ENT_QUOTES) . '" value="0">';
        $html .= '<input class="form-check-input" type="checkbox" role="switch" id="' . $fieldId . '" name="' . htmlspecialchars($name, ENT_QUOTES) . '" value="1" ' . $requiredAttr . $checked . '>';
        $html .= '<label class="form-check-label" for="' . $fieldId . '">' . htmlspecialchars($label) . '</label>';
        if (!empty($helpText)) {
            $html .= '<div class="form-text">' . htmlspecialchars($helpText) . '</div>';
        }
        $html .= '</div>';
        return $html;
    }

    protected static function buildActionQueryString(): string
    {
        $allowed = ['layout', 'quickCreate', 'quickField', 'quickLabel'];
        $params = [];
        foreach ($allowed as $key) {
            if (isset($_GET[$key]) && $_GET[$key] !== '') {
                $params[$key] = $_GET[$key];
            }
        }
        return empty($params) ? '' : http_build_query($params);
    }

    protected static function isQuickCreateContext(): bool
    {
        return (isset($_GET['quickCreate']) && $_GET['quickCreate'] === '1')
            || (isset($_POST['quick_create']) && $_POST['quick_create'] === '1');
    }

    protected static function buildQuickCreateHiddenFields(): string
    {
        if (!self::isQuickCreateContext()) {
            return '';
        }
        $fields = ['quick_create' => '1'];
        if (isset($_GET['quickField'])) {
            $fields['quick_field'] = $_GET['quickField'];
        }
        if (isset($_GET['quickLabel'])) {
            $fields['quick_label'] = $_GET['quickLabel'];
        }
        $html = '';
        foreach ($fields as $name => $value) {
            $html .= '<input type="hidden" name="' . htmlspecialchars($name, ENT_QUOTES) . '" value="' . htmlspecialchars((string) $value, ENT_QUOTES) . '">';
        }
        return $html;
    }

    protected static function allowsQuickCreate(array $props): bool
    {
        $relation = strtolower($props['relation'] ?? '');
        return $relation === 'belongsto' && !empty($props['model']) && !empty($props['quick_create']);
    }

    protected static function maybeWrapWithQuickCreate(string $control, string $fieldName, array $props, string $label, string $fieldId): string
    {
        if (!self::allowsQuickCreate($props)) {
            return $control;
        }
        $quickUrl = self::buildQuickCreateUrl($props, $fieldName, $label);
        if ($quickUrl === '') {
            return $control;
        }
        $buttonLabel = $props['quick_create_label'] ?? ('Add ' . $label);
        $button = '<button type="button" class="btn btn-outline-secondary quick-create-trigger" data-quick-create-trigger="true"'
            . ' data-quick-url="' . htmlspecialchars($quickUrl, ENT_QUOTES) . '"'
            . ' data-target-field="' . htmlspecialchars($fieldName, ENT_QUOTES) . '"'
            . ' data-target-select="' . htmlspecialchars($fieldId, ENT_QUOTES) . '"'
            . ' title="' . htmlspecialchars($buttonLabel, ENT_QUOTES) . '">'
            . '<i class="bi bi-plus-circle"></i><span class="d-none d-sm-inline ms-2">' . htmlspecialchars($buttonLabel, ENT_QUOTES) . '</span>'
            . '</button>';

        return '<div class="input-group quick-create-group">' . $control . $button . '</div>';
    }

    protected static function buildQuickCreateUrl(array $props, string $fieldName, string $label): string
    {
        $model = $props['model'] ?? '';
        if ($model === '') {
            return '';
        }
        $base = '?model=' . rawurlencode($model) . '&action=create';
        $params = [
            'layout' => 'modal',
            'modal' => 1,
            'quickCreate' => 1,
            'quickField' => $fieldName,
            'quickLabel' => $label,
        ];
        return $base . '&' . http_build_query($params);
    }

    protected static function parseAllowedExtensions(array $props): array
    {
        $raw = $props['allowed_extensions'] ?? $props['allowed_types'] ?? null;
        if ($raw === null) {
            return [];
        }
        if (is_string($raw)) {
            $raw = preg_split('/[\s,]+/', $raw);
        }
        if (!is_array($raw)) {
            return [];
        }
        $result = [];
        foreach ($raw as $token) {
            if (!is_string($token)) {
                continue;
            }
            $token = trim(strtolower($token));
            if ($token === '') {
                continue;
            }
            if (strpos($token, '/') === false) {
                $token = ltrim($token, '.');
            }
            if ($token === '') {
                continue;
            }
            $result[$token] = true;
        }
        return array_keys($result);
    }

    protected static function buildFileAcceptAttribute(array $props): string
    {
        $allowed = self::parseAllowedExtensions($props);
        $acceptValues = [];
        foreach ($allowed as $token) {
            if ($token === '*/*') {
                $acceptValues = [];
                break;
            }
            if (strpos($token, '/') !== false) {
                $acceptValues[$token] = strtolower($token);
                continue;
            }
            $extension = '.' . strtolower(ltrim($token, '.'));
            $acceptValues[$extension] = $extension;
        }
        if (empty($acceptValues)) {
            if (!empty($props['accept']) && is_string($props['accept'])) {
                return 'accept="' . htmlspecialchars($props['accept'], ENT_QUOTES) . '"';
            }
            return '';
        }
        return 'accept="' . htmlspecialchars(implode(',', array_values($acceptValues)), ENT_QUOTES) . '"';
    }

    protected static function resolveDefaultValue(string $field, array $props)
    {
        if ($field === 'org_id') {
            $orgId = self::activeOrganisationId();
            if ($orgId !== null) {
                return $orgId;
            }
        }
        if (array_key_exists('default', $props)) {
            $value = $props['default'];
            if ($value !== '' && $value !== null) {
                return $value;
            }
        }
        $dynamic = self::computeDynamicDefault($props);
        return $dynamic !== null ? $dynamic : '';
    }

    protected static function computeDynamicDefault(array $props): ?string
    {
        if (!empty($props['default_today'])) {
            return date('Y-m-d');
        }
        if (!empty($props['default_now'])) {
            return date('Y-m-d H:i');
        }
        return null;
    }

    protected static function activeOrganisationId(): ?int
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

    protected static function fieldHasAutofillDirective(array $props): bool
    {
        return !empty($props['default_from_field']);
    }

    protected static function buildAutofillAttributes(array $props): string
    {
        if (empty($props['default_from_field'])) {
            return '';
        }
        $attrs = [];
        $attrs[] = 'data-autofill-from="' . htmlspecialchars((string) $props['default_from_field'], ENT_QUOTES) . '"';
        $offset = (int) ($props['default_offset_days'] ?? 0);
        $attrs[] = 'data-autofill-offset="' . $offset . '"';
        return implode(' ', $attrs);
    }

    protected static function buildAutofillScript(string $formId): string
    {
        $formIdAttr = htmlspecialchars($formId, ENT_QUOTES);
        return <<<HTML
<script>
(function() {
    const form = document.getElementById('$formIdAttr');
    if (!form) {
        return;
    }
    const targets = form.querySelectorAll('[data-autofill-from]');
    if (!targets.length) {
        return;
    }
    const parseDate = (value) => {
        if (!value) {
            return null;
        }
        const parts = value.split('-').map(Number);
        if (parts.length !== 3 || parts.some(Number.isNaN)) {
            return null;
        }
        return new Date(Date.UTC(parts[0], parts[1] - 1, parts[2]));
    };
    const formatDate = (date) => {
        const year = date.getUTCFullYear();
        const month = String(date.getUTCMonth() + 1).padStart(2, '0');
        const day = String(date.getUTCDate()).padStart(2, '0');
        return year + '-' + month + '-' + day;
    };
    const todayUtc = () => {
        const now = new Date();
        return new Date(Date.UTC(now.getUTCFullYear(), now.getUTCMonth(), now.getUTCDate()));
    };
    const escapeName = (name) => name.replace(/"/g, '\\"');
    targets.forEach((target) => {
        const sourceName = target.getAttribute('data-autofill-from');
        if (!sourceName) {
            return;
        }
        const offset = parseInt(target.getAttribute('data-autofill-offset') || '0', 10);
        const source = form.querySelector('[name="' + escapeName(sourceName) + '"]');
        if (!source && sourceName !== 'created') {
            return;
        }
        const applyValue = () => {
            const sourceDate = source
                ? parseDate(source.value)
                : (sourceName === 'created' ? todayUtc() : null);
            if (!sourceDate) {
                return;
            }
            sourceDate.setUTCDate(sourceDate.getUTCDate() + offset);
            target.value = formatDate(sourceDate);
            target.dispatchEvent(new Event('change', { bubbles: true }));
        };
        if (!target.value) {
            applyValue();
        } else {
            target.dataset.userModified = '1';
        }
        const syncHandler = () => {
            if (target.dataset.userModified === '1') {
                return;
            }
            applyValue();
        };
        if (source) {
            source.addEventListener('change', syncHandler);
            source.addEventListener('input', syncHandler);
        }
        target.addEventListener('input', () => {
            if (target.value === '') {
                delete target.dataset.userModified;
                return;
            }
            target.dataset.userModified = '1';
        });
    });
})();
</script>
HTML;
    }

    protected static function buildHsnSacTaxRateDependencyScript(string $formId): string
    {
        $optionsUrl = '?model=hsn_sac&action=relationOptions&field=tax_rate_ids&filter_column=tax_master_id';
        $formIdJs = json_encode($formId, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $formIdPrefixJs = json_encode($formId . '_', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $optionsUrlJs = json_encode($optionsUrl, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return <<<HTML
<script>
(function() {
    const form = document.getElementById($formIdJs);
    const idPrefix = $formIdPrefixJs;
    if (!form || form.dataset.hsnTaxRateFilterReady === '1') {
        return;
    }
    form.dataset.hsnTaxRateFilterReady = '1';

    const escapeHtml = (value) => String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');

    function getSelectedValues(fieldName) {
        const selected = [];
        form.querySelectorAll('input[name="' + fieldName + '[]"]:checked').forEach(function(input) {
            if (input.value !== '') {
                selected.push(String(input.value));
            }
        });
        return selected;
    }

    function getGroupContainer(fieldName) {
        const direct = document.getElementById(idPrefix + fieldName + '_group');
        if (direct) {
            return direct;
        }
        const firstInput = form.querySelector('input[name="' + fieldName + '[]"]');
        if (!firstInput) {
            return null;
        }
        const group = firstInput.closest('.form-group');
        if (!group) {
            return null;
        }
        return group.querySelector('.d-flex.flex-wrap.gap-3');
    }

    function setInfoMessage(container, message) {
        if (!container) {
            return;
        }
        container.innerHTML = '<span class="text-muted fs-sm">' + escapeHtml(message) + '</span>';
    }

    function renderCheckboxes(container, fieldName, options, selectedValues) {
        if (!container) {
            return;
        }
        const selectedSet = new Set((selectedValues || []).map(String));
        const html = [];
        options.forEach(function(option, index) {
            const value = String((option && option.value) || '');
            const label = String((option && option.label) || value);
            const id = idPrefix + fieldName + '_dynamic_' + index;
            const checked = selectedSet.has(value) ? ' checked' : '';
            html.push('<div class="form-check">'
                + '<input class="form-check-input" type="checkbox" id="' + escapeHtml(id) + '" name="' + escapeHtml(fieldName) + '[]" value="' + escapeHtml(value) + '"' + checked + '>'
                + '<label class="form-check-label" for="' + escapeHtml(id) + '">' + escapeHtml(label) + '</label>'
                + '</div>');
        });
        container.innerHTML = html.join('');
    }

    function loadFilteredTaxRates() {
        const masterIds = getSelectedValues('tax_master_ids');
        const intraContainer = getGroupContainer('tax_rate_ids');
        const interContainer = getGroupContainer('tax_rate_ids_interstate');
        const existingIntra = getSelectedValues('tax_rate_ids');
        const existingInter = getSelectedValues('tax_rate_ids_interstate');

        if (!intraContainer || !interContainer) {
            return;
        }

        if (!masterIds.length) {
            setInfoMessage(intraContainer, 'Select Applicable Taxes first.');
            setInfoMessage(interContainer, 'Select Applicable Taxes first.');
            return;
        }

        const url = new URL($optionsUrlJs, window.location.href);
        masterIds.forEach(function(id) {
            url.searchParams.append('filter_values[]', id);
        });

        fetch(url.toString(), {
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            }
        })
        .then(function(response) { return response.json(); })
        .then(function(payload) {
            if (payload && payload.success === false) {
                const message = payload.message || 'Unable to load tax rates right now.';
                setInfoMessage(intraContainer, message);
                setInfoMessage(interContainer, message);
                return;
            }
            const options = Array.isArray(payload && payload.options) ? payload.options : [];
            if (!options.length) {
                setInfoMessage(intraContainer, 'No tax rates found for selected taxes.');
                setInfoMessage(interContainer, 'No tax rates found for selected taxes.');
                return;
            }
            renderCheckboxes(intraContainer, 'tax_rate_ids', options, existingIntra);
            renderCheckboxes(interContainer, 'tax_rate_ids_interstate', options, existingInter);
        })
        .catch(function() {
            setInfoMessage(intraContainer, 'Unable to load tax rates right now.');
            setInfoMessage(interContainer, 'Unable to load tax rates right now.');
        });
    }

    form.addEventListener('change', function(event) {
        const target = event.target;
        if (!target || target.name !== 'tax_master_ids[]') {
            return;
        }
        loadFilteredTaxRates();
    });

    loadFilteredTaxRates();
})();
</script>
HTML;
    }

    protected static function schemaHasDetailPanels(array $fields): bool
    {
        foreach ($fields as $field => $props) {
            if (self::shouldSkipField((string) $field, is_array($props) ? $props : [])) {
                continue;
            }
            if (is_array($props) && self::fieldHasDetailPanel($props)) {
                return true;
            }
        }
        return false;
    }

    protected static function fieldHasDetailPanel(array $props): bool
    {
        $panelConfig = $props['detail_panel'] ?? null;
        if ($panelConfig === null || $panelConfig === false) {
            return false;
        }
        if (is_array($panelConfig) && array_key_exists('enabled', $panelConfig) && $panelConfig['enabled'] === false) {
            return false;
        }
        $relation = strtolower($props['relation'] ?? '');
        return $relation === 'belongsto' && !empty($props['model']);
    }

    protected static function buildDetailPanelInstance(string $modelParam, string $formId, string $fieldName, string $label, array $props, string $fieldId, $value): ?array
    {
        if (!self::fieldHasDetailPanel($props)) {
            return null;
        }
        $relationModel = (string) ($props['model'] ?? '');
        $relationSchema = self::loadSchemaDefinition($relationModel);
        if (!$relationSchema || empty($relationSchema['fields'])) {
            return null;
        }
        $config = $props['detail_panel'];
        if ($config === true) {
            $config = [];
        }
        if (!is_array($config)) {
            $config = [];
        }
        $panelId = $formId . '_detail_' . preg_replace('/[^a-z0-9_]+/i', '_', $fieldName);
        $fieldsMeta = self::resolveDetailPanelFields($config, $relationSchema);
        $title = $config['title'] ?? ($label . ' details');
        $emptyCopy = $config['empty_copy'] ?? ('Select ' . strtolower($label) . ' to preview details.');
        $badge = $config['badge'] ?? ($relationSchema['caption'] ?? ucfirst(str_replace('_', ' ', $relationModel)));
        $initialValue = is_scalar($value) ? (int) $value : 0;
        $record = $initialValue > 0 ? self::fetchDetailPanelRecord($relationSchema, $initialValue) : null;
        return [
            'field' => $fieldName,
            'field_id' => $fieldId,
            'panel_id' => $panelId,
            'title' => $title,
            'badge' => $badge,
            'empty_copy' => $emptyCopy,
            'request_url' => '?model=' . rawurlencode($modelParam) . '&action=relationDetails&field=' . rawurlencode($fieldName),
            'fields' => $fieldsMeta,
            'record' => $record,
        ];
    }

    protected static function resolveDetailPanelFields(array $config, array $relationSchema): array
    {
        $fields = [];
        $requested = $config['fields'] ?? [];
        if (is_array($requested) && !empty($requested)) {
            foreach ($requested as $key => $entry) {
                if (is_array($entry)) {
                    $field = (string) ($entry['field'] ?? $key ?? '');
                    $label = $entry['label'] ?? ($relationSchema['fields'][$field]['caption'] ?? ucfirst(str_replace('_', ' ', $field)));
                } else {
                    $field = is_string($entry) ? $entry : (string) $key;
                    $label = $relationSchema['fields'][$field]['caption'] ?? ucfirst(str_replace('_', ' ', $field));
                }
                if ($field === '' || empty($relationSchema['fields'][$field])) {
                    continue;
                }
                $fields[] = ['field' => $field, 'label' => $label];
            }
        }
        if (empty($fields)) {
            foreach ($relationSchema['fields'] as $name => $props) {
                if (in_array($name, ['id', 'is_deleted', 'status', 'created', 'updated', 'createdby', 'updatedby'], true)) {
                    continue;
                }
                $fields[] = [
                    'field' => $name,
                    'label' => $props['caption'] ?? ucfirst(str_replace('_', ' ', $name)),
                ];
                if (count($fields) >= 6) {
                    break;
                }
            }
        }
        if (empty($fields) && isset($relationSchema['fields']['id'])) {
            $fields[] = ['field' => 'id', 'label' => 'ID'];
        }
        return $fields;
    }

    protected static function renderDetailOffcanvas(array $panels, string $offcanvasId, string $labelId): string
    {
        if (empty($panels) || $offcanvasId === '') {
            return '';
        }
        $offcanvasAttr = htmlspecialchars($offcanvasId, ENT_QUOTES);
        $labelAttr = htmlspecialchars($labelId, ENT_QUOTES);
        $html = '<div class="offcanvas offcanvas-end" tabindex="-1" id="' . $offcanvasAttr . '" aria-labelledby="' . $labelAttr . '">';
        $html .= '<div class="offcanvas-header border-bottom">';
        $html .= '<h5 class="offcanvas-title" id="' . $labelAttr . '">Linked Records</h5>';
        $html .= '<button type="button" class="btn-close text-reset" data-bs-dismiss="offcanvas" aria-label="Close"></button>';
        $html .= '</div>';
        $html .= '<div class="offcanvas-body p-0 overflow-hidden">';
        $html .= '<div data-simplebar style="height: calc(100vh - 112px);">';
        $html .= '<div class="p-4">';
        $html .= self::renderDetailPanelStack($panels);
        $html .= '</div>';
        $html .= '</div>';
        $html .= '</div>';
        $html .= '<div class="offcanvas-footer border-top p-3 text-center">';
        $html .= '<span class="text-muted fs-sm">Select a related record to preview its details here.</span>';
        $html .= '</div>';
        $html .= '</div>';
        return $html;
    }

    protected static function renderDetailPanelStack(array $panels): string
    {
        if (empty($panels)) {
            return '<div class="card border-0 shadow-sm"><div class="card-body text-muted">No linked records configured.</div></div>';
        }
        $html = '<div class="detail-panel-stack d-flex flex-column gap-3">';
        foreach ($panels as $panel) {
            $html .= self::renderDetailPanelCard($panel);
        }
        $html .= '</div>';
        return $html;
    }

    protected static function renderDetailPanelCard(array $panel): string
    {
        $panelId = htmlspecialchars($panel['panel_id'], ENT_QUOTES);
        $title = htmlspecialchars($panel['title'], ENT_QUOTES);
        $badge = htmlspecialchars($panel['badge'] ?? '', ENT_QUOTES);
        $hasRecord = !empty($panel['record']);
        $bodyClasses = 'detail-panel-body' . ($hasRecord ? '' : ' d-none');
        $emptyClasses = 'detail-panel-empty text-muted' . ($hasRecord ? ' d-none' : '');
        $bodyContent = $hasRecord ? self::renderDetailPanelRows($panel, $panel['record']) : '';
        $emptyCopy = htmlspecialchars($panel['empty_copy'], ENT_QUOTES);
        $html = '<div class="card border-0 shadow-sm relation-detail-card" id="' . $panelId . '">';
        $html .= '<div class="card-header d-flex align-items-center justify-content-between">';
        $html .= '<div><p class="fs-xs text-uppercase text-muted mb-1">Linked record</p><h5 class="card-title mb-0">' . $title . '</h5></div>';
        if ($badge !== '') {
            $html .= '<span class="badge bg-dark-subtle text-dark">' . $badge . '</span>';
        }
        $html .= '</div>';
        $html .= '<div class="card-body">';
        $html .= '<div class="detail-panel-loading d-none mb-3" data-detail-loading><div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div><span class="text-muted">Loading details...</span></div>';
        $html .= '<div class="alert alert-danger d-none mb-3" data-detail-error></div>';
        $html .= '<div class="' . $emptyClasses . '" data-detail-empty>' . $emptyCopy . '</div>';
        $html .= '<div class="' . $bodyClasses . '" data-detail-body>' . $bodyContent . '</div>';
        $html .= '</div></div>';
        return $html;
    }

    protected static function renderDetailPanelRows(array $panel, array $record): string
    {
        if (empty($record)) {
            return '';
        }
        $html = '<div class="detail-panel-fields">';
        foreach ($panel['fields'] as $meta) {
            $field = $meta['field'];
            $label = htmlspecialchars($meta['label'] ?? $field, ENT_QUOTES);
            $value = self::formatDetailPanelValue($record[$field] ?? null);
            $html .= '<div class="mb-3">';
            $html .= '<div class="text-muted text-uppercase fs-xxs">' . $label . '</div>';
            $html .= '<div class="fw-semibold">' . $value . '</div>';
            $html .= '</div>';
        }
        $html .= '</div>';
        return $html;
    }

    protected static function formatDetailPanelValue($value): string
    {
        if ($value === null || $value === '') {
            return '<span class="text-muted">Not provided</span>';
        }
        if (is_array($value)) {
            $value = implode(', ', array_values(array_filter(array_map('trim', $value), 'strlen')));
        }
        $encoded = htmlspecialchars((string) $value, ENT_QUOTES);
        return nl2br($encoded);
    }

    protected static function fetchDetailPanelRecord(array $relationSchema, int $id): ?array
    {
        if ($id <= 0 || empty($relationSchema['table'])) {
            return null;
        }
        require_once __DIR__ . '/Database.php';
        $pdo = Database::getInstance()->getConnection();
        $conditions = ['id = :id'];
        if (isset($relationSchema['fields']['is_deleted'])) {
            $conditions[] = '(is_deleted = 0 OR is_deleted IS NULL)';
        }
        $sql = 'SELECT * FROM `' . $relationSchema['table'] . '` WHERE ' . implode(' AND ', $conditions) . ' LIMIT 1';
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    protected static function buildDetailPanelScript(array $panels, string $offcanvasId = ''): string
    {
        if (empty($panels)) {
            return '';
        }
        $payload = array_map(static function (array $panel) {
            return [
                'fieldId' => $panel['field_id'],
                'panelId' => $panel['panel_id'],
                'requestUrl' => $panel['request_url'],
                'fields' => $panel['fields'],
            ];
        }, $panels);
        $configJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $offcanvasJson = json_encode($offcanvasId, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return <<<HTML
<script>
(function() {
    const panels = $configJson;
    const offcanvasId = $offcanvasJson;
    if (!panels.length) {
        return;
    }
    const nextFrame = (typeof window !== 'undefined' && typeof window.requestAnimationFrame === 'function')
        ? window.requestAnimationFrame.bind(window)
        : function(callback) {
            return window.setTimeout(callback, 16);
        };
    const ensureOffcanvasVisible = () => {
        if (!offcanvasId) {
            return;
        }
        const canvasEl = document.getElementById(offcanvasId);
        if (!canvasEl) {
            return;
        }
        if (typeof bootstrap !== 'undefined' && bootstrap.Offcanvas) {
            const instance = bootstrap.Offcanvas.getOrCreateInstance(canvasEl);
            instance.show();
        } else {
            canvasEl.classList.add('show');
            canvasEl.classList.add('offcanvas-end');
            canvasEl.style.visibility = 'visible';
            canvasEl.style.position = 'fixed';
            canvasEl.style.top = '0';
            canvasEl.style.right = '0';
            canvasEl.style.height = '100vh';
        }
    };
    const escapeHtml = (value) => {
        return String(value || '').replace(/[&<>"']/g, function(char) {
            switch (char) {
                case '&': return '&amp;';
                case '<': return '&lt;';
                case '>': return '&gt;';
                case '"': return '&quot;';
                case "'": return '&#39;';
                default: return char;
            }
        });
    };
    const formatValue = (value) => {
        if (value === null || value === undefined || value === '') {
            return '<span class="text-muted">Not provided</span>';
        }
        if (Array.isArray(value)) {
            value = value.filter(Boolean).join(', ');
        }
        return escapeHtml(String(value)).replace(/\n/g, '<br>');
    };
    panels.forEach(function(panel) {
        const control = document.getElementById(panel.fieldId);
        const card = document.getElementById(panel.panelId);
        if (!control || !card) {
            return;
        }
        if (control.dataset.detailPanelInit === '1') {
            return;
        }
        control.dataset.detailPanelInit = '1';
        const body = card.querySelector('[data-detail-body]');
        const empty = card.querySelector('[data-detail-empty]');
        const error = card.querySelector('[data-detail-error]');
        const loading = card.querySelector('[data-detail-loading]');
        const setState = (state) => {
            if (loading) {
                loading.classList.toggle('d-none', state !== 'loading');
            }
            if (error) {
                error.classList.toggle('d-none', state !== 'error');
            }
            if (body) {
                body.classList.toggle('d-none', state !== 'ready');
            }
            if (empty) {
                empty.classList.toggle('d-none', state !== 'empty');
            }
        };
        const renderRecord = (record) => {
            if (!body || !record) {
                return;
            }
            let markup = '';
            panel.fields.forEach(function(meta) {
                const label = escapeHtml(meta.label || meta.field);
                const raw = record[meta.field];
                markup += '<div class="mb-3"><div class="text-muted text-uppercase fs-xxs">' + label + '</div><div class="fw-semibold">' + formatValue(raw) + '</div></div>';
            });
            body.innerHTML = markup;
        };
        const showError = (message) => {
            if (error) {
                error.textContent = message || 'Unable to load details.';
            }
            setState('error');
        };
        const showRecord = (record) => {
            if (!record) {
                setState('empty');
                return;
            }
            renderRecord(record);
            setState('ready');
            ensureOffcanvasVisible();
        };
        let lastObservedValue = control.value;
        let lastHandledValue = null;
        const handleChange = () => {
            const rawValue = control.value;
            const normalizedValue = rawValue === null || rawValue === undefined ? '' : String(rawValue).trim();
            if (normalizedValue === lastHandledValue) {
                return;
            }
            lastHandledValue = normalizedValue;
            const recordId = parseInt(normalizedValue, 10);
            if (!recordId) {
                setState('empty');
                return;
            }
            setState('loading');
            ensureOffcanvasVisible();
            fetch(panel.requestUrl + '&id=' + encodeURIComponent(recordId), { headers: { 'Accept': 'application/json' } })
                .then((resp) => resp.ok ? resp.json() : Promise.reject())
                .then((payload) => {
                    if (!payload || !payload.success) {
                        showError(payload && payload.message ? payload.message : 'Unable to load details.');
                        return;
                    }
                    showRecord(payload.record || null);
                })
                .catch(() => {
                    showError('Unable to load details.');
                });
        };
        if (body && body.innerHTML.trim() !== '') {
            setState('ready');
        } else {
            setState('empty');
        }
        const scheduleHandle = () => {
            nextFrame(handleChange);
        };
        ['change', 'input'].forEach((evt) => control.addEventListener(evt, scheduleHandle));
        ['choice', 'addItem', 'removeItem'].forEach((evt) => {
            control.addEventListener(evt, scheduleHandle);
        });
        const monitorProgrammaticChanges = () => {
            const currentValue = control.value;
            if (currentValue !== lastObservedValue) {
                lastObservedValue = currentValue;
                scheduleHandle();
            }
            nextFrame(monitorProgrammaticChanges);
        };
        monitorProgrammaticChanges();
        if (control.value) {
            handleChange();
        }
    });
    if (offcanvasId) {
        document.querySelectorAll('[data-detail-offcanvas-toggle="' + offcanvasId.replace(/"/g, '\"') + '"]').forEach(function(btn) {
            btn.addEventListener('click', function() {
                ensureOffcanvasVisible();
            });
        });
    }
})();
</script>
HTML;
    }

    protected static function resolveRelationLabelColumnsList(string $table, string $optionText = ''): array
    {
        $custom = self::filterRequestedRelationColumns($table, $optionText);
        if (!empty($custom)) {
            return $custom;
        }
        return [self::resolveRelationLabelColumn($table)];
    }

    protected static function filterRequestedRelationColumns(string $table, string $optionText): array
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
            if (!self::relationHasColumn($table, $column)) {
                continue;
            }
            $valid[] = $column;
        }
        return $valid;
    }

    protected static function resolveRelationLabelColumn(string $table): string
    {
        static $cache = [];
        if (isset($cache[$table])) {
            return $cache[$table];
        }

        if (!self::relationTableExists($table)) {
            return $cache[$table] = 'id';
        }

        require_once __DIR__ . '/Database.php';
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
            if ($column['Field'] === 'id') {
                continue;
            }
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

    protected static function relationHasColumn(string $table, string $column): bool
    {
        static $cache = [];
        $key = $table . ':' . $column;
        if (isset($cache[$key])) {
            return $cache[$key];
        }

        if (!self::relationTableExists($table)) {
            return $cache[$key] = false;
        }

        require_once __DIR__ . '/Database.php';
        $pdo = Database::getInstance()->getConnection();
        $stmt = $pdo->prepare('SHOW COLUMNS FROM `' . $table . '` LIKE :column');
        $stmt->execute(['column' => $column]);
        return $cache[$key] = (bool) $stmt->fetch();
    }

    protected static function relationTableExists(string $table): bool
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

    protected static function buildHasManyBlocks(array $schema, array $data, string $formId): array
    {
        if (empty($schema['has_many']) || !is_array($schema['has_many'])) {
            return [];
        }
        $blocks = [];
        foreach ($schema['has_many'] as $key => $config) {
            $blockHtml = self::renderHasManyBlock((string) $key, $config, $schema, $data, $formId);
            if ($blockHtml === '') {
                continue;
            }
            $afterField = $config['after_field'] ?? '__end__';
            if (!isset($blocks[$afterField])) {
                $blocks[$afterField] = [];
            }
            $blocks[$afterField][] = $blockHtml;
        }
        return $blocks;
    }

    protected static function renderHasManyBlock(string $key, array $config, array $parentSchema, array $parentData, string $formId): string
    {
        $childModel = $config['model'] ?? $key;
        $childSchema = self::loadSchemaDefinition($childModel);
        if (empty($childSchema['fields']) || empty($childSchema['table'])) {
            return '';
        }
        $foreignKey = $config['foreign_key'] ?? (($parentSchema['table'] ?? $parentSchema['module'] ?? 'parent') . '_id');
        $parentId = isset($parentData['id']) ? (int) $parentData['id'] : null;
        $existingRows = self::fetchHasManyRows($childSchema, $foreignKey, $parentId);
        $rows = array_values($existingRows);
        $minRows = max(0, (int) ($config['min_rows'] ?? 0));
        $maxRows = isset($config['max_rows']) && $config['max_rows'] !== null ? (int) $config['max_rows'] : null;
        while (count($rows) < $minRows) {
            $rows[] = [];
        }
        $fields = self::determineHasManyFields($childSchema, $config, $foreignKey);
        if (empty($fields)) {
            return '';
        }

        $containerId = $formId . '_repeater_' . preg_replace('/[^a-z0-9_]+/i', '_', $key);
        $caption = $config['caption'] ?? ($childSchema['caption'] ?? ucfirst($key));
        $addLabel = $config['add_label'] ?? 'Add row';
        $emptyLabel = $config['empty_label'] ?? 'No rows added yet.';
        $layout = strtolower((string) ($config['layout'] ?? 'cards'));
        $tableLayout = in_array($layout, ['table', 'tabular', 'grid'], true);
        $containerIdAttr = htmlspecialchars($containerId, ENT_QUOTES);
        $fieldNameAttr = htmlspecialchars($key, ENT_QUOTES);
        $html = '<div class="col-12">';
        $html .= '<div class="card border border-dashed" id="' . $containerIdAttr . '" data-repeater-root data-field-name="' . $fieldNameAttr . '" data-min-rows="' . $minRows . '"';
        $html .= ' data-max-rows="' . ($maxRows !== null ? $maxRows : '') . '" data-next-index="' . count($rows) . '">';
        $html .= '<div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">';
        $html .= '<div><p class="fs-xs text-uppercase text-muted mb-1">Related</p><h5 class="card-title mb-0">' . htmlspecialchars($caption) . '</h5></div>';
        $html .= '<button type="button" class="btn btn-soft-primary btn-sm" data-repeater-add><i class="bi bi-plus-circle me-1"></i>' . htmlspecialchars($addLabel) . '</button>';
        $html .= '</div>';
        $html .= '<div class="card-body">';
        $emptyStyle = count($rows) ? ' style="display:none;"' : '';
        $html .= '<div class="text-muted small mb-3" data-repeater-empty' . $emptyStyle . '>' . htmlspecialchars($emptyLabel) . '</div>';
        if ($tableLayout) {
            $html .= '<div class="table-responsive">';
            $html .= '<table class="table table-sm align-middle mb-0">';
            $html .= '<thead><tr>';
            foreach ($fields as $fieldName) {
                $props = $childSchema['fields'][$fieldName] ?? [];
                $label = $props['caption'] ?? ucfirst(str_replace('_', ' ', $fieldName));
                $html .= '<th>' . htmlspecialchars($label) . '</th>';
            }
            $html .= '<th class="text-end" style="width: 140px;">Actions</th>';
            $html .= '</tr></thead>';
            $html .= '<tbody data-repeater-items>';
            foreach ($rows as $index => $rowData) {
                $html .= self::renderHasManyRow($key, $config, $childSchema, $fields, $rowData, $formId, (string) $index, $foreignKey, false, true);
            }
            $html .= '</tbody></table></div>';
        } else {
            $html .= '<div data-repeater-items>';
            foreach ($rows as $index => $rowData) {
                $html .= self::renderHasManyRow($key, $config, $childSchema, $fields, $rowData, $formId, (string) $index, $foreignKey, false, false);
            }
            $html .= '</div>';
        }
        $html .= '<template data-repeater-template>';
        $html .= self::renderHasManyRow($key, $config, $childSchema, $fields, [], $formId, '__INDEX__', $foreignKey, true, $tableLayout);
        $html .= '</template>';
        $html .= '<div data-repeater-deleted></div>';
        $html .= '</div></div></div>';
        $html .= self::buildRepeaterScript($containerId);
        return $html;
    }

    protected static function determineHasManyFields(array $childSchema, array $config, string $foreignKey): array
    {
        $fields = [];
        if (!empty($config['fields']) && is_array($config['fields'])) {
            $fields = $config['fields'];
        } elseif (!empty($childSchema['fields'])) {
            $fields = array_keys($childSchema['fields']);
        }
        $result = [];
        $alwaysSkip = ['id', $foreignKey, 'created', 'updated', 'createdby', 'updatedby', 'is_deleted'];
        foreach ($fields as $field) {
            if (!isset($childSchema['fields'][$field])) {
                continue;
            }
            if (in_array($field, $alwaysSkip, true)) {
                continue;
            }
            if (empty($config['fields']) && self::shouldSkipField($field, $childSchema['fields'][$field])) {
                continue;
            }
            $result[] = $field;
        }
        return $result;
    }

    protected static function renderHasManyRow(string $key, array $config, array $childSchema, array $fields, array $rowData, string $formId, $index, string $foreignKey, bool $isTemplate, bool $tableLayout = false): string
    {
        $rowId = isset($rowData['id']) ? (int) $rowData['id'] : null;
        $rowLabelBase = $config['row_caption'] ?? ($config['caption'] ?? 'Row');
        $rowNumber = is_numeric($index) ? ((int) $index + 1) : '';
        $rowTitle = trim($rowLabelBase . ($rowNumber ? ' #' . $rowNumber : ''));
        $rowAttrs = ' data-repeater-row';
        if (!$isTemplate && $rowId) {
            $rowAttrs .= ' data-existing-id="' . htmlspecialchars((string) $rowId, ENT_QUOTES) . '"';
        }
        if ($tableLayout) {
            $html = '<tr class="nested-repeater-row"' . $rowAttrs . '>';
            foreach ($fields as $fieldName) {
                $props = $childSchema['fields'][$fieldName] ?? null;
                if (!$props) {
                    continue;
                }
                $value = array_key_exists($fieldName, $rowData) ? $rowData[$fieldName] : ($props['default'] ?? '');
                $isRequired = in_array($fieldName, $childSchema['required'] ?? [], true);
                $requiredAttr = $isRequired ? 'required' : '';
                $label = $props['caption'] ?? ucfirst(str_replace('_', ' ', $fieldName));
                $composedName = $key . '[' . $index . '][' . $fieldName . ']';
                $fieldId = $formId . '_' . preg_replace('/[^a-z0-9_]+/i', '_', $key . '_' . $index . '_' . $fieldName);
                $control = self::buildControl($composedName, $props, $value, $fieldId, $requiredAttr, $label);
                if ($control === '') {
                    $control = '<span class="text-muted">-</span>';
                }
                $html .= '<td><div class="form-group mb-0">' . $control . '</div></td>';
            }
            $html .= '<td class="text-end">';
            if ($rowId) {
                $html .= '<span class="badge bg-secondary-subtle text-secondary me-2">ID ' . htmlspecialchars((string) $rowId) . '</span>';
            }
            $html .= '<button type="button" class="btn btn-ghost-danger btn-sm" data-repeater-remove><i class="bi bi-x me-1"></i>Remove</button>';
            if (!$isTemplate && $rowId) {
                $html .= '<input type="hidden" name="' . htmlspecialchars($key, ENT_QUOTES) . '[' . htmlspecialchars((string) $index, ENT_QUOTES) . '][id]" value="' . htmlspecialchars((string) $rowId, ENT_QUOTES) . '">';
            }
            $html .= '</td></tr>';
            return $html;
        }
        $html = '<div class="nested-repeater-row border border-dashed rounded-3 p-3 mb-3"' . $rowAttrs . '>';
        $html .= '<div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">';
        $html .= '<div class="d-flex align-items-center gap-2">';
        $html .= '<span class="fw-semibold text-secondary">' . htmlspecialchars($rowTitle) . '</span>';
        if ($rowId) {
            $html .= '<span class="badge bg-secondary-subtle text-secondary">ID ' . htmlspecialchars((string) $rowId) . '</span>';
        }
        $html .= '</div>';
        $html .= '<div class="d-flex gap-2">';
        $html .= '<button type="button" class="btn btn-ghost-danger btn-sm" data-repeater-remove><i class="bi bi-x me-1"></i>Remove</button>';
        $html .= '</div></div>';

        $html .= '<div class="row g-3">';
        foreach ($fields as $fieldName) {
            $props = $childSchema['fields'][$fieldName] ?? null;
            if (!$props) {
                continue;
            }
            $value = array_key_exists($fieldName, $rowData) ? $rowData[$fieldName] : ($props['default'] ?? '');
            $isRequired = in_array($fieldName, $childSchema['required'] ?? [], true);
            $requiredAttr = $isRequired ? 'required' : '';
            $label = $props['caption'] ?? ucfirst(str_replace('_', ' ', $fieldName));
            $composedName = $key . '[' . $index . '][' . $fieldName . ']';
            $fieldId = $formId . '_' . preg_replace('/[^a-z0-9_]+/i', '_', $key . '_' . $index . '_' . $fieldName);
            $control = self::buildControl($composedName, $props, $value, $fieldId, $requiredAttr, $label);
            if ($control === '') {
                continue;
            }
            $helpText = $props['help'] ?? '';
            $colClass = self::resolveColumnClass($props);
            $html .= '<div class="' . $colClass . '">';
            $html .= '<div class="form-group">';
            $html .= '<label class="form-label" for="' . htmlspecialchars($fieldId, ENT_QUOTES) . '">' . htmlspecialchars($label);
            if ($isRequired) {
                $html .= '<span class="text-danger ms-1">*</span>';
            }
            $html .= '</label>';
            $html .= $control;
            if (!empty($helpText)) {
                $html .= '<div class="form-text">' . htmlspecialchars($helpText) . '</div>';
            }
            $html .= '</div></div>';
        }
        $html .= '</div>';

        if (!$isTemplate && $rowId) {
            $html .= '<input type="hidden" name="' . htmlspecialchars($key, ENT_QUOTES) . '[' . htmlspecialchars((string) $index, ENT_QUOTES) . '][id]" value="' . htmlspecialchars((string) $rowId, ENT_QUOTES) . '">';
        }

        $html .= '</div>';
        return $html;
    }

    protected static function buildRepeaterScript(string $containerId): string
    {
        $containerAttr = htmlspecialchars($containerId, ENT_QUOTES);
        return <<<HTML
<script>
(function() {
    const root = document.getElementById('$containerAttr');
    if (!root || root.dataset.repeaterReady === '1') {
        return;
    }
    root.dataset.repeaterReady = '1';
    const itemsWrap = root.querySelector('[data-repeater-items]');
    const template = root.querySelector('template[data-repeater-template]');
    const addBtn = root.querySelector('[data-repeater-add]');
    const emptyState = root.querySelector('[data-repeater-empty]');
    const deletedHolder = root.querySelector('[data-repeater-deleted]');
    const fieldName = root.getAttribute('data-field-name');
    const minRows = parseInt(root.getAttribute('data-min-rows') || '0', 10);
    const maxRowsAttr = root.getAttribute('data-max-rows');
    const maxRows = maxRowsAttr ? parseInt(maxRowsAttr, 10) : null;
    let nextIndex = parseInt(root.getAttribute('data-next-index') || '0', 10);
    if (!itemsWrap || !template) {
        return;
    }

    function refreshState() {
        const rows = itemsWrap.querySelectorAll('[data-repeater-row]');
        if (emptyState) {
            emptyState.style.display = rows.length ? 'none' : '';
        }
        if (addBtn) {
            if (maxRows) {
                addBtn.disabled = rows.length >= maxRows;
            } else {
                addBtn.disabled = false;
            }
        }
        rows.forEach(function(row) {
            const removeBtn = row.querySelector('[data-repeater-remove]');
            if (!removeBtn) {
                return;
            }
            removeBtn.disabled = rows.length <= minRows;
        });
    }

    function hydrateRow(row) {
        if (typeof Choices !== 'undefined') {
            row.querySelectorAll('select[data-choices]:not([data-choices-initialized])').forEach(function(select) {
                const config = {};
                if (select.multiple) {
                    config.removeItemButton = true;
                }
                new Choices(select, config);
                select.dataset.choicesInitialized = '1';
            });
        }
        const event = new CustomEvent('crud:hasManyRowAdded', { detail: { container: root, row: row } });
        document.dispatchEvent(event);
    }

    function addRow() {
        if (maxRows && itemsWrap.querySelectorAll('[data-repeater-row]').length >= maxRows) {
            return;
        }
        const wrapperTag = itemsWrap.tagName && itemsWrap.tagName.toLowerCase() === 'tbody' ? 'tbody' : 'div';
        const wrapper = document.createElement(wrapperTag);
        wrapper.innerHTML = template.innerHTML.replace(/__INDEX__/g, nextIndex);
        const row = wrapper.querySelector('[data-repeater-row]');
        if (!row) {
            return;
        }
        itemsWrap.appendChild(row);
        attachRemove(row);
        hydrateRow(row);
        nextIndex++;
        refreshState();
    }

    function attachRemove(row) {
        const removeBtn = row.querySelector('[data-repeater-remove]');
        if (!removeBtn) {
            return;
        }
        removeBtn.addEventListener('click', function() {
            const rows = itemsWrap.querySelectorAll('[data-repeater-row]');
            if (rows.length <= minRows) {
                row.classList.add('border-danger');
                setTimeout(function() { row.classList.remove('border-danger'); }, 600);
                return;
            }
            const existingId = row.getAttribute('data-existing-id');
            if (existingId && deletedHolder) {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = fieldName + '_deleted[]';
                input.value = existingId;
                deletedHolder.appendChild(input);
            }
            row.remove();
            refreshState();
        });
    }

    itemsWrap.querySelectorAll('[data-repeater-row]').forEach(function(row) {
        attachRemove(row);
    });

    if (addBtn) {
        addBtn.addEventListener('click', addRow);
    }

    refreshState();
})();
</script>
HTML;
    }

    protected static function loadSchemaDefinition(string $model): ?array
    {
        static $cache = [];
        $key = strtolower($model);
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

    protected static function fetchHasManyRows(array $childSchema, string $foreignKey, ?int $parentId): array
    {
        if (empty($parentId) || empty($childSchema['table'])) {
            return [];
        }
        require_once __DIR__ . '/Database.php';
        $pdo = Database::getInstance()->getConnection();
        $conditions = ['`' . $foreignKey . '` = :parentId'];
        if (isset($childSchema['fields']['is_deleted'])) {
            $conditions[] = '(is_deleted = 0 OR is_deleted IS NULL)';
        }
        $sql = 'SELECT * FROM `' . $childSchema['table'] . '` WHERE ' . implode(' AND ', $conditions) . ' ORDER BY id';
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['parentId' => $parentId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return $rows ?: [];
    }
}
