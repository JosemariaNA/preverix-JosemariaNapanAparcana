<?php
declare(strict_types=1);

/**
 * PREVERIX PMV — Endpoint ligero GET app/api/auditoria.php
 * Ejecuta `auditar_matriz($pdo)` y devuelve JSON con celdas, vacíos y la frase de cierre.
 */

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    echo json_encode([
        'ok'    => false,
        'error' => 'METODO_NO_PERMITIDO',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/auditor.php';

try {
    $pdo = obtenerConexionPDO();
    $resultado = auditar_matriz($pdo);

    http_response_code(200);
    echo json_encode([
        'ok'              => true,
        'celdas'          => $resultado['celdas'],
        'vacios'          => $resultado['vacios'],
        'total_vacios'    => $resultado['total_vacios'],
        'mensaje_cierre'  => $resultado['mensaje_cierre'],
        'resumen_estados' => $resultado['resumen_estados'],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok'      => false,
        'error'   => 'ERROR_INTERNO',
        'detalle' => 'No fue posible ejecutar la auditoría de la matriz.',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
