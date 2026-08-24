<?php
/**
 * Módulo Aprendices - Eliminar (Soft Delete)
 */

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole(['admin']);

$id_aprendiz = intval($_GET['id'] ?? 0);
if (!$id_aprendiz) {
    redirect(BASE_URL . '/modules/aprendices/index.php');
}

$db = getDB();

// Verificar que el aprendiz existe
$stmt = $db->prepare("SELECT id, nombres, apellidos FROM aprendices WHERE id = ?");
$stmt->execute([$id_aprendiz]);
$aprendiz = $stmt->fetch();

if (!$aprendiz) {
    $_SESSION['error_msg'] = 'Aprendiz no encontrado.';
    redirect(BASE_URL . '/modules/aprendices/index.php');
}

// Soft delete
try {
    $stmt = $db->prepare("UPDATE aprendices SET estadoactivo = 0 WHERE id = ?");
    $stmt->execute([$id_aprendiz]);

    registrar_auditoria($_SESSION['user_id'], 'eliminar_aprendiz', 'aprendices', $id_aprendiz,
        "Aprendiz desactivado: {$aprendiz['nombres']} {$aprendiz['apellidos']}");

    $_SESSION['success_msg'] = 'Aprendiz desactivado correctamente.';
} catch (Exception $e) {
    $_SESSION['error_msg'] = 'Error al eliminar: ' . $e->getMessage();
}

redirect(BASE_URL . '/modules/aprendices/index.php');
