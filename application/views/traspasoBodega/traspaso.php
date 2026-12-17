<!-- 05-12-2026 (multisucursal): Bodega > Traspasos. Ver models/Mtraspaso.php -->
<style>
    .tr-vista .tr-fila { display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end; margin-bottom: 12px; }
    .tr-vista .tr-fila > div { flex: 1 1 220px; }
    .tr-vista .tr-etiqueta { display: block; font-weight: 600; margin-bottom: 4px; }
    .tr-vista .tr-buscador { position: relative; }
    .tr-vista .tr-resultados { position: absolute; z-index: 20; left: 0; right: 0; max-height: 260px; overflow: auto; background: var(--t-fondo, #fff);
        border: 1px solid rgba(0,0,0,.15); border-radius: 4px; display: none; }
    .tr-vista .tr-resultados button { display: block; width: 100%; text-align: left; border: 0; background: transparent; padding: 6px 10px; }
    .tr-vista .tr-resultados button:hover, .tr-vista .tr-resultados button.activo { background: rgba(0,0,0,.06); }
    .tr-vista .tr-resultados small { opacity: .7; margin-left: 6px; }
    .tr-vista .tr-sub { font-size: 12px; opacity: .75; }
    /* v1.115.3 (pedido del usuario): el insumo se elige en un combo con buscador (select2), con el botón verde del buscador de
       insumos al lado; la unidad de medida va pegada a la cantidad */
    .tr-vista .tr-insumo { position: relative; padding-right: 50px; }
    .tr-vista .tr-insumo .bi-boton { right: 0; bottom: 0; height: 38px; }
    .tr-vista .tr-insumo .select2-container { width: 100% !important; }
    .tr-vista .tr-stock-campo, .tr-vista .tr-stock-campo[readonly] { background: var(--t-fondo-alt, #f5f5f5); font-weight: 700; cursor: default; }
    .tr-vista .tr-fila .campo-unidad-caja, .tr-vista .tr-fila .form-control { height: 38px; }
</style>
<div class="content-header">
    <div class="header-icon"><i class="fa fa-exchange"></i></div>
    <div class="header-title">
        <h1>Traspasos entre bodegas</h1>
        <small>Mueve insumos de una bodega a otra: de la central a una sucursal o entre sucursales</small>
        <ol class="breadcrumb">
            <li><a href="<?php echo base_url() ?>index.php/Dashboard"><i class="pe-7s-home"></i>Inicio</a></li>
            <li class="active">Traspasos</li>
        </ol>
    </div>
</div>

<div class="container-padding tr-vista">
    <div class="panel panel-success">
        <div class="panel-heading"><div class="panel-title"><i class="fa fa-exchange"></i><h4>Nuevo traspaso <span class="tr-sub" id="trSucursal"></span></h4></div></div>
        <div class="panel-body">
            <div id="trAviso" class="alert alert-warning" style="display:none"></div>
            <div class="tr-fila">
                <div>
                    <label class="tr-etiqueta" for="trOrigen">Sale de</label>
                    <select class="form-control" id="trOrigen"></select>
                </div>
                <div>
                    <label class="tr-etiqueta" for="trDestino">Entra a</label>
                    <select class="form-control" id="trDestino"></select>
                </div>
                <div>
                    <label class="tr-etiqueta" for="trObs">Observación</label>
                    <input type="text" class="form-control" id="trObs" maxlength="250" placeholder="Opcional (ej. guía de despacho)">
                </div>
            </div>
            <div class="tr-fila">
                <div class="tr-insumo" style="flex: 3 1 300px">
                    <label class="tr-etiqueta" for="trInsumo">Insumo</label>
                    <select id="trInsumo" class="form-control" style="width:100%" disabled><option value="0">Primero elige la bodega de origen</option></select>
                    <button type="button" class="bi-boton" id="trBuscarInsumo" title="Buscar insumo (por nombre, código o grupo)" aria-label="Buscar insumo" disabled><i class="fa fa-th-large"></i></button>
                </div>
                <!-- v1.116.0 (pedido del usuario): la unidad una sola vez, en su campo al lado del insumo (diseño común .campo-unidad),
                     y el stock de la bodega de origen en un campo que no se edita -->
                <div class="campo-unidad" style="flex: 1 1 150px">
                    <label class="tr-etiqueta">Unidad</label>
                    <div class="campo-unidad-caja" title="Unidad de medida del insumo"><i class="fa fa-balance-scale"></i><span id="trUnidad" data-vacio="Elige un insumo"></span></div>
                </div>
                <div style="flex: 1 1 140px">
                    <label class="tr-etiqueta" for="trStockOrigen">Stock en origen</label>
                    <input type="text" class="form-control text-right tr-stock-campo" id="trStockOrigen" readonly tabindex="-1" placeholder="—">
                </div>
                <div style="flex: 1 1 140px">
                    <label class="tr-etiqueta" for="trCantidad">Cantidad</label>
                    <input type="number" class="form-control" id="trCantidad" step="any" min="0" inputmode="decimal" placeholder="0.000" disabled>
                </div>
                <div style="flex: 0 0 140px">
                    <button type="button" class="btn btn-success btn-block" id="trAgregar" disabled><i class="fa fa-plus"></i> Agregar</button>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered table-condensed">
                    <thead><tr><th>Insumo</th><th style="width:90px">Unidad</th><th class="text-right" style="width:140px">Stock en origen</th>
                        <th class="text-right" style="width:140px">Cantidad</th><th style="width:54px"></th></tr></thead>
                    <tbody id="trLineas"><tr class="tr-vacio"><td colspan="5" class="text-center text-muted">Busca y agrega los insumos que se traspasan</td></tr></tbody>
                </table>
            </div>
            <button type="button" class="btn btn-orange" id="trGrabar" disabled><i class="fa fa-check"></i> Traspasar</button>
        </div>
    </div>

    <div class="panel panel-default">
        <div class="panel-heading"><h3 class="panel-title"><i class="fa fa-history"></i> Últimos traspasos</h3></div>
        <div class="panel-body">
            <div class="table-responsive">
                <table class="table table-hover table-condensed">
                    <thead><tr><th style="width:60px">N°</th><th style="width:140px">Fecha</th><th>Sale de</th><th>Entra a</th><th>Insumos</th><th>Usuario</th></tr></thead>
                    <tbody id="trHistorial"><tr><td colspan="6" class="text-center text-muted"><i class="fa fa-spinner fa-spin"></i> Cargando…</td></tr></tbody>
                </table>
            </div>
        </div>
    </div>
</div>
