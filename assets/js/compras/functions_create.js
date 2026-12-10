
var dias_plazo, dias_plazo_original;
// Variables de cada línea de ingresos de registros.
var producto_id, precio_total, costo_total, base_impuesto_total, valor_impuesto_total, tasa_impuesto, valor_total_descuento, cantidad, inv_producto_id, inv_bodega_id, inv_motivo_id;
var costo_unitario = 0;
var precio_unitario = 0;
var base_impuesto_unitario = 0;
var valor_impuesto_unitario = 0;
var valor_unitario_descuento = 0;
var tasa_descuento = 0;
var tasa_retencion = 0;
var valor_retencion = 0;

var hay_productos = 0;

var ya_esta;
var consulta_producto_version = 0;
var consulta_producto_pendiente = false;

function maneja_retenciones_compras()
{
    return $('#maneja_retenciones_compras').val() == '1';
}

function cargar_retenciones_fuente()
{
    if (!maneja_retenciones_compras() || ($('#url_id_transaccion').val() != 25 && $('#url_id_transaccion').val() != 48)) {
        return false;
    }

    $.get('../compras_retenciones_fuente_activas')
        .done(function (respuesta) {
            var select = $('#contab_retencion_id');
            if (!select.length) {
                return false;
            }

            select.html('');
            select.append('<option value="0" data-tasa="0">Sin retención</option>');

            for (var i = 0; i < respuesta.length; i++) {
                var item = respuesta[i];
                var label = item.id + ' - ' + item.descripcion + ' (' + item.tasa_retencion + '%)';
                select.append('<option value="' + item.id + '" data-tasa="' + item.tasa_retencion + '">' + label + '</option>');
            }
        });
}

function ocultar_columna_motivo_lineas_compra()
{
    return $('#ingreso_registros').attr('data-ocultar-columna-motivo') == '1';
}

function get_tasa_retencion_seleccionada()
{
    var tasa = parseFloat($('#contab_retencion_id option:selected').attr('data-tasa'));
    if (!$.isNumeric(tasa)) {
        tasa = 0;
    }
    return tasa;
}

function calcular_valor_retencion_linea(precio_unitario_linea, cantidad_linea, tasa_impuesto_linea, tasa_retencion_linea)
{
    var valor_bruto = parseFloat(precio_unitario_linea) * parseFloat(cantidad_linea);
    var divisor_iva = 1 + parseFloat(tasa_impuesto_linea) / 100;
    if (!$.isNumeric(divisor_iva) || divisor_iva <= 0) {
        divisor_iva = 1;
    }

    var base_sin_iva = valor_bruto / divisor_iva;
    var cuantia_minima = parseFloat($('#linea_ingreso_default').data('retencion_fuente_cuantia_minima_pesos')) || 0;
    if (base_sin_iva < cuantia_minima) {
        return 0;
    }

    var valor = base_sin_iva * parseFloat(tasa_retencion_linea) / 100;
    if (!$.isNumeric(valor)) {
        valor = 0;
    }

    return valor;
}

$.fn.actualizar_medio_recaudo = function(){

    var texto_total_recaudos = this.html().substring(1);
    
    if( parseFloat( texto_total_recaudos ) == 0 )
    {
        return false;
    }

};

/**
 * 
 */
function calcular_totales()
{	
    var cantidad = 0.0;
    var subtotal = 0.0;
    var valor_total_descuento = 0.0;
    var total_impuestos = 0.0;
    var total_factura = 0.0;
    var total_retencion = 0.0;
    $('#ingreso_registros > tbody > tr.linea_registro').each(function()
    {
        cantidad += parseFloat( $(this).find('.cantidad').text() ) || 0;
        subtotal += parseFloat( $(this).find('.base_impuesto').text() ) || 0;
        valor_total_descuento += parseFloat( $(this).find('.valor_total_descuento').text() ) || 0;
        total_impuestos += parseFloat( $(this).find('.valor_impuesto').text() ) || 0;
        total_factura += parseFloat( $(this).find('.precio_total').text() ) || 0;
        if (maneja_retenciones_compras()) {
            total_retencion += parseFloat( $(this).find('.valor_retencion').text() ) || 0;
        }

    });
    $('#tabla_registros_documento > tbody > tr[data-base-ica]').each(function () {
        var base = parseFloat($(this).attr('data-base-ica')) || 0;
        var total = parseFloat($(this).attr('data-total-compra')) || 0;
        subtotal += base;
        total_factura += total;
        total_impuestos += total - base;
    });
    $('#total_cantidad').text( new Intl.NumberFormat("de-DE").format( cantidad ) );

    // Subtotal (Sumatoria de base_impuestos por cantidad)
    //var valor = ;
    $('#subtotal').text( '$ ' + new Intl.NumberFormat("de-DE").format( (subtotal + valor_total_descuento).toFixed(2) )  );

    $('#descuento').text( '$ ' + new Intl.NumberFormat("de-DE").format( valor_total_descuento.toFixed(2) )  );

    // Total impuestos (Sumatoria de valor_impuesto por cantidad)
    $('#total_impuestos').text( '$ ' + new Intl.NumberFormat("de-DE").format( total_impuestos.toFixed(2) ) );

    $('#lbl_total_retefuente').text( '-$ ' + new Intl.NumberFormat("de-DE").format( total_retencion.toFixed(2) ) );
    $('#valor_total_retefuente').val( total_retencion.toFixed(2) );
    $('#retencion_id').val(0);

    var total_reteica = typeof calcular_reteica === 'function' ? calcular_reteica(subtotal) : 0;

    // Total factura neta
    $('#total_factura').text( '$ ' + new Intl.NumberFormat("de-DE").format( (total_factura - total_retencion - total_reteica).toFixed(2) ) );
    
}

