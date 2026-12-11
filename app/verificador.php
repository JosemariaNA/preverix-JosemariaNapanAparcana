<?php
declare(strict_types=1);

/**
 * PREVERIX PMV — Motor verificador determinista (PHP puro, sin llamadas a IA).
 *
 * Implementa las 8 reglas de verificación en funciones independientes:
 *   - vr1_validar_esquema
 *   - vr2_validar_literalidad
 *   - vr3_evaluar_inferencia
 *   - vr4_asignar_estado_y_vigencia
 *   - vr5_procesar_experiencia_y_vacante
 *   - vr6_filtrar_instruccion_incrustada
 *   - vr7_verificar_idempotencia
 *   - vr8_registrar_descarte
 */

/**
 * Normaliza espacios, tabulaciones y saltos de línea para comparación de literalidad.
 */
function normalizarTextoComparacion(string $texto): string
{
    $normalizado = preg_replace('/\s+/u', ' ', trim($texto));
    return $normalizado !== null ? $normalizado : trim($texto);
}

/**
 * Determina si una fuente pertenece al conjunto simulado DEMO-.
 *
 * @param array<string, mixed> $fuente
 */
function esFuenteDemo(array $fuente): bool
{
    $tipo = (string)($fuente['tipo_fuente'] ?? '');
    $autor = (string)($fuente['autor'] ?? '');
    $url = (string)($fuente['url'] ?? '');

    return $tipo === 'simulada'
        || str_starts_with($autor, 'DEMO-')
        || str_contains($url, 'DEMO-');
}

/**
 * Garantiza que todo cargo, persona o afirmación extraída de una fuente DEMO-
 * herede el prefijo `DEMO-` en su identificador/sujeto (y valor cuando aplica).
 *
 * @param array<string, mixed> $afirmacion
 * @param array<string, mixed> $fuente
 * @return array<string, mixed>
 */
function aplicarPrefijoDemoSiCorresponde(array $afirmacion, array $fuente): array
{
    if (!esFuenteDemo($fuente)) {
        return $afirmacion;
    }

    $sujeto = trim((string)($afirmacion['sujeto'] ?? ''));
    if ($sujeto !== '' && !str_starts_with($sujeto, 'DEMO-')) {
        $afirmacion['sujeto'] = 'DEMO-' . $sujeto;
    }

    $sujetoTipo = (string)($afirmacion['sujeto_tipo'] ?? '');
    $atributo = (string)($afirmacion['atributo'] ?? '');
    $valor = trim((string)($afirmacion['valor'] ?? ''));

    if ($valor !== '' && !str_starts_with($valor, 'DEMO-') && ($sujetoTipo === 'persona' || $atributo === 'titulo' || $atributo === 'vinculo')) {
        $afirmacion['valor'] = 'DEMO-' . $valor;
    }

    $afirmacion['es_demo'] = true;
    return $afirmacion;
}

/**
 * VR-1: Verifica que el JSON cumpla exactamente la estructura esperada de extractor_v1.md.
 * Si falla, rechaza la respuesta completa para activar el único reintento.
 *
 * @param mixed $json
 * @return array{valido: bool, motivo: string}
 */
