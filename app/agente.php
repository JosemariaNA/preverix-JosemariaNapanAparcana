<?php
declare(strict_types=1);

/**
 * PREVERIX PMV — Pantalla P7: Agente Estratega R01
 * - Panel de chat con herramientas de solo lectura (muestra qué herramientas invocó cada turno).
 * - Botón «Generar propuesta de Plan R01» con validación determinista `validar_plan_r01`.
 * - Botón «Aceptar plan» que persiste las acciones en la tabla `accion` en estado `Pendiente`.
 */

session_start();

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/agente_cliente.php';
require_once __DIR__ . '/validador_plan.php';

function h_agente(mixed $valor): string
{
    return htmlspecialchars((string)$valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

if (!isset($_SESSION['agente_r01_chat']) || !is_array($_SESSION['agente_r01_chat'])) {
    $_SESSION['agente_r01_chat'] = [];
}
if (!isset($_SESSION['agente_r01_plan'])) {
    $_SESSION['agente_r01_plan'] = null;
}

$mensajeError = null;
$mensajeExito = null;
$motivoRechazoPlan = null;
$jsonCrudoRechazado = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accionForm = (string)($_POST['accion_form'] ?? '');

    if ($accionForm === 'limpiar_chat') {
        $_SESSION['agente_r01_chat'] = [];
        $_SESSION['agente_r01_plan'] = null;
        $mensajeExito = 'Conversación reiniciada.';
    } elseif ($accionForm === 'enviar_pregunta') {
        $pregunta = trim((string)($_POST['pregunta'] ?? ''));
        if ($pregunta === '') {
            $mensajeError = 'Escribe una consulta para el Agente Estratega R01.';
        } else {
            $historialGemini = [];
            foreach ($_SESSION['agente_r01_chat'] as $item) {
                $historialGemini[] = [
                    'rol'   => $item['rol'] === 'model' ? 'model' : 'user',
                    'texto' => (string)$item['texto'],
                ];
            }

            $res = ejecutarTurnoAgenteEstratega($historialGemini, $pregunta, false);
            if ($res['ok']) {
                $_SESSION['agente_r01_chat'][] = [
                    'rol'          => 'user',
                    'texto'        => $pregunta,
                    'herramientas' => [],
                ];
                $_SESSION['agente_r01_chat'][] = [
                    'rol'          => 'model',
                    'texto'        => $res['respuesta'],
                    'herramientas' => $res['herramientas_invocadas'],
                ];
            } else {
                $mensajeError = $res['error'] ?? 'Error al consultar al Agente Estratega R01.';
            }
        }
    } elseif ($accionForm === 'generar_plan') {
        $promptPlan = 'Genera la propuesta de Plan R01 en formato JSON estricto cumpliendo las 7 reglas obligatorias y citando únicamente afirmaciones/cargos reales consultados con tus herramientas. Cada paso sin excepción debe tener al menos un código en afirmaciones_citadas.';
        $res = ejecutarTurnoAgenteEstratega([], $promptPlan, true);

        if (!$res['ok']) {
            $mensajeError = $res['error'] ?? 'No se pudo generar la propuesta de Plan R01.';
        } else {
            $validacion = validar_plan_r01($res['respuesta']);
            if (!$validacion['valido']) {
                // 1 reintento automático si el modelo omitió citas o formato requerido por validar_plan_r01()
                $promptReintento = $promptPlan . "\n\nTu JSON anterior fue rechazado por: " . $validacion['motivo'] . ' Corrige únicamente ese problema usando códigos reales de tus herramientas y devuelve el JSON completo.';
                $resReintento = ejecutarTurnoAgenteEstratega([], $promptReintento, true);
                if ($resReintento['ok']) {
                    $validacionReintento = validar_plan_r01($resReintento['respuesta']);
                    if ($validacionReintento['valido']) {
                        $res = $resReintento;
                        $validacion = $validacionReintento;
                    } else {
                        $res = $resReintento;
                        $validacion = $validacionReintento;
                    }
                }
            }

            if (!$validacion['valido']) {
                $_SESSION['agente_r01_plan'] = null;
                $motivoRechazoPlan = $validacion['motivo'];
                $jsonCrudoRechazado = $res['respuesta'];
            } else {
                $_SESSION['agente_r01_plan'] = [
                    'datos'        => $validacion['datos'],
                    'herramientas' => $res['herramientas_invocadas'],
                ];
                $mensajeExito = 'Propuesta de Plan R01 validada correctamente en PHP puro. Revisa los pasos y haz clic en «Aceptar plan» para guardarlo en la base de datos.';
            }
        }
    } elseif ($accionForm === 'aceptar_plan') {
        $planGuardado = $_SESSION['agente_r01_plan']['datos'] ?? null;
        if (!is_array($planGuardado)) {
            $mensajeError = 'No hay ninguna propuesta de Plan R01 validada para aceptar.';
        } else {
            $revalidacion = validar_plan_r01($planGuardado);
            if (!$revalidacion['valido']) {
                $motivoRechazoPlan = $revalidacion['motivo'];
            } else {
                try {
                    $pdo = obtenerConexionPDO();
                    $stmtExp = $pdo->query('SELECT id FROM expediente ORDER BY id ASC LIMIT 1');
                    $exp = $stmtExp->fetch();
                    if (!$exp) {
                        throw new RuntimeException('No existe un expediente activo en la base de datos.');
                    }
                    $expedienteId = (int)$exp['id'];

                    $pdo->beginTransaction();
                    $stmtDel = $pdo->prepare("DELETE FROM accion WHERE expediente_id = ? AND estado = 'Pendiente'");
                    $stmtDel->execute([$expedienteId]);

                    $stmtIns = $pdo->prepare(
                        "INSERT INTO accion (expediente_id, celda_id, descripcion, responsable, fecha_objetivo, canal, estado)
                         VALUES (?, NULL, ?, 'Responsable Comercial B2B', NULL, ?, 'Pendiente')"
                    );

                    foreach ($planGuardado['plan_r01'] as $paso) {
                        $citas = implode(', ', array_map('strval', $paso['afirmaciones_citadas']));
                        $etiquetaVerif = !empty($paso['es_verificacion']) ? 'Verificación' : 'Acción';
                        $etiquetaSim = !empty($paso['simulado']) ? ' | Simulado (DEMO-)' : '';
                        $descripcion = sprintf(
                            'Paso %d (%s): %s [Pertinencia: %s | Confianza: %s | Citas: %s%s]',
                            (int)$paso['paso'],
                            $etiquetaVerif,
                            trim((string)$paso['accion']),
                            trim((string)$paso['pertinencia']),
                            trim((string)$paso['confianza']),
                            $citas,
                            $etiquetaSim
                        );
                        $canal = mb_substr(trim((string)$paso['cargo_o_canal']), 0, 500);
                        $stmtIns->execute([$expedienteId, $descripcion, $canal]);
                    }

                    $pdo->commit();
                    $mensajeExito = sprintf(
                        'Plan R01 aceptado y guardado en la tabla `accion` (%d acciones en estado Pendiente). Ya puedes revisar o imprimir P8 · Reporte R01.',
                        count($planGuardado['plan_r01'])
                    );
                } catch (Throwable $e) {
                    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $mensajeError = mensajeErrorBdAmigable($e, 'el guardado del plan aceptado');
                }
            }
        }
    }
}

$planActual = $_SESSION['agente_r01_plan'] ?? null;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>P7. Agente Estratega R01 — PREVERIX PMV</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Alata&family=Instrument+Sans:wght@400;500;600;700&family=Spline+Sans+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../public/css/estilos.css?v=<?= (int)@filemtime(__DIR__ . '/../public/css/estilos.css') ?>">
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
                <a href="extraer.php" class="enlace-nav">P5 · Extraer afirmaciones</a>
                <a href="mapa.php" class="enlace-nav">P6 · Auditor y Mapa</a>
                <a href="agente.php" class="enlace-nav activo" aria-current="page">P7 · Estratega R01</a>
                <a href="reporte_r01.php" class="enlace-nav">P8 · Reporte R01</a>
            </nav>
        </div>
    </header>

    <main class="contenedor-pagina">
        <section class="encabezado-pantalla">
            <div>
                <h1 class="titulo-pantalla">P7. Agente Estratega R01</h1>
                <p class="descripcion-pantalla">
                    El agente consulta MySQL únicamente con herramientas de solo lectura (<code>MCP_DB_USER</code>) y propone acciones; la persona valida y acepta antes de escribir en <code>accion</code>.
                </p>
            </div>
            <div class="controles-encabezado">
                <form method="post" action="agente.php" style="display:inline;">
                    <input type="hidden" name="accion_form" value="generar_plan">
                    <button type="submit" class="boton boton-primario">
                        Generar propuesta de Plan R01
                    </button>
                </form>
                <a href="reporte_r01.php" class="boton boton-secundario">Ver P8 · Reporte R01</a>
            </div>
        </section>

        <?php if ($mensajeError !== null): ?>
            <div class="alerta alerta-error" role="alert"><?= h_agente($mensajeError) ?></div>
        <?php endif; ?>

        <?php if ($mensajeExito !== null): ?>
            <div class="alerta alerta-exito" role="status"><?= h_agente($mensajeExito) ?></div>
        <?php endif; ?>

        <?php if ($motivoRechazoPlan !== null): ?>
            <div class="alerta alerta-error" role="alert">
                <strong>Propuesta de Plan R01 rechazada por <code>validar_plan_r01()</code>:</strong>
                <?= h_agente($motivoRechazoPlan) ?>
                <?php if ($jsonCrudoRechazado !== null): ?>
                    <details style="margin-top: 0.5rem;">
                        <summary>Ver salida recibida del modelo</summary>
                        <pre style="white-space: pre-wrap; font-size: 0.8rem; margin-top: 0.4rem;"><?= h_agente($jsonCrudoRechazado) ?></pre>
                    </details>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- Propuesta de Plan R01 validada -->
        <?php if (is_array($planActual) && !empty($planActual['datos'])): ?>
            <?php $datosPlan = $planActual['datos']; ?>
            <section class="tarjeta" style="margin-bottom: 1.5rem;" aria-labelledby="titulo-plan-propuesto">
                <div class="encabezado-tarjeta">
                    <h2 id="titulo-plan-propuesto" class="titulo-tarjeta">Propuesta de Plan R01 (Validada en PHP puro)</h2>
                    <form method="post" action="agente.php" style="display:inline;">
                        <input type="hidden" name="accion_form" value="aceptar_plan">
                        <button type="submit" class="boton boton-primario">Aceptar plan</button>
                    </form>
                </div>

                <?php if (!empty($planActual['herramientas'])): ?>
                    <div class="agente-herramientas-turno" style="margin-bottom: 0.9rem;">
                        <span class="agente-herramientas-titulo">Herramientas invocadas:</span>
                        <?php foreach ($planActual['herramientas'] as $h): ?>
                            <span class="pastilla-evidencia evidencia-hecho-externo">
                                <?= h_agente($h['nombre']) ?>(<?= h_agente(json_encode($h['args'], JSON_UNESCAPED_UNICODE)) ?>)
                            </span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <div class="contenedor-tabla-matriz">
                    <table class="tabla-datos tabla-vacios-auditor">
                        <thead>
                            <tr>
                                <th>Paso</th>
                                <th>Acción</th>
                                <th>Cargo o canal oficial</th>
                                <th>Pertinencia</th>
                                <th>Confianza (evidencia)</th>
                                <th>Afirmaciones citadas</th>
                                <th>Tipo</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($datosPlan['plan_r01'] as $paso): ?>
                                <tr>
                                    <td><strong>#<?= (int)$paso['paso'] ?></strong></td>
                                    <td><?= h_agente($paso['accion']) ?></td>
                                    <td><?= h_agente($paso['cargo_o_canal']) ?></td>
                                    <td><span class="insignia-modo"><?= h_agente($paso['pertinencia']) ?></span></td>
                                    <td><?= h_agente($paso['confianza']) ?></td>
                                    <td><code><?= h_agente(implode(', ', $paso['afirmaciones_citadas'])) ?></code></td>
                                    <td>
                                        <?= !empty($paso['es_verificacion']) ? 'Verificación' : 'Acción' ?>
                                        <?php if (!empty($paso['simulado'])): ?>
                                            <span class="etiqueta-simulado">Simulado</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if (!empty($datosPlan['vacios_que_limitan_el_plan'])): ?>
                    <div class="alerta alerta-advertencia" style="margin-top: 1rem;">
                        <strong>Vacíos que limitan el plan:</strong>
                        <ul style="margin: 0.4rem 0 0 1.2rem;">
                            <?php foreach ($datosPlan['vacios_que_limitan_el_plan'] as $v): ?>
                                <li><?= h_agente($v) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <div class="alerta alerta-advertencia" style="margin-top: 0.75rem; margin-bottom: 0;">
                    <strong>Advertencia obligatoria:</strong> <?= h_agente($datosPlan['advertencia']) ?>
                </div>

                <details style="margin-top: 1rem;">
                    <summary style="cursor: pointer; font-weight: 600;">
                        Ver JSON de Plan R01 (para <code>docs/examen-final/plan_r01.json</code>)
                    </summary>
                    <?php
                    $jsonPlanR01 = json_encode($datosPlan, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    ?>
                    <pre style="margin-top: 0.75rem; padding: 1rem; overflow-x: auto; background: #0f172a; color: #e2e8f0; border-radius: 8px; font-size: 0.82rem;"><?= h_agente($jsonPlanR01 !== false ? $jsonPlanR01 : '{}') ?></pre>
                </details>
            </section>
        <?php endif; ?>

        <!-- Panel de chat con el Agente Estratega R01 -->
        <section class="tarjeta" aria-labelledby="titulo-chat-agente">
            <div class="encabezado-tarjeta">
                <h2 id="titulo-chat-agente" class="titulo-tarjeta">Conversación con el Agente Estratega R01</h2>
                <form method="post" action="agente.php" style="display:inline;">
                    <input type="hidden" name="accion_form" value="limpiar_chat">
                    <button type="submit" class="boton boton-secundario">Reiniciar chat</button>
                </form>
            </div>

            <div class="agente-chat-historial">
                <?php if (count($_SESSION['agente_r01_chat']) === 0): ?>
                    <p class="celda-sin-cargos">
                        Realiza una consulta sobre el expediente, los cargos, las afirmaciones o los vacíos (ej.: «¿Qué vacíos críticos tenemos en Compras y Contratos?» o «¿Qué cargos simulados hay?»).
                    </p>
                <?php else: ?>
                    <?php foreach ($_SESSION['agente_r01_chat'] as $turno): ?>
                        <div class="agente-turno <?= $turno['rol'] === 'user' ? 'agente-turno-usuario' : 'agente-turno-modelo' ?>">
                            <div class="agente-turno-cabecera">
                                <strong><?= $turno['rol'] === 'user' ? 'Usuario' : 'Agente Estratega R01' ?></strong>
                            </div>
                            <?php if ($turno['rol'] === 'model' && !empty($turno['herramientas'])): ?>
                                <div class="agente-herramientas-turno">
                                    <span class="agente-herramientas-titulo">Herramientas invocadas:</span>
                                    <?php foreach ($turno['herramientas'] as $h): ?>
                                        <span class="pastilla-evidencia evidencia-hecho-externo">
                                            <?= h_agente($h['nombre']) ?>(<?= h_agente(json_encode($h['args'], JSON_UNESCAPED_UNICODE)) ?>)
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            <div class="agente-turno-cuerpo"><?= nl2br(h_agente($turno['texto'])) ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <form method="post" action="agente.php" class="seccion-formulario" style="margin-top: 1rem;">
                <input type="hidden" name="accion_form" value="enviar_pregunta">
                <div class="grupo-campo">
                    <label for="pregunta-agente" class="etiqueta-campo">Consulta al agente (solo lectura sobre MySQL)</label>
                    <textarea id="pregunta-agente" name="pregunta" rows="3" class="control-formulario" placeholder="Ej.: Resume el estado actual del expediente y qué pasos de verificación faltan antes de buscar una RFQ..."></textarea>
                </div>
                <button type="submit" class="boton boton-primario">Enviar consulta</button>
            </form>
        </section>
    </main>
</body>
</html>
