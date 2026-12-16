<?php
// v1.108.0: Consultas > Facturación (controllers/FacturacionDocumentos.php)
$hoy = date('d-m-Y');
?>
<link href="<?php echo base_url() ?>assets/dist/css/reportes.css" rel="stylesheet" type="text/css" />
<div class="content-header rep-encabezado">
    <div class="header-icon">
        <i class="pe-7s-note2"></i>
    </div>
    <div class="header-title">
        <h1>Facturación</h1>
        <small>Documentos emitidos: folio 0, reenviar y anular</small>
        <ol class="breadcrumb">
            <li><a href="<?php echo base_url() ?>index.php/Dashboard"><i class="pe-7s-home"></i>Consultas</a></li>
            <li class="active">Facturación</li>
        </ol>
    </div>
</div>

<style>
    #tablaFacturacion tbody tr { cursor: pointer; }
    #tablaFacturacion tbody tr.fd-elegido td { background: #d9edf7 !important; }
    .fd-estado { display: inline-block; padding: 2px 8px; border-radius: 10px; font-size: 12px; white-space: nowrap; }
    .fd-emitido { background: #dff0d8; color: #2b542c; }
    .fd-pendiente { background: #fcf8e3; color: #8a6d3b; }
    .fd-anulado { background: #eee; color: #666; }
    .fd-acciones { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; padding: 12px 15px; border-top: 1px solid #eee; }
    .fd-acciones .btn { min-width: 120px; }
    #fdElegido { flex: 1 1 100%; color: #555; }
    #fdMotivoNo { flex: 1 1 100%; font-size: 12px; }
</style>

<div class="row">
    <div class="col-xs-12 col-sm-12 col-md-12 m-b-20">
        <ul class="nav nav-tabs t-filtros reporte-filtros rep-panel-filtros">
            <div class="col-md-3">
                <br>
                <label for="fdFechas">Rango de fechas</label>
                <div class="input-prepend input-group">
                    <span class="add-on input-group-addon"><i class="fa fa-calendar"></i></span>
                    <input type="text" id="fdFechas" class="form-control" value="<?php echo $hoy; ?> - <?php echo $hoy; ?>" />
                </div>
            </div>
            <div class="col-md-3">
                <br>
                <label for="fdTipo">Tipo de documento</label>
                <select class="form-control" id="fdTipo">
                    <option value="0">Todos</option>
                </select>
            </div>
            <div class="col-md-3">
                <br><br>
                <button id="fdConsultar" class="btn btn-success btn-rounded w-md m-b-1 reporte-buscar" title="Aplicar filtros"><i class="fa fa-search"></i> Consultar</button>
            </div>
        </ul>
        <div class="panel-body reporte-sin-marco">
            <div class="panel panel-success lobidisable">
                <div class="panel-heading">
                    <div class="panel-title">
                        <i class="pe-7s-note2"></i>
                        <h4>Documentos</h4>
                    </div>
                </div>
                <div class="table-responsive reporte-tabla">
                    <table id="tablaFacturacion" class="display responsive" style="width: 100%">
                        <thead>
                            <tr>
                                <th>Documento</th>
                                <th class="text-center">Folio</th>
                                <th class="text-center">Fecha</th>
                                <th>Tipo de documento</th>
                                <th class="text-center">Estado</th>
                            </tr>
                        </thead>
                    </table>
                </div>
                <!-- Acciones sobre el documento elegido (clic en una fila) -->
                <div class="fd-acciones">
                    <div id="fdElegido"><i class="fa fa-hand-pointer-o"></i> Haz clic en un documento de la lista para elegirlo.</div>
                    <button type="button" class="btn btn-warning" id="fdFolio0" disabled title="Lo deja sin folio para reenviarlo y que tome uno nuevo"><i class="fa fa-eraser"></i> Folio 0</button>
                    <button type="button" class="btn btn-info" id="fdReenviar" disabled title="Lo vuelve a mandar al SII"><i class="fa fa-refresh"></i> Reenviar</button>
                    <button type="button" class="btn btn-danger" id="fdAnular" disabled title="Anula la venta (igual que en la Caja)"><i class="fa fa-ban"></i> Anular</button>
                    <div id="fdMotivoNo" class="text-muted"></div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Clave de administrador para anular (cuando Configuraciones la pide) -->
<div class="modal fade" id="fdModalAutorizacion" tabindex="-1" role="dialog">
    <div class="modal-dialog modal-sm" role="document">
        <form class="modal-content" id="fdFrmAutorizacion" autocomplete="off">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title"><i class="fa fa-lock"></i> Autorización</h4>
            </div>
            <div class="modal-body">
                <p>Anular un documento requiere la clave de un administrador.</p>
                <p class="text-danger" id="fdAutError" style="display:none"></p>
                <label for="fdAutorizador">Administrador</label>
                <select class="form-control" id="fdAutorizador"></select>
                <label for="fdClaveAdmin" style="margin-top:8px">Clave</label>
                <input type="password" class="form-control" id="fdClaveAdmin" autocomplete="new-password">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary">Autorizar</button>
            </div>
        </form>
    </div>
</div>
</div>
</div>
