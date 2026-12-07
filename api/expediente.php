<?php
declare(strict_types=1);

/**
 * PREVERIX PMV — Endpoint REST JSON para P1 (Ficha de expediente).
 * Soporta:
 *   - GET  api/expediente.php[?id=N]  -> obtiene ficha actual y lista de expedientes
 *   - POST api/expediente.php         -> crea expediente nuevo (validación servidor)
 *   - PUT  api/expediente.php?id=N    -> edita expediente existente (validación servidor)
 */

header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__) . '/app/config.php';
require_once dirname(__DIR__) . '/app/validadores/expediente_validador.php';
require_once dirname(__DIR__) . '/app/modelos/expediente_modelo.php';

function responderJson(int $codigoHttp, array $cuerpo): never
{
    http_response_code($codigoHttp);
    echo json_encode($cuerpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    $pdo = obtenerConexionPDO();
    $modelo = new ExpedienteModelo($pdo);
    $metodo = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

    if ($metodo === 'GET') {
        $idParam = isset($_GET['id']) && $_GET['id'] !== '' ? (int)$_GET['id'] : null;
        if ($idParam !== null && $idParam <= 0) {
            responderJson(400, [
                'ok'    => false,
                'error' => 'PARAMETRO_INVALIDO',
                'detalle' => 'El identificador del expediente debe ser un entero positivo.',
            ]);
        }

        $lista = $modelo->listar();
        $expediente = $modelo->obtener($idParam);

        if ($idParam !== null && $expediente === null) {
            responderJson(404, [
                'ok'      => false,
                'error'   => 'EXPEDIENTE_NO_ENCONTRADO',
                'detalle' => 'No existe un expediente con el ID solicitado.',
            ]);
        }

        responderJson(200, [
            'ok'          => true,
            'expediente'  => $expediente,
            'expedientes' => $lista,
        ]);
    }

    if ($metodo === 'POST' || $metodo === 'PUT') {
        $cuerpoCrudo = file_get_contents('php://input');
        $entrada = [];

        if (is_string($cuerpoCrudo) && trim($cuerpoCrudo) !== '') {
            $decodificado = json_decode($cuerpoCrudo, true);
            if (!is_array($decodificado)) {
                responderJson(400, [
                    'ok'      => false,
                    'error'   => 'JSON_INVALIDO',
                    'detalle' => 'El cuerpo de la petición debe ser un objeto JSON válido.',
                ]);
            }
            $entrada = $decodificado;
        } else {
            $entrada = $_POST;
        }

        // Permitir override explícito de método desde formularios si se envía `_method = PUT`
        if ($metodo === 'POST' && isset($entrada['_method']) && strtoupper((string)$entrada['_method']) === 'PUT') {
            $metodo = 'PUT';
        }

        // Validación obligatoria en servidor (cliente, país, oferta, objetivo + INV-5 + INV-8)
        $validacion = ExpedienteValidador::validar($entrada);
        if (!$validacion['valido']) {
            responderJson(422, [
                'ok'      => false,
                'error'   => 'VALIDACION_FALLIDA',
                'detalle' => 'Revise los campos obligatorios y las reglas del expediente.',
                'errores' => $validacion['errores'],
            ]);
        }

        if ($metodo === 'POST') {
            $resultado = $modelo->crear($validacion['datos']);
            if (!$resultado['ok']) {
                responderJson((int)$resultado['http'], [
                    'ok'      => false,
                    'error'   => $resultado['codigo'],
                    'detalle' => $resultado['error'],
                ]);
            }

            responderJson(201, [
                'ok'          => true,
                'mensaje'     => 'Expediente creado correctamente en la base de datos.',
                'expediente'  => $resultado['expediente'],
                'expedientes' => $modelo->listar(),
            ]);
        }

        // PUT: actualizar expediente existente
        $idEditar = isset($_GET['id']) && $_GET['id'] !== ''
            ? (int)$_GET['id']
            : (isset($entrada['id']) ? (int)$entrada['id'] : 0);

        if ($idEditar <= 0) {
            responderJson(400, [
                'ok'      => false,
                'error'   => 'ID_REQUERIDO',
                'detalle' => 'Se requiere un ID de expediente válido para guardar los cambios.',
            ]);
        }

        $resultado = $modelo->actualizar($idEditar, $validacion['datos']);
        if (!$resultado['ok']) {
            responderJson((int)$resultado['http'], [
                'ok'      => false,
                'error'   => $resultado['codigo'],
                'detalle' => $resultado['error'],
            ]);
        }

        responderJson(200, [
            'ok'          => true,
            'mensaje'     => 'Ficha de expediente actualizada correctamente.',
            'expediente'  => $resultado['expediente'],
            'expedientes' => $modelo->listar(),
        ]);
    }

    responderJson(405, [
        'ok'      => false,
        'error'   => 'METODO_NO_PERMITIDO',
        'detalle' => 'Método HTTP no soportado en este endpoint.',
    ]);
} catch (PDOException $e) {
    error_log('[PREVERIX P1 PDOException] ' . $e->getMessage());
    responderJson(500, [
        'ok'      => false,
        'error'   => 'ERROR_INTERNO_BD',
        'detalle' => 'Error interno al acceder a la base de datos.',
    ]);
} catch (Throwable $e) {
    error_log('[PREVERIX P1 Error] ' . $e->getMessage());
    responderJson(500, [
        'ok'      => false,
        'error'   => 'ERROR_INTERNO',
        'detalle' => 'Ocurrió un error inesperado al procesar la solicitud.',
    ]);
}