/**
 * 
 * @param {*} item 
 */
function tecla_enter_on_keyup( item )
{
    if( item.attr('data-proveedor_id') === undefined )
    {
        alert('El proveedor ingresado no existe.');
        reset_campos_formulario();
    }else{
        seleccionar_proveedor( item );
    }
}

/**
 * 
 * @returns 
 */
function validar_documento_proveedor()
{
    url = '../compras_validar_documento_proveedor';
    $.get( url, { proveedor_id: $('#proveedor_id').val(), doc_proveedor_prefijo: $('#doc_proveedor_prefijo').val(), doc_proveedor_consecutivo: $('#doc_proveedor_consecutivo').val() } )
        .done(function( data ) {

            if( data == 'true' )
            {
                ya_esta = true;
                $('#doc_proveedor_consecutivo').focus();
                $('#popup_alerta').show();
                $('#popup_alerta').css('background-color','red');
                $('#popup_alerta').text( 'Ya existe una factura ingresada para el proveedor con ese prefijo y consecutivo: ' + $('#doc_proveedor_prefijo').val() + ' - ' + $('#doc_proveedor_consecutivo').val() );
            }else{
                ya_esta = false;
            }
        });

    return ya_esta;
}

// Valores unitarios
function calcular_retencion_sobre_base(base, tasa)
{
    var minima = parseFloat($('#linea_ingreso_default').data('retencion_fuente_cuantia_minima_pesos')) || 0;
    if (base < minima) return 0;
    return Math.round(base * tasa) / 100;
}

function actualizar_base_retencion()
{
    var campo = $('#base_retencion');
    if (!campo.length) return;
    if (!campo.data('manual')) {
        campo.val((Math.max(0, base_impuesto_unitario * (parseFloat(cantidad) || 0))).toFixed(2));
    }
    var base = Number(campo.val());
    var tasa = get_tasa_retencion_seleccionada();
    var valor = $('#contab_retencion_id').val() > 0 ? calcular_retencion_sobre_base(base, tasa) : 0;
    $('#valor_retencion_preview').text(campo.val() !== '' && isFinite(base) && base >= 0
        ? 'Retención: $ ' + valor.toFixed(2) : 'Base inválida');
}

function validar_base_retencion()
{
    var campo = $('#base_retencion');
    if (!campo.length) return true;
    var texto = campo.val();
    var base = Number(texto);
    if (texto === '' || !isFinite(base) || base < 0 || base > 9999999999999.99 || !/^\d+(\.\d{1,2})?$/.test(texto)) {
        Swal.fire({icon: 'error', title: 'Base de retención inválida', text: 'Ingrese una base mayor o igual a cero, con máximo dos decimales.'});
        campo.focus();
        return false;
    }
    return true;
}

$(document).on('input', '#base_retencion', function () {
    $(this).data('manual', true);
    actualizar_base_retencion();
});
$(document).on('change', '#contab_retencion_id', actualizar_base_retencion);

function calcular_impuestos()
{
    var precio_compra = precio_unitario - valor_unitario_descuento;

    base_impuesto_unitario = precio_compra / ( 1 + tasa_impuesto / 100 );

    valor_impuesto_unitario = precio_compra - base_impuesto_unitario;

    costo_unitario = base_impuesto_unitario;
    actualizar_base_retencion();
}

function calcular_valor_descuento()
{
    // El descuento se calcula cuando el precio tiene el IVA incluido
    valor_unitario_descuento = precio_unitario * tasa_descuento / 100;
    $('#valor_unitario_descuento').val( valor_unitario_descuento );

    valor_total_descuento = valor_unitario_descuento * cantidad;
    $('#valor_total_descuento').val( valor_total_descuento );
}


function reset_descuento()
{
    $('#tasa_descuento').val( 0 );
    calcular_valor_descuento();
}
			

