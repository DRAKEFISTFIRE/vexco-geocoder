/* Lógica pura de la tabla (filtros, recuentos, CSV). Sin DOM: se prueba con Node. */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) {
    module.exports = factory();
  } else {
    root.GeoFilters = factory();
  }
}(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  /** Columnas disponibles. «shown» indica si se ven al abrir la página. */
  var COLUMNS = [
    { key: 'name', label: 'Empresa', shown: true },
    { key: 'domain', label: 'Dominio', shown: false },
    { key: 'address', label: 'Calle', shown: true },
    { key: 'city', label: 'Ciudad', shown: true },
    { key: 'zip', label: 'CP', shown: true },
    { key: 'country', label: 'País', shown: false },
    { key: 'hasStreet', label: '¿Tiene calle?', shown: false, bool: true },
    { key: 'hasPortal', label: '¿Tiene portal?', shown: false, bool: true },
    { key: 'hasCity', label: '¿Tiene ciudad?', shown: true, bool: true },
    { key: 'hasZip', label: '¿Tiene CP?', shown: false, bool: true },
    { key: 'prep', label: 'Preparación', shown: false },
    { key: 'status', label: 'Estado', shown: true },
    { key: 'lat', label: 'Latitud', shown: false },
    { key: 'lon', label: 'Longitud', shown: false },
    { key: 'reason', label: 'Motivo', shown: true },
    { key: 'date', label: 'Fecha', shown: false },
    { key: 'id', label: 'ID', shown: false }
  ];

  var NO_STATUS = 'SIN_PROCESAR';

  function fold(value) {
    return String(value == null ? '' : value)
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .toLowerCase();
  }

  function statusOf(row) {
    return row.status || NO_STATUS;
  }

  function triState(filter, value) {
    if (filter === 'yes') { return value === true; }
    if (filter === 'no') { return value === false; }
    return true;
  }

  /**
   * f = { text, statuses: [..] (vacío = todos), hasCity, hasStreet, hasZip, hasPortal ('any'|'yes'|'no'),
   *       prep ('any'|'lista'|'zona'|'omitida') }
   */
  function applyFilters(rows, f) {
    var text = fold(f.text || '').trim();
    var statuses = f.statuses || [];

    return rows.filter(function (row) {
      if (statuses.length > 0 && statuses.indexOf(statusOf(row)) === -1) { return false; }
      if (!triState(f.hasCity, row.hasCity)) { return false; }
      if (!triState(f.hasStreet, row.hasStreet)) { return false; }
      if (!triState(f.hasZip, row.hasZip)) { return false; }
      if (!triState(f.hasPortal, row.hasPortal)) { return false; }
      if (f.prep && f.prep !== 'any' && row.prep !== f.prep) { return false; }
      if (text === '') { return true; }

      return fold([row.name, row.domain, row.address, row.city, row.zip, row.country, row.reason, row.id].join(' '))
        .indexOf(text) !== -1;
    });
  }

  function countByStatus(rows) {
    var counts = {};
    rows.forEach(function (row) {
      var s = statusOf(row);
      counts[s] = (counts[s] || 0) + 1;
    });
    return counts;
  }

  function cellText(row, column) {
    var value = row[column.key];
    if (column.bool) { return value ? 'sí' : 'no'; }

    return value == null ? '' : String(value);
  }

  /** CSV con «;» (Excel en español). Neutraliza celdas que empiezan por = + - @ (inyección de fórmulas). */
  function toCsv(rows, columns) {
    function quote(text) {
      if (/^[=+\-@\t\r]/.test(text)) { text = "'" + text; }

      return '"' + text.replace(/"/g, '""') + '"';
    }
    var lines = [columns.map(function (c) { return quote(c.label); }).join(';')];
    rows.forEach(function (row) {
      lines.push(columns.map(function (c) { return quote(cellText(row, c)); }).join(';'));
    });

    return '\uFEFF' + lines.join('\r\n');
  }

  return {
    COLUMNS: COLUMNS,
    NO_STATUS: NO_STATUS,
    statusOf: statusOf,
    applyFilters: applyFilters,
    countByStatus: countByStatus,
    cellText: cellText,
    toCsv: toCsv
  };
}));