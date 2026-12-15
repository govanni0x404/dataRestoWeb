-- v1.64.0: datos para las pruebas (abrir la Caja, rol cocinero) (SOLO en una copia de la base de pruebas, nunca en producción).
-- Desde el 04-12-2026 abrir la Caja exige elegir una caja de Control de cajas de una sucursal de la empresa; en un local
-- real las dos cosas llegan de la intranet. La copia no tiene intranet: se crean una sucursal (889) y su caja.
INSERT INTO empresa_sucursal (id_empresa, id_cliente_intranet, id_sucursal_intranet, nombre_sucursal, casa_matriz, vigente)
SELECT 1, 1251, 889, 'SUCURSAL PRUEBAS', true, true WHERE NOT EXISTS (SELECT 1 FROM empresa_sucursal WHERE id_sucursal_intranet = 889);
INSERT INTO control_caja (id_control_caja_web, id_sucursal, id_sucursal_intranet, caja_n, nombre_caja, vigente, id_software, id_bodega, id_lprecio)
SELECT 991, 889, 889, 1, 'CAJA PRUEBAS', true, 24, 0, 0 WHERE NOT EXISTS (SELECT 1 FROM control_caja WHERE id_control_caja_web = 991);
UPDATE control_caja SET id_sucursal = 889, id_sucursal_intranet = 889 WHERE id_control_caja_web = 991;

-- v1.65.4: lo que piden tests/privilegios_test.php y tests/recetas_unidades_test.php (antes fallaban por la base, no por el código):
-- el rol 9 COCINERO con su usuario 2 (solo el módulo Cocina) y "Producir sin stock" apagada.
INSERT INTO rol (id_rol, nombre_rol) SELECT 9, 'COCINERO' WHERE NOT EXISTS (SELECT 1 FROM rol WHERE id_rol = 9);
INSERT INTO usuario (id_usuario, nombre_usuario, clave, esadmin, esgarzon, id_rol, vigente)
SELECT 2, 'COCINERO', 'cocinero-prueba-2', false, false, 9, true WHERE NOT EXISTS (SELECT 1 FROM usuario WHERE id_usuario = 2);
INSERT INTO permiso_web (id_rol, modulo, autoriza) SELECT 9, 'Cocina', true WHERE NOT EXISTS (SELECT 1 FROM permiso_web WHERE id_rol = 9 AND modulo = 'Cocina');
UPDATE configuracion SET produccion_sin_stock_web = false;

-- 15-12-2026 (v1.97.0): datos ficticios para que toda la batería (php tests/todas.php URL COPIA) pruebe de verdad en una
-- base vacía. Antes fallaban por la base, no por el código: consultas_sesion (precios y agregados), agregados_mesa,
-- agregados_extras_categorias y tablas_union (4-5 productos simples), menu_id_menu (un menú de la Carta), privilegios
-- (el usuario 2 debe ser el COCINERO) y garzones (un agente de impresión conectado). Se puede cargar varias veces.

-- El usuario 2 es el cocinero de privilegios_test.php aunque la base lo traiga con otro rol
UPDATE usuario SET id_rol = 9, esadmin = false, esgarzon = false, vigente = true, pin_garzon_web = NULL WHERE id_usuario = 2;

-- 6 productos simples con precio en las dos listas (familia 1, destino de impresión 1), sin inventario
INSERT INTO producto (nombre_producto, cbarra, impto_iva, impto_ila, id_familia, id_umedida, id_dimpresion, inventariable, vigente, venta_publico,
	permitir_venta_sin_precio, ver_en_dispositivos_moviles)
SELECT 'PRUEBA BATERIA ' || n, 'PBAT' || n, 2, 1, 1, 1, 1, false, true, true, false, true FROM generate_series(1, 6) n
WHERE NOT EXISTS (SELECT 1 FROM producto WHERE cbarra = 'PBAT' || n);
-- 2 productos que se usan como agregados
INSERT INTO producto (nombre_producto, cbarra, impto_iva, impto_ila, id_familia, id_umedida, id_dimpresion, inventariable, vigente, venta_publico,
	permitir_venta_sin_precio, ver_en_dispositivos_moviles)
