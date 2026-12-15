<!DOCTYPE html>
<html lang="es-CL" translate="no">

<head>
    <meta charset="utf-8">
    <!-- v1.23.0: la página está en español (antes decía "en" y el traductor del navegador cambiaba "$6.000" por "6.000 dólares") -->
    <meta name="google" content="notranslate">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <script>
        // v1.52.1: sin nada elegido, modo claro. "Tema del dispositivo" (system) sigue al celular o al computador.
        (function () {
            var temaGuardado = 'light';
            try {
                var elegido = localStorage.getItem('restoWeb.apariencia');
                if (elegido === 'dark' || elegido === 'system') temaGuardado = elegido;
            } catch (e) {}
            if (temaGuardado !== 'system') {
                document.documentElement.dataset.tema = temaGuardado;
                document.querySelector('meta[name="color-scheme"]').content = temaGuardado;
            }
        }());
    </script>
    <style media="screen">
        :root[data-tema="dark"] { --resto-fondo-arranque: #111412; --resto-cubrir-arranque: block; color-scheme: dark; }
        :root[data-tema="light"] { color-scheme: light; }
        @media (prefers-color-scheme: dark) {
            :root:not([data-tema]) { --resto-fondo-arranque: #111412; --resto-cubrir-arranque: block; color-scheme: dark; }
        }
        :root { background: var(--resto-fondo-arranque, #f5f6f8); }
        html body { background: var(--resto-fondo-arranque, var(--t-fondo, #f5f6f8)); }
        /* El navegador puede pintar la vista antes de terminar de descargar la hoja oscura. */
        :root::before {
            display: var(--resto-cubrir-con-tema, var(--resto-cubrir-arranque, none));
            content: ""; position: fixed; inset: 0; z-index: 2147483646;
            background: var(--resto-fondo-arranque, #111412);
        }
        :root.resto-tema-sin-hoja::before { display: none; }
    </style>
    <?php $this->load->helper('permisos_web'); ?>
    <meta name="csrf-web" content="<?php echo csrf_web_token($this) ?>">
    <script>
        // Anti-CSRF: agrega la clave de la sesión a todo envío POST hacia este mismo sitio (jQuery, fetch y formularios).
        (function () {
            var token = document.querySelector('meta[name="csrf-web"]').content;
            var mismoSitio = function (url) {
                try { return new URL(url, location.href).origin === location.origin; } catch (e) { return false; }
            };
            var abrir = XMLHttpRequest.prototype.open, enviar = XMLHttpRequest.prototype.send;
            XMLHttpRequest.prototype.open = function (metodo, url) {
                this.__csrf = String(metodo).toUpperCase() !== 'GET' && mismoSitio(url);
                return abrir.apply(this, arguments);
            };
            XMLHttpRequest.prototype.send = function () {
                if (this.__csrf) this.setRequestHeader('X-CSRF-Token', token);
                return enviar.apply(this, arguments);
            };
            if (window.fetch) {
                var fetchOriginal = window.fetch;
                window.fetch = function (recurso, opciones) {
                    opciones = opciones || {};
                    var url = typeof recurso === 'string' ? recurso : (recurso && recurso.url) || '';
                    var metodo = (opciones.method || (recurso && recurso.method) || 'GET').toUpperCase();
                    if (metodo !== 'GET' && mismoSitio(url)) {
                        var h = new Headers(opciones.headers || (recurso && recurso.headers) || {});
                        h.set('X-CSRF-Token', token);
                        opciones.headers = h;
                    }
                    return fetchOriginal.call(this, recurso, opciones);
                };
            }
            var marcar = function (form) {
                if (!form || String(form.method).toLowerCase() !== 'post' || !mismoSitio(form.action)) return;
                var campo = form.querySelector('input[name="csrf_web"]');
                if (!campo) {
                    campo = document.createElement('input');
                    campo.type = 'hidden';
                    campo.name = 'csrf_web';
                    form.appendChild(campo);
                }
                campo.value = token;
            };
            document.addEventListener('submit', function (e) { marcar(e.target); }, true);
            var submitOriginal = HTMLFormElement.prototype.submit;
            HTMLFormElement.prototype.submit = function () { marcar(this); return submitOriginal.apply(this, arguments); };
        })();
    </script>
    <script>
        // Sesión (12-11-2026). El servidor la da por vencida tras sess_expiration sin peticiones (cada petición la renueva).
        // - Cada respuesta de este sitio cuenta como actividad (compartida entre pestañas en este navegador).
        // - Si una respuesta llega con 401 (sesión vencida) o pasó el tiempo sin actividad, se va al inicio de sesión:
        //   antes la página quedaba abierta sin sesión y nada respondía (p. ej. los submenús).
        // - restoSesion.mantener(): la Caja mantiene viva la sesión mientras está abierta (también al tomar pedidos).
        (function () {
            var DURACION = <?php echo (int)$this->config->item('sess_expiration') ?> * 1000;
            var CLAVE = 'restoWeb.ultimaActividad';
            var INICIO = <?php echo json_encode(base_url() . '?sesion=expirada') ?>;
            var ultima = Date.now(), saliendo = false, timerMantener = null;
            var mismoSitio = function (url) {
                try { return new URL(url, location.href).origin === location.origin; } catch (e) { return false; }
            };
            function marcar() {
                ultima = Date.now();
                try { localStorage.setItem(CLAVE, String(ultima)); } catch (e) { /* sin almacenamiento: solo esta pestaña */ }
            }
            function ultimaActividad() {
                var otra = 0;
                try { otra = +localStorage.getItem(CLAVE) || 0; } catch (e) { otra = 0; }
                return Math.max(ultima, otra);
            }
            function expirar(motivo) {
                if (saliendo) return;
                saliendo = true;
                try { console.warn('Sesión: se va al inicio de sesión (' + (motivo || 'sin actividad') + ')'); } catch (e) {}
                location.replace(INICIO);
                // v1.61.7 (pedido del usuario: "a veces presiono el menú y no funciona, hay que recargar"): si la ida al
                // inicio de sesión no llega a ocurrir (red cortada, navegación cancelada), la página quedaba ignorando
                // TODOS los clics para siempre. Ahora se libera a los 4 s: el próximo clic vuelve a revisar y reintenta.
                setTimeout(function () { saliendo = false; }, 4000);
            }
            // Un minuto de margen: el servidor la borra al cumplirse el plazo
            function revisar() {
                if (DURACION > 0 && Date.now() - ultimaActividad() > DURACION - 60000) expirar();
                return !saliendo;
            }
            marcar();   // la página se acaba de cargar: el servidor renovó la sesión

            var abrir = XMLHttpRequest.prototype.open, enviar = XMLHttpRequest.prototype.send;
            XMLHttpRequest.prototype.open = function (metodo, url) {
                this.__restoSesion = mismoSitio(url);
                return abrir.apply(this, arguments);
            };
            XMLHttpRequest.prototype.send = function () {
                if (this.__restoSesion && !this.__restoEscucha) {
                    this.__restoEscucha = true;
                    this.addEventListener('loadend', function () {
                        if (this.status === 401) expirar('respuesta 401');
                        else if (this.status > 0) marcar();
                    });
                }
                return enviar.apply(this, arguments);
            };
            if (window.fetch) {
                var fetchAnterior = window.fetch;
                window.fetch = function (recurso) {
                    var url = typeof recurso === 'string' ? recurso : (recurso && recurso.url) || '';
                    var p = fetchAnterior.apply(this, arguments);
                    if (!mismoSitio(url)) return p;
                    return p.then(function (r) {
                        if (r.status === 401) expirar('respuesta 401'); else marcar();
                        return r;
                    });
                };
            }

            setInterval(revisar, 30000);
            document.addEventListener('visibilitychange', function () { if (!document.hidden) revisar(); });
            window.addEventListener('focus', revisar);
            // Antes de cualquier clic (menú, botones): con la sesión vencida se va directo al inicio de sesión
            document.addEventListener('click', function (e) {
                if (!revisar()) { e.preventDefault(); e.stopPropagation(); }
            }, true);

            // v1.74.1: el acceso a la intranet (para Cambiar empresa) dura una hora: se renueva desde cualquier pantalla.
            // Va con el XMLHttpRequest original para que no cuente como actividad (no alarga la sesión del usuario).
            <?php if ($this->session->userdata('is_logued_in') && !(defined('RESTO_MODO_LOCAL') && RESTO_MODO_LOCAL)): ?>
            setInterval(function () {
                if (document.hidden && Date.now() - ultimaActividad() > DURACION) return;
                var x = new XMLHttpRequest();
                abrir.call(x, 'GET', <?php echo json_encode(base_url() . 'index.php/Login/renovarAcceso') ?> + '?_=' + Date.now(), true);
                x.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
                enviar.call(x);
            }, 240000);
            <?php endif; ?>

            // v1.84.0 (pedido del usuario): un usuario en un solo equipo (v1.93.0: siempre, menos el soporte de DATAMAULE). Una señal por minuto mientras la
            // página está abierta: así el usuario sigue tomado en este equipo (sin señales 5 minutos, queda libre). Si otro
            // equipo lo tiene o gerencia cerró la sesión, responde 401 y se va al ingreso, que explica por qué.
            <?php if ($this->session->userdata('is_logued_in') && !$this->session->userdata('modo_garzon') && (int)$this->session->userdata('id_rol_intranet') !== 1): ?>
            setInterval(function () {
                if (document.hidden && Date.now() - ultimaActividad() > DURACION) return;
                var x = new XMLHttpRequest();
                abrir.call(x, 'GET', <?php echo json_encode(base_url() . 'index.php/Sesion/latido') ?> + '?_=' + Date.now(), true);
                x.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
                x.addEventListener('loadend', function () { if (x.status === 401) expirar('el usuario está en otro equipo'); });
                enviar.call(x);
            }, 60000);
            <?php endif; ?>

            <?php
            // v1.81.3 (pedido del usuario: "que imprima desde la app cuando tenga la caja abierta, no importa si no está en la
            // caja"): en las demás pantallas (la Caja pregunta por su cuenta) se piden cada 3 s las comandas y precuentas de la
            // app y las imprime el servidor (Caja/comandasAppServidor). Solo con la opción encendida y si el rol usa la Caja.
            // Con el XMLHttpRequest sin el aviso de actividad (la sesión vence igual por inactividad); la clave anti-CSRF la
            // agrega el script de arriba (no ponerla aquí: iría repetida y se rechaza con 403).
            $__appImprimir = false;
            if ($this->session->userdata('is_logued_in') && !$this->session->userdata('modo_garzon') && strtolower((string)$this->router->fetch_class()) !== 'caja') {
                $this->load->helper('permisos_web');
                $__appImprimir = permiso_web($this, 'Caja') && opcion_config_activa($this, 'imprimir_comandas_app');
            }
            if ($__appImprimir) :
                // v1.81.4: sin agente en la cola del servidor, las imprime el agente de este equipo (localhost:5050), como la Caja
                $this->config->load('impresion_local', true);
                $__agente = array('baseUrl' => (string)$this->config->item('impresion_local_url', 'impresion_local'), 'apiKey' => (string)$this->config->item('impresion_local_clave', 'impresion_local'));
            ?>
            (function () {
                var url = <?php echo json_encode(base_url() . 'index.php/Caja/comandasAppServidor') ?>, ocupado = false, parar = false;
                var raiz = <?php echo json_encode(base_url()) ?>, agente = <?php echo json_encode($__agente, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
                var esc = function (t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; };
                var plano = function (h) { var d = document.createElement('div'); d.innerHTML = h; return d.textContent; };
                var post = function (ruta, datos, listo) {
                    var x = new XMLHttpRequest();
                    abrir.call(x, 'POST', ruta, true);
                    x.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
                    x.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
                    x.onloadend = function () { listo && listo(x); };
                    enviar.call(x, datos);
                };
                // El cliente del agente se carga la primera vez que hace falta (Configuraciones y Destinos ya lo traen)
                var scripts = function (archivos) {
                    return archivos.reduce(function (p, f) {
                        return p.then(function () {
                            return new Promise(function (ok, mal) {
                                var sc = document.createElement('script');
                                sc.src = raiz + 'assets/js/' + f;
                                sc.onload = ok; sc.onerror = function () { mal(new Error('no se cargó ' + f)); };
                                document.head.appendChild(sc);
                            });
                        });
                    }, Promise.resolve());
                };
                var cargando = null, cargandoImagen = null;
                var cliente = function () {
                    if (window.ImpresionLocal && window.PrinterJob) return Promise.resolve();
                    if (cargando) return cargando;
                    window.LOCAL_PRINT_CONFIG = Object.assign({}, agente, window.LOCAL_PRINT_CONFIG || {});
                    cargando = scripts(['impresion-local/LocalPrintClient.js?v=2', 'impresion-local/printerJob.js?v=1', 'impresion-local/impresionLocal.js?v=4']);
                    cargando.catch(function () { cargando = null; });
                    return cargando;
                };
                // v1.81.6: con el diseño de la página (como la Caja), lo que dibuja la página como imagen
                var clienteImagen = function () {
                    if (window.ImagenDocumento) return cliente();
                    if (!cargandoImagen) {
                        cargandoImagen = cliente().then(function () { return scripts(['vendor/html2canvas.min.js?v=1.4.1', 'impresion-local/imagenDocumento.js?v=8']); });
                        cargandoImagen.catch(function () { cargandoImagen = null; });
                    }
                    return cargandoImagen;
                };
                // Imprime la página como imagen; si la imagen no se pudo hacer sale con el formato del agente (misma regla que
                // imprimirComoImagen de la Caja: si falló la impresora o el agente, no se repite)
                var porImagen = function (urlPagina, destino, operaciones, firma) {
                    var porAgente = function () { return ImpresionLocal.imprimir(destino, operaciones); };
                    if (ImpresionLocal.sinImpresion && ImpresionLocal.sinImpresion(destino)) return porAgente();
                    var desde = 0;
                    return clienteImagen().then(function () {
                        return ImagenDocumento.preparar(urlPagina, { subir: raiz + 'index.php/Caja/subirImagenImpresion', subirLibre: raiz + 'index.php/ImagenImpresion/subir', firma: firma || null });
                    }).then(function (urls) {
                        desde = Date.now();
                        return ImagenDocumento.enviar(urls, destino, 1);
                    }).catch(function (e) {
                        if (e && (e.tipo === 'tiempo' || e.tipo === 'conexion' || e.tipo === 'clave' || e.tipo === 'impresora')) throw e;
                        if (desde && Date.now() - desde > 5000) throw e;
                        if (e && e.tipo === 'agente' && (e.status === 502 || e.status === 503 || e.status === 504)) throw e;
                        if (window.console) console.warn('Impresión como imagen:', e);
                        return porAgente();
                    });
                };
                var aviso = function (ok, titulo, detalle) {
                    if (!window.toastr) return;
                    if (ok) toastr.info(esc(titulo), '', { timeOut: 3000 });
                    else toastr.error(esc(detalle).replace(/\n/g, '<br>'), esc(titulo), { timeOut: 15000, closeButton: true });
                };
                // Grupos (uno por destino) uno tras otro por el agente de este equipo; si salen todos, se descarta la comanda
                var imprimirEnEquipo = function (c, r) {
                    return cliente().then(function () {
                        var fallas = [];
                        return (c.grupos || []).reduce(function (p, g) {
                            return p.then(function () {
                                var envio = r.imagen
                                    ? porImagen(raiz + 'index.php/Caja/comanda?comanda_id=' + encodeURIComponent(c.comanda_id) + '&solo=' + g.id, g.destino, g.operaciones, r.firma)
                                    : ImpresionLocal.imprimir(g.destino, g.operaciones);
                                return envio.catch(function (e) { fallas.push(g.nombre + ': ' + plano(ImpresionLocal.mensaje(e))); });
                            });
                        }, Promise.resolve()).then(function () {
                            if (!fallas.length) post(raiz + 'index.php/Caja/comandaImpresa', 'comanda_id=' + encodeURIComponent(c.comanda_id));
                            aviso(!fallas.length, fallas.length ? 'Comanda de la app ' + c.mesa + ' sin imprimir' : 'Comanda de la app impresa: ' + c.mesa, fallas.join('\n'));
                        });
                    }, function (e) { aviso(false, 'Comanda de la app ' + c.mesa + ' sin imprimir', 'No se cargó el cliente de impresión: ' + e.message); });
                };
                var timer = setInterval(function () {
                    if (ocupado || parar) return;
                    ocupado = true;
                    post(url, 'local=1', function (x) {
                        if (x.status === 401 || x.status === 403) { ocupado = false; parar = true; clearInterval(timer); return; }
                        var r = null;
                        try { r = JSON.parse(x.responseText); } catch (e) { ocupado = false; return; }
                        var tareas = [];
                        (r && r.comandas || []).forEach(function (c) {
                            if (c.local) { tareas.push(imprimirEnEquipo(c, r)); return; }
                            var mal = (c.impresion || []).filter(function (i) { return !i.ok; });
                            aviso(!mal.length, mal.length ? 'Comanda de la app ' + c.mesa + ' sin imprimir' : 'Comanda de la app impresa: ' + c.mesa,
                                mal.map(function (i) { return i.destino + ': ' + i.detalle; }).join('\n'));
                        });
                        (r && r.precuentas || []).forEach(function (p) {
                            if (p.local) {
                                tareas.push(cliente().then(function () {
                                    return r.imagen && p.id_mesa
                                        ? porImagen(raiz + 'index.php/Caja/precuenta?id_mesa=' + p.id_mesa + '&descuento=0', p.destino, p.operaciones, r.firma)
                                        : ImpresionLocal.imprimir(p.destino, p.operaciones);
                                })
                                    .then(function () { aviso(true, 'Precuenta de la app impresa: ' + p.mesa); },
                                        function (e) { aviso(false, 'Precuenta de la app ' + p.mesa + ' sin imprimir', window.ImpresionLocal ? plano(ImpresionLocal.mensaje(e)) : e.message); }));
                                return;
                            }
                            aviso(!!p.ok, p.ok ? 'Precuenta de la app impresa: ' + p.mesa : 'Precuenta de la app ' + p.mesa + ' sin imprimir', p.detalle);
                        });
                        // No se vuelve a preguntar hasta terminar de imprimir lo que llegó
                        Promise.all(tareas).then(function () { ocupado = false; }, function () { ocupado = false; });
                    });
                }, 3000);
            })();
            <?php endif; ?>

            window.restoSesion = {
                revisar: revisar,
                expirar: expirar,
                // Petición liviana cada 4 minutos mientras la página esté abierta: la sesión no vence
                mantener: function (url) {
                    if (timerMantener) return;
                    timerMantener = setInterval(function () {
                        var x = new XMLHttpRequest();
                        x.open('GET', url + (url.indexOf('?') < 0 ? '?' : '&') + '_=' + Date.now(), true);
                        x.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
                        x.setRequestHeader('Accept', 'application/json');
                        x.send();
                    }, 240000);
                }
            };
        })();
    </script>
    <?php
    // v1.89.0 (pedido del usuario: "que todo se muestre, se guarde y edite en mayúsculas" en los mantenedores). Lo que se
    // escribe se ve en mayúsculas al tiro; la base también lo guarda así (trigger trg_mayusculas_web, migración
    // 20261219100000), venga de donde venga. Quedan como se escriben: correos, claves, PIN, direcciones web, rutas,
    // servidores, impresoras, códigos de barra, teléfonos y buscadores. Un campo puntual se excluye con data-mayus="no".
    $__mantenedores = array('productos', 'insumos', 'insumosproduccion', 'subrecetas', 'recetas', 'familias', 'subfamilias',
        'familiasinsumos', 'familiasreceta', 'cliente', 'listadodeclientes', 'proveedor', 'bodegas', 'umedida', 'listadeprecios',
        'mesas', 'mesasporrecinto', 'recintos', 'tipomesa', 'usuario', 'usuarios', 'garzones', 'formasdepago',
        'documentostributarios', 'impuestos', 'turnos', 'comuna', 'provincias', 'centrocosto', 'canaldeventa',
        'destinodeimpresion', 'agregados', 'categoriasagregados', 'controlcaja');
    if (in_array(strtolower((string)$this->router->fetch_class()), $__mantenedores, true)) : ?>
    <script>
        (function () {
            var fuera = /mail|correo|clave|pass|pin|url|ruta|host|servidor|smtp|impresora|token|barra|codigo|cod_?interno|telefono|fono|celular|terminal|puerto|(^|_)ip($|_)|buscar|search|filtro/i;
            function aplica(el) {
                if (!el || el.readOnly || el.disabled) return false;
                var tag = el.tagName;
                if (tag === 'TEXTAREA') { /* sí */ }
                else if (tag !== 'INPUT' || ['text', ''].indexOf((el.getAttribute('type') || '').toLowerCase()) < 0) return false;
                if (el.getAttribute('data-mayus') === 'no' || el.classList.contains('select2-search__field')) return false;
                if (el.closest && el.closest('.dataTables_filter, [data-mayus="no"]')) return false;
                return !fuera.test([el.name, el.id, el.getAttribute('placeholder'), el.getAttribute('data-campo'), el.getAttribute('aria-label'), el.getAttribute('autocomplete')].join(' '));
            }
            document.addEventListener('input', function (e) {
                var el = e.target;
                if (e.isComposing || !aplica(el)) return;
                var v = el.value, u = v.toLocaleUpperCase('es-CL');
                if (v === u) return;
                var a = el.selectionStart, b = el.selectionEnd;
                el.value = u;
                try { el.setSelectionRange(a, b); } catch (x) { /* algunos tipos no tienen cursor */ }
            }, true);
        })();
    </script>
    <?php endif; ?>
    <!-- The above 3 meta tags *must* come first in the head; any other head content must come *after* these tags -->
    <title>DataRestoWeb</title>

    <!-- Favicon and touch icons -->
    <link rel="icon" type="image/png" href="<?php echo base_url() ?>assets/dist/img/ico/datamaule36x36.png?v=2"><!-- v1.71.1: tipo PNG real y ?v=2 para que el navegador lo vuelva a pedir -->
    <link rel="apple-touch-icon" type="image/png" href="<?php echo base_url() ?>assets/dist/img/ico/datamaule36x36.png?v=2">
    <link rel="apple-touch-icon" type="image/png" sizes="72x72" href="<?php echo base_url() ?>assets/dist/img/ico/datamaule36x36.png?v=2">
    <link rel="apple-touch-icon" type="image/png" sizes="114x114" href="<?php echo base_url() ?>assets/dist/img/ico/datamaule36x36.png?v=2">
    <link rel="apple-touch-icon" type="image/png" sizes="144x144" href="<?php echo base_url() ?>assets/dist/img/ico/datamaule36x36.png?v=2">

    <script>
        // Barra lateral contraída (preferencia guardada en este navegador): se marca antes de pintar para que no salte
        try { if (localStorage.getItem('restoWeb.lateralMini') === '1') document.documentElement.className += ' t-lateral-mini'; } catch (e) {}
    </script>
    <!-- ========== Css Files ========== -->
    <link href="<?php echo base_url() ?>assets/bootstrap/css/bootstrap.css" rel="stylesheet" type="text/css" />
    <link href="<?php echo base_url() ?>assets/dist/css/base.css" rel="stylesheet" type="text/css" />
    <link href="<?php echo base_url() ?>assets/plugins/toastr/toastr.min.css" rel="stylesheet" type="text/css" />
    <link href="<?php echo base_url() ?>assets/dist/css/component_ui.min.css" rel="stylesheet" type="text/css" />
    <link href="<?php echo base_url() ?>assets/dist/css/custom.css?v=2" rel="stylesheet" type="text/css" />
    <link href="<?php echo base_url() ?>assets/plugins/datatables/datatables.css" rel="stylesheet" type="text/css" />
    <link href="<?php echo base_url() ?>assets/plugins/datatables/responsive.dataTables.css" rel="stylesheet" type="text/css" />
    <link href="<?php echo base_url() ?>assets/plugins/sweetalert/sweetalert.css" rel="stylesheet" type="text/css" />
    <link href="<?php echo base_url() ?>/assets/plugins/select2/select2.css" rel="stylesheet" />
    <link href="<?php echo base_url() ?>/assets/plugins/date-range-picker/daterangepicker.css" rel="stylesheet" />
    <link href="<?php echo base_url() ?>assets/dist/css/theme.css?v=36" rel="stylesheet" type="text/css" />
    <link href="<?php echo base_url() ?>assets/dist/css/tema-f.css?v=11" rel="stylesheet" type="text/css" />
    <link id="restoTemaOscuro" href="<?php echo base_url() ?>assets/dist/css/tema-oscuro.css?v=9" rel="stylesheet" media="screen and (prefers-color-scheme: dark)">
    <link href="<?php echo base_url() ?>assets/dist/css/diseno-responsivo.css?v=3" rel="stylesheet" media="screen">
    <link href="<?php echo base_url() ?>assets/dist/css/tablas-responsivas.css?v=3" rel="stylesheet" media="screen">
    <script>
        (function () {
            var tema = document.documentElement.dataset.tema;
            var hoja = document.getElementById('restoTemaOscuro');
            var respaldo = setTimeout(quitarCubierta, 6000);
            function quitarCubierta() {
                clearTimeout(respaldo);
                document.documentElement.classList.add('resto-tema-sin-hoja');
            }
            hoja.addEventListener('error', quitarCubierta, { once: true });
            hoja.addEventListener('load', function () { clearTimeout(respaldo); }, { once: true });
            if (tema) hoja.media = tema === 'dark' ? 'screen' : 'not all';
        }());
    </script>
    <style>
        .container {
            width: 95% !important;
            max-width: 95% !important;
            padding-left: 15px !important;
            padding-right: 15px !important;
        }
        .content-header {
            margin: 0 auto 0px !important;
        }

        @media (max-width: 991px) {
            .container {
                width: auto !important;
                max-width: none !important;
                padding-left: 15px !important;
                padding-right: 15px !important;
            }
        }
    
            /* ===========================
           Toast flotante #appAlert
           =========================== */
        #appAlert.app-alert{
          position:fixed;
          top:14px;
          right:14px;
          z-index:2147483647;

          /* Layout */
          max-width:360px;
          padding:12px 40px 12px 12px;
          border:1px solid var(--bd, #e5e7eb);
          border-radius:10px;
          box-shadow:0 10px 28px rgba(0,0,0,.15);
          line-height:1.35;
          font-size:14px;

          /* Paleta por variables */
          --bg:#fff;          /* fondo por defecto */
          --fg:#111;          /* texto por defecto */
          --bd:#e5e7eb;       /* borde por defecto */
          background:var(--bg);
          color:var(--fg);

          display:none;       /* se muestra con fadeIn en tu JS */
        }

        /* Variantes de estado (solo cambian variables) */
        #appAlert.alert--success{ --bg:#1abc9c; --fg:#fff; --bd:#16a085; }
        #appAlert.alert--error  { --bg:#e74c3c; --fg:#fff; --bd:#c0392b; }

        /* Asegurar color en textos internos y el botón cerrar */
        #appAlert h4,
        #appAlert span,
        #appAlert .app-alert__close{ color:var(--fg); }

        /* Tipografía interna */
        #appAlert h4{ margin:0 0 4px; font-size:15px; font-weight:700; }

        /* Imagen e ícono opcionales */
        #appAlert .app-alert__img{
          width:32px; height:32px; border-radius:50%;
          object-fit:cover; margin-right:8px; vertical-align:top;
        }
        #appAlert i.fa{ margin-right:8px; font-size:18px; vertical-align:top; }

        /* Botón cerrar */
        #appAlert .app-alert__close{
          position:absolute; top:6px; right:8px;
          border:0; background:transparent; font-size:18px;
          cursor:pointer; line-height:1;
        }
        #appAlert .app-alert__close:hover{ opacity:.85; }

        /* Utilidades de posición que tu JS puede agregar opcionalmente */
        .kode-alert-top-right   { top:14px;  right:14px;  left:auto;  bottom:auto; transform:none; }
        .kode-alert-top-left    { top:14px;  left:14px;   right:auto; bottom:auto; transform:none; }
        .kode-alert-bottom-right{ bottom:14px; right:14px; top:auto; left:auto; transform:none; }
        .kode-alert-bottom-left { bottom:14px; left:14px;  top:auto;  right:auto; transform:none; }
        .kode-alert-top         { top:14px; left:50%; right:auto; bottom:auto; transform:translateX(-50%); }
        .kode-alert-bottom      { bottom:14px; left:50%; right:auto; top:auto; transform:translateX(-50%); }

        /* Responsive */
        @media (max-width:480px){
          #appAlert.app-alert{ left:12px; right:12px; max-width:none; }
        }
    </style>
    <style>

    /* /spiner/ */
    /* Fondo oscuro de pantalla completa */
    .loader-backdrop {
      position: fixed; inset: 0; z-index: 9999;
      background: rgba(0,0,0,.25);
      display: grid; place-items: center;
    }
    .loader-backdrop.hidden { display: none; }

    /* Caja opcional para texto */
    .loader-box {
      display: grid; gap: 12px; place-items: center;
      padding: 24px 28px; border-radius: 12px;
      background: rgba(30,30,30,.85); color: #fff;
      box-shadow: 0 10px 30px rgba(0,0,0,.4);
    }

    /* Spinner tipo “ring” (como la imagen) */
    .loader-spinner {
      width: 44px; height: 44px;
      border: 4px solid rgba(255,255,255,.25);
      border-top-color: #fff;
      border-radius: 50%;
      animation: spin 0.9s linear infinite;
    }
    @keyframes spin { to { transform: rotate(360deg); } }

    .loader-text { font: 14px/1.2 system-ui, -apple-system, Segoe UI, Roboto, sans-serif; opacity: .9; }


    /*fin spiner */

    /* Fix scrolling for dropdown menus */
    /* .navbar-top-links > .dropdown > .dropdown-menu {
      max-height: 80vh;
      overflow-y: auto;
      overflow-x: visible;
      position: relative;
      z-index: 1000;
    } */

    /* Scrollable nested dropdowns */
    .dropdown-menu .dropdown-menu {
      max-height: 70vh;
      overflow-y: auto;
      overflow-x: visible;
      position: absolute;
      z-index: 1001;
    }
    
    /* Ensure dropdown items don't clip their children */
    .dropdown-menu .dropdown {
      position: relative;
      overflow: visible;
    }

    /* Responsive adjustments for tablets */
    @media (max-width: 768px) {
      .navbar-top-links > .dropdown > .dropdown-menu {
        position: fixed !important;
        top: 56px;
        left: 10px !important;
        right: 10px !important;
        margin-top: 0;
        max-height: calc(100vh - 70px) !important;
        overflow-y: auto !important;
        overflow-x: hidden !important;
      }

      .navbar-top-links .dropdown-user {
        width: auto !important;
        min-width: 0 !important;
        box-sizing: border-box;
      }

      .navbar-top-links .dropdown-user::before {
        display: none;
      }

      .dropdown-menu .dropdown-menu {
        max-height: none;
        position: static !important;
        min-width: 100%;
        width: 100%;
        overflow: visible;
        border: 0;
        box-shadow: none;
        padding-left: 12px;
      }

      .dropdown-menu .dropdown:hover > .dropdown-menu {
        display: none !important;
      }

      .dropdown-menu .dropdown.open > .dropdown-menu {
        display: block !important;
      }
    }

    /* Responsive adjustments for small phones */
    @media (max-width: 480px) {
      .navbar-top-links > .dropdown > .dropdown-menu {
        top: 52px;
        left: 8px !important;
        right: 8px !important;
        max-height: calc(100vh - 64px) !important;
      }

      .navbar-top-links .dropdown-user {
        width: auto !important;
      }
    }

    /* Estilos para dropdowns anidados */
      .dropdown-menu .dropdown .dropdown-menu {
        display: none !important;
        position: fixed;
        left: auto;
        top: auto;
        margin: 0;
        min-width: 250px;
        z-index: 2000;
        background: white;
        border: 1px solid #ddd;
        box-shadow: 0 2px 10px rgba(0,0,0,0.15);
      }

    .dropdown-menu .dropdown:hover > .dropdown-menu {
      display: block !important;
    }

    .dropdown-menu .dropdown.open > .dropdown-menu {
      display: block !important;
    }

    .dropdown-menu .dropdown > a {
      position: relative;
      padding-right: 20px;
    }

    .dropdown-menu .dropdown > a::after {
      content: '›';
      position: absolute;
      right: 5px;
      font-size: 18px;
    }

    .navbar-top-links > .dropdown {
    position: relative;
    }

      @media (min-width: 769px) {
        .navbar-top-links > .dropdown > .dropdown-menu {
        position: absolute !important;
        top: 100%;
        right: 0;
        left: auto;
        margin-top: 0;
        max-height: none !important;
        overflow: visible !important;
        }
      }
</style>


  <div id="app-loader" class="loader-backdrop hidden" aria-live="polite" aria-busy="true">
    <div class="loader-box">
      <div class="loader-spinner" role="progressbar" aria-label="Cargando…"></div>
      <div class="loader-text" data-loader-text>Cargando…</div>
    </div>
  </div>
  
  <script>
      // Manejar dropdowns anidados dentro de menús
    document.addEventListener('DOMContentLoaded', function() {
      const nestedDropdowns = document.querySelectorAll('.dropdown-menu .dropdown > a.dropdown-toggle');

        function isMobileViewport() {
          return window.innerWidth <= 768;
        }

        function resetSubmenu(menu) {
          menu.style.top = '';
          menu.style.left = '';
        }
      
      nestedDropdowns.forEach(function(toggle) {
        toggle.addEventListener('click', function(e) {
          e.preventDefault();
          e.stopPropagation();
          
          const li = this.closest('.dropdown');
          const menu = li.querySelector('.dropdown-menu');
          
          if (menu) {
            const isOpen = li.classList.contains('open');
            // Cerrar otros dropdowns al mismo nivel
            const siblings = li.parentElement.querySelectorAll('.dropdown.open');
            siblings.forEach(function(sibling) {
              sibling.classList.remove('open');
            });
            // Toggle del actual
            if (!isOpen) {
              li.classList.add('open');
                if (!isMobileViewport()) {
                  posicionarSubmenu(li, menu);
                } else {
                  resetSubmenu(menu);
                }
            } else {
              li.classList.remove('open');
                resetSubmenu(menu);
            }
          }
        });
        
          if (!isMobileViewport()) {
            toggle.closest('.dropdown').addEventListener('mouseenter', function() {
              const parent = toggle.closest('.dropdown-menu');
              if (parent) {
                const siblings = parent.querySelectorAll('.dropdown.open');
                siblings.forEach(function(sibling) {
                  if (sibling !== this) {
                    sibling.classList.remove('open');
                  }
                }.bind(this));
              }
            });
          }
      });
      
      function posicionarSubmenu(parentLi, menu) {
        setTimeout(function() {
          const rect = parentLi.getBoundingClientRect();
          menu.style.top = rect.top + 'px';
          menu.style.left = (rect.right) + 'px';
        }, 0);
      }

        document.addEventListener('click', function(e) {
          if (!e.target.closest('.dropdown-menu')) {
            document.querySelectorAll('.dropdown-menu .dropdown.open').forEach(function(item) {
              item.classList.remove('open');
              const menu = item.querySelector('.dropdown-menu');
              if (menu) {
                resetSubmenu(menu);
              }
            });
          }
        });

        window.addEventListener('resize', function() {
          if (isMobileViewport()) {
            document.querySelectorAll('.dropdown-menu .dropdown .dropdown-menu').forEach(function(menu) {
              resetSubmenu(menu);
            });
          }
        });
    });
  </script>
</head>

<body>
    <!-- Aviso de carga entre secciones: visible desde el inicio, menuFooter lo oculta al terminar de cargar -->
    <div id="page-loader" class="page-loader" role="status" aria-live="polite">
        <div class="page-loader-box">
            <div class="page-loader-spinner"></div>
            <div class="page-loader-text">Cargando…</div>
        </div>
    </div>
    <?php
    // Qué módulos ve este rol: misma regla que el control del servidor (helpers/permisos_web_helper.php)
    $this->load->helper('permisos_web');
    $GLOBALS['__menuCI'] = $this;

    if (!function_exists('menu_visible')) {
        function menu_visible($nombreVb)
        {
            return permiso_web($GLOBALS['__menuCI'], $nombreVb);
        }
    }
    ?>
    <div class="wrapper resto-layout">
        <!-- main header -->
        <header class="main-header">
        <?php if (!empty($modo_garzon)) : /* v1.77.0: equipo de garzones: sin menú (la barra va arriba del contenido) */ ?>
        <?php else : ?>
            <!-- top navigation -->
            <nav class="navbar top-nav">
                <div class="container">
                    <button type="button" class="t-menu-movil-boton" id="btnMenuMovil" aria-controls="navbar-menu" aria-expanded="false">
                        <i class="fa fa-bars" aria-hidden="true"></i> Menú
                    </button>
                    <div class="navbar-header hidden-xs" id="contenedorLogo">
                        <a class="navbar-brand"> <img src="<?php echo base_url() ?>assets/dist/img/19.png" id="logoHeader"></a>

                    </div>
                    <!-- Start Atribute Navigation -->
                    <div class="attr-nav">


                        <ul>
                            <!--	<li class="search"><a href="#"><i class="ti-search"></i></a></li>
                            <li class="side-menu"><a href="#"><i class="ti-align-left"></i></a></li>-->

                        </ul>

                    </div>

                    <!-- End Atribute Navigation -->
                    <!-- /.navbar-header -->
                    <ul class="nav navbar-top-links navbar-right">




                        <!--	<li class="dropdown">
                            <a class="dropdown-toggle" data-toggle="dropdown" href="#">
                                <i class="dropdowm-icon ti-flag-alt"></i>
                                <span class="label label-danger">9</span>
                            </a>
                            <ul class="dropdown-menu dropdown-tasks">
                                <li class="rad-dropmenu-header"><a href="#">Your Task</a></li>
                                <li>
                                    <a href="#">
                                        <div>
                                            <p>
                                                <strong>Task 1</strong>
                                                <span class="pull-right sm-text">40% Complete</span>
                                            </p>
                                            <div class="progress progress-striped active">
                                                <div class="progress-bar progress-bar-success" role="progressbar" aria-valuenow="40" aria-valuemin="0" aria-valuemax="100" style="width: 40%">
                                                    <span class="sr-only">40% Complete (success)</span>
                                                </div>
                                            </div>
                                        </div>
                                    </a>
                                </li>
                                <li>
                                    <a href="#">
                                        <div>
                                            <p>
                                                <strong>Task 2</strong>
                                                <span class="pull-right sm-text">20% Complete</span>
                                            </p>
                                            <div class="progress progress-striped active">
                                                <div class="progress-bar progress-bar-info" role="progressbar" aria-valuenow="20" aria-valuemin="0" aria-valuemax="100" style="width: 20%">
                                                    <span class="sr-only">20% Complete</span>
                                                </div>
                                            </div>
                                        </div>
                                    </a>
                                </li>
                                <li>
                                    <a href="#">
                                        <div>
                                            <p>
                                                <strong>Task 3</strong>
                                                <span class="pull-right sm-text">60% Complete</span>
                                            </p>
                                            <div class="progress progress-striped active">
                                                <div class="progress-bar progress-bar-warning" role="progressbar" aria-valuenow="60" aria-valuemin="0" aria-valuemax="100" style="width: 60%">
                                                    <span class="sr-only">60% Complete (warning)</span>
                                                </div>
                                            </div>
                                        </div>
                                    </a>
                                </li>
                                <li>
                                    <a href="#">
                                        <div>
                                            <p>
                                                <strong>Task 4</strong>
                                                <span class="pull-right sm-text">80% Complete</span>
                                            </p>
                                            <div class="progress progress-striped active">
                                                <div class="progress-bar progress-bar-danger" role="progressbar" aria-valuenow="80" aria-valuemin="0" aria-valuemax="100" style="width: 80%">
                                                    <span class="sr-only">80% Complete (danger)</span>
                                                </div>
                                            </div>
                                        </div>
                                    </a>
                                </li>
                                <li class="rad-dropmenu-footer"><a href="#">See All Tasks</a></li>
                            </ul>

                        </li>-->

                        <li class="dropdown">
                            <?php
                            // Usuario y rol al pie de la barra lateral (escritorio), junto al engranaje de configuración
                            $__nombreUsuarioPie = trim((string)$this->session->userdata('nombre_usuario'));
                            $__nombreRolPie = nombre_rol_web($this);
                            // 05-12-2026 (multisucursal): sucursal de trabajo (de la intranet). Solo con más de una sucursal en
                            // la base; un error aquí nunca deja la página sin menú (helpers/sucursal_empresa_helper.php).
                            $__sucMenu = null;
                            try {
                                $this->load->helper(array('tenant', 'sucursal_empresa'));
                                $__ciSuc = get_instance();
                                $__dbSuc = get_tenant_db($__ciSuc);
                                $__debugSuc = $__dbSuc->db_debug;
                                $__dbSuc->db_debug = FALSE;
                                if (es_multisucursal($__dbSuc)) {
                                    $__idSucMenu = sucursal_trabajo($__dbSuc);
                                    $__sucMenu = array(
                                        'id' => $__idSucMenu,
                                        'nombre' => $__idSucMenu > 0 ? nombre_sucursal_base($__dbSuc, $__idSucMenu) : ((int)$this->session->userdata('id_sucursal_trabajo') < 0 ? 'Todas las sucursales' : ''),
                                        'caja' => isset(sucursales_base($__dbSuc)[sucursal_caja_abierta($__dbSuc, (int)$this->session->userdata('id_usuario'))]),
                                        'elegida' => (int)$this->session->userdata('id_sucursal_trabajo'),
                                        'lista' => sucursales_elegibles($__dbSuc),   // todas, o las asignadas al usuario
                                        'puede' => puede_elegir_sucursal($__dbSuc),
                                        'todas' => puede_ver_todas_sucursales($__dbSuc),
                                    );
                                    // v1.70.6 (pedido del usuario: "no me indica si cambié de sucursal"): el pie y el menú muestran la
                                    // sucursal que se ve en reportes, bodegas y compras (sucursal_reporte), no la de la caja abierta;
                                    // la de la caja va aparte cuando es otra.
                                    $__idVista = sucursal_reporte($__dbSuc);
                                    $__sucMenu['nombre_vista'] = $__idVista > 0 ? nombre_sucursal_base($__dbSuc, $__idVista) : 'Todas las sucursales';
                                    $__sucMenu['id_vista'] = (int)$__idVista;
                                    $__idCajaSuc = sucursal_caja_abierta($__dbSuc, (int)$this->session->userdata('id_usuario'));
                                    $__sucMenu['id_caja'] = (int)$__idCajaSuc;
                                    $__sucMenu['nombre_caja'] = $__sucMenu['caja'] && $__idCajaSuc !== $__idVista ? nombre_sucursal_base($__dbSuc, $__idCajaSuc) : '';
                                    $__idSesSuc = (int)$this->session->userdata('id_sucursal');
                                    $__sucMenu['nombre_mia'] = $__sucMenu['caja'] ? nombre_sucursal_base($__dbSuc, $__idCajaSuc)
                                        : (isset(sucursales_base($__dbSuc)[$__idSesSuc]) ? nombre_sucursal_base($__dbSuc, $__idSesSuc) : '');
                                }
                                $__dbSuc->db_debug = $__debugSuc;
                            } catch (Throwable $__e) {
                                $__sucMenu = null;
                            }
                            ?>
                            <a class="dropdown-toggle" data-toggle="dropdown" href="#" title="Configuración">
                                <i class="dropdowm-icon ti-settings"></i>
                                <span class="t-usuario-pie">
                                    <b><?php echo htmlspecialchars($__nombreUsuarioPie, ENT_QUOTES, 'UTF-8') ?></b>
                                    <?php if ($__nombreRolPie !== '') : ?><small><?php echo htmlspecialchars($__nombreRolPie, ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?>
                                    <?php if ($__sucMenu && $__sucMenu['nombre_vista'] !== '') : ?><small class="t-sucursal-pie" title="Sucursal que ves en reportes, bodegas y compras"><i class="fa fa-map-marker" aria-hidden="true"></i> <?php echo htmlspecialchars($__sucMenu['nombre_vista'], ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?>
                                    <?php if ($__sucMenu && $__sucMenu['nombre_caja'] !== '') : ?><small class="t-sucursal-pie" title="Tu caja abierta trabaja con esta sucursal"><i class="fa fa-desktop" aria-hidden="true"></i> Caja: <?php echo htmlspecialchars($__sucMenu['nombre_caja'], ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?>
                                </span>
                            </a>
                            <ul class="dropdown-menu dropdown-user">
                                <?php // v1.70.1 (pedido del usuario): Cambiar empresa en este menú, solo el superusuario (rol 1); la ventana está más abajo
                                // v1.95.0 (pedido del usuario: "eso sácalo de ahí, que mejor salga en el cambio de empresa"): la sucursal se
                                // elige en la misma ventana, debajo de la empresa. Quien no es superusuario pero puede elegir sucursal ve
                                // "Cambiar sucursal" (la misma ventana, solo con su empresa).
                                $__ceSuper = !RESTO_MODO_LOCAL && es_superusuario($this);   /* v1.80.0: rol 1 de la intranet */
                                $__ceSucursal = $__sucMenu && $__sucMenu['puede'];
                                if ($__ceSuper || $__ceSucursal) : ?>
                                    <li><a href="#" id="btnCambiarEmpresa" data-toggle="modal" data-target="#modalCambioClienteSucursal"<?php if ($__sucMenu && $__sucMenu['caja']) : ?> title="Con tu caja abierta, la Caja trabaja con la sucursal de la caja; la sucursal elegida rige los reportes"<?php endif; ?>><i class="fa fa-exchange" aria-hidden="true"></i><span class="t-menu-texto"><?php echo $__ceSuper ? 'Cambiar empresa' : 'Cambiar sucursal' ?></span></a></li>
                                <?php endif; ?>
                                <?php if ($this->session->userdata('id_rol') == 1 && menu_visible('Configuraciones')) : ?>
                                    <li class="active"><a href="<?php echo base_url() ?>index.php/Configuraciones"><i class="fa fa-cog" aria-hidden="true"></i>Configuraciones</a></li>
                                <?php endif; ?>
                                <?php // v1.70.5: apariencia es un botón que abre su ventana. v1.95.0: la sucursal salió de aquí (va en Cambiar empresa) ?>
                                <li id="restoOpcionApariencia" hidden><a href="#" data-toggle="modal" data-target="#modalApariencia"><i class="fa fa-adjust" aria-hidden="true"></i><span class="t-menu-texto">Apariencia</span><small class="t-menu-valor" id="restoAparienciaValor"></small></a></li>
                                <li><a href="<?php echo base_url() ?>index.php/Login/logout_ci"><i class="fa fa-power-off" aria-hidden="true"></i>Cerrar sesión</a></li>
                            </ul>
                            <style>
                                /* v1.70.4 (pedido del usuario: "darle un poco más de diseño"): ventana Cambiar empresa; v1.70.5: también Sucursal y Apariencia */
                                .ce-modal .modal-dialog { width: min(520px, calc(100vw - 24px)); margin-top: 8vh; }
                                .ce-modal .modal-content { border: 0; border-radius: 16px; overflow: hidden; box-shadow: var(--t-sombra-alta, 0 12px 32px rgba(0,0,0,.18)); }
                                .ce-cab { display: flex; align-items: center; gap: 14px; padding: 18px 20px; border-bottom: 1px solid var(--t-borde, #eadfd2); }
                                .ce-cab-icono { flex: 0 0 44px; height: 44px; border-radius: 12px; display: grid; place-items: center; font-size: 19px;
                                    background: var(--t-primario-suave, #fbeee8); color: var(--t-primario, #b4432e); }
                                .ce-cab h4 { margin: 0; font-size: 18px; font-weight: 700; color: var(--t-texto-fuerte, #2a1d17); }
                                .ce-cab p { margin: 2px 0 0; font-size: 13px; color: var(--t-texto-suave, #7a6a5e); }
                                .ce-cab .close { margin-left: auto; align-self: flex-start; font-size: 24px; opacity: .45; }
                                .ce-cuerpo { padding: 18px 20px 6px; }
                                .ce-etiqueta { display: block; margin: 0 0 8px; font-size: 11px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--t-texto-suave, #7a6a5e); }
                                .ce-actual { display: flex; align-items: center; gap: 12px; padding: 12px 14px; margin-bottom: 18px; border-radius: 12px;
                                    background: var(--t-fondo-alt, #fbf8f3); border: 1px solid var(--t-borde, #eadfd2); }
                                .ce-actual .ce-avatar { background: var(--t-marino, #3a2a22); color: #fff; }
                                .ce-actual b { display: block; font-size: 14px; color: var(--t-texto-fuerte, #2a1d17); }
                                .ce-actual small { color: var(--t-texto-suave, #7a6a5e); }
                                .ce-insignia { margin-left: auto; padding: 3px 9px; border-radius: 999px; font-size: 11px; font-weight: 700;
                                    background: var(--t-primario-suave, #fbeee8); color: var(--t-primario, #b4432e); white-space: nowrap; }
                                .ce-avatar { flex: 0 0 38px; height: 38px; border-radius: 10px; display: grid; place-items: center; font-size: 13px; font-weight: 700;
                                    background: var(--t-tinte-2, #f5efe6); color: var(--t-texto, #3a2a22); letter-spacing: .02em; }
                                .ce-buscar { position: relative; margin-bottom: 10px; }
                                .ce-buscar i { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--t-texto-tenue, #a89a8c); }
                                .ce-buscar input { padding-left: 34px; height: 38px; border-radius: 10px; }
                                .ce-lista { max-height: 290px; overflow-y: auto; margin: 0 -4px; padding: 0 4px 4px; }
                                .ce-empresa { display: flex; align-items: center; gap: 12px; width: 100%; margin-bottom: 8px; padding: 10px 12px; text-align: left;
                                    border: 1px solid var(--t-borde, #eadfd2); border-radius: 12px; background: var(--t-superficie, #fff); color: inherit;
                                    transition: border-color .15s, background .15s, box-shadow .15s; }
                                .ce-empresa:hover { border-color: var(--t-primario-borde, #efd2c6); background: var(--t-fondo-alt, #fbf8f3); }
                                .ce-empresa:focus-visible { outline: 2px solid var(--t-primario, #b4432e); outline-offset: 1px; }
                                .ce-empresa .ce-textos { min-width: 0; flex: 1; }
                                .ce-empresa b { display: block; font-size: 14px; color: var(--t-texto-fuerte, #2a1d17); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
                                .ce-empresa small { display: block; color: var(--t-texto-suave, #7a6a5e); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
                                .ce-empresa .ce-marca { flex: 0 0 22px; height: 22px; border-radius: 50%; border: 2px solid var(--t-borde, #eadfd2); display: grid; place-items: center;
                                    color: transparent; font-size: 11px; transition: all .15s; }
                                .ce-empresa[aria-checked="true"] { border-color: var(--t-primario, #b4432e); background: var(--t-primario-suave, #fbeee8);
                                    box-shadow: 0 0 0 3px color-mix(in srgb, var(--t-primario, #b4432e) 14%, transparent); }
                                .ce-empresa[aria-checked="true"] .ce-avatar { background: var(--t-primario, #b4432e); color: #fff; }
                                .ce-empresa[aria-checked="true"] .ce-marca { background: var(--t-primario, #b4432e); border-color: var(--t-primario, #b4432e); color: #fff; }
                                .ce-estado { display: flex; flex-direction: column; align-items: center; gap: 8px; padding: 26px 12px; text-align: center;
                                    border: 1px dashed var(--t-borde, #eadfd2); border-radius: 12px; color: var(--t-texto-suave, #7a6a5e); font-size: 13px; }
                                .ce-estado > i { font-size: 26px; color: var(--t-texto-tenue, #a89a8c); }
                                .ce-estado.ce-error { border-style: solid; border-color: color-mix(in srgb, var(--t-peligro, #c9372c) 30%, transparent);
                                    background: color-mix(in srgb, var(--t-peligro, #c9372c) 7%, transparent); color: var(--t-peligro, #c9372c); }
                                .ce-estado.ce-error > i { color: var(--t-peligro, #c9372c); }
                                .ce-nota { display: flex; gap: 8px; margin: 12px 0 10px; font-size: 12px; color: var(--t-texto-tenue, #a89a8c); }
                                .ce-nota i { margin-top: 2px; }
                                .ce-pie { display: flex; justify-content: flex-end; gap: 8px; padding: 14px 20px; border-top: 1px solid var(--t-borde, #eadfd2); background: var(--t-fondo-alt, #fbf8f3); }
                                .ce-pie .btn { height: 38px; padding: 0 18px; border-radius: 10px; font-weight: 600; }
                                .ce-pie .ce-ir { background: var(--t-primario, #b4432e); border-color: var(--t-primario, #b4432e); color: #fff; }
                                .ce-pie .ce-ir:hover, .ce-pie .ce-ir:focus { background: var(--t-primario-osc, #933524); border-color: var(--t-primario-osc, #933524); color: #fff; }
                                .ce-pie .ce-ir[disabled] { opacity: .45; }
                                /* v1.70.5: ventanas de sucursal y apariencia (mismo diseño que Cambiar empresa) y filas del menú */
                                .ce-aviso { display: flex; gap: 10px; margin-bottom: 16px; padding: 10px 12px; border-radius: 10px; font-size: 12.5px;
                                    background: var(--t-aviso-fondo, #fff4df); border: 1px solid var(--t-aviso-borde, #f3ddb4); color: var(--t-aviso, #a66c25); }
                                .ce-aviso i { margin-top: 2px; }
                                .ce-temas { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; }
                                .ce-tema { display: flex; flex-direction: column; gap: 8px; padding: 10px; text-align: left; border: 1px solid var(--t-borde, #eadfd2);
                                    border-radius: 12px; background: var(--t-superficie, #fff); color: inherit; transition: border-color .15s, background .15s, box-shadow .15s; }
                                .ce-tema:hover { border-color: var(--t-primario-borde, #efd2c6); }
                                .ce-tema:focus-visible { outline: 2px solid var(--t-primario, #b4432e); outline-offset: 1px; }
                                .ce-tema[aria-checked="true"] { border-color: var(--t-primario, #b4432e); background: var(--t-primario-suave, #fbeee8);
                                    box-shadow: 0 0 0 3px color-mix(in srgb, var(--t-primario, #b4432e) 14%, transparent); }
                                .ce-tema b { display: flex; align-items: center; gap: 6px; font-size: 13px; color: var(--t-texto-fuerte, #2a1d17); }
                                .ce-tema b .fa-check { margin-left: auto; color: var(--t-primario, #b4432e); visibility: hidden; }
                                .ce-tema[aria-checked="true"] b .fa-check { visibility: visible; }
                                .ce-tema small { color: var(--t-texto-suave, #7a6a5e); font-size: 11.5px; min-height: 1.3em; }
                                /* Muestra de cada tema: barra lateral, encabezado y dos tarjetas */
                                .ce-muestra { position: relative; height: 70px; border-radius: 8px; overflow: hidden; display: grid; grid-template-columns: 22% 1fr; border: 1px solid rgba(0,0,0,.08); }
                                .ce-muestra::before { content: ""; background: #3a2a22; }
                                .ce-muestra > span { display: flex; flex-direction: column; gap: 5px; padding: 7px; }
                                .ce-muestra > span > i { display: block; height: 8px; border-radius: 3px; }
                                .ce-muestra > span > i:first-child { width: 60%; }
                                .ce-muestra > span > i + i { height: 18px; }
                                .ce-muestra.claro > span { background: #f6f1e8; } .ce-muestra.claro > span > i { background: #fff; box-shadow: 0 0 0 1px #eadfd2; }
                                .ce-muestra.claro > span > i:first-child { background: #b4432e; box-shadow: none; }
                                .ce-muestra.oscuro::before { background: #14110f; } .ce-muestra.oscuro > span { background: #1d1916; }
                                .ce-muestra.oscuro > span > i { background: #2a2420; } .ce-muestra.oscuro > span > i:first-child { background: #e3b04b; }
                                .ce-muestra.sistema > span { background: linear-gradient(135deg, #f6f1e8 50%, #1d1916 50%); }
                                .ce-muestra.sistema > span > i { background: linear-gradient(135deg, #fff 50%, #2a2420 50%); }
                                .ce-muestra.sistema > span > i:first-child { background: linear-gradient(135deg, #b4432e 50%, #e3b04b 50%); }
                                @media (max-width: 480px) { .ce-temas { grid-template-columns: 1fr; } .ce-tema { flex-direction: row; align-items: center; } .ce-muestra { flex: 0 0 90px; height: 56px; } .ce-tema > div { flex: 1; } }
                                /* v1.95.0: empresa y sucursal en dos listas */
                                .ce-select { height: 42px; border-radius: 10px; margin-bottom: 14px; font-weight: 600; }
                                .ce-estado-linea { display: flex; gap: 8px; align-items: center; margin: -6px 0 12px; padding: 9px 12px; border-radius: 10px; font-size: 12.5px;
                                    background: var(--t-fondo-alt, #fbf8f3); border: 1px solid var(--t-borde, #eadfd2); color: var(--t-texto-suave, #7a6a5e); }
                                .ce-estado-linea.ce-error { border-color: color-mix(in srgb, var(--t-peligro, #c9372c) 30%, transparent);
                                    background: color-mix(in srgb, var(--t-peligro, #c9372c) 7%, transparent); color: var(--t-peligro, #c9372c); }
                                .ce-modal [hidden] { display: none !important; }   /* un aviso oculto no se ve aunque su estilo diga flex */
                            </style>
                            <?php // v1.70.5 (pedido del usuario): apariencia en una ventana con una muestra de cada tema; se aplica al tocarla ?>
                            <div class="modal fade ce-modal" id="modalApariencia" tabindex="-1" role="dialog" aria-labelledby="apTitulo">
                                <div class="modal-dialog" role="document">
                                    <div class="modal-content">
                                        <div class="ce-cab">
                                            <div class="ce-cab-icono" aria-hidden="true"><i class="fa fa-adjust"></i></div>
                                            <div>
                                                <h4 id="apTitulo">Apariencia</h4>
                                                <p>Cómo se ve el sistema en este navegador</p>
                                            </div>
                                            <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                                        </div>
                                        <div class="ce-cuerpo">
                                            <?php // La lista sigue existiendo (oculta): guarda el tema elegido y avisa a los gráficos (js.php) con su "change" ?>
                                            <select id="restoApariencia" hidden aria-hidden="true" tabindex="-1">
                                                <option value="system">Tema del dispositivo</option>
                                                <option value="light">Modo claro</option>
                                                <option value="dark">Modo oscuro</option>
                                            </select>
                                            <div class="ce-temas" role="radiogroup" aria-label="Tema">
                                                <button type="button" class="ce-tema" role="radio" aria-checked="false" data-tema="light"><span class="ce-muestra claro" aria-hidden="true"><span><i></i><i></i></span></span><div><b><i class="fa fa-sun-o" aria-hidden="true"></i> Claro<i class="fa fa-check" aria-hidden="true"></i></b><small>Fondo claro</small></div></button>
                                                <button type="button" class="ce-tema" role="radio" aria-checked="false" data-tema="dark"><span class="ce-muestra oscuro" aria-hidden="true"><span><i></i><i></i></span></span><div><b><i class="fa fa-moon-o" aria-hidden="true"></i> Oscuro<i class="fa fa-check" aria-hidden="true"></i></b><small>Descansa la vista</small></div></button>
                                                <button type="button" class="ce-tema" role="radio" aria-checked="false" data-tema="system"><span class="ce-muestra sistema" aria-hidden="true"><span><i></i><i></i></span></span><div><b><i class="fa fa-desktop" aria-hidden="true"></i> Dispositivo<i class="fa fa-check" aria-hidden="true"></i></b><small id="apSistema">Igual que el equipo</small></div></button>
                                            </div>
                                            <div class="ce-nota"><i class="fa fa-info-circle" aria-hidden="true"></i><span>Se aplica al instante y queda guardado en este navegador (vale para todas sus pestañas).</span></div>
                                        </div>
                                        <div class="ce-pie">
                                            <button type="button" class="btn ce-ir" data-dismiss="modal"><i class="fa fa-check"></i> Listo</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php /* v1.70.0 (pedido del usuario): cambio de empresa, solo el superusuario (rol 1). La lista la da la
                                intranet (Login/empresasCambio) al abrirla.
                                v1.95.0 (pedido del usuario: "que las empresas estén en un select, porque si son varias ocuparán mucho
                                espacio, y dependiendo de la empresa, abajo en otro select salen las sucursales"): dos listas. Las
                                sucursales de esta empresa vienen en la página; las de otra, de Login/sucursalesEmpresa. Misma empresa y
                                otra sucursal = SucursalTrabajo/elegir; otra empresa = Login/relogin con la sucursal elegida. */
                            if ($__ceSuper || $__ceSucursal) : ?>
                            <?php
                                $__nomActual = trim((string)$this->session->userdata('nombre_cliente'));
                                $__ceSucs = array();
                                if ($__ceSucursal) {
                                    foreach ($__sucMenu['lista'] as $__idS => $__nomS) {
                                        $__ceSucs[] = array('id' => (int)$__idS, 'nombre' => (string)$__nomS,
                                            'caja' => $__sucMenu['caja'] && (int)$__idS === $__sucMenu['id_caja']);
                                    }
                                }
                                $__ceSucActual = $__sucMenu ? (int)$__sucMenu['id_vista'] : 0;
                                // v1.96.0 (mismo RUT, una base por sucursal): el superusuario también ve las sucursales de esta empresa
                                // que están en otra base. Elegir una vuelve a entrar (Login/relogin) en la base de esa sucursal.
                                $__ceOtras = $__ceSuper ? (array)$this->session->userdata('sucursales_otra_base') : array();
                                if ($__ceOtras) {
                                    if (!$__ceSucs) {
                                        try {
                                            $this->load->helper(array('tenant', 'sucursal_empresa'));
                                            $__ceBase = sucursales_base(get_tenant_db(get_instance()));
                                        } catch (Throwable $e) { $__ceBase = array(); }
                                        $__idSesCe = (int)$this->session->userdata('id_sucursal');
                                        foreach ($__ceBase as $__idS => $__nomS) {
                                            if ($__idS === $__idSesCe || count($__ceBase) === 1) {
                                                $__ceSucs[] = array('id' => (int)$__idS, 'nombre' => (string)$__nomS, 'caja' => false);
                                                $__ceSucActual = (int)$__idS;
                                                break;
                                            }
                                        }
                                    }
                                    $__ceIds = array_column($__ceSucs, 'id');
                                    if ($__ceSucs) foreach ($__ceOtras as $__o) {
                                        if (!in_array((int)$__o['id'], $__ceIds, true)) $__ceSucs[] = array('id' => (int)$__o['id'], 'nombre' => (string)$__o['nombre'], 'caja' => false, 'otra_base' => true);
                                    }
                                }
                            ?>
                            <div class="modal fade ce-modal" id="modalCambioClienteSucursal" tabindex="-1" role="dialog" aria-labelledby="ceTitulo">
                                <div class="modal-dialog" role="document">
                                    <div class="modal-content">
                                        <form action="<?php echo base_url() ?>index.php/Login/relogin" method="post" id="formCambioEmpresa"
                                            data-super="<?php echo $__ceSuper ? '1' : '0' ?>" data-id-actual="<?php echo (int)$this->session->userdata('id_cliente') ?>"
                                            data-sucursal-actual="<?php echo $__ceSucActual ?>"
                                            data-todas="<?php echo ($__sucMenu && !empty($__sucMenu['todas']) && count($__ceSucs) > 1) ? '1' : '0' ?>">
                                            <input type="hidden" name="username" value="<?php echo htmlspecialchars((string)$this->session->userdata('correo_acceso'), ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="empresa" id="ceEmpresa" value="">
                                            <input type="hidden" name="sucursal" id="ceSucursalForm" value="">
                                            <script type="application/json" id="ceSucursalesActual"><?php echo json_encode($__ceSucs, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
                                            <div class="ce-cab">
                                                <div class="ce-cab-icono" aria-hidden="true"><i class="fa fa-exchange"></i></div>
                                                <div>
                                                    <h4 id="ceTitulo"><?php echo $__ceSuper ? 'Cambiar empresa' : 'Cambiar sucursal' ?></h4>
                                                    <p><?php echo $__ceSuper ? 'Entra a otra empresa o sucursal sin cerrar sesión' : 'Lo que ves en reportes, bodegas y compras' ?></p>
                                                </div>
                                                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                                            </div>
                                            <div class="ce-cuerpo">
                                                <span class="ce-etiqueta">Estás en</span>
                                                <div class="ce-actual">
                                                    <span class="ce-avatar" id="ceAvatarActual" aria-hidden="true"></span>
                                                    <div style="min-width:0">
                                                        <b><?php echo htmlspecialchars($__nomActual !== '' ? $__nomActual : 'Empresa actual', ENT_QUOTES, 'UTF-8') ?></b>
                                                        <small><?php echo $__sucMenu ? '<i class="fa fa-map-marker" aria-hidden="true"></i> ' . htmlspecialchars($__sucMenu['nombre_vista'], ENT_QUOTES, 'UTF-8') : 'Empresa actual' ?></small>
                                                    </div>
                                                    <span class="ce-insignia"><i class="fa fa-map-marker"></i> Aquí</span>
                                                </div>
                                                <?php if ($__sucMenu && $__sucMenu['caja']) : ?>
                                                    <div class="ce-aviso"><i class="fa fa-info-circle" aria-hidden="true"></i><span>Tienes tu caja abierta: la Caja sigue trabajando con la sucursal de la caja. La sucursal que elijas rige los reportes, bodegas y compras.</span></div>
                                                <?php endif; ?>
                                                <label class="ce-etiqueta" for="ceSelEmpresa">Empresa</label>
                                                <select class="form-control ce-select" id="ceSelEmpresa"<?php echo $__ceSuper ? '' : ' disabled' ?>>
                                                    <option value="<?php echo (int)$this->session->userdata('id_cliente') ?>"><?php echo htmlspecialchars($__nomActual !== '' ? $__nomActual : 'Empresa actual', ENT_QUOTES, 'UTF-8') ?> (actual)</option>
                                                </select>
                                                <label class="ce-etiqueta" for="ceSelSucursal">Sucursal</label>
                                                <select class="form-control ce-select" id="ceSelSucursal"></select>
                                                <div class="ce-estado-linea" id="ceEstado" hidden></div>
                                                <div class="ce-nota"><i class="fa fa-info-circle" aria-hidden="true"></i><span><?php echo $__ceSuper
                                                    ? 'Salen las empresas donde este correo tiene acceso web a DataRestoWeb en la intranet. Al cambiar de empresa vuelves al Dashboard. Cada caja trabaja siempre con su propia sucursal (la de Control de cajas).'
                                                    : 'Cada caja trabaja siempre con su propia sucursal (la de Control de cajas). Esto solo cambia lo que ves.' ?></span></div>
                                                <?php if (!empty($__ceOtras)) : ?>
                                                    <div class="ce-nota"><i class="fa fa-database" aria-hidden="true"></i><span>Una sucursal con «(otra base de datos)» es de esta misma empresa pero trabaja en su propia base: al elegirla vuelves a entrar en esa base (como al cambiar de empresa).</span></div>
                                                <?php endif; ?>
                                            </div>
                                            <div class="ce-pie">
                                                <button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
                                                <button type="submit" class="btn ce-ir" id="ceCambiar" disabled><i class="fa fa-check"></i> Cambiar</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>




















                            <!-- /.dropdown-user -->
                        </li> <!-- /.dropdown -->
                    </ul> <!-- /.navbar-top-links -->
                </div> <!-- /. container -->
            </nav> <!-- /. top navigation -->
            <!--  main navigation -->
            <nav class="navbar navbar-default navbar-mobile navbar-sticky bootsnav">
                <!-- Start Top Search -->
                <div class="top-search">
                    <div class="container">
                        <div class="input-group">
                            <span class="input-group-addon"><i class="ti-search"></i></span>
                            <input type="text" class="form-control" placeholder="Search">
                            <span class="input-group-addon close-search"><i class="ti-close"></i></span>
                        </div>
                    </div>
                </div>
                <div class="container">
                    <div class="t-menu-movil-fondo" id="fondoMenuMovil" aria-hidden="true"></div>
                    <div class="collapse navbar-collapse" id="navbar-menu">
                        <div class="t-menu-movil-cabecera">
                            <b id="tituloMenuMovil">Menú</b>
                            <button type="button" class="t-menu-movil-boton" id="cerrarMenuMovil" aria-label="Cerrar menú">
                                <i class="fa fa-times" aria-hidden="true"></i>
                            </button>
                        </div>
                        <!-- Contraer / mostrar la barra lateral (solo escritorio, ver menuFooter.php) -->
                        <button type="button" class="t-lateral-toggle" id="btnLateral" title="Ocultar menú" aria-expanded="true">
                            <i class="fa fa-angle-double-left"></i><span>Ocultar menú</span>
                        </button>
                        <?php
                        $__showDashboard = menu_visible('Dashboard');
                        $__showCaja = menu_visible('Caja');
                        // v1.79.0: Garzones (PIN de garzón en este mismo equipo, sin cerrar la sesión): con el módulo encendido
                        // v1.79.2 se ocultó; v1.83.0 (pedido del usuario) vuelve a estar a la vista
                        $__showModoGarzon = false;
                        if (menu_visible('Garzon')) {
                            $this->load->helper(array('garzones', 'tenant'));
                            try { $__dbGz = get_tenant_db($this); $__showModoGarzon = garzon_columnas($__dbGz) && garzon_config($__dbGz)['activo']; } catch (Throwable $e) { $__showModoGarzon = false; }
                        }
                        // v1.29.0: cocina y reservas, con permiso Y encendidas en Configuraciones
                        $__showCocina = menu_visible('Cocina') && opcion_config_activa(get_instance(), 'usar_cocina_web');
                        $__showReservas = menu_visible('Reservas') && opcion_config_activa(get_instance(), 'usar_reservas_web');

                        $__showEntradaBodega = menu_visible('EntradaBodega');
                        $__showSalidaBodega = menu_visible('SalidaBodega');
                        $__showCompras = menu_visible('Compras');
                        $__showInventario = menu_visible('Inventario');
                        // 05-12-2026 (multisucursal): traspasos entre bodegas, solo con más de una sucursal
                        $__showTraspasoBodega = !empty($__sucMenu) && menu_visible('TraspasoBodega');
                        $__showProcesosComprasInv = $__showEntradaBodega || $__showSalidaBodega || $__showCompras || $__showInventario || $__showTraspasoBodega;
                        $__showBodega = $__showProcesosComprasInv;   // 11-11-2026: grupo Bodega en la raíz (antes Procesos > Compras e Inventario)

                        $__showListaDePrecios = menu_visible('ListaDePrecios');
                        $__showCliente = menu_visible('Cliente');
                        $__showProveedor = menu_visible('Proveedor');

                        $__showAgregados = menu_visible('Agregados');
                        $__showCategoriasAgregados = menu_visible('CategoriasAgregados');   // v1.35.0
                        $__showBodegas = menu_visible('Bodegas');
                        $__showCanalDeventa = false && menu_visible('CanalDeventa');   // v1.75.0: oculto (quitar 'false &&' para que vuelva)
                        $__showCentroCosto = menu_visible('CentroCosto');
                        $__showComuna = menu_visible('Comuna');
                        $__showDestinoDeImpresion = menu_visible('DestinoDeImpresion');
                        $__showFamilias = menu_visible('Familias');
                        $__showFamiliasInsumos = menu_visible('FamiliasInsumos');
                        $__showFamiliasReceta = menu_visible('FamiliasReceta');
                        $__showFormasDePago = menu_visible('FormasDePago');
                        $__showPagoElectronico = menu_visible('PagoElectronico');   // 19-11-2026: máquinas POS
                        $__showDocumentosTributarios = menu_visible('DocumentosTributarios');
                        $__showImpuestos = menu_visible('Impuestos');
                        $__showProvincias = menu_visible('Provincias');
                        $__showSubFamilias = menu_visible('SubFamilias');
                        $__showTurnos = menu_visible('Turnos');
                        $__showUmedida = menu_visible('Umedida');
                        $__showUsuario = false && menu_visible('Usuario');   // v1.75.0: oculto (quitar 'false &&' para que vuelva)

                        $__showTablasGruposFamilias = $__showFamilias || $__showFamiliasInsumos || $__showFamiliasReceta;
                        $__showTablas = $__showAgregados || $__showCategoriasAgregados || $__showBodegas || $__showCanalDeventa || $__showCentroCosto || $__showComuna || $__showDestinoDeImpresion || $__showTablasGruposFamilias || $__showFormasDePago || $__showDocumentosTributarios || $__showImpuestos || $__showProvincias || $__showSubFamilias || $__showTurnos || $__showUmedida || $__showUsuario;

                        $__showInsumos = menu_visible('Insumos');
                        $__showRecetas = menu_visible('Recetas');
                        $__showProductos = menu_visible('Productos');
                        $__showRecintos = menu_visible('Recintos');
                        $__showMesasPorRecinto = menu_visible('MesasPorRecinto');
                        $__showTipoMesa = menu_visible('TipoMesa');   // 19-11-2026: tipos de mesa
                        $__showRecintosGrupo = $__showRecintos || $__showMesasPorRecinto || $__showTipoMesa;

                        // 11-11-2026: Mantención = las tablas (CRUD); Lista de Precios, Clientes, Proveedor, Carta, Insumos y Recetas van en la raíz
                        // v1.74.1 (pedido del usuario): Recintos, Mesas por recinto y Tipos de mesa pasan al grupo Mesas
                        $__showMantencion = $__showTablas;

                        $__showInsumosPorBodega = menu_visible('InsumosPorBodega');
                        $__showDetalleOperaciones = menu_visible('DetalleOperaciones');
                        $__showCierresDeCaja = menu_visible('CierresDeCaja');
                        $__showResumenDeCompras = menu_visible('ResumenDeCompras');
                        $__showConsolidadoVentas = menu_visible('ConsolidadoVentas');
                        $__showVentasPorProducto = menu_visible('VentasPorProducto');
                        $__showPropinasPorGarzon = menu_visible('PropinasPorGarzon');
                        $__showResumenAnulaciones = menu_visible('ResumenAnulaciones');
                        $__showAuditoriaCaja = menu_visible('AuditoriaCaja');
                        $__showAnulacionVentas = menu_visible('AnulacionVentas');
                        $__showAuditoriaTotem = menu_visible('AuditoriaTotem') && modulo_apagado(get_instance(), 'AuditoriaTotem') === null;
                        $__showListadoDeClientes = menu_visible('ListadoDeClientes');
                        $__showVentasMensualesTotalizadas = menu_visible('VentasMensualesTotalizadas');
                        $__showResumenVentasProductosMes = menu_visible('ResumenVentasProductosMes');
                        $__showResumenEntradaBodega = menu_visible('ResumenEntradaBodega');
                        $__showResumenSalidaBodega = menu_visible('ResumenSalidaBodega');
                        $__showMovimientosBodega = $__showResumenEntradaBodega || $__showResumenSalidaBodega;

                        $__showConsultas = $__showInsumosPorBodega || $__showDetalleOperaciones || $__showCierresDeCaja || $__showResumenDeCompras || $__showConsolidadoVentas || $__showVentasPorProducto || $__showPropinasPorGarzon || $__showResumenAnulaciones || $__showAuditoriaCaja || $__showAnulacionVentas || $__showAuditoriaTotem || $__showListadoDeClientes || $__showVentasMensualesTotalizadas || $__showResumenVentasProductosMes || $__showMovimientosBodega;

                        $__isAdmin = ((int)$this->session->userdata('id_rol') === 1);
                        $__showPrivilegiosUsuario = $__isAdmin;   // solo gerencia administra los permisos
                        $__showMesas = $__isAdmin || menu_visible('Mesas');
                        $__showControlCaja = $__isAdmin || menu_visible('ControlCaja');   // 11-11-2026
                        $__showAparienciaMesas = menu_visible('AparienciaMesas');
                        $__showIntegraciones = ($__isAdmin || menu_visible('Integraciones')) && modulo_apagado(get_instance(), 'Integraciones') === null;   // 04-12-2026; v1.65.0: casilla en Configuraciones
                        $__showMonitorCocina = ($__isAdmin || menu_visible('MonitorCocina')) && modulo_apagado(get_instance(), 'MonitorCocina') === null;   // 04-12-2026; v1.65.0: casilla en Configuraciones
                        // v1.74.1: Mesas y Apariencia de mesas pasan al grupo Mesas (debajo de Lista de Precios)
                        $__showGarzones = menu_visible('Garzones');   // v1.77.1: garzones y su PIN. v1.79.2 oculto; v1.83.0 vuelve
                        $__showGrupoMesas = $__showRecintosGrupo || $__showMesas || $__showAparienciaMesas || $__showGarzones;
                        $__showHerramientas = $__showPrivilegiosUsuario || $__showControlCaja || $__showIntegraciones || $__showMonitorCocina;

                        ?>
                        <ul class="nav navbar-nav navbar-left" data-in="" data-out="">
                            <?php if ($__showDashboard) : ?>
                                <li class="active"><a href="<?php echo base_url() ?>index.php/Dashboard"><i class="fa fa-tachometer"></i> Dashboard</a></li>
                            <?php endif; ?>

                            <?php if ($__showCaja) : ?>
                                <li><a href="<?php echo base_url() ?>index.php/Caja"><i class="fa fa-shopping-cart"></i> Caja</a></li>
                            <?php endif; ?>
                            <?php if ($__showModoGarzon) : ?>
                                <li><a href="<?php echo base_url() ?>index.php/Garzon/menu" title="Tomar pedidos con el PIN de garzón en este equipo"><i class="fa fa-id-badge"></i> Garzones</a></li>
                            <?php endif; ?>
                            <?php if ($__showCocina) : ?>
                                <li><a href="<?php echo base_url() ?>index.php/Cocina"><i class="fa fa-fire"></i> Cocina</a></li>
                            <?php endif; ?>
                            <?php if ($__showReservas) : ?>
                                <li><a href="<?php echo base_url() ?>index.php/Reservas"><i class="fa fa-calendar-check-o"></i> Reservas</a></li>
                            <?php endif; ?>

                            <!-- Accesos directos (orden pedido 10-11-2026): Carta, Clientes, Proveedor, Compras, Lista de Precios; después los grupos -->
                            <?php if ($__showProductos) : ?>
                                <li class="active"><a href="<?php echo base_url() ?>index.php/Productos"><i class="fa fa-cutlery"></i>Carta</a></li>
                            <?php endif; ?>
                            <?php if ($__showInsumos) : ?>
                                <li class="active"><a href="<?php echo base_url() ?>index.php/Insumos"><i class="fa fa-leaf"></i>Insumos</a></li>
                            <?php endif; ?>
                            <?php if ($__showRecetas) : ?>
                                <li class="active"><a href="<?php echo base_url() ?>index.php/Recetas"><i class="fa fa-book"></i>Recetas</a></li>
                                <li><a href="<?= site_url('Subrecetas') ?>"><i class="fa fa-list-alt"></i>Subrecetas</a></li>
                            <?php endif; ?>
                            <?php if ($__showInsumos) : ?>
                                <!-- v1.63.0: insumos que tienen receta de producción -->
                                <li><a href="<?= site_url('InsumosProduccion') ?>"><i class="fa fa-flask"></i>Producción</a></li>
                            <?php endif; ?>
                            <?php if ($__showCliente) : ?>
                                <li class="active"><a href="<?php echo base_url() ?>index.php/Cliente"><i class="fa fa-users"></i>Clientes</a></li>
                            <?php endif; ?>
                            <?php if ($__showProveedor) : ?>
                                <li class="active"><a href="<?php echo base_url() ?>index.php/Proveedor"><i class="fa fa-truck"></i>Proveedor</a></li>
                            <?php endif; ?>
                            <?php if ($__showCompras) : ?>
                                <li class="active"><a href="<?php echo base_url() ?>index.php/Compras"><i class="fa fa-shopping-basket"></i>Compras</a></li>
                            <?php endif; ?>
                            <?php if ($__showListaDePrecios) : ?>
                                <li class="active"><a href="<?php echo base_url() ?>index.php/ListaDePrecios"><i class="fa fa-tags"></i>Lista de Precios</a></li>
                            <?php endif; ?>

                            <?php if ($__showGrupoMesas) : /* v1.74.1 (pedido del usuario): todo lo de mesas en un solo grupo */ ?>
                                <li class="dropdown">
                                    <a href="#" class="dropdown-toggle" data-toggle="dropdown"><i class="fa fa-th-large"></i> Mesas</a>
                                    <ul class="dropdown-menu">
                                        <?php if ($__showRecintos) : ?>
                                            <li class="active"><a href="<?php echo base_url() ?>index.php/Recintos"><i class="fa fa-building-o"></i>Recintos</a></li>
                                        <?php endif; ?>
                                        <?php if ($__showMesas) : ?>
                                            <li class="active"><a href="<?php echo base_url() ?>index.php/Mesas"><i class="fa fa-th-large"></i>Mesas</a></li>
                                        <?php endif; ?>
                                        <?php if ($__showMesasPorRecinto) : ?>
                                            <li class="active"><a href="<?php echo base_url() ?>index.php/MesasPorRecinto"><i class="fa fa-th"></i>Mesas por recinto</a></li>
                                        <?php endif; ?>
                                        <?php if ($__showTipoMesa) : ?>
                                            <li class="active"><a href="<?php echo base_url() ?>index.php/TipoMesa"><i class="fa fa-tags"></i>Tipos de mesa</a></li>
                                        <?php endif; ?>
                                        <?php if ($__showAparienciaMesas) : ?>
                                            <li><a href="<?php echo site_url('AparienciaMesas') ?>"><i class="fa fa-paint-brush" aria-hidden="true"></i>Apariencia de mesas</a></li>
                                        <?php endif; ?>
                                        <?php if ($__showGarzones) : ?>
                                            <li><a href="<?php echo site_url('Garzones') ?>"><i class="fa fa-users" aria-hidden="true"></i>Garzones</a></li>
                                        <?php endif; ?>
                                    </ul>
                                </li>
                            <?php endif; ?>

                            <?php if ($__showMantencion) : ?>
                                <li class="dropdown">
                                    <a href="#" class="dropdown-toggle" data-toggle="dropdown"><i class="fa fa-wrench"></i> Mantencion</a>
                                    <ul class="dropdown-menu">
                                        <!-- 11-11-2026: primero los submenús y después las opciones (las tablas, antes Mantención > Tablas) -->
                                        <?php if ($__showTablasGruposFamilias) : ?>
                                            <li class="dropdown">
                                                <a href="#" class="dropdown-toggle" data-toggle="dropdown"><i class="fa fa-sitemap"></i> Grupos/Familias</a>
                                                <ul class="dropdown-menu">
                                                    <?php if ($__showFamilias) : ?>
                                                        <li class="active"><a href="<?php echo base_url() ?>index.php/Familias"><i class="fa fa-cutlery"></i>Familias Productos Carta</a></li>
                                                    <?php endif; ?>
                                                    <?php if ($__showFamiliasInsumos) : ?>
                                                        <li class="active"><a href="<?php echo base_url() ?>index.php/FamiliasInsumos"><i class="fa fa-leaf"></i>Familias Insumos</a></li>
                                                    <?php endif; ?>
                                                    <?php if ($__showFamiliasReceta) : ?>
                                                        <li class="active"><a href="<?php echo base_url() ?>index.php/FamiliasReceta"><i class="fa fa-book"></i>Familias Recetas</a></li>
                                                    <?php endif; ?>
                                                </ul>
                                            </li>
                                        <?php endif; ?>
                                                    <?php if ($__showAgregados) : ?>
                                                        <li class="active"><a href="<?php echo base_url() ?>index.php/Agregados"><i class="fa fa-plus-square"></i>Agregados</a></li>
                                                    <?php endif; ?>
                                                    <?php if ($__showCategoriasAgregados) : ?>
                                                        <li class="active"><a href="<?php echo base_url() ?>index.php/CategoriasAgregados"><i class="fa fa-th-large"></i>Categorías de agregados</a></li>
                                                    <?php endif; ?>
                                                    <?php if ($__showBodegas) : ?>
                                                        <li class="active"><a href="<?php echo base_url() ?>index.php/Bodegas"><i class="fa fa-cubes"></i>Bodegas</a></li>
                                                    <?php endif; ?>
                                                    <?php /* v1.75.0 (pedido del usuario): acceso oculto por ahora; para que vuelva a salir, quitar este comentario
                                                    <?php if ($__showCanalDeventa) : ?>
                                                        <li class="active"><a href="<?php echo base_url() ?>index.php/CanalDeVenta"><i class="fa fa-random"></i>Canal De venta</a></li>
                                                    <?php endif; ?>
                                                    */ ?>
                                                    <?php if ($__showCentroCosto) : ?>
                                                        <li class="active"><a href="<?php echo base_url() ?>index.php/CentroCosto"><i class="fa fa-pie-chart"></i>Centro Costo</a></li>
                                                    <?php endif; ?>
                                                    <?php if ($__showComuna) : ?>
                                                        <li class="active"><a href="<?php echo base_url() ?>index.php/Comuna"><i class="fa fa-map"></i>Comunas</a></li>
                                                    <?php endif; ?>
                                                    <?php if ($__showDestinoDeImpresion) : ?>
                                                        <li class="active"><a href="<?php echo base_url() ?>index.php/DestinoDeImpresion"><i class="fa fa-print"></i>Destino De Impresion</a></li>
                                                    <?php endif; ?>
                                                    <?php if ($__showFormasDePago) : ?>
                                                        <li class="active"><a href="<?php echo base_url() ?>index.php/FormasDePago"><i class="fa fa-credit-card"></i>Formas De Pago</a></li>
                                                    <?php endif; ?>
                                                    <?php /* v1.39.6 (pedido del usuario): Pago electrónico pasó a ser un módulo propio (en la raíz, después de Mantención)
                                                    <?php if ($__showPagoElectronico) : ?>
                                                        <li class="active"><a href="<?php echo base_url() ?>index.php/PagoElectronico"><i class="fa fa-calculator"></i>Pago Electronico</a></li>
                                                    <?php endif; ?>
                                                    */ ?>
                                                    <?php if ($__showDocumentosTributarios) : ?>
                                                        <li class="active"><a href="<?php echo base_url() ?>index.php/DocumentosTributarios"><i class="fa fa-file-text-o"></i>Documentos Tributarios</a></li>
                                                    <?php endif; ?>
                                                    <?php if ($__showImpuestos) : ?>
                                                        <li class="active"><a href="<?php echo base_url() ?>index.php/Impuestos"><i class="fa fa-percent"></i>Impuestos</a></li>
                                                    <?php endif; ?>
                                                    <?php if ($__showProvincias) : ?>
                                                        <li class="active"><a href="<?php echo base_url() ?>index.php/Provincias"><i class="fa fa-globe"></i>Provincias</a></li>
                                                    <?php endif; ?>
                                                    <?php if ($__showSubFamilias) : ?>
                                                        <li class="active"><a href="<?php echo base_url() ?>index.php/SubFamilias"><i class="fa fa-folder-open-o"></i>SubFamilias</a></li>
                                                    <?php endif; ?>
                                                    <?php if ($__showTurnos) : ?>
                                                        <li class="active"><a href="<?php echo base_url() ?>index.php/Turnos"><i class="fa fa-clock-o"></i>Turnos</a></li>
                                                    <?php endif; ?>
                                                    <?php if ($__showUmedida) : ?>
                                                        <li class="active"><a href="<?php echo base_url() ?>index.php/Umedida"><i class="fa fa-balance-scale"></i>Unidad De Medida</a></li>
                                                    <?php endif; ?>
                                                    <?php /* v1.75.0 (pedido del usuario): Usuarios oculto por ahora (el acceso web se crea en la intranet);
                                                       para que vuelva a salir, quitar este comentario
                                                    <?php if ($__showUsuario) : ?>
                                                        <li class="active"><a href="<?php echo base_url() ?>index.php/Usuario"><i class="fa fa-user"></i>Usuario</a></li>
                                                    <?php endif; ?>
                                                    */ ?>







                                    <?php if ($this->session->userdata('id_rol') == 1) : ?>
                                        <!--
                            <li class="dropdown">
                                <a href="#" class="dropdown-toggle" data-toggle="dropdown"><i
                                        class="pe-7s-news-paper"></i> Mantenedores</a>
                                <ul class="dropdown-menu">

                                    <li class="active"><a href="<?php echo base_url() ?>index.php/Cliente"><i
                                                class="ti-money"></i>Clientes</a></li>
                                    <li class="active"><a href="<?php echo base_url() ?>index.php/Proveedor"><i
                                                class="ti-money"></i>Proveedor</a></li>
                                    <li class="dropdown">
                                        <a href="#" class="dropdown-toggle" data-toggle="dropdown"><i
                                                class="pe-7s-news-paper"></i> Tablas</a>
                                        <ul class="dropdown-menu">
                                            <li class="active"><a href="<?php echo base_url() ?>index.php/Agregados"><i
                                                        class="ti-money"></i>Agregados</a></li>
                                            <li class="active"><a href="<?php echo base_url() ?>index.php/CategoriasAgregados"><i
                                                        class="ti-money"></i>Categorías de agregados</a></li>
                                            <li class="active"><a href="<?php echo base_url() ?>index.php/Bodegas"><i
                                                        class="ti-money"></i>Bodegas</a></li>
                                            <li class="active"><a
                                                    href="<?php echo base_url() ?>index.php/CanalDeVenta"><i
                                                        class="ti-money"></i>Canal De venta</a></li>
                                            <li class="active"><a
                                                    href="<?php echo base_url() ?>index.php/CentroCosto"><i
                                                        class="ti-money"></i>Centro Costo</a></li>
                                            <li class="active"><a href="<?php echo base_url() ?>index.php/Comuna"><i
                                                        class="ti-money"></i>Comunas</a></li>
                                            <li class="dropdown">
                                                <a href="#" class="dropdown-toggle" data-toggle="dropdown"><i
                                                        class="pe-7s-news-paper"></i> Delivery</a>
                                                <ul class="dropdown-menu">
                                                    <li class="active"><a
                                                            href="<?php echo base_url() ?>index.php/Delivery"><i
                                                                class="ti-money"></i>Sector</a></li>
                                                </ul>
                                            </li>
                                            <li class="active"><a
                                                    href="<?php echo base_url() ?>index.php/DestinoDeImpresion"><i
                                                        class="ti-money"></i>Destino De Impresion</a></li>
                                            <li class="dropdown">
                                                <a href="#" class="dropdown-toggle" data-toggle="dropdown"><i
                                                        class="pe-7s-news-paper"></i> Eventos O Presupuestos</a>
                                                <ul class="dropdown-menu">
                                                    <li class="active"><a
                                                            href="<?php echo base_url() ?>index.php/GastoEventos"><i
                                                                class="ti-money"></i>Gastos En Eventos</a></li>
                                                    <li class="active"><a
                                                            href="<?php echo base_url() ?>index.php/IngresoEventos"><i
                                                                class="ti-money"></i>Ingreso En Eventos</a></li>
                                                    <li class="active"><a
                                                            href="<?php echo base_url() ?>index.php/TipoEvento"><i
                                                                class="ti-money"></i>Tipo De Eventos</a></li>
                                                </ul>
                                            </li>
                                            <li class="dropdown">
                                                <a href="#" class="dropdown-toggle" data-toggle="dropdown"><i
                                                        class="pe-7s-news-paper"></i> Familias</a>
                                                <ul class="dropdown-menu">
                                                    <li class="active"><a
                                                            href="<?php echo base_url() ?>index.php/Familias"><i
                                                                class="ti-money"></i>Familias Productos Carta</a></li>
                                                    <li class="active"><a
                                                            href="<?php echo base_url() ?>index.php/FamiliasInsumos"><i
                                                                class="ti-money"></i>Familias Insumos</a></li>
                                                    <li class="active"><a
                                                            href="<?php echo base_url() ?>index.php/FamiliasReceta"><i
                                                                class="ti-money"></i>Familias Recetas</a></li>
                                                </ul>
                                            </li>

                                            <li class="active"><a
                                                    href="<?php echo base_url() ?>index.php/FormasDePago"><i
                                                        class="ti-money"></i>Formas De Pago</a></li>
                                            <li class="active"><a href="<?php echo base_url() ?>index.php/Impuestos"><i
                                                        class="ti-money"></i>Impuestos</a></li>
                                            <li class="active"><a href="<?php echo base_url() ?>index.php/Provincias"><i
                                                        class="ti-money"></i>Provincias</a></li>
                                            <li class="active"><a
                                                    href="<?php echo base_url() ?>index.php/SubFamilias"><i
                                                        class="ti-money"></i>SubFamilias</a></li>
                                            <li class="active"><a href="<?php echo base_url() ?>index.php/Turnos"><i
                                                        class="ti-money"></i>Turnos</a></li>
                                            <li class="active"><a href="<?php echo base_url() ?>index.php/Umedida"><i
                                                        class="ti-money"></i>Unidad De Medida</a></li>
                                        </ul>
                                    </li>




                                    <li class="dropdown">
                                        <a href="#" class="dropdown-toggle" data-toggle="dropdown"><i
                                                class="pe-7s-news-paper"></i> Recintos</a>
                                        <ul class="dropdown-menu">
                                            <li class="active"><a href="<?php echo base_url() ?>index.php/Recintos"><i
                                                        class="ti-money"></i>Recintos</a></li>
                                        </ul>
                                    </li>-->
                                    <?php endif; ?>


                                    </ul>
                                </li>
                            <?php endif; ?>

                            <?php if ($__showPagoElectronico) : /* v1.39.6 (pedido del usuario): módulo propio, fuera de Mantención */ ?>
                                <li class="active"><a href="<?php echo base_url() ?>index.php/PagoElectronico"><i class="fa fa-credit-card"></i>Pago Electrónico</a></li>
                            <?php endif; ?>

                            <?php if ($__showBodega) : ?>
                                <li class="dropdown">
                                    <a href="#" class="dropdown-toggle" data-toggle="dropdown"><i class="fa fa-archive"></i> Bodega</a>
                                    <ul class="dropdown-menu">
                                        <?php if ($__showEntradaBodega) : ?>
                                            <li class="active"><a href="<?php echo base_url() ?>index.php/EntradaBodega"><i class="fa fa-sign-in"></i>Entrada a Bodega</a></li>
                                        <?php endif; ?>
                                        <?php if ($__showSalidaBodega) : ?>
                                            <li class="active"><a href="<?php echo base_url() ?>index.php/SalidaBodega"><i class="fa fa-sign-out"></i>Salida a Bodega</a></li>
                                        <?php endif; ?>
                                        <?php if ($__showCompras) : ?>
                                            <li class="active"><a href="<?php echo base_url() ?>index.php/Compras"><i class="fa fa-shopping-basket"></i>Compras</a></li>
                                        <?php endif; ?>
                                        <?php if ($__showInventario) : ?>
                                            <li class="active"><a href="<?php echo base_url() ?>index.php/Inventario"><i class="fa fa-clipboard"></i>Inventario</a></li>
                                        <?php endif; ?>
                                        <?php if ($__showTraspasoBodega) : ?>
                                            <li class="active"><a href="<?php echo base_url() ?>index.php/TraspasoBodega"><i class="fa fa-exchange"></i>Traspasos</a></li>
                                        <?php endif; ?>
                                    </ul>
                                </li>
                            <?php endif; ?>

                            <?php if ($__showConsultas) : ?>
                                <li class="dropdown">

                                    <a href="#" class="dropdown-toggle" data-toggle="dropdown"><i class="fa fa-bar-chart"></i> Consultas</a>
                                    <ul class="dropdown-menu">
                                        <?php if ($__showInsumosPorBodega) : ?>
                                            <li><a href="<?php echo base_url() ?>index.php/InsumosPorBodega"><i class="fa fa-cubes"></i>Stock de Insumos</a></li>
                                            <li><a href="<?php echo base_url() ?>index.php/InsumosPorBodega/kardex"><i class="fa fa-history"></i>Kardex de insumos</a></li>
                                        <?php endif; ?>
                                        <?php if ($__showDetalleOperaciones) : ?>
                                            <li><a href="<?php echo base_url() ?>index.php/DetalleOperaciones"><i class="fa fa-list"></i>Detalle De Ventas</a></li>
                                        <?php endif; ?>
                                        <?php if ($__showCierresDeCaja) : ?>
                                            <li><a href="<?php echo base_url() ?>index.php/CierresDeCaja"><i class="fa fa-lock"></i>Cierres de Caja</a></li>
                                        <?php endif; ?>
                                        <?php if ($__showResumenDeCompras) : ?>
                                            <li><a href="<?php echo base_url() ?>index.php/ResumenDeCompras"><i class="fa fa-shopping-basket"></i>Resumen De Compras</a></li>
                                        <?php endif; ?>
                                        <?php if ($__showConsolidadoVentas) : ?>
                                            <li><a href="<?php echo base_url() ?>index.php/ConsolidadoVentas"><i class="fa fa-line-chart"></i>Consolidado De Ventas</a></li>
                                            <li><a href="<?= site_url('ConsolidadoVentas/documento') ?>"><i class="fa fa-file-text-o"></i>Ventas por tipo de documento</a></li>
                                            <li><a href="<?= site_url('ConsolidadoVentas/horario') ?>"><i class="fa fa-clock-o"></i>Ventas por horario</a></li>
                                            <li><a href="<?= site_url('ConsolidadoVentas/familia') ?>"><i class="fa fa-th-large"></i>Ventas por familia</a></li>
                                        <?php endif; ?>
                                        <?php if ($__showVentasPorProducto) : ?>
                                            <li><a href="<?php echo base_url() ?>index.php/VentasPorProducto"><i class="fa fa-bar-chart"></i>Ventas Por Producto</a></li>
                                        <?php endif; ?>
                                        <?php if ($__showPropinasPorGarzon) : ?>
                                            <li><a href="<?php echo base_url() ?>index.php/PropinasPorGarzon"><i class="fa fa-gift"></i>Propinas Por Garzon</a></li>
                                        <?php endif; ?>
                                        <?php if ($__showResumenAnulaciones) : ?>
                                            <li><a href="<?php echo base_url() ?>index.php/ResumenAnulaciones"><i class="fa fa-ban"></i>Resumen De Anulaciones/Eliminaciones</a></li>
                                        <?php endif; ?>
                                        <?php if ($__showAnulacionVentas) : ?>
                                            <li><a href="<?php echo base_url() ?>index.php/AnulacionVentas"><i class="fa fa-times-circle"></i>Anulación de Ventas</a></li>
                                        <?php endif; ?>
                                        <?php if ($__showAuditoriaCaja) : ?>
                                            <li><a href="<?php echo base_url() ?>index.php/AuditoriaCaja"><i class="fa fa-search"></i>Auditoría de Caja</a></li>
                                        <?php endif; ?>
                                        <?php if ($__showAuditoriaTotem) : ?>
                                            <li><a href="<?php echo base_url() ?>index.php/AuditoriaTotem"><i class="fa fa-tablet"></i>Auditoría del Tótem</a></li>
                                        <?php endif; ?>
                                        <?php if ($__showListadoDeClientes) : ?>
                                            <li><a href="<?php echo base_url() ?>index.php/ListadoDeClientes"><i class="fa fa-address-book-o"></i>Listado De Clientes</a></li>
                                        <?php endif; ?>
                                        <?php if ($__showVentasMensualesTotalizadas) : ?>
                                            <li><a href="<?php echo base_url() ?>index.php/VentasMensualesTotalizadas"><i class="fa fa-calendar-check-o"></i>Resumen Ventas Mensuales</a></li>
                                        <?php endif; ?>
                                        <?php if ($__showResumenVentasProductosMes) : ?>
                                            <li><a href="<?php echo base_url() ?>index.php/ResumenVentasProductosMes"><i class="fa fa-calendar"></i>Resumen De Venta de Productos Mensuales</a></li>
                                        <?php endif; ?>
                                        <?php if ($__showMovimientosBodega) : ?>
                                            <li class="dropdown">
                                                <a href="#" class="dropdown-toggle" data-toggle="dropdown"><i class="fa fa-exchange"></i> Movimientos De Bodega</a>
                                                <ul class="dropdown-menu">
                                                    <?php if ($__showResumenEntradaBodega) : ?>
                                                        <li class="active"><a href="<?php echo base_url() ?>index.php/ResumenEntradaBodega"><i class="fa fa-sign-in"></i>Entrada De Stock</a></li>
                                                    <?php endif; ?>
                                                    <?php if ($__showResumenSalidaBodega) : ?>
                                                        <li class="active"><a href="<?php echo base_url() ?>index.php/ResumenSalidaBodega"><i class="fa fa-sign-out"></i>Salida De Stock</a></li>
                                                    <?php endif; ?>
                                                </ul>
                                            </li>
                                        <?php endif; ?>
                                    </ul>

                            
                            
                                </li>
                            <?php endif; ?>

                            <!--<li class="active"><a href="<?php echo base_url() ?>index.php/Usuarios"><i class="ti-user"></i>Usuarios</a></li>-->

                            <?php if ($__showHerramientas) : ?>
                                <li class="dropdown">
                                    <a href="#" class="dropdown-toggle" data-toggle="dropdown"><i class="fa fa-sliders"></i>
                                        Herramientas</a>
                                    <ul class="dropdown-menu">
                                        <?php if ($__showPrivilegiosUsuario) : ?>
                                            <li class="active"><a href="<?php echo base_url() ?>index.php/PrivilegiosUsuario"><i class="fa fa-key"></i>Privilegios</a></li>
                                        <?php endif; ?>
                                        <?php if ($__showControlCaja) : ?>
                                            <li class="active"><a href="<?php echo base_url() ?>index.php/ControlCaja"><i class="fa fa-desktop"></i>Control de cajas</a></li>
                                        <?php endif; ?>
                                        <?php if ($__showIntegraciones) : ?>
                                            <li><a href="<?php echo site_url('Integraciones') ?>"><i class="fa fa-plug" aria-hidden="true"></i>Integraciones</a></li>
                                        <?php endif; ?>
                                        <?php if ($__showMonitorCocina) : ?>
                                            <li><a href="<?php echo site_url('MonitorCocina') ?>"><i class="fa fa-television" aria-hidden="true"></i>Monitor de cocina</a></li>
                                        <?php endif; ?>
                                    </ul>
                                </li>
                            <?php endif; ?>


                            <!-- <li class="dropdown">
                                <a href="#" class="dropdown-toggle" data-toggle="dropdown"><i class="pe-7s-news-paper"></i>
                                    Stock</a>
                                <ul class="dropdown-menu">
                                    <li class="active"><a href="<?php echo base_url() ?>index.php/EntradaBodega"><i class="ti-money"></i>Entrada Bodega</a></li>
                                    <li class="active"><a href="<?php echo base_url() ?>index.php/SalidaBodega"><i class="ti-money"></i>Salida Bodega</a></li>


                                </ul>
                            </li> -->



                            <?php if ($this->session->userdata('id_rol') == 1) : ?>
                                <!--
                            <li class="active"><a href="<?php echo base_url() ?>index.php/Productos"><i
                                        class="ti-money"></i>Carta</a></li>
                            <li class="active"><a href="<?php echo base_url() ?>index.php/Insumos"><i
                                        class="ti-money"></i>Insumos</a></li>
                            <li class="active"><a href="<?php echo base_url() ?>index.php/Recetas"><i
                                        class="ti-money"></i>Recetas</a></li>
                            <li class="active"><a href="<?php echo base_url() ?>index.php/ListaDePrecios"><i
                                        class="ti-money"></i>Lista De Precios</a></li>
                            <li class="active"><a href="<?php echo base_url() ?>index.php/Compras"><i
                                        class="ti-money"></i>Compras</a></li>-->
                            <?php endif; ?>
                        </ul>
                    </div>
                    <!-- /.navbar-collapse -->
                </div>

            </nav> <!-- /. main navigation -->
            <div class="clearfix"></div>
            <script type="text/javascript">
                // v1.70.0: ventana Cambiar empresa (solo superusuario): la lista se pide a la intranet cada vez que se abre.
                // jQuery se carga en menuFooter: se arma al terminar de cargar la página. La ventana va al final del body
                // (dentro del encabezado quedaba detrás del fondo oscuro).
                document.addEventListener('DOMContentLoaded', function () {
                if (!window.jQuery) return;
                var $ = window.jQuery;
                $('.ce-modal').appendTo('body');
                // v1.70.6: al recargar se avisa a qué sucursal se cambió
                try {
                    var stAviso = sessionStorage.getItem('restoWeb.sucursalCambiada');
                    if (stAviso) {
                        sessionStorage.removeItem('restoWeb.sucursalCambiada');
                        var stMsg = 'Ahora ves: ' + stAviso + '. Los reportes, bodegas y compras muestran esta sucursal.';
                        if (window.toastr) toastr.success(stMsg, 'Sucursal cambiada', { timeOut: 5000 });
                    }
                } catch (e) {}
                if (!document.getElementById('modalCambioClienteSucursal')) return;
                // v1.95.0 (pedido del usuario): empresa y sucursal en dos listas, en una sola ventana
                var $form = $('#formCambioEmpresa'), ceSuper = $form.data('super') === 1 || $form.data('super') === '1';
                var ceIdActual = String($form.data('id-actual')), ceSucActual = String($form.data('sucursal-actual'));
                // v1.97.0: DATAMAULE, gerencia y administradores pueden elegir "Todas las sucursales" (reportes de toda la empresa)
                var ceTodas = String($form.data('todas')) === '1', ceTodasActual = false;
                var ceSucsActual = []; try { ceSucsActual = JSON.parse($('#ceSucursalesActual').text() || '[]'); } catch (e) {}
                var ceCache = {}, cePidiendo = 0;
                var ceEsc = function (t) { return $('<div>').text(t == null ? '' : String(t)).html(); };
                // Iniciales para el avatar: primeras letras de las dos primeras palabras ("Pizzeria Don Gaspar" -> "PD")
                var ceIniciales = function (t) {
                    var p = String(t || '').replace(/[^0-9A-Za-zÁÉÍÓÚÑÜáéíóúñü ]+/g, ' ').trim().split(/\s+/);
                    return ((p[0] || '?').charAt(0) + (p[1] ? p[1].charAt(0) : (p[0] || '').charAt(1))).toUpperCase();
                };
                var ceAviso = function (icono, texto, error) {
                    if (!texto) { $('#ceEstado').prop('hidden', true).empty(); return; }
                    $('#ceEstado').toggleClass('ce-error', !!error).html('<i class="fa ' + icono + '" aria-hidden="true"></i><span>' + ceEsc(texto) + '</span>').prop('hidden', false);
                };
                var ceEsActual = function () { return $('#ceSelEmpresa').val() === ceIdActual; };
                // v1.96.0: la sucursal elegida está en otra base del mismo RUT (se vuelve a entrar, como al cambiar de empresa)
                var ceOtraBase = function () { return $('#ceSelSucursal option:selected').data('otra') === 1; };
                // El botón dice lo que va a pasar y solo se activa si hay un cambio
                var ceBoton = function () {
                    var $b = $('#ceCambiar'), suc = $('#ceSelSucursal').val() || '';
                    if (ceEsActual() && ceOtraBase()) {
                        $b.prop('disabled', false).html('<i class="fa fa-sign-in"></i> Entrar a la sucursal');
                    } else if (ceEsActual()) {
                        var cambia = suc !== '' && suc !== (ceTodasActual ? '-1' : ceSucActual);
                        $b.prop('disabled', !cambia).html('<i class="fa fa-map-marker"></i> Cambiar sucursal');
                    } else {
                        $b.prop('disabled', cePidiendo > 0 || $('#ceSelSucursal').prop('disabled') && $('#ceSelSucursal option').length === 0)
                            .html('<i class="fa fa-sign-in"></i> Entrar a la empresa');
                    }
                };
                var cePintarSucursales = function (lista, elegida, unica) {
                    var $s = $('#ceSelSucursal').empty();
                    if (!lista.length) {
                        $s.append($('<option value="">').text(unica || 'Sucursal única')).prop('disabled', true);
                    } else {
                        // Hoy se ven todas las sucursales (gerencia): se dice así, sin marcar una como la actual
                        ceTodasActual = ceEsActual() && !$.grep(lista, function (x) { return String(x.id) === ceSucActual; }).length;
                        if (ceEsActual() && ceTodas) {
                            // v1.97.0: se puede elegir (-1 = todas, como SucursalTrabajo/elegir)
                            $s.append($('<option value="-1">').text('Todas las sucursales' + (ceTodasActual ? ' (actual)' : '')));
                        } else if (ceTodasActual) {
                            $s.append($('<option value="">').text('Todas las sucursales (actual)'));
                        }
                        $.each(lista, function (i, x) {
                            $s.append($('<option>').val(x.id).attr('data-otra', x.otra_base ? 1 : 0).text(x.nombre + (x.caja ? ' (tu caja abierta)' : '')
                                + (ceEsActual() && String(x.id) === ceSucActual ? ' (actual)' : '') + (x.otra_base ? ' (otra base de datos)' : '')));
                        });
                        $s.prop('disabled', lista.length < 2);
                        if (elegida && $s.find('option[value="' + elegida + '"]').length) $s.val(String(elegida));
                        else if (ceTodasActual && ceTodas) $s.val('-1');
                    }
                    ceBoton();
                };
                var ceCargarSucursales = function () {
                    var id = $('#ceSelEmpresa').val();
                    ceAviso('', '');
                    if (id === ceIdActual) { cePintarSucursales(ceSucsActual, ceSucActual); return; }
                    if (ceCache[id]) { cePintarSucursales(ceCache[id].sucursales, ceCache[id].por_defecto); return; }
                    $('#ceSelSucursal').empty().append('<option value="">Buscando sucursales…</option>').prop('disabled', true);
                    var pedido = ++cePidiendo; ceBoton();
                    $.ajax({ url: '<?php echo base_url() ?>index.php/Login/sucursalesEmpresa', data: { empresa: id }, dataType: 'json', cache: false })
                        .done(function (r) {
                            if (pedido !== cePidiendo || $('#ceSelEmpresa').val() !== id) return;
                            cePidiendo = 0;
                            if (!r || !r.ok) {
                                cePintarSucursales([], 0, 'La de la intranet');
                                ceAviso('fa-exclamation-triangle', (r && r.mensaje) || 'No se pudieron leer las sucursales: entrarás a la sucursal de la intranet.', true);
                                return;
                            }
                            ceCache[id] = r;
                            cePintarSucursales(r.sucursales, r.por_defecto);
                        })
                        .fail(function (x) {
                            if (pedido !== cePidiendo) return;
                            cePidiendo = 0;
                            cePintarSucursales([], 0, 'La de la intranet');
                            ceAviso('fa-exclamation-triangle', (x.responseJSON && x.responseJSON.mensaje) || 'No se pudieron leer las sucursales: entrarás a la sucursal de la intranet.', true);
                        });
                };
                function ceCargar() {
                    cePidiendo = 0;
                    var $e = $('#ceSelEmpresa');
                    $e.find('option').not('[value="' + ceIdActual + '"]').remove();
                    $e.val(ceIdActual);
                    cePintarSucursales(ceSucsActual, ceSucActual);
                    if (!ceSuper) return;
                    $e.prop('disabled', true);
                    ceAviso('fa-spinner fa-spin', 'Buscando tus empresas en la intranet…');
                    $.ajax({ url: '<?php echo base_url() ?>index.php/Login/empresasCambio', dataType: 'json', cache: false })
                        .done(function (r) {
                            $e.prop('disabled', false);
                            if (!r || !r.ok) { ceAviso('fa-exclamation-triangle', (r && r.mensaje) || 'No se pudo cargar la lista de empresas.', true); return; }
                            var otras = $.grep(r.empresas, function (x) { return !x.actual; });
                            if (!otras.length) { ceAviso('fa-building-o', 'No hay otras empresas: este correo no tiene acceso web a DataRestoWeb en otra empresa (se crea en la intranet, con «Permite cambio conexión»).'); return; }
                            $.each(otras, function (i, x) {
                                var t = x.titulo || x.nombre;
                                $e.append($('<option>').val(x.id_cliente).text(t + (x.detalle ? ' — ' + x.detalle : '')));
                            });
                            ceAviso('', '');
                        })
                        .fail(function (x) {
                            $e.prop('disabled', false);
                            ceAviso('fa-exclamation-triangle', (x.responseJSON && x.responseJSON.mensaje) || 'No se pudo cargar la lista de empresas. Revisa la conexión e intenta de nuevo.', true);
                        });
                }
                $('#ceAvatarActual').text(ceIniciales($('#modalCambioClienteSucursal .ce-actual b').text()));
                $(document).on('show.bs.modal', '#modalCambioClienteSucursal', function (ev) { if (ev.target === this) ceCargar(); });
                $(document).on('change', '#ceSelEmpresa', ceCargarSucursales);
                $(document).on('change', '#ceSelSucursal', ceBoton);
                $(document).on('submit', '#formCambioEmpresa', function (ev) {
                    var $b = $('#ceCambiar');
                    if ($b.prop('disabled')) { ev.preventDefault(); return; }
                    var suc = $('#ceSelSucursal').val() || '';
                    if (ceEsActual() && !ceOtraBase()) {
                        // Misma empresa: solo cambia la sucursal de trabajo (sin volver a entrar)
                        ev.preventDefault();
                        $b.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Cambiando…');
                        fetch('<?php echo base_url() ?>index.php/SucursalTrabajo/elegir', {
                            method: 'POST', credentials: 'same-origin',
                            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/x-www-form-urlencoded' },
                            body: 'id_sucursal=' + encodeURIComponent(suc)
                        }).then(function (r) {
                            return r.json().then(function (j) { return { ok: r.ok, j: j }; });
                        }).then(function (x) {
                            if (x.ok) {
                                try { sessionStorage.setItem('restoWeb.sucursalCambiada', $.trim($('#ceSelSucursal option:selected').text().replace(/ \((tu caja abierta|actual)\)/g, ''))); } catch (e) {}
                                location.reload(); return;
                            }
                            ceBoton();
                            ceAviso('fa-exclamation-triangle', (x.j && (x.j.error || x.j.mensaje)) || 'No se pudo cambiar la sucursal', true);
                        }).catch(function () {
                            ceBoton();
                            ceAviso('fa-exclamation-triangle', 'No se pudo cambiar la sucursal. Revisa la conexión e intenta de nuevo.', true);
                        });
                        return;
                    }
                    $('#ceEmpresa').val($('#ceSelEmpresa').val());
                    $('#ceSucursalForm').val(suc);
                    $b.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Entrando…');
                    $('#ceSelEmpresa, #ceSelSucursal').prop('disabled', true);
                });
                });
            </script>

        <?php endif; /* v1.77.0: fin de la barra del garzón */ ?>
        </header> <!-- /. main header -->


        <!-- /.content-wrapper -->
        <div class="content-wrapper">
        <?php if (!empty($modo_garzon)) : /* v1.77.0: equipo de garzones: quién atiende y Salir, arriba y a todo el ancho. v1.78.0: diseño nuevo */
            $__gzNombre = (string)$modo_garzon['nombre'];
            $__gzPartes = preg_split('/\s+/u', trim($__gzNombre), -1, PREG_SPLIT_NO_EMPTY);
            $__gzIni = mb_strtoupper(mb_substr($__gzPartes[0] ?? '?', 0, 1) . (isset($__gzPartes[1]) ? mb_substr($__gzPartes[1], 0, 1) : ''), 'UTF-8'); ?>
            <div class="garzon-barra" role="banner" aria-label="Equipo de garzones">
                <div class="garzon-barra-quien">
                    <span class="garzon-avatar" aria-hidden="true"><?php echo htmlspecialchars($__gzIni, ENT_QUOTES, 'UTF-8'); ?></span>
                    <span><small id="garzonSaludo">Hola</small>
                    <b><?php echo htmlspecialchars($__gzNombre, ENT_QUOTES, 'UTF-8'); ?></b>
                    <small class="garzon-rol"><i class="fa fa-user" aria-hidden="true"></i> Garzón<?php echo $modo_garzon['sucursal'] !== '' ? ' · <i class="fa fa-map-marker" aria-hidden="true"></i> ' . htmlspecialchars($modo_garzon['sucursal'], ENT_QUOTES, 'UTF-8') : ''; ?></small></span>
                </div>
                <div class="garzon-reloj" aria-hidden="true"><span id="garzonHora">--:--</span><small id="garzonFecha"></small></div>
                <?php $__gzMenu = !empty($modo_garzon['menu']); /* v1.79.0: abierto desde el menú: vuelve al menú */ ?>
                <a class="garzon-barra-salir" id="btnSalirGarzon" href="<?php echo htmlspecialchars($__gzMenu ? $modo_garzon['menu'] : $modo_garzon['salir'], ENT_QUOTES, 'UTF-8'); ?>"<?php echo $__gzMenu ? ' title="Sale del modo garzón y vuelve al menú"' : ''; ?>>
                    <i class="fa fa-<?php echo $__gzMenu ? 'th-large' : 'sign-out'; ?>" aria-hidden="true"></i> <?php echo $__gzMenu ? 'Volver al menú' : 'Salir'; ?>
                </a>
            </div>
            <script>
                (function () {
                    var D = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'], M = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
                    function dos(n) { return (n < 10 ? '0' : '') + n; }
                    function pintar() {
                        var d = new Date(), h = d.getHours();
                        document.getElementById('garzonHora').textContent = dos(h) + ':' + dos(d.getMinutes());
                        document.getElementById('garzonFecha').textContent = D[d.getDay()] + ' ' + d.getDate() + ' ' + M[d.getMonth()];
                        document.getElementById('garzonSaludo').textContent = h >= 5 && h < 12 ? 'Buenos días' : (h >= 12 && h < 20 ? 'Buenas tardes' : 'Buenas noches');
                    }
                    pintar(); setInterval(pintar, 15000);
                })();
            </script>
            <style>
                html body .resto-layout > .main-header { display: none !important; }
                html body .content-wrapper, html body .main-footer { margin-left: 0 !important; padding-left: 0 !important; width: auto !important; left: 0 !important; }
                .garzon-barra { display: flex; align-items: center; justify-content: space-between; gap: 14px; padding: 12px 22px; color: #fff;
                    background: linear-gradient(120deg, #1f3a14, #3d6b20 55%, #568c30); box-shadow: 0 4px 18px rgba(31, 58, 20, .35);
                    position: sticky; top: 0; z-index: 1030; }
                .garzon-barra-quien { display: flex; align-items: center; gap: 12px; min-width: 0; }
                .garzon-barra-quien > span:last-child { display: flex; flex-direction: column; line-height: 1.2; min-width: 0; }
                .garzon-barra-quien b { font-size: 19px; letter-spacing: .3px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
                .garzon-barra-quien small { font-size: 12px; opacity: .9; }
                .garzon-avatar { flex: 0 0 50px; height: 50px; border-radius: 50%; display: flex; align-items: center; justify-content: center;
                    font-size: 19px; font-weight: 800; background: rgba(255, 255, 255, .18); border: 2px solid rgba(255, 255, 255, .55); }
                .garzon-reloj { display: flex; flex-direction: column; align-items: center; line-height: 1.1; }
                .garzon-reloj span { font-size: 26px; font-weight: 300; font-variant-numeric: tabular-nums; }
                .garzon-reloj small { font-size: 12px; opacity: .9; }
                .garzon-barra-salir { min-height: 46px; min-width: 116px; padding: 0 18px; border-radius: 12px; font-size: 16px; font-weight: 700; color: #1f3a14;
                    background: #fff; display: inline-flex; align-items: center; justify-content: center; gap: 8px; text-decoration: none; box-shadow: 0 2px 8px rgba(0, 0, 0, .2); }
                .garzon-barra-salir:hover, .garzon-barra-salir:focus { color: #1f3a14; background: #eef6e8; text-decoration: none; }
                .garzon-barra-salir:focus-visible { outline: 3px solid #a6dc7c; outline-offset: 2px; }
                @media (max-width: 640px) { .garzon-reloj { display: none; } .garzon-barra { padding: 10px 12px; } .garzon-avatar { flex-basis: 42px; height: 42px; font-size: 16px; } }
            </style>
        <?php endif; ?>
            <div class="container">
                <!-- main content -->
                <div class="content">

        <div id="appAlert" class="app-alert" role="alert" aria-live="polite" aria-hidden="true">
        <button class="app-alert__close" aria-label="Cerrar notificación">&times;</button>
      <i id="appAlertIcon" class="fa" aria-hidden="true" style="display:none"></i>
      <img id="appAlertImg" class="app-alert__img" alt="" style="display:none">
      <div class="app-alert__content">
        <h4 id="appAlertTitle"></h4>
        <span id="appAlertBody"></span>
      </div>
    </div>
