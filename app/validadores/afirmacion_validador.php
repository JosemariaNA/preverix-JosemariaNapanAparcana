<?php
declare(strict_types=1);

/**
 * PREVERIX PMV — Validador de servidor para P4 (Registrar o corregir afirmación).
 * Hace cumplir en capa de aplicación:
 *   - INV-1: Fuente obligatoria (`fuente_id` existente o creación de fuente nueva válida).
 *   - INV-4: En fuentes nuevas, `fecha_consulta` obligatoria y `fecha_dato` anulable.
 *   - INV-5: Catálogos cerrados exactos para los 7 estados de evidencia y las 3 vigencias.
 *   - INV-6: Validación de identificador de afirmación origen al crear nueva versión.
 *   - INV-8: Bloqueo de redes sociales y correos personales en fuentes o valores.
 */
class AfirmacionValidador
{
    public const TIPOS_SUJETO_VALIDOS = [
        'organizacion',
        'sede',
        'cargo',
        'persona',
        'vinculo',
        'canal',
    ];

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
     * Valida el payload para registrar (`modo = registrar`) o corregir (`modo = corregir`) una afirmación.
     *
     * @param array<string, mixed> $entrada
     * @return array{valido: bool, codigo_error: string, errores: array<string, string>, datos: array<string, mixed>}
     */
    public static function validar(array $entrada): array
    {
        $errores = [];
        $codigoError = 'VALIDACION_FALLIDA';

        $modo = strtolower(trim((string)($entrada['modo'] ?? 'registrar')));
        if (!in_array($modo, ['registrar', 'corregir'], true)) {
            $errores['modo'] = 'El modo de operación debe ser «registrar» o «corregir».';
        }

        $expedienteId = isset($entrada['expediente_id']) && is_numeric($entrada['expediente_id'])
            ? (int)$entrada['expediente_id']
            : 0;
        if ($expedienteId <= 0) {
            $errores['expediente_id'] = 'Debe seleccionar un expediente válido.';
        }

        $afirmacionOrigenId = isset($entrada['afirmacion_origen_id']) && is_numeric($entrada['afirmacion_origen_id'])
            ? (int)$entrada['afirmacion_origen_id']
            : 0;

        $sujetoTipo = strtolower(trim((string)($entrada['sujeto_tipo'] ?? '')));
        $sujetoId = isset($entrada['sujeto_id']) && is_numeric($entrada['sujeto_id'])
            ? (int)$entrada['sujeto_id']
            : 0;
        $atributo = trim((string)($entrada['atributo'] ?? ''));
        $valor = trim((string)($entrada['valor'] ?? ''));

        if ($modo === 'corregir') {
            if ($afirmacionOrigenId <= 0) {
                $errores['afirmacion_origen_id'] = 'INV-6: Debe seleccionar la afirmación vigente que desea corregir mediante una nueva versión.';
            }
        } else {
            if (!in_array($sujetoTipo, self::TIPOS_SUJETO_VALIDOS, true)) {
                $errores['sujeto_tipo'] = 'Seleccione un tipo de entidad sujeto válido.';
            }
            if ($sujetoId <= 0) {
                $errores['sujeto_id'] = 'Seleccione la entidad específica sobre la cual recae la afirmación.';
            }
            if ($atributo === '') {
                $errores['atributo'] = 'El nombre del atributo es obligatorio.';
            } elseif (mb_strlen($atributo) > 150) {
                $errores['atributo'] = 'El atributo no puede exceder los 150 caracteres.';
            }
        }

        if ($valor === '') {
            $errores['valor'] = 'El valor o contenido de la afirmación es obligatorio.';
        } elseif (preg_match('/[a-z0-9._%+-]+@(gmail|hotmail|outlook|yahoo)\.[a-z]{2,}/i', $valor)) {
            $errores['valor'] = 'INV-8 / Ley 29733: Prohibido registrar correos electrónicos personales.';
        }

        // INV-5: Validación estricta contra los 7 estados de evidencia y las 3 vigencias exactos
        $estadoEvidencia = trim((string)($entrada['estado_evidencia'] ?? ''));
        if (!in_array($estadoEvidencia, self::ESTADOS_EVIDENCIA_VALIDOS, true)) {
            $errores['estado_evidencia'] = 'INV-5: El estado de evidencia debe ser exactamente uno de los 7 estados oficiales.';
        }

        $vigencia = trim((string)($entrada['vigencia'] ?? 'vigente con evidencia'));
        if (!in_array($vigencia, self::VIGENCIAS_VALIDAS, true)) {
            $errores['vigencia'] = 'INV-5: La vigencia debe pertenecer exactamente a las 3 vigencias oficiales.';
        } elseif ($vigencia === 'histórico') {
            $errores['vigencia'] = 'INV-6: Una versión nueva nace activa («vigente con evidencia» o «vigencia pendiente»); «histórico» se asigna automáticamente a la versión anterior reemplazada.';
        }

        // Fechas de la afirmación (INV-4: fecha_consulta obligatoria, fecha_dato admite nulo)
        $fechaConsulta = trim((string)($entrada['fecha_consulta'] ?? ''));
        $fechaDatoRaw = trim((string)($entrada['fecha_dato'] ?? ''));
        $fechaDato = $fechaDatoRaw !== '' ? $fechaDatoRaw : null;

        if (!self::esFechaIsoValida($fechaConsulta)) {
            $errores['fecha_consulta'] = 'INV-4: La fecha de consulta es obligatoria y debe tener formato YYYY-MM-DD.';
        }
        if ($fechaDato !== null && !self::esFechaIsoValida($fechaDato)) {
            $errores['fecha_dato'] = 'La fecha del dato debe tener formato YYYY-MM-DD o dejarse vacía (NULL).';
        }

        // INV-1: Validación obligatoria de fuente de respaldo (existente o nueva fuente válida)
        $modoFuente = strtolower(trim((string)($entrada['modo_fuente'] ?? 'existente')));
        $fuenteId = isset($entrada['fuente_id']) && $entrada['fuente_id'] !== '' && is_numeric($entrada['fuente_id'])
            ? (int)$entrada['fuente_id']
            : 0;

        $nuevaFuente = null;
        if ($modoFuente === 'nueva') {
            $nfUrl = trim((string)($entrada['nueva_fuente_url'] ?? ''));
            $nfAutor = trim((string)($entrada['nueva_fuente_autor'] ?? ''));
            $nfSeccion = trim((string)($entrada['nueva_fuente_seccion'] ?? ''));
            $nfFechaConsulta = trim((string)($entrada['nueva_fuente_fecha_consulta'] ?? $fechaConsulta));
            $nfFechaDatoRaw = trim((string)($entrada['nueva_fuente_fecha_dato'] ?? ''));
            $nfFechaDato = $nfFechaDatoRaw !== '' ? $nfFechaDatoRaw : null;

            if ($nfUrl === '') {
                $errores['nueva_fuente_url'] = 'INV-1: Para registrar una fuente nueva, la URL o código DEMO- es obligatorio.';
                $codigoError = 'SIN_FUENTE';
            } else {
                $dominioCalculado = self::extraerDominioRaiz($nfUrl);
                if ($dominioCalculado === '') {
                    $errores['nueva_fuente_url'] = 'Ingrese una URL válida (https://...) o un código simulado iniciado en «DEMO-».';
                    $codigoError = 'SIN_FUENTE';
                } elseif (self::esDominioProhibido($dominioCalculado)) {
                    $errores['nueva_fuente_url'] = 'INV-8 / Ley 29733: Fuente rechazada (FUENTE_NO_OFICIAL). No se admiten redes sociales ni correos personales.';
                    $codigoError = 'FUENTE_NO_OFICIAL';
                }

                if (!self::esFechaIsoValida($nfFechaConsulta)) {
                    $errores['nueva_fuente_fecha_consulta'] = 'INV-4: La fecha de consulta de la fuente es obligatoria.';
                }
                if ($nfFechaDato !== null && !self::esFechaIsoValida($nfFechaDato)) {
                    $errores['nueva_fuente_fecha_dato'] = 'La fecha del dato de la fuente debe tener formato YYYY-MM-DD o ser vacía.';
                }

                if (!isset($errores['nueva_fuente_url']) && !isset($errores['nueva_fuente_fecha_consulta']) && !isset($errores['nueva_fuente_fecha_dato'])) {
                    $nuevaFuente = [
                        'url'            => $nfUrl,
                        'dominio_raiz'   => $dominioCalculado,
                        'autor'          => $nfAutor !== '' ? $nfAutor : null,
                        'seccion'        => $nfSeccion !== '' ? $nfSeccion : null,
                        'fecha_consulta' => $nfFechaConsulta,
                        'fecha_dato'     => $nfFechaDato,
                    ];
                }
            }
        } else {
            if ($fuenteId <= 0) {
                $errores['fuente_id'] = 'INV-1: Toda afirmación exige obligatoriamente una fuente válida registrada.';
                $codigoError = 'SIN_FUENTE';
            }
        }

        return [
            'valido'       => count($errores) === 0,
            'codigo_error' => $codigoError,
            'errores'      => $errores,
            'datos'        => [
                'modo'                 => $modo,
                'expediente_id'        => $expedienteId,
                'afirmacion_origen_id' => $afirmacionOrigenId,
                'sujeto_tipo'          => $sujetoTipo,
                'sujeto_id'            => $sujetoId,
                'atributo'             => $atributo,
                'valor'                => $valor,
                'estado_evidencia'     => $estadoEvidencia,
                'vigencia'             => $vigencia,
                'fecha_dato'           => $fechaDato,
                'fecha_consulta'       => $fechaConsulta,
                'modo_fuente'          => $modoFuente,
                'fuente_id'            => $fuenteId,
                'nueva_fuente'         => $nuevaFuente,
            ],
        ];
    }

