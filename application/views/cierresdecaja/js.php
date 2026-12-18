<script>
    var base_url = "<?php echo base_url(); ?>";
    tableCierresDeCaja = $('#tableCierresDeCaja').DataTable();
    $(document).ready(function () {
        var desde = $('#fechaCaja').data('daterangepicker').startDate.format('DD-MM-YYYY');
        var hasta = $('#fechaCaja').data('daterangepicker').endDate.format('DD-MM-YYYY');
        cierresDeCaja(desde, hasta);
    });
    /*
    $('#fechaCaja').daterangepicker({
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

    function updateInput(start, end) {
        $('#fechaCaja').val(start.format('DD/MM/YYYY') + ' - ' + end.format('DD/MM/YYYY'));
    }

    $('#fechaCaja').on('apply.daterangepicker', function (ev, picker) {
        updateInput(picker.startDate, picker.endDate);
    });
    */


      $('#fechaCaja').daterangepicker({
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


    $(document).on('click', function (event) {
        if (!$(event.target).closest('.daterangepicker').length && !$(event.target).is('#fechaCaja')) {
            var picker = $('#fechaCaja').data('daterangepicker');
            if (picker) {
                updateInput(picker.startDate, picker.endDate);
            }
        }
    });


    $("#btnTest").on("click", function () {
        var id_caja = $('#cboCajas').find('option:selected').attr('value');
        var desde = $('#fechaCaja').data('daterangepicker').startDate.format('DD-MM-YYYY');
        var hasta = $('#fechaCaja').data('daterangepicker').endDate.format('DD-MM-YYYY');
        cierresDeCaja(desde, hasta);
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
    
    var $wrapper = $('#tableCierresDeCaja').closest('.dataTables_wrapper');
    if ($wrapper.length === 0) {
        $wrapper = $('#tableCierresDeCaja').parent();
    }
    
    $wrapper.css('position', 'relative');
    $wrapper.append(loaderHtml);
    }

    function hideTableLoader() {
        $('#dynamic-table-loader').fadeOut(500, function() {
            $(this).remove();
        });
    }

    function cierresDeCaja(desde, hasta) {
        let tituloExport = "Ventas Por Producto";
        if ($.fn.dataTable.isDataTable('#tableCierresDeCaja')) {
            tableCierresDeCaja = $('#tableCierresDeCaja').DataTable();
            tableCierresDeCaja.destroy();
        }
        tableCierresDeCaja = $("#tableCierresDeCaja").DataTable({
            "ajax": {
                "url": base_url + "index.php/CierresDeCaja/tableCierresDeCaja",
                "type": "POST",
                "data": {
                    'desde': desde,
                    'hasta': hasta
                },
                beforeSend: function () {
                    showTableLoader("Cargando Cierres de Caja...");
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
            "lengthChange":false,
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
            "columns": [
            {
                mData: "id_caja",
                "width": "1%",
                className: "text-center",
                responsivePriority: 1
            },
            {
                mData: "fecha_apertura",
                "width": "1%",
                className: "text-center"
            },
            {
                mData: "fecha_rendicion",
                "width": "1%",
                className: "text-center"
            },
            {
                mData: "ventas_local",
                "width": "1%",
                className: "text-center",
                render: $.fn.dataTable.render.number(',', '.', 0, '$')
            },
            {
                mData: "fondo_fijo",
                "width": "1%",
                className: "text-center",
                render: $.fn.dataTable.render.number(',', '.', 0, '$')
            },
            {
                mData: "total_sistema",
                "width": "1%",
                className: "text-center",
                render: $.fn.dataTable.render.number(',', '.', 0, '$')
            },
            {
                mData: "descuento",
                "width": "1%",
                className: "text-center",
                render: $.fn.dataTable.render.number(',', '.', 0, '$')
            },
            {
                mData: "ventas",
                "width": "1%",
                className: "text-center",
                render: $.fn.dataTable.render.number(',', '.', 0, '$')
            },
            {
                mData: "cortesia",
                "width": "1%",
                className: "text-center",
                render: $.fn.dataTable.render.number(',', '.', 0, '$')
            },
            {
                mData: "ingresos",
                "width": "1%",
                className: "text-center",
                render: $.fn.dataTable.render.number(',', '.', 0, '$')
            },
            {
                mData: "egresos",
                "width": "1%",
                className: "text-center",
                render: $.fn.dataTable.render.number(',', '.', 0, '$')
            },
            {
                mData: "subtotal",
                "width": "1%",
                className: "text-center",
                render: $.fn.dataTable.render.number(',', '.', 0, '$')
            },
            {
                mData: "efectivo",
                "width": "1%",
                className: "text-center",
                render: $.fn.dataTable.render.number(',', '.', 0, '$')
            },
            {
                mData: "efectivo_entregado",
                "width": "1%",
                className: "text-center",
                render: $.fn.dataTable.render.number(',', '.', 0, '$')
            },
            {
                mData: "diferencia",
                "width": "1%",
                className: "text-center",
                render: $.fn.dataTable.render.number(',', '.', 0, '$')
            },
            {
                mData: "propina",
                "width": "1%",
                className: "text-center",
                render: $.fn.dataTable.render.number(',', '.', 0, '$')
            },
            {
                mData: "estado_caja",
                "width": "1%",
                className: "text-center"
            },
            {
                mData: "cajero",
                "width": "1%",
                className: "text-center"
            },
            {
                mData: "btn_cierre",
                "width": "1%",
                className: "text-center",
                orderable: false,
                // v1.121.0: siempre a la vista (antes, en pantallas angostas, quedaba escondida en el "+" de la fila)
                responsivePriority: 1
            },
            {
                mData: "test",
                "width": "1%",
                className: 'dtr-control',
                orderable: false,
                targets: -1
            }
            ],
            "drawCallback": function () {
                /*
                totalVentasEnLocal = this.api();
                $(totalVentasEnLocal.column(3).footer()).html(
                    ' $' + totalVentasEnLocal.column(3, {
                        page: 'current'
                    }).data().sum()
                )
                */
                // Total de la columna 3 (Ventas Local): faltaba, los bloques de abajo suman de la 4 a la 10
                var colVentasLocal = this.api().column(3);
                $(colVentasLocal.footer()).html('$' + this.api().column(3, { page: 'current' }).data().sum().toFixed(0).replace(/\B(?=(\d{3})+(?!\d))/g, ","));

                var totalVentasEnLocal = this.api();
                var TventasLocal = totalVentasEnLocal.column(4, { page: 'current' }).data().sum();

                // Función personalizada para formatear el número con separadores de miles
                function formatNumber(num) {
                    return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ",");
                }

                var totalFormatted = formatNumber(TventasLocal.toFixed(0));

                $(totalVentasEnLocal.column(4).footer()).html(
                    '$' + totalFormatted
                );
                /*
                totalFondoFijo = this.api();
                $(totalFondoFijo.column(5).footer()).html(
                    ' $' + totalFondoFijo.column(5, {
                        page: 'current'
                    }).data().sum()
                )*/
                var totalFondoFijo = this.api();
                var TfondoFijo = totalFondoFijo.column(5, { page: 'current' }).data().sum();

                // Función personalizada para formatear el número con separadores de miles
                function formatNumber(num) {
                    return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ",");
                }

                var totalFormatted = formatNumber(TfondoFijo.toFixed(0));

                $(totalFondoFijo.column(5).footer()).html(
                    '$' + totalFormatted
                );
                /*
                totalSistema = this.api();
                $(totalSistema.column(6).footer()).html(
                    ' $' + totalSistema.column(6, {
                        page: 'current'
                    }).data().sum()
                )*/
                var totalSistema = this.api();
                var Tsistema = totalSistema.column(6, { page: 'current' }).data().sum();

                // Función personalizada para formatear el número con separadores de miles
                function formatNumber(num) {
                    return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ",");
                }

                var totalFormatted = formatNumber(Tsistema.toFixed(0));

                $(totalSistema.column(6).footer()).html(
                    '$' + totalFormatted
                );
                /*
                totalDescuentos = this.api();
                $(totalDescuentos.column(7).footer()).html(
                    ' $' + totalDescuentos.column(7, {
                        page: 'current'
                    }).data().sum()
                )*/
                var totalDescuentos = this.api();
                var Tdescuentos = totalDescuentos.column(7, { page: 'current' }).data().sum();

                // Función personalizada para formatear el número con separadores de miles
                function formatNumber(num) {
                    return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ",");
                }

                var totalFormatted = formatNumber(Tdescuentos.toFixed(0));

                $(totalDescuentos.column(7).footer()).html(
                    '$' + totalFormatted
                );
                /*
                totalVentas = this.api();
                $(totalVentas.column(8).footer()).html(
                    ' $' + totalVentas.column(8, {
                        page: 'current'
                    }).data().sum()
                )*/
                var totalVentas = this.api();
                var Tventas = totalVentas.column(8, { page: 'current' }).data().sum();

                // Función personalizada para formatear el número con separadores de miles
                function formatNumber(num) {
                    return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ",");
                }

                var totalFormatted = formatNumber(Tventas.toFixed(0));

                $(totalVentas.column(8).footer()).html(
                    '$' + totalFormatted
                );
                /*
                totalCortesias = this.api();
                $(totalCortesias.column(9).footer()).html(
                    ' $' + totalCortesias.column(9, {
                        page: 'current'
                    }).data().sum()
                )*/
                var totalCortesias = this.api();
                var Tcortesias = totalCortesias.column(9, { page: 'current' }).data().sum();

                // Función personalizada para formatear el número con separadores de miles
                function formatNumber(num) {
                    return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ",");
                }

                var totalFormatted = formatNumber(Tcortesias.toFixed(0));

                $(totalCortesias.column(9).footer()).html(
                    '$' + totalFormatted
                );

                /*
                totalIngresos = this.api();
                $(totalIngresos.column(10).footer()).html(
                    ' $' + totalIngresos.column(10, {
                        page: 'current'
                    }).data().sum()
                )
                    */

                var totalIngresos = this.api();
                var Tingresos = totalIngresos.column(10, { page: 'current' }).data().sum();

                // Función personalizada para formatear el número con separadores de miles
                function formatNumber(num) {
                    return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ",");
                }

                var totalFormatted = formatNumber(Tingresos.toFixed(0));

                $(totalIngresos.column(10).footer()).html(
                    '$' + totalFormatted
                );

                msgTotales = this.api();
                $(msgTotales.column(0).footer()).html(
                    'Totales'
                )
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
            "buttons": [{
                text: 'CIERRE CONSOLIDADO',
                className: 'btn btn-danger ml-5',
                action: function () {
                    var desde = $('#fechaCaja').data('daterangepicker').startDate.format('DD-MM-YYYY');
                    var hasta = $('#fechaCaja').data('daterangepicker').endDate.format('DD-MM-YYYY');
                    var listaCajas = "";
                    var firstCaja = 0;
                    var arrayCajas = [];
                    var i = 0;
                    var data = $('#tableCierresDeCaja').DataTable().rows().data().toArray();

                    data.forEach(function () {
                        id_caja = data[i].id_caja;
                        i++;

                        if (arrayCajas.indexOf(id_caja) === -1) {
                            arrayCajas.push(id_caja);
                            test0 = id_caja;
                        }
                        if (listaCajas.length > 0) {
                            listaCajas += ",";
                        } else {
                            firstCaja = id_caja;
                        }
                        listaCajas += id_caja;

                    })
                    if (arrayCajas.length > 0) {
                        $.redirect(base_url + 'index.php/CierresDeCaja/cierreCajaPDF', {
                            'desde': desde,
                            'hasta': hasta,
                            'listaCajas': listaCajas
                        }, 'POST', 'wDteD');
                    } else {
                        swal('Error', 'No hay datos para generar el reporte.', 'error')
                    }

                }
            }, {
                text: "Excel",
                extend: 'excelHtml5',
                title: "Cierres de Caja",
                className: "btn btn-success",
                exportOptions: {
                    modifier: {
                        selected: null
                    },
                    columns: [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17]
                }
            }]
        });
    }

    // v1.121.0 (pedido del usuario: "no me sale para reimprimir el cierre"): botón Ticket con el ticket del cierre de la Caja.
    // v1.122.1 (pedido del usuario: "al presionar Ticket no la arroja automáticamente"): sale DIRECTO a la impresora del
    // cierre por el agente de impresión de este equipo, igual que al cerrar en la Caja: con el diseño de la página (imagen
    // del ticket) y, si la imagen no se puede hacer, en texto. Si no hay impresora configurada o el agente no responde, se
    // abre el cuadro de impresión del navegador para que no quede sin imprimir.
    var CIERRE_CON_IMAGEN = <?php echo !empty($cierre_con_imagen) ? 'true' : 'false'; ?>;
    var cierreImprimiendo = {};
    function cierreTicketNavegador(id_caja) {
        // En un marco escondido (sin ventana emergente que el navegador pueda bloquear)
        var $f = $('<iframe aria-hidden="true" style="position:fixed;width:0;height:0;border:0;left:-9999px">')
            .attr('src', base_url + 'index.php/CierresDeCaja/cierreTicket/' + id_caja + '?imprimir=1').appendTo('body');
        setTimeout(function () { $f.remove(); }, 60000);
    }
    function cierreTextoPlano(html) { return $('<div>').html(html).text(); }
    function cierreCajaTicket(id_caja) {
        id_caja = parseInt(id_caja, 10);
        if (cierreImprimiendo[id_caja]) return;   // doble clic: una sola impresión
        cierreImprimiendo[id_caja] = true;
        var listo = function () { delete cierreImprimiendo[id_caja]; };
        var $btn = $('.cc-acciones button[onclick="cierreCajaTicket(' + id_caja + ')"]').prop('disabled', true);
        var fin = function () { listo(); $btn.prop('disabled', false); };
        var urlTicket = base_url + 'index.php/CierresDeCaja/cierreTicket/' + id_caja;
        $.ajax({ url: base_url + 'index.php/CierresDeCaja/imprimirCierre', type: 'POST', dataType: 'json', data: { id_caja: id_caja } })
            .done(function (r) {
                if (!r || !r.local || !r.destino || !window.ImpresionLocal) {
                    if (r && r.detalle) toastr.info(r.detalle + ': se abre el cuadro de impresión.', 'Ticket del cierre');
                    cierreTicketNavegador(id_caja);
                    fin();
                    return;
                }
                var porAgente = function () { return ImpresionLocal.imprimir(r.destino, r.operaciones || []); };
                var envio;
                if (ImpresionLocal.sinImpresion && ImpresionLocal.sinImpresion(r.destino)) envio = porAgente();
                else if (CIERRE_CON_IMAGEN && window.ImagenDocumento) {
                    var enviando = false;
                    envio = ImagenDocumento.preparar(urlTicket, { subir: base_url + 'index.php/Caja/subirImagenImpresion',
                        subirLibre: base_url + 'index.php/ImagenImpresion/subir', firma: window.IMAGEN_IMPRESION_FIRMA || null })
                        .then(function (urls) { enviando = true; return ImagenDocumento.enviar(urls, r.destino, 1); })
                        .catch(function (e) {
                            // Igual que la Caja: si falló el agente o la impresora no se repite (fallaría igual); si falló la
                            // imagen, sale en texto
                            if (enviando || (e && /^(tiempo|conexion|clave|impresora)$/.test(e.tipo || ''))) throw e;
                            return porAgente();
                        });
                } else envio = porAgente();
                envio.then(function (res) {
                    toastr.success('Ticket del cierre N° ' + id_caja + ' enviado a la impresora' + (res && res.impresora ? ' (' + res.impresora + ')' : ''), '', { timeOut: 3000 });
                }, function (e) {
                    toastr.error(cierreTextoPlano(ImpresionLocal.mensaje(e)) + ' Se abre el cuadro de impresión del navegador.', 'Ticket sin imprimir en la impresora', { timeOut: 12000, closeButton: true });
                    cierreTicketNavegador(id_caja);
                }).then(fin, fin);
            })
            .fail(function (x) {
                var msg = (x && x.responseJSON && x.responseJSON.error) || 'No se pudo preparar el ticket del cierre';
                toastr.error(msg, 'Ticket del cierre');
                fin();
            });
    }

    function cierreCajaPDF(id_caja) {
        $.redirect(base_url + 'index.php/CierresDeCaja/cierreCajaPDF', {
            'id_caja': id_caja
        }, 'POST', 'wDteD');
    }
</script>