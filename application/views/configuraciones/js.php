<?php /* v1.21.0: cliente del agente de impresión de este equipo, para "Probar gaveta" */ ?>
<script>
    window.LOCAL_PRINT_CONFIG = Object.assign({}, window.LOCAL_PRINT_CONFIG || {},
        <?php echo json_encode(array('baseUrl' => $impresion_local['url'] ?? 'http://localhost:5050', 'apiKey' => $impresion_local['clave'] ?? ''), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>);
</script>
<script src="<?php echo base_url() ?>assets/js/impresion-local/LocalPrintClient.js?v=2"></script>
<script src="<?php echo base_url() ?>assets/js/impresion-local/printerJob.js?v=1"></script>
<script src="<?php echo base_url() ?>assets/js/impresion-local/impresionLocal.js?v=4"></script>
<script>
    var base_url = "<?php echo base_url(); ?>";

    function cargarCombosComuna() {
        $.ajax({
            url: base_url + "index.php/Comuna/ListarComunas",
            type: "POST",
            data: { id: "" },
            dataType: "json"
        }).done(function(obj) {
            console.log("Comunas recibidas:", obj);
            var opciones = '<option value="0">Seleccione la comuna</option>';
            if (!obj || obj.length === 0) {
                console.warn("El servidor no devolvió comunas. Verifica que la tabla 'comuna' tenga datos en esta base.");
            }
            $.each(obj, function(index, v) {
                opciones += '<option value="' + v.id_comuna + '">' + v.nombre_comuna + '</option>';
            });

            $('#cboIdComuna, #cboIdComunaSucursal, #cboIdComunaSii').each(function() {
                var $select = $(this);
                var seleccionado = $select.data('selected');
                $select.html(opciones);
                if (seleccionado) {
                    $select.val(String(seleccionado));
                }
                $select.select2();
            });
        }).fail(function(xhr, status, error) {
            console.error("Error al cargar comunas:", status, error, xhr.responseText);
        });
    }

    // Probar envío: manda un correo de prueba a los correos escritos (aunque no se haya grabado) con el servidor de correo
    // del sistema guardado en la base
    $(document).on('click', '#btnProbarCorreo', function () {
        var $b = $(this), correos = $.trim($('#txtCorreosInforme').val());
        if (!correos) { swal('Atención', 'Escribe al menos un correo', 'warning'); return; }
        $b.prop('disabled', true).text('Enviando…');
        $.ajax({ url: base_url + 'index.php/Configuraciones/probarCorreo', type: 'POST', dataType: 'json', data: { correos: correos } })
            .done(function (r) { swal(r.ok ? 'Correo enviado' : 'No se pudo enviar', r.detalle, r.ok ? 'success' : 'error'); })
            .fail(function (x) { swal('No se pudo enviar', (x.responseJSON && x.responseJSON.detalle) || 'Error al enviar el correo', 'error'); })
            .always(function () { $b.prop('disabled', false).text('Probar envío'); });
    });

    // v1.21.0: Probar gaveta. Pide al servidor la impresora (la elegida arriba, aunque no esté grabada, o la de la caja)
    // y le manda el pulso de apertura al agente de impresión de este equipo, como el botón "Abrir gaveta" de la Caja.
    $(document).on('click', '#btnProbarGaveta', function () {
        var $b = $(this), html = $b.html();
        if (!window.ImpresionLocal) { swal('No se pudo probar', 'No se cargó el cliente de impresión local. Recarga la página.', 'error'); return; }
        var plano = function (t) { return $('<div>').html(String(t == null ? '' : t)).text(); };
        var listo = function () { $b.prop('disabled', false).html(html); };
        $b.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Abriendo…');
        $.ajax({ url: base_url + 'index.php/Configuraciones/destinoGaveta', type: 'POST', dataType: 'json',
                 data: { impresora: $('select[name="nombre_impresora_cierre"]').val() || '' } })
            .done(function (r) {
                ImpresionLocal.imprimir(r.destino, [{ accion: 'abrir_gaveta', valor: '' }], { tiempo: 15000 }).then(function () {
                    swal('Gaveta abierta', 'Se mandó la orden a ' + r.destino.nombre + '. Si la gaveta no se abrió, revisa que el cable esté conectado a esa impresora.', 'success');
                }, function (e) {
                    swal('No se pudo abrir la gaveta', plano(ImpresionLocal.mensaje(e)), 'error');
                }).then(listo);
            })
            .fail(function (x) {
                swal('No se pudo abrir la gaveta', (x.responseJSON && x.responseJSON.error) || 'Error al buscar la impresora', 'error');
                listo();
            });
    });

    // v1.23.0: sin "Usar propina" las demás opciones de propina no aplican: se ven apagadas
    function pintarOpcionesPropina() {
        var usar = $('#chkUsarPropina').is(':checked');
        $('#opcionesPropina').css('opacity', usar ? 1 : .45).find('input').prop('disabled', !usar);
    }
    $(document).on('change', '#chkUsarPropina', pintarOpcionesPropina);
    $(pintarOpcionesPropina);

    function toggleMostrarClaveAdmin() {
        var input = document.getElementById('txtclaveAdmin');
        var chk = document.getElementById('chkMostrarClaveAdmin');
        if (!input || !chk) return;
        input.type = chk.checked ? 'text' : 'password';
    }

    function openTab(evt, tabName) {
        var i, tabcontent, tablinks;
        tabcontent = document.getElementsByClassName("tab");
        for (i = 0; i < tabcontent.length; i++) {
            tabcontent[i].className = tabcontent[i].className.replace(" active", "");
        }
        tablinks = document.getElementsByClassName("tablink");
        for (i = 0; i < tablinks.length; i++) {
            tablinks[i].className = tablinks[i].className.replace(" active", "");
        }
        document.getElementById(tabName).className += " active";
        evt.currentTarget.className += " active";
    }

    // ---------- Folios electrónicos (Cloud Apps) ----------
    function miles(n) {
        return Number(n || 0).toLocaleString('es-CL');
    }

    function consultarFolios($fila) {
        var $estado = $fila.find('.f-estado');
        var $btn = $fila.find('.btn-folios').prop('disabled', true);
        $fila.find('.f-rango, .f-ultimo, .f-disp, .f-vence').text('…');
        $estado.attr('class', 'f-estado text-muted').text('Consultando…');
        return $.ajax({
            type: 'POST',
            url: base_url + 'index.php/Configuraciones/obtenerFolios',
            dataType: 'json',
            data: {
                tipo: $fila.data('tipo'),
                proveedor: $('input[name="proveedor_dte"]:checked').val() || '2',
                tipo_auth: $('#cboTipoAuthDte').val() || 'basic',
                usuario: $('#txtUsuarioDte').val(),
                clave: $('#txtClaveDte').val(),
                token: $('#txtTokenDte').val() || '',
                terminal: $('#txtTerminalDte').val()
            }
        }).done(function (r) {
            if (!r.ok) {
                $fila.find('.f-rango, .f-ultimo, .f-disp, .f-vence').text('—');
                $estado.attr('class', 'f-estado text-danger').html('<i class="fa fa-times-circle"></i> ' + $('<span>').text(r.mensaje).html());
                return;
            }
            var rangos = $.map(r.rangos, function (x) { return miles(x.desde) + ' – ' + miles(x.hasta); });
            var ultimos = $.map(r.rangos, function (x) { return x.ultimo ? miles(x.ultimo) : '—'; });
            var vence = $.map(r.rangos, function (x) { return x.vence || '—'; });
            $fila.find('.f-rango').text(rangos.join(', '));
            $fila.find('.f-ultimo').text(ultimos.join(', '));
            $fila.find('.f-disp').html('<b>' + miles(r.disponibles) + '</b>');
            $fila.find('.f-vence').text(vence.join(', '));
            // Pocos folios: aviso para pedir más antes de quedarse sin documentos
            var pocos = r.disponibles < 50;
            $estado.attr('class', 'f-estado ' + (pocos ? 'text-warning' : 'text-success'))
                .html('<i class="fa ' + (pocos ? 'fa-exclamation-triangle' : 'fa-check-circle') + '"></i> '
                    + (r.disponibles === 0 ? 'Sin folios disponibles' : (pocos ? 'Quedan pocos folios' : 'Folios OK')));
            // v1.108.0: base recién subida desde el POS: el contador de ventas se adelantó para no repetir números internos
            if (r.ajuste_contador && r.ajuste_contador.mensaje) {
                if (!$('#avisoAjusteContador').length) $('#tablaFoliosDte').after('<div class="alert alert-info" id="avisoAjusteContador" style="margin-top:10px"></div>');
                $('#avisoAjusteContador').html('<i class="fa fa-sort-numeric-asc"></i> ' + $('<span>').text(r.ajuste_contador.mensaje).html());
            }
        }).fail(function (xhr) {
            $fila.find('.f-rango, .f-ultimo, .f-disp, .f-vence').text('—');
            $estado.attr('class', 'f-estado text-danger').text(xhr.status === 401 ? 'Sesión expirada' : 'Error al consultar');
        }).always(function () {
            $btn.prop('disabled', false);
        });
    }

    $(document).ready(function() {
        cargarCombosComuna();

        // El usuario de Cloud Apps debe ser el RUT de esta empresa (cada cliente tiene el suyo)
        var rutEmpresaDte = <?php echo json_encode(!empty($empresa['rut_empresa']) ? number_format((float)$empresa['rut_empresa'], 0, '', '') . '-' . strtoupper(trim($empresa['dv_empresa'] ?? '')) : ''); ?>;
        function normalizarRut(r) { return String(r || '').replace(/[^0-9kK]/g, '').toUpperCase().replace(/^0+/, ''); }
        function revisarUsuarioDte() {
            var u = $('#txtUsuarioDte').val();
            // La cuenta demo de Cloud Apps (66666666-6) sirve para pruebas en cualquier empresa
            var demo = normalizarRut(u) === '666666666';
            var distinto = rutEmpresaDte && u && !demo && normalizarRut(u) !== normalizarRut(rutEmpresaDte);
            $('#avisoUsuarioDte').remove();
            if (demo) {
                $('#txtUsuarioDte').after('<p class="help-block text-warning" id="avisoUsuarioDte"><i class="fa fa-flask"></i> '
                    + 'Cuenta de pruebas de Cloud Apps: los documentos salen como EMPRESA DEMO y no se envían al SII.</p>');
            } else if (distinto) {
                $('#txtUsuarioDte').after('<p class="help-block text-danger" id="avisoUsuarioDte"><i class="fa fa-exclamation-triangle"></i> '
                    + 'No coincide con el RUT de esta empresa (' + rutEmpresaDte + '). La caja no emitirá documentos con un RUT distinto.</p>');
            }
        }
        $('#txtUsuarioDte').on('input change', revisarUsuarioDte);
        revisarUsuarioDte();
        // Al vaciar el usuario con API Key, el campo se oculta recién al cambiar de campo (no mientras se escribe)
        $('#txtUsuarioDte').on('change', function () { mostrarAccesoDte(); });

        // Acceso facturación: Basic usa el usuario y la contraseña; X-API-Key, Bearer y Token, solo la API Key.
        // 04-12-2026: con API Key el usuario se oculta (se usa el RUT de esta empresa). Si tiene otro RUT guardado
        // (ej. la cuenta demo) se sigue mostrando, porque se usa ese: así lo que se ve es lo que se usa.
        function mostrarAccesoDte() {
            var tipo = $('#cboTipoAuthDte').val() || 'basic';
            var datamaule = $('input[name="proveedor_dte"]:checked').val() === '1';
            var u = $('#txtUsuarioDte').val();
            var otroRut = !!u && !!rutEmpresaDte && normalizarRut(u) !== normalizarRut(rutEmpresaDte);
            $('#grupoUsuarioDte').toggle(tipo === 'basic' || otroRut);
            $('#notaUsuarioApiKey').remove();
            if (tipo !== 'basic' && otroRut) {
                $('#txtUsuarioDte').before('<p class="help-block" id="notaUsuarioApiKey"><i class="fa fa-info-circle"></i> '
                    + 'Con API Key no hace falta el usuario: si lo dejas vacío se usa el RUT de esta empresa.</p>');
            }
            $('#grupoClaveDte').toggle(tipo === 'basic');
            $('#grupoTokenDte').toggle(tipo !== 'basic');
            $('#ayudaClaveDatamaule').toggle(tipo === 'basic' && datamaule);
            $('#lblProveedorDte').text(datamaule ? 'datamaule.cl' : 'Cloud Apps');
        }
        $('#cboTipoAuthDte').on('change', mostrarAccesoDte);
        $('input[name="proveedor_dte"]').on('change', mostrarAccesoDte);
        mostrarAccesoDte();

        $('#tablaFoliosDte').on('click', '.btn-folios', function () {
            consultarFolios($(this).closest('tr'));
        });
        // De a uno, para no saturar el servicio
        $('#btnFoliosTodos').on('click', function () {
            var $b = $(this).prop('disabled', true);
            var filas = $('#tablaFoliosDte tbody tr[data-tipo]').toArray();
            (function siguiente() {
                if (!filas.length) { $b.prop('disabled', false); return; }
                consultarFolios($(filas.shift())).always(siguiente);
            })();
        });

        $('#configForm').submit(function(e) {
            e.preventDefault();
            var $submitBtn = $(this).find('button[type="submit"]');
            $submitBtn.prop('disabled', true).text('Guardando...');
            
            $.ajax({
                type: 'POST',
                url: $(this).attr('action'),
                // 14-11-2026: se mandan los nombres de todas las casillas del formulario. El servidor apaga solo las que
                // están aquí y llegaron sin marcar; una casilla que no vino en el envío queda como estaba.
                data: $(this).serialize() + '&_casillas=' + encodeURIComponent($(this).find('input[type="checkbox"][name]:not(:disabled)').map(function () { return this.name; }).get().join(',')),
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        showAppAlert('success', 'Configuración guardada exitosamente');
                        location.reload();
                    } else if (response.status === 'parcial') {
                        // v1.79.1: quedó grabado todo menos lo que la base de esta empresa rechazó (queda a la vista hasta cerrarlo)
                        showAppAlert('warning', response.mensaje, { duration: 0 });
                        $submitBtn.prop('disabled', false).text('Grabar');
                    } else {
                        showAppAlert('error', response.mensaje || 'Error al guardar la configuración', response.mensaje ? { duration: 0 } : {});
                        $submitBtn.prop('disabled', false).text('Grabar');
                    }
                },
                error: function(xhr, status, error) {
                    console.error('Error:', xhr.responseText);
                    showAppAlert('error', (xhr.responseJSON && xhr.responseJSON.mensaje) || ('Error en la solicitud: ' + error));
                    $submitBtn.prop('disabled', false).text('Grabar');
                }
            });
        });
    });