function seleccionar_proveedor(item_sugerencia)
{
    // Asignar descripción al TextInput
    $('#proveedor_input').val( item_sugerencia.html() );
    $('#proveedor_input').css( 'background-color','white ' );

    // Asignar Campos ocultos
    $('#proveedor_id').val( item_sugerencia.attr('data-proveedor_id') );
    $('#clase_proveedor_id').val( item_sugerencia.attr('data-clase_proveedor_id') );
    $('#liquida_impuestos').val( item_sugerencia.attr('data-liquida_impuestos') );
    $('#declarante_renta').val( item_sugerencia.attr('data-declarante_renta') || 'declarante' );
    $('#retencion_fuente_concepto_default_id').val( item_sugerencia.attr('data-retencion_fuente_concepto_default_id') || 0 );
    $('#lbl_declarante_renta').val( $('#declarante_renta').val() == 'no_declarante' ? 'No declarante' : 'Declarante' );
    $('#lbl_retencion_fuente_concepto_default').val( parseInt($('#retencion_fuente_concepto_default_id').val()) > 0 ? 'Configurado en proveedor' : 'Automático según producto/servicio' );
    $('#core_tercero_id').val( item_sugerencia.attr('data-core_tercero_id') );

    // Asignar resto de campos
    $('#vendedor_id').val( item_sugerencia.attr('data-vendedor_id') );

    var bodega_id = item_sugerencia.attr('data-inv_bodega_id');
    if ( bodega_id == 0 ) {
        bodega_id = $('#inv_bodega_default_id').val();
    }

    $('#inv_bodega_id').val( bodega_id );
    bloquear_bodega_por_proveedor_url();

    var forma_pago = 'contado';
    dias_plazo = parseInt( item_sugerencia.attr('data-dias_plazo') );
    dias_plazo_original = parseInt( item_sugerencia.attr('data-dias_plazo') );
    if ( dias_plazo > 0 )
    { 
        forma_pago = 'credito';
        $('#fecha_vencimiento').removeAttr( 'readonly' );
        $('#mostrar_medios_recaudos').attr('style','display:none');
    }
    $('#forma_pago').val( forma_pago ).trigger('change.cuentaDirecta');

    // Para llenar la fecha de vencimiento
    var fecha = new Date( $('#fecha').val() );
    
    $('#fecha_vencimiento').val( actualizar_fecha_vencimiento( fecha) );
    
    //Hacemos desaparecer el resto de sugerencias
    $('#div_list_suggestions').html('');
    $('#div_list_suggestions').hide();

    reset_tabla_ingreso();

    consultar_entradas_pendientes();

    $('#doc_proveedor_prefijo').focus();
}

function bloquear_bodega_por_proveedor_url()
{
    if ($('#url_proveedor_id').val() == '' || $('#url_proveedor_id').val() == undefined) {
        return false;
    }

    $('#inv_bodega_id').attr('disabled', 'disabled');

    if (!$('#inv_bodega_id_disabled_value').length) {
        $('#inv_bodega_id').after('<input type="hidden" name="inv_bodega_id" id="inv_bodega_id_disabled_value">');
    }

    $('#inv_bodega_id_disabled_value').val($('#inv_bodega_id').val());
}

// Recibe objeto Date()
function actualizar_fecha_vencimiento( fecha )
{
    if ( $('#forma_pago').val() == 'contado' )
    {
        dias_plazo = 0;
    }else{
        dias_plazo = dias_plazo_original;
    }

    fecha.setDate( fecha.getDate() + (dias_plazo + 1) );
    
    var mes = fecha.getMonth() + 1; // Se le suma 1, Los meses van de 0 a 11
    var dia = fecha.getDate();// Se le suma 1,

    if( mes < 10 )
    {
        mes = '0' + mes;
    }

    if( dia < 10 )
    {
        dia = '0' + dia;
    }

    return fecha.getFullYear() + '-' +  mes + '-' + dia;
}

function seleccionar_producto(item_sugerencia)
{
    reset_linea_ingreso_default();
    var fila = $('#linea_ingreso_default');

    // Asignar ID del producto al campo oculto
    inv_producto_id = item_sugerencia.attr('data-producto_id');

    // Asignar ID del motivo al campo oculto
    var mov = $('#inv_motivo_id').val().split('-');
    fila.find('.inv_motivo_id').html( mov[0] );

    // Asignar descripción del producto al TextInput
    $('#inv_producto_id').val( item_sugerencia.html() );
    //Hacemos desaparecer el resto de sugerencias
    $('#suggestions').html('');
    $('#suggestions').hide();
}

