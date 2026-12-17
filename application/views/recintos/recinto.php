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
    .t-form-modal .modal-footer .btn i { margin-right: 4px; }
    /* v1.113.2 (pedido del usuario): "Vigente" como interruptor con su explicación, a todo el ancho */
    .t-form-modal .rec-vigente { display: flex; align-items: center; justify-content: space-between; gap: 14px; margin: 0; padding: 12px 14px; cursor: pointer;
        border: 1px solid var(--t-borde, #E5E7EB); border-radius: var(--t-radio-sm, 8px); background: var(--t-fondo-alt, #F9FAFB);
        text-transform: none !important; letter-spacing: 0 !important; }
    .t-form-modal .rec-vigente-texto b { display: block; font-size: 14px; color: var(--t-texto, #111827); }
    .t-form-modal .rec-vigente-texto small { display: block; margin-top: 2px; font-size: 12px; font-weight: 400; color: var(--t-texto-suave, #6B7280); }
    .t-form-modal .rec-switch { position: relative; flex: 0 0 auto; width: 46px; height: 26px; }
    .t-form-modal .rec-switch input { position: absolute; opacity: 0; width: 100%; height: 100%; margin: 0; cursor: pointer; }
    .t-form-modal .rec-switch span { position: absolute; inset: 0; border-radius: 999px; background: #CBD5E1; transition: background .15s; pointer-events: none; }
    .t-form-modal .rec-switch span::after { content: ""; position: absolute; top: 3px; left: 3px; width: 20px; height: 20px; border-radius: 50%; background: #fff;
        box-shadow: 0 1px 3px rgba(0,0,0,.25); transition: transform .15s; }
    .t-form-modal .rec-switch input:checked + span { background: var(--t-primario, #15803D); }
    .t-form-modal .rec-switch input:checked + span::after { transform: translateX(20px); }
    .t-form-modal .rec-switch input:focus-visible + span { box-shadow: 0 0 0 3px rgba(21,128,61,.3); }
    /* Estado en la tabla */
    .rec-estado { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: 11px; font-weight: 700; letter-spacing: .3px; }
    .rec-estado.si { background: #DCFCE7; color: #15803D; }
    .rec-estado.no { background: #F3F4F6; color: #6B7280; }
</style>
<div class="content-header">
  <div class="header-icon">
    <i class="pe-7s-culture"></i>
  </div>
  <div class="header-title">
    <h1>Recintos</h1>
    <small id="caja"></small>
    <ol class="breadcrumb">
      <li><a href="<?php echo base_url() ?>index.php/Dashboard"><i class="pe-7s-home"></i>Mesas</a></li>
      <li class="active">Recintos</li>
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
              <i class="pe-7s-culture"></i>
              <h4>Listado De Recintos</h4>
            </div>
            <div class="t-acciones">
                <button onclick="AbrirModalNuevoRecinto()" type="button" class="btn btn-primary btn-crear-nuevo"><i class="fa fa-plus"></i> Crear Nuevo Recinto</button>
            </div>
          </div>
          <?php $this->load->view('sucursalAviso.php'); ?>
          <p class="t-lista-ayuda"><i class="fa fa-hand-pointer-o"></i> Haga clic en una fila para ver o editar el registro.</p>
          <div class="table-responsive t-lista-tabla">
            <table id="tablaRecinto" class="display responsive tabla-ajustada" style="width: 100%">
              <thead>
                <tr>
                  <th class="text text-center">ID</th>
                  <th class="text text-center">RECINTO</th>
                  <th class="text text-center">ESTADO</th>
                  <th class="text text-center">DESTINO DE IMPRESIÓN</th>
                  <th class="text text-center">SUCURSAL</th>
                </tr>
              </thead>
            </table>
          </div>
        </div>
      </div>
