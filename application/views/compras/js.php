<script>
var base_url = "<?php echo base_url(); ?>";
var compraValidada = false; // Variable para controlar el estado de validación

$(document).ready(function() {
    console.log("=== DOCUMENTO LISTO ===");
    
    $('#FechaCompra').daterangepicker({
        "singleDatePicker": true,
        "autoApply": true,
        "format": "DD-MM-YYYY",
        "locale": {
            "format": "DD-MM-YYYY",
            "separator": " - ",
            "applyLabel": "Aplicar",
            "cancelLabel": "Cancelar",
            "fromLabel": "Desde",
            "toLabel": "Hasta",
            "customRangeLabel": "Rango personalizado",
            "weekLabel": "S",
            "daysOfWeek": ["Do", "Lu", "Ma", "Mi", "Ju", "Vi", "Sa"],
            "monthNames": [
                "Enero", "Febrero", "Marzo", "Abril", "Mayo", "Junio",
                "Julio", "Agosto", "Septiembre", "Octubre", "Noviembre", "Diciembre"
            ],
            "firstDay": 1
        }
    });
    // Documento de compra por defecto de Configuraciones (si no hay, FACTURA ELECTRONICA como antes)
    ListadoTipoDeDocumento("<?php echo !empty($idDocCompra) ? (int)$idDocCompra : 'FACTURA ELECTRONICA'; ?>");
    ListadoInsumos("");
    ListarProveedores("");
    
    // Todos los campos habilitados desde el inicio
    $('#GrabaIngresoDeCompra').attr("disabled", true);
    
    console.log("Botón GrabaIngresoDeCompra encontrado:", $('#GrabaIngresoDeCompra').length);
    console.log("Botón btnAgregarALista encontrado:", $('#btnAgregarALista').length);

    registrarEventosCompras();
});

// Variable para controlar si estamos en proceso de validación
var validandoCompra = false;

function registrarEventosCompras() {
    $(document)
        .off('change.compras', '#cboProductosCompra')
        .on('change.compras', '#cboProductosCompra', function() {
            var idInsumo = $(this).val();
    
            // Si no hay producto seleccionado, salir
            if (!idInsumo || idInsumo == 0) {
                $('#spanUnidadCantidad').text('');
                return;
            }
    
            // v1.116.1 (pedido del usuario): la unidad sale siempre al elegir el producto, aunque falte la cabecera
            // (antes, si se elegía antes del proveedor o el folio, no salía hasta volver a elegirlo)
            cargarUnidadMedida(idInsumo);
            if (compraValidada) return;
    
            // Si estamos en proceso de validación, no hacer nada
            if (validandoCompra) {
                return;
            }
    
            // Verificar que los campos de cabecera estén llenos
            var idProveedor = $('#cboProveedorCompra').val();
            var idTdocumento = $('#cboDocumentoCompra').val();
            var NumeroDocumento = $('#FolioDocumento').val();
            var fechaSeleccionada = $('#FechaCompra').val();
    
            if (!idProveedor || idProveedor == 0) {
                showAppAlert('error',"Debe seleccionar primero al proveedor", {
                    duration: 5000,
                    image: base_url+ 'assets/img/errorGif.gif'
                });
                return;
            }

            if (!idTdocumento || idTdocumento == 0) {
                showAppAlert('error',"- Debe seleccionar el documento de compra primero", {
                    duration: 5000,
                    image: base_url+ 'assets/img/errorGif.gif'
                });
                return;
            }

            if (!NumeroDocumento || NumeroDocumento == 0 || NumeroDocumento.length == 0) {
                showAppAlert('error',"- Debe indicar el folio del documento primero", {
                    duration: 5000,
                    image: base_url+ 'assets/img/errorGif.gif'
                });
                return;
            }

            if (!fechaSeleccionada || fechaSeleccionada == 'undefined' || fechaSeleccionada.length == 0) {
                showAppAlert('error',"- Debe indicar la fecha de compra primero", {
                    duration: 5000,
                    image: base_url+ 'assets/img/errorGif.gif'
                });
                return;
            }

            // Guardar el producto seleccionado
            var productoSeleccionado = idInsumo;

            // Marcar que estamos validando
            validandoCompra = true;

            // Validar la compra
            ValidarCompra(function(success) {
                validandoCompra = false;

                if (!success) {
                    // Si falló, limpiar la selección
                    setTimeout(function() {
                        $('#cboProductosCompra').val(null).trigger('change');
                    }, 100);
                    $('#spanUnidadCantidad').text('');
                }
            });
        })
        // v1.24.19: cantidad o unitario → total; si se escribe el total (el de la factura) → unitario
        .off('click.compras', '#TotalBruto')
        .off('input.compras', '#CantidadComprada, #BrutoUnitario')
        .on('input.compras', '#CantidadComprada, #BrutoUnitario', function() {
            calcularValores();
        })
        .off('input.compras', '#TotalBruto')
        .on('input.compras', '#TotalBruto', function() {
            var cant = numCompra($('#CantidadComprada').val()), tot = numCompra($('#TotalBruto').val());
            if (cant > 0 && tot > 0) $('#BrutoUnitario').val(redondear2(tot / cant));
        })
        .off('click.compras', '#btnAgregarALista')
        .on('click.compras', '#btnAgregarALista', function() {
            agregarProductoALaGrilla();
        })
        .off('click.compras', '#GrabaIngresoDeCompra')
        .on('click.compras', '#GrabaIngresoDeCompra', function() {
            console.log("=== BOTÓN GRABAR COMPRA PRESIONADO ===");
            GrabarIngresoDeCompra();
        });
}

