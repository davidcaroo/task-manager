<?php
// Funciones reutilizables para vistas y utilidades comunes.
declare(strict_types=1);

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function set_flash(string $type, string $message): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    $_SESSION['flash'] = [
        'type' => $type,
        'message' => $message,
    ];
}

function get_flash(): ?array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    if (!isset($_SESSION['flash'])) {
        return null;
    }

    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);

    return $flash;
}

function estado_badge_class(string $estado): string
{
    $map = [
        'pendiente' => 'warning',
        'en_progreso' => 'info',
        'completada' => 'success',
        'vencida' => 'danger',
    ];

    return $map[$estado] ?? 'secondary';
}

function estado_label(string $estado): string
{
    $map = [
        'pendiente' => 'Pendiente',
        'en_progreso' => 'En progreso',
        'completada' => 'Completada',
        'vencida' => 'Vencida',
    ];

    return $map[$estado] ?? ucfirst($estado);
}

function prioridad_badge_class(string $prioridad): string
{
    $map = [
        'alta' => 'danger',
        'media' => 'warning',
        'baja' => 'success',
    ];

    return $map[$prioridad] ?? 'secondary';
}

function prioridad_label(string $prioridad): string
{
    $map = [
        'alta' => 'Alta',
        'media' => 'Media',
        'baja' => 'Baja',
    ];

    return $map[$prioridad] ?? ucfirst($prioridad);
}

function filial_label(string $filial): string
{
    return $filial === 'logistica' ? 'Logistica' : 'Comercial';
}

function fecha_es(?string $date): string
{
    if (!$date) {
        return '-';
    }

    $ts = strtotime($date);
    if ($ts === false) {
        return $date;
    }

    return date('d/m/Y', $ts);
}

function estado_options(): array
{
    return ['pendiente', 'en_progreso', 'completada', 'vencida'];
}

function db_enum_values(PDO $pdo, string $tableName, string $columnName): array
{
    static $cache = [];

    $key = strtolower($tableName . '.' . $columnName);
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }

    $sql = '
        SELECT COLUMN_TYPE
        FROM information_schema.columns
        WHERE table_schema = DATABASE()
          AND table_name = :table_name
          AND column_name = :column_name
        LIMIT 1
    ';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':table_name' => $tableName,
        ':column_name' => $columnName,
    ]);

    $columnType = (string) $stmt->fetchColumn();
    if (!str_starts_with(strtolower($columnType), 'enum(')) {
        $cache[$key] = [];
        return $cache[$key];
    }

    preg_match_all("/'([^']*)'/", $columnType, $matches);
    $values = array_map(static function (string $value): string {
        return str_replace("\\'", "'", $value);
    }, $matches[1] ?? []);

    $cache[$key] = $values;
    return $cache[$key];
}

function resolve_estado_for_db(PDO $pdo, string $estado): ?string
{
    $dbValues = db_enum_values($pdo, 'tareas', 'estado');
    if ($dbValues === []) {
        return $estado;
    }

    if (in_array($estado, $dbValues, true)) {
        return $estado;
    }

    $map = [
        'en_progreso' => ['en progreso', 'en-progreso', 'enprogreso'],
        'completada' => ['completa', 'finalizada', 'terminada'],
        'pendiente' => ['por_hacer', 'por hacer'],
        'vencida' => ['vencido', 'atrasada', 'atrasado'],
    ];

    foreach ($map[$estado] ?? [] as $alt) {
        if (in_array($alt, $dbValues, true)) {
            return $alt;
        }
    }

    return null;
}

