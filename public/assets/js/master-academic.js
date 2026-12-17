/* Master Data: tab Jenjang & Tahun Ajaran (Super Admin). Memakai pembantu dari master.js (App.MasterUi). */
(function () {
  'use strict';

  var U = window.App && App.MasterUi;
  if (!U) { return; }
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var el = U.el, opt = U.opt;

  var levels = U.raw.levels || [], years = U.raw.years || [], ready = U.raw.ready || {};
  var MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

  function fmtDate(iso) {
    var p = String(iso || '').split('-');
    return p.length === 3 ? parseInt(p[2], 10) + ' ' + MONTHS[parseInt(p[1], 10) - 1] + ' ' + p[0] : '–';
  }
  function levelByCode(code) { for (var i = 0; i < levels.length; i++) { if (levels[i].code === code) { return levels[i]; } } return null; }

  function take(snap) {
    if (snap.levels) { levels = snap.levels; }
    if (snap.years) { years = snap.years; }
    U.apply(snap);
    renderLevels(); renderYears();
  }

  /* ======================================================================
     JENJANG
     ====================================================================== */
  var ltbody = $('#lv-tbody');
  function renderLevels() {
    ltbody.textContent = '';
    levels.forEach(function (l) {
      var tr = el('tr', l.is_active ? '' : 'is-muted', null, ltbody);
      var nm = el('td', null, null, tr);
      var head = el('div', 'cell-main', null, nm);
      el('span', 'badge badge-outline', l.code, head); head.appendChild(document.createTextNode(' ' + l.name));
      if (l.print_name) { el('div', 'cell-sub', 'Judul cetak: ' + l.print_name, nm); }

      var rule = el('td', null, null, tr);
      el('div', 'cell-main', l.kind === 'angka' ? 'Kelas 1–' + l.count + ' + rombel (mis. ' + (l.classes[0] || '1A') + ')' : l.classes.join(' → '), rule);
      el('div', 'cell-sub', l.kind === 'angka' ? 'Bernomor' : 'Bernama', rule);

      var nx = el('td', null, null, tr);
      if (l.next_code) {
        el('div', 'cell-main', 'Naik ke ' + l.next_code, nx);
        if (l.next_name) { el('div', 'cell-sub', l.next_name, nx); }
      } else { el('div', 'cell-main', 'Lulus (menjadi alumni)', nx); }

      var sn = el('td', 'num', null, tr);
      el('div', 'cell-main tabular', String(l.active_students), sn);
      el('div', 'cell-sub', 'aktif' + (l.students !== l.active_students ? ' · ' + l.students + ' total' : ''), sn);

      var st = el('td', null, null, tr);
      el('span', 'badge ' + (l.is_active ? 'badge-success' : 'badge-muted'), l.is_active ? 'Aktif' : 'Nonaktif', st);

      var ac = el('td', 'col-actions', null, tr);
      U.actionBtn(ac, 'pencil', 'Ubah ' + l.name, 'Ubah', function () { openLevel(l); });
      if (l.can_delete) { U.actionBtn(ac, 'trash', 'Hapus ' + l.name, 'Hapus', function () { deleteLevel(l); }, 'btn-danger-ghost'); }
    });
  }

  var ldlg = $('#lv-dialog'), lform = $('#lv-form'), lErr = $('#lvd-error'), editingLv = null;
  var GRADE_UI = {
    angka: { label: 'Jumlah Tingkat', ph: '6', hint: 'Contoh: 6 untuk kelas 1–6. Rombel (A, B, …) ditulis saat mengisi kelas santri, mis. 4A.' },
    label: { label: 'Nama Kelas (urut, dipisah koma)', ph: 'TK A, TK B', hint: 'Dari tingkat terendah ke tertinggi. Contoh: TK A, TK B.' }
  };
  function gradeUi() {
    var k = $('#lvd-kind').value, g = GRADE_UI[k] || GRADE_UI.angka;
    $('#lvd-grades-l').firstChild.nodeValue = g.label + ' ';
    var inp = $('#lvd-grades'); inp.placeholder = g.ph; inp.inputMode = k === 'angka' ? 'numeric' : 'text';
    $('#lvd-grades-h').textContent = g.hint;
  }
  function fillNext(self, current) {
    var sel = $('#lvd-next'); sel.textContent = '';
    opt(sel, '', 'Lulus — menjadi alumni');
    levels.forEach(function (l) { if (!self || l.code !== self.code) { opt(sel, l.code, 'Naik ke ' + l.code + ' — ' + l.name + (l.is_active ? '' : ' (nonaktif)')); } });
    sel.value = current || '';
  }
  function openLevel(l) {
    editingLv = l || null; U.clearErrors(lform, lErr); lform.reset();
    $('#lvd-title').textContent = l ? 'Ubah Jenjang' : 'Tambah Jenjang';
    $('.modal-icon', ldlg).replaceChildren(App.icon(l ? 'pencil' : 'plus'));
    $('#lvd-code').disabled = !!l;
    $('#lvd-status-field').hidden = !l;
    $('#lvd-kind').value = l ? l.kind : 'angka';
    fillNext(l, l ? l.next_code : '');
    if (l) {
      $('#lvd-code').value = l.code; $('#lvd-name').value = l.name;
      $('#lvd-grades').value = l.kind === 'angka' ? l.grades : String(l.grades).split(',').join(', ');
      $('#lvd-print').value = l.print_name || ''; $('#lvd-sort').value = l.sort_order; $('#lvd-status').value = l.is_active ? '1' : '0';
    }
    gradeUi(); ldlg.showModal(); (l ? $('#lvd-name') : $('#lvd-code')).focus();
  }
  $('#lvd-kind').addEventListener('change', function () { $('#lvd-grades').value = ''; gradeUi(); });
  $('#lvd-code').addEventListener('input', function (e) { e.target.value = e.target.value.replace(/[^A-Za-z0-9]/g, '').toUpperCase(); });
  $('#lvd-sort').addEventListener('input', function (e) { e.target.value = e.target.value.replace(/\D+/g, ''); });
  $('#lv-add').addEventListener('click', function () { openLevel(null); });
  $('#lvd-cancel').addEventListener('click', function () { ldlg.close(); });
  lform.addEventListener('submit', function (e) {
    e.preventDefault(); U.clearErrors(lform, lErr);
    var btn = $('#lvd-save');
    var body = { name: $('#lvd-name').value, kind: $('#lvd-kind').value, grades: $('#lvd-grades').value, next_code: $('#lvd-next').value, print_name: $('#lvd-print').value, sort_order: $('#lvd-sort').value };
    if (editingLv) { body.is_active = $('#lvd-status').value === '1'; } else { body.code = $('#lvd-code').value; }
    var finish = function () {
      App.setLoading(btn, true, 'Menyimpan...');
      var req = editingLv ? App.api('api/master/levels/' + editingLv.id, { method: 'PUT', data: body }) : App.api('api/master/levels', { method: 'POST', data: body });
      req.then(function (res) { ldlg.close(); App.toast('success', res.message); take(res.data); })
        .catch(function (err) { U.showErrors(lform, lErr, 'lvd-err-', err.status === 422 ? err.errors : {}, err.message); })
        .then(function () { App.setLoading(btn, false); });
    };
    if (editingLv && editingLv.is_active && body.is_active === false && editingLv.active_students > 0) {
      App.confirm({
        title: 'Nonaktifkan jenjang?', message: 'Jenjang tidak muncul lagi sebagai pilihan untuk santri atau transaksi baru. Data yang sudah ada tetap tersimpan, dan dapat diaktifkan kembali kapan saja.',
        details: [{ label: 'Jenjang', value: editingLv.code + ' — ' + editingLv.name }, { label: 'Santri aktif', value: String(editingLv.active_students) }], confirmText: 'Nonaktifkan', tone: 'danger'
      }).then(function (yes) { if (yes) { finish(); } });
      return;
    }
    finish();
  });

  function deleteLevel(l) {
    App.confirm({
      title: 'Hapus jenjang?', message: 'Jenjang ini belum dipakai santri maupun transaksi. Penghapusan tidak dapat dibatalkan.',
      details: [{ label: 'Jenjang', value: l.code + ' — ' + l.name }], confirmText: 'Hapus', tone: 'danger'
    }).then(function (yes) {
      if (!yes) { return; }
      App.api('api/master/levels/' + l.id, { method: 'DELETE' })
        .then(function (res) { App.toast('success', res.message); take(res.data); })
        .catch(function (e) { App.toast('error', e.message); });
    });
  }

  /* ======================================================================
     TAHUN AJARAN
     ====================================================================== */
  var ytbody = $('#ay-tbody');
  function renderYears() {
    ytbody.textContent = '';
    years.forEach(function (y) {
      var tr = el('tr', '', null, ytbody);
      var nm = el('td', null, null, tr);
      el('div', 'cell-main tabular', 'TA ' + y.label, nm);
      var per = el('td', 'nowrap', fmtDate(y.start_date) + ' – ' + fmtDate(y.end_date), tr);
      per.title = 'Periode tahun ajaran';
      el('td', 'num tabular', String(y.batches), tr);
      el('td', 'num tabular', String(y.alumni), tr);
      var st = el('td', null, null, tr);
      el('span', 'badge ' + (y.is_active ? 'badge-success' : 'badge-muted'), y.is_active ? 'Aktif' : 'Tidak aktif', st);
      var ac = el('td', 'col-actions', null, tr);
      if (!y.is_active) { U.actionBtn(ac, 'circle-check', 'Jadikan TA ' + y.label + ' aktif', 'Jadikan aktif', function () { activateYear(y); }); }
      U.actionBtn(ac, 'pencil', 'Ubah periode TA ' + y.label, 'Ubah', function () { openYear(y); });
      if (y.can_delete) { U.actionBtn(ac, 'trash', 'Hapus TA ' + y.label, 'Hapus', function () { deleteYear(y); }, 'btn-danger-ghost'); }
    });
    if (!years.length) {
      var tr = el('tr', null, null, ytbody), td = el('td', 'muted', 'Belum ada tahun ajaran. Tambahkan yang pertama.', tr); td.colSpan = 6;
    }
  }

  var ydlg = $('#ay-dialog'), yform = $('#ay-form'), yErr = $('#ayd-error'), editingYr = null;
  function openYear(y) {
    editingYr = y || null; U.clearErrors(yform, yErr); yform.reset();
    $('#ayd-title').textContent = y ? 'Ubah Periode Tahun Ajaran' : 'Tambah Tahun Ajaran';
    $('.modal-icon', ydlg).replaceChildren(App.icon(y ? 'pencil' : 'plus'));
    var yi = $('#ayd-year'); yi.disabled = !!y;
    if (y) { yi.value = y.start_year; $('#ayd-start').value = y.start_date || ''; $('#ayd-end').value = y.end_date || ''; }
    $('#ayd-year-h').textContent = y ? 'Tahun mulai tidak dapat diubah (TA ' + y.label + ').' : 'Tahun ajaran = tahun mulai / tahun berikutnya (2026 → 2026/2027).';
    ydlg.showModal(); (y ? $('#ayd-start') : yi).focus();
  }
  $('#ayd-year').addEventListener('input', function (e) { e.target.value = e.target.value.replace(/\D+/g, '').slice(0, 4); });
  $('#ay-add').addEventListener('click', function () { openYear(null); });
  $('#ayd-cancel').addEventListener('click', function () { ydlg.close(); });
  yform.addEventListener('submit', function (e) {
    e.preventDefault(); U.clearErrors(yform, yErr);
    var btn = $('#ayd-save');
    var body = { start_date: $('#ayd-start').value, end_date: $('#ayd-end').value };
    if (!editingYr) { body.start_year = $('#ayd-year').value; }
    App.setLoading(btn, true, 'Menyimpan...');
    var req = editingYr ? App.api('api/master/years/' + editingYr.id, { method: 'PUT', data: body }) : App.api('api/master/years', { method: 'POST', data: body });
    req.then(function (res) { ydlg.close(); App.toast('success', res.message); take(res.data); })
      .catch(function (err) { U.showErrors(yform, yErr, 'ayd-err-', err.status === 422 ? err.errors : {}, err.message); })
      .then(function () { App.setLoading(btn, false); });
  });

  function activateYear(y) {
    var cur = null; years.forEach(function (x) { if (x.is_active) { cur = x; } });
    App.confirm({
      title: 'Jadikan tahun ajaran aktif?',
      message: 'Tahun ajaran ini menjadi pilihan awal di Kenaikan Kelas. Hanya satu tahun ajaran yang aktif.',
      details: [{ label: 'Aktif sekarang', value: cur ? 'TA ' + cur.label : '–' }, { label: 'Menjadi aktif', value: 'TA ' + y.label, total: true }], confirmText: 'Jadikan aktif'
    }).then(function (yes) {
      if (!yes) { return; }
      App.api('api/master/years/' + y.id + '/activate', { method: 'PUT', data: {} })
        .then(function (res) { App.toast('success', res.message); take(res.data); })
        .catch(function (e) { App.toast('error', e.message); });
    });
  }
  function deleteYear(y) {
    App.confirm({
      title: 'Hapus tahun ajaran?', message: 'Tahun ajaran ini belum dipakai pada kenaikan kelas maupun data alumni. Penghapusan tidak dapat dibatalkan.',
      details: [{ label: 'Tahun ajaran', value: 'TA ' + y.label }], confirmText: 'Hapus', tone: 'danger'
    }).then(function (yes) {
      if (!yes) { return; }
      App.api('api/master/years/' + y.id, { method: 'DELETE' })
        .then(function (res) { App.toast('success', res.message); take(res.data); })
        .catch(function (e) { App.toast('error', e.message); });
    });
  }

  /* ---------- Pasang ---------- */
  if (ready.levels === false) { $('#lv-notready').hidden = false; $('#lv-add').disabled = true; }
  if (ready.years === false) { $('#ay-notready').hidden = false; $('#ay-add').disabled = true; }
  renderLevels(); renderYears();
})();
