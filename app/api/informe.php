<?php
declare(strict_types=1);

/**
 * PREVERIX PMV — Endpoint ligero POST app/api/informe.php
 * Recibe JSON {"resumen": "...", "total_vacios": N}, valida longitud (<= 1000 caracteres)
 * y contenido no vacío, lo trata como dato plano con PDO preparado y lo guarda en `informes`.
 */

header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__) . '/config.php';

/**
 * Valida y persiste un informe recibido como arreglo decodificado.
 *
 * @param array<string, mixed> $payload
 * @return array{ok: bool, http_code: int, data: array<string, mixed>}
 */
function procesar_guardado_informe(PDO $pdo, array $payload): array
{
    if (!array_key_exists('resumen', $payload) || !is_string($payload['resumen'])) {
        return [
            'ok'        => false,
            'http_code' => 422,
            'data'      => ['ok' => false, 'error' => 'RESUMEN_INVALIDO', 'detalle' => 'El campo resumen es obligatorio y debe ser texto.'],
        ];
    }

    $resumen = trim($payload['resumen']);
    if ($resumen === '') {
        return [
            'ok'        => false,
            'http_code' => 422,
            'data'      => ['ok' => false, 'error' => 'RESUMEN_VACIO', 'detalle' => 'El campo resumen no puede estar vacío.'],
        ];
    }

    if (mb_strlen($resumen, 'UTF-8') > 1000) {
        return [
            'ok'        => false,
            'http_code' => 422,
            'data'      => ['ok' => false, 'error' => 'RESUMEN_EXCEDE_LIMITE', 'detalle' => 'El campo resumen debe tener como máximo 1000 caracteres.'],
        ];
    }

    if (!array_key_exists('total_vacios', $payload) || (!is_int($payload['total_vacios']) && !ctype_digit((string)$payload['total_vacios']))) {
        return [
            'ok'        => false,
            'http_code' => 422,
            'data'      => ['ok' => false, 'error' => 'TOTAL_VACIOS_INVALIDO', 'detalle' => 'El campo total_vacios debe ser un entero >= 0.'],
        ];
    }

    $totalVacios = (int)$payload['total_vacios'];
    if ($totalVacios < 0) {
        return [
            'ok'        => false,
            'http_code' => 422,
            'data'      => ['ok' => false, 'error' => 'TOTAL_VACIOS_NEGATIVO', 'detalle' => 'El campo total_vacios no puede ser negativo.'],
        ];
    }

    $fechaGeneracion = (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');
    $stmt = $pdo->prepare(
        'INSERT INTO informes (resumen, total_vacios, fecha_generacion) VALUES (?, ?, ?)'
    );
    $stmt->execute([$resumen, $totalVacios, $fechaGeneracion]);

    return [
        'ok'        => true,
        'http_code' => 201,
        'data'      => [
            'ok'               => true,
            'id'               => (int)$pdo->lastInsertId(),
            'total_vacios'     => $totalVacios,
            'fecha_generacion' => $fechaGeneracion,
        ],
    ];
}

if (realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        echo json_encode([
            'ok'    => false,
            'error' => 'METODO_NO_PERMITIDO',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $raw = file_get_contents('php://input');
    $decoded = is_string($raw) ? json_decode($raw, true) : null;

    if (!is_array($decoded)) {
        http_response_code(400);
        echo json_encode([
            'ok'      => false,
            'error'   => 'JSON_INVALIDO',
            'detalle' => 'El cuerpo de la petición debe ser un objeto JSON válido.',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    try {
        $pdo = obtenerConexionPDO();
        $res = procesar_guardado_informe($pdo, $decoded);
        http_response_code($res['http_code']);
        echo json_encode($res['data'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode([
            'ok'      => false,
            'error'   => 'ERROR_INTERNO',
            'detalle' => 'No fue posible guardar el informe en la base de datos.',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
