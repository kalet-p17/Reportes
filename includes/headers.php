<?php
/**
 * Header/Plantilla HTML del sistema
 * Registro de Llamados de Atención - SENA
 */

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/functions.php';

$usuario = getUsuarioActual();
$pagina_actual = basename($_SERVER['PHP_SELF']);
$directorio_modulo = basename(dirname($_SERVER['PHP_SELF']));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Llamados de Atención SENA - <?= $titulo_pagina ?? 'Sistema' ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.datatables.net/1.13.7/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">
    <link href="<?= BASE_URL ?>/assets/css/style.css" rel="stylesheet">
</head>
<body>
<?php if (isLoggedIn()): ?>
<div class="d-flex" id="wrapper">
    <!-- Sidebar -->
    <div class="bg-sena text-white" id="sidebar">
        <div class="sidebar-header py-3 px-3">
            <h5 class="mb-0"><i class="fas fa-graduation-cap me-2"></i>SENA</h5>
            <small class="text-white-50">Llamados de Atención</small>
        </div>
        <hr class="text-white-50 my-0">
        <nav class="nav flex-column py-2">
            <a class="nav-link text-white <?= $directorio_modulo === 'dashboard' ? 'active' : '' ?>" href="<?= BASE_URL ?>/modules/dashboard/index.php">
                <i class="fas fa-tachometer-alt me-2"></i>Dashboard
            </a>
            <?php if (isAdmin() || isInstructor()): ?>
            <a class="nav-link text-white <?= $directorio_modulo === 'aprendices' ? 'active' : '' ?>" href="<?= BASE_URL ?>/modules/aprendices/index.php">
                <i class="fas fa-user-graduate me-2"></i>Aprendices
            </a>
            <a class="nav-link text-white <?= $directorio_modulo === 'llamados' ? 'active' : '' ?>" href="<?= BASE_URL ?>/modules/llamados/index.php">
                <i class="fas fa-exclamation-triangle me-2"></i>Llamados de Atención
            </a>
            <a class="nav-link text-white <?= $directorio_modulo === 'planes_mejoramiento' ? 'active' : '' ?>" href="<?= BASE_URL ?>/modules/planes_mejoramiento/index.php">
                <i class="fas fa-clipboard-list me-2"></i>Planes de Mejoramiento
            </a>
            <?php endif; ?>
            <?php if (isAdmin() || isCoordinador()): ?>
            <a class="nav-link text-white <?= $directorio_modulo === 'reportes' ? 'active' : '' ?>" href="<?= BASE_URL ?>/modules/reportes/historial.php">
                <i class="fas fa-chart-bar me-2"></i>Reportes
            </a>
            <?php endif; ?>
            <?php if (isAdmin()): ?>
            <hr class="text-white-50 my-2">
            <small class="text-white-50 px-3 mt-2 mb-1">Administración</small>
            <a class="nav-link text-white <?= ($directorio_modulo === 'aprendices' && $pagina_actual === 'importar.php') ? 'active' : '' ?>" href="<?= BASE_URL ?>/modules/aprendices/importar.php">
                <i class="fas fa-file-upload me-2"></i>Importar Aprendices
            </a>
            <?php endif; ?>
        </nav>
    </div>

    <!-- Page Content Wrapper -->
    <div id="page-content-wrapper" class="w-100">
        <!-- Navbar superior -->
        <nav class="navbar navbar-expand-lg navbar-light bg-white border-bottom px-3">
            <button class="btn btn-sm btn-outline-secondary me-3" id="toggle-sidebar">
                <i class="fas fa-bars"></i>
            </button>
            <div class="ms-auto d-flex align-items-center">
                <span class="me-3 text-muted">
                    <i class="fas fa-user-circle me-1"></i>
                    <?= sanitize($usuario['nombre']) ?>
                    <span class="badge bg-sena ms-1"><?= ucfirst($usuario['rol']) ?></span>
                </span>
                <a href="<?= BASE_URL ?>/modules/auth/logout.php" class="btn btn-outline-danger btn-sm">
                    <i class="fas fa-sign-out-alt me-1"></i>Salir
                </a>
            </div>
        </nav>

        <div class="container-fluid py-4 px-4">
            <?php if (isset($_SESSION['success_msg'])): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle me-2"></i><?= $_SESSION['success_msg'] ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php unset($_SESSION['success_msg']); ?>
            <?php endif; ?>

            <?php if (isset($_SESSION['error_msg'])): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-circle me-2"></i><?= $_SESSION['error_msg'] ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php unset($_SESSION['error_msg']); ?>
            <?php endif; ?>

            <?php if (isset($_SESSION['warning_msg'])): ?>
                <div class="alert alert-warning alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle me-2"></i><?= $_SESSION['warning_msg'] ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php unset($_SESSION['warning_msg']); ?>
            <?php endif; ?>
<?php endif; ?>
