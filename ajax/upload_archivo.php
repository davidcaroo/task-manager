<?php
// Endpoint AJAX para subir archivos de evidencia por tarea.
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
if ($tareaId <= 0 || !isset($_FILES['archivo'])) {
    echo json_encode(['success' => false, 'message' => 'Datos invalidos.']);
    exit;
}

if (!can_access_task($pdo, $tareaId)) {
    echo json_encode(['success' => false, 'message' => 'Sin permisos para esta tarea.']);
    exit;
}

$archivo = $_FILES['archivo'];
if ((int) $archivo['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['success' => false, 'message' => 'Error al subir archivo.']);
    exit;
}

$maxBytes = 5 * 1024 * 1024;
if ((int) $archivo['size'] > $maxBytes) {
    echo json_encode(['success' => false, 'message' => 'El archivo supera 5MB.']);
    exit;
}

$nombreOriginal = (string) $archivo['name'];
$ext = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));
$permitidas = allowed_file_extensions();
if (!in_array($ext, $permitidas, true)) {
    echo json_encode(['success' => false, 'message' => 'Extension no permitida.']);
    exit;
}

$uploadDir = __DIR__ . '/../uploads/';
if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
    echo json_encode(['success' => false, 'message' => 'No se pudo crear carpeta uploads.']);
    exit;
}

$nombreSeguro = preg_replace('/[^a-zA-Z0-9._-]/', '_', $nombreOriginal);
$nombreFinal = uniqid('', true) . '_' . $nombreSeguro;
$rutaFisica = $uploadDir . $nombreFinal;
$rutaBd = 'uploads/' . $nombreFinal;

if (!move_uploaded_file($archivo['tmp_name'], $rutaFisica)) {
    echo json_encode(['success' => false, 'message' => 'No se pudo guardar el archivo.']);
    exit;
}

$stmt = $pdo->prepare('INSERT INTO archivos (tarea_id, usuario_id, nombre_archivo, ruta) VALUES (:tarea_id, :usuario_id, :nombre_archivo, :ruta)');
$stmt->execute([
    ':tarea_id' => $tareaId,
    ':usuario_id' => current_user_id(),
    ':nombre_archivo' => $nombreOriginal,
    ':ruta' => $rutaBd,
]);

echo json_encode([
    'success' => true,
    'message' => 'Archivo subido correctamente.',
    'nombre_archivo' => $nombreOriginal,
    'ruta' => $rutaBd,
    'autor' => $_SESSION['nombre'] ?? 'Usuario',
    'created_at' => date('Y-m-d H:i:s'),
]);
