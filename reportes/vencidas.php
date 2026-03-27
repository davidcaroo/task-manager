<?php
// Reporte de tareas vencidas y su impacto.
declare(strict_types=1);

require_once __DIR__ . '/common.php';

$isAdmin = is_admin();
$periodo = report_periodo($_GET, true);
[$fechaInicio, $fechaFin] = report_rango_fechas($periodo, $_GET);
$filial = report_filial($_GET, $isAdmin);
$responsable = report_responsable($_GET, $isAdmin);

$usuarios = [];
if ($isAdmin) {
    $stmtUsuarios = $pdo->prepare("SELECT id, nombre FROM usuarios WHERE rol = 'empleado' AND activo = 1 ORDER BY nombre ASC");
    $stmtUsuarios->execute();
    $usuarios = $stmtUsuarios->fetchAll();
}

$report = report_data_vencidas($pdo, $isAdmin, $fechaInicio, $fechaFin, $filial, $responsable);
$rows = $report['rows'];

$queryExport = report_build_query([
    'tipo' => 'vencidas',
    'periodo' => $periodo,
    'fecha_inicio' => $fechaInicio,
    'fecha_fin' => $fechaFin,
    'filial' => $filial,
    'responsable' => $responsable,
]);

$pageTitle = 'Reporte: Vencidas';
$basePath = '../';
$extraJs = ['https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js'];
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-sm-flex align-items-center justify-content-between mb-4">
    <h1 class="h3 mb-0 text-gray-800">Tareas Vencidas y su Impacto</h1>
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
                <select class="form-control" name="periodo" id="periodoVencidas">
                    <option value="semana" <?= $periodo === 'semana' ? 'selected' : '' ?>>Esta semana</option>
                    <option value="mes" <?= $periodo === 'mes' ? 'selected' : '' ?>>Este mes</option>
                    <option value="personalizado" <?= $periodo === 'personalizado' ? 'selected' : '' ?>>Rango personalizado</option>
                </select>
            </div>
            <div class="form-group col-md-2 periodo-personalizado" style="display: <?= $periodo === 'personalizado' ? 'block' : 'none' ?>;">
                <label>Fecha inicio</label>
                <input type="date" class="form-control" name="fecha_inicio" value="<?= e($fechaInicio) ?>">
            </div>
            <div class="form-group col-md-2 periodo-personalizado" style="display: <?= $periodo === 'personalizado' ? 'block' : 'none' ?>;">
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
                <div class="form-group col-md-2">
                    <label>Responsable</label>
                    <select class="form-control" name="responsable">
                        <option value="0">Todos</option>
                        <?php foreach ($usuarios as $u): ?>
                            <option value="<?= (int) $u['id'] ?>" <?= $responsable === (int) $u['id'] ? 'selected' : '' ?>><?= e($u['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <div class="form-group col-md-1 d-flex align-items-end">
                <button class="btn btn-primary btn-sm" type="submit">Filtrar</button>
            </div>
        </form>
    </div>
</div>

<div class="row">
    <div class="col-lg-3 col-md-6 mb-4">
        <div class="card border-left-danger shadow h-100 py-2">
            <div class="card-body">
                <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">Total vencidas</div>
                <div class="h5 mb-0 font-weight-bold text-gray-800"><?= (int) $report['kpi_total'] ?></div>
            </div>
        </div>
    </div>
    <div class="col-lg-3 col-md-6 mb-4">
        <div class="card border-left-warning shadow h-100 py-2">
            <div class="card-body">
                <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Promedio dias retraso</div>
                <div class="h5 mb-0 font-weight-bold text-gray-800"><?= number_format((float) $report['kpi_promedio_dias'], 2) ?></div>
            </div>
        </div>
    </div>
    <div class="col-lg-3 col-md-6 mb-4">
        <div class="card border-left-danger shadow h-100 py-2">
            <div class="card-body">
                <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">Empleado con mas vencidas</div>
                <div class="h6 mb-0 font-weight-bold text-gray-800"><span class="badge badge-danger"><?= e((string) $report['kpi_empleado_top']) ?></span></div>
            </div>
        </div>
    </div>
    <div class="col-lg-3 col-md-6 mb-4">
        <div class="card border-left-primary shadow h-100 py-2">
            <div class="card-body">
                <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Filial con mas vencidas</div>
                <div class="h6 mb-0 font-weight-bold text-gray-800"><?= e(filial_label((string) $report['kpi_filial_top'])) ?></div>
            </div>
        </div>
    </div>
</div>

<div class="card shadow mb-4">
    <div class="card-body table-responsive">
        <p class="small text-muted mb-3">
            Dias vencida: completadas tarde = fecha completado - fecha limite. No completadas = hoy - fecha limite.
        </p>
        <table class="table table-bordered table-sm">
            <thead class="thead-light">
                <tr>
                    <th>ID</th>
                    <th>Tarea</th>
                    <th>Responsable</th>
                    <th>Filial</th>
                    <th>Fecha limite</th>
                    <th>Dias vencida</th>
                    <th>Prioridad</th>
                    <th>Accion</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$rows): ?>
                    <tr><td colspan="8" class="text-center">No se encontraron tareas vencidas para este periodo.</td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $row): ?>
                    <?php
                    $dias = (int) $row['dias_vencida'];
                    $classDias = 'table-warning';
                    if ($dias >= 3 && $dias <= 7) {
                        $classDias = 'table-danger';
                    }
                    if ($dias > 7) {
                        $classDias = 'bg-danger text-white';
                    }
                    ?>
                    <tr>
                        <td><?= (int) $row['id'] ?></td>
                        <td><?= e($row['titulo']) ?></td>
                        <td><?= e($row['responsable']) ?></td>
                        <td><?= e(filial_label((string) $row['filial'])) ?></td>
                        <td><?= e(fecha_es((string) $row['fecha_limite'])) ?></td>
                        <td class="<?= e($classDias) ?> font-weight-bold"><?= $dias ?></td>
                        <td><span class="badge badge-<?= e(prioridad_badge_class((string) $row['prioridad'])) ?>"><?= e(prioridad_label((string) $row['prioridad'])) ?></span></td>
                        <td><a class="btn btn-outline-primary btn-sm" href="../tarea_detalle.php?id=<?= (int) $row['id'] ?>">Ver tarea</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card shadow mb-4">
    <div class="card-header py-3"><h6 class="m-0 font-weight-bold text-primary">Evolucion de vencidas acumuladas</h6></div>
    <div class="card-body" style="height: 340px;">
        <canvas id="chartVencidas"></canvas>
    </div>
</div>

<script>
document.getElementById('periodoVencidas').addEventListener('change', function () {
    const visible = this.value === 'personalizado';
    document.querySelectorAll('.periodo-personalizado').forEach(function (el) {
        el.style.display = visible ? 'block' : 'none';
    });
});

window.addEventListener('load', function () {
    if (!window.Chart) {
        return;
    }

    const canvas = document.getElementById('chartVencidas');
    if (!canvas) {
        return;
    }

    new Chart(canvas, {
        type: 'line',
        data: {
            labels: <?= json_encode($report['line_labels']) ?>,
            datasets: [{
                label: 'Vencidas acumuladas',
                data: <?= json_encode($report['line_data']) ?>,
                borderColor: '#e74a3b',
                backgroundColor: 'rgba(231, 74, 59, 0.15)',
                fill: true,
                tension: 0.2
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: { beginAtZero: true, ticks: { precision: 0 } }
            }
        }
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
