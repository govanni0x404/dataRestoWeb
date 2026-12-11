<script>
var base_url = "<?php echo base_url(); ?>";
var tablaUsuarios;
var rolesMap = {};

$(document).ready(function() {
    cargarRolesParaTabla(function() {
        ListadoDeUsuarios();
    });
});

function cargarRolesParaTabla(callback) {
    $.get(base_url + "index.php/Usuario/ListadoRoles", function(response) {
        if (typeof response === "string") {
            try {
                response = JSON.parse(response);
            } catch(e) {
                console.error("ERROR al cargar roles");
                return;
            }
        }
        
        // Crear mapa de roles: {id: nombre}
        response.forEach(function(r) {
            rolesMap[r.id_rol] = r.nombre_rol;
        });
        
        console.log("Mapa de roles cargado:", rolesMap);
        
        if (callback && typeof callback === 'function') {
            callback();
        }
    });
}

function showTableLoader(message) {
    $('#dynamic-table-loader').remove();
    
    var loaderHtml = 
        '<div id="dynamic-table-loader" style="' +
        'position: absolute; top: 0; left: 0; right: 0; bottom: 0; ' +
        'background: rgba(246, 241, 232, 0.95); ' +
        'display: flex; flex-direction: column; align-items: center; justify-content: center; ' +
        'z-index: 100; gap: 12px;">' +
        '<div style="width: 40px; height: 40px; border: 4px solid rgba(180, 67, 46,0.18); ' +
        'border-top-color: #B4432E; border-radius: 50%; animation: spin 0.8s linear infinite;"></div>' +
        '<div style="color: #3A2A22; font-size: 14px;">' + (message || 'Cargando...') + '</div>' +
        '</div>';
    
    var $wrapper = $('#tablaUsuarios').closest('.dataTables_wrapper');
    if ($wrapper.length === 0) {
        $wrapper = $('#tablaUsuarios').parent();
    }
    
    $wrapper.css('position', 'relative');
    $wrapper.append(loaderHtml);
}   

function hideTableLoader() {
    $('#dynamic-table-loader').fadeOut(200, function() {
        $(this).remove();
    });
}

function ListadoDeUsuarios() {
    if (tablaUsuarios && $.fn.dataTable.isDataTable('#tablaUsuarios')) {
        try {
            tablaUsuarios.destroy();
        } catch(e) {
            console.warn("Error al destruir tabla:", e);
        }
    }
    
    tablaUsuarios = $("#tablaUsuarios").DataTable({
        "ajax": {
            "url": base_url + "index.php/Usuario/ListadoDeUsuarios",
            "type": "POST", // ✅ Agregar tipo
            "data": {},
            beforeSend: function () {
                showTableLoader("Cargando Usuarios...");
            },
            complete: function () {
                hideTableLoader();
            },
            error: function (xhr, error, thrown) {
                console.error("Error en AJAX:", error, thrown);
                hideTableLoader();
            }
        },
        "bPaginate": true,
        "bProcessing": false,
        "pageLength": 10,
        "lengthChange": false,
        "select": true,
        "dom": "Bfrtip",
        "ordering": true,
        "filter": true,
        "info": false,
        "footer": false,
        "responsive": {
            details: {
                type: 'column',
                target: -1
            }
        },
        "columns": [
            {
                mData: "id_usuario",
                className: "text-center"
            },
            {
                mData: "nombre_usuario",
                className: "text-left"
            },
            {
                mData: "id_rol",
                className: "text-left",
                render: function(data) {
                    return rolesMap[String(data)] || rolesMap[parseInt(data)] || 'ROL ' + data;
                }
            },
            {
                mData: "tiene_pin",
                className: "text-center",
                render: function(data) { return data ? '<span class="label label-info">SÍ</span>' : '—'; }
            },
            {
                mData: "vigente",
                className: "text-center",
                render: function(data) {
                    var vigente = (data === true || data === "true" || data === "t" || data === 1);
                    if (vigente) {
                        return '<span class="label label-success">ACTIVO</span>';
                    } else {
                        return '<span class="label label-danger">INACTIVO</span>';
                    }
                }
            }
        ],
        'language': {
            select: {
                rows: {
                    _: " (Seleccionadas %d filas)",
                    0: " (Presione una línea a seleccionar)",
                    1: " (1 Fila seleccionada)"
                }
            }
        },
        "buttons": []
    });
    
    tablaUsuarios.on('select', function(e, dt, type, indexes) {
        var rowData = tablaUsuarios.rows(indexes).data().toArray();
        
        // Modo edición
        modoEdicion = true;
        
        $("#idUsuario").val(rowData[0].id_usuario);
        $("#nombreUsuario").val(rowData[0].nombre_usuario);
        // 14-11-2026: la clave no viaja al navegador; vacía = se conserva la actual
        $("#claveUsuario, #claveUsuario2").val('');
        // v1.77.0: el PIN tampoco viaja; vacío = se conserva el actual
        $('#pinGarzon, #pinGarzon2').val('').prop('disabled', false);
        $('#quitarPin').prop('checked', false);
        $('#divQuitarPin').toggle(!!rowData[0].tiene_pin);
        $('#lblPinGarzon').text(rowData[0].tiene_pin ? 'NUEVO PIN GARZÓN (vacío: se conserva el actual)' : 'PIN GARZÓN (4 números)');
        $('#lblClaveUsuario').text('NUEVA CLAVE (dejar vacío para no cambiarla)');
        $('#claveUsuario').attr('placeholder', 'Dejar vacío para no cambiarla');
        
        // El rol se fija cuando el combo ya está cargado (antes un setTimeout de 200 ms; si la consulta
        // tardaba más el combo quedaba vacío y al grabar se enviaba id_rol vacío)
        cargarRoles(function() {
            $("#rolUsuario").val(rowData[0].id_rol);
        });

        // Convertir el valor booleano a string para el select
        var vigenteValue = rowData[0].vigente === true || rowData[0].vigente === 't' || rowData[0].vigente === 'true' ? 'true' : 'false';
        $("#vigente").val(vigenteValue);
        
        // Mostrar campos de edición
        $('#divNombreUsuario').show();
        $('#divClaveUsuario').show();
        $('#divIdUsuario').show();
        $('#divVigente').show();
        
        $('#tituloModalUsuario h4').text('EDITAR USUARIO');
        
        $('#ModalNuevoUsuario').modal('show');
    });
}
</script>