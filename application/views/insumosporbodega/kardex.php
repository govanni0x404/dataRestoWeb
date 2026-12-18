<?php
$ruta = base_url('index.php/InsumosPorBodega/kardex');
$origenes = array(
    'entrada_bodega' => 'Entrada a bodega',
    'entrada_caja' => 'Entrada a bodega desde la caja',   // v1.123.0: Caja > Opciones > Mercadería
    'salida_bodega' => 'Salida de bodega',
    'compra' => 'Compra',
    'produccion' => 'Producción',
    'inventario' => 'Ajuste de inventario',
    'cierre' => 'Cierre de turno',
    'venta' => 'Venta',
    'anulacion_venta' => 'Anulación de venta',
    'devolucion' => 'Devolución',
    'comanda' => 'Comanda enviada',
    'anulacion_comanda' => 'Anulación de comanda',
    'traspaso' => 'Traspaso entre bodegas',   // 05-12-2026 (multisucursal)
    'otro' => 'Origen sin registrar',
);
// v1.58.5: el número de cada origen con su nombre (antes solo "#46")
$referencias = array(
    'entrada_bodega' => 'Movimiento', 'entrada_caja' => 'Ingreso', 'salida_bodega' => 'Movimiento', 'compra' => 'Compra', 'produccion' => 'Producción',
    'inventario' => 'Inventario', 'cierre' => 'Caja', 'venta' => 'Venta', 'anulacion_venta' => 'Venta', 'devolucion' => 'Venta',
    'comanda' => 'Pedido', 'anulacion_comanda' => 'Pedido', 'traspaso' => 'Traspaso',
);
$paginaUrl = static function ($pagina) use ($ruta, $filtros) {
    return $ruta . '?' . http_build_query(array_replace($filtros, array('pagina' => $pagina)));
};
$formato = static function ($valor) {
    return $valor === null ? '—' : decimales_max3((float)$valor, ',', '.');
};
$nombreBodega = '';
foreach ($bodegas as $b) if ((int)$b->id_bodega === $filtros['bodega']) $nombreBodega = $b->nombre_bodega;
$conFechas = $filtros['desde'] !== '' || $filtros['hasta'] !== '';
$hayHistoricos = false;
foreach ($movimientos as $m) if (in_array($m->historico, array(true, 't'), true)) $hayHistoricos = true;
?>
<style>
    .kardex-busqueda { display: block; }
    .kardex-busqueda .panel-body { padding-bottom: 18px; }
    #kardex-filtros {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-end;
        gap: 12px 16px;
    }
    #kardex-filtros > .form-group {
        min-inline-size: 0;
        margin-block-end: 0;
    }
    .kardex-filtro-insumo { flex: 2 1 260px; }
    .kardex-filtro-bodega { flex: 1 1 200px; }
    #kardex-rango { flex: 1 1 248px; }
    .kardex-fecha-individual { flex: 1 1 135px; }
    .kardex-consultar {
        flex: 0 0 auto;
        margin-inline-start: auto;
        white-space: nowrap;
    }
    .kardex-consultar i { margin-inline-end: 4px; }
    .kardex-insumo-control .bi-boton { inset-inline-end: 0; }
    #kardex-fechas[readonly] { background: var(--t-superficie, #fff); cursor: pointer; }
    #kardex-filtros [hidden] { display: none !important; }

    .kardex-titulo { display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 12px; margin: 0 0 14px; }
    .kardex-titulo h2 { margin: 0; font-size: 20px; font-weight: 700; color: var(--t-texto-fuerte, #1F2937); }
    .kardex-titulo span { color: var(--t-texto-suave, #6B7280); font-size: 13px; }
    .kardex-resumen { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 12px; margin: 0 0 16px; }
    .kardex-dato { padding: 12px 14px; border: 1px solid var(--t-borde, #E5E7EB); border-radius: 12px; background: var(--t-fondo-alt, #F9FAFB); min-width: 0; }
    .kardex-dato small { display: block; color: var(--t-texto-suave, #6B7280); font-size: 12px; font-weight: 600; }
    .kardex-dato b { display: block; margin-top: 2px; font-size: 20px; font-variant-numeric: tabular-nums; color: var(--t-texto-fuerte, #1F2937); }
    .kardex-dato span { display: block; color: var(--t-texto-suave, #6B7280); font-size: 12px; overflow-wrap: anywhere; }
    .kardex-dato.entra b, html body .kardex-tabla td.kardex-entrada { color: var(--t-ok, #15803D); font-weight: 600; }
    .kardex-dato.sale b, html body .kardex-tabla td.kardex-salida { color: var(--t-peligro, #B91C1C); font-weight: 600; }

    .kardex-tabla {
        overflow: auto;
        max-block-size: min(560px, 70vh);
        border: 1px solid var(--t-borde, #E5E7EB);
        border-radius: 10px;
    }
    .kardex-tabla .table { margin-bottom: 0; }
    .kardex-tabla th {
        position: sticky;
        inset-block-start: 0;
        z-index: 1;
        background: var(--t-fondo-alt, #F3F4F6);
        white-space: nowrap;
    }
    .kardex-tabla td { vertical-align: middle !important; }
    .kardex-tabla .kardex-cantidad { font-variant-numeric: tabular-nums; white-space: nowrap; text-align: right !important; }
    .kardex-fecha { white-space: nowrap; }
    .kardex-fecha small { color: var(--t-texto-suave, #6B7280); }
    .kardex-origen { font-weight: 600; }
    .kardex-caja { display: inline-block; margin-right: 4px; padding: 1px 7px; border-radius: 999px; background: #E8F5EC; color: #15803D;
        font-size: 11px; font-weight: 700; vertical-align: 1px; }
    .kardex-origen small { display: block; font-weight: 400; color: var(--t-texto-suave, #6B7280); }
    .kardex-notas { margin: 12px 0 0; padding-left: 18px; color: var(--t-texto-suave, #6B7280); font-size: 12.5px; }
    .kardex-vacio { margin: 0; padding: 22px; text-align: center; color: var(--t-texto-suave, #6B7280); border: 1px dashed var(--t-borde, #E5E7EB); border-radius: 12px; }
</style>
<div class="content-header">
    <div class="header-icon"><i class="fa fa-history" aria-hidden="true"></i></div>
    <div class="header-title">
        <h1>Kardex de insumos</h1>
        <ol class="breadcrumb">
            <li><a href="<?= html_escape(base_url('index.php/InsumosPorBodega')) ?>">Stock de Insumos</a></li>
            <li class="active">Kardex</li>
        </ol>
    </div>
</div>

<search class="panel panel-success kardex-busqueda">
    <div class="panel-body">
        <form action="<?= html_escape($ruta) ?>" method="get" id="kardex-filtros" aria-label="Filtros del Kardex">
            <div class="form-group kardex-filtro-insumo">
                <label for="kardex-insumo" id="kardex-insumo-label">Insumo</label>
                <div class="bi-con-boton kardex-insumo-control">
                    <select class="form-control" id="kardex-insumo" name="insumo" required>
                        <option value="">Selecciona un insumo</option>
                        <?php foreach ($insumos as $opcion) :
                            $nombre = trim($opcion->nombre_insumo) . (in_array($opcion->vigente, array(false, 'f'), true) ? ' (no vigente)' : '');
                            $codigo = trim((string)($opcion->cbarra ?? ''));
                        ?>
                            <option value="<?= (int)$opcion->id_insumo ?>"
                                cbarra="<?= html_escape($codigo) ?>" nombreInsumo="<?= html_escape($nombre) ?>"
                                grupo="<?= html_escape($opcion->nombre_grupo_insumo ?? '') ?>" umedida="<?= html_escape($opcion->nombre_umedida ?? '') ?>"
                                <?= $filtros['insumo'] === (int)$opcion->id_insumo ? 'selected' : '' ?>>
                                <?= html_escape($nombre . ($codigo !== '' && $codigo !== '0' ? ' · ' . $codigo : '')) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button id="kardex-buscar-insumo" type="button" class="bi-boton" aria-label="Buscar insumo"
                        title="Buscar insumo por nombre, código o familia" aria-haspopup="dialog" hidden>
                        <i class="fa fa-th-large" aria-hidden="true"></i>
                    </button>
                </div>
            </div>
            <div class="form-group kardex-filtro-bodega">
                <label for="kardex-bodega">Bodega</label>
                <select class="form-control" id="kardex-bodega" name="bodega">
                    <option value="0">Todas las bodegas</option>
                    <?php foreach ($bodegas as $bodega) : ?>
                        <option value="<?= (int)$bodega->id_bodega ?>" <?= $filtros['bodega'] === (int)$bodega->id_bodega ? 'selected' : '' ?>>
                            <?= html_escape($bodega->nombre_bodega) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" id="kardex-rango" hidden>
                <label for="kardex-fechas">Fecha</label>
                <div class="input-prepend input-group">
                    <span class="add-on input-group-addon"><i class="fa fa-calendar" aria-hidden="true"></i></span>
                    <input class="form-control" type="text" id="kardex-fechas" placeholder="Todas las fechas" readonly>
                    <span class="input-group-btn">
                        <button class="btn btn-default" id="kardex-quitar-fechas" type="button" aria-label="Quitar filtro de fechas" title="Quitar filtro de fechas">
                            <i class="fa fa-times" aria-hidden="true"></i>
                        </button>
                    </span>
                </div>
            </div>
            <div class="form-group kardex-fecha-individual" id="kardex-desde-grupo">
                <label for="kardex-desde">Desde</label>
                <input class="form-control" id="kardex-desde" type="date" name="desde" value="<?= html_escape($filtros['desde']) ?>">
            </div>
            <div class="form-group kardex-fecha-individual" id="kardex-hasta-grupo">
                <label for="kardex-hasta">Hasta</label>
                <input class="form-control" id="kardex-hasta" type="date" name="hasta" value="<?= html_escape($filtros['hasta']) ?>">
            </div>
            <button class="btn btn-success btn-rounded w-md kardex-consultar" type="submit">
                <i class="fa fa-search" aria-hidden="true"></i> Consultar
            </button>
        </form>
    </div>
</search>

<div class="panel panel-default">
    <div class="panel-body">
        <?php if (!$disponible) : ?>
            <p class="alert alert-warning">El Kardex estará disponible cuando termine la actualización de la base de datos de esta empresa.</p>
        <?php elseif ($error !== '') : ?>
            <p class="alert alert-warning"><?= html_escape($error) ?></p>
        <?php elseif (!$insumo) : ?>
            <p class="kardex-vacio"><?= $filtros['insumo'] > 0 ? 'El insumo seleccionado no está disponible.' : 'Elige un insumo y presiona Consultar para ver sus entradas y salidas.' ?></p>
        <?php else :
            $unidad = trim((string)$insumo->nombre_umedida);
        ?>
            <div class="kardex-titulo">
                <h2 id="kardex-resultados"><?= html_escape(trim($insumo->nombre_insumo)) ?></h2>
                <span><?= html_escape(implode(' · ', array_filter(array($unidad !== '' ? 'En ' . mb_strtolower($unidad) : '', trim((string)$insumo->nombre_grupo_insumo))))) ?></span>
            </div>
            <?php if ($resumen) : ?>
                <div class="kardex-resumen">
                    <div class="kardex-dato">
                        <small>Stock actual</small>
                        <b><?= $formato($resumen['stock']) ?></b>
                        <span><?= html_escape($filtros['bodega'] > 0 ? $nombreBodega : 'Todas las bodegas') ?></span>
                    </div>
                    <div class="kardex-dato entra">
                        <small>Entradas</small>
                        <b><?= $resumen['entradas'] > 0 ? '+' . $formato($resumen['entradas']) : '0' ?></b>
                        <span><?= $conFechas ? 'En las fechas elegidas' : 'Todo el historial' ?></span>
                    </div>
                    <div class="kardex-dato sale">
                        <small>Salidas</small>
                        <b><?= $resumen['salidas'] > 0 ? '−' . $formato($resumen['salidas']) : '0' ?></b>
                        <span><?= $conFechas ? 'En las fechas elegidas' : 'Todo el historial' ?></span>
                    </div>
                    <div class="kardex-dato">
                        <small>Movimientos</small>
                        <b><?= number_format($resumen['movimientos'], 0, ',', '.') ?></b>
                        <span><?= $resumen['movimientos'] > count($movimientos) ? 'Se muestran de a ' . Mkardex::POR_PAGINA : 'En esta consulta' ?></span>
                    </div>
                </div>
            <?php endif; ?>
            <?php if (!$movimientos) : ?>
                <p class="kardex-vacio">No hay movimientos para esta consulta. Prueba con otra bodega u otras fechas.</p>
            <?php else : ?>
                <div class="kardex-tabla" tabindex="0" role="region" aria-labelledby="kardex-resultados">
                    <table class="table table-striped no-alinear">
                        <thead>
                            <tr>
                                <th scope="col">Fecha</th>
                                <th scope="col">Origen</th>
                                <th scope="col">Bodega</th>
                                <th scope="col">Usuario</th>
                                <th scope="col" class="kardex-cantidad">Stock antes</th>
                                <th scope="col" class="kardex-cantidad">Entrada</th>
                                <th scope="col" class="kardex-cantidad">Salida</th>
                                <th scope="col" class="kardex-cantidad">Stock después</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($movimientos as $m) :
                                $cantidad = (float)$m->cantidad;
                                $historico = in_array($m->historico, array(true, 't'), true);
                                $detalle = array();
                                if ($m->referencia) $detalle[] = ($referencias[$m->origen] ?? 'N°') . ' N° ' . (int)$m->referencia;
                                if (!empty($m->id_caja)) $detalle[] = 'Caja N° ' . (int)$m->id_caja;
                                if ($historico) $detalle[] = 'anterior al Kardex';
                                if ($m->origen === 'cierre' && abs($cantidad) < 0.0005) $detalle[] = 'sin diferencia';
                            ?>
                                <tr>
                                    <td class="kardex-fecha"><?= html_escape($m->dia ?? 'Sin fecha') ?><?= $m->hora ? ' <small>' . html_escape($m->hora) . '</small>' : '' ?></td>
                                    <td class="kardex-origen"><?= $m->origen === 'entrada_caja' ? '<span class="kardex-caja" title="Grabada en Caja > Opciones > Mercadería"><i class="fa fa-truck"></i> Caja</span> ' : '' ?><?= html_escape($origenes[$m->origen] ?? $origenes['otro']) ?>
                                        <?= $detalle ? '<small>' . html_escape(implode(' · ', $detalle)) . '</small>' : '' ?>
                                    </td>
                                    <td><?= html_escape($m->nombre_bodega ?: ($m->id_bodega ? 'Bodega N° ' . (int)$m->id_bodega : 'Sin registro')) ?></td>
                                    <td><?= html_escape($m->nombre_usuario ?: ($m->id_usuario ? 'Usuario N° ' . (int)$m->id_usuario : 'Sin registro')) ?></td>
                                    <td class="kardex-cantidad"><?= $formato($m->stock_antes) ?></td>
                                    <td class="kardex-cantidad kardex-entrada"><?= $cantidad > 0 ? '+' . $formato($cantidad) : '' ?></td>
                                    <td class="kardex-cantidad kardex-salida"><?= $cantidad < 0 ? '−' . $formato(-$cantidad) : '' ?></td>
                                    <td class="kardex-cantidad"><strong><?= $formato($m->stock_despues) ?></strong></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <?php if ($siguiente || $filtros['pagina'] > 1) : ?>
                <nav aria-label="Páginas del Kardex">
                    <ul class="pagination">
                        <?php if ($filtros['pagina'] > 1) : ?>
                            <li><a href="<?= html_escape($paginaUrl($filtros['pagina'] - 1)) ?>">Anterior</a></li>
                        <?php endif; ?>
                        <li class="active"><span aria-current="page">Página <?= (int)$filtros['pagina'] ?></span></li>
                        <?php if ($siguiente) : ?>
                            <li><a href="<?= html_escape($paginaUrl($filtros['pagina'] + 1)) ?>">Siguiente</a></li>
                        <?php endif; ?>
                    </ul>
                </nav>
            <?php endif; ?>
            <?php if ($movimientos) : ?>
                <ul class="kardex-notas">
                    <li>Los más nuevos van arriba. "Stock antes" y "Stock después" son de la bodega de esa fila.</li>
                    <?php if ($hayHistoricos) : ?>
                        <li>Las filas "anterior al Kardex" vienen de los documentos guardados antes de activarlo; las ventas y comandas de esa época no aparecen. Un guion (—) es un saldo que esos documentos no guardaron.</li>
                    <?php endif; ?>
                </ul>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
