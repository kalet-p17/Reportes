<?php
/**
 * Módulo Reportes - Exportación PDF/CSV
 */

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();

$formato = $_GET['exportar'] ?? 'csv';
$tipo_reporte = $_GET['tipo'] ?? 'historial';
$id_aprendiz = intval($_GET['aprendiz'] ?? $_GET['id'] ?? 0);

$db = getDB();

if ($formato === 'csv') {
    exportarCSV();
} elseif ($formato === 'pdf') {
    exportarPDF();
} else {
    redirect(BASE_URL . '/modules/reportes/historial.php');
}

// =====================================================
// EXPORTACIÓN CSV
// =====================================================
function exportarCSV() {
    global $db, $tipo_reporte, $id_aprendiz;

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="reporte_' . $tipo_reporte . '_' . date('Y-m-d') . '.csv"');

    $output = fopen('php://output', 'w');

    // BOM para Excel
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

    if ($tipo_reporte === 'historial' && $id_aprendiz) {
        // Historial individual
        $aprendiz = get_aprendiz_completo($id_aprendiz);
        fputcsv($output, ['REPORTE HISTORIAL - APRENDIZ'], ';');
        fputcsv($output, ['Nombre', $aprendiz['nombres'] . ' ' . $aprendiz['apellidos']], ';');
        fputcsv($output, ['Documento', formato_documento($aprendiz['tipo_doc'], $aprendiz['numero_doc'])], ';');
        fputcsv($output, ['Ficha', $aprendiz['numero_ficha']], ';');
        fputcsv($output, ['Programa', $aprendiz['programa']], ';');
        fputcsv($output, [], ';');

        fputcsv($output, ['Fecha', 'Tipo Evento', 'Detalle', 'Estado'], ';');

        $historial = get_historial_aprendiz($id_aprendiz);
        foreach ($historial as $e) {
            if ($e['tipo_evento'] === 'llamado') {
                fputcsv($output, [
                    formato_fecha_hora($e['fecha_registro']),
                    'Llamado ' . ucfirst($e['tipo']),
                    "Llamado #{$e['numero_llamado']} - " . ucfirst($e['etapa']) . ': ' . substr($e['descripcion_hechos'], 0, 100),
                    '-'
                ], ';');
            } elseif ($e['tipo_evento'] === 'plan') {
                fputcsv($output, [
                    formato_fecha_hora($e['created_at']),
                    'Plan Mejoramiento ' . ucfirst($e['tipo']),
                    "Plan #{$e['numero_plan']}: " . substr($e['resultados_aprendizaje'], 0, 100),
                    formato_estado_plan($e['estado'])
                ], ';');
            } elseif ($e['tipo_evento'] === 'caso') {
                fputcsv($output, [
                    formato_fecha_hora($e['fecha_remision']),
                    'Caso Comité ' . ucfirst($e['tipo_caso']),
                    substr($e['motivo'], 0, 100),
                    ucfirst($e['estado'])
                ], ';');
            }
        }
    } else {
        // Consolidado
        fputcsv($output, ['REPORTE CONSOLIDADO - LLAMADOS DE ATENCIÓN SENA'], ';');
        fputcsv($output, ['Fecha Reporte:', date('d/m/Y H:i')], ';');
        fputcsv($output, [], ';');

        fputcsv($output, ['#', 'Documento', 'Nombre', 'Apellidos', 'Ficha', 'Programa',
            'Acad. Lec.', 'Acad. Pro.', 'Disc.', 'Planes Activos', 'Planes No Sup.', 'Casos Pendientes'], ';');

        $fichas_inst = isInstructor() ? getFichasInstructor() : [];
        $where = "a.estadoactivo = 1";
        $params = [];

        if (!empty($fichas_inst)) {
            $ids = array_column($fichas_inst, 'id');
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $where .= " AND a.id_ficha IN ({$ph})";
            $params = $ids;
        }

        $stmt = $db->prepare("
            SELECT a.*, f.numero_ficha, p.nombre as programa,
                (SELECT COUNT(*) FROM llamados_atencion WHERE id_aprendiz = a.id AND tipo = 'academico' AND etapa = 'lectiva') as ll_al,
                (SELECT COUNT(*) FROM llamados_atencion WHERE id_aprendiz = a.id AND tipo = 'academico' AND etapa = 'productiva') as ll_ap,
                (SELECT COUNT(*) FROM llamados_atencion WHERE id_aprendiz = a.id AND tipo = 'disciplinario') as ll_d,
                (SELECT COUNT(*) FROM planes_mejoramiento WHERE id_aprendiz = a.id AND estado = 'en_curso') as pa,
                (SELECT COUNT(*) FROM planes_mejoramiento WHERE id_aprendiz = a.id AND estado = 'no_superado') as pns,
                (SELECT COUNT(*) FROM casos_comite WHERE id_aprendiz = a.id AND estado = 'pendiente') as cp
            FROM aprendices a
            JOIN fichas f ON a.id_ficha = f.id
            JOIN programas p ON f.id_programa = p.id
            WHERE {$where}
            ORDER BY a.apellidos, a.nombres
        ");
        $stmt->execute($params);
        $aprendices = $stmt->fetchAll();

        $i = 1;
        foreach ($aprendices as $ap) {
            fputcsv($output, [
                $i++,
                strtoupper($ap['tipo_doc']) . ' ' . $ap['numero_doc'],
                $ap['nombres'],
                $ap['apellidos'],
                $ap['numero_ficha'],
                $ap['programa'],
                $ap['ll_al'] . '/2',
                $ap['ll_ap'] . '/2',
                $ap['ll_d'] . '/2',
                $ap['pa'],
                $ap['pns'],
                $ap['cp']
            ], ';');
        }
    }

    fclose($output);
    exit;
}

// =====================================================
// EXPORTACIÓN PDF
// =====================================================
function exportarPDF() {
    global $db, $tipo_reporte, $id_aprendiz;

    $autoload = __DIR__ . '/../../vendor/autoload.php';
    if (!file_exists($autoload)) {
        $_SESSION['warning_msg'] = 'La exportación PDF requiere Composer. Ejecute: php composer update';
        redirect(BASE_URL . '/modules/reportes/historial.php');
        return;
    }
    require_once $autoload;

    if (!class_exists('Dompdf\Dompdf')) {
        $_SESSION['warning_msg'] = 'La librería DOMPDF no está instalada. Use exportación CSV.';
        redirect(BASE_URL . '/modules/reportes/historial.php');
        return;
    }

    $options = new \Dompdf\Options();
    $options->set('isRemoteEnabled', true);
    $options->set('isHtml5ParserEnabled', true);
    $options->set('defaultFont', 'Arial');

    $dompdf = new \Dompdf\Dompdf($options);

    $html = '<!DOCTYPE html>
    <html><head><meta charset="UTF-8">
    <style>
        body { font-family: Arial, sans-serif; font-size: 10pt; margin: 20px; }
        .header { text-align: center; border-bottom: 2px solid #00843D; padding-bottom: 10px; margin-bottom: 20px; }
        .header h1 { color: #00843D; font-size: 16pt; margin: 0; }
        .header h2 { color: #333; font-size: 12pt; margin: 5px 0 0; }
        .info-box { background: #f0f0f0; padding: 10px; border-radius: 4px; margin: 10px 0; }
        table { width: 100%; border-collapse: collapse; margin: 10px 0; }
        th { background: #00843D; color: white; padding: 6px 8px; text-align: left; font-size: 9pt; }
        td { border: 1px solid #ddd; padding: 5px 8px; font-size: 9pt; }
        tr:nth-child(even) { background: #f9f9f9; }
        .badge-danger { background: #dc3545; color: white; padding: 2px 6px; border-radius: 3px; }
        .badge-warning { background: #ffc107; color: #333; padding: 2px 6px; border-radius: 3px; }
        .badge-success { background: #28a745; color: white; padding: 2px 6px; border-radius: 3px; }
        .footer { text-align: center; margin-top: 30px; font-size: 8pt; color: #666; border-top: 1px solid #ddd; padding-top: 10px; }
        .timeline-item { border-left: 3px solid #00843D; padding: 8px 12px; margin: 8px 0; background: #f9f9f9; }
        .timeline-item.llamado { border-left-color: #ffc107; }
        .timeline-item.plan { border-left-color: #007bff; }
        .timeline-item.caso { border-left-color: #dc3545; }
    </style></head><body>';

    if ($tipo_reporte === 'historial' && $id_aprendiz) {
        $aprendiz = get_aprendiz_completo($id_aprendiz);
        $historial = get_historial_aprendiz($id_aprendiz);

        $html .= '<div class="header">
            <h1>SENA - Registro de Llamados de Atención</h1>
            <h2>Historial del Aprendiz</h2>
        </div>';

        $html .= '<div class="info-box">
            <strong>Nombre:</strong> ' . $aprendiz['nombres'] . ' ' . $aprendiz['apellidos'] . '<br>
            <strong>Documento:</strong> ' . formato_documento($aprendiz['tipo_doc'], $aprendiz['numero_doc']) . '<br>
            <strong>Ficha:</strong> ' . $aprendiz['numero_ficha'] . ' | <strong>Programa:</strong> ' . $aprendiz['programa'] . '<br>
            <strong>Fecha Reporte:</strong> ' . date('d/m/Y H:i') . '
        </div>';

        // Resumen
        $lal = contar_llamados($id_aprendiz, 'academico', 'lectiva');
        $lap = contar_llamados($id_aprendiz, 'academico', 'productiva');
        $ld = contar_llamados($id_aprendiz, 'disciplinario');

        $html .= '<table>
            <tr><th>Acad. Lectiva</th><th>Acad. Productiva</th><th>Disciplinarios</th></tr>
            <tr><td>' . $lal . '/2</td><td>' . $lap . '/2</td><td>' . $ld . '/2</td></tr>
        </table>';

        // Timeline
        foreach ($historial as $e) {
            $clase = $e['tipo_evento'];
            $html .= '<div class="timeline-item ' . $clase . '">';
            if ($e['tipo_evento'] === 'llamado') {
                $html .= '<strong>' . formato_fecha_hora($e['fecha_registro']) . ' - Llamado ' . ucfirst($e['tipo']) . ' #' . $e['numero_llamado'] . ' (' . ucfirst($e['etapa']) . ')</strong><br>';
                $html .= '<p>' . nl2br($e['descripcion_hechos']) . '</p>';
            } elseif ($e['tipo_evento'] === 'plan') {
                $html .= '<strong>' . formato_fecha_hora($e['created_at']) . ' - Plan ' . ucfirst($e['tipo']) . ' #' . $e['numero_plan'] . ' [' . formato_estado_plan($e['estado']) . ']</strong><br>';
                $html .= '<p>' . nl2br(substr($e['resultados_aprendizaje'], 0, 200)) . '</p>';
                $html .= '<small>Límite: ' . formato_fecha($e['fecha_limite']) . '</small>';
            } elseif ($e['tipo_evento'] === 'caso') {
                $html .= '<strong>' . formato_fecha_hora($e['fecha_remision']) . ' - Caso Comité [' . ucfirst($e['estado']) . ']</strong><br>';
                $html .= '<p>' . nl2br(substr($e['motivo'], 0, 200)) . '</p>';
            }
            $html .= '</div>';
        }
    } else {
        // Reporte consolidado
        $html .= '<div class="header">
            <h1>SENA - Registro de Llamados de Atención</h1>
            <h2>Reporte Consolidado</h2>
        </div>';

        $html .= '<div class="info-box">
            <strong>Fecha:</strong> ' . date('d/m/Y H:i') . '<br>
            <strong>Generado por:</strong> ' . $_SESSION['user_nombre'] . '
        </div>';

        $where = "a.estadoactivo = 1";
        $params = [];
        if (isInstructor()) {
            $fichas = getFichasInstructor();
            $ids = array_column($fichas, 'id');
            if (!empty($ids)) {
                $ph = implode(',', array_fill(0, count($ids), '?'));
                $where .= " AND a.id_ficha IN ({$ph})";
                $params = $ids;
            }
        }

        $stmt = $db->prepare("
            SELECT a.*, f.numero_ficha, p.nombre as programa,
                (SELECT COUNT(*) FROM llamados_atencion WHERE id_aprendiz = a.id AND tipo = 'academico' AND etapa = 'lectiva') as ll_al,
                (SELECT COUNT(*) FROM llamados_atencion WHERE id_aprendiz = a.id AND tipo = 'academico' AND etapa = 'productiva') as ll_ap,
                (SELECT COUNT(*) FROM llamados_atencion WHERE id_aprendiz = a.id AND tipo = 'disciplinario') as ll_d
            FROM aprendices a JOIN fichas f ON a.id_ficha = f.id JOIN programas p ON f.id_programa = p.id
            WHERE {$where} ORDER BY a.apellidos
        ");
        $stmt->execute($params);
        $aps = $stmt->fetchAll();

        $html .= '<table>
            <tr><th>#</th><th>Documento</th><th>Nombre</th><th>Ficha</th><th>Acad.L</th><th>Acad.P</th><th>Disc.</th></tr>';
        $i = 1;
        foreach ($aps as $a) {
            $html .= '<tr>
                <td>' . $i++ . '</td>
                <td>' . strtoupper($a['tipo_doc']) . ' ' . $a['numero_doc'] . '</td>
                <td>' . $a['apellidos'] . ' ' . $a['nombres'] . '</td>
                <td>' . $a['numero_ficha'] . '</td>
                <td>' . $a['ll_al'] . '/2</td>
                <td>' . $a['ll_ap'] . '/2</td>
                <td>' . $a['ll_d'] . '/2</td>
            </tr>';
        }
        $html .= '</table>';
    }

    $html .= '<div class="footer">
        Sistema de Llamados de Atención - SENA<br>
        Reglamento del Aprendiz - Acuerdo 009 de 2024<br>
        Generado: ' . date('d/m/Y H:i') . '
    </div>';

    $html .= '</body></html>';

    $dompdf->loadHtml($html);
    $dompdf->setPaper('A4', 'landscape');
    $dompdf->render();

    $nombre_archivo = 'reporte_' . $tipo_reporte . '_' . date('Y-m-d') . '.pdf';
    $ruta_archivo = REPORTES_PATH . '/' . $nombre_archivo;
    file_put_contents($ruta_archivo, $dompdf->output());

    $dompdf->stream($nombre_archivo, ['Attachment' => true]);
    exit;
}
