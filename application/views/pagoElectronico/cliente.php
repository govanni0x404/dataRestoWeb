<script>
	/**
	 * Pago electrónico (19-11-2026): llamadas del navegador al programa ApiPagoElectronico del equipo de la caja
	 * (proyecto Integracion_Maquinas_Pos, http://localhost:5005). Lo usan la Caja (cobrar) y Mantención > Pago
	 * electrónico (probar la conexión). `m` = una máquina de Mpagoelectronico::paraCaja (con el usuario y la clave de la
	 * API de Configuraciones).
	 *
	 * Rutas del programa: GET /status (sin clave), POST /pago (la petición queda abierta hasta que la
	 * máquina responde), GET /pago/estado/<tx>, POST /pago/cancelar/<tx> y POST /pago/resolver/<tx>, con Basic Auth.
	 * El programa compara id_sucursal y terminal_id con los de su panel y, si no son iguales, responde cuál no calza.
	 *
	 * v1.55.0 (pedido del usuario): máquina con "Enviar directo a la máquina" (m.directo, solo Mercado Pago y TUU): no se
	 * llama al programa. El servidor web le habla a Mercado Pago / TUU (Caja/pagoDirecto*, modelo Mpagodirecto) y guarda
	 * el registro. Aquí se imitan las mismas respuestas del programa, así la Caja sigue igual: cobrar() crea el cobro y
	 * pregunta el estado cada 2,5 s hasta el resultado o el tiempo de espera de la máquina.
	 */
	window.PagoPos = (function () {
		var BASE_CAJA = "<?php echo base_url(); ?>index.php/Caja/";
		var CONSULTA_MS = 2500;

		/** Petición al servidor web (envío directo). Nunca falla: {red: true} o {status, json}, como llamar(). */
		function servidor(metodo, accion, datos, timeoutMs) {
			return new Promise(function (ok) {
				$.ajax({
					url: BASE_CAJA + accion, type: metodo, dataType: 'json', cache: false, global: false, timeout: timeoutMs || 0,
					contentType: metodo === 'POST' ? 'application/json' : undefined,
					data: metodo === 'POST' ? JSON.stringify(datos || {}) : datos
				}).done(function (j, t, xhr) {
					ok({ status: xhr.status, json: j || {} });
				}).fail(function (xhr) {
					if (!xhr.status) { ok({ red: true }); return; }
					// 401 = venció la sesión de la web (no es la clave del programa de pago)
					if (xhr.status === 401) { ok({ status: 400, json: { error: 'Tu sesión expiró. Vuelve a ingresar al sistema.' } }); return; }
					ok({ status: xhr.status, json: xhr.responseJSON || { error: 'El servidor respondió con error ' + xhr.status } });
				});
			});
		}
		function esperar(ms, signal) {
			return new Promise(function (ok) {
				var t = setTimeout(ok, ms);
				if (signal) signal.addEventListener('abort', function () { clearTimeout(t); ok(); });
			});
		}
		var FINALES = ['APROBADO', 'RECHAZADO', 'CANCELADO', 'ERROR', 'TIMEOUT'];
		function esFinal(r) {
			return !r.red && r.status === 200 && FINALES.indexOf(String((r.json || {}).estado || '').toUpperCase()) >= 0;
		}
		/**
		 * Envío directo: crea el cobro en el servidor y pregunta el estado hasta tener el resultado. Al acabarse la espera,
		 * Mercado Pago se cancela (si el cliente no alcanzó a pagar); TUU no se puede cancelar y queda sin confirmar.
		 */
		async function cobrarDirecto(m, txId, credito, signal) {
			var r = await servidor('POST', 'pagoDirectoCobrar', { tx_id: txId, credito: !!credito }, 90000);
			// Sin respuesta del servidor: pudo haberse enviado. No se da por rechazado (queda sin confirmar).
			if (r.red || r.status !== 200) return r;
			var limite = Date.now() + Math.max(30, Number(m.timeout_seg) || 120) * 1000;
			var ultimo = r;
			while (Date.now() < limite) {
				if (signal && signal.aborted) return { red: true, abortado: true };
				await esperar(CONSULTA_MS, signal);
				if (signal && signal.aborted) return { red: true, abortado: true };
				var e = await servidor('GET', 'pagoDirectoEstado', { tx_id: txId }, 20000);
				if (esFinal(e)) return e;
				if (!e.red && e.status === 200) ultimo = e;
			}
			if (m.tipo === 'MERCADOPAGO') {
				// Se acabó el tiempo: se cancela la orden para que el cliente no pague después sin quedar registrado
				await servidor('POST', 'pagoDirectoCancelar', { tx_id: txId }, 20000);
				for (var i = 0; i < 4; i++) {
					await esperar(CONSULTA_MS, signal);
					var f = await servidor('GET', 'pagoDirectoEstado', { tx_id: txId }, 20000);
					if (esFinal(f)) {
						if (String(f.json.estado).toUpperCase() === 'RECHAZADO') f.json.result.message = 'Se acabó el tiempo de espera y se canceló el cobro en la máquina';
						return f;
					}
				}
			}
			var j = $.extend(true, {}, ultimo.json || {});
			j.estado = 'PENDIENTE';
			j.message = 'Se acabó el tiempo de espera sin respuesta de la máquina.';
			return { status: 200, json: j };
		}

		function auth(m) {
			var txt = (m.usuario_api || '') + ':' + (m.clave_api || '');
			// btoa solo acepta latin1: la clave puede tener tildes o ñ
			return 'Basic ' + btoa(unescape(encodeURIComponent(txt)));
		}
		function url(m, ruta) {
			return String(m.url_servicio || 'http://localhost:5005').replace(/\/+$/, '') + ruta;
		}

		/** fetch al programa. Nunca falla: responde {red: true} si no se pudo conectar, o {status, json}. */
		function llamar(m, metodo, ruta, cuerpo, opc) {
			opc = opc || {};
			var ctrl = window.AbortController ? new AbortController() : null;
			var tope = opc.timeoutMs ? setTimeout(function () { if (ctrl) ctrl.abort(); }, opc.timeoutMs) : null;
			if (opc.signal && ctrl) {
				if (opc.signal.aborted) ctrl.abort();
				else opc.signal.addEventListener('abort', function () { ctrl.abort(); });
			}
			var h = {};
			if (!opc.sinClave) h.Authorization = auth(m);
			if (cuerpo !== undefined) h['Content-Type'] = 'application/json';
			return fetch(url(m, ruta), {
				method: metodo, headers: h, body: cuerpo !== undefined ? JSON.stringify(cuerpo) : undefined,
				signal: ctrl ? ctrl.signal : undefined, cache: 'no-store', mode: 'cors', credentials: 'omit',
				targetAddressSpace: 'loopback'
			}).then(function (r) {
				return r.text().then(function (t) {
					var j = null;
					try { j = t ? JSON.parse(t) : null; } catch (e) {}
					return { status: r.status, json: j || {} };
				});
			}).catch(function (e) {
				return { red: true, abortado: !!(e && e.name === 'AbortError'), error: e };
			}).finally(function () { clearTimeout(tope); });
		}

		async function status(m) {
			// Envío directo: no hay programa en el equipo; el servidor revisa todo al cobrar
			if (m.directo) return { status: 200, json: { status: 'ok', directo: true } };
			if (window.isSecureContext === false) {
				return { red: true, mensaje: 'El navegador bloqueó el acceso a ApiPagoElectronico (puerto 5005). Abre esta página por HTTPS o, si la web está instalada en este mismo equipo, por localhost.' };
			}
			if (navigator.permissions && navigator.permissions.query) {
				try {
					var permiso = await navigator.permissions.query({ name: 'loopback-network' });
					if (permiso.state === 'denied') {
						return { red: true, mensaje: 'El navegador bloqueó el acceso a ApiPagoElectronico. Habilita el acceso a la red local o a este equipo en los permisos del sitio.' };
					}
				} catch (e) {
					// Los navegadores que no reconocen el permiso pueden intentar la conexión normalmente.
				}
			}
			return llamar(m, 'GET', '/status', undefined, { sinClave: true, timeoutMs: 5000 });
		}

		/** Lo que va en la petición /pago: los datos configurados en Mantención > Pago electrónico. */
		function cuerpoPago(m, monto, txId, credito) {
			var c = {
				type: m.tipo, id_sucursal: String(m.id_sucursal_pos), nombre_caja: String(m.nombre_caja_pos),
				amount: Math.round(monto), timeout: m.timeout_seg || 120, tx_id: txId
			};
			if (m.tipo === 'MERCADOPAGO') c.mp_terminal_id = String(m.terminal_id);
			else c.terminal_id = String(m.terminal_id);
			if (m.tipo === 'HAULMER') c.payment_method = credito ? 'credito' : 'debito';
			// API key: en Mercado Pago es el access token y en TUU la API key; el programa la recibe en access_token
			if (m.api_key && (m.tipo === 'MERCADOPAGO' || m.tipo === 'HAULMER')) c.access_token = m.api_key;
			return c;
		}

		// Código de autorización / comprobante, venga de la máquina que venga (Transbank, Getnet, Mercado Pago, TUU)
		var CLAVES_CODIGO = /^(authorization_?code|authorizationcode|auth_?code|codigo_?autorizacion|authorization)$/i;
		function buscarCodigo(o, prof) {
			if (!o || typeof o !== 'object' || prof > 5) return '';
			for (var k in o) {
				if (!Object.prototype.hasOwnProperty.call(o, k)) continue;
				if (CLAVES_CODIGO.test(k) && o[k] !== null && o[k] !== '' && typeof o[k] !== 'object') return String(o[k]);
			}
			for (var k2 in o) {
				if (Object.prototype.hasOwnProperty.call(o, k2) && o[k2] && typeof o[k2] === 'object') {
					var r = buscarCodigo(o[k2], prof + 1);
					if (r) return r;
				}
			}
			return '';
		}
		function codigo(j) {
			var c = buscarCodigo(j && j.result, 0) || buscarCodigo(j && j.data && j.data.response, 0) || buscarCodigo(j, 0);
			if (!c && j && j.data) {
				var p = j.data.response && j.data.response.transactions && j.data.response.transactions.payments && j.data.response.transactions.payments[0];
				c = (p && (p.reference_id || p.id)) || j.data.order_id || '';
			}
			return String(c || '').slice(0, 80);
		}
		function textoRechazo(j) {
			var res = (j && j.result) || {}, resp = res.response || (j && j.data && j.data.response) || {};
			return res.message || resp.response_message || resp.ResponseMessage || resp.status_detail
				|| (j && j.data && j.data.status_detail) || (j && j.message) || '';
		}

		/**
		 * Respuesta del programa => {resultado, mensaje, codigo}. resultado:
		 *  - 'aprobado': la máquina aprobó el pago.
		 *  - 'rechazado': la máquina lo rechazó o se canceló (no se cobró).
		 *  - 'pendiente': sin confirmar (pudo cobrarse): no se reintenta solo; queda arriba en la Caja.
		 *  - 'error': no llegó a la máquina (datos mal configurados, máquina ocupada, apagada...). mensaje = el motivo.
		 *  - 'red': no se pudo hablar con el programa.
		 */
		function interpretar(r) {
			if (r.red) return { resultado: 'red', mensaje: '' };
			var j = r.json || {};
			// Envío directo: el motivo viene en result.message (igual que el programa en sus respuestas finales)
			var msg = j.message || j.error || (j.directo && j.result && j.result.message) || '';
			if (r.status === 401) {
				return { resultado: 'error', mensaje: 'El usuario o la clave de la API no coinciden con los del programa de pago (Configuraciones > General > Pago electrónico).' };
			}
			if (r.status === 403) return { resultado: 'error', mensaje: 'Dato mal configurado: ' + (msg || 'el programa rechazó la petición') };
			if (r.status === 409 && j.status === 'unresolved_previous_transaction') {
				return { resultado: 'error', bloqueada: true, mensaje: (msg || 'Hay una venta anterior sin confirmar en la máquina.')
					+ (j.pending_transaction_id ? ' (cobro ' + j.pending_transaction_id + ')' : '') };
			}
			if (r.status === 429) return { resultado: 'error', mensaje: 'La máquina está ocupada con otro cobro. Espera a que termine.' };
			if (r.status >= 400) return { resultado: 'error', mensaje: msg || ('El programa de pago respondió con error ' + r.status) };
			var estado = String(j.estado || '').toUpperCase();
			if (estado === 'APROBADO') return { resultado: 'aprobado', mensaje: '', codigo: codigo(j) };
			if (estado === 'RECHAZADO' || estado === 'ERROR' || estado === 'CANCELADO' || estado === 'TIMEOUT') {
				return { resultado: 'rechazado', mensaje: textoRechazo(j) || (estado === 'CANCELADO' ? 'Se canceló el cobro' : estado === 'TIMEOUT' ? 'Se acabó el tiempo de espera' : 'La máquina rechazó el pago') };
			}
			return { resultado: 'pendiente', mensaje: msg || 'La máquina no confirmó el pago.' };
		}

		/**
		 * Compara lo configurado en la web con lo que dice el programa en GET /status (su ID_SUCURSAL, NOMBRE_CAJA y
		 * terminales). Devuelve los datos que no son iguales, como texto (vacío = todo calza). Mercado Pago y TUU no
		 * informan su terminal en /status: eso lo valida el programa al cobrar.
		 */
		function comparar(m, s) {
			var dif = [];
			if (!s) return dif;
			var igual = function (a, b) { return String(a == null ? '' : a).trim().toUpperCase() === String(b == null ? '' : b).trim().toUpperCase(); };
			if (s.id_sucursal != null && !igual(m.id_sucursal_pos, s.id_sucursal)) {
				dif.push('ID de sucursal: en la web es "' + m.id_sucursal_pos + '" y en el programa es "' + s.id_sucursal + '".');
			}
			if (m.tipo === 'GETNET' || m.tipo === 'TRANSBANK') {
				if (s.nombre_caja != null && !igual(m.nombre_caja_pos, s.nombre_caja)) {
					dif.push('Nombre de caja: en la web es "' + m.nombre_caja_pos + '" y en el programa es "' + s.nombre_caja + '".');
				}
				var t = m.tipo === 'GETNET' ? s.terminal_getnet : s.terminal_transbank;
				if (t != null && !igual(m.terminal_id, t)) {
					dif.push('Terminal ' + (m.tipo === 'GETNET' ? 'Getnet' : 'Transbank') + ': en la web es "' + m.terminal_id + '" y en el programa es "' + (t || '(vacío)') + '".');
				}
			}
			return dif;
		}

		function sinPrograma(m) {
			if (m.directo) return 'No se pudo hablar con el servidor de la web para consultar a ' + (m.tipo === 'MERCADOPAGO' ? 'Mercado Pago' : 'TUU') + '. Revisa la conexión a internet de este equipo.';
			return 'ApiPagoElectronico no respondió en ' + url(m, '') + '. Revisa que el programa esté iniciado y que el navegador permita acceder a este equipo.';
		}

		return {
			url: url,
			status: status,
			cobrar: function (m, monto, txId, credito, signal, timeoutMs) {
				if (m.directo) return cobrarDirecto(m, txId, credito, signal);
				return llamar(m, 'POST', '/pago', cuerpoPago(m, monto, txId, credito), { signal: signal, timeoutMs: timeoutMs });
			},
			estado: function (m, txId) {
				if (m.directo) return servidor('GET', 'pagoDirectoEstado', { tx_id: txId }, 20000);
				return llamar(m, 'GET', '/pago/estado/' + encodeURIComponent(txId), undefined, { timeoutMs: 10000 });
			},
			cancelar: function (m, txId) {
				if (m.directo) return servidor('POST', 'pagoDirectoCancelar', { tx_id: txId }, 20000);
				return llamar(m, 'POST', '/pago/cancelar/' + encodeURIComponent(txId), {}, { timeoutMs: 40000 });
			},
			resolver: function (m, txId, estado, por, nota) {
				// Envío directo: no hay programa que liberar; lo resuelve la Caja en su registro
				if (m.directo) return Promise.resolve({ status: 200, json: {} });
				return llamar(m, 'POST', '/pago/resolver/' + encodeURIComponent(txId), { estado: estado, resuelto_por: por || 'caja web', nota: nota || '' }, { timeoutMs: 10000 });
			},
			interpretar: interpretar,
			comparar: comparar,
			sinPrograma: sinPrograma
		};
	})();
</script>
