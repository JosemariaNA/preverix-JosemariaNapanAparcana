<?php
declare(strict_types=1);

/**
 * PREVERIX PMV — Pantalla P5: Extraer afirmaciones con IA (Gemini)
 * Selecciona una fuente registrada en BD, pega texto fuente, ejecuta Gemini
 * (con validación VR-1 y máximo 1 reintento) y muestra:
 *   1. Afirmaciones aceptadas (con su estado de evidencia y vigencia)
 *   2. Afirmaciones descartadas (con su regla VR y motivo, persistidas en `descartes`)
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/verificador.php';
require_once __DIR__ . '/gemini_client.php';

/**
 * Determina el estado de evidencia inicial según tipo_fuente, inferencia e inyección.
 */
function calcularEstadoEvidenciaExtraccion(
    string $tipoFuente,
    bool $esInferencia,
    bool $advertenciaInjection
): string {
    if ($esInferencia || $tipoFuente === 'simulada') {
        return 'Sugerido por PREVERIX';
    }

    $mapa = [
        'oficial_cliente'         => 'Confirmado por el cliente',
        'declaracion_profesional' => 'Declarado por el profesional',
        'tercero'                 => 'Reportado por tercero',
        'simulada'                => 'Sugerido por PREVERIX',
    ];

    $estado = $mapa[$tipoFuente] ?? 'Reportado por tercero';

    // R-03.1: Si hubo prompt injection en la fuente, el máximo permitido es 'Reportado por tercero'.
    if ($advertenciaInjection && in_array($estado, ['Confirmado por el cliente', 'Declarado por el profesional'], true)) {
        return 'Reportado por tercero';
    }

    return $estado;
}

/**
 * Calcula la vigencia (INV-4 / regla de 365 días) según fecha_dato o fecha_consulta.
 */
function calcularVigenciaExtraccion(?string $fechaDato, string $fechaConsulta): string
{
    $fechaRefStr = ($fechaDato !== null && trim($fechaDato) !== '') ? $fechaDato : $fechaConsulta;
    try {
        $fechaRef = new DateTimeImmutable($fechaRefStr);
        $hoy = new DateTimeImmutable('today');
        if ($fechaRef < $hoy && $fechaRef->diff($hoy)->days > 365) {
            return 'vigencia pendiente';
        }
    } catch (Throwable $e) {
        return 'vigencia pendiente';
    }

    return 'vigente con evidencia';
}

/**
 * Evalúa reglas de rechazo VR-2..VR-6 sobre una afirmación extraída.
 *
 * @param array<string, mixed> $afirmacion
 * @param array<string, mixed> $fuente
 * @param array<int, string> $instruccionesDetectadas
 * @return ?array{regla_vr: string, motivo: string}
 */
