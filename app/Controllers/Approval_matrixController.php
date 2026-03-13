<?php

require_once __DIR__ . '/../Core/Controller.php';
require_once __DIR__ . '/../Core/Database.php';
require_once __DIR__ . '/../AccessControl/AccessControl.php';
require_once __DIR__ . '/../Core/AutoCrudController.php';

use PDO;

class Approval_matrixController extends Controller
{
    private PDO $db;
    private const FEATURE_KEY = 'approval_matrix';
    private const ALLOWED_STATUSES = ['pending', 'approved', 'reject'];

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
    }

    public function index(): void
    {
        $this->guardFeature();
        $flash = $_SESSION['approval_matrix_flash'] ?? null;
        unset($_SESSION['approval_matrix_flash']);

        $content = $this->renderView('approval_matrix/index', [
            'modules' => $this->getAvailableModules(),
            'roles' => $this->getRoles(),
            'users' => $this->getUsers(),
            'matrixEntries' => $this->getMatrixEntries(),
            'approvalLines' => $this->getApprovalLines(),
            'flash' => $flash,
        ]);

        $this->render('layout', ['content' => $content]);
    }

    public function store(): void
    {
        $this->guardFeature();
        if (!AccessControl::can('approval_matrix', 'store')) {
            $this->flash('error', 'You do not have rights to save approvals.');
            $this->redirectToIndex();
        }

        $entity = strtolower(trim($_POST['entity'] ?? 'matrix'));
        if ($entity === 'line') {
            $payload = $this->sanitizeLinePayload($_POST);
            if (empty($payload['module']) || ($payload['row_id'] ?? 0) <= 0 || ($payload['user_id'] ?? 0) <= 0 || ($payload['level'] ?? 0) <= 0) {
                $this->flash('error', 'Module, row, user, and level are required for approval lines.');
                $this->redirectToIndex();
            }
            $columns = array_keys($payload);
            $placeholders = ':' . implode(', :', $columns);
            $stmt = $this->db->prepare('INSERT INTO approval_lines (' . implode(', ', $columns) . ') VALUES (' . $placeholders . ')');
            $stmt->execute($payload);
            $this->flash('success', 'Approval line recorded.');
            $this->redirectToIndex();
        }

        $payload = $this->sanitizeMatrixPayload($_POST);
        if (empty($payload['module']) || empty($payload['level'])) {
            $this->flash('error', 'Module and level are required.');
            $this->redirectToIndex();
        }
        if (empty($payload['user_id']) && empty($payload['role_id'])) {
            $this->flash('error', 'Select at least a role or a user.');
            $this->redirectToIndex();
        }

        $columns = array_keys($payload);
        $placeholders = ':' . implode(', :', $columns);
        $sql = 'INSERT INTO approval_matrix (' . implode(', ', $columns) . ') VALUES (' . $placeholders . ')';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($payload);

        $this->flash('success', 'Approval matrix entry added.');
        $this->redirectToIndex();
    }

    public function update($id, $data): void
    {
        $this->guardFeature();
        if (!AccessControl::can('approval_matrix', 'update')) {
            $this->flash('error', 'You do not have rights to update approvals.');
            $this->redirectToIndex();
        }
        $id = (int) $id;
        $entity = strtolower(trim($data['entity'] ?? 'matrix'));
        if ($entity !== 'line' || $id <= 0) {
            $this->flash('error', 'Invalid approval update request.');
            $this->redirectToIndex();
        }
        $status = strtolower(trim($data['approval_status'] ?? ''));
        if (!in_array($status, self::ALLOWED_STATUSES, true)) {
            $this->flash('error', 'Unknown approval status.');
            $this->redirectToIndex();
        }
        $reason = trim((string)($data['reject_reason'] ?? ''));
        $sql = 'UPDATE approval_lines SET approval_status = :status, reject_reason = :reason, updated = NOW(), updatedby = :user WHERE id = :id';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'status' => $status,
            'reason' => $status === 'reject' ? $reason : null,
            'user' => $this->currentUserId(),
            'id' => $id,
        ]);
        $this->flash('success', 'Approval status updated.');
        $this->redirectToIndex();
    }

    public function delete($id): void
    {
        $this->guardFeature();
        if (!AccessControl::can('approval_matrix', 'delete')) {
            $this->flash('error', 'You do not have rights to delete approvals.');
            $this->redirectToIndex();
        }
        $id = (int) $id;
        if ($id <= 0) {
            $this->flash('error', 'Invalid delete request.');
            $this->redirectToIndex();
        }
        $entity = strtolower(trim($_GET['entity'] ?? 'matrix'));
        if ($entity === 'line') {
            $stmt = $this->db->prepare('UPDATE approval_lines SET is_deleted = 1, status = 0, updated = NOW(), updatedby = :user WHERE id = :id');
            $stmt->execute([
                'user' => $this->currentUserId(),
                'id' => $id,
            ]);
            $this->flash('success', 'Approval line deleted.');
            $this->redirectToIndex();
        }
        $sql = 'UPDATE approval_matrix SET is_deleted = 1, status = 0, updated = NOW(), updatedby = :user WHERE id = :id';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'user' => $this->currentUserId(),
            'id' => $id,
        ]);
        $this->flash('success', 'Approval level removed.');
        $this->redirectToIndex();
    }

    private function sanitizeMatrixPayload(array $input): array
    {
        $now = date('Y-m-d H:i:s');
        return [
            'user_id' => $this->nullableInt($input['user_id'] ?? null),
            'role_id' => $this->nullableInt($input['role_id'] ?? null),
            'module' => strtolower(trim((string)($input['module'] ?? ''))),
            'org_id' => (int)($this->currentOrgId() ?? 0),
            'level' => max(1, (int)($input['level'] ?? 0)),
            'status' => 1,
            'is_deleted' => 0,
            'created' => $now,
            'updated' => $now,
            'createdby' => $this->currentUserId(),
            'updatedby' => $this->currentUserId(),
        ];
    }

    private function sanitizeLinePayload(array $input): array
    {
        $now = date('Y-m-d H:i:s');
        $status = strtolower(trim((string)($input['approval_status'] ?? 'pending')));
        if (!in_array($status, self::ALLOWED_STATUSES, true)) {
            $status = 'pending';
        }
        return [
            'module' => strtolower(trim((string)($input['module'] ?? ''))),
            'row_id' => (int)($input['row_id'] ?? 0),
            'user_id' => (int)($input['user_id'] ?? 0),
            'level' => max(1, (int)($input['level'] ?? 0)),
            'approval_status' => $status,
            'reject_reason' => $status === 'reject' ? trim((string)($input['reject_reason'] ?? '')) : null,
            'status' => 1,
            'is_deleted' => 0,
            'created' => $now,
            'updated' => $now,
            'createdby' => $this->currentUserId(),
            'updatedby' => $this->currentUserId(),
        ];
    }

    private function nullableInt($value): ?int
    {
        $intValue = (int)$value;
        return $intValue > 0 ? $intValue : null;
    }

    private function getAvailableModules(): array
    {
        $operationEntries = $this->getOperationsMenuEntries();
        $modules = [];
        foreach ($operationEntries as $entry) {
            $moduleKey = strtolower(trim((string)($entry['module'] ?? '')));
            if ($moduleKey === '') {
                continue;
            }
            $modules[$moduleKey] = [
                'module' => $moduleKey,
                'label' => $entry['label'] ?? $entry['caption'] ?? ucfirst($moduleKey),
            ];
        }

        if (empty($modules)) {
            return $this->fallbackModulesFromSchemas();
        }

        ksort($modules);
        return array_values($modules);
    }

    private function getOperationsMenuEntries(): array
    {
        $menuPath = __DIR__ . '/../../config/menu.php';
        if (!file_exists($menuPath)) {
            return [];
        }
        $menu = include $menuPath;
        if (!is_array($menu)) {
            return [];
        }

        foreach ($menu as $item) {
            if (($item['key'] ?? '') === 'operations') {
                return $this->flattenMenuChildren($item['children'] ?? []);
            }
        }
        return [];
    }

    private function flattenMenuChildren(array $children): array
    {
        $collected = [];
        foreach ($children as $child) {
            if (!is_array($child)) {
                continue;
            }
            if (!empty($child['module'])) {
                $collected[] = $child;
            }
            if (!empty($child['children']) && is_array($child['children'])) {
                $collected = array_merge($collected, $this->flattenMenuChildren($child['children']));
            }
        }
        return $collected;
    }

    private function fallbackModulesFromSchemas(): array
    {
        $modelsDir = __DIR__ . '/../Core/models/*.schema.json';
        $modules = [];
        foreach (glob($modelsDir) as $path) {
            $schema = json_decode(file_get_contents($path), true);
            if (!is_array($schema)) {
                continue;
            }
            $key = strtolower($schema['module'] ?? pathinfo($path, PATHINFO_FILENAME));
            $modules[$key] = [
                'module' => $key,
                'label' => $schema['caption'] ?? ucfirst($key),
            ];
        }
        ksort($modules);
        return array_values($modules);
    }

    private function getRoles(): array
    {
        $stmt = $this->db->query('SELECT id, name FROM roles WHERE is_deleted = 0 OR is_deleted IS NULL ORDER BY name');
        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    private function getUsers(): array
    {
        $stmt = $this->db->query('SELECT id, username FROM users WHERE is_deleted = 0 OR is_deleted IS NULL ORDER BY username');
        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    private function getMatrixEntries(): array
    {
        $orgId = (int) ($this->currentOrgId() ?? 0);
        $sql = 'SELECT am.*, u.username AS user_name, r.name AS role_name, o.firm_name AS org_name
                FROM approval_matrix am
                LEFT JOIN users u ON am.user_id = u.id
                LEFT JOIN roles r ON am.role_id = r.id
                LEFT JOIN organisations o ON am.org_id = o.id
                WHERE am.is_deleted = 0';
        $params = [];
        if ($orgId > 0) {
            $sql .= ' AND am.org_id = :org_id';
            $params['org_id'] = $orgId;
        }
        $sql .= ' ORDER BY am.module, am.level';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function getApprovalLines(): array
    {
        $sql = 'SELECT al.*, u.username AS user_name
                FROM approval_lines al
                LEFT JOIN users u ON al.user_id = u.id
                WHERE al.is_deleted = 0
                ORDER BY al.module, al.row_id, al.level';
        $stmt = $this->db->query($sql);
        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    private function guardFeature(): void
    {
        if ($this->featureEnabled()) {
            return;
        }
        http_response_code(403);
        $content = '<div class="alert alert-warning m-4">Approval matrix is disabled in master settings.</div>';
        $this->render('layout', ['content' => $content]);
        exit;
    }

    private function featureEnabled(): bool
    {
        static $enabled = null;
        if ($enabled !== null) {
            return $enabled;
        }
        $settingsPath = __DIR__ . '/../../config/master_settings.json';
        if (!file_exists($settingsPath)) {
            return $enabled = true;
        }
        $data = json_decode(file_get_contents($settingsPath), true);
        if (!is_array($data)) {
            return $enabled = true;
        }
        return $enabled = (bool)($data['features'][self::FEATURE_KEY]['enabled'] ?? true);
    }

    private function flash(string $type, string $message): void
    {
        $_SESSION['approval_matrix_flash'] = [
            'type' => $type,
            'message' => $message,
        ];
    }

    private function redirectToIndex(): void
    {
        header('Location: ?model=approval_matrix&action=index');
        exit;
    }

    private function currentUserId(): ?int
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        return $_SESSION['user']['id'] ?? null;
    }
}