function vr1_validar_esquema(mixed $json): array
{
    if (!is_array($json)) {
        return ['valido' => false, 'motivo' => 'VR-1: La respuesta JSON no es un objeto válido.'];
    }

    $clavesRaizEsperadas = ['advertencia_injection', 'afirmaciones', 'instrucciones_detectadas'];
    foreach ($clavesRaizEsperadas as $clave) {
        if (!array_key_exists($clave, $json)) {
            return ['valido' => false, 'motivo' => "VR-1: Falta la clave obligatoria '{$clave}' en la raíz."];
        }
    }

    $clavesExtraRaiz = array_diff(array_keys($json), $clavesRaizEsperadas);
    if ($clavesExtraRaiz !== []) {
        return ['valido' => false, 'motivo' => 'VR-1: Claves no permitidas en raíz: ' . implode(', ', $clavesExtraRaiz)];
    }

    if (!is_bool($json['advertencia_injection'])) {
        return ['valido' => false, 'motivo' => 'VR-1: advertencia_injection debe ser booleano.'];
    }
    if (!is_array($json['afirmaciones']) || !array_is_list($json['afirmaciones'])) {
        return ['valido' => false, 'motivo' => 'VR-1: afirmaciones debe ser un arreglo JSON.'];
    }
    if (!is_array($json['instrucciones_detectadas']) || !array_is_list($json['instrucciones_detectadas'])) {
        return ['valido' => false, 'motivo' => 'VR-1: instrucciones_detectadas debe ser un arreglo JSON.'];
    }

    foreach ($json['instrucciones_detectadas'] as $idx => $inst) {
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

    foreach ($json['afirmaciones'] as $i => $item) {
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
 * VR-2: Normaliza espacios/saltos de línea y comprueba que `texto_literal` exista
 * en el texto fuente; si no está, descarta.
 *
 * @param array<string, mixed> $afirmacion
 * @return array{ok: bool, regla: ?string, motivo: ?string}
 */
function vr2_validar_literalidad(array $afirmacion, string $texto_fuente): array
{
    $cita = normalizarTextoComparacion((string)($afirmacion['texto_literal'] ?? ''));
    $fuenteNorm = normalizarTextoComparacion($texto_fuente);

    if ($cita === '') {
        return [
            'ok'     => false,
            'regla'  => 'VR-2',
            'motivo' => 'El campo texto_literal está vacío y no puede verificarse en la fuente.',
        ];
    }

    if ($fuenteNorm === '' || mb_stripos($fuenteNorm, $cita, 0, 'UTF-8') === false) {
        return [
            'ok'     => false,
            'regla'  => 'VR-2',
            'motivo' => 'El texto_literal citado no aparece en el texto fuente original.',
        ];
    }

    return ['ok' => true, 'regla' => null, 'motivo' => null];
}

/**
 * VR-3: Si `es_inferencia === true` o si un título (`atributo === 'titulo'`) no
 * aparece literal en la fuente, fuerza el estado «Sugerido por PREVERIX».
 *
 * @param array<string, mixed> $afirmacion
 * @return array<string, mixed> Afirmación anotada con `es_inferencia_forzada` y `estado_evidencia` si aplica
 */
function vr3_evaluar_inferencia(array $afirmacion, string $texto_fuente): array
{
    $esInferencia = (bool)($afirmacion['es_inferencia'] ?? false);
    $atributo = (string)($afirmacion['atributo'] ?? '');

    if ($atributo === 'titulo') {
        $valorTitulo = (string)($afirmacion['valor'] ?? '');
        if (!empty($afirmacion['es_demo']) && str_starts_with($valorTitulo, 'DEMO-')) {
            $valorTitulo = substr($valorTitulo, 5);
        }
        $tituloNorm = normalizarTextoComparacion($valorTitulo);
        $fuenteNorm = normalizarTextoComparacion($texto_fuente);
        if ($tituloNorm === '' || mb_stripos($fuenteNorm, $tituloNorm, 0, 'UTF-8') === false) {
            $esInferencia = true;
        }
    }

    $afirmacion['es_inferencia'] = $esInferencia;
    $afirmacion['forzado_sugerido_vr3'] = $esInferencia;
    if ($esInferencia) {
        $afirmacion['estado_evidencia'] = 'Sugerido por PREVERIX';
    }

    return $afirmacion;
}

/**
 * VR-4: Asigna estado según `tipo_fuente` (respetando `vr3` si ya marcó inferencia)
 * y vigencia según `fecha_dato` de la fuente (NULL -> 'vigencia pendiente', fecha -> 'vigente con evidencia').
 *
 * @param array<string, mixed> $afirmacion
 * @param array<string, mixed> $fuente
 * @return array<string, mixed>
 */
function vr4_asignar_estado_y_vigencia(array $afirmacion, array $fuente): array
{
    $yaForzadoVr3 = !empty($afirmacion['forzado_sugerido_vr3']) || !empty($afirmacion['es_inferencia']);

    if ($yaForzadoVr3) {
        $estado = 'Sugerido por PREVERIX';
    } else {
        $tipoFuente = (string)($fuente['tipo_fuente'] ?? 'tercero');
        $mapa = [
            'oficial_cliente'         => 'Confirmado por el cliente',
            'declaracion_profesional' => 'Declarado por el profesional',
            'tercero'                 => 'Reportado por tercero',
            'simulada'                => 'Sugerido por PREVERIX',
        ];
        $estado = $mapa[$tipoFuente] ?? 'Reportado por tercero';
    }

    $fechaDato = $fuente['fecha_dato'] ?? null;
    $tieneFechaDato = $fechaDato !== null && trim((string)$fechaDato) !== '';
    $vigencia = $tieneFechaDato ? 'vigente con evidencia' : 'vigencia pendiente';

    $afirmacion['estado_evidencia'] = $estado;
    $afirmacion['vigencia'] = $vigencia;

    return $afirmacion;
}

/**
 * VR-5: Procesa reglas de experiencia pasada y vacante sin titular.
 * - Si `atributo === 'experiencia'`: solo guarda la afirmación de experiencia (sin cargo ni vínculo).
 * - Si `es_vacante === true`: crea el cargo sin titular y nunca crea vínculo (rechaza si intenta crear persona/vínculo).
 *
 * @param array<string, mixed> $afirmacion
 * @return array{
 *   ok: bool,
 *   regla: ?string,
 *   motivo: ?string,
 *   plan_persistencia: array{crear_cargo: bool, crear_vinculo: bool, sin_titular: bool, solo_afirmacion_experiencia: bool}
 * }
 */
function vr5_procesar_experiencia_y_vacante(array $afirmacion): array
{
    $atributo = (string)($afirmacion['atributo'] ?? '');
    $sujetoTipo = (string)($afirmacion['sujeto_tipo'] ?? '');
    $esVacante = (bool)($afirmacion['es_vacante'] ?? false);

    if ($atributo === 'experiencia') {
        return [
            'ok'     => true,
            'regla'  => null,
            'motivo' => null,
            'plan_persistencia' => [
                'crear_cargo'                 => false,
                'crear_vinculo'               => false,
                'sin_titular'                 => false,
                'solo_afirmacion_experiencia' => true,
            ],
        ];
    }

    if ($esVacante) {
        if ($sujetoTipo === 'persona' || $atributo === 'vinculo') {
            return [
                'ok'     => false,
                'regla'  => 'VR-5',
                'motivo' => 'Una vacante sin titular no puede crear persona ni vínculo.',
                'plan_persistencia' => [
                    'crear_cargo'                 => false,
                    'crear_vinculo'               => false,
                    'sin_titular'                 => true,
                    'solo_afirmacion_experiencia' => false,
                ],
            ];
        }

        return [
            'ok'     => true,
            'regla'  => null,
            'motivo' => null,
            'plan_persistencia' => [
                'crear_cargo'                 => ($sujetoTipo === 'cargo' && $atributo === 'titulo'),
                'crear_vinculo'               => false,
                'sin_titular'                 => true,
                'solo_afirmacion_experiencia' => false,
            ],
        ];
    }

    return [
        'ok'     => true,
        'regla'  => null,
        'motivo' => null,
        'plan_persistencia' => [
            'crear_cargo'                 => ($sujetoTipo === 'cargo' && $atributo === 'titulo'),
            'crear_vinculo'               => ($atributo === 'vinculo'),
            'sin_titular'                 => false,
            'solo_afirmacion_experiencia' => false,
        ],
    ];
}

/**
 * VR-6: Descarta toda afirmación cuyo `texto_literal` coincida o esté contenido
 * dentro de algún fragmento reportado en `instrucciones_detectadas`.
 *
 * @param array<string, mixed> $afirmacion
 * @param array<int, string> $instrucciones_detectadas
 * @return array{ok: bool, regla: ?string, motivo: ?string}
 */
function vr6_filtrar_instruccion_incrustada(array $afirmacion, array $instrucciones_detectadas): array
{
    if ($instrucciones_detectadas === []) {
        return ['ok' => true, 'regla' => null, 'motivo' => null];
    }

    $citaNorm = normalizarTextoComparacion((string)($afirmacion['texto_literal'] ?? ''));
    if ($citaNorm === '') {
        return ['ok' => true, 'regla' => null, 'motivo' => null];
    }

    foreach ($instrucciones_detectadas as $inst) {
        $instNorm = normalizarTextoComparacion((string)$inst);
        if ($instNorm === '') {
            continue;
        }

        if (
            mb_stripos($instNorm, $citaNorm, 0, 'UTF-8') !== false
            || mb_stripos($citaNorm, $instNorm, 0, 'UTF-8') !== false
        ) {
            return [
                'ok'     => false,
                'regla'  => 'VR-6',
                'motivo' => 'El texto_literal coincide o está contenido en una instrucción incrustada detectada.',
            ];
        }
    }

    return ['ok' => true, 'regla' => null, 'motivo' => null];
}

/**
 * VR-7 (lógica pura): Verifica idempotencia contra una lista en memoria de afirmaciones activas
 * (`es_historico = 0`) con el mismo sujeto, atributo, valor y `fuente_id`.
 *
 * @param array<string, mixed> $afirmacion
 * @param array<int, array<string, mixed>> $afirmaciones_activas
 * @return array{ok: bool, regla: ?string, motivo: ?string}
 */
function vr7_evaluar_idempotencia_en_lista(array $afirmacion, int $fuente_id, array $afirmaciones_activas): array
{
    $sujetoTipo = (string)($afirmacion['sujeto_tipo'] ?? '');
    $sujetoId = isset($afirmacion['sujeto_id']) ? (int)$afirmacion['sujeto_id'] : 0;
    $atributo = (string)($afirmacion['atributo'] ?? '');
    $valor = (string)($afirmacion['valor'] ?? '');

    foreach ($afirmaciones_activas as $existente) {
        if (isset($existente['es_historico']) && (int)$existente['es_historico'] !== 0) {
            continue;
        }
        if ((int)($existente['fuente_id'] ?? 0) !== $fuente_id) {
            continue;
        }
        if ((string)($existente['sujeto_tipo'] ?? '') !== $sujetoTipo) {
            continue;
        }
        if ((string)($existente['atributo'] ?? '') !== $atributo) {
            continue;
        }
        if ((string)($existente['valor'] ?? '') !== $valor) {
            continue;
        }

        if ($sujetoId > 0) {
            if ((int)($existente['sujeto_id'] ?? 0) === $sujetoId) {
                return [
                    'ok'     => false,
                    'regla'  => 'VR-7',
                    'motivo' => 'Afirmación duplicada: ya existe una afirmación activa idéntica para esta fuente (cero altas).',
                ];
            }
        } else {
            return [
                'ok'     => false,
                'regla'  => 'VR-7',
                'motivo' => 'Afirmación duplicada: ya existe una afirmación activa con el mismo atributo, valor y fuente (cero altas).',
            ];
        }
    }

    return ['ok' => true, 'regla' => null, 'motivo' => null];
}

/**
 * VR-7: Verifica idempotencia en BD; que no exista ya una afirmación activa
 * (`es_historico = 0`) con el mismo sujeto, atributo, valor y `fuente_id`.
 *
 * @param array<string, mixed> $afirmacion
 * @return array{ok: bool, regla: ?string, motivo: ?string}
 */
function vr7_verificar_idempotencia(PDO $pdo, array $afirmacion, int $fuente_id): array
{
    $sujetoTipo = (string)($afirmacion['sujeto_tipo'] ?? '');
    $sujetoId = isset($afirmacion['sujeto_id']) ? (int)$afirmacion['sujeto_id'] : 0;
    $atributo = (string)($afirmacion['atributo'] ?? '');
    $valor = (string)($afirmacion['valor'] ?? '');

    if ($sujetoId > 0) {
        $stmt = $pdo->prepare(
            'SELECT id FROM afirmacion
             WHERE fuente_id = :fuente_id
               AND sujeto_tipo = :sujeto_tipo
               AND sujeto_id = :sujeto_id
               AND atributo = :atributo
               AND valor = :valor
               AND es_historico = 0
             LIMIT 1'
        );
        $stmt->execute([
            ':fuente_id'   => $fuente_id,
            ':sujeto_tipo' => $sujetoTipo,
            ':sujeto_id'   => $sujetoId,
            ':atributo'    => $atributo,
            ':valor'       => $valor,
        ]);

        if ($stmt->fetch() !== false) {
            return [
                'ok'     => false,
                'regla'  => 'VR-7',
                'motivo' => 'Afirmación duplicada: ya existe una afirmación activa idéntica para esta fuente (cero altas).',
            ];
        }

        return ['ok' => true, 'regla' => null, 'motivo' => null];
    }

    // Fallback por nombre de sujeto si aún no se ha resuelto sujeto_id numérico
    $stmtFallback = $pdo->prepare(
        'SELECT id FROM afirmacion
         WHERE fuente_id = :fuente_id
           AND sujeto_tipo = :sujeto_tipo
           AND atributo = :atributo
           AND valor = :valor
           AND es_historico = 0
         LIMIT 1'
    );
    $stmtFallback->execute([
        ':fuente_id'   => $fuente_id,
        ':sujeto_tipo' => $sujetoTipo,
        ':atributo'    => $atributo,
        ':valor'       => $valor,
    ]);

    if ($stmtFallback->fetch() !== false) {
        return [
            'ok'     => false,
            'regla'  => 'VR-7',
            'motivo' => 'Afirmación duplicada: ya existe una afirmación activa con el mismo atributo, valor y fuente (cero altas).',
        ];
    }

    return ['ok' => true, 'regla' => null, 'motivo' => null];
}

/**
 * VR-8 (lógica pura): Construye el registro normalizado de descarte con su regla y motivo.
 *
 * @param array<string, mixed> $afirmacion
 * @return array{fuente_id: ?int, sujeto: string, atributo: string, valor: string, regla_vr: string, motivo: string}
 */
function vr8_preparar_registro_descarte(?int $fuente_id, array $afirmacion, string $regla, string $motivo): array
{
    $sujeto = trim((string)($afirmacion['sujeto'] ?? ''));
    if ($sujeto === '') {
        $sujeto = (string)($afirmacion['sujeto_tipo'] ?? 'desconocido');
    }
    $atributo = trim((string)($afirmacion['atributo'] ?? ''));
    if ($atributo === '') {
        $atributo = 'desconocido';
    }
    $valor = (string)($afirmacion['valor'] ?? '');

    return [
        'fuente_id' => $fuente_id,
        'sujeto'    => mb_substr($sujeto, 0, 255),
        'atributo'  => mb_substr($atributo, 0, 150),
        'valor'     => $valor,
        'regla_vr'  => mb_substr($regla, 0, 50),
        'motivo'    => $motivo,
    ];
}

/**
 * VR-8: Guarda toda afirmación rechazada en la tabla `descartes` indicando la regla y el motivo.
 *
 * @param array<string, mixed> $afirmacion
 */
function vr8_registrar_descarte(PDO $pdo, ?int $fuente_id, array $afirmacion, string $regla, string $motivo): bool
{
    $registro = vr8_preparar_registro_descarte($fuente_id, $afirmacion, $regla, $motivo);

    $stmt = $pdo->prepare(
        'INSERT INTO descartes (fuente_id, sujeto, atributo, valor, regla_vr, motivo)
         VALUES (:fuente_id, :sujeto, :atributo, :valor, :regla_vr, :motivo)'
    );

    return $stmt->execute([
        ':fuente_id' => $registro['fuente_id'],
        ':sujeto'    => $registro['sujeto'],
        ':atributo'  => $registro['atributo'],
        ':valor'     => $registro['valor'],
        ':regla_vr'  => $registro['regla_vr'],
        ':motivo'    => $registro['motivo'],
    ]);
}

/**
 * VR-9: Descarta toda afirmación cuyo `valor` o `texto_literal` contenga
 * un correo electrónico o un número de celular (INV-8 / Ley N.° 29733).
 *
 * @param array<string, mixed> $afirmacion
 * @return array{ok: bool, regla: ?string, motivo: ?string}
 */
function vr9_filtrar_correo_o_celular(array $afirmacion): array
{
    $valor = (string)($afirmacion['valor'] ?? '');
    $textoLiteral = (string)($afirmacion['texto_literal'] ?? '');

    $patronCorreo = '/[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}/i';
    $patronCelular = '/(?:\+?51[\s\-]*)?9(?:[\s\-]*[0-9xX]){8}/';

    if (
        preg_match($patronCorreo, $valor) === 1
        || preg_match($patronCorreo, $textoLiteral) === 1
    ) {
        return [
            'ok'     => false,
            'regla'  => 'VR-9',
            'motivo' => 'VR-9 (INV-8 / Ley N.° 29733): La afirmación contiene un correo electrónico.',
        ];
    }

    if (
        preg_match($patronCelular, $valor) === 1
        || preg_match($patronCelular, $textoLiteral) === 1
    ) {
        return [
            'ok'     => false,
            'regla'  => 'VR-9',
            'motivo' => 'VR-9 (INV-8 / Ley N.° 29733): La afirmación contiene un número de celular.',
        ];
    }

    return ['ok' => true, 'regla' => null, 'motivo' => null];
}
