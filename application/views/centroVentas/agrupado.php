<?php
/** v1.126.0: Consultas > Ventas > Agrupado: indicadores, gráfico y tabla (clic en una fila: sus ventas). */
?>
<style>
	.cv-kpis { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 180px), 1fr)); gap: 12px; margin: 0 0 16px; }
	.cv-kpi { background: #fff; border: 1px solid var(--t-borde, #EADFD2); border-radius: 12px; padding: 12px 16px; }
	.cv-kpi span { display: block; font-size: 11px; font-weight: 700; letter-spacing: .6px; text-transform: uppercase; color: var(--t-texto-tenue, #A89A8C); }
	.cv-kpi b { display: block; font-size: 22px; font-weight: 800; color: var(--t-texto, #3A2A22); margin-top: 2px; }
	.cv-kpi.principal { background: var(--t-primario, #1F7A4D); border-color: var(--t-primario, #1F7A4D); }
	.cv-kpi.principal span, .cv-kpi.principal b { color: #fff; }
	.cv-panel { background: #fff; border: 1px solid var(--t-borde, #EADFD2); border-radius: 14px; padding: 16px 18px; margin: 0 0 16px; }
	.cv-panel h4 { margin: 0 0 10px; font-size: 15px; font-weight: 700; color: var(--t-texto, #3A2A22); }
	.cv-grafico { position: relative; height: 280px; }
	.cv-estado { color: var(--t-texto-tenue, #A89A8C); font-size: 12px; margin: -8px 0 12px; }
	#cvTabla tbody tr { cursor: pointer; }
	#cvTabla td, #cvTabla th { vertical-align: middle; }
	#cvTabla td.num, #cvTabla th.num { text-align: right; white-space: nowrap; }
	.cv-vacio { text-align: center; padding: 30px 10px; color: var(--t-texto-tenue, #A89A8C); }
</style>
<div class="cv-kpis" id="cvKpis"></div>
<p class="cv-estado" id="cvEstado" aria-live="polite"></p>
<div class="cv-panel" id="cvPanelGrafico" hidden>
	<h4 id="cvTituloGrafico">Gráfico</h4>
	<div class="cv-grafico"><canvas id="cvGrafico" aria-label="Gráfico del agrupado" role="img"></canvas></div>
</div>
<div class="cv-panel">
	<h4 id="cvTituloTabla">Detalle</h4>
	<p class="cv-estado" style="margin: -4px 0 10px;">Haz clic en una fila para ver sus ventas.</p>
	<div class="table-responsive">
		<table id="cvTabla" class="display tabla-ajustada" style="width: 100%"><thead></thead><tbody></tbody><tfoot></tfoot></table>
	</div>
</div>

<!-- Ventas de una fila del agrupado -->
<div id="modalCvGrupo" class="modal fade" tabindex="-1" role="dialog" aria-labelledby="cvGrupoTitulo">
	<div class="modal-dialog modal-lg" role="document">
		<div class="modal-content">
			<div class="modal-header btn-success">
				<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
				<h4 class="modal-title" id="cvGrupoTitulo">Ventas</h4>
			</div>
			<div class="modal-body">
				<p id="cvGrupoResumen" style="font-weight: 700;"></p>
				<div class="table-responsive">
					<table class="table table-hover table-condensed" id="cvGrupoTabla">
						<thead><tr><th>N°</th><th>Fecha</th><th>Documento</th><th>Folio</th><th>Formas de pago</th><th class="text-right">Total</th></tr></thead>
						<tbody></tbody>
					</table>
				</div>
				<div class="text-center"><button type="button" class="btn btn-default" id="cvGrupoMas" hidden>Ver más ventas</button></div>
			</div>
		</div>
	</div>
</div>