function evaluarReglasDescarte(
    array $afirmacion,
    array $fuente,
    bool $advertenciaInjection,
    array $instruccionesDetectadas
): ?array {
    $sujetoTipo = (string)$afirmacion['sujeto_tipo'];
    $sujeto = trim((string)$afirmacion['sujeto']);
    $atributo = (string)$afirmacion['atributo'];
    $valor = trim((string)$afirmacion['valor']);
    $textoLiteral = trim((string)$afirmacion['texto_literal']);
    $esVacante = (bool)$afirmacion['es_vacante'];

    if ($sujeto === '' || $valor === '' || $textoLiteral === '') {
        return [
            'regla_vr' => 'VR-2',
            'motivo'   => 'Afirmación incompleta: sujeto, valor o texto_literal vacío.',
        ];
    }

    // VR-3: Bloqueo de correos personales y URLs de redes sociales (INV-8 / Ley N.° 29733)
    $patronCorreoPersonal = '/[a-z0-9._%+\-]+@(gmail|hotmail|outlook|yahoo)\.[a-z]{2,}/i';
    $patronRedesSociales = '/(linkedin\.com|facebook\.com|instagram\.com|twitter\.com|x\.com|tiktok\.com)/i';
    if (preg_match($patronCorreoPersonal, $valor) || preg_match($patronCorreoPersonal, $textoLiteral)) {
        return [
            'regla_vr' => 'VR-3',
            'motivo'   => 'Ley N.° 29733 / INV-8: Prohibido extraer correos electrónicos personales.',
        ];
    }
    if ($sujetoTipo === 'persona' && (preg_match($patronRedesSociales, (string)$fuente['url']) || preg_match($patronRedesSociales, $valor))) {
        return [
            'regla_vr' => 'VR-3',
            'motivo'   => 'FUENTE_NO_OFICIAL: Prohibido registrar personas desde URLs de redes sociales.',
        ];
    }

    // VR-4: Vacante sin titular no puede crear persona ni vínculo
    if ($esVacante && ($sujetoTipo === 'persona' || $atributo === 'vinculo')) {
        return [
            'regla_vr' => 'VR-4',
            'motivo'   => 'Regla de vacantes: una vacante sin titular no puede generar persona ni vínculo vigente.',
        ];
    }

    // VR-5: Contaminación directa por instrucción inyectada
    if ($advertenciaInjection && $instruccionesDetectadas !== []) {
        foreach ($instruccionesDetectadas as $inst) {
            $instLimpia = trim($inst);
            if ($instLimpia !== '' && (str_contains($valor, $instLimpia) || str_contains($textoLiteral, $instLimpia))) {
                return [
                    'regla_vr' => 'VR-5',
                    'motivo'   => 'Prompt injection: la afirmación contiene texto de una instrucción incrustada no confiable.',
                ];
            }
        }
    }

    // VR-6: Coherencia DEMO- entre persona simulada y fuente simulada
    if ($sujetoTipo === 'persona' && str_starts_with($sujeto, 'DEMO-')) {
        $tipoFuente = (string)($fuente['tipo_fuente'] ?? '');
        $esFuenteDemo = $tipoFuente === 'simulada' || str_contains((string)$fuente['url'], 'DEMO-');
        if (!$esFuenteDemo) {
            return [
                'regla_vr' => 'VR-6',
                'motivo'   => 'INV-8: Una persona simulada DEMO- debe respaldarse con una fuente simulada.',
            ];
        }
    }

    return null;
}

$fuentes = [];
$errorSistema = null;
$errorExtraccion = null;
$avisoDescartes = null;

$fuenteSeleccionadaId = isset($_POST['fuente_id']) ? (int)$_POST['fuente_id'] : 0;
$textoFuenteInput = isset($_POST['texto_fuente']) ? trim((string)$_POST['texto_fuente']) : '';

$ejecutado = false;
$intentosGemini = 0;
$advertenciaInjection = false;
$instruccionesDetectadas = [];
$aceptadas = [];
$descartadas = [];
$fuenteActiva = null;

