-- SOLO sobre el PostgreSQL temporal creado por ejecutar.py.
BEGIN;
UPDATE empresa SET rut_empresa=76123456,dv_empresa='7',razon_social='EMPRESA FICTICIA MULTISUCURSAL',nombre_fantasia='EMPRESA FICTICIA',mail='';
UPDATE empresa_sucursal SET vigente=(id_sucursal_intranet IN(901,902));
UPDATE empresa_sucursal SET nombre_sucursal=CASE id_sucursal_intranet WHEN 901 THEN 'SUCURSAL X PRUEBA' ELSE 'SUCURSAL Y PRUEBA' END,
 direccion=CASE id_sucursal_intranet WHEN 901 THEN 'CALLE X 123' ELSE 'CALLE Y 456' END WHERE id_sucursal_intranet IN(901,902);
-- Usuarios de prueba con la misma estructura de la instalación y PIN sin duplicar.
CREATE TEMP TABLE usuarios_prueba AS SELECT u.* FROM usuario u CROSS JOIN generate_series(3,6) n WHERE id_usuario=1;
-- Se numeran las tres copias sin asumir otras columnas del esquema.
ALTER TABLE usuarios_prueba ADD COLUMN numero_prueba serial;
UPDATE usuarios_prueba SET id_usuario=numero_prueba+2,id_rol=3,esadmin=false,pin_garzon_web=NULL,clave='PRUEBA-MULTI-'||numero_prueba,
 nombre_usuario=CASE numero_prueba WHEN 1 THEN 'CAJERO X PRUEBA' WHEN 2 THEN 'CAJERO Y PRUEBA' WHEN 3 THEN 'CAJERO AMBAS PRUEBA' ELSE 'GERENCIA X PRUEBA' END;
ALTER TABLE usuarios_prueba DROP COLUMN numero_prueba;
INSERT INTO usuario SELECT * FROM usuarios_prueba p WHERE NOT EXISTS(SELECT 1 FROM usuario u WHERE u.id_usuario=p.id_usuario);
UPDATE usuario SET id_rol=3,esadmin=false WHERE id_usuario IN(3,4,5,6);
UPDATE usuario SET id_rol=1,esadmin=true WHERE id_usuario=6;
UPDATE usuario SET nombre_usuario='SOPORTE DATAMAULE PRUEBA' WHERE id_usuario=1;
DELETE FROM usuario_sucursal_web WHERE id_usuario IN(3,4,5,6);
INSERT INTO usuario_sucursal_web(id_usuario,id_sucursal_intranet) VALUES(3,901),(4,902),(5,901),(5,902);
-- Permisos de negocio amplios para comprobar que la restricción depende de la sucursal, no de ocultar el módulo.
INSERT INTO permiso_web(id_rol,modulo,autoriza)
SELECT 3,n,true FROM (VALUES ('Caja'),('InsumosPorBodega'),('ConsolidadoVentas'),('EntradaBodega'),('SalidaBodega'),('TraspasoBodega'),('Inventario'),('Compras'),('Productos'),('CierresDeCaja')) m(n)
WHERE NOT EXISTS(SELECT 1 FROM permiso_web p WHERE p.id_rol=3 AND p.modulo=m.n);
UPDATE permiso_web SET autoriza=true WHERE id_rol=3 AND modulo IN('Caja','InsumosPorBodega','ConsolidadoVentas','EntradaBodega','SalidaBodega','TraspasoBodega','Inventario','Compras','Productos','CierresDeCaja');
UPDATE permiso_web SET autoriza=false WHERE id_rol=3 AND modulo='TodasLasSucursales';
UPDATE control_caja SET vigente=(id_control_caja_web IN(9101,9201));
UPDATE control_caja SET id_bodega=CASE id_control_caja_web WHEN 9101 THEN 1 ELSE 2 END,id_lprecio=1 WHERE vigente;
UPDATE bodega SET id_sucursal_intranet_web=CASE id_bodega WHEN 1 THEN 901 WHEN 2 THEN 902 ELSE NULL END;
UPDATE bodega SET nombre_bodega=CASE id_bodega WHEN 1 THEN 'BODEGA X PRUEBA' ELSE 'BODEGA Y PRUEBA' END WHERE id_bodega IN(1,2);
INSERT INTO sucursal_config_web(id_sucursal_intranet,id_bodega_venta,id_bodega_compra,id_bodega_merma,id_lprecio)
VALUES(901,1,1,1,1),(902,2,2,2,1)
ON CONFLICT(id_sucursal_intranet) DO UPDATE SET id_bodega_venta=EXCLUDED.id_bodega_venta,id_bodega_compra=EXCLUDED.id_bodega_compra,id_bodega_merma=EXCLUDED.id_bodega_merma,id_lprecio=1;
DELETE FROM bodega_equivalente_web;
UPDATE configuracion SET id_bodega_venta=1,id_bodega_compra=1,usar_correo_electronico=false,informar_anulaciones_mail=false,imprimir_comprobante_anulacion=false,
 usar_integraciones_web=false,usar_monitor_cocina_web=false,usar_totem_web=false,inventario_cierre_caja=false,
 admin_anular_venta_web=false,admin_anular_pedido_mesa_web=false,admin_anular_producto_mesa_web=false,admin_anular_espera_web=false;
