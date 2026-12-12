<?php
// application/controllers/Configuracionesgenerales.php
defined('BASEPATH') OR exit('No direct script access allowed');

class Configuraciones extends CI_Controller {

    public function __construct() {
        parent::__construct();
        $this->load->model('Mconfiguraciones');
    }

    public function index() {
        $this->load->helper('tenant');

        $tenantDb = get_tenant_db($this);
        $data['conexion_actual'] = $this->session->userdata('nombre_conexion');
        $data['base_datos_actual'] = isset($tenantDb->database) ? $tenantDb->database : '';

        $this->Mconfiguraciones->asegurar_columnas_dte();
        $this->Mconfiguraciones->aplicar_defectos();
        $data['config'] = $this->Mconfiguraciones->get_configuracion();
        // Acceso facturación: tipo de autenticación, proveedor y si hay API Key guardada (nunca la API Key)
        $this->load->helper('dte_auth');
        $data['dte_auth'] = array(
            'tipo' => dte_auth_tipo($tenantDb),
            'proveedor' => dte_proveedor_actual($tenantDb),
            'token' => dte_auth_token_info($tenantDb),
            'columnas' => dte_auth_columnas_listas($tenantDb),
            'clave_cifrado' => dte_auth_clave_cifrado() !== '',
            'etiquetas' => dte_auth_etiquetas(),
            // v1.79.3: en esta base la columna es de otro sistema (número): no se cambia desde la web
            'tipo_editable' => dte_columna_texto($tenantDb, 'tipo_auth_dte'),
        );
        unset($data['config']['token_dte_enc']);
        // 19-11-2026: la clave de la API del programa de pago no se muestra; solo si hay una guardada
        $data['pago_electronico_tiene_clave'] = (string)($data['config']['pago_electronico_clave_api'] ?? '') !== '';
        unset($data['config']['pago_electronico_clave_api']);
        // 19-11-2026 (auditoría): la clave de administrador tampoco va en la página (se veía con "ver código fuente")
        $data['tiene_clave_admin'] = (string)($data['config']['pass_admin'] ?? '') !== '';
        unset($data['config']['pass_admin']);
        $data['documentos_dte'] = $this->Mconfiguraciones->get_documentos_dte();
        $data['empresa'] = $this->Mconfiguraciones->get_empresa();
        $data['bodegas'] = $this->Mconfiguraciones->get_bodegas();
        $data['opciones'] = $this->Mconfiguraciones->get_opciones($data['config']);
        // v1.21.0: "Probar gaveta" la abre por el agente de impresión de este equipo (config/impresion_local.php)
        $this->config->load('impresion_local', true);
        $data['impresion_local'] = array(
            'url' => (string)$this->config->item('impresion_local_url', 'impresion_local'),
            'clave' => (string)$this->config->item('impresion_local_clave', 'impresion_local'),
        );
        // 04-12-2026: las pestañas Respaldos y Migraciones son solo para el usuario DATAMAULE (técnicos de Datamaule)
        $data['es_datamaule'] = $this->esDatamaule();
        $this->load->helper('permisos_web');
        $data['es_superusuario'] = es_superusuario($this);   // v1.80.0: pestaña Registros
        // 05-12-2026 (multisucursal): la pestaña Sucursales solo con más de una sucursal de la intranet en esta base
        $this->load->helper('sucursal_empresa');
        $data['multisucursal'] = es_multisucursal($tenantDb);
        $this->load->view('menuTop.php', $data);
        $this->load->view('configuraciones/configuraciones', $data);
        $this->load->view('menuFooter.php');
        $this->load->view('configuraciones/js', $data);
    }

    public function obtenerConfiguracionesRestoWeb() {
        $this->load->helper('tenant'); 
        $this->db = get_tenant_db($this);
        // Solo lo que usan los reportes (cómo mostrar neto/IVA); nunca claves ni datos del SII
        echo json_encode($this->Mconfiguraciones->obtenerConfiguracionesRestoWeb());
    }

