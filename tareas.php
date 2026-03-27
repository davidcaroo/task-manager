<?php
// Listado principal de tareas con filtros, busqueda y acciones por rol.
declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_login();

$isAdmin = is_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $tareaId = (int) ($_POST['tarea_id'] ?? 0);

    if ($tareaId > 0 && $action === 'delete') {
        if ($isAdmin) {
            $stmt = $pdo->prepare('DELETE FROM tareas WHERE id = :id');
            $stmt->execute([':id' => $tareaId]);
        } else {
            $stmt = $pdo->prepare(
                "DELETE FROM tareas WHERE id = :id AND creado_por = :usuario_id AND estado = 'pendiente'"
            );
            $stmt->execute([
                ':id' => $tareaId,
                ':usuario_id' => current_user_id(),
            ]);
        }

        if ($stmt->rowCount() > 0) {
            set_flash('success', 'Tarea eliminada correctamente.');
        } else {
            set_flash('warning', 'No tienes permiso para eliminar esta tarea o ya no esta pendiente.');
        }
    }

    if ($tareaId > 0 && $action === 'cambiar_estado') {
        $nuevoEstado = (string) ($_POST['estado'] ?? '');
        if (in_array($nuevoEstado, estado_options(), true) && can_access_task($pdo, $tareaId)) {
            $estadoDb = resolve_estado_for_db($pdo, $nuevoEstado);
            if ($estadoDb === null) {
                set_flash('danger', 'El estado seleccionado no es compatible con la base de datos de produccion.');
                header('Location: tareas.php');
                exit;
            }

            try {
                update_task_status($pdo, $tareaId, $estadoDb);

                set_flash('success', 'Estado actualizado correctamente.');
            } catch (Throwable $e) {
                error_log('Error actualizando estado en tareas.php: ' . $e->getMessage());
                set_flash('danger', 'No se pudo actualizar el estado.');
            }
        }
    }

    header('Location: tareas.php');
    exit;
}

$estadoFilter = trim((string) ($_GET['estado'] ?? ''));
$prioridadFilter = trim((string) ($_GET['prioridad'] ?? ''));
$filialFilter = trim((string) ($_GET['filial'] ?? ''));
$responsableFilter = (int) ($_GET['responsable'] ?? 0);

$where = [];
$params = [];

if ($isAdmin) {
    $where[] = '1=1';
} else {
    $where[] = 't.responsable_id = :usuario_id';
    $params[':usuario_id'] = current_user_id();
}

if ($estadoFilter !== '' && in_array($estadoFilter, estado_options(), true)) {
    $where[] = 't.estado = :estado';
    $params[':estado'] = $estadoFilter;
}
if ($prioridadFilter !== '' && in_array($prioridadFilter, prioridad_options(), true)) {
    $where[] = 't.prioridad = :prioridad';
    $params[':prioridad'] = $prioridadFilter;
}
if ($filialFilter !== '' && in_array($filialFilter, filial_options(), true)) {
    if ($isAdmin) {
        $where[] = 't.filial = :filial';
        $params[':filial'] = $filialFilter;
    }
}
if ($responsableFilter > 0 && $isAdmin) {
    $where[] = 't.responsable_id = :responsable';
    $params[':responsable'] = $responsableFilter;
}

$sql = '
    SELECT t.*, u.nombre AS responsable
    FROM tareas t
    INNER JOIN usuarios u ON u.id = t.responsable_id
    WHERE ' . implode(' AND ', $where) . '
    ORDER BY t.fecha_limite ASC, t.id DESC
';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$tareas = $stmt->fetchAll();

$stmtUsuarios = $pdo->prepare("SELECT id, nombre FROM usuarios WHERE activo = 1 AND rol = 'empleado' ORDER BY nombre ASC");
$stmtUsuarios->execute();
$usuarios = $stmtUsuarios->fetchAll();

$pageTitle = 'Listado de tareas';
$extraCss = [
    'https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap4.min.css',
];
$extraJs = [
    'https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js',
    'https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap4.min.js',
];
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-sm-flex align-items-center justify-content-between mb-4">
    <h1 class="h3 mb-0 text-gray-800">Tareas</h1>
    <a href="tarea_nueva.php" class="btn btn-primary btn-sm"><i class="fas fa-plus"></i> Nueva tarea</a>
</div>

