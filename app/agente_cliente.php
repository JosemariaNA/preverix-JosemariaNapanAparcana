<?php
declare(strict_types=1);

/**
 * PREVERIX PMV — Cliente del Agente Estratega R01 con Gemini Function Calling.
 *
 * - Lee `prompts/estratega_v1.md` como systemInstruction.
 * - Declara las 4 herramientas de solo lectura (`buscar_cargos`, `ver_afirmaciones`,
 *   `ver_vacios`, `ver_expediente`) y ejecuta un bucle seguro de máximo 5 iteraciones.
 */

require_once __DIR__ . '/gemini_client.php';
require_once __DIR__ . '/herramientas_agente.php';

const ESTRATEGA_MAX_ITERACIONES_HERRAMIENTA = 5;

/**
 * Carga la sección "## Prompt del sistema" desde prompts/estratega_v1.md.
 */
function cargarPromptEstrategaV1(): string
{
    $ruta = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'prompts' . DIRECTORY_SEPARATOR . 'estratega_v1.md';
    if (!is_readable($ruta)) {
        return 'Eres el Agente Estratega R01 de PREVERIX. Usa únicamente tus herramientas de solo lectura antes de responder.';
    }

    $contenido = file_get_contents($ruta);
    if ($contenido === false) {
        return 'Eres el Agente Estratega R01 de PREVERIX. Usa únicamente tus herramientas de solo lectura antes de responder.';
    }

    $marcador = '## Prompt del sistema';
    $pos = strpos($contenido, $marcador);
    if ($pos === false) {
        return trim($contenido);
    }

    return trim(substr($contenido, $pos + strlen($marcador)));
}

/**
 * Declaraciones de las 4 herramientas de solo lectura para Gemini Function Calling.
 *
 * @return array<int, array<string, mixed>>
 */
function obtenerDeclaracionesHerramientasEstratega(): array
{
    return [
        [
            'name'        => 'buscar_cargos',
            'description' => 'Busca cargos en MySQL (solo lectura) y devuelve título literal, traducción al español y estado de evidencia más reciente.',
            'parameters'  => [
                'type'       => 'OBJECT',
                'properties' => [
                    'familia' => [
                        'type'        => 'STRING',
                        'description' => 'Filtro opcional: Compras, Contratos, Tecnico o Logistica.',
                    ],
                    'nivel' => [
                        'type'        => 'STRING',
                        'description' => 'Filtro opcional: Gerencia, Jefatura u Operativo.',
                    ],
                    'solo_sin_titular' => [
                        'type'        => 'BOOLEAN',
                        'description' => 'Si es true, devuelve solo cargos sin vínculo vigente.',
                    ],
                ],
            ],
        ],
        [
            'name'        => 'ver_afirmaciones',
            'description' => 'Devuelve las afirmaciones de un cargo o persona (por ID numérico, C-<id>, P-<id> o nombre/título) con estado, vigencia, fuente y fechas.',
            'parameters'  => [
                'type'       => 'OBJECT',
                'properties' => [
                    'codigo_entidad' => [
                        'type'        => 'STRING',
                        'description' => 'ID o código de entidad (ej. "C-1", "P-2", "1" o parte del nombre).',
                    ],
                ],
                'required' => ['codigo_entidad'],
            ],
        ],
        [
            'name'        => 'ver_vacios',
            'description' => 'Ejecuta el auditor determinista de la matriz 3x3 y devuelve los vacíos declarados con motivo, tarea correctiva y regla de cierre.',
            'parameters'  => [
                'type'       => 'OBJECT',
                'properties' => (object)[],
            ],
        ],
        [
            'name'        => 'ver_expediente',
            'description' => 'Devuelve la ficha del expediente del caso y las 6 acciones R01 registradas con su estado actual.',
            'parameters'  => [
                'type'       => 'OBJECT',
                'properties' => (object)[],
            ],
        ],
    ];
}

/**
 * Despacha una llamada de herramienta exclusivamente a las 4 funciones de solo lectura.
 *
 * @param array<string, mixed> $args
 * @return array<string, mixed>
 */
