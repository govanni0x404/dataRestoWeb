<?php
defined('BASEPATH') or exit('No direct script access allowed');

class McierresDeCaja extends CI_Model
{
    function __construct()
    {
        parent::__construct();
    }

    public function tableCierresDeCaja($desde, $hasta)
    {
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}

        $jsDateTS = strtotime((string)$desde);
        $de = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());
        $jsDateTS = strtotime((string)$hasta);
        $a = date('Y-m-d', $jsDateTS !== false ? $jsDateTS : time());

         $this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $q = "SELECT c.id_caja, c.cerrada, to_char(c.fecha, 'DD-MM-YYYY') as fecha_apertura, COALESCE(to_char(c.fecha_rendicion, 'DD-MM-YYYY'),'0') as fecha_rendicion, fondo_fijo, 
			/*coalesce(c.ventas, 0) as total_sistema,*/ c.descuento, coalesce(c.ventas, 0) as ventas, c.cortesia, c.ventas_local, c.ingresos, c.egresos, 
			c.efectivo_fpago as subtotal, c.efectivo_fpago as efectivo, c.efectivo_entregado, c.diferencia, c.propina, COALESCE(u.nombre_usuario, '(usuario borrado)') as cajero, sum(fondo_fijo+c.ventas_local) as total_sistema
			from caja c
			left join usuario u on c.id_usuario = u.id_usuario   -- 19-11-2026: también cajas de usuarios borrados
			where c.fecha between ? and ?" . $this->filtroSucursal() . "
            group by c.id_caja, u.nombre_usuario
			order by c.id_caja desc";

        $consulta = $this->db->query($q, array($de, $a));
        $sampleData = $consulta->result();
        $data = array();

        foreach ($sampleData as $key) {
            array_push($data, array(
                "id_caja" => $key->id_caja,
                // v1.121.0 (pedido del usuario: "no me sale para reimprimir el cierre"): PDF y Ticket (para reimprimir), con nombre
                "btn_cierre" => $key->cerrada == 't'
                    ? '<div class="cc-acciones"><button type="button" onclick="cierreCajaPDF(' . (int)$key->id_caja . ')" class="btn btn-danger btn-xs" title="Ver el cierre en PDF"><i class="fa fa-file-pdf-o"></i> PDF</button>'
                        . '<button type="button" onclick="cierreCajaTicket(' . (int)$key->id_caja . ')" class="btn btn-default btn-xs" title="Reimprimir el ticket del cierre"><i class="fa fa-print"></i> Ticket</button></div>'
                    : '<span class="cc-abierta" title="El cierre se puede ver cuando la caja se cierre">Abierta</span>',
                "fecha_apertura" => $key->fecha_apertura,
                "fecha_rendicion" => $key->fecha_rendicion > 0 ? $key->fecha_rendicion : 'CAJA ABIERTA',
                'fondo_fijo' => $key->fondo_fijo,
                'total_sistema' => $key->cerrada == 't' ? $key->total_sistema : 0,
                'descuento' => $key->cerrada == 't' ? $key->descuento : 0,
                'ventas' => $key->cerrada == 't' ? $key->ventas : 0,
                'cortesia' => $key->cerrada == 't' ? $key->cortesia : 0,
                'ventas_local' => $key->cerrada == 't' ? $key->ventas_local : 0,
                'ingresos' => $key->cerrada == 't' ? $key->ingresos : 0,
                'egresos' => $key->cerrada == 't' ? $key->egresos : 0,
                'subtotal' => $key->cerrada == 't' ? $key->subtotal : 0,
                'efectivo' => $key->cerrada == 't' ? $key->efectivo : 0,
                'efectivo_entregado' => $key->cerrada == 't' ? $key->efectivo_entregado : 0,
                'diferencia' => $key->cerrada == 't' ? $key->diferencia : 0,
                'propina' => $key->cerrada == 't' ? $key->propina : 0,
                'estado_caja' => $key->cerrada == "t" ? 'CERRADA' : 'ABIERTA',
                'cajero' => $key->cajero,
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

    // v1.62.0: las consultas del PDF del cierre ahora están en Mcaja (datosCierre / datosCierreVarias / detalleCierre)

    /** 05-12-2026 (multisucursal): cajas (alias c) de la sucursal de los reportes ('' = todas). */
    private function filtroSucursal()
    {
        $this->load->helper(array('tenant', 'sucursal_empresa'));
        return reporte_caja_filtro_sql(get_tenant_db($this), 'c.id_caja');
    }
}