// Asignar valores de existecia_actual y costo_unitario
function consultar_existencia(bodega_id, producto_id)
{
    var version = ++consulta_producto_version;
    consulta_producto_pendiente = true;
    $('#btn_agregar_nueva_linea').prop('disabled', true);
    $('#div_cargando').show();
    var url = '../compras_consultar_existencia_producto';

    var consulta = $.get( url, { transaccion_id: $('#core_tipo_transaccion_id').val(), liquida_impuestos: $('#liquida_impuestos').val(), bodega_id: bodega_id, producto_id: producto_id, fecha: $('#fecha').val(), proveedor_id: $('#proveedor_id').val() } )
        .done(function( respuesta ) {
            if (version !== consulta_producto_version || String(producto_id) !== String(inv_producto_id)) return;

            consulta_producto_pendiente = false;
            $('#btn_agregar_nueva_linea').prop('disabled', false);
            $('#div_cargando').hide();
        
            // Se valida la existencia actual
            $('#existencia_actual').val(respuesta.existencia_actual);
            $('#saldo_original').val( respuesta.existencia_actual );
            $('#tipo_producto').val(respuesta.tipo);

            $('#existencia_actual').attr('style','background-color:#97D897;'); // color verde

            if (respuesta.existencia_actual<=0)
            {
                $('#existencia_actual').attr('style','background-color:#FF8C8C;'); // color rojo
                
                var mov = $('#inv_motivo_id').val().split('-');
                // Si no es un motivo de entrada, no se permite seguir con existencia 0
                if ( mov[1] != 'entrada' && respuesta.tipo != 'servicio' ) 
                {	
                    $('#inv_producto_id').select();
                    return false;
                }
            }

            costo_unitario = respuesta.precio_compra;
            precio_unitario = respuesta.precio_compra;
            tasa_impuesto = respuesta.tasa_impuesto;

            if ( tasa_impuesto > 0 )
            {
                costo_unitario = respuesta.base_impuesto;
            }

            // Asignar datos a los controles (formateados visualmente para el usuario)
            //var precio_compra = 
            $('#precio_unitario').val( respuesta.precio_compra  );
            $('#tasa_impuesto').val( respuesta.tasa_impuesto + '%' );
            seleccionar_retencion_fuente_producto(respuesta);

            // Se pasa a ingresar las cantidades
            $('#cantidad').removeAttr('disabled');
            $('#cantidad').attr('style','background-color:white;');
            if ($('#ingreso_registros').attr('data-ocultar-cantidad') === '1') {
                $('#cantidad').val(1).trigger('keyup');
                $('#precio_unitario').select();
            } else {
                $('#cantidad').select();
            }

            return true;
        });
    consulta.fail(function () {
        if (version !== consulta_producto_version) return;
        reset_linea_ingreso_default();
        Swal.fire({icon: 'error', title: 'Alerta!', text: 'No se pudieron consultar los datos del producto. Selecciónelo nuevamente.'});
    });
}

function seleccionar_retencion_fuente_producto(respuesta)
{
    var select = $('#contab_retencion_id');
    if (!select.length) {
        return false;
    }

    var contab_retencion_id = parseInt(respuesta.contab_retencion_id);
    if (!$.isNumeric(contab_retencion_id) || contab_retencion_id <= 0) {
        select.val('0');
        tasa_retencion = 0;
        valor_retencion = 0;
        return false;
    }

    if (!select.find('option[value="' + contab_retencion_id + '"]').length) {
        var label = contab_retencion_id + ' - ' + respuesta.retencion_fuente_concepto + ' (' + respuesta.tasa_retencion + '%)';
        select.append('<option value="' + contab_retencion_id + '" data-tasa="' + respuesta.tasa_retencion + '">' + label + '</option>');
    }

    select.val(contab_retencion_id);
    tasa_retencion = parseFloat(respuesta.tasa_retencion) || 0;
    $('#linea_ingreso_default').data('retencion_fuente_concepto_anual_id', respuesta.retencion_fuente_concepto_anual_id || 0);
    $('#linea_ingreso_default').data('retencion_fuente_codigo', respuesta.retencion_fuente_codigo || '');
    $('#linea_ingreso_default').data('retencion_fuente_cuantia_minima_pesos', respuesta.retencion_fuente_cuantia_minima_pesos || 0);

    return true;
}

/*
    validar_existencia_actual
*/
function validar_existencia_actual()
{
    // Si es una factura de compras, documento equivalente o documento soporte en adquisiciones, no se valida la existencia
    if( $('#url_id_transaccion').val() == 25 || $('#url_id_transaccion').val() == 29 || $('#url_id_transaccion').val() == 48 ) 
    { 
        return true;
    }

    // Se valida para las notas crédito directas (salidas de inventarios)
    if ( $('#tipo_producto').val() == 'servicio') { return true; }

    if ( parseFloat( $('#existencia_actual').val() ) < 0 ) 
    {
        alert('Saldo negativo a la fecha.');
        $('#cantidad').val('');
        $('#cantidad').select();
        return false;
    }/**/

    return true;
}


var numero_linea = 1;
function agregar_nueva_linea()
{
    if (consulta_producto_pendiente || !sincronizar_valores_linea_compra()) return false;
    if (!validar_base_retencion()) return false;
    if ( !calcular_precio_total() )
    {
        return false;
    }

    if ( !validar_existencia_actual() )
    {
        return false;
    }

    if( $('#url_id_transaccion').val() == 40 ) 
    { 
        // Si es una Nota Crédito Directa (salida de invetario)
        validacion_saldo_movimientos_posteriores();
    }else{
        agregar_la_linea()
    }

    
}

