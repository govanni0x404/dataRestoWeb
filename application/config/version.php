<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Versión que se ve en la esquina inferior (views/menuFooter.php, helpers/version_helper.php).
 * Se actualiza a mano en cada versión (no hay git hook que la cambie).
 */

$config['version'] = [
    'number' => '1.109.1',
    'commit' => '12d6047',
    'branch' => 'main',
    'date' => '2026-12-16 21:00:00',
    'build' => 333,
    'full' => '1.109.1+12d6047'
];
