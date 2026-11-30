<?php
defined('BASEPATH') or exit('No direct script access allowed');

/** Contexto de la operación en la misma conexión y transacción que modifica el stock. */
function kardex_contexto($db, $origen, $idUsuario, $referencia = null)
{
    $contexto = json_encode(array(
        'origen' => $origen,
        'usuario' => (int)$idUsuario,
        'referencia' => $referencia === null ? null : (int)$referencia,
    ), JSON_THROW_ON_ERROR);
    if ($db->query("SELECT set_config('resto.kardex', ?, true)", array($contexto)) === false) {
        throw new RuntimeException('No se pudo iniciar el registro de stock.');
    }
}
