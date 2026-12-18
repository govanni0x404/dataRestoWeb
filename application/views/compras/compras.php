<?php
date_default_timezone_set('America/Santiago');
$date = new DateTime('now');
$date->modify('last day of this month');
$fechaActual = date('Y-m-d');
?>
<!-- v1.115.3 (pedido del usuario: "elimina ese espacio"): sin la clase container de Bootstrap (1170 px fijos y centrados), Compras usa todo el ancho como las demás pantallas -->
<div class="compras-page">
    <div class="content-header">
    <div class="header-icon">
        <i class="pe-7s-cart"></i>
    </div>
    <div class="header-title">
        <h1>Compras</h1>
        <small id="caja"></small>
        <ol class="breadcrumb">
            <li><a href="<?php echo base_url() ?>index.php/Dashboard"><i class="pe-7s-home"></i>Inicio</a></li>
            <li class="active">Ingresos De Compras</li>
        </ol>
    </div>
</div>


<div class="container-padding">
    <input type="number" class="form-control" style="display: none;" name="id_rol" id="id_rol" value="0" min="0"
        oninput="validity.valid||(value='');">

    <div class="row">
        <div class="col-xs-12 col-sm-12 col-md-12 m-b-20">
            <div class="panel panel-bd">
                <div class="panel-heading">
                    <div class="panel-title">
                        <h4><i class="fa fa-file-text-o"></i> Datos de la Compra</h4>
                    </div>
                </div>
                <div class="panel-body">
                    <!-- v1.116.1 (pedido del usuario: "que todo quede en una sola línea, el folio más pequeño"): Proveedor, Documento,
                         Folio, Fecha y Bodega en una fila (en pantallas chicas, uno bajo otro) -->
                    <fieldset class="compras-cabecera">
                        <div class="col-md-3 c-proveedor">
                            <!-- v1.113.0 (pedido del usuario): "Nuevo" como botón al lado de la etiqueta -->
                            <div class="compras-label-fila">
                                <label for="cboProveedorCompra">Proveedor</label>
                                <button type="button" class="compras-nuevo" onclick="AbrirModalNuevoProveedor()" title="Crear un proveedor nuevo"><i class="fa fa-plus"></i> Nuevo</button>
                            </div>
                            <select id="cboProveedorCompra" nombre="cboProveedorCompra" class="form-control input-sm"
                            style="width:100%" requerido="si"></select>
                        </div>

                        <div class="col-md-3 c-documento">
                            <label for="cboDocumentoCompra">Documento Compra</label>
                            <select id="cboDocumentoCompra" nombre="cboDocumentoCompra" class="form-control input-sm"
                                style="width:100%" requerido="si"></select>
                        </div>

                        <div class="col-md-3 c-folio">
                            <!-- v1.116.1 (pedido del usuario: "qué pasa si me equivoqué de folio"): al validar la compra la cabecera se
                                 bloquea; Cambiar la desbloquea para corregirla y se vuelve a validar -->
                            <div class="compras-label-fila">
                                <label for="FolioDocumento">Folio</label>
                                <button type="button" class="compras-nuevo" id="btnCambiarCabecera" style="display:none" onclick="cambiarCabeceraCompra()" title="Desbloquear proveedor, documento, folio y fecha para corregirlos"><i class="fa fa-pencil"></i> Cambiar</button>
                            </div>
                            <input min="0" type="number" class="form-control input-sm input-sm" maxlength='28'
                                onkeypress="return sololetrasyNumeros(event)" onpaste="return false;" ondrop="return false;"
                                autocomplete="off" name="FolioDocumento" id="FolioDocumento" requerido="si" value=""
                                placeholder="N° folio" />
                        </div>

                        <div class="col-md-3 c-fecha">
                            <label for="FechaCompra">Fecha Compra</label>
                            <input type="text" id="FechaCompra" class="form-control input-sm"
                                value="<?php echo date('d-m-Y'); ?>" />
                        </div>
                    <?php if (!empty($bodegasCompra)) : /* 05-12-2026 (multisucursal): bodega donde entra la compra */ ?>
                        <div class="col-md-3 c-bodega">
                            <label for="cboBodegaCompra">Bodega <small class="text-muted"><?php echo htmlspecialchars((string)($sucursalCompra ?? ''), ENT_QUOTES, 'UTF-8'); ?></small></label>
                            <select id="cboBodegaCompra" class="form-control input-sm" style="width:100%">
                                <?php foreach ($bodegasCompra as $b) : ?>
                                    <option value="<?php echo (int)$b['id_bodega']; ?>"<?php echo (int)$b['id_bodega'] === (int)$idBodegaCompra ? ' selected' : ''; ?>><?php echo htmlspecialchars($b['nombre_bodega'] . ((int)$b['s'] === 0 ? ' (central)' : ''), ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    </fieldset>
                </div>
            </div>

            <div class="panel panel-bd">
                <div class="panel-heading">
                    <!-- v1.119.0 (pedido del usuario: "que el usuario decida con qué valores ingresar la compra"): Con IVA o Netos.
                         Por defecto, lo de Configuraciones > Valores por defecto > Compras. Cada línea recuerda con qué se ingresó. -->
                    <div class="panel-title compras-titulo-valores">
                        <h4><i class="fa fa-plus-square-o"></i> Detalle de Productos</h4>
                        <div class="compras-valores">
                            <span>Valores</span>
                            <div class="compras-valores-opciones" role="radiogroup" aria-label="Valores de la compra">
                                <button type="button" role="radio" data-valores="bruto" title="El valor que se paga, con IVA e impuestos adicionales">Con IVA</button>
                                <button type="button" role="radio" data-valores="neto" title="El valor sin IVA, como sale en la factura. Se le suma el IVA y el impuesto adicional de cada insumo">Netos (sin IVA)</button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="panel-body">
                    <!-- v1.116.0 (pedido del usuario: "añade la unidad del insumo, con diseño igual"): la unidad en su propio campo
                         al lado del producto, con el diseño común (.campo-unidad en tema-f.css) -->
                    <fieldset class="compras-detalle">
                        <div class="col-md-4 c-producto">
                            <label for="cboProductosCompra">Producto</label>
                            <!-- <sup><a onclick="AbrirModalNuevoInsumo()">Nuevo</a></sup> -->
                            <select id="cboProductosCompra" nombre="cboProductosCompra"
                                class="form-control input-sm" style="width:100%" requerido="si"></select>
                        </div>

                        <div class="col-md-2 campo-unidad c-unidad">
                            <label>Unidad</label>
                            <div class="campo-unidad-caja" title="Unidad de medida del insumo">
                                <i class="fa fa-balance-scale"></i><span id="spanUnidadCantidad" data-vacio="Elige un producto"></span>
                            </div>
                        </div>

                        <div class="col-md-2">
                            <label for="CantidadComprada">Cantidad</label>
                            <input min="0" type="number" class="form-control input-sm" maxlength='28'
                                onpaste="return false;" ondrop="return false;" autocomplete="off" 
                                name="CantidadComprada" id="CantidadComprada" requerido="si" value="" />
                        </div>
                        
                        <div class="col-md-2">
                            <label for="BrutoUnitario" id="lblUnitarioCompra">Bruto Unitario</label>
                            <input min="0" type="number" class="form-control input-sm input-sm" maxlength='28'
                                onpaste="return false;" ondrop="return false;" autocomplete="off" 
                                name="BrutoUnitario" id="BrutoUnitario" requerido="si" value="" />
                        </div>

                        <div class="col-md-2">
                            <label for="TotalBruto" id="lblTotalCompraLinea">Total Bruto</label>
                            <input min="0" type="number" class="form-control input-sm input-sm" maxlength='28'
                                onpaste="return false;" ondrop="return false;" autocomplete="off" 
                                name="TotalBruto" id="TotalBruto" requerido="si" value="" />
                        </div>

                        <div class="col-md-2 c-agregar">
                            <label style="visibility: hidden;">Acción</label>
                            <button id="btnAgregarALista" type="button"
                                class="btn btn-primary btn-block"><i class=""></i> Agregar</button>
                        </div>
                    </fieldset>
                    <p class="compras-aviso-neto" id="avisoNetoCompra" style="display:none"></p>
                </div>
            </div>

            <div class="panel panel-bd">
                <div class="panel-heading">
                    <div class="panel-title">
                        <h4><i class="fa fa-shopping-cart"></i> Lista de Productos</h4>
                    </div>
                </div>
                <div class="panel-body">
                    <div class="table-responsive">
                        <table id="tableCompra" class="table table-hover table-bordered">
                            <thead class="btn-success">
                                <tr>
                                    <th style='display:none;' scope="col">id producto</th>
                                    <th style="width:32%" class="text-center" scope="col">Producto</th>
                                    <th style="width:13%" class="text-center" scope="col">Cantidad</th>
                                    <th style="width:15%" class="text-center" scope="col">Valor/Un</th>
                                    <th style="width:15%" class="text-center" scope="col">Total Neto</th>
                                    <th style="width:15%" class="text-center" scope="col">Total con IVA</th>
                                    <th style="width:10%" scope="col" class="text-center">Quitar</th>
                                </tr>
                            </thead>
                            <tbody id="detalleCompra">
                            </tbody>
                        </table>
                    </div>

                    <!-- v1.113.0 (pedido del usuario): total y botón en una sola barra al pie -->
                    <div class="compras-pie">
                        <!-- v1.119.0: neto e impuestos de la compra, para compararlos con la factura -->
                        <div class="compras-pie-desglose">
                            <div><span>Neto</span><b id="txtNetoCompra">$0</b></div>
                            <div><span>Impuestos</span><b id="txtImpuestosCompra">$0</b></div>
                        </div>
                        <div class="compras-pie-total">
                            <span class="compras-pie-icono"><i class="fa fa-shopping-cart"></i></span>
                            <div>
                                <label class="control-label" for="txtTotalCompra">Total compra</label>
                                <div class="compras-pie-monto"><span>$</span><input type="text" disabled
                                    class="form-control input-sm"
                                    name="txtTotalCompra" id="txtTotalCompra"
                                    requerido="no" value="0"></div>
                            </div>
                        </div>
                        <button id="GrabaIngresoDeCompra"
                            type="button"
                            class="btn btn-primary btn-lg compras-pie-btn">
                            <i class="fa fa-check"></i> Ingresar compra
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
</div>

<style>
    /* Filas de campos flexibles: inputs alineados abajo aunque las etiquetas tengan distinto largo */
    .compras-page .panel-body > fieldset { display: flex; flex-wrap: wrap; align-items: flex-end; margin: 0 -15px; min-width: 0; }
    .compras-page .panel-body > fieldset > [class*="col-"] { float: none; margin-bottom: 10px; }
    @media (max-width: 991px) { .compras-page .panel-body > fieldset > [class*="col-md-"] { width: 100%; } }
    /* v1.116.0: Producto, Unidad, Cantidad, Bruto unitario, Total bruto y Agregar en una fila pareja */
    @media (min-width: 992px) {
        /* v1.116.1: la cabecera en una fila, con el folio más angosto */
        .compras-page .compras-cabecera > [class*="col-md-"] { width: auto; flex: 1 1 0; min-width: 0; }
        .compras-page .compras-cabecera > .c-proveedor { flex: 1.6 1 0; }
        .compras-page .compras-cabecera > .c-documento { flex: 1.5 1 0; }
        .compras-page .compras-cabecera > .c-folio { flex: 0.8 1 0; }
        .compras-page .compras-cabecera > .c-fecha { flex: 0.85 1 0; }
        .compras-page .compras-cabecera > .c-bodega { flex: 1.3 1 0; }
        .compras-page .compras-detalle > [class*="col-md-"] { width: auto; flex: 1 1 0; min-width: 0; }
        .compras-page .compras-detalle > .c-producto { flex: 2.2 1 0; }
        .compras-page .compras-detalle > .c-unidad { flex: 1.1 1 0; }
        .compras-page .compras-detalle > .c-agregar { flex: 0 0 150px; }
    }
    .compras-page .compras-detalle .campo-unidad-caja { height: 36px; }
    .compras-page .panel-body label { font-size: 12px; text-transform: uppercase; letter-spacing: .3px; color: var(--t-texto-suave); font-weight: 700; margin-bottom: 5px; }
    .compras-page .panel-body sup a { cursor: pointer; font-weight: 600; text-transform: none; margin-left: 4px; }
    /* v1.113.0: etiqueta con botón "Nuevo" a la derecha */
    .compras-page .compras-label-fila { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 5px; }
    .compras-page .compras-label-fila label { margin: 0; }
    .compras-page .compras-nuevo { border: 0; background: transparent; padding: 0 2px; font-size: 12px; font-weight: 700; color: var(--t-primario, #15803D); cursor: pointer; }
    .compras-page .compras-nuevo:hover, .compras-page .compras-nuevo:focus { text-decoration: underline; outline: none; }
    /* v1.113.0: la unidad al lado de "Cantidad" */
    .compras-page .compras-unidad { padding: 1px 8px; border-radius: 999px; background: var(--t-primario-suave, #EAF6EE); color: var(--t-primario, #15803D);
        font-size: 11px; font-weight: 700; letter-spacing: .3px; white-space: nowrap; }
    .compras-page .compras-unidad:empty { display: none; }
    /* v1.113.0: barra del total y el botón */
    .compras-page .compras-pie { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-top: 18px; padding: 14px 18px;
        border-radius: var(--t-radio, 12px); background: var(--t-primario-suave, #EAF6EE); border: 1px solid var(--t-primario-borde, #BFE3CB); }
    .compras-page .compras-pie-total { display: flex; align-items: center; gap: 14px; }
    .compras-page .compras-pie-icono { width: 46px; height: 46px; border-radius: 50%; display: flex; align-items: center; justify-content: center; background: #fff; color: var(--t-primario, #15803D); font-size: 19px; box-shadow: 0 1px 3px rgba(0,0,0,.08); }
    .compras-page .compras-pie-total .control-label { display: block; margin: 0; font-size: 12px; text-transform: uppercase; letter-spacing: .3px; color: var(--t-primario, #15803D); }
    .compras-page .compras-pie-monto { display: flex; align-items: baseline; gap: 2px; color: var(--t-primario, #15803D); font-size: 26px; font-weight: 800; line-height: 1.1; }
    .compras-page .compras-pie-monto #txtTotalCompra { width: 220px; height: auto; padding: 0; border: 0; background: transparent; box-shadow: none; font-size: 26px; font-weight: 800; color: var(--t-primario, #15803D); }
    .compras-page .compras-pie-btn { min-width: 220px; font-weight: 700; }
    /* v1.119.0: selector Con IVA / Netos, aviso de impuestos y desglose del pie */
    .compras-page .compras-titulo-valores { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
    .compras-page .compras-valores { display: flex; align-items: center; gap: 8px; }
    .compras-page .compras-valores > span { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .3px; color: var(--t-texto-suave); }
    .compras-page .compras-valores-opciones { display: inline-flex; border: 1px solid var(--t-borde, #D1D5DB); border-radius: 999px; padding: 2px; background: var(--t-fondo-alt, #F3F4F6); }
    .compras-page .compras-valores-opciones button { border: 0; background: transparent; padding: 5px 14px; border-radius: 999px; font-size: 13px; font-weight: 700; color: var(--t-texto-suave); cursor: pointer; }
    .compras-page .compras-valores-opciones button.activo { background: var(--t-primario, #15803D); color: #fff; box-shadow: 0 1px 2px rgba(0,0,0,.12); }
    .compras-page .compras-aviso-neto { margin: 2px 0 0; font-size: 13px; color: var(--t-texto-suave); }
    .compras-page .compras-aviso-neto i { color: var(--t-primario, #15803D); margin-right: 4px; }
    .compras-page .compras-tag-neto { margin-left: 6px; padding: 0 6px; border-radius: 999px; background: var(--t-fondo-alt, #F3F4F6); font-size: 11px; font-weight: 700; color: var(--t-texto-suave); }
    .compras-page .compras-pie-desglose { display: flex; gap: 22px; padding-right: 22px; border-right: 1px solid var(--t-primario-borde, #BFE3CB); }
    .compras-page .compras-pie-desglose div { display: flex; flex-direction: column; }
    .compras-page .compras-pie-desglose span { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .3px; color: var(--t-primario, #15803D); }
    .compras-page .compras-pie-desglose b { font-size: 18px; color: var(--t-texto, #111827); }
    .compras-page .compras-pie-total { margin-right: auto; }
    @media (max-width: 767px) { .compras-page .compras-pie-desglose { border-right: 0; padding-right: 0; } }
    @media (max-width: 767px) { .compras-page .compras-pie-btn { width: 100%; } }
    .compras-page .form-control.input-sm { height: 38px; font-size: 14px; }
    .compras-page #btnAgregarALista { height: 38px; }
    .compras-page .panel-heading h4 i { color: var(--t-primario); margin-right: 4px; }
    .compras-page #tableCompra { margin-bottom: 0; }
    .compras-page #tableCompra > thead > tr > th { background: var(--t-fondo-alt) !important; color: var(--t-texto) !important; border-color: var(--t-borde-suave) !important; }

    /* Total de la compra como indicador destacado */
    .compras-page .compras-total-row { margin: 16px 0 0 auto; max-width: 360px; background: var(--t-primario-suave); border: 1px solid var(--t-primario-borde);
        border-radius: var(--t-radio); padding: 10px 14px; }
    .compras-page .compras-total-row__label .control-label { margin: 0; font-size: 12px; text-transform: uppercase; letter-spacing: .3px; color: var(--t-primario); }
    .compras-page .compras-total-row__input { flex: 1 1 auto; }
    .compras-page .compras-total-row .input-group-addon { background: transparent; border: 0; font-size: 20px; font-weight: 800; color: var(--t-primario); padding-right: 4px; }
    .compras-page #txtTotalCompra { background: transparent; border: 0; box-shadow: none; font-size: 24px; font-weight: 800; color: var(--t-primario); height: 40px; padding-left: 0; }
    .compras-page .compras-acciones { margin: 16px 0 0; }
    @media (max-width: 767px) {
        .compras-page .compras-total-row { max-width: none; }
        .compras-page .compras-acciones .btn { width: 100%; }
    }

    .compras-total-row {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        align-items: center;
    }

    .compras-total-row__spacer {
        display: none;
    }

    .compras-total-row__label {
        margin-right: 10px;
    }

    .compras-total-row__label,
    .compras-total-row__input {
        width: auto;
    }

    @media (max-width: 991px) {
        .compras-page .panel-body fieldset > [class*="col-"] {
            margin-bottom: 12px;
        }
    }

    @media (max-width: 767px) {
        .compras-total-row {
            justify-content: space-between;
        }

        .compras-total-row__input {
            flex: 1 1 auto;
            min-width: 140px;
        }
    }
</style>

