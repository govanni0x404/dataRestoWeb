<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Mdashboard extends CI_Model
{
    function __construct()
    {
        parent::__construct();
    }

    /**
     * v1.38.2 (pedido del usuario): las ventas del Dashboard se cuentan por el DÍA DE CADA VENTA (hora de Chile o la de
     * RESTO_ZONA_HORARIA), no por el día en que se abrió su caja. Antes, lo vendido hoy en una caja abierta otro día no salía
     * "hoy". Los resúmenes propios de cada caja (fondo, ingresos, retiros, PDF) siguen por la caja.
     */
    private function diaVenta($alias)
    {
        $tz = date_default_timezone_get();
        if (!in_array($tz, timezone_identifiers_list(), true)) $tz = 'America/Santiago';
        return "(" . preg_replace('/[^a-z0-9_]/i', '', $alias) . ".fecha_transaccion AT TIME ZONE '" . $tz . "')::date";
    }

    /**
     * 05-12-2026 (multisucursal): todas las consultas del dashboard leen sus ventas por la tabla caja. Con una sucursal de
     * reportes (helpers/sucursal_empresa_helper.php, sucursal_reporte), cada "from caja X" / "join caja X" pasa a ser solo
     * las cajas de esa sucursal. Sin sucursal de reportes (una sola sucursal o "Todas"), la consulta queda igual.
     */
    private function conSucursal($q)
    {
        $this->load->helper('sucursal_empresa');
        $f = reporte_caja_filtro_sql($this->db, 'cxs.id_caja');
        if ($f === '') return $q;
        return preg_replace('/\b(from|join)\s+caja\s+(?!on\b|where\b)(\w+)/i', '$1 (SELECT cxs.* FROM caja cxs WHERE 1 = 1' . $f . ') $2', $q);
    }

    /** 05-12-2026 (multisucursal): pedidos (alias $co) de la sucursal de los reportes: recinto de la mesa, caja o el pedido. */
    private function pedidoSucursal($co)
    {
        $this->load->helper('sucursal_empresa');
        $s = sucursal_reporte($this->db);
        if ($s <= 0) return '';
        return " AND $co.id_cotizacion IN (SELECT cs.id_cotizacion FROM cotizacion cs LEFT JOIN mesa ms ON ms.id_mesa = cs.id_mesa
            LEFT JOIN recinto rs ON rs.id_recinto = ms.id_recinto WHERE cs.id_venta = 0 AND cs.pagado = false"
            . sucursal_filtro_sql($this->db, sucursal_pedido_sql($this->db, 'cs', 'rs'), $s) . ')';
    }

    public function empresa()
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }
        //$this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $q = "SELECT * from empresa";
        $query = $this->db->query($this->conSucursal($q))->result();
        return $query;
    }

    public function totalVentas($id_caja, $desde, $hasta)
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }

        $jsDateTS = strtotime((string)$desde);
        $de = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());

        $jsDateTS = strtotime((string)$hasta);
        $a = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());

        //$this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $q = "SELECT coalesce(sum(v.total), 0) as total
			from venta v
			join caja c on v.id_caja = c.id_caja
			where EXISTS (SELECT 1 FROM pago_venta pv JOIN fpago fp ON fp.id_fpago = pv.id_fpago WHERE pv.id_venta = v.id_venta AND fp.escortesia = false) AND COALESCE(v.mensaje_pedido, '') NOT LIKE 'ANULADA%' and {$this->diaVenta('v')} between ? and ?";
        if ($id_caja > 0) {
            $q = $q . " and c.id_caja = " . (int)$id_caja;
        }
        $query = $this->db->query($this->conSucursal($q), array($de, $a))->result();
        return $query;
    }

    public function resumenCaja($id_caja, $desde, $hasta)
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }

        $jsDateTS = strtotime((string)$desde);
        $de = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());

        $jsDateTS = strtotime((string)$hasta);
        $a = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());

        //$this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $q = "SELECT coalesce(sum(dc.ingreso),0) as ingresos, coalesce(sum(dc.egreso),0) as egresos,";
        if ($id_caja > 0) {
            $q = $q . "
				(SELECT coalesce(sum(ca.fondo_fijo), 0) as fondo_fijo from caja ca where ca.fecha between ? and ? and ca.id_caja =  " . (int)$id_caja . "),
				(SELECT coalesce(sum(vv.valor_propina), 0) as propina from venta vv join caja cc on vv.id_caja = cc.id_caja where COALESCE(vv.mensaje_pedido, '') NOT LIKE 'ANULADA%' and cc.fecha between ? and ? and cc.id_caja =  " . (int)$id_caja . "),
				(SELECT coalesce(sum(vee.monto_descuento), 0) as descuento from venta vee join caja caa on vee.id_caja = caa.id_caja where caa.fecha between ? and ? and caa.id_caja =  " . (int)$id_caja . ")
				from caja c
				join detalle_caja dc on dc.id_caja = c.id_caja
				where c.fecha between ? and ? and c.id_caja = " . (int)$id_caja;
        } else {
            $q = $q . "
				(SELECT coalesce(sum(ca.fondo_fijo), 0) as fondo_fijo from caja ca where ca.fecha between ? and ?),
				(SELECT coalesce(sum(vv.valor_propina), 0) as propina from venta vv join caja cc on vv.id_caja = cc.id_caja where COALESCE(vv.mensaje_pedido, '') NOT LIKE 'ANULADA%' and cc.fecha between ? and ?),
				(SELECT coalesce(sum(vee.monto_descuento), 0) as descuento from venta vee join caja caa on vee.id_caja = caa.id_caja where caa.fecha between ? and ?)
				from caja c
				join detalle_caja dc on dc.id_caja = c.id_caja
				where c.fecha between ? and ?";
        }
        $query = $this->db->query($this->conSucursal($q), array($de, $a, $de, $a, $de, $a, $de, $a))->result();
        return $query;
    }

    public function resumenTipoDocumento($id_caja, $desde, $hasta)
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }

        $jsDateTS = strtotime((string)$desde);
        $de = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());

        $jsDateTS = strtotime((string)$hasta);
        $a = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());

        //$this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $q = "SELECT td.id_tdocumento, td.nombre_tdocumento, count(v.id_tdocumento) as cantidad, round(sum(v.total)) as total,
        round(sum(v.neto)) as neto, round(sum(v.iva)) as iva
        from venta v
        join tdocumento td on v.id_tdocumento = td.id_tdocumento
        join caja c on v.id_caja = c.id_caja
        where EXISTS (SELECT 1 FROM pago_venta pv JOIN fpago fp ON fp.id_fpago = pv.id_fpago WHERE pv.id_venta = v.id_venta AND fp.escortesia = false) AND COALESCE(v.mensaje_pedido, '') NOT LIKE 'ANULADA%' and {$this->diaVenta('v')} between ? and ?";
        if ($id_caja > 0) {
            $q = $q . " and c.id_caja = " . (int)$id_caja . "
            group by td.id_tdocumento";
        } else {
            $q = $q . " group by td.id_tdocumento";
        }
        $query = $this->db->query($this->conSucursal($q), array($de, $a))->result();
        return $query;
    }

    public function resumenFormaPago($id_caja, $desde, $hasta)
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }

        $jsDateTS = strtotime((string)$desde);
        $de = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());

        $jsDateTS = strtotime((string)$hasta);
        $a = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());

        //$this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $q = "SELECT fp.nombre_fpago, count(DISTINCT pv.id_venta) as cantidad, round(sum((pv.monto_pagado - COALESCE(pv.propina, 0)))) as total, round(sum(pv.propina)) as propina,  round(sum(v.neto * (pv.monto_pagado - COALESCE(pv.propina, 0)) / NULLIF(v.total, 0))) as neto, round(sum(v.iva * (pv.monto_pagado - COALESCE(pv.propina, 0)) / NULLIF(v.total, 0))) as iva
            from pago_venta pv
			join fpago fp on pv.id_fpago = fp.id_fpago
			join venta v on pv.id_venta = v.id_venta
			join caja c on v.id_caja = c.id_caja
			where COALESCE(v.mensaje_pedido, '') NOT LIKE 'ANULADA%' and fp.escortesia = false and {$this->diaVenta('v')} between ? and ?";
        if ($id_caja > 0) {
            $q = $q . " and c.id_caja = " . (int)$id_caja . "
			group by fp.id_fpago
			order by total desc, fp.id_fpago asc";
        } else {
            $q = $q . " group by fp.id_fpago
			order by  total desc, fp.id_fpago asc";
        }
        $query = $this->db->query($this->conSucursal($q), array($de, $a))->result();
        return $query;
    }

    public function resumenCortesias($id_caja, $desde, $hasta)
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }

        $jsDateTS = strtotime((string)$desde);
        $de = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());

        $jsDateTS = strtotime((string)$hasta);
        $a = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());

        //$this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $q = "SELECT fp.nombre_fpago, count(DISTINCT pv.id_venta) as cantidad, round(sum((pv.monto_pagado - COALESCE(pv.propina, 0)))) as total, round(sum(pv.propina)) as propina,  round(sum(v.neto * (pv.monto_pagado - COALESCE(pv.propina, 0)) / NULLIF(v.total, 0))) as neto, round(sum(v.iva * (pv.monto_pagado - COALESCE(pv.propina, 0)) / NULLIF(v.total, 0))) as iva
            from pago_venta pv
			join fpago fp on pv.id_fpago = fp.id_fpago
			join venta v on pv.id_venta = v.id_venta
			join caja c on v.id_caja = c.id_caja
			where COALESCE(v.mensaje_pedido, '') NOT LIKE 'ANULADA%' and fp.escortesia = true and {$this->diaVenta('v')} between ? and ?";
        if ($id_caja > 0) {
            $q = $q . " and c.id_caja = " . (int)$id_caja . "
			group by fp.id_fpago
			order by total desc, fp.id_fpago asc";
        } else {
            $q = $q . " group by fp.id_fpago
			order by  total desc, fp.id_fpago asc";
        }
        $query = $this->db->query($this->conSucursal($q), array($de, $a))->result();
        return $query;
    }

    public function resumenVentasPorPagar()
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }

        //$this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $q = "SELECT co.id_cotizacion, co.id_mesa, to_char(co.fecha_transaccion, 'DD-MM-YYYY / HH24:MI') as fecha_hora, u.nombre_usuario as garzon, cl.nombre_cliente, co.total as cuenta, co.descuento, (co.total - co.descuento) as total, co.id_divpedido, co.neto, co.iva
			from cotizacion co
			join detalle_cotizacion dc on co.id_cotizacion = dc.id_cotizacion
			join usuario u on co.id_usuario = u.id_usuario
			join cliente cl on co.id_cliente = cl.id_cliente
			where co.id_venta = 0 and co.pagado = false and co.eseliminado = false and co.esanulado = false and co.vigente = true" . $this->pedidoSucursal('co') . "
			group by co.id_cotizacion, u.nombre_usuario, cl.nombre_cliente
			order by co.id_mesa, co.id_cotizacion";
        $consulta = $this->db->query($this->conSucursal($q));
        $sampleData = $consulta->result();
        $data = array();

        foreach ($sampleData as $key) {
            array_push($data, array(
                "id_cotizacion" => $key->id_cotizacion,
                "id_mesa" => $key->id_mesa,
                "fecha_hora" => $key->fecha_hora /*.'<br><br><sup>'.$key->detalle.'</sup>'*/ ,
                'garzon' => $key->garzon,
                'nombre_cliente' => $key->nombre_cliente,
                'cuenta' => $key->cuenta,
                'descuento' => $key->descuento,
                /*'neto' => $key->neto,
                'iva' => $key->iva,*/
                'total' => $key->total,
                // v1.58.4: solo el texto. Con <h5> se veían las etiquetas: las tablas muestran como texto lo que llega (dt-escapar.js)
                'id_divpedido' => ($key->id_divpedido == 0 ? 'NO' : 'SI'),
                'btnVerMesas' => '<button type="button" onclick="detalleMesas(' . $key->id_cotizacion . ')" class="btn btn-labeled btn-success m-b-5" data-toggle="modal" data-target="#modal-success"><span class="btn-label"><i class="glyphicon glyphicon-ok"></i></span>Ver Detalle</button>',
                "test" => "",

            ));
        }
        $results = array(
            "sEcho" => 1,
            "iTotalRecords" => count($data),
            "iTotalDisplayRecords" => count($data),
            "aaData" => $data
        );

        return $results;
    }

    public function detalleMesas($id_cotizacion)
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }

        //$this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $q = "SELECT p.nombre_producto, sum(dc.cantidad) as cantidad, dc.bruto_un, round(sum(dc.total_bruto)) as total_bruto, to_char(dc.fecha_movimiento, 'HH24:MI') as hora_pedido, dc.mensaje, round(sum(dc.neto)) as neto, round(sum(dc.iva)) as iva
			from detalle_cotizacion dc
			join producto p on dc.id_producto = p.id_producto
			where dc.id_cotizacion =" . (int)$id_cotizacion .
            " group by p.nombre_producto, dc.bruto_un, hora_pedido, dc.mensaje
			order by hora_pedido asc";

        $consulta = $this->db->query($this->conSucursal($q));
        $sampleData = $consulta->result();
        $data = array();

        foreach ($sampleData as $key) {
            array_push($data, array(
                // Se muestra como HTML: el nombre y el mensaje (los escribe el garzón) van escapados
                "nombre_producto" => (trim((string)$key->mensaje) !== '' && $key->mensaje !== '0'
                    ? html_escape($key->nombre_producto) . ' <br><sup>MENSAJE PEDIDO: ' . html_escape($key->mensaje) . '</sup>'
                    : html_escape($key->nombre_producto)),
                "cantidad" => $key->cantidad,
                "bruto_un" => $key->bruto_un,
                /*"neto" => $key->neto,
                "iva" => $key->iva,*/
                'total_bruto' => $key->total_bruto,
                'hora_pedido' => $key->hora_pedido,
                "test" => "",
            ));
        }
        $results = array(
            "sEcho" => 1,
            "iTotalRecords" => count($data),
            "iTotalDisplayRecords" => count($data),
            "aaData" => $data
        );

        return $results;
    }

    public function detalleAtencion($id_caja, $desde, $hasta)
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }

        $jsDateTS = strtotime((string)$desde);
        $de = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());

        $jsDateTS = strtotime((string)$hasta);
        $a = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());

        //$this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $q = "SELECT u.nombre_usuario, count(co.id_mesa) as mesas_atendidas, round(sum(co.total - co.monto_descuento)) as ventas,
        round(sum(v.valor_propina)) as propina, co.venta_directa, round(sum(v.neto)) as neto, round(sum(v.iva)) as iva
        from cotizacion co
        join usuario u on co.id_usuario = u.id_usuario
        join venta v on co.id_venta = v.id_venta
        join caja ca on v.id_caja = ca.id_caja
        where EXISTS (SELECT 1 FROM pago_venta pv JOIN fpago fp ON fp.id_fpago = pv.id_fpago WHERE pv.id_venta = v.id_venta AND fp.escortesia = false) AND COALESCE(v.mensaje_pedido, '') NOT LIKE 'ANULADA%' and {$this->diaVenta('v')} between ? and ?";
        if ($id_caja > 0) {
            $q = $q . " and v.id_caja = " . (int)$id_caja . "
            group by u.nombre_usuario, co.venta_directa";
        } else {
            $q = $q . " group by u.nombre_usuario, co.venta_directa";
        }

        $consulta = $this->db->query($this->conSucursal($q), array($de, $a));
        $sampleData = $consulta->result();
        $data = array();

        foreach ($sampleData as $key) {
            array_push($data, array(
                "nombre_usuario" => ($key->venta_directa == 'f' ? $key->nombre_usuario : 'VENTA DIRECTA'),
                "mesas_atendidas" => $key->mesas_atendidas,
                /*"neto" => $key->neto,
                "iva" => $key->iva,*/
                "ventas" => $key->ventas,
                "propina" => $key->propina,
                "test" => "",
            ));
        }
        $results = array(
            "sEcho" => 1,
            "iTotalRecords" => count($data),
            "iTotalDisplayRecords" => count($data),
            "aaData" => $data
        );

        return $results;
    }

    public function pieVentasPorFamilia($id_caja, $desde, $hasta)
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }

        $jsDateTS = strtotime((string)$desde);
        $de = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());

        $jsDateTS = strtotime((string)$hasta);
        $a = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());

        //$this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $this->load->helper('tenant'); $this->db = get_tenant_db($this);
        // 14-11-2026 (QA): el % es el monto de la familia sobre el total de ventas del mismo filtro (antes era por
        // unidades, el total no aplicaba el filtro de caja y sumaba cortesías y anuladas: con una caja elegida los %
        // no sumaban 100). Una vez por venta aunque tenga pago dividido, como el resto del Dashboard.
        $filtroCaja = $id_caja > 0 ? " and ca.id_caja = " . (int)$id_caja : "";
        $q = "SELECT x.nombre_familia, x.monto_total,
                round((x.monto_total * 100.0 / NULLIF(sum(x.monto_total) OVER (), 0))::numeric, 1) as porcentaje
            FROM (
                SELECT f.nombre_familia, round(sum(dv.total_bruto_con_descuento)::numeric) as monto_total
                from familia f
                join producto p on f.id_familia = p.id_familia
                join detalle_venta dv on p.id_producto = dv.id_producto
                join venta v on dv.id_venta = v.id_venta
                join caja ca on v.id_caja = ca.id_caja
                where {$this->diaVenta('v')} between ? and ?" . $filtroCaja . "
                    and COALESCE(v.mensaje_pedido, '') NOT LIKE 'ANULADA%'
                    and EXISTS (SELECT 1 FROM pago_venta pv JOIN fpago fp ON fp.id_fpago = pv.id_fpago
                        WHERE pv.id_venta = v.id_venta AND fp.escortesia = false)
                group by f.nombre_familia
            ) x
            WHERE x.monto_total > 0
            ORDER BY x.monto_total DESC";

        $query = $this->db->query($this->conSucursal($q), array($de, $a))->result();
        return $query;
    }

    public function tableVentasPorFamilia($id_caja, $desde, $hasta)
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }

        $jsDateTS = strtotime((string)$desde);
        $de = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());

        $jsDateTS = strtotime((string)$hasta);
        $a = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());

        //$this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $q = "SELECT f.id_familia, f.nombre_familia, sum(dv.cantidad) as cantidad,
            COALESCE(sum(dv.total_bruto_con_descuento), 0) as monto_total, round(sum(dv.subtotal_neto_con_descuento)) as monto_neto,
            round(sum(dv.monto_iva)) as monto_iva
            from detalle_venta dv
			join venta v on dv.id_venta = v.id_venta
			join producto p on dv.id_producto = p.id_producto
			join familia f on p.id_familia = f.id_familia
			join caja ca on v.id_caja = ca.id_caja
			where EXISTS (SELECT 1 FROM pago_venta pv JOIN fpago fp ON fp.id_fpago = pv.id_fpago WHERE pv.id_venta = v.id_venta AND fp.escortesia = false) AND COALESCE(v.mensaje_pedido, '') NOT LIKE 'ANULADA%' and {$this->diaVenta('v')} between ? and ?";
        if ($id_caja > 0) {
            $q = $q . " and ca.id_caja = " . (int)$id_caja . "
			group by f.id_familia";
        } else {
            $q = $q . " group by f.id_familia";
        }

        $consulta = $this->db->query($this->conSucursal($q), array($de, $a));
        $sampleData = $consulta->result();
        $data = array();

        foreach ($sampleData as $key) {
            array_push($data, array(
                "id_familia" => $key->id_familia,
                "nombre_familia" => $key->nombre_familia,
                "cantidad" => $key->cantidad,
                /* "monto_neto" => $key->monto_neto,
                 "monto_iva" => $key->monto_iva,*/
                "monto_total" => $key->monto_total,
                "btnVerDetalleFamilia" => '<button type="button" onclick="ventasPorProductos(' . $key->id_familia . ')" class="btn btn-labeled btn-success m-b-5" data-toggle="modal" data-target="#modalProductos"><span class="btn-label"><i class="glyphicon glyphicon-ok"></i></span>Ver Detalle</button>',
                "test" => "",
            ));
        }
        $results = array(
            "sEcho" => 1,
            "iTotalRecords" => count($data),
            "iTotalDisplayRecords" => count($data),
            "aaData" => $data
        );

        return $results;
    }

    public function ventasPorProducto($id_caja, $id_familia, $desde, $hasta)
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }

        $jsDateTS = strtotime((string)$desde);
        $de = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());

        $jsDateTS = strtotime((string)$hasta);
        $a = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());

        //$this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $q = "SELECT p.nombre_producto, cast(sum(dv.cantidad)as INT) as cantidad, round(sum(dv.total_bruto)) as monto_total, round(sum(dv.neto)) as monto_neto, round(sum(dv.iva)) as monto_iva
        from producto p
        join familia f on p.id_familia = f.id_familia
        join detalle_venta dv on p.id_producto = dv.id_producto
        join venta v on dv.id_venta = v.id_venta
        join caja ca on v.id_caja = ca.id_caja
        where EXISTS (SELECT 1 FROM pago_venta pv JOIN fpago fp ON fp.id_fpago = pv.id_fpago WHERE pv.id_venta = v.id_venta AND fp.escortesia = false) AND COALESCE(v.mensaje_pedido, '') NOT LIKE 'ANULADA%' and {$this->diaVenta('v')} between ? and ? and f.id_familia = " . (int)$id_familia;
        if ($id_caja > 0) {
            $q = $q . " and ca.id_caja = " . (int)$id_caja . "
                group by p.nombre_producto";
        } else {
            $q = $q . " group by p.nombre_producto";
        }

        $consulta = $this->db->query($this->conSucursal($q), array($de, $a));
        $sampleData = $consulta->result();
        $data = array();

        foreach ($sampleData as $key) {
            array_push($data, array(
                "nombre_producto" => $key->nombre_producto,
                "cantidad" => $key->cantidad,
                /*"monto_neto" => $key->monto_neto,
                "monto_iva" => $key->monto_iva,*/
                "monto_total" => $key->monto_total
            ));
        }
        $results = array(
            "sEcho" => 1,
            "iTotalRecords" => count($data),
            "iTotalDisplayRecords" => count($data),
            "aaData" => $data
        );

        return $results;
    }

    public function ventasPorMesas($id_caja, $desde, $hasta)
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }

        $jsDateTS = strtotime((string)$desde);
        $de = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());

        $jsDateTS = strtotime((string)$hasta);
        $a = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());

        //$this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $q = "SELECT v.id_mesa, count(v.id_mesa) as cantidad, round(sum(v.neto)) as monto_neto, round(sum(v.iva)) as monto_iva,
            round(sum(v.total)) as monto_total
            from venta v
			join caja c on v.id_caja = c.id_caja
			where EXISTS (SELECT 1 FROM pago_venta pv JOIN fpago fp ON fp.id_fpago = pv.id_fpago WHERE pv.id_venta = v.id_venta AND fp.escortesia = false) AND COALESCE(v.mensaje_pedido, '') NOT LIKE 'ANULADA%' and {$this->diaVenta('v')} between ? and ?";
        if ($id_caja > 0) {
            $q = $q . " and c.id_caja = " . (int)$id_caja . "
				group by v.id_mesa
				order by v.id_mesa";
        } else {
            $q = $q . " group by v.id_mesa
				order by v.id_mesa";
        }

        $consulta = $this->db->query($this->conSucursal($q), array($de, $a));
        $sampleData = $consulta->result();
        $data = array();

        foreach ($sampleData as $key) {
            array_push($data, array(
                "id_mesa" => ($key->id_mesa == 0 ? 'VENTA DIRECTA' : $key->id_mesa),
                "cantidad" => $key->cantidad,
                /*"monto_neto" => $key->monto_neto,
                "monto_iva" => $key->monto_iva,*/
                "monto_total" => $key->monto_total,

            ));
        }
        $results = array(
            "sEcho" => 1,
            "iTotalRecords" => count($data),
            "iTotalDisplayRecords" => count($data),
            "aaData" => $data
        );

        return $results;
    }

    public function cajasAbiertas($desde, $hasta)
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }

        $jsDateTS = strtotime((string)$desde);
        $de = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());

        $jsDateTS = strtotime((string)$hasta);
        $a = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());

        //$this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $q = "SELECT c.id_caja, u.nombre_usuario, to_char(c.fecha, 'DD/MM/YYYY') as fecha
			from caja c
			join usuario u on u.id_usuario = c.id_usuario
			where c.fecha between ? and ?";

        $query = $this->db->query($this->conSucursal($q), array($de, $a))->result();
        return $query;
    }

    public function datosEmpresa()
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }

        //$this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $q = "SELECT * from empresa";
        $consulta = $this->db->query($this->conSucursal($q));
        return $consulta->result();
    }

    public function datosCaja($desde, $hasta, $idCaja)
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }
        $jsDateTS = strtotime((string)$desde);
        $de = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());
        $jsDateTS = strtotime((string)$hasta);
        $a = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());
        /*
        $q = "SELECT sum(c.fondo_fijo) as fondo_fijo, sum(c.descuento) as descuento, sum(c.propina) as propina,
        sum(c.ingresos) as ingresos, sum(c.egresos) as egresos, to_char(c.fecha,'dd-mm-yyyy') as fecha
        from caja c
        where c.fecha between '" . $de . "' and '" . $a . "'";*/

        //$this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $q = "SELECT coalesce(sum(dc.ingreso),0) as ingresos, coalesce(sum(dc.egreso),0) as egresos,";
        if ($idCaja > 0) {
            $q = $q . "
				(SELECT coalesce(sum(ca.fondo_fijo), 0) as fondo_fijo from caja ca where ca.fecha between ? and ? and ca.id_caja =  " . (int)$idCaja . "),
				(SELECT coalesce(sum(vv.valor_propina), 0) as propina from venta vv join caja cc on vv.id_caja = cc.id_caja where COALESCE(vv.mensaje_pedido, '') NOT LIKE 'ANULADA%' and cc.fecha between ? and ? and cc.id_caja =  " . (int)$idCaja . "),
				(SELECT coalesce(sum(vee.monto_descuento), 0) as descuento from venta vee join caja caa on vee.id_caja = caa.id_caja where caa.fecha between ? and ? and caa.id_caja =  " . (int)$idCaja . ")
				from caja c
				join detalle_caja dc on dc.id_caja = c.id_caja
				where c.fecha between ? and ? and c.id_caja = " . (int)$idCaja;
        } else {
            $q = $q . "
				(SELECT coalesce(sum(ca.fondo_fijo), 0) as fondo_fijo from caja ca where ca.fecha between ? and ?),
				(SELECT coalesce(sum(vv.valor_propina), 0) as propina from venta vv join caja cc on vv.id_caja = cc.id_caja where COALESCE(vv.mensaje_pedido, '') NOT LIKE 'ANULADA%' and cc.fecha between ? and ?),
				(SELECT coalesce(sum(vee.monto_descuento), 0) as descuento from venta vee join caja caa on vee.id_caja = caa.id_caja where caa.fecha between ? and ?)
				from caja c
				join detalle_caja dc on dc.id_caja = c.id_caja
				where c.fecha between ? and ?";
        }
        $consulta = $this->db->query($this->conSucursal($q), array($de, $a, $de, $a, $de, $a, $de, $a));
        return $consulta->result();
    }

    public function datosTipoDte($desde, $hasta, $idCaja)
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }
        $jsDateTS = strtotime((string)$desde);
        $de = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());
        $jsDateTS = strtotime((string)$hasta);
        $a = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());

        //$this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $this->load->helper('tenant'); $this->db = get_tenant_db($this);

        // 19-11-2026 (auditoría): con total (con descuento) y sin cortesías, como el resto del Dashboard
        $q = "SELECT td.id_tdocumento, td.nombre_tdocumento as nombre_tdocumento, count(v.id_tdocumento) as cantidad, round(sum(v.total)) as total, 
			round(sum(v.neto)) as neto, round(sum(v.iva)) as iva
			from venta v
			join tdocumento td on v.id_tdocumento = td.id_tdocumento
			join caja c on v.id_caja = c.id_caja
		   where COALESCE(v.mensaje_pedido, '') NOT LIKE 'ANULADA%' and c.fecha between ? and ?
		   and EXISTS (SELECT 1 FROM pago_venta pv JOIN fpago fp ON fp.id_fpago = pv.id_fpago WHERE pv.id_venta = v.id_venta AND fp.escortesia = false)";
        if ($idCaja > 0) {
            $q = $q . " and c.id_caja = " . (int)$idCaja . "
			group by td.id_tdocumento, nombre_tdocumento";
        } else {
            $q = $q . " group by td.id_tdocumento, nombre_tdocumento";
        }

        $query = $this->db->query($this->conSucursal($q), array($de, $a))->result();
        return $query;
    }

    public function datosFpago($desde, $hasta, $idCaja)
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }
        $jsDateTS = strtotime((string)$desde);
        $de = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());
        $jsDateTS = strtotime((string)$hasta);
        $a = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());

        //$this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $this->load->helper('tenant'); $this->db = get_tenant_db($this);

        $q = "SELECT fp.nombre_fpago as nombre_fpago, count(DISTINCT pv.id_venta) as cantidad, round(sum((pv.monto_pagado - COALESCE(pv.propina, 0)))) as total, round(sum(pv.propina)) as propina,  round(sum(v.neto * (pv.monto_pagado - COALESCE(pv.propina, 0)) / NULLIF(v.total, 0))) as neto, round(sum(v.iva * (pv.monto_pagado - COALESCE(pv.propina, 0)) / NULLIF(v.total, 0))) as iva
			from pago_venta pv
			join fpago fp on pv.id_fpago = fp.id_fpago
			join venta v on pv.id_venta = v.id_venta
			join caja c on v.id_caja = c.id_caja
			where COALESCE(v.mensaje_pedido, '') NOT LIKE 'ANULADA%' and c.fecha between ? and ?";
        if ($idCaja > 0) {
            $q = $q . " and c.id_caja = " . (int)$idCaja . "
				group by fp.id_fpago";
        } else {
            $q = $q . " group by fp.id_fpago";
        }

        $query = $this->db->query($this->conSucursal($q), array($de, $a))->result();
        return $query;
    }

    public function datosCortesias($desde, $hasta, $idCaja)
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }
        $jsDateTS = strtotime((string)$desde);
        $de = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());
        $jsDateTS = strtotime((string)$hasta);
        $a = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());

        //$this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $this->load->helper('tenant'); $this->db = get_tenant_db($this);

        $q = "SELECT fp.nombre_fpago, count(DISTINCT pv.id_venta) as cantidad, round(sum((pv.monto_pagado - COALESCE(pv.propina, 0)))) as total, round(sum(pv.propina)) as propina,  round(sum(v.neto * (pv.monto_pagado - COALESCE(pv.propina, 0)) / NULLIF(v.total, 0))) as neto, round(sum(v.iva * (pv.monto_pagado - COALESCE(pv.propina, 0)) / NULLIF(v.total, 0))) as iva
			from pago_venta pv
			join fpago fp on pv.id_fpago = fp.id_fpago
			join venta v on pv.id_venta = v.id_venta
			join caja c on v.id_caja = c.id_caja
			where COALESCE(v.mensaje_pedido, '') NOT LIKE 'ANULADA%' and fp.escortesia = true and c.fecha between ? and ?";
        if ($idCaja > 0) {
            $q = $q . " and c.id_caja = " . (int)$idCaja . "
					group by fp.id_fpago";
        } else {
            $q = $q . " group by fp.id_fpago";
        }
        $query = $this->db->query($this->conSucursal($q), array($de, $a))->result();
        return $query;
    }

    public function totalSistema($desde, $hasta, $idCaja)
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }
        $jsDateTS = strtotime((string)$desde);
        $de = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());
        $jsDateTS = strtotime((string)$hasta);
        $a = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());

        //$this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $this->load->helper('tenant'); $this->db = get_tenant_db($this);

        //$q = " SELECT sum(v.total) as monto_total_ventas from venta v";
        // 19-11-2026 (auditoría): total (con descuento), igual que "Total ventas" de la pantalla del Dashboard
        $q = "SELECT coalesce(round(sum(v.total)), 0) as monto_total_ventas
			from venta v
			join caja c on v.id_caja = c.id_caja
			where EXISTS (SELECT 1 FROM pago_venta pv JOIN fpago fp ON fp.id_fpago = pv.id_fpago WHERE pv.id_venta = v.id_venta AND fp.escortesia = false) AND COALESCE(v.mensaje_pedido, '') NOT LIKE 'ANULADA%' and c.fecha between ? and ?";
        if ($idCaja > 0) {
            $q = $q . " and c.id_caja = " . (int)$idCaja;
        }
        $query = $this->db->query($this->conSucursal($q), array($de, $a))->result();
        return $query;
    }



    public function obtenerDetalleDeIngresos($id_caja, $desde, $hasta)
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }
        $jsDateTS = strtotime((string)$desde);
        $de = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());
        $jsDateTS = strtotime((string)$hasta);
        $a = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());

        //$this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $this->load->helper('tenant'); $this->db = get_tenant_db($this);

        $q = "SELECT c.id_caja,dc.id_detalle_caja as numero_ingreso, dc.ingreso, dc.observacion, dc.descripcion_corta, cc.nombre_ccosto,
        to_char(dc.fecha_movimiento, 'DD/MM/YYYY HH24:MI:SS') AS fecha_hora_ingreso
		from caja c
		join detalle_caja dc on c.id_caja=dc.id_caja
		left join ccosto cc on cc.id_ccosto=dc.id_ccosto -- left: los movimientos sin centro de costo (id_ccosto 0) también se listan
		where dc.ingreso>0 and c.fecha between ? and ?";
        if ($id_caja > 0) {
            $q = $q . " and c.id_caja = " . (int)$id_caja;
        }
        $q = $q . " order by dc.id_detalle_caja asc"; // espacio inicial: sin él "id_caja = 2739order" falla en Postgres
        $query = $this->db->query($this->conSucursal($q), array($de, $a))->result();
        return $query;
    }
    public function obtenerDetalleDeRetiros($id_caja, $desde, $hasta)
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }
        $jsDateTS = strtotime((string)$desde);
        $de = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());
        $jsDateTS = strtotime((string)$hasta);
        $a = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());

        //$this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $this->load->helper('tenant'); $this->db = get_tenant_db($this);

        $q = "SELECT c.id_caja,dc.id_detalle_caja as numero_ingreso, dc.egreso, dc.observacion, dc.descripcion_corta, cc.nombre_ccosto,
        to_char(dc.fecha_movimiento, 'DD/MM/YYYY HH24:MI:SS') AS fecha_hora_retiro
		from caja c
		join detalle_caja dc on c.id_caja=dc.id_caja
		left join ccosto cc on cc.id_ccosto=dc.id_ccosto -- left: los movimientos sin centro de costo (id_ccosto 0) también se listan
		where dc.egreso>0 and c.fecha between ? and ?";
        if ($id_caja > 0) {
            $q = $q . " and c.id_caja = " . (int)$id_caja . " 
			order by dc.id_detalle_caja asc";
        } else {
            $q = $q . " order by dc.id_detalle_caja asc";
        }
        $query = $this->db->query($this->conSucursal($q), array($de, $a))->result();
        return $query;
    }

    public function obtenerDetalleDeDescuentos($id_caja, $desde, $hasta)
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }
        $jsDateTS = strtotime((string)$desde);
        $de = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());
        $jsDateTS = strtotime((string)$hasta);
        $a = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());

        //$this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $this->load->helper('tenant'); $this->db = get_tenant_db($this);

        $q = "SELECT vee.id_venta, round(vee.por_descuento) as por_descuento, vee.monto_descuento, c.nombre_cliente, vee.subtotal, vee.total, vee.folio_cotizacion, vee.id_mesa
        from venta vee 
        join caja caa on vee.id_caja = caa.id_caja
        join cliente c on vee.id_cliente = c.id_cliente 
        where vee.monto_descuento>0 and {$this->diaVenta('vee')} between ? and ?";
        if ($id_caja > 0) {
            $q = $q . " and vee.id_caja = " . (int)$id_caja . " 
			order by vee.id_venta asc";
        } else {
            $q = $q . " order by vee.id_venta asc";
        }
        $query = $this->db->query($this->conSucursal($q), array($de, $a))->result();
        return $query;
    }

    public function obtenerDetalleDePropinas($id_caja, $desde, $hasta, $id_usuario)
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }
        $jsDateTS = strtotime((string)$desde);
        $de = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());
        $jsDateTS = strtotime((string)$hasta);
        $a = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());

        //$this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $q = "SELECT v.id_usuario_garzon, u.nombre_usuario, fp.nombre_fpago, round(sum(v.valor_propina)) as total_propina 
        FROM venta v
        JOIN usuario u ON V.id_usuario_garzon=u.id_usuario
        JOIN fpago fp ON V.id_fpagopropina=fp.id_fpago
        JOIN caja ca ON ca.id_caja = v.id_caja
        -- v1.38.2: por el día de cada venta, como el resto de las ventas del Dashboard
        where COALESCE(v.mensaje_pedido, '') NOT LIKE 'ANULADA%' and {$this->diaVenta('v')} between ? and ?";
        if ($id_caja > 0) {
            $q = $q . " and v.id_caja = " . (int)$id_caja . " ";
        }
        if ($id_usuario > 0) {
            $q = $q . " and v.id_usuario_garzon = " . (int)$id_usuario . " ";
        }
        $q = $q . " group by v.id_usuario_garzon, u.nombre_usuario, fp.nombre_fpago";


        $consulta = $this->db->query($this->conSucursal($q), array($de, $a));
        $sampleData = $consulta->result();
        $data = array();

        foreach ($sampleData as $key) {
            array_push($data, array(
                "id_usuario_garzon" => $key->id_usuario_garzon,
                "nombre_usuario" => $key->nombre_usuario,
                "nombre_fpago" => $key->nombre_fpago,
                "total_propina" => $key->total_propina
            ));
        }
        $results = array(
            "sEcho" => 1,
            "iTotalRecords" => count($data),
            "iTotalDisplayRecords" => count($data),
            "aaData" => $data
        );

        return $results;
    }
}