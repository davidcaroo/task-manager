<?php
// Formulario de edicion de tareas para administradores.
declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_admin();

$tareaId = (int) ($_GET['id'] ?? 0);
if ($tareaId <= 0) {
    header('Location: tareas.php');
    exit;
}

$stmtTarea = $pdo->prepare('SELECT * FROM tareas WHERE id = :id LIMIT 1');
$stmtTarea->execute([':id' => $tareaId]);
$tarea = $stmtTarea->fetch();
if (!$tarea) {
    set_flash('danger', 'Tarea no encontrada.');
    header('Location: tareas.php');
    exit;
}

$stmtUsuarios = $pdo->prepare("SELECT id, nombre FROM usuarios WHERE activo = 1 AND rol = 'empleado' ORDER BY nombre ASC");
$stmtUsuarios->execute();
$usuarios = $stmtUsuarios->fetchAll();

$errores = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $titulo = trim((string) ($_POST['titulo'] ?? ''));
    $descripcion = trim((string) ($_POST['descripcion'] ?? ''));
    $filial = (string) ($_POST['filial'] ?? 'comercial');
    $responsableId = (int) ($_POST['responsable_id'] ?? 0);
    $prioridad = (string) ($_POST['prioridad'] ?? 'media');
    $estado = (string) ($_POST['estado'] ?? 'pendiente');
    $fechaInicio = (string) ($_POST['fecha_inicio'] ?? '');
    $diasEstimados = (int) ($_POST['dias_estimados'] ?? -1);
    $fechaLimite = calcular_fecha_limite($fechaInicio, $diasEstimados);
    $esRecurrente = isset($_POST['es_recurrente']) ? 1 : 0;
    $frecuencia = $esRecurrente ? (string) ($_POST['frecuencia_recurrencia'] ?? '') : null;

    if ($titulo === '') {
        $errores[] = 'El titulo es obligatorio.';
    }
    if ($responsableId <= 0) {
        $errores[] = 'Debes seleccionar un responsable.';
    }
    if (!in_array($filial, filial_options(), true)) {
        $errores[] = 'Filial invalida.';
    }
    if (!in_array($prioridad, prioridad_options(), true)) {
        $errores[] = 'Prioridad invalida.';
    }
    if (!in_array($estado, estado_options(), true)) {
        $errores[] = 'Estado invalido.';
    }
    if (!fecha_iso_valida($fechaInicio)) {
        $errores[] = 'La fecha de inicio es obligatoria y debe ser valida.';
    }
    if ($diasEstimados < 0) {
        $errores[] = 'Los dias estimados deben ser 0 o mayores.';
    }
    if ($fechaLimite === null) {
        $errores[] = 'No fue posible calcular la fecha limite con los datos ingresados.';
    }
    if ($esRecurrente === 1 && !in_array($frecuencia, recurrencia_options(), true)) {
        $errores[] = 'Debes indicar una frecuencia de recurrencia valida.';
    }

    if (!$errores) {
        $sqlUpdate = "
            UPDATE tareas
            SET titulo = :titulo,
                descripcion = :descripcion,
                filial = :filial,
                responsable_id = :responsable_id,
                prioridad = :prioridad,
                estado = :estado_set,
                fecha_completado = CASE
                    WHEN :estado_check = 'completada' THEN NOW()
                    ELSE fecha_completado
                END,
                fecha_inicio = :fecha_inicio,
                dias_estimados = :dias_estimados,
                fecha_limite = :fecha_limite,
                es_recurrente = :es_recurrente,
                frecuencia_recurrencia = :frecuencia_recurrencia
            WHERE id = :id
        ";
        $stmtUpdate = $pdo->prepare($sqlUpdate);
        $stmtUpdate->execute([
            ':titulo' => $titulo,
            ':descripcion' => $descripcion,
            ':filial' => $filial,
            ':responsable_id' => $responsableId,
            ':prioridad' => $prioridad,
            ':estado_set' => $estado,
            ':estado_check' => $estado,
            ':fecha_inicio' => $fechaInicio,
            ':dias_estimados' => $diasEstimados,
            ':fecha_limite' => $fechaLimite,
            ':es_recurrente' => $esRecurrente,
            ':frecuencia_recurrencia' => $esRecurrente ? $frecuencia : null,
            ':id' => $tareaId,
        ]);

        set_flash('success', 'Tarea actualizada correctamente.');
        header('Location: tareas.php');
        exit;
    }

    $tarea = array_merge($tarea, [
        'titulo' => $titulo,
        'descripcion' => $descripcion,
        'filial' => $filial,
        'responsable_id' => $responsableId,
        'prioridad' => $prioridad,
        'estado' => $estado,
        'fecha_inicio' => $fechaInicio,
        'dias_estimados' => $diasEstimados,
        'fecha_limite' => $fechaLimite,
        'es_recurrente' => $esRecurrente,
        'frecuencia_recurrencia' => $frecuencia,
    ]);
}

$pageTitle = 'Editar tarea';
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-sm-flex align-items-center justify-content-between mb-4">
    <h1 class="h3 mb-0 text-gray-800">Editar tarea #<?= (int) $tarea['id'] ?></h1>
