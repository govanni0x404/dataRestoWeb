-- REFERENCIA HASTA v1.96.1: asignaciones locales de usuarios. No usar para comprobar permisos actuales.
-- Desde v1.96.2 ejecutar tests/una_base/ejecutar.py (intranet ficticia y preparación aislada).
-- Datos ficticios para tests/multisucursal_test.php. SOLO en una COPIA de la base de pruebas, nunca en producción.
--
-- v1.95.1 (14-12-2026): con estos datos la prueba pasa 61 de 61 sobre una copia de DataRestoWeb local. Uso:
--   createdb -h localhost -U postgres prueba_ms
--   pg_dump -h localhost -U postgres -Fc DataRestoWeb | pg_restore -h localhost -U postgres -d prueba_ms --no-owner
--   psql -h localhost -U postgres -d prueba_ms -v ON_ERROR_STOP=1 -f tests/multisucursal_datos.sql
--   RESTO_DEV_BASE=prueba_ms RESTO_DEV_CONEXION=99999999-9 php -S 127.0.0.1:8020 router.php
--   PRUEBA_PSQL="psql -h localhost -U postgres -d prueba_ms" php tests/multisucursal_test.php http://127.0.0.1:8020/index.php COPIA 38 <id_proveedor> stock_al_pedir
-- (<id_proveedor>: el de PROVEEDOR PRUEBA SUCURSALES, lo muestra el SELECT del final). No cargar tests/caja_control_prueba.sql
-- en la misma copia: agrega otra sucursal y la prueba toma las dos primeras. La caja de gerencia en la sucursal 1 la abre la
-- propia prueba. Se puede cargar dos veces: lo que ya está no se repite.
BEGIN;

-- 1) Dos sucursales con su caja. La base local ya trae 901 DEMO y 902 SUCURSAL NORTE; si la copia tiene una sola, se agrega
--    la 890 con su caja.
INSERT INTO empresa_sucursal (id_empresa, id_cliente_intranet, id_sucursal_intranet, nombre_sucursal, vigente)
SELECT 1, 1251, 890, 'SUCURSAL NORTE', true
WHERE (SELECT count(*) FROM empresa_sucursal WHERE vigente IS NOT FALSE AND COALESCE(id_sucursal_intranet, 0) > 0) < 2
	AND NOT EXISTS (SELECT 1 FROM empresa_sucursal WHERE id_sucursal_intranet = 890);
INSERT INTO control_caja (id_control_caja_web, id_sucursal, id_sucursal_intranet, caja_n, nombre_caja, vigente, id_software, id_bodega, id_lprecio)
SELECT 990, 890, 890, 1, 'CAJA NORTE', true, 24, 0, 0
WHERE EXISTS (SELECT 1 FROM empresa_sucursal WHERE id_sucursal_intranet = 890)
	AND NOT EXISTS (SELECT 1 FROM control_caja WHERE id_control_caja_web = 990);

-- 2) Mesas libres y tres recintos con mesas (la prueba asigna uno a cada sucursal y deja uno sin sucursal)
UPDATE mesa SET disponible = true, id_cotizacion = 0, bloqueo_caja = false, bloqueo_pedido = false;
UPDATE cotizacion SET pagado = true WHERE pagado IS NOT TRUE AND id_mesa > 0;
INSERT INTO recinto (nombre_recinto, vigente, ruta, ultima_pos_mesa, id_dimpresion, id_lprecio, id_lprecio_anfitriona)
SELECT x.n, true, '', 0, 1, 0, 0 FROM (VALUES ('TERRAZA PRUEBA'), ('PATIO PRUEBA')) x(n)
WHERE NOT EXISTS (SELECT 1 FROM recinto r WHERE r.nombre_recinto = x.n);
INSERT INTO mesa (disponible, bloqueo_caja, id_cotizacion, bloqueo_pedido, id_garzon, id_recinto, pos, vigente, id_tipo_mesa_web)
SELECT true, false, 0, false, 0, r.id_recinto, g.n, true, 2
FROM recinto r CROSS JOIN generate_series(0, 2) g(n)
WHERE r.nombre_recinto IN ('TERRAZA PRUEBA', 'PATIO PRUEBA')
	AND NOT EXISTS (SELECT 1 FROM mesa m WHERE m.id_recinto = r.id_recinto);