function ejecutarHerramientaEstratega(string $nombre, array $args): array
{
    return match ($nombre) {
        'buscar_cargos' => buscar_cargos(
            isset($args['familia']) ? (string)$args['familia'] : null,
            isset($args['nivel']) ? (string)$args['nivel'] : null,
            (bool)($args['solo_sin_titular'] ?? false)
        ),
        'ver_afirmaciones' => ver_afirmaciones((string)($args['codigo_entidad'] ?? '')),
        'ver_vacios'       => ver_vacios(),
        'ver_expediente'   => ver_expediente(),
        default            => ['error' => "Herramienta no autorizada: {$nombre}"],
    };
}

/**
 * Ejecuta una petición POST cURL hacia Gemini devolviendo la respuesta JSON completa.
 *
 * @param array<string, mixed> $payload
 * @return array{ok: bool, http_code: int, body: ?array<string, mixed>, error: ?string}
 */
function ejecutarCurlGeminiRaw(string $apiKey, string $modelo, array $payload): array
{
    $url = sprintf(
        'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent?key=%s',
        rawurlencode($modelo),
        rawurlencode($apiKey)
    );

    $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($jsonPayload === false) {
        return ['ok' => false, 'http_code' => 0, 'body' => null, 'error' => 'No se pudo codificar el payload JSON para Gemini.'];
    }

    $ch = curl_init($url);
    if ($ch === false) {
        return ['ok' => false, 'http_code' => 0, 'body' => null, 'error' => 'No se pudo inicializar cURL en PHP.'];
    }

    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json; charset=utf-8'],
        CURLOPT_POSTFIELDS     => $jsonPayload,
        CURLOPT_TIMEOUT        => 45,
        CURLOPT_CONNECTTIMEOUT => 10,
    ]);

    $raw = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($raw === false) {
        return ['ok' => false, 'http_code' => $httpCode, 'body' => null, 'error' => 'Error de red cURL hacia Gemini: ' . $curlErr];
    }

    $decoded = json_decode($raw, true);
    if ($httpCode < 200 || $httpCode >= 300) {
        $msgApi = is_array($decoded) ? (string)($decoded['error']['message'] ?? $raw) : $raw;
        return ['ok' => false, 'http_code' => $httpCode, 'body' => null, 'error' => "Gemini devolvió HTTP {$httpCode}: {$msgApi}"];
    }

    if (!is_array($decoded)) {
        return ['ok' => false, 'http_code' => $httpCode, 'body' => null, 'error' => 'Respuesta JSON inválida de Gemini.'];
    }

    return ['ok' => true, 'http_code' => $httpCode, 'body' => $decoded, 'error' => null];
}

/**
 * Ejecuta un turno del Agente Estratega R01 con function calling (máximo 5 iteraciones de herramienta).
 *
 * @param array<int, array{rol: string, texto: string}> $historialMensajes
 * @return array{
 *   ok: bool,
 *   respuesta: string,
 *   herramientas_invocadas: array<int, array{nombre: string, args: array<string, mixed>, iteracion: int}>,
 *   iteraciones: int,
 *   error: ?string
 * }
 */
