/**
 * PREVERIX PMV — Lógica cliente en JavaScript puro (sin frameworks)
 * Pantalla P2: Directorio de cargos, personas y evidencias
 */

(function () {
    'use strict';

    const URL_API_DIRECTORIO = 'api/directorio.php';

    const el = {
        filtroFamilia: document.getElementById('filtro-familia'),
        filtroNivel: document.getElementById('filtro-nivel'),
        filtroEstado: document.getElementById('filtro-estado'),
        filtroVigencia: document.getElementById('filtro-vigencia'),
        chkOcultarSimulados: document.getElementById('filtro-ocultar-simulados'),
        btnLimpiarFiltros: document.getElementById('btn-limpiar-filtros'),
        alertaDirectorio: document.getElementById('alerta-directorio'),
        subtituloCliente: document.getElementById('subtitulo-cliente-directorio'),
        rCargos: document.getElementById('res-cargos'),
        rCargosSinTitular: document.getElementById('res-cargos-sin-titular'),
        rPersonas: document.getElementById('res-personas'),
        rPersonasSinCargo: document.getElementById('res-personas-sin-cargo'),
        rSugeridos: document.getElementById('res-sugeridos'),
        rSimulados: document.getElementById('res-simulados'),
        contenedorCargos: document.getElementById('contenedor-cargos'),
        contenedorPersonas: document.getElementById('contenedor-personas'),
        contenedorInstitucional: document.getElementById('contenedor-institucional')
    };

    function crearEtiquetaSimulado() {
        const span = document.createElement('span');
        span.className = 'etiqueta-simulado';
        span.textContent = 'Simulado';
        span.title = 'Registro de prueba identificado con código DEMO- (INV-8)';
        return span;
    }

    function obtenerClasePastillaEstado(estado) {
        if (!estado) {
            return 'evidencia-sin-datos';
        }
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
        span.className = 'pastilla-evidencia ' + obtenerClasePastillaEstado(estado);

        if (!estado) {
            span.textContent = 'Sin evidencia directa registrada';
            return span;
        }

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
        if (!vigencia) {
            span.className = 'pastilla-vigencia vigencia-historica';
            span.textContent = 'Vigencia por registrar';
            return span;
        }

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

    /**
     * Renderiza una afirmación individual diferenciando claramente:
     * - «Sugerido por PREVERIX» (.afirmacion-sugerido: borde discontinuo y trama)
     * - Hechos verificados (.afirmacion-hecho: borde sólido institucional)
     * - «Pendiente o en conflicto» (.afirmacion-conflicto)
     * e incluyendo estado de evidencia, vigencia y etiqueta «Simulado» si es DEMO-.
     */
    function crearElementoAfirmacion(af) {
        const div = document.createElement('div');
        let claseTipo = 'afirmacion-hecho';
        if (af.es_sugerido_preverix || af.estado_evidencia === 'Sugerido por PREVERIX') {
            claseTipo = 'afirmacion-sugerido';
        } else if (af.estado_evidencia === 'Pendiente o en conflicto') {
            claseTipo = 'afirmacion-conflicto';
        }

        div.className = 'afirmacion-item ' + claseTipo + (af.es_historico ? ' afirmacion-historica' : '');

        const cabecera = document.createElement('div');
        cabecera.className = 'afirmacion-cabecera';

        const izq = document.createElement('div');
        izq.className = 'metadatos-ficha';

        const attr = document.createElement('span');
        attr.className = 'afirmacion-atributo';
        attr.textContent = (af.sujeto_etiqueta ? af.sujeto_etiqueta + ' · ' : '') + af.atributo + ' (v' + af.version + ')';
        izq.appendChild(attr);

        if (af.es_simulado_demo) {
            izq.appendChild(crearEtiquetaSimulado());
        }

        const der = document.createElement('div');
        der.className = 'metadatos-ficha';
        der.appendChild(crearPastillaEstado(af.estado_evidencia));
        der.appendChild(crearPastillaVigencia(af.vigencia));

        cabecera.appendChild(izq);
        cabecera.appendChild(der);

        const parrafoValor = document.createElement('p');
        parrafoValor.className = 'afirmacion-valor';
        parrafoValor.textContent = af.valor;

        const pie = document.createElement('div');
        pie.className = 'afirmacion-pie';

        const fuenteSpan = document.createElement('span');
        fuenteSpan.textContent = 'Fuente: ';
        if (af.fuente_url && (af.fuente_url.startsWith('http://') || af.fuente_url.startsWith('https://'))) {
            const a = document.createElement('a');
            a.href = af.fuente_url;
            a.target = '_blank';
            a.rel = 'noopener noreferrer';
            a.className = 'enlace-fuente';
            a.textContent = af.fuente_url;
            fuenteSpan.appendChild(a);
        } else {
            const cod = document.createElement('code');
            cod.textContent = af.fuente_url || '';
            fuenteSpan.appendChild(cod);
        }

        const fechasSpan = document.createElement('span');
        const textoFechaDato = af.fecha_dato ? af.fecha_dato : 'sin fecha del dato (INV-4)';
        fechasSpan.textContent = 'Fecha dato: ' + textoFechaDato + ' · Consulta: ' + af.fecha_consulta;

        pie.appendChild(fuenteSpan);
        pie.appendChild(fechasSpan);

        div.appendChild(cabecera);
        div.appendChild(parrafoValor);
        div.appendChild(pie);

        return div;
    }

    function renderizarCargos(cargos) {
        el.contenedorCargos.innerHTML = '';

        if (!Array.isArray(cargos) || cargos.length === 0) {
            const vacio = document.createElement('div');
            vacio.className = 'mensaje-vacio-seccion';
            vacio.textContent = 'Ningún cargo coincide con la combinación actual de filtros.';
            el.contenedorCargos.appendChild(vacio);
            return;
        }

        // Agrupar cargos por sede conservando el orden del servidor
        const gruposSede = new Map();
        cargos.forEach(function (c) {
            const clave = c.sede_id + '|' + c.sede_nombre + ' — ' + c.sede_ciudad + ', ' + c.sede_pais + ' (' + c.sede_tipo + ')';
            if (!gruposSede.has(clave)) {
                gruposSede.set(clave, []);
            }
            gruposSede.get(clave).push(c);
        });

        gruposSede.forEach(function (listaCargos, etiquetaSede) {
            const tituloSedeTexto = etiquetaSede.split('|').slice(1).join('|');
            const seccionSede = document.createElement('div');
            seccionSede.className = 'bloque-sede-directorio';

            const h3 = document.createElement('h3');
            h3.className = 'titulo-sede-directorio';
            h3.textContent = tituloSedeTexto;
            seccionSede.appendChild(h3);

            const rejilla = document.createElement('div');
            rejilla.className = 'rejilla-tarjetas-directorio';

            listaCargos.forEach(function (cargo) {
                const ficha = document.createElement('article');
                ficha.className = 'ficha-directorio' +
                    (cargo.vigencia_resumen === 'vigencia pendiente' ? ' fila-vigencia-pendiente' : '');

                const cabecera = document.createElement('div');
                cabecera.className = 'cabecera-ficha-directorio';

                const bloqueTitulo = document.createElement('div');
                const h4 = document.createElement('h4');
                h4.className = 'titulo-literal-cargo';
                h4.textContent = cargo.titulo_literal + ' ';

                const tagIdioma = document.createElement('span');
                tagIdioma.className = 'etiqueta-idioma';
                tagIdioma.textContent = cargo.idioma_original;
                h4.appendChild(tagIdioma);

                if (cargo.titulo_literal.startsWith('DEMO-')) {
                    h4.appendChild(document.createTextNode(' '));
                    h4.appendChild(crearEtiquetaSimulado());
                }

                bloqueTitulo.appendChild(h4);

                // INV-2: Mostrar traducción separada sin reemplazar el título original
                if (cargo.traduccion_es) {
                    const pTrad = document.createElement('p');
                    pTrad.className = 'traduccion-cargo';
                    pTrad.textContent = 'Traducción ES: ' + cargo.traduccion_es;
                    bloqueTitulo.appendChild(pTrad);
                }

                const tagsClasificacion = document.createElement('div');
                tagsClasificacion.className = 'metadatos-ficha';
                const spanFam = document.createElement('span');
                spanFam.className = 'etiqueta-familia';
                spanFam.textContent = cargo.familia_funcional;
                const spanNiv = document.createElement('span');
                spanNiv.className = 'etiqueta-nivel';
                spanNiv.textContent = cargo.nivel;
                tagsClasificacion.appendChild(spanFam);
                tagsClasificacion.appendChild(spanNiv);

                cabecera.appendChild(bloqueTitulo);
                cabecera.appendChild(tagsClasificacion);
                ficha.appendChild(cabecera);

                // Resumen de estado de evidencia y vigencia del cargo
                const filaEstadoCargo = document.createElement('div');
                filaEstadoCargo.className = 'metadatos-ficha';
                filaEstadoCargo.appendChild(crearPastillaEstado(cargo.estado_evidencia_resumen));
                filaEstadoCargo.appendChild(crearPastillaVigencia(cargo.vigencia_resumen));
                ficha.appendChild(filaEstadoCargo);

                // Bloque de titular vinculado o indicador explícito de cargo sin titular (INV-3)
                const bloqueTitular = document.createElement('div');
                bloqueTitular.className = 'bloque-titular';
                const lblTitular = document.createElement('strong');
                lblTitular.textContent = 'Titular:';
                bloqueTitular.appendChild(lblTitular);

                if (Array.isArray(cargo.titulares) && cargo.titulares.length > 0) {
                    cargo.titulares.forEach(function (t) {
                        const spanNom = document.createElement('span');
                        spanNom.textContent = t.nombre;
                        bloqueTitular.appendChild(spanNom);
                        if (t.es_simulado_demo) {
                            bloqueTitular.appendChild(crearEtiquetaSimulado());
                        }
                    });
                } else {
                    const sinTitular = document.createElement('span');
                    sinTitular.className = 'insignia-vacante';
                    sinTitular.textContent = 'Sin titular asignado (cargo vacante / por identificar)';
                    bloqueTitular.appendChild(sinTitular);
                }
                ficha.appendChild(bloqueTitular);

                // Afirmaciones directas registradas sobre el cargo
                if (Array.isArray(cargo.afirmaciones) && cargo.afirmaciones.length > 0) {
                    const listaAf = document.createElement('div');
                    listaAf.className = 'lista-afirmaciones';
                    cargo.afirmaciones.forEach(function (af) {
                        listaAf.appendChild(crearElementoAfirmacion(af));
                    });
                    ficha.appendChild(listaAf);
                }

                const pieFicha = document.createElement('div');
                pieFicha.className = 'acciones-pie-ficha';
                const linkDetalle = document.createElement('a');
                linkDetalle.href = 'detalle.php?tipo=cargo&id=' + encodeURIComponent(String(cargo.id));
                linkDetalle.className = 'enlace-detalle-p3';
                linkDetalle.textContent = 'Ver detalle con evidencia (P3) →';
                pieFicha.appendChild(linkDetalle);
                ficha.appendChild(pieFicha);

                rejilla.appendChild(ficha);
            });

            seccionSede.appendChild(rejilla);
            el.contenedorCargos.appendChild(seccionSede);
        });
    }

    function renderizarPersonas(personas) {
        el.contenedorPersonas.innerHTML = '';

        if (!Array.isArray(personas) || personas.length === 0) {
            const vacio = document.createElement('div');
            vacio.className = 'mensaje-vacio-seccion';
            vacio.textContent = 'Ninguna persona coincide con la combinación actual de filtros.';
            el.contenedorPersonas.appendChild(vacio);
            return;
        }

        const rejilla = document.createElement('div');
        rejilla.className = 'rejilla-tarjetas-directorio';

        personas.forEach(function (persona) {
            const ficha = document.createElement('article');
            ficha.className = 'ficha-directorio' +
                (persona.vigencia_resumen === 'vigencia pendiente' ? ' fila-vigencia-pendiente' : '');

            const cabecera = document.createElement('div');
            cabecera.className = 'cabecera-ficha-directorio';

            const izq = document.createElement('div');
            izq.className = 'metadatos-ficha';
            const h4 = document.createElement('h4');
            h4.className = 'titulo-literal-cargo';
            h4.textContent = persona.nombre;
            izq.appendChild(h4);

            if (persona.es_simulado_demo) {
                izq.appendChild(crearEtiquetaSimulado());
            }

            const der = document.createElement('div');
            der.className = 'metadatos-ficha';
            if (persona.familia_funcional) {
                const fam = document.createElement('span');
                fam.className = 'etiqueta-familia';
                fam.textContent = persona.familia_funcional;
                der.appendChild(fam);
            }
            if (persona.nivel) {
                const niv = document.createElement('span');
                niv.className = 'etiqueta-nivel';
                niv.textContent = persona.nivel;
                der.appendChild(niv);
            }

            cabecera.appendChild(izq);
            cabecera.appendChild(der);
            ficha.appendChild(cabecera);

            // Estado de evidencia y vigencia resumen de la persona
            const filaEstado = document.createElement('div');
            filaEstado.className = 'metadatos-ficha';
            filaEstado.appendChild(crearPastillaEstado(persona.estado_evidencia_resumen));
            filaEstado.appendChild(crearPastillaVigencia(persona.vigencia_resumen));
            ficha.appendChild(filaEstado);

            // Vínculo a cargo o indicador explícito de persona sin cargo (cargo_id NULL, INV-3)
            const bloqueCargo = document.createElement('div');
            bloqueCargo.className = 'bloque-titular';
            const lblCargo = document.createElement('strong');
            lblCargo.textContent = 'Cargo vinculado:';
            bloqueCargo.appendChild(lblCargo);

            if (persona.cargo_id !== null && persona.cargo_titulo_literal) {
                const spanCargo = document.createElement('span');
                spanCargo.textContent = persona.cargo_titulo_literal +
                    (persona.sede_nombre ? ' · ' + persona.sede_nombre : '');
                bloqueCargo.appendChild(spanCargo);
            } else {
                const sinCargo = document.createElement('span');
                sinCargo.className = 'insignia-sin-cargo';
                sinCargo.textContent = 'Sin cargo asignado (vínculo con cargo_id en NULL)';
                bloqueCargo.appendChild(sinCargo);
            }
            ficha.appendChild(bloqueCargo);

            if (Array.isArray(persona.afirmaciones) && persona.afirmaciones.length > 0) {
                const listaAf = document.createElement('div');
                listaAf.className = 'lista-afirmaciones';
                persona.afirmaciones.forEach(function (af) {
                    listaAf.appendChild(crearElementoAfirmacion(af));
                });
                ficha.appendChild(listaAf);
            }

            const pieFicha = document.createElement('div');
            pieFicha.className = 'acciones-pie-ficha';
            const linkDetalle = document.createElement('a');
            linkDetalle.href = 'detalle.php?tipo=persona&id=' + encodeURIComponent(String(persona.id));
            linkDetalle.className = 'enlace-detalle-p3';
            linkDetalle.textContent = 'Ver detalle con evidencia (P3) →';
            pieFicha.appendChild(linkDetalle);
            ficha.appendChild(pieFicha);

            rejilla.appendChild(ficha);
        });

        el.contenedorPersonas.appendChild(rejilla);
    }

    function renderizarEvidenciasInstitucionales(evidencias) {
        el.contenedorInstitucional.innerHTML = '';

        if (!Array.isArray(evidencias) || evidencias.length === 0) {
            const vacio = document.createElement('div');
            vacio.className = 'mensaje-vacio-seccion';
            vacio.textContent = 'Sin afirmaciones institucionales o de canal para los filtros seleccionados.';
            el.contenedorInstitucional.appendChild(vacio);
            return;
        }

        const lista = document.createElement('div');
        lista.className = 'lista-afirmaciones';
        evidencias.forEach(function (af) {
            lista.appendChild(crearElementoAfirmacion(af));
        });
        el.contenedorInstitucional.appendChild(lista);
    }

    async function cargarDirectorio() {
        el.alertaDirectorio.className = 'alerta oculta';
        el.alertaDirectorio.textContent = '';

        const params = new URLSearchParams();
        if (el.filtroFamilia.value) {
            params.set('familia', el.filtroFamilia.value);
        }
        if (el.filtroNivel.value) {
            params.set('nivel', el.filtroNivel.value);
        }
        if (el.filtroEstado.value) {
            params.set('estado_evidencia', el.filtroEstado.value);
        }
        if (el.filtroVigencia.value) {
            params.set('vigencia', el.filtroVigencia.value);
        }
        if (el.chkOcultarSimulados.checked) {
            params.set('ocultar_simulados', '1');
        }

        const qs = params.toString();
        const url = URL_API_DIRECTORIO + (qs ? ('?' + qs) : '');

        try {
            const resp = await fetch(url, {
                method: 'GET',
                headers: { 'Accept': 'application/json' }
            });
            const json = await resp.json();

            if (!resp.ok || !json.ok) {
                el.alertaDirectorio.className = 'alerta alerta-error';
                el.alertaDirectorio.textContent = json.detalle || 'No fue posible consultar el directorio.';
                return;
            }

            if (json.expediente) {
                el.subtituloCliente.textContent = 'Expediente #' + json.expediente.id + ' · ' + json.expediente.cliente;
            }

            const r = json.resumen || {};
            el.rCargos.textContent = String(r.cargos_mostrados ?? 0);
            el.rCargosSinTitular.textContent = String(r.cargos_sin_titular ?? 0);
            el.rPersonas.textContent = String(r.personas_mostradas ?? 0);
            el.rPersonasSinCargo.textContent = String(r.personas_sin_cargo ?? 0);
            el.rSugeridos.textContent = String(r.afirmaciones_sugeridas ?? 0);
            el.rSimulados.textContent = String(r.registros_simulados ?? 0);

            renderizarCargos(json.cargos || []);
            renderizarPersonas(json.personas || []);
            renderizarEvidenciasInstitucionales(json.evidencias_institucionales || []);
        } catch (err) {
            el.alertaDirectorio.className = 'alerta alerta-error';
            el.alertaDirectorio.textContent = 'Error de conexión al consultar el endpoint PDO del directorio.';
        }
    }

    function limpiarFiltros() {
        el.filtroFamilia.value = '';
        el.filtroNivel.value = '';
        el.filtroEstado.value = '';
        el.filtroVigencia.value = '';
        el.chkOcultarSimulados.checked = false;
        cargarDirectorio();
    }

    document.addEventListener('DOMContentLoaded', function () {
        el.filtroFamilia.addEventListener('change', cargarDirectorio);
        el.filtroNivel.addEventListener('change', cargarDirectorio);
        el.filtroEstado.addEventListener('change', cargarDirectorio);
        el.filtroVigencia.addEventListener('change', cargarDirectorio);
        el.chkOcultarSimulados.addEventListener('change', cargarDirectorio);
        el.btnLimpiarFiltros.addEventListener('click', limpiarFiltros);

        cargarDirectorio();
    });
})();