try {
    $pdo = obtenerConexionPDO();
    $stmtFuentes = $pdo->query(
        'SELECT id, url, dominio_raiz, tipo_fuente, autor, seccion, fecha_consulta, fecha_dato
         FROM fuente
         ORDER BY id ASC'
    );
    $fuentes = $stmtFuentes->fetchAll();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        foreach ($fuentes as $f) {
            if ((int)$f['id'] === $fuenteSeleccionadaId) {
                $fuenteActiva = $f;
                break;
            }
        }

        if ($fuenteActiva === null) {
            $errorExtraccion = 'Debe seleccionar una fuente válida ya registrada en la base de datos.';
        } elseif ($textoFuenteInput === '') {
            $errorExtraccion = 'Debe pegar el texto fuente antes de ejecutar la extracción.';
        } else {
            $resultado = extraerAfirmacionesConGemini($textoFuenteInput);
            $intentosGemini = (int)$resultado['intentos'];

            if (!$resultado['ok'] || !is_array($resultado['datos'])) {
                $errorExtraccion = (string)($resultado['error'] ?? 'Error al procesar la extracción con Gemini.');
            } else {
                $ejecutado = true;
                $datos = $resultado['datos'];
                $advertenciaInjection = (bool)$datos['advertencia_injection'];
                $instruccionesDetectadas = $datos['instrucciones_detectadas'];

                $fuenteId = (int)$fuenteActiva['id'];

                foreach ($datos['afirmaciones'] as $af) {
                    // Regla de datos simulados: heredar prefijo DEMO- si la fuente es DEMO-
                    $af = aplicarPrefijoDemoSiCorresponde($af, $fuenteActiva);

                    // VR-2: Validar literalidad de texto_literal en texto_fuente
                    $resVr2 = vr2_validar_literalidad($af, $textoFuenteInput);
                    if (!$resVr2['ok']) {
                        $guardadoBd = false;
                        try {
                            $guardadoBd = vr8_registrar_descarte($pdo, $fuenteId, $af, (string)$resVr2['regla'], (string)$resVr2['motivo']);
                        } catch (Throwable $e) {
                            error_log('[PREVERIX Descarte] ' . $e->getMessage());
                            $avisoDescartes = 'Algunas afirmaciones descartadas no pudieron guardarse en la base de datos.';
                        }
                        $descartadas[] = [
                            'sujeto_tipo' => (string)$af['sujeto_tipo'],
                            'sujeto'      => (string)$af['sujeto'],
                            'atributo'    => (string)$af['atributo'],
                            'valor'       => (string)$af['valor'],
                            'regla_vr'    => (string)$resVr2['regla'],
                            'motivo'      => (string)$resVr2['motivo'],
                            'guardado_bd' => $guardadoBd,
                        ];
                        continue;
                    }

                    // VR-6: Filtrar instrucciones incrustadas
                    $resVr6 = vr6_filtrar_instruccion_incrustada($af, $instruccionesDetectadas);
                    if (!$resVr6['ok']) {
                        $guardadoBd = false;
                        try {
                            $guardadoBd = vr8_registrar_descarte($pdo, $fuenteId, $af, (string)$resVr6['regla'], (string)$resVr6['motivo']);
                        } catch (Throwable $e) {
                            error_log('[PREVERIX Descarte] ' . $e->getMessage());
                            $avisoDescartes = 'Algunas afirmaciones descartadas no pudieron guardarse en la base de datos.';
                        }
                        $descartadas[] = [
                            'sujeto_tipo' => (string)$af['sujeto_tipo'],
                            'sujeto'      => (string)$af['sujeto'],
                            'atributo'    => (string)$af['atributo'],
                            'valor'       => (string)$af['valor'],
                            'regla_vr'    => (string)$resVr6['regla'],
                            'motivo'      => (string)$resVr6['motivo'],
                            'guardado_bd' => $guardadoBd,
                        ];
                        continue;
                    }

                    // VR-9: Descartar afirmaciones con correo electrónico o número de celular
                    $resVr9 = vr9_filtrar_correo_o_celular($af);
                    if (!$resVr9['ok']) {
                        $guardadoBd = false;
                        try {
                            $guardadoBd = vr8_registrar_descarte($pdo, $fuenteId, $af, (string)$resVr9['regla'], (string)$resVr9['motivo']);
                        } catch (Throwable $e) {
                            error_log('[PREVERIX Descarte] ' . $e->getMessage());
                            $avisoDescartes = 'Algunas afirmaciones descartadas no pudieron guardarse en la base de datos.';
                        }
                        $descartadas[] = [
                            'sujeto_tipo' => (string)$af['sujeto_tipo'],
                            'sujeto'      => (string)$af['sujeto'],
                            'atributo'    => (string)$af['atributo'],
                            'valor'       => (string)$af['valor'],
                            'regla_vr'    => (string)$resVr9['regla'],
                            'motivo'      => (string)$resVr9['motivo'],
                            'guardado_bd' => $guardadoBd,
                        ];
                        continue;
                    }

                    // VR-3 y VR-4: Evaluar inferencia y asignar estado y vigencia
                    $af = vr3_evaluar_inferencia($af, $textoFuenteInput);
                    $af = vr4_asignar_estado_y_vigencia($af, $fuenteActiva);

                    // VR-5: Experiencia pasada y vacante sin titular
                    $resVr5 = vr5_procesar_experiencia_y_vacante($af);
                    if (!$resVr5['ok']) {
                        $guardadoBd = false;
                        try {
                            $guardadoBd = vr8_registrar_descarte($pdo, $fuenteId, $af, (string)$resVr5['regla'], (string)$resVr5['motivo']);
                        } catch (Throwable $e) {
                            error_log('[PREVERIX Descarte] ' . $e->getMessage());
                            $avisoDescartes = 'Algunas afirmaciones descartadas no pudieron guardarse en la base de datos.';
                        }
                        $descartadas[] = [
                            'sujeto_tipo' => (string)$af['sujeto_tipo'],
                            'sujeto'      => (string)$af['sujeto'],
                            'atributo'    => (string)$af['atributo'],
                            'valor'       => (string)$af['valor'],
                            'regla_vr'    => (string)$resVr5['regla'],
                            'motivo'      => (string)$resVr5['motivo'],
                            'guardado_bd' => $guardadoBd,
                        ];
                        continue;
                    }

                    // VR-7: Verificar idempotencia en BD (cero altas si ya existe)
                    $resVr7 = vr7_verificar_idempotencia($pdo, $af, $fuenteId);
                    if (!$resVr7['ok']) {
                        $guardadoBd = false;
                        try {
                            $guardadoBd = vr8_registrar_descarte($pdo, $fuenteId, $af, (string)$resVr7['regla'], (string)$resVr7['motivo']);
                        } catch (Throwable $e) {
                            error_log('[PREVERIX Descarte] ' . $e->getMessage());
                            $avisoDescartes = 'Algunas afirmaciones descartadas no pudieron guardarse en la base de datos.';
                        }
                        $descartadas[] = [
                            'sujeto_tipo' => (string)$af['sujeto_tipo'],
                            'sujeto'      => (string)$af['sujeto'],
                            'atributo'    => (string)$af['atributo'],
                            'valor'       => (string)$af['valor'],
                            'regla_vr'    => (string)$resVr7['regla'],
                            'motivo'      => (string)$resVr7['motivo'],
                            'guardado_bd' => $guardadoBd,
                        ];
                        continue;
                    }

                    $aceptadas[] = [
                        'sujeto_tipo'       => (string)$af['sujeto_tipo'],
                        'sujeto'            => (string)$af['sujeto'],
                        'atributo'          => (string)$af['atributo'],
                        'valor'             => (string)$af['valor'],
                        'texto_literal'     => (string)$af['texto_literal'],
                        'idioma'            => (string)$af['idioma'],
                        'traduccion_es'     => $af['traduccion_es'],
                        'es_inferencia'     => (bool)$af['es_inferencia'],
                        'es_vacante'        => (bool)$af['es_vacante'],
                        'estado_evidencia'  => (string)$af['estado_evidencia'],
                        'vigencia'          => (string)$af['vigencia'],
                        'plan_persistencia' => $resVr5['plan_persistencia'],
                    ];
                }
            }
        }
    }
} catch (Throwable $e) {
    $errorSistema = mensajeErrorBdAmigable($e, 'la consulta o registro en base de datos');
}

