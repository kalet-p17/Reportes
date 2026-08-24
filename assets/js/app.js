/**
 * JavaScript Principal - Sistema de Llamados de Atención SENA
 */

$(document).ready(function() {
    // =====================================================
    // TOGGLE SIDEBAR
    // =====================================================
    $('#toggle-sidebar').on('click', function() {
        $('#sidebar').toggleClass('active');
    });

    // =====================================================
    // DATATABLES - Inicialización automática
    // =====================================================
    if ($.fn.DataTable) {
        $('.datatable').DataTable({
            language: {
                search: "Buscar:",
                lengthMenu: "Mostrar _MENU_ registros",
                info: "Mostrando _START_ a _END_ de _TOTAL_ registros",
                infoEmpty: "No hay registros disponibles",
                infoFiltered: "(filtrado de _MAX_ registros totales)",
                paginate: {
                    first: "Primero",
                    last: "Último",
                    next: "Siguiente",
                    previous: "Anterior"
                },
                zeroRecords: "No se encontraron resultados"
            },
            pageLength: 20,
            order: [[0, 'desc']]
        });
    }

    // =====================================================
    // SWEETALERT - Confirmaciones
    // =====================================================
    window.confirmarEliminar = function(url, nombre) {
        Swal.fire({
            title: '¿Está seguro?',
            text: `¿Desea eliminar el registro de ${nombre}? Esta acción no se puede deshacer.`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc3545',
            cancelButtonColor: '#6c757d',
            confirmButtonText: 'Sí, eliminar',
            cancelButtonText: 'Cancelar'
        }).then((result) => {
            if (result.isConfirmed) {
                window.location.href = url;
            }
        });
    };

    window.confirmarAccion = function(url, texto, boton = 'Confirmar') {
        Swal.fire({
            title: '¿Confirmar acción?',
            text: texto,
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#00843D',
            cancelButtonColor: '#6c757d',
            confirmButtonText: boton,
            cancelButtonText: 'Cancelar'
        }).then((result) => {
            if (result.isConfirmed) {
                window.location.href = url;
            }
        });
    };

    // =====================================================
    // AUTOCOMPLETAR APRENDICES (AJAX)
    // =====================================================
    if ($('#busqueda_aprendiz').length) {
        let timeout;
        $('#busqueda_aprendiz').on('input', function() {
            clearTimeout(timeout);
            const query = $(this).val().trim();
            if (query.length < 2) {
                $('#resultados_busqueda').empty().hide();
                return;
            }
            timeout = setTimeout(function() {
                $.ajax({
                    url: BASE_URL + '/api/buscar_aprendiz.php',
                    method: 'GET',
                    data: { q: query },
                    dataType: 'json',
                    success: function(data) {
                        const $results = $('#resultados_busqueda');
                        $results.empty();
                        if (data.length > 0) {
                            data.forEach(function(item) {
                                $results.append(
                                    `<a href="#" class="list-group-item list-group-item-action item-aprendiz"
                                       data-id="${item.id}" data-nombre="${item.nombres} ${item.apellidos}"
                                       data-doc="${item.tipo_doc} ${item.numero_doc}" data-ficha="${item.numero_ficha}">
                                        <strong>${item.nombres} ${item.apellidos}</strong><br>
                                        <small class="text-muted">${item.tipo_doc.toUpperCase()} ${item.numero_doc} - Ficha: ${item.numero_ficha}</small>
                                    </a>`
                                );
                            });
                            $results.show();
                        } else {
                            $results.append('<div class="list-group-item text-muted">No se encontraron resultados</div>');
                            $results.show();
                        }
                    }
                });
            }, 300);
        });

        $(document).on('click', '.item-aprendiz', function(e) {
            e.preventDefault();
            $('#id_aprendiz').val($(this).data('id'));
            $('#busqueda_aprendiz').val($(this).data('nombre') + ' (' + $(this).data('doc') + ')');
            $('#resultados_busqueda').empty().hide();
            $('#info_aprendiz_seleccionado').html(
                `<div class="alert alert-info">
                    <i class="fas fa-user-check me-2"></i>
                    <strong>${$(this).data('nombre')}</strong> - ${$(this).data('doc')} - Ficha: ${$(this).data('ficha')}
                </div>`
            ).show();
            // Verificar llamados del aprendiz
            verificarLlamadosAprendiz($(this).data('id'));
        });
    }

    // =====================================================
    // VERIFICAR LLAMADOS AL SELECCIONAR APRENDIZ
    // =====================================================
    function verificarLlamadosAprendiz(idAprendiz) {
        const tipo = $('input[name="tipo"]:checked').val();
        const etapa = $('#etapa').val();
        if (!tipo || !etapa) return;

        $.ajax({
            url: BASE_URL + '/api/verificar_llamados.php',
            method: 'GET',
            data: { id_aprendiz: idAprendiz, tipo: tipo, etapa: etapa },
            dataType: 'json',
            success: function(data) {
                mostrarEstadoLlamados(data);
            }
        });
    }

    function mostrarEstadoLlamados(data) {
        const $alerta = $('#alerta_llamados');
        $alerta.empty();

        if (data.status === 'bloqueado') {
            $alerta.html(`
                <div class="alert alert-danger">
                    <i class="fas fa-ban me-2"></i><strong>Bloqueado:</strong> ${data.mensaje}
                    <br><a href="${BASE_URL}/modules/planes_mejoramiento/registrar.php?id_aprendiz=${data.id_aprendiz}&tipo=${data.tipo}" class="btn btn-danger btn-sm mt-2">
                        <i class="fas fa-clipboard-list me-1"></i>Crear Plan de Mejoramiento
                    </a>
                </div>
            `);
            $('button[type="submit"]').prop('disabled', true);
        } else if (data.status === 'segundo_llamado') {
            $alerta.html(`
                <div class="alert alert-warning">
                    <i class="fas fa-exclamation-triangle me-2"></i><strong>Atención:</strong> ${data.mensaje}
                </div>
            `);
            $('#campo_orientaciones').show().find('textarea').prop('required', true);
            $('button[type="submit"]').prop('disabled', false);
        } else {
            $alerta.html(`
                <div class="alert alert-success">
                    <i class="fas fa-check-circle me-2"></i>Llamado #${data.count} de permitidos.
                </div>
            `);
            $('#campo_orientaciones').hide().find('textarea').prop('required', false);
            $('button[type="submit"]').prop('disabled', false);
        }
    }

    // Cambio de tipo/etapa
    $('input[name="tipo"]').on('change', function() {
        const idAprendiz = $('#id_aprendiz').val();
        if (idAprendiz) verificarLlamadosAprendiz(idAprendiz);
        if ($(this).val() === 'academico') {
            $('#campo_etapa').show();
        } else {
            $('#campo_etapa').hide();
        }
    });

    $('#etapa').on('change', function() {
        const idAprendiz = $('#id_aprendiz').val();
        if (idAprendiz) verificarLlamadosAprendiz(idAprendiz);
    });

    // =====================================================
    // FECHA LÍMITE AUTOMÁTICA PARA PLANES ACADÉMICOS
    // =====================================================
    $('#fecha_inicio_plan').on('change', function() {
        const tipo = $('#tipo_plan').val();
        if (tipo === 'academico') {
            const fecha = new Date($(this).val());
            fecha.setDate(fecha.getDate() + 20);
            const yyyy = fecha.getFullYear();
            const mm = String(fecha.getMonth() + 1).padStart(2, '0');
            const dd = String(fecha.getDate()).padStart(2, '0');
            $('#fecha_limite_plan').val(`${yyyy}-${mm}-${dd}`);
        }
    });

    // =====================================================
    // PREVIEW DE ARCHIVO CSV
    // =====================================================
    if ($('#csv_file').length) {
        $('#csv_file').on('change', function(e) {
            const file = e.target.files[0];
            if (!file) return;

            if (!file.name.endsWith('.csv')) {
                Swal.fire('Error', 'Seleccione un archivo CSV válido.', 'error');
                $(this).val('');
                return;
            }

            const reader = new FileReader();
            reader.onload = function(event) {
                const lines = event.target.result.split('\n');
                if (lines.length < 2) {
                    Swal.fire('Error', 'El archivo está vacío o no tiene datos.', 'error');
                    return;
                }

                let html = '<table class="table table-sm table-bordered"><thead><tr>';
                const headers = lines[0].split(',');
                headers.forEach(h => { html += `<th>${h.trim()}</th>`; });
                html += '</tr></thead><tbody>';

                const maxRows = Math.min(lines.length, 11);
                for (let i = 1; i < maxRows; i++) {
                    if (lines[i].trim() === '') continue;
                    html += '<tr>';
                    const cols = lines[i].split(',');
                    cols.forEach(c => { html += `<td>${c.trim()}</td>`; });
                    html += '</tr>';
                }
                html += '</tbody></table>';

                if (lines.length > 11) {
                    html += `<p class="text-muted small">Mostrando 10 de ${lines.length - 1} registros</p>`;
                }

                $('#csv_preview').html(html).show();
            };
            reader.readAsText(file);
        });
    }

    // =====================================================
    // EXPORTAR - Generar PDF o CSV
    // =====================================================
    window.exportarReporte = function(formato) {
        const params = new URLSearchParams(window.location.search);
        params.set('exportar', formato);
        window.location.href = BASE_URL + '/modules/reportes/exportar.php?' + params.toString();
    };
});

// Variable BASE_URL para JavaScript
var BASE_URL = '/Reportes';
