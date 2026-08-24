<?php
/**
 * Módulo Reportes - Consolidado Filtrable
 */

require_once __DIR__ . '/../../includes/headers.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole(['admin', 'instructor', 'coordinador']);

$db = getDB();

// Filtros
$filtro_programa = $_GET['programa'] ?? '';
$filtro_ficha = $_GET['ficha'] ?? '';
$filtro_tipo = $_GET['tipo'] ?? '';
$filtro_estado_riesgo = $_GET['riesgo'] ?? '';

$where = ["a.estadoactivo = 1"];
$params = [];

if ($filtro_programa) {
    $where[] = "p.id = ?";
    $params[] = $filtro_programa;
}
if ($filtro_ficha) {
    $where[] = "f.id = ?";
    $params[] = $filtro_ficha;
}

if (isInstructor()) {
    $fichas_inst = getFichasInstructor();
    $ids = array_column($fichas_inst, 'id');
    if (!empty($ids)) {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $where[] = "f.id IN ({$ph})";
        $params = array_merge($params, $ids);
    } else {
        $where[] = "1 = 0";
    }
}

$where_sql = implode(' AND ', $where);

$stmt = $db->prepare("
    SELECT a.id, a.tipo_doc, a.numero_doc, a.nombres, a.apellidos,
           f.numero_ficha, p.nombre as programa,
           (SELECT COUNT(*) FROM llamados_atencion WHERE id_aprendiz = a.id AND tipo = 'academico' AND etapa = 'lectiva') as ll_acad_lec,
           (SELECT COUNT(*) FROM llamados_atencion WHERE id_aprendiz = a.id AND tipo = 'academico' AND etapa = 'productiva') as ll_acad_pro,
           (SELECT COUNT(*) FROM llamados_atencion WHERE id_aprendiz = a.id AND tipo = 'disciplinario') as ll_disc,
           (SELECT COUNT(*) FROM planes_mejoramiento WHERE id_aprendiz = a.id AND estado = 'en_curso') as planes_activos,
           (SELECT COUNT(*) FROM planes_mejoramiento WHERE id_aprendiz = a.id AND estado = 'no_superado') as planes_no_superados,
           (SELECT COUNT(*) FROM casos_comite WHERE id_aprendiz = a.id AND estado = 'pendiente') as casos_pendientes
    FROM aprendices a
    JOIN fichas f ON a.id_ficha = f.id
    JOIN programas p ON f.id_programa = p.id
    WHERE {$where_sql}
    ORDER BY a.apellidos, a.nombres
");
$stmt->execute($params);
$aprendices = $stmt->fetchAll();

// Filtrar por estado de riesgo
if ($filtro_estado_riesgo === 'riesgo') {
    $aprendices = array_filter($aprendices, function($a) {
        return $a['ll_acad_lec'] >= 2 || $a['ll_acad_pro'] >= 2 || $a['ll_disc'] >= 2 || $a['planes_no_superados'] > 0 || $a['casos_pendientes'] > 0;
    });
} elseif ($filtro_estado_riesgo === 'limpio') {
    $aprendices = array_filter($aprendices, function($a) {
        return $a['ll_acad_lec'] < 2 && $a['ll_acad_pro'] < 2 && $a['ll_disc'] < 2 && $a['planes_no_superados'] === 0 && $a['casos_pendientes'] === 0;
    });
}

$all_programas = $db->query("SELECT id, nombre FROM programas WHERE activo = 1 ORDER BY nombre")->fetchAll();
$all_fichas = $db->query("SELECT id, numero_ficha FROM fichas WHERE activo = 1 ORDER BY numero_ficha")->fetchAll();

$titulo_pagina = 'Reporte Consolidado';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0"><i class="fas fa-chart-bar me-2"></i>Reporte Consolidado</h4>
    <div>
        <button class="btn btn-outline-success btn-sm" onclick="exportarConsolidado('pdf')">
            <i class="fas fa-file-pdf me-1"></i>PDF
        </button>
        <button class="btn btn-outline-primary btn-sm" onclick="exportarConsolidado('csv')">
            <i class="fas fa-file-excel me-1"></i>CSV
        </button>
    </div>
</div>

<!-- Filtros -->
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-3">
            <div class="col-md-2">
                <label class="form-label">Programa</label>
                <select class="form-select" name="programa">
                    <option value="">Todos</option>
                    <?php foreach ($all_programas as $p): ?>
                        <option value="<?= $p['id'] ?>" <?= $filtro_programa == $p['id'] ? 'selected' : '' ?>><?= $p['nombre'] ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Ficha</label>
                <select class="form-select" name="ficha">
                    <option value="">Todas</option>
                    <?php foreach ($all_fichas as $f): ?>
                        <option value="<?= $f['id'] ?>" <?= $filtro_ficha == $f['id'] ? 'selected' : '' ?>><?= $f['numero_ficha'] ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Estado</label>
                <select class="form-select" name="riesgo">
                    <option value="">Todos</option>
                    <option value="riesgo" <?= $filtro_estado_riesgo === 'riesgo' ? 'selected' : '' ?>>En Riesgo</option>
                    <option value="limpio" <?= $filtro_estado_riesgo === 'limpio' ? 'selected' : '' ?>>Sin Alertas</option>
                </select>
            </div>
            <div class="col-md-6 d-flex align-items-end">
                <button type="submit" class="btn btn-sena me-2"><i class="fas fa-search me-1"></i>Filtrar</button>
                <a href="<?= BASE_URL ?>/modules/reportes/consolidado.php" class="btn btn-outline-secondary"><i class="fas fa-times me-1"></i>Limpiar</a>
                <span class="ms-3 text-muted align-self-center"><?= count($aprendices) ?> aprendiz(es)</span>
            </div>
        </form>
    </div>
</div>

<!-- Tabla consolidada -->
<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-sm table-hover datatable" id="tabla_consolidado">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Documento</th>
                        <th>Nombre</th>
                        <th>Ficha</th>
                        <th>Programa</th>
                        <th>Acad. Lec.</th>
                        <th>Acad. Pro.</th>
                        <th>Disc.</th>
                        <th>Planes</th>
                        <th>Casos</th>
                        <th>Estado</th>
                        <th>Acción</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $i = 1; foreach ($aprendices as $ap): ?>
                    <?php
                    $en_riesgo = $ap['ll_acad_lec'] >= 2 || $ap['ll_acad_pro'] >= 2 || $ap['ll_disc'] >= 2 || $ap['planes_no_superados'] > 0 || $ap['casos_pendientes'] > 0;
                    ?>
                    <tr class="<?= $en_riesgo ? 'table-danger' : '' ?>">
                        <td><?= $i++ ?></td>
                        <td><small><?= strtoupper($ap['tipo_doc']) ?> <?= $ap['numero_doc'] ?></small></td>
                        <td><strong><?= sanitize($ap['apellidos'] . ' ' . $ap['nombres']) ?></strong></td>
                        <td><span class="badge bg-info"><?= $ap['numero_ficha'] ?></span></td>
                        <td><small><?= $ap['programa'] ?></small></td>
                        <td>
                            <?php if ($ap['ll_acad_lec'] >= 2): ?>
                                <span class="badge bg-danger"><?= $ap['ll_acad_lec'] ?>/2</span>
                            <?php elseif ($ap['ll_acad_lec'] > 0): ?>
                                <span class="badge bg-warning text-dark"><?= $ap['ll_acad_lec'] ?>/2</span>
                            <?php else: ?>
                                <span class="badge bg-light text-dark">0/2</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($ap['ll_acad_pro'] >= 2): ?>
                                <span class="badge bg-danger"><?= $ap['ll_acad_pro'] ?>/2</span>
                            <?php elseif ($ap['ll_acad_pro'] > 0): ?>
                                <span class="badge bg-warning text-dark"><?= $ap['ll_acad_pro'] ?>/2</span>
                            <?php else: ?>
                                <span class="badge bg-light text-dark">0/2</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($ap['ll_disc'] >= 2): ?>
                                <span class="badge bg-danger"><?= $ap['ll_disc'] ?>/2</span>
                            <?php elseif ($ap['ll_disc'] > 0): ?>
                                <span class="badge bg-warning text-dark"><?= $ap['ll_disc'] ?>/2</span>
                            <?php else: ?>
                                <span class="badge bg-light text-dark">0/2</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($ap['planes_no_superados'] > 0): ?>
                                <span class="badge bg-danger"><?= $ap['planes_no_superados'] ?> NS</span>
                            <?php elseif ($ap['planes_activos'] > 0): ?>
                                <span class="badge bg-warning text-dark"><?= $ap['planes_activos'] ?> AC</span>
                            <?php else: ?>
                                <span class="badge bg-light text-dark">0</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($ap['casos_pendientes'] > 0): ?>
                                <span class="badge bg-danger"><?= $ap['casos_pendientes'] ?></span>
                            <?php else: ?>
                                <span class="badge bg-light text-dark">0</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($en_riesgo): ?>
                                <span class="badge bg-danger"><i class="fas fa-exclamation-triangle me-1"></i>Riesgo</span>
                            <?php else: ?>
                                <span class="badge bg-success"><i class="fas fa-check me-1"></i>OK</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <a href="<?= BASE_URL ?>/modules/aprendices/ver.php?id=<?= $ap['id'] ?>" class="btn btn-sm btn-outline-primary">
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

<script>
function exportarConsolidado(formato) {
    const params = new URLSearchParams(window.location.search);
    params.set('exportar', formato);
    window.location.href = '<?= BASE_URL ?>/modules/reportes/exportar.php?' + params.toString();
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