</script>

<script>
    // ---------- Datos de la Empresa (11-11-2026): empresas de esta base y sus sucursales, con datos de la intranet ----------
    (function () {
        var url = base_url + 'index.php/Configuraciones/';
        var datos = { empresas: [], comunas: [] };
        var cargada = false, sincronizando = false;
        var empresaEditando = null, empresaSucursales = null;
        var etiquetas = { rut_empresa: 'RUT', dv_empresa: 'DV', razon_social: 'Razón social', nombre_fantasia: 'Nombre fantasía',
            codigo_actividad_economica: 'Código act. económica', giro: 'Giro', direccion_empresa: 'Dirección', id_comuna: 'Comuna',
            mail: 'Correo', telefono: 'Teléfono' };

        function esc(s) { return $('<div>').text(s == null ? '' : String(s)).html(); }
        function aviso(xhr, porDefecto) {
            var msg = (xhr && xhr.responseJSON && xhr.responseJSON.error) || porDefecto || 'No se pudo completar la operación';
            if (window.swal) swal('Error', msg, 'error'); else alert(msg);
        }
        function vacio(html) { $('#cuerpoEmpresas').html('<tr><td colspan="7" class="emp-vacio">' + html + '</td></tr>'); }
        function empresa(id) { return $.grep(datos.empresas, function (e) { return e.id === id; })[0]; }

        function pintar() {
            if (!datos.empresas.length) { vacio('<i class="fa fa-building-o"></i> No hay empresas registradas en esta base.'); return; }
            var h = '';
            $.each(datos.empresas, function (i, e) {
                var d = e.datos || {};
                var vigentes = $.grep(e.sucursales, function (s) { return s.vigente; }).length;
                var estado = e.id_cliente_intranet && e.estado === 'Datos de la intranet'
                    ? '<span class="emp-chip ok">Sincronizada</span>'
                    : (e.estado ? '<span class="emp-chip aviso">' + esc(e.estado) + '</span>' : '<span class="emp-chip">Sin consultar</span>');
                h += '<tr data-id="' + e.id + '">' +
                    '<td class="emp-rut">' + esc(e.rut || '—') + '</td>' +
                    '<td><span class="emp-nombre">' + esc(d.razon_social || '—') + '</span>' +
                        (d.nombre_fantasia ? '<span class="emp-sub">' + esc(d.nombre_fantasia) + '</span>' : '') +
                        (e.principal ? '<span class="emp-sub"><i class="fa fa-star"></i> Emite los documentos</span>' : '') + '</td>' +
                    '<td>' + esc(d.giro || '') + '</td>' +
                    '<td>' + esc(d.direccion_empresa || '') + (e.comuna ? '<span class="emp-sub">' + esc(e.comuna) + '</span>' : '') + '</td>' +
                    '<td class="text-center">' + vigentes + '</td>' +
                    '<td>' + estado + (e.sincronizada ? '<span class="emp-sub">' + esc(e.sincronizada) + '</span>' : '') + '</td>' +
                    '<td class="emp-acciones">' +
                        '<button type="button" class="btn btn-default btn-sm emp-btn-datos"><i class="fa fa-pencil"></i> Datos</button>' +
                        '<button type="button" class="btn btn-primary btn-sm emp-btn-sucursales"><i class="fa fa-map-marker"></i> Sucursales (' + vigentes + ')</button>' +
                    '</td></tr>';
            });
            $('#cuerpoEmpresas').html(h);
            if (empresaSucursales) pintarSucursales(empresa(empresaSucursales));
        }

        function cargar() {
            return $.ajax({ url: url + 'empresas', dataType: 'json', cache: false }).done(function (r) {
                datos = r; cargada = true; pintar();
                if (r.sincronizar) sincronizar(true);
            }).fail(function (xhr) {
                vacio('<i class="fa fa-exclamation-triangle"></i> ' + esc((xhr.responseJSON && xhr.responseJSON.error) || 'No se pudieron cargar las empresas.'));
            });
        }

        function sincronizar(automatico) {
            if (sincronizando) return;
            sincronizando = true;
            var $b = $('#btnSincronizarEmpresas').prop('disabled', true);
            $b.find('i').addClass('fa-spin');
            $.ajax({ url: url + 'sincronizarEmpresas', type: 'POST', dataType: 'json' }).done(function (r) {
                datos = r; pintar();
                var ok = $.grep(r.resultado || [], function (x) { return x.ok; }).length;
                var malas = $.grep(r.resultado || [], function (x) { return !x.ok; });
                if (ok) toastr.success('Empresas actualizadas desde la intranet: ' + ok);
                if (malas.length && !automatico) toastr.warning($.map(malas, function (x) { return (x.rut || 'Empresa') + ': ' + x.mensaje; }).join(' · '));
            }).fail(function (xhr) {
                if (!automatico) aviso(xhr, 'No se pudo actualizar desde la intranet');
            }).always(function () {
                sincronizando = false;
                $b.prop('disabled', false).find('i').removeClass('fa-spin');
            });
        }

        // ---- Datos de una empresa ----
        function opcionesComuna(sel) {
            var h = '<option value="0">Seleccione la comuna</option>';
            $.each(datos.comunas || [], function (i, c) {
                h += '<option value="' + c.id_comuna + '"' + (+c.id_comuna === +sel ? ' selected' : '') + '>' + esc(c.nombre_comuna) + '</option>';
            });
            return h;
        }
        function abrirEmpresa(e) {
            empresaEditando = e.id;
            var d = e.datos || {};
            $('#tituloModalEmpresa').html('<i class="fa fa-building-o"></i> ' + esc(d.razon_social || 'Datos de la empresa'));
            $('#modalEmpresa .emp-de-intranet').remove();
            $('#modalEmpresa [data-campo]').each(function () {
                var $c = $(this), campo = $c.data('campo');
                var existe = $.inArray(campo, e.columnas) >= 0;
                var bloqueado = $.inArray(campo, e.bloqueados) >= 0;
                if ($c.is('select')) $c.html(opcionesComuna(d[campo] || 0));
                else $c.val(d[campo] == null ? '' : d[campo]);
                $c.prop('disabled', !existe || bloqueado).closest('.form-group').toggle(existe);
                if (bloqueado) $c.siblings('label').append('<span class="emp-de-intranet"><i class="fa fa-lock"></i> intranet</span>');
            });
            $('#ayudaModalEmpresa').html(e.id_cliente_intranet
                ? '<i class="fa fa-info-circle"></i> Los datos con <i class="fa fa-lock"></i> vienen de la intranet y se cambian allá. Aquí se completa lo que la intranet no trae.'
                    + (e.comuna_intranet && $.inArray('id_comuna', e.bloqueados) < 0 ? ' La comuna de la intranet (' + esc(e.comuna_intranet) + ') no calza con las comunas del sistema: elígela aquí.' : '')
                : '<i class="fa fa-info-circle"></i> Esta empresa aún no tiene datos de la intranet' + (e.estado ? ' (' + esc(e.estado) + ')' : '') + ': se editan aquí.');
            $('#btnGuardarEmpresa').prop('disabled', false);
            $('#modalEmpresa').modal('show');
        }
        $('#btnGuardarEmpresa').on('click', function () {
            var e = empresa(empresaEditando);
            if (!e) return;
            var cambios = {};
            $('#modalEmpresa [data-campo]').each(function () {
                var $c = $(this);
                if (!$c.prop('disabled')) cambios[$c.data('campo')] = $c.val();
            });
            var $b = $(this).prop('disabled', true);
            $.ajax({ url: url + 'guardarEmpresa', type: 'POST', dataType: 'json', data: { id: e.id, datos: cambios } }).done(function () {
                toastr.success('Datos de la empresa guardados');
                $('#modalEmpresa').modal('hide');
                cargar();
            }).fail(function (xhr) { aviso(xhr, 'No se pudieron guardar los datos'); }).always(function () { $b.prop('disabled', false); });
        });

        // ---- Sucursales de una empresa ----
        function pintarSucursales(e) {
            if (!e) return;
            $('#tituloModalSucursales').html('<i class="fa fa-map-marker"></i> Sucursales de ' + esc((e.datos && e.datos.razon_social) || e.rut));
            if (!e.sucursales.length) {
                $('#cuerpoSucursales').html('<tr><td colspan="7" class="emp-vacio">' + (e.id_cliente_intranet
                    ? 'La intranet no informa sucursales de esta empresa para esta base.'
                    : 'Sin datos de la intranet' + (e.estado ? ': ' + esc(e.estado) : '') + '. Pulsa «Actualizar desde la intranet».') + '</td></tr>');
                return;
            }
            var h = '';
            $.each(e.sucursales, function (i, s) {
                var comuna = s.comuna_calza
                    ? esc(s.comuna_local || s.comuna)
                    : '<select class="form-control emp-comuna">' + opcionesComuna(s.id_comuna) + '</select>'
                        + (s.comuna ? '<span class="emp-sub">Intranet: ' + esc(s.comuna) + '</span>' : '');
                var codigo = s.codigo_sii > 0
                    ? esc(s.codigo_sii) + '<span class="emp-sub">intranet</span>'
                    : '<input type="text" inputmode="numeric" maxlength="9" class="form-control emp-codigo" value="' + (s.codigo_sii_manual || '') + '" placeholder="Sin código">';
                h += '<tr data-id="' + s.id + '" class="' + (s.vigente ? '' : 'emp-no-vigente') + '">' +
                    '<td><span class="emp-nombre">' + esc(s.nombre) + '</span>' +
                        (s.nombre_fantasia && s.nombre_fantasia !== s.nombre ? '<span class="emp-sub">' + esc(s.nombre_fantasia) + '</span>' : '') +
                        (s.casa_matriz ? '<span class="emp-chip ok">Casa matriz</span>' : '') + '</td>' +
                    '<td>' + esc(s.direccion || '—') + '</td>' +
                    '<td>' + comuna + '</td>' +
                    '<td>' + esc(s.telefono || '') + '</td>' +
                    '<td>' + codigo + '</td>' +
                    '<td class="text-center">' + (s.cajas || 0) + '</td>' +
                    '<td class="text-center"><span class="emp-chip ' + (s.vigente ? 'ok">Sí' : '">No') + '</span></td>' +
                    '</tr>';
            });
            $('#cuerpoSucursales').html(h);
        }
        function guardarSucursal($tr) {
            var id = +$tr.data('id');
            var $codigo = $tr.find('.emp-codigo'), $comuna = $tr.find('.emp-comuna');
            var codigo = $.trim($codigo.val() || '');
            if (codigo !== '' && !/^\d{1,9}$/.test(codigo)) { aviso(null, 'El código SII de la sucursal es un número de hasta 9 dígitos'); return; }
            $tr.find('input, select').prop('disabled', true);
            $.ajax({ url: url + 'guardarSucursal', type: 'POST', dataType: 'json',
                data: { id: id, codigo_sii: codigo, id_comuna: $comuna.length ? $comuna.val() : 0 } }).done(function () {
                toastr.success('Sucursal guardada');
                var e = empresa(empresaSucursales);
                $.each(e ? e.sucursales : [], function (i, s) {
                    if (s.id !== id) return;
                    if ($codigo.length) s.codigo_sii_manual = codigo === '' ? 0 : +codigo;
                    if ($comuna.length) s.id_comuna = +$comuna.val();
                });
            }).fail(function (xhr) { aviso(xhr, 'No se pudo guardar la sucursal'); pintarSucursales(empresa(empresaSucursales)); })
              .always(function () { $tr.find('input, select').prop('disabled', false); });
        }
        $('#cuerpoSucursales').on('change', '.emp-codigo, .emp-comuna', function () { guardarSucursal($(this).closest('tr')); })
            .on('keydown', '.emp-codigo', function (ev) { if (ev.which === 13) { ev.preventDefault(); $(this).blur(); } });
        $('#modalSucursales').on('hidden.bs.modal', function () { empresaSucursales = null; });

        $('#cuerpoEmpresas').on('click', '.emp-btn-datos', function () {
            var e = empresa(+$(this).closest('tr').data('id'));
            if (e) abrirEmpresa(e);
        }).on('click', '.emp-btn-sucursales', function () {
            var e = empresa(+$(this).closest('tr').data('id'));
            if (!e) return;
            empresaSucursales = e.id;
            pintarSucursales(e);
            $('#modalSucursales').modal('show');
        });
        $('#btnSincronizarEmpresas').on('click', function () { sincronizar(false); });

        // Se carga al abrir la pestaña (y la intranet se consulta sola una vez por sesión)
        $(document).on('click', '.tablink', function () {
            if (!cargada && /'empresa'/.test($(this).attr('onclick') || '')) cargar();
        });
        $(function () { if ($('#empresa').hasClass('active')) cargar(); });
    })();
