/**
 * PREVERIX PMV — Lógica cliente en JavaScript puro (sin frameworks)
 * Pantalla P1: Ficha de expediente (creación, edición y validación cliente/servidor)
 */

(function () {
    'use strict';

    const URL_API = 'api/expediente.php';

    const DOMINIOS_PROHIBIDOS = [
        'linkedin.com',
        'gmail.com',
        'hotmail.com',
        'outlook.com',
        'yahoo.com',
        'facebook.com',
        'instagram.com',
        'twitter.com',
        'x.com',
        'tiktok.com'
    ];

    const estadoVista = {
        modo: 'edicion', // 'edicion' | 'creacion'
        expedienteActualId: null,
        expedienteCargado: null,
        listaExpedientes: []
    };

    const el = {
        selectorExpediente: document.getElementById('selector-expediente'),
        btnNuevoExpediente: document.getElementById('btn-nuevo-expediente'),
        btnCancelarNuevo: document.getElementById('btn-cancelar-nuevo'),
        btnGuardar: document.getElementById('btn-guardar-expediente'),
        alertaGlobal: document.getElementById('alerta-global'),
        insigniaModo: document.getElementById('insignia-modo'),
        tituloFormulario: document.getElementById('titulo-formulario'),
        formulario: document.getElementById('form-expediente'),
        campoId: document.getElementById('expediente_id'),
        cliente: document.getElementById('cliente'),
        esSimulado: document.getElementById('es_simulado'),
        nombreComercial: document.getElementById('nombre_comercial'),
        pais: document.getElementById('pais'),
        ciudadSede: document.getElementById('ciudad_sede'),
        nombreSede: document.getElementById('nombre_sede'),
        dominioOficial: document.getElementById('dominio_oficial'),
        aliasEs: document.getElementById('alias_es'),
        aliasEn: document.getElementById('alias_en'),
        oferta: document.getElementById('oferta'),
        objetivo: document.getElementById('objetivo'),
        ruta: document.getElementById('ruta'),
        sector: document.getElementById('sector'),
        profundidad: document.getElementById('profundidad'),
        idiomas: document.getElementById('idiomas'),
        estadoHito: document.getElementById('estado_hito'),
        pastillaR00: document.getElementById('pastilla-r00'),
        pastillaR01: document.getElementById('pastilla-r01'),
        listaSedes: document.getElementById('lista-sedes'),
        mFuentesOficiales: document.getElementById('m-fuentes-oficiales'),
        mCargos: document.getElementById('m-cargos'),
        mEvidenciasVigentes: document.getElementById('m-evidencias-vigentes'),
        mHistoricas: document.getElementById('m-historicas'),
        mCeldasCriticas: document.getElementById('m-celdas-criticas'),
        mAcciones: document.getElementById('m-acciones'),
        mDemoAislados: document.getElementById('m-demo-aislados')
    };

    const CAMPOS_CON_ERROR = [
        'cliente',
        'pais',
        'oferta',
        'objetivo',
        'dominio_oficial',
        'ruta',
        'sector',
        'profundidad',
        'idiomas',
        'estado_hito'
    ];

    function mostrarAlerta(tipo, mensaje) {
        el.alertaGlobal.className = 'alerta alerta-' + tipo;
        el.alertaGlobal.textContent = mensaje;
        el.alertaGlobal.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function ocultarAlerta() {
        el.alertaGlobal.className = 'alerta oculta';
        el.alertaGlobal.textContent = '';
    }

    function limpiarErroresCampos() {
        CAMPOS_CON_ERROR.forEach(function (nombre) {
            const input = document.getElementById(nombre);
            const contenedorError = document.getElementById('error-' + nombre);
            if (input) {
                input.classList.remove('campo-invalido');
            }
            if (contenedorError) {
                contenedorError.textContent = '';
            }
        });
    }

    function pintarErroresCampos(errores) {
        limpiarErroresCampos();
        let primerCampo = null;

        Object.keys(errores).forEach(function (nombre) {
            const input = document.getElementById(nombre);
            const contenedorError = document.getElementById('error-' + nombre);
            if (input) {
                input.classList.add('campo-invalido');
                if (!primerCampo) {
                    primerCampo = input;
                }
            }
            if (contenedorError) {
                contenedorError.textContent = errores[nombre];
            }
        });

        if (primerCampo) {
            primerCampo.focus();
        }
    }

    function recolectarDatosFormulario() {
        return {
            id: el.campoId.value ? parseInt(el.campoId.value, 10) : null,
            cliente: el.cliente.value.trim(),
            es_simulado: el.esSimulado.checked,
            nombre_comercial: el.nombreComercial.value.trim(),
            pais: el.pais.value.trim(),
            ciudad_sede: el.ciudadSede.value.trim(),
            nombre_sede: el.nombreSede.value.trim(),
            dominio_oficial: el.dominioOficial.value.trim(),
            alias_es: el.aliasEs.value.trim(),
            alias_en: el.aliasEn.value.trim(),
            oferta: el.oferta.value.trim(),
            objetivo: el.objetivo.value.trim(),
            ruta: el.ruta.value,
            sector: el.sector.value,
            profundidad: el.profundidad.value,
            idiomas: el.idiomas.value,
            estado_hito: el.estadoHito.value
        };
    }

    /**
     * Validación en cliente (espejo exacto de las reglas obligatorias del servidor):
     * - Obligatorios: cliente, país, oferta, objetivo.
     * - INV-8 / Ley 29733: sin correos personales, sin redes sociales y prefijo DEMO- en simulados.
     */
    function validarFormularioCliente(datos) {
        const errores = {};

        if (!datos.cliente) {
            errores.cliente = 'El nombre o razón social del cliente es obligatorio.';
        } else if (datos.cliente.length > 255) {
            errores.cliente = 'El cliente no puede superar los 255 caracteres.';
        }

        if (!datos.pais) {
            errores.pais = 'El país de operación del cliente es obligatorio.';
        } else if (datos.pais.length > 100) {
            errores.pais = 'El país no puede superar los 100 caracteres.';
        }

        if (!datos.oferta) {
            errores.oferta = 'La descripción de la oferta comercial es obligatoria.';
        }

        if (!datos.objetivo) {
            errores.objetivo = 'El objetivo comercial del expediente es obligatorio.';
        }

        if (datos.es_simulado && !datos.cliente.startsWith('DEMO-')) {
            errores.cliente = 'INV-8: Todo registro simulado debe iniciar con el código «DEMO-» en mayúsculas.';
        }

        if (!datos.es_simulado && datos.cliente.toUpperCase().startsWith('DEMO-') && !datos.cliente.startsWith('DEMO-')) {
            errores.cliente = 'INV-8: El prefijo para registros simulados debe escribirse «DEMO-» en mayúsculas.';
        }

        if (datos.cliente.includes('@') || datos.dominio_oficial.includes('@')) {
            errores.dominio_oficial = 'INV-8 / Ley 29733: No se permite registrar direcciones de correo electrónico.';
        } else if (datos.dominio_oficial) {
            const limpio = datos.dominio_oficial
                .toLowerCase()
                .replace(/^https?:\/\//i, '')
                .split('/')[0]
                .replace(/^www\./i, '')
                .replace(/\.$/, '');

            if (!/^[a-z0-9-]+(\.[a-z0-9-]+)+$/i.test(limpio)) {
                errores.dominio_oficial = 'Ingrese un dominio corporativo válido (por ejemplo: lasbambas.com).';
            } else {
                const esProhibido = DOMINIOS_PROHIBIDOS.some(function (dom) {
                    return limpio === dom || limpio.endsWith('.' + dom);
                });
                if (esProhibido) {
                    errores.dominio_oficial = 'INV-8 / Ley 29733: No se admiten dominios de redes sociales ni correo personal.';
                }
            }
        }

        const patronCorreoPersonal = /[a-z0-9._%+-]+@(gmail|hotmail|outlook|yahoo)\.[a-z]{2,}/i;
        if (datos.oferta && patronCorreoPersonal.test(datos.oferta)) {
            errores.oferta = 'INV-8 / Ley 29733: Prohibido incluir correos electrónicos personales.';
        }
        if (datos.objetivo && patronCorreoPersonal.test(datos.objetivo)) {
            errores.objetivo = 'INV-8 / Ley 29733: Prohibido incluir correos electrónicos personales.';
        }

        return errores;
    }

    function actualizarIndicadoresHitos(estadoHito) {
        const r00Cumplido = estadoHito === 'cumplido' ||
            estadoHito === 'R00_cumplido' ||
            estadoHito === 'R01_pendiente' ||
            estadoHito === 'R01_cumplido';
        const r01Cumplido = estadoHito === 'cumplido' || estadoHito === 'R01_cumplido';

        el.pastillaR00.textContent = r00Cumplido ? 'Cumplido' : 'Pendiente';
        el.pastillaR00.className = 'pastilla-estado ' + (r00Cumplido ? 'pastilla-cumplido' : 'pastilla-pendiente');

        el.pastillaR01.textContent = r01Cumplido ? 'Cumplido' : 'Pendiente';
        el.pastillaR01.className = 'pastilla-estado ' + (r01Cumplido ? 'pastilla-cumplido' : 'pastilla-pendiente');
    }

    function renderizarSelectorExpedientes(lista, seleccionadoId) {
        el.selectorExpediente.innerHTML = '';

        if (!Array.isArray(lista) || lista.length === 0) {
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = 'Sin expedientes registrados';
            el.selectorExpediente.appendChild(opt);
            el.selectorExpediente.disabled = true;
            return;
        }

        el.selectorExpediente.disabled = false;
        lista.forEach(function (item) {
            const opt = document.createElement('option');
            opt.value = String(item.id);
            opt.textContent = 'Expediente #' + item.id + ' — ' + item.cliente + (item.pais ? ' (' + item.pais + ')' : '');
            if (Number(item.id) === Number(seleccionadoId)) {
                opt.selected = true;
            }
            el.selectorExpediente.appendChild(opt);
        });
    }

    function renderizarPanelLateral(exp) {
        if (!exp) {
            actualizarIndicadoresHitos('R00_pendiente');
            el.mFuentesOficiales.textContent = '0';
            el.mCargos.textContent = '0';
            el.mEvidenciasVigentes.textContent = '0';
            el.mHistoricas.textContent = '0';
            el.mCeldasCriticas.textContent = '0 / 9';
            el.mAcciones.textContent = '0';
            el.mDemoAislados.textContent = '0 personas · 0 fuentes';
            el.listaSedes.innerHTML = '<li>Se creará la sede corporativa principal al guardar el expediente.</li>';
            return;
        }

        actualizarIndicadoresHitos(exp.estado_hito || 'pendiente');

        const m = exp.metricas || {};
        el.mFuentesOficiales.textContent = String(m.fuentes_oficiales ?? 0);
        el.mCargos.textContent = String(m.total_cargos ?? 0) + ' (' + String(m.cargos_bilingues ?? 0) + ' EN)';
        el.mEvidenciasVigentes.textContent = String(m.evidencias_oficiales_vigentes ?? 0);
        el.mHistoricas.textContent = String(m.afirmaciones_historicas ?? 0);
        el.mCeldasCriticas.textContent = String(m.celdas_cubiertas ?? 0) + ' / ' + String(m.celdas_totales ?? 9);
        el.mAcciones.textContent = String(m.acciones_totales ?? 0);
        el.mDemoAislados.textContent = String(m.personas_demo ?? 0) + ' personas · ' + String(m.fuentes_demo ?? 0) + ' fuentes';

        el.listaSedes.innerHTML = '';
        if (Array.isArray(exp.sedes) && exp.sedes.length > 0) {
            exp.sedes.forEach(function (sede) {
                const li = document.createElement('li');
                const nombre = document.createElement('strong');
                nombre.textContent = sede.nombre + ' (' + sede.tipo + ')';
                const ubicacion = document.createElement('div');
                ubicacion.textContent = sede.ciudad + ' — ' + sede.pais;
                li.appendChild(nombre);
                li.appendChild(ubicacion);
                el.listaSedes.appendChild(li);
            });
        } else {
            const li = document.createElement('li');
            li.textContent = 'Sin sedes registradas.';
            el.listaSedes.appendChild(li);
        }
    }

    function poblarFormularioEdicion(exp) {
        estadoVista.modo = 'edicion';
        estadoVista.expedienteActualId = Number(exp.id);
        estadoVista.expedienteCargado = exp;

        el.insigniaModo.textContent = 'Modo edición · ID #' + exp.id;
        el.insigniaModo.className = 'insignia-modo';
        el.tituloFormulario.textContent = 'Editar ficha del expediente';
        el.btnGuardar.textContent = 'Guardar cambios del expediente';
        el.btnCancelarNuevo.style.display = 'none';
        el.btnNuevoExpediente.style.display = 'inline-flex';

        el.campoId.value = String(exp.id);
        el.cliente.value = exp.cliente || '';
        el.esSimulado.checked = Boolean(exp.cliente && exp.cliente.startsWith('DEMO-'));
        el.nombreComercial.value = exp.nombre_comercial || '';
        el.pais.value = exp.pais || '';
        el.ciudadSede.value = exp.ciudad_sede || '';
        el.nombreSede.value = exp.nombre_sede || '';
        el.dominioOficial.value = exp.dominio_oficial || '';
        el.aliasEs.value = exp.alias_es || '';
        el.aliasEn.value = exp.alias_en || '';
        el.oferta.value = exp.oferta || '';
        el.objetivo.value = exp.objetivo || '';
        el.ruta.value = exp.ruta || 'R00_R01';
        el.sector.value = exp.sector || 'Mineria';
        el.profundidad.value = exp.profundidad || 'Estandar';
        el.idiomas.value = exp.idiomas || 'es,en';
        el.estadoHito.value = exp.estado_hito || 'R00_pendiente';

        limpiarErroresCampos();
        renderizarPanelLateral(exp);
    }

    function activarModoCreacion() {
        estadoVista.modo = 'creacion';
        estadoVista.expedienteActualId = null;

        el.insigniaModo.textContent = 'Modo creación · Nuevo registro';
        el.insigniaModo.className = 'insignia-modo modo-creacion';
        el.tituloFormulario.textContent = 'Crear nuevo expediente comercial';
        el.btnGuardar.textContent = 'Crear expediente en base de datos';
        el.btnNuevoExpediente.style.display = 'none';
        el.btnCancelarNuevo.style.display = estadoVista.expedienteCargado ? 'inline-flex' : 'none';

        el.formulario.reset();
        el.campoId.value = '';
        el.ruta.value = 'R00_R01';
        el.sector.value = 'Mineria';
        el.profundidad.value = 'Estandar';
        el.idiomas.value = 'es,en';
        el.estadoHito.value = 'R00_pendiente';

        limpiarErroresCampos();
        ocultarAlerta();
        renderizarPanelLateral(null);
        el.cliente.focus();
    }

    async function cargarExpediente(id) {
        try {
            const query = id ? ('?id=' + encodeURIComponent(String(id))) : '';
            const resp = await fetch(URL_API + query, {
                method: 'GET',
                headers: { 'Accept': 'application/json' }
            });
            const json = await resp.json();

            if (!resp.ok || !json.ok) {
                mostrarAlerta('error', json.detalle || 'No fue posible cargar el expediente.');
                return;
            }

            estadoVista.listaExpedientes = json.expedientes || [];
            if (json.expediente) {
                renderizarSelectorExpedientes(estadoVista.listaExpedientes, json.expediente.id);
                poblarFormularioEdicion(json.expediente);
            } else {
                renderizarSelectorExpedientes([], null);
                activarModoCreacion();
            }
        } catch (err) {
            mostrarAlerta('error', 'Error de red al consultar el servidor PHP/MySQL.');
        }
    }

    async function guardarExpediente(evento) {
        evento.preventDefault();
        ocultarAlerta();

        const datos = recolectarDatosFormulario();
        const erroresCliente = validarFormularioCliente(datos);

        if (Object.keys(erroresCliente).length > 0) {
            pintarErroresCampos(erroresCliente);
            mostrarAlerta('error', 'Complete los campos obligatorios y corrija las observaciones señaladas antes de guardar.');
            return;
        }

        limpiarErroresCampos();
        el.btnGuardar.disabled = true;

        const esEdicion = estadoVista.modo === 'edicion' && datos.id;
        const metodo = esEdicion ? 'PUT' : 'POST';
        const urlDestino = esEdicion
            ? (URL_API + '?id=' + encodeURIComponent(String(datos.id)))
            : URL_API;

        try {
            const resp = await fetch(urlDestino, {
                method: metodo,
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                },
                body: JSON.stringify(datos)
            });

            const json = await resp.json();

            if (!resp.ok || !json.ok) {
                if (json.errores && typeof json.errores === 'object') {
                    pintarErroresCampos(json.errores);
                }
                mostrarAlerta('error', json.detalle || 'El servidor rechazó los datos enviados.');
                return;
            }

            estadoVista.listaExpedientes = json.expedientes || estadoVista.listaExpedientes;
            renderizarSelectorExpedientes(estadoVista.listaExpedientes, json.expediente.id);
            poblarFormularioEdicion(json.expediente);
            mostrarAlerta('exito', json.mensaje || 'Expediente guardado correctamente.');
        } catch (err) {
            mostrarAlerta('error', 'No fue posible conectar con el endpoint del expediente.');
        } finally {
            el.btnGuardar.disabled = false;
        }
    }

    function registrarEventos() {
        el.formulario.addEventListener('submit', guardarExpediente);

        el.btnNuevoExpediente.addEventListener('click', function () {
            activarModoCreacion();
        });

        el.btnCancelarNuevo.addEventListener('click', function () {
            ocultarAlerta();
            if (estadoVista.expedienteCargado) {
                poblarFormularioEdicion(estadoVista.expedienteCargado);
            }
        });

        el.selectorExpediente.addEventListener('change', function () {
            ocultarAlerta();
            const idSel = parseInt(el.selectorExpediente.value, 10);
            if (idSel > 0) {
                cargarExpediente(idSel);
            }
        });

        el.esSimulado.addEventListener('change', function () {
            if (el.esSimulado.checked && el.cliente.value.trim() !== '' && !el.cliente.value.startsWith('DEMO-')) {
                el.cliente.value = 'DEMO-' + el.cliente.value.trim();
            }
        });

        CAMPOS_CON_ERROR.forEach(function (nombre) {
            const input = document.getElementById(nombre);
            const contenedorError = document.getElementById('error-' + nombre);
            if (!input) {
                return;
            }
            input.addEventListener('input', function () {
                input.classList.remove('campo-invalido');
                if (contenedorError) {
                    contenedorError.textContent = '';
                }
            });
            input.addEventListener('change', function () {
                input.classList.remove('campo-invalido');
                if (contenedorError) {
                    contenedorError.textContent = '';
                }
            });
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        registrarEventos();
        cargarExpediente(null);
    });
})();
