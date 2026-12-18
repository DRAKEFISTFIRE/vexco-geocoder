/* Interfaz de la app web. La lógica de filtros está en filters.js (GeoFilters). */
(function () {
  'use strict';

  var F = window.GeoFilters;
  var STORAGE_KEY = 'geo.columns.v1';
  var $ = function (id) { return document.getElementById(id); };

  var rows = [];
  var selectedStatuses = [];
  var visible = loadVisibleColumns();

  /* ---------- columnas visibles (se recuerdan; si el almacenamiento falla, se usan las de por defecto) ---------- */
  function loadVisibleColumns() {
    var defaults = {};
    F.COLUMNS.forEach(function (c) { defaults[c.key] = c.shown; });
    try {
      var saved = JSON.parse(localStorage.getItem(STORAGE_KEY) || 'null');
      if (saved && typeof saved === 'object') {
        F.COLUMNS.forEach(function (c) {
          if (typeof saved[c.key] === 'boolean') { defaults[c.key] = saved[c.key]; }
        });
      }
    } catch (e) { /* sin almacenamiento: valores por defecto */ }

    return defaults;
  }

  function saveVisibleColumns() {
    try { localStorage.setItem(STORAGE_KEY, JSON.stringify(visible)); } catch (e) { /* se ignora */ }
  }

  function shownColumns() {
    return F.COLUMNS.filter(function (c) { return visible[c.key]; });
  }

  /* ---------- helpers de DOM (siempre textContent: los datos vienen de HubSpot) ---------- */
  function el(tag, attrs, text) {
    var node = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) { node.setAttribute(k, attrs[k]); });
    if (text != null) { node.textContent = text; }

    return node;
  }

  function currentFilters() {
    return {
      text: $('f-text').value,
      statuses: selectedStatuses,
      hasCity: $('f-city').value,
      hasStreet: $('f-street').value,
      hasZip: $('f-zip').value,
      hasPortal: $('f-portal').value,
      prep: $('f-prep').value
    };
  }

  function message(text, isError) {
    var box = $('message');
    box.hidden = !text;
    box.textContent = text || '';
    box.className = isError ? 'error' : '';
  }

  /* ---------- pintado ---------- */
  function renderColumnToggles() {
    var box = $('cols');
    box.textContent = '';
    F.COLUMNS.forEach(function (c) {
      var label = el('label', { 'class': 'inline' });
      var input = el('input', { type: 'checkbox' });
      input.checked = !!visible[c.key];
      input.addEventListener('change', function () {
        visible[c.key] = input.checked;
        saveVisibleColumns();
        renderTable();
      });
      label.appendChild(input);
      label.appendChild(document.createTextNode(' ' + c.label));
      box.appendChild(label);
    });
  }

  function renderChips() {
    var box = $('chips');
    box.textContent = '';
    var counts = F.countByStatus(rows);
    Object.keys(counts).sort().forEach(function (status) {
      var chip = el('button', { type: 'button', 'class': 'chip st-' + status }, status + ' · ' + counts[status]);
      var active = selectedStatuses.indexOf(status) !== -1;
      chip.setAttribute('aria-pressed', String(active));
      chip.addEventListener('click', function () {
        var i = selectedStatuses.indexOf(status);
        if (i === -1) { selectedStatuses.push(status); } else { selectedStatuses.splice(i, 1); }
        renderChips();
        renderTable();
      });
      box.appendChild(chip);
    });
  }

  function renderCell(row, column) {
    var td = el('td');
    if (column.bool) {
      var yes = row[column.key] === true;
      td.appendChild(el('span', { 'class': 'yn ' + (yes ? 'yes' : 'no'), 'aria-label': yes ? 'sí' : 'no' }, yes ? '✓' : '✗'));
    } else if (column.key === 'status') {
      var status = F.statusOf(row);
      td.appendChild(el('span', { 'class': 'badge st-' + status }, status));
    } else if (column.key === 'reason') {
      td.className = 'reason';
      td.textContent = row.reason || row.prepReason || '';
    } else {
      td.textContent = F.cellText(row, column);
    }

    return td;
  }

  function renderTable() {
    var columns = shownColumns();
    var filtered = F.applyFilters(rows, currentFilters());
    var thead = document.querySelector('#table thead');
    var tbody = document.querySelector('#table tbody');
    thead.textContent = '';
    tbody.textContent = '';

    var headRow = el('tr');
    columns.forEach(function (c) { headRow.appendChild(el('th', { scope: 'col' }, c.label)); });
    thead.appendChild(headRow);

    filtered.forEach(function (row) {
      var tr = el('tr');
      columns.forEach(function (c) { tr.appendChild(renderCell(row, c)); });
      tbody.appendChild(tr);
    });

    if (filtered.length === 0) {
      var empty = el('tr');
      var td = el('td', { colspan: String(Math.max(columns.length, 1)), 'class': 'muted' },
        rows.length === 0 ? 'Aún no hay datos: carga HubSpot o los datos de ejemplo.' : 'Ninguna empresa cumple los filtros.');
      empty.appendChild(td);
      tbody.appendChild(empty);
    }

    $('count').textContent = rows.length === 0 ? '' : '(' + filtered.length + ' de ' + rows.length + ')';
    $('export-csv').disabled = filtered.length === 0;
    window.__visibleRows = filtered;
  }

  /* ---------- carga de datos ---------- */
  function load(demo) {
    message('Cargando…', false);
    fetch('api.php?action=rows' + (demo ? '&demo=1' : ''), { headers: { Accept: 'application/json' } })
      .then(function (r) { return r.json().then(function (body) { return { ok: r.ok, body: body }; }); })
      .then(function (res) {
        if (!res.ok) { throw new Error(res.body.error || 'Error desconocido'); }
        rows = res.body.rows || [];
        selectedStatuses = [];
        var mode = $('mode');
        mode.hidden = false;
        mode.textContent = res.body.mode === 'demo' ? 'Datos de ejemplo' : 'HubSpot';
        message('', false);
        renderChips();
        renderTable();
      })
      .catch(function (e) {
        message('No se pudieron cargar las empresas: ' + e.message, true);
      });
  }

  /* ---------- exportar ---------- */
  function exportCsv() {
    var csv = F.toCsv(window.__visibleRows || [], shownColumns());
    var url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
    var a = el('a', { href: url, download: 'empresas-geocodificadas.csv' });
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
  }

  /* ---------- probar una dirección ---------- */
  function showCheck(body, isError) {
    var box = $('check-result');
    box.hidden = false;
    box.textContent = '';
    if (isError) {
      box.appendChild(el('p', { 'class': 'error' }, body));

      return;
    }
    box.appendChild(el('p', {}, '')).appendChild(el('span', { 'class': 'badge st-' + body.status }, body.status));
    if (body.query) { box.appendChild(el('p', {}, 'Búsqueda: ' + body.query)); }
    if (body.reason) { box.appendChild(el('p', {}, 'Motivo: ' + body.reason)); }
    if (body.lat != null && body.lon != null) {
      var p = el('p', {}, 'Coordenadas: ' + body.lat + ', ' + body.lon + ' · ');
      p.appendChild(el('a', {
        href: 'https://www.openstreetmap.org/?mlat=' + encodeURIComponent(body.lat) + '&mlon=' + encodeURIComponent(body.lon) + '#map=17/' + encodeURIComponent(body.lat) + '/' + encodeURIComponent(body.lon),
        target: '_blank',
        rel: 'noopener noreferrer'
      }, 'ver en OpenStreetMap'));
      box.appendChild(p);
    }
  }

  function submitCheck(event) {
    event.preventDefault();
    var form = event.target;
    var button = form.querySelector('button[type=submit]');
    button.disabled = true;
    showCheck('Geocodificando… (puede tardar unos segundos)', true);
    $('check-result').querySelector('p').className = 'muted';

    fetch('api.php?action=check', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'fetch' },
      body: JSON.stringify({
        street: form.street.value,
        city: form.city.value,
        zip: form.zip.value,
        country: form.country.value,
        area: form.area.checked
      })
    })
      .then(function (r) { return r.json().then(function (body) { return { ok: r.ok, body: body }; }); })
      .then(function (res) {
        if (!res.ok) { throw new Error(res.body.error || 'Error desconocido'); }
        showCheck(res.body, false);
      })
      .catch(function (e) { showCheck(e.message, true); })
      .then(function () { button.disabled = false; });
  }

  /* ---------- arranque ---------- */
  function reset() {
    $('f-text').value = '';
    ['f-city', 'f-street', 'f-zip', 'f-portal'].forEach(function (id) { $(id).value = 'any'; });
    $('f-prep').value = 'any';
    selectedStatuses = [];
    renderChips();
    renderTable();
  }

  $('load-hubspot').addEventListener('click', function () { load(false); });
  $('load-demo').addEventListener('click', function () { load(true); });
  $('export-csv').addEventListener('click', exportCsv);
  $('reset').addEventListener('click', reset);
  $('check-form').addEventListener('submit', submitCheck);
  ['f-text', 'f-city', 'f-street', 'f-zip', 'f-portal', 'f-prep'].forEach(function (id) {
    $(id).addEventListener(id === 'f-text' ? 'input' : 'change', renderTable);
  });

  renderColumnToggles();
  renderTable();
}());