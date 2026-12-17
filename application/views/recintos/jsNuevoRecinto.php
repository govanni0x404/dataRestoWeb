<div id="ModalNuevoRecinto" class="modal fade t-form-modal" role="dialog" style="overflow-y: scroll;">
	<div class="modal-dialog">
		<div class="modal-content">
			<!-- TITULO  MODAL  -->
			<div id="tituloModal" class="modal-header btn-success">
				<button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
				<h4 class="modal-title text text-center">REGISTRO RECINTO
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
							<div class="col-md-4 " style="display:none" data-id-auto="1">
								<label for="idRecinto">ID</label>
								<input type="number" disabled class="form-control input-sm input-sm" name="idRecinto" id="idRecinto" requerido="no" value="">
							</div>
						</fieldset>
						<fieldset>
							<div class="col-md-12 ">
								<label for="nombreRecinto">RECINTO *</label>
								<input type="text" class="form-control input-sm input-sm" maxlength='50' onkeypress="return sololetrasyNumeros(event)" onpaste="return false;" ondrop="return false;" autocomplete="off" name="nombreRecinto" id="nombreRecinto" requerido="si" value="" placeholder="Nombre Recinto" />
							</div>
							<!-- v1.113.3 (pedido del usuario): oculto; la Caja web no usa el destino del recinto. Queda en la página para
							     conservar el valor guardado al editar -->
							<div class="col-md-12" style="display:none">
								<label for="cboIdDestinoDeImpresion">DESTINO DE IMPRESION *</label>
								<select id="cboIdDestinoDeImpresion" nombre="cboIdDestinoDeImpresion" class="form-control input-sm" style="width:100%" requerido="si"></select>
							</div>
						</fieldset>
						<fieldset>
							<!-- v1.113.2 (pedido del usuario): interruptor con explicación (mismo #ckVigente) -->
							<div class="col-md-12">
								<label class="rec-vigente" for="ckVigente">
									<span class="rec-vigente-texto">
										<b>Vigente</b>
										<small>Apagado, el recinto y sus mesas no aparecen en la Caja.</small>
									</span>
									<span class="rec-switch"><input id="ckVigente" type="checkbox"><span></span></span>
								</label>
							</div>
						</fieldset>
						<!-- FIN CAMPOS DE REGISTRO  -->
					</div>
				</div>
			</div>
			<!-- CONTENIDO  MODAL  -->

			<!-- BOTONES  -->
			<div class="modal-footer">
				<button onclick="grabarNuevoRecinto()" type="button" class="btn btn-primary"><i class="fa fa-check"></i> Grabar</button>
				<button type="button" class="btn btn-default" data-dismiss="modal">Salir</button>
			</div>
			<!-- FIN BOTONES  -->
		</div>
	</div>
</div>
<script>
	function AbrirModalNuevoRecinto() {
		$('#idRecinto').val("");
		$('#nombreRecinto').val("");
		$('#ckVigente').prop('checked', true);
		ListadoDestinoDeImpresion("");
		$('#ModalNuevoRecinto').modal({
			backdrop: 'static',
			keyboard: false
		});
	}

	function grabarNuevoRecinto() {
		if ($('#nombreRecinto').val() == 0) {
			showAppAlert('error',"No Ingreso El Nombre Del Recinto!", {
            	duration: 5000,
                image: base_url+ 'assets/img/errorGif.gif'
            });
		} 
		// else if ($('#cboIdDestinoDeImpresion').val() == null) {
		// 	showAppAlert('error',"No Selecciono El Destino De Impresion!", {
        //     	duration: 5000,
        //         image: base_url+ 'assets/img/errorGif.gif'
        //     });
		else {
			IdRecinto = $('#idRecinto').val();
			NombreRecinto = $('#nombreRecinto').val().toUpperCase().replace(/[,.'"$#%&]+/g, '');
			IdDestinoDeImpresion = $('#cboIdDestinoDeImpresion').val();
			if ($('#ckVigente').is(":checked")) {
				var Vigente = 1
			} else {
				var Vigente = 0
			}
			var miJson = {
				'id_recinto': IdRecinto,
				'nombre_recinto': NombreRecinto,
				'id_dimpresion': IdDestinoDeImpresion,
				'vigente': Vigente
			};
			$.post(base_url + "index.php/Recintos/grabarNuevoRecinto", {
					'prod': miJson
				}).done(function() {
					showAppAlert('success', "Se registro Exitosamente El Nuevo Recinto!", {
                        duration: 4000,
                        image: base_url + 'assets/img/success.gif'
                    });
					$('#ModalNuevoRecinto').modal('hide');
					tablaRecinto.ajax.reload();
				})
				.fail(function() {
					showAppAlert('error',"Se produjo un error al realizar el proceso, favor contacte a su administrador", {
            			duration: 5000,
                		image: base_url+ 'assets/img/errorGif.gif'
            		});
				})
				.always(function() {});
		}
	}

	// idSeleccionado: destino actual del recinto al editar; vacío (nuevo recinto) = el último destino, como antes
	function ListadoDestinoDeImpresion(idSeleccionado) {
		$.post(base_url + "index.php/Productos/ListadoDestinoDeImpresion", {
			id: ""
		}, function(datos) {

			var obj = jQuery.parseJSON(datos);
			var tbl = '';
			var ultimoId = null;

			$.each(obj, function(index, v) {
				tbl += '<option value="' + v.id_dimpresion + '">' + v.nombre_dimpresion + '</option>';
				ultimoId = v.id_dimpresion;
			});

			$("#cboIdDestinoDeImpresion").html(tbl).select2();

			if (idSeleccionado && $("#cboIdDestinoDeImpresion option[value='" + parseInt(idSeleccionado, 10) + "']").length) {
				$("#cboIdDestinoDeImpresion").val(String(parseInt(idSeleccionado, 10))).trigger('change');
			} else if (ultimoId !== null) {
				$("#cboIdDestinoDeImpresion").val(ultimoId).trigger('change');
			}
	});
}
</script>
