<?php
declare(strict_types=1);

function crm_login(PDO $db, array $input): array {
    $email = strtolower(trim((string)($input['email'] ?? '')));
    $password = (string)($input['password'] ?? '');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        crm_json(422, ['error' => 'email_and_password_required']);
    }
    $stmt = $db->prepare('SELECT id, name, email, password_hash, role, active FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    if (!$user || !$user['password_hash'] || !password_verify($password, $user['password_hash'])) {
        crm_json(401, ['error' => 'invalid_credentials']);
    }
    if (!(bool)$user['active']) crm_json(403, ['error' => 'account_inactive']);
    session_regenerate_id(true);
    unset($user['password_hash']);
    $user['active'] = (bool)$user['active'];
    $_SESSION['crm_user'] = $user;
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    $db->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$user['id']]);
    crm_audit($db, $user, 'auth.login', 'user', (string)$user['id']);
    return $user;
}

function crm_logout(PDO $db, array $user): void {
    crm_audit($db, $user, 'auth.logout', 'user', (string)$user['id']);
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'] ?? '', (bool)$params['secure'], (bool)$params['httponly']);
    }
    session_destroy();
}
