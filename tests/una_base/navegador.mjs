import {spawn} from 'node:child_process';
import {mkdtempSync,writeFileSync} from 'node:fs';
import {capturaManual} from '../lib_capturas_manual.mjs';
const root=process.env.MULTI_RAIZ,base=`http://127.0.0.1:${process.env.MULTI_WEB_PORT}/index.php`,debug=Number(process.env.MULTI_CHROME_PORT);
if(!root || !debug || !process.env.NAVEGADOR)throw Error('Usa ejecutar.py para crear el entorno aislado');
const browser=spawn(process.env.NAVEGADOR,['--headless','--no-sandbox','--disable-gpu','--remote-debugging-port='+debug,'--user-data-dir='+mkdtempSync(root+'/chrome-'),'about:blank'],{stdio:'ignore'});
const delay=ms=>new Promise(r=>setTimeout(r,ms));
let ws,seq=0;const pending=new Map();let total=0;const errors=[];
try{
 for(let i=0;i<50;i++){try{const tabs=await(await fetch(`http://127.0.0.1:${debug}/json`)).json();ws=new WebSocket(tabs.find(t=>t.type==='page').webSocketDebuggerUrl);break;}catch{}await delay(100);}
 if(!ws)throw Error('No inició navegador');
 await new Promise((r,j)=>{ws.onopen=r;ws.onerror=j});
 ws.onmessage=({data})=>{const d=JSON.parse(data);if(d.id){pending.get(d.id)?.(d);pending.delete(d.id);}else if(d.method==='Runtime.exceptionThrown')errors.push(d.params.exceptionDetails.exception?.description||d.params.exceptionDetails.text);};
 const cmd=(method,params={})=>new Promise((resolve,reject)=>{const id=++seq;const timeout=setTimeout(()=>reject(Error('Tiempo agotado '+method)),15000);pending.set(id,d=>{clearTimeout(timeout);d.error?reject(Error(JSON.stringify(d.error))):resolve(d.result)});ws.send(JSON.stringify({id,method,params}));});
 const js=async expression=>{const r=await cmd('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});if(r.exceptionDetails)throw Error(r.exceptionDetails.text);return r.result.value;};
 const wait=async expression=>{for(let i=0;i<100;i++){try{if(await js(expression))return;}catch{}await delay(100);}console.log('Diagnóstico',await js("JSON.stringify({estado:document.readyState,modal:document.querySelector('#modalCambioClienteSucursal')?.className,empresa:document.querySelector('#ceSelEmpresa')?.outerHTML,sucursal:document.querySelector('#ceSelSucursal')?.outerHTML,errores:document.body.innerText.slice(-800)})"),errors);throw Error('No se cumplió: '+expression);};
 const check=(name,ok)=>{total++;console.log((ok?'ok':'FALLA')+' '+name);if(!ok)throw Error(name)};
 await cmd('Runtime.enable');await cmd('Page.enable');await cmd('Emulation.setDeviceMetricsOverride',{width:1280,height:900,deviceScaleFactor:1,mobile:false});

 const abrir=async ruta=>{await cmd('Page.navigate',{url:base+ruta});await wait("document.readyState==='complete' && !!window.jQuery");await delay(400);};
 const login=async correo=>{
  await cmd('Page.navigate',{url:base+'/Login?normal=1'});await wait("document.readyState==='complete' && !!document.querySelector('[name=username]')");
  await js(`document.querySelector('[name=username]').value=${JSON.stringify(correo)};document.querySelector('[name=password]').value='ficticia';document.querySelector('[name=username]').closest('form').submit();`);
  await wait("location.pathname.includes('Dashboard') || location.pathname.includes('Caja')");await abrir('/Caja');
 };
 const api=async ruta=>js(`fetch(${JSON.stringify(base)}+${JSON.stringify(ruta)},{headers:{'X-Requested-With':'XMLHttpRequest'}}).then(r=>r.json())`);
 for(const [correo,sid,label,otro] of [['x@localhost',901,'X','Y'],['y@localhost',902,'Y','X']]){
  await login(correo);await wait("document.querySelector('#panelApertura')?.offsetParent!==null && document.querySelectorAll('#cboControlCaja option').length>0");
  const opciones=await js("[...document.querySelectorAll('#cboSucursalApertura option')].filter(x=>x.value).map(x=>Number(x.value))");
  check('Apertura de '+label+' ofrece solamente su sucursal',opciones.length===1&&opciones[0]===sid);
  check('Usuario de '+label+' no tiene selector para cambiar sucursal',await js("!document.querySelector('#btnCambiarEmpresa')"));
  await js("document.querySelector('#fondoInicial').value='0';document.querySelector('#btnAbrirCaja').click()");
  await wait("document.querySelector('#panelApertura')?.offsetParent===null && document.querySelector('#lnkMesas')?.offsetParent!==null");
  check('Abrir caja '+label+' desde su botón',true);
  await wait("jQuery.active===0 && !document.querySelector('#page-loader')?.classList.contains('visible')");
  await js("document.querySelector('#lnkMesas').click()");await wait("document.querySelector('#tabMesas')?.classList.contains('active') && document.querySelector('#mesasGrilla')?.offsetParent!==null && document.querySelectorAll('#mesasSectores button').length>0");
  const sectores=await js("document.querySelector('#mesasSectores').innerText");
  check('Mesas de '+label+' no muestran el recinto ajeno',sectores.includes('RECINTO '+label+' PRUEBA')&&!sectores.includes('RECINTO '+otro+' PRUEBA'));
  check('Recinto compartido visible para '+label,sectores.includes('RECINTO COMPARTIDO PRUEBA'));
  await js(`[...document.querySelectorAll('#mesasSectores button')].find(x=>x.textContent.includes('RECINTO ${label} PRUEBA')).click()`);
  await wait("document.querySelectorAll('#mesasGrilla [data-id]').length>=3");
  check('Grilla de '+label+' carga las mesas propias',true);
  await wait("!document.querySelector('#page-loader')?.classList.contains('visible')");await delay(400);
  const imagen=await cmd('Page.captureScreenshot',{format:'png'});writeFileSync(root+'/mesas-'+label+'.png',Buffer.from(imagen.data,'base64'));
  await abrir('/InsumosPorBodega');
  const stock=await js(`fetch('${base}/InsumosPorBodega/detalleStockInsumos',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded','X-Requested-With':'XMLHttpRequest','X-CSRF-Token':document.querySelector('meta[name=csrf-web]').content},body:'id_insumo=1'}).then(r=>r.json())`);
  check('Detalle de stock de '+label+' excluye bodega ajena',Array.isArray(stock)&&stock.some(x=>x.nombre_bodega==='BODEGA '+label+' PRUEBA')&&!stock.some(x=>x.nombre_bodega==='BODEGA '+otro+' PRUEBA'));
  await js(`fetch('${base}/Login/logout_ci')`);
 }
 await login('gerenciax@localhost');
 check('Gerencia local tiene Cambiar sucursal en el menú (no Cambiar empresa)',await js("!!document.querySelector('#btnCambiarEmpresa') && document.querySelector('#btnCambiarEmpresa').textContent.includes('Cambiar sucursal')"));
 const gerencia=await api('/SucursalTrabajo/actual');check('Gerencia local puede elegir sucursal y Todas',gerencia.id_sucursal===901&&gerencia.puede_elegir&&gerencia.puede_ver_todas);
 await js("document.querySelector('#btnCambiarEmpresa').click()");await wait("document.querySelector('#modalCambioClienteSucursal')?.classList.contains('in') && document.querySelectorAll('#ceSelSucursal option').length>=2");
 await js("jQuery('#ceSelSucursal').val('902').trigger('change')");
 // v1.103.0: captura del manual (solo con MANUAL_CAPTURAS): la ventana de gerencia
 await capturaManual(js,cmd,'CambiarSucursalVentana.png','#modalCambioClienteSucursal .modal-content',[['#ceSelSucursal',1],['#ceNota',2],['#ceCambiar',3]],24);
 check('Gerencia elige Y en la ventana: el botón dice Cambiar sucursal',await js("document.querySelector('#ceCambiar').textContent.includes('Cambiar sucursal') && !document.querySelector('#ceCambiar').disabled"));
 await js("document.querySelector('#ceCambiar').click()");
 await wait("document.readyState==='complete' && document.querySelector('#formCambioEmpresa')?.dataset.sucursalActual==='902'");await delay(300);
 check('Gerencia quedó trabajando en Y',(await api('/SucursalTrabajo/actual')).id_sucursal===902);
 // v1.97.0: la ventana también ofrece "Todas las sucursales" a gerencia (reportes de toda la empresa)
 await js("document.querySelector('#btnCambiarEmpresa').click()");await wait("document.querySelector('#modalCambioClienteSucursal')?.classList.contains('in') && document.querySelectorAll('#ceSelSucursal option').length>=3");
 check('La ventana de gerencia ofrece Todas las sucursales',await js("!!document.querySelector('#ceSelSucursal option[value=\"-1\"]')"));
 await js("jQuery('#ceSelSucursal').val('-1').trigger('change')");await js("document.querySelector('#ceCambiar').click()");
 await wait("document.readyState==='complete' && document.querySelector('#formCambioEmpresa')?.dataset.sucursalActual==='0'");await delay(300);
 check('Gerencia eligió Todas desde la ventana',(await api('/SucursalTrabajo/actual')).id_sucursal_reportes===0);
 await js("document.querySelector('#btnCambiarEmpresa').click()");await wait("document.querySelector('#modalCambioClienteSucursal')?.classList.contains('in') && document.querySelectorAll('#ceSelSucursal option').length>=3");
 check('En Todas, la ventana la marca como actual y el botón espera otro cambio',await js("document.querySelector('#ceSelSucursal').value==='-1' && document.querySelector('#ceSelSucursal option:checked').textContent.includes('(actual)') && document.querySelector('#ceCambiar').disabled"));
 await js("jQuery('#modalCambioClienteSucursal').modal('hide')");await delay(400);
 await js(`fetch(${JSON.stringify(base)}+'/SucursalTrabajo/elegir',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded','X-Requested-With':'XMLHttpRequest','X-CSRF-Token':document.querySelector('meta[name=csrf-web]').content},body:'id_sucursal=901'}).then(r=>r.status)`);
 await abrir('/Configuraciones');
 check('Configuraciones ya no muestra el texto fijo de soporte',await js("!document.body.innerText.includes('Solo el superadministrador de DATAMAULE')"));
 check('Gerencia ve la pestaña Sucursales sin las casillas antiguas de usuarios',await js("!document.querySelector('#cuerpoSucUsuarios') && !!document.querySelector('#sucursales')"));
 await js(`fetch('${base}/Login/logout_ci')`);
 await login('soporte@localhost');
 for(const sid of [902,901]){
  await js("document.querySelector('#btnCambiarEmpresa').click()");await wait("document.querySelector('#modalCambioClienteSucursal')?.classList.contains('in') && document.querySelectorAll('#ceSelSucursal option').length>=2");
  // v1.97.1: además de las dos sucursales, la ventana ofrece "Todas las sucursales" (valor -1)
  check('Soporte DATAMAULE ve las dos sucursales internas y Todas',await js("[...document.querySelectorAll('#ceSelSucursal option')].filter(o=>Number(o.value)>0).length===2 && !!document.querySelector('#ceSelSucursal option[value=\"-1\"]')"));
  // v1.100.0: un mensaje para cada caso
  check('Mensaje de varias sucursales en la misma base',await js("!document.querySelector('#ceNota').hidden && document.querySelector('#ceNota').textContent.includes('tiene 2 sucursales en la misma base de datos') && !document.querySelector('#ceNota').textContent.includes('otra base')"));
  check('Mensaje de una sola sucursal',await js("(jQuery('#modalCambioClienteSucursal').data('ceNota')([{id:901,nombre:'X'}]), document.querySelector('#ceNota').textContent.includes('tiene una sola sucursal'))"));
  check('Una misma base no se marca como otra base',await js("!document.querySelector('#ceSelSucursal').textContent.includes('otra base de datos')"));
  await js(`jQuery('#ceSelSucursal').val('${sid}').trigger('change')`);
  check('El botón indica cambio interno',await js("document.querySelector('#ceCambiar').textContent.includes('Cambiar sucursal') && !document.querySelector('#ceCambiar').disabled"));
  const imagen=await cmd('Page.captureScreenshot',{format:'png'});writeFileSync(root+'/selector-hacia-'+sid+'.png',Buffer.from(imagen.data,'base64'));
  await js("document.querySelector('#ceCambiar').click()");
  await wait(`document.readyState==='complete' && document.querySelector('#formCambioEmpresa')?.dataset.sucursalActual==='${sid}'`);await delay(300);
  const estado=await api('/SucursalTrabajo/actual');check('Cambio interno conserva la sucursal '+sid,estado.id_sucursal===sid);
 }
 check('Sin errores JavaScript en las pantallas',errors.length===0);
 await js(`fetch('${base}/Login/logout_ci')`);
 console.log(`OK: ${total} comprobaciones de navegador multisucursal`);
}finally{ws?.close();browser.kill();}
