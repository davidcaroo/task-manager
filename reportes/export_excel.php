<?php
// Exportador CSV compatible con Excel para reportes.
declare(strict_types=1);

require_once __DIR__ . '/common.php';

$isAdmin = is_admin();
$tipo = trim((string) ($_GET['tipo'] ?? ''));
$tiposValidos = ['rendimiento', 'recurrentes', 'vencidas'];

if (!in_array($tipo, $tiposValidos, true)) {
    http_response_code(400);
    exit('Tipo de reporte invalido.');
}

$periodo = report_periodo($_GET, $tipo !== 'recurrentes');
[$fechaInicio, $fechaFin] = report_rango_fechas($periodo, $_GET);
$etiquetaPeriodo = report_etiqueta_periodo($periodo, $fechaInicio, $fechaFin);
$filial = report_filial($_GET, $isAdmin);
$responsable = report_responsable($_GET, $isAdmin);

$filename = 'reporte_' . $tipo . '_' . date('Ymd') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

echo "\xEF\xBB\xBF";

$handle = fopen('php://output', 'wb');
if ($handle === false) {
    exit;
}

$reportNameMap = [
    'rendimiento' => 'Reporte de Rendimiento por Empleado',
    'recurrentes' => 'Reporte de Cumplimiento Recurrentes',
    'vencidas' => 'Reporte de Tareas Vencidas',
];

fputcsv($handle, [$reportNameMap[$tipo] . ' - ' . $etiquetaPeriodo], ';');
if ($tipo === 'rendimiento') {
    fputcsv($handle, ['Definicion: A tiempo = fecha completado <= fecha limite. Con retraso = fecha completado > fecha limite.'], ';');
}
if ($tipo === 'recurrentes') {
    fputcsv($handle, ['Definicion: Esperadas se calcula en ventana activa (interseccion periodo filtrado y fecha inicio-fecha limite).'], ';');
}
if ($tipo === 'vencidas') {
    fputcsv($handle, ['Definicion: Dias vencida en completadas = fecha completado - fecha limite; no completadas = hoy - fecha limite.'], ';');
}
fputcsv($handle, [], ';');

if ($tipo === 'rendimiento') {
    $data = report_data_rendimiento($pdo, $isAdmin, $fechaInicio, $fechaFin, $filial);

    fputcsv($handle, ['Empleado', 'Filial', 'Asignadas (en ventana)', 'Completadas', 'A tiempo', 'Con retraso', 'Retraso prom. (dias)', 'Pendientes', 'Vencidas', '% Cumplimiento'], ';');

    foreach ($data as $row) {
        fputcsv($handle, [
            $row['nombre'],
            filial_label((string) $row['filial']),
            (int) $row['asignadas'],
            (int) $row['completadas'],
            (int) $row['a_tiempo'],
            (int) $row['con_retraso'],
            number_format((float) ($row['retraso_promedio_dias'] ?? 0), 2),
            (int) $row['pendientes'],
            (int) $row['vencidas'],
            number_format((float) $row['cumplimiento'], 2) . '%',
        ], ';');
    }
}

if ($tipo === 'recurrentes') {
    $data = report_data_recurrentes($pdo, $isAdmin, $periodo, $fechaInicio, $fechaFin, $filial);

    fputcsv($handle, ['Tarea', 'Responsable', 'Filial', 'Frecuencia', 'Dias activos', 'Esperadas', 'Completadas', '% Cumplimiento', 'Estado'], ';');

    foreach ($data as $row) {
        fputcsv($handle, [
            $row['titulo'],
            $row['responsable'],
            filial_label((string) $row['filial']),
            ucfirst((string) $row['frecuencia_recurrencia']),
            (int) ($row['dias_activos'] ?? 0),
            (int) $row['esperadas'],
            (int) $row['completadas'],
            number_format((float) $row['cumplimiento'], 2) . '%',
            $row['estado_cumplimiento'],
        ], ';');
    }
}

if ($tipo === 'vencidas') {
    $report = report_data_vencidas($pdo, $isAdmin, $fechaInicio, $fechaFin, $filial, $responsable);
    $rows = $report['rows'];

    fputcsv($handle, ['ID', 'Tarea', 'Responsable', 'Filial', 'Fecha limite', 'Dias vencida', 'Prioridad', 'Estado'], ';');

    foreach ($rows as $row) {
        fputcsv($handle, [
            (int) $row['id'],
            $row['titulo'],
            $row['responsable'],
            filial_label((string) $row['filial']),
            $row['fecha_limite'],
            (int) $row['dias_vencida'],
            prioridad_label((string) $row['prioridad']),
            estado_label((string) $row['estado']),
        ], ';');
    }
}

fclose($handle);
exit;
