/**
 * PREVERIX PMV — Lógica cliente en JavaScript puro (sin frameworks)
 * Pantalla P4: Registrar nueva afirmación (INV-1) o corregir creando nueva versión (INV-6)
 */

(function () {
    'use strict';

    const URL_API_AFIRMACIONES = 'api/afirmaciones.php';

    const ESTADOS_EVIDENCIA_VALIDOS = [
        'Confirmado por el cliente',
        'Declarado por el profesional',
        'Corroborado por fuentes independientes',
        'Reportado por tercero',
        'Sugerido por PREVERIX',
        'Pendiente o en conflicto',
        'Validado por el usuario'
    ];

    const VIGENCIAS_ACTIVAS_VALIDAS = [
        'vigente con evidencia',
        'vigencia pendiente'
    ];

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

    const estadoP4 = {
        modo: 'registrar', // 'registrar' | 'corregir'
        modoFuente: 'existente', // 'existente' | 'nueva'
        contexto: null
    };

    const el = {
        tabRegistrar: document.getElementById('tab-modo-registrar'),
        tabCorregir: document.getElementById('tab-modo-corregir'),
        insigniaModo: document.getElementById('insignia-modo-p4'),
        tituloFormulario: document.getElementById('titulo-formulario-p4'),
        alertaGlobal: document.getElementById('alerta-p4'),
        form: document.getElementById('form-afirmacion'),
        expedienteId: document.getElementById('expediente_id'),
        bloqueNuevoSujeto: document.getElementById('bloque-sujeto-nuevo'),
        sujetoTipo: document.getElementById('sujeto_tipo'),
        sujetoId: document.getElementById('sujeto_id'),
        atributo: document.getElementById('atributo'),
        bloqueOrigenCorregir: document.getElementById('bloque-origen-corregir'),
        afirmacionOrigenId: document.getElementById('afirmacion_origen_id'),
        resumenVersionPrevia: document.getElementById('resumen-version-previa'),
        valor: document.getElementById('valor'),
        etiquetaValor: document.getElementById('etiqueta-valor-afirmacion'),
        estadoEvidencia: document.getElementById('estado_evidencia'),
        vigencia: document.getElementById('vigencia'),
        radioFuenteExistente: document.getElementById('radio-fuente-existente'),
        radioFuenteNueva: document.getElementById('radio-fuente-nueva'),
        bloqueFuenteExistente: document.getElementById('bloque-fuente-existente'),
        bloqueFuenteNueva: document.getElementById('bloque-fuente-nueva'),
        fuenteId: document.getElementById('fuente_id'),
        nuevaFuenteUrl: document.getElementById('nueva_fuente_url'),
        nuevaFuenteAutor: document.getElementById('nueva_fuente_autor'),
        nuevaFuenteSeccion: document.getElementById('nueva_fuente_seccion'),
        nuevaFuenteFechaDato: document.getElementById('nueva_fuente_fecha_dato'),
        nuevaFuenteFechaConsulta: document.getElementById('nueva_fuente_fecha_consulta'),
        fechaDato: document.getElementById('fecha_dato'),
        fechaConsulta: document.getElementById('fecha_consulta'),
        btnGuardar: document.getElementById('btn-guardar-afirmacion'),
        listaRecientes: document.getElementById('lista-afirmaciones-recientes')
    };

    const CAMPOS_CON_ERROR = [
        'sujeto_tipo',
        'sujeto_id',
        'atributo',
        'afirmacion_origen_id',
        'valor',
        'estado_evidencia',
        'vigencia',
        'fuente_id',
        'nueva_fuente_url',
        'nueva_fuente_fecha_consulta',
        'nueva_fuente_fecha_dato',
        'fecha_consulta',
        'fecha_dato'
    ];

    function hoyIso() {
        const d = new Date();
        const mes = String(d.getMonth() + 1).padStart(2, '0');
        const dia = String(d.getDate()).padStart(2, '0');
        return d.getFullYear() + '-' + mes + '-' + dia;
    }

    function mostrarAlerta(tipo, texto, enlaceDetalleUrl) {
        el.alertaGlobal.className = 'alerta alerta-' + tipo;
        el.alertaGlobal.innerHTML = '';
        const span = document.createElement('span');
        span.textContent = texto + ' ';
        el.alertaGlobal.appendChild(span);

        if (enlaceDetalleUrl) {
            const a = document.createElement('a');
            a.href = enlaceDetalleUrl;
            a.className = 'enlace-fuente';
            a.style.fontWeight = '700';
            a.textContent = 'Ver historial completo en P3 →';
            el.alertaGlobal.appendChild(a);
        }

        el.alertaGlobal.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function ocultarAlerta() {
        el.alertaGlobal.className = 'alerta oculta';
        el.alertaGlobal.textContent = '';
    }

    function limpiarErrores() {
        CAMPOS_CON_ERROR.forEach(function (campo) {
            const input = document.getElementById(campo);
            const err = document.getElementById('error-' + campo);
            if (input) {
                input.classList.remove('campo-invalido');
            }
            if (err) {
                err.textContent = '';
            }
        });
    }

    function pintarErrores(errores) {
        limpiarErrores();
        let primero = null;
        Object.keys(errores).forEach(function (campo) {
            const input = document.getElementById(campo);
            const err = document.getElementById('error-' + campo);
            if (input) {
                input.classList.add('campo-invalido');
                if (!primero) {
                    primero = input;
                }
            }
            if (err) {
                err.textContent = errores[campo];
            }
        });
        if (primero) {
            primero.focus();
        }
    }

    function poblarSujetosPorTipo(tipoSeleccionado, idPreseleccionado) {
        el.sujetoId.innerHTML = '';
        const catalogo = (estadoP4.contexto && estadoP4.contexto.sujetos && estadoP4.contexto.sujetos[tipoSeleccionado]) || [];

        const optBase = document.createElement('option');
        optBase.value = '';
        optBase.textContent = catalogo.length > 0 ? '— Seleccione entidad —' : 'Sin registros para este tipo';
        el.sujetoId.appendChild(optBase);

        catalogo.forEach(function (item) {
            const opt = document.createElement('option');
            opt.value = String(item.id);
            opt.textContent = '#' + item.id + ' · ' + item.etiqueta;
            if (idPreseleccionado && Number(item.id) === Number(idPreseleccionado)) {
                opt.selected = true;
            }
            el.sujetoId.appendChild(opt);
        });
    }

    function poblarFuentes(fuentes, idSeleccionado) {
        el.fuenteId.innerHTML = '';
        const optVacio = document.createElement('option');
        optVacio.value = '';
        optVacio.textContent = '— Seleccione una fuente obligatoria (INV-1) —';
        el.fuenteId.appendChild(optVacio);

        (fuentes || []).forEach(function (f) {
            const opt = document.createElement('option');
            opt.value = String(f.id);
            const tagTipo = f.es_fuente_demo ? '[SIMULADO DEMO-] ' : '[OFICIAL] ';
            opt.textContent = 'Fuente #' + f.id + ' · ' + tagTipo + f.url + ' (consulta: ' + f.fecha_consulta + ')';
            if (idSeleccionado && Number(f.id) === Number(idSeleccionado)) {
                opt.selected = true;
            }
            el.fuenteId.appendChild(opt);
        });
    }

    function poblarAfirmacionesCorregibles(lista, idSeleccionado) {
        el.afirmacionOrigenId.innerHTML = '';
        const optVacio = document.createElement('option');
        optVacio.value = '';
        optVacio.textContent = '— Seleccione la afirmación vigente que desea corregir —';
        el.afirmacionOrigenId.appendChild(optVacio);

        (lista || []).forEach(function (a) {
            const opt = document.createElement('option');
            opt.value = String(a.id);
            const resumenValor = a.valor.length > 58 ? (a.valor.substring(0, 58) + '…') : a.valor;
            opt.textContent = '[' + a.sujeto_tipo + ' #' + a.sujeto_id + '] ' + a.atributo + ' (v' + a.version + ') — ' + resumenValor;
            if (idSeleccionado && Number(a.id) === Number(idSeleccionado)) {
                opt.selected = true;
            }
            el.afirmacionOrigenId.appendChild(opt);
        });

        actualizarVistaPreviaCorreccion();
    }

    function actualizarVistaPreviaCorreccion() {
        const idSel = parseInt(el.afirmacionOrigenId.value, 10);
        const lista = (estadoP4.contexto && estadoP4.contexto.afirmaciones_vigentes) || [];
        const encontrada = lista.find(function (item) {
            return Number(item.id) === idSel;
        });

        if (!encontrada) {
            el.resumenVersionPrevia.style.display = 'none';
            el.resumenVersionPrevia.innerHTML = '';
            return;
        }

        el.resumenVersionPrevia.style.display = 'block';
        el.resumenVersionPrevia.innerHTML = '';

        const titulo = document.createElement('strong');
        titulo.textContent = 'Versión actual seleccionada: v' + encontrada.version +
            ' (' + encontrada.sujeto_tipo + ' #' + encontrada.sujeto_id + ' · atributo «' + encontrada.atributo + '»)';

        const pActual = document.createElement('p');
        pActual.style.margin = '0.35rem 0';
        pActual.textContent = 'Valor vigente actual: «' + encontrada.valor + '»';

        const notaInv6 = document.createElement('div');
        notaInv6.style.color = '#334155';
        notaInv6.textContent = 'Al guardar (INV-6): esta fila NO se sobrescribirá; pasará a es_historico = 1 / vigencia «histórico» y se insertará la nueva versión v' + (Number(encontrada.version) + 1) + '.';

        el.resumenVersionPrevia.appendChild(titulo);
        el.resumenVersionPrevia.appendChild(pActual);
        el.resumenVersionPrevia.appendChild(notaInv6);

        // Preseleccionar estado y fuente actuales para agilizar la corrección
        el.estadoEvidencia.value = encontrada.estado_evidencia;
        if (estadoP4.modoFuente === 'existente') {
            el.fuenteId.value = String(encontrada.fuente_id);
        }
    }

    function cambiarModoOperacion(nuevoModo) {
        estadoP4.modo = nuevoModo;
        limpiarErrores();

        if (nuevoModo === 'corregir') {
            el.tabCorregir.classList.add('activa');
            el.tabRegistrar.classList.remove('activa');
            el.bloqueNuevoSujeto.style.display = 'none';
            el.bloqueOrigenCorregir.style.display = 'block';
            el.insigniaModo.textContent = 'Modo corrección · Nueva versión (INV-6)';
            el.insigniaModo.className = 'insignia-modo modo-creacion';
            el.tituloFormulario.textContent = 'Corregir afirmación existente insertando versión nueva';
            el.etiquetaValor.innerHTML = 'Nuevo valor corregido (se insertará como v+1)<span class="marca-obligatorio">*</span>';
            el.btnGuardar.textContent = 'Guardar nueva versión sin sobrescribir (INV-6)';
            actualizarVistaPreviaCorreccion();
        } else {
            el.tabRegistrar.classList.add('activa');
            el.tabCorregir.classList.remove('activa');
            el.bloqueNuevoSujeto.style.display = 'block';
            el.bloqueOrigenCorregir.style.display = 'none';
            el.insigniaModo.textContent = 'Modo registro · Versión inicial v1 (INV-1)';
            el.insigniaModo.className = 'insignia-modo';
            el.tituloFormulario.textContent = 'Registrar nueva afirmación con fuente obligatoria';
            el.etiquetaValor.innerHTML = 'Valor o enunciado verificable de la afirmación<span class="marca-obligatorio">*</span>';
            el.btnGuardar.textContent = 'Registrar afirmación en base de datos';
        }
    }

    function cambiarModoFuente(modoF) {
        estadoP4.modoFuente = modoF;
        limpiarErrores();
        if (modoF === 'nueva') {
            el.bloqueFuenteExistente.style.display = 'none';
            el.bloqueFuenteNueva.style.display = 'block';
            if (!el.nuevaFuenteFechaConsulta.value) {
                el.nuevaFuenteFechaConsulta.value = el.fechaConsulta.value || hoyIso();
            }
        } else {
            el.bloqueFuenteExistente.style.display = 'block';
            el.bloqueFuenteNueva.style.display = 'none';
        }
    }

    function recolectarPayload() {
        return {
            modo: estadoP4.modo,
            expediente_id: parseInt(el.expedienteId.value || '1', 10),
            afirmacion_origen_id: el.afirmacionOrigenId.value ? parseInt(el.afirmacionOrigenId.value, 10) : 0,
            sujeto_tipo: el.sujetoTipo.value,
            sujeto_id: el.sujetoId.value ? parseInt(el.sujetoId.value, 10) : 0,
            atributo: el.atributo.value.trim(),
            valor: el.valor.value.trim(),
            estado_evidencia: el.estadoEvidencia.value,
            vigencia: el.vigencia.value,
            modo_fuente: estadoP4.modoFuente,
            fuente_id: el.fuenteId.value ? parseInt(el.fuenteId.value, 10) : 0,
            nueva_fuente_url: el.nuevaFuenteUrl.value.trim(),
            nueva_fuente_autor: el.nuevaFuenteAutor.value.trim(),
            nueva_fuente_seccion: el.nuevaFuenteSeccion.value.trim(),
            nueva_fuente_fecha_dato: el.nuevaFuenteFechaDato.value.trim(),
            nueva_fuente_fecha_consulta: el.nuevaFuenteFechaConsulta.value.trim(),
            fecha_dato: el.fechaDato.value.trim(),
            fecha_consulta: el.fechaConsulta.value.trim()
        };
    }

    /**
     * Validación obligatoria en cliente para INV-1, INV-4, INV-5, INV-6 e INV-8.
     */
    function validarEnCliente(p) {
        const errores = {};
        const regexFecha = /^\d{4}-\d{2}-\d{2}$/;

        if (p.modo === 'corregir') {
            if (!p.afirmacion_origen_id || p.afirmacion_origen_id <= 0) {
                errores.afirmacion_origen_id = 'INV-6: Seleccione la afirmación vigente que desea corregir.';
            }
        } else {
            if (!p.sujeto_tipo) {
                errores.sujeto_tipo = 'Seleccione el tipo de sujeto.';
            }
            if (!p.sujeto_id || p.sujeto_id <= 0) {
                errores.sujeto_id = 'Seleccione la entidad específica.';
            }
            if (!p.atributo) {
                errores.atributo = 'El atributo es obligatorio.';
            }
        }

        if (!p.valor) {
            errores.valor = 'El valor de la afirmación es obligatorio.';
        } else if (/[a-z0-9._%+-]+@(gmail|hotmail|outlook|yahoo)\.[a-z]{2,}/i.test(p.valor)) {
            errores.valor = 'INV-8 / Ley 29733: Prohibido incluir correos electrónicos personales.';
        }

        // INV-5 en cliente
        if (!ESTADOS_EVIDENCIA_VALIDOS.includes(p.estado_evidencia)) {
            errores.estado_evidencia = 'INV-5: Seleccione uno de los 7 estados de evidencia válidos.';
        }
        if (!VIGENCIAS_ACTIVAS_VALIDAS.includes(p.vigencia)) {
            errores.vigencia = 'INV-5 / INV-6: Seleccione una vigencia activa válida («vigente con evidencia» o «vigencia pendiente»).';
        }

        // INV-1 en cliente: fuente obligatoria
        if (p.modo_fuente === 'nueva') {
            if (!p.nueva_fuente_url) {
                errores.nueva_fuente_url = 'INV-1: La URL o código DEMO- de la fuente nueva es obligatoria.';
            } else if (!p.nueva_fuente_url.startsWith('DEMO-') && !/^https?:\/\/[^/\s]+\.[^/\s]+/i.test(p.nueva_fuente_url)) {
                errores.nueva_fuente_url = 'Ingrese una URL https:// válida o un código iniciado en «DEMO-».';
            } else if (!p.nueva_fuente_url.startsWith('DEMO-')) {
                const limpio = p.nueva_fuente_url.toLowerCase().replace(/^https?:\/\//, '').split('/')[0].replace(/^www\./, '');
                const prohibido = DOMINIOS_PROHIBIDOS.some(function (d) {
                    return limpio === d || limpio.endsWith('.' + d);
                });
                if (prohibido || p.nueva_fuente_url.includes('@')) {
                    errores.nueva_fuente_url = 'INV-8 / Ley 29733: No se admiten redes sociales ni correos personales como fuente.';
                }
            }

            if (!p.nueva_fuente_fecha_consulta || !regexFecha.test(p.nueva_fuente_fecha_consulta)) {
                errores.nueva_fuente_fecha_consulta = 'INV-4: La fecha de consulta de la fuente es obligatoria.';
            }
            if (p.nueva_fuente_fecha_dato && !regexFecha.test(p.nueva_fuente_fecha_dato)) {
                errores.nueva_fuente_fecha_dato = 'Formato de fecha inválido.';
            }
        } else {
            if (!p.fuente_id || p.fuente_id <= 0) {
                errores.fuente_id = 'INV-1: Debe seleccionar obligatoriamente una fuente válida para guardar la afirmación.';
            }
        }

        if (!p.fecha_consulta || !regexFecha.test(p.fecha_consulta)) {
            errores.fecha_consulta = 'INV-4: La fecha de consulta es obligatoria.';
        }
        if (p.fecha_dato && !regexFecha.test(p.fecha_dato)) {
            errores.fecha_dato = 'Formato de fecha del dato inválido.';
        }

        return errores;
    }

    function renderizarRecientes(recientes) {
        el.listaRecientes.innerHTML = '';
        if (!Array.isArray(recientes) || recientes.length === 0) {
            const vacio = document.createElement('div');
            vacio.className = 'mensaje-vacio-seccion';
            vacio.textContent = 'Sin afirmaciones registradas.';
            el.listaRecientes.appendChild(vacio);
            return;
        }

        recientes.forEach(function (r) {
            const esHist = Number(r.es_historico) === 1 || r.vigencia === 'histórico';
            const esSug = r.estado_evidencia === 'Sugerido por PREVERIX';
            const esDemo = String(r.fuente_url || '').startsWith('DEMO-') || String(r.valor || '').startsWith('DEMO');

            const card = document.createElement('div');
            let clase = 'afirmacion-hecho';
            if (esSug) {
                clase = 'afirmacion-sugerido';
            } else if (r.estado_evidencia === 'Pendiente o en conflicto') {
                clase = 'afirmacion-conflicto';
            }
            card.className = 'afirmacion-item ' + clase + (esHist ? ' tarjeta-version-historica' : '');

            const cab = document.createElement('div');
            cab.className = 'afirmacion-cabecera';

            const izq = document.createElement('div');
            izq.className = 'metadatos-ficha';

            const badgeVer = document.createElement('span');
            badgeVer.className = esHist ? 'insignia-version-historica' : 'insignia-version-vigente';
            badgeVer.textContent = (esHist ? 'Histórica' : 'Vigente') + ' · v' + r.version;
            izq.appendChild(badgeVer);

            const sujetoTxt = document.createElement('span');
            sujetoTxt.className = 'afirmacion-atributo';
            sujetoTxt.textContent = r.sujeto_tipo + ' #' + r.sujeto_id + ' · ' + r.atributo;
            izq.appendChild(sujetoTxt);

            if (esDemo) {
                const sim = document.createElement('span');
                sim.className = 'etiqueta-simulado';
                sim.textContent = 'Simulado';
                izq.appendChild(sim);
            }

            cab.appendChild(izq);
            card.appendChild(cab);

            const pVal = document.createElement('p');
            pVal.className = 'afirmacion-valor';
            pVal.textContent = r.valor;
            card.appendChild(pVal);

            const pie = document.createElement('div');
            pie.className = 'afirmacion-pie';
            pie.textContent = r.estado_evidencia + ' · ' + r.vigencia + ' · Fuente #' + r.fuente_id;

            if (['cargo', 'persona', 'organizacion'].includes(r.sujeto_tipo)) {
                const linkP3 = document.createElement('a');
                linkP3.href = 'detalle.php?tipo=' + encodeURIComponent(r.sujeto_tipo) + '&id=' + encodeURIComponent(String(r.sujeto_id));
                linkP3.className = 'enlace-fuente';
                linkP3.textContent = 'Ver en P3 →';
                pie.appendChild(linkP3);
            }

            card.appendChild(pie);
            el.listaRecientes.appendChild(card);
        });
    }

    function aplicarParametrosInicialesUrl() {
        const params = new URLSearchParams(window.location.search);
        const modoUrl = params.get('modo');
        const afirmIdUrl = params.get('afirmacion_id');
        const sujetoTipoUrl = params.get('sujeto_tipo');
        const sujetoIdUrl = params.get('sujeto_id');

        if (modoUrl === 'corregir') {
            cambiarModoOperacion('corregir');
            if (afirmIdUrl) {
                poblarAfirmacionesCorregibles(estadoP4.contexto.afirmaciones_vigentes || [], parseInt(afirmIdUrl, 10));
            }
        } else {
            cambiarModoOperacion('registrar');
            if (sujetoTipoUrl && el.sujetoTipo.querySelector('option[value="' + sujetoTipoUrl + '"]')) {
                el.sujetoTipo.value = sujetoTipoUrl;
                poblarSujetosPorTipo(sujetoTipoUrl, sujetoIdUrl ? parseInt(sujetoIdUrl, 10) : null);
            }
        }
    }

    async function cargarContextoInicial() {
        try {
            const resp = await fetch(URL_API_AFIRMACIONES, {
                method: 'GET',
                headers: { 'Accept': 'application/json' }
            });
            const json = await resp.json();
            if (!resp.ok || !json.ok) {
                mostrarAlerta('error', json.detalle || 'No fue posible cargar los catálogos de afirmaciones.');
                return;
            }

            estadoP4.contexto = json.contexto;
            if (json.contexto.expediente_activo) {
                el.expedienteId.value = String(json.contexto.expediente_activo.id);
            }

            poblarFuentes(json.contexto.fuentes || [], null);
            poblarSujetosPorTipo(el.sujetoTipo.value, null);
            poblarAfirmacionesCorregibles(json.contexto.afirmaciones_vigentes || [], null);
            renderizarRecientes(json.contexto.recientes || []);
            aplicarParametrosInicialesUrl();
        } catch (err) {
            mostrarAlerta('error', 'Error de red al cargar los catálogos desde MySQL.');
        }
    }

    async function enviarFormulario(ev) {
        ev.preventDefault();
        ocultarAlerta();

        const payload = recolectarPayload();
        const erroresCliente = validarEnCliente(payload);
        if (Object.keys(erroresCliente).length > 0) {
            pintarErrores(erroresCliente);
            mostrarAlerta('error', Object.values(erroresCliente)[0]);
            return;
        }

        limpiarErrores();
        el.btnGuardar.disabled = true;

        try {
            const resp = await fetch(URL_API_AFIRMACIONES, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                },
                body: JSON.stringify(payload)
            });

            const json = await resp.json();
            if (!resp.ok || !json.ok) {
                if (json.errores && typeof json.errores === 'object') {
                    pintarErrores(json.errores);
                }
                mostrarAlerta('error', json.detalle || 'El servidor rechazó la operación.');
                return;
            }

            estadoP4.contexto = json.contexto;
            poblarFuentes(json.contexto.fuentes || [], null);
            poblarAfirmacionesCorregibles(json.contexto.afirmaciones_vigentes || [], null);
            renderizarRecientes(json.contexto.recientes || []);

            const afCreada = json.afirmacion || {};
            let urlP3 = null;
            if (['cargo', 'persona', 'organizacion'].includes(afCreada.sujeto_tipo)) {
                urlP3 = 'detalle.php?tipo=' + encodeURIComponent(afCreada.sujeto_tipo) +
                    '&id=' + encodeURIComponent(String(afCreada.sujeto_id));
            }

            el.valor.value = '';
            if (estadoP4.modo === 'registrar') {
                el.atributo.value = '';
            }
            cambiarModoFuente('existente');

            mostrarAlerta('exito', json.mensaje || 'Afirmación guardada correctamente.', urlP3);
        } catch (err) {
            mostrarAlerta('error', 'Error de comunicación con el servidor PHP.');
        } finally {
            el.btnGuardar.disabled = false;
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        el.fechaConsulta.value = hoyIso();
        el.nuevaFuenteFechaConsulta.value = hoyIso();

        el.tabRegistrar.addEventListener('click', function () {
            ocultarAlerta();
            cambiarModoOperacion('registrar');
        });

        el.tabCorregir.addEventListener('click', function () {
            ocultarAlerta();
            cambiarModoOperacion('corregir');
        });

        el.sujetoTipo.addEventListener('change', function () {
            poblarSujetosPorTipo(el.sujetoTipo.value, null);
        });

        el.afirmacionOrigenId.addEventListener('change', actualizarVistaPreviaCorreccion);

        el.radioFuenteExistente.addEventListener('change', function () {
            if (el.radioFuenteExistente.checked) {
                cambiarModoFuente('existente');
            }
        });

        el.radioFuenteNueva.addEventListener('change', function () {
            if (el.radioFuenteNueva.checked) {
                cambiarModoFuente('nueva');
            }
        });

        CAMPOS_CON_ERROR.forEach(function (nombre) {
            const input = document.getElementById(nombre);
            const err = document.getElementById('error-' + nombre);
            if (!input) {
                return;
            }
            const limpiar = function () {
                input.classList.remove('campo-invalido');
                if (err) {
                    err.textContent = '';
                }
            };
            input.addEventListener('input', limpiar);
            input.addEventListener('change', limpiar);
        });

        el.form.addEventListener('submit', enviarFormulario);
        cargarContextoInicial();
    });
})();
