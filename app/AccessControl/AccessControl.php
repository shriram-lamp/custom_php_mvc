<?php

require_once __DIR__ . '/../Core/Database.php';

class AccessControl {
    // Example permissions array: ['model' => ['role_id' => ['create' => true, 'edit' => false, ...]]]
    protected static $accesspermissions = [
        'view' =>  [
            'index' => true,
            'dynamic' => true,
            'show' => true,
            'create' => false,
            'store' => false,
            'edit' => false,
            'update' => false,
            'delete' => false,
            'relationDetails' => true,
            'voucherTypes' => true,
            'listVouchers' => true,
            'showVoucher' => true,
            'aggregateReimbursements' => false,
            'bulkPayment' => false,
        ],
        'create' =>  [
            'index' => true,
            'dynamic' => true,
            'show' => true,
            'create' => true,
            'store' => true,
            'edit' => false,
            'update' => false,
            'delete' => false,
            'relationDetails' => true,
            'voucherTypes' => true,
            'listVouchers' => true,
            'showVoucher' => true,
            'saveVoucherType' => true,
            'createVoucher' => true,
            'aggregateReimbursements' => true,
            'bulkPayment' => true,
        ],
        'edit' =>  [
            'index' => true,
            'dynamic' => true,
            'show' => true,
            'create' => true,
            'store' => true,
            'edit' => true,
            'update' => true,
            'delete' => false,
            'relationDetails' => true,
            'voucherTypes' => true,
            'listVouchers' => true,
            'showVoucher' => true,
            'saveVoucherType' => true,
            'createVoucher' => true,
            'aggregateReimbursements' => true,
            'bulkPayment' => true,
        ],
        'delete' =>  [
            'index' => true,
            'dynamic' => true,
            'show' => true,
            'create' => false,
            'store' => false,
            'edit' => false,
            'update' => false,
            'delete' => true,
            'relationDetails' => true,
            'voucherTypes' => true,
            'listVouchers' => true,
            'showVoucher' => true,
            'saveVoucherType' => false,
            'createVoucher' => false,
            'aggregateReimbursements' => true,
            'bulkPayment' => true,
        ],
        'all' =>  [
            'index' => true,
            'dynamic' => true,
            'show' => true,
            'create' => true,
            'store' => true,
            'edit' => true,
            'update' => true,
            'delete' => true,
            'relationDetails' => true,
            'voucherTypes' => true,
            'listVouchers' => true,
            'showVoucher' => true,
            'saveVoucherType' => true,
            'createVoucher' => true,
            'aggregateReimbursements' => true,
            'bulkPayment' => true,
        ],
    ];
    

        // Check if user has access to a module (by module name or caption)
    public static function checkModuleAccess($module) {
        if (empty($_SESSION['user'])) {
            return false;
        }
        self::ensureSessionAccess($module);
        if (empty($_SESSION['accessrights'])) {
            return false;
        }
        // Check by module (table) name or caption
        $access = $_SESSION['accessrights'];
        return isset($access[$module]) && !empty($access[$module]);
    }

    // Helper to block access (call at top of controller/action)
    public static function denyIfNoAccess($module) {
        if (!self::checkModuleAccess($module)) {
            http_response_code(403);
            $content = '<div class="alert alert-danger m-4">Access denied to this module.</div>';
            require __DIR__ . '/../Views/layout.php';
            exit;
        }
    }

    
    // Check if the user's access level for the module allows the action
    public static function can($module, $action, $user = null) {
        if ($user === null && !empty($_SESSION['user'])) {
            $user = $_SESSION['user'];
        }
        if (empty($user)) {
            return false;
        }
        self::ensureSessionAccess($module);
        if (empty($_SESSION['accessrights'][$module])) {
            return false;
        }
        $accessLevel = $_SESSION['accessrights'][$module];
        return !empty(self::$accesspermissions[$accessLevel][$action]);
    }

    protected static function ensureSessionAccess(string $module): void
    {
        if (isset($_SESSION['accessrights'][$module]) && $_SESSION['accessrights'][$module] !== '') {
            return;
        }
        self::reloadSessionAccessRights();
    }

    protected static function reloadSessionAccessRights(): void
    {
        if (empty($_SESSION['user'])) {
            return;
        }
        $roleId = $_SESSION['user']['role_id'] ?? null;
        $userId = $_SESSION['user']['id'] ?? null;
        $db = Database::getInstance()->getConnection();
        $access = [];
        if (!empty($roleId)) {
            $stmt = $db->prepare('SELECT module, access FROM accessrights WHERE role_id = ? AND access IS NOT NULL AND access <> ""');
            $stmt->execute([$roleId]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $access[$row['module']] = $row['access'];
            }
        }
        if (!empty($userId)) {
            $stmt = $db->prepare('SELECT module, access FROM accessrights WHERE user_id = ? AND access IS NOT NULL AND access <> ""');
            $stmt->execute([$userId]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $access[$row['module']] = $row['access'];
            }
        }
        $_SESSION['accessrights'] = $access;
    }
}
