<?php
/**
 * API AJAX - Verificar llamados de un aprendiz
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

if (!isLoggedIn()) {
    jsonResponse(['error' => 'No autenticado'], 401);
}

$id_aprendiz = intval($_GET['id_aprendiz'] ?? 0);
$tipo = $_GET['tipo'] ?? '';
$etapa = $_GET['etapa'] ?? '';

if (!$id_aprendiz || !$tipo) {
    jsonResponse(['error' => 'Parámetros incompletos'], 400);
}

$result = puede_registrar_llamado($id_aprendiz, $tipo, $etapa);
$result['id_aprendiz'] = $id_aprendiz;
$result['tipo'] = $tipo;

jsonResponse($result);
