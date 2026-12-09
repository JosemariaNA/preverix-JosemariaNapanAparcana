<?php
declare(strict_types=1);

/**
 * PREVERIX PMV — Validador determinista del Plan R01 en PHP puro (SIN IA).
 *
 * Verifica:
 *   - Estructura JSON raíz (`plan_r01`, `vacios_que_limitan_el_plan`, `advertencia`).
 *   - `plan_r01` contiene entre 5 y 8 pasos.
 *   - Cada paso tiene `afirmaciones_citadas` no vacío.
 *   - `pertinencia` y `confianza` están en campos separados y pertenecen a sus dominios válidos.
 */

const PLAN_R01_PERTINENCIAS_VALIDAS = ['alta', 'media', 'baja'];

const PLAN_R01_CONFIANZAS_VALIDAS = [
    'Confirmado por el cliente',
    'Declarado por el profesional',
    'Corroborado por fuentes independientes',
    'Reportado por tercero',
    'Sugerido por PREVERIX',
    'Pendiente o en conflicto',
    'Validado por el usuario',
    'Sin evidencia',
];

/**
 * Limpia posibles cercas markdown ```json ... ``` alrededor de una respuesta JSON.
 */
function limpiarCercasJsonPlan(string $texto): string
{
    $limpio = trim($texto);
    if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/is', $limpio, $m) === 1) {
        return trim($m[1]);
    }
    return $limpio;
}

/**
 * Valida una propuesta de Plan R01 en código PHP puro.
 *
 * @param string|array<string, mixed> $json
 * @return array{valido: bool, motivo: string, datos: ?array<string, mixed>}
 */
