import {spawn} from 'node:child_process';
import {mkdtempSync,writeFileSync} from 'node:fs';
import {capturaManual} from '../lib_capturas_manual.mjs';
const root=process.env.DOS_BASES_RAIZ,base=`http://127.0.0.1:${process.env.DOS_BASES_WEB_PORT}/index.php`,debug=Number(process.env.DOS_BASES_CHROME_PORT);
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
 await cmd('Page.navigate',{url:base+'/Login?normal=1'});await wait('!!document.querySelector("[name=username]")');
 await js(`document.querySelector('[name=username]').value='prueba@localhost';document.querySelector('[name=password]').value='ficticia';document.querySelector('[name=username]').closest('form').submit();`);
 await wait("document.body.innerText.includes('GERENCIA X') && !!window.jQuery && document.readyState==='complete'");await delay(500);
 check('Ingreso real muestra gerencia de X',true);
 for(const [id,label,previous] of [[902,'Y','X'],[901,'X','Y']]){
  await js("document.querySelector('#btnCambiarEmpresa').click()");
  await wait("document.querySelector('#modalCambioClienteSucursal').classList.contains('in') && !document.querySelector('#ceSelEmpresa').disabled && document.querySelectorAll('#ceSelSucursal option').length===2");
  // v1.99.0: la empresa se ve con su nombre de fantasía y el cliente (razón social) va aparte, no junto
  check('Empresa con nombre de fantasía desde '+previous,await js("document.querySelector('#ceSelEmpresa').selectedOptions[0].textContent.trim()==='EMPRESA FICTICIA (actual)'"));
  check('Cliente aparte desde '+previous,await js("!document.querySelector('#ceCliente').hidden && document.querySelector('#ceCliente').textContent.includes('Cliente: EMPRESA FICTICIA DOS BASES') && document.querySelector('.ce-actual b').textContent==='EMPRESA FICTICIA'"));
  check('Mensaje de una base de datos por sucursal desde '+previous,await js("!document.querySelector('#ceNota').hidden && document.querySelector('#ceNota').textContent.includes('EMPRESA FICTICIA trabaja con una base de datos por sucursal (2 sucursales)')"));
  // v1.101.0: buscador de empresas y dos columnas
  await wait("document.querySelectorAll('#ceListaEmpresas .ce-empresa').length===2");
  check('Lista de empresas en tarjetas con el cliente debajo desde '+previous,await js("(()=>{const t=[...document.querySelectorAll('#ceListaEmpresas .ce-empresa')];const a=t.find(x=>x.getAttribute('aria-checked')==='true');return t.length===2&&a&&a.querySelector('b').textContent==='EMPRESA FICTICIA'&&a.querySelector('small').textContent==='EMPRESA FICTICIA DOS BASES'&&!!a.querySelector('.ce-insignia')&&document.querySelector('#ceCuentaEmpresas').textContent==='(2)';})()"));
  const visibles="[...document.querySelectorAll('#ceListaEmpresas .ce-empresa')].filter(x=>!x.hidden).map(x=>x.querySelector('b').textContent).join('|')";
  const buscar=async t=>{await js(`(()=>{const i=document.querySelector('#ceBuscarEmpresa');i.value=${JSON.stringify(t)};i.dispatchEvent(new Event('input',{bubbles:true}));})()`);return js(visibles);};
  check('Buscar por nombre de fantasía (sin importar tildes) desde '+previous,await buscar('párrilla')==='PARRILLA FICTICIA');
  check('Buscar por el nombre del cliente desde '+previous,await buscar('dos bases')==='EMPRESA FICTICIA');
  check('Sin coincidencias avisa desde '+previous,(await buscar('zzz'))===''&&await js("!document.querySelector('#ceSinResultado').hidden && document.querySelector('#ceSinResultado').textContent.includes('zzz')"));
  await buscar('');
  check('Dos columnas en pantalla ancha desde '+previous,await js("innerWidth<=720 || getComputedStyle(document.querySelector('.ce-columnas')).gridTemplateColumns.trim().split(/\\s+/).length===2"));
  check('Empresa elegida a la derecha desde '+previous,await js("document.querySelector('#ceElegidaNombre').textContent==='EMPRESA FICTICIA'"));
  if(previous==='X'){const s=await cmd('Page.captureScreenshot',{format:'png'});writeFileSync(root+'/ventana-empresas.png',Buffer.from(s.data,'base64'));}
  check('El selector ofrece dos sucursales desde '+previous,await js("document.querySelectorAll('#ceSelSucursal option').length===2"));
  await js(`jQuery('#ceSelSucursal').val('${id}').trigger('change')`);
  // v1.103.0: captura del manual (solo con MANUAL_CAPTURAS): DATAMAULE, empresas con buscador y sucursal de otra base
  if(previous==='X')await capturaManual(js,cmd,'CambiarEmpresaVentana.png','#modalCambioClienteSucursal .modal-content',
   [['#ceBuscarEmpresa',1],['#ceListaEmpresas',2],['.ce-elegida',3],['#ceSelSucursal',4],['#ceNota',5],['#ceCambiar',6]],24);
  check('La opción de '+label+' avisa otra base',await js("document.querySelector('#ceSelSucursal').selectedOptions[0].textContent.includes('(otra base de datos)')"));
  check('El botón permite entrar a '+label,await js("!document.querySelector('#ceCambiar').disabled && document.querySelector('#ceCambiar').textContent.includes('Entrar a la sucursal')"));
  const shot=await cmd('Page.captureScreenshot',{format:'png'});writeFileSync(root+'/selector-desde-'+previous+'.png',Buffer.from(shot.data,'base64'));
  await js("document.querySelector('#ceCambiar').click()");
  await wait(`document.body.innerText.includes('GERENCIA ${label}') && !!document.querySelector('#btnCambiarEmpresa') && !!window.jQuery && document.readyState==='complete'`);await delay(500);
  check('Al cambiar aparece usuario de '+label,true);
  const cat=await js(`fetch('${base}/Caja/catalogo?id_lprecio=1',{headers:{'X-Requested-With':'XMLHttpRequest'}}).then(r=>r.json()).then(d=>d.productos.find(p=>p.id_producto===6))`);
  check('Tras cambiar el catálogo pertenece a '+label,cat.nombre===`PRODUCTO ${label} PRUEBA`&&cat.precio===(label==='X'?1500:2700));
 }
 check('Sin errores JavaScript en el cambio',errors.length===0);
 await js(`fetch('${base}/Login/logout_ci')`);
 console.log(`OK: ${total} comprobaciones de navegador`);
}finally{ws?.close();browser.kill();}
