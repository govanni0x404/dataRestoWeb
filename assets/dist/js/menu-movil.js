(function () {
    'use strict';

    const boton = document.getElementById('btnMenuMovil');
    if (!boton) return;

    const menu = document.getElementById('navbar-menu');
    const cerrar = document.getElementById('cerrarMenuMovil');
    const fondo = document.getElementById('fondoMenuMovil');
    const vistaMovil = window.matchMedia('(max-width: 992.98px)');
    const raiz = document.documentElement;
    const acordeones = Array.from(menu.querySelectorAll('.dropdown-toggle'));

    function estaAbierto() {
        return boton.getAttribute('aria-expanded') === 'true';
    }

    function zonasFueraDelMenu() {
        return document.querySelectorAll('.main-header .top-nav, .content-wrapper, .main-footer, #toTop');
    }

    function abrirMenu() {
        if (!vistaMovil.matches) return;
        acordeones.forEach(function (enlace) {
            enlace.setAttribute('aria-expanded', enlace.parentElement.classList.contains('t-actual'));
        });
        raiz.classList.add('t-menu-movil-abierto');
        menu.setAttribute('role', 'dialog');
        menu.setAttribute('aria-modal', 'true');
        menu.setAttribute('aria-labelledby', 'tituloMenuMovil');
        boton.setAttribute('aria-expanded', 'true');
        cerrar.focus({ preventScroll: true });
        const actual = menu.querySelector('[aria-current="page"]');
        if (actual) {
            const enlace = actual.getBoundingClientRect();
            const arriba = menu.querySelector('.t-menu-movil-cabecera').getBoundingClientRect().bottom;
            const abajo = menu.getBoundingClientRect().bottom;
            if (enlace.bottom > abajo) menu.scrollTop += enlace.bottom - abajo + 8;
            else if (enlace.top < arriba) menu.scrollTop += enlace.top - arriba - 8;
        }
        zonasFueraDelMenu().forEach(function (zona) { zona.inert = true; });
    }

    function cerrarMenu() {
        if (!estaAbierto()) return;
        raiz.classList.remove('t-menu-movil-abierto');
        menu.removeAttribute('role');
        menu.removeAttribute('aria-modal');
        menu.removeAttribute('aria-labelledby');
        boton.setAttribute('aria-expanded', 'false');
        zonasFueraDelMenu().forEach(function (zona) { zona.inert = false; });
        if (vistaMovil.matches) boton.focus();
    }

    boton.addEventListener('click', abrirMenu);
    cerrar.addEventListener('click', cerrarMenu);
    fondo.addEventListener('click', cerrarMenu);
    menu.addEventListener('click', function (evento) {
        if (!estaAbierto()) return;
        const enlace = evento.target.closest('a');
        if (!enlace) return;
        if (!enlace.matches('.dropdown-toggle')) {
            cerrarMenu();
            return;
        }
        evento.preventDefault();
        evento.stopPropagation();
        enlace.setAttribute('aria-expanded', enlace.getAttribute('aria-expanded') !== 'true');
    }, true);

    document.addEventListener('keydown', function (evento) {
        if (!estaAbierto()) return;
        if (evento.key === 'Escape') {
            evento.preventDefault();
            cerrarMenu();
        }
        if (evento.key !== 'Tab') return;
        const elementos = Array.from(menu.querySelectorAll('a[href], button:not(:disabled)')).filter(function (elemento) {
            return elemento.getClientRects().length;
        });
        const primero = elementos[0];
        const ultimo = elementos[elementos.length - 1];
        if (evento.shiftKey && document.activeElement === primero) {
            evento.preventDefault();
            ultimo.focus();
        } else if (!evento.shiftKey && document.activeElement === ultimo) {
            evento.preventDefault();
            primero.focus();
        }
    });

    function alCambiarAncho() {
        if (!vistaMovil.matches) {
            cerrarMenu();
            acordeones.forEach(function (enlace) { enlace.removeAttribute('aria-expanded'); });
        }
    }

    if (vistaMovil.addEventListener) vistaMovil.addEventListener('change', alCambiarAncho);
    else vistaMovil.addListener(alCambiarAncho);
}());
