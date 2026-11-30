<?php
defined('BASEPATH') or exit('No direct script access allowed');

class MaparienciaMesas extends CI_Model
{
    const ESTADOS = [
        'libre' => ['nombre' => 'Libre', 'color' => '#ffffff'],
        'ocupada' => ['nombre' => 'Con pedido', 'color' => '#2563eb'],
        'demora' => ['nombre' => 'Demorada', 'color' => '#c98a12', 'minutos' => 60],
        'critica' => ['nombre' => 'Crítica', 'color' => '#b83a2a', 'minutos' => 120],
        'bloqueada' => ['nombre' => 'Bloqueada', 'color' => '#ede8e1'],
        // v1.54.0: mesa libre bloqueada por una reserva (antes un lila muy suave, casi igual a Libre)
        'reservada' => ['nombre' => 'Reservada', 'color' => '#6d28d9'],
    ];

    public function obtener($db, $disponible)
    {
        $guardado = [];
        if ($disponible) {
            $consulta = $db->query('SELECT apariencia_mesas_web FROM configuracion ORDER BY id_configuracion LIMIT 1');
            if ($consulta && ($fila = $consulta->row())) {
                $guardado = json_decode((string)$fila->apariencia_mesas_web, true) ?? [];
            }
        }

        try {
            return $this->validar($guardado, true);
        } catch (InvalidArgumentException $e) {
            return $this->validar([], true);
        }
    }

    public function guardar($db, $datos)
    {
        $ajustes = $this->validar($datos);
        if (!$db->query('UPDATE configuracion SET apariencia_mesas_web = ?::jsonb
            WHERE id_configuracion = (SELECT id_configuracion FROM configuracion ORDER BY id_configuracion LIMIT 1)',
            [json_encode($ajustes)])) {
            throw new RuntimeException('No se pudieron guardar los ajustes de mesas.');
        }
        if ($db->affected_rows() !== 1) {
            throw new RuntimeException('No se encontró la configuración de la empresa.');
        }
    }

    private function validar($datos, $usarValoresIniciales = false)
    {
        $ajustes = ['colores' => [], 'minutos' => []];
        foreach (self::ESTADOS as $id => $estado) {
            $color = $datos['colores'][$id] ?? ($usarValoresIniciales ? $estado['color'] : '');
            if (!is_string($color) || !preg_match('/^#[0-9a-f]{6}$/iD', $color)) {
                throw new InvalidArgumentException('Elige un color válido para el estado ' . $estado['nombre'] . '.');
            }
            $ajustes['colores'][$id] = strtolower($color);
            if (isset($estado['minutos'])) {
                $minutos = filter_var($datos['minutos'][$id] ?? ($usarValoresIniciales ? $estado['minutos'] : null),
                    FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 9999]]);
                if ($minutos === false) {
                    throw new InvalidArgumentException('Ingresa entre 1 y 9999 minutos para el estado ' . $estado['nombre'] . '.');
                }
                $ajustes['minutos'][$id] = $minutos;
            }
        }
        if ($ajustes['minutos']['critica'] <= $ajustes['minutos']['demora']) {
            throw new InvalidArgumentException('El tiempo de mesa crítica debe ser mayor que el de mesa demorada.');
        }
        return $ajustes;
    }

    public function coloresTexto($colores)
    {
        $textos = [];
        foreach ($colores as $estado => $hex) {
            $canal = static function ($inicio) use ($hex) {
                $valor = hexdec(substr($hex, $inicio, 2)) / 255;
                return $valor <= 0.04045 ? $valor / 12.92 : pow(($valor + 0.055) / 1.055, 2.4);
            };
            $luminancia = 0.2126 * $canal(1) + 0.7152 * $canal(3) + 0.0722 * $canal(5);
            // Se elige el mayor contraste entre blanco y negro.
            $textos[$estado] = $luminancia > 0.179 ? '#000000' : '#ffffff';
        }
        return $textos;
    }
}
