# Un RUT, una base y varias sucursales

Fecha: 15 de diciembre de 2026. Versión: **1.97.0** (la regla de acceso se ajustó sobre la 1.96.2).

## Regla de acceso (v1.97.0, confirmada por el usuario)

La intranet determina la sucursal de cada usuario. Un usuario de X trabaja en X y uno de Y trabaja en Y, aunque ambas sucursales pertenezcan al mismo RUT y usen una sola base.

Pueden cambiar entre sucursales y ver **Todas** en los reportes:

- **DATAMAULE** (rol 1 de la intranet), en cualquier empresa.
- **La gerencia (rol 1 de la base) y los usuarios marcados como administrador (`esadmin`)**, solo dentro de su propia empresa. Cambiar de empresa sigue siendo exclusivo de DATAMAULE.

Cajeros, garzones y demás roles quedan en su sucursal. No amplían el acceso el permiso local antiguo `TodasLasSucursales` ni las asignaciones antiguas de `usuario_sucursal_web`. Si la sucursal de la sesión es 0 o no existe en la base (equipo de garzones sin sucursal, token antiguo de la app), se usa la sucursal por defecto de la base en vez de no mostrar nada. Esas filas existentes no se borran; dejan de ampliar el acceso de las cuentas web. La tabla puede seguir teniendo usos de compatibilidad del sistema, como los PIN de equipos de garzones; ese ingreso no forma parte de esta prueba.

Se retiraron las casillas de asignación local de sucursales y el permiso local «Ver todas las sucursales». La configuración entre sucursales (Configuraciones > Sucursales) la administran la gerencia, los administradores de la empresa y DATAMAULE. Los rechazos se comprueban en el servidor, incluso enviando identificadores directamente.

## Entorno de la prueba

Se restaura un respaldo en un PostgreSQL temporal, separado del PostgreSQL de la instalación. Se copia el código de trabajo y se simulan AppWebLogin y validarCliente mediante un servidor local. Las operaciones HTTP utilizan los controladores, modelos, transacciones y reglas del sistema real.

| Elemento | Preparación |
| --- | --- |
| Empresa | RUT ficticio 76.123.456-7, cliente 1251 |
| Base | `multisucursal_prueba` |
| Sucursal X | 901, bodega 1 y control de caja 9101 |
| Sucursal Y | 902, bodega 2 y control de caja 9201 |
| Usuario X | Usuario local 3, intranet X |
| Usuario Y | Usuario local 4, intranet Y; se prueban sus accesos sin asignaciones web |
| Usuario con asignaciones locales dobles | Usuario local 5; intranet X. Las asignaciones locales no le permiten entrar a Y |
| Gerencia local | Usuario local 6, rol local 1 y administrador; intranet X. Cambia entre X, Y y Todas dentro de su empresa; no cambia de empresa |
| Soporte DATAMAULE | Usuario local 1, rol de intranet 1; puede cambiar entre X, Y y Todas para reportes |
| Producto | Producto 6, compartido en la misma base, precio $1.500 |
| Receta | Una unidad del insumo 1 por producto |
| Mesas | Tres mesas por recinto de prueba en X, Y y un recinto compartido |

Las comparaciones de datos incluyen ventas, detalles, pagos, tokens de cobro, cajas, movimientos de caja, pedidos, mesas, stock, Kardex, esperas, compras, movimientos e inventarios de bodega y asignaciones de recursos. Los datos del respaldo original no se modifican.

## Resultados verificados

**v1.97.0 (15-12-2026):** 276 comprobaciones de integración (incluye que con una sola sucursal la gerencia no ve el botón y DATAMAULE sí ve Cambiar empresa), 32 de navegador (v1.97.1: incluye elegir «Todas las sucursales» en la ventana) y 33 de lógica, sin fallos. La regresión de dos bases dio 153, 12 y 33, sin fallos. Evidencias: [integración](evidencias/una-base-1.97.0/integracion.txt), [navegador](evidencias/una-base-1.97.0/navegador.txt), [lógica](evidencias/una-base-1.97.0/logica.txt), [mesas de X](evidencias/una-base-1.97.0/mesas-X.png) y [mesas de Y](evidencias/una-base-1.97.0/mesas-Y.png).

Resultados anteriores, con la regla de la 1.96.2 (solo DATAMAULE cambiaba de sucursal):

Ejecuciones completas desde cero, con los servidores detenidos al finalizar:

