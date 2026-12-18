<?php
/** Un RUT, una base, sucursales X/Y. Solo mediante ejecutar.py sobre sus copias. */
require __DIR__ . '/../lib_pruebas.php';
$entorno = (string)getenv('MULTI_RAIZ');
$puerto = (int)getenv('MULTI_PG_PORT');
$usuarioPg = (string)getenv('MULTI_PG_USER');
if (($argv[2] ?? '') !== 'COPIA' || !$entorno || !is_file($entorno . '/entorno-aislado')
    || BASE !== 'http://127.0.0.1:' . getenv('MULTI_WEB_PORT') . '/index.php') {
    fwrite(STDERR, "Usa tests/una_base/ejecutar.py\n"); exit(1);
}
$db = pg_connect("host=127.0.0.1 port=$puerto user=$usuarioPg dbname=multisucursal_prueba");
if (!$db || pg_fetch_result(pg_query($db, 'SHOW data_directory'), 0, 0) !== $entorno . '/pg') exit(1);
function q($sql) {
    $r = pg_query($GLOBALS['db'], $sql);
    if (!$r) throw new Exception(pg_last_error($GLOBALS['db']));
    return pg_fetch_all($r) ?: [];
}
function uno($sql) { $r = q($sql); return $r ? reset($r[0]) : null; }
function foto() {
    $r = [];
    foreach (['venta','detalle_venta','pago_venta','caja','detalle_caja','caja_venta_token','cotizacion','detalle_cotizacion',
        'compra','detalle_compra','sucursal_config_web','usuario_sucursal_web','bodega','recinto','mesa','stock_insumo','kardex_insumo_web','caja_venta_espera','esbodega','detalle_esbodega','inventario','detalle_inventario'] as $t) {
        $r[$t] = uno("SELECT md5(COALESCE(string_agg(row_to_json(t)::text, ',' ORDER BY row_to_json(t)::text), '')) FROM $t t");
    }
    return $r;
}
function pj($url, $datos) {
    $ch = curl_init(BASE . $url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_COOKIEJAR=>$GLOBALS['__cookies'],
        CURLOPT_COOKIEFILE=>$GLOBALS['__cookies'], CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>json_encode($datos),
        CURLOPT_TIMEOUT=>30, CURLOPT_HTTPHEADER=>['Content-Type: application/json','X-Requested-With: XMLHttpRequest','X-CSRF-Token: '.$GLOBALS['__token']]]);
    $b = (string)curl_exec($ch); $c = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return [$c, json($b), $b];
}
function api($url, $post = null) { list($c,$b) = pedir(BASE . $url, $post); return [$c, json($b), $b]; }
function ingreso($email) {
    salir();
    list($c,$b) = pedir(BASE . '/Login/new_user', ['username'=>$email,'password'=>'ficticia'], false);
    revisar("ingreso $email", $c === 303, "$c " . substr(strip_tags($b),0,150));
    list($c,$html) = pedir(BASE . '/Dashboard', null, false);
    if (!preg_match('/csrf-web" content="([a-f0-9]+)"/', $html, $m)) {
        // El cajero puede tener Caja y no Dashboard.
        list($c,$html) = pedir(BASE . '/Caja', null, false);
        preg_match('/csrf-web" content="([a-f0-9]+)"/', $html, $m);
    }
    $GLOBALS['__token'] = $m[1] ?? '';
    revisar('sesión con protección CSRF', $GLOBALS['__token'] !== '');
    if ($GLOBALS['__token'] === '') throw new RuntimeException('El usuario no inició sesión; revisar ingreso antes de seguir');
}
function estado() { list(,$j) = api('/Caja/estado'); return $j['caja'] ?? null; }
function stock($bodega) { return (float)uno('SELECT COALESCE(sum(saldo),0) FROM stock_insumo WHERE id_insumo=1 AND id_bodega='.(int)$bodega); }
function bloqueado($nombre,$url,$datos=null,$esJson=false) {
    $antes = foto();
    if ($esJson) list($c,$j,$b) = pj($url,$datos); else list($c,$j,$b) = api($url,$datos);
    $ok = in_array($c,[400,403,404,409],true) || ($c===200 && (!empty($j['error']) || str_contains($b, 'ERROR:')));
    revisar($nombre.' se bloquea', $ok, "$c " . substr(strip_tags($b),0,230));
    revisar($nombre.' no modifica datos', $antes === foto());
}
function sinDatos($nombre,$url,$datos=null,$clave=null) {
    list($c,$j,$b) = api($url,$datos);
    $filas = $clave ? ($j[$clave] ?? null) : $j;
    revisar($nombre, in_array($c,[400,403,404],true) || ($c===200 && json_decode($b, true)!==null && (!empty($j['error']) || $filas===[])), "$c ".substr(strip_tags($b),0,250));
}
function linea() { return ['id_producto'=>6,'cantidad'=>1,'agregados'=>[],'nota'=>'','notas_agregados'=>new stdClass(),'menu'=>[],'sushi'=>null]; }
function venta($mesa=0) {
    return ['id_mesa'=>$mesa,'parcial'=>null,'id_tdocumento'=>5,'id_lprecio'=>1,'id_cliente'=>0,'descuento'=>0,'propina'=>0,
        'observacion'=>'PRUEBA UNA BASE MULTISUCURSAL','retira'=>'','delivery'=>null,'id_delivery'=>0,'factura'=>null,
        'detalle'=>$mesa?[]:[linea()],'pagos'=>[['id_fpago'=>1,'monto'=>1500]],'token'=>bin2hex(random_bytes(16))];
}
function enviar($mesa) { return pj('/Caja/enviarMesa',['id_mesa'=>$mesa,'id_lprecio'=>1,'observacion'=>'','detalle'=>[linea()]]); }
function esperar($nombre) {
    list($c,$r,$b) = pj('/Caja/ponerEnEspera',['uid'=>bin2hex(random_bytes(12)),'nombre'=>$nombre,'lineas'=>[['id_producto'=>6,'cantidad'=>1,'nombre'=>'PRUEBA']],'total'=>1500]);
    revisar('crear espera '.$nombre,$c===200&&!empty($r['id']),"$c $b");
    return (int)($r['id']??0);
}
function movimiento($tipo,$bodega,$cantidad) {
    $mod = $tipo==='entrada'?'Entrada':'Salida';
    list($c,$r,$b) = api('/'.$mod.'Bodega/grabar'.$mod.'Bodega',['el_json'=>json_encode(['id_bodega'=>$bodega,'fecha'=>date('Y-m-d'),'observaciones'=>'PRUEBA MULTISUCURSAL'])]);
    $id = (int)($r[0]['id_esbodega']??0);
    revisar("cabecera $tipo de bodega propia",$c===200&&$id>0,"$c $b");
    $s=[stock(1),stock(2)];
    list($c,$r,$b)=api('/'.$mod.'Bodega/grabarDetalle'.$mod.'Bodega',['id'=>$id,'id_bodega_stock'=>$bodega,'detalle'=>[['id_insumo'=>1,'cantidad'=>$cantidad]]]);
    $esperado=$tipo==='entrada'?$cantidad:-$cantidad;
    revisar("$tipo modifica solo bodega $bodega",$c===200&&empty($r['error'])&&abs(stock($bodega)-$s[$bodega-1]-$esperado)<.000001&&stock(3-$bodega)===$s[2-$bodega],"$c $b");
    return $id;
}
$mesas=[];$controles=[];$ventas=[];$esperas=[];$inventarios=[];$movimientos=[];$compras=[];
foreach ([901,902] as $sid) {
    $mesas[$sid]=array_map('intval',array_column(q("SELECT m.id_mesa FROM mesa m JOIN recinto r USING(id_recinto) WHERE r.nombre_recinto=".($sid===901?"'RECINTO X PRUEBA'":"'RECINTO Y PRUEBA'").' ORDER BY 1'),'id_mesa'));
    $controles[$sid]=(int)uno('SELECT id_control_caja FROM control_caja WHERE vigente AND id_sucursal_intranet='.$sid.' LIMIT 1');
}
revisar('entorno tiene dos sucursales, mesas, bodegas y cajas',count($mesas[901])>=2&&count($mesas[902])>=2&&$controles[901]>0&&$controles[902]>0);
q("INSERT INTO proveedor(nombre_proveedor,rut,dv,giro) SELECT 'PROVEEDOR MULTISUCURSAL PRUEBA',11111111,'1','PRUEBA' WHERE NOT EXISTS(SELECT 1 FROM proveedor WHERE rut=11111111)");
$idProveedor=(int)uno('SELECT min(id_proveedor) FROM proveedor WHERE rut=11111111');
$docCompra=(int)uno('SELECT min(id_tdocumento) FROM tdocumento WHERE para_compra IS TRUE');
function compra($bodega) {
    return ['compra'=>['id_proveedor'=>$GLOBALS['idProveedor'],'id_tdocumento'=>$GLOBALS['docCompra'],'numero_documento'=>random_int(10000000,99999999),
        'fecha'=>date('Y-m-d'),'id_bodega'=>$bodega], 'detalle'=>[['id_insumo'=>1,'cantidad'=>'2','bruto_unitario'=>'1000','bruto_total'=>'2000']]];
}
// Reiniciar solo los datos operativos de estas copias si se repite la prueba.
q('DELETE FROM sesion_usuario_web');
q('DELETE FROM usuario_sucursal_web WHERE id_usuario=4');   // Y solo viene de la intranet, sin asignaciones web.
q('DELETE FROM bodega_equivalente_web');
q('UPDATE configuracion SET esperas_anular_todas_web=true');
foreach (['DetalleOperaciones','ResumenEntradaBodega','ResumenSalidaBodega','ResumenDeCompras'] as $mod) q("INSERT INTO permiso_web(id_rol,modulo,autoriza) SELECT 3,'$mod',true WHERE NOT EXISTS(SELECT 1 FROM permiso_web WHERE id_rol=3 AND modulo='$mod')");
q('UPDATE caja SET cerrada=true WHERE cerrada IS FALSE');
q('UPDATE mesa SET disponible=true,id_cotizacion=0,bloqueo_caja=false,bloqueo_pedido=false');
q('UPDATE cotizacion SET pagado=true WHERE pagado IS NOT TRUE AND id_mesa>0');
q("UPDATE caja_venta_espera SET estado='anulada' WHERE estado='espera'");
foreach (['x@localhost'=>901,'y@localhost'=>902] as $email=>$sid) {
    $bodega=$sid===901?1:2;$ajena=3-$bodega;$otro=$sid===901?902:901;
    ingreso($email);
    list($c,$s,$b)=api('/SucursalTrabajo/actual');
    revisar("usuario $email limitado a $sid",$c===200&&$s['id_sucursal']===$sid&&$s['propias']===[$sid]&&!$s['puede_elegir']&&!$s['puede_ver_todas'],$b);
    bloqueado('elegir sucursal ajena','/SucursalTrabajo/elegir',['id_sucursal'=>$otro]);
    bloqueado('elegir todas','/SucursalTrabajo/elegir',['id_sucursal'=>-1]);
    bloqueado('abrir caja ajena','/Caja/abrir',['id_control_caja'=>$controles[$otro],'fondo'=>'0']);
    list($c,$ap,$b)=api('/Caja/cajasParaAbrir?id_sucursal='.$otro);
    $ids=array_column($ap['cajas_control']??[],'id');
    revisar('selector de apertura no ofrece caja ajena',!in_array($controles[$otro],$ids,true),$b);
    list($c,$r,$b)=api('/Caja/abrir',['id_control_caja'=>$controles[$sid],'fondo'=>'10000']);
    revisar("abrir caja $sid",$c===200&&!empty($r['ok']),"$c $b");
    $caja=estado();$idCaja=(int)($caja['id_caja']??0);
    revisar('caja ligada a su sucursal',(int)uno('SELECT cc.id_sucursal_intranet FROM caja c JOIN control_caja cc USING(id_control_caja) WHERE c.id_caja='.$idCaja)===$sid);
    list($c,$m,$b)=api('/Caja/mesas');$ids=array_column($m['mesas']??[],'id_mesa');
    revisar('solo aparecen mesas propias y compartidas',!array_intersect($mesas[$otro],$ids)&&count(array_intersect($mesas[$sid],$ids))===count($mesas[$sid]),$b);
    bloqueado('leer mesa ajena','/Caja/detalleMesa?id_mesa='.$mesas[$otro][0]);
    bloqueado('enviar comanda ajena','/Caja/enviarMesa',['id_mesa'=>$mesas[$otro][0],'id_lprecio'=>1,'detalle'=>[linea()]],true);
    bloqueado('cobrar mesa ajena','/Caja/vender',venta($mesas[$otro][0]),true);
    bloqueado('anular pedido ajeno','/Caja/anularPedidoMesa',['id_mesa'=>$mesas[$otro][0],'motivo'=>'PRUEBA AISLADA'],true);
    bloqueado('cambiar mensaje ajeno','/Caja/guardarMensajeMesa',['id_mesa'=>$mesas[$otro][0],'mensaje'=>'AJENO'],true);
    $s=[stock(1),stock(2)];$v=venta();$n=(int)uno('SELECT count(*) FROM venta');
    list($c,$r,$b)=pj('/Caja/vender',$v);$id=(int)($r['id_venta']??0);$ventas[$sid]=$id;
    revisar('venta directa registrada en su caja',$c===200&&$id>0&&(int)uno('SELECT id_caja FROM venta WHERE id_venta='.$id)===$idCaja&& (int)uno('SELECT total FROM venta WHERE id_venta='.$id)===1500,"$c $b");
    revisar('venta descuenta solo bodega de la sucursal',abs(stock($bodega)-$s[$bodega-1]+1)<.000001&&stock($ajena)===$s[$ajena-1]);
    $f=foto();list($c,$r,$b)=pj('/Caja/vender',$v);
    revisar('reintento no duplica venta, pago ni stock',$c===409&&$f===foto(),"$c $b");
    $v['token']=bin2hex(random_bytes(16));$v['pagos'][0]['monto']=1499;
    bloqueado('pago insuficiente','/Caja/vender',$v,true);
    $mesa=$mesas[$sid][0];$s=[stock(1),stock(2)];
    list($c,$r,$b)=enviar($mesa);
    revisar('comanda propia enviada',$c===200,"$c $b");
    revisar('comanda descuenta bodega propia',abs(stock($bodega)-$s[$bodega-1]+1)<.000001&&stock($ajena)===$s[$ajena-1]);
    $f=stock($bodega);list($c,$r,$b)=pj('/Caja/vender',venta($mesa));
    revisar('cobrar mesa no descuenta dos veces',$c===200&&!empty($r['id_venta'])&&stock($bodega)===$f,"$c $b");
    $mesa=$mesas[$sid][1];$s=stock($bodega);enviar($mesa);
    list($c,$r,$b)=pj('/Caja/anularPedidoMesa',['id_mesa'=>$mesa,'motivo'=>'PRUEBA ANULACION PROPIA']);
    revisar('anular pedido devuelve insumo a su bodega',$c===200&&stock($bodega)===$s,"$c $b");
    $esperas[$sid]=esperar('ESPERA '.$sid.' PRUEBA');
    list($c,$r,$b)=pj('/Inventario/traspasar',['id_bodega'=>$bodega,'modo'=>'sumar','observacion'=>'INVENTARIO '.$sid.' PRUEBA','lineas'=>[['id_insumo'=>1,'cantidad'=>2]]]);
    $inventarios[$sid]=(int)($r['id_inventario']??0);revisar('inventario propio registrado',$c===200&&!empty($r['ok']),"$c $b");
    $movimientos[$sid]=movimiento('entrada',$bodega,3);movimiento('salida',$bodega,1);
    $s=[stock(1),stock(2)];list($c,$r,$b)=api('/Compras/grabarCompraCompleta',compra($bodega));$compras[$sid]=(int)($r['id_compra']??0);
    revisar('compra entra solamente a su bodega',$c===200&&!empty($r['ok'])&&abs(stock($bodega)-$s[$bodega-1]-2)<.000001&&stock($ajena)===$s[$ajena-1],"$c $b");
    bloqueado('comprar a bodega ajena','/Compras/grabarCompraCompleta',compra($ajena));

    list($c,$r,$b)=api('/Productos/ListadoDeBodega',['sucursal'=>1]);$ids=array_map('intval',array_column($r,'id_bodega'));
    revisar('selector de bodegas solo ofrece la propia',in_array($bodega,$ids,true)&&!in_array($ajena,$ids,true),$b);
    sinDatos('stock resumido no devuelve bodega ajena','/InsumosPorBodega/inventarioPorBodega',['id_bodega'=>$ajena,'id_grupo_insumo'=>0],'aaData');
    list($c,$r,$b)=api('/InsumosPorBodega/detalleStockInsumos',['id_insumo'=>1]);
    revisar('detalle de stock excluye bodega ajena',!str_contains($b,$ajena===1?'BODEGA X PRUEBA':'BODEGA Y PRUEBA'),$b);
    foreach (['Entrada','Salida'] as $mod) {
        sinDatos('consulta stock '.$mod.' no devuelve bodega ajena','/'.$mod.'Bodega/obtenerStockActualPorBodega',['id_insumo'=>1,'id_bodega'=>$ajena]);
        bloqueado('cabecera '.$mod.' de bodega ajena','/'.$mod.'Bodega/grabar'.$mod.'Bodega',['el_json'=>json_encode(['id_bodega'=>$ajena,'fecha'=>date('Y-m-d'),'observaciones'=>'AJENO'])]);
    }
    sinDatos('buscador inventario no lee stock ajeno','/Inventario/buscar',['texto'=>'1','id_bodega'=>$ajena]);
    sinDatos('buscador traspaso no lee stock ajeno','/TraspasoBodega/insumos?texto=1&bodega='.$ajena,null,'insumos');
    bloqueado('inventariar bodega ajena','/Inventario/traspasar',['id_bodega'=>$ajena,'modo'=>'contar','lineas'=>[['id_insumo'=>1,'cantidad'=>999]]],true);
    bloqueado('poner stock ajeno en cero','/Inventario/stockCero',['id_bodega'=>$ajena,'confirmacion'=>'CERO']);
    bloqueado('sacar traspaso de bodega ajena','/TraspasoBodega/grabar',['origen'=>$ajena,'destino'=>$bodega,'lineas'=>[['id_insumo'=>1,'cantidad'=>'1']]]);
    bloqueado('traspaso sobre stock','/TraspasoBodega/grabar',['origen'=>$bodega,'destino'=>$ajena,'lineas'=>[['id_insumo'=>1,'cantidad'=>'9999999']]]);
}
// Intentos con identificadores existentes de ventas, esperas e inventarios de la otra sucursal.
foreach (['x@localhost'=>901,'y@localhost'=>902] as $email=>$sid) {
    ingreso($email);$otro=$sid===901?902:901;$bodega=$sid===901?1:2;
    bloqueado('ticket venta ajena','/Caja/ticket/'.$ventas[$otro]);
    bloqueado('PDF venta ajena','/Caja/pdf/'.$ventas[$otro]);
    bloqueado('anular venta ajena','/Caja/anular',['id_venta'=>$ventas[$otro],'motivo'=>'PRUEBA CRUZADA']);
    list($c,$r,$b)=api('/Caja/esperas');$ids=array_column($r['esperas']??[],'id');
    revisar('esperas solo de sucursal propia',in_array($esperas[$sid],$ids,true)&&!in_array($esperas[$otro],$ids,true),$b);
    bloqueado('recuperar espera ajena','/Caja/recuperarEspera',['id'=>$esperas[$otro]],true);
    // Otra espera para probar la anulación aunque la recuperación hubiese fallado durante el desarrollo.
    
    bloqueado('anular espera ajena','/Caja/anularEspera',['id'=>$esperas[$otro],'motivo'=>'PRUEBA CRUZADA'],true);
    bloqueado('anular lote de esperas ajenas','/Caja/anularEsperasTodas',['ids'=>[$esperas[$otro]],'motivo'=>'PRUEBA CRUZADA LOTE'],true);
    $uid=uno('SELECT uid FROM caja_venta_espera WHERE id_venta_espera='.$esperas[$otro]);
    bloqueado('repetir identificador de espera ajena','/Caja/ponerEnEspera',['uid'=>$uid,'nombre'=>'INTENTO CRUZADO','lineas'=>[['id_producto'=>6,'cantidad'=>1,'nombre'=>'PRUEBA']],'total'=>1500],true);

    sinDatos('detalle de inventario ajeno oculto','/Inventario/detalle',['id_inventario'=>$inventarios[$otro]]);
    sinDatos('detalle de compra ajena oculto','/ResumenDeCompras/detalleFacturas',['id_compra'=>$compras[$otro]],'aaData');
    bloqueado('PDF compra ajena','/ResumenDeCompras/resumenComprasPDF',['id_compra'=>$compras[$otro]]);
    list($c,$r,$b)=api('/ResumenDeCompras/detalleFacturas',['id_compra'=>$compras[$sid]]);revisar('detalle de compra propia accesible',$c===200&&count($r['aaData']??[])>0,$b);
    list($c,$r,$b)=api('/Inventario/detalle',['id_inventario'=>$inventarios[$sid]]);
    revisar('detalle de inventario propio sigue accesible',$c===200&&count($r)>0,$b);
    sinDatos('detalle de entrada ajena oculto','/ResumenEntradaBodega/detalleResumenEntradaBodega',['id_esbodega'=>$movimientos[$otro]],'aaData');
    $salidaAjena=(int)uno('SELECT max(id_esbodega) FROM esbodega WHERE entrada_a_bodega IS FALSE AND id_bodega='.(3-$bodega));
    sinDatos('detalle de salida ajena oculto','/ResumenEntradaBodega/detalleResumenEntradaBodega',['id_esbodega'=>$salidaAjena],'aaData');
    sinDatos('detalle de operación ajena oculto','/DetalleOperaciones/ResumenDetalleOperaciones',['id_venta'=>$ventas[$otro]],'aaData');
    sinDatos('pagos de venta ajena ocultos','/DetalleOperaciones/DetalleFormaDePagoVenta',['id_venta'=>$ventas[$otro]]);
    bloqueado('cambiar forma de pago de venta ajena','/DetalleOperaciones/actualizarFormaDePagoVenta',['prod'=>['id_venta'=>$ventas[$otro],'id_fpago'=>2]]);
    // v1.126.0: lo mismo desde Consultas > Ventas
    sinDatos('detalle de venta ajena oculto en el centro de ventas','/CentroVentas/venta',['id_venta'=>$ventas[$otro]],'lineas');
    bloqueado('cambiar pago de venta ajena en el centro de ventas','/CentroVentas/cambiarPago',['id_venta'=>$ventas[$otro],'id_fpago'=>2]);
    list($c,$r,$b)=api('/CentroVentas/ventas',['desde'=>date('Y-m-d'),'hasta'=>date('Y-m-d'),'agrupar'=>'','internas'=>1,'cortesias'=>1,'nc'=>1,'cantidad'=>1000]);
    $idsLista=array_map('intval',array_column($r['filas']??[],'id_venta'));
    revisar('venta por venta: la propia sí, la ajena no',$c===200&&in_array($ventas[$sid],$idsLista,true)&&!in_array($ventas[$otro],$idsLista,true),"$c ".substr($b,0,200));
    list($c,$r,$b)=api('/DetalleOperaciones/ResumenDetalleOperaciones',['id_venta'=>$ventas[$sid]]);
    revisar('detalle de venta propia sigue accesible',$c===200&&count($r['aaData']??[])>0,$b);
    foreach ([2,1] as $fp) {
        list($c,$r,$b)=api('/DetalleOperaciones/actualizarFormaDePagoVenta',['prod'=>['id_venta'=>$ventas[$sid],'id_fpago'=>$fp]]);
        revisar('cambiar pago propio funciona',$c===200&&!empty($r['ok'])&&(int)uno('SELECT id_fpago FROM pago_venta WHERE id_venta='.$ventas[$sid].' ORDER BY id_pventa LIMIT 1')===$fp,"$c $b");
    }

    // Cabecera vacía ajena: un detalle rechazado tampoco puede borrarla como limpieza.
    $cab=(int)uno('INSERT INTO esbodega(folio,fecha,id_bodega,entrada_a_bodega,id_usuario,observaciones) VALUES(0,CURRENT_DATE,'.(3-$bodega).",true,".($sid===901?4:3).",'CABECERA AJENA PRUEBA') RETURNING id_esbodega");
    bloqueado('detalle sobre cabecera ajena','/EntradaBodega/grabarDetalleEntradaBodega',['id'=>$cab,'id_bodega_stock'=>3-$bodega,'detalle'=>[['id_insumo'=>1,'cantidad'=>1]]]);
    // La limpieza tampoco debe borrar una cabecera ajena al enviar una línea inválida con una bodega propia.
    bloqueado('limpieza de cabecera ajena','/EntradaBodega/grabarDetalleEntradaBodega',['id'=>$cab,'id_bodega_stock'=>$bodega,'detalle'=>[['id_insumo'=>999999,'cantidad'=>1]]]);
    // Reporte resumido: coincide con las ventas de cajas de la sucursal, sin sumar las de la otra.
    // v1.126.0: Consultas > Ventas (CentroVentas) reemplaza a Consolidado de ventas; con todo incluido es la suma simple
    $hoy=date('Y-m-d');list($c,$r,$b)=api('/CentroVentas/datos',['desde'=>$hoy,'hasta'=>$hoy,'agrupar'=>'resumen','cortesias'=>1,'nc'=>1,'internas'=>1]);
    $esperado=(int)uno("SELECT COALESCE(sum(v.total),0) FROM venta v JOIN caja c USING(id_caja) JOIN control_caja cc USING(id_control_caja) WHERE cc.id_sucursal_intranet=$sid AND v.fecha::date='$hoy' AND COALESCE(v.mensaje_pedido,'') NOT LIKE 'ANULADA%'");
    revisar('consolidado corresponde a su sucursal',$c===200&&(int)($r['totales']['total']??-1)===$esperado,"esperado $esperado, $c $b");
}
// Equivalente de bodega: al pedir manda la sucursal; al cobrar no vuelve a salir de la bodega de caja.
q("INSERT INTO bodega(nombre_bodega,id_sucursal_intranet_web) SELECT 'BAR Y PRUEBA',902 WHERE NOT EXISTS(SELECT 1 FROM bodega WHERE nombre_bodega='BAR Y PRUEBA')");
$bar=(int)uno("SELECT min(id_bodega) FROM bodega WHERE nombre_bodega='BAR Y PRUEBA'");
q("INSERT INTO stock_insumo(id_insumo,id_bodega,cantidad_entrada,cantidad_salida,saldo) SELECT 1,$bar,100,0,100 WHERE NOT EXISTS(SELECT 1 FROM stock_insumo WHERE id_insumo=1 AND id_bodega=$bar)");
q("INSERT INTO bodega_equivalente_web(id_bodega,id_sucursal_intranet,id_bodega_sucursal) VALUES(1,902,$bar) ON CONFLICT(id_bodega,id_sucursal_intranet) DO UPDATE SET id_bodega_sucursal=EXCLUDED.id_bodega_sucursal");
q('UPDATE producto SET id_bodega=1 WHERE id_producto=6');
ingreso('y@localhost');$s=[stock(1),stock(2),stock($bar)];$mesa=$mesas[902][0];
list($c,$r,$b)=enviar($mesa);revisar('comanda usa equivalente de Y y no bodega de caja',$c===200&&stock(1)===$s[0]&&stock(2)===$s[1]&&abs(stock($bar)-$s[2]+1)<.000001,"$c $b");
list($c,$r,$b)=pj('/Caja/vender',venta($mesa));$ventaEq=(int)($r['id_venta']??0);revisar('pagar comanda con equivalente no vuelve a descontar',$c===200&&$ventaEq>0&&stock(2)===$s[1]&&abs(stock($bar)-$s[2]+1)<.000001,"$c $b");
q('UPDATE bodega_equivalente_web SET id_bodega_sucursal=2 WHERE id_bodega=1 AND id_sucursal_intranet=902');
list($c,$r,$b)=api('/Caja/anular',['id_venta'=>$ventaEq,'motivo'=>'PRUEBA CAMBIO DE EQUIVALENTE']);
revisar('anulación devuelve al origen de la comanda aunque cambie configuración',$c===200&&!empty($r['ok'])&&stock($bar)===$s[2]&&stock(1)===$s[0]&&stock(2)===$s[1],"$c $b");
q('DELETE FROM bodega_equivalente_web WHERE id_bodega=1 AND id_sucursal_intranet=902');
// Traspaso entre sucursales: se permite enviar desde la propia, conservando la suma de stock.
ingreso('x@localhost');$s=[stock(1),stock(2)];
list($c,$r,$b)=api('/TraspasoBodega/grabar',['origen'=>1,'destino'=>2,'observacion'=>'ENVIO AUTORIZADO X A Y','lineas'=>[['id_insumo'=>1,'cantidad'=>'5']]]);
revisar('traspaso autorizado resta en origen y suma en destino',$c===200&&!empty($r['ok'])&&stock(1)===$s[0]-5&&stock(2)===$s[1]+5,"$c $b");
foreach (['x@localhost'=>901,'y@localhost'=>902] as $email=>$sid) {
    ingreso($email);$bodega=$sid===901?1:2;$ajena=3-$bodega;$s=[stock(1),stock(2)];
    list($c,$r,$b)=api('/Caja/anular',['id_venta'=>$ventas[$sid],'motivo'=>'ANULACION PROPIA PRUEBA']);
    revisar('anular venta propia devuelve a su bodega',$c===200&&!empty($r['ok'])&&stock($bodega)===$s[$bodega-1]+1&&stock($ajena)===$s[$ajena-1],"$c $b");
    bloqueado('segunda anulación de venta','/Caja/anular',['id_venta'=>$ventas[$sid],'motivo'=>'REINTENTO PRUEBA']);
    list($c,$r,$b)=pj('/Caja/anularEspera',['id'=>$esperas[$sid],'motivo'=>'CIERRE PROPIO PRUEBA']);revisar('anular espera propia funciona',$c===200&&!empty($r['ok']),"$c $b");
    $caja=estado();$id=(int)$caja['id_caja'];
    $efectivo=(int)uno("SELECT c.fondo_fijo+COALESCE((SELECT sum(pv.monto_pagado-COALESCE(pv.propina,0)) FROM pago_venta pv JOIN venta v USING(id_venta) WHERE v.id_caja=c.id_caja AND pv.id_fpago=1 AND COALESCE(v.mensaje_pedido,'') NOT LIKE 'ANULADA%'),0) FROM caja c WHERE c.id_caja=$id");
    $stockAntes=[stock(1),stock(2)];
    list($c,$r,$b)=api('/Caja/cerrar',['efectivo_contado'=>$efectivo]);
    revisar('cierre propio cuadra y deja caja cerrada',$c===200&&!empty($r['id_caja'])&&estado()===null&&(int)uno('SELECT diferencia FROM caja WHERE id_caja='.$id)===0,"$c $b");
    revisar('cierre no modifica stock de ninguna sucursal',$stockAntes===[stock(1),stock(2)]);
}
// Las asignaciones locales y el permiso antiguo no amplían el acceso de la intranet.
ingreso('ambas@localhost');
list($c,$s,$b)=api('/SucursalTrabajo/actual');
revisar('asignaciones locales dobles no amplían la sucursal de la intranet',$c===200&&$s['id_sucursal']===901&&$s['propias']===[901]&&!$s['puede_elegir']&&!$s['puede_ver_todas'],$b);
bloqueado('usuario con asignaciones dobles no cambia a Y','/SucursalTrabajo/elegir',['id_sucursal'=>902]);
bloqueado('usuario normal no elige Todas','/SucursalTrabajo/elegir',['id_sucursal'=>-1]);
q("INSERT INTO permiso_web(id_rol,modulo,autoriza) SELECT 3,'TodasLasSucursales',true WHERE NOT EXISTS(SELECT 1 FROM permiso_web WHERE id_rol=3 AND modulo='TodasLasSucursales')");
q("UPDATE permiso_web SET autoriza=true WHERE id_rol=3 AND modulo='TodasLasSucursales'");
bloqueado('permiso local antiguo tampoco autoriza el cambio','/SucursalTrabajo/elegir',['id_sucursal'=>902]);
// v1.97.0 (pedido del usuario: "datamaule puede ver todo, y los admins ven de su negocio solamente"): gerencia de la
// empresa (rol local 1) y administradores (esadmin) eligen sucursal y Todas dentro de su empresa; no cambian de empresa.
ingreso('gerenciax@localhost');
list($c,$s,$b)=api('/SucursalTrabajo/actual');revisar('gerencia local parte en X y puede elegir sucursal y Todas',$c===200&&$s['id_sucursal']===901&&$s['puede_elegir']&&$s['puede_ver_todas']&&count($s['elegibles'])===2,$b);
$antes=foto();list($c,$r,$b)=api('/Login/relogin',['username'=>'gerenciax@localhost','empresa'=>1251,'sucursal'=>902,'id_rol_intranet'=>1]);
list($ce,$r,$b)=api('/SucursalTrabajo/actual');revisar('gerencia local no cambia de empresa por Login/relogin ni falsifica el rol de la intranet',$c===303&&$ce===200&&$r['id_sucursal']===901&&$antes===foto(),"$c $b");
bloqueado('gerencia local no reasigna usuarios desde la web','/Configuraciones/usuarioSucursal',['id_usuario'=>3,'id_sucursal'=>902,'asignar'=>1]);
list($c,$r,$b)=api('/SucursalTrabajo/elegir',['id_sucursal'=>902]);revisar('gerencia local cambia a Y',$c===200&&$r['id_sucursal']===902,"$c $b");
if (!estado()) { list($c,$r,$b)=api('/Caja/abrir',['id_control_caja'=>$controles[902],'fondo'=>'0']);revisar('gerencia local abre caja en Y',$c===200&&!empty($r['ok']),"$c $b"); }
revisar('la caja de gerencia es de Y',(int)uno('SELECT cc.id_sucursal_intranet FROM caja c JOIN control_caja cc USING(id_control_caja) WHERE c.id_caja='.(int)(estado()['id_caja']??0))===902);
list($c,$m,$b)=api('/Caja/mesas');$ids=array_column($m['mesas']??[],'id_mesa');
revisar('gerencia en Y ve las mesas de Y y no las de X',$c===200&&!array_intersect($mesas[901],$ids)&&count(array_intersect($mesas[902],$ids))===count($mesas[902]),$b);
q('UPDATE caja SET cerrada=true WHERE id_usuario=6 AND cerrada IS FALSE');   // libera la CAJA Y para el soporte, más abajo
list($c,$b)=pedir(BASE.'/Caja/ticket/'.$ventas[902]);revisar('gerencia local ve el ticket de una venta de Y',$c===200,"$c ".substr(strip_tags($b),0,150));
list($c,$d,$b)=api('/Configuraciones/multisucursal');revisar('gerencia local lee la configuración entre sucursales',$c===200&&!empty($d['disponible'])&&count($d['sucursales']??[])===2,"$c ".substr($b,0,200));
list($c,$r,$b)=api('/Configuraciones/guardarMultisucursal',['id_sucursal'=>902,'campo'=>'id_bodega_venta','valor'=>2]);revisar('gerencia local guarda la configuración de Y',$c===200&&empty($r['error']),"$c $b");
list($c,$r,$b)=api('/SucursalTrabajo/elegir',['id_sucursal'=>-1]);revisar('gerencia local elige Todas para reportes',$c===200&&$r['id_sucursal_reportes']===0,"$c $b");
list($c,$r,$b)=api('/SucursalTrabajo/elegir',['id_sucursal'=>901]);revisar('gerencia local vuelve a X',$c===200&&$r['id_sucursal']===901,"$c $b");
list($c,$html)=pedir(BASE.'/Configuraciones');revisar('Configuraciones muestra Sucursales a gerencia, sin casillas antiguas ni texto fijo de soporte',$c===200&&str_contains($html,"openTab(event, 'sucursales')")&&!str_contains($html,'id="cuerpoSucUsuarios"')&&!str_contains($html,'Solo el superadministrador'));
// Un usuario marcado como administrador (esadmin) sin ser gerencia también elige; al quitarle la marca vuelve a su sucursal.
q('UPDATE usuario SET esadmin=true WHERE id_usuario=3');
ingreso('x@localhost');
list($c,$s,$b)=api('/SucursalTrabajo/actual');revisar('administrador (esadmin) de la empresa puede elegir sucursal y Todas',$c===200&&$s['puede_elegir']&&$s['puede_ver_todas'],$b);
q('UPDATE usuario SET esadmin=false WHERE id_usuario=3');
ingreso('x@localhost');
list($c,$s,$b)=api('/SucursalTrabajo/actual');revisar('sin la marca de administrador vuelve a quedar solo en X',$c===200&&$s['id_sucursal']===901&&!$s['puede_elegir']&&!$s['puede_ver_todas'],$b);
// Caja antigua de Y del cajero de X: no debe cambiar su sucursal ni habilitar datos de Y.
$vieja=(int)uno("INSERT INTO caja(fecha,id_usuario,cerrada,fondo_fijo,nombre_computador,id_control_caja) VALUES(now(),3,false,0,'CAJA WEB',".$controles[902].") RETURNING id_caja");
list($c,$s,$b)=api('/SucursalTrabajo/actual');revisar('caja antigua ajena no sustituye la sucursal de intranet',$c===200&&$s['id_sucursal']===901,$b);
list($c,$r,$b)=api('/Caja/estado');revisar('caja antigua de otra sucursal no se usa para cobrar',$c===200&&empty($r['caja']),$b);
bloqueado('informe de caja antigua ajena','/Caja/cierreTicket/'.$vieja);
q('UPDATE caja SET cerrada=true WHERE id_caja='.$vieja);
// Soporte DATAMAULE también cambia y abre caja en cada sucursal.
ingreso('soporte@localhost');
list($c,$s,$b)=api('/SucursalTrabajo/actual');revisar('soporte DATAMAULE puede elegir entre sucursales y Todas',$c===200&&$s['puede_elegir']&&$s['puede_ver_todas']&&count($s['elegibles'])===2,$b);
foreach ([902,901,902] as $sid) {
    list($c,$r,$b)=api('/SucursalTrabajo/elegir',['id_sucursal'=>$sid]);revisar('soporte cambia internamente a '.$sid,$c===200&&$r['id_sucursal']===$sid,$b);
    if (!estado()) { list($c,$r,$b)=api('/Caja/abrir',['id_control_caja'=>$controles[$sid],'fondo'=>0]);revisar('soporte abre caja en '.$sid,$c===200&&!empty($r['ok']),$b); }
    revisar('caja de soporte corresponde a su selección',(int)uno('SELECT cc.id_sucursal_intranet FROM caja c JOIN control_caja cc USING(id_control_caja) WHERE c.id_caja='.(int)estado()['id_caja'])===$sid);
    list($c,$r,$b)=api('/Caja/mesas');$otro=$sid===901?902:901;revisar('soporte ve mesas de la sucursal elegida',!array_intersect($mesas[$otro],array_column($r['mesas']??[],'id_mesa')));
}
list($c,$s,$b)=api('/SucursalTrabajo/elegir',['id_sucursal'=>-1]);revisar('soporte puede elegir Todas para reportes',$c===200&&$s['id_sucursal_reportes']===0,$b);
q("UPDATE permiso_web SET autoriza=false WHERE id_rol=3 AND modulo='TodasLasSucursales'");
// v1.97.0 (pedido del usuario): con UNA sola sucursal vigente, gerencia y administradores no ven Cambiar sucursal;
// DATAMAULE sigue viendo Cambiar empresa.
q('UPDATE empresa_sucursal SET vigente=false WHERE id_sucursal_intranet=902');
ingreso('gerenciax@localhost');
list($c,$html)=pedir(BASE.'/Dashboard');
list(,$s,$b)=api('/SucursalTrabajo/actual');
revisar('una sola sucursal: gerencia no ve el botón ni la ventana de cambio',$c===200&&!str_contains($html,'id="btnCambiarEmpresa"')&&!str_contains($html,'id="modalCambioClienteSucursal"')&&empty($s['puede_elegir']),$b);
ingreso('soporte@localhost');
list($c,$html)=pedir(BASE.'/Dashboard');
revisar('una sola sucursal: DATAMAULE sigue viendo Cambiar empresa',$c===200&&(bool)preg_match('/id="btnCambiarEmpresa".*?Cambiar empresa/s',$html));
q('UPDATE empresa_sucursal SET vigente=true WHERE id_sucursal_intranet=902');
if (!defined('BASEPATH')) define('BASEPATH',__DIR__);
$dic=include $entorno.'/web/application/cache/conexiones_tenant.php';
revisar('todas las sucursales usan una sola conexión sin sufijos',count($dic)===1&&($dic['76123456-7']['bd']??'')==='multisucursal_prueba',json_encode($dic));
terminar('un RUT, una base y varias sucursales');