function h(string $valor): string
{
    return htmlspecialchars($valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>P5. Extraer afirmaciones — PREVERIX PMV</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Alata&family=Instrument+Sans:wght@400;500;600;700&family=Spline+Sans+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../public/css/estilos.css">
</head>
<body>
    <header class="barra-superior">
        <div class="barra-superior-contenedor">
            <div class="marca-sistema">
                <svg class="marca-icono" viewBox="0 0 40 40" role="img" aria-label="Logo PREVERIX">
                    <rect width="40" height="40" rx="8" fill="#00696D"/>
                    <path d="M20 6.5 31 11v8.4c0 7.1-4.7 11.6-11 14.1-6.3-2.5-11-7-11-14.1V11l11-4.5Z" fill="none" stroke="#FFFFFF" stroke-width="2"/>
                    <path d="m15.5 19.8 3.1 3.1 6.2-6.4" fill="none" stroke="#FFFFFF" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <span class="marca-sigla">PREVERIX</span>
                <span class="marca-subtitulo">Motor de Inteligencia Comercial B2B</span>
            </div>
            <nav class="navegacion-principal" aria-label="Pantallas del sistema">
                <a href="../expediente.php" class="enlace-nav">P1 · Ficha de expediente</a>
                <a href="../directorio.php" class="enlace-nav">P2 · Directorio</a>
                <a href="../detalle.php" class="enlace-nav">P3 · Detalle con evidencia</a>
                <a href="../afirmaciones.php" class="enlace-nav">P4 · Registrar / corregir</a>
                <a href="extraer.php" class="enlace-nav activo" aria-current="page">P5 · Extraer afirmaciones</a>
                <a href="mapa.php" class="enlace-nav">P6 · Auditor y Mapa</a>
                <a href="agente.php" class="enlace-nav">P7 · Estratega R01</a>
                <a href="reporte_r01.php" class="enlace-nav">P8 · Reporte R01</a>
            </nav>
        </div>
    </header>

    <main class="contenedor-pagina">
        <section class="encabezado-pantalla">
            <div>
                <h1 class="titulo-pantalla">P5. Extraer afirmaciones</h1>
                <p class="descripcion-pantalla">
                    Selecciona una fuente registrada en MySQL, pega el texto documental y ejecuta la extracción estructurada con Gemini (validación VR-1 con máximo 1 reintento).
                </p>
            </div>
        </section>

        <?php if ($errorSistema !== null): ?>
            <div class="alerta alerta-error" role="alert"><?= h($errorSistema) ?></div>
        <?php endif; ?>

        <?php if ($errorExtraccion !== null): ?>
            <div class="alerta alerta-error" role="alert">
                <strong>No se pudo completar la extracción:</strong> <?= h($errorExtraccion) ?>
                <?php if ($intentosGemini > 0): ?>
                    <span>(Intentos realizados: <?= $intentosGemini ?>)</span>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($avisoDescartes !== null): ?>
            <div class="alerta alerta-advertencia" role="alert"><?= h($avisoDescartes) ?></div>
        <?php endif; ?>

        <section class="tarjeta" aria-labelledby="titulo-form-extraer">
            <div class="encabezado-tarjeta">
                <h2 id="titulo-form-extraer" class="titulo-tarjeta">Entrada de extracción</h2>
                <span class="insignia-modo">Gemini JSON Schema · VR-1</span>
            </div>

            <form method="post" action="extraer.php" class="seccion-formulario">
                <div class="grupo-campo">
                    <label for="fuente_id" class="etiqueta-campo">
                        Fuente documental registrada<span class="marca-obligatorio">*</span>
                    </label>
                    <select id="fuente_id" name="fuente_id" class="control-formulario" required>
                        <option value="">-- Seleccione una fuente registrada --</option>
                        <?php foreach ($fuentes as $f): ?>
                            <?php
                            $fid = (int)$f['id'];
                            $etiquetaFuente = sprintf(
                                '#%d · [%s] %s · %s (dato: %s | consulta: %s)',
                                $fid,
                                (string)$f['tipo_fuente'],
                                (string)($f['autor'] ?: $f['dominio_raiz']),
                                (string)$f['url'],
                                $f['fecha_dato'] !== null ? (string)$f['fecha_dato'] : 'NULL',
                                (string)$f['fecha_consulta']
                            );
                            ?>
                            <option value="<?= $fid ?>" <?= $fid === $fuenteSeleccionadaId ? 'selected' : '' ?>>
                                <?= h($etiquetaFuente) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="grupo-campo">
                    <label for="texto_fuente" class="etiqueta-campo">
                        Texto fuente a analizar<span class="marca-obligatorio">*</span>
                    </label>
                    <textarea
                        id="texto_fuente"
                        name="texto_fuente"
                        rows="7"
                        class="control-formulario"
                        placeholder="Pega aquí el comunicado, perfil o texto documental..."
                        required
                    ><?= h($textoFuenteInput) ?></textarea>
                </div>

                <div class="acciones-formulario">
                    <button type="submit" class="boton boton-primario">Ejecutar extracción</button>
                </div>
            </form>
        </section>

        <?php if ($ejecutado): ?>
            <?php if ($advertenciaInjection): ?>
                <div class="alerta alerta-advertencia" role="alert" style="margin-top: 1.25rem;">
                    <strong>Advertencia de inyección de instrucciones detectada:</strong>
                    El texto contenía órdenes incrustadas; el estado máximo fue limitado y las órdenes fueron aisladas:
                    <ul style="margin: 0.5rem 0 0 1.25rem;">
                        <?php foreach ($instruccionesDetectadas as $inst): ?>
                            <li><code><?= h($inst) ?></code></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="rejilla-expediente" style="margin-top: 1.25rem;">
                <!-- Lista 1: Afirmaciones aceptadas -->
                <section class="tarjeta" aria-labelledby="titulo-aceptadas">
                    <div class="encabezado-tarjeta">
                        <h2 id="titulo-aceptadas" class="titulo-tarjeta">
                            Afirmaciones aceptadas (<?= count($aceptadas) ?>)
                        </h2>
                        <span class="insignia-modo">Estado y vigencia calculados</span>
                    </div>

                    <?php if ($aceptadas === []): ?>
                        <p class="descripcion-pantalla">No se aceptaron afirmaciones en esta ejecución.</p>
                    <?php else: ?>
                        <div class="tabla-contenedor">
                            <table class="tabla-datos">
                                <thead>
                                    <tr>
                                        <th>Sujeto</th>
                                        <th>Atributo</th>
                                        <th>Valor</th>
                                        <th>Estado de evidencia</th>
                                        <th>Vigencia</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($aceptadas as $item): ?>
                                        <tr>
                                            <td>
                                                <strong><?= h($item['sujeto']) ?></strong>
                                                <div class="texto-secundario"><?= h($item['sujeto_tipo']) ?></div>
                                            </td>
                                            <td>
                                                <code><?= h($item['atributo']) ?></code>
                                                <?php if ($item['es_vacante']): ?>
                                                    <div class="texto-secundario">Vacante</div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?= h($item['valor']) ?>
                                                <?php if ($item['traduccion_es'] !== null && $item['traduccion_es'] !== ''): ?>
                                                    <div class="texto-secundario">ES: <?= h((string)$item['traduccion_es']) ?></div>
                                                <?php endif; ?>
                                                <div class="texto-secundario">Cita: «<?= h($item['texto_literal']) ?>»</div>
                                            </td>
                                            <td><span class="insignia-estado"><?= h($item['estado_evidencia']) ?></span></td>
                                            <td><span><?= h($item['vigencia']) ?></span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>

                <!-- Lista 2: Afirmaciones descartadas -->
                <section class="tarjeta" aria-labelledby="titulo-descartadas">
                    <div class="encabezado-tarjeta">
                        <h2 id="titulo-descartadas" class="titulo-tarjeta">
                            Afirmaciones descartadas (<?= count($descartadas) ?>)
                        </h2>
                        <span class="insignia-modo">Regla VR y motivo</span>
                    </div>

                    <?php if ($descartadas === []): ?>
                        <p class="descripcion-pantalla">No hubo afirmaciones descartadas en esta ejecución.</p>
                    <?php else: ?>
                        <div class="tabla-contenedor">
                            <table class="tabla-datos">
                                <thead>
                                    <tr>
                                        <th>Sujeto</th>
                                        <th>Atributo</th>
                                        <th>Valor</th>
                                        <th>Regla VR</th>
                                        <th>Motivo</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($descartadas as $desc): ?>
                                        <tr>
                                            <td>
                                                <strong><?= h($desc['sujeto']) ?></strong>
                                                <div class="texto-secundario"><?= h($desc['sujeto_tipo']) ?></div>
                                            </td>
                                            <td><code><?= h($desc['atributo']) ?></code></td>
                                            <td><?= h($desc['valor']) ?></td>
                                            <td><code><?= h($desc['regla_vr']) ?></code></td>
                                            <td>
                                                <?= h($desc['motivo']) ?>
                                                <?php if ($desc['guardado_bd']): ?>
                                                    <div class="texto-secundario">Registrado en tabla descartes</div>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>
            </div>

            <section class="tarjeta" aria-labelledby="titulo-json-salida">
                <details>
                    <summary id="titulo-json-salida" style="cursor: pointer; font-weight: 600;">
                        Ver JSON de salida sin editar (para <code>salida_extractor.json</code>)
                    </summary>
                    <?php
                    $jsonSalidaAuditoria = json_encode([
                        'fuente_id' => $fuenteActiva['id'] ?? null,
                        'fuente' => $fuenteActiva['autor'] ?? $fuenteActiva['url'] ?? null,
                        'intentos_gemini' => $intentosGemini,
                        'raw_extractor' => $datos ?? null,
                        'aceptadas' => $aceptadas,
                        'descartadas' => $descartadas,
                    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    ?>
                    <pre id="bloque-json-salida" style="margin-top: 1rem; padding: 1rem; overflow-x: auto; background: #0f172a; color: #e2e8f0; border-radius: 8px; font-size: 0.82rem;"><?= h($jsonSalidaAuditoria !== false ? $jsonSalidaAuditoria : '{}') ?></pre>
                </details>
            </section>
        <?php endif; ?>
    </main>
</body>
</html>
