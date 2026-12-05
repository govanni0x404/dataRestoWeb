<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Versión que se ve en la esquina inferior (views/menuFooter.php, helpers/version_helper.php).
 * Se actualiza a mano en cada versión (no hay git hook que la cambie).
 */

$config['version'] = [
    'number' => '1.64.0',
    'commit' => '27c5474',
    'branch' => 'main',
    'date' => '2026-12-05 15:00:00',
    'build' => 215,
    'full' => '1.64.0+27c5474'
];
