<style>
    /* Mantenedores: listado con acción en la cabecera, tabla limpia y formulario del modal ordenado (solo estilos) */
    .t-lista-contenedor { padding: 0 !important; }
    .t-lista > .panel-heading { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; }
    .t-lista > .panel-heading .panel-title { display: flex; align-items: center; margin: 0; }
    .t-lista > .panel-heading .t-acciones { margin: 0; }
    .t-lista .t-acciones .btn i { color: inherit; margin-right: 4px; }
    .t-lista-ayuda { margin: 0; padding: 12px 18px 0; font-size: 13px; color: var(--t-texto-tenue); }
    .t-lista-ayuda i { margin-right: 4px; }
    .t-lista-tabla { padding: 12px 18px 18px; margin: 0; border: 0; }
    .t-lista-tabla table.dataTable tbody tr { cursor: pointer; }
    @media (max-width: 480px) {
        .t-lista > .panel-heading .t-acciones, .t-lista > .panel-heading .t-acciones .btn { width: 100%; }
        .t-lista-tabla { padding: 10px; }
    }

    .t-form-modal .h-panel > ul.nav { display: none; }
    .t-form-modal fieldset { margin: 0 -8px; }
    .t-form-modal fieldset::after { content: ""; display: table; clear: both; }
    .t-form-modal fieldset > [class*="col-"] { padding: 0 8px; margin-bottom: 14px; }
    .t-form-modal fieldset label { font-size: 12px; color: var(--t-texto-suave); text-transform: uppercase; letter-spacing: .3px; margin-bottom: 5px; }
    .t-form-modal .btn-group { display: block; }
    .t-form-modal .checkbox { display: flex; align-items: center; min-height: 40px; margin: 0; padding: 8px 12px 8px 34px;
        border: 1px solid var(--t-borde); border-radius: var(--t-radio-sm); background: var(--t-fondo-alt); }
    .t-form-modal .checkbox br { display: none; }
    .t-form-modal .checkbox label { margin: 0; font-size: 13px; font-weight: 600; color: var(--t-texto); text-transform: none; letter-spacing: 0; }
    .t-form-modal .t-card-titulo { padding-top: 12px; border-top: 1px solid var(--t-borde-suave); }
    .t-form-modal .t-card-titulo:first-child { padding-top: 0; border-top: 0; }
    /* v1.116.0 (pedido del usuario: "modifica y ordena el diseño"): ventana del destino en 3 recuadros y opciones como interruptores */
    #ModalNuevoDestinoDeImpresion .modal-dialog { width: 760px; max-width: calc(100vw - 24px); }
    #ModalNuevoDestinoDeImpresion .di-seccion { padding: 14px 14px 2px; margin-bottom: 12px; border: 1px solid var(--t-borde); border-radius: 10px; background: #fff; }
    #ModalNuevoDestinoDeImpresion .di-titulo { margin: 0 0 10px; font-size: 12.5px; font-weight: 700; color: var(--t-texto-fuerte); text-transform: uppercase; letter-spacing: .3px; }
    #ModalNuevoDestinoDeImpresion .di-titulo i { margin-right: 6px; color: var(--t-primario); }
    #ModalNuevoDestinoDeImpresion .di-ayuda { display: block; margin-top: 5px; font-size: 11.5px; line-height: 1.45; color: var(--t-texto-tenue); }
    #ModalNuevoDestinoDeImpresion .di-opcional { font-weight: 400; text-transform: none; letter-spacing: 0; color: var(--t-texto-tenue); }
    #ModalNuevoDestinoDeImpresion .di-opciones { grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); margin-bottom: 12px; }
    #ModalNuevoDestinoDeImpresion .di-opciones label.op-switch { padding: 10px 12px; }
    #ModalNuevoDestinoDeImpresion .di-opciones .op-switch-texto b { font-size: 13px; }
    #ModalNuevoDestinoDeImpresion label.op-switch:has(input:disabled) { opacity: .55; cursor: not-allowed; }
    #ModalNuevoDestinoDeImpresion .modal-body { background: var(--t-fondo-alt); }
    .t-form-modal .modal-footer .btn i { margin-right: 4px; }
