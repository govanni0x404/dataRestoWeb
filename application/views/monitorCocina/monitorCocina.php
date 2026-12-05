<style>
    /* Herramientas > Monitor de cocina (04-12-2026) */
    .mc-panel > .panel-heading { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; }
    .mc-panel > .panel-heading .panel-title { display: flex; align-items: center; margin: 0; }
    .mc-panel .panel-heading .btn i { color: inherit; margin-right: 4px; }
    .mc-ayuda { margin: 0; padding: 12px 18px 0; font-size: 13px; color: var(--t-texto-tenue); }
    .mc-ayuda i { margin-right: 4px; }
    .mc-aviso { margin: 14px 18px 0; padding: 10px 14px; border-radius: 8px; font-size: 13px; background: #fff7e0; color: #8a6200; border: 1px solid #f0dc9c; display: none; }
    .mc-aviso i { margin-right: 6px; }
    .mc-tabla { padding: 12px 18px 18px; margin: 0; border: 0; }
    .mc-tabla table { width: 100%; margin: 0; }
    .mc-tabla th { font-size: 12px; text-transform: uppercase; letter-spacing: .3px; color: var(--t-texto-suave); white-space: nowrap; }
    .mc-tabla td { vertical-align: middle !important; }
    .mc-tabla select.form-control { min-width: 150px; height: 34px; padding: 4px 8px; }
    .mc-nombre { font-weight: 600; color: var(--t-texto-fuerte); }
    .mc-sub { display: block; font-size: 12px; color: var(--t-texto-tenue); }
    .mc-error { display: block; font-size: 12px; color: #b91c1c; }
    .mc-chip { display: inline-block; padding: 2px 8px; border-radius: 10px; font-size: 12px; font-weight: 600; white-space: nowrap; }
    .mc-chip.si { background: var(--t-primario-suave); color: var(--t-primario-osc); border: 1px solid var(--t-primario-borde); }
    .mc-chip.no { background: #f6f7f9; color: var(--t-texto-tenue); border: 1px solid var(--t-borde); }
    .mc-chip.pausa { background: #fff7e0; color: #8a6200; border: 1px solid #f0dc9c; }
    .mc-chip.mal { background: #fdecee; color: #b91c1c; border: 1px solid #f5c2c7; }
    .mc-canales { display: flex; flex-wrap: wrap; gap: 4px 12px; }
    .mc-canales label, .mc-switch { display: inline-flex; align-items: center; gap: 5px; margin: 0; font-weight: 400; cursor: pointer; white-space: nowrap; }
    .mc-canales input, .mc-switch input { margin: 0; width: 15px; height: 15px; }
    .mc-acciones { display: flex; flex-wrap: wrap; gap: 6px; justify-content: flex-end; }
    .mc-acciones .btn i { color: inherit; margin-right: 3px; }
    .mc-vacio { padding: 26px 10px; text-align: center; color: var(--t-texto-tenue); }
    .mc-mono { font-family: Consolas, Monaco, monospace; font-size: 12px; }
    #modalVincularKds .form-group label { font-size: 12px; text-transform: uppercase; letter-spacing: .3px; color: var(--t-texto-suave); }
    #txtCodigoKds { font-family: Consolas, Monaco, monospace; font-size: 22px; letter-spacing: 4px; text-transform: uppercase; }
    @media (max-width: 767px) { .mc-tabla { padding: 10px; } .mc-acciones { justify-content: flex-start; } }
</style>
<div class="content-header">
    <div class="header-icon"><i class="fa fa-television"></i></div>
    <div class="header-title">
        <h1>Monitor de cocina</h1>
        <small>Comandas a la pantalla de cocina (KDS): vínculo por sucursal y qué destinos salen en el monitor</small>
        <ol class="breadcrumb">
            <li><a href="<?php echo base_url() ?>index.php/Dashboard"><i class="pe-7s-home"></i> Herramientas</a></li>
            <li class="active">Monitor de cocina</li>
        </ol>
    </div>
</div>

<div class="container-padding">
    <div class="row">
        <div class="col-xs-12 m-b-20">
            <div class="panel panel-success lobidisable mc-panel">
                <div class="panel-heading">
                    <div class="panel-title"><i class="fa fa-link"></i><h4>Vínculo por sucursal</h4></div>
                    <button id="btnEnviarAhoraKds" type="button" class="btn btn-default btn-sm"><i class="fa fa-paper-plane"></i> Enviar ahora</button>
                </div>
                <div class="mc-aviso" id="avisoKds"></div>
                <p class="mc-ayuda"><i class="fa fa-info-circle"></i>
                    En el admin del monitor (Integraciones &gt; Agregar &gt; DataRestoWeb) se genera un código de 6 caracteres; aquí se escribe con la dirección del monitor.
                    "Toda la empresa" recibe las comandas de las sucursales que no tienen su propio vínculo (si la empresa tiene una sola sucursal y "Toda la empresa" no está vinculada, lo que no tiene sucursal va al vínculo de esa sucursal). Al activar, solo se envían comandas desde ese momento.
                </p>
                <div class="table-responsive mc-tabla">
                    <table class="table table-hover">
                        <thead><tr><th>Sucursal</th><th>Monitor</th><th>Canales</th><th>Último envío</th><th class="text-center">Estado</th><th></th></tr></thead>
                        <tbody id="cuerpoVinculosKds"><tr><td colspan="6" class="mc-vacio"><i class="fa fa-spinner fa-spin"></i> Cargando…</td></tr></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-xs-12 col-lg-7 m-b-20">
            <div class="panel panel-success lobidisable mc-panel">
                <div class="panel-heading"><div class="panel-title"><i class="fa fa-print"></i><h4>Destinos de impresión</h4></div></div>
                <p class="mc-ayuda"><i class="fa fa-info-circle"></i>
                    <b>Sale en</b>: Papel (como siempre), Monitor (no se imprime en ninguna parte) o Papel y monitor. Se cambia en
                    <a href="<?php echo base_url() ?>index.php/Configuraciones#comandas">Configuraciones &gt; Comandas a cocina</a> (04-12-2026).
                    La estación es la del monitor (parrilla, fríos, bebidas…); se guarda al cambiar.
                </p>
                <div class="table-responsive mc-tabla">
                    <table class="table table-hover">
                        <thead><tr><th>Destino</th><th>Sale en</th><th>Estación del monitor</th></tr></thead>
                        <tbody id="cuerpoDestinosKds"></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-xs-12 col-lg-5 m-b-20" id="panelRecintosKds" style="display:none">
            <div class="panel panel-success lobidisable mc-panel">
                <div class="panel-heading"><div class="panel-title"><i class="fa fa-map-marker"></i><h4>Recintos y sucursal</h4></div></div>
                <p class="mc-ayuda"><i class="fa fa-info-circle"></i> Las comandas de las mesas van al monitor de la sucursal de su recinto.</p>
                <div class="table-responsive mc-tabla">
                    <table class="table table-hover">
                        <thead><tr><th>Recinto</th><th>Sucursal</th></tr></thead>
                        <tbody id="cuerpoRecintosKds"></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-xs-12 m-b-20">
            <div class="panel panel-success lobidisable mc-panel">
                <div class="panel-heading"><div class="panel-title"><i class="fa fa-list"></i><h4>Últimas comandas al monitor</h4></div></div>
                <div class="table-responsive mc-tabla">
                    <table class="table table-hover">
                        <thead><tr><th>Comanda</th><th>Canal</th><th>Acción</th><th class="text-center">Estado</th><th>En el monitor</th><th>Hora</th><th></th></tr></thead>
                        <tbody id="cuerpoBitacoraKds"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalVincularKds" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title">Vincular <span id="vincularSucursalKds"></span> con el monitor</h4>
            </div>
            <form id="formVincularKds" autocomplete="off">
                <div class="modal-body">
                    <div class="form-group">
                        <label for="txtUrlKds">Dirección del monitor</label>
                        <input id="txtUrlKds" type="url" class="form-control" placeholder="https://kds.datamaule.cl" required>
                    </div>
                    <div class="form-group">
                        <label for="txtCodigoKds">Código del admin del monitor</label>
                        <input id="txtCodigoKds" type="text" class="form-control" maxlength="7" placeholder="ABC123" required>
                    </div>
                    <p class="mc-ayuda" style="padding:0">El código vale 10 minutos y sirve una sola vez. La clave queda guardada cifrada; nadie la ve.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
                    <button id="btnVincularKds" type="submit" class="btn btn-primary"><i class="fa fa-link"></i> Vincular</button>
                </div>
            </form>
        </div>
    </div>
</div>
