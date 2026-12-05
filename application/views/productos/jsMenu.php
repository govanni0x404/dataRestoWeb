<script>
    // v1.24.0: el aviso que manda el servidor ({error}, código 400) o uno general
    function errorMenuServidor(xhr, porDefecto) {
        var msg = '';
        try { msg = (xhr.responseJSON && xhr.responseJSON.error) || JSON.parse(xhr.responseText).error || ''; } catch (e) {}
        showAppAlert('error', msg || porDefecto || "- Se produjo un error al realizar el proceso, favor contacte a su administrador", {
            duration: 6000,
            image: base_url + 'assets/img/errorGif.gif'
        });
    }

    var base_url = "<?php echo base_url(); ?>";
    tableListadoMenu = $('#tableListadoMenu').DataTable();
//     tableCategoriasMenuModal = $('#tableCategoriasMenuModal').DataTable();
    $(document).ready(function() {
        ListadoDeMenu(); // Esta llama a la de funciones.php para el SELECT
        ListadoDeMenuTable(); // Esta llama a la de abajo para la TABLA
        
        // Listener para el selector de productos en composición
        $('#cboSelectorProductosFinal').on('change', function() {
            let idProd = $(this).val();
            if(idProd && idProd != "0") {
                if(typeof productosCarta !== 'undefined' && productosCarta[idProd]) {
                    let info = productosCarta[idProd];
                    let costo = info.pponderado || info.precio_ucompra || 0;
                    $('#CostoCategoriaMenu').val(costo);
                    $('#AdicionalCategoriaMenu').val(0); // Reset adicional por seguridad
                    if(costo > 0) {
                        $('#labelRecetaProducto').text("CON COSTO");
                    } else {
                        $('#labelRecetaProducto').text("SIN COSTO");
                    }
                }
            } else {
                // Limpiar todo si selecciona "Seleccione el producto"
                $('#CostoCategoriaMenu').val(0);
                $('#AdicionalCategoriaMenu').val(0);
                $('#labelRecetaProducto').text("SIN RECETA");
            }
        });
    });

    function QuitarMenuDeProducto() {
        $('#cboMenu').val(0).trigger('change');
    }

    function AbrirModalListadoMenu() {
        let idMenuSeleccionado = $('#cboMenu').val();
        ListadoDeMenuModal(idMenuSeleccionado);
        $('#ModalListadoMenus').modal({
            backdrop: 'static',
            keyboard: false
        });
        
        if(idMenuSeleccionado && idMenuSeleccionado != "0") {
            setTimeout(function() {
                $('#cboMenuModal').val(idMenuSeleccionado).trigger('change');
            }, 500);
        }
    }

    $('#cboMenuModal').on('change', function() {
        let id_menu = $(this).val();
        if(id_menu && id_menu != "0") {
            ListadoCategoriaMenuModal(id_menu);
            CalcularCostosMenu(id_menu);
        } else {
            $('#bodyCategoriasMenuModal').html("");
            $('#txtCostoTotalMenu').val(0);
            $('#txtPorcentajeCostoMenu').val(0);
        }
    });

    function ListadoDeMenuModal(objSelected) {
        $.post(base_url + "index.php/Productos/ListadoDeMenu", {
            id: ""
        }, function(datos) {
            var obj = jQuery.parseJSON(datos);
            var actualModal = $('#cboMenuModal').val();
            var actualCat = $('#cboMenusModalCategorias').val();
            
            var sel = objSelected || actualModal || 0;
            
            tbl = '<option disabled value="0">Seleccione El Menu</option>';
            if (!sel || sel == "0") {
                tbl = '<option selected disabled value="0">Seleccione El Menu</option>';
            }

            $.each(obj, function(index, v) {
                if (v.id_menu == sel) {
                    tbl += '<option selected value="' + v.id_menu + '">' + v.nombre_menu + '</option>';
                } else {
                    tbl += '<option value="' + v.id_menu + '">' + v.nombre_menu + '</option>';
                }
            });
            $("#cboMenuModal").html(tbl);
            $("#cboMenuModal").select2();
            
            // Para el modal de categorías
            var selCat = objSelected || actualCat || 0;
            var tblCat = '<option disabled value="0">Seleccione El Menu</option>';
            if (!selCat || selCat == "0") {
                tblCat = '<option selected disabled value="0">Seleccione El Menu</option>';
            }
            $.each(obj, function(index, v) {
                if (v.id_menu == selCat) {
                    tblCat += '<option selected value="' + v.id_menu + '">' + v.nombre_menu + '</option>';
                } else {
                    tblCat += '<option value="' + v.id_menu + '">' + v.nombre_menu + '</option>';
                }
            });
            $("#cboMenusModalCategorias").html(tblCat);
            $("#cboMenusModalCategorias").select2();
            
            // Si hay un menú seleccionado, cargar sus categorías automáticamente
            if (selCat && selCat != "0") {
                ListadoCategoriasAbajo(selCat);
            }
        });
    }

    function CalcularCostosMenu(id_menu) {
        // Obtenemos los costos totales y precio de venta para el pie del modal
        $.post(base_url + "index.php/Productos/obtenerCategoriaMenu", {
            'id_menu': id_menu, 
        }, function(datos) {
            var obj = $.parseJSON(datos);
            var costoTotal = 0;
            $.each(obj.aaData, function(index, v) {
                costoTotal += parseFloat(v.costo_promedio_receta || 0);
            });
            $('#txtCostoTotalMenu').val(costoTotal);
            
            // Calcular % de costo
            let precioVenta = 0;
            $("#detallePrecioVenta input").each(function() {
                if($(this).val() > 0) {
                    precioVenta = $(this).val();
                    return false; // break
                }
            });
            $('#txtPrecioVentaMenu').val(precioVenta);
            
            if(precioVenta > 0) {
                let porcentaje = (costoTotal / precioVenta) * 100;
                $('#txtPorcentajeCostoMenu').val(porcentaje.toFixed(2) + "%");
            } else {
                $('#txtPorcentajeCostoMenu').val("0%");
            }
        });
    }

    function AbrirModalNuevoMenu() {
        $('#txtIdMenu').val("");
        $('#txtNombreMenu').val("");
        $('#ckVigenciaMenu').prop('checked', true);
        ListadoMenuAbajo();
        $('#ModalNuevoMenu').modal({
            backdrop: 'static',
            keyboard: false
        });
    }

    var menusCargados = {};
    function ListadoMenuAbajo() {
        $.post(base_url + "index.php/Productos/obtenerListadoMenu", {}, function(datos) {
            var obj = $.parseJSON(datos);
            var tbl = '';
            menusCargados = {};
            $.each(obj.aaData, function(index, v) {
                menusCargados[v.id_menu] = v;
                tbl += "<tr style='cursor:pointer' onclick='CargarMenuParaEditar(" + v.id_menu + ")'>";
                tbl += "<td>" + v.id_menu + "</td>";
                tbl += "<td>" + v.nombre_menu + "</td>";
                tbl += "</tr>";
            });
            $("#bodyMenuAbajo").html(tbl);
        });
    }

    function CargarMenuParaEditar(id) {
        let v = menusCargados[id];
        if(!v) return;
        $('#txtIdMenu').val(v.id_menu);
        $('#txtNombreMenu').val(v.nombre_menu);
        $('#ckVigenciaMenu').prop('checked', v.vigente == 'SI');
    }

    function ListadoDeMenuTable() {
        let tituloExport = "CARTA DE PRODUCTOS";
        if ($.fn.dataTable.isDataTable('#tableListadoMenu')) {
            tableListadoMenu = $('#tableListadoMenu').DataTable();
            tableListadoMenu.destroy();
        }
        tableListadoMenu = $("#tableListadoMenu").DataTable({
            "ajax": {
                "url": base_url + "index.php/Productos/obtenerListadoMenu",
                "type": "POST",
                "data": {

                }
            },
            "bPaginate": false,
            "bProcessing": false,
            "pageLength": 10,
            "select": false,
            "dom": "Brtip",
            "ordering": true,
            "filter": false,
            "info": false,
            "footer": false,
            "responsive": {
                details: {
                    type: 'column',
                    target: -1
                }
            },
            "columns": [{
                    mData: "id_menu",
                    className: "text-left",
                    visible: false
                },
                {
                    mData: "nombre_menu",
                    className: "text-left"
                },
                {
                    mData: "vigente",
                    className: "text-center"
                },
                /*
                                {
                                    mData: "btn_accion",
                                    className: "text-center"
                                },*/
                {
                    mData: "btnCategoriasMenu",
                    className: "text-center"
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
            'buttons': []
        });
        /*tableListadoMenu.on('select', function(e, dt, type, indexes) {
                var rowData = tableListadoMenu.rows(indexes).data().toArray();
             AbrirModalListadoCategoriasMenu();
                
            });*/
    }

    function GrabarNuevoMenu() {
        if ($('#txtNombreMenu').val() === '') {
            showAppAlert('error',"- El Nombre del menu, no puede quedar en Blanco", {
                duration: 5000,
                image: base_url+ 'assets/img/errorGif.gif'
            });
            return;
        }
        else {
            IdMenu = $('#txtIdMenu').val();
            NombreMenu = $('#txtNombreMenu').val().toUpperCase().replace(/[,.'"$#%&]+/g, '');
            // El modal no tiene el checkbox #ckVigenciaMenu: antes todo menú se grababa como NO vigente.
            // Sin checkbox, un menú nuevo queda vigente y uno editado conserva su vigencia actual.
            var $ckVigenciaMenu = $('#ckVigenciaMenu');
            var vigenciaMenu;
            if ($ckVigenciaMenu.length) {
                vigenciaMenu = $ckVigenciaMenu.is(":checked") ? 1 : 0;
            } else if (IdMenu && menusCargados[IdMenu]) {
                vigenciaMenu = menusCargados[IdMenu].vigente == 'SI' ? 1 : 0;
            } else {
                vigenciaMenu = 1;
            }
            var miJson = {
                'id_menu': IdMenu,
                'nombre_menu': NombreMenu,
                'vigente': vigenciaMenu
            };
        };
        
            $.post(base_url + "index.php/Productos/grabarNuevoMenu", {
                'prod': miJson
            }).done(function(response) {
                var res = JSON.parse(response);
                var newId = res[0].id_menu;
                
                ListadoMenuAbajo();
                if (typeof tableListadoMenu !== 'undefined' && tableListadoMenu.ajax) {
                    tableListadoMenu.ajax.reload();
                }
                
                // Recargar combos y seleccionar el nuevo
                ListadoDeMenu(newId); 
                ListadoDeMenuModal(newId);
                $('#txtNombreMenu').val("");
                
                showAppAlert('success', "Se registro Exitosamente El Menu!", {
                    duration: 4000,
                    image: base_url + 'assets/img/success.gif'
                });
            })
            .fail(function(xhr) { errorMenuServidor(xhr); });   // v1.24.0: el aviso del servidor (ej. nombre repetido)
    }

    //CATEGORIA MENU 

    function AbrirModalListadoCategoriasMenu(id_menu) {
        ListadoCategoriaMenuModal(id_menu);
        $('#ModalListadoCategoriasMenu').modal({
            backdrop: 'static',
            keyboard: false
        });
    }

    function AbrirModalNuevaCategoriasMenu() {
        $('#IdCategoria').val("");
        $('#txtNombreCategoria').val("");
        $('#ckVigenciaCategoria').prop('checked', true);
        
        let idMenuSeleccionado = $('#cboMenuModal').val();
        ListadoDeMenuModal(idMenuSeleccionado); // Llena cboMenusModalCategorias y mantiene selección
        
        $('#ModalNuevaCategoria').modal({
            backdrop: 'static',
            keyboard: false
        });
    }

    $('#cboMenusModalCategorias').on('change', function() {
        let id_menu = $(this).val();
        if(id_menu && id_menu != "0") {
            ListadoCategoriasAbajo(id_menu);
        } else {
            $('#bodyCategoriasAbajo').html("");
        }
    });

    var categoriasCargadas = {};
    function ListadoCategoriasAbajo(id_menu) {
        $.post(base_url + "index.php/Productos/obtenerCategoriaMenu", {
            'id_menu': id_menu
        }, function(datos) {
            var obj = $.parseJSON(datos);
            var tbl = '';
            categoriasCargadas = {};
            $.each(obj.aaData, function(index, v) {
                categoriasCargadas[v.id_categoria_menu] = v;
                tbl += "<tr style='cursor:pointer' onclick='CargarCategoriaParaEditar(" + v.id_categoria_menu + ")'>";
                tbl += "<td>" + v.id_categoria_menu + "</td>";
                tbl += "<td>" + v.nombre_categoria_menu + "</td>";
                tbl += "<td>" + v.vigente + "</td>";
                tbl += "</tr>";
            });
            $("#bodyCategoriasAbajo").html(tbl);
        });
    }

    function CargarCategoriaParaEditar(id) {
        let v = categoriasCargadas[id];
        if(!v) return;
        $('#IdCategoria').val(v.id_categoria_menu);
        $('#txtNombreCategoria').val(v.nombre_categoria_menu);
        $('#ckVigenciaCategoria').prop('checked', v.vigente == 'SI');
        $('#cboMenusModalCategorias').val(v.id_menu).trigger('change');
    }

    function ListadoCategoriaMenuModal(id_menu) {
        let tituloExport = "CATEGORIAS";
        
        // Guardar el id_menu en un input hidden o variable global
        $('#current_id_menu').val(id_menu); // Agregar un input hidden en tu modal
        
        if ($.fn.dataTable.isDataTable('#tableCategoriasMenuModal')) {
            tableCategoriasMenuModal = $('#tableCategoriasMenuModal').DataTable();
            tableCategoriasMenuModal.destroy();
        }
        tableCategoriasMenuModal = $("#tableCategoriasMenuModal").DataTable({
            "ajax": {
                "url": base_url + "index.php/Productos/obtenerCategoriaMenu",
                "type": "POST",
                "data": {
                    'id_menu': id_menu, 
                    'solo_vigentes': '1',
                }
            },
            "bPaginate": false,
            "bProcessing": false,
            "pageLength": 10,
            "select": false,
            "dom": "Brtip",
            "ordering": true,
            "filter": false,
            "info": false,
            "footer": false,
            "responsive": {
                details: {
                    type: 'column',
                    target: -1
                }
            },
            "columns": [
                {mData: "id_categoria_menu", className: "text-left"},
                {mData: "id_menu", className: "text-left", visible: false},
                {mData: "nombre_categoria_menu", className: "text-left"},
                {mData: "costo_promedio_receta", className: "text-center"},
                {mData: "btnAgregarProductosCategoria", className: "text-center"},
            ],
            'language': {
                select: {
                    rows: {
                        _: " (Seleccionadas %d filas)",
                        0: " (Presione una linea a seleccionar)",
                        1: " (1 Fila seleccionada)"
                    }
                }
            },
            'buttons': []
        });
    }

    function GrabarCategoriaMenu() {
        if (!$('#cboMenusModalCategorias').val() || $('#cboMenusModalCategorias').val() === "0") {
            showAppAlert('error',"- Debe Seleccionar un Menu", {
                duration: 5000,
                image: base_url+ 'assets/img/errorGif.gif'
            });
            return;
        }
        if ($('#txtNombreCategoria').val() === "") {
            showAppAlert('error',"- Falta Ingresar el Nombre de la Categoria", {
                duration: 5000,
                image: base_url+ 'assets/img/errorGif.gif'
            });
            return;
        } else {
            IdCategoria = $('#IdCategoria').val();
            IdMenu = $('#cboMenusModalCategorias').val();
            NombreCategoria = $('#txtNombreCategoria').val().toUpperCase().replace(/[,.'"$#%&]+/g, '');
            if ($('#ckVigenciaCategoria').is(":checked")) {
                var vigenciaCategoria = 1
            } else {
                var vigenciaCategoria = 0
            }
            var miJson = {
                'id_categoria_menu': IdCategoria,
                'id_menu': IdMenu,
                'nombre_categoria_menu': NombreCategoria,
                'vigente': vigenciaCategoria
            };
        };
        $.post(base_url + "index.php/Productos/grabarNuevaCategoria", {
                'prod': miJson
            }).done(function() {
                ListadoCategoriasAbajo(IdMenu);
                
                // Recargar listado en el modal principal y asegurar que el menú siga seleccionado
                ListadoDeMenuModal(IdMenu);
                ListadoCategoriaMenuModal(IdMenu);
                $('#txtNombreCategoria').val("");
                
                showAppAlert('success', "Se registro Exitosamente La Categoria!", {
                    duration: 4000,
                    image: base_url + 'assets/img/success.gif'
                });
            })
            .fail(function(xhr) { errorMenuServidor(xhr); })   // v1.24.0: el aviso del servidor (ej. categoría repetida)
            .always(function() {});
    }



    function AbrirComposicionDesdeListado() {
        // Encontrar la fila seleccionada en la tabla tableCategoriasMenuModal
        let selectedRow = $("#tableCategoriasMenuModal tbody tr.selected");
        if (selectedRow.length == 0) {
            showAppAlert('warning', "Por favor, seleccione una categoría de la tabla primero (haga clic en una fila)");
            return;
        }
        
        // Usar DataTables API para obtener el ID real desde la data de la fila (aunque sea oculta)
        let table = $('#tableCategoriasMenuModal').DataTable();
        let data = table.row(selectedRow).data();
        let id_categoria_menu = data ? data.id_categoria_menu : null;
        
        if(!id_categoria_menu) {
            showAppAlert('error', "No se pudo obtener el ID de la categoría seleccionada");
            return;
        }
        
        AbrirModalProductosAgregadosACategoria(id_categoria_menu);
    }

    // Listener para seleccionar filas en la tabla de categorías del listado
    $(document).on('click', '#tableCategoriasMenuModal tbody tr', function() {
        $("#tableCategoriasMenuModal tbody tr").removeClass('selected').css('background-color', '');
        $(this).addClass('selected').css('background-color', '#FBEEE8');
    });

    //PRODUCTOS AGREGADOS A LA CATEGORIA
    // Array local para manejar los cambios pendientes (no se graban hasta presionar GRABAR)
    var detallesCategoriaActual = [];  // estado actual (en memoria)
    var detallesCategoriaOriginal = []; // snapshot al abrir el modal
    var nextTempId = -1; // IDs negativos = registros nuevos (aún no grabados)

    function AbrirModalProductosAgregadosACategoria(id_categoria_menu) {
        console.log("Abriendo modal... ID Categoria:", id_categoria_menu);
        let catData = categoriasCargadas[id_categoria_menu];
        let menuId = $('#cboMenuModal').val();
        let menuNombre = $("#cboMenuModal option:selected").text();
        let catNombre = catData ? catData.nombre_categoria_menu : "Categoría";
        
        $("#labelMenuCategoriaDestacado").text(menuNombre + " -> " + catNombre);
        $("#labelMenuCategoriaDestacado").attr('data-id-categoria', id_categoria_menu);
        
        NuevoDetalleProducto();
        
        ListadoDeAgregadosParaElProducto(null, "#cboSelectorProductosFinal");
        
        // Cargar productos desde el servidor y guardar snapshot
        cargarProductosCategoriaDesdeServidor(id_categoria_menu, function() {
            ObtenerConfiguracionesCategoriaMenu(id_categoria_menu);
        });
        
        $('#ModalAgregarProductosAcategorias').modal({
            backdrop: 'static',
            keyboard: false
        });
    }

    // Evento al cerrar el modal sin grabar: revertir cambios en memoria
    $('#ModalAgregarProductosAcategorias').on('hidden.bs.modal', function() {
        // Restaurar desde snapshot original (descarta cambios no grabados)
        detallesCategoriaActual = detallesCategoriaOriginal.map(function(item) {
            return $.extend({}, item);
        });
        NuevoDetalleProducto();
    });

    function cargarProductosCategoriaDesdeServidor(id_categoria_menu, callback) {
        $.post(base_url + "index.php/Productos/obtenerProductosQueConformanElMenu", {
            id_categoria_menu: id_categoria_menu
        }, function(datos) {
            var obj = $.parseJSON(datos);
            detallesCategoriaOriginal = obj.map(function(item) {
                return $.extend({}, item);
            });
            detallesCategoriaActual = obj.map(function(item) {
                return $.extend({}, item);
            });
            renderizarTablaDetalleCategoria();
            if(typeof callback === 'function') callback();
        });
    }

    function renderizarTablaDetalleCategoria() {
        var tbl = '';
        var totalCostoReceta = 0;
        var cantItems = 0;
        detallesCargados = {};

        $.each(detallesCategoriaActual, function(index, v) {
            let idDetalle = v.id_detalle_categoria_menu;
            detallesCargados[idDetalle] = v;

            tbl += "<tr data-id='" + idDetalle + "' onclick='CargarDetalleParaEditar(" + idDetalle + ")'>";
            tbl += "<td>" + (idDetalle > 0 ? idDetalle : '') + "</td>";
            tbl += "<td>" + escaparHtml(v.nombre_producto) + "</td>";
            tbl += "<td class='text-right'>" + (v.costo_receta || 0) + "</td>";
            tbl += "<td class='text-right'>" + (v.costo_adicional_venta || 0) + "</td>";
            tbl += "<td class='text-center'>" + (v.permite_cambio == 't' || v.permite_cambio == true ? 'SÍ' : 'NO') + "</td>";
            tbl += "<td class='text-center'>" + (v.imprimir == 't' || v.imprimir == true ? 'SÍ' : 'NO') + "</td>";
            // v1.61.6 (pedido del usuario): quitar desde la misma fila, con el ícono rojo
            tbl += "<td class='pc-quitar'><button type='button' class='pc-btn-quitar' title='Quitar de la categoría' aria-label='Quitar "
                + escaparHtml(v.nombre_producto) + "' onclick='event.stopPropagation(); QuitarProductoDeCategoria(" + idDetalle + ")'><i class='fa fa-trash'></i></button></td>";
            tbl += "</tr>";

            totalCostoReceta += parseFloat(v.costo_receta) || 0;
            cantItems++;
        });

        // v1.24.10: categoría vacía con un aviso
        if (!cantItems) tbl = "<tr class='pc-sin'><td colspan='7'><div class='pc-vacio'><i class='fa fa-cutlery'></i>Aún no hay productos en esta categoría.<br>Elige uno a la izquierda y presiona <b>Añadir</b>.</div></td></tr>";
        $("#DetalleCategoria").html(tbl);
        $("#lblCantProductosCategoria").text(cantItems);
    }

    function NuevoDetalleProducto() {
        $('#IdDetalleCategoria').val("");
        $('#IdDetalleCategoriaReal').val("");
        $('#cboSelectorProductosFinal').val(0).trigger('change');
        $('#CostoCategoriaMenu').val("0");
        $('#AdicionalCategoriaMenu').val("0");
        $('#ckPermiteCambio').prop('checked', true);
        $('#ckImprimir').prop('checked', true);
        $('#labelRecetaProducto').text("SIN RECETA");
        $("#tableDetalleCategoria tbody tr").removeClass('selected');
    }

    // SOLO para compatibilidad si se llama desde otro lado
    function obtenerProductosQueConformanElMenu(id_categoria_menu) {
        cargarProductosCategoriaDesdeServidor(id_categoria_menu, null);
    }

    var detallesCargados = {};

    function CargarDetalleParaEditar(idDetalle) {
        // Buscar en el array local (usa string/int comparación flexible)
        let v = null;
        $.each(detallesCategoriaActual, function(i, item) {
            if(String(item.id_detalle_categoria_menu) === String(idDetalle)) {
                v = item;
                return false;
            }
        });
        if(!v) return;
        
        // Resaltado visual
        // v1.24.10: por su id (antes, al tocar uno nuevo sin grabar se resaltaban todos los nuevos)
        $("#tableDetalleCategoria tbody tr").removeClass('selected')
            .filter(function () { return String($(this).data('id')) === String(idDetalle); }).addClass('selected');

        if ($('#cboSelectorProductosFinal').find("option[value='" + v.id_producto + "']").length) {
            $('#cboSelectorProductosFinal').val(v.id_producto).trigger('change');
        } else {
            var newOption = new Option(v.nombre_producto, v.id_producto, true, true);
            $('#cboSelectorProductosFinal').append(newOption).trigger('change');
        }

        // Guardar el ID real para la lógica y el ID de visualización para el usuario
        $('#IdDetalleCategoriaReal').val(v.id_detalle_categoria_menu);
        $('#IdDetalleCategoria').val(v.id_detalle_categoria_menu > 0 ? v.id_detalle_categoria_menu : "");
        
        $('#CostoCategoriaMenu').val(v.costo_receta);
        $('#AdicionalCategoriaMenu').val(v.costo_adicional_venta);
        $('#ckPermiteCambio').prop('checked', v.permite_cambio == 't' || v.permite_cambio == true);
        $('#ckImprimir').prop('checked', v.imprimir == 't' || v.imprimir == true);
        $('#labelRecetaProducto').text(v.costo_receta > 0 ? "CON RECETA" : "SIN RECETA");
    }

    function actualizarCostoRecetaCategoriaMenu() {
        var detalleComposicionMenu = [];
        $("#tableDetalleCategoria tbody tr").each(function(index) {
            $(this).children("td").each(function(index2) {
                CostoReceta = 0;
                switch (index2) {
                    case 0:
                        idDetalleCategoriaMenu = $(this).html();
                        break;
                    case 3:
                        var row = $(this);
                        if (row.find('input[type="number"]').val()) {
                            CostoReceta = row.find('input[type="number"]').val();
                        }

                        detalleComposicionMenu.push({
                            'id_detalle_categoria_menu': idDetalleCategoriaMenu,
                            'costo_receta': CostoReceta,
                        });
                        break;
                }
            });
        });

        console.log(detalleComposicionMenu);
        $.post(base_url + "index.php/Productos/actualizarCostoRecetaCategoriaMenu", {
                detalle: detalleComposicionMenu
            }, function() {}).done(function(datos) {
                console.log(datos);
                showAppAlert('success', "Se Actualizo Exitosamente!", {
                    duration: 4000,
                    image: base_url + 'assets/img/success.gif'
                });
            })
            .fail(function() {
                showAppAlert('error', "Se produjo un error al realizar el proceso, favor contacte a su administrador");
            })
            .always(function() {});
    }

    function actualizarCostoAdicionalVentaCategoriaMenu() {
        var detalleComposicionMenu = [];
        $("#tableDetalleCategoria tbody tr").each(function(index) {
            $(this).children("td").each(function(index2) {
                CostoAdicionalVenta = 0;
                switch (index2) {
                    case 0:
                        idDetalleCategoriaMenu = $(this).html();
                        break;
                    case 4: // 
                        var row = $(this);
                        if (row.find('input[type="number"]').val()) {
                            CostoAdicionalVenta = row.find('input[type="number"]').val();
                        }

                        detalleComposicionMenu.push({
                            'id_detalle_categoria_menu': idDetalleCategoriaMenu,
                            'costo_adicional_venta': CostoAdicionalVenta,
                        });
                        break;
                }
            });
        });

        console.log(detalleComposicionMenu);
        $.post(base_url + "index.php/Productos/actualizarCostoAdicionalVentaCategoriaMenu", {
                detalle: detalleComposicionMenu
            }, function() {}).done(function(datos) {
                console.log(datos);
                showAppAlert('success', "Se Actualizo Exitosamente!", {
                    duration: 4000,
                    image: base_url + 'assets/img/success.gif'
                });
            })
            .fail(function() {
                showAppAlert('error', "Se produjo un error al realizar el proceso, favor contacte a su administrador");
            })
            .always(function() {});
    }

    // AÑADIR / ACTUALIZAR: solo modifica el array local (no llama al servidor)
    function GrabarDetalleCategoriaMenu() {
        let id_categoria_menu = $("#labelMenuCategoriaDestacado").attr('data-id-categoria');
        let id_producto = $('#cboSelectorProductosFinal').val();
        let nombre_producto = $('#cboSelectorProductosFinal option:selected').text();
        let costo_receta = $('#CostoCategoriaMenu').val();
        let costo_adicional_venta = $('#AdicionalCategoriaMenu').val();
        let permite_cambio = $('#ckPermiteCambio').is(':checked');
        let imprimir = $('#ckImprimir').is(':checked');
        let id_detalle = $('#IdDetalleCategoriaReal').val();
        
        if(!id_producto || id_producto == "0") {
             showAppAlert('error', "Debe seleccionar un producto", {
                duration: 4000,
                image: base_url + 'assets/img/errorGif.gif'
            });
            return;
        }

        // Verificar duplicado (mismo producto ya en lista, excepto el que se edita)
        let duplicado = false;
        $.each(detallesCategoriaActual, function(i, item) {
            if(String(item.id_producto) === String(id_producto) &&
               String(item.id_detalle_categoria_menu) !== String(id_detalle)) {
                duplicado = true;
                return false;
            }
        });
        if(duplicado) {
            showAppAlert('error', "Este producto ya está en la categoría.", {
                duration: 4000,
                image: base_url + 'assets/img/errorGif.gif'
            });
            return;
        }

        if(id_detalle && id_detalle !== '' && id_detalle !== '0') {
            // Actualizar registro existente en el array local
            $.each(detallesCategoriaActual, function(i, item) {
                if(String(item.id_detalle_categoria_menu) === String(id_detalle)) {
                    item.id_producto = id_producto;
                    item.nombre_producto = nombre_producto;
                    item.costo_receta = costo_receta;
                    item.costo_adicional_venta = costo_adicional_venta;
                    item.permite_cambio = permite_cambio;
                    item.imprimir = imprimir;
                    return false;
                }
            });
        } else {
            // Nuevo registro: asignar ID temporal negativo
            detallesCategoriaActual.push({
                'id_detalle_categoria_menu': nextTempId,
                'id_categoria_menu': id_categoria_menu,
                'id_producto': id_producto,
                'nombre_producto': nombre_producto,
                'costo_receta': costo_receta,
                'costo_adicional_venta': costo_adicional_venta,
                'permite_cambio': permite_cambio,
                'imprimir': imprimir,
                '_es_nuevo': true
            });
            nextTempId--;
        }

        renderizarTablaDetalleCategoria();
        NuevoDetalleProducto();
        showAppAlert('success', "Producto agregado. Presione GRABAR para confirmar los cambios.", {
            duration: 4000,
            image: base_url + 'assets/img/success.gif'
        });
    }

    // QUITAR: solo elimina del array local (no llama al servidor)
    function QuitarProductoDeCategoria(idFila) {
        // v1.61.6: llega el id de la fila (ícono rojo); sin él, el producto elegido en la lista
        let id_detalle = idFila != null ? String(idFila) : $('#IdDetalleCategoriaReal').val();
        
        if(!id_detalle || id_detalle == "" || id_detalle == "0") {
            showAppAlert('error', "Por favor, seleccione un producto de la tabla haciendo clic sobre él.", {
                duration: 4000
            });
            return;
        }

        // Remover del array local
        detallesCategoriaActual = detallesCategoriaActual.filter(function(item) {
            return String(item.id_detalle_categoria_menu) !== String(id_detalle);
        });

        renderizarTablaDetalleCategoria();
        if (idFila == null || String($('#IdDetalleCategoriaReal').val()) === String(idFila)) NuevoDetalleProducto();
        showAppAlert('warning', "Producto quitado. Presione GRABAR para confirmar los cambios.", {
            duration: 4000
        });
    }

    // ---- v1.61.6 (pedido del usuario): cuadro verde junto al producto (como en la Caja): productos por familia, marcar
    // varios y añadirlos juntos. Igual que de a uno, quedan en la lista y se confirman con GRABAR. ----
    var ep = { familia: '', elegidos: {} };
    function epProductos() {
        var info = typeof productosCarta !== 'undefined' ? productosCarta : {};
        return $('#cboSelectorProductosFinal option').map(function () {
            if (!this.value || this.value === '0') return null;
            var d = info[this.value] || {};
            return { id: String(this.value), nombre: $(this).text(), familia: $.trim(d.nombre_familia || '') || 'Sin familia' };
        }).get();
    }
    function epYaEstan() {
        var ya = {};
        $.each(detallesCategoriaActual, function (i, d) { ya[String(d.id_producto)] = true; });
        return ya;
    }
    function abrirElegirProductosCategoria() {
        ep = { familia: '', elegidos: {} };
        $('#epBuscar').val('');
        $('#epRuta').text($('#labelMenuCategoriaDestacado').text());
        pintarElegirProductos();
        $('#ModalElegirProductosCat').modal('show');
    }
    $('#ModalElegirProductosCat').on('shown.bs.modal', function () { $('#epBuscar').trigger('focus'); });
    function pintarElegirProductos() {
        var todos = epProductos(), ya = epYaEstan(), texto = $.trim($('#epBuscar').val()).toLowerCase();
        var familias = {};
        $.each(todos, function (i, p) { familias[p.familia] = (familias[p.familia] || 0) + 1; });
        var nombres = Object.keys(familias).sort(function (a, b) { return a.localeCompare(b); });
        if (ep.familia && !familias[ep.familia]) ep.familia = '';
        var chip = function (f, n, etiqueta) {
            return '<button type="button" class="ep-familia' + (ep.familia === f ? ' activa' : '') + '" data-familia="' + escaparHtml(f) + '" role="tab" aria-selected="' + (ep.familia === f) + '">'
                + escaparHtml(etiqueta) + ' <small>' + n + '</small></button>';
        };
        $('#epFamilias').html(chip('', todos.length, 'Todas') + $.map(nombres, function (f) { return chip(f, familias[f], f); }).join(''));
        var lista = $.grep(todos, function (p) {
            return (!ep.familia || p.familia === ep.familia) && (!texto || p.nombre.toLowerCase().indexOf(texto) >= 0);
        });
        $('#epGrilla').html(!todos.length ? '<div class="ep-vacio"><i class="fa fa-spinner fa-spin"></i> Cargando productos…</div>'
            : !lista.length ? '<div class="ep-vacio">No hay productos con ese nombre</div>'
            : $.map(lista, function (p) {
                if (ya[p.id]) return '<button type="button" class="ep-prod ya-esta" disabled title="Ya está en esta categoría">' + escaparHtml(p.nombre) + '<small>Ya está</small></button>';
                var on = !!ep.elegidos[p.id];
                return '<button type="button" class="ep-prod' + (on ? ' elegido' : '') + '" data-id="' + escaparHtml(p.id) + '" aria-pressed="' + on + '">' + escaparHtml(p.nombre) + '<small>' + escaparHtml(p.familia) + '</small></button>';
            }).join(''));
        contarElegirProductos();
    }
    function contarElegirProductos() {
        var n = Object.keys(ep.elegidos).length;
        $('#epCuenta').text(n === 0 ? 'Toca los productos para marcarlos' : (n === 1 ? '1 producto marcado' : n + ' productos marcados'));
        $('#epAnadir').prop('disabled', !n).html('<i class="fa fa-plus-circle"></i> ' + (n > 1 ? 'Añadir ' + n + ' productos' : 'Añadir'));
    }
    $(document).on('click', '#epFamilias .ep-familia', function () { ep.familia = String($(this).data('familia') || ''); pintarElegirProductos(); });
    $(document).on('input', '#epBuscar', pintarElegirProductos);
    $(document).on('click', '#epGrilla .ep-prod[data-id]', function () {
        var id = String($(this).data('id')), on = !ep.elegidos[id];
        if (on) ep.elegidos[id] = true; else delete ep.elegidos[id];
        $(this).toggleClass('elegido', on).attr('aria-pressed', on);
        contarElegirProductos();
    });
    $(document).on('click', '#epLimpiar', function () { ep.elegidos = {}; pintarElegirProductos(); });
    $(document).on('opciones-cargadas', '#cboSelectorProductosFinal', function () { if ($('#ModalElegirProductosCat').hasClass('in')) pintarElegirProductos(); });

    /** Añade los marcados a la lista de la categoría: cada uno con el costo de su receta; adicional, cambio e imprimir de la izquierda */
    $(document).on('click', '#epAnadir', function () {
        var ids = Object.keys(ep.elegidos), ya = epYaEstan(), n = 0;
        var idCat = $("#labelMenuCategoriaDestacado").attr('data-id-categoria');
        var adicional = $('#AdicionalCategoriaMenu').val() || 0, cambio = $('#ckPermiteCambio').is(':checked'), imprimir = $('#ckImprimir').is(':checked');
        $.each(ids, function (i, id) {
            if (ya[id]) return;
            var info = (typeof productosCarta !== 'undefined' && productosCarta[id]) || {};
            detallesCategoriaActual.push({
                'id_detalle_categoria_menu': nextTempId, 'id_categoria_menu': idCat, 'id_producto': id,
                'nombre_producto': info.nombre_producto || $('#cboSelectorProductosFinal option[value="' + id + '"]').text(),
                'costo_receta': info.pponderado || info.precio_ucompra || 0, 'costo_adicional_venta': adicional,
                'permite_cambio': cambio, 'imprimir': imprimir, '_es_nuevo': true
            });
            nextTempId--; n++;
        });
        $('#ModalElegirProductosCat').modal('hide');
        renderizarTablaDetalleCategoria();
        NuevoDetalleProducto();
        showAppAlert('success', (n === 1 ? "1 producto agregado" : n + " productos agregados") + ". Presione GRABAR para confirmar los cambios.", {
            duration: 4000, image: base_url + 'assets/img/success.gif'
        });
    });

    function ObtenerConfiguracionesCategoriaMenu(id_categoria_menu) {
        $.post(base_url + "index.php/Productos/ObtenerConfiguracionesCategoriaMenu", {
            id_categoria_menu: id_categoria_menu
        }, function(datos) {
            var obj = JSON.parse(datos);
            if(obj && obj.length > 0) {
                $('#CantMinima').val(obj[0].cantidad_minima || 0);
                $('#CantMaxima').val(obj[0].cantidad_maxima || 5);
                $('#ckEstricto').prop('checked', obj[0].estricto == 't' || obj[0].estricto == true);
                $('#lblCostoPromedioCategoria').text(obj[0].costo_promedio_receta || 0);
            }
        });
    }

    // GRABAR: aplica TODOS los cambios pendientes (productos + configuración) al servidor
    function GrabarConfiguracionCategoriaMenu() {
        let id_categoria_menu = $("#labelMenuCategoriaDestacado").attr('data-id-categoria');
        // v1.24.0: mínimo y máximo: enteros desde 0 (máximo 0 = sin límite) y el máximo no menor que el mínimo
        var cMin = $.trim($('#CantMinima').val()), cMax = $.trim($('#CantMaxima').val());
        var nMin = cMin === '' ? 0 : Number(cMin), nMax = cMax === '' ? 0 : Number(cMax);
        if (!/^\d*$/.test(cMin) || !/^\d*$/.test(cMax) || nMin > 50 || nMax > 50) {
            showAppAlert('error', 'La cantidad mínima y máxima son números enteros de 0 a 50', { duration: 5000, image: base_url + 'assets/img/errorGif.gif' });
            return;
        }
        if (nMax > 0 && nMax < nMin) {
            showAppAlert('error', 'La cantidad máxima no puede ser menor que la mínima (máximo 0 = sin límite)', { duration: 5000, image: base_url + 'assets/img/errorGif.gif' });
            return;
        }

        // 1. Calcular qué registros se eliminaron (estaban en original pero no están en actual)
        var idsOriginales = detallesCategoriaOriginal.map(function(i) { return String(i.id_detalle_categoria_menu); });
        var idsActuales   = detallesCategoriaActual.filter(function(i) { return i.id_detalle_categoria_menu > 0; })
                                                   .map(function(i) { return String(i.id_detalle_categoria_menu); });
        var eliminados = idsOriginales.filter(function(id) { return idsActuales.indexOf(id) === -1; });

        // 2. Calcular nuevos registros
        var nuevos = detallesCategoriaActual.filter(function(i) { return i._es_nuevo; });

        // 3. Calcular actualizados (en original Y en actual, pero con datos distintos)
        var actualizados = detallesCategoriaActual.filter(function(item) {
            if(item._es_nuevo) return false;
            let orig = null;
            $.each(detallesCategoriaOriginal, function(i, o) {
                if(String(o.id_detalle_categoria_menu) === String(item.id_detalle_categoria_menu)) {
                    orig = o;
                    return false;
                }
            });
            if(!orig) return false;
            return (String(orig.costo_receta) !== String(item.costo_receta) ||
                    String(orig.costo_adicional_venta) !== String(item.costo_adicional_venta) ||
                    String(orig.permite_cambio) !== String(item.permite_cambio) ||
                    String(orig.imprimir) !== String(item.imprimir) ||
                    String(orig.id_producto) !== String(item.id_producto));
        });

        // 4. Configuración de la categoría
        let configuracion = [{
            'id_categoria_menu': id_categoria_menu,
            'cantidad_minima': $('#CantMinima').val(),
            'cantidad_maxima': $('#CantMaxima').val(),
            'estricto': $('#ckEstricto').is(':checked'),
            'costo_promedio_receta': $('#lblCostoPromedioCategoria').text()
        }];

        // 5. Enviar todo al servidor
        var promises = [];

        // Eliminar quitados
        $.each(eliminados, function(i, id) {
            promises.push(
                $.post(base_url + "index.php/Productos/DeshabilitarDetalleCategoria", { id: id })
            );
        });

        // Agregar nuevos
        $.each(nuevos, function(i, item) {
            promises.push(
                $.post(base_url + "index.php/Productos/grabarDetalleCategoria", {
                    prod: {
                        'id_detalle_categoria_menu': 0,
                        'id_categoria_menu': item.id_categoria_menu,
                        'id_producto': item.id_producto,
                        'costo_receta': item.costo_receta,
                        'costo_adicional_venta': item.costo_adicional_venta,
                        'permite_cambio': item.permite_cambio,
                        'imprimir': item.imprimir
                    }
                })
            );
        });

        // Actualizar modificados
        $.each(actualizados, function(i, item) {
            promises.push(
                $.post(base_url + "index.php/Productos/grabarDetalleCategoria", {
                    prod: {
                        'id_detalle_categoria_menu': item.id_detalle_categoria_menu,
                        'id_categoria_menu': item.id_categoria_menu,
                        'id_producto': item.id_producto,
                        'costo_receta': item.costo_receta,
                        'costo_adicional_venta': item.costo_adicional_venta,
                        'permite_cambio': item.permite_cambio,
                        'imprimir': item.imprimir
                    }
                })
            );
        });

        // Configuración
        promises.push(
            $.post(base_url + "index.php/Productos/actualizarConfiguracionCategoriaMenu", {
                detalle: configuracion
            })
        );

        $.when.apply($, promises).done(function() {
            showAppAlert('success', "Cambios guardados correctamente.", {
                duration: 4000,
                image: base_url + 'assets/img/success.gif'
            });
            // Actualizar snapshot
            detallesCategoriaOriginal = detallesCategoriaActual.map(function(item) {
                return $.extend({}, item, { _es_nuevo: false });
            });
            ListadoDeMenuModal($('#cboMenuModal').val());
            ListadoCategoriaMenuModal($('#cboMenuModal').val());
            // Cerrar modal
            $('#ModalAgregarProductosAcategorias').modal('hide');
        }).fail(function(xhr) { errorMenuServidor(xhr, "Error al guardar los cambios. Intente nuevamente."); });   // v1.24.0
    }
</script>