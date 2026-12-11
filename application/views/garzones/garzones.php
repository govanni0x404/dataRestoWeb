<style>
	/* v1.77.1: Mesas > Garzones */
	.gz-pagina .panel-body { padding: 20px; }
	.gz-barra { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 16px; }
	.gz-barra .form-control { max-width: 320px; min-height: 44px; }
	.gz-barra .btn { min-height: 44px; font-weight: 600; }
	.gz-aviso { display: flex; gap: 10px; align-items: flex-start; }
	.gz-aviso[hidden], .gz-pagina [hidden] { display: none !important; }
	.gz-grilla { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 12px; }
	.gz-tarjeta { display: flex; align-items: center; gap: 12px; width: 100%; text-align: left; padding: 14px; border: 1px solid var(--t-borde, #e3e3e3);
		border-radius: 12px; background: var(--t-superficie, #fff); color: #000; cursor: pointer; transition: box-shadow .15s, transform .15s; }
	.gz-tarjeta:hover { box-shadow: 0 4px 14px rgba(0, 0, 0, .10); transform: translateY(-1px); }
	.gz-tarjeta:focus-visible { outline: 2px solid currentColor; outline-offset: 2px; }
	.gz-tarjeta.inactivo { opacity: .55; }
	.gz-avatar { flex: 0 0 46px; height: 46px; border-radius: 50%; display: flex; align-items: center; justify-content: center;
		background: var(--t-primario, #1b7a3e); color: #fff; font-weight: 700; font-size: 17px; }
	.gz-tarjeta b { display: block; font-size: 15px; }
	.gz-tarjeta small { display: block; color: #000; opacity: .75; }
	.gz-etiquetas { margin-top: 4px; display: flex; flex-wrap: wrap; gap: 4px; }
	.gz-vacio { padding: 30px 10px; text-align: center; color: #000; opacity: .7; }
	#modalGarzon .modal-dialog { max-width: 440px; }
	#modalGarzon label { font-weight: 600; }
	#modalGarzon .form-control { min-height: 44px; font-size: 16px; }
	#modalGarzon .gz-pines { display: flex; gap: 10px; }
	#modalGarzon .gz-pin { letter-spacing: .5em; text-align: center; font-size: 22px; font-weight: 700; }
	#modalGarzon .gz-ayuda { display: block; margin-top: 4px; color: #000; opacity: .75; font-size: 13px; }
	#modalGarzon .gz-error { display: none; }
</style>

<div class="content-header">
	<div class="header-icon"><i class="fa fa-users" aria-hidden="true"></i></div>
	<div class="header-title">
		<h1>Garzones</h1>
		<ol class="breadcrumb">
			<li>Mesas</li>
			<li class="active">Garzones</li>
		</ol>
	</div>
</div>

<div class="container-padding">
	<div class="panel panel-success lobidisable gz-pagina">
		<div class="panel-heading">
			<div class="panel-title"><h2 style="font-size: 16px; margin: 0">Garzones y su PIN</h2></div>
		</div>
		<div class="panel-body">
			<div id="gzAvisoApagado" class="alert alert-warning gz-aviso" role="status" hidden>
				<i class="fa fa-info-circle" aria-hidden="true"></i>
				<span>El módulo de garzones está apagado. Para que los garzones entren con su PIN, márcalo en <a href="<?php echo base_url() ?>index.php/Configuraciones">Configuraciones &gt; Garzones</a>.</span>
			</div>
			<p>Cada garzón entra al equipo de garzones con su <b>PIN de 4 números</b>. Ahí solo toma pedidos en las mesas y saca la precuenta: no cobra.</p>
			<div class="gz-barra">
				<input type="search" class="form-control" id="gzBuscar" placeholder="Buscar garzón…" aria-label="Buscar garzón">
				<button type="button" class="btn btn-primary" id="btnNuevoGarzon"><i class="fa fa-plus" aria-hidden="true"></i> Nuevo garzón</button>
			</div>
			<div id="gzGrilla" class="gz-grilla" aria-live="polite"><div class="gz-vacio">Cargando…</div></div>
		</div>
	</div>
</div>

<div class="modal fade" id="modalGarzon" tabindex="-1" role="dialog" aria-labelledby="gzModalTitulo">
	<div class="modal-dialog" role="document">
		<form class="modal-content" id="formGarzon" autocomplete="off" novalidate>
			<div class="modal-header">
				<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
				<h4 class="modal-title" id="gzModalTitulo">Nuevo garzón</h4>
			</div>
			<div class="modal-body">
				<div class="alert alert-danger gz-error" id="gzError" role="alert"></div>
				<div class="form-group">
					<label for="gzNombre">Nombre</label>
					<input type="text" class="form-control" id="gzNombre" maxlength="50" placeholder="Ej. JUAN PÉREZ">
				</div>
				<div class="form-group">
					<label for="gzPin" id="gzPinTitulo">PIN (4 números)</label>
					<div class="gz-pines">
						<input type="password" class="form-control gz-pin" id="gzPin" inputmode="numeric" pattern="[0-9]*" maxlength="4" autocomplete="new-password" placeholder="••••">
						<input type="password" class="form-control gz-pin" id="gzPin2" inputmode="numeric" pattern="[0-9]*" maxlength="4" autocomplete="new-password" placeholder="••••" aria-label="Repetir PIN">
					</div>
					<small class="gz-ayuda" id="gzPinAyuda">Escríbelo dos veces. Cada garzón tiene un PIN distinto.</small>
				</div>
				<div class="form-group" id="gzSucursalGrupo" hidden>
					<label for="gzSucursal">Sucursal donde trabaja</label>
					<select class="form-control" id="gzSucursal"></select>
					<small class="gz-ayuda">Su PIN solo sirve en el equipo de garzones de esa sucursal.</small>
				</div>
				<div class="form-group">
					<label for="gzVigente">Estado</label>
					<select class="form-control" id="gzVigente">
						<option value="1">Activo: puede entrar</option>
						<option value="0">Inactivo: no puede entrar</option>
					</select>
				</div>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
				<button type="submit" class="btn btn-primary" id="btnGuardarGarzon"><i class="fa fa-check" aria-hidden="true"></i> Guardar</button>
			</div>
		</form>
	</div>
</div>
