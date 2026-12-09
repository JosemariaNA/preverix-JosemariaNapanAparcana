<?php
declare(strict_types=1);

/**
 * PREVERIX PMV — Pantalla P1: Ficha de expediente
 * Construida con HTML5, CSS propio y JavaScript vanilla (sin frameworks).
 */
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>P1. Ficha de expediente — PREVERIX PMV</title>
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
                <a href="expediente.php" class="enlace-nav activo" aria-current="page">P1 · Ficha de expediente</a>
                <a href="directorio.php" class="enlace-nav">P2 · Directorio</a>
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
                <h1 class="titulo-pantalla">P1. Ficha de expediente</h1>
                <p class="descripcion-pantalla">
                    Punto único de verdad sobre la misión comercial B2B: cliente objetivo, país de operación, oferta, objetivo R00/R01 y decisiones de alcance.
                </p>
            </div>
            <div class="controles-encabezado">
                <label for="selector-expediente" class="etiqueta-campo" style="margin:0;">Expediente:</label>
                <select id="selector-expediente" class="selector-expediente" aria-label="Seleccionar expediente">
                    <option value="">Cargando...</option>
                </select>
                <button type="button" id="btn-nuevo-expediente" class="boton boton-secundario">
                    + Nuevo expediente
                </button>
            </div>
        </section>

        <div id="alerta-global" class="alerta oculta" role="alert" aria-live="polite"></div>

        <div class="rejilla-expediente">
            <!-- Columna principal: Formulario de creación / edición -->
            <section class="tarjeta" aria-labelledby="titulo-formulario">
                <div class="encabezado-tarjeta">
                    <h2 id="titulo-formulario" class="titulo-tarjeta">Editar ficha del expediente</h2>
                    <span id="insignia-modo" class="insignia-modo">Cargando...</span>
                </div>

                <form id="form-expediente" novalidate>
                    <input type="hidden" id="expediente_id" name="id" value="">

                    <!-- Bloque 1: Organización cliente y país -->
                    <div class="seccion-formulario">
                        <h3 class="subtitulo-seccion">1. Identificación del cliente y ubicación principal</h3>

                        <div class="fila-campos">
                            <div class="grupo-campo">
                                <label for="cliente" class="etiqueta-campo">
                                    Cliente (Razón social)<span class="marca-obligatorio">*</span>
                                </label>
                                <input
                                    type="text"
                                    id="cliente"
                                    name="cliente"
                                    class="control-formulario"
                                    maxlength="255"
                                    required
                                    placeholder="Ej. Minera Las Bambas S.A."
                                >
                                <label class="casilla-linea">
                                    <input type="checkbox" id="es_simulado" name="es_simulado">
                                    <span>Registro simulado de prueba (exige código <code>DEMO-</code> · INV-8)</span>
                                </label>
                                <div id="error-cliente" class="mensaje-error-campo" aria-live="polite"></div>
                            </div>

                            <div class="grupo-campo">
                                <label for="pais" class="etiqueta-campo">
                                    País de operación<span class="marca-obligatorio">*</span>
                                </label>
                                <input
                                    type="text"
                                    id="pais"
                                    name="pais"
                                    class="control-formulario"
                                    maxlength="100"
                                    required
                                    placeholder="Ej. Perú"
                                >
                                <span class="ayuda-campo">Se registra en la sede principal asociada a la organización cliente.</span>
                                <div id="error-pais" class="mensaje-error-campo" aria-live="polite"></div>
                            </div>
                        </div>

                        <div class="fila-campos">
                            <div class="grupo-campo">
                                <label for="nombre_comercial" class="etiqueta-campo">Nombre comercial</label>
                                <input
                                    type="text"
                                    id="nombre_comercial"
                                    name="nombre_comercial"
                                    class="control-formulario"
                                    maxlength="255"
                                    placeholder="Ej. Las Bambas"
                                >
                            </div>

                            <div class="grupo-campo">
                                <label for="dominio_oficial" class="etiqueta-campo">Dominio web oficial</label>
                                <input
                                    type="text"
                                    id="dominio_oficial"
                                    name="dominio_oficial"
                                    class="control-formulario"
                                    maxlength="255"
                                    placeholder="Ej. lasbambas.com"
                                >
                                <span class="ayuda-campo">Solo dominio corporativo (sin correos personales ni redes sociales).</span>
                                <div id="error-dominio_oficial" class="mensaje-error-campo" aria-live="polite"></div>
                            </div>
                        </div>

                        <div class="fila-campos">
                            <div class="grupo-campo">
                                <label for="alias_es" class="etiqueta-campo">Alias en español</label>
                                <input
                                    type="text"
                                    id="alias_es"
                                    name="alias_es"
                                    class="control-formulario"
                                    maxlength="255"
                                    placeholder="Ej. Minera Las Bambas"
                                >
                            </div>

                            <div class="grupo-campo">
                                <label for="alias_en" class="etiqueta-campo">Alias en inglés</label>
                                <input
                                    type="text"
                                    id="alias_en"
                                    name="alias_en"
                                    class="control-formulario"
                                    maxlength="255"
                                    placeholder="Ej. Las Bambas Mining Company"
                                >
                            </div>
                        </div>

                        <div class="fila-campos">
                            <div class="grupo-campo">
                                <label for="nombre_sede" class="etiqueta-campo">Sede corporativa principal</label>
                                <input
                                    type="text"
                                    id="nombre_sede"
                                    name="nombre_sede"
                                    class="control-formulario"
                                    maxlength="255"
                                    placeholder="Ej. Sede Corporativa Lima"
                                >
                            </div>

                            <div class="grupo-campo">
                                <label for="ciudad_sede" class="etiqueta-campo">Ciudad / Región de sede principal</label>
                                <input
                                    type="text"
                                    id="ciudad_sede"
                                    name="ciudad_sede"
                                    class="control-formulario"
                                    maxlength="150"
                                    placeholder="Ej. Lima"
                                >
                            </div>
                        </div>
                    </div>

                    <!-- Bloque 2: Oferta y objetivo comercial -->
                    <div class="seccion-formulario">
                        <h3 class="subtitulo-seccion">2. Oferta del proveedor y objetivo de apertura B2B</h3>

                        <div class="grupo-campo">
                            <label for="oferta" class="etiqueta-campo">
                                Oferta comercial y relación previa<span class="marca-obligatorio">*</span>
                            </label>
                            <textarea
                                id="oferta"
                                name="oferta"
                                class="control-formulario"
                                required
                                placeholder="Describa los productos o soluciones ofertadas (ej. rejillas, plataformas y tuberías PRFV) y la condición de historial con el cliente."
                            ></textarea>
                            <div id="error-oferta" class="mensaje-error-campo" aria-live="polite"></div>
                        </div>

                        <div class="grupo-campo">
                            <label for="objetivo" class="etiqueta-campo">
                                Objetivo comercial verificable (R00 / R01)<span class="marca-obligatorio">*</span>
                            </label>
                            <textarea
                                id="objetivo"
                                name="objetivo"
                                class="control-formulario"
                                required
                                placeholder="Defina el criterio verificable de éxito en R00 (cargo/canal oficial) y R01 (primera solicitud formal de cotización RFQ)."
                            ></textarea>
                            <div id="error-objetivo" class="mensaje-error-campo" aria-live="polite"></div>
                        </div>
                    </div>

                    <!-- Bloque 3: Decisiones estructuradas de diseño (Sección B de D0.pdf) -->
                    <div class="seccion-formulario">
                        <h3 class="subtitulo-seccion">3. Ruta comercial y decisiones estructuradas del expediente</h3>

                        <div class="fila-campos-tres">
                            <div class="grupo-campo">
                                <label for="sector" class="etiqueta-campo">Sector industrial</label>
                                <select id="sector" name="sector" class="control-formulario">
                                    <option value="Mineria">Minería</option>
                                    <option value="Energia">Energía</option>
                                    <option value="Construccion">Construcción</option>
                                    <option value="Industria">Industria</option>
                                    <option value="Otro">Otro</option>
                                </select>
                                <div id="error-sector" class="mensaje-error-campo" aria-live="polite"></div>
                            </div>

                            <div class="grupo-campo">
                                <label for="profundidad" class="etiqueta-campo">Profundidad de mapeo</label>
                                <select id="profundidad" name="profundidad" class="control-formulario">
                                    <option value="Estandar">Estándar (sedes, áreas clave y canales)</option>
                                    <option value="Estrategico">Estratégico (alta dirección)</option>
                                    <option value="Operativo">Operativo (detalle de planta)</option>
                                </select>
                                <div id="error-profundidad" class="mensaje-error-campo" aria-live="polite"></div>
                            </div>

                            <div class="grupo-campo">
                                <label for="idiomas" class="etiqueta-campo">Idiomas de fuentes y cargos</label>
                                <select id="idiomas" name="idiomas" class="control-formulario">
                                    <option value="es,en">Español e inglés (es,en)</option>
                                    <option value="es">Solo español (es)</option>
                                    <option value="en">Solo inglés (en)</option>
                                </select>
                                <div id="error-idiomas" class="mensaje-error-campo" aria-live="polite"></div>
                            </div>
                        </div>

                        <div class="fila-campos">
                            <div class="grupo-campo">
                                <label for="ruta" class="etiqueta-campo">Ruta comercial</label>
                                <select id="ruta" name="ruta" class="control-formulario">
                                    <option value="R00_R01">R00 → R01 (Conocer organización → Primera RFQ)</option>
                                    <option value="R00">Solo R00 (Conocer la organización)</option>
                                    <option value="R01">Solo R01 (Primera cotización RFQ)</option>
                                </select>
                                <div id="error-ruta" class="mensaje-error-campo" aria-live="polite"></div>
                            </div>

                            <div class="grupo-campo">
                                <label for="estado_hito" class="etiqueta-campo">Estado actual del hito</label>
                                <select id="estado_hito" name="estado_hito" class="control-formulario">
                                    <option value="R00_pendiente">R00 pendiente</option>
                                    <option value="R00_cumplido">R00 cumplido</option>
                                    <option value="R01_pendiente">R01 pendiente (R00 cumplido)</option>
                                    <option value="R01_cumplido">R01 cumplido (RFQ oficial recibida)</option>
                                    <option value="pendiente">Pendiente (general)</option>
                                    <option value="cumplido">Cumplido (general)</option>
                                </select>
                                <div id="error-estado_hito" class="mensaje-error-campo" aria-live="polite"></div>
                            </div>
                        </div>
                    </div>

                    <div class="acciones-formulario">
                        <button type="button" id="btn-cancelar-nuevo" class="boton boton-secundario" style="display:none;">
                            Cancelar y volver al expediente activo
                        </button>
                        <button type="submit" id="btn-guardar-expediente" class="boton boton-primario">
                            Guardar cambios del expediente
                        </button>
                    </div>
                </form>
            </section>

            <!-- Columna lateral: Estado de hitos R00/R01, trazabilidad y sedes -->
            <aside>
                <section class="tarjeta" aria-label="Estado de hitos comerciales">
                    <div class="encabezado-tarjeta">
                        <h2 class="titulo-tarjeta">Ruta comercial e hitos</h2>
                    </div>
                    <div class="bloque-hitos">
                        <div class="item-hito">
                            <div class="cabecera-hito">
                                <span class="codigo-hito">Hito R00 · Conocer la organización</span>
                                <span id="pastilla-r00" class="pastilla-estado pastilla-pendiente">Pendiente</span>
                            </div>
                            <p class="detalle-hito">
                                Identificar al menos un cargo pertinente o canal oficial respaldado por evidencia verificable y vigente.
                            </p>
                        </div>
                        <div class="item-hito">
                            <div class="cabecera-hito">
                                <span class="codigo-hito">Hito R01 · Primera cotización (RFQ)</span>
                                <span id="pastilla-r01" class="pastilla-estado pastilla-pendiente">Pendiente</span>
                            </div>
                            <p class="detalle-hito">
                                Recibir solicitud formal de cotización por vía oficial de compras o contratos.
                            </p>
                        </div>
                    </div>
                </section>

                <section class="tarjeta" aria-label="Resumen de trazabilidad en base de datos">
                    <div class="encabezado-tarjeta">
                        <h2 class="titulo-tarjeta">Trazabilidad del expediente</h2>
                    </div>
                    <div class="rejilla-metricas">
                        <div class="caja-metrica">
                            <div id="m-fuentes-oficiales" class="valor-metrica">0</div>
                            <div class="etiqueta-metrica">Fuentes oficiales reales</div>
                        </div>
                        <div class="caja-metrica">
                            <div id="m-cargos" class="valor-metrica">0</div>
                            <div class="etiqueta-metrica">Cargos mapeados</div>
                        </div>
                        <div class="caja-metrica">
                            <div id="m-evidencias-vigentes" class="valor-metrica">0</div>
                            <div class="etiqueta-metrica">Evidencias vigentes oficiales</div>
                        </div>
                        <div class="caja-metrica">
                            <div id="m-historicas" class="valor-metrica">0</div>
                            <div class="etiqueta-metrica">Versiones históricas (INV-6)</div>
                        </div>
                        <div class="caja-metrica">
                            <div id="m-celdas-criticas" class="valor-metrica">0 / 9</div>
                            <div class="etiqueta-metrica">Celdas cubiertas matriz 3×3</div>
                        </div>
                        <div class="caja-metrica">
                            <div id="m-acciones" class="valor-metrica">0</div>
                            <div class="etiqueta-metrica">Acciones plan R01</div>
                        </div>
                    </div>
                    <p class="nota-reglas">
                        <strong>Aislamiento DEMO- (INV-8):</strong>
                        <span id="m-demo-aislados" class="pastilla-estado pastilla-demo">0 personas · 0 fuentes</span>
                        excluidos del conteo oficial R00/R01.
                    </p>
                </section>

                <section class="tarjeta" aria-label="Sedes vinculadas al cliente">
                    <div class="encabezado-tarjeta">
                        <h2 class="titulo-tarjeta">Sedes de la organización</h2>
                    </div>
                    <ul id="lista-sedes" class="lista-sedes">
                        <li>Cargando sedes...</li>
                    </ul>
                </section>
            </aside>
        </div>
    </main>

    <script src="public/js/expediente.js"></script>
</body>
</html>
