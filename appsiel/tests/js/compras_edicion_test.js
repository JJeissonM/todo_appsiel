// NODE_PATH=/path/to/node_modules node appsiel/tests/js/compras_edicion_test.js
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {JSDOM} = require('jsdom');
const root = path.resolve(__dirname, '../../..');
const view = fs.readFileSync(path.join(root,'appsiel/resources/views/compras/show.blade.php'),'utf8');
const dom = new JSDOM(`<form id="form_edit"><input id="precio_unitario" value="119"><input id="cantidad" value="2"><input id="tasa_descuento" value="0">
<input id="valor_total_descuento"><input id="valor_total_descuento_no"><input id="precio_total"><input id="tipo" value="producto">
<input id="saldo_a_la_fecha" value="10"><input id="saldo_a_la_fecha2" value="10"><input id="cantidad_anterior" value="2"></form>
<button class="btn_save_modal" type="button">Guardar</button><div id="myModal"></div><div id="popup_alerta_danger"></div>`,{runScripts:'outside-only'});
const w = dom.window;
const $ = w.$ = w.jQuery = require('jquery')(w);
w.validar_input_numerico = input => $.isNumeric(input.val());
const alerts = []; w.alert = message => alerts.push(message);
let submitted = 0;
$('#form_edit').on('submit',event=>{event.preventDefault(); submitted++;});
const pending = [];
$.get = () => {const query = $.Deferred(); pending.push(query); return query.promise();};
const start = view.indexOf("$(document).on('input change keyup', '#precio_unitario'");
const end = view.indexOf("$('#enlace_anular').click",start);
assert.ok(start >= 0 && end > start);
w.eval(view.slice(start,end));
const balanceStart = view.indexOf('function validar_saldo_a_la_fecha()');
const balanceEnd = view.indexOf('\n\t});',balanceStart);
w.eval(view.slice(balanceStart,balanceEnd));
// Pegar con el ratón y cambiar de campo recalcula sin depender de una tecla.
$('#cantidad').val('3').trigger('input');
$('#precio_unitario').val('238').trigger('change');
$('#tasa_descuento').val('10').trigger('input');
assert.ok(Math.abs(Number($('#precio_total').val())-642.6)<1e-8);
assert.equal($('#saldo_a_la_fecha').val(),'11');
$('#cantidad').trigger('change').trigger('keyup');
assert.equal($('#saldo_a_la_fecha').val(),'11','Los eventos repetidos no alteran nuevamente el stock');
// Guardar también relee campos que hayan cambiado sin emitir eventos.
$('#cantidad').val('2'); $('#precio_unitario').val('119');
$('#valor_total_descuento').val('99999');
$('.btn_save_modal').trigger('click');
assert.equal(Number($('#precio_total').val()),214.2);
assert.equal(pending.length,1);
$('.btn_save_modal').trigger('click');
assert.equal(pending.length,2);
pending[0].resolve(0); pending[1].resolve(0);
assert.equal(submitted,1,'Dos validaciones pendientes solo envían una edición');
assert.equal($('.btn_save_modal').prop('disabled'),true);
// Una nueva edición conserva el manejador de guardar.
$('#form_edit').removeData('guardando'); $('.btn_save_modal').prop('disabled',false);
$('#tasa_descuento').val('100').trigger($.Event('keyup',{which:13}));
assert.equal($('#precio_total').val(),'0');
$('.btn_save_modal').trigger('click'); pending[2].resolve(0);
assert.equal(submitted,2,'El descuento del 100% permite guardar y el manejador sigue activo');
$('#form_edit').removeData('guardando'); $('.btn_save_modal').prop('disabled',false);
$('#cantidad').val('0'); $('.btn_save_modal').trigger('click');
assert.equal(pending.length,3);
assert.equal(alerts.length,1);
console.log('OK: edición con pegado, cambio de campo, Enter, recálculo antes de guardar, descuento total, stock y envío único.');
w.close();
