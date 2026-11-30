(function ($) {
    'use strict';

    var regiones = '.tabla-desplazable, .dataTables_scrollBody, .table-responsive, [data-tabla-scroll]';
    var fotograma;
    var observadas = new Set();
    var observador = window.ResizeObserver ? new ResizeObserver(programarAjuste) : null;

    function observar(elemento) {
        if (!observador || observadas.has(elemento)) return;
        observador.observe(elemento);
        observadas.add(elemento);
    }

    function ponerNombre(region, tabla) {
        var titulo = region.getAttribute('data-tabla-scroll') || (tabla && tabla.getAttribute('aria-label'));
        if (!titulo && tabla && tabla.caption) titulo = tabla.caption.textContent.trim();
        if (!titulo) {
            var panel = region.closest('.panel, .modal-content, .aud-card');
            var encabezado = panel && panel.querySelector('h1, h2, h3, h4, h5, h6');
            if (encabezado) titulo = encabezado.textContent.trim();
        }
        region.setAttribute('role', 'region');
        region.setAttribute('aria-label', titulo ? 'Tabla: ' + titulo : 'Tabla de datos');
    }

    function mostrarAviso(region, horizontal) {
        if (!region.matches('.tabla-desplazable, [data-tabla-scroll]')) return;
        var aviso = region.previousElementSibling;
        if (!aviso || !aviso.classList.contains('tabla-desplazable-aviso')) {
            if (!horizontal) return;
            aviso = document.createElement('p');
            aviso.className = 'tabla-desplazable-aviso';
            aviso.textContent = 'Desplaza la tabla para ver más columnas';
            region.before(aviso);
        }
        aviso.hidden = !horizontal;
    }

    function ajustarRegiones() {
        fotograma = null;
        observadas.forEach(function (elemento) {
            if (elemento.isConnected) return;
            observador.unobserve(elemento);
            observadas.delete(elemento);
        });
        document.querySelectorAll(regiones).forEach(function (region) {
            var tabla = region.querySelector('table');
            if (!tabla || !region.clientWidth) return;
            observar(region);
            observar(tabla);
            var estilo = window.getComputedStyle(region);
            var horizontal = region.scrollWidth > region.clientWidth + 2 && /^(auto|scroll)$/.test(estilo.overflowX);
            var desborda = horizontal || (region.scrollHeight > region.clientHeight + 1 && /^(auto|scroll)$/.test(estilo.overflowY));
            mostrarAviso(region, horizontal);
            if (desborda && !region.hasAttribute('tabindex')) {
                region.tabIndex = 0;
                region.setAttribute('data-tabla-enfocable', '');
                if (!region.hasAttribute('role') && !region.hasAttribute('aria-label') && !region.hasAttribute('aria-labelledby')) {
                    ponerNombre(region, tabla);
                    region.setAttribute('data-tabla-nombrada', '');
                }
            } else if (!desborda && region.hasAttribute('data-tabla-enfocable')) {
                region.removeAttribute('tabindex');
                region.removeAttribute('data-tabla-enfocable');
                if (region.hasAttribute('data-tabla-nombrada')) {
                    region.removeAttribute('role');
                    region.removeAttribute('aria-label');
                    region.removeAttribute('data-tabla-nombrada');
                }
            }
        });
    }

    function programarAjuste() {
        if (fotograma == null) fotograma = window.requestAnimationFrame(ajustarRegiones);
    }

    $(document).on('init.dt', function (evento, ajustes) {
        if (evento.namespace !== 'dt' || !ajustes) return;
        var tabla = ajustes.nTable;
        if (!tabla.parentElement.closest('.dataTables_scrollBody, .tabla-desplazable')) {
            $(tabla).wrap('<div class="tabla-desplazable"></div>');
        }
        programarAjuste();
    });
    $(document).on('draw.dt responsive-resize.dt shown.bs.modal shown.bs.tab', programarAjuste).ajaxStop(programarAjuste);
    $(window).on('resize orientationchange', programarAjuste);
    $(programarAjuste);
}(window.jQuery));
