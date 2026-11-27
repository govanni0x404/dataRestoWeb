<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Migration_apariencia_mesas_web extends CI_Migration
{
    public function up()
    {
        if (!$this->db->query('ALTER TABLE public.configuracion ADD COLUMN IF NOT EXISTS apariencia_mesas_web jsonb')) {
            throw new RuntimeException('No se pudo agregar la configuración de apariencia de mesas.');
        }
    }

    public function down()
    {
        // Se conservan los ajustes al volver a una versión anterior.
    }
}
