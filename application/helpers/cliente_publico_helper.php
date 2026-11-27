<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Identifica al receptor de venta al público. Caja usa el primer cliente
 * cuando no hay uno configurado. Se incluyen los dos RUT genéricos históricos.
 */
function cliente_publico_condicion($db, $alias)
{
    $primerCliente = '(SELECT MIN(id_cliente) FROM cliente)';
    $idPublico = $db->field_exists('id_cliente_publico', 'configuracion')
        ? "COALESCE((SELECT NULLIF(id_cliente_publico, 0) FROM configuracion LIMIT 1), $primerCliente)"
        : $primerCliente;

    return "(COALESCE($alias.id_cliente = $idPublico, false) OR COALESCE($alias.rut IN (6666666, 66666666), false))";
}

function cliente_es_publico($db, $idCliente)
{
    $condicion = cliente_publico_condicion($db, 'c');
    return (int)$idCliente > 0 && (bool)$db->query(
        "SELECT 1 FROM cliente c WHERE c.id_cliente = ? AND $condicion",
        array((int)$idCliente)
    )->row();
}
