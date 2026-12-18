<script>
    var base_url = "<?php echo base_url(); ?>";
    tableInventarioPorBodega = $('#tableInventarioPorBodega').DataTable();

    $(document).ready(function () {
        var fecha = $('#fechaCaja').val();
        // llenarCboBodegas();
        //inventarioPorBodega();
        ListadoDeBodega("");
        ListarFamiliasInsumo("");
        $('#ckTodasLasBodegas').prop('checked', 'true');
        $("#cboBodegas").attr("disabled", true);
        $('#ckTodasLasFamilias').prop('checked', 'true');
        $("#cboFamiliasInsumos").attr("disabled", true);
    });

    $('#ckTodasLasBodegas').click(function () {
        if ($('#ckTodasLasBodegas').prop('checked') == false) {
            $("#cboBodegas").attr("disabled", false);
            ListadoDeBodega();

        } else {
            $("#cboBodegas").attr("disabled", true);
        }
    });

    $('#ckTodasLasFamilias').click(function () {
        if ($('#ckTodasLasFamilias').prop('checked') == false) {
            $("#cboFamiliasInsumos").attr("disabled", false);
            ListarFamiliasInsumo();
        } else {
            $("#cboFamiliasInsumos").attr("disabled", true);
        }
    });

    $('#btnFiltrar').on('click', function () {
        var id_bodega = $("#cboBodegas").val();
        console.log(id_bodega);
        if ($('#ckTodasLasBodegas').prop('checked') == false) {
            if (id_bodega == null || id_bodega == 0) {
                swal("error", "Debe seleccionar la bodega", "error");
                return;
            }
        } else {
            id_bodega = 0;
        }
        var id_grupo_insumo = $("#cboFamiliasInsumos").val();
        console.log(id_grupo_insumo);
        if ($('#ckTodasLasFamilias').prop('checked') == false) {
            if (id_grupo_insumo == null || id_grupo_insumo == 0) {
                swal("error", "Debe seleccionar la familia", "error");
                return;
            }
        } else {
            id_grupo_insumo = 0;
        }
        inventarioPorBodega(id_bodega, id_grupo_insumo, $('#cboFiltroStock').val() || '');

    });

    // Bodega elegida en la última consulta (0 = todas): con una bodega no hace falta el detalle por bodega
    var bodegaConsultada = 0;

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
    
    var $wrapper = $('#tableInventarioPorBodega').closest('.dataTables_wrapper');
    if ($wrapper.length === 0) {
        $wrapper = $('#tableInventarioPorBodega').parent();
    }
    
    $wrapper.css('position', 'relative');
    $wrapper.append(loaderHtml);
    }

    function hideTableLoader() {
        $('#dynamic-table-loader').fadeOut(500, function() {
            $(this).remove();
        });
    }

    // v1.120.0: filtro Stock ('' = todos, 'con' = mayor a 0, 'negativo' = menor a 0)
    var NOMBRE_FILTRO_STOCK = { con: 'Solo con stock', negativo: 'Solo negativos' };
    function inventarioPorBodega(id_bodega, id_grupo_insumo, filtroStock) {
        bodegaConsultada = Number(id_bodega) || 0;
        let tituloExport = "Stock Por Bodega" + (NOMBRE_FILTRO_STOCK[filtroStock] ? ' - ' + NOMBRE_FILTRO_STOCK[filtroStock] : '');
        if ($.fn.dataTable.isDataTable('#tableInventarioPorBodega')) {
            tableInventarioPorBodega = $('#tableInventarioPorBodega').DataTable();
            tableInventarioPorBodega.destroy();
        }
        tableInventarioPorBodega = $("#tableInventarioPorBodega").DataTable({
            "ajax": {
                "url": base_url + "index.php/InsumosPorBodega/inventarioPorBodega",
                "type": "POST",
                "data": {
                    'id_bodega': id_bodega,
                    'id_grupo_insumo': id_grupo_insumo,
                    'filtro_stock': filtroStock || '',
                },
                beforeSend: function () {
                    showTableLoader("Cargando Stocks por Bodega...");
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
            "footer": false,
            "responsive": true,
            "columns": [{
                mData: "id_insumo",
                className: "text-center",
                "visible": false
            },
            {
                mData: "nombre_insumo",
                responsivePriority: 1,
                className: "text-center"
            },
            {
                mData: "nombre_grupo_insumo",
                className: "text-center",
            },
            {
                mData: "saldo",
                responsivePriority: 2,
                className: "text-center",
                // v1.98.0: hasta 3 decimales, sin redondear y con coma ("12,345"; antes "12.346" o "0.000"). Ordena por el número
                render: function (d, type) { return type === 'display' || type === 'filter' ? restoNumero3(d) : d; }
            },
            {
                mData: "nombre_umedida",
                className: "text-center"
            },
            { mData: "costo_unitario", className: "text-center" },   // v1.92.0
            { mData: "valor", className: "text-center", render: function (d, type, row) { return type === 'sort' || type === 'type' ? row.valor_num : d; } },
            {
                mData: "nombre_bodega",
                className: "text-center"
            },
            ],
            "drawCallback": function () {
                stockGeneral = this.api();
                $(stockGeneral.column(3).footer()).html(
                    'Stock Total: ' + restoNumero3(stockGeneral.column(3, {
                        page: 'current'
                    }).data().sum())
                );
                // v1.92.0: valor de todo lo filtrado (no solo la página que se ve)
                var valorTotal = 0;
                stockGeneral.rows({ search: 'applied' }).data().each(function (r) { valorTotal += Number(r.valor_num) || 0; });
                $(stockGeneral.column(6).footer()).html('<strong>Valor total: ' + stockPesos(valorTotal) + '</strong>');
            },
            'language': {
                // v1.120.0: que una lista vacía diga por qué
                emptyTable: filtroStock === 'negativo' ? 'Ningún insumo tiene stock negativo con estos filtros.'
                    : filtroStock === 'con' ? 'Ningún insumo tiene stock con estos filtros.' : 'No hay stock con estos filtros.',
                // traduce la linea de abajo que quedaba en ingles
                select: {
                    rows: {
                        _: " (Seleccionadas %d filas)",
                        0: " (Presione una linea a seleccionar)",
                        1: " (1 Fila seleccionada)"
                    }
                }
            },
            "buttons": [{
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
                    columns: [1, 2, 3, 4, 5, 6, 7]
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
                    columns: [1, 2, 3, 4, 5, 6, 7]
                }
            }]
        });
        // Detalle por bodega solo con "Todas" y si el insumo está en más de una bodega
        tableInventarioPorBodega
            .on('select', function (e, dt, type, indexes) {
                var fila = tableInventarioPorBodega.rows(indexes).data().toArray()[0];
                tableInventarioPorBodega.rows(indexes).deselect();
                if (!fila || bodegaConsultada > 0 || Number(fila.bodegas) < 2) return;
                stockInsumos(fila.id_insumo);
                $("#modalDetalleInsumos").modal({
                    backdrop: 'static',
                    keyboard: false,
                });
            });
    }

    // v1.92.0: $12.345,67
    function stockPesos(n) {
        return '$' + (Number(n) || 0).toLocaleString('es-CL', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function stockInsumos(id_insumo) {
        $.post(base_url + "index.php/InsumosPorBodega/detalleStockInsumos", {
            'id_insumo': id_insumo
        }, function (data) {
            var obj = jQuery.parseJSON(data);
            var tbl = "", total = 0, valor = 0;
            $.each(obj, function (index, v) {
                total += Number(v.saldo) || 0;
                valor += Number(v.valor) || 0;
                tbl += "<tr>";
                tbl += "<td class='text-center' style= 'height:10px'>" + escHtml(v.nombre_insumo) + "</td>";
                tbl += "<td class='text-center' style= 'height:10px'>" + escHtml(restoNumero3(v.saldo)) + "</td>";   // v1.98.0
                tbl += "<td class='text-center' style= 'height:10px'>" + stockPesos(v.costo_unitario) + "</td>";
                tbl += "<td class='text-center' style= 'height:10px'>" + stockPesos(v.valor) + "</td>";
                tbl += "<td class='text-center' style= 'height:10px'>" + escHtml(v.nombre_bodega) + "</td>";
                tbl += "</tr>";
            });
            tbl += "<tr><th class='text-center'>TOTAL</th><th class='text-center'>" + restoNumero3(total) + "</th><th></th><th class='text-center'>" + stockPesos(valor) + "</th><th></th></tr>";
            $('#tableDetalleInsumos').html(tbl);
        })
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

    function ListarFamiliasInsumo(objSelected) {
        $.post(base_url + "index.php/FamiliasInsumos/ListarFamiliasInsumo", {
            id: ""
        }, function (datos) {
            var obj = jQuery.parseJSON(datos); // lo convierto a un objeto a json
            tbl = '<option selected disabled value="0">Seleccione La Familia</option>';
            $.each(obj, function (index, v) { // recorro el array
                if (v.nombre_bodega == objSelected) {
                    tbl = tbl + '<option selected value="' + v.id_grupo_insumo + '">' + v.nombre_grupo_insumo +
                        '</option>';
                } else {
                    tbl = tbl + '<option value="' + v.id_grupo_insumo + '">' + v.nombre_grupo_insumo + '</option>';
                }
            }); //fin each
            $("#cboFamiliasInsumos").html(tbl);
            $("#cboFamiliasInsumos").select2();
        });
    }
</script>