function update_task_status(PDO $pdo, int $tareaId, string $estadoDb): void
{
    $hasFechaCompletado = column_exists($pdo, 'tareas', 'fecha_completado');

    if ($hasFechaCompletado) {
        try {
            $sql = "
                UPDATE tareas
                SET estado = :estado_set,
                    fecha_completado = CASE
                        WHEN :estado_check = 'completada' THEN NOW()
                        ELSE fecha_completado
                    END
                WHERE id = :id
            ";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':estado_set' => $estadoDb,
                ':estado_check' => $estadoDb,
                ':id' => $tareaId,
            ]);
            return;
        } catch (Throwable $e) {
            error_log('Fallo update con fecha_completado, se intentara solo estado: ' . $e->getMessage());
        }
    }

    $stmt = $pdo->prepare('UPDATE tareas SET estado = :estado_set WHERE id = :id');
    $stmt->execute([
        ':estado_set' => $estadoDb,
        ':id' => $tareaId,
    ]);
}

function prioridad_options(): array
{
    return ['alta', 'media', 'baja'];
}

function filial_options(): array
{
    return ['comercial', 'logistica'];
}

function recurrencia_options(): array
{
    return ['diaria', 'semanal', 'mensual'];
}

function allowed_file_extensions(): array
{
    return ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png', 'zip'];
}

function build_where_for_role(bool $isAdmin): string
{
    return $isAdmin ? '1=1' : 't.responsable_id = :usuario_id';
}

function fecha_iso_valida(string $fecha): bool
{
    $dt = DateTime::createFromFormat('Y-m-d', $fecha);
    return $dt instanceof DateTime && $dt->format('Y-m-d') === $fecha;
}

function calcular_fecha_limite(string $fechaInicio, int $diasEstimados): ?string
{
    if (!fecha_iso_valida($fechaInicio) || $diasEstimados < 0) {
        return null;
    }

    $inicio = DateTimeImmutable::createFromFormat('Y-m-d', $fechaInicio);
    if (!$inicio) {
        return null;
    }

    return $inicio->modify('+' . $diasEstimados . ' days')->format('Y-m-d');
}

function table_exists(PDO $pdo, string $tableName): bool
{
    static $cache = [];

    $key = strtolower($tableName);
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }

    $sql = '
        SELECT 1
        FROM information_schema.tables
        WHERE table_schema = DATABASE()
          AND table_name = :table_name
        LIMIT 1
    ';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':table_name' => $tableName]);

    $cache[$key] = (bool) $stmt->fetchColumn();
    return $cache[$key];
}

function column_exists(PDO $pdo, string $tableName, string $columnName): bool
{
    static $cache = [];

    $key = strtolower($tableName . '.' . $columnName);
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }

    $sql = '
        SELECT 1
        FROM information_schema.columns
        WHERE table_schema = DATABASE()
          AND table_name = :table_name
          AND column_name = :column_name
        LIMIT 1
    ';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':table_name' => $tableName,
        ':column_name' => $columnName,
    ]);

    $cache[$key] = (bool) $stmt->fetchColumn();
    return $cache[$key];
}

function recurrente_aplica_fecha(array $tarea, string $fecha): bool
{
    if (!fecha_iso_valida($fecha)) {
        return false;
    }

    $inicio = (string) ($tarea['fecha_inicio'] ?? '');
    $limite = (string) ($tarea['fecha_limite'] ?? '');

    if (!fecha_iso_valida($limite)) {
        return false;
    }

    if (!fecha_iso_valida($inicio)) {
        $inicio = $limite;
    }

    if ($fecha < $inicio || $fecha > $limite) {
        return false;
    }

    $frecuencia = (string) ($tarea['frecuencia_recurrencia'] ?? '');

    if ($frecuencia === 'diaria') {
        return true;
    }

    if ($frecuencia === 'semanal') {
        $dowInicio = (int) (new DateTimeImmutable($inicio))->format('N');
        $dowFecha = (int) (new DateTimeImmutable($fecha))->format('N');
        return $dowInicio === $dowFecha;
    }

    if ($frecuencia === 'mensual') {
        $diaInicio = (int) (new DateTimeImmutable($inicio))->format('j');
        $diaFecha = (int) (new DateTimeImmutable($fecha))->format('j');
        return $diaInicio === $diaFecha;
    }

    return false;
}
