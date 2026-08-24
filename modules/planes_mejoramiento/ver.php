<?php
/**
 * Módulo Planes de Mejoramiento - Ver Detalle + Actualizar Estado
 */

require_once __DIR__ . '/../../includes/headers.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole(['admin', 'instructor', 'coordinador']);

$id_plan = intval($_GET['id'] ?? 0);
if (!$id_plan) {
    redirect(BASE_URL . '/modules/planes_mejoramiento/index.php');
}

$db = getDB();
$stmt = $db->prepare("
    SELECT pm.*, a.nombres, a.apellidos, a.numero_doc, a.tipo_doc as a_tipo_doc, a.email as aprendiz_email,
           f.numero_ficha, p.nombre as programa,
           u.nombre as instructor_nombre, u.email as instructor_email
    FROM planes_mejoramiento pm
    JOIN aprendices a ON pm.id_aprendiz = a.id
    JOIN fichas f ON a.id_ficha = f.id
    JOIN programas p ON f.id_programa = p.id
    JOIN usuarios u ON pm.id_instructor_creador = u.id
    WHERE pm.id = ?
");
$stmt->execute([$id_plan]);
$plan = $stmt->fetch();

if (!$plan) {
    $_SESSION['error_msg'] = 'Plan no encontrado.';
    redirect(BASE_URL . '/modules/planes_mejoramiento/index.php');
}

// Procesar cambio de estado
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion'])) {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $_SESSION['error_msg'] = 'Token de seguridad inválido.';
    } else {
        $accion = $_POST['accion'];

        if ($accion === 'cambiar_estado') {
            $nuevo_estado = $_POST['nuevo_estado'] ?? '';
            $observaciones = trim($_POST['observaciones_seguimiento'] ?? '');

            if (in_array($nuevo_estado, ['superado', 'no_superado'])) {
                try {
                    $stmt = $db->prepare("
                        UPDATE planes_mejoramiento
                        SET estado = ?, observaciones_seguimiento = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$nuevo_estado, $observaciones, $id_plan]);

                    // Si no superado, crear caso en comité
                    if ($nuevo_estado === 'no_superado') {
                        $stmt_check = $db->prepare("SELECT COUNT(*) FROM casos_comite WHERE id_plan_mejoramiento = ?");
                        $stmt_check->execute([$id_plan]);
                        if ($stmt_check->fetchColumn() == 0) {
                            $stmt_comite = $db->prepare("
                                INSERT INTO casos_comite (id_aprendiz, id_plan_mejoramiento, motivo, tipo_caso, id_usuario_registro)
                                VALUES (?, ?, ?, 'revision', ?)
                            ");
                            $motivo = "Plan de mejoramiento {$plan['tipo']} no superado. Fecha límite: {$plan['fecha_limite']}. Observaciones: {$observaciones}";
                            $stmt_comite->execute([$plan['id_aprendiz'], $id_plan, $motivo, $_SESSION['user_id']]);

                            // Notificar al coordinador
                            $stmt_coord = $db->prepare("SELECT email FROM usuarios WHERE rol = 'coordinador' AND activo = 1");
                            $stmt_coord->execute();
                            $coordinadores = $stmt_coord->fetchAll();
                            foreach ($coordinadores as $coord) {
                                notificar_caso_comite($coord['email'], $plan['nombres'] . ' ' . $plan['apellidos'], $plan['numero_doc'], $motivo);
                            }

                            // Notificar vencimiento al admin
                            $stmt_admin = $db->prepare("SELECT email FROM usuarios WHERE rol = 'admin' AND activo = 1");
                            $stmt_admin->execute();
                            $admins = $stmt_admin->fetchAll();
                            foreach ($admins as $admin) {
                                notificar_plan_vencido($admin['email'], $plan['nombres'] . ' ' . $plan['apellidos'], $plan['tipo'], $plan['numero_doc']);
                            }
                        }
                    }

                    registrar_auditoria($_SESSION['user_id'], 'cambiar_estado_plan', 'planes_mejoramiento', $id_plan,
                        "Estado: {$plan['estado']} → {$nuevo_estado}");

                    $_SESSION['success_msg'] = 'Estado del plan actualizado correctamente.';
                    redirect(BASE_URL . '/modules/planes_mejoramiento/ver.php?id=' . $id_plan);

                } catch (Exception $e) {
                    $_SESSION['error_msg'] = 'Error al actualizar: ' . $e->getMessage();
                }
            }
        } elseif ($accion === 'firma_coordinador') {
            try {
                $stmt = $db->prepare("UPDATE planes_mejoramiento SET firma_coordinador = 1, fecha_firma_coordinador = NOW() WHERE id = ?");
                $stmt->execute([$id_plan]);
                $_SESSION['success_msg'] = 'Firma del coordinador registrada.';
                redirect(BASE_URL . '/modules/planes_mejoramiento/ver.php?id=' . $id_plan);
            } catch (Exception $e) {
                $_SESSION['error_msg'] = 'Error al registrar firma.';
            }
        }
    }
}

