<?php
// Intranet ficticia, solo para el servidor local creado por ejecutar.py.
if (!getenv('MULTI_RAIZ'))  {
    http_response_code(404);
    exit;
}
header('Content-Type: application/json');
$p=json_decode(file_get_contents('php://input'),true) ?: $_POST;
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
$mode=trim(@file_get_contents(getenv('MULTI_RAIZ').'/modo.txt'));
$baseY=$mode==='base_caida'?'base_inexistente_prueba':'multisucursal_prueba';
$client=['id'=>1251,'id_cliente_intranet'=>1251,'nombre'=>'EMPRESA FICTICIA MULTISUCURSAL','rut'=>76123456,'dv'=>'7','giro'=>'PRUEBAS','con'=>[['srv'=>base64_encode('localhost'),'name'=>base64_encode('multisucursal_prueba')]],'con_sucursal'=>[['id_sucursal'=>901,'srv'=>base64_encode('localhost'),'name'=>base64_encode('multisucursal_prueba')],['id_sucursal'=>902,'srv'=>base64_encode('localhost'),'name'=>base64_encode($baseY)]], 'listasucursales'=>[], 'lista_cajas_autorizadas'=>[]];
foreach([901=>'X',902=>'Y'] as $id=>$label) {
    $client['listasucursales'][]=['id_sucursal_cliente'=>$id,'nombre_sucursal'=>'SUCURSAL '.$label.' PRUEBA','vigente'=>'t','direccion'=>'CALLE '.$label.' 123','nombre_fantasia'=>'LOCAL '.$label];
    $client['lista_cajas_autorizadas'][]=['id_control_caja'=>$id===901?9101:9201,'id_sucursal'=>$id,'caja_n'=>1,'nombre_caja'=>'CAJA '.$label.' PRUEBA','vigente'=>'t','id_software'=>24];
}
if(str_contains($path,'validarCliente')) {
    echo json_encode([$client]);
    exit;
}
$method=basename($path);
$usuario=['id_usuario_appweb'=>999,'id_cliente'=>1251,'id_software'=>24,'id_sucursal'=>str_starts_with($p['username']??'','norte')?902:901,'id_usuario_cliente'=>1,'correo_acceso'=>$p['username']??'prueba@localhost','nombre_conexion'=>'76123456-7','autoriza_cambio_conexion'=>'f','id_rol'=>1,'nombre_usuario'=>'PRUEBA','rut'=>76123456,'dv'=>'7','nombre_cliente'=>'EMPRESA FICTICIA MULTISUCURSAL','nombre_fantasia'=>'EMPRESA FICTICIA','abreviatura'=>'RESTO'];
$uid = str_starts_with($p['username']??'', 'gerenciax@') ? 6 : (str_starts_with($p['username']??'', 'x@') ? 3 : (str_starts_with($p['username']??'', 'y@') ? 4 : (str_starts_with($p['username']??'', 'ambas@') ? 5 : 1)));
$usuario['id_usuario_cliente'] = $uid;
$usuario['id_sucursal'] = $uid === 4 ? 902 : 901;
$usuario['id_rol'] = $uid === 1 ? 1 : 3;
$data=match($method) {
    'index','relogin'=>$usuario,
    'empresas_usuario'=>[['id_cliente'=>1251,'nombre_cliente'=>'EMPRESA FICTICIA MULTISUCURSAL','nombre_fantasia'=>'EMPRESA FICTICIA']],
    'sucursal_por_defecto'=>['id_sucursal_cliente'=>901],
    'conexiones_usuario'=>[['nombre_conexion'=>'76123456-7']],
    default=>[]
}
;
if($method==='relogin' && (int)($p['id_empresa']??0)!==1251) {
    http_response_code(403);
    echo json_encode(['ok'=>false,'mensaje'=>'Empresa ajena']);
    exit;
}
echo json_encode(['ok'=>true,'data'=>$data,'access_token'=>'token-ficticio-prueba','expires_in'=>3600]);
