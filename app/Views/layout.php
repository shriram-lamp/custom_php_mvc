<?php
require_once __DIR__ . '/../Core/MenuRegistry.php';
require_once __DIR__ . '/../Core/Database.php';
require_once __DIR__ . '/../Core/PasswordPolicy.php';
use App\Core\MenuRegistry;

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$organisations = [];
$activeOrganisation = $_SESSION['active_org'] ?? null;
try {
    $db = Database::getInstance()->getConnection();
    $orgSql = 'SELECT id, firm_name FROM organisations WHERE (is_deleted = 0 OR is_deleted IS NULL) ORDER BY firm_name';
    $orgStmt = $db->query($orgSql);
    if ($orgStmt) {
        $organisations = $orgStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
} catch (Throwable $e) {
    $organisations = [];
}

if (!empty($organisations)) {
    $orgIds = array_column($organisations, 'id');
    if (empty($activeOrganisation) || !in_array($activeOrganisation['id'], $orgIds, true)) {
        $primaryOrg = $organisations[0];
        $activeOrganisation = [
            'id' => (int) $primaryOrg['id'],
            'name' => $primaryOrg['firm_name'] ?? ('Org #' . $primaryOrg['id']),
        ];
        $_SESSION['active_org'] = $activeOrganisation;
        $_SESSION['active_org_id'] = $activeOrganisation['id'];
    } else {
        $_SESSION['active_org_id'] = $activeOrganisation['id'];
    }
}

$activeOrganisationName = $activeOrganisation['name'] ?? 'Select Firm';

$config = include __DIR__ . '/../../config/config.php';
$baseUrl = $config['app']['base_url'] ?? '/';
$normalizedBase = '/' . trim($baseUrl, '/');
if ($normalizedBase === '//') {
    $normalizedBase = '/';
}
$publicRoot = rtrim($normalizedBase, '/');
if ($publicRoot === '') {
    $publicRoot = '/';
}
$rootGuess = $publicRoot === '/' ? '/' : dirname($publicRoot);
$appRoot = rtrim($rootGuess, '/') . '/';
if ($appRoot === '//') {
    $appRoot = '/';
}
$templateAssets = $appRoot . 'admin-ui-template/assets/';

$accessModules = isset($_SESSION['accessrights']) ? array_keys($_SESSION['accessrights']) : [];
$sidebarMenu = MenuRegistry::sidebar($accessModules);
$buildMenuUrl = function (?string $route) use ($baseUrl) {
    if (empty($route)) {
        return 'javascript:void(0);';
    }

    if (preg_match('/^(https?:)?\/\//i', $route)) {
        return $route;
    }

    if ($route[0] === '?') {
        return $baseUrl . $route;
    }

    if ($route[0] === '/') {
        return $route;
    }

    $base = rtrim($baseUrl, '/');
    return $base . '/' . ltrim($route, '/');
};

$normalizeModelSlug = static function (?string $value): string {
    return $value === null ? '' : str_replace('-', '_', strtolower($value));
};
$currentModelSlug = $normalizeModelSlug($_GET['model'] ?? null);
$currentUri = $_SERVER['REQUEST_URI'] ?? '';
$currentPath = parse_url($currentUri, PHP_URL_PATH) ?? '/';

$isRouteActive = function (?string $route) use ($normalizeModelSlug, $currentModelSlug, $currentPath, $baseUrl) {
    if (empty($route)) {
        return false;
    }
    if ($route[0] === '?') {
        $queryString = ltrim($route, '?');
        parse_str($queryString, $params);
        if (!empty($params['model'])) {
            return $normalizeModelSlug($params['model']) === $currentModelSlug;
        }
        return false;
    }
    $routeUrl = $route;
    if (!preg_match('/^(https?:)?\/\//i', $route)) {
        $routeUrl = rtrim($baseUrl, '/') . '/' . ltrim($route, '/');
    }
    $routePath = parse_url($routeUrl, PHP_URL_PATH) ?? $routeUrl;
    return rtrim($routePath, '/') === rtrim($currentPath, '/');
};

$isAuthenticated = !empty($_SESSION['user']);
$userName = $isAuthenticated ? ($_SESSION['user']['username'] ?? 'User') : '';
$userRoleName = '';
if ($isAuthenticated && !empty($_SESSION['user']['role_id'])) {
    try {
        $roleStmt = $db->prepare('SELECT name FROM roles WHERE id = ? LIMIT 1');
        $roleStmt->execute([(int) $_SESSION['user']['role_id']]);
        $userRoleName = (string) ($roleStmt->fetchColumn() ?: '');
    } catch (Throwable $e) {
        $userRoleName = '';
    }
}
$isModalLayout = (($_GET['layout'] ?? '') === 'modal');

if ($isModalLayout) {
    ?>
    <!doctype html>
    <html lang="en" data-bs-theme="light">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Quick Create</title>
        <link rel="shortcut icon" href="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>images/favicon.ico">
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link id="fontsLink" href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
        <link href="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>css/bootstrap.min.css" rel="stylesheet" type="text/css">
        <link href="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>css/icons.min.css" rel="stylesheet" type="text/css">
        <link href="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>css/app.min.css" rel="stylesheet" type="text/css">
        <link href="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>css/custom.min.css" rel="stylesheet" type="text/css">
    </head>
    <body class="bg-light" style="font-family: var(--vz-body-font-family, 'Poppins', system-ui);">
        <div class="container-fluid py-3 px-3 px-lg-4">
            <?php if (isset($content)) echo $content; ?>
        </div>
        <script src="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>libs/bootstrap/js/bootstrap.bundle.min.js"></script>
        <script src="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>js/plugins.js"></script>
        <script src="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>js/app.js"></script>
    </body>
    </html>
    <?php
    return;
}
?>
<!doctype html>
<html lang="en" data-layout="vertical" data-sidebar="dark" data-sidebar-size="lg" data-preloader="disable" data-theme="default" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $isAuthenticated ? 'Dashboard | Custom Admin' : 'Custom PHP MVC'; ?></title>
    <link rel="shortcut icon" href="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>images/favicon.ico">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link id="fontsLink" href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>js/layout.js"></script>
    <link href="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>css/bootstrap.min.css" rel="stylesheet" type="text/css">
    <link href="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>css/icons.min.css" rel="stylesheet" type="text/css">
    <link href="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>css/app.min.css" rel="stylesheet" type="text/css">
    <link href="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>css/custom.min.css" rel="stylesheet" type="text/css">
    <style>
        .quick-create-group {
            align-items: stretch;
            flex-wrap: nowrap;
        }
        .quick-create-group select.form-select,
        .quick-create-group .choices {
            flex: 1 1 auto;
            min-width: 0;
        }
        .quick-create-group .choices {
            width: 100%;
        }
        .quick-create-group .choices .choices__inner {
            flex: 1 1 auto;
            border-top-right-radius: 0;
            border-bottom-right-radius: 0;
        }
        .quick-create-group .btn {
            border-top-left-radius: 0;
            border-bottom-left-radius: 0;
            flex: 0 0 auto;
            align-self: stretch;
            display: flex;
            align-items: center;
            padding-left: 1rem;
            padding-right: 1rem;
        }
    </style>
</head>

<body>
<?php if (!$isAuthenticated): ?>
    <?php if (isset($content)) echo $content; ?>
<?php else: ?>
    <div id="layout-wrapper">
        <header id="page-topbar">
            <div class="layout-width">
                <div class="navbar-header">
                    <div class="d-flex">
                        <div class="navbar-brand-box horizontal-logo">
                            <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES) ?>" class="logo logo-dark">
                                <span class="logo-sm">
                                    <img src="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>images/logo-sm.png" alt="logo" height="22">
                                </span>
                                <span class="logo-lg">
                                    <img src="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>images/logo-dark.png" alt="logo" height="22">
                                </span>
                            </a>
                            <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES) ?>" class="logo logo-light">
                                <span class="logo-sm">
                                    <img src="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>images/logo-sm.png" alt="logo" height="22">
                                </span>
                                <span class="logo-lg">
                                    <img src="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>images/logo-light.png" alt="logo" height="22">
                                </span>
                            </a>
                        </div>

                        <button type="button" class="btn btn-sm px-3 fs-16 header-item vertical-menu-btn topnav-hamburger shadow-none" id="topnav-hamburger-icon">
                            <span class="hamburger-icon">
                                <span></span>
                                <span></span>
                                <span></span>
                            </span>
                        </button>

                        <?php if (!empty($activeOrganisationName)): ?>
                            <div class="ms-3 d-none d-md-inline-flex align-items-center gap-2">
                                <i class="ph-buildings fs-4 text-muted"></i>
                                <span class="fw-semibold text-body"><?= htmlspecialchars($activeOrganisationName, ENT_QUOTES) ?></span>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="d-flex align-items-center">
                        <div class="dropdown ms-1 header-item d-none d-sm-flex">
                            <button type="button" class="btn btn-icon btn-topbar btn-ghost-dark rounded-circle" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                <i class="ph-buildings fs-2xl"></i>
                            </button>
                            <div class="dropdown-menu dropdown-menu-end" style="min-width: 240px;">
                                <h6 class="dropdown-header d-flex align-items-center justify-content-between">
                                    <span>Select Firm</span>
                                    <?php if (!empty($activeOrganisationName) && $activeOrganisationName !== 'Select Firm'): ?>
                                        <span class="badge bg-primary-subtle text-primary"><?= htmlspecialchars($activeOrganisationName, ENT_QUOTES) ?></span>
                                    <?php endif; ?>
                                </h6>
                                <?php if (empty($organisations)): ?>
                                    <div class="px-3 pb-2 text-muted fs-sm">No organisations available.</div>
                                <?php else: ?>
                                    <?php foreach ($organisations as $org): ?>
                                        <?php
                                        $orgId = (int) ($org['id'] ?? 0);
                                        $orgName = $org['firm_name'] ?? ('Org #' . $orgId);
                                        $isActiveOrg = !empty($activeOrganisation) && (int) ($activeOrganisation['id'] ?? 0) === $orgId;
                                        ?>
                                        <a class="dropdown-item d-flex align-items-center justify-content-between<?= $isActiveOrg ? ' active fw-semibold' : '' ?>"
                                           href="<?= htmlspecialchars($baseUrl, ENT_QUOTES) ?>?action=switch_org&amp;org_id=<?= $orgId ?>"
                                           data-org-switch="<?= $orgId ?>">
                                            <span><?= htmlspecialchars($orgName, ENT_QUOTES) ?></span>
                                            <?php if ($isActiveOrg): ?><i class="bi bi-check-lg text-success ms-2"></i><?php endif; ?>
                                        </a>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="dropdown ms-1 header-item d-none d-sm-flex">
                            <button type="button" class="btn btn-icon btn-topbar btn-ghost-dark rounded-circle" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                <i class=" ph-calendar-check  fs-2xl"></i>
                            </button>
                            <div class="dropdown-menu dropdown-menu-end" style="min-width: 240px;">
                                <h6 class="dropdown-header">Date Range</h6>
                                <a class="dropdown-item" href="#">Today</a>
                                <a class="dropdown-item" href="#">This Week</a>
                                <a class="dropdown-item" href="#">This Month</a>
                                <div class="dropdown-divider"></div>
                                <div class="px-3 pb-2">
                                    <label class="form-label text-muted fs-xs">Custom window</label>
                                    <input type="text" class="form-control form-control-sm mb-2" placeholder="From" data-provider="flatpickr" data-date-format="d M, Y">
                                    <input type="text" class="form-control form-control-sm mb-2" placeholder="To" data-provider="flatpickr" data-date-format="d M, Y">
                                    <button type="button" class="btn btn-primary btn-sm w-100">Apply</button>
                                </div>
                            </div>
                        </div>

                        <div class="ms-1 header-item d-none d-sm-flex">
                            <button type="button" class="btn btn-icon btn-topbar btn-ghost-dark rounded-circle" data-toggle="fullscreen">
                                <i class="bi bi-arrows-fullscreen fs-lg"></i>
                            </button>
                        </div>

                        <div class="dropdown ms-1 header-item">
                            <button type="button" class="btn btn-icon btn-topbar btn-ghost-dark rounded-circle mode-layout" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                <i class="bi bi-sun align-middle fs-3xl"></i>
                            </button>
                            <div class="dropdown-menu p-2 dropdown-menu-end" id="light-dark-mode">
                                <a href="#" class="dropdown-item" data-mode="light"><i class="bi bi-sun align-middle me-2"></i>Light</a>
                                <a href="#" class="dropdown-item" data-mode="dark"><i class="bi bi-moon align-middle me-2"></i>Dark</a>
                                <a href="#" class="dropdown-item" data-mode="auto"><i class="bi bi-moon-stars align-middle me-2"></i>Auto</a>
                            </div>
                        </div>

                        <div class="dropdown ms-sm-3 header-item topbar-user">
                            <button type="button" class="btn shadow-none" id="page-header-user-dropdown" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                <span class="d-flex align-items-center">
                                    <img class="rounded-circle header-profile-user" src="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>images/users/avatar-1.jpg" alt="Avatar">
                                    <span class="text-start ms-xl-2">
                                        <span class="d-none d-xl-inline-block ms-1 fw-medium user-name-text"><?= htmlspecialchars($userName, ENT_QUOTES) ?></span>
                                        <span class="d-none d-xl-block ms-1 fs-sm user-name-sub-text"><?= htmlspecialchars($userRoleName !== '' ? $userRoleName : 'User', ENT_QUOTES) ?></span>
                                    </span>
                                </span>
                            </button>
                            <div class="dropdown-menu dropdown-menu-end">
                                <h6 class="dropdown-header">Welcome <?= htmlspecialchars($userName, ENT_QUOTES) ?>!</h6>
                                <a class="dropdown-item" href="javascript:void(0);" data-bs-toggle="modal" data-bs-target="#changePasswordModal"><i class="mdi mdi-key-outline text-muted fs-lg align-middle me-1"></i> <span class="align-middle">Change Password</span></a>
                                <div class="dropdown-divider"></div>
                                <a class="dropdown-item" href="<?= htmlspecialchars($baseUrl, ENT_QUOTES) ?>?action=logout"><i class="mdi mdi-logout text-muted fs-lg align-middle me-1"></i> <span class="align-middle">Logout</span></a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        <div class="app-menu navbar-menu">
            <div class="navbar-brand-box">
                <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES) ?>" class="logo logo-dark">
                    <span class="logo-sm">
                        <img src="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>images/logo-sm.png" alt="logo" height="22">
                    </span>
                    <span class="logo-lg">
                        <img src="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>images/logo-dark.png" alt="logo" height="22">
                    </span>
                </a>
                <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES) ?>" class="logo logo-light">
                    <span class="logo-sm">
                        <img src="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>images/logo-sm.png" alt="logo" height="22">
                    </span>
                    <span class="logo-lg">
                        <img src="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>images/logo-light.png" alt="logo" height="22">
                    </span>
                </a>
                <button type="button" class="btn btn-sm p-0 fs-3xl header-item float-end btn-vertical-sm-hover" id="vertical-hover">
                    <i class="ri-record-circle-line"></i>
                </button>
            </div>
            <div id="scrollbar">
                <div class="container-fluid">
                    <ul class="navbar-nav" id="navbar-nav">
                        <li class="menu-title"><span>Main Menu</span></li>
                        <?php foreach ($sidebarMenu as $item): ?>
                            <?php $hasChildren = !empty($item['children']); ?>
                            <?php $iconClass = $item['menu_icon'] ?? 'ph-stack'; ?>
                            <?php $itemKey = $item['key'] ?? preg_replace('/[^a-z0-9_-]/i', '', strtolower($item['label'] ?? uniqid('menu'))); ?>
                            <?php $isDirectActive = !$hasChildren && $isRouteActive($item['route'] ?? null); ?>
                            <?php if ($hasChildren): ?>
                                <?php
                                $collapseId = 'menu-' . $itemKey;
                                $childActive = false;
                                foreach ($item['children'] as $childCandidate) {
                                    if ($isRouteActive($childCandidate['route'] ?? null)) {
                                        $childActive = true;
                                        break;
                                    }
                                }
                                ?>
                                <li class="nav-item">
                                    <a class="nav-link menu-link<?= $childActive ? ' active' : '' ?>" href="#<?= htmlspecialchars($collapseId, ENT_QUOTES) ?>" data-bs-toggle="collapse" role="button" aria-expanded="<?= $childActive ? 'true' : 'false' ?>">
                                        <i class="<?= htmlspecialchars($iconClass, ENT_QUOTES) ?>"></i> <span><?= htmlspecialchars($item['label'], ENT_QUOTES) ?></span>
                                    </a>
                                    <div class="collapse menu-dropdown<?= $childActive ? ' show' : '' ?>" id="<?= htmlspecialchars($collapseId, ENT_QUOTES) ?>" data-bs-parent="#navbar-nav">
                                        <ul class="nav nav-sm flex-column">
                                            <?php foreach ($item['children'] as $child): ?>
                                                <?php $childIcon = $child['menu_icon'] ?? null; ?>
                                                <?php $isChildActive = $isRouteActive($child['route'] ?? null); ?>
                                                <li class="nav-item">
                                                    <a href="<?= htmlspecialchars($buildMenuUrl($child['route'] ?? null), ENT_QUOTES) ?>" class="nav-link<?= $isChildActive ? ' active' : '' ?>" data-menu-group="<?= htmlspecialchars($child['menu_group'] ?? '', ENT_QUOTES) ?>">
                                                        <?php if (!empty($childIcon)): ?><i class="<?= htmlspecialchars($childIcon, ENT_QUOTES) ?> me-2"></i><?php endif; ?><?= htmlspecialchars($child['label'], ENT_QUOTES) ?>
                                                    </a>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                </li>
                            <?php else: ?>
                                <li class="nav-item">
                                    <a class="nav-link menu-link<?= $isDirectActive ? ' active' : '' ?>" href="<?= htmlspecialchars($buildMenuUrl($item['route'] ?? null), ENT_QUOTES) ?>">
                                        <i class="<?= htmlspecialchars($iconClass, ENT_QUOTES) ?>"></i> <span><?= htmlspecialchars($item['label'], ENT_QUOTES) ?></span>
                                    </a>
                                </li>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
            <div class="sidebar-background"></div>
        </div>
        <div class="vertical-overlay"></div>

        <div class="main-content">
            <div class="page-content">
                <?php if (isset($content)) echo $content; ?>
            </div>
            <footer class="footer">
                <div class="container-fluid">
                    <div class="row">
                        <div class="col-sm-6">
                            <script>document.write(new Date().getFullYear())</script> © Custom Admin.
                        </div>
                        <div class="col-sm-6">
                            <div class="text-sm-end d-none d-sm-block">
                                Powered by <a href="https://lamphub.com" target="_blank">LAMPHub</a>
                            </div>
                        </div>
                    </div>
                </div>
            </footer>
        </div>
    </div>

    <button class="btn btn-dark btn-icon" id="back-to-top">
        <i class="bi bi-caret-up fs-3xl"></i>
    </button>

    <div id="preloader" class="d-none">
        <div id="status">
            <div class="spinner-border text-primary avatar-sm" role="status">
                <span class="visually-hidden">Loading...</span>
            </div>
        </div>
    </div>

    <div class="modal fade bs-example-modal-lg" id="quickCreateModal" tabindex="-1" role="dialog" aria-hidden="true" aria-labelledby="quickCreateTitle">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="quickCreateTitle" data-quick-create-title>Quick Create</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" data-quick-create-body>
                    <div class="py-5 text-center text-muted" data-quick-create-placeholder>
                        <div class="spinner-border text-primary mb-3" role="status"></div>
                        <p class="mb-0">Loading form...</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="changePasswordModal" tabindex="-1" aria-hidden="true" aria-labelledby="changePasswordTitle">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form id="changePasswordForm">
                    <div class="modal-header">
                        <h5 class="modal-title" id="changePasswordTitle">Change Password</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="alert d-none" data-change-password-alert></div>
                        <div class="mb-3">
                            <label class="form-label">Current Password</label>
                            <input type="password" class="form-control" name="current_password" required autocomplete="current-password">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">New Password</label>
                            <input type="password" class="form-control" name="new_password" required minlength="8" pattern="<?= htmlspecialchars(PasswordPolicy::PATTERN, ENT_QUOTES) ?>" title="<?= htmlspecialchars(PasswordPolicy::DESCRIPTION, ENT_QUOTES) ?>" autocomplete="new-password">
                            <div class="form-text"><?= htmlspecialchars(PasswordPolicy::DESCRIPTION, ENT_QUOTES) ?></div>
                        </div>
                        <div class="mb-0">
                            <label class="form-label">Confirm New Password</label>
                            <input type="password" class="form-control" name="confirm_password" required minlength="8" autocomplete="new-password">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-link text-muted" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" data-change-password-submit>Update Password</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
    (function () {
        var modalEl = document.getElementById('changePasswordModal');
        var form = document.getElementById('changePasswordForm');
        if (!modalEl || !form) { return; }
        var alertEl = modalEl.querySelector('[data-change-password-alert]');
        var submitBtn = modalEl.querySelector('[data-change-password-submit]');

        modalEl.addEventListener('show.bs.modal', function () {
            form.reset();
            alertEl.classList.add('d-none');
        });

        form.addEventListener('submit', function (evt) {
            evt.preventDefault();
            alertEl.classList.add('d-none');
            submitBtn.disabled = true;
            var originalText = submitBtn.textContent;
            submitBtn.textContent = 'Updating...';

            fetch('?action=change_password', {
                method: 'POST',
                headers: { 'Accept': 'application/json' },
                body: new FormData(form)
            })
                .then(function (resp) { return resp.json().then(function (data) { return { ok: resp.ok, data: data }; }); })
                .then(function (result) {
                    alertEl.classList.remove('d-none', 'alert-success', 'alert-danger');
                    alertEl.classList.add(result.data.success ? 'alert-success' : 'alert-danger');
                    alertEl.textContent = result.data.message || (result.data.success ? 'Password updated.' : 'Unable to update password.');
                    if (result.data.success) {
                        form.reset();
                        setTimeout(function () {
                            var instance = bootstrap.Modal.getInstance(modalEl);
                            if (instance) { instance.hide(); }
                        }, 1200);
                    }
                })
                .catch(function () {
                    alertEl.classList.remove('d-none', 'alert-success');
                    alertEl.classList.add('alert-danger');
                    alertEl.textContent = 'Unable to update password. Please try again.';
                })
                .finally(function () {
                    submitBtn.disabled = false;
                    submitBtn.textContent = originalText;
                });
        });
    })();
    </script>
