<?php
date_default_timezone_set('America/Santiago');
$date = new DateTime('now');
$date->modify('last day of this month');
$fechaActual = date('Y-m-d');
?>
<link href="<?php echo base_url() ?>assets/dist/css/reportes.css" rel="stylesheet" type="text/css" />
<div class="content-header rep-encabezado">
    <div class="header-icon">
        <i class="pe-7s-box2"></i>
    </div>
    <div class="header-title">
        <h1>Stock</h1>
        <small><a href="<?= html_escape(base_url('index.php/InsumosPorBodega/kardex')) ?>">Kardex de insumos</a></small>
        <ol class="breadcrumb">
            <li><a href="<?php echo base_url() ?>index.php/Dashboard"><i class="pe-7s-home"></i>Reportes</a></li>
            <li class="active">Stock Por Bodega</li>
        </ol>
    </div>
</div> <!-- /.Content Header (Page header) -->


<div class="row">
    <div class="col-xs-12 col-sm-12 col-md-12 m-b-20 rep-mov">
        <!-- Filtros -->
        <div class="t-filtros rep-panel-filtros">
            <div class="col-xs-12 col-sm-6 col-md-3">
                <label>Bodegas

                    <div class="checkbox checkbox-success checkbox-inline">
                        <input type="checkbox" id="ckTodasLasBodegas" value="option1">
                        <label for="ckTodasLasBodegas"> Todas </label>
                    </div>

                </label>
                <select class="form-control" id="cboBodegas" nombre="cboBodegas">
                    <option selected value="">
                    </option>
                </select>
            </div>
            <div class="col-xs-12 col-sm-6 col-md-3">
                <label>Familias
                    <div class="checkbox checkbox-success checkbox-inline">
                        <input type="checkbox" id="ckTodasLasFamilias" value="option1">
                        <label for="ckTodasLasFamilias"> Todas </label>
                    </div>

                </label>
                <select class="form-control" id="cboFamiliasInsumos" nombre="cboFamiliasInsumos">
                    <option selected value="">
                    </option>
                </select>

            </div>
            <div class="col-xs-12 col-sm-6 col-md-2">
                <button id="btnFiltrar" class="btn btn-success btn-rounded w-md m-b-1"><i
                        class="hvr-buzz-out fa fa-search"></i> Consultar</button>
            </div>
        </div>
        <div class="panel-body">
            <!---------------------------------------------TABLAS RESUMEN STOCK POR BODEGA ------------------------------------------------------------>
            <div class="panel panel-success lobidisable">
                <div class="panel-heading">
                    <div class="panel-title">
                        <i class="pe-7s-box2"></i>
                        <h4>Stock Por Bodega</h4>
                    </div>
                </div>
                <div class="table-responsive t-lista-tabla" style="margin-top:10px; padding:5px;">
                    <table id="tableInventarioPorBodega" class="display responsive" style="width: 100%">
                        <thead>
                            <tr>
                                <th class="hidden"></th>
                                <th class="text text-left">Insumo</th>
                                <th class="text text-center">Familia</th>
                                <th class="text text-center">Saldo</th>
                                <th class="text text-center">U. Medida</th>
                                <th class="text text-center">Bodega</th>
                            </tr>
                        </thead>
                        <tfoot>
                            <tr>
                                <th></th>
                                <th></th>
                                <th></th>
                                <th></th>
                                <th></th>
                                <th></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
            <div class="modal fade modal-success" id="modalDetalleInsumos" tabindex="-1" role="dialog">
                <div class="modal-dialog" role="document">
                    <div class="modal-content">
                        <div class="modal-header">
                            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span
                                    aria-hidden="true">&times;</span></button>
                            <h1 class="modal-title">Detalle Stock Insumos</h1>
                        </div>
                        <div class="modal-body">

                            <div class="panel panel-success lobidisable">
                                <div class="panel-heading">
                                    <div class="panel-title">
                                        <i class="pe-7s-news-paper"></i>
                                        <h4>Stock por bodega</h4>
                                    </div>
                                </div>
                                <div class="table-responsive" style="margin-top:10px; padding:5px;">
                                    <table class="table">
                                        <thead>
                                            <tr>
                                                <th class="text text-center">Nombre Insumo</th>
                                                <th class="text text-center">Saldo</th>
                                                <th class="text text-center">Nombre Bodega</th>
                                            </tr>
                                        </thead>
                                        <tbody id="tableDetalleInsumos">

                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <!--	<button type="button" class="btn btn-danger" data-dismiss="modal"><i class="pe-7s-close-circle"></i> Close</button>-->
                            <button type="button" class=" btn btn-labeled btn-danger m-b-5" data-dismiss="modal"><span
                                    class="btn-label">
                                    <i class="pe-7s-close-circle"></i></span> Cerrar</button>
                        </div>
                    </div><!-- /.modal-content -->
                </div><!-- /.modal-dialog -->
            </div><!-- /.modal -->
            <!---------------------------------------------FIN TAB CAJA ACTUAL ------------------------------------------------------------>
        </div>
        <!---------------------------------------------FIN TAB DETALLE ATENCION DE GARZONES  ------------------------------------------------------------>
    </div>
</div>
</div>