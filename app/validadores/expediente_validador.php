<?php
declare(strict_types=1);

/**
 * PREVERIX PMV — Validador de servidor para P1 (Ficha de expediente).
 * Valida campos obligatorios (cliente, país, oferta, objetivo), catálogos
 * cerrados (INV-5) y prohibición de datos personales sensibles / redes sociales (INV-8).
 */
class ExpedienteValidador
{
    public const RUTAS_VALIDAS = ['R00', 'R01', 'R00_R01'];
    public const SECTORES_VALIDOS = ['Mineria', 'Energia', 'Construccion', 'Industria', 'Otro'];
    public const PROFUNDIDADES_VALIDAS = ['Estandar', 'Estrategico', 'Operativo'];
    public const ESTADOS_HITO_VALIDOS = [
        'pendiente',
        'cumplido',
        'R00_pendiente',
        'R00_cumplido',
        'R01_pendiente',
        'R01_cumplido',
    ];
    public const IDIOMAS_VALIDOS = ['es', 'en', 'es,en'];

    public const ESTADOS_EVIDENCIA_VALIDOS = [
        'Confirmado por el cliente',
        'Declarado por el profesional',
        'Corroborado por fuentes independientes',
        'Reportado por tercero',
        'Sugerido por PREVERIX',
        'Pendiente o en conflicto',
        'Validado por el usuario',
    ];

    public const VIGENCIAS_VALIDAS = [
        'vigente con evidencia',
        'vigencia pendiente',
        'histórico',
    ];

    public const DOMINIOS_PROHIBIDOS = [
        'linkedin.com',
        'gmail.com',
        'hotmail.com',
        'outlook.com',
        'yahoo.com',
        'facebook.com',
        'instagram.com',
        'twitter.com',
        'x.com',
        'tiktok.com',
    ];