SELECT 'AGREGADO BATERIA ' || n, 'PBATAG' || n, 2, 1, 1, 1, 1, false, true, true, false, true FROM generate_series(1, 2) n
WHERE NOT EXISTS (SELECT 1 FROM producto WHERE cbarra = 'PBATAG' || n);
-- Precio $2.500 (neto 2.101 + IVA 399) en cada lista de precios
INSERT INTO detalle_lprecio (id_producto, id_lprecio, neto, iva, ila, total)
SELECT p.id_producto, l.id_lprecio, 2101, 399, 0, 2500 FROM producto p CROSS JOIN lprecio l
WHERE p.cbarra LIKE 'PBAT%' AND NOT EXISTS (SELECT 1 FROM detalle_lprecio d WHERE d.id_producto = p.id_producto AND d.id_lprecio = l.id_lprecio);
UPDATE detalle_lprecio d SET neto = 2101, iva = 399, ila = 0, total = 2500 FROM producto p WHERE p.id_producto = d.id_producto AND p.cbarra LIKE 'PBAT%';

-- Los 2 agregados del producto PRUEBA BATERIA 1 ($300 cada uno)
UPDATE producto SET con_agregado = true WHERE cbarra = 'PBAT1';
INSERT INTO agregados (id_producto, cantidad, vigente, id_producto_maestro, valor)
SELECT ag.id_producto, 1, true, m.id_producto, 300 FROM producto ag, producto m
WHERE ag.cbarra IN ('PBATAG1', 'PBATAG2') AND m.cbarra = 'PBAT1'
	AND NOT EXISTS (SELECT 1 FROM agregados a WHERE a.id_producto = ag.id_producto AND a.id_producto_maestro = m.id_producto);

-- Un menú de la Carta: MENU BATERIA con la categoría PLATO (elegir 1 entre PRUEBA BATERIA 2 y 3)
INSERT INTO menu (nombre_menu, vigente) SELECT 'MENU BATERIA', true WHERE NOT EXISTS (SELECT 1 FROM menu WHERE nombre_menu = 'MENU BATERIA');
INSERT INTO categoria_menu (id_menu, nombre_categoria_menu, cantidad_minima, cantidad_maxima, orden, vigente)
SELECT m.id_menu, 'PLATO BATERIA', 1, 1, 0, true FROM menu m
WHERE m.nombre_menu = 'MENU BATERIA' AND NOT EXISTS (SELECT 1 FROM categoria_menu c WHERE c.id_menu = m.id_menu AND c.nombre_categoria_menu = 'PLATO BATERIA');
INSERT INTO detalle_categoria_menu (id_categoria_menu, id_producto, costo_adicional_venta, vigente, imprimir)
SELECT c.id_categoria_menu, p.id_producto, 0, true, true FROM categoria_menu c JOIN menu m ON m.id_menu = c.id_menu, producto p
WHERE m.nombre_menu = 'MENU BATERIA' AND c.nombre_categoria_menu = 'PLATO BATERIA' AND p.cbarra IN ('PBAT2', 'PBAT3')
	AND NOT EXISTS (SELECT 1 FROM detalle_categoria_menu d WHERE d.id_categoria_menu = c.id_categoria_menu AND d.id_producto = p.id_producto);
INSERT INTO producto (nombre_producto, cbarra, impto_iva, impto_ila, id_familia, id_umedida, id_dimpresion, inventariable, vigente, venta_publico,
	permitir_venta_sin_precio, ver_en_dispositivos_moviles, es_menu, id_menu)
SELECT 'MENU BATERIA', 'PBATMENU', 2, 1, 1, 1, 1, false, true, true, false, true, true, m.id_menu FROM menu m
WHERE m.nombre_menu = 'MENU BATERIA' AND NOT EXISTS (SELECT 1 FROM producto WHERE cbarra = 'PBATMENU');
INSERT INTO detalle_lprecio (id_producto, id_lprecio, neto, iva, ila, total)
SELECT p.id_producto, l.id_lprecio, 4202, 798, 0, 5000 FROM producto p CROSS JOIN lprecio l
WHERE p.cbarra = 'PBATMENU' AND NOT EXISTS (SELECT 1 FROM detalle_lprecio d WHERE d.id_producto = p.id_producto AND d.id_lprecio = l.id_lprecio);
-- Al crear un producto la base le agrega sola sus precios en 0: se dejan en $5.000
UPDATE detalle_lprecio d SET neto = 4202, iva = 798, ila = 0, total = 5000 FROM producto p WHERE p.id_producto = d.id_producto AND p.cbarra = 'PBATMENU';

