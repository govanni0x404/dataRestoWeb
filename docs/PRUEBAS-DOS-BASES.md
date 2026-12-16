# Prueba de dos bases con el mismo RUT

Fecha: 15 de diciembre de 2026. Versión: **1.96.1**.

## Resultado y alcance

Se prueba el flujo real de DataRestoWeb por HTTP, con comprobaciones directas en PostgreSQL y con Chromium. Se usa una copia del código de trabajo y un PostgreSQL nuevo en `/tmp`, con puertos locales disponibles. Las bases de la instalación y su configuración no se modifican.

La intranet es ficticia: reproduce las respuestas de AppWebLogin y validarCliente para un solo cliente con dos sucursales. El controlador de ingreso, el cambio de empresa, las consultas, la venta, las transacciones y el cálculo del stock son los del sistema.

| Dato | Base X | Base Y |
| --- | --- | --- |
| RUT | 76.123.456-7 | 76.123.456-7 |
| Cliente de intranet | 1251 | 1251 |
| Base | `sucursal_x` | `sucursal_y` |
| Única sucursal | 901, SUCURSAL X PRUEBA | 902, SUCURSAL Y PRUEBA |
| Conexión | `76123456-7` | `76123456-7_s902` |
| Usuario local 1 | GERENCIA X | GERENCIA Y |
| Producto local 6 | PRODUCTO X PRUEBA, $1.500 | PRODUCTO Y PRUEBA, $2.700 |
| Receta | Una unidad del insumo 1 | Una unidad del insumo 1 |

Usar los mismos identificadores locales y precios diferentes permite detectar si la sesión consulta o modifica la base equivocada. Las comparaciones antes y después incluyen ventas, detalles, cajas, movimientos de caja, pagos, tokens de cobro, pedidos, stock y Kardex.

## Ejecución verificada

Ejecución completa desde cero en `/tmp/resto-dos-bases-jy_4zyw7`, con PostgreSQL detenido al finalizar:

| Grupo | Resultado |
| --- | --- |
| Integración HTTP y PostgreSQL | 153 correctas, 0 fallidas |
| Interfaz en Chromium | 12 correctas, 0 fallidas |
| Lógica de conexiones | 33 correctas, 0 fallidas |
| Total | **198 correctas, 0 fallidas** |

Resultados guardados: [integración](evidencias/dos-bases-1.96.1/integracion.txt), [navegador](evidencias/dos-bases-1.96.1/navegador.txt) y [lógica](evidencias/dos-bases-1.96.1/logica.txt).

Capturas del sistema con datos ficticios: [selector desde X](evidencias/dos-bases-1.96.1/selector-desde-X.png) y [selector desde Y](evidencias/dos-bases-1.96.1/selector-desde-Y.png).

## Casos comprobados

1. Ingresar directamente a X y directamente a Y mediante el ingreso normal, con la intranet simulada.
2. Sincronizar los datos de empresa y conservar solamente la sucursal de la base correspondiente.
3. Mostrar el usuario, producto, precio, caja y sucursal de la base elegida.
4. Cambiar X → Y → X con la misma sesión y con ambas cajas abiertas. Conservar la caja y sus totales en cada base.
5. Abrir caja y vender un comprobante interno en ambas bases. Sumar el total y el efectivo, descontar una unidad de insumo y generar el ticket propio.
6. Repetir el cobro: responder que ya se registró y conservar venta, dinero y stock. Usar el mismo token en las dos bases sin cruzarlas.
7. Rechazar un pago insuficiente sin guardar datos.
8. Enviar una comanda en Y, visitar X, regresar a Y y cobrarla sin descontar dos veces los insumos.
9. Rechazar una empresa ajena y conservar los datos de ambas bases.
10. Simular una base de destino inexistente. Mantener la sesión anterior, la conexión válida de impresión y app, y los datos de ambas bases. Registrar el error y vender correctamente tras recuperar el destino.
11. Anular ventas, devolver dinero y stock, rechazar una segunda anulación y cerrar ambas cajas con el efectivo esperado. Cada operación deja intacta la otra base.
12. En Chromium, abrir Cambiar empresa, elegir la otra sucursal, comprobar la marca «otra base de datos», pulsar Entrar a la sucursal y comprobar el catálogo después de cada cambio, sin errores JavaScript.

Los correos, integraciones externas, impresión de anulaciones, autorización adicional de anulaciones e inventario contado al cierre se desactivan únicamente en las copias de prueba. Se prueban comprobantes internos: no se emiten documentos tributarios reales.

## Problema encontrado y corregido

Antes de la corrección, `Login::relogin` guardaba la conexión de destino en el diccionario **antes** de comprobar que se pudiera abrir esa base. Si la intranet entregaba una base inexistente para Y, el navegador seguía correctamente en X, pero `76123456-7_s902` quedaba apuntando a la base fallida. Los consumidores de ese diccionario podían perder la conexión válida.

