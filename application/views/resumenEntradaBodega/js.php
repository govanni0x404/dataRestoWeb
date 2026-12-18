<script>
    var base_url = "<?php echo base_url(); ?>";
    tablaDetalleEntradasBodega = $('#tableResumenEntradasBodega').DataTable();
    tableModalVerDetalleEntradaBodega = $('#tablaModalVerDetalleEntradaBodega').DataTable();
    $(document).ready(function () {
        $('#ckTodosLosUsuarios').prop('checked', 'true');
        $('#ckTodasLasBodegas').prop('checked', 'true');
        llenarCboUsuarios("");
        ListadoDeBodega("");
        $("#cboUsuarios").attr("disabled", true);
        $("#cboBodegas").attr("disabled", true);


        
    });

    /*
    $('#date-range-picker').daterangepicker({
        singleDatePicker: false,
        format: 'DD/MM/YYYY',
        "locale": {
            "format": "DD/MM/YYYY",
            "separator": " - ",
            "applyLabel": "Elegir",
            "cancelLabel": "Cancelar",
            "fromLabel": "Desde",
            "toLabel": "Hasta",
            "customRangeLabel": "Custom",
            "daysOfWeek": [
                "Dom",
                "Lun",
                "Mar",
                "Mie",
                "Jue",
                "Vie",
                "Sab"
            ],
            "monthNames": [
                "Enero",
                "Febrero",
                "Marzo",
                "Abril",
                "Mayo",
                "Junio",
                "Julio",
                "Agosto",
                "Septiembre",
                "Octubre",
                "Noviembre",
                "Diciembre"
            ],
            "firstDay": 1
        }
    });
    */

    $('#date-range-picker').daterangepicker({
        ranges: dateRange,
        format: 'DD-MM-YYYY',
        locale: {
            format: 'DD-MM-YYYY', // Formato de fecha
            separator: ' - ',
            applyLabel: 'Aplicar',
            cancelLabel: 'Cancelar',
            fromLabel: 'Desde',
            toLabel: 'Hasta',
            customRangeLabel: 'Rango personalizado',
            weekLabel: 'S',
            daysOfWeek: ['Do', 'Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'Sá'],
            monthNames: [
                'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
               'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'
            ],
            firstDay: 1 // Comienza el lunes
        }
    });

    function updateInput(start, end) {
        $('#date-range-picker').val(start.format('DD/MM/YYYY') + ' - ' + end.format('DD/MM/YYYY'));
    }

    $('#date-range-picker').on('apply.daterangepicker', function (ev, picker) {
        updateInput(picker.startDate, picker.endDate);
    });

    $(document).on('click', function (event) {
        if (!$(event.target).closest('.daterangepicker').length && !$(event.target).is('#date-range-picker')) {
            var picker = $('#date-range-picker').data('daterangepicker');
            if (picker) {
                updateInput(picker.startDate, picker.endDate);
            }
        }
    });



    $('#btnFiltrar').on('click', function () {
        var de = $('#date-range-picker').data('daterangepicker').startDate.format('YYYY-MM-DD');
        var a = $('#date-range-picker').data('daterangepicker').endDate.format('YYYY-MM-DD');
        var id_usuario = $("#cboUsuarios").val();
        console.log(id_usuario);
        if ($('#ckTodosLosUsuarios').prop('checked') == false) {
            if (id_usuario == null || id_usuario == 0) {
                swal("Debe seleccionar el usuario");
                return;
            }
        } else {
            id_usuario = 0;
        }
        var id_bodega = $("#cboBodegas").val();
        console.log(id_bodega);
        if ($('#ckTodasLasBodegas').prop('checked') == false) {
            if (id_bodega == null || id_bodega == 0) {
                swal("Debe seleccionar la Bodega");
                return;
            }
        } else {
            id_bodega = 0;
        }
        resumenEntradaBodega(de, a, id_usuario, id_bodega);

    });

    function procesarRespuesta(ajaxResponse) {
        // observa que aquí asumimos que el resultado es un objeto
        // serializado en JSON, razón por la cual tomamos este dato
        // y lo procesamos para recuperar un objeto que podamos
        // manejar fácilmente
        if (typeof ajaxResponse == "string")
            ajaxResponse = $.parseJSON(ajaxResponse);
        return ajaxResponse;
    }

    $('#ckTodosLosUsuarios').click(function () {
        if ($('#ckTodosLosUsuarios').prop('checked') == false) {
            $("#cboUsuarios").attr("disabled", false);
            llenarCboUsuarios();

        } else {
            $("#cboUsuarios").attr("disabled", true);
        }
    });

    $('#ckTodasLasBodegas').click(function () {
        if ($('#ckTodasLasBodegas').prop('checked') == false) {
            $("#cboBodegas").attr("disabled", false);
            ListadoDeBodega(""); // antes llamaba a llenarCboBodega(), que no existe (ReferenceError)

        } else {
            $("#cboBodegas").attr("disabled", true);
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
        'background: rgba(255, 255, 255, 0.95); ' +
        'display: flex; flex-direction: column; align-items: center; justify-content: center; ' +
        'z-index: 100; gap: 12px;">' +
        '<div style="width: 40px; height: 40px; border: 4px solid rgba(180, 67, 46,0.18); ' +
        'border-top-color: #B4432E; border-radius: 50%; animation: spin 0.8s linear infinite;"></div>' +
        '<div style="color: #3A2A22; font-size: 14px;">' + (message || 'Cargando...') + '</div>' +
        '</div>';
    
    var $wrapper = $('#tableResumenEntradasBodega').closest('.dataTables_wrapper');
    if ($wrapper.length === 0) {
        $wrapper = $('#tableResumenEntradasBodega').parent();
    }
    
    $wrapper.css('position', 'relative');
    $wrapper.append(loaderHtml);
    }

    function hideTableLoader() {
        $('#dynamic-table-loader').fadeOut(500, function() {
            $(this).remove();
        });
    }

    function resumenEntradaBodega(desde, hasta, id_usuario, id_bodega) {
        // v1.126.0: el título del PDF/Excel dice el tipo elegido
        let tituloExport = "Movimientos de bodega - " + $('#cboTipoMovimiento option:selected').text();
        if ($.fn.dataTable.isDataTable('#tableResumenEntradasBodega')) {
            tablaDetalleEntradasBodega = $('#tableResumenEntradasBodega').DataTable();
            tablaDetalleEntradasBodega.destroy();
        }

        console.log({
            'desde': desde,
            'hasta': hasta,
            'id_usuario': id_usuario
        });
        tablaDetalleEntradasBodega = $("#tableResumenEntradasBodega").DataTable({
            "ajax": {
                "url": base_url + "index.php/ResumenEntradaBodega/resumenEntradaBodega",
                "type": "POST",
                "data": {
                    'desde': desde,
                    'hasta': hasta,
                    'id_usuario': id_usuario,
                    'id_bodega': id_bodega,
                    'tipo': $('#cboTipoMovimiento').val() || ''   // v1.126.0: entrada, salida o todos
                },
                beforeSend: function () {
                    showTableLoader("Cargando movimientos de bodega...");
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
            "pageLength": 15,
            "select": true,
            "dom": "Bfrtip",
            "ordering": true,
            "filter": true,
            "info": false,
            "footer": false,
            "responsive": {
                details: {
                    type: 'column',
                    target: -1
                }
            },
            "columns": [{
                mData: "id_esbodega",
                "width": "1%",
                className: "text-center"
            },
            {
                // v1.126.0: Entrada o Salida
                mData: "tipo",
                "width": "1%",
                className: "text-center",
                render: function (d, type) { return type === 'display' ? '<span class="label ' + (d === 'Entrada' ? 'label-success' : 'label-warning') + '">' + d + '</span>' : d; }
            },
            {
                mData: "nombre_bodega",
                "width": "1%",
                className: "text-center"
            },
            {
                mData: "fecha",
                "width": "1%",
                className: "text-center"
            },
            {
                mData: "nombre_usuario",
                "width": "1%",
                className: "text-center"
            },
            {
                mData: "observaciones",
                "width": "1%",
                className: "text-center"
            },
            {
                // v1.91.0: valor del movimiento ("Sin valor" si es anterior a la valorización)
                mData: "valor_total",
                className: "text-center",
                render: function (d, type, row) { return type === 'sort' || type === 'type' ? row.valor_total_num : d; }
            },
            {
                mData: "btn_ver_detalle",
                "width": "1%",
                className: "text-center"
            },
            ],
            // v1.91.0: suma de lo que se ve (según el filtro)
            "footerCallback": function () {
                // v1.126.0: entradas y salidas por separado (sumarlas juntas daría una cifra sin sentido)
                var api = this.api(), t = { Entrada: 0, Salida: 0 }, hay = { Entrada: false, Salida: false };
                api.rows({ search: 'applied' }).data().each(function (r) { var n = parseFloat(r.valor_total_num); hay[r.tipo] = true; if (n > 0) t[r.tipo] += n; });
                var f = function (n) { return '$' + n.toLocaleString('es-CL', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
                var partes = [];
                if (hay.Entrada || !hay.Salida) partes.push('Entradas: ' + f(t.Entrada));
                if (hay.Salida) partes.push('Salidas: ' + f(t.Salida));
                $(api.column(6).footer()).html('<strong>' + partes.join(' · ') + '</strong>');
            },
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
            'buttons': [{
                text: "PDF",
                extend: 'pdfHtml5',
                orientation: 'landscape',
                pageSize: 'LEGAL',
                title: tituloExport,
                className: "btn btn-danger",
                exportOptions: {
                    modifier: {
                        selected: null
                    },
                    columns: [0, 1, 2, 3, 4, 5]
                }
            }, {
                text: "Excel",
                extend: 'excelHtml5',
                title: tituloExport,
                className: "btn btn-success",
                exportOptions: {
                    modifier: {
                        selected: null
                    },
                    columns: [0, 1, 2, 3, 4, 5]
                }
            }]
        });
    }

    function resumenVerDetalleEntradaBodega(id_esbodega) {
        let tituloExport = "Detalle del movimiento N° " + id_esbodega;
        if ($.fn.dataTable.isDataTable('#tablaModalVerDetalleEntradaBodega')) {
            tableModalVerDetalleEntradaBodega = $('#tablaModalVerDetalleEntradaBodega').DataTable();
            tableModalVerDetalleEntradaBodega.destroy();
        }
        tableModalVerDetalleEntradaBodega = $("#tablaModalVerDetalleEntradaBodega").DataTable({
            "ajax": {
                "url": base_url + "index.php/ResumenEntradaBodega/detalleResumenEntradaBodega",
                "type": "POST",
                "data": {
                    'id_esbodega': id_esbodega,
                }
            },
            "bPaginate": true,
            "bProcessing": true,
            "pageLength": 20,
            "select": true,
            "dom": "Bfrtip",
            "ordering": true,
            "filter": true,
            "info": false,
            "footer": false,
            "responsive": {
                details: {
                    type: 'column',
                    target: -1
                }
            },
            "columns": [{
                mData: "nombre_insumo",
                className: "text-center"
            },
            {
                mData: "nombre_umedida",
                className: "text-center"
            },
            {
                mData: "cantidad",
                className: "text-center"
            },
            {
                mData: "stock_anterior",
                className: "text-center",
            },
            {
                mData: "nuevo_stock",
                className: "text-center",
            },
            { mData: "costo_unitario", className: "text-center" },   // v1.91.0
            { mData: "valor", className: "text-center", render: function (d, type, row) { return type === 'sort' || type === 'type' ? row.valor_num : d; } }
            ],
            // v1.91.0: suma de lo que se ve (según el filtro)
            "footerCallback": function () {
                var api = this.api(), total = 0;
                api.rows({ search: 'applied' }).data().each(function (r) { var n = parseFloat(r.valor_num); if (n > 0) total += n; });
                $(api.column(6).footer()).html('<strong>' + '$' + total.toLocaleString('es-CL', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '</strong>');
            },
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
            'buttons': [{
                text: "PDF",
                extend: 'pdfHtml5',
                orientation: 'landscape',
                pageSize: 'LEGAL',
                title: tituloExport,
                className: "btn btn-danger",
                exportOptions: {
                    modifier: {
                        selected: null
                    },
                    columns: [0, 1, 2, 3, 4, 5, 6]
                }
            }, {
                text: "Excel",
                extend: 'excelHtml5',
                title: tituloExport,
                className: "btn btn-success",
                exportOptions: {
                    modifier: {
                        selected: null
                    },
                    columns: [0, 1, 2, 3, 4, 5, 6]
                }
            }]
        });
    }

    function VerModalDetalleEntradaBodega(id_esbodega) {
        resumenVerDetalleEntradaBodega(id_esbodega);
        $('#modalVerDetalle').modal({
            backdrop: 'static',
            keyboard: false
        });
    }

    function llenarCboUsuarios() {
        $.post(base_url + "index.php/DetalleOperaciones/ListarUsuarios", {
            id: ""
        }, function (datos) {
            var obj = jQuery.parseJSON(datos); // lo convierto a un objeto a json
            tbl = "<option value='0' disabled>Seleccione El Usuario</option>";
            $.each(obj, function (index, v) { // recorro el array
                tbl += '<option selected value="' + v.id_usuario + '">' + v.nombre_usuario + '</option>';
            }); //fin each
            $("#cboUsuarios").html(tbl);
            $("#cboUsuarios").select2();
        });
    }

    function ListadoDeBodega(objSelected) {
        $.post(base_url + "index.php/Productos/ListadoDeBodega", { sucursal: 1,   // 05-12-2026: solo las bodegas de la sucursal de trabajo y las centrales

            id: ""
        }, function (datos) {
            var obj = jQuery.parseJSON(datos); // lo convierto a un objeto a json
            tbl = '<option selected disabled value="0">Seleccione La Bodega</option>';
            $.each(obj, function (index, v) { // recorro el array
                if (v.nombre_bodega == objSelected) {
                    tbl = tbl + '<option selected value="' + v.id_bodega + '">' + v.nombre_bodega +
                        '</option>';
                } else {
                    tbl = tbl + '<option value="' + v.id_bodega + '">' + v.nombre_bodega + '</option>';
                }
            }); //fin each
            $("#cboBodegas").html(tbl);
            $("#cboBodegas").select2();
        });
    }
</script>