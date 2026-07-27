<?php

require_once __DIR__ . '/../Core/AutoCrudController.php';
require_once __DIR__ . '/../Core/PasswordPolicy.php';

class UsersController extends AutoCrudController
{
    public function __construct()
    {
        parent::__construct('Users');
    }

    public function create()
    {
        if (!AccessControl::can($this->table, 'create')) {
            http_response_code(403);
            $content = '<div class="alert alert-danger m-4">Access denied to this action.</div>';
            $this->render('layout', ['content' => $content]);
            exit;
        }

        $form = FormBuilder::build($this->schema) . $this->buildOrgCompanyDependencyScript();

        if ($this->shouldUseModalForms() && $this->isModalRequest()) {
            echo $form;
            return;
        }

        $this->render('layout', ['content' => $form]);
    }

    public function edit($id)
    {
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
        // Never echo the stored hash back into the form — the field should render blank.
        unset($record['password']);

        $form = FormBuilder::build($this->schema, $record) . $this->buildOrgCompanyDependencyScript();

        if ($this->shouldUseModalForms() && $this->isModalRequest()) {
            echo $form;
            return;
        }

        $this->render('layout', ['content' => $form]);
    }

    public function store($data = [])
    {
        if (!is_array($data)) {
            $data = $_POST;
        }
        $password = trim((string) ($data['password'] ?? ''));
        if ($password === '') {
            $this->renderPasswordError('Password is required when creating a user.', '?model=users&action=create');
        }
        $policyError = PasswordPolicy::validate($password);
        if ($policyError !== null) {
            $this->renderPasswordError($policyError, '?model=users&action=create');
        }
        $data['password'] = password_hash($password, PASSWORD_DEFAULT);
        parent::store($data);
    }

    public function update($id, $data)
    {
        if (!is_array($data)) {
            $data = $_POST;
        }
        $password = trim((string) ($data['password'] ?? ''));
        if ($password === '') {
            // Blank means "keep the current password" — don't touch the column.
            unset($data['password']);
        } else {
            $policyError = PasswordPolicy::validate($password);
            if ($policyError !== null) {
                $this->renderPasswordError($policyError, '?model=users&action=edit&id=' . (int) $id);
            }
            $data['password'] = password_hash($password, PASSWORD_DEFAULT);
        }
        parent::update($id, $data);
    }

    private function renderPasswordError(string $message, string $backUrl): void
    {
        $content = '<div class="alert alert-danger m-4">' . htmlspecialchars($message, ENT_QUOTES) . '</div>'
            . '<div class="m-4"><a href="' . htmlspecialchars($backUrl, ENT_QUOTES) . '" class="btn btn-secondary">Back</a></div>';
        $this->render('layout', ['content' => $content]);
        exit;
    }

    /**
     * Reloads the Companies checkbox list whenever the Firms selection changes, scoping the
     * options to companies belonging to the selected firm(s).
     */
    private function buildOrgCompanyDependencyScript(): string
    {
        $url = '?model=users&action=relationOptions&field=company_id';
        return <<<HTML
<script>
(function(){
    var orgInputs = document.querySelectorAll('input[name="org_id[]"]');
    var companyInputs = document.querySelectorAll('input[name="company_id[]"]');
    if (!orgInputs.length || !companyInputs.length) { return; }
    var companyGroup = companyInputs[0].closest('.d-flex');
    if (!companyGroup) { return; }

    function selectedOrgIds() {
        return Array.from(orgInputs).filter(function (input) { return input.checked; })
            .map(function (input) { return input.value; });
    }

    var companyFieldId = companyGroup.id.replace(/_group$/, '');

    function reloadCompanies() {
        var checkedBefore = Array.from(companyGroup.querySelectorAll('input[name="company_id[]"]'))
            .filter(function (input) { return input.checked; })
            .map(function (input) { return input.value; });

        var orgIds = selectedOrgIds();
        var url = '$url';
        if (orgIds.length) {
            url += '&filter_column=org_id&filter_values=' + encodeURIComponent(orgIds.join(','));
        }

        fetch(url, { headers: { 'Accept': 'application/json' } })
            .then(function (resp) { return resp.json(); })
            .then(function (payload) {
                if (!payload || payload.success !== true) { return; }
                companyGroup.innerHTML = '';
                (payload.options || []).forEach(function (option, index) {
                    var wrapper = document.createElement('div');
                    wrapper.className = 'form-check';
                    var checked = checkedBefore.indexOf(String(option.value)) !== -1;
                    var inputId = companyFieldId + '_' + index;
                    wrapper.innerHTML = '<input class="form-check-input" type="checkbox" id="' + inputId + '" name="company_id[]" value="' + option.value + '"' + (checked ? ' checked' : '') + '>' +
                        '<label class="form-check-label" for="' + inputId + '">' + option.label + '</label>';
                    companyGroup.appendChild(wrapper);
                });
            })
            .catch(function () { /* keep existing list if the reload fails */ });
    }

    orgInputs.forEach(function (input) {
        input.addEventListener('change', reloadCompanies);
    });
})();
</script>
HTML;
    }
}
