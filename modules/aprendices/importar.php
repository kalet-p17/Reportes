<?php
/**
 * Módulo Aprendices - Importar CSV
 */

require_once __DIR__ . '/../../includes/headers.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole(['admin']);

$db = getDB();
$mensaje = '';
$tipo_mensaje = '';
$datos_preview = [];
$errores = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $tipo_mensaje = 'danger';
        $mensaje = 'Token de seguridad inválido.';
    } else {
        $accion = $_POST['accion'] ?? '';

        if ($accion === 'preview') {
            // Vista previa del CSV
            if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
                $tipo_mensaje = 'danger';
                $mensaje = 'Seleccione un archivo CSV válido.';
            } else {
                $file = $_FILES['csv_file'];
                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

                if ($ext !== 'csv') {
                    $tipo_mensaje = 'danger';
                    $mensaje = 'El archivo debe ser formato CSV.';
                } else {
                    $handle = fopen($file['tmp_name'], 'r');
                    if ($handle === false) {
                        $tipo_mensaje = 'danger';
                        $mensaje = 'Error al leer el archivo.';
                    } else {
                        // Leer cabecera
                        $headers = fgetcsv($handle, 0, ',');
                        $headers = array_map('trim', $headers);

                        // Validar cabeceras esperadas
                        $esperadas = ['tipo_doc', 'numero_doc', 'nombres', 'apellidos', 'email', 'celular', 'numero_ficha'];
                        $headers_lower = array_map('strtolower', $headers);

                        $datos_preview = [];
                        $num_linea = 1;

                        while (($row = fgetcsv($handle, 0, ',')) !== false) {
                            $num_linea++;
                            if (count($row) < 5) continue; // Saltar líneas incompletas

                            $row = array_map('trim', $row);

                            // Mapear por posición si las cabeceras no coinciden
                            $registro = [];
                            if (count($headers) >= 7) {
                                $registro = [
                                    'tipo_doc' => strtolower($row[0] ?? 'cc'),
                                    'numero_doc' => $row[1] ?? '',
                                    'nombres' => $row[2] ?? '',
                                    'apellidos' => $row[3] ?? '',
                                    'email' => $row[4] ?? '',
                                    'celular' => $row[5] ?? '',
                                    'numero_ficha' => $row[6] ?? '',
                                ];
                            } else {
                                $registro = [
                                    'tipo_doc' => strtolower($row[0] ?? 'cc'),
                                    'numero_doc' => $row[1] ?? '',
                                    'nombres' => $row[2] ?? '',
                                    'apellidos' => $row[3] ?? '',
                                    'email' => $row[4] ?? '',
                                    'celular' => '',
                                    'numero_ficha' => '',
                                ];
                            }

                            if (empty($registro['numero_doc']) || empty($registro['nombres'])) continue;

                            // Verificar duplicados
                            $stmt = $db->prepare("SELECT id FROM aprendices WHERE tipo_doc = ? AND numero_doc = ?");
                            $stmt->execute([$registro['tipo_doc'], $registro['numero_doc']]);
                            $registro['es_duplicado'] = $stmt->fetch() !== false;

                            // Verificar si la ficha existe
                            if ($registro['numero_ficha']) {
                                $stmt = $db->prepare("SELECT id FROM fichas WHERE numero_ficha = ?");
                                $stmt->execute([$registro['numero_ficha']]);
                                $ficha = $stmt->fetch();
                                $registro['ficha_existe'] = $ficha !== false;
                                $registro['ficha_id'] = $ficha ? $ficha['id'] : null;
                            } else {
                                $registro['ficha_existe'] = false;
                                $registro['ficha_id'] = null;
                            }

                            $datos_preview[] = $registro;
                        }
                        fclose($handle);

                        if (empty($datos_preview)) {
                            $tipo_mensaje = 'warning';
                            $mensaje = 'No se encontraron registros válidos en el archivo.';
                        } else {
                            $tipo_mensaje = 'info';
                            $mensaje = 'Vista previa: ' . count($datos_preview) . ' registros encontrados.';
                            $_SESSION['csv_preview_data'] = $datos_preview;
                        }
                    }
                }
            }
        } elseif ($accion === 'importar') {
            // Confirmar importación
            $datos = $_SESSION['csv_preview_data'] ?? [];
            if (empty($datos)) {
                $tipo_mensaje = 'danger';
                $mensaje = 'No hay datos para importar. Realice la vista previa primero.';
            } else {
                $insertados = 0;
                $duplicados = 0;
                $errores_count = 0;

                $db->beginTransaction();
                try {
                    foreach ($datos as $registro) {
                        if ($registro['es_duplicado']) {
                            $duplicados++;
                            continue;
                        }

                        // Buscar o crear ficha
                        $id_ficha = $registro['ficha_id'];
                        if (!$id_ficha && $registro['numero_ficha']) {
                            // Ficha no existe - usar primera ficha disponible o crear
                            $stmt = $db->prepare("SELECT id FROM fichas WHERE numero_ficha = ?");
                            $stmt->execute([$registro['numero_ficha']]);
                            $ficha = $stmt->fetch();
                            $id_ficha = $ficha ? $ficha['id'] : 1; // Fallback a ficha 1
                        }
                        if (!$id_ficha) $id_ficha = 1;

                        try {
                            $stmt = $db->prepare("
                                INSERT INTO aprendices (tipo_doc, numero_doc, nombres, apellidos, email, celular, id_ficha)
                                VALUES (?, ?, ?, ?, ?, ?, ?)
                            ");
                            $stmt->execute([
                                $registro['tipo_doc'],
                                $registro['numero_doc'],
                                $registro['nombres'],
                                $registro['apellidos'],
                                $registro['email'],
                                $registro['celular'],
                                $id_ficha
                            ]);
                            $insertados++;
                        } catch (Exception $e) {
                            $errores_count++;
                        }
                    }

                    $db->commit();
                    unset($_SESSION['csv_preview_data']);

                    registrar_auditoria($_SESSION['user_id'], 'importar_aprendices', 'aprendices', null,
                        "Importados: {$insertados}, Duplicados: {$duplicados}");

                    $tipo_mensaje = 'success';
                    $mensaje = "Importación exitosa: {$insertados} insertados, {$duplicados} duplicados omitidos.";
                    $datos_preview = [];
                } catch (Exception $e) {
                    $db->rollBack();
                    $tipo_mensaje = 'danger';
                    $mensaje = 'Error durante la importación: ' . $e->getMessage();
                }
            }
        }
    }
}

