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

    /* v1.21.0: cambiar varias mesas a otro tipo */
    .t-lista > .panel-heading .t-acciones { display: flex; flex-wrap: wrap; gap: 8px; }
    .tv-herramientas { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 8px; margin-bottom: 10px; }
    .tv-herramientas .form-control { width: 90px; }
    .tv-herramientas label { display: block; margin-bottom: 3px; }
    .tv-lista { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 6px; max-height: 320px; overflow-y: auto;
        padding: 6px; border: 1px solid var(--t-borde); border-radius: var(--t-radio-sm); background: var(--t-fondo-alt); }
    .tv-mesa { display: flex; align-items: flex-start; gap: 6px; margin: 0; padding: 6px 8px; border-radius: var(--t-radio-sm);
        background: var(--t-fondo, #fff); border: 1px solid var(--t-borde-suave); cursor: pointer; font-weight: 600; text-transform: none !important;
        letter-spacing: 0 !important; color: var(--t-texto) !important; font-size: 13px !important; }
    .tv-mesa input { margin: 3px 0 0; }
    .tv-mesa small { display: block; font-weight: 400; color: var(--t-texto-tenue); }
    .tv-contador { font-size: 13px; color: var(--t-texto-suave); margin: 8px 0 0; }
    /* v1.21.2: "Nuevo" junto al título del select, igual que en la carta de productos */
    .t-form-modal label sup a { cursor: pointer; text-transform: none; font-weight: 600; margin-left: 4px; }
    /* Herramientas para marcar mesas: una tarjeta como las del sistema */
    .tv-herramientas { padding: 10px 12px; border: 1px solid var(--t-borde); border-radius: var(--t-radio-sm); background: var(--t-tinte, #F7FBF8); }
    .tv-herramientas label { font-size: 11px !important; }
    .tv-herramientas .btn i, #ModalTipoVarias .modal-title i { margin-right: 4px; }
    .tv-mesa:hover { border-color: var(--t-primario-borde); }
    .tv-mesa.marcada { border-color: var(--t-primario); background: var(--t-primario-suave); }
    .tv-mesa input { accent-color: var(--t-primario); }
    /* v1.23.1: mesa de venta directa (Configuraciones > Otros del restaurante) */
    #tablaMesas tbody > tr > td { border-color: var(--t-borde-suave); }
    #tablaMesas tbody tr.mesa-vd:not(.selected) > td { background: var(--t-aviso-fondo, #FFF7E6) !important; }
    #tablaMesas tbody tr.mesa-vd > td:first-child { box-shadow: inset 4px 0 0 var(--t-aviso-borde, #D97706); }
    .mesa-vd-etiqueta { display: inline-block; margin-left: 6px; padding: 2px 8px; border-radius: 10px; font-size: 11px; font-weight: 700;
        letter-spacing: .3px; white-space: nowrap; background: var(--t-aviso-fondo, #FDE7C2);
        color: var(--t-oscuro-aviso, #92400E); border: 1px solid var(--t-aviso-borde, #F5C77E); vertical-align: middle; }
    .mesa-vd-etiqueta i { margin-right: 3px; }
    #tablaMesas .label-info { color: var(--t-enlace, var(--t-primario-osc)) !important; }
    #tablaMesas .label-success { background: var(--t-oscuro-primario-suave, #E9F1DF) !important;
        color: var(--t-enlace, #46672A) !important; border-color: var(--t-primario-borde, #CFE0B8) !important; }
    #tablaMesas .label-danger { background: var(--t-peligro-fondo, #FBE9E6) !important;
        color: var(--t-oscuro-peligro, #A63A2B) !important; border-color: var(--t-peligro-borde, #F2C9C1) !important; }
    .tv-mesa.vd { border-style: dashed; border-color: var(--t-aviso-borde, #D97706); }
    @media (max-width: 480px) { .tv-lista { grid-template-columns: repeat(2, 1fr); } }

    /* ===== v1.113.3 (pedido del usuario): nuevo diseño ===== */
    /* Botón secundario de la cabecera: blanco con borde verde (el principal es "Crear Nueva Mesa") */
    .t-lista .mesa-btn-secundario { background: #fff; border: 1px solid var(--t-primario, #15803D); color: var(--t-primario, #15803D); font-weight: 700; }
    .t-lista .mesa-btn-secundario:hover, .t-lista .mesa-btn-secundario:focus { background: var(--t-primario, #15803D); color: #fff; }
    /* "Nuevo" al lado de la etiqueta, como en Compras */
    .t-form-modal .mesa-label-fila { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 5px; }
    .t-form-modal .mesa-label-fila label { margin: 0; }
    .t-form-modal .mesa-nuevo { border: 0; background: transparent; padding: 0 2px; font-size: 12px; font-weight: 700; color: var(--t-primario, #15803D); cursor: pointer; }
    .t-form-modal .mesa-nuevo:hover, .t-form-modal .mesa-nuevo:focus { text-decoration: underline; outline: none; }
    /* Cambiar varias mesas: pasos numerados y tarjetas de mesa */
    #ModalTipoVarias .tv-paso { display: flex; align-items: center; gap: 8px; margin: 0 0 8px; font-size: 13px; font-weight: 700; color: var(--t-texto, #111827); }
    #ModalTipoVarias .tv-paso b { width: 22px; height: 22px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center;
        background: var(--t-primario, #15803D); color: #fff; font-size: 12px; }
    #ModalTipoVarias .tv-bloque { margin-bottom: 18px; }
    #ModalTipoVarias .tv-herramientas { display: grid; grid-template-columns: auto auto; justify-content: start; gap: 12px 20px; align-items: start; padding: 12px 14px; }
    #ModalTipoVarias .tv-grupo { display: flex; align-items: flex-end; flex-wrap: nowrap; gap: 8px; }
    #ModalTipoVarias .tv-grupo-titulo { flex: 0 0 100%; }
    #ModalTipoVarias .tv-grupo { flex-wrap: wrap; }
    #ModalTipoVarias .tv-lista { grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)) !important; }
    #ModalTipoVarias .tv-grupo + .tv-grupo { padding-left: 20px; border-left: 1px solid var(--t-borde, #E5E7EB); }
    #ModalTipoVarias .tv-grupo-titulo { width: 100%; margin: 0 0 2px; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .3px; color: var(--t-texto-suave, #6B7280); }
    #ModalTipoVarias .tv-campo label { font-size: 11px !important; margin-bottom: 3px; }
    #ModalTipoVarias .tv-campo .form-control { height: 34px; }
    #ModalTipoVarias .tv-herramientas .btn { height: 34px; font-weight: 600; }
    #ModalTipoVarias .tv-herramientas .btn-sec { background: #fff; border: 1px solid var(--t-primario, #15803D); color: var(--t-primario, #15803D); }
    #ModalTipoVarias .tv-herramientas .btn-sec:hover { background: var(--t-primario-suave, #EAF6EE); }
    #ModalTipoVarias .tv-lista { grid-template-columns: repeat(auto-fill, minmax(160px, 1fr)); gap: 8px; padding: 10px; max-height: 300px; }
    #ModalTipoVarias .tv-mesa { position: relative; padding: 10px 12px 10px 36px; border-radius: 10px; transition: border-color .12s, background .12s; }
    #ModalTipoVarias .tv-mesa input { position: absolute; left: 12px; top: 12px; width: 16px; height: 16px; margin: 0; }
    #ModalTipoVarias .tv-mesa.marcada { box-shadow: 0 0 0 1px var(--t-primario, #15803D) inset; }
    #ModalTipoVarias .modal-footer { display: flex; align-items: center; gap: 8px; }
    #ModalTipoVarias .tv-contador { margin: 0 auto 0 0; padding: 4px 12px; border-radius: 999px; background: var(--t-fondo-alt, #F3F4F6); font-weight: 700; color: var(--t-texto-suave, #6B7280); }
    #ModalTipoVarias .tv-contador.hay { background: var(--t-primario-suave, #EAF6EE); color: var(--t-primario, #15803D); }
    @media (max-width: 767px) {
        #ModalTipoVarias .tv-herramientas { grid-template-columns: 1fr; }
        #ModalTipoVarias .tv-grupo + .tv-grupo { padding-left: 0; border-left: 0; padding-top: 12px; border-top: 1px solid var(--t-borde, #E5E7EB); }
    }
</style>
<div class="content-header">
    <div class="header-icon">
        <i class="pe-7s-coffee"></i>
    </div>
    <div class="header-title">
        <h1>Mesas</h1>
        <small id="caja"></small>
        <ol class="breadcrumb">
            <li><a href="<?php echo base_url() ?>index.php/Dashboard"><i class="pe-7s-home"></i> Mesas</a></li>
            <li class="active">Mesas</li>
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
                            <i class="pe-7s-coffee"></i>
                            <h4>Listado De Mesas</h4>
                        </div>
                        <div class="t-acciones">
                            <button onclick="AbrirModalNuevaMesa()" type="button" class="btn btn-primary btn-crear-nuevo"><i class="fa fa-plus"></i> Crear Nueva Mesa</button>
                            <!-- v1.21.0: cambiar el tipo de muchas mesas de una vez (no una por una) -->
                            <button onclick="AbrirModalTipoVarias()" type="button" class="btn btn-default mesa-btn-secundario" id="btnTipoVarias" style="display:none"><i class="fa fa-exchange"></i> Cambiar varias mesas a otro tipo</button>
                        </div>
                    </div>
                    <?php $this->load->view('sucursalAviso.php'); ?>
                    <p class="t-lista-ayuda"><i class="fa fa-hand-pointer-o"></i> Haga clic en una fila para ver o editar el registro.</p>
                    <div class="table-responsive t-lista-tabla">
                        <table id="tablaMesas" class="display responsive tabla-ajustada" style="width: 100%">
                            <thead>
                                <tr>
                                    <th class="text text-center">ID</th>
                                    <th class="text text-center">NOMBRE EN LA CAJA</th>
                                    <th class="text text-center">TIPO DE MESA</th>
                                    <th class="text text-center">DISPONIBLE</th>
                                    <th class="text text-center">VIGENTE</th>
                                    <th class="text text-center">SUCURSAL</th>
                                    <th><span class="sr-only">Detalle</span></th>
                                </tr>
                            </thead>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
