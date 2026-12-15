<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Versión que se ve en la esquina inferior (views/menuFooter.php, helpers/version_helper.php).
 * Se actualiza a mano en cada versión (no hay git hook que la cambie).
 */

$config['version'] = [
    'number' => '1.98.1',
    'commit' => '010d24a',
    'branch' => 'main',
    'date' => '2026-12-15 22:00:00',
    'build' => 316,
    'full' => '1.98.1+010d24a'
];
