<div id="ModalNuevoDestinoDeImpresion" class="modal fade t-form-modal" role="dialog" style="overflow-y: scroll;">
	<div class="modal-dialog">
		<div class="modal-content">
			<!-- TITULO  MODAL  -->
			<div id="tituloModal" class="modal-header btn-success">
				<button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
				<h4 class="modal-title text text-center">REGISTRO DESTINO DE IMPRESION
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
						<!-- v1.116.0 (pedido del usuario: "modifica y ordena el diseño"): 3 recuadros (Destino, Impresora y Opciones), las
						     opciones como interruptores con su explicación y el tamaño de fuente junto al nombre. Mismos ids para el JS. -->
						<div class="di-seccion">
							<div class="di-titulo"><i class="fa fa-tag"></i> Destino</div>
							<fieldset>
								<div class="col-md-4 " style="display:none" data-id-auto="1">
									<label for="idDestinoDeImpresion">ID</label>
									<input type="number" disabled class="form-control input-sm input-sm" name="idDestinoDeImpresion" id="idDestinoDeImpresion" requerido="no" value="">
								</div>
								<div class="col-sm-8">
									<label for="nombreDestinoDeImpresion">Nombre *</label>
									<input type="text" class="form-control input-sm input-sm" maxlength='50' onkeypress="return sololetrasyNumeros(event)" onpaste="return false;" ondrop="return false;" autocomplete="off" name="nombreDestinoDeImpresion" id="nombreDestinoDeImpresion" requerido="si" value="" placeholder="Ej: COCINA" />
								</div>
								<div class="col-sm-4">
									<label for="cboZiseFont">Tamaño de fuente</label>
									<select id="cboZiseFont" nombre="cboZiseFont" class="form-control input-sm" style="width:100%" requerido="si"></select>
								</div>
							</fieldset>
						</div>

						<!-- v1.115.3 (pedido del usuario): la impresora se escribe como quiera: solo el nombre, //127.0.0.1/impresora o
						     127.0.0.1/impresora. Se acepta pegar, espacios y guiones; el servidor la guarda en una sola forma
						     (Mcola_impresion::normalizarRuta). Si se escribe en el campo de la IP, el servidor la pasa aquí. -->
						<div class="di-seccion">
							<div class="di-titulo"><i class="fa fa-print"></i> Impresora</div>
							<fieldset>
								<div class="col-sm-12">
									<label for="RutaWindowsImpresora">Ruta para Windows *</label>
									<input type="text" class="form-control input-sm input-sm" maxlength='50' autocomplete="off" name="RutaWindowsImpresora" id="RutaWindowsImpresora" requerido="si" value="" placeholder="Ej: POS80  o  //127.0.0.1/POS80" />
									<small class="di-ayuda">Sirve el nombre (<b>POS80</b>), <b>//127.0.0.1/POS80</b>, <b>127.0.0.1/POS80</b> o <b>\\127.0.0.1\POS80</b>. Se guarda como <b>\\127.0.0.1\POS80</b>.</small>
								</div>
								<div class="col-sm-8">
									<label for="rutaImpresora">IP <span class="di-opcional">(solo si es de red)</span></label>
									<input type="text" class="form-control input-sm input-sm" maxlength='50' inputmode="decimal" autocomplete="off" name="rutaImpresora" id="rutaImpresora" requerido="no" value="" placeholder="Ej: 192.168.100.10"
										oninput="var p = this.selectionStart; this.value = this.value.replace(/,/g, '.').replace(/[^A-Za-z0-9 .\/\\_-]/g, ''); try { this.setSelectionRange(p, p); } catch (e) {}" />
								</div>
								<div class="col-sm-4">
									<label for="PuertoImpresora">Puerto</label>
									<input type="text" class="form-control input-sm input-sm" maxlength='5' onkeypress="return soloNumeros(event)" autocomplete="off" name="PuertoImpresora" id="PuertoImpresora" requerido="no" value="" placeholder="Ej: 9100" />
								</div>
							</fieldset>
						</div>

						<div class="di-seccion">
							<div class="di-titulo"><i class="fa fa-sliders"></i> Opciones de impresión</div>
							<div class="op-switches di-opciones">
								<label class="op-switch">
									<input id="ckImpresionGraficaWindows" type="checkbox">
									<span class="op-switch-pista" aria-hidden="true"></span>
									<span class="op-switch-texto"><b><i class="fa fa-picture-o"></i> Impresión gráfica para Windows</b><small>Imprime como imagen; permite elegir el tamaño de fuente.</small></span>
								</label>
								<label class="op-switch">
									<input id="ckPermitirImpresionLocal" type="checkbox">
									<span class="op-switch-pista" aria-hidden="true"></span>
									<span class="op-switch-texto"><b><i class="fa fa-desktop"></i> Impresión local (modo POS)</b><small>Imprime desde el equipo de la caja.</small></span>
								</label>
								<label class="op-switch">
									<input id="ckUsarLogoPrecuenta" type="checkbox">
									<span class="op-switch-pista" aria-hidden="true"></span>
									<span class="op-switch-texto"><b><i class="fa fa-image"></i> Logo en la precuenta (modo POS)</b><small>Pone el logo del local en la precuenta. No va con la impresión gráfica.</small></span>
								</label>
								<label class="op-switch">
									<input id="CkPermitirImpresionPrecuenta" type="checkbox">
									<span class="op-switch-pista" aria-hidden="true"></span>
									<span class="op-switch-texto"><b><i class="fa fa-tablet"></i> Precuenta desde la tablet</b><small>La app de garzones puede imprimir la precuenta aquí.</small></span>
								</label>
								<label class="op-switch">
									<input id="CkReemplazarPorDestinoRecinto" type="checkbox">
									<span class="op-switch-pista" aria-hidden="true"></span>
									<span class="op-switch-texto"><b><i class="fa fa-exchange"></i> Usar el destino del recinto</b><small>Imprime en la impresora asignada al recinto de la mesa.</small></span>
								</label>
								<label class="op-switch">
									<input id="ckNoImprimirComprobantes" type="checkbox">
									<span class="op-switch-pista" aria-hidden="true"></span>
									<span class="op-switch-texto"><b><i class="fa fa-ban"></i> No imprimir comprobante</b><small>Este destino no imprime nada (por ejemplo, sin impresora).</small></span>
								</label>
							</div>
						</div>

						<!-- FIN CAMPOS DE REGISTRO  -->
					</div>
				</div>
			</div>
			<!-- CONTENIDO  MODAL  -->

			<!-- BOTONES  -->
			<div class="modal-footer">
				<!-- Imprime una hoja de prueba en este equipo con los datos del formulario (aún sin grabar). Ver probarImpresion.php -->
				<button onclick="probarImpresionLocal()" type="button" class="btn btn-default pull-left" id="btnProbarImpresion"><i class="fa fa-print"></i> Probar impresión</button>
				<!-- 17-11-2026: boleta de muestra como imagen (img_url) de 3 formas, para saber cuál acepta el agente -->
				<button onclick="probarImagenLocal()" type="button" class="btn btn-default pull-left" id="btnProbarImagen" style="margin-left:6px"><i class="fa fa-picture-o"></i> Probar imagen</button>
				<button onclick="grabarNuevoDestinoDeImpresion()" type="button" class="btn btn-primary"><i class="fa fa-check"></i> Grabar</button>
				<button type="button" class="btn btn-default" data-dismiss="modal">Salir</button>
			</div>
			<!-- FIN BOTONES  -->
		</div>
	</div>
