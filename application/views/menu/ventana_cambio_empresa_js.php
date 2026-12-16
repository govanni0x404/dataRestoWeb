<?php defined('BASEPATH') or exit('No direct script access allowed');
/* JavaScript de la ventana Cambiar empresa / Cambiar sucursal (jQuery se carga en menuFooter.php).
   Se incluye desde views/menuTop.php (include: comparte sus variables). */ ?>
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
    // v1.100.0 (pedido del usuario: "que sea para cada situación"): mensaje bajo las listas según la empresa elegida
    //  - una sola sucursal, - varias sucursales en la misma base, - una base de datos por sucursal (mismo RUT)
    var ceNota = function (lista, sinDatos) {
        var $n = $('#ceNota'), otra = ceEsActual() === false, nombre = $.trim($('#ceSelEmpresa option:selected').text().replace(/ \(actual\)$/, ''));
        var conOtraBase = $.grep(lista, function (x) { return !!x.otra_base; }).length, n = lista.length, icono, t;
        if (sinDatos) { $n.prop('hidden', true); return; }
        if (conOtraBase) {
            icono = 'fa-database';
            t = nombre + ' trabaja con una base de datos por sucursal (' + n + ' sucursales). Cada una tiene sus propias ventas, stock y cajas. '
                + 'Al elegir una sucursal con «(otra base de datos)» entras a esa base, como al cambiar de empresa.';
        } else if (n > 1) {
            icono = 'fa-sitemap';
            t = nombre + ' tiene ' + n + ' sucursales en la misma base de datos. '
                + (otra ? 'Eliges con cuál entras; después puedes cambiar de sucursal sin salir. '
                        : 'Cambiar de sucursal cambia lo que ves en reportes, bodegas y compras. ')
                + 'Cada caja trabaja siempre con su propia sucursal (la de Control de cajas).';
        } else {
            icono = 'fa-map-marker';
            t = nombre + ' tiene una sola sucursal: ' + (otra ? 'entras directo a ella.' : 'trabajas siempre en ella.');
        }
        if (otra) t += ' Al cambiar de empresa vuelves al Dashboard.';
        $n.find('i').attr('class', 'fa ' + icono);
        $n.find('span').text(t);
        $n.prop('hidden', false);
    };
    $('#modalCambioClienteSucursal').data('ceNota', ceNota);   // para las pruebas de navegador (caso de una sola sucursal)
    var cePintarSucursales = function (lista, elegida, unica) {
        ceNota(lista, !!unica);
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
    // v1.99.0 (pedido del usuario): el nombre del cliente (razón social) va aparte, bajo la lista de empresas
    var ceMostrarCliente = function () {
        var $o = $('#ceSelEmpresa option:selected'), c = $o.attr('data-cliente') || '';
        var nombre = $.trim($o.text().replace(/ \(actual\)$/, ''));
        $('#ceCliente').prop('hidden', !c).find('span').text(c);
        // v1.101.0: columna derecha (empresa elegida) y tarjeta marcada en la lista
        $('#ceElegidaNombre').text(nombre);
        $('#ceAvatarElegida').text(ceIniciales(nombre));
        $('#ceListaEmpresas .ce-empresa').each(function () {
            $(this).attr('aria-checked', String($(this).data('id')) === String($o.val()) ? 'true' : 'false');
        });
    };
    // v1.101.0 (pedido del usuario: "un buscador en el select de empresas"): tarjetas a partir de #ceSelEmpresa
    var ceSinTildes = function (t) { return String(t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); };
    var ceListar = function () {
        var $l = $('#ceListaEmpresas').empty(), elegida = $('#ceSelEmpresa').val();
        $('#ceSelEmpresa option').each(function () {
            var id = $(this).val(), actual = id === ceIdActual, cliente = $(this).attr('data-cliente') || '';
            var nombre = $.trim($(this).text().replace(/ \(actual\)$/, ''));
            var $b = $('<button type="button" class="ce-empresa" role="radio">').attr('data-id', id).attr('aria-checked', id === elegida ? 'true' : 'false')
                .attr('data-buscar', ceSinTildes(nombre + ' ' + cliente));
            $b.append($('<span class="ce-avatar" aria-hidden="true">').text(ceIniciales(nombre)));
            var $t = $('<span class="ce-textos">').append($('<b>').text(nombre));
            if (cliente) $t.append($('<small>').text(cliente));
            $b.append($t);
            if (actual) $b.append('<span class="ce-insignia"><i class="fa fa-map-marker"></i> Actual</span>');
            $l.append($b);
        });
        var n = $('#ceSelEmpresa option').length;
        $('#ceCuentaEmpresas').text(n > 1 ? '(' + n + ')' : '');
        ceFiltrar();
    };
    var ceFiltrar = function () {
        var q = ceSinTildes($.trim($('#ceBuscarEmpresa').val() || '')), vistas = 0;
        $('#ceListaEmpresas .ce-empresa').each(function () {
            var ok = !q || $(this).attr('data-buscar').indexOf(q) !== -1;
            $(this).prop('hidden', !ok);
            if (ok) vistas++;
        });
        $('#ceSinResultado').prop('hidden', vistas > 0 || !q).find('span').text($('#ceBuscarEmpresa').val() || '');
    };
    $(document).on('input', '#ceBuscarEmpresa', ceFiltrar);
    $(document).on('keydown', '#ceBuscarEmpresa', function (ev) {
        // Enter elige la primera empresa que coincide (no envía el formulario)
        if (ev.key !== 'Enter') return;
        ev.preventDefault();
        $('#ceListaEmpresas .ce-empresa:not([hidden])').first().trigger('click');
    });
    $(document).on('click', '#ceListaEmpresas .ce-empresa', function () {
        var id = String($(this).data('id'));
        if ($('#ceSelEmpresa').val() !== id) $('#ceSelEmpresa').val(id).trigger('change');
    });
    var ceCargarSucursales = function () {
        var id = $('#ceSelEmpresa').val();
        ceMostrarCliente();
        ceAviso('', '');
        if (id === ceIdActual) { cePintarSucursales(ceSucsActual, ceSucActual); return; }
        if (ceCache[id]) { cePintarSucursales(ceCache[id].sucursales, ceCache[id].por_defecto); return; }
        $('#ceSelSucursal').empty().append('<option value="">Buscando sucursales…</option>').prop('disabled', true);
        $('#ceNota').prop('hidden', true);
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
        $('#ceBuscarEmpresa').val('');
        ceListar();
        ceMostrarCliente();
        cePintarSucursales(ceSucsActual, ceSucActual);
        if (!ceSuper) return;
        $e.prop('disabled', true);
        ceAviso('fa-spinner fa-spin', 'Buscando tus empresas en la intranet…');
        $.ajax({ url: '<?php echo base_url() ?>index.php/Login/empresasCambio', dataType: 'json', cache: false })
            .done(function (r) {
                $e.prop('disabled', false);
                if (!r || !r.ok) { ceAviso('fa-exclamation-triangle', (r && r.mensaje) || 'No se pudo cargar la lista de empresas.', true); return; }
                // La empresa actual toma el nombre de fantasía y el cliente de la intranet (sesiones de antes no los traen)
                $.each(r.empresas, function (i, x) {
                    if (!x.actual) return;
                    $e.find('option[value="' + ceIdActual + '"]').text((x.titulo || x.nombre) + ' (actual)').attr('data-cliente', x.cliente || '');
                    $('#modalCambioClienteSucursal .ce-actual b').text(x.titulo || x.nombre);
                    $('#ceAvatarActual').text(ceIniciales(x.titulo || x.nombre));
                    $('#modalCambioClienteSucursal .ce-cliente-actual').prop('hidden', !x.cliente).find('span').text(x.cliente || '');
                });
                var otras = $.grep(r.empresas, function (x) { return !x.actual; });
                ceListar();
                ceMostrarCliente();
                if (!otras.length) { ceAviso('fa-building-o', 'No hay otras empresas: este correo no tiene acceso web a DataRestoWeb en otra empresa (se crea en la intranet, con «Permite cambio conexión»).'); return; }
                $.each(otras, function (i, x) {
                    var t = x.titulo || x.nombre;
                    $e.append($('<option>').val(x.id_cliente).attr('data-cliente', x.cliente || '').text(t));
                });
                ceAviso('', '');
                ceListar();
                ceMostrarCliente();
                setTimeout(function () { $('#ceBuscarEmpresa').trigger('focus'); }, 50);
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