</script>
<script>
    // 04-12-2026: Configuraciones > Comandas a cocina (Configuraciones::comandas / guardarComandas, libraries/Kds_resto.php).
    // Se guarda al cambiar; los select no tienen name, así que no viajan con Grabar.
    (function () {
        var URL = '<?php echo base_url() ?>index.php/Configuraciones/';
        var SALE_EN = { papel: 'Papel', monitor: 'Monitor', ambos: 'Papel y monitor', ninguno: 'Ninguno (sin impresión)' };
        var cargada = false, ocupado = false;
        function esc(t) { return $('<span>').text(t == null ? '' : String(t)).html(); }
        function pintar(r) {
            var $av = $('#comandasAviso').removeClass('alert-warning alert-info alert-danger').hide().empty();
            $('#comandasTodos').toggle(!!(r.disponible && r.destinos.length));
            if (!r.disponible) {
                $av.addClass('alert-warning').text('Esta base todavía no tiene las migraciones del monitor de cocina: por ahora las comandas salen solo en papel, como siempre. Avísale a Datamaule.').show();
                $('#cuerpoComandas').html('<tr><td colspan="2" class="emp-vacio">Sin datos.</td></tr>');
                return;
            }
            var alMonitor = $.grep(r.destinos, function (d) { return d.sale_en === 'monitor' || d.sale_en === 'ambos'; }).length;
            if (alMonitor && !r.vinculado) {
                $av.addClass('alert-warning').html('<b>El monitor de cocina no está vinculado.</b> Las comandas de los destinos que dicen "Monitor" no salen en ninguna parte hasta que lo vincules en <a href="<?php echo base_url() ?>index.php/MonitorCocina">Herramientas &gt; Monitor de cocina</a>.').show();
            }
            var $t = $('#cuerpoComandas').empty();
            if (!r.destinos.length) $t.append('<tr><td colspan="2" class="emp-vacio">No hay destinos de impresión.</td></tr>');
            $.each(r.destinos, function (i, d) {
                var $sel = $('<select class="form-control cmd-sale-en">').attr('aria-label', 'Dónde sale ' + d.nombre);
                $.each(SALE_EN, function (k, n) { $sel.append($('<option>').val(k).text(n)); });
                $sel.val(d.sale_en).data('antes', d.sale_en);
                $t.append($('<tr>').attr('data-id', d.id).append($('<td>').text(d.nombre)).append($('<td>').append($sel)));
            });
        }
        function cargar() {
            cargada = true;
            $.ajax({ url: URL + 'comandas', dataType: 'json', cache: false }).done(pintar).fail(function (x) {
                $('#cuerpoComandas').html('<tr><td colspan="2" class="emp-vacio">' + esc((x.responseJSON && x.responseJSON.error) || 'No se pudieron cargar los destinos') + '</td></tr>');
            });
        }
        function guardar(datos, listo, fallo) {
            if (ocupado) return;
            ocupado = true;
            $('#cuerpoComandas select, #cboComandasTodos, #btnComandasTodos').prop('disabled', true);
            $.ajax({ url: URL + 'guardarComandas', type: 'POST', dataType: 'json', data: datos }).done(function (r) {
                ocupado = false;
                pintar(r);
                listo(r);
            }).fail(function (x) {
                ocupado = false;
                toastr.error((x.responseJSON && x.responseJSON.error) || 'No se pudo guardar');
                fallo();
            }).always(function () {
                $('#cuerpoComandas select, #cboComandasTodos').prop('disabled', false);
                $('#btnComandasTodos').prop('disabled', !$('#cboComandasTodos').val());
            });
        }
        $('#cuerpoComandas').on('change', '.cmd-sale-en', function () {
            var $s = $(this), id = $s.closest('tr').data('id'), v = $s.val();
            guardar({ id: id, sale_en: v }, function () { toastr.success('Guardado: ' + SALE_EN[v]); }, function () { $s.val($s.data('antes')); });
        });
        $('#cboComandasTodos').on('change', function () { $('#btnComandasTodos').prop('disabled', !this.value || ocupado); });
        $('#btnComandasTodos').on('click', function () {
            var v = $('#cboComandasTodos').val();
            if (!v) return;
            var texto = 'Todos los destinos de impresión quedan en "' + SALE_EN[v] + '", menos los que dicen Ninguno (sin impresión).' + (v === 'monitor' ? ' No se imprime ninguna comanda en papel.' : '');
            var hacer = function () {
                guardar({ todos: 1, sale_en: v }, function (r) {
                    toastr.success(r.cambiados + ' destino(s) en "' + SALE_EN[v] + '"');
                    $('#cboComandasTodos').val('');
                }, function () {});
            };
            if (!window.confirmarSistema) { if (window.confirm(texto)) hacer(); return; }
            window.confirmarSistema('¿Cambiar todos los destinos?', texto, 'Aplicar', hacer);
        });
        $(document).on('click', '.tablink', function () {
            if (!cargada && /'comandas'/.test($(this).attr('onclick') || '')) cargar();
        });
        // Desde Monitor de cocina se llega con #comandas: se abre esa pestaña
        $(function () {
            if (location.hash !== '#comandas') return;
            var b = $('.tablink').filter(function () { return /'comandas'/.test($(this).attr('onclick') || ''); })[0];
            if (b) b.click();
        });
    })();
