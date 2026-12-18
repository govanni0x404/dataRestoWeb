<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Versión que se ve en la esquina inferior (views/menuFooter.php, helpers/version_helper.php).
 * Se actualiza a mano en cada versión (no hay git hook que la cambie).
 */

$config['version'] = [
    'number' => '1.122.1',
    'commit' => 'de6f060',
    'branch' => 'main',
    'date' => '2026-12-18 17:00:00',
    'build' => 366,
    'full' => '1.122.1+de6f060'
];
