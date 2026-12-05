-- v1.64.0: datos para que las pruebas puedan abrir la Caja (SOLO en una copia de la base de pruebas, nunca en producción).
-- Desde el 04-12-2026 abrir la Caja exige elegir una caja de Control de cajas de una sucursal de la empresa; en un local
-- real las dos cosas llegan de la intranet. La copia no tiene intranet: se crean una sucursal (889) y su caja.
INSERT INTO empresa_sucursal (id_empresa, id_cliente_intranet, id_sucursal_intranet, nombre_sucursal, casa_matriz, vigente)
SELECT 1, 1251, 889, 'SUCURSAL PRUEBAS', true, true WHERE NOT EXISTS (SELECT 1 FROM empresa_sucursal WHERE id_sucursal_intranet = 889);
INSERT INTO control_caja (id_control_caja_web, id_sucursal, id_sucursal_intranet, caja_n, nombre_caja, vigente, id_software, id_bodega, id_lprecio)
SELECT 991, 889, 889, 1, 'CAJA PRUEBAS', true, 24, 0, 0 WHERE NOT EXISTS (SELECT 1 FROM control_caja WHERE id_control_caja_web = 991);
UPDATE control_caja SET id_sucursal = 889, id_sucursal_intranet = 889 WHERE id_control_caja_web = 991;