| Escenario | Integración HTTP y PostgreSQL | Chromium | Lógica de conexiones |
| --- | --- | --- | --- |
| Una base y varias sucursales, `/tmp/resto-multisucursal-ov5xv62u` | 269 correctas | 27 correctas | 33 correctas |
| Dos bases con el mismo RUT, `/tmp/resto-dos-bases-8biz9n_d` | 153 correctas | 12 correctas | 33 correctas |

**Cero fallos en ambos escenarios.** La prueba de lógica es la misma y se ejecutó en cada entorno.

Evidencias de una base: [integración](evidencias/una-base-1.96.2/integracion.txt), [navegador](evidencias/una-base-1.96.2/navegador.txt), [lógica](evidencias/una-base-1.96.2/logica.txt), [mesas de X](evidencias/una-base-1.96.2/mesas-X.png), [mesas de Y](evidencias/una-base-1.96.2/mesas-Y.png) y [selector de soporte](evidencias/una-base-1.96.2/selector-hacia-902.png).

Regresión de dos bases en 1.96.2: [integración](evidencias/dos-bases-1.96.2/integracion.txt), [navegador](evidencias/dos-bases-1.96.2/navegador.txt) y [lógica](evidencias/dos-bases-1.96.2/logica.txt).

## Flujos comprobados

1. Ingresar con usuarios normales de X e Y y comprobar que la sucursal efectiva corresponde a la intranet.
2. Rechazar seleccionar otra sucursal o Todas y abrir una caja ajena. Verificar que el rechazo no modifica los datos.
3. Abrir una caja propia y mostrar solamente mesas propias y compartidas. Rechazar lectura, comanda, cobro, anulación y cambio de mensaje de una mesa ajena.
4. Vender directamente, registrar el total y la caja correctos y descontar solamente el stock de su bodega. Rechazar cobros repetidos y pagos insuficientes sin duplicar ni guardar datos.
5. Enviar una comanda propia, descontar en su sucursal y cobrar sin descontar dos veces. Anular un pedido y devolver sus insumos.
6. Usar una bodega equivalente de Y para la comanda aunque su caja tenga otra bodega. Cobrar sin una segunda salida y anular devolviendo al origen guardado, incluso después de cambiar la configuración del equivalente.
7. Registrar compras, inventarios, entradas y salidas propias. Comprobar el stock antes y después y rechazar operaciones sobre bodegas ajenas.
8. Evitar que detalles, buscadores y reportes revelen stock, inventarios, compras, entradas, salidas, ventas o pagos de otra sucursal. Comprobar también que los detalles propios continúen disponibles.
9. Rechazar modificar la forma de pago de una venta ajena y permitir el cambio de la propia.
10. Rechazar recuperar o anular esperas ajenas, incluyendo anulaciones por lote y repetición del identificador de una espera de otra sucursal. Resolver las esperas propias.
11. Rechazar un detalle sobre una cabecera ajena sin borrarla mediante la limpieza de movimientos vacíos.
12. Permitir un traspaso explícito **desde la bodega propia hacia otra sucursal**, restando en origen y sumando en destino. Rechazar sacar desde una bodega ajena o traspasar sobre el stock disponible. Este envío es un flujo autorizado del módulo Traspasos; no concede acceso a operar la sucursal de destino.
13. Comparar el consolidado de ventas con el total SQL de la sucursal del usuario. Anular ventas propias, impedir una segunda anulación y cerrar ambas cajas con diferencia cero, sin modificar stock al cerrar.
14. Comprobar que las asignaciones locales dobles y un permiso antiguo no permitan a un cajero cambiar de sucursal, abrir una caja ajena ni leer un ticket ajeno.
15. v1.97.0: la gerencia local elige Y, abre caja en Y, ve solo las mesas de Y, lee un ticket de Y, lee y guarda la configuración entre sucursales, elige Todas y vuelve a X. No puede cambiar de empresa por `Login/relogin` aunque el POST incluya un rol falso, ni reasignar usuarios. Un cajero marcado como administrador (`esadmin`) también elige; al quitarle la marca vuelve a quedar solo en X.
16. Simular una caja antigua de Y perteneciente al cajero de X: no se usa para cobrar, no cambia su sucursal y su informe no queda disponible.
17. Comprobar que soporte DATAMAULE sí cambie entre X e Y y conserve una caja en cada sucursal. Todas queda disponible para sus reportes. El diccionario conserva una sola conexión `76123456-7`, sin sufijos de otra base.
18. En Chromium, ingresar como X e Y, abrir caja con el botón real, mostrar sus mesas y el recinto compartido, consultar su stock y comprobar los controles de gerencia local. Con soporte, usar el selector real para ir de X a Y y regresar. No deben aparecer errores JavaScript.

