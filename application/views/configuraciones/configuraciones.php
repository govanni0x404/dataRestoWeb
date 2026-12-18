<?php
// Opciones de las listas: los datos reales de la base, con el valor guardado marcado.
// Si el valor guardado ya no existe en la tabla se muestra igual, para no cambiarlo sin querer al grabar.
// v1.29.1: botón (i) con la explicación de una opción (se ve al pasar el mouse o al tocarlo; js.php > cfgInfo)
if (!function_exists('cfg_info')) {
    function cfg_info($texto)
    {
        echo '<button type="button" class="cfg-info" aria-label="Más información" aria-expanded="false" data-info="'
            . htmlspecialchars($texto, ENT_QUOTES, 'UTF-8') . '"><i class="fa fa-info" aria-hidden="true"></i></button>';
    }
}
if (!function_exists('cfg_opciones')) {
    function cfg_opciones($lista, $valor, $vacio)
    {
        $valor = (int)$valor;
        echo '<option value="0"' . ($valor === 0 ? ' selected' : '') . '>-- ' . html_escape($vacio) . ' --</option>';
        if ($valor !== 0 && !isset($lista[$valor])) echo '<option value="' . $valor . '" selected>N° ' . $valor . ' (no encontrado)</option>';
        foreach ($lista as $id => $nombre) {
            echo '<option value="' . (int)$id . '"' . ((int)$id === $valor ? ' selected' : '') . '>' . html_escape($nombre) . '</option>';
        }
    }
}
?>
<div class="content-header">
    <div class="header-icon">
        <i class="pe-7s-config"></i>
    </div>
    <div class="header-title">
        <h1>Configuraciones Generales</h1>
        <small id="caja"></small>
        <ol class="breadcrumb">
            <li><a href="<?php echo base_url() ?>index.php/Dashboard"><i class="pe-7s-home"></i>Mantencion</a></li>
            <li class="active">Configuraciones Generales</li>
        </ol>
    </div>
    <div class="config-db-indicator">
        <div class="config-db-indicator__title"><i class="fa fa-database"></i> Conexión actual</div>
        <div class="config-db-indicator__row">
            <span class="config-db-indicator__label">Conexión:</span>
            <span class="config-db-indicator__value"><?php echo !empty($conexion_actual) ? htmlspecialchars($conexion_actual, ENT_QUOTES, 'UTF-8') : 'N/D'; ?></span>
        </div>
        <div class="config-db-indicator__row">
            <span class="config-db-indicator__label">Base de datos:</span>
            <span class="config-db-indicator__value"><?php echo !empty($base_datos_actual) ? htmlspecialchars($base_datos_actual, ENT_QUOTES, 'UTF-8') : 'N/D'; ?></span>
        </div>
    </div>
</div>

<section class="content t-config">
        <input type="number" class="form-control" style="display: none;" name="id_rol" id="id_rol" value="0" min="0" oninput="validity.valid||(value='');">
    <div class="row">
        <div class="col-xs-12 col-sm-12 col-md-12 m-b-20">
            <div class="panel-body">

                <div class="panel panel-success lobidisable">
                    <div class="panel-heading">
                        <div class="panel-title">
                            <i class="pe-7s-config"></i>
                            <h4>Configuraciones del Sistema</h4>
                        </div>
                    </div>
                    <div class="panel-body">
                        <!-- Tabs -->
                        <div class="tabs">
                            <button class="tablink active" onclick="openTab(event, 'general')"><i class="fa fa-sliders"></i>General</button>
                            <button class="tablink" onclick="openTab(event, 'otras')"><i class="fa fa-cogs"></i>Valores por defecto</button>
                            <?php // v1.65.0: con el monitor de cocina apagado, la pestaña no se muestra (el servidor tampoco deja mandar a "Monitor")
                            if (!array_key_exists('usar_monitor_cocina_web', $config) || in_array($config['usar_monitor_cocina_web'] ?? null, array(true, 't', 1, '1'), true)) : ?>
                            <button class="tablink" onclick="openTab(event, 'comandas')"><i class="fa fa-cutlery"></i>Comandas a cocina</button>
                            <?php endif; ?>
                            <?php if (!empty($multisucursal)) : /* 05-12-2026: solo con más de una sucursal de la intranet */ ?>
                            <button class="tablink" onclick="openTab(event, 'sucursales')"><i class="fa fa-map-marker"></i>Sucursales</button>
                            <?php endif; ?>
                            <button class="tablink" onclick="openTab(event, 'facturacion')"><i class="fa fa-file-text-o"></i>Facturación Electrónica</button>
                            <button class="tablink" onclick="openTab(event, 'empresa')"><i class="fa fa-building-o"></i>Datos de la Empresa</button>
                            <?php if (!empty($es_datamaule)) : /* 04-12-2026: solo el usuario DATAMAULE (antes cualquier rol 1) */ ?>
                            <button class="tablink" onclick="openTab(event, 'respaldos')"><i class="fa fa-database"></i>Respaldos</button>
                            <button class="tablink" onclick="openTab(event, 'migraciones')"><i class="fa fa-code-fork"></i>Migraciones</button>
                            <?php endif; ?>
                            <?php if (!empty($es_superusuario)) : /* v1.80.0: solo el superusuario (rol 1 de la intranet) */ ?>
                            <button class="tablink" id="tabRegistrosBtn" onclick="openTab(event, 'registros')"><i class="fa fa-list-alt"></i>Registros</button>
                            <?php endif; ?>
                        </div>

                        <!-- novalidate: un campo inválido en una pestaña oculta impedía guardar sin mostrar nada -->
                        <form id="configForm" method="post" action="<?php echo site_url('Configuraciones/guardar'); ?>" novalidate>
                            <!-- Tab General. v1.29.1: cada opción con un texto corto y su botón (i) con la explicación completa -->
                            <div id="general" class="tab active">
                                <!-- v1.118.0 (pedido del usuario: "ordenar y cambiar el diseño"): las tarjetas de General van en tres secciones con título.
                                     Solo se movieron de lugar: los campos, sus nombres y lo que guardan no cambian. -->
                                <section class="cfg-seccion">
                                    <div class="cfg-seccion-titulo"><i class="fa fa-shopping-cart"></i><div><b>Caja y ventas</b><small>Cómo se vende, agregados, promos, descuentos y pago con tarjeta</small></div></div>
                                    <div class="config-grid">
                                        <div class="config-card">
                                            <div class="panel-heading">
                                                <h3 class="panel-title"><i class="fa fa-th"></i>Modo de la Caja web</h3>
                                            </div>
                                            <div class="panel-body">
                                                <?php $modoCaja = in_array($config['modo_caja_web'] ?? '', array('directa', 'mesas', 'ambos'), true) ? $config['modo_caja_web'] : 'ambos'; ?>
