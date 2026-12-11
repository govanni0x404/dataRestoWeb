<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * v1.77.1: pantalla Mesas > Garzones. Los garzones son filas de la tabla usuario (como en el POS): rol GARZON,
 * esgarzon = true, con su PIN de 4 números para el equipo de garzones (controllers/Garzon.php) y la sucursal donde
 * trabajan (usuario_sucursal_web; sin fila = todas). La clave (usuario.clave) queda como está: la usa la app del celular.
 * El PIN nunca sale al navegador: solo si tiene o no.
 */
class Mgarzones extends CI_Model
{
	private function conexion()
	{
		$this->load->helper(array('tenant', 'garzones', 'sucursal_empresa'));
		$db = get_tenant_db($this);
		if (!garzon_columnas($db)) throw new Exception('Falta actualizar la base (módulo de garzones). Cierra sesión y vuelve a entrar.', 409);
		$db->db_debug = FALSE;   // los errores se responden como aviso (y sin el PIN en el detalle)
		return $db;
	}

	private function q($db, $sql, $p = array())
	{
		$r = $db->query($sql, $p);
		if ($r === false) throw new Exception('No se pudo completar la operación en la base de datos', 500);
		return $r;
	}

	/** El rol de los garzones (tabla rol, "GARZON" en las bases del POS). 0 si no hay. */
	private function rolGarzon($db)
	{
		$r = $this->q($db, "SELECT id_rol FROM rol WHERE upper(nombre_rol) LIKE '%GARZ%' ORDER BY id_rol LIMIT 1")->row();
		return $r ? (int)$r->id_rol : 0;
	}

	/** ¿El usuario se maneja en esta pantalla? (garzón por rol, por marca o porque ya tiene PIN; nunca gerencia ni DATAMAULE) */
	private function sqlEsGarzon($db)
	{
		$rol = $this->rolGarzon($db);
		return "(u.id_rol IS DISTINCT FROM 1 AND upper(trim(u.nombre_usuario)) <> 'DATAMAULE'
			AND (u.esgarzon IS TRUE OR u.pin_garzon_web IS NOT NULL" . ($rol ? ' OR u.id_rol = ' . $rol : '') . '))';
	}

	public function datos()
	{
		$db = $this->conexion();
		$sucursales = sucursales_base($db);
		$multi = count($sucursales) > 1 && suc_columna($db, 'usuario_sucursal_web', 'id_sucursal_intranet');
		$asig = array();
		if ($multi) {
			foreach ($this->q($db, 'SELECT id_usuario, id_sucursal_intranet AS s FROM usuario_sucursal_web')->result() as $f) {
				if (isset($sucursales[(int)$f->s])) $asig[(int)$f->id_usuario][] = (int)$f->s;
			}
		}
		$garzones = array();
		foreach ($this->q($db, 'SELECT u.id_usuario, u.nombre_usuario, (u.pin_garzon_web IS NOT NULL) AS tiene_pin, (u.vigente IS NOT FALSE) AS vigente,
				COALESCE(r.nombre_rol, \'\') AS rol
			FROM usuario u LEFT JOIN rol r ON r.id_rol = u.id_rol
			WHERE ' . $this->sqlEsGarzon($db) . '
			ORDER BY (u.vigente IS NOT FALSE) DESC, u.nombre_usuario')->result() as $u) {
			$ids = isset($asig[(int)$u->id_usuario]) ? $asig[(int)$u->id_usuario] : array();
			$garzones[] = array('id' => (int)$u->id_usuario, 'nombre' => trim((string)$u->nombre_usuario), 'rol' => trim((string)$u->rol),
				'tiene_pin' => $u->tiene_pin === true || $u->tiene_pin === 't', 'vigente' => $u->vigente === true || $u->vigente === 't',
				'sucursales' => $ids, 'sucursal' => $ids ? implode(', ', array_map(function ($s) use ($sucursales) { return $sucursales[$s]; }, $ids)) : ($multi ? 'Todas' : ''));
		}
		$lista = array();
		if ($multi) foreach ($sucursales as $id => $n) $lista[] = array('id' => (int)$id, 'nombre' => $n);
		return array('garzones' => $garzones, 'sucursales' => $lista, 'activo' => garzon_config($db)['activo'], 'hay_rol' => $this->rolGarzon($db) > 0);
	}

	/**
	 * Crea o edita un garzón. $p: id (0 = nuevo), nombre, pin, pin2 (vacío al editar = se conserva), id_sucursal
	 * (0 = todas; solo con varias sucursales), vigente ('1'/'0').
	 */
	public function guardar($p, $idUsuarioModifica)
	{
		$db = $this->conexion();
		$id = (int)($p['id'] ?? 0);
		$nombre = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string)($p['nombre'] ?? ''))), 'UTF-8');
		$pin = trim((string)($p['pin'] ?? ''));
		$vigente = (string)($p['vigente'] ?? '1') !== '0';
		if ($nombre === '') throw new Exception('Escribe el nombre del garzón', 400);
		if (mb_strlen($nombre) > 50) throw new Exception('El nombre es demasiado largo (máximo 50 letras)', 400);
		if ($nombre === 'DATAMAULE') throw new Exception('El nombre DATAMAULE es reservado para los técnicos de Datamaule', 400);
		if ($id > 0 && !$this->q($db, 'SELECT 1 FROM usuario u WHERE u.id_usuario = ? AND ' . $this->sqlEsGarzon($db), array($id))->row()) {
			throw new Exception('Ese garzón ya no existe. Recarga la página.', 404);
		}
		if ($id <= 0 && $pin === '') throw new Exception('Escribe el PIN de 4 números del garzón', 400);
		if ($pin !== '') {
			if (!garzon_pin_valido($pin)) throw new Exception('El PIN debe tener exactamente 4 números', 400);
			if (trim((string)($p['pin2'] ?? '')) !== $pin) throw new Exception('Los PIN no coinciden: escríbelo igual las dos veces', 400);
			if ($this->q($db, 'SELECT 1 FROM usuario WHERE pin_garzon_web = ? AND id_usuario <> ?', array($pin, $id))->row()) {
				throw new Exception('Ese PIN no se puede usar: elige otro', 409);
			}
		}
		if ($this->q($db, 'SELECT 1 FROM usuario WHERE upper(trim(nombre_usuario)) = ? AND id_usuario <> ?', array($nombre, $id))->row()) {
			throw new Exception('Ya existe un usuario con ese nombre: usa otro (por ejemplo con el apellido)', 409);
		}
		$sucursales = sucursales_base($db);
		$multi = count($sucursales) > 1 && suc_columna($db, 'usuario_sucursal_web', 'id_sucursal_intranet');
		$idSuc = (int)($p['id_sucursal'] ?? 0);
		if ($multi && $idSuc > 0 && !isset($sucursales[$idSuc])) throw new Exception('La sucursal elegida no existe. Recarga la página.', 400);

