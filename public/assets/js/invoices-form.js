/* Form Tagihan (tambah & ubah) — form dinamis menurut kategori.
   Alur: pilih santri -> pilih kategori (kolom isian menyesuaikan: SPP = bulan+tahun; Antar Jemput = periode+tahun (+jenis);
   Lain-lain = nama tagihan) -> isi nominal & tanggal -> konfirmasi -> simpan.
   Tagihan hanya mencatat KEWAJIBAN; uang yang diterima dicatat di menu Pembayaran. Server memvalidasi ulang semuanya. */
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
  try { raw = JSON.parse($('#inv-form-data').textContent); } catch (e) { return; }
  var Pay = App.Pay, MONTHS = raw.months, META = raw.category_meta || {};
  Pay.setCategories(META);
  var edit = raw.mode === 'edit', inv = raw.invoice;

  var form = $('#inv-form');
  var f = {
    student: $('#f-student'), nis: $('#f-nis'), kelas: $('#f-kelas'), desc: $('#f-desc'), month: $('#f-month'), year: $('#f-year'),
    amount: $('#f-amount'), date: $('#f-date'), due: $('#f-due'), notes: $('#f-notes')
  };
  var student = null, snapshot = { items: [], arrears: [], fees: {} }, currentCat = '', submitting = false, combo = null, dueTouched = false;

  /* ---------- Util ---------- */
  function fieldOf(key) { return $('[data-field="' + key + '"]', form); }
  function clearErrors() {
    $$('.field.has-error', form).forEach(function (n) { n.classList.remove('has-error'); });
    $$('.field-error', form).forEach(function (n) { n.textContent = ''; });
    $$('[aria-invalid]', form).forEach(function (n) { n.removeAttribute('aria-invalid'); });
    $('#form-error').hidden = true;
  }
  function setError(key, msg) {
    var fld = fieldOf(key), box = fld && $('.field-error', fld);
    if (!fld || !box) { return false; }
    fld.classList.add('has-error'); box.textContent = ''; box.appendChild(App.icon('circle-alert')); box.appendChild(document.createTextNode(msg));
    var i = $('input,select', fld); if (i) { i.setAttribute('aria-invalid', 'true'); }
    return true;
  }
  function showErrors(errors, message) {
    var first = null, shown = false;
    Object.keys(errors || {}).forEach(function (k) {
      if (setError(k, errors[k])) { shown = true; if (!first) { first = $('input,select,button', fieldOf(k)); } }
    });
    if (first && first.focus) { first.focus(); }
    if (!shown || !first) { var b = $('#form-error'); $('div', b).textContent = message || 'Periksa kembali isian Anda.'; b.hidden = false; b.scrollIntoView({ block: 'nearest' }); }
  }
  function iso(d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
  function addDays(isoDate, n) { var p = isoDate.split('-'); var d = new Date(+p[0], +p[1] - 1, +p[2] + n); return iso(d); }
  function typeOf(cat) { return cat ? Pay.typeOf(cat) : ''; }

  /* ---------- Santri ---------- */
  function selectStudent(s) {
    student = s; f.nis.value = s.nis || s.code || ''; f.kelas.value = s.jenjang + ' ' + s.kelas;
    var fld = fieldOf('student_id'); fld.classList.remove('has-error'); $('.field-error', fld).textContent = '';
    loadSnapshot(); prefill();
  }
  function unselectStudent() {
    student = null; f.nis.value = ''; f.kelas.value = ''; snapshot = { items: [], arrears: [], fees: {} }; renderArrears(); checkDup();
  }
  function loadSnapshot() {
    if (!student) { return Promise.resolve(); }
    var sid = student.id;
    return App.api('api/invoices/student/' + sid).then(function (r) {
      if (!student || student.id !== sid) { return; }
      snapshot = r.data; renderArrears(); prefill(); checkDup();
    }).catch(function () { /* peringatan tambahan saja; server tetap memvalidasi */ });
  }
  function renderArrears() {
    var box = $('#arrears-box'), a = snapshot.arrears.filter(function (i) { return !edit || !inv || i.id !== inv.id; });
    if (!a.length) { box.hidden = true; return; }
    var total = a.reduce(function (n, i) { return n + i.sisa; }, 0);
    $('#arrears-text').textContent = student.name + ' masih memiliki ' + a.length + ' tagihan belum lunas dengan total sisa ' + App.rupiah(total) + '.';
    box.hidden = false;
  }
  if (!edit) {
    combo = App.Combobox(f.student, {
      fetch: function (q, signal) { return App.api('api/students/search?limit=8&q=' + encodeURIComponent(q), { signal: signal }).then(function (r) { return r.data.items; }); },
      render: function (s) { return { title: s.name, sub: s.jenjang + ' • Kelas ' + s.kelas + ' • ID ' + s.code + (s.nis ? ' • NIS ' + s.nis : '') }; },
      display: function (s) { return s.name; },
      emptyText: 'Tidak ada santri aktif yang cocok.',
      onSelect: function (s) { selectStudent(s); if (!currentCat) { var t = $('#cat-tiles .pay-cat'); if (t) { t.focus(); } } },
      onClear: unselectStudent
    });
  }

  /* ---------- Form dinamis ---------- */
  var LABELS = {
    spp:          { title: 'Detail Tagihan SPP',          month: 'Bulan SPP', desc: null },
    antar_jemput: { title: 'Detail Tagihan Antar Jemput', month: 'Periode (bulan)', desc: { label: 'Jenis Antar Jemput', required: false, ph: 'Contoh: Antar-Jemput, Jemput saja (opsional)' } },
    lainnya:      { title: 'Detail Tagihan Lain-lain',    month: null, desc: { label: 'Nama / Jenis Tagihan', required: true, ph: 'Contoh: Biaya kegiatan' } }
  };

  /** Daftar saran jenis/nama (datalist) dari Master Data untuk kategori ini. */
  function fillPresets(cat) {
    var dl = $('#desc-list'); dl.textContent = '';
    ((META[cat] && META[cat].presets) || []).forEach(function (p) {
      var o = el('option', null, null, dl); o.value = p.name;
      if (p.amount) { o.label = p.name + ' — ' + App.rupiah(p.amount); }
    });
  }

  function applyType(cat) {
    var t = typeOf(cat), L = LABELS[t] || LABELS.lainnya;
    $('#detail-section').hidden = !cat;
    $('#detail-title').textContent = L.title;
    $('#g-month').hidden = !L.month; $('#g-year').hidden = !L.month;
    if (L.month) { $('#l-month').textContent = L.month; }
    $('#g-desc').hidden = !L.desc;
    if (L.desc) {
      $('#l-desc').textContent = L.desc.label; $('#r-desc').hidden = !L.desc.required; f.desc.placeholder = L.desc.ph;
      fillPresets(cat);
    }
    // panel baru = isian bersih (nilai kategori sebelumnya tidak terbawa)
    var sec = $('#detail-section'); sec.classList.remove('swap'); void sec.offsetWidth; sec.classList.add('swap');
  }

  function syncTiles() {
    $$('#cat-tiles .pay-cat').forEach(function (b) {
      var on = b.getAttribute('data-cat') === currentCat;
      b.classList.toggle('is-on', on); b.setAttribute('aria-checked', on ? 'true' : 'false');
      b.disabled = edit && !on;
    });
  }

  function feeFor(cat) { return (snapshot.fees && snapshot.fees[cat]) || (student && student.fees && student.fees[cat]) || null; }
  function norm(v) { return String(v || '').trim().replace(/\s+/g, ' ').toLowerCase(); }

  /** Nominal otomatis: tarif santri -> nominal baku jenis -> nominal baku kategori. Hanya mengisi kolom yang masih kosong. */
  function prefill(typing) {
    if (!currentCat || edit) { return; }
    var fee = feeFor(currentCat), hint = $('#fee-hint');
    if (!typing && fee && fee.description && !f.desc.value.trim() && typeOf(currentCat) !== 'spp') { f.desc.value = fee.description; }
    var amount = 0, from = '';
    // Tarif khusus santri hanya dipakai bila jenisnya cocok dengan yang dipilih; jenis lain memakai tarif jenis itu dari Master Data.
    var feeFits = fee && fee.amount && (typeOf(currentCat) === 'spp' || !fee.description || !f.desc.value.trim() || norm(fee.description) === norm(f.desc.value));
    if (feeFits) { amount = fee.amount; from = 'tarif santri'; }
    if (!amount && f.desc.value.trim()) {
      var pr = ((META[currentCat] && META[currentCat].presets) || []).filter(function (p) { return norm(p.name) === norm(f.desc.value) && p.amount; })[0];
      if (pr) { amount = pr.amount; from = 'nominal baku jenis'; }
    }
    if (!amount && META[currentCat] && META[currentCat].default_amount) { amount = META[currentCat].default_amount; from = 'nominal baku kategori'; }
    var wasAuto = f.amount.dataset.auto === '1';
    if (amount && (!App.parseMoney(f.amount.value) || wasAuto)) {
      f.amount.value = App.formatMoney(amount); f.amount.dataset.auto = '1';
      hint.textContent = 'Terisi otomatis dari ' + from + '. Dapat diubah.'; hint.hidden = false;
    } else if (!amount && wasAuto) {   // jenis diganti ke yang belum bertarif: buang nominal otomatis lama agar tidak salah tagih
      f.amount.value = ''; delete f.amount.dataset.auto; hint.hidden = true;
    }
  }

  function setCategory(cat, focus) {
    currentCat = cat; syncTiles(); applyType(cat);
    if (!edit) {
      f.desc.value = ''; f.notes.value = ''; f.amount.value = ''; delete f.amount.dataset.auto; $('#fee-hint').hidden = true;
      f.month.value = String(raw.month); f.year.value = String(raw.year);
      dueTouched = false; f.due.value = addDays(f.date.value || raw.today, 14);
      clearErrors(); prefill();
    }
    checkDup();
    if (cat && focus !== false) { var first = $('#detail-section [data-field]:not([hidden]) input:not([readonly]), #detail-section [data-field]:not([hidden]) select'); if (first) { first.focus(); } }
  }
  $$('#cat-tiles .pay-cat').forEach(function (b) { b.addEventListener('click', function () { if (!edit) { setCategory(b.getAttribute('data-cat')); } }); });

  /* ---------- Tambah Cepat: jenis/nama & kategori baru dari Master Data (hanya Super Admin; modal di quick-add.js) ---------- */
  function mergeMeta(meta) {
    if (!meta) { return; }
    Object.keys(meta).forEach(function (k) { META[k] = meta[k]; });
    Pay.setCategories(META);
  }
  if (raw.can_master && !edit && App.QuickAdd) {
    var descSlot = $('#qa-desc-slot'), catSlot = $('#qa-cat-slot');
    if (descSlot) {
      var descBtn = App.QuickAdd.button('Tambah Cepat', 'Tambah jenis/nama baru ke Master Data tanpa meninggalkan form ini');
      descSlot.appendChild(descBtn);
      descBtn.addEventListener('click', function () {
        if (!currentCat) { return; }
        var cat = currentCat;
        App.QuickAdd.open(typeOf(cat) === 'antar_jemput' ? 'jenis_antar_jemput' : 'pembayaran_lain', {
          category: cat,
          existing: ((META[cat] && META[cat].presets) || []).map(function (p) { return p.name; }),
          onSaved: function (data) {
            mergeMeta(data.category_meta);
            if (currentCat !== cat) { return; }
            fillPresets(cat);
            if (data.item) { f.desc.value = data.item.name; f.desc.dispatchEvent(new Event('input', { bubbles: true })); }
            f.desc.focus();
          }
        });
      });
    }
    if (catSlot) {
      var catBtn = App.QuickAdd.button('Tambah Jenis Tagihan', 'Tambah kategori/jenis tagihan baru ke Master Data');
      catSlot.appendChild(catBtn);
      catBtn.addEventListener('click', function () {
        App.QuickAdd.open('kategori', {
          existing: Object.keys(META).map(function (k) { return META[k].name; }),
          onSaved: function (data) {
            mergeMeta(data.category_meta);
            var c = data.item; if (!c) { return; }
            var icons = { spp: 'graduation-cap', antar_jemput: 'car', lainnya: 'package' };
            var b = el('button', 'pay-cat'); b.type = 'button'; b.setAttribute('data-cat', c.code); b.setAttribute('data-ft', c.type); b.setAttribute('role', 'radio'); b.setAttribute('aria-checked', 'false');
            var ic = el('span', 'pay-cat-ico', null, b); ic.appendChild(App.icon(icons[c.type] || 'receipt'));
            var tx = el('span', 'pay-cat-txt', null, b); el('b', null, c.name, tx); el('small', null, c.hint || '', tx);
            b.addEventListener('click', function () { setCategory(c.code); });
            $('#cat-tiles').appendChild(b);
            setCategory(c.code);
          }
        });
      });
    }
  }

  /* ---------- Cek duplikat (SPP/Antar Jemput per periode) ---------- */
  function checkDup() {
    var box = $('#dup-box'); box.hidden = true;
    if (!currentCat || !student || typeOf(currentCat) === 'lainnya') { return false; }
    var cand = { category: currentCat, period_month: parseInt(f.month.value, 10), period_year: parseInt(f.year.value, 10), description: typeOf(currentCat) === 'spp' ? '' : f.desc.value };
    var key = Pay.dupKey(cand);
    var hit = snapshot.items.filter(function (i) { return (!edit || !inv || i.id !== inv.id) && Pay.dupKey(i) === key; })[0];
    if (!hit) { return false; }
    $('#dup-text').textContent = Pay.catName(currentCat) + ' ' + Pay.detailLabel(cand, MONTHS) + ' untuk santri ini sudah ada (' + hit.code + '). Tidak boleh membuat tagihan ganda untuk periode yang sama.';
    box.hidden = false; return true;
  }
  [f.month, f.year].forEach(function (n) { n.addEventListener('change', checkDup); });
  f.desc.addEventListener('input', function () { checkDup(); if (f.amount.dataset.auto === '1' || !App.parseMoney(f.amount.value)) { prefill(true); } });
  f.amount.addEventListener('input', function () { delete f.amount.dataset.auto; $('#fee-hint').hidden = true; });
  f.due.addEventListener('input', function () { dueTouched = true; });
  f.date.addEventListener('change', function () { if (!dueTouched && f.date.value) { f.due.value = addDays(f.date.value, 14); } });

  /* ---------- Simpan ---------- */
  function payload() {
    var t = typeOf(currentCat);
    return {
      student_id: student ? student.id : null, category: currentCat,
      period_month: t === 'lainnya' ? null : parseInt(f.month.value, 10), period_year: t === 'lainnya' ? null : parseInt(f.year.value, 10),
      description: t === 'spp' ? '' : f.desc.value.trim().replace(/\s+/g, ' '),
      amount_due: String(App.parseMoney(f.amount.value) || ''), payment_date: f.date.value, due_date: f.due.value, notes: f.notes.value.trim().replace(/\s+/g, ' ')
    };
  }

  function validate() {
    var p = payload(), e = {};
    if (!edit && !student) { e.student_id = 'Nama santri wajib dipilih dari data santri.'; }
    if (!currentCat) { e.category = 'Kategori tagihan wajib dipilih.'; return e; }
    if (typeOf(currentCat) === 'lainnya' && !p.description) { e.description = 'Nama/jenis tagihan wajib diisi.'; }
    if (!p.amount_due) { e.amount_due = 'Nominal tagihan harus lebih dari 0.'; }
    if (!p.payment_date) { e.payment_date = 'Tanggal tagihan wajib diisi.'; }
    if (!p.due_date) { e.due_date = 'Jatuh tempo wajib diisi.'; } else if (p.payment_date && p.due_date < p.payment_date) { e.due_date = 'Jatuh tempo tidak boleh sebelum tanggal tagihan.'; }
    if (edit && inv && App.parseMoney(f.amount.value) < inv.paid) { e.amount_due = 'Nominal tagihan tidak boleh kurang dari yang sudah dibayar (' + App.rupiah(inv.paid) + ').'; }
    if (checkDup()) { e.period_month = 'Tagihan untuk periode ini sudah ada.'; }
    return e;
  }

  function onSubmit(ev) {
    ev.preventDefault();
    if (submitting) { return; }
    clearErrors();
    var errs = validate();
    if (Object.keys(errs).length) { showErrors(errs); return; }
    var p = payload(), name = edit ? inv.student : student.name;
    var label = Pay.catName(currentCat) + (Pay.detailLabel(p, MONTHS) ? ' — ' + Pay.detailLabel(p, MONTHS) : '');
    App.confirm({
      title: edit ? 'Simpan perubahan tagihan?' : 'Simpan tagihan?',
      message: 'Tagihan hanya mencatat kewajiban pembayaran. Pembayaran dicatat terpisah di menu Pembayaran.',
      details: [
        { label: 'Santri', value: name }, { label: 'Tagihan', value: label }, { label: 'Tanggal tagihan', value: Pay.fmtDate(p.payment_date) },
        { label: 'Jatuh tempo', value: Pay.fmtDate(p.due_date) }, { label: 'Nominal tagihan', value: App.rupiah(App.parseMoney(f.amount.value)), total: true }
      ],
      confirmText: edit ? 'Simpan Perubahan' : 'Simpan Tagihan'
    }).then(function (yes) { if (yes) { save(p); } });
  }

  function save(p) {
    var btn = $('#btn-save'); submitting = true; App.setLoading(btn, true, 'Menyimpan...');
    var req = edit ? App.api('api/invoices/' + inv.id, { method: 'PUT', data: p }) : App.api('api/invoices', { method: 'POST', data: p });
    req.then(function (res) {
      window.location.href = App.url('tagihan/' + res.data.invoice.id + '?saved=' + (edit ? 'updated' : 'created')); // tombol tetap "memuat" hingga pindah halaman
    }).catch(function (err) {
      App.setLoading(btn, false); submitting = false;
      showErrors(err.status === 422 ? err.errors : {}, err.message);
      if (err.status === 404 && edit) { setTimeout(function () { window.location.href = App.url('tagihan'); }, 1800); }
    });
  }
  form.addEventListener('submit', onSubmit);

  var reset = $('#btn-reset');
  if (reset) {
    reset.addEventListener('click', function () {
      if (combo) { combo.clear(); } unselectStudent(); f.student.value = '';
      currentCat = ''; syncTiles(); applyType(''); clearErrors(); f.date.value = raw.today; f.student.focus();
    });
  }

  /* ---------- Awal ---------- */
  syncTiles(); applyType('');
  if (edit) {
    student = { id: inv.student_id, name: inv.student, nis: inv.nis, code: inv.student_code, jenjang: inv.jenjang, kelas: inv.kelas, fees: {} };
    f.student.value = inv.student; f.nis.value = inv.nis || inv.student_code || ''; f.kelas.value = inv.jenjang + ' ' + inv.kelas;
    setCategory(inv.category, false);
    f.desc.value = inv.description || ''; f.notes.value = inv.notes || '';
    if (inv.period_month) { f.month.value = String(inv.period_month); }
    if (inv.period_year) { if (!$$('option', f.year).some(function (o) { return o.value === String(inv.period_year); })) { el('option', null, String(inv.period_year), f.year).value = String(inv.period_year); } f.year.value = String(inv.period_year); }
    f.amount.value = App.formatMoney(inv.due); f.date.value = inv.date; f.due.value = inv.due_date || addDays(inv.date, 14); dueTouched = true;
    loadSnapshot();
  } else if (raw.student) {
    combo.setValue(raw.student); selectStudent(raw.student);
  }
})();
