<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Versión que se ve en la esquina inferior (views/menuFooter.php, helpers/version_helper.php).
 * Se actualiza a mano en cada versión (no hay git hook que la cambie).
 */

$config['version'] = [
    'number' => '1.90.0',
    'commit' => '7fb15b1',
    'branch' => 'main',
    'date' => '2026-12-14 18:00:00',
    'build' => 300,
    'full' => '1.90.0+7fb15b1'
];