</script>
<?php if (!empty($multisucursal)) : ?>
<script>
    // 05-12-2026 (multisucursal): Configuraciones > Sucursales (Configuraciones::multisucursal y guardados; models/Msucursales.php).
    // Se guarda al cambiar; los select no tienen name, así que no viajan con Grabar.
    (function () {
        var URL = '<?php echo base_url() ?>index.php/Configuraciones/';
        var cargada = false, ocupado = false, datos = null;
        var CAMPOS = [['id_bodega_venta', 'bodega'], ['id_bodega_compra', 'bodega'], ['id_bodega_merma', 'bodega'], ['id_lprecio', 'lista'], ['id_dimpresion_caja', 'destino']];
        function nombreDe(lista, id) { for (var i = 0; i < lista.length; i++) if (lista[i].id === id) return lista[i].nombre; return ''; }
        function opcionGeneral(campo) {
            var g = datos.general || {}, n = '';
            if (campo === 'id_bodega_venta') n = nombreDe(datos.bodegas, g.id_bodega_venta);
            if (campo === 'id_bodega_compra') n = nombreDe(datos.bodegas, g.id_bodega_compra);
            if (campo === 'id_bodega_merma') n = nombreDe(datos.bodegas, g.id_bodega_merma);
            if (campo === 'id_lprecio') n = nombreDe(datos.listas, g.id_lprecio);
            if (campo === 'id_dimpresion_caja') return 'La de Valores por defecto';
            return 'La general' + (n ? ' (' + n + ')' : '');
        }
        function selectSucursal(valor, vacio) {
            var $s = $('<select class="form-control input-sm">').append($('<option>').val(0).text(vacio));
            $.each(datos.sucursales, function (i, s) { $s.append($('<option>').val(s.id).text(s.nombre)); });
            return $s.val(valor).data('antes', valor);
        }
        function pintar(r) {
            datos = r;
            $('#sucAvisos').toggle(!!(r.avisos && r.avisos.length)).html($.map(r.avisos || [], function (a) { return $('<div>').text(a).prop('outerHTML'); }).join(''));
            var $t = $('#cuerpoSucConfig').empty();
            if (!r.disponible) { $t.append('<tr><td colspan="6" class="emp-vacio">Falta actualizar la base (migración de sucursales). Avísale a Datamaule.</td></tr>'); return; }
            $.each(r.sucursales, function (i, s) {
                var $tr = $('<tr>').attr('data-id', s.id).append($('<td>').append($('<b>').text(s.nombre))
                    .append($('<div class="cmd-sub">').text(s.cajas + ' caja(s) · ' + s.recintos + ' recinto(s) · ' + s.bodegas + ' bodega(s)')));
                $.each(CAMPOS, function (j, c) {
                    var $sel = $('<select class="form-control input-sm suc-campo">').attr('data-campo', c[0]).append($('<option>').val(0).text(opcionGeneral(c[0])));
                    var lista = c[1] === 'bodega' ? r.bodegas : (c[1] === 'lista' ? r.listas : r.destinos);
                    $.each(lista, function (k, o) {
                        if (c[1] === 'bodega' && o.id_sucursal > 0 && o.id_sucursal !== s.id) return;   // solo las de la sucursal y las centrales
                        $sel.append($('<option>').val(o.id).text(o.nombre + (c[1] === 'bodega' && !o.id_sucursal ? ' (central)' : '')));
                    });
                    $sel.val(s[c[0]] || 0).data('antes', s[c[0]] || 0);
                    $tr.append($('<td>').append($sel));
                });
                $t.append($tr);
            });
            var $r = $('#cuerpoSucRecintos').empty();
            $.each(r.recintos, function (i, x) {
                $r.append($('<tr>').attr('data-id', x.id).toggleClass('text-muted', !x.vigente)
                    .append($('<td>').text(x.nombre + (x.vigente ? '' : ' (no vigente)'))).append($('<td>').text(x.mesas))
                    .append($('<td>').append(selectSucursal(x.id_sucursal, 'Todas las sucursales').addClass('suc-recinto'))));
            });
            if (!r.recintos.length) $r.append('<tr><td colspan="3" class="emp-vacio">No hay recintos.</td></tr>');
            var $b = $('#cuerpoSucBodegas').empty();
            $.each(r.bodegas, function (i, x) {
                $b.append($('<tr>').attr('data-id', x.id).append($('<td>').text(x.nombre))
                    .append($('<td>').append(selectSucursal(x.id_sucursal, 'Central (todas)').addClass('suc-bodega'))));
            });
            if (!r.bodegas.length) $b.append('<tr><td colspan="2" class="emp-vacio">No hay bodegas.</td></tr>');
            $('#btnQuitarNumeracion').toggle(!!r.numeradas);
            var SALE = { papel: 'Papel', monitor: 'Monitor', ambos: 'Papel y monitor', ninguno: 'Ninguno' };
            var $i = $('#cuerpoSucImpresoras').empty();
            $.each(r.impresoras || [], function (k, x) {
                var $sale = $('<select class="form-control input-sm imp-sale">').append($('<option>').val('').text('Como el destino (' + (SALE[x.base.sale_en] || '') + ')'));
                $.each(SALE, function (v, t) { $sale.append($('<option>').val(v).text(t)); });
                $sale.val(x.sale_en || '');
                $i.append($('<tr>').attr({ 'data-d': x.id_dimpresion, 'data-s': x.id_sucursal })
                    .append($('<td>').text(x.destino)).append($('<td>').text(x.sucursal))
                    .append($('<td>').append($('<input class="form-control input-sm imp-ruta" maxlength="250">').val(x.ruta).attr('placeholder', x.base.ruta)))
                    .append($('<td>').append($('<input class="form-control input-sm imp-ip" maxlength="60">').val(x.ip).attr('placeholder', x.base.ip)))
                    .append($('<td>').append($('<input class="form-control input-sm imp-puerto" type="number" min="0" max="65535">').val(x.puerto || '').attr('placeholder', x.base.puerto || '')))
                    .append($('<td>').append($sale))
                    .append($('<td>').append('<button type="button" class="btn btn-orange btn-sm imp-guardar"><i class="fa fa-check"></i> Guardar</button>')));
            });
            if (!(r.impresoras || []).length) $i.append('<tr><td colspan="7" class="emp-vacio">No hay destinos de impresión.</td></tr>');
            // 05-12-2026 (decisión 3): bodegas equivalentes. Por sucursal, cada bodega de OTRA sucursal que usa la carta
            var $e = $('#cuerpoSucEquivalentes').empty();
            $.each(r.equivalentes || [], function (k, x) {
                var $sel = $('<select class="form-control input-sm suc-equivalente">').append($('<option>').val(0).text('La bodega de venta de la sucursal'));
                $.each(r.bodegas, function (j, o) {
                    if (o.id_sucursal > 0 && o.id_sucursal !== x.id_sucursal) return;   // de la sucursal o central
                    $sel.append($('<option>').val(o.id).text(o.nombre + (!o.id_sucursal ? ' (central)' : '')));
                });
                $sel.val(x.id_bodega_sucursal || 0).data('antes', x.id_bodega_sucursal || 0);
                $e.append($('<tr>').attr({ 'data-b': x.id_bodega, 'data-s': x.id_sucursal })
                    .append($('<td>').text(x.sucursal)).append($('<td>').text(x.bodega + ' (' + x.de + ')'))
                    .append($('<td>').append($sel)));
            });
            if (!(r.equivalentes || []).length) $e.append('<tr><td colspan="3" class="emp-vacio">Ninguna bodega de la carta es de una sucursal: no hace falta.</td></tr>');

        }
        function cargar() {
            cargada = true;
            $.ajax({ url: URL + 'multisucursal', dataType: 'json', cache: false }).done(pintar).fail(function (x) {
                $('#cuerpoSucConfig').html('<tr><td colspan="6" class="emp-vacio"></td></tr>').find('td').text((x.responseJSON && x.responseJSON.error) || 'No se pudieron cargar las sucursales');
            });
        }
        function guardar(metodo, datosPost, $sel, mensaje) {
            if (ocupado) { if ($sel) $sel.val($sel.data('antes')); return; }
            ocupado = true;
            $('#sucursales select, #sucursales button').prop('disabled', true);
            $.ajax({ url: URL + metodo, type: 'POST', dataType: 'json', data: datosPost }).done(function (r) {
                pintar(r);
                toastr.success(mensaje);
            }).fail(function (x) {
                if ($sel) $sel.val($sel.data('antes'));
                else if (datos) pintar(datos);   // casillas: vuelven a lo guardado
                toastr.error((x.responseJSON && x.responseJSON.error) || 'No se pudo guardar');
            }).always(function () {
                ocupado = false;
                $('#sucursales select, #sucursales button').prop('disabled', false);
            });
        }
        $('#cuerpoSucConfig').on('change', '.suc-campo', function () {
            var $s = $(this);
            guardar('guardarMultisucursal', { id_sucursal: $s.closest('tr').data('id'), campo: $s.data('campo'), valor: $s.val() }, $s, 'Guardado');
        });
        $('#cuerpoSucRecintos').on('change', '.suc-recinto', function () {
            var $s = $(this);
            guardar('recintoSucursal', { id_recinto: $s.closest('tr').data('id'), id_sucursal: $s.val() }, $s, 'Recinto guardado');
        });
        $('#cuerpoSucBodegas').on('change', '.suc-bodega', function () {
            var $s = $(this);
            guardar('bodegaSucursal', { id_bodega: $s.closest('tr').data('id'), id_sucursal: $s.val() }, $s, 'Bodega guardada');
        });
        $('#cuerpoSucImpresoras').on('click', '.imp-guardar', function () {
            var $tr = $(this).closest('tr');
            guardar('impresoraSucursal', { id_dimpresion: $tr.data('d'), id_sucursal: $tr.data('s'), ruta: $tr.find('.imp-ruta').val(),
                ip: $tr.find('.imp-ip').val(), puerto: $tr.find('.imp-puerto').val() || 0, sale_en: $tr.find('.imp-sale').val() }, null, 'Impresora de la sucursal guardada');
        });
        $('#cuerpoSucEquivalentes').on('change', '.suc-equivalente', function () {
            var $s = $(this), $tr = $s.closest('tr');
            guardar('bodegaEquivalente', { id_bodega: $tr.data('b'), id_sucursal: $tr.data('s'), id_bodega_sucursal: $s.val() }, $s, 'Bodega equivalente guardada');
        });

        $('#btnRecintosPorUso').on('click', function () {
            confirmar('¿Asignar los recintos según sus pedidos?', 'Cada recinto sin sucursal toma la sucursal de sus pedidos del último año, solo si no hay dudas. Los que ya tienen sucursal no cambian.', 'Asignar', function () {
                guardar('recintosPorUso', {}, null, 'Recintos revisados');
            });
        });
        function confirmar(titulo, texto, boton, hacer) {
            if (!window.confirmarSistema) { if (window.confirm(titulo + '\n' + texto)) hacer(); return; }
            window.confirmarSistema(titulo, texto, boton, hacer);
        }
        $('#btnNumerarMesas').on('click', function () {
            confirmar('¿Numerar las mesas?', 'Las mesas de cada sucursal quedan como Mesa 1, Mesa 2… por recinto. Los nombres puestos en el plano de mesas no cambian.', 'Numerar', function () {
                guardar('numerarMesas', {}, null, 'Mesas numeradas desde 1 en cada sucursal');
            });
        });
        $('#btnQuitarNumeracion').on('click', function () {
            confirmar('¿Volver a la numeración de siempre?', 'Cada mesa vuelve a mostrarse con su número de siempre.', 'Volver', function () {
                guardar('numerarMesas', { quitar: 1 }, null, 'Mesas con la numeración de siempre');
            });
        });
        $(document).on('click', '.tablink', function () {
            if (!cargada && /'sucursales'/.test($(this).attr('onclick') || '')) cargar();
        });
        $(function () {
            if (location.hash !== '#sucursales') return;
            var b = $('.tablink').filter(function () { return /'sucursales'/.test($(this).attr('onclick') || ''); })[0];
            if (b) b.click();
        });
    })();