function cargarUnidadMedida(idInsumo) {
    $.post(base_url + "index.php/Insumos/ObtenerUnidadMedida", {
        id_insumo: idInsumo
    }, function(datos) {
        try {
            var obj = $.parseJSON(datos);
            if (obj.unidad_medida) {
                $('#spanUnidadCantidad').text(obj.unidad_medida);
                $('#CantidadComprada').attr('placeholder', '');
            } else {
                $('#spanUnidadCantidad').text(''); 
                $('#spanUnidadBruto').text('');
            }
        } catch (e) {
            console.log("Error al obtener unidad de medida");
        }
    });
}

function ValidarCompra(callback) {
    var idProveedor = $('#cboProveedorCompra').val();
    var idTdocumento = $('#cboDocumentoCompra').val();
    var NumeroDocumento = $('#FolioDocumento').val();

    var miData = {
        'id_proveedor': idProveedor,
        'id_tdocumento': idTdocumento,
        'numero_documento': NumeroDocumento
    };

    $.post(base_url + "index.php/Compras/verificarSiExisteLaCompra", {
            midata: miData
        }, function(datos) {
            var obj = jQuery.parseJSON(datos);
            var idCompra = 0;
            var fecha = "";
            
            $.each(obj, function(index, v) {
                idCompra = v.id_compra;
                fecha = v.fecha;
            });

            if (idCompra > 0) {
                showAppAlert('COMPRA DUPLICADA',"El folio/numero del documento indicado ya se encuentra registrado en otra compra del mismo proveedor. Esta fue ingresada el día: " + fecha, {
                    duration: 5000,
                    image: base_url+ 'assets/img/errorGif.gif'
                }); 
                
                $('#FolioDocumento').val('');
                compraValidada = false;
                
                if (callback) callback(false);
            } else {
                // Validación exitosa - bloquear cabecera
                compraValidada = true;
                bloquearCabecera();
                
                /*swal({
                    title: "Validación Exitosa",
                    text: "La compra puede ser registrada. Ahora puede agregar productos.",
                    type: "success",
                    timer: 1500,
                    showConfirmButton: false
                });
                */
                if (callback) callback(true);
            }
        })
        .fail(function() {
            showAppAlert('error',"- Se produjo un error al verificar la compra", {
                duration: 5000,
                image: base_url+ 'assets/img/errorGif.gif'
            });
            if (callback) callback(false);
        });
}

// v1.24.19: números de la compra. Los campos son type=number (punto decimal); en la grilla se muestran a la chilena
// (1.234,5) y los valores reales van en data-* de cada fila (antes se volvían a leer desde el texto).
function numCompra(v) { var n = parseFloat(String(v == null ? '' : v).replace(',', '.')); return isNaN(n) ? 0 : n; }
function redondear2(n) { return Math.round(n * 100) / 100; }
function fmtCompra(n, dec) {
    return restoCortar3(n || 0).toLocaleString('es-CL', { minimumFractionDigits: 0, maximumFractionDigits: dec == null ? 2 : Math.min(dec, 3) });   // v1.98.0: máximo 3
}

function calcularValores() {
    var cant = numCompra($('#CantidadComprada').val()), unit = numCompra($('#BrutoUnitario').val());
    $('#TotalBruto').val(cant > 0 && unit > 0 ? redondear2(cant * unit) : 0);
}

