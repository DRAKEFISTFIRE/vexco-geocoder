'use strict';
// Ejecutar: node tests/js/filters.test.js
const assert = require('node:assert/strict');
const F = require('../../public/assets/filters.js');

const rows = [
  { id: '1', name: 'Mallorca 401 S.L.', address: 'Carrer de Mallorca 401', city: 'Barcelona', zip: '08013', country: 'España',
    hasStreet: true, hasCity: true, hasZip: true, hasPortal: true, prep: 'lista', status: 'OK', reason: null },
  { id: '2', name: 'Solo Ciudad', address: null, city: 'Badalona', zip: null, country: null,
    hasStreet: false, hasCity: true, hasZip: false, hasPortal: false, prep: 'zona', status: 'OMITIDO', reason: 'Sin calle' },
  { id: '3', name: 'Sin datos', address: null, city: null, zip: null, country: null,
    hasStreet: false, hasCity: false, hasZip: false, hasPortal: false, prep: 'omitida', status: 'OMITIDO', reason: 'Sin calle ni ciudad' },
  { id: '4', name: 'Pendiente', address: 'Balmes 22', city: 'Barcelona', zip: '08007', country: 'España',
    hasStreet: true, hasCity: true, hasZip: true, hasPortal: true, prep: 'lista', status: null, reason: null },
];
const base = { text: '', statuses: [], hasCity: 'any', hasStreet: 'any', hasZip: 'any', hasPortal: 'any', prep: 'any' };
const ids = (f) => F.applyFilters(rows, { ...base, ...f }).map((r) => r.id);

assert.deepEqual(ids({}), ['1', '2', '3', '4'], 'sin filtros se ve todo');
assert.deepEqual(ids({ statuses: ['OMITIDO'] }), ['2', '3']);
assert.deepEqual(ids({ statuses: [F.NO_STATUS] }), ['4'], 'sin estado = SIN_PROCESAR');
assert.deepEqual(ids({ statuses: ['OK', F.NO_STATUS] }), ['1', '4']);
assert.deepEqual(ids({ hasCity: 'yes' }), ['1', '2', '4']);
assert.deepEqual(ids({ hasCity: 'no' }), ['3']);
assert.deepEqual(ids({ hasStreet: 'no', hasCity: 'yes' }), ['2'], 'sin calle pero con ciudad');
assert.deepEqual(ids({ prep: 'zona' }), ['2']);
assert.deepEqual(ids({ text: 'MALLORCA' }), ['1'], 'búsqueda sin mayúsculas');
assert.deepEqual(ids({ text: 'espana' }), ['1', '4'], 'búsqueda sin tildes');
assert.deepEqual(ids({ text: 'nada que coincida' }), []);

assert.deepEqual(F.countByStatus(rows), { OK: 1, OMITIDO: 2, SIN_PROCESAR: 1 });

const cols = F.COLUMNS.filter((c) => ['name', 'hasCity', 'reason'].includes(c.key));
const csv = F.toCsv([rows[1]], cols);
assert.ok(csv.startsWith('\uFEFF"Empresa";"¿Tiene ciudad?";"Motivo"'));
assert.ok(csv.includes('"Solo Ciudad";"sí";"Sin calle"'));

const evil = F.toCsv([{ name: '=HYPERLINK("x")', hasCity: false, reason: null }], cols);
assert.ok(evil.includes('"\'=HYPERLINK(""x"")"'), 'neutraliza fórmulas y escapa comillas');

assert.equal(new Set(F.COLUMNS.map((c) => c.key)).size, F.COLUMNS.length, 'claves de columna únicas');

console.log('filters.test.js: todo correcto');