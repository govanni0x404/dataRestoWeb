<style>
    .apariencia-mesas > .panel-body { padding: 20px; }
    .apariencia-mesas .apariencia-estados { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 220px), 1fr)); gap: 12px; }
    .apariencia-mesas .apariencia-estado { min-width: 0; margin: 0; padding: 12px; border: 1px solid var(--t-borde, #ddd);
        border-radius: 10px; background: var(--t-fondo-alt, #f8f8f8); }
    .apariencia-mesas .apariencia-estado legend { width: auto; max-width: 100%; margin: 0; padding: 0 6px; border: 0; font-size: 15px; font-weight: 700; }
    .apariencia-mesas .apariencia-campos { display: flex; flex-wrap: wrap; align-items: end; gap: 10px 14px; }
    .apariencia-mesas label { display: block; margin-bottom: 4px; }
    .apariencia-mesas input[type=color] { min-width: 68px; width: 68px; min-height: 48px; padding: 4px; cursor: pointer; }
    .apariencia-mesas input[type=number] { width: 120px; min-height: 48px; font-size: 16px; }
    .apariencia-mesas input:focus-visible, .apariencia-mesas button:focus-visible { outline: 2px solid currentColor; outline-offset: 2px; }
    .apariencia-mesas .apariencia-acciones { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 8px; margin-top: 18px; }
</style>

<div class="content-header">
    <div class="header-icon"><i class="fa fa-paint-brush" aria-hidden="true"></i></div>
    <div class="header-title">
        <h1>Apariencia de mesas</h1>
        <ol class="breadcrumb">
            <li>Herramientas</li>
            <li class="active">Apariencia de mesas</li>
        </ol>
    </div>
</div>

<div class="container-padding">
    <div class="panel panel-success lobidisable apariencia-mesas">
        <div class="panel-heading">
            <div class="panel-title"><h2 id="aparienciaTitulo" style="font-size: 16px; margin: 0">Colores y tiempos</h2></div>
        </div>
        <div class="panel-body">
            <p>Estos ajustes se aplican a todas las mesas de Caja. El tiempo empieza cuando se envía el pedido.</p>
            <?php if ($aviso): ?>
                <div class="alert alert-success" role="status"><?= html_escape($aviso) ?></div>
            <?php endif; ?>
            <?php if ($error || !$disponible): ?>
                <div class="alert alert-warning" role="alert"><?= html_escape($error ?: 'Actualiza la base de datos para guardar la apariencia de las mesas.') ?></div>
            <?php endif; ?>
            <form id="formAparienciaMesas" method="post" action="<?= site_url('AparienciaMesas') ?>" aria-labelledby="aparienciaTitulo">
                <input type="hidden" name="csrf_web" value="<?= html_escape(csrf_web_token($this)) ?>">
                <div class="apariencia-estados">
                    <?php foreach ($estados as $id => $estado):
                        $color = $ingresados['colores'][$id] ?? '';
                        if (!is_string($color) || !preg_match('/^#[0-9a-f]{6}$/iD', $color)) {
                            $color = $ajustes['colores'][$id];
                        }
                        ?>
                        <fieldset class="apariencia-estado" <?= $disponible ? '' : 'disabled' ?>>
                            <legend><?= html_escape($estado['nombre']) ?></legend>
                            <div class="apariencia-campos">
                                <div>
                                    <label for="color-<?= $id ?>">Color</label>
                                    <input type="color" class="form-control" id="color-<?= $id ?>" name="colores[<?= $id ?>]"
                                           value="<?= html_escape($color) ?>" data-inicial="<?= $estado['color'] ?>">
                                </div>
                                <?php if (isset($estado['minutos'])):
                                    $minutos = $ingresados['minutos'][$id] ?? $ajustes['minutos'][$id];
                                    ?>
                                    <div>
                                        <label for="minutos-<?= $id ?>">Desde (minutos)</label>
                                        <input type="number" class="form-control" id="minutos-<?= $id ?>" name="minutos[<?= $id ?>]"
                                               min="1" max="9999" step="1" required
                                               value="<?= is_scalar($minutos) ? html_escape((string)$minutos) : '' ?>"
                                               data-inicial="<?= $estado['minutos'] ?>">
                                    </div>
                                <?php endif; ?>
                            </div>
                        </fieldset>
                    <?php endforeach; ?>
                </div>
                <?php if ($disponible): ?>
                    <div class="apariencia-acciones">
                        <button type="button" id="btnValoresInicialesMesas" class="btn btn-default" hidden>Usar valores iniciales</button>
                        <button type="submit" class="btn btn-primary"><i class="fa fa-check" aria-hidden="true"></i> Guardar cambios</button>
                    </div>
                <?php endif; ?>
            </form>
        </div>
    </div>
</div>
<script>
(function () {
    var boton = document.getElementById('btnValoresInicialesMesas');
    if (!boton) return;
    boton.hidden = false;
    boton.addEventListener('click', function () {
        document.querySelectorAll('#formAparienciaMesas [data-inicial]').forEach(function (campo) {
            campo.value = campo.dataset.inicial;
        });
    });
}());
</script>
