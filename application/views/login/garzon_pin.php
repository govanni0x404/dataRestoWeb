<?php
/**
 * v1.77.0: pantalla del PIN del equipo de garzones (controllers/Garzon.php). Sin jQuery ni fuentes externas: carga al tiro
 * en una tablet. Con $aviso solo muestra el motivo (equipo desactivado, módulo apagado...) y el botón al ingreso normal.
 * v1.77.1 (pedido del usuario): diseño nuevo (panel de vidrio, reloj, saludo, teclado redondo) y sin el enlace "Entrar con
 * correo y clave": desde el PIN solo se sale manteniendo presionado el ícono 3 s (v1.83.1) y con la clave de administrador.
 */
$h = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
$base = base_url();
$aviso = isset($aviso) ? (string)$aviso : '';
// v1.79.0: abierta desde el menú (Garzones): sin equipo vinculado; "Volver al menú" devuelve la sesión de quien la abrió
$menu = isset($menu) ? (string)$menu : '';
?><!DOCTYPE html>
<html lang="es-CL" translate="no">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
	<meta name="robots" content="noindex">
	<meta name="theme-color" content="#1f3a14">
	<title>Garzones · DataRestoWeb</title>
	<link rel="icon" type="image/png" href="<?php echo $base ?>assets/dist/img/ico/datamaule36x36.png?v=2">
	<link href="<?php echo $base ?>assets/font-awesome/css/font-awesome.min.css" rel="stylesheet" type="text/css">
	<style>
		:root { --verde: #568c30; --verde-osc: #3d6b20; --verde-claro: #a6dc7c; --rojo: #ff6b5b; }
		* { box-sizing: border-box; margin: 0; padding: 0; }
		html, body { height: 100%; }
		body {
			font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif; color: #fff;
			background: #1b1b1b url("<?php echo $base ?>assets/dist/img/imgfondoo.jpg") no-repeat center center / cover fixed;
			min-height: 100dvh; display: flex; align-items: center; justify-content: center; padding: 20px 16px 52px;
			-webkit-user-select: none; user-select: none; -webkit-tap-highlight-color: transparent; overflow-x: hidden;
		}
		body::before { content: ''; position: fixed; inset: 0;
			background: radial-gradient(ellipse at top, rgba(31, 58, 20, .55), transparent 60%), linear-gradient(160deg, rgba(0, 0, 0, .72), rgba(12, 24, 8, .80)); }

		/* Panel de vidrio */
		.gp-caja {
			position: relative; width: 100%; max-width: 400px; border-radius: 28px; padding: 26px 26px 20px; text-align: center;
			background: rgba(255, 255, 255, .10); border: 1px solid rgba(255, 255, 255, .22);
			-webkit-backdrop-filter: blur(18px) saturate(140%); backdrop-filter: blur(18px) saturate(140%);
			box-shadow: 0 24px 60px rgba(0, 0, 0, .45), inset 0 1px 0 rgba(255, 255, 255, .18);
			animation: gp-entrar .45s cubic-bezier(.2, .8, .2, 1) both;
		}
		@keyframes gp-entrar { from { opacity: 0; transform: translateY(18px) scale(.98); } }

		.gp-cabeza { display: flex; flex-direction: column; align-items: center; gap: 8px; }
		.gp-logo { width: 64px; height: 64px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 28px;
			background: linear-gradient(145deg, var(--verde), var(--verde-osc)); box-shadow: 0 8px 22px rgba(86, 140, 48, .45), inset 0 1px 0 rgba(255, 255, 255, .3); }
		.gp-local { font-size: 22px; font-weight: 800; letter-spacing: .3px; line-height: 1.2; text-shadow: 0 2px 8px rgba(0, 0, 0, .35); }
		.gp-chips { display: flex; flex-wrap: wrap; justify-content: center; gap: 6px; }
		.gp-chip { display: inline-flex; align-items: center; gap: 6px; padding: 4px 11px; border-radius: 999px; font-size: 13px; font-weight: 600;
			background: rgba(255, 255, 255, .14); border: 1px solid rgba(255, 255, 255, .18); }

		.gp-reloj { margin-top: 16px; font-size: 44px; font-weight: 300; letter-spacing: 1px; line-height: 1; font-variant-numeric: tabular-nums; }
		.gp-fecha { margin-top: 4px; font-size: 13px; opacity: .85; text-transform: capitalize; }

		.gp-titulo { margin: 18px 0 12px; font-size: 16px; font-weight: 600; }
		.gp-titulo small { display: block; font-size: 13px; font-weight: 400; opacity: .8; margin-top: 2px; }
		.gp-puntos { display: flex; justify-content: center; gap: 18px; margin-bottom: 6px; }
		.gp-puntos span { width: 18px; height: 18px; border-radius: 50%; border: 2px solid rgba(255, 255, 255, .85);
			transition: transform .15s, background .15s, border-color .15s, box-shadow .15s; }
		.gp-puntos span.lleno { background: #fff; transform: scale(1.12); box-shadow: 0 0 14px rgba(255, 255, 255, .55); }
		.gp-puntos.ok span { background: var(--verde-claro); border-color: var(--verde-claro); box-shadow: 0 0 16px rgba(166, 220, 124, .8); }
		.gp-puntos.error span { border-color: var(--rojo); animation: gp-temblor .35s; }
		@keyframes gp-temblor { 20%, 60% { transform: translateX(-7px); } 40%, 80% { transform: translateX(7px); } }
		.gp-mensaje { min-height: 22px; font-size: 14px; font-weight: 600; color: #ffd2cc; margin: 6px 0 10px; }
		.gp-mensaje.ok { color: var(--verde-claro); }

		/* Teclado */
		.gp-teclado { display: grid; grid-template-columns: repeat(3, 76px); justify-content: center; gap: 14px 22px; }
		.gp-teclado button {
			width: 76px; height: 76px; border-radius: 50%; border: 1px solid rgba(255, 255, 255, .25); color: #fff; cursor: pointer;
			background: rgba(255, 255, 255, .12); font-size: 30px; font-weight: 500; font-family: inherit; touch-action: manipulation;
			display: flex; align-items: center; justify-content: center; position: relative; overflow: hidden;
			transition: background .12s, transform .08s, box-shadow .12s;
		}
		.gp-teclado button:hover { background: rgba(255, 255, 255, .2); }
		.gp-teclado button:active { background: rgba(166, 220, 124, .45); transform: scale(.93); box-shadow: 0 0 0 6px rgba(166, 220, 124, .18); }
		.gp-teclado button:focus-visible { outline: 3px solid var(--verde-claro); outline-offset: 3px; }
		.gp-teclado button:disabled { opacity: .45; cursor: default; }
		.gp-teclado .gp-accion { background: transparent; border-color: transparent; font-size: 22px; }
		.gp-teclado .gp-accion:hover { background: rgba(255, 255, 255, .1); }

		.gp-pie { margin-top: 18px; display: flex; justify-content: center; }
		.gp-ajustes { display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border-radius: 999px; font-size: 12px; font-family: inherit;
			color: rgba(255, 255, 255, .8); background: transparent; border: 1px solid rgba(255, 255, 255, .2); cursor: pointer; }
		.gp-ajustes:hover { color: #fff; background: rgba(255, 255, 255, .1); }
		.gp-menu { font-size: 15px; padding: 10px 20px; text-decoration: none; color: #fff; background: rgba(255, 255, 255, .14); border: 1px solid rgba(255, 255, 255, .35); }
		.gp-menu:hover, .gp-menu:focus { color: #fff; text-decoration: none; background: rgba(255, 255, 255, .24); }

		.gp-version { position: fixed; left: 0; right: 0; bottom: 14px; text-align: center; color: rgba(255, 255, 255, .85); font-size: 13px; z-index: 1; }

		/* Aviso (equipo desactivado, módulo apagado...) */
		.gp-aviso p { margin: 16px 0 20px; font-size: 16px; line-height: 1.5; }
		.gp-boton { display: inline-flex; align-items: center; gap: 8px; padding: 12px 20px; border-radius: 12px; font-family: inherit;
			background: linear-gradient(145deg, var(--verde), var(--verde-osc)); color: #fff; font-weight: 700; text-decoration: none; border: 0; font-size: 15px; cursor: pointer; }
		.gp-boton.gris { background: rgba(255, 255, 255, .16); }
		.gp-boton:disabled { opacity: .6; }

		/* Ventana de la clave de administrador */
		.gp-modal { position: fixed; inset: 0; background: rgba(0, 0, 0, .6); display: flex; align-items: center; justify-content: center; padding: 16px; z-index: 5; }
		.gp-modal[hidden] { display: none; }
		.gp-modal .gp-caja { max-width: 380px; text-align: left; background: rgba(20, 32, 14, .78); }
		.gp-modal h2 { font-size: 18px; margin-bottom: 8px; display: flex; gap: 8px; align-items: center; }
		.gp-modal p { font-size: 14px; line-height: 1.45; margin-bottom: 14px; opacity: .9; }
		.gp-modal input { width: 100%; height: 48px; border: 1px solid rgba(255, 255, 255, .3); border-radius: 12px; padding: 0 14px; font-size: 16px;
			background: rgba(255, 255, 255, .95); color: #000; -webkit-user-select: text; user-select: text; }
		.gp-modal .gp-mensaje { text-align: left; }
		.gp-modal .gp-acciones { display: flex; justify-content: flex-end; gap: 8px; }

		@media (max-height: 700px) {
			.gp-reloj { font-size: 34px; margin-top: 10px; }
			.gp-teclado { grid-template-columns: repeat(3, 66px); gap: 10px 20px; }
			.gp-teclado button { width: 66px; height: 66px; font-size: 26px; }
			.gp-logo { width: 52px; height: 52px; font-size: 22px; }
		}
		@media (prefers-reduced-motion: reduce) { * { animation: none !important; transition: none !important; } }
		/* v1.83.1: el ícono es el acceso escondido para dejar de usar el equipo (mantenerlo presionado 3 s) */
		#gpLogoAcceso { -webkit-user-select: none; user-select: none; -webkit-touch-callout: none; touch-action: manipulation; }
		#gpLogoAcceso.gp-presionando { transition: transform 3s linear; transform: scale(.85); }
	</style>
</head>
<body>
<?php if ($aviso !== '') : ?>
	<div class="gp-caja gp-aviso">
		<div class="gp-cabeza">
			<div class="gp-logo"><i class="fa fa-users" aria-hidden="true"></i></div>
			<div class="gp-local">Equipo de garzones</div>
		</div>
		<p><?php echo $h($aviso); ?></p>
		<a class="gp-boton" href="<?php echo $base ?>index.php/Login?normal=1"><i class="fa fa-sign-in" aria-hidden="true"></i> Ir al ingreso normal</a>
	</div>
<?php else : ?>
	<main class="gp-caja" aria-labelledby="gpTitulo">
		<div class="gp-cabeza">
			<div class="gp-logo"<?php echo $menu === '' ? ' id="gpLogoAcceso"' : ''; ?>><i class="fa fa-cutlery" aria-hidden="true"></i></div>
			<div class="gp-local"><?php echo $h($empresa !== '' ? $empresa : 'Equipo de garzones'); ?></div>
			<div class="gp-chips">
				<?php if ($sucursal !== '') : ?><span class="gp-chip"><i class="fa fa-map-marker" aria-hidden="true"></i><?php echo $h($sucursal); ?></span><?php endif; ?>
				<span class="gp-chip"><i class="fa fa-<?php echo $menu !== '' ? 'user' : 'tablet'; ?>" aria-hidden="true"></i><?php echo $h($equipo); ?></span>
			</div>
		</div>
		<div class="gp-reloj" id="gpReloj" aria-hidden="true">--:--</div>
		<div class="gp-fecha" id="gpFecha" aria-hidden="true"></div>
		<h1 class="gp-titulo" id="gpTitulo"><span id="gpSaludo">Hola</span><small>Ingresa tu PIN de garzón</small></h1>
		<div class="gp-puntos" id="gpPuntos" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
		<div class="gp-mensaje" id="gpMensaje" role="status" aria-live="polite"></div>
		<div class="gp-teclado" id="gpTeclado">
			<?php foreach (array(1, 2, 3, 4, 5, 6, 7, 8, 9) as $n) : ?>
			<button type="button" data-n="<?php echo $n; ?>"><?php echo $n; ?></button>
			<?php endforeach; ?>
			<button type="button" class="gp-accion" id="gpLimpiar" aria-label="Borrar todo"><i class="fa fa-times" aria-hidden="true"></i></button>
			<button type="button" data-n="0">0</button>
			<button type="button" class="gp-accion" id="gpBorrar" aria-label="Borrar el último número"><i class="fa fa-long-arrow-left" aria-hidden="true"></i></button>
		</div>
		<div class="gp-pie">
			<?php if ($menu !== '') : ?>
			<a class="gp-ajustes gp-menu" id="gpVolverMenu" href="<?php echo $h($menu); ?>"><i class="fa fa-th-large" aria-hidden="true"></i> Volver al menú</a>
			<?php endif; ?>
			<?php /* v1.83.1 (pedido del usuario): ya no hay botón visible "Dejar de usar este equipo" (cualquiera lo presionaba).
				Acceso escondido: mantener presionado el ícono del restaurante 3 segundos; igual pide la clave de administrador.
				También se puede desactivar el equipo desde Configuraciones > Garzones en otro computador. */ ?>
		</div>
	</main>

	<div class="gp-modal" id="gpModal" hidden role="dialog" aria-modal="true" aria-labelledby="gpModalTitulo">
		<form class="gp-caja" id="gpFormDesvincular" autocomplete="off">
			<h2 id="gpModalTitulo"><i class="fa fa-lock" aria-hidden="true"></i> Dejar de usar este equipo</h2>
			<p>El equipo deja de mostrar el PIN de los garzones y vuelve al ingreso normal. Escribe la clave de administrador (la de Configuraciones o la de un usuario administrador).</p>
			<input type="password" id="gpClave" autocomplete="new-password" aria-label="Clave de administrador" placeholder="Clave de administrador">
			<div class="gp-mensaje" id="gpModalMensaje" role="status" aria-live="polite"></div>
			<div class="gp-acciones">
				<button type="button" class="gp-boton gris" id="gpCancelar">Cancelar</button>
				<button type="submit" class="gp-boton" id="gpConfirmar">Dejar de usar</button>
			</div>
		</form>
	</div>
	<script>
	(function () {
		var BASE = <?php echo json_encode($base . 'index.php/Garzon/'); ?>, TOKEN = <?php echo json_encode($token); ?>;
		var pin = '', enviando = false;
		var $ = function (id) { return document.getElementById(id); };
		var puntos = $('gpPuntos'), mensaje = $('gpMensaje');

		// Reloj, fecha y saludo según la hora
		var DIAS = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
		var MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
		function dos(n) { return (n < 10 ? '0' : '') + n; }
		function reloj() {
			var d = new Date(), h = d.getHours();
			$('gpReloj').textContent = dos(h) + ':' + dos(d.getMinutes());
			$('gpFecha').textContent = DIAS[d.getDay()] + ' ' + d.getDate() + ' de ' + MESES[d.getMonth()];
			$('gpSaludo').textContent = h >= 5 && h < 12 ? 'Buenos días' : (h >= 12 && h < 20 ? 'Buenas tardes' : 'Buenas noches');
		}
		reloj();
		setInterval(reloj, 15000);

		function pintar() {
			var s = puntos.children;
			for (var i = 0; i < s.length; i++) s[i].className = i < pin.length ? 'lleno' : '';
		}
		function avisar(texto, ok) {
			mensaje.textContent = texto || '';
			mensaje.className = 'gp-mensaje' + (ok ? ' ok' : '');
		}
		function bloquear(si) {
			var b = $('gpTeclado').querySelectorAll('button');
			for (var i = 0; i < b.length; i++) b[i].disabled = si;
		}
		function vibrar(ms) { if (navigator.vibrate) try { navigator.vibrate(ms); } catch (e) { } }
		function enviar(ruta, datos) {
			var f = new FormData();
			f.append('token', TOKEN);
			for (var k in datos) f.append(k, datos[k]);
			return fetch(BASE + ruta, { method: 'POST', body: f, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
				.then(function (r) { return r.json().catch(function () { return { ok: false, mensaje: 'Respuesta inesperada del servidor' }; })
					.then(function (j) { j.status = r.status; return j; }); });
		}
		function entrar() {
			if (enviando || pin.length !== 4) return;
			enviando = true;
			bloquear(true);
			avisar('Entrando…', true);
			enviar('entrar', { pin: pin }).then(function (r) {
				if (r.ok && r.ir) { puntos.classList.add('ok'); avisar('¡Bienvenido!', true); setTimeout(function () { location.replace(r.ir); }, 250); return; }
				pin = '';
				pintar();
				puntos.classList.remove('error'); void puntos.offsetWidth; puntos.classList.add('error');
				vibrar([60, 40, 60]);
				avisar(r.mensaje || 'No se pudo entrar');
				if (r.status === 409) setTimeout(function () { location.reload(); }, 2500);
				enviando = false;
				bloquear(false);
			}, function () {
				pin = '';
				pintar();
				avisar('Sin conexión con el servidor. Revisa el wifi e intenta de nuevo.');
				enviando = false;
				bloquear(false);
			});
		}
		function tecla(n) {
			if (enviando || pin.length >= 4) return;
			if (mensaje.textContent && !mensaje.classList.contains('ok')) avisar('');
			puntos.classList.remove('error');
			pin += String(n);
			vibrar(15);
			pintar();
			if (pin.length === 4) setTimeout(entrar, 150);
		}
		function borrar(todo) {
			if (enviando) return;
			pin = todo ? '' : pin.slice(0, -1);
			pintar();
		}
		$('gpTeclado').addEventListener('click', function (e) {
			var b = e.target.closest('button');
			if (!b || b.disabled) return;
			if (b.id === 'gpBorrar') borrar(false);
			else if (b.id === 'gpLimpiar') borrar(true);
			else if (b.hasAttribute('data-n')) tecla(b.getAttribute('data-n'));
		});
		document.addEventListener('keydown', function (e) {
			if (!$('gpModal').hidden) { if (e.key === 'Escape') $('gpModal').hidden = true; return; }
			// v1.78.0 (pedido del usuario): con el teclado no se ilumina la tecla en pantalla (alguien mirando vería el PIN)
			if (/^[0-9]$/.test(e.key)) { e.preventDefault(); tecla(e.key); }
			else if (e.key === 'Backspace') { e.preventDefault(); borrar(false); }
			else if (e.key === 'Escape' || e.key === 'Delete') { e.preventDefault(); borrar(true); }
		});

		// Dejar de usar el equipo para garzones (clave de administrador)
		var modal = $('gpModal'), mm = $('gpModalMensaje');
		function abrirDesvincular() {
			mm.textContent = '';
			$('gpClave').value = '';
			modal.hidden = false;
			setTimeout(function () { $('gpClave').focus(); }, 50);
		}
		// v1.83.1: acceso escondido, mantener presionado el ícono 3 segundos (con dedo o mouse). Soltar antes lo cancela.
		var logo = $('gpLogoAcceso'), espera = null;
		function soltar() { clearTimeout(espera); espera = null; if (logo) logo.classList.remove('gp-presionando'); }
		if (logo) {
			logo.addEventListener('pointerdown', function (e) {
				if (e.button > 0) return;
				soltar();
				logo.classList.add('gp-presionando');
				espera = setTimeout(function () { soltar(); abrirDesvincular(); }, 3000);
			});
			['pointerup', 'pointerleave', 'pointercancel'].forEach(function (t) { logo.addEventListener(t, soltar); });
			logo.addEventListener('contextmenu', function (e) { e.preventDefault(); });
		}
		$('gpCancelar').addEventListener('click', function () { modal.hidden = true; });
		modal.addEventListener('click', function (e) { if (e.target === modal) modal.hidden = true; });
		$('gpFormDesvincular').addEventListener('submit', function (e) {
			e.preventDefault();
			var clave = $('gpClave').value;
			if (!clave) { mm.textContent = 'Escribe la clave de administrador'; return; }
			$('gpConfirmar').disabled = true;
			enviar('desvincular', { clave: clave }).then(function (r) {
				if (r.ok && r.ir) { location.replace(r.ir); return; }
				mm.textContent = r.mensaje || 'No se pudo';
				if (r.status === 409) setTimeout(function () { location.reload(); }, 2500);
			}, function () { mm.textContent = 'Sin conexión con el servidor'; })
				.then(function () { $('gpConfirmar').disabled = false; });
		});
	})();
	</script>
<?php endif; ?>
	<div class="gp-version">Versión <?php echo $h(app_version_short()); ?></div>
</body>
</html>
