<?php
// Vista de detalle de tarea con comentarios y adjuntos.
declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_login();

$tareaId = (int) ($_GET['id'] ?? 0);
if ($tareaId <= 0 || !can_access_task($pdo, $tareaId)) {
    set_flash('danger', 'No tienes permiso para ver esta tarea.');
    header('Location: tareas.php');
    exit;
}

$checksTableReady = table_exists($pdo, 'recurrente_checks');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['registrar_check_recurrente'])) {
    if (!$checksTableReady) {
        set_flash('danger', 'Falta la tabla recurrente_checks para registrar cumplimientos diarios.');
        header('Location: tarea_detalle.php?id=' . $tareaId);
        exit;
    }

    $fechaObjetivo = (string) ($_POST['fecha_objetivo'] ?? '');
    $comentarioCheck = trim((string) ($_POST['comentario_check'] ?? ''));
    $hoy = (new DateTimeImmutable('today'))->format('Y-m-d');
    $minFecha = (new DateTimeImmutable('today'))->modify('-7 days')->format('Y-m-d');

    if (!fecha_iso_valida($fechaObjetivo) || $fechaObjetivo > $hoy || $fechaObjetivo < $minFecha) {
        set_flash('danger', 'Solo puedes registrar hoy o hasta 7 dias hacia atras.');
        header('Location: tarea_detalle.php?id=' . $tareaId);
        exit;
    }

    $stmtBase = $pdo->prepare('
        SELECT id, titulo, fecha_inicio, fecha_limite, es_recurrente, frecuencia_recurrencia
        FROM tareas
        WHERE id = :id
        LIMIT 1
    ');
    $stmtBase->execute([':id' => $tareaId]);
    $tareaBase = $stmtBase->fetch();

    if (!$tareaBase || (int) $tareaBase['es_recurrente'] !== 1) {
        set_flash('danger', 'Solo las tareas recurrentes permiten registro diario por fecha.');
        header('Location: tarea_detalle.php?id=' . $tareaId);
        exit;
    }

    if (!recurrente_aplica_fecha($tareaBase, $fechaObjetivo)) {
        set_flash('danger', 'La fecha objetivo no corresponde a una ocurrencia valida de esta tarea.');
        header('Location: tarea_detalle.php?id=' . $tareaId);
        exit;
    }

    try {
        $stmtInsert = $pdo->prepare('
            INSERT INTO recurrente_checks (tarea_id, fecha_objetivo, usuario_id, comentario)
            VALUES (:tarea_id, :fecha_objetivo, :usuario_id, :comentario)
        ');
        $stmtInsert->execute([
            ':tarea_id' => $tareaId,
            ':fecha_objetivo' => $fechaObjetivo,
            ':usuario_id' => current_user_id(),
            ':comentario' => $comentarioCheck !== '' ? substr($comentarioCheck, 0, 255) : null,
        ]);
        set_flash('success', 'Cumplimiento recurrente registrado para ' . fecha_es($fechaObjetivo) . '.');
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            set_flash('warning', 'Esa fecha ya estaba registrada para esta tarea.');
        } else {
            set_flash('danger', 'No fue posible registrar el cumplimiento recurrente.');
        }
    }

    header('Location: tarea_detalle.php?id=' . $tareaId);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cambiar_estado'])) {
    $estado = (string) ($_POST['estado'] ?? 'pendiente');
    if (in_array($estado, estado_options(), true)) {
        $estadoDb = resolve_estado_for_db($pdo, $estado);
        if ($estadoDb === null) {
            set_flash('danger', 'El estado seleccionado no es compatible con la base de datos de produccion.');
            header('Location: tarea_detalle.php?id=' . $tareaId);
            exit;
        }

        try {
            update_task_status($pdo, $tareaId, $estadoDb);

            set_flash('success', 'Estado actualizado correctamente.');
        } catch (Throwable $e) {
            error_log('Error actualizando estado en tarea_detalle.php: ' . $e->getMessage());
            set_flash('danger', 'No se pudo actualizar el estado.');
        }
        header('Location: tarea_detalle.php?id=' . $tareaId);
        exit;
    }
}

$sqlTarea = '
    SELECT t.*, u.nombre AS responsable, c.nombre AS creador
    FROM tareas t
    INNER JOIN usuarios u ON u.id = t.responsable_id
    INNER JOIN usuarios c ON c.id = t.creado_por
    WHERE t.id = :id
    LIMIT 1
';
$stmtTarea = $pdo->prepare($sqlTarea);
$stmtTarea->execute([':id' => $tareaId]);
$tarea = $stmtTarea->fetch();
if (!$tarea) {
    set_flash('danger', 'Tarea no encontrada.');
    header('Location: tareas.php');
    exit;
}

$stmtComentarios = $pdo->prepare('
    SELECT c.id, c.contenido, c.created_at, u.nombre AS autor
    FROM comentarios c
    INNER JOIN usuarios u ON u.id = c.usuario_id
    WHERE c.tarea_id = :tarea_id
    ORDER BY c.created_at DESC
');
$stmtComentarios->execute([':tarea_id' => $tareaId]);
$comentarios = $stmtComentarios->fetchAll();

$stmtArchivos = $pdo->prepare('
    SELECT a.id, a.nombre_archivo, a.ruta, a.created_at, u.nombre AS autor
    FROM archivos a
    INNER JOIN usuarios u ON u.id = a.usuario_id
    WHERE a.tarea_id = :tarea_id
    ORDER BY a.created_at DESC
');
$stmtArchivos->execute([':tarea_id' => $tareaId]);
$archivos = $stmtArchivos->fetchAll();

$checksRecientes = [];
if ($checksTableReady && (int) $tarea['es_recurrente'] === 1) {
    $stmtChecks = $pdo->prepare('
        SELECT rc.fecha_objetivo, rc.fecha_check, rc.comentario, u.nombre AS marcado_por
        FROM recurrente_checks rc
        INNER JOIN usuarios u ON u.id = rc.usuario_id
        WHERE rc.tarea_id = :tarea_id
        ORDER BY rc.fecha_objetivo DESC
        LIMIT 10
    ');
    $stmtChecks->execute([':tarea_id' => $tareaId]);
    $checksRecientes = $stmtChecks->fetchAll();
}

$pageTitle = 'Detalle de tarea';
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-sm-flex align-items-center justify-content-between mb-4">
    <h1 class="h3 mb-0 text-gray-800">Detalle de tarea #<?= (int) $tarea['id'] ?></h1>
    <a href="tareas.php" class="btn btn-secondary btn-sm">Volver</a>
</div>

<div class="card shadow mb-4">
    <div class="card-header py-3 d-flex justify-content-between align-items-center">
        <h6 class="m-0 font-weight-bold text-primary"><?= e($tarea['titulo']) ?></h6>
        <span class="badge badge-<?= e(estado_badge_class($tarea['estado'])) ?>"><?= e(estado_label($tarea['estado'])) ?></span>
    </div>
    <div class="card-body">
        <div class="row">
            <div class="col-md-8">
                <p><?= nl2br(e($tarea['descripcion'] ?? 'Sin descripcion')) ?></p>
            </div>
            <div class="col-md-4">
                <ul class="list-group mb-3">
                    <li class="list-group-item"><strong>Responsable:</strong> <?= e($tarea['responsable']) ?></li>
                    <li class="list-group-item"><strong>Filial:</strong> <?= e(filial_label($tarea['filial'])) ?></li>
                    <li class="list-group-item"><strong>Prioridad:</strong> <span class="badge badge-<?= e(prioridad_badge_class($tarea['prioridad'])) ?>"><?= e(prioridad_label($tarea['prioridad'])) ?></span></li>
                    <li class="list-group-item"><strong>Fecha inicio:</strong> <?= e(fecha_es((string) ($tarea['fecha_inicio'] ?? ''))) ?></li>
                    <li class="list-group-item"><strong>Dias estimados:</strong> <?= (int) ($tarea['dias_estimados'] ?? 0) ?></li>
                    <li class="list-group-item"><strong>Fecha limite:</strong> <?= e(fecha_es($tarea['fecha_limite'])) ?></li>
                    <li class="list-group-item"><strong>Creado por:</strong> <?= e($tarea['creador']) ?></li>
                    <li class="list-group-item"><strong>Recurrencia:</strong>
                        <?= (int) $tarea['es_recurrente'] === 1 ? e(ucfirst((string) $tarea['frecuencia_recurrencia'])) : 'No' ?>
                    </li>
                </ul>

                <form method="post" class="form-inline">
                    <input type="hidden" name="cambiar_estado" value="1">
                    <label class="mr-2"><strong>Cambiar estado</strong></label>
                    <select name="estado" class="form-control form-control-sm mr-2">
                        <?php foreach (estado_options() as $opt): ?>
                            <option value="<?= e($opt) ?>" <?= $tarea['estado'] === $opt ? 'selected' : '' ?>><?= e(estado_label($opt)) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn-primary btn-sm">Actualizar</button>
                </form>

                <?php if ((int) $tarea['es_recurrente'] === 1): ?>
                    <hr>
                    <h6 class="font-weight-bold text-primary mb-2">Registrar cumplimiento recurrente</h6>
                    <p class="small text-muted mb-2">Puedes registrar hoy o hasta 7 dias hacia atras.</p>
                    <?php if (!$checksTableReady): ?>
                        <div class="alert alert-warning py-2 small">Falta la tabla recurrente_checks para usar este registro.</div>
                    <?php else: ?>
                        <form method="post" class="mb-3">
                            <input type="hidden" name="registrar_check_recurrente" value="1">
                            <div class="form-group mb-2">
                                <label class="mr-2"><strong>Fecha objetivo</strong></label>
                                <input type="date" name="fecha_objetivo" class="form-control form-control-sm" required>
                            </div>
                            <div class="form-group mb-2">
                                <input type="text" name="comentario_check" class="form-control form-control-sm" maxlength="255" placeholder="Comentario opcional">
                            </div>
                            <button class="btn btn-success btn-sm">Guardar check</button>
                        </form>
                    <?php endif; ?>

                    <?php if ($checksRecientes): ?>
                        <ul class="list-group">
                            <?php foreach ($checksRecientes as $chk): ?>
                                <li class="list-group-item py-2">
                                    <div class="small font-weight-bold"><?= e(fecha_es((string) $chk['fecha_objetivo'])) ?> - <?= e((string) $chk['marcado_por']) ?></div>
                                    <div class="small text-muted">Registrado: <?= e((string) $chk['fecha_check']) ?></div>
                                    <?php if (!empty($chk['comentario'])): ?>
                                        <div class="small"><?= e((string) $chk['comentario']) ?></div>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-lg-6">
        <div class="card shadow mb-4">
            <div class="card-header py-3">
                <h6 class="m-0 font-weight-bold text-primary">Comentarios internos</h6>
            </div>
            <div class="card-body">
                <form id="formComentario" class="mb-4">
                    <input type="hidden" name="tarea_id" value="<?= (int) $tarea['id'] ?>">
                    <div class="form-group">
                        <textarea name="contenido" class="form-control" rows="3" placeholder="Escribe un comentario..." required></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm">Agregar comentario</button>
                </form>

                <div id="comentariosList">
                    <?php if (!$comentarios): ?>
                        <p class="text-muted">No hay comentarios todavia.</p>
                    <?php else: ?>
                        <?php foreach ($comentarios as $c): ?>
                            <div class="border rounded p-2 mb-2">
                                <div class="small text-muted mb-1"><strong><?= e($c['autor']) ?></strong> - <?= e($c['created_at']) ?></div>
                                <div><?= nl2br(e($c['contenido'])) ?></div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card shadow mb-4">
            <div class="card-header py-3">
                <h6 class="m-0 font-weight-bold text-primary">Archivos adjuntos</h6>
            </div>
            <div class="card-body">
                <form id="formArchivo" class="mb-4" enctype="multipart/form-data">
                    <input type="hidden" name="tarea_id" value="<?= (int) $tarea['id'] ?>">
                    <div class="form-group">
                        <input type="file" name="archivo" class="form-control-file" required>
                        <small class="form-text text-muted">Permitidos: pdf, doc, docx, xls, xlsx, jpg, jpeg, png, zip (max 5MB).</small>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm">Subir archivo</button>
                </form>

                <div id="archivosList">
                    <?php if (!$archivos): ?>
                        <p class="text-muted">No hay archivos adjuntos.</p>
                    <?php else: ?>
                        <ul class="list-group">
                            <?php foreach ($archivos as $a): ?>
                                <li class="list-group-item d-flex justify-content-between align-items-center">
                                    <div>
                                        <strong><?= e($a['nombre_archivo']) ?></strong><br>
                                        <small class="text-muted">Subido por <?= e($a['autor']) ?> - <?= e($a['created_at']) ?></small>
                                    </div>
                                    <a href="<?= e($a['ruta']) ?>" class="btn btn-sm btn-outline-primary" download>Descargar</a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const comentariosList = document.getElementById('comentariosList');
    const archivosList = document.getElementById('archivosList');

    document.getElementById('formComentario').addEventListener('submit', async function (ev) {
        ev.preventDefault();
        const formData = new FormData(this);

        const response = await fetch('ajax/add_comentario.php', {
            method: 'POST',
            body: formData
        });
        const data = await response.json();

        if (!data.success) {
            if (window.showAppAlert) {
                window.showAppAlert(data.message || 'No fue posible guardar el comentario.', 'error', 'Error');
            }
            return;
        }

        const contenido = this.querySelector('textarea[name="contenido"]');
        const block = document.createElement('div');
        block.className = 'border rounded p-2 mb-2';
        block.innerHTML = '<div class="small text-muted mb-1"><strong>' + data.autor + '</strong> - ' + data.created_at + '</div><div>' + data.contenido + '</div>';
        comentariosList.prepend(block);
        contenido.value = '';
        if (window.showAppToast) {
            window.showAppToast(data.message || 'Comentario agregado.', 'success');
        }
    });

    document.getElementById('formArchivo').addEventListener('submit', async function (ev) {
        ev.preventDefault();
        const formData = new FormData(this);

        const response = await fetch('ajax/upload_archivo.php', {
            method: 'POST',
            body: formData
        });
        const data = await response.json();

        if (!data.success) {
            if (window.showAppAlert) {
                window.showAppAlert(data.message || 'No fue posible subir el archivo.', 'error', 'Error');
            }
            return;
        }

        let ul = archivosList.querySelector('ul');
        if (!ul) {
            archivosList.innerHTML = '';
            ul = document.createElement('ul');
            ul.className = 'list-group';
            archivosList.appendChild(ul);
        }

        const li = document.createElement('li');
        li.className = 'list-group-item d-flex justify-content-between align-items-center';
        li.innerHTML = '<div><strong>' + data.nombre_archivo + '</strong><br><small class="text-muted">Subido por ' + data.autor + ' - ' + data.created_at + '</small></div><a href="' + data.ruta + '" class="btn btn-sm btn-outline-primary" download>Descargar</a>';
        ul.prepend(li);
        this.reset();
        if (window.showAppToast) {
            window.showAppToast(data.message || 'Archivo subido correctamente.', 'success');
        }
    });
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
