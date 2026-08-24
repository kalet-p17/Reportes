<?php
/**
 * Dashboard Principal
 * Panel con estadísticas y alertas
 */

require_once __DIR__ . '/../../includes/headers.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole(['admin', 'instructor', 'coordinador']);

$usuario = getUsuarioActual();
$db = getDB();

// Verificar planes vencidos al cargar dashboard
verificar_planes_vencidos();

// Estadísticas
if (isAdmin()) {
    // Admin ve todo
    $total_aprendices = $db->query("SELECT COUNT(*) FROM aprendices WHERE estadoactivo = 1")->fetchColumn();
    $total_llamados = $db->query("SELECT COUNT(*) FROM llamados_atencion")->fetchColumn();
    $planes_activos = $db->query("SELECT COUNT(*) FROM planes_mejoramiento WHERE estado = 'en_curso'")->fetchColumn();
    $casos_pendientes = $db->query("SELECT COUNT(*) FROM casos_comite WHERE estado = 'pendiente'")->fetchColumn();
    $aprendices_riesgo = get_aprendices_en_riesgo();
} elseif (isInstructor()) {
    // Instructor ve solo sus fichas
    $fichas = getFichasInstructor();
    $ids_fichas = array_column($fichas, 'id');
    $placeholders = $ids_fichas ? implode(',', array_fill(0, count($ids_fichas), '?')) : '0';

    $stmt = $db->prepare("SELECT COUNT(*) FROM aprendices WHERE id_ficha IN ({$placeholders}) AND estadoactivo = 1");
    $stmt->execute($ids_fichas);
    $total_aprendices = $stmt->fetchColumn();

    $stmt = $db->prepare("SELECT COUNT(*) FROM llamados_atencion l JOIN aprendices a ON l.id_aprendiz = a.id WHERE a.id_ficha IN ({$placeholders})");
    $stmt->execute($ids_fichas);
    $total_llamados = $stmt->fetchColumn();

    $stmt = $db->prepare("SELECT COUNT(*) FROM planes_mejoramiento pm JOIN aprendices a ON pm.id_aprendiz = a.id WHERE a.id_ficha IN ({$placeholders}) AND pm.estado = 'en_curso'");
    $stmt->execute($ids_fichas);
    $planes_activos = $stmt->fetchColumn();

    $stmt = $db->prepare("SELECT COUNT(*) FROM casos_comite cc JOIN aprendices a ON cc.id_aprendiz = a.id WHERE a.id_ficha IN ({$placeholders}) AND cc.estado = 'pendiente'");
    $stmt->execute($ids_fichas);
    $casos_pendientes = $stmt->fetchColumn();

    $aprendices_riesgo = get_aprendices_en_riesgo();
    // Filtrar por fichas del instructor
    $aprendices_riesgo = array_filter($aprendices_riesgo, function($a) use ($ids_fichas) {
        return in_array($a['id_ficha'] ?? 0, $ids_fichas);
    });
} else {
    // Coordinador ve casos pendientes
    $total_aprendices = $db->query("SELECT COUNT(*) FROM aprendices WHERE estadoactivo = 1")->fetchColumn();
    $total_llamados = $db->query("SELECT COUNT(*) FROM llamados_atencion")->fetchColumn();
    $planes_activos = $db->query("SELECT COUNT(*) FROM planes_mejoramiento WHERE estado = 'en_curso'")->fetchColumn();
    $casos_pendientes = $db->query("SELECT COUNT(*) FROM casos_comite WHERE estado = 'pendiente'")->fetchColumn();
    $aprendices_riesgo = [];
}