    /**
     * Valida y normaliza el payload de creación/edición del expediente.
     *
     * @param array<string, mixed> $entrada
     * @return array{valido: bool, errores: array<string, string>, datos: array<string, mixed>}
     */
    public static function validar(array $entrada): array
    {
        $errores = [];

        $cliente = trim((string)($entrada['cliente'] ?? ''));
        $nombreComercial = trim((string)($entrada['nombre_comercial'] ?? ''));
        $aliasEs = trim((string)($entrada['alias_es'] ?? ''));
        $aliasEn = trim((string)($entrada['alias_en'] ?? ''));
        $dominioOficial = strtolower(trim((string)($entrada['dominio_oficial'] ?? '')));
        $pais = trim((string)($entrada['pais'] ?? ''));
        $ciudadSede = trim((string)($entrada['ciudad_sede'] ?? ''));
        $nombreSede = trim((string)($entrada['nombre_sede'] ?? ''));
        $oferta = trim((string)($entrada['oferta'] ?? ''));
        $objetivo = trim((string)($entrada['objetivo'] ?? ''));

        $ruta = trim((string)($entrada['ruta'] ?? 'R00_R01'));
        $sector = trim((string)($entrada['sector'] ?? 'Mineria'));
        $profundidad = trim((string)($entrada['profundidad'] ?? 'Estandar'));
        $idiomas = trim((string)($entrada['idiomas'] ?? 'es,en'));
        $estadoHito = trim((string)($entrada['estado_hito'] ?? 'R00_pendiente'));
        $esSimulado = !empty($entrada['es_simulado']);

        // 1. Campos obligatorios exigidos en P1: cliente, país, oferta y objetivo
        if ($cliente === '') {
            $errores['cliente'] = 'El nombre o razón social del cliente es obligatorio.';
        } elseif (mb_strlen($cliente) > 255) {
            $errores['cliente'] = 'El cliente no puede superar los 255 caracteres.';
        }

        if ($pais === '') {
            $errores['pais'] = 'El país de operación del cliente es obligatorio.';
        } elseif (mb_strlen($pais) > 100) {
            $errores['pais'] = 'El país no puede superar los 100 caracteres.';
        }

        if ($oferta === '') {
            $errores['oferta'] = 'La descripción de la oferta comercial es obligatoria.';
        }

        if ($objetivo === '') {
            $errores['objetivo'] = 'El objetivo comercial del expediente es obligatorio.';
        }

        // 2. Regla INV-8 y Ley N.° 29733: prohibición de correos, teléfonos y redes sociales,
        //    y prefijo obligatorio DEMO- si se marca como registro simulado.
        if ($esSimulado && !str_starts_with($cliente, 'DEMO-')) {
            $errores['cliente'] = 'INV-8: Todo registro simulado debe iniciar con el código «DEMO-» en mayúsculas.';
        }
        if (!$esSimulado && str_starts_with(strtoupper($cliente), 'DEMO-') && !str_starts_with($cliente, 'DEMO-')) {
            $errores['cliente'] = 'INV-8: El prefijo para registros simulados debe escribirse exactamente «DEMO-» en mayúsculas.';
        }

        if (str_contains($cliente, '@') || str_contains($dominioOficial, '@')) {
            $errores['dominio_oficial'] = 'INV-8 / Ley 29733: No se permite registrar direcciones de correo electrónico.';
        }

        if ($dominioOficial !== '') {
            $dominioLimpio = preg_replace('#^https?://#i', '', $dominioOficial) ?? $dominioOficial;
            $dominioLimpio = rtrim(explode('/', $dominioLimpio)[0], '.');
            $dominioLimpio = preg_replace('/^www\./i', '', $dominioLimpio) ?? $dominioLimpio;

            if (!preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/i', $dominioLimpio)) {
                $errores['dominio_oficial'] = 'Ingrese un dominio corporativo válido (por ejemplo: lasbambas.com).';
            } else {
                foreach (self::DOMINIOS_PROHIBIDOS as $prohibido) {
                    if ($dominioLimpio === $prohibido || str_ends_with($dominioLimpio, '.' . $prohibido)) {
                        $errores['dominio_oficial'] = 'INV-8 / Ley 29733: No se admiten dominios de redes sociales ni correo personal.';
                        break;
                    }
                }
            }
            $dominioOficial = $dominioLimpio;
        }

        foreach (['cliente' => $cliente, 'oferta' => $oferta, 'objetivo' => $objetivo] as $campo => $texto) {
            if ($texto !== '' && preg_match('/[a-z0-9._%+-]+@(gmail|hotmail|outlook|yahoo)\.[a-z]{2,}/i', $texto)) {
                $errores[$campo] = 'INV-8 / Ley 29733: Prohibido incluir correos electrónicos personales en el expediente.';
            }
        }

        // 3. Catálogos cerrados (ENUM estructurados, nunca texto libre arbitrario)
        if (!in_array($ruta, self::RUTAS_VALIDAS, true)) {
            $errores['ruta'] = 'La ruta comercial seleccionada no pertenece al catálogo permitido.';
        }
        if (!in_array($sector, self::SECTORES_VALIDOS, true)) {
            $errores['sector'] = 'El sector seleccionado no pertenece al catálogo permitido.';
        }
        if (!in_array($profundidad, self::PROFUNDIDADES_VALIDAS, true)) {
            $errores['profundidad'] = 'La profundidad seleccionada no pertenece al catálogo permitido.';
        }
        if (!in_array($idiomas, self::IDIOMAS_VALIDOS, true)) {
            $errores['idiomas'] = 'La combinación de idiomas seleccionada no es válida.';
        }
        if (!in_array($estadoHito, self::ESTADOS_HITO_VALIDOS, true)) {
            $errores['estado_hito'] = 'El estado del hito no pertenece al catálogo permitido.';
        }

        if ($nombreComercial === '' && $cliente !== '') {
            $nombreComercial = $cliente;
        }
        if ($ciudadSede === '') {
            $ciudadSede = 'Sede Principal';
        }
        if ($nombreSede === '') {
            $nombreSede = 'Sede Corporativa Principal';
        }

        return [
            'valido'  => count($errores) === 0,
            'errores' => $errores,
            'datos'   => [
                'cliente'          => $cliente,
                'nombre_comercial' => $nombreComercial,
                'alias_es'         => $aliasEs !== '' ? $aliasEs : null,
                'alias_en'         => $aliasEn !== '' ? $aliasEn : null,
                'dominio_oficial'  => $dominioOficial !== '' ? $dominioOficial : null,
                'pais'             => $pais,
                'ciudad_sede'      => $ciudadSede,
                'nombre_sede'      => $nombreSede,
                'oferta'           => $oferta,
                'ruta'             => $ruta,
                'objetivo'         => $objetivo,
                'sector'           => $sector,
                'profundidad'      => $profundidad,
                'idiomas'          => $idiomas,
                'estado_hito'      => $estadoHito,
            ],
        ];
    }
}