function agregar_la_linea()
{
    // Se escogen los campos de la fila ingresada
    var fila = $('#linea_ingreso_default');

    // agregar nueva fila a la tabla
    $('#ingreso_registros').find('tbody:last').append('<tr class="linea_registro" data-numero_linea="'+numero_linea+'">' + generar_string_celdas( fila ) + '</tr>');
    
    // Se calculan los totales
    calcular_totales();

    hay_productos++;
    $('#numero_lineas').text(hay_productos);
    set_cantidades_ingresadas();

    // Bajar el Scroll hasta el final de la página
    $("html, body").animate( { scrollTop: $(document).height()+"px"} );

    reset_linea_ingreso_default();

    numero_linea++;
}

// Crea la cadena de la celdas que se agregarán a la línea de ingreso de productos
// Debe ser complatible con las columnas de la tabla de ingreso de registros
function generar_string_celdas( fila )
{
    var celdas = [];
    var num_celda = 0;
    
    celdas[ num_celda ] = '<td style="display: none;"><div class="inv_motivo_id">'+ fila.find('.inv_motivo_id').html() +'</div></td>';
    
    num_celda++;

    celdas[ num_celda ] = '<td style="display: none;"><div class="inv_bodega_id">'+ $('#inv_bodega_id').val() +'</div></td>';
    
    num_celda++;

    celdas[ num_celda ] = '<td style="display: none;"><div class="inv_producto_id">'+ inv_producto_id +'</div></td>';
    
    num_celda++;

    celdas[ num_celda ] = '<td style="display: none;"><div class="costo_unitario">'+ costo_unitario +'</div></td>';
    
    num_celda++;

    celdas[ num_celda ] = '<td style="display: none;"><div class="precio_unitario">'+ precio_unitario +'</div></td>';
    
    num_celda++;

    celdas[ num_celda ] = '<td style="display: none;"><div class="base_impuesto">'+ base_impuesto_unitario * cantidad +'</div></td>';
    
    num_celda++;

    celdas[ num_celda ] = '<td style="display: none;"><div class="tasa_impuesto">'+ tasa_impuesto +'</div></td>';
    
    num_celda++;

    celdas[ num_celda ] = '<td style="display: none;"><div class="valor_impuesto">'+ valor_impuesto_unitario * cantidad +'</div></td>';
    
    num_celda++;

    celdas[ num_celda ] = '<td style="display: none;"><div class="cantidad">'+ cantidad +'</div></td>';
    
    num_celda++;

    celdas[ num_celda ] = '<td style="display: none;"><div class="costo_total">'+ costo_unitario * cantidad +'</div></td>';
    
    num_celda++;

    celdas[ num_celda ] = '<td style="display: none;"><div class="precio_total">'+ precio_total +'</div></td>';
    
    num_celda++;

    celdas[ num_celda ] = '<td style="display: none;"><div class="tasa_descuento">'+ tasa_descuento +'</div></td>';
    
    num_celda++;

    celdas[ num_celda ] = '<td style="display: none;"><div class="valor_total_descuento">'+ valor_total_descuento +'</div></td>';

    num_celda++;

    var aplica_retencion_fuente = maneja_retenciones_compras() && ($('#url_id_transaccion').val() == 25 || $('#url_id_transaccion').val() == 48);
    var contab_retencion_id = 0;
    tasa_retencion = 0;
    valor_retencion = 0;
    if (aplica_retencion_fuente) {
        contab_retencion_id = parseInt($('#contab_retencion_id').val());
        if (!$.isNumeric(contab_retencion_id)) {
            contab_retencion_id = 0;
        }

        tasa_retencion = get_tasa_retencion_seleccionada();
        if (contab_retencion_id > 0 && tasa_retencion > 0) {
            valor_retencion = calcular_retencion_sobre_base(Number($('#base_retencion').val()), tasa_retencion);
        }
    } else {
        valor_retencion = 0;
    }

    celdas[ num_celda ] = '<td style="display: none;"><div class="contab_retencion_id">'+ contab_retencion_id +'</div></td>';

    num_celda++;

    celdas[ num_celda ] = '<td style="display: none;"><div class="tasa_retencion">'+ tasa_retencion +'</div></td>';

    num_celda++;

    celdas[ num_celda ] = '<td style="display: none;"><div class="valor_retencion">'+ valor_retencion.toFixed(2) +'</div></td>';

    num_celda++;

    celdas[ num_celda ] = '<td style="display: none;"><div class="retencion_fuente_concepto_anual_id">'+ (aplica_retencion_fuente ? ($('#linea_ingreso_default').data('retencion_fuente_concepto_anual_id') || 0) : 0) +'</div></td>';

    num_celda++;

    celdas[ num_celda ] = '<td style="display: none;"><div class="retencion_fuente_codigo">'+ (aplica_retencion_fuente ? ($('#linea_ingreso_default').data('retencion_fuente_codigo') || '') : '') +'</div></td>';

    num_celda++;
    if (aplica_retencion_fuente) {
        celdas[num_celda++] = '<td style="display:none"><div class="base_retencion">' + Number($('#base_retencion').val()).toFixed(2) + '</div></td>';
    }


    celdas[ num_celda ] = '<td> &nbsp; </td>';
    
    num_celda++;

    celdas[ num_celda ] = '<td> <span style="background-color:#F7B2A3;">'+ inv_producto_id + "</span> " + $('#inv_producto_id').val() + '</td>';
    
    num_celda++;

    if (!ocultar_columna_motivo_lineas_compra()) {
        celdas[ num_celda ] = '<td>'+ $('#inv_motivo_id option:selected').text() + '</td>';

        num_celda++;
    }

    celdas[ num_celda ] = '<td> '+ $('#existencia_actual').val() + '</td>';
    
    num_celda++;

    celdas[ num_celda ] = '<td>'+ cantidad + ' </td>';
    
    num_celda++;

    celdas[ num_celda ] = '<td> '+ '$ ' + new Intl.NumberFormat("de-DE").format( precio_unitario ) + '</td>';
    
    num_celda++;

    celdas[ num_celda ] = '<td>'+ tasa_descuento + '% </td>';
    
    num_celda++;
    // ¿se va  amostrar valor del descuento?
    celdas[ num_celda ] = '<td> '+ '$ ' + new Intl.NumberFormat("de-DE").format( valor_total_descuento.toFixed(2) ) + '</td>';
    
    num_celda++;

    if (aplica_retencion_fuente) {
        celdas[num_celda++] = '<td>$ ' + new Intl.NumberFormat('de-DE').format(Number($('#base_retencion').val())) + '</td>';
        var texto_retencion = $('#contab_retencion_id option:selected').text();
        if (contab_retencion_id <= 0) {
            texto_retencion = 'Sin retención';
        }
        celdas[ num_celda ] = '<td>'+ texto_retencion + '</td>';
        
        num_celda++;
    }

    celdas[ num_celda ] = '<td>'+ $('#tasa_impuesto').val() + '</td>';
    
    num_celda++;

    var btn_borrar = "<button type='button' class='btn btn-danger btn-xs btn_eliminar'><i class='fa fa-btn fa-trash'></i></button>";

    celdas[ num_celda ] = '<td> '+ '$ ' + new Intl.NumberFormat("de-DE").format( precio_total.toFixed(2) ) + ' </td><td>' + btn_borrar + '</td>';

    var cantidad_celdas = celdas.length;
    var string_celdas = '';
    for (var i = 0; i < cantidad_celdas; i++)
    {
        string_celdas = string_celdas + celdas[i];
    }

    return string_celdas;
}



