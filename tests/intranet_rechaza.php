<?php
/**
 * Intranet simulada que rechaza todo ingreso (15-12-2026). La usa tests/bateria_copia.sh para que api_movil_test.php
 * pruebe "login con datos malos: 401" sin llamar nunca a la intranet real. Solo responde si la levantó ese script.
 */
if (getenv('RESTO_PRUEBA_INTRANET') !== '1') { http_response_code(404); exit; }
http_response_code(401);
header('Content-Type: application/json');
echo json_encode(array('ok' => false, 'mensaje' => 'Usuario o clave incorrectos (intranet simulada)'));
