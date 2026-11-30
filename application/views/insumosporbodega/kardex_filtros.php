<script>
$(function () {
    var insumo = $('#kardex-insumo');
    var bodega = $('#kardex-bodega');
    var todas = $('#kardex-todas-bodegas');
    var buscar = $('#kardex-buscar-insumo');

    if ($.fn.select2) {
        function normalizar(texto) {
            return texto.toLocaleLowerCase('es-CL').normalize('NFD').replace(/[\u0300-\u036f]/g, '');
        }
        insumo.select2({
            width: '100%',
            minimumResultsForSearch: 0,
            dropdownCssClass: 'kardex-opciones-insumo',
            formatNoMatches: function () { return 'No se encontraron insumos.'; },
            matcher: function (termino, nombre, opcion) {
                return normalizar(nombre + ' ' + (opcion.attr('cbarra') || '')).includes(normalizar(termino.trim()));
            }
        }).on('select2-open', function () {
            $('.kardex-opciones-insumo .select2-input').attr({
                'aria-label': 'Buscar insumo por nombre o código', placeholder: 'Buscar insumo'
            });
        });
        bodega.select2({width: '100%', minimumResultsForSearch: 0});
    }
    function filtrarBodegas() {
        bodega.prop({disabled: todas.prop('checked'), required: !todas.prop('checked')});
        if (bodega.data('select2')) bodega.select2('enable', !todas.prop('checked'));
    }
    todas.on('change', filtrarBodegas);
    filtrarBodegas();

    if (window.abrirBuscadorInsumos && insumo.find('option').length > 1) {
        buscar.prop('hidden', false).on('click', function () {
            abrirBuscadorInsumos(insumo, false, this);
        });
    }

    if (!$.fn.daterangepicker || !window.moment) return;
    var rango = $('#kardex-fechas');
    var desde = $('#kardex-desde');
    var hasta = $('#kardex-hasta');
    var quitar = $('#kardex-quitar-fechas');
    var formato = 'DD/MM/YYYY';
    var inicio = desde.val() || hasta.val();
    var fin = hasta.val() || desde.val();
    rango.daterangepicker({
        ranges: window.dateRange,
        format: formato,
        opens: 'left',
        startDate: inicio ? moment(inicio, 'YYYY-MM-DD', true) : moment(),
        endDate: fin ? moment(fin, 'YYYY-MM-DD', true) : moment(),
        locale: {
            applyLabel: 'Aplicar', cancelLabel: 'Cancelar', fromLabel: 'Desde', toLabel: 'Hasta',
            customRangeLabel: 'Rango personalizado', weekLabel: 'S',
            daysOfWeek: ['Do', 'Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'Sá'],
            monthNames: ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
                'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'],
            firstDay: 1
        }
    });
    var calendario = rango.data('daterangepicker');
    rango.off('focus.daterangepicker keyup.daterangepicker')
        .attr({'aria-controls': 'kardex-calendario', 'aria-expanded': 'false'});
    calendario.container.attr('id', 'kardex-calendario');
    calendario.container.find('.ranges li').attr({tabindex: '0', role: 'button'});
    calendario.container.on('keydown', '.ranges li', function (evento) {
        if (evento.key === 'Enter' || evento.key === ' ') {
            evento.preventDefault();
            $(this).trigger('click');
        }
    }).on('keydown', function (evento) {
        if (evento.key === 'Escape') {
            calendario.container.find('.cancelBtn').trigger('click');
        }
    });
    function mostrarFechas() {
        var inicioVisible = desde.val() ? moment(desde.val(), 'YYYY-MM-DD', true).format(formato) : '';
        var finVisible = hasta.val() ? moment(hasta.val(), 'YYYY-MM-DD', true).format(formato) : '';
        var texto = inicioVisible && finVisible ? inicioVisible + ' - ' + finVisible : '';
        if (!texto && inicioVisible) texto = 'Desde ' + inicioVisible;
        if (!texto && finVisible) texto = 'Hasta ' + finVisible;
        rango.val(texto);
        quitar.prop('disabled', !texto);
    }
    rango.on('apply.daterangepicker', function (evento, picker) {
        desde.val(picker.startDate.format('YYYY-MM-DD'));
        hasta.val(picker.endDate.format('YYYY-MM-DD'));
        mostrarFechas();
        rango.focus();
    }).on('cancel.daterangepicker', function () {
        rango.focus();
    }).on('show.daterangepicker', function () {
        rango.attr('aria-expanded', 'true');
    }).on('hide.daterangepicker', function () {
        rango.attr('aria-expanded', 'false');
        mostrarFechas();
    }).on('keydown', function (evento) {
        if (evento.key === 'Enter' || evento.key === ' ') {
            evento.preventDefault();
            calendario.show();
            calendario.container.find('.ranges li').first().focus();
        } else if (evento.key === 'Escape' && calendario.isShowing) {
            calendario.container.find('.cancelBtn').trigger('click');
        }
    });
    quitar.on('click', function () {
        desde.val('');
        hasta.val('');
        calendario.setStartDate(moment());
        calendario.setEndDate(moment());
        mostrarFechas();
    });
    mostrarFechas();
    $('#kardex-desde-grupo, #kardex-hasta-grupo').prop('hidden', true);
    $('#kardex-rango').prop('hidden', false);
});
</script>
