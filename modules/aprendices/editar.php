<?php
/**
 * Módulo Aprendices - Editar
 */

require_once __DIR__ . '/../../includes/headers.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole(['admin']);

$id_aprendiz = intval($_GET['id'] ?? 0);
if (!$id_aprendiz) {
    redirect(BASE_URL . '/modules/aprendices/index.php');
}

$db = getDB();
$aprendiz = get_aprendiz_completo($id_aprendiz);

if (!$aprendiz) {
    $_SESSION['error_msg'] = 'Aprendiz no encontrado.';
    redirect(BASE_URL . '/modules/aprendices/index.php');
}

$all_fichas = $db->query("SELECT id, numero_ficha FROM fichas WHERE activo = 1 ORDER BY numero_ficha")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $_SESSION['error_msg'] = 'Token de seguridad inválido.';
    } else {
        $nombres = trim($_POST['nombres'] ?? '');
        $apellidos = trim($_POST['apellidos'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $celular = trim($_POST['celular'] ?? '');
        $id_ficha = intval($_POST['id_ficha'] ?? 0);
        $estado = intval($_POST['estadoactivo'] ?? 1);

        if (empty($nombres) || empty($apellidos)) {
            $_SESSION['error_msg'] = 'Nombres y apellidos son obligatorios.';
        } else {
            try {
                $stmt = $db->prepare("
                    UPDATE aprendices SET
                        nombres = ?, apellidos = ?, email = ?, celular = ?,
                        id_ficha = ?, estadoactivo = ?
                    WHERE id = ?
                ");
                $stmt->execute([$nombres, $apellidos, $email, $celular, $id_ficha, $estado, $id_aprendiz]);

                registrar_auditoria($_SESSION['user_id'], 'editar_aprendiz', 'aprendices', $id_aprendiz,
                    "Aprendiz: {$nombres} {$apellidos}");

                $_SESSION['success_msg'] = 'Aprendiz actualizado correctamente.';
                redirect(BASE_URL . '/modules/aprendices/ver.php?id=' . $id_aprendiz);
            } catch (Exception $e) {
                $_SESSION['error_msg'] = 'Error al actualizar: ' . $e->getMessage();
            }
        }
    }
}

$titulo_pagina = 'Editar Aprendiz';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0"><i class="fas fa-user-edit me-2"></i>Editar Aprendiz</h4>
    <a href="<?= BASE_URL ?>/modules/aprendices/ver.php?id=<?= $id_aprendiz ?>" class="btn btn-outline-secondary btn-sm">
        <i class="fas fa-arrow-left me-1"></i>Volver
    </a>
</div>

<div class="card">
    <div class="card-body">
        <form method="POST">
            <?= csrfField() ?>
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label">Tipo de Documento</label>
                    <select class="form-select" disabled>
                        <option value="cc" <?= $aprendiz['tipo_doc'] === 'cc' ? 'selected' : '' ?>>Cédula de Ciudadanía</option>
                        <option value="ti" <?= $aprendiz['tipo_doc'] === 'ti' ? 'selected' : '' ?>>Tarjeta de Identidad</option>
                        <option value="ce" <?= $aprendiz['tipo_doc'] === 'ce' ? 'selected' : '' ?>>Cédula de Extranjería</option>
                    </select>
                    <small class="text-muted">El tipo de documento no se puede modificar.</small>
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label">Número de Documento</label>
                    <input type="text" class="form-control" value="<?= $aprendiz['numero_doc'] ?>" disabled>
                    <small class="text-muted">El número de documento no se puede modificar.</small>
                </div>
            </div>
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label">Nombres *</label>
                    <input type="text" class="form-control" name="nombres" value="<?= sanitize($aprendiz['nombres']) ?>" required>
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label">Apellidos *</label>
                    <input type="text" class="form-control" name="apellidos" value="<?= sanitize($aprendiz['apellidos']) ?>" required>
                </div>
            </div>
            <div class="row">
                <div class="col-md-4 mb-3">
                    <label class="form-label">Email</label>
                    <input type="email" class="form-control" name="email" value="<?= sanitize($aprendiz['email'] ?? '') ?>">
                </div>
                <div class="col-md-4 mb-3">
                    <label class="form-label">Celular</label>
                    <input type="text" class="form-control" name="celular" value="<?= sanitize($aprendiz['celular'] ?? '') ?>">
                </div>
                <div class="col-md-4 mb-3">
                    <label class="form-label">Ficha</label>
                    <select class="form-select" name="id_ficha" required>
                        <?php foreach ($all_fichas as $f): ?>
                            <option value="<?= $f['id'] ?>" <?= $aprendiz['id_ficha'] == $f['id'] ? 'selected' : '' ?>><?= $f['numero_ficha'] ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="mb-3">
                <label class="form-label">Estado</label>
                <select class="form-select" name="estadoactivo">
                    <option value="1" <?= $aprendiz['estadoactivo'] ? 'selected' : '' ?>>Activo</option>
                    <option value="0" <?= !$aprendiz['estadoactivo'] ? 'selected' : '' ?>>Inactivo</option>
                </select>
            </div>
            <button type="submit" class="btn btn-sena">
                <i class="fas fa-save me-1"></i>Guardar Cambios
            </button>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
