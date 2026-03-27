<?php
// Exportador PDF de reportes usando TCPDF.
declare(strict_types=1);

require_once __DIR__ . '/common.php';

$tcpdfPath = __DIR__ . '/../tcpdf/tcpdf.php';
if (!file_exists($tcpdfPath)) {
    http_response_code(500);
    exit('TCPDF no encontrado. Copia la libreria en /tcpdf para habilitar esta exportacion.');
}

require_once $tcpdfPath;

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

class ReportPDF extends TCPDF
{
    public function Footer(): void
    {
        $this->SetY(-12);
        $this->SetFont('helvetica', 'I', 8);
        $this->Cell(0, 10, 'Generado por Task Manager - ' . date('d/m/Y H:i'), 0, false, 'C');
    }
}

$pdf = new ReportPDF('L', 'mm', 'A4', true, 'UTF-8', false);
$pdf->SetCreator('Task Manager');
$pdf->SetAuthor('Task Manager');
$pdf->SetTitle('Reporte ' . ucfirst($tipo));
$pdf->SetMargins(10, 10, 10);
$pdf->SetAutoPageBreak(true, 16);
$pdf->AddPage();

$logoPath = __DIR__ . '/../assets/img/logo.png';
if (file_exists($logoPath)) {
    $pdf->Image($logoPath, 10, 8, 26, 0, '', '', '', false, 300, '', false, false, 0, false, false, false);
}

$reportNameMap = [
    'rendimiento' => 'Reporte de Rendimiento por Empleado',
    'recurrentes' => 'Reporte de Cumplimiento Recurrentes',
    'vencidas' => 'Reporte de Tareas Vencidas y su Impacto',
];

$pdf->SetFont('helvetica', 'B', 13);
$pdf->Cell(0, 8, $reportNameMap[$tipo], 0, 1, 'C');
$pdf->SetFont('helvetica', '', 10);
$pdf->Cell(0, 6, 'Periodo: ' . $etiquetaPeriodo, 0, 1, 'C');
$pdf->Cell(0, 6, 'Fecha de generacion: ' . date('d/m/Y H:i'), 0, 1, 'C');
$pdf->SetFont('helvetica', '', 9);
if ($tipo === 'rendimiento') {
    $pdf->Cell(0, 6, 'A tiempo: fecha completado <= fecha limite. Con retraso: fecha completado > fecha limite.', 0, 1, 'C');
}
if ($tipo === 'recurrentes') {
    $pdf->Cell(0, 6, 'Esperadas en ventana activa: interseccion periodo filtrado y fecha inicio-fecha limite.', 0, 1, 'C');
}
if ($tipo === 'vencidas') {
    $pdf->Cell(0, 6, 'Dias vencida en completadas: completado - limite; no completadas: hoy - limite.', 0, 1, 'C');
}
$pdf->Ln(3);

$html = '';

if ($tipo === 'rendimiento') {
    $data = report_data_rendimiento($pdo, $isAdmin, $fechaInicio, $fechaFin, $filial);

    $html .= '<table border="1" cellpadding="4">';
    $html .= '<thead><tr style="font-weight:bold;background-color:#f2f2f2;">';
    $html .= '<th>Empleado</th><th>Filial</th><th>Asignadas (ventana)</th><th>Completadas</th><th>A tiempo</th><th>Con retraso</th><th>Retraso prom. (dias)</th><th>Pendientes</th><th>Vencidas</th><th>% Cumplimiento</th>';
    $html .= '</tr></thead><tbody>';

    foreach ($data as $row) {
        $html .= '<tr>';
        $html .= '<td>' . htmlspecialchars((string) $row['nombre']) . '</td>';
        $html .= '<td>' . htmlspecialchars(filial_label((string) $row['filial'])) . '</td>';
        $html .= '<td>' . (int) $row['asignadas'] . '</td>';
        $html .= '<td>' . (int) $row['completadas'] . '</td>';
        $html .= '<td>' . (int) $row['a_tiempo'] . '</td>';
        $html .= '<td>' . (int) $row['con_retraso'] . '</td>';
        $html .= '<td>' . number_format((float) ($row['retraso_promedio_dias'] ?? 0), 2) . '</td>';
        $html .= '<td>' . (int) $row['pendientes'] . '</td>';
        $html .= '<td>' . (int) $row['vencidas'] . '</td>';
        $html .= '<td>' . number_format((float) $row['cumplimiento'], 2) . '%</td>';
        $html .= '</tr>';
    }

    $html .= '</tbody></table>';
}