function agregarProductoALaGrilla() {
    var idProveedor = $('#cboProveedorCompra').val();
    if (!idProveedor || idProveedor == 0) {
        showAppAlert('error', "Debe seleccionar primero al proveedor!", {
            duration: 5000,
            image: base_url + 'assets/img/errorGif.gif'
        });
        return;
    }

    var idDocumento = $('#cboDocumentoCompra').val();
    if (!idDocumento || idDocumento == 0) {
        showAppAlert('error', "Debe seleccionar el documento de compra!", {
            duration: 5000,
            image: base_url + 'assets/img/errorGif.gif'
        });
        return;
    }

    var folio = $('#FolioDocumento').val();
    if (!folio || folio.length == 0 || folio == "0") {
        showAppAlert('error', "Debe ingresar el folio/numero del documento!", {
            duration: 5000,
            image: base_url + 'assets/img/errorGif.gif'
        });
        return;
    }

    var ProductoComprado = $("#cboProductosCompra").val();
    if (!ProductoComprado || ProductoComprado == 0) {
        showAppAlert('error', "Debe seleccionar el producto a ingresar!", {
            duration: 5000,
            image: base_url + 'assets/img/errorGif.gif'
        });
        return;
    }

    if (!compraValidada) {
        console.log("Compra no validada, validando ahora...");
        ValidarCompra(function(success) {
            if (success) {
                continuarAgregandoProducto();
            } else {
                // Si falla, el error ya se mostró en ValidarCompra
                $('#cboProductosCompra').val(null).trigger('change');
            }
        });
        return; // Salir y esperar el callback
    }

    // Si ya está validada, continuar normal
    continuarAgregandoProducto();
}

// Nueva función auxiliar que contiene la lógica de agregar
function continuarAgregandoProducto() {
    var CantidadCompra = parseFloat($('#CantidadComprada').val());
    var BrutoUn = parseFloat($('#BrutoUnitario').val());
    var BrutoTotal = parseFloat($('#TotalBruto').val());
    var ProductoComprado = $("#cboProductosCompra").val();

    if ((BrutoTotal == null || BrutoTotal <= 0 || isNaN(BrutoTotal)) &&
        CantidadCompra > 0 && BrutoUn > 0) {
        calcularValores();
        BrutoTotal = parseFloat($('#TotalBruto').val());
    }
    
    if (ProductoComprado == null || ProductoComprado == 0) {
        showAppAlert('error',"Debe seleccionar el producto a ingresar!", {
            duration: 5000,
            image: base_url+ 'assets/img/errorGif.gif'
        });
        return;
    }
    if (CantidadCompra == null || CantidadCompra <= 0 || isNaN(CantidadCompra)) {
        showAppAlert('error',"Debe indicar la cantidad del producto!", {
            duration: 5000,
            image: base_url+ 'assets/img/errorGif.gif'
        });
        return;
    }

    if (BrutoUn == null || BrutoUn <= 0 || isNaN(BrutoUn)) {
        showAppAlert('error',"Debe indicar el precio bruto del producto!", {
            duration: 5000,
            image: base_url+ 'assets/img/errorGif.gif'
        });
        return;
    }

    if (BrutoTotal == null || BrutoTotal <= 0 || isNaN(BrutoTotal)) {
        showAppAlert('error',"Debe indicar el precio total del producto!", {
            duration: 5000,
            image: base_url+ 'assets/img/errorGif.gif'
        });
        return;
    }
    
    $.post(base_url + "index.php/Insumos/ObtenerDatosInsumos", {
            id_insumo: ProductoComprado
        }, function(datos) {
            var obj = jQuery.parseJSON(datos);
            $.each(obj, function(index, v) {
                var rowId = 'detalleCompra_' + new Date().getTime() + '_' + index;
                var unidadMedida = v.unidad_medida ? v.unidad_medida : $('#spanUnidadCantidad').text();
                var esc = function (t) { return $('<div>').text(t == null ? '' : t).html(); };
                var cant = redondear2(CantidadCompra), unit = redondear2(BrutoUn), tot = redondear2(BrutoTotal);
                var $tr = $("<tr>").attr('id', rowId).attr({ 'data-id': v.id_insumo, 'data-cant': cant, 'data-unit': unit, 'data-total': tot });
                $tr.html("<td style='display:none;'>" + esc(v.id_insumo) + "</td>"
                    + "<td class='text-center'>" + esc(v.nombre_insumo) + "</td>"
                    + "<td class='text-center'>" + fmtCompra(cant) + " " + esc(unidadMedida) + "</td>"
                    + "<td class='text-center'>$" + fmtCompra(unit) + "</td>"
                    + "<td class='text-center TotalBRUTO'>$" + fmtCompra(tot) + "</td>"
                    + "<td class='text-center'><a onclick=\"removeRow('" + rowId + "')\" href='#' class='btn btn-danger btn-icon'><i class='fa fa-trash-o'></i></a></td>");
                $('#detalleCompra').append($tr);
                nuevoProducto();
            });
        }).done(function() {
            sumarTotalesTabla();
        })
        .fail(function() {
            showAppAlert('error',"Se produjo un error al obtener los datos del producto", {
                duration: 5000,
                image: base_url+ 'assets/img/errorGif.gif'
            });
        });
}

