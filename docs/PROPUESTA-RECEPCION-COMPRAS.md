# Propuesta: Recepción de compras (pre compra)

Estado: **propuesta, sin código**. Conversada el 18-12-2026 (versión del sistema 1.120.0). Faltan las respuestas del
usuario a las 5 decisiones de abajo y el rol de los trabajadores que reciben mercadería. Es el punto 1 de
`application/config/cambios.md`.

## Problema

En muchos locales el que ingresa las compras es el administrador. Cuando no está, los trabajadores reciben la
mercadería pero la compra no se ingresa, y el papel de la factura se puede perder.

## Flujo propuesto

### Paso 1. El trabajador recibe (celular o computador)

1. Entra a **Compras > Recepción de compras** (módulo nuevo, solo con ese permiso).
2. Anota proveedor, tipo de documento, **folio**, fecha del documento, **total de la factura** (un solo número),
   **productos recibidos y cantidades** (insumos de la lista), **fotos** de la factura (cámara del celular; varias, por
   si son varias hojas o viene una guía) y una observación opcional ("llegó una caja rota").
3. **Registrar recepción**: queda **pendiente**, con quién la recibió y a qué hora (automático).
4. Si el folio ya existe en una compra u otra recepción del mismo proveedor, avisa (como Compras).

### Paso 2. El administrador revisa

1. Aviso de recepciones pendientes en el menú Compras y en la pantalla de Compras.
2. Abre la recepción: datos, fotos en grande y quién la recibió.
3. **Pasar a compra**: Compras se abre llena (proveedor, folio, fecha, productos y cantidades); el administrador pone
   los precios (con IVA o netos, v1.119.0), compara con el total de la factura y graba. **Recién ahí sube el stock**; la
   recepción queda **aprobada** y unida a la compra.
   **Rechazar**: con motivo.

### Paso 3. Respaldo

En Consultas > Resumen de compras, cada compra que vino de una recepción tiene **Ver factura** (fotos y quién recibió).

## Decisiones (con la recomendación)

| # | Decisión | Opciones | Recomendación |
|---|---|---|---|
| 1 | ¿Cuándo sube el stock? | A) al aprobar · B) al recibir | **A**: no hay que corregir stock si el trabajador se equivocó y el costo se calcula una vez con los precios reales. Contra: mientras esté pendiente, el stock se ve más bajo. |
| 2 | ¿El trabajador anota precios? | Solo el total · total y precio por producto | **Solo el total** (lo pedido). Los precios los pone el administrador. |
| 3 | ¿Quién aprueba? | Quien tenga Compras · solo Gerencia | **Quien tenga Compras**. |
| 4 | ¿El trabajador puede corregir? | Sí, mientras esté pendiente · no | **Sí, mientras esté pendiente** (editar o anular). |
| 5 | ¿Foto también en compras normales? | Sí · solo recepciones | **Sí**: toda compra puede tener su respaldo. |

Caso abierto: un producto que no existe como insumo. Recomendación: el trabajador lo anota en la observación y el
administrador crea el insumo al pasarlo a compra.

## Por dentro (resumen técnico)

- Tablas nuevas `_web` (el POS no las toca), con migración: la recepción (documento, total, estado, quién recibió y
  cuándo, quién revisó, motivo, `id_compra`), sus productos (insumo, cantidad) y sus fotos.
- Estados: pendiente → aprobada / rechazada / anulada.
- Fotos en webp (como `ImagenProducto`), en una **carpeta privada** servida por un controlador con permiso; hasta ~5.
- Permiso: módulo nuevo en el catálogo de `helpers/permisos_web_helper.php`, asignable por rol en Privilegios.
- Multisucursal: la recepción queda en la sucursal y la bodega de quien la registra.
- Pantalla pensada primero para celular.

## Etapas

1. **v1.121.0**: Recepción de compras con fotos y listado de pendientes (ver y rechazar).
2. **v1.122.0**: Pasar a compra (Compras se abre llena) y aviso de pendientes.
3. **v1.123.0**: Ver factura en Resumen de compras y foto en las compras normales (si se aprueba la decisión 5).

Cada etapa se prueba en una copia de la base.
