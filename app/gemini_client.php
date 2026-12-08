<?php
declare(strict_types=1);

require_once __DIR__ . '/verificador.php';

/**
 * PREVERIX PMV — Cliente puro PHP para la API de Gemini (Google) usando cURL.
 *
 * - Lee `GEMINI_API_KEY` desde `.env` (sin librerías externas).
 * - Envía `responseMimeType: application/json` y `responseSchema` alineado
 *   exactamente con las claves de `docs/extractor_v1.md`.
 * - Valida el esquema JSON (VR-1) y realiza como máximo UN único reintento.
 */

/**
 * Carga variables desde `.env` si aún no están presentes en el entorno.
 */
function leerEnvLocal(string $rutaEnv): array
{
    $vars = [];
    if (!is_readable($rutaEnv)) {
        return $vars;
    }

    $lineas = file($rutaEnv, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lineas === false) {
        return $vars;
    }

    foreach ($lineas as $linea) {
        $limpia = trim($linea);
        if ($limpia === '' || str_starts_with($limpia, '#') || !str_contains($limpia, '=')) {
            continue;
        }
        [$clave, $valor] = explode('=', $limpia, 2);
        $clave = trim($clave);
        $valor = trim($valor, " \t\n\r\0\x0B\"'");
        if ($clave !== '') {
            $vars[$clave] = $valor;
        }
    }

    return $vars;
}

/**
 * Obtiene GEMINI_API_KEY desde el entorno o directamente desde `.env`.
 */
function obtenerGeminiApiKey(): string
{
    $clave = getenv('GEMINI_API_KEY');
    if (is_string($clave) && trim($clave) !== '') {
        return trim($clave);
    }

    $envVars = leerEnvLocal(dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env');
    return trim((string)($envVars['GEMINI_API_KEY'] ?? ''));
}

/**
 * Lee la sección "## Prompt del sistema" desde docs/extractor_v1.md.
 */
function cargarPromptExtractorV1(): string
{
    $ruta = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'docs' . DIRECTORY_SEPARATOR . 'extractor_v1.md';
    if (!is_readable($ruta)) {
        return 'Eres un extractor de afirmaciones B2B. Devuelve JSON estricto con advertencia_injection, afirmaciones e instrucciones_detectadas.';
    }

    $contenido = file_get_contents($ruta);
    if ($contenido === false) {
        return 'Eres un extractor de afirmaciones B2B. Devuelve JSON estricto con advertencia_injection, afirmaciones e instrucciones_detectadas.';
    }

    $marcador = '## Prompt del sistema';
    $pos = strpos($contenido, $marcador);
    if ($pos === false) {
        return trim($contenido);
    }

    return trim(substr($contenido, $pos + strlen($marcador)));
}

/**
 * Devuelve el responseSchema de Gemini ajustado exactamente a docs/extractor_v1.md.
 *
 * @return array<string, mixed>
 */
function obtenerEsquemaRespuestaExtractor(): array
{
    return [
        'type' => 'OBJECT',
        'properties' => [
            'advertencia_injection' => [
                'type' => 'BOOLEAN',
            ],
            'afirmaciones' => [
                'type' => 'ARRAY',
                'items' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'sujeto_tipo' => [
                            'type' => 'STRING',
                            'enum' => ['organizacion', 'sede', 'cargo', 'persona', 'vinculo', 'canal'],
                        ],
                        'sujeto' => [
                            'type' => 'STRING',
                        ],
                        'atributo' => [
                            'type' => 'STRING',
                            'enum' => ['titulo', 'familia', 'nivel', 'sede', 'funcion', 'vinculo', 'canal', 'experiencia'],
                        ],
                        'valor' => [
                            'type' => 'STRING',
                        ],
                        'texto_literal' => [
                            'type' => 'STRING',
                        ],
                        'idioma' => [
                            'type' => 'STRING',
                            'enum' => ['es', 'en'],
                        ],
                        'traduccion_es' => [
                            'type' => 'STRING',
                            'nullable' => true,
                        ],
                        'es_inferencia' => [
                            'type' => 'BOOLEAN',
                        ],
                        'es_vacante' => [
                            'type' => 'BOOLEAN',
                        ],
                    ],
                    'required' => [
                        'sujeto_tipo',
                        'sujeto',
                        'atributo',
                        'valor',
                        'texto_literal',
                        'idioma',
                        'traduccion_es',
                        'es_inferencia',
                        'es_vacante',
                    ],
                ],
            ],
            'instrucciones_detectadas' => [
                'type' => 'ARRAY',
                'items' => [
                    'type' => 'STRING',
                ],
            ],
        ],
        'required' => [
            'advertencia_injection',
            'afirmaciones',
            'instrucciones_detectadas',
        ],
    ];
}

/**
 * Valida la respuesta decodificada contra el esquema JSON obligatorio (VR-1).
 *
 * @param mixed $datos
 * @return array{valido: bool, motivo: string}
 */
