<?php
defined('BASEPATH') or exit('No direct script access allowed');

class AparienciaMesas extends CI_Controller
{
    public function index()
    {
        $this->load->helper('tenant');
        $this->load->model('MaparienciaMesas');
        $db = get_tenant_db($this);
        $db->db_debug = false;
        $disponible = $db->field_exists('apariencia_mesas_web', 'configuracion');
        $error = '';
        $ingresados = [];
        if ($this->input->method() === 'post') {
            $ingresados = $this->input->post();
            try {
                if (!$disponible) {
                    throw new RuntimeException('Actualiza la base de datos para guardar la apariencia de las mesas.');
                }
                $this->MaparienciaMesas->guardar($db, $ingresados);
                $this->session->set_flashdata('apariencia_mesas_guardada', 'Cambios guardados.');
                redirect('AparienciaMesas', 'location', 303);
            } catch (InvalidArgumentException $e) {
                $this->output->set_status_header(422);
                $error = $e->getMessage();
            } catch (RuntimeException $e) {
                $this->output->set_status_header(409);
                $error = $e->getMessage();
            }
        }

        $this->load->view('menuTop.php', ['nombreUsuario' => $this->session->userdata('nombre_usuario')]);
        $this->load->view('aparienciaMesas', [
            'estados' => MaparienciaMesas::ESTADOS,
            'ajustes' => $this->MaparienciaMesas->obtener($db, $disponible),
            'ingresados' => $ingresados,
            'disponible' => $disponible,
            'error' => $error,
            'aviso' => $this->session->flashdata('apariencia_mesas_guardada'),
        ]);
        $this->load->view('menuFooter.php');
    }
}
