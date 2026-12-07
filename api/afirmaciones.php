<?php
declare(strict_types=1);

/**
 * PREVERIX PMV — Endpoint REST JSON para P4 (Registrar o corregir afirmación).
 *   - GET  api/afirmaciones.php[?expediente_id=N] -> catálogos, fuentes y afirmaciones vigentes/recientes
 *   - POST api/afirmaciones.php                   -> registra nueva afirmación (INV-1) o inserta nueva
 *                                                    versión marcando la previa como histórica (INV-6)
 */

header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__) . '/app/config.php';
require_once dirname(__DIR__) . '/app/validadores/afirmacion_validador.php';
require_once dirname(__DIR__) . '/app/modelos/afirmacion_modelo.php';

function responderAfirmacionesJson(int $codigoHttp, array $cuerpo): never
{
    http_response_code($codigoHttp);
    echo json_encode($cuerpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    $pdo = obtenerConexionPDO();
    $modelo = new AfirmacionModelo($pdo);
    $metodo = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

    if ($metodo === 'GET') {
        $expId = isset($_GET['expediente_id']) && $_GET['expediente_id'] !== ''
            ? (int)$_GET['expediente_id']
            : null;
        if ($expId !== null && $expId <= 0) {
            responderAfirmacionesJson(400, [
                'ok'      => false,
                'error'   => 'EXPEDIENTE_INVALIDO',
                'detalle' => 'El parámetro expediente_id debe ser un entero positivo.',
            ]);
        }

        responderAfirmacionesJson(200, [
            'ok'       => true,
            'contexto' => $modelo->obtenerContextoFormulario($expId),
        ]);
    }

    if ($metodo === 'POST') {
        $cuerpoCrudo = file_get_contents('php://input');
        $entrada = [];

        if (is_string($cuerpoCrudo) && trim($cuerpoCrudo) !== '') {
            $decodificado = json_decode($cuerpoCrudo, true);
            if (!is_array($decodificado)) {
                responderAfirmacionesJson(400, [
                    'ok'      => false,
                    'error'   => 'JSON_INVALIDO',
                    'detalle' => 'El cuerpo de la petición debe ser JSON válido.',
                ]);
            }
            $entrada = $decodificado;
        } else {
            $entrada = $_POST;
        }

        // Validación obligatoria en servidor: INV-1 (fuente), INV-5 (7 estados y 3 vigencias) e INV-6
        $validacion = AfirmacionValidador::validar($entrada);
        if (!$validacion['valido']) {
            responderAfirmacionesJson(422, [
                'ok'      => false,
                'error'   => $validacion['codigo_error'],
                'detalle' => reset($validacion['errores']) ?: 'Error de validación en la afirmación.',
                'errores' => $validacion['errores'],
            ]);
        }

        $datos = $validacion['datos'];
        $resultado = $datos['modo'] === 'corregir'
            ? $modelo->corregirConNuevaVersion($datos)
            : $modelo->registrarNueva($datos);

        if (!$resultado['ok']) {
            responderAfirmacionesJson((int)$resultado['http'], [
                'ok'      => false,
                'error'   => $resultado['codigo'],
                'detalle' => $resultado['error'],
                'errores' => $resultado['errores'] ?? [],
            ]);
        }

        responderAfirmacionesJson((int)$resultado['http'], [
            'ok'         => true,
            'mensaje'    => $resultado['mensaje'],
            'afirmacion' => $resultado['afirmacion'],
            'contexto'   => $modelo->obtenerContextoFormulario((int)$datos['expediente_id']),
        ]);
    }

    responderAfirmacionesJson(405, [
        'ok'      => false,
        'error'   => 'METODO_NO_PERMITIDO',
        'detalle' => 'Este endpoint solo permite GET y POST (nunca PUT/PATCH destructivo sobre afirmaciones · INV-6).',
    ]);
} catch (PDOException $e) {
    error_log('[PREVERIX P4 PDOException] ' . $e->getMessage());
    responderAfirmacionesJson(500, [
        'ok'      => false,
        'error'   => 'ERROR_INTERNO_BD',
        'detalle' => 'Error interno al persistir la afirmación en la base de datos.',
    ]);
} catch (Throwable $e) {
    error_log('[PREVERIX P4 Error] ' . $e->getMessage());
    responderAfirmacionesJson(500, [
        'ok'      => false,
        'error'   => 'ERROR_INTERNO',
        'detalle' => 'Error inesperado al procesar la afirmación.',
    ]);
}