</script>
<?php endif; ?>
<?php if (!empty($es_datamaule)) : /* 04-12-2026: solo el usuario DATAMAULE */ ?>
<script>
    // v1.27.0: Configuraciones > Respaldos (Configuraciones::respaldos / respaldarAhora / descargarRespaldo)
    (function () {
        var URL = '<?php echo base_url() ?>index.php/Configuraciones/';
        var cargada = false;
        function peso(b) {
            return b >= 1048576 ? (b / 1048576).toFixed(1).replace('.', ',') + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB';
        }
        function fecha(f) {   // 2026-11-21 04:00 -> 21-11-2026 04:00
            var p = String(f).split(' '), d = p[0].split('-');
            return d[2] + '-' + d[1] + '-' + d[0] + ' ' + (p[1] || '');
        }
        function pintar(r) {
            var $t = $('#cuerpoRespaldos').empty();
            $('#respaldoAviso').toggle(!r.pg_dump).text(r.pg_dump ? '' : (r.motivo || 'Este servidor no tiene pg_dump: no se pueden hacer respaldos. Pide que instalen el paquete postgresql-client.'));
            $('#btnRespaldarAhora').prop('disabled', !r.pg_dump);
            if (!r.respaldos.length) {
                $t.append('<tr><td colspan="3" class="emp-vacio">Todavía no hay respaldos.</td></tr>');
            }
            $.each(r.respaldos, function (i, x) {
                var $tr = $('<tr>');
                $tr.append($('<td>').text(fecha(x.fecha)).append(i === 0 ? ' <span class="label label-success">último</span>' : ''));
                $tr.append($('<td class="text-right">').text(peso(x.bytes)));
                // v1.27.1: con "download" el aviso de carga no se queda pegado (la página no cambia al descargar)
                $tr.append($('<td class="text-right">').append($('<a class="btn btn-default btn-sm"><i class="fa fa-download"></i> Descargar</a>')
                    .attr('href', URL + 'descargarRespaldo?archivo=' + encodeURIComponent(x.archivo)).attr('download', x.archivo)));
                $t.append($tr);
            });
            $('#respaldoTotal').html('<i class="fa fa-hdd-o"></i> ' + r.respaldos.length + ' respaldo(s), en total ' + peso(r.total || 0) + '.');
        }
        function cargar() {
            cargada = true;
            $.ajax({ url: URL + 'respaldos', dataType: 'json' }).done(pintar).fail(function (x) {
                $('#cuerpoRespaldos').html('<tr><td colspan="3" class="emp-vacio">' + $('<span>').text((x.responseJSON && x.responseJSON.error) || 'No se pudieron cargar los respaldos').html() + '</td></tr>');
            });
        }
        $('#btnRespaldarAhora').on('click', function () {
            var $b = $(this).prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Respaldando…');
            $.ajax({ url: URL + 'respaldarAhora', type: 'POST', dataType: 'json' }).done(function (r) {
                toastr.success('Respaldo listo (' + peso(r.bytes) + ', ' + String(r.segundos).replace('.', ',') + ' s)');
                $.ajax({ url: URL + 'respaldos', dataType: 'json' }).done(pintar);
            }).fail(function (x) {
                toastr.error((x.responseJSON && x.responseJSON.error) || 'No se pudo hacer el respaldo');
            }).always(function () { $b.prop('disabled', false).html('<i class="fa fa-floppy-o"></i> Respaldar ahora'); });
        });
        $(document).on('click', '.tablink', function () {
            if (!cargada && /'respaldos'/.test($(this).attr('onclick') || '')) cargar();
        });
    })();
