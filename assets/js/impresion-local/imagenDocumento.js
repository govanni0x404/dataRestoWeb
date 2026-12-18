/*
 * 17-11-2026: boletas, precuentas y comandas con el diseño de la página (views/caja/ticket.php, precuenta.php y
 * comanda.php) impresas como IMAGEN por el agente de impresión (impresionWeb.exe), directo y sin el cuadro de
 * impresión del navegador.
 *
 * El agente solo acepta imágenes por dirección web: con la orden img_url las descarga él mismo. Se probó con el botón
 * "Probar imagen" de Destinos de impresión el 17-11-2026; con data URL o base64 no imprime nada.
 *
 * Pasos:
 * 1. La página se abre en un marco oculto (?imagen=1, sin window.print).
 * 2. Cada hoja (.ticket) se dibuja con html2canvas al ancho del papel (512 puntos en 80 mm, 384 en 58 mm) y se pasa a
 *    blanco y negro puro (la térmica no tiene grises).
 * 3. Se sube al servidor (Caja/subirImagenImpresion), que la guarda 10 minutos.
 * 4. Al agente se le manda img_url con ImagenImpresion/ver/<clave>.png, más avance y corte.
 *
 * Uso: ImagenDocumento.imprimir(urlPagina, destino, { subir: urlSubida, copias: 1, hojas: 'todas' })
 *   devuelve la promesa de ImpresionLocal.imprimir ({impresora}). Si falla, quien llama decide qué hacer
 *   (js.php imprime con el formato del agente, para que no quede sin imprimir).
 */
