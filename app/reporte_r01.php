<?php
declare(strict_types=1);

/**
 * PREVERIX PMV — Pantalla P8: Reporte R01 imprimible (CSS @media print)
 * Reúne en una sola página:
 *   1. Ficha del expediente
 *   2. Mapa 3×3
 *   3. Vacíos del auditor
 *   4. Plan aceptado (tabla `accion`) con sus citas y estado
 *   5. Advertencia obligatoria + botón de imprimir / guardar como PDF
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auditor.php';
require_once __DIR__ . '/herramientas_agente.php';

function h_rep(mixed $valor): string
{
    return htmlspecialchars((string)$valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$errorSistema = null;
$expediente = null;
$acciones = [];
$auditoria = [
    'celdas'         => [],
    'vacios'         => [],
    'total_vacios'   => 0,
    'mensaje_cierre' => AUDITOR_MENSAJE_SIN_VACIOS,
];

try {
    $pdo = obtenerConexionPDO();
    $auditoria = auditar_matriz($pdo);
    $datosExp = ver_expediente();
    $expediente = $datosExp['expediente'];
    $acciones = $datosExp['acciones_r01'];
} catch (Throwable $e) {
    $errorSistema = 'No fue posible generar el reporte R01: ' . $e->getMessage();
}

$familiasOrden = ['Compras', 'Contratos', 'Tecnico'];
$nivelesOrden = ['Gerencia', 'Jefatura', 'Operativo'];
$mapaCeldas = [];
foreach ($auditoria['celdas'] as $celda) {
    $mapaCeldas[$celda['familia']][$celda['nivel']] = $celda;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>P8. Reporte R01 — PREVERIX PMV</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Alata&family=Instrument+Sans:wght@400;500;600;700&family=Spline+Sans+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../public/css/estilos.css?v=<?= (int)@filemtime(__DIR__ . '/../public/css/estilos.css') ?>">
</head>
<body>
    <header class="barra-superior no-imprimir">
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
                <a href="agente.php" class="enlace-nav">P7 · Estratega R01</a>
                <a href="reporte_r01.php" class="enlace-nav activo" aria-current="page">P8 · Reporte R01</a>
            </nav>
        </div>
    </header>

    <main class="contenedor-pagina reporte-r01-pagina">
        <section class="encabezado-pantalla">
            <div>
                <h1 class="titulo-pantalla">P8. Reporte ejecutivo R01 — PREVERIX</h1>
                <p class="descripcion-pantalla">
                    Emitido el <?= date('Y-m-d H:i') ?> · Trazabilidad de expediente, matriz 3×3, vacíos declarados y plan de acción R01.
                </p>
            </div>
            <div class="controles-encabezado no-imprimir">
                <button type="button" class="boton boton-primario" onclick="window.print()">
                    Imprimir / Guardar como PDF
                </button>
                <a href="agente.php" class="boton boton-secundario">Volver a P7 · Estratega</a>
            </div>
        </section>

        <?php if ($errorSistema !== null): ?>
            <div class="alerta alerta-error" role="alert"><?= h_rep($errorSistema) ?></div>
        <?php endif; ?>

        <!-- 1. Ficha del expediente -->
        <section class="tarjeta reporte-bloque" aria-labelledby="rep-expediente">
            <div class="encabezado-tarjeta">
                <h2 id="rep-expediente" class="titulo-tarjeta">1. Ficha del expediente</h2>
                <?php if ($expediente !== null): ?>
                    <span class="insignia-modo"><?= h_rep($expediente['estado_hito']) ?></span>
                <?php endif; ?>
            </div>
            <?php if ($expediente !== null): ?>
                <table class="tabla-atributos">
                    <tbody>
                        <tr><th>Cliente</th><td><?= h_rep($expediente['razon_social']) ?> (<?= h_rep($expediente['nombre_comercial']) ?>)</td></tr>
                        <tr><th>Dominio oficial</th><td><?= h_rep($expediente['dominio_oficial'] ?? '—') ?></td></tr>
                        <tr><th>Sector / Profundidad</th><td><?= h_rep($expediente['sector']) ?> · <?= h_rep($expediente['profundidad']) ?> (<?= h_rep($expediente['idiomas']) ?>)</td></tr>
                        <tr><th>Ruta comercial</th><td><?= h_rep($expediente['ruta']) ?></td></tr>
                        <tr><th>Oferta</th><td><?= h_rep($expediente['oferta']) ?></td></tr>
                        <tr><th>Objetivo</th><td><?= h_rep($expediente['objetivo']) ?></td></tr>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="celda-sin-cargos">No hay expediente registrado.</p>
            <?php endif; ?>
        </section>

        <!-- 2. Mapa 3x3 -->
        <section class="tarjeta reporte-bloque" aria-labelledby="rep-mapa">
            <div class="encabezado-tarjeta">
                <h2 id="rep-mapa" class="titulo-tarjeta">2. Mapa de investigación 3×3</h2>
                <span class="insignia-modo">Vacíos declarados: <?= (int)$auditoria['total_vacios'] ?></span>
            </div>
            <div class="contenedor-tabla-matriz">
                <table class="tabla-matriz-auditor reporte-tabla-compacta">
                    <colgroup>
                        <col class="col-matriz-familia">
                        <col class="col-matriz-nivel">
                        <col class="col-matriz-nivel">
                        <col class="col-matriz-nivel">
                    </colgroup>
                    <thead>
                        <tr>
                            <th>Familia</th>
                            <th>Gerencia</th>
                            <th>Jefatura</th>
                            <th>Operativo</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($familiasOrden as $familia): ?>
                            <tr>
                                <th scope="row" class="encabezado-fila-matriz"><?= h_rep($familia) ?></th>
                                <?php foreach ($nivelesOrden as $nivel): ?>
                                    <?php $c = $mapaCeldas[$familia][$nivel] ?? null; ?>
                                    <td>
                                        <?php if ($c !== null): ?>
                                            <div class="celda-matriz-card reporte-celda-compacta">
                                                <strong><?= h_rep($c['estado']) ?></strong>
                                                <div style="font-size: 0.78rem;">
                                                    Prioridad: <?= h_rep($c['prioridad']) ?> · <?= (int)$c['total_cargos'] ?> cargo(s) · <?= (int)$c['total_afirmaciones'] ?> afirm.
                                                </div>
                                                <?php if (!empty($c['cargos'])): ?>
                                                    <div style="font-size: 0.76rem; color: #334155;">
                                                        <?php foreach ($c['cargos'] as $cargo): ?>
                                                            <div>
                                                                • <?= h_rep($cargo['titulo_literal']) ?>
                                                                <?php if (!empty($cargo['es_simulado'])): ?>
                                                                    <span class="etiqueta-simulado">Simulado</span>
                                                                <?php endif; ?>
                                                            </div>
                                                        <?php endforeach; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- 3. Vacíos del auditor -->
        <section class="tarjeta reporte-bloque" aria-labelledby="rep-vacios">
            <div class="encabezado-tarjeta">
                <h2 id="rep-vacios" class="titulo-tarjeta">3. Vacíos declarados por el Auditor</h2>
            </div>
            <?php if (count($auditoria['vacios']) === 0): ?>
                <div class="alerta alerta-exito"><?= h_rep(AUDITOR_MENSAJE_SIN_VACIOS) ?></div>
            <?php else: ?>
                <table class="tabla-datos tabla-vacios-auditor">
                    <thead>
                        <tr>
                            <th>Celda</th>
                            <th>Prioridad</th>
                            <th>Estado</th>
                            <th>Motivo</th>
                            <th>Tarea correctiva</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($auditoria['vacios'] as $v): ?>
                            <tr>
                                <td><strong><?= h_rep($v['celda']) ?></strong></td>
                                <td><?= h_rep($v['prioridad']) ?></td>
                                <td><?= h_rep($v['estado']) ?></td>
                                <td><?= h_rep($v['motivo']) ?></td>
                                <td><?= h_rep($v['tarea_correctiva']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>

        <!-- 4. Plan aceptado -->
        <section class="tarjeta reporte-bloque" aria-labelledby="rep-plan">
            <div class="encabezado-tarjeta">
                <h2 id="rep-plan" class="titulo-tarjeta">4. Plan de acción R01 aceptado</h2>
                <span class="insignia-modo"><?= count($acciones) ?> acción(es)</span>
            </div>
            <?php if (count($acciones) === 0): ?>
                <p class="celda-sin-cargos">No hay acciones registradas todavía. Genera y acepta un plan en P7 · Estratega R01.</p>
            <?php else: ?>
                <table class="tabla-datos tabla-vacios-auditor">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Descripción y citas</th>
                            <th>Canal / Cargo</th>
                            <th>Responsable</th>
                            <th>Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($acciones as $idx => $act): ?>
                            <tr>
                                <td><strong><?= $idx + 1 ?></strong></td>
                                <td><?= h_rep($act['descripcion']) ?></td>
                                <td><?= h_rep($act['canal'] ?? '—') ?></td>
                                <td><?= h_rep($act['responsable'] ?? '—') ?></td>
                                <td><span class="insignia-modo"><?= h_rep($act['estado']) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>

        <!-- 5. Advertencia obligatoria -->
        <section class="alerta alerta-advertencia reporte-bloque" role="note">
            <p style="margin: 0 0 0.35rem;"><strong>Advertencia obligatoria:</strong> El plan no garantiza una solicitud de cotización.</p>
            <p style="margin: 0;"><strong>Cierre del Auditor:</strong> <?= h_rep($auditoria['mensaje_cierre']) ?></p>
        </section>
    </main>
</body>
</html>
