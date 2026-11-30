<div class="content-header">
    <div class="header-icon">
        <i class="pe-7s-box2"></i>
    </div>
    <div class="header-title">
        <h1>Inventario</h1>
        <ol class="breadcrumb">
            <li><a href="<?php echo base_url() ?>index.php/Dashboard"><i class="pe-7s-home"></i>Inicio</a></li>
            <li class="active">Inventario</li>
        </ol>
    </div>
</div>

<div class="container-padding inv-vista">
    <div class="panel panel-success">
        <div class="panel-heading inv-cabecera">
            <div class="panel-title">
                <i class="pe-7s-box2"></i>
                <h4>Gestión de Inventarios</h4>
            </div>
            <div class="inv-botones">
                <a class="btn btn-primary" id="btnNuevoInventario" href="<?php echo base_url() ?>index.php/Inventario/nuevo"><i class="fa fa-plus"></i> Nuevo inventario</a>
                <button type="button" class="btn btn-danger" id="invStockCero"><i class="fa fa-ban"></i> Poner stock en 0</button>
            </div>
        </div>

        <div class="panel-body">
            <div class="row m-b-20">
                <div class="col-xs-12 col-sm-4 col-md-3">
                    <label class="inv-etiqueta" for="selectBodega">Bodega</label>
                    <select class="form-control" id="selectBodega">
                        <?php if (isset($bodegas)) : ?>
                            <?php foreach ($bodegas as $b) : ?>
                                <option value="<?= (int)$b->id_bodega ?>"><?= html_escape($b->nombre_bodega) ?></option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
            </div>
            <div class="row inv-distribucion">
                <!-- TABLA IZQUIERDA - INVENTARIOS REALIZADOS -->
                <div class="col-xs-12 col-md-4 col-lg-3">
                    <div class="inv-caja">
                    <div class="inv-caja-titulo">
                        <i class="fa fa-history"></i> Inventarios realizados
                    </div>
                    <div class="inv-scroll" data-tabla-scroll="Inventarios realizados">
                        <table class="table table-hover table-bordered table-condensed" style="margin-bottom: 0;">
                            <thead>
                                <tr>
                                    <th class="text-center" style="width: 50px;">N. Inventario</th>
                                    <th>Fecha/Hora</th>
                                    <th>Usuario</th>
                                </tr>
                            </thead>
                            <tbody id="tbodyInventarios">
                                <!-- <?php if(isset($inventarios) && count($inventarios) > 0): ?>
                                    <?php foreach ($inventarios as $inv): ?>
                                    <tr class="inventario-row" 
                                        data-id="<?= $inv->id_inventario ?>"
                                        style="cursor: pointer;">
                                        <td class="text-center"><?= $inv->id_inventario ?></td>
                                        <td style="font-size: 11px;"><?= date('d/m/Y H:i:s', strtotime($inv->fecha_movimiento)) ?></td>
                                        <td style="font-size: 11px;"><?= strtoupper($inv->usuario) ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="3" class="text-center">
                                            <em>No hay inventarios registrados</em>
                                        </td>
                                    </tr>
                                <?php endif; ?> -->
                                <tr>
                                    <td colspan="3" class="text-center">
                                        <em>Cargando Inventarios</em>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    </div>
                </div>

                <!-- TABLA DERECHA - DETALLE -->
                <div class="col-xs-12 col-md-8 col-lg-9">
                    <div class="inv-caja">
                    <div class="inv-caja-titulo inv-caja-titulo-flex">
                        <span><i class="fa fa-list-ul"></i> Detalle</span>
                        <!-- Checkbox Solo Diferencias -->
                        <label class="inv-check">
                            <input type="checkbox" id="chkSoloDiferencias"> 
                            Sólo ver con diferencias
                        </label>
                    </div>

                    <!-- Tabla de detalle -->
                    <div class="inv-scroll" data-tabla-scroll="Detalle del inventario">
                        <table class="table table-striped table-bordered table-condensed" 
                               id="tablaDetalle" 
                               style="margin-bottom: 0; font-size: 11px;">
                            <thead>
                                <tr>
                                    <th style="vertical-align: middle;">Producto</th>
                                    <!-- <th class="text-center" style="width: 80px; vertical-align: middle;">Un. Med.</th> -->
                                    <th class="text-right" style="width: 80px; vertical-align: middle;">Actual</th>
                                    <th class="text-right" style="width: 80px; vertical-align: middle;">Nuevo</th>
                                    <th class="text-right" style="width: 80px; vertical-align: middle;">Diferencias</th>
                                    <th class="text-right" style="width: 100px; vertical-align: middle;">Costo UN.</th>
                                    <th class="text-right" style="width: 100px; vertical-align: middle;">Dif. Costo</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td colspan="6" class="text-center" style="padding: 40px;">
                                        <em class="text-muted">
                                            Seleccione un inventario de la lista para ver el detalle
                                        </em>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Barra de búsqueda y total -->
                    <div class="inv-pie">
                        <div class="row">
                            <div class="col-xs-12 col-sm-7 col-md-5">
                                <label class="inv-etiqueta" for="txtBuscarInsumo">Nombre insumo</label>
                                <div class="input-group input-group-sm">
                                    <input type="text" class="form-control" 
                                           id="txtBuscarInsumo" 
                                           placeholder="Buscar...">
                                    <span class="input-group-addon" aria-hidden="true">
                                        <i class="fa fa-search"></i>
                                    </span>
                                </div>
                            </div>
                            <!-- <div class="col-md-1">
                                <label style="margin-bottom: 5px; font-size: 11px;">&nbsp;</label>
                                <button class="btn btn-sm btn-danger btn-block" id="btnEliminar">
                                    <i class=""></i> Eliminar
                                </button>
                            </div> -->
                            <div class="col-xs-12 col-sm-5 col-md-4 text-right">
                                <div class="inv-total">
                                    <small>Total Dif. Costo</small>
                                    <strong id="totalDifCosto">0</strong>
                                </div>
                            </div>
                        </div>
                    </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>


    /* Botones en la esquina de la cabecera */
    .inv-vista .inv-cabecera { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; }
    .inv-vista .inv-cabecera .panel-title { display: flex; align-items: center; margin: 0; }
    .inv-vista .inv-botones { display: flex; gap: 8px; flex-wrap: wrap; }
    .inv-vista .inv-botones .btn { font-weight: 600; }
    .inv-vista .inv-botones .btn i { color: inherit; margin-right: 4px; }
    @media (max-width: 480px) { .inv-vista .inv-botones, .inv-vista .inv-botones .btn { width: 100%; } }

    /* Inventario: dos tarjetas (historial y detalle) con cabecera suave y pie con búsqueda + total */
    .inv-vista .inv-caja { border: 1px solid var(--t-borde); border-radius: var(--t-radio); background: var(--t-superficie, #fff); overflow: hidden; margin-bottom: 14px; }
    .inv-vista .inv-caja-titulo { background: var(--t-fondo-alt); border-bottom: 1px solid var(--t-borde-suave); padding: 10px 14px;
        font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .4px; color: var(--t-texto-suave); }
    .inv-vista .inv-caja-titulo i { color: var(--t-enlace, var(--t-primario)); margin-right: 4px; }
    .inv-vista .inv-caja-titulo-flex { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 6px 12px; }
    .inv-vista .inv-check { margin: 0; font-weight: 600; text-transform: none; letter-spacing: 0; color: var(--t-texto); font-size: 13px; cursor: pointer; }
    .inv-vista .inv-check input { margin: 0 4px 0 0; vertical-align: -2px; }
    .inv-vista .inv-scroll { max-height: 450px; overflow: auto; }
    .inv-vista .inv-scroll .table { margin-bottom: 0; border: 0; }
    .inv-vista .inv-scroll .table > thead > tr > th { position: sticky; top: 0; z-index: 1; background: var(--t-fondo-alt) !important; color: var(--t-texto) !important; }
    .inv-vista #tablaDetalle { min-width: 530px; font-size: 12px; }
    .inv-vista #tablaDetalle th:first-child, .inv-vista #tablaDetalle td:first-child:not([colspan]) {
        min-width: 120px; overflow-wrap: anywhere;
    }
    .inv-vista #tablaDetalle td.text-right { white-space: nowrap; }
    @media (max-width: 991px) {
        .inv-vista .inv-distribucion .inv-scroll { max-height: min(40vh, 320px); }
    }
    .inv-vista .inv-pie { border-top: 1px solid var(--t-borde-suave); padding: 12px 14px; }
    .inv-vista .inv-pie > .row { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; row-gap: 10px; }
    .inv-vista .inv-etiqueta { font-size: 12px; text-transform: uppercase; letter-spacing: .3px; color: var(--t-texto-suave); font-weight: 700; margin-bottom: 5px; }
    .inv-vista .inv-total { display: inline-block; min-width: 150px; padding: 8px 14px;
        background: var(--t-fondo-alt); border: 1px solid var(--t-borde); border-radius: var(--t-radio-sm); }
    .inv-vista .inv-total small { color: var(--t-texto-suave); }
    .inv-vista .inv-total strong { display: block; color: var(--t-texto-fuerte); font-size: 22px; line-height: 1.2; font-variant-numeric: tabular-nums; }
    @media (max-width: 767px) {
        .inv-vista #tablaDetalle:has(tbody > tr:only-child > td[colspan]) { min-width: 0; }
        .inv-vista .inv-scroll > table:has(tbody > tr:only-child > td[colspan]) > thead { display: none; }
        .inv-vista .inv-total { display: block; text-align: left; }
    }
    .inventario-row { cursor: pointer; }
    .inventario-row:hover {
        background-color: var(--t-primario-suave) !important;
    }
    
    .inv-vista #tbodyInventarios .inventario-row.selected > td {
        background-color: var(--t-primario);
        color: #fff;
        font-weight: bold;
    }

    .table-condensed > thead > tr > th,
    .table-condensed > tbody > tr > th,
    .table-condensed > tfoot > tr > th,
    .table-condensed > thead > tr > td,
    .table-condensed > tbody > tr > td,
    .table-condensed > tfoot > tr > td {
        padding: 4px;
    }

    .text-right {
        text-align: right !important;
    }

    .text-center {
        text-align: center !important;
    }

    .m-b-20 {
        margin-bottom: 20px;
    }

    .inv-vista #tablaDetalle .diferencia-positiva { --inv-fondo-fila: var(--t-primario-suave, #EEF3E4); }
    .inv-vista #tablaDetalle .diferencia-negativa { --inv-fondo-fila: var(--t-aviso-fondo, #FFF4DF); }
    .inv-vista #tablaDetalle .sin-diferencia { --inv-fondo-fila: var(--t-superficie, #fff); }
    .inv-vista #tablaDetalle tbody tr > td {
        background-color: var(--inv-fondo-fila, transparent);
    }
</style>
