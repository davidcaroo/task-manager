<?php
// Control de sesion, roles y permisos de acceso.
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

const SESSION_TIMEOUT_SECONDS = 3600;

if (isset($_SESSION['last_activity']) && (time() - (int) $_SESSION['last_activity']) > SESSION_TIMEOUT_SECONDS) {
    session_unset();
    session_destroy();
    session_start();
}
$_SESSION['last_activity'] = time();

function is_logged_in(): bool
{
    return isset($_SESSION['usuario_id']);
}

function require_login(): void
{
    if (!is_logged_in()) {
        header('Location: login.php');
        exit;
    }
}

function require_admin(): void
{
    require_login();

    if (($_SESSION['rol'] ?? '') !== 'admin') {
        header('Location: index.php');
        exit;
    }
}

function current_user_id(): int
{
    return (int) ($_SESSION['usuario_id'] ?? 0);
}

function current_user_role(): string
{
    return (string) ($_SESSION['rol'] ?? '');
}

function current_user_filial(): string
{
    return (string) ($_SESSION['filial'] ?? '');
}

function is_admin(): bool
{
    return current_user_role() === 'admin';
}

function can_access_task(PDO $pdo, int $tareaId): bool
{
    if (is_admin()) {
        return true;
    }

    $sql = 'SELECT id FROM tareas WHERE id = :id AND responsable_id = :usuario_id LIMIT 1';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':id' => $tareaId,
        ':usuario_id' => current_user_id(),
    ]);

    return (bool) $stmt->fetchColumn();
}
