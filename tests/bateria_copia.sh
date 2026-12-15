#!/usr/bin/env bash
# Batería completa de DataRestoWeb sobre una COPIA de la base, con datos ficticios (15-12-2026, v1.97.0).
#
#   bash tests/bateria_copia.sh              copia de DataRestoWeb en el PostgreSQL local (16)
#   bash tests/bateria_copia.sh --pg10       copia en un PostgreSQL 10 de Docker (el del servidor)
#   bash tests/bateria_copia.sh --base OTRA  copia de otra base local
#
# Qué hace, en orden:
#   1. Copia la base (nunca toca la original) y le carga tests/caja_control_prueba.sql (productos, menú, agregados,
#      receta, cocinero, agente de impresión y clave de administración ficticios).
#   2. Levanta la web de prueba y una intranet simulada que rechaza todo (tests/intranet_rechaza.php), en puertos libres.
#   3. Aplica las migraciones (como al entrar) y corre php tests/todas.php URL COPIA.
#   4. Al final (pase lo que pase) detiene lo que levantó, borra la copia, su respaldo automático y el contenedor, y
#      deja application/cache/conexiones_tenant.php como estaba.
# Termina con 0 si todas las pruebas pasaron.
set -u
RAIZ="$(cd "$(dirname "$0")/.." && pwd)"
ORIGEN=DataRestoWeb
PG10=0
while [ $# -gt 0 ]; do
	case "$1" in
		--pg10) PG10=1; shift ;;
		--base) ORIGEN="$2"; shift 2 ;;
		*) echo "Opción desconocida: $1"; exit 2 ;;
	esac
done
COPIA="prueba_bateria_$$"
TMP="$(mktemp -d /tmp/resto-bateria-XXXXXX)"
puerto_libre() { python3 -c 'import socket; s=socket.socket(); s.bind(("127.0.0.1",0)); print(s.getsockname()[1])'; }
WEB=$(puerto_libre); INTRA=$(puerto_libre); PGP=$(puerto_libre)
CONTENEDOR="resto_bateria_pg10_$$"
DICC="$RAIZ/application/cache/conexiones_tenant.php"
[ -f "$DICC" ] && cp "$DICC" "$TMP/conexiones_tenant.php"

detener_puerto() { for p in $(ss -ltnp 2>/dev/null | grep ":$1 " | grep -o 'pid=[0-9]*' | cut -d= -f2 | sort -u); do kill "$p" 2>/dev/null; done; }
limpiar() {
	echo; echo "Limpiando..."
	detener_puerto "$WEB"; detener_puerto "$INTRA"
	if [ "$PG10" = 1 ]; then docker rm -f "$CONTENEDOR" >/dev/null 2>&1; else dropdb -h localhost -U postgres --if-exists "$COPIA" 2>/dev/null; fi
	rm -rf "$RAIZ/backups/localhost_$COPIA" "$RAIZ/backups/127.0.0.1_$COPIA"
	if [ -f "$TMP/conexiones_tenant.php" ]; then cmp -s "$TMP/conexiones_tenant.php" "$DICC" || cp "$TMP/conexiones_tenant.php" "$DICC"; fi
	rm -rf "$TMP"
}
trap limpiar EXIT

if [ "$PG10" = 1 ]; then
	echo "1. PostgreSQL 10 en Docker (puerto $PGP) y copia de $ORIGEN"
	docker run -d --name "$CONTENEDOR" -e POSTGRES_HOST_AUTH_METHOD=trust -p "127.0.0.1:$PGP:5432" postgres:10 >/dev/null || exit 1
	for i in $(seq 1 60); do pg_isready -q -h 127.0.0.1 -p "$PGP" -U postgres && break; sleep 0.5; done; sleep 2
	PSQL="psql -h 127.0.0.1 -p $PGP -U postgres"
	$PSQL -qc "CREATE DATABASE $COPIA" || exit 1
	# PG 10 no conoce estas líneas del pg_dump 16; EXECUTE FUNCTION es EXECUTE PROCEDURE (si no se pierden los disparadores)
	pg_dump -h localhost -U postgres --no-owner --no-privileges "$ORIGEN" \
		| sed -e '/^SET default_table_access_method/d' -e '/^SET transaction_timeout/d' -e 's/EXECUTE FUNCTION/EXECUTE PROCEDURE/g' \
		| $PSQL -q -X -v ON_ERROR_STOP=1 -d "$COPIA" > "$TMP/restaurar.log" 2>&1 || { echo "No se pudo copiar la base (ver $TMP/restaurar.log)"; cat "$TMP/restaurar.log" | tail -5; exit 1; }
	BD_ENV="MIPDV_DB_LOCALHOST_HOSTNAME=127.0.0.1 MIPDV_DB_LOCALHOST_PORT=$PGP MIPDV_DB_LOCALHOST_USERNAME=postgres MIPDV_DB_LOCALHOST_PASSWORD=prueba"
else
	echo "1. Copia de $ORIGEN en el PostgreSQL local"
	PSQL="psql -h localhost -U postgres"
	createdb -h localhost -U postgres "$COPIA" || exit 1
	pg_dump -h localhost -U postgres -Fc "$ORIGEN" | pg_restore -h localhost -U postgres -d "$COPIA" --no-owner > "$TMP/restaurar.log" 2>&1
	BD_ENV=""
fi
$PSQL -d "$COPIA" -Atc "SELECT version()" | cut -c1-40
$PSQL -d "$COPIA" -q -v ON_ERROR_STOP=1 -f "$RAIZ/tests/caja_control_prueba.sql" || { echo "No se pudieron cargar los datos ficticios"; exit 1; }
echo "   Datos ficticios cargados"

echo "2. Web de prueba en http://127.0.0.1:$WEB e intranet simulada en $INTRA"
(cd "$RAIZ" && RESTO_PRUEBA_INTRANET=1 nohup php -S "127.0.0.1:$INTRA" tests/intranet_rechaza.php > "$TMP/intranet.log" 2>&1 &)
(cd "$RAIZ" && env $BD_ENV MIPDV_APP_WEB_LOGIN_URL="http://127.0.0.1:$INTRA/AppWebLogin/index" MIPDV_APP_WEB_LOGIN_APIKEY=prueba-ficticia \
	RESTO_DEV_BASE="$COPIA" RESTO_DEV_CONEXION=99999999-9 nohup php -S "127.0.0.1:$WEB" router.php > "$TMP/web.log" 2>&1 &)
for i in $(seq 1 50); do curl -s -o /dev/null "http://127.0.0.1:$WEB/index.php/Login?normal=1" && break; sleep 0.2; done
URL="http://127.0.0.1:$WEB/index.php"
cat > "$TMP/migrar.php" <<EOF
<?php
require '$RAIZ/tests/lib_pruebas.php';
entrar();
list(\$c, \$b) = pedir(BASE . '/Login/postLoginWarmup', array());
echo "   Migraciones: HTTP \$c " . substr(strip_tags(\$b), 0, 80) . "\n";
EOF
php "$TMP/migrar.php" "$URL"

echo "3. Batería completa"
cd "$RAIZ"
PRUEBA_PSQL="$PSQL -d $COPIA" PRUEBA_CLAVE_ADMIN=clave-bateria php tests/todas.php "$URL" COPIA
RES=$?
exit $RES