</script>
<script>
    // 04-12-2026: Configuraciones > Migraciones (Configuraciones::migraciones / aplicarMigraciones, libraries/MigracionesResto.php)
    (function () {
        var URL = '<?php echo base_url() ?>index.php/Configuraciones/';
        var cargada = false, aplicando = false;
        var ORIGEN = { warmup: 'Al entrar', admin: 'Botón (Configuraciones)', reaplicar: 'Reaplicada (Configuraciones)', despliegue_cli: 'Consola (despliegue)', cli: 'Consola' };
        function esc(t) { return $('<span>').text(t == null ? '' : String(t)).html(); }
        function fecha(f) {   // 2026-12-04 06:00:12 -> 04-12-2026 06:00:12
            if (!f) return '';
            var p = String(f).split(' '), d = p[0].split('-');
            return d.length === 3 ? d[2] + '-' + d[1] + '-' + d[0] + ' ' + (p[1] || '') : String(f);
        }
        function version(v) {   // 20261204060000 -> 04-12-2026 06:00 (la versión es la fecha del archivo)
            v = String(v || '');
            if (!/^\d{14}$/.test(v)) return v || '—';
            return v.substr(6, 2) + '-' + v.substr(4, 2) + '-' + v.substr(0, 4) + ' ' + v.substr(8, 2) + ':' + v.substr(10, 2);
        }
        function duracion(ms) { return ms >= 1000 ? (ms / 1000).toFixed(1).replace('.', ',') + ' s' : (ms || 0) + ' ms'; }
        function dato(titulo, valor, title) {
            return '<div class="mig-dato"' + (title ? ' title="' + esc(title) + '"' : '') + '><b>' + esc(titulo) + '</b><span>' + valor + '</span></div>';
        }
        function pintar(r) {
            var pend = r.pendientes || [], filas = r.filas || [];
            // 10-12-2026: faltantes = número menor que la versión de la base y sin "ok" en la bitácora (se reaplican solas)
            var falt = r.faltantes || [], fut = r.futuras || [];
            var alDia = r.version_actual !== null && pend.length === 0 && falt.length === 0;
            var ultimoError = null;
            $.each(filas, function (i, f) { if (f.resultado === 'error') { ultimoError = f; return false; } if (f.resultado === 'ok') return false; });

            $('#migResumen').html(
                dato('Base', esc(r.base || '—')) +
                dato('Versión de la base', esc(r.version_actual === null ? 'sin tabla de versión' : version(r.version_actual)), r.version_actual || '') +
                dato('Versión del sistema', esc(version(r.objetivo)), r.objetivo) +
                dato('Pendientes', r.adelantada ? '<span class="emp-chip aviso">revisar</span>' : alDia ? '<span class="emp-chip ok">al día</span>' : '<span class="emp-chip aviso">' + (pend.length + falt.length) + '</span>')
            );

            // 04-12-2026: base con versión más alta que la última migración del sistema
            $('#migAdelantada').toggle(!!r.adelantada).html(r.adelantada
                ? '<b>La base dice estar en la versión ' + esc(version(r.version_actual)) + ', más nueva que la última migración de este sistema (' + esc(version(r.objetivo)) + ').</b> ' +
                  'La actualizó otra copia del sistema o se restauró de otra base. Por eso aquí no salen pendientes, pero a la base le pueden faltar migraciones de este sistema ' +
                  '(por ejemplo, las del monitor de cocina). Revisa la lista de abajo y reaplica las que falten.'
                : '');
            pintarSistema(r.sistema || [], !!r.adelantada);

            // 10-12-2026: archivos con fecha futura y migraciones que se reaplicarán solas
            var avisos = [];
            if (fut.length) {
                var ultima = fut[fut.length - 1];
                avisos.push('<b>Hay ' + fut.length + ' migración(es) con fecha futura</b> (la última: <code>' + esc(ultima.archivo) + '</code>). ' +
                    'Una migración nueva debe llevar un número mayor que ' + esc(ultima.version) + ': con uno menor, CI3 no la corre en las bases que ya aplicaron esas (Regla 8). ' +
                    'El sistema la reaplica sola al entrar, pero conviene numerarla bien.');
            }
            if (falt.length) {
                avisos.push('<b>' + falt.length + ' migración(es) con número menor que la versión de la base no figuran aplicadas</b>: se reaplican solas en el próximo ingreso, o ahora con Aplicar pendientes. ' +
                    $.map(falt, function (a) { return '<code>' + esc(a) + '</code>'; }).join(', '));
            }
            $('#migFuturas').toggle(avisos.length > 0).html(avisos.join('<br>'));

            var $av = $('#migAviso').removeClass('alert-danger alert-warning alert-info').hide().empty();
            if (!r.habilitadas) {
                $av.addClass('alert-warning').text('Las migraciones están deshabilitadas en config/migration.php: no se aplican al entrar ni con el botón.').show();
            } else if (r.freno) {
                $av.addClass('alert-danger').html('<b>La última actualización de la base falló</b> (' + r.freno.intentos + ' intento(s)). ' +
                    (r.freno.faltan > 0 ? 'Se reintenta cuando alguien entre al sistema, pasados ' + r.freno.faltan + ' s; o ahora con Aplicar pendientes.' : 'Se reintenta cuando alguien entre al sistema, o ahora con Aplicar pendientes.') +
                    (ultimoError ? '<br><small>' + esc(String(ultimoError.mensaje || ultimoError.archivo || '').substr(0, 300)) + '</small>' : ''));
                $av.show();
            } else if (pend.length) {
                $av.addClass('alert-info').html('Pendientes: ' + $.map(pend, function (p) { return '<code>' + esc(p.archivo) + '</code>'; }).join(', ')).show();
            }
            $('#btnAplicarMigraciones').prop('disabled', !r.habilitadas || !(pend.length || falt.length));
            pintarErrores(r.con_error || []);

            var $t = $('#cuerpoMigraciones').empty();
            if (!filas.length) {
                $t.append('<tr><td colspan="7" class="emp-vacio">Todavía no hay migraciones anotadas para esta base.</td></tr>');
            }
            // v1.118.1: un intento fallido que después se aplicó bien (filas: lo más nuevo primero) se marca como resuelto
            var aplicadaDespues = {};
            $.each(filas, function (i, f) {
                if (f.resultado !== 'ok' && f.archivo && aplicadaDespues[f.archivo] === undefined) aplicadaDespues[f.archivo] = false;
                if (f.resultado === 'ok' && f.archivo && aplicadaDespues[f.archivo] === undefined) aplicadaDespues[f.archivo] = f;
                f.resuelta = f.resultado !== 'ok' && f.archivo ? aplicadaDespues[f.archivo] || null : null;
            });
            $.each(filas, function (i, f) {
                var ok = f.resultado === 'ok';
                var $tr = $('<tr>');
                $tr.append($('<td>').text(fecha(f.fecha)));
                $tr.append($('<td class="mig-archivo">').text(f.archivo || '—'));
                $tr.append($('<td>').html(ok ? '<span class="emp-chip ok">aplicada</span>'
                    : f.resuelta ? '<span class="emp-chip" title="Un intento posterior la aplicó bien">falló, luego se aplicó</span>'
                    : '<span class="emp-chip error">falló</span>'));
                $tr.append($('<td>').text(ORIGEN[f.origen] || f.origen || ''));
                $tr.append($('<td class="text-right">').text(duracion(f.ms)));
                $tr.append($('<td>').text(f.usuario || ''));
                $tr.append($('<td class="text-right">').append($('<button type="button" class="btn btn-default btn-xs"><i class="fa fa-search"></i> Detalle</button>').on('click', function () {
                    var $sig = $tr.next('.mig-detalle');
                    if ($sig.length) { $sig.remove(); return; }
                    var dl = '<dl>' +
                        '<dt>Versión</dt><dd>' + esc(f.version || '—') + '</dd>' +
                        (f.version_antes || f.version_despues ? '<dt>Base antes → después</dt><dd>' + esc(f.version_antes || '—') + ' → ' + esc(f.version_despues || '—') + '</dd>' : '') +
                        (f.hash ? '<dt>MD5 del archivo</dt><dd>' + esc(f.hash) + '</dd>' : '') +
                        (f.ip ? '<dt>IP</dt><dd>' + esc(f.ip) + '</dd>' : '') +
                        '<dt>Fuente</dt><dd>' + (f.fuente === 'base' ? 'bitácora de la base' : 'registro del servidor (logs/migraciones_*.log)') + '</dd>' +
                        '</dl>';
                    var msg = f.mensaje ? '<pre>' + esc(f.mensaje) + '</pre>' : '<div class="emp-nota">Sin mensaje.</div>';
                    if (f.resuelta) msg += '<div class="emp-nota"><i class="fa fa-check"></i> Este intento falló, pero se volvió a aplicar bien el ' + esc(fecha(f.resuelta.fecha))
                        + ' (' + esc(ORIGEN[f.resuelta.origen] || f.resuelta.origen || '') + '). No hay nada pendiente: esta fila queda solo como historial.</div>';
                    $tr.after($('<tr class="mig-detalle">').append($('<td colspan="7">').html(dl + msg)));
                })));
                $t.append($tr);
            });
            $('#migNota').html('<i class="fa fa-info-circle"></i> ' + (r.tabla
                ? filas.length + ' registro(s), lo más nuevo primero.'
                : 'Esta base todavía no tiene la tabla de bitácora (llega con la migración 20261204060000): se muestra lo que hay en el registro del servidor.'));
        }
        // ---- v1.118.0 (pedido del usuario): migraciones con error y su SQL para copiar ----
        function pintarErrores(lista) {
            var $c = $('#cuerpoMigErrores').empty();
            // v1.118.1: si el archivo no está en este sistema (otra rama o versión) no hay SQL que armar: se explica aparte y no cuenta como error
            var ajenas = $.grep(lista, function (m) { return !m.existe; });
            lista = $.grep(lista, function (m) { return m.existe; });
            $('#migErrores').toggleClass('hay', lista.length > 0);
            $('#migErroresCuenta').text(lista.length).toggleClass('error', lista.length > 0).toggleClass('ok', !lista.length);
            if (!lista.length) $c.append('<div class="emp-nota"><i class="fa fa-check"></i> Ninguna migración de este sistema tiene error en esta base.</div>');
            $.each(ajenas, function (i, m) {
                $c.append($('<div class="mig-error ajena">')
                    .append($('<div class="mig-error-fila">')
                        .append($('<span class="mig-archivo">').text(m.archivo))
                        .append($('<small>').text(fecha(m.fecha) + (ORIGEN[m.origen] ? ' · ' + ORIGEN[m.origen] : '')))
                        .append('<span class="emp-chip">no es de esta versión</span>'))
                    .append($('<div class="emp-nota">').html('<i class="fa fa-info-circle"></i> Falló en esta base, pero el archivo no está en la carpeta de migraciones de este sistema '
                        + '(viene de otra rama o de una versión que ya no la trae). Por eso no hay SQL para ver: no hace falta ejecutar nada. '
                        + 'Si más adelante llega en una actualización, se aplicará sola al entrar.'))
                    .append(m.mensaje ? $('<pre class="mig-error-msg">').text(m.mensaje) : null));
            });
            $.each(lista, function (i, m) {
                var $b = $('<div class="mig-error">');
                var $fila = $('<div class="mig-error-fila">')
                    .append($('<span class="mig-archivo">').text(m.archivo))
                    .append($('<small>').text(fecha(m.fecha) + (ORIGEN[m.origen] ? ' · ' + ORIGEN[m.origen] : '')));
                var $ver = $('<button type="button" class="btn btn-default btn-sm"><i class="fa fa-code"></i> Ver SQL</button>');
                $fila.append($ver);
                $b.append($fila);
                if (m.mensaje) $b.append($('<pre class="mig-error-msg">').text(m.mensaje));
                var $sql = $('<div class="mig-sql">').hide();
                $b.append($sql);
                $ver.on('click', function () {
                    if ($sql.is(':visible')) { $sql.slideUp(120); $ver.html('<i class="fa fa-code"></i> Ver SQL'); return; }
                    $ver.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Armando…');
                    $.ajax({ url: URL + 'sqlMigracion', type: 'POST', dataType: 'json', data: { archivo: m.archivo } }).done(function (r) {
                        $sql.empty();
                        if (r.sql) {
                            var $ta = $('<textarea readonly spellcheck="false">').val(r.sql);
                            var $copiar = $('<button type="button" class="btn btn-success btn-sm"><i class="fa fa-clipboard"></i> Copiar SQL</button>').on('click', function () {
                                $ta[0].select();
                                var listo = function () { toastr.success('SQL copiado. Pégalo en pgAdmin o psql conectado a la base ' + (r.base || '') + '.'); };
                                if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(r.sql).then(listo, function () { document.execCommand('copy'); listo(); });
                                else { document.execCommand('copy'); listo(); }
                            });
                            $sql.append($ta).append($('<div class="mig-sql-barra">').append($copiar)
                                .append($('<span>').text(r.sentencias.length + ' sentencia(s). Después de ejecutarlo, usa Reaplicar para que quede anotada como aplicada.')));
                        } else {
                            $sql.append($('<div class="emp-nota">').html(r.ok ? '<i class="fa fa-check"></i> No hay nada que ejecutar: esta base ya tiene lo que hace la migración. Usa Reaplicar para que quede anotada como aplicada.'
                                : '<i class="fa fa-info-circle"></i> La migración no llegó a armar SQL.'));
                        }
                        if (r.error) $sql.append($('<pre class="mig-error-msg">').text('Al armarlo, la migración se detuvo: ' + r.error + (r.sql ? '\nEl SQL de arriba llega hasta ese punto.' : '')));
                        $sql.slideDown(120);
                        $ver.html('<i class="fa fa-eye-slash"></i> Ocultar SQL');
                    }).fail(function (x) {
                        toastr.error((x.responseJSON && x.responseJSON.error) || 'No se pudo armar el SQL');
                        $ver.html('<i class="fa fa-code"></i> Ver SQL');
                    }).always(function () { $ver.prop('disabled', false); });
                });
                $c.append($b);
            });
        }
        // ---- Reaplicar (04-12-2026) ----
        function pintarSistema(lista, abrir) {
            var $t = $('#cuerpoMigSistema').empty();
            $.each(lista, function (i, m) {
                var estado = m.resultado === 'ok' ? '<span class="emp-chip ok">aplicada</span> <small>' + esc(fecha(m.fecha)) + '</small>'
                    : m.resultado === 'error' ? '<span class="emp-chip error">falló</span> <small>' + esc(fecha(m.fecha)) + '</small>'
                    : '<span class="emp-chip">sin anotar</span>';
                var $tr = $('<tr>').attr('data-archivo', m.archivo);
                $tr.append($('<td>').append($('<input type="checkbox" class="mig-marca">').attr('aria-label', 'Reaplicar ' + m.archivo)));
                $tr.append($('<td class="mig-archivo">').text(m.archivo));
                $tr.append($('<td>').html(estado));
                $t.append($tr);
            });
            if (!lista.length) $t.append('<tr><td colspan="3" class="emp-vacio">No hay migraciones en la carpeta.</td></tr>');
            $('#migMarcarTodas').prop('checked', false);
            contarMarcadas();
            if (abrir) mostrarSistema(true);
        }
        function marcadas() { return $('#cuerpoMigSistema .mig-marca:checked').map(function () { return $(this).closest('tr').attr('data-archivo'); }).get(); }
        function contarMarcadas() {
            var n = marcadas().length;
            $('#cuerpoMigSistema tr').each(function () { $(this).toggleClass('mig-marcada', $(this).find('.mig-marca').prop('checked')); });
            $('#btnReaplicarMigraciones').prop('disabled', !n || aplicando).html('<i class="fa fa-play"></i> Reaplicar seleccionadas' + (n ? ' (' + n + ')' : ''));
        }
        function mostrarSistema(ver) {
            $('#migSistema').toggle(ver);
            $('#btnVerReaplicar').attr('aria-expanded', ver ? 'true' : 'false');
        }
        $('#btnVerReaplicar').on('click', function () { mostrarSistema(!$('#migSistema').is(':visible')); });
        $('#cuerpoMigSistema').on('change', '.mig-marca', contarMarcadas);
        $('#migMarcarTodas').on('change', function () { $('#cuerpoMigSistema .mig-marca').prop('checked', this.checked); contarMarcadas(); });
        function reaplicar(archivos) {
            if (aplicando) return;
            aplicando = true;
            var $b = $('#btnReaplicarMigraciones').prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Reaplicando…');
            $.ajax({ url: URL + 'reaplicarMigraciones', type: 'POST', dataType: 'json', data: { archivos: archivos } }).done(function (r) {
                var x = r.resultado || {};
                var n = (x.reaplicadas || []).length;
                if (x.ok) {
                    toastr.success('Se reaplicaron ' + n + ' migración(es)');
                } else if (x.ocupada) {
                    toastr.warning('Otro proceso está actualizando esta base. Prueba de nuevo en un momento.');
                } else {
                    toastr.error(x.error || 'La migración falló', n ? 'Se reaplicaron ' + n + ' y una falló' : 'No se pudo reaplicar');
                }
                aplicando = false;
                pintar(r);
                mostrarSistema(true);
            }).fail(function (x) {
                aplicando = false;
                toastr.error((x.responseJSON && x.responseJSON.error) || 'No se pudieron reaplicar las migraciones');
                contarMarcadas();
            });
        }
        $('#btnReaplicarMigraciones').on('click', function () {
            var lista = marcadas();
            if (!lista.length) return;
            var texto = 'Se vuelven a correr ' + lista.length + ' migración(es) en esta base, en orden, sin cambiar su versión. Conviene hacerlo con poco movimiento en la Caja.';
            if (!window.confirmarSistema) { if (window.confirm(texto)) reaplicar(lista); return; }
            window.confirmarSistema('¿Reaplicar las migraciones marcadas?', texto, 'Reaplicar', function () { reaplicar(lista); });
        });

        function cargar() {
            cargada = true;
            $('#btnRecargarMigraciones').prop('disabled', true);
            $.ajax({ url: URL + 'migraciones', dataType: 'json', cache: false }).done(pintar).fail(function (x) {
                $('#cuerpoMigraciones').html('<tr><td colspan="7" class="emp-vacio">' + esc((x.responseJSON && x.responseJSON.error) || 'No se pudieron cargar las migraciones') + '</td></tr>');
            }).always(function () { $('#btnRecargarMigraciones').prop('disabled', false); });
        }
        function aplicar() {
            if (aplicando) return;
            aplicando = true;
            var $b = $('#btnAplicarMigraciones').prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Aplicando…');
            $.ajax({ url: URL + 'aplicarMigraciones', type: 'POST', dataType: 'json' }).done(function (r) {
                var x = r.resultado || {};
                if (x.ok) {
                    toastr.success(x.aplicadas && x.aplicadas.length ? 'Se aplicaron ' + x.aplicadas.length + ' migración(es)' : 'La base ya estaba al día');
                } else if (x.ocupada) {
                    toastr.warning('Otro proceso está actualizando esta base. Prueba de nuevo en un momento.');
                } else {
                    toastr.error(x.error || 'La migración falló', 'No se pudo actualizar la base');
                }
                pintar(r);
            }).fail(function (x) {
                toastr.error((x.responseJSON && x.responseJSON.error) || 'No se pudieron aplicar las migraciones');
                cargar();
            }).always(function () {
                aplicando = false;
                $b.html('<i class="fa fa-play"></i> Aplicar pendientes');
            });
        }
        $('#btnRecargarMigraciones').on('click', cargar);
        $('#btnAplicarMigraciones').on('click', function () {
            var n = $('#migResumen .emp-chip.aviso').text();
            if (!window.confirmarSistema) { if (window.confirm('¿Aplicar las migraciones pendientes a esta base?')) aplicar(); return; }
            window.confirmarSistema('¿Aplicar las migraciones pendientes?',
                'Se aplican ' + (n || 'las') + ' migración(es) pendientes a esta base ahora mismo. Conviene hacerlo con poco movimiento en la Caja.',
                'Aplicar', aplicar);
        });
        $(document).on('click', '.tablink', function () {
            if (!cargada && /'migraciones'/.test($(this).attr('onclick') || '')) cargar();
        });
    })();
