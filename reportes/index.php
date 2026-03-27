<?php
// Hub central del modulo de reportes.
declare(strict_types=1);

require_once __DIR__ . '/common.php';

$periodo = report_periodo($_GET, true);
[$fechaInicio, $fechaFin] = report_rango_fechas($periodo, $_GET);

$queryBase = report_build_query([
    'periodo' => $periodo,
    'fecha_inicio' => $fechaInicio,
    'fecha_fin' => $fechaFin,
]);

$pageTitle = 'Reportes';
$basePath = '../';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-sm-flex align-items-center justify-content-between mb-4">
    <h1 class="h3 mb-0 text-gray-800">Modulo de Reportes</h1>
</div>

<div class="card shadow mb-4">
    <div class="card-header py-3">
        <h6 class="m-0 font-weight-bold text-primary">Periodo global</h6>
    </div>
    <div class="card-body">
        <form method="get" class="form-row" id="formPeriodoGlobal">
            <div class="form-group col-md-4">
                <label>Periodo</label>
                <select class="form-control" name="periodo" id="periodoGlobal">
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
            <div class="form-group col-md-2 d-flex align-items-end">
                <button class="btn btn-primary btn-sm" type="submit">Aplicar</button>
            </div>
        </form>
    </div>
</div>

<div class="row">
    <div class="col-lg-4 mb-4">
        <a href="rendimiento.php?<?= e($queryBase) ?>" class="text-decoration-none">
            <div class="card shadow h-100 border-left-primary">
                <div class="card-body">
                    <div class="d-flex align-items-center mb-2">
                        <i class="fas fa-user-tie fa-2x text-primary mr-3"></i>
                        <h5 class="mb-0 text-gray-800">Rendimiento por Empleado</h5>
                    </div>
                    <p class="text-muted mb-0">Mide asignadas, completadas, puntualidad y cumplimiento por responsable.</p>
                </div>
            </div>
        </a>
    </div>

    <div class="col-lg-4 mb-4">
        <a href="recurrentes.php?<?= e($queryBase) ?>" class="text-decoration-none">
            <div class="card shadow h-100 border-left-success">
                <div class="card-body">
                    <div class="d-flex align-items-center mb-2">
                        <i class="fas fa-check-circle fa-2x text-success mr-3"></i>
                        <h5 class="mb-0 text-gray-800">Cumplimiento Recurrentes</h5>
                    </div>
                    <p class="text-muted mb-0">Analiza tareas recurrentes esperadas vs completadas y su porcentaje real.</p>
                </div>
            </div>
        </a>
    </div>

    <div class="col-lg-4 mb-4">
        <a href="vencidas.php?<?= e($queryBase) ?>" class="text-decoration-none">
            <div class="card shadow h-100 border-left-danger">
                <div class="card-body">
                    <div class="d-flex align-items-center mb-2">
                        <i class="fas fa-exclamation-triangle fa-2x text-danger mr-3"></i>
                        <h5 class="mb-0 text-gray-800">Tareas Vencidas e Impacto</h5>
                    </div>
                    <p class="text-muted mb-0">Visualiza retrasos, tendencias diarias e impacto por empleado y filial.</p>
                </div>
            </div>
        </a>
    </div>
</div>

<script>
document.getElementById('periodoGlobal').addEventListener('change', function () {
    const mostrarPersonalizado = this.value === 'personalizado';
    document.querySelectorAll('.periodo-personalizado').forEach(function (el) {
        el.style.display = mostrarPersonalizado ? 'block' : 'none';
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
