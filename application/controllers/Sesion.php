<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * v1.84.0: señal de "sigo aquí" de las páginas abiertas (menuTop la manda cada minuto con Configuraciones > Un usuario en
 * un solo equipo encendida). La revisión la hace hooks/Permisos (sesion_unica_helper): si otro equipo tiene el usuario,
 * responde 401 y la página va al ingreso con el aviso. Aquí solo se contesta.
 */
class Sesion extends CI_Controller
{
	public function latido()
	{
		$this->output->set_content_type('application/json', 'utf-8')->set_output(json_encode(array('ok' => true)));
	}
}
