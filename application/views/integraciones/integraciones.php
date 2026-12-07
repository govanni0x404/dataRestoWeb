<style>
    /* Herramientas > Integraciones (04-12-2026) */
    .ig-panel > .panel-heading { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; }
    .ig-panel > .panel-heading .panel-title { display: flex; align-items: center; margin: 0; }
    .ig-ayuda { margin: 0; padding: 12px 18px 0; font-size: 13px; color: var(--t-texto-tenue); }
    .ig-ayuda i { margin-right: 4px; }
    .ig-aviso { margin: 14px 18px 0; padding: 10px 14px; border-radius: 8px; font-size: 13px; background: #fff7e0; color: #8a6200; border: 1px solid #f0dc9c; display: none; }
    .ig-aviso i { margin-right: 6px; }
    .ig-form { display: flex; flex-wrap: wrap; gap: 12px 16px; padding: 14px 18px 4px; align-items: flex-end; }
    .ig-campo { flex: 1 1 220px; max-width: 360px; }
    .ig-campo label { display: block; font-size: 12px; text-transform: uppercase; letter-spacing: .3px; color: var(--t-texto-suave); margin-bottom: 5px; }
    .ig-form .btn i { color: inherit; margin-right: 4px; }
    .ig-codigos { padding: 8px 18px 16px; display: flex; flex-wrap: wrap; gap: 14px; }
    .ig-codigo { flex: 1 1 320px; max-width: 520px; border: 2px solid var(--t-primario-borde); background: var(--t-primario-suave); border-radius: 12px; padding: 14px 16px; }
    .ig-codigo-cab { display: flex; justify-content: space-between; align-items: center; gap: 10px; }
    .ig-codigo-nombre { font-weight: 600; color: var(--t-texto-fuerte); }
    .ig-codigo-valor { font-family: Consolas, Monaco, monospace; font-size: 34px; font-weight: 700; letter-spacing: 4px; color: var(--t-texto-fuerte); margin: 6px 0 2px; }
    .ig-codigo-vence { font-size: 13px; color: var(--t-primario-osc); font-weight: 600; }
    .ig-codigo-pasos { margin: 8px 0 0; padding-left: 18px; font-size: 13px; color: var(--t-texto-suave); }
    .ig-codigo-pasos code { font-size: 12px; word-break: break-all; }
    .ig-tabla { padding: 12px 18px 18px; margin: 0; border: 0; }
    .ig-tabla table { width: 100%; margin: 0; }
    .ig-tabla th { font-size: 12px; text-transform: uppercase; letter-spacing: .3px; color: var(--t-texto-suave); white-space: nowrap; }
    .ig-tabla td { vertical-align: middle !important; }
    .ig-tabla tr.ig-revocada td { color: var(--t-texto-tenue); background: var(--t-fondo-alt); }
    .ig-nombre { font-weight: 600; color: var(--t-texto-fuerte); }
    .ig-sub { display: block; font-size: 12px; color: var(--t-texto-tenue); }
    .ig-clave { font-family: Consolas, Monaco, monospace; font-size: 12px; }
    .ig-chip { display: inline-block; padding: 2px 8px; border-radius: 10px; font-size: 12px; font-weight: 600; white-space: nowrap; }
    .ig-chip.si { background: var(--t-primario-suave); color: var(--t-primario-osc); border: 1px solid var(--t-primario-borde); }
    .ig-chip.no { background: #f6f7f9; color: var(--t-texto-tenue); border: 1px solid var(--t-borde); }
    .ig-vacio { padding: 30px 10px; text-align: center; color: var(--t-texto-tenue); }
    .ig-vacio i { display: block; font-size: 30px; margin-bottom: 8px; }
    /* Tótem: venta y carta (04-12-2026, fase 4) */
    .ig-sw, .ig-campo label.ig-sw { display: flex; align-items: center; gap: 8px; font-weight: 600; color: var(--t-texto-fuerte); margin: 0; cursor: pointer; text-transform: none; letter-spacing: 0; font-size: 14px; }
    .ig-sw input { width: 18px; height: 18px; margin: 0; }
    .ig-form .ig-fila { flex: 1 0 100%; max-width: none; margin: 0; padding: 0; }
    .ig-form .ig-form-titulo { margin-top: 6px; font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: .3px; color: var(--t-texto-suave); }
    .ig-checks { display: flex; flex-direction: column; gap: 8px; justify-content: flex-end; max-width: 420px; }
    .ig-checks .ig-sw { font-size: 13px; }
    .ig-sw.ig-apagado { opacity: .55; cursor: not-allowed; }
    .ig-sub-titulo { margin: 14px 18px 0; font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: .3px; color: var(--t-texto-suave); }
    .ig-carta { padding: 8px 18px 18px; }
    .ig-fam { border: 1px solid var(--t-borde); border-radius: 10px; margin-bottom: 8px; background: var(--t-superficie, #fff); }
    .ig-fam-cab { display: flex; align-items: center; gap: 10px; padding: 9px 12px; }
    .ig-fam-cab .ig-sw { flex: 1 1 auto; }
    .ig-fam-cab .ig-cuenta-prod { font-size: 12px; color: var(--t-texto-tenue); white-space: nowrap; }
    .ig-fam-prods { display: none; border-top: 1px solid var(--t-borde); padding: 6px 12px 10px; }
    .ig-fam.abierta .ig-fam-prods { display: block; }
    .ig-prod { display: flex; align-items: center; gap: 10px; padding: 5px 0; border-bottom: 1px dashed var(--t-borde); }
    .ig-prod:last-child { border-bottom: 0; }
    .ig-prod-nombre { flex: 1 1 auto; min-width: 0; }
    .ig-prod-precio { width: 90px; text-align: right; font-variant-numeric: tabular-nums; color: var(--t-texto-suave); }
    .ig-prod select { width: 170px; height: 30px; padding: 2px 6px; }
    .ig-fam.oculta .ig-fam-cab { opacity: .65; }
    @media (max-width: 767px) {
        .ig-campo { max-width: none; }
        .ig-form .btn { width: 100%; }
        .ig-tabla { padding: 10px; }
        .ig-codigo-valor { font-size: 28px; }
    }
</style>
<div class="content-header">
    <div class="header-icon">
        <i class="fa fa-plug"></i>
    </div>
    <div class="header-title">
        <h1>Integraciones</h1>
        <small>Equipos vinculados a DataRestoWeb: tótem de autoatención</small>
        <ol class="breadcrumb">
            <li><a href="<?php echo base_url() ?>index.php/Dashboard"><i class="pe-7s-home"></i> Herramientas</a></li>
            <li class="active">Integraciones</li>
        </ol>
    </div>
</div>

<div class="container-padding">
    <div class="row">
        <div class="col-xs-12 m-b-20">
            <div class="panel panel-success lobidisable ig-panel">
                <div class="panel-heading">
                    <div class="panel-title">
                        <i class="fa fa-link"></i>
                        <h4>Vincular un tótem</h4>
                    </div>
                </div>
                <div class="ig-aviso" id="avisoIntegraciones"></div>
                <p class="ig-ayuda"><i class="fa fa-info-circle"></i>
                    Genera un código y escríbelo en el admin de TotemOne (Integraciones &gt; DataRestoWeb). El código vale 10 minutos y sirve una sola vez.
                    Nadie copia claves: TotemOne recibe la suya al canjear el código.
                </p>
                <form class="ig-form" id="formCodigo" autocomplete="off">
                    <div class="ig-campo" id="campoEmpresa" style="display:none">
                        <label for="cboEmpresaIG">Empresa</label>
                        <select id="cboEmpresaIG" class="form-control"></select>
                    </div>
                    <div class="ig-campo" id="campoSucursal" style="display:none">
                        <label for="cboSucursalIG">Sucursal</label>
                        <select id="cboSucursalIG" class="form-control"></select>
                    </div>
                    <div class="ig-campo">
                        <label for="txtNombreIG">Nombre del equipo</label>
                        <input id="txtNombreIG" type="text" class="form-control" maxlength="80" placeholder="Por ejemplo: Tótem 1 entrada">
                    </div>
                    <div class="ig-campo" style="flex:0 0 auto">
                        <button id="btnGenerarCodigo" type="submit" class="btn btn-primary"><i class="fa fa-key"></i> Generar código</button>
                    </div>
                </form>
                <div class="ig-codigos" id="codigosIG"></div>
            </div>
        </div>

        <div class="col-xs-12 m-b-20">
            <div class="panel panel-success lobidisable ig-panel">
                <div class="panel-heading">
                    <div class="panel-title">
                        <i class="fa fa-plug"></i>
                        <h4>Equipos vinculados</h4>
                    </div>
                </div>
                <p class="ig-ayuda"><i class="fa fa-info-circle"></i>
                    Revocar deja la clave sin efecto en la siguiente llamada del equipo. Para volver a usarlo, genera un código nuevo.
                </p>
                <div class="table-responsive ig-tabla">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Equipo</th>
                                <th>Tipo</th>
                                <th>Sucursal</th>
                                <th>Clave</th>
                                <th>Último uso</th>
                                <th class="text-center">Estado</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody id="cuerpoIntegraciones">
                            <tr><td colspan="7" class="ig-vacio"><i class="fa fa-spinner fa-spin"></i> Cargando…</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-xs-12 m-b-20">
            <div class="panel panel-success lobidisable ig-panel">
                <div class="panel-heading">
                    <div class="panel-title">
                        <i class="fa fa-tablet"></i>
                        <h4>Tótem: venta y carta</h4>
                    </div>
                    <button type="button" class="btn btn-default btn-sm" id="btnRecargarTotem"><i class="fa fa-refresh"></i> Actualizar</button>
                </div>
                <div class="ig-aviso" id="avisoTotem"></div>
                <div id="panelTotem" style="display:none">
                    <p class="ig-ayuda"><i class="fa fa-info-circle"></i>
                        Lo pagado en el tótem queda como venta directa en la caja del tótem, con su boleta, y sale a la cocina (papel o monitor, según cada destino de impresión).
                        Lo que el cliente elige pagar en la caja queda en Ventas en espera de cualquier caja y va a la cocina al cobrarlo.
                    </p>
                    <form class="ig-form" id="formTotem" autocomplete="off">
                        <div class="ig-campo" style="flex:0 0 auto">
                            <label>&nbsp;</label>
                            <label class="ig-sw"><input type="checkbox" id="chkUsarTotem"> Usar tótem</label>
                        </div>
                        <div class="ig-campo">
                            <label for="cboListaTotem">Lista de precios</label>
                            <select id="cboListaTotem" class="form-control"></select>
                        </div>
                        <div class="ig-campo">
                            <label for="cboDocTotem">Documento</label>
                            <select id="cboDocTotem" class="form-control"></select>
                        </div>
                        <!-- 05-12-2026: formas de pago del tótem (libraries/Totem_resto.php, pagosTotem) -->
                        <div class="ig-fila ig-form-titulo">Formas de pago en el tótem</div>
                        <p class="ig-fila ig-ayuda"><i class="fa fa-info-circle"></i>
                            Débito, crédito y QR: con qué forma de pago queda la venta; «No se ofrece» lo quita del tótem. Se cobran en la máquina de pago de cada tótem
                            (tabla de abajo) o, si no tiene, en la máquina configurada en TotemOne. Pago en caja: el pedido queda en Ventas en espera y se paga en cualquier caja
                            (efectivo u otro medio).
                        </p>
                        <div class="ig-campo">
                            <label for="cboFpagoDebito">Débito queda en</label>
                            <select id="cboFpagoDebito" class="form-control"></select>
                        </div>
                        <div class="ig-campo">
                            <label for="cboFpagoCredito">Crédito queda en</label>
                            <select id="cboFpagoCredito" class="form-control"></select>
                        </div>
                        <div class="ig-campo">
                            <label for="cboFpagoQr">QR queda en (opcional)</label>
                            <select id="cboFpagoQr" class="form-control"></select>
                        </div>
                        <div class="ig-campo ig-checks">
                            <label class="ig-sw"><input type="checkbox" id="chkPagoCaja"> Pago en caja (efectivo u otro medio)</label>
                            <label class="ig-sw" id="lblPreparacion"><input type="checkbox" id="chkPreparacion"> Pedidos pagados pasan directo a «En preparación»</label>
                        </div>
                        <div class="ig-campo" style="flex:0 0 auto">
                            <button type="submit" class="btn btn-primary" id="btnGuardarTotem"><i class="fa fa-save"></i> Guardar</button>
                        </div>
                    </form>

                    <div class="ig-sub-titulo">Usuario y caja de cada tótem</div>
                    <p class="ig-ayuda"><i class="fa fa-info-circle"></i>
                        Cada tótem vende con su propio usuario (crea uno, por ejemplo "TOTEM 1"): su caja se abre sola con el primer pedido del día y la del día anterior se cierra sola.
                    </p>
                    <div class="table-responsive ig-tabla">
                        <table class="table table-hover">
                            <thead>
                                <tr><th>Tótem</th><th>Usuario</th><th>Caja (Control de cajas)</th><th>Máquina de pago</th><th>Caja abierta</th><th class="text-right">Pedidos 24 h</th></tr>
                            </thead>
                            <tbody id="cuerpoTotems"></tbody>
                        </table>
                    </div>
                    <p class="ig-ayuda" id="ayudaMaquinas" style="display:none"><i class="fa fa-info-circle"></i>
                        Máquina de pago: con una máquina de DataRestoWeb, el tótem cobra débito, crédito y QR en ella (Mercado Pago o TUU con «Enviar directo a la máquina»,
                        en Mantención &gt; Pago electrónico). «La de TotemOne»: cobra con la máquina configurada en TotemOne, como antes.
                    </p>

                    <div class="ig-sub-titulo">Qué se ve en el tótem</div>
                    <p class="ig-ayuda"><i class="fa fa-info-circle"></i>
                        Marca las familias que se ven; dentro de cada una puedes ocultar o mostrar un producto. Los menús, las promos armables y lo que se vende por kilo se venden en la caja.
                        Se guarda al cambiar; el tótem lo toma en su próxima sincronización.
                    </p>
                    <div class="ig-carta" id="cartaTotem"></div>
                </div>
            </div>
        </div>
        </div>
    </div>
</div>