if ($tipo === 'recurrentes') {
    $data = report_data_recurrentes($pdo, $isAdmin, $periodo, $fechaInicio, $fechaFin, $filial);

    $html .= '<table border="1" cellpadding="4">';
    $html .= '<thead><tr style="font-weight:bold;background-color:#f2f2f2;">';
    $html .= '<th>Tarea</th><th>Responsable</th><th>Filial</th><th>Frecuencia</th><th>Dias activos</th><th>Esperadas</th><th>Completadas</th><th>% Cumplimiento</th><th>Estado</th>';
    $html .= '</tr></thead><tbody>';

    foreach ($data as $row) {
        $html .= '<tr>';
        $html .= '<td>' . htmlspecialchars((string) $row['titulo']) . '</td>';
        $html .= '<td>' . htmlspecialchars((string) $row['responsable']) . '</td>';
        $html .= '<td>' . htmlspecialchars(filial_label((string) $row['filial'])) . '</td>';
        $html .= '<td>' . htmlspecialchars(ucfirst((string) $row['frecuencia_recurrencia'])) . '</td>';
        $html .= '<td>' . (int) ($row['dias_activos'] ?? 0) . '</td>';
        $html .= '<td>' . (int) $row['esperadas'] . '</td>';
        $html .= '<td>' . (int) $row['completadas'] . '</td>';
        $html .= '<td>' . number_format((float) $row['cumplimiento'], 2) . '%</td>';
        $html .= '<td>' . htmlspecialchars((string) $row['estado_cumplimiento']) . '</td>';
        $html .= '</tr>';
    }

    $html .= '</tbody></table>';
}

if ($tipo === 'vencidas') {
    $report = report_data_vencidas($pdo, $isAdmin, $fechaInicio, $fechaFin, $filial, $responsable);
    $rows = $report['rows'];

    $html .= '<table border="1" cellpadding="4">';
    $html .= '<thead><tr style="font-weight:bold;background-color:#f2f2f2;">';
    $html .= '<th>ID</th><th>Tarea</th><th>Responsable</th><th>Filial</th><th>Fecha limite</th><th>Dias vencida</th><th>Prioridad</th><th>Estado</th>';
    $html .= '</tr></thead><tbody>';

    foreach ($rows as $row) {
        $html .= '<tr>';
        $html .= '<td>' . (int) $row['id'] . '</td>';
        $html .= '<td>' . htmlspecialchars((string) $row['titulo']) . '</td>';
        $html .= '<td>' . htmlspecialchars((string) $row['responsable']) . '</td>';
        $html .= '<td>' . htmlspecialchars(filial_label((string) $row['filial'])) . '</td>';
        $html .= '<td>' . htmlspecialchars(fecha_es((string) $row['fecha_limite'])) . '</td>';
        $html .= '<td>' . (int) $row['dias_vencida'] . '</td>';
        $html .= '<td>' . htmlspecialchars(prioridad_label((string) $row['prioridad'])) . '</td>';
        $html .= '<td>' . htmlspecialchars(estado_label((string) $row['estado'])) . '</td>';
        $html .= '</tr>';
    }

    $html .= '</tbody></table>';
}

$pdf->writeHTML($html, true, false, true, false, '');

$fileName = 'reporte_' . $tipo . '_' . date('Ymd_His') . '.pdf';
$pdf->Output($fileName, 'D');
exit;
