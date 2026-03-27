<?php
// Reporte de rendimiento por empleado.
declare(strict_types=1);

require_once __DIR__ . '/common.php';

$isAdmin = is_admin();
$periodo = report_periodo($_GET, true);
[$fechaInicio, $fechaFin] = report_rango_fechas($periodo, $_GET);
$filial = report_filial($_GET, $isAdmin);

$data = report_data_rendimiento($pdo, $isAdmin, $fechaInicio, $fechaFin, $filial);

$chartLabels = [];
$chartATiempo = [];
$chartRetraso = [];
$chartVencidas = [];

foreach ($data as $row) {
    $chartLabels[] = $row['nombre'];
    $chartATiempo[] = (int) $row['a_tiempo'];
    $chartRetraso[] = (int) $row['con_retraso'];
    $chartVencidas[] = (int) $row['vencidas'];
}

$queryExport = report_build_query([
    'tipo' => 'rendimiento',
    'periodo' => $periodo,
    'fecha_inicio' => $fechaInicio,
    'fecha_fin' => $fechaFin,
    'filial' => $filial,
]);

$pageTitle = 'Reporte: Rendimiento por Empleado';
$basePath = '../';
$extraJs = ['https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js'];
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-sm-flex align-items-center justify-content-between mb-4">
    <h1 class="h3 mb-0 text-gray-800">Rendimiento por Empleado</h1>
    <div>
        <a class="btn btn-danger btn-sm" href="export_pdf.php?<?= e($queryExport) ?>"><i class="fas fa-file-pdf mr-1"></i>Exportar PDF</a>
        <a class="btn btn-success btn-sm" href="export_excel.php?<?= e($queryExport) ?>"><i class="fas fa-file-excel mr-1"></i>Exportar Excel</a>
    </div>
</div>

<div class="card shadow mb-4">
    <div class="card-body">
        <form method="get" class="form-row">
            <div class="form-group col-md-3">
                <label>Periodo</label>
                <select class="form-control" name="periodo" id="periodoRendimiento">
                    <option value="semana" <?= $periodo === 'semana' ? 'selected' : '' ?>>Esta semana</option>
                    <option value="mes" <?= $periodo === 'mes' ? 'selected' : '' ?>>Este mes</option>
                    <option value="personalizado" <?= $periodo === 'personalizado' ? 'selected' : '' ?>>Rango personalizado</option>
                </select>
            </div>
            <div class="form-group col-md-3 periodo-personalizado" style="display: <?= $periodo === 'personalizado' ? 'block' : 'none' ?>;">
                <label>Fecha inicio</label>
                <input type="date" class="form-control" name="fecha_inicio" value="<?= e($fechaInicio) ?>">
            </div>
            <div class="form-group col-md-3 periodo-personalizado" style="display: <?= $periodo === 'personalizado' ? 'block' : 'none' ?>;">
                <label>Fecha fin</label>
                <input type="date" class="form-control" name="fecha_fin" value="<?= e($fechaFin) ?>">
            </div>
            <?php if ($isAdmin): ?>
                <div class="form-group col-md-2">
                    <label>Filial</label>
                    <select class="form-control" name="filial">
                        <option value="todas" <?= $filial === 'todas' ? 'selected' : '' ?>>Todas</option>
                        <option value="comercial" <?= $filial === 'comercial' ? 'selected' : '' ?>>Comercial</option>
                        <option value="logistica" <?= $filial === 'logistica' ? 'selected' : '' ?>>Logistica</option>
                    </select>
                </div>
            <?php endif; ?>
            <div class="form-group col-md-1 d-flex align-items-end">
                <button class="btn btn-primary btn-sm" type="submit">Filtrar</button>
            </div>
        </form>
    </div>
</div>

<div class="card shadow mb-4">
    <div class="card-body table-responsive">
        <table class="table table-bordered table-sm">
            <thead class="thead-light">
                <tr>
                    <th>Empleado</th>
                    <th>Filial</th>
                    <th>Asignadas</th>
                    <th>Completadas</th>
                    <th>A tiempo</th>
                    <th>Con retraso</th>
                    <th>Retraso prom. (dias)</th>
                    <th>Pendientes</th>
                    <th>Vencidas</th>
                    <th>% Cumplimiento</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$data): ?>
                    <tr><td colspan="10" class="text-center">Sin datos para el periodo seleccionado.</td></tr>
                <?php endif; ?>
                <?php foreach ($data as $row): ?>
                    <?php
                    $cumplimiento = (float) $row['cumplimiento'];
                    $claseCumplimiento = 'table-danger';
                    if ($cumplimiento >= 80) {
                        $claseCumplimiento = 'table-success';
                    } elseif ($cumplimiento >= 50) {
                        $claseCumplimiento = 'table-warning';
                    }
                    ?>
                    <tr>
                        <td><?= e($row['nombre']) ?></td>
                        <td><?= e(filial_label((string) $row['filial'])) ?></td>
                        <td><?= (int) $row['asignadas'] ?></td>
                        <td><?= (int) $row['completadas'] ?></td>
                        <td><?= (int) $row['a_tiempo'] ?></td>
                        <td><?= (int) $row['con_retraso'] ?></td>
                        <td><?= number_format((float) ($row['retraso_promedio_dias'] ?? 0), 2) ?></td>
                        <td><?= (int) $row['pendientes'] ?></td>
                        <td><?= (int) $row['vencidas'] ?></td>
                        <td class="<?= e($claseCumplimiento) ?> font-weight-bold"><?= number_format($cumplimiento, 2) ?>%</td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <p class="small text-muted mt-2 mb-0">
            Asignadas se calcula por tareas cuya ventana planificada cruza el periodo filtrado (fecha inicio-fecha limite).
            A tiempo y con retraso se calculan comparando fecha de completado contra fecha limite.
        </p>
    </div>
</div>

<div class="card shadow mb-4">
    <div class="card-header py-3"><h6 class="m-0 font-weight-bold text-primary">Completadas a tiempo vs retraso vs vencidas</h6></div>
    <div class="card-body" style="height: 360px;">
        <canvas id="chartRendimiento"></canvas>
    </div>
</div>

<script>
document.getElementById('periodoRendimiento').addEventListener('change', function () {
    const visible = this.value === 'personalizado';
    document.querySelectorAll('.periodo-personalizado').forEach(function (el) {
        el.style.display = visible ? 'block' : 'none';
    });
});

window.addEventListener('load', function () {
    if (!window.Chart) {
        return;
    }

    const ctx = document.getElementById('chartRendimiento');
    if (!ctx) {
        return;
    }

    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: <?= json_encode($chartLabels, JSON_UNESCAPED_UNICODE) ?>,
            datasets: [
                {
                    label: 'A tiempo',
                    data: <?= json_encode($chartATiempo) ?>,
                    backgroundColor: '#1cc88a'
                },
                {
                    label: 'Con retraso',
                    data: <?= json_encode($chartRetraso) ?>,
                    backgroundColor: '#f6c23e'
                },
                {
                    label: 'Vencidas',
                    data: <?= json_encode($chartVencidas) ?>,
                    backgroundColor: '#e74a3b'
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                subtitle: {
                    display: true,
                    text: 'A tiempo: completada en o antes de fecha limite. Con retraso: completada despues de fecha limite.'
                }
            },
            scales: {
                y: { beginAtZero: true, ticks: { precision: 0 } }
            }
        }
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
