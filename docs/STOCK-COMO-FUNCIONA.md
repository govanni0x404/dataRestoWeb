# Cómo funciona el stock en DataRestoWeb

Explicación del manejo de stock, sacada del código del sistema (versión 1.102.0): el modelo de la Caja (`application/models/Mcaja.php`), el Kardex (`Mkardex.php` y la migración `20261130170000_kardex_insumo_web.php`), Traspasos (`Mtraspaso.php`), Producción e Inventario.

## Índice

1. [Lo básico: el stock es de los insumos](#1-lo-básico-el-stock-es-de-los-insumos-no-de-los-productos)
2. [Cuánto descuenta una venta](#2-cómo-se-calcula-cuánto-descuenta-una-venta)
3. [Cuándo se descuenta](#3-cuándo-se-descuenta)
4. [De qué bodega sale](#4-de-qué-bodega-sale)
5. [Todo lo que mueve el stock](#5-todo-lo-que-mueve-el-stock)
6. [El Kardex](#6-el-kardex-el-registro-de-cada-movimiento)
7. [Avisos y límites](#7-avisos-y-límites)
8. [Decimales](#8-los-decimales)
9. [Resumen](#resumen-en-una-frase)

## 1. Lo básico: el stock es de los insumos, no de los productos

- Un **producto** de la carta (por ejemplo, un «Completo italiano») **no tiene stock propio**.
- El stock lo tienen los **insumos**: pan, vienesa, palta, tomate, mayonesa…
- El producto se une a sus insumos con una **receta**, que dice cuánto lleva de cada uno.
- El stock se guarda **por insumo y por bodega**, en la tabla `stock_insumo`. Cada bodega anota cuánto **entró** (`cantidad_entrada`), cuánto **salió** (`cantidad_salida`) y el **saldo**:

  > saldo = entradas − salidas

  Por eso el mismo insumo puede tener 10 en la Bodega Cocina y 3 en la Bodega Barra.

## 2. Cómo se calcula cuánto descuenta una venta

Cuando vendes un producto, el sistema lee su receta y calcula lo que gasta de cada insumo con tres datos:

1. **Cantidad en la receta**: por ejemplo, 50 gramos de palta.
2. **Unidades**: el insumo se compra en una unidad (kilogramo) y la receta usa otra (gramos). El sistema convierte: 50 gramos = 0,05 kilogramo.
3. **Rendimiento**: si la receta es para 4 porciones, a cada porción le toca la cuarta parte.

La fórmula, por unidad vendida, es:

> consumo = (unidad de inventario ÷ unidad de receta) × cantidad en la receta ÷ rendimiento

**Ejemplo:** vendes 2 completos y cada uno lleva 50 g de palta. Salen **0,1 kilogramo** de palta de la bodega.

**También descuentan:**

- los **agregados** que tienen receta (por ejemplo, «agregado de palta»);
- las partes de un **menú o combo**, cada una con su propia receta.

**Subrecetas (v1.104.0).** Una subreceta (por ejemplo, una salsa) se puede usar de dos formas:

- **Copiada** (como siempre): la receta copia sus insumos y queda independiente.
- **Que se actualiza sola** (casilla «Actualizar las recetas que la usan»): la receta la muestra como una sola línea en porciones, pero por detrás guarda sus insumos con la cantidad de esas porciones (cantidad de la subreceta × porciones ÷ lo que rinde). La venta descuenta esos insumos igual que cualquier otro. Al guardar un cambio en la subreceta, esas cantidades se recalculan en todas las recetas que la usan. Las comandas ya enviadas no cambian: al anularlas se devuelve lo que realmente se descontó.

## 3. Cuándo se descuenta

| Situación | Cuándo sale el stock |
|---|---|
| **Venta directa** en la Caja | Al **cobrar** |
| **Mesa** (comanda) | Al **enviar la comanda** a cocina, no al cobrar |
| **Cobrar la mesa** | **No descuenta otra vez**, porque ya salió al enviar |
| **Anular** una venta o un pedido | **Devuelve** exactamente lo que se descontó, a la **misma bodega** |

En la mesa, el sistema **anota lo que descontó en cada línea** (columna `stock_comanda_web`). Así, si después divides la cuenta, mueves la mesa o anulas, devuelve justo eso, sin duplicar ni perder nada. Esto lo revisan las pruebas: «cobrar no descuenta dos veces» y «la segunda anulación no devuelve dos veces».

## 4. De qué bodega sale

El sistema elige la bodega en este orden:

1. La **bodega de la caja** que está abierta (Control de cajas).
2. Si la caja no tiene bodega, la **bodega del producto** (en la Carta).
3. Si no hay ninguna, la **bodega de venta** de Configuraciones, o la de la sucursal si hay varias sucursales.

**Con varias sucursales:** cada sucursal descuenta de **sus propias bodegas**, nunca de las de otra.

**Con dos bases del mismo cliente (una por sucursal):** cada base tiene sus propios insumos, bodegas y stock, totalmente aparte.

## 5. Todo lo que mueve el stock

**Entradas (suman):**

- **Compras**: el insumo entra a la bodega de la compra.
- **Entrada a bodega**: una entrada manual.
- **Producción**: lo que se produce, por ejemplo una salsa hecha en casa.

**Salidas (restan):**

- **Ventas y comandas**, como en los puntos 2 y 3.
- **Salida de bodega**: mermas, pérdidas o consumo interno.
- **Producción**: los insumos que se gastan para producir.

**Movimientos entre bodegas:**

- **Traspaso**: sale de una bodega y entra a otra al mismo tiempo. El total no cambia.

**Ajustes:**

- **Inventario**: cuentas lo que hay de verdad y el sistema corrige el saldo con la diferencia, ya sea que sobre o que falte.
- **Inventario al cierre de turno**: lo mismo, pero al cerrar la caja.

## 6. El Kardex: el registro de cada movimiento

- Cada vez que cambia el saldo de un insumo en una bodega, **la propia base de datos lo anota sola** en el Kardex (trigger `trg_kardex_insumo_web` sobre `stock_insumo`, tabla `kardex_insumo_web`). Lo hace en la misma operación, así que **no se puede saltar**.
- Cada línea dice:
  - **qué** fue: venta, compra, traspaso, inventario, producción, cierre…;
  - **quién** lo hizo y el **número** del documento;
  - cuánto **había antes**, cuánto **entró o salió** y cuánto **quedó**.
- Los movimientos anteriores a la instalación del Kardex se muestran a partir de los documentos que los guardaron (entradas y salidas de bodega, compras, producción, inventarios).
- Por eso las pruebas siempre comprueban que en cada fila se cumpla: **después − antes = entrada − salida**.

## 7. Avisos y límites

| Opción | Qué hace |
|---|---|
| **«Venta según stock»** (en el producto) | Si algún insumo de su receta no alcanza, la Caja **no deja venderlo** |
| **Sin esa marca** | Se vende igual, aunque el saldo quede **en negativo**. Eso avisa que falta registrar una compra o hacer inventario |
| **Stock mínimo** (en el insumo) | Cuando el saldo llega a ese número, sale el **aviso rojo de la Caja** («Stock bajo», con «Ver detalle»). Solo avisa, no impide vender. Con mínimo **0** no avisa |

## 8. Los decimales

- A la vista se muestran **máximo 3 decimales, cortando sin redondear**: 12,3456 se ve 12,345.
- **Por dentro** el sistema guarda y calcula **con todos los decimales**, así que el saldo real no pierde exactitud.

## Resumen en una frase

**Vendes un producto → su receta dice qué insumos usa → se descuentan de la bodega que corresponde (al cobrar, o al enviar la comanda si es mesa) → el Kardex lo anota solo, con quién, cuándo, cuánto había y cuánto quedó.**
