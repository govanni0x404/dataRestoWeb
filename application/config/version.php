<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Versión que se ve en la esquina inferior (views/menuFooter.php, helpers/version_helper.php).
 * Se actualiza a mano en cada versión (no hay git hook que la cambie).
 */

$config['version'] = [
    'number' => '1.115.0',
    'commit' => 'a4032a2',
    'branch' => 'main',
    'date' => '2026-12-17 18:00:00',
    'build' => 350,
    'full' => '1.115.0+a4032a2'
];
