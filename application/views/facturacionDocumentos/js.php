<script>
// v1.108.0: Consultas > Facturación (controllers/FacturacionDocumentos.php)
(function () {
    var base = "<?php echo base_url(); ?>index.php/FacturacionDocumentos/";
    var documentos = [];
    var elegido = null;
    var autorizadores = { administradores: [], tiene_clave_admin: false };
    var miles = function (n) { return Number(n || 0).toLocaleString('es-CL'); };
    var esc = function (t) { return $('<span>').text(t == null ? '' : String(t)).html(); };

    var tabla = $('#tablaFacturacion').DataTable({
        data: [],
        order: [],
        pageLength: 25,
        columns: [
            { data: null, render: function (d) { return 'N° ' + d.id_venta + ' <span class="text-muted">· $' + miles(d.total) + '</span>'; } },
            { data: null, className: 'text-center', render: function (d) { return d.folio_ver ? '<b>' + miles(d.folio_ver) + '</b>' : '<span class="text-muted">0</span>'; } },
            { data: 'fecha', className: 'text-center' },
            { data: 'nombre_tdocumento', render: function (t) { return esc(t); } },
            { data: null, className: 'text-center', render: function (d) {
                var c = d.anulada ? 'fd-anulado' : (d.estado === 'Emitido' ? 'fd-emitido' : 'fd-pendiente');
                return '<span class="fd-estado ' + c + '"' + (d.motivo_dte ? ' title="' + esc(d.motivo_dte) + '"' : '') + '>' + esc(d.estado) + '</span>';
            } }
        ],
        language: { emptyTable: 'Sin documentos en el rango elegido', search: 'Buscar:', lengthMenu: 'Mostrar _MENU_', info: '_START_ a _END_ de _TOTAL_',
            infoEmpty: '0 documentos', infoFiltered: '(de _MAX_)', zeroRecords: 'Sin coincidencias', paginate: { previous: 'Anterior', next: 'Siguiente' } }
    });

    // v1.108.1: format también arriba (la versión del calendario de este sistema lo lee de ahí); sin eso, al elegir un rango
    // armado ("Mes anterior") escribía MM/DD/YYYY y el servidor respondía "Elige un rango de fechas válido"
    $('#fdFechas').daterangepicker({
        ranges: typeof dateRange !== 'undefined' ? dateRange : undefined,
        format: 'DD-MM-YYYY',
        locale: { format: 'DD-MM-YYYY', separator: ' - ', applyLabel: 'Aplicar', cancelLabel: 'Cancelar', fromLabel: 'Desde', toLabel: 'Hasta',
            customRangeLabel: 'Rango personalizado', daysOfWeek: ['Do', 'Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'Sá'],
            monthNames: ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'], firstDay: 1 }
    });

    function error(xhr) {
        var r = xhr.responseJSON || {};
        if (xhr.status === 401) { swal({ title: 'Sesión expirada', text: r.error || 'Vuelve a ingresar', type: 'warning' }, function () { location.href = "<?php echo base_url(); ?>"; }); return; }
        swal('No se pudo', r.error || 'Error al comunicarse con el servidor', 'error');
    }

    // El rango se lee del calendario (no del texto), y el texto se reescribe en DD-MM-AAAA
    function mostrarRango(p) { $('#fdFechas').val(p.startDate.format('DD-MM-YYYY') + ' - ' + p.endDate.format('DD-MM-YYYY')); }
    $('#fdFechas').on('apply.daterangepicker', function (ev, p) { mostrarRango(p); consultar(false); });
    function rango() {
        var p = $('#fdFechas').data('daterangepicker');
        if (p && p.startDate && p.endDate) return [p.startDate.format('DD-MM-YYYY'), p.endDate.format('DD-MM-YYYY')];
        var f = $('#fdFechas').val().split(' - ');
        return [f[0], f[1] || f[0]];
    }

    function consultar(mantener) {
        var f = rango();
        var $b = $('#fdConsultar').prop('disabled', true);
        return $.ajax({ url: base + 'listarDocumentos', type: 'POST', dataType: 'json',
            data: { desde: f[0], hasta: f[1], id_tdocumento: $('#fdTipo').val() } })
            .done(function (r) {
                documentos = r.documentos || [];
                tabla.clear().rows.add(documentos).draw();
                var id = mantener && elegido ? elegido.id_venta : 0;
                elegir(id ? $.grep(documentos, function (d) { return d.id_venta === id; })[0] || null : null);
            })
            .fail(error)
            .always(function () { $b.prop('disabled', false); });
    }

    // Elegir un documento (clic en la fila): habilita los botones que corresponden y explica por qué no los otros
    function elegir(d) {
        elegido = d;
        $('#tablaFacturacion tbody tr').removeClass('fd-elegido');
        if (d) {
            tabla.rows().every(function () { if (this.data().id_venta === d.id_venta) $(this.node()).addClass('fd-elegido'); });
            $('#fdElegido').html('<i class="fa fa-check-square-o"></i> Elegido: <b>' + esc(d.nombre_tdocumento) + '</b> folio <b>' + miles(d.folio_ver)
                + '</b> · N° ' + d.id_venta + ' · ' + esc(d.fecha) + ' · $' + miles(d.total) + ' · ' + esc(d.estado)
                + (d.motivo_dte ? '<br><small class="text-warning"><i class="fa fa-exclamation-triangle"></i> Último envío: ' + esc(d.motivo_dte) + '</small>' : ''));
        } else {
            $('#fdElegido').html('<i class="fa fa-hand-pointer-o"></i> Haz clic en un documento de la lista para elegirlo.');
        }
        var no = d ? { 'Folio 0': d.no_folio0, 'Reenviar': d.no_reenviar, 'Anular': d.no_anular } : {};
        $('#fdFolio0').prop('disabled', !d || !!d.no_folio0);
        $('#fdReenviar').prop('disabled', !d || !!d.no_reenviar);
        $('#fdAnular').prop('disabled', !d || !!d.no_anular);
        var textos = [];
        $.each(no, function (k, v) { if (v) textos.push('<b>' + k + ':</b> ' + esc(v)); });
        $('#fdMotivoNo').html(textos.join(' · '));
    }

    $('#tablaFacturacion tbody').on('click', 'tr', function () {
        var d = tabla.row(this).data();
        if (d) elegir(d);
    });
    $('#fdConsultar').on('click', function () { consultar(false); });
    $('#fdTipo').on('change', function () { consultar(false); });

    // ---- Folio 0 ----
    $('#fdFolio0').on('click', function () {
        var d = elegido;
        if (!d) return;
        var aviso = d.folio_ver > 0
            ? 'El documento tiene el folio ' + miles(d.folio_ver) + '. Queda en folio 0 y, al reenviarlo, el SII le da un folio nuevo.\n\n'
                + 'Úsalo solo si ese folio NO quedó bien emitido (el reenvío dice que ya fue emitido). Si sí quedó en el SII, habrá dos documentos de la misma venta.'
            : 'Queda en folio 0 con un número interno nuevo: al reenviarlo, el SII lo recibe como documento nuevo y le da su folio.';
        swal({ title: '¿Dejar en folio 0?', text: aviso, type: 'warning', showCancelButton: true, confirmButtonText: 'Sí, folio 0',
            cancelButtonText: 'Cancelar', closeOnConfirm: false, showLoaderOnConfirm: true }, function () {
            $.ajax({ url: base + 'folioCero', type: 'POST', dataType: 'json', data: { id_venta: d.id_venta } })
                .done(function (r) {
                    swal({ title: 'Listo: folio 0', text: (r.folio_anterior ? 'El folio ' + miles(r.folio_anterior) + ' quedó anotado en el registro de envíos. ' : '')
                        + 'Ahora presiona Reenviar para que tome un folio nuevo.', type: 'success' });
                    consultar(true);
                })
                .fail(error);
        });
    });

    // ---- Reenviar ----
    $('#fdReenviar').on('click', function () {
        var d = elegido;
        if (!d) return;
        var $b = $(this).prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Enviando…');
        $.ajax({ url: base + 'reenviar', type: 'POST', dataType: 'json', data: { id_venta: d.id_venta } })
            .done(function (r) { swal('Documento emitido', 'Tomó el folio ' + miles(r.folio) + '.', 'success'); })
            .fail(function (xhr) {
                var r = xhr.responseJSON || {};
                // El proveedor dice que ya lo tiene (número interno repetido / folio ya emitido): el camino es Folio 0
                if (/ya se envió antes en este terminal|ya fue emitido/i.test(r.error || '')) {
                    swal('No se pudo emitir', (r.error || '') + '\n\nUsa Folio 0 y vuelve a reenviarlo.', 'warning');
                } else error(xhr);
            })
            .always(function () { $b.html('<i class="fa fa-refresh"></i> Reenviar'); consultar(true); });
    });

    // ---- Anular (motivo y, si hace falta, clave de administrador) ----
    var pendienteAut = null;
    function enviarAnulacion(d, motivo, aut) {
        $.ajax({ url: base + 'anular', type: 'POST', dataType: 'json', data: { id_venta: d.id_venta, motivo: motivo, autorizacion: aut || null } })
            .done(function () { swal('Anulado', d.nombre_tdocumento + ' N° ' + d.id_venta + ' quedó anulado.', 'success'); consultar(true); })
            .fail(function (xhr) {
                var r = xhr.responseJSON || {};
                if (xhr.status === 403 && r.autorizacion) {
                    pedirClave(aut ? r.error : '', function (nueva) { enviarAnulacion(d, motivo, nueva); });
                } else error(xhr);
            });
    }
    function pedirClave(mensajeError, continuar) {
        var $c = $('#fdAutorizador').empty();
        if (autorizadores.tiene_clave_admin) $c.append($('<option>').val(0).text('Clave de administración'));
        $.each(autorizadores.administradores, function (i, a) { $c.append($('<option>').val(a.id_usuario).text(a.nombre)); });
        if (!$c.children().length) { swal('Sin administradores', 'No hay usuarios administradores ni clave de administración configurada.', 'error'); return; }
        pendienteAut = continuar;
        $('#fdAutError').text(mensajeError || '').toggle(!!mensajeError);
        $('#fdClaveAdmin').val('');
        $('#fdModalAutorizacion').modal('show');
    }
    $('#fdModalAutorizacion').on('shown.bs.modal', function () { $('#fdClaveAdmin').focus(); });
    $('#fdFrmAutorizacion').on('submit', function (e) {
        e.preventDefault();
        var clave = $('#fdClaveAdmin').val();
        if (!clave || !pendienteAut) return;
        var seguir = pendienteAut, aut = { id_usuario: Number($('#fdAutorizador').val()), clave: clave };
        pendienteAut = null;
        $('#fdModalAutorizacion').one('hidden.bs.modal', function () { seguir(aut); }).modal('hide');
    });
    $('#fdAnular').on('click', function () {
        var d = elegido;
        if (!d) return;
        swal({ title: '¿Anular ' + d.nombre_tdocumento + ' N° ' + d.id_venta + '?', text: 'Se devuelve el stock y la venta sale de la caja. Escribe el motivo:',
            type: 'input', showCancelButton: true, confirmButtonText: 'Anular', cancelButtonText: 'Cancelar', inputPlaceholder: 'Motivo de la anulación', closeOnConfirm: false },
            function (motivo) {
                if (motivo === false) return false;
                if (!$.trim(motivo)) { swal.showInputError('Escribe el motivo'); return false; }
                swal.close();
                enviarAnulacion(d, $.trim(motivo), null);
            });
    });

    // Tipos de documento para el filtro y autorizadores; luego, los documentos de hoy
    $.ajax({ url: base + 'listarTipos', dataType: 'json', cache: false }).done(function (r) {
        $.each(r.tipos || [], function (i, t) { $('#fdTipo').append($('<option>').val(t.id_tdocumento).text(t.nombre_tdocumento)); });
        autorizadores = { administradores: r.administradores || [], tiene_clave_admin: !!r.tiene_clave_admin };
    }).fail(error).always(function () { consultar(false); });
})();
</script>
