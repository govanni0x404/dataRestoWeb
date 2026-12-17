<?php
// v1.108.0: Consultas > Facturación (controllers/FacturacionDocumentos.php)
$hoy = date('d-m-Y');
?>
<link href="<?php echo base_url() ?>assets/dist/css/reportes.css?v=2" rel="stylesheet" type="text/css" />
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
    #tablaFacturacion td:last-child { width: 40px; }
    #tablaFacturacion tbody tr.fd-elegido td { background: #d9edf7 !important; }
    .fd-estado { display: inline-block; padding: 2px 8px; border-radius: 10px; font-size: 12px; white-space: nowrap; }
    .fd-emitido { background: #dff0d8; color: #2b542c; }
    .fd-pendiente { background: #fcf8e3; color: #8a6d3b; }
    .fd-anulado { background: #eee; color: #666; }
    /* v1.108.3: el rango "16-12-2026 - 16-12-2026" se ve completo */
    /* reportes.css arma los filtros en una grilla de columnas de 213 px: el rango "01-11-2026 - 30-11-2026" no cabía y tapaba
       el filtro de al lado. Aquí la columna de la fecha es más ancha (en pantallas chicas, uno bajo otro, como siempre) */
    @media (min-width: 768px) {
        .nav.nav-tabs.rep-panel-filtros.fd-filtros { grid-template-columns: 280px minmax(200px, 260px) max-content; }
    }
    /* v1.108.3: menú ⋮ de cada documento (va en el body para que la tabla no lo corte) */
    .fd-mas { border: 0; background: transparent; padding: 2px 10px; font-size: 18px; line-height: 1; color: #666; border-radius: 4px; }
    .fd-mas:hover, .fd-mas:focus { background: #eee; color: #222; outline: none; }
    #fdMenu { position: absolute; z-index: 1060; min-width: 250px; max-width: 340px; background: #fff; border: 1px solid #ddd; border-radius: 6px;
        box-shadow: 0 6px 18px rgba(0,0,0,.15); padding: 6px 0; display: none; }
    #fdMenu .fd-menu-titulo { padding: 4px 14px 6px; font-size: 12px; color: #777; border-bottom: 1px solid #eee; margin-bottom: 4px; }
    #fdMenu .fd-menu-aviso { padding: 4px 14px 6px; font-size: 12px; color: #8a6d3b; border-bottom: 1px solid #eee; margin-bottom: 4px; }
    #fdMenu button { display: block; width: 100%; text-align: left; border: 0; background: transparent; padding: 7px 14px; font-size: 14px; color: #333; }
    #fdMenu button i { width: 18px; }
    #fdMenu button:hover:not([disabled]) { background: #f3f6f9; }
    #fdMenu button[disabled] { color: #aaa; cursor: not-allowed; }
    #fdMenu button small { display: block; padding-left: 22px; font-size: 11px; color: #999; white-space: normal; }
    #fdMenu .fd-peligro:not([disabled]) { color: #c9302c; }
</style>

<div class="row">
    <div class="col-xs-12 col-sm-12 col-md-12 m-b-20">
        <ul class="nav nav-tabs t-filtros reporte-filtros rep-panel-filtros fd-filtros">
            <div class="col-md-4 col-lg-3 fd-col-fechas">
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
                                <th class="text-center" style="width:40px"><span class="sr-only">Opciones</span></th>
                            </tr>
                        </thead>
                    </table>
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
