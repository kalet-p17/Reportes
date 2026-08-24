<?php
/**
 * Módulo Aprendices - Ficha Individual + Timeline
 */

require_once __DIR__ . '/../../includes/headers.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole(['admin', 'instructor', 'coordinador']);

$id_aprendiz = intval($_GET['id'] ?? 0);
if (!$id_aprendiz) {
    $_SESSION['error_msg'] = 'Aprendiz no especificado.';
    redirect(BASE_URL . '/modules/aprendices/index.php');
}

$db = getDB();
$aprendiz = get_aprendiz_completo($id_aprendiz);

if (!$aprendiz) {
    $_SESSION['error_msg'] = 'Aprendiz no encontrado.';
    redirect(BASE_URL . '/modules/aprendices/index.php');
}

// Verificar acceso (instructor solo ve sus fichas)
if (isInstructor() && !instructorTieneAccesoFicha($aprendiz['id_ficha'])) {
    $_SESSION['error_msg'] = 'No tiene acceso a este aprendiz.';
    redirect(BASE_URL . '/modules/aprendices/index.php');
}

// Obtener historial
$historial = get_historial_aprendiz($id_aprendiz);

// Obtener alertas
$alertas = alertas_aprendiz($id_aprendiz);

// Contar llamados
$llamados_acad_lec = contar_llamados($id_aprendiz, 'academico', 'lectiva');
$llamados_acad_pro = contar_llamados($id_aprendiz, 'academico', 'productiva');
$llamados_disc = contar_llamados($id_aprendiz, 'disciplinario');

$titulo_pagina = $aprendiz['nombres'] . ' ' . $aprendiz['apellidos'];
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0">
        <i class="fas fa-user-graduate me-2"></i>
        <?= sanitize($aprendiz['nombres'] . ' ' . $aprendiz['apellidos']) ?>
    </h4>
    <div>
        <a href="<?= BASE_URL ?>/modules/aprendices/index.php" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-arrow-left me-1"></i>Volver
        </a>
        <a href="<?= BASE_URL ?>/modules/llamados/registrar.php?aprendiz=<?= $id_aprendiz ?>" class="btn btn-sena btn-sm">
            <i class="fas fa-plus me-1"></i>Nuevo Llamado
        </a>
    </div>
</div>