## Correcciones encontradas al probar

- Algunos detalles de stock e inventario, buscadores, compras y movimientos no aplicaban el filtro de sucursal que ya usaban sus listados.
- Recuperar y anular una espera por su identificador no aplicaba el filtro de sucursal. Se aplica ahora también a lotes, esperas recuperadas y repetición de identificadores.
- El detalle de una operación y el cambio de su forma de pago podían aceptar una venta ajena.
- La limpieza de una cabecera vacía podía borrar una cabecera ajena cuando se rechazaba su detalle.
- Los permisos locales y las asignaciones de usuarios ampliaban el acceso de cajeros y otros roles más allá de la sucursal indicada por la intranet. Ahora solo amplían el acceso DATAMAULE y, dentro de su empresa, la gerencia y los administradores (v1.97.0).
- Una caja antigua de otra sucursal podía imponerse al ámbito del usuario. Se excluye al buscar la caja activa y al consultar tickets e informes.

No se necesita una migración de esquema para estas correcciones. Se conservan las tablas, asignaciones antiguas y movimientos existentes.

## Repetir las pruebas

Requisitos: Linux, Python 3, Git, PHP 8 con cURL y PostgreSQL, PostgreSQL 16, Node.js con WebSocket global y Chromium. No se descargan dependencias.

El respaldo de preparación usado fue `DataRestoWeb_antes_de_vaciar_20261210_1537.dump`, en formato `pg_dump -Fc`. La preparación utiliza usuario 1, rol 3, producto 6, receta 1, insumo 1, bodegas 1/2, lista 1, sucursales 901/902 y controles 9101/9201. Los usuarios adicionales y los recintos de prueba se crean en la copia.

### 1. Entrar a la carpeta y ejecutar

```bash
cd /home/govanni/Escritorio/appRestoWeb
python3 tests/una_base/ejecutar.py \
  --respaldo /home/govanni/Escritorio/respaldos_bd/DataRestoWeb_antes_de_vaciar_20261210_1537.dump
```

El ejecutor restaura el respaldo, aplica las migraciones, carga `tests/una_base/datos.sql`, inicia los servidores locales y ejecuta integración, navegador y lógica. Si algo falla, termina con error e identifica el registro del paso. Detiene sus servidores al terminar y conserva las copias y evidencias en `/tmp/resto-multisucursal-...`.

Para otra instalación:

```bash
cd /home/govanni/Escritorio/appRestoWeb
NAVEGADOR=/ruta/al/chromium python3 tests/una_base/ejecutar.py \
  --pg-bin /usr/lib/postgresql/16/bin \
  --respaldo /ruta/al/respaldo.dump
```

Desde la v1.97.2 lo más cómodo es correrla junto con todo lo demás. Este comando corre la batería completa y después las pruebas de una base y de dos bases, y borra las carpetas temporales al terminar:

```bash
cd /home/govanni/Escritorio/appRestoWeb
bash tests/bateria_copia.sh --sucursales
```

Para correr solo las de sucursales: `bash tests/bateria_copia.sh --solo-sucursales`. La entrada antigua `tests/multisucursal_test.php` y la preparación `tests/multisucursal_datos.sql` (hasta 1.96.1) se borraron en la v1.97.2; los datos de esta prueba están en `tests/una_base/datos.sql`.

### 2. Revisar los resultados

En la carpeta temporal quedan `integracion.txt`, `navegador.txt`, `logica.txt`, las capturas de mesas y selector, los registros de preparación y los registros de PHP y PostgreSQL. Para comprobar solo HTTP, SQL y lógica se puede agregar `--sin-navegador`; eso excluye la verificación visual.

### 3. Comprobar también dos bases

```bash
cd /home/govanni/Escritorio/appRestoWeb
python3 tests/dos_bases/ejecutar.py \
  --respaldo /home/govanni/Escritorio/respaldos_bd/DataRestoWeb_antes_de_vaciar_20261210_1537.dump
```

El alcance de esa prueba está en [PRUEBAS-DOS-BASES.md](PRUEBAS-DOS-BASES.md).

## Límites

Se verifica el código local con la intranet simulada. No se comprueban la disponibilidad ni los datos que entrega la intranet de producción, los equipos de impresión físicos, el ingreso por PIN de garzones, las apps móviles completas, los terminales de pago ni los DTE reales. Se usan comprobantes internos y se desactivan correos e integraciones externas en las copias. El conteo físico de inventario al cierre también queda fuera; se prueba el cierre de caja sin esa opción.
