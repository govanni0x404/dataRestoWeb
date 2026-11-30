<?php
$ruta = base_url('index.php/InsumosPorBodega/kardex');
$origenes = array(
    'entrada_bodega' => 'Entrada a bodega',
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
    'otro' => 'Origen sin registrar',
);
$paginaUrl = static function ($pagina) use ($ruta, $filtros) {
    return $ruta . '?' . http_build_query(array_replace($filtros, array('pagina' => $pagina)));
};
$formato = static function ($valor) {
    return $valor === null ? '—' : rtrim(rtrim(number_format((float)$valor, 9, ',', '.'), '0'), ',');
};
?>
<style>
    .kardex-busqueda { display: block; }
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
    .kardex-filtro-insumo { flex: 2 1 240px; }
    .kardex-filtro-bodega { flex: 1 1 185px; }
    #kardex-rango { flex: 0 1 248px; }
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
    .kardex-tabla {
        overflow: auto;
        max-block-size: min(560px, 70vh);
    }
    .kardex-tabla th {
        position: sticky;
        inset-block-start: 0;
        background: #f5f5f5;
        white-space: nowrap;
    }
    .kardex-tabla .kardex-cantidad {
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
    }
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
                        ?>
                            <option value="<?= (int)$opcion->id_insumo ?>"
                                cbarra="<?= html_escape($opcion->cbarra ?? '') ?>" nombreInsumo="<?= html_escape($nombre) ?>"
                                grupo="<?= html_escape($opcion->nombre_grupo_insumo ?? '') ?>" umedida="<?= html_escape($opcion->nombre_umedida ?? '') ?>"
                                <?= $filtros['insumo'] === (int)$opcion->id_insumo ? 'selected' : '' ?>>
                                <?= html_escape($nombre) ?> · #<?= (int)$opcion->id_insumo ?>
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
                <div class="checkbox checkbox-success checkbox-inline">
                    <input type="checkbox" id="kardex-todas-bodegas" name="todas" value="1" <?= $filtros['bodega'] === 0 ? 'checked' : '' ?>>
                    <label for="kardex-todas-bodegas">Todas</label>
                </div>
                <select class="form-control" id="kardex-bodega" name="bodega">
                    <option value="">Selecciona una bodega</option>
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
            <p><?= $filtros['insumo'] > 0 ? 'El insumo seleccionado no está disponible.' : 'Selecciona un insumo y presiona Consultar para ver su historial.' ?></p>
        <?php else : ?>
            <h2 class="h4" id="kardex-resultados"><?= html_escape($insumo->nombre_insumo) ?></h2>
            <?php if (!$movimientos) : ?>
                <p>No hay movimientos para esta consulta.</p>
            <?php else : ?>
                <div class="kardex-tabla" tabindex="0" role="region" aria-labelledby="kardex-resultados">
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th scope="col">Fecha y hora</th>
                                <th scope="col">Origen</th>
                                <th scope="col">Referencia</th>
                                <th scope="col">Bodega</th>
                                <th scope="col">Usuario</th>
                                <th scope="col" class="text-right">Stock antes</th>
                                <th scope="col" class="text-right">Entrada</th>
                                <th scope="col" class="text-right">Salida</th>
                                <th scope="col" class="text-right">Stock después</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($movimientos as $m) :
                                $cantidad = (float)$m->cantidad;
                                $historico = in_array($m->historico, array(true, 't'), true);
                                $referencia = in_array($m->origen, array('comanda', 'anulacion_comanda'), true) ? 'Pedido'
                                    : ($m->origen === 'cierre' ? 'Caja' : '');
                            ?>
                                <tr>
                                    <td><?= html_escape(trim(($m->dia ?? 'Sin fecha') . ' ' . ($m->hora ?? ''))) ?></td>
                                    <td><?= html_escape($origenes[$m->origen] ?? $origenes['otro']) ?>
                                        <?= $historico ? '<small class="text-muted">(histórico)</small>' : '' ?>
                                        <?= $m->origen === 'cierre' && $cantidad == 0 ? '<small class="text-muted">· Sin cambio</small>' : '' ?>
                                    </td>
                                    <td><?= $m->referencia ? html_escape(trim($referencia . ' #' . $m->referencia)) : '—' ?></td>
                                    <td><?= html_escape($m->nombre_bodega ?: ($m->id_bodega ? '#' . $m->id_bodega : 'Sin registro')) ?></td>
                                    <td><?= html_escape($m->nombre_usuario ?: ($m->id_usuario ? '#' . $m->id_usuario : 'Sin registro')) ?></td>
                                    <td class="text-right kardex-cantidad"><?= $formato($m->stock_antes) ?></td>
                                    <td class="text-right kardex-cantidad"><?= $formato(max(0, $cantidad)) ?></td>
                                    <td class="text-right kardex-cantidad"><?= $formato(max(0, -$cantidad)) ?></td>
                                    <td class="text-right kardex-cantidad"><strong><?= $formato($m->stock_despues) ?></strong></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($insumo->nombre_umedida) : ?>
                    <p>Unidad de inventario actual <?= html_escape($insumo->nombre_umedida) ?></p>
                <?php endif; ?>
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
            <p class="text-muted">Lee de abajo hacia arriba para seguir el stock de cada bodega. El guion indica un saldo sin datos suficientes.</p>
            <p class="text-muted">Las filas históricas muestran los datos disponibles en los documentos anteriores a la activación del Kardex. Los consumos de ventas y comandas se registran desde la activación.</p>
        <?php endif; ?>
    </div>
</div>
