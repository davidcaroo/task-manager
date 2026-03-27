<?php
// Endpoint AJAX para actualizar estado de tareas.
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

if (!is_logged_in()) {
    echo json_encode(['success' => false, 'error' => 'Sesion expirada.']);
    exit;
}

$rawInput = file_get_contents('php://input');
$payload = json_decode($rawInput ?: '', true);

if (!is_array($payload)) {
    echo json_encode(['success' => false, 'error' => 'JSON invalido.']);
    exit;
}

$tareaId = (int) ($payload['id'] ?? 0);
$estado = (string) ($payload['estado'] ?? '');
$estadosPermitidos = ['pendiente', 'en_progreso', 'completada', 'vencida'];

if ($tareaId <= 0 || !in_array($estado, $estadosPermitidos, true)) {
    echo json_encode(['success' => false, 'error' => 'Datos invalidos.']);
    exit;
}

if (!can_access_task($pdo, $tareaId)) {
    echo json_encode(['success' => false, 'error' => 'Sin permisos para esta tarea.']);
    exit;
}

try {
    $estadoDb = resolve_estado_for_db($pdo, $estado);
    if ($estadoDb === null) {
        echo json_encode(['success' => false, 'error' => 'El estado no es compatible con la base de datos.']);
        exit;
    }

    update_task_status($pdo, $tareaId, $estadoDb);

    echo json_encode(['success' => true]);
} catch (Throwable $e) {
    error_log('Error en ajax/update_estado.php: ' . $e->getMessage());
    echo json_encode(['success' => false, 'error' => 'No se pudo actualizar el estado.']);
}
