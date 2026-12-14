<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Usuario extends CI_Controller
{
    function __construct()
    {
        parent::__construct();
        $this->load->model(array('Musuarios'));
    }

    public function index()
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url());
        }
        $data = array(
            'nombreUsuario' => $this->session->userdata('nombre_usuario'),
        );
        $this->load->view('menuTop.php', $data);
        $this->load->view('usuarios/usuarios.php');
        $this->load->view('menuFooter.php');
        $this->load->view('usuarios/listadoUsuarios.php');
        $this->load->view('usuarios/jsNuevoUsuario.php');
        $this->load->view('funciones.php');
    }

    public function ListadoDeUsuarios()
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url());
        }

        try {
            $resultado = $this->Musuarios->ListadoDeUsuarios();
            echo json_encode($resultado);
        } catch (Exception $e) {
            log_message('error', 'Usuario::listado: ' . $e->getMessage() . ' en ' . basename($e->getFile()) . ':' . $e->getLine());   // v1.80.0
            echo json_encode(array(
                'error' => true,
                'message' => $e->getMessage()
            ));
        }
    }

    public function grabarNuevoUsuario()
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url());
        }

        $d = $this->input->post('prod');
        if (!is_array($d)) { // sin datos del formulario: no se graba nada
        	echo json_encode(array('error' => 'Datos incompletos'));
        	return;
        }
        $id = intval($d['id_usuario'] ?? 0);
        $vigente_bool = (($d['vigente'] ?? '') === 'true' || ($d['vigente'] ?? '') === true || ($d['vigente'] ?? '') === 't');

        $miData = array(
            'nombre_usuario' => trim((string)($d['nombre_usuario'] ?? '')),
            'clave' => trim((string)($d['clave_usuario'] ?? '')),
            'id_rol' => intval($d['id_rol'] ?? 0),
            'vigente' => $vigente_bool
        );

        $err = $this->validarUsuario($id, $miData, $id <= 0);
        if ($err !== '') {
            echo json_encode(array('error' => $err));
            return;
        }

        if ($id > 0) {
            // Edición por la ruta antigua: no se tocan esadmin/esgarzon (antes se dejaban en false)
            $r = $this->Musuarios->editarUsuario($id, $miData);
        } else {
            $miData['esadmin'] = false;
            $miData['esgarzon'] = false;
            $r = $this->Musuarios->grabarNuevoUsuario(0, $miData);
        }
        echo json_encode($r);
    }

    public function editarUsuario()
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url());
        }

        $d = $this->input->post('prod');
        if (!is_array($d) || intval($d['id_usuario'] ?? 0) <= 0) {
            echo json_encode(array('error' => 'Datos incompletos'));
            return;
        }
        $id = intval($d['id_usuario']);

        // Convertir vigente a boolean
        $vigente_value = $d['vigente'] ?? '';
        $vigente_bool = ($vigente_value === 'true' || $vigente_value === true || $vigente_value === 't');

        // Datos que ahora sí se pueden editar
        $miData = array(
            'nombre_usuario' => trim((string)($d['nombre_usuario'] ?? '')),
            'clave'          => trim((string)($d['clave_usuario'] ?? '')),
            'vigente'        => $vigente_bool
        );
        // Sin rol elegido (combo aún sin cargar) se conserva el rol actual en vez de grabar id_rol = 0
        if (intval($d['id_rol'] ?? 0) > 0) {
            $miData['id_rol'] = intval($d['id_rol']);
        }

        $err = $this->validarUsuario($id, $miData, false);
        if ($err !== '') {
            echo json_encode(array('error' => $err));
            return;
        }

        $r = $this->Musuarios->editarUsuario($id, $miData);
        echo json_encode($r);
    }

    /**
     * 14-11-2026: reglas para crear/editar usuarios (antes se grababa lo que llegara).
     *  - Nombre y clave obligatorios; en edición, clave vacía = se conserva la actual.
     *  - El rol debe existir en la tabla rol.
     *  - Solo gerencia (rol 1) puede dar el rol 1, editar a un usuario de gerencia o cambiar su propio rol.
     * Deja $data listo para grabar (quita la clave vacía en edición). Devuelve '' si está bien o el mensaje de error.
     */
    private function validarUsuario($id, array &$data, $esNuevo)
    {
        $this->load->helper('tenant');
        $db = get_tenant_db($this);
        $miRol = (int)$this->session->userdata('id_rol');
        $miId = (int)$this->session->userdata('id_usuario');

        if ($data['nombre_usuario'] === '') return 'El nombre de usuario es obligatorio';
        // v1.65.2: el nombre DATAMAULE abre Respaldos y Migraciones (Configuraciones::esDatamaule). Solo el propio DATAMAULE
        // crea, renombra o modifica un usuario con ese nombre; nadie más puede ponérselo a otro ni tocar el suyo.
        if (strtoupper(trim((string)$this->session->userdata('nombre_usuario'))) !== 'DATAMAULE') {
            if (!$esNuevo) {
                $nombreActual = $db->query('SELECT nombre_usuario FROM usuario WHERE id_usuario = ?', array((int)$id))->row();
                if ($nombreActual && strtoupper(trim((string)$nombreActual->nombre_usuario)) === 'DATAMAULE') {
                    return 'El usuario DATAMAULE solo lo puede modificar el propio DATAMAULE';
                }
            }
            if (strtoupper(trim($data['nombre_usuario'])) === 'DATAMAULE') return 'El nombre DATAMAULE es reservado para los técnicos de Datamaule';
        }
        if (mb_strlen($data['nombre_usuario']) > 50) return 'El nombre de usuario es demasiado largo';
        if ($data['clave'] === '') {
            if ($esNuevo) return 'La clave es obligatoria';
            unset($data['clave']);   // edición sin clave nueva: se conserva la actual
        } else {
            // 14-11-2026: la clave nueva se escribe dos veces (la pantalla ya no muestra la actual)
            $confirmar = trim((string)($this->input->post('prod')['clave_confirmar'] ?? $data['clave']));
            if ($confirmar !== $data['clave']) return 'Las claves no coinciden';
            if (mb_strlen($data['clave']) < 4) return 'La clave debe tener al menos 4 caracteres';
            // usuario.clave es única (la app de garzones identifica al usuario solo por la clave). Se revisa antes de
            // grabar: el error de la base traía la clave del otro usuario en el detalle. No se dice de quién es.
            if ($db->query('SELECT 1 FROM usuario WHERE clave = ? AND id_usuario <> ?', array($data['clave'], (int)$id))->row()) {
                return 'Esa clave no se puede usar: elige otra';
            }
        }
        $errPin = $this->validarPin($db, $id, $data, $esNuevo);
        if ($errPin !== '') return $errPin;
        if ($db->query('SELECT 1 FROM usuario WHERE upper(trim(nombre_usuario)) = upper(?) AND id_usuario <> ?',
            array($data['nombre_usuario'], (int)$id))->row()) {
            return 'Ya existe un usuario con ese nombre';
        }

        $actual = null;
        if (!$esNuevo) {
            $actual = $db->query('SELECT id_usuario, id_rol FROM usuario WHERE id_usuario = ?', array((int)$id))->row();
            if (!$actual) return 'El usuario no existe';
        }

        if (array_key_exists('id_rol', $data)) {
            $rol = (int)$data['id_rol'];
            if ($rol <= 0) return 'Debe elegir un rol';
            if (!$db->query('SELECT 1 FROM rol WHERE id_rol = ?', array($rol))->row()) return 'El rol elegido no existe';
        }

        if ($miRol !== 1) {
            if (isset($data['id_rol']) && (int)$data['id_rol'] === 1) return 'Solo gerencia puede asignar el rol de gerencia';
            if ($actual && (int)$actual->id_rol === 1) return 'Solo gerencia puede modificar a un usuario de gerencia';
            if ($actual && (int)$actual->id_usuario === $miId && isset($data['id_rol']) && (int)$data['id_rol'] !== (int)$actual->id_rol) {
                return 'No puede cambiar su propio rol';
            }
        }
        return '';
    }

    /**
     * v1.77.0: PIN de garzón (4 números) para entrar en el equipo de garzones (controllers/Garzon.php). Es aparte de la
     * clave (la clave la usa la app de garzones del celular). Vacío en edición = se conserva el actual; "Quitar PIN" lo
     * borra. Único en la empresa: si ya lo tiene otro usuario no se dice de quién es. Sin la migración no se toca.
     */
    private function validarPin($db, $id, array &$data, $esNuevo)
    {
        $this->load->helper('garzones');
        if (!garzon_columnas($db)) return '';
        $d = $this->input->post('prod');
        $pin = trim((string)($d['pin_garzon'] ?? ''));
        $quitar = in_array($d['quitar_pin'] ?? '', array('1', 'true', 't', true), true);
        if ($quitar && !$esNuevo) { $data['pin_garzon_web'] = null; return ''; }
        if ($pin === '') return '';   // nuevo sin PIN: no entra como garzón; edición: se conserva
        if (!garzon_pin_valido($pin)) return 'El PIN de garzón debe tener exactamente 4 números';
        if (trim((string)($d['pin_confirmar'] ?? '')) !== $pin) return 'Los PIN de garzón no coinciden';
        if ($db->query('SELECT 1 FROM usuario WHERE pin_garzon_web = ? AND id_usuario <> ?', array($pin, (int)$id))->row()) {
            return 'Ese PIN no se puede usar: elige otro';
        }
        $data['pin_garzon_web'] = $pin;
        return '';
    }

    public function ListadoRoles()
    {
        $this->load->helper('tenant'); $db = get_tenant_db($this);

        $query = $db->query("SELECT id_rol, nombre_rol FROM rol ORDER BY nombre_rol ASC");

        echo json_encode($query->result());
    }

    // ==================== v1.93.0: sesiones abiertas (un usuario en un solo equipo) ====================
    // Antes en Configuraciones > Sesiones (v1.84.0). La regla se aplica siempre (helpers/sesion_unica_helper.php).
    // Solo gerencia (esta pantalla es sensible: hooks/Permisos).

    private function soloGerenciaSesiones()
    {
        if ((int)$this->session->userdata('id_rol') !== 1) throw new Exception('Solo gerencia puede ver y cerrar las sesiones abiertas', 403);
        $this->load->helper(array('tenant', 'sesion_unica'));
        $db = get_tenant_db($this);
        $q = $db->query("SELECT count(*) AS n FROM information_schema.tables WHERE table_schema = 'public' AND table_name = 'sesion_usuario_web'");
        if (!$q || (int)$q->row()->n === 0) throw new Exception('Falta actualizar la base (un usuario en un solo equipo). Cierra sesión y vuelve a entrar.', 409);
        return $db;
    }

    /** Usuarios abiertos ahora (con señal en los últimos minutos), con su equipo y desde cuándo. */
    public function sesionesAbiertas()
    {
        $this->responderJson(function () {
            $db = $this->soloGerenciaSesiones();
            $min = (int)SESION_UNICA_MINUTOS;
            $mia = (string)$this->session->userdata('sesion_unica_clave');
            $filas = $db->query("SELECT s.id_usuario, COALESCE(u.nombre_usuario, 'Usuario ' || s.id_usuario) AS nombre, s.equipo, s.ip, s.clave,
                    to_char(s.inicio, 'DD-MM-YYYY HH24:MI') AS desde, to_char(s.ultima_senal, 'HH24:MI') AS senal
                FROM sesion_usuario_web s LEFT JOIN usuario u ON u.id_usuario = s.id_usuario
                WHERE s.ultima_senal > now() - interval '$min minutes' AND s.clave NOT LIKE 'cerrada%'
                ORDER BY nombre")->result();
            $lista = array();
            foreach ($filas as $f) {
                $lista[] = array('id_usuario' => (int)$f->id_usuario, 'nombre' => (string)$f->nombre, 'equipo' => (string)$f->equipo, 'ip' => (string)$f->ip,
                    'desde' => (string)$f->desde, 'senal' => (string)$f->senal, 'este' => $mia !== '' && hash_equals((string)$f->clave, $mia));
            }
            return array('sesiones' => $lista, 'minutos' => $min);
        });
    }

    /** Cierra la sesión de un usuario en el equipo que la tiene (sale con un aviso en su próxima acción). */
    public function cerrarSesionUsuario()
    {
        $this->responderJson(function () {
            $db = $this->soloGerenciaSesiones();
            $id = (int)$this->input->post('id_usuario');
            if ($id <= 0) throw new Exception('Falta el usuario', 400);
            $f = $db->query('SELECT clave FROM sesion_usuario_web WHERE id_usuario = ?', array($id))->row();
            $mia = (string)$this->session->userdata('sesion_unica_clave');
            if ($f && $mia !== '' && hash_equals((string)$f->clave, $mia)) throw new Exception('Esa es tu propia sesión: para cerrarla usa Cerrar sesión.', 409);
            // Se marca "cerrada" y vencida: el equipo que la tenía sale con un aviso; cualquier otro equipo ya puede entrar
            $db->query("UPDATE sesion_usuario_web SET clave = 'cerrada-' || md5(random()::text), ultima_senal = now() - interval '1 day' WHERE id_usuario = ?", array($id));
            log_message('info', 'Sesión única: ' . $this->session->userdata('nombre_usuario') . ' cerró la sesión del usuario ' . $id);
            return array('ok' => true);
        }, true);
    }

    private function responderJson($accion, $soloPost = false)
    {
        $this->output->set_content_type('application/json', 'utf-8');
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            return $this->output->set_status_header(401)->set_output(json_encode(array('error' => 'Sesión expirada, vuelve a ingresar')));
        }
        if ($soloPost && $this->input->method() !== 'post') {
            return $this->output->set_status_header(405)->set_output(json_encode(array('error' => 'Método no permitido')));
        }
        try {
            $this->output->set_output(json_encode($accion()));
        } catch (Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 500;
            $this->output->set_status_header($code)->set_output(json_encode(array('error' => $e->getMessage())));
        } catch (Throwable $e) {
            log_message('error', 'Usuario sesiones: ' . $e->getMessage() . ' en ' . basename($e->getFile()) . ':' . $e->getLine());
            $this->output->set_status_header(500)->set_output(json_encode(array('error' => 'Error interno del servidor. Revisa el registro (log).')));
        }
    }
}