<div class="card shadow mb-4">
    <div class="card-header py-3"><h6 class="m-0 font-weight-bold text-primary">Filtros</h6></div>
    <div class="card-body">
        <form method="get" class="form-row">
            <div class="form-group col-md-3">
                <label>Estado</label>
                <select name="estado" class="form-control">
                    <option value="">Todos</option>
                    <?php foreach (estado_options() as $opt): ?>
                        <option value="<?= e($opt) ?>" <?= $estadoFilter === $opt ? 'selected' : '' ?>><?= e(estado_label($opt)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group col-md-3">
                <label>Prioridad</label>
                <select name="prioridad" class="form-control">
                    <option value="">Todas</option>
                    <?php foreach (prioridad_options() as $opt): ?>
                        <option value="<?= e($opt) ?>" <?= $prioridadFilter === $opt ? 'selected' : '' ?>><?= e(prioridad_label($opt)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group col-md-3">
                <label>Filial</label>
                <select name="filial" class="form-control" <?= $isAdmin ? '' : 'disabled' ?>>
                    <option value="">Todas</option>
                    <?php foreach (filial_options() as $opt): ?>
                        <option value="<?= e($opt) ?>" <?= $filialFilter === $opt ? 'selected' : '' ?>><?= e(filial_label($opt)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group col-md-3">
                <label>Responsable</label>
                <select name="responsable" class="form-control" <?= $isAdmin ? '' : 'disabled' ?>>
                    <option value="0">Todos</option>
                    <?php foreach ($usuarios as $u): ?>
                        <option value="<?= (int) $u['id'] ?>" <?= $responsableFilter === (int) $u['id'] ? 'selected' : '' ?>><?= e($u['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group col-md-12 mt-2">
                <button class="btn btn-primary btn-sm" type="submit">Aplicar filtros</button>
                <a class="btn btn-secondary btn-sm" href="tareas.php">Limpiar</a>
            </div>
        </form>
    </div>
</div>

<div class="card shadow mb-4">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-bordered" id="tablaTareas" width="100%" cellspacing="0">
                <thead>
                <tr>
                    <th>ID</th>
                    <th>Titulo</th>
                    <th>Responsable</th>
                    <th>Filial</th>
                    <th>Prioridad</th>
                    <th>Estado</th>
                    <th>Fecha limite</th>
                    <th>Acciones</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($tareas as $t): ?>
                    <tr>
                        <td><?= (int) $t['id'] ?></td>
                        <td><?= e($t['titulo']) ?></td>
                        <td><?= e($t['responsable']) ?></td>
                        <td><?= e(filial_label($t['filial'])) ?></td>
                        <td><span class="badge badge-<?= e(prioridad_badge_class($t['prioridad'])) ?>"><?= e(prioridad_label($t['prioridad'])) ?></span></td>
                        <td><span class="badge badge-<?= e(estado_badge_class($t['estado'])) ?>"><?= e(estado_label($t['estado'])) ?></span></td>
                        <td><?= e(fecha_es($t['fecha_limite'])) ?></td>
                        <td>
                            <a href="tarea_detalle.php?id=<?= (int) $t['id'] ?>" class="btn btn-info btn-sm mb-1">Ver</a>

                            <?php if ($isAdmin): ?>
                                <a href="tarea_editar.php?id=<?= (int) $t['id'] ?>" class="btn btn-warning btn-sm mb-1">Editar</a>
                                <form
                                    method="post"
                                    class="d-inline js-confirm"
                                    data-confirm-title="Eliminar tarea"
                                    data-confirm-text="Esta accion eliminara la tarea de forma permanente."
                                    data-confirm-button="Si, eliminar"
                                    data-cancel-button="Cancelar"
                                >
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="tarea_id" value="<?= (int) $t['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm mb-1">Eliminar</button>
                                </form>
                            <?php else: ?>
                                <form method="post" class="d-inline">
                                    <input type="hidden" name="action" value="cambiar_estado">
                                    <input type="hidden" name="tarea_id" value="<?= (int) $t['id'] ?>">
                                    <select name="estado" class="form-control form-control-sm d-inline-block" style="width: 150px;">
                                        <?php foreach (estado_options() as $opt): ?>
                                            <option value="<?= e($opt) ?>" <?= $t['estado'] === $opt ? 'selected' : '' ?>><?= e(estado_label($opt)) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="btn btn-primary btn-sm mb-1">Guardar</button>
                                </form>

                                <?php if ((int) $t['creado_por'] === current_user_id() && (string) $t['estado'] === 'pendiente'): ?>
                                    <form
                                        method="post"
                                        class="d-inline js-confirm"
                                        data-confirm-title="Eliminar tarea"
                                        data-confirm-text="Solo puedes eliminar tareas propias en estado pendiente."
                                        data-confirm-button="Si, eliminar"
                                        data-cancel-button="Cancelar"
                                    >
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="tarea_id" value="<?= (int) $t['id'] ?>">
                                        <button type="submit" class="btn btn-danger btn-sm mb-1">Eliminar</button>
                                    </form>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    if (!window.jQuery || !window.jQuery.fn || !window.jQuery.fn.DataTable) {
        console.error('DataTables o jQuery no estan disponibles.');
        return;
    }

    window.jQuery('#tablaTareas').DataTable({
        language: {
            url: 'https://cdn.datatables.net/plug-ins/1.13.8/i18n/es-ES.json'
        }
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
