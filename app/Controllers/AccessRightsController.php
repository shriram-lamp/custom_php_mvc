<?php
require_once __DIR__ . '/../Core/Controller.php';
require_once __DIR__ . '/../Core/Database.php';

class AccessRightsController extends Controller {
    private array $menuModuleMap = [];
    protected $db;
    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
    }

    public function index() {
        $tab = $_GET['tab'] ?? 'roles';
        $content = $this->renderTabs($tab);
        $this->render('layout', ['content' => $content]);
    }

    protected function renderTabs($activeTab) {
        $tabDefinitions = [
            'roles' => [
                'label' => 'Roles',
                'content' => $this->renderAccessTable('role'),
            ],
            'users' => [
                'label' => 'Users',
                'content' => $this->renderAccessTable('user'),
            ],
        ];

        if (!isset($tabDefinitions[$activeTab])) {
            $activeTab = 'roles';
        }

        $html = '<div class="row">';
        $html .= '<div class="col-12">';
        $html .= '<div class="page-title-box d-sm-flex align-items-center justify-content-between">';
        $html .= '<div>';
        $html .= '<h4 class="mb-1">Access Rights</h4>';
        $html .= '<p class="text-muted mb-0">Manage module permissions at the role or user level.</p>';
        $html .= '</div>';
        $html .= '<div class="page-title-right">';
        $html .= '<ol class="breadcrumb m-0">';
        $html .= '<li class="breadcrumb-item"><a href="' . htmlspecialchars($this->getBaseUrl(), ENT_QUOTES) . '">Dashboard</a></li>';
        $html .= '<li class="breadcrumb-item"><a href="javascript:void(0);">User Management</a></li>';
        $html .= '<li class="breadcrumb-item active">Access Rights</li>';
        $html .= '</ol>';
        $html .= '</div>';
        $html .= '</div>';
        $html .= '</div>';
        $html .= '</div>';

        $html .= '<div class="card shadow-sm">';
        $html .= '<div class="card-body">';
        $html .= '<ul class="nav nav-tabs mb-3" role="tablist">';
        foreach ($tabDefinitions as $key => $definition) {
            $isActive = $activeTab === $key;
            $html .= '<li class="nav-item">';
            $html .= '<a class="nav-link ' . ($isActive ? 'active' : '') . '" data-bs-toggle="tab" href="#access-' . $key . '" role="tab" aria-selected="' . ($isActive ? 'true' : 'false') . '">' . $definition['label'] . '</a>';
            $html .= '</li>';
        }
        $html .= '</ul>';

        $html .= '<div class="tab-content text-muted">';
        foreach ($tabDefinitions as $key => $definition) {
            $isActive = $activeTab === $key;
            $paneClasses = 'tab-pane fade' . ($isActive ? ' show active' : '');
            $html .= '<div class="' . $paneClasses . '" id="access-' . $key . '" role="tabpanel">';
            $html .= $definition['content'];
            $html .= '</div>';
        }
        $html .= '</div>';
        $html .= '</div></div>';

        return $html;
    }

    private function getBaseUrl(): string
    {
        $config = include __DIR__ . '/../../config/config.php';
        return $config['app']['base_url'] ?? '/';
    }

    protected function renderAccessTable($mode) {
        // mode: 'role' or 'user'
        $modules = $this->getModulesWithMeta();
        $entities = $mode === 'role' ? $this->getRoles() : $this->getUsers();
        $entityKey = $mode === 'role' ? 'role_id' : 'user_id';
        $entityLabel = $mode === 'role' ? 'Role' : 'User';
        $accessOptions = ['view', 'create', 'edit', 'delete', 'approval', 'all'];
        // Fetch all access rights
        $accessRights = $this->getAccessRights($mode);
        static $accessScriptInjected = false;

        $groupedModules = $this->groupModulesByMenu($modules);
        $html = '<div class="d-flex flex-wrap align-items-center mb-3">';
        $html .= '<div class="me-auto">';
        $html .= '<div class="text-muted fs-sm">Filter by menu section</div>';
        $html .= '<select class="form-select form-select-sm" id="module-group-filter">';
        $html .= '<option value="all">Show all modules</option>';
        foreach ($groupedModules as $groupKey => $groupData) {
            $html .= '<option value="' . htmlspecialchars($groupKey) . '">' . htmlspecialchars($groupData['label']) . '</option>';
        }
        $html .= '</select>';
        $html .= '</div>';
        $html .= '</div>';

        foreach ($groupedModules as $groupKey => $groupData) {
            $html .= '<div class="module-group-block" data-group="' . htmlspecialchars($groupKey) . '">';
            $html .= '<h6 class="mb-3 text-uppercase text-muted">' . htmlspecialchars($groupData['label']) . '</h6>';
            $html .= '<div class="table-responsive mb-4">';
            $html .= '<table class="table table-striped align-middle mb-0">';
            $html .= '<thead class="table-light"><tr>';
            $html .= '<th scope="col">Module (Caption)</th>';
            foreach ($entities as $entity) {
                $html .= '<th scope="col">' . htmlspecialchars($entity['name']) . '</th>';
            }
            $html .= '</tr></thead><tbody>';
            foreach ($groupData['modules'] as $moduleMeta) {
                $moduleName = $moduleMeta['module'];
                $title = $moduleMeta['label'] ?? $moduleName;
                $caption = $moduleMeta['caption'] ?? $title;
                $html .= '<tr>';
                $html .= '<th scope="row">';
                $html .= '<div class="fw-semibold">' . htmlspecialchars($title) . '</div>';
                if ($caption && $caption !== $title) {
                    $html .= '<small class="text-muted">' . htmlspecialchars($caption) . '</small>';
                }
                $html .= '<div class="text-muted fs-xs">Key: ' . htmlspecialchars($moduleName) . '</div>';
                $html .= '</th>';
                foreach ($entities as $entity) {
                    $current = $accessRights[$entity['id']][$moduleName] ?? '';
                    $html .= '<td><form method="post" class="access-form d-inline">';
                    $html .= '<input type="hidden" name="mode" value="' . $mode . '">';
                    $html .= '<input type="hidden" name="' . $entityKey . '" value="' . $entity['id'] . '">';
                    $html .= '<input type="hidden" name="module" value="' . htmlspecialchars($moduleName) . '">';
                    $html .= '<select name="access" class="form-select form-select-sm access-select" data-entity="' . $entity['id'] . '" data-module="' . htmlspecialchars($moduleName) . '">';
                    $html .= '<option value="">None</option>';
                    foreach ($accessOptions as $opt) {
                        $selected = ($current === $opt) ? 'selected' : '';
                        $html .= '<option value="' . $opt . '" ' . $selected . '>' . ucfirst($opt) . '</option>';
                    }
                    $html .= '</select></form></td>';
                }
                $html .= '</tr>';
            }
            $html .= '</tbody></table>';
            $html .= '</div>';
            $html .= '</div>';
        }
        // JS for AJAX update
        if (!$accessScriptInjected) {
            $html .= "<script>\n";
            $html .= "(function(){\n";
            $html .= "document.querySelectorAll('.access-select').forEach(function(sel){\n";
            $html .= "  sel.addEventListener('change', function(e){\n";
            $html .= "    e.preventDefault();\n";
            $html .= "    var form = this.closest('form');\n";
            $html .= "    var data = new FormData(form);\n";
            $html .= "    fetch('?model=accessrights&action=updateAccess', {method: 'POST', body: data})\n";
            $html .= "      .then(r => r.text()).then(msg => {\n";
            $html .= "        var ok = msg.trim() === 'OK';\n";
            $html .= "        let feedback = document.createElement('span');\n";
            $html .= "        feedback.className = (ok ? 'text-success' : 'text-danger') + ' ms-2';\n";
            $html .= "        feedback.textContent = ok ? 'Saved' : 'Save failed';\n";
            $html .= "        form.appendChild(feedback);\n";
            $html .= "        setTimeout(() => feedback.remove(), ok ? 1200 : 4000);\n";
            $html .= "      })\n";
            $html .= "      .catch(function(){\n";
            $html .= "        let feedback = document.createElement('span');\n";
            $html .= "        feedback.className = 'text-danger ms-2';\n";
            $html .= "        feedback.textContent = 'Save failed';\n";
            $html .= "        form.appendChild(feedback);\n";
            $html .= "        setTimeout(() => feedback.remove(), 4000);\n";
            $html .= "      });\n";
            $html .= "  });\n";
            $html .= "});\n";
            $html .= "var filter = document.getElementById('module-group-filter');\n";
            $html .= "if(filter){\n";
            $html .= "  filter.addEventListener('change', function(){\n";
            $html .= "    var group = this.value;\n";
            $html .= "    document.querySelectorAll('.module-group-block').forEach(function(block){\n";
            $html .= "      block.style.display = (group === 'all' || block.getAttribute('data-group') === group) ? '' : 'none';\n";
            $html .= "    });\n";
            $html .= "  });\n";
            $html .= "}\n";
            $html .= "})();\n";
            $html .= "</script>";
            $accessScriptInjected = true;
        }
        return $html;
    }

    protected function getModulesWithMeta(): array
    {
        if (!empty($this->menuModuleMap)) {
            return $this->menuModuleMap;
        }

        $menu = include __DIR__ . '/../../config/menu.php';
        $flatMenu = $this->flattenMenu($menu);

        $schemasDir = __DIR__ . '/../Core/models/';
        $modules = [];
        foreach (glob($schemasDir . '*.schema.json') as $file) {
            $schema = json_decode(file_get_contents($file), true) ?: [];
            $moduleKey = $schema['module'] ?? basename($file, '.schema.json');
            $menuMeta = $flatMenu[$moduleKey] ?? [];
            $modules[$moduleKey] = array_merge(
                [
                    'module' => $moduleKey,
                    'label' => $schema['caption'] ?? ($schema['table'] ?? $moduleKey),
                    'caption' => $schema['caption'] ?? null,
                    'menu_group' => $menuMeta['menu_group'] ?? 'others',
                    'menu_label' => $menuMeta['label'] ?? null,
                ],
                $menuMeta
            );
        }

        $this->menuModuleMap = $modules;
        return $modules;
    }

    private function flattenMenu(array $menu, string $parentKey = ''): array
    {
        $flat = [];
        foreach ($menu as $item) {
            if (!empty($item['module'])) {
                $key = strtolower($item['module']);
                $flat[$key] = [
                    'module' => $key,
                    'label' => $item['label'] ?? $item['module'],
                    'caption' => $item['caption'] ?? null,
                    'menu_group' => $item['menu_group'] ?? $parentKey ?: 'custom',
                    'parent' => $parentKey,
                ];
            }
            if (!empty($item['children'])) {
                $flat = array_merge($flat, $this->flattenMenu($item['children'], $item['label'] ?? $parentKey));
            }
        }
        return $flat;
    }

    private function groupModulesByMenu(array $modules): array
    {
        $grouped = [];
        foreach ($modules as $module) {
            $groupKey = strtolower($module['parent'] ?? $module['menu_group'] ?? 'other');
            if (!isset($grouped[$groupKey])) {
                $grouped[$groupKey] = [
                    'label' => $module['parent'] ?? ucfirst($groupKey),
                    'modules' => [],
                ];
            }
            $grouped[$groupKey]['modules'][] = $module;
        }

        ksort($grouped);
        foreach ($grouped as &$group) {
            usort($group['modules'], fn($a, $b) => strcmp($a['label'], $b['label']));
        }

        return $grouped;
    }

    protected function getRoles() {
        $stmt = $this->db->query('SELECT id, name FROM roles');
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    protected function getUsers() {
        $stmt = $this->db->query('SELECT id, username as name FROM users');
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    protected function getAccessRights($mode) {
        $entityKey = $mode === 'role' ? 'role_id' : 'user_id';
        $stmt = $this->db->query('SELECT * FROM accessrights');
        $rights = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rights[$row[$entityKey]][$row['module']] = $row['access'];
        }
        return $rights;
    }

    public function updateAccess() {
        $mode = $_POST['mode'] ?? '';
        $entityKey = $mode === 'role' ? 'role_id' : 'user_id';
        $entityId = $_POST[$entityKey] ?? '';
        $module = $_POST['module'] ?? '';
        $access = $_POST['access'] ?? '';
        if (!$entityId || !$module) {
            http_response_code(400);
            echo 'ERROR: mode/entity/module required';
            exit;
        }
        try {
            // Check if exists
            $stmt = $this->db->prepare('SELECT id FROM accessrights WHERE ' . $entityKey . ' = ? AND module = ?');
            $stmt->execute([$entityId, $module]);
            $id = $stmt->fetchColumn();
            if ($id) {
                // Update
                $stmt = $this->db->prepare('UPDATE accessrights SET access = ?, updated = NOW() WHERE id = ?');
                $stmt->execute([$access, $id]);
            } else {
                // Insert
                $stmt = $this->db->prepare('INSERT INTO accessrights ( module, ' . $entityKey . ', access, created, updated) VALUES (?, ?, ?, NOW(), NOW())');
                $stmt->execute([$module, $entityId, $access]);
            }
            echo 'OK';
        } catch (Throwable $e) {
            http_response_code(500);
            echo 'ERROR: ' . $e->getMessage();
        }
        exit;
    }
}
