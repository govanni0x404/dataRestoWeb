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
                <div class="tr-buscador" style="flex: 3 1 320px">
                    <label class="tr-etiqueta" for="trBuscar">Insumo</label>
                    <input type="text" class="form-control" id="trBuscar" autocomplete="off" placeholder="Nombre, código de barras o N° del insumo">
                    <div class="tr-resultados" id="trResultados"></div>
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
