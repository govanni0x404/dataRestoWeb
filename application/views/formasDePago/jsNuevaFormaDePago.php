<div id="ModalNuevaFormaDePago" class="modal fade t-form-modal" role="dialog" style="overflow-y: scroll;">
    <div class="modal-dialog">
        <div class="modal-content">
            <!-- TITULO  MODAL  -->
            <div id="tituloModal" class="modal-header btn-success">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title text text-center">REGISTRO FORMAS DE PAGO
                </h4>
            </div>
            <!-- FIN TITULO  MODAL  -->

            <!-- CONTENIDO  MODAL  -->
            <div class="modal-body">
                <div class="h-panel">
                    <ul id="myTab" class="nav nav-with title font">
                        <li class="active"><a href="#tabDatosUsuarios" data-toggle="tab" id="tab1" class="text color1"></a></li>
                    </ul>
                    <div class="tab-pane fade active in" id="tabDatosUsuarios">
                        <!-- CAMPOS DE REGISTRO  -->
                        <fieldset>
                            <div class="col-sm-3" style="display:none" data-id-auto="1">
                                <label for="idFormaDePago">ID</label>
                                <input type="number" disabled class="form-control input-sm input-sm" name="idFormaDePago" id="idFormaDePago" requerido="no" value="">
                            </div>
                            <div class="col-sm-12">
                                <label for="nombreFormaDePago">FORMA DE PAGO *</label>
                                <input type="text" class="form-control input-sm input-sm" maxlength='50' onkeypress="return sololetrasyNumeros(event)" onpaste="return false;" ondrop="return false;" autocomplete="off" name="nombreFormaDePago" id="nombreFormaDePago" requerido="si" value="" placeholder="Nombre Forma De Pago" />
                            </div>
                        </fieldset>
                        <fieldset>
                            <div class="col-md-6">
                                <div class="btn-group" role="group" aria-label="...">
                                    <div class="checkbox checkbox-success checkbox-circle">
                                        <input id="ckEsCortesia" type="checkbox">
                                        <label for="ckEsCortesia">
                                            ES CORTESIA
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class=" btn-group" role="group" aria-label="...">
                                    <div class="checkbox checkbox-success checkbox-circle">
                                        <input id="ckBoletaElectronica" type="checkbox">
                                        <label for="ckBoletaElectronica">
                                            BOLETA ELECTRONICA
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </fieldset>
                        <fieldset>
                            <div class="col-md-6">
                                <div class="btn-group" role="group" aria-label="...">
                                    <div class="checkbox checkbox-success checkbox-circle">
                                        <input id="ckVigente" type="checkbox">
                                        <label for="ckVigente">
                                            VIGENTE
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class=" btn-group" role="group" aria-label="...">
                                    <div class="checkbox checkbox-success checkbox-circle">
                                        <input id="ckPermitePropina" type="checkbox">
                                        <label for="ckPermitePropina">
                                            PERMITE PROPINA
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </fieldset>

                        <fieldset>
                            <div class="col-md-6">
                                <div class="checkbox checkbox-success checkbox-circle">
                                    <input id="ckPagoElectronico" type="checkbox" aria-describedby="ayudaPagoElectronico">
                                    <label for="ckPagoElectronico">PAGO ELECTRÓNICO</label>
                                </div>
                            </div>
                            <!-- v1.125.0 (pedido del usuario): reemplaza a Configuraciones > "Completar solos los pagos con tarjeta y otros" -->
                            <div class="col-md-6">
                                <div class="checkbox checkbox-success checkbox-circle">
                                    <input id="ckConsolidado" type="checkbox" aria-describedby="ayudaConsolidado">
                                    <label for="ckConsolidado">ES CONSOLIDADO EN CAJA</label>
                                </div>
                            </div>
                        </fieldset>
                        <p class="help-block" id="ayudaPagoElectronico"><b>Pago electrónico:</b> para tarjetas de débito y crédito. Envía el cobro al terminal POS de la caja.</p>
                        <p class="help-block" id="ayudaConsolidado"><b>Es consolidado en caja:</b> marcada, al cerrar la caja el monto de las ventas con esta forma de pago viene escrito. Desmarcada, viene en 0 y el cajero escribe lo que suman sus comprobantes. En el <b>efectivo</b>, marcada trae lo que debería haber en la gaveta (deja de ser cierre ciego); desmarcada, el cajero cuenta sin ver la cifra.</p>
                        <!-- FIN CAMPOS DE REGISTRO  -->
                    </div>
                </div>
            </div>
            <!-- CONTENIDO  MODAL  -->

            <!-- BOTONES  -->
            <div class="modal-footer">
                <button onclick="GrabarNuevaFormaDePago()" type="button" class="btn btn-primary"><i class="fa fa-check"></i> Grabar</button>
                <button type="button" class="btn btn-default" data-dismiss="modal">Salir</button>
            </div>
            <!-- FIN BOTONES  -->
        </div>
    </div>
