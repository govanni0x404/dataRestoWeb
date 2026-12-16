<?php
/** Prueba aislada: requiere dos COPIAS locales llamadas sucursal_x / sucursal_y y la intranet ficticia. */
require __DIR__.'/../lib_pruebas.php';
$entorno = (string)getenv('DOS_BASES_RAIZ');
$puerto = (int)getenv('DOS_BASES_PG_PORT');
$usuarioPg = (string)getenv('DOS_BASES_PG_USER');
$web = (int)getenv('DOS_BASES_WEB_PORT');
if (($argv[2] ?? '') !== 'COPIA' || $entorno === '' || !is_file($entorno . '/entorno-aislado')
|| BASE !== 'http://127.0.0.1:' . $web . '/index.php' || $puerto < 1024)  {
    fwrite(STDERR, "Ejecuta esta prueba mediante tests/dos_bases/ejecutar.py: solo admite las copias aisladas.\n");
    exit(1);
}
$dbs=[];
foreach(['X'=>'sucursal_x','Y'=>'sucursal_y'] as $label=>$db) {
    $dbs[$label]=pg_connect("host=127.0.0.1 port=$puerto user=$usuarioPg dbname=$db",PGSQL_CONNECT_FORCE_NEW);
    if (!$dbs[$label])  {
        fwrite(STDERR, 'Sin base de prueba');
        exit(1);
    }
    $r = pg_query($dbs[$label], 'SHOW data_directory');
    if (pg_fetch_result($r, 0, 0) !== $entorno . '/pg')  {
        fwrite(STDERR, 'La base no pertenece al entorno aislado');
        exit(1);
    }
}
function q($base,$sql) {
    $r=pg_query($GLOBALS['dbs'][$base],$sql);
    if(!$r)throw new Exception(pg_last_error($GLOBALS['dbs'][$base]));
    return pg_fetch_all($r)?:[];
}
function uno($base,$sql) {
    $a=q($base,$sql);
    return $a?reset($a[0]):null;
}
function foto($base) {
    $out=[];
    foreach(['venta','detalle_venta','caja','detalle_caja','pago_venta','caja_venta_token','stock_insumo','kardex_insumo_web','cotizacion','detalle_cotizacion'] as $t)$out[$t]=uno($base,"SELECT md5(COALESCE(string_agg(row_to_json(t)::text,',' ORDER BY row_to_json(t)::text),'')) FROM $t t");
    return $out;
}
function postJson($url,$datos) {
    $ch=curl_init(BASE.$url);
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIEJAR=>$GLOBALS['__cookies'],CURLOPT_COOKIEFILE=>$GLOBALS['__cookies'],CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($datos),CURLOPT_TIMEOUT=>30,CURLOPT_HTTPHEADER=>['Content-Type: application/json','X-Requested-With: XMLHttpRequest','X-CSRF-Token: '.$GLOBALS['__token']]]);
    $b=(string)curl_exec($ch);
    $c=curl_getinfo($ch,CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$c,json($b),$b];
}
function menu() {
    list($c,$b)=pedir(BASE.'/Dashboard',null,false);
    if(preg_match('/csrf-web" content="([a-f0-9]+)"/',$b,$m))$GLOBALS['__token']=$m[1];
    return [$c,$b];
}
function ingreso($email) {
    salir();
    list($c,$b)=pedir(BASE.'/Login/new_user',['username'=>$email,'password'=>'ficticia'],false);
    revisar("ingreso $email",$c===303,"$c ".substr(strip_tags($b),0,200));
    $GLOBALS['correo']=$email;
    menu();
}
function cambiar($id) {
    $fotos=[foto('X'),foto('Y')];
    list($c,$b)=pedir(BASE.'/Login/relogin',['username'=>$GLOBALS['correo'],'empresa'=>1251,'sucursal'=>$id,'nConexion'=>'']);
    revisar("cambiar a sucursal $id",$c===303,"$c ".substr(strip_tags($b),0,240));
    menu();
    revisar('cambiar no modifica ventas, cajas, pedidos ni stock de ninguna base',$fotos===[foto('X'),foto('Y')]);
}
function actual($label) {
    $id=$label==='X'?901:902;
    $otra=$label==='X'?'Y':'X';
    list($c,$html)=menu();
    revisar("menú usa usuario de base $label",$c===200&&str_contains($html,'GERENCIA '.$label));
    if(!defined('BASEPATH'))define('BASEPATH',__DIR__);
    $dic=include $GLOBALS['entorno'].'/web/application/cache/conexiones_tenant.php';
    $nombre=$label==='X'?'76123456-7':'76123456-7_s902';
    revisar("diccionario apunta a base $label",($dic[$nombre]['bd']??'')===($label==='X'?'sucursal_x':'sucursal_y'));
    list($c,$b)=pedir(BASE.'/SucursalTrabajo/actual');
    $s=json($b);
    revisar("solo una sucursal activa en $label",$c===200&&empty($s['multisucursal'])&&($s['id_sucursal']??0)===$id,$b);
    list($c,$b)=pedir(BASE.'/Caja/catalogo?id_lprecio=1');
    $cat=json($b);
    $p=null;
    foreach($cat['productos']??[] as $x)if($x['id_producto']===6)$p=$x;
    revisar("catálogo propio de $label",$p&&$p['nombre']==='PRODUCTO '.$label.' PRUEBA'&&$p['precio']===($label==='X'?1500:2700),json_encode($p));
    preg_match('/<script type="application\/json" id="ceSucursalesActual">(.*?)<\/script>/s',$html,$m);
    $lista=json($m[1]??'[]');
    $otras=array_values(array_filter($lista,fn($x)=>!empty($x['otra_base'])));
    revisar("desde $label el menú ofrece $otra como otra base",count($otras)===1&&$otras[0]['id']===($id===901?902:901),json_encode($lista));
    list($c,$b)=pedir(BASE.'/Login/sucursalesEmpresa?empresa=1251');
    revisar('consulta de sucursales responde con dos opciones',$c===200&&count(json($b)['sucursales']??[])===2,$b);
    foreach($cat['formas_pago']??[] as $x)if(!empty($x['efectivo']))$GLOBALS['efectivo']=$x;
    foreach($cat['documentos']??[] as $x)if(empty($x['electronico'])&&!empty($x['habilitado'])&&empty($x['requiere_cliente']))$GLOBALS['doc']=$x;
    $GLOBALS['prod']=$p;
    return $cat;
}
function caja() {
    list($c,$b)=pedir(BASE.'/Caja/estado');
    return json($b)['caja']??null;
}
function abrir($label) {
    list($c,$b)=pedir(BASE.'/Caja/cajasParaAbrir');
    $ap=json($b);
    revisar("solo caja de $label disponible",count($ap['cajas_control']??[])===1&&str_contains($ap['cajas_control'][0]['nombre'],'CAJA '.$label),$b);
    if(!caja()) {
        list($c,$b)=pedir(BASE.'/Caja/abrir',['fondo'=>'10000','id_control_caja'=>$ap['cajas_control'][0]['id']??0]);
        revisar("abrir caja $label",$c===200&&!empty(json($b)['ok']),$b);
    }
    revisar("caja $label abierta",!!caja());
}
function stock($label) {
    return (float)uno($label,'SELECT sum(saldo) FROM stock_insumo WHERE id_insumo=1');
}
function venta($token,$mesa=0,$total=null) {
    $p=$GLOBALS['prod'];
    return ['id_mesa'=>$mesa,'parcial'=>null,'id_tdocumento'=>$GLOBALS['doc']['id_tdocumento'],'id_lprecio'=>1,'id_cliente'=>0,'descuento'=>0,'propina'=>0,'observacion'=>'PRUEBA DOS BASES '.$token,'retira'=>'','delivery'=>null,'id_delivery'=>0,'factura'=>null,'detalle'=>$mesa?[]:[['id_producto'=>6,'cantidad'=>1,'agregados'=>[],'nota'=>'','notas_agregados'=>new stdClass(),'menu'=>[],'sushi'=>null]],'pagos'=>[['id_fpago'=>$GLOBALS['efectivo']['id_fpago'],'monto'=>$total??$p['precio']]],'token'=>$token];
}
function venderEn($label,$token) {
    $otra=$label==='X'?'Y':'X';
    $f=foto($otra);
    $s=stock($label);
    $e=caja();
    $n=(int)uno($label,'SELECT count(*) FROM venta');
    $v=venta($token);
    list($c,$r,$b)=postJson('/Caja/vender',$v);
    $id=(int)($r['id_venta']??0);
    revisar("venta directa en $label",$c===200&&$id>0,"$c $b");
    revisar("venta queda en base $label",(int)uno($label,'SELECT count(*) FROM venta')===$n+1);
    $a=caja();
    revisar("total y efectivo correctos en $label",$a['ventas']===$e['ventas']+$GLOBALS['prod']['precio']&&$a['efectivo_esperado']===$e['efectivo_esperado']+$GLOBALS['prod']['precio']);
    revisar("stock descontado una unidad en $label",abs(($s-stock($label))-1)<0.000001,"$s -> ".stock($label));
    revisar("venta $label no altera $otra",$f===foto($otra));
    list($c,$r2,$b)=postJson('/Caja/vender',$v);
    revisar("reintento en $label identifica cobro ya registrado",($c===200&&($r2['id_venta']??0)===$id)||($c===409&&str_contains($b,"venta $id,")),"$c $b");
    revisar("reintento en $label sin duplicar venta ni stock",(int)uno($label,'SELECT count(*) FROM venta')===$n+1&&abs(($s-stock($label))-1)<0.000001);
    list($c,$html)=pedir(BASE.'/Caja/ticket/'.$id,null,false);
    revisar("ticket de $label usa su producto y precio",$c===200&&str_contains($html,'PRODUCTO '.$label.' PRUEBA')&&str_contains($html,number_format($GLOBALS['prod']['precio'],0,',','.')));
    $v['token']=bin2hex(random_bytes(16));
    $v['pagos'][0]['monto']--;
    $f0=foto($label);
    list($c,$r,$b)=postJson('/Caja/vender',$v);
    revisar("pago insuficiente en $label rechazado sin grabar",$c>=400&&$f0===foto($label),"$c $b");
    return $id;
}
function sincronizar($label) {
    $otra=$label==='X'?'Y':'X';
    $antes=foto($otra);
    list($c,$b)=pedir(BASE.'/Configuraciones/sincronizarEmpresas',[]);
    $r=json($b);
    revisar("sincronizar datos de empresa en $label",$c===200&&!empty($r['resultado'][0]['ok']),substr($b,0,300));
    $id=$label==='X'?901:902;
    revisar("sincronizar deja solo la sucursal propia en $label",(int)uno($label,"SELECT count(*) FROM empresa_sucursal WHERE vigente IS NOT FALSE")===1&&(int)uno($label,"SELECT min(id_sucursal_intranet) FROM empresa_sucursal WHERE vigente IS NOT FALSE")===$id);
    revisar('sincronizar no altera las ventas ni stock de la otra base',$antes===foto($otra));
}
function anularYCerrar($label,$id) {
    $otra=$label==='X'?'Y':'X';
    $antes=foto($otra);
    $st=stock($label);
    $e=caja();
    $precio=$GLOBALS['prod']['precio'];
    list($c,$b)=pedir(BASE.'/Caja/anular',['id_venta'=>$id,'motivo'=>'Prueba aislada dos bases']);
    revisar("anular venta en $label",$c===200&&!empty(json($b)['ok']),"$c $b");
    $a=caja();
    revisar("anulación devuelve stock y dinero en $label",abs(stock($label)-$st-1)<0.000001&&$a['ventas']===$e['ventas']-$precio&&$a['efectivo_esperado']===$e['efectivo_esperado']-$precio);
    revisar("anular en $label no toca $otra",$antes===foto($otra));
    $antesPropio=foto($label);
    list($c,$b)=pedir(BASE.'/Caja/anular',['id_venta'=>$id,'motivo'=>'Reintento']);
    revisar("segunda anulación en $label se rechaza sin devolver dos veces",$c>=400&&$antesPropio===foto($label));
    $e=caja();
    $declarado=[];
    foreach($e['por_forma_pago']??[] as $p)if(empty($p['efectivo']))$declarado[$p['id_fpago']]=$p['monto'];
    list($c,$b)=pedir(BASE.'/Caja/cerrar',['efectivo_contado'=>$e['efectivo_esperado'],'declarado'=>$declarado]);
    $r=json($b);
    revisar("cerrar caja $label cuadra",$c===200&&!empty($r['id_caja'])&&($r['entregado']??-1)===$e['efectivo_esperado'],"$c $b");
    revisar("caja $label queda cerrada",caja()===null);
    revisar("cierre de $label no cambia $otra",$antes===foto($otra));
}
// Preparación exclusivamente en las dos copias dedicadas. Mismo id de producto, diferentes nombres y precios.
foreach(['X','Y'] as $label) {
    q($label,"UPDATE configuracion SET usar_integraciones_web=false,usar_monitor_cocina_web=false,usar_totem_web=false,admin_anular_venta_web=false,usar_correo_electronico=false,informar_anulaciones_mail=false,imprimir_comprobante_anulacion=false,inventario_cierre_caja=false");
    q($label,"UPDATE caja SET cerrada=true WHERE cerrada IS FALSE");
    q($label,"UPDATE mesa SET disponible=true,id_cotizacion=0,bloqueo_caja=false,bloqueo_pedido=false");
    q($label,"UPDATE cotizacion SET pagado=true WHERE pagado IS NOT TRUE AND id_mesa>0");
    q($label,"UPDATE usuario SET nombre_usuario='GERENCIA $label' WHERE id_usuario=1");
    q($label,"UPDATE producto SET nombre_producto='PRODUCTO $label PRUEBA',id_receta=1 WHERE id_producto=6");
    q($label,"UPDATE receta SET rendimiento=1 WHERE id_receta=1");
    q($label,"DELETE FROM detalle_receta WHERE id_receta=1");
    q($label,"INSERT INTO detalle_receta(id_receta,id_insumo,cantidad,vigente) VALUES(1,1,1,true)");
    q($label,"UPDATE insumo SET umedida_inventario=1,umedida_receta=1 WHERE id_insumo=1");
    $precio=$label==='X'?1500:2700;
    q($label,"UPDATE detalle_lprecio SET total=$precio,neto=round($precio/1.19),iva=$precio-round($precio/1.19) WHERE id_producto=6 AND id_lprecio=1");
}
$token=bin2hex(random_bytes(16));
ingreso('prueba@localhost');
sincronizar('X');
actual('X');
abrir('X');
$idX=venderEn('X',$token);
$cajaX=caja();
cambiar(902);
sincronizar('Y');
actual('Y');
abrir('Y');
$idY=venderEn('Y',$token);
$cajaY=caja();
revisar('el mismo token funciona independientemente en las dos bases',(int)uno('X',"SELECT count(*) FROM caja_venta_token WHERE token='$token' AND id_venta>0")===1&&(int)uno('Y',"SELECT count(*) FROM caja_venta_token WHERE token='$token' AND id_venta>0")===1);
cambiar(901);
actual('X');
revisar('al volver a X conserva su caja y totales',caja()===$cajaX);
cambiar(902);
actual('Y');
revisar('al volver a Y conserva su caja y totales',caja()===$cajaY);
// Mesa: stock al enviar, cambiar de base y regresar antes del cobro.
list($c,$b)=pedir(BASE.'/Caja/mesas');
$mesa=0;
foreach(json($b)['mesas']??[] as $m)if($m['estado']==='libre'&&empty($m['con_pedido'])&&empty($m['reserva'])) {
    $mesa=$m['id_mesa'];
    break;
}
revisar('hay mesa libre en Y',$mesa>0);
$stock=stock('Y');
$fx=foto('X');
list($c,$r,$b)=postJson('/Caja/enviarMesa',['id_mesa'=>$mesa,'id_lprecio'=>1,'observacion'=>'MESA DOS BASES','detalle'=>[['id_producto'=>6,'cantidad'=>1,'agregados'=>[],'nota'=>'','menu'=>[],'sushi'=>null]]]);
revisar('enviar comanda en Y',$c===200,"$c $b");
revisar('comanda descuenta solo en Y',abs(($stock-stock('Y'))-1)<0.000001&&$fx===foto('X'));
cambiar(901);
actual('X');
revisar('pedido de Y no aparece en X',(int)uno('X',"SELECT count(*) FROM cotizacion WHERE observaciones_generales='MESA DOS BASES'")===0);
// v1.101.0: la misma mesa (mismo número) está ocupada en Y y libre en X: cada base tiene sus propias mesas
list($c,$b)=pedir(BASE.'/Caja/mesas');
$enX=null;
foreach(json($b)['mesas']??[] as $m)if((int)$m['id_mesa']===(int)$mesa)$enX=$m;
revisar('la mesa ocupada en Y sigue libre en X',$enX&&$enX['estado']==='libre'&&empty($enX['con_pedido']),json_encode($enX));
cambiar(902);
actual('Y');
$stockDespues=stock('Y');
$fy=foto('X');
list($c,$r,$b)=postJson('/Caja/vender',venta(bin2hex(random_bytes(16)),$mesa,2700));
revisar('cobrar mesa después de volver a Y',$c===200&&!empty($r['id_venta']),"$c $b");
revisar('cobrar no descuenta stock otra vez ni toca X',stock('Y')===$stockDespues&&$fy===foto('X'));
// Rechazos y continuidad de la sesión.
$fotos=[foto('X'),foto('Y')];
list($c,$b)=pedir(BASE.'/Login/sucursalesEmpresa?empresa=999999');
revisar('empresa ajena rechazada',!json($b)['ok']);
list($c,$b)=pedir(BASE.'/Login/relogin',['username'=>$GLOBALS['correo'],'empresa'=>999999,'sucursal'=>901]);
menu();
actual('Y');
revisar('rechazo no altera datos de ninguna base',$fotos===[foto('X'),foto('Y')]);
// Ingreso directo a la secundaria, sin pasar primero por la principal.
ingreso('norte@localhost');
actual('Y');
// Falla del destino: debe conservar la sesión y el diccionario que usan los agentes.
cambiar(901);
actual('X');
$fotos=[foto('X'),foto('Y')];
file_put_contents($GLOBALS['entorno'].'/modo.txt','base_caida');
try  {
    list($c,$b)=pedir(BASE.'/Login/relogin',['username'=>$GLOBALS['correo'],'empresa'=>1251,'sucursal'=>902]);
    revisar('base de destino inexistente muestra aviso',str_contains($b,'No se pudo entrar')&&str_contains($b,'base'),"$c ".substr(strip_tags($b),0,150));
    menu();
    list($c,$b)=pedir(BASE.'/SucursalTrabajo/actual');
    revisar('fallo de destino conserva la sucursal X',(json($b)['id_sucursal']??0)===901,$b);
    $dic=include $GLOBALS['entorno'].'/web/application/cache/conexiones_tenant.php';
    revisar('fallo de destino conserva la conexión de impresión y app de Y',($dic['76123456-7_s902']['bd']??'')==='sucursal_y',json_encode($dic));
    revisar('fallo de destino no cambia ventas ni stock',$fotos===[foto('X'),foto('Y')]);
}
finally {
    file_put_contents($GLOBALS['entorno'].'/modo.txt','');
}
cambiar(902);
actual('Y');
venderEn('Y',bin2hex(random_bytes(16)));
anularYCerrar('Y',$idY);
cambiar(901);
actual('X');
anularYCerrar('X',$idX);
// v1.98.2 (caso real: la base de una sucursal se creó copiando la de la otra y no tiene anotada su propia sucursal):
// la ventana Cambiar empresa igual muestra la sucursal actual y ofrece la otra base (antes decía "Sucursal única")
q('Y',"DROP TABLE IF EXISTS es_respaldo_prueba; CREATE TABLE es_respaldo_prueba AS SELECT * FROM empresa_sucursal");
try {
    q('Y',"UPDATE empresa_sucursal SET id_sucursal_intranet=901, nombre_sucursal='SUCURSAL X PRUEBA'");
    cambiar(902);
    list($c,$html)=menu();
    preg_match('/<script type="application\/json" id="ceSucursalesActual">(.*?)<\/script>/s',$html,$m);
    $lista=json($m[1]??'[]');
    $ids=array_map(fn($x)=>[$x['id'],!empty($x['otra_base'])],$lista);
    revisar('base Y copiada de X: la ventana muestra Y (actual) y ofrece X como otra base',$ids===[[902,false],[901,true]],json_encode($lista));
    list($c,$b)=pedir(BASE.'/Login/sucursalesEmpresa?empresa=1251');
    $r=json($b);
    $ids=array_map(fn($x)=>[$x['id'],!empty($x['otra_base'])],$r['sucursales']??[]);
    revisar('base Y copiada de X: la consulta de sucursales ofrece las dos',$c===200&&count($ids)===2&&count(array_filter($ids,fn($x)=>$x[1]))===1,$b);
} finally {
    q('Y',"DELETE FROM empresa_sucursal; INSERT INTO empresa_sucursal SELECT * FROM es_respaldo_prueba; DROP TABLE es_respaldo_prueba");
}
cambiar(901);
// ---------------- v1.101.0 (pedido del usuario): mesas y garzones separados en las dos bases ----------------
echo "Mesas y garzones separados en dos bases:\n";
function mesasVisibles() {
    list($c,$b)=pedir(BASE.'/Caja/mesas');
    return array_map(fn($m)=>(int)$m['id_mesa'],json($b)['mesas']??[]);
}
function garzon($nombre,$pin) {
    list($c,$b)=pedir(BASE.'/Garzones/guardar',['id'=>0,'nombre'=>$nombre,'pin'=>$pin,'pin2'=>$pin,'vigente'=>'1']);
    revisar("crear garzón $nombre",$c===200&&(int)(json($b)['id']??0)>0,"$c $b");
}
function contar($label,$nombre) { return (int)uno($label,"SELECT count(*) FROM usuario WHERE nombre_usuario='$nombre'"); }
function pinEquipo($pin) {
    abrirPagina(BASE.'/Garzon/salir');
    $GLOBALS['__token']='';
    list($c,$html)=abrirPagina(BASE.'/Garzon');
    preg_match('/TOKEN = "([a-f0-9]+)"/',$html,$m);
    list($c,$b)=pedir(BASE.'/Garzon/entrar',['pin'=>$pin,'token'=>$m[1]??''],false);
    return [$c,json($b),$b];
}
foreach(['X','Y'] as $l)q($l,"UPDATE configuracion SET usar_garzones_web=true,garzon_volver_pin_web=true");
abrir('X');   // la Caja muestra las mesas con la caja abierta (las dos se cerraron más arriba)
// Mesas: se desactiva una mesa distinta en cada base (mismo número de mesa en las dos)
$todas=mesasVisibles();
revisar('hay mesas para probar',count($todas)>=3,json_encode($todas));
$m1=$todas[count($todas)-1]??0;
$m2=$todas[count($todas)-2]??0;
q('X',"UPDATE mesa SET vigente=false WHERE id_mesa=$m1");
q('Y',"UPDATE mesa SET vigente=false WHERE id_mesa=$m2");
try {
    $v=mesasVisibles();
    revisar("X muestra sus mesas: no la mesa $m1 (quitada en X) y sí la $m2 (quitada solo en Y)",!in_array($m1,$v,true)&&in_array($m2,$v,true),json_encode($v));
    garzon('garzon solo x','5813');
    garzon('garzon tres x','3579');
    revisar('los garzones de X quedan solo en la base X',contar('X','GARZON SOLO X')===1&&contar('Y','GARZON SOLO X')===0&&contar('Y','GARZON TRES X')===0);
    cambiar(902);
    abrir('Y');
    $v=mesasVisibles();
    revisar("Y muestra sus mesas: no la mesa $m2 (quitada en Y) y sí la $m1 (quitada solo en X)",!in_array($m2,$v,true)&&in_array($m1,$v,true),json_encode($v));
    garzon('garzon solo y','6924');
    garzon('garzon dos y','5813');   // el mismo PIN que un garzón de X: se puede, son bases separadas
    revisar('los garzones de Y quedan solo en la base Y',contar('Y','GARZON SOLO Y')===1&&contar('X','GARZON SOLO Y')===0&&contar('X','GARZON DOS Y')===0);
    list($c,$b)=pedir(BASE.'/Garzones/datos');
    revisar('la lista de garzones de Y no trae los de X',$c===200&&strpos($b,'GARZON SOLO Y')!==false&&strpos($b,'GARZON SOLO X')===false&&strpos($b,'GARZON TRES X')===false,substr($b,0,300));
    list($c,$b)=pedir(BASE.'/Configuraciones/vincularEquipoGarzon',['nombre'=>'Tablet Y','id_sucursal'=>902]);
    revisar('vincular un equipo de garzones en Y',$c===200&&!empty(json($b)['ok']),"$c $b");
    revisar('el equipo queda solo en la base Y',(int)uno('Y',"SELECT count(*) FROM equipo_garzon_web WHERE nombre='Tablet Y' AND vigente")===1&&(int)uno('X',"SELECT count(*) FROM equipo_garzon_web WHERE nombre='Tablet Y'")===0);
    list($c,$r,$b)=pinEquipo('3579');
    revisar('en el equipo de Y no entra el PIN de un garzón que solo está en X',$c>=400&&empty($r['ok']),"$c $b");
    list($c,$r,$b)=pinEquipo('6924');
    revisar('en el equipo de Y entra el garzón de Y',$c===200&&!empty($r['ok']),"$c $b");
    list($c,$html)=abrirPagina(BASE.'/Caja');
    revisar('el garzón trabaja en la base Y (su nombre en la Caja)',strpos($html,'GARZON SOLO Y')!==false);
    $v=mesasVisibles();
    revisar('el garzón de Y ve las mesas de Y',!in_array($m2,$v,true)&&in_array($m1,$v,true),json_encode($v));
    list($c,$r,$b)=pinEquipo('5813');
    list($c2,$html)=abrirPagina(BASE.'/Caja');
    revisar('el PIN repetido entra como el garzón de Y, no como el de X',$c===200&&!empty($r['ok'])&&strpos($html,'GARZON DOS Y')!==false&&strpos($html,'GARZON SOLO X')===false,"$c $b");
    abrirPagina(BASE.'/Garzon/salir');
} finally {
    q('X',"UPDATE mesa SET vigente=true WHERE id_mesa=$m1");
    q('Y',"UPDATE mesa SET vigente=true WHERE id_mesa=$m2");
    q('Y',"UPDATE equipo_garzon_web SET vigente=false");
}
ingreso('prueba@localhost');   // borra la cookie del equipo y vuelve como gerencia
actual('X');
// v1.103.0: Registros con "Solo esta empresa" muestra el registro de sucursales al entrar (va sin la marca empresa=…)
list($c,$b)=pedir(BASE.'/Configuraciones/registros?empresa=esta&buscar=ingreso_bases');
$lin=json($b)['lineas']??[];
revisar('Registros: «Solo esta empresa» muestra la línea ingreso_bases',$c===200&&count($lin)>=1&&str_contains($lin[0]['mensaje'],'"rut":"76'),"$c ".substr($b,0,300));
list($c,$b)=pedir(BASE.'/Configuraciones/registros?empresa=esta&buscar=66.666.666');
revisar('Registros: no trae líneas de otro RUT',$c===200&&count(json($b)['lineas']??[1])===0,substr($b,0,200));
$errorRegistrado = false;
foreach (glob($entorno . '/web/application/logs/base_sucursal_*.log') as $archivo)  {
    foreach (file($archivo, FILE_IGNORE_NEW_LINES) as $linea)  {
        $evento = json_decode($linea, true);
        if (($evento['evento'] ?? '') === 'cambio_empresa' && ($evento['resultado'] ?? '') === 'ERROR'
        && ($evento['id_sucursal_elegida'] ?? 0) === 902) $errorRegistrado = true;
    }
}
revisar('el fallo de base de destino queda registrado para diagnóstico', $errorRegistrado);
terminar('mismo RUT, dos bases y una sucursal por base');
