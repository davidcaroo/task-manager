<?php
// Tablero Kanban de 4 columnas con cambio de estado por drag and drop.
declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_login();

$isAdmin = is_admin();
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

if ($isAdmin && $filialFilter !== '' && in_array($filialFilter, filial_options(), true)) {
    $where[] = 't.filial = :filial';
    $params[':filial'] = $filialFilter;
}
if ($isAdmin && $responsableFilter > 0) {
    $where[] = 't.responsable_id = :responsable';
    $params[':responsable'] = $responsableFilter;
}

$sql = '
    SELECT t.id, t.titulo, t.estado, t.prioridad, t.fecha_limite, t.filial, u.nombre AS responsable
    FROM tareas t
    INNER JOIN usuarios u ON u.id = t.responsable_id
    WHERE ' . implode(' AND ', $where) . '
    ORDER BY t.fecha_limite ASC
';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$tareas = $stmt->fetchAll();

$columns = [
    'pendiente' => [],
    'en_progreso' => [],
    'completada' => [],
    'vencida' => [],
];

foreach ($tareas as $t) {
    $columns[$t['estado']][] = $t;
}

$stmtUsuarios = $pdo->prepare("SELECT id, nombre FROM usuarios WHERE activo = 1 AND rol = 'empleado' ORDER BY nombre ASC");
$stmtUsuarios->execute();
$usuarios = $stmtUsuarios->fetchAll();

$pageTitle = 'Tablero Kanban';
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-sm-flex align-items-center justify-content-between mb-4">
    <h1 class="h3 mb-0 text-gray-800">Kanban</h1>
</div>

<div class="card shadow mb-4">
    <div class="card-header py-3"><h6 class="m-0 font-weight-bold text-primary">Filtros</h6></div>
    <div class="card-body">
        <form method="get" class="form-row">
            <div class="form-group col-md-4">
                <label>Filial</label>
                <select name="filial" class="form-control" <?= $isAdmin ? '' : 'disabled' ?>>
                    <option value="">Todas</option>
                    <?php foreach (filial_options() as $opt): ?>
                        <option value="<?= e($opt) ?>" <?= $filialFilter === $opt ? 'selected' : '' ?>><?= e(filial_label($opt)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group col-md-4">
                <label>Responsable</label>
                <select name="responsable" class="form-control" <?= $isAdmin ? '' : 'disabled' ?>>
                    <option value="0">Todos</option>
                    <?php foreach ($usuarios as $u): ?>
                        <option value="<?= (int) $u['id'] ?>" <?= $responsableFilter === (int) $u['id'] ? 'selected' : '' ?>><?= e($u['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group col-md-4 mt-4">
                <button type="submit" class="btn btn-primary btn-sm">Aplicar</button>
                <a href="kanban.php" class="btn btn-secondary btn-sm">Limpiar</a>
            </div>
        </form>
    </div>
</div>

<div class="row" id="kanbanBoard">
    <?php foreach ($columns as $estado => $items): ?>
        <div class="col-lg-3 col-md-6 mb-4">
            <div class="card shadow h-100">
                <div class="card-header bg-<?= e(estado_badge_class($estado)) ?> text-white py-2">
                    <strong><?= e(estado_label($estado)) ?></strong>
                </div>
                <div class="card-body p-2 kanban-column" data-estado="<?= e($estado) ?>" style="min-height: 220px; background: #f8f9fc;">
                    <div class="small font-weight-bold text-muted mb-2">Total <span class="col-count">(<?= count($items) ?>)</span></div>
                    <?php foreach ($items as $tarea): ?>
                        <div class="card mb-2 shadow-sm kanban-card" data-id="<?= (int) $tarea['id'] ?>" style="cursor: grab;">
                            <div class="card-body p-2">
                                <h6 class="mb-1"><?= e($tarea['titulo']) ?></h6>
                                <div class="small text-muted mb-1"><?= e($tarea['responsable']) ?></div>
                                <div class="mb-1">
                                    <span class="badge badge-<?= e(prioridad_badge_class($tarea['prioridad'])) ?>"><?= e(prioridad_label($tarea['prioridad'])) ?></span>
                                    <span class="badge badge-secondary"><?= e(filial_label($tarea['filial'])) ?></span>
                                </div>
                                <div class="small"><i class="far fa-calendar-alt"></i> <?= e(fecha_es($tarea['fecha_limite'])) ?></div>
                                <a href="tarea_detalle.php?id=<?= (int) $tarea['id'] ?>" class="btn btn-link btn-sm p-0 mt-1">Ver detalle</a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div aria-live="polite" aria-atomic="true" style="position: fixed; top: 1rem; right: 1rem; z-index: 2000;">
    <div id="kanbanToast" class="toast" role="alert" aria-live="assertive" aria-atomic="true" data-delay="2500">
        <div class="toast-header">
            <strong id="kanbanToastTitle" class="mr-auto">Notificacion</strong>
            <small>Ahora</small>
            <button type="button" class="ml-2 mb-1 close" data-dismiss="toast" aria-label="Cerrar">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
        <div id="kanbanToastBody" class="toast-body"></div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>

<script>
function showKanbanToast(message, success) {
    const toast = document.getElementById('kanbanToast');
    const title = document.getElementById('kanbanToastTitle');
    const body = document.getElementById('kanbanToastBody');

    if (!toast || !title || !body || !window.jQuery) {
        return;
    }

    title.textContent = success ? 'Exito' : 'Error';
    body.textContent = message;

    toast.classList.remove('bg-success', 'bg-danger', 'text-white');
    toast.classList.add(success ? 'bg-success' : 'bg-danger', 'text-white');

    jQuery(toast).toast('show');
}

document.querySelectorAll('.kanban-column').forEach(col => {
    new Sortable(col, {
        group: 'tareas',
        animation: 150,
        onEnd: function (evt) {
            const tareaId = evt.item.dataset.id;
            const nuevoEstado = evt.to.dataset.estado;

            fetch('ajax/update_estado.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({ id: tareaId, estado: nuevoEstado })
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    document.querySelectorAll('.kanban-column').forEach(c => {
                        const count = c.querySelectorAll('.kanban-card').length;
                        const countEl = c.querySelector('.col-count');
                        if (countEl) {
                            countEl.textContent = '(' + count + ')';
                        }
                    });
                    showKanbanToast('Estado actualizado correctamente.', true);
                } else {
                    evt.from.appendChild(evt.item);
                    showKanbanToast(data.error || 'No se pudo actualizar el estado.', false);
                }
            })
            .catch(() => {
                evt.from.appendChild(evt.item);
                showKanbanToast('Error de red al actualizar el estado.', false);
            });
        }
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
