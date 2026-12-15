<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Sucursal de trabajo (multisucursal, 05-12-2026). Las sucursales vienen de la intranet (empresa_sucursal).
 *
 * Cada usuario web trabaja en la sucursal indicada por la intranet. Eligen otra sucursal o Todas: el superusuario DATAMAULE
 * (id_rol_intranet = 1) y, v1.97.0, la gerencia (rol 1) y los administradores (esadmin) de la propia empresa. Gerencia local, permisos locales y asignaciones
 * antiguas de usuario_sucursal_web no conceden acceso adicional. Una caja antigua ajena tampoco cambia el ámbito.
 */
class SucursalTrabajo extends CI_Controller
{
	/** Estado para el menú: sucursales de la base, la de trabajo y de dónde sale. */
	public function actual()
	{
		$this->ejecutar(function ($db) {
			return $this->estado($db);
		});
	}

	/** POST id_sucursal: la elegida (0 = volver a la de la intranet; -1 = todas las sucursales: sin filtro). */
	public function elegir()
	{
		$this->ejecutar(function ($db) {
			if (!es_multisucursal($db)) throw new Exception('Esta empresa tiene una sola sucursal', 409);
			if (!puede_elegir_sucursal($db)) throw new Exception('Solo gerencia, los administradores de la empresa y DATAMAULE pueden cambiar la sucursal de trabajo', 403);
			$id = (int)$this->input->post('id_sucursal');
			if ($id > 0 && nombre_sucursal_base($db, $id) === '') {
				throw new Exception('Esa sucursal no es de esta empresa o ya no está vigente. Actualiza las sucursales desde la intranet.', 400);
			}
			if ($id > 0 && !isset(sucursales_elegibles($db)[$id])) throw new Exception('No tienes asignada esa sucursal', 403);
			if ($id < 0 && !puede_ver_todas_sucursales($db)) throw new Exception('Solo quien ve todas las sucursales puede elegir "Todas"', 403);
			$this->session->set_userdata('id_sucursal_trabajo', $id > 0 ? $id : ($id < 0 ? -1 : 0));
			return $this->estado($db);
		}, true);
	}

	private function estado($db)
	{
		$suc = sucursales_base($db);
		$multi = count($suc) > 1;
		$idCaja = sucursal_caja_abierta($db, (int)$this->session->userdata('id_usuario'));
		if (!isset($suc[$idCaja])) $idCaja = 0;   // caja de una sucursal que ya no es de esta base: no manda
		$id = sucursal_trabajo($db);
		$elegida = (int)$this->session->userdata('id_sucursal_trabajo');
		$elegibles = sucursales_elegibles($db);
		$todas = $multi && puede_ver_todas_sucursales($db);
		$origen = $idCaja > 0 ? 'caja' : ($elegida > 0 && isset($elegibles[$elegida]) ? 'elegida'
			: ($elegida < 0 && $todas ? 'todas' : ($id > 0 ? 'intranet' : '')));
		$lista = array();
		foreach ($suc as $k => $n) $lista[] = array('id' => (int)$k, 'nombre' => $n);
		$listaElegir = array();
		foreach ($elegibles as $k => $n) $listaElegir[] = array('id' => (int)$k, 'nombre' => $n);
		return array(
			'multisucursal' => $multi,
			'id_sucursal' => $id,
			'nombre' => $id > 0 ? nombre_sucursal_base($db, $id) : '',
			'origen' => $origen,
			'puede_elegir' => $multi && count($elegibles) > 0,
			'puede_ver_todas' => $todas,
			'elegibles' => $listaElegir,
			'propias' => $multi ? sucursales_usuario_sesion($db) : array(),
			'id_sucursal_reportes' => sucursal_reporte($db),   // 0 = todas
			'sucursales' => $multi ? $lista : array(),
		);
	}

	private function ejecutar($accion, $soloPost = false)
	{
		$this->output->set_content_type('application/json', 'utf-8');
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			return $this->output->set_status_header(401)->set_output(json_encode(array('error' => 'Sesión expirada, vuelve a ingresar')));
		}
		if ($soloPost && $this->input->method() !== 'post') {
			return $this->output->set_status_header(405)->set_output(json_encode(array('error' => 'Método no permitido')));
		}
		try {
			$this->load->helper(array('tenant', 'sucursal_empresa'));
			$db = get_tenant_db($this);
			$db->db_debug = FALSE;
			$this->output->set_output(json_encode($accion($db)));
		} catch (Exception $e) {
			$code = $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 500;
			$this->output->set_status_header($code)->set_output(json_encode(array('error' => $e->getMessage())));
		} catch (Throwable $e) {
			log_message('error', 'SucursalTrabajo: ' . $e->getMessage() . ' en ' . basename($e->getFile()) . ':' . $e->getLine());
			$this->output->set_status_header(500)->set_output(json_encode(array('error' => 'Error interno del servidor. Revisa el registro (log).')));
		}
	}
}
