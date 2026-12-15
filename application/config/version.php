<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Versión que se ve en la esquina inferior (views/menuFooter.php, helpers/version_helper.php).
 * Se actualiza a mano en cada versión (no hay git hook que la cambie).
 */

$config['version'] = [
    'number' => '1.98.0',
    'commit' => 'faff6ba',
    'branch' => 'main',
    'date' => '2026-12-15 21:00:00',
    'build' => 315,
    'full' => '1.98.0+faff6ba'
];