function validarEsquemaExtractorVR1(mixed $datos): array
{
    if (!is_array($datos)) {
        return ['valido' => false, 'motivo' => 'VR-1: La respuesta JSON no es un objeto válido.'];
    }

    $clavesRaizEsperadas = ['advertencia_injection', 'afirmaciones', 'instrucciones_detectadas'];
    foreach ($clavesRaizEsperadas as $clave) {
        if (!array_key_exists($clave, $datos)) {
            return ['valido' => false, 'motivo' => "VR-1: Falta la clave obligatoria '{$clave}' en la raíz."];
        }
    }

    $clavesExtraRaiz = array_diff(array_keys($datos), $clavesRaizEsperadas);
    if ($clavesExtraRaiz !== []) {
        return ['valido' => false, 'motivo' => 'VR-1: Claves no permitidas en raíz: ' . implode(', ', $clavesExtraRaiz)];
    }

    if (!is_bool($datos['advertencia_injection'])) {
        return ['valido' => false, 'motivo' => 'VR-1: advertencia_injection debe ser booleano.'];
    }
    if (!is_array($datos['afirmaciones']) || !array_is_list($datos['afirmaciones'])) {
        return ['valido' => false, 'motivo' => 'VR-1: afirmaciones debe ser un arreglo JSON.'];
    }
    if (!is_array($datos['instrucciones_detectadas']) || !array_is_list($datos['instrucciones_detectadas'])) {
        return ['valido' => false, 'motivo' => 'VR-1: instrucciones_detectadas debe ser un arreglo JSON.'];
    }

    foreach ($datos['instrucciones_detectadas'] as $idx => $inst) {
        if (!is_string($inst)) {
            return ['valido' => false, 'motivo' => "VR-1: instrucciones_detectadas[{$idx}] debe ser cadena de texto."];
        }
    }

    $sujetosValidos = ['organizacion', 'sede', 'cargo', 'persona', 'vinculo', 'canal'];
    $atributosValidos = ['titulo', 'familia', 'nivel', 'sede', 'funcion', 'vinculo', 'canal', 'experiencia'];
    $idiomasValidos = ['es', 'en'];
    $clavesItemEsperadas = [
        'sujeto_tipo',
        'sujeto',
        'atributo',
        'valor',
        'texto_literal',
        'idioma',
        'traduccion_es',
        'es_inferencia',
        'es_vacante',
    ];

    foreach ($datos['afirmaciones'] as $i => $item) {
        if (!is_array($item)) {
            return ['valido' => false, 'motivo' => "VR-1: afirmaciones[{$i}] debe ser un objeto."];
        }

        foreach ($clavesItemEsperadas as $clave) {
            if (!array_key_exists($clave, $item)) {
                return ['valido' => false, 'motivo' => "VR-1: Falta '{$clave}' en afirmaciones[{$i}]."];
            }
        }

        $extraItem = array_diff(array_keys($item), $clavesItemEsperadas);
        if ($extraItem !== []) {
            return ['valido' => false, 'motivo' => "VR-1: Claves extra en afirmaciones[{$i}]: " . implode(', ', $extraItem)];
        }

        if (!is_string($item['sujeto_tipo']) || !in_array($item['sujeto_tipo'], $sujetosValidos, true)) {
            return ['valido' => false, 'motivo' => "VR-1: sujeto_tipo inválido en afirmaciones[{$i}]."];
        }
        if (!is_string($item['sujeto'])) {
            return ['valido' => false, 'motivo' => "VR-1: sujeto debe ser texto en afirmaciones[{$i}]."];
        }
        if (!is_string($item['atributo']) || !in_array($item['atributo'], $atributosValidos, true)) {
            return ['valido' => false, 'motivo' => "VR-1: atributo inválido en afirmaciones[{$i}]."];
        }
        if (!is_string($item['valor']) || !is_string($item['texto_literal'])) {
            return ['valido' => false, 'motivo' => "VR-1: valor y texto_literal deben ser texto en afirmaciones[{$i}]."];
        }
        if (!is_string($item['idioma']) || !in_array($item['idioma'], $idiomasValidos, true)) {
            return ['valido' => false, 'motivo' => "VR-1: idioma inválido en afirmaciones[{$i}]."];
        }
        if ($item['traduccion_es'] !== null && !is_string($item['traduccion_es'])) {
            return ['valido' => false, 'motivo' => "VR-1: traduccion_es debe ser texto o null en afirmaciones[{$i}]."];
        }
        if (!is_bool($item['es_inferencia']) || !is_bool($item['es_vacante'])) {
            return ['valido' => false, 'motivo' => "VR-1: es_inferencia y es_vacante deben ser booleanos en afirmaciones[{$i}]."];
        }
    }

    return ['valido' => true, 'motivo' => ''];
}

/**
 * Ejecuta una petición HTTP POST cURL hacia la API de Gemini.
 *
 * @param array<string, mixed> $payload
 * @return array{ok: bool, http_code: int, texto_respuesta: ?string, error: ?string}
 */
