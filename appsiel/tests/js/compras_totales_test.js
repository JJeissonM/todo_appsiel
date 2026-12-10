// NODE_PATH=/path/to/node_modules node appsiel/tests/js/compras_totales_test.js
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {JSDOM} = require('jsdom');
const root = path.resolve(__dirname, '../../..');
const fields = ['inv_motivo_id','inv_bodega_id','inv_producto_id','costo_unitario','precio_unitario','base_impuesto','tasa_impuesto','valor_impuesto','cantidad','costo_total','precio_total','tasa_descuento','valor_total_descuento','contab_retencion_id','tasa_retencion','valor_retencion','retencion_fuente_concepto_anual_id','retencion_fuente_codigo'];
const inputs = ['inv_producto_id','cantidad','precio_unitario','tasa_descuento','existencia_actual','tasa_impuesto','precio_total','valor_unitario_descuento','valor_total_descuento'];
const dom = new JSDOM(`<table id="ingreso_registros"><thead><tr>${fields.map(f=>`<th data-override="${f}" style="display:none"></th>`).join('')}${Array.from({length:10},(_,i)=>`<th>visible_${i}</th>`).join('')}</tr></thead><tbody></tbody><tfoot><tr id="linea_ingreso_default"><td><div class="inv_motivo_id">1</div><select id="inv_motivo_id"><option value="1-entrada">Compra</option></select>${inputs.map(id=>`<input type="text" id="${id}" value="0">`).join('')}</td></tr></tfoot></table>
<input id="inv_bodega_id" value="1"><input id="url_id_transaccion" value="25"><input id="maneja_retenciones_compras" value="0"><input id="saldo_original"><input id="tipo_producto"><input id="valor_total_retefuente"><input id="retencion_id">
<div id="total_factura"></div><div id="subtotal"></div><div id="descuento"></div><div id="total_impuestos"></div><div id="total_cantidad"></div><div id="numero_lineas"></div><div id="div_cargando"></div><button id="btn_agregar_nueva_linea"></button>
<table id="ajena"><tr class="linea_registro"><td class="precio_total">28008</td><td class="base_impuesto">28008</td></tr></table>
<table id="tabla_registros_documento"><tbody></tbody></table>`, {runScripts:'outside-only'});
const w = dom.window;
const $ = w.$ = w.jQuery = require('jquery')(w);
$.fn.tooltip = $.fn.animate = function () { return this; };
let alerts = [];
w.Swal = {fire: message => alerts.push(message)};
w.set_cantidades_ingresadas = ()=>{};
w.validar_input_numerico = input => input.val() === '' || $.isNumeric(input.val());
w.eval(fs.readFileSync(path.join(root,'assets/js/compras/functions_create.js'),'utf8'));
w.eval(fs.readFileSync(path.join(root,'assets/js/jquery.tabletojson.min.js'),'utf8'));
const view = fs.readFileSync(path.join(root,'appsiel/resources/views/compras/create.blade.php'),'utf8');
for (const id of ['cantidad','precio_unitario','tasa_descuento']) {
    const start = view.indexOf(`$('#${id}').on('input change keyup', function(event){`);
    assert.ok(start >= 0);
    const end = view.indexOf('\n\t\t\t});',start) + '\n\t\t\t});'.length;
    w.eval(view.slice(start,end));
}
let queries = [];
$.get = () => { const query = $.Deferred(); queries.push(query); return query.promise(); };
const select = id => w.seleccionar_producto($(`<a data-producto_id="${id}">Producto ${id}</a>`));
const response = (price=119,tax=19) => ({existencia_actual:100,precio_compra:price,tasa_impuesto:tax,base_impuesto:price/(1+tax/100),tipo:'producto'});
const load = (id,price,tax) => { select(id); w.consultar_existencia(1,id); queries.at(-1).resolve(response(price,tax)); };
// No agrega mientras consulta; una respuesta anterior no pisa el producto actual.
select(1); w.consultar_existencia(1,1);
$('#cantidad').val(2); $('#precio_unitario').val(50);
assert.equal(w.agregar_nueva_linea(),false);
assert.equal($('#btn_agregar_nueva_linea').prop('disabled'),true);
select(2); w.consultar_existencia(1,2);
queries[1].resolve(response(238)); queries[0].resolve(response(119));
assert.equal($('#precio_unitario').val(),'238');
assert.equal(w.inv_producto_id,'2');
assert.equal($('#btn_agregar_nueva_linea').prop('disabled'),false);
select(3); w.consultar_existencia(1,3); w.reset_linea_ingreso_default();
queries[2].resolve(response(999));
assert.equal($('#precio_unitario').val(),'0');
select(4); w.consultar_existencia(1,4); queries[3].reject();
assert.equal(w.inv_producto_id,0); // El reset impide reutilizar los importes del producto fallido.
assert.equal(w.precio_unitario,0);
assert.equal($('#btn_agregar_nueva_linea').prop('disabled'),false);
assert.equal(alerts.length,1); alerts = [];
// Pegar con ratón actualiza el cálculo; agregar relee los campos incluso sin eventos.
load(5,119,19);
$('#cantidad').val('3').trigger('input');
$('#precio_unitario').val('238').trigger('change');
$('#tasa_descuento').val('10').trigger('input');
assert.ok(Math.abs(w.precio_total - 642.6) < 1e-8);
$('#cantidad').val('2'); $('#precio_unitario').val('119');
w.agregar_nueva_linea();
const row = $('#ingreso_registros tbody tr').last();
assert.equal(Number(row.find('.cantidad').text()),2);
assert.equal(Number(row.find('.precio_total').text()),214.2);
assert.equal(Number(row.find('.base_impuesto').text()),180);
assert.ok(Math.abs(Number(row.find('.valor_impuesto').text())-34.2)<1e-8);
assert.equal($('#total_factura').text(),'$ 214,2');
// Vacío, cero, negativo, infinito o texto no pueden reutilizar valores previos.
load(6,119,19);
for (const [field,value] of [['cantidad',''],['cantidad','0'],['cantidad','-1'],['precio_unitario','0'],['precio_unitario','abc'],['precio_unitario','Infinity'],['tasa_descuento','-1'],['tasa_descuento','101'],['tasa_descuento','']]) {
    $('#cantidad').val('2'); $('#precio_unitario').val('119'); $('#tasa_descuento').val('0');
    $('#'+field).val(value);
    assert.equal(w.agregar_nueva_linea(),false,`${field}=${value}`);
    assert.equal($('#ingreso_registros tbody tr').length,1);
}
// Enter recalcula impuestos y descuento antes de pasar al siguiente campo.
$('#cantidad').val('4').trigger($.Event('keyup',{which:13}));
$('#tasa_descuento').val('10').trigger($.Event('keyup',{which:13}));
assert.equal(w.cantidad,4);
assert.ok(Math.abs(w.base_impuesto_unitario-90)<1e-8);
$('#tasa_descuento').val('150').trigger('input');
assert.equal(w.tasa_descuento,100);
// Fixture compartida con la integración PHP: conserva el JSON real del plugin.
function payload() {
    $('#linea_ingreso_default').data('ignore',true);
    // jsdom no calcula dimensiones: se desactiva solo el filtro de visibilidad de filas.
    return JSON.parse(JSON.stringify($('#ingreso_registros').tableToJSON({ignoreHiddenRows:false}))).map(row=>Object.fromEntries(fields.map(f=>[f,row[f]])));
}
const discounted = payload();
$('#ingreso_registros tbody').empty(); w.hay_productos=0;
for (const [index,price,quantity] of [[665,2458,6],[384,1167,24],[751,1500,24],[172,1333.34,48],[707,3633.25,36],[378,2371.769,39]]) {
    load(index,price,0);
    $('#cantidad').val(String(quantity));
    w.agregar_nueva_linea();
}
assert.equal($('#total_factura').text(),'$ 366.052,31');
assert.equal($('#subtotal').text(),'$ 366.052,31');
assert.equal($('#total_cantidad').text(),'177');
assert.equal($('#ingreso_registros tbody tr').length,6);
const screenshot = payload();
assert.equal(screenshot.length,6);
assert.equal(Number(screenshot[5].precio_total),92498.991);
assert.equal(Number(screenshot[1].precio_total),28008);
$('#tabla_registros_documento tbody').append('<tr data-base-ica="100" data-total-compra="119"></tr>');
w.calcular_totales();
assert.equal($('#total_factura').text(),'$ 366.171,31');
$('#tabla_registros_documento tbody').empty();
$('#ingreso_registros tbody tr').eq(1).remove(); w.calcular_totales();
assert.equal($('#total_factura').text(),'$ 338.044,31');
const fixture = {screenshot,discounted};
const fixturePath = path.join(root,'appsiel/tests/fixtures/compras_frontend_lineas.json');
if (process.env.UPDATE_FIXTURES === '1') fs.writeFileSync(fixturePath,JSON.stringify(fixture,null,2)+'\n');
else assert.deepEqual(fixture,JSON.parse(fs.readFileSync(fixturePath,'utf8')));
// La sincronización al agregar respeta una base de retención editada manualmente.
$('#ingreso_registros tbody').empty();
$('#linea_ingreso_default td').append('<input id="base_retencion" type="number"><small id="valor_retencion_preview"></small><select id="contab_retencion_id"><option value="0">Sin retención</option><option value="1" data-tasa="2.5">2.5%</option></select>');
$('#maneja_retenciones_compras').val('1');
load(7,119,19);
$('#cantidad').val('2');
$('#base_retencion').val('50').trigger('input');
$('#contab_retencion_id').val('1').trigger('change');
w.agregar_nueva_linea();
const retained = $('#ingreso_registros tbody tr').last();
assert.equal(retained.find('.base_retencion').text(),'50.00');
assert.equal(retained.find('.valor_retencion').text(),'1.25');
assert.equal($('#total_factura').text(),'$ 236,75');
$('#maneja_retenciones_compras').val('0');
load(8,119,19);
$('#cantidad').val('1'); $('#tasa_descuento').val('100');
w.agregar_nueva_linea();
assert.equal($('#ingreso_registros tbody tr').last().find('.precio_total').text(),'0');
console.log('OK: respuestas fuera de orden, errores de consulta, pegado, validación al agregar, Enter, IVA, descuentos, capturas, alcance de sumas y JSON para guardado.');
w.close();
