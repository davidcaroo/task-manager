<?php
// Layout principal del sistema basado en SB Admin 2.
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

$pageTitle = $pageTitle ?? 'Sistema de Tareas';
$extraCss = $extraCss ?? [];
$basePath = $basePath ?? '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title><?= e($pageTitle) ?></title>
    <link rel="icon" type="image/x-icon" href="<?= e($basePath) ?>Favicon.ico">
    <link rel="shortcut icon" type="image/x-icon" href="<?= e($basePath) ?>Favicon.ico">

    <link href="<?= e($basePath) ?>assets/vendor/fontawesome-free/css/all.min.css" rel="stylesheet" type="text/css">
    <link href="https://fonts.googleapis.com/css?family=Nunito:200,300,400,600,700,800,900" rel="stylesheet">
    <link href="<?= e($basePath) ?>assets/css/sb-admin-2.min.css" rel="stylesheet">

    <?php foreach ($extraCss as $css): ?>
        <link rel="stylesheet" href="<?= e($css) ?>">
    <?php endforeach; ?>
</head>
<body id="page-top">
<div id="wrapper">
    <ul class="navbar-nav bg-gradient-primary sidebar sidebar-dark accordion" id="accordionSidebar">
        <a class="sidebar-brand d-flex align-items-center justify-content-center" href="<?= e($basePath) ?>index.php">
            <div class="sidebar-brand-icon rotate-n-15">
                <i class="fas fa-tasks"></i>
            </div>
            <div class="sidebar-brand-text mx-3">Task Manager</div>
        </a>

        <hr class="sidebar-divider my-0">

        <li class="nav-item">
            <a class="nav-link" href="<?= e($basePath) ?>index.php">
                <i class="fas fa-fw fa-chart-pie"></i>
                <span>Dashboard</span>
            </a>
        </li>

        <li class="nav-item">
            <a class="nav-link" href="<?= e($basePath) ?>tareas.php">
                <i class="fas fa-fw fa-list"></i>
                <span>Tareas</span>
            </a>
        </li>

        <li class="nav-item">
            <a class="nav-link" href="<?= e($basePath) ?>kanban.php">
                <i class="fas fa-fw fa-columns"></i>
                <span>Kanban</span>
            </a>
        </li>

        <li class="nav-item">
            <a class="nav-link" href="<?= e($basePath) ?>checklist.php">
                <i class="fas fa-fw fa-check-square"></i>
                <span>Checklist</span>
            </a>
        </li>

        <li class="nav-item">
            <a class="nav-link" href="<?= e($basePath) ?>reportes/index.php">
                <i class="fas fa-fw fa-chart-bar"></i>
                <span>Reportes</span>
            </a>
        </li>

        <li class="nav-item">
            <a class="nav-link" href="<?= e($basePath) ?>ajustes.php">
                <i class="fas fa-fw fa-cog"></i>
                <span>Ajustes</span>
            </a>
        </li>

        <?php if (isset($_SESSION['rol']) && $_SESSION['rol'] === 'admin'): ?>
            <li class="nav-item">
                <a class="nav-link" href="<?= e($basePath) ?>usuarios.php">
                    <i class="fas fa-fw fa-users"></i>
                    <span>Usuarios</span>
                </a>
            </li>
        <?php endif; ?>

        <hr class="sidebar-divider d-none d-md-block">
    </ul>

    <div id="content-wrapper" class="d-flex flex-column">
        <div id="content">
            <nav class="navbar navbar-expand navbar-light bg-white topbar mb-4 static-top shadow">
                <ul class="navbar-nav ml-auto">
                    <li class="nav-item d-flex align-items-center mr-3 text-gray-600 small">
                        <?= e($_SESSION['nombre'] ?? '') ?>
                        <span class="mx-2">|</span>
                        <?= e(filial_label($_SESSION['filial'] ?? 'comercial')) ?>
                    </li>
                    <li class="nav-item">
                        <a class="btn btn-sm btn-outline-danger" href="<?= e($basePath) ?>logout.php">
                            <i class="fas fa-sign-out-alt"></i> Salir
                        </a>
                    </li>
                </ul>
            </nav>

            <div class="container-fluid">
                <?php $flash = get_flash(); ?>
                <?php if ($flash): ?>
                    <script>
                        window.appFlash = {
                            type: <?= json_encode((string) ($flash['type'] ?? 'info'), JSON_UNESCAPED_UNICODE) ?>,
                            message: <?= json_encode((string) ($flash['message'] ?? ''), JSON_UNESCAPED_UNICODE) ?>
                        };
                    </script>
                <?php endif; ?>
