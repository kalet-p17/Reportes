<?php
/**
 * Configuración de base de datos y constantes del sistema
 * Registro de Llamados de Atención - SENA
 */

// =====================================================
// CONFIGURACIÓN DE BASE DE DATOS
// =====================================================
define('DB_HOST', 'localhost');
define('DB_NAME', 'sena_llamados');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// =====================================================
// CONSTANTES DEL SISTEMA
// =====================================================
define('BASE_URL', '/Reportes');
define('UPLOADS_PATH', __DIR__ . '/../uploads');
define('EVIDENCIAS_PATH', UPLOADS_PATH . '/evidencias');
define('REPORTES_PATH', UPLOADS_PATH . '/reportes');

// Límites reglamentarios (Art. 46º)
define('MAX_LLAMADOS_ACADEMICOS_POR_ETAPA', 2);
define('MAX_LLAMADOS_DISCIPLINARIOS_TOTAL', 2);
define('MAX_PLANS_ACADEMICOS_POR_ETAPA', 2);
define('MAX_PLANS_DISCIPLINARIOS_LECTIVA', 1);
define('MAX_PLANS_DISCIPLINARIOS_PRODUCTIVA', 1);
define('DIAS_MAX_PLAN_ACADEMICO', 20);

// Archivos permitidos para evidencia
define('TIPOS_ARCHIVO_PERMITIDOS', ['application/pdf', 'image/jpeg', 'image/png', 'image/jpg']);
define('TAMANO_MAX_ARCHIVO', 5 * 1024 * 1024); // 5MB

// =====================================================
// CONFIGURACIÓN SMTP (PHPMailer)
// =====================================================
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USER', 'tu_correo@gmail.com');
define('SMTP_PASS', 'tu_contraseña_app');
define('SMTP_FROM', 'tu_correo@gmail.com');
define('SMTP_FROM_NAME', 'Sistema Llamados SENA');
define('SMTP_ENCRYPTION', 'tls');

// =====================================================
// CONEXIÓN PDO
// =====================================================
function getDB() {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            error_log('Error de conexión BD: ' . $e->getMessage());
            die('Error de conexión a la base de datos. Verifique la configuración.');
        }
    }
    return $pdo;
}

// =====================================================
// HELPER: Redirección
// =====================================================
function redirect($url) {
    header('Location: ' . $url);
    exit();
}

// =====================================================
// HELPER: Respuesta JSON
// =====================================================
function jsonResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit();
}

// =====================================================
// HELPER: Sanitizar entrada
// =====================================================
function sanitize($input) {
    if (is_array($input)) {
        return array_map('sanitize', $input);
    }
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

// =====================================================
// CREAR DIRECTORIOS SI NO EXISTEN
// =====================================================
foreach ([EVIDENCIAS_PATH, REPORTES_PATH] as $dir) {
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
}
