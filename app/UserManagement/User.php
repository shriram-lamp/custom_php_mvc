<?php
require_once __DIR__ . '/../Core/PasswordPolicy.php';

class User extends Model {
    protected $table = 'users';

    public function findByUsername($username) {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE username = ?');
        $stmt->execute([$username]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function verifyPassword($user, $password) {
        if (!$user || !isset($user['password'])) {
            return false;
        }
        $stored = (string) $user['password'];
        if (preg_match('/^\$2[aby]\$/', $stored)) {
            return password_verify($password, $stored);
        }
        // Legacy plaintext row (predates password_hash adoption) — compare directly.
        return hash_equals($stored, (string) $password);
    }

    private function upgradePasswordHashIfNeeded(array $user, string $password): void {
        $stored = (string) ($user['password'] ?? '');
        if (preg_match('/^\$2[aby]\$/', $stored)) {
            return;
        }
        $stmt = $this->db->prepare('UPDATE users SET password = ? WHERE id = ?');
        $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    }

    public function login($username, $password) {
        $user = $this->findByUsername($username);
        if ($this->verifyPassword($user, $password)) {
            $this->upgradePasswordHashIfNeeded($user, $password);
            $_SESSION['user'] = [
                'id' => $user['id'],
                'username' => $user['username'],
                'role_id' => $user['role_id']
            ];

            // Fetch access rights by role
            $db = $this->db;
            $roleAccess = [];
            $stmt = $db->prepare('SELECT module, access FROM accessrights WHERE role_id = ?');
            $stmt->execute([$user['role_id']]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                if($row['access']=='') continue;
                $roleAccess[$row['module']] = $row['access'];
            }

            // Fetch access rights by user (overrides role)
            $userAccess = [];
            $stmt = $db->prepare('SELECT module, access FROM accessrights WHERE user_id = ?');
            $stmt->execute([$user['id']]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                 if($row['access']=='') continue;
                $userAccess[$row['module']] = $row['access'];
            }

            // Merge: user-specific overrides role-based
            $access = $roleAccess;
            foreach ($userAccess as $module => $acc) {
                $access[$module] = $acc;
            }
            $_SESSION['accessrights'] = $access;

            return true;
        }
        return false;
    }

    public function logout() {
        unset($_SESSION['user']);
    }

    /**
     * Self-service password change for the currently logged-in user.
     * Returns ['success' => bool, 'message' => string].
     */
    public function changeOwnPassword(int $userId, string $currentPassword, string $newPassword, string $confirmPassword): array {
        if ($newPassword === '' || $confirmPassword === '') {
            return ['success' => false, 'message' => 'New password is required.'];
        }
        if ($newPassword !== $confirmPassword) {
            return ['success' => false, 'message' => 'New password and confirmation do not match.'];
        }
        $policyError = PasswordPolicy::validate($newPassword);
        if ($policyError !== null) {
            return ['success' => false, 'message' => $policyError];
        }

        $stmt = $this->db->prepare('SELECT * FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$user) {
            return ['success' => false, 'message' => 'User not found.'];
        }
        if (!$this->verifyPassword($user, $currentPassword)) {
            return ['success' => false, 'message' => 'Current password is incorrect.'];
        }

        $update = $this->db->prepare('UPDATE users SET password = ? WHERE id = ?');
        $update->execute([password_hash($newPassword, PASSWORD_DEFAULT), $userId]);

        return ['success' => true, 'message' => 'Password updated successfully.'];
    }

    public function currentUser() {
        return $_SESSION['user'] ?? null;
    }
}
