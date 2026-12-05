<script>
// 05-12-2026 (multisucursal): Bodega > Traspasos (TraspasoBodega::datos / insumos / grabar). Cantidades con coma decimal (v1.64.0).
$(function () {
    var URL = '<?php echo base_url() ?>index.php/TraspasoBodega/';
    var lineas = [], resultados = [], activo = -1, elegido = null, timer = null, buscandoN = 0, grabando = false;
    function esc(t) { return $('<span>').text(t == null ? '' : String(t)).html(); }
    // v1.64.0: como en Chile, la coma es decimal (1,5 = uno y medio) y el punto separa miles (1.250,5); sin coma, el punto es decimal
    function num(v) {
        var t = String(v == null ? '' : v).replace(/\s/g, '');
        if (t.indexOf(',') >= 0) t = t.replace(/\./g, '').replace(',', '.');
        var n = Number(t); return t !== '' && isFinite(n) ? n : NaN;
    }
    function fmt(n) { return (Math.round(n * 1000) / 1000).toLocaleString('es-CL', { maximumFractionDigits: 3 }); }
    function error(x, defecto) { return (x && x.responseJSON && x.responseJSON.error) || defecto; }
    function aviso(t) { if (window.toastr) toastr.error(t); else window.alert(t); }

    function opciones($sel, lista, vacio) {
        $sel.empty().append($('<option>').val(0).text(vacio));
        var grupos = {};
        $.each(lista, function (i, b) { (grupos[b.sucursal] = grupos[b.sucursal] || []).push(b); });
        $.each(grupos, function (nombre, bs) {
            var $g = $('<optgroup>').attr('label', nombre);
            $.each(bs, function (i, b) { $g.append($('<option>').val(b.id).text(b.nombre)); });
            $sel.append($g);
        });
    }
    function pintarHistorial(h) {
        var $t = $('#trHistorial').empty();
        if (!h || !h.length) { $t.append('<tr><td colspan="6" class="text-center text-muted">Aún no hay traspasos</td></tr>'); return; }
        $.each(h, function (i, r) {
            $t.append('<tr><td>' + r.id + '</td><td>' + esc(r.fecha) + '</td><td>' + esc(r.origen) + '</td><td>' + esc(r.destino) + '</td><td>'
                + esc(r.detalle) + (r.observacion ? '<div class="tr-sub">' + esc(r.observacion) + '</div>' : '') + '</td><td>' + esc(r.usuario) + '</td></tr>');
        });
    }
    function pintarLineas() {
        var $t = $('#trLineas').empty();
        if (!lineas.length) $t.append('<tr class="tr-vacio"><td colspan="5" class="text-center text-muted">Busca y agrega los insumos que se traspasan</td></tr>');
        $.each(lineas, function (i, l) {
            $t.append($('<tr>').append('<td>' + esc(l.nombre) + '</td><td>' + esc(l.umedida) + '</td><td class="text-right">' + fmt(l.stock) + '</td>')
                .append($('<td class="text-right">').toggleClass('text-danger', l.cantidad > l.stock).text(fmt(l.cantidad)))
                .append($('<td class="text-center">').append($('<button type="button" class="btn btn-danger btn-xs" title="Quitar"><i class="fa fa-trash"></i></button>').data('i', i))));
        });
        $('#trGrabar').prop('disabled', !lineas.length || grabando);
    }
    function cargar() {
        $.ajax({ url: URL + 'datos', dataType: 'json', cache: false }).done(function (r) {
            if (!r.disponible) $('#trAviso').text('Falta actualizar la base (migración de sucursales). Avísale a Datamaule.').show();
            $('#trSucursal').text(r.sucursal ? '· ' + r.sucursal : '');
            opciones($('#trOrigen'), r.origen, 'Elige la bodega de origen');
            opciones($('#trDestino'), r.destino, 'Elige la bodega de destino');
            pintarHistorial(r.historial);
        }).fail(function (x) { $('#trAviso').text(error(x, 'No se pudieron cargar las bodegas')).show(); });
    }
    function buscar() {
        var texto = $.trim($('#trBuscar').val()), origen = $('#trOrigen').val();
        if (texto.length < 2 || origen === '0') { $('#trResultados').hide().empty(); resultados = []; return; }
        var n = ++buscandoN;
        $.ajax({ url: URL + 'insumos', dataType: 'json', cache: false, global: false, data: { texto: texto, bodega: origen } }).done(function (r) {
            if (n !== buscandoN) return;
            resultados = r.insumos || [];
            activo = resultados.length ? 0 : -1;
            var $r = $('#trResultados').empty();
            $.each(resultados, function (i, x) {
                $r.append($('<button type="button">').toggleClass('activo', i === activo).data('i', i)
                    .html(esc(x.nombre) + '<small>' + esc(x.umedida) + ' · stock ' + fmt(x.stock) + '</small>'));
            });
            if (!resultados.length) $r.append('<div class="text-muted" style="padding:6px 10px">Sin resultados</div>');
            $r.show();
        });
    }
    function elegir(i) {
        elegido = resultados[i] || null;
        if (!elegido) return;
        $('#trBuscar').val(elegido.nombre);
        $('#trResultados').hide();
        $('#trCantidad').prop('disabled', false).val('').focus();
        $('#trAgregar').prop('disabled', false);
    }
    function agregar() {
        if (!elegido) return;
        var c = num($('#trCantidad').val());
        if (!(c > 0)) { $('#trCantidad').focus(); return; }
        var ya = $.grep(lineas, function (l) { return l.id_insumo === elegido.id; })[0];
        if (ya) ya.cantidad = Math.round((ya.cantidad + c) * 1000000) / 1000000;
        else lineas.push({ id_insumo: elegido.id, nombre: elegido.nombre, umedida: elegido.umedida, stock: elegido.stock, cantidad: c });
        elegido = null;
        $('#trBuscar').val('').focus();
        $('#trCantidad').val('').prop('disabled', true);
        $('#trAgregar').prop('disabled', true);
        pintarLineas();
    }

    $('#trBuscar').on('input', function () { elegido = null; $('#trAgregar').prop('disabled', true); clearTimeout(timer); timer = setTimeout(buscar, 250); })
        .on('keydown', function (e) {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                if (!resultados.length) return;
                activo = (activo + (e.key === 'ArrowDown' ? 1 : -1) + resultados.length) % resultados.length;
                $('#trResultados button').removeClass('activo').eq(activo).addClass('activo');
                e.preventDefault();
            } else if (e.key === 'Enter' && activo >= 0) { elegir(activo); e.preventDefault(); }
        });
    $('#trResultados').on('click', 'button', function () { elegir($(this).data('i')); });
    $('#trCantidad').on('keydown', function (e) { if (e.key === 'Enter') { agregar(); e.preventDefault(); } });
    $('#trAgregar').on('click', agregar);
    $('#trLineas').on('click', 'button', function () { lineas.splice($(this).data('i'), 1); pintarLineas(); });
    $('#trOrigen').on('change', function () {
        // El stock mostrado es el del origen: al cambiarlo se vuelve a empezar
        if (lineas.length) { lineas = []; pintarLineas(); }
        $('#trBuscar').val(''); $('#trResultados').hide();
    });
    $('#trGrabar').on('click', function () {
        if (grabando || !lineas.length) return;
        var origen = $('#trOrigen').val(), destino = $('#trDestino').val();
        if (origen === '0' || destino === '0') { aviso('Elige la bodega de origen y la de destino'); return; }
        if (origen === destino) { aviso('La bodega de origen y la de destino deben ser distintas'); return; }
        var hacer = function () {
            grabando = true;
            $('#trGrabar').prop('disabled', true);
            $.ajax({ url: URL + 'grabar', type: 'POST', dataType: 'json', data: { origen: origen, destino: destino, observacion: $('#trObs').val(),
                lineas: $.map(lineas, function (l) { return { id_insumo: l.id_insumo, cantidad: String(l.cantidad) }; }) } }).done(function (r) {
                if (window.toastr) toastr.success('Traspaso N° ' + r.id_traspaso + ' grabado');
                lineas = []; $('#trObs').val('');
                pintarHistorial(r.historial);
            }).fail(function (x) { aviso(error(x, 'No se pudo grabar el traspaso')); }).always(function () { grabando = false; pintarLineas(); });
        };
        var texto = lineas.length + ' insumo(s) salen de "' + $('#trOrigen option:selected').text() + '" y entran a "' + $('#trDestino option:selected').text() + '".';
        if (window.confirmarSistema) window.confirmarSistema('¿Traspasar?', texto, 'Traspasar', hacer);
        else if (window.confirm(texto)) hacer();
    });
    cargar();
});
</script>
