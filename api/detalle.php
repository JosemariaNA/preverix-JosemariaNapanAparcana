<?php
declare(strict_types=1);

/**
 * PREVERIX PMV — Endpoint REST JSON de solo lectura para P3 (Detalle con evidencia).
 * GET api/detalle.php[?tipo=cargo|persona|organizacion&id=N]
 */

header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__) . '/app/config.php';
require_once dirname(__DIR__) . '/app/modelos/detalle_modelo.php';

function responderDetalleJson(int $codigoHttp, array $cuerpo): never
{
    http_response_code($codigoHttp);
    echo json_encode($cuerpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    $metodo = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if ($metodo !== 'GET') {
        responderDetalleJson(405, [
            'ok'      => false,
            'error'   => 'METODO_NO_PERMITIDO',
            'detalle' => 'Este endpoint de detalle acepta únicamente peticiones GET.',
        ]);
    }

    $validacion = DetalleModelo::validarParametros($_GET);
    if (!$validacion['valido']) {
        responderDetalleJson(422, [
            'ok'      => false,
            'error'   => 'PARAMETROS_INVALIDOS',
            'detalle' => 'Los parámetros solicitados para el detalle no son válidos.',
            'errores' => $validacion['errores'],
        ]);
    }

    $pdo = obtenerConexionPDO();
    $modelo = new DetalleModelo($pdo);

    $detalle = $modelo->obtenerDetalle($validacion['tipo'], $validacion['id']);
    if ($detalle === null) {
        responderDetalleJson(404, [
            'ok'      => false,
            'error'   => 'ENTIDAD_NO_ENCONTRADA',
            'detalle' => 'No se encontró ningún registro para el tipo e ID solicitados.',
        ]);
    }

    responderDetalleJson(200, [
        'ok'         => true,
        'detalle'    => $detalle,
        'navegacion' => $modelo->obtenerIndiceNavegacion(),
    ]);
} catch (PDOException $e) {
    error_log('[PREVERIX P3 PDOException] ' . $e->getMessage());
    responderDetalleJson(500, [
        'ok'      => false,
        'error'   => 'ERROR_INTERNO_BD',
        'detalle' => 'Error interno al consultar el detalle en la base de datos.',
    ]);
} catch (Throwable $e) {
    error_log('[PREVERIX P3 Error] ' . $e->getMessage());
    responderDetalleJson(500, [
        'ok'      => false,
        'error'   => 'ERROR_INTERNO',
        'detalle' => 'Error inesperado al cargar el detalle con evidencia.',
    ]);
}
