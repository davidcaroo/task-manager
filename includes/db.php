<?php
// Conexion PDO centralizada para MySQL.
declare(strict_types=1);

/**
 * Carga un archivo .env simple de pares CLAVE=VALOR.
 */
function load_env_file(string $envPath): void
{
    if (!is_file($envPath) || !is_readable($envPath)) {
        return;
    }

    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        $eqPos = strpos($line, '=');
        if ($eqPos === false) {
            continue;
        }

        $key = trim(substr($line, 0, $eqPos));
        $value = trim(substr($line, $eqPos + 1));

        if ($key === '') {
            continue;
        }

        if ((str_starts_with($value, '"') && str_ends_with($value, '"'))
            || (str_starts_with($value, "'") && str_ends_with($value, "'"))) {
            $value = substr($value, 1, -1);
        }

        if (getenv($key) === false) {
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }
}

/**
 * Obtiene variable de entorno con fallback.
 */
function env_value(string $key, string $default = ''): string
{
    $value = getenv($key);
    if ($value === false || $value === null || $value === '') {
        return $default;
    }

    return (string) $value;
}

$projectRoot = dirname(__DIR__);
$defaultEnvPath = $projectRoot . DIRECTORY_SEPARATOR . '.env';

// Permite cargar un .env fuera del webroot via APP_ENV_PATH, ideal para produccion.
$externalEnvPath = env_value('APP_ENV_PATH', '');
if ($externalEnvPath !== '') {
    load_env_file($externalEnvPath);
}

load_env_file($defaultEnvPath);

$host = env_value('DB_HOST', 'localhost');
$dbname = env_value('DB_NAME', 'sistema_tareas');
$username = env_value('DB_USER', 'root');
$password = env_value('DB_PASS', '');
$charset = env_value('DB_CHARSET', 'utf8mb4');

$dsn = "mysql:host={$host};dbname={$dbname};charset={$charset}";
$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

try {
    $pdo = new PDO($dsn, $username, $password, $options);
} catch (PDOException $e) {
    die('Error de conexion a la base de datos.');
}
