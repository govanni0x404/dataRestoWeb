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
