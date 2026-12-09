<?php
declare(strict_types=1);

/**
 * PREVERIX PMV — Pantalla P6: Auditor y Mapa 3×3
 * Muestra la matriz 3×3 coloreada por estado, conteo de cargos y afirmaciones,
 * enlaces a P3 por cada celda/cargo (con etiqueta «Simulado» en DEMO-) y la tabla de vacíos.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auditor.php';

function h_mapa(mixed $valor): string
{
    return htmlspecialchars((string)$valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function clase_css_estado_celda(string $estado): string
{
    return match ($estado) {
        AUDITOR_ESTADO_CON_EVIDENCIA_CLIENTE => 'celda-estado-con-evidencia',
        AUDITOR_ESTADO_EVIDENCIA_PARCIAL     => 'celda-estado-evidencia-parcial',
        AUDITOR_ESTADO_SOLO_SUGERIDA         => 'celda-estado-solo-sugerida',
        AUDITOR_ESTADO_SIN_EVIDENCIA         => 'celda-estado-sin-evidencia',
        default                              => 'celda-estado-no-aplica',
    };
}

function clase_pastilla_estado_celda(string $estado): string
{
    return match ($estado) {
        AUDITOR_ESTADO_CON_EVIDENCIA_CLIENTE => 'evidencia-hecho-fuerte',
        AUDITOR_ESTADO_EVIDENCIA_PARCIAL     => 'evidencia-hecho-externo',
        AUDITOR_ESTADO_SOLO_SUGERIDA         => 'evidencia-sugerido-preverix',
        AUDITOR_ESTADO_SIN_EVIDENCIA         => 'evidencia-conflicto',
        default                              => 'evidencia-sin-datos',
    };
}

$errorSistema = null;
$ultimosInformes = [];
$auditoria = [
    'celdas'          => [],
    'vacios'          => [],
    'total_vacios'    => 0,
    'mensaje_cierre'  => AUDITOR_MENSAJE_SIN_VACIOS,
    'resumen_estados' => [],
];

try {
    $pdo = obtenerConexionPDO();
    $auditoria = auditar_matriz($pdo);
    $stmtInf = $pdo->query(
        'SELECT id, resumen, total_vacios, fecha_generacion
         FROM informes
         ORDER BY fecha_generacion DESC, id DESC
         LIMIT 10'
    );
    $ultimosInformes = $stmtInf->fetchAll();
} catch (Throwable $e) {
    $errorSistema = 'No fue posible ejecutar la auditoría de la matriz: ' . $e->getMessage();
}

$familiasOrden = ['Compras', 'Contratos', 'Tecnico'];
$nivelesOrden = ['Gerencia', 'Jefatura', 'Operativo'];

$etiquetasFamilia = [
    'Compras'   => 'Compras de bienes',
    'Contratos' => 'Contratos',
    'Tecnico'   => 'Usuario técnico (planta)',
];

$etiquetasNivel = [
    'Gerencia'  => 'Gerencia (manager)',
    'Jefatura'  => 'Jefatura / Superintendencia',
    'Operativo' => 'Profesional / Operativo',
];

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
    <title>P6. Auditor y Mapa — PREVERIX PMV</title>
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
                <a href="mapa.php" class="enlace-nav activo" aria-current="page">P6 · Auditor y Mapa</a>
                <a href="agente.php" class="enlace-nav">P7 · Estratega R01</a>
                <a href="reporte_r01.php" class="enlace-nav">P8 · Reporte R01</a>
            </nav>
        </div>
    </header>

    <main class="contenedor-pagina">
        <section class="encabezado-pantalla">
            <div>
                <h1 class="titulo-pantalla">P6. Auditor determinista y Mapa 3×3</h1>
                <p class="descripcion-pantalla">
                    Contraste puro en PHP de las 9 celdas de <code>celda_matriz</code> contra <code>cargo</code> y <code>afirmacion</code> (sin llamadas a IA), con declaración explícita de vacíos y tareas correctivas del D0.
                </p>
            </div>
            <div class="controles-encabezado">
                <span class="insignia-modo">
                    Vacíos declarados: <?= (int)$auditoria['total_vacios'] ?>
                </span>
            </div>
        </section>

        <?php if ($errorSistema !== null): ?>
            <div class="alerta alerta-error" role="alert"><?= h_mapa($errorSistema) ?></div>
        <?php else: ?>
            <div class="alerta <?= $auditoria['total_vacios'] === 0 ? 'alerta-exito' : 'alerta-advertencia' ?>" role="status">
                <strong>Regla de cierre del Auditor:</strong> <?= h_mapa($auditoria['mensaje_cierre']) ?>
            </div>
        <?php endif; ?>

        <!-- Leyenda de los 5 estados de celda -->
        <section class="leyenda-visual" aria-label="Leyenda de estados de la matriz">
            <div class="leyenda-titulo">Estados de clasificación de la matriz 3×3 (D0 Sección F)</div>
            <div class="leyenda-items">
                <span class="pastilla-evidencia evidencia-hecho-fuerte">Con evidencia del cliente</span>
                <span class="pastilla-evidencia evidencia-hecho-externo">Evidencia parcial</span>
                <span class="pastilla-evidencia evidencia-sugerido-preverix">Solo sugerida</span>
                <span class="pastilla-evidencia evidencia-conflicto">Sin evidencia</span>
                <span class="pastilla-evidencia evidencia-sin-datos">No aplica</span>
                <span class="etiqueta-simulado">Simulado (DEMO-)</span>
            </div>
        </section>

        <!-- Matriz 3x3 coloreada -->
        <section class="tarjeta" style="margin-bottom: 1.5rem;" aria-labelledby="titulo-matriz-3x3">
            <div class="encabezado-tarjeta">
                <h2 id="titulo-matriz-3x3" class="titulo-tarjeta">1. Matriz de investigación 3×3</h2>
                <span class="insignia-modo">Haz clic en cualquier celda o cargo para inspeccionar en P3</span>
            </div>

            <div class="contenedor-tabla-matriz">
                <table class="tabla-matriz-auditor">
                    <colgroup>
                        <col class="col-matriz-familia">
                        <col class="col-matriz-nivel">
                        <col class="col-matriz-nivel">
                        <col class="col-matriz-nivel">
                    </colgroup>
                    <thead>
                        <tr>
                            <th>Familia funcional</th>
                            <?php foreach ($nivelesOrden as $nivel): ?>
                                <th><?= h_mapa($etiquetasNivel[$nivel] ?? $nivel) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($familiasOrden as $familia): ?>
                            <tr>
                                <th scope="row" class="encabezado-fila-matriz">
                                    <?= h_mapa($etiquetasFamilia[$familia] ?? $familia) ?>
                                </th>
                                <?php foreach ($nivelesOrden as $nivel): ?>
                                    <?php
                                    $celda = $mapaCeldas[$familia][$nivel] ?? null;
                                    if ($celda === null) {
                                        echo '<td><div class="celda-matriz-card celda-estado-no-aplica">Sin definición en matriz</div></td>';
                                        continue;
                                    }
                                    $estado = (string)$celda['estado'];
                                    $claseCelda = clase_css_estado_celda($estado);
                                    $clasePastilla = clase_pastilla_estado_celda($estado);
                                    $cargos = $celda['cargos'] ?? [];
                                    $enlacePrincipal = count($cargos) > 0
                                        ? '../detalle.php?tipo=cargo&id=' . (int)$cargos[0]['id']
                                        : '../directorio.php';
                                    ?>
                                    <td>
                                        <div class="celda-matriz-card <?= h_mapa($claseCelda) ?>">
                                            <a href="<?= h_mapa($enlacePrincipal) ?>" class="celda-matriz-enlace-principal">
                                                <div class="celda-matriz-cabecera">
                                                    <span class="pastilla-evidencia <?= h_mapa($clasePastilla) ?>">
                                                        <?= h_mapa($estado) ?>
                                                    </span>
                                                    <span class="celda-matriz-prioridad">
                                                        Prioridad: <?= h_mapa($celda['prioridad']) ?>
                                                    </span>
                                                </div>
                                                <div class="celda-matriz-conteos">
                                                    <span><strong><?= (int)$celda['total_cargos'] ?></strong> cargo(s)</span>
                                                    <span>·</span>
                                                    <span><strong><?= (int)$celda['total_afirmaciones'] ?></strong> afirmación(es)</span>
                                                </div>
                                            </a>

                                            <?php if (count($cargos) > 0): ?>
                                                <ul class="celda-lista-cargos">
                                                    <?php foreach ($cargos as $cargo): ?>
                                                        <li>
                                                            <a href="../detalle.php?tipo=cargo&id=<?= (int)$cargo['id'] ?>" class="celda-cargo-link">
                                                                <span><?= h_mapa($cargo['titulo_literal']) ?></span>
                                                                <?php if (!empty($cargo['es_simulado'])): ?>
                                                                    <span class="etiqueta-simulado" title="Registro identificado con código DEMO- (INV-8)">Simulado</span>
                                                                <?php endif; ?>
                                                            </a>
                                                            <?php if (!empty($cargo['personas'])): ?>
                                                                <div class="celda-cargo-personas">
                                                                    <?php foreach ($cargo['personas'] as $persona): ?>
                                                                        <span class="celda-persona-item">
                                                                            <?= h_mapa($persona['nombre']) ?>
                                                                            <?php if (!empty($persona['es_simulado'])): ?>
                                                                                <span class="etiqueta-simulado">Simulado</span>
                                                                            <?php endif; ?>
                                                                        </span>
                                                                    <?php endforeach; ?>
                                                                </div>
                                                            <?php endif; ?>
                                                        </li>
                                                    <?php endforeach; ?>
                                                </ul>
                                            <?php else: ?>
                                                <div class="celda-sin-cargos">
                                                    Sin cargos asociados en esta celda.
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Tabla de vacíos declarados -->
        <section class="tarjeta" aria-labelledby="titulo-tabla-vacios">
            <div class="encabezado-tarjeta">
                <h2 id="titulo-tabla-vacios" class="titulo-tarjeta">2. Vacíos declarados y tareas correctivas</h2>
                <span class="insignia-modo">Desempate R01: Compras &gt; Contratos &gt; Técnico</span>
            </div>

            <?php if (count($auditoria['vacios']) === 0): ?>
                <div class="alerta alerta-exito" style="margin-bottom: 0;">
                    <?= h_mapa(AUDITOR_MENSAJE_SIN_VACIOS) ?>
                </div>
            <?php else: ?>
                <div class="contenedor-tabla-matriz">
                    <table class="tabla-datos tabla-vacios-auditor">
                        <thead>
                            <tr>
                                <th style="width: 14%;">Celda</th>
                                <th style="width: 8%;">Prioridad</th>
                                <th style="width: 13%;">Estado</th>
                                <th style="width: 30%;">Motivo del vacío</th>
                                <th style="width: 35%;">Tarea correctiva (incluye consultas D0)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($auditoria['vacios'] as $vacio): ?>
                                <tr>
                                    <td><strong><?= h_mapa($vacio['celda']) ?></strong></td>
                                    <td><?= h_mapa($vacio['prioridad']) ?></td>
                                    <td>
                                        <span class="pastilla-evidencia <?= h_mapa(clase_pastilla_estado_celda((string)$vacio['estado'])) ?>">
                                            <?= h_mapa($vacio['estado']) ?>
                                        </span>
                                    </td>
                                    <td><?= h_mapa($vacio['motivo']) ?></td>
                                    <td>
                                        <?php if (!empty($vacio['consultas_d0'])): ?>
                                            <div>Ejecutar búsqueda documental (<strong><?= h_mapa($vacio['consultas_d0']['codigo']) ?></strong>) con fuentes oficiales o independientes:</div>
                                            <div class="celda-consultas-d0">
                                                <div><code>ES: <?= h_mapa($vacio['consultas_d0']['es']) ?></code></div>
                                                <div><code>EN: <?= h_mapa($vacio['consultas_d0']['en']) ?></code></div>
                                            </div>
                                        <?php else: ?>
                                            <?= h_mapa($vacio['tarea_correctiva']) ?>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <!-- Últimos informes guardados desde n8n -->
        <section class="tarjeta" style="margin-top: 1.5rem;" aria-labelledby="titulo-informes-n8n">
            <div class="encabezado-tarjeta">
                <h2 id="titulo-informes-n8n" class="titulo-tarjeta">3. Últimos informes guardados desde n8n</h2>
                <span class="insignia-modo"><?= count($ultimosInformes) ?> registro(s)</span>
            </div>

            <?php if (count($ultimosInformes) === 0): ?>
                <p class="celda-sin-cargos">
                    Aún no hay informes guardados en la tabla <code>informes</code> desde <code>POST app/api/informe.php</code>.
                </p>
            <?php else: ?>
                <div class="contenedor-tabla-matriz">
                    <table class="tabla-datos tabla-vacios-auditor">
                        <thead>
                            <tr>
                                <th style="width: 8%;">ID</th>
                                <th style="width: 18%;">Fecha generación</th>
                                <th style="width: 12%;">Total vacíos</th>
                                <th style="width: 62%;">Resumen (dato plano)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($ultimosInformes as $inf): ?>
                                <tr>
                                    <td><strong>#<?= (int)$inf['id'] ?></strong></td>
                                    <td><?= h_mapa($inf['fecha_generacion']) ?></td>
                                    <td><span class="insignia-modo"><?= (int)$inf['total_vacios'] ?></span></td>
                                    <td><?= nl2br(h_mapa($inf['resumen'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