    /**
     * Consulta a Cloud Apps los folios disponibles de un tipo de documento.
     * Usa los datos del formulario (aunque no estén guardados) para poder probarlos antes.
     */
    public function obtenerFolios() {
        header('Content-Type: application/json');
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            http_response_code(401);
            echo json_encode(array('ok' => false, 'mensaje' => 'Sesión expirada'));
            return;
        }
        $this->load->model('Mdte');
        $this->load->helper(array('tenant', 'dte_auth'));
        // Con los datos de Acceso facturación de la pantalla (aunque no estén grabados). La API Key: la escrita
        // en la pantalla o, si se dejó vacía, la guardada.
        $proveedor = $this->input->post('proveedor') === '1' ? 'datamaule' : 'acierto';
        $tipoAuth = (string)$this->input->post('tipo_auth');
        if (!in_array($tipoAuth, dte_auth_tipos_validos(), true)) $tipoAuth = 'basic';
        $token = trim((string)$this->input->post('token'));
        if ($tipoAuth !== 'basic' && $token === '') {
            $token = dte_auth_token(get_tenant_db($this));
        }
        // 04-12-2026: con API Key el usuario no se pide (oculto): vacío = el RUT de esta empresa, como al emitir
        $usuarioDte = trim((string)$this->input->post('usuario'));
        if ($tipoAuth !== 'basic' && $usuarioDte === '') $usuarioDte = $this->Mdte->rutEmpresaDte(get_tenant_db($this));
        echo json_encode($this->Mdte->consultarFolios(
            $proveedor,
            $tipoAuth,
            $usuarioDte,
            (string)$this->input->post('clave'),
            $token,
            trim((string)$this->input->post('terminal')),
            (int)$this->input->post('tipo')
        ));
    }

    public function guardar() {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0 || (int)$this->session->userdata('id_rol') !== 1) {
            header('Content-Type: application/json');
            http_response_code(403);
            echo json_encode(['status' => 'error', 'mensaje' => 'Solo un administrador puede cambiar las configuraciones']);
            return;
        }
        $post = $this->input->post();
        $update_config = [];
        $update_empresa = [];

        // ==================== CONFIGURACION ====================
        // BOOLEANOS - Todos los checkboxes (nombres exactos según la BD).
        // Las opciones que la web no usa (Ver en caja, Precuentas, botón ver propina, propina en delivery, valor en comandas,
        // precios por sector, comisión, anfitriona, comensales, hora en productos, preguntar propina en pago,
        // cambio del costo de insumo, ordenar carta)
        // ya no están en la pantalla ni aquí, para que al grabar no se apaguen: quedan como estén en la base.
        $boolean_fields = [
            'calcular_valor_propina',
            'propina_en_venta_directa',
            'imprimir_comprobante_anulacion',
            'usar_correo_electronico',
            'informar_anulaciones_mail',
            'ver_ingresos_egresos_cierre_caja',
            'ver_creditos_a_clientes_cierre_caja',
            'ver_cortesias_cierre_caja',
            'ver_anulaciones_eliminaciones_cierre_caja',
            'mostrar_recaudacion_cierre_no_efectivo',
            'cierre_caja_manual',
            'imprimir_cierre_caja_impresora_termica',
            'requiere_cliente_descuento',
            'admin_anulacion_eliminacion',
            'admin_anular_venta_web',          // v1.25.3: clave de administrador por tipo de anulación (migración 20261121100000)
            'admin_devolucion_web',
            'admin_anular_espera_web',
            'admin_anular_producto_mesa_web',
            'admin_anular_pedido_mesa_web',
            'requerir_usuario_admin_credito',
            'requerir_usuario_admin_cortesia',
            'requerir_usuario_admin_descuento',
            'boton_apertura_caja_solo_admin',
            'abrir_gaveta_solo_por_pago_efectivo',   // v1.24.18: la gaveta se abre sola al cobrar (en efectivo o en todos)
            'permitir_retiro_fondo_fijo',
            'inventario_cierre_caja',
            'habilitar_facturacion_electronica',
            'imprimir_pdf_dte',
            'imprimir_copia_cedible',
            'enviar_dte_sii',
            'imprimir_comandas_app_forzar',  // 16-11-2026: también los que el celular manda sin pedir impresión
            'imprimir_comandas_app',  // 14-11-2026: la Caja web imprime las comandas de la app de garzones (solo si la columna existe)
            'impresion_texto_web',    // v1.40.0: imprimir en modo texto, más rápido (migración 20261126110000)
            'imprimir_numero_atencion_web',
            'comanda_dibujada_web',   // v1.60.0: comandas en texto con letra dibujada (servicio 3.0, migración 20261202120000)
            // 18-11-2026: impresion_local_caja y documentos_en_navegador ya no se graban: siempre encendidas (Mcaja::configuracion)
            'delivery_habilitado',    // 18-11-2026: pestaña Delivery en la Caja (migración 20261118100000)
            'usar_propina_web',       // v1.23.0: sin propina en nada (migración 20261120140000)
            'propinas_tarjeta_desde_caja',   // v1.85.0: las propinas con tarjeta salen del efectivo de la caja (migración 20261218100000)
            'propina_mesas_web',      // v1.23.0: propina al cobrar mesas
            'usar_comision_web',      // v1.24.1: comisión en el precio de los productos (migración 20261120160000)
            'agrupar_productos_web',  // v1.24.8: agrupar productos iguales en la Caja (migración 20261120170000)
            'usar_cocina_web',        // v1.29.0: pantalla de cocina (migración 20261121140000)
            'usar_reservas_web',      // v1.29.0: reservas de mesas
            'usar_integraciones_web', // v1.65.0: menú del tótem (Herramientas > Integraciones) (migración 20261205140000)
            'usar_monitor_cocina_web',  // v1.65.0: monitor de cocina (KDS) y la pestaña Comandas a cocina
            'stock_al_enviar_comanda_web',  // v1.52.0: insumos al enviar la comanda o al cobrar (migración 20261130100000)
            'cierre_sin_dte_pendiente_web',   // v1.61.0: no cerrar con documentos pendientes de envío al SII (migración 20261202150000)
            'produccion_sin_stock_web',  // v1.37.9: producir aunque no alcance el stock (migración 20261125100000)
            'promos_sushi_web',       // v1.36.0: botón Promos Sushi en la Carta (migración 20261124160000)
            'sushi_por_pieza_web',    // v1.32.0: promos de sushi por pieza (migración 20261123110000)
            'sushi_bases_web',        // v1.32.0: preguntar la base en las promos de sushi
            'sushi_salsas_web',       // v1.32.0: salsas aparte de los extras
            'esperas_anular_todas_web',  // v1.33.0: Ventas en espera > Anular todas (migración 20261124120000)
            'mesas_anular_varias_web',   // v1.33.0: Mesas > Anular varias mesas
            'agregados_extra_web',       // v1.35.0: agregados extra con costo (migración 20261124140000)
            'agregados_categorias_web',  // v1.35.0: categorías de agregados
            'usar_garzones_web',         // v1.77.0: módulo de garzones (migración 20261215100000)
            'garzon_volver_pin_web',     // v1.77.0: el equipo de garzones vuelve al PIN después de enviar el pedido
            'una_sesion_usuario_web',    // v1.84.0: un usuario abierto en un solo equipo (migración 20261217100000)
            'acepta',
            'acierto'
        ];

        // 14-11-2026: un checkbox sin marcar no viaja en el formulario. Antes, todo lo que no llegaba se grababa en false
        // (un envío con un solo campo apagaba 22 casillas). Ahora una casilla ausente solo se apaga si la pantalla avisó
        // que estaba en el formulario (_casillas); si no, queda como está en la base.
        $casillas = array_filter(array_map('trim', explode(',', (string)($post['_casillas'] ?? ''))));
        foreach ($boolean_fields as $f) {
            if (isset($post[$f])) {
                $v = strtolower(trim((string)$post[$f]));
                $update_config[$f] = !in_array($v, array('0', 'false', 'f', 'off', 'no'), true);
            } elseif (in_array($f, $casillas, true)) {
                $update_config[$f] = false;
            }
        }

        // v1.65.4: servidor de correo de la empresa (Informes por correo > Servidor de correo). Solo el usuario DATAMAULE;
        // de otro usuario no se graba aunque lo mande. La clave vacía = se mantiene la guardada.
        if ($this->esDatamaule() && isset($post['servidor_correo'])) {
            $update_config['servidor_correo'] = mb_substr(trim((string)$post['servidor_correo']), 0, 100);
            $usuarioCorreo = mb_substr(trim((string)($post['correo_sistema'] ?? '')), 0, 100);
            if ($usuarioCorreo !== '' && !filter_var($usuarioCorreo, FILTER_VALIDATE_EMAIL)) {
                header('Content-Type: application/json');
                echo json_encode(['status' => 'error', 'mensaje' => 'El usuario del servidor de correo debe ser un correo (ej. reportes@datamaule.cl). No se grabó ningún cambio.']);
                return;
            }
            $update_config['correo_sistema'] = $usuarioCorreo;
            $puerto = (int)($post['puerto_correo'] ?? 0);
            $update_config['puerto_correo'] = ($puerto >= 1 && $puerto <= 65535) ? $puerto : 587;
            if (isset($post['correo_ssl'])) $update_config['correo_ssl'] = true;
            elseif (in_array('correo_ssl', $casillas, true)) $update_config['correo_ssl'] = false;
            if (isset($post['clave_correo_nueva']) && (string)$post['clave_correo_nueva'] !== '') {
                $update_config['clave_correo_electronico'] = mb_substr((string)$post['clave_correo_nueva'], 0, 200);
            }
        }

        // v1.65.0: no se apaga el tótem ni el monitor de cocina mientras estén en uso: un tótem vinculado seguiría vendiendo
        // y un destino en "Monitor" dejaría las comandas sin salir en ninguna parte
        $enUso = $this->totemMonitorEnUso($update_config);
        if ($enUso !== null) {
            header('Content-Type: application/json');
            echo json_encode(['status' => 'error', 'mensaje' => $enUso . ' No se grabó ningún cambio.']);
            return;
        }

        // NUMÉRICOS (nombres exactos según la BD)
        $numeric_fields = [
            'por_maximodescuento',
            // v1.24.3: 'cant_agregados' ya no se graba desde la web (la Caja web no tiene límite de agregados; la columna es del POS)
            'seg_bloqueo_seleccion_mesa',
            'copias_dte',
            'timeout',
            'anio_resolucion_sii',
            'resolucion_sii',
            'id_bodega_compra',
            'id_bodega_venta',
            'id_bodega_merma_inventario',
            'id_cliente_publico',
            'id_lpreciopublico',
            'id_docventa_defecto',
            'id_fpago_defecto',
            'vueltofpago',
            'id_tdocumento_ticket',          // documento para cortesías / comprobante interno (lo usa la Caja)
            'id_impuesto_iva',
            'id_tdocumento_factura',
            'id_tdocumento_nota_credito',
            'id_indicador_traslado_venta',
            'id_tdocumento_boleta_electronica',
            'id_comuna_sii',
            'id_tdocumento_compra',
            'id_fpago_compra',
            'id_fpago_creditodirecto',
            'id_pagocreditodirecto',
            'id_mesa_venta_directa',
            'delivery_id_producto_envio',   // 18-11-2026: producto con que va el costo de envío en la boleta
            'delivery_costo_envio',         // 18-11-2026: costo de envío (el mismo para todos los delivery)
            'minutos_bloqueo_reserva_web'   // v1.29.0: minutos antes de la reserva en que se bloquea la mesa
        ];

        // v1.35.1: cuántos agregados extra con cobro y máximo por categoría de agregados (migración 20261124150000)
        $numeric_fields[] = 'agregados_max_extras_web';
        $numeric_fields[] = 'agregados_max_categoria_web';
        foreach ($numeric_fields as $f) {
            if (isset($post[$f]) && $post[$f] !== '') {
                $update_config[$f] = intval($post[$f]);
            }
        }
        // v1.81.5: la mesa de venta directa debe existir (la Caja no vende directo sin ella)
        if (isset($update_config['id_mesa_venta_directa'])) {
            $idMesaVd = (int)$update_config['id_mesa_venta_directa'];
            $this->load->helper('tenant');
            $dbVd = get_tenant_db($this);
            $malVd = null;
            if ($idMesaVd <= 0) $malVd = 'La mesa de venta directa debe ser el número de una mesa: sin ella la Caja no puede hacer ventas directas.';
            elseif (!$dbVd->query('SELECT 1 FROM mesa WHERE id_mesa = ?', array($idMesaVd))->row()) $malVd = 'La mesa de venta directa ' . $idMesaVd . ' no existe: escribe el número de una mesa que exista.';
            if ($malVd !== null) {
                header('Content-Type: application/json');
                echo json_encode(['status' => 'error', 'mensaje' => $malVd . ' No se grabó ningún cambio.']);
                return;
            }
        }
        // v1.30.3: descuento máximo entre 0 (no se permite descuento) y 100 (sin límite)
        if (isset($update_config['por_maximodescuento'])) $update_config['por_maximodescuento'] = max(0, min(100, $update_config['por_maximodescuento']));
        foreach (array('agregados_max_extras_web', 'agregados_max_categoria_web') as $f) {
            if (isset($update_config[$f])) $update_config[$f] = max(0, min(20, $update_config[$f]));
        }
        // 18-11-2026: el costo de envío no puede ser negativo
        if (isset($update_config['delivery_costo_envio'])) $update_config['delivery_costo_envio'] = max(0, $update_config['delivery_costo_envio']);
        if (isset($update_config['minutos_bloqueo_reserva_web'])) $update_config['minutos_bloqueo_reserva_web'] = max(0, min(720, $update_config['minutos_bloqueo_reserva_web']));
        if (isset($update_config['cant_agregados'])) $update_config['cant_agregados'] = max(1, min(20, $update_config['cant_agregados']));

        // TEXTO / OTROS (nombres exactos según la BD)
        $text_fields = [
            'correo_electronico',
            'nombre_impresora_cierre',
            'ruta_dte_pdf',
            'formato_dte',
            'usuario_dte',
            'clave_usuario_dte',
            'terminal_dte',
            'ruta_api_get_pdf',
            'ruta_api_get_qr',
            'url_consulta_folio_dte',
            'pago_electronico_usuario_api'   // 19-11-2026: usuario de la API del programa de pago (migración 20261119100000)
        ];

        foreach ($text_fields as $f) {
            if (isset($post[$f])) {
                $update_config[$f] = $post[$f];
            }
        }
        // Usuario de Cloud Apps: RUT sin puntos (con puntos Cloud Apps responde "clave inválida")
        if (isset($update_config['usuario_dte']) && trim($update_config['usuario_dte']) !== '') {
            $this->load->model('Mdte');
            $update_config['usuario_dte'] = Mdte::rutUsuario($update_config['usuario_dte']);
        }
        if (isset($post['modo_caja_web']) && in_array($post['modo_caja_web'], array('directa', 'mesas', 'ambos'), true)) {
            $update_config['modo_caja_web'] = $post['modo_caja_web'];
        }

        if (isset($update_config['pago_electronico_usuario_api'])) {
            $update_config['pago_electronico_usuario_api'] = mb_substr(trim((string)$update_config['pago_electronico_usuario_api']), 0, 60);
        }
        // 19-11-2026: clave de la API del programa de pago: vacía = se mantiene la guardada
        if (isset($post['pago_electronico_clave_api']) && (string)$post['pago_electronico_clave_api'] !== '') {
            $update_config['pago_electronico_clave_api'] = mb_substr((string)$post['pago_electronico_clave_api'], 0, 200);
        }

        // Campo especial para clave admin
        // 19-11-2026: vacía = se mantiene la guardada (la página ya no la muestra); "Quitar la clave" la borra
        if (!empty($post['borrar_clave_admin'])) {
            $update_config['pass_admin'] = '';
        } elseif (isset($post['txtclaveAdmin']) && (string)$post['txtclaveAdmin'] !== '') {
            $update_config['pass_admin'] = $post['txtclaveAdmin'];
        }

        // RADIO proveedor DTE (acepta/acierto)
        if (isset($post['proveedor_dte'])) {
            $update_config['acepta'] = ($post['proveedor_dte'] == '1') ? true : false;
            $update_config['acierto'] = ($post['proveedor_dte'] == '2') ? true : false;
            // 11-11-2026: la emisión de la caja web lee proveedor_dte (1 = datamaule.cl, 2 = Cloud Apps / nubika)
            $this->load->helper(array('tenant', 'dte_auth'));
            // v1.79.3: solo si la columna es de texto (mismo resguardo que tipo_auth_dte)
            if (dte_columna_texto(get_tenant_db($this), 'proveedor_dte')) $update_config['proveedor_dte'] = ($post['proveedor_dte'] == '1') ? 'datamaule' : 'acierto';
        }

        // Tipo de autenticación ante el proveedor DTE y API Key (helpers/dte_auth_helper.php)
        $this->load->helper(array('tenant', 'dte_auth'));
        $dbDte = get_tenant_db($this);
        // v1.79.3: solo si la columna es de texto (en una base de cliente era número y fallaba todo el guardado)
        if (isset($post['tipo_auth_dte']) && in_array($post['tipo_auth_dte'], dte_auth_tipos_validos(), true) && dte_columna_texto($dbDte, 'tipo_auth_dte')) {
            $update_config['tipo_auth_dte'] = $post['tipo_auth_dte'];
        }
        $tokenNuevo = isset($post['token_dte']) ? trim(str_replace(array("\r", "\n"), '', (string)$post['token_dte'])) : '';
        $quitarToken = !empty($post['quitar_token_dte']);
        if ($tokenNuevo !== '' || $quitarToken) {
            if (!dte_auth_columnas_listas(get_tenant_db($this))) {
                header('Content-Type: application/json');
                echo json_encode(['status' => 'error', 'mensaje' => 'Esta base aún no tiene las columnas de la API Key (migración 20261111100000). Vuelva a entrar al sistema para que se aplique e intente de nuevo.']);
                return;
            }
            if ($tokenNuevo !== '') {
                $tokenEnc = dte_auth_cifrar($tokenNuevo);
                if ($tokenEnc === false) {
                    header('Content-Type: application/json');
                    echo json_encode(['status' => 'error', 'mensaje' => 'No se pudo guardar la API Key: falta la variable RESTO_DTE_TOKEN_KEY en el servidor (64 caracteres hexadecimales). No se grabó ningún cambio.']);
                    return;
                }
                $update_config['token_dte_enc'] = $tokenEnc;
                $update_config['token_dte_last4'] = substr($tokenNuevo, -4);
            } else {
                $update_config['token_dte_enc'] = null;
                $update_config['token_dte_last4'] = null;
            }
        }

        // ==================== EMPRESA ====================
        $empresa_fields = [
            'rut_empresa',
            'dv_empresa',
            'razon_social',
            'nombre_fantasia',
            'codigo_actividad_economica',
            'giro',
            'direccion_empresa',
            'id_comuna',
            'mail',
            'telefono',
            'codigo_sii',
            'codigo_sucursal',
            'nombre_sucursal',
            'direccion_sucursal',
            'id_comuna_sucursal'
        ];

        foreach ($empresa_fields as $f) {
            if (isset($post[$f])) {
                $update_empresa[$f] = $post[$f];
            }
        }

        foreach (array('usuario_dte', 'clave_usuario_dte', 'terminal_dte') as $f) {
            if (isset($update_config[$f])) $update_config[$f] = trim($update_config[$f]);
        }
        $this->Mconfiguraciones->asegurar_columnas_dte();

        // Guardar ambas tablas
        $ok_config = $this->Mconfiguraciones->update_configuracion($update_config);
        $ok_empresa = $this->Mconfiguraciones->update_empresa($update_empresa);

        header('Content-Type: application/json');
        // v1.79.1: lo que la base de este cliente rechazó se dice campo por campo (lo demás quedó grabado)
        $fallas = $this->Mconfiguraciones->fallas;
        if ($fallas) {
            $lineas = array();
            foreach ($fallas as $campo => $motivo) $lineas[] = '<b>' . html_escape($campo) . '</b>: ' . html_escape($motivo);
            echo json_encode(['status' => ($ok_config || $ok_empresa) ? 'parcial' : 'error',
                'mensaje' => (($ok_config || $ok_empresa) ? 'Se grabó lo demás, pero la base de esta empresa no aceptó:' : 'La base de esta empresa no aceptó:')
                    . '<br>' . implode('<br>', $lineas) . '<br>Envía este mensaje a soporte.']);
            return;
        }
        // La configuración debe quedar guardada; empresa puede venir sin cambios
        $ok = $ok_config && ($ok_empresa || empty($update_empresa));
        echo json_encode(['status' => $ok ? 'success' : 'error']);
    }

    /** v1.65.0: aviso si se quiere apagar el tótem o el monitor de cocina mientras se usan; null si se puede. */
    private function totemMonitorEnUso($update) {
        $this->load->helper('tenant');
        $db = get_tenant_db($this);
        $apaga = function ($col) use ($update) { return array_key_exists($col, $update) && !$update[$col]; };
        $existe = function ($tabla, $col) use ($db) {
            return (int)$db->query("SELECT count(*) AS n FROM information_schema.columns WHERE table_schema = 'public' AND table_name = ? AND column_name = ?",
                array($tabla, $col))->row()->n > 0;
        };
        if ($apaga('usar_integraciones_web') && $existe('integracion_web', 'revocado')
            && (int)$db->query('SELECT count(*) AS n FROM integracion_web WHERE activo AND revocado IS NULL')->row()->n > 0) {
            return 'Hay tótems vinculados: desvincúlalos primero en Herramientas > Integraciones para apagar el tótem.';
        }
        if ($apaga('usar_integraciones_web') && $existe('configuracion', 'usar_totem_web')
            && $db->query('SELECT 1 FROM configuracion WHERE usar_totem_web IS TRUE LIMIT 1')->row()) {
            return 'El tótem está vendiendo: apaga primero "Tótem: venta y carta" en Herramientas > Integraciones para apagar el tótem.';
        }
        if ($apaga('usar_monitor_cocina_web')) {
            if ($existe('dimpresion', 'kds_activo_web') && (int)$db->query('SELECT count(*) AS n FROM dimpresion WHERE kds_activo_web')->row()->n > 0) {
                return 'Hay destinos de impresión que salen en el monitor: déjalos en Papel en la pestaña Comandas a cocina para apagar el monitor.';
            }
            if ($existe('dimpresion_sucursal_web', 'sale_en')
                && $db->query("SELECT 1 FROM dimpresion_sucursal_web WHERE sale_en IN ('monitor', 'ambos') LIMIT 1")->row()) {
                return 'Hay impresoras por sucursal que envían comandas al monitor. Cámbialas a Papel en Sucursales antes de apagarlo.';
            }
            if ($existe('kds_config_web', 'activo') && (int)$db->query('SELECT count(*) AS n FROM kds_config_web WHERE activo')->row()->n > 0) {
                return 'El monitor de cocina está vinculado: desvincúlalo primero en Herramientas > Monitor de cocina para apagarlo.';
            }
        }
        // Al apagar el tótem, los códigos de vínculo sin usar (duran 10 minutos) dejan de servir
        if ($apaga('usar_integraciones_web') && $existe('codigo_vinculo_web', 'usado')) {
            $db->query("UPDATE codigo_vinculo_web SET vence = now() WHERE usado IS NULL AND vence > now()");
        }
        return null;
    }

    /** Correo de prueba (botón "Probar envío") a los correos escritos, con el servidor de correo del sistema. */
    public function probarCorreo() {
        header('Content-Type: application/json; charset=utf-8');
        if ((int)$this->session->userdata('id_rol') !== 1 || $this->input->method() !== 'post') {
            http_response_code(403);
            echo json_encode(array('ok' => false, 'detalle' => 'Solo un administrador puede probar el correo'));
            return;
        }
        $this->load->helper('tenant');
        $this->load->library('Correo_resto');
        $correos = (string)$this->input->post('correos');
        if (!Correo_resto::destinatarios($correos)) {
            echo json_encode(array('ok' => false, 'detalle' => 'Ningún correo válido. Sepáralos por coma, ej: uno@correo.cl, otro@correo.cl'));
            return;
        }
        list($ok, $detalle) = $this->correo_resto->enviar($this, get_tenant_db($this), 'Prueba de correo - DataRestoWeb',
            '<p>Este es un correo de prueba de <b>DataRestoWeb</b>.</p><p>Si lo recibiste, los informes por correo (cierre de caja y anulaciones) llegarán a esta dirección.</p>', $correos);
        echo json_encode(array('ok' => $ok, 'detalle' => $detalle), JSON_UNESCAPED_UNICODE);
    }

    /**
     * v1.21.0: botón "Probar gaveta". Devuelve la impresora donde va conectada la gaveta: la elegida en "Impresora para
     * cierre de caja" (aunque no esté grabada) o, si es "LA DE LA CAJA", la de la caja. La pantalla le manda el pulso al
     * agente de impresión de este equipo, igual que el botón "Abrir gaveta" de la Caja.
     */
    public function destinoGaveta() {
        $this->responderJson(function () {
            if ((int)$this->session->userdata('id_rol') !== 1) throw new Exception('Solo un administrador puede probar la gaveta', 403);
            $this->load->model('Mcaja');
            $nombre = trim((string)$this->input->post('impresora'));
            $d = $nombre !== '' ? $this->Mcaja->destinoPorNombre($nombre) : $this->Mcaja->destinoCaja();
            if (!$d) {
                throw new Exception($nombre !== '' ? 'La impresora "' . $nombre . '" no existe en Destinos de impresión'
                    : 'La caja no tiene impresora asignada: elige una impresora arriba o asígnale una a la caja', 409);
            }
            return array('ok' => true, 'destino' => array('nombre' => $d['nombre'], 'ip' => $d['ip'], 'puerto' => (int)$d['puerto'], 'ruta_windows' => $d['ruta_windows'], 'sin_impresion' => !empty($d['sin_impresion'])));
        }, true);
    }

    // ==================== RESPALDOS (v1.27.0, ver libraries/Respaldo_bd.php) ====================
    // Solo el usuario DATAMAULE (04-12-2026, antes cualquier rol 1): un respaldo tiene todos los datos de la empresa.

    /** ¿La sesión es del usuario DATAMAULE (técnicos de Datamaule)? */
    /**
     * v1.80.0 (pedido del usuario): Configuraciones > Registros. Lee el registro del servidor (application/logs/log-FECHA.php)
     * solo para el superusuario (rol 1 de la intranet). GET fecha (AAAA-MM-DD, hoy por defecto), nivel (ERROR | todos),
     * buscar (texto), empresa (todas | esta). Devuelve los últimos 500 que calzan, del más nuevo al más antiguo, y las
     * fechas que hay. Lee línea a línea: el archivo puede pesar decenas de MB con el registro completo (nivel 4).
     */
    public function registros() {
        $this->output->set_content_type('application/json', 'utf-8');
        $this->load->helper('permisos_web');
        if (!es_superusuario($this)) {
            return $this->output->set_status_header(403)->set_output(json_encode(array('error' => 'Solo el superusuario puede ver los registros')));
        }
        $carpeta = rtrim((string)($this->config->item('log_path') ?: APPPATH . 'logs/'), '/\\') . DIRECTORY_SEPARATOR;
        $fechas = array();
        foreach (glob($carpeta . 'log-*.php') ?: array() as $f) {
            if (preg_match('/log-(\d{4}-\d{2}-\d{2})\.php$/', $f, $m)) $fechas[$m[1]] = filesize($f);
        }
        krsort($fechas);
        $fechas = array_slice($fechas, 0, 60, true);
        $fecha = (string)$this->input->get('fecha');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) $fecha = date('Y-m-d');
        $nivel = strtoupper((string)$this->input->get('nivel')) === 'TODOS' ? '' : 'ERROR';
        $buscar = mb_substr(trim((string)$this->input->get('buscar')), 0, 100);
        $soloEsta = (string)$this->input->get('empresa') === 'esta';
        $marca = 'empresa=' . (string)$this->session->userdata('nombre_conexion') . ' ';
        $lineas = array();
        $total = 0;
        $archivo = $carpeta . 'log-' . $fecha . '.php';
        $actual = null;
        $cerrar = function () use (&$actual, &$lineas, &$total, $nivel, $buscar, $soloEsta, $marca) {
            if ($actual === null) return;
            $ok = ($nivel === '' || $actual['nivel'] === $nivel)
                && ($buscar === '' || mb_stripos($actual['mensaje'], $buscar) !== false)
                && (!$soloEsta || strpos($actual['mensaje'], $marca) !== false);
            if ($ok) {
                $total++;
                $lineas[] = $actual;
                if (count($lineas) > 500) array_shift($lineas);
            }
            $actual = null;
        };
        if (is_file($archivo) && ($h = @fopen($archivo, 'rb'))) {
            while (($l = fgets($h, 65536)) !== false) {
                if (preg_match('/^(ERROR|DEBUG|INFO|WARNING|ALL) - (\d{4}-\d{2}-\d{2}) (\d{2}:\d{2}:\d{2}) --> (.*)$/s', $l, $m)) {
                    $cerrar();
                    // Rápido: con el filtro de nivel, lo demás ni se guarda
                    $actual = ($nivel === '' || $m[1] === $nivel) ? array('nivel' => $m[1], 'hora' => $m[3], 'mensaje' => rtrim($m[4])) : null;
                } elseif ($actual !== null && mb_strlen($actual['mensaje']) < 8000) {
                    $actual['mensaje'] .= "\n" . rtrim($l);   // líneas siguientes del mismo registro (traza, consulta)
                }
            }
            $cerrar();
            fclose($h);
        }
        // La marca [empresa=… usuario=… ruta=… ip=…] (core/MY_Log.php) se separa para mostrarla aparte
        $salida = array();
        foreach (array_reverse($lineas) as $r) {
            $ctx = '';
            if (preg_match('/\s\[(empresa=[^\]]*)\]\s*$/', $r['mensaje'], $m)) {
                $ctx = $m[1];
                $r['mensaje'] = rtrim(substr($r['mensaje'], 0, -strlen($m[0])));
            }
            $salida[] = array('nivel' => $r['nivel'], 'hora' => $r['hora'], 'mensaje' => mb_substr(html_entity_decode($r['mensaje'], ENT_QUOTES, 'UTF-8'), 0, 8000), 'contexto' => $ctx);
        }
        $this->output->set_output(json_encode(array(
            'fecha' => $fecha, 'fechas' => array_keys($fechas), 'existe' => is_file($archivo),
            'lineas' => $salida, 'total' => $total, 'mostradas' => count($salida),
            'empresa' => (string)$this->session->userdata('nombre_conexion'),
            // v1.80.1: tamaño del día, límite y días que se guardan (core/MY_Log.php)
            'mb' => is_file($archivo) ? round(filesize($archivo) / 1048576, 1) : 0,
            'max_mb' => (int)(MY_Log::maxBytes() / 1048576), 'dias' => MY_Log::dias(),
        ), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    private function esDatamaule() {
        return strtoupper(trim((string)$this->session->userdata('nombre_usuario'))) === 'DATAMAULE';
    }

    private function soloAdmin() {
        if (!$this->esDatamaule()) throw new Exception('Solo el usuario DATAMAULE puede ver y hacer respaldos', 403);
        $this->load->library('Respaldo_bd');
        $this->load->helper('tenant');
        return array((string)$this->session->userdata('db_server'), (string)$this->session->userdata('bd_name'));
    }

    public function respaldos() {
        $this->responderJson(function () {
            list($srv, $bd) = $this->soloAdmin();
            $lista = $this->respaldo_bd->lista($srv, $bd);
            return array('respaldos' => $lista, 'pg_dump' => $this->respaldo_bd->pgDump() !== '',
                'total' => array_sum(array_map(function ($r) { return $r['bytes']; }, $lista)));
        });
    }

    public function respaldarAhora() {
        $this->responderJson(function () {
            list($srv, $bd) = $this->soloAdmin();
            $db = get_tenant_db($this);
            // La sesión se suelta mientras corre pg_dump: las otras pestañas (la Caja) no esperan
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            $r = $this->respaldo_bd->respaldar($db, $srv, $bd);
            if (empty($r['ok'])) throw new Exception('No se pudo hacer el respaldo: ' . $r['error'], !empty($r['ocupado']) ? 409 : 500);
            return $r + array('respaldos' => $this->respaldo_bd->lista($srv, $bd));
        }, true);
    }

    /** Descarga un respaldo (archivo .dump). El nombre tiene que ser uno de la carpeta de esta empresa. */
    public function descargarRespaldo() {
        try {
            list($srv, $bd) = $this->soloAdmin();
        } catch (Exception $e) {
            show_error($e->getMessage(), 403);
            return;
        }
        $f = $this->respaldo_bd->ruta($srv, $bd, (string)$this->input->get('archivo'));
        if ($f === null) show_404();
        log_message('info', 'Respaldo descargado: ' . basename($f) . ' por ' . $this->session->userdata('nombre_usuario'));
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        while (ob_get_level()) ob_end_clean();
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . basename($f) . '"');
        header('Content-Length: ' . filesize($f));
        header('Cache-Control: no-store');
        readfile($f);
        exit;
    }

    // ==================== MIGRACIONES (04-12-2026, ver libraries/MigracionesResto.php) ====================
    // Bitácora de las migraciones de la base de la sesión (tabla migracion_aplicada_resto y, lo anterior, el log del
    // servidor) y aplicar las pendientes sin esperar el próximo inicio de sesión. Solo el usuario DATAMAULE.

    private function soloDatamauleMigraciones() {
        if (!$this->esDatamaule()) throw new Exception('Solo el usuario DATAMAULE puede ver las migraciones', 403);
        $this->load->helper('tenant');
        $this->load->library('MigracionesResto');
        return array(get_tenant_db($this), (string)$this->session->userdata('db_server'), (string)$this->session->userdata('bd_name'));
    }

    public function migraciones() {
        $this->responderJson(function () {
            list($db, $srv, $bd) = $this->soloDatamauleMigraciones();
            return $this->migracionesresto->resumenBase($db, $srv, $bd);
        });
    }

    public function aplicarMigraciones() {
        $this->responderJson(function () {
            list($db, $srv, $bd) = $this->soloDatamauleMigraciones();
            // La sesión se suelta mientras corren: las otras pestañas (la Caja) no esperan
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            $r = $this->migracionesresto->aplicarAhora($db, $srv, $bd);
            return array('resultado' => array('ok' => $r['ok'], 'aplicadas' => $r['aplicadas'], 'error' => $r['error'], 'ocupada' => $r['ocupada']))
                + $this->migracionesresto->resumenBase($db, $srv, $bd);
        }, true);
    }

    /** 04-12-2026: vuelve a correr las migraciones elegidas (POST archivos[]), sin tocar la versión de la base. */
    public function reaplicarMigraciones() {
        $this->responderJson(function () {
            list($db, $srv, $bd) = $this->soloDatamauleMigraciones();
            $archivos = $this->input->post('archivos');
            if (!is_array($archivos) || !$archivos) throw new Exception('Elige al menos una migración', 400);
            if (count($archivos) > 200) throw new Exception('Demasiadas migraciones de una vez', 400);
            $archivos = array_values(array_map('strval', $archivos));
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            $r = $this->migracionesresto->reaplicar($db, $archivos);
            return array('resultado' => array('ok' => $r['ok'], 'reaplicadas' => $r['reaplicadas'], 'error' => $r['error'], 'ocupada' => $r['ocupada']))
                + $this->migracionesresto->resumenBase($db, $srv, $bd);
        }, true);
    }

    // ==================== COMANDAS A COCINA (04-12-2026, ver libraries/Kds_resto.php) ====================
    // Por destino de impresión: si la comanda sale en papel (impresora del POS), en el monitor de cocina (KDS), en los
    // dos o en ninguno. Guarda en las mismas columnas que Herramientas > Monitor de cocina (dimpresion.kds_activo_web y
    // sin_impresion, que ya respetan la caja web y la app): la lógica de envío no cambia. La estación del monitor no se
    // toca aquí (sigue en Monitor de cocina).

    private function kdsComandas() {
        $this->load->helper('tenant');
        $this->load->library('Kds_resto');
        return get_tenant_db($this);
    }

    private function datosComandas($db) {
        $disponible = $this->kds_resto->disponible($db);
        $vinculado = false;
        if ($disponible) {
            foreach ($this->kds_resto->configuraciones($db) as $v) {
                if (!empty($v['activo']) && !empty($v['vinculado'])) { $vinculado = true; break; }
            }
        }
        $destinos = array();
        foreach ($disponible ? $this->kds_resto->destinos($db) : array() as $d) {
            $destinos[] = array('id' => $d['id'], 'nombre' => $d['nombre'], 'sale_en' => $d['sale_en']);
        }
        return array('disponible' => $disponible, 'vinculado' => $vinculado, 'destinos' => $destinos);
    }

    // ---------------- 05-12-2026: Configuraciones > Sucursales (models/Msucursales.php) ----------------

    /** Sucursales de la intranet con su configuración, recintos y bodegas. */
    public function multisucursal() {
        $this->responderJson(function () {
            $this->load->model('Msucursales');
            return $this->Msucursales->datos();
        });
    }

    /** POST id_sucursal, campo (id_bodega_venta, id_bodega_compra, id_bodega_merma, id_lprecio, id_dimpresion_caja), valor (0 = el general). */
    public function guardarMultisucursal() {
        $this->responderJson(function () {
            $this->load->model('Msucursales');
            return $this->Msucursales->guardarConfig((int)$this->input->post('id_sucursal'), (string)$this->input->post('campo'),
                (int)$this->input->post('valor'), (int)$this->session->userdata('id_usuario'));
        }, true);
    }

    /** POST id_recinto, id_sucursal (0 = de todas). */
    public function recintoSucursal() {
        $this->responderJson(function () {
            $this->load->model('Msucursales');
            return $this->Msucursales->asignarRecinto((int)$this->input->post('id_recinto'), (int)$this->input->post('id_sucursal'));
        }, true);
    }

    /** POST id_bodega, id_sucursal (0 = central). */
    public function bodegaSucursal() {
        $this->responderJson(function () {
            $this->load->model('Msucursales');
            return $this->Msucursales->asignarBodega((int)$this->input->post('id_bodega'), (int)$this->input->post('id_sucursal'));
        }, true);
    }

    /** 05-12-2026 (decisión 4): POST id_usuario, id_sucursal, asignar (1 / 0). */
    public function usuarioSucursal() {
        $this->responderJson(function () {
            $this->load->model('Msucursales');
            return $this->Msucursales->guardarUsuarioSucursal((int)$this->input->post('id_usuario'), (int)$this->input->post('id_sucursal'),
                (string)$this->input->post('asignar') === '1', (int)$this->session->userdata('id_usuario'));
        }, true);
    }

    /** 05-12-2026 (decisión 3): POST id_bodega (de otra sucursal), id_sucursal, id_bodega_sucursal (0 = la de venta). */
    public function bodegaEquivalente() {
        $this->responderJson(function () {
            $this->load->model('Msucursales');
            return $this->Msucursales->guardarEquivalente((int)$this->input->post('id_bodega'), (int)$this->input->post('id_sucursal'),
                (int)$this->input->post('id_bodega_sucursal'), (int)$this->session->userdata('id_usuario'));
        }, true);
    }

    /** 05-12-2026 (decisión 1): recintos sin sucursal => la de sus pedidos, si no hay dudas. */
    public function recintosPorUso() {
        $this->responderJson(function () {
            $this->load->model('Msucursales');
            return $this->Msucursales->asociarRecintosPorUso();
        }, true);
    }

    /** POST id_dimpresion, id_sucursal, ruta, ip, puerto, sale_en (todo vacío = como el destino). */
    public function impresoraSucursal() {
        $this->responderJson(function () {
            $this->load->model('Msucursales');
            $p = $this->input->post();
            $saleEn = (string)($p['sale_en'] ?? '');
            $this->load->helper('permisos_web');
            if (in_array($saleEn, array('monitor', 'ambos'), true) && ($apagado = modulo_apagado($this, 'MonitorCocina')) !== null) {
                throw new Exception($apagado, 409);
            }
            return $this->Msucursales->guardarImpresora((int)($p['id_dimpresion'] ?? 0), (int)($p['id_sucursal'] ?? 0), (string)($p['ruta'] ?? ''),
                (string)($p['ip'] ?? ''), (int)($p['puerto'] ?? 0), $saleEn);
        }, true);
    }

    /** POST quitar=1: volver al número de siempre; sin quitar: numerar desde 1 en cada sucursal. */
    public function numerarMesas() {
        $this->responderJson(function () {
            $this->load->model('Msucursales');
            return $this->Msucursales->numerarMesas((string)$this->input->post('quitar') === '1');
        }, true);
    }

    public function comandas() {
        $this->responderJson(function () {
            return $this->datosComandas($this->kdsComandas());
        });
    }

    /** POST id (un destino) o todos=1, y sale_en (papel, monitor, ambos o ninguno). */
    public function guardarComandas() {
        $this->responderJson(function () {
            $db = $this->kdsComandas();
            $saleEn = (string)$this->input->post('sale_en');
            $todos = (string)$this->input->post('todos') === '1';
            $id = (int)$this->input->post('id');
            $destinos = $this->kds_resto->destinos($db);
            // "Todos" no toca los destinos en Ninguno (sin impresión): esos productos no llevan comanda
            if ($todos && $saleEn === 'ninguno') throw new Exception('Para dejar un destino sin impresión, cámbialo en su fila', 400);
            $cambiar = array();
            foreach ($destinos as $d) {
                if ($todos ? $d['sale_en'] !== 'ninguno' : $d['id'] === $id) $cambiar[] = $d;
            }
            if (!$destinos && !$this->kds_resto->disponible($db)) {
                throw new Exception('Falta actualizar la base (migraciones del monitor de cocina). Avísale a Datamaule.', 409);
            }
            if (!$cambiar) throw new Exception($todos ? 'No hay destinos que cambiar' : 'El destino no existe', 404);
            // v1.65.0: con el monitor apagado en Configuraciones solo se puede dejar en Papel o Ninguno
            $this->load->helper('permisos_web');
            if (in_array($saleEn, array('monitor', 'ambos'), true) && ($apagado = modulo_apagado($this, 'MonitorCocina')) !== null) {
                throw new Exception($apagado, 409);
            }
            // La estación del monitor de cada destino se conserva
            $db->trans_begin();
            try {
                foreach ($cambiar as $d) $this->kds_resto->guardarDestino($db, $d['id'], $saleEn, $d['estacion']);
                $db->trans_commit();
            } catch (Exception $e) {
                $db->trans_rollback();
                throw $e;
            }
            log_message('info', '[COMANDAS] ' . ($todos ? 'todos los destinos' : 'destino ' . $id) . ' => ' . $saleEn . ' por ' . $this->session->userdata('nombre_usuario'));
            return array('ok' => true, 'cambiados' => count($cambiar)) + $this->datosComandas($db);
        }, true);
    }

    // ==================== EMPRESAS Y SUCURSALES (11-11-2026, ver Mempresas) ====================
    // Las empresas las registran los técnicos de Datamaule; sus datos y sucursales vienen de la intranet.

    public function empresas() {
        $this->responderJson(function () {
            $this->load->model('Mempresas');
            return $this->Mempresas->listar();
        });
    }

    public function sincronizarEmpresas() {
        $this->responderJson(function () {
            $this->load->model('Mempresas');
            $r = $this->Mempresas->sincronizar();
            return $r + $this->Mempresas->listar();
        }, true);
    }

    public function guardarEmpresa() {
        $this->responderJson(function () {
            $this->load->model('Mempresas');
            $d = $this->input->post('datos');
            return $this->Mempresas->guardarEmpresa((int)$this->input->post('id'), is_array($d) ? $d : array());
        }, true);
    }

    public function guardarSucursal() {
        $this->responderJson(function () {
            $this->load->model('Mempresas');
            return $this->Mempresas->guardarSucursal((int)$this->input->post('id'), (string)$this->input->post('codigo_sii'),
                (int)$this->input->post('id_comuna'));
        }, true);
    }

    /** Responde JSON; los errores salen como {error} con su código HTTP. */
    // ==================== GARZONES (v1.77.0, ver controllers/Garzon.php y helpers/garzones_helper.php) ====================
    // Equipos (tablet, celular) que muestran solo la pantalla del PIN de los garzones. Solo gerencia, como guardar().

    /** v1.84.0: Un usuario en un solo equipo. Solo gerencia ve y cierra las sesiones abiertas. */
    private function soloGerenciaSesiones() {
        if ((int)$this->session->userdata('id_rol') !== 1) throw new Exception('Solo gerencia puede ver y cerrar las sesiones abiertas', 403);
        $this->load->helper(array('tenant', 'sesion_unica'));
        $db = get_tenant_db($this);
        $q = $db->query("SELECT count(*) AS n FROM information_schema.tables WHERE table_schema = 'public' AND table_name = 'sesion_usuario_web'");
        if (!$q || (int)$q->row()->n === 0) throw new Exception('Falta actualizar la base (un usuario en un solo equipo). Cierra sesión y vuelve a entrar.', 409);
        return $db;
    }

    /** v1.84.0: usuarios abiertos ahora (con señal en los últimos minutos), con su equipo y desde cuándo. */
    public function sesionesAbiertas() {
        $this->responderJson(function () {
            $db = $this->soloGerenciaSesiones();
            $min = (int)SESION_UNICA_MINUTOS;
            $mia = (string)$this->session->userdata('sesion_unica_clave');
            $filas = $db->query("SELECT s.id_usuario, COALESCE(u.nombre_usuario, 'Usuario ' || s.id_usuario) AS nombre, s.equipo, s.ip, s.clave,
                    to_char(s.inicio, 'DD-MM-YYYY HH24:MI') AS desde, to_char(s.ultima_senal, 'HH24:MI') AS senal
                FROM sesion_usuario_web s LEFT JOIN usuario u ON u.id_usuario = s.id_usuario
                WHERE s.ultima_senal > now() - interval '$min minutes' AND s.clave NOT LIKE 'cerrada%'
                ORDER BY nombre")->result();
            $lista = array();
            foreach ($filas as $f) {
                $lista[] = array('id_usuario' => (int)$f->id_usuario, 'nombre' => (string)$f->nombre, 'equipo' => (string)$f->equipo, 'ip' => (string)$f->ip,
                    'desde' => (string)$f->desde, 'senal' => (string)$f->senal, 'este' => $mia !== '' && hash_equals((string)$f->clave, $mia));
            }
            return array('sesiones' => $lista, 'activo' => sesion_unica_activa($db), 'minutos' => $min);
        });
    }

    /** v1.84.0: cierra la sesión de un usuario en el equipo que la tiene (sale con un aviso en su próxima acción). */
    public function cerrarSesionUsuario() {
        $this->responderJson(function () {
            $db = $this->soloGerenciaSesiones();
            $id = (int)$this->input->post('id_usuario');
            if ($id <= 0) throw new Exception('Falta el usuario', 400);
            $f = $db->query('SELECT clave FROM sesion_usuario_web WHERE id_usuario = ?', array($id))->row();
            $mia = (string)$this->session->userdata('sesion_unica_clave');
            if ($f && $mia !== '' && hash_equals((string)$f->clave, $mia)) throw new Exception('Esa es tu propia sesión: para cerrarla usa Cerrar sesión.', 409);
            // Se marca "cerrada" y vencida: el equipo que la tenía sale con un aviso; cualquier otro equipo ya puede entrar
            $db->query("UPDATE sesion_usuario_web SET clave = 'cerrada-' || md5(random()::text), ultima_senal = now() - interval '1 day' WHERE id_usuario = ?", array($id));
            log_message('info', 'Sesión única: ' . $this->session->userdata('nombre_usuario') . ' cerró la sesión del usuario ' . $id);
            return array('ok' => true);
        }, true);
    }

    private function soloGerenciaGarzones() {
        if ((int)$this->session->userdata('id_rol') !== 1) throw new Exception('Solo gerencia puede administrar los equipos de garzones', 403);
        if ($this->session->userdata('modo_garzon')) throw new Exception('No disponible en el equipo de garzones', 403);
        $this->load->helper(array('tenant', 'garzones', 'sucursal_empresa'));
        $db = get_tenant_db($this);
        if (!garzon_columnas($db)) throw new Exception('Falta actualizar la base (módulo de garzones). Cierra sesión y vuelve a entrar.', 409);
        return $db;
    }

    /** Equipos de garzones (los vigentes primero) y las sucursales para elegir al vincular. */
    public function equiposGarzon() {
        $this->responderJson(function () {
            $db = $this->soloGerenciaGarzones();
            $sucursales = sucursales_base($db);
            $cookie = garzon_cookie_leer();
            $esteEquipo = $cookie && $cookie['con'] === (string)$this->session->userdata('nombre_conexion') ? (int)$cookie['id'] : 0;
            $anterior = garzon_cookie_anterior((string)$this->session->userdata('nombre_conexion'));   // v1.78.3
            $filas = $db->query("SELECT e.id_equipo_garzon AS id, e.nombre, COALESCE(e.id_sucursal_intranet, 0) AS id_sucursal, e.vigente,
                    to_char(e.fecha_creacion, 'DD-MM-YYYY HH24:MI') AS creado, to_char(e.ultimo_uso, 'DD-MM-YYYY HH24:MI') AS ultimo_uso,
                    to_char(e.fecha_baja, 'DD-MM-YYYY HH24:MI') AS baja, COALESCE(uc.nombre_usuario, '') AS creado_por
                FROM equipo_garzon_web e LEFT JOIN usuario uc ON uc.id_usuario = e.id_usuario_crea
                ORDER BY e.vigente DESC, e.id_equipo_garzon DESC LIMIT 100")->result();
            $equipos = array();
            foreach ($filas as $f) {
                $vig = $f->vigente === true || $f->vigente === 't';
                $equipos[] = array('id' => (int)$f->id, 'nombre' => $f->nombre, 'vigente' => $vig,
                    'sucursal' => (int)$f->id_sucursal > 0 ? (isset($sucursales[(int)$f->id_sucursal]) ? $sucursales[(int)$f->id_sucursal] : 'Sucursal ' . (int)$f->id_sucursal) : '',
                    'creado' => (string)$f->creado, 'creado_por' => (string)$f->creado_por, 'ultimo_uso' => (string)$f->ultimo_uso, 'baja' => (string)$f->baja,
                    'este' => $vig && (int)$f->id === $esteEquipo, 'anterior' => !$vig && (int)$f->id === $anterior);
            }
            $lista = array();
            foreach ($sucursales as $id => $nombre) $lista[] = array('id' => (int)$id, 'nombre' => $nombre);
            return array('equipos' => $equipos, 'sucursales' => count($lista) > 1 ? $lista : array(),
                'sucursal_actual' => sucursal_trabajo($db), 'activo' => garzon_config($db)['activo']);
        });
    }

    /**
     * "Usar este equipo para garzones": registra este navegador como equipo de garzones de la sucursal elegida y le deja
     * la llave en una cookie. La pantalla después cierra la sesión del administrador y muestra el PIN.
     */
    public function vincularEquipoGarzon() {
        $this->responderJson(function () {
            $db = $this->soloGerenciaGarzones();
            if (!garzon_config($db)['activo']) {
                throw new Exception('Primero marca "Usar el módulo de garzones" y presiona Guardar configuración.', 409);
            }
            $nombre = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)$this->input->post('nombre')));
            $sucursales = sucursales_base($db);
            $idSuc = (int)$this->input->post('id_sucursal');
            if (count($sucursales) > 1) {
                if (!isset($sucursales[$idSuc])) throw new Exception('Elige la sucursal (local) donde queda este equipo', 400);
            } else {
                $idSuc = count($sucursales) === 1 ? (int)key($sucursales) : 0;
            }
            $con = (string)$this->session->userdata('nombre_conexion');
            if (!preg_match('/^[A-Za-z0-9_-]{1,80}$/', $con)) throw new Exception('No se reconoce la conexión de la empresa. Cierra sesión y vuelve a entrar.', 409);
            // La pantalla del PIN no tiene sesión: busca la base de la empresa por el nombre de la conexión
            $this->load->library('ConexionesTenant');
            $this->conexionestenant->guardar($con, (string)$this->session->userdata('db_server'), (string)$this->session->userdata('bd_name'));
            // v1.78.3: si este navegador ya fue equipo de garzones (y se desvinculó), se reactiva ese mismo equipo
            $usado = garzon_equipo_reactivar($db, garzon_cookie_anterior($con), $nombre, $idSuc, (int)$this->session->userdata('id_usuario'));
            list($id, $llave) = $usado ?: garzon_equipo_crear($db, $nombre !== '' ? $nombre : 'Equipo de garzones', $idSuc, (int)$this->session->userdata('id_usuario'));
            garzon_cookie_poner($con, $id, $llave);
            log_message('info', 'Garzones: ' . $this->session->userdata('nombre_usuario') . ($usado ? ' reactivó' : ' vinculó') . ' el equipo ' . $id . ' (' . $nombre . ', sucursal ' . $idSuc . ')');
            return array('ok' => true, 'id' => $id, 'reactivado' => (bool)$usado, 'ir' => base_url() . 'index.php/Garzon/salir');
        }, true);
    }

    /** Desactiva un equipo de garzones: su navegador vuelve al ingreso normal (con correo y clave). */
    public function desactivarEquipoGarzon() {
        $this->responderJson(function () {
            $db = $this->soloGerenciaGarzones();
            $id = (int)$this->input->post('id');
            if (!garzon_equipo_desactivar($db, $id, (int)$this->session->userdata('id_usuario'))) {
                throw new Exception('El equipo no existe o ya estaba desactivado', 404);
            }
            $cookie = garzon_cookie_leer();
            if ($cookie && (int)$cookie['id'] === $id) garzon_cookie_borrar();
            log_message('info', 'Garzones: ' . $this->session->userdata('nombre_usuario') . ' desactivó el equipo ' . $id);
            return array('ok' => true);
        }, true);
    }

    private function responderJson($accion, $soloPost = false) {
        $this->output->set_content_type('application/json', 'utf-8');
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            return $this->output->set_status_header(401)->set_output(json_encode(array('error' => 'Sesión expirada, vuelve a ingresar')));
        }
        if ($soloPost && $this->input->method() !== 'post') {
            return $this->output->set_status_header(405)->set_output(json_encode(array('error' => 'Método no permitido')));
        }
        try {
            $this->output->set_output(json_encode($accion()));
        } catch (Exception $e) {
            $code = $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 500;
            $this->output->set_status_header($code)->set_output(json_encode(array('error' => $e->getMessage())));
        } catch (Throwable $e) {
            log_message('error', 'Configuraciones empresas: ' . $e->getMessage() . ' en ' . basename($e->getFile()) . ':' . $e->getLine());
            $this->output->set_status_header(500)->set_output(json_encode(array('error' => 'Error interno del servidor. Revisa el registro (log).')));
        }
    }
}