function ejecutarTurnoAgenteEstratega(
    array $historialMensajes,
    string $mensajeUsuario,
    bool $modoPlanJson = false,
    string $modelo = ''
): array {
    $apiKey = obtenerGeminiApiKey();
    if ($apiKey === '') {
        return [
            'ok'                     => false,
            'respuesta'              => '',
            'herramientas_invocadas' => [],
            'iteraciones'            => 0,
            'error'                  => 'GEMINI_API_KEY no está configurada en el archivo .env.',
        ];
    }

    if ($modelo === '') {
        $envVars = leerEnvLocal(dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env');
        $modeloEnv = getenv('GEMINI_MODEL');
        $modelo = is_string($modeloEnv) && trim($modeloEnv) !== ''
            ? trim($modeloEnv)
            : trim((string)($envVars['GEMINI_MODEL'] ?? 'gemini-3.5-flash-lite'));
        if ($modelo === '') {
            $modelo = 'gemini-3.5-flash-lite';
        }
    }

    $contents = [];
    foreach ($historialMensajes as $msg) {
        $rol = ($msg['rol'] ?? 'user') === 'model' ? 'model' : 'user';
        $texto = trim((string)($msg['texto'] ?? ''));
        if ($texto !== '') {
            $contents[] = [
                'role'  => $rol,
                'parts' => [['text' => $texto]],
            ];
        }
    }

    $contents[] = [
        'role'  => 'user',
        'parts' => [['text' => $mensajeUsuario]],
    ];

    $promptSistema = cargarPromptEstrategaV1();
    if ($modoPlanJson) {
        $promptSistema .= "\n\nINSTRUCCIÓN ADICIONAL: El usuario solicita generar el plan R01. Después de consultar las herramientas necesarias, devuelve ÚNICAMENTE el JSON válido con las claves exactas plan_r01, vacios_que_limitan_el_plan y advertencia (sin texto adicional ni bloques markdown).";
    }

    $tools = [
        ['functionDeclarations' => obtenerDeclaracionesHerramientasEstratega()],
    ];

    $herramientasInvocadas = [];

    for ($iter = 1; $iter <= ESTRATEGA_MAX_ITERACIONES_HERRAMIENTA + 1; $iter++) {
        $payload = [
            'systemInstruction' => [
                'parts' => [['text' => $promptSistema]],
            ],
            'contents'          => $contents,
            'generationConfig'  => [
                'temperature' => 0.1,
            ],
        ];

        // Solo permitimos llamadas a herramientas durante las primeras 5 iteraciones.
        if ($iter <= ESTRATEGA_MAX_ITERACIONES_HERRAMIENTA) {
            $payload['tools'] = $tools;
        }

        $res = ejecutarCurlGeminiRaw($apiKey, $modelo, $payload);
        if (!$res['ok'] || !is_array($res['body'])) {
            return [
                'ok'                     => false,
                'respuesta'              => '',
                'herramientas_invocadas' => $herramientasInvocadas,
                'iteraciones'            => $iter,
                'error'                  => $res['error'] ?? 'Error al comunicarse con Gemini.',
            ];
        }

        $contentModel = $res['body']['candidates'][0]['content'] ?? null;
        $parts = is_array($contentModel) && isset($contentModel['parts']) && is_array($contentModel['parts'])
            ? $contentModel['parts']
            : [];

        $functionCalls = [];
        $textos = [];
        $partsNormalizadas = [];
        foreach ($parts as $part) {
            if (is_array($part) && isset($part['functionCall']) && is_array($part['functionCall'])) {
                $part['functionCall']['args'] = (object) ($part['functionCall']['args'] ?? []);
                $functionCalls[] = $part['functionCall'];
                $partsNormalizadas[] = $part;
            } elseif (is_array($part) && isset($part['text']) && is_string($part['text'])) {
                $textos[] = $part['text'];
                $partsNormalizadas[] = $part;
            } elseif (is_array($part)) {
                $partsNormalizadas[] = $part;
            }
        }

        if ($functionCalls !== [] && $iter <= ESTRATEGA_MAX_ITERACIONES_HERRAMIENTA) {
            $contents[] = [
                'role'  => 'model',
                'parts' => $partsNormalizadas,
            ];

            $responseParts = [];
            foreach ($functionCalls as $fc) {
                $nombreTool = (string)($fc['name'] ?? '');
                $argsTool = (array)($fc['args'] ?? []);
                $resultadoTool = ejecutarHerramientaEstratega($nombreTool, $argsTool);

                $herramientasInvocadas[] = [
                    'nombre'    => $nombreTool,
                    'args'      => $argsTool,
                    'iteracion' => $iter,
                ];

                $responseParts[] = [
                    'functionResponse' => [
                        'name'     => $nombreTool,
                        'response' => (object)['result' => $resultadoTool],
                    ],
                ];
            }

            $contents[] = [
                'role'  => 'user',
                'parts' => $responseParts,
            ];
            continue;
        }

        $respuestaFinal = trim(implode("\n", $textos));
        if ($respuestaFinal === '') {
            return [
                'ok'                     => false,
                'respuesta'              => '',
                'herramientas_invocadas' => $herramientasInvocadas,
                'iteraciones'            => $iter,
                'error'                  => 'Gemini no devolvió texto de respuesta ni llamadas a herramientas válidas.',
            ];
        }

        return [
            'ok'                     => true,
            'respuesta'              => $respuestaFinal,
            'herramientas_invocadas' => $herramientasInvocadas,
            'iteraciones'            => $iter,
            'error'                  => null,
        ];
    }

    return [
        'ok'                     => false,
        'respuesta'              => '',
        'herramientas_invocadas' => $herramientasInvocadas,
        'iteraciones'            => ESTRATEGA_MAX_ITERACIONES_HERRAMIENTA,
        'error'                  => 'Se alcanzó el máximo de 5 iteraciones de herramientas sin obtener respuesta final.',
    ];
}
