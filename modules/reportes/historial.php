<?php
/**
 * Módulo Reportes - Historial Individual con Timeline
 */

require_once __DIR__ . '/../../includes/headers.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole(['admin', 'instructor', 'coordinador']);

$db = getDB();
$filtro_aprendiz = $_GET['aprendiz'] ?? '';
$filtro_tipo = $_GET['tipo'] ?? '';

$aprendiz = null;
$historial = [];

if ($filtro_aprendiz) {
    $aprendiz = get_aprendiz_completo($filtro_aprendiz);
    if ($aprendiz) {
        $historial = get_historial_aprendiz($filtro_aprendiz);
        if ($filtro_tipo) {
            $historial = array_filter($historial, function($h) use ($filtro_tipo) {
                if ($filtro_tipo === 'llamados') return $h['tipo_evento'] === 'llamado';
                if ($filtro_tipo === 'planes') return $h['tipo_evento'] === 'plan';
                if ($filtro_tipo === 'comite') return $h['tipo_evento'] === 'caso';
                return true;
            });
        }
    }
}

$titulo_pagina = 'Historial del Aprendiz';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0"><i class="fas fa-stream me-2"></i>Historial del Aprendiz</h4>
    <?php if ($aprendiz): ?>
    <div>
        <button class="btn btn-outline-success btn-sm" onclick="exportarReporte('pdf')">
            <i class="fas fa-file-pdf me-1"></i>Exportar PDF
        </button>
        <button class="btn btn-outline-primary btn-sm" onclick="exportarReporte('csv')">
            <i class="fas fa-file-excel me-1"></i>Exportar CSV
        </button>
    </div>
    <?php endif; ?>
</div>

<!-- Buscador -->
<div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-3">
            <div class="col-md-5">
                <label class="form-label">Buscar Aprendiz</label>
                <div class="position-relative">
                    <input type="text" class="form-control" id="busqueda_aprendiz" placeholder="Nombre o documento..."
                           value="<?= $aprendiz ? sanitize($aprendiz['nombres'] . ' ' . $aprendiz['apellidos'] . ' (' . $aprendiz['numero_doc'] . ')') : '' ?>">
                    <div id="resultados_busqueda" class="list-group position-absolute w-100" style="z-index: 1000; display:none;"></div>
                </div>
                <input type="hidden" name="aprendiz" id="id_aprendiz" value="<?= $filtro_aprendiz ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label">Filtrar por</label>
                <select class="form-select" name="tipo">
                    <option value="">Todos los eventos</option>
                    <option value="llamados" <?= $filtro_tipo === 'llamados' ? 'selected' : '' ?>>Solo Llamados</option>
                    <option value="planes" <?= $filtro_tipo === 'planes' ? 'selected' : '' ?>>Solo Planes</option>
                    <option value="comite" <?= $filtro_tipo === 'comite' ? 'selected' : '' ?>>Solo Casos Comité</option>
                </select>
            </div>
            <div class="col-md-2 d-flex align-items-end">
                <button type="submit" class="btn btn-sena w-100"><i class="fas fa-search me-1"></i>Buscar</button>
            </div>
        </form>
    </div>
</div>