function bloquearCabecera() {
    $("#cboProveedorCompra").attr("disabled", true);
    $("#cboDocumentoCompra").attr("disabled", true);
    $("#FolioDocumento").attr("disabled", true);
    $("#FechaCompra").attr("disabled", true);
    $('#btnCambiarCabecera').show();   // v1.116.1
}

function desbloquearCabecera() {
    $("#cboProveedorCompra").attr("disabled", false);
    $("#cboDocumentoCompra").attr("disabled", false);
    $("#FolioDocumento").attr("disabled", false);
    $("#FechaCompra").attr("disabled", false);
    $('#btnCambiarCabecera').hide();
    compraValidada = false;
}

// v1.116.1: ¿están proveedor, documento, folio y fecha?
function cabeceraCompraCompleta() {
    var p = $('#cboProveedorCompra').val(), d = $('#cboDocumentoCompra').val(), f = $.trim($('#FolioDocumento').val() || ''), fe = $.trim($('#FechaCompra').val() || '');
    return !!p && p != 0 && !!d && d != 0 && f !== '' && f !== '0' && fe !== '';
}

// v1.116.1 (pedido del usuario: "qué pasa si me equivoqué de folio"): desbloquea la cabecera para corregirla. Los productos ya
// agregados se quedan; la compra se vuelve a validar (folio repetido del mismo proveedor) al agregar otro producto o al grabar.
function cambiarCabeceraCompra() {
    desbloquearCabecera();
    $('#FolioDocumento').focus().select();
    if (window.toastr) toastr.info('Corrige el proveedor, el documento, el folio o la fecha. Se vuelve a revisar al agregar o al grabar.');
}

function sumarTotalesTabla() {
    var totalCompra = 0;
    $('#detalleCompra tr[data-total]').each(function() {
        totalCompra += Number($(this).attr('data-total')) || 0;
    });
    totalCompra = Math.round(totalCompra);
    if (totalCompra > 0) {
        $('#GrabaIngresoDeCompra').attr("disabled", false);
    } else {
        $('#GrabaIngresoDeCompra').attr("disabled", true);
    }
    $('#txtTotalCompra').val(fmtCompra(totalCompra, 0));
}

