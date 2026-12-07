/**
 * PREVERIX PMV — Lógica cliente en JavaScript puro (sin frameworks)
 * Pantalla P3: Detalle con evidencia atributo por atributo (INV-1, INV-2, INV-3, INV-4, INV-5, INV-6, INV-8)
 */

(function () {
    'use strict';

    const URL_API_DETALLE = 'api/detalle.php';

    const el = {
        selectorRapido: document.getElementById('selector-entidad-p3'),
        alertaDetalle: document.getElementById('alerta-detalle'),
        encabezadoTipo: document.getElementById('insignia-tipo-entidad'),
        tituloPrincipal: document.getElementById('titulo-entidad-detalle'),
        bloqueInv2Cargo: document.getElementById('bloque-inv2-cargo'),
        inv2TituloOriginal: document.getElementById('inv2-titulo-original'),
        inv2Idioma: document.getElementById('inv2-idioma'),
        inv2Traduccion: document.getElementById('inv2-traduccion'),
        cuerpoTablaAtributos: document.getElementById('cuerpo-tabla-atributos'),
        contenedorVinculos: document.getElementById('contenedor-vinculos-detalle'),
        contenedorAtributosEvidencia: document.getElementById('contenedor-atributos-evidencia')
    };

    function crearEtiquetaSimulado() {
        const span = document.createElement('span');
        span.className = 'etiqueta-simulado';
        span.textContent = 'Simulado';
        span.title = 'Registro identificado con código DEMO- (INV-8)';
        return span;
    }

    function obtenerClaseEstado(estado) {
        if (estado === 'Sugerido por PREVERIX') {
            return 'evidencia-sugerido-preverix';
        }
        if (estado === 'Pendiente o en conflicto') {
            return 'evidencia-conflicto';
        }
        if (
            estado === 'Confirmado por el cliente' ||
            estado === 'Corroborado por fuentes independientes' ||
            estado === 'Validado por el usuario'
        ) {
            return 'evidencia-hecho-fuerte';
        }
        return 'evidencia-hecho-externo';
    }

    function crearPastillaEstado(estado) {
        const span = document.createElement('span');
        span.className = 'pastilla-evidencia ' + obtenerClaseEstado(estado);
        if (estado === 'Sugerido por PREVERIX') {
            span.textContent = 'Inferencia · ' + estado;
        } else if (estado === 'Pendiente o en conflicto') {
            span.textContent = 'Revisión · ' + estado;
        } else {
            span.textContent = 'Hecho · ' + estado;
        }
        return span;
    }

    function crearPastillaVigencia(vigencia) {
        const span = document.createElement('span');
        let clase = 'vigencia-activa';
        if (vigencia === 'vigencia pendiente') {
            clase = 'vigencia-pendiente';
        } else if (vigencia === 'histórico') {
            clase = 'vigencia-historica';
        }
        span.className = 'pastilla-vigencia ' + clase;
        span.textContent = vigencia;
        return span;
    }

    function agregarFilaAtributo(nombreCampo, contenidoNodoOTexto) {
        const tr = document.createElement('tr');
        const th = document.createElement('th');
        th.scope = 'row';
        th.textContent = nombreCampo;

        const td = document.createElement('td');
        if (typeof contenidoNodoOTexto === 'string') {
            td.textContent = contenidoNodoOTexto;
        } else {
            td.appendChild(contenidoNodoOTexto);
        }

        tr.appendChild(th);
        tr.appendChild(td);
        el.cuerpoTablaAtributos.appendChild(tr);
    }

    /**
     * Renderiza la ficha estructurada de la fuente asociada a una versión de afirmación:
     * - Enlace oficial o código `DEMO-` con etiqueta «Simulado» (INV-1, INV-8)
     * - Fecha del dato (admite NULL: INV-4)
     * - Fecha de consulta (obligatoria NOT NULL: INV-4)
     */
    function crearFichaFuenteAsociada(fuente, fechaDatoAfirmacion, fechaConsultaAfirmacion) {
        const caja = document.createElement('div');
        caja.className = 'ficha-fuente-detalle';

        // Columna 1: Fuente (URL o código DEMO-)
        const colFuente = document.createElement('div');
        const lblF = document.createElement('span');
        lblF.className = 'dato-fuente-etiqueta';
        lblF.textContent = 'Fuente asociada (ID #' + fuente.id + ' · INV-1)';
        colFuente.appendChild(lblF);

        const lineaUrl = document.createElement('div');
        lineaUrl.className = 'metadatos-ficha';

        if (fuente.es_url_http) {
            const a = document.createElement('a');
            a.href = fuente.url;
            a.target = '_blank';
            a.rel = 'noopener noreferrer';
            a.className = 'enlace-fuente';
            a.textContent = fuente.url;
            lineaUrl.appendChild(a);
        } else {
            const code = document.createElement('code');
            code.textContent = fuente.url;
            lineaUrl.appendChild(code);
        }

        if (fuente.es_fuente_demo) {
            lineaUrl.appendChild(crearEtiquetaSimulado());
        }
        colFuente.appendChild(lineaUrl);

        if (fuente.seccion || fuente.autor) {
            const metaExtra = document.createElement('div');
            metaExtra.style.marginTop = '0.2rem';
            metaExtra.style.color = '#52606d';
            metaExtra.textContent = [fuente.autor, fuente.seccion].filter(Boolean).join(' · ');
            colFuente.appendChild(metaExtra);
        }

        // Columna 2: Fecha del dato (INV-4: admite NULL)
        const colFechaDato = document.createElement('div');
        const lblDato = document.createElement('span');
        lblDato.className = 'dato-fuente-etiqueta';
        lblDato.textContent = 'Fecha del dato (INV-4)';
        colFechaDato.appendChild(lblDato);

        const valDato = document.createElement('span');
        const fDatoEfectiva = fechaDatoAfirmacion || fuente.fecha_dato;
        if (fDatoEfectiva) {
            valDato.textContent = fDatoEfectiva;
        } else {
            valDato.className = 'valor-inv2-nulo';
            valDato.textContent = 'NULL (sin fecha en la fuente)';
        }
        colFechaDato.appendChild(valDato);

        // Columna 3: Fecha de consulta (INV-4: obligatoria NOT NULL)
        const colFechaCons = document.createElement('div');
        const lblCons = document.createElement('span');
        lblCons.className = 'dato-fuente-etiqueta';
        lblCons.textContent = 'Fecha de consulta (INV-4)';
        colFechaCons.appendChild(lblCons);

        const valCons = document.createElement('strong');
        valCons.textContent = fechaConsultaAfirmacion || fuente.fecha_consulta;
        colFechaCons.appendChild(valCons);

        caja.appendChild(colFuente);
        caja.appendChild(colFechaDato);
        caja.appendChild(colFechaCons);

        return caja;
    }

    /**
     * Renderiza una versión específica (vigente o histórica) de una afirmación (INV-5, INV-6).
     */
    function crearTarjetaVersion(itemVersion) {
        const div = document.createElement('div');
        let claseBase = 'afirmacion-hecho';
        if (itemVersion.es_sugerido_preverix) {
            claseBase = 'afirmacion-sugerido';
        } else if (itemVersion.estado_evidencia === 'Pendiente o en conflicto') {
            claseBase = 'afirmacion-conflicto';
        }

        div.className = 'afirmacion-item ' + claseBase +
            (itemVersion.es_historico ? ' tarjeta-version-historica' : '');

        const cabecera = document.createElement('div');
        cabecera.className = 'afirmacion-cabecera';

        const izq = document.createElement('div');
        izq.className = 'metadatos-ficha';

        const badgeVersion = document.createElement('span');
        if (itemVersion.es_historico) {
            badgeVersion.className = 'insignia-version-historica';
            badgeVersion.textContent = 'Versión histórica · v' + itemVersion.version + ' (es_historico = 1)';
        } else {
            badgeVersion.className = 'insignia-version-vigente';
            badgeVersion.textContent = 'Versión vigente · v' + itemVersion.version + ' (es_historico = 0)';
        }
        izq.appendChild(badgeVersion);

        if (itemVersion.es_simulado_demo) {
            izq.appendChild(crearEtiquetaSimulado());
        }

        const der = document.createElement('div');
        der.className = 'metadatos-ficha';
        der.appendChild(crearPastillaEstado(itemVersion.estado_evidencia));
        der.appendChild(crearPastillaVigencia(itemVersion.vigencia));

        cabecera.appendChild(izq);
        cabecera.appendChild(der);

        const pValor = document.createElement('p');
        pValor.className = 'afirmacion-valor';
        pValor.textContent = itemVersion.valor;

        div.appendChild(cabecera);
        div.appendChild(pValor);
        div.appendChild(
            crearFichaFuenteAsociada(
                itemVersion.fuente,
                itemVersion.fecha_dato,
                itemVersion.fecha_consulta
            )
        );

        if (!itemVersion.es_historico) {
            const accionesVer = document.createElement('div');
            accionesVer.className = 'acciones-pie-ficha';
            const linkCorregir = document.createElement('a');
            linkCorregir.href = 'afirmaciones.php?modo=corregir&afirmacion_id=' + encodeURIComponent(String(itemVersion.id));
            linkCorregir.className = 'enlace-detalle-p3';
            linkCorregir.textContent = 'Corregir creando nueva versión (P4 · INV-6) →';
            accionesVer.appendChild(linkCorregir);
            div.appendChild(accionesVer);
        }

        return div;
    }

    function renderizarDetalle(detalle) {
        el.cuerpoTablaAtributos.innerHTML = '';
        el.contenedorVinculos.innerHTML = '';
        el.contenedorAtributosEvidencia.innerHTML = '';

        // 1. Encabezado y separación obligatoria INV-2 cuando es un cargo
        if (detalle.tipo === 'cargo') {
            const inv2 = detalle.ficha_cargo_inv2;
            el.encabezadoTipo.textContent = 'Entidad: Cargo #' + detalle.id;
            el.tituloPrincipal.textContent = inv2.titulo_literal;

            el.bloqueInv2Cargo.style.display = 'grid';
            el.inv2TituloOriginal.textContent = inv2.titulo_literal;
            el.inv2Idioma.textContent = inv2.idioma_original === 'en'
                ? 'en — Inglés (idioma original de la fuente)'
                : 'es — Español (idioma original de la fuente)';

            el.inv2Traduccion.innerHTML = '';
            if (inv2.traduccion_es !== null && inv2.traduccion_es !== '') {
                el.inv2Traduccion.className = 'valor-inv2';
                el.inv2Traduccion.textContent = inv2.traduccion_es;
            } else {
                el.inv2Traduccion.className = 'valor-inv2-nulo';
                el.inv2Traduccion.textContent = 'NULL — Sin traducción (el título original ya está en español · INV-2)';
            }

            const a = detalle.atributos_entidad;
            agregarFilaAtributo('ID del cargo', String(a.id));

            const linkOrg = document.createElement('a');
            linkOrg.href = 'detalle.php?tipo=organizacion&id=' + encodeURIComponent(String(a.organizacion_id));
            linkOrg.className = 'enlace-fuente';
            linkOrg.textContent = a.organizacion_nombre + ' (ver afirmaciones de la organización)';
            agregarFilaAtributo('Organización cliente', linkOrg);

            agregarFilaAtributo('Sede asignada', a.sede_nombre + ' — ' + a.sede_ubicacion);
            agregarFilaAtributo('Familia funcional', a.familia_funcional);
            agregarFilaAtributo('Nivel jerárquico', a.nivel);
        } else if (detalle.tipo === 'persona') {
            el.bloqueInv2Cargo.style.display = 'none';
            const a = detalle.atributos_entidad;
            el.encabezadoTipo.textContent = 'Entidad: Persona #' + detalle.id;
            el.tituloPrincipal.textContent = a.nombre;

            agregarFilaAtributo('ID de persona', String(a.id));

            const contNom = document.createElement('div');
            contNom.className = 'metadatos-ficha';
            const spanNom = document.createElement('strong');
            spanNom.textContent = a.nombre;
            contNom.appendChild(spanNom);
            if (detalle.es_simulado_demo) {
                contNom.appendChild(crearEtiquetaSimulado());
            }
            agregarFilaAtributo('Nombre / Código identificador', contNom);

            agregarFilaAtributo(
                'Condición del registro',
                a.es_simulado ? 'Registro simulado de prueba (es_simulado = 1 · código DEMO-)' : 'Registro oficial (es_simulado = 0)'
            );
            agregarFilaAtributo('Protección de datos personales', a.proteccion_ley);
        } else {
            el.bloqueInv2Cargo.style.display = 'none';
            const a = detalle.atributos_entidad;
            el.encabezadoTipo.textContent = 'Entidad: Organización #' + detalle.id;
            el.tituloPrincipal.textContent = a.razon_social;

            agregarFilaAtributo('ID de organización', String(a.id));
            agregarFilaAtributo('Razón social', a.razon_social);
            agregarFilaAtributo('Nombre comercial', a.nombre_comercial);
            agregarFilaAtributo('Alias en español', a.alias_es || 'NULL');
            agregarFilaAtributo('Alias en inglés', a.alias_en || 'NULL');
            agregarFilaAtributo('Dominio oficial', a.dominio_oficial || 'NULL');
        }

        // 2. Vínculos separados (INV-3)
        if (!Array.isArray(detalle.vinculos) || detalle.vinculos.length === 0) {
            const divSinVinc = document.createElement('div');
            divSinVinc.className = 'mensaje-vacio-seccion';
            divSinVinc.textContent = detalle.tipo === 'cargo'
                ? 'Cargo sin titular asignado actualmente en la tabla vínculo (INV-3).'
                : 'Sin registros en la tabla vínculo para esta entidad.';
            el.contenedorVinculos.appendChild(divSinVinc);
        } else {
            const listaV = document.createElement('ul');
            listaV.className = 'lista-sedes';

            detalle.vinculos.forEach(function (v) {
                const li = document.createElement('li');
                const linea = document.createElement('div');
                linea.className = 'metadatos-ficha';

                if (detalle.tipo === 'cargo') {
                    const lbl = document.createElement('strong');
                    lbl.textContent = 'Persona vinculada:';
                    linea.appendChild(lbl);

                    const aPer = document.createElement('a');
                    aPer.href = 'detalle.php?tipo=persona&id=' + encodeURIComponent(String(v.persona_id));
                    aPer.className = 'enlace-fuente';
                    aPer.textContent = v.persona_nombre;
                    linea.appendChild(aPer);

                    if (v.es_simulado_demo) {
                        linea.appendChild(crearEtiquetaSimulado());
                    }
                } else {
                    const lbl = document.createElement('strong');
                    lbl.textContent = 'Vínculo #' + v.vinculo_id + ' (' + v.organizacion_nombre + '):';
                    linea.appendChild(lbl);

                    if (v.cargo_id !== null && v.cargo_titulo_literal) {
                        const aCar = document.createElement('a');
                        aCar.href = 'detalle.php?tipo=cargo&id=' + encodeURIComponent(String(v.cargo_id));
                        aCar.className = 'enlace-fuente';
                        aCar.textContent = v.cargo_titulo_literal +
                            (v.sede_nombre ? ' · ' + v.sede_nombre : '');
                        linea.appendChild(aCar);
                    } else {
                        const sinCargo = document.createElement('span');
                        sinCargo.className = 'insignia-sin-cargo';
                        sinCargo.textContent = 'Sin cargo asignado (cargo_id = NULL · INV-3)';
                        linea.appendChild(sinCargo);
                    }
                }

                const fechas = document.createElement('span');
                fechas.style.color = '#52606d';
                fechas.textContent = ' · Inicio: ' + (v.fecha_inicio || 'N/D') +
                    ' · Estado vínculo: ' + (v.es_vigente ? 'Vigente' : 'Cerrado');
                linea.appendChild(fechas);

                li.appendChild(linea);
                listaV.appendChild(li);
            });

            el.contenedorVinculos.appendChild(listaV);
        }

        // 3. Afirmaciones atributo por atributo e historial completo de versiones (INV-6)
        if (!Array.isArray(detalle.atributos_evidencia) || detalle.atributos_evidencia.length === 0) {
            const vacioAf = document.createElement('div');
            vacioAf.className = 'mensaje-vacio-seccion';
            vacioAf.textContent = 'Esta entidad aún no registra afirmaciones directas en la tabla afirmacion.';
            el.contenedorAtributosEvidencia.appendChild(vacioAf);
            return;
        }

        detalle.atributos_evidencia.forEach(function (grupo) {
            const bloque = document.createElement('div');
            bloque.className = 'bloque-atributo-evidencia';

            const cab = document.createElement('div');
            cab.className = 'cabecera-atributo-evidencia';

            const h3 = document.createElement('h3');
            h3.className = 'nombre-atributo-evidencia';
            h3.textContent = 'Atributo: ' + grupo.atributo;

            const badgeConteo = document.createElement('span');
            badgeConteo.className = 'insignia-modo';
            badgeConteo.textContent = grupo.total_versiones +
                (grupo.total_versiones === 1 ? ' versión registrada' : ' versiones en historial (INV-6)');

            cab.appendChild(h3);
            cab.appendChild(badgeConteo);
            bloque.appendChild(cab);

            // Zona 1: Versión vigente actual (es_historico = 0)
            if (grupo.versiones_vigentes.length > 0) {
                const zonaVig = document.createElement('div');
                zonaVig.className = 'zona-version-vigente';

                const subVig = document.createElement('h4');
                subVig.className = 'titulo-subzona-versiones';
                subVig.textContent = 'Versión vigente actual';
                zonaVig.appendChild(subVig);

                grupo.versiones_vigentes.forEach(function (v) {
                    zonaVig.appendChild(crearTarjetaVersion(v));
                });
                bloque.appendChild(zonaVig);
            }

            // Zona 2: Historial de versiones anteriores marcadas como históricas (es_historico = 1)
            if (grupo.versiones_historicas.length > 0) {
                const zonaHist = document.createElement('div');
                zonaHist.className = 'zona-versiones-historicas';

                const subHist = document.createElement('h4');
                subHist.className = 'titulo-subzona-versiones';
                subHist.textContent = 'Historial de versiones anteriores superadas (no sobrescritas · INV-6)';
                zonaHist.appendChild(subHist);

                grupo.versiones_historicas.forEach(function (v) {
                    zonaHist.appendChild(crearTarjetaVersion(v));
                });
                bloque.appendChild(zonaHist);
            }

            el.contenedorAtributosEvidencia.appendChild(bloque);
        });
    }

    function poblarSelectorNavegacion(nav, tipoActual, idActual) {
        el.selectorRapido.innerHTML = '';

        const grpCargos = document.createElement('optgroup');
        grpCargos.label = 'Cargos mapeados';
        (nav.cargos || []).forEach(function (c) {
            const opt = document.createElement('option');
            opt.value = 'cargo:' + c.id;
            opt.textContent = 'Cargo #' + c.id + ' · ' + c.titulo_literal + ' [' + c.idioma_original.toUpperCase() + ']';
            if (tipoActual === 'cargo' && Number(idActual) === Number(c.id)) {
                opt.selected = true;
            }
            grpCargos.appendChild(opt);
        });
        el.selectorRapido.appendChild(grpCargos);

        const grpPersonas = document.createElement('optgroup');
        grpPersonas.label = 'Personas registradas';
        (nav.personas || []).forEach(function (p) {
            const opt = document.createElement('option');
            opt.value = 'persona:' + p.id;
            opt.textContent = 'Persona #' + p.id + ' · ' + p.nombre + (p.cargo_id === null ? ' (sin cargo)' : '');
            if (tipoActual === 'persona' && Number(idActual) === Number(p.id)) {
                opt.selected = true;
            }
            grpPersonas.appendChild(opt);
        });
        el.selectorRapido.appendChild(grpPersonas);

        const grpOrg = document.createElement('optgroup');
        grpOrg.label = 'Organización cliente';
        const optOrg = document.createElement('option');
        optOrg.value = 'organizacion:1';
        optOrg.textContent = 'Organización #1 · Minera Las Bambas S.A.';
        if (tipoActual === 'organizacion' && Number(idActual) === 1) {
            optOrg.selected = true;
        }
        grpOrg.appendChild(optOrg);
        el.selectorRapido.appendChild(grpOrg);
    }

    async function cargarDetalleDesdeUrl() {
        el.alertaDetalle.className = 'alerta oculta';
        el.alertaDetalle.textContent = '';

        const params = new URLSearchParams(window.location.search);
        const qs = new URLSearchParams();
        if (params.get('tipo')) {
            qs.set('tipo', params.get('tipo'));
        }
        if (params.get('id')) {
            qs.set('id', params.get('id'));
        }

        const url = URL_API_DETALLE + (qs.toString() ? ('?' + qs.toString()) : '');

        try {
            const resp = await fetch(url, {
                method: 'GET',
                headers: { 'Accept': 'application/json' }
            });
            const json = await resp.json();

            if (!resp.ok || !json.ok) {
                el.alertaDetalle.className = 'alerta alerta-error';
                el.alertaDetalle.textContent = json.detalle || 'No fue posible cargar el detalle solicitado.';
                return;
            }

            poblarSelectorNavegacion(json.navegacion || {}, json.detalle.tipo, json.detalle.id);
            renderizarDetalle(json.detalle);
        } catch (err) {
            el.alertaDetalle.className = 'alerta alerta-error';
            el.alertaDetalle.textContent = 'Error de conexión al consultar el detalle en el servidor.';
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        el.selectorRapido.addEventListener('change', function () {
            const partes = el.selectorRapido.value.split(':');
            if (partes.length === 2) {
                window.location.href = 'detalle.php?tipo=' + encodeURIComponent(partes[0]) +
                    '&id=' + encodeURIComponent(partes[1]);
            }
        });

        cargarDetalleDesdeUrl();
    });
})();
