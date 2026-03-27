<?php
// Checklist rapido para registrar cumplimiento diario/semanal de tareas recurrentes.
declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_login();

const CHECKLIST_BACKFILL_DIAS = 7;

$checksTableReady = table_exists($pdo, 'recurrente_checks');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['registrar_check'])) {
    if (!$checksTableReady) {
        set_flash('danger', 'Falta la tabla recurrente_checks. Ejecuta database.sql para habilitar el checklist.');
        header('Location: checklist.php');
        exit;
    }

    $tareaId = (int) ($_POST['tarea_id'] ?? 0);
    $fechaObjetivo = (string) ($_POST['fecha_objetivo'] ?? '');
    $comentario = trim((string) ($_POST['comentario'] ?? ''));

    $hoy = (new DateTimeImmutable('today'))->format('Y-m-d');
    $minFecha = (new DateTimeImmutable('today'))->modify('-' . CHECKLIST_BACKFILL_DIAS . ' days')->format('Y-m-d');

    if ($tareaId <= 0 || !fecha_iso_valida($fechaObjetivo)) {
        set_flash('danger', 'Datos invalidos para registrar cumplimiento.');
        header('Location: checklist.php');
        exit;
    }

    if ($fechaObjetivo > $hoy || $fechaObjetivo < $minFecha) {
        set_flash('danger', 'Solo puedes registrar hoy o hasta ' . CHECKLIST_BACKFILL_DIAS . ' dias hacia atras.');
        header('Location: checklist.php');
        exit;
    }

    $sqlTarea = '
        SELECT id, titulo, responsable_id, filial, fecha_inicio, fecha_limite, es_recurrente, frecuencia_recurrencia
        FROM tareas
        WHERE id = :id
        LIMIT 1
    ';
    $stmtTarea = $pdo->prepare($sqlTarea);
    $stmtTarea->execute([':id' => $tareaId]);
    $tarea = $stmtTarea->fetch();

    if (!$tarea || (int) $tarea['es_recurrente'] !== 1) {
        set_flash('danger', 'La tarea seleccionada no es recurrente.');
        header('Location: checklist.php');
        exit;
    }

    if (!is_admin() && (int) $tarea['responsable_id'] !== current_user_id()) {
        set_flash('danger', 'No tienes permiso para registrar esta tarea.');
        header('Location: checklist.php');
        exit;
    }

    if (!recurrente_aplica_fecha($tarea, $fechaObjetivo)) {
        set_flash('danger', 'La fecha objetivo no corresponde a una ocurrencia valida de la tarea.');
        header('Location: checklist.php');
        exit;
    }

    $sqlInsert = '
        INSERT INTO recurrente_checks (tarea_id, fecha_objetivo, usuario_id, comentario)
        VALUES (:tarea_id, :fecha_objetivo, :usuario_id, :comentario)
    ';

    try {
        $stmtInsert = $pdo->prepare($sqlInsert);
        $stmtInsert->execute([
            ':tarea_id' => $tareaId,
            ':fecha_objetivo' => $fechaObjetivo,
            ':usuario_id' => current_user_id(),
            ':comentario' => $comentario !== '' ? substr($comentario, 0, 255) : null,
        ]);

        set_flash('success', 'Cumplimiento registrado para ' . fecha_es($fechaObjetivo) . '.');
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            set_flash('warning', 'Esa fecha ya fue registrada para la tarea seleccionada.');
        } else {
            set_flash('danger', 'No fue posible registrar el cumplimiento.');
        }
    }

    header('Location: checklist.php');
    exit;
}

$hoy = (new DateTimeImmutable('today'))->format('Y-m-d');
$desde = (new DateTimeImmutable('today'))->modify('-' . CHECKLIST_BACKFILL_DIAS . ' days')->format('Y-m-d');

$params = [];
$where = [
    't.es_recurrente = 1',
    't.frecuencia_recurrencia IS NOT NULL',
    'COALESCE(t.fecha_inicio, t.fecha_limite) <= :hoy',
    't.fecha_limite >= :desde',
];
$params[':hoy'] = $hoy;
$params[':desde'] = $desde;

