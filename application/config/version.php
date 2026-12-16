<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Versión que se ve en la esquina inferior (views/menuFooter.php, helpers/version_helper.php).
 * Se actualiza a mano en cada versión (no hay git hook que la cambie).
 */

$config['version'] = [
    'number' => '1.106.0',
    'commit' => 'fc4ca6a',
    'branch' => 'main',
    'date' => '2026-12-15 23:00:00',
    'build' => 325,
    'full' => '1.106.0+fc4ca6a'
];
