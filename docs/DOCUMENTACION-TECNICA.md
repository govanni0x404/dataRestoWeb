# Documentación técnica de DataRestoWeb

**Versión del sistema revisada** · 1.38.1

Guía para instalar, mantener y desarrollar DataRestoWeb. Describe la aplicación web, el contrato de la API móvil, la base de datos por empresa y las reglas que aplica el código de Caja. El [manual visual de operación](Manual-DataRestoWeb.pdf) explica el uso de las pantallas.

## Índice

1. [Tecnologías utilizadas](#1-tecnologías-utilizadas)
2. [Arquitectura del sistema](#2-arquitectura-del-sistema)
3. [Estructura de carpetas](#3-estructura-de-carpetas)
4. [Instalación de dependencias y ambiente local](#4-instalación-de-dependencias-y-ambiente-local)
5. [Variables de entorno y configuración](#5-variables-de-entorno-y-configuración)
6. [Estructura de la base de datos](#6-estructura-de-la-base-de-datos)
7. [Endpoints de la API](#7-endpoints-de-la-api)
8. [Autenticación y permisos](#8-autenticación-y-permisos)
9. [Reglas de negocio](#9-reglas-de-negocio)
10. [Instalación y despliegue en producción](#10-instalación-y-despliegue-en-producción)
11. [Decisiones técnicas y sus motivos](#11-decisiones-técnicas-y-sus-motivos)
12. [Pruebas del sistema](#12-pruebas-del-sistema)

## 1. Tecnologías utilizadas

| Componente | Tecnología y uso |
| --- | --- |
| Servidor web | PHP con CodeIgniter 3.1.13 incluido en `system/`. La imagen Docker del repositorio parte de PHP 8.1 con Apache. |
| Interfaz | Vistas PHP renderizadas en el servidor. JavaScript, jQuery y Bootstrap 3 para la interacción. DataTables y Select2 para tablas y selectores. |
| Datos | PostgreSQL. El acceso usa el driver `postgre` de CodeIgniter y el diccionario de conexiones de `DbManager`. |
| Documentos y hardware | FPDF 1.84 para PDF. GD para WebP, imágenes y partes del flujo de impresión. El navegador puede imprimir mediante el agente local de Windows. El servidor también dispone de rutas de impresión directa y cola de trabajos. |
| Integraciones | Intranet de DataMaule para autenticación y empresa. Proveedor DTE configurado por empresa. Programa POS de pago electrónico y SMTP donde corresponda. |
| Pruebas y operación | PHP CLI, cURL, Node.js y Chromium para pruebas. `pg_dump` y `pg_restore` para respaldos y recuperación. Docker Compose disponible para ejecución local. |

[Versión de CodeIgniter](../system/core/CodeIgniter.php) · [Imagen Docker](../docker/Dockerfile) · [FPDF](../fpdf/fpdf.php)

## 2. Arquitectura del sistema

La aplicación sigue el patrón MVC. `index.php` carga la configuración y entrega la petición a CodeIgniter. El enrutador resuelve el controlador y método. El hook `Permisos` verifica el acceso antes de que se ejecute el método. Los controladores reciben la entrada y coordinan modelos, vistas e integraciones. Las vistas PHP presentan HTML y ejecutan peticiones internas al mismo sitio.

Cada operación web con sesión se ejecuta en el contexto de una empresa. El login obtiene de la intranet la identidad y la conexión autorizada. La sesión conserva el identificador de conexión, servidor lógico, base, usuario y rol. El helper `get_tenant_db()` usa ese contexto para obtener la conexión. El servidor lógico se resuelve con la configuración del despliegue. Una sucursal dentro de la empresa organiza terminales y operación, con la conexión gestionada a nivel de empresa.

```mermaid
flowchart LR
    N["Navegador · vistas PHP y AJAX"] --> CI["index.php · CodeIgniter"]
    A["App móvil"] --> CI
    CI --> C["Controladores y validación de acceso"]
    C --> M["Modelos y servicios"]
    M --> T["Conexión de la empresa"]
    T --> PG[("PostgreSQL")]
    M --> I["Intranet · identidad y empresas"]
    M --> D["Proveedor de documentos electrónicos"]
    M --> P["Cola o destino de impresión"]
    N --> H["Agente local y terminal de pago"]
```

**Flujo al vender en Caja**

1. La pantalla consulta estado, catálogo y lista de precios de la caja activa.
2. `Caja::vender()` exige una caja abierta y entrega los datos al modelo `Mcaja`. El servidor valida el pedido y reconstruye los precios y totales.
3. Una transacción registra la venta, sus líneas, pagos y movimientos asociados. El cierre concurrente de la caja y los reintentos con el mismo token se controlan dentro de ese flujo.
4. Después del registro se intenta la emisión electrónica si corresponde. El ticket, la impresión y las comandas se gestionan según el documento y la configuración.

[Entrada HTTP](../index.php) · [Hook de permisos](../application/hooks/Permisos.php) · [Conexión por empresa](../application/helpers/tenant_helper.php) · [Controlador de Caja](../application/controllers/Caja.php) · [Modelo de Caja](../application/models/Mcaja.php)

## 3. Estructura de carpetas

| Ruta | Contenido |
| --- | --- |
| `index.php`, `router.php` | Entrada a CodeIgniter y router para el servidor local `php -S`. |
| `application/config/` | Rutas, sesión, conexiones, facturación, impresión, migraciones y versión. |
| `application/controllers/` | Páginas, peticiones AJAX, API móvil y comandos de consola. |
| `application/models/` | Consultas PostgreSQL y lógica de ventas, compras, inventario, recetas, producción y reportes. |
| `application/views/` | Vistas PHP, fragmentos JavaScript, diálogos, tickets y correos. Los scripts de Caja se cargan desde `application/views/caja/js/`. Las ventanas del menú del usuario (Apariencia y Cambiar empresa / sucursal, con sus estilos y su JavaScript) están en `application/views/menu/` y `menuTop.php` las incluye (v1.97.2). |
| `application/helpers/`, `application/hooks/` | Contexto de empresa, identidad, permisos, CSRF y utilidades compartidas. El helper de sucursales (`sucursal_empresa_helper.php`) solo carga sus partes de `application/helpers/sucursales/` (v1.97.2): `base.php` (sucursales de la base), `acceso.php` (quién ve qué sucursal), `trabajo.php` (sucursal de trabajo y de reportes), `filtros_sql.php` (filtros por sucursal), `bodegas.php` (bodegas y equivalentes) y `documentos.php` (datos de la sucursal en boletas y tickets). Se sigue cargando con `$this->load->helper('sucursal_empresa')`. |
| `application/libraries/` | Conexiones, migraciones, impresión, correo y respaldos. |
| `application/migrations/` | Cambios del esquema (se aplican solos al entrar o con `php index.php despliegue esquema`). |
| `application/cache/`, `application/logs/` | Diccionario local de conexiones, caché y bitácoras. |
| `assets/`, `system/`, `fpdf/`, `application/third_party/` | Recursos del navegador, framework y librerías incluidas. |
| `uploads/`, `backups/`, `instaladores/` | Imágenes por empresa, copias de PostgreSQL e instaladores servidos por el flujo autorizado. |
| `docker/`, `docker-compose.yml` | Imagen, reglas para Apache y Nginx y servicio web local. |
| `tests/`, `docs/` | Pruebas ejecutables y manuales. |

## 4. Instalación de dependencias y ambiente local

### Requisitos

- PHP 8.x. El Dockerfile fija PHP 8.1. Verifica que el entorno tenga `pgsql`, `mbstring`, `curl`, `gd` con soporte para WebP y `openssl` para las funciones que los utilizan. El Dockerfile instala explícitamente `pgsql`, `pdo_pgsql` y GD.
- Un PostgreSQL accesible con una **copia autorizada** de una base compatible con el POS. La aplicación extiende un esquema existente. Las migraciones y scripts del repositorio cubren cambios puntuales.
- El cliente de PostgreSQL para crear o restaurar respaldos cuando uses esa función.
- Node.js 22 o superior y Chromium para la prueba de navegador. Los recursos de la interfaz están incluidos y las pruebas de la aplicación se ejecutan con los scripts de `tests/`.

La aplicación se ejecuta con el framework y las librerías incluidas. El `composer.json` corresponde a la plantilla heredada de CodeIgniter y contiene dependencias y comandos de desarrollo de esa plantilla. Su restricción histórica de PHP es distinta de la imagen y del código actual. Para el arranque normal y los scripts de `tests/` basta el entorno descrito aquí.

[`composer.json`](../composer.json) · [Dockerfile](../docker/Dockerfile) · [Prueba de navegador](../tests/navegador_test.mjs)

### Instalar en Debian o Ubuntu

En un equipo con los repositorios de la distribución habilitados, instala PHP CLI, las extensiones y los clientes de PostgreSQL. El paquete de servidor PostgreSQL solo hace falta si alojarás la base en ese mismo equipo.

```bash
sudo apt install php-cli php-pgsql php-mbstring php-curl php-gd postgresql-client
```

Instala Node.js 22 o superior y Chromium si ejecutarás la prueba de navegador. Verifica la versión con `node --version`. El Dockerfile y el Compose son la otra vía para preparar el entorno web.

### Arranque con PHP CLI

1. Abre una terminal en la raíz del proyecto. Verifica PHP y sus extensiones.

   ```bash
   php -v
   php -m
   psql --version
   ```

2. Prepara una base local de desarrollo. Si recibiste un respaldo autorizado de tipo PostgreSQL custom, restaura a una base nueva. Cambia `/ruta/respaldos/copia.dump` por el archivo local y ejecuta con un usuario autorizado en PostgreSQL.

   ```bash
   createdb dataresto_pruebas
   pg_restore --no-owner --no-privileges --exit-on-error -d dataresto_pruebas /ruta/respaldos/copia.dump
   ```

3. Prepara `.env.php` con el procedimiento de la sección 5. Define `RESTO_DEV_BASE=dataresto_pruebas` y revisa los datos de conexión. Desde la raíz, inicia el servidor local.

   ```bash
   RESTO_CONEXION=2 php -S localhost:8001 router.php
   ```

4. Abre `http://localhost:8001/index.php/login/dev`. Elige un usuario vigente de la copia local. Para validar los módulos administrativos usa una cuenta de gerencia de esa copia.

### Arranque con Docker Compose

1. Prepara la misma base de desarrollo y el archivo `.env.php`. El Compose incluye el servicio web. Si PostgreSQL está en el equipo anfitrión, el contenedor lo busca como `host.docker.internal`.
2. Construye e inicia el sitio. Revisa el estado y los logs en caso de error.

   ```bash
   docker compose up -d --build
   docker compose ps
   docker compose logs --tail=100 web
   ```

3. Abre `http://localhost:8082/index.php/login/dev`. Confirma que el acceso está en modo local y que la base es la copia que preparaste.

[Docker Compose](../docker-compose.yml) · [Router local](../router.php)

## 5. Variables de entorno y configuración

1. Toma `.env.example` como plantilla. Si ya existe `.env.php`, edita únicamente los valores propios del ambiente. Para crear uno nuevo desde la raíz en Bash, conserva la cabecera PHP de protección.

   ```bash
   if [ ! -e .env.php ]; then
     (umask 077; printf '%s\n' '<?php exit; ?>'; cat .env.example) > .env.php
   fi
   ```

2. Completa modo, URL y conexión. El archivo contiene asignaciones `NOMBRE=valor`. El cargador lee `.env.php`, `.env` y `.env.local` en ese orden. Los valores no vacíos definidos por el servidor tienen prioridad. Usa valores del ambiente local o VPS correspondiente.

| Configuración | Uso |
| --- | --- |
| `RESTO_CONEXION`, `CI_ENV` | Usa `2` y `development` en desarrollo. Usa `1` y `production` en producción. |
| `RESTO_BASE_URL` | URL base del sitio con barra final. En local, `http://localhost:8001/`. En producción, la URL HTTPS del despliegue. |
| `MIPDV_DB_<SERVIDOR>_HOSTNAME`, `_PORT`, `_USERNAME`, `_PASSWORD` | Conexión PostgreSQL por clave de servidor. La plantilla contiene `LOCALHOST`, `AWS` y `AWS_TEST`. El nombre de la base se resuelve por empresa. |
| `RESTO_DEV_SERVIDOR`, `RESTO_DEV_BASE`, `RESTO_DEV_CONEXION`, `RESTO_DEV_IPS` | Contexto del acceso de desarrollo. `RESTO_DEV_IPS` amplía el acceso a IP privadas concretas cuando el ambiente local lo requiere. |
| `MIPDV_APP_WEB_LOGIN_APIKEY`, `MIPDV_APP_WEB_LOGIN_URL`, `MIPDV_VALIDAR_CLIENTE_URL` | Conexión a los servicios de intranet. Para URL de respaldo, firma HMAC y credenciales de integración heredada, consulta la plantilla. |
| `RESTO_ENCRYPTION_KEY`, `RESTO_DTE_TOKEN_KEY` | Claves de cifrado. Conserva las del ambiente cuando ya hay configuración cifrada. La plantilla indica cómo generar claves para un ambiente nuevo. |
| `RESTO_DTE_FOLIO_INTERNO_BASE` | Desplazamiento opcional del folio interno que se envía al proveedor. |
| `RESTO_IMPRESION_LOCAL_URL`, `RESTO_IMPRESION_LOCAL_CLAVE` | Configuración opcional del agente de impresión de la estación de Caja. |
| `MIPDV_SMTP_HOST`, `_PORT`, `_USER`, `_PASS`, `_CRYPTO` | SMTP para recuperación de contraseña. Los correos operativos de Caja usan la configuración de la empresa. |
| `RESTO_ZONA_HORARIA`, `RESTO_LOG_NIVEL` | Zona horaria de PHP y nivel de registro. La zona horaria predeterminada es `America/Santiago`. |
| `RESTO_PG_DUMP` | Ruta alternativa al ejecutable `pg_dump`, si la búsqueda automática no lo encuentra. |

3. Si vas a habilitar la API móvil, crea el archivo local `application/config/api_movil.php` desde su plantilla cuando aún no exista. Configura `api_movil_secret` con al menos 32 caracteres. Si se cambia la clave, los clientes móviles deben iniciar sesión otra vez. Conserva `.env.php` y los archivos locales del ambiente fuera de Git.

[Plantilla de entorno](../.env.example) · [Carga de variables](../index.php) · [Plantilla de API móvil](../application/config/api_movil.php.example)

## 6. Estructura de la base de datos

El sistema usa la base PostgreSQL de la empresa y comparte estructuras del POS. Algunos nombres y columnas varían con la antigüedad de la base. Las relaciones de la tabla son lógicas. Verifica las claves, índices, tipos y triggers contra el esquema del ambiente antes de modificarlo.

| Área | Tablas representativas y relación |
| --- | --- |
| Empresas y acceso | `empresa`, `empresa_sucursal`, `usuario`, `rol`, `permiso_web`. Los permisos explícitos se asocian al rol. `psistema` y `pusuario` mantienen compatibilidad con instalaciones anteriores. |
| Carta y precios | `producto`, `familia`, `subfamilia`, `agregados`, `lprecio`, `detalle_lprecio`. El detalle vincula una lista con los precios de producto. |
| Recetas y producción | `receta`, `detalle_receta`, `insumo`, `umedida`, `receta_produccion`, `detalle_receta_produccion`, `produccion`. La receta describe consumo y rendimiento. La producción registra movimientos de elaboración. |
| Bodega y compras | `bodega`, `stock_insumo`, `esbodega`, `detalle_esbodega`, `compra`, `detalle_compra`, `inventario_turno`, `detalle_inventario_turno`. Saldos por insumo y bodega con sus movimientos. |
| Caja y ventas | `control_caja`, `caja`, `detalle_caja`, `venta`, `detalle_venta`, `pago_venta`, `fpago`, `tdocumento`, `detalle_pagocaja`, `caja_venta_token`, `caja_auditoria`. Una caja agrupa ventas y movimientos. Cada venta tiene documento, líneas y pagos. |
| Salón y servicio | `recinto`, `mesa`, `cotizacion`, `detalle_cotizacion`, `caja_division`, `reserva_web`, `cocina_toma_web`, `cocina_listo_web`, `delivery_pedido`. El pedido abierto de sala se apoya en la cotización. |
| Clientes y documentos | `cliente`, `proveedor`, `venta_receptor`, `pago_credito_cliente`, `detalle_pago_credito`. Los datos de receptor de una venta se guardan aparte de la ficha editable cuando aplica. |
| Integraciones y mantenimiento | `configuracion`, `agente_impresion`, `cola_impresion`, `pago_electronico_web`, `pago_electronico_web_tx`, `movil_sync`, `migrations_resto`. |

```mermaid
erDiagram
    CAJA ||--o{ VENTA : agrupa
    TDOCUMENTO ||--o{ VENTA : clasifica
    VENTA ||--o{ DETALLE_VENTA : contiene
    VENTA ||--o{ PAGO_VENTA : registra
    PRODUCTO ||--o{ DETALLE_VENTA : se_vende
    PRODUCTO ||--o{ DETALLE_LPRECIO : tiene_precio
    LPRECIO ||--o{ DETALLE_LPRECIO : contiene
    RECETA ||--o{ DETALLE_RECETA : contiene
    INSUMO ||--o{ DETALLE_RECETA : se_consume
    INSUMO ||--o{ STOCK_INSUMO : tiene_saldo
    BODEGA ||--o{ STOCK_INSUMO : contiene
```

Las migraciones se numeran con timestamp y se aplican por empresa. `migrations_resto` lleva su propia versión. El ejecutor usa un bloqueo asesor por base, detiene el avance ante fallas y deja eventos en `application/logs/migraciones_AAAAMM.log`. Para inspeccionar el esquema de una copia local sin exportar datos, ejecuta `pg_dump --schema-only --no-owner --no-privileges -d dataresto_pruebas > esquema-local.sql`. Guarda ese archivo fuera del repositorio.

[Convenciones de migración](../application/migrations/CONVENCIONES.md) · [Ejecución de migraciones](../application/migrations/LEEME_RESTO.md)

## 7. Endpoints de la API

La base de las rutas es `<URL>/index.php/`. La ruta general es `Controlador/método/parámetros`. `routes.php` define `Welcome` como controlador inicial. La API móvil es el contrato para clientes externos. Las rutas de la web son llamadas internas de las vistas y sus formatos pueden variar por módulo.

[Enrutamiento](../application/config/routes.php)

### API móvil

La API responde JSON. Las rutas autenticadas aceptan `Authorization: Bearer <token>` o `X-Api-Token: <token>`. Los cuerpos de escritura se pueden enviar como JSON. En errores de la API se obtiene `ok: false` y `error`. El token se obtiene al ingresar y tiene una vigencia de 30 días desde su emisión.

| Método | Ruta | Entrada y resultado |
| --- | --- | --- |
| GET | `ApiMovil/ping` | Público. Devuelve estado y hora del servidor. |
| POST | `ApiMovil/login` | Público. Recibe `correo` y `clave`. Devuelve `token`, `expira` y `usuario` cuando valida la identidad. |
| GET | `ApiMovil/yo` | Devuelve el contexto de la sesión del token. |
| GET | `ApiMovil/catalogo` | Acepta `solo_moviles=1` y `version`. Devuelve `version`, `sin_cambios` y los datos si hubo cambios. |
| POST | `ApiMovil/subir` | Recibe `caja` con `uuid`, `movimientos`, `ventas` y `cierre` opcional. Acepta hasta 100 ventas por envío. Conserva los identificadores del envío al reintentar. |
| GET | `ApiMovil/mesas` | Devuelve las mesas y los sectores cuando el local tiene atención por mesas habilitada. |
| GET | `ApiMovil/mesa?id_mesa=12` | Devuelve el estado y el pedido abierto de una mesa. |
| POST | `ApiMovil/pedidoMesa` | Recibe `uuid`, `id_mesa` y `detalle`. Cada línea indica `id_producto`, `cantidad` y, cuando aplica, agregados o nota. Puede indicar `id_lprecio` y garzón con su clave. Devuelve el pedido, su detalle y el resultado de las comandas. |

Ejemplo de lectura con un token obtenido en el ambiente de trabajo.

```bash
curl -fsS \
  -H "Authorization: Bearer ${DATARESTO_API_TOKEN}" \
  "${DATARESTO_BASE_URL%/}/index.php/ApiMovil/catalogo?solo_moviles=1"
```

[Controlador y contrato móvil](../application/controllers/ApiMovil.php) · [Modelo de sincronización](../application/models/MapiMovil.php)

### Caja web

Usa la sesión de navegador y el permiso de Caja. Las peticiones de escritura usan el token CSRF. La siguiente tabla agrupa las rutas de los flujos principales. Los endpoints con cuerpo JSON se identifican en el controlador y en las llamadas AJAX de cada vista.

| Método | Ruta bajo `Caja/` | Uso |
| --- | --- | --- |
| GET | `estado`, `cajasParaAbrir`, `catalogo` | Carga la caja activa, las cajas elegibles y el catálogo. |
| POST | `abrir` | Abre caja con `fondo` e `id_control_caja` cuando se exige terminal. |
| POST | `vender` | Registra una venta con un cuerpo JSON. Los campos centrales son `id_tdocumento`, `id_lprecio`, `id_cliente`, `detalle`, `pagos` y `token`. Admite mesa, descuento, propina y delivery según el flujo. Devuelve `id_venta`, `folio`, `total`, `vuelto`, `documento` y estado `dte` cuando corresponde. |
| GET | `mesas`, `detalleMesa`, `division` | Lee mesas y pedidos y recupera el estado de la cuenta dividida. |
| POST | `enviarMesa`, `moverMesa`, `guardarDivision`, `anularPedidoMesa` | Registra o modifica pedidos y divisiones. |
| GET | `deliverys`, `deliveryCobrar`, `esperas`, `ventas`, `documentosEmitidos` | Consulta pedidos de despacho, carga un pedido para cobrarlo, o lista esperas, ventas y documentos. |
| POST | `deliveryGuardar`, `deliveryEstado`, `ponerEnEspera`, `recuperarEspera` | Registra pedidos, cambia el estado de entrega y guarda o recupera una espera. |
| GET | `movimientos`, `clientesConDeuda`, `creditosCliente`, `stockBajo` | Consulta movimientos, deudas y alertas de insumos. |
| POST | `movimiento`, `pagarCredito`, `cerrar` | Registra una entrada o salida de dinero, un abono o el cierre de caja. |
| POST | `pagoElectronicoIniciar`, `pagoElectronicoActualizar` | Inicia o actualiza el estado del cobro electrónico.
| GET | `pagoElectronicoVenta` | Consulta el registro asociado a una transacción mediante `tx_id`. |
| POST | `anular`, `devolver`, `reenviarDte` | Ejecuta la operación sobre una venta con las validaciones del controlador. |
| GET | `ticket/<idVenta>`, `pdf/<idVenta>`, `cierreTicket/<idCaja>` | Entrega comprobantes o informes dentro del alcance de caja y usuario. |
| POST | `imprimirTicket`, `ticketLocal`, `imprimirComanda` | Imprime o entrega las operaciones que enviará el navegador al agente local. |

[Controlador de Caja](../application/controllers/Caja.php) · [Scripts de Caja](../application/views/caja/js/)

### Rutas internas por módulo

| Módulo | Rutas de referencia |
| --- | --- |
| Acceso | `Login/new_user`, `Login/relogin`, `Login/logout_ci`. Recuperación con `desafioRecuperarClave`, `recuperarClaveEnviarCodigo`, `recuperarClaveVerificarCodigo` y `recuperarClaveGuardar`. |
| Cocina y reservas | `GET Cocina/pendientes?destino=<id>`, `POST Cocina/tomar`, `Cocina/listo`, `Cocina/deshacer`. `GET Reservas/listado?fecha=AAAA-MM-DD`, `POST Reservas/guardar`, `Reservas/estado`. |
| Carta y precios | `Productos/ListadoCartaDeProductos`, `Productos/grabarProductoConPrecios`, `Productos/marcarFavorito`, `Productos/grabarPromo`, `Productos/grabarPromoSushi`, `ListaDePrecios/grabarPrecios`, `ListaDePrecios/copiarPrecios`. |
| Insumos y recetas | `Insumos/ListadoInsumos`, `Insumos/grabarInsumo`, `Recetas/listadoRecetas`, `Recetas/getInsumosReceta`, `Recetas/grabarReceta`, `RecetaProduccion/editor`, `RecetaProduccion/guardarCompleta`, `Produccion/grabarProduccion`. |
| Compras y bodega | `Compras/grabarCompraCompleta`, `EntradaBodega/grabarEntradaBodega`, `EntradaBodega/grabarDetalleEntradaBodega`, `SalidaBodega/grabarSalidaBodega`, `SalidaBodega/grabarDetalleSalidaBodega`, `Inventario/buscar`, `Inventario/traspasar`. |
| Administración | `PrivilegiosUsuario/ListarPrivilegiosPorRol`, `PrivilegiosUsuario/guardar`, `Configuraciones/guardar`, `Configuraciones/obtenerFolios`, `Configuraciones/respaldos`, `Configuraciones/respaldarAhora`. |
| Reportes | Los controladores `Dashboard`, `CierresDeCaja`, `DetalleOperaciones`, `AuditoriaCaja` y `ResumenDeCompras` sirven pantallas y sus consultas internas. |

Algunas rutas heredadas devuelven JSON serializado con `Content-Type: text/plain` para mantener la compatibilidad con vistas que llaman a `$.parseJSON()`. Las rutas modernas suelen devolver `application/json`. Verifica el contrato de cada método y su vista consumidora antes de reutilizarlo.

[Controladores web](../application/controllers/) · [Tratamiento de respuestas heredadas](../application/hooks/Permisos.php)

### Agente de impresión

| Método | Ruta | Uso |
| --- | --- | --- |
| POST | `AgenteImpresion/pendientes` | Recibe el token de equipo en el formulario e `impresoras` como JSON serializado. Devuelve trabajos de impresión para ese equipo. |
| POST | `AgenteImpresion/resultado` | Recibe el token, ID de trabajo, estado y detalle del error si aplica. |
| POST | `AgenteImpresion/crear`, `AgenteImpresion/revocar`, `AgenteImpresion/instalador` | Administran equipos con sesión de gerencia y CSRF. |

El agente de cola usa su token de equipo. El agente local de las estaciones de Caja también se integra mediante el JavaScript de impresión local y su configuración.

[Controlador del agente](../application/controllers/AgenteImpresion.php) · [Impresión local](../application/config/impresion_local.php)

## 8. Autenticación y permisos

1. **Web en producción.** El usuario entra por `Login/new_user`. El sistema valida la identidad en intranet y resuelve su empresa. Al cambiar de empresa valida que la conexión esté entre las autorizadas. La recuperación de contraseña usa verificación y código por correo.
   - **Una base por sucursal (v1.96.0).** Un cliente con un mismo RUT puede tener sucursales en bases distintas. La intranet lo informa en `con_sucursal`. El usuario entra a la base de su sucursal en la intranet. El diccionario de conexiones (`application/cache/conexiones_tenant.php`) anota la base principal (`con`) con el nombre de siempre. La base propia de una sucursal se anota como `<nombre_conexion>_s<id_sucursal>`. Así ninguna pisa a la otra, y el agente de impresión, los equipos de garzones y la app toman ese nombre de la sesión. En **Cambiar empresa**, el superusuario ve las sucursales del mismo RUT que están en otra base con la marca «(otra base de datos)». Al elegir una, `Login/relogin` recibe la sucursal y entra a su base (`ConexionesTenant::aSucursal`). Un cliente con una sola base, o con `con_sucursal` apuntando a la misma base, queda igual que antes. Para revisar en producción, cada evento queda en `application/logs/base_sucursal_AAAAMM.log` (una línea JSON) y en el registro del servidor con la etiqueta `[BASE_SUCURSAL]`. Se ve en **Configuraciones > Registros** buscando `BASE_SUCURSAL`. Los eventos son `ingreso`, `ingreso_app`, `cambio_empresa`, `lista_sucursales`, `elegir_sucursal` y `conexion_cambia_de_base`. Solo se anotan clientes con varias bases, sucursales elegidas en la ventana y nombres de conexión que cambian de base. Nunca se anotan claves.
   - **Buscador y dos columnas (v1.101.0).** Para DATAMAULE la ventana es más ancha (900 px) y tiene dos columnas: a la izquierda un buscador (por nombre de fantasía o cliente, sin importar tildes; Enter elige la primera) y las empresas en tarjetas (fantasía y cliente debajo, la actual marcada); a la derecha la empresa elegida, la sucursal y el mensaje del caso. La lista `#ceSelEmpresa` sigue mandando, oculta; las tarjetas la cambian. Bajo 720 px las columnas quedan una bajo la otra. Gerencia y administradores siguen con la ventana angosta de Cambiar sucursal.
   - **Mensaje según el caso (v1.100.0).** Bajo las listas, `ceNota()` (en `ventana_cambio_empresa_js.php`) muestra un mensaje distinto según las sucursales de la empresa elegida: una sola sucursal («entras directo a ella»), varias sucursales en la misma base («Cada caja trabaja siempre con su propia sucursal») o una base de datos por sucursal («Cada una tiene sus propias ventas, stock y cajas»). Si es otra empresa agrega «Al cambiar de empresa vuelves al Dashboard». Probado en `tests/una_base/navegador.mjs` y `tests/dos_bases/navegador.mjs`.
   - **Nombres en Cambiar empresa (v1.99.0).** La lista Empresa muestra el nombre de fantasía de la intranet (`titulo` de `Login/empresasCambio`); el nombre del cliente (razón social, campo `cliente`) sale aparte, en la línea «Cliente:» bajo la lista y en la tarjeta «Estás en». Si la empresa no tiene fantasía, se usa la razón social y la línea no se repite. La sesión guarda `nombre_fantasia_cliente` al entrar y al cambiar de empresa; para sesiones antiguas la ventana lo toma de la respuesta de la intranet.
   - **Lista de sucursales con otra base (v1.98.2).** La ventana Cambiar empresa y `Login/sucursalesEmpresa` arman la lista con `ConexionesTenant::listaConOtrasBases()`: la sucursal actual sale aunque su base no la tenga anotada en `empresa_sucursal` (base nueva o copiada de otra; se usa el nombre de la intranet, guardado en la sesión como `nombre_sucursal_intranet`), una sucursal que la intranet informa en otra base nunca se muestra como de esta, y las de otra base siempre se agregan. Antes, con la base sin su sucursal anotada, la lista quedaba vacía («Sucursal única»). Para dejar `empresa_sucursal` al día en esa base: Configuraciones > Datos de la Empresa > sincronizar.
   - **Diagnóstico al entrar (v1.98.1).** Cuando el cliente tiene más de una sucursal en la intranet, cada ingreso anota `[BASE_SUCURSAL] ingreso_bases` con las sucursales que informó la intranet, las que no tienen base propia en `con_sucursal`, la base elegida y el motivo. Si la sucursal del usuario no trae base propia, la línea sale como ERROR («entra a la base principal»): los usuarios de esa sucursal entran a la base de `con`. Se revisa en Configuraciones > Registros buscando `ingreso_bases`. Sin claves: solo servidor/base y números de sucursal.
   - **Cambio de base fallido (v1.96.1).** `Login::relogin` guarda en el diccionario únicamente la conexión final que superó `probarBase()`. Si la base de destino no existe o no abre, se conservan la sesión anterior y la conexión válida de impresión y app. La prueba aislada `tests/dos_bases/ejecutar.py` reproduce ese fallo y verifica ingreso, cambio de sucursal, sincronización, ventas, stock, reintentos, anulaciones, cierres y selector en Chromium; uso y alcance en `docs/PRUEBAS-DOS-BASES.md`.
   - **Autorización por sucursal (v1.96.2, ajustada en v1.97.0).** La sucursal de las cuentas web la determina la intranet. Pueden elegir otra sucursal o Todas para reportes: `es_superusuario()` (rol 1 de la intranet, DATAMAULE, en cualquier empresa) y, dentro de su propia empresa, la gerencia (rol 1 de la base) y los usuarios con `esadmin` (`es_admin_negocio()`). En la ventana «Cambiar sucursal» también eligen «Todas las sucursales» (v1.97.1). El botón solo aparece si la empresa tiene más de una sucursal. Cajeros, garzones y demás roles quedan en su sucursal; el permiso antiguo `TodasLasSucursales` y las asignaciones locales de `usuario_sucursal_web` no amplían el ámbito. Si la sucursal de la sesión es 0 o no es de la base (equipo de garzones sin sucursal, token antiguo de la app), se usa la sucursal por defecto de la base en lugar de no mostrar nada. Cambiar de empresa sigue siendo solo de DATAMAULE. Una caja antigua ajena no sustituye la sucursal de la sesión ni habilita sus documentos. Se aplican filtros también en detalles, buscadores, modificaciones de pagos, esperas y limpieza de movimientos de bodega. La configuración entre sucursales (Configuraciones > Sucursales) la ven gerencia, administradores y DATAMAULE; la web ya no ofrece casillas locales para ampliar el acceso de otros usuarios. Pruebas HTTP, PostgreSQL y Chromium en `tests/una_base/ejecutar.py`; pasos y límites en `docs/PRUEBAS-UNA-BASE-SUCURSALES.md`.
2. **Desarrollo local.** `Login/dev` permite elegir un usuario de una base local en condiciones de desarrollo o modo local. Revisa que producción use `CI_ENV=production` y `RESTO_CONEXION=1`.
3. **Sesión web.** CodeIgniter guarda la sesión en archivos. La cookie es `RestoWeb_session`, con `HttpOnly`, `SameSite=Lax` y `Secure` en HTTPS. La expiración configurada es de 8 horas. El cliente añade el encabezado `X-CSRF-Token` a las escrituras protegidas. El hook también acepta el campo de formulario `csrf_web`.
4. **Permisos.** Gerencia tiene `id_rol=1`. Los demás roles reciben módulos a través de `permiso_web`, con fallback a la configuración anterior cuando corresponde. Algunas consultas auxiliares se comparten con otros módulos de forma explícita. El mismo criterio de permisos se aplica en el menú y en el servidor. Operaciones sensibles, como respaldos o administrar privilegios, tienen comprobaciones adicionales.
5. **Caja.** Algunas consultas validan la propiedad de la venta o caja. Descuentos, cortesías, crédito, anulaciones o gaveta pueden exigir autorización adicional según su configuración.
6. **API móvil y agente.** El token móvil se firma con HMAC SHA-256 y vence. La API resuelve su empresa a partir de ese token. El agente de cola se autentica con su token de equipo. Cada integración valida su propia credencial.

En las peticiones protegidas, la web devuelve `401` para sesión ausente o vencida y `403` para falta de permiso o CSRF. Una navegación sin sesión puede redirigir a la pantalla de acceso. Los controladores que exigen un verbo HTTP devuelven `405` ante un método inválido.

[Login y recuperación](../application/controllers/Login.php) · [Configuración de sesión](../application/config/config.php) · [Permisos por rol](../application/helpers/permisos_web_helper.php) · [CSRF y acceso HTTP](../application/hooks/Permisos.php)

## 9. Reglas de negocio

Cómo funciona el stock (insumos, recetas, bodegas, cuándo se descuenta y el Kardex), explicado paso a paso: [STOCK-COMO-FUNCIONA.md](STOCK-COMO-FUNCIONA.md).

| Regla solicitada | Comportamiento de la versión revisada |
| --- | --- |
| Un administrador puede eliminar productos. | La administración de Carta permite desactivar un producto al desmarcar `vigente`. El servidor de Caja rechaza productos inexistentes o no vigentes. El repositorio no expone un endpoint para borrar físicamente un producto de Carta. `ImagenProducto/eliminar` solo quita su imagen. Un rol con permiso de Carta también puede editar productos. |
| Un vendedor solamente puede registrar ventas. | El acceso se configura por rol y módulo. Un vendedor con acceso solo a Caja no obtiene acceso a Carta ni a la administración, salvo consultas compartidas que necesita el flujo. El permiso de Caja permite otras operaciones de ese módulo, como apertura, pedidos y cierre, con sus controles. La restricción literal a solo registrar ventas requeriría permisos por acción. |
| No se puede vender un producto sin stock. | En Caja, el rechazo se aplica a productos con «Venta según stock» activada y consumo de insumos definido por receta. El servidor calcula el consumo por insumo y bodega y responde `409` cuando no alcanza. En mesas valida al registrar el pedido y contabiliza el pedido existente al cobrar sin repetir esa validación. El aviso de stock bajo informa saldos. Extender el bloqueo a todos los productos o a otras rutas de venta sería un cambio de lógica. |
| Cada venta genera un comprobante. | En Caja web, cada venta se registra con un tipo de documento. El comprobante interno recibe un folio en la transacción. Boletas y facturas requieren facturación electrónica habilitada y documentos asignados. Si falla la emisión externa, la venta queda registrada y el DTE puede quedar pendiente de envío. Impresión, vista en pantalla y emisión electrónica son operaciones con resultados propios. |
| El sistema aplica IVA del 19 % cuando corresponde. | En Caja web, la tasa inicial es 19 % y existe configuración por empresa. Un producto cuyo impuesto asociado tiene tasa cero se trata como exento. Para boletas y comprobantes internos, la aplicación calcula el desglose desde el bruto. Para facturas, calcula el IVA sobre el neto de las líneas afectas con el redondeo del documento. Si corresponde un impuesto adicional, se desglosa aparte. |
| Máximo 3 decimales a la vista, sin redondear (v1.98.0). | Cantidades, stocks y sus totales se muestran con 3 decimales como máximo, **cortando** lo que sobra (12,3456789 se ve 12,345; 0,9999 se ve 0,999) y sin ceros de más (2,500 se ve 2,5). Es solo para mostrar: los cálculos, los saldos guardados y lo que se graba siguen con todos sus decimales. En PHP se usan `cortar_decimales()` y `decimales_max3()` de `application/helpers/decimales_helper.php` (carga automática); en el navegador, `restoCortar3()` y `restoNumero3()` de `assets/js/decimales.js` (lo carga `menuTop.php`). La suma de columnas de DataTables (`sum()`, en `menuFooter.php`) también corta a 3. Las listas de stock que solo se muestran cortan en SQL con `trunc(round(x, 9), 3)`. Quedan como antes: los datos que van al SII (`Mdte.php`), el stock que usa Producción para decidir si alcanza y el inventario del cierre de caja, que compara lo contado con una tolerancia de medio milésimo. |
| Aviso de stock bajo de la Caja ordenado (v1.102.0). | La franja roja de la Caja queda en una línea: «Stock bajo», cuántos insumos están **sin stock** y cuántos **bajo el mínimo**, los primeros nombres y el botón «Ver detalle». El detalle muestra una tarjeta por insumo (agotados primero) con «Quedan X de Y unidad» y una barra; abierto o cerrado se recuerda en el navegador. Sigue sin impedir vender y se puede ocultar con la X. Código: `views/caja/js/16_stock_bajo.php` y estilos `.stock-bajo` en `views/caja/caja.php`. |
| Respaldos en un hosting que desactiva funciones de PHP (v1.103.0). | Si el servidor tiene desactivada `shell_exec`, pg_dump se busca en las rutas conocidas; si también falta `proc_open` (o no hay pg_dump), el respaldo diario se salta sin error y Configuraciones > Respaldos dice el motivo. Antes PHP 8 cortaba la petición con «Call to undefined function shell_exec()». Código: `libraries/Respaldo_bd.php` (`motivoNoDisponible`). |
| Registros: «Solo esta empresa» incluye el ingreso por sucursales (v1.103.0). | Las líneas `[BASE_SUCURSAL]` (por ejemplo `ingreso_bases`) se escriben al entrar, antes de que exista la marca `empresa=…`; ahora el filtro también las reconoce por el RUT de la sesión, con o sin puntos (`ConexionesTenant::registroEsDeRut`). |
| Subreceta que se actualiza sola (v1.104.0). | Casilla «Actualizar las recetas que la usan» (`subreceta_web.vinculada`, migración `20261221100000_subreceta_vinculada_web`; las subrecetas que ya tenían recetas enlazadas quedan marcadas). Marcada: en la receta entra como UNA línea en porciones (`receta_subreceta_web`) y por detrás sus insumos se guardan en `detalle_receta` con `id_subreceta_web` (cantidad = cantidad de la subreceta × porciones ÷ rendimiento), así el stock, el costo, el Kardex, la app y el POS siguen leyendo `detalle_receta` sin cambios. Al grabar la subreceta (`Msubrecetas::grabar`) se rearman esas líneas y los costos de todas las recetas que la usan en la misma transacción y se avisa «Se actualizaron N recetas». Al apagar la casilla, las líneas quedan como insumos normales (`id_subreceta_web = NULL`) y se borran los enlaces, antes de aplicar el cambio. Sin marcar: como antes (se copian los insumos). El editor (`getInsumosReceta`, editor) devuelve los insumos sueltos y `subrecetas` aparte; la pantalla arma la línea con `recAgregarSubrecetaEnTabla` y la envía con `recSubrecetasEnvio` (Recetas y Carta). Las comandas enviadas devuelven al anular lo registrado en `stock_comanda_web`. |
| Contador de líneas de receta atrasado (v1.104.0). | El POS y los scripts crean líneas de `detalle_receta` con número propio (máximo + 1) y la secuencia de la web quedaba atrás: al grabar una receta salía «duplicate key pkdetallereceta» y no se grababa. Antes de insertar, `Msubrecetas::alinearSecuenciaDetalle` pone la secuencia al día con el número más alto (nunca retrocede), como `Mgarzones` con los usuarios. Lo usan `Mrecetas::grabarRecetaCompleta` y la actualización de recetas de una subreceta. |
| Insumos de la subreceta en una tabla (v1.105.0). | La ventana de Subrecetas ya no agrega un selector por insumo hacia abajo: arriba hay una barra (insumo con buscador y el botón de cuadrícula, cantidad con su unidad y «Agregar»; Enter en la cantidad agrega) y abajo una tabla (insumo y código, cantidad editable, costo unitario, costo y quitar). El mismo insumo suma la cantidad; lo elegido sin pulsar «Agregar» entra al guardar; sin insumos o con uno no vigente (en rojo) no deja guardar. Cada fila manda `id_insumo[]` y `cantidad[]` como antes: `Subrecetas/guardar` no cambia. Código: `views/subrecetas/pantalla.php`. |
| Quitar uno desde Productos en la Caja (v1.106.0). | La tarjeta de un producto que está en la venta muestra un «−» (arriba a la izquierda) que quita una unidad sin cerrar la ventana. Con «Agrupar productos iguales» apagado cada toque es una línea de 1: mientras queden más de ese producto se quita la última línea sin preguntar; la última unidad pregunta, como el «−» de la venta (un pedido del tótem pide justificar). Lo ya enviado a la mesa no se toca; los pesables se ajustan en la venta. La grilla abierta se vuelve a pintar con cada cambio de la venta. Código: `views/caja/js/04_estado_catalogo.php`, `07_carro.php`, `caja.php`. Prueba: `tests/caja_quitar_uno_navegador.mjs` (los dos modos de agrupar). |
| Renumerar y reenviar un documento pendiente (v1.107.0). | Si el proveedor de facturación rechaza una boleta porque su número interno (el id de la venta) ya lo usó otro documento en el mismo terminal (caso típico: la base se copió del local y el POS siguió vendiendo con esos números), en Opciones > Documentos > Pendientes de envío aparece «Renumerar y reenviar». Le da un número interno nuevo sacado del contador de ventas (`venta_id_venta_seq`, migración `20261222100000_venta_folio_interno_web`: `venta.folio_interno_web`) y la reenvía; `Mdte::numeroInterno` usa ese número en el envío y en los reintentos. La venta no cambia (id, productos, pagos, stock). Solo se permite si el último rechazo fue «número repetido»: si quedó pendiente por otra causa pudo emitirse con el número de antes y renumerarla la duplicaría. Código: `Mcaja::renumerarYReenviarDte`, `Caja::renumerarDte`, `views/caja/js/08_*` y `13_*`. Prueba: `bash tests/probar_dte_copia.sh dte_renumerar_test.php dte_pendientes_test.php` (proveedor de mentira con el modo «duplicado»). |
| Contador de ventas al subir la base del POS (v1.108.0). | Al subir la base de un cliente que vendía con el POS, el POS pudo seguir emitiendo en el mismo terminal después de la copia, con los mismos números internos (id de la venta) que la web usaría: el proveedor rechazaba cada boleta («ya se envió antes en este terminal»). La migración `20261223100000_ajuste_contador_venta_web` guarda el contador de ventas de ese momento en `ajuste_contador_venta_web` (una fila) y la deja `pendiente` si la Caja web todavía no emitió nada. Mientras siga pendiente, Configuraciones > Facturación electrónica > Consultar folios (`Configuraciones::obtenerFolios` → `Mdte::ajustarContadorVentas`) compara el último folio que informa el proveedor con el último folio de ese tipo en la base y adelanta el contador a: contador al migrar + (documentos del POS después de la copia, sumando los tipos consultados) × 3 + 1.000 (el ×3 cubre tickets y vales que no van al SII). Nunca baja el contador; consultar otra vez no lo vuelve a subir; se cierra con la primera boleta emitida desde la Caja web. Una base que ya vendía en la web queda sin ajuste. La pantalla muestra el aviso «el contador de ventas pasó de X a Y». |
| Consultas > Facturación (v1.108.0). | Listado de documentos tributarios (cod_sii > 10) de todas las cajas, filtrado por rango de fechas y tipo de documento: documento (N° de venta y total), folio, fecha, tipo y estado (Emitido, Pendiente de envío, Anulado). Solo el listado, sin detalle. Cada fila termina en un menú ⋮ (v1.108.3; antes eran botones abajo para el documento elegido) con: **Folio 0** (`Mcaja::folioCeroDte`: folio, folio_dte, timbre y track ID en 0 y número interno nuevo del contador en `venta.folio_interno_web`, para que el proveedor lo reciba como documento nuevo; el folio anterior queda en `dte_envio_web` con origen `folio0` y en el log; si el documento tenía folio, la pantalla advierte que si ese folio sí quedó en el SII habrá dos documentos), **Reenviar** (`Mcaja::reenviarDte`) y **Anular** (`Mcaja::anularVenta` con la caja del documento: caja abierta, sin folio del SII, motivo y clave de administrador si Configuraciones la pide). Cada opción se habilita solo cuando corresponde; las demás salen apagadas con el motivo. El menú muestra también el último error de envío. El filtro de fechas usa una columna más ancha que la grilla de reportes (el rango no cabía en 213 px). Solo documentos de la Caja web (los del POS se corrigen allá). Permiso: módulo `FacturacionDocumentos` (Privilegios > Consultas); gerencia entra siempre. Código: `controllers/FacturacionDocumentos.php`, `views/facturacionDocumentos/`. |
| Número interno libre automático (v1.108.2). | Folio 0 (y Renumerar) toma el número siguiente del contador, pero el terminal pudo tenerlo ya (otro sistema o pruebas). `Mcaja::emitirBuscandoNumeroLibre`: mientras el proveedor responda «número repetido en el terminal» (duplicado sin timbre: no emitió nada), le da a la venta el siguiente número del contador (`venta.folio_interno_web`) y vuelve a probar, hasta 50 veces; las ventas siguientes ya no usan esos números. Se usa solo cuando el número actual nunca pudo emitirse (`Mcaja::numeroInternoSinEmitir`: sin envíos, o todos rechazados por «repetido» desde el último Folio 0): en el primer envío de cada venta, en Reenviar después de Folio 0 y en Renumerar. Si algún envío con ese número quedó sin respuesta u otro error, no se busca otro: «repetido» podría ser el mismo documento ya emitido. |
| Caja: vuelve al documento por defecto (v1.108.4). | Después de cobrar (o vaciar la venta) con un documento distinto, el selector de documento vuelve al de Configuraciones (`id_tdocumento_defecto`), igual que al abrir la Caja; si ese no está disponible, el primero habilitado. No dispara `change` (no avisa «requiere cliente» en una venta vacía). Una mesa o venta guardada que vuelve trae su propio documento. Código: `documentoPorDefecto()` en `views/caja/js/08_paneles_documentos_favoritos.php`, llamada desde `limpiarVenta()`. |
| Caja > Opciones: Pendientes SII, Reimprimir y Anular (v1.109.0). | Pedido del usuario. Reemplazan los cuadros Documentos y Ventas; la pestaña Ventas queda comentada en `views/caja/caja.php` (`if (false)` en `#lnkVentas` y `#tabVentas`, para volver a usarla). **1) Pendientes SII** (`#modalDocumentos`, `Caja/documentosEmitidos?pendientes=1`): solo boletas, facturas y notas de crédito de la Caja web sin folio, de cualquier día y caja; acciones Reenviar, Anular envío, Renumerar (si el rechazo fue por número repetido) y envíos al SII; «Reenviar todos» arriba (2 o más). Reenviar pregunta con la casilla «Imprimir al emitir» (marcada para uno, sin marcar para varios): `preguntarReenvio`, `reenviarDocumento(id, $b, alListo, imprimir)`, `reenviarLista`. Un pendiente no se reimprime. **2) Reimprimir** (`#modalReimprimir`, `Caja/ventas`): documentos de la caja abierta, todos los tipos, con vista, PDF y Reimprimir; un pendiente SII o una venta anulada no se reimprime (botón apagado y aviso). **3) Anular** (`#modalAnularDocs`, `Caja/documentosAnular`, `Mcaja::documentosParaAnular`): documentos de la caja abierta; con «Mostrar también cajas anteriores», los 300 más nuevos de todas o lo que se busque (folio, documento, cliente) en el servidor. Sin notas de crédito ni guías. Anular abre la devolución de siempre (`abrirDevolucion(id, true)`): NC electrónica para boletas y facturas, NC interna para comprobantes. Sin folio del SII, anulada, ya devuelta o sin monto: sin botón y con el motivo. |
| Anular envío al SII (v1.109.0). | `POST Caja/anularEnvioDte` (id_venta, motivo, autorización) → `Mcaja::anularEnvioDte`: la boleta o factura de la Caja web sin folio pasa a comprobante interno (`id_comprobante` de Configuraciones o el primero con ese nombre) con el folio siguiente (`siguienteFolio`); la venta no cambia (productos, pagos, stock, caja). Borra su fila de `documento_electronico` y anota `dte_envio_web` origen `anulado` (http 200: no cuenta como envío sin respuesta). Con el bloqueo `LOCK_DTE` (no si se está enviando). Pide la autorización de anular venta (`admin_anular_venta`). No se puede: ya emitida, nota de crédito (debe enviarse), venta anulada, documento del POS, o último envío sin respuesta (`ultimoEnvioDudoso`, compartido con `anularVenta`: pudo quedar emitida; primero se reenvía). Probado en una copia de la base: la venta 40 pasó de boleta pendiente a COMPROBANTE INTERNO N° 21 con su pago y productos; las negativas devolvieron 409/400. |
| Pendientes SII y Reimprimir: ajustes (v1.109.1). | Pedido del usuario. **Reenviar** (uno o todos) pregunta con dos botones, «Reenviar e imprimir» y «Reenviar sin imprimir»: los dos envían al SII, solo cambia si se imprime el documento con su folio; Cancelar no envía (`preguntarReenvio`; la casilla de v1.109.0 no se veía porque los estilos de SweetAlert ocultan los `input`). **Reimprimir** tiene el check «Mostrar también cajas anteriores»: al abrir, los documentos de la caja; con el check, los de todas las cajas (los 300 más nuevos o lo que se busque por folio, documento o cliente en el servidor): `GET Caja/documentosReimprimir`, `Mcaja::documentosParaReimprimir`. Probado en una copia: «Reenviar sin imprimir» hizo el POST a `reenviarDte` y no imprimió; con el check pasó de 13 a 39 documentos y un comprobante de la caja N° 4 quedó para reimprimir. |
| Motivo de Ingresos / Retiros (v1.109.3). | Pedido del usuario. `#obsMov` pasa de `input` a `textarea` de 4 líneas (se agranda hacia abajo, el texto baja de línea) con el límite de la base (`detalle_caja.observacion` varchar(100)) y el contador «N / 100» (en rojo al llegar). Los saltos de línea se guardan como espacios en el navegador y en `Mcaja::registrarMovimiento` (el motivo sale en una línea en la lista, el cierre y los informes). |
| Ingreso / Retiro en ventana y Opciones bajo las mesas (v1.110.0). | Pedido del usuario. La pestaña Ingresos / Retiros queda comentada (`if (false)` en `#lnkMovimientos` y `#tabMovimientos`); su formulario y la lista de movimientos del turno están en la ventana `#modalMovimiento`, con los mismos id (`#montoMov`, `#obsMov`, `tipoMov`, `#btnMovimiento`, `#tablaMovimientos`, `#btnAbrirGaveta`). Los cuadros Ingreso y Retiro la abren con el tipo elegido (`abrirMovimiento`); al registrar o cerrar se sigue donde estaba. Con la Caja en modo solo mesas (`modo_caja_web = 'mesas'`) se ven, bajo las mesas, los cuadros `#mesasOpciones` (Ingreso, Retiro, Créditos, Cierre, Pendientes SII con su indicador `#dteBadgeMesas`, Reimprimir, Anular), en una fila de cuadros chicos; reemplazan las pestañas que antes salían arriba (`mostrar-opciones`). El garzón no los ve. Probado en una copia en modo solo mesas: ingreso de $1.500 registrado desde la ventana, Pendientes SII, Reimprimir, Anular y Créditos abren desde los cuadros. |
| Ingreso y Retiro separados; sin Créditos ni Cierre bajo las mesas (v1.110.1). | Pedido del usuario. La ventana `#modalMovimiento` ya no muestra el selector Ingreso / Retiro (queda oculto con `hidden`; sus radios `tipoMov` siguen fijando el tipo): el cuadro presionado decide si es ingreso o retiro, y el título y el botón cambian ("Registrar ingreso" en verde, "Registrar retiro" en rojo). En `#mesasOpciones` se quitaron Créditos y Cierre (el cierre se hace con "Cerrar caja", arriba). |
| Opciones bajo las mesas centradas (v1.110.2). | Pedido del usuario. `.mesas-opciones .caja-opciones` usa columnas de 150 px (`repeat(auto-fit, 150px)`) con `justify-content: center`: los cuadros quedan al centro del recuadro y bajan de fila centrados si no caben. |
| Aviso de nota de crédito completa o parcial (v1.111.0). | Pedido del usuario. En la ventana de devolución / anulación, bajo "Total a devolver", `#devAlcance` (lo arma `calcularDevolucion`) cambia mientras se mueven las cantidades: **Anulación completa** (rojo) cuando se devuelve todo lo que queda del documento, que queda en $0 (en la NC electrónica va al SII con CodRef 1, "anula documento", ver `Mdte::esDevolucionTotal`); **Devolución parcial** (naranjo) con los productos que entran y lo que queda sin devolver (CodRef 3, "corrige montos"). Si el documento ya tenía devoluciones, se indica el monto. La regla es la misma del servidor (`registrarDevolucion`, variable `$completa`). |
| Devolución sin elegir forma de pago; nuevo diseño de la ventana (v1.111.1). | Pedido del usuario. Se quitó "Devolver el dinero en" (`#devFpago`). Sin `id_fpago` (o 0), `registrarDevolucion` reparte el monto con `Mcaja::repartoDevolucion` entre las formas de pago con que se cobró la venta: lo cobrado en cada una menos lo ya devuelto en NC anteriores; con varias, en proporción (el resto de redondeo va a la mayor); una línea negativa de `pago_venta` por forma de pago, así débito, crédito, transferencia y efectivo bajan cada uno lo suyo en la caja. La parte a crédito (fiado) solo baja lo que el cliente aún debe (`ctacte_cliente`); si ya pagó, ese monto va en efectivo. La respuesta trae `forma_pago` (con montos si son varias) y `entregar` (lo que va en efectivo, que muestra "Entregar al cliente"). Con `id_fpago` se mantiene la regla anterior. En la pantalla, "Devolver todo" está en su propia barra y alterna con "Quitar todo"; el total va en una tarjeta con ícono (`.dev-total`). Probado en una copia: parcial y resto de un comprobante con débito (2 líneas de débito), uno mixto débito $14.980 + efectivo $10.000 (dos líneas, entregar $10.000) y uno en efectivo. Sin probar: venta a crédito (no había en la base). |
| Aviso de devolución parcial más corto (v1.111.2). | Pedido del usuario. El aviso "Devolución parcial" de `#devAlcance` solo dice qué productos entran; se quitó "Quedan $X sin devolver, que se pueden devolver después". |
| Nota de crédito siempre impresa en 80 mm (v1.111.3). | Pedido del usuario. En la ventana de devolución / anulación se oculta "Imprimir ticket" y el ancho de papel (`#chkImprimirDev`, con `display:none`, sin borrarlo). Al registrar, la nota de crédito siempre se imprime (sin mirar la preferencia de imprimir); si el computador usa 58 mm, la cookie `caja_papel` se pone en 80 solo para esa impresión y vuelve a 58 tres segundos después de terminar. |
| Cantidad a devolver validada; ancho de papel oculto en el cobro (v1.111.4). | Pedido del usuario. En la ventana de devolución, `corregirCantDev` corrige la cantidad al escribirla y al salir del campo: sin ceros a la izquierda ("02"), sin negativos, entera si el producto se vendió en unidades y nunca mayor que lo que queda por devolver (lo baja al máximo, marca el campo en rojo y avisa). Antes el total se calculaba con el máximo pero el campo seguía mostrando el número escrito. El servidor ya rechazaba cantidades mayores (409). En la ventana de cobro se oculta el selector 80 / 58 mm (`display:none`): se usa el ancho guardado en el computador (80 por defecto). |
| Cocina: tiempo configurable (1 hora por defecto) y ventas anuladas fuera (v1.112.0). | Pedido del usuario. Migración `20261224100000_cocina_horas_web`: `configuracion.cocina_horas_web integer DEFAULT 1`. `Mcocina::horas()` la lee (1 a 24; sin la columna o con un valor raro, 1) y reemplaza las 6 horas fijas. Se edita en Configuraciones > Cocina y reservas, "Mostrar comandas en cocina (horas)" (`numeric_fields`, acotado a 1–24). En la venta directa, la pantalla ya no muestra una venta anulada por completo con nota(s) de crédito (suma de NC vigentes que la referencian ≥ total) ni las notas de crédito (ventas y líneas en negativo). Una devolución parcial deja la venta en pantalla. Probado en una copia: la migración creó la columna en 1; con 1 hora solo quedó la venta reciente; tras una NC parcial siguió en pantalla y tras anular el resto salió; grabar 3 en Configuraciones quedó en 3. |
| Tablas ordenadas, Producción solo con receta, nuevo diseño en Compras y precios por lista (v1.113.0). | Pedido del usuario. **Tablas:** nueva clase `tabla-ajustada` (`assets/dist/css/tablas-responsivas.css`, `?v=5` en `menuTop.php`) en `#tableInsumos`, `#tablaClientes`, `#tablaProveedor` y `#tableResumenListaPrecios`: anula los anchos fijos de cada pantalla, reparte el espacio parejo, centra el contenido y deja que los títulos bajen de línea para que todas las columnas (Insumos > Más información) queden a la vista. En Lista de precios se quitó `scrollX` (la cabecera iba en otra tabla y la última columna, % Costo, quedaba cortada). **Producción:** `Produccion::grabarProduccion` rechaza producir un insumo sin receta de producción vigente (`Mproduccion::recetaParaProducir`); "Realizar producción" lista solo insumos con receta (avisa si no hay ninguno) y `abrirCargarProduccion` avisa en vez de abrir la carga a mano. **Compras:** "Nuevo" proveedor como botón al lado de la etiqueta; la unidad (KILOGRAMO) como etiqueta al lado de "Cantidad"; el total y el botón Ingresar compra en una barra al pie. **Lista de precios:** `MlistaDePrecios::InformeListaDePrecios` muestra siempre una sola lista: la elegida, o con "Todas" la lista público (`configuracion.id_lpreciopublico`; si no hay, la primera). La tabla se carga al entrar y se recarga sola al cambiar la lista o marcar "Todas". Probado en Edge en el servidor 8001 (solo mirando) y en una copia con una segunda lista (precios +$1.000): cada lista mostró sus precios y "Todas" los de la lista público. Con receta se registró la producción y sin receta el servidor la rechazó. La base real no se tocó. |
| Caja: "Cerrar caja" de arriba solo fuera de la Venta directa, y la grilla de Productos no vuelve arriba al elegir (v1.113.1). | Pedido del usuario. `caja.php`: `body:has(#tabVenta.active) #btnIrCierre { display: none }` (en la Venta directa el cierre está en Opciones; en Mesas y las demás pestañas el botón sigue). `js/04_estado_catalogo.php` `renderProductos()`: antes de vaciar `#productos` guarda el `scrollTop` de la grilla y de los elementos que la contienen, y lo devuelve después de pintar; antes, cada toque redibujaba la grilla y la ventana volvía al inicio. |
| Recintos: tabla ajustada con estado y destino, y "Vigente" como interruptor (v1.113.2). | Pedido del usuario. `#tablaRecinto` con `tabla-ajustada`; las columnas Estado (Vigente / No vigente) y Destino de impresión ahora se ven. En el modal, `#ckVigente` va dentro de un interruptor a todo el ancho con la explicación "Apagado, el recinto y sus mesas no aparecen en la Caja" (la Caja filtra `recinto.vigente`). Nota: el destino de impresión del recinto se guarda, pero la Caja web no lo usa al imprimir comandas (usa el destino del producto, o el de su familia, y el segundo destino del producto); tampoco aplica la opción "Reemplazar por destino del recinto" de Destinos de impresión. |
| Mesas: tabla ajustada sin Disponible, "Nuevo" como en Compras y nuevo diseño de Cambiar varias mesas; Recintos sin destino de impresión (v1.113.3). | Pedido del usuario. **Recintos:** el campo y la columna Destino de impresión se ocultan (la Caja web no los usa). El select sigue en la página, oculto, para conservar el valor guardado al editar; al crear, el controlador usa el último destino como antes. **Mesas:** `#tablaMesas` con `tabla-ajustada` y la columna Disponible oculta. "Cambiar varias mesas a otro tipo" pasa a botón secundario (blanco con borde verde). En Editar mesa y en Cambiar varias mesas, "Nuevo" tipo es un botón de texto a la derecha de la etiqueta (`.mesa-label-fila`, como en Compras). La ventana Cambiar varias mesas va en dos pasos numerados (1 elegir el tipo, 2 marcar mesas), con las herramientas en dos grupos (Por número / Por tipo actual), tarjetas de mesa más grandes y el contador de marcadas al pie, junto al botón. Mismos ids, misma lógica. |
| Base recién subida: folios sin pasos a mano y búsqueda por saltos (v1.114.0). | Pedido del usuario ("que apenas se suba, los documentos se envíen con folio al SII y sin problemas"). Caso real: la base del POS llegó con la venta 62102 (folio 122249) y el POS siguió emitiendo en el mismo terminal; la web rechazaba la 62112 porque ya era el folio 122259. **1)** `Mdte::ajusteAutomaticoContador`: mientras `ajuste_contador_venta_web.pendiente` siga (y la Caja web no haya emitido), hace solo lo de Configuraciones > Consultar folios con el Acceso facturación guardado: consulta los folios de cada tipo electrónico que la base ya vendió y llama `ajustarContadorVentas`. Una vez por petición; nunca lanza. **2)** `Mcaja::prepararBaseRecienSubida`, antes del primer envío de un número nunca emitido (`emitirDte` y `reenviarDte` con búsqueda): hace el ajuste y, si el número de la venta quedó atrás del contador nuevo, le da uno nuevo (`venta.folio_interno_web`): la primera boleta sale al primer envío. **3)** `emitirBuscandoNumeroLibre` ya no prueba 50 números de uno en uno: primero el ajuste y después 20 intentos que saltan el doble cada vez (1, 2, 4 ... hasta 1.000; cubren unos 11.000 números), tomados con `max(nextval()) FROM generate_series` (reservados para esa venta aunque otra caja venda al mismo tiempo). **4)** `Mdte::baseRecienSubida` (cierra el ajuste si la Caja web ya emitió) y aviso en Configuraciones > Folios electrónicos: el POS del local no debe seguir emitiendo con el mismo terminal. Prueba de recetas actualizada a la regla de v1.113.0 (producir solo con receta). Probado en PostgreSQL 10 con una copia de la base subida y un proveedor de mentira (ver «Pruebas»). |
| Permisos según el rol de la intranet (v1.115.0). | Pedido del usuario. Caso: en `bajonEstacion` el usuario local 2 (CAJA) es CAJERO y el 3 (CLAUDIO) es ADMINISTRACION; un usuario creado en la intranet con rol 2 entraba como cajero, porque el rol salía del usuario local asociado (`id_usuario_cliente` → `usuario.id_rol`) y el rol de la intranet solo marcaba al superusuario. Migración `20261225100000_rol_intranet_web`: `configuracion.rol_intranet_web boolean DEFAULT false`; si la columna se crea en una base que nunca vendió con la Caja web (ninguna venta `CAJA WEB`), queda en true: solo las bases que se cargan desde ahora. `rol_efectivo_web()` (`helpers/permisos_web_helper.php`), llamada en `Login::new_user` y `Login::relogin`: encendida, el `id_rol` de la sesión es el que manda la intranet si existe en la tabla `rol` (mismos números: 1 GERENCIA, 2 ADMINISTRACION, 3 CAJERO, 4 GARZON); apagada, sin rol de la intranet o con uno que no existe en `rol`, el del usuario local, como siempre. Las ventas siguen con el usuario local. Se cambia en Configuraciones > General > Usuarios y permisos; se aplica al volver a entrar. La primera entrada a una base nueva todavía usa el rol local (la migración corre después de entrar). Superusuario (`id_rol_intranet` 1) sin cambios. También: `tests/caja_quitar_uno_navegador.mjs`, `tema_claro_test.mjs` y `stock_bajo_navegador.mjs` esperan a que la página cargue (con PostgreSQL 10 en Docker fallaban por tiempo). |
| Detalle de ventas con su nombre (v1.115.1). | Pedido del usuario. La pantalla `DetalleOperaciones` (menú Consultas > Detalle De Ventas) decía «Detalle De Operaciones» en el título, la ruta, el recuadro, la ventana del detalle y el aviso de carga; ahora dice «Detalle De Ventas» («Detalle De La Venta» en la ventana de una venta), igual que el menú, Privilegios y las exportaciones. Solo textos: el controlador, la dirección y el permiso (`DetalleOperaciones`) no cambian. Código: `views/detalleoperaciones/detalleoperaciones.php` y `js.php`. |
| Detalle de ventas sin «Cambiar» y con la fecha completa (v1.115.2). | Pedido del usuario. **Cambiar forma de pago:** la ventana de una venta ya no muestra el botón «Cambiar» junto a Forma de pago (queda en `if (false)` en `views/detalleoperaciones/detalleoperaciones.php`; la ventana `#ModalCambioFormaDePago` y su código siguen en la página para volver a usarlos). **Fecha cortada:** `reportes.css` arma los filtros en columnas de ~210 px y el rango «17-12-2026 - 17-12-2026» no cabía; la barra lleva `dv-filtros` y, desde 768 px, la columna de la fecha mide 280 px (como Consultas > Facturación, v1.108.3); en pantallas chicas siguen uno bajo otro. Revisado en el navegador con una copia: el campo mide 240 px y el texto necesita 240 px. Siguen cortando el rango (172 px para 188): ConsolidadoVentas, ResumenAnulaciones, ResumenDeCompras, ResumenEntradaBodega, ResumenSalidaBodega y ResumenVentasProductosMes. |
| Mantención más ordenada (v1.116.0). | Pedido del usuario. **Listados centrados:** Familias, Familias insumo, Familias receta, Formas de pago, Documentos tributarios, Impuestos, Provincias, Sub familias, Turnos, Unidad de medida, Agregados, Bodegas, Centro costo, Comunas y Destino de impresión usan `tabla-ajustada` (columnas al ancho de su contenido, el espacio sobrante parejo y todo centrado). Categorías de agregados (tabla propia) centra con `html body .ca-tabla table td`, más específica que `html body table .col-n` de `theme.css`, que alinea a la derecha los números. **Destino de impresión:** sin el botón «Descargar servicio de impresión» (queda en `if (false)`; la ruta `DestinoDeImpresion/descargarAgenteLocal` sigue). **Ventanas:** Tipo de mesa con «Espacio antes del número» y «Vigente» como interruptores (`op-switch`) con su explicación y la vista previa centrada; Productos de una categoría con filtros rotulados (Buscar, Mostrar, Categoría) en una fila, barra de marcar/desmarcar con el contador y la lista como tarjetas (mismos ids para `js.php`); Bodega con el nombre a todo el ancho (antes `col-md-10`); Centro de costo con «Es ingreso» como interruptor que explica ingreso y egreso (mismo `#ckEsIngreso`). Revisado en el navegador con una copia: celdas centradas y sin errores de JavaScript. |
| Ruta de la impresora en cualquier forma, Bodega y Compras (v1.116.0). | Pedido del usuario. **Destino de impresión:** «Ruta para Windows» acepta el nombre solo (`POS80`), `//127.0.0.1/POS80`, `127.0.0.1/POS80` o `\\127.0.0.1\POS80`, con espacios, guiones y pegar (antes `rutas()` solo dejaba letras, números, barras y punto). `Mcola_impresion::normalizarRuta()` la guarda en una sola forma (nombre solo, o `\\equipo\impresora`) en `DestinoDeImpresion::grabarNuevoDestinoDeImpresion` y en `Msucursales::guardarImpresora`; si la ruta se escribió en el campo de la IP y la de Windows está vacía, pasa a su lugar; sin ruta ni IP con puerto, avisa. Al imprimir, la cola y el agente usan el último pedazo (`nombreImpresora`), así que todas las formas sirven. La ventana va en 3 recuadros (Destino con nombre y tamaño de fuente; Impresora con ruta, IP y puerto; Opciones) y las 6 opciones son interruptores (`op-switch`) con su explicación, con los mismos ids. **Documentos tributarios:** sin Formato DTE o sin Folio automático (columnas que no todas las bases tienen), Cód. SII y Requerir cliente usan la fila completa. **Pago electrónico:** ventana de la máquina más angosta, Vigente como interruptor y los datos en dos columnas en un recuadro. **Unidad de medida, mismo diseño en 4 pantallas:** `.campo-unidad` / `.campo-unidad-caja` en `tema-f.css` (v=12), un campo de solo lectura con ícono de balanza, gris mientras no hay insumo. **Entradas y salidas a bodega:** Insumo, Unidad, Stock actual, Cantidad (el mismo `#UmedidaInsumo`); observaciones con contador hasta 1.000 caracteres (`esbodega.observaciones` es varchar(1000); la pantalla cortaba en 250) y el servidor corta en 1.000 en vez de fallar. **Compras:** sin la clase `container` de Bootstrap (1170 px fijos), usa el ancho como las demás pantallas; la unidad deja de ser una etiqueta junto a Cantidad y pasa a su campo al lado del Producto (`#spanUnidadCantidad`, se llena al validar la cabecera como antes). **Traspasos:** el insumo se elige en un combo con buscador (select2) con todos los insumos vigentes y su stock en la bodega de origen (`TraspasoBodega/insumos?todos=1`, `Mtraspaso::buscarInsumos($texto, $bodega, $todos)` con código y grupo), el botón verde abre `recetas/buscadorInsumos`; el combo muestra solo nombre y código, y al lado van la Unidad (una sola vez) y el Stock en origen en un campo que no se edita. Revisado en el navegador con una copia: 28 revisiones (5 formas de ruta, ruta en el campo IP, solo IP y puerto, aviso sin ruta, observación de 1.200 caracteres guardada en 1.000, flujo de Traspasos con el buscador, 7 listados centrados) y sin errores de JavaScript. |
| Compras: cabecera en una línea, unidad siempre y folio corregible (v1.116.1). | Pedido del usuario. **Una línea:** Proveedor, Documento, Folio (más angosto), Fecha y Bodega en una fila (`.compras-cabecera`, desde 992 px). **Unidad:** al elegir el producto se carga siempre (`cargarUnidadMedida`), aunque falten proveedor, documento o folio; antes solo se cargaba después de validar la cabecera y, si el producto se elegía primero, había que volver a elegirlo. Al agregar y al grabar la unidad se limpia. **Folio equivocado:** al validar la compra (al agregar el primer producto) la cabecera se bloquea como antes y aparece **Cambiar** junto a Folio (`cambiarCabeceraCompra`), que la desbloquea sin borrar los productos agregados; no se vuelve a bloquear sola al cambiar un campo (se pueden corregir varios), sino que se vuelve a validar (folio repetido del mismo proveedor) al agregar otro producto o al grabar (`GrabarIngresoDeCompra` valida si `compraValidada` es falso y hay productos). Revisado en el navegador con una copia: 13 revisiones, incluida una compra grabada con el folio corregido (777003) y ninguna con los folios anteriores. |
| Traspasos: lista ordenada y botón Traspasar a la derecha (v1.116.2). | Pedido del usuario. La lista de insumos del traspaso va en un recuadro con las columnas centradas (Insumo, Unidad como etiqueta, Stock en origen, Cantidad en rojo si pasa el stock, Quitar). Debajo, a la derecha, el resumen («2 insumos para traspasar») y el botón **Traspasar** verde y más grande (antes naranjo, chico y a la izquierda). Después de **Agregar** ya no se abre solo el combo de insumos. Revisado en el navegador con una copia: traspaso N° 1 grabado de BODEGA PRINCIPAL a BODEGA NORTE, la lista vuelve a quedar vacía y sin errores de JavaScript. |
| Traspasos: el destino no ofrece la bodega de origen y columnas parejas (v1.116.3). | Pedido del usuario. «Entra a» se arma con la lista de destinos sin la bodega elegida en «Sale de» (`filtrarDestino`, al cargar y al cambiar el origen); si el destino elegido pasa a ser el origen, vuelve a «Elige la bodega de destino». El servidor ya rechazaba origen igual a destino (`Mtraspaso`), eso sigue. La lista de insumos usa `table-layout: fixed` con anchos 34/18/18/18/12 % para que el contenido quede repartido y centrado. Revisado en el navegador con una copia (4 revisiones, sin errores de JavaScript). |
| Reportes: fecha completa, tablas centradas y Cierres de caja sin desplazar (v1.116.4). | Pedido del usuario. **Fecha:** en `reportes.css`, los filtros con rango de fechas (`.rep-panel-filtros:has(.fa-calendar)`, sea `ul.nav` o `div`) tienen la primera columna de 280 px; antes era de 210 px y «01/10/2026 - 31/12/2026» se cortaba (Cierres de caja, Resumen de compras, Consolidado, Ventas por producto, Propinas por garzón, Anulaciones, Ventas totalizadas, Ventas por producto y mes, Entradas y Salidas). Detalle de ventas y Facturación mantienen su grilla propia. Las vistas cargan `reportes.css?v=2`. **Tablas:** Ventas por producto, Ventas totalizadas, Entradas, Salidas y Cierres usan `tabla-ajustada` (columnas a su medida y centradas); los totales del pie también se centran (`tablas-responsivas.css?v=6`). **Cierres de caja:** clase `cc-compacta` (letra 12 px, títulos de 11 px que bajan de línea, menos relleno) para que sus 19 columnas quepan sin la barra de desplazamiento a 1440 px; en pantallas más chicas la tabla sigue pudiendo desplazarse. Revisado en el navegador con una copia: las 10 pantallas con la fecha completa, tablas centradas y sin desplazamiento, sin errores de JavaScript. |
| Menú con grupos Recetas y Compras (v1.117.0). | Pedido del usuario («juntar lo que tiene relación»). En el menú lateral (`menuTop.php`), Recetas, Subrecetas y Producción pasan a un grupo desplegable **Recetas** (se ve si el usuario tiene Recetas o Insumos; cada enlace mantiene su permiso: Recetas/Subrecetas con `Recetas`, Producción con `Insumos`), y Compras y Proveedor a un grupo **Compras** (enlace «Proveedores»; cada uno con su permiso). Mismo diseño que el grupo Mesas: al entrar a una de esas pantallas el grupo queda abierto. Las direcciones y los permisos no cambian. Revisado en el navegador con una copia (11 revisiones, sin errores de JavaScript). |
| Limpieza de archivos sin uso (v1.117.1). | Pedido del usuario. Se revisaron todos los archivos del repositorio (modelos, vistas, controladores, librerías, ayudantes y `assets`) buscando quién los carga, sin contar comentarios, `docs/` ni `tests/`. Solo sobraba `assets/plugins/bootsnav/css/animate.css` (el sistema carga `animate.min.css`) y se quitó. Se conservan: `DteCli` y `KdsCli` (tareas de cron, sin enlaces a propósito), las fuentes de `fpdf/font` (FPDF las carga al armar los PDF), `backups/`, `uploads/`, `application/cache/`, `docs/`, `tests/`, `docker/` e `instaladores/` (agente de impresión; el botón de descarga está oculto, pero la ruta sigue). Fuera de git, en el equipo de desarrollo, se borraron los archivos de ayuda de FPDF y los registros diarios viejos de `application/logs`. |
| Configuraciones ordenada y SQL de las migraciones con error (v1.118.0). | Pedido del usuario. **General:** tres secciones con título (Caja y ventas; Mesas, cocina y garzones; Cierre, claves y usuarios), en filas de tres tarjetas. Solo se movieron las tarjetas: campos y nombres iguales. **Delivery** e **Informes por correo** quedan ocultos (`<div class="cfg-oculto" hidden>`), no borrados: siguen en el formulario, así Grabar guarda lo que ya tenían (losAcacios usa los informes). Para que vuelvan, quitar `hidden`. **Valores por defecto:** Ventas, Compras e Inventario a todo el ancho; los campos de Ventas en columnas (`.cfg-campos`). **Sucursales:** «Acceso de usuarios» pasa a un aviso arriba; Sucursales, Impresoras, Recintos y Bodegas lado a lado, y Bodegas equivalentes al final. **Facturación:** de a pares (Facturación electrónica y su Acceso; Datos del SII e Impresión de documentos), después Folios y las Direcciones del POS. Las casillas de opciones (`.cfg-fila`) se ven como interruptores, siguen siendo checkbox. **Migraciones:** nuevo apartado «Migraciones con error» (`con_error` en `MigracionesResto::resumenBase`: las que tienen error en su último intento). «Ver SQL» (`Configuraciones/sqlMigracion`, solo DATAMAULE) llama a `MigracionesResto::sqlDe`, que corre el `up()` en una conexión aparte (`libraries/MigracionSqlDb.php`, extiende el driver de PostgreSQL) dentro de una transacción que termina en ROLLBACK. Anota cada sentencia que no es lectura y marca la que da error. No ejecuta BEGIN/COMMIT ni `trans_*()` de la migración. Las sentencias CONCURRENTLY se anotan sin ejecutar. Usa lock_timeout de 3 s y statement_timeout de 20 s. Se ejecuta de verdad y luego se deshace, porque las migraciones revisan en el catálogo cada paso (Regla 7): con solo lectura, el SQL quedaba cortado. El SQL se copia con un botón. Después de ejecutarlo a mano, Reaplicar la anota como aplicada. Revisado con una copia: 4 migraciones (simple, 116 sentencias, CONCURRENTLY y con `trans_begin`) dan su SQL completo en menos de 0,4 s sin cambiar la base (versión, columnas, datos, índices ni funciones). Además se revisó la lista con error, Ver SQL y Reaplicar; Grabar sin cambios deja la configuración igual y un interruptor se guarda. |
| Migraciones: las de otra versión aparte y los intentos ya resueltos (v1.118.1). | Pedido del usuario («no me deja ver el SQL»). Una migración con error cuyo archivo no está en `application/migrations/` (por ejemplo `20261123160000_delivery_rendiciones.php`, de la rama `feature/modulo-delivery`, probada sobre la base el 24-11) no tiene SQL que armar: `pintarErrores` la muestra aparte, en gris, con la etiqueta «no es de esta versión» y su explicación, y ya no cuenta en «Migraciones con error». En el historial, un intento fallido seguido de uno aplicado de la misma migración dice «falló, luego se aplicó», y su Detalle indica cuándo y cómo se aplicó. Solo cambia la pantalla (`views/configuraciones/js.php`). |
| Compras con valores netos o con IVA (v1.119.0). | Pedido del usuario. Migración `20261226100000_compra_valores_neto_web`: `configuracion.compra_valores_neto_web integer DEFAULT 0` (0 = Con IVA, como siempre; 1 = Netos). Se elige en Configuraciones > Valores por defecto > Compras, «Valores de la compra» (`numeric_fields`; otro valor queda en 0), y en cada compra con el selector **Con IVA / Netos (sin IVA)** del Detalle de productos. Con Netos, las etiquetas pasan a Neto unitario / Total neto y un aviso dice el % de impuestos del insumo (`Insumos/ObtenerDatosInsumos` trae `pct_impuestos` = IVA + impuesto adicional, y la unidad). Cada línea recuerda con qué se ingresó (`data-valores`); la grilla muestra Valor/Un con su etiqueta, Total neto y Total con IVA, y el pie Neto, Impuestos y Total. `Compras::grabarCompraCompleta` recibe `valores=neto` con `neto_unitario`/`neto_total`, aplica la misma regla del total de la factura y lo pasa a valor con IVA con `Mcompra::impuestosInsumo` (× (1 + %/100), a 2 decimales): **la compra se sigue grabando con IVA** (`detalle_compra.bruto_*`, `compra.total`), así el stock, el costo promedio, el POS y los reportes no cambian. El IVA se calcula línea a línea; la factura lo calcula sobre el total, así que puede haber una diferencia de $1 por redondeo. Pruebas: `tests/compras_neto_test.php` (15: opción guardada, impuestos 29 %, compra con líneas netas y con IVA, total y stock) y `tests/compras_neto_navegador.mjs` (12: selector, aviso, grilla y pie). |
| Stock de Insumos: filtro Todos / Solo con stock / Solo negativos (v1.120.0). | Pedido del usuario. En Consultas > Stock de Insumos, nuevo filtro **Stock** (`#cboFiltroStock`) junto a Bodegas y Familias; viene en «Todos», como antes. `InsumosPorBodega/inventarioPorBodega` recibe `filtro_stock` (`con` o `negativo`; otro valor = todos) y `MinsumosPorBodega::inventarioPorBodega` agrega `HAVING` sobre el saldo que se ve (`trunc(round(sum(saldo), 9), 3)`: un -0,0001 se ve 0 y no cuenta como negativo). Con todas las bodegas se filtra por el stock total del insumo; con una bodega, por el de esa bodega. Los insumos en 0 solo salen en «Todos». El título del PDF y del Excel lleva el filtro, y una tabla vacía dice por qué. Prueba: `tests/stock_filtro_navegador.mjs` (10: tres insumos ficticios con 5, -2,5 y 0; cada opción; una bodega; lista vacía). |
| Cierre: qué contar y reimprimir el cierre (v1.121.0). | Pedido del usuario tras revisar el cierre 1656 de un cliente (−$50.750 «falta dinero»: $17.600 de transferencias cobradas como efectivo y, muy probablemente, los retiros de $51.200 restados otra vez por la cajera al escribir el efectivo). **Caja > Cierre:** bajo «Efectivo contado» un aviso (`#cierreAvisoContar`) dice que se cuente lo que hay ahora en la gaveta, con el fondo (monto del turno), y que no se resten los retiros porque el sistema ya los descontó; si hubo retiros, dice cuánto (`resumen.egresos`, que el cajero ya veía en el resumen). La confirmación «¿Cerrar la caja?» repite el efectivo contado y los retiros. Sigue siendo **cierre ciego**: no se muestra lo esperado. **Consultas > Cierres de caja:** la columna «Cierre» (antes «PDF CIERRE») trae los botones **PDF** y **Ticket** con `responsivePriority: 1` (antes quedaba escondida en el «+» de la fila cuando no cabían las 19 columnas). Ticket abre `CierresDeCaja/cierreTicket/{id}?imprimir=1`, el mismo ticket de la Caja (`views/caja/cierre_ticket.php`) con el cuadro de impresión; solo cajas cerradas que el usuario puede ver (`cajasPermitidas`, como el PDF; papel del equipo o de Configuraciones). Prueba: `tests/cierre_reimprimir_navegador.mjs` (13: aviso con fondo y retiros, confirmación, PDF y Ticket a 1400 y 1100 px, ticket y 404). |
| Caja > Opciones > Mercadería (v1.122.0). | Pedido del usuario: que el cajero ingrese la mercadería cuando llega para que no se descuadre el stock, fácil de usar, que sume lo que llegó y con comprobante. **Pantalla:** cuadro «Mercadería» en Opciones (y en las opciones del modo solo mesas) que abre `#modalMercaderia` (`views/caja/js/19_ingreso_mercaderia.php`): bodega (la de Control de cajas, si no la de venta de la sucursal o la de Configuraciones; solo las permitidas por `bodega_filtro_sql`), buscador por nombre sin tildes ni mayúsculas o código de barras exacto (`insumo.cbarra`), Enter agrega y deja el cursor en «Llegó»; la cantidad se lee en formato chileno (1,5 = uno y medio; 1.500 = mil quinientos) y «Queda» muestra el stock nuevo; nota opcional (proveedor, factura). Grabar pregunta, graba y ofrece imprimir el comprobante; «Ingresos de este turno» lo reimprime. Sin respuesta del servidor avisa que se revise la lista antes de repetir. **Servidor:** `Caja/ingresoMercaderia`, `grabarIngresoMercaderia`, `imprimirIngresoMercaderia` e `ingresoMercaderiaTicket/{id}`; lógica en `models/Mingreso_mercaderia.php`. Se graba como **entrada de bodega** (esbodega + detalle_esbodega + stock_insumo) con `movimiento_bodega_grabar` (todo o nada, kardex `entrada_bodega`, costo promedio), observación «Ingreso de mercadería - Caja N° X. nota». Comprobante: `Ticket_impresion::ingresoMercaderia` a la impresora de la caja (agente local o servidor) o la vista `caja/ingreso_mercaderia_ticket.php`; el cajero solo ve los de su caja abierta, gerencia todos; las entradas hechas en Bodega no salen aquí. **Migración 20261227100000:** `configuracion.caja_ingreso_mercaderia_web` (boolean, true; Configuraciones > Inventario > «Ingreso de mercadería en la Caja»; apagada, el cuadro no sale y el servidor responde 403) y `esbodega.id_caja_web` (caja del ingreso; NULL = Bodega). Pruebas: `tests/ingreso_mercaderia_test.php` (29) y `tests/ingreso_mercaderia_navegador.mjs` (15). |
| Cierres de caja: Ticket directo a la impresora (v1.122.1). | Pedido del usuario: «al presionar Ticket la impresión no la arroja automáticamente». El botón Ticket de Consultas > Cierres de caja ya no abre el cuadro de impresión: pide `CierresDeCaja/imprimirCierre` (POST id_caja; mismos permisos que el PDF, solo cajas cerradas; 404 si no existe, 409 si está abierta), que devuelve `{local, destino, operaciones}` con `Ticket_impresion::cierre` para la impresora del cierre (`Mcaja::destinoCierre`), y la pantalla lo manda al agente de impresión del equipo (`views/caja/impresionLocal.php`, cargado ahora también en Cierres de caja), igual que al cerrar en la Caja: como imagen del ticket (`cierreTicket`) si «diseño de la página» está activo y, si la imagen falla, en texto. Sin impresora configurada, o si el agente o la impresora no responden, avisa y abre el cuadro de impresión del navegador en un marco escondido (sin ventana emergente). Doble clic: una sola impresión. Prueba: `tests/cierre_reimprimir_navegador.mjs` (17). |
| Mercadería: buscador desplegable, diseño ordenado y comprobante con diseño (v1.122.2). | Pedido del usuario: «añade el buscador en el select y también el recuadro de búsqueda rápida; corrige el diseño, el centrado y la unidad de medida; y el diseño de la impresión». **Buscador:** el campo Insumo funciona como lista desplegable con buscador (`#mercCombo`): el botón ▾ (o un clic en el campo, o flecha abajo) muestra todos los insumos (hasta 300; al escribir se encuentra cualquiera) con su código y stock, y marca con ✓ los ya anotados; escribir filtra por nombre o código. **Tabla:** columnas de ancho fijo (`colgroup`, `table-layout: fixed`) con títulos alineados a sus valores (Stock y Queda a la derecha, Llegó centrado); la cantidad y su unidad en una sola caja (`.merc-cant-caja`); unidades abreviadas (KILOGRAMO = kg, GRAMO = g, LITRO = L, MILILITRO = ml, UNIDAD = un; `mercUnidadCorta` y `Mingreso_mercaderia::unidadCorta`, el nombre completo en el título). **Comprobante:** con «diseño de la página» se imprime como imagen de `ingresoMercaderiaTicket` (igual que el cierre: `prepararImagen` / `imprimirComoImagen`); la página y el texto (`Ticket_impresion::ingresoMercaderia`) tienen el orden del cierre: empresa (nombre, razón social, RUT, dirección), recuadro con título y N°, Fecha / Bodega / Recibe / Caja, nota, «INSUMOS RECIBIDOS» con Llegó y Stock queda por insumo, total y firma; revisado en 80 mm (40 columnas) y 58 mm (28). Pruebas: `tests/ingreso_mercaderia_test.php` (28) y `tests/ingreso_mercaderia_navegador.mjs` (20, con la lista ▾ y la alineación). |
| Mercadería: combo con buscador y botón verde de Recetas (v1.122.3). | Pedido del usuario: «me refería a ese buscador en el select y el botón, para buscar insumos más rápido» (foto de Recetas > Agregar insumo). La lista ▾ de v1.122.2 se reemplaza por lo mismo que Recetas y Traspaso de bodega: `#mercInsumo` con select2 (busca por nombre o código mientras se escribe; cada opción muestra el código y el stock en la bodega; el lector de códigos escribe y Enter elige) y el botón verde `#mercBtnBuscar` que abre «Buscar insumo» (`recetas/buscadorInsumos.php`, cargado ahora también en la Caja sin costos), con tarjetas, familias y buscador. Al elegir, el insumo pasa a la tabla y el cursor a «Llegó»; Enter en «Llegó» abre el combo para el siguiente. Las opciones llevan los atributos que lee el buscador (nombreInsumo, cbarra, grupo, umedida); `Mingreso_mercaderia` agrega la familia (`grupo_insumo`). Al cerrar «Buscar insumo» se devuelve `modal-open` al body para que la ventana de Mercadería siga desplazándose. Prueba: `tests/ingreso_mercaderia_navegador.mjs` (22). |

Ejemplo con la tasa del 19 % y sin impuestos adicionales. Una línea afecta de $1.190 brutos se desglosa en $1.000 netos y $190 de IVA. Una línea exenta de $1.190 conserva su monto exento.

[Edición de productos](../application/controllers/Productos.php) · [Borrado de imagen](../application/controllers/ImagenProducto.php) · [Reglas de venta, IVA y stock](../application/models/Mcaja.php)

## 10. Instalación y despliegue en producción

1. **Prepara el servidor.** Publica la versión aprobada con Apache o Nginx y PHP. Configura TLS y la URL base HTTPS. Si hay proxy, garantiza que la aplicación reciba el protocolo real desde el proxy. Habilita las extensiones que usa el sitio.
2. **Configura rutas y archivos.** En Apache habilita las reglas de `.htaccess` y adapta el ejemplo a la ruta real del sitio. En Nginx incluye las reglas del repositorio dentro del bloque `server` y configura PHP-FPM para que llegue a `index.php` el segmento `Controlador/método`. Verifica acceso a recursos estáticos y protección de configuración, código, copias, scripts e instaladores.
3. **Configura el entorno en el servidor.** Usa `RESTO_CONEXION=1`, `CI_ENV=production` y los secretos del VPS. Mantén los archivos locales ya instalados. Verifica escritura para el usuario del proceso PHP en sesiones, `application/cache/`, `application/logs/`, `uploads/` y `backups/` según las funciones habilitadas.
4. **Respalda y actualiza el esquema.** Ejecuta los comandos desde la raíz usando el entorno de producción. En los ejemplos, `SERVIDOR` es una clave lógica de `DbManager` y `BASE` es el nombre de una base autorizada. `estado` muestra lo pendiente. `esquema` aplica migraciones y cambia la base.

   ```bash
   php index.php respaldo base SERVIDOR BASE
   php index.php despliegue estado SERVIDOR BASE
   php index.php despliegue esquema SERVIDOR BASE
   php index.php despliegue estado SERVIDOR BASE
   ```

5. **Comprueba el despliegue.** Verifica login, empresa y permisos con las cuentas previstas. Comprueba catálogo, caja, consultas, descarga de un PDF de prueba y estado de las integraciones. Comprueba que los avisos de esquema y los errores estén en el log correspondiente. Mantén una copia verificable antes de aplicar cambios de base.

Sin argumentos, los comandos de migración recorren las empresas conocidas por el diccionario local del servidor. Una base nueva en ese servidor puede requerir los dos argumentos explícitos. La consola necesita las mismas variables de conexión que la web. Si solo existen como configuración del servidor HTTP, proporciónalas también al proceso CLI.

Las copias usan el formato custom de PostgreSQL. Antes de depender de un respaldo para recuperación, prueba su restauración en una base aparte y revisa acceso, esquema y datos. Las migraciones de DataRestoWeb se aplican hacia delante. Si se necesita revertir una actualización, considera juntos la versión de código, el estado de las migraciones y el respaldo.

[Reglas Apache](../docker/apache-seguridad.conf) · [Reglas Nginx](../docker/nginx-seguridad.conf) · [Despliegue por consola](../application/controllers/Despliegue.php) · [Respaldos](../application/libraries/Respaldo_bd.php)

## 11. Decisiones técnicas y sus motivos

| Decisión en el código | Motivo |
| --- | --- |
| Contexto de empresa para seleccionar la conexión | Mantiene las operaciones y las consultas en la base que la intranet autorizó para esa sesión. |
| Nombre `<rut>_s<sucursal>` solo para la base propia de una sucursal (v1.96.0) | Un cliente con dos bases y el mismo RUT no se pisa en el diccionario de conexiones. Los clientes de una sola base no cambian de nombre, por lo que sus agentes de impresión y equipos de garzones siguen funcionando sin volver a configurarse. |
| Reutilizar el esquema del POS y detectar columnas opcionales | Conserva la compatibilidad con bases existentes mientras las empresas se actualizan en momentos distintos. |
| Migraciones por empresa con versión y bloqueo propios | Evita mezclar el historial de DataRestoWeb con el del POS. Reduce la posibilidad de aplicar el mismo cambio en paralelo. |
| Validar permisos en el servidor y reutilizar la misma regla para el menú | Un módulo oculto en pantalla debe quedar protegido también cuando se solicita su ruta directamente. |
| Reconstruir precios, totales y documentos en el servidor | Usa la lista, impuestos y estado de Caja vigentes al registrar la venta. La prueba de totales compara el cálculo del navegador y del servidor. |
| Usar transacciones, bloqueos de caja y tokens de venta | Evita que una escritura incompleta o un reintento de cobro deje movimientos duplicados o inconsistentes. |
| Emitir el DTE después de confirmar la venta | Conserva la venta registrada si la integración externa falla y deja visible el estado de emisión. |
| Separar los caminos de impresión | Permite imprimir desde la estación de Caja, una cola de equipo o un destino configurado según la instalación. |
| Desactivar productos en Carta mediante vigencia | Permite retirar un producto de la venta conservando su ficha y referencias históricas. |

## 12. Pruebas del sistema

### Ejecutar las pruebas

1. **Ejecuta el cálculo de totales.** Esta prueba funciona sin servidor web ni base. Con Node.js instalado compara el cálculo PHP y JavaScript.

   ```bash
   php tests/totales_test.php
   ```

2. **Inicia la web de desarrollo y apunta a la copia de PostgreSQL.** El flujo de pruebas usa `login/dev`. Confirma que la copia tenga datos compatibles, usuarios vigentes y la configuración que pide la prueba. Las pruebas de navegador necesitan Node.js y Chromium. Si Chromium está en una ruta distinta, configura `NAVEGADOR`.

3. **Ejecuta la batería base o una prueba puntual.** La batería base omite las pruebas marcadas con `COPIA`, pero `respaldo_test.php` puede generar un respaldo y guardar imágenes. Ejecuta esta batería en el ambiente local de pruebas.

   ```bash
   php tests/todas.php http://localhost:8001/index.php
   php tests/caja_js_test.php http://localhost:8001/index.php
   node tests/navegador_test.mjs http://localhost:8001/index.php
   ```

4. **Ejecuta las pruebas que escriben únicamente en la copia.** Confirma la URL y la base antes de añadir el argumento `COPIA`.

   ```bash
   php tests/todas.php http://localhost:8001/index.php COPIA
   ```

5. **Forma recomendada: la batería completa con un solo comando (v1.97.1).** `tests/bateria_copia.sh` copia `DataRestoWeb` (o la base que indiques con `--base`), le carga los datos ficticios de `tests/caja_control_prueba.sql`, levanta la web y una intranet simulada en puertos libres, aplica las migraciones y corre `todas.php ... COPIA`. Al final borra la copia, detiene lo que levantó y deja `application/cache/conexiones_tenant.php` como estaba. Con `--pg10` hace lo mismo en un PostgreSQL 10 de Docker, como el servidor.

   ```bash
   bash tests/bateria_copia.sh
   bash tests/bateria_copia.sh --pg10
   ```

   **Solo algunas pruebas (v1.98.0).** `--solo` corre únicamente las pruebas indicadas de `todas.php` sobre la copia con sus datos (variable `PRUEBA_SOLO`), por ejemplo `bash tests/bateria_copia.sh --solo decimales_test.mjs,kardex_test.php`.

   **Con las pruebas de sucursales en el mismo comando (v1.97.2).** `--sucursales` agrega, después de la batería, las pruebas de una base con dos sucursales (`tests/una_base/ejecutar.py`) y de dos bases con el mismo RUT (`tests/dos_bases/ejecutar.py`). Usan el respaldo `~/Escritorio/respaldos_bd/DataRestoWeb_antes_de_vaciar_20261210_1537.dump` (o el que indiques con `--respaldo`, o con la variable `RESTO_RESPALDO_SUCURSALES`), porque necesitan usuario 1, producto 6, receta 1 e insumo 1. Crean su propio PostgreSQL 16 y su intranet ficticia, y el script borra sus carpetas `/tmp/resto-*` al terminar. Al final dice «RESULTADO: todo pasó» o «RESULTADO: hubo fallas». `--solo-sucursales` corre solo esa parte.

   ```bash
   bash tests/bateria_copia.sh --sucursales
   bash tests/bateria_copia.sh --pg10 --sucursales
   bash tests/bateria_copia.sh --solo-sucursales --respaldo /ruta/al/respaldo.dump
   ```

   Los datos ficticios son 6 productos simples con precio, 2 agregados, el menú MENU BATERIA, una receta con su insumo y stock, el usuario 2 como cocinero, un agente de impresión «conectado» y la clave de administración `clave-bateria`. Las pruebas que anulan reciben esa clave con `PRUEBA_CLAVE_ADMIN` mediante `autorizacion_admin()` de `tests/lib_pruebas.php`. Antes de cada prueba que busca una mesa libre, `todas.php` corre `liberar_mesas.php`, que deja al menos dos libres. `tests/intranet_rechaza.php` solo responde cuando lo levanta el script, y así la prueba de la app nunca llama a la intranet real.

| Grupo | Cobertura |
| --- | --- |
| `totales_test.php` | Totales de Caja, IVA, ILA, descuentos, redondeo y comparación PHP/JS. |
| `humo_test.php`, `consultas_sesion_test.php` | Carga de pantallas y consultas, estado HTTP y expiración de sesión. |
| `caja_js_test.php`, `navegador_test.mjs` | Sintaxis de JavaScript generado y carga real en Chromium. |
| `decimales_test.mjs` (v1.98.0) | Carga en la copia un insumo ficticio con stock 12,3456789 y costos con muchos decimales, abre cada pantalla (y Stock por bodega, su detalle y el Kardex) en Chromium y falla si se ve un número con más de 3 decimales o el stock redondeado (12,346 en vez de 12,345). Lo común del navegador está en `tests/lib_navegador.mjs`. |
| `stock_bajo_navegador.mjs` (v1.102.0) | Carga en la copia 7 insumos ficticios bajo su mínimo (3 sin stock), abre una caja y la Caja en Chromium y revisa que el aviso quede en una línea con los totales, que «Ver detalle» muestre una tarjeta por insumo con los agotados primero y lo que queda, y que se recuerde abierto. `PRUEBA_CAPTURAS=/carpeta` guarda capturas. |
| Capturas del manual (v1.103.0) | Con `MANUAL_CAPTURAS=/carpeta`, `tests/dos_bases/ejecutar.py`, `tests/una_base/ejecutar.py` y `bash tests/bateria_copia.sh --solo stock_bajo_navegador.mjs` guardan las capturas del manual (Cambiar empresa, Cambiar sucursal y aviso de stock bajo) con recuadros numerados y nombres de demostración (`tests/lib_capturas_manual.mjs`). Sin la variable, las pruebas no cambian. |
| `subrecetas_vinculadas_test.php` y `subrecetas_navegador.mjs` (v1.104.0) | Con PRUEBA_PSQL, en una copia: la casilla, la receta con la subreceta en una línea, la actualización de 2 recetas al cambiar la subreceta (insumos y costos), la comanda enviada que devuelve lo descontado, la venta con la subreceta nueva, apagar la casilla (las recetas se quedan con sus insumos) y que una subreceta sin la casilla no entre como línea. En el navegador: la casilla y su aviso, la columna «Se actualiza sola», la línea única con porciones y «Ver insumos», sumar porciones y grabar. Con `MANUAL_CAPTURAS` saca las capturas del manual. |
| `venta_caja_test.php`, `privilegios_test.php`, `anular_varias_test.php` | Venta, anulaciones, turnos y acceso por rol sobre base de pruebas. |
| `stock_bajo_test.php`, `recetas_unidades_test.php`, `unidades_volumen_test.php`, `receta_produccion_test.php` | Alerta de stock, conversiones de peso y volumen, recetas y producción. |
| `doble_comanda_test.php`, `agregados_mesa_test.php`, `agregados_extras_categorias_test.php`, `promos_test.php`, `promo_sushi_opciones_test.php`, `cocina_reservas_test.php` | Comandas, agregados, promociones, cocina y reservas. |
| `respaldo_test.php` | Retención, respaldo y descarga, además de imágenes de productos. |
| `conexion_sucursal_test.php` | Mismo RUT con una base por sucursal: nombre de cada base en el diccionario, sucursales «en otra base» y a qué base entra Cambiar empresa (sin web ni base). |
| `una_base/ejecutar.py` (o `bateria_copia.sh --sucursales`) | Un RUT y dos sucursales en una base: intranet ficticia, usuarios restringidos, gerencia local, soporte DATAMAULE, cajas, mesas, ventas, stock, equivalentes, compras, movimientos, esperas, reportes y cierres; navegador real. Crea su PostgreSQL y sus copias. |

### Verificación funcional de las reglas

| Caso | Resultado esperado en la versión revisada |
| --- | --- |
| Dar de baja un producto en Carta | La ficha conserva historial y Caja deja de permitir su venta al quedar no vigente. |
| Usar una cuenta con solo Caja habilitada | Puede operar Caja. La edición de Carta y la administración devuelven acceso denegado. Comprueba aparte las autorizaciones por acción que tenga configuradas ese local. |
| Intentar vender con stock insuficiente | Un producto con «Venta según stock» activada y una receta que requiere más insumo que el disponible se rechaza en el momento validado por Caja. |
| Registrar una venta con comprobante interno | Devuelve un ID y folio. El comprobante se puede abrir con el permiso y contexto correctos. Para electrónicos, comprueba por separado el estado de emisión. |
| Cobrar una línea afecta de $1.190 con IVA del 19 % | El comprobante muestra $1.000 netos y $190 de IVA. Una línea exenta queda fuera de ese cálculo. |

**Verificación realizada para esta edición.** Pasaron `php tests/totales_test.php` con 2.000 casos y `docker compose config -q`. La batería de integración requiere una instancia y una base de pruebas y queda documentada para ejecutarla en ese entorno.

[Pruebas del sistema](../tests/) · [Ejecutor](../tests/todas.php)
