<?php
// Endpoint AJAX para crear comentarios en tareas.
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

if (!is_logged_in()) {
    echo json_encode(['success' => false, 'message' => 'Sesion expirada.']);
    exit;
}

$tareaId = (int) ($_POST['tarea_id'] ?? 0);
$contenido = trim((string) ($_POST['contenido'] ?? ''));

if ($tareaId <= 0 || $contenido === '') {
    echo json_encode(['success' => false, 'message' => 'Contenido obligatorio.']);
    exit;
}

if (!can_access_task($pdo, $tareaId)) {
    echo json_encode(['success' => false, 'message' => 'Sin permisos para esta tarea.']);
    exit;
}

$stmt = $pdo->prepare('INSERT INTO comentarios (tarea_id, usuario_id, contenido) VALUES (:tarea_id, :usuario_id, :contenido)');
$stmt->execute([
    ':tarea_id' => $tareaId,
    ':usuario_id' => current_user_id(),
    ':contenido' => $contenido,
]);

echo json_encode([
    'success' => true,
    'message' => 'Comentario agregado.',
    'autor' => $_SESSION['nombre'] ?? 'Usuario',
    'created_at' => date('Y-m-d H:i:s'),
    'contenido' => nl2br(e($contenido)),
]);
