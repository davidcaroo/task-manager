<?php
// Funciones comunes del modulo de reportes (filtros, periodos y consultas).
declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_login();

/**
 * Devuelve periodo saneado.
 */
function report_periodo(array $input, bool $allowCustom = true): string
{
    $periodo = trim((string) ($input['periodo'] ?? 'semana'));
    $validos = $allowCustom ? ['semana', 'mes', 'personalizado'] : ['semana', 'mes'];

    if (!in_array($periodo, $validos, true)) {
        return 'semana';
    }

    return $periodo;
}

/**
 * Valida formato de fecha YYYY-MM-DD.
 */
function report_fecha_valida(string $fecha): bool
{
    $dt = DateTime::createFromFormat('Y-m-d', $fecha);
    return $dt instanceof DateTime && $dt->format('Y-m-d') === $fecha;
}

/**
 * Calcula rango del periodo solicitado.
 * Semana: lunes a domingo.
 */
function report_rango_fechas(string $periodo, array $input): array
{
    $hoy = new DateTimeImmutable('today');

    if ($periodo === 'mes') {
        $inicio = $hoy->modify('first day of this month');
        $fin = $hoy->modify('last day of this month');
        return [$inicio->format('Y-m-d'), $fin->format('Y-m-d')];
    }

    if ($periodo === 'personalizado') {
        $inicio = trim((string) ($input['fecha_inicio'] ?? ''));
        $fin = trim((string) ($input['fecha_fin'] ?? ''));

        if (!report_fecha_valida($inicio) || !report_fecha_valida($fin)) {
            return report_rango_fechas('semana', $input);
        }

        if ($inicio > $fin) {
            [$inicio, $fin] = [$fin, $inicio];
        }

        return [$inicio, $fin];
    }

    $diaSemana = (int) $hoy->format('N');
    $inicio = $hoy->modify('-' . ($diaSemana - 1) . ' days');
    $fin = $inicio->modify('+6 days');
    return [$inicio->format('Y-m-d'), $fin->format('Y-m-d')];
}

/**
 * Etiqueta legible del periodo.
 */
function report_etiqueta_periodo(string $periodo, string $inicio, string $fin): string
{
    if ($periodo === 'mes') {
        return 'Este mes (' . fecha_es($inicio) . ' - ' . fecha_es($fin) . ')';
    }

    if ($periodo === 'personalizado') {
        return 'Personalizado (' . fecha_es($inicio) . ' - ' . fecha_es($fin) . ')';
    }

    return 'Esta semana (' . fecha_es($inicio) . ' - ' . fecha_es($fin) . ')';
}

/**
 * Sanea filial para filtros.
 */
function report_filial(array $input, bool $isAdmin): string
{
    if (!$isAdmin) {
        return current_user_filial();
    }

    $filial = trim((string) ($input['filial'] ?? 'todas'));
    $validos = ['todas', 'comercial', 'logistica'];
    return in_array($filial, $validos, true) ? $filial : 'todas';
}

/**
 * Sanea filtro de responsable.
 */
function report_responsable(array $input, bool $isAdmin): int
{
    if (!$isAdmin) {
        return current_user_id();
    }

    $responsable = (int) ($input['responsable'] ?? 0);
    return max(0, $responsable);
}

/**
 * Datos del reporte de rendimiento por empleado.
 */
