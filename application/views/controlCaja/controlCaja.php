<style>
    /* Herramientas > Control de cajas (11-11-2026) */
    .cc-panel > .panel-heading { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; }
    .cc-panel > .panel-heading .panel-title { display: flex; align-items: center; margin: 0; }
    .cc-panel .cc-acciones .btn i { color: inherit; margin-right: 4px; }
    .cc-ayuda { margin: 0; padding: 12px 18px 0; font-size: 13px; color: var(--t-texto-tenue); }
    .cc-ayuda i { margin-right: 4px; }
    /* v1.72.1: tarjetas por caja (antes una tabla muy ancha) */
    .cc-cajas { padding: 14px 18px 18px; }
    #cuerpoControlCaja { display: grid; gap: 14px; }
    .cc-caja { border: 1px solid var(--t-borde); border-radius: 14px; background: #fff; overflow: hidden; transition: opacity .15s; }
    .cc-caja.cc-no-vigente { background: var(--t-fondo-alt); }
    .cc-caja.cc-no-vigente .cc-nombre { color: var(--t-texto-tenue); }
    .cc-caja.cc-guardando { opacity: .6; }
    .cc-caja-cab { display: flex; align-items: center; gap: 12px; padding: 12px 16px; border-bottom: 1px solid var(--t-borde); background: var(--t-fondo-alt); flex-wrap: wrap; }
    .cc-num { flex: 0 0 auto; min-width: 42px; height: 42px; padding: 0 8px; border-radius: 12px; background: var(--t-primario-suave); color: var(--t-primario-osc);
        border: 1px solid var(--t-primario-borde); font-size: 18px; font-weight: 800; display: flex; align-items: center; justify-content: center; }
    .cc-caja-tit { flex: 1 1 200px; min-width: 0; }
    .cc-caja-tit .cc-nombre { font-size: 15px; }
    .cc-caja-estado { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; }
    .cc-campos { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px 16px; padding: 14px 16px 16px; }
    .cc-campo label { display: block; font-size: 11px; text-transform: uppercase; letter-spacing: .3px; color: var(--t-texto-suave); margin-bottom: 5px; font-weight: 700; }
    .cc-campo select.form-control { width: 100%; height: 36px; padding: 4px 8px; }
    .cc-campo label.cc-switch { display: flex; height: 36px; padding: 0 10px; border: 1px solid var(--t-borde); border-radius: 6px; width: 100%; margin: 0;
        text-transform: none; letter-spacing: 0; font-size: 13px; font-weight: 400; color: var(--t-texto-fuerte); }
    .cc-campo .cc-ayuda-campo { display: block; margin-top: 4px; font-size: 11.5px; color: var(--t-texto-tenue); }
    .cc-nombre { font-weight: 600; color: var(--t-texto-fuerte); }
    .cc-sub { display: block; font-size: 12px; color: var(--t-texto-tenue); }
    .cc-chip { display: inline-block; padding: 2px 8px; border-radius: 10px; font-size: 12px; font-weight: 600; white-space: nowrap; }
    .cc-chip.si { background: var(--t-primario-suave); color: var(--t-primario-osc); border: 1px solid var(--t-primario-borde); }
    .cc-chip.no { background: #f6f7f9; color: var(--t-texto-tenue); border: 1px solid var(--t-borde); }
    .cc-chip.uso { background: #fff7e0; color: #8a6200; border: 1px solid #f0dc9c; }
    .cc-switch { display: inline-flex; align-items: center; gap: 6px; margin: 0; font-weight: 400; cursor: pointer; white-space: nowrap; }
    .cc-switch input { margin: 0; width: 16px; height: 16px; }
    .cc-vacio { padding: 30px 10px; text-align: center; color: var(--t-texto-tenue); }
    .cc-vacio i { display: block; font-size: 30px; margin-bottom: 8px; }
    .cc-pie { padding: 0 18px 14px; font-size: 12px; color: var(--t-texto-tenue); }
    .cc-filtros { display: flex; flex-wrap: wrap; gap: 12px 16px; padding: 14px 18px 0; }
    .cc-filtro { flex: 1 1 280px; max-width: 460px; }
    .cc-filtro label { display: block; font-size: 12px; text-transform: uppercase; letter-spacing: .3px; color: var(--t-texto-suave); margin-bottom: 5px; }
    .cc-por-sucursal .cc-col-sucursal { display: none; }
    .cc-sin-pago .cc-col-pago { display: none; }   /* sin la migración del pago electrónico */
    @media (max-width: 767px) {
        .cc-panel .cc-acciones, .cc-panel .cc-acciones .btn { width: 100%; }
        .cc-cajas { padding: 10px; }
    }
</style>
<div class="content-header">
    <div class="header-icon">
        <i class="fa fa-desktop"></i>
    </div>
    <div class="header-title">
        <h1>Control de cajas</h1>
        <small>Cajas autorizadas en la intranet: lista de precios y bodega de cada una</small>
        <ol class="breadcrumb">
            <li><a href="<?php echo base_url() ?>index.php/Dashboard"><i class="pe-7s-home"></i> Herramientas</a></li>
            <li class="active">Control de cajas</li>
        </ol>
    </div>
</div>

<div class="container-padding">
    <div class="row">
        <div class="col-xs-12 m-b-20">
            <div class="panel panel-success lobidisable cc-panel">
                <div class="panel-heading">
                    <div class="panel-title">
                        <i class="fa fa-desktop"></i>
                        <h4>Cajas</h4>
                    </div>
                    <div class="cc-acciones">
                        <button id="btnSincronizarCajas" type="button" class="btn btn-primary"><i class="fa fa-refresh"></i> Actualizar desde la intranet</button>
                    </div>
                </div>
                <!-- 12-11-2026: primero la empresa y la sucursal (Configuraciones > Datos de la Empresa); la tabla muestra las cajas de esa sucursal -->
                <div class="cc-filtros" id="filtrosControlCaja" style="display:none">
                    <div class="cc-filtro">
                        <label for="cboEmpresaCC">Empresa</label>
                        <select id="cboEmpresaCC" class="form-control"></select>
                    </div>
                    <div class="cc-filtro">
                        <label for="cboSucursalCC">Sucursal</label>
                        <select id="cboSucursalCC" class="form-control"></select>
                    </div>
                </div>
                <p class="cc-ayuda"><i class="fa fa-info-circle"></i>
                    <span id="ayudaControlCaja">Las cajas, su número, nombre y terminal vienen de la intranet.</span> Aquí se elige la lista de precios y la bodega de cada caja;
                    los cambios se guardan al instante. Al abrir la Caja, el cajero elige una de las cajas vigentes y se usan su lista y su bodega.
                    En <b>Pago electrónico</b> se elige la máquina POS de la caja (menú Pago electrónico): con una máquina, la Caja cobra las tarjetas en ella.
                </p>
                <!-- v1.72.1 (pedido del usuario: ordenar el diseño): una tarjeta por caja, con sus ajustes en una grilla -->
                <div class="cc-cajas" id="tablaControlCaja">
                    <div id="cuerpoControlCaja">
                        <div class="cc-vacio"><i class="fa fa-spinner fa-spin"></i> Cargando…</div>
                    </div>
                </div>
                <div class="cc-pie" id="pieControlCaja"></div>
            </div>
        </div>
    </div>
</div>