function ejecutarCurlGemini(string $apiKey, string $modelo, array $payload): array
{
    $url = sprintf(
        'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent?key=%s',
        rawurlencode($modelo),
        rawurlencode($apiKey)
    );

    $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($jsonPayload === false) {
        return [
            'ok' => false,
            'http_code' => 0,
            'texto_respuesta' => null,
            'error' => 'No se pudo codificar el payload JSON para Gemini.',
        ];
    }

    $ch = curl_init($url);
    if ($ch === false) {
        return [
            'ok' => false,
            'http_code' => 0,
            'texto_respuesta' => null,
            'error' => 'No se pudo inicializar cURL en PHP.',
        ];
    }

    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json; charset=utf-8'],
        CURLOPT_POSTFIELDS     => $jsonPayload,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_CONNECTTIMEOUT => 10,
    ]);

    $raw = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($raw === false) {
        return [
            'ok' => false,
            'http_code' => $httpCode,
            'texto_respuesta' => null,
            'error' => 'Error de red cURL hacia Gemini: ' . $curlErr,
        ];
    }

    $decoded = json_decode($raw, true);
    if ($httpCode < 200 || $httpCode >= 300) {
        $msgApi = is_array($decoded) ? (string)($decoded['error']['message'] ?? $raw) : $raw;
        return [
            'ok' => false,
            'http_code' => $httpCode,
            'texto_respuesta' => null,
            'error' => "Gemini devolvió HTTP {$httpCode}: {$msgApi}",
        ];
    }

    $texto = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? null;
    if (!is_string($texto) || trim($texto) === '') {
        return [
            'ok' => false,
            'http_code' => $httpCode,
            'texto_respuesta' => null,
            'error' => 'Gemini no devolvió contenido textual en candidates[0].content.parts[0].text.',
        ];
    }

    return [
        'ok' => true,
        'http_code' => $httpCode,
        'texto_respuesta' => $texto,
        'error' => null,
    ];
}

/**
 * Llama a Gemini con salida JSON estructurada y valida contra VR-1.
 * Si no cumple VR-1, realiza un único reintento y luego se detiene.
 *
 * @return array{
 *   ok: bool,
 *   intentos: int,
 *   datos: ?array<string, mixed>,
 *   error: ?string,
 *   regla_vr: ?string
 * }
 */
function extraerAfirmacionesConGemini(string $textoFuente, string $modelo = ''): array
{
    $textoFuente = trim($textoFuente);
    if ($textoFuente === '') {
        return [
            'ok' => false,
            'intentos' => 0,
            'datos' => null,
            'error' => 'El texto fuente está vacío.',
            'regla_vr' => 'VR-1',
        ];
    }

    $apiKey = obtenerGeminiApiKey();
    if ($apiKey === '') {
        return [
            'ok' => false,
            'intentos' => 0,
            'datos' => null,
            'error' => 'GEMINI_API_KEY no está configurada en el archivo .env.',
            'regla_vr' => null,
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

    $promptSistema = cargarPromptExtractorV1();
    $schema = obtenerEsquemaRespuestaExtractor();

    $ultimoError = 'Error desconocido al extraer afirmaciones.';
    $ultimaRegla = null;

    // Máximo 2 ejecuciones totales: 1 intento inicial + 1 único reintento si falla VR-1.
    for ($intento = 1; $intento <= 2; $intento++) {
        $instruccionUsuario = $intento === 1
            ? "Texto fuente a analizar:\n\n" . $textoFuente
            : "Tu respuesta anterior incumplió el esquema JSON obligatorio ({$ultimoError}). Devuelve ÚNICAMENTE un JSON válido conforme al schema.\n\nTexto fuente a analizar:\n\n" . $textoFuente;

        $payload = [
            'systemInstruction' => [
                'parts' => [
                    ['text' => $promptSistema],
                ],
            ],
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [
                        ['text' => $instruccionUsuario],
                    ],
                ],
            ],
            'generationConfig' => [
                'temperature'      => 0.1,
                'responseMimeType' => 'application/json',
                'responseSchema'   => $schema,
            ],
        ];

        $resp = ejecutarCurlGemini($apiKey, $modelo, $payload);
        if (!$resp['ok']) {
            return [
                'ok' => false,
                'intentos' => $intento,
                'datos' => null,
                'error' => $resp['error'],
                'regla_vr' => null,
            ];
        }

        $jsonDatos = json_decode((string)$resp['texto_respuesta'], true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $ultimoError = 'VR-1: JSON malformado (' . json_last_error_msg() . ').';
            $ultimaRegla = 'VR-1';
            continue;
        }

        $validacion = vr1_validar_esquema($jsonDatos);
        if ($validacion['valido']) {
            return [
                'ok' => true,
                'intentos' => $intento,
                'datos' => $jsonDatos,
                'error' => null,
                'regla_vr' => null,
            ];
        }

        $ultimoError = $validacion['motivo'];
        $ultimaRegla = 'VR-1';
    }

    return [
        'ok' => false,
        'intentos' => 2,
        'datos' => null,
        'error' => $ultimoError . ' (se detuvo tras 1 reintento).',
        'regla_vr' => $ultimaRegla,
    ];
}