function report_data_rendimiento(PDO $pdo, bool $isAdmin, string $inicio, string $fin, string $filial): array
{
    $params = [
        ':inicio' => $inicio,
        ':fin' => $fin,
    ];

    $whereUsuarios = ["u.rol = 'empleado'", 'u.activo = 1'];

    if (!$isAdmin) {
        $whereUsuarios[] = 'u.id = :usuario_id';
        $params[':usuario_id'] = current_user_id();
    }

    if ($filial !== 'todas') {
        $whereUsuarios[] = 'u.filial = :filial';
        $params[':filial'] = $filial;
    }

    // Universo del reporte: tareas cuya ventana planificada se cruza con el periodo.
    $sql = "
        SELECT
            u.id,
            u.nombre,
            u.filial,
            SUM(
                CASE
                    WHEN t.id IS NOT NULL
                     AND t.en_periodo = 1
                    THEN 1 ELSE 0
                END
            ) AS asignadas,
            SUM(
                CASE
                    WHEN t.estado = 'completada'
                     AND t.fecha_completado IS NOT NULL
                     AND t.en_periodo = 1
                    THEN 1 ELSE 0
                END
            ) AS completadas,
            SUM(
                CASE
                    WHEN t.estado = 'completada'
                     AND t.fecha_completado IS NOT NULL
                     AND DATE(t.fecha_completado) <= t.fecha_limite
                     AND t.en_periodo = 1
                    THEN 1 ELSE 0
                END
            ) AS a_tiempo,
            SUM(
                CASE
                    WHEN t.estado = 'completada'
                     AND t.fecha_completado IS NOT NULL
                     AND DATE(t.fecha_completado) > t.fecha_limite
                     AND t.en_periodo = 1
                    THEN 1 ELSE 0
                END
            ) AS con_retraso,
            SUM(
                CASE
                    WHEN t.estado = 'completada'
                     AND t.fecha_completado IS NOT NULL
                     AND DATE(t.fecha_completado) > t.fecha_limite
                     AND t.en_periodo = 1
                    THEN DATEDIFF(DATE(t.fecha_completado), t.fecha_limite)
                    ELSE 0
                END
            ) AS suma_dias_retraso,
            SUM(
                CASE
                    WHEN t.estado IN ('pendiente', 'en_progreso')
                     AND t.fecha_limite >= CURDATE()
                     AND t.en_periodo = 1
                    THEN 1 ELSE 0
                END
            ) AS pendientes,
            SUM(
                CASE
                                        WHEN (t.estado = 'vencida'
                                            OR (t.estado <> 'completada' AND t.fecha_limite < CURDATE()))
                     AND t.en_periodo = 1
                    THEN 1 ELSE 0
                END
            ) AS vencidas
        FROM usuarios u
        LEFT JOIN (
            SELECT
                t.*,
                CASE
                    WHEN COALESCE(t.fecha_inicio, t.fecha_limite) <= :fin
                     AND t.fecha_limite >= :inicio
                    THEN 1 ELSE 0
                END AS en_periodo
            FROM tareas t
        ) t ON t.responsable_id = u.id
        WHERE " . implode(' AND ', $whereUsuarios) . "
        GROUP BY u.id, u.nombre, u.filial
        ORDER BY u.nombre ASC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $asignadas = (int) ($row['asignadas'] ?? 0);
        $completadas = (int) ($row['completadas'] ?? 0);
        $conRetraso = (int) ($row['con_retraso'] ?? 0);
        $sumaDiasRetraso = (int) ($row['suma_dias_retraso'] ?? 0);
        $row['cumplimiento'] = $asignadas > 0 ? round(($completadas / $asignadas) * 100, 2) : 0.0;
        $row['retraso_promedio_dias'] = $conRetraso > 0 ? round($sumaDiasRetraso / $conRetraso, 2) : 0.0;
    }

    return $rows;
}

function report_dias_activos_en_periodo(
    string $inicioPeriodo,
    string $finPeriodo,
    ?string $fechaInicioTarea,
    string $fechaLimiteTarea
): int
{
    $inicioBase = $fechaInicioTarea !== null && $fechaInicioTarea !== '' ? $fechaInicioTarea : $fechaLimiteTarea;

    $dtInicioPeriodo = DateTimeImmutable::createFromFormat('Y-m-d', $inicioPeriodo);
    $dtFinPeriodo = DateTimeImmutable::createFromFormat('Y-m-d', $finPeriodo);
    $dtInicioTarea = DateTimeImmutable::createFromFormat('Y-m-d', $inicioBase);
    $dtFinTarea = DateTimeImmutable::createFromFormat('Y-m-d', $fechaLimiteTarea);

    if (!$dtInicioPeriodo || !$dtFinPeriodo || !$dtInicioTarea || !$dtFinTarea) {
        return 0;
    }

    $inicio = $dtInicioPeriodo > $dtInicioTarea ? $dtInicioPeriodo : $dtInicioTarea;
    $fin = $dtFinPeriodo < $dtFinTarea ? $dtFinPeriodo : $dtFinTarea;

    if ($inicio > $fin) {
        return 0;
    }

    return ((int) $inicio->diff($fin)->format('%a')) + 1;
}