La versión 1.96.1 publica solamente la conexión final que pasó `probarBase()`. La prueba reproduce el fallo con la respuesta ficticia `base_inexistente_prueba`, comprueba la sesión, el diccionario y los datos; luego restaura la respuesta normal y realiza una venta.

## Cómo repetir la prueba

### 1. Requisitos

Linux, Python 3, Git, PHP con cURL y PostgreSQL, PostgreSQL 16, Node.js con WebSocket global y Chromium. No se descargan dependencias.

El respaldo debe ser una copia local en formato de `pg_dump -Fc`. El respaldo utilizado fue `DataRestoWeb_antes_de_vaciar_20261210_1537.dump`. Esta preparación usa los identificadores del respaldo de pruebas: usuario 1, producto 6, receta 1, insumo 1, bodega 1, lista 1, sucursales 901/902 y sus controles de caja 9101/9201. El ejecutor comprueba los datos iniciales principales y falla si no están disponibles.

### 2. Entrar a la carpeta y ejecutar

```bash
cd /home/govanni/Escritorio/appRestoWeb
python3 tests/dos_bases/ejecutar.py \
  --respaldo /home/govanni/Escritorio/respaldos_bd/DataRestoWeb_antes_de_vaciar_20261210_1537.dump
```

También se corre junto con la batería completa y la prueba de una base, con `bash tests/bateria_copia.sh --sucursales` (v1.97.2).

El ejecutor copia los archivos versionados incluyendo sus cambios locales, crea PostgreSQL temporal, restaura X, aplica las migraciones, crea Y desde X, prepara los datos ficticios y ejecuta integración, navegador y lógica. Si un paso falla, devuelve un error con su registro. Al terminar detiene sus servidores y conserva las copias y resultados para revisarlos.

Para indicar otro PostgreSQL o navegador:

```bash
cd /home/govanni/Escritorio/appRestoWeb
NAVEGADOR=/ruta/al/chromium python3 tests/dos_bases/ejecutar.py \
  --pg-bin /usr/lib/postgresql/16/bin \
  --respaldo /ruta/al/respaldo.dump
```

Para ejecutar solamente HTTP, SQL y lógica, agregar `--sin-navegador`; esa ejecución no verifica la interfaz.

### 3. Revisar los resultados

La consola indica la carpeta `/tmp/resto-dos-bases-...` de esa ejecución. Allí quedan:

- `integracion.txt`, `navegador.txt` y `logica.txt`: comprobaciones y resultados.
- `selector-desde-X.png` y `selector-desde-Y.png`: capturas del selector real con datos ficticios.
- `migraciones.log`, `web.log`, `intranet.log` y `postgres.log`: diagnóstico del entorno.
- `web/application/logs/base_sucursal_AAAAMM.log`: decisiones de conexión y el fallo simulado.

La prueba de lógica también se puede repetir por separado:

```bash
cd /home/govanni/Escritorio/appRestoWeb
php tests/conexion_sucursal_test.php
```

## Límites

La prueba comprueba el sistema local con respuestas ficticias de la intranet. No valida la disponibilidad ni el formato que esté entregando la intranet de producción, las credenciales del VPS, la impresión física, el funcionamiento completo de las apps móviles ni la emisión de DTE. Para impresión y app se comprueba la conservación y separación del diccionario de conexiones que consumen.

## Regresión posterior

El 15-12-2026 se repitió el escenario con la versión 1.96.2, tras restringir el cambio de sucursal al superadministrador DATAMAULE: 153 comprobaciones de integración, 12 de navegador y 33 de lógica, sin fallos. Los resultados están en [PRUEBAS-UNA-BASE-SUCURSALES.md](PRUEBAS-UNA-BASE-SUCURSALES.md#resultados-verificados).

## Base copiada de la otra (v1.98.2)

Al final, la prueba deja la base Y como si se hubiera creado copiando X: su `empresa_sucursal` trae la sucursal 901 y no la 902. Revisa que la ventana Cambiar empresa muestre la 902 como actual y ofrezca la 901 «(otra base de datos)», y que `Login/sucursalesEmpresa` devuelva las dos. Con el código anterior estos dos puntos fallaban («Sucursal única»). Después restaura la tabla. Resultado: 159 pruebas de integración sin fallas.

## Mesas y garzones separados (v1.101.0)

- Una mesa ocupada en Y (con pedido) sigue libre en X, con el mismo número.
- Se desactiva una mesa distinta en cada base: X no muestra la suya y sí la de Y, y al revés.
- Los garzones creados en X quedan solo en X, y los de Y solo en Y. Y puede usar el mismo PIN que un garzón de X.
- El equipo de garzones vinculado en Y queda solo en Y. Ahí no entra el PIN de un garzón que solo existe en X, entra el de Y, el garzón trabaja en la base Y (ve sus mesas) y el PIN repetido entra como el garzón de Y.
- La ventana Cambiar empresa trae buscador: se prueba buscar por fantasía (sin tildes), por cliente y sin coincidencias.

Resultado: 192 pruebas de integración y 30 de navegador sin fallas.
