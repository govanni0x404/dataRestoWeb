<?php $this->load->view('recetas/jsUnidadesReceta.php'); /* v1.34.0 */ ?>
<script>
	var tableInsumoReceta = $("#tableInsumoReceta").on("draw.dt", function() {
		$(this).find(".dataTables_empty").parents('tbody').empty();
	}).DataTable({
		"dom": "t",
		"ordering": false,
		"responsive": false // v1.51.1: Responsive escondía los títulos COSTO TOTAL y el del botón borrar
	});

	$("#tab1").on("click", function() {
		$("#tabPreparacionReceta").hide();
		$("#tabDetalleInsumosReceta").show();
	});

	$("#tab2").on("click", function() {
		$("#tabDetalleInsumosReceta").hide();
		$("#tabPreparacionReceta").show();
	});

	 function AbrirModalNuevoReceta() {
		tableInsumoReceta.clear().draw();
		recSubrecetasCargar();
		
		$("#tabDetalleInsumosReceta").addClass('active');
		$('#tabDetalleInsumosReceta').addClass('in');
		$("#tabPreparacionReceta").removeClass('active');
		$('#tabPreparacionReceta').removeClass('in');

		$("#tabDetallesReceta").addClass('active');
		$('#tabDetallesReceta').addClass('in');
		$("#tabPreparacionRecetas").removeClass('active');
		$('#tabPreparacionRecetas').removeClass('in');

		$("#tabDetalleInsumosReceta").show();
		$("#tabPreparacionReceta").hide();

		$("#idReceta").val("");
		$("#nombreReceta").val("");
		$("#rendimientoReceta").val("");
		$("#brutoSugerido").val("");
		$('#esSubreceta').val("");
		$('#idInsumoReceta').val("");
		$("#nombreInsumoReceta").val("");
		$('#cantidadInsumoReceta').val("");
		$('#unMedidaInsumoReceta').val("");
		$('#costoInsumoReceta').val("");
		$('#costoTotalInsumoReceta').val("");
		$('#cBarraI').val("");
		$("#preparacionReceta").val("");
        llenarCboUnMedidaModalReceta();
        llenarFamiliaReceta(0);
        llenarSeccionReceta(0);
        llenarCboInsumos(0);
		$('#modalReceta').modal({
			backdrop: 'static',
			keyboard: false
		});
	}

	$("#cboCodBarraInsumoReceta").on('change', function(e) {
		var cBarra = $('#cboCodBarraInsumoReceta').find('option:selected').attr('cbarra');
		var id_insumo = $('#cboCodBarraInsumoReceta').find('option:selected').attr('value');
		var nombre_insumo = $('#cboCodBarraInsumoReceta').find('option:selected').attr('nombreInsumo');
		var esreceta = $('#cboCodBarraInsumoReceta').find('option:selected').attr('esReceta');
		var nombre_umedida = $('#cboCodBarraInsumoReceta').find('option:selected').attr('umedida');
		var costo_neto_ppp = $('#cboCodBarraInsumoReceta').find('option:selected').attr('costoPP');
		if (esreceta == 't') {
			esreceta = 'SI'
		} else {
			esreceta = 'NO'
		}
		if ($('#cboCodBarraInsumoReceta').val() == 0) {
			$("#nombreInsumoReceta").val("");
			$('#esSubreceta').val("");
			$('#idInsumoReceta').val("");
			$('#cantidadInsumoReceta').val("");
			$('#unMedidaInsumoReceta').val("");
			$('#costoInsumoReceta').val("");
			$('#costoTotalInsumoReceta').val("");
			$('#cBarraI').val("");
		} else {
			$('#cantidadInsumoReceta').val("");
			$('#costoTotalInsumoReceta').val("");
			$("#nombreInsumoReceta").val(nombre_insumo);
			$('#esSubreceta').val(esreceta);
			$('#idInsumoReceta').val(id_insumo);
			$('#unMedidaInsumoReceta').val(nombre_umedida);
			$('#costoInsumoReceta').val(recDosDecimales(costo_neto_ppp));   // v1.37.13: 0.50 (con su cero)
			$('#cBarraI').val(cBarra);
		}
		recPintarUnidades();   // v1.34.0
	});

	$("#btnAgregarInsumoTabla").on('click', function() {
		agregarInsumoReceta();
	});

	$("#btnGrabarInsumo").on("click", function() {
		id_receta = $('#idReceta').val();
		nombre_receta = $('#nombreReceta').val().toUpperCase().replace(/[,.'"$#%&]+/g, '');
		rendimiento = $('#rendimientoReceta').val();
		precio_venta = $('#brutoSugerido').val();
		id_umedida = $('#cboUnMedida').val();
		id_familia_receta = $('#cboGrupoReceta').val();
		id_seccion = $('#cboSeccionReceta').val();
		preparacion = $('#preparacionReceta').val().toUpperCase().replace(/[,.'"$#%&]+/g, '');
		var msg = "";

		if ($('#nombreReceta').val() == 0) {
			msg = "-> Nombre Receta\n";
		}
		if ($('#rendimientoReceta').val() == 0) {
			msg = "-> Rendimiento Receta\n";
		}
		if ($('#brutoSugerido').val() == 0) {
			msg = "-> Precio Venta Sugerido\n";
		}
		if ($('#cboUnMedida').val() == 0) {
			msg = "-> Unidad de Medida\n";
		}
		if ($('#cboGrupoReceta').val() == 0) {
			msg = "-> Grupo Receta\n";
		}
		if ($('#cboSeccionReceta').val() == 0) {
			msg = "-> Seccion Receta\n";
		}
		if (msg.length) {
			showAppAlert('error',"- Falta Ingresar Los Siguiente(s) dato(s):\n" + msg, {
                duration: 5000,
                image: base_url+ 'assets/img/errorGif.gif'
            });
		} else {
			//grabar datos

			var miJson = {
				'id_receta': id_receta,
				'nombre_receta': nombre_receta,
				'rendimiento': rendimiento,
				'precio_venta': precio_venta,
				'id_umedida': id_umedida,
				'id_familia_receta': id_familia_receta,
				'id_seccion': id_seccion,
				'preparacion': preparacion
			};
			var detalleReceta = [];
			var id_insumo = 0;

			$("#tableInsumoReceta tbody tr").each(function(index) {
				$(this).children("td").each(function(index2) {
					switch (index2) {
						case 0: //id producto
							id_detalle_receta = $(this).html();
							break;
						case 1: //id producto
							id_insumo = $(this).html();
							break;
						case 4: //es receta
							es_receta = $(this).html();
							break;
						case 5: // cantidad
							var row = $(this);
							if (row.find('input[type="text"]').val()) {
								cantidad = String(recNumero(row.find('input[type="text"]').val()));   // v1.39.6: "0,5" = medio
							}
							break;
						case 7: //precio un
							costo_pp = $(this).attr('data-costo') !== undefined ? $(this).attr('data-costo') : String(recNumero($(this).html()));
							break;
						case 8: //total
							costo_total = String(recNumero($(this).html()));   // v1.39.6: antes /,./ borraba la coma y el número siguiente

							detalleReceta.push({
								'id_detalle_receta': id_detalle_receta,
								'id_receta': id_receta,
								'id_insumo': id_insumo,
								'es_receta': es_receta,
								'cantidad': cantidad,
								'costo_pp': costo_pp,
								'costo_total': costo_total,
							});
							break;
					}
				});
			});
			// grabarReceta guarda la cabecera y los insumos en una sola llamada
			// (antes los insumos iban a Recetas/grabarDetalleReceta, que no existe, y se perdían)
			var datos = { prod: miJson, detalleReceta: detalleReceta, reemplazar_insumos: '1', subrecetas: window.recSubrecetasEnvio ? recSubrecetasEnvio() : '[]' };   // v1.104.0: subrecetas vinculadas (una línea cada una)
			$('#btnGrabarInsumo').prop('disabled', true);
			$.post(base_url + "index.php/Recetas/grabarReceta", datos, function() {}, 'json').always(function () {
					$('#btnGrabarInsumo').prop('disabled', false);
				}).done(function(r) {
					if (!r || r.status !== 'success') {
						showAppAlert('error', "- No se pudo guardar la receta" + (r && r.message ? ": " + r.message : ""), {
							duration: 5000,
							image: base_url + 'assets/img/errorGif.gif'
						});
						return;
					}
					recMensajeGrabada(nombre_receta);   // v1.37.16: confirmación al medio con el resumen
					$('#modalReceta').modal('hide');
					if (typeof ListadoDeReceta === 'function') {
						ListadoDeReceta(nombre_receta);
					}
					if (typeof tableRecetas !== 'undefined') {
						tableRecetas.ajax.reload();
					}
				})
				.fail(function() {
					showAppAlert('error',"- Se produjo un error al realizar el proceso, favor contacte a su administrador", {
                        duration: 5000,
                        image: base_url+ 'assets/img/errorGif.gif'
                    });
				})
		}
	});

	function agregarInsumoReceta() {
		var id_detalle_receta = 0;
		var cbarra = $('#cBarraI').val();
		var id_insumo = $('#idInsumoReceta').val();
		var nombre_insumo = $('#nombreInsumoReceta').val();
		var subreceta = $('#esSubreceta').val();
		// v1.34.0: la cantidad se guarda en la unidad de receta del insumo (si se escribió en kilos, se pasa a gramos)
		var cantidad_insumo = $.trim($('#cantidadInsumoReceta').val()) === '' ? '' : recCantidadEnReceta();
		var uMedida = $('#unMedidaInsumoReceta').val();
		var costoInsumo = recCostoElegido();   // v1.37.12: con todos sus decimales
		var costoTotal = $('#costoTotalInsumoReceta').val();
		var errorexiste = 0;
		//RECORRE LA TABLA EN BUSCA DEL PRODUCTO EN CASO DE QUE YA ESTE, SI ESTA NO DEJA AGREGAR
		$("#tableInsumoReceta tbody tr").each(function(index) {
			$(this).children("td").each(function(index2) {
				switch (index2) {
					case 1:
						var idInsumo = $(this).html();
						if (idInsumo == id_insumo) {
							errorexiste = 1;
						}
						break;
				}
			});
		});
		//COMPROBACIONES
		if (id_insumo == 0) {
			showAppAlert('error',"- Elija un insumo por favor", {
            	duration: 5000,
                image: base_url+ 'assets/img/errorGif.gif'
            });
		} else if (cantidad_insumo === null) {
			showAppAlert('error',"- No se puede convertir esa unidad a la del insumo", {
            	duration: 5000,
                image: base_url+ 'assets/img/errorGif.gif'
            });
		} else if (cantidad_insumo === '' || !(cantidad_insumo > 0)) {
			showAppAlert('error',"- Ingrese una cantidad", {
            	duration: 5000,
                image: base_url+ 'assets/img/errorGif.gif'
            });
		} else if (errorexiste == 1) {
			showAppAlert('error',"- El producto ya se encuentra en la lista", {
            	duration: 5000,
                image: base_url+ 'assets/img/errorGif.gif'
            });
		} else {
			rnd = $("#contador").val();
			$('#cboCodBarraInsumoReceta').val(0).trigger('change');
			$("#nombreInsumoReceta").val("");
			$('#esSubreceta').val("");
			$('#idInsumoReceta').val("");
			$('#cantidadInsumoReceta').val("");
			$('#unMedidaInsumoReceta').val("");
			$('#costoInsumoReceta').val("");
			$('#costoTotalInsumoReceta').val("");
			$('#cBarraI').val("");
			addToTable(rnd, id_detalle_receta, id_insumo, cbarra, nombre_insumo, subreceta, cantidad_insumo, uMedida, costoInsumo, costoTotal);
		}
	}

	function addToTable(rnd, id_detalle_receta, id_insumo, cbarra, nombre_insumo, subreceta, cantidad_insumo, uMedida, costoInsumo, costoTotal) {
		var tbl;
		tbl = "<tr id='" + rnd + "' style='border-width:10px;'>";
		tbl = tbl + "<td style='display:none;' vertical-align:middle;'>" + id_detalle_receta + "</td>";
		tbl = tbl + "<td style='display:none;' vertical-align:middle;'>" + id_insumo + "</td>";
		tbl = tbl + "<td class='text-left'>" + recTextoInsumo(cbarra) + "</td>";
		tbl = tbl + "<td class='text-left'>" + recTextoInsumo(nombre_insumo) + "</td>";
		tbl = tbl + "<td class='text-left'>" + subreceta + "</td>";
		tbl = tbl + "<td style='vertical-align:middle; height:50px;' class='text-left'> <a  onclick='aumentarCantidad(" + rnd + ")' href='#'  class='btn_cantidad'><i class='fa fa-plus-square' style='font-size: 18px;'></i></a>   <input style='width:70px; margin-right:4px' class='text-right' onpaste='return false;' ondrop='return false;' autocomplete='off' onkeyup='actualizarCantidadTXT(" + rnd + ")' onblur='calcularDatos(" + rnd + ", true)'  id='txt" + rnd + "' type='text' pattern='\d*' maxlength='10' style='width: 100px;  margin: 10px;' class='input-sm' name='' onkeypress='validate(event)' value='" + cantidad_insumo + "'><a  onclick='disminuirCantidad(" + rnd + ")' href='#' class='btn_cantidad'><i class='fa fa-minus-square' style='font-size: 18px;'></i></a></td>";
		tbl = tbl + "<td style='vertical-align:middle;' class='text-left'>" + recTextoInsumo(uMedida) + "</td>";
		// v1.37.12: el costo se ve con 2 decimales y el exacto queda en data-costo para el cálculo
		tbl = tbl + "<td style='vertical-align:middle;' class='text-right' data-costo='" + (Number(costoInsumo) || 0) + "'>" + recDosDecimales(costoInsumo) + "</td>";
		tbl = tbl + "<td style='vertical-align:middle;' class='text-right montoTotal'>" + costoTotal + "</td>";
		tbl = tbl + "<td style='vertical-align:middle;' class='text-center'><a  onclick='removeRow(" + rnd + ")' href='#' class='btn btn-danger btn-icon'><i class='fa fa-trash-o'></i></a></td>";
		tbl = tbl + "</tr>";
		$('#tableInsumoReceta').append(tbl);
		$("#contador").val(Number(rnd) + 1);
		calcularDatos(rnd);
	}

	function removeRow(rnd) {
		swal({
				title: "Esta seguro?",
				text: "Confirma que desea quitar el insumo de la lista?",
				type: "warning",
				showCancelButton: true,
				confirmButtonColor: "#C9372C",
				cancelButtonText: "Cancelar",
				confirmButtonText: "Eliminar",
				closeOnConfirm: false
			},
			function() {
				var cant_lineas = $('#cant_lineas').val();
				$('#' + rnd).remove();
				$('#cant_lineas').val(parseInt(cant_lineas) - 1);
				swal("Eliminado!", "", "success");
			});
	}

	function aumentarCantidad(rnd) {
		var cantidad = recNumero($('#txt' + rnd).val());   // v1.39.6
		if (isNaN(cantidad) || cantidad == null || cantidad == "") {
			$('#txt' + rnd).val(0.1);
			cantidad = 0.1;
		}
		cantidad = Math.round((cantidad + 1) * 1000) / 1000;
		$('#txt' + rnd).val(cantidad);
		calcularDatos(rnd);

	}

	function disminuirCantidad(rnd) {
		var cantidad = recNumero($('#txt' + rnd).val());   // v1.39.6
		if (isNaN(cantidad) || cantidad == null || cantidad == "") {
			$('#txt' + rnd).val(0.1);
			cantidad = 0.1;
		}
		cantidad = Math.round((cantidad - 1) * 1000) / 1000;
		if (cantidad < 0.1) {
			cantidad = 0.1;
		}
		$('#txt' + rnd).val(cantidad);
		calcularDatos(rnd);
	}

	function calcularDatos(rnd, alSalir) {
		var td7 = $('#' + rnd).children('td').eq(7), costoUn = td7.attr('data-costo') !== undefined ? Number(td7.attr('data-costo')) : recNumero(td7.html());   // v1.37.12
		// v1.39.6: mientras se escribe no se cambia lo escrito (antes, al borrar ponía 0.1 y "100" quedaba "0.1100");
		// "0,5" con coma vale medio. Vacío o inválido cuenta 0 en el total; al salir del campo queda en 0.1 como mínimo.
		var cantidad = recNumero($('#txt' + rnd).val());
		if (!(cantidad > 0)) {
			cantidad = 0;
			if (alSalir) { $('#txt' + rnd).val(0.1); cantidad = 0.1; }
		}
		var totalLinea = (Number(costoUn) || 0) * cantidad;
		$('#' + rnd).children('td')[8].innerHTML = recDosDecimales(totalLinea);   // v1.37.12: 2 decimales, como el servidor
	}

	function actualizarCantidadTXT(rnd) {
		calcularDatos(rnd);
	}
</script>
