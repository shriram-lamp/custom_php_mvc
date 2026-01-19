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

        $html = '<div class="card border-0 shadow-sm">';
        $html .= '<div class="card-header border-0 pb-0">';
        $html .= '<div class="d-flex flex-wrap gap-2 align-items-center justify-content-between">';
        $html .= '<div>';
        $html .= '<p class="fs-xs text-uppercase text-muted mb-1">Form</p>';
        $html .= '<h4 class="card-title mb-0">' . htmlspecialchars($formCaption) . '</h4>';
        $html .= '</div>';
        if ($isEdit && isset($data['id'])) {
            $html .= '<span class="badge bg-dark-subtle text-dark">Record #' . htmlspecialchars($data['id']) . '</span>';
        }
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
        }
        $hasAutofillFields = false;
        foreach ($fields as $name => $props) {
            if (self::shouldSkipField($name, $props)) {
                continue;
            }

            if ($name === 'org_id') {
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
        if ($hasAutofillFields) {
            $html .= self::buildAutofillScript($formId);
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
            $input = '<input type="file" class="form-control" id="' . $fieldId . '" name="' . htmlspecialchars($name, ENT_QUOTES) . '" ' . $requiredAttr . '>';
            if (!empty($value)) {
                $input .= '<div class="form-text">Current: ' . htmlspecialchars((string) $value) . '</div>';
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
        return '<input type="' . $input . '" class="form-control" id="' . $fieldId . '" name="' . htmlspecialchars($name, ENT_QUOTES) . '" value="' . htmlspecialchars((string) $value) . '" ' . $requiredAttr . ' placeholder="' . $placeholder . '">';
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
        if (empty($options)) {
            return '';
        }
        $selected = array_map('strval', self::toArrayValue($value));
        $html = '<div class="d-flex flex-wrap gap-3">';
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
            return self::loadRelationOptions($props['model']);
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

    protected static function loadRelationOptions(string $table): array
    {
        static $cache = [];
        $table = strtolower($table);
        if (isset($cache[$table])) {
            return $cache[$table];
        }

        require_once __DIR__ . '/Database.php';
        $pdo = Database::getInstance()->getConnection();
        $labelColumn = self::resolveRelationLabelColumn($table);
        $conditions = [];
        if (self::relationHasColumn($table, 'is_deleted')) {
            $conditions[] = '(is_deleted = 0 OR is_deleted IS NULL)';
        }
        if (self::relationHasColumn($table, 'status')) {
            $conditions[] = '(status = 1 OR status IS NULL)';
        }

        $sql = 'SELECT id, `' . $labelColumn . '` AS label FROM `' . $table . '`';
        if (!empty($conditions)) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }
        $sql .= ' ORDER BY `' . $labelColumn . '`';
        $stmt = $pdo->query($sql);
        $options = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $options[$row['id']] = $row['label'];
        }
        return $cache[$table] = $options;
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
    const escapeName = (name) => name.replace(/"/g, '\\"');
    targets.forEach((target) => {
        const sourceName = target.getAttribute('data-autofill-from');
        if (!sourceName) {
            return;
        }
        const offset = parseInt(target.getAttribute('data-autofill-offset') || '0', 10);
        const source = form.querySelector('[name="' + escapeName(sourceName) + '"]');
        if (!source) {
            return;
        }
        const applyValue = () => {
            const sourceDate = parseDate(source.value);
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
        source.addEventListener('change', syncHandler);
        source.addEventListener('input', syncHandler);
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

    protected static function resolveRelationLabelColumn(string $table): string
    {
        static $cache = [];
        if (isset($cache[$table])) {
            return $cache[$table];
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

        require_once __DIR__ . '/Database.php';
        $pdo = Database::getInstance()->getConnection();
        $stmt = $pdo->prepare('SHOW COLUMNS FROM `' . $table . '` LIKE :column');
        $stmt->execute(['column' => $column]);
        return $cache[$key] = (bool) $stmt->fetch();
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
        $html .= '<div data-repeater-items>';
        foreach ($rows as $index => $rowData) {
            $html .= self::renderHasManyRow($key, $config, $childSchema, $fields, $rowData, $formId, (string) $index, $foreignKey, false);
        }
        $html .= '</div>';
        $html .= '<template data-repeater-template>';
        $html .= self::renderHasManyRow($key, $config, $childSchema, $fields, [], $formId, '__INDEX__', $foreignKey, true);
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

    protected static function renderHasManyRow(string $key, array $config, array $childSchema, array $fields, array $rowData, string $formId, $index, string $foreignKey, bool $isTemplate): string
    {
        $rowId = isset($rowData['id']) ? (int) $rowData['id'] : null;
        $rowLabelBase = $config['row_caption'] ?? ($config['caption'] ?? 'Row');
        $rowNumber = is_numeric($index) ? ((int) $index + 1) : '';
        $rowTitle = trim($rowLabelBase . ($rowNumber ? ' #' . $rowNumber : ''));
        $rowAttrs = ' data-repeater-row';
        if (!$isTemplate && $rowId) {
            $rowAttrs .= ' data-existing-id="' . htmlspecialchars((string) $rowId, ENT_QUOTES) . '"';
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
        const wrapper = document.createElement('div');
        wrapper.innerHTML = template.innerHTML.replace(/__INDEX__/g, nextIndex);
        const row = wrapper.firstElementChild;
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
