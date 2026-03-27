<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_login();

$isAdmin = is_admin();
$params = [];
$whereBase = $isAdmin ? '1=1' : 'responsable_id = :usuario_id';
if (!$isAdmin) {
    $params[':usuario_id'] = current_user_id();
}

$miCumplimientoSemana = null;
if (!$isAdmin) {
    $hoy = new DateTimeImmutable('today');
    $diaSemana = (int) $hoy->format('N');
    $inicioSemana = $hoy->modify('-' . ($diaSemana - 1) . ' days')->format('Y-m-d');
    $finSemana = $hoy->modify('-' . ($diaSemana - 1) . ' days')->modify('+6 days')->format('Y-m-d');

    $sqlCumplimientoSemana = "
        SELECT
            SUM(
                CASE
                    WHEN COALESCE(fecha_inicio, fecha_limite) <= :fin_asignadas
                     AND fecha_limite >= :inicio_asignadas
                    THEN 1 ELSE 0
                END
            ) AS asignadas,
            SUM(
                CASE
                    WHEN estado = 'completada'
                     AND fecha_completado IS NOT NULL
                     AND COALESCE(fecha_inicio, fecha_limite) <= :fin_completadas
                     AND fecha_limite >= :inicio_completadas
                    THEN 1 ELSE 0
                END
            ) AS completadas
        FROM tareas
        WHERE responsable_id = :usuario_id
    ";
    $stmtCumplimientoSemana = $pdo->prepare($sqlCumplimientoSemana);
    $stmtCumplimientoSemana->execute([
        ':inicio_asignadas' => $inicioSemana,
        ':fin_asignadas' => $finSemana,
        ':inicio_completadas' => $inicioSemana,
        ':fin_completadas' => $finSemana,
        ':usuario_id' => current_user_id(),
    ]);
    $rowCumplimientoSemana = $stmtCumplimientoSemana->fetch() ?: ['asignadas' => 0, 'completadas' => 0];

    $asignadasSemana = (int) ($rowCumplimientoSemana['asignadas'] ?? 0);
    $completadasSemana = (int) ($rowCumplimientoSemana['completadas'] ?? 0);
    $miCumplimientoSemana = $asignadasSemana > 0 ? round(($completadasSemana / $asignadasSemana) * 100, 2) : 0.0;
}

$sqlTotal = "SELECT COUNT(*) FROM tareas WHERE {$whereBase}";
$stmtTotal = $pdo->prepare($sqlTotal);
$stmtTotal->execute($params);
$totalTareas = (int) $stmtTotal->fetchColumn();

$sqlPendientes = "SELECT COUNT(*) FROM tareas WHERE {$whereBase} AND estado = 'pendiente'";
$stmtPendientes = $pdo->prepare($sqlPendientes);
$stmtPendientes->execute($params);
$pendientes = (int) $stmtPendientes->fetchColumn();

$sqlCompletadas = "SELECT COUNT(*) FROM tareas WHERE {$whereBase} AND estado = 'completada'";
$stmtCompletadas = $pdo->prepare($sqlCompletadas);
$stmtCompletadas->execute($params);
$completadas = (int) $stmtCompletadas->fetchColumn();

$sqlVencidas = "SELECT COUNT(*) FROM tareas WHERE {$whereBase} AND (estado = 'vencida' OR (fecha_limite < CURDATE() AND estado <> 'completada'))";
$stmtVencidas = $pdo->prepare($sqlVencidas);
$stmtVencidas->execute($params);
$vencidas = (int) $stmtVencidas->fetchColumn();

$sqlEstado = "SELECT estado, COUNT(*) AS total FROM tareas WHERE {$whereBase} GROUP BY estado";
$stmtEstado = $pdo->prepare($sqlEstado);
$stmtEstado->execute($params);
$estadoData = $stmtEstado->fetchAll();

$estadoMap = ['pendiente' => 0, 'en_progreso' => 0, 'completada' => 0, 'vencida' => 0];
foreach ($estadoData as $row) {
    $estadoMap[$row['estado']] = (int) $row['total'];
}

$sqlFilial = "SELECT filial, COUNT(*) AS total FROM tareas WHERE {$whereBase} GROUP BY filial";
$stmtFilial = $pdo->prepare($sqlFilial);
$stmtFilial->execute($params);
$filialDataRaw = $stmtFilial->fetchAll();

$filialMap = ['comercial' => 0, 'logistica' => 0];
foreach ($filialDataRaw as $row) {
    $filialMap[$row['filial']] = (int) $row['total'];
}

$sqlTablaVencidas = "
    SELECT t.id, t.titulo, t.fecha_limite, t.estado, u.nombre AS responsable
    FROM tareas t
    INNER JOIN usuarios u ON u.id = t.responsable_id
    WHERE " . ($isAdmin ? '1=1' : 't.responsable_id = :usuario_id') . "
      AND (t.estado = 'vencida' OR (t.fecha_limite < CURDATE() AND t.estado <> 'completada'))
    ORDER BY t.fecha_limite ASC
    LIMIT 8
";
$stmtTablaVencidas = $pdo->prepare($sqlTablaVencidas);
$stmtTablaVencidas->execute($params);
$tareasVencidas = $stmtTablaVencidas->fetchAll();

