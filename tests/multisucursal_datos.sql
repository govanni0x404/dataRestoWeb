-- Datos para tests/multisucursal_test.php (SOLO en una copia de la base de pruebas, nunca en producción).
-- Segunda sucursal de la intranet (890), una caja de Control de cajas en ella y un proveedor para probar compras.
INSERT INTO empresa_sucursal (id_empresa, id_cliente_intranet, id_sucursal_intranet, nombre_sucursal, vigente)
SELECT 1, 1251, 890, 'SUCURSAL NORTE', true WHERE NOT EXISTS (SELECT 1 FROM empresa_sucursal WHERE id_sucursal_intranet = 890);
INSERT INTO control_caja (id_control_caja_web, id_sucursal, id_sucursal_intranet, caja_n, nombre_caja, vigente, id_software, id_bodega, id_lprecio)
SELECT 990, 890, 890, 1, 'CAJA NORTE', true, 24, 0, 0 WHERE NOT EXISTS (SELECT 1 FROM control_caja WHERE id_control_caja_web = 990);
INSERT INTO proveedor (nombre_proveedor, rut, dv, giro)
SELECT 'PROVEEDOR PRUEBA SUCURSALES', 11111111, '1', 'PRUEBAS' WHERE NOT EXISTS (SELECT 1 FROM proveedor WHERE rut = 11111111);