/**
 * Calcula esperadas para tareas recurrentes segun periodo/frecuencia.
 */
function report_esperadas_recurrentes(
    string $frecuencia,
    string $periodo,
    string $inicioPeriodo,
    string $finPeriodo,
    ?string $fechaInicioTarea,
    string $fechaLimiteTarea
): int
{
    $frecuencia = strtolower($frecuencia);
    $diasActivos = report_dias_activos_en_periodo($inicioPeriodo, $finPeriodo, $fechaInicioTarea, $fechaLimiteTarea);

    if ($periodo === 'semana') {
        if ($frecuencia === 'diaria') {
            return $diasActivos;
        }
        if ($frecuencia === 'semanal') {
            return $diasActivos > 0 ? 1 : 0;
        }
        if ($frecuencia === 'mensual') {
            return 0;
        }
    }

    if ($periodo === 'mes') {
        if ($frecuencia === 'diaria') {
            return $diasActivos;
        }
        if ($frecuencia === 'semanal') {
            return (int) ceil($diasActivos / 7);
        }
        if ($frecuencia === 'mensual') {
            return $diasActivos > 0 ? 1 : 0;
        }
    }

    return 0;
}

/**
 * Datos del reporte de cumplimiento de recurrentes.
 */
function report_data_recurrentes(PDO $pdo, bool $isAdmin, string $periodo, string $inicio, string $fin, string $filial): array
{
    $params = [
        ':inicio' => $inicio,
        ':fin' => $fin,
    ];

    $where = ['t.es_recurrente = 1', 't.frecuencia_recurrencia IS NOT NULL'];

    // En vista semanal solo se consideran tareas diarias y semanales.
    if ($periodo === 'semana') {
        $where[] = "t.frecuencia_recurrencia IN ('diaria', 'semanal')";
    }

    if (!$isAdmin) {
        $where[] = 't.responsable_id = :usuario_id';
        $params[':usuario_id'] = current_user_id();
    }

    if ($filial !== 'todas') {
        $where[] = 't.filial = :filial';
        $params[':filial'] = $filial;
    }

    $checksTableReady = table_exists($pdo, 'recurrente_checks');

    if ($checksTableReady) {
        $sql = "
            SELECT
                t.id,
                t.titulo,
                t.filial,
                t.fecha_inicio,
                t.fecha_limite,
                t.frecuencia_recurrencia,
                t.estado,
                t.fecha_completado,
                u.nombre AS responsable,
                COALESCE(rc.completadas, 0) AS completadas
            FROM tareas t
            INNER JOIN usuarios u ON u.id = t.responsable_id
            LEFT JOIN (
                SELECT tarea_id, COUNT(*) AS completadas
                FROM recurrente_checks
                WHERE fecha_objetivo BETWEEN :inicio AND :fin
                GROUP BY tarea_id
            ) rc ON rc.tarea_id = t.id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY t.titulo ASC
        ";
    } else {
        $sql = "
            SELECT
                t.id,
                t.titulo,
                t.filial,
                t.fecha_inicio,
                t.fecha_limite,
                t.frecuencia_recurrencia,
                t.estado,
                t.fecha_completado,
                u.nombre AS responsable,
                CASE
                    WHEN t.estado = 'completada'
                     AND t.fecha_completado IS NOT NULL
                     AND DATE(t.fecha_completado) BETWEEN :inicio AND :fin
                    THEN 1 ELSE 0
                END AS completadas
            FROM tareas t
            INNER JOIN usuarios u ON u.id = t.responsable_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY t.titulo ASC
        ";
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $diasActivos = report_dias_activos_en_periodo(
            $inicio,
            $fin,
            isset($row['fecha_inicio']) ? (string) $row['fecha_inicio'] : null,
            (string) $row['fecha_limite']
        );
        $esperadas = report_esperadas_recurrentes(
            (string) $row['frecuencia_recurrencia'],
            $periodo,
            $inicio,
            $fin,
            isset($row['fecha_inicio']) ? (string) $row['fecha_inicio'] : null,
            (string) $row['fecha_limite']
        );
        $completadas = (int) ($row['completadas'] ?? 0);

        $row['dias_activos'] = $diasActivos;
        $row['esperadas'] = $esperadas;
        $row['cumplimiento'] = $esperadas > 0 ? round(($completadas / $esperadas) * 100, 2) : 0.0;

        if ($row['cumplimiento'] >= 100) {
            $row['estado_cumplimiento'] = 'Perfecto';
            $row['estado_badge'] = 'success';
        } elseif ($row['cumplimiento'] >= 50) {
            $row['estado_cumplimiento'] = 'Parcial';
            $row['estado_badge'] = 'warning';
        } else {
            $row['estado_cumplimiento'] = 'Critico';
            $row['estado_badge'] = 'danger';
        }
    }

    return $rows;
}

