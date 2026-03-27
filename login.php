<?php
// Pantalla de inicio de sesion del sistema.
declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

if (is_logged_in()) {
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $error = 'Debes completar email y password.';
    } else {
        $sql = 'SELECT id, nombre, email, password_hash, rol, filial, activo FROM usuarios WHERE email = :email LIMIT 1';
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':email' => $email]);
        $usuario = $stmt->fetch();

        if (!$usuario || (int) $usuario['activo'] !== 1 || !password_verify($password, $usuario['password_hash'])) {
            $error = 'Credenciales invalidas o usuario inactivo.';
        } else {
            session_regenerate_id(true);
            $_SESSION['usuario_id'] = (int) $usuario['id'];
            $_SESSION['nombre'] = $usuario['nombre'];
            $_SESSION['email'] = $usuario['email'];
            $_SESSION['rol'] = $usuario['rol'];
            $_SESSION['filial'] = $usuario['filial'];
            $_SESSION['last_activity'] = time();

            header('Location: index.php');
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>Login | Sistema de Tareas</title>
    <link rel="icon" type="image/x-icon" href="Favicon.ico">
    <link rel="shortcut icon" type="image/x-icon" href="Favicon.ico">
    <link href="assets/vendor/fontawesome-free/css/all.min.css" rel="stylesheet" type="text/css">
    <link href="https://fonts.googleapis.com/css?family=Nunito:200,300,400,600,700,800,900" rel="stylesheet">
    <link href="assets/css/sb-admin-2.min.css" rel="stylesheet">
    <style>
        .login-logo-wrap {
            display: inline-block;
            background: #f8f9fc;
            border-radius: 14px;
            padding: 10px 14px;
            box-shadow: 0 6px 18px rgba(78, 115, 223, 0.18);
        }

        .login-logo-img {
            display: block;
            max-width: 240px;
            width: 100%;
            height: auto;
            border-radius: 10px;
        }
    </style>
</head>
<body class="bg-gradient-primary">
<div class="container">
    <div class="row justify-content-center">
        <div class="col-xl-5 col-lg-6 col-md-8">
            <div class="card o-hidden border-0 shadow-lg my-5">
                <div class="card-body p-0">
                    <div class="p-5">
                        <div class="text-center">
                            <div class="login-logo-wrap mb-4">
                                <img src="Logo-task.png" alt="Logo Task Manager" class="login-logo-img">
                            </div>
                        </div>

                        <form class="user" method="post" novalidate>
                            <div class="form-group">
                                <input type="email" class="form-control form-control-user" name="email" placeholder="Email" required>
                            </div>
                            <div class="form-group">
                                <input type="password" class="form-control form-control-user" name="password" placeholder="Password" required>
                            </div>
                            <button type="submit" class="btn btn-primary btn-user btn-block">Ingresar</button>
                        </form>
                        <hr>
                        <p class="small text-center text-muted mb-0">Demo: admin.comercial@empresa.com / password</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="assets/vendor/jquery/jquery.min.js"></script>
<script src="assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="assets/vendor/jquery-easing/jquery.easing.min.js"></script>
<script src="assets/js/sb-admin-2.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<?php if ($error !== ''): ?>
<script>
window.addEventListener('load', function () {
    if (!window.Swal) {
        return;
    }
    Swal.fire({
        icon: 'error',
        title: 'Error de acceso',
        text: <?= json_encode($error, JSON_UNESCAPED_UNICODE) ?>,
        confirmButtonColor: '#4e73df'
    });
});
</script>
<?php endif; ?>
</body>
</html>
