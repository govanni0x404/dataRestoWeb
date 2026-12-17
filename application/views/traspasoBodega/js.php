<script>
// 05-12-2026 (multisucursal): Bodega > Traspasos (TraspasoBodega::datos / insumos / grabar). Cantidades con coma decimal (v1.64.0).
$(function () {
    var URL = '<?php echo base_url() ?>index.php/TraspasoBodega/';
    // v1.115.3: el insumo se elige en un combo con buscador (todos los insumos con su stock en la bodega de origen)
    var lineas = [], insumos = {}, elegido = null, cargandoN = 0, grabando = false;
    function esc(t) { return $('<span>').text(t == null ? '' : String(t)).html(); }
    // v1.64.0: como en Chile, la coma es decimal (1,5 = uno y medio) y el punto separa miles (1.250,5); sin coma, el punto es decimal
    function num(v) {
        var t = String(v == null ? '' : v).replace(/\s/g, '');
        if (t.indexOf(',') >= 0) t = t.replace(/\./g, '').replace(',', '.');
        var n = Number(t); return t !== '' && isFinite(n) ? n : NaN;
    }
    function fmt(n) { return restoNumero3(n); }   // v1.98.0: hasta 3 decimales, sin redondear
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
    // v1.116.3 (pedido del usuario: "no puedo hacer un traspaso a la misma bodega de donde sale"): en «Entra a» no sale la
    // bodega elegida en «Sale de»; si ya estaba elegida como destino, el destino vuelve a «Elige la bodega de destino»
    var listaDestino = [];
    function filtrarDestino() {
        var origen = String($('#trOrigen').val() || '0'), $d = $('#trDestino'), antes = String($d.val() || '0');
        opciones($d, $.grep(listaDestino, function (b) { return String(b.id) !== origen; }), 'Elige la bodega de destino');
        $d.val(antes !== origen && $d.find('option[value="' + antes + '"]').length ? antes : '0');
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
            $t.append($('<tr>').append('<td class="tr-nombre">' + esc(l.nombre) + '</td><td><span class="tr-chip">' + esc(l.umedida || 'UNIDAD') + '</span></td><td>' + fmt(l.stock) + '</td>')
                .append($('<td>').toggleClass('text-danger', l.cantidad > l.stock).attr('title', l.cantidad > l.stock ? 'Más que el stock de la bodega de origen' : '').text(fmt(l.cantidad)))
                .append($('<td class="text-center">').append($('<button type="button" class="btn btn-danger btn-xs" title="Quitar"><i class="fa fa-trash"></i></button>').data('i', i))));
        });
        $('#trGrabar').prop('disabled', !lineas.length || grabando);
        $('#trResumen').html(lineas.length ? '<b>' + lineas.length + '</b> ' + (lineas.length === 1 ? 'insumo' : 'insumos') + ' para traspasar' : '');
    }
    function cargar() {
        $.ajax({ url: URL + 'datos', dataType: 'json', cache: false }).done(function (r) {
            if (!r.disponible) $('#trAviso').text('Falta actualizar la base (migración de sucursales). Avísale a Datamaule.').show();
            $('#trSucursal').text(r.sucursal ? '· ' + r.sucursal : '');
            opciones($('#trOrigen'), r.origen, 'Elige la bodega de origen');
            listaDestino = r.destino || [];
            filtrarDestino();
            cargarInsumos();
            pintarHistorial(r.historial);
        }).fail(function (x) { $('#trAviso').text(error(x, 'No se pudieron cargar las bodegas')).show(); });
    }
    function limpiarElegido() {
        elegido = null;
        $('#trUnidad').text('');
        $('#trStockOrigen').val('');
        $('#trCantidad').val('').prop('disabled', true);
        $('#trAgregar').prop('disabled', true);
    }
    function cargarInsumos() {
        var origen = $('#trOrigen').val(), $s = $('#trInsumo');
        insumos = {};
        limpiarElegido();
        if (!origen || origen === '0') {
            $s.html('<option value="0">Primero elige la bodega de origen</option>').select2('val', '0').select2('enable', false);
            $('#trBuscarInsumo').prop('disabled', true);
            return;
        }
        var n = ++cargandoN;
        $s.html('<option value="0">Cargando insumos…</option>').select2('val', '0').select2('enable', false);
        $.ajax({ url: URL + 'insumos', dataType: 'json', cache: false, global: false, data: { todos: 1, bodega: origen } }).done(function (r) {
            if (n !== cargandoN) return;
            var html = '<option value="0">Elige o busca el insumo (nombre o código)</option>';
            $.each(r.insumos || [], function (i, x) {
                insumos[x.id] = x;
                // Los atributos los lee el buscador de insumos (recetas/buscadorInsumos.php)
                html += '<option value="' + x.id + '" nombreInsumo="' + esc(x.nombre) + '" cbarra="' + esc(x.cbarra) + '" grupo="' + esc(x.grupo)
                    + '" umedida="' + esc(x.umedida) + '">' + esc(x.nombre) + (x.cbarra ? ' (' + esc(x.cbarra) + ')' : '') + '</option>';
            });
            $s.html(html).select2('val', '0').select2('enable', true);
            $('#trBuscarInsumo').prop('disabled', false);
        }).fail(function (x) { if (n === cargandoN) { $s.html('<option value="0">No se pudieron cargar los insumos</option>'); aviso(error(x, 'No se pudieron cargar los insumos')); } });
    }
    function elegir(id) {
        elegido = insumos[id] || null;
        if (!elegido) { limpiarElegido(); return; }
        $('#trUnidad').text(elegido.umedida || 'UNIDAD');
        $('#trStockOrigen').val(fmt(elegido.stock)).toggleClass('text-danger', !(elegido.stock > 0));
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
        limpiarElegido();
        $('#trInsumo').select2('val', '0');
        pintarLineas();   // v1.116.2 (pedido del usuario): ya no se abre solo el combo de insumos después de agregar
    }

    $('#trInsumo').select2({ width: '100%' }).on('change', function () { elegir(Number($(this).val())); });
    $('#trBuscarInsumo').on('click', function () { if (window.abrirBuscadorInsumos) abrirBuscadorInsumos('#trInsumo', '#trCantidad', this); });
    $('#trCantidad').on('keydown', function (e) { if (e.key === 'Enter') { agregar(); e.preventDefault(); } });
    $('#trAgregar').on('click', agregar);
    $('#trLineas').on('click', 'button', function () { lineas.splice($(this).data('i'), 1); pintarLineas(); });
    $('#trOrigen').on('change', function () {
        filtrarDestino();
        // El stock mostrado es el del origen: al cambiarlo se vuelve a empezar
        if (lineas.length) { lineas = []; pintarLineas(); }
        cargarInsumos();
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
                cargarInsumos();   // v1.115.3: el stock del combo cambió
            }).fail(function (x) { aviso(error(x, 'No se pudo grabar el traspaso')); }).always(function () { grabando = false; pintarLineas(); });
        };
        var texto = lineas.length + ' insumo(s) salen de "' + $('#trOrigen option:selected').text() + '" y entran a "' + $('#trDestino option:selected').text() + '".';
        if (window.confirmarSistema) window.confirmarSistema('¿Traspasar?', texto, 'Traspasar', hacer);
        else if (window.confirm(texto)) hacer();
    });
    cargar();
});
</script>
