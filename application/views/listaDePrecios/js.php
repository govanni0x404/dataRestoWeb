<script>
    // v1.24.1: Configuraciones > "Comisión en el precio de los productos" (apagada: sin columna ni recuadro; se graba 0)
    var COMISION_HABILITADA = <?php echo !empty($comision_habilitada) ? 'true' : 'false'; ?>;
    $(function () {
        if (COMISION_HABILITADA) return;
        $('th').filter(function () { return /comisi/i.test($(this).text()); }).hide();
    });

    var base_url = "<?php echo base_url(); ?>";
    var tableResumenListaPrecios = null;
    $(document).ready(function() {
        ListadoListasDePrecios();
        ListadoDeFamilias();
        $('#ckTodasLasFamilias').prop('checked', true);
        $("#cboFamilias").attr("disabled", true);
    });

    $('#btnFiltrar').on('click', function() {
        var id_lprecio = $("#cboListaDePrecios").val();
        console.log(id_lprecio);
        if ($('#ckTodasLasListasDePrecios').prop('checked') == false) {
            if (id_lprecio == null || id_lprecio == 0) {
                showAppAlert('warning', "Debe seleccionar la lista de precios");
                return;
            }
        } else {
            id_lprecio = 0;
        }
        var id_familia = $("#cboFamilias").val();
        console.log(id_familia);
        if ($('#ckTodasLasFamilias').prop('checked') == false) {
            if (id_familia == null || id_familia == 0) {
                showAppAlert('warning', "Debe seleccionar la familia");
                return;
            }
        } else {
            id_familia = 0;
        }
        InformeListaDePrecios(id_lprecio, id_familia);

    });

    $('#ckTodasLasListasDePrecios').click(function() {
        if ($('#ckTodasLasListasDePrecios').prop('checked') == false) {
            $("#cboListaDePrecios").attr("disabled", false);
        } else {
            $("#cboListaDePrecios").attr("disabled", true);
        }
        filtrarSolo();
    });
    // v1.113.0 (pedido del usuario): la tabla muestra siempre los precios de la lista elegida: al cambiar la lista (o
    // marcar "Todas", que muestra la lista público) se vuelve a cargar sola, sin tener que apretar Filtrar
    function filtrarSolo() {
        if ($('#ckTodasLasListasDePrecios').prop('checked') || Number($('#cboListaDePrecios').val()) > 0) $('#btnFiltrar').click();
    }
    $(document).on('change', '#cboListaDePrecios', filtrarSolo);

    $('#ckTodasLasFamilias').click(function() {
        if ($('#ckTodasLasFamilias').prop('checked') == false) {
            $("#cboFamilias").attr("disabled", false);
        } else {
            $("#cboFamilias").attr("disabled", true);
        }
    });

    function showTableLoader(message) {
    if ($('#dynamic-table-loader').length) {
        $('#dynamic-table-loader').show();
        return;
    }
    
    var loaderHtml = 
        '<div id="dynamic-table-loader" style="' +
        'position: absolute; top: 0; left: 0; right: 0; bottom: 0; ' +
        'background: rgba(246, 241, 232, 0.95); ' +
        'display: flex; flex-direction: column; align-items: center; justify-content: center; ' +
        'z-index: 100; gap: 12px;">' +
        '<div style="width: 40px; height: 40px; border: 4px solid rgba(180, 67, 46,0.18); ' +
        'border-top-color: #B4432E; border-radius: 50%; animation: spin 0.8s linear infinite;"></div>' +
        '<div style="color: #3A2A22; font-size: 14px;">' + (message || 'Cargando...') + '</div>' +
        '</div>';
    
    var $wrapper = $('#tableResumenListaPrecios').closest('.dataTables_wrapper');
    if ($wrapper.length === 0) {
        $wrapper = $('#tableResumenListaPrecios').parent();
    }
    
    $wrapper.css('position', 'relative');
    $wrapper.append(loaderHtml);
    }

    function hideTableLoader() {
        $('#dynamic-table-loader').fadeOut(200, function() {
            $(this).remove();
        });
    }

    function InformeListaDePrecios(id_lprecio, id_familia) {
        let tituloExport = "Lista De Precios";
        if ($.fn.dataTable.isDataTable('#tableResumenListaPrecios')) {
            tableResumenListaPrecios = $('#tableResumenListaPrecios').DataTable();
            tableResumenListaPrecios.destroy();
        }
        tableResumenListaPrecios = $("#tableResumenListaPrecios").DataTable({
            "ajax": {
                "url": base_url + "index.php/ListaDePrecios/InformeListaDePrecios",
                "type": "POST",
                "data": {
                    'id_lprecio': id_lprecio,
                    'id_familia': id_familia,
                },
                beforeSend: function () {
                    showTableLoader("Cargando Listas de Precios...");
                },
                complete: function () {
                    hideTableLoader();
                },
                error: function () {
                    hideTableLoader();
                }
            },
            "bPaginate": true,
            "bProcessing": false,
            "pageLength": 10,
            "select": true,
            "dom": "Bfrtip",
            "ordering": true,
            "filter": true,
            "info": false,
            // v1.113.0: sin scrollX (la cabecera iba en otra tabla y la última columna quedaba cortada); si no cabe, el
            // contenedor se desplaza (tabla-ajustada en tablas-responsivas.css)
            "autoWidth": false,
            "footer": false,
            "responsive": false,
            "columns": [{
                    mData: "id_producto",
                    className: "text-center",
                    visible: false
                },
                {
                    mData: "cbarra",
                    className: "text-center"
                },
                {
                    mData: "nombre_producto",
                    className: "text-left"
                },
                {
                    mData: "nombre_familia",
                    className: "text-left"
                },
                {
                    mData: "nombre_umedida",
                    className: "text-left"
                },
                {
                    mData: "total",
                    className: "text-right",
                    render: $.fn.dataTable.render.number(',', '.', 0, '$')
                },
                // {
                //     mData: "precio_ucompra",
                //     className: "text-right",
                //     render: $.fn.dataTable.render.number(',', '.', 0, '$')
                // },
                {
                    mData: "por_ganancia",
                    className: "text-right",
                    render: function (data) {
                        return data + ' %';
                    }
                },
                {
                    mData: "costo",
                    className: "text-right",
                    render: $.fn.dataTable.render.number(',', '.', 0, '$')
                },
                {
                    mData: "por_costo",
                    className: "text-right",
                    render: function (data) {
                        return data + ' %';
                    }
                },
                {
                    mData: "monto_comision",
                    className: "text-right",
                    visible: COMISION_HABILITADA,   // v1.24.1
                    render: $.fn.dataTable.render.number(',', '.', 0, '$')
                },
            ],
            'language': {
                // traduce la linea de abajo que quedaba en ingles
                select: {
                    rows: {
                        _: " (Seleccionadas %d filas)",
                        0: " (Presione una linea a seleccionar)",
                        1: " (1 Fila seleccionada)"
                    }
                }
            },
            'buttons': [],
            "initComplete": function() {
                this.api().columns.adjust();
            }
        });
        tableResumenListaPrecios
            .on('select', function(e, dt, type, indexes) {
                var rowData = tableResumenListaPrecios.rows(indexes).data().toArray();

                /*$("#txtPonderado").val(rowData[0].pponderado);
                 $("#txtMargenEsperadoPonderado").val(rowData[0].por_ganancia_producto);

                $("#txtPrecioUCompra").val(rowData[0].precio_ucompra);
                $("#txtMargenEsperado").val(rowData[0].por_ganancia_producto);*/

                $("#idProducto").val(rowData[0].id_producto);
                llenarPrecios(rowData[0].id_producto);
                //calcularMargen();
                $('#modalCambioPrecio').modal('show');



            })
    }

    $(window).on('resize', function() {
        if ($.fn.dataTable.isDataTable('#tableResumenListaPrecios')) {
            $('#tableResumenListaPrecios').DataTable().columns.adjust();
        }
    });


    // elegir = id de la lista que debe quedar seleccionada (ej. la recién creada); sin él, la que estaba elegida
    function ListadoListasDePrecios(elegir) {
        var actual = elegir || $("#cboListaDePrecios").val();
        $.post(base_url + "index.php/ListaDePrecios/ListadoListasDePrecios", {
            id: ""
        }, function(datos) {
            var obj = typeof datos === 'string' ? jQuery.parseJSON(datos) : datos;
            var tbl = "<option value='0' disabled>Seleccione La Lista De Precios</option>";
            var hay = false;
            $.each(obj, function(index, v) {
                if (String(v.id_lprecio) === String(actual)) hay = true;
                tbl += '<option value="' + escHtml(v.id_lprecio) + '">' + escHtml(v.nombre_lprecio) + '</option>';
            });
            var $c = $("#cboListaDePrecios");
            if ($c.hasClass('select2-hidden-accessible')) $c.select2('destroy');
            $c.html(tbl);
            // Sin una elegida antes, queda la última de la lista (como antes)
            $c.val(hay ? String(actual) : $c.find('option:last').val());
            $c.select2();
            // v1.113.0: al entrar ya se ven los precios de la lista elegida
            if (!$.fn.dataTable.isDataTable('#tableResumenListaPrecios')) filtrarSolo();
        });
    }

    function ListadoDeFamilias() {
        $.post(base_url + "index.php/ListaDePrecios/ListadoDeFamilias", {
            id: ""
        }, function(datos) {
            var obj = jQuery.parseJSON(datos); // lo convierto a un objeto a json
            tbl = "<option value='0' disabled>Seleccione La Familia</option>";
            $.each(obj, function(index, v) { // recorro el array
                tbl += '<option selected value="' + v.id_familia + '">' + v.nombre_familia + '</option>';
            }); //fin each
            $("#cboFamilias").html(tbl);
            $("#cboFamilias").select2();
        });
    }

    function crearNuevaLprecio() {
        $('#idlPrecio').val("");
        $('#nombreLprecio').val("");
        $('#ModalNuevaLprecios').modal({
            backdrop: 'static',
            keyboard: false
        });
    }

    function GrabarNuevaLprecio() {
        if ($('#nombreLprecio').val() == 0) {
            showAppAlert('error',"Debe ingresar el Nombre de la nueva Lista de Precios.", {
                duration: 5000,
                image: base_url+ 'assets/img/errorGif.gif'
            });
        } else {
            //grabar datos
            IdListaPrecios = $('#idlPrecio').val();
            NombreListaPrecios = $('#nombreLprecio').val().toUpperCase().replace(/[,.'"$#%&]+/g, '');
            var miJson = {
                'id_lprecio': IdListaPrecios,
                'nombre_lprecio': NombreListaPrecios
            };
            $.post(base_url + "index.php/ListaDePrecios/grabarNuevaListaDePrecios", {
                    'prod': miJson
                }).done(function(resp) {
                    $('#ModalNuevaLprecios').modal('hide');
                    // La lista nueva aparece al tiro en el selector y queda elegida (antes había que recargar la página)
                    var r = null;
                    try { r = typeof resp === 'string' ? JSON.parse(resp) : resp; } catch (e) {}
                    var idNueva = r && r[0] && r[0].id_lprecio ? r[0].id_lprecio : null;
                    ListadoListasDePrecios(idNueva);
                    if ($.fn.DataTable.isDataTable('#tableResumenListaPrecios') && tableResumenListaPrecios.ajax.url()) {
                        tableResumenListaPrecios.ajax.reload();
                    }
                    
                    showAppAlert('success', "Se registro Exitosamente La Nueva Lista De Precios!", {
                        duration: 4000,
                        image: base_url + 'assets/img/success.gif'
                    });
                })
                .fail(function() {
                    showAppAlert('error',"- Se produjo un error al realizar el proceso, favor contacte a su administrador", {
                        duration: 5000,
                        image: base_url+ 'assets/img/errorGif.gif'
                    });
                })
                .always(function() {});
        }
    }

    // function llenarPrecios(idProducto) {
    //     $.post(base_url + "index.php/ListaDePrecios/obtenerListayPreciosDeVenta", {
    //         id_producto: idProducto
    //     }, function(datos) {
    //         var obj = $.parseJSON(datos); // lo convierto a un objeto a json
    //         tbl = '';
    //         $.each(obj, function(index, v) { // recorro el array
    //             tbl = tbl + "<tr id='" + v.id_detalle_lprecio + "'>";
    //             tbl = tbl + "<td  style= 'display:none' >" + v.id_detalle_lprecio + "</td>";
    //             tbl = tbl + "<td  style='width:30%'' >" + v.nombre_lprecio + "</td>";
    //             tbl = tbl + '<td style="width:30%" class="text-right" ><input class="text-right form-control form-control-line" type="number" min="0" name="" value="' + v.total + '"></td>';
    //             tbl = tbl + "</tr>";


    //         }); //fin each
    //         $("#detallePrecioVenta").html(tbl);

    //     });
    // }

    function llenarPrecios(idProducto) {
    $.post(base_url + "index.php/ListaDePrecios/obtenerListayPreciosDeVenta", {
        id_producto: idProducto
    }, function(datos) {

        var obj = $.parseJSON(datos);
        var tbl = '';
        // v1.38.0: la lista elegida arriba en el filtro sale primera y destacada (las demás se pueden cambiar igual)
        var elegida = $('#ckTodasLasListasDePrecios').is(':checked') ? 0 : Number($('#cboListaDePrecios').val()) || 0;
        if (elegida) obj.sort(function (a, b) { return (Number(b.id_lprecio) === elegida) - (Number(a.id_lprecio) === elegida); });

        $.each(obj, function(index, v) {

            var esElegida = elegida && Number(v.id_lprecio) === elegida;
            tbl += "<tr" + (esElegida ? " class='lp-elegida'" : "") + ">";
            tbl += "<td style='display:none'>" + v.id_detalle_lprecio + "</td>";
            tbl += "<td>" + escaparHtml(v.nombre_lprecio) + (esElegida ? "<span class='lp-etq-elegida'>Lista elegida</span>" : "") + "</td>";

            // PRECIO
            tbl += `
                <td class="text-right">
                    <input type="number" class="form-control text-right precio"
                        value="${v.total}" min="0">
                </td>
            `;

            // COMISIÓN (v1.24.1: solo con la opción encendida; sin el recuadro se graba 0)
            if (COMISION_HABILITADA) tbl += `
                <td class="text-right">
                    <input type="number" class="form-control text-right comision"
                        value="${v.monto_comision || 0}" min="0">
                </td>
            `;

            tbl += "</tr>";
        });

        $("#detallePrecioVenta").html(tbl);
    });
}

    // function grabarPrecios() {
    //     var idProducto = $("#idProducto").val();
    //     var detallePrecios = [];
    //     $("#tablePrecios tbody tr").each(function(index) {
    //         $(this).children("td").each(function(index2) {
    //             valorLista = 0;
    //             switch (index2) {
    //                 case 0: //id producto
    //                     idDetalleLprecio = $(this).html();
    //                     break;
    //                 case 2: // precio
    //                     var row = $(this);
    //                     if (row.find('input[type="number"]').val()) {
    //                         valorLista = row.find('input[type="number"]').val();
    //                     }

    //                     detallePrecios.push({
    //                         'id_producto': idProducto,
    //                         'id_detalle_lprecio': idDetalleLprecio,
    //                         'total': valorLista
    //                     });
    //                     break;
    //             }
    //         });
    //     }); //fin recorrer tabla

    //     console.log(detallePrecios);
    //     $.post(base_url + "index.php/ListaDePrecios/grabarPrecios", {
    //             detalle: detallePrecios
    //         }, function() {}).done(function(datos) {
    //             console.log(datos);
    //             showAppAlert('success', "Se registro Exitosamente El Cambio De Precio!", {
    //                 duration: 4000,
    //                 image: base_url + 'assets/img/success.gif'
    //             });
    //             $('#modalCambioPrecio').modal('hide');
    //             tableResumenListaPrecios.ajax.reload();
    //         })
    //         .fail(function() {
    //             alert("Se produjo un error al realizar el proceso, favor contacte a su administrador");
    //         })
    //         .always(function() {});


    // } // fin grabar precios

    function grabarPrecios() {

    var idProducto = $("#idProducto").val();
    var detallePrecios = [];

    $("#tablePrecios tbody tr").each(function () {

        var idDetalleLprecio = $(this).find("td:eq(0)").text();
        var precio = $(this).find("input.precio").val() || 0;
        var comision = $(this).find("input.comision").val() || 0;

        detallePrecios.push({
            id_producto: idProducto,
            id_detalle_lprecio: idDetalleLprecio,
            total: precio,
            monto_comision: comision
        });
    });

    $.post(base_url + "index.php/ListaDePrecios/grabarPrecios", {
        detalle: detallePrecios
    }).done(function () {

        showAppAlert('success', "Se registraron los cambios correctamente", {
            duration: 4000,
            image: base_url + 'assets/img/success.gif'
        });

        $('#modalCambioPrecio').modal('hide');
        tableResumenListaPrecios.ajax.reload();

    }).fail(function () {
        showAppAlert('error', "Error al grabar precios");
    });
}

// ---- v1.38.0 (pedido del usuario): copiar los precios de una lista a otra ----
function abrirCopiarPrecios() {
    var listas = $('#cboListaDePrecios option').filter(function () { return Number(this.value) > 0; });
    if (listas.length < 2) { showAppAlert('error', 'Se necesitan al menos 2 listas de precios para copiar'); return; }
    var ops = listas.map(function () { return '<option value="' + this.value + '">' + $('<div>').text($(this).text()).html() + '</option>'; }).get().join('');
    $('#cpOrigen').html(ops);
    $('#cpDestino').html(ops);
    var actual = $('#cboListaDePrecios').val();
    if (Number(actual) > 0) $('#cpOrigen').val(actual);
    $('#cpDestino').val($('#cpDestino option').filter(function () { return this.value !== $('#cpOrigen').val(); }).first().val());
    $('#cpFamilia').html('<option value="0">Todas las familias</option>' + $('#cboFamilias option').filter(function () { return Number(this.value) > 0; })
        .map(function () { return '<option value="' + this.value + '">' + $('<div>').text($(this).text()).html() + '</option>'; }).get().join(''));
    $('#cpAjuste').val('0');
    $('#cpSoloSinPrecio').prop('checked', false);
    resumenCopiarPrecios();
    $('#ModalCopiarPrecios').modal('show');
}
function resumenCopiarPrecios() {
    var o = $('#cpOrigen option:selected').text(), d = $('#cpDestino option:selected').text(), a = Number($('#cpAjuste').val()) || 0;
    var f = Number($('#cpFamilia').val()) ? $('#cpFamilia option:selected').text() : '';
    var ej = Math.round(1000 * (1 + a / 100));
    $('#cpResumenPrecios').html($('#cpOrigen').val() === $('#cpDestino').val() ? '<span class="text-danger">Elige dos listas distintas.</span>'
        : 'Los precios de <b>' + $('<div>').text(o).html() + '</b> pasan a <b>' + $('<div>').text(d).html() + '</b>'
            + (a ? (a > 0 ? ', <b>' + a + '% más caros</b>' : ', <b>' + Math.abs(a) + '% más baratos</b>') + ' (ej. $1.000 → $' + ej.toLocaleString('es-CL') + ')' : ', iguales')
            + (f ? ', solo de la familia <b>' + $('<div>').text(f).html() + '</b>' : '')
            + ($('#cpSoloSinPrecio').is(':checked') ? ', solo donde no tienen precio' : '') + '.'
            + '<br><small>Los productos sin precio en la lista de origen no se tocan.</small>');
}
$(document).on('change input', '#cpOrigen, #cpDestino, #cpAjuste, #cpFamilia, #cpSoloSinPrecio', resumenCopiarPrecios);
$(document).on('click', '#btnCopiarPrecios', function () {
    var d = { origen: $('#cpOrigen').val(), destino: $('#cpDestino').val(), ajuste: $('#cpAjuste').val() || 0,
        id_familia: $('#cpFamilia').val() || 0, solo_sin_precio: $('#cpSoloSinPrecio').is(':checked') ? 1 : 0 };
    if (d.origen === d.destino) { toastr.warning('Elige dos listas distintas'); return; }
    var destino = $('#cpDestino option:selected').text();
    confirmarSistema('¿Copiar los precios?', 'Se van a cambiar los precios de ' + destino + (d.solo_sin_precio ? ' (solo donde no tienen precio)' : '') + '.', 'Sí, copiar', function () {
        var $b = $('#btnCopiarPrecios').prop('disabled', true);
        $.ajax({ url: base_url + 'index.php/ListaDePrecios/copiarPrecios', type: 'POST', dataType: 'json', data: d }).done(function (r) {
            $('#ModalCopiarPrecios').modal('hide');
            setTimeout(function () {
                swal({ title: '¡Precios copiados!', type: 'success', confirmButtonText: 'Aceptar',
                    text: destino + ': ' + r.actualizados + (r.actualizados === 1 ? ' precio cambiado' : ' precios cambiados')
                        + (r.nuevos ? ' y ' + r.nuevos + (r.nuevos === 1 ? ' producto agregado' : ' productos agregados') + ' a la lista' : '') + '.' });
            }, 400);
            if ($('#btnFiltrar').length) $('#btnFiltrar').click();
        }).fail(function (x) { showAppAlert('error', (x.responseJSON && x.responseJSON.error) || 'No se pudieron copiar los precios'); })
            .always(function () { $b.prop('disabled', false); });
    });
});
</script>
