<style>
	/* v1.113.1: "Cerrar caja" de arriba oculto mientras se ve la Venta directa (el cierre está en Opciones) */
	body:has(#tabVenta.active) #btnIrCierre { display: none !important; }

	/* Paleta "Perla y azul" (variables de theme.css): acciones var(--t-primario, #B4432E), bordes #EADFD2, texto #3A2A22 */
	/* Paneles, cabeceras, tablas y modales base vienen de assets/dist/css/theme.css; aquí solo lo propio de la caja */
	.caja .panel { margin-bottom: 20px; overflow: hidden; }
	.caja .panel-heading .panel-title { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
	.caja .panel-heading .badge { background: var(--t-primario, #B4432E); color: #fff; font-size: 12px; }

	/* Pestañas y resumen de la caja en una sola franja */
	.caja-barra { display: flex; align-items: center; flex-wrap: wrap; gap: 8px 20px; background: var(--t-superficie, #fff); border: 1px solid var(--t-borde, #EADFD2); border-radius: 10px;
		padding: 0 16px; margin-bottom: 16px; box-shadow: 0 1px 3px rgba(58, 42, 34,.06); }
	.caja-tabs { border: 0; margin: 0; display: flex; flex-wrap: wrap; }
	.caja-tabs > li { float: none; margin-bottom: 0; }
	.caja-tabs > li > a { color: var(--t-texto-suave, #7A6A5E); padding: 15px 14px 13px; margin: 0; border: 0 !important; border-bottom: 2px solid transparent !important; border-radius: 0; background: none !important; }
	.caja-tabs > li > a:hover { color: var(--t-texto, #3A2A22); }
	.caja-tabs > li.active > a, .caja-tabs > li.active > a:hover, .caja-tabs > li.active > a:focus { color: var(--t-enlace, var(--t-primario, #B4432E)); font-weight: 600; border-bottom-color: var(--t-primario, #B4432E) !important; }
	.caja-estado { display: flex; flex-wrap: wrap; gap: 6px 22px; margin-left: auto; padding: 8px 0; }
	.caja-estado .caja-btn-cierre { align-self: center; border-radius: 8px; font-weight: 600; }
	.caja-estado > div { white-space: nowrap; }
	.caja-estado small { display: block; color: var(--t-texto-tenue, #A89A8C); text-transform: uppercase; font-size: 10px; letter-spacing: .4px; line-height: 1.2; }
	.caja-estado b { font-size: 14px; color: var(--t-texto, #3A2A22); }
	.caja-estado .ok b { color: var(--t-enlace, var(--t-primario, #B4432E)); }
	.caja-contenido { border: 0; }
	/* El tema le pone borde propio a .tab-content .panel-body: dentro de un panel queda doble */
	.caja .tab-content .panel-body { border: 0; border-radius: 0; }

	/* Venta: la venta en tabla al centro y el panel de cliente / cobro a la derecha. En escritorio ocupa el alto
	   visible (ajustarAltoVenta en js.php) y solo las líneas hacen scroll. */
	.caja-venta { display: flex; gap: 16px; }
	.caja-venta-principal { flex: 1 1 auto; min-width: 0; display: flex; flex-direction: column; gap: 12px; }
	/* Panel lateral proporcional a la pantalla: ~30% del ancho, entre 360 y 560 px */
	.caja-venta-lateral { flex: 0 0 30%; min-width: 360px; max-width: 560px; display: flex; flex-direction: column; gap: 12px; min-height: 0; overflow-y: auto; }
	.caja-venta .panel { margin: 0; }
	.caja-tarjeta { background: var(--t-superficie, #fff); border: 1px solid var(--t-borde, #EADFD2); border-radius: 10px; box-shadow: 0 1px 3px rgba(58, 42, 34,.06); }
	.caja-tarjeta-titulo { font-size: 12px; color: var(--t-texto-suave, #7A6A5E); text-transform: uppercase; letter-spacing: .4px; font-weight: 700; margin-bottom: 8px; }

	/* Buscador con resultados desplegables */
	.caja-busqueda { display: flex; gap: 10px; align-items: center; padding: 12px; }
	.caja-buscar { position: relative; flex: 1; min-width: 0; }
	.caja-buscar > i { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: var(--t-texto-tenue, #A89A8C); font-size: 15px; z-index: 3; }
	.caja-buscar input { font-size: 15px; height: 44px; padding-left: 40px; border-radius: 8px; border-color: var(--t-borde, #EADFD2); box-shadow: none; }
	.caja-buscar input:focus { border-color: var(--t-primario, #B4432E); box-shadow: 0 0 0 3px rgba(180, 67, 46,.12); }
	.caja-resultados { display: none; position: absolute; left: 0; right: 0; top: 48px; z-index: 1000; background: var(--t-superficie, #fff); border: 1px solid var(--t-borde, #EADFD2); border-radius: 8px;
		box-shadow: 0 8px 24px rgba(58, 42, 34,.15); max-height: 360px; overflow-y: auto; }
	.caja-resultados.visible { display: block; }
	.caja-resultado { display: flex; align-items: center; gap: 10px; padding: 9px 14px; cursor: pointer; border-bottom: 1px solid var(--t-borde-suave, #F0E8DD); }
	.caja-resultado:last-child { border-bottom: 0; }
	.caja-resultado.activo, .caja-resultado:hover { background: var(--t-primario-suave, #FBEEE8); }
	.caja-resultado .nombre { flex: 1; min-width: 0; font-weight: 600; color: var(--t-texto, #3A2A22); font-size: 13px; }
	.caja-resultado .familia { font-size: 11px; color: var(--t-texto-tenue, #A89A8C); font-weight: 400; display: block; }
	/* Código de barras del producto: en el buscador (junto a la familia) y sobre el nombre en el carro */
	.caja-resultado .familia .cbarra { margin-right: 8px; padding: 1px 7px; border-radius: 6px; background: var(--t-fondo-alt, #FBF8F3); border: 1px solid var(--t-borde, #EADFD2); color: var(--t-texto-suave, #7A6A5E); font-weight: 600; letter-spacing: .3px; }
	/* Inventario de insumos al cierre */
	#modalInventarioCierre .inv-cierre-nota { margin: 0 0 12px; color: var(--t-texto-suave, #7A6A5E); font-size: 13px; }
	.inv-cierre-tabla { margin: 0; }
	.inv-cierre-tabla > thead > tr > th { font-size: 11px; text-transform: uppercase; letter-spacing: .4px; }
	.inv-cierre-tabla > tbody > tr > td { vertical-align: middle; padding: 6px 8px; }
	.inv-cierre-tabla tr.inv-bodega td { background: var(--t-fondo-alt, #FBF8F3); font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .4px; color: var(--t-texto-suave, #7A6A5E); }
	.inv-cierre-tabla .inv-nombre { font-weight: 600; color: var(--t-texto-fuerte, #2A1D17); }
	.inv-cierre-tabla .inv-unidad { margin-left: 4px; font-size: 11px; font-weight: 600; color: var(--t-texto-tenue, #A89A8C); }
	.inv-cierre-tabla .inv-stock { text-align: right; white-space: nowrap; color: var(--t-texto-suave, #7A6A5E); }
	.inv-cierre-tabla .inv-contado { width: 130px; margin-left: auto; text-align: right; font-weight: 700; height: 36px; }
	.inv-cierre-tabla .inv-contado.falta { border-color: #C9372C; box-shadow: 0 0 0 3px rgba(201, 55, 44, .15); }
	.inv-cierre-tabla .inv-dif { text-align: right; white-space: nowrap; font-weight: 700; color: var(--t-texto-tenue, #A89A8C); }
	.inv-cierre-tabla .inv-dif.cero { color: var(--t-enlace, #5E7F3A); }
	.inv-cierre-tabla .inv-dif.menos { color: var(--t-peligro, #C9372C); }
	.inv-cierre-tabla .inv-dif.mas { color: var(--t-aviso, #A66C25); }
	#modalInventarioCierre .modal-body { max-height: 60vh; overflow-y: auto; }
	.inv-cierre-resumen { float: left; margin-top: 8px; font-size: 13px; font-weight: 600; color: var(--t-texto-suave, #7A6A5E); }
	.inv-cierre-resumen.listo { color: var(--t-enlace, #5E7F3A); }
	/* Pesables: unidad (kg) junto a la cantidad y campo algo más ancho para los decimales */
	.caja-linea .cantidad .caja-umedida { padding: 0 6px; font-size: 11px; font-weight: 700; background: var(--t-fondo-alt, #FBF8F3); color: var(--t-texto-suave, #7A6A5E); }
	.caja-linea .cantidad .cant.fraccion { min-width: 64px; }
	/* Resumen: total después del descuento, antes del desglose neto / IVA */
	#filaConDescuento { font-weight: 700; color: var(--t-texto-fuerte, #2A1D17); border-bottom: 1px dashed var(--t-borde, #EADFD2); padding-bottom: 6px; margin-bottom: 6px; }
	.caja-linea .cbarra { font-size: 11px; font-weight: 600; letter-spacing: .3px; color: var(--t-texto-tenue, #A89A8C); line-height: 1.2; margin-bottom: 2px; }
	.caja-resultado .cbarra i, .caja-linea .cbarra i { margin-right: 3px; }
	.caja-resultado .precio { font-weight: 700; color: var(--t-enlace, var(--t-primario, #B4432E)); white-space: nowrap; }
	.caja-resultados .sin-resultados { padding: 14px; color: var(--t-texto-tenue, #A89A8C); text-align: center; }
	.caja-busqueda .btn-catalogo { height: 44px; border-radius: 8px; font-weight: 600; padding: 0 16px; white-space: nowrap; }
	.caja-busqueda select { height: 44px; border-radius: 8px; width: 190px; flex: 0 0 190px; }

	/* Líneas de la venta */
	.caja-carro { flex: 1; min-height: 0; display: flex; flex-direction: column; overflow: hidden; }
	/* Mesas */
	.caja-mesas { padding: 16px 18px; }
	.mesas-leyenda { display: flex; flex-wrap: wrap; gap: 14px; align-items: center; margin-bottom: 14px; font-size: 13px; }
	.mesas-leyenda i { display: inline-block; width: 12px; height: 12px; border-radius: 3px; margin-right: 4px; vertical-align: -1px; }
	.mesas-barra { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 12px; }
	.mesas-sectores { display: flex; flex-wrap: wrap; gap: 6px; }
	.mesas-sectores button { padding: 8px 16px; border: 1px solid var(--t-borde, #EADFD2); border-radius: 20px; background: var(--t-superficie, #fff); color: var(--t-texto, #3A2A22); font-weight: 600; font-size: 14px; }
	.mesas-sectores button.activo { background: var(--t-primario, #B4432E); border-color: var(--t-primario, #B4432E); color: #fff; }
	.mesas-sectores button:disabled { opacity: .55; }
	.mesas-sectores .cuenta { margin-left: 6px; padding: 0 7px; border-radius: 10px; background: rgba(58, 42, 34, .12); font-size: 12px; }
	.mesas-sectores button.activo .cuenta { background: rgba(255, 255, 255, .25); }
	.mesas-herramientas { display: flex; flex-wrap: wrap; gap: 6px; }
	#filtroTipoMesa { width: auto; min-width: 170px; height: 30px; }
	/* Fondo: hexágonos tenues en verde, distinto de los puntos del modo Organizar */
	.mesas-plano { position: relative; height: var(--mesas-alto-plano, auto); min-height: 340px; overflow: auto; border: 1px solid var(--t-borde, #EADFD2); border-radius: 12px;
		background-color: #F4F6EF;
		background-image: url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='56' height='98' viewBox='0 0 56 98' fill='none' stroke='%232E5A3C' stroke-opacity='.10'><path d='M28 0L56 16V49L28 65L0 49V16ZM28 65V98M0 16V0M56 16V0'/></svg>"); }
	.mesas-plano.editando { border: 2px dashed var(--t-primario, #B4432E); background: var(--t-fondo-alt, #FBF8F3) radial-gradient(rgba(58, 42, 34, .2) 1px, transparent 1px) 0 0 / 20px 20px; }
	.mesas-plano.editando .mesa-card { cursor: move; touch-action: none; user-select: none; }
	.mesas-plano .mesa-card.arrastrando { z-index: 5; opacity: .9; box-shadow: 0 10px 22px rgba(58, 42, 34, .3); }
	.mesa-card { position: absolute; width: 130px; height: 112px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 1px; padding: 8px; border-radius: 16px; border: 1px solid #5E8C5A; background: #E4EFE3; color: #2F4F2C; cursor: pointer; box-shadow: 0 2px 6px rgba(58, 42, 34, .12); }
	.mesa-card:hover { box-shadow: 0 6px 14px rgba(58, 42, 34, .2); }
	.mesa-card:focus-visible { outline: 2px solid var(--t-texto, #3A2A22); outline-offset: 2px; }
	.mesa-card .num { font-size: 20px; font-weight: 800; line-height: 1.1; }
	.mesa-card .estado, .mesa-card .atiende { font-size: 12px; }
	.mesa-card .atiende { max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
	.mesa-card .total { font-size: 15px; font-weight: 700; }
	.mesa-card .tiempo { font-size: 12px; font-variant-numeric: tabular-nums; }
	.caja-banner-mesa .btn-group .dropdown-menu > li > a { padding: 8px 16px; }
	.caja-banner-mesa .dropdown-menu .text-danger { color: var(--t-peligro, #C9372C) !important; }
	.caja-cobro-parcial { padding: 4px 10px; border-radius: 14px; background: rgba(255, 255, 255, .2); font-size: 13px; font-weight: 600; }
	.caja-cobro-parcial a { color: #fff; text-decoration: underline; margin-left: 6px; }
	.caja-linea.enviada.fuera-cobro { opacity: .4; }
	#modalMesaProductos .mp-linea { display: flex; align-items: center; gap: 12px; padding: 10px 4px; border-bottom: 1px solid var(--t-borde-suave, #F0E8DD); }
	#modalMesaProductos .mp-linea .mp-nombre { flex: 1; min-width: 0; font-weight: 600; }
	#modalMesaProductos .mp-linea .mp-nombre small { display: block; font-weight: 400; color: var(--t-texto-tenue, #A89A8C); }
	#modalMesaProductos .mp-linea .mp-de { width: 54px; font-size: 13px; color: var(--t-texto-suave, #7A6A5E); }
	#modalMesaProductos .mp-linea .input-group { width: 130px; flex: 0 0 130px; }
	#modalMesaProductos .mp-linea input { text-align: center; font-weight: 700; }
	#modalMesaProductos .mp-linea .mp-monto { width: 90px; text-align: right; font-weight: 700; font-variant-numeric: tabular-nums; }
	#modalMesaProductos .mp-resumen { display: flex; justify-content: space-between; padding: 12px 4px 0; font-size: 16px; font-weight: 700; }
	#modalMesaProductos .mp-campo { margin-top: 14px; }
	/* Pago: propina legible y pie ordenado */
	#modalPago .modal-title small { margin-left: 6px; font-size: 13px; font-weight: 400; color: var(--t-texto-suave, #7A6A5E); }
	#modalPago .pago-propina { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
	#modalPago .pago-propina .checkbox { margin: 0 !important; }
	html body #modalPago .pago-propina input[type=number] { width: 170px; height: 42px; font-size: 20px; font-weight: 700; text-align: right; padding: 4px 12px; }
	#modalPago .modal-footer { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
	#modalPago .modal-footer::before, #modalPago .modal-footer::after { display: none; }
	#modalPago .modal-footer .caja-chk-imprimir { float: none; display: flex; align-items: center; margin: 0 !important; min-height: 32px; }
	#modalPago .modal-footer .caja-chk-imprimir label { margin: 0; }
	#modalPago .modal-footer .caja-chk-comanda { margin-left: 8px !important; }
	#modalPago .modal-footer .btn-default { margin-left: auto; }
	.mesas-vacio { padding: 70px 20px; text-align: center; color: var(--t-texto-suave, #7A6A5E); }
	html body #mesasOcupadas { background: var(--t-primario, #B4432E) !important; border-color: var(--t-primario, #B4432E) !important; color: #fff !important; }
	.mesa-card.actual { box-shadow: 0 0 0 3px var(--t-acento, #D9A441); }
	/* v1.33.0: elegir mesas para anular */
	.mesas-anular-barra { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; margin: 0 0 10px; padding: 8px 12px; border: 1px solid #F1C7C2;
		border-radius: 10px; background: var(--t-peligro-fondo, #FDF3F2); color: var(--t-oscuro-peligro, #7A2A22); font-size: 13px; }
	.mesas-anular-barra[hidden] { display: none; }
	.mesas-anular-barra .mab-acciones { margin-left: auto; display: flex; gap: 6px; flex-wrap: wrap; }
	.mesas-plano.anulando .mesa-card:not(.con-pedido) { opacity: .4; cursor: not-allowed; }
	.mesa-card.sel-anular { box-shadow: 0 0 0 4px #C9372C; }
	.mesa-card.sel-anular::after { content: '\f00c'; font-family: FontAwesome; position: absolute; top: -9px; right: -9px; width: 24px; height: 24px;
		line-height: 24px; border-radius: 50%; background: #C9372C; color: #fff; font-size: 13px; text-align: center; }
	.caja-banner-mesa { display: flex; align-items: center; gap: 14px; padding: 10px 18px; background: var(--t-primario, #B4432E); color: #fff; }
	.caja-banner-mesa .nombre { font-size: 17px; font-weight: 700; }
	.caja-banner-mesa .caja-mensaje-mesa { max-width: 320px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
	.caja-banner-mesa .caja-mensaje-mesa.con-mensaje { background: var(--t-aviso-fondo, #FFF6D6); border-color: var(--t-aviso-borde, #E8C95A); color: var(--t-oscuro-aviso, #5C4400); font-weight: 600; }
	/* 19-11-2026: mensaje de cada agregado en la ventana de opciones del producto (v1.24.9: dentro de su tarjeta, ver más abajo) */
	.caja-banner-mesa .tiempo { font-variant-numeric: tabular-nums; margin-right: auto; }
	.caja-linea.enviada { background: var(--t-fondo-alt, #FBF8F3); }
	.caja-linea.enviada .nombre .fa { font-size: 12px; margin-right: 4px; color: var(--t-texto-tenue, #A89A8C); }
	.caja-linea.enviada .cantidad { font-size: 17px; font-weight: 700; color: var(--t-texto-fuerte, #2A1D17); }
	.caja-linea.enviada .hora { font-size: 12px; color: var(--t-texto-tenue, #A89A8C); }
	.caja-linea.enviada .reenviar-linea { margin-left: 8px; font-size: 12px; color: var(--t-texto-suave, #7A6A5E); text-decoration: underline; }
	.mesa-card .num { max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
	/* 19-11-2026: los nombres largos (ej. "Mesa Delivery 1") van en dos líneas en vez de cortarse con "…" */
	.mesa-card .num.largo { font-size: 15px; line-height: 1.15; text-align: center; white-space: normal; overflow-wrap: anywhere;
		display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; }
	.caja-linea-cab { display: flex; align-items: center; gap: 10px; padding: 10px 18px; background: var(--t-fondo-alt, #FBF8F3); border-bottom: 1px solid var(--t-borde-suave, #F0E8DD);
		font-size: 13px; font-weight: 700; color: var(--t-texto-suave, #7A6A5E); text-transform: uppercase; letter-spacing: .3px; }
	.caja-lineas { flex: 1; min-height: 160px; max-height: 45vh; overflow-y: auto; }
	.caja-linea { display: flex; align-items: center; gap: 10px; padding: 12px 18px; border-bottom: 1px solid var(--t-borde-suave, #F0E8DD); }
	.caja-linea .info, .caja-linea-cab .info { flex: 1; min-width: 0; }
	.caja-linea .info { overflow-wrap: anywhere; }
	/* v1.32.0: flechas para cambiar el orden de los productos */
	.caja-linea .mover-linea { display: flex; flex-direction: column; gap: 2px; flex: 0 0 22px; margin-left: -10px; }
	.caja-linea .mover-linea button { width: 22px; height: 20px; padding: 0; border: 1px solid var(--t-borde, #EADFD2); border-radius: 5px; background: var(--t-superficie, #fff); color: var(--t-texto-suave, #7A6A5E); font-size: 10px; line-height: 1; }
	.caja-linea .mover-linea button:hover:not(:disabled) { background: var(--t-primario-suave, #E8F5EC); color: var(--t-enlace, #15803D); }
	.caja-linea .mover-linea button:disabled { opacity: .3; }
	.caja-linea.recien-movida { animation: recienMovida .6s ease; }
	@keyframes recienMovida { from { background: var(--t-primario-suave, #E8F5EC); } to { background: transparent; } }
	.caja-linea-cab .info { white-space: nowrap; }
	.caja-linea-cab .badge { background-color: var(--t-primario, #B4432E) !important; color: #fff !important; font-size: 12px; margin-left: 4px; vertical-align: 1px; }
	.caja-linea .nombre { font-weight: 700; color: var(--t-texto-fuerte, #2A1D17); font-size: 16px; line-height: 1.3; }
	.caja-linea a.editar { color: var(--t-texto, #3A2A22); border-bottom: 1px dashed var(--t-texto-tenue, #A89A8C); text-decoration: none; }
	.caja-linea .detalle-linea { font-size: 13px; color: var(--t-texto-suave, #7A6A5E); }
	.caja-linea .unitario { font-size: 12px; color: var(--t-texto-tenue, #A89A8C); display: none; }
	.caja-linea .precio, .caja-linea-cab .precio { width: 110px; text-align: right; color: var(--t-texto-suave, #7A6A5E); white-space: nowrap; }
	.caja-linea .precio { font-size: 16px; font-weight: 600; }
	.caja-linea .subtotal, .caja-linea-cab .subtotal { width: 110px; text-align: right; white-space: nowrap; }
	.caja-linea .subtotal { font-weight: 700; color: var(--t-texto-fuerte, #2A1D17); font-size: 17px; }
	.caja-linea .cantidad, .caja-linea-cab .cantidad { width: 132px; flex: 0 0 132px; text-align: center; }
	.caja-linea .cantidad .form-control, .caja-linea .cantidad .btn { height: 36px; }
	.caja-linea .cantidad .btn { font-size: 13px; }
	.caja-linea .cantidad .btn { border-color: var(--t-borde, #EADFD2); color: var(--t-texto-suave, #7A6A5E); }
	.caja-linea .cantidad input { text-align: center; padding: 4px; font-size: 17px; font-weight: 700; color: var(--t-texto-fuerte, #2A1D17); border-color: var(--t-borde, #EADFD2); -moz-appearance: textfield; }
	.caja-linea .cantidad input::-webkit-inner-spin-button, .caja-linea .cantidad input::-webkit-outer-spin-button { -webkit-appearance: none; margin: 0; }
	.caja-linea .quitar, .caja-linea-cab .quitar { width: 28px; flex: 0 0 28px; text-align: center; }
	.caja-linea .quitar { color: var(--t-peligro, #C9372C); background: none; border: 0; border-radius: 4px; padding: 4px; font-size: 16px; }
	.caja-linea .quitar:hover, .caja-linea .quitar:focus-visible { background: var(--t-peligro-fondo, #FCEAE9); }
	.caja-linea .quitar:focus-visible { outline: 2px solid currentColor; outline-offset: 1px; }
	.caja-carro-vacio { text-align: center; color: var(--t-texto-tenue, #A89A8C); padding: 60px 10px; }
	.caja-carro-vacio i { display: block; font-size: 44px; margin-bottom: 8px; color: #C9D3E0; }
	.caja-carro-pie { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 18px; border-top: 1px solid var(--t-borde-suave, #F0E8DD); background: var(--t-fondo-alt, #FBF8F3); }
	.caja-carro-pie select { width: 260px; max-width: 60%; border-radius: 6px; }
	.caja-carro-pie .total { font-size: 17px; font-weight: 600; color: var(--t-texto-suave, #7A6A5E); white-space: nowrap; }
	.caja-carro-pie .total b { color: var(--t-enlace, var(--t-primario, #B4432E)); font-size: 32px; font-weight: 800; margin-left: 6px; vertical-align: middle; }
	.caja-carro-pie select { height: 42px; font-size: 15px; font-weight: 600; }

	/* Panel lateral */
	.caja-venta-lateral .caja-tarjeta { padding: 16px 18px; }
	.caja-venta-lateral .form-control, .caja-venta-lateral .input-group-btn .btn { height: 44px; font-size: 16px; font-weight: 600; color: var(--t-texto-fuerte, #2A1D17); }
	.caja-venta-lateral .form-control::placeholder { font-weight: 400; color: var(--t-texto-tenue, #A89A8C); }
	.caja-venta-lateral .caja-cliente .btn { height: 44px; flex-basis: 44px; font-size: 15px; }
	/* El resumen ocupa el resto del alto y deja Cobrar al fondo, alineado con el total de la venta */
	/* v1.39.7 (pedido del usuario: el recuadro grande "se ve horrible"): el resumen ya no se estira; queda abajo con su alto,
	   pegado a Cobrar, y el espacio libre queda arriba, fuera de la tarjeta */
	.caja-venta-lateral .caja-resumen { flex: 0 0 auto; margin-top: auto; display: flex; flex-direction: column; }
	.caja-resumen .fila.total-pagar { margin-top: 8px; padding-top: 10px; border-top: 1px solid var(--t-borde-suave, #EEF0F3); font-size: 19px; }
	.caja-resumen .fila.total-pagar span:first-child { font-weight: 700; color: var(--t-texto-fuerte, #111827); }
	.caja-resumen .fila.total-pagar span:last-child { font-size: 24px; font-weight: 800; color: var(--t-enlace, #15803D); }
	.caja-resumen .caja-acciones { margin-top: auto; padding-top: 14px; }
	/* v1.39.6: total a pagar en grande, centrado en el espacio libre del resumen */
	.caja-total-grande { margin: auto 0; padding: 22px 16px; border-radius: 14px; text-align: center; background: var(--t-primario-suave, #E8F5EC);
		border: 1px dashed var(--t-primario-borde, #BBE3C8); display: flex; flex-direction: column; gap: 4px; }
	.caja-total-grande + .caja-acciones { margin-top: 0; }
	.caja-total-grande small { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .6px; color: var(--t-texto-suave, #6B7280); }
	.caja-total-grande b { font-size: 42px; line-height: 1.1; font-weight: 800; color: var(--t-enlace, #15803D); }
	.caja-total-grande span { font-size: 14px; color: var(--t-texto-suave, #4B5563); }
	.caja-total-grande.vacio b { color: var(--t-texto-tenue, #9CA3AF); }
	@media (max-height: 760px) { .caja-total-grande { padding: 12px; } .caja-total-grande b { font-size: 32px; } }
	.caja-venta-lateral .form-group { margin-bottom: 10px; }
	.caja-venta-lateral .form-group:last-child { margin-bottom: 0; }
	.caja-venta-lateral label { font-size: 12px; color: var(--t-texto-suave, #7A6A5E); text-transform: uppercase; letter-spacing: .3px; margin-bottom: 5px; font-weight: 700; }
	.caja-venta-lateral .form-control { border-radius: 6px; }
	.caja-cliente { display: flex; gap: 6px; }
	.caja-cliente input { flex: 1; min-width: 0; background: var(--t-superficie, #fff) !important; cursor: pointer; }
	.caja-cliente .btn { flex: 0 0 38px; border-radius: 6px; }
	.caja-cliente .btn[hidden] { display: none; }
	/* v1.24.16: ventana Cliente más grande, con la edición a la vista */
	#modalCliente .modal-dialog { width: 680px; max-width: calc(100vw - 24px); }
	#modalCliente:has(#tabNuevoCliente.active) .modal-dialog { width: min(1080px, calc(100% - 24px)); margin-inline: auto; }
	#modalCliente .modal-content { border: 0; border-radius: 14px; overflow: hidden; }
	.cli-cab { display: flex; align-items: center; gap: 12px; padding: 14px 18px; border-bottom: 1px solid var(--t-borde, #E5E7EB); background: var(--t-superficie, #fff); }
	.cli-cab-icono { width: 40px; height: 40px; border-radius: 12px; display: flex; align-items: center; justify-content: center; background: var(--t-primario-suave, #E8F5EC); color: var(--t-enlace, #15803D); font-size: 18px; }
	.cli-cab h4 { margin: 0; font-size: 18px; font-weight: 800; text-align: left; }
	.cli-cab small { display: block; font-size: 12px; color: var(--t-texto-tenue, #6B7280); }
	.cli-cab .close { margin-left: auto; font-size: 26px; }
	#modalCliente .modal-body { padding: 14px 18px 18px; }
	.cli-tabs > li > a { font-size: 15px; font-weight: 700; padding: 10px 16px; }
	.cli-tabs > li > a i { margin-right: 5px; }
	#modalCliente .tab-content { padding-top: 14px; }
	.cli-buscar { position: relative; }
	.cli-buscar i { position: absolute; left: 14px; top: 15px; color: var(--t-texto-tenue, #6B7280); }
	.cli-buscar input { height: 46px; padding-left: 38px; font-size: 16px; border-radius: 10px; }
	#resultadosCliente { max-height: 360px; overflow-y: auto; margin: 10px 0 0; }
	#resultadosCliente .list-group-item { display: flex; align-items: center; gap: 10px; padding: 11px 14px; font-size: 15px; }
	#resultadosCliente .cli-datos { flex: 1; min-width: 0; }
	#resultadosCliente .cli-datos b { display: block; }
	#resultadosCliente .cli-datos small { display: block; color: var(--t-texto-tenue, #6B7280); font-size: 12px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
	.btn-editar-cliente { flex: 0 0 auto; height: 36px; padding: 0 14px; border-radius: 9px; font-weight: 700; border: 1px solid var(--t-borde, #D1D5DB); background: var(--t-superficie, #fff); }
	.btn-editar-cliente:hover { background: #15803D; border-color: #15803D; color: #fff; }
	.btn-editar-cliente i { margin-right: 5px; }
	.cli-publico { flex: 0 0 auto; font-size: 11px; font-weight: 700; padding: 3px 9px; border-radius: 10px; background: var(--t-fondo-alt, #F3F4F6); color: var(--t-texto-suave, #4B5563); }
	#frmCliente label { font-size: 13px; font-weight: 700; }
	#frmCliente .cli-campos { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 245px), 1fr)); gap: 12px 16px; margin-bottom: 14px; }
	#frmCliente .cli-campos .form-group { margin: 0; min-inline-size: 0; }
	#frmCliente .form-control { height: 44px; font-size: 15px; border-radius: 8px; }
	#frmCliente .select2-container .select2-selection--single { height: 44px; border-radius: 8px; }
	#frmCliente .select2-container .select2-selection--single .select2-selection__rendered { line-height: 42px; font-size: 15px; }
	#frmCliente .select2-container .select2-selection--single .select2-selection__arrow { height: 42px; }
	.cli-editando { margin-bottom: 14px; padding: 10px 14px; border-radius: 10px; background: var(--t-aviso-fondo, #FFF6D6); border: 1px solid #F1DFA0; color: var(--t-oscuro-aviso, #5C4400); font-size: 14px; }
	.cli-editando[hidden] { display: none; }
	.cli-ayuda { color: var(--t-texto-tenue, #6B7280); font-size: 13px; }
	.cli-acciones { display: flex; justify-content: flex-end; gap: 8px; }
	.cli-acciones .btn { height: 44px; min-width: 130px; font-size: 15px; font-weight: 700; border-radius: 10px; }
	.caja-resumen .fila { display: flex; justify-content: space-between; color: var(--t-texto, #3A2A22); font-size: 17px; line-height: 2; }
	.caja-resumen .fila span:last-child { font-weight: 700; color: var(--t-texto-fuerte, #2A1D17); }
	.caja-resumen .fila.descuento, .caja-resumen .fila.descuento span:last-child { color: var(--t-peligro, #C9372C); }
	.caja-resumen .fila.total { border-top: 1px solid var(--t-borde-suave, #F0E8DD); margin-top: 6px; padding-top: 6px; color: var(--t-texto, #3A2A22); font-size: 16px; font-weight: 700; }
	.caja-acciones { display: flex; gap: 10px; }
	.caja-acciones #btnLimpiar { flex: 0 0 54px; border-radius: 8px; color: var(--t-texto-tenue, #A89A8C); }
	.caja-acciones #btnLimpiar { height: 56px; }
	.caja-acciones #btnEnviarMesa { flex: 1; font-size: 18px; font-weight: 600; border-radius: 8px; height: 56px; }
	.caja-acciones #btnCobrar { flex: 1; font-size: 20px; font-weight: 600; padding: 13px; border-radius: 8px; height: 56px; }
	.caja-acciones #btnPrecuenta { flex: 0 0 54px; height: 56px; border-radius: 8px; font-size: 18px; }
	/* Mesa sin pedido: solo se arma el pedido. Sin panel lateral (cobro, opciones) ni documento; "Enviar a mesa" va junto al total */
	#btnEnviarMesaBarra { display: none; align-items: center; gap: 8px; height: 50px; margin-left: auto; padding: 0 26px; border-radius: 10px; font-size: 17px; font-weight: 600; }
	.caja-venta.mesa-sin-pedido .caja-venta-lateral, .caja-venta.mesa-sin-pedido #cboDocumento { display: none !important; }
	.caja-venta.mesa-sin-pedido #btnEnviarMesaBarra { display: inline-flex; }
	/* Mesa sin pedido: la ★ va en la barra de búsqueda y abre (o cierra) el panel lateral solo con Favoritos; Pagar y Opciones no aplican */
	/* .btn.btn-fav-mesa: le gana al color del tema para .btn-default (la ★ va amarilla, igual que en el selector) */
	.caja-busqueda .btn.btn-fav-mesa { display: none; flex: 0 0 44px; width: 44px; height: 44px; padding: 0; align-items: center; justify-content: center;
		border: 1px solid var(--t-borde, #EADFD2); border-radius: 8px; background: var(--t-superficie, #fff); color: #E3A008; font-size: 18px; box-shadow: none; }
	.caja-busqueda .btn.btn-fav-mesa:hover, .caja-busqueda .btn.btn-fav-mesa:focus { background: var(--t-aviso-fondo, #FFF6E3); color: #C98A00; }
	.caja-busqueda .btn.btn-fav-mesa.is-activo, .caja-busqueda .btn.btn-fav-mesa.is-activo:hover, .caja-busqueda .btn.btn-fav-mesa.is-activo:focus {
		background: var(--t-primario, #B4432E); border-color: var(--t-primario, #B4432E); color: #fff; box-shadow: 0 4px 12px rgba(58, 42, 34, .16); }
	.caja-venta.mesa-sin-pedido .caja-busqueda .btn.btn-fav-mesa { display: inline-flex; }
	/* El tema pinta gris los íconos de .btn-default con !important (html body .btn-default i): la ★ sigue el color del botón */
	html body .caja-busqueda .btn.btn-fav-mesa i { color: inherit !important; }
	.caja-venta.mesa-sin-pedido.mesa-fav-abierto .caja-venta-lateral { display: flex !important; }
	.caja-venta.mesa-sin-pedido .caja-panel-selector { display: none; }
	/* Configuraciones > Modo de la caja web = Venta directa: las mesas con pedido de antes solo se cobran o anulan (sin productos nuevos ni cambio de mesa) */
	.caja-venta.mesa-modo-directa .caja-busqueda, .caja-venta.mesa-modo-directa #btnMoverMesa, .caja-venta.mesa-modo-directa #btnFavoritos { display: none !important; }
	.caja-mesas.solo-pendientes .leyenda-libre, .caja-mesas.solo-pendientes #btnOrganizarMesas { display: none !important; }
	.caja-mesas.solo-pendientes #mesasAyuda { color: var(--t-texto, #3A2A22); font-weight: 600; }
	.caja-num { text-align: right; white-space: nowrap; }

	/* Modal de productos por familia */
	.caja-familias { display: flex; flex-wrap: wrap; gap: 8px; padding: 12px 0; }
	.caja-familias .btn { white-space: nowrap; border-radius: 18px; font-size: 12px; padding: 6px 14px; }
	.caja-familias .btn-default { color: var(--t-texto, #3A2A22); border-color: var(--t-borde, #EADFD2); background: var(--t-fondo-alt, #FBF8F3); }
	.caja-familias .btn-default:hover { background: var(--t-primario-suave, var(--t-primario-suave, #FBEEE8)); }
	.caja-productos { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); grid-auto-rows: min-content; gap: 12px;
		overflow-y: auto; padding: 2px 4px 4px 2px; max-height: 58vh; }
	.caja-producto { border: 1px solid var(--t-borde, #EADFD2); border-radius: 10px; background: var(--t-superficie, #fff); cursor: pointer; min-height: 92px; padding: 12px 14px; position: relative;
		display: flex; flex-direction: column; justify-content: space-between; text-align: left; transition: border-color .15s, box-shadow .15s, transform .1s; }
	.caja-producto:hover, .caja-producto:focus { border-color: var(--t-primario, #B4432E); box-shadow: 0 4px 12px rgba(58, 42, 34,.10); outline: none; }
	.caja-producto:active { transform: scale(.97); }
	.caja-producto.agregado { border-color: var(--t-primario, #B4432E); background: var(--t-primario-suave, #FBEEE8); }
	.caja-producto .nombre { font-size: 12px; font-weight: 600; line-height: 1.35; color: var(--t-texto, #3A2A22); word-break: break-word; text-transform: uppercase; }
	.caja-producto .opciones { font-size: 11px; color: var(--t-texto-tenue, #A89A8C); margin-top: 3px; }
	.caja-producto .precio { font-weight: 700; font-size: 15px; color: var(--t-enlace, var(--t-primario, #B4432E)); margin-top: 8px; }
	/* Tarjetas con imagen del producto (o inicial cuando no tiene) */
	.caja-producto.con-foto { padding: 0 0 10px; overflow: hidden; display: flex; flex-direction: column; text-align: left; }
	.caja-producto.con-foto .foto { display: block; width: 100%; aspect-ratio: 4 / 3; background: var(--t-fondo-alt, #FBF8F3); border-bottom: 1px solid var(--t-borde, #EADFD2); margin-bottom: 8px; overflow: hidden; }
	.caja-producto.con-foto .foto img { width: 100%; height: 100%; object-fit: cover; display: block; }
	.caja-producto.con-foto .foto.sin-foto { display: flex; align-items: center; justify-content: center; font-size: 30px; font-weight: 700; color: var(--t-primario-borde, #EFD2C6); background: linear-gradient(135deg, #FBF7F1 0%, #F3ECE1 100%); }
	.caja-producto.con-foto .nombre, .caja-producto.con-foto .opciones, .caja-producto.con-foto .precio { padding: 0 12px; }
	.caja-producto.con-foto .precio { margin-top: auto; padding-top: 6px; }
	.caja-producto.con-foto .en-venta { z-index: 2; box-shadow: 0 2px 6px rgba(0,0,0,.2); }
	/* v1.106.0: «−» para quitar uno desde la grilla de productos */
	.caja-producto .quitar-uno { position: absolute; top: 6px; left: 6px; z-index: 2; width: 30px; height: 30px; border-radius: 50%;
		display: flex; align-items: center; justify-content: center; background: var(--t-superficie, #fff); color: var(--t-peligro, #c9372c);
		border: 1px solid var(--t-peligro, #c9372c); box-shadow: 0 2px 6px rgba(0,0,0,.18); font-size: 13px; cursor: pointer; }
	.caja-producto .quitar-uno:hover, .caja-producto .quitar-uno:focus { background: var(--t-peligro, #c9372c); color: #fff; outline: none; }
	.caja-producto .en-venta { position: absolute; top: 6px; right: 6px; background: var(--t-primario, #B4432E); color: #fff; border-radius: 10px; font-size: 11px; font-weight: 700; padding: 1px 7px; }
	.caja-vacio { color: var(--t-texto-tenue, #A89A8C); padding: 40px 10px; text-align: center; grid-column: 1 / -1; }
	.caja-vacio i { display: block; font-size: 36px; margin-bottom: 6px; }
	#modalProductos .modal-dialog { width: 92%; max-width: 1100px; }
	#modalProductos .modal-body { padding-top: 10px; }
	.modal-productos-pie { display: flex; align-items: center; justify-content: space-between; text-align: left; }
	/* El clearfix de Bootstrap (::before/::after) cuenta como elemento flex y descuadra el pie */
	.modal-productos-pie::before, .modal-productos-pie::after { display: none; }

	/* Celular: barra fija para ir a la venta cuando el carro queda abajo de los productos */
	.caja-barra-movil { display: none; }
	@media (max-width: 991px) {
		#panelCaja:has(#tabVenta.active) > .caja-barra-movil.visible { display: flex; position: fixed; inset: auto 0 0; z-index: 1030; align-items: center; justify-content: space-between; gap: 8px;
			background: var(--t-primario, #B4432E); color: #fff; border: 0; width: 100%; min-height: 48px; padding: 12px 16px; font-size: 16px; font-weight: 600;
			padding-bottom: calc(12px + env(safe-area-inset-bottom, 0px)); box-shadow: 0 -2px 8px rgba(0,0,0,.15); cursor: pointer; }
		.caja.con-barra:has(#tabVenta.active) { padding-bottom: calc(60px + env(safe-area-inset-bottom, 0px)); }
	}

	/* Tablas y paneles de las otras pestañas */
	.caja .table-bordered, .caja .table-bordered > thead > tr > th, .caja .table-bordered > tbody > tr > td { border-left: 0; border-right: 0; border-color: var(--t-borde-suave, #F0E8DD); }
	#tablaVentas tr.anulada td { color: #B4C0CF; text-decoration: line-through; }
	#tablaVentas tr.anulada td.acciones { text-decoration: none; }
	#tablaVentas tr.nc td.caja-num { color: var(--t-peligro, #C9372C); }
	/* Cabecera con botón a la derecha: en flex para que en celular el botón baje en vez de tapar el título */
	#tabVentas .panel-heading, #tabCierre .panel-heading { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px 12px; }
	#tabVentas .panel-heading::before, #tabVentas .panel-heading::after,
	#tabCierre .panel-heading::before, #tabCierre .panel-heading::after { display: none; }
	.caja-btn-titulo { flex: 0 0 auto; border-radius: 6px; }
	/* v1.61.0: motivo de "Pendiente SII" y ventana "Envíos al SII" */
	.dte-motivo { display: block; color: var(--t-peligro, #C9372C); font-size: 11px; white-space: normal; max-width: 280px; }
	.envios-dte-nota { color: var(--t-texto-tenue, #7A6A5C); margin-bottom: 10px; }
	.envios-dte-tabla tbody tr { cursor: pointer; }
	.envios-dte-tabla tbody tr.activo td { background: var(--t-fondo-alt, #FBF8F3); }
	.envios-dte-tabla td { vertical-align: middle !important; }
	.envios-dte-respuesta { max-height: 260px; overflow: auto; white-space: pre-wrap; word-break: break-all; font-size: 12px; margin: 10px 0 0; }
	#tabVentas .panel-heading .panel-title, #tabCierre .panel-heading .panel-title { flex: 1 1 220px; min-width: 0; }
	.dev-info { background: var(--t-fondo-alt, #FBF8F3); border: 1px solid var(--t-borde, #EADFD2); border-radius: 8px; padding: 10px 12px; margin-bottom: 12px; color: var(--t-texto, #3A2A22); }
	.dev-info b { font-size: 15px; }
	#devLineas td { vertical-align: middle; }
	#devLineas input { text-align: center; }
	#devLineas .dev-col-cant { width: 130px; }
	@media (max-width: 767px) { #devLineas .dev-col-cant { width: 80px; } }
	#devLineas tr.agotada td { color: #B4C0CF; }
	.caja-chk-imprimir { float: left; margin: 8px 0 0; }
	.caja-chk-imprimir .cbo-papel { margin-left: 8px; height: 24px; padding: 0 4px; }
	.caja-chk-comanda { margin-left: 16px !important; }
	/* Botón de mensaje para la comanda en cada línea del carro */
	.caja-linea .caja-btn-mensaje { display: inline-flex; align-items: center; justify-content: center; width: 26px; height: 26px; margin-left: 6px; border-radius: 8px;
		color: var(--t-texto-tenue, #A89A8C); border: 1px dashed var(--t-borde, #EADFD2); font-size: 13px; vertical-align: middle; text-decoration: none; }
	.caja-linea .caja-btn-mensaje:hover { color: var(--t-enlace, var(--t-primario, #B4432E)); border-color: var(--t-primario-borde, #EFD2C6); background: var(--t-primario-suave, #FBEEE8); }
	.caja-linea .caja-btn-mensaje.con-mensaje { color: var(--t-enlace, var(--t-primario, #B4432E)); border-style: solid; border-color: var(--t-primario-borde, #EFD2C6); background: var(--t-primario-suave, #FBEEE8); }
	.caja-frame-impresion { position: absolute; left: -10000px; top: 0; width: 400px; height: 600px; border: 0; }
	.caja-apertura { max-width: 460px; margin: 30px auto; }
	/* Sin caja abierta: de fondo la misma foto del login, oscurecida para que se lea la tarjeta (11-11-2026) */
	/* v1.65.1: "html body.caja-sin-abrir" y !important: el modo oscuro (tema-oscuro.css) pinta el fondo de toda página con
	   "html body .content-wrapper { background: ... !important }" y tapaba la foto */
	html body.caja-sin-abrir .content-wrapper {
		background: linear-gradient(rgba(20, 14, 10, .45), rgba(20, 14, 10, .45)),
			url("<?php echo base_url() ?>assets/dist/img/imgfondoo.jpg") center / cover no-repeat fixed !important;
	}
	body.caja-sin-abrir .caja-apertura { margin-top: 8vh; border: 0; box-shadow: 0 20px 60px rgba(0, 0, 0, .35); }
	.caja-apertura .icono { width: 88px; height: 88px; line-height: 88px; margin: 6px auto 14px; border-radius: 50%; background: var(--t-primario-suave, #FBEEE8);
		font-size: 48px; color: var(--t-enlace, var(--t-primario, #B4432E)); text-align: center; display: block; }
	.caja-apertura p.text-muted { font-size: 14px; line-height: 1.6; margin-bottom: 18px; }
	/* v1.72.2 (pedido del usuario: "los selects estaban bien, solo alinearlos y más bonitos"): sucursal y caja con select2,
	   cada opción en dos líneas (nombre y detalle); las cajas en uso salen en gris y no se pueden elegir */
	/* select2 3.4 copia la clase form-control del select al contenedor: se le quita el alto, borde y relleno de Bootstrap
	   (eso corría el texto hacia abajo); la flecha del sprite (que con más alto mostraba dos) se cambia por un chevron */
	.caja-apertura .select2-container, .caja-apertura .select2-container.form-control { width: 100%; height: auto; padding: 0; border: 0; box-shadow: none; background: transparent; }
	.caja-apertura .select2-container .select2-choice { display: block; height: 46px; line-height: 44px; border-radius: 10px; padding: 0 36px 0 12px; background: #fff; background-image: none;
		border: 1px solid var(--t-borde, #E6DED6); box-shadow: none; }
	.caja-apertura .select2-container-active .select2-choice, .caja-apertura .select2-dropdown-open .select2-choice { border-color: #1B7F3D; box-shadow: 0 0 0 3px rgba(27, 127, 61, .12); }
	.caja-apertura .select2-container .select2-choice .select2-chosen { margin-right: 0; line-height: 44px; }
	.caja-apertura .select2-container .select2-choice .select2-arrow { border-left: 0; background: transparent; background-image: none; width: 34px; }
	.caja-apertura .select2-container .select2-choice .select2-arrow b { background: none !important; text-align: center; line-height: 44px; color: var(--t-texto-suave, #7A6A5E); }
	.caja-apertura .select2-container .select2-choice .select2-arrow b:after { content: "\f107"; font-family: FontAwesome; font-size: 18px; }
	.ap-sel { display: flex; align-items: center; gap: 10px; min-width: 0; }
	.ap-sel i { flex: 0 0 18px; text-align: center; color: #1B7F3D; }
	.ap-sel .ap-sel-txt { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
	.ap-sel b { font-weight: 700; color: var(--t-texto-fuerte, #2A1D17); }
	.ap-sel small { margin-left: 6px; color: var(--t-texto-suave, #7A6A5E); font-size: 12px; }
	.ap-drop .select2-results { max-height: 300px; }
	.ap-drop .select2-results li { padding: 0; }
	.ap-drop .select2-results .select2-result-label { padding: 8px 12px; }
	.ap-op { display: flex; align-items: center; gap: 10px; }
	.ap-op i { flex: 0 0 18px; text-align: center; opacity: .7; }
	.ap-op span { display: flex; flex-direction: column; min-width: 0; line-height: 1.3; }
	.ap-op b { font-size: 14px; }
	.ap-op small { font-size: 12px; opacity: .75; white-space: normal; }
	.ap-drop .select2-disabled { background: #F4F4F4 !important; }
	.ap-drop .select2-disabled .ap-op { color: #9A9A9A; }
	.ap-op .ap-uso { margin-left: auto; padding: 2px 8px; border-radius: 10px; background: #ECECEC; color: #777; font-size: 11px; font-weight: 700; white-space: nowrap; }
	.caja-apertura .caja-control-info { margin-top: 8px; padding: 8px 10px; border-radius: 10px; background: var(--t-fondo-suave, #F7F3EE); }
	.caja-apertura .caja-control-info:empty { display: none; }
	.caja-apertura label, .caja-cierre-form label, .caja-mov-form label { font-size: 12px; color: var(--t-texto-suave, #7A6A5E); text-transform: uppercase; letter-spacing: .3px; font-weight: 700; margin-bottom: 5px; }
	.caja-apertura .input-group-addon, .caja-cierre-form .input-group-addon { font-weight: 700; }
	#fondoInicial, #efectivoContado { font-size: 22px; font-weight: 800; color: var(--t-texto-fuerte, #2A1D17); text-align: right; }
	#btnAbrirCaja, #btnCerrarCaja { border-radius: 8px; font-weight: 700; padding: 12px; }
	.caja-control-info { font-size: 13px; margin: 6px 0 0; }
	.caja-control-info i { margin-right: 4px; }

	/* Pestaña Ventas: estado vacío, acciones y montos legibles */
	.caja-tab-ayuda { display: block; font-size: 12px; font-weight: 400; color: var(--t-texto-tenue, #A89A8C); margin-top: 2px; text-transform: none; letter-spacing: 0; }
	.caja .panel-body.table-responsive { padding: 0; margin: 0; border: 0; }
	.caja .panel-body.table-responsive > .table { margin: 0; }
	.caja .panel-body.table-responsive > .table > thead > tr > th:first-child,
	.caja .panel-body.table-responsive > .table > tbody > tr > td:first-child { padding-left: 18px; }
	.caja .panel-body.table-responsive > .table > thead > tr > th:last-child,
	.caja .panel-body.table-responsive > .table > tbody > tr > td:last-child { padding-right: 18px; }
	.caja .panel-body.table-responsive > .table > thead > tr > th { font-size: 12px; color: var(--t-texto-suave, #7A6A5E); text-transform: uppercase; letter-spacing: .3px; padding-top: 10px; padding-bottom: 10px; }
	.caja .panel-body.table-responsive > .table > tbody > tr > td { padding-top: 10px; padding-bottom: 10px; }
	#tablaVentas td.caja-num, #tablaMovimientos td.caja-num { font-weight: 700; color: var(--t-texto-fuerte, #2A1D17); font-size: 14px; }
	#tablaVentas td.acciones { text-align: left; vertical-align: middle; }
	.caja-acciones-venta { display: grid; grid-template-columns: 30px 30px 84px max-content; gap: 4px; align-items: center; justify-items: start; }
	.caja-acciones-venta .btn-xs { border-radius: 5px; padding: 4px 8px; margin: 0 !important; }
	.caja-acciones-venta .accion-ticket,
	.caja-acciones-venta .accion-pdf { display: inline-flex; align-items: center; justify-content: center; width: 100%; min-height: 28px; padding-inline: 0; }
	.caja-acciones-venta .accion-ticket { grid-area: 1 / 1; }
	.caja-acciones-venta .accion-pdf { grid-area: 1 / 2; }
	.caja-acciones-venta :is(.reenviar, .devolver:not([data-anular])) { grid-area: 1 / 3; }
	.caja-acciones-venta :is(.anular, .devolver[data-anular], .label) { grid-area: 1 / 4; }

	@media (max-width: 767px) {
		.caja-acciones-venta { grid-template-columns: 36px 36px max-content; }
		.caja-acciones-venta :is(.anular, .devolver[data-anular], .label) { grid-area: 2 / 1 / 3 / -1; }
		.caja-acciones-venta .btn-xs { min-height: 36px; }
	}
	#tablaVentas td .label { font-size: 11px; }
	/* La fila "sin datos" que arma js.php (td con colspan) se ve como estado vacío */
	#tablaVentas td[colspan], #tablaMovimientos td[colspan] { padding: 44px 10px !important; color: var(--t-texto-tenue, #A89A8C); font-size: 14px; background: var(--t-superficie, #fff); }
	#tablaVentas td[colspan]::before, #tablaMovimientos td[colspan]::before { font-family: FontAwesome; display: block; font-size: 38px; color: #C9D3E0; margin-bottom: 8px; }
	#tablaVentas td[colspan]::before { content: "\f15c"; }
	#tablaMovimientos td[colspan]::before { content: "\f0d6"; }
	#tablaVentas tbody tr:hover td[colspan], #tablaMovimientos tbody tr:hover td[colspan] { background: var(--t-superficie, #fff); }

	/* Pestaña Créditos */
	.cred-clientes { margin-top: 10px; max-height: 520px; overflow-y: auto; }
	.cred-clientes .list-group-item { cursor: pointer; }
	.cred-clientes .list-group-item.active, .cred-clientes .list-group-item.active:hover { background: var(--t-primario-suave, #F3E7E3); color: inherit; border-color: #ddd; }
	.cred-clientes .cred-monto { float: right; font-weight: 700; }
	.cred-clientes .cred-vencido { color: var(--t-peligro, #C9372C); font-size: 11px; }
	.cred-resumen { display: flex; gap: 18px; flex-wrap: wrap; margin-bottom: 10px; }
	.cred-resumen div { background: var(--t-oscuro-fondo-alt, #F7F4F1); border-radius: 6px; padding: 6px 12px; }
	.cred-resumen small { display: block; color: var(--t-oscuro-texto-suave, #8A7B6E); }
	.cred-tabla td, .cred-tabla th { vertical-align: middle !important; }
	.cred-tabla tr.cred-vence td { background: var(--t-peligro-fondo, #FDF0EE); }
	.cred-tabla .cred-lineas td { background: var(--t-oscuro-fondo-alt, #FAFAFA); font-size: 12px; padding: 4px 8px 4px 40px !important; }
	.cred-tabla .cred-ver { cursor: pointer; color: var(--t-enlace, var(--t-primario, #B4432E)); }
	.cred-pago { border-top: 1px solid #eee; margin-top: 10px; padding-top: 12px; }
	.cred-pago .cred-total { font-size: 22px; font-weight: 700; }

	/* Pestaña Ingresos / Retiros */
	.caja-tipo-mov { display: flex; gap: 6px; background: var(--t-tinte-2, #F5EFE6); border-radius: 8px; padding: 4px; width: 100%; }
	.caja-tipo-mov label { flex: 1; text-align: center; margin: 0; border: 0 !important; border-radius: 6px !important; background: transparent; color: var(--t-texto-suave, #7A6A5E);
		padding: 9px 6px; text-transform: none; letter-spacing: 0; font-size: 14px; box-shadow: none !important; }
	.caja-tipo-mov label.active { background: var(--t-superficie, #fff); color: var(--t-texto-fuerte, #2A1D17); box-shadow: 0 1px 3px rgba(58, 42, 34,.15) !important; }
	.caja-tipo-mov label.active .fa-arrow-down { color: var(--t-enlace, var(--t-primario, #B4432E)); }
	.caja-tipo-mov label.active .fa-arrow-up { color: var(--t-peligro, #C9372C); }
	#montoMov { font-size: 18px; font-weight: 700; text-align: right; }
	#btnMovimiento { border-radius: 8px; padding: 10px; font-weight: 700; }
	#tablaMovimientos tbody td.caja-num:nth-child(3) { color: var(--t-enlace, var(--t-primario, #B4432E)); }
	#tablaMovimientos tbody td.caja-num:nth-child(4) { color: var(--t-peligro, #C9372C); }

	/* Pestaña Cierre. v1.82.0 (pedido del usuario: "más claro, lindo y limpio"): cifras clave arriba, grupos cortos, los ceros
	   en gris para que resalte lo que tiene movimiento, y a la derecha los pasos para contar y cerrar. */
	.cierre-cifras { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; margin-bottom: 18px; }
	.cierre-cifras > div { background: var(--t-fondo-alt, #FBF8F3); border: 1px solid var(--t-borde, #EADFD2); border-radius: 12px; padding: 12px 14px; min-width: 0; }
	.cierre-cifras small { display: block; font-size: 11px; font-weight: 700; color: var(--t-texto-suave, #7A6A5E); text-transform: uppercase; letter-spacing: .3px; }
	.cierre-cifras b { display: block; margin-top: 2px; font-size: 22px; font-weight: 800; color: var(--t-texto-fuerte, #2A1D17); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
	.cierre-cifras em { display: block; font-style: normal; font-size: 11px; color: var(--t-texto-tenue, #A89A8C); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
	.cierre-grupo + .cierre-grupo { margin-top: 16px; }
	.cierre-grupo h5 { margin: 0 0 4px; font-size: 12px; font-weight: 700; color: var(--t-texto-suave, #7A6A5E); text-transform: uppercase; letter-spacing: .3px; }
	.cierre-fila { display: flex; justify-content: space-between; align-items: baseline; gap: 12px; padding: 8px 2px; border-bottom: 1px solid var(--t-borde-suave, #F0E8DD); font-size: 14px; color: var(--t-texto, #3A2A22); }
	.cierre-fila:last-child { border-bottom: 0; }
	.cierre-fila > b { white-space: nowrap; font-weight: 700; color: var(--t-texto-fuerte, #2A1D17); }
	.cierre-fila > b small { font-weight: 600; color: var(--t-texto-tenue, #A89A8C); }
	.cierre-fila.cero, .cierre-fila.cero > b { color: var(--t-texto-tenue, #A89A8C); font-weight: 400; }
	.cierre-fila.resta > b { color: var(--t-peligro, #C9372C); }
	.cierre-fila .cierre-nota-fila { display: block; font-size: 11px; color: var(--t-texto-tenue, #A89A8C); }
	.cierre-fila .cierre-tenue { font-weight: 600; color: var(--t-texto-tenue, #A89A8C); }
	.cierre-vacio { padding: 8px 2px; font-size: 13px; color: var(--t-texto-tenue, #A89A8C); }
	.caja-cierre-form .cierre-paso { display: flex; gap: 12px; padding-bottom: 16px; margin-bottom: 16px; border-bottom: 1px dashed var(--t-borde, #EADFD2); }
	.caja-cierre-form .cierre-paso-num { flex: 0 0 28px; height: 28px; border-radius: 50%; background: var(--t-primario, #558B2F); color: #fff; font-weight: 800; font-size: 14px;
		display: flex; align-items: center; justify-content: center; margin-top: 1px; }
	.caja-cierre-form .cierre-paso-cuerpo { flex: 1; min-width: 0; }
	.caja-cierre-form .cierre-paso-cuerpo > label { display: block; margin: 0; font-size: 15px; text-transform: none; letter-spacing: 0; color: var(--t-texto-fuerte, #2A1D17); }
	.caja-cierre-form .cierre-nota { margin: 2px 0 10px; font-size: 12px; color: var(--t-texto-suave, #7A6A5E); }
	/* v1.121.0: aviso de qué contar en el cierre (no restar los retiros) */
	.caja-cierre-form .cierre-aviso-contar { display: flex; gap: 8px; margin: 0 0 10px; padding: 8px 10px; border-radius: 8px; border: 1px solid #FCD34D; background: #FFFBEB; color: #78350F; font-size: 12.5px; line-height: 1.45; }
	.caja-cierre-form .cierre-aviso-contar > i { color: #D97706; margin-top: 2px; }
	.caja-cierre-form #efectivoContado { text-align: right; font-size: 24px; font-weight: 800; }
	.caja-cierre-form .cierre-comprobante { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
	.caja-cierre-form .cierre-comprobante + .cierre-comprobante { margin-top: 8px; }
	.caja-cierre-form .cierre-comprobante > span { font-weight: 600; color: var(--t-texto, #3A2A22); min-width: 0; }
	.caja-cierre-form .cierre-comprobante > span small { display: block; font-weight: 400; font-size: 11px; color: var(--t-texto-tenue, #A89A8C); }
	.caja-cierre-form .cierre-comprobante .input-group { width: 190px; flex: 0 0 190px; }
	.caja-cierre-form .declarado { text-align: right; font-weight: 700; }
	.cierre-total { display: flex; justify-content: space-between; align-items: center; background: var(--t-fondo-alt, #FBF8F3); border: 1px solid var(--t-borde, #EADFD2);
		border-radius: 12px; padding: 12px 16px; margin-bottom: 14px; }
	.cierre-total span { font-size: 12px; font-weight: 700; color: var(--t-texto-suave, #7A6A5E); text-transform: uppercase; letter-spacing: .3px; }
	.cierre-total b { font-size: 26px; font-weight: 800; color: var(--t-texto-fuerte, #2A1D17); }
	.cierre-ayuda { font-size: 12px; color: var(--t-texto-tenue, #A89A8C); text-align: center; margin: 10px 0 0; }
	@media (max-width: 480px) {
		.cierre-cifras { gap: 6px; }
		.cierre-cifras > div { padding: 9px 10px; }
		.cierre-cifras small { font-size: 10px; letter-spacing: 0; }
		.cierre-cifras b { font-size: 17px; }
		.cierre-cifras em { display: none; }
		.caja-cierre-form .cierre-comprobante { flex-wrap: wrap; }
		.caja-cierre-form .cierre-comprobante .input-group { width: 100%; flex-basis: 100%; }
	}

	/* Totales con filas (devolución) */
	.caja-totales { background: var(--t-fondo-alt, #FBF8F3); border: 1px solid var(--t-borde, #EADFD2); border-radius: 10px; padding: 8px 14px; margin-top: 10px; }
	.caja-totales .fila { display: flex; justify-content: space-between; align-items: center; line-height: 1.9; color: var(--t-texto, #3A2A22); }
	.caja-totales .fila b { color: var(--t-texto-fuerte, #2A1D17); }
	.caja-totales .fila.total { font-size: 16px; font-weight: 700; color: var(--t-texto, #3A2A22); }
	.caja-totales .fila.total b { font-size: 22px; color: var(--t-peligro, #C9372C); }

	/* Modales */
	/* Cobro: montos arriba, formas de pago abajo a la izquierda y el monto a cargar a la derecha */
	#modalPago .modal-dialog { width: 94%; max-width: 860px; }
	#modalPago .modal-body { padding: 18px 20px; }
	.pago-montos { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin-bottom: 14px; }
	.pago-montos > div { background: var(--t-fondo-alt, #FBF8F3); border: 1px solid var(--t-borde, #EADFD2); border-radius: 10px; padding: 10px 14px; }
	.pago-montos small { display: block; font-size: 12px; font-weight: 700; color: var(--t-texto-suave, #7A6A5E); text-transform: uppercase; letter-spacing: .3px; }
	.pago-montos b { font-size: 26px; font-weight: 800; color: var(--t-texto-fuerte, #2A1D17); white-space: nowrap; }
	.pago-montos .total { background: var(--t-primario-suave, #FBEEE8); border-color: var(--t-primario-borde, #EFD2C6); }
	.pago-montos .total b { color: var(--t-enlace, var(--t-primario, #B4432E)); }
	.pago-montos .falta b { color: var(--t-peligro, #C9372C); }
	.pago-montos .falta.cubierto b { color: var(--t-texto-tenue, #A89A8C); }
	.pago-montos .vuelto b { color: var(--t-ok, #5E7F3A); }
	.pago-propina { background: var(--t-fondo-alt, #FBF8F3); border: 1px solid var(--t-borde, #EADFD2); border-radius: 10px; padding: 8px 12px; margin-bottom: 12px; }
	.pago-propina input[type=number] { width: 120px; display: inline-block; text-align: right; }
	.pago-agregados { border: 1px dashed var(--t-primario-borde, var(--t-primario-borde, #EFD2C6)); border-radius: 10px; padding: 6px 12px; margin-bottom: 16px; min-height: 52px; }
	.pago-agregados .vacio { color: var(--t-texto-tenue, #A89A8C); text-align: center; padding: 10px 0; }
	.pago-fila { display: flex; gap: 8px; align-items: center; padding: 6px 0; border-bottom: 1px solid var(--t-borde-suave, #F0E8DD); }
	.pago-fila:last-child { border-bottom: 0; }
	.pago-fila .nombre { flex: 1; font-size: 16px; font-weight: 700; color: var(--t-texto-fuerte, #2A1D17); }
	.pago-fila input { width: 150px; text-align: right; font-size: 18px; font-weight: 700; height: 40px; }
	.pago-cuerpo { display: flex; gap: 18px; }
	.pago-formas { flex: 0 0 38%; display: flex; flex-direction: column; gap: 8px; }
	.pago-formas .btn { text-align: left; font-size: 15px; font-weight: 700; padding: 11px 14px; border-radius: 8px; background: var(--t-superficie, #fff); color: var(--t-texto, #3A2A22); border: 1px solid var(--t-borde, #EADFD2); white-space: normal; }
	.pago-formas .btn:hover { border-color: var(--t-primario-borde, #EFD2C6); }
	.pago-formas .btn.activa { background: var(--t-primario, #B4432E); border-color: var(--t-primario, #B4432E); color: #fff; }
	.pago-formas .btn.cortesia { border-style: dashed; }
	.pago-formas .btn.cortesia.activa { background: var(--t-aviso-fondo, #FFF4DF); border-color: var(--t-aviso-borde, #F3DDB4); color: var(--t-aviso, #A66C25); }
	.pago-formas .btn .fa { width: 22px; }
	.pago-monto { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 10px; }
	.pago-monto label { font-size: 12px; font-weight: 700; color: var(--t-texto-suave, #7A6A5E); text-transform: uppercase; letter-spacing: .3px; margin: 0; }
	.pago-monto .input-group-addon { font-size: 20px; font-weight: 700; }
	#montoPago { height: 56px; font-size: 28px; font-weight: 800; text-align: right; color: var(--t-texto-fuerte, #2A1D17); }
	.pago-billetes { display: flex; flex-wrap: wrap; gap: 6px; }
	.pago-billetes .btn { flex: 1 1 70px; font-weight: 700; }
	#btnAgregarPago { font-size: 16px; font-weight: 700; padding: 10px; border-radius: 8px; }
	.btn-pago-exacto { font-size: 20px; font-weight: 800; padding: 14px; border-radius: 8px; margin-top: auto; }
	/* Venta directa: nombre de quien retira (opcional, 12-11-2026) */
	.pago-retira label small { font-weight: 400; text-transform: none; letter-spacing: 0; color: var(--t-texto-tenue, #A89A8C); }
	.pago-retira .form-control { height: 42px; font-size: 17px; font-weight: 700; }
	#modalPago .modal-footer .btn { border-radius: 8px; }
	@media (max-width: 767px) {
		.pago-montos { grid-template-columns: repeat(2, 1fr); }
		.pago-cuerpo { flex-direction: column; }
		.pago-montos b { font-size: 20px; }
	}
	.opcion-lista .checkbox { margin: 6px 0; }
	.opcion-lista .checkbox label { font-size: 14px; }
	.opcion-lista .valor { color: var(--t-enlace, var(--t-primario, #B4432E)); font-weight: bold; }
	/* v1.24.9: agregados e indicaciones en cuadrícula hacia el lado (antes una lista hacia abajo). Con muchos agregados o un
	   menú la ventana se ensancha (clase opciones-ancho, js.php abrirOpciones) */
	#modalOpciones.opciones-ancho .modal-dialog { width: 1080px; max-width: calc(100vw - 32px); }
	#listaAgregados, #listaMensajes { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 8px; }
	#listaAgregados { max-height: 52vh; overflow-y: auto; padding: 2px; }
	#listaAgregados .ag-item { display: flex; flex-direction: column; justify-content: center; min-height: 52px; padding: 6px 10px;
		border: 1px solid var(--t-borde, #E5E7EB); border-radius: 10px; background: var(--t-superficie, #fff); transition: border-color .12s, background .12s; }
	#listaAgregados .ag-item:hover { border-color: var(--t-primario-borde, #BBE3C9); }
	#listaAgregados .ag-item.marcado { border-color: #15803D; background: var(--t-primario-suave, #E8F5EC); }
	#listaAgregados .ag-item.bloqueado { opacity: .45; }   /* v1.30.3: máximo de agregados alcanzado */
	#listaAgregados .ag-item .checkbox { margin: 0; }
	#listaAgregados .ag-item .checkbox label { display: flex; align-items: baseline; gap: 6px; width: 100%; font-weight: 600; line-height: 1.25; cursor: pointer; }
	#listaAgregados .ag-item .valor { margin-left: auto; white-space: nowrap; font-size: 13px; }
	.opcion-lista .ag-item .ag-nota, #listaAgregados .ag-item .ag-nota { margin: 6px 0 2px; width: 100%; height: 30px; font-size: 13px; }
	/* v1.35.0: agregados agrupados por categoría (un cuadro por categoría) y agregados extra con costo */
	#listaAgregados.con-categorias { display: flex; flex-direction: column; gap: 10px; }
	#listaAgregados .ag-cat { border: 1px solid var(--t-borde, #E5E7EB); border-radius: 10px; padding: 8px 10px 10px; background: var(--t-fondo-alt, #FAFAF9); }
	#listaAgregados .ag-cat.completa { border-color: var(--t-primario-borde, #BBE3C9); }
	#listaAgregados .ag-cat-titulo { display: flex; align-items: baseline; justify-content: space-between; gap: 8px; margin-bottom: 8px; }
	#listaAgregados .ag-cat-titulo span { font-weight: 700; font-size: 14px; text-transform: uppercase; letter-spacing: .3px; color: var(--t-enlace, #15803D); }
	#listaAgregados .ag-cat-titulo small { color: var(--t-texto-suave, #6B7280); font-size: 12px; white-space: nowrap; }
	#listaAgregados .ag-cat.completa .ag-cat-titulo small { color: var(--t-enlace, #15803D); font-weight: 600; }
	/* 05-12-2026 (combos y tamaños): categoría con mínimo del producto sin cumplir, y opción sin stock (solo aviso) */
	#listaAgregados .ag-cat.falta .ag-cat-titulo small { color: var(--t-oscuro-peligro, #B91C1C); font-weight: 600; }
	.op-sin-stock { display: inline-block; padding: 0 6px; border-radius: 6px; font-size: 11px; font-weight: 700; line-height: 17px;
		color: var(--t-oscuro-peligro, #B91C1C); background: var(--t-peligro-suave, #FEE2E2); text-transform: none; }
	/* 05-12-2026: elegir el tamaño (Carta > Tamaños) */
	#modalVariantes .modal-dialog { max-width: 420px; }
	#modalVariantes .var-sub { margin-bottom: 10px; color: var(--t-texto-suave, #6B7280); font-size: 13px; }
	#modalVariantes .var-lista { display: grid; gap: 10px; }
	#modalVariantes .var-op { display: flex; align-items: center; justify-content: space-between; gap: 12px; width: 100%; min-height: 56px; padding: 10px 16px;
		border: 2px solid var(--t-borde, #EADFD2); border-radius: 12px; background: var(--t-superficie, #fff); font-size: 16px; font-weight: 700; text-align: left;
		color: var(--t-texto, #3A2A22); cursor: pointer; }
	#modalVariantes .var-op:hover, #modalVariantes .var-op:focus { border-color: var(--t-primario, #B4432E); background: var(--t-primario-suave, #FBEEE8); outline: none; }
	#modalVariantes .var-op small { display: block; font-size: 11.5px; font-weight: 400; color: var(--t-texto-suave, #6B7280); text-transform: uppercase; }
	#modalVariantes .var-op .var-precio { white-space: nowrap; color: var(--t-enlace, var(--t-primario, #B4432E)); }
	#modalVariantes .var-op .var-mas { display: block; font-size: 11.5px; font-weight: 600; color: var(--t-texto-suave, #6B7280); text-align: right; }
	/* v1.35.1: cada categoría en un cuadro de color, con su nombre */
	#listaAgregados .ag-cat { border-width: 2px; }
	#listaAgregados .ag-cat-titulo span { display: inline-block; padding: 2px 10px; border-radius: 8px; color: #fff !important; background: var(--ag-c); }
	#listaAgregados .ag-cat { border-color: var(--ag-c) !important; background: var(--ag-f); }
	.ag-color-0 { --ag-c: #15803D; --ag-f: #F0FDF4; }
	.ag-color-1 { --ag-c: #C2410C; --ag-f: #FFF7ED; }
	.ag-color-2 { --ag-c: #1D4ED8; --ag-f: #EFF6FF; }
	.ag-color-3 { --ag-c: #7E22CE; --ag-f: #FAF5FF; }
	.ag-color-4 { --ag-c: #BE123C; --ag-f: #FFF1F2; }
	.ag-color-5 { --ag-c: #0E7490; --ag-f: #ECFEFF; }
	.ag-color-otros { --ag-c: #6B7280; --ag-f: #F9FAFB; }
	#listaAgregados .ag-cat-lista { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 8px; }
	#listaAgregados .ag-extra-tag { display: inline-block; padding: 0 6px; border-radius: 9px; font-size: 11px; font-weight: 700; line-height: 17px;
		background: var(--t-aviso-fondo, #FEF3C7); color: var(--t-oscuro-aviso, #92400E); text-transform: uppercase; letter-spacing: .3px; }
	#listaAgregados .ag-item.es-extra { border-color: #F59E0B; background: var(--t-aviso-fondo, #FFFBEB); }
	#listaAgregados .ag-item.seria-extra { border-style: dashed; }
	.ag-extra-linea { color: var(--t-oscuro-aviso, #B45309); font-weight: 600; }
	#listaMensajes .checkbox { margin: 0; padding: 8px 10px 8px 34px; border: 1px solid var(--t-borde, #E5E7EB); border-radius: 10px; background: var(--t-superficie, #fff); }
	#listaMensajes .checkbox:has(input:checked) { border-color: #15803D; background: var(--t-primario-suave, #E8F5EC); }
	#modalAutorizacion { z-index: 1060; }

	/* Venta registrada */
	#modalVentaOk .modal-dialog { width: 92%; max-width: 440px; margin-top: 12vh; }
	.venta-ok { border: 0; border-radius: 14px; padding: 30px 28px 20px; text-align: center; box-shadow: 0 20px 50px rgba(0,0,0,.25); }
	.venta-ok-icono { width: 76px; height: 76px; margin: 0 auto 14px; border-radius: 50%; background: var(--t-primario-suave, #FBEEE8); color: var(--t-enlace, var(--t-primario, #B4432E)); font-size: 38px; line-height: 76px; }
	.venta-ok h3 { margin: 0 0 6px; font-size: 26px; font-weight: 800; color: var(--t-texto-fuerte, #2A1D17); }
	.venta-ok-doc { font-size: 16px; font-weight: 600; color: var(--t-texto-suave, #7A6A5E); margin-bottom: 16px; }
	.venta-ok-vuelto { background: var(--t-primario-suave, #FBEEE8); border: 1px solid var(--t-primario-borde, #EFD2C6); border-radius: 10px; padding: 12px; margin-bottom: 16px; font-size: 26px; font-weight: 800; color: var(--t-ok, #5E7F3A); }
	.venta-ok-vuelto:empty { display: none; }
	/* v1.24.0: armar el menú en la ventana de opciones */
	.menu-cat { margin-bottom: 12px; border: 1px solid var(--t-borde, #E5E7EB); border-radius: 10px; overflow: hidden; }
	.menu-cat-titulo { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 8px 12px; background: var(--t-fondo-alt, #F3F4F6); font-weight: 700; }
	.menu-cat-titulo small { font-weight: 600; color: var(--t-texto-tenue, #6B7280); }
	.menu-cat.completa .menu-cat-titulo small { color: var(--t-enlace, #15803D); }
	.menu-cat.falta .menu-cat-titulo small { color: var(--t-oscuro-peligro, #B91C1C); }
	.menu-op { display: flex; align-items: center; gap: 10px; padding: 7px 12px; border-top: 1px solid var(--t-borde-suave, #EEF0F3); cursor: pointer; }
	.menu-op .nombre { flex: 1; }
	.menu-op .adicional { font-size: 12px; font-weight: 700; color: var(--t-enlace, var(--t-primario-osc, #116632)); }
	.menu-op.elegida { background: var(--t-primario-suave, #E8F5EC); }
	.menu-op .menu-cant { display: inline-flex; align-items: center; gap: 4px; }
	.menu-op .menu-cant b { min-width: 18px; text-align: center; }
	.menu-op .menu-cant .btn { padding: 1px 7px; }
	/* v1.44.2 (pedido del usuario: "el máximo a elegir está muy pequeño"): el máximo de agregados en una etiqueta visible */
	.ag-encabezado { display: flex; align-items: center; flex-wrap: wrap; gap: 8px; font-size: 15px; }
	.ag-max-pill { display: inline-flex; align-items: center; padding: 3px 12px; border-radius: 999px; font-size: 14px; font-weight: 700;
		background: var(--t-primario-suave, #E8F5EC); color: var(--t-enlace, #15803D); border: 1px solid var(--t-primario-borde, #BBE3C8); }
	.ag-max-pill:empty { display: none; }
	#modalOpciones .ag-encabezado, .ag-encabezado { font-size: 16px; }
	h5.ag-encabezado #opcionesMaxAgregados.ag-max-pill { font-size: 15px; line-height: 1.3; padding: 5px 14px; }
	/* v1.39.7: comentario de cada producto elegido del menú o promo */
	.menu-op .menu-nota { flex: 0 1 260px; min-width: 120px; height: 30px; font-size: 13px; background: var(--t-superficie, #fff); }
	.caja-linea .detalle-linea.del-menu { color: var(--t-texto-suave, #4B5563); }
	/* v1.25.0: armar una promo de sushi (#modalSushi, js.php abrirSushi) */
	#modalSushi .modal-dialog { width: 1080px; max-width: calc(100vw - 24px); }
	#modalSushi .modal-body { background: var(--t-fondo, #F5F6F8); padding: 14px; }
	.su-avance { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 18px; background: var(--t-superficie, #fff); border: 1px solid var(--t-borde, #E5E7EB); border-radius: 12px; padding: 12px 14px; margin-bottom: 12px; }
	.su-cifra { display: flex; flex-direction: column; min-width: 92px; }
	.su-cifra small { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .3px; color: var(--t-texto-tenue, #6B7280); }
	.su-cifra b { font-size: 22px; line-height: 1.1; }
	.su-cifra.pendiente b { color: var(--t-oscuro-aviso, #B45309); }
	.su-cifra.pendiente.listo b { color: var(--t-enlace, #15803D); }
	.su-barra { flex: 1 1 220px; }
	.su-barra .progress { height: 14px; margin: 0; border-radius: 8px; background: var(--t-fondo-alt, #F3F4F6); }
	.su-barra .progress-bar { background: #15803D; transition: width .2s; }
	.su-barra small { display: block; margin-top: 4px; font-weight: 700; color: var(--t-texto-suave, #4B5563); }
	.su-cols { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.25fr); gap: 12px; align-items: start; }
	@media (max-width: 860px) { .su-cols { grid-template-columns: 1fr; } }
	.su-tarjeta { background: var(--t-superficie, #fff); border: 1px solid var(--t-borde, #E5E7EB); border-radius: 12px; padding: 12px; }
	.su-tarjeta + .su-tarjeta { margin-top: 12px; }
	.su-tit { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 10px; font-size: 13px; font-weight: 800; text-transform: uppercase; letter-spacing: .3px; color: var(--t-texto-suave, #4B5563); }
	.su-grupos { display: flex; flex-direction: column; gap: 8px; max-height: 46vh; overflow-y: auto; }
	.su-grupo { border: 1px solid var(--t-borde, #E5E7EB); border-radius: 10px; padding: 8px 10px; }
	.su-grupo.editando { border-color: #15803D; background: var(--t-primario-suave, #E8F5EC); }
	.su-grupo-cab { display: flex; align-items: center; gap: 8px; }
	.su-grupo-cab .su-pz { min-width: 52px; padding: 2px 8px; border-radius: 8px; background: var(--t-texto-fuerte, #111827); color: #fff; font-weight: 800; text-align: center; }
	.su-grupo-cab .su-env { flex: 1; font-weight: 800; }
	.su-grupo-cab .btn { padding: 3px 8px; }
	.su-grupo-det { margin-top: 4px; font-size: 13px; color: var(--t-texto-suave, #4B5563); }
	.su-grupo-det b { color: var(--t-enlace, var(--t-primario-osc, #116632)); }
	.su-vacio { padding: 18px 8px; text-align: center; color: var(--t-texto-tenue, #6B7280); }
	.su-sec { margin-bottom: 12px; }
	.su-sec-tit { display: flex; justify-content: space-between; font-weight: 700; margin-bottom: 6px; }
	.su-sec-tit small { font-weight: 600; color: var(--t-texto-tenue, #6B7280); }
	.su-sec-tit small.falta { color: var(--t-oscuro-peligro, #B91C1C); }
	.su-chips { display: flex; flex-wrap: wrap; gap: 6px; }
	.su-chip { border: 1px solid var(--t-borde, #E5E7EB); background: var(--t-superficie, #fff); border-radius: 18px; padding: 6px 12px; font-weight: 600; cursor: pointer; user-select: none; }
	.su-chip:hover { border-color: var(--t-primario-borde, #BBE3C9); }
	.su-chip.on { border-color: #15803D; background: #15803D; color: #fff; }
	.su-chip.off { opacity: .45; cursor: not-allowed; }
	.su-chip small { font-weight: 700; opacity: .85; }
	.su-piezas { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
	.su-piezas input { width: 76px; height: 36px; text-align: center; font-size: 18px; font-weight: 800; }
	.su-piezas .btn { height: 36px; min-width: 36px; font-weight: 700; }
	.su-editor-pie { display: flex; gap: 8px; justify-content: flex-end; border-top: 1px solid var(--t-borde-suave, #EEF0F3); padding-top: 10px; }
	.su-extra { display: flex; align-items: center; gap: 8px; padding: 6px 0; border-top: 1px solid var(--t-borde-suave, #EEF0F3); }
	.su-extra:first-child { border-top: 0; }
	.su-extra .nombre { flex: 1; font-weight: 600; }
	.su-extra .btn { padding: 1px 8px; }
	.su-extra b.q { min-width: 20px; text-align: center; }
	.caja-linea .detalle-linea .del-sushi { display: block; color: var(--t-texto-suave, #4B5563); }
	.su-grupo-nota { margin-top: 3px; font-size: 13px; font-style: italic; color: var(--t-texto-fuerte, #111827); }   /* v1.26.1 */
	.caja-linea.enviada.hijo-menu { padding-left: 22px; opacity: .85; }
	.caja-linea.enviada.hijo-menu .nombre { font-weight: 500; }

	/* v1.23.0: modal del vuelto */
	.vuelto-modal { border: 0; border-radius: 14px; padding: 26px 24px 18px; text-align: center; box-shadow: 0 20px 50px rgba(0,0,0,.25); }
	.vuelto-icono { width: 64px; height: 64px; margin: 0 auto 10px; border-radius: 50%; background: var(--t-primario-suave, #E8F5EC); color: var(--t-enlace, #15803D); font-size: 30px; line-height: 64px; }
	.vuelto-etiqueta { font-size: 14px; font-weight: 700; text-transform: uppercase; letter-spacing: .5px; color: var(--t-texto-suave, #4B5563); }
	.vuelto-monto { font-size: 46px; font-weight: 800; line-height: 1.1; margin: 4px 0 14px; color: var(--t-enlace, var(--t-primario-osc, #116632)); }
	.vuelto-detalle { display: flex; gap: 8px; margin-bottom: 12px; }
	.vuelto-detalle > div { flex: 1; padding: 8px; border: 1px solid var(--t-borde, #E5E7EB); border-radius: 10px; background: var(--t-fondo-alt, #F3F4F6); }
	.vuelto-detalle span { display: block; font-size: 12px; color: var(--t-texto-tenue, #6B7280); }
	.vuelto-detalle b { font-size: 17px; color: var(--t-texto-fuerte, #111827); }
	.vuelto-imprimiendo { font-size: 13px; color: var(--t-texto-tenue, #6B7280); margin-bottom: 12px; }
	.vuelto-imprimiendo.listo { color: var(--t-enlace, #15803D); }
	/* Con el vuelto en pantalla no se tapa con "Imprimiendo…": la ventana del vuelto ya lo dice */
	body.vuelto-abierto #bloqueoImpresion { display: none; }
	.venta-ok-acciones { display: flex; gap: 10px; margin-bottom: 10px; }
	.venta-ok-acciones .btn { flex: 1; padding: 10px; font-weight: 700; border-radius: 8px; border-color: var(--t-borde, #EADFD2); color: var(--t-texto, #3A2A22); }
	.venta-ok-acciones .btn:hover { border-color: var(--t-primario, #B4432E); color: var(--t-enlace, var(--t-primario, #B4432E)); background: var(--t-superficie, #fff); }
	.venta-ok-acciones .fa { margin-right: 4px; }
	#btnNuevaVenta { font-size: 18px; font-weight: 700; padding: 13px; border-radius: 8px; }
	#btnNuevaVenta:focus { outline: none; box-shadow: 0 0 0 4px rgba(180, 67, 46,.3); }
	.venta-ok-ayuda { font-size: 12px; color: var(--t-texto-tenue, #A89A8C); margin-top: 8px; }
	.modal-header.btn-success .close { color: var(--t-texto-tenue, #A89A8C); opacity: 1; text-shadow: none; }

	@media (max-width: 991px) {
		.caja-venta { flex-direction: column; }
		.caja-venta-lateral { flex-basis: auto; min-width: 0; max-width: none; overflow: visible; }
		.caja-busqueda { flex-wrap: wrap; }
		.caja-busqueda .caja-buscar { flex-basis: 100%; }
		.caja-busqueda select { flex: 1; width: auto; }
		.caja-productos { max-height: 55vh; }
		.caja-estado { margin-left: 0; width: 100%; border-top: 1px solid var(--t-borde-suave, #F0E8DD); }
		/* Movimientos y Cierre apilados: separar las columnas */
		#tabMovimientos .col-md-4 .panel, #tabCierre .col-md-6 .panel { margin-bottom: 16px; }
	}
	@media (max-width: 767px) {
		.cierre-kpis { grid-template-columns: 1fr 1fr; }
		.cierre-kpis .cierre-diferencia { grid-column: 1 / -1; }
		.caja-tabs { flex-wrap: nowrap; overflow-x: auto; -webkit-overflow-scrolling: touch; width: 100%; }
		.caja-tabs > li > a { white-space: nowrap; }
	}
	@media (min-width: 992px) {
		/* El alto lo fija ajustarAltoVenta() en js.php */
		.caja-venta.alto-fijo .caja-lineas { max-height: none; }
	}
	@media (max-width: 480px) {
		.caja-tabs > li > a { padding: 10px 8px; font-size: 12px; }
		.caja-productos { grid-template-columns: repeat(2, minmax(0, 1fr)); }
	}

	/* ===== Capa final "Perla y azul" (estilo mockup): tarjetas blancas radio 14px, borde #EADFD2 sobre fondo perla ===== */
	.caja-barra, .caja-tarjeta, .caja .panel { background: var(--t-superficie, #fff); border: 1px solid var(--t-borde, #EADFD2); border-radius: 14px; box-shadow: var(--t-sombra, 0 1px 2px rgba(58, 42, 34,.05)); }
	.caja-tabs > li > a { color: var(--t-texto-suave, #7A6A5E); }
	.caja-tabs > li > a:hover { color: var(--t-texto, #3A2A22); }
	.caja-tabs > li > a i { color: var(--t-texto-tenue, #A89A8C); }
	.caja-tabs > li.active > a i { color: var(--t-enlace, var(--t-primario, #B4432E)); }
	.caja-estado small, .caja-tarjeta-titulo, .caja-venta-lateral label { color: var(--t-texto-suave, #7A6A5E); }
	.caja-estado b { color: var(--t-texto, #3A2A22); }
	.caja-estado .ok b { color: var(--t-enlace, var(--t-primario, #B4432E)); }
	/* Buscador: tarjeta blanca, input sobre fondo alterno */
	.caja-busqueda { background: var(--t-superficie, #fff); border-radius: 14px; }
	.caja-buscar input { background: var(--t-fondo-alt, #FBF8F3); border-color: var(--t-borde, #EADFD2); color: var(--t-texto, #3A2A22); }
	.caja-buscar input:focus { background: var(--t-superficie, #fff); }
	.caja-busqueda select, .caja-carro-pie select { border-color: var(--t-borde, #EADFD2); color: var(--t-texto, #3A2A22); }
	.caja-resultados { border-color: var(--t-borde, #EADFD2); border-radius: 12px; box-shadow: var(--t-sombra-alta, 0 12px 32px rgba(58, 42, 34,.14)); }
	/* Cabecera del carro: blanca, mayúsculas pequeñas en gris */
	.caja-linea-cab { background: var(--t-superficie, #fff); border-bottom: 1px solid var(--t-borde, #EADFD2); font-size: 11px; color: var(--t-texto-suave, #7A6A5E); letter-spacing: .5px; }
	.caja-linea:hover { background: var(--t-fondo-alt, #FBF8F3); }
	.caja-linea .nombre, .caja-linea .subtotal { color: var(--t-marino, #3A2A22); }
	.caja-carro-pie { background: var(--t-fondo-alt, #FBF8F3); border-top-color: var(--t-borde, #EADFD2); }
	/* Total destacado: fondo azul suave y cifra azul */
	.caja-carro-pie .total { background: var(--t-primario-suave, #FBEEE8); border: 1px solid var(--t-primario-borde, #EFD2C6); border-radius: 12px; padding: 4px 14px; color: var(--t-texto-suave, #7A6A5E); }
	.caja-carro-pie .total b { color: var(--t-enlace, var(--t-primario, #B4432E)); }
	.caja-venta-lateral .caja-resumen { background: var(--t-superficie, #fff); }
	.caja-resumen .fila { color: var(--t-texto-suave, #7A6A5E); }
	.caja-resumen .fila span:last-child { color: var(--t-marino, #3A2A22); }
	.caja-resumen .fila.descuento, .caja-resumen .fila.descuento span:last-child { color: var(--t-peligro, #C9372C); }
	.caja-venta-lateral [data-tipo-desc].active { background: var(--t-primario-suave, #FBEEE8); border-color: var(--t-primario-borde, #EFD2C6); color: var(--t-enlace, var(--t-primario, #B4432E)); box-shadow: none; }
	/* Modal de productos */
	.caja-familias .btn-default { background: var(--t-superficie, #fff); border-color: var(--t-borde, #EADFD2); color: var(--t-texto, #3A2A22); }
	.caja-familias .btn-default:hover { background: var(--t-primario-suave, #FBEEE8); border-color: var(--t-primario-borde, #EFD2C6); }
	.caja-productos { background: var(--t-fondo, #F6F1E8); border-radius: 14px; padding: 10px; }
	.caja-producto { border-color: var(--t-borde, #EADFD2); border-radius: 12px; }
	.caja-producto:hover, .caja-producto:focus, .caja-producto.agregado { border-color: var(--t-primario-borde, #EFD2C6); }
	.caja-producto.agregado { background: var(--t-primario-suave, #FBEEE8); }
	.caja-producto .nombre { color: var(--t-marino, #3A2A22); }
	/* Cuadros de cifras: neutros en fondo alterno; los destacados en azul suave */
	.cierre-kpis > div, .caja-totales, .pago-montos > div, .pago-propina, .dev-info { background: var(--t-fondo-alt, #FBF8F3); border-color: var(--t-borde, #EADFD2); border-radius: 12px; }
	.pago-montos .total { background: var(--t-primario-suave, #FBEEE8); border-color: var(--t-primario-borde, #EFD2C6); }
	.cierre-kpis .cierre-diferencia { background: var(--t-superficie, #fff); border-color: var(--t-primario-borde, #EFD2C6); }
	.pago-formas .btn { background: var(--t-superficie, #fff); border-color: var(--t-borde, #EADFD2); color: var(--t-texto, #3A2A22); border-radius: 10px; }
	.pago-formas .btn:hover { background: var(--t-fondo-alt, #FBF8F3); border-color: var(--t-primario-borde, #EFD2C6); }
	.pago-formas .btn.activa, .pago-formas .btn.activa:hover { background: var(--t-primario, #B4432E); border-color: var(--t-primario, #B4432E); color: #fff; }
	.pago-formas .btn.cortesia.activa, .pago-formas .btn.cortesia.activa:hover { background: var(--t-aviso-fondo, #FFF4DF); border-color: var(--t-aviso-borde, #F3DDB4); color: var(--t-aviso, #A66C25); }
	.pago-billetes .btn { background: var(--t-superficie, #fff); border-color: var(--t-borde, #EADFD2); color: var(--t-texto, #3A2A22); }
	.pago-billetes .btn:hover { background: var(--t-primario-suave, #FBEEE8); border-color: var(--t-primario-borde, #EFD2C6); color: var(--t-enlace, var(--t-primario, #B4432E)); }
	.venta-ok-vuelto { color: var(--t-enlace, var(--t-primario, #B4432E)); }
	.venta-ok h3 { color: var(--t-marino, #3A2A22); }
	/* Tablas de las pestañas: cabecera blanca en mayúsculas pequeñas gris */
	.caja .panel-body.table-responsive > .table > thead > tr > th, #devLineas > thead > tr > th { background: var(--t-superficie, #fff) !important; color: var(--t-texto-suave, #7A6A5E) !important; font-size: 11px; font-weight: 700;
		text-transform: uppercase; letter-spacing: .5px; border-bottom: 1px solid var(--t-borde, #EADFD2) !important; }
	.caja .panel-heading h4, .caja .panel-heading .panel-title { color: var(--t-marino, #3A2A22); }
	.caja-tab-ayuda { color: var(--t-texto-tenue, #A89A8C); }
	.cierre-tabla td { color: var(--t-texto-suave, #7A6A5E); }
	.cierre-tabla td:last-child { color: var(--t-marino, #3A2A22); }
	.cierre-tabla tr.info td { background: var(--t-primario-suave, #FBEEE8) !important; color: var(--t-marino, #3A2A22); }

	/* Ancho reducido por la barra lateral (contenido ≈ ventana - 232 - 56 px): columnas más compactas */
	@media (min-width: 992px) and (max-width: 1439px) {
		.caja-venta-lateral { flex-basis: 30%; min-width: 300px; }
		.caja-venta-lateral .caja-tarjeta { padding: 14px 16px; }
		.caja-busqueda select { width: 150px; flex: 0 0 150px; }
		.caja-linea, .caja-linea-cab { padding-left: 14px; padding-right: 14px; gap: 8px; }
		.caja-linea .precio, .caja-linea-cab .precio { width: 88px; }
		.caja-linea .subtotal, .caja-linea-cab .subtotal { width: 96px; }
		.caja-linea .cantidad, .caja-linea-cab .cantidad { width: 116px; flex-basis: 116px; }
		.caja-linea .nombre { font-size: 15px; }
		.caja-carro-pie select { width: 220px; }
		.caja-carro-pie .total b { font-size: 26px; }
		.caja-acciones #btnCobrar { font-size: 18px; }
		.caja-estado { gap: 6px 16px; }
		.pago-montos b { font-size: 22px; }
		.cierre-kpis b, .cierre-kpis span#lblDiferencia { font-size: 18px; }
	}
	/* 992-1199 px: el contenido queda en ~700-900 px; se oculta la columna Precio (el unitario va bajo el nombre) */
	@media (min-width: 992px) and (max-width: 1199px) {
		.caja-venta-lateral { min-width: 280px; }
		.caja-busqueda { flex-wrap: wrap; }
		.caja-busqueda .caja-buscar { flex-basis: 100%; }
		.caja-busqueda select { flex: 1; width: auto; }
		.caja-linea-cab .precio, .caja-linea .precio { display: none; }
		.caja-linea .unitario { display: block; }
		.caja-carro-pie select { width: auto; flex: 1 1 140px; min-width: 0; }
		.cierre-kpis { grid-template-columns: 1fr 1fr; }
		.cierre-kpis .cierre-diferencia { grid-column: 1 / -1; }
	}

	/* Datos de la factura (al cobrar con factura) */
	#modalFactura .fac-cliente { display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 10px; margin-bottom: 14px; padding: 10px 12px;
		border-radius: 10px; background: var(--t-fondo-alt, #FBF8F3); font-size: 14px; }
	#modalFactura .fac-cliente b { color: var(--t-texto-fuerte, #2A1D17); }
	#modalFactura .fac-solicita { margin-top: 4px; padding: 10px 12px 0; border: 1px solid var(--t-borde, #EADFD2); border-radius: 10px; }
	#modalFactura .fac-solicita legend { width: auto; margin: 0 0 4px; padding: 0 6px; border: 0; font-size: 13px; font-weight: 700; color: var(--t-texto, #3A2A22); }
	#modalFactura label { font-size: 12px; text-transform: uppercase; letter-spacing: .3px; color: var(--t-texto-suave, #7A6A5E); }
	#modalFactura .form-group.has-error .form-control { border-color: #C9372C; }
	/* Listas del cliente (12-11-2026): se elige de la lista; "Otro…" muestra los campos para escribirlo */
	#modalFactura [hidden] { display: none !important; }
	#modalFactura .fac-otro { margin-top: 6px; }
	#modalFactura .fac-guardar { margin: 4px 0 0; }
	#modalFactura .fac-guardar label { text-transform: none; letter-spacing: 0; font-size: 13px; color: var(--t-texto, #3A2A22); }

	/* Modal de productos: interruptor tipo iOS "Cerrar al seleccionar" junto a Listo */
	.modal-productos-pie { flex-wrap: wrap; gap: 10px; }
	.modal-productos-acciones { display: flex; align-items: center; gap: 16px; margin-left: auto; }
	.caja-switch { position: relative; display: inline-flex; align-items: center; gap: 9px; margin: 0; font-weight: 600; font-size: 13px;
		color: var(--t-texto-suave, #7A6A5E); cursor: pointer; -webkit-user-select: none; user-select: none; }
	.caja-switch input { position: absolute; opacity: 0; width: 1px; height: 1px; margin: 0; pointer-events: none; }
	.caja-switch-pista { position: relative; flex: 0 0 46px; width: 46px; height: 28px; border-radius: 14px; background: #D8D2CA; transition: background .2s; }
	.caja-switch-pista::after { content: ""; position: absolute; top: 2px; left: 2px; width: 24px; height: 24px; border-radius: 50%; background: var(--t-superficie, #fff);
		box-shadow: 0 2px 4px rgba(0, 0, 0, .25); transition: transform .2s; }
	.caja-switch input:checked + .caja-switch-pista { background: #15803D; }
	.caja-switch input:checked + .caja-switch-pista::after { transform: translateX(18px); }
	.caja-switch input:focus-visible + .caja-switch-pista { box-shadow: 0 0 0 3px var(--t-primario-borde, #BBE3C9); }
	.caja-switch input:checked ~ .caja-switch-texto { color: var(--t-texto, #3A2A22); }

	/* Botón solo ícono junto al buscador: Productos (F2). Favoritos (★) va en el selector del panel lateral */
	.caja-busqueda .btn-icono { flex: 0 0 44px; width: 44px; padding: 0; font-size: 18px; }
	.caja-familias .caja-familia-fav i { color: #E3A008; margin-right: 2px; }
	/* v1.30.3: subfamilias de la familia elegida, debajo de las familias */
	.caja-subfamilias { padding-top: 0; margin-top: -4px; }
	.caja-subfamilias .btn { font-size: 11px; padding: 4px 12px; }
	.caja-subfamilias .caja-sub-titulo { align-self: center; font-size: 12px; color: var(--t-texto-suave, #7A6A5E); margin-right: 2px; }
	.caja-familias .caja-familia-fav.btn-success i { color: #fff; }

	/* Ingresos / Retiros, Créditos y Cierre se abren desde el panel Opciones: arriba solo se ven mientras están abiertas.
	   En modo "solo mesas" sin mesa elegida no se ve la venta (ni su panel), y ahí quedan visibles arriba (js.php). */
	.caja-tabs > li.caja-tab-opcion:not(.active) { display: none; }
	.caja-tabs.mostrar-opciones > li.caja-tab-opcion { display: block; }
	html body .caja-tabs > li.caja-tab-oculta { display: none !important; }

	/* Paneles laterales de la venta: selector Pagar / Opciones; se ve un panel a la vez y entra deslizándose */
	.caja-venta-lateral { overflow-x: hidden; }
	.caja-panel-selector { flex: 0 0 auto; display: flex; gap: 4px; padding: 4px; background: var(--t-superficie, #fff); border: 1px solid var(--t-borde, #EADFD2);
		border-radius: 14px; box-shadow: var(--t-sombra, 0 1px 2px rgba(58, 42, 34, .05)); }
	.caja-panel-selector button { flex: 1 1 0; display: flex; align-items: center; justify-content: center; gap: 8px; height: 44px; padding: 0 10px;
		border: 0; border-radius: 10px; background: transparent; color: var(--t-texto-suave, #7A6A5E); font-size: 15px; font-weight: 600;
		cursor: pointer; transition: background .15s, color .15s; }
	.caja-panel-selector button:hover { background: var(--t-fondo-alt, #FBF8F3); color: var(--t-texto, #3A2A22); }
	.caja-panel-selector button.active { background: var(--t-primario, #B4432E); color: #fff; box-shadow: 0 4px 12px rgba(58, 42, 34, .16); }
	.caja-panel-selector button:focus { outline: none; }
	.caja-panel-selector button:focus-visible { outline: 2px solid var(--t-primario-borde, #EFD2C6); outline-offset: 2px; }
	.caja-panel { display: none; flex: 1 0 auto; flex-direction: column; gap: 12px; }
	.caja-panel.activo { display: flex; -webkit-animation: cajaPanelEntra .22s ease-out both; animation: cajaPanelEntra .22s ease-out both; }
	.caja-panel.activo.desde-izq { -webkit-animation-name: cajaPanelEntraIzq; animation-name: cajaPanelEntraIzq; }
	@keyframes cajaPanelEntra { from { opacity: 0; transform: translateX(28px); } to { opacity: 1; transform: none; } }
	@keyframes cajaPanelEntraIzq { from { opacity: 0; transform: translateX(-28px); } to { opacity: 1; transform: none; } }
	@media (prefers-reduced-motion: reduce) { .caja-panel.activo { -webkit-animation: none; animation: none; } }

	/* Panel Opciones: accesos grandes, de a dos por fila */
	.caja-opciones { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
	.caja-opcion { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 3px; min-height: 124px; padding: 14px 10px;
		border: 1px solid var(--t-borde, #EADFD2); border-radius: 14px; background: var(--t-superficie, #fff); color: var(--t-texto, #3A2A22); text-align: center;
		cursor: pointer; transition: border-color .15s, background .15s, transform .15s; }
	.caja-opcion:hover { background: var(--t-fondo-alt, #FBF8F3); border-color: var(--t-primario-borde, #EFD2C6); transform: translateY(-1px); }
	.caja-opcion:focus { outline: none; }
	.caja-opcion:focus-visible { outline: 2px solid var(--t-primario-borde, #EFD2C6); outline-offset: 2px; }
	.caja-opcion i { display: inline-block; width: 50px; height: 50px; line-height: 50px; margin-bottom: 6px; border-radius: 50%; font-size: 22px; text-align: center;
		background: var(--t-primario-suave, #FBEEE8); color: var(--t-enlace, var(--t-primario, #B4432E)); }
	.caja-opcion[data-abrir="ingreso"] i { background: var(--t-oscuro-primario-suave, #E9F1DF); color: var(--t-enlace, #46672A); }
	.caja-opcion[data-abrir="retiro"] i { background: var(--t-peligro-fondo, #FBE9E6); color: var(--t-oscuro-peligro, #A63A2B); }
	.caja-opcion[data-abrir="creditos"] i { background: var(--t-aviso-fondo, #FFF4DF); color: var(--t-oscuro-aviso, #9A6B12); font-size: 26px; }
	.caja-opcion[data-abrir="cierre"] i { background: var(--t-oscuro-fondo-alt, #F3EEE7); color: var(--t-oscuro-texto, #5A4436); font-size: 26px; }
	.caja-opcion b { font-size: 15px; font-weight: 700; color: var(--t-texto-fuerte, #2A1D17); }
	.caja-opcion small { font-size: 12px; line-height: 1.3; color: var(--t-texto-suave, #7A6A5E); }

	/* ===== Panel Favoritos (botón ★ del selector): sale desde la derecha, como Pagar y Opciones ===== */
	/* ★ del selector: solo ícono, a la izquierda de Pagar; marcado igual que Pagar y Opciones cuando el panel está abierto */
	.caja-panel-selector .sel-fav { flex: 0 0 52px; padding: 0; color: #E3A008; font-size: 18px; }
	.caja-panel-selector .sel-fav:hover { background: var(--t-aviso-fondo, #FFF6E3); color: #C98A00; }
	.caja-panel-selector .sel-fav.is-activo { background: var(--t-primario, #B4432E); color: #fff; box-shadow: 0 4px 12px rgba(58, 42, 34, .16); }
	.caja-favoritos { display: flex; flex-direction: column; flex: 1 0 auto; }
	/* Escritorio (alto fijo): la cabecera queda quieta y solo la lista hace scroll */
	.caja-venta.alto-fijo #panelFavoritos.activo, .caja-venta.alto-fijo .caja-favoritos { flex: 1 1 0; min-height: 0; }
	.caja-venta.alto-fijo .fav-lista { flex: 1 1 0; min-height: 0; overflow-y: auto; margin-right: -8px; padding-right: 8px; }
	.fav-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 10px; margin-bottom: 12px; }
	.fav-head-text { min-width: 0; }
	.fav-title { margin: 0; display: flex; align-items: center; gap: 8px; font-size: 18px; font-weight: 700; color: var(--t-texto-fuerte, #2A1D17); }
	.fav-title .fa-star { color: #F5B301; }
	.fav-resumen { margin-top: 3px; font-size: 12px; color: var(--t-texto-suave, #7A6A5E); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
	.fav-head-acciones { display: flex; align-items: center; gap: 10px; flex-shrink: 0; }
	/* El tema pone los label del panel lateral en mayúsculas pequeñas: el switch Fijar va normal */
	.caja-venta-lateral .fav-fijar { margin: 0; text-transform: none; letter-spacing: 0; }
	.fav-fijar .caja-switch-texto { font-size: 13px; font-weight: 700; color: var(--t-texto, #3A2A22); }
	.fav-recargar { flex-shrink: 0; width: 34px; height: 34px; display: inline-flex; align-items: center; justify-content: center; border: 1px solid var(--t-borde, #EADFD2);
		border-radius: 8px; background: var(--t-superficie, #fff); color: var(--t-texto-suave, #7A6A5E); cursor: pointer; }
	.fav-recargar:hover { background: var(--t-fondo-alt, #FBF8F3); color: var(--t-texto, #3A2A22); }
	.fav-recargar:focus { outline: none; }
	.fav-recargar:focus-visible { outline: 2px solid #F5B301; outline-offset: 2px; }
	.fav-recargar.is-cargando .fa-refresh { -webkit-animation: favGirar .8s linear infinite; animation: favGirar .8s linear infinite; }
	@keyframes favGirar { to { transform: rotate(360deg); } }
	.fav-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-bottom: 12px; }
	#favSubfamilia { flex-basis: 100%; order: 3; }   /* v1.30.3: la subfamilia en su propia fila */
	#favSubfamilia[hidden], .caja-subfamilias[hidden] { display: none; }
	.fav-toolbar[hidden] { display: none; }
	.caja-venta-lateral .fav-familia { flex: 1; min-width: 0; height: 38px; padding: 0 10px; font-size: 13px; font-weight: 500; cursor: pointer; }
	.fav-vista { display: inline-flex; flex-shrink: 0; border: 1px solid var(--t-borde, #EADFD2); border-radius: 8px; background: var(--t-superficie, #fff); overflow: hidden; }
	.fav-vista-btn { width: 38px; height: 36px; display: inline-flex; align-items: center; justify-content: center; border: 0; background: transparent;
		color: var(--t-texto-suave, #7A6A5E); font-size: 14px; cursor: pointer; }
	.fav-vista-btn + .fav-vista-btn { border-left: 1px solid var(--t-borde, #EADFD2); }
	.fav-vista-btn:hover { background: var(--t-fondo-alt, #FBF8F3); color: var(--t-texto, #3A2A22); }
	.fav-vista-btn.is-activo { background: var(--t-aviso-fondo, #FFF4CC); color: var(--t-oscuro-aviso, #B7791F); }
	.fav-vista-btn:focus { outline: none; }
	.fav-vista-btn:focus-visible { outline: 2px solid #F5B301; outline-offset: -2px; }
	.fav-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(118px, 1fr)); gap: 10px; }
	.fav-item { position: relative; display: flex; flex-direction: column; align-items: stretch; gap: 6px; min-width: 0; padding: 8px;
		border: 1px solid var(--t-borde, #EADFD2); border-radius: 10px; background: var(--t-superficie, #fff); color: inherit; font: inherit; text-align: left; cursor: pointer;
		transition: border-color .15s ease, box-shadow .15s ease, transform .08s ease; }
	.fav-item:hover { border-color: #F5B301; box-shadow: 0 4px 12px rgba(58, 42, 34, .10); }
	.fav-item:active { transform: scale(.98); }
	.fav-item:focus { outline: none; }
	.fav-item:focus-visible { outline: 2px solid #F5B301; outline-offset: 2px; }
	.fav-item.en-venta { border-color: var(--t-primario-borde, #EFD2C6); background: var(--t-primario-suave, #FBEEE8); }
	.fav-cant { position: absolute; top: 6px; right: 6px; z-index: 1; padding: 1px 7px; border-radius: 10px; background: var(--t-primario, #B4432E); color: #fff; font-size: 11px; font-weight: 700; }
	.fav-img { position: relative; display: flex; align-items: center; justify-content: center; height: 74px; border-radius: 8px; background: var(--t-fondo-alt, #FBF8F3); overflow: hidden; }
	.fav-img img { position: absolute; top: 0; left: 0; width: 100%; height: 100%; object-fit: cover; }
	.fav-img-ph { font-size: 26px; font-weight: 700; color: #C9BBAA; text-transform: uppercase; }
	.fav-nombre { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; min-height: 2.5em; font-size: 12.5px; font-weight: 600;
		line-height: 1.25; color: var(--t-texto-fuerte, #2A1D17); text-transform: uppercase; word-break: break-word; }
	.fav-pie { display: flex; flex-direction: column; align-items: flex-start; gap: 2px; margin-top: auto; }
	.fav-precio { font-size: 15px; font-weight: 800; color: var(--t-enlace, var(--t-primario, #B4432E)); white-space: nowrap; }
	.fav-opciones { font-size: 11px; color: var(--t-texto-tenue, #A89A8C); white-space: nowrap; }
	.fav-ok { position: absolute; top: 0; right: 0; bottom: 0; left: 0; display: flex; align-items: center; justify-content: center; border-radius: 10px;
		background: rgba(22, 163, 74, .14); color: var(--t-enlace, #16A34A); font-size: 30px; opacity: 0; pointer-events: none; }
	.fav-item.is-agregado { border-color: #16A34A; }
	.fav-item.is-agregado .fav-ok { -webkit-animation: favAgregado .65s ease; animation: favAgregado .65s ease; }
	@keyframes favAgregado { 0% { opacity: 0; transform: scale(.92); } 25% { opacity: 1; transform: none; } 100% { opacity: 0; } }
	/* Vista lista */
	.fav-grid.fav-grid--lista { display: flex; flex-direction: column; gap: 6px; }
	.fav-grid--lista .fav-item { flex-direction: row; align-items: center; gap: 10px; padding: 6px 10px 6px 6px; }
	.fav-grid--lista .fav-img { flex-shrink: 0; width: 40px; height: 40px; border-radius: 6px; }
	.fav-grid--lista .fav-img-ph { font-size: 16px; }
	.fav-grid--lista .fav-nombre { flex: 1; min-width: 0; min-height: 0; }
	.fav-grid--lista .fav-cant { position: static; order: 2; flex-shrink: 0; }
	.fav-grid--lista .fav-pie { order: 3; flex-shrink: 0; margin-top: 0; align-items: flex-end; }
	.fav-grid--lista .fav-ok { font-size: 22px; }
	/* Estados: sin favoritos, sin catálogo, familia vacía */
	.fav-estado { padding: 36px 16px; text-align: center; color: var(--t-texto-suave, #7A6A5E); }
	.fav-grid .fav-estado { grid-column: 1 / -1; }
	.fav-estado-icono { display: block; margin-bottom: 10px; font-size: 34px; color: #F5B301; }
	.fav-estado-titulo { font-size: 15px; font-weight: 700; color: var(--t-texto, #3A2A22); }
	.fav-estado-texto { margin-top: 6px; font-size: 13px; line-height: 1.4; }
	@media (max-width: 991px) { .fav-lista { max-height: 70vh; overflow-y: auto; } }
	@media (prefers-reduced-motion: reduce) {
		.fav-item { transition: none; }
		.fav-item.is-agregado .fav-ok, .fav-recargar.is-cargando .fa-refresh { -webkit-animation: none; animation: none; }
	}

	/* ===== Apariencia de mesas (los valores de la empresa llegan con el plano) ===== */
	.mesa-card.libre, .mesas-leyenda i.libre { --mesa-fondo: var(--mesa-libre, #fff); --mesa-texto: var(--mesa-libre-texto, #000); }
	.mesa-card.ocupada, .mesas-leyenda i.ocupada { --mesa-fondo: var(--mesa-ocupada, #2563eb); --mesa-texto: var(--mesa-ocupada-texto, #fff); }
	.mesa-card.ocupada.demora, .mesas-leyenda i.demora { --mesa-fondo: var(--mesa-demora, #c98a12); --mesa-texto: var(--mesa-demora-texto, #000); }
	.mesa-card.ocupada.critica, .mesas-leyenda i.critica { --mesa-fondo: var(--mesa-critica, #b83a2a); --mesa-texto: var(--mesa-critica-texto, #fff); }
	.mesa-card.bloqueada, .mesas-leyenda i.bloqueada { --mesa-fondo: var(--mesa-bloqueada, #ede8e1); --mesa-texto: var(--mesa-bloqueada-texto, #000); }
	/* v1.54.0: reservada con su color en Apariencia de mesas (le gana al de Libre: la mesa reservada también es libre) */
	.mesa-card.libre.reservada, .mesas-leyenda i.reservada { --mesa-fondo: var(--mesa-reservada, #6d28d9); --mesa-texto: var(--mesa-reservada-texto, #fff); }
	.mesa-card, .mesas-leyenda i { background-color: var(--mesa-fondo, #fff); border: 1px solid #cfc6b8;
		border-color: color-mix(in oklab, var(--mesa-fondo, #fff) 75%, var(--mesa-texto, #000));
		color: var(--mesa-texto, #000); color: contrast-color(var(--mesa-fondo, #fff)); }
	.caja-mesas:not(.color-libre-personalizado) .mesa-card.libre:not(.reservada) { color: var(--t-texto, #3a2a22); border-color: #cfc6b8; }
	.caja-mesas:not(.color-libre-personalizado) .mesa-card.libre:not(.reservada):hover { border-color: #8fa88c; }
	.caja-mesas:not(.color-ocupada-personalizado) .mesa-card.ocupada:not(.demora):not(.critica) { border-color: #1d4ed8; }
	.caja-mesas:not(.color-demora-personalizado) .mesa-card.ocupada.demora {
		color: #fff; border-color: #a87210; text-shadow: 0 1px 2px #593900;
	}
	.caja-mesas:not(.color-critica-personalizado) .mesa-card.ocupada.critica { border-color: #96291c; }
	.caja-mesas:not(.color-bloqueada-personalizado) .mesa-card.bloqueada { color: var(--t-oscuro-texto-suave, #7a6a5e); border-color: #d9d2c9; }
	/* v1.78.0: mesa abierta en otra pantalla (Caja o equipo de garzones), aún sin nada enviado: verde azulado */
	.caja-mesas .mesa-card.libre.en-uso, .mesas-leyenda i.en-uso { background-color: #0f766e !important; color: #fff !important; border-color: #0b5f59 !important; }
	.mesa-card.en-uso .estado .fa { animation: mesa-en-uso 1.2s ease-in-out infinite; }
	@keyframes mesa-en-uso { 50% { opacity: .35; } }
	.mesa-card .en-uso-etq { position: absolute; left: 50%; top: -10px; transform: translateX(-50%); max-width: calc(100% - 12px); padding: 1px 8px;
		border-radius: 10px; background: #0f766e; color: #fff; font-size: 11px; font-weight: 700; line-height: 16px; white-space: nowrap;
		overflow: hidden; text-overflow: ellipsis; box-shadow: 0 1px 3px rgba(0, 0, 0, .25); pointer-events: none; }
	@media (prefers-reduced-motion: reduce) { .mesa-card.en-uso .estado .fa { animation: none; } }

	/* ===== Drawer de mesa ===== */
	.mesa-drawer-fondo { position: fixed; top: 0; right: 0; bottom: 0; left: 0; z-index: 1036; background: rgba(42, 29, 23, .38);
		opacity: 0; visibility: hidden; transition: opacity .2s ease, visibility 0s linear .2s; }
	.mesa-drawer-fondo.abierto { opacity: 1; visibility: visible; transition: opacity .2s ease, visibility 0s; }
	.mesa-drawer { position: fixed; top: 0; right: 0; bottom: 0; z-index: 1037; display: flex; flex-direction: column;
		width: 1180px; max-width: calc(100vw - 24px); background: var(--t-fondo, #F3ECE1);   /* v1.24.6: puede crecer sobre el menú */
		box-shadow: -14px 0 40px rgba(42, 29, 23, .28); transform: translateX(105%); visibility: hidden;
		transition: transform .25s ease, width .2s ease, visibility 0s linear .25s; }
	.mesa-drawer.abierto { transform: none; visibility: visible; transition: transform .25s ease, width .2s ease, visibility 0s; }
	/* Mesa sin pedido: sin panel lateral, la mitad de ancho. El borde izquierdo se arrastra para ajustarlo (se recuerda en este
	   computador, por separado con y sin pedido; doble clic vuelve al ancho de siempre). Ver js.php (ancho del drawer de mesa) */
	.mesa-drawer.sin-pedido { width: 590px; }
	.mesa-drawer.redimensionando { transition: none; }
	.mesa-drawer.redimensionando, .mesa-drawer.redimensionando * { cursor: col-resize !important; -webkit-user-select: none; user-select: none; }
	/* v1.24.13: vista rápida de la mesa (mouse 0,6 s encima, v1.24.15) */
	.vista-mesa { position: fixed; z-index: 1035; width: 340px; max-width: calc(100vw - 20px); background: var(--t-superficie, #fff); border: 1px solid var(--t-borde, #E5E7EB);
		border-radius: 14px; box-shadow: 0 18px 44px rgba(17, 24, 39, .22); overflow: hidden; opacity: 0; transform: translateY(4px); transition: opacity .15s ease, transform .15s ease; }
	.vista-mesa.visible { opacity: 1; transform: none; }
	.vista-mesa[hidden] { display: none; }
	.vm-cab { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 12px 14px; background: #2563EB; color: #fff; }
	.vm-cab b { display: block; font-size: 17px; font-weight: 800; }
	.vm-cab small { display: block; font-size: 12px; opacity: .9; }
	.vm-ojo { width: 30px; height: 30px; border-radius: 50%; display: flex; align-items: center; justify-content: center; background: rgba(255, 255, 255, .18); }
	.vm-mensaje { padding: 8px 14px; background: var(--t-aviso-fondo, #FFF6D6); border-bottom: 1px solid #F1DFA0; color: var(--t-oscuro-aviso, #5C4400); font-size: 13px; font-weight: 600; }
	.vm-lista { max-height: 300px; overflow-y: auto; padding: 4px 0; }
	.vm-lista table { width: 100%; border-collapse: collapse; }
	.vm-lista td { padding: 6px 10px; border-bottom: 1px solid var(--t-borde-suave, #EEF0F3); vertical-align: top; font-size: 14px; }
	.vm-lista td.cant { width: 34px; text-align: center; font-weight: 800; color: var(--t-texto-fuerte, #111827); }
	.vm-lista td.prod { font-weight: 600; color: var(--t-texto, #1F2937); }
	.vm-lista td.prod small { display: block; font-weight: 400; font-size: 12px; color: var(--t-texto-tenue, #6B7280); }
	.vm-lista td.monto { width: 84px; text-align: right; white-space: nowrap; font-weight: 700; color: var(--t-texto-fuerte, #111827); }
	.vm-lista tr.hijo td { padding-top: 2px; border-bottom-style: dashed; }
	.vm-lista tr.hijo td.prod { padding-left: 16px; font-weight: 500; font-size: 13px; color: var(--t-texto-suave, #4B5563); }
	.vm-vacio { padding: 18px 14px; text-align: center; color: var(--t-texto-tenue, #6B7280); }
	.vm-pie { display: flex; align-items: center; justify-content: space-between; padding: 10px 14px; background: var(--t-fondo-alt, #F3F4F6); border-top: 1px solid var(--t-borde, #E5E7EB); }
	.vm-pie span { font-size: 13px; color: var(--t-texto-suave, #4B5563); font-weight: 600; }
	.vm-pie b { font-size: 22px; font-weight: 800; color: var(--t-enlace, var(--t-primario-osc, #116632)); }

	/* v1.24.6: el tirador se ve siempre (antes solo al pasar el mouse justo por el borde): manilla en el borde izquierdo */
	.mesa-drawer-tirador { position: absolute; top: 0; bottom: 0; left: -8px; z-index: 2; width: 16px; cursor: col-resize; touch-action: none; }
	.mesa-drawer-tirador::before { content: ''; position: absolute; top: 0; bottom: 0; left: 7px; width: 2px; background: transparent; transition: background .15s; }
	.mesa-drawer-tirador::after { content: '\f142\00a0\f142'; font-family: 'FontAwesome'; position: absolute; top: 50%; left: -2px; width: 20px; height: 64px; margin-top: -32px;
		display: flex; align-items: center; justify-content: center; border-radius: 10px; background: var(--t-superficie, #fff); border: 1px solid var(--t-borde, #E5E7EB);
		box-shadow: 0 2px 8px rgba(17, 24, 39, .18); color: var(--t-texto-tenue, #6B7280); font-size: 11px; letter-spacing: -2px; transition: color .15s, border-color .15s, box-shadow .15s; }
	.mesa-drawer-tirador:hover::before, .mesa-drawer.redimensionando .mesa-drawer-tirador::before { background: #15803D; }
	.mesa-drawer-tirador:hover::after, .mesa-drawer.redimensionando .mesa-drawer-tirador::after, .mesa-drawer-tirador:focus-visible::after {
		color: var(--t-enlace, #15803D); border-color: #15803D; box-shadow: 0 2px 10px rgba(21, 128, 61, .28); }
	.mesa-drawer-tirador:focus { outline: none; }
	.mesa-drawer-cab { flex: 0 0 auto; display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 18px;
		background: var(--t-superficie, #fff); border-bottom: 1px solid var(--t-borde, #EADFD2); }
	.mesa-drawer-titulo { min-width: 0; }
	.mesa-drawer-titulo h3 { margin: 0; font-size: 20px; font-weight: 800; color: var(--t-texto-fuerte, #2A1D17); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
	.mesa-drawer-titulo h3 i { color: #2563EB; margin-right: 4px; }
	.mesa-drawer-titulo small { display: block; margin-top: 2px; font-size: 12px; color: var(--t-texto-suave, #7A6A5E); }
	.mesa-drawer-cerrar { flex: 0 0 auto; width: 40px; height: 40px; border: 1px solid var(--t-borde, #EADFD2); border-radius: 10px; background: var(--t-superficie, #fff);
		color: var(--t-texto-suave, #7A6A5E); font-size: 26px; line-height: 1; cursor: pointer; }
	.mesa-drawer-cerrar:hover { background: var(--t-fondo-alt, #FBF8F3); color: var(--t-texto, #3A2A22); }
	.mesa-drawer-cerrar:focus { outline: none; }
	.mesa-drawer-cerrar:focus-visible { outline: 2px solid #2563EB; outline-offset: 2px; }
	.mesa-drawer-cuerpo { flex: 1 1 auto; min-height: 0; padding: 14px 16px; overflow: hidden; container-type: inline-size; container-name: mesa; }
	/* v1.24.6: el contenido se acomoda al ancho del PANEL (que se arrastra), no al de la pantalla */
	@container mesa (max-width: 1060px) {
		.caja-venta { gap: 12px; }
		.caja-venta-lateral { flex-basis: 34%; min-width: 300px; }
		.caja-venta-lateral .caja-tarjeta { padding: 12px 14px; }
		.caja-linea { gap: 8px; padding: 10px 12px; }
		.caja-linea .precio, .caja-linea-cab .precio { display: none; }   /* el precio unitario va bajo el nombre */
		.caja-linea .unitario { display: block; }
		.caja-linea .cantidad, .caja-linea-cab .cantidad { width: 116px; flex-basis: 116px; }
		.caja-linea .subtotal, .caja-linea-cab .subtotal { width: 96px; }
		.caja-linea .nombre { font-size: 15px; }
	}
	@container mesa (max-width: 860px) {
		.caja-venta-lateral { flex: 0 0 250px; min-width: 250px; }
		.caja-venta-lateral .caja-tarjeta { padding: 10px 12px; }
		.caja-venta-lateral .form-control, .caja-venta-lateral .input-group-btn .btn { height: 40px; font-size: 15px; }
		.caja-linea .cbarra { display: none; }
		.caja-linea { padding: 9px 10px; }
		.caja-linea .nombre { font-size: 14px; }
		.caja-linea .cantidad, .caja-linea-cab .cantidad { width: 100px; flex-basis: 100px; }
		.caja-linea.enviada .cantidad, .caja-linea-cab .cantidad { width: 44px; flex-basis: 44px; }   /* lo enviado: solo el número */
		.caja-linea .subtotal, .caja-linea-cab .subtotal { width: 80px; font-size: 15px; }
		.caja-linea .hora { font-size: 11px; }
		.caja-carro-pie { flex-wrap: wrap; gap: 8px; padding: 10px 12px; }
		.caja-carro-pie select { width: auto; flex: 1 1 150px; max-width: none; }
		.caja-carro-pie .total { font-size: 15px; }
		.caja-carro-pie .total b { font-size: 24px; }
		.caja-acciones #btnCobrar { font-size: 16px; padding: 10px; }
		.caja-busqueda { flex-wrap: wrap; }
	}
	.mesa-drawer-cuerpo > .caja-venta { height: 100%; }
	/* En el drawer: el nombre ya va en la cabecera, la X reemplaza "Volver a mesas" y el selector Pagar / Opciones no aplica */
	.mesa-drawer .caja-banner-mesa .nombre, .mesa-drawer #btnSalirMesa { display: none !important; }
	/* Panel de la mesa: ★ / Pagar / Opciones; en Opciones solo las de la mesa (las de la caja quedan en la venta directa) */
	#opcionesMesa, .mesa-drawer #panelOpciones > .caja-tarjeta:not(#opcionesMesa), .mesa-drawer #esperasBadgeSel { display: none !important; }
	.mesa-drawer #opcionesMesa { display: block !important; }
	.caja-opcion.opcion-mesa:disabled { opacity: .45; cursor: not-allowed; transform: none; background: var(--t-superficie, #fff); }
	.caja-opcion[data-mesa="mover"] i { background: var(--t-info-fondo, #E8EEFB); color: var(--t-oscuro-info, #2F5BB7); }
	.caja-opcion[data-mesa="dividir"] i { background: var(--t-oscuro-fondo-alt, #F3EEE7); color: var(--t-oscuro-texto, #5A4436); }
	.caja-opcion[data-mesa="garzon"] i { background: var(--t-oscuro-primario-suave, #E9F1DF); color: var(--t-enlace, #46672A); }
	.caja-opcion[data-mesa="reenviar"] i { background: var(--t-aviso-fondo, #FFF4DF); color: var(--t-oscuro-aviso, #9A6B12); }
	.caja-opcion[data-mesa="precuenta"] i { background: var(--t-oscuro-fondo-alt, #EEF2F6); color: var(--t-oscuro-texto, #3A4A5C); }
	.caja-opcion[data-mesa="anular"] i { background: var(--t-peligro-fondo, #FBE9E6); color: var(--t-oscuro-peligro, #A63A2B); }
	.caja-opcion[data-mesa="anular"] b { color: var(--t-oscuro-peligro, #A63A2B); }
	.opciones-mesa-ayuda { margin: 10px 0 0; font-size: 12px; color: var(--t-texto-suave, #7A6A5E); }
	.garzon-actual { margin-bottom: 12px; color: var(--t-texto-suave, #7A6A5E); }

	/* ===== Opciones de la mesa > Dividir cuenta: por comensal (arrastrar), partes iguales o libre (10-11-2026) ===== */
	#modalDividir .modal-dialog { width: 94%; max-width: 1060px; }
	#modalDividir [hidden] { display: none !important; }
	.dc-modos { display: flex; gap: 4px; margin-bottom: 12px; padding: 4px; border: 1px solid var(--t-borde, #EADFD2); border-radius: 12px; background: var(--t-fondo-alt, #FBF8F3); }
	.dc-modos button { flex: 1 1 0; display: flex; align-items: center; justify-content: center; gap: 8px; height: 42px; border: 0; border-radius: 9px;
		background: transparent; color: var(--t-texto-suave, #7A6A5E); font-size: 14px; font-weight: 600; }
	.dc-modos button:hover { color: var(--t-texto, #3A2A22); }
	.dc-modos button.activo { background: var(--t-superficie, #fff); color: var(--t-texto-fuerte, #2A1D17); box-shadow: 0 1px 4px rgba(58, 42, 34, .14); }
	.dc-resumen { margin-bottom: 14px; font-size: 13px; color: var(--t-texto-suave, #7A6A5E); }
	.dc-resumen b { color: var(--t-texto-fuerte, #2A1D17); }
	.dc-vacio { padding: 30px 12px; border: 1px dashed var(--t-borde, #EADFD2); border-radius: 12px; color: var(--t-texto-suave, #7A6A5E); text-align: center; }
	.dc-vacio > i { display: block; margin-bottom: 8px; font-size: 30px; color: var(--t-texto-tenue, #A89A8C); }
	.dc-vacio .btn { margin-top: 14px; }
	.dc-ayuda { margin: 0 0 12px; font-size: 13px; color: var(--t-texto-suave, #7A6A5E); }
	.dc-cols { display: grid; grid-template-columns: 330px minmax(0, 1fr); gap: 16px; align-items: start; }
	.dc-sin { max-height: 60vh; padding: 10px; overflow-y: auto; border: 2px dashed var(--t-borde, #EADFD2); border-radius: 12px; background: var(--t-fondo-alt, #FBF8F3); }
	.dc-titulo-col { margin: 2px 4px 10px; font-size: 12px; font-weight: 700; letter-spacing: .4px; text-transform: uppercase; color: var(--t-texto-suave, #7A6A5E); }
	.dc-prod { position: relative; margin-bottom: 8px; padding: 10px 12px 10px 28px; border: 1px solid var(--t-borde, #EADFD2); border-radius: 10px; background: var(--t-superficie, #fff); cursor: grab; }
	.dc-prod:active, .dc-item:active { cursor: grabbing; }
	.dc-prod .dc-asa { position: absolute; top: 13px; left: 12px; color: var(--t-texto-tenue, #A89A8C); }
	.dc-prod b { display: block; font-size: 13px; color: var(--t-texto-fuerte, #2A1D17); }
	.dc-prod small { display: block; font-size: 12px; color: var(--t-texto-suave, #7A6A5E); }
	.dc-chips { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 8px; }
	.dc-chip { padding: 2px 9px; border: 1px solid var(--t-borde, #EADFD2); border-radius: 12px; background: var(--t-superficie, #fff); color: var(--t-texto, #3A2A22); font-size: 11px; font-weight: 600; }
	.dc-chip:hover { border-color: #15803D; color: var(--t-enlace, #15803D); }
	.dc-chip.dividir { color: var(--t-oscuro-info, #2F5BB7); }
	.dc-repartir { margin-top: 8px; padding: 8px 10px; border-radius: 8px; background: var(--t-info-fondo, #F3F7FE); font-size: 12px; }
	.dc-repartir label { display: inline-flex; align-items: center; gap: 4px; margin: 0 10px 6px 0; font-weight: 500; }
	.dc-sin-listo { padding: 16px; color: var(--t-enlace, #276227); text-align: center; }
	.dc-arrastrando { opacity: .45; }
	.dc-zona.sobre { outline: 2px dashed #15803D; outline-offset: 2px; background: var(--t-primario-suave, #f1f7ec); }
	.dc-nuevo { display: flex; gap: 8px; margin-bottom: 12px; }
	.dc-nuevo input { flex: 1; height: 40px; }
	.dc-com-lista { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 12px; max-height: 56vh; padding: 3px; overflow-y: auto; }
	.dc-com { display: flex; flex-direction: column; min-height: 160px; padding: 12px; border: 1px solid var(--t-borde, #EADFD2); border-radius: 12px; background: var(--t-superficie, #fff); }
	.dc-com-cab { display: flex; align-items: center; gap: 6px; margin-bottom: 8px; }
	.dc-com-nombre { flex: 1; min-width: 0; height: 30px; padding: 2px 6px; border: 1px solid transparent; border-radius: 6px; background: transparent;
		font-size: 15px; font-weight: 700; color: var(--t-texto-fuerte, #2A1D17); }
	.dc-com-nombre:hover, .dc-com-nombre:focus { border-color: var(--t-borde, #EADFD2); background: var(--t-superficie, #fff); outline: none; }
	.dc-com-quitar { border: 0; background: none; color: var(--t-texto-tenue, #A89A8C); }
	.dc-com-quitar:hover { color: var(--t-oscuro-peligro, #A63A2B); }
	.dc-com-items { flex: 1; min-height: 44px; }
	.dc-com-vacio { padding: 14px 8px; border: 1px dashed var(--t-borde, #EADFD2); border-radius: 8px; color: var(--t-texto-tenue, #A89A8C); font-size: 12px; text-align: center; }
	.dc-item { display: flex; align-items: center; gap: 6px; padding: 5px 0; border-bottom: 1px solid var(--t-borde-suave, #F0E8DD); font-size: 13px; cursor: grab; }
	.dc-item > span:first-child { flex: 1; min-width: 0; }
	.dc-item .monto { font-weight: 600; white-space: nowrap; }
	.dc-item button { padding: 0 2px; border: 0; background: none; color: var(--t-texto-tenue, #A89A8C); font-size: 16px; line-height: 1; }
	.dc-com-pie { display: flex; align-items: center; gap: 6px; margin-top: 10px; }
	.dc-com-pie .total { margin-right: auto; font-size: 18px; font-weight: 800; color: var(--t-texto-fuerte, #2A1D17); }
	.dc-com.pagado { min-height: 0; border-color: #CFE6CF; background: var(--t-oscuro-primario-suave, #F4FAF4); }
	.dc-com.pagado .dc-com-items { min-height: 0; color: var(--t-enlace, #276227); font-size: 13px; }
	.dc-iguales-n { display: flex; align-items: center; gap: 8px; margin-bottom: 14px; }
	.dc-iguales-n label { margin: 0 8px 0 0; }
	.dc-iguales-n input { width: 74px; height: 42px; font-size: 18px; font-weight: 700; text-align: center; }
	.dc-iguales-n .btn { width: 42px; height: 42px; }
	.dc-partes { width: 100%; border: 1px solid var(--t-borde, #EADFD2); border-radius: 12px; border-collapse: separate; border-spacing: 0; overflow: hidden; }
	.dc-partes th { padding: 9px 14px; background: var(--t-fondo-alt, #FBF8F3); color: var(--t-texto-suave, #7A6A5E); font-size: 12px; font-weight: 600; }
	.dc-partes td { padding: 10px 14px; border-top: 1px solid var(--t-borde-suave, #F0E8DD); vertical-align: middle; }
	.dc-partes .num { text-align: right; white-space: nowrap; }
	.dc-partes .acc { width: 1%; text-align: right; white-space: nowrap; }
	.dc-partes tr.pagada td { color: var(--t-enlace, #276227); background: var(--t-oscuro-primario-suave, #F4FAF4); }
	.dc-partes tfoot td { font-weight: 700; font-size: 15px; }
	.dc-nota { margin: 10px 0 0; font-size: 12px; color: var(--t-texto-suave, #7A6A5E); }
	.dc-cobro-cab { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; margin-bottom: 10px; }
	.dc-cobro-cab b { font-size: 18px; color: var(--t-texto-fuerte, #2A1D17); }
	.dc-cobro-cab span { font-size: 24px; font-weight: 800; color: var(--t-enlace, #15803D); }
	.dc-cobro-detalle { max-height: 26vh; margin-bottom: 14px; padding: 8px 12px; overflow-y: auto; border-radius: 10px; background: var(--t-fondo-alt, #FBF8F3); font-size: 13px; }
	.dc-cobro-detalle div { display: flex; justify-content: space-between; gap: 10px; padding: 3px 0; }
	.dc-cliente { display: flex; align-items: center; gap: 8px; }
	.dc-cliente .form-control { flex: 1; }
	.dc-factura { margin-top: 4px; padding: 10px 12px; border: 1px solid #F2D49B; border-radius: 10px; background: var(--t-aviso-fondo, #FFF7E6); }
	.dc-acciones { display: flex; justify-content: flex-end; gap: 8px; margin-top: 16px; }
	@media (max-width: 767px) { .dc-cols { grid-template-columns: 1fr; } .dc-modos button { font-size: 12px; } }
	.mesa-drawer .caja-banner-mesa { background: #2563EB; }
	body.mesa-drawer-abierto { overflow: hidden; }
	body.mesa-drawer-abierto #barraMovil { display: none !important; }
	@media (max-width: 991px) {
		.mesa-drawer, .mesa-drawer.sin-pedido { width: 100%; max-width: 100%; }
		.mesa-drawer-tirador { display: none; }
		.mesa-drawer-cab { padding-top: max(12px, env(safe-area-inset-top, 0px)); }
		.mesa-drawer-cuerpo { overflow-y: auto; overscroll-behavior-y: contain; padding-bottom: calc(14px + env(safe-area-inset-bottom, 0px)); }
		.mesa-drawer-cuerpo > .caja-venta { height: auto; }
		.mesa-drawer .caja-venta-lateral { flex: 0 0 auto; min-width: 0; }
		body.mesa-drawer-abierto:not(.modal-open) #toast-container.toast-top-right { top: calc(76px + env(safe-area-inset-top, 0px)); }
		.mesas-plano:not(.editando) {
			display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 116px), 1fr));
			align-content: start; gap: 10px; padding: 10px; height: auto; min-height: 0;
		}
		.mesas-plano:not(.editando) .mesa-card { position: relative; inset: auto !important; min-width: 0; width: 100%; height: auto; min-height: 96px; }
		.mesas-plano:not(.editando) .mesas-vacio { grid-column: 1 / -1; padding: 24px 10px; }
	}
	@media (min-width: 992px) and (max-height: 620px) {
		.mesa-drawer-cuerpo { overflow-y: auto; }
		.mesa-drawer-cuerpo > .caja-venta { height: auto; min-height: 100%; }
	}
	@media (prefers-reduced-motion: reduce) { .mesa-drawer, .mesa-drawer-fondo { transition: none; } }

	/* ===== Opciones > Documentos emitidos: lista a la izquierda, vista del documento a la derecha ===== */
	#modalDocumentos .modal-dialog, .modal-dialog.doc-modal { width: 94%; max-width: 1180px; }
	/* v1.109.0: Pendientes SII, Reimprimir y Anular */
	.caja-opcion[data-abrir="documentos"] i { background: var(--t-peligro-fondo, #FBE9E6); color: var(--t-oscuro-peligro, #A63A2B); }
	.caja-opcion[data-abrir="reimprimir"] i { background: var(--t-info-fondo, #E8EEFB); color: var(--t-oscuro-info, #2F5BB7); }
	.caja-opcion[data-abrir="anular"] i { background: var(--t-oscuro-fondo-alt, #F3EEE7); color: var(--t-oscuro-peligro, #A63A2B); }
	/* v1.122.0: Mercadería (ingreso de mercadería que llega) */
	.caja-opcion[data-abrir="mercaderia"] i { background: var(--t-aviso-fondo, #FFF4DF); color: var(--t-oscuro-aviso, #9A6B12); }
	.modal-dialog.merc-modal { width: 96%; max-width: 1120px; }
	.merc-cuerpo { display: flex; gap: 18px; align-items: stretch; }
	.merc-form { flex: 1 1 auto; min-width: 0; }
	.merc-lista { flex: 0 0 300px; display: flex; flex-direction: column; }
	.merc-ayuda { margin: 0 0 12px; padding: 8px 12px; border-radius: 10px; background: var(--t-aviso-fondo, #FFF4DF); border: 1px solid #F1D9A6; color: #5A4436; font-size: 13px; }
	.merc-fila { display: flex; gap: 12px; align-items: flex-end; margin-bottom: 10px; }
	.merc-fila .merc-bodega { flex: 0 0 240px; }
	.merc-fila .merc-buscar { flex: 1 1 auto; position: relative; }
	/* v1.122.2 (pedido del usuario: "el buscador en el select, el diseño y el centrado, que quede ordenado"): buscador con ▾,
	   columnas con ancho fijo (títulos y valores alineados) y la unidad como etiqueta junto a la cantidad */
	.merc-fila .merc-bodega .form-control { height: 42px; border-radius: 10px; }
	.merc-insumo { display: flex; gap: 8px; align-items: stretch; }
	.merc-insumo .select2-container { flex: 1 1 auto; min-width: 0; }
	.merc-insumo .select2-container .select2-choice { display: block; height: 42px; line-height: 40px; border-radius: 10px; padding: 0 36px 0 12px; background: #fff;
		background-image: none; border: 1px solid var(--t-borde, #E6DED6); box-shadow: none; }
	.merc-insumo .select2-container-active .select2-choice, .merc-insumo .select2-dropdown-open .select2-choice { border-color: #15803D; box-shadow: 0 0 0 3px rgba(21,128,61,.12); }
	.merc-insumo .select2-container .select2-choice .select2-chosen { margin-right: 0; line-height: 40px; }
	.merc-insumo .select2-container .select2-choice .select2-arrow { border-left: 0; background: transparent; background-image: none; width: 34px; }
	.merc-insumo .select2-container .select2-choice .select2-arrow b { background: none !important; text-align: center; line-height: 40px; color: var(--t-texto-suave, #7A6A5E); }
	.merc-insumo .select2-container .select2-choice .select2-arrow b:after { content: "\f107"; font-family: FontAwesome; font-size: 18px; }
	.merc-btn-buscar { flex: 0 0 44px; height: 42px; border: 0; border-radius: 10px; background: var(--t-primario, #15803D); color: #fff; font-size: 17px; }
	.merc-btn-buscar:hover, .merc-btn-buscar:focus { filter: brightness(1.08); outline: none; box-shadow: 0 0 0 3px rgba(21,128,61,.2); }
	.merc-btn-buscar:disabled { opacity: .5; }
	.merc-drop .select2-results { max-height: 320px; }
	.merc-drop .select2-results .select2-result-label { padding: 7px 10px; }
	.merc-drop .select2-search input { height: 36px; border-radius: 8px; }
	.merc-op { display: flex; justify-content: space-between; align-items: center; gap: 12px; }
	.merc-op-nom { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-weight: 600; }
	.merc-op-nom small { font-weight: 400; opacity: .75; margin-left: 4px; }
	.merc-op-stock { flex: 0 0 auto; white-space: nowrap; font-size: 12px; opacity: .8; }
	.merc-op .merc-um { font-size: 11px; }
	#ModalBuscarInsumo { z-index: 1070; }
	.merc-tabla { max-height: 44vh; min-height: 190px; overflow: auto; border: 1px solid var(--t-borde, #EADFD2); border-radius: 12px; }
	.merc-tabla .table { margin: 0; table-layout: fixed; width: 100%; }
	.merc-tabla .merc-w-num { width: 130px; }
	.merc-tabla .merc-w-cant { width: 170px; }
	.merc-tabla .merc-w-quitar { width: 46px; }
	.merc-tabla thead th { position: sticky; top: 0; z-index: 1; background: #FBF8F3; font-size: 11px; font-weight: 700; letter-spacing: .04em;
		text-transform: uppercase; color: var(--t-texto-suave, #7A6A5E); padding: 10px 12px; border-bottom: 1px solid var(--t-borde, #EADFD2); }
	.merc-tabla tbody td { vertical-align: middle !important; padding: 10px 12px; border-top: 1px solid #F1EBE3; }
	.merc-tabla .merc-col-ins { text-align: left; }
	.merc-tabla td.merc-col-ins b { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
	.merc-tabla td.merc-col-ins small { display: block; color: var(--t-texto-suave, #7A6A5E); font-size: 11px; }
	.merc-tabla .merc-col-num { text-align: right; white-space: nowrap; }
	.merc-tabla .merc-col-cant { text-align: center; }
	.merc-tabla .merc-col-quitar { text-align: center; padding-left: 0; padding-right: 8px; }
	.merc-tabla .merc-num { font-weight: 600; }
	.merc-tabla .merc-um { color: var(--t-texto-suave, #7A6A5E); font-size: 12px; }
	.merc-tabla .merc-queda .merc-num { color: #15803D; font-weight: 700; }
	.merc-tabla .merc-sin { color: #C9BDAE; }
	/* Cantidad que llegó: campo y unidad en una sola caja */
	.merc-cant-caja { display: inline-flex; align-items: stretch; width: 140px; height: 36px; margin: 0; border: 1px solid #D9CEC0; border-radius: 9px;
		overflow: hidden; background: #fff; cursor: text; font-weight: normal; vertical-align: middle; }
	.merc-cant-caja:focus-within { border-color: #15803D; box-shadow: 0 0 0 3px rgba(21,128,61,.14); }
	.merc-cant-caja .merc-cant { flex: 1 1 auto; min-width: 0; border: 0; outline: none; padding: 0 10px; text-align: right; font-size: 15px; font-weight: 700; background: transparent; }
	.merc-cant-caja .merc-cant-um { flex: 0 0 auto; display: flex; align-items: center; justify-content: center; min-width: 40px; padding: 0 8px;
		background: var(--t-oscuro-fondo-alt, #F3EEE7); border-left: 1px solid #E5DCCF; color: var(--t-oscuro-texto, #5A4436); font-size: 12px; font-weight: 700; }
	.merc-cant-caja.malo, .merc-cant-caja:has(.malo) { border-color: #C0392B; background: #FDF0EE; }
	.merc-quitar { width: 30px; height: 30px; border: 0; border-radius: 50%; background: transparent; color: #C0392B; }
	.merc-quitar:hover, .merc-quitar:focus { background: #FBE9E6; outline: none; }
	.merc-tabla .merc-vacio td { text-align: center; color: var(--t-texto-suave, #7A6A5E); padding: 34px 16px; border: 0; }
	.merc-tabla .merc-vacio i { display: block; font-size: 26px; margin-bottom: 8px; color: #D8C9B5; }
	.merc-tabla .merc-vacio b { display: block; color: var(--t-oscuro-texto, #5A4436); margin-bottom: 2px; }
	.merc-tabla .merc-vacio span { font-size: 12px; }
	.merc-pie { display: flex; gap: 12px; align-items: flex-end; margin-top: 12px; }
	.merc-pie .merc-nota { flex: 1 1 auto; }
	.merc-pie label { font-size: 12px; font-weight: 700; margin-bottom: 4px; }
	.merc-pie .form-control { height: 44px; border-radius: 10px; }
	.merc-pie .btn { flex: 0 0 auto; min-width: 210px; height: 44px; padding: 0 22px; font-size: 16px; font-weight: 700; border-radius: 10px; }
	/* v1.123.0: ingresos del turno en tarjetas */
	.merc-lista-titulo { display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 8px; font-size: 12px; font-weight: 700;
		letter-spacing: .04em; text-transform: uppercase; color: var(--t-texto-suave, #7A6A5E); }
	.merc-lista-total { letter-spacing: 0; text-transform: none; font-weight: 600; }
	.merc-ingresos { flex: 1; max-height: 52vh; min-height: 220px; overflow: auto; padding: 8px; border: 1px solid var(--t-borde, #EADFD2); border-radius: 12px;
		background: var(--t-fondo-suave, #FBF8F4); display: flex; flex-direction: column; gap: 8px; }
	.merc-ing { position: relative; display: flex; align-items: center; gap: 10px; padding: 10px 10px 10px 12px; border: 1px solid var(--t-borde, #EADFD2);
		border-radius: 10px; background: #fff; cursor: pointer; transition: border-color .15s, box-shadow .15s; }
	.merc-ing:hover, .merc-ing:focus { border-color: #15803D; box-shadow: 0 2px 8px rgba(21,128,61,.12); outline: none; }
	.merc-ing-n { flex: 0 0 auto; min-width: 38px; height: 38px; padding: 0 6px; border-radius: 10px; background: #E8F5EC; color: #15803D; font-weight: 800;
		display: flex; align-items: center; justify-content: center; font-size: 14px; }
	.merc-ing-txt { flex: 1 1 auto; min-width: 0; line-height: 1.3; }
	.merc-ing-arriba { display: flex; gap: 8px; align-items: center; white-space: nowrap; color: var(--t-texto-fuerte, #2A1D17); }
	.merc-ing-arriba b { font-size: 15px; }
	.merc-ing-cant { padding: 0 8px; border-radius: 999px; background: #F1ECE5; color: var(--t-oscuro-texto, #5A4436); font-size: 11px; font-weight: 700; line-height: 18px; }
	.merc-ing-ins { margin-top: 1px; font-size: 12px; font-weight: 600; color: var(--t-oscuro-texto, #5A4436); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
	.merc-ing-nota { font-size: 11px; color: var(--t-texto-suave, #7A6A5E); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
	.merc-ing-nota i { margin-right: 3px; opacity: .8; }
	.merc-ing .merc-reimprimir { flex: 0 0 34px; height: 34px; padding: 0; border-radius: 8px; color: var(--t-texto-suave, #7A6A5E); }
	.merc-ing .merc-reimprimir:hover { color: #15803D; border-color: #15803D; }
	.merc-ing-vacio { margin: auto; text-align: center; color: var(--t-texto-suave, #7A6A5E); font-size: 12px; padding: 20px 10px; }
	.merc-ing-vacio i { display: block; font-size: 24px; margin-bottom: 6px; color: #D8C9B5; }
	.merc-lista-ayuda { margin-top: 6px; font-size: 11px; color: var(--t-texto-suave, #7A6A5E); text-align: center; }
	/* Detalle de un ingreso, encima de Mercadería */
	#modalMercDetalle { z-index: 1065; }
	.merc-det-modal { width: 640px; max-width: calc(100% - 20px); }
	#modalMercDetalle .modal-header { border-bottom: 1px solid var(--t-borde, #EADFD2); }
	#modalMercDetalle .modal-title { font-weight: 700; text-align: center; }
	.merc-det-datos { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; margin-bottom: 14px; }
	.merc-det-dato { padding: 8px 12px; border-radius: 10px; background: var(--t-fondo-suave, #FBF8F4); border: 1px solid var(--t-borde, #EADFD2); min-width: 0; }
	.merc-det-dato small { display: block; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: var(--t-texto-suave, #7A6A5E); }
	.merc-det-dato span { display: block; font-weight: 600; color: var(--t-texto-fuerte, #2A1D17); overflow-wrap: anywhere; }
	.merc-det-dato.merc-det-ancho { grid-column: 1 / -1; }
	.merc-det-tabla { border: 1px solid var(--t-borde, #EADFD2); border-radius: 12px; overflow: auto; max-height: 50vh; }
	.merc-det-tabla .table { margin: 0; table-layout: fixed; }
	.merc-det-tabla thead th { position: sticky; top: 0; background: var(--t-fondo-suave, #FBF8F4); font-size: 12px; }
	.merc-det-tabla td { vertical-align: middle !important; }
	.merc-det-tabla td b { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
	.merc-det-tabla .merc-det-llego { color: #15803D; font-weight: 700; }
	.merc-det-tabla .merc-um { color: var(--t-texto-suave, #7A6A5E); font-size: 12px; }
	.merc-det-cargando { text-align: center; padding: 24px; color: var(--t-texto-suave, #7A6A5E); }
	@media (max-width: 900px) { .merc-cuerpo { flex-direction: column; } .merc-lista { flex-basis: auto; } .merc-fila, .merc-pie { flex-wrap: wrap; } .merc-fila .merc-bodega { flex: 1 1 100%; } }
	/* v1.109.2: en la pregunta de reenvío el botón de confirmar no se usa (sus dos botones van en el texto): sin su espacio, Cancelar queda centrado */
	.sweet-alert.reenvio-swal .sa-confirm-button-container { display: none; }
	/* v1.111.1: ventana de devolución: barra de "Devolver todo" y total */
	.dev-barra { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin: 4px 0 16px; padding: 10px 12px;
		background: var(--t-fondo-alt, #FBF8F3); border: 1px dashed var(--t-borde, #EADFD2); border-radius: 10px; font-size: 13px; color: var(--t-texto-suave, #7A6A5E); }
	.dev-todo { border-radius: 999px; padding: 6px 16px; font-weight: 700; font-size: 13px; background: #fff; color: #15803D; border: 1.5px solid currentColor; }
	.dev-todo:hover, .dev-todo:focus { background: #EAF6EE; color: #15803D; }
	.dev-todo.marcado { background: #15803D; color: #fff; border-color: #15803D; }
	.dev-todo.marcado:hover, .dev-todo.marcado:focus { background: #116B33; color: #fff; }
	.dev-motivo { margin-bottom: 14px; }
	.dev-total { display: flex; align-items: center; gap: 14px; padding: 14px 18px; border-radius: 14px; background: linear-gradient(135deg, #FFF5F3, #FDECEA); border: 1px solid #F3C4BE; }
	.dev-total-icono { flex: 0 0 auto; width: 44px; height: 44px; border-radius: 50%; display: flex; align-items: center; justify-content: center; background: #fff; color: var(--t-peligro, #C9372C); font-size: 18px; box-shadow: 0 1px 3px rgba(201, 55, 44, .18); }
	.dev-total-texto { flex: 1 1 auto; min-width: 0; }
	.dev-total-texto b { display: block; font-size: 16px; color: var(--t-texto-fuerte, #2A1D17); }
	.dev-total-texto small { display: block; font-size: 12px; color: var(--t-texto-suave, #7A6A5E); }
	.dev-total strong { flex: 0 0 auto; font-size: 28px; font-weight: 800; color: var(--t-peligro, #C9372C); }
	/* v1.111.4: cantidad a devolver corregida (se pasó del máximo) */
	#devLineas input.dev-cant-error { border-color: #C9372C; box-shadow: 0 0 0 3px rgba(201, 55, 44, .18); }
	/* v1.111.0: aviso de nota de crédito completa o parcial */
	.dev-alcance { margin-top: 10px; padding: 10px 14px; border-radius: 10px; border: 1px solid; font-size: 13px; line-height: 1.45; }
	.dev-alcance[hidden] { display: none; }
	.dev-alcance b { display: block; font-size: 14px; }
	.dev-alcance.completa { background: #FDECEA; border-color: #F3B8B2; color: #9B2C22; }
	.dev-alcance.parcial { background: #FFF4E0; border-color: #F2C98A; color: #8A5300; }
	/* v1.110.0: ventana Ingreso / Retiro */
	.modal-dialog.mov-modal { width: 94%; max-width: 980px; }
	.mov-cuerpo { display: flex; gap: 18px; align-items: stretch; }
	.mov-form { flex: 0 0 340px; }
	.mov-form .caja-tipo-mov { display: flex; width: 100%; }
	.mov-form .caja-tipo-mov .btn { flex: 1; }
	.mov-gaveta { margin-top: 8px; }
	.mov-lista { flex: 1 1 auto; min-width: 0; display: flex; flex-direction: column; }
	.mov-lista-titulo { margin-bottom: 8px; font-size: 12px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: var(--t-texto-suave, #7A6A5E); }
	.mov-tabla { flex: 1; max-height: 52vh; min-height: 220px; overflow: auto; border: 1px solid var(--t-borde, #EADFD2); border-radius: 12px; }
	.mov-tabla .table { margin: 0; }
	.mov-tabla thead th { position: sticky; top: 0; z-index: 1; }
	@media (max-width: 767px) { .mov-cuerpo { flex-direction: column; } .mov-form { flex-basis: auto; } }
	/* v1.110.0: cuadros de Opciones bajo las mesas (modo solo mesas): una fila de cuadros chicos */
	.mesas-opciones[hidden] { display: none; }
	.mesas-opciones { margin-top: 16px; padding: 14px 16px; }
	/* v1.110.2 (pedido del usuario): cuadros centrados, de ancho fijo */
	.mesas-opciones .caja-opciones { grid-template-columns: repeat(auto-fit, 150px); justify-content: center; gap: 10px; }
	.mesas-opciones .caja-opcion { min-height: 0; padding: 12px 8px; gap: 2px; }
	.mesas-opciones .caja-opcion i { width: 38px; height: 38px; line-height: 38px; margin-bottom: 4px; font-size: 17px; }
	.mesas-opciones .caja-opcion b { font-size: 13px; }
	.mesas-opciones .caja-opcion-badge { top: 6px; right: 6px; }
	/* v1.109.3: motivo de Ingresos / Retiros */
	.obs-mov { min-height: 96px; resize: vertical; white-space: pre-wrap; overflow-wrap: anywhere; line-height: 1.4; padding-top: 8px; }
	.obs-mov-cuenta { display: block; margin-top: 4px; text-align: right; font-size: 12px; color: var(--t-texto-suave, #7A6A5E); }
	.obs-mov-cuenta.al-limite { color: var(--t-oscuro-peligro, #A63A2B); font-weight: 600; }
	.doc-ayuda { margin: 0 0 12px; font-size: 13px; color: var(--t-texto-suave, #7A6A5E); }
	.doc-filtros .doc-reenviar-todos { height: 40px; border-radius: 8px; font-weight: 600; }
	.doc-acciones { white-space: nowrap; }
	.doc-acciones .btn + .btn { margin-left: 4px; }
	.doc-no { display: inline-block; max-width: 220px; font-size: 12px; line-height: 1.3; white-space: normal; color: var(--t-texto-suave, #7A6A5E); }
	.doc-vista-aviso { margin: 0; padding: 8px 10px; border-radius: 8px; font-size: 13px; background: var(--t-aviso-fondo, #FFF4DF); color: var(--t-oscuro-aviso, #9A6B12); }
	.anu-anteriores { display: flex; align-items: center; gap: 8px; margin: 0; height: 40px; font-weight: 600; color: var(--t-texto-suave, #7A6A5E); cursor: pointer; }
	.anu-anteriores input { margin: 0; }
	.anu-lista { height: 62vh; min-height: 320px; }
	#tablaAnular tbody tr.anu-no > td { color: var(--t-texto-tenue, #A89A8C); }
	#tablaReimprimir tbody tr { cursor: pointer; }
	#tablaReimprimir tbody tr.activo > td { background: var(--t-primario-suave, #FBEEE8) !important; }
	#tablaReimprimir tbody tr.anulada > td { color: var(--t-texto-tenue, #A89A8C); }
	#reiFrame { flex: 1; min-height: 0; width: 100%; border: 1px solid var(--t-borde, #EADFD2); border-radius: 12px; background: var(--t-superficie, #fff); }
	.doc-filtros { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 14px; margin-bottom: 12px; }
	.doc-filtros .doc-fecha { display: flex; align-items: center; gap: 8px; margin: 0; font-weight: 600; color: var(--t-texto-suave, #7A6A5E); }
	.doc-filtros .doc-fecha input { width: 170px; height: 40px; }
	.doc-filtros .doc-buscar { flex: 1 1 260px; }
	/* v1.61.1: documentos pendientes de envío al SII (indicador rojo y filtro en Documentos) */
	.caja-opcion-badge.dte-badge, .caja-panel-selector .caja-espera-badge.dte-badge { background: var(--t-peligro, #C9372C); color: #fff; }
	.doc-filtros .doc-pendientes { height: 40px; border-radius: 8px; font-weight: 600; }
	.doc-filtros .doc-pendientes .badge { background: var(--t-peligro, #C9372C); color: #fff; margin-left: 4px; }
	.doc-filtros .doc-pendientes .badge[hidden] { display: none; }
	.doc-filtros .doc-pendientes.active { background: var(--t-peligro-fondo, #FBE9E6); border-color: var(--t-peligro, #C9372C); color: var(--t-oscuro-peligro, #A63A2B); box-shadow: none; }
	.doc-filtros.solo-pendientes .doc-fecha { opacity: .45; }
	.dte-aviso-apertura { border-radius: 10px; font-size: 13px; }
	.dte-aviso-apertura[hidden] { display: none; }
	.doc-filtros .doc-buscar input { height: 40px; }
	.doc-cuerpo { display: flex; gap: 14px; height: 64vh; min-height: 360px; }
	.doc-lista { flex: 1 1 auto; min-width: 0; overflow: auto; border: 1px solid var(--t-borde, #EADFD2); border-radius: 12px; }
	.doc-lista .table { margin: 0; }
	.doc-lista thead th { position: sticky; top: 0; z-index: 1; }
	#tablaDocumentos tbody tr { cursor: pointer; }
	#tablaDocumentos tbody tr.activo > td { background: var(--t-primario-suave, #FBEEE8) !important; }
	#tablaDocumentos tbody tr.anulada > td { color: var(--t-texto-tenue, #A89A8C); }
	.doc-vista { flex: 0 0 360px; display: flex; flex-direction: column; gap: 10px; min-height: 0; }
	.doc-vista-vacia { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 8px; border: 1px dashed var(--t-borde, #EADFD2);
		border-radius: 12px; color: var(--t-texto-tenue, #A89A8C); text-align: center; padding: 20px; }
	.doc-vista-vacia i { font-size: 34px; }
	#docFrame { flex: 1; min-height: 0; width: 100%; border: 1px solid var(--t-borde, #EADFD2); border-radius: 12px; background: var(--t-superficie, #fff); }
	.doc-vista-acciones { display: flex; gap: 8px; }
	.doc-vista-acciones .btn { flex: 1; }
	@media (max-width: 991px) {
		.doc-cuerpo { flex-direction: column; height: auto; }
		.doc-lista { max-height: 45vh; }
		.doc-vista { flex-basis: auto; }
		#docFrame, #reiFrame { height: 60vh; flex: none; }
	}

	/* ===== Ventas en espera (Opciones) y aviso al salir de la Caja con una venta en curso (10-11-2026) ===== */
	.caja-opcion { position: relative; }
	.caja-opcion[data-abrir="espera"] i { background: var(--t-info-fondo, #E8EEFB); color: var(--t-oscuro-info, #2F5BB7); }
	.caja-opcion[data-abrir="esperas"] i { background: var(--t-aviso-fondo, #FFF4DF); color: var(--t-oscuro-aviso, #9A6B12); }
	.caja-opcion-badge { position: absolute; top: 10px; right: 10px; min-width: 24px; height: 24px; padding: 0 7px; border-radius: 12px;
		background: var(--t-primario, #B4432E); color: #fff; font-size: 12px; font-weight: 700; line-height: 24px; }
	.caja-panel-selector .caja-espera-badge { display: inline-block; min-width: 18px; height: 18px; margin-left: 4px; padding: 0 5px; border-radius: 9px;
		background: #F5B301; color: var(--t-texto, #3A2A22); font-size: 11px; font-weight: 700; line-height: 18px; vertical-align: 1px; }
	.caja-panel-selector .caja-espera-badge[hidden], .caja-opcion-badge[hidden], #opcionesEspera[hidden], #esperasVistaLista[hidden], #esperasVistaAnular[hidden],
	#esperasAviso[hidden], #salidaDirecta[hidden], #salidaMesa[hidden], #salidaNombreGrupo[hidden] { display: none !important; }
	#modalEsperas .modal-dialog { width: 94%; max-width: 860px; }
	.esp-aviso { display: flex; align-items: center; gap: 8px; margin-bottom: 12px; padding: 10px 12px; border-radius: 10px; background: var(--t-aviso-fondo, #FFF7E6);
		border: 1px solid #F2D49B; color: #7A5410; font-size: 13px; }
	.esp-lista { display: flex; flex-direction: column; gap: 10px; max-height: 62vh; overflow-y: auto; }
	.esp-item { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 4px 16px; padding: 14px 16px; border: 1px solid var(--t-borde, #EADFD2);
		border-radius: 12px; background: var(--t-superficie, #fff); }
	.esp-cabeza { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; min-width: 0; }
	.esp-nombre { font-size: 16px; font-weight: 700; color: var(--t-texto-fuerte, #2A1D17); overflow-wrap: anywhere; }
	.esp-origen { display: inline-block; padding: 2px 8px; border-radius: 10px; font-size: 11px; font-weight: 600; background: var(--t-oscuro-fondo-alt, #F3EEE7); color: var(--t-oscuro-texto, #5A4436); }
	.esp-origen.menu { background: var(--t-info-fondo, #E8EEFB); color: var(--t-oscuro-info, #2F5BB7); }
	.esp-origen.recarga { background: var(--t-aviso-fondo, #FFF4DF); color: #8A5D0B; }
	.esp-origen.totem { background: var(--t-primario-suave, #E7F4EC); color: var(--t-primario-osc, #1E6B3A); }   /* 04-12-2026: pedido del tótem con pago en caja */
	.esp-total { font-size: 18px; font-weight: 700; color: var(--t-texto-fuerte, #2A1D17); text-align: right; white-space: nowrap; }
	.esp-productos { grid-column: 1; font-size: 13px; color: var(--t-texto, #3A2A22); overflow-wrap: anywhere; }
	.esp-meta { grid-column: 1; font-size: 12px; color: var(--t-texto-suave, #7A6A5E); }
	.esp-acciones { grid-column: 2; grid-row: 2 / span 2; display: flex; align-items: flex-end; justify-content: flex-end; gap: 8px; }
	.esp-vacio { padding: 36px 12px; text-align: center; color: var(--t-texto-tenue, #A89A8C); }
	.esp-vacio i { display: block; margin-bottom: 8px; font-size: 34px; }
	.esp-anular-detalle { margin-bottom: 12px; padding: 12px 14px; border-radius: 10px; background: var(--t-fondo-alt, #FBF8F3); }
	.esp-todas { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 12px; padding: 8px 12px;
		border: 1px solid #F1C7C2; border-radius: 10px; background: var(--t-peligro-fondo, #FDF3F2); color: var(--t-oscuro-peligro, #7A2A22); font-size: 13px; }
	.esp-todas[hidden] { display: none; }
	.esp-anular-detalle ul { margin: 6px 0 0; padding-left: 18px; max-height: 30vh; overflow-y: auto; }
	.mesa-drawer #opcionesEspera { display: none !important; }   /* en una mesa no hay venta en espera */
	.salida-bloque { display: flex; gap: 12px; margin-bottom: 12px; padding: 12px 14px; border: 1px solid; border-radius: 12px; }
	.salida-bloque > i { flex: 0 0 auto; margin-top: 2px; font-size: 22px; }
	.salida-bloque.directa { background: var(--t-info-fondo, #F3F7FE); border-color: #C9D8F5; }
	.salida-bloque.directa > i { color: var(--t-oscuro-info, #2F5BB7); }
	.salida-bloque.mesa { background: var(--t-aviso-fondo, #FFF7E6); border-color: #F2D49B; }
	.salida-bloque.mesa > i { color: var(--t-oscuro-aviso, #9A6B12); }
	.salida-bloque p { margin: 0 0 6px; }
	.salida-bloque .form-group { margin: 8px 0 0; }
	@media (max-width: 767px) {
		body.modal-open:has(#panelCaja) #toast-container.toast-top-right { z-index: 1035; }
		.esp-item { grid-template-columns: 1fr; }
		.esp-total { text-align: left; }
		.esp-acciones { grid-column: 1; grid-row: auto; justify-content: flex-start; }
	}
	/* Producto a granel (fraccionable + "Pedir cantidad en venta"), 12-11-2026: ventana Por valor | Por peso */
	.pes-modo { display: flex; gap: 0; margin-bottom: 16px; border: 1px solid var(--t-borde, #e6eaf0); border-radius: 10px; overflow: hidden; }
	.pes-modo button { flex: 1; border: 0; background: var(--t-superficie, #fff); padding: 12px 10px; font-size: 16px; font-weight: 600; color: var(--t-texto-suave, #6b7a90); }
	.pes-modo button + button { border-left: 1px solid var(--t-borde, #e6eaf0); }
	.pes-modo button.activo { background: var(--t-primario, #558B2F); color: #fff; }
	.pes-modo button i { margin-right: 6px; }
	.pes-precio { text-align: center; color: var(--t-texto-suave, #6b7a90); margin-bottom: 10px; font-size: 15px; }
	.pes-precio b { color: var(--t-texto-fuerte, #2b3a55); }
	.pes-entrada { position: relative; }
	.pes-entrada label { display: block; font-size: 12px; text-transform: uppercase; letter-spacing: .3px; color: var(--t-texto-suave, #6b7a90); margin-bottom: 6px; }
	.pes-entrada .pes-input { width: 100%; height: 76px; font-size: 40px; font-weight: 700; text-align: right; padding: 6px 70px 6px 54px;
		border: 2px solid var(--t-borde, #e6eaf0); border-radius: 12px; color: var(--t-texto-fuerte, #2b3a55); background: var(--t-superficie, #fff); }
	.pes-entrada .pes-input:focus { outline: 0; border-color: var(--t-primario, #558B2F); box-shadow: 0 0 0 3px rgba(85, 139, 47, .15); }
	.pes-entrada.pes-error .pes-input { border-color: #c9302c; }
	.pes-entrada.sin-unidad .pes-input { padding-right: 20px; }
	.pes-entrada .pes-pre, .pes-entrada .pes-suf { position: absolute; bottom: 0; height: 76px; line-height: 76px; font-size: 24px; font-weight: 600; color: var(--t-texto-tenue, #8a94a6); }
	.pes-entrada .pes-pre { left: 20px; }
	.pes-entrada .pes-suf { right: 18px; }
	.pes-msg { min-height: 20px; margin: 6px 2px 0; font-size: 13px; color: #c9302c; }
	.pes-resultado { margin-top: 12px; padding: 14px 16px; border-radius: 12px; background: var(--t-fondo-alt, #f7f9fa); display: flex; justify-content: space-between; align-items: baseline; gap: 10px; flex-wrap: wrap; }
	.pes-resultado span { font-size: 14px; color: var(--t-texto-suave, #6b7a90); }
	.pes-resultado b { font-size: 30px; color: var(--t-texto-fuerte, #2b3a55); }
	.pes-nota { margin: 8px 2px 0; font-size: 12px; color: var(--t-texto-tenue, #8a94a6); min-height: 16px; }
	#btnConfirmarPesable { min-width: 140px; font-weight: 700; }

	/* 18-11-2026: Delivery (js.php, sección delivery) */
	.caja-banner-delivery { background: var(--t-aviso-fondo, #fff4e5); border-color: #f0c27a; color: #7a4a00; }
	.caja-delivery .del-datos .form-group { margin-bottom: 8px; }
	.caja-delivery .del-datos label { font-size: 12px; margin-bottom: 2px; }
	.caja-delivery .del-fila { display: flex; gap: 8px; }
	.caja-delivery .del-fila .form-group { flex: 1; min-width: 0; }
	.caja-delivery .del-cobro { display: flex; gap: 6px; margin-top: 4px; }
	.caja-delivery .del-cobro label { flex: 1; margin: 0; padding: 8px 10px; border: 1px solid #EADFD2; border-radius: 10px; cursor: pointer; font-weight: 600; font-size: 13px; }
	.caja-delivery .del-cobro label:has(input:checked) { border-color: #1e7e34; background: var(--t-oscuro-primario-suave, #e8f5ec); color: var(--t-enlace, #14532d); }
	.caja-delivery .del-ayuda { margin: 6px 0 0; font-size: 12px; color: var(--t-texto-suave, #7A6A5E); }
	.caja-delivery .del-ayuda:empty { display: none; }
	/* Cobrando un delivery pendiente: se cobra lo guardado, los productos no se cambian */
	.caja-venta.delivery-bloqueado .caja-linea .cantidad .btn, .caja-venta.delivery-bloqueado .caja-linea .quitar,
	.caja-venta.delivery-bloqueado .caja-linea .editar { visibility: hidden; pointer-events: none; }
	.caja-venta.delivery-bloqueado .caja-linea .cant { pointer-events: none; background: transparent; border-color: transparent; }
	.caja-venta.delivery-bloqueado .caja-busqueda { opacity: .5; pointer-events: none; }
	.caja-delivery-lista { padding: 14px; }
	.caja-delivery-lista .del-barra { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; margin-bottom: 12px; }
	.caja-delivery-lista .del-filtro { margin-left: auto; }
	.del-lista { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 300px), 1fr)); gap: 12px; }
	.del-vacio { grid-column: 1 / -1; padding: 30px; text-align: center; color: var(--t-texto-suave, #7A6A5E); }
	.del-pedido { border: 1px solid #EADFD2; border-left: 5px solid #A89A8C; border-radius: 12px; background: var(--t-superficie, #fff); padding: 12px; display: flex; flex-direction: column; gap: 6px; }
	.del-pedido.est-preparando { border-left-color: #d97706; }
	.del-pedido.est-en_camino { border-left-color: #2563eb; }
	.del-pedido.est-entregado { border-left-color: #16a34a; opacity: .85; }
	.del-pedido.est-anulado { border-left-color: #dc2626; opacity: .6; }
	.del-pedido .del-cab { display: flex; justify-content: space-between; align-items: baseline; gap: 6px; }
	.del-pedido .del-num { font-weight: 800; color: var(--t-texto-fuerte, #2A1D17); font-size: 15px; }
	.del-pedido .del-hora { font-size: 12px; color: var(--t-texto-suave, #7A6A5E); }
	.del-pedido .del-estado { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .4px; padding: 2px 8px; border-radius: 999px; background: var(--t-oscuro-fondo-alt, #f3f4f6); color: var(--t-oscuro-texto, #374151); }
	.del-pedido.est-preparando .del-estado { background: var(--t-aviso-fondo, #fef3c7); color: var(--t-oscuro-aviso, #92400e); }
	.del-pedido.est-en_camino .del-estado { background: var(--t-info-fondo, #dbeafe); color: #1e40af; }
	.del-pedido.est-entregado .del-estado { background: var(--t-oscuro-primario-suave, #dcfce7); color: var(--t-enlace, #166534); }
	.del-pedido.est-anulado .del-estado { background: var(--t-peligro-fondo, #fee2e2); color: var(--t-oscuro-peligro, #991b1b); }
	.del-pedido .del-cliente { font-weight: 700; color: var(--t-texto, #3A2A22); }
	.del-pedido .del-linea { font-size: 13px; color: #4b3a30; }
	.del-pedido .del-linea i { width: 16px; color: #A89A8C; }
	.del-pedido .del-items { font-size: 12px; color: var(--t-texto-suave, #7A6A5E); border-top: 1px dashed #EADFD2; padding-top: 6px; }
	.del-pedido .del-total { display: flex; justify-content: space-between; align-items: center; font-weight: 800; color: var(--t-texto-fuerte, #2A1D17); }
	.del-pedido .del-pago { font-size: 11px; font-weight: 700; padding: 2px 8px; border-radius: 999px; }
	.del-pedido .del-pago.cobrado { background: var(--t-oscuro-primario-suave, #dcfce7); color: var(--t-enlace, #166534); }
	.del-pedido .del-pago.pendiente { background: var(--t-peligro-fondo, #fee2e2); color: var(--t-oscuro-peligro, #991b1b); }
	.del-pedido .del-acciones { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 4px; }
	.del-pedido .del-acciones .btn { flex: 1 1 auto; }
	/* 05-12-2026: pestaña Tótem (mismas tarjetas que Delivery; el color va con el estado del pedido) */
	.caja-delivery-lista .tot-resumen { font-weight: 700; color: var(--t-texto, #3A2A22); }
	.del-pedido.tot-pago_pendiente, .del-pedido.tot-error { border-left-color: #dc2626; }
	.del-pedido.tot-en_preparacion { border-left-color: #d97706; }
	.del-pedido.tot-listo { border-left-color: #16a34a; }
	.del-pedido.tot-en_caja, .del-pedido.tot-cobrando { border-left-color: #2563eb; }
	.del-pedido.tot-no_pagado { border-left-color: #dc2626; opacity: .6; }
	.del-pedido.tot-no_pagado .del-estado { background: var(--t-peligro-fondo, #fee2e2); color: var(--t-oscuro-peligro, #991b1b); }
	.del-pedido.tot-cobrando .del-estado { background: var(--t-info-fondo, #dbeafe); color: #1e40af; }
	.del-pedido.tot-entregado { border-left-color: #16a34a; opacity: .85; }
	.del-pedido.tot-anulado { border-left-color: #dc2626; opacity: .6; }
	.del-pedido.tot-pago_pendiente .del-estado, .del-pedido.tot-error .del-estado, .del-pedido.tot-anulado .del-estado { background: var(--t-peligro-fondo, #fee2e2); color: var(--t-oscuro-peligro, #991b1b); }
	.del-pedido.tot-en_preparacion .del-estado { background: var(--t-aviso-fondo, #fef3c7); color: var(--t-oscuro-aviso, #92400e); }
	.del-pedido.tot-listo .del-estado, .del-pedido.tot-entregado .del-estado { background: var(--t-oscuro-primario-suave, #dcfce7); color: var(--t-enlace, #166534); }
	.del-pedido.tot-en_caja .del-estado { background: var(--t-info-fondo, #dbeafe); color: #1e40af; }
	.del-pedido .del-estado .fa { margin-right: 2px; }
	.del-pedido .tot-error-txt { color: var(--t-oscuro-peligro, #991b1b); }
	.del-pedido .del-acciones [data-totem="imprimir"] { flex: 0 0 auto; }
	#totemPendientes.tot-badge-cobrar { background: #dc2626; color: #fff !important; }   /* .active .badge del tema pone otro color con !important */
	#listaTotem .del-num { white-space: nowrap; }
	/* 05-12-2026: pedido del tótem cargado en la venta y su justificación */
	.caja-banner-totem { background: var(--t-info-fondo, #E8EEFB); border-color: #c9d6f2; color: #1e3a8a; }
	.caja-banner-totem .nombre small { display: block; font-weight: 400; color: var(--t-texto-suave, #7A6A5E); font-size: 12px; }
	.totem-motivo-detalle { margin-bottom: 12px; padding: 10px 12px; border-radius: 10px; background: var(--t-fondo-alt, #FBF8F3); font-size: 13px; }
	.totem-motivo-detalle small { display: block; color: var(--t-texto-suave, #7A6A5E); }
	.del-pedido .tot-quien { font-size: 12px; color: var(--t-texto-suave, #7A6A5E); }
	/* 05-12-2026: para servir aquí o para llevar (tótem): etiqueta en cada pedido y filtro (pestañas Tótem y Cocina) */
	.entrega-tag { display: inline-flex; align-items: center; gap: 5px; padding: 2px 9px; border-radius: 999px; border: 1px solid transparent;
		font-size: 11.5px; font-weight: 700; line-height: 16px; white-space: nowrap; }
	.entrega-tag.entrega-servir { background: #EDE9FE; border-color: #DDD6FE; color: #5B21B6; }
	.entrega-tag.entrega-llevar { background: #CCFBF1; border-color: #99F6E4; color: #115E59; }
	.del-pedido .tot-origen { display: flex; align-items: center; gap: 8px; }
	.del-pedido .tot-origen .entrega-tag { margin-left: auto; }
	.entrega-filtro .entrega-n { font-weight: 700; opacity: .75; }
	.entrega-filtro .entrega-n:empty { display: none; }
	.caja-delivery-lista .entrega-filtro { margin-left: auto; }
	.caja-delivery-lista .entrega-filtro + .del-filtro { margin-left: 0; }
	/* En el celular, los tres botones del filtro en una fila (custom.css pone cada botón a lo ancho) */
	@media (max-width: 480px) {
		.btn-group.entrega-filtro { display: flex; }
		.btn-group.entrega-filtro > .btn { width: auto; flex: 1 1 0; min-width: 0; padding-left: 6px; padding-right: 6px; }
	}

	/* El carro puede quedar angosto incluso en escritorio al redimensionar la mesa. */
	.caja-carro { container: carro / inline-size; }
	@container carro (max-width: 560px) {
		.caja-linea-cab .precio, .caja-linea .precio { display: none; }
		.caja-linea .unitario { display: block; }
	}
	@container carro (max-width: 410px) {
		.caja-linea-cab > :not(.info) { display: none; }
		.caja-linea-cab, .caja-linea { padding-inline: 10px; }
		.caja-linea { display: grid; grid-template-columns: minmax(0, 1fr) max-content 44px; gap: 6px 8px; }
		.caja-linea .info { grid-area: 1 / 1 / 2 / 3; }
		.caja-linea:not(:has(.mover-linea)) .info { grid-column-end: -1; }
		.caja-linea .mover-linea { grid-area: 1 / 3; margin: 0; align-items: center; }
		.caja-linea .mover-linea button { width: 32px; height: 26px; }
		.caja-linea .cantidad, .caja-linea.enviada .cantidad { grid-area: 2 / 1; width: 100%; max-width: 180px; }
		.caja-linea.enviada .cantidad { text-align: left; }
		.caja-linea .cantidad .form-control, .caja-linea .cantidad .btn { height: 44px; }
		.caja-linea .cantidad .btn { width: 44px; padding-inline: 0; }
		.caja-linea .cantidad .cant.fraccion { min-width: 0; }
		.caja-linea .cantidad .caja-umedida { padding-inline: 4px; }
		.caja-linea .subtotal { grid-area: 2 / 2; width: auto; font-size: 15px; }
		.caja-linea .quitar, .caja-linea .quitar-hueco { grid-area: 2 / 3; }
		.caja-linea .quitar { width: 44px; height: 44px; }
		.caja-linea:has(.cant.fraccion) .cantidad { grid-column: 1 / -1; }
		.caja-linea:has(.cant.fraccion) :is(.subtotal, .quitar) { grid-row: 3; }
		.caja-carro-pie { flex-wrap: wrap; gap: 8px; padding: 10px; justify-content: flex-end; }
		.caja-carro-pie select { flex: 1 1 100%; min-width: 0; max-width: none; }
		.caja-carro-pie .total b { font-size: 24px; }
		#btnEnviarMesaBarra { flex: 1 1 100%; min-width: 0; justify-content: center; }
		.caja-banner-mesa { flex-wrap: wrap; gap: 8px; padding-inline: 10px; }
		.caja-banner-mesa .caja-mensaje-mesa { max-width: 100%; }
	}

	@media (max-width: 767px) {
		.caja-venta-lateral .caja-tarjeta, .caja-mesas { padding: 12px; }
		.caja-estado { gap: 8px 14px; }
		.caja-estado > div { white-space: normal; overflow-wrap: break-word; }
		.caja-tab-ayuda { line-height: 1.35; }
		.mesas-herramientas { width: 100%; }
		#filtroTipoMesa { width: 100%; min-width: 0; }
		.mesas-leyenda { gap: 6px 10px; }
		#mesasAyuda { flex-basis: 100%; }
		.mesa-drawer-cuerpo { padding-inline: 10px; }
		.mesa-drawer-titulo h3 { white-space: normal; overflow-wrap: anywhere; }
		.caja-acciones { flex-wrap: wrap; }
		.caja-acciones #btnEnviarMesa, .caja-acciones #btnCobrar { flex: 1 1 auto; min-height: 44px; height: auto; white-space: normal; font-size: 16px; }
		.fav-head, .cli-acciones, .doc-vista-acciones, .dc-acciones, .dc-iguales-n { flex-wrap: wrap; }
		.cli-acciones .btn { flex: 1 1 115px; min-width: 0; }
		.cli-tabs > li > a { padding-inline: 8px; font-size: 14px; }
		#modalPago .modal-body { padding: 12px; }
		.pago-montos { grid-template-columns: repeat(2, minmax(0, 1fr)); }
		.pago-montos > div { padding-inline: 8px; }
		.pago-montos b { font-size: clamp(15px, 5vw, 23px); white-space: normal; overflow-wrap: anywhere; }
		.pago-fila { flex-wrap: wrap; }
		.pago-fila input { width: min(100%, 130px); }
		.dc-modos button, .dc-vacio .btn { white-space: normal; }
		.dc-cliente .form-control, .dc-nuevo input { min-width: 0; }
		#modalMesaProductos .mp-linea { flex-wrap: wrap; gap: 6px 8px; }
		#modalMesaProductos .mp-linea .mp-nombre { flex: 1 1 100%; overflow-wrap: anywhere; }
		#modalMesaProductos .mp-linea .mp-de, #modalMesaProductos .mp-linea .mp-monto { width: auto; }
		#modalMesaProductos .mp-linea .mp-monto { flex: 1 1 auto; }
		.doc-filtros .doc-fecha { flex: 1 1 100%; }
		.doc-filtros .doc-fecha input { min-width: 0; width: auto; flex: 1; }
		.doc-lista { max-height: 45dvh; }
		#docFrame { height: 60dvh; }
		.caja-productos { max-height: 55dvh; }
		.del-lista .del-pedido { min-width: 0; overflow-wrap: anywhere; }
	}
	@media (pointer: coarse) {
		.mesas-herramientas .btn, .mesas-sectores button, #filtroTipoMesa,
		.caja-tabs > li > a, .mesa-drawer-cerrar, .caja-btn-cierre,
		.caja-familias .btn, .dc-modos button { min-height: 44px; }
		.mesa-drawer-cerrar { min-width: 44px; }
		#buscarProducto, #filtroProductos, #docBuscar { font-size: 16px; }
	}

	/* 18-11-2026: pantalla "Imprimiendo…" (js.php, bloquearImpresion): tapa todo mientras salen boleta, precuenta o comanda */
	#bloqueoImpresion { position: fixed; inset: 0; z-index: 20000; display: flex; align-items: center; justify-content: center; padding: 16px;
		background: rgba(42, 29, 23, .45); -webkit-backdrop-filter: blur(3px); backdrop-filter: blur(3px);
		opacity: 0; visibility: hidden; transition: opacity .15s ease, visibility 0s linear .15s; cursor: progress; }
	#bloqueoImpresion.visible { opacity: 1; visibility: visible; transition: opacity .15s ease; }
	#bloqueoImpresion .bloqueo-caja { width: 300px; max-width: 100%; padding: 26px 24px 22px; border-radius: 16px; background: var(--t-superficie, #fff); text-align: center;
		box-shadow: 0 20px 50px rgba(42, 29, 23, .35); transform: translateY(6px) scale(.98); transition: transform .15s ease; }
	#bloqueoImpresion.visible .bloqueo-caja { transform: none; }
	#bloqueoImpresion .bloqueo-icono { position: relative; width: 72px; height: 72px; margin: 0 auto 14px; border-radius: 50%; background: var(--t-oscuro-primario-suave, #e8f5ec);
		color: #1e7e34; font-size: 28px; line-height: 72px; }
	#bloqueoImpresion .bloqueo-giro { position: absolute; inset: -5px; border-radius: 50%; border: 4px solid transparent; border-top-color: #1e7e34;
		border-right-color: rgba(30, 126, 52, .35); animation: bloqueoGiro .8s linear infinite; }
	#bloqueoImpresion .bloqueo-texto { font-size: 18px; font-weight: 700; color: var(--t-texto-fuerte, #2A1D17); }
	#bloqueoImpresion .bloqueo-sub { margin-top: 4px; font-size: 13px; color: var(--t-texto-suave, #7A6A5E); }
	@keyframes bloqueoGiro { to { transform: rotate(360deg); } }
	@media (prefers-reduced-motion: reduce) { #bloqueoImpresion .bloqueo-giro { animation-duration: 2.4s; } }

	/* 19-11-2026: pago electrónico (js.php, sección pago electrónico). Pantalla "Cobrando en la máquina": tapa todo y solo
	   deja cancelar. Barra de cobros sin terminar: arriba de Venta directa / Mesas y recintos / Delivery. */
	#bloqueoPos { position: fixed; inset: 0; z-index: 20010; display: flex; align-items: center; justify-content: center; padding: 16px;
		background: rgba(42, 29, 23, .55); -webkit-backdrop-filter: blur(3px); backdrop-filter: blur(3px);
		opacity: 0; visibility: hidden; transition: opacity .15s ease, visibility 0s linear .15s; }
	#bloqueoPos.visible { opacity: 1; visibility: visible; transition: opacity .15s ease; }
	#bloqueoPos .bloqueo-caja { width: 360px; max-width: 100%; padding: 26px 24px 22px; border-radius: 16px; background: var(--t-superficie, #fff); text-align: center;
		box-shadow: 0 20px 50px rgba(42, 29, 23, .35); }
	#bloqueoPos .bloqueo-icono { position: relative; width: 76px; height: 76px; margin: 0 auto 14px; border-radius: 50%; background: var(--t-info-fondo, #e8f0fb);
		color: #1f5fa8; font-size: 30px; line-height: 76px; }
	#bloqueoPos .bloqueo-giro { position: absolute; inset: -5px; border-radius: 50%; border: 4px solid transparent; border-top-color: #1f5fa8;
		border-right-color: rgba(31, 95, 168, .35); animation: bloqueoGiro .8s linear infinite; }
	#bloqueoPos .pos-monto { font-size: 30px; font-weight: 800; color: var(--t-texto-fuerte, #2A1D17); line-height: 1.1; }
	#bloqueoPos .bloqueo-texto { margin-top: 4px; font-size: 16px; font-weight: 700; color: var(--t-texto-fuerte, #2A1D17); }
	#bloqueoPos .bloqueo-sub { margin-top: 6px; font-size: 13px; color: var(--t-texto-suave, #7A6A5E); }
	#bloqueoPos .pos-tiempo { margin-top: 8px; font-size: 12px; color: #9a8b80; font-variant-numeric: tabular-nums; }
	#bloqueoPos .pos-botones { display: flex; flex-direction: column; gap: 8px; margin-top: 18px; }
	#bloqueoPos .pos-botones .btn { width: 100%; }
	@media (prefers-reduced-motion: reduce) { #bloqueoPos .bloqueo-giro { animation-duration: 2.4s; } }

	.pe-pendientes { margin: 0 0 10px; }
	.pe-pendiente { display: flex; align-items: center; flex-wrap: wrap; gap: 8px 14px; padding: 10px 14px; margin-bottom: 6px; border-radius: 10px;
		background: #eef4ff; border: 1px solid #c7d7f5; border-left: 5px solid #3b6fd4; color: #1e3a6e; }   /* v1.39.11: azul suave (antes amarillo) */
	.pe-pendiente .pe-ico { color: #3b6fd4; }
	.pe-pendiente .pe-detalle { cursor: help; text-decoration: underline dotted; }
	.pe-pendiente.aprobado { background: #e7f6ec; border-color: #b7e2c4; border-left-color: #15803d; color: var(--t-enlace, #14532d); }
	.pe-pendiente.aprobado .pe-ico { color: #15803d; }
	.pe-pendiente .pe-ico { font-size: 22px; }
	.pe-pendiente .pe-info { flex: 1 1 260px; min-width: 0; line-height: 1.35; }
	.pe-pendiente .pe-info b { font-size: 15px; }
	.pe-pendiente .pe-info small { display: block; opacity: .85; }
	.pe-pendiente .pe-monto { font-size: 20px; font-weight: 800; white-space: nowrap; }
	.pe-pendiente .pe-acc { display: flex; flex-wrap: wrap; gap: 6px; }
	.pe-pendiente .pe-acc .btn i { margin-right: 4px; }
	@media (max-width: 767px) { .pe-pendiente .pe-acc { width: 100%; } .pe-pendiente .pe-acc .btn { flex: 1 1 auto; } }

	/* v1.27.0: aviso de stock bajo (js/16_stock_bajo.php). Franja roja arriba, no tapa nada ni impide vender */
	/* v1.102.0: una línea con los totales y "Ver detalle" con tarjetas ordenadas (antes, todos los insumos en un párrafo) */
	.stock-bajo { padding: 8px 10px 8px 14px; margin: 0 0 10px; border-radius: 10px;
		background: var(--t-peligro-fondo, #fdecea); border: 1px solid var(--t-peligro-borde, #f3b8b0); color: var(--t-oscuro-peligro, #8a1c10); font-size: 13px; line-height: 1.45; }
	.stock-bajo .sb-fila { display: flex; align-items: center; gap: 10px; min-width: 0; }
	.stock-bajo .sb-ico { font-size: 17px; color: #c0392b; }
	.stock-bajo .sb-resumen { flex: 1 1 auto; min-width: 0; display: flex; align-items: center; gap: 8px; white-space: nowrap; }
	.stock-bajo .sb-titulo { font-weight: 700; }
	.stock-bajo .sb-pill { flex: 0 0 auto; padding: 1px 9px; border-radius: 999px; font-size: 12px; font-weight: 700;
		background: color-mix(in srgb, currentColor 10%, transparent); }
	.stock-bajo .sb-pill.agotado { background: #c0392b; color: #fff; }
	.stock-bajo .sb-nombres { min-width: 0; overflow: hidden; text-overflow: ellipsis; opacity: .85; }
	.stock-bajo .sb-ver { flex: 0 0 auto; border: 1px solid color-mix(in srgb, currentColor 35%, transparent); background: transparent; color: inherit;
		border-radius: 8px; padding: 3px 10px; font-size: 12px; font-weight: 700; cursor: pointer; }
	.stock-bajo .sb-ver:hover, .stock-bajo .sb-ver:focus { background: color-mix(in srgb, currentColor 8%, transparent); }
	.stock-bajo .sb-ver i { font-size: 10px; margin-left: 3px; }
	.stock-bajo .sb-detalle { display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); gap: 8px; margin-top: 8px; padding-top: 8px;
		border-top: 1px solid color-mix(in srgb, currentColor 18%, transparent); max-height: 210px; overflow-y: auto; }
	.stock-bajo .sb-detalle[hidden] { display: none; }
	.stock-bajo .sb-item { display: flex; flex-direction: column; gap: 3px; min-width: 0; padding: 7px 10px; border-radius: 8px;
		background: var(--t-superficie, #fff); border: 1px solid color-mix(in srgb, currentColor 14%, transparent); }
	.stock-bajo .sb-item b { font-size: 12.5px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
	.stock-bajo .sb-item small { font-size: 11.5px; opacity: .85; }
	.stock-bajo .sb-barra { display: block; height: 4px; border-radius: 4px; background: color-mix(in srgb, currentColor 14%, transparent); overflow: hidden; }
	.stock-bajo .sb-barra i { display: block; height: 100%; background: #e67e22; border-radius: 4px; }
	.stock-bajo .sb-item.agotado { border-color: color-mix(in srgb, #c0392b 45%, transparent); }
	.stock-bajo .sb-item.agotado b { color: #c0392b; }
	.stock-bajo .sb-cerrar { flex: 0 0 auto; border: 0; background: transparent; color: var(--t-oscuro-peligro, #8a1c10); font-size: 18px; line-height: 1; padding: 2px 4px; cursor: pointer; opacity: .7; }
	.stock-bajo .sb-cerrar:hover, .stock-bajo .sb-cerrar:focus { opacity: 1; }
	@media (max-width: 640px) { .stock-bajo .sb-nombres { display: none; } }

	/* v1.29.0: mesa libre bloqueada por una reserva (v1.54.0: color de Apariencia de mesas, ícono y borde marcado) */
	.mesa-card.reservada { border-width: 2px; }
	.mesa-card.reservada .estado { font-weight: 800; white-space: nowrap; font-size: 12px; }
	.mesa-card.reservada .estado .fa { margin-right: 4px; }
	.mesa-card.reservada .atiende { font-size: 11px; opacity: .95; }
	/* v1.54.0: reserva más tarde hoy (la mesa todavía no se bloquea): etiqueta abajo de la mesa */
	.mesa-card .prox-reserva { position: absolute; left: 50%; top: -10px; transform: translateX(-50%); max-width: calc(100% - 12px); padding: 1px 8px;
		border-radius: 10px; box-shadow: 0 1px 3px rgba(0, 0, 0, .25);
		background: var(--mesa-reservada, #6d28d9); color: var(--mesa-reservada-texto, #fff); font-size: 11px; font-weight: 700;
		line-height: 16px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
	.mesa-card .prox-reserva .fa { margin-right: 3px; }
	.mesas-leyenda i.prox-reserva { --mesa-fondo: #fff; border: 2px solid var(--mesa-reservada, #6d28d9); border-top-width: 5px; }
	/* 05-12-2026: monitor de cocina (KDS) en la Caja: pestaña Cocina en la barra de arriba (venta directa y tótem), lista de Mesas y estado en cada mesa */
	.kds-badge-listos { background: var(--t-ok, #15803D); color: #fff; }
	/* Pestaña Cocina: con la cantidad de listos para entregar */
	#cocinaBadgeSel { background: var(--t-ok, #15803D); color: #fff !important; }   /* .active .badge del tema pone otro color con !important */
	.caja-cocina { padding: 14px; }
	.caja-cocina .kds-cab { align-items: center; margin-bottom: 12px; flex-wrap: wrap; }
	.caja-cocina .kds-acciones { display: flex; align-items: center; gap: 8px; margin-left: auto; }
	.caja-cocina .kds-acciones .kds-recargar { height: 34px; }
	.caja-cocina .caja-tarjeta-titulo { margin-bottom: 2px; }
	#kdsListaDirecta { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 280px), 1fr)); gap: 12px; align-items: start; }
	#kdsListaDirecta .kds-vacio { grid-column: 1 / -1; }
	.kds-cab { display: flex; align-items: flex-start; justify-content: space-between; gap: 8px; margin-bottom: 10px; }
	.kds-resumen { font-size: 12.5px; color: var(--t-texto-suave, #7A6A5E); }
	.kds-recargar { flex: 0 0 auto; width: 34px; height: 34px; padding: 0; border: 1px solid var(--t-borde, #EADFD2); border-radius: 10px;
		background: var(--t-superficie, #fff); color: var(--t-texto-suave, #7A6A5E); }
	.kds-recargar:hover { background: var(--t-fondo-alt, #FBF8F3); color: var(--t-texto, #3A2A22); }
	.kds-lista { display: flex; flex-direction: column; gap: 8px; }
	.kds-vacio { padding: 18px 8px; text-align: center; color: var(--t-texto-suave, #7A6A5E); font-size: 13px; }
	.kds-ped { padding: 8px 10px; border: 1px solid var(--t-borde, #EADFD2); border-left: 4px solid var(--t-texto-tenue, #A89A8E); border-radius: 12px;
		background: var(--t-superficie, #fff); }
	.kds-ped-cab { display: flex; align-items: center; flex-wrap: wrap; gap: 4px 8px; }
	.kds-ped-num { font-weight: 800; color: var(--t-texto-fuerte, #2A1D17); }
	.kds-ped-hora { font-size: 12px; color: var(--t-texto-suave, #7A6A5E); }
	.kds-estado { margin-left: auto; display: inline-flex; align-items: center; gap: 5px; padding: 2px 9px; border-radius: 10px; font-size: 11.5px;
		font-weight: 700; white-space: nowrap; }
	.kds-ped-items { list-style: none; margin: 6px 0 0; padding: 0; font-size: 13px; color: var(--t-texto, #3A2A22); }
	.kds-ped-items li { display: flex; align-items: baseline; gap: 6px; padding: 1px 0; }
	.kds-ped-items li .fa { flex: 0 0 14px; text-align: center; color: var(--t-texto-tenue, #A89A8E); }
	.kds-ped-items li.listo { color: var(--t-ok, #15803D); }
	.kds-ped-items li.listo .fa { color: inherit; }
	.kds-ped-items li.preparando .fa { color: var(--t-oscuro-aviso, #9A6B12); }
	.kds-ped-items small { color: var(--t-texto-suave, #7A6A5E); }
	.kds-ped-error { display: flex; align-items: center; gap: 8px; margin-top: 6px; font-size: 12px; color: var(--t-oscuro-peligro, #9B2C22); }
	.kds-ped-error .btn { margin-left: auto; flex: 0 0 auto; }
	.kds-ped.kds-listo { border-left-color: var(--t-ok, #15803D); }
	.kds-ped.kds-preparando { border-left-color: var(--t-aviso, #E3A008); }
	.kds-ped.kds-recibido, .kds-ped.kds-programado { border-left-color: var(--t-oscuro-info, #2F5BB7); }
	.kds-ped.kds-error { border-left-color: var(--t-peligro, #C9372C); }
	.kds-estado.kds-listo, .kds-mesa.kds-listo { background: var(--t-ok, #15803D); color: #fff; }
	.kds-estado.kds-preparando, .kds-mesa.kds-preparando { background: var(--t-aviso-fondo, #FFF4DF); color: var(--t-oscuro-aviso, #9A6B12); }
	.kds-estado.kds-recibido, .kds-estado.kds-programado, .kds-mesa.kds-recibido, .kds-mesa.kds-programado { background: var(--t-info-fondo, #E8EEFB); color: var(--t-oscuro-info, #2F5BB7); }
	.kds-estado.kds-enviando, .kds-mesa.kds-enviando { background: var(--t-fondo-alt, #FBF8F3); color: var(--t-texto-suave, #7A6A5E); }
	.kds-estado.kds-error, .kds-mesa.kds-error { background: var(--t-peligro-fondo, #FDE2E0); color: var(--t-oscuro-peligro, #9B2C22); }
	/* Al actualizar: el ícono da vueltas completas mientras carga; un pedido nuevo entra deslizándose y uno que cambió de estado
	   destella con el color de su estado; la cantidad de listos de la pestaña salta cuando sube */
	.kds-recargar.kds-cargando { color: var(--t-primario, #B4432E); border-color: var(--t-primario, #B4432E); }
	.kds-recargar .fa.kds-gira { animation: kdsGira .7s linear infinite; }
	.kds-ped { --kds-destello: var(--t-fondo-alt, #FBF8F3); }
	.kds-ped.kds-listo { --kds-destello: var(--t-ok-fondo, #DCFCE7); }
	.kds-ped.kds-preparando { --kds-destello: var(--t-aviso-fondo, #FFF4DF); }
	.kds-ped.kds-recibido, .kds-ped.kds-programado { --kds-destello: var(--t-info-fondo, #E8EEFB); }
	.kds-ped.kds-error { --kds-destello: var(--t-peligro-fondo, #FDE2E0); }
	.kds-ped.kds-nuevo { animation: kdsEntra .45s ease-out, kdsDestello 1.8s ease-out; }
	.kds-ped.kds-cambio { animation: kdsDestello 1.8s ease-out; }
	.kds-ped.kds-nuevo .kds-estado, .kds-ped.kds-cambio .kds-estado { animation: kdsSalto .55s ease-out .1s; }
	#cocinaBadgeSel.kds-salto { animation: kdsSalto .55s ease-out; }
	@keyframes kdsGira { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }
	@keyframes kdsEntra { from { opacity: 0; transform: translateY(-10px) scale(.97); } to { opacity: 1; transform: none; } }
	@keyframes kdsDestello { 0%, 30% { background: var(--kds-destello); box-shadow: 0 0 0 3px var(--kds-destello); } 100% { background: var(--t-superficie, #fff); box-shadow: 0 0 0 0 transparent; } }
	@keyframes kdsSalto { 0% { transform: scale(1); } 40% { transform: scale(1.22); } 100% { transform: scale(1); } }
	@media (prefers-reduced-motion: reduce) {
		.kds-ped.kds-nuevo, .kds-ped.kds-cambio, .kds-ped.kds-nuevo .kds-estado, .kds-ped.kds-cambio .kds-estado, #cocinaBadgeSel.kds-salto { animation: none; }
		.kds-recargar .fa.kds-gira { animation-duration: 2.4s; }
	}
	/* Estado en la mesa del plano: etiqueta abajo de la mesa (la de reserva va arriba) */
	.mesa-card .kds-mesa { position: absolute; left: 50%; bottom: -10px; transform: translateX(-50%); max-width: calc(100% - 12px); padding: 1px 8px;
		border-radius: 10px; box-shadow: 0 1px 3px rgba(0, 0, 0, .25); font-size: 11px; font-weight: 700; line-height: 16px; white-space: nowrap;
		overflow: hidden; text-overflow: ellipsis; pointer-events: none; }
	.mesa-card .kds-mesa .fa { margin-right: 3px; }
	#modalKdsMesas .modal-dialog { width: 94%; max-width: 720px; }

	/* v1.77.0: equipo de garzones (entró con PIN). La misma Caja, solo para tomar pedidos en las mesas: sin venta directa,
	   sin cobrar, sin caja ni documentos, sin organizar ni anular mesas completas. El servidor también lo frena
	   (hooks/Permisos.php): esto solo ordena la pantalla. */
	body.modo-garzon #panelApertura,
	body.modo-garzon #lnkVenta, body.modo-garzon #navDelivery, body.modo-garzon #navTotem, body.modo-garzon #navCocina,
	body.modo-garzon .caja-tabs .caja-tab-opcion, body.modo-garzon .caja-estado,
	body.modo-garzon #stockBajo, body.modo-garzon #pePendientes, body.modo-garzon #barraMovil,
	body.modo-garzon #cboLista, body.modo-garzon #cboDocumento,
	body.modo-garzon #btnCobrar, body.modo-garzon #avisoCobroParcial,
	body.modo-garzon #panelPago .caja-tarjeta:not(.caja-resumen),
	body.modo-garzon #opcionesEspera, body.modo-garzon #panelOpciones .caja-tarjeta:not(#opcionesMesa),
	body.modo-garzon #btnMoverMesa, body.modo-garzon #btnCobrarParte, body.modo-garzon #btnCambiarGarzon, body.modo-garzon #btnAnularPedido,
	body.modo-garzon #esperasBadgeSel, body.modo-garzon #dteBadgeSel,
	body.modo-garzon #btnOrganizarMesas, body.modo-garzon #btnAnularVariasMesas, body.modo-garzon #btnAlinearMesas,
	body.modo-garzon #btnCancelarPlano, body.modo-garzon #btnGuardarPlano, body.modo-garzon #mesasAnularBarra { display: none !important; }
	body.modo-garzon #lnkVenta { pointer-events: none; }
	body.modo-garzon .caja-tabs > li:first-child { display: none !important; }
	body.modo-garzon .caja-resumen .fila.total-pagar span:first-child { font-size: 0; }
	body.modo-garzon .caja-resumen .fila.total-pagar span:first-child::before { content: 'Total del pedido'; font-size: 15px; }
	/* Tablet: botones de las mesas y del pedido más fáciles de tocar */
	body.modo-garzon .caja-acciones .btn { min-height: 52px; }
	body.modo-garzon .mesas-sectores button { min-height: 44px; }

	/* v1.78.0: diseño del equipo de garzones (pedido del usuario: "se ve muy vacío") */
	body.modo-garzon .caja-barra { display: none !important; }
	body.modo-garzon .content-wrapper { background: #eef2ea; }
	body.modo-garzon .gz-resumen { display: grid !important; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 12px; margin: 4px 0 16px; }
	body.modo-garzon .gz-resumen[hidden] { display: none !important; }
	.gz-resumen button { display: flex; align-items: center; gap: 12px; padding: 14px 16px; border-radius: 16px; border: 1px solid #dfe6d8; background: #fff;
		color: #1f3a14; text-align: left; cursor: pointer; box-shadow: 0 2px 8px rgba(31, 58, 20, .07); transition: transform .12s, box-shadow .12s, background .12s; }
	.gz-resumen button:hover { transform: translateY(-1px); box-shadow: 0 6px 16px rgba(31, 58, 20, .12); }
	.gz-resumen button:focus-visible { outline: 3px solid #568c30; outline-offset: 2px; }
	.gz-resumen button > .fa { flex: 0 0 44px; height: 44px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 19px;
		background: #eef6e8; color: #3d6b20; }
	.gz-resumen button[data-filtro="libres"] > .fa { background: #f3f4f6; color: #4b5563; }
	.gz-resumen button[data-filtro="pedido"] > .fa { background: #dbeafe; color: #1d4ed8; }
	.gz-resumen button[data-filtro="mias"] > .fa { background: #fef3c7; color: #b45309; }
	.gz-resumen button[data-filtro="uso"] > .fa { background: #ccfbf1; color: #0f766e; }
	.gz-resumen button span { display: flex; flex-direction: column; font-size: 13px; font-weight: 600; line-height: 1.15; }
	.gz-resumen button b { font-size: 26px; font-weight: 800; }
	.gz-resumen button.activo { background: linear-gradient(135deg, #3d6b20, #568c30); color: #fff; border-color: #3d6b20; box-shadow: 0 6px 18px rgba(61, 107, 32, .35); }
	.gz-resumen button.activo > .fa { background: rgba(255, 255, 255, .2); color: #fff; }
	body.modo-garzon .caja-mesas { border-radius: 18px; box-shadow: 0 4px 18px rgba(31, 58, 20, .08); }
	body.modo-garzon #mesasGrilla { min-height: max(340px, calc(100vh - 430px)); }
	body.modo-garzon .mesa-card.gz-atenuada { opacity: .22; filter: grayscale(.6); }
	body.modo-garzon .mesa-card.mia { box-shadow: 0 0 0 3px #f59e0b, 0 6px 16px rgba(0, 0, 0, .18); }
	body.modo-garzon .mesa-card.mia::after { content: '\f005'; font-family: FontAwesome; position: absolute; top: 6px; right: 8px; font-size: 13px; color: #fbbf24;
		text-shadow: 0 1px 2px rgba(0, 0, 0, .45); }
	/* Pie: solo la versión, al centro */
	body.modo-garzon .main-footer { background: transparent; border: 0; }
	body.modo-garzon .main-footer .container { font-size: 0; text-align: center; }
	body.modo-garzon .main-footer .container > *:not(.t-version-pie) { display: none; }
	body.modo-garzon .main-footer .t-version-pie { float: none !important; display: inline-block; font-size: 13px; }
	@media (max-width: 900px) {
		body.modo-garzon .gz-resumen { grid-template-columns: repeat(3, minmax(0, 1fr)); }
	}
	@media (max-width: 560px) {
		body.modo-garzon .gz-resumen { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
		.gz-resumen button { padding: 10px; gap: 8px; }
		.gz-resumen button > .fa { flex-basis: 36px; height: 36px; font-size: 16px; }
		.gz-resumen button b { font-size: 21px; }
	}
</style>
<?php if (!empty($modo_garzon)) : ?>
<script>document.body.classList.add('modo-garzon');</script>
<?php endif; ?>

<div class="row caja">
	<div class="col-xs-12">

		<!-- Sin caja abierta -->
		<div id="panelApertura" class="panel panel-success lobidisable caja-apertura" style="display:none;">
			<div class="panel-heading">
				<div class="panel-title"><h4><i class="pe-7s-unlock"></i>Abrir caja</h4></div>
			</div>
			<div class="panel-body">
				<i class="pe-7s-calculator icono"></i>
				<p class="text-center text-muted" id="textoApertura">No tienes una caja abierta.<br>Ingresa el fondo inicial (sencillo) para comenzar a vender.</p>
				<!-- v1.61.1: documentos que quedaron sin folio en cajas ya cerradas -->
				<div class="alert alert-danger dte-aviso-apertura" id="dteAvisoApertura" hidden><i class="fa fa-exclamation-triangle"></i> <span></span></div>
				<!-- Herramientas > Control de cajas: la caja define la lista de precios y la bodega del stock -->
				<!-- 12-11-2026: primero la empresa y la sucursal; después las cajas de esa sucursal que no están en uso -->
				<div class="form-group" id="grupoEmpresaApertura" style="display:none">
					<label for="cboEmpresaApertura">Empresa</label>
					<select class="form-control" id="cboEmpresaApertura"></select>
				</div>
				<div class="form-group" id="grupoSucursalApertura" style="display:none">
					<label for="cboSucursalApertura">Sucursal</label>
					<select class="form-control" id="cboSucursalApertura"></select>
				</div>
				<div class="form-group" id="grupoControlCaja" style="display:none">
					<label for="cboControlCaja">Caja</label>
					<select class="form-control" id="cboControlCaja"></select>
					<p class="help-block caja-control-info" id="infoControlCaja"></p>
				</div>
				<div class="form-group">
					<label for="fondoInicial">Fondo inicial</label>
					<div class="input-group">
						<span class="input-group-addon">$</span>
						<input type="number" min="0" step="1" class="form-control input-lg" id="fondoInicial" value="0">
					</div>
					<p class="help-block" id="ayudaFondo" style="display:none">Sencillo que quedó en el último cierre.</p>
				</div>
				<button id="btnAbrirCaja" class="btn btn-success btn-lg btn-block"><i class="fa fa-unlock"></i> Abrir caja</button>
			</div>
		</div>

		<!-- Caja abierta -->
		<div id="panelCaja" style="display:none;">
			<button type="button" class="caja-barra-movil" id="barraMovil" aria-controls="cajaCarro">
				<span><i class="pe-7s-cart" aria-hidden="true"></i> Ver venta (<span id="barraItems">0</span>)</span>
				<span id="barraTotal">$0</span>
			</button>
			<!-- 19-11-2026: cobros con tarjeta sin terminar (pago electrónico): cancelar, volver a enviar o aprobar -->
			<div class="pe-pendientes" id="pePendientes" style="display:none" aria-live="polite"></div>
			<!-- v1.27.0: insumos con poco stock (Insumos > stock mínimo). Solo avisa: no tapa nada ni impide vender -->
			<div class="stock-bajo" id="stockBajo" style="display:none" role="status" aria-live="polite"></div>
			<div class="caja-barra">
				<ul class="nav nav-tabs caja-tabs">
					<li class="active"><a href="#tabVenta" data-toggle="tab" id="lnkVenta"><i class="pe-7s-cart"></i> Venta directa</a></li>
					<li id="navMesas" style="display:none"><a href="#tabMesas" data-toggle="tab" id="lnkMesas"><i class="fa fa-th"></i> <span id="lnkMesasTexto">Mesas y recintos</span> <span class="badge" id="mesasOcupadas" style="display:none">0</span></a></li>
					<!-- 18-11-2026: Delivery (Configuraciones > Delivery; js.php, sección delivery) -->
					<li id="navDelivery" style="display:none"><a href="#tabDelivery" data-toggle="tab" id="lnkDelivery"><i class="fa fa-motorcycle"></i> Delivery <span class="badge" id="deliveryAbiertos" style="display:none">0</span></a></li>
					<!-- 05-12-2026: Tótem (solo con el tótem en uso y vinculado a la sucursal; js/18_totem.php) -->
					<li id="navTotem" style="display:none"><a href="#tabTotem" data-toggle="tab" id="lnkTotem"><i class="fa fa-tablet"></i> Tótem <span class="badge" id="totemPendientes" style="display:none">0</span></a></li>
					<!-- 05-12-2026: Cocina: pedidos de venta directa y tótem en el monitor de cocina (KDS); solo si la sucursal de la caja lo tiene vinculado.
					     Con la cantidad de listos para entregar (js/17_monitor_cocina.php). Antes era una pestaña del panel lateral de la venta -->
					<li id="navCocina" style="display:none"><a href="#tabCocina" data-toggle="tab" id="lnkCocina" title="Pedidos en cocina"><i class="fa fa-fire" aria-hidden="true"></i> Cocina <span class="badge" id="cocinaBadgeSel" title="Pedidos listos para entregar" style="display:none">0</span></a></li>
					<?php /* v1.109.0 (pedido del usuario: "esto sácalo, coméntalo por ahora, quizás lo vuelva a usar"): la pestaña Ventas
					   no se muestra. La reemplazan Opciones > Pendientes SII, Reimprimir y Anular. Para volver a usarla, quitar los
					   if (false) de aquí y de #tabVentas, y el aviso de js/13_ventas_creditos_devoluciones.php (cargarVentas). */
					if (false): ?>
					<li class="caja-tab-opcion"><a href="#tabVentas" data-toggle="tab" id="lnkVentas"><i class="pe-7s-note2"></i> Ventas</a></li>
					<?php endif; ?>
					<?php /* v1.110.0 (pedido del usuario: "quiero que comentes este panel ... al presionar en retiro o ingreso mejor se abra un
					   modal"): Ingresos / Retiros se hace en la ventana #modalMovimiento; la pestaña queda comentada */ if (false): ?>
					<li class="caja-tab-opcion"><a href="#tabMovimientos" data-toggle="tab" id="lnkMovimientos"><i class="pe-7s-cash"></i> Ingresos / Retiros</a></li>
					<?php endif; ?>
					<li class="caja-tab-opcion"><a href="#tabCreditos" data-toggle="tab" id="lnkCreditos"><i class="pe-7s-credit"></i> Créditos</a></li>
					<!-- 19-11-2026: sin pestaña "Cierre" (pedido del usuario): se entra con el botón rojo "Cerrar caja" de la derecha.
					     El enlace queda oculto porque lo usa el botón para mostrar el cierre. -->
					<li class="caja-tab-opcion caja-tab-oculta"><a href="#tabCierre" data-toggle="tab" id="lnkCierre"><i class="pe-7s-lock"></i> Cierre</a></li>
				</ul>
				<div class="caja-estado">
					<!-- v1.113.1 (pedido del usuario): no se ve en Venta directa (ahí el cierre está en Opciones); en Mesas y las demás, sí -->
					<button type="button" class="btn btn-danger btn-sm caja-btn-cierre" id="btnIrCierre" title="Contar el dinero y cerrar la caja"><i class="fa fa-lock"></i> Cerrar caja</button>
					<div><small>Caja</small><b id="estCaja">-</b></div>
					<div><small>Apertura</small><b id="estApertura">-</b></div>
				</div>
			</div>

			<div class="tab-content caja-contenido">
				<!-- ===================== VENTA ===================== -->
				<div class="tab-pane fade active in" id="tabVenta">
					<div class="caja-venta">
						<div class="caja-venta-principal">
							<div class="caja-tarjeta caja-busqueda">
								<div class="caja-buscar">
									<i class="fa fa-search"></i>
									<input type="text" id="buscarProducto" class="form-control" placeholder="Buscar por nombre o código · cantidad*código para varios (ej: 3*5)" autocomplete="off">
									<div class="caja-resultados" id="resultados"></div>
								</div>
								<!-- Solo con una mesa sin pedido (sin panel lateral): abre y cierra el panel Favoritos -->
								<button type="button" class="btn btn-default btn-fav-mesa" id="btnFavMesa" title="Favoritos" aria-label="Favoritos" aria-pressed="false" aria-controls="panelFavoritos"><i class="fa fa-star"></i></button>
								<button type="button" class="btn btn-success btn-catalogo btn-icono" id="btnCatalogo" title="Productos por familia (F2)" aria-label="Productos"><i class="fa fa-th-large"></i></button>
								<select id="cboLista" class="form-control" title="Lista de precios"></select>
							</div>

							<div class="caja-tarjeta caja-carro" id="cajaCarro" tabindex="-1" role="region" aria-label="Productos de la venta">
								<div class="caja-banner-mesa" id="bannerMesa" style="display:none">
									<span class="nombre"><i class="fa fa-th"></i> <b id="bannerMesaNum"></b></span>
									<span class="tiempo"><i class="fa fa-clock-o"></i> <span id="bannerMesaTiempo">Sin enviar</span></span>
									<span class="caja-cobro-parcial" id="avisoCobroParcial" style="display:none"><i class="fa fa-scissors"></i> <span id="avisoCobroParcialTexto">Cobrando una parte</span> <a href="#" id="btnCancelarParcial">Cancelar</a></span>
									<!-- 19-11-2026: mensaje general de la mesa, sale impreso en cada comanda de la mesa -->
									<button type="button" class="btn btn-default btn-sm caja-mensaje-mesa" id="btnMensajeMesa" title="Mensaje para toda la mesa: sale en cada comanda"><i class="fa fa-commenting-o"></i> <span id="bannerMesaMensaje">Mensaje a la mesa</span></button>
									<!-- Precuenta (abajo, en Pagar) y las opciones de la mesa (panel Opciones) ya no van en esta franja -->
									<button type="button" class="btn btn-default btn-sm" id="btnSalirMesa"><i class="fa fa-arrow-left"></i> Volver a mesas</button>
								</div>
								<!-- 18-11-2026: tomando o cobrando un delivery en la venta directa -->
								<div class="caja-banner-mesa caja-banner-delivery" id="bannerDelivery" style="display:none">
									<span class="nombre"><i class="fa fa-motorcycle"></i> <b id="bannerDeliveryTexto">Nuevo delivery</b></span>
									<button type="button" class="btn btn-default btn-sm" id="btnSalirDelivery"><i class="fa fa-arrow-left"></i> Volver a delivery</button>
								</div>
								<!-- 05-12-2026: pedido del tótem cargado en la venta (js/18_totem.php): quitar productos o anularlo pide justificación -->
								<div class="caja-banner-mesa caja-banner-totem" id="totemCargaAviso" style="display:none">
									<span class="nombre"><i class="fa fa-tablet"></i> <b id="totemCargaTexto">Pedido del tótem</b> <small id="totemCargaSub"></small></span>
									<button type="button" class="btn btn-default btn-sm" id="btnTotemAnularCarga" title="El cliente se arrepintió: anula el pedido con justificación"><i class="fa fa-ban"></i> Anular pedido</button>
								</div>
								<div class="caja-linea-cab">
									<span class="info">Producto <span class="badge" id="cantItems">0</span></span>
									<span class="precio">Precio</span>
									<span class="cantidad">Cantidad</span>
									<span class="subtotal">Total</span>
									<span class="quitar"></span>
								</div>
								<div class="caja-lineas" id="lineas"></div>
								<div class="caja-carro-pie">
									<select id="cboDocumento" class="form-control" title="Documento"></select>
									<!-- Mesa sin pedido: no hay panel lateral; el envío va aquí, junto al total -->
									<button type="button" class="btn btn-primary btn-lg" id="btnEnviarMesaBarra" disabled><i class="fa fa-paper-plane"></i> Enviar a mesa</button>
									<div class="total">Total <b id="lblTotal">$0</b></div>
								</div>
							</div>
						</div>

						<div class="caja-venta-lateral">
							<!-- Paneles laterales: los botones muestran uno y ocultan los otros (★ Favoritos / Pagar / Opciones), ver js.php -->
							<div class="caja-panel-selector" role="tablist" aria-label="Panel lateral de la venta">
								<button type="button" class="sel-fav" id="btnFavoritos" title="Favoritos" aria-label="Favoritos" aria-pressed="false" aria-controls="panelFavoritos"><i class="fa fa-star"></i></button>
								<button type="button" class="active" data-panel="pago" role="tab" aria-selected="true" aria-controls="panelPago"><i class="fa fa-money"></i> Pagar</button>
								<button type="button" data-panel="opciones" role="tab" aria-selected="false" aria-controls="panelOpciones"><i class="fa fa-sliders"></i> Opciones<span class="caja-espera-badge" id="esperasBadgeSel" title="Ventas en espera" hidden></span><span class="caja-espera-badge dte-badge" id="dteBadgeSel" title="Documentos pendientes de envío al SII" hidden></span></button>
							</div>

							<!-- Panel Pagar: el cobro de siempre (cliente, descuento, observación, totales y Cobrar) -->
							<div class="caja-panel activo" id="panelPago" data-panel="pago" role="tabpanel">
							<!-- 18-11-2026: datos del delivery (solo tomando uno nuevo; al cobrar uno pendiente ya están guardados) -->
							<div class="caja-tarjeta caja-delivery" id="tarjetaDelivery" style="display:none">
								<div class="caja-tarjeta-titulo"><i class="fa fa-motorcycle"></i> Datos del delivery</div>
								<div class="del-datos">
									<div class="form-group"><label for="delNombre">Nombre *</label><input type="text" id="delNombre" class="form-control" maxlength="120" autocomplete="off" placeholder="Quién recibe"></div>
									<div class="form-group"><label for="delTelefono">Teléfono *</label><input type="tel" id="delTelefono" class="form-control" maxlength="30" autocomplete="off" placeholder="Ej: 9 1234 5678"></div>
									<div class="form-group"><label for="delDireccion">Dirección *</label><input type="text" id="delDireccion" class="form-control" maxlength="250" autocomplete="off" placeholder="Calle, número, depto."></div>
									<div class="form-group"><label for="delReferencia">Referencia</label><input type="text" id="delReferencia" class="form-control" maxlength="250" autocomplete="off" placeholder="Ej: casa azul, portón negro"></div>
									<div class="del-fila">
										<div class="form-group" id="grupoDelSector"><label for="delSector">Sector</label><select id="delSector" class="form-control"><option value="0">— Sin sector —</option></select></div>
										<div class="form-group"><label for="delRepartidor">Repartidor</label><select id="delRepartidor" class="form-control"><option value="0">— Sin asignar —</option></select></div>
									</div>
									<div class="del-cobro" id="grupoCobroDelivery" role="radiogroup" aria-label="Cuándo se cobra">
										<label><input type="radio" name="delCobro" id="delCobroAhora" value="ahora" checked> Cobrar ahora</label>
										<label><input type="radio" name="delCobro" id="delCobroEntregar" value="entregar"> Cobrar al entregar</label>
									</div>
								</div>
								<p class="del-ayuda" id="delAyuda"></p>
							</div>
							<div class="caja-tarjeta">
								<div class="caja-tarjeta-titulo">Cliente</div>
								<div class="caja-cliente">
									<input type="text" id="txtCliente" class="form-control" readonly placeholder="Público general">
									<button class="btn btn-default" id="btnBuscarCliente" title="Buscar o crear cliente"><i class="fa fa-search"></i></button>
									<button class="btn btn-default" id="btnEditarCliente" title="Editar los datos de este cliente (dirección, giro, teléfono…)" hidden><i class="fa fa-pencil"></i></button>
									<button class="btn btn-default" id="btnQuitarCliente" title="Quitar cliente"><i class="fa fa-times"></i></button>
								</div>
							</div>

							<div class="caja-tarjeta">
								<div class="form-group">
									<label for="txtDescuento">Descuento</label>
									<div class="input-group">
										<input type="number" min="0" step="1" id="txtDescuento" class="form-control" value="0">
										<span class="input-group-btn">
											<button class="btn btn-default active" data-tipo-desc="monto" type="button">$</button>
											<button class="btn btn-default" data-tipo-desc="porc" type="button">%</button>
										</span>
									</div>
								</div>
								<div class="form-group">
									<label for="txtObservacion">Observación</label>
									<input type="text" id="txtObservacion" maxlength="150" class="form-control" placeholder="Opcional">
								</div>
							</div>

							<div class="caja-tarjeta caja-resumen">
								<div class="fila"><span>Subtotal</span><span id="lblSubtotal">$0</span></div>
								<div class="fila" id="filaEnvio" style="display:none"><span>Incluye envío</span><span id="lblEnvio">$0</span></div>
								<div class="fila descuento" id="filaDescuento" style="display:none"><span>Descuento</span><span id="lblDescuento">$0</span></div>
								<div class="fila con-descuento" id="filaConDescuento" style="display:none"><span>Total con descuento</span><span id="lblConDescuento">$0</span></div>
								<?php /* v1.39.5 (pedido del usuario): Neto e IVA no se muestran en la Caja (venta directa y mesas); se dejan
								   comentados para volver a mostrarlos. En el documento impreso siguen saliendo igual.
								<div class="fila"><span>Neto</span><span id="lblNeto">$0</span></div>
								<div class="fila"><span>IVA (19%)</span><span id="lblIva">$0</span></div>
								*/ ?>
								<div class="fila" id="filaIla" style="display:none"><span>Impuesto adicional (ILA)</span><span id="lblIla">$0</span></div>
								<div class="fila" id="filaExento" style="display:none"><span>Exento</span><span id="lblExento">$0</span></div>
								<div class="fila total-pagar"><span>Total a pagar</span><span id="lblTotalGrande">$0</span></div>
								<?php /* v1.39.7: el recuadro grande del total (v1.39.6) se quitó por pedido del usuario; queda aquí comentado:
								<!-- v1.39.6 (pedido del usuario: "se ve muy vacío"): el total a pagar en grande en el espacio libre -->
								<div class="caja-total-grande" id="cajaTotalGrande">
									<small>Total a pagar</small>
									<b id="lblTotalGrandeX">$0</b>
									<span id="lblCuentaItems">Agrega productos a la venta</span>
								</div>
								*/ ?>
								<div class="caja-acciones">
									<button class="btn btn-default btn-lg" id="btnLimpiar" title="Vaciar venta"><i class="fa fa-trash"></i></button>
									<button class="btn btn-default btn-lg" id="btnPrecuenta" style="display:none" title="Precuenta: imprime el detalle para que el cliente lo revise antes de pagar" aria-label="Precuenta"><i class="fa fa-print"></i></button>
									<button class="btn btn-primary btn-lg" id="btnEnviarMesa" style="display:none" disabled><i class="fa fa-paper-plane"></i> Enviar a mesa</button>
									<button class="btn btn-success btn-lg" id="btnCobrar" disabled><i class="fa fa-money"></i> <span id="txtCobrar">Cobrar</span> <span id="lblCobrar"></span></button>
								</div>
							</div>
							</div>

							<!-- Panel Opciones: lo que antes eran pestañas arriba (Ingresos / Retiros, Créditos y Cierre) -->
							<div class="caja-panel" id="panelOpciones" data-panel="opciones" role="tabpanel">
								<!-- Opciones de la mesa (solo en el panel de la mesa): lo que antes era el menú "Opciones" de la franja azul -->
								<div class="caja-tarjeta" id="opcionesMesa">
									<div class="caja-tarjeta-titulo">Mesa</div>
									<div class="caja-opciones">
										<button type="button" class="caja-opcion opcion-mesa" id="btnMoverMesa" data-mesa="mover"><i class="fa fa-exchange"></i><b>Cambiar mesa</b><small>Pasar todo o parte a otra mesa</small></button>
										<button type="button" class="caja-opcion opcion-mesa" id="btnCobrarParte" data-mesa="dividir"><i class="fa fa-scissors"></i><b>Dividir cuenta</b><small>Cobrar solo una parte</small></button>
										<button type="button" class="caja-opcion opcion-mesa" id="btnCambiarGarzon" data-mesa="garzon"><i class="fa fa-user"></i><b>Cambiar garzón</b><small id="opcionGarzonActual">Quién atiende la mesa</small></button>
										<button type="button" class="caja-opcion opcion-mesa" id="btnReenviarTodo" data-mesa="reenviar"><i class="fa fa-repeat"></i><b>Reenviar a cocina</b><small>Volver a imprimir la comanda</small></button>
										<button type="button" class="caja-opcion opcion-mesa" id="btnPrecuentaOpcion" data-mesa="precuenta"><i class="fa fa-print"></i><b>Precuenta</b><small>Detalle para el cliente</small></button>
										<button type="button" class="caja-opcion opcion-mesa" id="btnAnularPedido" data-mesa="anular"><i class="fa fa-ban"></i><b>Anular pedido</b><small>Anula todo y libera la mesa</small></button>
									</div>
									<p class="opciones-mesa-ayuda" id="opcionesMesaAyuda">Envía el pedido a la mesa para usar estas opciones.</p>
								</div>
								<!-- Ventas en espera (10-11-2026): solo venta directa; lógica en js.php (ventas en espera) -->
								<div class="caja-tarjeta" id="opcionesEspera" hidden>
									<div class="caja-tarjeta-titulo">Venta</div>
									<div class="caja-opciones">
										<button type="button" class="caja-opcion" data-abrir="espera"><i class="fa fa-pause"></i><b>Poner en espera</b><small>Guarda la venta con un nombre</small></button>
										<button type="button" class="caja-opcion" data-abrir="esperas"><i class="fa fa-clock-o"></i><b>Ventas en espera</b><small>Cargar o anular</small><span class="caja-opcion-badge" id="esperasBadge" hidden></span></button>
									</div>
								</div>
								<div class="caja-tarjeta">
									<div class="caja-tarjeta-titulo">Caja</div>
									<div class="caja-opciones">
										<button type="button" class="caja-opcion" data-abrir="ingreso"><i class="fa fa-arrow-down"></i><b>Ingreso</b><small>Dinero que entra a la caja</small></button>
										<button type="button" class="caja-opcion" data-abrir="retiro"><i class="fa fa-arrow-up"></i><b>Retiro</b><small>Retiros y gastos</small></button>
										<button type="button" class="caja-opcion" data-abrir="creditos"><i class="pe-7s-credit"></i><b>Créditos</b><small>Ventas a crédito y abonos</small></button>
										<button type="button" class="caja-opcion" data-abrir="cierre"><i class="pe-7s-lock"></i><b>Cierre</b><small>Contar y cerrar la caja</small></button>
										<!-- v1.109.0 (pedido del usuario): 1) Pendientes SII: solo documentos que no tomaron folio (reenviar o anular
										     envío); 2) Reimprimir: los documentos de esta caja; 3) Anular: con nota de crédito. Lógica en
										     js/08_paneles_documentos_favoritos.php (1 y 2) y js/13_ventas_creditos_devoluciones.php (3) -->
										<button type="button" class="caja-opcion" data-abrir="documentos"><i class="fa fa-cloud-upload"></i><b>Pendientes SII</b><small>Reenviar o anular el envío de boletas y facturas</small><span class="caja-opcion-badge dte-badge" id="dteBadgeDocumentos" title="Documentos pendientes de envío al SII (de todas las cajas)" hidden></span></button>
										<button type="button" class="caja-opcion" data-abrir="reimprimir"><i class="fa fa-print"></i><b>Reimprimir</b><small>Documentos de esta caja</small></button>
										<button type="button" class="caja-opcion" data-abrir="anular"><i class="fa fa-ban"></i><b>Anular</b><small>Documentos con nota de crédito</small></button>
										<!-- v1.122.0 (pedido del usuario): ingreso de la mercadería que llega; el stock de los insumos sube al tiro.
										     Se oculta con Configuraciones > Inventario. Lógica en js/19_ingreso_mercaderia.php -->
										<button type="button" class="caja-opcion" data-abrir="mercaderia" style="display:none"><i class="fa fa-truck"></i><b>Mercadería</b><small>Ingresar lo que llegó al stock</small></button>
									</div>
								</div>
							</div>

							<!-- Panel Favoritos: se abre con el botón ★ del selector (a la izquierda de Pagar) y sale desde la derecha.
							     Los productos marcados «Favorito En Caja» en la Carta, con el precio de la lista elegida. Un clic agrega
							     igual que el buscador; sin «Fijar» vuelve a Pagar. Lógica en js.php (panel Favoritos). -->
							<div class="caja-panel" id="panelFavoritos" data-panel="favoritos" role="region" aria-labelledby="favTitulo">
								<div class="caja-tarjeta caja-favoritos">
									<div class="fav-head">
										<div class="fav-head-text">
											<h4 id="favTitulo" class="fav-title"><i class="fa fa-star" aria-hidden="true"></i> Favoritos</h4>
											<div id="favResumen" class="fav-resumen" aria-live="polite"></div>
										</div>
										<div class="fav-head-acciones">
											<label class="caja-switch fav-fijar" title="Al agregar un producto se queda en Favoritos en vez de volver a Pagar">
												<span class="caja-switch-texto">Fijar</span>
												<input type="checkbox" id="favFijar" role="switch">
												<span class="caja-switch-pista" aria-hidden="true"></span>
											</label>
											<button type="button" id="btnFavRecargar" class="fav-recargar" title="Actualizar favoritos y precios" aria-label="Actualizar favoritos"><i class="fa fa-refresh" aria-hidden="true"></i></button>
										</div>
									</div>
									<div id="favToolbar" class="fav-toolbar" hidden>
										<select id="favFamilia" class="form-control fav-familia" aria-label="Filtrar favoritos por familia"><option value="0">Todas las familias</option></select>
										<!-- v1.30.3: subfamilia (solo si los favoritos tienen) -->
										<select id="favSubfamilia" class="form-control fav-familia" aria-label="Filtrar favoritos por subfamilia" hidden><option value="0">Todas las subfamilias</option></select>
										<div class="fav-vista" role="group" aria-label="Ver favoritos como">
											<button type="button" class="fav-vista-btn" data-fav-vista="iconos" title="Ver como íconos"><i class="fa fa-th-large" aria-hidden="true"></i></button>
											<button type="button" class="fav-vista-btn" data-fav-vista="lista" title="Ver como lista"><i class="fa fa-list" aria-hidden="true"></i></button>
										</div>
									</div>
									<div id="favLista" class="fav-lista"></div>
								</div>
							</div>
						</div>
					</div>
				</div>

				<!-- ===================== MESAS ===================== -->
				<div class="tab-pane fade" id="tabMesas">
					<!-- v1.78.0: resumen del equipo de garzones (solo con PIN): cuántas mesas hay de cada tipo; al tocar, resalta esas -->
					<div class="gz-resumen" id="gzResumen" role="group" aria-label="Ver mesas" hidden>
						<button type="button" data-filtro="todas" class="activo" aria-pressed="true"><i class="fa fa-th-large" aria-hidden="true"></i><span><b id="gzNumTodas">0</b>Todas</span></button>
						<button type="button" data-filtro="libres" aria-pressed="false"><i class="fa fa-circle-o" aria-hidden="true"></i><span><b id="gzNumLibres">0</b>Libres</span></button>
						<button type="button" data-filtro="pedido" aria-pressed="false"><i class="fa fa-cutlery" aria-hidden="true"></i><span><b id="gzNumPedido">0</b>Con pedido</span></button>
						<button type="button" data-filtro="mias" aria-pressed="false"><i class="fa fa-star" aria-hidden="true"></i><span><b id="gzNumMias">0</b>Mis mesas</span></button>
						<button type="button" data-filtro="uso" aria-pressed="false"><i class="fa fa-pencil" aria-hidden="true"></i><span><b id="gzNumUso">0</b>En uso</span></button>
					</div>
					<div class="caja-tarjeta caja-mesas">
						<div class="mesas-barra">
							<div class="mesas-sectores" id="mesasSectores"></div>
							<div class="mesas-herramientas">
								<!-- 19-11-2026: ver todas las mesas o solo las de un tipo (Mantención > Recintos > Tipos de mesa) -->
								<select class="form-control input-sm" id="filtroTipoMesa" title="Ver las mesas de un tipo" style="display:none"></select>
								<!-- 14-11-2026: recargar al tiro (pedidos que llegan de la app de garzones u otra caja) -->
								<button type="button" class="btn btn-default btn-sm" id="btnActualizarMesas" title="Volver a cargar las mesas"><i class="fa fa-refresh"></i> Actualizar</button>
								<!-- 05-12-2026: pedidos de mesa en el monitor de cocina (KDS); solo si la sucursal de la caja lo tiene vinculado -->
								<button type="button" class="btn btn-default btn-sm" id="btnKdsMesas" style="display:none" title="Pedidos de mesa en el monitor de cocina"><i class="fa fa-fire"></i> Cocina <span class="badge kds-badge-listos" id="kdsBadgeMesas" title="Pedidos listos para llevar a la mesa" style="display:none">0</span></button>
								<button type="button" class="btn btn-default btn-sm" id="btnOrganizarMesas"><i class="fa fa-arrows"></i> Organizar mesas</button>
								<!-- v1.33.0: anular varias mesas a la vez (Configuraciones > Modo de la Caja web) -->
								<button type="button" class="btn btn-default btn-sm" id="btnAnularVariasMesas" style="display:none"><i class="fa fa-ban"></i> Anular varias</button>
								<!-- v1.34.1 (pedido del usuario): ordena las mesas en filas parejas cuando el plano quedó desordenado -->
								<button type="button" class="btn btn-default btn-sm" id="btnAlinearMesas" style="display:none" title="Ordena las mesas de este sector en filas parejas, respetando el orden en que están"><i class="fa fa-th"></i> Alinear mesas</button>
								<button type="button" class="btn btn-default btn-sm" id="btnCancelarPlano" style="display:none">Cancelar</button>
								<button type="button" class="btn btn-success btn-sm" id="btnGuardarPlano" style="display:none"><i class="fa fa-check"></i> Guardar plano</button>
							</div>
						</div>
						<div class="mesas-leyenda">
							<span class="leyenda-libre"><i class="libre"></i> Libre</span>
							<span><i class="ocupada"></i> Con pedido</span>
							<span><i class="demora"></i> <span id="leyendaMesaDemora">Desde 1 hora</span></span>
							<span><i class="critica"></i> <span id="leyendaMesaCritica">Desde 2 horas</span></span>
							<span><i class="bloqueada"></i> Bloqueada</span>
							<span class="leyenda-en-uso" style="display:none" title="Abierta en otro equipo, todavía sin nada enviado"><i class="en-uso"></i> En uso</span>
							<span class="leyenda-reserva" style="display:none" title="Mesa libre bloqueada por una reserva (Reservas)"><i class="reservada"></i> Reservada</span>
							<span class="leyenda-prox-reserva" style="display:none" title="La mesa tiene una reserva más tarde hoy; todavía no se bloquea"><i class="prox-reserva"></i> Reserva hoy</span>
							<span class="text-muted" id="mesasAyuda">Toca una mesa libre para tomar el pedido, o una con pedido para agregar productos, pedir la precuenta o cobrar.</span>
						</div>
						<!-- v1.33.0: barra al elegir mesas para anular -->
						<div class="mesas-anular-barra" id="mesasAnularBarra" hidden>
							<i class="fa fa-ban"></i>
							<span id="mesasAnularTexto">Toca las mesas con pedido que quieres anular</span>
							<span class="mab-acciones">
								<button type="button" class="btn btn-default btn-sm" id="btnAnularMesasTodas" title="Elegir todas las mesas con pedido que se ven"><i class="fa fa-check-square-o"></i> Elegir todas</button>
								<button type="button" class="btn btn-default btn-sm" id="btnAnularMesasCancelar">Cancelar</button>
								<button type="button" class="btn btn-danger btn-sm" id="btnAnularMesasConfirmar" disabled><i class="fa fa-ban"></i> Anular</button>
							</span>
						</div>
						<div id="mesasGrilla" tabindex="0" role="region" aria-label="Mesas del recinto"></div>
					</div>
					<!-- v1.110.0 (pedido del usuario: "cuando solo esté activo el módulo de mesas, pon las opciones abajo con los
					     cuadrados, sin que ocupen mucho espacio"): con la Caja en modo solo mesas no se ve el panel Opciones de la
					     venta directa; estos cuadros hacen lo mismo (js/08_paneles_documentos_favoritos.php, data-abrir) -->
					<div class="caja-tarjeta mesas-opciones" id="mesasOpciones" hidden>
						<div class="caja-tarjeta-titulo">Opciones de caja</div>
						<div class="caja-opciones">
							<button type="button" class="caja-opcion" data-abrir="ingreso"><i class="fa fa-arrow-down"></i><b>Ingreso</b></button>
							<button type="button" class="caja-opcion" data-abrir="retiro"><i class="fa fa-arrow-up"></i><b>Retiro</b></button>
							<!-- v1.110.1 (pedido del usuario): sin Créditos ni Cierre (el cierre está arriba, en "Cerrar caja") -->
							<button type="button" class="caja-opcion" data-abrir="documentos"><i class="fa fa-cloud-upload"></i><b>Pendientes SII</b><span class="caja-opcion-badge dte-badge" id="dteBadgeMesas" title="Documentos pendientes de envío al SII (de todas las cajas)" hidden></span></button>
							<button type="button" class="caja-opcion" data-abrir="reimprimir"><i class="fa fa-print"></i><b>Reimprimir</b></button>
							<button type="button" class="caja-opcion" data-abrir="anular"><i class="fa fa-ban"></i><b>Anular</b></button>
							<button type="button" class="caja-opcion" data-abrir="mercaderia" style="display:none"><i class="fa fa-truck"></i><b>Mercadería</b></button>
						</div>
					</div>
				</div>

				<!-- ===================== DELIVERY (18-11-2026) ===================== -->
				<div class="tab-pane fade" id="tabDelivery">
					<div class="caja-tarjeta caja-delivery-lista">
						<div class="del-barra">
							<button type="button" class="btn btn-success" id="btnNuevoDelivery"><i class="fa fa-plus"></i> Nuevo delivery</button>
							<div class="btn-group del-filtro" role="group" aria-label="Qué pedidos ver">
								<button type="button" class="btn btn-default active" data-del-filtro="abiertos">Por entregar</button>
								<button type="button" class="btn btn-default" data-del-filtro="hoy">Todos de hoy</button>
							</div>
							<button type="button" class="btn btn-default" id="btnRecargarDelivery" title="Actualizar"><i class="fa fa-refresh"></i></button>
						</div>
						<div id="listaDelivery" class="del-lista" aria-live="polite"></div>
					</div>
				</div>

				<!-- ===================== TÓTEM (05-12-2026) ===================== -->
				<div class="tab-pane fade" id="tabTotem">
					<div class="caja-tarjeta caja-delivery-lista">
						<div class="del-barra">
							<span class="tot-resumen" id="totemResumen" aria-live="polite"></span>
							<!-- 05-12-2026: para servir aquí o para llevar (lo elige el cliente en el tótem) -->
							<div class="btn-group entrega-filtro" role="group" aria-label="Para servir o para llevar">
								<button type="button" class="btn btn-default active" data-totem-entrega="todos" aria-pressed="true">Todos <span class="entrega-n" data-n="todos"></span></button>
								<button type="button" class="btn btn-default" data-totem-entrega="servir" aria-pressed="false"><i class="fa fa-cutlery" aria-hidden="true"></i> Servir <span class="entrega-n" data-n="servir"></span></button>
								<button type="button" class="btn btn-default" data-totem-entrega="llevar" aria-pressed="false"><i class="fa fa-shopping-bag" aria-hidden="true"></i> Llevar <span class="entrega-n" data-n="llevar"></span></button>
							</div>
							<div class="btn-group del-filtro" role="group" aria-label="Qué pedidos del tótem ver">
								<button type="button" class="btn btn-default active" data-totem-filtro="pendientes" aria-pressed="true">Pendientes</button>
								<button type="button" class="btn btn-default" data-totem-filtro="hoy" aria-pressed="false">Todos de hoy</button>
							</div>
							<button type="button" class="btn btn-default" id="btnRecargarTotem" title="Actualizar" aria-label="Actualizar"><i class="fa fa-refresh"></i></button>
						</div>
						<div id="listaTotem" class="del-lista"></div>
					</div>
				</div>

				<!-- ===================== COCINA (05-12-2026) ===================== -->
				<!-- Pedidos de venta directa (y tótem) enviados al monitor de cocina y su estado (js/17_monitor_cocina.php) -->
				<div class="tab-pane fade" id="tabCocina">
					<div class="caja-tarjeta caja-cocina">
						<div class="kds-cab">
							<div>
								<div class="caja-tarjeta-titulo">Pedidos en cocina</div>
								<div class="kds-resumen" id="kdsResumenDirecta" aria-live="polite"></div>
							</div>
							<div class="kds-acciones">
								<!-- 05-12-2026: para servir aquí o para llevar (pedidos del tótem) -->
								<div class="btn-group entrega-filtro" role="group" aria-label="Para servir o para llevar">
									<button type="button" class="btn btn-default active" data-kds-entrega="todos" aria-pressed="true">Todos <span class="entrega-n" data-n="todos"></span></button>
									<button type="button" class="btn btn-default" data-kds-entrega="servir" aria-pressed="false"><i class="fa fa-cutlery" aria-hidden="true"></i> Servir <span class="entrega-n" data-n="servir"></span></button>
									<button type="button" class="btn btn-default" data-kds-entrega="llevar" aria-pressed="false"><i class="fa fa-shopping-bag" aria-hidden="true"></i> Llevar <span class="entrega-n" data-n="llevar"></span></button>
								</div>
								<button type="button" class="kds-recargar" id="btnKdsRecargarDirecta" title="Actualizar" aria-label="Actualizar pedidos en cocina"><i class="fa fa-refresh" aria-hidden="true"></i></button>
							</div>
						</div>
						<div class="kds-lista" id="kdsListaDirecta"></div>
					</div>
				</div>

				<?php /* v1.109.0: pestaña Ventas comentada (ver lnkVentas arriba) */ if (false): ?>
				<div class="tab-pane fade" id="tabVentas">
					<div class="panel panel-success lobidisable">
						<div class="panel-heading">
							<div class="panel-title"><h4><i class="pe-7s-note2"></i>Ventas de la caja<small class="caja-tab-ayuda">Reimprime, reenvía al SII, devuelve o anula las ventas de este turno</small></h4></div>
							<!-- v1.61.0: con 2 o más documentos sin folio, se reenvían todos de una vez -->
							<button class="btn btn-info btn-sm caja-btn-titulo" id="btnReenviarTodos" style="display:none" title="Reintenta ante el SII todos los documentos de esta caja que no tomaron folio, uno tras otro">
								<i class="fa fa-refresh"></i> Reenviar pendientes (<span id="nReenviarTodos">0</span>)
							</button>
							<button class="btn btn-default btn-sm caja-btn-titulo" id="btnDevolucionBuscar" title="Anular (todo o algunos productos) un documento de cualquier caja, con nota de crédito">
								<i class="fa fa-ban"></i> Anular documento
							</button>
						</div>
						<div class="panel-body table-responsive">
							<table class="table table-bordered table-hover" id="tablaVentas">
								<thead>
									<tr><th>Hora</th><th>Documento</th><th>Folio</th><th>Cliente</th><th>Pago</th><th class="caja-num">Total</th><th class="text-center">Acciones</th></tr>
								</thead>
								<tbody></tbody>
							</table>
						</div>
					</div>
				</div>
				<?php endif; ?>

				<!-- ===================== CRÉDITOS (pago de créditos de clientes) ===================== -->
				<div class="tab-pane fade" id="tabCreditos">
					<div class="row">
						<div class="col-md-4">
							<div class="panel panel-success lobidisable">
								<div class="panel-heading">
									<div class="panel-title"><h4><i class="pe-7s-users"></i>Clientes con deuda<small class="caja-tab-ayuda">Elige el cliente que viene a pagar</small></h4></div>
								</div>
								<div class="panel-body">
									<input type="text" class="form-control" id="credBuscar" placeholder="Buscar cliente por nombre o RUT" autocomplete="off">
									<div class="list-group cred-clientes" id="credClientes"></div>
								</div>
							</div>
						</div>
						<div class="col-md-8">
							<div class="panel panel-success lobidisable">
								<div class="panel-heading">
									<div class="panel-title"><h4><i class="pe-7s-wallet"></i><span id="credTitulo">Ventas a crédito</span><small class="caja-tab-ayuda" id="credSubtitulo">Elige un cliente de la lista</small></h4></div>
								</div>
								<div class="panel-body" id="credDetalle">
									<p class="text-muted text-center" style="margin:30px 0">Elige un cliente para ver sus ventas a crédito pendientes.</p>
								</div>
							</div>
						</div>
					</div>
				</div>

				<!-- ===================== MOVIMIENTOS ===================== -->
				<?php /* v1.110.0: la pestaña Ingresos / Retiros queda comentada (era el panel "Nuevo movimiento" + "Movimientos de la caja").
				   Su formulario y su lista están ahora en la ventana #modalMovimiento, con los mismos id (#montoMov, #obsMov,
				   #btnMovimiento, #tablaMovimientos, #btnAbrirGaveta): la lógica de js/13_ventas_creditos_devoluciones.php sigue igual.
				   Para volver a la pestaña: quitar este if (false) y el de lnkMovimientos, y sacar la ventana. */ if (false): ?>
				<div class="tab-pane fade" id="tabMovimientos"></div>
				<?php endif; ?>

				<!-- ===================== CIERRE ===================== -->
				<div class="tab-pane fade" id="tabCierre">
					<div class="row">
						<div class="col-md-6">
							<div class="panel panel-success lobidisable">
								<div class="panel-heading">
									<div class="panel-title"><h4><i class="pe-7s-graph1"></i>Resumen del sistema<small class="caja-tab-ayuda">Lo que registró el sistema en este turno</small></h4></div>
								</div>
								<div class="panel-body">
									<div class="cierre-cifras">
										<div><small>Fondo inicial</small><b id="cierreFondo">$0</b><em>con el que se abrió</em></div>
										<div><small>Documentos</small><b id="cierreDocs">0</b><em>emitidos en el turno</em></div>
										<div><small>Propinas</small><b id="cierrePropinas">$0</b><em id="cierrePropinasNota">se pagan desde la caja</em></div>
									</div>
									<div id="resumenCierre"></div>
								</div>
							</div>
						</div>
						<div class="col-md-6">
							<div class="panel panel-success lobidisable">
								<div class="panel-heading">
									<div class="panel-title"><h4><i class="pe-7s-calculator"></i>Lo que hay en caja<small class="caja-tab-ayuda">Cuenta el dinero y los comprobantes, y cierra</small></h4></div>
								</div>
								<div class="panel-body caja-cierre-form">
									<div class="cierre-paso">
										<div class="cierre-paso-num">1</div>
										<div class="cierre-paso-cuerpo">
											<label for="efectivoContado">Efectivo contado <span class="text-danger" title="Obligatorio">*</span></label>
											<p class="cierre-nota">Todo el efectivo de la gaveta, con el fondo inicial y después de pagar las propinas<span id="cierrePropinasEfectivo" style="display:none"> en efectivo (las de tarjeta se pagan aparte)</span>.</p>
											<!-- v1.121.0 (cierre 1656 de un cliente: se restaron los retiros dos veces y salió "falta dinero"): qué contar y qué no restar.
											     No muestra lo esperado (cierre ciego): solo los retiros que el mismo cajero registró. -->
											<div class="cierre-aviso-contar" id="cierreAvisoContar">
												<i class="fa fa-info-circle" aria-hidden="true"></i>
												<div>Cuenta los billetes y monedas que hay <b>ahora</b> en la gaveta y escribe ese total, con el fondo de <b id="cierreAvisoFondo">$0</b>.
													<b>No restes los retiros</b> (sueldos, compras, etc.): el sistema ya los descontó.<span id="cierreAvisoRetiros" hidden> Retiros de este turno: <b></b>.</span></div>
											</div>
											<div class="input-group input-group-lg">
												<span class="input-group-addon">$</span>
												<input type="number" min="0" step="1" class="form-control" id="efectivoContado" placeholder="0" inputmode="numeric">
											</div>
										</div>
									</div>
									<div class="cierre-paso" id="pasoComprobantes" hidden>
										<div class="cierre-paso-num">2</div>
										<div class="cierre-paso-cuerpo">
											<label>Comprobantes</label>
											<p class="cierre-nota">Suma los vouchers de cada forma de pago y revisa el total.</p>
											<div id="declaradoOtros"></div>
										</div>
									</div>
									<div class="cierre-total"><span>Total declarado</span><b id="lblDeclarado">$0</b></div>
									<button class="btn btn-danger btn-lg btn-block" id="btnCerrarCaja"><i class="fa fa-lock"></i> Cerrar caja</button>
									<p class="cierre-ayuda"><span id="cierreAyudaCiego"><i class="fa fa-eye-slash"></i> Cierre ciego: no se muestra cuánto efectivo debería haber; la diferencia queda registrada al cerrar.</span>
										<span id="cierreAyudaConsolidado" hidden><i class="fa fa-info-circle"></i> El efectivo viene con lo que dice el sistema (Formas de pago &gt; Es consolidado en caja): si contaste otra cifra, corrígela.</span>
										Después de cerrar no se pueden registrar más ventas en esta caja.</p>
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>

		<!-- Drawer de mesa: al elegir una mesa, su venta (detalle, agregar productos, enviar, precuenta, cobrar y opciones de
		     la mesa) se abre aquí, desde la derecha, sobre la pestaña Mesas. La venta (.caja-venta) se mueve a este panel
		     mientras la mesa está abierta y vuelve a la pestaña Venta al cerrarla; la venta directa que hubiera queda
		     guardada aparte y se recupera al cerrar (js.php, "drawer de mesa"). -->
		<div class="mesa-drawer-fondo" id="mesaDrawerFondo"></div>
		<aside class="mesa-drawer" id="mesaDrawer" role="dialog" aria-modal="true" aria-labelledby="mesaDrawerNombre" aria-hidden="true">
			<div class="mesa-drawer-tirador" id="mesaDrawerTirador" role="separator" aria-orientation="vertical" aria-label="Ancho del panel de la mesa" tabindex="0"
				title="Arrastra para cambiar el ancho (doble clic: ancho de siempre)"></div>
			<div class="mesa-drawer-cab">
				<div class="mesa-drawer-titulo">
					<h3><i class="fa fa-th" aria-hidden="true"></i> <span id="mesaDrawerNombre"></span></h3>
					<small id="mesaDrawerInfo"></small>
				</div>
				<button type="button" class="mesa-drawer-cerrar" id="btnCerrarDrawerMesa" title="Volver a mesas (Esc)" aria-label="Volver a mesas">&times;</button>
			</div>
			<div class="mesa-drawer-cuerpo" id="mesaDrawerCuerpo"></div>
		</aside>
	</div>
</div>

<!-- Modal pago -->
<!-- Productos por familia -->
<div class="modal fade" id="modalProductos" tabindex="-1" role="dialog">
	<div class="modal-dialog" role="document">
		<div class="modal-content">
			<div class="modal-header btn-success">
				<button type="button" class="close" data-dismiss="modal">&times;</button>
				<h4 class="modal-title"><i class="fa fa-th-large"></i> Productos</h4>
			</div>
			<div class="modal-body">
				<div class="caja-buscar">
					<i class="fa fa-filter"></i>
					<input type="text" id="filtroProductos" class="form-control" placeholder="Filtrar en la familia elegida" autocomplete="off">
				</div>
				<div class="caja-familias" id="familias"></div>
				<div class="caja-familias caja-subfamilias" id="subfamilias" hidden></div>
				<div class="caja-productos" id="productos"></div>
			</div>
			<div class="modal-footer modal-productos-pie">
				<span class="text-muted">Toca un producto para agregarlo. En la venta: <b id="modalProductosItems">0</b></span>
				<div class="modal-productos-acciones">
					<label class="caja-switch" title="Al tocar un producto se agrega a la venta y se cierra esta ventana">
						<input type="checkbox" id="chkCerrarAlElegir">
						<span class="caja-switch-pista" aria-hidden="true"></span>
						<span class="caja-switch-texto">Cerrar al seleccionar</span>
					</label>
					<button type="button" class="btn btn-success" data-dismiss="modal"><i class="fa fa-check"></i> Listo</button>
				</div>
			</div>
		</div>
	</div>
</div>

<!-- Opciones > Pendientes SII (v1.109.0; antes Documentos emitidos): documentos de la Caja web que no tomaron folio, para reenviarlos o anular su envío -->
<div class="modal fade" id="modalDocumentos" tabindex="-1" role="dialog" aria-labelledby="docTitulo">
	<div class="modal-dialog" role="document">
		<div class="modal-content">
			<div class="modal-header btn-success">
				<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button>
				<h4 class="modal-title" id="docTitulo"><i class="fa fa-cloud-upload"></i> Pendientes de envío al SII</h4>
			</div>
			<div class="modal-body">
				<p class="doc-ayuda">Boletas, facturas y notas de crédito que no tomaron folio (por internet, el SII o el terminal), de cualquier día y caja.
					<b>Reenviar</b> los manda al SII otra vez; <b>Anular envío</b> deja la venta como comprobante interno (no va al SII).</p>
				<div class="doc-filtros">
					<?php /* v1.109.0: esta ventana es solo para pendientes: sin día ni botón "Pendientes de envío" */ if (false): ?>
					<label class="doc-fecha">Día <input type="date" id="docFecha" class="form-control"></label>
					<button type="button" class="btn btn-default doc-pendientes" id="docSoloPendientes" aria-pressed="false">
						<i class="fa fa-exclamation-triangle"></i> Pendientes de envío <span class="badge" id="docPendientesN" hidden></span>
					</button>
					<?php endif; ?>
					<button type="button" class="btn btn-info doc-reenviar-todos" id="docReenviarTodos" title="Reenvía al SII, uno tras otro, todos los documentos de la lista">
						<i class="fa fa-refresh"></i> Reenviar todos (<span id="docReenviarTodosN">0</span>)
					</button>
					<div class="caja-buscar doc-buscar">
						<i class="fa fa-search"></i>
						<input type="text" id="docBuscar" class="form-control" placeholder="Buscar por cliente, documento o caja" autocomplete="off">
					</div>
					<span class="doc-resumen text-muted" id="docResumen"></span>
				</div>
				<div class="doc-cuerpo">
					<div class="doc-lista" tabindex="0" role="region" aria-label="Lista de documentos emitidos">
						<table class="table table-hover no-alinear" id="tablaDocumentos">
							<thead><tr><th>Fecha</th><th>Documento</th><th>Caja</th><th>Cliente</th><th class="caja-num">Total</th><th class="text-center">Acciones</th></tr></thead>
							<tbody></tbody>
						</table>
					</div>
					<div class="doc-vista">
						<div class="doc-vista-vacia" id="docVistaVacia"><i class="fa fa-file-text-o"></i>Elige un documento para verlo</div>
						<iframe id="docFrame" title="Vista del documento" style="display:none"></iframe>
						<!-- v1.109.0: un pendiente no se reimprime (sin folio): se reimprime en Opciones > Reimprimir después de enviarlo -->
					</div>
				</div>
			</div>
		</div>
	</div>
</div>

<!-- v1.110.0: Ingreso / Retiro en una ventana (pedido del usuario: "al cerrarlo queda en la misma pestaña de donde lo abrió").
     Mismo formulario e id que la antigua pestaña Ingresos / Retiros. Lógica en js/13_ventas_creditos_devoluciones.php -->
<!-- v1.122.0 (pedido del usuario): Opciones > Mercadería. El cajero anota lo que llegó y el stock de cada insumo sube en
     esa cantidad (se graba como una entrada de bodega). Al grabar, ofrece imprimir el comprobante. Lógica en js/19_ingreso_mercaderia.php -->
<div class="modal fade" id="modalMercaderia" tabindex="-1" role="dialog" aria-labelledby="mercTitulo">
	<div class="modal-dialog merc-modal" role="document">
		<div class="modal-content">
			<div class="modal-header btn-success">
				<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button>
				<h4 class="modal-title" id="mercTitulo"><i class="fa fa-truck"></i> Ingreso de mercadería</h4>
			</div>
			<div class="modal-body">
				<div class="merc-cuerpo">
					<div class="merc-form">
						<p class="merc-ayuda"><i class="fa fa-info-circle"></i> Anota lo que llegó: el stock de cada insumo <b>sube</b> en esa cantidad al grabar. Escribe la cantidad en la unidad que muestra cada insumo.</p>
						<div class="merc-fila">
							<div class="merc-bodega">
								<label for="mercBodega">Bodega</label>
								<select class="form-control" id="mercBodega"></select>
							</div>
							<div class="merc-buscar">
								<label for="mercInsumo">Insumo</label>
								<!-- v1.122.3 (pedido del usuario: "ese buscador en el select y el botón, para buscar insumos más rápido"):
								     combo con buscador (select2) y el botón verde que abre la ventana "Buscar insumo" (recetas/buscadorInsumos.php),
								     como en Recetas y Traspaso de bodega -->
								<div class="merc-insumo">
									<select id="mercInsumo" style="width:100%"><option value="0">Cargando insumos…</option></select>
									<button type="button" class="merc-btn-buscar" id="mercBtnBuscar" title="Buscar insumo (por nombre, código o familia)" aria-label="Buscar insumo"><i class="fa fa-th-large"></i></button>
								</div>
							</div>
						</div>
						<div class="merc-tabla">
							<table class="table table-hover no-alinear" id="tablaMercaderia">
								<colgroup><col><col class="merc-w-num"><col class="merc-w-cant"><col class="merc-w-num"><col class="merc-w-quitar"></colgroup>
								<thead><tr><th class="merc-col-ins">Insumo</th><th class="merc-col-num">Stock actual</th><th class="merc-col-cant">Llegó</th><th class="merc-col-num">Queda</th><th class="merc-col-quitar"><span class="sr-only">Quitar</span></th></tr></thead>
								<tbody></tbody>
							</table>
						</div>
						<div class="merc-pie">
							<div class="merc-nota">
								<label for="mercNota">Nota <small class="text-muted">(opcional)</small></label>
								<input type="text" class="form-control" id="mercNota" maxlength="200" placeholder="Ej: proveedor, N° de factura o guía">
							</div>
							<button type="button" class="btn btn-success btn-lg" id="btnMercGrabar"><i class="fa fa-check"></i> Grabar ingreso</button>
						</div>
					</div>
					<!-- v1.123.0 (pedido del usuario): cada ingreso del turno en una tarjeta; al tocarla se abre su detalle encima -->
					<div class="merc-lista">
						<div class="merc-lista-titulo">
							<span>Ingresos de este turno</span>
							<span class="merc-lista-total" id="mercIngresosTotal"></span>
						</div>
						<div class="merc-ingresos" id="mercIngresos" role="list"></div>
						<div class="merc-lista-ayuda"><i class="fa fa-hand-pointer-o"></i> Toca un ingreso para ver su detalle</div>
					</div>
				</div>
			</div>
		</div>
	</div>
</div>

<!-- v1.123.0: detalle de un ingreso de mercadería, encima de la ventana de Mercadería -->
<div class="modal fade" id="modalMercDetalle" tabindex="-1" role="dialog" aria-labelledby="mercDetTitulo">
	<div class="modal-dialog merc-det-modal" role="document">
		<div class="modal-content">
			<div class="modal-header">
				<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button>
				<h4 class="modal-title" id="mercDetTitulo"><i class="fa fa-truck"></i> Ingreso N° <span id="mercDetN"></span></h4>
			</div>
			<div class="modal-body">
				<div class="merc-det-datos" id="mercDetDatos"></div>
				<div class="merc-det-tabla">
					<table class="table no-alinear">
						<colgroup><col><col style="width:110px"><col style="width:110px"><col style="width:110px"></colgroup>
						<thead><tr><th>Insumo</th><th class="text-right">Stock antes</th><th class="text-right">Llegó</th><th class="text-right">Quedó</th></tr></thead>
						<tbody id="mercDetLineas"></tbody>
					</table>
				</div>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-default" data-dismiss="modal">Cerrar</button>
				<button type="button" class="btn btn-success" id="mercDetImprimir"><i class="fa fa-print"></i> Imprimir comprobante</button>
			</div>
		</div>
	</div>
</div>

<div class="modal fade" id="modalMovimiento" tabindex="-1" role="dialog" aria-labelledby="movTitulo">
	<div class="modal-dialog mov-modal" role="document">
		<div class="modal-content">
			<div class="modal-header btn-success">
				<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button>
				<h4 class="modal-title" id="movTitulo"><i class="pe-7s-cash"></i> Ingreso / Retiro de dinero</h4>
			</div>
			<div class="modal-body">
				<div class="mov-cuerpo">
					<div class="mov-form caja-mov-form">
						<!-- v1.110.1 (pedido del usuario): Ingreso y Retiro separados; el tipo lo fija el cuadro que se presionó
						     (los radios quedan ocultos porque los usa js/13 para saber el tipo) -->
						<div class="form-group" hidden>
							<div class="btn-group caja-tipo-mov" data-toggle="buttons">
								<label class="btn btn-default active"><input type="radio" name="tipoMov" value="ingreso" checked> <i class="fa fa-arrow-down"></i> Ingreso</label>
								<label class="btn btn-default"><input type="radio" name="tipoMov" value="egreso"> <i class="fa fa-arrow-up"></i> Retiro / Gasto</label>
							</div>
						</div>
						<div class="form-group">
							<label for="montoMov">Monto</label>
							<div class="input-group">
								<span class="input-group-addon">$</span>
								<input type="number" min="1" step="1" class="form-control" id="montoMov">
							</div>
							<small class="text-muted" id="movDisponible"></small>
						</div>
						<div class="form-group">
							<label for="obsMov">Motivo</label>
							<!-- v1.109.3: cuadro que baja de línea, con el límite de la base (detalle_caja.observacion varchar(100)) -->
							<textarea maxlength="100" rows="4" class="form-control obs-mov" id="obsMov" placeholder="Ej: pago proveedor de pan" aria-describedby="obsMovCuenta"></textarea>
							<small class="obs-mov-cuenta" id="obsMovCuenta">0 / 100</small>
						</div>
						<button class="btn btn-success btn-block" id="btnMovimiento"><i class="fa fa-check"></i> Registrar</button>
						<button type="button" class="btn btn-default btn-block mov-gaveta" id="btnAbrirGaveta" title="Abre el cajón de dinero conectado a la impresora de la caja">
							<i class="fa fa-inbox"></i> Abrir gaveta
						</button>
					</div>
					<div class="mov-lista">
						<div class="mov-lista-titulo">Movimientos de este turno</div>
						<div class="mov-tabla">
							<table class="table table-hover no-alinear" id="tablaMovimientos">
								<thead><tr><th>Fecha</th><th>Motivo</th><th class="caja-num">Ingreso</th><th class="caja-num">Retiro</th></tr></thead>
								<tbody></tbody>
							</table>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>
</div>

<!-- v1.109.0: Opciones > Reimprimir: los documentos de la caja abierta (todos los tipos), con la vista a la derecha.
     Un pendiente de envío al SII no se reimprime hasta enviarlo en Pendientes SII. Lógica en js/08_paneles_documentos_favoritos.php -->
<div class="modal fade" id="modalReimprimir" tabindex="-1" role="dialog" aria-labelledby="reiTitulo">
	<div class="modal-dialog doc-modal" role="document">
		<div class="modal-content">
			<div class="modal-header btn-success">
				<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button>
				<h4 class="modal-title" id="reiTitulo"><i class="fa fa-print"></i> Reimprimir documentos</h4>
			</div>
			<div class="modal-body">
				<div class="doc-filtros">
					<!-- v1.109.1: al abrir, los de esta caja; con el check, también los de cajas anteriores -->
					<label class="anu-anteriores"><input type="checkbox" id="reiAnteriores"> Mostrar también cajas anteriores</label>
					<div class="caja-buscar doc-buscar">
						<i class="fa fa-search"></i>
						<input type="text" id="reiBuscar" class="form-control" placeholder="Buscar por folio, cliente o documento" autocomplete="off">
					</div>
					<span class="doc-resumen text-muted" id="reiResumen"></span>
				</div>
				<div class="doc-cuerpo">
					<div class="doc-lista" tabindex="0" role="region" aria-label="Documentos de esta caja">
						<table class="table table-hover no-alinear" id="tablaReimprimir">
							<thead><tr><th id="reiColFecha">Hora</th><th>Documento</th><th>Folio</th><th>Cliente</th><th class="caja-num">Total</th><th class="text-center">Acciones</th></tr></thead>
							<tbody></tbody>
						</table>
					</div>
					<div class="doc-vista">
						<div class="doc-vista-vacia" id="reiVistaVacia"><i class="fa fa-file-text-o"></i>Elige un documento para verlo</div>
						<iframe id="reiFrame" title="Vista del documento" style="display:none"></iframe>
						<p class="doc-vista-aviso" id="reiAviso" style="display:none"></p>
						<div class="doc-vista-acciones" id="reiVistaAcciones" style="display:none">
							<a class="btn btn-default" id="reiPdf" target="_blank" rel="noopener"><i class="fa fa-file-pdf-o"></i> PDF</a>
							<button type="button" class="btn btn-success" id="reiReimprimir"><i class="fa fa-print"></i> Reimprimir</button>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>
</div>

<!-- v1.109.0: Opciones > Anular: documentos de esta caja (con el check, también de cajas anteriores) para anularlos con nota de
     crédito: electrónica para boletas y facturas, interna para comprobantes. Sin folio del SII no se anula: primero se reenvía
     en Pendientes SII. Al elegir uno se abre la devolución (#modalDevolucion). Lógica en js/13_ventas_creditos_devoluciones.php -->
<div class="modal fade" id="modalAnularDocs" tabindex="-1" role="dialog" aria-labelledby="anuTitulo">
	<div class="modal-dialog doc-modal" role="document">
		<div class="modal-content">
			<div class="modal-header btn-success">
				<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button>
				<h4 class="modal-title" id="anuTitulo"><i class="fa fa-ban"></i> Anular documentos</h4>
			</div>
			<div class="modal-body">
				<p class="doc-ayuda">Se anulan con <b>nota de crédito</b>: electrónica para boletas y facturas, interna para comprobantes. Puedes anular todo o solo algunos productos.</p>
				<div class="doc-filtros">
					<label class="anu-anteriores"><input type="checkbox" id="anuAnteriores"> Mostrar también cajas anteriores</label>
					<div class="caja-buscar doc-buscar">
						<i class="fa fa-search"></i>
						<input type="text" id="anuBuscar" class="form-control" placeholder="Buscar por folio, cliente o documento" autocomplete="off">
					</div>
					<span class="doc-resumen text-muted" id="anuResumen"></span>
				</div>
				<div class="doc-lista anu-lista" tabindex="0" role="region" aria-label="Documentos para anular">
					<table class="table table-hover no-alinear" id="tablaAnular">
						<thead><tr><th id="anuColFecha">Hora</th><th>Documento</th><th>Folio</th><th>Cliente</th><th class="caja-num">Total</th><th class="text-center">Anular</th></tr></thead>
						<tbody></tbody>
					</table>
				</div>
			</div>
		</div>
	</div>
</div>

<!-- Opciones de la mesa > Dividir cuenta: por comensal (arrastrar productos), partes iguales o libre. Cada parte tiene su precuenta y
     se cobra aparte con su propio documento y cliente. Lógica en js.php (dividir cuenta) -->
<div class="modal fade" id="modalDividir" tabindex="-1" role="dialog" aria-labelledby="dcTitulo">
	<div class="modal-dialog" role="document">
		<div class="modal-content">
			<div class="modal-header btn-success">
				<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button>
				<h4 class="modal-title" id="dcTitulo"><i class="fa fa-code-fork"></i> Dividir cuenta · <span id="dcMesa"></span></h4>
			</div>
			<div class="modal-body">
				<div class="dc-modos" role="tablist" id="dcModos">
					<button type="button" data-dc-modo="comensal" role="tab"><i class="fa fa-users"></i> Por comensal</button>
					<button type="button" data-dc-modo="iguales" role="tab"><i class="fa fa-usd"></i> Partes iguales</button>
					<button type="button" data-dc-modo="libre" role="tab"><i class="fa fa-hand-pointer-o"></i> Libre</button>
				</div>
				<div class="dc-resumen" id="dcResumen"></div>

				<section data-dc-vista="comensal">
					<div class="dc-vacio" id="dcComVacio">
						<i class="fa fa-users" aria-hidden="true"></i>
						Organiza los <span class="dc-n"></span> de la mesa entre comensales para dividir la cuenta.<br>
						<button type="button" class="btn btn-primary" id="dcCrearComensales"><i class="fa fa-plus"></i> Crear comensales y asignar productos</button>
					</div>
					<div id="dcTablero" hidden>
						<p class="dc-ayuda">Arrastra cada producto al comensal que corresponde (de a una unidad; con Mayús, todas), o usa los botones bajo cada producto.
							<b>⑂ Dividir</b> reparte un producto entre varios comensales.</p>
						<div class="dc-cols">
							<div class="dc-sin dc-zona" data-zona="0">
								<div class="dc-titulo-col"><i class="fa fa-cube"></i> Sin asignar (<span id="dcSinN">0</span>)</div>
								<div id="dcSinLista"></div>
							</div>
							<div>
								<form class="dc-nuevo" id="dcNuevo" autocomplete="off">
									<input type="text" class="form-control" id="dcNuevoNombre" maxlength="40" placeholder="Nuevo comensal…">
									<button type="submit" class="btn btn-primary"><i class="fa fa-plus"></i> Agregar</button>
								</form>
								<div class="dc-com-lista" id="dcComLista"></div>
							</div>
						</div>
					</div>
				</section>

				<section data-dc-vista="iguales" hidden>
					<div class="dc-iguales-n">
						<label for="dcPartesN">¿En cuántas partes dividir?</label>
						<button type="button" class="btn btn-default" id="dcPartesMenos" aria-label="Una parte menos"><i class="fa fa-minus"></i></button>
						<input type="number" class="form-control" id="dcPartesN" min="2" max="30" step="1" value="2">
						<button type="button" class="btn btn-default" id="dcPartesMas" aria-label="Una parte más"><i class="fa fa-plus"></i></button>
					</div>
					<div class="table-responsive" tabindex="0" role="region" aria-label="Desglose de las partes">
						<table class="dc-partes" id="dcPartes">
							<thead><tr><th>Desglose</th><th></th><th class="num" id="dcPorPersona"></th><th></th></tr></thead>
							<tbody></tbody>
							<tfoot></tfoot>
						</table>
					</div>
					<p class="dc-nota">Cada parte lleva la misma fracción de cada producto (por ejemplo 0,5 de cada uno) y se cobra con su propio documento. Por el redondeo de las cantidades, las partes pueden diferir en unos pesos.</p>
				</section>

				<section data-dc-vista="libre" hidden>
					<div class="dc-vacio">
						<i class="fa fa-hand-pointer-o" aria-hidden="true"></i>
						Elige qué productos y cuántos se pagan ahora; lo demás sigue en la mesa para cobrarlo después.<br>
						<button type="button" class="btn btn-primary" id="dcLibre"><i class="fa fa-list"></i> Elegir productos a cobrar</button>
					</div>
				</section>

				<section data-dc-vista="cobrar" hidden>
					<div class="dc-cobro-cab"><b id="dcCobroNombre"></b><span id="dcCobroTotal"></span></div>
					<div class="dc-cobro-detalle" id="dcCobroDetalle"></div>
					<div class="row">
						<div class="col-sm-5 form-group">
							<label for="dcDocumento">Documento</label>
							<select id="dcDocumento" class="form-control"></select>
						</div>
						<div class="col-sm-7 form-group">
							<label>Cliente</label>
							<div class="dc-cliente">
								<input type="text" class="form-control" id="dcCliente" readonly>
								<button type="button" class="btn btn-default" id="dcBuscarCliente" title="Buscar o crear cliente"><i class="fa fa-search"></i></button>
								<button type="button" class="btn btn-default" id="dcQuitarCliente" title="Quitar cliente"><i class="fa fa-times"></i></button>
							</div>
							<p class="help-block text-danger" id="dcClienteFalta" hidden>Este documento requiere el cliente.</p>
						</div>
					</div>
					<div class="dc-factura" id="dcFactura" hidden>
						<p class="help-block" style="margin:0">Factura: al continuar se piden la razón social, el giro, la dirección y quién la solicita (RUT y nombre).</p>
					</div>
					<div class="dc-acciones">
						<button type="button" class="btn btn-default" id="dcVolver"><i class="fa fa-arrow-left"></i> Volver</button>
						<button type="button" class="btn btn-default" id="dcCobroPrecuenta"><i class="fa fa-print"></i> Precuenta</button>
						<button type="button" class="btn btn-success" id="dcContinuar"><i class="fa fa-money"></i> Continuar al pago</button>
					</div>
				</section>
			</div>
		</div>
	</div>
</div>

<!-- Opciones de la mesa > Cambiar garzón -->
<div class="modal fade" id="modalGarzon" tabindex="-1" role="dialog" aria-labelledby="garzonTitulo">
	<div class="modal-dialog modal-sm" role="document">
		<div class="modal-content">
			<form id="frmGarzon" autocomplete="off">
				<div class="modal-header btn-success">
					<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button>
					<h4 class="modal-title" id="garzonTitulo"><i class="fa fa-user"></i> Cambiar garzón</h4>
				</div>
				<div class="modal-body">
					<p class="garzon-actual"><span id="garzonMesa"></span> · atiende <b id="garzonActual">—</b></p>
					<div class="form-group">
						<label for="garzonNuevo">Nuevo garzón</label>
						<select id="garzonNuevo" class="form-control input-lg"></select>
						<p class="help-block">Queda como garzón de la venta al cobrar (propinas por garzón). Lo ya pedido conserva quién lo envió.</p>
					</div>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
					<button type="submit" class="btn btn-primary" id="btnGuardarGarzon"><i class="fa fa-check"></i> Cambiar</button>
				</div>
			</form>
		</div>
	</div>
</div>

<!-- Opciones > Poner en espera: nombre para reconocer la venta al recuperarla -->
<div class="modal fade" id="modalEspera" tabindex="-1" role="dialog" aria-labelledby="esperaTitulo">
	<div class="modal-dialog" role="document">
		<div class="modal-content">
			<form id="frmEspera" autocomplete="off">
				<div class="modal-header btn-success">
					<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button>
					<h4 class="modal-title" id="esperaTitulo"><i class="fa fa-pause"></i> Poner venta en espera</h4>
				</div>
				<div class="modal-body">
					<p class="text-muted" id="esperaResumen"></p>
					<div class="form-group">
						<label for="esperaNombre">Nombre</label>
						<input type="text" id="esperaNombre" class="form-control input-lg" maxlength="80" placeholder="Ej: Juan, mesa de afuera, pedido teléfono">
						<p class="help-block">La venta queda en Opciones &gt; Ventas en espera y la caja vuelve a quedar libre.</p>
					</div>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
					<button type="submit" class="btn btn-primary" id="btnGuardarEspera"><i class="fa fa-pause"></i> Poner en espera</button>
				</div>
			</form>
		</div>
	</div>
</div>

<!-- 05-12-2026: justificación para quitar productos de un pedido del tótem o anularlo (js/18_totem.php) -->
<div class="modal fade" id="modalTotemMotivo" tabindex="-1" role="dialog" aria-labelledby="totemMotivoTitulo">
	<div class="modal-dialog" role="document">
		<div class="modal-content">
			<form id="frmTotemMotivo" autocomplete="off">
				<div class="modal-header btn-danger">
					<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button>
					<h4 class="modal-title" id="totemMotivoTitulo"><i class="fa fa-tablet"></i> Pedido del tótem</h4>
				</div>
				<div class="modal-body">
					<div class="totem-motivo-detalle" id="totemMotivoDetalle"></div>
					<div class="form-group">
						<label for="totemMotivoTexto">Justificación</label>
						<textarea id="totemMotivoTexto" class="form-control" rows="3" maxlength="250" placeholder="Ej: el cliente se arrepintió, producto agotado, pidió cambiarlo"></textarea>
						<p class="help-block">Obligatoria (al menos 5 caracteres). Queda con tu usuario en Consultas &gt; Auditoría del tótem.</p>
					</div>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-default" data-dismiss="modal">Volver</button>
					<button type="submit" class="btn btn-danger" id="btnTotemMotivo"><i class="fa fa-ban"></i> Confirmar</button>
				</div>
			</form>
		</div>
	</div>
</div>

<!-- Opciones > Ventas en espera: lista para cargar (con la venta vacía) o anular con justificación -->
<!-- 05-12-2026: pedidos de mesa en el monitor de cocina (KDS) y su estado (js/17_monitor_cocina.php) -->
<div class="modal fade" id="modalKdsMesas" tabindex="-1" role="dialog" aria-labelledby="kdsMesasTitulo">
	<div class="modal-dialog" role="document">
		<div class="modal-content">
			<div class="modal-header btn-success">
				<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button>
				<h4 class="modal-title" id="kdsMesasTitulo"><i class="fa fa-fire"></i> Pedidos de mesa en cocina</h4>
			</div>
			<div class="modal-body">
				<div class="kds-cab">
					<div class="kds-resumen" id="kdsResumenMesas" aria-live="polite"></div>
					<button type="button" class="kds-recargar" id="btnKdsRecargarMesas" title="Actualizar" aria-label="Actualizar pedidos de mesa en cocina"><i class="fa fa-refresh" aria-hidden="true"></i></button>
				</div>
				<div class="kds-lista" id="kdsListaMesas"></div>
			</div>
		</div>
	</div>
</div>

<div class="modal fade" id="modalEsperas" tabindex="-1" role="dialog" aria-labelledby="esperasTitulo">
	<div class="modal-dialog" role="document">
		<div class="modal-content">
			<div class="modal-header btn-success">
				<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button>
				<h4 class="modal-title" id="esperasTitulo"><i class="fa fa-clock-o"></i> Ventas en espera</h4>
			</div>
			<div class="modal-body">
				<div id="esperasVistaLista">
					<div class="esp-aviso" id="esperasAviso" hidden><i class="fa fa-info-circle"></i><span></span></div>
					<!-- v1.33.0: Anular todas (Configuraciones > Modo de la Caja web) -->
					<div class="esp-todas" id="esperasTodas" hidden>
						<span id="esperasTodasTexto"></span>
						<button type="button" class="btn btn-danger btn-sm" id="btnAnularEsperasTodas"><i class="fa fa-ban"></i> Anular todas</button>
					</div>
					<div class="esp-lista" id="esperasLista"></div>
				</div>
				<form id="esperasVistaAnular" autocomplete="off" hidden>
					<div class="esp-anular-detalle" id="anularEsperaDetalle"></div>
					<div class="form-group">
						<label for="anularEsperaMotivo">Justificación de la anulación</label>
						<textarea id="anularEsperaMotivo" class="form-control" rows="3" maxlength="250" placeholder="Ej: el cliente se retiró sin pagar, venta duplicada"></textarea>
						<p class="help-block">Queda registrada con tu usuario en Consultas &gt; Anulación de ventas y en la Auditoría de caja.</p>
					</div>
					<div class="text-right">
						<button type="button" class="btn btn-default" id="btnAnularEsperaVolver"><i class="fa fa-arrow-left"></i> Volver</button>
						<button type="submit" class="btn btn-danger" id="btnAnularEsperaConfirmar"><i class="fa fa-ban"></i> Anular venta</button>
					</div>
				</form>
			</div>
		</div>
	</div>
</div>

<!-- Salir de la Caja (menú, cambiar empresa) con una venta en curso: la venta directa pasa a espera y lo no enviado de una mesa queda en la auditoría -->
<div class="modal fade" id="modalSalida" tabindex="-1" role="dialog" aria-labelledby="salidaTitulo" data-backdrop="static">
	<div class="modal-dialog" role="document">
		<div class="modal-content">
			<form id="frmSalida" autocomplete="off">
				<div class="modal-header btn-success">
					<h4 class="modal-title" id="salidaTitulo"><i class="fa fa-exclamation-triangle"></i> Tienes una venta en curso</h4>
				</div>
				<div class="modal-body">
					<div class="salida-bloque directa" id="salidaDirecta">
						<i class="fa fa-shopping-cart"></i>
						<div>
							<p><b>Venta directa</b> · <span id="salidaDirectaResumen"></span></p>
							<p class="text-muted" id="salidaDirectaTexto">Al salir quedará en Opciones &gt; Ventas en espera para recuperarla.</p>
							<div class="form-group" id="salidaNombreGrupo">
								<label for="salidaNombre">Nombre de la venta en espera</label>
								<input type="text" id="salidaNombre" class="form-control" maxlength="80">
							</div>
						</div>
					</div>
					<div class="salida-bloque mesa" id="salidaMesa">
						<i class="fa fa-cutlery"></i>
						<div>
							<p><b id="salidaMesaNombre"></b> · <span id="salidaMesaResumen"></span> sin enviar</p>
							<p class="text-muted">Si sales, esos productos no se envían a la mesa y quedan registrados como omitidos en la auditoría de caja.</p>
						</div>
					</div>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-default" data-dismiss="modal" id="btnSalidaQuedarme">Quedarme en la caja</button>
					<button type="submit" class="btn btn-primary" id="btnSalidaConfirmar"></button>
				</div>
			</form>
		</div>
	</div>
</div>

<div class="modal fade" id="modalPago" tabindex="-1" role="dialog">
	<div class="modal-dialog" role="document">
		<div class="modal-content">
			<div class="modal-header btn-success">
				<button type="button" class="close" data-dismiss="modal">&times;</button>
				<h4 class="modal-title">Cobrar <span id="pagoTotal"></span> <small id="pagoTotalDetalle"></small></h4>
			</div>
			<div class="modal-body">
				<div class="pago-montos">
					<div class="total"><small>Total a pagar</small><b id="pagoTotalConPropina">$0</b></div>
					<div><small>Pagado</small><b id="pagoPagado">$0</b></div>
					<div class="falta" id="cajaFalta"><small>Falta</small><b id="pagoFalta">$0</b></div>
					<div class="vuelto"><small>Vuelto</small><b id="pagoVuelto">$0</b></div>
				</div>
				<div class="pago-propina" id="bloquePropina" style="display:none">
					<div class="checkbox checkbox-success" style="display:inline-block; margin:0 10px 0 0">
						<input type="checkbox" id="chkPropina"><label for="chkPropina" style="font-weight:bold">Propina <span id="lblPorPropina"></span></label>
					</div>
					<input type="number" min="0" step="1" class="form-control input-sm" id="txtPropina" value="0">
				</div>
				<div class="pago-agregados" id="filasPago"></div>
				<div class="alert alert-warning" id="avisoReglaPago" style="display:none; margin:8px 0 0; padding:8px 12px"></div>

				<div class="pago-cuerpo">
					<div class="pago-formas" id="botonesFpago"></div>
					<div class="pago-monto">
						<label for="montoPago">Monto en <span id="nombreFpagoSel"></span></label>
						<div class="input-group">
							<span class="input-group-addon">$</span>
							<input type="number" min="1" step="1" inputmode="numeric" autocomplete="off" required class="form-control" id="montoPago">
						</div>
						<div class="pago-billetes" id="billetesPago"></div>
						<button type="button" class="btn btn-default" id="btnAgregarPago"><i class="fa fa-plus"></i> Agregar pago <small class="text-muted">(Enter)</small></button>
						<!-- Venta directa: se imprime en la comanda y en el documento (venta.nombre_retira) -->
						<div class="pago-retira" id="grupoRetira">
							<label for="txtRetira"><i class="fa fa-user"></i> Nombre de quien retira <small>(opcional)</small></label>
							<input type="text" class="form-control" id="txtRetira" maxlength="60" autocomplete="off" placeholder="Ej: Juan Pérez">
						</div>
						<button type="button" class="btn btn-success btn-pago-exacto" id="btnPagoExacto" title="Completa lo que falta con la forma de pago elegida y registra la venta">
							<i class="fa fa-bolt"></i> Pago exacto
						</button>
					</div>
				</div>
			</div>
			<div class="modal-footer">
				<div class="checkbox checkbox-success caja-chk-imprimir">
					<input type="checkbox" id="chkImprimirVenta" class="chk-imprimir"><label for="chkImprimirVenta"><i class="fa fa-print"></i> Imprimir ticket</label>
					<!-- v1.111.4 (pedido del usuario): ancho de papel oculto en el cobro (queda el que tenga el computador, 80 por defecto) -->
					<select class="cbo-papel" style="display:none" title="Ancho del papel de la impresora"><option value="80">80 mm</option><option value="58">58 mm</option></select>
				</div>
				<div class="checkbox checkbox-success caja-chk-imprimir caja-chk-comanda">
					<input type="checkbox" id="chkImprimirComanda" class="chk-comanda"><label for="chkImprimirComanda" title="Una comanda por destino de impresión (cocina, barra…) con el mensaje de cada producto"><i class="fa fa-cutlery"></i> Imprimir comanda</label>
				</div>
				<button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
				<button type="button" class="btn btn-primary btn-lg" id="btnConfirmarPago" disabled><i class="fa fa-check"></i> Confirmar venta</button>
			</div>
		</div>
	</div>
</div>

<!-- Modal productos de la mesa: cambiar o dividir mesa, cobrar una parte o anular parte de un producto -->
<div class="modal fade" id="modalMesaProductos" tabindex="-1" role="dialog">
	<div class="modal-dialog" role="document">
		<div class="modal-content">
			<div class="modal-header btn-success">
				<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
				<h4 class="modal-title" id="mpTitulo"></h4>
			</div>
			<div class="modal-body">
				<p class="text-muted" id="mpAyuda"></p>
				<div id="mpLineas"></div>
				<div class="mp-resumen"><span id="mpResumenTexto">Seleccionado</span><span id="mpResumenMonto">$0</span></div>
				<div class="mp-campo" id="mpCampoDestino">
					<label for="mpDestino">Pasar a la mesa</label>
					<select class="form-control" id="mpDestino"></select>
				</div>
				<div class="mp-campo" id="mpCampoMotivo">
					<label for="mpMotivo">Motivo</label>
					<input type="text" class="form-control" id="mpMotivo" maxlength="100" placeholder="Ej: el cliente no lo quiso">
				</div>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
				<button type="button" class="btn btn-primary" id="mpConfirmar"></button>
			</div>
		</div>
	</div>
</div>

<!-- Modal propina: se pregunta al presionar Cobrar -->
<!-- 18-11-2026: delivery. Mensaje para WhatsApp (copiar o abrir WhatsApp con el mensaje) -->
<div class="modal fade" id="modalDeliveryWsp" tabindex="-1" role="dialog" aria-labelledby="delWspTitulo">
	<div class="modal-dialog" role="document">
		<div class="modal-content">
			<div class="modal-header">
				<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button>
				<h4 class="modal-title" id="delWspTitulo"><i class="fa fa-whatsapp"></i> Mensaje para WhatsApp</h4>
			</div>
			<div class="modal-body">
				<textarea id="delWspTexto" class="form-control" rows="14" aria-label="Mensaje"></textarea>
				<p class="help-block">Puedes cambiar el texto antes de copiarlo.</p>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-default" data-dismiss="modal">Cerrar</button>
				<button type="button" class="btn btn-primary" id="btnDelWspCopiar"><i class="fa fa-copy"></i> Copiar mensaje</button>
				<a class="btn btn-success" id="btnDelWspAbrir" href="#" target="_blank" rel="noopener"><i class="fa fa-whatsapp"></i> Abrir WhatsApp</a>
			</div>
		</div>
	</div>
</div>

<!-- 18-11-2026: delivery. Cambio de estado: "En camino" (con repartidor) o "Anular" (con motivo) -->
<div class="modal fade" id="modalDeliveryEstado" tabindex="-1" role="dialog" aria-labelledby="delEstTitulo">
	<div class="modal-dialog modal-sm" role="document">
		<div class="modal-content">
			<div class="modal-header">
				<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button>
				<h4 class="modal-title" id="delEstTitulo"></h4>
			</div>
			<div class="modal-body">
				<div class="form-group" id="delEstGrupoRep"><label for="delEstRepartidor">Repartidor</label><select id="delEstRepartidor" class="form-control"></select></div>
				<div class="form-group" id="delEstGrupoMotivo"><label for="delEstMotivo">Motivo de la anulación *</label><input type="text" id="delEstMotivo" class="form-control" maxlength="200"></div>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
				<button type="button" class="btn btn-primary" id="btnDelEstConfirmar">Confirmar</button>
			</div>
		</div>
	</div>
</div>

<!-- 05-12-2026: se quitó la ventana "¿Agregar propina?" (modalPropina): la propina se maneja en el pago (#bloquePropina) -->
<!-- Datos de la factura (11-11-2026): se piden al cobrar con factura, también en las mesas y al cobrar una parte.
     Se guardan con la venta (venta_receptor): la emisión y el ticket usan estos datos. Ver js.php (datos de la factura). -->
<div class="modal fade" id="modalFactura" tabindex="-1" role="dialog" aria-labelledby="facTitulo">
	<div class="modal-dialog" role="document">
		<div class="modal-content">
			<div class="modal-header btn-success">
				<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button>
				<h4 class="modal-title" id="facTitulo"><i class="fa fa-file-text-o"></i> Datos de la factura</h4>
			</div>
			<form class="modal-body" id="frmFactura" autocomplete="off" novalidate>
				<div class="fac-cliente"><span>Cliente</span> <b id="facRut"></b></div>
				<div class="form-group" id="facPreviosGrupo" hidden>
					<label for="facPrevios">Usar los datos de</label>
					<select id="facPrevios" class="form-control"></select>
				</div>
				<div class="form-group">
					<label for="facRazon">Razón social *</label>
					<input type="text" id="facRazon" class="form-control" maxlength="100">
				</div>
				<!-- Giro, dirección y solicitante se eligen de las listas del cliente (Clientes > Datos para factura y sus facturas
				     anteriores); con "Otro…" se escriben (largos máximos del SII: giro 40, dirección 70, ciudad 20) -->
				<div class="form-group">
					<label for="facGiroSel">Giro *</label>
					<select id="facGiroSel" class="form-control"></select>
					<input type="text" id="facGiro" class="form-control fac-otro" maxlength="40" placeholder="Escribe el giro (hasta 40 caracteres)" hidden>
				</div>
				<div class="form-group">
					<label for="facDirSel">Dirección (sucursal del cliente) *</label>
					<select id="facDirSel" class="form-control"></select>
				</div>
				<div class="row" id="facDirOtra" hidden>
					<div class="col-sm-7 form-group">
						<label for="facDireccion">Dirección *</label>
						<input type="text" id="facDireccion" class="form-control" maxlength="70" placeholder="Calle y número (hasta 70 caracteres)">
					</div>
					<div class="col-sm-5 form-group">
						<label for="facComuna">Comuna *</label>
						<select id="facComuna" class="form-control"></select>
					</div>
				</div>
				<div class="row">
					<div class="col-sm-5 form-group">
						<label for="facCiudad">Ciudad</label>
						<input type="text" id="facCiudad" class="form-control" maxlength="20">
					</div>
					<div class="col-sm-7 form-group">
						<label for="facContacto">Contacto (teléfono o correo)</label>
						<input type="text" id="facContacto" class="form-control" maxlength="80">
					</div>
				</div>
				<fieldset class="fac-solicita">
					<legend>Quién solicita la factura</legend>
					<div class="form-group">
						<label for="facSolSel">Solicitante *</label>
						<select id="facSolSel" class="form-control"></select>
					</div>
					<div class="row" id="facSolOtro" hidden>
						<div class="col-sm-5 form-group">
							<label for="facRutSol">RUT *</label>
							<input type="text" id="facRutSol" class="form-control" maxlength="12" placeholder="12345678-9">
						</div>
						<div class="col-sm-7 form-group">
							<label for="facNombreSol">Nombre *</label>
							<input type="text" id="facNombreSol" class="form-control" maxlength="80">
						</div>
					</div>
				</fieldset>
				<div class="form-group" style="margin-top: 14px">
					<label for="facMotivo">Motivo de la solicitud</label>
					<input type="text" id="facMotivo" class="form-control" maxlength="200" placeholder="Opcional. Se imprime en la factura">
				</div>
				<div class="checkbox checkbox-success fac-guardar" id="facGuardarGrupo" hidden>
					<input type="checkbox" id="facGuardarFicha" checked><label for="facGuardarFicha">Guardar en la ficha del cliente lo nuevo (dirección, giro o solicitante)</label>
				</div>
			</form>
			<div class="modal-footer">
				<button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
				<button type="button" class="btn btn-success" id="btnFacturaContinuar"><i class="fa fa-arrow-right"></i> Continuar al pago</button>
			</div>
		</div>
	</div>
</div>

<!-- Modal agregados / mensajes del producto -->
<!-- Producto a granel (fraccionable + "Pedir cantidad en venta"): se vende por valor (lo que marca la balanza) o por peso -->
<div class="modal fade" id="modalPesable" tabindex="-1" role="dialog" aria-labelledby="pesableTitulo">
	<div class="modal-dialog" role="document">
		<div class="modal-content">
			<div class="modal-header btn-success">
				<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button>
				<h4 class="modal-title" id="pesableTitulo"></h4>
			</div>
			<div class="modal-body">
				<div class="pes-modo" role="tablist">
					<button type="button" data-modo="valor" role="tab"><i class="fa fa-usd"></i>Por valor</button>
					<button type="button" data-modo="peso" role="tab"><i class="fa fa-balance-scale"></i>Por peso</button>
				</div>
				<p class="pes-precio">Precio: <b id="pesablePrecio"></b></p>
				<div class="pes-entrada" id="pesableEntrada">
					<label for="txtPesable" id="pesableEtiqueta"></label>
					<span class="pes-pre" id="pesablePre"></span>
					<input type="text" inputmode="decimal" autocomplete="off" spellcheck="false" class="pes-input" id="txtPesable">
					<span class="pes-suf" id="pesableSuf"></span>
				</div>
				<p class="pes-msg" id="pesableMsg"></p>
				<div class="pes-resultado">
					<span id="pesableResEtiqueta"></span>
					<b id="pesableRes">—</b>
				</div>
				<p class="pes-nota" id="pesableNota"></p>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
				<button type="button" class="btn btn-success btn-lg" id="btnConfirmarPesable" disabled><i class="fa fa-check"></i> Agregar</button>
			</div>
		</div>
	</div>
</div>

<!-- 05-12-2026 (combos y tamaños): producto con tamaños (Carta > Tamaños): se elige el tamaño y sigue como siempre -->
<div class="modal fade" id="modalVariantes" tabindex="-1" role="dialog">
	<div class="modal-dialog" role="document">
		<div class="modal-content">
			<div class="modal-header btn-success">
				<button type="button" class="close" data-dismiss="modal">&times;</button>
				<h4 class="modal-title" id="variantesTitulo"></h4>
			</div>
			<div class="modal-body">
				<div class="var-sub" id="variantesSub"></div>
				<div class="var-lista" id="listaVariantes"></div>
			</div>
		</div>
	</div>
</div>
<div class="modal fade" id="modalOpciones" tabindex="-1" role="dialog">
	<div class="modal-dialog" role="document">
		<div class="modal-content">
			<div class="modal-header btn-success">
				<button type="button" class="close" data-dismiss="modal">&times;</button>
				<h4 class="modal-title" id="opcionesTitulo"></h4>
			</div>
			<div class="modal-body">
				<!-- v1.24.0: armar el menú (Productos > Menú): por cada categoría se eligen sus productos -->
				<div id="opcionesMenu" style="display:none">
					<div id="listaMenu"></div>
					<hr>
				</div>
				<div id="opcionesAgregados" style="display:none">
					<h5 class="ag-encabezado"><b>Agregados</b> <span id="opcionesMaxAgregados" class="ag-max-pill"></span></h5>
					<div class="opcion-lista" id="listaAgregados"></div>
					<hr>
				</div>
				<div id="opcionesMensajes" style="display:none">
					<h5><b>Indicaciones</b></h5>
					<div class="opcion-lista" id="listaMensajes"></div>
				</div>
				<div class="form-group" style="margin-top:8px">
					<!-- 19-11-2026: se aclara que la nota es el mensaje del producto (sale en la comanda) -->
					<label for="txtNotaProducto">Nota <small class="text-muted" style="font-weight:400">· mensaje del producto, sale impreso en la comanda</small></label>
					<input type="text" class="form-control" id="txtNotaProducto" maxlength="100" placeholder="Mensaje del producto. Ej: sin cebolla, bien cocido">
				</div>
			</div>
			<div class="modal-footer">
				<span class="pull-left" style="font-size:16px; padding-top:6px">Precio: <b id="opcionesPrecio"></b></span>
				<button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
				<button type="button" class="btn btn-success" id="btnConfirmarOpciones">Agregar</button>
			</div>
		</div>
	</div>
</div>

<!-- v1.25.0: armar una promo de sushi (Productos > Promos Sushi). js.php abrirSushi -->
<div class="modal fade" id="modalSushi" tabindex="-1" role="dialog">
	<div class="modal-dialog" role="document">
		<div class="modal-content">
			<div class="modal-header btn-success">
				<button type="button" class="close" data-dismiss="modal">&times;</button>
				<h4 class="modal-title" id="sushiTitulo"></h4>
			</div>
			<div class="modal-body">
				<div class="su-avance">
					<div class="su-cifra"><small id="suUnidadTotal">Total</small><b id="suTotal">0</b></div>
					<div class="su-cifra"><small>Configuradas</small><b id="suConfiguradas">0</b></div>
					<div class="su-cifra pendiente" id="suPendCifra"><small>Pendientes</small><b id="suPendientes">0</b></div>
					<div class="su-barra"><div class="progress"><div class="progress-bar" id="suBarra" style="width:0%"></div></div><small id="suPorcentaje">0%</small></div>
				</div>
				<div class="su-cols">
					<div>
						<div class="su-tarjeta">
							<div class="su-tit"><span><i class="fa fa-th-large"></i> <span id="suTitGrupos">Grupos de piezas</span></span>
								<button type="button" class="btn btn-success btn-sm" id="btnSushiNuevo"><i class="fa fa-plus"></i> Agregar grupo</button></div>
							<div class="su-grupos" id="suGrupos"></div>
						</div>
						<!-- v1.32.0: salsas aparte de los extras; las dos son opcionales y con su máximo -->
						<div class="su-tarjeta" id="suSalsasCaja" style="display:none">
							<div class="su-tit"><span><i class="fa fa-tint"></i> Salsas <small class="text-muted">(opcional)</small></span><small id="suSalsasMax" class="text-muted"></small></div>
							<div id="suSalsas" data-tipo="salsa"></div>
						</div>
						<div class="su-tarjeta" id="suExtrasCaja" style="display:none">
							<div class="su-tit"><span><i class="fa fa-plus-square-o"></i> Extras <small class="text-muted">(opcional)</small></span><small id="suExtrasMax" class="text-muted"></small></div>
							<div id="suExtras" data-tipo="extra"></div>
						</div>
					</div>
					<div class="su-tarjeta" id="suEditor">
						<div class="su-tit"><span id="suEditorTit">Nuevo grupo</span></div>
						<div class="su-sec">
							<div class="su-sec-tit"><span id="suTitCant">Piezas</span><small id="suPiezasAyuda"></small></div>
							<div class="su-piezas">
								<button type="button" class="btn btn-default" id="suMenos"><i class="fa fa-minus"></i></button>
								<input type="text" inputmode="numeric" class="form-control" id="suPiezas" autocomplete="off">
								<button type="button" class="btn btn-default" id="suMas"><i class="fa fa-plus"></i></button>
								<span id="suAtajos"></span>
							</div>
						</div>
						<div class="su-sec" id="suSecBase"><div class="su-sec-tit"><span>Base</span><small></small></div><div class="su-chips" data-tipo="base"></div></div>
						<div class="su-sec" id="suSecRelleno"><div class="su-sec-tit"><span>Rellenos</span><small></small></div><div class="su-chips" data-tipo="relleno"></div></div>
						<div class="su-sec" id="suSecEnvoltorio"><div class="su-sec-tit"><span>Envuelto en</span><small></small></div><div class="su-chips" data-tipo="envoltorio"></div></div>
						<!-- v1.26.1: nota de este roll / grupo (sale en la comanda junto a él) -->
						<div class="su-sec">
							<div class="su-sec-tit"><span id="suTitNotaGrupo">Nota del grupo</span><small>opcional · sale en la comanda</small></div>
							<input type="text" class="form-control" id="suNotaGrupo" maxlength="100" placeholder="Ej: sin palta, bien tostado">
						</div>
						<div class="su-editor-pie">
							<button type="button" class="btn btn-default" id="btnSushiCancelarGrupo">Cancelar</button>
							<button type="button" class="btn btn-success" id="btnSushiGuardarGrupo"><i class="fa fa-check"></i> Guardar grupo</button>
						</div>
					</div>
				</div>
				<!-- v1.32.0: dejar la promo fija (solo administradores): en la Caja se agrega así, sin preguntar -->
				<div class="checkbox checkbox-success" id="suFijaCaja" style="margin:12px 0 0; display:none">
					<input type="checkbox" id="chkSushiFija"><label for="chkSushiFija"><b>Dejar esta promo fija</b> <small class="text-muted">· desde ahora se agrega siempre armada así, sin preguntar (se quita en Carta &gt; Promos Sushi)</small></label>
				</div>
				<div class="form-group" style="margin:12px 0 0">
					<label for="txtNotaSushi">Nota de la promo completa <small class="text-muted" style="font-weight:400">· sale una sola vez en la comanda</small></label>
					<input type="text" class="form-control" id="txtNotaSushi" maxlength="100" placeholder="Ej: sin sésamo, palillos extra">
				</div>
			</div>
			<div class="modal-footer">
				<span class="pull-left" style="font-size:16px; padding-top:6px">Precio: <b id="sushiPrecio"></b></span>
				<button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
				<button type="button" class="btn btn-success" id="btnConfirmarSushi">Agregar</button>
			</div>
		</div>
	</div>
</div>

<!-- Modal autorización de administrador -->
<div class="modal fade" id="modalAutorizacion" tabindex="-1" role="dialog" data-backdrop="static">
	<div class="modal-dialog modal-sm" role="document">
		<div class="modal-content">
			<form id="frmAutorizacion" autocomplete="off">
				<div class="modal-header btn-success">
					<h4 class="modal-title"><i class="fa fa-lock"></i> Autorización</h4>
				</div>
				<div class="modal-body">
					<p id="autorizacionMotivo"></p>
					<p class="text-danger" id="autorizacionError" style="display:none"></p>
					<div class="form-group">
						<label for="cboAutorizador">Administrador</label>
						<select id="cboAutorizador" class="form-control"></select>
					</div>
					<div class="form-group">
						<label for="txtClaveAdmin">Clave</label>
						<input type="password" id="txtClaveAdmin" class="form-control" autocomplete="new-password">
					</div>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
					<button type="submit" class="btn btn-primary">Autorizar</button>
				</div>
			</form>
		</div>
	</div>
</div>

<!-- Modal venta registrada -->
<!-- Inventario de insumos al cierre de turno (los marcados con "Inventario en cierre de turno" en Insumos) -->
<div class="modal fade" id="modalInventarioCierre" tabindex="-1" role="dialog" data-backdrop="static">
	<div class="modal-dialog modal-lg" role="document">
		<div class="modal-content">
			<div class="modal-header">
				<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
				<h4 class="modal-title"><i class="fa fa-cubes"></i> Inventario de cierre</h4>
			</div>
			<div class="modal-body">
				<p class="inv-cierre-nota">Cuenta lo que queda de cada insumo. <b>Lo que ingreses reemplaza al stock del sistema</b> al cerrar la caja.</p>
				<div class="table-responsive">
					<table class="table inv-cierre-tabla">
						<thead><tr><th>Insumo</th><th class="text-right">Stock sistema</th><th class="text-right">Contado</th><th class="text-right">Diferencia</th></tr></thead>
						<tbody id="invCierreFilas"></tbody>
					</table>
				</div>
			</div>
			<div class="modal-footer">
				<span class="inv-cierre-resumen" id="invCierreResumen"></span>
				<button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
				<button type="button" class="btn btn-primary btn-lg" id="btnInvCierreContinuar"><i class="fa fa-check"></i> Continuar al cierre</button>
			</div>
		</div>
	</div>
</div>

<!-- v1.61.0: lo que respondió el proveedor de facturación en cada intento de emisión de un documento -->
<div class="modal fade" id="modalEnviosDte" tabindex="-1" role="dialog">
	<div class="modal-dialog modal-lg" role="document">
		<div class="modal-content">
			<div class="modal-header">
				<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
				<h4 class="modal-title"><i class="fa fa-history"></i> Envíos al SII <small id="enviosDteTitulo"></small></h4>
			</div>
			<div class="modal-body">
				<p class="envios-dte-nota">Cada intento de emisión ante el proveedor de facturación, del más nuevo al más antiguo. Toca una fila para ver la respuesta completa.</p>
				<div class="table-responsive">
					<table class="table table-bordered envios-dte-tabla">
						<thead><tr><th>Fecha</th><th>Cuándo</th><th>Resultado</th><th>Mensaje</th><th class="text-right">Tiempo</th></tr></thead>
						<tbody id="enviosDteFilas"></tbody>
					</table>
				</div>
				<pre id="enviosDteRespuesta" class="envios-dte-respuesta" style="display:none"></pre>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-info" id="btnEnviosDteReenviar" style="display:none"><i class="fa fa-refresh"></i> Reenviar</button>
				<button type="button" class="btn btn-default" data-dismiss="modal">Cerrar</button>
			</div>
		</div>
	</div>
</div>

<div class="modal fade" id="modalVentaOk" tabindex="-1" role="dialog" data-backdrop="static">
	<div class="modal-dialog" role="document">
		<div class="modal-content venta-ok">
			<div class="venta-ok-icono"><i class="fa fa-check"></i></div>
			<h3 id="ventaOkTitulo">Venta registrada</h3>
			<p class="venta-ok-doc" id="ventaOkDoc"></p>
			<div class="venta-ok-vuelto" id="ventaOkVuelto"></div>
			<p id="ventaOkAviso" class="alert alert-danger" style="display:none; text-align:left; padding:8px 10px"></p>
			<div class="venta-ok-acciones">
				<a class="btn btn-default" id="ventaOkTicket" target="_blank"><i class="fa fa-print"></i> Imprimir ticket</a>
				<a class="btn btn-default" id="ventaOkPdf" target="_blank"><i class="fa fa-file-pdf-o"></i> Ver PDF</a>
			</div>
			<button class="btn btn-success btn-lg btn-block" data-dismiss="modal" id="btnNuevaVenta">Nueva venta</button>
			<div class="venta-ok-ayuda">Enter para continuar</div>
		</div>
	</div>
</div>

<!-- v1.23.0: vuelto en grande mientras se imprime el documento (pago en efectivo con vuelto) -->
<div class="modal fade" id="modalVuelto" tabindex="-1" role="dialog">
	<div class="modal-dialog modal-sm" role="document">
		<div class="modal-content vuelto-modal">
			<div class="vuelto-icono"><i class="fa fa-money"></i></div>
			<div class="vuelto-etiqueta">Vuelto a entregar</div>
			<div class="vuelto-monto" id="vueltoMonto">$0</div>
			<div class="vuelto-detalle">
				<div><span>Total</span><b id="vueltoTotal">$0</b></div>
				<div><span>Recibido</span><b id="vueltoRecibido">$0</b></div>
			</div>
			<div class="vuelto-imprimiendo" id="vueltoImprimiendo"><i class="fa fa-print"></i> Imprimiendo el documento…</div>
			<button type="button" class="btn btn-success btn-lg btn-block" data-dismiss="modal" id="btnVueltoListo">Listo</button>
			<div class="venta-ok-ayuda">Enter para continuar</div>
		</div>
	</div>
</div>

<!-- Modal devolución (nota de crédito interna) -->
<div class="modal fade" id="modalDevolucion" tabindex="-1" role="dialog">
	<div class="modal-dialog modal-lg" role="document">
		<div class="modal-content">
			<div class="modal-header btn-success">
				<button type="button" class="close" data-dismiss="modal">&times;</button>
				<h4 class="modal-title"><i class="fa fa-ban"></i> Anular documento · Nota de crédito</h4>
			</div>
			<div class="modal-body">
				<form id="devBusqueda" class="row">
					<div class="col-sm-6 form-group">
						<label for="devDocumento">Documento de la venta</label>
						<select id="devDocumento" class="form-control"></select>
					</div>
					<div class="col-sm-3 form-group">
						<label for="devFolio">Folio</label>
						<input type="number" min="1" step="1" id="devFolio" class="form-control">
					</div>
					<div class="col-sm-3 form-group">
						<label class="hidden-xs">&nbsp;</label>
						<button type="submit" class="btn btn-success btn-block"><i class="fa fa-search"></i> Buscar</button>
					</div>
				</form>
				<div id="devContenido" style="display:none">
					<div class="dev-info" id="devInfo"></div>
					<div class="table-responsive">
						<table class="table table-bordered table-condensed" id="devLineas">
							<thead>
								<tr><th>Producto</th><th class="text-center hidden-xs">Vendido</th><th class="text-center hidden-xs">Ya devuelto</th>
									<th class="text-center dev-col-cant">Devolver</th><th class="caja-num">Monto</th></tr>
							</thead>
							<tbody></tbody>
						</table>
					</div>
					<!-- v1.111.1 (pedido del usuario): "Devolver todo" separado de lo demás; marca o quita todas las cantidades -->
					<div class="dev-barra">
						<span>Pon en <b>Devolver</b> la cantidad de cada producto</span>
						<button type="button" class="btn dev-todo" id="btnDevTodo" aria-pressed="false"><i class="fa fa-check-square-o"></i> <span>Devolver todo</span></button>
					</div>
					<!-- v1.111.1 (pedido del usuario): sin "Devolver el dinero en": el dinero sale solo de las formas de pago con que
					     se cobró la venta (Mcaja::repartoDevolucion) -->
					<div class="form-group dev-motivo">
						<label for="devMotivo">Motivo</label>
						<input type="text" id="devMotivo" class="form-control" maxlength="150" placeholder="Ej: producto en mal estado">
					</div>
					<div class="dev-total">
						<span class="dev-total-icono"><i class="fa fa-undo"></i></span>
						<div class="dev-total-texto"><b>Total a devolver</b><small>Lo pagado, con el descuento de la venta y sin propina. El stock vuelve a bodega.</small></div>
						<strong id="devTotal">$0</strong>
					</div>
					<!-- v1.111.0 (pedido del usuario): dice si la nota de crédito anula todo el documento o solo una parte -->
					<div class="dev-alcance" id="devAlcance" hidden></div>
				</div>
			</div>
			<div class="modal-footer">
				<!-- v1.111.3 (pedido del usuario): oculto; la nota de crédito siempre se imprime, en 80 mm (js/13, btnConfirmarDevolucion) -->
				<div class="checkbox checkbox-success caja-chk-imprimir" style="display:none">
					<input type="checkbox" id="chkImprimirDev" class="chk-imprimir"><label for="chkImprimirDev"><i class="fa fa-print"></i> Imprimir ticket</label>
					<select class="cbo-papel" title="Ancho del papel de la impresora"><option value="80">80 mm</option><option value="58">58 mm</option></select>
				</div>
				<button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
				<button type="button" class="btn btn-danger" id="btnConfirmarDevolucion" disabled><i class="fa fa-undo"></i> Registrar devolución</button>
			</div>
		</div>
	</div>
</div>

<!-- Modal cliente -->
<div class="modal fade" id="modalCliente" tabindex="-1" role="dialog">
	<div class="modal-dialog" role="document">
		<div class="modal-content">
			<div class="cli-cab">
				<div class="cli-cab-icono"><i class="fa fa-user"></i></div>
				<div><h4 class="modal-title">Cliente</h4><small>Busca un cliente, créalo o cambia sus datos</small></div>
				<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button>
			</div>
			<div class="modal-body">
				<ul class="nav nav-tabs cli-tabs">
					<li class="active"><a href="#tabBuscarCliente" data-toggle="tab"><i class="fa fa-search"></i> Buscar</a></li>
					<li><a href="#tabNuevoCliente" data-toggle="tab" id="tabClienteForm"><i class="fa fa-plus"></i> Nuevo</a></li>
				</ul>
				<div class="tab-content">
					<div class="tab-pane active" id="tabBuscarCliente">
						<div class="cli-buscar"><i class="fa fa-search"></i><input type="text" class="form-control" id="txtBuscarCliente" placeholder="Nombre o RUT" autocomplete="off"></div>
						<div class="list-group" id="resultadosCliente"></div>
					</div>
					<div class="tab-pane" id="tabNuevoCliente">
						<form id="frmCliente">
							<input type="hidden" name="id_cliente" value="">
							<div class="cli-editando" id="cliEditando" hidden><i class="fa fa-pencil"></i> Editando a <b id="cliEditandoNombre"></b>. Los cambios quedan guardados en la ficha del cliente.</div>
							<div class="cli-campos">
								<div class="form-group"><label for="caja-cliente-nombre">Nombre / Razón social *</label><input id="caja-cliente-nombre" name="nombre_cliente" class="form-control" maxlength="100" required></div>
								<div class="form-group"><label for="caja-cliente-rut">RUT *</label><input id="caja-cliente-rut" name="rut" class="form-control" placeholder="12.345.678-9" maxlength="12" required></div>
								<div class="form-group"><label for="caja-cliente-giro">Giro</label><input id="caja-cliente-giro" name="giro" class="form-control" maxlength="100"></div>
								<div class="form-group"><label for="caja-cliente-direccion">Dirección</label><input id="caja-cliente-direccion" name="direccion" class="form-control" maxlength="100"></div>
								<div class="form-group"><label for="cboComuna">Comuna</label><select name="id_comuna" id="cboComuna" class="form-control"></select></div>
								<div class="form-group"><label for="caja-cliente-telefono">Teléfono</label><input id="caja-cliente-telefono" name="telefono" class="form-control" maxlength="30"></div>
								<div class="form-group"><label for="caja-cliente-correo">Correo</label><input id="caja-cliente-correo" name="mail" type="email" class="form-control" maxlength="100"></div>
							</div>
							<p class="cli-ayuda"><i class="fa fa-info-circle"></i> Para facturas el cliente necesita RUT, giro, dirección y comuna.</p>
							<div class="cli-acciones">
								<button type="button" class="btn btn-default" id="btnCancelarEdicion" style="display:none">Cancelar</button>
								<button type="submit" class="btn btn-success" id="btnGuardarCliente"><i class="fa fa-check"></i> Guardar y usar</button>
							</div>
						</form>
					</div>
				</div>
			</div>
		</div>
	</div>
</div>