<?php if ($aprendiz): ?>
<div class="row">
    <!-- Resumen -->
    <div class="col-lg-4 mb-4">
        <div class="card">
            <div class="card-header">
                <h6 class="mb-0"><i class="fas fa-id-card me-2"></i>Datos del Aprendiz</h6>
            </div>
            <div class="card-body">
                <p class="mb-1"><strong><?= sanitize($aprendiz['nombres'] . ' ' . $aprendiz['apellidos']) ?></strong></p>
                <p class="small text-muted mb-1"><?= formato_documento($aprendiz['tipo_doc'], $aprendiz['numero_doc']) ?></p>
                <p class="small text-muted mb-1">Ficha: <span class="badge bg-info"><?= $aprendiz['numero_ficha'] ?></span></p>
                <p class="small text-muted mb-0"><?= $aprendiz['programa'] ?></p>
            </div>
        </div>

        <div class="card mt-3">
            <div class="card-header">
                <h6 class="mb-0"><i class="fas fa-chart-bar me-2"></i>Resumen</h6>
            </div>
            <div class="card-body">
                <?php
                $lal = contar_llamados($aprendiz['id'], 'academico', 'lectiva');
                $lap = contar_llamados($aprendiz['id'], 'academico', 'productiva');
                $ld = contar_llamados($aprendiz['id'], 'disciplinario');
                $planes = $db->prepare("SELECT COUNT(*) FROM planes_mejoramiento WHERE id_aprendiz = ?");
                $planes->execute([$aprendiz['id']]);
                $total_planes = $planes->fetchColumn();
                $casos = $db->prepare("SELECT COUNT(*) FROM casos_comite WHERE id_aprendiz = ?");
                $casos->execute([$aprendiz['id']]);
                $total_casos = $casos->fetchColumn();
                ?>
                <table class="table table-sm table-borderless mb-0">
                    <tr><td>Llamados Acad. Lectiva</td><td class="text-end"><strong><?= $lal ?>/2</strong></td></tr>
                    <tr><td>Llamados Acad. Productiva</td><td class="text-end"><strong><?= $lap ?>/2</strong></td></tr>
                    <tr><td>Llamados Disciplinarios</td><td class="text-end"><strong><?= $ld ?>/2</strong></td></tr>
                    <tr><td>Planes de Mejoramiento</td><td class="text-end"><strong><?= $total_planes ?></strong></td></tr>
                    <tr><td>Casos en Comité</td><td class="text-end"><strong><?= $total_casos ?></strong></td></tr>
                </table>
            </div>
        </div>
    </div>

    <!-- Timeline -->
    <div class="col-lg-8 mb-4">
        <div class="card">
            <div class="card-header">
                <h6 class="mb-0"><i class="fas fa-stream me-2"></i>Línea de Tiempo Completa</h6>
            </div>
            <div class="card-body">
                <?php if (empty($historial)): ?>
                    <div class="text-center py-4 text-muted">
                        <i class="fas fa-inbox fa-2x mb-2"></i>
                        <p>No hay eventos registrados para este aprendiz.</p>
                    </div>
                <?php else: ?>
                    <div class="timeline">
                        <?php foreach ($historial as $evento): ?>
                            <?php if ($evento['tipo_evento'] === 'llamado'): ?>
                            <div class="timeline-item llamado">
                                <div class="timeline-date">
                                    <i class="fas fa-calendar me-1"></i><?= formato_fecha_hora($evento['fecha_registro']) ?>
                                    <span class="badge <?= $evento['tipo'] === 'academico' ? 'bg-info' : 'bg-warning text-dark' ?> ms-2"><?= ucfirst($evento['tipo']) ?></span>
                                </div>
                                <h6 class="mb-1">Llamado de Atención #<?= $evento['numero_llamado'] ?> - <?= ucfirst($evento['etapa']) ?></h6>
                                <p class="mb-1"><?= nl2br(sanitize($evento['descripcion_hechos'])) ?></p>
                                <small class="text-muted"><i class="fas fa-user me-1"></i><?= sanitize($evento['instructor_nombre']) ?></small>
                            </div>
                            <?php elseif ($evento['tipo_evento'] === 'plan'): ?>
                            <div class="timeline-item plan <?= $evento['estado'] ?>">
                                <div class="timeline-date">
                                    <i class="fas fa-calendar me-1"></i><?= formato_fecha_hora($evento['created_at']) ?>
                                    <span class="badge <?= clase_badge_estado($evento['estado']) ?> ms-2"><?= formato_estado_plan($evento['estado']) ?></span>
                                </div>
                                <h6 class="mb-1">Plan de Mejoramiento #<?= $evento['numero_plan'] ?></h6>
                                <p class="mb-1"><?= nl2br(sanitize($evento['resultados_aprendizaje'])) ?></p>
                                <small class="text-muted">
                                    <i class="fas fa-clock me-1"></i>Límite: <?= formato_fecha($evento['fecha_limite']) ?>
                                </small>
                            </div>
                            <?php elseif ($evento['tipo_evento'] === 'caso'): ?>
                            <div class="timeline-item caso">
                                <div class="timeline-date">
                                    <i class="fas fa-calendar me-1"></i><?= formato_fecha_hora($evento['fecha_remision']) ?>
                                    <span class="badge <?= clase_badge_estado($evento['estado']) ?> ms-2"><?= ucfirst($evento['estado']) ?></span>
                                </div>
                                <h6 class="mb-1">Caso <?= ucfirst($evento['tipo_caso']) ?> - Comité</h6>
                                <p class="mb-1"><?= nl2br(sanitize($evento['motivo'])) ?></p>
                            </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php else: ?>
<div class="card">
    <div class="card-body text-center py-5">
        <i class="fas fa-search fa-3x text-muted mb-3"></i>
        <h5>Busque un aprendiz para ver su historial</h5>
        <p class="text-muted">Escriba el nombre o número de documento del aprendiz en el buscador.</p>
    </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
