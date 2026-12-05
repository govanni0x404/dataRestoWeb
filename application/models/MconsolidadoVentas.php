<?php
defined('BASEPATH') or exit('No direct script access allowed');

class MconsolidadoVentas extends CI_Model
{
    private function consultarVentas($sql, $desde, $hasta, $agrupacion = '', $parametros = array())
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url());
        }

        $inicio = strtotime((string)$desde);
        $fin = strtotime((string)$hasta);
        $de = date('Y-m-d', $inicio !== false ? $inicio : time());
        $a = $fin !== false ? date('Y-m-d', $fin) : $de;
        $zona = date_default_timezone_get();

        $this->load->helper('tenant');
        $db = get_tenant_db($this);

        // Se incluye el día final completo en la zona horaria de la aplicación.
        // EXISTS evita contar una venta varias veces si tuvo más de una forma de pago.
        $filtro = "
            WHERE v.fecha >= (?::date::timestamp AT TIME ZONE ?)
              AND v.fecha < ((?::date + 1)::timestamp AT TIME ZONE ?)
              AND COALESCE(v.mensaje_pedido, '') NOT LIKE 'ANULADA%'
              AND EXISTS (
                  SELECT 1
                  FROM pago_venta pv
                  JOIN fpago fp ON fp.id_fpago = pv.id_fpago
                  WHERE pv.id_venta = v.id_venta AND fp.escortesia = false
              )";
        // 05-12-2026 (multisucursal): solo las ventas de cajas de la sucursal de los reportes (helpers/sucursal_empresa_helper.php)
        $this->load->helper('sucursal_empresa');
        $filtro .= reporte_caja_filtro_sql($db, 'v.id_caja');

        return $db->query($sql . $filtro . $agrupacion, array_merge($parametros, array($de, $zona, $a, $zona)))->result();
    }

    public function ResumenConsolidadoVentas($desde, $hasta)
    {
        // Venta.total ya trae el descuento aplicado.
        $sql = "SELECT COUNT(*) AS cantidad_ventas,
                       COALESCE(ROUND(SUM(v.neto)), 0) AS total_neto,
                       COALESCE(ROUND(SUM(v.iva)), 0) AS total_iva,
                       COALESCE(ROUND(SUM(v.ila)), 0) AS total_ila,
                       COALESCE(ROUND(SUM(v.monto_descuento)), 0) AS total_descuento,
                       COALESCE(ROUND(SUM(v.total + COALESCE(v.monto_descuento, 0))), 0) AS total_ventas,
                       COALESCE(ROUND(SUM(v.total)), 0) AS total_general
                FROM venta v";

        return $this->consultarVentas($sql, $desde, $hasta);
    }

    public function MontoTotalventas($desde = null, $hasta = null)
    {
        $sql = "SELECT COALESCE(ROUND(SUM(v.total)), 0) AS monto_total_ventas
                FROM venta v";

        return $this->consultarVentas($sql, $desde, $hasta);
    }

    public function ResumenVentasPorFamilia($desde, $hasta)
    {
        $sql = "SELECT f.id_familia,
                       f.nombre_familia,
                       SUM(dv.cantidad) AS cantidad,
                       COALESCE(SUM(dv.total_bruto_con_descuento), 0) AS monto_total,
                       COALESCE(ROUND(SUM(dv.subtotal_neto_con_descuento)), 0) AS monto_neto,
                       COALESCE(ROUND(SUM(dv.monto_iva)), 0) AS monto_iva
                FROM venta v
                JOIN detalle_venta dv ON dv.id_venta = v.id_venta
                JOIN producto p ON p.id_producto = dv.id_producto
                JOIN familia f ON f.id_familia = p.id_familia";

        return $this->consultarVentas($sql, $desde, $hasta, " GROUP BY f.id_familia ORDER BY f.nombre_familia");
    }

    public function ResumenVentasPorCanal($desde, $hasta)
    {
        // Hay ventas antiguas cuyo canal ya no existe en el catálogo.
        $sql = "SELECT COALESCE(NULLIF(BTRIM(cv.nombre_canal_venta), ''), 'Sin canal asignado') AS nombre_canal_venta,
                       COALESCE(ROUND(SUM(v.neto)), 0) AS total_neto,
                       COALESCE(ROUND(SUM(v.iva)), 0) AS total_iva,
                       COALESCE(ROUND(SUM(v.total)), 0) AS total_ventas,
                       COUNT(*) AS cantidad_ventas
                FROM venta v
                LEFT JOIN canal_venta cv ON cv.id_canal_venta = v.id_canal_venta";

        return $this->consultarVentas($sql, $desde, $hasta, " GROUP BY 1 ORDER BY 1");
    }

    public function VentasPorDocumento($desde, $hasta)
    {
        $sql = "SELECT COALESCE(NULLIF(BTRIM(td.nombre_tdocumento), ''), 'Sin tipo de documento') AS nombre_documento,
                       COUNT(*) AS cantidad,
                       COALESCE(SUM(v.total), 0) AS monto_total
                FROM venta v
                LEFT JOIN tdocumento td ON td.id_tdocumento = v.id_tdocumento";

        return $this->consultarVentas($sql, $desde, $hasta, " GROUP BY 1 ORDER BY 1");
    }

    public function VentasPorHorario($desde, $hasta)
    {
        $sql = "SELECT EXTRACT(HOUR FROM v.fecha_transaccion AT TIME ZONE ?)::int AS hora,
                       COUNT(*) AS cantidad,
                       COALESCE(SUM(v.total), 0) AS monto_total
                FROM venta v";

        return $this->consultarVentas($sql, $desde, $hasta, " GROUP BY 1 ORDER BY 1 NULLS LAST", array(date_default_timezone_get()));
    }

    public function datosEmpresa()
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url());
        }

        $this->load->helper('tenant');
        $db = get_tenant_db($this);

        return $db->query("SELECT * FROM empresa")->result();
    }

    public function datosVentasPorFamilia($desde, $hasta)
    {
        return $this->ResumenVentasPorFamilia($desde, $hasta);
    }

    public function datosCanalDeVentas($desde, $hasta)
    {
        return $this->ResumenVentasPorCanal($desde, $hasta);
    }

    public function detalleConsolidado($desde, $hasta)
    {
        return $this->ResumenConsolidadoVentas($desde, $hasta);
    }

    public function totalSistema($desde = null, $hasta = null)
    {
        return $this->MontoTotalventas($desde, $hasta);
    }
}
