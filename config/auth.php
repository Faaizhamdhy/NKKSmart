<?php
declare(strict_types=1);

require_once __DIR__ . '/app.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

if (session_status() === PHP_SESSION_NONE) {
    session_name(SESSION_NAME);

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => isset($_SERVER['HTTPS']),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

ensure_nkk_schema();

function current_admin(): ?array
{
    if (empty($_SESSION['admin_id'])) {
        return null;
    }
    $stmt = db()->prepare('SELECT id, username, full_name FROM admin WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => (int) $_SESSION['admin_id']]);
    $admin = $stmt->fetch();
    return $admin ?: null;
}

function require_login(): void
{
    if (!current_admin()) {
        redirect('login.php');
    }
}

function login(string $username, string $password): bool
{
    $stmt = db()->prepare('SELECT * FROM admin WHERE username = :username LIMIT 1');
    $stmt->execute(['username' => $username]);
    $admin = $stmt->fetch();

    if (!$admin) {
        return false;
    }

    $stored = (string) $admin['password'];
    $valid = false;

    if (strpos($stored, '$2y$') === 0 || strpos($stored, '$argon2') === 0) {
        $valid = password_verify($password, $stored);
    } else {
        $valid = hash_equals($stored, $password);
        if ($valid) {
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $update = db()->prepare('UPDATE admin SET password = :password WHERE id = :id');
            $update->execute(['password' => $newHash, 'id' => (int) $admin['id']]);
        }
    }

    if (!$valid) {
        return false;
    }

    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int) $admin['id'];
    $up = db()->prepare('UPDATE admin SET last_login = :last_login WHERE id = :id');
    $up->execute(['last_login' => now(), 'id' => (int) $admin['id']]);
    return true;
}

function logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool) $params['secure'], (bool) $params['httponly']);
    }
    session_destroy();
}