function cambiar_action_form( nueva_accion )
{
    var accion = $('#form_create').attr('action');
    var n = accion.search('compras');

    if( n === -1 )
    {
        // No está la palabra compras
        n = accion.search('factura_entrada_pendiente');
        $('#form_create').attr('action', accion.substr(0,n) + nueva_accion );
    }else{
        $('#form_create').attr('action', accion.substr(0,n) + nueva_accion );
    }
}


// Para las notas crédito directas (salida de inventario)
function calcular_nuevo_saldo_a_la_fecha()
{
    // 0 es la cantidad_original
    var nuevo_saldo = parseFloat( $('#saldo_original').val() ) + 0 - parseFloat( $('#cantidad').val() );

    $('#existencia_actual').val( nuevo_saldo );
}

function validacion_saldo_movimientos_posteriores( )
{

    // Se escogen los campos de la fila ingresada
    var fila = $('#linea_ingreso_default');

    var url = '../inv_validacion_saldo_movimientos_posteriores/' + $('#inv_bodega_id').val() + '/' + inv_producto_id + '/' + $('#fecha').val() + '/' + cantidad + '/' + $('#existencia_actual').val() + '/salida';

    $.get( url )
        .done( function( data ) {
            if ( data != 0 )
            {
                $('#popup_alerta_danger').show();
                $('#popup_alerta_danger').text( data );
            }else{
                $('#popup_alerta_danger').hide();
                agregar_la_linea();
            }
        });
}



function consultar_entradas_pendientes()
{
    $('#div_entradas_pendientes').hide();
    $('#listado_entradas_seleccionadas').hide();
    $('#tabla_registros_documento').find('tbody').html( '' );
    url = '../compras_consultar_entradas_pendientes';
    $.get( url, { core_tercero_id: $('#core_tercero_id').val() } )
        .done(function( data ) {
            if ( data != 'sin_registros')
            {
                $('#div_entradas_pendientes').show( 500 );
                $('#listado_entradas_pendientes').html( data );
                $('.td_boton').show();
                $('.btn_agregar_documento').show();
                $('#div_ingreso_registros').hide();
            }else{
                $('#div_ingreso_registros').show( 500 );
            }
            return false;
        });/**/
}


