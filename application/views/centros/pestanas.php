<?php
/**
 * v1.126.0: encabezado de los centros de Consultas (Ventas, Inventario, Auditoría) con sus pestañas.
 * Recibe $centro ('ventas' | 'inventario' | 'auditoria') y $activa (clave de la pestaña). Las pestañas vienen de
 * helpers/centros_helper.php y solo aparecen las que el rol puede ver. El encabezado propio de cada pantalla queda
 * oculto: el título lo pone el centro.
 */
$CI = &get_instance();
$CI->load->helper('centros');
$__def = centros_definicion()[$centro];
$__pestanas = centros_pestanas($CI, $centro);
?>
<link href="<?php echo base_url() ?>assets/dist/css/reportes.css?v=2" rel="stylesheet" type="text/css" />
<style>
	/* El título lo pone el centro: se esconde el de la pantalla de cada pestaña */
	.content-header:not(.centro-encabezado) { display: none !important; }
	.centro-encabezado { display: flex; flex-direction: column; gap: 12px; margin: 0 0 18px !important; padding: 6px 0 0; background: transparent; border: 0; box-shadow: none; }
	.centro-encabezado .centro-eyebrow { font-size: 11px; letter-spacing: .9px; text-transform: uppercase; font-weight: 600; color: var(--t-texto-tenue, #A89A8C); }
	.centro-encabezado h1 { margin: 2px 0 0; font-size: 26px; font-weight: 700; letter-spacing: -.4px; color: var(--t-texto, #3A2A22); }
	.centro-encabezado h1 i { color: var(--t-primario, #1F7A4D); margin-right: 6px; font-size: 22px; }
	.centro-pestanas { display: flex; flex-wrap: wrap; gap: 6px; margin: 0; padding: 4px; list-style: none; width: fit-content; max-width: 100%;
		background: #fff; border: 1px solid var(--t-borde, #EADFD2); border-radius: 12px; }
	.centro-pestanas a { display: inline-flex; align-items: center; gap: 7px; padding: 8px 16px; border-radius: 9px; font-weight: 600; font-size: 14px;
		color: var(--t-texto-suave, #7A6A5E); text-decoration: none !important; }
	.centro-pestanas a:hover, .centro-pestanas a:focus { background: var(--t-fondo-suave, #F5EFE8); color: var(--t-texto, #3A2A22); }
	.centro-pestanas a.activa { background: var(--t-primario, #1F7A4D); color: #fff !important; }
	@media (max-width: 767px) { .centro-encabezado h1 { font-size: 21px; } .centro-pestanas a { padding: 7px 11px; font-size: 13px; } }
</style>
<div class="content-header centro-encabezado">
	<div>
		<div class="centro-eyebrow">Consultas</div>
		<h1><i class="fa <?= html_escape($__def['icono']) ?>" aria-hidden="true"></i><?= html_escape($__def['titulo']) ?></h1>
	</div>
	<?php if (count($__pestanas) > 1) : ?>
	<nav aria-label="Pestañas de <?= html_escape($__def['titulo']) ?>">
		<ul class="centro-pestanas" id="centroPestanas">
			<?php foreach ($__pestanas as $__k => $__p) : ?>
				<li><a href="<?= html_escape(site_url($__p['url'])) ?>" data-pestana="<?= html_escape($__k) ?>" class="<?= $__k === $activa ? 'activa' : '' ?>"
					<?= $__k === $activa ? 'aria-current="page"' : '' ?>><i class="fa <?= html_escape($__p['icono']) ?>" aria-hidden="true"></i><?= html_escape($__p['nombre']) ?></a></li>
			<?php endforeach; ?>
		</ul>
	</nav>
	<?php endif; ?>
</div>