$pageTitle = 'Dashboard';
$extraJs = ['https://cdn.jsdelivr.net/npm/chart.js'];
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-sm-flex align-items-center justify-content-between mb-4">
    <h1 class="h3 mb-0 text-gray-800">Dashboard</h1>
    <span class="small text-muted"><?= $isAdmin ? 'Vista global (todas las tareas)' : 'Vista personal (solo tus tareas)' ?></span>
</div>

<div class="row">
    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card border-left-primary shadow h-100 py-2">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col mr-2">
                        <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Total tareas</div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $totalTareas ?></div>
                    </div>
                    <div class="col-auto"><i class="fas fa-tasks fa-2x text-gray-300"></i></div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card border-left-warning shadow h-100 py-2">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col mr-2">
                        <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Pendientes</div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $pendientes ?></div>
                    </div>
                    <div class="col-auto"><i class="fas fa-hourglass-half fa-2x text-gray-300"></i></div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card border-left-success shadow h-100 py-2">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col mr-2">
                        <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Completadas</div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $completadas ?></div>
                    </div>
                    <div class="col-auto"><i class="fas fa-check-circle fa-2x text-gray-300"></i></div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card border-left-danger shadow h-100 py-2">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col mr-2">
                        <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">Vencidas</div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $vencidas ?></div>
                    </div>
                    <div class="col-auto"><i class="fas fa-exclamation-triangle fa-2x text-gray-300"></i></div>
                </div>
            </div>
        </div>
    </div>

    <?php if (!$isAdmin): ?>
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-info shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Mi cumplimiento</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?= number_format((float) $miCumplimientoSemana, 2) ?>%</div>
                            <div class="small text-muted mt-1">Esta semana</div>
                        </div>
                        <div class="col-auto"><i class="fas fa-percentage fa-2x text-gray-300"></i></div>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<div class="row">
    <div class="col-xl-6 col-lg-6">
        <div class="card shadow mb-4">
            <div class="card-header py-3">
                <h6 class="m-0 font-weight-bold text-primary">Distribucion por estado</h6>
            </div>
            <div class="card-body" style="height: 320px;">
                <canvas id="chartEstado"></canvas>
            </div>
        </div>
    </div>

    <div class="col-xl-6 col-lg-6">
        <div class="card shadow mb-4">
            <div class="card-header py-3">
                <h6 class="m-0 font-weight-bold text-primary">Tareas por filial</h6>
            </div>
            <div class="card-body" style="height: 320px;">
                <canvas id="chartFilial"></canvas>
            </div>
        </div>
    </div>
</div>

<div class="card shadow mb-4 border-left-danger">
    <div class="card-header py-3">
        <h6 class="m-0 font-weight-bold text-danger">Alertas: tareas vencidas</h6>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-bordered table-sm">
                <thead class="thead-light">
                    <tr>
                        <th>Titulo</th>
                        <th>Responsable</th>
                        <th>Fecha limite</th>
                        <th>Estado</th>
                        <th>Accion</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$tareasVencidas): ?>
                    <tr><td colspan="5" class="text-center">Sin tareas vencidas.</td></tr>
                <?php else: ?>
                    <?php foreach ($tareasVencidas as $t): ?>
                        <tr>
                            <td><?= e($t['titulo']) ?></td>
                            <td><?= e($t['responsable']) ?></td>
                            <td class="text-danger font-weight-bold"><?= e(fecha_es($t['fecha_limite'])) ?></td>
                            <td><span class="badge badge-<?= e(estado_badge_class($t['estado'])) ?>"><?= e(estado_label($t['estado'])) ?></span></td>
                            <td><a class="btn btn-sm btn-outline-primary" href="tarea_detalle.php?id=<?= (int) $t['id'] ?>">Ver</a></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
window.addEventListener('load', function () {
    if (!window.Chart) {
        return;
    }

    const estadoEl = document.getElementById('chartEstado');
    const filialEl = document.getElementById('chartFilial');

    if (estadoEl) {
        const estadoCtx = estadoEl.getContext('2d');
        new Chart(estadoCtx, {
            type: 'doughnut',
            data: {
                labels: ['Pendiente', 'En progreso', 'Completada', 'Vencida'],
                datasets: [{
                    data: [<?= $estadoMap['pendiente'] ?>, <?= $estadoMap['en_progreso'] ?>, <?= $estadoMap['completada'] ?>, <?= $estadoMap['vencida'] ?>],
                    backgroundColor: ['#f6c23e', '#36b9cc', '#1cc88a', '#e74a3b']
                }]
            },
            options: {responsive: true, maintainAspectRatio: false}
        });
    }

    if (filialEl) {
        const filialCtx = filialEl.getContext('2d');
        new Chart(filialCtx, {
            type: 'bar',
            data: {
                labels: ['Comercial', 'Logistica'],
                datasets: [{
                    label: 'Cantidad',
                    data: [<?= $filialMap['comercial'] ?>, <?= $filialMap['logistica'] ?>],
                    backgroundColor: ['#4e73df', '#1cc88a']
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            precision: 0
                        }
                    }
                }
            }
        });
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