(function (global) {
	'use strict';

	// 0..255: más claro que esto queda blanco. 18-11-2026: 170 → 155, los bordes grises de las letras engrosaban todo
	// (con 135 los trazos quedaban de 1 punto, muy finos para la térmica)
	var UMBRAL = 155;

	function cargarMarco(url) {
		return new Promise(function (ok, mal) {
			var f = document.createElement('iframe');
			f.setAttribute('aria-hidden', 'true');
			// Fuera de la pantalla pero con tamaño real: html2canvas necesita que la página esté dibujada
			f.style.cssText = 'position:fixed;left:-10000px;top:0;width:420px;height:2000px;border:0;visibility:hidden;';
			var listo = false;
			var t = setTimeout(function () { if (!listo) { listo = true; f.remove(); mal(new Error('La página del documento no cargó a tiempo')); } }, 20000);
			// Primero se agrega y después se le da la dirección: Chrome avisa "cargado" también por la página en blanco
			// inicial del marco, y ese aviso se ignora
			document.body.appendChild(f);
			f.onload = function () {
				if (listo) return;
				var href = '';
				try { href = String(f.contentWindow.location.href); } catch (e) { href = ''; }
				if (href === '' || href === 'about:blank') return;
				listo = true;
				clearTimeout(t);
				ok(f);
			};
			f.src = url + (url.indexOf('?') < 0 ? '?' : '&') + 'imagen=1';
		});
	}

	/** Espera las imágenes de la página (el timbre PDF417 es una imagen). */
	function esperarImagenes(doc) {
		var imgs = Array.prototype.slice.call(doc.images || []);
		return Promise.all(imgs.map(function (im) {
			if (im.complete) return null;
			return new Promise(function (ok) { im.onload = im.onerror = function () { ok(); }; });
		}));
	}

	/**
	 * Estilos de impresión aplicados en pantalla: fondo blanco y sin botones.
	 * 18-11-2026: ya no se fuerza la negrita en boleta y precuenta (el usuario la encontró muy gruesa); en negrita queda
	 * solo lo que la página marca así (total, títulos, comanda).
	 */
	function estilosImpresion(doc) {
		var s = doc.createElement('style');
		s.textContent = 'body{background:#fff!important;margin:0!important}.acciones{display:none!important}'
			+ '.ticket{margin:0!important;box-shadow:none!important}';
		doc.head.appendChild(s);
	}

	function blancoYNegro(canvas) {
		var ctx = canvas.getContext('2d');
		var img = ctx.getImageData(0, 0, canvas.width, canvas.height), d = img.data;
		for (var i = 0; i < d.length; i += 4) {
			// Lo transparente cuenta como blanco
			var lum = d[i + 3] < 128 ? 255 : (0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2]);
			var v = lum < UMBRAL ? 0 : 255;
			d[i] = d[i + 1] = d[i + 2] = v;
			d[i + 3] = 255;
		}
		ctx.putImageData(img, 0, 0);
		return canvas;
	}

	/** html2canvas redondea (ej. 577 en vez de 576): se deja exactamente del ancho del papel */
	function alAncho(canvas, ancho) {
		if (canvas.width === ancho) return canvas;
		var c = document.createElement('canvas');
		c.width = ancho;
		c.height = Math.max(1, Math.round(canvas.height * ancho / canvas.width));
		var ctx = c.getContext('2d');
		ctx.fillStyle = '#fff';
		ctx.fillRect(0, 0, c.width, c.height);
		ctx.drawImage(canvas, 0, 0, c.width, c.height);
		return c;
	}

	/**
	 * v1.123.1 (usuario: "el cierre 20 sale como jeroglíficos, el 21 y 23 salen bien"): el cierre 20, con muchas
	 * anulaciones, era una sola imagen de 3.957 puntos de alto (los que salían bien, ~1.100). Una imagen tan larga llena la
	 * memoria de muchas térmicas y se imprime basura. Las hojas más altas que ALTO_PARTIR (las de ~1.100 ya salían bien
	 * enteras) se mandan en trozos de hasta ALTO_MAX seguidos (sin cortar el papel entre ellos), y cada corte se hace en
	 * una fila en blanco para no partir una letra.
	 */
	var ALTO_PARTIR = 1200, ALTO_MAX = 1000, ALTO_MIN_TROZO = 600;
	function filaBlanca(ctx, ancho, y) {
		var d = ctx.getImageData(0, y, ancho, 1).data;
		for (var i = 0; i < d.length; i += 4) if (d[i] < 128) return false;
		return true;
	}
	function enTrozos(canvas) {
		if (canvas.height <= ALTO_PARTIR) return [canvas];
		var ctx = canvas.getContext('2d'), trozos = [], y = 0;
		while (y < canvas.height) {
			var fin = canvas.height - y <= ALTO_PARTIR ? canvas.height : y + ALTO_MAX;   // lo que queda, si cabe, va entero
			if (fin < canvas.height) {
				// La fila en blanco más baja entre ALTO_MIN_TROZO y ALTO_MAX; si no hay, se corta en ALTO_MAX
				for (var f = fin; f > y + ALTO_MIN_TROZO; f--) { if (filaBlanca(ctx, canvas.width, f)) { fin = f; break; } }
			}
			var c = document.createElement('canvas');
			c.width = canvas.width;
			c.height = fin - y;
			c.getContext('2d').drawImage(canvas, 0, y, canvas.width, fin - y, 0, 0, canvas.width, fin - y);
			trozos.push(c);
			y = fin;
		}
		return trozos;
	}

	function aBlob(canvas) {
		return new Promise(function (ok, mal) {
			canvas.toBlob(function (b) { b ? ok(b) : mal(new Error('No se pudo crear la imagen')); }, 'image/png');
		});
	}

	function respuestaSubida(r) {
		return r.json().catch(function () { return {}; }).then(function (j) {
			if (!r.ok || !j.url) throw new Error((j && j.error) || ('No se pudo subir la imagen (' + r.status + ')'));
			return new URL(j.url, location.href).href;
		});
	}

	/**
	 * Sube la imagen y devuelve la dirección completa que descargará el agente.
	 * 18-11-2026: primero SIN cookies, con la firma de la Caja (ImagenImpresion/subir): así no espera en la fila de la
	 * sesión (con la sesión tardaba 2-3 s después de cobrar). Si no hay firma o no sirve, con la sesión (urlSubida).
	 * opciones: subirLibre (url de ImagenImpresion/subir), firma.
	 */
	function subir(urlSubida, blob, opciones) {
		opciones = opciones || {};
		var conSesion = function () {
			var fd = new FormData();
			fd.append('imagen', blob, 'documento.png');
			// fetch: menuTop.php le agrega la cabecera X-CSRF-Token
			return fetch(urlSubida, { method: 'POST', body: fd, credentials: 'same-origin' }).then(respuestaSubida);
		};
		if (!opciones.firma || !opciones.subirLibre) return conSesion();
		var fd = new FormData();
		fd.append('imagen', blob, 'documento.png');
		return fetch(opciones.subirLibre, { method: 'POST', body: fd, credentials: 'omit', headers: { 'X-Firma-Impresion': opciones.firma } })
			.then(respuestaSubida)
			.catch(function (e) {
				if (global.console) console.warn('Subida sin sesión no resultó, se usa la sesión:', e);
				return conSesion();
			});
	}

	// 18-11-2026: milisegundos desde t0 (para medir cuánto tarda cada paso; Caja con ?medir=1)
	function ms(t0) { return Math.round(performance.now() - t0); }

	/** Dibuja las hojas de la página: [canvas, ...] (v1.123.1: las largas, en trozos; el último de cada hoja con .fin). tiempos (opcional) recibe pagina y dibujo en ms. */
	async function dibujar(urlPagina, tiempos) {
		if (!global.html2canvas) throw new Error('No se cargó html2canvas: recarga la página');
		tiempos = tiempos || {};
		var t0 = performance.now();
		var f = await cargarMarco(urlPagina);
		tiempos.pagina = ms(t0);
		t0 = performance.now();
		try {
			var doc = f.contentDocument;
			if (!doc || !doc.body) throw new Error('No se pudo leer la página del documento');
			estilosImpresion(doc);
			await esperarImagenes(doc);
			if (doc.fonts && doc.fonts.ready) await doc.fonts.ready;
			var hojas = Array.prototype.slice.call(doc.querySelectorAll('.ticket'));
			if (!hojas.length) throw new Error('El documento no tiene nada que imprimir');
			var res = [];
			for (var i = 0; i < hojas.length; i++) {
				var el = hojas[i];
				var mm = el.offsetWidth / 96 * 25.4;
				// 04-12-2026: 80 mm a 512 (antes 576). La pos80 del Mac (agente en Python) deja en blanco las imágenes de más de
				// 512 puntos de ancho, aunque se le avise 576; 512 entra también en las de 576 (sale un poco más angosta).
				var ancho = mm < 66 ? 384 : 512;   // 58 mm o 80 mm
				var c = await global.html2canvas(el, {
					scale: ancho / el.offsetWidth, backgroundColor: '#ffffff', logging: false,
					windowWidth: doc.documentElement.scrollWidth, windowHeight: doc.documentElement.scrollHeight
				});
				// v1.123.1: en trozos si es muy larga; el último trozo de cada hoja lleva .fin (ahí se corta el papel)
				var trozos = enTrozos(blancoYNegro(alAncho(c, ancho)));
				trozos[trozos.length - 1].fin = true;
				Array.prototype.push.apply(res, trozos);
			}
			tiempos.dibujo = ms(t0);
			return res;
		} finally {
			f.remove();
		}
	}

	/**
	 * 18-11-2026: paso 1, dibujar y subir. Devuelve las direcciones de las hojas, listas para el agente. Va aparte para
	 * adelantarlo: la Caja prepara la boleta y la comanda a la vez, y después las imprime en orden (enviar).
	 * opciones: subir (url de Caja/subirImagenImpresion).
	 */
	async function preparar(urlPagina, opciones) {
		opciones = opciones || {};
		var tiempos = {};
		var hojas = await dibujar(urlPagina, tiempos);
		var t0 = performance.now();
		var urls = await Promise.all(hojas.map(async function (h) { return subir(opciones.subir, await aBlob(h), opciones); }));
		tiempos.subida = ms(t0);
		urls.tiempos = tiempos;   // {pagina, dibujo, subida} en ms
		urls.ancho = hojas.length ? hojas[0].width : 0;   // 04-12-2026: ancho de la imagen, para el agente (raster_max_width)
		urls.fin = hojas.map(function (h) { return !!h.fin; });   // v1.123.1: después de qué trozo se corta el papel
		urls.listo = performance.now();
		return urls;
	}

	/**
	 * Paso 2: manda al agente las hojas ya subidas (urls de preparar), copias veces. La respuesta lleva tiempos:
	 * los de preparar + espera (lista hasta que se mandó, por la cola de impresión) + impresora (lo que tardó el agente).
	 */
	function enviar(urls, destino, copias) {
		var t0 = performance.now();
		var tiempos = Object.assign({}, urls.tiempos || {}, { espera: urls.listo ? Math.round(t0 - urls.listo) : 0 });
		if (!global.ImpresionLocal || !global.PrinterJob) return Promise.reject(new Error('No se cargó el cliente de impresión local: recarga la Caja'));
		var job = new global.PrinterJob({});
		var n = Math.max(1, Math.min(5, copias || 1));
		for (var k = 0; k < n; k++) {
			// v1.123.1: los trozos de una misma hoja van seguidos; el papel se corta al final de la hoja (sin urls.fin, en cada una)
			urls.forEach(function (u, i) {
				job.img_url(u);
				if (!urls.fin || urls.fin[i] !== false) job.feed(3).cut();
			});
		}
		// Imágenes largas: el agente las descarga y las convierte, le damos más tiempo que a un texto
		// 04-12-2026: el ancho del raster es el de la imagen (sin esto, una impresora "pos80" recibía 384 y la imagen salía en blanco)
		return global.ImpresionLocal.imprimir(destino, job.operaciones, { tiempo: 60000, raster_max_width: urls.ancho || undefined }).then(function (res) {
			tiempos.impresora = ms(t0);
			return Object.assign({}, res, { tiempos: tiempos });
		});
	}

	/**
	 * Imprime la página como imagen en el destino (impresora) por el agente: preparar + enviar.
	 * opciones: subir (url de Caja/subirImagenImpresion), copias (veces que sale todo, por defecto 1).
	 */
	async function imprimir(urlPagina, destino, opciones) {
		opciones = opciones || {};
		if (!global.ImpresionLocal || !global.PrinterJob) throw new Error('No se cargó el cliente de impresión local: recarga la Caja');
		return enviar(await preparar(urlPagina, opciones), destino, opciones.copias);
	}

	global.ImagenDocumento = { imprimir: imprimir, preparar: preparar, enviar: enviar, dibujar: dibujar, enTrozos: enTrozos };   // enTrozos: para las pruebas
})(window);
