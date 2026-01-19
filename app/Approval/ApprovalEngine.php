<?php

require_once __DIR__ . '/../Core/Database.php';

class ApprovalEngine
{
    private const MATRIX_TABLE = 'approval_matrix';
    private const LINE_TABLE = 'approval_lines';
    private const STATUS_PENDING = 'pending';
    private const STATUS_APPROVED = 'approved';
    private const STATUS_REJECTED = 'reject';

    public static function isEnabled(array $schema): bool
    {
        $config = $schema['approval_matrix_integration'] ?? null;
        return is_array($config) && !empty($config['enabled']);
    }

    public static function getConfig(array $schema): ?array
    {
        if (!self::isEnabled($schema)) {
            return null;
        }
        $config = $schema['approval_matrix_integration'];
        $defaults = [
            'approval_level' => 1,
            'status_field' => null,
            'pending_value' => null,
            'approved_value' => null,
            'rejected_value' => null,
        ];
        $config = array_merge($defaults, $config);
        $config['approval_level'] = max(1, (int) ($config['approval_level'] ?? 1));
        $config['status_field'] = self::sanitizeColumn($config['status_field'] ?? null);
        return $config;
    }

    public static function syncMatrix(PDO $db, array $schema, array $record, ?int $actorId = null): void
    {
        $config = self::getConfig($schema);
        if (!$config) {
            return;
        }
        $rowId = (int) ($record['id'] ?? 0);
        if ($rowId <= 0) {
            return;
        }
        $module = self::normalizeModule($schema);
        if ($module === '') {
            return;
        }
        $orgId = self::resolveOrgId($record);
        $existing = self::mapExistingLines($db, $module, $rowId);
        $matrixRows = self::fetchMatrixRows($db, $module, $orgId, $config['approval_level']);
        if (empty($matrixRows)) {
            return;
        }
        $insert = $db->prepare(
            'INSERT INTO ' . self::LINE_TABLE . ' (module, row_id, user_id, level, approval_status, reject_reason, status, is_deleted, created, updated, createdby, updatedby)
             VALUES (:module, :row_id, :user_id, :level, :status, NULL, 1, 0, NOW(), NOW(), :actor, :actor)'
        );
        $inserted = false;
        foreach ($matrixRows as $matrixRow) {
            $userIds = self::resolveApproverIds($db, $matrixRow);
            if (empty($userIds)) {
                continue;
            }
            foreach ($userIds as $userId) {
                $userKey = (int) $userId;
                $levelKey = (int) ($matrixRow['level'] ?? 0);
                if ($userKey <= 0 || $levelKey <= 0) {
                    continue;
                }
                if (!empty($existing[$levelKey][$userKey])) {
                    continue;
                }
                $insert->execute([
                    'module' => $module,
                    'row_id' => $rowId,
                    'user_id' => $userKey,
                    'level' => $levelKey,
                    'status' => self::STATUS_PENDING,
                    'actor' => $actorId,
                ]);
                $existing[$levelKey][$userKey] = true;
                $inserted = true;
            }
        }
        if ($inserted && !empty($config['pending_value'])) {
            self::maybeUpdateParentStatus($db, $schema, $config, $rowId, $config['pending_value'], $actorId);
        }
    }

    public static function deleteLines(PDO $db, array $schema, int $rowId, ?int $actorId = null): void
    {
        if ($rowId <= 0 || !self::isEnabled($schema)) {
            return;
        }
        $module = self::normalizeModule($schema);
        if ($module === '') {
            return;
        }
        $stmt = $db->prepare(
            'UPDATE ' . self::LINE_TABLE . ' SET is_deleted = 1, status = 0, updated = NOW(), updatedby = :actor WHERE module = :module AND row_id = :row_id'
        );
        $stmt->execute([
            'actor' => $actorId,
            'module' => $module,
            'row_id' => $rowId,
        ]);
    }

