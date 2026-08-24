<?php
/**
 * Módulo Llamados - Registrar Llamado de Atención
 * Lógica central: conteo automático y bloqueo al agotar
 */

require_once __DIR__ . '/../../includes/headers.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole(['admin', 'instructor']);

$db = getDB();
$id_aprendiz_seleccionado = intval($_GET['aprendiz'] ?? $_POST['id_aprendiz'] ?? 0);
$mensaje = '';
$tipo_mensaje = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $tipo_mensaje = 'danger';
        $mensaje = 'Token de seguridad inválido.';
    } else {
        $id_aprendiz = intval($_POST['id_aprendiz'] ?? 0);
        $tipo = $_POST['tipo'] ?? '';
        $etapa = $_POST['etapa'] ?? '';
        $descripcion = trim($_POST['descripcion_hechos'] ?? '');
        $orientaciones = trim($_POST['orientaciones'] ?? '');
        $recomendaciones = trim($_POST['recomendaciones'] ?? '');
        $fecha_hechos = $_POST['fecha_hechos'] ?? date('Y-m-d');

        // Validaciones
        if (!$id_aprendiz || !$tipo || !$descripcion) {
            $tipo_mensaje = 'danger';
            $mensaje = 'Complete todos los campos obligatorios.';
        } else {
            if ($tipo === 'academico' && empty($etapa)) {
                $tipo_mensaje = 'danger';
                $mensaje = 'Debe seleccionar la etapa para un llamado académico.';
            } else {
                // Verificar si puede registrar
                $resultado = puede_registrar_llamado($id_aprendiz, $tipo, $etapa);

                if ($resultado['status'] === 'bloqueado') {
                    $tipo_mensaje = 'danger';
                    $mensaje = $resultado['mensaje'];
                    $id_aprendiz_seleccionado = $id_aprendiz;
                } else {
                    // Verificar campos obligatorios para 2do llamado
                    if ($resultado['status'] === 'segundo_llamado') {
                        if ($tipo === 'academico' && empty($orientaciones)) {
                            $tipo_mensaje = 'warning';
                            $mensaje = 'El 2º llamado académico requiere obligatoriamente las orientaciones académicas.';
                            $id_aprendiz_seleccionado = $id_aprendiz;
                        } elseif ($tipo === 'disciplinario' && empty($recomendaciones)) {
                            $tipo_mensaje = 'warning';
                            $mensaje = 'El 2º llamado disciplinario requiere obligatoriamente las recomendaciones de mejoramiento.';
                            $id_aprendiz_seleccionado = $id_aprendiz;
                        } else {
                            // Registrar el llamado
                            $numero_llamado = $resultado['count'];

                            // Manejar evidencia
                            $evidencia_nombre = null;
                            $evidencia_original = null;
                            if (isset($_FILES['evidencia']) && $_FILES['evidencia']['error'] === UPLOAD_ERR_OK) {
                                $file = $_FILES['evidencia'];
                                if (in_array($file['type'], TIPOS_ARCHIVO_PERMITIDOS) && $file['size'] <= TAMANO_MAX_ARCHIVO) {
                                    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
                                    $evidencia_nombre = uniqid('ev_') . '.' . $ext;
                                    $evidencia_original = $file['name'];
                                    move_uploaded_file($file['tmp_name'], EVIDENCIAS_PATH . '/' . $evidencia_nombre);
                                } else {
                                    $tipo_mensaje = 'warning';
                                    $mensaje = 'La evidencia no se pudo subir. Archivo no permitido o excede 5MB. Se guardará el llamado sin evidencia.';
                                }
                            }

                            try {
                                $stmt = $db->prepare("
                                    INSERT INTO llamados_atencion (id_aprendiz, id_instructor, tipo, etapa, numero_llamado,
                                        descripcion_hechos, orientaciones, recomendaciones, evidencia_archivo, evidencia_nombre_original, fecha_hechos)
                                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                                ");
                                $stmt->execute([
                                    $id_aprendiz, $_SESSION['user_id'], $tipo, $etapa, $numero_llamado,
                                    $descripcion, $orientaciones ?: null, $recomendaciones ?: null,
                                    $evidencia_nombre, $evidencia_original, $fecha_hechos
                                ]);

                                $id_llamado = $db->lastInsertId();

                                registrar_auditoria($_SESSION['user_id'], 'crear_llamado', 'llamados_atencion', $id_llamado,
                                    "Tipo: {$tipo}, Etapa: {$etapa}, Nro: {$numero_llamado}");

                                // Enviar notificación por correo
                                $aprendiz = get_aprendiz_completo($id_aprendiz);
                                if ($aprendiz && !empty($aprendiz['email'])) {
                                    notificar_llamado_registrado($aprendiz['email'], $aprendiz['nombres'] . ' ' . $aprendiz['apellidos'], $tipo, $numero_llamado);
                                }

                                // Si es 2do llamado, sugerir crear plan
                                if ($resultado['status'] === 'segundo_llamado') {
                                    $_SESSION['warning_msg'] = "Llamado #{$numero_llamado} registrado. El aprendiz ha agotado los llamados {$tipo}. Se recomienda crear un Plan de Mejoramiento.";
                                    redirect(BASE_URL . '/modules/planes_mejoramiento/registrar.php?id_aprendiz=' . $id_aprendiz . '&tipo=' . $tipo . '&etapa=' . $etapa);
                                }

                                $_SESSION['success_msg'] = "Llamado de atención #{$numero_llamado} registrado correctamente.";
                                redirect(BASE_URL . '/modules/aprendices/ver.php?id=' . $id_aprendiz);

                            } catch (Exception $e) {
                                $tipo_mensaje = 'danger';
                                $mensaje = 'Error al registrar: ' . $e->getMessage();
                                $id_aprendiz_seleccionado = $id_aprendiz;
                            }
                        }
                    } else {
                        // Primer llamado - registro normal
                        $numero_llamado = 1;

                        $evidencia_nombre = null;
                        $evidencia_original = null;
                        if (isset($_FILES['evidencia']) && $_FILES['evidencia']['error'] === UPLOAD_ERR_OK) {
                            $file = $_FILES['evidencia'];
                            if (in_array($file['type'], TIPOS_ARCHIVO_PERMITIDOS) && $file['size'] <= TAMANO_MAX_ARCHIVO) {
                                $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
                                $evidencia_nombre = uniqid('ev_') . '.' . $ext;
                                $evidencia_original = $file['name'];
                                move_uploaded_file($file['tmp_name'], EVIDENCIAS_PATH . '/' . $evidencia_nombre);
                            }
                        }

                        try {
                            $stmt = $db->prepare("
                                INSERT INTO llamados_atencion (id_aprendiz, id_instructor, tipo, etapa, numero_llamado,
                                    descripcion_hechos, orientaciones, recomendaciones, evidencia_archivo, evidencia_nombre_original, fecha_hechos)
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                            ");
                            $stmt->execute([
                                $id_aprendiz, $_SESSION['user_id'], $tipo, $etapa, $numero_llamado,
                                $descripcion, null, null, $evidencia_nombre, $evidencia_original, $fecha_hechos
                            ]);

                            $id_llamado = $db->lastInsertId();
                            registrar_auditoria($_SESSION['user_id'], 'crear_llamado', 'llamados_atencion', $id_llamado,
                                "Tipo: {$tipo}, Etapa: {$etapa}, Nro: {$numero_llamado}");

                            $aprendiz = get_aprendiz_completo($id_aprendiz);
                            if ($aprendiz && !empty($aprendiz['email'])) {
                                notificar_llamado_registrado($aprendiz['email'], $aprendiz['nombres'] . ' ' . $aprendiz['apellidos'], $tipo, $numero_llamado);
                            }

                            $_SESSION['success_msg'] = "Llamado de atención #1 registrado correctamente.";
                            redirect(BASE_URL . '/modules/aprendices/ver.php?id=' . $id_aprendiz);

                        } catch (Exception $e) {
                            $tipo_mensaje = 'danger';
                            $mensaje = 'Error al registrar: ' . $e->getMessage();
                            $id_aprendiz_seleccionado = $id_aprendiz;
                        }
                    }
                }
            }
        }
    }
}

// Fichas del instructor
$fichas = isAdmin()
    ? $db->query("SELECT id, numero_ficha FROM fichas WHERE activo = 1 ORDER BY numero_ficha")->fetchAll()
    : getFichasInstructor();

$titulo_pagina = 'Registrar Llamado de Atención';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0"><i class="fas fa-exclamation-triangle me-2"></i>Registrar Llamado de Atención</h4>
    <a href="<?= BASE_URL ?>/modules/llamados/index.php" class="btn btn-outline-secondary btn-sm">
        <i class="fas fa-arrow-left me-1"></i>Volver
    </a>
</div>

<?php if ($mensaje): ?>
    <div class="alert alert-<?= $tipo_mensaje ?> alert-dismissible fade show">
        <i class="fas fa-info-circle me-2"></i><?= $mensaje ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-body">
        <form method="POST" enctype="multipart/form-data" id="form_llamado">
            <?= csrfField() ?>

            <!-- Selección de Aprendiz -->
            <div class="row mb-3">
                <div class="col-md-12">
                    <label class="form-label">Buscar Aprendiz *</label>
                    <div class="position-relative">
                        <input type="text" class="form-control" id="busqueda_aprendiz" placeholder="Escriba nombre, apellido o número de documento..."
                               autocomplete="off">
                        <div id="resultados_busqueda" class="list-group position-absolute w-100" style="z-index: 1000; display:none;"></div>
                    </div>
                    <input type="hidden" name="id_aprendiz" id="id_aprendiz" value="<?= $id_aprendiz_seleccionado ?>">
                    <div id="info_aprendiz_seleccionado" style="display: <?= $id_aprendiz_seleccionado ? 'block' : 'none' ?>;">
                        <?php if ($id_aprendiz_seleccionado): ?>
                            <?php $ap = get_aprendiz_completo($id_aprendiz_seleccionado); if ($ap): ?>
                            <div class="alert alert-info">
                                <i class="fas fa-user-check me-2"></i>
                                <strong><?= sanitize($ap['nombres'] . ' ' . $ap['apellidos']) ?></strong> -
                                <?= formato_documento($ap['tipo_doc'], $ap['numero_doc']) ?> -
                                Ficha: <?= $ap['numero_ficha'] ?>
                            </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                    <div id="alerta_llamados"></div>
                </div>
            </div>

            <!-- Tipo y Etapa -->
            <div class="row mb-3">
                <div class="col-md-4">
                    <label class="form-label">Tipo de Llamado *</label>
                    <div>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="radio" name="tipo" id="tipo_academico" value="academico" <?= ($_POST['tipo'] ?? '') === 'academico' ? 'checked' : '' ?>>
                            <label class="form-check-label" for="tipo_academico">Académico</label>
                        </div>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="radio" name="tipo" id="tipo_disciplinario" value="disciplinario" <?= ($_POST['tipo'] ?? '') === 'disciplinario' ? 'checked' : '' ?>>
                            <label class="form-check-label" for="tipo_disciplinario">Disciplinario</label>
                        </div>
                    </div>
                </div>
                <div class="col-md-4" id="campo_etapa" style="display: <?= (($_POST['tipo'] ?? '') === 'academico') ? 'block' : 'none' ?>;">
                    <label class="form-label">Etapa / Fase *</label>
                    <select class="form-select" name="etapa" id="etapa">
                        <option value="">Seleccione...</option>
                        <option value="lectiva" <?= ($_POST['etapa'] ?? '') === 'lectiva' ? 'selected' : '' ?>>Etapa Lectiva</option>
                        <option value="productiva" <?= ($_POST['etapa'] ?? '') === 'productiva' ? 'selected' : '' ?>>Etapa Productiva</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Fecha de los Hechos</label>
                    <input type="date" class="form-control" name="fecha_hechos" value="<?= $_POST['fecha_hechos'] ?? date('Y-m-d') ?>">
                </div>
            </div>

            <!-- Descripción -->
            <div class="mb-3">
                <label class="form-label">Descripción de los Hechos *</label>
                <textarea class="form-control" name="descripcion_hechos" rows="4" required
                          placeholder="Describa detalladamente los hechos que motivan el llamado de atención..."><?= sanitize($_POST['descripcion_hechos'] ?? '') ?></textarea>
            </div>

            <!-- Orientaciones (solo 2do llamado académico) -->
            <div class="mb-3" id="campo_orientaciones" style="display: none;">
                <label class="form-label">Orientaciones Académicas * <span class="badge bg-danger">Obligatorio en 2º llamado</span></label>
                <textarea class="form-control" name="orientaciones" rows="3"
                          placeholder="Ingrese las orientaciones académicas para el aprendiz..."><?= sanitize($_POST['orientaciones'] ?? '') ?></textarea>
            </div>

            <!-- Recomendaciones (solo 2do llamado disciplinario) -->
            <div class="mb-3" id="campo_recomendaciones" style="display: none;">
                <label class="form-label">Recomendaciones de Mejoramiento * <span class="badge bg-danger">Obligatorio en 2º llamado</span></label>
                <textarea class="form-control" name="recomendaciones" rows="3"
                          placeholder="Ingrese las recomendaciones comportamentales/actitudinales..."><?= sanitize($_POST['recomendaciones'] ?? '') ?></textarea>
            </div>

            <!-- Evidencia -->
            <div class="mb-4">
                <label class="form-label">Evidencia Adjunta (opcional)</label>
                <input type="file" class="form-control" name="evidencia" accept=".pdf,.jpg,.jpeg,.png">
                <small class="text-muted">Formatos permitidos: PDF, JPG, PNG. Tamaño máximo: 5MB</small>
            </div>

            <button type="submit" class="btn btn-sena">
                <i class="fas fa-save me-1"></i>Registrar Llamado
            </button>
        </form>
    </div>
</div>

<script>
// Mostrar/ocultar campos según tipo de llamado
$('input[name="tipo"]').on('change', function() {
    const tipo = $(this).val();
    if (tipo === 'academico') {
        $('#campo_etapa').show();
    } else {
        $('#campo_etapa').hide();
    }
    // Verificar llamados si hay aprendiz seleccionado
    const idAprendiz = $('#id_aprendiz').val();
    if (idAprendiz) verificarLlamadosAprendiz(idAprendiz);
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