</div>
<script>
	function AbrirModalNuevoDestinoDeImpresion() {
		$('#idDestinoDeImpresion').val("");
		$('#nombreDestinoDeImpresion').val("");
		$('#rutaImpresora').val("");
		$('#PuertoImpresora').val("");
		$('#RutaWindowsImpresora').val("");
		$('#ckImpresionGraficaWindows').prop('checked', false);
		$('#ckPermitirImpresionLocal').prop('checked', false);
		$('#ckUsarLogoPrecuenta').prop('checked', false);
		$('#ckNoImprimirComprobantes').prop('checked', false);
		$('#CkReemplazarPorDestinoRecinto').prop('checked', false);
		$('#CkPermitirImpresionPrecuenta').prop('checked', false);
		sizeDimpresion(8);  
		$('#ckImpresionGraficaWindows').prop('checked', false);
		$("#ckImpresionGraficaWindows").trigger("change");
		$('#ModalNuevoDestinoDeImpresion').modal({
			backdrop: 'static',
			keyboard: false
		});
	}

	function grabarNuevoDestinoDeImpresion() {
		if ($('#nombreDestinoDeImpresion').val() == 0) {
			showAppAlert('error',"No Ingreso El Nombre Del Destino De Impresion!", {
                duration: 5000,
                image: base_url+ 'assets/img/errorGif.gif'
            });
			return;
		} if ($.trim($('#RutaWindowsImpresora').val()) === '' && $.trim($('#rutaImpresora').val()) === '') {
			showAppAlert('error',"Escribe la impresora en Ruta para Windows (ej. POS80 o //127.0.0.1/POS80)", {
                duration: 5000,
                image: base_url+ 'assets/img/errorGif.gif'
            });
			return;
		} else {
			IdDestinoDeImpresion = $('#idDestinoDeImpresion').val();
			NombreDestinoDeImpresion = $('#nombreDestinoDeImpresion').val().toUpperCase().replace(/[,.'"$#%&]+/g, '');
			// La IP lleva puntos (192.168.1.50): antes se borraban y quedaba "1921681150", que no sirve para imprimir
			// v1.115.3: sin pasar a mayúsculas (puede traer el nombre de la impresora); el servidor limpia y ordena las dos
			rutaImpresora = $.trim($('#rutaImpresora').val()).replace(/[,'"$#%&]+/g, '');
			RutaWindowsImpresora = $.trim($('#RutaWindowsImpresora').val());
			PuertoImpresora = $('#PuertoImpresora').val();
			size_font = $('#cboZiseFont').val();
			if ($('#ckImpresionGraficaWindows').is(":checked")) {
				var impresionGraficaWindows = 1
			} else {
				var impresionGraficaWindows = 0
			}
			if ($('#ckPermitirImpresionLocal').is(":checked")) {
				var permitirImpresionLocal = 1
			} else {
				var permitirImpresionLocal = 0
			}
			if ($('#ckUsarLogoPrecuenta').is(":checked")) {
				var usarLogoPrecuenta = 1
			} else {
				var usarLogoPrecuenta = 0
			}
			if ($('#ckNoImprimirComprobantes').is(":checked")) {
				var noImprimirComprobantes = 1
			} else {
				var noImprimirComprobantes = 0
			}
			if ($('#CkReemplazarPorDestinoRecinto').is(":checked")) {
				var reemplazarPorDestinoRecinto = 1
			} else {
				var reemplazarPorDestinoRecinto = 0
			}
			if ($('#CkPermitirImpresionPrecuenta').is(":checked")) {
				var permitirImpresionPrecuenta = 1
			} else {
				var permitirImpresionPrecuenta = 0
			}
			var miJson = {
				'id_dimpresion': IdDestinoDeImpresion,
				'nombre_dimpresion': NombreDestinoDeImpresion,
				'ip': rutaImpresora,
				'puerto': PuertoImpresora,
				'ruta_windows': RutaWindowsImpresora,
				'impresion_grafica_windows': impresionGraficaWindows,
				'permite_precuenta': permitirImpresionPrecuenta,
				'impresion_local': permitirImpresionLocal,
				'usar_logo_precuenta_pos': usarLogoPrecuenta,
				'sin_impresion': noImprimirComprobantes,
				'usar_dimpresion_recinto': reemplazarPorDestinoRecinto,
				'usar_dimpresion_precuenta_android': permitirImpresionPrecuenta,
				'size_font': size_font,
			};
			$.post(base_url + "index.php/DestinoDeImpresion/grabarNuevoDestinoDeImpresion", {
					'prod': miJson
				}).done(function(resp) {
					// El servidor responde {error} si el rol no puede modificar destinos
					var r = null;
					try { r = typeof resp === 'string' ? JSON.parse(resp) : resp; } catch (e) {}
					if (r && r.error) {
						showAppAlert('error', r.error, { duration: 5000, image: base_url + 'assets/img/errorGif.gif' });
						return;
					}
					showAppAlert('success', "Se registro Exitosamente El Nuevo Destino De Impresion!", {
                        duration: 4000,
                        image: base_url + 'assets/img/success.gif'
                    });
					$('#ModalNuevoDestinoDeImpresion').modal('hide');
					tablaDestinoImpresion.ajax.reload();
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

	function ListadoDestinoDeImpresion(objSelected) {
		$.post(base_url + "index.php/Productos/ListadoDestinoDeImpresion", {
			id: ""
		}, function(datos) {
			var obj = jQuery.parseJSON(datos); // lo convierto a un objeto a json
			tbl = '<option selected disabled value="0">Seleccione El Destino De Impresion</option>';
			$.each(obj, function(index, v) { // recorro el array
				if (v.nombre_dimpresion == objSelected) {
					tbl = tbl + '<option selected value="' + v.id_dimpresion + '">' + v.nombre_dimpresion + '</option>';
				} else {
					tbl = tbl + '<option value="' + v.id_dimpresion + '">' + v.nombre_dimpresion + '</option>';
				}
			}); //fin each
			$("#cboDestinoDeImpresionFamilia").html(tbl);
		});
	}

	$("#ckImpresionGraficaWindows").change(function() {
        if (this.checked) {
			$("#cboZiseFont").prop('disabled', false);
			$("#ckUsarLogoPrecuenta").prop('checked', false);
			$("#ckUsarLogoPrecuenta").prop('disabled', true);
        } else {
            $("#cboZiseFont").prop('disabled', true);
			$("#ckUsarLogoPrecuenta").prop('disabled', false);
        }
    });

	function sizeDimpresion(selected = null) {
		var tbl = '';
		var valores = [0, 8, 9, 10, 11, 12, 13, 14];

		valores.forEach(function(v) {
			if (selected == v) {
				tbl += '<option selected value="' + v + '">' + v + '</option>';
			} else {
				tbl += '<option value="' + v + '">' + v + '</option>';
			}
		});

		$("#cboZiseFont").html(tbl);
		$("#cboZiseFont").select2();
	}
</script>