-- Una receta con un insumo (stock_comanda_test.php se la pone a un producto para descontar stock al enviar la comanda)
INSERT INTO insumo (nombre_insumo, vigente) SELECT 'INSUMO BATERIA', true WHERE NOT EXISTS (SELECT 1 FROM insumo WHERE nombre_insumo = 'INSUMO BATERIA');
-- Medidas en 1 (el disparador f_addconsolidado divide por umedida_receta y el rendimiento de la receta)
UPDATE insumo SET cbarra = 'PBATINS', id_grupo_insumo = 1, umedida_inventario = 1, umedida_receta = 1, id_umedida_inventario = 1, id_umedida_receta = 1,
	id_impto_iva = 2, id_impto_adicional = 1, costo_neto_ppp = 100 WHERE nombre_insumo = 'INSUMO BATERIA';
INSERT INTO receta (nombre_receta, rendimiento, id_umedida, precio_venta, id_familia_receta, id_seccion)
SELECT 'RECETA BATERIA', 1, 1, 2500, (SELECT min(id_familia_receta) FROM familia_receta), 1 WHERE NOT EXISTS (SELECT 1 FROM receta WHERE nombre_receta = 'RECETA BATERIA');
INSERT INTO detalle_receta (id_receta, id_insumo, cantidad, costo_pp, costo_total, es_receta, vigente)
SELECT r.id_receta, i.id_insumo, 2, 0, 0, false, true FROM receta r, insumo i
WHERE r.nombre_receta = 'RECETA BATERIA' AND i.nombre_insumo = 'INSUMO BATERIA'
	AND NOT EXISTS (SELECT 1 FROM detalle_receta d WHERE d.id_receta = r.id_receta AND d.id_insumo = i.id_insumo);
-- Stock inicial alto en la primera bodega: las pruebas de venta lo descuentan muchas veces y kardex_test.php necesita sacar 3
INSERT INTO stock_insumo (id_insumo, id_bodega, cantidad_entrada, cantidad_salida, saldo)
SELECT i.id_insumo, (SELECT min(id_bodega) FROM bodega), 0, 0, 0 FROM insumo i
WHERE i.nombre_insumo = 'INSUMO BATERIA' AND NOT EXISTS (SELECT 1 FROM stock_insumo s WHERE s.id_insumo = i.id_insumo AND s.id_bodega = (SELECT min(id_bodega) FROM bodega));
UPDATE stock_insumo s SET cantidad_entrada = COALESCE(s.cantidad_entrada, 0) + 1000, saldo = COALESCE(s.saldo, 0) + 1000
FROM insumo i WHERE i.id_insumo = s.id_insumo AND i.nombre_insumo = 'INSUMO BATERIA' AND s.id_bodega = (SELECT min(id_bodega) FROM bodega) AND COALESCE(s.saldo, 0) < 500;

-- Un agente de impresión "conectado" (sin PC real: su clave no la tiene nadie) para que la comanda de garzones salga por la cola
INSERT INTO agente_impresion (nombre, token_hash, impresoras, ultimo_contacto, activo)
SELECT 'AGENTE BATERIA', md5('sin clave ' || random()::text) || md5(random()::text), '[]', now() + interval '1 day', true
WHERE NOT EXISTS (SELECT 1 FROM agente_impresion WHERE nombre = 'AGENTE BATERIA');
UPDATE agente_impresion SET activo = true, ultimo_contacto = now() + interval '1 day' WHERE nombre = 'AGENTE BATERIA';

-- Clave de administración ficticia de la COPIA: la batería la manda con PRUEBA_CLAVE_ADMIN=clave-bateria para probar las anulaciones
UPDATE configuracion SET pass_admin = 'clave-bateria';

-- Con bodega (la Carta de Productos solo lista los que tienen una bodega)
UPDATE producto SET id_bodega = (SELECT min(id_bodega) FROM bodega) WHERE cbarra LIKE 'PBAT%' AND COALESCE(id_bodega, 0) = 0;