<?php endif; ?>

    <script src="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>libs/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>libs/simplebar/simplebar.min.js"></script>
    <script src="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>js/plugins.js"></script>
    <script src="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>libs/list.js/list.min.js"></script>
    <script src="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>libs/echarts/echarts.min.js"></script>
    <script src="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>libs/apexcharts/apexcharts.min.js"></script>
    <script src="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>js/pages/dashboard-real-estate.init.js"></script>
    <script src="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>js/pages/dashboard-logistics.init.js"></script>
    <script src="<?= htmlspecialchars($templateAssets, ENT_QUOTES) ?>js/app.js"></script>
    <script>
    (function () {
        var modalEl = document.getElementById('quickCreateModal');
        var modalBody = modalEl ? modalEl.querySelector('[data-quick-create-body]') : null;
        var titleEl = modalEl ? modalEl.querySelector('[data-quick-create-title]') : null;
        var modal = (modalEl && typeof bootstrap !== 'undefined') ? new bootstrap.Modal(modalEl) : null;
        var currentField = null;
        var skeletonMarkup = '<div class="py-5 text-center text-muted" data-quick-create-placeholder>'
            + '<div class="spinner-border text-primary mb-3" role="status"></div>'
            + '<p class="mb-0">Loading form...</p>'
            + '</div>';
        var escapeAttr = (window.CSS && typeof CSS.escape === 'function')
            ? CSS.escape
            : function (value) {
                return String(value).replace(/[^a-zA-Z0-9_\-]/g, '_');
            };

        function triggerChange(element) {
            if (!element) {
                return;
            }
            try {
                var event = new Event('change', { bubbles: true });
                element.dispatchEvent(event);
            } catch (err) {
                var legacy = document.createEvent('HTMLEvents');
                legacy.initEvent('change', true, false);
                element.dispatchEvent(legacy);
            }
        }

        function hydrateQuickChoices(root) {
            if (typeof Choices === 'undefined') {
                return;
            }
            var scope = root && typeof root.querySelectorAll === 'function' ? root : document;
            scope.querySelectorAll('[data-quick-choices="true"]').forEach(function (element) {
                if (element.__choicesInstance) {
                    return;
                }
                var config = {};
                if (element.dataset.choicesSearchFalse === 'true') {
                    config.searchEnabled = false;
                }
                if (element.dataset.choicesSearchTrue === 'true') {
                    config.searchEnabled = true;
                }
                if (element.dataset.choicesRemoveitem === 'true') {
                    config.removeItemButton = true;
                }
                if (element.dataset.choicesTextUniqueTrue === 'true') {
                    config.duplicateItemsAllowed = false;
                }
                element.__choicesInstance = new Choices(element, config);
            });
        }

        function ensureChoicesInstance(element) {
            if (!element) {
                return null;
            }
            if (element.__choicesInstance) {
                return element.__choicesInstance;
            }
            if (element.choices) {
                element.__choicesInstance = element.choices;
                return element.__choicesInstance;
            }
            return null;
        }

        function setModalState(state, message) {
            if (!modalBody) {
                return;
            }
            if (state === 'loading') {
                modalBody.innerHTML = skeletonMarkup;
                return;
            }
            if (state === 'error') {
                modalBody.innerHTML = '<div class="p-4"><div class="alert alert-danger mb-0">'
                    + (message || 'Something went wrong.')
                    + '</div></div>';
            }
        }

        function setSubmitState(form, isLoading) {
            var submit = form ? form.querySelector('[type="submit"]') : null;
            if (!submit) {
                return;
            }
            if (isLoading) {
                if (!submit.dataset.originalHtml) {
                    submit.dataset.originalHtml = submit.innerHTML;
                }
                submit.disabled = true;
                submit.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status"></span>Saving';
            } else {
                submit.disabled = false;
                if (submit.dataset.originalHtml) {
                    submit.innerHTML = submit.dataset.originalHtml;
                }
            }
        }

        function setModalContent(html) {
            if (!modalBody) {
                return;
            }
            modalBody.innerHTML = html;
            hydrateQuickChoices(modalBody);
            attachQuickCreateForm(modalBody);
        }

        function attachQuickCreateForm(scope) {
            if (!scope) {
                return;
            }
            var form = scope.querySelector('form');
            if (!form || form.dataset.quickCreateBound === '1') {
                return;
            }
            form.dataset.quickCreateBound = '1';
            form.addEventListener('submit', function (evt) {
                evt.preventDefault();
                submitQuickCreateForm(form);
            });
            var cancelBtn = form.querySelector('[data-quick-create-cancel="true"]');
            if (cancelBtn) {
                cancelBtn.addEventListener('click', function (evt) {
                    evt.preventDefault();
                    if (modal) {
                        modal.hide();
                    }
                });
            }
        }

        function submitQuickCreateForm(form) {
            if (!form) {
                return;
            }
            setSubmitState(form, true);
            var formData = new FormData(form);
            if (!formData.has('quick_create')) {
                formData.append('quick_create', '1');
            }
            fetch(form.action, {
                method: form.method || 'POST',
                body: formData,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            }).then(function (response) {
                var contentType = response.headers.get('content-type') || '';
                if (contentType.indexOf('application/json') !== -1) {
                    return response.json();
                }
                return response.text().then(function (html) {
                    return { html: html };
                });
            }).then(function (payload) {
                if (payload && payload.type === 'quick-create-success') {
                    handleQuickCreateSuccess(payload);
                    if (modal) {
                        modal.hide();
                    }
                    return;
                }
                if (payload && typeof payload.html === 'string') {
                    setModalContent(payload.html);
                } else {
                    setModalState('error', 'Unable to save record.');
                }
            }).catch(function () {
                setModalState('error', 'Unable to save record.');
            }).finally(function () {
                setSubmitState(form, false);
            });
        }

        function handleQuickCreateSuccess(data) {
            var select = null;
            if (currentField && currentField.selectId) {
                select = document.getElementById(currentField.selectId);
            }
            if (!select && data.field) {
                select = document.querySelector('[name="' + escapeAttr(data.field) + '"]');
            }
            if (!select) {
                return;
            }
            var match = null;
            for (var i = 0; i < select.options.length; i++) {
                if (String(select.options[i].value) === String(data.value)) {
                    match = select.options[i];
                    break;
                }
            }
            if (!match) {
                match = new Option(data.label, data.value, true, true);
                select.add(match);
            } else {
                match.selected = true;
            }
            var choicesInstance = ensureChoicesInstance(select);
            if (choicesInstance && typeof choicesInstance.setChoices === 'function') {
                choicesInstance.setChoices([
                    { value: String(data.value), label: data.label, selected: true, disabled: false }
                ], 'value', 'label', false);
                if (typeof choicesInstance.setChoiceByValue === 'function') {
                    choicesInstance.setChoiceByValue(String(data.value));
                }
            } else {
                select.value = data.value;
            }
            triggerChange(select);
        }

        function loadQuickCreateForm(url, trigger) {
            if (!url) {
                return;
            }
            if (!modal || !modalBody) {
                window.location.href = url;
                return;
            }
            setModalState('loading');
            if (titleEl) {
                titleEl.textContent = (trigger && trigger.getAttribute('title')) || 'Quick Create';
            }
            modal.show();
            fetch(url, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            }).then(function (response) {
                if (!response.ok) {
                    throw new Error('Failed');
                }
                return response.text();
            }).then(function (html) {
                setModalContent(html);
            }).catch(function () {
                setModalState('error', 'Unable to load form.');
            });
        }

        function resetQuickCreateModal() {
            if (modalBody) {
                modalBody.innerHTML = skeletonMarkup;
            }
            currentField = null;
            if (titleEl) {
                titleEl.textContent = 'Quick Create';
            }
        }

        hydrateQuickChoices(document);
        if ('MutationObserver' in window) {
            var observer = new MutationObserver(function (records) {
                for (var idx = 0; idx < records.length; idx++) {
                    var entry = records[idx];
                    for (var n = 0; n < entry.addedNodes.length; n++) {
                        var added = entry.addedNodes[n];
                        if (!(added instanceof Element)) {
                            continue;
                        }
                        if (added.matches('[data-quick-choices="true"]') || added.querySelector('[data-quick-choices="true"]')) {
                            hydrateQuickChoices(added);
                            return;
                        }
                    }
                }
            });
            observer.observe(document.body, { childList: true, subtree: true });
        }

        document.addEventListener('click', function (evt) {
            var trigger = evt.target.closest('[data-quick-create-trigger="true"]');
            if (!trigger) {
                return;
            }
            var quickUrl = trigger.getAttribute('data-quick-url');
            if (!quickUrl) {
                return;
            }
            evt.preventDefault();
            currentField = {
                field: trigger.getAttribute('data-target-field') || '',
                selectId: trigger.getAttribute('data-target-select') || ''
            };
            loadQuickCreateForm(quickUrl, trigger);
        });

        window.addEventListener('message', function (event) {
            var data = event.data || {};
            if (data.type !== 'quick-create-success') {
                return;
            }
            handleQuickCreateSuccess(data);
            if (modal) {
                modal.hide();
            }
        });

        if (modalEl) {
            modalEl.addEventListener('hidden.bs.modal', resetQuickCreateModal);
        }
    })();
    </script>
    <script>
    (function () {
        var orgLinks = document.querySelectorAll('[data-org-switch]');
        if (!orgLinks.length) {
            return;
        }
        var sendSwitchRequest = function (orgId, fallbackUrl) {
            return fetch('?action=switch_org', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ org_id: orgId })
            }).then(function (response) {
                if (!response.ok) {
                    throw new Error('Request failed');
                }
                return response.json();
            }).then(function (payload) {
                if (!payload || payload.success !== true) {
                    throw new Error('Switch rejected');
                }
                return payload;
            }).catch(function () {
                if (fallbackUrl) {
                    window.location.href = fallbackUrl;
                }
                throw new Error('fallback-navigation');
            });
        };
        orgLinks.forEach(function (link) {
            link.addEventListener('click', function (evt) {
                evt.preventDefault();
                var orgId = this.getAttribute('data-org-switch');
                var fallbackUrl = this.getAttribute('href');
                if (!orgId) {
                    if (fallbackUrl) {
                        window.location.href = fallbackUrl;
                    }
                    return;
                }
                sendSwitchRequest(orgId, fallbackUrl).then(function () {
                    window.location.reload();
                }).catch(function (err) {
                    if (err && err.message === 'fallback-navigation') {
                        return;
                    }
                    if (fallbackUrl) {
                        window.location.href = fallbackUrl;
                    }
                });
            });
        });
    })();
    </script>
</body>
</html>
