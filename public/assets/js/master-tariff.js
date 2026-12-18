/* Master Data: tab Tarif Massal (Super Admin) — nominal tarif SEMUA jenis Antar Jemput & Lain-lain dalam satu tempat.
   Memakai pembantu dari master.js (App.MasterUi). Teks selalu lewat textContent.

   Aturan: tarif yang diubah hanya berlaku untuk tagihan yang dibuat sesudahnya (tagihan menyimpan nominalnya sendiri), jadi tagihan &
   pembayaran lama tidak berubah. Server memvalidasi ulang semuanya; di sini hanya pemeriksaan awal supaya galat cepat terlihat. */
(function () {
  'use strict';

  var U = window.App && App.MasterUi;
  if (!U || !document.getElementById('panel-massal')) { return; }
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var el = U.el;

  var SECTIONS = ['antar_jemput', 'lainnya'];
  var MAX = U.raw.max_amount || 999999999999;
  var edits = {};            // 'preset-12' | 'category-4' -> teks isian (hanya baris yang berbeda dari data tersimpan)
  var originals = {};        // kunci baris -> nominal tersimpan (angka atau null)
  var inputs = {};           // kunci baris -> <input> yang sedang tampil
  var saving = false;

  function keyOf(kind, id) { return kind + '-' + id; }
  function parse(text) { var t = String(text == null ? '' : text).trim(); return t === '' ? null : App.parseMoney(t); }
  function isDirty(key) { return Object.prototype.hasOwnProperty.call(edits, key); }

  /* ---------- Render ---------- */
  function render() {
    var cats = U.categories(), presets = U.presets();
    inputs = {}; originals = {};
    SECTIONS.forEach(function (type) {
      var body = $('[data-tm-body="' + type + '"]'), empty = $('[data-tm-empty="' + type + '"]');
      body.textContent = '';
      var list = cats.filter(function (c) { return c.type === type; });
      var total = 0, active = 0;
      list.forEach(function (c) {
        var mine = presets.filter(function (p) { return p.category_code === c.code; });
        if (list.length > 1 || !c.is_system) {
          var g = el('tr', 'tm-group', null, body), gt = el('td', null, c.name + (c.is_active ? '' : ' (nonaktif)'), g); gt.colSpan = 5;
        }
        categoryRow(body, c);
        mine.forEach(function (p) { presetRow(body, p, c); total++; if (p.is_active) { active++; } });
      });
      var counter = $('[data-tm-count="' + type + '"]');
      if (counter) { counter.textContent = total ? '· ' + total + ' jenis (' + active + ' aktif)' : ''; }
      empty.hidden = list.length > 0 && total > 0 ? true : false;
      $('table', empty.parentNode).hidden = list.length === 0;
      if (!list.length) { empty.hidden = false; }
    });
    cleanEdits(); updateBar();
  }

  /** Buang isian yang sudah sama dengan data tersimpan (mis. setelah disimpan atau diubah pengguna lain). */
  function cleanEdits() {
    Object.keys(edits).forEach(function (k) {
      if (!(k in originals) || parse(edits[k]) === originals[k]) { delete edits[k]; }
    });
  }

  function amountCell(tr, key, current, label) {
    var td = el('td', 'num tm-amount', null, tr);
    var ig = el('div', 'input-group', null, td);
    el('span', 'affix', 'Rp', ig).setAttribute('aria-hidden', 'true');
    var inp = el('input', 'input input--money', null, ig);
    inp.type = 'text'; inp.id = 'tm-in-' + key; inp.placeholder = '0';
    inp.setAttribute('aria-label', 'Nominal tarif ' + label); inp.setAttribute('data-money', '');
    inp.value = isDirty(key) ? edits[key] : (current ? App.formatMoney(current) : '');
    App.bindMoney(inp);
    var msg = el('div', 'tm-msg', null, td); msg.id = 'tm-msg-' + key; msg.hidden = true;
    inp.addEventListener('input', function () {
      var v = parse(inp.value);
      if (v === originals[key]) { delete edits[key]; } else { edits[key] = inp.value; }
      tr.classList.toggle('is-dirty', isDirty(key));
      mark(key, null);
      updateBar();
    });
    inp.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); save(); } });
    inputs[key] = inp; originals[key] = current === undefined ? null : current;
    if (isDirty(key)) { tr.classList.add('is-dirty'); }
    return inp;
  }

  function badge(active) { return el('span', 'badge ' + (active ? 'badge-success' : 'badge-muted'), active ? 'Aktif' : 'Nonaktif'); }

  function categoryRow(body, c) {
    var key = keyOf('category', c.id);
    var tr = el('tr', 'tm-base' + (c.is_active ? '' : ' is-muted'), null, body);
    var nm = el('td', null, null, tr);
    el('div', 'cell-main', 'Nominal dasar kategori', nm);
    el('div', 'cell-sub', 'Dipakai bila sebuah jenis belum punya nominal', nm);
    el('td', 'cell-sub', c.hint || '–', tr);
    amountCell(tr, key, c.default_amount, c.name + ' (dasar)');
    el('td', null, null, tr).appendChild(badge(c.is_active));
    var ac = el('td', 'col-actions', null, tr);
    U.actionBtn(ac, 'pencil', 'Ubah kategori ' + c.name, 'Edit', function () { U.openCategory(c); });
  }

  function presetRow(body, p, c) {
    var key = keyOf('preset', p.id);
    var tr = el('tr', p.is_active ? '' : 'is-muted', null, body);
    var nm = el('td', null, null, tr);
    el('div', 'cell-main', p.name, nm);
    if (c && c.name) { el('div', 'cell-sub', c.name, nm); }
    el('td', 'cell-sub', p.note || '–', tr);
    amountCell(tr, key, p.amount, p.name);
    el('td', null, null, tr).appendChild(badge(p.is_active));
    var ac = el('td', 'col-actions', null, tr);
    U.actionBtn(ac, 'pencil', 'Ubah ' + p.name, 'Edit', function () { U.openPreset(p); });
  }

  /* ---------- Penanda galat & bilah simpan ---------- */
  function mark(key, text) {
    var inp = inputs[key], msg = $('#tm-msg-' + key);
    if (!inp || !msg) { return; }
    var tr = inp.closest('tr');
    tr.classList.toggle('has-error', !!text);
    msg.hidden = !text; msg.textContent = text || '';
    if (text) { inp.setAttribute('aria-invalid', 'true'); inp.setAttribute('aria-describedby', msg.id); } else { inp.removeAttribute('aria-invalid'); inp.removeAttribute('aria-describedby'); }
  }
  function clearMarks() { Object.keys(inputs).forEach(function (k) { mark(k, null); }); $('#tm-error').hidden = true; }

  function updateBar() {
    var n = Object.keys(edits).length, bar = $('#tm-savebar');
    bar.hidden = n === 0;
    $('#tm-dirty-text').textContent = n ? n + ' tarif diubah dan belum disimpan.' : '';
  }

  /** Pemeriksaan awal. @return {rows:[], errors:{key:msg}} */
  function collect() {
    var rows = [], errors = {};
    Object.keys(edits).forEach(function (key) {
      var v = parse(edits[key]);
      if (v !== null && v < 1) { errors[key] = 'Nominal harus lebih dari 0, atau kosongkan.'; return; }
      if (v !== null && v > MAX) { errors[key] = 'Nominal melebihi batas Rp ' + App.formatMoney(MAX) + '.'; return; }
      var p = key.split('-');
      rows.push({ kind: p[0], id: Number(p[1]), amount: v === null ? '' : v });
    });
    return { rows: rows, errors: errors };
  }

  function showServerErrors(err) {
    var first = null;
    Object.keys(err.errors || {}).forEach(function (k) { mark(k, err.errors[k]); if (!first && inputs[k]) { first = inputs[k]; } });
    if (first) { first.scrollIntoView({ block: 'center' }); first.focus(); }
    else { $('div', $('#tm-error')).textContent = err.message; $('#tm-error').hidden = false; }
  }

  function fmtAmt(n) { return n ? App.rupiah(n) : 'kosong'; }

  /* ---------- Simpan ---------- */
  function save() {
    if (saving) { return; }
    clearMarks();
    var c = collect(), keys = Object.keys(c.errors);
    if (keys.length) {
      keys.forEach(function (k) { mark(k, c.errors[k]); });
      App.toast('error', 'Periksa kembali nominal tarif yang ditandai.');
      var f = inputs[keys[0]]; if (f) { f.scrollIntoView({ block: 'center' }); f.focus(); }
      return;
    }
    if (!c.rows.length) { App.toast('warning', 'Tidak ada perubahan tarif.'); return; }

    var btn = $('#tm-save'); saving = true; App.setLoading(btn, true, 'Memeriksa...');
    // 1) pemeriksaan kering: berapa tarif santri yang ikut terpengaruh
    App.api('api/master/tariffs', { method: 'PUT', data: { rows: c.rows, sync_students: true, dry_run: true } })
      .then(function (res) {
        var r = res.data, details = [], max = 8;
        r.details.slice(0, max).forEach(function (d) { details.push({ label: d.label, value: fmtAmt(d.from) + ' → ' + fmtAmt(d.to) }); });
        if (r.details.length > max) { details.push({ label: 'Dan ' + (r.details.length - max) + ' tarif lainnya', value: '' }); }
        details.push({ label: 'Jumlah tarif diubah', value: String(r.changed), total: true });
        var opt = r.students > 0 ? { label: 'Selaraskan juga ' + r.students + ' tarif santri yang memakai jenis ini (tarif khusus santri bila tidak dicentang tetap dipakai lebih dulu).', checked: true, value: true } : null;
        App.setLoading(btn, false);
        return App.confirm({
          title: 'Simpan perubahan tarif?',
          message: 'Tarif baru berlaku untuk tagihan yang dibuat sesudah ini. Tagihan dan pembayaran yang sudah tercatat tidak berubah.',
          details: details, checkbox: opt, confirmText: 'Simpan Perubahan'
        }).then(function (yes) {
          if (!yes) { return; }
          App.setLoading(btn, true, 'Menyimpan...');
          return App.api('api/master/tariffs', { method: 'PUT', data: { rows: c.rows, sync_students: opt ? !!opt.value : false } }).then(function (res2) {
            edits = {};
            App.toast('success', res2.message);
            U.apply(res2.data);
            U.refreshFees();
          });
        });
      })
      .catch(function (err) { showServerErrors(err); App.toast('error', err.message); })
      .then(function () { saving = false; App.setLoading(btn, false); });
  }

  $('#tm-save').addEventListener('click', save);
  $('#tm-discard').addEventListener('click', function () {
    var n = Object.keys(edits).length; if (!n) { return; }
    App.confirm({ title: 'Batalkan perubahan?', message: n + ' perubahan tarif yang belum disimpan akan dibuang.', confirmText: 'Buang perubahan', tone: 'danger' })
      .then(function (yes) { if (yes) { edits = {}; clearMarks(); render(); } });
  });
  $('#tm-add').addEventListener('click', function () { U.openPreset(null); });
  window.addEventListener('beforeunload', function (e) { if (Object.keys(edits).length) { e.preventDefault(); e.returnValue = ''; } });

  U.onApply(render);
  render();
})();
