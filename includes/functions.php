<?php
/**
 * Funciones de negocio del sistema
 * Registro de Llamados de Atención - SENA
 * Reglamento del Aprendiz - Acuerdo 009 de 2024
 */

require_once __DIR__ . '/../config/db.php';

// =====================================================
// CONTEO DE LLAMADOS
// =====================================================

/**
 * Cuenta los llamados de atención de un aprendiz por tipo y etapa.
 * - Académico: por etapa (lectiva/productiva) dentro de una fase
 * - Disciplinario: en TODO el programa (sin filtro de etapa)
 */
function contar_llamados($id_aprendiz, $tipo, $etapa = null) {
    $db = getDB();

    if ($tipo === 'academico') {
        // Contar por etapa específica
        if ($etapa === null) return 0;
        $stmt = $db->prepare("
            SELECT COUNT(*) FROM llamados_atencion
            WHERE id_aprendiz = ? AND tipo = 'academico' AND etapa = ?
        ");
        $stmt->execute([$id_aprendiz, $etapa]);
    } else {
        // Disciplinario: contar en TODO el programa (sin filtro etapa)
        $stmt = $db->prepare("
            SELECT COUNT(*) FROM llamados_atencion
            WHERE id_aprendiz = ? AND tipo = 'disciplinario'
        ");
        $stmt->execute([$id_aprendiz]);
    }

    return (int) $stmt->fetchColumn();
}

/**
 * Verifica si un aprendiz puede registrar un llamado del tipo indicado.
 * Retorna: ['permitido' | 'segundo_llamado' | 'bloqueado', mensaje]
 */
function puede_registrar_llamado($id_aprendiz, $tipo, $etapa) {
    $count = contar_llamados($id_aprendiz, $tipo, $etapa);

    if ($tipo === 'academico') {
        $max = MAX_LLAMADOS_ACADEMICOS_POR_ETAPA;
    } else {
        $max = MAX_LLAMADOS_DISCIPLINARIOS_TOTAL;
    }

    if ($count >= $max) {
        return [
            'status' => 'bloqueado',
            'mensaje' => "El aprendiz ya tiene {$max} llamados de atención {$tipo}. Debe crear un Plan de Mejoramiento.",
            'count' => $count
        ];
    }

    if ($count === $max - 1) {
        $campo = $tipo === 'academico' ? 'orientaciones académicas' : 'recomendaciones de mejoramiento';
        return [
            'status' => 'segundo_llamado',
            'mensaje' => "Este será el 2º llamado {$tipo}. El campo '{$campo}' es obligatorio.",
            'count' => $count + 1
        ];
    }

    return [
        'status' => 'permitido',
        'mensaje' => '',
        'count' => $count + 1
    ];
}

// =====================================================
// PLANES DE MEJORAMIENTO
// =====================================================

/**
 * Cuenta los planes de mejoramiento de un aprendiz por tipo y etapa.
 */
function contar_planes($id_aprendiz, $tipo, $etapa = null) {
    $db = getDB();

    if ($tipo === 'academico') {
        if ($etapa === null) return 0;
        $stmt = $db->prepare("
            SELECT COUNT(*) FROM planes_mejoramiento
            WHERE id_aprendiz = ? AND tipo = 'academico' AND etapa = ?
        ");
        $stmt->execute([$id_aprendiz, $etapa]);
    } else {
        if ($etapa === null) return 0;
        $stmt = $db->prepare("
            SELECT COUNT(*) FROM planes_mejoramiento
            WHERE id_aprendiz = ? AND tipo = 'disciplinario' AND etapa = ?
        ");
        $stmt->execute([$id_aprendiz, $etapa]);
    }

    return (int) $stmt->fetchColumn();
}

/**
 * Verifica si se puede crear un plan de mejoramiento.
 */
function puede_crear_plan($id_aprendiz, $tipo, $etapa) {
    $llamados = contar_llamados($id_aprendiz, $tipo, $etapa);

    if ($tipo === 'academico') {
        $max_llamados = MAX_LLAMADOS_ACADEMICOS_POR_ETAPA;
        $max_planes = MAX_PLANS_ACADEMICOS_POR_ETAPA;
    } else {
        $max_llamados = MAX_LLAMADOS_DISCIPLINARIOS_TOTAL;
        if ($etapa === 'lectiva') {
            $max_planes = MAX_PLANS_DISCIPLINARIOS_LECTIVA;
        } else {
            $max_planes = MAX_PLANS_DISCIPLINARIOS_PRODUCTIVA;
        }
    }

    if ($llamados < $max_llamados) {
        return [
            'permitido' => false,
            'mensaje' => "El aprendiz aún tiene llamados disponibles ({$llamados}/{$max_llamados}). Agote los llamados primero."
        ];
    }

    $planes = contar_planes($id_aprendiz, $tipo, $etapa);
    if ($planes >= $max_planes) {
        return [
            'permitido' => false,
            'mensaje' => "El aprendiz ya tiene {$max_planes} plan(es) de mejoramiento {$tipo} en esta etapa. Debe remitir el caso al Comité de Evaluación."
        ];
    }

    return [
        'permitido' => true,
        'mensaje' => ''
    ];
}

/**
 * Verifica si el aprendiz tiene planes vencidos y actualiza su estado.
 */
function verificar_planes_vencidos() {
    $db = getDB();
    $stmt = $db->prepare("
        SELECT pm.*, a.nombres, a.apellidos, a.email
        FROM planes_mejoramiento pm
        JOIN aprendices a ON pm.id_aprendiz = a.id
        WHERE pm.estado = 'en_curso' AND pm.fecha_limite < CURDATE()
    ");
    $stmt->execute();
    $planes_vencidos = $stmt->fetchAll();

    foreach ($planes_vencidos as $plan) {
        // Actualizar estado a no_superado
        $update = $db->prepare("UPDATE planes_mejoramiento SET estado = 'no_superado' WHERE id = ?");
        $update->execute([$plan['id']]);

        // Verificar si ya tiene caso en comité
        $check = $db->prepare("SELECT COUNT(*) FROM casos_comite WHERE id_plan_mejoramiento = ?");
        $check->execute([$plan['id']]);

        if ($check->fetchColumn() == 0) {
            // Crear caso en comité automáticamente
            $stmt_comite = $db->prepare("
                INSERT INTO casos_comite (id_aprendiz, id_plan_mejoramiento, motivo, tipo_caso, id_usuario_registro)
                VALUES (?, ?, ?, 'revision', 1)
            ");
            $motivo = "Plan de mejoramiento {$plan['tipo']} no superado. Fecha límite: {$plan['fecha_limite']}. El caso debe ser revisado por el Comité de Evaluación y Seguimiento.";
            $stmt_comite->execute([$plan['id_aprendiz'], $plan['id'], $motivo]);
        }
    }

    return count($planes_vencidos);
}

// =====================================================
// ALERTAS Y NOTIFICACIONES
// =====================================================

/**
 * Obtiene las alertas de un aprendiz específico.
 */
function alertas_aprendiz($id_aprendiz) {
    $alertas = [];

    // Llamados académicos en etapa lectiva
    $count_acad_lectiva = contar_llamados($id_aprendiz, 'academico', 'lectiva');
    if ($count_acad_lectiva >= MAX_LLAMADOS_ACADEMICOS_POR_ETAPA) {
        $alertas[] = ['tipo' => 'danger', 'mensaje' => "Agotó los {$count_acad_lectiva} llamados académicos en etapa lectiva."];
    } elseif ($count_acad_lectiva > 0) {
        $alertas[] = ['tipo' => 'warning', 'mensaje' => "Llamados académicos lectiva: {$count_acad_lectiva}/" . MAX_LLAMADOS_ACADEMICOS_POR_ETAPA];
    }

    // Llamados académicos en etapa productiva
    $count_acad_productiva = contar_llamados($id_aprendiz, 'academico', 'productiva');
    if ($count_acad_productiva >= MAX_LLAMADOS_ACADEMICOS_POR_ETAPA) {
        $alertas[] = ['tipo' => 'danger', 'mensaje' => "Agotó los {$count_acad_productiva} llamados académicos en etapa productiva."];
    } elseif ($count_acad_productiva > 0) {
        $alertas[] = ['tipo' => 'warning', 'mensaje' => "Llamados académicos productiva: {$count_acad_productiva}/" . MAX_LLAMADOS_ACADEMICOS_POR_ETAPA];
    }

    // Llamados disciplinarios
    $count_disc = contar_llamados($id_aprendiz, 'disciplinario');
    if ($count_disc >= MAX_LLAMADOS_DISCIPLINARIOS_TOTAL) {
        $alertas[] = ['tipo' => 'danger', 'mensaje' => "Agotó los {$count_disc} llamados disciplinarios."];
    } elseif ($count_disc > 0) {
        $alertas[] = ['tipo' => 'warning', 'mensaje' => "Llamados disciplinarios: {$count_disc}/" . MAX_LLAMADOS_DISCIPLINARIOS_TOTAL];
    }

    // Planes vencidos
    $db = getDB();
    $stmt = $db->prepare("
        SELECT COUNT(*) FROM planes_mejoramiento
        WHERE id_aprendiz = ? AND estado = 'en_curso' AND fecha_limite < CURDATE()
    ");
    $stmt->execute([$id_aprendiz]);
    $planes_vencidos = (int) $stmt->fetchColumn();
    if ($planes_vencidos > 0) {
        $alertas[] = ['tipo' => 'danger', 'mensaje' => "{$planes_vencidos} plan(es) de mejoramiento vencido(s) pendiente(s) de remisión al Comité."];
    }

    // Casos en comité pendientes
    $stmt = $db->prepare("
        SELECT COUNT(*) FROM casos_comite
        WHERE id_aprendiz = ? AND estado = 'pendiente'
    ");
    $stmt->execute([$id_aprendiz]);
    $casos_pendientes = (int) $stmt->fetchColumn();
    if ($casos_pendientes > 0) {
        $alertas[] = ['tipo' => 'info', 'mensaje' => "{$casos_pendientes} caso(s) pendiente(s) ante el Comité de Evaluación."];
    }

    return $alertas;
}

/**
 * Obtiene aprendices en riesgo (para dashboard del admin).
 */
function get_aprendices_en_riesgo($id_ficha = null) {
    $db = getDB();

    $sql = "
        SELECT a.id, a.nombres, a.apellidos, a.numero_doc, a.tipo_doc,
               f.numero_ficha, p.nombre as programa,
               (SELECT COUNT(*) FROM llamados_atencion WHERE id_aprendiz = a.id AND tipo = 'academico' AND etapa = 'lectiva') as llamados_acad_lectiva,
               (SELECT COUNT(*) FROM llamados_atencion WHERE id_aprendiz = a.id AND tipo = 'academico' AND etapa = 'productiva') as llamados_acad_productiva,
               (SELECT COUNT(*) FROM llamados_atencion WHERE id_aprendiz = a.id AND tipo = 'disciplinario') as llamados_disc,
               (SELECT COUNT(*) FROM planes_mejoramiento WHERE id_aprendiz = a.id AND estado = 'en_curso' AND fecha_limite < CURDATE()) as planes_vencidos,
               (SELECT COUNT(*) FROM casos_comite WHERE id_aprendiz = a.id AND estado = 'pendiente') as casos_pendientes
        FROM aprendices a
        JOIN fichas f ON a.id_ficha = f.id
        JOIN programas p ON f.id_programa = p.id
        WHERE a.estadoactivo = 1
    ";

    $params = [];
    if ($id_ficha) {
        $sql .= " AND a.id_ficha = ?";
        $params[] = $id_ficha;
    }

    $sql .= " HAVING (llamados_acad_lectiva >= 2 OR llamados_acad_productiva >= 2 OR llamados_disc >= 2 OR planes_vencidos > 0 OR casos_pendientes > 0)";
    $sql .= " ORDER BY (llamados_acad_lectiva + llamados_acad_productiva + llamados_disc + planes_vencidos + casos_pendientes) DESC";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

// =====================================================
// OBTENER APRENDIZ CON FICHA Y PROGRAMA
// =====================================================

function get_aprendiz_completo($id_aprendiz) {
    $db = getDB();
    $stmt = $db->prepare("
        SELECT a.*, f.numero_ficha, f.fecha_inicio as ficha_inicio, f.fecha_fin as ficha_fin,
               f.etapa_lectiva_inicio, f.etapa_lectiva_fin,
               f.etapa_productiva_inicio, f.etapa_productiva_fin,
               f.jornada, p.nombre as programa, p.nivel, p.duracion_horas,
               c.nombre as centro
        FROM aprendices a
        JOIN fichas f ON a.id_ficha = f.id
        JOIN programas p ON f.id_programa = p.id
        JOIN centros_formacion c ON p.id_centro = c.id
        WHERE a.id = ?
    ");
    $stmt->execute([$id_aprendiz]);
    return $stmt->fetch();
}

// =====================================================
// HISTORIAL / TIMELINE DE UN APRENDIZ
// =====================================================

function get_historial_aprendiz($id_aprendiz) {
    $db = getDB();

    // Llamados
    $stmt = $stmt_llamados = $db->prepare("
        SELECT 'llamado' as tipo_evento, l.id, l.tipo, l.etapa, l.numero_llamado,
               l.descripcion_hechos, l.orientaciones, l.recomendaciones,
               l.evidencia_archivo, l.fecha_registro,
               u.nombre as instructor_nombre
        FROM llamados_atencion l
        JOIN usuarios u ON l.id_instructor = u.id
        WHERE l.id_aprendiz = ?
        ORDER BY l.fecha_registro DESC
    ");
    $stmt_llamados->execute([$id_aprendiz]);
    $llamados = $stmt_llamados->fetchAll();

    // Planes de mejoramiento
    $stmt_planes = $db->prepare("
        SELECT 'plan' as tipo_evento, pm.id, pm.tipo, pm.etapa, pm.numero_plan,
               pm.resultados_aprendizaje, pm.actividades, pm.estado,
               pm.fecha_inicio, pm.fecha_limite, pm.created_at,
               u.nombre as instructor_nombre
        FROM planes_mejoramiento pm
        JOIN usuarios u ON pm.id_instructor_creador = u.id
        WHERE pm.id_aprendiz = ?
        ORDER BY pm.created_at DESC
    ");
    $stmt_planes->execute([$id_aprendiz]);
    $planes = $stmt_planes->fetchAll();

    // Casos comité
    $stmt_casos = $db->prepare("
        SELECT 'caso' as tipo_evento, cc.id, cc.motivo, cc.tipo_caso,
               cc.estado, cc.fecha_remision, cc.decision_comite,
               u.nombre as registrado_por
        FROM casos_comite cc
        JOIN usuarios u ON cc.id_usuario_registro = u.id
        WHERE cc.id_aprendiz = ?
        ORDER BY cc.fecha_remision DESC
    ");
    $stmt_casos->execute([$id_aprendiz]);
    $casos = $stmt_casos->fetchAll();

    // Combinar y ordenar por fecha
    $historial = array_merge($llamados, $planes, $casos);
    usort($historial, function($a, $b) {
        $fechaA = $a['fecha_registro'] ?? $a['created_at'] ?? $a['fecha_remision'];
        $fechaB = $b['fecha_registro'] ?? $b['created_at'] ?? $b['fecha_remision'];
        return strtotime($fechaB) - strtotime($fechaA);
    });

    return $historial;
}

// =====================================================
// FORMATEO DE DATOS
// =====================================================

function formato_documento($tipo, $numero) {
    $tipos = [
        'cc' => 'C.C.',
        'ti' => 'T.I.',
        'ce' => 'C.E.',
        'pa' => 'P.A.',
        'rc' => 'R.C.',
        'ms' => 'M.S.'
    ];
    return ($tipos[$tipo] ?? $tipo) . ' ' . $numero;
}

function formato_jornada($jornada) {
    $jornadas = [
        'manana' => 'Mañana',
        'tarde' => 'Tarde',
        'nocturna' => 'Nocturna',
        'mixta' => 'Mixta'
    ];
    return $jornadas[$jornada] ?? $jornada;
}

function formato_etapa($etapa) {
    return ucfirst($etapa);
}

function formato_estado_plan($estado) {
    $estados = [
        'en_curso' => 'En Curso',
        'superado' => 'Superado',
        'no_superado' => 'No Superado'
    ];
    return $estados[$estado] ?? $estado;
}

function clase_badge_estado($estado) {
    $clases = [
        'en_curso' => 'bg-warning text-dark',
        'superado' => 'bg-success',
        'no_superado' => 'bg-danger',
        'pendiente' => 'bg-info',
        'en_revision' => 'bg-primary',
        'resuelto' => 'bg-secondary'
    ];
    return $clases[$estado] ?? 'bg-secondary';
}

function formato_fecha($fecha) {
    if (!$fecha) return '-';
    return date('d/m/Y', strtotime($fecha));
}

function formato_fecha_hora($fecha) {
    if (!$fecha) return '-';
    return date('d/m/Y H:i', strtotime($fecha));
}

function calcular_fecha_limite($fecha_inicio, $dias) {
    $fecha = new DateTime($fecha_inicio);
    $fecha->modify("+{$dias} days");
    return $fecha->format('Y-m-d');
}
