/* Form Pembayaran (tambah & ubah) — form dinamis menurut kategori.
   Alur: pilih santri -> pilih kategori (hanya field kategori itu yang tampil) -> Tambah Pembayaran (masuk daftar)
   -> ulangi untuk komponen lain -> Simpan Transaksi (semua komponen disimpan dalam SATU transaksi database).
   Perhitungan sisa/status/total berjalan realtime di browser; server tetap memvalidasi ulang semuanya. */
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
  try { raw = JSON.parse($('#pay-form-data').textContent); } catch (e) { return; }
  var Pay = App.Pay, MONTHS = raw.months, MAX_AMOUNT = 1000000000;
  var META = raw.category_meta || {};
  Pay.setCategories(META);
  var edit = raw.mode === 'edit';

  var form = $('#pay-form');
  var f = {
    date: $('#f-date'), student: $('#f-student'), nis: $('#f-nis'), kelas: $('#f-kelas'), arrears: $('#f-arrears'),
    notes: $('#f-notes'), category: $('#f-category')
  };
  var composer = $('#composer'), panels = $$('[data-pay-panel]');
  var student = null, snapshot = { items: [], arrears: [], fees: {} };
  var items = [], uidSeq = 0, editingUid = null, currentCat = '', submitting = false, combo = null;
  var ownIds = {}; // id komponen milik transaksi ini (mode ubah): dikelola lokal, bukan dianggap duplikat dari server

  /* ---------- Util ---------- */
  /** Panel isian mengikuti BENTUK ISIAN kategori (spp / antar_jemput / lainnya), bukan kodenya: kategori buatan memakai panel yang sama. */
  function panel(cat) { return $('[data-pay-panel="' + Pay.typeOf(cat) + '"]'); }
  function inp(p, k) { return $('[data-k="' + k + '"]', p); }
  function fieldOf(node) { return node ? node.closest('.field') : null; }
  function setFieldError(node, msg) {
    var field = fieldOf(node); if (!field) { return; }
    field.classList.add('has-error');
    var box = $('.field-error', field); if (box) { box.textContent = ''; box.appendChild(App.icon('circle-alert')); box.appendChild(document.createTextNode(msg)); }
    if (node.setAttribute) { node.setAttribute('aria-invalid', 'true'); }
  }
  function clearFieldError(node) {
    var field = fieldOf(node); if (!field) { return; }
    field.classList.remove('has-error');
    var box = $('.field-error', field); if (box) { box.textContent = ''; }
    if (node.removeAttribute) { node.removeAttribute('aria-invalid'); }
  }
  function clearPanelErrors(p) { $$('.field.has-error', p).forEach(function (x) { x.classList.remove('has-error'); }); $$('.field-error', p).forEach(function (x) { x.textContent = ''; }); $$('[aria-invalid]', p).forEach(function (x) { x.removeAttribute('aria-invalid'); }); }
  function clearFormErrors() {
    $$('.field.has-error', form).forEach(function (x) { x.classList.remove('has-error'); });
    $$('.field-error', form).forEach(function (x) { x.textContent = ''; });
    $$('[aria-invalid]', form).forEach(function (x) { x.removeAttribute('aria-invalid'); });
    $$('#items-body tr.is-error').forEach(function (x) { x.classList.remove('is-error'); });
    $('#form-error').hidden = true;
  }
  function itemLabel(it) { return (Pay.catName(it.category) + ' ' + Pay.detailLabel(it, MONTHS)).trim(); }
  function sum(key) { return items.reduce(function (a, i) { return a + (Number(i[key]) || 0); }, 0); }

  /* ---------- Santri ---------- */
  function loadSnapshot() {
    if (!student) { snapshot = { items: [], arrears: [], fees: {} }; renderArrears(); return Promise.resolve(); }
    var sid = student.id;
    return App.api('api/payments/student/' + sid).then(function (r) {
      if (!student || student.id !== sid) { return; }
      snapshot = r.data; renderArrears(); refreshPrefill();
    }).catch(function () { /* tanpa snapshot: server tetap menolak duplikat */ });
  }
  function renderArrears() {
    var list = snapshot.arrears.filter(function (a) { return !(edit && a.payment_id === raw.payment.id); });
    var total = list.reduce(function (a, i) { return a + i.sisa; }, 0);
    f.arrears.value = student ? (total > 0 ? App.rupiah(total) + ' (' + list.length + ' komponen)' : 'Tidak ada') : '';
    var box = $('#arrears-box'), txt = $('#arrears-text');
    box.hidden = list.length === 0; txt.textContent = '';
    if (!list.length) { return; }
    el('b', null, 'Santri ini masih memiliki tunggakan:', txt);
    var ul = el('ul', 'pay-arrears', null, txt);
    list.slice(0, 5).forEach(function (a) {
      var li = el('li', null, null, ul), l = el('a', 'cell-link', a.payment_code, li); l.href = App.url('pembayaran/' + a.payment_id);
      li.appendChild(document.createTextNode(' — ' + a.label + ', sisa ' + App.rupiah(a.sisa)));
    });
    if (list.length > 5) { el('li', 'muted', '… dan ' + (list.length - 5) + ' lainnya', ul); }
    el('span', 'hint', 'Cicilan/pelunasan dicatat dari halaman detail transaksinya, bukan dengan tagihan baru.', txt);
  }
  function selectStudent(s) {
    student = s;
    f.nis.value = s.nis || s.code || ''; f.kelas.value = s.jenjang + ' ' + s.kelas;
    clearFieldError(f.student); updateHead(); refreshPrefill(); loadSnapshot();
  }
  function unselectStudent() {
    student = null; f.nis.value = ''; f.kelas.value = ''; updateHead(); refreshPrefill(); loadSnapshot();
  }
  if (!edit) {
    combo = App.Combobox(f.student, {
      fetch: function (q, signal) { return App.api('api/students/search?limit=8&q=' + encodeURIComponent(q), { signal: signal }).then(function (r) { return r.data.items; }); },
      render: function (s) { return { title: s.name, sub: s.jenjang + ' • Kelas ' + s.kelas + ' • ID ' + s.code + (s.nis ? ' • NIS ' + s.nis : '') }; },
      display: function (s) { return s.name; },
      emptyText: 'Tidak ada santri aktif yang cocok.',
      onSelect: function (s) { selectStudent(s); if (!f.category.value) { f.category.focus(); } },
      onClear: unselectStudent
    });
  }

  /* ---------- Komposer: form dinamis ---------- */
  function updateHead() {
    var h = $('#composer-head'); h.textContent = '';
    if (!currentCat) { return; }
    el('span', 'badge badge-outline cat-' + Pay.typeOf(currentCat), Pay.catName(currentCat), h);
    el('span', 'pay-composer-who', student ? student.name + ' — ' + student.jenjang + ' ' + student.kelas : 'Pilih santri terlebih dahulu', h);
    if (!student) { h.classList.add('is-warn'); } else { h.classList.remove('is-warn'); }
  }

  function defaultPeriod(p) {
    var m = inp(p, 'period_month'), y = inp(p, 'period_year');
    if (m) { m.value = String(raw.month); }
    if (y) { y.value = String(raw.year); }
  }

  /** Kosongkan SEMUA panel (nilai kategori sebelumnya tidak pernah terbawa ke kategori lain). */
  function resetPanels() {
    panels.forEach(function (p) {
      $$('[data-k]', p).forEach(function (n) {
        if (n.tagName === 'SELECT') { return; }
        n.value = ''; n.readOnly = false;
      });
      defaultPeriod(p);
      clearPanelErrors(p);
      var hint = $('[data-k-hint]', p); if (hint) { hint.hidden = true; hint.textContent = ''; }
      p.removeAttribute('data-auto'); setFeeHint(p, '');
      $$('[data-pay-all],[data-pay-none]', p).forEach(function (b) { b.hidden = false; });
      calc(p);
    });
  }

  function syncTiles() {
    $$('#cat-tiles .pay-cat').forEach(function (b) {
      var on = b.getAttribute('data-cat') === currentCat;
      b.classList.toggle('is-on', on); b.setAttribute('aria-checked', on ? 'true' : 'false');
      b.disabled = f.category.disabled && !on;
    });
    composer.setAttribute('data-cat', currentCat ? Pay.typeOf(currentCat) : '');
  }

  function showPanel(cat) {
    currentCat = cat;
    composer.hidden = !cat;
    var type = cat ? Pay.typeOf(cat) : '';
    panels.forEach(function (p) {
      var on = p.getAttribute('data-pay-panel') === type;
      p.hidden = !on;
      $$('[data-k], button', p).forEach(function (n) { n.disabled = !on; });
      if (on) { p.classList.remove('swap'); void p.offsetWidth; p.classList.add('swap'); fillPanelMeta(p, cat); }
    });
    updateHead(); syncTiles();
  }

  function setCategory(cat, focus) {
    resetPanels(); showPanel(cat);
    if (cat && editingUid === null) { applyPrefill(cat); }
    if (cat && focus !== false) { var first = $('[data-k]:not([readonly])', panel(cat)); if (first) { first.focus(); } }
  }

  function values(cat) {
    var p = panel(cat), v = { category: cat };
    function num(k) { var n = inp(p, k); return n ? App.parseMoney(n.value) : 0; }
    function txt(k) { var n = inp(p, k); return n ? n.value.trim().replace(/\s+/g, ' ') : ''; }
    v.period_month = inp(p, 'period_month') ? parseInt(inp(p, 'period_month').value, 10) || null : null;
    v.period_year = inp(p, 'period_year') ? parseInt(inp(p, 'period_year').value, 10) || null : null;
    v.description = Pay.typeOf(cat) === 'spp' ? '' : txt('description');
    v.notes = txt('notes');
    v.amount_due = num('amount_due'); v.amount_paid = num('amount_paid');
    return v;
  }

  /** Sisa & status realtime pada satu panel. */
  function calc(p) {
    var due = App.parseMoney(inp(p, 'amount_due').value), paid = App.parseMoney(inp(p, 'amount_paid').value);
    var sisa = due - paid, out = $('[data-k-sisa]', p), st = $('[data-k-status]', p);
    out.textContent = App.rupiah(Math.max(sisa, 0)); out.classList.toggle('is-keluar', sisa > 0); out.classList.toggle('is-over', sisa < 0);
    if (sisa < 0) { out.textContent = 'Melebihi tagihan'; }
    st.textContent = '';
    if (due > 0) { st.appendChild(Pay.statusBadge(Pay.status(due, paid))); } else { st.textContent = '—'; }
  }

  function composerDirty() {
    if (!currentCat || editingUid !== null) { return false; }
    var v = values(currentCat), p = panel(currentCat);
    // Nominal/jenis yang terisi otomatis dari tarif santri bukan isian pengguna: tidak dianggap "belum ditambahkan".
    var auto = !!p && p.getAttribute('data-auto') === '1', typed = v.description !== '';
    if (auto) { var fee = feeFor(currentCat); if (fee && fee.description && norm(fee.description) === norm(v.description)) { typed = false; } }
    return (!auto && v.amount_due > 0) || v.amount_paid > 0 || typed || v.notes !== '';
  }

  /* ---------- Nominal otomatis: tarif santri -> nominal baku jenis -> nominal baku kategori ---------- */
  function norm(v) { return String(v || '').trim().replace(/\s+/g, ' ').toLowerCase(); }
  function feeFor(cat) {
    return (student && student.fees && student.fees[cat]) || (snapshot.fees && snapshot.fees[cat]) || null;
  }
  /** @return {amount, desc?, src:'tarif'|'baku'}|null */
  function suggest(cat, desc) {
    var d = norm(desc), fee = feeFor(cat), meta = META[cat] || {}, presets = meta.presets || [];
    var fd = fee ? norm(fee.description) : '';
    if (fee && fee.amount > 0 && fd && (!d || fd === d)) { return { amount: fee.amount, desc: fee.description, src: 'tarif' }; }
    var pre = null;
    if (d) { presets.forEach(function (x) { if (!pre && x.amount && norm(x.name) === d) { pre = x; } }); }
    if (pre) { return { amount: pre.amount, src: 'baku' }; }
    if (fee && fee.amount > 0 && !fd) { return { amount: fee.amount, src: 'tarif' }; }
    if (meta.default_amount) { return { amount: meta.default_amount, src: 'baku' }; }
    return null;
  }
  function setFeeHint(p, text) { var h = $('[data-k-feehint]', p); if (h) { h.textContent = text; h.hidden = !text; } }

  /** Isi saran jenis/nama (datalist) dan nama kategori pada panel yang sedang tampil. */
  function fillPanelMeta(p, cat) {
    $$('[data-cat-name]', p).forEach(function (n) { n.textContent = Pay.catName(cat); });
    var d = inp(p, 'description'), dl = d && d.getAttribute('list') ? document.getElementById(d.getAttribute('list')) : null;
    if (dl) { dl.textContent = ''; ((META[cat] || {}).presets || []).forEach(function (x) { el('option', null, null, dl).value = x.name; }); }
  }

  /** Terapkan saran ke panel bila nominal masih kosong / masih hasil otomatis (ketikan pengguna tidak pernah ditimpa). */
  function fillSuggestion(p, cat, fillDesc) {
    var due = inp(p, 'amount_due'), d = inp(p, 'description');
    if (due.value !== '' && p.getAttribute('data-auto') !== '1') { return; }
    var sg = suggest(cat, d ? d.value : '');
    if (!sg) {
      if (p.getAttribute('data-auto') === '1') { due.value = ''; p.removeAttribute('data-auto'); setFeeHint(p, ''); calc(p); }
      return;
    }
    if (fillDesc && d && d.value === '' && sg.desc) { d.value = sg.desc; }
    due.value = App.formatMoney(sg.amount); p.setAttribute('data-auto', '1'); calc(p);
    setFeeHint(p, sg.src === 'tarif' ? 'Terisi dari tarif ' + (student ? student.name : 'santri') + ' (' + App.rupiah(sg.amount) + '). Dapat diubah.' : 'Terisi dari nominal baku Master Data (' + App.rupiah(sg.amount) + '). Dapat diubah.');
  }
  function applyPrefill(cat) { var p = panel(cat); if (p) { fillSuggestion(p, cat, true); } }
  /** Santri dipilih / tarif selesai dimuat setelah kategori dipilih: segarkan saran. */
  function refreshPrefill() {
    if (!currentCat || editingUid !== null) { return; }
    var p = panel(currentCat); if (p) { fillSuggestion(p, currentCat, true); }
  }
  function onDescChange(p) { if (currentCat && editingUid === null) { fillSuggestion(p, currentCat, false); } }

  /* ---------- Validasi komponen ---------- */
  function validateItem(v, locked) {
    var e = {}, p = panel(v.category), type = Pay.typeOf(v.category);
    if (type !== 'lainnya') {
      if (!v.period_month) { e.period_month = 'Bulan wajib dipilih.'; }
      if (!v.period_year) { e.period_year = 'Tahun wajib dipilih.'; }
    }
    if (type !== 'spp') {
      if (!v.description) { e.description = type === 'antar_jemput' ? 'Jenis/keterangan ' + Pay.catName(v.category).toLowerCase() + ' wajib diisi.' : 'Nama/jenis pembayaran wajib diisi.'; }
      else if (v.description.length > 150) { e.description = 'Maksimal 150 karakter.'; }
    }
    if (v.notes.length > 255) { e.notes = 'Maksimal 255 karakter.'; }
    if (v.amount_due < 1) { e.amount_due = 'Nominal tagihan harus lebih dari 0.'; }
    else if (v.amount_due > MAX_AMOUNT) { e.amount_due = 'Nominal melebihi batas Rp ' + App.formatMoney(MAX_AMOUNT) + '.'; }
    else if (locked && v.amount_due < locked) { e.amount_due = 'Tagihan tidak boleh kurang dari yang sudah dibayar (' + App.rupiah(locked) + ').'; }
    if (!locked && v.amount_paid > v.amount_due && v.amount_due >= 1) { e.amount_paid = 'Dibayarkan (' + App.rupiah(v.amount_paid) + ') melebihi tagihan (' + App.rupiah(v.amount_due) + ').'; }

    // Duplikat tagihan SPP / antar jemput (daftar lokal + yang sudah tersimpan di server)
    if (!e.period_month && !e.period_year && !e.description) {
      var key = Pay.dupKey(v);
      if (key) {
        var cur = editingUid !== null ? find(editingUid) : null, hit = null;
        items.forEach(function (it) { if (!hit && (!cur || it.uid !== cur.uid) && Pay.dupKey(it) === key) { hit = 'Komponen ini sudah ada di daftar di bawah.'; } });
        if (!hit) {
          snapshot.items.forEach(function (s) {
            if (hit || ownIds[s.id] || (cur && cur.id === s.id)) { return; }
            if (Pay.dupKey(s) === key) { hit = Pay.catName(s.category) + ' ini sudah tercatat pada transaksi ' + s.payment_code + '. Gunakan transaksi tersebut untuk mencatat cicilan.'; }
          });
        }
        if (hit) { e.period_month = hit; }
      }
    }
    return e;
  }

  function showPanelErrors(p, errs) {
    clearPanelErrors(p);
    var first = null;
    Object.keys(errs).forEach(function (k) { var n = inp(p, k); if (n) { setFieldError(n, errs[k]); if (!first) { first = n; } } });
    if (first) { first.focus(); }
  }

  /* ---------- Daftar komponen ---------- */
  function find(uid) { for (var i = 0; i < items.length; i++) { if (items[i].uid === uid) { return items[i]; } } return null; }

  function renderItems() {
    var body = $('#items-body'); body.textContent = '';
    var has = items.length > 0;
    $('#items-empty').hidden = has; $('#items-wrap').hidden = !has; $('#pay-summary').hidden = !has;
    $('#items-hint').textContent = has ? items.length + ' komponen. Seluruhnya disimpan bersama dalam satu transaksi.' : 'Belum ada komponen. Seluruh komponen disimpan bersama dalam satu transaksi.';
    items.forEach(function (it, idx) {
      var tr = el('tr', 'row-cat row-' + Pay.typeOf(it.category) + (it.fresh ? ' is-new' : ''), null, body); it.fresh = false; tr.dataset.uid = String(it.uid); tr.dataset.index = String(idx);
      var c = el('td', null, null, tr); c.appendChild(Pay.catBadge(it.category)); if (it.id) { el('span', 'cell-sub', ' tersimpan', c); }
      var d = el('td', 'cell-desc', Pay.detailLabel(it, MONTHS), tr);
      if (it.notes) { el('div', 'cell-sub', it.notes, d); }
      var due = it.amount_due, paid = it.amount_paid;
      el('td', 'num amt', App.rupiah(due), tr);
      el('td', 'num amt', App.rupiah(paid), tr);
      el('td', 'num', null, tr).appendChild(el('span', 'amt' + (due - paid > 0 ? ' is-keluar' : ''), App.rupiah(due - paid)));
      el('td', null, null, tr).appendChild(Pay.statusBadge(Pay.status(due, paid)));
      var ac = el('td', 'col-actions', null, tr);
      var eb = el('button', 'btn btn-ghost btn-icon btn-sm', null, ac); eb.type = 'button'; eb.title = 'Ubah komponen'; eb.dataset.short = 'Ubah';
      eb.setAttribute('aria-label', 'Ubah komponen ' + itemLabel(it)); eb.appendChild(App.icon('pencil'));
      eb.addEventListener('click', function () { startEdit(it.uid); });
      var db = el('button', 'btn btn-ghost btn-icon btn-sm', null, ac); db.type = 'button'; db.dataset.short = 'Hapus';
      db.appendChild(App.icon('trash'));
      if (it.id && it.locked > 0) {
        db.disabled = true; db.title = 'Sudah ada pembayaran (' + App.rupiah(it.locked) + '): hapus riwayat pembayarannya di halaman detail terlebih dahulu';
        db.setAttribute('aria-label', 'Tidak dapat dihapus: komponen sudah ada pembayaran');
      } else {
        db.title = 'Hapus komponen'; db.setAttribute('aria-label', 'Hapus komponen ' + itemLabel(it));
        db.addEventListener('click', function () { removeItem(it.uid); });
      }
    });
    updateTotals();
    var tbl = $('#items-wrap table'); if (tbl) { tbl.dispatchEvent(new Event('table:restack')); }
  }

  function updateTotals() {
    var due = sum('amount_due'), paid = sum('amount_paid'), sisa = due - paid;
    $('#t-due').textContent = App.rupiah(due); $('#t-paid').textContent = App.rupiah(paid); $('#t-sisa').textContent = App.rupiah(sisa);
    $('#sum-due').textContent = App.rupiah(due); $('#sum-paid').textContent = App.rupiah(paid);
    var s = $('#sum-sisa'); s.textContent = App.rupiah(sisa); s.className = sisa > 0 ? 'is-keluar' : '';
    var st = $('#sum-status'); st.textContent = '';
    if (items.length) { st.appendChild(Pay.statusBadge(Pay.status(due, paid))); }
    $('#sum-bar').style.width = (due > 0 ? Math.min(100, Math.round(paid / due * 100)) : 0) + '%';
  }

  function removeItem(uid) {
    items = items.filter(function (i) { return i.uid !== uid; });
    if (editingUid === uid) { stopEdit(); }
    renderItems();
  }

  /* ---------- Tambah / ubah komponen ---------- */
  function addOrUpdate() {
    if (!currentCat) { setFieldError(f.category, 'Pilih kategori pembayaran.'); f.category.focus(); return; }
    clearFieldError(f.category);
    if (!student) {
      setFieldError(f.student, 'Pilih santri terlebih dahulu.'); f.student.focus();
      App.toast('warning', 'Pilih santri terlebih dahulu sebelum menambahkan komponen.'); return;
    }
    var cur = editingUid !== null ? find(editingUid) : null;
    var locked = cur && cur.id ? cur.locked : 0;
    var v = values(currentCat);
    if (cur && cur.id && locked > 0) { v.amount_paid = locked; }
    var errs = validateItem(v, locked), p = panel(currentCat);
    if (Object.keys(errs).length) { showPanelErrors(p, errs); return; }

    if (cur) {
      ['period_month', 'period_year', 'description', 'notes', 'amount_due', 'amount_paid'].forEach(function (k) { cur[k] = v[k]; });
      if (cur.id) { cur.amount_paid = cur.locked; }
      cur.fresh = true;
      stopEdit();
    } else {
      items.push({ uid: ++uidSeq, id: null, locked: 0, category: v.category, period_month: v.period_month, period_year: v.period_year,
        description: v.description, notes: v.notes, amount_due: v.amount_due, amount_paid: v.amount_paid, fresh: true });
    }
    clearFieldError(f.category); $('#err-items').textContent = ''; fieldOf($('#err-items')).classList.remove('has-error');
    renderItems();
    var keepCat = currentCat; setCategory(keepCat, true); // siap menambah komponen berikutnya (kategori sama)
  }

  function startEdit(uid) {
    var it = find(uid); if (!it) { return; }
    editingUid = uid;
    f.category.value = it.category; f.category.disabled = true;
    resetPanels(); showPanel(it.category);
    var p = panel(it.category);
    function put(k, val) { var n = inp(p, k); if (!n) { return; } if (n.tagName === 'SELECT' && !$('option[value="' + val + '"]', n)) { el('option', null, String(val), n).value = String(val); } n.value = val; }
    put('period_month', it.period_month); put('period_year', it.period_year);
    put('description', it.description || ''); put('notes', it.notes || '');
    inp(p, 'amount_due').value = App.formatMoney(it.amount_due);
    var paid = inp(p, 'amount_paid');
    paid.value = App.formatMoney(it.amount_paid);
    if (it.id && it.locked > 0) {
      paid.readOnly = true;
      $$('[data-pay-all],[data-pay-none]', p).forEach(function (b) { b.hidden = true; });
      var hint = $('[data-k-hint]', p); hint.hidden = false; hint.textContent = 'Mengikuti riwayat pembayaran. Untuk menambah/menghapus pembayaran, buka halaman detail transaksi.';
    }
    calc(p);
    $('#btn-add span').textContent = 'Simpan Perubahan Komponen'; $('#btn-cancel-edit').hidden = false;
    composer.scrollIntoView({ behavior: 'smooth', block: 'center' });
    var first = $('[data-k]:not([readonly])', p); if (first) { first.focus(); }
  }
  function stopEdit() {
    editingUid = null; f.category.disabled = false; syncTiles();
    $('#btn-add span').textContent = 'Tambah Pembayaran'; $('#btn-cancel-edit').hidden = true;
  }
  function cancelEdit() { stopEdit(); f.category.value = ''; setCategory('', false); }

  /* ---------- Simpan ---------- */
  function payload() {
    return {
      student_id: student ? student.id : null,
      payment_date: f.date.value,
      notes: f.notes.value.trim(),
      items: items.map(function (it) {
        var o = { category: it.category, period_month: it.period_month, period_year: it.period_year, description: it.description, notes: it.notes, amount_due: it.amount_due };
        if (it.id) { o.id = it.id; } else { o.amount_paid = it.amount_paid; }
        return o;
      })
    };
  }

  function showErrors(errors, message) {
    var msgs = [], first = null;
    Object.keys(errors || {}).forEach(function (k) {
      var m = errors[k];
      var field = $('[data-field="' + k + '"]', form);
      if (field && $('.field-error', field)) {
        var node = $('input:not([type=hidden]),select', field);
        if (node) { setFieldError(node, m); if (!first) { first = node; } return; }
      }
      var mm = /^items\.(\d+)$/.exec(k);
      if (mm) { var tr = $('#items-body tr[data-index="' + mm[1] + '"]'); if (tr) { tr.classList.add('is-error'); } }
      msgs.push(m);
    });
    if (!msgs.length && !first && message) { msgs.push(message); }
    if (msgs.length) {
      var box = $('#form-error'), d = $('div', box); d.textContent = '';
      if (msgs.length === 1) { d.textContent = msgs[0]; } else { var ul = el('ul', 'pay-errors', null, d); msgs.forEach(function (m) { el('li', null, m, ul); }); }
      box.hidden = false; box.scrollIntoView({ behavior: 'smooth', block: 'center' });
    } else if (first) { first.focus(); }
  }

  function validateForm() {
    var e = {};
    if (!student) { e.student_id = 'Nama santri wajib dipilih dari data santri.'; }
    if (!f.date.value) { e.payment_date = 'Tanggal pembayaran wajib diisi.'; }
    else if (f.date.value > raw.today) { e.payment_date = 'Tanggal pembayaran tidak boleh melewati hari ini.'; }
    if (!items.length) { e.items = 'Tambahkan minimal satu komponen pembayaran.'; }
    return e;
  }

  function onSubmit(ev) {
    ev.preventDefault();
    if (submitting) { return; }
    clearFormErrors();
    if (composerDirty()) {
      App.toast('warning', 'Komponen yang sedang diisi belum ditambahkan. Klik Tambah Pembayaran terlebih dahulu.');
      $('#btn-add').focus(); return;
    }
    if (editingUid !== null) { App.toast('warning', 'Selesaikan dulu perubahan komponen (Simpan Perubahan Komponen atau Batal ubah).'); $('#btn-add').focus(); return; }
    var errs = validateForm();
    if (Object.keys(errs).length) {
      if (errs.items) { var fe = $('#err-items'); fieldOf(fe).classList.add('has-error'); fe.textContent = ''; fe.appendChild(App.icon('circle-alert')); fe.appendChild(document.createTextNode(errs.items)); delete errs.items; App.toast('error', 'Tambahkan minimal satu komponen pembayaran.'); }
      showErrors(errs); return;
    }
    var due = sum('amount_due'), paid = sum('amount_paid');
    App.confirm({
      title: edit ? 'Simpan perubahan?' : 'Simpan transaksi pembayaran?', message: 'Periksa kembali data berikut sebelum menyimpan.', confirmText: edit ? 'Simpan Perubahan' : 'Simpan Transaksi',
      details: [
        { label: 'Santri', value: student.name }, { label: 'Tanggal', value: Pay.fmtDate(f.date.value) }, { label: 'Jumlah komponen', value: String(items.length) },
        { label: 'Total tagihan', value: App.rupiah(due) }, { label: 'Total dibayarkan', value: App.rupiah(paid) }, { label: 'Total sisa', value: App.rupiah(due - paid), total: true }
      ]
    }).then(function (yes) { if (yes) { return send(); } });
  }

  function send() {
    var btn = $('#btn-save'); submitting = true; App.setLoading(btn, true, 'Menyimpan...');
    var req = edit ? App.api('api/payments/' + raw.payment.id, { method: 'PUT', data: payload() }) : App.api('api/payments', { method: 'POST', data: payload() });
    return req.then(function (res) {
      var id = res.data.payment.id;
      window.location.href = App.url('pembayaran/' + id + '?saved=' + (edit ? 'updated' : 'created')); // tombol tetap "memuat" hingga pindah halaman
    }).catch(function (err) {
      App.setLoading(btn, false); submitting = false;
      if (err.status === 422) { showErrors(err.errors, err.message); if (!err.errors || !Object.keys(err.errors).length) { App.toast('error', err.message); } }
      else { App.toast('error', err.message); }
      if (err.status === 404 && edit) { setTimeout(function () { window.location.href = App.url('pembayaran'); }, 1800); }
    });
  }

  function resetAll() {
    var go = function () {
      items = []; stopEdit(); f.category.value = ''; setCategory('', false);
      f.date.value = raw.today; f.notes.value = '';
      if (combo) { combo.clear(); } f.student.value = ''; unselectStudent();
      clearFormErrors(); renderItems(); f.student.focus();
    };
    if (items.length || composerDirty()) {
      App.confirm({ title: 'Reset form?', message: 'Semua komponen yang sudah ditambahkan akan dikosongkan.', confirmText: 'Reset', tone: 'danger' }).then(function (yes) { if (yes) { go(); } });
    } else { go(); }
  }

  /* ---------- Pasang ---------- */
  panels.forEach(function (p) {
    var due = inp(p, 'amount_due'), paid = inp(p, 'amount_paid');
    function upd() { calc(p); }
    due.addEventListener('input', function () { clearFieldError(due); clearFieldError(paid); p.removeAttribute('data-auto'); setFeeHint(p, ''); upd(); });
    paid.addEventListener('input', function () { clearFieldError(paid); upd(); });
    var dsc = inp(p, 'description');
    if (dsc) { ['input', 'change'].forEach(function (ev) { dsc.addEventListener(ev, function () { onDescChange(p); }); }); }
    $$('[data-k]', p).forEach(function (n) {
      if (n === due || n === paid) { return; }
      n.addEventListener('input', function () { clearFieldError(n); });
      n.addEventListener('change', function () { clearFieldError(n); if (n.getAttribute('data-k') === 'period_month' || n.getAttribute('data-k') === 'period_year') { var pm = inp(p, 'period_month'); clearFieldError(pm); } });
    });
    $('[data-pay-all]', p).addEventListener('click', function () { var d = App.parseMoney(due.value); if (d > 0) { paid.value = App.formatMoney(d); clearFieldError(paid); upd(); } else { due.focus(); } });
    $('[data-pay-none]', p).addEventListener('click', function () { paid.value = ''; clearFieldError(paid); upd(); });
    // Enter pada input panel = Tambah Pembayaran (bukan menyimpan seluruh form)
    p.addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); addOrUpdate(); } });
  });

  $$('#cat-tiles .pay-cat').forEach(function (b) {
    b.addEventListener('click', function () {
      if (f.category.disabled) { return; }
      f.category.value = b.getAttribute('data-cat'); clearFieldError(f.category); setCategory(f.category.value);
    });
  });
  f.category.addEventListener('change', function () { clearFieldError(f.category); setCategory(f.category.value); });
  f.date.addEventListener('input', function () { clearFieldError(f.date); });
  $('#btn-add').addEventListener('click', addOrUpdate);
  $('#btn-cancel-edit').addEventListener('click', cancelEdit);
  var rb = $('#btn-reset'); if (rb) { rb.addEventListener('click', resetAll); }
  form.addEventListener('submit', onSubmit);

  resetPanels(); showPanel('');
  if (edit) {
    var pay = raw.payment;
    student = { id: pay.student.id, name: pay.student.name, nis: pay.student.nis, code: pay.student.code, jenjang: pay.jenjang, kelas: pay.kelas };
    f.student.value = student.name; f.nis.value = student.nis || student.code || ''; f.kelas.value = student.jenjang + ' ' + student.kelas;
    f.notes.value = pay.notes || '';
    pay.items.forEach(function (i) {
      ownIds[i.id] = true;
      items.push({ uid: ++uidSeq, id: i.id, locked: i.paid, category: i.category, period_month: i.period_month, period_year: i.period_year,
        description: i.description || '', notes: i.notes || '', amount_due: i.due, amount_paid: i.paid, fresh: false });
    });
    loadSnapshot();
  } else if (raw.student) {
    combo.setValue(raw.student); selectStudent(raw.student);
  }
  renderItems();
})();