// Últimos llamados
if (isAdmin() || isCoordinador()) {
    $stmt = $stmt = $db->query("
        SELECT l.*, a.nombres, a.apellidos, a.numero_doc, a.tipo_doc, f.numero_ficha,
               u.nombre as instructor_nombre
        FROM llamados_atencion l
        JOIN aprendices a ON l.id_aprendiz = a.id
        JOIN fichas f ON a.id_ficha = f.id
        JOIN usuarios u ON l.id_instructor = u.id
        ORDER BY l.fecha_registro DESC LIMIT 10
    ");
} else {
    $stmt = $db->prepare("
        SELECT l.*, a.nombres, a.apellidos, a.numero_doc, a.tipo_doc, f.numero_ficha,
               u.nombre as instructor_nombre
        FROM llamados_atencion l
        JOIN aprendices a ON l.id_aprendiz = a.id
        JOIN fichas f ON a.id_ficha = f.id
        JOIN usuarios u ON l.id_instructor = u.id
        WHERE a.id_ficha IN ({$placeholders})
        ORDER BY l.fecha_registro DESC LIMIT 10
    ");
    $stmt->execute($ids_fichas ?? []);
}
$ultimos_llamados = $stmt->fetchAll();

$titulo_pagina = 'Dashboard';
?>
<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0"><i class="fas fa-tachometer-alt me-2"></i>Dashboard</h4>
    <span class="text-muted"><?= date('d/m/Y') ?></span>
</div>

<!-- Estadísticas -->
<div class="row mb-4">
    <div class="col-md-3 mb-3">
        <div class="stat-card stat-green">
            <div class="stat-number"><?= $total_aprendices ?></div>
            <div class="stat-label">Aprendices Activos</div>
            <i class="fas fa-user-graduate"></i>
        </div>
    </div>
    <div class="col-md-3 mb-3">
        <div class="stat-card stat-blue">
            <div class="stat-number"><?= $total_llamados ?></div>
            <div class="stat-label">Llamados Registrados</div>
            <i class="fas fa-exclamation-triangle"></i>
        </div>
    </div>
    <div class="col-md-3 mb-3">
        <div class="stat-card stat-orange">
            <div class="stat-number"><?= $planes_activos ?></div>
            <div class="stat-label">Planes Activos</div>
            <i class="fas fa-clipboard-list"></i>
        </div>
    </div>
    <div class="col-md-3 mb-3">
        <div class="stat-card stat-red">
            <div class="stat-number"><?= $casos_pendientes ?></div>
            <div class="stat-label">Casos Pendientes Comité</div>
            <i class="fas fa-gavel"></i>
        </div>
    </div>
</div>

<div class="row">
    <!-- Aprendices en Riesgo -->
    <div class="col-lg-8 mb-4">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h6 class="mb-0"><i class="fas fa-exclamation-circle text-danger me-2"></i>Aprendices en Riesgo</h6>
                <?php if (isAdmin() || isInstructor()): ?>
                <a href="<?= BASE_URL ?>/modules/reportes/consolidado.php" class="btn btn-sm btn-outline-sena">
                    <i class="fas fa-eye me-1"></i>Ver Todos
                </a>
                <?php endif; ?>
            </div>
            <div class="card-body p-0">
                <?php if (empty($aprendices_riesgo)): ?>
                    <div class="text-center py-4 text-muted">
                        <i class="fas fa-check-circle fa-2x mb-2 text-success"></i>
                        <p>No hay aprendices en riesgo actualmente.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Aprendiz</th>
                                    <th>Ficha</th>
                                    <th>Acad. Lec.</th>
                                    <th>Acad. Pro.</th>
                                    <th>Disc.</th>
                                    <th>Planes Venc.</th>
                                    <th>Acción</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach (array_slice($aprendices_riesgo, 0, 10) as $ap): ?>
                                <tr>
                                    <td>
                                        <strong><?= sanitize($ap['apellidos'] . ' ' . $ap['nombres']) ?></strong><br>
                                        <small class="text-muted"><?= formato_documento($ap['tipo_doc'], $ap['numero_doc']) ?></small>
                                    </td>
                                    <td><?= $ap['numero_ficha'] ?></td>
                                    <td>
                                        <?php if ($ap['llamados_acad_lectiva'] >= 2): ?>
                                            <span class="badge bg-danger"><?= $ap['llamados_acad_lectiva'] ?>/2</span>
                                        <?php elseif ($ap['llamados_acad_lectiva'] > 0): ?>
                                            <span class="badge bg-warning text-dark"><?= $ap['llamados_acad_lectiva'] ?>/2</span>
                                        <?php else: ?>
                                            <span class="badge bg-light text-dark">0/2</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($ap['llamados_acad_productiva'] >= 2): ?>
                                            <span class="badge bg-danger"><?= $ap['llamados_acad_productiva'] ?>/2</span>
                                        <?php elseif ($ap['llamados_acad_productiva'] > 0): ?>
                                            <span class="badge bg-warning text-dark"><?= $ap['llamados_acad_productiva'] ?>/2</span>
                                        <?php else: ?>
                                            <span class="badge bg-light text-dark">0/2</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($ap['llamados_disc'] >= 2): ?>
                                            <span class="badge bg-danger"><?= $ap['llamados_disc'] ?>/2</span>
                                        <?php elseif ($ap['llamados_disc'] > 0): ?>
                                            <span class="badge bg-warning text-dark"><?= $ap['llamados_disc'] ?>/2</span>
                                        <?php else: ?>
                                            <span class="badge bg-light text-dark">0/2</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($ap['planes_vencidos'] > 0): ?>
                                            <span class="badge bg-danger"><?= $ap['planes_vencidos'] ?></span>
                                        <?php else: ?>
                                            <span class="badge bg-light text-dark">0</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <a href="<?= BASE_URL ?>/modules/aprendices/ver.php?id=<?= $ap['id'] ?>" class="btn btn-sm btn-outline-primary" title="Ver ficha">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Últimos Llamados -->
    <div class="col-lg-4 mb-4">
        <div class="card">
            <div class="card-header">
                <h6 class="mb-0"><i class="fas fa-history me-2"></i>Últimos Llamados</h6>
            </div>
            <div class="card-body p-0">
                <?php if (empty($ultimos_llamados)): ?>
                    <div class="text-center py-4 text-muted">
                        <i class="fas fa-inbox fa-2x mb-2"></i>
                        <p>No hay llamados registrados.</p>
                    </div>
                <?php else: ?>
                    <div class="list-group list-group-flush" style="max-height: 400px; overflow-y: auto;">
                        <?php foreach ($ultimos_llamados as $ll): ?>
                        <a href="<?= BASE_URL ?>/modules/llamados/ver.php?id=<?= $ll['id'] ?>" class="list-group-item list-group-item-action">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <strong class="text-dark"><?= sanitize($ll['apellidos'] . ' ' . $ll['nombres']) ?></strong>
                                    <br>
                                    <small>
                                        <span class="badge <?= $ll['tipo'] === 'academico' ? 'bg-info' : 'bg-warning text-dark' ?>">
                                            <?= ucfirst($ll['tipo']) ?>
                                        </span>
                                        <?= ucfirst($ll['etapa']) ?> - #<?= $ll['numero_llamado'] ?>
                                    </small>
                                </div>
                                <small class="text-muted"><?= formato_fecha($ll['fecha_registro']) ?></small>
                            </div>
                        </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
