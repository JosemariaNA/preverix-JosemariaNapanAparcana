<?php
declare(strict_types=1);

/**
 * PREVERIX PMV — Pantalla P3: Detalle con evidencia atributo por atributo
 * Construida en HTML5, CSS propio y JavaScript puro conectada por PDO a MySQL.
 */
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>P3. Detalle con evidencia — PREVERIX PMV</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Alata&family=Instrument+Sans:wght@400;500;600;700&family=Spline+Sans+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="public/css/estilos.css">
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
                <a href="expediente.php" class="enlace-nav">P1 · Ficha de expediente</a>
                <a href="directorio.php" class="enlace-nav">P2 · Directorio</a>
                <a href="detalle.php" class="enlace-nav activo" aria-current="page">P3 · Detalle con evidencia</a>
                <a href="afirmaciones.php" class="enlace-nav">P4 · Registrar / corregir</a>
                <a href="app/extraer.php" class="enlace-nav">P5 · Extraer afirmaciones</a>
                <a href="app/mapa.php" class="enlace-nav">P6 · Auditor y Mapa</a>
                <a href="app/agente.php" class="enlace-nav">P7 · Estratega R01</a>
                <a href="app/reporte_r01.php" class="enlace-nav">P8 · Reporte R01</a>
            </nav>
        </div>
    </header>

    <main class="contenedor-pagina">
        <section class="encabezado-pantalla">
            <div>
                <span id="insignia-tipo-entidad" class="insignia-modo">Cargando entidad...</span>
                <h1 id="titulo-entidad-detalle" class="titulo-pantalla" style="margin-top:0.35rem;">
                    P3. Detalle con evidencia
                </h1>
                <p class="descripcion-pantalla">
                    Inspección atributo por atributo con fuente documental, fechas de dato/consulta e historial inmutable de versiones.
                </p>
            </div>
            <div class="controles-encabezado">
                <a href="directorio.php" class="boton boton-secundario">← Volver a P2 · Directorio</a>
                <select id="selector-entidad-p3" class="selector-expediente" aria-label="Cambiar de cargo o persona">
                    <option value="">Cargando registros...</option>
                </select>
            </div>
        </section>

        <div id="alerta-detalle" class="alerta oculta" role="alert" aria-live="polite"></div>

        <!-- Bloque exclusivo para Cargos: 3 campos separados exigidos por INV-2 -->
        <section id="bloque-inv2-cargo" class="rejilla-inv2-cargo" style="display:none;" aria-label="Denominación separada del cargo según INV-2">
            <div class="campo-separado-inv2">
                <span class="etiqueta-inv2">1. Título original literal (INV-2)</span>
                <div id="inv2-titulo-original" class="valor-inv2">—</div>
            </div>
            <div class="campo-separado-inv2">
                <span class="etiqueta-inv2">2. Idioma del título (INV-2)</span>
                <div id="inv2-idioma" class="valor-inv2">—</div>
            </div>
            <div class="campo-separado-inv2">
                <span class="etiqueta-inv2">3. Traducción al español (INV-2 · admite NULL)</span>
                <div id="inv2-traduccion" class="valor-inv2">—</div>
            </div>
        </section>

        <div class="rejilla-detalle">
            <!-- Sección 1: Ficha estructural atributo por atributo -->
            <section class="tarjeta" aria-labelledby="titulo-ficha-estructural">
                <div class="encabezado-tarjeta">
                    <h2 id="titulo-ficha-estructural" class="titulo-tarjeta">1. Atributos estructurales de la entidad</h2>
                    <span class="insignia-modo">Separación cargo / persona / vínculo · INV-3</span>
                </div>
                <table class="tabla-atributos">
                    <tbody id="cuerpo-tabla-atributos">
                        <tr><th>Estado</th><td>Cargando atributos...</td></tr>
                    </tbody>
                </table>
            </section>

            <!-- Sección 2: Vínculos asociados (separados de cargo y persona según INV-3) -->
            <section class="tarjeta" aria-labelledby="titulo-vinculos-detalle">
                <div class="encabezado-tarjeta">
                    <h2 id="titulo-vinculos-detalle" class="titulo-tarjeta">2. Relación en tabla Vínculo</h2>
                    <span class="insignia-modo">Referencia a cargo admite NULL · INV-3</span>
                </div>
                <div id="contenedor-vinculos-detalle">
                    <div class="mensaje-vacio-seccion">Cargando vínculos...</div>
                </div>
            </section>
        </div>

        <!-- Sección 3: Afirmaciones por atributo con fuente e historial completo de versiones (INV-1, INV-4, INV-5, INV-6) -->
        <section class="tarjeta" aria-labelledby="titulo-evidencias-versionadas">
            <div class="encabezado-tarjeta">
                <h2 id="titulo-evidencias-versionadas" class="titulo-tarjeta">
                    3. Afirmaciones respaldadas por atributo e historial de versiones
                </h2>
                <span class="insignia-modo">Versión vigente vs. históricas · INV-1 / INV-4 / INV-6</span>
            </div>
            <div id="contenedor-atributos-evidencia">
                <div class="mensaje-vacio-seccion">Cargando afirmaciones e historial de versiones...</div>
            </div>
        </section>
    </main>

    <script src="public/js/detalle.js"></script>
</body>
</html>
