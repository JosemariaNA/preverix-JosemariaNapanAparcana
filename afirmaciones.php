<?php
declare(strict_types=1);

/**
 * PREVERIX PMV — Pantalla P4: Registrar o corregir afirmación
 * Construida con HTML5, CSS propio y JavaScript puro (sin frameworks).
 */
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>P4. Registrar o corregir afirmación — PREVERIX PMV</title>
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
                <a href="detalle.php" class="enlace-nav">P3 · Detalle con evidencia</a>
                <a href="afirmaciones.php" class="enlace-nav activo" aria-current="page">P4 · Registrar / corregir</a>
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
                <h1 class="titulo-pantalla">P4. Registrar o corregir afirmación</h1>
                <p class="descripcion-pantalla">
                    Toda afirmación exige una fuente documental válida (INV-1). Ninguna corrección sobrescribe valores previos: crea una versión nueva e historiza la anterior en transacción PDO (INV-6).
                </p>
            </div>
        </section>

        <div id="alerta-p4" class="alerta oculta" role="alert" aria-live="polite"></div>

        <!-- Selector de modo: Registrar nueva v1 vs Corregir existente (v+1) -->
        <div class="selector-pestanas-p4" role="tablist" aria-label="Modo de operación sobre afirmaciones">
            <button type="button" id="tab-modo-registrar" class="pestana-p4 activa">
                1. Registrar nueva afirmación (v1)
                <span class="pestana-subtexto">Inserta un atributo nuevo respaldado obligatoriamente por una fuente (INV-1).</span>
            </button>
            <button type="button" id="tab-modo-corregir" class="pestana-p4">
                2. Corregir afirmación existente (nueva versión v+1)
                <span class="pestana-subtexto">Marca la versión previa como histórica e inserta una fila nueva sin UPDATE del valor (INV-6).</span>
            </button>
        </div>

        <div class="rejilla-expediente">
            <!-- Columna izquierda: Formulario principal -->
            <section class="tarjeta" aria-labelledby="titulo-formulario-p4">
                <div class="encabezado-tarjeta">
                    <h2 id="titulo-formulario-p4" class="titulo-tarjeta">Registrar nueva afirmación con fuente obligatoria</h2>
                    <span id="insignia-modo-p4" class="insignia-modo">Modo registro · Versión inicial v1 (INV-1)</span>
                </div>

                <form id="form-afirmacion" novalidate>
                    <input type="hidden" id="expediente_id" name="expediente_id" value="1">

                    <!-- Bloque A1: Selección de sujeto y atributo (Modo Registrar) -->
                    <div id="bloque-sujeto-nuevo" class="seccion-formulario">
                        <h3 class="subtitulo-seccion">1. Sujeto y atributo de la nueva afirmación</h3>

                        <div class="fila-campos">
                            <div class="grupo-campo">
                                <label for="sujeto_tipo" class="etiqueta-campo">
                                    Tipo de entidad sujeto<span class="marca-obligatorio">*</span>
                                </label>
                                <select id="sujeto_tipo" name="sujeto_tipo" class="control-formulario">
                                    <option value="cargo">Cargo</option>
                                    <option value="persona">Persona (simulada DEMO-)</option>
                                    <option value="organizacion">Organización</option>
                                    <option value="sede">Sede</option>
                                    <option value="vinculo">Vínculo</option>
                                    <option value="canal">Canal oficial</option>
                                </select>
                                <div id="error-sujeto_tipo" class="mensaje-error-campo" aria-live="polite"></div>
                            </div>

                            <div class="grupo-campo">
                                <label for="sujeto_id" class="etiqueta-campo">
                                    Entidad específica<span class="marca-obligatorio">*</span>
                                </label>
                                <select id="sujeto_id" name="sujeto_id" class="control-formulario">
                                    <option value="">Cargando entidades...</option>
                                </select>
                                <div id="error-sujeto_id" class="mensaje-error-campo" aria-live="polite"></div>
                            </div>
                        </div>

                        <div class="grupo-campo">
                            <label for="atributo" class="etiqueta-campo">
                                Nombre del atributo<span class="marca-obligatorio">*</span>
                            </label>
                            <input
                                type="text"
                                id="atributo"
                                name="atributo"
                                class="control-formulario"
                                maxlength="150"
                                placeholder="Ej. funcion_clave_rfq, requisito_homologacion, alcance_tecnico"
                            >
                            <div id="error-atributo" class="mensaje-error-campo" aria-live="polite"></div>
                        </div>
                    </div>

                    <!-- Bloque A2: Selección de afirmación vigente a corregir (Modo Corregir · INV-6) -->
                    <div id="bloque-origen-corregir" class="seccion-formulario" style="display:none;">
                        <h3 class="subtitulo-seccion">1. Afirmación vigente a corregir mediante nueva versión (INV-6)</h3>

                        <div class="grupo-campo">
                            <label for="afirmacion_origen_id" class="etiqueta-campo">
                                Afirmación vigente actual<span class="marca-obligatorio">*</span>
                            </label>
                            <select id="afirmacion_origen_id" name="afirmacion_origen_id" class="control-formulario">
                                <option value="">Cargando afirmaciones vigentes...</option>
                            </select>
                            <div id="error-afirmacion_origen_id" class="mensaje-error-campo" aria-live="polite"></div>
                        </div>

                        <div id="resumen-version-previa" class="resumen-version-previa" style="display:none;"></div>
                    </div>

                    <!-- Bloque B: Contenido, Estado de evidencia y Vigencia (INV-5) -->
                    <div class="seccion-formulario">
                        <h3 class="subtitulo-seccion">2. Contenido, estado de evidencia y vigencia (INV-5)</h3>

                        <div class="grupo-campo">
                            <label id="etiqueta-valor-afirmacion" for="valor" class="etiqueta-campo">
                                Valor o enunciado verificable de la afirmación<span class="marca-obligatorio">*</span>
                            </label>
                            <textarea
                                id="valor"
                                name="valor"
                                class="control-formulario"
                                required
                                placeholder="Escriba el dato extraído o corregido sin incluir correos electrónicos ni teléfonos personales."
                            ></textarea>
                            <div id="error-valor" class="mensaje-error-campo" aria-live="polite"></div>
                        </div>

                        <div class="fila-campos">
                            <div class="grupo-campo">
                                <label for="estado_evidencia" class="etiqueta-campo">
                                    Estado de evidencia (7 estados · INV-5)<span class="marca-obligatorio">*</span>
                                </label>
                                <select id="estado_evidencia" name="estado_evidencia" class="control-formulario" required>
                                    <option value="Confirmado por el cliente">Confirmado por el cliente</option>
                                    <option value="Declarado por el profesional">Declarado por el profesional</option>
                                    <option value="Corroborado por fuentes independientes">Corroborado por fuentes independientes</option>
                                    <option value="Reportado por tercero" selected>Reportado por tercero</option>
                                    <option value="Sugerido por PREVERIX">Sugerido por PREVERIX</option>
                                    <option value="Pendiente o en conflicto">Pendiente o en conflicto</option>
                                    <option value="Validado por el usuario">Validado por el usuario</option>
                                </select>
                                <div id="error-estado_evidencia" class="mensaje-error-campo" aria-live="polite"></div>
                            </div>

                            <div class="grupo-campo">
                                <label for="vigencia" class="etiqueta-campo">
                                    Vigencia de la versión creada (INV-5)<span class="marca-obligatorio">*</span>
                                </label>
                                <select id="vigencia" name="vigencia" class="control-formulario" required>
                                    <option value="vigente con evidencia" selected>vigente con evidencia</option>
                                    <option value="vigencia pendiente">vigencia pendiente</option>
                                </select>
                                <span class="ayuda-campo">La vigencia «histórico» se asigna automáticamente a la versión anterior superada (INV-6).</span>
                                <div id="error-vigencia" class="mensaje-error-campo" aria-live="polite"></div>
                            </div>
                        </div>
                    </div>

                    <!-- Bloque C: Fuente obligatoria de respaldo (INV-1 e INV-4) -->
                    <div class="seccion-formulario">
                        <h3 class="subtitulo-seccion">3. Fuente documental obligatoria y fechas (INV-1 · INV-4)</h3>

                        <div class="conmutador-fuente">
                            <label class="casilla-linea" style="margin:0;">
                                <input type="radio" id="radio-fuente-existente" name="modo_fuente" value="existente" checked>
                                <span>Usar fuente ya registrada en la base</span>
                            </label>
                            <label class="casilla-linea" style="margin:0;">
                                <input type="radio" id="radio-fuente-nueva" name="modo_fuente" value="nueva">
                                <span>Registrar una fuente nueva en el mismo acto</span>
                            </label>
                        </div>

                        <div id="bloque-fuente-existente" class="grupo-campo">
                            <label for="fuente_id" class="etiqueta-campo">
                                Fuente registrada (`fuente_id`)<span class="marca-obligatorio">*</span>
                            </label>
                            <select id="fuente_id" name="fuente_id" class="control-formulario" required>
                                <option value="">Cargando fuentes...</option>
                            </select>
                            <span class="ayuda-campo">Para personas simuladas <code>DEMO-</code>, seleccione únicamente una fuente simulada <code>DEMO-FNT-*</code>.</span>
                            <div id="error-fuente_id" class="mensaje-error-campo" aria-live="polite"></div>
                        </div>

                        <div id="bloque-fuente-nueva" class="bloque-nueva-fuente" style="display:none;">
                            <div class="grupo-campo">
                                <label for="nueva_fuente_url" class="etiqueta-campo">
                                    URL oficial o código `DEMO-` de la fuente nueva<span class="marca-obligatorio">*</span>
                                </label>
                                <input
                                    type="text"
                                    id="nueva_fuente_url"
                                    name="nueva_fuente_url"
                                    class="control-formulario"
                                    placeholder="Ej. https://www.lasbambas.com/... o DEMO-FNT-04://simulado.preverix.local/nota"
                                >
                                <div id="error-nueva_fuente_url" class="mensaje-error-campo" aria-live="polite"></div>
                            </div>

                            <div class="fila-campos">
                                <div class="grupo-campo">
                                    <label for="nueva_fuente_autor" class="etiqueta-campo">Autor / Entidad emisora</label>
                                    <input type="text" id="nueva_fuente_autor" class="control-formulario" placeholder="Ej. Minera Las Bambas S.A.">
                                </div>
                                <div class="grupo-campo">
                                    <label for="nueva_fuente_seccion" class="etiqueta-campo">Sección o documento</label>
                                    <input type="text" id="nueva_fuente_seccion" class="control-formulario" placeholder="Ej. Comunicado de abastecimiento">
                                </div>
                            </div>

                            <div class="fila-campos" style="margin-top:0.85rem;">
                                <div class="grupo-campo">
                                    <label for="nueva_fuente_fecha_consulta" class="etiqueta-campo">
                                        Fecha de consulta de la fuente<span class="marca-obligatorio">*</span>
                                    </label>
                                    <input type="date" id="nueva_fuente_fecha_consulta" class="control-formulario">
                                    <div id="error-nueva_fuente_fecha_consulta" class="mensaje-error-campo" aria-live="polite"></div>
                                </div>
                                <div class="grupo-campo">
                                    <label for="nueva_fuente_fecha_dato" class="etiqueta-campo">Fecha del dato en fuente (opcional · INV-4)</label>
                                    <input type="date" id="nueva_fuente_fecha_dato" class="control-formulario">
                                    <div id="error-nueva_fuente_fecha_dato" class="mensaje-error-campo" aria-live="polite"></div>
                                </div>
                            </div>
                        </div>

                        <div class="fila-campos">
                            <div class="grupo-campo">
                                <label for="fecha_consulta" class="etiqueta-campo">
                                    Fecha de consulta de la afirmación<span class="marca-obligatorio">*</span>
                                </label>
                                <input type="date" id="fecha_consulta" name="fecha_consulta" class="control-formulario" required>
                                <div id="error-fecha_consulta" class="mensaje-error-campo" aria-live="polite"></div>
                            </div>

                            <div class="grupo-campo">
                                <label for="fecha_dato" class="etiqueta-campo">Fecha del dato (opcional · admite NULL)</label>
                                <input type="date" id="fecha_dato" name="fecha_dato" class="control-formulario">
                                <div id="error-fecha_dato" class="mensaje-error-campo" aria-live="polite"></div>
                            </div>
                        </div>
                    </div>

                    <div class="acciones-formulario">
                        <button type="submit" id="btn-guardar-afirmacion" class="boton boton-primario">
                            Registrar afirmación en base de datos
                        </button>
                    </div>
                </form>
            </section>

            <!-- Columna derecha: Últimas versiones e historial en tiempo real -->
            <aside>
                <section class="tarjeta" aria-label="Últimas afirmaciones y versiones registradas">
                    <div class="encabezado-tarjeta">
                        <h2 class="titulo-tarjeta">Últimas versiones en base de datos</h2>
                        <span class="insignia-modo">INV-6 en vivo</span>
                    </div>
                    <div id="lista-afirmaciones-recientes" class="lista-afirmaciones">
                        <div class="mensaje-vacio-seccion">Cargando historial reciente...</div>
                    </div>
                </section>
            </aside>
        </div>
    </main>

    <script src="public/js/afirmaciones.js"></script>
</body>
</html>
