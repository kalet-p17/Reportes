<?php
/**
 * Sistema de autenticación y control de acceso
 * Registro de Llamados de Atención - SENA
 */

require_once __DIR__ . '/../config/db.php';

// =====================================================
// INICIAR SESIÓN
// =====================================================
if (session_status() === PHP_SESSION_NONE && !php_sapi_name() === 'cli') {
    session_start();
} elseif (php_sapi_name() === 'cli') {
    // En CLI no iniciar sesión
} else {
    session_start();
}

// =====================================================
// FUNCIONES DE SESIÓN
// =====================================================

function login($email, $password) {
    $db = getDB();
    $stmt = $db->prepare("SELECT * FROM usuarios WHERE email = ? AND activo = 1");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_nombre'] = $user['nombre'] . ' ' . ($user['apellido'] ?? '');
        $_SESSION['user_email'] = $user['email'];
        $_SESSION['user_rol'] = $user['rol'];
        $_SESSION['user_centro'] = $user['id_centro'];
        $_SESSION['login_time'] = time();

        // Actualizar último acceso
        $stmt = $db->prepare("UPDATE usuarios SET ultimo_acceso = NOW() WHERE id = ?");
        $stmt->execute([$user['id']]);

        // Registrar en auditoría
        registrar_auditoria($user['id'], 'login', 'usuarios', $user['id']);

        return true;
    }
    return false;
}

function logout() {
    if (isset($_SESSION['user_id'])) {
        registrar_auditoria($_SESSION['user_id'], 'logout', 'usuarios', $_SESSION['user_id']);
    }
    session_destroy();
    header('Location: ' . BASE_URL . '/modules/auth/login.php');
    exit();
}

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function getUsuarioActual() {
    if (!isLoggedIn()) return null;
    return [
        'id' => $_SESSION['user_id'],
        'nombre' => $_SESSION['user_nombre'],
        'email' => $_SESSION['user_email'],
        'rol' => $_SESSION['user_rol'],
        'centro' => $_SESSION['user_centro']
    ];
}

// =====================================================
// CONTROL DE ACCESO POR ROL
// =====================================================

function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: ' . BASE_URL . '/modules/auth/login.php');
        exit();
    }
}

function requireRole($roles) {
    requireLogin();
    if (!is_array($roles)) {
        $roles = [$roles];
    }
    if (!in_array($_SESSION['user_rol'], $roles)) {
        $_SESSION['error_msg'] = 'No tiene permisos para acceder a esta sección.';
        header('Location: ' . BASE_URL . '/modules/dashboard/index.php');
        exit();
    }
}

function isAdmin() {
    return isset($_SESSION['user_rol']) && $_SESSION['user_rol'] === 'admin';
}

function isInstructor() {
    return isset($_SESSION['user_rol']) && $_SESSION['user_rol'] === 'instructor';
}

function isCoordinador() {
    return isset($_SESSION['user_rol']) && $_SESSION['user_rol'] === 'coordinador';
}

// =====================================================
// CSRF TOKEN
// =====================================================

function generateCSRFToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField() {
    return '<input type="hidden" name="csrf_token" value="' . generateCSRFToken() . '">';
}

function verifyCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// =====================================================
// VERIFICAR ACCESO A FICHA (para instructores)
// =====================================================

function instructorTieneAccesoFicha($id_ficha) {
    if (isAdmin()) return true;
    if (!isInstructor()) return false;

    $db = getDB();
    $stmt = $db->prepare("SELECT COUNT(*) FROM instructor_fichas WHERE id_usuario = ? AND id_ficha = ?");
    $stmt->execute([$_SESSION['user_id'], $id_ficha]);
    return $stmt->fetchColumn() > 0;
}

function getFichasInstructor() {
    $db = getDB();
    $stmt = $db->prepare("
        SELECT f.*, p.nombre as programa_nombre, p.nivel
        FROM fichas f
        JOIN programas p ON f.id_programa = p.id
        JOIN instructor_fichas inf ON f.id = inf.id_ficha
        WHERE inf.id_usuario = ? AND f.activo = 1
        ORDER BY f.numero_ficha
    ");
    $stmt->execute([$_SESSION['user_id']]);
    return $stmt->fetchAll();
}

// =====================================================
// AUDITORÍA
// =====================================================

function registrar_auditoria($id_usuario, $accion, $tabla = null, $registro_id = null, $detalles = null) {
    try {
        $db = getDB();
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $stmt = $db->prepare("
            INSERT INTO auditoria (id_usuario, accion, tabla_afectada, registro_id, ip_address, detalles)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$id_usuario, $accion, $tabla, $registro_id, $ip, $detalles]);
    } catch (Exception $e) {
        error_log('Error auditoría: ' . $e->getMessage());
    }
}
