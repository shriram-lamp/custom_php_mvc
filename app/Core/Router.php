<?php

require_once __DIR__ . '/../Core/Database.php';

class Router {
    public function dispatch() {
        session_start();
        require_once __DIR__ . '/../Core/Model.php';
        require_once __DIR__ . '/../UserManagement/User.php';
        $userModel = new User();
        $action = $_GET['action'] ?? '';
        // Redirect to login if not authenticated and not on login/logout
        if (empty($_SESSION['user']) && !in_array($action, ['login', 'logout'])) {
            header('Location: ?action=login');
            exit;
        }
        if ($action === 'login') {
            $error = '';
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $username = $_POST['username'] ?? '';
                $password = $_POST['password'] ?? '';
                if ($userModel->login($username, $password)) {
                    header('Location: index.php');
                    exit;
                } else {
                    $error = 'Invalid username or password.';
                }
            }
            ob_start();
            require __DIR__ . '/../Views/login.php';
            $content = ob_get_clean();
            require __DIR__ . '/../Views/layout.php';
            return;
        } elseif ($action === 'logout') {
            $userModel->logout();
            header('Location: index.php');
            exit;
        }

        if ($action === 'switch_org') {
            $this->handleOrgSwitch();
            return;
        }

        if ($action === 'change_password') {
            $this->handleChangePassword($userModel);
            return;
        }

        $model = $_GET['model'] ?? null;
        if ($model !== null) {
            $model = str_replace('-', '_', $model);
        }
        $action = $_GET['action'] ?? 'index';
        $id = $_GET['id'] ?? null;

        

        if ($model === null) {
            
            ob_start();
            require __DIR__ . '/../Views/dashboard.php';
            $content = ob_get_clean();
            require __DIR__ . '/../Views/layout.php';
            return;
        }else{
            require_once __DIR__ . '/../AccessControl/AccessControl.php';
        AccessControl::denyIfNoAccess($model); // Block if no module access
        if (!AccessControl::can($model, $action)) {
            http_response_code(403);
            $content = '<div class="alert alert-danger m-4">Access denied to this module.</div>';
            require __DIR__ . '/../Views/layout.php';
            exit;
        }
        }

        [$controllerClass, $controllerFile] = self::resolveControllerPath($model);

        if ($controllerFile && file_exists($controllerFile)) {
            require_once $controllerFile;
            $controller = new $controllerClass();
        } else {
            require_once __DIR__ . '/AutoCrudController.php';
            $controller = new AutoCrudController($model);
        }

        // Map action to method
        if (method_exists($controller, $action)) {
            if (in_array($action, ['show', 'edit', 'update', 'delete']) && $id !== null) {
                if ($action === 'update') {
                    $controller->$action($id, $_POST);
                } else {
                    $controller->$action($id);
                }
            } elseif (in_array($action, ['store'])) {
                $controller->$action($_POST);
            } else {
                $controller->$action();
            }
        } else {
            http_response_code(404);
            echo 'Action not found.';
        }
    }

    private function handleOrgSwitch(): void
    {
        if (empty($_SESSION['user'])) {
            $this->respondOrgSwitch(false, 'Unauthorized');
            return;
        }

        $orgId = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $orgId = $_POST['org_id'] ?? null;
            if ($orgId === null) {
                $payload = json_decode(file_get_contents('php://input') ?: '{}', true);
                if (is_array($payload) && isset($payload['org_id'])) {
                    $orgId = $payload['org_id'];
                }
            }
        } else {
            $orgId = $_GET['org_id'] ?? null;
        }

        $orgId = (int) ($orgId ?? 0);
        if ($orgId <= 0) {
            $this->respondOrgSwitch(false, 'Invalid organisation.');
            return;
        }

        try {
            $db = Database::getInstance()->getConnection();
            $stmt = $db->prepare('SELECT id, firm_name FROM organisations WHERE id = ? LIMIT 1');
            $stmt->execute([$orgId]);
            $organisation = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$organisation) {
                $this->respondOrgSwitch(false, 'Organisation not found.');
                return;
            }
            $_SESSION['active_org'] = [
                'id' => (int) $organisation['id'],
                'name' => $organisation['firm_name'] ?? ('Org #' . $organisation['id']),
            ];
            $_SESSION['active_org_id'] = (int) $organisation['id'];
            $this->respondOrgSwitch(true, null, $_SESSION['active_org']);
        } catch (Throwable $e) {
            $this->respondOrgSwitch(false, 'Unable to switch organisation.');
        }
    }

    private function respondOrgSwitch(bool $success, ?string $message = null, ?array $payload = null): void
    {
        $response = ['success' => $success];
        if (!$success && $message !== null) {
            $response['message'] = $message;
        }
        if ($success && $payload !== null) {
            $response['organisation'] = $payload;
        }
        $wantsJson = (stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false)
            || (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false)
            || (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest')
            || $_SERVER['REQUEST_METHOD'] === 'POST';
        if ($wantsJson) {
            header('Content-Type: application/json; charset=UTF-8');
            http_response_code($success ? 200 : 400);
            echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        if (!$success) {
            $_SESSION['flash_error'] = $message;
        }
        header('Location: index.php');
        exit;
    }

    private function handleChangePassword(User $userModel): void
    {
        if (empty($_SESSION['user'])) {
            $this->respondChangePassword(false, 'Unauthorized');
            return;
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->respondChangePassword(false, 'Method not allowed.');
            return;
        }

        $userId = (int) ($_SESSION['user']['id'] ?? 0);
        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        $result = $userModel->changeOwnPassword($userId, $currentPassword, $newPassword, $confirmPassword);
        $this->respondChangePassword($result['success'], $result['message']);
    }

    private function respondChangePassword(bool $success, string $message): void
    {
        $wantsJson = (stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false)
            || (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false)
            || (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest')
            || $_SERVER['REQUEST_METHOD'] === 'POST';
        if ($wantsJson) {
            header('Content-Type: application/json; charset=UTF-8');
            http_response_code($success ? 200 : 400);
            echo json_encode(['success' => $success, 'message' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        $_SESSION[$success ? 'flash_success' : 'flash_error'] = $message;
        header('Location: index.php');
        exit;
    }

    private static function resolveControllerPath(string $model): array
    {
        $normalized = str_replace('_', ' ', strtolower($model));
        $candidates = [];
        $candidates[] = str_replace(' ', '', ucwords($normalized)) . 'Controller';
        $candidates[] = ucfirst($model) . 'Controller';
        $registry = self::controllerRegistry();
        foreach ($candidates as $candidate) {
            $key = strtolower($candidate);
            if (isset($registry[$key])) {
                return [$registry[$key]['class'], $registry[$key]['path']];
            }
        }
        $fallback = $candidates[0];
        return [$fallback, __DIR__ . '/../Controllers/' . $fallback . '.php'];
    }

    private static function controllerRegistry(): array
    {
        static $registry = null;
        if ($registry !== null) {
            return $registry;
        }
        $registry = [];
        foreach (glob(__DIR__ . '/../Controllers/*Controller.php') as $file) {
            $class = basename($file, '.php');
            $registry[strtolower($class)] = ['class' => $class, 'path' => $file];
        }
        return $registry;
    }

}
