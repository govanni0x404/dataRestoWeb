#!/usr/bin/env python3
"""
Servidor de correo de PRUEBA (v1.65.4). No manda nada a internet: guarda cada correo recibido como un archivo .eml.

    python3 tests/smtp_prueba.py PUERTO CARPETA [CLAVE]

- Acepta AUTH LOGIN / AUTH PLAIN; si se da CLAVE, solo esa clave entra (cualquier otra responde 535, como un servidor
  real con la clave mala). Sin STARTTLS: el sistema debe usar un puerto que no sea 465 ni 587 (ej. 2525).
- Lo usa tests/correo_test.php.
"""
import base64
import os
import socketserver
import sys
import time

PUERTO = int(sys.argv[1])
CARPETA = sys.argv[2]
CLAVE = sys.argv[3] if len(sys.argv) > 3 else None
os.makedirs(CARPETA, exist_ok=True)


class Sesion(socketserver.StreamRequestHandler):
    def decir(self, texto):
        self.wfile.write((texto + "\r\n").encode())

    def linea(self):
        l = self.rfile.readline()
        return l.decode("utf-8", "replace").rstrip("\r\n") if l else None

    def handle(self):
        self.decir("220 prueba ESMTP")
        autenticado = CLAVE is None
        de, para = "", []
        while True:
            l = self.linea()
            if l is None:
                return
            cmd = l.upper()
            if cmd.startswith("EHLO") or cmd.startswith("HELO"):
                self.decir("250-prueba")
                self.decir("250-AUTH PLAIN LOGIN")
                self.decir("250 HELP")
            elif cmd.startswith("AUTH LOGIN"):
                self.decir("334 VXNlcm5hbWU6")
                self.linea()
                self.decir("334 UGFzc3dvcmQ6")
                clave = base64.b64decode(self.linea() or "").decode("utf-8", "replace")
                autenticado = CLAVE is None or clave == CLAVE
                self.decir("235 ok" if autenticado else "535 Incorrect authentication data")
            elif cmd.startswith("AUTH PLAIN"):
                partes = l.split(" ", 2)
                dato = partes[2] if len(partes) > 2 else (self.decir("334 ") or self.linea())
                clave = base64.b64decode(dato or "").split(b"\0")[-1].decode("utf-8", "replace")
                autenticado = CLAVE is None or clave == CLAVE
                self.decir("235 ok" if autenticado else "535 Incorrect authentication data")
            elif cmd.startswith("MAIL FROM"):
                if not autenticado:
                    self.decir("530 Authentication required")
                    continue
                de, para = l[10:].strip(), []
                self.decir("250 ok")
            elif cmd.startswith("RCPT TO"):
                para.append(l[8:].strip())
                self.decir("250 ok")
            elif cmd == "DATA":
                self.decir("354 sigue")
                cuerpo = []
                while True:
                    x = self.linea()
                    if x is None or x == ".":
                        break
                    cuerpo.append(x[1:] if x.startswith("..") else x)
                nombre = os.path.join(CARPETA, "%d.eml" % int(time.time() * 1000000))
                with open(nombre, "w", encoding="utf-8") as f:
                    f.write("X-Prueba-De: %s\nX-Prueba-Para: %s\n" % (de, ", ".join(para)))
                    f.write("\n".join(cuerpo))
                self.decir("250 guardado")
            elif cmd == "QUIT":
                self.decir("221 chao")
                return
            else:
                self.decir("250 ok")


class Servidor(socketserver.ThreadingMixIn, socketserver.TCPServer):
    allow_reuse_address = True
    daemon_threads = True


Servidor(("127.0.0.1", PUERTO), Sesion).serve_forever()