</script>
<?php endif; ?>
<script>
    // v1.29.1: botones (i) de Configuraciones. La explicación sale en una burbuja al pasar el mouse, al llegar con el
    // teclado (Tab) o al tocarlo (en el celular). Tocarlo de nuevo, tocar afuera o Esc la cierra. No marca la casilla.
    (function cfgInfo() {
        var burbuja = document.createElement('div'), actual = null, fijada = false;
        burbuja.id = 'cfgBurbuja';
        burbuja.setAttribute('role', 'tooltip');
        document.body.appendChild(burbuja);
        function ubicar(b) {
            var r = b.getBoundingClientRect(), w = burbuja.offsetWidth, h = burbuja.offsetHeight, m = 12;
            var x = Math.min(Math.max(m, r.left + r.width / 2 - w / 2), window.innerWidth - w - m);
            var y = r.bottom + 8;
            if (y + h > window.innerHeight - m && r.top - h - 8 > m) y = r.top - h - 8;
            burbuja.style.left = x + 'px';
            burbuja.style.top = y + 'px';
        }
        function mostrar(b, fijar) {
            if (actual && actual !== b) actual.setAttribute('aria-expanded', 'false');
            actual = b;
            fijada = !!fijar;
            burbuja.textContent = b.getAttribute('data-info');
            b.setAttribute('aria-expanded', 'true');
            b.setAttribute('aria-describedby', 'cfgBurbuja');
            ubicar(b);
            burbuja.classList.add('visible');
        }
        function ocultar() {
            if (actual) { actual.setAttribute('aria-expanded', 'false'); actual.removeAttribute('aria-describedby'); }
            actual = null;
            fijada = false;
            burbuja.classList.remove('visible');
        }
        document.addEventListener('click', function (e) {
            var b = e.target.closest ? e.target.closest('.cfg-info') : null;
            if (b) {
                e.preventDefault();   // dentro de una etiqueta: no marca ni desmarca la casilla
                e.stopPropagation();
                if (actual === b && fijada) ocultar(); else mostrar(b, true);
                return;
            }
            if (actual) ocultar();
        }, true);
        document.addEventListener('mouseover', function (e) {
            var b = e.target.closest ? e.target.closest('.cfg-info') : null;
            if (b && !fijada) mostrar(b, false);
        });
        document.addEventListener('mouseout', function (e) {
            var b = e.target.closest ? e.target.closest('.cfg-info') : null;
            if (b && b === actual && !fijada && !b.contains(e.relatedTarget)) ocultar();
        });
        document.addEventListener('focusin', function (e) {
            if (e.target.classList && e.target.classList.contains('cfg-info') && !fijada) mostrar(e.target, false);
        });
        document.addEventListener('focusout', function (e) {
            if (e.target === actual && !fijada) ocultar();
        });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && actual) ocultar(); });
        window.addEventListener('scroll', function () { if (actual) ubicar(actual); }, true);
        window.addEventListener('resize', function () { if (actual) ubicar(actual); });
    })();

    // ==================== v1.77.0: Garzones (equipos que muestran el PIN) ====================
    (function () {
        if (!document.getElementById('cardGarzones')) return;
        var URL = '<?php echo base_url() ?>index.php/Configuraciones/';
        function esc(t) { return $('<span>').text(t == null ? '' : String(t)).html(); }
        function msg(x, def) { return (x && x.responseJSON && x.responseJSON.error) || def; }
        function pintar(r) {
            var $l = $('#gzEquipos').empty();
            // v1.78.3: arriba solo los activos. v1.93.1 (pedido del usuario: "no es necesario verlo"): los desactivados ya no se
            // muestran (siguen en la base; si este equipo se vuelve a vincular, se reactiva el mismo)
            var activos = $.grep(r.equipos, function (e) { return e.vigente; }), inactivos = $.grep(r.equipos, function (e) { return !e.vigente; });
            if (!activos.length) $l.append('<span class="text-muted">Ningún equipo activo para garzones.</span>');
            var anterior = $.grep(inactivos, function (e) { return e.anterior; })[0];
            if (anterior && !$('#gzNombre').val()) $('#gzNombre').attr('placeholder', anterior.nombre + ' (este equipo, se vuelve a activar)');
            $.each(activos, function (i, e) {
                var info = (e.sucursal ? esc(e.sucursal) + ' · ' : '') + 'Creado ' + esc(e.creado) + (e.creado_por ? ' por ' + esc(e.creado_por) : '')
                    + (e.vigente ? (e.ultimo_uso ? ' · Último ingreso ' + esc(e.ultimo_uso) : ' · Sin ingresos') : ' · Desactivado ' + esc(e.baja));
                var $f = $('<div class="gz-equipo">').toggleClass('inactivo', !e.vigente)
                    .append('<div><b>' + esc(e.nombre) + '</b>' + (e.este || e.anterior ? ' <span class="label label-info">este equipo</span>' : '') + '<small>' + info + '</small></div>');
                if (e.vigente) $f.append($('<button type="button" class="btn btn-default btn-sm"><i class="fa fa-ban"></i> Desactivar</button>').data('id', e.id).data('nombre', e.nombre).addClass('gz-desactivar'));
                $l.append($f);
            });
            var $s = $('#gzSucursal').empty().toggle(r.sucursales.length > 0);
            if (r.sucursales.length) {
                $s.append('<option value="">Sucursal del equipo…</option>');
                $.each(r.sucursales, function (i, x) { $s.append($('<option>').val(x.id).text(x.nombre)); });
                if (r.sucursal_actual) $s.val(String(r.sucursal_actual));
            }
        }
        function cargar() {
            $.ajax({ url: URL + 'equiposGarzon', dataType: 'json', cache: false }).done(pintar).fail(function (x) {
                $('#gzEquipos').html('<span class="text-muted">' + esc(msg(x, 'No se pudieron cargar los equipos')) + '</span>');
            });
        }
        cargar();
        $('#btnVincularGarzon').on('click', function () {
            var $b = $(this);
            if ($('#gzSucursal').is(':visible') && !$('#gzSucursal').val()) { swal('Falta la sucursal', 'Elige la sucursal (local) donde queda este equipo.', 'warning'); return; }
            swal({ title: '¿Usar este equipo para garzones?', type: 'warning', showCancelButton: true, confirmButtonText: 'Sí, usarlo', cancelButtonText: 'Cancelar',
                text: 'Tu sesión se cierra y este navegador queda mostrando solo la pantalla del PIN de los garzones.\nPara volver al ingreso normal: en esa pantalla mantén presionado 3 segundos el ícono del restaurante y escribe la clave de administrador.' }, function (ok) {
                if (!ok) return;
                $b.prop('disabled', true);
                $.ajax({ url: URL + 'vincularEquipoGarzon', type: 'POST', dataType: 'json', data: { nombre: $('#gzNombre').val(), id_sucursal: $('#gzSucursal').val() || 0 } })
                    .done(function (r) { location.href = r.ir; })
                    .fail(function (x) { $b.prop('disabled', false); setTimeout(function () { swal('No se pudo', msg(x, 'No se pudo usar este equipo para garzones'), 'error'); }, 200); });
            });
        });
        $('#gzEquipos').on('click', '.gz-desactivar', function () {
            var id = $(this).data('id'), nombre = $(this).data('nombre');
            swal({ title: '¿Desactivar ' + nombre + '?', text: 'Ese equipo deja de mostrar la pantalla del PIN y vuelve al ingreso normal con correo y clave.', type: 'warning',
                showCancelButton: true, confirmButtonText: 'Desactivar', cancelButtonText: 'Cancelar' }, function (ok) {
                if (!ok) return;
                $.ajax({ url: URL + 'desactivarEquipoGarzon', type: 'POST', dataType: 'json', data: { id: id } })
                    .done(function () { toastr.success('Equipo desactivado'); cargar(); })
                    .fail(function (x) { setTimeout(function () { swal('No se pudo', msg(x, 'No se pudo desactivar'), 'error'); }, 200); });
            });
        });
    })();

