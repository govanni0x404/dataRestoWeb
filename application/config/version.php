<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Versión que se ve en la esquina inferior (views/menuFooter.php, helpers/version_helper.php).
 * Se actualiza a mano en cada versión (no hay git hook que la cambie).
 */

$config['version'] = [
    'number' => '1.92.0',
    'commit' => '08d9b1b',
    'branch' => 'main',
    'date' => '2026-12-14 20:00:00',
    'build' => 303,
    'full' => '1.92.0+08d9b1b'
];