    public static function esFechaIsoValida(string $fecha): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            return false;
        }
        [$anio, $mes, $dia] = array_map('intval', explode('-', $fecha));
        return checkdate($mes, $dia, $anio);
    }

    /**
     * Extrae el dominio raíz canónico (o dominio simulado para códigos DEMO-).
     */
    public static function extraerDominioRaiz(string $url): string
    {
        if (str_starts_with($url, 'DEMO-')) {
            if (preg_match('#^DEMO-[A-Z0-9-]+://([^/]+)#i', $url, $m)) {
                return strtolower($m[1]);
            }
            $codigo = strtolower(preg_replace('/[^a-zA-Z0-9-]/', '-', substr($url, 0, 24)) ?? 'demo');
            return trim($codigo, '-') . '.preverix.local';
        }

        if (!preg_match('#^https?://#i', $url)) {
            return '';
        }

        $host = parse_url($url, PHP_URL_HOST);
        if (!is_string($host) || trim($host) === '' || str_contains($url, '@')) {
            return '';
        }

        $host = strtolower(rtrim($host, '.'));
        $host = preg_replace('/^www\./i', '', $host) ?? $host;
        $partes = explode('.', $host);
        if (count($partes) < 2) {
            return '';
        }

        // Soporte para TLD compuestos frecuentes como .com.pe / .gob.pe / .org.pe
        $tldCompuestos = ['com.pe', 'gob.pe', 'org.pe', 'edu.pe', 'com.au', 'co.uk'];
        $ultimosDos = implode('.', array_slice($partes, -2));
        if (count($partes) >= 3 && in_array($ultimosDos, $tldCompuestos, true)) {
            return implode('.', array_slice($partes, -3));
        }

        return $ultimosDos;
    }

    private static function esDominioProhibido(string $dominio): bool
    {
        foreach (self::DOMINIOS_PROHIBIDOS as $prohibido) {
            if ($dominio === $prohibido || str_ends_with($dominio, '.' . $prohibido)) {
                return true;
            }
        }
        return false;
    }
}