</style>
<div class="content-header">
  <div class="header-icon">
    <i class="pe-7s-print"></i>
  </div>
  <div class="header-title">
    <h1>Destino De Impresion</h1>
    <small id="caja"></small>
    <ol class="breadcrumb">
      <li><a href="<?php echo base_url() ?>index.php/Dashboard"><i class="pe-7s-home"></i>Mantencion</a></li>
      <li class="active">Destino De Impresion</li>
    </ol>
  </div>
</div>


<div class="container-padding">
  <input type="number" class="form-control" style="display: none;" name="id_rol" id="id_rol" value="0" min="0" oninput="validity.valid||(value='');">

  <div class="row">
    <div class="col-xs-12 col-sm-12 col-md-12 m-b-20">
      <div class="panel-body t-lista-contenedor">

        <div class="panel panel-success lobidisable t-lista">
          <div class="panel-heading">
            <div class="panel-title">
              <i class="pe-7s-print"></i>
              <h4>Listado De Destino De Impresion</h4>
            </div>
            <div class="t-acciones">
                <!-- 14-11-2026: instalador del agente de impresión local (puerto 5050) para el equipo de la caja del cliente.
                     17-11-2026: es el único que se usa; se quitaron "Agente de impresión (Windows)" y el acceso directo .bat -->
                <!-- v1.60.2: el servicio de impresión 3.0 se descarga en .zip (la carpeta completa: el .exe no funciona sin _internal) -->
                <?php if (false) : // v1.115.3 (pedido del usuario): sin el botón de descarga del servicio de impresión; la ruta descargarAgenteLocal sigue ?>
                <?php $agenteZip = is_file(FCPATH . 'instaladores/impresionWeb.zip'); ?>
                <a href="<?php echo base_url() ?>index.php/DestinoDeImpresion/descargarAgenteLocal" download="<?php echo $agenteZip ? 'impresionWeb.zip' : 'impresionWeb.exe'; ?>" class="btn btn-default" title="<?php echo $agenteZip ? 'Para el computador de la caja (Windows): descomprime el .zip y abre impresionWeb.exe que está dentro de la carpeta impresionWeb. Deja la carpeta completa (no muevas el .exe solo). Es el que imprime boletas y comandas en las impresoras del local.' : 'Instalar en el computador de la caja (Windows). Es el que imprime boletas y comandas en las impresoras del local.'; ?>"><i class="fa fa-download"></i> Descargar servicio de impresión<?php echo $agenteZip ? ' 3.0 (.zip)' : ' (.exe)'; ?></a>
                <?php endif; ?>
                <button onclick="AbrirModalNuevoDestinoDeImpresion()" type="button" class="btn btn-primary"><i class="fa fa-plus"></i> Crear Nuevo Destino De Impresion</button>
            </div>
          </div>
          <p class="t-lista-ayuda"><i class="fa fa-hand-pointer-o"></i> Haga clic en una fila para ver o editar el registro.</p>
          <div class="table-responsive t-lista-tabla">
            <table id="tablaDestinoImpresion" class="display responsive tabla-ajustada" style="width: 100%">
              <thead>
                <tr>
                <th class="text text-center">N° DESTINO DE IMPRESION</th>
                <th class="text text-left">DESTINO DE IMPRESION</th>
                <th  style= 'display:none' class="text text-center">IP</th>
                <th  style= 'display:none' class="text text-center">PUERTO</th>
                <th  style= 'display:none' class="text text-center">RUTA WINDOWS</th>
                <th  style= 'display:none' class="text text-center">IMPRESION GRAFICA</th>
                <th  style= 'display:none' class="text text-center">PERMITE IMPRIMIR LOGO</th>
                <th  style= 'display:none' class="text text-center">IMPRESION LOCAL</th>
                <th  style= 'display:none' class="text text-center">LOGO POS</th>
                <th  style= 'display:none' class="text text-center">SIZE FONT</th>
                <th  style= 'display:none' class="text text-center">SIN IMPRESION</th>
                <th  style= 'display:none' class="text text-center">USAR D. RECINTO</th>
                 <th  style= 'display:none' class="text text-center">PERMITE IMPRESION PRECUENTA</th>
                </tr>
              </thead>
            </table>
          </div>
        </div>
      </div>