UPDATE caja SET cerrada=true WHERE cerrada IS FALSE;
UPDATE mesa SET disponible=true,id_cotizacion=0,bloqueo_caja=false,bloqueo_pedido=false;
UPDATE cotizacion SET pagado=true WHERE pagado IS NOT TRUE AND id_mesa>0;
INSERT INTO recinto(nombre_recinto,vigente,ruta,ultima_pos_mesa,id_dimpresion,id_lprecio,id_lprecio_anfitriona,id_sucursal_intranet_web)
SELECT n,true,'',0,1,1,1,s FROM (VALUES ('RECINTO X PRUEBA',901),('RECINTO Y PRUEBA',902),('RECINTO COMPARTIDO PRUEBA',NULL::int)) x(n,s)
WHERE NOT EXISTS(SELECT 1 FROM recinto r WHERE r.nombre_recinto=x.n);
UPDATE recinto SET vigente=false WHERE nombre_recinto NOT IN('RECINTO X PRUEBA','RECINTO Y PRUEBA','RECINTO COMPARTIDO PRUEBA');
INSERT INTO mesa(disponible,bloqueo_caja,id_cotizacion,bloqueo_pedido,id_garzon,id_recinto,pos,vigente,id_tipo_mesa_web)
SELECT true,false,0,false,0,r.id_recinto,g.n,true,2 FROM recinto r CROSS JOIN generate_series(1,3) g(n)
WHERE r.nombre_recinto IN('RECINTO X PRUEBA','RECINTO Y PRUEBA','RECINTO COMPARTIDO PRUEBA') AND NOT EXISTS(SELECT 1 FROM mesa m WHERE m.id_recinto=r.id_recinto AND m.pos=g.n);
UPDATE producto SET nombre_producto='PRODUCTO MULTISUCURSAL PRUEBA',id_receta=1 WHERE id_producto=6;
UPDATE receta SET rendimiento=1 WHERE id_receta=1;
DELETE FROM detalle_receta WHERE id_receta=1;
INSERT INTO detalle_receta(id_receta,id_insumo,cantidad,vigente) VALUES(1,1,1,true);
UPDATE insumo SET umedida_inventario=1,umedida_receta=1 WHERE id_insumo=1;
UPDATE detalle_lprecio SET total=1500,neto=1261,iva=239 WHERE id_producto=6 AND id_lprecio=1;
INSERT INTO stock_insumo(id_insumo,id_bodega,cantidad_entrada,cantidad_salida,saldo)
SELECT 1,b.id_bodega,1000,0,1000 FROM bodega b WHERE b.id_bodega IN(1,2) AND NOT EXISTS(SELECT 1 FROM stock_insumo s WHERE s.id_insumo=1 AND s.id_bodega=b.id_bodega);
UPDATE stock_insumo SET cantidad_entrada=1000,cantidad_salida=0,saldo=1000 WHERE id_insumo=1;
COMMIT;
