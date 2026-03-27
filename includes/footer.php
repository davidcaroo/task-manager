<?php
// Cierre del layout principal y scripts base de SB Admin 2.
declare(strict_types=1);

$extraJs = $extraJs ?? [];
$basePath = $basePath ?? '';
?>
            </div>
        </div>

        <footer class="sticky-footer bg-white mt-4">
            <div class="container my-auto">
                <div class="copyright text-center my-auto">
                    <span>
                        <?= date('Y') ?> - Sistema de Gestion de Tareas -
                        <a href="https://innovacode.click" target="_blank" rel="noopener noreferrer">David Caro</a>
                    </span>
                </div>
            </div>
        </footer>
    </div>
</div>

<a class="scroll-to-top rounded" href="#page-top">
    <i class="fas fa-angle-up"></i>
</a>

<script src="<?= e($basePath) ?>assets/vendor/jquery/jquery.min.js"></script>
<script src="<?= e($basePath) ?>assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="<?= e($basePath) ?>assets/vendor/jquery-easing/jquery.easing.min.js"></script>
<script src="<?= e($basePath) ?>assets/js/sb-admin-2.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
window.showAppAlert = function (message, type, title) {
    if (!window.Swal) {
        window.alert(message);
        return;
    }

    const iconMap = {
        success: 'success',
        danger: 'error',
        error: 'error',
        warning: 'warning',
        info: 'info'
    };

    Swal.fire({
        title: title || 'Notificacion',
        text: message || '',
        icon: iconMap[type] || 'info',
        confirmButtonColor: '#4e73df'
    });
};

window.showAppToast = function (message, type) {
    if (!window.Swal) {
        return;
    }

    const iconMap = {
        success: 'success',
        danger: 'error',
        error: 'error',
        warning: 'warning',
        info: 'info'
    };

    Swal.fire({
        toast: true,
        position: 'top-end',
        showConfirmButton: false,
        timer: 2400,
        timerProgressBar: true,
        icon: iconMap[type] || 'info',
        title: message || ''
    });
};

document.addEventListener('DOMContentLoaded', function () {
    if (window.appFlash && window.appFlash.message) {
        window.showAppAlert(window.appFlash.message, window.appFlash.type || 'info', 'Sistema');
    }

    document.addEventListener('submit', function (event) {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        if (!form.classList.contains('js-confirm')) {
            return;
        }

        if (form.dataset.swalConfirmed === '1') {
            form.dataset.swalConfirmed = '0';
            return;
        }

        event.preventDefault();

        const title = form.getAttribute('data-confirm-title') || 'Confirmar accion';
        const text = form.getAttribute('data-confirm-text') || '¿Deseas continuar?';
        const confirmText = form.getAttribute('data-confirm-button') || 'Si, continuar';
        const cancelText = form.getAttribute('data-cancel-button') || 'Cancelar';

        if (!window.Swal) {
            if (window.confirm(text)) {
                form.dataset.swalConfirmed = '1';
                form.submit();
            }
            return;
        }

        Swal.fire({
            title: title,
            text: text,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: confirmText,
            cancelButtonText: cancelText,
            confirmButtonColor: '#e74a3b',
            cancelButtonColor: '#858796'
        }).then(function (result) {
            if (result.isConfirmed) {
                form.dataset.swalConfirmed = '1';
                form.submit();
            }
        });
    });
});
</script>

<?php foreach ($extraJs as $js): ?>
    <script src="<?= e($js) ?>"></script>
<?php endforeach; ?>
</body>
</html>
