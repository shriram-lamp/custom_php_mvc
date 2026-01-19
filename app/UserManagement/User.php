<?php
class User extends Model {
    protected $table = 'users';

    public function findByUsername($username) {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE username = ?');
        $stmt->execute([$username]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function verifyPassword($user, $password) {
        // Use password_hash in production
        return $user && $user['password'] === $password;
    }

    public function login($username, $password) {
        $user = $this->findByUsername($username);
        if ($this->verifyPassword($user, $password)) {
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

    public function currentUser() {
        return $_SESSION['user'] ?? null;
    }
}