// Verificar si tiene caso en comité
$stmt_caso = $db->prepare("SELECT * FROM casos_comite WHERE id_plan_mejoramiento = ?");
$stmt_caso->execute([$id_plan]);
$caso_comite = $stmt_caso->fetch();

$titulo_pagina = 'Detalle Plan de Mejoramiento';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0">
        <i class="fas fa-clipboard-list me-2"></i>
        Plan de Mejoramiento #<?= $plan['numero_plan'] ?> - <?= ucfirst($plan['tipo']) ?>
    </h4>
    <div>
        <a href="<?= BASE_URL ?>/modules/planes_mejoramiento/index.php" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-arrow-left me-1"></i>Volver
        </a>
        <a href="<?= BASE_URL ?>/modules/aprendices/ver.php?id=<?= $plan['id_aprendiz'] ?>" class="btn btn-outline-primary btn-sm">
            <i class="fas fa-user me-1"></i>Ver Aprendiz
        </a>
    </div>
</div>

<!-- Estado -->
<div class="mb-4">
    <span class="badge <?= clase_badge_estado($plan['estado']) ?> fs-5"><?= formato_estado_plan($plan['estado']) ?></span>
    <?php if ($plan['estado'] === 'en_curso' && strtotime($plan['fecha_limite']) < time()): ?>
        <span class="badge bg-danger fs-5 ms-2"><i class="fas fa-clock me-1"></i>VENCIDO</span>
    <?php endif; ?>
    <?php if ($caso_comite): ?>
        <span class="badge bg-info fs-5 ms-2"><i class="fas fa-gavel me-1"></i>En Comité (<?= ucfirst($caso_comite['estado']) ?>)</span>
    <?php endif; ?>
</div>

