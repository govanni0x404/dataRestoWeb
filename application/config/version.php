<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Versión que se ve en la esquina inferior (views/menuFooter.php, helpers/version_helper.php).
 * Se actualiza a mano en cada versión (no hay git hook que la cambie).
 */

$config['version'] = [
    'number' => '1.79.2',
    'commit' => '2134d10',
    'branch' => 'main',
    'date' => '2026-12-11 12:00:00',
    'build' => 276,
    'full' => '1.79.2+2134d10'
];