if (!is_admin()) {
    $where[] = 't.responsable_id = :usuario_id';
    $params[':usuario_id'] = current_user_id();
}

$sqlTareas = '
    SELECT t.id, t.titulo, t.responsable_id, t.filial, t.fecha_inicio, t.fecha_limite, t.frecuencia_recurrencia,
           u.nombre AS responsable
    FROM tareas t
    INNER JOIN usuarios u ON u.id = t.responsable_id
    WHERE ' . implode(' AND ', $where) . '
    ORDER BY t.titulo ASC
';
$stmtTareas = $pdo->prepare($sqlTareas);
$stmtTareas->execute($params);
$tareas = $stmtTareas->fetchAll();

$checksMap = [];
if ($checksTableReady) {
    $tareaIds = array_map(static fn(array $r): int => (int) $r['id'], $tareas);

    if ($tareaIds) {
        $placeholders = [];
        $queryParams = [':desde' => $desde, ':hoy' => $hoy];
        foreach ($tareaIds as $idx => $idVal) {
            $key = ':tid' . $idx;
            $placeholders[] = $key;
            $queryParams[$key] = $idVal;
        }

        $sqlChecks = '
            SELECT rc.tarea_id, rc.fecha_objetivo, rc.fecha_check, rc.comentario, u.nombre AS marcado_por
            FROM recurrente_checks rc
            INNER JOIN usuarios u ON u.id = rc.usuario_id
            WHERE rc.fecha_objetivo BETWEEN :desde AND :hoy
              AND rc.tarea_id IN (' . implode(', ', $placeholders) . ')
        ';

        $stmtChecks = $pdo->prepare($sqlChecks);
        $stmtChecks->execute($queryParams);
        $checksRows = $stmtChecks->fetchAll();

        foreach ($checksRows as $c) {
            $key = (int) $c['tarea_id'] . '|' . (string) $c['fecha_objetivo'];
            $checksMap[$key] = $c;
        }
    }
}

$pendientesHoy = [];
$completadasHoy = [];
$atrasadasPendientes = [];

foreach ($tareas as $tarea) {
    if (recurrente_aplica_fecha($tarea, $hoy)) {
        $keyHoy = (int) $tarea['id'] . '|' . $hoy;
        if (isset($checksMap[$keyHoy])) {
            $completadasHoy[] = [
                'tarea' => $tarea,
                'check' => $checksMap[$keyHoy],
            ];
        } else {
            $pendientesHoy[] = [
                'tarea' => $tarea,
                'fecha_objetivo' => $hoy,
            ];
        }
    }

    $cursor = new DateTimeImmutable($desde);
    $end = (new DateTimeImmutable($hoy))->modify('-1 day');

    while ($cursor <= $end) {
        $fecha = $cursor->format('Y-m-d');

        if (recurrente_aplica_fecha($tarea, $fecha)) {
            $key = (int) $tarea['id'] . '|' . $fecha;
            if (!isset($checksMap[$key])) {
                $atrasadasPendientes[] = [
                    'tarea' => $tarea,
                    'fecha_objetivo' => $fecha,
                ];
            }
        }

        $cursor = $cursor->modify('+1 day');
    }
}

usort($atrasadasPendientes, static function (array $a, array $b): int {
    if ($a['fecha_objetivo'] === $b['fecha_objetivo']) {
        return strcmp((string) $a['tarea']['titulo'], (string) $b['tarea']['titulo']);
    }

    return strcmp($a['fecha_objetivo'], $b['fecha_objetivo']);
});

$pageTitle = 'Checklist diario';
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-sm-flex align-items-center justify-content-between mb-4">
    <h1 class="h3 mb-0 text-gray-800">Checklist diario</h1>
    <span class="small text-muted">Puedes registrar hoy y hasta <?= CHECKLIST_BACKFILL_DIAS ?> dias atras.</span>
</div>

<?php if (!$checksTableReady): ?>
    <div class="alert alert-warning">
        <strong>Checklist no habilitado:</strong> Falta crear la tabla <code>recurrente_checks</code>.
        Ejecuta nuevamente <code>database.sql</code> para aplicar la migracion.
    </div>
<?php endif; ?>

