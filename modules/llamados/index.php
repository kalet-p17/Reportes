<?php
/**
 * Módulo Llamados - Listado
 */

require_once __DIR__ . '/../../includes/headers.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole(['admin', 'instructor', 'coordinador']);

$db = getDB();

// Filtros
$filtro_tipo = $_GET['tipo'] ?? '';
$filtro_etapa = $_GET['etapa'] ?? '';
$filtro_busqueda = $_GET['busqueda'] ?? '';
$filtro_fecha_desde = $_GET['fecha_desde'] ?? '';
$filtro_fecha_hasta = $_GET['fecha_hasta'] ?? '';

$where = [];
$params = [];

if ($filtro_tipo) {
    $where[] = "l.tipo = ?";
    $params[] = $filtro_tipo;
}
if ($filtro_etapa) {
    $where[] = "l.etapa = ?";
    $params[] = $filtro_etapa;
}
if ($filtro_busqueda) {
    $where[] = "(a.nombres LIKE ? OR a.apellidos LIKE ? OR a.numero_doc LIKE ?)";
    $busqueda = "%{$filtro_busqueda}%";
    $params = array_merge($params, [$busqueda, $busqueda, $busqueda]);
}
if ($filtro_fecha_desde) {
    $where[] = "l.fecha_hechos >= ?";
    $params[] = $filtro_fecha_desde;
}
if ($filtro_fecha_hasta) {
    $where[] = "l.fecha_hechos <= ?";
    $params[] = $filtro_fecha_hasta;
}

// Si es instructor, filtrar por sus fichas
if (isInstructor()) {
    $fichas = getFichasInstructor();
    $ids = array_column($fichas, 'id');
    if (!empty($ids)) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $where[] = "a.id_ficha IN ({$placeholders})";
        $params = array_merge($params, $ids);
    } else {
        $where[] = "1 = 0";
    }
}

$where_sql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $db->prepare("
    SELECT l.*, a.nombres, a.apellidos, a.numero_doc, a.tipo_doc, f.numero_ficha,
           u.nombre as instructor_nombre
    FROM llamados_atencion l
    JOIN aprendices a ON l.id_aprendiz = a.id
    JOIN fichas f ON a.id_ficha = f.id
    JOIN usuarios u ON l.id_instructor = u.id
    {$where_sql}
    ORDER BY l.fecha_registro DESC
");
$stmt->execute($params);
$llamados = $stmt->fetchAll();

$titulo_pagina = 'Llamados de Atención';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0"><i class="fas fa-exclamation-triangle me-2"></i>Llamados de Atención</h4>
    <?php if (isAdmin() || isInstructor()): ?>
    <a href="<?= BASE_URL ?>/modules/llamados/registrar.php" class="btn btn-sena">
        <i class="fas fa-plus me-1"></i>Nuevo Llamado
    </a>
    <?php endif; ?>
</div>

<!-- Filtros -->
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-3">
            <div class="col-md-2">
                <label class="form-label">Buscar</label>
                <input type="text" class="form-control" name="busqueda" placeholder="Aprendiz..."
                       value="<?= sanitize($filtro_busqueda) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label">Tipo</label>
                <select class="form-select" name="tipo">
                    <option value="">Todos</option>
                    <option value="academico" <?= $filtro_tipo === 'academico' ? 'selected' : '' ?>>Académico</option>
                    <option value="disciplinario" <?= $filtro_tipo === 'disciplinario' ? 'selected' : '' ?>>Disciplinario</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Etapa</label>
                <select class="form-select" name="etapa">
                    <option value="">Todas</option>
                    <option value="lectiva" <?= $filtro_etapa === 'lectiva' ? 'selected' : '' ?>>Lectiva</option>
                    <option value="productiva" <?= $filtro_etapa === 'productiva' ? 'selected' : '' ?>>Productiva</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Desde</label>
                <input type="date" class="form-control" name="fecha_desde" value="<?= $filtro_fecha_desde ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label">Hasta</label>
                <input type="date" class="form-control" name="fecha_hasta" value="<?= $filtro_fecha_hasta ?>">
            </div>
            <div class="col-md-2 d-flex align-items-end">
                <button type="submit" class="btn btn-sena me-2"><i class="fas fa-search"></i></button>
                <a href="<?= BASE_URL ?>/modules/llamados/index.php" class="btn btn-outline-secondary"><i class="fas fa-times"></i></a>
            </div>
        </form>
    </div>
</div>

<!-- Tabla de llamados -->
<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover datatable">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Fecha</th>
                        <th>Aprendiz</th>
                        <th>Ficha</th>
                        <th>Tipo</th>
                        <th>Etapa</th>
                        <th>Nº Llamado</th>
                        <th>Instructor</th>
                        <th>Evidencia</th>
                        <th>Acción</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($llamados as $i => $l): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><?= formato_fecha($l['fecha_hechos'] ?? $l['fecha_registro']) ?></td>
                        <td>
                            <strong><?= sanitize($l['apellidos'] . ' ' . $l['nombres']) ?></strong><br>
                            <small class="text-muted"><?= formato_documento($l['tipo_doc'], $l['numero_doc']) ?></small>
                        </td>
                        <td><span class="badge bg-info"><?= $l['numero_ficha'] ?></span></td>
                        <td>
                            <span class="badge <?= $l['tipo'] === 'academico' ? 'bg-primary' : 'bg-warning text-dark' ?>">
                                <?= ucfirst($l['tipo']) ?>
                            </span>
                        </td>
                        <td><?= ucfirst($l['etapa']) ?></td>
                        <td><strong>#<?= $l['numero_llamado'] ?></strong></td>
                        <td><small><?= sanitize($l['instructor_nombre']) ?></small></td>
                        <td>
                            <?php if ($l['evidencia_archivo']): ?>
                                <a href="<?= BASE_URL ?>/uploads/evidencias/<?= $l['evidencia_archivo'] ?>" target="_blank" class="btn btn-sm btn-outline-info" title="<?= $l['evidencia_nombre_original'] ?>">
                                    <i class="fas fa-paperclip"></i>
                                </a>
                            <?php else: ?>
                                <span class="text-muted">-</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <a href="<?= BASE_URL ?>/modules/llamados/ver.php?id=<?= $l['id'] ?>" class="btn btn-sm btn-outline-primary">
                                <i class="fas fa-eye"></i>
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