		$db->trans_begin();
		try {
			if ($id > 0) {
				$set = array('nombre_usuario' => $nombre, 'vigente' => $vigente);
				if ($pin !== '') $set['pin_garzon_web'] = $pin;
				$db->where('id_usuario', $id);
				if (!$db->update('usuario', $set)) throw new Exception($this->errorBase($db), 409);
			} else {
				$rol = $this->rolGarzon($db);
				if (!$rol) throw new Exception('No existe el rol GARZON en esta base. Avísale a Datamaule.', 409);
				// El POS y los scripts crean usuarios con número propio: el contador puede quedar atrás y repetir un número.
				// Se pone al día con el número más alto antes de crear (nunca retrocede).
				$this->q($db, "SELECT setval(s, GREATEST((SELECT COALESCE(max(id_usuario), 1) FROM usuario), COALESCE(pg_sequence_last_value(s::regclass), 1)))
					FROM (SELECT pg_get_serial_sequence('public.usuario', 'id_usuario') AS s) x WHERE s IS NOT NULL");
				$ok = $db->insert('usuario', array('nombre_usuario' => $nombre, 'clave' => null, 'id_rol' => $rol, 'esgarzon' => true,
					'esadmin' => false, 'vigente' => $vigente, 'pin_garzon_web' => $pin));
				if (!$ok) throw new Exception($this->errorBase($db), 409);
				$id = (int)$db->insert_id('usuario_id_usuario_seq');
			}
			if ($multi) {
				// Una sucursal o todas (sin fila): el garzón trabaja en un local, como acordamos (decisión del 11-12-2026)
				$this->q($db, 'DELETE FROM usuario_sucursal_web WHERE id_usuario = ?', array($id));
				if ($idSuc > 0) {
					$this->q($db, 'INSERT INTO usuario_sucursal_web (id_usuario, id_sucursal_intranet, id_usuario_modifica, fecha_modificacion) VALUES (?, ?, ?, now())',
						array($id, $idSuc, (int)$idUsuarioModifica));
				}
			}
			$db->trans_commit();
		} catch (Exception $e) {
			$db->trans_rollback();
			throw $e;
		}
		log_message('info', "[GARZONES] garzón $id ($nombre) guardado por usuario $idUsuarioModifica" . ($pin !== '' ? ' (PIN nuevo)' : ''));
		return array('ok' => true, 'id' => $id) + $this->datos();
	}

	/** El error de la base sin mostrar el PIN de nadie. */
	private function errorBase($db)
	{
		$m = (string)($db->error()['message'] ?? '');
		if (stripos($m, 'ux_usuario_pin_garzon_web') !== false) return 'Ese PIN no se puede usar: elige otro';
		if (stripos($m, 'usuario_nombre_usuario_key') !== false) return 'Ya existe un usuario con ese nombre';
		log_message('error', 'Garzones: no se pudo grabar: ' . preg_replace('/\(pin_garzon_web\)=\(\d+\)/', '(pin_garzon_web)=(****)', $m));
		return 'No se pudo grabar el garzón';
	}
}