<div class="form-group" style="margin-top:0">
                                                <label class="cfg-titulo" for="cboModoCaja">Cómo se vende <?php cfg_info("Ambos: la Caja tiene la pestaña Venta directa y la pestaña Mesas.\nVenta directa: sin mesas, cada venta se cobra al tiro.\nMesas: toda venta se hace en una mesa. En este modo conviene dejar siempre una mesa libre para la venta rápida (por ejemplo \"Mostrador\")."); ?></label>
                                                <select class="form-control" name="modo_caja_web" id="cboModoCaja">
                                                    <option value="ambos" <?php echo $modoCaja === 'ambos' ? 'selected' : ''; ?>>Ambos: venta directa y mesas</option>
                                                    <option value="directa" <?php echo $modoCaja === 'directa' ? 'selected' : ''; ?>>Venta directa (sin mesas)</option>
                                                    <option value="mesas" <?php echo $modoCaja === 'mesas' ? 'selected' : ''; ?>>Mesas (toda venta se hace en una mesa)</option>
                                                </select>
                                                </div>
                                                <?php if (array_key_exists('agrupar_productos_web', $config)) : ?>
                                                <!-- v1.24.8: agrupar productos iguales (migración 20261120170000) -->
                                                <div class="cfg-fila"><label><input type="checkbox" name="agrupar_productos_web" value="1" <?php echo ($config['agrupar_productos_web'] ?? true) !== false ? 'checked' : ''; ?>> Juntar productos iguales en una sola fila</label><?php cfg_info("Marcada: si agregas dos pizzas iguales, quedan en una fila con cantidad 2.\nSin marcar: cada pizza va en su propia fila, para ponerle a cada una su propio mensaje (ej. \"sin cebolla\")."); ?></div>
                                                <?php endif; ?>
                                                <?php if (array_key_exists('esperas_anular_todas_web', $config)) :
                                                    $__on = function ($k) use ($config) { return in_array($config[$k] ?? null, array(true, 't', 1, '1'), true); }; ?>
                                                <!-- v1.33.0: anular varias cosas de una vez (migración 20261124120000) -->
                                                <div class="cfg-fila"><label><input type="checkbox" name="esperas_anular_todas_web" value="1" <?php echo $__on('esperas_anular_todas_web') ? 'checked' : ''; ?>> Anular todas las ventas en espera de una vez</label><?php cfg_info("Agrega el botón \"Anular todas\" en Opciones > Ventas en espera.\nSe escribe una sola justificación para todas y queda registrada en cada una (Auditoría de caja).\nSi está marcada la clave para anular una venta en espera, se pide una sola vez."); ?></div>
                                                <div class="cfg-fila"><label><input type="checkbox" name="mesas_anular_varias_web" value="1" <?php echo $__on('mesas_anular_varias_web') ? 'checked' : ''; ?>> Anular varias mesas a la vez</label><?php cfg_info("Agrega el botón \"Anular varias\" en la pestaña Mesas: tocas las mesas con pedido que quieres anular y se anulan todas juntas con un solo motivo.\nLas mesas quedan libres y a cada destino de impresión le sale su comanda de anulación.\nSi está marcada la clave para anular el pedido completo de la mesa, se pide una sola vez."); ?></div>
                                                <?php endif; ?>
                                            </div>
                                        </div>

                                        <?php if (array_key_exists('agregados_extra_web', $config)) :
                                            $__onAg = function ($k) use ($config) { return in_array($config[$k] ?? null, array(true, 't', 1, '1'), true); }; ?>
                                        <!-- v1.35.0: agregados extra con costo y categorías de agregados (migración 20261124140000) -->
                                        <div class="config-card">
                                            <div class="panel-heading">
                                                <h3 class="panel-title"><i class="fa fa-plus-square"></i>Agregados en la Caja</h3>
                                            </div>
                                            <div class="panel-body">
                                                <div class="cfg-fila"><label><input type="checkbox" name="agregados_extra_web" value="1" <?php echo $__onAg('agregados_extra_web') ? 'checked' : ''; ?>> Agregados extra con cobro</label><?php cfg_info("En la Carta, cada producto tiene la casilla \"Permitir agregados extra con cobro\" junto a su máximo de agregados.\nEn esos productos, los agregados hasta el máximo (ej. 2) van sin costo, y se pueden sumar más cobrando el valor adicional de cada agregado.\nSin marcar: el máximo es un tope y no se puede elegir otro."); ?></div>
                                                <?php if (array_key_exists('agregados_max_extras_web', $config)) : ?>
                                                <div class="form-group cfg-numero-ag">
                                                    <label class="cfg-titulo" for="txtMaxExtrasAg">Cuántos extras se pueden sumar <?php cfg_info("Con el máximo del producto lleno (ej. 4), cuántos agregados más puede pedir el cliente, opcionales y con cobro (ej. 1 = el 5.º). Casi siempre 1 o 2.\n0 = sin tope."); ?></label>
                                                    <input type="number" class="form-control" id="txtMaxExtrasAg" name="agregados_max_extras_web" min="0" max="20" value="<?php echo (int)($config['agregados_max_extras_web'] ?? 1); ?>">
                                                </div>
                                                <?php endif; ?>
                                                <div class="cfg-fila"><label><input type="checkbox" name="agregados_categorias_web" value="1" <?php echo $__onAg('agregados_categorias_web') ? 'checked' : ''; ?>> Categorías de agregados</label><?php cfg_info("Los agregados se ordenan por categoría (Proteína, Verdura, Salsas...): en la Caja y en la Carta sale un cuadro de color por categoría, con su nombre.\nLas categorías se crean en Mantención > Categorías de agregados, donde se ponen varios productos de una vez en una categoría."); ?></div>
                                                <?php if (array_key_exists('agregados_max_categoria_web', $config)) : ?>
                                                <div class="form-group cfg-numero-ag">
                                                    <label class="cfg-titulo" for="txtMaxCategoriaAg">Máximo por categoría <?php cfg_info("Tope de agregados que puede elegir el cliente de cada categoría. Ej: máximo del producto 4 y máximo por categoría 2: elige hasta 2 de Proteína, 1 de Verdura y 1 sin categoría (4 en total).\nEs un tope fijo: también el extra con cobro lo respeta. Los sin categoría solo cuentan para el máximo del producto.\n0 = sin límite."); ?></label>
                                                    <input type="number" class="form-control" id="txtMaxCategoriaAg" name="agregados_max_categoria_web" min="0" max="20" value="<?php echo (int)($config['agregados_max_categoria_web'] ?? 0); ?>">
                                                </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <?php endif; ?>

                                        <!-- v1.93.0: "Un usuario en un solo equipo" ya no es opción (siempre activa); sus sesiones abiertas están en Usuarios -->
                                        <?php if (array_key_exists('sushi_por_pieza_web', $config)) :
                                            $__sushi = function ($k) use ($config) { return in_array($config[$k] ?? null, array(true, 't', 1, '1'), true); }; ?>
                                        <!-- v1.32.0: promos de sushi (migración 20261123110000) -->
                                        <div class="config-card">
                                            <div class="panel-heading">
                                                <h3 class="panel-title"><i class="fa fa-th"></i>Promos de sushi</h3>
                                            </div>
                                            <div class="panel-body">
                                                <?php if (array_key_exists('promos_sushi_web', $config)) : ?>
                                                <!-- v1.36.0: botón Promos Sushi en la Carta (las promos normales salen siempre) -->
                                                <div class="cfg-fila"><label><input type="checkbox" name="promos_sushi_web" value="1" <?php echo $__sushi('promos_sushi_web') ? 'checked' : ''; ?>> Usar promos de sushi por roll</label><?php cfg_info("Marcada: en la Carta sale el botón \"Promos Sushi\" para armar promos de sushi por roll.\nSin marcar: ese botón no sale. Las promos normales (botón \"Promos\", ej. Completo + Bebida a un precio) salen siempre."); ?></div>
                                                <?php endif; ?>
                                                <div class="cfg-fila"><label><input type="checkbox" name="sushi_por_pieza_web" value="1" <?php echo $__sushi('sushi_por_pieza_web') ? 'checked' : ''; ?>> Armar promos por pieza</label><?php cfg_info("Además de las promos por roll, permite crear promos por pieza (ej. 30 piezas repartidas como el cliente quiera).
Pocos locales lo usan.
Apagada: en Carta > Promos Sushi solo se crean promos por roll. Las promos por pieza que ya existen se siguen vendiendo."); ?></div>
                                                <div class="cfg-fila"><label><input type="checkbox" name="sushi_bases_web" value="1" <?php echo $__sushi('sushi_bases_web') ? 'checked' : ''; ?>> Preguntar la base (arroz, etc.)</label><?php cfg_info("Marcada: en la promo se pueden agregar bases y en la Caja se pregunta la base de cada roll.
Sin marcar: no se pregunta la base (las bases que ya tengan las promos no se ofrecen)."); ?></div>
                                                <div class="cfg-fila"><label><input type="checkbox" name="sushi_salsas_web" value="1" <?php echo $__sushi('sushi_salsas_web') ? 'checked' : ''; ?>> Salsas aparte de los extras</label><?php cfg_info("Marcada: la promo tiene una sección de Salsas (soya, teriyaki…) separada de los Extras, cada una con su propio máximo.
Sin marcar: solo Extras.
En la Caja las salsas y los extras siempre son opcionales."); ?></div>
                                            </div>
                                        </div>
                                        <?php endif; ?>

                                        <div class="config-card">
                                            <div class="panel-heading">
                                                <h3 class="panel-title"><i class="fa fa-percent"></i>Descuentos</h3>
                                            </div>
                                            <div class="panel-body">
                                                <div class="form-group">
                                                    <label class="cfg-titulo">Descuento máximo (%) <?php cfg_info("El porcentaje más alto de descuento que se puede dar en una venta en la Caja (venta directa, mesas y delivery).\nEj: 10 = hasta un 10%.\n0 = no se permite ningún descuento.\n100 = sin límite."); ?></label>
                                                    <input type="number" step="0.01" class="form-control" name="por_maximodescuento" min="0" max="100" placeholder="100 = sin límite" value="<?php echo $config['por_maximodescuento'] ?? ''; ?>">
                                                </div>
                                                <div class="cfg-fila"><label><input type="checkbox" name="requiere_cliente_descuento" value="1" <?php echo ($config['requiere_cliente_descuento'] ?? false) ? 'checked' : ''; ?>> Descuento solo con cliente</label><?php cfg_info("Para hacer un descuento hay que elegir un cliente con nombre (no \"Público general\"), así queda registrado a quién se le hizo."); ?></div>
                                            </div>
                                        </div>

                                        <div class="config-card">
                                            <div class="panel-heading">
                                                <h3 class="panel-title"><i class="fa fa-cutlery"></i>Otros del restaurante</h3>
                                            </div>
                                            <div class="panel-body">
                                                <?php if (array_key_exists('usar_comision_web', $config)) : ?>
                                                <!-- v1.24.1: comisión opcional en el precio de los productos (Productos y Lista de Precios); v1.38.1: en General (antes estaba escondida en Valores por defecto) -->
                                                <div class="cfg-fila"><label><input type="checkbox" name="usar_comision_web" value="1" <?php echo in_array($config['usar_comision_web'] ?? null, array(true, 't', 1, '1'), true) ? 'checked' : ''; /* v1.38.1: la base la entrega como 't' (antes salía siempre desmarcada) */ ?>> Recuadro de comisión en los precios</label><?php cfg_info("Marcada: al grabar el precio de un producto (Carta y Lista de precios) aparece el recuadro de comisión.\nSin marcar: el recuadro no aparece y la comisión queda en 0."); ?></div>
                                                <?php endif; ?>
                                                <div class="form-group">
                                                    <label class="cfg-titulo">Mesa de venta directa <?php cfg_info("Número de la mesa \"técnica\" que el sistema usa por dentro para la venta directa. No aparece en la lista de mesas de la Caja.\nEs obligatoria: sin una mesa que exista, la Caja no deja hacer ventas directas.\nNo la cambies si no sabes cuál es."); ?></label>
                                                    <input type="text" class="form-control" name="id_mesa_venta_directa" value="<?php echo $config['id_mesa_venta_directa'] ?? ''; ?>">
                                                </div>
                                                <div class="form-group">
                                                    <label class="cfg-titulo">Impresora de la caja <?php cfg_info("Ahí salen las boletas, facturas, comprobantes (anulación, pago de créditos), el cierre y el informe X.\nAhí también va conectada la gaveta de dinero.\nSe imprime directo por el agente de impresión del computador de la caja."); ?></label>
                                                    <?php $impCierre = trim((string)($config['nombre_impresora_cierre'] ?? '')); ?>
                                                    <select class="form-control" name="nombre_impresora_cierre">
                                                        <!-- v1.25.2: sin "LA DE LA CAJA" (era la impresora que deja el POS de escritorio, que la web no deja
                                                             elegir y a veces no existe): la caja usa siempre la que se elige aquí -->
                                                        <?php if ($impCierre === '') : ?><option value="" selected disabled>-- Elige la impresora --</option><?php endif; ?>
                                                        <?php foreach ($opciones['dimpresion'] as $nomImp) : ?>
                                                            <option value="<?php echo htmlspecialchars($nomImp, ENT_QUOTES, 'UTF-8'); ?>" <?php echo strcasecmp($nomImp, $impCierre) === 0 ? 'selected' : ''; ?>><?php echo htmlspecialchars($nomImp, ENT_QUOTES, 'UTF-8'); ?></option>
                                                        <?php endforeach; ?>
                                                        <?php if ($impCierre !== '' && !in_array(strtoupper($impCierre), array_map('strtoupper', $opciones['dimpresion']), true)) : ?>
                                                            <option value="<?php echo htmlspecialchars($impCierre, ENT_QUOTES, 'UTF-8'); ?>" selected><?php echo htmlspecialchars($impCierre, ENT_QUOTES, 'UTF-8'); ?> (no existe)</option>
                                                        <?php endif; ?>
                                                    </select>
                                                    <!-- v1.21.0: probar la gaveta de dinero (va conectada a la impresora) sin ir a la Caja -->
                                                    <div class="cfg-fila cfg-boton"><button type="button" class="btn btn-orange" id="btnProbarGaveta"><i class="fa fa-inbox"></i> Probar gaveta</button><?php cfg_info("Abre la gaveta de dinero conectada a la impresora de arriba, para ver que funciona.\nHazlo desde el computador de la caja, con el agente de impresión abierto."); ?></div>
                                                    <?php if (array_key_exists('abrir_gaveta_solo_por_pago_efectivo', $config)) : ?>
                                                    <!-- v1.24.18: la gaveta se abre sola al cobrar. Columna del POS de escritorio: vacía = activa -->
                                                    <div class="cfg-fila"><label><input type="checkbox" name="abrir_gaveta_solo_por_pago_efectivo" value="1" <?php echo ($config['abrir_gaveta_solo_por_pago_efectivo'] === null || in_array($config['abrir_gaveta_solo_por_pago_efectivo'], array(true, 't', 1, '1'), true)) ? 'checked' : ''; ?>> Abrir la gaveta solo con pagos en efectivo</label><?php cfg_info("La gaveta se abre sola al cobrar.\nMarcada: solo si parte del pago es en efectivo.\nSin marcar: en todos los cobros (también tarjeta, transferencia…)."); ?></div>
                                                    <?php endif; ?>
                                                </div>
                                                <!-- 18-11-2026: se quitaron "Imprimir documentos en el equipo de la caja" y "con el diseño de la página":
                                                     todos los locales imprimen por el agente (impresionWeb.exe) y como imagen, siempre encendidas -->
                                                <?php if (array_key_exists('imprimir_numero_atencion_web', $config)) : ?>
                                                <div class="cfg-fila"><label><input type="checkbox" name="imprimir_numero_atencion_web" value="1" <?php echo in_array($config['imprimir_numero_atencion_web'] ?? null, array(true, 't', 1, '1'), true) ? 'checked' : ''; ?>> Imprimir número de atención</label><?php cfg_info("Muestra Atención 1, Atención 2, etc. en boletas, comprobantes y comandas de venta directa y del tótem.
Desmarcada, el número queda oculto en las impresiones. También se aplica al volver a imprimir ventas anteriores."); ?></div>
                                                <?php endif; ?>
                                                <?php if (array_key_exists('impresion_texto_web', $config)) : ?>
                                                <!-- v1.40.0 (pedido del usuario): para el local que reclame que imprime lento -->
                                                <div class="cfg-fila"><label><input type="checkbox" name="impresion_texto_web" value="1" <?php echo in_array($config['impresion_texto_web'] ?? null, array(true, 't', 1, '1'), true) ? 'checked' : ''; ?>> Imprimir en modo texto (más rápido)</label><?php cfg_info("Sin marcar (lo normal): boletas, precuentas y comandas salen como imagen, con el diseño de la página (letra grande, recuadros).\nMarcada: salen en texto, directo al agente de impresión. Es más rápido, pero con letra normal o alta (sin letra grande ni recuadros).\nÚsala solo si el local reclama que imprime lento."); ?></div>
                                                <?php endif; ?>
                                                <?php if (array_key_exists('comanda_dibujada_web', $config)) : ?>
                                                <!-- v1.60.0 (pedido del usuario): comandas en texto parecidas a la de imagen, con el servicio de impresión 3.0; v1.60.1: también boletas, facturas y comprobantes -->
                                                <div class="cfg-fila" style="margin-left:22px"><label><input type="checkbox" name="comanda_dibujada_web" value="1" <?php echo in_array($config['comanda_dibujada_web'] ?? null, array(true, 't', 1, '1'), true) ? 'checked' : ''; ?>> Letra dibujada en comandas y documentos</label><?php cfg_info("Solo cuenta con \"Imprimir en modo texto\" marcada.\nMarcada: lo grande sale con letra de verdad (con acentos), parecido a la impresión como imagen.\n- Comandas: destino, mesa, productos, notas y agregados.\n- Boletas, facturas y comprobantes: nombre del local, documento y número, TOTAL.\n- Precuenta: nombre del local, mesa y TOTAL. Los montos siguen alineados como siempre y el timbre no cambia.\nNecesita el servicio de impresión 3.0 (impresionWeb.exe) en cada equipo que imprime: con el anterior esas líneas no salen.\nSin marcar: el modo texto de siempre."); ?></div>
                                                <?php endif; ?>
                                                <?php if (array_key_exists('imprimir_comandas_app', $config)) : ?>
                                                <!-- 14-11-2026: comandas de la app de garzones impresas por la Caja web (solo locales sin POS de escritorio) -->
                                                <div class="cfg-fila"><label><input type="checkbox" name="imprimir_comandas_app" value="1" <?php echo ($config['imprimir_comandas_app'] ?? null) === true || ($config['imprimir_comandas_app'] ?? null) === 't' ? 'checked' : ''; ?>> Imprimir las comandas de la app de garzones</label><?php cfg_info("La Caja web imprime los pedidos que llegan desde la app de garzones, cada producto en su destino de impresión (cocina, barra…).\nTambién las precuentas que se piden desde la app: salen en la impresora de la precuenta de la Caja, con su mismo diseño.\nBasta con que haya una caja abierta (de cualquier usuario): se imprimen cada 3 segundos mientras alguien tenga la web abierta en cualquier pantalla, por el programa de impresión de ese equipo (como la Caja). Sin nadie conectado, solo si el local tiene un agente conectado a la cola y en el servidor corre la tarea automática (php index.php Caja trabajarApp, cada minuto).\nCon la caja cerrada quedan esperando y salen al abrirla.\nMárcala solo si el local NO usa el POS de escritorio: si no, cada comanda y precuenta sale dos veces."); ?></div>
                                                <?php endif; ?>
                                                <?php if (array_key_exists('imprimir_comandas_app_forzar', $config)) : ?>
                                                <!-- 16-11-2026: celulares que mandan el pedido con "imprimir": 0 (la API2 lo graba como ya impreso) -->
                                                <div class="cfg-fila" style="margin-left:22px"><label><input type="checkbox" name="imprimir_comandas_app_forzar" value="1" <?php echo ($config['imprimir_comandas_app_forzar'] ?? null) === true || ($config['imprimir_comandas_app_forzar'] ?? null) === 't' ? 'checked' : ''; ?>> También los pedidos marcados sin imprimir</label><?php cfg_info("La app de garzones (también la versión 3.0) manda los pedidos diciendo que no se imprima: sin esta casilla esas comandas no salen.\nMarcada: igual se imprimen.\nOjo: si algún celular imprime él mismo por Bluetooth, esos pedidos saldrían dos veces."); ?></div>
                                                <?php endif; ?>
                                                <div class="cfg-fila"><label><input type="checkbox" name="imprimir_comprobante_anulacion" value="1" <?php echo ($config['imprimir_comprobante_anulacion'] ?? false) ? 'checked' : ''; ?>> Imprimir comprobante al anular</label><?php cfg_info("Al anular una venta en la Caja, sale un comprobante con el documento, el monto, quién la anuló y el motivo."); ?></div>
                                            </div>
                                        </div>

                                        <!-- 19-11-2026: usuario y clave de la API del programa de pago (máquinas POS de Mantención > Pago electrónico) -->
                                        <?php if (array_key_exists('pago_electronico_usuario_api', $config)) : ?>
                                        <div class="config-card">
                                            <div class="panel-heading">
                                                <h3 class="panel-title"><i class="fa fa-credit-card"></i>Pago electrónico <?php cfg_info("Usuario y clave del programa de pago de las cajas. Van en cada cobro a la máquina POS (menú Pago electrónico)."); ?></h3>
                                            </div>
                                            <div class="panel-body">
                                                <div class="form-group">
                                                    <label class="cfg-titulo">Usuario API <?php cfg_info("El usuario que te entregó el proveedor del programa de pago."); ?></label>
                                                    <input type="text" class="form-control" name="pago_electronico_usuario_api" maxlength="60" autocomplete="off" placeholder="DATAMAULE"
                                                        value="<?php echo htmlspecialchars((string)($config['pago_electronico_usuario_api'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                                                </div>
                                                <div class="form-group" style="margin-bottom:0">
                                                    <label class="cfg-titulo">Clave API <?php cfg_info("La clave del programa de pago. Por seguridad no se muestra: vacía = se mantiene la guardada."); ?></label>
                                                    <input type="password" class="form-control" name="pago_electronico_clave_api" maxlength="200" autocomplete="new-password"
                                                        placeholder="<?php echo !empty($pago_electronico_tiene_clave) ? '•••••• (guardada; vacía = se mantiene)' : ''; ?>">
                                                </div>
                                            </div>
                                        </div>
                                        <?php endif; ?>

                                    </div>
                                </section>

                                <section class="cfg-seccion">
                                    <div class="cfg-seccion-titulo"><i class="fa fa-cutlery"></i><div><b>Mesas, cocina y garzones</b><small>Pantalla de cocina, reservas, garzones y propinas</small></div></div>
                                    <div class="config-grid">
                                        <?php if (array_key_exists('usar_cocina_web', $config)) :
                                            $__activa = function ($k) use ($config) { return in_array($config[$k] ?? null, array(true, 't', 1, '1'), true); }; ?>
                                        <!-- v1.29.0: pantalla de cocina y reservas (migración 20261121140000) -->
                                        <div class="config-card">
                                            <div class="panel-heading">
                                                <h3 class="panel-title"><i class="fa fa-fire"></i>Cocina y reservas</h3>
                                            </div>
                                            <div class="panel-body">
                                                <div class="cfg-fila"><label><input type="checkbox" name="usar_cocina_web" value="1" <?php echo $__activa('usar_cocina_web') ? 'checked' : ''; ?>> Usar la pantalla de cocina</label><?php cfg_info("Para una tablet o monitor en la cocina: las comandas se ven en pantalla, el cocinero las toma (\"Siendo preparado por…\") y las marca listas.\nLas comandas en papel siguen saliendo igual.\nQuién la ve: gerencia siempre; los demás roles, si se les da \"Cocina\" en Privilegios de Usuario."); ?></div>
                                                <div class="cfg-fila"><label><input type="checkbox" name="usar_reservas_web" value="1" <?php echo $__activa('usar_reservas_web') ? 'checked' : ''; ?>> Usar reservas de mesas</label><?php cfg_info("Agrega el menú Reservas para anotar quién viene, a qué hora, cuántas personas y en qué mesa.\nQuién la ve: gerencia siempre; los demás roles, si se les da \"Reservas\" en Privilegios de Usuario."); ?></div>
                                                <?php if (array_key_exists('usar_integraciones_web', $config)) : ?>
                                                <!-- v1.65.0 (pedido del usuario): tótem y monitor de cocina, desarrollados aparte (migración 20261205140000) -->
                                                <div class="cfg-fila"><label><input type="checkbox" name="usar_integraciones_web" value="1" <?php echo $__activa('usar_integraciones_web') ? 'checked' : ''; ?>> Usar tótem de autoatención</label><?php cfg_info("Habilita Integraciones, la Auditoría del Tótem y la pestaña Tótem de la Caja cuando hay un equipo activo.\nPara ocultarlas, apaga primero la venta y desvincula los equipos en Herramientas > Integraciones.\nEl acceso a Integraciones y a Auditoría se asigna en Privilegios de Usuario."); ?></div>
                                                <?php endif; ?>
                                                <?php if (array_key_exists('usar_monitor_cocina_web', $config)) : ?>
                                                <div class="cfg-fila"><label><input type="checkbox" name="usar_monitor_cocina_web" value="1" <?php echo $__activa('usar_monitor_cocina_web') ? 'checked' : ''; ?>> Usar monitor de cocina (KDS)</label><?php cfg_info("Habilita Monitor de cocina, Comandas a cocina y el seguimiento en Caja cuando el monitor está vinculado.\nPara ocultarlos, cambia a Papel los destinos que envían al monitor, incluidas las impresoras por sucursal, y desvincula el monitor.\nLa pantalla Cocina del menú tiene su propia casilla."); ?></div>
                                                <?php endif; ?>
                                                <?php if (array_key_exists('cocina_horas_web', $config)) : ?>
                                                <!-- v1.112.0 (pedido del usuario): cuánto tiempo se ven las comandas en la pantalla de cocina -->
                                                <div class="form-group">
                                                    <label class="cfg-titulo" for="cocinaHoras">Mostrar comandas en cocina (horas) <?php cfg_info("La pantalla Cocina muestra lo enviado en estas últimas horas que todavía no está Listo.
Pasado ese tiempo la comanda sale sola, aunque nadie la marque.
También salen solas: una mesa al pagarse y una venta directa anulada por completo con nota de crédito.
Entre 1 y 24. Por defecto 1."); ?></label>
                                                    <input type="number" min="1" max="24" step="1" class="form-control" id="cocinaHoras" name="cocina_horas_web" value="<?php echo max(1, min(24, (int)($config['cocina_horas_web'] ?? 1) ?: 1)); ?>">
                                                </div>
                                                <?php endif; ?>
                                                <div class="form-group">
                                                    <label class="cfg-titulo" for="minBloqueoReserva">Bloquear la mesa reservada (minutos antes) <?php cfg_info("Desde esos minutos antes de la hora de la reserva, la mesa sale \"Reservada\" en la Caja y no acepta pedidos.\nSe desbloquea al marcar que el cliente llegó (tocando la mesa en la Caja), que no vino o que se canceló, o cuando pasa 1 hora de la hora reservada.\n0 = no bloquear."); ?></label>
                                                    <input type="number" min="0" max="720" step="5" class="form-control" id="minBloqueoReserva" name="minutos_bloqueo_reserva_web" value="<?php echo (int)($config['minutos_bloqueo_reserva_web'] ?? 60); ?>">
                                                </div>
                                            </div>
                                        </div>
                                        <?php endif; ?>

                                        <?php if (array_key_exists('usar_garzones_web', $config)) :
                                            $__gz = function ($k, $porDefecto) use ($config) { $v = $config[$k] ?? null; return $v === null ? $porDefecto : in_array($v, array(true, 't', 1, '1'), true); }; ?>
                                        <!-- v1.77.0: módulo de garzones (migración 20261215100000, controllers/Garzon.php) -->
                                        <div class="config-card" id="cardGarzones">
                                            <div class="panel-heading">
                                                <h3 class="panel-title"><i class="fa fa-users"></i>Garzones</h3>
                                            </div>
                                            <div class="panel-body">
                                                <div class="cfg-fila"><label><input type="checkbox" name="usar_garzones_web" value="1" <?php echo $__gz('usar_garzones_web', false) ? 'checked' : ''; ?>> Usar el módulo de garzones</label><?php cfg_info("Un equipo del local (tablet o celular) queda solo para los garzones: muestra una pantalla para entrar con un PIN de 4 números y después solo las mesas para tomar pedidos.\nEl garzón puede enviar pedidos, agregar o anular productos y sacar la precuenta. No puede cobrar.\nEl PIN de cada garzón se crea en Mesas > Garzones.\nApagado: los equipos de garzones muestran un aviso y nadie entra con PIN."); ?></div>
                                                <div class="cfg-fila"><label><input type="checkbox" name="garzon_volver_pin_web" value="1" <?php echo $__gz('garzon_volver_pin_web', true) ? 'checked' : ''; ?>> Volver al PIN después de enviar el pedido</label><?php cfg_info("Marcada: apenas el garzón envía el pedido, el equipo vuelve a la pantalla del PIN. Así el siguiente garzón no usa la sesión del anterior.\nSin marcar: el garzón sigue dentro hasta que presiona Salir."); ?></div>
                                                <div class="form-group gz-equipos">
                                                    <label class="cfg-titulo">Equipos de garzones <?php cfg_info("Para dejar un equipo solo para garzones: entra en ese equipo con tu correo y clave, abre esta pantalla y presiona \"Usar este equipo para garzones\".\nTu sesión se cierra y el equipo queda mostrando la pantalla del PIN.\nDesactivar: el equipo vuelve al ingreso normal con correo y clave.\nEn el mismo equipo (sin botón a la vista): mantén presionado 3 segundos el ícono del restaurante en la pantalla del PIN y escribe la clave de administrador."); ?></label>
                                                    <div id="gzEquipos" class="gz-lista"><span class="text-muted">Cargando…</span></div>
                                                    <div class="gz-vincular">
                                                        <input type="text" class="form-control" id="gzNombre" maxlength="60" placeholder="Nombre del equipo (ej. Tablet salón)" aria-label="Nombre del equipo">
                                                        <select class="form-control" id="gzSucursal" aria-label="Sucursal del equipo" style="display:none"></select>
                                                        <button type="button" class="btn btn-primary" id="btnVincularGarzon"><i class="fa fa-tablet"></i> Usar este equipo para garzones</button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <style>
                                            .gz-lista { display: flex; flex-direction: column; gap: 6px; margin-bottom: 10px; }
                                            .gz-equipo { display: flex; align-items: center; justify-content: space-between; gap: 8px; border: 1px solid #e3e3e3; border-radius: 8px; padding: 8px 10px; }
                                            .gz-equipo small { display: block; color: #000; opacity: .75; }
                                            .gz-vincular { display: flex; flex-wrap: wrap; gap: 8px; }
                                            .gz-vincular .form-control { flex: 1 1 180px; width: auto; }
                                        </style>
                                        <?php endif; ?>

                                        <div class="config-card">
                                            <div class="panel-heading">
                                                <h3 class="panel-title"><i class="fa fa-money"></i>Propinas</h3>
                                            </div>
                                            <div class="panel-body">
                                                <?php /* v1.23.0: Usar propina (apagada = no sale en nada) y Propina en mesas (migración 20261120140000) */ ?>
                                                <?php $conColPropina = array_key_exists('usar_propina_web', $config); ?>
                                                <?php if ($conColPropina) : ?>
                                                <div class="cfg-fila"><label><input type="checkbox" name="usar_propina_web" id="chkUsarPropina" value="1" <?php echo ($config['usar_propina_web'] ?? true) !== false ? 'checked' : ''; ?>> <b>Usar propina</b></label><?php cfg_info("Desmárcala si el local no trabaja con propina: no se pregunta al cobrar ni sale en la precuenta ni en ningún documento."); ?></div>
                                                <div id="opcionesPropina" style="margin-left:22px">
                                                <div class="cfg-fila"><label><input type="checkbox" name="propina_mesas_web" value="1" <?php echo ($config['propina_mesas_web'] ?? true) !== false ? 'checked' : ''; ?>> Propina en mesas</label><?php cfg_info("Al cobrar una mesa, la Caja propone la propina (el cajero la puede cambiar o quitar)."); ?></div>
                                                <?php endif; ?>
                                                <div class="cfg-fila"><label><input type="checkbox" name="calcular_valor_propina" value="1" <?php echo ($config['calcular_valor_propina'] ?? false) ? 'checked' : ''; ?>> Propina sugerida en la precuenta</label><?php cfg_info("La precuenta que se entrega en la mesa muestra el valor de la propina sugerida y el total con propina."); ?></div>
                                                <div class="cfg-fila"><label><input type="checkbox" name="propina_en_venta_directa" value="1" <?php echo ($config['propina_en_venta_directa'] ?? false) ? 'checked' : ''; ?>> Propina en venta directa</label><?php cfg_info("Al cobrar una venta directa (sin mesa), la Caja también pregunta por la propina."); ?></div>
                                                <?php /* v1.85.0: propinas con tarjeta pagadas desde la caja (migración 20261218100000) */ if (array_key_exists('propinas_tarjeta_desde_caja', $config)) : ?>
                                                <div class="cfg-fila"><label><input type="checkbox" name="propinas_tarjeta_desde_caja" value="1" <?php echo ($config['propinas_tarjeta_desde_caja'] ?? true) !== false ? 'checked' : ''; ?>> Las propinas con tarjeta se pagan en efectivo desde la caja</label><?php cfg_info("Marcada: al cerrar, todas las propinas (también las pagadas con tarjeta) se descuentan del efectivo, porque se entregan a los garzones desde la caja. Desmárcala si el local paga las propinas de tarjeta por otro lado (transferencia, a fin de mes): del efectivo solo se descuentan las propinas pagadas en efectivo, y así los retiros y el cuadre no salen negativos. Los cierres ya hechos no cambian."); ?></div>
                                                <?php endif; ?>
                                                <?php if ($conColPropina) : ?>
                                                </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>

                                    </div>
                                </section>

                                <section class="cfg-seccion">
                                    <div class="cfg-seccion-titulo"><i class="fa fa-lock"></i><div><b>Cierre, claves y usuarios</b><small>Qué sale en el cierre, cuándo se pide clave y de dónde sale el rol</small></div></div>
                                    <div class="config-grid">
                                        <div class="config-card">
                                            <div class="panel-heading">
                                                <h3 class="panel-title"><i class="fa fa-print"></i>Cierre de caja</h3>
                                            </div>
                                            <div class="panel-body">
                                                <div class="cfg-subtitulo">Qué sale en el cierre impreso <?php cfg_info("Las secciones que lleva el informe de cierre de caja."); ?></div>
                                                <label><input type="checkbox" name="ver_ingresos_egresos_cierre_caja" value="1" <?php echo ($config['ver_ingresos_egresos_cierre_caja'] ?? true) ? 'checked' : ''; ?>> Ingresos y egresos de dinero</label>
                                                <label><input type="checkbox" name="ver_creditos_a_clientes_cierre_caja" value="1" <?php echo ($config['ver_creditos_a_clientes_cierre_caja'] ?? true) ? 'checked' : ''; ?>> Créditos a clientes</label>
                                                <label><input type="checkbox" name="ver_cortesias_cierre_caja" value="1" <?php echo ($config['ver_cortesias_cierre_caja'] ?? true) ? 'checked' : ''; ?>> Cortesías</label>
                                                <label><input type="checkbox" name="ver_anulaciones_eliminaciones_cierre_caja" value="1" <?php echo ($config['ver_anulaciones_eliminaciones_cierre_caja'] ?? true) ? 'checked' : ''; ?>> Anulaciones y eliminaciones</label>
                                                <?php if (array_key_exists('ver_ventas_documento_cierre_web', $config)) : // v1.124.0 (migración 20261228100000) ?>
                                                <label><input type="checkbox" name="ver_ventas_documento_cierre_web" value="1" <?php echo ($config['ver_ventas_documento_cierre_web'] ?? true) ? 'checked' : ''; ?>> Ventas por documento</label>
                                                <label><input type="checkbox" name="ver_ventas_familia_cierre_web" value="1" <?php echo ($config['ver_ventas_familia_cierre_web'] ?? true) ? 'checked' : ''; ?>> Ventas por familia</label>
                                                <div class="cfg-fila"><label><input type="checkbox" name="ver_explicacion_diferencia_cierre_web" value="1" <?php echo ($config['ver_explicacion_diferencia_cierre_web'] ?? true) ? 'checked' : ''; ?>> Explicar la diferencia</label><?php cfg_info("Si la caja no cuadra, el cierre (ticket y PDF) explica en palabras simples por qué: cuánto se esperaba, de qué se compone y las causas más probables (por ejemplo, contar sin el fondo, restar los retiros o una venta registrada con otra forma de pago)."); ?></div>
                                                <?php endif; ?>
                                                <hr>
                                                <div class="cfg-fila"><label><input type="checkbox" name="mostrar_recaudacion_cierre_no_efectivo" value="1" <?php echo ($config['mostrar_recaudacion_cierre_no_efectivo'] ?? true) ? 'checked' : ''; ?>> Completar solos los pagos con tarjeta y otros</label><?php cfg_info("Al cerrar, los montos de tarjeta, transferencia y otras formas que no son efectivo vienen escritos con lo que dice el sistema.\nSin marcar: el cajero los escribe él mismo, sumando sus comprobantes (cierre ciego)."); ?></div>
                                                <div class="cfg-fila"><label><input type="checkbox" name="cierre_caja_manual" value="1" <?php echo ($config['cierre_caja_manual'] ?? true) ? 'checked' : ''; ?>> Abrir el informe detallado (PDF) al cerrar</label><?php cfg_info("Al cerrar la caja se abre en otra pestaña el informe completo en PDF, para guardarlo o imprimirlo."); ?></div>
                                                <div class="cfg-fila"><label><input type="checkbox" name="imprimir_cierre_caja_impresora_termica" value="1" <?php echo ($config['imprimir_cierre_caja_impresora_termica'] ?? true) ? 'checked' : ''; ?>> Imprimir el cierre en la impresora de la caja</label><?php cfg_info("Al cerrar, el cierre sale impreso en papel en la impresora de la caja."); ?></div>
                                                <?php if (array_key_exists('cierre_sin_dte_pendiente_web', $config)) : ?>
                                                <div class="cfg-fila"><label><input type="checkbox" name="cierre_sin_dte_pendiente_web" value="1" <?php echo in_array($config['cierre_sin_dte_pendiente_web'] ?? null, array(true, 't', 1, '1'), true) ? 'checked' : ''; ?>> No cerrar la caja con documentos pendientes de envío al SII</label><?php cfg_info("Pendiente de envío: una boleta o factura electrónica que se cobró pero no tomó folio (sin internet, el proveedor no respondió, etc.).\nMarcada: la caja no se cierra hasta reenviarlos (Caja > Ventas > Reenviar).\nSin marcar: la caja se cierra igual, avisando cuántos quedan; después se reenvían desde Opciones > Documentos > Pendientes de envío (un indicador rojo muestra cuántos quedan)."); ?></div>
                                                <?php endif; ?>
                                            </div>
                                        </div>

                                        <div class="config-card">
                                            <div class="panel-heading">
                                                <h3 class="panel-title"><i class="fa fa-key"></i>Clave de administrador</h3>
                                            </div>
                                            <div class="panel-body">
                                                <div class="form-group">
                                                    <label class="cfg-titulo" for="txtclaveAdmin">Clave de administrador <?php cfg_info("La clave que se pide en la Caja para lo que tú decidas proteger (anulaciones, descuentos, cortesías, abrir la gaveta…).\nPor seguridad no se muestra: déjala vacía para mantener la guardada, o escribe otra para cambiarla."); ?></label>
                                                    <!-- 19-11-2026: la clave guardada no se manda a la página; vacía = se mantiene -->
                                                    <input type="password" id="txtclaveAdmin" class="form-control" name="txtclaveAdmin" value="" autocomplete="new-password"
                                                        placeholder="<?php echo !empty($tiene_clave_admin) ? '•••••• (guardada; escribe otra para cambiarla)' : 'Sin clave: escribe una para crearla'; ?>">
                                                </div>
                                                <?php if (!empty($tiene_clave_admin)) : ?>
                                                <div class="cfg-fila"><label><input type="checkbox" name="borrar_clave_admin" value="1"> Quitar la clave guardada</label><?php cfg_info("Borra la clave al grabar. Lo protegido quedará sin clave hasta que crees otra."); ?></div>
                                                <?php endif; ?>
                                                <div class="cfg-fila"><label><input type="checkbox" id="chkMostrarClaveAdmin" onchange="toggleMostrarClaveAdmin()" name="mostrar_clave_admin" value="1" <?php echo ($config['mostrar_clave_admin'] ?? false) ? 'checked' : ''; ?>> Ver lo que escribo</label><?php cfg_info("Muestra la clave que estás escribiendo arriba, para revisar que esté bien."); ?></div>
                                                <?php if (array_key_exists('admin_anular_venta_web', $config)) : ?>
                                                <!-- v1.25.3 (pedido del usuario): la clave se pide por separado en cada tipo de anulación. Marcada: se
                                                     pide a todos, también a un administrador (migración 20261121100000) -->
                                                <div class="cfg-subtitulo">Pedir la clave para anular <?php cfg_info("Marcada: se pide la clave a todos, también a un administrador.\nSin marcar: se anula sin clave."); ?></div>
                                                <?php foreach (array(
                                                    'admin_anular_producto_mesa_web' => 'Un producto de la mesa',
                                                    'admin_anular_pedido_mesa_web' => 'El pedido completo de la mesa',
                                                    'admin_anular_espera_web' => 'Una venta en espera',
                                                    'admin_anular_venta_web' => 'Una venta (boleta, factura o comprobante)',
                                                    'admin_devolucion_web' => 'Una devolución (nota de crédito)',
                                                ) as $campoClave => $textoClave) : ?>
                                                <label style="margin-left:12px"><input type="checkbox" name="<?php echo $campoClave; ?>" value="1" <?php echo in_array($config[$campoClave] ?? false, array(true, 't', 1, '1'), true) ? 'checked' : ''; ?>> <?php echo $textoClave; ?></label>
                                                <?php endforeach; ?>
                                                <div class="cfg-fila"><label><input type="checkbox" name="admin_anulacion_eliminacion" value="1" <?php echo ($config['admin_anulacion_eliminacion'] ?? false) ? 'checked' : ''; ?>> Pedir la clave para anular en el POS de escritorio</label><?php cfg_info("Solo para el programa de escritorio (no la Caja web): pide la clave de administrador al anular o eliminar."); ?></div>
                                                <?php else : ?>
                                                <div class="cfg-fila"><label><input type="checkbox" name="admin_anulacion_eliminacion" value="1" <?php echo ($config['admin_anulacion_eliminacion'] ?? false) ? 'checked' : ''; ?>> Pedir la clave para anular</label><?php cfg_info("Pide la clave de administrador al anular una venta o un producto."); ?></div>
                                                <?php endif; ?>
                                            </div>
                                        </div>

                                        <!-- v1.24.3: se quitó "Máximo de agregados por producto en la Caja": la Caja web ya no tiene límite -->
                                        <div class="config-card">
                                            <div class="panel-heading">
                                                <h3 class="panel-title"><i class="fa fa-shield"></i>Pedir clave de administrador para</h3>
                                            </div>
                                            <div class="panel-body">
                                                <div class="cfg-fila"><label><input type="checkbox" name="requerir_usuario_admin_credito" value="1" <?php echo ($config['requerir_usuario_admin_credito'] ?? false) ? 'checked' : ''; ?>> Ventas a crédito</label><?php cfg_info("Para vender fiado (a crédito a un cliente), la Caja pide la clave de un administrador."); ?></div>
                                                <div class="cfg-fila"><label><input type="checkbox" name="requerir_usuario_admin_cortesia" value="1" <?php echo ($config['requerir_usuario_admin_cortesia'] ?? false) ? 'checked' : ''; ?>> Cortesías</label><?php cfg_info("Para regalar una venta (cortesía, sin cobro), la Caja pide la clave de un administrador."); ?></div>
                                                <div class="cfg-fila"><label><input type="checkbox" name="requerir_usuario_admin_descuento" value="1" <?php echo ($config['requerir_usuario_admin_descuento'] ?? false) ? 'checked' : ''; ?>> Descuentos</label><?php cfg_info("Para hacer un descuento en la Caja, se pide la clave de un administrador."); ?></div>
                                                <div class="cfg-fila"><label><input type="checkbox" name="boton_apertura_caja_solo_admin" value="1" <?php echo ($config['boton_apertura_caja_solo_admin'] ?? false) ? 'checked' : ''; ?>> Abrir la gaveta a mano</label><?php cfg_info("Para abrir la gaveta con el botón de la Caja (sin una venta), se pide la clave de un administrador.\nAl cobrar se sigue abriendo sola."); ?></div>
                                            </div>
                                        </div>

                                        <!-- v1.115.0: de dónde sale el rol de cada usuario (migración 20261225100000) -->
                                        <?php if (array_key_exists('rol_intranet_web', $config)) : ?>
                                        <div class="config-card">
                                            <div class="panel-heading">
                                                <h3 class="panel-title"><i class="fa fa-users"></i>Usuarios y permisos</h3>
                                            </div>
                                            <div class="panel-body">
                                                <div class="cfg-fila"><label><input type="checkbox" name="rol_intranet_web" value="1" <?php echo ($config['rol_intranet_web'] ?? false) ? 'checked' : ''; ?>> Permisos según el rol de la intranet</label><?php cfg_info("Encendido: cada usuario trabaja con el rol que tiene en la intranet (1 Gerencia, 2 Administración, 3 Cajero, 4 Garzón: los mismos números de la tabla de roles) y con los permisos de ese rol en Privilegios.\nApagado: con el rol del usuario de esta base al que la intranet lo asocia, como el POS.\nLas bases nuevas parten encendidas; las que ya vendían en la web, apagadas.\nEl cambio se aplica la próxima vez que cada usuario entre."); ?></div>
                                            </div>
                                        </div>
                                        <?php endif; ?>

                                    </div>
                                </section>

                                <!-- v1.118.0 (pedido del usuario: "no borrar, sino ocultar"): Delivery e Informes por correo quedan ocultos. Siguen en el
                                     formulario (hidden), así al grabar se guarda lo que ya tenían y no se apaga nada (losAcacios usa los informes).
                                     Para que vuelvan a verse, quitar el atributo hidden. -->
                                <div class="cfg-oculto" hidden>
                                        <?php if (array_key_exists('delivery_habilitado', $config)) : ?>
                                        <!-- 18-11-2026: Delivery en la Caja (migración 20261118100000; sin ella la tarjeta no aparece) -->
                                        <div class="config-card">
                                            <div class="panel-heading">
                                                <h3 class="panel-title"><i class="fa fa-motorcycle"></i>Delivery</h3>
                                            </div>
                                            <div class="panel-body">
                                                <div class="cfg-fila"><label><input type="checkbox" name="delivery_habilitado" value="1" <?php echo ($config['delivery_habilitado'] ?? null) === true || ($config['delivery_habilitado'] ?? null) === 't' ? 'checked' : ''; ?>> Usar delivery en la Caja</label><?php cfg_info("Agrega a la Caja la pestaña Delivery (aparte de Venta directa y Mesas), con los datos de entrega del cliente.\nSe puede cobrar al tiro o al entregar."); ?></div>
                                                <div class="form-group">
                                                    <label class="cfg-titulo">Costo de envío <?php cfg_info("Lo que se cobra por el envío en cada delivery (el mismo valor para todos).\n0 = no se cobra envío."); ?></label>
                                                    <input type="number" min="0" step="1" class="form-control" name="delivery_costo_envio" value="<?php echo (int)($config['delivery_costo_envio'] ?? 0); ?>">
                                                </div>
                                                <div class="form-group">
                                                    <label class="cfg-titulo">Producto del envío <?php cfg_info("El SII pide que todo lo cobrado sea una línea del documento.\nCrea un producto (ej. \"DESPACHO\"), elígelo aquí y el envío se suma solo a cada delivery con el costo de arriba.\nSin producto, no se cobra envío."); ?></label>
                                                    <select class="form-control" name="delivery_id_producto_envio">
<?php cfg_opciones($opciones['producto'] ?? array(), $config['delivery_id_producto_envio'] ?? 0, 'SIN ENVÍO'); ?>
                                                    </select>
                                                </div>
                                            </div>
                                        </div>
                                        <?php endif; ?>

                                        <div class="config-card">
                                            <div class="panel-heading">
                                                <h3 class="panel-title"><i class="fa fa-envelope-o"></i>Informes por correo</h3>
                                            </div>
                                            <div class="panel-body">
                                                <div class="cfg-fila"><label><input type="checkbox" name="usar_correo_electronico" value="1" <?php echo ($config['usar_correo_electronico'] ?? false) ? 'checked' : ''; ?>> Enviar el cierre de caja por correo</label><?php cfg_info("Al cerrar la caja, el informe del cierre llega a los correos de abajo."); ?></div>
                                                <div class="form-group">
                                                    <label class="cfg-titulo" for="txtCorreosInforme">Correos que reciben los informes <?php cfg_info("Uno o varios correos, separados por coma.\nEj: dueno@correo.com, contador@correo.com"); ?></label>
                                                    <input type="email" multiple class="form-control" name="correo_electronico" id="txtCorreosInforme" placeholder="ejemplo@correo.com, otro@correo.com" title="Uno o varios correos separados por coma" value="<?php echo htmlspecialchars((string)($config['correo_electronico'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                                                </div>
                                                <div class="cfg-fila"><label><input type="checkbox" name="informar_anulaciones_mail" value="1" <?php echo ($config['informar_anulaciones_mail'] ?? false) ? 'checked' : ''; ?>> Avisar por correo cada anulación</label><?php cfg_info("Cada vez que se anula una venta, llega un correo con el documento, el monto, la fecha, quién la anuló y el motivo."); ?></div>
                                                <div class="cfg-fila cfg-boton"><button type="button" class="btn btn-orange" id="btnProbarCorreo">Probar envío</button><?php cfg_info("Manda un correo de prueba a los correos de arriba, para comprobar que llegan."); ?></div>
                                                <?php if (!empty($es_datamaule) && array_key_exists('servidor_correo', $config)) :
                                                    $__h = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }; ?>
                                                <!-- v1.65.4: servidor de correo de la empresa (las mismas columnas del POS). Solo el usuario DATAMAULE. La clave
                                                     no se muestra nunca: vacía = se mantiene la guardada. Si esta cuenta falla, se prueba la del servidor web
                                                     (MIPDV_SMTP_* del .env.php), ver libraries/Correo_resto.php -->
                                                <div class="cfg-sub" style="margin-top:14px;padding-top:12px;border-top:1px solid var(--t-borde, #EADFD2)">
                                                    <label class="cfg-titulo"><i class="fa fa-server"></i> Servidor de correo (solo DATAMAULE) <?php cfg_info("La cuenta con que salen los informes (la misma que usa el POS de escritorio).\nServidor: ej. mail.datamaule.cl. Puerto: 587 (normal) o 465 con SSL.\nClave: déjala vacía para no cambiarla; no se muestra nunca.\nSi esta cuenta falla, el sistema prueba con la cuenta del servidor web (MIPDV_SMTP_* del .env.php), si existe.\nDespués de grabar, usa \"Probar envío\"."); ?></label>
                                                    <div class="row">
                                                        <div class="col-sm-8 form-group"><label class="cfg-titulo" for="txtServidorCorreo">Servidor</label>
                                                            <input type="text" class="form-control" id="txtServidorCorreo" name="servidor_correo" maxlength="100" autocomplete="off" value="<?php echo $__h($config['servidor_correo'] ?? ''); ?>" placeholder="mail.datamaule.cl"></div>
                                                        <div class="col-sm-4 form-group"><label class="cfg-titulo" for="txtPuertoCorreo">Puerto</label>
                                                            <input type="number" class="form-control" id="txtPuertoCorreo" name="puerto_correo" min="1" max="65535" value="<?php echo (int)($config['puerto_correo'] ?? 0) ?: ''; ?>" placeholder="587"></div>
                                                        <div class="col-sm-6 form-group"><label class="cfg-titulo" for="txtUsuarioCorreo">Usuario (correo que envía)</label>
                                                            <input type="email" class="form-control" id="txtUsuarioCorreo" name="correo_sistema" maxlength="100" autocomplete="off" value="<?php echo $__h($config['correo_sistema'] ?? ''); ?>" placeholder="reportes@datamaule.cl"></div>
                                                        <div class="col-sm-6 form-group"><label class="cfg-titulo" for="txtClaveCorreo">Clave</label>
                                                            <input type="password" class="form-control" id="txtClaveCorreo" name="clave_correo_nueva" maxlength="200" autocomplete="new-password" placeholder="<?php echo trim((string)($config['clave_correo_electronico'] ?? '')) !== '' ? 'Guardada (vacía = no cambiar)' : 'Sin clave guardada'; ?>"></div>
                                                    </div>
                                                    <div class="cfg-fila"><label><input type="checkbox" name="correo_ssl" value="1" <?php echo in_array($config['correo_ssl'] ?? null, array(true, 't', 1, '1'), true) ? 'checked' : ''; ?>> Usar SSL (puerto 465)</label><?php cfg_info("Marcada: conexión SSL desde el inicio (puerto 465).\nSin marcar: con el puerto 587 se usa TLS (STARTTLS), lo normal."); ?></div>
                                                </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                </div>
                            </div>

                            <!-- Tab Otras Configuraciones -->
                            <div id="otras" class="tab">
                                <!-- v1.118.0 (pedido del usuario: "ordenar y cambiar el diseño"): una tarjeta bajo otra, a todo el ancho:
                                     Ventas (lo que más se usa) con sus campos en columnas, Compras e Inventario -->
                                <div class="cfg-pila">
                                    <div class="col-md-12">
                                        <div class="config-card">
                                            <div class="panel-heading">
                                                <h3 class="panel-title"><i class="fa fa-shopping-bag"></i>Ventas <?php cfg_info("Lo que viene elegido solo en la Caja. El cajero lo puede cambiar en cada venta."); ?></h3>
                                            </div>
                                            <div class="panel-body">
                                                <div class="cfg-campos">
                                                <div class="form-group">
                                                    <label class="cfg-titulo">Cliente de las boletas <?php cfg_info("El cliente \"Público general\": el que va en las ventas cuando el cajero no elige a nadie."); ?></label>
                                                    <select class="form-control" name="id_cliente_publico">
<?php cfg_opciones($opciones['cliente'], $config['id_cliente_publico'] ?? 0, 'EL PRIMER CLIENTE (N° más bajo)'); ?>
</select>
                                                </div>
                                                <div class="form-group">
                                                    <label class="cfg-titulo">Lista de precios normal <?php cfg_info("La lista de precios que usa la Caja. Cambiar a otra lista en una venta pide la clave de administrador."); ?></label>
                                                    <select class="form-control" name="id_lpreciopublico">
<?php cfg_opciones($opciones['lprecio'], $config['id_lpreciopublico'] ?? 0, 'LA PRIMERA LISTA (N° más bajo)'); ?>
</select>
                                                </div>
                                                <div class="form-group">
                                                    <label class="cfg-titulo">Documento de venta <?php cfg_info("El documento que viene elegido al cobrar (ej. boleta)."); ?></label>
                                                    <select class="form-control" name="id_docventa_defecto">
<?php cfg_opciones($opciones['tdocumento'], $config['id_docventa_defecto'] ?? 0, 'SIN DEFINIR'); ?>
</select>
                                                </div>
                                                <div class="form-group">
                                                    <label class="cfg-titulo">Forma de pago <?php cfg_info("La forma de pago que viene elegida al cobrar (ej. efectivo)."); ?></label>
                                                    <select class="form-control" name="id_fpago_defecto">
<?php cfg_opciones($opciones['fpago'], $config['id_fpago_defecto'] ?? 0, 'SIN DEFINIR'); ?>
</select>
                                                </div>
                                                <div class="form-group">
                                                    <label class="cfg-titulo">Forma de pago que da vuelto <?php cfg_info("Solo los pagos con esta forma pueden tener vuelto (normalmente efectivo).\nCon tarjeta o transferencia no se puede pagar de más."); ?></label>
                                                    <select class="form-control" name="vueltofpago">
<?php cfg_opciones($opciones['fpago'], $config['vueltofpago'] ?? 0, 'LA QUE SE LLAME EFECTIVO'); ?>
</select>
                                                </div>
                                                <div class="form-group">
                                                    <label class="cfg-titulo">Comprobante interno <?php cfg_info("El documento sin valor tributario que usa la Caja para cortesías y ventas internas.\nSiempre está disponible, aunque no haya facturación electrónica."); ?></label>
                                                    <select class="form-control" name="id_tdocumento_ticket">
<?php cfg_opciones($opciones['tdocumento'], $config['id_tdocumento_ticket'] ?? 0, 'SIN DEFINIR'); ?>
</select>
                                                </div>
                                                <div class="form-group">
                                                    <label class="cfg-titulo">Impuesto IVA <?php cfg_info("Cuál de los impuestos es el IVA. Con él se calculan el neto y el IVA de las boletas y facturas."); ?></label>
                                                    <select class="form-control" name="id_impuesto_iva">
<?php cfg_opciones($opciones['impuesto'], $config['id_impuesto_iva'] ?? 0, 'SIN DEFINIR'); ?>
</select>
                                                </div>
                                                </div>
                                                <hr>
                                                <div class="cfg-fila"><label><input type="checkbox" name="permitir_retiro_fondo_fijo" value="1" <?php echo ($config['permitir_retiro_fondo_fijo'] ?? false) ? 'checked' : ''; ?>> Permitir retirar el fondo de la caja</label><?php cfg_info("Marcada: en un retiro de dinero se puede sacar también el fondo con que se abrió la caja.\nSin marcar: el fondo siempre queda en la caja."); ?></div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-12">
                                        <div class="config-card">
                                            <div class="panel-heading">
                                                <h3 class="panel-title"><i class="fa fa-shopping-cart"></i>Compras <?php cfg_info("Lo que se propone solo al ingresar una compra. Siempre se puede cambiar en cada compra."); ?></h3>
                                            </div>
                                            <div class="panel-body">
                                                <div class="row">
                                                    <div class="col-md-4 form-group">
                                                        <label class="cfg-titulo">Documento de compra <?php cfg_info("El tipo de documento que viene elegido al ingresar una compra (ej. factura)."); ?></label>
                                                        <select class="form-control" name="id_tdocumento_compra">
<?php cfg_opciones($opciones['tdocumento'], $config['id_tdocumento_compra'] ?? 0, 'SIN DEFINIR'); ?>
</select>
                                                    </div>
                                                    <div class="col-md-4 form-group">
                                                        <label class="cfg-titulo">Forma de pago de compras <?php cfg_info("Cómo se paga normalmente a los proveedores. Viene elegida al ingresar una compra."); ?></label>
                                                        <select class="form-control" name="id_fpago_compra">
<?php cfg_opciones($opciones['fpago'], $config['id_fpago_compra'] ?? 0, 'SIN DEFINIR'); ?>
</select>
                                                    </div>
                                                    <?php if (array_key_exists('compra_valores_neto_web', $config)) : /* v1.119.0 (migración 20261226100000) */ ?>
                                                    <div class="col-md-4 form-group">
                                                        <label class="cfg-titulo">Valores de la compra <?php cfg_info("Cómo vienen los precios al ingresar una compra.\nCon IVA: el valor que se paga, con IVA e impuestos adicionales (como siempre).\nNetos: el valor sin IVA, tal como sale en la factura. El sistema le suma el IVA y el impuesto adicional de cada insumo.\nEn cada compra se puede cambiar. La compra se guarda siempre con IVA, así el stock, los costos y los reportes no cambian."); ?></label>
                                                        <select class="form-control" name="compra_valores_neto_web">
                                                            <option value="0"<?php echo (int)($config['compra_valores_neto_web'] ?? 0) === 1 ? '' : ' selected'; ?>>Con IVA</option>
                                                            <option value="1"<?php echo (int)($config['compra_valores_neto_web'] ?? 0) === 1 ? ' selected' : ''; ?>>Netos (sin IVA)</option>
                                                        </select>
                                                    </div>
                                                    <?php endif; ?>
                                                    <!-- La bodega de compras se elige abajo, en "Bodegas" (antes estaba repetida y una pisaba a la otra) -->
                                                </div>
                                                <hr>
                                                <h4>Créditos a clientes</h4>
                                                <div class="row">
                                                    <div class="col-md-6 form-group">
                                                        <label class="cfg-titulo">Forma de pago "a crédito" <?php cfg_info("La forma de pago que significa \"fiado\": lo que se cobra con ella queda como deuda del cliente.\nNINGUNA = la Caja no vende a crédito."); ?></label>
                                                        <select class="form-control" name="id_fpago_creditodirecto">
<?php cfg_opciones($opciones['fpago'], $config['id_fpago_creditodirecto'] ?? 0, 'NINGUNA (sin venta a crédito)'); ?>
</select>
                                                    </div>
                                                    <div class="col-md-6 form-group">
                                                        <label class="cfg-titulo">Centro de costo de los pagos de crédito <?php cfg_info("Cuando un cliente paga su deuda en la Caja, el ingreso queda registrado en este centro de costo."); ?></label>
                                                        <select class="form-control" name="id_pagocreditodirecto">
<?php cfg_opciones($opciones['ccosto'], $config['id_pagocreditodirecto'] ?? 0, 'SIN DEFINIR'); ?>
</select>
                                                    </div>
                                                </div>
                                                <hr>
                                                <h4>Bodegas</h4>
                                                <div class="row">
                                                    <div class="col-md-4 form-group">
                                                        <label class="cfg-titulo">Bodega de compras <?php cfg_info("Donde entra la mercadería que se compra (suma stock)."); ?></label>
                                                        <select class="form-control" name="id_bodega_compra">
<?php cfg_opciones($opciones['bodega'], $config['id_bodega_compra'] ?? 0, 'SIN DEFINIR'); ?>
</select>
                                                    </div>
                                                    <div class="col-md-4 form-group">
                                                        <label class="cfg-titulo">Bodega de ventas <?php cfg_info("De donde salen los insumos cuando se vende (resta stock según la receta)."); ?></label>
                                                        <select class="form-control" name="id_bodega_venta">
<?php cfg_opciones($opciones['bodega'], $config['id_bodega_venta'] ?? 0, 'SIN DEFINIR'); ?>
</select>
                                                    </div>
                                                    <div class="col-md-4 form-group">
                                                        <label class="cfg-titulo">Bodega de mermas <?php cfg_info("Donde se registra lo que se pierde o se bota (mermas) al hacer inventario."); ?></label>
                                                        <select class="form-control" name="id_bodega_merma_inventario">
<?php cfg_opciones($opciones['bodega'], $config['id_bodega_merma_inventario'] ?? 0, 'SIN DEFINIR'); ?>
</select>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-12">
                                        <div class="config-card">
                                            <div class="panel-heading">
                                                <h3 class="panel-title"><i class="fa fa-cutlery"></i>Inventario</h3>
                                            </div>
                                            <div class="panel-body cfg-casillas">
                                                <div class="cfg-fila"><label><input type="checkbox" name="inventario_cierre_caja" value="1" <?php echo ($config['inventario_cierre_caja'] ?? false) ? 'checked' : ''; ?>> Contar insumos al cerrar la caja</label><?php cfg_info("Al cerrar la caja, el cajero cuenta los insumos marcados \"Inventario en cierre de turno\" (en Insumos) y el stock se ajusta a lo contado."); ?></div>
                                                <?php if (array_key_exists('caja_ingreso_mercaderia_web', $config)) : /* v1.122.0 (migración 20261227100000) */ ?>
                                                <div class="cfg-fila"><label><input type="checkbox" name="caja_ingreso_mercaderia_web" value="1" <?php echo ($config['caja_ingreso_mercaderia_web'] === null || in_array($config['caja_ingreso_mercaderia_web'], array(true, 't', 1, '1'), true)) ? 'checked' : ''; ?>> Ingreso de mercadería en la Caja</label><?php cfg_info("Marcada: en la Caja, Opciones > Mercadería deja al cajero anotar los insumos que llegan; el stock sube al grabar y puede imprimir un comprobante.\nSe graba como una entrada de bodega: se ve en el Kardex y en el resumen de entradas.\nSin marcar: el cuadro Mercadería no sale en la Caja."); ?></div>
                                                <?php endif; ?>
                                                <!-- v1.94.0: "Descontar insumos al enviar la comanda" ya no es opción: en las mesas es siempre así; la venta directa, al pagar -->
                                                <?php if (array_key_exists('produccion_sin_stock_web', $config)) : ?>
                                                <!-- v1.37.9 (pedido del usuario): producir aunque no alcance el stock (migración 20261125100000) -->
                                                <div class="cfg-fila"><label><input type="checkbox" name="produccion_sin_stock_web" value="1" <?php echo in_array($config['produccion_sin_stock_web'] ?? null, array(true, 't', 1, '1'), true) ? 'checked' : ''; ?>> Producir sin stock</label><?php cfg_info("Marcada: en Insumos > Realizar producción se puede grabar aunque algún insumo no alcance en su bodega; ese stock queda en negativo (se corrige con una entrada o un inventario).\nSin marcar: si no alcanza, no deja grabar la producción."); ?></div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- 04-12-2026: dónde sale la comanda de cada destino de impresión: papel (POS) o monitor de cocina (KDS).
                                 Se guarda al cambiar (no con Grabar): los select no tienen name. Mismas columnas que Herramientas >
                                 Monitor de cocina (libraries/Kds_resto.php). -->
                            <?php if (!array_key_exists('usar_monitor_cocina_web', $config) || in_array($config['usar_monitor_cocina_web'] ?? null, array(true, 't', 1, '1'), true)) : ?>
                            <div id="comandas" class="tab">
                                <div class="row">
                                    <div class="col-md-12">
                                        <div class="config-card">
                                            <div class="panel-heading emp-cabecera">
                                                <h3 class="panel-title"><i class="fa fa-cutlery"></i>Comandas a cocina <?php cfg_info("Dónde sale la comanda de los productos de cada destino de impresión (cocina, barra, parrilla…).\nPapel: se imprime en la impresora del destino, como siempre.\nMonitor: va a la pantalla de cocina (monitor de cocina) y no se imprime en ninguna parte.\nPapel y monitor: las dos cosas.\nNinguno: no sale (lo que antes era \"sin impresión\").\nLo respetan la Caja web y la app de garzones. Se guarda al cambiar, sin apretar Grabar."); ?></h3>
                                                <a class="btn btn-default btn-sm" href="<?php echo base_url() ?>index.php/MonitorCocina"><i class="fa fa-desktop"></i> Vínculo y estaciones del monitor</a>
                                            </div>
                                            <div class="panel-body">
                                                <div id="comandasAviso" class="alert" style="display:none"></div>
                                                <div class="cmd-todos" id="comandasTodos" style="display:none">
                                                    <label for="cboComandasTodos">Todos los destinos <span class="cmd-sub">(menos los que dicen Ninguno)</span></label>
                                                    <select class="form-control" id="cboComandasTodos">
                                                        <option value="">Elegir…</option>
                                                        <option value="papel">Papel</option>
                                                        <option value="monitor">Monitor</option>
                                                        <option value="ambos">Papel y monitor</option>
                                                    </select>
                                                    <button type="button" class="btn btn-orange btn-sm" id="btnComandasTodos" disabled><i class="fa fa-check"></i> Aplicar a todos</button>
                                                </div>
                                                <div class="table-responsive emp-tabla">
                                                    <table class="table table-hover">
                                                        <thead><tr><th>Destino de impresión</th><th style="width:260px">Sale en</th></tr></thead>
                                                        <tbody id="cuerpoComandas">
                                                            <tr><td colspan="2" class="emp-vacio"><i class="fa fa-spinner fa-spin"></i> Cargando…</td></tr>
                                                        </tbody>
                                                    </table>
                                                </div>
                                                <p class="emp-nota"><i class="fa fa-info-circle"></i>Se guarda al cambiar. La estación del monitor (parrilla, fríos, bebidas…) se elige en Herramientas &gt; Monitor de cocina.</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>

                            <?php if (!empty($multisucursal)) : ?>
                            <!-- 05-12-2026 (multisucursal): las sucursales vienen de la intranet. Aquí se elige lo propio de cada una
                                 (bodegas, lista, impresora de la caja) y a qué sucursal pertenece cada recinto y cada bodega.
                                 Se guarda al cambiar (los select no tienen name: no viajan con Grabar). models/Msucursales.php -->
                            <div id="sucursales" class="tab">
                                <!-- v1.118.0: "Acceso de usuarios" era una tarjeta solo con texto; ahora es un aviso arriba -->
                                <p class="t-config-intro cfg-nota"><i class="fa fa-info-circle"></i>La sucursal de cada usuario se define en la intranet: cajeros, garzones y demás roles trabajan solo en la suya. Gerencia y los usuarios marcados como administrador pueden cambiar de sucursal en el menú y ver Todas en los reportes. Lo de esta pestaña se guarda al cambiarlo.</p>
                                <!-- v1.118.0 (pedido del usuario: "ordenar y cambiar el diseño"): Sucursales e Impresoras a todo el ancho,
                                     Recintos | Bodegas lado a lado y Bodegas equivalentes al final -->
                                <div class="cfg-pila">
                                    <div class="col-md-12">
                                        <div class="config-card">
                                            <div class="panel-heading emp-cabecera">
                                                <h3 class="panel-title"><i class="fa fa-map-marker"></i>Sucursales <?php cfg_info("Las sucursales vienen de la intranet (Datos de la Empresa > Actualizar desde la intranet).\nCada usuario trabaja en la sucursal indicada por la intranet. Gerencia y los usuarios administradores de la empresa pueden cambiarla en el menú (Cambiar sucursal) y ver Todas en los reportes. Las cajas y bodegas deben corresponder a esa sucursal.\nVacío = el valor de Valores por defecto, como antes.\nSe guarda al cambiar, sin apretar Grabar."); ?></h3>
                                            </div>
                                            <div class="panel-body">
                                                <div id="sucAvisos" class="alert alert-warning" style="display:none"></div>
                                                <div class="table-responsive emp-tabla">
                                                    <table class="table table-hover">
                                                        <thead><tr><th>Sucursal</th><th>Bodega de venta</th><th>Bodega de compras</th><th>Bodega de merma</th><th>Lista de precios</th><th>Impresora de la caja</th></tr></thead>
                                                        <tbody id="cuerpoSucConfig"><tr><td colspan="6" class="emp-vacio"><i class="fa fa-spinner fa-spin"></i> Cargando…</td></tr></tbody>
                                                    </table>
                                                </div>
                                                <p class="emp-nota"><i class="fa fa-info-circle"></i>Bodega de venta: de donde descuentan los productos cuya bodega es de otra sucursal (salvo que tenga una bodega equivalente, más abajo). Al cobrar, la bodega de la caja (Control de cajas) manda sobre todas; lo que se descuenta al enviar la comanda sale de la sucursal de quien la envía.</p>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-12">
                                        <div class="config-card">
                                            <div class="panel-heading"><h3 class="panel-title"><i class="fa fa-print"></i>Impresoras por sucursal <?php cfg_info("La misma impresora lógica (COCINA, BARRA…) puede ser otra impresora en cada local.\nRuta Windows, IP y puerto vacíos = los del destino (Mantención > Destinos de impresión).\nSale en: Papel, Monitor (monitor de cocina), las dos o Ninguno, solo para esta sucursal. Vacío = como el destino (Comandas a cocina).\nLos equipos con el agente de impresión de cada local toman solo los trabajos de su sucursal (Destino de impresión > Agente)."); ?></h3></div>
                                            <div class="panel-body">
                                                <div class="table-responsive emp-tabla">
                                                    <table class="table table-hover">
                                                        <thead><tr><th>Destino</th><th>Sucursal</th><th>Ruta Windows</th><th style="width:150px">IP</th><th style="width:90px">Puerto</th><th style="width:190px">Sale en</th><th style="width:90px"></th></tr></thead>
                                                        <tbody id="cuerpoSucImpresoras"></tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="cfg-par">
                                    <div class="col-md-6">
                                        <div class="config-card">
                                            <div class="panel-heading"><h3 class="panel-title"><i class="fa fa-th-large"></i>Recintos <?php cfg_info("Cada recinto (y sus mesas) se ve solo en la Caja, la app de garzones, reservas y cocina de su sucursal.\nSin sucursal: se ve en todas."); ?></h3></div>
                                            <div class="panel-body">
                                                <div class="table-responsive emp-tabla">
                                                    <table class="table table-hover">
                                                        <thead><tr><th>Recinto</th><th style="width:70px">Mesas</th><th style="width:220px">Sucursal</th></tr></thead>
                                                        <tbody id="cuerpoSucRecintos"></tbody>
                                                    </table>
                                                </div>
                                                <div class="cfg-fila" style="margin-top:8px">
                                                    <button type="button" class="btn btn-default btn-sm" id="btnRecintosPorUso" title="A cada recinto sin sucursal le pone la sucursal de sus pedidos del último año, si no hay dudas (3 pedidos o más y el 90% en una sucursal)"><i class="fa fa-magic"></i> Asignar según sus pedidos</button>
                                                    <button type="button" class="btn btn-default btn-sm" id="btnNumerarMesas"><i class="fa fa-sort-numeric-asc"></i> Numerar las mesas desde 1 en cada sucursal</button>
                                                    <button type="button" class="btn btn-default btn-sm" id="btnQuitarNumeracion" style="display:none"><i class="fa fa-undo"></i> Volver a la numeración de siempre</button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="config-card">
                                            <div class="panel-heading"><h3 class="panel-title"><i class="fa fa-cubes"></i>Bodegas <?php cfg_info("Cada bodega se ofrece solo en su sucursal (entradas, salidas, inventario, compras, producción, traspasos).\nCentral (sin sucursal): se ve en todas; sirve para abastecer a las sucursales con Bodega > Traspasos."); ?></h3></div>
                                            <div class="panel-body">
                                                <div class="table-responsive emp-tabla">
                                                    <table class="table table-hover">
                                                        <thead><tr><th>Bodega</th><th style="width:220px">Sucursal</th></tr></thead>
                                                        <tbody id="cuerpoSucBodegas"></tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    </div>
                                    <!-- 05-12-2026 (decisiones 3 y 4): bodegas independientes por sucursal -->
                                    <div class="col-md-12">
                                        <div class="config-card">
                                            <div class="panel-heading"><h3 class="panel-title"><i class="fa fa-exchange"></i>Bodegas equivalentes <?php cfg_info("Para sucursales con bodegas independientes (por ejemplo su propio Bar y su propia Cocina).
En la sucursal de la fila, lo que en la carta sale de la bodega de otra sucursal sale de la bodega elegida aquí.
Vacío = la bodega de venta de la sucursal (tabla de arriba)."); ?></h3></div>
                                            <div class="panel-body">
                                                <div class="table-responsive emp-tabla">
                                                    <table class="table table-hover">
                                                        <thead><tr><th>Sucursal</th><th>Bodega de la carta</th><th style="width:220px">Sale de</th></tr></thead>
                                                        <tbody id="cuerpoSucEquivalentes"></tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>

                            <!-- Tab Facturación Electrónica -->
                            <div id="facturacion" class="tab">
                                <!-- v1.118.0 (pedido del usuario: "ordenar y cambiar el diseño"): de a pares lo que va junto (facturación y su
                                     acceso; datos del SII e impresión), Folios a todo el ancho y las direcciones técnicas del POS al final -->
                                <div class="cfg-pila">
                                    <div class="cfg-par">
                                    <div class="col-md-6">
                                        <div class="config-card">
                                            <div class="panel-heading">
                                                <h3 class="panel-title"><i class="fa fa-file-text-o"></i>Facturación electrónica</h3>
                                            </div>
                                            <div class="panel-body">
                                                <div class="cfg-fila"><label><input type="checkbox" name="habilitar_facturacion_electronica" value="1" <?php echo ($config['habilitar_facturacion_electronica'] ?? false) ? 'checked' : ''; ?>> Usar boleta y factura electrónica</label><?php cfg_info("Marcada: la Caja puede emitir la boleta, la factura y la nota de crédito electrónicas que se eligen abajo.\nSin marcar: solo el comprobante interno."); ?></div>
                                                <hr>
                                                <div class="form-group">
                                                    <label class="cfg-titulo">Proveedor de facturación <?php cfg_info("La empresa que envía los documentos al SII por ti."); ?></label>
                                                    <div style="display: flex; gap: 20px; margin-top: 5px;">
                                                        <?php $esDatamaule = ($dte_auth['proveedor'] ?? 'acierto') === 'datamaule'; ?>
                                                        <label style="margin:0"><input type="radio" name="proveedor_dte" value="1" <?php echo $esDatamaule ? 'checked' : ''; ?>> datamaule.cl</label>
                                                        <label style="margin:0"><input type="radio" name="proveedor_dte" value="2" <?php echo !$esDatamaule ? 'checked' : ''; ?>> nubika</label>
                                                    </div>
                                                </div>
                                                <div class="form-group">
                                                    <label class="cfg-titulo">Factura electrónica <?php cfg_info("El tipo de documento que se usa como factura electrónica (código SII 33)."); ?></label>
                                                    <select class="form-control" name="id_tdocumento_factura">
<?php cfg_opciones($opciones['tdoc_factura'], $config['id_tdocumento_factura'] ?? 0, 'SIN DEFINIR'); ?>
</select>
                                                </div>
                                                <div class="form-group">
                                                    <label class="cfg-titulo">Nota de crédito electrónica <?php cfg_info("El documento que se emite al devolver una venta electrónica (código SII 61)."); ?></label>
                                                    <select class="form-control" name="id_tdocumento_nota_credito">
<?php cfg_opciones($opciones['tdoc_nc'], $config['id_tdocumento_nota_credito'] ?? 0, 'SIN DEFINIR'); ?>
</select>
                                                </div>
                                                <div class="form-group">
                                                    <label class="cfg-titulo">Indicador de traslado <?php cfg_info("Dato que pide el SII en la factura: si la venta traslada mercadería y de qué tipo. En un restaurante normalmente es \"Operación constituye venta\"."); ?></label>
                                                    <select class="form-control" name="id_indicador_traslado_venta">
<?php cfg_opciones($opciones['indicador_traslado'], $config['id_indicador_traslado_venta'] ?? 0, 'SIN DEFINIR'); ?>
</select>
                                                </div>
                                                <div class="form-group">
                                                    <label class="cfg-titulo">Boleta electrónica <?php cfg_info("El tipo de documento que se usa como boleta electrónica (código SII 39)."); ?></label>
                                                    <select class="form-control" name="id_tdocumento_boleta_electronica">
<?php cfg_opciones($opciones['tdoc_boleta'], $config['id_tdocumento_boleta_electronica'] ?? 0, 'SIN DEFINIR'); ?>
</select>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="config-card">
                                            <div class="panel-heading">
                                                <h3 class="panel-title"><i class="fa fa-cloud"></i>Acceso facturación (<span id="lblProveedorDte"><?php echo $esDatamaule ? 'datamaule.cl' : 'Cloud Apps'; ?></span>)</h3>
                                            </div>
                                            <div class="panel-body">
                                                <?php $tipoAuthDte = $dte_auth['tipo'] ?? 'basic'; $tokenDte = $dte_auth['token'] ?? array('tiene' => false, 'last4' => ''); ?>
                                                <div class="form-group">
                                                    <label class="cfg-titulo">Tipo de autenticación <?php cfg_info("Cómo se envía la credencial al proveedor.\nCon datamaule.cl la credencial es la API Key de la empresa (Administración → Empresas → Integración Ventas); X-API-Key es lo recomendado."); ?></label>
                                                    <?php $tipoAuthEditable = !isset($dte_auth['tipo_editable']) || $dte_auth['tipo_editable']; /* v1.79.3 */ ?>
                                                    <select class="form-control" name="tipo_auth_dte" id="cboTipoAuthDte"<?php echo $tipoAuthEditable ? '' : ' disabled'; ?>>
                                                        <?php foreach (($dte_auth['etiquetas'] ?? array('basic' => 'Basic (usuario y contraseña)')) as $valor => $texto) : ?>
                                                            <option value="<?php echo $valor; ?>" <?php echo $valor === $tipoAuthDte ? 'selected' : ''; ?>><?php echo htmlspecialchars($texto, ENT_QUOTES); ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                    <?php if (!$tipoAuthEditable) : ?>
                                                        <p class="help-block text-warning"><i class="fa fa-exclamation-triangle"></i> En esta base la columna del tipo de autenticación la usa otro sistema (es un número): la web emite con Basic (usuario y contraseña) y no la cambia.</p>
                                                    <?php endif; ?>
                                                    <?php if (empty($dte_auth['columnas'])) : ?>
                                                        <p class="help-block text-warning"><i class="fa fa-exclamation-triangle"></i> Esta base aún no tiene las columnas de la migración 20261111100000: se aplica al entrar al sistema. Mientras tanto se emite con Cloud Apps y Basic, como antes.</p>
                                                    <?php endif; ?>
                                                </div>
                                                <!-- 04-12-2026: el usuario solo se pide con Basic (con API Key se usa el RUT de la empresa); ver js.php mostrarAccesoDte -->
                                                <div class="form-group" id="grupoUsuarioDte">
                                                    <?php $rutEmpresaDte = !empty($empresa['rut_empresa']) ? number_format((float)$empresa['rut_empresa'], 0, '', '') . '-' . strtoupper(trim($empresa['dv_empresa'] ?? '')) : ''; ?>
                                                    <label class="cfg-titulo" for="txtUsuarioDte">Usuario <?php cfg_info('El RUT de la empresa con guion y sin puntos' . ($rutEmpresaDte ? ' (' . $rutEmpresaDte . ').' : '.')); ?></label>
                                                    <input type="text" class="form-control" name="usuario_dte" id="txtUsuarioDte" value="<?php echo htmlspecialchars($config['usuario_dte'] ?? '', ENT_QUOTES); ?>" placeholder="<?php echo $rutEmpresaDte ? 'Ej: ' . $rutEmpresaDte : 'RUT de la empresa'; ?>">
                                                </div>
                                                <div class="form-group" id="grupoClaveDte">
                                                    <label class="cfg-titulo" for="txtClaveDte">Contraseña <?php cfg_info("La contraseña del proveedor de facturación.\nCon datamaule.cl en Basic, la contraseña es la API Key de la empresa."); ?></label>
                                                    <input type="password" class="form-control" name="clave_usuario_dte" id="txtClaveDte" value="<?php echo htmlspecialchars($config['clave_usuario_dte'] ?? '', ENT_QUOTES); ?>">
                                                </div>
                                                <div class="form-group" id="grupoTokenDte">
                                                    <label class="cfg-titulo" for="txtTokenDte">API Key <?php cfg_info("La API Key de la empresa en el proveedor. Se guarda cifrada y no se vuelve a mostrar: déjala vacía para mantener la guardada."); ?></label>
                                                    <input type="password" class="form-control" name="token_dte" id="txtTokenDte" autocomplete="new-password" value=""
                                                        placeholder="<?php echo $tokenDte['tiene'] ? 'Guardada (termina en ' . htmlspecialchars($tokenDte['last4'], ENT_QUOTES) . '). Escriba una nueva solo para cambiarla' : 'Pegue aquí la API Key de la empresa'; ?>">
                                                    <?php if (empty($dte_auth['clave_cifrado'])) : ?><p class="help-block text-danger"><i class="fa fa-exclamation-triangle"></i> Falta la variable RESTO_DTE_TOKEN_KEY en el servidor: sin ella no se puede guardar ni usar la API Key.</p><?php endif; ?>
                                                    <?php if ($tokenDte['tiene']) : ?>
                                                        <label style="font-weight:normal"><input type="checkbox" name="quitar_token_dte" value="1" id="chkQuitarTokenDte"> Quitar la API Key guardada</label>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="form-group">
                                                    <label class="cfg-titulo" for="txtTerminalDte">Terminal <?php cfg_info("El nombre del terminal registrado en el proveedor (Cloud Apps o datamaule.cl) para la caja web.\nSin terminal no se emiten boletas ni facturas."); ?></label>
                                                    <input type="text" class="form-control" name="terminal_dte" id="txtTerminalDte" maxlength="60" value="<?php echo htmlspecialchars($config['terminal_dte'] ?? '', ENT_QUOTES); ?>" placeholder="Ej: DATAPDV-CAJA1">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    </div>
                                    <div class="cfg-par">
                                    <div class="col-md-6">
                                        <div class="config-card">
                                            <div class="panel-heading">
                                                <h3 class="panel-title"><i class="fa fa-certificate"></i>Datos del SII <?php cfg_info("Los datos de la resolución del SII que autorizó a la empresa a emitir documentos electrónicos. Salen impresos en las boletas y facturas."); ?></h3>
                                            </div>
                                            <div class="panel-body">
                                                <div class="form-group">
                                                    <label class="cfg-titulo">Comuna SII <?php cfg_info("La comuna de la oficina del SII de la empresa (sale en los documentos)."); ?></label>
                                                    <select class="form-control" id="cboIdComunaSii" name="id_comuna_sii" data-selected="<?php echo $config['id_comuna_sii'] ?? 0; ?>">
                                                        <option value="0">Seleccione la comuna</option>
                                                    </select>
                                                </div>
                                                <div class="form-group">
                                                    <label class="cfg-titulo">N° de resolución SII <?php cfg_info("El número de la resolución que autorizó la facturación electrónica (0 si es de prueba)."); ?></label>
                                                    <input type="text" class="form-control" name="resolucion_sii" value="<?php echo $config['resolucion_sii'] ?? ''; ?>">
                                                </div>
                                                <div class="form-group">
                                                    <label class="cfg-titulo">Año de la resolución <?php cfg_info("El año de esa resolución."); ?></label>
                                                    <input type="number" class="form-control" name="anio_resolucion_sii" value="<?php echo $config['anio_resolucion_sii'] ?? ''; ?>">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="config-card">
                                            <div class="panel-heading">
                                                <h3 class="panel-title"><i class="fa fa-print"></i>Impresión de documentos</h3>
                                            </div>
                                            <div class="panel-body">
                                                <!-- v1.65.3 (pedido del usuario): sin "Impresora de documentos" (ya está Impresora de la caja) ni "Ancho del papel" (cada
                                                     computador lo elige en la Caja, 80 o 58 mm). Las columnas quedan: un valor ya guardado se sigue respetando (Mcaja). -->
                                                <div class="cfg-fila"><label><input type="checkbox" name="imprimir_pdf_dte" value="1" <?php echo ($config['imprimir_pdf_dte'] ?? false) ? 'checked' : ''; ?>> Imprimir la boleta o factura al cobrar</label><?php cfg_info("Marcada: al cobrar, la boleta o factura sale impresa sola.\nSin marcar: no se imprime sola (se puede reimprimir desde Opciones > Documentos)."); ?></div>
                                                <div class="form-group">
                                                    <label class="cfg-titulo">Copias de cada documento <?php cfg_info("Cuántas veces se imprime cada boleta o factura (de 1 a 5)."); ?></label>
                                                    <input type="number" class="form-control" name="copias_dte" value="<?php echo $config['copias_dte'] ?? 1; ?>">
                                                </div>
                                                <div class="cfg-fila"><label><input type="checkbox" name="imprimir_copia_cedible" value="1" <?php echo ($config['imprimir_copia_cedible'] ?? false) ? 'checked' : ''; ?>> Imprimir copia cedible</label><?php cfg_info("En las facturas a crédito sale además la copia \"CEDIBLE\", la que se usa para cobrarla o venderla (factoring)."); ?></div>
                                                <div class="cfg-fila"><label><input type="checkbox" name="enviar_dte_sii" value="1" <?php echo ($config['enviar_dte_sii'] ?? false) ? 'checked' : ''; ?>> Enviar los documentos al SII</label><?php cfg_info("Marcada: cada boleta y factura electrónica se manda al SII al emitirla.\nSin marcar: no se envía (solo para pruebas)."); ?></div>
                                                <div class="form-group">
                                                    <label class="cfg-titulo">Tiempo de espera (segundos) <?php cfg_info("Cuánto espera la Caja la respuesta del proveedor de facturación antes de darse por vencida. 20 es lo normal."); ?></label>
                                                    <input type="number" class="form-control" name="timeout" value="<?php echo $config['timeout'] ?? 20; ?>">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    </div>
                                    <div class="col-md-12">
                                        <div class="config-card">
                                            <div class="panel-heading">
                                                <h3 class="panel-title"><i class="fa fa-list-ol"></i>Folios electrónicos <?php cfg_info("Consulta en el proveedor elegido los folios (números) que el SII autorizó para cada documento, con el acceso y el terminal de arriba. No hace falta grabar antes.\nCon datamaule.cl el rango es el del CAF en uso, desde el próximo folio que se entregará."); ?></h3>
                                            </div>
                                            <div class="panel-body">
                                                <div class="table-responsive">
                                                    <table class="table table-bordered table-condensed" id="tablaFoliosDte">
                                                        <thead>
                                                            <tr><th>Documento</th><th class="text-center">Cód. SII</th><th>Rango autorizado</th>
                                                                <th class="text-right">Último usado</th><th class="text-right">Disponibles</th><th>Vence</th><th>Estado</th>
                                                                <th class="text-center" style="width:150px">
                                                                    <button type="button" class="btn btn-success btn-xs" id="btnFoliosTodos"><i class="fa fa-refresh"></i> Consultar todos</button>
                                                                </th></tr>
                                                        </thead>
                                                        <tbody>
                                                            <?php if (empty($documentos_dte)) : ?>
                                                                <tr><td colspan="8" class="text-center text-muted">No hay documentos electrónicos (con código SII) en Tipos de documento.</td></tr>
                                                            <?php endif; ?>
                                                            <?php foreach ($documentos_dte as $d) : ?>
                                                                <tr data-tipo="<?php echo (int)$d->cod_sii; ?>">
                                                                    <td><?php echo htmlspecialchars($d->nombre_tdocumento, ENT_QUOTES); ?></td>
                                                                    <td class="text-center"><?php echo (int)$d->cod_sii; ?></td>
                                                                    <td class="f-rango">—</td>
                                                                    <td class="text-right f-ultimo">—</td>
                                                                    <td class="text-right f-disp">—</td>
                                                                    <td class="f-vence">—</td>
                                                                    <td class="f-estado text-muted">Sin consultar</td>
                                                                    <td class="text-center">
                                                                        <button type="button" class="btn btn-default btn-xs btn-folios"><i class="fa fa-download"></i> Obtener folios</button>
                                                                    </td>
                                                                </tr>
                                                            <?php endforeach; ?>
                                                        </tbody>
                                                    </table>
                                                </div>
                                                <?php if (!empty($base_recien_subida)) : ?>
                                                    <!-- v1.114.0: base recién subida desde el POS -->
                                                    <div class="alert alert-warning" id="avisoBaseRecienSubida" style="margin-top:10px">
                                                        <strong><i class="fa fa-exclamation-triangle"></i> Base recién subida desde el POS.</strong>
                                                        Con la primera boleta, el sistema consulta los folios y adelanta solo el contador de ventas para no repetir los números del POS. No hace falta hacer nada.<br>
                                                        <strong>Importante:</strong> desde que la web empiece a vender, el POS del local no debe seguir emitiendo con este mismo terminal. Si lo hace, el proveedor rechazará boletas por número repetido.
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-12">
                                        <div class="config-card">
                                            <div class="panel-heading">
                                                <h3 class="panel-title"><i class="fa fa-globe"></i>Direcciones del POS de escritorio <?php cfg_info("Direcciones que usa solo el programa de escritorio para traer el PDF, el código QR y los folios. La Caja web no las usa. No las cambies si no sabes para qué son."); ?></h3>
                                            </div>
                                            <div class="panel-body">
                                                <div class="form-group">
                                                    <label class="cfg-titulo">Ruta API Get PDF</label>
                                                    <input type="text" class="form-control" name="ruta_api_get_pdf" value="<?php echo $config['ruta_api_get_pdf'] ?? ''; ?>">
                                                </div>
                                                <div class="form-group">
                                                    <label class="cfg-titulo">Ruta API Get QR</label>
                                                    <input type="text" class="form-control" name="ruta_api_get_qr" value="<?php echo $config['ruta_api_get_qr'] ?? ''; ?>">
                                                </div>
                                                <div class="form-group">
                                                    <label class="cfg-titulo">Ruta DTE Código QR</label>
                                                    <input type="text" class="form-control" name="ruta_dte_qr" value="<?php echo $config['ruta_dte_qr'] ?? ''; ?>">
                                                </div>
                                                <div class="form-group">
                                                    <label class="cfg-titulo">Ruta Consulta Folio DTE</label>
                                                    <input type="text" class="form-control" name="url_consulta_folio_dte" value="<?php echo $config['url_consulta_folio_dte'] ?? ''; ?>">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Tab Datos de la Empresa (11-11-2026): varias empresas y sus sucursales, con los datos de la intranet (Mempresas) -->
                            <div id="empresa" class="tab">
                                <div class="row">
                                    <div class="col-md-12">
                                        <div class="config-card">
                                            <div class="panel-heading emp-cabecera">
                                                <h3 class="panel-title"><i class="fa fa-building-o"></i>Empresas <?php cfg_info("Empresas de esta base y sus sucursales. Los datos vienen de la intranet de Datamaule; las empresas las registran los técnicos de Datamaule.\nLas boletas, facturas y tickets de una caja (Herramientas > Control de cajas) llevan la dirección, comuna y código SII de su sucursal. Emite la primera empresa de la lista."); ?></h3>
                                                <button type="button" class="btn btn-default btn-sm" id="btnSincronizarEmpresas"><i class="fa fa-refresh"></i> Actualizar desde la intranet</button>
                                            </div>
                                            <div class="panel-body">
                                                <div class="table-responsive emp-tabla">
                                                    <table class="table table-hover">
                                                        <thead>
                                                            <tr>
                                                                <th>RUT</th>
                                                                <th>Empresa</th>
                                                                <th>Giro</th>
                                                                <th>Dirección</th>
                                                                <th class="text-center">Sucursales</th>
                                                                <th>Intranet</th>
                                                                <th class="text-right"></th>
                                                            </tr>
                                                        </thead>
                                                        <tbody id="cuerpoEmpresas">
                                                            <tr><td colspan="7" class="emp-vacio"><i class="fa fa-spinner fa-spin"></i> Cargando…</td></tr>
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php if (!empty($es_datamaule)) : ?>
                            <!-- v1.27.0: respaldos de la base (libraries/Respaldo_bd.php). Solo el usuario DATAMAULE (04-12-2026). -->
                            <div id="respaldos" class="tab">
                                <div class="row">
                                    <div class="col-md-12">
                                        <div class="config-card">
                                            <div class="panel-heading emp-cabecera">
                                                <h3 class="panel-title"><i class="fa fa-database"></i>Respaldos de la base <?php cfg_info("Copias de seguridad de la base de esta empresa, guardadas en la carpeta backups del sistema.\nSe hace una sola al día, cuando alguien entra al sistema, o con el botón Respaldar ahora.\nSe guardan las de los últimos 7 días, 4 semanas y 3 meses; las más viejas se borran solas para que no pesen.\nUn respaldo tiene todos los datos de la empresa (ventas, clientes, claves): guárdalo en un lugar seguro y no lo compartas."); ?></h3>
                                                <button type="button" class="btn btn-orange btn-sm" id="btnRespaldarAhora"><i class="fa fa-floppy-o"></i> Respaldar ahora</button>
                                            </div>
                                            <div class="panel-body">
                                                <div id="respaldoAviso" class="alert alert-danger" style="display:none"></div>
                                                <div class="table-responsive emp-tabla">
                                                    <table class="table table-hover">
                                                        <thead><tr><th>Fecha</th><th class="text-right">Tamaño</th><th class="text-right"></th></tr></thead>
                                                        <tbody id="cuerpoRespaldos">
                                                            <tr><td colspan="3" class="emp-vacio"><i class="fa fa-spinner fa-spin"></i> Cargando…</td></tr>
                                                        </tbody>
                                                    </table>
                                                </div>
                                                <p class="emp-nota" id="respaldoTotal"></p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <!-- 04-12-2026: bitácora de migraciones de esta base (libraries/MigracionesResto.php, tabla migracion_aplicada_resto). Solo DATAMAULE. -->
                            <div id="migraciones" class="tab">
                                <div class="row">
                                    <div class="col-md-12">
                                        <div class="config-card">
                                            <div class="panel-heading emp-cabecera">
                                                <h3 class="panel-title"><i class="fa fa-code-fork"></i>Migraciones de la base <?php cfg_info("Cambios a la estructura de la base (tablas, columnas, funciones) que trae cada versión del sistema.\nSe aplican solos cuando alguien entra al sistema; si una falla, se reintenta más tarde (cada vez con más espera) y las siguientes quedan pendientes.\nAquí se ve cada migración aplicada o fallida en esta base, con su error, y el botón Aplicar pendientes las aplica al tiro, sin esperar.\nLo anterior a esta bitácora sale del registro del servidor (columna Fuente: registro)."); ?></h3>
                                                <div>
                                                    <button type="button" class="btn btn-default btn-sm" id="btnRecargarMigraciones"><i class="fa fa-refresh"></i> Actualizar</button>
                                                    <button type="button" class="btn btn-default btn-sm" id="btnVerReaplicar" aria-expanded="false" aria-controls="migSistema"><i class="fa fa-repeat"></i> Reaplicar…</button>
                                                    <button type="button" class="btn btn-orange btn-sm" id="btnAplicarMigraciones" disabled><i class="fa fa-play"></i> Aplicar pendientes</button>
                                                </div>
                                            </div>
                                            <div class="panel-body">
                                                <div class="mig-resumen" id="migResumen"></div>
                                                <div id="migAdelantada" class="alert alert-warning" style="display:none"></div>
                                                <div id="migFuturas" class="alert alert-warning" style="display:none"></div>
                                                <div id="migAviso" class="alert" style="display:none"></div>
                                                <!-- v1.118.0 (pedido del usuario): migraciones con error y su SQL, para copiarlo y ejecutarlo directo en la base -->
                                                <div class="mig-errores" id="migErrores">
                                                    <div class="mig-errores-cabecera">
                                                        <h4><i class="fa fa-exclamation-triangle"></i> Migraciones con error <span class="emp-chip" id="migErroresCuenta">0</span></h4>
                                                        <?php cfg_info("Las migraciones cuyo último intento en esta base falló.\nVer SQL arma, con el estado actual de la base, lo que esa migración ejecutaría: se puede copiar y ejecutar directo en la base (pgAdmin o psql).\nArmarlo no cambia nada: la migración corre en una transacción que al final se deshace.\nDespués de ejecutarlo, usa Reaplicar o Aplicar pendientes para que quede anotada como aplicada."); ?>
                                                    </div>
                                                    <div id="cuerpoMigErrores"></div>
                                                </div>
                                                <!-- 04-12-2026: reaplicar migraciones (las casillas no tienen name: no viajan con Grabar) -->
                                                <div id="migSistema" class="mig-sistema" style="display:none">
                                                    <div class="mig-sistema-cabecera">
                                                        <h4><i class="fa fa-repeat"></i> Reaplicar migraciones</h4>
                                                        <button type="button" class="btn btn-orange btn-sm" id="btnReaplicarMigraciones" disabled><i class="fa fa-play"></i> Reaplicar seleccionadas</button>
                                                    </div>
                                                    <p class="emp-ayuda"><i class="fa fa-info-circle"></i>Vuelve a correr las migraciones marcadas, en orden, sin cambiar la versión de la base. Sirve cuando a la base le falta algo de una migración con número menor que su versión (CI3 no las vuelve a mirar). Son seguras de repetir: si lo suyo ya está, no cambian nada. Se detiene en la primera que falle.</p>
                                                    <div class="table-responsive emp-tabla mig-sistema-lista">
                                                        <table class="table table-hover mig-tabla">
                                                            <thead><tr><th style="width:34px"><input type="checkbox" id="migMarcarTodas" title="Marcar o desmarcar todas"></th><th>Migración</th><th>En esta base</th></tr></thead>
                                                            <tbody id="cuerpoMigSistema"></tbody>
                                                        </table>
                                                    </div>
                                                </div>
                                                <div class="table-responsive emp-tabla">
                                                    <table class="table table-hover mig-tabla">
                                                        <thead><tr><th>Fecha</th><th>Migración</th><th>Resultado</th><th>Origen</th><th class="text-right">Duración</th><th>Usuario</th><th class="text-right"></th></tr></thead>
                                                        <tbody id="cuerpoMigraciones">
                                                            <tr><td colspan="7" class="emp-vacio"><i class="fa fa-spinner fa-spin"></i> Cargando…</td></tr>
                                                        </tbody>
                                                    </table>
                                                </div>
                                                <p class="emp-nota" id="migNota"></p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($es_superusuario)) : ?>
                            <!-- v1.80.0 (pedido del usuario): registro del servidor (application/logs), solo el superusuario. Configuraciones::registros -->
                            <div id="registros" class="tab">
                                <div class="row">
                                    <div class="col-md-12">
                                        <div class="config-card">
                                            <div class="panel-heading emp-cabecera">
                                                <h3 class="panel-title"><i class="fa fa-list-alt"></i>Registros del servidor <?php cfg_info("Lo que el sistema anota cuando algo falla: el error, la hora y, desde la versión 1.80.0, la empresa, el usuario, la pantalla y la IP.\nSirve para saber qué pasó cuando una pantalla solo dice \"error\".\nSe ven todas las empresas de este servidor: con \"Solo esta empresa\" se filtra la actual.\nSolo lo ve el superusuario (rol 1 de la intranet)."); ?></h3>
                                                <div>
                                                    <button type="button" class="btn btn-default btn-sm" id="btnRecargarRegistros"><i class="fa fa-refresh"></i> Actualizar</button>
                                                </div>
                                            </div>
                                            <div class="panel-body">
                                                <div class="reg-filtros">
                                                    <label>Día <select class="form-control" id="regFecha"></select></label>
                                                    <label>Mostrar <select class="form-control" id="regNivel"><option value="ERROR">Solo errores</option><option value="todos">Todo</option></select></label>
                                                    <label>Empresa <select class="form-control" id="regEmpresa"><option value="todas">Todas</option><option value="esta">Solo esta empresa</option></select></label>
                                                    <label class="reg-buscar">Buscar <input type="search" class="form-control" id="regBuscar" placeholder="Texto, usuario, pantalla…" maxlength="100"></label>
                                                </div>
                                                <p class="emp-nota" id="regNota"></p>
                                                <div id="regLista" class="reg-lista"><div class="emp-vacio"><i class="fa fa-spinner fa-spin"></i> Cargando…</div></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>
                            <div class="modal-footer t-config-footer">
                                <button type="button" onclick="location.reload();" class="btn btn-default">Cancelar</button>
                                <button type="submit" form="configForm" class="btn btn-primary"><i class="fa fa-check"></i> Grabar</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Configuraciones > Datos de la Empresa: datos de una empresa -->
<div class="modal fade" id="modalEmpresa" tabindex="-1" role="dialog" aria-labelledby="tituloModalEmpresa">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="tituloModalEmpresa"><i class="fa fa-building-o"></i> Datos de la empresa</h4>
            </div>
            <div class="modal-body emp-form">
                <p class="emp-ayuda" id="ayudaModalEmpresa"></p>
                <div class="row">
                    <div class="col-sm-4 form-group"><label>RUT</label><input type="text" class="form-control" data-campo="rut_empresa" maxlength="10"></div>
                    <div class="col-sm-2 form-group"><label>DV</label><input type="text" class="form-control" data-campo="dv_empresa" maxlength="1"></div>
                    <div class="col-sm-6 form-group"><label>Razón social</label><input type="text" class="form-control" data-campo="razon_social"></div>
                    <div class="col-sm-3 form-group"><label>Nombre fantasía</label><input type="text" class="form-control" data-campo="nombre_fantasia"></div>
                    <div class="col-sm-3 form-group"><label>Código act. económica</label><input type="text" class="form-control" data-campo="codigo_actividad_economica"></div>
                    <div class="col-sm-6 form-group"><label>Giro</label><input type="text" class="form-control" data-campo="giro"></div>
                    <div class="col-sm-12 form-group"><label>Dirección</label><input type="text" class="form-control" data-campo="direccion_empresa"></div>
                    <div class="col-sm-4 form-group"><label>Comuna</label><select class="form-control" data-campo="id_comuna"></select></div>
                    <div class="col-sm-4 form-group"><label>Correo</label><input type="email" class="form-control" data-campo="mail"></div>
                    <div class="col-sm-4 form-group"><label>Teléfono</label><input type="text" class="form-control" data-campo="telefono"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" id="btnGuardarEmpresa"><i class="fa fa-check"></i> Grabar</button>
            </div>
        </div>
    </div>
</div>

<!-- Configuraciones > Datos de la Empresa: sucursales de una empresa (de la intranet) -->
<div class="modal fade" id="modalSucursales" tabindex="-1" role="dialog" aria-labelledby="tituloModalSucursales">
    <div class="modal-dialog emp-modal-ancho" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="tituloModalSucursales"><i class="fa fa-map-marker"></i> Sucursales</h4>
            </div>
            <div class="modal-body">
                <p class="emp-ayuda"><i class="fa fa-info-circle"></i> Las sucursales y sus datos vienen de la intranet. Aquí solo se completa el código SII de la sucursal (si la intranet no lo trae) y la comuna (si no calza con las comunas del sistema). Los cambios se guardan al instante.</p>
                <div class="table-responsive">
                    <table class="table emp-sucursales">
                        <thead>
                            <tr>
                                <th>Sucursal</th>
                                <th>Dirección</th>
                                <th>Comuna</th>
                                <th>Teléfono</th>
                                <th>Código SII</th>
                                <th class="text-center">Cajas</th>
                                <th class="text-center">Vigente</th>
                            </tr>
                        </thead>
                        <tbody id="cuerpoSucursales"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<style>
    /* Datos de la Empresa: empresas y sucursales */
    .t-config .emp-cabecera { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px; }
    .t-config .emp-cabecera .btn i { margin-right: 4px; color: inherit; }
    .emp-tabla { margin: 0; border: 0; }
    .emp-tabla th, .emp-sucursales th { font-size: 12px; text-transform: uppercase; letter-spacing: .3px; color: var(--t-texto-suave); white-space: nowrap; }
    .emp-tabla td, .emp-sucursales td { vertical-align: middle !important; }
    .emp-nombre { font-weight: 600; color: var(--t-texto-fuerte); }
    .emp-rut { white-space: nowrap; }
    .emp-sub { display: block; font-size: 12px; color: var(--t-texto-tenue); }
    .emp-chip { display: inline-block; padding: 1px 8px; border-radius: 10px; font-size: 11px; font-weight: 600; white-space: nowrap; border: 1px solid var(--t-borde); background: var(--t-oscuro-fondo-alt, #f6f7f9); color: var(--t-texto-tenue); }
    .emp-chip.ok { background: var(--t-primario-suave); color: var(--t-enlace, var(--t-primario-osc)); border-color: var(--t-primario-borde); }
    .emp-chip.aviso { background: var(--t-aviso-fondo, #fff7e0); color: var(--t-oscuro-aviso, #8a6200); border-color: #f0dc9c; }
    .emp-acciones { white-space: nowrap; text-align: right; }
    .emp-acciones .btn { margin-left: 4px; }
    .emp-acciones .btn i { margin-right: 3px; color: inherit; }
    .emp-vacio { padding: 26px 10px !important; text-align: center; color: var(--t-texto-tenue); }
    .emp-nota { margin: 10px 0 0; font-size: 12px; color: var(--t-texto-tenue); }
    .emp-nota i { margin-right: 4px; }
    .emp-ayuda { font-size: 13px; color: var(--t-texto-tenue); margin-bottom: 14px; }
    .emp-ayuda i { margin-right: 4px; }
    .emp-form label { font-size: 12px; color: var(--t-texto-suave); text-transform: uppercase; letter-spacing: .3px; }
    .emp-form .form-control[disabled] { background: var(--t-fondo-alt); color: var(--t-texto); cursor: not-allowed; }
    .emp-form .emp-de-intranet { margin-left: 6px; font-size: 10px; text-transform: none; letter-spacing: 0; color: var(--t-enlace, var(--t-primario-osc)); }
    .emp-sucursales tr.emp-no-vigente td { color: var(--t-texto-tenue); background: var(--t-fondo-alt); }
    .emp-sucursales select.form-control, .emp-sucursales input.form-control { height: 32px; padding: 4px 8px; min-width: 150px; }
    .emp-sucursales input.emp-codigo { min-width: 110px; max-width: 130px; }
    .emp-modal-ancho { width: 96%; max-width: 1100px; }
    /* 04-12-2026: Configuraciones > Comandas a cocina */
    .cmd-todos { display: flex; align-items: center; flex-wrap: wrap; gap: 10px; padding: 10px 12px; margin-bottom: 14px; border: 1px solid var(--t-borde); border-radius: 8px; background: var(--t-fondo-alt); }
    .cmd-todos label { margin: 0; font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: .3px; color: var(--t-texto-suave); }
    .cmd-todos select.form-control { width: auto; min-width: 200px; height: 32px; padding: 4px 8px; }
    .cmd-todos .btn { margin-top: 0; }
    .cmd-todos .cmd-sub { text-transform: none; letter-spacing: 0; font-weight: 400; color: var(--t-texto-tenue); }
    #cuerpoComandas select.form-control { height: 32px; padding: 4px 8px; max-width: 240px; }
    /* v1.80.0: Configuraciones > Registros */
    .reg-filtros { display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; margin-bottom: 10px; }
    .reg-filtros label { display: flex; flex-direction: column; gap: 4px; margin: 0; font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .3px; color: var(--t-texto-suave); }
    .reg-filtros .form-control { height: 34px; min-width: 150px; text-transform: none; letter-spacing: 0; font-weight: 400; }
    .reg-filtros .reg-buscar { flex: 1 1 220px; }
    .reg-lista { display: flex; flex-direction: column; gap: 8px; }
    .reg-item { border: 1px solid var(--t-borde); border-left: 4px solid #d97706; border-radius: 8px; padding: 8px 12px; background: #fff; }
    .reg-item.error { border-left-color: #b91c1c; }
    .reg-item.debug, .reg-item.info { border-left-color: #94a3b8; }
    .reg-cabeza { display: flex; flex-wrap: wrap; gap: 6px 10px; align-items: center; font-size: 12px; color: var(--t-texto-suave); margin-bottom: 4px; }
    .reg-cabeza b { color: var(--t-texto); }
    .reg-chip { border: 1px solid var(--t-borde); border-radius: 10px; padding: 0 8px; background: var(--t-fondo-alt); color: var(--t-texto); }
    .reg-item pre { margin: 0; white-space: pre-wrap; word-break: break-word; font-size: 12px; background: transparent; border: 0; padding: 0; max-height: 220px; overflow: auto; color: #000; }
    /* 04-12-2026: Configuraciones > Migraciones */
    .mig-resumen { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 14px; }
    .mig-dato { flex: 1 1 135px; border: 1px solid var(--t-borde); border-radius: 8px; padding: 10px 12px; background: var(--t-fondo-alt); }
    .mig-dato b { display: block; font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .3px; color: var(--t-texto-suave); margin-bottom: 2px; }
    .mig-dato span { font-size: 15px; font-weight: 600; color: var(--t-texto); word-break: break-all; }
    .mig-tabla td.mig-archivo { font-family: Menlo, Consolas, monospace; font-size: 12px; word-break: break-all; }
    .mig-tabla tr.mig-detalle td { background: var(--t-fondo-alt); white-space: normal; }
    .mig-tabla tr.mig-detalle pre { margin: 6px 0 0; max-height: 260px; overflow: auto; white-space: pre-wrap; word-break: break-word; font-size: 12px; }
    .mig-tabla tr.mig-detalle dl { margin: 0; display: grid; grid-template-columns: max-content 1fr; gap: 2px 12px; font-size: 12px; }
    .mig-tabla tr.mig-detalle dt { color: var(--t-texto-suave); font-weight: 600; }
    .mig-tabla tr.mig-detalle dd { margin: 0; word-break: break-all; }
    .emp-chip.error { background: #fdecec; color: #b91c1c; border-color: #f3b4b4; }
    .mig-sistema { border: 1px solid var(--t-borde); border-radius: 8px; padding: 12px 14px; margin-bottom: 16px; }
    .mig-sistema-cabecera { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px; margin-bottom: 6px; }
    .mig-sistema-cabecera h4 { margin: 0; font-size: 14px; font-weight: 600; }
    .mig-sistema-cabecera h4 i { margin-right: 6px; }
    .mig-sistema-lista { max-height: 360px; overflow-y: auto; }
    .mig-sistema-lista thead th { position: sticky; top: 0; background: var(--t-superficie, #fff); z-index: 1; }
    .mig-sistema-lista input[type="checkbox"] { width: 16px; height: 16px; margin: 0; cursor: pointer; accent-color: var(--t-primario); }
    .mig-sistema-lista tr.mig-marcada td { background: var(--t-primario-suave, #eef6ee); }
    @media (max-width: 767px) { .emp-modal-ancho { width: auto; margin: 10px; } .emp-acciones { white-space: normal; } }
</style>





<style>
    /* Configuraciones: pestañas, tarjetas por tema y barra de grabado fija. Todo acotado a .t-config (solo estilos) */
    .t-config { padding-top: 0; }
    .t-config > .row > div > .panel-body { padding: 0; }
    .t-config .panel-success.lobidisable > .panel-body { padding: 0 18px 0; }

    /* Pestañas con subrayado, como el resto del sistema; en móvil se desplazan horizontalmente */
    .t-config .tabs {
        display: flex; gap: 2px; margin: 0 -18px 20px; padding: 0 10px; border-bottom: 1px solid var(--t-borde);
        overflow-x: auto; -webkit-overflow-scrolling: touch; scrollbar-width: none;
    }
    .t-config .tabs::-webkit-scrollbar { display: none; }
    .t-config .tablink {
        flex: 0 0 auto; background: none; border: 0; border-bottom: 2px solid transparent; border-radius: 0;
        padding: 13px 14px 11px; margin-bottom: -1px; font-size: 14px; font-weight: 600; color: var(--t-texto-suave);
        cursor: pointer; white-space: nowrap; transition: color .15s, border-color .15s;
    }
    .t-config .tablink i { margin-right: 6px; color: var(--t-texto-tenue); }
    .t-config .tablink:hover { color: var(--t-texto); }
    .t-config .tablink.active { color: var(--t-enlace, var(--t-primario)); border-bottom-color: var(--t-primario); }
    .t-config .tablink.active i { color: var(--t-enlace, var(--t-primario)); }
    .t-config .tablink:focus { outline: none; }
    .t-config .tablink:focus-visible { box-shadow: inset 0 0 0 2px rgba(180, 67, 46, .25); }

    .t-config .tab { display: none; animation: tConfigEntrada .25s ease; }
    .t-config .tab.active { display: block; }
    @keyframes tConfigEntrada { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: none; } }
    .t-config-intro { margin: -6px 0 16px; font-size: 13px; color: var(--t-texto-tenue); }
    .t-config-intro i { margin-right: 4px; }

    /* Tarjetas de configuración */
    .t-config .config-card {
        background: var(--t-superficie, #fff); border: 1px solid var(--t-borde); border-radius: var(--t-radio); box-shadow: var(--t-sombra);
        margin-bottom: 18px; align-self: start;
    }
    .t-config .config-grid .config-card { margin-bottom: 0; }
    .t-config .config-card > .panel-heading {
        background: var(--t-fondo-alt); border-bottom: 1px solid var(--t-borde-suave); padding: 11px 16px; border-radius: var(--t-radio) var(--t-radio) 0 0;
    }
    .t-config .config-card .panel-title {
        margin: 0; font-size: 12px; font-weight: 700; color: var(--t-texto-suave); text-transform: uppercase; letter-spacing: .4px;
    }
    .t-config .config-card .panel-title i { margin-right: 6px; color: var(--t-enlace, var(--t-primario)); font-size: 14px; }
    .t-config .config-card > .panel-body { padding: 10px 16px 14px; }

    /* Cada casilla es una fila clicable */
    .t-config .config-card label {
        display: flex; align-items: flex-start; gap: 10px; margin: 0; padding: 8px 6px; font-size: 13px; font-weight: 500;
        color: var(--t-texto); cursor: pointer; border-radius: var(--t-radio-sm); line-height: 1.35; transition: background-color .15s;
    }
    .t-config .config-card label:hover { background: var(--t-primario-suave); }
    .t-config .config-card input[type="checkbox"], .t-config .config-card input[type="radio"] {
        flex: 0 0 auto; width: 16px; height: 16px; margin: 1px 0 0; accent-color: var(--t-primario); cursor: pointer;
    }
    .t-config .config-card hr { margin: 10px 0; }
    .t-config .config-card h4 { margin: 4px 0 12px; font-size: 12px; font-weight: 700; color: var(--t-texto-suave); text-transform: uppercase; letter-spacing: .4px; }

    /* Campos de texto y selects: la etiqueta vuelve a ser un título pequeño, sin fila clicable */
    .t-config .form-group { margin: 6px 0 12px; }
    .t-config .form-group > label,
    .t-config .config-card .form-group > label {
        display: block; padding: 0; margin-bottom: 5px; font-size: 12px; font-weight: 700; color: var(--t-texto-suave);
        text-transform: uppercase; letter-spacing: .3px; cursor: default; background: none;
    }
    .t-config .form-group > label:hover { background: none; }
    .t-config .config-card .form-group label[style] { display: inline-flex; padding: 6px 10px; text-transform: none; font-size: 13px;
        border: 1px solid var(--t-borde); border-radius: var(--t-radio-sm); color: var(--t-texto); cursor: pointer; }
    .t-config .help-block { font-size: 12px; color: var(--t-texto-tenue); margin: 5px 0 0; }

    /* v1.29.1: cada opción con su botón (i): la explicación sale en una burbuja (js.php > cfgInfo) */
    .t-config .cfg-fila { display: flex; align-items: flex-start; gap: 2px; }
    .t-config .cfg-fila > label { flex: 1 1 auto; min-width: 0; }
    .t-config .cfg-fila > .cfg-info { margin-top: 7px; }
    .t-config .cfg-fila.cfg-boton { align-items: center; gap: 6px; margin: 8px 0 4px; }
    .t-config .cfg-fila.cfg-boton > .cfg-info { margin-top: 0; }
    .t-config .form-group > label.cfg-titulo { display: flex; align-items: center; gap: 6px; }
    .t-config .cfg-subtitulo { display: flex; align-items: center; gap: 6px; margin: 12px 6px 2px; font-size: 12px; font-weight: 700;
        color: var(--t-texto-suave); text-transform: uppercase; letter-spacing: .3px; }
    .t-config .panel-title .cfg-info { margin-left: 6px; text-transform: none; letter-spacing: 0; }
    .cfg-info {
        flex: 0 0 auto; display: inline-flex; align-items: center; justify-content: center; width: 20px; height: 20px; padding: 0;
        border-radius: 50%; border: 1.5px solid var(--t-primario, #15803D); background: transparent; color: var(--t-enlace, var(--t-primario, #15803D));
        font-size: 11px; line-height: 1; cursor: help; vertical-align: middle; transition: background-color .15s, color .15s;
    }
    .t-config .panel-title .cfg-info i { margin: 0; font-size: 11px; color: inherit; }
    .cfg-info:hover, .cfg-info[aria-expanded="true"] { background: var(--t-primario, #15803D); color: #fff; }
    .cfg-info:focus-visible { outline: 2px solid var(--t-primario, #15803D); outline-offset: 2px; }
    #cfgBurbuja {
        position: fixed; z-index: 3000; max-width: min(340px, calc(100vw - 24px)); padding: 10px 13px; border-radius: 10px;
        background: #1f2937; color: #f9fafb; font-size: 13px; font-weight: 400; line-height: 1.5; text-transform: none; letter-spacing: 0;
        white-space: pre-line; box-shadow: 0 10px 30px rgba(0, 0, 0, .25); pointer-events: none; opacity: 0; transition: opacity .12s;
    }
    #cfgBurbuja.visible { opacity: 1; }
    @media (prefers-reduced-motion: reduce) { #cfgBurbuja { transition: none; } }
    .t-config .p { font-size: 12px; color: var(--t-texto-tenue); margin: 6px 0 0; }

    .t-config .btn-orange {
        background: var(--t-superficie, #fff); color: var(--t-texto); border: 1px solid var(--t-borde, #EADFD2); border-radius: var(--t-radio-sm);
        padding: 6px 12px; font-weight: 600; font-size: 12px; margin-top: 6px;
    }
    .t-config .btn-orange:hover { border-color: var(--t-primario); color: var(--t-enlace, var(--t-primario)); }

    /* Grilla de tarjetas: se acomodan fila por fila sin huecos */
    /* Mosaico en columnas: cada tarjeta ocupa su alto real y la siguiente se ubica justo debajo, sin huecos */
    .t-config .config-grid { display: block; column-count: 3; column-gap: 18px; }
    .t-config .config-grid > .config-card { display: inline-block; width: 100%; vertical-align: top; -webkit-column-break-inside: avoid; break-inside: avoid; page-break-inside: avoid; margin: 0 0 18px !important; }

    /* Folios */
    .t-config #tablaFoliosDte { margin-bottom: 0; }
    .t-config #tablaFoliosDte th { font-size: 12px; text-transform: uppercase; letter-spacing: .3px; color: var(--t-texto-suave); }

    /* Barra de grabado: queda visible al bajar por la página */
    .t-config .t-config-footer {
        position: sticky; bottom: 0; z-index: 5; display: flex; justify-content: flex-end; gap: 8px; flex-wrap: wrap;
        margin: 20px -18px 0; padding: 12px 18px; background: rgba(248, 250, 253, .97); border-top: 1px solid var(--t-borde);
        border-radius: 0 0 var(--t-radio) var(--t-radio); text-align: right;
    }
    .t-config .t-config-footer .btn { min-width: 120px; }
    .t-config .t-config-footer .btn i { margin-right: 4px; }

    /* Indicador de conexión: tarjeta compacta dentro del encabezado de la página (sobre la foto) */
    .content-header .config-db-indicator {
        margin-left: auto; flex: 0 1 auto; display: flex; flex-direction: column; gap: 3px; min-width: 220px; max-width: 360px;
        padding: 10px 16px; border-radius: 14px; font-size: 12px; color: #fff;
        background: rgba(255, 255, 255, .14); border: 1px solid rgba(255, 255, 255, .28);
        -webkit-backdrop-filter: blur(6px); backdrop-filter: blur(6px);
    }
    .content-header .config-db-indicator__title { font-size: 11px; font-weight: 700; color: var(--t-mostaza, #E3B04B); text-transform: uppercase; letter-spacing: .6px; margin-bottom: 2px; }
    .content-header .config-db-indicator__title i { margin-right: 4px; }
    .content-header .config-db-indicator__row { display: flex; gap: 6px; }
    .content-header .config-db-indicator__label { font-weight: 600; color: #EAD9C2; }
    .content-header .config-db-indicator__value { font-weight: 600; color: #fff; word-break: break-word; }

    /* Mismo mosaico en las otras pestañas (Valores por defecto, Facturación, Empresa): las tarjetas en col-md-6
       se apilan por columnas sin huecos; las de ancho completo (col-md-12) ocupan las dos columnas */
    @media (min-width: 992px) {
        .t-config .tab > .row { display: block; column-count: 2; column-gap: 18px; margin: 0; }
        .t-config .tab > .row > [class*="col-md-"] {
            float: none; display: inline-block; width: 100%; vertical-align: top; padding: 0;
            -webkit-column-break-inside: avoid; break-inside: avoid; page-break-inside: avoid;
        }
        .t-config .tab > .row > .col-md-12 { -webkit-column-span: all; column-span: all; display: block; }
        .t-config .tab > .row > [class*="col-md-"] > .config-card { margin: 0 0 18px; }
    }
    /* Facturación: dos columnas fijas (izquierda y derecha) y Folios a todo el ancho, sin huecos */
    @media (min-width: 992px) {
        .t-config .tab > .row.t-dos-columnas { column-count: auto; display: flex; flex-wrap: wrap; align-items: flex-start; gap: 0 18px; }
        /* Bootstrap 3 pone ::before/::after (clearfix) en .row: con flex ocupan lugar y empujan la columna derecha abajo */
        .t-config .tab > .row.t-dos-columnas::before,
        .t-config .tab > .row.t-dos-columnas::after { display: none; content: none; }
        .t-config .tab > .row.t-dos-columnas > .col-md-6 { flex: 1 1 0; min-width: 0; width: auto; display: block; }
        .t-config .tab > .row.t-dos-columnas > .col-md-12 { flex: 0 0 100%; width: 100%; display: block; }
    }
    /* ===== v1.118.0 (pedido del usuario: "ordenar y cambiar el diseño" de General, Valores por defecto, Sucursales y Facturación) ===== */
    /* Encabezado de cada tarjeta: título en texto normal con el ícono en un cuadrito */
    .t-config .config-card > .panel-heading { background: var(--t-superficie, #fff); padding: 12px 16px; }
    .t-config .config-card .panel-title { display: flex; align-items: center; gap: 9px; font-size: 14px; font-weight: 700; color: var(--t-texto, #1f2937);
        text-transform: none; letter-spacing: 0; }
    .t-config .config-card .panel-title > i:first-child { flex: 0 0 auto; width: 30px; height: 30px; margin: 0; border-radius: 9px; display: inline-flex;
        align-items: center; justify-content: center; font-size: 14px; background: var(--t-primario-suave, #E8F5EC); color: var(--t-enlace, var(--t-primario)); }
    .t-config .config-card .panel-title .cfg-info { margin-left: 2px; }
    .t-config .config-card .emp-cabecera { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; }
    /* Las casillas de opciones como interruptores (mismo aspecto que en el resto del sistema). Siguen siendo casillas:
       guardan igual. Solo las de las filas de opciones (.cfg-fila), no las de las tablas */
    .t-config .cfg-fila > label { align-items: center; }
    .t-config .cfg-fila > label > input[type="checkbox"] {
        -webkit-appearance: none; appearance: none; flex: 0 0 36px; width: 36px; height: 21px; margin: 0; border-radius: 999px; cursor: pointer;
        background: #CBD5E1 radial-gradient(circle at 10.5px 50%, #fff 7.5px, transparent 8px) no-repeat;
        box-shadow: inset 0 0 0 1px rgba(15, 23, 42, .06); transition: background-color .18s;
    }
    .t-config .cfg-fila > label > input[type="checkbox"]:checked {
        background: var(--t-primario, #15803D) radial-gradient(circle at 25.5px 50%, #fff 7.5px, transparent 8px) no-repeat;
    }
    .t-config .cfg-fila > label > input[type="checkbox"]:focus-visible { outline: 2px solid var(--t-primario, #15803D); outline-offset: 2px; }
    .t-config .cfg-fila > label > input[type="checkbox"]:disabled { opacity: .5; cursor: not-allowed; }
    @media (prefers-reduced-motion: reduce) { .t-config .cfg-fila > label > input[type="checkbox"] { transition: none; } }
    /* General: secciones con título */
    /* Dentro de cada sección, filas parejas de tres tarjetas (el mosaico por columnas dejaba una columna vacía) */
    .t-config .cfg-seccion > .config-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 18px; align-items: start; column-count: auto; margin-bottom: 18px; }
    .t-config .cfg-seccion > .config-grid > .config-card { margin: 0 !important; }
    .t-config .cfg-seccion > .config-grid > style { display: none; }
    @media (max-width: 1199px) { .t-config .cfg-seccion > .config-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (max-width: 767px) { .t-config .cfg-seccion > .config-grid { grid-template-columns: minmax(0, 1fr); } }
    .t-config .cfg-seccion + .cfg-seccion { margin-top: 8px; }
    .t-config .cfg-seccion-titulo { display: flex; align-items: center; gap: 12px; margin: 2px 0 14px; padding-bottom: 10px; border-bottom: 1px dashed var(--t-borde); }
    .t-config .cfg-seccion-titulo > i { flex: 0 0 auto; width: 36px; height: 36px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center;
        background: var(--t-primario, #15803D); color: #fff; font-size: 15px; }
    .t-config .cfg-seccion-titulo b { display: block; font-size: 15px; color: var(--t-texto, #1f2937); }
    .t-config .cfg-seccion-titulo small { display: block; font-size: 12px; color: var(--t-texto-tenue); margin-top: 1px; }
    /* Valores por defecto, Sucursales y Facturación: una tarjeta bajo otra y, donde van juntas, de a dos */
    .t-config .cfg-pila > [class*="col-md-"], .t-config .cfg-par > [class*="col-md-"] { float: none; width: auto; padding: 0; min-height: 0; }
    .t-config .cfg-pila > .col-md-12 > .config-card, .t-config .cfg-par > [class*="col-md-"] > .config-card { margin: 0 0 18px; }
    .t-config .cfg-par { display: flex; gap: 18px; align-items: stretch; }
    .t-config .cfg-par > [class*="col-md-"] { flex: 1 1 0; min-width: 0; display: flex; flex-direction: column; }
    .t-config .cfg-par > [class*="col-md-"] > .config-card { flex: 1 1 auto; align-self: stretch; }
    .t-config .cfg-pila > .col-md-12 > .config-card { align-self: auto; }
    @media (max-width: 991px) { .t-config .cfg-par { display: block; } }
    /* Campos en columnas (Ventas) y casillas de a dos (Inventario) */
    .t-config .cfg-campos { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 0 18px; }
    .t-config .cfg-casillas { display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 0 18px; }
    .t-config .cfg-casillas::before, .t-config .cfg-casillas::after { display: none; content: none; }   /* clearfix de .panel-body */
    .t-config .cfg-nota { display: flex; gap: 8px; align-items: flex-start; margin: 0 0 16px; padding: 10px 14px; border-radius: 10px; font-size: 13px;
        background: var(--t-fondo-alt, #F8FAFC); border: 1px solid var(--t-borde); color: var(--t-texto-suave); }
    .t-config .cfg-nota i { margin-top: 2px; color: var(--t-enlace, var(--t-primario)); }

    /* v1.118.0: Migraciones con error y su SQL */
    .t-config .mig-errores { border: 1px solid var(--t-borde); border-radius: 12px; padding: 12px 14px; margin: 0 0 16px; background: var(--t-superficie, #fff); }
    .t-config .mig-errores.hay { border-color: #FCA5A5; background: #FFF7F7; }
    .t-config .mig-errores-cabecera { display: flex; align-items: center; gap: 8px; margin-bottom: 8px; }
    .t-config .mig-errores-cabecera h4 { margin: 0; font-size: 13px; font-weight: 700; text-transform: none; letter-spacing: 0; color: var(--t-texto); }
    .t-config .mig-errores-cabecera h4 i { color: #B91C1C; margin-right: 4px; }
    .t-config .mig-errores:not(.hay) .mig-errores-cabecera h4 i { color: var(--t-primario); }
    .t-config .mig-error { border-top: 1px solid var(--t-borde-suave, #eee); padding: 10px 0; }
    .t-config .mig-error:first-child { border-top: 0; }
    .t-config .mig-error.ajena .mig-archivo { color: var(--t-texto-tenue); }
    .t-config .mig-error.ajena .emp-nota { margin-top: 6px; }
    .t-config .mig-error.ajena pre.mig-error-msg { border-color: var(--t-borde); background: #F8FAFC; color: var(--t-texto-tenue); }
    .t-config .mig-error-fila { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
    .t-config .mig-error-fila .mig-archivo { font-weight: 700; font-family: monospace; font-size: 12.5px; flex: 1 1 260px; word-break: break-all; }
    .t-config .mig-error-fila small { color: var(--t-texto-tenue); }
    .t-config pre.mig-error-msg { margin: 6px 0 0; padding: 8px 10px; border-radius: 8px; border: 1px solid #FECACA; background: #FEF2F2; color: #991B1B;
        font-size: 12px; white-space: pre-wrap; word-break: break-word; max-height: 110px; overflow: auto; }
    .t-config .mig-sql { margin-top: 10px; }
    .t-config .mig-sql textarea { width: 100%; min-height: 220px; font-family: monospace; font-size: 12px; line-height: 1.45; border: 1px solid var(--t-borde);
        border-radius: 8px; padding: 10px 12px; background: #0f172a; color: #e2e8f0; resize: vertical; }
    .t-config .mig-sql-barra { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-top: 6px; font-size: 12px; color: var(--t-texto-suave); }
    .t-config .mig-sql-barra .btn { margin: 0; }
    @media (max-width: 1199px) { .t-config .config-grid { column-count: 2; } }
    @media (max-width: 767px) {
        .t-config .config-grid { column-count: 1; }
        .t-config .config-grid > .config-card { margin-bottom: 14px !important; }
        .t-config .panel-success.lobidisable > .panel-body { padding: 0 12px; }
        .t-config .tabs { margin: 0 -12px 16px; }
        .t-config .t-config-footer { margin: 16px -12px 0; padding: 10px 12px; }
        .t-config .t-config-footer .btn { flex: 1 1 0; min-width: 0; }
        .content-header { flex-wrap: wrap; }
        .content-header .config-db-indicator { margin: 12px 0 0; max-width: none; width: 100%; }
    }
</style>
