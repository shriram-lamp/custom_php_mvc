<?php

require_once __DIR__ . '/../Core/Database.php';

class AccessControl {
    protected static array $moduleAliases = [
        'entries'    => 'accounting',
        'gstr'       => 'commission',
        'tax_report' => 'commission',
    ];

    // Rights are reloaded from the DB once per request (not once per session), so edits made via
    // the Access Rights screen take effect on a user's next page load instead of only at re-login.
    protected static bool $sessionAccessLoadedThisRequest = false;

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
            'relationOptions' => true,
            'taxDefaults' => true,
            'voucherTypes' => true,
            'listVouchers' => true,
            'showVoucher' => true,
            'billOptions' => true,
            'commissionOptions' => true,
            'commissionDetails' => true,
            'debitNoteDetails' => true,
            'salesReport' => true,
            'companyLedgers' => true,
            'vendorLedgers' => true,
            'aggregateReimbursements' => false,
            'reimbursementForm' => false,
            'updateAccess' => false,
            'bulkPayment' => false,
            'b2cl' => true,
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
            'relationOptions' => true,
            'taxDefaults' => true,
            'voucherTypes' => true,
            'listVouchers' => true,
            'showVoucher' => true,
            'saveVoucherType' => true,
            'createVoucher' => true,
            'billOptions' => true,
            'commissionOptions' => true,
            'commissionDetails' => true,
            'debitNoteDetails' => true,
            'salesReport' => true,
            'companyLedgers' => true,
            'vendorLedgers' => true,
            'aggregateReimbursements' => true,
            'reimbursementForm' => true,
            'updateAccess' => true,
            'bulkPayment' => true,
            'b2cl' => true,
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
            'relationOptions' => true,
            'taxDefaults' => true,
            'voucherTypes' => true,
            'listVouchers' => true,
            'showVoucher' => true,
            'saveVoucherType' => true,
            'createVoucher' => true,
            'billOptions' => true,
            'commissionOptions' => true,
            'commissionDetails' => true,
            'debitNoteDetails' => true,
            'salesReport' => true,
            'companyLedgers' => true,
            'vendorLedgers' => true,
            'aggregateReimbursements' => true,
            'reimbursementForm' => true,
            'updateAccess' => true,
            'bulkPayment' => true,
            'b2cl' => true,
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
            'relationOptions' => true,
            'taxDefaults' => true,
            'voucherTypes' => true,
            'listVouchers' => true,
            'showVoucher' => true,
            'saveVoucherType' => false,
            'createVoucher' => false,
            'billOptions' => true,
            'commissionOptions' => true,
            'commissionDetails' => true,
            'debitNoteDetails' => true,
            'salesReport' => true,
            'companyLedgers' => true,
            'vendorLedgers' => true,
            'aggregateReimbursements' => true,
            'reimbursementForm' => true,
            'updateAccess' => true,
            'bulkPayment' => true,
            'b2cl' => true,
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
            'relationOptions' => true,
            'taxDefaults' => true,
            'voucherTypes' => true,
            'listVouchers' => true,
            'showVoucher' => true,
            'saveVoucherType' => true,
            'createVoucher' => true,
            'billOptions' => true,
            'commissionOptions' => true,
            'commissionDetails' => true,
            'debitNoteDetails' => true,
            'salesReport' => true,
            'companyLedgers' => true,
            'vendorLedgers' => true,
            'aggregateReimbursements' => true,
            'reimbursementForm' => true,
            'updateAccess' => true,
            'bulkPayment' => true,
            'b2cl' => true,
        ],
    ];
    

        // Check if user has access to a module (by module name or caption)
    public static function checkModuleAccess($module) {
        $module = self::resolveModuleAlias((string) $module);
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
        $module = self::resolveModuleAlias((string) $module);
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
        if (self::$sessionAccessLoadedThisRequest) {
            return;
        }
        self::reloadSessionAccessRights();
        self::$sessionAccessLoadedThisRequest = true;
    }

    protected static function resolveModuleAlias(string $module): string
    {
        $key = strtolower(trim($module));
        if ($key === '') {
            return $module;
        }
        return self::$moduleAliases[$key] ?? $module;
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