function GrabarIngresoDeCompra() {
    console.log("=== FUNCIÓN GrabarIngresoDeCompra INICIADA ===");

    // v1.116.1: si se tocó Cambiar, se vuelve a validar la cabecera antes de grabar
    if (!compraValidada && $('#detalleCompra tr[data-total]').length > 0 && cabeceraCompraCompleta()) {
        ValidarCompra(function(success) { if (success) GrabarIngresoDeCompra(); });
        return;
    }
    
    if (!compraValidada) {
        console.log("ERROR: compraValidada =", compraValidada);
        showAppAlert('error',"Debe agregar al menos un producto antes de grabar una compra!", {
            duration: 5000,
            image: base_url+ 'assets/img/errorGif.gif'
        });
        return;
    }
    
    if ($('#cboProveedorCompra').val() == 0) {
        showAppAlert('error',"Debe seleccionar primero al proveedor!", {
            duration: 5000,
            image: base_url+ 'assets/img/errorGif.gif'
        });
        return;
    }
    if ($('#cboDocumentoCompra').val() == 0) {
        showAppAlert('error',"Debe seleccionar el documento de compra!", {
            duration: 5000,
            image: base_url+ 'assets/img/errorGif.gif'
        });
        return;
    }
    if ($('#FolioDocumento').val() == 0) {
        showAppAlert('error',"Debe ingresar el folio/numero del documento!", {
            duration: 5000,
            image: base_url+ 'assets/img/errorGif.gif'
        });
        return;
    }

    // v1.24.19: la compra completa en una sola petición (cabecera + líneas, todo o nada; el servidor calcula el total)
    var detalleCompra = $('#detalleCompra tr[data-id]').map(function () {
        return { id_insumo: $(this).attr('data-id'), cantidad: $(this).attr('data-cant'),
            bruto_unitario: $(this).attr('data-unit'), bruto_total: $(this).attr('data-total') };
    }).get();
    if (detalleCompra.length === 0) {
        showAppAlert('error', "Debe agregar al menos un producto a la compra!", { duration: 5000, image: base_url + 'assets/img/errorGif.gif' });
        return;
    }
    var $btn = $('#GrabaIngresoDeCompra').attr("disabled", true);
    $.ajax({ url: base_url + "index.php/Compras/grabarCompraCompleta", type: 'POST', dataType: 'json',
        data: { compra: { id_proveedor: $('#cboProveedorCompra').val(), id_tdocumento: $('#cboDocumentoCompra').val(),
            numero_documento: $('#FolioDocumento').val(), fecha: $('#FechaCompra').val(), id_bodega: $('#cboBodegaCompra').val() || 0 }, detalle: detalleCompra } })
        .done(function (r) {
            if (!r || !r.ok) {
                showAppAlert('error', (r && r.error) || 'No se pudo grabar la compra', { duration: 7000, image: base_url + 'assets/img/errorGif.gif' });
                $btn.attr("disabled", false);
                return;
            }
            nuevaCompra();
            showAppAlert('success', "Compra grabada: " + r.lineas + (r.lineas === 1 ? " producto" : " productos") + " por $" + fmtCompra(r.total, 0) + ". El stock ya está sumado.", {
                duration: 5000, image: base_url + 'assets/img/success.gif' });
        })
        .fail(function (x) {
            var m = (x.responseJSON && x.responseJSON.error) || "No se pudo grabar la compra. No se grabó nada: revisa la conexión y vuelve a intentarlo.";
            showAppAlert(x.status === 409 && x.responseJSON && x.responseJSON.code === 'DUPLICATE' ? 'COMPRA DUPLICADA' : 'error', m, {
                duration: 7000, image: base_url + 'assets/img/errorGif.gif' });
            $btn.attr("disabled", false);
        });
}

function nuevaCompra() {
    ListarProveedores("");
    ListadoTipoDeDocumento("<?php echo !empty($idDocCompra) ? (int)$idDocCompra : ''; ?>");
    $('#FolioDocumento').val("0");
    
    // Obtener fecha actual en formato DD-MM-YYYY
    var hoy = new Date();
    var dia = ("0" + hoy.getDate()).slice(-2);
    var mes = ("0" + (hoy.getMonth() + 1)).slice(-2);
    var anio = hoy.getFullYear();
    var fechaFormateada = dia + '-' + mes + '-' + anio;
    
    $('#FechaCompra').val(fechaFormateada);

    ListadoInsumos("");
    $('#spanUnidadCantidad').text('');
    $('#CantidadComprada').val("0");
    $('#BrutoUnitario').val("0");
    $('#TotalBruto').val("");
    $('#detalleCompra').html("");
    $('#txtTotalCompra').val("0");
    
    // Desbloquear cabecera
    desbloquearCabecera();
    $('#GrabaIngresoDeCompra').attr("disabled", true);
}

function nuevoProducto() {
    ListadoInsumos("");
    $('#spanUnidadCantidad').text('');   // v1.116.1: sin producto elegido, la unidad vuelve a "Elige un producto"
    $('#CantidadComprada').val("1");
    $('#BrutoUnitario').val("0");
    $('#TotalBruto').val("");
}

function removeRow(rnd) {
    swal({
            title: "¿Está seguro?",
            text: "¿Confirma que desea quitar el producto de la lista?",
            type: "warning",
            showCancelButton: true,
            confirmButtonColor: "#C9372C",
            cancelButtonText: "Cancelar",
            confirmButtonText: "Eliminar",
            closeOnConfirm: true
        },
        function() {
            $('#' + rnd).remove();
            sumarTotalesTabla();
            
            // Si se eliminan todos los productos, desbloquear cabecera
            if ($('#detalleCompra tr').length === 0) {
                desbloquearCabecera();
            }
        });
}
</script>
