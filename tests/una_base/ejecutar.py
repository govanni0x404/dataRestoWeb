#!/usr/bin/env python3
"""Un RUT, una base y dos sucursales con usuarios y bodegas separados. Todo se crea en un PostgreSQL temporal.

Uso: python3 tests/una_base/ejecutar.py --respaldo /ruta/copia.dump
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
    parser.add_argument('--respaldo', type=Path)
    parser.add_argument('--pg-bin', type=Path, default=Path('/usr/lib/postgresql/16/bin'))
    parser.add_argument('--mantener', action='store_true', help='Conservar servidores para diagnóstico hasta Ctrl+C')
    parser.add_argument('--repetir-navegador', type=Path, help='Repetir navegador en un entorno mantenido')
    parser.add_argument('--repetir', type=Path, help='Repetir integración sobre un entorno mantenido')
    parser.add_argument('--sin-navegador', action='store_true', help='Solo integración HTTP y SQL')
    args = parser.parse_args()
    if args.repetir_navegador:
        import json
        env = json.loads((args.repetir_navegador / 'entorno.json').read_text())
        env['NAVEGADOR'] = navegador() or ''
        subprocess.run([str(args.pg_bin / 'psql'), '-h', env['MULTI_RAIZ'], '-p', env['MULTI_PG_PORT'], '-U', env['MULTI_PG_USER'], '-d', 'multisucursal_prueba', '-v', 'ON_ERROR_STOP=1', '-c', 'DELETE FROM sesion_usuario_web; UPDATE caja SET cerrada=true WHERE cerrada IS FALSE'], env=env, check=True, stdout=subprocess.DEVNULL)
        raise SystemExit(subprocess.call(['node', str(PRUEBAS / 'navegador.mjs')], env=env))
    if args.repetir:
        import json
        env = json.loads((args.repetir / 'entorno.json').read_text())
        raise SystemExit(subprocess.call(['php', str(PRUEBAS / 'flujo.php'), f"http://127.0.0.1:{env['MULTI_WEB_PORT']}/index.php", 'COPIA'], env=env))
    if not args.respaldo or not args.respaldo.is_file():
        parser.error('No existe el respaldo indicado')
    if not (args.pg_bin / 'initdb').is_file():
        parser.error('Indica la carpeta de PostgreSQL con --pg-bin')
    chrome = navegador()
    if not args.sin_navegador and not chrome:
        parser.error('Indica NAVEGADOR=/ruta/a/chromium o usa --sin-navegador')

    root = Path(tempfile.mkdtemp(prefix='resto-multisucursal-'))
    (root / 'entorno-aislado').touch()
    ports = set()
    while len(ports) < 4:
        ports.add(puerto_libre())
    pg, web, mock, debug = ports
    # Entorno explícito: no heredar credenciales, URLs ni configuración de producción.
    env = {k: os.environ[k] for k in ('PATH', 'HOME', 'LANG', 'MANUAL_CAPTURAS') if k in os.environ}   # MANUAL_CAPTURAS: capturas del manual (v1.103.0)
    env.update(MULTI_RAIZ=str(root), MULTI_PG_PORT=str(pg),
               MULTI_WEB_PORT=str(web), MULTI_CHROME_PORT=str(debug),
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
    env['MULTI_PG_USER'] = config['MIPDV_DB_LOCALHOST_USERNAME']
    import json
    (root / 'entorno.json').write_text(json.dumps(env))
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
               '-U', env['MULTI_PG_USER'], '-d', base, '-v', 'ON_ERROR_STOP=1', '-Atc', texto]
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
        run([args.pg_bin / 'createdb', '-h', root, '-p', pg, '-U', env['MULTI_PG_USER'], 'multisucursal_prueba'], 'crear-x.log')
        run([args.pg_bin / 'pg_restore', '-h', root, '-p', pg, '-U', env['MULTI_PG_USER'],
             '-d', 'multisucursal_prueba', '--no-owner', '--no-privileges', args.respaldo.resolve()], 'restaurar.log')
        run(['php', 'index.php', 'despliegue', 'esquema', 'localhost', 'multisucursal_prueba'], 'migraciones.log', root / 'web')
        run([args.pg_bin / 'psql', '-h', root, '-p', pg, '-U', env['MULTI_PG_USER'],
             '-d', 'multisucursal_prueba', '-v', 'ON_ERROR_STOP=1', '-f', PRUEBAS / 'datos.sql'], 'datos.log')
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
            sql('multisucursal_prueba', 'DELETE FROM sesion_usuario_web; UPDATE caja SET cerrada=true WHERE cerrada IS FALSE')
            run(['node', PRUEBAS / 'navegador.mjs'], 'navegador.txt')
            print((root / 'navegador.txt').read_text().splitlines()[-1], flush=True)
        run(['php', REPO / 'tests/conexion_sucursal_test.php'], 'logica.txt')
        print((root / 'logica.txt').read_text().splitlines()[-1], flush=True)
        print('Pruebas terminadas. Registros, capturas y copias conservados en', root, flush=True)
    finally:
        if args.mantener:
            print('Entorno conservado para diagnóstico en ' + str(root), flush=True)
            try:
                import signal
                signal.pause()
            except KeyboardInterrupt:
                pass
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
