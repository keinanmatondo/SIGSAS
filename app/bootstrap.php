<?php
declare(strict_types=1);

$configPath = dirname(__DIR__) . '/config/database.php';
if (!is_file($configPath)) {
    http_response_code(503);
    exit('Configuration manquante. Copiez config/database.example.php vers config/database.php.');
}
$dbConfig = require $configPath;
$dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s',
    $dbConfig['host'], $dbConfig['port'], $dbConfig['database'], $dbConfig['charset']);

try {
    $pdo = new PDO($dsn, $dbConfig['username'], $dbConfig['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $exception) {
    error_log('SIGSAS database error: ' . $exception->getMessage());
    http_response_code(500);
    exit('Connexion à la base impossible. Vérifiez config/database.php.');
}

$isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_name('SIGSASSESSID');
session_set_cookie_params([
    'lifetime' => 0, 'path' => '/', 'secure' => $isHttps,
    'httponly' => true, 'samesite' => 'Lax',
]);
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function e(?string $value): string {
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function redirect(string $path): never {
    header('Location: ' . $path);
    exit;
}
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}
function verify_csrf(): void {
    $posted = $_POST['csrf_token'] ?? '';
    if (!is_string($posted) || !hash_equals(csrf_token(), $posted)) {
        http_response_code(419);
        exit('Jeton CSRF invalide. Rechargez la page.');
    }
}
function current_user(): ?array {
    return $_SESSION['user'] ?? null;
}
function require_login(): array {
    $user = current_user();
    if (!$user) redirect('index.php?page=login');
    return $user;
}
function require_role(array $roles): array {
    $user = require_login();
    if (!in_array($user['role'], $roles, true)) {
        http_response_code(403);
        exit('Accès refusé.');
    }
    return $user;
}
function audit(PDO $pdo, ?int $userId, string $action, ?string $entity = null, ?int $entityId = null, ?string $details = null): void {
    $stmt = $pdo->prepare('INSERT INTO audit_logs (user_id,action,entity_type,entity_id,details,ip_address) VALUES (?,?,?,?,?,?)');
    $stmt->execute([$userId,$action,$entity,$entityId,$details,$_SERVER['REMOTE_ADDR'] ?? null]);
}
function role_label(string $role): string {
    return [
        'admin' => 'Administrateur',
        'coordinator' => 'Coordonnateur de Zone',
        'area_agent' => 'Agent d’aire',
        'reader' => 'Lecteur',
    ][$role] ?? $role;
}
function can_access_zone(array $user, int $zoneId): bool {
    return $user['role'] === 'admin' || ($user['role'] === 'reader' && empty($user['zone_id'])) || (int)($user['zone_id'] ?? 0) === $zoneId;
}
function can_access_area(array $user, int $areaId, PDO $pdo): bool {
    if ($user['role'] === 'admin' || ($user['role'] === 'reader' && empty($user['zone_id']))) return true;
    if ($user['role'] === 'area_agent') return (int)($user['area_id'] ?? 0) === $areaId;
    $stmt = $pdo->prepare('SELECT zone_id FROM health_areas WHERE id=?');
    $stmt->execute([$areaId]);
    $zoneId = $stmt->fetchColumn();
    return $zoneId !== false && (int)$user['zone_id'] === (int)$zoneId;
}
function flash(string $message, string $type = 'success'): void {
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}
function take_flash(): ?array {
    $value = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $value;
}
