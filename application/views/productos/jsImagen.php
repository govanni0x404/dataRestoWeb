<style>
    /* Imagen del producto en el modal de la Carta */
    .prod-imagen { display: flex; gap: 14px; align-items: center; padding: 0 15px; }
    .prod-imagen-vista { flex: 0 0 120px; width: 120px; height: 90px; border-radius: 12px; overflow: hidden; border: 1px solid var(--t-borde, #EADFD2);
        background: var(--t-fondo-alt, #FBF8F3); display: flex; align-items: center; justify-content: center; position: relative; }
    .prod-imagen-vista img { width: 100%; height: 100%; object-fit: cover; }
    .prod-imagen-vista.cargando::after { content: ""; position: absolute; inset: 0; background: var(--t-superficie, rgba(255,255,255,.7)) url('data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" viewBox="0 0 50 50"><circle cx="25" cy="25" r="20" fill="none" stroke="%23B4432E" stroke-width="5" stroke-dasharray="90 60"><animateTransform attributeName="transform" type="rotate" from="0 25 25" to="360 25 25" dur=".8s" repeatCount="indefinite"/></circle></svg>') center no-repeat; }
    .prod-imagen-vacia { display: flex; flex-direction: column; align-items: center; gap: 4px; font-size: 11px; color: var(--t-texto-tenue, #A89A8C); }
    .prod-imagen-vacia i { font-size: 24px; }
    .prod-imagen-acciones { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; min-width: 0; }
    .prod-imagen-ayuda { flex: 0 0 100%; color: var(--t-texto-tenue, #A89A8C); font-size: 11px; }
    .prod-imagen.deshabilitada .btn { pointer-events: none; opacity: .55; }
    /* En la columna derecha (bajo Configuración adicional) hay más espacio: vista previa más grande */
    .prod-imagen.prod-imagen-grande { padding: 0; }
    .prod-imagen.prod-imagen-grande .prod-imagen-vista { flex-basis: 200px; width: 200px; height: 150px; }
    .prod-imagen.prod-imagen-grande .prod-imagen-acciones .btn { min-width: 140px; }
    .prod-busqueda-nota { margin: 8px 0 12px; font-size: 12px; color: var(--t-texto-suave, #7A6A5E); }
    .prod-busqueda-grilla { display: grid; grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); gap: 10px; min-height: 120px; }
    .prod-busqueda-item { border: 1px solid var(--t-borde, #EADFD2); border-radius: 12px; overflow: hidden; background: var(--t-superficie, #fff); cursor: pointer; padding: 0; text-align: left; transition: border-color .15s, box-shadow .15s; }
    .prod-busqueda-item:hover, .prod-busqueda-item:focus { border-color: var(--t-primario, #B4432E); box-shadow: 0 4px 12px rgba(58, 42, 34, .12); outline: none; }
    .prod-busqueda-item img { width: 100%; aspect-ratio: 4 / 3; object-fit: cover; display: block; background: var(--t-fondo-alt, #FBF8F3); }
    .prod-busqueda-item span { display: block; padding: 5px 8px; font-size: 10px; color: var(--t-texto-tenue, #A89A8C); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .prod-busqueda-estado { grid-column: 1 / -1; text-align: center; padding: 30px 10px; color: var(--t-texto-tenue, #A89A8C); }
    @media (max-width: 767px) { .prod-imagen { flex-direction: column; align-items: flex-start; } }
    /* 05-12-2026: galería de imágenes del producto (★ favorita, quitar) */
    .prod-galeria { display: grid; grid-template-columns: repeat(auto-fill, minmax(120px, 1fr)); gap: 10px; margin: 4px 0 14px; }
    .prod-galeria:empty { display: none; }
    .prod-gal-item { position: relative; border: 2px solid var(--t-borde, #EADFD2); border-radius: 12px; overflow: hidden; background: var(--t-fondo-alt, #FBF8F3); }
    .prod-gal-item.favorita { border-color: #E3A008; box-shadow: 0 0 0 2px rgba(227, 160, 8, .25); }
    .prod-gal-item img { display: block; width: 100%; aspect-ratio: 4 / 3; object-fit: cover; }
    .prod-gal-barra { display: flex; align-items: center; justify-content: space-between; gap: 4px; padding: 4px 6px; background: var(--t-superficie, #fff); }
    .prod-gal-barra small { font-size: 11px; font-weight: 700; color: #9A6B12; }
    .prod-gal-barra .btn { width: 32px; height: 32px; padding: 0; border-radius: 8px; }
    .prod-gal-fav .fa { color: #A89A8C; }
    .prod-gal-item.favorita .prod-gal-fav .fa { color: #E3A008; }
    .prod-gal-quitar:hover { color: var(--t-peligro, #C9372C); border-color: var(--t-peligro, #C9372C); }
    .prod-galeria.ocupada .btn { pointer-events: none; opacity: .55; }
</style>
<script>
    // Imagen del producto: se sube o se elige en línea y se guarda al instante en el servidor (ImagenProducto).
    // No toca el guardado del producto (GrabarProducto): solo necesita que el producto ya tenga ID.
    (function () {
        var urlBase = base_url + 'index.php/ImagenProducto/';

        function idActual() { return Number($('#txtID').val()) || 0; }
        var maximo = 10, total = 0;
        var AYUDA = 'JPG, PNG, GIF o WEBP de hasta 6 MB cada una (se convierten a WEBP). Puedes elegir varias a la vez; la favorita ★ es la que se ve en la Caja.';
        function mostrar(url) {
            var $img = $('#prodImagenImg');
            if (url) { $img.attr('src', url).show(); $('#prodImagenVacia').hide(); }
            else { $img.removeAttr('src').hide(); $('#prodImagenVacia').show(); }
        }
        // 05-12-2026: varias imágenes, una favorita (r = respuesta de ImagenProducto: url de la favorita e imagenes)
        function pintar(r) {
            var imgs = (r && r.imagenes) || [];
            if (r && r.maximo) maximo = r.maximo;
            total = imgs.length;
            mostrar(r ? r.url : null);
            $('#prodGaleria').html($.map(imgs, function (im, i) {
                var e = function (t) { return $('<div>').text(t == null ? '' : String(t)).html(); };
                return '<div class="prod-gal-item' + (im.favorita ? ' favorita' : '') + '" data-clave="' + e(im.clave) + '">'
                    + '<img src="' + e(im.url) + '" alt="' + (im.favorita ? 'Imagen favorita' : 'Imagen ' + (i + 1)) + '" loading="lazy">'
                    + '<div class="prod-gal-barra">'
                    + '<button type="button" class="btn btn-default btn-xs prod-gal-fav" title="' + (im.favorita ? 'Es la favorita: se ve en la Caja' : 'Dejar como favorita') + '"'
                    + ' aria-label="' + (im.favorita ? 'Imagen favorita' : 'Dejar como favorita') + '" aria-pressed="' + (im.favorita ? 'true' : 'false') + '"' + (im.favorita ? ' disabled' : '') + '>'
                    + '<i class="fa ' + (im.favorita ? 'fa-star' : 'fa-star-o') + '" aria-hidden="true"></i></button>'
                    + (im.favorita ? '<small>Favorita</small>' : '<small></small>')
                    + '<button type="button" class="btn btn-default btn-xs prod-gal-quitar" title="Quitar esta imagen" aria-label="Quitar esta imagen"><i class="fa fa-trash" aria-hidden="true"></i></button>'
                    + '</div></div>';
            }).join(''));
            if (idActual()) $('#prodImagenAyuda').text(AYUDA + ' (' + total + ' de ' + maximo + ')');
        }
        function cargando(si) { $('#prodImagenVista').toggleClass('cargando', !!si); }
        function error(xhr, texto) {
            var msg = (xhr && xhr.responseJSON && xhr.responseJSON.error) || texto || 'No se pudo completar la acción';
            if (window.showAppAlert) showAppAlert('error', msg, { position: 'top-right', duration: 4000 });
            else alert(msg);
        }
        function refrescar() {
            var id = idActual();
            pintar(null);
            $('#prodImagen').toggleClass('deshabilitada', !id);
            $('#prodImagenAyuda').text(id ? AYUDA : 'Guarda el producto primero para poder agregarle imágenes.');
            if (!id) return;
            $.getJSON(urlBase + 'info', { id_producto: id }).done(function (r) { if (idActual() === id) pintar(r); });
        }

        // El modal de la Carta se abre después de cargar el ID (editar) o de limpiarlo (nuevo)
        $('#modalNuevoProducto').on('shown.bs.modal', refrescar);

        $('#btnProdImagenSubir').on('click', function () { if (idActual()) $('#prodImagenArchivo').val('').click(); });
        // Varias a la vez: se suben de a una (cada una se convierte a WEBP en el servidor); si una falla se avisa y se sigue
        $('#prodImagenArchivo').on('change', function () {
            var archivos = $.makeArray(this.files || []), id = idActual();
            if (!archivos.length || !id) return;
            if (total + archivos.length > maximo) {
                error(null, 'Puedes tener hasta ' + maximo + ' imágenes por producto (' + total + ' ya guardadas): se subirán solo las primeras ' + Math.max(0, maximo - total) + '.');
                archivos = archivos.slice(0, Math.max(0, maximo - total));
            }
            var subidas = 0;
            cargando(true);
            $('#prodGaleria').addClass('ocupada');
            (function siguiente(i) {
                if (i >= archivos.length || idActual() !== id) {
                    cargando(false);
                    $('#prodGaleria').removeClass('ocupada');
                    if (subidas > 1 && window.showAppAlert) showAppAlert('success', subidas + ' imágenes guardadas', { position: 'top-right', duration: 2500 });
                    return;
                }
                var fd = new FormData();
                fd.append('id_producto', id);
                fd.append('imagen', archivos[i]);
                $.ajax({ url: urlBase + 'subir', type: 'POST', data: fd, processData: false, contentType: false, dataType: 'json' })
                    .done(function (r) { subidas++; if (idActual() === id) pintar(r); })
                    .fail(function (x) { error(x, 'No se pudo guardar ' + archivos[i].name); })
                    .always(function () { siguiente(i + 1); });
            })(0);
        });

        // ★ deja la favorita (la que ve la Caja); la papelera quita esa imagen (si era la favorita, pasa a serlo otra)
        function accionImagen(accion, clave) {
            var id = idActual();
            if (!id) return;
            cargando(true);
            $('#prodGaleria').addClass('ocupada');
            $.post(urlBase + accion, { id_producto: id, clave: clave }, null, 'json')
                .done(function (r) { if (idActual() === id) pintar(r); })
                .fail(function (x) { error(x); })
                .always(function () { cargando(false); $('#prodGaleria').removeClass('ocupada'); });
        }
        $('#prodGaleria').on('click', '.prod-gal-fav', function () {
            accionImagen('favorita', $(this).closest('.prod-gal-item').data('clave'));
        }).on('click', '.prod-gal-quitar', function () {
            var $it = $(this).closest('.prod-gal-item'), clave = $it.data('clave'), fav = $it.hasClass('favorita');
            confirmarSistema('¿Quitar esta imagen?', fav ? (total > 1 ? 'Es la favorita: otra de las imágenes pasará a ser la favorita.' : 'El producto se verá sin foto en la Caja.') : 'Se borra del producto.',
                'Sí, quitar', function () { accionImagen('eliminar', clave); }, true);
        });

        // ---------- búsqueda en línea ----------
        var resultados = [];
        function buscar() {
            var q = $.trim($('#txtBuscarImagen').val());
            var $g = $('#gridBuscarImagen');
            if (q.length < 2) { $g.html('<div class="prod-busqueda-estado">Escribe el nombre del producto para buscar.</div>'); return; }
            $g.html('<div class="prod-busqueda-estado"><i class="fa fa-spinner fa-spin"></i> Buscando…</div>');
            $.getJSON(urlBase + 'buscar', { q: q }).done(function (r) {
                resultados = r.imagenes || [];
                if (!resultados.length) { $g.html('<div class="prod-busqueda-estado">No se encontraron imágenes. Prueba con otras palabras o en inglés.</div>'); return; }
                $g.html($.map(resultados, function (im, i) {
                    var pie = [im.autor, im.licencia].filter(Boolean).join(' · ');
                    return '<button type="button" class="prod-busqueda-item" data-i="' + i + '" title="' + $('<div>').text(im.titulo || '').html() + '">'
                        + '<img src="' + $('<div>').text(im.miniatura).html() + '" alt="" loading="lazy" referrerpolicy="no-referrer">'
                        + '<span>' + $('<div>').text(pie || 'Uso libre').html() + '</span></button>';
                }).join(''));
            }).fail(function (x) {
                $g.html('<div class="prod-busqueda-estado">' + $('<div>').text((x.responseJSON && x.responseJSON.error) || 'No se pudo buscar. Revisa la conexión a internet del servidor.').html() + '</div>');
            });
        }
        $('#btnProdImagenBuscar').on('click', function () {
            if (!idActual()) return;
            if (total >= maximo) { error(null, 'Este producto ya tiene ' + maximo + ' imágenes. Quita alguna para agregar otra.'); return; }
            $('#txtBuscarImagen').val($.trim($('#txtNombre').val()).toLowerCase());
            $('#modalBuscarImagen').modal('show');
            buscar();
        });
        $('#modalBuscarImagen').on('shown.bs.modal', function () { $('#txtBuscarImagen').focus(); })
            // Modal encima de otro modal: al cerrarlo, Bootstrap 3 quita el scroll del de abajo
            .on('hidden.bs.modal', function () { if ($('#modalNuevoProducto').hasClass('in')) $('body').addClass('modal-open'); });
        $('#btnBuscarImagenIr').on('click', buscar);
        $('#txtBuscarImagen').on('keydown', function (e) { if (e.which === 13) { e.preventDefault(); buscar(); } });

        $('#gridBuscarImagen').on('click', '.prod-busqueda-item', function () {
            var im = resultados[$(this).data('i')];
            if (!im) return;
            var $b = $(this).prop('disabled', true).css('opacity', .6);
            cargando(true);
            $.post(urlBase + 'desdeUrl', { id_producto: idActual(), url: im.url }, null, 'json')
                .done(function (r) { pintar(r); $('#modalBuscarImagen').modal('hide'); })
                .fail(function (x) { error(x); $b.prop('disabled', false).css('opacity', 1); })
                .always(function () { cargando(false); });
        });
    })();
</script>
