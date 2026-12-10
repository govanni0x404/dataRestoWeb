<?php
/**
 * v1.74.0 (multisucursal): aviso de la sucursal que se está viendo en Recintos, Mesas y Mesas por recinto.
 * $sucPantalla = sucursal_pantalla() (helper sucursal_empresa). Con una sola sucursal no muestra nada.
 * $sucQue: qué se está viendo ("los recintos", "las mesas").
 */
if (!empty($sucPantalla['multi'])):
  $sucQue = isset($sucQue) ? $sucQue : 'lo';
?>
<p class="t-lista-ayuda suc-aviso"><i class="fa fa-building-o"></i>
  <?php if ((int)$sucPantalla['id'] > 0): ?>
    Sucursal <b><?php echo htmlspecialchars($sucPantalla['nombre'], ENT_QUOTES, 'UTF-8'); ?></b>: ves y creas <?php echo $sucQue; ?> de esta sucursal. Los que dicen <b>Todas</b> se ven en todas las sucursales. Para otra sucursal, cámbiala en el menú.
  <?php else: ?>
    Estás viendo <b>todas las sucursales</b>: lo que crees aquí se verá en todas. Para crear en una sucursal, elígela en el menú.
  <?php endif; ?>
</p>
<?php endif; ?>
