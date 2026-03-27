<?php
// CRUD de usuarios para administradores.
declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_admin();

$errores = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'crear') {
        $nombre = trim((string) ($_POST['nombre'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $rol = (string) ($_POST['rol'] ?? 'empleado');
        $filial = (string) ($_POST['filial'] ?? 'comercial');

        if ($nombre === '' || $email === '') {
            $errores[] = 'Nombre y email son obligatorios.';
        }
        if (!in_array($rol, ['admin', 'empleado'], true)) {
            $errores[] = 'Rol invalido.';
        }
        if (!in_array($filial, filial_options(), true)) {
            $errores[] = 'Filial invalida.';
        }

        if (!$errores) {
            $passwordTemporal = 'Temp' . random_int(1000, 9999) . '*';
            $passwordHash = password_hash($passwordTemporal, PASSWORD_DEFAULT);

            $stmt = $pdo->prepare('INSERT INTO usuarios (nombre, email, password_hash, rol, filial, activo) VALUES (:nombre, :email, :password_hash, :rol, :filial, 1)');
            $stmt->execute([
                ':nombre' => $nombre,
                ':email' => $email,
                ':password_hash' => $passwordHash,
                ':rol' => $rol,
                ':filial' => $filial,
            ]);

            set_flash('success', 'Usuario creado. Password temporal: ' . $passwordTemporal);
            header('Location: usuarios.php');
            exit;
        }
    }

    if ($action === 'editar') {
        $id = (int) ($_POST['id'] ?? 0);
        $nombre = trim((string) ($_POST['nombre'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $rol = (string) ($_POST['rol'] ?? 'empleado');
        $filial = (string) ($_POST['filial'] ?? 'comercial');

        if ($id > 0 && $nombre !== '' && $email !== '') {
            $stmt = $pdo->prepare('UPDATE usuarios SET nombre = :nombre, email = :email, rol = :rol, filial = :filial WHERE id = :id');
            $stmt->execute([
                ':nombre' => $nombre,
                ':email' => $email,
                ':rol' => $rol,
                ':filial' => $filial,
                ':id' => $id,
            ]);

            set_flash('success', 'Usuario actualizado correctamente.');
        }

        header('Location: usuarios.php');
        exit;
    }

    if ($action === 'toggle_activo') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $pdo->prepare('UPDATE usuarios SET activo = IF(activo = 1, 0, 1) WHERE id = :id');
            $stmt->execute([':id' => $id]);
            set_flash('success', 'Estado del usuario actualizado.');
        }
        header('Location: usuarios.php');
        exit;
    }

    if ($action === 'reset_password') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $passwordTemporal = 'Temp' . random_int(1000, 9999) . '*';
            $passwordHash = password_hash($passwordTemporal, PASSWORD_DEFAULT);

            $stmt = $pdo->prepare('UPDATE usuarios SET password_hash = :password_hash WHERE id = :id');
            $stmt->execute([
                ':password_hash' => $passwordHash,
                ':id' => $id,
            ]);

            set_flash('warning', 'Password reseteada correctamente. Nueva password temporal: ' . $passwordTemporal);
        }
        header('Location: usuarios.php');
        exit;
    }
}

$stmt = $pdo->prepare('SELECT id, nombre, email, rol, filial, activo, created_at FROM usuarios ORDER BY id DESC');
$stmt->execute();
$usuarios = $stmt->fetchAll();

$pageTitle = 'Gestion de usuarios';
$extraCss = ['https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap4.min.css'];
$extraJs = [
    'https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js',
    'https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap4.min.js',
];
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-sm-flex align-items-center justify-content-between mb-4">
    <h1 class="h3 mb-0 text-gray-800">Gestion de usuarios</h1>
</div>

<?php if ($errores): ?>
    <div class="alert alert-danger">
        <?php foreach ($errores as $err): ?>
            <div><?= e($err) ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="card shadow mb-4">
    <div class="card-header py-3"><h6 class="m-0 font-weight-bold text-primary">Crear usuario</h6></div>
    <div class="card-body">
        <form method="post" class="form-row">
            <input type="hidden" name="action" value="crear">
            <div class="form-group col-md-3">
                <label>Nombre</label>
                <input type="text" name="nombre" class="form-control" required>
            </div>
            <div class="form-group col-md-3">
                <label>Email</label>
                <input type="email" name="email" class="form-control" required>
            </div>
            <div class="form-group col-md-2">
                <label>Rol</label>
                <select name="rol" class="form-control">
                    <option value="empleado">Empleado</option>
                    <option value="admin">Admin</option>
                </select>
            </div>
            <div class="form-group col-md-2">
                <label>Filial</label>
                <select name="filial" class="form-control">
                    <?php foreach (filial_options() as $f): ?>
                        <option value="<?= e($f) ?>"><?= e(filial_label($f)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group col-md-2 mt-4">
                <button type="submit" class="btn btn-primary btn-sm mt-2">Crear</button>
            </div>
        </form>
    </div>
</div>

<div class="card shadow mb-4">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-bordered" id="tablaUsuarios" width="100%">
                <thead>
                <tr>
                    <th>ID</th>
                    <th>Nombre</th>
                    <th>Email</th>
                    <th>Rol</th>
                    <th>Filial</th>
                    <th>Activo</th>
                    <th>Creado</th>
                    <th>Acciones</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($usuarios as $u): ?>
                    <tr>
                        <td><?= (int) $u['id'] ?></td>
                        <td><?= e($u['nombre']) ?></td>
                        <td><?= e($u['email']) ?></td>
                        <td><?= e($u['rol']) ?></td>
                        <td><?= e(filial_label($u['filial'])) ?></td>
                        <td>
                            <span class="badge badge-<?= (int) $u['activo'] === 1 ? 'success' : 'secondary' ?>">
                                <?= (int) $u['activo'] === 1 ? 'Si' : 'No' ?>
                            </span>
                        </td>
                        <td><?= e($u['created_at']) ?></td>
                        <td>
                            <div class="d-flex flex-wrap align-items-start">
                                <button
                                    type="button"
                                    class="btn btn-warning btn-sm btnEditar mr-1 mb-1"
                                    data-toggle="modal"
                                    data-target="#modalEditar"
                                    data-id="<?= (int) $u['id'] ?>"
                                    data-nombre="<?= e($u['nombre']) ?>"
                                    data-email="<?= e($u['email']) ?>"
                                    data-rol="<?= e($u['rol']) ?>"
                                    data-filial="<?= e($u['filial']) ?>"
                                >Editar</button>

                                <form method="post" class="mr-1 mb-1">
                                    <input type="hidden" name="action" value="toggle_activo">
                                    <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                    <button class="btn btn-secondary btn-sm" type="submit"><?= (int) $u['activo'] === 1 ? 'Desactivar' : 'Activar' ?></button>
                                </form>

                                <form
                                    method="post"
                                    class="mb-1 js-confirm"
                                    data-confirm-title="Resetear password"
                                    data-confirm-text="Se generara una nueva password temporal para este usuario."
                                    data-confirm-button="Si, resetear"
                                    data-cancel-button="Cancelar"
                                >
                                    <input type="hidden" name="action" value="reset_password">
                                    <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                    <button class="btn btn-danger btn-sm" type="submit">Reset password</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="modalEditar" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <form method="post" class="modal-content">
            <input type="hidden" name="action" value="editar">
            <input type="hidden" name="id" id="edit_id">

            <div class="modal-header">
                <h5 class="modal-title">Editar usuario</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <div class="modal-body">
                <div class="form-group">
                    <label>Nombre</label>
                    <input type="text" class="form-control" name="nombre" id="edit_nombre" required>
                </div>
                <div class="form-group">
                    <label>Email</label>
                    <input type="email" class="form-control" name="email" id="edit_email" required>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label>Rol</label>
                        <select class="form-control" name="rol" id="edit_rol" required>
                            <option value="admin">Admin</option>
                            <option value="empleado">Empleado</option>
                        </select>
                    </div>
                    <div class="form-group col-md-6">
                        <label>Filial</label>
                        <select class="form-control" name="filial" id="edit_filial" required>
                            <option value="comercial">Comercial</option>
                            <option value="logistica">Logistica</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary">Guardar cambios</button>
            </div>
        </form>
    </div>
</div>

<script>
window.addEventListener('load', function () {
    if (window.jQuery && $.fn.DataTable) {
        $('#tablaUsuarios').DataTable({
            language: {
                url: 'https://cdn.datatables.net/plug-ins/1.13.8/i18n/es-ES.json'
            }
        });
    }

    document.addEventListener('click', function (event) {
        const btn = event.target.closest('.btnEditar');
        if (!btn) {
            return;
        }

        const id = btn.getAttribute('data-id') || '';
        const nombre = btn.getAttribute('data-nombre') || '';
        const email = btn.getAttribute('data-email') || '';
        const rol = btn.getAttribute('data-rol') || 'empleado';
        const filial = btn.getAttribute('data-filial') || 'comercial';

        document.getElementById('edit_id').value = id;
        document.getElementById('edit_nombre').value = nombre;
        document.getElementById('edit_email').value = email;
        document.getElementById('edit_rol').value = rol;
        document.getElementById('edit_filial').value = filial;
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