<!-- Alertas -->
<?php if (!empty($alertas)): ?>
    <?php foreach ($alertas as $alerta): ?>
        <div class="alerta-item alert-<?= $alerta['tipo'] ?>">
            <i class="fas fa-<?= $alerta['tipo'] === 'danger' ? 'exclamation-circle' : ($alerta['tipo'] === 'warning' ? 'exclamation-triangle' : 'info-circle') ?> me-2"></i>
            <?= $alerta['mensaje'] ?>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<div class="row">
    <!-- Datos del Aprendiz -->
    <div class="col-lg-4 mb-4">
        <div class="card">
            <div class="card-header">
                <h6 class="mb-0"><i class="fas fa-id-card me-2"></i>Datos Personales</h6>
            </div>
            <div class="card-body">
                <table class="table table-sm table-borderless mb-0">
                    <tr>
                        <td class="text-muted" style="width:40%">Documento</td>
                        <td><strong><?= formato_documento($aprendiz['tipo_doc'], $aprendiz['numero_doc']) ?></strong></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Email</td>
                        <td><?= $aprendiz['email'] ?: '-' ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Celular</td>
                        <td><?= $aprendiz['celular'] ?: '-' ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Estado</td>
                        <td>
                            <?php if ($aprendiz['estadoactivo']): ?>
                                <span class="badge bg-success">Activo</span>
                            <?php else: ?>
                                <span class="badge bg-danger">Inactivo</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                </table>
            </div>
        </div>

        <!-- Ficha / Programa -->
        <div class="card mt-3">
            <div class="card-header">
                <h6 class="mb-0"><i class="fas fa-layer-group me-2"></i>Ficha / Programa</h6>
            </div>
            <div class="card-body">
                <table class="table table-sm table-borderless mb-0">
                    <tr>
                        <td class="text-muted" style="width:40%">Ficha</td>
                        <td><span class="badge bg-info"><?= $aprendiz['numero_ficha'] ?></span></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Programa</td>
                        <td><small><?= $aprendiz['programa'] ?></small></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Nivel</td>
                        <td><?= ucfirst($aprendiz['nivel']) ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Jornada</td>
                        <td><?= formato_jornada($aprendiz['jornada']) ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Duración</td>
                        <td><?= $aprendiz['duracion_horas'] ?> horas</td>
                    </tr>
                    <tr>
                        <td class="text-muted">Centro</td>
                        <td><small><?= $aprendiz['centro'] ?></small></td>
                    </tr>
                </table>
            </div>
        </div>

        <!-- Conteo de Llamados -->
        <div class="card mt-3">
            <div class="card-header">
                <h6 class="mb-0"><i class="fas fa-chart-bar me-2"></i>Resumen Llamados</h6>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label small text-muted">Académicos Etapa Lectiva</label>
                    <div class="progress" style="height: 20px;">
                        <div class="progress-bar <?= $llamados_acad_lec >= 2 ? 'bg-danger' : ($llamados_acad_lec > 0 ? 'bg-warning' : 'bg-success') ?>"
                             style="width: <?= ($llamados_acad_lec / 2) * 100 ?>%">
                            <?= $llamados_acad_lec ?>/2
                        </div>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small text-muted">Académicos Etapa Productiva</label>
                    <div class="progress" style="height: 20px;">
                        <div class="progress-bar <?= $llamados_acad_pro >= 2 ? 'bg-danger' : ($llamados_acad_pro > 0 ? 'bg-warning' : 'bg-success') ?>"
                             style="width: <?= ($llamados_acad_pro / 2) * 100 ?>%">
                            <?= $llamados_acad_pro ?>/2
                        </div>
                    </div>
                </div>
                <div class="mb-0">
                    <label class="form-label small text-muted">Disciplinarios (Programa)</label>
                    <div class="progress" style="height: 20px;">
                        <div class="progress-bar <?= $llamados_disc >= 2 ? 'bg-danger' : ($llamados_disc > 0 ? 'bg-warning' : 'bg-success') ?>"
                             style="width: <?= ($llamados_disc / 2) * 100 ?>%">
                            <?= $llamados_disc ?>/2
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Timeline -->
    <div class="col-lg-8 mb-4">
        <div class="card">
            <div class="card-header">
                <h6 class="mb-0"><i class="fas fa-stream me-2"></i>Línea de Tiempo</h6>
            </div>
            <div class="card-body">
                <?php if (empty($historial)): ?>
                    <div class="text-center py-4 text-muted">
                        <i class="fas fa-inbox fa-2x mb-2"></i>
                        <p>No hay registros en el historial de este aprendiz.</p>
                    </div>
                <?php else: ?>
                    <div class="timeline">
                        <?php foreach ($historial as $evento): ?>
                            <?php if ($evento['tipo_evento'] === 'llamado'): ?>
                            <div class="timeline-item llamado">
                                <div class="timeline-date">
                                    <i class="fas fa-calendar me-1"></i><?= formato_fecha_hora($evento['fecha_registro']) ?>
                                </div>
                                <h6 class="mb-1">
                                    <span class="badge <?= $evento['tipo'] === 'academico' ? 'bg-info' : 'bg-warning text-dark' ?>">
                                        <?= ucfirst($evento['tipo']) ?>
                                    </span>
                                    Llamado de Atención #<?= $evento['numero_llamado'] ?> - <?= ucfirst($evento['etapa']) ?>
                                </h6>
                                <p class="mb-1"><?= nl2br(sanitize($evento['descripcion_hechos'])) ?></p>
                                <?php if ($evento['orientaciones']): ?>
                                    <div class="alert alert-info py-2 px-3 mb-1 small">
                                        <strong>Orientaciones:</strong> <?= nl2br(sanitize($evento['orientaciones'])) ?>
                                    </div>
                                <?php endif; ?>
                                <?php if ($evento['recomendaciones']): ?>
                                    <div class="alert alert-warning py-2 px-3 mb-1 small">
                                        <strong>Recomendaciones:</strong> <?= nl2br(sanitize($evento['recomendaciones'])) ?>
                                    </div>
                                <?php endif; ?>
                                <small class="text-muted"><i class="fas fa-user me-1"></i><?= sanitize($evento['instructor_nombre']) ?></small>
                                <?php if ($evento['evidencia_archivo']): ?>
                                    <br><a href="<?= BASE_URL ?>/uploads/evidencias/<?= $evento['evidencia_archivo'] ?>" target="_blank" class="small">
                                        <i class="fas fa-paperclip me-1"></i>Ver evidencia
                                    </a>
                                <?php endif; ?>
                            </div>

                            <?php elseif ($evento['tipo_evento'] === 'plan'): ?>
                            <div class="timeline-item plan <?= $evento['estado'] ?>">
                                <div class="timeline-date">
                                    <i class="fas fa-calendar me-1"></i><?= formato_fecha_hora($evento['created_at']) ?>
                                </div>
                                <h6 class="mb-1">
                                    <span class="badge <?= $evento['tipo'] === 'academico' ? 'bg-primary' : 'bg-secondary' ?>">
                                        <?= ucfirst($evento['tipo']) ?>
                                    </span>
                                    Plan de Mejoramiento #<?= $evento['numero_plan'] ?>
                                    <span class="badge <?= clase_badge_estado($evento['estado']) ?>"><?= formato_estado_plan($evento['estado']) ?></span>
                                </h6>
                                <p class="mb-1"><strong>Resultados/Comportamientos:</strong> <?= nl2br(sanitize($evento['resultados_aprendizaje'])) ?></p>
                                <p class="mb-1"><strong>Actividades:</strong> <?= nl2br(sanitize($evento['actividades'])) ?></p>
                                <small class="text-muted">
                                    <i class="fas fa-clock me-1"></i>Fecha límite: <?= formato_fecha($evento['fecha_limite']) ?>
                                    | <i class="fas fa-user me-1"></i><?= sanitize($evento['instructor_nombre']) ?>
                                </small>
                            </div>

                            <?php elseif ($evento['tipo_evento'] === 'caso'): ?>
                            <div class="timeline-item caso">
                                <div class="timeline-date">
                                    <i class="fas fa-calendar me-1"></i><?= formato_fecha_hora($evento['fecha_remision']) ?>
                                </div>
                                <h6 class="mb-1">
                                    <span class="badge bg-danger">Comité</span>
                                    Caso <?= ucfirst($evento['tipo_caso']) ?>
                                    <span class="badge <?= clase_badge_estado($evento['estado']) ?>"><?= ucfirst($evento['estado']) ?></span>
                                </h6>
                                <p class="mb-1"><?= nl2br(sanitize($evento['motivo'])) ?></p>
                                <?php if ($evento['decision_comite']): ?>
                                    <div class="alert alert-success py-2 px-3 mb-1 small">
                                        <strong>Decisión del Comité:</strong> <?= nl2br(sanitize($evento['decision_comite'])) ?>
                                    </div>
                                <?php endif; ?>
                                <small class="text-muted"><i class="fas fa-user me-1"></i><?= sanitize($evento['registrado_por']) ?></small>
                            </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
