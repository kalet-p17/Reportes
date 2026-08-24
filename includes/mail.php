<?php
/**
 * Wrapper para envío de correos
 * Registro de Llamados de Atención - SENA
 * Usa PHPMailer si está disponible, fallback a mail() nativo
 */

require_once __DIR__ . '/../config/db.php';

$vendor_autoload = __DIR__ . '/../vendor/autoload.php';
$phpmailer_disponible = false;

if (file_exists($vendor_autoload)) {
    require_once $vendor_autoload;
    $phpmailer_disponible = class_exists('PHPMailer\PHPMailer\PHPMailer');
}

/**
 * Envía un correo electrónico.
 */
function enviar_correo($para, $asunto, $cuerpo_html, $cuerpo_texto = null) {
    global $phpmailer_disponible;

    if ($phpmailer_disponible) {
        return enviar_correo_phpmailer($para, $asunto, $cuerpo_html, $cuerpo_texto);
    } else {
        return enviar_correo_nativo($para, $asunto, $cuerpo_html, $cuerpo_texto);
    }
}

function enviar_correo_phpmailer($para, $asunto, $cuerpo_html, $cuerpo_texto = null) {
    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = SMTP_HOST;
        $mail->SMTPAuth = true;
        $mail->Username = SMTP_USER;
        $mail->Password = SMTP_PASS;
        $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = SMTP_PORT;
        $mail->CharSet = 'UTF-8';
        $mail->setFrom(SMTP_FROM, SMTP_FROM_NAME);
        if (is_array($para)) {
            foreach ($para as $email) $mail->addAddress($email);
        } else {
            $mail->addAddress($para);
        }
        $mail->isHTML(true);
        $mail->Subject = $asunto;
        $mail->Body = $cuerpo_html;
        $mail->AltBody = $cuerpo_texto ?? strip_tags($cuerpo_html);
        $mail->send();
        return true;
    } catch (\Exception $e) {
        error_log("Error enviando correo: {$mail->ErrorInfo}");
        return false;
    }
}

function enviar_correo_nativo($para, $asunto, $cuerpo_html, $cuerpo_texto = null) {
    $headers = "MIME-Version: 1.0\r\n";
    $headers .= "Content-type: text/html; charset=UTF-8\r\n";
    $headers .= "From: " . SMTP_FROM_NAME . " <" . SMTP_FROM . ">\r\n";
    $headers .= "X-Mailer: PHP/" . phpversion();

    $destinatarios = is_array($para) ? implode(', ', $para) : $para;

    $resultado = @mail($destinatarios, $asunto, $cuerpo_html, $headers);
    if (!$resultado) {
        error_log("Error enviando correo nativo a: {$destinatarios}");
    }
    return $resultado;
}

/**
 * Plantilla HTML base para correos del sistema.
 */
