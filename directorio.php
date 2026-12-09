<?php
declare(strict_types=1);

/**
 * PREVERIX PMV — Pantalla P2: Directorio de cargos, personas y evidencias
 * Construida en HTML5, CSS propio y JavaScript puro conectada por PDO a MySQL.
 */
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>P2. Directorio — PREVERIX PMV</title>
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
                <a href="directorio.php" class="enlace-nav activo" aria-current="page">P2 · Directorio</a>
                <a href="detalle.php" class="enlace-nav">P3 · Detalle con evidencia</a>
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
                <h1 class="titulo-pantalla">P2. Directorio de cargos y personas</h1>
                <p class="descripcion-pantalla">
                    Mapa verificable de cargos (con y sin titular), personas vinculadas (con y sin cargo) y respaldo documental con estado de evidencia y vigencia.
                </p>
            </div>
            <div class="controles-encabezado">
                <span id="subtitulo-cliente-directorio" class="insignia-modo">Cargando expediente...</span>
            </div>
        </section>

        <div id="alerta-directorio" class="alerta oculta" role="alert" aria-live="polite"></div>

        <!-- Barra de filtros funcionales por familia, nivel, estado de evidencia y vigencia -->
        <section class="barra-filtros" aria-label="Filtros del directorio">
            <div class="rejilla-filtros">
                <div class="grupo-campo" style="margin-bottom:0;">
                    <label for="filtro-familia" class="etiqueta-campo">Familia funcional</label>
                    <select id="filtro-familia" class="control-formulario">
                        <option value="">Todas las familias</option>
                        <option value="Compras">Compras</option>
                        <option value="Contratos">Contratos</option>
                        <option value="Tecnico">Técnico / Planta</option>
                        <option value="Logistica">Logística / Almacenes</option>
                        <option value="SIN_CARGO">Personas sin cargo asignado</option>
                    </select>
                </div>

                <div class="grupo-campo" style="margin-bottom:0;">
                    <label for="filtro-nivel" class="etiqueta-campo">Nivel jerárquico</label>
                    <select id="filtro-nivel" class="control-formulario">
                        <option value="">Todos los niveles</option>
                        <option value="Gerencia">Gerencia</option>
                        <option value="Jefatura">Jefatura / Superintendencia</option>
                        <option value="Operativo">Operativo / Profesional</option>
                        <option value="SIN_CARGO">Personas sin cargo asignado</option>
                    </select>
                </div>

                <div class="grupo-campo" style="margin-bottom:0;">
                    <label for="filtro-estado" class="etiqueta-campo">Estado de evidencia (INV-5)</label>
                    <select id="filtro-estado" class="control-formulario">
                        <option value="">Todos los estados (7)</option>
                        <option value="Confirmado por el cliente">Confirmado por el cliente</option>
                        <option value="Declarado por el profesional">Declarado por el profesional</option>
                        <option value="Corroborado por fuentes independientes">Corroborado por fuentes independientes</option>
                        <option value="Reportado por tercero">Reportado por tercero</option>
                        <option value="Sugerido por PREVERIX">Sugerido por PREVERIX</option>
                        <option value="Pendiente o en conflicto">Pendiente o en conflicto</option>
                        <option value="Validado por el usuario">Validado por el usuario</option>
                    </select>
                </div>

                <div class="grupo-campo" style="margin-bottom:0;">
                    <label for="filtro-vigencia" class="etiqueta-campo">Vigencia (INV-5)</label>
                    <select id="filtro-vigencia" class="control-formulario">
                        <option value="">Todas las vigencias (3)</option>
                        <option value="vigente con evidencia">vigente con evidencia</option>
                        <option value="vigencia pendiente">vigencia pendiente</option>
                        <option value="histórico">histórico</option>
                    </select>
                </div>
            </div>

            <div class="acciones-filtros">
                <label class="casilla-linea" style="margin-top:0;">
                    <input type="checkbox" id="filtro-ocultar-simulados">
                    <span>Ocultar registros con código <code>DEMO-</code> («Simulado»)</span>
                </label>
                <button type="button" id="btn-limpiar-filtros" class="boton boton-secundario">
                    Restablecer filtros
                </button>
            </div>
        </section>

        <!-- Leyenda de distinción visual obligatoria -->
        <section class="leyenda-visual" aria-label="Leyenda de distinción visual de evidencias">
            <span class="item-leyenda">
                <span class="muestra-hecho" aria-hidden="true"></span>
                <span><strong>Hecho verificable:</strong> borde sólido institucional (<em>Confirmado por el cliente</em>, <em>Corroborado</em>, <em>Validado</em>, etc.)</span>
            </span>
            <span class="item-leyenda">
                <span class="muestra-sugerido" aria-hidden="true"></span>
                <span><strong>Sugerido por PREVERIX:</strong> borde discontinuo, trama violeta e itálica (inferencia/hipótesis, nunca hecho)</span>
            </span>
            <span class="item-leyenda">
                <span class="etiqueta-simulado">Simulado</span>
                <span>Identifica todo registro con código <code>DEMO-</code></span>
            </span>
        </section>

        <!-- Cinta de contadores en vivo -->
        <section class="cinta-resumen-directorio" aria-label="Resumen de resultados visibles">
            <div class="caja-metrica">
                <div id="res-cargos" class="valor-metrica">0</div>
                <div class="etiqueta-metrica">Cargos listados</div>
            </div>
            <div class="caja-metrica">
                <div id="res-cargos-sin-titular" class="valor-metrica">0</div>
                <div class="etiqueta-metrica">Cargos sin titular</div>
            </div>
            <div class="caja-metrica">
                <div id="res-personas" class="valor-metrica">0</div>
                <div class="etiqueta-metrica">Personas listadas</div>
            </div>
            <div class="caja-metrica">
                <div id="res-personas-sin-cargo" class="valor-metrica">0</div>
                <div class="etiqueta-metrica">Personas sin cargo</div>
            </div>
            <div class="caja-metrica">
                <div id="res-sugeridos" class="valor-metrica">0</div>
                <div class="etiqueta-metrica">Afirmaciones «Sugerido»</div>
            </div>
            <div class="caja-metrica">
                <div id="res-simulados" class="valor-metrica">0</div>
                <div class="etiqueta-metrica">Registros «Simulado»</div>
            </div>
        </section>

        <!-- Sección 1: Cargos agrupados por sede (con y sin titular) -->
        <section class="tarjeta" aria-labelledby="titulo-seccion-cargos">
            <div class="encabezado-tarjeta">
                <h2 id="titulo-seccion-cargos" class="titulo-tarjeta">1. Cargos mapeados por sede y familia funcional</h2>
                <span class="insignia-modo">Incluye cargos sin titular · INV-2 / INV-3</span>
            </div>
            <div id="contenedor-cargos">
                <div class="mensaje-vacio-seccion">Cargando cargos desde MySQL...</div>
            </div>
        </section>

        <!-- Sección 2: Personas y vínculos (con cargo y sin cargo) -->
        <section class="tarjeta" aria-labelledby="titulo-seccion-personas">
            <div class="encabezado-tarjeta">
                <h2 id="titulo-seccion-personas" class="titulo-tarjeta">2. Personas vinculadas (con cargo y sin cargo conocido)</h2>
                <span class="insignia-modo">Incluye vínculos con cargo_id NULL · INV-3 / INV-8</span>
            </div>
            <div id="contenedor-personas">
                <div class="mensaje-vacio-seccion">Cargando personas desde MySQL...</div>
            </div>
        </section>

        <!-- Sección 3: Evidencias institucionales y canales oficiales del expediente -->
        <section class="tarjeta" aria-labelledby="titulo-seccion-institucional">
            <div class="encabezado-tarjeta">
                <h2 id="titulo-seccion-institucional" class="titulo-tarjeta">3. Hechos y evidencias sobre la organización, sedes y canales oficiales</h2>
                <span class="insignia-modo">Trazabilidad de fuentes · INV-1 / INV-4 / INV-5 / INV-6</span>
            </div>
            <div id="contenedor-institucional">
                <div class="mensaje-vacio-seccion">Cargando evidencias institucionales...</div>
            </div>
        </section>
    </main>

    <script src="public/js/directorio.js"></script>
</body>
</html>
