		var base = "<?php echo base_url(); ?>index.php/Caja/";
		var catalogo = null;
		var carro = [];          // [{id_producto, nombre, precio, cantidad, agregados: [id_agregado], nota}]
		var cliente = null;      // {id_cliente, nombre_cliente, rut}
		var tipoDesc = 'monto';
		var familiaActiva = 0;
		var subfamiliaActiva = 0;   // v1.30.3: subfamilia elegida en la ventana de Productos (0 = todas)
		var pagos = [];          // [{id_fpago, monto}]
		var resumen = null;
		var enviando = false;
		var propina = 0;
		var opcionEdicion = null; // {id_producto, indice} mientras el modal de opciones está abierto
		var mesa = null;         // Venta por mesa: {id_mesa, id_cotizacion, inicio (ms)}; null en venta directa
		var cobroParcial = null; // Cobro de una parte de la mesa: {id_detalle: cantidad}; null = toda la mesa
		var cerrandoCaja = false;
		var modoCaja = 'ambos';  // Configuraciones: 'directa' | 'mesas' | 'ambos'
		// v1.77.0: equipo de garzones (entró con PIN): {nombre, sucursal, volver_pin, salir}; null en la Caja normal.
		// Solo mesas y pedidos: sin cobrar, sin caja, sin venta directa (lo esconde body.modo-garzon y lo frena el servidor).
		// v1.78.0: clave al azar de esta página: con ella anota en el servidor la mesa que tiene abierta (mesa "En uso")
		var tokenUso = (function () {
			var a = new Uint8Array(16);
			(window.crypto || window.msCrypto).getRandomValues(a);
			return Array.prototype.map.call(a, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
		})();
		var GARZON = <?php echo json_encode(isset($modo_garzon) && $modo_garzon ? $modo_garzon : null, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
		// Los avisos llevan nombres de mesas, productos y destinos escritos por usuarios: siempre como texto
		if (window.toastr) toastr.options.escapeHtml = true;