</div>

<?php if ($errores): ?>
    <div class="alert alert-danger">
        <ul class="mb-0">
            <?php foreach ($errores as $err): ?>
                <li><?= e($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="card shadow mb-4">
    <div class="card-body">
        <form method="post">
            <div class="form-row">
                <div class="form-group col-md-6">
                    <label>Titulo</label>
                    <input type="text" name="titulo" class="form-control" maxlength="255" required value="<?= e($tarea['titulo']) ?>">
                </div>
                <div class="form-group col-md-2">
                    <label>Fecha inicio</label>
                    <input type="date" name="fecha_inicio" id="fecha_inicio" class="form-control" required value="<?= e((string) ($tarea['fecha_inicio'] ?? $tarea['fecha_limite'])) ?>">
                </div>
                <div class="form-group col-md-2">
                    <label>Dias estimados</label>
                    <input type="number" min="0" step="1" name="dias_estimados" id="dias_estimados" class="form-control" required value="<?= e((string) ($tarea['dias_estimados'] ?? '0')) ?>">
                </div>
                <div class="form-group col-md-2">
                    <label>Fecha limite</label>
                    <input type="date" name="fecha_limite" id="fecha_limite" class="form-control" readonly value="<?= e($tarea['fecha_limite']) ?>">
                </div>
            </div>

            <div class="form-group">
                <label>Descripcion</label>
                <textarea name="descripcion" class="form-control" rows="4"><?= e($tarea['descripcion']) ?></textarea>
            </div>

            <div class="form-row">
                <div class="form-group col-md-3">
                    <label>Filial</label>
                    <select name="filial" class="form-control" required>
                        <?php foreach (filial_options() as $opt): ?>
                            <option value="<?= e($opt) ?>" <?= $tarea['filial'] === $opt ? 'selected' : '' ?>><?= e(filial_label($opt)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group col-md-3">
                    <label>Responsable</label>
                    <select name="responsable_id" class="form-control" required>
                        <?php foreach ($usuarios as $u): ?>
                            <option value="<?= (int) $u['id'] ?>" <?= (int) $tarea['responsable_id'] === (int) $u['id'] ? 'selected' : '' ?>><?= e($u['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group col-md-3">
                    <label>Prioridad</label>
                    <select name="prioridad" class="form-control" required>
                        <?php foreach (prioridad_options() as $opt): ?>
                            <option value="<?= e($opt) ?>" <?= $tarea['prioridad'] === $opt ? 'selected' : '' ?>><?= e(prioridad_label($opt)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group col-md-3">
                    <label>Estado</label>
                    <select name="estado" class="form-control" required>
                        <?php foreach (estado_options() as $opt): ?>
                            <option value="<?= e($opt) ?>" <?= $tarea['estado'] === $opt ? 'selected' : '' ?>><?= e(estado_label($opt)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-row align-items-center">
                <div class="form-group col-md-3">
                    <div class="custom-control custom-checkbox mt-4">
                        <input type="checkbox" class="custom-control-input" id="es_recurrente" name="es_recurrente" <?= (int) $tarea['es_recurrente'] === 1 ? 'checked' : '' ?>>
                        <label class="custom-control-label" for="es_recurrente">Es recurrente</label>
                    </div>
                </div>
                <div class="form-group col-md-3">
                    <label>Frecuencia</label>
                    <select name="frecuencia_recurrencia" class="form-control" id="frecuencia_recurrencia" <?= (int) $tarea['es_recurrente'] === 1 ? '' : 'disabled' ?>>
                        <option value="">Seleccionar</option>
                        <?php foreach (recurrencia_options() as $opt): ?>
                            <option value="<?= e($opt) ?>" <?= $tarea['frecuencia_recurrencia'] === $opt ? 'selected' : '' ?>><?= e(ucfirst($opt)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <button type="submit" class="btn btn-primary">Actualizar tarea</button>
            <a href="tareas.php" class="btn btn-secondary">Volver</a>
        </form>
    </div>
</div>

<script>
function calcularFechaLimiteUI() {
    const inicio = document.getElementById('fecha_inicio').value;
    const dias = parseInt(document.getElementById('dias_estimados').value || '0', 10);
    const salida = document.getElementById('fecha_limite');

    if (!inicio || Number.isNaN(dias) || dias < 0) {
        salida.value = '';
        return;
    }

    const d = new Date(inicio + 'T00:00:00');
    d.setDate(d.getDate() + dias);
    const yyyy = d.getFullYear();
    const mm = String(d.getMonth() + 1).padStart(2, '0');
    const dd = String(d.getDate()).padStart(2, '0');
    salida.value = yyyy + '-' + mm + '-' + dd;
}

document.getElementById('es_recurrente').addEventListener('change', function () {
    document.getElementById('frecuencia_recurrencia').disabled = !this.checked;
});

document.getElementById('fecha_inicio').addEventListener('change', calcularFechaLimiteUI);
document.getElementById('dias_estimados').addEventListener('input', calcularFechaLimiteUI);
calcularFechaLimiteUI();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