/**
 * Datos del reporte de tareas vencidas y calculos KPI.
 */
function report_data_vencidas(PDO $pdo, bool $isAdmin, string $inicio, string $fin, string $filial, int $responsable): array
{
    $params = [
        ':inicio' => $inicio,
        ':fin' => $fin,
    ];

    $where = [
        'DATE(t.fecha_limite) BETWEEN :inicio AND :fin',
        "(
            (t.estado <> 'completada' AND t.fecha_limite < CURDATE())
            OR (t.fecha_completado IS NOT NULL AND DATE(t.fecha_completado) > t.fecha_limite)
            OR t.estado = 'vencida'
        )",
    ];

    if (!$isAdmin) {
        $where[] = 't.responsable_id = :usuario_id';
        $params[':usuario_id'] = current_user_id();
    } elseif ($responsable > 0) {
        $where[] = 't.responsable_id = :responsable';
        $params[':responsable'] = $responsable;
    }

    if ($filial !== 'todas') {
        $where[] = 't.filial = :filial';
        $params[':filial'] = $filial;
    }

    $sql = "
        SELECT
            t.id,
            t.titulo,
            t.filial,
            t.prioridad,
            t.estado,
            t.fecha_limite,
            t.fecha_completado,
            u.id AS responsable_id,
            u.nombre AS responsable,
            CASE
                WHEN t.estado = 'completada' AND t.fecha_completado IS NOT NULL
                    THEN GREATEST(DATEDIFF(DATE(t.fecha_completado), t.fecha_limite), 0)
                ELSE GREATEST(DATEDIFF(CURDATE(), t.fecha_limite), 0)
            END AS dias_vencida
        FROM tareas t
        INNER JOIN usuarios u ON u.id = t.responsable_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY t.fecha_limite ASC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $total = count($rows);
    $sumDias = 0;
    $porEmpleado = [];
    $porFilial = [];
    $porDia = [];

    foreach ($rows as $row) {
        $dias = (int) $row['dias_vencida'];
        $sumDias += $dias;

        $porEmpleado[$row['responsable']] = ($porEmpleado[$row['responsable']] ?? 0) + 1;
        $porFilial[$row['filial']] = ($porFilial[$row['filial']] ?? 0) + 1;

        $dia = (string) $row['fecha_limite'];
        $porDia[$dia] = ($porDia[$dia] ?? 0) + 1;
    }

    $promedioDias = $total > 0 ? round($sumDias / $total, 2) : 0.0;

    arsort($porEmpleado);
    arsort($porFilial);

    $empleadoTop = $total > 0 ? (string) array_key_first($porEmpleado) : '-';
    $filialTop = $total > 0 ? (string) array_key_first($porFilial) : '-';

    $fechas = [];
    $acumulado = [];
    $dtInicio = new DateTime($inicio);
    $dtFin = new DateTime($fin);
    $running = 0;

    while ($dtInicio <= $dtFin) {
        $key = $dtInicio->format('Y-m-d');
        $running += (int) ($porDia[$key] ?? 0);
        $fechas[] = $dtInicio->format('d/m');
        $acumulado[] = $running;
        $dtInicio->modify('+1 day');
    }

    return [
        'rows' => $rows,
        'kpi_total' => $total,
        'kpi_promedio_dias' => $promedioDias,
        'kpi_empleado_top' => $empleadoTop,
        'kpi_filial_top' => $filialTop,
        'line_labels' => $fechas,
        'line_data' => $acumulado,
    ];
}

/**
 * Query string util para mantener filtros entre enlaces.
 */
function report_build_query(array $params): string
{
    return http_build_query($params);
}
