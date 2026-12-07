<?php
declare(strict_types=1);

/**
 * PREVERIX PMV — Endpoint REST JSON de solo consulta para P2 (Directorio).
 * GET api/directorio.php[?expediente_id=N&familia=...&nivel=...&estado_evidencia=...&vigencia=...]
 */

header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__) . '/app/config.php';
require_once dirname(__DIR__) . '/app/modelos/directorio_modelo.php';

function responderDirectorioJson(int $codigoHttp, array $cuerpo): never
{
    http_response_code($codigoHttp);
    echo json_encode($cuerpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    $metodo = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if ($metodo !== 'GET') {
        responderDirectorioJson(405, [
            'ok'      => false,
            'error'   => 'METODO_NO_PERMITIDO',
            'detalle' => 'Este endpoint del directorio acepta únicamente peticiones GET.',
        ]);
    }

    $validacion = DirectorioModelo::validarFiltros($_GET);
    if (!$validacion['valido']) {
        responderDirectorioJson(422, [
            'ok'      => false,
            'error'   => 'FILTROS_INVALIDOS',
            'detalle' => 'Uno o más filtros enviados no pertenecen a los catálogos permitidos (INV-5).',
            'errores' => $validacion['errores'],
        ]);
    }

    $pdo = obtenerConexionPDO();
    $modelo = new DirectorioModelo($pdo);
    $datos = $modelo->consultarDirectorio($validacion['filtros']);

    responderDirectorioJson(200, [
        'ok'                         => true,
        'filtros'                    => $validacion['filtros'],
        'expediente'                 => $datos['expediente'],
        'resumen'                    => $datos['resumen'],
        'evidencias_institucionales' => $datos['evidencias_institucionales'],
        'cargos'                     => $datos['cargos'],
        'personas'                   => $datos['personas'],
    ]);
} catch (PDOException $e) {
    error_log('[PREVERIX P2 PDOException] ' . $e->getMessage());
    responderDirectorioJson(500, [
        'ok'      => false,
        'error'   => 'ERROR_INTERNO_BD',
        'detalle' => 'Error interno al consultar la base de datos del directorio.',
    ]);
} catch (Throwable $e) {
    error_log('[PREVERIX P2 Error] ' . $e->getMessage());
    responderDirectorioJson(500, [
        'ok'      => false,
        'error'   => 'ERROR_INTERNO',
        'detalle' => 'Error inesperado al cargar el directorio.',
    ]);
}