<div class="row">
    <div class="col-lg-6">
        <div class="card shadow mb-4 border-left-warning">
            <div class="card-header py-3">
                <h6 class="m-0 font-weight-bold text-warning">Pendientes de hoy (<?= e(fecha_es($hoy)) ?>)</h6>
            </div>
            <div class="card-body">
                <?php if (!$pendientesHoy): ?>
                    <p class="text-muted mb-0">No tienes pendientes recurrentes para hoy.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered mb-0">
                            <thead class="thead-light">
                                <tr>
                                    <th>Tarea</th>
                                    <?php if (is_admin()): ?><th>Responsable</th><?php endif; ?>
                                    <th>Frecuencia</th>
                                    <th>Accion</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($pendientesHoy as $item): ?>
                                <tr>
                                    <td><?= e((string) $item['tarea']['titulo']) ?></td>
                                    <?php if (is_admin()): ?><td><?= e((string) $item['tarea']['responsable']) ?></td><?php endif; ?>
                                    <td><?= e(ucfirst((string) $item['tarea']['frecuencia_recurrencia'])) ?></td>
                                    <td>
                                        <form method="post" class="d-inline">
                                            <input type="hidden" name="registrar_check" value="1">
                                            <input type="hidden" name="tarea_id" value="<?= (int) $item['tarea']['id'] ?>">
                                            <input type="hidden" name="fecha_objetivo" value="<?= e($item['fecha_objetivo']) ?>">
                                            <button class="btn btn-sm btn-success" <?= !$checksTableReady ? 'disabled' : '' ?>>
                                                <i class="fas fa-check mr-1"></i>Marcar
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card shadow mb-4 border-left-success">
            <div class="card-header py-3">
                <h6 class="m-0 font-weight-bold text-success">Completadas hoy</h6>
            </div>
            <div class="card-body">
                <?php if (!$completadasHoy): ?>
                    <p class="text-muted mb-0">Aun no registras cumplimientos hoy.</p>
                <?php else: ?>
                    <ul class="list-group">
                        <?php foreach ($completadasHoy as $item): ?>
                            <li class="list-group-item">
                                <div class="font-weight-bold"><?= e((string) $item['tarea']['titulo']) ?></div>
                                <small class="text-muted">
                                    Marcada por <?= e((string) $item['check']['marcado_por']) ?> - <?= e((string) $item['check']['fecha_check']) ?>
                                </small>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="card shadow mb-4 border-left-danger">
    <div class="card-header py-3">
        <h6 class="m-0 font-weight-bold text-danger">Atrasadas sin marcar (ultimos <?= CHECKLIST_BACKFILL_DIAS ?> dias)</h6>
    </div>
    <div class="card-body">
        <?php if (!$atrasadasPendientes): ?>
            <p class="text-muted mb-0">No hay atrasadas pendientes en la ventana de correccion.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm table-bordered mb-0">
                    <thead class="thead-light">
                        <tr>
                            <th>Fecha objetivo</th>
                            <th>Tarea</th>
                            <?php if (is_admin()): ?><th>Responsable</th><?php endif; ?>
                            <th>Frecuencia</th>
                            <th>Accion</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($atrasadasPendientes as $item): ?>
                        <tr>
                            <td class="text-danger font-weight-bold"><?= e(fecha_es($item['fecha_objetivo'])) ?></td>
                            <td><?= e((string) $item['tarea']['titulo']) ?></td>
                            <?php if (is_admin()): ?><td><?= e((string) $item['tarea']['responsable']) ?></td><?php endif; ?>
                            <td><?= e(ucfirst((string) $item['tarea']['frecuencia_recurrencia'])) ?></td>
                            <td>
                                <form method="post" class="d-inline">
                                    <input type="hidden" name="registrar_check" value="1">
                                    <input type="hidden" name="tarea_id" value="<?= (int) $item['tarea']['id'] ?>">
                                    <input type="hidden" name="fecha_objetivo" value="<?= e($item['fecha_objetivo']) ?>">
                                    <button class="btn btn-sm btn-outline-danger" <?= !$checksTableReady ? 'disabled' : '' ?>>
                                        <i class="fas fa-history mr-1"></i>Registrar atrasada
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
