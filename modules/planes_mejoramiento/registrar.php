<?php
/**
 * Módulo Planes de Mejoramiento - Registrar
 * Solo accesible si el aprendiz agotó los 2 llamados del mismo tipo
 */

require_once __DIR__ . '/../../includes/headers.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole(['admin', 'instructor']);

$db = getDB();

// Parámetros
$id_aprendiz = intval($_GET['id_aprendiz'] ?? $_POST['id_aprendiz'] ?? 0);
$tipo = $_GET['tipo'] ?? $_POST['tipo'] ?? '';
$etapa = $_GET['etapa'] ?? $_POST['etapa'] ?? '';
$mensaje = '';
$tipo_mensaje = '';

// Verificar que el aprendiz tenga 2 llamados
if ($id_aprendiz && $tipo && $etapa) {
    $puede_plan = puede_crear_plan($id_aprendiz, $tipo, $etapa);
    if (!$puede_plan['permitido']) {
        $tipo_mensaje = 'danger';
        $mensaje = $puede_plan['mensaje'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $tipo_mensaje = 'danger';
        $mensaje = 'Token de seguridad inválido.';
    } else {
        $id_aprendiz = intval($_POST['id_aprendiz'] ?? 0);
        $tipo = $_POST['tipo'] ?? '';
        $etapa = $_POST['etapa'] ?? '';
        $resultados = trim($_POST['resultados_aprendizaje'] ?? '');
        $actividades = trim($_POST['actividades'] ?? '');
        $evidencias_req = trim($_POST['evidencias_requeridas'] ?? '');
        $fecha_inicio = $_POST['fecha_inicio'] ?? date('Y-m-d');
        $fecha_limite = $_POST['fecha_limite'] ?? '';
        $firma_aprendiz = isset($_POST['firma_aprendiz']) ? 1 : 0;

        // Validaciones
        if (!$id_aprendiz || !$tipo || !$etapa || !$resultados || !$actividades || !$evidencias_req || !$fecha_limite) {
            $tipo_mensaje = 'danger';
            $mensaje = 'Complete todos los campos obligatorios.';
        } else {
            // Verificar límite de fechas
            if ($tipo === 'academico') {
                $max_fecha = calcular_fecha_limite($fecha_inicio, DIAS_MAX_PLAN_ACADEMICO);
                if ($fecha_limite > $max_fecha) {
                    $tipo_mensaje = 'warning';
                    $mensaje = "La fecha límite no puede exceder " . DIAS_MAX_PLAN_ACADEMICO . " días desde la fecha de inicio (máx: " . formato_fecha($max_fecha) . ").";
                }
            }

            if (!$mensaje) {
                // Determinar número de plan
                $num_plan = contar_planes($id_aprendiz, $tipo, $etapa) + 1;

                try {
                    $stmt = $db->prepare("
                        INSERT INTO planes_mejoramiento (id_aprendiz, id_instructor_creador, tipo, etapa, numero_plan,
                            resultados_aprendizaje, actividades, evidencias_requeridas,
                            fecha_inicio, fecha_limite, firma_aprendiz)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $id_aprendiz, $_SESSION['user_id'], $tipo, $etapa, $num_plan,
                        $resultados, $actividades, $evidencias_req,
                        $fecha_inicio, $fecha_limite, $firma_aprendiz
                    ]);

                    $id_plan = $db->lastInsertId();

                    registrar_auditoria($_SESSION['user_id'], 'crear_plan', 'planes_mejoramiento', $id_plan,
                        "Tipo: {$tipo}, Etapa: {$etapa}, Nro: {$num_plan}");

                    // Enviar notificación
                    $aprendiz = get_aprendiz_completo($id_aprendiz);
                    if ($aprendiz) {
                        $email_aprendiz = $aprendiz['email'] ?? '';
                        if (!empty($email_aprendiz)) {
                            notificar_plan_creado($email_aprendiz, $aprendiz['nombres'] . ' ' . $aprendiz['apellidos'], $tipo, $fecha_limite);
                        }
                        // Notificar al instructor también
                        $email_instructor = $_SESSION['user_email'] ?? '';
                        if (!empty($email_instructor)) {
                            notificar_plan_creado($email_instructor, $_SESSION['user_nombre'], $tipo, $fecha_limite);
                        }
                    }

                    $_SESSION['success_msg'] = "Plan de Mejoramiento #{$num_plan} creado correctamente.";
                    redirect(BASE_URL . '/modules/planes_mejoramiento/ver.php?id=' . $id_plan);

                } catch (Exception $e) {
                    $tipo_mensaje = 'danger';
                    $mensaje = 'Error al crear el plan: ' . $e->getMessage();
                }
            }
        }
    }
}

