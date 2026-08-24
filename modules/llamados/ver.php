<?php
/**
 * Módulo Llamados - Ver Detalle
 */

require_once __DIR__ . '/../../includes/headers.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole(['admin', 'instructor', 'coordinador']);

$id_llamado = intval($_GET['id'] ?? 0);
if (!$id_llamado) {
    redirect(BASE_URL . '/modules/llamados/index.php');
}

$db = getDB();
$stmt = $db->prepare("
    SELECT l.*, a.nombres, a.apellidos, a.numero_doc, a.tipo_doc as a_tipo_doc,
           f.numero_ficha, p.nombre as programa,
           u.nombre as instructor_nombre, u.email as instructor_email
    FROM llamados_atencion l
    JOIN aprendices a ON l.id_aprendiz = a.id
    JOIN fichas f ON a.id_ficha = f.id
    JOIN programas p ON f.id_programa = p.id
    JOIN usuarios u ON l.id_instructor = u.id
    WHERE l.id = ?
");
$stmt->execute([$id_llamado]);
$llamado = $stmt->fetch();

if (!$llamado) {
    $_SESSION['error_msg'] = 'Llamado no encontrado.';
    redirect(BASE_URL . '/modules/llamados/index.php');
}

// Verificar acceso
if (isInstructor() && !instructorTieneAccesoFicha($llamado['id_ficha'] ?? 0)) {
    $_SESSION['error_msg'] = 'No tiene acceso a este llamado.';
    redirect(BASE_URL . '/modules/llamados/index.php');
}

$titulo_pagina = 'Detalle del Llamado';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0">
        <i class="fas fa-exclamation-triangle me-2"></i>
        Llamado de Atención #<?= $llamado['numero_llamado'] ?> -
        <?= ucfirst($llamado['tipo']) ?>
    </h4>
    <div>
        <a href="<?= BASE_URL ?>/modules/llamados/index.php" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-arrow-left me-1"></i>Volver
        </a>
        <a href="<?= BASE_URL ?>/modules/aprendices/ver.php?id=<?= $llamado['id_aprendiz'] ?>" class="btn btn-outline-primary btn-sm">
            <i class="fas fa-user me-1"></i>Ver Aprendiz
        </a>
    </div>
</div>

<div class="row">
    <!-- Información del Llamado -->
    <div class="col-lg-8 mb-4">
        <div class="card">
            <div class="card-header">
                <h6 class="mb-0">Información del Llamado</h6>
            </div>
            <div class="card-body">
                <table class="table table-borderless">
                    <tr>
                        <td class="text-muted" style="width:30%"><strong>Tipo:</strong></td>
                        <td>
                            <span class="badge <?= $llamado['tipo'] === 'academico' ? 'bg-primary' : 'bg-warning text-dark' ?> fs-6">
                                <?= ucfirst($llamado['tipo']) ?>
                            </span>
                        </td>
                    </tr>
                    <tr>
                        <td class="text-muted"><strong>Etapa:</strong></td>
                        <td><?= ucfirst($llamado['etapa']) ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted"><strong>Nº Llamado:</strong></td>
                        <td><strong class="fs-5">#<?= $llamado['numero_llamado'] ?></strong></td>
                    </tr>
                    <tr>
                        <td class="text-muted"><strong>Fecha de los Hechos:</strong></td>
                        <td><?= formato_fecha($llamado['fecha_hechos']) ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted"><strong>Fecha de Registro:</strong></td>
                        <td><?= formato_fecha_hora($llamado['fecha_registro']) ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted"><strong>Instructor que Reporta:</strong></td>
                        <td>
                            <?= sanitize($llamado['instructor_nombre']) ?>
                            <br><small class="text-muted"><?= $llamado['instructor_email'] ?></small>
                        </td>
                    </tr>
                </table>

                <hr>

                <h6 class="text-muted mb-2">Descripción de los Hechos:</h6>
                <div class="bg-light p-3 rounded mb-3">
                    <?= nl2br(sanitize($llamado['descripcion_hechos'])) ?>
                </div>

                <?php if ($llamado['orientaciones']): ?>
                <h6 class="text-muted mb-2">Orientaciones Académicas:</h6>
                <div class="alert alert-info">
                    <?= nl2br(sanitize($llamado['orientaciones'])) ?>
                </div>
                <?php endif; ?>

                <?php if ($llamado['recomendaciones']): ?>
                <h6 class="text-muted mb-2">Recomendaciones de Mejoramiento:</h6>
                <div class="alert alert-warning">
                    <?= nl2br(sanitize($llamado['recomendaciones'])) ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Información del Aprendiz -->
    <div class="col-lg-4 mb-4">
        <div class="card">
            <div class="card-header">
                <h6 class="mb-0"><i class="fas fa-user me-2"></i>Aprendiz</h6>
            </div>
            <div class="card-body">
                <table class="table table-sm table-borderless mb-0">
                    <tr>
                        <td class="text-muted">Nombre:</td>
                        <td><strong><?= sanitize($llamado['apellidos'] . ' ' . $llamado['nombres']) ?></strong></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Documento:</td>
                        <td><?= formato_documento($llamado['a_tipo_doc'], $llamado['numero_doc']) ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Ficha:</td>
                        <td><span class="badge bg-info"><?= $llamado['numero_ficha'] ?></span></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Programa:</td>
                        <td><small><?= $llamado['programa'] ?></small></td>
                    </tr>
                </table>
            </div>
        </div>

        <!-- Evidencia -->
        <?php if ($llamado['evidencia_archivo']): ?>
        <div class="card mt-3">
            <div class="card-header">
                <h6 class="mb-0"><i class="fas fa-paperclip me-2"></i>Evidencia</h6>
            </div>
            <div class="card-body text-center">
                <p class="small text-muted mb-2"><?= $llamado['evidencia_nombre_original'] ?></p>
                <a href="<?= BASE_URL ?>/uploads/evidencias/<?= $llamado['evidencia_archivo'] ?>" target="_blank" class="btn btn-sena btn-sm">
                    <i class="fas fa-download me-1"></i>Descargar Evidencia
                </a>
            </div>
        </div>
        <?php endif; ?>

        <!-- Acciones -->
        <div class="card mt-3">
            <div class="card-header">
                <h6 class="mb-0"><i class="fas fa-cogs me-2"></i>Acciones</h6>
            </div>
            <div class="card-body">
                <?php
                // Verificar si puede crear plan
                $puede_plan = puede_crear_plan($llamado['id_aprendiz'], $llamado['tipo'], $llamado['etapa']);
                ?>
                <?php if ($puede_plan['permitido']): ?>
                <a href="<?= BASE_URL ?>/modules/planes_mejoramiento/registrar.php?id_aprendiz=<?= $llamado['id_aprendiz'] ?>&tipo=<?= $llamado['tipo'] ?>&etapa=<?= $llamado['etapa'] ?>"
                   class="btn btn-warning w-100 mb-2">
                    <i class="fas fa-clipboard-list me-1"></i>Crear Plan de Mejoramiento
                </a>
                <?php else: ?>
                <div class="alert alert-info py-2 small mb-2">
                    <?= $puede_plan['mensaje'] ?>
                </div>
                <?php endif; ?>

                <a href="<?= BASE_URL ?>/modules/llamados/registrar.php?aprendiz=<?= $llamado['id_aprendiz'] ?>"
                   class="btn btn-outline-sena w-100">
                    <i class="fas fa-plus me-1"></i>Nuevo Llamado para este Aprendiz
                </a>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
