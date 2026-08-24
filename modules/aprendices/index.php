<?php
/**
 * Módulo Aprendices - Listado
 */

require_once __DIR__ . '/../../includes/headers.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole(['admin', 'instructor', 'coordinador']);

$db = getDB();

// Filtros
$filtro_ficha = $_GET['ficha'] ?? '';
$filtro_programa = $_GET['programa'] ?? '';
$filtro_busqueda = $_GET['busqueda'] ?? '';
$filtro_estado = $_GET['estado'] ?? '1';

// Consulta base
$where = ["a.estadoactivo = ?"];
$params = [$filtro_estado === 'todos' ? '%' : $filtro_estado];

if ($filtro_busqueda) {
    $where[] = "(a.nombres LIKE ? OR a.apellidos LIKE ? OR a.numero_doc LIKE ?)";
    $busqueda = "%{$filtro_busqueda}%";
    $params = array_merge($params, [$busqueda, $busqueda, $busqueda]);
}

if ($filtro_ficha) {
    $where[] = "a.id_ficha = ?";
    $params[] = $filtro_ficha;
}

if ($filtro_programa) {
    $where[] = "p.id = ?";
    $params[] = $filtro_programa;
}

// Si es instructor, filtrar por sus fichas
if (isInstructor()) {
    $fichas_instructor = getFichasInstructor();
    $ids_fichas = array_column($fichas_instructor, 'id');
    if (!empty($ids_fichas)) {
        $placeholders = implode(',', array_fill(0, count($ids_fichas), '?'));
        $where[] = "a.id_ficha IN ({$placeholders})";
        $params = array_merge($params, $ids_fichas);
    } else {
        $where[] = "1 = 0";
    }
}

$where_sql = implode(' AND ', $where);

