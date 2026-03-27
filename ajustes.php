<?php
// Pantalla de ajustes para cambio de password del usuario autenticado.
declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_login();

$errores = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $passwordActual = (string) ($_POST['password_actual'] ?? '');
    $passwordNueva = (string) ($_POST['password_nueva'] ?? '');
    $passwordConfirmar = (string) ($_POST['password_confirmar'] ?? '');

    if ($passwordActual === '' || $passwordNueva === '' || $passwordConfirmar === '') {
        $errores[] = 'Todos los campos son obligatorios.';
    }

    if (strlen($passwordNueva) < 8) {
        $errores[] = 'La nueva password debe tener al menos 8 caracteres.';
    }

    if (!preg_match('/[A-Z]/', $passwordNueva)) {
        $errores[] = 'La nueva contraseña debe incluir al menos una letra mayuscula.';
    }

    if (!preg_match('/[0-9]/', $passwordNueva)) {
        $errores[] = 'La nueva contraseña debe incluir al menos un numero.';
    }

    if (!preg_match('/[^a-zA-Z0-9]/', $passwordNueva)) {
        $errores[] = 'La nueva contraseña debe incluir al menos un simbolo.';
    }

    if ($passwordNueva !== $passwordConfirmar) {
        $errores[] = 'La confirmacion de la nueva contraseña no coincide.';
    }

    if (!$errores) {
        $stmt = $pdo->prepare('SELECT password_hash FROM usuarios WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => current_user_id()]);
        $hashActual = (string) $stmt->fetchColumn();

        if ($hashActual === '' || !password_verify($passwordActual, $hashActual)) {
            $errores[] = 'La contraseña actual es incorrecta.';
        } elseif (password_verify($passwordNueva, $hashActual)) {
            $errores[] = 'La nueva contraseña debe ser diferente a la actual.';
        } else {
            $nuevoHash = password_hash($passwordNueva, PASSWORD_DEFAULT);
            $stmtUpdate = $pdo->prepare('UPDATE usuarios SET password_hash = :password_hash WHERE id = :id');
            $stmtUpdate->execute([
                ':password_hash' => $nuevoHash,
                ':id' => current_user_id(),
            ]);

            set_flash('success', 'Contraseña actualizada correctamente.');
            header('Location: ajustes.php');
            exit;
        }
    }
}

$pageTitle = 'Ajustes';
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-sm-flex align-items-center justify-content-between mb-4">
    <h1 class="h3 mb-0 text-gray-800">Ajustes de cuenta</h1>
</div>

<?php if ($errores): ?>
    <div class="alert alert-danger" role="alert">
        <ul class="mb-0">
            <?php foreach ($errores as $error): ?>
                <li><?= e($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="row">
    <div class="col-lg-7 col-md-10">
        <div class="card shadow mb-4">
            <div class="card-header py-3">
                <h6 class="m-0 font-weight-bold text-primary">Cambiar password</h6>
            </div>
            <div class="card-body">
                <form method="post" novalidate>
                    <div class="form-group">
                        <label>Contraseña actual</label>
                        <div class="input-group">
                            <input type="password" name="password_actual" id="password_actual" class="form-control" required>
                            <div class="input-group-append">
                                <button type="button" class="btn btn-outline-secondary toggle-password" data-target="password_actual" aria-label="Mostrar u ocultar password actual">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Nueva contraseña</label>
                        <div class="input-group">
                            <input type="password" name="password_nueva" id="password_nueva" class="form-control" minlength="8" required>
                            <div class="input-group-append">
                                <button type="button" class="btn btn-outline-secondary toggle-password" data-target="password_nueva" aria-label="Mostrar u ocultar nueva contraseña">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                        </div>
                        <ul class="list-unstyled small mt-2 mb-0" id="passwordChecklist">
                            <li id="rule-length" class="text-muted"><i class="far fa-circle mr-1"></i> Minimo 8 caracteres</li>
                            <li id="rule-uppercase" class="text-muted"><i class="far fa-circle mr-1"></i> Al menos 1 mayuscula</li>
                            <li id="rule-number" class="text-muted"><i class="far fa-circle mr-1"></i> Al menos 1 numero</li>
                            <li id="rule-symbol" class="text-muted"><i class="far fa-circle mr-1"></i> Al menos 1 simbolo</li>
                        </ul>
                    </div>

                    <div class="form-group">
                        <label>Confirmar nueva contraseña</label>
                        <div class="input-group">
                            <input type="password" name="password_confirmar" id="password_confirmar" class="form-control" minlength="8" required>
                            <div class="input-group-append">
                                <button type="button" class="btn btn-outline-secondary toggle-password" data-target="password_confirmar" aria-label="Mostrar u ocultar confirmacion de contraseña">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary">Guardar cambios</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const toggles = document.querySelectorAll('.toggle-password');
    toggles.forEach(function (btn) {
        btn.addEventListener('click', function () {
            const targetId = btn.getAttribute('data-target');
            const input = document.getElementById(targetId);
            if (!input) {
                return;
            }

            const icon = btn.querySelector('i');
            const isPassword = input.type === 'password';
            input.type = isPassword ? 'text' : 'password';
            if (icon) {
                icon.classList.toggle('fa-eye', !isPassword);
                icon.classList.toggle('fa-eye-slash', isPassword);
            }
        });
    });

    const passwordInput = document.getElementById('password_nueva');
    const rules = {
        length: document.getElementById('rule-length'),
        uppercase: document.getElementById('rule-uppercase'),
        number: document.getElementById('rule-number'),
        symbol: document.getElementById('rule-symbol')
    };

    function setRuleState(el, ok) {
        if (!el) {
            return;
        }
        el.classList.toggle('text-success', ok);
        el.classList.toggle('text-muted', !ok);

        const icon = el.querySelector('i');
        if (icon) {
            icon.classList.toggle('far', !ok);
            icon.classList.toggle('fas', ok);
            icon.classList.toggle('fa-circle', !ok);
            icon.classList.toggle('fa-check-circle', ok);
        }
    }

    function validatePasswordRules(value) {
        setRuleState(rules.length, value.length >= 8);
        setRuleState(rules.uppercase, /[A-Z]/.test(value));
        setRuleState(rules.number, /[0-9]/.test(value));
        setRuleState(rules.symbol, /[^a-zA-Z0-9]/.test(value));
    }

    if (passwordInput) {
        validatePasswordRules(passwordInput.value || '');
        passwordInput.addEventListener('input', function () {
            validatePasswordRules(passwordInput.value);
        });
    }
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
