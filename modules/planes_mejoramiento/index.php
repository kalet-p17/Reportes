<?php
/**
 * Módulo Planes de Mejoramiento - Listado
 */

require_once __DIR__ . '/../../includes/headers.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole(['admin', 'instructor', 'coordinador']);

$db = getDB();

$filtro_tipo = $_GET['tipo'] ?? '';
$filtro_estado = $_GET['estado'] ?? '';
$filtro_busqueda = $_GET['busqueda'] ?? '';

// Verificar y actualizar planes vencidos
verificar_planes_vencidos();

$where = [];
$params = [];

if ($filtro_tipo) {
    $where[] = "pm.tipo = ?";
    $params[] = $filtro_tipo;
}
if ($filtro_estado) {
    $where[] = "pm.estado = ?";
    $params[] = $filtro_estado;
}
if ($filtro_busqueda) {
    $where[] = "(a.nombres LIKE ? OR a.apellidos LIKE ? OR a.numero_doc LIKE ?)";
    $busqueda = "%{$filtro_busqueda}%";
    $params = array_merge($params, [$busqueda, $busqueda, $busqueda]);
}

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
    SELECT pm.*, a.nombres, a.apellidos, a.numero_doc, a.tipo_doc as a_tipo_doc,
           f.numero_ficha, u.nombre as instructor_nombre
    FROM planes_mejoramiento pm
    JOIN aprendices a ON pm.id_aprendiz = a.id
    JOIN fichas f ON a.id_ficha = f.id
    JOIN usuarios u ON pm.id_instructor_creador = u.id
    {$where_sql}
    ORDER BY pm.created_at DESC
");
$stmt->execute($params);
$planes = $stmt->fetchAll();

$titulo_pagina = 'Planes de Mejoramiento';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0"><i class="fas fa-clipboard-list me-2"></i>Planes de Mejoramiento</h4>
    <?php if (isAdmin() || isInstructor()): ?>
    <a href="<?= BASE_URL ?>/modules/planes_mejoramiento/registrar.php" class="btn btn-sena">
        <i class="fas fa-plus me-1"></i>Nuevo Plan
    </a>
    <?php endif; ?>
</div>

<!-- Filtros -->
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-3">
            <div class="col-md-3">
                <label class="form-label">Buscar</label>
                <input type="text" class="form-control" name="busqueda" placeholder="Aprendiz..." value="<?= sanitize($filtro_busqueda) ?>">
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
                <label class="form-label">Estado</label>
                <select class="form-select" name="estado">
                    <option value="">Todos</option>
                    <option value="en_curso" <?= $filtro_estado === 'en_curso' ? 'selected' : '' ?>>En Curso</option>
                    <option value="superado" <?= $filtro_estado === 'superado' ? 'selected' : '' ?>>Superado</option>
                    <option value="no_superado" <?= $filtro_estado === 'no_superado' ? 'selected' : '' ?>>No Superado</option>
                </select>
            </div>
            <div class="col-md-5 d-flex align-items-end">
                <button type="submit" class="btn btn-sena me-2"><i class="fas fa-search"></i>Filtrar</button>
                <a href="<?= BASE_URL ?>/modules/planes_mejoramiento/index.php" class="btn btn-outline-secondary"><i class="fas fa-times"></i>Limpiar</a>
            </div>
        </form>
    </div>
</div>

<!-- Tabla -->
<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover datatable">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Aprendiz</th>
                        <th>Ficha</th>
                        <th>Tipo</th>
                        <th>Etapa</th>
                        <th>Nº Plan</th>
                        <th>Fecha Inicio</th>
                        <th>Fecha Límite</th>
                        <th>Estado</th>
                        <th>Acción</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($planes as $i => $p): ?>
                    <tr class="<?= $p['estado'] === 'no_superado' ? 'table-danger' : ($p['estado'] === 'en_curso' && strtotime($p['fecha_limite']) < time() ? 'table-warning' : '') ?>">
                        <td><?= $i + 1 ?></td>
                        <td>
                            <strong><?= sanitize($p['apellidos'] . ' ' . $p['nombres']) ?></strong><br>
                            <small class="text-muted"><?= formato_documento($p['a_tipo_doc'], $p['numero_doc']) ?></small>
                        </td>
                        <td><span class="badge bg-info"><?= $p['numero_ficha'] ?></span></td>
                        <td><span class="badge <?= $p['tipo'] === 'academico' ? 'bg-primary' : 'bg-warning text-dark' ?>"><?= ucfirst($p['tipo']) ?></span></td>
                        <td><?= ucfirst($p['etapa']) ?></td>
                        <td><strong>#<?= $p['numero_plan'] ?></strong></td>
                        <td><?= formato_fecha($p['fecha_inicio']) ?></td>
                        <td>
                            <?= formato_fecha($p['fecha_limite']) ?>
                            <?php if ($p['estado'] === 'en_curso' && strtotime($p['fecha_limite']) < time()): ?>
                                <span class="badge bg-danger ms-1">Vencido</span>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge <?= clase_badge_estado($p['estado']) ?>"><?= formato_estado_plan($p['estado']) ?></span></td>
                        <td>
                            <a href="<?= BASE_URL ?>/modules/planes_mejoramiento/ver.php?id=<?= $p['id'] ?>" class="btn btn-sm btn-outline-primary">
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