function validar_plan_r01(string|array $json): array
{
    if (is_string($json)) {
        $limpio = limpiarCercasJsonPlan($json);
        if ($limpio === '') {
            return ['valido' => false, 'motivo' => 'La respuesta del agente está vacía; se esperaba JSON del Plan R01.', 'datos' => null];
        }
        $datos = json_decode($limpio, true);
        if (!is_array($datos)) {
            return ['valido' => false, 'motivo' => 'El texto recibido no es un JSON válido: ' . json_last_error_msg(), 'datos' => null];
        }
    } else {
        $datos = $json;
    }

    $clavesRaiz = ['plan_r01', 'vacios_que_limitan_el_plan', 'advertencia'];
    foreach ($clavesRaiz as $clave) {
        if (!array_key_exists($clave, $datos)) {
            return ['valido' => false, 'motivo' => "Falta la clave obligatoria '{$clave}' en la raíz del JSON.", 'datos' => null];
        }
    }

    if (!is_array($datos['plan_r01']) || !array_is_list($datos['plan_r01'])) {
        return ['valido' => false, 'motivo' => "'plan_r01' debe ser un arreglo JSON de pasos.", 'datos' => null];
    }

    $totalPasos = count($datos['plan_r01']);
    if ($totalPasos < 5 || $totalPasos > 8) {
        return [
            'valido' => false,
            'motivo' => "El plan debe tener entre 5 y 8 pasos; se recibieron {$totalPasos}.",
            'datos'  => null,
        ];
    }

    if (!is_array($datos['vacios_que_limitan_el_plan']) || !array_is_list($datos['vacios_que_limitan_el_plan'])) {
        return ['valido' => false, 'motivo' => "'vacios_que_limitan_el_plan' debe ser un arreglo JSON.", 'datos' => null];
    }

    foreach ($datos['vacios_que_limitan_el_plan'] as $idxV => $vacio) {
        if (!is_string($vacio) || trim($vacio) === '') {
            return ['valido' => false, 'motivo' => "vacios_que_limitan_el_plan[{$idxV}] debe ser un texto no vacío.", 'datos' => null];
        }
    }

    if (!is_string($datos['advertencia']) || trim($datos['advertencia']) === '') {
        return ['valido' => false, 'motivo' => "'advertencia' debe ser una cadena de texto no vacía.", 'datos' => null];
    }

    $camposPaso = [
        'paso',
        'accion',
        'cargo_o_canal',
        'pertinencia',
        'confianza',
        'afirmaciones_citadas',
        'es_verificacion',
        'simulado',
    ];

    foreach ($datos['plan_r01'] as $i => $paso) {
        $num = $i + 1;
        if (!is_array($paso)) {
            return ['valido' => false, 'motivo' => "El paso #{$num} no es un objeto JSON válido.", 'datos' => null];
        }

        foreach ($camposPaso as $campo) {
            if (!array_key_exists($campo, $paso)) {
                return ['valido' => false, 'motivo' => "Falta el campo '{$campo}' en el paso #{$num}.", 'datos' => null];
            }
        }

        if (!is_int($paso['paso']) && !ctype_digit((string)$paso['paso'])) {
            return ['valido' => false, 'motivo' => "El campo 'paso' debe ser numérico en el paso #{$num}.", 'datos' => null];
        }

        if (!is_string($paso['accion']) || trim($paso['accion']) === '') {
            return ['valido' => false, 'motivo' => "El campo 'accion' debe ser texto no vacío en el paso #{$num}.", 'datos' => null];
        }

        if (!is_string($paso['cargo_o_canal']) || trim($paso['cargo_o_canal']) === '') {
            return ['valido' => false, 'motivo' => "El campo 'cargo_o_canal' debe ser texto no vacío en el paso #{$num}.", 'datos' => null];
        }

        if (!is_string($paso['pertinencia'])) {
            return ['valido' => false, 'motivo' => "El campo 'pertinencia' debe ser texto en el paso #{$num}.", 'datos' => null];
        }
        $pertinenciaNorm = strtolower(trim($paso['pertinencia']));
        if (!in_array($pertinenciaNorm, PLAN_R01_PERTINENCIAS_VALIDAS, true)) {
            return [
                'valido' => false,
                'motivo' => "El campo 'pertinencia' en el paso #{$num} ('{$paso['pertinencia']}') debe ser 'alta', 'media' o 'baja'.",
                'datos'  => null,
            ];
        }

        if (!is_string($paso['confianza']) || trim($paso['confianza']) === '') {
            return ['valido' => false, 'motivo' => "El campo 'confianza' debe ser texto no vacío en el paso #{$num}.", 'datos' => null];
        }
        $confianzaTrim = trim($paso['confianza']);
        if (in_array(strtolower($confianzaTrim), PLAN_R01_PERTINENCIAS_VALIDAS, true)) {
            return [
                'valido' => false,
                'motivo' => "El paso #{$num} mezcla 'pertinencia' y 'confianza': 'confianza' debe indicar el estado de evidencia real, no '{$confianzaTrim}'.",
                'datos'  => null,
            ];
        }
        if (!in_array($confianzaTrim, PLAN_R01_CONFIANZAS_VALIDAS, true)) {
            return [
                'valido' => false,
                'motivo' => "El estado de 'confianza' en el paso #{$num} ('{$confianzaTrim}') no es un estado de evidencia oficial válido.",
                'datos'  => null,
            ];
        }

        if (!is_array($paso['afirmaciones_citadas']) || !array_is_list($paso['afirmaciones_citadas']) || count($paso['afirmaciones_citadas']) === 0) {
            return [
                'valido' => false,
                'motivo' => "El paso #{$num} debe incluir al menos una cita en 'afirmaciones_citadas'.",
                'datos'  => null,
            ];
        }
        foreach ($paso['afirmaciones_citadas'] as $idxC => $cita) {
            if ((!is_string($cita) && !is_int($cita)) || trim((string)$cita) === '') {
                return [
                    'valido' => false,
                    'motivo' => "La cita #{$idxC} de 'afirmaciones_citadas' en el paso #{$num} está vacía.",
                    'datos'  => null,
                ];
            }
        }

        if (!is_bool($paso['es_verificacion']) || !is_bool($paso['simulado'])) {
            return [
                'valido' => false,
                'motivo' => "Los campos 'es_verificacion' y 'simulado' deben ser booleanos en el paso #{$num}.",
                'datos'  => null,
            ];
        }
    }

    return [
        'valido' => true,
        'motivo' => '',
        'datos'  => $datos,
    ];
}