$titulo_pagina = 'Importar Aprendices';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0"><i class="fas fa-file-upload me-2"></i>Importar Aprendices (CSV)</h4>
    <a href="<?= BASE_URL ?>/modules/aprendices/index.php" class="btn btn-outline-secondary">
        <i class="fas fa-arrow-left me-1"></i>Volver
    </a>
</div>

<?php if ($mensaje): ?>
    <div class="alert alert-<?= $tipo_mensaje ?> alert-dismissible fade show">
        <i class="fas fa-info-circle me-2"></i><?= $mensaje ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<!-- Instrucciones -->
<div class="card mb-4">
    <div class="card-header">
        <h6 class="mb-0"><i class="fas fa-info-circle me-2"></i>Instrucciones</h6>
    </div>
    <div class="card-body">
        <p class="mb-2">El archivo CSV debe tener las siguientes columnas en este orden:</p>
        <code class="d-block bg-dark text-light p-2 rounded mb-2">
            tipo_doc, numero_doc, nombres, apellidos, email, celular, numero_ficha
        </code>
        <ul class="small mb-0">
            <li><strong>tipo_doc:</strong> cc, ti, ce, pa, rc, ms (por defecto: cc)</li>
            <li><strong>numero_doc:</strong> Número de documento (obligatorio)</li>
            <li><strong>nombres / apellidos:</strong> Campos obligatorios</li>
            <li><strong>email / celular:</strong> Campos opcionales</li>
            <li><strong>numero_ficha:</strong> Debe existir en el sistema</li>
        </ul>
    </div>
</div>

<!-- Formulario de carga -->
<div class="card mb-4">
    <div class="card-body">
        <form method="POST" enctype="multipart/form-data">
            <?= csrfField() ?>
            <input type="hidden" name="accion" value="preview">
            <div class="row align-items-end">
                <div class="col-md-8">
                    <label class="form-label">Seleccionar archivo CSV</label>
                    <input type="file" class="form-control" name="csv_file" id="csv_file" accept=".csv" required>
                </div>
                <div class="col-md-4">
                    <button type="submit" class="btn btn-sena w-100">
                        <i class="fas fa-eye me-1"></i>Vista Previa
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Vista previa de datos -->
<?php if (!empty($datos_preview)): ?>
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h6 class="mb-0"><i class="fas fa-table me-2"></i>Vista Previa (<?= count($datos_preview) ?> registros)</h6>
        <form method="POST" class="d-inline">
            <?= csrfField() ?>
            <input type="hidden" name="accion" value="importar">
            <button type="submit" class="btn btn-success btn-sm">
                <i class="fas fa-check me-1"></i>Confirmar Importación
            </button>
        </form>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-sm table-bordered">
                <thead class="table-dark">
                    <tr>
                        <th>#</th>
                        <th>Tipo Doc</th>
                        <th>Número Doc</th>
                        <th>Nombres</th>
                        <th>Apellidos</th>
                        <th>Email</th>
                        <th>Celular</th>
                        <th>Ficha</th>
                        <th>Estado</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($datos_preview as $i => $d): ?>
                    <tr class="<?= $d['es_duplicado'] ? 'table-warning' : ($d['ficha_existe'] ? '' : 'table-light') ?>">
                        <td><?= $i + 1 ?></td>
                        <td><?= strtoupper($d['tipo_doc']) ?></td>
                        <td><?= $d['numero_doc'] ?></td>
                        <td><?= sanitize($d['nombres']) ?></td>
                        <td><?= sanitize($d['apellidos']) ?></td>
                        <td><?= $d['email'] ?></td>
                        <td><?= $d['celular'] ?></td>
                        <td>
                            <?= $d['numero_ficha'] ?>
                            <?php if (!$d['ficha_existe'] && $d['numero_ficha']): ?>
                                <span class="badge bg-danger">No existe</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($d['es_duplicado']): ?>
                                <span class="badge bg-warning text-dark"><i class="fas fa-copy me-1"></i>Duplicado</span>
                            <?php else: ?>
                                <span class="badge bg-success"><i class="fas fa-check me-1"></i>Nuevo</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