var control_requeridos; // es global para que se pueda usar dentro de la función each() de abajo
function validar_requeridos()
{
    control_requeridos = true;
    $( "*[required]" ).each(function() {
        if ( $(this).val() == "" )
        {
            $(this).focus();
            alert( 'Este campo es requerido: ' + $(this).attr('name') );
            control_requeridos = false;
            return false;
        }
    });

    return control_requeridos;
}

function reset_campos_formulario()
{
    $('#proveedor_id').val( '' );
    $('#proveedor_input').css( 'background-color','#FF8C8C' );
    $('#vendedor_id').val( '' );
    $('#inv_bodega_id').val( '' );
    $('#forma_pago').val( 'contado' ).trigger('change.cuentaDirecta');
    $('#fecha_vencimiento').val( '' );
    $('#lista_precios_id').val( '' );
    $('#lista_descuentos_id').val( '' );
    $('#liquida_impuestos').val( '' );
    $('#declarante_renta').val( 'declarante' );
    $('#retencion_fuente_concepto_default_id').val( 0 );
    $('#lbl_declarante_renta').val( 'Declarante' );
    $('#lbl_retencion_fuente_concepto_default').val( 'Automático según producto/servicio' );
}

function reset_tabla_ingreso()
{
    $('.linea_registro').each(function( ){
        $(this).remove();
    });

    // reset totales
    $('#total_cantidad').text( '0' );

    // Subtotal (Sumatoria de base_impuestos por cantidad)
    $('#subtotal').text( '$ 0' );

    $('#descuento').text( '$ 0' );

    // Total impuestos (Sumatoria de valor_impuesto por cantidad)
    $('#total_impuestos').text( '$ 0' );

    // Total factura  (Sumatoria de precio_total)
    $('#total_factura').text( '$ 0' );
    $('#lbl_total_retefuente').text( '-$ 0' );
    $('#valor_total_retefuente').val(0);
    $('#reteica_reset').trigger('click');


    reset_linea_ingreso_default()
}


function reset_linea_ingreso_default()
{
    // Invalida también las respuestas que lleguen después de cambiar o borrar la línea.
    consulta_producto_version++;
    consulta_producto_pendiente = false;
    inv_producto_id = 0;
    $('#btn_agregar_nueva_linea').prop('disabled', false);
    $('#div_cargando').hide();
    $('#base_retencion').data('manual', false).val('');
    $('#valor_retencion_preview').text('');
    $('#linea_ingreso_default input[type="text"]').val('0');
    $('#linea_ingreso_default input[type="text"]').attr('style','background-color:#ECECE5;');
    $('#linea_ingreso_default input[type="text"]').attr('disabled','disabled');

    $('#inv_motivo_id').attr('style','background-color:#ECECE5;');
    $('#inv_motivo_id').attr('disabled','disabled');

    $('#precio_unitario').removeAttr('style');
    $('#precio_unitario').removeAttr('disabled');

    $('#precio_total').removeAttr('style');
    $('#precio_total').removeAttr('disabled');

    $('#tasa_descuento').removeAttr('style');
    $('#tasa_descuento').removeAttr('disabled');

    $('#valor_total_descuento').removeAttr('style');
    $('#valor_total_descuento').removeAttr('disabled');

    $('#valor_unitario_descuento').removeAttr('style');
    $('#valor_unitario_descuento').removeAttr('disabled');

    $('#inv_producto_id').val('');
    $('#inv_producto_id').removeAttr('style');
    $('#inv_producto_id').removeAttr('disabled');
    $('#inv_producto_id').select();
    $("[data-toggle='tooltip']").tooltip('show');

    if ($('#contab_retencion_id').length) {
        $('#contab_retencion_id').val('0');
    }
    $('#linea_ingreso_default').data('retencion_fuente_concepto_anual_id', 0);
    $('#linea_ingreso_default').data('retencion_fuente_codigo', '');
    $('#linea_ingreso_default').data('retencion_fuente_cuantia_minima_pesos', 0);

    producto_id = 0; precio_total = 0; costo_total = 0; base_impuesto_total = 0; valor_impuesto_total = 0; tasa_impuesto = 0; tasa_descuento = 0; tasa_retencion = 0; valor_retencion = 0; valor_total_descuento = 0; cantidad = 0; costo_unitario = 0; precio_unitario = 0; base_impuesto_unitario = 0; valor_impuesto_unitario = 0; valor_unitario_descuento = 0;
}

