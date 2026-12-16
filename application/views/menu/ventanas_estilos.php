<?php defined('BASEPATH') or exit('No direct script access allowed');
/* Estilos de las ventanas del menú del usuario (Apariencia y Cambiar empresa / sucursal), clases .ce-*.
   Se incluye desde views/menuTop.php (include: comparte sus variables). */ ?>
<style>
    /* v1.70.4 (pedido del usuario: "darle un poco más de diseño"): ventana Cambiar empresa; v1.70.5: también Sucursal y Apariencia */
    .ce-modal .modal-dialog { width: min(520px, calc(100vw - 24px)); margin-top: 8vh; }
    .ce-modal .modal-content { border: 0; border-radius: 16px; overflow: hidden; box-shadow: var(--t-sombra-alta, 0 12px 32px rgba(0,0,0,.18)); }
    .ce-cab { display: flex; align-items: center; gap: 14px; padding: 18px 20px; border-bottom: 1px solid var(--t-borde, #eadfd2); }
    .ce-cab-icono { flex: 0 0 44px; height: 44px; border-radius: 12px; display: grid; place-items: center; font-size: 19px;
        background: var(--t-primario-suave, #fbeee8); color: var(--t-primario, #b4432e); }
    .ce-cab h4 { margin: 0; font-size: 18px; font-weight: 700; color: var(--t-texto-fuerte, #2a1d17); }
    .ce-cab p { margin: 2px 0 0; font-size: 13px; color: var(--t-texto-suave, #7a6a5e); }
    .ce-cab .close { margin-left: auto; align-self: flex-start; font-size: 24px; opacity: .45; }
    .ce-cuerpo { padding: 18px 20px 6px; }
    .ce-etiqueta { display: block; margin: 0 0 8px; font-size: 11px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--t-texto-suave, #7a6a5e); }
    .ce-actual { display: flex; align-items: center; gap: 12px; padding: 12px 14px; margin-bottom: 18px; border-radius: 12px;
        background: var(--t-fondo-alt, #fbf8f3); border: 1px solid var(--t-borde, #eadfd2); }
    .ce-actual .ce-avatar { background: var(--t-marino, #3a2a22); color: #fff; }
    .ce-actual b { display: block; font-size: 14px; color: var(--t-texto-fuerte, #2a1d17); }
    .ce-actual small { display: block; color: var(--t-texto-suave, #7a6a5e); }
    .ce-actual small[hidden] { display: none; }
    /* v1.99.0: nombre del cliente (razón social) bajo la lista de empresas */
    .ce-cliente { margin: -8px 0 14px 2px; font-size: 12.5px; color: var(--t-texto-suave, #7a6a5e); }
    .ce-cliente span { color: var(--t-texto-fuerte, #2a1d17); font-weight: 600; }
    .ce-insignia { margin-left: auto; padding: 3px 9px; border-radius: 999px; font-size: 11px; font-weight: 700;
        background: var(--t-primario-suave, #fbeee8); color: var(--t-primario, #b4432e); white-space: nowrap; }
    .ce-avatar { flex: 0 0 38px; height: 38px; border-radius: 10px; display: grid; place-items: center; font-size: 13px; font-weight: 700;
        background: var(--t-tinte-2, #f5efe6); color: var(--t-texto, #3a2a22); letter-spacing: .02em; }
    .ce-buscar { position: relative; margin-bottom: 10px; }
    .ce-buscar i { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--t-texto-tenue, #a89a8c); }
    .ce-buscar input { padding-left: 34px; height: 38px; border-radius: 10px; }
    .ce-lista { max-height: 290px; overflow-y: auto; margin: 0 -4px; padding: 0 4px 4px; }
    .ce-empresa { display: flex; align-items: center; gap: 12px; width: 100%; margin-bottom: 8px; padding: 10px 12px; text-align: left;
        border: 1px solid var(--t-borde, #eadfd2); border-radius: 12px; background: var(--t-superficie, #fff); color: inherit;
        transition: border-color .15s, background .15s, box-shadow .15s; }
    .ce-empresa:hover { border-color: var(--t-primario-borde, #efd2c6); background: var(--t-fondo-alt, #fbf8f3); }
    .ce-empresa:focus-visible { outline: 2px solid var(--t-primario, #b4432e); outline-offset: 1px; }
    .ce-empresa .ce-textos { min-width: 0; flex: 1; }
    .ce-empresa b { display: block; font-size: 14px; color: var(--t-texto-fuerte, #2a1d17); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .ce-empresa small { display: block; color: var(--t-texto-suave, #7a6a5e); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .ce-empresa .ce-marca { flex: 0 0 22px; height: 22px; border-radius: 50%; border: 2px solid var(--t-borde, #eadfd2); display: grid; place-items: center;
        color: transparent; font-size: 11px; transition: all .15s; }
    .ce-empresa[aria-checked="true"] { border-color: var(--t-primario, #b4432e); background: var(--t-primario-suave, #fbeee8);
        box-shadow: 0 0 0 3px color-mix(in srgb, var(--t-primario, #b4432e) 14%, transparent); }
    .ce-empresa[aria-checked="true"] .ce-avatar { background: var(--t-primario, #b4432e); color: #fff; }
    .ce-empresa[aria-checked="true"] .ce-marca { background: var(--t-primario, #b4432e); border-color: var(--t-primario, #b4432e); color: #fff; }
    .ce-estado { display: flex; flex-direction: column; align-items: center; gap: 8px; padding: 26px 12px; text-align: center;
        border: 1px dashed var(--t-borde, #eadfd2); border-radius: 12px; color: var(--t-texto-suave, #7a6a5e); font-size: 13px; }
    .ce-estado > i { font-size: 26px; color: var(--t-texto-tenue, #a89a8c); }
    .ce-estado.ce-error { border-style: solid; border-color: color-mix(in srgb, var(--t-peligro, #c9372c) 30%, transparent);
        background: color-mix(in srgb, var(--t-peligro, #c9372c) 7%, transparent); color: var(--t-peligro, #c9372c); }
    .ce-estado.ce-error > i { color: var(--t-peligro, #c9372c); }
    .ce-nota { display: flex; gap: 8px; margin: 12px 0 10px; font-size: 12px; color: var(--t-texto-tenue, #a89a8c); }
    .ce-nota i { margin-top: 2px; }
    .ce-nota[hidden] { display: none; }
    .ce-pie { display: flex; justify-content: flex-end; gap: 8px; padding: 14px 20px; border-top: 1px solid var(--t-borde, #eadfd2); background: var(--t-fondo-alt, #fbf8f3); }
    .ce-pie .btn { height: 38px; padding: 0 18px; border-radius: 10px; font-weight: 600; }
    .ce-pie .ce-ir { background: var(--t-primario, #b4432e); border-color: var(--t-primario, #b4432e); color: #fff; }
    .ce-pie .ce-ir:hover, .ce-pie .ce-ir:focus { background: var(--t-primario-osc, #933524); border-color: var(--t-primario-osc, #933524); color: #fff; }
    .ce-pie .ce-ir[disabled] { opacity: .45; }
    /* v1.70.5: ventanas de sucursal y apariencia (mismo diseño que Cambiar empresa) y filas del menú */
    .ce-aviso { display: flex; gap: 10px; margin-bottom: 16px; padding: 10px 12px; border-radius: 10px; font-size: 12.5px;
        background: var(--t-aviso-fondo, #fff4df); border: 1px solid var(--t-aviso-borde, #f3ddb4); color: var(--t-aviso, #a66c25); }
    .ce-aviso i { margin-top: 2px; }
    .ce-temas { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; }
    .ce-tema { display: flex; flex-direction: column; gap: 8px; padding: 10px; text-align: left; border: 1px solid var(--t-borde, #eadfd2);
        border-radius: 12px; background: var(--t-superficie, #fff); color: inherit; transition: border-color .15s, background .15s, box-shadow .15s; }
    .ce-tema:hover { border-color: var(--t-primario-borde, #efd2c6); }
    .ce-tema:focus-visible { outline: 2px solid var(--t-primario, #b4432e); outline-offset: 1px; }
    .ce-tema[aria-checked="true"] { border-color: var(--t-primario, #b4432e); background: var(--t-primario-suave, #fbeee8);
        box-shadow: 0 0 0 3px color-mix(in srgb, var(--t-primario, #b4432e) 14%, transparent); }
    .ce-tema b { display: flex; align-items: center; gap: 6px; font-size: 13px; color: var(--t-texto-fuerte, #2a1d17); }
    .ce-tema b .fa-check { margin-left: auto; color: var(--t-primario, #b4432e); visibility: hidden; }
    .ce-tema[aria-checked="true"] b .fa-check { visibility: visible; }
    .ce-tema small { color: var(--t-texto-suave, #7a6a5e); font-size: 11.5px; min-height: 1.3em; }
    /* Muestra de cada tema: barra lateral, encabezado y dos tarjetas */
    .ce-muestra { position: relative; height: 70px; border-radius: 8px; overflow: hidden; display: grid; grid-template-columns: 22% 1fr; border: 1px solid rgba(0,0,0,.08); }
    .ce-muestra::before { content: ""; background: #3a2a22; }
    .ce-muestra > span { display: flex; flex-direction: column; gap: 5px; padding: 7px; }
    .ce-muestra > span > i { display: block; height: 8px; border-radius: 3px; }
    .ce-muestra > span > i:first-child { width: 60%; }
    .ce-muestra > span > i + i { height: 18px; }
    .ce-muestra.claro > span { background: #f6f1e8; } .ce-muestra.claro > span > i { background: #fff; box-shadow: 0 0 0 1px #eadfd2; }
    .ce-muestra.claro > span > i:first-child { background: #b4432e; box-shadow: none; }
    .ce-muestra.oscuro::before { background: #14110f; } .ce-muestra.oscuro > span { background: #1d1916; }
    .ce-muestra.oscuro > span > i { background: #2a2420; } .ce-muestra.oscuro > span > i:first-child { background: #e3b04b; }
    .ce-muestra.sistema > span { background: linear-gradient(135deg, #f6f1e8 50%, #1d1916 50%); }
    .ce-muestra.sistema > span > i { background: linear-gradient(135deg, #fff 50%, #2a2420 50%); }
    .ce-muestra.sistema > span > i:first-child { background: linear-gradient(135deg, #b4432e 50%, #e3b04b 50%); }
    @media (max-width: 480px) { .ce-temas { grid-template-columns: 1fr; } .ce-tema { flex-direction: row; align-items: center; } .ce-muestra { flex: 0 0 90px; height: 56px; } .ce-tema > div { flex: 1; } }
    /* v1.95.0: empresa y sucursal en dos listas */
    .ce-select { height: 42px; border-radius: 10px; margin-bottom: 14px; font-weight: 600; }
    .ce-estado-linea { display: flex; gap: 8px; align-items: center; margin: -6px 0 12px; padding: 9px 12px; border-radius: 10px; font-size: 12.5px;
        background: var(--t-fondo-alt, #fbf8f3); border: 1px solid var(--t-borde, #eadfd2); color: var(--t-texto-suave, #7a6a5e); }
    .ce-estado-linea.ce-error { border-color: color-mix(in srgb, var(--t-peligro, #c9372c) 30%, transparent);
        background: color-mix(in srgb, var(--t-peligro, #c9372c) 7%, transparent); color: var(--t-peligro, #c9372c); }
    .ce-modal [hidden] { display: none !important; }   /* un aviso oculto no se ve aunque su estilo diga flex */
    /* v1.101.0 (pedido del usuario: "ocupar el ancho"): DATAMAULE ve dos columnas, empresas a la izquierda y la
       empresa elegida con su sucursal a la derecha; en pantallas angostas quedan una bajo la otra */
    .ce-modal.ce-ancho .modal-dialog { width: min(900px, calc(100vw - 24px)); margin-top: 5vh; }
    .ce-ancho .ce-actual { margin-bottom: 14px; }
    .ce-ancho .ce-aviso { margin-bottom: 14px; }
    .ce-ancho .ce-columnas { display: grid; grid-template-columns: minmax(0, 1.05fr) minmax(0, 1fr); gap: 22px; align-items: start; }
    .ce-col-empresas { padding-right: 22px; border-right: 1px solid var(--t-borde, #eadfd2); }
    .ce-cuenta { margin-left: 4px; font-weight: 600; letter-spacing: 0; color: var(--t-texto-tenue, #a89a8c); }
    .ce-ancho .ce-lista { max-height: min(330px, 42vh); }
    .ce-ancho .ce-empresa { cursor: pointer; }
    .ce-ancho .ce-empresa .ce-avatar { flex-basis: 34px; height: 34px; font-size: 12px; }
    .ce-ancho .ce-empresa small { font-size: 11.5px; }
    .ce-ancho .ce-empresa .ce-insignia { flex: 0 0 auto; }
    .ce-ancho .ce-empresa[aria-checked="true"] .ce-insignia { background: var(--t-superficie, #fff); }
    .ce-sin-resultado { padding: 18px 8px; text-align: center; font-size: 12.5px; color: var(--t-texto-suave, #7a6a5e); }
    .ce-elegida { display: flex; align-items: center; gap: 12px; padding: 12px 14px; margin-bottom: 16px; border-radius: 12px;
        border: 1px solid var(--t-primario-borde, #efd2c6); background: var(--t-primario-suave, #fbeee8); }
    .ce-elegida .ce-avatar { background: var(--t-primario, #b4432e); color: #fff; }
    .ce-elegida b { display: block; font-size: 15px; color: var(--t-texto-fuerte, #2a1d17); }
    .ce-elegida .ce-cliente { margin: 2px 0 0; font-size: 12px; }
    .ce-elegida .ce-cliente span { font-weight: 600; }
    .ce-ancho .ce-nota { margin-top: 4px; padding: 10px 12px; border-radius: 10px; background: var(--t-fondo-alt, #fbf8f3); color: var(--t-texto-suave, #7a6a5e); }
    @media (max-width: 720px) {
        .ce-ancho .ce-columnas { grid-template-columns: 1fr; gap: 14px; }
        .ce-col-empresas { padding-right: 0; border-right: 0; padding-bottom: 14px; border-bottom: 1px solid var(--t-borde, #eadfd2); }
        .ce-ancho .ce-lista { height: auto; max-height: 34vh; }
    }
</style>
