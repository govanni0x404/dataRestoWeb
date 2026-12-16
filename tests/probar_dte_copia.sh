#!/bin/bash
# v1.107.0: pruebas de facturación electrónica con el proveedor de MENTIRA (tests/dte_mock.php), en una copia de DataRestoWeb.
# Crea la copia, le pone un acceso de facturación ficticio (RUT demo 66666666-6), levanta el proveedor de mentira en 8098 y la
# web de prueba en CI_ENV=testing con application/config/testing/caja.php apuntando a él. Al salir borra todo (copia, config, procesos).
#   bash tests/probar_dte_copia.sh dte_renumerar_test.php dte_pendientes_test.php
RAIZ=/home/govanni/Escritorio/appRestoWeb
COPIA="prueba_dte_$$"; TMP="$(mktemp -d /tmp/resto-dte-XXXXXX)"
puerto() { python3 -c 'import socket; s=socket.socket(); s.bind(("127.0.0.1",0)); print(s.getsockname()[1])'; }
WEB=$(puerto); INTRA=$(puerto)
DICC="$RAIZ/application/cache/conexiones_tenant.php"; cp "$DICC" "$TMP/dicc.php"
PIDS=""
limpiar() {
	for p in $PIDS; do kill $p 2>/dev/null; done
	dropdb -h localhost -U postgres --if-exists "$COPIA"
	rm -rf "$RAIZ/application/config/testing" "$RAIZ/backups/localhost_$COPIA"
	cmp -s "$TMP/dicc.php" "$DICC" || cp "$TMP/dicc.php" "$DICC"
	rm -rf "$TMP" /tmp/dte_mock_modo /tmp/dte_mock_folio /tmp/dte_mock_ultimo
	echo "limpio"
}
trap limpiar EXIT
createdb -h localhost -U postgres "$COPIA"
pg_dump -h localhost -U postgres -Fc DataRestoWeb | pg_restore -h localhost -U postgres -d "$COPIA" --no-owner > /dev/null 2>&1
psql -h localhost -U postgres -d "$COPIA" -q -v ON_ERROR_STOP=1 -f "$RAIZ/tests/caja_control_prueba.sql" || exit 1
psql -h localhost -U postgres -d "$COPIA" -q -c "UPDATE configuracion SET usuario_dte = '66666666-6', clave_usuario_dte = 'clave-mock', terminal_dte = 'PRUEBA-MOCK', habilitar_facturacion_electronica = true, id_tdocumento_boleta_electronica = 1" || exit 1
mkdir -p "$RAIZ/application/config/testing"
cat > "$RAIZ/application/config/testing/caja.php" <<'P'
<?php
// TEMPORAL de la prueba (se borra al terminar)
require APPPATH . 'config/caja.php';
$config['caja_dte_url'] = 'http://localhost:8098/newDte/';
$config['caja_dte_url_datamaule'] = 'http://localhost:8098';
P
cd "$RAIZ"
php -S localhost:8098 tests/dte_mock.php > "$TMP/mock.log" 2>&1 & PIDS="$PIDS $!"
RESTO_PRUEBA_INTRANET=1 php -S "127.0.0.1:$INTRA" tests/intranet_rechaza.php > "$TMP/intra.log" 2>&1 & PIDS="$PIDS $!"
env CI_ENV=testing RESTO_CONEXION=2 MIPDV_APP_WEB_LOGIN_URL="http://127.0.0.1:$INTRA/AppWebLogin/index" MIPDV_APP_WEB_LOGIN_APIKEY=prueba-ficticia \
	RESTO_DEV_BASE="$COPIA" RESTO_DEV_CONEXION=99999999-9 php -S "127.0.0.1:$WEB" router.php > "$TMP/web.log" 2>&1 & PIDS="$PIDS $!"
for i in $(seq 1 50); do curl -s -o /dev/null "http://127.0.0.1:$WEB/index.php/Login?normal=1" && break; sleep 0.2; done
export PRUEBA_PSQL="psql -h localhost -U postgres -d $COPIA" PRUEBA_CLAVE_ADMIN=clave-bateria
for t in "$@"; do echo "=== $t"; php "tests/$t" "http://127.0.0.1:$WEB/index.php" COPIA; done
grep -i "error\|fatal" "$TMP/web.log" | grep -v "favicon" | tail -5