</div>
<script>
    function AbrirModalNuevaFormaDePago() {
        $('#idFormaDePago').val("");
        $('#nombreFormaDePago').val("");
        $('#ckEsCortesia').prop('checked', false);
        $('#ckBoletaElectronica').prop('checked', false);
        $('#ckVigente').prop('checked', true);
        $('#ckPermitePropina').prop('checked', false);
        $('#ckPagoElectronico').prop('checked', false);
        $('#ckConsolidado').prop('checked', true);   // v1.125.0: una forma nueva viene consolidada (como el valor por defecto de la base)
        $('#ModalNuevaFormaDePago').modal({
            backdrop: 'static',
            keyboard: false
        });
    }

    function GrabarNuevaFormaDePago() {
        if ($('#nombreFormaDePago').val() == 0) {
            showAppAlert('error',"No Ingreso El Nombre De La Forma De Pago!", {
                duration: 5000,
                image: base_url+ 'assets/img/errorGif.gif'
            });
        } else {
            IdFormaDePago = $('#idFormaDePago').val();
            NombreFormaDePago = $('#nombreFormaDePago').val().toUpperCase().replace(/[,.'"$#%&]+/g, '');
            if ($('#ckEsCortesia').is(":checked")) {
                var EsCortesia = 1
            } else {
                var EsCortesia = 0
            }
            if ($('#ckBoletaElectronica').is(":checked")) {
                var BoletaElectronica = 1
            } else {
                var BoletaElectronica = 0
            }
            if ($('#ckVigente').is(":checked")) {
                var Vigente = 1
            } else {
                var Vigente = 0
            }
            if ($('#ckPermitePropina').is(":checked")) {
                var PermitePropina = 1
            } else {
                var PermitePropina = 0
            }
            var miJson = {
                'id_fpago': IdFormaDePago,
                'nombre_fpago': NombreFormaDePago,
                'escortesia': EsCortesia,
                'boleta_electronica': BoletaElectronica,
                'vigente': Vigente,
                'permite_propina': PermitePropina,
                'pago_electronico': $('#ckPagoElectronico').is(':checked') ? 1 : 0,
                'consolidado': $('#ckConsolidado').is(':checked') ? 1 : 0   // v1.125.0
            };
            $.post(base_url + "index.php/FormasDePago/grabarNuevaFormaDePago", {
                    'prod': miJson
                }).done(function() {
                    showAppAlert('success', "Se registro Exitosamente La Nueva Forma De Pago!", {
                        duration: 4000,
                        image: base_url + 'assets/img/success.gif'
                    });
                    $('#ModalNuevaFormaDePago').modal('hide');
                    tablaFormasDePago.ajax.reload();
                })
                .fail(function(x) {
                    // 19-11-2026: el aviso del servidor (ej. nombre repetido) en vez del error genérico
                    var msgSrv = ''; try { msgSrv = (x.responseJSON && x.responseJSON.error) || JSON.parse(x.responseText).error || ''; } catch (e) {}
                    showAppAlert('error', msgSrv || "Se produjo un error al realizar el proceso, favor contacte a su administrador", {
                        duration: 5000,
                        image: base_url+ 'assets/img/errorGif.gif'
                    });
                })
                .always(function() {});
        }
    }
</script>