    public static function fetchLines(PDO $db, array $schema, int $rowId): array
    {
        if ($rowId <= 0 || !self::isEnabled($schema)) {
            return [];
        }
        $module = self::normalizeModule($schema);
        if ($module === '') {
            return [];
        }
        $stmt = $db->prepare(
            'SELECT al.*, u.username, u.first_name, u.last_name
             FROM ' . self::LINE_TABLE . ' al
             LEFT JOIN users u ON al.user_id = u.id
             WHERE al.module = :module AND al.row_id = :row_id AND al.is_deleted = 0
             ORDER BY al.level ASC, al.id ASC'
        );
        $stmt->execute([
            'module' => $module,
            'row_id' => $rowId,
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public static function processAction(PDO $db, array $schema, array $record, array $payload, ?int $actorId = null): array
    {
        $config = self::getConfig($schema);
        if (!$config) {
            return ['success' => false, 'message' => 'Approval matrix is not enabled for this module.'];
        }
        $module = self::normalizeModule($schema);
        $rowId = (int) ($record['id'] ?? 0);
        if ($module === '' || $rowId <= 0) {
            return ['success' => false, 'message' => 'Invalid record reference.'];
        }
        $action = strtolower(trim($payload['action'] ?? ''));
        $lineId = (int) ($payload['line_id'] ?? 0);
        $reason = trim((string) ($payload['reason'] ?? ''));
        if (!in_array($action, ['approve', 'reject'], true) || $lineId <= 0) {
            return ['success' => false, 'message' => 'Invalid approval request.'];
        }
        $stmt = $db->prepare(
            'SELECT * FROM ' . self::LINE_TABLE . ' WHERE id = :id AND module = :module AND row_id = :row_id AND is_deleted = 0 LIMIT 1'
        );
        $stmt->execute([
            'id' => $lineId,
            'module' => $module,
            'row_id' => $rowId,
        ]);
        $line = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$line) {
            return ['success' => false, 'message' => 'Approval line not found.'];
        }
        if ((int) ($line['user_id'] ?? 0) !== (int) $actorId) {
            return ['success' => false, 'message' => 'You are not allowed to act on this level.'];
        }
        if (strtolower($line['approval_status'] ?? '') !== self::STATUS_PENDING) {
            return ['success' => false, 'message' => 'This approval has already been processed.'];
        }
        $pendingBefore = $db->prepare(
            'SELECT COUNT(*) FROM ' . self::LINE_TABLE . ' WHERE module = :module AND row_id = :row_id AND level < :level AND approval_status <> :approved AND is_deleted = 0'
        );
        $pendingBefore->execute([
            'module' => $module,
            'row_id' => $rowId,
            'level' => $line['level'],
            'approved' => self::STATUS_APPROVED,
        ]);
        if ((int) $pendingBefore->fetchColumn() > 0) {
            return ['success' => false, 'message' => 'Await completion of earlier levels before approving.'];
        }
        if ($action === 'reject' && $reason === '') {
            return ['success' => false, 'message' => 'Provide a reason to reject this level.'];
        }
        $newStatus = $action === 'approve' ? self::STATUS_APPROVED : self::STATUS_REJECTED;
        $update = $db->prepare(
            'UPDATE ' . self::LINE_TABLE . ' SET approval_status = :status, reject_reason = :reason, updated = NOW(), updatedby = :actor WHERE id = :id'
        );
        $update->execute([
            'status' => $newStatus,
            'reason' => $action === 'reject' ? $reason : null,
            'actor' => $actorId,
            'id' => $lineId,
        ]);
        if ($action === 'approve') {
            self::maybeFinalizeParent($db, $schema, $config, $rowId, $actorId);
            return ['success' => true, 'message' => 'Approval saved.'];
        }
        self::maybeUpdateParentStatus($db, $schema, $config, $rowId, $config['rejected_value'] ?? null, $actorId);
        return ['success' => true, 'message' => 'Rejection recorded.'];
    }

    public static function renderFormBlock(array $schema, array $data, string $formId): string
    {
        $config = self::getConfig($schema);
        if (!$config) {
            return '';
        }
        $db = Database::getInstance()->getConnection();
        $rowId = (int) ($data['id'] ?? 0);
        if ($rowId > 0) {
            self::syncMatrix($db, $schema, $data, self::currentUserId());
        }
        $lines = $rowId > 0 ? self::fetchLines($db, $schema, $rowId) : [];
        $pendingLevel = self::resolvePendingLevel($lines);
        $currentUser = self::currentUserId();
        $feedback = self::pullFeedback();

        $cardId = $formId . '_approvalBlock';
        $html = '<div class="col-12">';
        $html .= '<div class="card border border-dashed mt-2" id="' . htmlspecialchars($cardId, ENT_QUOTES) . '">';
        $html .= '<div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">';
        $html .= '<div>';
        $html .= '<p class="fs-xs text-uppercase text-muted mb-1">Approvals</p>';
        $html .= '<h5 class="card-title mb-0">Approval Matrix</h5>';
        $html .= '</div>';
        if ($pendingLevel !== null) {
            $html .= '<span class="badge bg-warning-subtle text-warning">Awaiting level ' . (int) $pendingLevel . '</span>';
        } elseif (!empty($lines)) {
            $html .= '<span class="badge bg-success-subtle text-success">All levels cleared</span>';
        }
        $html .= '</div>';
        $html .= '<div class="card-body">';
        if ($feedback) {
            $html .= '<div class="alert alert-' . htmlspecialchars($feedback['type'], ENT_QUOTES) . ' alert-dismissible fade show" role="alert">';
            $html .= htmlspecialchars($feedback['message'], ENT_QUOTES);
            $html .= '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>';
            $html .= '</div>';
        }
        if ($rowId <= 0) {
            $html .= '<div class="alert alert-info">Save this record to initialize approval lines.</div>';
        } elseif (empty($lines)) {
            $html .= '<div class="alert alert-warning">No approvers are configured for this module and organisation.</div>';
        } else {
            $html .= '<div class="table-responsive">';
            $html .= '<table class="table align-middle mb-0">';
            $html .= '<thead class="table-light">';
            $html .= '<tr>';
            $html .= '<th style="width:10%">Level</th>';
            $html .= '<th>Approver</th>';
            $html .= '<th style="width:18%">Status</th>';
            $html .= '<th style="width:22%">Updated</th>';
            $html .= '<th class="text-end" style="width:20%">Action</th>';
            $html .= '</tr>';
            $html .= '</thead>';
            $html .= '<tbody>';
            foreach ($lines as $line) {
                $status = strtolower($line['approval_status'] ?? self::STATUS_PENDING);
                $badgeClass = 'bg-secondary-subtle text-secondary';
                $statusLabel = ucfirst($status ?: self::STATUS_PENDING);
                if ($status === self::STATUS_PENDING) {
                    $badgeClass = 'bg-warning-subtle text-warning';
                    $statusLabel = 'Pending';
                } elseif ($status === self::STATUS_APPROVED) {
                    $badgeClass = 'bg-success-subtle text-success';
                    $statusLabel = 'Approved';
                } elseif ($status === self::STATUS_REJECTED) {
                    $badgeClass = 'bg-danger-subtle text-danger';
                    $statusLabel = 'Rejected';
                }
                $canAct = $status === self::STATUS_PENDING
                    && $pendingLevel !== null
                    && (int) $line['level'] === (int) $pendingLevel
                    && (int) ($line['user_id'] ?? 0) === (int) $currentUser;
                $html .= '<tr>';
                $html .= '<td><span class="badge bg-dark-subtle text-dark">L' . (int) $line['level'] . '</span></td>';
                $html .= '<td>' . htmlspecialchars(self::formatUserName($line), ENT_QUOTES);
                if (!empty($line['reject_reason'])) {
                    $html .= '<div class="text-muted fs-xs">Reason: ' . htmlspecialchars($line['reject_reason'], ENT_QUOTES) . '</div>';
                }
                $html .= '</td>';
                $html .= '<td><span class="badge ' . $badgeClass . '">' . htmlspecialchars($statusLabel, ENT_QUOTES) . '</span></td>';
                $updatedAt = $line['updated'] ?? $line['created'] ?? null;
                $html .= '<td>' . ($updatedAt ? htmlspecialchars(date('d M Y H:i', strtotime($updatedAt)), ENT_QUOTES) : '—') . '</td>';
                $html .= '<td class="text-end">';
                if ($canAct) {
                    $html .= '<div class="btn-group" role="group">';
                    $html .= '<button type="button" class="btn btn-sm btn-outline-success" data-approval-trigger data-action="approve" data-line="' . (int) $line['id'] . '">Approve</button>';
                    $html .= '<button type="button" class="btn btn-sm btn-outline-danger" data-approval-trigger data-action="reject" data-line="' . (int) $line['id'] . '">Reject</button>';
                    $html .= '</div>';
                } else {
                    $html .= '<span class="text-muted fs-xs">—</span>';
                }
                $html .= '</td>';
                $html .= '</tr>';
            }
            $html .= '</tbody>';
            $html .= '</table>';
            $html .= '</div>';
            $html .= '<input type="hidden" name="approval_action" value="">';
            $html .= '<input type="hidden" name="approval_line_id" value="">';
            $html .= '<input type="hidden" name="approval_reason" value="">';
        }
        $html .= '</div>';
        $html .= '</div>';
        $html .= '</div>';

        if ($rowId > 0 && !empty($lines)) {
            $script = <<<HTML
<script>
(function(){
    var form=document.getElementById("$formId");
    if(!form||form.dataset.approvalReady){return;}
    form.dataset.approvalReady='1';
    var actionInput=form.querySelector('[name="approval_action"]');
    var lineInput=form.querySelector('[name="approval_line_id"]');
    var reasonInput=form.querySelector('[name="approval_reason"]');
    if(!actionInput||!lineInput||!reasonInput){return;}
    form.querySelectorAll('[data-approval-trigger]').forEach(function(btn){
        btn.addEventListener('click',function(ev){
            ev.preventDefault();
            var action=btn.getAttribute('data-action');
            var line=btn.getAttribute('data-line');
            if(!action||!line){return;}
            var reason='';
            if(action==='reject'){
                reason=prompt('Provide rejection reason');
                if(reason===null||reason.trim()===''){
                    return;
                }
            }
            actionInput.value=action;
            lineInput.value=line;
            reasonInput.value=reason;
            form.requestSubmit();
        });
    });
})();
</script>
HTML;
            $html .= $script;
        }

        return $html;
    }

    private static function sanitizeColumn(?string $column): ?string
    {
        if (!$column) {
            return null;
        }
        $clean = preg_replace('/[^a-z0-9_]+/i', '', $column);
        return $clean === '' ? null : $clean;
    }

    private static function normalizeModule(array $schema): string
    {
        $module = $schema['module'] ?? $schema['table'] ?? '';
        return strtolower(trim((string) $module));
    }

    private static function resolveOrgId(array $record): int
    {
        $orgId = (int) ($record['org_id'] ?? 0);
        if ($orgId > 0) {
            return $orgId;
        }
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        return (int) ($_SESSION['active_org_id'] ?? 0);
    }

    private static function mapExistingLines(PDO $db, string $module, int $rowId): array
    {
        $stmt = $db->prepare(
            'SELECT level, user_id FROM ' . self::LINE_TABLE . ' WHERE module = :module AND row_id = :row_id AND is_deleted = 0'
        );
        $stmt->execute([
            'module' => $module,
            'row_id' => $rowId,
        ]);
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $level = (int) ($row['level'] ?? 0);
            $user = (int) ($row['user_id'] ?? 0);
            if ($level <= 0 || $user <= 0) {
                continue;
            }
            $map[$level][$user] = true;
        }
        return $map;
    }

    private static function fetchMatrixRows(PDO $db, string $module, int $orgId, int $maxLevel): array
    {
        $stmt = $db->prepare(
            'SELECT * FROM ' . self::MATRIX_TABLE . ' WHERE module = :module AND is_deleted = 0 AND status = 1 AND level <= :max_level AND (org_id = :org_id OR org_id = 0)
             ORDER BY level ASC, CASE WHEN org_id = :org_id THEN 0 ELSE 1 END, id ASC'
        );
        $stmt->execute([
            'module' => $module,
            'org_id' => $orgId,
            'max_level' => $maxLevel,
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private static function resolveApproverIds(PDO $db, array $matrixRow): array
    {
        $userId = (int) ($matrixRow['user_id'] ?? 0);
        if ($userId > 0) {
            return [$userId];
        }
        $roleId = (int) ($matrixRow['role_id'] ?? 0);
        if ($roleId <= 0) {
            return [];
        }
        static $cache = [];
        if (isset($cache[$roleId])) {
            return $cache[$roleId];
        }
        $stmt = $db->prepare(
            'SELECT id FROM users WHERE role_id = :role AND (status = 1 OR status IS NULL) AND (is_deleted = 0 OR is_deleted IS NULL)'
        );
        $stmt->execute(['role' => $roleId]);
        $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        return $cache[$roleId] = $ids;
    }

    private static function maybeFinalizeParent(PDO $db, array $schema, array $config, int $rowId, ?int $actorId): void
    {
        $module = self::normalizeModule($schema);
        if ($module === '') {
            return;
        }
        $pending = $db->prepare(
            'SELECT COUNT(*) FROM ' . self::LINE_TABLE . ' WHERE module = :module AND row_id = :row_id AND approval_status <> :approved AND is_deleted = 0'
        );
        $pending->execute([
            'module' => $module,
            'row_id' => $rowId,
            'approved' => self::STATUS_APPROVED,
        ]);
        if ((int) $pending->fetchColumn() === 0) {
            self::maybeUpdateParentStatus($db, $schema, $config, $rowId, $config['approved_value'] ?? null, $actorId);
        }
    }

    private static function maybeUpdateParentStatus(PDO $db, array $schema, array $config, int $rowId, ?string $state, ?int $actorId): void
    {
        $field = $config['status_field'] ?? null;
        if (!$field || !$state) {
            return;
        }
        if (empty($schema['fields'][$field])) {
            return;
        }
        $table = $schema['table'] ?? null;
        if (!$table) {
            return;
        }
        $parts = ['`' . $field . '` = :state'];
        if (!empty($schema['fields']['updated'])) {
            $parts[] = '`updated` = NOW()';
        }
        if (!empty($schema['fields']['updatedby'])) {
            $parts[] = '`updatedby` = :actor';
        }
        $sql = 'UPDATE ' . $table . ' SET ' . implode(', ', $parts) . ' WHERE id = :id';
        $stmt = $db->prepare($sql);
        $stmt->execute([
            'state' => $state,
            'actor' => $actorId,
            'id' => $rowId,
        ]);
    }

    private static function resolvePendingLevel(array $lines): ?int
    {
        foreach ($lines as $line) {
            if (strtolower($line['approval_status'] ?? '') === self::STATUS_PENDING) {
                return (int) $line['level'];
            }
        }
        return null;
    }

    private static function formatUserName(array $line): string
    {
        $parts = [];
        if (!empty($line['first_name'])) {
            $parts[] = $line['first_name'];
        }
        if (!empty($line['last_name'])) {
            $parts[] = $line['last_name'];
        }
        $full = trim(implode(' ', $parts));
        if ($full !== '') {
            return $full;
        }
        if (!empty($line['username'])) {
            return $line['username'];
        }
        return 'User #' . ($line['user_id'] ?? '');
    }

    private static function currentUserId(): ?int
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        return isset($_SESSION['user']['id']) ? (int) $_SESSION['user']['id'] : null;
    }

    private static function pullFeedback(): ?array
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (empty($_SESSION['approval_feedback'])) {
            return null;
        }
        $feedback = $_SESSION['approval_feedback'];
        unset($_SESSION['approval_feedback']);
        $type = $feedback['type'] ?? 'info';
        $message = $feedback['message'] ?? '';
        return ['type' => $type, 'message' => $message];
    }
}
