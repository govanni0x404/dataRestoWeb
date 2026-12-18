<?php
defined('BASEPATH') or exit('No direct script access allowed');

class CierresDeCaja extends CI_Controller
{
    function __construct()
    {
        parent::__construct();
        $this->load->model(array('McierresDeCaja'));
    }

    public function index()
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }
        $data = array(
            'nombreUsuario' => $this->session->userdata('nombre_usuario'),
        );
        $this->load->view('menuTop.php', $data);
        $this->load->view('cierresdecaja/cierresdecaja.php');
        $this->load->view('menuFooter.php');
        // v1.122.1 (pedido del usuario: "al presionar Ticket no la arroja automáticamente"): el cliente del agente de
        // impresión del equipo, como en la Caja, para que el ticket del cierre salga directo a la impresora
        $this->load->model('Mcaja');
        $this->load->view('caja/impresionLocal.php', array('impresion_local' => $this->impresionLocalVista()));
        $opc = array();
        try { $opc = $this->Mcaja->opciones(); } catch (Exception $e) {}
        $this->load->view('cierresdecaja/js.php', array('cierre_con_imagen' => !empty($opc['documentos_navegador'])));
    }

    /** Dirección, clave y firma del agente de impresión del equipo (igual que Caja::impresionLocalVista). */
    private function impresionLocalVista()
    {
        $this->config->load('impresion_local', true);
        $this->load->library('Imagen_impresion');
        return array(
            'url' => (string)$this->config->item('impresion_local_url', 'impresion_local'),
            'clave' => (string)$this->config->item('impresion_local_clave', 'impresion_local'),
            'firma_imagen' => $this->imagen_impresion->firma(),
        );
    }

    /** Papel de este equipo (el que eligió en la Caja) o el de Configuraciones > Impresión de documentos (58 u 80). */
    private function papelCierre()
    {
        $papel = $this->input->get('papel') ?: $this->input->cookie('caja_papel');
        if (!$papel) $papel = $this->Mcaja->opciones()['formato_papel'];
        return (int)$papel === 58 ? 58 : 80;
    }

    /**
     * v1.122.1: Ticket del cierre directo a la impresora del cierre (la de la caja), como al cerrar en la Caja.
     * POST id_caja. Devuelve {local, destino, operaciones} para el agente de este equipo; sin impresora configurada,
     * {navegador: true} (la pantalla abre el ticket con el cuadro de impresión). Solo cajas cerradas que el usuario puede ver.
     */
    public function imprimirCierre()
    {
        $this->output->set_content_type('application/json', 'utf-8');
        $responder = function ($codigo, $datos) { $this->output->set_status_header($codigo)->set_output(json_encode($datos)); };
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) return $responder(401, array('error' => 'Sesión expirada, vuelve a ingresar'));
        if ($this->input->method() !== 'post') return $responder(405, array('error' => 'Método no permitido'));
        $idCaja = (int)$this->input->post('id_caja');
        $ids = $idCaja > 0 ? $this->cajasPermitidas(array($idCaja)) : array();
        if ($ids === null) return $responder(403, array('error' => 'Solo puedes ver el cierre de tus propias cajas ya cerradas.'));
        $this->load->model('Mcaja');
        $datos = $ids ? $this->Mcaja->datosCierre($idCaja, true) : null;
        if (!$datos) return $responder(404, array('error' => 'La caja ' . $idCaja . ' no existe'));
        if (empty($datos['cerrada'])) return $responder(409, array('error' => 'La caja ' . $idCaja . ' sigue abierta: el ticket del cierre sale cuando se cierre.'));
        $destino = $this->Mcaja->destinoCierre();
        if (!$destino) return $responder(200, array('ok' => false, 'navegador' => true, 'detalle' => 'No hay impresora de la caja en Configuraciones'));
        $papel = $this->papelCierre();
        $ancho = $papel == 58 ? 28 : 40;   // como lo convierte Escpos_operaciones (igual que Caja::imprimirCierre con local=1)
        $this->load->library(array('Ticket_impresion', 'Escpos_operaciones'));
        return $responder(200, array('ok' => false, 'local' => true, 'navegador' => false,
            'destino' => array('nombre' => $destino['nombre'], 'ip' => $destino['ip'], 'puerto' => $destino['puerto'],
                'ruta_windows' => $destino['ruta_windows'], 'sin_impresion' => !empty($destino['sin_impresion'])),
            'operaciones' => Escpos_operaciones::convertir($this->ticket_impresion->cierre($datos, $papel, $ancho), $ancho)));
    }

    public function tableCierresDeCaja()
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }
        $desde = $this->input->post('desde');
        $hasta = $this->input->post('hasta');
        echo json_encode($this->McierresDeCaja->tableCierresDeCaja($desde, $hasta));
    }

    /**
     * v1.62.0 (pedido del usuario): el informe del cierre en PDF se arma con los mismos datos que el ticket del cierre
     * (Mcaja::datosCierre): sistema / rendido / diferencia por forma de pago, cuadre del efectivo, ventas por documento,
     * productos por familia con su costo y ganancia estimada, ingresos y retiros, anulaciones, propinas y atención por
     * garzón e inventario. Logo actual de Datamaule (antes salía el logo viejo). Con listaCajas: consolidado de varias.
     */
    public function cierreCajaPDF()
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url());
        }
        $idCaja = (int)$this->input->post('id_caja');
        $listadoCajas = (string)$this->input->post('listaCajas');
        $this->load->model('Mcaja');
        $ids = $idCaja > 0 ? array($idCaja) : array_values(array_filter(array_map('intval', explode(',', $listadoCajas))));
        $ids = $this->cajasPermitidas($ids);
        if ($ids === null) {
            set_status_header(403);
            echo 'Solo puedes ver el cierre de tus propias cajas ya cerradas.';
            return;
        }
        if ($idCaja > 0) {
            $datos = $ids ? $this->Mcaja->datosCierre($idCaja, true) : null;
        } else {
            $datos = $ids ? $this->Mcaja->datosCierreVarias($ids) : null;
        }
        if (!$datos) {
            echo 'No se encontraron datos de la caja para generar el reporte.';
            return;
        }
        $this->load->library('Cierre_pdf');
        $pdf = $this->cierre_pdf->generar($datos, array(
            'desde' => (string)$this->input->post('desde'),
            'hasta' => (string)$this->input->post('hasta'),
            'version' => function_exists('app_version_short') ? app_version_short() : '',
        ));
        $nombre = $idCaja > 0 ? 'Cierre de caja N ' . $idCaja . '.pdf' : 'Cierre de caja consolidado.pdf';
        $this->output->set_content_type('application/pdf')
            ->set_header('Content-Disposition: inline; filename="' . $nombre . '"')
            ->set_output($pdf);
    }

    /**
     * v1.121.0 (pedido del usuario: "no me sale para reimprimir el cierre"): el ticket del cierre, el mismo de la Caja
     * (views/caja/cierre_ticket.php), para reimprimirlo desde Consultas > Cierres de caja. Con ?imprimir=1 abre el cuadro
     * de impresión del navegador. Solo cajas cerradas que el usuario puede ver (las mismas que el PDF).
     */
    public function cierreTicket($idCaja = 0)
    {
        $idCaja = (int)$idCaja;
        $ids = $idCaja > 0 ? $this->cajasPermitidas(array($idCaja)) : array();
        if ($ids === null) show_error('Solo puedes ver el cierre de tus propias cajas ya cerradas.', 403);
        $this->load->model('Mcaja');
        $datos = $ids ? $this->Mcaja->datosCierre($idCaja, true) : null;
        if (!$datos) show_404();
        if (empty($datos['cerrada'])) show_error('La caja ' . $idCaja . ' sigue abierta: el ticket del cierre sale cuando se cierre.', 409);
        // El papel de este equipo (el que eligió en la Caja) o el de Configuraciones > Impresión de documentos (58 u 80)
        $papel = $this->input->get('papel') ?: $this->input->cookie('caja_papel');
        if (!$papel) $papel = $this->Mcaja->opciones()['formato_papel'];
        $datos['papel'] = (int)$papel === 58 ? 58 : 80;
        $this->load->view('caja/cierre_ticket.php', $datos);
    }

    /**
     * v1.64.0: qué cajas puede ver quien pide el PDF. El PDF también se abre desde la Caja (permiso compartido):
     * - con el reporte Cierres de caja: las cajas de la sucursal de los reportes (multisucursal), abiertas o cerradas;
     * - solo con la Caja: una sola caja, suya y ya cerrada (antes veía cualquier caja, incluso lo esperado de su caja
     *   abierta, y eso rompía el cierre ciego). null = sin permiso para lo pedido.
     */
    private function cajasPermitidas(array $ids)
    {
        if (!$ids) return array();
        $this->load->helper(array('tenant', 'permisos_web', 'sucursal_empresa'));
        $db = get_tenant_db($this);
        // v1.72.1: tu propia caja ya cerrada siempre se ve (al cerrar en la Caja, la caja podía ser de otra sucursal que
        // la de los reportes y salía "Solo puedes ver el cierre de tus propias cajas")
        if (count($ids) === 1) {
            $c = $db->query('SELECT c.id_usuario, (c.cerrada IS TRUE) AS cerrada FROM caja c WHERE c.id_caja = ?' . reporte_caja_filtro_sql($db, 'c.id_caja'), array((int)$ids[0]))->row();
            if ($c && ($c->cerrada === 't' || $c->cerrada === true) && (int)$c->id_usuario === (int)$this->session->userdata('id_usuario')) return $ids;
        }
        if (permiso_web($this, 'CierresDeCaja')) {
            $filas = $db->query('SELECT c.id_caja FROM caja c WHERE c.id_caja IN ?' . reporte_caja_filtro_sql($db, 'c.id_caja'),
                array(array_map('intval', $ids)))->result();
            $ok = array_map(function ($f) { return (int)$f->id_caja; }, $filas);
            if (count($ok) === count(array_unique($ids))) return $ok;
            // Las que faltan: si existen son de otra sucursal (sin permiso); si no existen, "no se encontraron datos"
            $otras = $db->query('SELECT count(*) AS n FROM caja WHERE id_caja IN ?', array(array_map('intval', $ids)))->row();
            return ($otras && (int)$otras->n > count($ok)) ? null : $ok;
        }
        return null;   // solo con la Caja: únicamente su caja cerrada (revisado arriba)
    }
}
