/* Master Data (Super Admin): tarif santri, kategori pembayaran, jenis/nama item. Data awal dari JSON di halaman. */
(function () {
  'use strict';

  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  function el(tag, cls, text, parent) {
    var e = document.createElement(tag);
    if (cls) { e.className = cls; }
    if (text != null) { e.textContent = text; }
    if (parent) { parent.appendChild(e); }
    return e;
  }

  var raw;
  try { raw = JSON.parse($('#master-data').textContent); } catch (e) { return; }

  var cats = raw.categories || [], presets = raw.presets || [], classes = raw.classes, types = raw.types || {};
  var feeData = raw.fees, rev = raw.rev, levels = raw.levels || [];

  function activeCats() { return cats.filter(function (c) { return c.is_active; }); }
  function catByCode(code) { for (var i = 0; i < cats.length; i++) { if (cats[i].code === code) { return cats[i]; } } return null; }
  function presetsOf(code) {
    return presets.filter(function (p) { return p.category_code === code && p.is_active; })
      .map(function (p) { return { name: p.name, amount: p.amount }; });
  }
  /** Bentuk yang dipakai App.Fees.cell: {code, name, type, default_amount, presets[]}. */
  function feeCat(c) { return { code: c.code, name: c.name, type: c.type, default_amount: c.default_amount, presets: presetsOf(c.code) }; }
  function opt(sel, value, text) { var o = el('option', null, text, sel); o.value = value; return o; }

  /* ---------- Tab ---------- */
  var tabs = $$('#tabs [data-tab]'), current = '';
  function showTab(key, focus) {
    if (!$('#panel-' + key)) { key = 'tarif'; }
    current = key;
    tabs.forEach(function (t) {
      var on = t.getAttribute('data-tab') === key;
      t.setAttribute('aria-selected', on ? 'true' : 'false'); t.tabIndex = on ? 0 : -1; t.classList.toggle('is-active', on);
      if (on && focus) { t.focus(); }
    });
    $$('.tab-panel').forEach(function (p) { p.hidden = p.id !== 'panel-' + key; });
    if (location.hash !== '#' + key) { history.replaceState(null, '', location.pathname + location.search + '#' + key); }
  }
  tabs.forEach(function (t, i) {
    t.addEventListener('click', function () { showTab(t.getAttribute('data-tab')); });
    t.addEventListener('keydown', function (e) {
      var d = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0;
      if (e.key === 'Home') { e.preventDefault(); showTab(tabs[0].getAttribute('data-tab'), true); return; }
      if (e.key === 'End') { e.preventDefault(); showTab(tabs[tabs.length - 1].getAttribute('data-tab'), true); return; }
      if (!d) { return; }
      e.preventDefault(); showTab(tabs[(i + d + tabs.length) % tabs.length].getAttribute('data-tab'), true);
    });
  });

  /* ---------- Util form/dialog ---------- */
  function clearErrors(form, box, prefix) {
    $$('.field.has-error', form).forEach(function (f) { f.classList.remove('has-error'); });
    $$('.field-error', form).forEach(function (s) { s.textContent = ''; });
    $$('[aria-invalid]', form).forEach(function (i) { i.removeAttribute('aria-invalid'); i.removeAttribute('aria-describedby'); });
    box.hidden = true;
  }
  function showErrors(form, box, prefix, errors, message) {
    var first = null;
    Object.keys(errors || {}).forEach(function (k) {
      var field = $('[data-field="' + k + '"]', form), msg = $('#' + prefix + k, form);
      if (!field || !msg) { return; }
      field.classList.add('has-error'); msg.textContent = ''; msg.appendChild(App.icon('circle-alert')); msg.appendChild(document.createTextNode(errors[k]));
      var input = $('input,select', field); if (!input) { return; }
      input.setAttribute('aria-invalid', 'true'); input.setAttribute('aria-describedby', prefix + k);
      if (!first) { first = input; }
    });
    if (first) { first.focus(); } else if (message) { $('div', box).textContent = message; box.hidden = false; }
  }
  /** Pilihan jenjang pada filter & tarif massal mengikuti Master Jenjang. */
  function fillLevelSelects() {
    [['#ff-jenjang', 'Semua'], ['#bk-jenjang', 'Semua jenjang']].forEach(function (p) {
      var sel = $(p[0]), keep = sel.value;
      sel.textContent = ''; opt(sel, '', p[1]);
      levels.forEach(function (l) { opt(sel, l.code, l.code + (l.is_active ? '' : ' (nonaktif)')); });
      sel.value = levels.some(function (l) { return l.code === keep; }) ? keep : '';
    });
    fstate.jenjang = $('#ff-jenjang').value;
    fstate.kelas = fillKelas($('#ff-kelas'), fstate.jenjang, fstate.kelas, 'Semua');
    fillKelas($('#bk-kelas'), $('#bk-jenjang').value, '', 'Semua kelas');
  }
  var applyHooks = [];   // modul lain (Tarif Massal) ikut menggambar ulang saat data master berubah
  function apply(snap) {
    if (!snap) { return; }
    if (snap.levels) { levels = snap.levels; }
    if (snap.classes) { classes = snap.classes; }
    if (snap.levels || snap.classes) { fillLevelSelects(); }
    if (snap.categories) { cats = snap.categories; }
    if (snap.presets) { presets = snap.presets; }
    if (snap.rev != null) { rev = snap.rev; }
    renderCategories(); renderPresets(); fillCategorySelects(); renderHead(); renderRows(); fillMissing();
    applyHooks.forEach(function (fn) { fn(); });
  }
  function actionBtn(parent, icon, label, short, fn, extra) {
    var b = el('button', 'btn btn-ghost btn-icon btn-sm' + (extra ? ' ' + extra : ''), null, parent); b.type = 'button';
    b.setAttribute('aria-label', label); b.title = short; b.dataset.short = short; b.appendChild(App.icon(icon));
    b.addEventListener('click', fn);
    return b;
  }

  /**
   * Alur Hapus yang seragam untuk semua data master (satu pintu, supaya perilakunya sama di setiap tab):
   *  - o.blocked (teks) = data masih dipakai/tidak boleh dihapus -> dijelaskan, dan bila o.deactivate ada, ditawarkan Nonaktifkan
   *  - selain itu: konfirmasi dengan rincian data -> permintaan DELETE -> notifikasi -> o.done(res) memperbarui tabel tanpa muat ulang.
   *  - Server tetap memeriksa ulang; jawaban 409 ("masih dipakai") diperlakukan sama seperti o.blocked.
   * o: {title, message, details[], blocked, deactivate: fn()->Promise, request: fn()->Promise, done: fn(res)}
   */
  function removeFlow(o) {
    function explain(msg) {
      var can = typeof o.deactivate === 'function';
      return App.confirm({
        title: 'Data tidak dapat dihapus',
        message: msg + (can ? ' Nonaktifkan saja? Data tidak muncul lagi sebagai pilihan baru, sedangkan riwayat dan transaksi lama tetap tersimpan.' : ''),
        details: o.details, confirmText: can ? 'Nonaktifkan' : 'Mengerti', cancelText: can ? 'Batal' : 'Tutup', tone: can ? 'primary' : 'danger'
      }).then(function (yes) { if (yes && can) { return o.deactivate(); } });
    }
    if (o.blocked) { return explain(o.blocked); }
    return App.confirm({ title: o.title, message: o.message, details: o.details, confirmText: 'Hapus', tone: 'danger' }).then(function (yes) {
      if (!yes) { return; }
      return o.request().then(function (res) { App.toast('success', res.message); o.done(res); })
        .catch(function (err) {
          if (err && err.status === 409) { return explain(err.message); }
          App.toast('error', err.message, { duration: 9000 });
        });
    });
  }

  /* ======================================================================
     TARIF SANTRI
     ====================================================================== */
  var fqCombo = null; // dropdown santri di kolom cari tarif (dibuat di bagian Filter)
  var fstate = { q: '', jenjang: '', kelas: '', status: 'aktif', missing: '', sort: 'kelas', dir: 'asc', page: 1, per_page: 25 };
  ['q', 'jenjang', 'kelas', 'status', 'missing', 'sort', 'dir', 'page', 'per_page'].forEach(function (k) {
    if (feeData.filters && feeData.filters[k] != null && feeData.filters[k] !== '') { fstate[k] = feeData.filters[k]; }
  });
  var fctrl = null, fseq = 0;
  var dirty = {};          // student_id -> {code: {amount, description}} (disimpan lintas halaman/filter sampai disimpan atau dibatalkan)
  var rowCells = {};       // student_id -> {code: cell} (hanya baris yang sedang tampil)
  var original = {};       // student_id -> fees awal dari server

  var tbody = $('#fee-tbody'), thead = $('#fee-thead'), fwrap = $('#fee-wrap'), fempty = $('#fee-empty');

  function kelasFor(j) {
    if (j) { return classes[j].used; }
    return Array.from(new Set([].concat.apply([], Object.keys(classes).map(function (k) { return classes[k].used; }))));
  }
  function fillKelas(sel, j, current, allLabel) {
    sel.textContent = ''; opt(sel, '', allLabel);
    kelasFor(j).forEach(function (k) { opt(sel, k, k); });
    sel.value = current && kelasFor(j).indexOf(current) !== -1 ? current : '';
    return sel.value;
  }
  function fillMissing() {
    var sel = $('#ff-missing'), keep = fstate.missing;
    sel.textContent = ''; opt(sel, '', 'Semua santri');
    activeCats().forEach(function (c) { opt(sel, c.code, 'Belum bertarif ' + c.name); });
    sel.value = activeCats().some(function (c) { return c.code === keep; }) ? keep : '';
    fstate.missing = sel.value;
  }
  function syncFilters() {
    $('#ff-q').value = fstate.q; if (fqCombo) { if (fstate.q) { fqCombo.setValue({ name: fstate.q }); } else { fqCombo.clear(); } } $('#ff-jenjang').value = fstate.jenjang; $('#ff-status').value = fstate.status;
    fstate.kelas = fillKelas($('#ff-kelas'), fstate.jenjang, fstate.kelas, 'Semua');
    fillMissing();
  }

  function renderHead() {
    var tr = thead.rows[0];
    $$('th.fee-col', tr).forEach(function (th) { tr.removeChild(th); });
    activeCats().forEach(function (c) { var th = el('th', 'fee-col', c.name, tr); th.title = 'Tarif ' + c.name + ' per tagihan'; });
  }

  function currentFees(s) {
    var d = dirty[s.id], o = {};
    activeCats().forEach(function (c) { o[c.code] = (d && d[c.code]) || (s.fees && s.fees[c.code]) || null; });
    return o;
  }
  function norm(f) { return { amount: f && f.amount ? Number(f.amount) : 0, description: f && f.description ? String(f.description).trim() : '' }; }
  function same(a, b) { a = norm(a); b = norm(b); return a.amount === b.amount && (a.amount === 0 || a.description === b.description); }

  function onCellChange(s, tr) {
    var cur = {}, changed = false, cs = rowCells[s.id];
    activeCats().forEach(function (c) {
      var v = cs[c.code].get(); cur[c.code] = v;
      if (!same(v, (original[s.id] || {})[c.code])) { changed = true; }
    });
    if (changed) { dirty[s.id] = cur; } else { delete dirty[s.id]; }
    tr.classList.toggle('is-dirty', changed);
    updateSaveBar();
  }

  function renderRows() {
    tbody.textContent = ''; rowCells = {};
    var items = feeData.items || [], has = items.length > 0, ac = activeCats();
    fwrap.hidden = !has; fempty.hidden = has;
    if (!has) {
      var filtered = fstate.q || fstate.jenjang || fstate.kelas || fstate.status !== 'aktif' || fstate.missing;
      $('#fee-empty-title').textContent = filtered ? 'Tidak ada santri yang cocok' : 'Belum ada santri';
      $('#fee-empty-text').textContent = filtered ? 'Coba ubah kata kunci atau filter pencarian.' : 'Tambahkan santri lebih dulu di menu Data Santri.';
    }
    items.forEach(function (s) {
      original[s.id] = s.fees || {};
      var tr = el('tr', dirty[s.id] ? 'is-dirty' : '', null, tbody);
      el('td', 'tabular nowrap', s.code, tr);
      var nm = el('td', null, null, tr);
      el('div', 'cell-main', s.name, nm);
      var st = s.status === 'aktif' ? '' : ' · nonaktif'; if (s.nis || st) { el('div', 'cell-sub', (s.nis ? 'NIS ' + s.nis : '') + st, nm); }
      var kc = el('td', 'nowrap', null, tr);
      el('span', 'badge badge-outline', s.jenjang, kc); kc.appendChild(document.createTextNode(' ')); el('span', 'cell-main', s.kelas, kc);

      var cur = currentFees(s), cs = {}; rowCells[s.id] = cs;
      var locked = s.status === 'alumni';
      ac.forEach(function (c) {
        var td = el('td', 'fee-td', null, tr);
        var cell = App.Fees.cell(td, feeCat(c), { id: 'fg-' + s.id + '-' + c.code, label: 'Tarif ' + c.name + ' — ' + s.name });
        cell.set(cur[c.code]);
        if (locked) { cell.amount.disabled = true; if (cell.desc) { cell.desc.disabled = true; } }
        ['input', 'change'].forEach(function (ev) {
          cell.amount.addEventListener(ev, function () { onCellChange(s, tr); });
          if (cell.desc) { cell.desc.addEventListener(ev, function () { onCellChange(s, tr); }); }
        });
        cs[c.code] = cell;
      });
    });
    renderPager(); updateSaveBar();
  }

  function renderPager() {
    App.Table.pager($('#fee-pager'), {
      page: feeData.page, pages: feeData.pages, total: feeData.total, perPage: fstate.per_page, perPageOptions: [10, 25, 50], noun: 'santri',
      onPage: function (p) { fstate.page = p; loadFees(); },
      onPerPage: function (n) { fstate.per_page = n; fstate.page = 1; loadFees(); }
    });
  }

  function updateSaveBar() {
    var n = Object.keys(dirty).length, bar = $('#fee-savebar');
    bar.hidden = n === 0;
    $('#fee-dirty-text').textContent = n ? n + ' santri memiliki perubahan tarif yang belum disimpan.' : '';
  }

  function queryString() {
    var p = new URLSearchParams();
    ['q', 'jenjang', 'kelas', 'missing'].forEach(function (k) { if (fstate[k]) { p.set(k, fstate[k]); } });
    if (fstate.status !== 'aktif') { p.set('status', fstate.status); }
    p.set('sort', fstate.sort); p.set('dir', fstate.dir);
    if (fstate.page > 1) { p.set('page', fstate.page); }
    if (fstate.per_page !== 25) { p.set('per_page', fstate.per_page); }
    return p.toString();
  }

  function loadFees(opts) {
    opts = opts || {};
    if (fctrl) { fctrl.abort(); }
    fctrl = new AbortController();
    var mine = ++fseq;
    fwrap.classList.add('is-refreshing');
    return App.api('api/master/fees?' + queryString(), { signal: fctrl.signal, headers: opts.background ? { 'X-Background-Poll': '1' } : {} })
      .then(function (res) {
        if (mine !== fseq) { return; }
        feeData = res.data; fstate.page = feeData.page; if (res.data.rev != null) { rev = res.data.rev; }
        if (feeData.fee_categories) { syncCategoriesFromFeeList(feeData.fee_categories); }
        renderRows();
      })
      .catch(function (e) { if (e && e.name === 'AbortError') { return; } if (mine === fseq) { App.toast('error', e.message); } })
      .then(function () { if (mine === fseq) { fwrap.classList.remove('is-refreshing'); } });
  }
  /** Daftar kategori aktif dari server bisa berubah (superadmin lain): bila beda dengan yang tampil, muat ulang ringkasan. */
  function syncCategoriesFromFeeList(list) {
    var a = activeCats().map(function (c) { return c.code; }).join(','), b = list.map(function (c) { return c.code; }).join(',');
    if (a !== b) { refreshSnapshot(); }
  }
  function refreshSnapshot() {
    if (Object.keys(dirty).length) { App.toast('warning', 'Kategori diubah pengguna lain. Simpan atau batalkan perubahan tarif Anda, lalu muat ulang halaman.', { duration: 10000 }); return; }
    location.reload();
  }

  /* Simpan perubahan grid */
  $('#fee-discard').addEventListener('click', function () {
    var n = Object.keys(dirty).length; if (!n) { return; }
    App.confirm({ title: 'Batalkan perubahan?', message: 'Perubahan tarif pada ' + n + ' santri yang belum disimpan akan dibuang.', confirmText: 'Buang perubahan', tone: 'danger' })
      .then(function (yes) { if (yes) { dirty = {}; renderRows(); } });
  });
  $('#fee-save').addEventListener('click', function () {
    var ids = Object.keys(dirty); if (!ids.length) { return; }
    if (ids.length > 100) { App.toast('error', 'Maksimal 100 santri per simpan. Simpan dulu sebagian, lalu lanjutkan.'); return; }
    var btn = $('#fee-save');
    var rows = ids.map(function (id) { return { student_id: Number(id), fees: dirty[id] }; });
    App.setLoading(btn, true, 'Menyimpan...');
    App.api('api/master/fees', { method: 'PUT', data: { rows: rows } })
      .then(function (res) { dirty = {}; App.toast('success', res.message); return loadFees(); })
      .catch(function (e) { App.toast('error', e.message); })
      .then(function () { App.setLoading(btn, false); });
  });
  window.addEventListener('beforeunload', function (e) { if (Object.keys(dirty).length) { e.preventDefault(); e.returnValue = ''; } });

  /* Filter */
  var fq = $('#ff-q');
  fqCombo = App.studentCombo(fq, {
    status: function () { return fstate.status || 'aktif'; }, excludeAlumni: true,
    onSelect: function (s) { fstate.q = s.name; fstate.page = 1; loadFees(); },
    onClear: function () { if (fq.value.trim() === '') { fstate.q = ''; fstate.page = 1; loadFees(); } }
  });
  if (fstate.q) { fqCombo.setValue({ name: fstate.q }); }
  fq.addEventListener('input', App.debounce(function () { fstate.q = fq.value.trim(); fstate.page = 1; loadFees(); }, 260));
  $('#fee-filters').addEventListener('submit', function (e) { e.preventDefault(); });
  $('#ff-jenjang').addEventListener('change', function (e) { fstate.jenjang = e.target.value; fstate.kelas = ''; fstate.page = 1; fillKelas($('#ff-kelas'), fstate.jenjang, '', 'Semua'); loadFees(); });
  $('#ff-kelas').addEventListener('change', function (e) { fstate.kelas = e.target.value; fstate.page = 1; loadFees(); });
  $('#ff-status').addEventListener('change', function (e) { fstate.status = e.target.value; fstate.page = 1; loadFees(); });
  $('#ff-missing').addEventListener('change', function (e) { fstate.missing = e.target.value; fstate.page = 1; loadFees(); });
  $('#ff-reset').addEventListener('click', function () {
    fstate.q = ''; fstate.jenjang = ''; fstate.kelas = ''; fstate.status = 'aktif'; fstate.missing = ''; fstate.sort = 'kelas'; fstate.dir = 'asc'; fstate.page = 1;
    syncFilters(); sorter.paint(); loadFees();
  });
  var sorter = App.Table.sortHeaders(thead, fstate, function () { fstate.page = 1; loadFees(); });

  /* ---------- Atur tarif massal ---------- */
  var bform = $('#bulk-form'), bErr = $('#bulk-error');
  function bulkCategory() { return catByCode($('#bk-category').value); }
  function fillBulkCategories() {
    var sel = $('#bk-category'), keep = sel.value;
    sel.textContent = ''; opt(sel, '', 'Pilih kategori');
    activeCats().forEach(function (c) { opt(sel, c.code, c.name); });
    sel.value = activeCats().some(function (c) { return c.code === keep; }) ? keep : '';
    bulkCategoryChanged();
  }
  function bulkCategoryChanged() {
    var c = bulkCategory(), f = $('#bk-desc-field'), d = $('#bk-desc');
    f.hidden = !c || c.type === 'spp';
    if (c && c.type !== 'spp') {
      d.setAttribute('list', App.Fees.datalistFor(feeCat(c)));
      d.placeholder = c.type === 'antar_jemput' ? 'Mis. Antar-Jemput' : 'Mis. Biaya kegiatan';
    } else { d.removeAttribute('list'); d.value = ''; }
    if (c && c.default_amount && $('#bk-amount').value === '') { $('#bk-amount').placeholder = App.formatMoney(c.default_amount); }
  }
  $('#bk-category').addEventListener('change', bulkCategoryChanged);
  $('#bk-jenjang').addEventListener('change', function (e) { fillKelas($('#bk-kelas'), e.target.value, '', 'Semua kelas'); });

  function bulkBody(dry) {
    var mode = $('input[name="bk-mode"]:checked', bform);
    return {
      category: $('#bk-category').value, amount: App.parseMoney($('#bk-amount').value) || 0, description: $('#bk-desc').value.trim(),
      jenjang: $('#bk-jenjang').value, kelas: $('#bk-kelas').value, mode: mode ? mode.value : 'all', dry_run: dry
    };
  }
  bform.addEventListener('submit', function (e) {
    e.preventDefault(); clearErrors(bform, bErr);
    var btn = $('#bk-apply'), c = bulkCategory();
    App.setLoading(btn, true, 'Memeriksa...');
    App.api('api/master/fees/apply', { method: 'POST', data: bulkBody(true) })
      .then(function (res) {
        var r = res.data;
        App.setLoading(btn, false);
        if (!r.changed) { App.toast('warning', r.targets ? 'Semua ' + r.targets + ' santri sasaran sudah memiliki tarif ' + c.name + '. Pilih "timpa" bila ingin menggantinya.' : 'Tidak ada santri aktif pada jenjang/kelas tersebut.'); return; }
        var b = bulkBody(false), where = (b.jenjang || 'Semua jenjang') + (b.kelas ? ' ' + b.kelas : '');
        var details = [
          { label: 'Kategori', value: c.name + (b.description ? ' — ' + b.description : '') },
          { label: 'Tarif baru', value: App.rupiah(b.amount) },
          { label: 'Sasaran', value: where },
          { label: 'Santri terdampak', value: r.changed + ' dari ' + r.targets + ' santri aktif', total: true }
        ];
        return App.confirm({
          title: 'Terapkan tarif massal?',
          message: b.mode === 'all' ? 'Tarif lama santri yang dipilih akan ditimpa dengan nominal ini.' : 'Hanya santri yang belum bertarif untuk kategori ini yang akan diisi.',
          details: details, confirmText: 'Terapkan'
        }).then(function (yes) {
          if (!yes) { return; }
          return App.api('api/master/fees/apply', { method: 'POST', data: b }).then(function (r2) {
            App.toast('success', r2.message); dirty = {}; return loadFees();
          });
        });
      })
      .catch(function (err) { showErrors(bform, bErr, 'bk-err-', err.errors, err.message); })
      .then(function () { App.setLoading(btn, false); });
  });

  /* ======================================================================
     KATEGORI PEMBAYARAN
     ====================================================================== */
  var ctbody = $('#cat-tbody');
  function renderCategories() {
    ctbody.textContent = '';
    cats.forEach(function (c) {
      var tr = el('tr', c.is_active ? '' : 'is-muted', null, ctbody);
      var nm = el('td', null, null, tr);
      el('div', 'cell-main', c.name, nm);
      el('div', 'cell-sub', (c.is_system ? 'Bawaan sistem' : 'Buatan sendiri') + (c.hint ? ' · ' + c.hint : ''), nm);
      el('td', null, c.type_label || types[c.type] || c.type, tr);
      el('td', 'num amt', c.default_amount ? App.rupiah(c.default_amount) : '–', tr);
      el('td', 'num tabular', String(c.fees), tr);
      el('td', 'num tabular', String(c.items), tr);
      var st = el('td', null, null, tr);
      el('span', 'badge ' + (c.is_active ? 'badge-success' : 'badge-muted'), c.is_active ? 'Aktif' : 'Nonaktif', st);
      var ac = el('td', 'col-actions', null, tr);
      actionBtn(ac, 'pencil', 'Ubah ' + c.name, 'Ubah', function () { openCategory(c); });
      if (!c.is_system) {
        actionBtn(ac, c.is_active ? 'circle-x' : 'circle-check', (c.is_active ? 'Nonaktifkan ' : 'Aktifkan ') + c.name, c.is_active ? 'Nonaktifkan' : 'Aktifkan', function () { toggleCategory(c); });
        actionBtn(ac, 'trash', 'Hapus ' + c.name, 'Hapus', function () { deleteCategory(c); }, 'btn-danger-ghost');
      }
    });
  }

  var cdlg = $('#cat-dialog'), cform = $('#cat-form'), cErr = $('#cd-error'), editingCat = null;
  var TYPE_HINT = {
    spp: 'Isian: bulan/tahun saja (tagihan bulanan seperti SPP).',
    antar_jemput: 'Isian: bulan/tahun + jenis/keterangan (seperti Antar Jemput).',
    lainnya: 'Isian: nama pembayaran bebas (seperti Lain-lain, Uang Gedung, Kegiatan).'
  };
  function typeHint() { var t = $('#cd-type').value; $('#cd-type-hint').textContent = editingCat ? 'Bentuk isian tidak dapat diubah setelah kategori dibuat.' : (TYPE_HINT[t] || 'Menentukan kolom yang tampil saat kategori ini dipilih. Tidak dapat diubah setelah kategori dibuat.'); }
  function openCategory(c) {
    editingCat = c || null; clearErrors(cform, cErr); cform.reset();
    $('#cd-title').textContent = c ? 'Ubah Kategori' : 'Tambah Kategori';
    $('.modal-icon', cdlg).replaceChildren(App.icon(c ? 'pencil' : 'plus'));
    var t = $('#cd-type'); t.disabled = !!c;
    if (c) {
      $('#cd-name').value = c.name; t.value = c.type; $('#cd-amount').value = c.default_amount ? App.formatMoney(c.default_amount) : '';
      $('#cd-sort').value = c.sort_order; $('#cd-hint').value = c.hint || '';
    }
    typeHint(); cdlg.showModal(); $('#cd-name').focus();
  }
  $('#cd-type').addEventListener('change', typeHint);
  $('#cat-add').addEventListener('click', function () { openCategory(null); });
  $('#cd-cancel').addEventListener('click', function () { cdlg.close(); });
  $('#cd-sort').addEventListener('input', function (e) { e.target.value = e.target.value.replace(/\D+/g, ''); });
  cform.addEventListener('submit', function (e) {
    e.preventDefault(); clearErrors(cform, cErr);
    var btn = $('#cd-save');
    var body = { name: $('#cd-name').value, default_amount: App.parseMoney($('#cd-amount').value) || '', sort_order: $('#cd-sort').value, hint: $('#cd-hint').value };
    if (!editingCat) { body.type = $('#cd-type').value; }
    App.setLoading(btn, true, 'Menyimpan...');
    var req = editingCat ? App.api('api/master/categories/' + editingCat.id, { method: 'PUT', data: body }) : App.api('api/master/categories', { method: 'POST', data: body });
    req.then(function (res) { cdlg.close(); App.toast('success', res.message); apply(res.data); loadFees(); })
      .catch(function (err) { showErrors(cform, cErr, 'cd-err-', err.status === 422 ? err.errors : {}, err.message); })
      .then(function () { App.setLoading(btn, false); });
  });

  function toggleCategory(c, skipConfirm) {
    var off = c.is_active;
    var go = function () {
      return App.api('api/master/categories/' + c.id + '/status', { method: 'PUT', data: { active: !off } })
        .then(function (res) { App.toast('success', res.message); apply(res.data); loadFees(); })
        .catch(function (e) { App.toast('error', e.message); });
    };
    if (!off || skipConfirm) { return go(); }
    return App.confirm({
      title: 'Nonaktifkan kategori?',
      message: 'Kategori tidak muncul lagi pada transaksi baru dan kolom tarif. Transaksi lama dan tarif santri tetap tersimpan, dan bisa diaktifkan kembali kapan saja.',
      details: [{ label: 'Kategori', value: c.name }, { label: 'Tagihan tercatat', value: String(c.items) }], confirmText: 'Nonaktifkan', tone: 'danger'
    }).then(function (yes) { if (yes) { return go(); } });
  }
  function deleteCategory(c) {
    removeFlow({
      title: 'Hapus kategori?',
      message: 'Kategori ini belum pernah dipakai pada transaksi. Menghapusnya juga menghapus ' + c.fees + ' tarif santri untuk kategori ini, dan tidak dapat dibatalkan.',
      details: [{ label: 'Kategori', value: c.name }, { label: 'Tagihan tercatat', value: String(c.ever != null ? c.ever : c.items) }, { label: 'Tarif santri ikut terhapus', value: String(c.fees), total: true }],
      blocked: c.can_delete ? null : 'Kategori ini sudah dipakai pada ' + (c.ever || c.items) + ' tagihan, jadi tidak dapat dihapus agar riwayat tetap utuh.',
      deactivate: c.is_active ? function () { return toggleCategory(c, true); } : null,
      request: function () { return App.api('api/master/categories/' + c.id, { method: 'DELETE' }); },
      done: function (res) { apply(res.data); loadFees(); }
    });
  }

  /* ======================================================================
     JENIS & NAMA ITEM
     ====================================================================== */
  var ptbody = $('#pre-tbody'), pfilter = $('#pf-category'), pwrap = $('#pre-wrap'), pempty = $('#pre-empty');
  function presetCats() { return cats.filter(function (c) { return c.type !== 'spp'; }); }

  function renderPresets() {
    ptbody.textContent = '';
    var code = pfilter.value;
    var list = presets.filter(function (p) { return !code || p.category_code === code; });
    pwrap.hidden = list.length === 0; pempty.hidden = list.length > 0;
    list.forEach(function (p) {
      var c = catByCode(p.category_code);
      var tr = el('tr', p.is_active ? '' : 'is-muted', null, ptbody);
      var kc = el('td', null, null, tr); el('span', 'badge badge-outline cat-' + (c ? c.type : 'lainnya'), c ? c.name : p.category_code, kc);
      var pn = el('td', null, null, tr);
      el('div', 'cell-main', p.name, pn);
      if (p.note) { el('div', 'cell-sub', p.note, pn); }
      el('td', 'num amt', p.amount ? App.rupiah(p.amount) : '–', tr);
      var st = el('td', null, null, tr);
      el('span', 'badge ' + (p.is_active ? 'badge-success' : 'badge-muted'), p.is_active ? 'Aktif' : 'Nonaktif', st);
      var ac = el('td', 'col-actions', null, tr);
      actionBtn(ac, 'pencil', 'Ubah ' + p.name, 'Ubah', function () { openPreset(p); });
      actionBtn(ac, 'trash', 'Hapus ' + p.name, 'Hapus', function () { deletePreset(p); }, 'btn-danger-ghost');
    });
  }
  function fillCategorySelects() {
    var keep = pfilter.value;
    pfilter.textContent = ''; opt(pfilter, '', 'Semua kategori');
    presetCats().forEach(function (c) { opt(pfilter, c.code, c.name + (c.is_active ? '' : ' (nonaktif)')); });
    pfilter.value = presetCats().some(function (c) { return c.code === keep; }) ? keep : '';
    fillBulkCategories();
  }
  pfilter.addEventListener('change', renderPresets);
  $('#pre-filters').addEventListener('submit', function (e) { e.preventDefault(); });

  var pdlg = $('#pre-dialog'), pform = $('#pre-form'), pErr = $('#pd-error'), editingPre = null;
  function openPreset(p) {
    editingPre = p || null; clearErrors(pform, pErr); pform.reset();
    $('#pd-title').textContent = p ? 'Ubah Jenis/Nama' : 'Tambah Jenis/Nama';
    $('.modal-icon', pdlg).replaceChildren(App.icon(p ? 'pencil' : 'plus'));
    var sel = $('#pd-category'); sel.textContent = '';
    var list = presetCats().filter(function (c) { return c.is_active || (p && c.code === p.category_code); });
    if (!p) { opt(sel, '', 'Pilih kategori'); }
    list.forEach(function (c) { opt(sel, c.code, c.name); });
    sel.disabled = !!p;
    $('#pd-status-field').hidden = !p;
    if (p) {
      sel.value = p.category_code; $('#pd-name').value = p.name; $('#pd-amount').value = p.amount ? App.formatMoney(p.amount) : ''; $('#pd-note').value = p.note || '';
      $('#pd-sort').value = p.sort_order; $('#pd-status').value = p.is_active ? '1' : '0';
    } else if (pfilter.value && list.some(function (c) { return c.code === pfilter.value; })) { sel.value = pfilter.value; }
    pdlg.showModal(); (p ? $('#pd-name') : sel).focus();
  }
  $('#pre-add').addEventListener('click', function () { openPreset(null); });
  $('#pd-cancel').addEventListener('click', function () { pdlg.close(); });
  $('#pd-sort').addEventListener('input', function (e) { e.target.value = e.target.value.replace(/\D+/g, ''); });
  pform.addEventListener('submit', function (e) {
    e.preventDefault(); clearErrors(pform, pErr);
    var btn = $('#pd-save');
    var body = { name: $('#pd-name').value, amount: App.parseMoney($('#pd-amount').value) || '', sort_order: $('#pd-sort').value, note: $('#pd-note').value };
    if (editingPre) { body.is_active = $('#pd-status').value === '1'; } else { body.category_code = $('#pd-category').value; }
    App.setLoading(btn, true, 'Menyimpan...');
    var req = editingPre ? App.api('api/master/presets/' + editingPre.id, { method: 'PUT', data: body }) : App.api('api/master/presets', { method: 'POST', data: body });
    req.then(function (res) { pdlg.close(); App.toast('success', res.message); apply(res.data); })
      .catch(function (err) { showErrors(pform, pErr, 'pd-err-', err.status === 422 ? err.errors : {}, err.message); })
      .then(function () { App.setLoading(btn, false); });
  });
  /** Ubah status aktif jenis tanpa membuka dialog (dipakai alur Hapus & Tarif Massal). */
  function setPresetActive(p, active) {
    return App.api('api/master/presets/' + p.id, { method: 'PUT', data: { name: p.name, amount: p.amount || '', note: p.note || '', sort_order: p.sort_order, is_active: active } })
      .then(function (res) { App.toast('success', active ? 'Jenis diaktifkan.' : 'Jenis dinonaktifkan. Riwayat tetap tersimpan.'); apply(res.data); })
      .catch(function (e) { App.toast('error', e.message); });
  }
  function deletePreset(p) {
    var c = catByCode(p.category_code);
    removeFlow({
      title: 'Hapus jenis/nama ini?',
      message: 'Jenis ini hilang dari daftar pilihan dan Tarif Massal. Tagihan yang sudah tercatat tidak berubah.',
      details: [{ label: 'Kategori', value: c ? c.name : p.category_code }, { label: 'Jenis/Nama', value: p.name }, { label: 'Tarif santri yang memakai nama ini', value: String(p.fees || 0) }],
      blocked: p.can_delete === false ? 'Jenis ini sudah dipakai pada ' + (p.ever || p.items) + ' tagihan, jadi tidak dapat dihapus agar riwayat tetap utuh.' : null,
      deactivate: p.is_active ? function () { return setPresetActive(p, false); } : null,
      request: function () { return App.api('api/master/presets/' + p.id, { method: 'DELETE' }); },
      done: function (res) { apply(res.data); }
    });
  }

  /* Dipakai master-academic.js (tab Jenjang & Tahun Ajaran) */
  App.MasterUi = {
    raw: raw, el: el, opt: opt, clearErrors: clearErrors, showErrors: showErrors, actionBtn: actionBtn, apply: apply, showTab: showTab,
    removeFlow: removeFlow, openPreset: openPreset, openCategory: openCategory, setPresetActive: setPresetActive, onApply: function (fn) { applyHooks.push(fn); },
    categories: function () { return cats; }, presets: function () { return presets; }, catByCode: catByCode, refreshFees: function () { return loadFees(); }
  };

  /* ---------- Pasang ---------- */
  renderCategories(); fillCategorySelects(); renderPresets(); renderHead();
  fillKelas($('#bk-kelas'), '', '', 'Semua kelas');
  syncFilters(); sorter.paint(); renderRows();
  showTab((location.hash || '').replace('#', '') || 'tarif');
  window.addEventListener('hashchange', function () { var k = (location.hash || '').replace('#', ''); if (k && k !== current) { showTab(k); } });

  // Perubahan dari superadmin lain (kategori/tarif): segarkan, tetapi jangan menimpa isian yang belum disimpan.
  App.watch(['master', 'students'], function () {
    return loadFees({ background: true });
  }, rev);
})();
