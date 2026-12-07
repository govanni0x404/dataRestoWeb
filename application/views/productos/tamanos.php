<?php
/*
 * 05-12-2026 (pedido de Carlos: combos, agrandar y bebidas, como rossipizzeria.cl/pedir): Carta > Tamaños.
 * Un grupo junta productos que son el mismo plato en distinto tamaño (ej. «Pizza Pepperoni»: Mediana / Familiar). Cada
 * tamaño sigue siendo un producto propio (precio, receta, stock, impresora, DTE). En la Caja la grilla muestra una tarjeta
 * por grupo y al tocarla se elige el tamaño; en el tótem sale «Tamaño» para elegir (agrandar).
 * A la izquierda los grupos y los sugeridos por el nombre; a la derecha el grupo elegido.
 * Servidor: Productos::tamanos / grabarTamano / eliminarTamano (Mvariantes).
 */
?>
<style>
#ModalTamanos .modal-dialog { width: 1180px; max-width: calc(100vw - 24px); margin-top: 16px; }
#ModalTamanos .modal-header { border-top: 3px solid var(--t-primario, #15803D); }
#ModalTamanos .modal-body { padding: 16px 18px; }
.tm-grid { display: grid; grid-template-columns: minmax(280px, 4fr) 7fr; gap: 18px; align-items: start; }
.tm-cab { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin: 0 0 8px; }
.tm-cab b { font-size: 14px; }
.tm-lista { max-height: calc(50vh - 120px); min-height: 60px; overflow-y: auto; display: flex; flex-direction: column; gap: 6px; }
.tm-item { text-align: left; width: 100%; padding: 9px 12px; border: 1px solid var(--t-borde, #E5E7EB); border-radius: 10px; background: #fff; cursor: pointer; }
.tm-item:hover { border-color: var(--t-primario-borde, #BBE3C8); }
.tm-item.activa { border-color: var(--t-primario, #15803D); background: var(--t-primario-suave, #E8F5EC); }
.tm-item.inactiva { opacity: .6; }
.tm-item b { display: block; font-size: 13.5px; color: var(--t-texto-fuerte, #111827); }
.tm-item small { display: block; margin-top: 2px; font-size: 12px; color: var(--t-texto-suave, #6B7280); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.tm-sug { display: flex; align-items: center; gap: 8px; padding: 8px 10px; border: 1px dashed var(--t-borde, #D1D5DB); border-radius: 10px; background: var(--t-fondo-alt, #FAFAF9); }
.tm-sug > div { flex: 1 1 auto; min-width: 0; }
.tm-sug b { display: block; font-size: 13px; }
.tm-sug small { display: block; font-size: 12px; color: var(--t-texto-suave, #6B7280); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.tm-vacio { padding: 18px 10px; text-align: center; color: var(--t-texto-tenue, #9CA3AF); font-size: 13px; }
.tm-editor { padding: 14px 16px; border: 1px solid var(--t-borde, #E5E7EB); border-radius: 12px; }
.tm-datos { display: grid; grid-template-columns: 2fr 1fr auto; gap: 12px; align-items: end; }
.tm-campo label { display: block; margin-bottom: 4px; font-size: 11.5px; text-transform: uppercase; letter-spacing: .3px; color: var(--t-texto-suave, #6B7280); }
.tm-campo .form-control { height: 36px; }
.t-modal-form label.tm-activo { text-transform: none; letter-spacing: 0; font-size: 13.5px; color: var(--t-texto, #374151); }
.tm-activo { display: inline-flex; align-items: center; gap: 6px; height: 36px; margin: 0; font-weight: 600; cursor: pointer; }
.tm-activo input { accent-color: var(--t-primario, #15803D); width: 16px; height: 16px; margin: 0; }
.tm-subt { margin: 16px 0 8px; font-weight: 700; font-size: 14px; }
.tm-buscar { position: relative; }
.tm-buscar > i { position: absolute; left: 11px; top: 11px; color: var(--t-texto-tenue, #9CA3AF); }
.tm-buscar input { padding-left: 32px; height: 36px; }
.tm-resultados { position: absolute; left: 0; right: 0; top: 38px; z-index: 20; max-height: 260px; overflow-y: auto; background: #fff;
    border: 1px solid var(--t-borde, #E5E7EB); border-radius: 10px; box-shadow: 0 8px 20px rgba(17, 24, 39, .12); display: none; }
.tm-res { display: flex; justify-content: space-between; gap: 8px; padding: 8px 12px; cursor: pointer; font-size: 13px; }
.tm-res:hover, .tm-res.sel { background: var(--t-primario-suave, #E8F5EC); }
.tm-res small { color: var(--t-texto-suave, #6B7280); white-space: nowrap; }
.tm-items { margin-top: 10px; border: 1px solid var(--t-borde, #E5E7EB); border-radius: 10px; }
.tm-it { display: flex; align-items: center; gap: 10px; padding: 7px 10px; border-bottom: 1px solid var(--t-borde-suave, #EEF0F3); }
.tm-it:last-child { border-bottom: 0; }
.tm-it-nombre { flex: 1 1 auto; min-width: 0; font-weight: 600; font-size: 13px; }
.tm-it-nombre small { display: block; font-weight: 400; color: var(--t-texto-suave, #6B7280); font-size: 11.5px; }
.tm-it input { flex: 0 0 150px; height: 32px; }
.tm-it button { border: 0; background: transparent; padding: 4px 6px; color: var(--t-texto-suave, #4B5563); }
.tm-it button.tm-quitar { color: #B91C1C; }
.tm-it button[disabled] { opacity: .3; }
.tm-pie { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; margin-top: 14px; }
.tm-ayuda { margin-top: 10px; font-size: 12px; color: var(--t-texto-tenue, #6B7280); }
@media (max-width: 900px) { .tm-grid { grid-template-columns: 1fr; } .tm-datos { grid-template-columns: 1fr; } }
</style>
<div id="ModalTamanos" class="modal fade t-modal-form" role="dialog" tabindex="-1" aria-labelledby="titulo-tamanos" style="overflow-y: auto;">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                <h4 id="titulo-tamanos" class="modal-title"><i class="fa fa-expand" aria-hidden="true"></i> TAMAÑOS</h4>
            </div>
            <div class="modal-body">
                <div class="tm-grid">
                    <div>
                        <div class="tm-cab"><b>Grupos de tamaños</b>
                            <button type="button" class="btn btn-success btn-sm" id="btnTamanoNuevo"><i class="fa fa-plus"></i> Nuevo grupo</button></div>
                        <div class="tm-lista" id="tmLista"></div>
                        <div class="tm-cab" style="margin-top:16px"><b>Sugeridos por el nombre</b>
                            <button type="button" class="btn btn-default btn-sm" id="btnTamanoCrearTodos" title="Crear todos los grupos sugeridos"><i class="fa fa-magic"></i> Crear todos</button></div>
                        <div class="tm-lista" id="tmSugeridos"></div>
                    </div>
                    <div class="tm-editor">
                        <div class="tm-datos">
                            <div class="tm-campo"><label for="tmNombre">Nombre del grupo</label>
                                <input type="text" class="form-control" id="tmNombre" maxlength="60" placeholder="Ej: Pizza Pepperoni"></div>
                            <div class="tm-campo"><label for="tmTitulo">Se pregunta como <i class="fa fa-info-circle" title="Lo que se pregunta al elegir: Tamaño, Agrandar, Porción…"></i></label>
                                <input type="text" class="form-control" id="tmTitulo" maxlength="30" placeholder="Tamaño"></div>
                            <div class="tm-campo"><label>Estado</label>
                                <label class="tm-activo" title="Activo: en la Caja y el tótem los tamaños van juntos"><input type="checkbox" id="tmActivo" checked> Activo</label></div>
                        </div>
                        <div class="tm-subt">Tamaños (del más chico al más grande)</div>
                        <div class="tm-buscar">
                            <i class="fa fa-search"></i>
                            <input type="text" class="form-control" id="tmBuscar" placeholder="Busca un producto para agregarlo como tamaño (ej. pepperoni)" autocomplete="off">
                            <div class="tm-resultados" id="tmResultados"></div>
                        </div>
                        <div class="tm-items" id="tmItems"></div>
                        <div class="tm-pie">
                            <button type="button" class="btn btn-default" id="btnTamanoEliminar" style="display:none"><i class="fa fa-trash"></i> Borrar grupo</button>
                            <button type="button" class="btn btn-success" id="btnTamanoGuardar"><i class="fa fa-check"></i> Guardar grupo</button>
                        </div>
                        <div class="tm-ayuda"><i class="fa fa-info-circle"></i> Cada tamaño sigue siendo un producto de la Carta, con su precio, receta, stock e impresora.
                            En la Caja la grilla muestra una sola tarjeta y al tocarla se elige el tamaño; en el buscador y en Favoritos cada tamaño sale por su nombre.
                            En el tótem sale un producto con «Tamaño» para elegir. Los agregados son los de cada tamaño.</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal"><i class="fa fa-times"></i> SALIR</button>
            </div>
        </div>
    </div>
</div>
<script>
(function () {
    var url = base_url + 'index.php/Productos/';
    var datos = { grupos: [], productos: [], sugeridos: [] }, actual = null, items = [], resultados = [], resSel = 0;
    var esc = function (t) { return $('<div>').text(t == null ? '' : String(t)).html(); };
    var fmt = function (n) { return '$' + (Number(n) || 0).toLocaleString('es-CL'); };
    function error(x, porDefecto) { showAppAlert('error', (x && x.responseJSON && x.responseJSON.error) || porDefecto); }
    function producto(id) { return $.grep(datos.productos, function (p) { return p.id_producto === id; })[0]; }
    function grupo(id) { return $.grep(datos.grupos, function (g) { return g.id === id; })[0]; }

    /** idProducto (opcional): abre el grupo de ese producto o arma uno nuevo con él (botón «Tamaños» del producto) */
    window.abrirTamanos = function (idProducto) {
        $('#ModalTamanos').modal('show');
        cargar(actual ? actual.id : null, Number(idProducto) || 0);
    };
    /** Botón «Tamaños (agrandar)» de la ventana del producto */
    window.abrirTamanosProducto = function () {
        var id = Number($('#txtID').val()) || 0;
        if (!id) { showAppAlert('error', 'Graba el producto primero; después junta sus tamaños'); return; }
        window.abrirTamanos(id);
    };
    $('#ModalTamanos').on('hidden.bs.modal', function () { if ($('.modal.in:visible').length) $('body').addClass('modal-open'); });
    function cargar(elegir, idProducto) {
        $('#tmLista').html('<div class="tm-vacio"><i class="fa fa-spinner fa-spin"></i> Cargando…</div>');
        return $.ajax({ url: url + 'tamanos', dataType: 'json', cache: false }).done(function (r) {
            if (!r.disponible) { $('#tmLista').html('<div class="tm-vacio"><i class="fa fa-database"></i> Falta actualizar la base: cierra sesión y vuelve a entrar.</div>'); $('#tmSugeridos').empty(); return; }
            datos = r;
            pintarLista();
            pintarSugeridos();
            if (idProducto) paraProducto(idProducto);
            else if (elegir && grupo(elegir)) abrirGrupo(elegir); else nuevo();
        }).fail(function (x) { error(x, 'No se pudieron cargar los tamaños'); });
    }
    function pintarLista() {
        $('#tmLista').html(datos.grupos.length ? $.map(datos.grupos, function (g) {
            return '<button type="button" class="tm-item' + (actual && actual.id === g.id ? ' activa' : '') + (g.vigente ? '' : ' inactiva') + '" data-id="' + g.id + '">'
                + '<b>' + esc(g.nombre) + '</b><small>' + (g.vigente ? '' : 'Inactivo · ')
                + esc($.map(g.productos, function (p) { return p.variante + ' ' + fmt(p.precio); }).join(' · ') || 'Sin productos') + '</small></button>';
        }).join('') : '<div class="tm-vacio"><i class="fa fa-expand"></i> Aún no hay grupos. Crea uno o usa los sugeridos.</div>');
    }
    function pintarSugeridos() {
        $('#btnTamanoCrearTodos').prop('disabled', !datos.sugeridos.length);
        $('#tmSugeridos').html(datos.sugeridos.length ? $.map(datos.sugeridos, function (s, i) {
            return '<div class="tm-sug" data-i="' + i + '"><div><b>' + esc(s.nombre) + '</b><small>'
                + esc($.map(s.productos, function (p) { return p.variante + ' ' + fmt(p.precio); }).join(' · ')) + '</small></div>'
                + '<button type="button" class="btn btn-default btn-xs tm-sug-ver" title="Revisarlo antes de crearlo"><i class="fa fa-pencil"></i></button>'
                + '<button type="button" class="btn btn-success btn-xs tm-sug-crear" title="Crear este grupo"><i class="fa fa-plus"></i> Crear</button></div>';
        }).join('') : '<div class="tm-vacio">No hay productos con el mismo nombre y distinto tamaño (ej. «Pizza Pepperoni - Mediana» y «- Familiar»).</div>');
    }
    function nuevo() {
        actual = null; items = [];
        $('#tmNombre').val(''); $('#tmTitulo').val('Tamaño'); $('#tmActivo').prop('checked', true);
        $('#btnTamanoEliminar').hide();
        pintarLista(); pintarItems();
    }
    function abrirGrupo(id) {
        var g = grupo(id);
        if (!g) return;
        actual = g;
        items = $.map(g.productos, function (p) { return { id_producto: p.id_producto, nombre: p.nombre, variante: p.variante }; });
        $('#tmNombre').val(g.nombre); $('#tmTitulo').val(g.titulo || 'Tamaño'); $('#tmActivo').prop('checked', g.vigente);
        $('#btnTamanoEliminar').show();
        pintarLista(); pintarItems();
    }
    /** El grupo de un producto: el que ya tiene, el sugerido por su nombre o uno nuevo con él (falta buscar el otro tamaño) */
    function paraProducto(id) {
        var p = producto(id);
        if (!p) { nuevo(); toastr.info('Este producto no está vigente o es un menú: no puede ser un tamaño'); return; }
        if (p.grupo && grupo(p.grupo)) { abrirGrupo(p.grupo); return; }
        var s = $.grep(datos.sugeridos, function (x) { return $.grep(x.productos, function (q) { return q.id_producto === id; }).length > 0; })[0];
        if (s) { cargarSugerido(s); toastr.info('Revisa los tamaños sugeridos y presiona «Guardar grupo»'); return; }
        nuevo();
        items = [{ id_producto: p.id_producto, nombre: p.nombre, variante: '' }];
        $('#tmNombre').val(p.nombre);
        pintarItems();
        setTimeout(function () { $('#tmBuscar').focus(); }, 300);
    }
    function cargarSugerido(s) {
        actual = null;
        items = $.map(s.productos, function (p) { return { id_producto: p.id_producto, nombre: p.nombre, variante: p.variante }; });
        $('#tmNombre').val(s.nombre); $('#tmTitulo').val('Tamaño'); $('#tmActivo').prop('checked', true);
        $('#btnTamanoEliminar').hide();
        pintarLista(); pintarItems();
    }
    $('#btnTamanoNuevo').on('click', function () { nuevo(); setTimeout(function () { $('#tmNombre').focus(); }, 100); });
    $('#tmLista').on('click', '.tm-item', function () { abrirGrupo(+$(this).data('id')); });
    // Sugerido: revisarlo en el editor (sin grabar) o crearlo al tiro
    $('#tmSugeridos').on('click', '.tm-sug-ver', function () {
        cargarSugerido(datos.sugeridos[+$(this).closest('.tm-sug').data('i')]);
    }).on('click', '.tm-sug-crear', function () {
        var $b = $(this).prop('disabled', true), s = datos.sugeridos[+$(this).closest('.tm-sug').data('i')];
        guardar({ id: 0, nombre: s.nombre, titulo: 'Tamaño', vigente: 1, items: $.map(s.productos, function (p) { return { id_producto: p.id_producto, variante: p.variante }; }) })
            .done(function (r) { showAppAlert('success', 'Grupo creado: ' + s.nombre); cargar(r.id); })
            .always(function () { $b.prop('disabled', false); });
    });
    $('#btnTamanoCrearTodos').on('click', function () {
        var lista = datos.sugeridos.slice(), ok = 0, errores = [];
        if (!lista.length) return;
        var $b = $(this).prop('disabled', true);
        (function siguiente(i) {
            if (i >= lista.length) {
                $b.prop('disabled', false);
                if (errores.length) showAppAlert('error', errores.join('<br>'));
                if (ok) showAppAlert('success', ok + (ok === 1 ? ' grupo creado' : ' grupos creados'));
                cargar(null);
                return;
            }
            var s = lista[i];
            guardar({ id: 0, nombre: s.nombre, titulo: 'Tamaño', vigente: 1, items: $.map(s.productos, function (p) { return { id_producto: p.id_producto, variante: p.variante }; }) }, true)
                .done(function () { ok++; })
                .fail(function (x) { errores.push(esc(s.nombre) + ': ' + esc((x.responseJSON && x.responseJSON.error) || 'no se pudo crear')); })
                .always(function () { siguiente(i + 1); });
        })(0);
    });

    // ---- tamaños del grupo ----
    function pintarItems() {
        $('#tmItems').html(items.length ? $.map(items, function (it, i) {
            var p = producto(it.id_producto), otro = p && p.grupo && (!actual || p.grupo !== actual.id) ? grupo(p.grupo) : null;
            return '<div class="tm-it" data-i="' + i + '"><span class="tm-it-nombre">' + esc(it.nombre)
                + '<small>' + (p ? fmt(p.precio) : '') + (otro ? ' · <span class="text-warning">ahora en «' + esc(otro.nombre) + '»: pasa a este grupo</span>' : '') + '</small></span>'
                + '<input type="text" class="form-control tm-variante" maxlength="30" placeholder="Ej: Familiar" value="' + esc(it.variante) + '" aria-label="Tamaño de ' + esc(it.nombre) + '">'
                + '<button type="button" class="tm-subir" title="Más chico"' + (i === 0 ? ' disabled' : '') + '><i class="fa fa-arrow-up"></i></button>'
                + '<button type="button" class="tm-bajar" title="Más grande"' + (i === items.length - 1 ? ' disabled' : '') + '><i class="fa fa-arrow-down"></i></button>'
                + '<button type="button" class="tm-quitar" title="Quitar del grupo"><i class="fa fa-times"></i></button></div>';
        }).join('') : '<div class="tm-vacio">Busca arriba los productos del grupo (al menos 2), por ejemplo la mediana y la familiar.</div>');
    }
    $('#tmItems').on('input', '.tm-variante', function () {
        items[+$(this).closest('.tm-it').data('i')].variante = $(this).val();
    }).on('click', '.tm-subir, .tm-bajar, .tm-quitar', function () {
        var i = +$(this).closest('.tm-it').data('i');
        if ($(this).hasClass('tm-quitar')) items.splice(i, 1);
        else {
            var j = $(this).hasClass('tm-subir') ? i - 1 : i + 1;
            if (j < 0 || j >= items.length) return;
            var t = items[i]; items[i] = items[j]; items[j] = t;
        }
        pintarItems();
    });
    /** La etiqueta sugerida para un producto: lo que sigue al nombre del grupo (ej. «- Familiar»), o vacía */
    function etiquetaSugerida(nombre) {
        var base = $.trim($('#tmNombre').val()).toUpperCase(), n = String(nombre).toUpperCase().replace(/\s+/g, ' ');
        if (base && n.indexOf(base) === 0) {
            var r = $.trim(n.slice(base.length).replace(/^[\s\-–(]+|[\s)]+$/g, ''));
            if (r) return r.charAt(0) + r.slice(1).toLowerCase();
        }
        return '';
    }
    function agregarItem(p) {
        if ($.grep(items, function (x) { return x.id_producto === p.id_producto; }).length) { toastr.info(p.nombre + ' ya está en el grupo'); return; }
        if (!$.trim($('#tmNombre').val())) $('#tmNombre').val(p.nombre);
        items.push({ id_producto: p.id_producto, nombre: p.nombre, variante: etiquetaSugerida(p.nombre) });
        $('#tmBuscar').val('').focus();
        $('#tmResultados').hide();
        pintarItems();
    }
    function buscar() {
        var t = $.trim($('#tmBuscar').val()).toLowerCase();
        if (t.length < 1) { $('#tmResultados').hide(); return; }
        resultados = $.grep(datos.productos, function (p) { return p.nombre.toLowerCase().indexOf(t) >= 0; }).slice(0, 30);
        resSel = 0;
        $('#tmResultados').show().html(resultados.length ? $.map(resultados, function (p, i) {
            var g = p.grupo ? grupo(p.grupo) : null;
            return '<div class="tm-res' + (i === 0 ? ' sel' : '') + '" data-i="' + i + '"><span>' + esc(p.nombre) + '</span><small>' + esc(p.familia)
                + (p.precio ? ' · ' + fmt(p.precio) : '') + (g ? ' · en «' + esc(g.nombre) + '»' : '') + '</small></div>';
        }).join('') : '<div class="tm-res" style="cursor:default">No hay productos con ese nombre</div>');
    }
    $('#tmBuscar').on('input focus', buscar).on('keydown', function (e) {
        if (!resultados.length || !$('#tmResultados').is(':visible')) return;
        if (e.which === 40 || e.which === 38) {
            e.preventDefault();
            resSel = Math.max(0, Math.min(resultados.length - 1, resSel + (e.which === 40 ? 1 : -1)));
            $('#tmResultados .tm-res').removeClass('sel').eq(resSel).addClass('sel');
        } else if (e.which === 13) { e.preventDefault(); agregarItem(resultados[resSel]); }
        else if (e.which === 27) { e.stopPropagation(); $('#tmResultados').hide(); }
    }).on('blur', function () { setTimeout(function () { $('#tmResultados').hide(); }, 150); });
    $('#tmResultados').on('mousedown', '.tm-res[data-i]', function (e) { e.preventDefault(); agregarItem(resultados[+$(this).data('i')]); });

    // ---- guardar y borrar ----
    function guardar(d, silencioso) {
        return $.ajax({ url: url + 'grabarTamano', type: 'POST', dataType: 'json', data: d })
            .fail(function (x) { if (!silencioso) error(x, 'No se pudo guardar el grupo'); });
    }
    $('#btnTamanoGuardar').on('click', function () {
        var d = { id: actual ? actual.id : 0, nombre: $.trim($('#tmNombre').val()), titulo: $.trim($('#tmTitulo').val()) || 'Tamaño',
            vigente: $('#tmActivo').is(':checked') ? 1 : 0,
            items: $.map(items, function (it) { return { id_producto: it.id_producto, variante: $.trim(it.variante) }; }) };
        if (!d.nombre) { toastr.warning('Escribe el nombre del grupo'); $('#tmNombre').focus(); return; }
        if (items.length < 2) { toastr.warning('Agrega al menos 2 productos (por ejemplo la mediana y la familiar)'); $('#tmBuscar').focus(); return; }
        if ($.grep(d.items, function (it) { return !it.variante; }).length) { toastr.warning('Escribe el tamaño de cada producto (ej. Mediana, Familiar)'); $('#tmItems .tm-variante').filter(function () { return !$.trim(this.value); }).first().focus(); return; }
        var $b = $(this).prop('disabled', true);
        guardar(d).done(function (r) {
            showAppAlert('success', 'Grupo guardado');
            cargar(r.id);
        }).always(function () { $b.prop('disabled', false); });
    });
    $('#btnTamanoEliminar').on('click', function () {
        if (!actual) return;
        if (!confirm('¿Borrar el grupo «' + actual.nombre + '»? Sus productos quedan como productos sueltos, igual que antes.')) return;
        var $b = $(this).prop('disabled', true);
        $.ajax({ url: url + 'eliminarTamano', type: 'POST', dataType: 'json', data: { id: actual.id } }).done(function () {
            showAppAlert('success', 'Grupo borrado');
            actual = null;
            cargar(null);
        }).fail(function (x) { error(x, 'No se pudo borrar el grupo'); })
            .always(function () { $b.prop('disabled', false); });
    });
})();
</script>
