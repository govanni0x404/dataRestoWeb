<?php
defined('BASEPATH') or exit('No direct script access allowed');

class MlistadoDeClientes extends CI_Model
{
    function __construct()
    {
        parent::__construct();
    }

    public function ListadoDeClientes()
    {
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$this->load->helper(array('tenant', 'cliente_publico')); $this->db = get_tenant_db($this);
        $clientePublico = cliente_publico_condicion($this->db, 'c');
        // 19-11-2026 (auditoría): LEFT JOIN: un cliente sin comuna (id_comuna NULL, se permite al crearlo) no salía en el listado
        $q = "SELECT c.id_cliente, c.rut, c.dv, c.nombre_cliente, c.giro, c.direccion, COALESCE(co.nombre_comuna, '') AS nombre_comuna, c.telefono  from cliente c 
        left join comuna co on c.id_comuna=co.id_comuna
        where not $clientePublico
        order by c.nombre_cliente";

        $consulta = $this->db->query($q);
        $sampleData = $consulta->result();
        $data = array();

        foreach ($sampleData as $key) {
            array_push($data, array(
                "id_cliente" => $key->id_cliente,
                "rut" => $key->rut,
                "dv" => $key->dv,
                "rut_completo" => $key->rut . "-" . $key->dv,
                "nombre_cliente" => $key->nombre_cliente,
                "giro" => $key->giro,
                "direccion" => $key->direccion,
                "nombre_comuna" => $key->nombre_comuna,
                'telefono' => ($key->telefono == '' ? 'SIN TELEFONO' : $key->telefono)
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
