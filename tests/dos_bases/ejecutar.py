#!/usr/bin/env python3
"""Mismo RUT, dos bases, una sucursal por base. Todo se crea en un PostgreSQL temporal.

Uso: python3 tests/dos_bases/ejecutar.py --respaldo /ruta/copia.dump
No usa la configuración ni el PostgreSQL de la instalación. Conserva resultados en /tmp.
"""
import argparse
import os
from pathlib import Path
import shutil
import socket
import subprocess
import tempfile
import time
import urllib.request

REPO = Path(__file__).resolve().parents[2]
PRUEBAS = Path(__file__).resolve().parent


def puerto_libre():
    with socket.socket() as sock:
        sock.bind(('127.0.0.1', 0))
        return sock.getsockname()[1]


def navegador():
    elegido = os.environ.get('NAVEGADOR')
    if elegido and Path(elegido).is_file():
        return elegido
    cache = Path.home() / '.cache/ms-playwright'
    for patron in ('chromium_headless_shell-*/chrome-headless-shell-linux64/chrome-headless-shell',
                   'chromium-*/chrome-linux64/chrome', 'chromium-*/chrome-linux/chrome'):
        rutas = sorted(cache.glob(patron), reverse=True)
        if rutas:
            return str(rutas[0])
    return shutil.which('chromium') or shutil.which('google-chrome')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--respaldo', required=True, type=Path)
    parser.add_argument('--pg-bin', type=Path, default=Path('/usr/lib/postgresql/16/bin'))
    parser.add_argument('--sin-navegador', action='store_true', help='Solo integración HTTP y SQL')
    args = parser.parse_args()
    if not args.respaldo.is_file():
        parser.error('No existe el respaldo indicado')
    if not (args.pg_bin / 'initdb').is_file():
        parser.error('Indica la carpeta de PostgreSQL con --pg-bin')
    chrome = navegador()
    if not args.sin_navegador and not chrome:
        parser.error('Indica NAVEGADOR=/ruta/a/chromium o usa --sin-navegador')

    root = Path(tempfile.mkdtemp(prefix='resto-dos-bases-'))
    (root / 'entorno-aislado').touch()
    ports = set()
    while len(ports) < 4:
        ports.add(puerto_libre())
    pg, web, mock, debug = ports
    # Entorno explícito: no heredar credenciales, URLs ni configuración de producción.
    env = {k: os.environ[k] for k in ('PATH', 'HOME', 'LANG', 'MANUAL_CAPTURAS') if k in os.environ}   # MANUAL_CAPTURAS: capturas del manual (v1.103.0)
    env.update(DOS_BASES_RAIZ=str(root), DOS_BASES_PG_PORT=str(pg),
               DOS_BASES_WEB_PORT=str(web), DOS_BASES_CHROME_PORT=str(debug),
               PHP_CLI_SERVER_WORKERS='1', NAVEGADOR=chrome or '')
    config = {
        'RESTO_CONEXION': '1', 'CI_ENV': 'production',
        'RESTO_BASE_URL': f'http://127.0.0.1:{web}/',
        'MIPDV_DB_LOCALHOST_HOSTNAME': '127.0.0.1', 'MIPDV_DB_LOCALHOST_PORT': str(pg),
        'MIPDV_DB_LOCALHOST_USERNAME': os.environ.get('USER', 'govanni'),
        'MIPDV_DB_LOCALHOST_PASSWORD': 'ficticia', 'MIPDV_DB_LOCALHOST_DB_DEBUG': '0',
        'MIPDV_APP_WEB_LOGIN_URL': f'http://127.0.0.1:{mock}/AppWebLogin/index',
        'MIPDV_APP_WEB_LOGIN_APIKEY': 'prueba-ficticia',
        'MIPDV_VALIDAR_CLIENTE_URL': f'http://127.0.0.1:{mock}/validarCliente',
        'MIPDV_VALIDAR_CLIENTE_URL_RESPALDO': f'http://127.0.0.1:{mock}/validarCliente',
        'validar_cliente_legacy_user': 'prueba', 'validar_cliente_legacy_pass': 'prueba',
        'RESTO_ENCRYPTION_KEY': 'a' * 64, 'RESTO_DTE_TOKEN_KEY': 'b' * 64,
    }
    env.update(config)
    env['DOS_BASES_PG_USER'] = config['MIPDV_DB_LOCALHOST_USERNAME']
    procs, logs, iniciado = [], [], False
    print(f'Entorno aislado y resultados: {root}', flush=True)

    def run(cmd, archivo, cwd=None):
        with (root / archivo).open('w') as output:
            resultado = subprocess.run([str(x) for x in cmd], cwd=cwd, env=env,
                                       stdout=output, stderr=subprocess.STDOUT)
        if resultado.returncode:
            raise RuntimeError(f'Falló {archivo}:\n{(root / archivo).read_text()}')

    def sql(base, texto):
        cmd = [args.pg_bin / 'psql', '-h', str(root), '-p', str(pg),
               '-U', env['DOS_BASES_PG_USER'], '-d', base, '-v', 'ON_ERROR_STOP=1', '-Atc', texto]
        r = subprocess.run([str(x) for x in cmd], env=env, text=True, capture_output=True)
        if r.returncode:
            raise RuntimeError(r.stderr)
        return r.stdout

    def iniciar(cmd, nombre, cwd=None):
        log = (root / nombre).open('w')
        logs.append(log)
        procs.append(subprocess.Popen([str(x) for x in cmd], cwd=cwd, env=env,
                                      stdout=log, stderr=subprocess.STDOUT))

    try:
        # Copiar únicamente archivos versionados; incluir los cambios locales que se están probando.
        archivos = subprocess.check_output(['git', 'ls-files', '-z'], cwd=REPO).decode().split('\0')
        for nombre in archivos:
            origen, destino = REPO / nombre, root / 'web' / nombre
            if nombre and origen.is_file():
                destino.parent.mkdir(parents=True, exist_ok=True)
                shutil.copy2(origen, destino)
        for carpeta in ('application/cache', 'application/logs', 'sesiones'):
            (root / 'web' / carpeta).mkdir(parents=True, exist_ok=True)
        (root / 'web' / '.env.php').write_text('<?php exit; ?>\n' + '\n'.join(f'{k}={v}' for k, v in config.items()))
        run([args.pg_bin / 'initdb', '-D', root / 'pg', '-A', 'trust', '--no-locale', '-E', 'UTF8'], 'initdb.log')
        run([args.pg_bin / 'pg_ctl', '-D', root / 'pg', '-l', root / 'postgres.log',
             '-o', f'-p {pg} -k {root} -h 127.0.0.1', 'start'], 'inicio-pg.log')
        iniciado = True
        run([args.pg_bin / 'createdb', '-h', root, '-p', pg, '-U', env['DOS_BASES_PG_USER'], 'sucursal_x'], 'crear-x.log')
        run([args.pg_bin / 'pg_restore', '-h', root, '-p', pg, '-U', env['DOS_BASES_PG_USER'],
             '-d', 'sucursal_x', '--no-owner', '--no-privileges', args.respaldo.resolve()], 'restaurar.log')
        run(['php', 'index.php', 'despliegue', 'esquema', 'localhost', 'sucursal_x'], 'migraciones.log', root / 'web')
        run([args.pg_bin / 'createdb', '-h', root, '-p', pg, '-U', env['DOS_BASES_PG_USER'],
             '-T', 'sucursal_x', 'sucursal_y'], 'crear-y.log')
        for base, sid, label in [('sucursal_x', 901, 'X'), ('sucursal_y', 902, 'Y')]:
            presentes = sql(base, 'SELECT (EXISTS(SELECT 1 FROM usuario WHERE id_usuario=1) AND '
                            'EXISTS(SELECT 1 FROM producto WHERE id_producto=6) AND '
                            'EXISTS(SELECT 1 FROM receta WHERE id_receta=1) AND '
                            'EXISTS(SELECT 1 FROM insumo WHERE id_insumo=1))::int').strip()
            if presentes != '1':
                raise RuntimeError('El respaldo necesita usuario 1, producto 6, receta 1 e insumo 1 (ver docs/PRUEBAS-DOS-BASES.md).')
            sql(base, f"""
                DELETE FROM empresa_sucursal WHERE id_sucursal_intranet <> {sid};
                UPDATE empresa_sucursal SET vigente=true, nombre_sucursal='SUCURSAL {label} PRUEBA';
                UPDATE control_caja SET vigente=(COALESCE(id_sucursal_intranet,id_sucursal)={sid});
                UPDATE control_caja SET id_bodega=1,id_lprecio=1 WHERE vigente;
                UPDATE empresa SET rut_empresa=76123456,dv_empresa='7',
                    razon_social='EMPRESA FICTICIA DOS BASES',nombre_fantasia='LOCAL {label} PRUEBA',mail='';
                UPDATE configuracion SET id_bodega_venta=1;
                UPDATE stock_insumo SET cantidad_entrada=1000,cantidad_salida=0,saldo=1000;
            """)
        iniciar(['php', '-S', f'127.0.0.1:{mock}', PRUEBAS / 'intranet.php'], 'intranet.log')
        iniciar(['php', '-d', f'session.save_path={root}/web/sesiones', '-S',
                 f'127.0.0.1:{web}', 'router.php'], 'web.log', root / 'web')
        for _ in range(100):
            try:
                urllib.request.urlopen(f'http://127.0.0.1:{web}/Login?normal=1', timeout=1).close()
                break
            except OSError:
                time.sleep(.1)
        else:
            raise RuntimeError('El servidor web no inició')
        run(['php', PRUEBAS / 'flujo.php', f'http://127.0.0.1:{web}/index.php', 'COPIA'], 'integracion.txt')
        print((root / 'integracion.txt').read_text().splitlines()[-1], flush=True)
        if not args.sin_navegador:
            run(['node', PRUEBAS / 'navegador.mjs'], 'navegador.txt')
            print((root / 'navegador.txt').read_text().splitlines()[-1], flush=True)
        run(['php', REPO / 'tests/conexion_sucursal_test.php'], 'logica.txt')
        print((root / 'logica.txt').read_text().splitlines()[-1], flush=True)
        print('Pruebas terminadas. Registros, capturas y copias conservados en', root, flush=True)
    finally:
        for proceso in procs:
            proceso.terminate()
        for proceso in procs:
            try:
                proceso.wait(timeout=5)
            except subprocess.TimeoutExpired:
                proceso.kill()
                proceso.wait()
        for log in logs:
            log.close()
        if iniciado:
            run([args.pg_bin / 'pg_ctl', '-D', root / 'pg', '-m', 'fast', 'stop'], 'detener-pg.log')


if __name__ == '__main__':
    main()
