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
    /* v1.93.0: sesiones abiertas (un usuario en un solo equipo) */
    .su-lista { display: flex; flex-direction: column; gap: 6px; padding: 12px 18px 18px; }
    .su-equipo { display: flex; align-items: center; justify-content: space-between; gap: 8px; border: 1px solid var(--t-borde, #e3e3e3); border-radius: 8px; padding: 8px 10px; }
    .su-equipo small { display: block; color: var(--t-texto-suave, #374151); }
</style>
<div class="content-header">
    <div class="header-icon">
        <i class="pe-7s-users"></i>
    </div>
    <div class="header-title">
        <h1>Usuarios</h1>
        <small id="caja"></small>
        <ol class="breadcrumb">
            <li><a href="<?php echo base_url() ?>index.php/Dashboard"><i class="pe-7s-home"></i> Mantencion</a></li>
            <li class="active">Usuarios</li>
        </ol>
    </div>
</div>

<div class="container-padding">
    <div class="row">
        <div class="col-xs-12 col-sm-12 col-md-12 m-b-20">
            <div class="panel-body t-lista-contenedor">

                <div class="panel panel-success lobidisable t-lista">
                    <div class="panel-heading">
                        <div class="panel-title">
                            <i class="pe-7s-users"></i>
                            <h4>Listado De Usuarios</h4>
                        </div>
                        <div class="t-acciones">
                            <button onclick="AbrirModalNuevoUsuario()" type="button" class="btn btn-primary"><i class="fa fa-plus"></i> Crear Nuevo Usuario</button>
                        </div>
                    </div>
                    <p class="t-lista-ayuda"><i class="fa fa-hand-pointer-o"></i> Haga clic en una fila para ver o editar el registro.</p>
                    <div class="table-responsive t-lista-tabla">
                        <table id="tablaUsuarios" class="display responsive" style="width: 100%">
                            <thead>
                                <tr>
                                    <th class="text text-center">ID</th>
                                    <th class="text text-left">NOMBRE USUARIO</th>
                                    <th class="text text-left">ROL</th>
                                    <th class="text text-center">PIN GARZÓN</th>
                                    <th class="text text-center">VIGENTE</th>
                                </tr>
                            </thead>
                        </table>
                    </div>
                </div>
                <?php if ((int)$this->session->userdata('id_rol') === 1) : ?>
                <!-- v1.93.0 (pedido del usuario): antes en Configuraciones > Sesiones. Un usuario solo puede estar abierto en un
                     equipo (menos el soporte de DATAMAULE); aquí gerencia ve quién está conectado y puede cerrar una sesión. -->
                <div class="panel panel-success lobidisable t-lista" id="panelSesiones">
                    <div class="panel-heading">
                        <div class="panel-title">
                            <i class="fa fa-desktop"></i>
                            <h4>Sesiones abiertas ahora</h4>
                        </div>
                        <div class="t-acciones">
                            <button type="button" class="btn btn-default" id="suRecargar"><i class="fa fa-refresh"></i> Actualizar</button>
                        </div>
                    </div>
                    <p class="t-lista-ayuda"><i class="fa fa-info-circle"></i> Cada usuario puede estar abierto en un solo equipo. Si quedó abierto en otro (por ejemplo, el PC de la caja), ciérralo aquí para que pueda entrar donde está ahora. Un equipo apagado lo suelta solo a los 5 minutos.</p>
                    <div id="suSesiones" class="su-lista"><span class="text-muted">Cargando…</span></div>
                </div>
                <script>
                    document.addEventListener('DOMContentLoaded', function () {
                        var URL = <?php echo json_encode(base_url() . 'index.php/Usuario/') ?>;
                        function esc(t) { return $('<span>').text(t == null ? '' : String(t)).html(); }
                        function msg(x, def) { return (x && x.responseJSON && x.responseJSON.error) || def; }
                        function pintar(r) {
                            var $l = $('#suSesiones').empty();
                            if (!r.sesiones.length) { $l.append('<span class="text-muted">No hay usuarios abiertos ahora.</span>'); return; }
                            $.each(r.sesiones, function (i, s) {
                                $l.append('<div class="su-equipo"><div><b>' + esc(s.nombre) + '</b>' + (s.este ? ' <span class="label label-success">Este equipo</span>' : '')
                                    + '<small>' + esc(s.equipo || 'Equipo') + (s.ip ? ' · ' + esc(s.ip) : '') + ' · desde ' + esc(s.desde) + ' · última señal ' + esc(s.senal) + '</small></div>'
                                    + (s.este ? '' : '<button type="button" class="btn btn-default btn-sm su-cerrar" data-id="' + s.id_usuario + '" data-nombre="' + esc(s.nombre) + '"><i class="fa fa-sign-out"></i> Cerrar</button>')
                                    + '</div>');
                            });
                        }
                        function cargar() {
                            $.ajax({ url: URL + 'sesionesAbiertas', dataType: 'json', cache: false }).done(pintar).fail(function (x) {
                                $('#suSesiones').html('<span class="text-muted">' + esc(msg(x, 'No se pudieron cargar las sesiones')) + '</span>');
                            });
                        }
                        cargar();
                        $('#suRecargar').on('click', cargar);
                        $('#suSesiones').on('click', '.su-cerrar', function () {
                            var id = $(this).data('id'), nombre = $(this).data('nombre');
                            swal({ title: '¿Cerrar la sesión de ' + nombre + '?', text: 'El equipo donde está abierto sale con un aviso y lo que no haya guardado se pierde. Después puede entrar en otro equipo.',
                                type: 'warning', showCancelButton: true, confirmButtonText: 'Cerrar sesión', cancelButtonText: 'Cancelar' }, function (ok) {
                                if (!ok) return;
                                $.ajax({ url: URL + 'cerrarSesionUsuario', type: 'POST', dataType: 'json', data: { id_usuario: id } })
                                    .done(function () { toastr.success('Sesión cerrada'); cargar(); })
                                    .fail(function (x) { setTimeout(function () { swal('No se pudo', msg(x, 'No se pudo cerrar la sesión'), 'error'); }, 200); });
                            });
                        });
                    });
                </script>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>