// Run against the HTML exported with ORDEN_COMPRA_EDIT_HTML by OrdenCompraEdicionTest.
const fs = require('fs');
const assert = require('assert');
const {JSDOM} = require('jsdom');
const html = fs.readFileSync(process.argv[2], 'utf8');
const dom = new JSDOM(html, {url: 'http://localhost/orden_compra/1/edit?id=9&id_modelo=177&id_transaccion=6', runScripts: 'outside-only'});
const {window} = dom;
const $ = require('jquery')(window);
window.$ = window.jQuery = $;
$.fx.off = true;
$.fn.tooltip = function() { return this; };
$.expr.filters.visible = el => $(el).css('display') !== 'none';
let submissions = 0;
window.HTMLFormElement.prototype.submit = function() { submissions++; };
window.alert = message => { throw Error(message); };
window.get_fecha_hoy = () => '2099-01-01';
$.get = () => { throw Error('Unexpected request'); };
window.eval(fs.readFileSync(process.argv[3], 'utf8'));
const script = [...window.document.scripts].find(s => s.textContent.includes('function generar_string_celdas'));
assert(script, 'Rendered order script exists');
window.eval(script.textContent);
window.document.dispatchEvent(new window.Event('DOMContentLoaded'));
window.dispatchEvent(new window.Event('load'));
setTimeout(() => {
    try {
        assert.equal($('#fecha').val(), '2026-12-16', 'Retains stored date');
        assert.equal($('#forma_pago').prop('disabled'), false, 'Payment condition is editable and submitted');
        assert.equal($('#inv_bodega_id').prop('disabled'), true, 'Retains the provider warehouse');
        assert($('#proveedor_id').val());
        assert($('#proveedor_input').val());
        assert.equal($('#ingreso_registros tbody .linea_registro').length, 1);
        assert.equal($('#total_factura').text().trim(), '$ 119');
        $('#ingreso_registros .btn_editar_linea').first().trigger('click');
        assert.equal($('#cantidad').val(), '1');
        // Paste/change values, then use the green button without pressing Enter.
        $('#cantidad').val('2.5').trigger('input');
        $('#precio_unitario').val('119').trigger('change');
        $('#tasa_descuento').val('10').trigger('input');
        assert.equal(Number($('#precio_total').val()), 267.75);
        $('#btn_agregar_nueva_linea').trigger('click');
        const row = $('#ingreso_registros tbody .linea_registro');
        assert.equal(row.length, 1);
        assert.equal(row.children().length, $('#ingreso_registros thead th').length, 'Hidden and visible columns align');
        assert.equal(Number(row.find('.cantidad').text()), 2.5);
        assert.equal(Number(row.find('.precio_unitario').text()), 119);
        assert.equal(Number(row.find('.precio_total').text()), 267.75);
        assert.equal($('#total_factura').text().trim(), '$ 267,75');
        $('#btn_guardar').trigger('click');
        assert.equal(submissions, 1);
        const lines = JSON.parse($('#lineas_registros').val());
        assert.equal(lines.length, 1);
        assert.equal(Number(lines[0].cantidad), 2.5);
        assert.equal(Number(lines[0].precio_total), 267.75);
        assert.equal(Number(lines[0].tasa_descuento), 10);
        assert.equal(Number(lines[0].inv_producto_id), Number(row.find('.inv_producto_id').text()));
        console.log('OK: precarga, edición con ratón, pegado, descuentos, columnas y envío de líneas.');
        window.close();
    } catch (error) { console.error(error); process.exitCode = 1; window.close(); }
}, 20);
