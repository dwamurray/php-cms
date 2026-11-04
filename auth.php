<?php
// auth.php - Authentication helpers
require_once __DIR__ . '/config.php';

function isLoggedIn(): bool {
    return !empty($_SESSION['user_id']);
}

function getCurrentUser(): ?array {
    global $pdo;
    if (!isLoggedIn()) {
        return null;
    }
    static $user = null;
    if ($user === null) {
        $stmt = $pdo->prepare("SELECT id, username, email, role, is_active FROM users WHERE id = :id AND is_active = 1");
        $stmt->execute([':id' => $_SESSION['user_id']]);
        $user = $stmt->fetch() ?: null;
        if (!$user) {
            unset($_SESSION['user_id'], $_SESSION['role']);
        }
    }
    return $user;
}

function isAdmin(): bool {
    $user = getCurrentUser();
    return $user && $user['role'] === 'admin';
}

function isEditor(): bool {
    $user = getCurrentUser();
    return $user && in_array($user['role'], ['admin', 'editor'], true);
}

function hasPermission(string $permission): bool {
    $user = getCurrentUser();
    if (!$user) {
        return false;
    }
    return match ($user['role']) {
        'admin'  => true,
        'editor' => in_array($permission, ['create_post', 'edit_post', 'delete_post', 'view_posts'], true),
        default  => false,
    };
}

function login(string $username, string $password): bool {
    global $pdo;

    $stmt = $pdo->prepare("SELECT id, username, email, password_hash, role, is_active FROM users WHERE username = :username LIMIT 1");
    $stmt->execute([':username' => strtolower(trim($username))]);
    $user = $stmt->fetch();

    if ($user && $user['is_active'] && password_verify($password, $user['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['role']    = $user['role'];
        return true;
    }
    return false;
}

function registerUser(string $username, string $email, string $password, string $role = 'editor'): int|false {
    global $pdo;

    $username = strtolower(trim($username));
    $email    = strtolower(trim($email));

    if (strlen($username) < 3 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < MIN_PASSWORD_LENGTH) {
        return false;
    }

    $stmt = $pdo->prepare("SELECT id FROM users WHERE username = :username OR email = :email");
    $stmt->execute([':username' => $username, ':email' => $email]);
    if ($stmt->fetch()) {
        return false;
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $role = in_array($role, ['admin', 'editor'], true) ? $role : 'editor';

    $stmt = $pdo->prepare("INSERT INTO users (username, email, password_hash, role) VALUES (:username, :email, :hash, :role)");
    $stmt->execute([
        ':username' => $username,
        ':email'    => $email,
        ':hash'     => $hash,
        ':role'     => $role,
    ]);
    return (int)$pdo->lastInsertId();
}

function logout(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

function requireLogin(string $redirect = '/admin/dashboard.php'): void {
    if (!isLoggedIn()) {
        $_SESSION['login_redirect'] = $redirect;
        header('Location: ' . BASE_URL . '/admin/login.php');
        exit;
    }
}

function requireAdmin(): void {
    requireLogin();
    if (!isAdmin()) {
        http_response_code(403);
        die('Access Denied. Administrators only.');
    }
}

function requireEditor(): void {
    requireLogin();
    if (!isEditor()) {
        http_response_code(403);
        die('Access Denied.');
    }
}
