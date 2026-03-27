<?php
declare(strict_types=1);

require_once __DIR__ . '/common.php';

$isAdmin = is_admin();
$periodo = report_periodo($_GET, false);
[$fechaInicio, $fechaFin] = report_rango_fechas($periodo, $_GET);
$filial = report_filial($_GET, $isAdmin);

$data = report_data_recurrentes($pdo, $isAdmin, $periodo, $fechaInicio, $fechaFin, $filial);

$chartLabels = [];
$chartCumplimiento = [];

foreach ($data as $row) {
    $chartLabels[] = $row['titulo'];
    $chartCumplimiento[] = (float) $row['cumplimiento'];
}

$queryExport = report_build_query([
    'tipo' => 'recurrentes',
    'periodo' => $periodo,
    'fecha_inicio' => $fechaInicio,
    'fecha_fin' => $fechaFin,
    'filial' => $filial,
]);

$pageTitle = 'Reporte: Recurrentes';
$basePath = '../';
$extraJs = ['https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js'];
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-sm-flex align-items-center justify-content-between mb-4">
    <h1 class="h3 mb-0 text-gray-800">Cumplimiento Recurrentes</h1>
    <div>
        <a class="btn btn-danger btn-sm" href="export_pdf.php?<?= e($queryExport) ?>"><i class="fas fa-file-pdf mr-1"></i>Exportar PDF</a>
        <a class="btn btn-success btn-sm" href="export_excel.php?<?= e($queryExport) ?>"><i class="fas fa-file-excel mr-1"></i>Exportar Excel</a>
    </div>
</div>

<div class="card shadow mb-4">
    <div class="card-body">
        <form method="get" class="form-row">
            <div class="form-group col-md-4">
                <label>Periodo</label>
                <select class="form-control" name="periodo">
                    <option value="semana" <?= $periodo === 'semana' ? 'selected' : '' ?>>Esta semana</option>
                    <option value="mes" <?= $periodo === 'mes' ? 'selected' : '' ?>>Este mes</option>
                </select>
            </div>
            <?php if ($isAdmin): ?>
                <div class="form-group col-md-4">
                    <label>Filial</label>
                    <select class="form-control" name="filial">
                        <option value="todas" <?= $filial === 'todas' ? 'selected' : '' ?>>Todas</option>
                        <option value="comercial" <?= $filial === 'comercial' ? 'selected' : '' ?>>Comercial</option>
                        <option value="logistica" <?= $filial === 'logistica' ? 'selected' : '' ?>>Logistica</option>
                    </select>
                </div>
            <?php endif; ?>
            <div class="form-group col-md-2 d-flex align-items-end">
                <button class="btn btn-primary btn-sm" type="submit">Filtrar</button>
            </div>
        </form>
    </div>
</div>

<div class="card shadow mb-4">
    <div class="card-body table-responsive">
        <p class="small text-muted mb-3">
            Esperadas se calcula en ventana activa: interseccion entre el periodo filtrado y la ventana de cada tarea (fecha inicio-fecha limite).
            Completadas se calcula por checks registrados por fecha objetivo.
        </p>
        <table class="table table-bordered table-sm">
            <thead class="thead-light">
                <tr>
                    <th>Tarea</th>
                    <th>Responsable</th>
                    <th>Filial</th>
                    <th>Frecuencia</th>
                    <th>Dias activos</th>
                    <th>Esperadas</th>
                    <th>Completadas</th>
                    <th>% Cumplimiento</th>
                    <th>Estado</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$data): ?>
                    <tr><td colspan="9" class="text-center">No hay tareas recurrentes para este filtro.</td></tr>
                <?php endif; ?>
                <?php foreach ($data as $row): ?>
                    <tr>
                        <td><?= e($row['titulo']) ?></td>
                        <td><?= e($row['responsable']) ?></td>
                        <td><?= e(filial_label((string) $row['filial'])) ?></td>
                        <td><?= e(ucfirst((string) $row['frecuencia_recurrencia'])) ?></td>
                        <td><?= (int) ($row['dias_activos'] ?? 0) ?></td>
                        <td><?= (int) $row['esperadas'] ?></td>
                        <td><?= (int) $row['completadas'] ?></td>
                        <td class="font-weight-bold"><?= number_format((float) $row['cumplimiento'], 2) ?>%</td>
                        <td><span class="badge badge-<?= e((string) $row['estado_badge']) ?>"><?= e((string) $row['estado_cumplimiento']) ?></span></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card shadow mb-4">
    <div class="card-header py-3"><h6 class="m-0 font-weight-bold text-primary">Cumplimiento por tarea recurrente (%)</h6></div>
    <div class="card-body" style="height: 420px;">
        <canvas id="chartRecurrentes"></canvas>
    </div>
</div>

<script>
window.addEventListener('load', function () {
    if (!window.Chart) {
        return;
    }

    const canvas = document.getElementById('chartRecurrentes');
    if (!canvas) {
        return;
    }

    const labels = <?= json_encode($chartLabels, JSON_UNESCAPED_UNICODE) ?>;
    const values = <?= json_encode($chartCumplimiento) ?>;
    const line100 = new Array(labels.length).fill(100);

    new Chart(canvas, {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [
                {
                    type: 'bar',
                    label: '% Cumplimiento',
                    data: values,
                    backgroundColor: '#4e73df'
                },
                {
                    type: 'line',
                    label: 'Meta 100%',
                    data: line100,
                    borderColor: '#1cc88a',
                    borderWidth: 2,
                    pointRadius: 0
                }
            ]
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                subtitle: {
                    display: true,
                    text: 'El porcentaje se calcula sobre esperadas en ventana activa del periodo.'
                }
            },
            scales: {
                x: {
                    beginAtZero: true,
                    suggestedMax: 120
                }
            }
        }
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
