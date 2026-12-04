<?php
declare(strict_types=1);

namespace DuckTracking\Model\Security;

use Nette\Database\Connection;
use Nette\Security\SimpleIdentity;

final class Accounts
{
    public function __construct(private Connection $db, private string $key) {}

    public function create(string $name, string $password): void
    {
        $this->db->query('INSERT INTO users ?', [
            'username' => trim($name),
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        ]);
    }

    public function verify(string $name, string $password, string $address): ?SimpleIdentity
    {
        if (!$this->allowAttempt(trim($name), $address)) {
            return null;
        }
        $user = $this->db->fetch('SELECT id, username, password_hash FROM users WHERE username = ?', trim($name));
        $hash = $user->password_hash ?? '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
        if (!password_verify($password, $hash) || !$user) {
            return null;
        }
        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $this->db->query('UPDATE users SET password_hash = ? WHERE id = ? AND password_hash = ?',
                password_hash($password, PASSWORD_DEFAULT), $user->id, $hash);
        }
        return new SimpleIdentity($user->id, data: ['username' => $user->username]);
    }

    private function allowAttempt(string $name, string $address): bool
    {
        return $this->db->transaction(function () use ($name, $address) {
            $allowed = true;
            foreach (['account' => mb_strtolower($name), 'address' => $address] as $scope => $value) {
                $digest = hash_hmac('sha256', $value, $this->key, true);
                $this->db->query('INSERT INTO login_limits VALUES (?, ?, 1, UTC_TIMESTAMP() + INTERVAL 10 MINUTE)
                    ON DUPLICATE KEY UPDATE attempts = IF(expires_at <= UTC_TIMESTAMP(), 1, attempts + 1),
                    expires_at = IF(expires_at <= UTC_TIMESTAMP(), VALUES(expires_at), expires_at)', $scope, $digest);
                $count = $this->db->fetchField('SELECT attempts FROM login_limits WHERE scope = ? AND key_hash = ?', $scope, $digest);
                $allowed = $allowed && $count <= ($scope === 'account' ? 10 : 50);
            }
            return $allowed;
        });
    }
}
