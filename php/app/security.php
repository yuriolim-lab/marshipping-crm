<?php
declare(strict_types=1);

function crm_json(int $status, array $payload): never {
    if (PHP_SAPI === 'cli' && $status >= 400) { fwrite(STDERR, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL); exit(1); }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function crm_input(): array {
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') return [];
    $data = json_decode($raw, true);
    if (!is_array($data)) crm_json(400, ['error' => 'invalid_json']);
    return $data;
}

function crm_require_method(string ...$methods): void {
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', $methods, true)) {
        header('Allow: ' . implode(', ', $methods));
        crm_json(405, ['error' => 'method_not_allowed']);
    }
}

function crm_user(): ?array {
    return isset($_SESSION['crm_user']) && is_array($_SESSION['crm_user'])
        ? $_SESSION['crm_user'] : null;
}

function crm_require_auth(): array {
    $user = crm_user();
    if (!$user || empty($user['active'])) crm_json(401, ['error' => 'authentication_required']);
    return $user;
}

function crm_require_role(array $roles): array {
    $user = crm_require_auth();
    if (!in_array($user['role'], $roles, true)) crm_json(403, ['error' => 'forbidden']);
    return $user;
}

function crm_csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}

function crm_require_csrf(): void {
    $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $known = $_SESSION['csrf_token'] ?? '';
    if (!is_string($provided) || !is_string($known) || $known === '' || !hash_equals($known, $provided)) {
        crm_json(419, ['error' => 'csrf_validation_failed']);
    }
}

function crm_audit(PDO $db, ?array $actor, string $event, string $target, ?string $targetId, ?int $projectId = null, ?array $after = null): void {
    $stmt = $db->prepare('INSERT INTO audit_logs (event_type, actor_id, actor_role, target_type, target_id, project_id, after_json) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        $event,
        $actor['id'] ?? null,
        $actor['role'] ?? null,
        $target,
        $targetId,
        $projectId,
        $after === null ? null : json_encode($after, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ]);
}

function crm_notify_user(PDO $db,int $userId,string $type,string $title,string $message,string $targetType, int $targetId): void {
    $q=$db->prepare('INSERT INTO notifications(user_id,type,title,message,target_type,target_id) SELECT id,?,?,?,?,? FROM users WHERE id=? AND active=1');
    $q->execute([$type,$title,$message,$targetType,$targetId,$userId]);
}