function sincronizar_valores_linea_compra()
{
    if (!(Number(inv_producto_id) > 0)) {
        Swal.fire({icon: 'error', title: 'Alerta!', text: 'Seleccione un producto antes de agregar la línea.'});
        $('#inv_producto_id').select();
        return false;
    }
    var campos = ['cantidad', 'precio_unitario', 'tasa_descuento'];
    for (var i = 0; i < campos.length; i++) {
        var campo = $('#' + campos[i]);
        var valor = campo.val();
        if (!$.isNumeric(valor) || !isFinite(Number(valor)) ||
            (i < 2 ? Number(valor) <= 0 : Number(valor) < 0 || Number(valor) > 100)) {
            Swal.fire({icon: 'error', title: 'Alerta!', text: 'Revise la cantidad, el precio unitario y el porcentaje de descuento.'});
            campo.select();
            return false;
        }
    }
    cantidad = Number($('#cantidad').val());
    precio_unitario = Number($('#precio_unitario').val());
    tasa_descuento = Number($('#tasa_descuento').val());
    calcular_valor_descuento();
    calcular_impuestos();
    return true;
}

function calcular_precio_total()
{

	if (cantidad <= 0 || cantidad == undefined) {
        Swal.fire({
			icon: "error",
			title: "Alerta!",
			text: 'No ha ingresado Cantidad.',
		});

		return false;
	}

	if ( precio_unitario == 0 ) {
        Swal.fire({
			icon: "error",
			title: "Alerta!",
			text: 'Precio Unitario no puede ser cero (0).',
		});

        $('#precio_unitario').select();

		return false;
	}

	// Descuento del 100%
	if (precio_unitario == valor_unitario_descuento) {
		precio_total = 0;
		$("#precio_total").val(precio_total);
		$("#popup_alerta_danger").hide();
		return true;
	}
    
    precio_total = (precio_unitario - valor_unitario_descuento) * cantidad;
    
    $('#precio_total').val(0);

    if( $.isNumeric( precio_total ) && precio_total > 0 )
    {
        $('#precio_total').val( precio_total );
        return true;
    }else{
        precio_total = 0;
        return false;
    }
}


function validar_todo()
{
    if ($('#reteica_editor').is(':visible')) {
        alert('Confirme o elimine la edición de ReteICA antes de guardar.');
        return false;
    }
    if ( validar_documento_proveedor() ) { return false; }

    if ( !validar_bodega_compra() ) { return false; }
    
    if ( !validar_requeridos() ) { return false; }

    if( hay_productos == 0) 
    {
        alert('No ha ingresado productos.');
        reset_linea_ingreso_default();
        return false;		  			
    }

    return true;
}

function validar_bodega_compra()
{
    var campo_bodega = $('#inv_bodega_id');
    var bodega_id = parseInt(campo_bodega.val(), 10);

    if (campo_bodega.length && (!$.isNumeric(bodega_id) || bodega_id <= 0)) {
        Swal.fire({
            icon: 'warning',
            title: '¡Atención!',
            text: 'Debe seleccionar la bodega donde ingresará la mercancía.'
        }).then(function () {
            var input_combobox = campo_bodega.next('.custom-combobox').find('.custom-combobox-input');
            if (input_combobox.length) {
                input_combobox.focus();
            } else {
                campo_bodega.focus();
            }
        });
        return false;
    }

    return true;
}

// Conserva el DOM completo durante la validación del servidor y permite corregir y reintentar.
function enviar_formulario_compra()
{
    var formulario = $('#form_create');
    if (formulario.data('guardando-compra')) { return; }
    var fecha = $('#fecha');
    var fecha_deshabilitada = fecha.prop('disabled');
    fecha.prop('disabled', false);
    var datos = formulario.serialize();
    fecha.prop('disabled', fecha_deshabilitada);
    formulario.data('guardando-compra', true);
    $('#btn_guardar').prop('disabled', true);
    $('#div_cargando').show();

    return $.ajax({
        url: formulario.attr('action'),
        type: 'POST',
        data: datos,
        dataType: 'json',
        headers: { Accept: 'application/json' }
    }).done(function (respuesta) {
        if (respuesta && respuesta.redirect_url) {
            window.location.assign(respuesta.redirect_url);
        } else {
            Swal.fire({icon: 'warning', title: 'No se pudo verificar el guardado',
                text: 'Los datos siguen en pantalla. Verifique si la compra se registró antes de intentar guardarla nuevamente.'});
        }
    }).fail(function (xhr) {
        var respuesta = xhr.responseJSON || {};
        var mensaje = respuesta.message;
        if (!mensaje && xhr.status === 422) {
            var errores = respuesta.errors || respuesta;
            var mensajes = [];
            $.each(errores, function (campo, errores_campo) {
                if (Array.isArray(errores_campo)) { mensajes = mensajes.concat(errores_campo); }
            });
            mensaje = mensajes.join('\n');
        }
        if (!mensaje) {
            mensaje = 'No se pudo completar el guardado. Los datos siguen en pantalla. Verifique la conexión y si la compra se registró antes de reintentar.';
        }
        Swal.fire({icon: 'error', title: 'No se pudo guardar la compra', text: mensaje});
    }).always(function () {
        formulario.data('guardando-compra', false);
        $('#btn_guardar').prop('disabled', false);
        $('#div_cargando').hide();
    });
}
