<?php
/**
 * API AJAX - Buscar aprendices
 * Retorna JSON con resultados de búsqueda
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

if (!isLoggedIn()) {
    jsonResponse(['error' => 'No autenticado'], 401);
}

$query = $_GET['q'] ?? '';
if (strlen($query) < 2) {
    jsonResponse([]);
}

$db = getDB();
$search = "%{$query}%";

$stmt = $db->prepare("
    SELECT a.id, a.tipo_doc, a.numero_doc, a.nombres, a.apellidos, a.email,
           f.numero_ficha, p.nombre as programa
    FROM aprendices a
    JOIN fichas f ON a.id_ficha = f.id
    JOIN programas p ON f.id_programa = p.id
    WHERE a.estadoactivo = 1
      AND (a.nombres LIKE ? OR a.apellidos LIKE ? OR a.numero_doc LIKE ? OR CONCAT(a.nombres, ' ', a.apellidos) LIKE ?)
    ORDER BY a.apellidos, a.nombres
    LIMIT 20
");
$stmt->execute([$search, $search, $search, $search]);
$results = $stmt->fetchAll();

jsonResponse($results);
