<script type="text/javascript">
$(document).ready(function () {
    var procesando = false;

    $('#formulario_contabilizar, #formulario_retirar').on('submit', function (event) {
        event.preventDefault();
        var formulario = this;
        var retirar = formulario.id === 'formulario_retirar';
        if (procesando || !formulario.checkValidity()) {
            if (!procesando) { formulario.reportValidity(); }
            return;
        }
        var seleccionado = $('#contabilizacion_proceso_id').val();
        if (retirar) {
            if (!seleccionado) {
                $('#contabilizacion_proceso_id').focus();
                return;
            }
            if (!window.confirm('¿Desea retirar la contabilización de ' + $('#contabilizacion_proceso_id option:selected').text() + '?')) {
                return;
            }
        }
        // Serializar solo el formulario que inició la acción, antes de bloquear.
        var datos = $(formulario).serialize();
        var botones = $('#btn_cargar, #btn_retirar');
        var estados = botones.map(function () { return this.disabled; }).get();
        procesando = true;
        botones.prop('disabled', true);
        $('#div_cargando, #div_spin').show();
        $('#div_resultado').empty();
        $.ajax({url: formulario.action, type: 'POST', dataType: 'html', data: datos})
            .done(function (respuesta) {
                var resultado = $('#div_resultado').html(respuesta).show();
                if (!retirar) {
                    resultado.find('[data-proceso-contabilizado]').each(function () {
                        var id = $(this).attr('data-proceso-contabilizado');
                        var selector = $('#contabilizacion_proceso_id');
                        if (!selector.find('option').filter(function () { return this.value === id; }).length) {
                            selector.append($('<option>').val(id).text($(this).attr('data-etiqueta')));
                        }
                        $('#sin_documentos_retirar').hide();
                    });
                }
                if (retirar && resultado.find('[data-proceso-retirado="true"]').length) {
                    $('#contabilizacion_proceso_id option').filter(function () { return this.value === seleccionado; }).remove();
                    $('#contabilizacion_proceso_id').val('');
                }
            })
            .fail(function (xhr) {
                var mensaje = xhr.status === 419 ? 'La sesión venció. Actualice la página antes de continuar.' :
                    'No se completó la solicitud. Consulte el estado del documento antes de reintentar.';
                $('#div_resultado').empty().append($('<div class="alert alert-danger">').text(mensaje)).show();
            })
            .always(function () {
                procesando = false;
                $('#div_cargando, #div_spin').hide();
                botones.each(function (indice) { this.disabled = estados[indice]; });
                var sinDocumentos = $('#contabilizacion_proceso_id option').length <= 1;
                $('#contabilizacion_proceso_id, #btn_retirar').prop('disabled', sinDocumentos);
            });
    });
});
</script>