<div class="row">
    <div class="col-lg-8">
        <!-- Detalle del Plan -->
        <div class="card mb-4">
            <div class="card-header">
                <h6 class="mb-0">Detalle del Plan</h6>
            </div>
            <div class="card-body">
                <table class="table table-borderless">
                    <tr>
                        <td class="text-muted" style="width:30%"><strong>Tipo:</strong></td>
                        <td><span class="badge <?= $plan['tipo'] === 'academico' ? 'bg-primary' : 'bg-warning text-dark' ?> fs-6"><?= ucfirst($plan['tipo']) ?></span></td>
                    </tr>
                    <tr>
                        <td class="text-muted"><strong>Etapa:</strong></td>
                        <td><?= ucfirst($plan['etapa']) ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted"><strong>Fecha Inicio:</strong></td>
                        <td><?= formato_fecha($plan['fecha_inicio']) ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted"><strong>Fecha Límite:</strong></td>
                        <td>
                            <?= formato_fecha($plan['fecha_limite']) ?>
                            <?php if ($plan['tipo'] === 'academico'): ?>
                                <small class="text-muted">(Máx. <?= DIAS_MAX_PLAN_ACADEMICO ?> días)</small>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <td class="text-muted"><strong>Creado por:</strong></td>
                        <td><?= sanitize($plan['instructor_nombre']) ?></td>
                    </tr>
                </table>

                <hr>

                <h6 class="text-muted">Resultados/Comportamientos a Mejorar:</h6>
                <div class="bg-light p-3 rounded mb-3"><?= nl2br(sanitize($plan['resultados_aprendizaje'])) ?></div>

                <h6 class="text-muted">Actividades a Desarrollar:</h6>
                <div class="bg-light p-3 rounded mb-3"><?= nl2br(sanitize($plan['actividades'])) ?></div>

                <h6 class="text-muted">Evidencias Requeridas:</h6>
                <div class="bg-light p-3 rounded mb-3"><?= nl2br(sanitize($plan['evidencias_requeridas'])) ?></div>

                <?php if ($plan['observaciones_seguimiento']): ?>
                <h6 class="text-muted">Observaciones de Seguimiento:</h6>
                <div class="alert alert-info"><?= nl2br(sanitize($plan['observaciones_seguimiento'])) ?></div>
                <?php endif; ?>

                <!-- Firmas -->
                <hr>
                <div class="row">
                    <div class="col-md-6">
                        <p class="mb-1"><strong>Firma del Aprendiz:</strong></p>
                        <?php if ($plan['firma_aprendiz']): ?>
                            <span class="badge bg-success"><i class="fas fa-check me-1"></i>Firmado</span>
                            <small class="text-muted d-block"><?= $plan['fecha_firma_aprendiz'] ? formato_fecha_hora($plan['fecha_firma_aprendiz']) : '' ?></small>
                        <?php else: ?>
                            <span class="badge bg-warning text-dark"><i class="fas fa-clock me-1"></i>Pendiente</span>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-6">
                        <p class="mb-1"><strong>Firma del Coordinador:</strong></p>
                        <?php if ($plan['firma_coordinador']): ?>
                            <span class="badge bg-success"><i class="fas fa-check me-1"></i>Firmado</span>
                            <small class="text-muted d-block"><?= $plan['fecha_firma_coordinador'] ? formato_fecha_hora($plan['fecha_firma_coordinador']) : '' ?></small>
                        <?php else: ?>
                            <?php if (isCoordinador() || isAdmin()): ?>
                            <form method="POST" class="d-inline">
                                <?= csrfField() ?>
                                <input type="hidden" name="accion" value="firma_coordinador">
                                <button type="submit" class="btn btn-warning btn-sm">
                                    <i class="fas fa-pen me-1"></i>Firmar como Coordinador
                                </button>
                            </form>
                            <?php else: ?>
                            <span class="badge bg-warning text-dark"><i class="fas fa-clock me-1"></i>Pendiente</span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <!-- Datos del Aprendiz -->
        <div class="card mb-4">
            <div class="card-header">
                <h6 class="mb-0"><i class="fas fa-user me-2"></i>Aprendiz</h6>
            </div>
            <div class="card-body">
                <p class="mb-1"><strong><?= sanitize($plan['apellidos'] . ' ' . $plan['nombres']) ?></strong></p>
                <p class="small text-muted mb-1"><?= formato_documento($plan['a_tipo_doc'], $plan['numero_doc']) ?></p>
                <p class="small text-muted mb-1">Ficha: <?= $plan['numero_ficha'] ?></p>
                <p class="small text-muted mb-0"><?= $plan['programa'] ?></p>
            </div>
        </div>

        <!-- Actualizar Estado (solo instructor creador o admin) -->
        <?php if ((isAdmin() || $plan['id_instructor_creador'] == $_SESSION['user_id']) && $plan['estado'] === 'en_curso'): ?>
        <div class="card mb-4">
            <div class="card-header">
                <h6 class="mb-0"><i class="fas fa-edit me-2"></i>Actualizar Estado</h6>
            </div>
            <div class="card-body">
                <form method="POST">
                    <?= csrfField() ?>
                    <input type="hidden" name="accion" value="cambiar_estado">
                    <div class="mb-3">
                        <label class="form-label">Nuevo Estado</label>
                        <select class="form-select" name="nuevo_estado" required>
                            <option value="">Seleccione...</option>
                            <option value="superado"><i class="fas fa-check"></i> Superado</option>
                            <option value="no_superado">No Superado</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Observaciones</label>
                        <textarea class="form-control" name="observaciones_seguimiento" rows="3" placeholder="Observaciones sobre el seguimiento del plan..."></textarea>
                    </div>
                    <button type="submit" class="btn btn-sena w-100" onclick="return confirm('¿Está seguro de cambiar el estado del plan?')">
                        <i class="fas fa-save me-1"></i>Actualizar Estado
                    </button>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <!-- Info reglamentaria -->
        <div class="card">
            <div class="card-header">
                <h6 class="mb-0"><i class="fas fa-book me-2"></i>Reglamento</h6>
            </div>
            <div class="card-body">
                <p class="small text-muted mb-0">
                    Art. 46º Reglamento del Aprendiz<br>
                    Si el aprendiz no supera el plan, el caso debe ser remitido al Comité de Evaluación y Seguimiento (Art. 48º-51º).
                </p>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
