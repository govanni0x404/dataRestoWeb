<?php
$formatearCantidad = static function ($cantidad) {
    return rtrim(rtrim(number_format((float)$cantidad, 3, ',', '.'), '0'), ',');
};
$formatearMonto = static function ($monto) {
    return '$' . number_format((float)$monto, 0, ',', '.');
};
$totalCantidad = 0;
$totalMonto = 0;
?>
<link rel="stylesheet" href="<?= base_url('assets/dist/css/reportes.css') ?>">
<div class="content-header rep-encabezado">
    <div class="header-title">
        <h1><?= html_escape($titulo) ?></h1>
        <ol class="breadcrumb">
            <li><a href="<?= site_url('Dashboard') ?>">Reportes</a></li>
            <li class="active"><?= html_escape($titulo) ?></li>
        </ol>
    </div>
</div>

<form class="rep-panel-filtros t-filtros" method="get" action="<?= site_url('ConsolidadoVentas/' . $tipo) ?>">
    <div>
        <label for="ventasDesde">Desde</label>
        <input type="date" id="ventasDesde" name="desde" class="form-control" value="<?= html_escape($desde) ?>" required>
    </div>
    <div>
        <label for="ventasHasta">Hasta</label>
        <input type="date" id="ventasHasta" name="hasta" class="form-control" value="<?= html_escape($hasta) ?>" required>
    </div>
    <button type="submit" class="btn btn-success"><i class="fa fa-search" aria-hidden="true"></i> Consultar</button>
</form>

<?php if ($error !== ''): ?>
    <p class="alert alert-warning" role="alert"><?= html_escape($error) ?></p>
<?php else: ?>
    <section class="panel panel-success">
        <div class="panel-heading">
            <h2 class="panel-title" id="tituloTablaVentas">Ventas del período</h2>
        </div>
        <div class="panel-body">
            <div class="table-responsive" data-tabla-scroll="Ventas del período">
                <table class="table" aria-labelledby="tituloTablaVentas">
                    <thead>
                        <tr>
                            <th scope="col"><?= html_escape($columnaGrupo) ?></th>
                            <th scope="col" class="text-right"><?= html_escape($columnaCantidad) ?></th>
                            <th scope="col" class="text-right">Monto</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($filas as $fila): ?>
                        <?php
                        if ($tipo === 'horario') {
                            $grupo = $fila->hora === null ? 'Sin hora registrada' : sprintf('%02d:00 – %02d:59', $fila->hora, $fila->hora);
                        } else {
                            $grupo = $tipo === 'familia' ? $fila->nombre_familia : $fila->nombre_documento;
                        }
                        $totalCantidad += (float)$fila->cantidad;
                        $totalMonto += (float)$fila->monto_total;
                        ?>
                        <tr>
                            <th scope="row"><?= html_escape($grupo) ?></th>
                            <td class="text-right t-num"><?= $formatearCantidad($fila->cantidad) ?></td>
                            <td class="text-right t-num"><?= $formatearMonto($fila->monto_total) ?></td>
                        </tr>
                    <?php endforeach ?>
                    <?php if (!$filas): ?>
                        <tr><td colspan="3" class="text-muted">No hay ventas en el período seleccionado.</td></tr>
                    <?php endif ?>
                    </tbody>
                    <?php if ($filas): ?>
                        <tfoot>
                            <tr>
                                <th scope="row">Total</th>
                                <td class="text-right t-num"><?= $formatearCantidad($totalCantidad) ?></td>
                                <td class="text-right t-num"><?= $formatearMonto($totalMonto) ?></td>
                            </tr>
                        </tfoot>
                    <?php endif ?>
                </table>
            </div>
        </div>
    </section>
<?php endif ?>