// Datos del aprendiz
$aprendiz = $id_aprendiz ? get_aprendiz_completo($id_aprendiz) : null;

// Calcular fecha máxima para el plan académico
$fecha_max_academico = '';
if ($tipo === 'academico' && $aprendiz) {
    $fecha_max_academico = calcular_fecha_limite(date('Y-m-d'), DIAS_MAX_PLAN_ACADEMICO);
}

$titulo_pagina = 'Crear Plan de Mejoramiento';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0"><i class="fas fa-clipboard-list me-2"></i>Crear Plan de Mejoramiento</h4>
    <a href="<?= BASE_URL ?>/modules/planes_mejoramiento/index.php" class="btn btn-outline-secondary btn-sm">
        <i class="fas fa-arrow-left me-1"></i>Volver
    </a>
</div>

<?php if ($mensaje): ?>
    <div class="alert alert-<?= $tipo_mensaje ?> alert-dismissible fade show">
        <i class="fas fa-info-circle me-2"></i><?= $mensaje ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if ($aprendiz): ?>
<div class="row">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-body">
                <form method="POST">
                    <?= csrfField() ?>
                    <input type="hidden" name="id_aprendiz" value="<?= $id_aprendiz ?>">
                    <input type="hidden" name="tipo" id="tipo_plan" value="<?= $tipo ?>">
                    <input type="hidden" name="etapa" value="<?= $etapa ?>">

                    <!-- Info del aprendiz -->
                    <div class="alert alert-info mb-4">
                        <div class="row">
                            <div class="col-md-6">
                                <strong>Aprendiz:</strong> <?= sanitize($aprendiz['nombres'] . ' ' . $aprendiz['apellidos']) ?><br>
                                <strong>Documento:</strong> <?= formato_documento($aprendiz['tipo_doc'], $aprendiz['numero_doc']) ?>
                            </div>
                            <div class="col-md-6">
                                <strong>Tipo:</strong> <?= ucfirst($tipo) ?> - <?= ucfirst($etapa) ?><br>
                                <strong>Ficha:</strong> <?= $aprendiz['numero_ficha'] ?>
                            </div>
                        </div>
                    </div>

                    <!-- Resultados de aprendizaje / Comportamientos -->
                    <div class="mb-3">
                        <label class="form-label">
                            <?= $tipo === 'academico' ? 'Resultados de Aprendizaje No Superados' : 'Comportamientos/Actitudes a Mejorar' ?> *
                        </label>
                        <textarea class="form-control" name="resultados_aprendizaje" rows="4" required
                                  placeholder="<?= $tipo === 'academico' ? 'Describa los resultados de aprendizaje que el aprendiz no ha superado...' : 'Describa los comportamientos o actitudes que el aprendiz debe mejorar...' ?>"><?= sanitize($_POST['resultados_aprendizaje'] ?? '') ?></textarea>
                    </div>

                    <!-- Actividades -->
                    <div class="mb-3">
                        <label class="form-label">Actividades a Desarrollar *</label>
                        <textarea class="form-control" name="actividades" rows="4" required
                                  placeholder="Describa las actividades que el aprendiz debe realizar para su mejoramiento..."><?= sanitize($_POST['actividades'] ?? '') ?></textarea>
                    </div>

                    <!-- Evidencias requeridas -->
                    <div class="mb-3">
                        <label class="form-label">Evidencias Requeridas *</label>
                        <textarea class="form-control" name="evidencias_requeridas" rows="3" required
                                  placeholder="Detalle las evidencias que debe presentar el aprendiz..."><?= sanitize($_POST['evidencias_requeridas'] ?? '') ?></textarea>
                    </div>

                    <!-- Fechas -->
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Fecha de Inicio</label>
                            <input type="date" class="form-control" name="fecha_inicio" id="fecha_inicio_plan"
                                   value="<?= $_POST['fecha_inicio'] ?? date('Y-m-d') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">
                                Fecha Límite
                                <?php if ($tipo === 'academico'): ?>
                                    <small class="text-muted">(Máx. <?= DIAS_MAX_PLAN_ACADEMICO ?> días calendario)</small>
                                <?php endif; ?>
                            </label>
                            <input type="date" class="form-control" name="fecha_limite" id="fecha_limite_plan"
                                   value="<?= $_POST['fecha_limite'] ?? '' ?>"
                                   <?= $fecha_max_academico ? "max='{$fecha_max_academico}'" : '' ?>>
                        </div>
                    </div>

                    <!-- Firma del aprendiz -->
                    <div class="mb-4">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="firma_aprendiz" id="firma_aprendiz" value="1"
                                   <?= isset($_POST['firma_aprendiz']) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="firma_aprendiz">
                                <strong>Firma de aceptación del aprendiz</strong> (aceptación digital del plan)
                            </label>
                        </div>
                        <small class="text-muted">Al marcar esta casilla, se registra que el aprendiz acepta el plan de mejoramiento.</small>
                    </div>

                    <button type="submit" class="btn btn-sena">
                        <i class="fas fa-save me-1"></i>Crear Plan de Mejoramiento
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <!-- Resumen de llamados -->
        <div class="card mb-4">
            <div class="card-header">
                <h6 class="mb-0"><i class="fas fa-info-circle me-2"></i>Información</h6>
            </div>
            <div class="card-body">
                <?php
                $llamados_tipo = contar_llamados($id_aprendiz, $tipo, $etapa);
                $planes_tipo = contar_planes($id_aprendiz, $tipo, $etapa);
                ?>
                <p class="small">
                    <strong>Llamados <?= ucfirst($tipo) ?>:</strong> <?= $llamados_tipo ?>/<?= $tipo === 'academico' ? MAX_LLAMADOS_ACADEMICOS_POR_ETAPA : MAX_LLAMADOS_DISCIPLINARIOS_TOTAL ?><br>
                    <strong>Planes existentes:</strong> <?= $planes_tipo ?>
                </p>
                <?php if ($tipo === 'academico'): ?>
                <div class="alert alert-warning py-2 px-3 small mb-0">
                    <i class="fas fa-clock me-1"></i>
                    El plan académico tiene un plazo máximo de <?= DIAS_MAX_PLAN_ACADEMICO ?> días calendario y no debe superar la fecha fin de la fase.
                </div>
                <?php else: ?>
                <div class="alert alert-warning py-2 px-3 small mb-0">
                    <i class="fas fa-clock me-1"></i>
                    El plan disciplinario requiere firma del aprendiz y del coordinador. Máximo 1 por etapa lectiva y 1 por etapa productiva.
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Reglamento -->
        <div class="card">
            <div class="card-header">
                <h6 class="mb-0"><i class="fas fa-book me-2"></i>Base Reglamentaria</h6>
            </div>
            <div class="card-body">
                <p class="small text-muted mb-0">
                    Art. 46º - Reglamento del Aprendiz SENA<br>
                    Acuerdo 009 de 2024<br>
                    Capítulo V - Medidas Formativas
                </p>
            </div>
        </div>
    </div>
</div>
<?php else: ?>
<div class="card">
    <div class="card-body text-center py-5">
        <i class="fas fa-clipboard-list fa-3x text-muted mb-3"></i>
        <h5>Seleccione un aprendiz y tipo de plan</h5>
        <p class="text-muted">Debe acceder desde un llamado de atención o desde la ficha del aprendiz.</p>
        <a href="<?= BASE_URL ?>/modules/aprendices/index.php" class="btn btn-sena">
            <i class="fas fa-user-graduate me-1"></i>Buscar Aprendiz
        </a>
    </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