function plantilla_correo($titulo, $contenido, $nota = '') {
    return "
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset='UTF-8'>
        <style>
            body { font-family: Arial, sans-serif; margin: 0; padding: 20px; background-color: #f4f4f4; }
            .container { max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
            .header { background: linear-gradient(135deg, #00843D 0%, #006B31 100%); color: white; padding: 25px 30px; text-align: center; }
            .header h1 { margin: 0; font-size: 22px; font-weight: 600; }
            .header p { margin: 5px 0 0; font-size: 13px; opacity: 0.9; }
            .content { padding: 30px; color: #333; line-height: 1.6; }
            .content h2 { color: #00843D; margin-top: 0; font-size: 18px; }
            .content p { margin: 10px 0; }
            .info-box { background: #f8f9fa; border-left: 4px solid #00843D; padding: 15px; margin: 15px 0; border-radius: 0 4px 4px 0; }
            .btn { display: inline-block; background: #00843D; color: white !important; padding: 12px 25px; text-decoration: none; border-radius: 5px; font-weight: 600; margin: 10px 0; }
            .btn:hover { background: #006B31; }
            .footer { background: #f8f9fa; padding: 20px 30px; text-align: center; font-size: 12px; color: #666; border-top: 1px solid #eee; }
            .alert { padding: 12px 15px; border-radius: 4px; margin: 10px 0; }
            .alert-danger { background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; }
            .alert-warning { background: #fff3cd; border: 1px solid #ffeeba; color: #856404; }
            .alert-info { background: #d1ecf1; border: 1px solid #bee5eb; color: #0c5460; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='header'>
                <h1>Sistema de Llamados de Atención</h1>
                <p>SENA - Registro y Segimiento</p>
            </div>
            <div class='content'>
                <h2>{$titulo}</h2>
                {$contenido}
                {$nota ? '<div class=\"alert alert-info\">' . $nota . '</div>' : ''}
            </div>
            <div class='footer'>
                <p>Este es un correo generado automáticamente por el Sistema de Llamados de Atención SENA.</p>
                <p>Reglamento del Aprendiz - Acuerdo 009 de 2024</p>
            </div>
        </div>
    </body>
    </html>";
}

// =====================================================
// NOTIFICACIONES ESPECÍFICAS
// =====================================================

function notificar_llamado_registrado($email_aprendiz, $nombre_aprendiz, $tipo, $numero_llamado) {
    $asunto = "Notificación: Llamado de Atención #{$numero_llamado} - " . ucfirst($tipo);
    $contenido = "
        <p>Hola <strong>{$nombre_aprendiz}</strong>,</p>
        <p>Se ha registrado un llamado de atención <strong>{$tipo}</strong> a su nombre.</p>
        <div class='info-box'>
            <p><strong>Número de llamado:</strong> {$numero_llamado}</p>
            <p><strong>Tipo:</strong> " . ucfirst($tipo) . "</p>
            <p><strong>Fecha:</strong> " . date('d/m/Y H:i') . "</p>
        </div>
        <p>Le recomendamos revisar las orientaciones proporcionadas y tomar las acciones necesarias para su mejora.</p>
        <p>Si tiene alguna consulta, comuníquese con su instructor o el Centro de Formación.</p>
    ";

    return enviar_correo($email_aprendiz, $asunto, plantilla_correo($asunto, $contenido));
}

function notificar_plan_creado($email, $nombre, $tipo, $fecha_limite) {
    $asunto = "Notificación: Plan de Mejoramiento - " . ucfirst($tipo);
    $contenido = "
        <p>Hola <strong>{$nombre}</strong>,</p>
        <p>Se ha creado un plan de mejoramiento <strong>{$tipo}</strong> a su nombre.</p>
        <div class='info-box'>
            <p><strong>Tipo:</strong> " . ucfirst($tipo) . "</p>
            <p><strong>Fecha límite:</strong> " . formato_fecha($fecha_limite) . "</p>
        </div>
        <div class='alert alert-warning'>
            <strong>Importante:</strong> Debe cumplir con las actividades y evidencias establecidas antes de la fecha límite.
            El incumplimiento resultará en la remisión de su caso al Comité de Evaluación y Seguimiento.
        </div>
    ";

    return enviar_correo($email, $asunto, plantilla_correo($asunto, $contenido));
}

function notificar_plan_vencido($emails_admin, $nombre_aprendiz, $tipo, $numero_doc) {
    $asunto = "ALERTA: Plan de Mejoramiento Vencido - {$nombre_aprendiz}";
    $contenido = "
        <p><strong>Señor(es) Adminitrador(es)/Coordinador(es),</strong></p>
        <p>Se informa que el plan de mejoramiento <strong>{$tipo}</strong> del aprendiz <strong>{$nombre_aprendiz}</strong> ({$numero_doc}) ha vencido sin ser superado.</p>
        <div class='alert alert-danger'>
            <strong>Acción requerida:</strong> Este caso debe ser remitido al Comité de Evaluación y Seguimiento para la toma de decisiones correspondientes (Art. 48º-51º del Reglamento del Aprendiz).
        </div>
        <p>El sistema ha creado automáticamente el registro del caso pendiente ante el Comité.</p>
    ";

    return enviar_correo($emails_admin, $asunto, plantilla_correo($asunto, $contenido));
}

function notificar_caso_comite($email_coordinador, $nombre_aprendiz, $numero_doc, $motivo) {
    $asunto = "Nuevo Caso para Comité - {$nombre_aprendiz}";
    $contenido = "
        <p><strong>Señor(a) Coordinador(a),</strong></p>
        <p>Se ha remitido un nuevo caso al Comité de Evaluación y Seguimiento.</p>
        <div class='info-box'>
            <p><strong>Aprendiz:</strong> {$nombre_aprendiz}</p>
            <p><strong>Documento:</strong> {$numero_doc}</p>
            <p><strong>Motivo:</strong> {$motivo}</p>
        </div>
        <p>Se solicita revisar el caso y programar la reunión del Comité según lo establecido en los Art. 48º-51º del Reglamento del Aprendiz.</p>
    ";

    return enviar_correo($email_coordinador, $asunto, plantilla_correo($asunto, $contenido));
}