-- 3) Cajeros: usuarios 3 y 4, y el 5 (copia del 3). Rol 3 con permiso de Caja; sin administrador ni sucursales asignadas
--    (la prueba asigna y quita las suyas)
UPDATE usuario SET id_rol = 3 WHERE id_usuario IN (3, 4);
CREATE TEMP TABLE prueba_u5 AS SELECT * FROM usuario WHERE id_usuario = 3;
UPDATE prueba_u5 SET id_usuario = 5, nombre_usuario = 'CAJERA PRUEBA', pin_garzon_web = NULL;
INSERT INTO usuario SELECT * FROM prueba_u5 WHERE NOT EXISTS (SELECT 1 FROM usuario WHERE id_usuario = 5);
UPDATE usuario SET esadmin = false WHERE id_usuario IN (3, 4, 5);
DELETE FROM usuario_sucursal_web WHERE id_usuario IN (2, 3, 4, 5);
INSERT INTO permiso_web (id_rol, modulo, autoriza)
SELECT 3, 'Caja', true WHERE NOT EXISTS (SELECT 1 FROM permiso_web WHERE id_rol = 3 AND modulo = 'Caja');
UPDATE permiso_web SET autoriza = true WHERE id_rol = 3 AND modulo = 'Caja';

-- 4) Insumo 9 (la prueba lo compra y lo traspasa entre bodegas): copia del insumo 1 con otro código de barras
CREATE TEMP TABLE prueba_i9 AS SELECT * FROM insumo WHERE id_insumo = 1;
UPDATE prueba_i9 SET id_insumo = 9, nombre_insumo = 'INSUMO PRUEBA SUCURSALES', cbarra = '999009';
INSERT INTO insumo SELECT * FROM prueba_i9 WHERE NOT EXISTS (SELECT 1 FROM insumo WHERE id_insumo = 9);

-- 5) Producto 38 (COMPLETO) con receta del insumo 1 y stock para venderlo en las dos sucursales
INSERT INTO receta (nombre_receta, rendimiento)
SELECT 'RECETA PRUEBA SUCURSALES', 1 WHERE NOT EXISTS (SELECT 1 FROM receta WHERE nombre_receta = 'RECETA PRUEBA SUCURSALES');
INSERT INTO detalle_receta (id_receta, id_insumo, cantidad, vigente)
SELECT r.id_receta, 1, 70, true FROM receta r
WHERE r.nombre_receta = 'RECETA PRUEBA SUCURSALES' AND NOT EXISTS (SELECT 1 FROM detalle_receta d WHERE d.id_receta = r.id_receta);
UPDATE producto SET id_receta = (SELECT min(id_receta) FROM receta WHERE nombre_receta = 'RECETA PRUEBA SUCURSALES') WHERE id_producto = 38;
UPDATE insumo SET umedida_inventario = 1, umedida_receta = 700 WHERE id_insumo IN (1, 9);
UPDATE stock_insumo SET cantidad_entrada = 1000, cantidad_salida = 0, saldo = 1000 WHERE id_insumo = 1;

-- 6) Proveedor para probar compras
INSERT INTO proveedor (nombre_proveedor, rut, dv, giro)
SELECT 'PROVEEDOR PRUEBA SUCURSALES', 11111111, '1', 'PRUEBAS' WHERE NOT EXISTS (SELECT 1 FROM proveedor WHERE rut = 11111111);

-- 7) La prueba toma como bodega de la sucursal 1 la primera por nombre que no sea la nueva: la bodega 2 (la de la caja de
--    SUCURSAL NORTE) no debe quedar antes que BODEGA PRINCIPAL
UPDATE bodega SET nombre_bodega = 'BODEGA ZONA NORTE' WHERE id_bodega = 2 AND nombre_bodega = 'BODEGA NORTE';

COMMIT;

SELECT 'id_proveedor para la prueba: ' || id_proveedor FROM proveedor WHERE rut = 11111111;