$stmt = $db->prepare("
    SELECT a.*, f.numero_ficha, p.nombre as programa,
           (SELECT COUNT(*) FROM llamados_atencion WHERE id_aprendiz = a.id AND tipo = 'academico' AND etapa = 'lectiva') as llamados_acad_lec,
           (SELECT COUNT(*) FROM llamados_atencion WHERE id_aprendiz = a.id AND tipo = 'academico' AND etapa = 'productiva') as llamados_acad_pro,
           (SELECT COUNT(*) FROM llamados_atencion WHERE id_aprendiz = a.id AND tipo = 'disciplinario') as llamados_disc
    FROM aprendices a
    JOIN fichas f ON a.id_ficha = f.id
    JOIN programas p ON f.id_programa = p.id
    WHERE {$where_sql}
    ORDER BY a.apellidos, a.nombres
");
$stmt->execute($params);
$aprendices = $stmt->fetchAll();

// Para filtros
$all_fichas = isAdmin() ? $db->query("SELECT id, numero_ficha FROM fichas WHERE activo = 1 ORDER BY numero_ficha")->fetchAll() : getFichasInstructor();
$all_programas = $db->query("SELECT id, nombre FROM programas WHERE activo = 1 ORDER BY nombre")->fetchAll();

$titulo_pagina = 'Aprendices';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0"><i class="fas fa-user-graduate me-2"></i>Gestión de Aprendices</h4>
    <div>
        <?php if (isAdmin()): ?>
        <a href="<?= BASE_URL ?>/modules/aprendices/importar.php" class="btn btn-sena">
            <i class="fas fa-file-upload me-1"></i>Importar CSV
        </a>
        <?php endif; ?>
    </div>
</div>

<!-- Filtros -->
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-3">
            <div class="col-md-3">
                <label class="form-label">Buscar</label>
                <input type="text" class="form-control" name="busqueda" placeholder="Nombre, apellido o documento..."
                       value="<?= sanitize($filtro_busqueda) ?>">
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
                <label class="form-label">Programa</label>
                <select class="form-select" name="programa">
                    <option value="">Todos</option>
                    <?php foreach ($all_programas as $p): ?>
                        <option value="<?= $p['id'] ?>" <?= $filtro_programa == $p['id'] ? 'selected' : '' ?>><?= $p['nombre'] ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Estado</label>
                <select class="form-select" name="estado">
                    <option value="1" <?= $filtro_estado === '1' ? 'selected' : '' ?>>Activo</option>
                    <option value="0" <?= $filtro_estado === '0' ? 'selected' : '' ?>>Inactivo</option>
                    <option value="todos" <?= $filtro_estado === 'todos' ? 'selected' : '' ?>>Todos</option>
                </select>
            </div>
            <div class="col-md-3 d-flex align-items-end">
                <button type="submit" class="btn btn-sena me-2"><i class="fas fa-search me-1"></i>Filtrar</button>
                <a href="<?= BASE_URL ?>/modules/aprendices/index.php" class="btn btn-outline-secondary"><i class="fas fa-times me-1"></i>Limpiar</a>
            </div>
        </form>
    </div>
</div>

<!-- Tabla de aprendices -->
<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover datatable">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Documento</th>
                        <th>Nombres</th>
                        <th>Apellidos</th>
                        <th>Ficha</th>
                        <th>Programa</th>
                        <th>Contacto</th>
                        <th>Acad. Lec.</th>
                        <th>Acad. Pro.</th>
                        <th>Disc.</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($aprendices as $i => $ap): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><span class="badge bg-secondary"><?= strtoupper($ap['tipo_doc']) ?></span> <?= $ap['numero_doc'] ?></td>
                        <td><?= sanitize($ap['nombres']) ?></td>
                        <td><?= sanitize($ap['apellidos']) ?></td>
                        <td><span class="badge bg-info"><?= $ap['numero_ficha'] ?></span></td>
                        <td><small><?= $ap['programa'] ?></small></td>
                        <td>
                            <small>
                                <?php if ($ap['email']): ?>
                                    <i class="fas fa-envelope me-1"></i><?= $ap['email'] ?><br>
                                <?php endif; ?>
                                <?php if ($ap['celular']): ?>
                                    <i class="fas fa-phone me-1"></i><?= $ap['celular'] ?>
                                <?php endif; ?>
                            </small>
                        </td>
                        <td>
                            <?php if ($ap['llamados_acad_lec'] >= 2): ?>
                                <span class="badge bg-danger"><?= $ap['llamados_acad_lec'] ?>/2</span>
                            <?php elseif ($ap['llamados_acad_lec'] > 0): ?>
                                <span class="badge bg-warning text-dark"><?= $ap['llamados_acad_lec'] ?>/2</span>
                            <?php else: ?>
                                <span class="badge bg-light text-dark">0/2</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($ap['llamados_acad_pro'] >= 2): ?>
                                <span class="badge bg-danger"><?= $ap['llamados_acad_pro'] ?>/2</span>
                            <?php elseif ($ap['llamados_acad_pro'] > 0): ?>
                                <span class="badge bg-warning text-dark"><?= $ap['llamados_acad_pro'] ?>/2</span>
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
                            <div class="btn-group btn-group-sm">
                                <a href="<?= BASE_URL ?>/modules/aprendices/ver.php?id=<?= $ap['id'] ?>" class="btn btn-outline-primary" title="Ver ficha">
                                    <i class="fas fa-eye"></i>
                                </a>
                                <?php if (isAdmin()): ?>
                                <a href="<?= BASE_URL ?>/modules/aprendices/editar.php?id=<?= $ap['id'] ?>" class="btn btn-outline-warning" title="Editar">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <button class="btn btn-outline-danger" title="Eliminar"
                                        onclick="confirmarEliminar('<?= BASE_URL ?>/modules/aprendices/eliminar.php?id=<?= $ap['id'] ?>', '<?= sanitize($ap['nombres'] . ' ' . $ap['apellidos']) ?>')">
                                    <i class="fas fa-trash"></i>
                                </button>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