</script>

<?php if (!empty($es_superusuario)) : ?>
<script>
    // v1.80.0 (pedido del usuario): Configuraciones > Registros (Configuraciones::registros). Solo el superusuario.
    (function () {
        if (!document.getElementById('registros')) return;
        var URL = '<?php echo base_url() ?>index.php/Configuraciones/registros';
        var cargado = false, tBuscar = null, pedido = null;
        function esc(t) { return $('<span>').text(t == null ? '' : String(t)).html(); }
        function chips(ctx) {
            var h = '';
            (ctx || '').replace(/(empresa|usuario|ruta|ip)=([^=]*?)(?=\s(?:empresa|usuario|ruta|ip)=|$)/g, function (_, k, v) {
                v = $.trim(v);
                if (v && v !== '-') h += '<span class="reg-chip" title="' + esc(k) + '">' + ({ empresa: '🏢 ', usuario: '👤 ', ruta: '📄 ', ip: '🌐 ' }[k] || '') + esc(v) + '</span>';
            });
            return h;
        }
        function cargar() {
            cargado = true;
            if (pedido) pedido.abort();
            $('#regLista').html('<div class="emp-vacio"><i class="fa fa-spinner fa-spin"></i> Cargando…</div>');
            pedido = $.ajax({ url: URL, dataType: 'json', cache: false, data: { fecha: $('#regFecha').val() || '', nivel: $('#regNivel').val(), empresa: $('#regEmpresa').val(), buscar: $('#regBuscar').val() } })
                .done(function (r) {
                    var $f = $('#regFecha');
                    if (!$f.children().length || $f.val() !== r.fecha) {
                        $f.empty();
                        var fechas = r.fechas.indexOf(r.fecha) < 0 ? [r.fecha].concat(r.fechas) : r.fechas;
                        $.each(fechas, function (i, d) { $f.append($('<option>').val(d).text(d.split('-').reverse().join('-'))); });
                        $f.val(r.fecha);
                    }
                    var nota = !r.existe ? 'Ese día no tiene registro.' : (r.total > r.mostradas ? 'Se muestran los ' + r.mostradas + ' más recientes de ' + r.total + '.' : r.total + ' registro' + (r.total === 1 ? '' : 's') + '.');
                    // v1.80.1: tamaño y limpieza automática
                    if (r.existe) nota += ' Archivo del día: ' + String(r.mb).replace('.', ',') + ' MB' + (r.mb >= r.max_mb * 3 ? ' (lleno: ya no se anota más ese día).' : r.mb >= r.max_mb ? ' (pasó ' + r.max_mb + ' MB: solo se anotan errores).' : '.');
                    nota += ' Se guardan ' + r.dias + ' días; los más antiguos se borran solos.';
                    $('#regNota').text(nota);
                    var $l = $('#regLista').empty();
                    if (!r.lineas.length) { $l.html('<div class="emp-vacio">' + (r.existe ? 'Nada que mostrar con estos filtros. ¡Sin errores!' : 'Sin registro ese día.') + '</div>'); return; }
                    $.each(r.lineas, function (i, x) {
                        $l.append('<div class="reg-item ' + esc(x.nivel.toLowerCase()) + '"><div class="reg-cabeza"><b>' + esc(x.hora) + '</b><span class="reg-chip">' + esc(x.nivel) + '</span>' + chips(x.contexto) + '</div><pre>' + esc(x.mensaje) + '</pre></div>');
                    });
                })
                .fail(function (x, estado) {
                    if (estado === 'abort') return;
                    $('#regLista').html('<div class="emp-vacio">' + esc((x.responseJSON && x.responseJSON.error) || 'No se pudo leer el registro') + '</div>');
                });
        }
        $('#tabRegistrosBtn').on('click', function () { if (!cargado) cargar(); });
        $('#btnRecargarRegistros').on('click', cargar);
        $('#regFecha, #regNivel, #regEmpresa').on('change', cargar);
        $('#regBuscar').on('input', function () { clearTimeout(tBuscar); tBuscar = setTimeout(cargar, 400); });
    })();
</script>
<?php endif; ?>
