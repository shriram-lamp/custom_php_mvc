<?php
class Controller {
    public function render($view, $data = []) {
        echo $this->renderView($view, $data);
    }

    protected function renderView($view, $data = []): string
    {
        extract($data);
        ob_start();
        require __DIR__ . '/../Views/' . $view . '.php';
        return ob_get_clean();
    }

    protected function resolveActiveOrgId(): ?int
    {
        $session = isset($_SESSION) ? $_SESSION : [];
        $candidates = [
            $_GET['org_id'] ?? null,
            $_POST['org_id'] ?? null,
        ];
        if (isset($session['active_org']) && isset($session['active_org']['id'])) {
            $candidates[] = $session['active_org']['id'];
        }
        if (isset($session['active_org_id'])) {
            $candidates[] = $session['active_org_id'];
        }
        if (isset($session['user']) && isset($session['user']['org_id'])) {
            $candidates[] = $session['user']['org_id'];
        }

        foreach ($candidates as $value) {
            $id = (int) $value;
            if ($id > 0) {
                return $id;
            }
        }

        return null;
    }

    protected function currentOrgId(): int
    {
        return (int) ($this->resolveActiveOrgId() ?? 0);
    }

    /**
     * Override in subclasses to append extra <script> HTML after the form.
     * Called by create() and edit() in PaymentsController / AutoCrudController.
     */
    protected function extraFormScript(): string { return ''; }

    protected function applyOrgScope(array &$conditions, array &$params, string $column = 'org_id', ?string $tableAlias = null, string $paramName = '__activeOrgId'): void
    {
        $orgId = $this->resolveActiveOrgId();
        if ($orgId === null) {
            return;
        }
        $qualified = $tableAlias !== null && $tableAlias !== ''
            ? $tableAlias . '.`' . $column . '`'
            : '`' . $column . '`';
        $conditions[] = $qualified . ' = :' . $paramName;
        $params[$paramName] = $orgId;
    }
}
