<?php defined('BASEPATH') or exit('No direct script access allowed');
/* Ventana Cambiar empresa / Cambiar sucursal. Usa las variables de menuTop.php ($__sucMenu, $__ceSuper, $__ceSucursal).
   Se incluye desde views/menuTop.php (include: comparte sus variables). */ ?>
<?php /* v1.70.0 (pedido del usuario): cambio de empresa, solo el superusuario (rol 1). La lista la da la
    intranet (Login/empresasCambio) al abrirla.
    v1.95.0 (pedido del usuario: "que las empresas estén en un select, porque si son varias ocuparán mucho
    espacio, y dependiendo de la empresa, abajo en otro select salen las sucursales"): dos listas. Las
    sucursales de esta empresa vienen en la página; las de otra, de Login/sucursalesEmpresa. Misma empresa y
    otra sucursal = SucursalTrabajo/elegir; otra empresa = Login/relogin con la sucursal elegida. */
if ($__ceSuper || $__ceSucursal) : ?>
<?php
    $__nomActual = trim((string)$this->session->userdata('nombre_cliente'));
    // v1.99.0 (pedido del usuario): se muestra el nombre de fantasía de la intranet y, aparte, el del cliente
    $__fanActual = trim((string)$this->session->userdata('nombre_fantasia_cliente'));
    $__cliActual = $__fanActual !== '' && strcasecmp($__fanActual, $__nomActual) !== 0 ? $__nomActual : '';
    if ($__fanActual !== '') $__nomActual = $__fanActual;
    $__ceSucs = array();
    if ($__ceSucursal) {
        foreach ($__sucMenu['lista'] as $__idS => $__nomS) {
            $__ceSucs[] = array('id' => (int)$__idS, 'nombre' => (string)$__nomS,
                'caja' => $__sucMenu['caja'] && (int)$__idS === $__sucMenu['id_caja']);
        }
    }
    $__ceSucActual = $__sucMenu ? (int)$__sucMenu['id_vista'] : 0;
    // v1.96.0 (mismo RUT, una base por sucursal): el superusuario también ve las sucursales de esta empresa
    // que están en otra base. Elegir una vuelve a entrar (Login/relogin) en la base de esa sucursal.
    $__ceOtras = $__ceSuper ? (array)$this->session->userdata('sucursales_otra_base') : array();
    if ($__ceOtras) {
        $__idSesCe = (int)$this->session->userdata('id_sucursal');
        if (!$__ceSucs) {
            try {
                $this->load->helper(array('tenant', 'sucursal_empresa'));
                $__ceBase = sucursales_base(get_tenant_db(get_instance()));
            } catch (Throwable $e) { $__ceBase = array(); }
            foreach ($__ceBase as $__idS => $__nomS) {
                if ($__idS === $__idSesCe || count($__ceBase) === 1) {
                    $__ceSucs[] = array('id' => (int)$__idS, 'nombre' => (string)$__nomS, 'caja' => false);
                    break;
                }
            }
        }
        // v1.98.2: la sucursal actual sale aunque esta base no la tenga anotada en empresa_sucursal (base nueva o copiada
        // de otra; antes la lista quedaba vacía y decía "Sucursal única"), y las de otra base siempre se agregan
        if (!class_exists('ConexionesTenant', false)) require_once APPPATH . 'libraries/ConexionesTenant.php';
        $__ceSucs = ConexionesTenant::listaConOtrasBases($__ceSucs, $__idSesCe,
            (string)$this->session->userdata('nombre_sucursal_intranet'), $__ceOtras);
        if (!in_array($__ceSucActual, array_column($__ceSucs, 'id'), true)) $__ceSucActual = $__idSesCe;
    }
?>
<div class="modal fade ce-modal<?php echo $__ceSuper ? ' ce-ancho' : '' ?>" id="modalCambioClienteSucursal" tabindex="-1" role="dialog" aria-labelledby="ceTitulo">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <form action="<?php echo base_url() ?>index.php/Login/relogin" method="post" id="formCambioEmpresa"
                data-super="<?php echo $__ceSuper ? '1' : '0' ?>" data-id-actual="<?php echo (int)$this->session->userdata('id_cliente') ?>"
                data-sucursal-actual="<?php echo $__ceSucActual ?>"
                data-todas="<?php echo ($__sucMenu && !empty($__sucMenu['todas']) && count($__ceSucs) > 1) ? '1' : '0' ?>">
                <input type="hidden" name="username" value="<?php echo htmlspecialchars((string)$this->session->userdata('correo_acceso'), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="empresa" id="ceEmpresa" value="">
                <input type="hidden" name="sucursal" id="ceSucursalForm" value="">
                <script type="application/json" id="ceSucursalesActual"><?php echo json_encode($__ceSucs, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
                <div class="ce-cab">
                    <div class="ce-cab-icono" aria-hidden="true"><i class="fa fa-exchange"></i></div>
                    <div>
                        <h4 id="ceTitulo"><?php echo $__ceSuper ? 'Cambiar empresa' : 'Cambiar sucursal' ?></h4>
                        <p><?php echo $__ceSuper ? 'Entra a otra empresa o sucursal sin cerrar sesión' : 'Lo que ves en reportes, bodegas y compras' ?></p>
                    </div>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="ce-cuerpo">
                    <span class="ce-etiqueta">Estás en</span>
                    <div class="ce-actual">
                        <span class="ce-avatar" id="ceAvatarActual" aria-hidden="true"></span>
                        <div style="min-width:0">
                            <b><?php echo htmlspecialchars($__nomActual !== '' ? $__nomActual : 'Empresa actual', ENT_QUOTES, 'UTF-8') ?></b>
                            <small class="ce-cliente-actual"<?php echo $__cliActual === '' ? ' hidden' : '' ?>><i class="fa fa-user-o" aria-hidden="true"></i> Cliente: <span><?php echo htmlspecialchars($__cliActual, ENT_QUOTES, 'UTF-8') ?></span></small>
                            <small><?php echo $__sucMenu ? '<i class="fa fa-map-marker" aria-hidden="true"></i> ' . htmlspecialchars($__sucMenu['nombre_vista'], ENT_QUOTES, 'UTF-8') : 'Empresa actual' ?></small>
                        </div>
                        <span class="ce-insignia"><i class="fa fa-map-marker"></i> Aquí</span>
                    </div>
                    <?php if ($__sucMenu && $__sucMenu['caja']) : ?>
                        <div class="ce-aviso"><i class="fa fa-info-circle" aria-hidden="true"></i><span>Tienes tu caja abierta: la Caja sigue trabajando con la sucursal de la caja. La sucursal que elijas rige los reportes, bodegas y compras.</span></div>
                    <?php endif; ?>
                    <?php /* v1.101.0 (pedido del usuario: "añadir un buscador en el select de empresas" y "ocupar el ancho"): para
                        DATAMAULE dos columnas. Izquierda: buscador y tarjetas de empresas (fantasía y, debajo, el cliente).
                        Derecha: la empresa elegida, su sucursal y el mensaje del caso. La lista #ceSelEmpresa sigue siendo
                        la que manda (oculta); las tarjetas la cambian. */ ?>
                    <div class="ce-columnas">
                        <?php if ($__ceSuper) : ?>
                        <section class="ce-col-empresas" aria-label="Empresas">
                            <label class="ce-etiqueta" for="ceBuscarEmpresa">Empresa <span class="ce-cuenta" id="ceCuentaEmpresas"></span></label>
                            <div class="ce-buscar">
                                <i class="fa fa-search" aria-hidden="true"></i>
                                <input type="search" class="form-control" id="ceBuscarEmpresa" placeholder="Buscar por nombre o cliente…" autocomplete="off" data-mayus="no">
                            </div>
                            <div class="ce-lista" id="ceListaEmpresas" role="radiogroup" aria-label="Empresas"></div>
                            <div class="ce-sin-resultado" id="ceSinResultado" hidden><i class="fa fa-search" aria-hidden="true"></i> Ninguna empresa coincide con «<span></span>»</div>
                        </section>
                        <?php endif; ?>
                        <section class="ce-col-detalle">
                            <select class="form-control ce-select" id="ceSelEmpresa"<?php echo $__ceSuper ? ' hidden aria-hidden="true" tabindex="-1"' : ' hidden disabled' ?>>
                                <option value="<?php echo (int)$this->session->userdata('id_cliente') ?>" data-cliente="<?php echo htmlspecialchars($__cliActual, ENT_QUOTES, 'UTF-8') ?>"><?php echo htmlspecialchars($__nomActual !== '' ? $__nomActual : 'Empresa actual', ENT_QUOTES, 'UTF-8') ?> (actual)</option>
                            </select>
                            <?php if ($__ceSuper) : ?>
                            <span class="ce-etiqueta">Empresa elegida</span>
                            <div class="ce-elegida">
                                <span class="ce-avatar" id="ceAvatarElegida" aria-hidden="true"></span>
                                <div style="min-width:0">
                                    <b id="ceElegidaNombre"></b>
                                    <div class="ce-cliente" id="ceCliente" hidden><i class="fa fa-user-o" aria-hidden="true"></i> Cliente: <span></span></div>
                                </div>
                            </div>
                            <?php endif; ?>
                            <label class="ce-etiqueta" for="ceSelSucursal">Sucursal</label>
                            <select class="form-control ce-select" id="ceSelSucursal"></select>
                            <div class="ce-estado-linea" id="ceEstado" hidden></div>
                            <?php /* v1.100.0 (pedido del usuario): un mensaje para cada caso (una sucursal, varias sucursales en una
                                base, una base por sucursal); lo arma ceNota() según la empresa elegida */ ?>
                            <div class="ce-nota" id="ceNota" hidden><i class="fa fa-info-circle" aria-hidden="true"></i><span></span></div>
                        </section>
                    </div>
                </div>
                <div class="ce-pie">
                    <button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn ce-ir" id="ceCambiar" disabled><i class="fa fa-check"></i> Cambiar</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>
